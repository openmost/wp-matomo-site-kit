/**
 * Passes the WP Consent API state to Matomo.
 *
 * Classic tracking: calls the Matomo consent methods on `_paq`. Hybrid tracking
 * uses the same methods as "require_consent", a refusal keeps the exempt measurement.
 * Tag Manager: pushes `cmp_ready` then `cmp_update` events to `_mtm`.
 */
( function () {
	'use strict';

	var config = window.omskConsent;
	var api = window.consent_api;

	if ( ! config || ! api || typeof window.wp_has_consent !== 'function' ) {
		return;
	}

	var consentHours = ( parseInt( api.cookie_expiration, 10 ) || 30 ) * 24;
	var ready = false;
	var updateTimer = null;

	function consentType() {
		if ( typeof window.wp_consent_type !== 'undefined' ) {
			return window.wp_consent_type;
		}
		// The banner announced it will set the type later (geolocation).
		return api.waitfor_consent_hook ? '' : api.consent_type;
	}

	function choice( category ) {
		return window.consent_api_get_cookie( api.cookie_prefix + '_' + category );
	}

	// wp_has_consent() is true for everyone without a consent type, only an actual choice counts here.
	function isGranted( category ) {
		return consentType() ? window.wp_has_consent( category ) : choice( category ) === 'allow';
	}

	function isKnown() {
		return Boolean( consentType() || choice( config.category ) );
	}

	function syncMatomo( isVisitorAction ) {
		var granted = isGranted( config.category );
		var cookiesOnly = config.mode === 'require_cookie_consent';

		window._paq = window._paq || [];
		window._paq.push( [
			function () {
				var remembered = Boolean( cookiesOnly ? this.getRememberedCookieConsent() : this.getRememberedConsent() );

				if ( granted === remembered ) {
					return;
				}

				if ( cookiesOnly ) {
					if ( granted ) {
						this.rememberCookieConsentGiven( consentHours );
					} else {
						this.forgetCookieConsentGiven();
					}
					return;
				}

				if ( ! granted ) {
					// Matomo blocks tracking without the mtm_consent_removed cookie too, expire it after one
					// second so that it only ever means "opted out with the Matomo opt-out form".
					this.forgetConsentGiven( 1 / 3600 );
				} else if ( isVisitorAction || ! /(^|;\s*)mtm_consent_removed=/.test( document.cookie ) ) {
					this.rememberConsentGiven( consentHours );
				}
			},
		] );
	}

	function pushDataLayer() {
		window._mtm = window._mtm || [];
		window._mtm.push( {
			event: ready ? 'cmp_update' : 'cmp_ready',
			wp_consent: {
				type: consentType() || '',
				functional: state( 'functional' ),
				preferences: state( 'preferences' ),
				statistics: state( 'statistics' ),
				statistics_anonymous: state( 'statistics-anonymous' ),
				marketing: state( 'marketing' ),
			},
		} );
		ready = true;
	}

	function state( category ) {
		return isGranted( category ) ? 'granted' : 'denied';
	}

	function sync( isVisitorAction ) {
		if ( config.method === 'mtm' ) {
			pushDataLayer();
		} else {
			syncMatomo( isVisitorAction );
		}
	}

	if ( isKnown() ) {
		sync( false );
	}

	document.addEventListener( 'wp_consent_type_defined', function () {
		if ( isKnown() ) {
			sync( false );
		}
	} );

	document.addEventListener( 'wp_listen_for_consent_change', function ( event ) {
		if ( config.method === 'mtm' ) {
			// Banners set the categories one by one, send a single event with the final state.
			clearTimeout( updateTimer );
			updateTimer = setTimeout( pushDataLayer, 0 );
			return;
		}

		if ( event.detail && event.detail[ config.category ] ) {
			sync( true );
		}
	} );
} )();
