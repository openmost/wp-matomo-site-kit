<?php
/**
 * Tracking code URLs on a real WordPress site, Matomo Cloud serves its files from a CDN.
 *
 * @package Openmost_Site_Kit
 */

namespace Openmost\SiteKit\Tests\Integration;

use Openmost\SiteKit\Tests\Support\WordPressSite;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MatomoCloudTest extends TestCase {

    private const HUMAN = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';
    private const CDN   = 'https://cdn.matomo.cloud/acme.matomo.cloud';

    private static WordPressSite $site;

    public static function setUpBeforeClass(): void {
        self::$site = new WordPressSite( OMSK_TESTS_TMP_DIR . '/site' );
    }

    public static function tearDownAfterClass(): void {
        self::$site->stop();
    }

    public static function script_urls(): array {
        return array(
            'on-premise, container'     => array( 'mtm', 'https://matomo.example.test', 'https://matomo.example.test/js/container_AbC123.js' ),
            'on-premise, matomo.js'     => array( 'classic', 'https://matomo.example.test', 'https://matomo.example.test/matomo.js' ),
            'cloud, container'          => array( 'mtm', 'https://acme.matomo.cloud', self::CDN . '/container_AbC123.js' ),
            'cloud, matomo.js'          => array( 'classic', 'https://acme.matomo.cloud', self::CDN . '/matomo.js' ),
            'cloud in http'             => array( 'mtm', 'http://acme.matomo.cloud', self::CDN . '/container_AbC123.js' ),
            'CDN as host, container'    => array( 'mtm', self::CDN, self::CDN . '/container_AbC123.js' ),
            'CDN as host, matomo.js'    => array( 'classic', self::CDN . '/matomo.js', self::CDN . '/matomo.js' ),
            'innocraft, container'      => array( 'mtm', 'https://acme.innocraft.cloud', 'https://cdn.matomo.cloud/acme.innocraft.cloud/container_AbC123.js' ),
            'innocraft, matomo.js'      => array( 'classic', 'http://acme.innocraft.cloud', 'https://cdn.matomo.cloud/acme.innocraft.cloud/matomo.js' ),
            'custom domain CDN as host' => array( 'mtm', 'https://cdn.matomo.cloud/stats.example.test', 'https://stats.example.test/js/container_AbC123.js' ),
        );
    }

    #[DataProvider( 'script_urls' )]
    public function test_script_url( string $method, string $host, string $expected ): void {
        self::$site->set_state(
            array(
                'settings'       => array(
                    'omsk-matomo-host-field'        => $host,
                    'omsk-matomo-idsite-field'      => '5',
                    'omsk-matomo-idcontainer-field' => 'AbC123',
                    'omsk-matomo-enable-' . $method . '-tracking-code-field' => 1,
                ),
                'defaultApplied' => true,
                'active'         => true,
            )
        );

        $response = self::$site->get( '/', self::HUMAN );

        $this->assertSame( 200, $response['status'] );
        $this->assertStringContainsString( '<link rel="preload" href="' . $expected . '" as="script">', $response['body'] );
        $this->assertStringContainsString( "g.src='" . $expected . "'", $response['body'] );
        $this->assertStringNotContainsString( 'cdn.matomo.cloud/cdn.matomo.cloud', $response['body'] );
    }
}
