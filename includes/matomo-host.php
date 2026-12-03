<?php
/**
 * Matomo host normalization.
 *
 * Also loaded by the AI chatbot tracking core before WordPress is available,
 * so nothing here may depend on WordPress functions.
 *
 * @package Openmost_Site_Kit
 * @since 2.5.2
 */

/**
 * Reduce a pasted Matomo address to the base URL of the instance.
 *
 * Matomo Cloud embed codes load their files from
 * https://cdn.matomo.cloud/<instance>/, which is not the instance. <instance> is
 * a custom domain on some accounts, and <name>.innocraft.cloud on older ones.
 *
 * @since 2.5.2
 * @param mixed $host Host as typed or stored.
 * @return string Base URL without trailing slash, or empty string.
 */
function omsk_normalize_matomo_host( $host ) {
    $host = trim( (string) $host );

    if ( preg_match( '#^https?://cdn\.(?:matomo|innocraft)\.cloud/([a-z0-9-]+(?:\.[a-z0-9-]+)+)(?:[/?\#]|$)#i', $host, $matches )
        || preg_match( '#^https?://([a-z0-9-]+\.(?:matomo|innocraft)\.cloud)(?:[/?\#]|$)#i', $host, $matches ) ) {
        return 'https://' . strtolower( $matches[1] );
    }

    $host = preg_replace( '/[?#].*$/', '', $host );
    $host = preg_replace( '#/(index\.php|matomo\.php|matomo\.js|piwik\.php|piwik\.js|js/container_[^/]*)$#i', '', $host );

    return rtrim( $host, '/' );
}
