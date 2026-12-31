<?php
/**
 * Bridge to the WP Consent API plugin (Site Kit, WooCommerce and others ask it before setting cookies). Declares this
 * plugin as the consent manager and the site as opt-in; consent.js passes the choice on with wp_set_consent().
 *
 * @package IsuDev\Consent
 */

declare( strict_types = 1 );

namespace IsuDev\Consent;

defined( 'ABSPATH' ) || exit;

\add_filter( 'wp_consent_api_registered_' . \plugin_basename( FILE ), '__return_true' );
\add_filter( 'wp_get_consent_type', __NAMESPACE__ . '\\consent_type' );

/**
 * No choice = no consent, unless the banner is switched off on this request.
 *
 * @param mixed $type Consent type from another plugin.
 * @return mixed
 */
function consent_type( $type ) {
	return \apply_filters( 'isudev_consent_enabled', true ) ? 'optin' : $type;
}
