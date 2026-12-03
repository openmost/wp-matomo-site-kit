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

    public function test_classic_loads_the_bridge_after_the_api(): void {
        $this->configure( 'classic', 'require_consent', 'optin' );

        $body = self::$site->get( '/', self::HUMAN )['body'];

        $this->assertStringContainsString( 'window.omskConsent = {"method":"classic","mode":"require_consent","category":"statistics"};', $body );
        $this->assertStringContainsString( 'modules/consent-api/consent-bridge.js', $body );
        $this->assertLessThan( strpos( $body, 'consent-bridge.js' ), strpos( $body, '/wp-consent-api.js' ) );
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
