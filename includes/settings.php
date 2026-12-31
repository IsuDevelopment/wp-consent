<?php
/**
 * Settings (one option) and their defaults: texts (empty = translated default), look, which categories exist and
 * their names/descriptions, custom categories, policy version (a higher one asks everyone again), consent lifetime
 * and integrations. The page itself is in settings-page.php.
 *
 * @package IsuDev\Consent
 */

declare( strict_types = 1 );

namespace IsuDev\Consent;

defined( 'ABSPATH' ) || exit;

const OPTION      = 'isudev_consent';
const CAPABILITY  = 'manage_options';
const CATEGORIES  = [ 'preferences', 'analytics', 'marketing' ];
const KEYS        = [
	'preferences' => 'p',
	'analytics'   => 'a',
	'marketing'   => 'm',
];
const MAX_CUSTOM  = 20;
const MAX_VERSION = 65535; // smallint in the log table.

\add_action( 'admin_init', __NAMESPACE__ . '\\register_settings' );
\add_action( 'admin_menu', __NAMESPACE__ . '\\add_page' );
\add_action( 'update_option_' . OPTION, __NAMESPACE__ . '\\purge_page_caches' );
\add_action( 'add_option_' . OPTION, __NAMESPACE__ . '\\purge_page_caches' );
\add_filter( 'plugin_action_links_' . \plugin_basename( FILE ), __NAMESPACE__ . '\\add_settings_link' );

/**
 * Stored settings merged with defaults.
 *
 * @return array{version: int, days: int, title: string, message: string, categories: array<string, bool>, category_texts: array<string, array{name: string, desc: string}>, custom_categories: list<array{id: string, name: string, desc: string}>, gtm_id: string, gtm_after_consent: bool, block_embeds: bool, theme: string, position: string, accent: string, float_button: bool, gravity_datalayer: bool, gf_recaptcha_net: bool}
 */
function get_config(): array {
	$saved = (array) \get_option( OPTION, [] );

	return [
		'version'           => \min( MAX_VERSION, \max( 1, (int) ( $saved['version'] ?? 1 ) ) ),
		'days'              => \min( 395, \max( 30, (int) ( $saved['days'] ?? 180 ) ) ),
		'title'             => (string) ( $saved['title'] ?? '' ),
		'message'           => (string) ( $saved['message'] ?? '' ),
		'categories'        => \array_combine( CATEGORIES, \array_map( fn( $c ) => (bool) ( $saved['categories'][ $c ] ?? true ), CATEGORIES ) ),
		'category_texts'    => sanitize_category_texts( $saved['category_texts'] ?? [] ),
		'custom_categories' => sanitize_custom_categories( $saved['custom_categories'] ?? [] ),
		'gtm_id'            => sanitize_gtm_id( $saved['gtm_id'] ?? '' ),
		'gtm_after_consent' => ! empty( $saved['gtm_after_consent'] ),
		'block_embeds'      => ! empty( $saved['block_embeds'] ),
		'theme'             => 'light' === ( $saved['theme'] ?? '' ) ? 'light' : 'dark',
		'position'          => 'box' === ( $saved['position'] ?? '' ) ? 'box' : 'bar',
		'accent'            => (string) \sanitize_hex_color( (string) ( $saved['accent'] ?? '' ) ),
		'float_button'      => ! empty( $saved['float_button'] ),
		'gravity_datalayer' => ! empty( $saved['gravity_datalayer'] ),
		'gf_recaptcha_net'  => ! empty( $saved['gf_recaptcha_net'] ),
	];
}

/**
 * Default message. It names only the purposes that are switched on, so it never announces ads on a site without them.
 *
 * @return string
 */
function default_message(): string {
	$on = get_config()['categories'];

	if ( $on['analytics'] && $on['marketing'] ) {
		return \__( 'We use necessary cookies to run the site. With your consent we also use analytics and marketing cookies to see how the site is used and to show relevant ads. You can change your choice at any time in cookie settings.', 'isudev-consent' );
	}

	if ( $on['analytics'] ) {
		return \__( 'We use necessary cookies to run the site. With your consent we also use analytics cookies to see how the site is used. You can change your choice at any time in cookie settings.', 'isudev-consent' );
	}

	if ( $on['marketing'] ) {
		return \__( 'We use necessary cookies to run the site. With your consent we also use marketing cookies to show relevant ads. You can change your choice at any time in cookie settings.', 'isudev-consent' );
	}

	return \__( 'We use necessary cookies to run the site. With your consent we also use optional cookies. You can change your choice at any time in cookie settings.', 'isudev-consent' );
}

/**
 * Translated default texts, before any settings override.
 *
 * @return array<string, string>
 */
function default_texts(): array {
	return [
		'title'         => \__( 'We use cookies', 'isudev-consent' ),
		'message'       => default_message(),
		'accept'        => \__( 'Accept all', 'isudev-consent' ),
		'reject'        => \__( 'Reject all', 'isudev-consent' ),
		'settings'      => \__( 'Settings', 'isudev-consent' ),
		'save'          => \__( 'Save choices', 'isudev-consent' ),
		'allow_all'     => \__( 'Allow all', 'isudev-consent' ),
		'intro'         => \__( 'We respect your privacy. Choose which cookies we may use; you can change it at any time.', 'isudev-consent' ),
		'policy'        => \__( 'Privacy policy', 'isudev-consent' ),
		'necessary'     => \__( 'Necessary', 'isudev-consent' ),
		'necessary_d'   => \__( 'Required for the site to work: cart, login, security, this choice. Always on.', 'isudev-consent' ),
		'preferences'   => \__( 'Preferences', 'isudev-consent' ),
		'preferences_d' => \__( 'Remember your settings, e.g. recently viewed items.', 'isudev-consent' ),
		'analytics'     => \__( 'Analytics', 'isudev-consent' ),
		'analytics_d'   => \__( 'Statistics that help us improve the site, e.g. Google Analytics.', 'isudev-consent' ),
		'marketing'     => \__( 'Marketing', 'isudev-consent' ),
		'marketing_d'   => \__( 'Ads and remarketing, e.g. Google Ads or Meta.', 'isudev-consent' ),
		'always'        => \__( 'Always on', 'isudev-consent' ),
		'close'         => \__( 'Close', 'isudev-consent' ),
		'reopen'        => \__( 'Cookie settings', 'isudev-consent' ),
		/* translators: 1: date, 2: random consent ID. */
		'record'        => \__( 'Your choice from %1$s, ID: %2$s', 'isudev-consent' ),
		/* translators: %s: service name, e.g. YouTube. */
		'embed'         => \__( 'This content comes from %s, which may set cookies. We load it only with your consent.', 'isudev-consent' ),
		'embed_show'    => \__( 'Show content', 'isudev-consent' ),
	];
}

/**
 * Texts shown in the banner (settings override the translated defaults).
 *
 * @return array<string, string>
 */
function get_texts(): array {
	$settings = get_config();
	$texts    = default_texts();

	foreach ( [ 'title', 'message' ] as $key ) {
		if ( '' !== $settings[ $key ] ) {
			$texts[ $key ] = $settings[ $key ];
		}
	}

	foreach ( $settings['category_texts'] as $category => $override ) {
		if ( '' !== $override['name'] ) {
			$texts[ $category ] = $override['name'];
		}
		if ( '' !== $override['desc'] ) {
			$texts[ $category . '_d' ] = $override['desc'];
		}
	}

	return $texts;
}

/**
 * Categories the visitor can switch, in banner order: enabled built-ins, then custom ones. `key` is the short
 * name stored in the cookie (`c`), `id` is what `data-consent` and the dataLayer use.
 *
 * @return list<array{id: string, key: string, name: string, desc: string}>
 */
function get_categories(): array {
	$settings   = get_config();
	$texts      = get_texts();
	$categories = [];

	foreach ( CATEGORIES as $category ) {
		if ( $settings['categories'][ $category ] ) {
			$categories[] = [
				'id'   => $category,
				'key'  => KEYS[ $category ],
				'name' => $texts[ $category ],
				'desc' => $texts[ $category . '_d' ],
			];
		}
	}

	foreach ( $settings['custom_categories'] as $category ) {
		$categories[] = [ 'key' => $category['id'] ] + $category;
	}

	/**
	 * Filter the switchable categories (e.g. to translate custom names with a multilingual plugin).
	 *
	 * @param list<array{id: string, key: string, name: string, desc: string}> $categories Categories.
	 */
	return \array_values( (array) \apply_filters( 'isudev_consent_categories', $categories ) ); // @phpstan-ignore arrayValues.list (a filter may drop entries; JS needs a list)
}

/**
 * IDs custom categories cannot take: built-in names and their cookie keys.
 *
 * @return array<int, string>
 */
function reserved_category_ids(): array {
	return [ 'necessary', ...CATEGORIES, ...\array_values( KEYS ) ];
}

/**
 * Name/description overrides of the built-in categories (empty = translated default).
 *
 * @param mixed $value Raw value.
 * @return array<string, array{name: string, desc: string}>
 */
function sanitize_category_texts( $value ): array {
	$value = (array) $value;
	$texts = [];

	foreach ( [ 'necessary', ...CATEGORIES ] as $category ) {
		$texts[ $category ] = [
			'name' => \sanitize_text_field( (string) ( $value[ $category ]['name'] ?? '' ) ),
			'desc' => \sanitize_textarea_field( (string) ( $value[ $category ]['desc'] ?? '' ) ),
		];
	}

	return $texts;
}

/**
 * Custom categories: rows without a name are dropped, the ID defaults to the slugified name, must be unique and
 * not reserved.
 *
 * @param mixed $value Raw value.
 * @return list<array{id: string, name: string, desc: string}>
 */
function sanitize_custom_categories( $value ): array {
	$categories = [];
	$reserved   = reserved_category_ids();

	foreach ( (array) $value as $row ) {
		$row  = (array) $row;
		$name = \sanitize_text_field( (string) ( $row['name'] ?? '' ) );
		$id   = (string) ( $row['id'] ?? '' );
		$id   = \substr( \sanitize_key( \sanitize_title( '' !== \trim( $id ) ? $id : $name ) ), 0, 32 );

		if ( '' === $name || '' === $id || \in_array( $id, $reserved, true ) || isset( $categories[ $id ] ) ) {
			continue;
		}

		$categories[ $id ] = [
			'id'   => $id,
			'name' => $name,
			'desc' => \sanitize_textarea_field( (string) ( $row['desc'] ?? '' ) ),
		];

		if ( \count( $categories ) >= MAX_CUSTOM ) {
			break;
		}
	}

	return \array_values( $categories );
}

/**
 * Register the option.
 *
 * @return void
 */
function register_settings(): void {
	\register_setting(
		'isudev_consent',
		OPTION,
		[
			'type'              => 'array',
			'sanitize_callback' => __NAMESPACE__ . '\\sanitize',
			'default'           => [],
		]
	);
}

/**
 * IDs of the categories a set of settings asks about.
 *
 * @param array<string, mixed> $settings Settings.
 * @return array<int, string>
 */
function asked_category_ids( array $settings ): array {
	return [ ...\array_keys( \array_filter( $settings['categories'] ) ), ...\array_column( $settings['custom_categories'], 'id' ) ];
}

/**
 * Sanitize the option. The policy version only goes up: when the admin ticks "ask again" or adds a category (an old
 * choice says nothing about it). WordPress may call this twice for one save (option not in the database yet), so the
 * second pass, on already clean data, must give the same result.
 *
 * @param mixed $value Raw value.
 * @return array<string, mixed>
 */
function sanitize( $value ): array {
	$value  = (array) $value;
	$stored = get_config();
	$clean  = sanitize_values( $value );
	$added  = \array_diff( asked_category_ids( $clean ), asked_category_ids( $stored ) );

	$clean['version'] = \max( $stored['version'], (int) ( $value['version'] ?? 1 ), $added || ! empty( $value['ask_again'] ) ? $stored['version'] + 1 : 1 );
	$clean['version'] = \min( MAX_VERSION, $clean['version'] );

	if ( \function_exists( 'add_settings_error' ) ) {
		if ( '' === $clean['gtm_id'] && '' !== \trim( (string) ( $value['gtm_id'] ?? '' ) ) ) {
			$clean['gtm_id'] = $stored['gtm_id'];
			\add_settings_error( OPTION, 'gtm_id', \__( 'The Google Tag Manager ID was not saved: it should look like GTM-ABC1234.', 'isudev-consent' ) );
		}

		if ( $clean['version'] > $stored['version'] && ! \get_settings_errors( OPTION ) ) {
			\add_settings_error( OPTION, 'version', \__( 'Saved. Every visitor will be asked for consent again.', 'isudev-consent' ), 'success' );
		}
	}

	return $clean;
}

/**
 * Sanitize every field on its own.
 *
 * @param array<string, mixed> $value Raw value.
 * @return array<string, mixed>
 */
function sanitize_values( array $value ): array {
	return [
		'version'           => 1,
		'days'              => \min( 395, \max( 30, (int) ( $value['days'] ?? 180 ) ) ),
		'title'             => \sanitize_text_field( (string) ( $value['title'] ?? '' ) ),
		'message'           => \sanitize_textarea_field( (string) ( $value['message'] ?? '' ) ),
		'categories'        => \array_combine( CATEGORIES, \array_map( fn( $c ) => ! empty( $value['categories'][ $c ] ), CATEGORIES ) ),
		'category_texts'    => sanitize_category_texts( $value['category_texts'] ?? [] ),
		'custom_categories' => sanitize_custom_categories( $value['custom_categories'] ?? [] ),
		'gtm_id'            => sanitize_gtm_id( $value['gtm_id'] ?? '' ),
		'gtm_after_consent' => ! empty( $value['gtm_after_consent'] ),
		'block_embeds'      => ! empty( $value['block_embeds'] ),
		'theme'             => 'light' === ( $value['theme'] ?? '' ) ? 'light' : 'dark',
		'position'          => 'box' === ( $value['position'] ?? '' ) ? 'box' : 'bar',
		'accent'            => (string) \sanitize_hex_color( (string) ( $value['accent'] ?? '' ) ),
		'float_button'      => ! empty( $value['float_button'] ),
		'gravity_datalayer' => ! empty( $value['gravity_datalayer'] ),
		'gf_recaptcha_net'  => ! empty( $value['gf_recaptcha_net'] ),
	];
}

/**
 * Settings → Cookies.
 *
 * @return void
 */
function add_page(): void {
	\add_options_page( \__( 'Cookie consent', 'isudev-consent' ), \__( 'Cookies', 'isudev-consent' ), CAPABILITY, 'isudev-consent', __NAMESPACE__ . '\\render_page' );
}

/**
 * Plugins screen shortcut.
 *
 * @param array<int, string> $links Action links.
 * @return array<int, string>
 */
function add_settings_link( array $links ): array {
	\array_unshift( $links, \sprintf( '<a href="%s">%s</a>', \esc_url( \admin_url( 'options-general.php?page=isudev-consent' ) ), \esc_html__( 'Settings', 'isudev-consent' ) ) );

	return $links;
}

/**
 * The banner config is part of the page HTML, so cached pages would keep the old one after a save.
 *
 * @return void
 */
function purge_page_caches(): void {
	// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hooks of the cache plugins.
	\do_action( 'litespeed_purge_all' );
	\do_action( 'cache_enabler_clear_complete_cache' );
	// phpcs:enable

	foreach ( [ 'rocket_clean_domain', 'w3tc_flush_posts', 'wp_cache_clear_cache', 'wpfc_clear_all_cache', 'sg_cachepress_purge_cache' ] as $purge ) {
		if ( \function_exists( $purge ) ) {
			$purge();
		}
	}
}

/**
 * First activation: start new sites with embeds blocked and a way to change the choice. Sites that already ran the
 * plugin keep their behaviour (these stay off until an admin turns them on).
 *
 * @return void
 */
function install_defaults(): void {
	if ( false === \get_option( OPTION ) && false === \get_option( DB_VERSION_OPTION ) ) {
		\add_option(
			OPTION,
			[
				'block_embeds' => true,
				'float_button' => true,
			] + get_config()
		);
	}
}
