<?php
/**
 * Stand-in for the WP Consent API plugin, same rules as its wp_has_consent().
 * Active when flags/consent-api exists, the file holds the consent type.
 */
$omsk_consent_flag = dirname( __DIR__, 2 ) . '/flags/consent-api';

// Declared inside the condition: PHP hoists top-level functions, even after an early return.
if ( is_file( $omsk_consent_flag ) ) {
    $GLOBALS['omsk_consent_type'] = trim( (string) file_get_contents( $omsk_consent_flag ) );

    function wp_get_consent_type(): string {
        return $GLOBALS['omsk_consent_type'];
    }

    function wp_has_consent( string $category ): bool {
        $type   = wp_get_consent_type();
        $cookie = $_COOKIE[ 'wp_consent_' . $category ] ?? null;

        return '' === $type || ( 'optout' === $type && null === $cookie ) || 'allow' === $cookie;
    }

    add_action(
        'wp_enqueue_scripts',
        static function () {
            wp_enqueue_script( 'wp-consent-api', '/wp-consent-api.js', array(), '1', true );
        },
        PHP_INT_MAX - 100
    );
}
