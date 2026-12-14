// node --test tests/js
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const source = readFileSync( new URL( '../../modules/consent-api/consent-bridge.js', import.meta.url ), 'utf8' );

function page( { method = 'classic', mode = 'require_consent', type = 'optin', wait = false, cookies = {}, remembered = null } = {} ) {
	const jar = { ...cookies };
	const calls = [];
	const listeners = {};
	const tracker = {
		getRememberedConsent: () => remembered,
		getRememberedCookieConsent: () => remembered,
	};
	for ( const name of [ 'rememberConsentGiven', 'forgetConsentGiven', 'rememberCookieConsentGiven', 'forgetCookieConsentGiven' ] ) {
		tracker[ name ] = ( hours ) => {
			calls.push( [ name, hours ] );
			remembered = name.startsWith( 'remember' ) ? '1' : null;
		};
	}

	const window = {
		omskConsent: { method, mode, category: 'statistics' },
		consent_api: { consent_type: type, waitfor_consent_hook: wait, cookie_expiration: '30', cookie_prefix: 'wp_consent' },
		consent_api_get_cookie: ( name ) => jar[ name ] || '',
		_paq: { push: ( [ fn ] ) => fn.call( tracker ) },
		_mtm: [],
	};
	window.wp_has_consent = ( category ) => {
		const current = window.wp_consent_type ?? type;
		const cookie = jar[ `wp_consent_${ category }` ] || '';
		return ! current || ( current === 'optout' && cookie === '' ) || cookie === 'allow';
	};
	const document = {
		get cookie() {
			return Object.entries( jar ).map( ( pair ) => pair.join( '=' ) ).join( '; ' );
		},
		addEventListener: ( name, callback ) => ( listeners[ name ] = callback ),
	};

	vm.runInNewContext( source, { window, document, setTimeout, clearTimeout } );

	return {
		calls,
		mtm: window._mtm,
		choose( category, value ) {
			jar[ `wp_consent_${ category }` ] = value;
			const detail = [];
			detail[ category ] = value;
			listeners.wp_listen_for_consent_change( { detail } );
		},
		defineType( value ) {
			window.wp_consent_type = value;
			listeners.wp_consent_type_defined();
		},
	};
}

const ALLOW = { wp_consent_statistics: 'allow' };
const tick = () => new Promise( ( resolve ) => setTimeout( resolve, 5 ) );

test( 'opt-in without a choice leaves Matomo waiting', () => {
	assert.deepEqual( page().calls, [] );
} );

test( 'accepting then refusing on the page', () => {
	const p = page();
	p.choose( 'statistics', 'allow' );
	p.choose( 'statistics', 'deny' );
	assert.deepEqual( p.calls, [ [ 'rememberConsentGiven', 720 ], [ 'forgetConsentGiven', 1 / 3600 ] ] );
} );

test( 'other categories do not touch Matomo', () => {
	const p = page();
	p.choose( 'marketing', 'allow' );
	assert.deepEqual( p.calls, [] );
} );

test( 'a consent already known by Matomo is not renewed', () => {
	assert.deepEqual( page( { cookies: ALLOW, remembered: '1' } ).calls, [] );
} );

test( 'a consent expired in the banner is removed from Matomo', () => {
	assert.deepEqual( page( { remembered: '1' } ).calls, [ [ 'forgetConsentGiven', 1 / 3600 ] ] );
} );

test( 'opt-out tracks until the visitor refuses', () => {
	const p = page( { type: 'optout' } );
	assert.equal( p.calls[ 0 ][ 0 ], 'rememberConsentGiven' );
	p.choose( 'statistics', 'deny' );
	assert.equal( p.calls[ 1 ][ 0 ], 'forgetConsentGiven' );
} );

test( 'no consent type is not a consent, a recorded choice is', () => {
	assert.deepEqual( page( { type: '' } ).calls, [] );
	assert.equal( page( { type: '', cookies: ALLOW } ).calls.length, 1 );
} );

test( 'consent type defined later by the banner', () => {
	const p = page( { type: 'optout', wait: true } );
	assert.deepEqual( p.calls, [] );
	p.defineType( 'optin' );
	assert.deepEqual( p.calls, [] );

	const q = page( { type: '', wait: true } );
	q.defineType( 'optout' );
	assert.equal( q.calls.length, 1 );
} );

test( 'the Matomo opt-out form wins on page load, a new acceptance wins over it', () => {
	const p = page( { cookies: { ...ALLOW, mtm_consent_removed: '1' } } );
	assert.deepEqual( p.calls, [] );
	p.choose( 'statistics', 'allow' );
	assert.equal( p.calls[ 0 ][ 0 ], 'rememberConsentGiven' );
} );

test( 'cookie consent mode uses the cookie methods', () => {
	const p = page( { mode: 'require_cookie_consent' } );
	p.choose( 'statistics', 'allow' );
	p.choose( 'statistics', 'deny' );
	assert.deepEqual( p.calls.map( ( [ name ] ) => name ), [ 'rememberCookieConsentGiven', 'forgetCookieConsentGiven' ] );
} );

test( 'hybrid mode reports consent with the measurement consent methods', () => {
	const p = page( { mode: 'hybrid' } );
	p.choose( 'statistics', 'allow' );
	p.choose( 'statistics', 'deny' );
	assert.deepEqual( p.calls.map( ( [ name ] ) => name ), [ 'rememberConsentGiven', 'forgetConsentGiven' ] );
} );

test( 'Tag Manager gets the state on load, then one update per choice', async () => {
	const p = page( { method: 'mtm', mode: 'disabled' } );
	assert.equal( p.mtm.length, 1 );
	assert.equal( p.mtm[ 0 ].event, 'cmp_ready' );
	assert.equal( p.mtm[ 0 ].wp_consent.statistics, 'denied' );

	p.choose( 'statistics', 'allow' );
	p.choose( 'marketing', 'deny' );
	await tick();

	assert.equal( p.mtm.length, 2 );
	assert.equal( p.mtm[ 1 ].event, 'cmp_update' );
	assert.equal( p.mtm[ 1 ].wp_consent.statistics, 'granted' );
	assert.equal( p.mtm[ 1 ].wp_consent.marketing, 'denied' );
	assert.deepEqual( p.calls, [] );
} );
