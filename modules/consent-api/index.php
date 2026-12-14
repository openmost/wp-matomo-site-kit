<?php
/**
 * WP Consent API Module
 *
 * Connects Matomo to the WP Consent API plugin, so any consent banner that
 * supports the API drives Matomo without custom code.
 *
 * - Classic JS: consent-bridge.js maps the API to the Matomo consent methods,
 *   when Consent Mode is "require_consent", "require_cookie_consent" or "hybrid".
 * - Tag Manager: consent-bridge.js pushes `cmp_ready` and `cmp_update` events
 *   with the state of every category to `_mtm`, the container decides.
 * - Server-Side PHP: no visit is sent before consent with "require_consent". With
 *   "hybrid", every visit is sent and the ones of consenting visitors carry `consent=1`.
 *
 * The API answers "consent given" when no banner declares a consent type.
 * Site Kit is stricter: an administrator who chose to require consent gets no
 * tracking until a banner reports an actual choice or declares opt-out.
 *
 * @package Openmost_Site_Kit
 * @since 2.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_filter( 'wp_consent_api_registered_' . plugin_basename( OPENMOSTSITEKIT_PLUGIN_FILE ), 'omsk_consent_api_is_registered' );
add_action( 'init', 'omsk_consent_api_register_cookies' );
add_action( 'wp_enqueue_scripts', 'omsk_consent_api_enqueue_bridge' );

/**
 * Whether the WP Consent API plugin is active. Reliable from `init` onwards.
 *
 * @since 2.5.0
 * @return bool
 */
function omsk_consent_api_is_active() {
    return function_exists( 'wp_has_consent' ) && function_exists( 'wp_get_consent_type' );
}

/**
 * Consent category Matomo belongs to.
 *
 * @since 2.5.0
 * @return string
 */
function omsk_consent_api_category() {
    /**
     * Filters the WP Consent API category that controls Matomo.
     *
     * @since 2.5.0
     * @param string $category 'statistics' by default, 'statistics-anonymous' for a cookieless setup.
     */
    return (string) apply_filters( 'omsk_consent_api_category', 'statistics' );
}

/**
 * Tracking method in use, with the same precedence as the tracking module.
 *
 * @since 2.5.0
 * @param array $options Plugin options.
 * @return string 'mtm', 'classic', 'server' or 'none'.
 */
function omsk_consent_api_tracking_method( $options ) {
    if ( ! empty( $options['omsk-matomo-enable-mtm-tracking-code-field'] ) ) {
        return 'mtm';
    }
    if ( ! empty( $options['omsk-matomo-enable-classic-tracking-code-field'] ) ) {
        return 'classic';
    }
    if ( ! empty( $options['omsk-matomo-enable-server-tracking-field'] ) ) {
        return 'server';
    }

    return 'none';
}

/**
 * Consent mode saved in the settings.
 *
 * @since 2.5.0
 * @param array $options Plugin options.
 * @return string 'disabled', 'require_consent', 'require_cookie_consent' or 'hybrid'.
 */
function omsk_consent_api_mode( $options ) {
    return isset( $options['omsk-matomo-consent-mode-field'] ) ? (string) $options['omsk-matomo-consent-mode-field'] : 'disabled';
}

/**
 * Declare to the API (Tools > Site Health) whether consent is followed.
 *
 * Not declared while Consent Mode is disabled: Matomo then tracks everyone, on purpose.
 *
 * @since 2.5.0
 * @return bool
 */
function omsk_consent_api_is_registered() {
    $options = (array) get_option( 'omsk-settings', array() );

    switch ( omsk_consent_api_tracking_method( $options ) ) {
        case 'classic':
            return 'disabled' !== omsk_consent_api_mode( $options );
        case 'server':
            return in_array( omsk_consent_api_mode( $options ), array( 'require_consent', 'hybrid' ), true );
        default:
            return true;
    }
}

/**
 * Whether the current visitor gave consent, read from the request cookies.
 *
 * @since 2.5.0
 * @return bool
 */
function omsk_consent_api_visitor_consented() {
    $category = omsk_consent_api_category();

    if ( ! wp_has_consent( $category ) ) {
        return false;
    }

    if ( '' !== (string) wp_get_consent_type() ) {
        return true;
    }

    // No consent type in PHP: no banner, or one that sets the type in JavaScript only.
    $cookie = apply_filters( 'wp_consent_cookie_prefix', 'wp_consent' ) . '_' . $category;

    return isset( $_COOKIE[ $cookie ] ) && 'allow' === $_COOKIE[ $cookie ];
}

/**
 * Whether a server-side visit may be sent for the current visitor.
 *
 * Server-side tracking sets no cookie, so "require_cookie_consent" does not block it.
 *
 * @since 2.5.0
 * @param array $options Plugin options.
 * @return bool
 */
function omsk_consent_allows_server_tracking( $options ) {
    if ( 'require_consent' !== omsk_consent_api_mode( $options ) || ! omsk_consent_api_is_active() ) {
        return true;
    }

    return omsk_consent_api_visitor_consented();
}

/**
 * Whether a server-side request reports consent to Matomo hybrid tracking (`consent=1`).
 *
 * Without WP Consent API the choice of the visitor is unknown, so visits stay
 * under the consent exemption.
 *
 * @since 2.6.0
 * @param array $options Plugin options.
 * @return bool
 */
function omsk_consent_server_request_has_consent( $options ) {
    if ( 'hybrid' !== omsk_consent_api_mode( $options ) || ! omsk_consent_api_is_active() ) {
        return false;
    }

    return omsk_consent_api_visitor_consented();
}

/**
 * Whether the noscript pixel may be printed. It fires without JavaScript, so
 * nothing can hold it back until consent is given.
 *
 * @since 2.5.0
 * @param array $options Plugin options.
 * @return bool
 */
function omsk_consent_allows_noscript( $options ) {
    if ( 'mtm' === omsk_consent_api_tracking_method( $options ) ) {
        return ! omsk_consent_api_is_active() || false === strpos( (string) wp_get_consent_type(), 'optin' );
    }

    return 'require_consent' !== omsk_consent_api_mode( $options );
}

/**
 * Load the script that passes the visitor's choice to Matomo.
 *
 * @since 2.5.0
 * @return void
 */
function omsk_consent_api_enqueue_bridge() {
    if ( ! omsk_consent_api_is_active() ) {
        return;
    }

    $options = (array) get_option( 'omsk-settings', array() );
    $method  = omsk_consent_api_tracking_method( $options );
    $mode    = omsk_consent_api_mode( $options );

    if ( empty( $options['omsk-matomo-host-field'] ) || empty( $options['omsk-matomo-idsite-field'] ) ) {
        return;
    }

    if ( 'classic' === $method ) {
        $excluded_roles = isset( $options['omsk-matomo-excluded-roles-field'] ) ? (array) $options['omsk-matomo-excluded-roles-field'] : array();
        if ( 'disabled' === $mode || omsk_should_exclude_user( $excluded_roles ) ) {
            return;
        }
    } elseif ( 'mtm' !== $method || empty( $options['omsk-matomo-idcontainer-field'] ) ) {
        return;
    }

    wp_enqueue_script(
        'omsk-consent-bridge',
        plugins_url( 'modules/consent-api/consent-bridge.js', OPENMOSTSITEKIT_PLUGIN_FILE ),
        array( 'wp-consent-api' ),
        OPENMOSTSITEKIT_VERSION,
        true
    );

    wp_add_inline_script(
        'omsk-consent-bridge',
        'window.omskConsent = ' . wp_json_encode(
            array(
                'method'   => $method,
                'mode'     => $mode,
                'category' => omsk_consent_api_category(),
            )
        ) . ';',
        'before'
    );
}

/**
 * Describe the Matomo cookies to the API, consent banners list them.
 *
 * @since 2.5.0
 * @return void
 */
function omsk_consent_api_register_cookies() {
    if ( ! function_exists( 'wp_add_cookie_info' ) ) {
        return;
    }

    $options = (array) get_option( 'omsk-settings', array() );
    $method  = omsk_consent_api_tracking_method( $options );

    // Server-side tracking sets no cookie.
    if ( 'classic' !== $method && 'mtm' !== $method ) {
        return;
    }

    $category = omsk_consent_api_category();

    wp_add_cookie_info( '_pk_id', 'Matomo', $category, __( '13 months', 'openmost-site-kit' ), __( 'Recognize a returning visitor', 'openmost-site-kit' ), __( 'Random visitor ID', 'openmost-site-kit' ) );
    wp_add_cookie_info( '_pk_ses', 'Matomo', $category, __( '30 minutes', 'openmost-site-kit' ), __( 'Group the pages seen during the same visit', 'openmost-site-kit' ) );
    wp_add_cookie_info( '_pk_ref', 'Matomo', $category, __( '6 months', 'openmost-site-kit' ), __( 'Remember the website or campaign that brought the visitor', 'openmost-site-kit' ) );

    if ( 'classic' !== $method ) {
        return;
    }

    $mode = omsk_consent_api_mode( $options );

    if ( 'require_consent' === $mode || 'hybrid' === $mode ) {
        wp_add_cookie_info( 'mtm_consent', 'Matomo', 'functional', __( 'Same as the consent choice', 'openmost-site-kit' ), __( 'Remember that the visitor accepted analytics', 'openmost-site-kit' ) );
    } elseif ( 'require_cookie_consent' === $mode ) {
        wp_add_cookie_info( 'mtm_cookie_consent', 'Matomo', 'functional', __( 'Same as the consent choice', 'openmost-site-kit' ), __( 'Remember that the visitor accepted analytics cookies', 'openmost-site-kit' ) );
    }
}
