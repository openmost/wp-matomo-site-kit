<?php
/**
 * WP Consent API support on a real WordPress site.
 *
 * @package Openmost_Site_Kit
 */

namespace Openmost\SiteKit\Tests\Integration;

use Openmost\SiteKit\Tests\Support\FakeMatomo;
use Openmost\SiteKit\Tests\Support\WordPressSite;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConsentApiTest extends TestCase {

    private const HUMAN = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';
    private const ALLOW = array( 'wp_consent_statistics' => 'allow' );
    private const DENY  = array( 'wp_consent_statistics' => 'deny' );

    private static FakeMatomo $matomo;

    private static WordPressSite $site;

    public static function setUpBeforeClass(): void {
        self::$matomo = new FakeMatomo( OMSK_TESTS_TMP_DIR . '/integration-matomo' );
        self::$site   = new WordPressSite( OMSK_TESTS_TMP_DIR . '/site' );
    }

    public static function tearDownAfterClass(): void {
        self::$site->stop();
        self::$matomo->stop();
    }

    private function configure( string $method, string $mode, ?string $consent_type ): void {
        self::$site->set_consent_api( $consent_type );
        self::$site->set_state(
            array(
                'settings'       => array(
                    'omsk-matomo-host-field'         => self::$matomo->url(),
                    'omsk-matomo-idsite-field'       => '5',
                    'omsk-matomo-idcontainer-field'  => 'AbC123',
                    'omsk-matomo-consent-mode-field' => $mode,
                    'omsk-matomo-enable-server-search-tracking-field' => 1,
                    'omsk-matomo-enable-' . $method . ( 'server' === $method ? '-tracking-field' : '-tracking-code-field' ) => 1,
                ),
                'defaultApplied' => true,
                'active'         => true,
            )
        );
        self::$matomo->reset();
    }

    public static function server_cases(): array {
        return array(
            'no API, visits still sent'           => array( 'require_consent', null, array(), 1 ),
            'opt-in, no choice yet'               => array( 'require_consent', 'optin', array(), 0 ),
            'opt-in, accepted'                    => array( 'require_consent', 'optin', self::ALLOW, 1 ),
            'opt-in, refused'                     => array( 'require_consent', 'optin', self::DENY, 0 ),
            'opt-out, no choice yet'              => array( 'require_consent', 'optout', array(), 1 ),
            'opt-out, refused'                    => array( 'require_consent', 'optout', self::DENY, 0 ),
            'no consent type, no choice'          => array( 'require_consent', '', array(), 0 ),
            'no consent type, accepted'           => array( 'require_consent', '', self::ALLOW, 1 ),
            'consent mode disabled, refused'      => array( 'disabled', 'optin', self::DENY, 1 ),
            'cookieless is enough for cookie mode' => array( 'require_cookie_consent', 'optin', self::DENY, 1 ),
        );
    }

    #[DataProvider( 'server_cases' )]
    public function test_server_tracking_follows_consent( string $mode, ?string $type, array $cookies, int $expected ): void {
        $this->configure( 'server', $mode, $type );

        self::$site->get( '/', self::HUMAN, $cookies );
        $this->assertCount( $expected, self::$matomo->hits( $expected ) );

        self::$matomo->reset();
        self::$site->get( '/?s=hello', self::HUMAN, $cookies );
        $this->assertCount( $expected, self::$matomo->hits( $expected ) );
    }

    public static function server_hybrid_cases(): array {
        return array(
            'no API, exempt visit'       => array( null, array(), false ),
            'opt-in, no choice yet'      => array( 'optin', array(), false ),
            'opt-in, accepted'           => array( 'optin', self::ALLOW, true ),
            'opt-in, refused'            => array( 'optin', self::DENY, false ),
            'no consent type, accepted'  => array( '', self::ALLOW, true ),
        );
    }

    #[DataProvider( 'server_hybrid_cases' )]
    public function test_server_hybrid_tracks_everyone_and_reports_consent( ?string $type, array $cookies, bool $consented ): void {
        $this->configure( 'server', 'hybrid', $type );

        self::$site->get( '/', self::HUMAN, $cookies );
        $hits = self::$matomo->hits( 1 );
        $this->assertCount( 1, $hits );
        $this->assertSame( $consented, '1' === ( $hits[0]['params']['consent'] ?? null ) );

        self::$matomo->reset();
        self::$site->get( '/?s=hello', self::HUMAN, $cookies );
        $hits = self::$matomo->hits( 1 );
        $this->assertCount( 1, $hits );
        $this->assertSame( $consented, '1' === ( $hits[0]['params']['consent'] ?? null ) );
    }

    public static function classic_bridge_modes(): array {
        return array(
            'require consent'        => array( 'require_consent' ),
            'require cookie consent' => array( 'require_cookie_consent' ),
            'hybrid'                 => array( 'hybrid' ),
        );
    }

    #[DataProvider( 'classic_bridge_modes' )]
    public function test_classic_consent_modes_follow_the_api( string $mode ): void {
        $this->configure( 'classic', $mode, 'optin' );

        $this->assertStringContainsString( 'window.omskConsent = {"method":"classic","mode":"' . $mode . '","category":"statistics"};', self::$site->get( '/', self::HUMAN )['body'] );
    }

    public function test_classic_loads_the_bridge_after_the_api(): void {
        $this->configure( 'classic', 'require_consent', 'optin' );

        $body = self::$site->get( '/', self::HUMAN )['body'];

        $this->assertStringContainsString( 'window.omskConsent = {"method":"classic","mode":"require_consent","category":"statistics"};', $body );
        $this->assertStringContainsString( 'modules/consent-api/consent-bridge.js', $body );
        $this->assertLessThan( strpos( $body, 'consent-bridge.js' ), strpos( $body, '/wp-consent-api.js' ) );
    }

    public function test_hybrid_mode_requires_consent_for_restricted_data_only(): void {
        $this->configure( 'classic', 'hybrid', 'optin' );

        $body = self::$site->get( '/', self::HUMAN )['body'];

        $this->assertStringContainsString( "_paq.push(['requireConsentForRestrictedData']);", $body );
        $this->assertStringNotContainsString( "_paq.push(['requireConsent']);", $body );
        $this->assertStringNotContainsString( "_paq.push(['requireCookieConsent']);", $body );
        $this->assertLessThan( strpos( $body, "_paq.push(['trackPageView']);" ), strpos( $body, 'requireConsentForRestrictedData' ) );
        $this->assertStringContainsString( 'window.omskConsent = {"method":"classic","mode":"hybrid","category":"statistics"};', $body );
    }

    public function test_no_bridge_without_the_api_or_the_consent_mode(): void {
        $this->configure( 'classic', 'require_consent', null );
        $this->assertStringNotContainsString( 'consent-bridge.js', self::$site->get( '/', self::HUMAN )['body'] );

        $this->configure( 'classic', 'disabled', 'optin' );
        $this->assertStringNotContainsString( 'consent-bridge.js', self::$site->get( '/', self::HUMAN )['body'] );
    }

    public function test_tag_manager_always_gets_the_bridge(): void {
        $this->configure( 'mtm', 'disabled', 'optin' );

        $this->assertStringContainsString( '"method":"mtm"', self::$site->get( '/', self::HUMAN )['body'] );
    }

    public static function noscript_cases(): array {
        return array(
            'classic, no consent mode'       => array( 'classic', 'disabled', null, true ),
            'classic, cookie consent'        => array( 'classic', 'require_cookie_consent', 'optin', true ),
            'classic, hybrid'                => array( 'classic', 'hybrid', 'optin', true ),
            'classic, consent without API'   => array( 'classic', 'require_consent', null, false ),
            'Tag Manager without API'        => array( 'mtm', 'disabled', null, true ),
            'Tag Manager, opt-in'            => array( 'mtm', 'disabled', 'optin', false ),
            'Tag Manager, opt-out'           => array( 'mtm', 'disabled', 'optout', true ),
        );
    }

    #[DataProvider( 'noscript_cases' )]
    public function test_noscript_pixel_does_not_bypass_consent( string $method, string $mode, ?string $type, bool $expected ): void {
        $this->configure( $method, $mode, $type );

        $this->assertSame( $expected, str_contains( self::$site->get( '/', self::HUMAN )['body'], '<noscript>' ) );
    }
}
