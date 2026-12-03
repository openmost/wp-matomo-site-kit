<?php
/**
 * @package Openmost_Site_Kit
 */

namespace Openmost\SiteKit\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MatomoHostTest extends TestCase {

    public static function hosts(): array {
        return array(
            'empty'                  => array( '', '' ),
            'on-premise'             => array( 'https://matomo.example.com', 'https://matomo.example.com' ),
            'on-premise, http, port' => array( 'http://127.0.0.1:8080/', 'http://127.0.0.1:8080' ),
            'on-premise, folder'     => array( ' https://example.com/matomo/ ', 'https://example.com/matomo' ),
            'on-premise, matomo.php' => array( 'https://example.com/matomo/matomo.php', 'https://example.com/matomo' ),
            'on-premise, report URL' => array( 'https://example.com/index.php?module=CoreHome#?idSite=1', 'https://example.com' ),
            'on-premise, container'  => array( 'https://example.com/js/container_AbC123.js', 'https://example.com' ),
            'cloud'                  => array( 'https://acme.matomo.cloud', 'https://acme.matomo.cloud' ),
            'cloud, http'            => array( 'http://acme.matomo.cloud/', 'https://acme.matomo.cloud' ),
            'cloud, report URL'      => array( 'https://acme.matomo.cloud/index.php?module=CoreHome', 'https://acme.matomo.cloud' ),
            'cloud CDN'              => array( 'https://cdn.matomo.cloud/acme.matomo.cloud', 'https://acme.matomo.cloud' ),
            'cloud CDN, matomo.js'   => array( 'https://cdn.matomo.cloud/acme.matomo.cloud/matomo.js', 'https://acme.matomo.cloud' ),
            'cloud CDN, container'   => array( 'https://cdn.matomo.cloud/acme.matomo.cloud/container_AbC123.js', 'https://acme.matomo.cloud' ),
            'innocraft, http'        => array( 'http://acme.innocraft.cloud/', 'https://acme.innocraft.cloud' ),
            'innocraft, CDN'         => array( 'https://cdn.matomo.cloud/acme.innocraft.cloud/matomo.js', 'https://acme.innocraft.cloud' ),
            'innocraft, old CDN'     => array( 'https://cdn.innocraft.cloud/acme.innocraft.cloud/container_AbC123.js', 'https://acme.innocraft.cloud' ),
            'cloud custom domain'    => array( 'https://stats.example.com', 'https://stats.example.com' ),
            'custom domain, CDN'     => array( 'https://cdn.matomo.cloud/stats.example.com/container_AbC123.js', 'https://stats.example.com' ),
        );
    }

    #[DataProvider( 'hosts' )]
    public function test_normalizes_host( string $value, string $expected ): void {
        $this->assertSame( $expected, omsk_normalize_matomo_host( $value ) );
    }

    public function test_ai_chatbot_config_uses_the_normalized_host(): void {
        $config = omsk_get_ai_bot_tracking_config(
            array(
                'omsk-matomo-host-field'                   => 'https://cdn.matomo.cloud/acme.matomo.cloud',
                'omsk-matomo-idsite-field'                 => '3',
                'omsk-matomo-enable-server-tracking-field' => 1,
            )
        );

        $this->assertSame( 'https://acme.matomo.cloud', $config['host'] );
    }
}
