<?php
/**
 * Front end: in <head> (first, priority 0) the Consent Mode v2 defaults and — when the visitor already chose — the
 * `update` from the cookie, so tags loaded later (GTM) start with the right state; in the footer the config and the
 * deferred banner script (it builds the banner and loads the CSS only when needed). Works with full-page caching:
 * nothing depends on the cookie server-side.
 *
 * @package IsuDev\Consent
 */

declare( strict_types = 1 );

namespace IsuDev\Consent;

defined( 'ABSPATH' ) || exit;

const COOKIE = 'isudev_consent';

\add_action( 'wp_head', __NAMESPACE__ . '\\print_head', 0 );
\add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\enqueue' );

/**
 * Whether the banner runs on this request.
 *
 * @return bool
 */
function is_active(): bool {
	return ! \is_admin() && ! \is_customize_preview() && ! \is_feed() && ! \wp_is_json_request() && (bool) \apply_filters( 'isudev_consent_enabled', true );
}

/**
 * Consent defaults + stored choice → gtag. Tiny, inline, before any tag.
 *
 * @return void
 */
function print_head(): void {
	if ( ! is_active() ) {
		return;
	}

	$version = get_config()['version'];

	// c = { p: preferences, a: analytics, m: marketing } (1/0); v = policy version.
	$script = 'window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}'
		. "gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:'denied',functionality_storage:'denied',personalization_storage:'denied',security_storage:'granted',wait_for_update:500});gtag('set','ads_data_redaction',true);"
		. '(function(){var m=document.cookie.match(/(?:^|; )' . COOKIE . '=([^;]+)/);if(!m)return;try{var s=JSON.parse(decodeURIComponent(m[1]));if(s.v!==' . (int) $version . ")return;var c=s.c||{},g=function(x){return x?'granted':'denied'};"
		. "gtag('consent','update',{functionality_storage:g(c.p),personalization_storage:g(c.p),analytics_storage:g(c.a),ad_storage:g(c.m),ad_user_data:g(c.m),ad_personalization:g(c.m)});window.isudevConsent=s;}catch(e){}})();";

	print_inline_script( $script, 'isudev-consent-mode' );
}

/**
 * Print a script that has to run where it stands: the attributes keep Cloudflare Rocket Loader, LiteSpeed Cache and
 * similar optimisers from delaying it past the tags it controls.
 *
 * @param string $script Script made of static code and validated values.
 * @param string $id     Element ID.
 * @return void
 */
function print_inline_script( string $script, string $id ): void {
	\wp_print_inline_script_tag(
		$script,
		[
			'id'               => $id,
			'data-cfasync'     => 'false',
			'data-no-optimize' => '1',
			'data-no-defer'    => '1',
		]
	);
}

/**
 * Colours chosen in the settings as a style attribute; empty = the stylesheet tokens (theme overrides) decide.
 *
 * @param string $accent Hex colour or ''.
 * @return string
 */
function accent_style( string $accent ): string {
	if ( ! \preg_match( '/^#(?:[0-9a-f]{3}){1,2}$/i', $accent ) ) {
		return '';
	}

	$hex = \strlen( $accent ) === 4 ? \preg_replace( '/[0-9a-f]/i', '$0$0', $accent ) : $accent;

	// WCAG relative luminance: pick the text colour with the higher contrast.
	$channels  = \array_map(
		static function ( string $part ): float {
			$value = \hexdec( $part ) / 255;
			return $value <= 0.03928 ? $value / 12.92 : ( ( $value + 0.055 ) / 1.055 ) ** 2.4;
		},
		\str_split( \substr( (string) $hex, 1 ), 2 )
	);
	$luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];

	return '--ic-primary-bg:' . $accent . ';--ic-primary-text:' . ( $luminance > 0.179 ? '#000000' : '#ffffff' );
}

/**
 * Banner script (deferred, footer) + its config.
 *
 * @return void
 */
function enqueue(): void {
	if ( ! is_active() ) {
		return;
	}

	$settings = get_config();
	$privacy  = (int) \get_option( 'wp_page_for_privacy_policy' );

	\wp_enqueue_script(
		'isudev-consent',
		\plugins_url( 'assets/consent.js', FILE ),
		[],
		VERSION,
		[
			'in_footer' => true,
			'strategy'  => 'defer',
		]
	);

	\wp_add_inline_script(
		'isudev-consent',
		'window.isudevConsentConfig=' . \wp_json_encode(
			[
				'cookie'     => COOKIE,
				'version'    => $settings['version'],
				'days'       => $settings['days'],
				'categories' => get_categories(),
				'texts'      => get_texts(),
				'look'       => \trim( ( 'light' === $settings['theme'] ? 'is-light ' : '' ) . ( 'box' === $settings['position'] ? 'is-box' : '' ) ),
				'style'      => accent_style( $settings['accent'] ),
				'reopen'     => $settings['float_button'],
				'policy'     => $privacy && 'publish' === \get_post_status( $privacy ) ? (string) \get_permalink( $privacy ) : '',
				'css'        => \plugins_url( 'assets/consent.css', FILE ) . '?ver=' . VERSION,
				'log'        => \esc_url_raw( \rest_url( 'isudev-consent/v1/log' ) ),
			]
		) . ';',
		'before'
	);
}
