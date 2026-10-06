<?php
/**
 * Settings (one option) and the admin page under Settings → Cookies: texts (empty = translated default), which
 * categories exist and their names/descriptions, custom categories, policy version (bump to ask everyone again),
 * consent lifetime, plus consent log totals.
 *
 * @package IsuDev\Consent
 */

declare( strict_types = 1 );

namespace IsuDev\Consent;

defined( 'ABSPATH' ) || exit;

const OPTION     = 'isudev_consent';
const CAPABILITY = 'manage_options';
const CATEGORIES = [ 'preferences', 'analytics', 'marketing' ];
const KEYS       = [
	'preferences' => 'p',
	'analytics'   => 'a',
	'marketing'   => 'm',
];
const MAX_CUSTOM = 20;

\add_action( 'admin_init', __NAMESPACE__ . '\\register_settings' );
\add_action( 'admin_menu', __NAMESPACE__ . '\\add_page' );
\add_filter( 'plugin_action_links_' . \plugin_basename( FILE ), __NAMESPACE__ . '\\add_settings_link' );

/**
 * Stored settings merged with defaults.
 *
 * @return array{version: int, days: int, title: string, message: string, categories: array<string, bool>, category_texts: array<string, array{name: string, desc: string}>, custom_categories: list<array{id: string, name: string, desc: string}>, gtm_id: string, gravity_datalayer: bool, gf_recaptcha_net: bool}
 */
function get_config(): array {
	$saved = (array) \get_option( OPTION, [] );

	return [
		'version'           => \max( 1, (int) ( $saved['version'] ?? 1 ) ),
		'days'              => \min( 395, \max( 30, (int) ( $saved['days'] ?? 180 ) ) ),
		'title'             => (string) ( $saved['title'] ?? '' ),
		'message'           => (string) ( $saved['message'] ?? '' ),
		'categories'        => \array_combine( CATEGORIES, \array_map( fn( $c ) => (bool) ( $saved['categories'][ $c ] ?? true ), CATEGORIES ) ),
		'category_texts'    => sanitize_category_texts( $saved['category_texts'] ?? [] ),
		'custom_categories' => sanitize_custom_categories( $saved['custom_categories'] ?? [] ),
		'gtm_id'            => sanitize_gtm_id( $saved['gtm_id'] ?? '' ),
		'gravity_datalayer' => ! empty( $saved['gravity_datalayer'] ),
		'gf_recaptcha_net'  => ! empty( $saved['gf_recaptcha_net'] ),
	];
}

/**
 * Translated default texts, before any settings override.
 *
 * @return array<string, string>
 */
function default_texts(): array {
	return [
		'title'         => \__( 'We use cookies', 'isudev-consent' ),
		'message'       => \__( 'We use necessary cookies to run the site. With your consent we also use analytics and marketing cookies to see how the site is used and to show relevant ads. You can change your choice at any time in cookie settings.', 'isudev-consent' ),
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
	return (array) \apply_filters( 'isudev_consent_categories', $categories );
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
 * Sanitize the option.
 *
 * @param mixed $value Raw value.
 * @return array<string, mixed>
 */
function sanitize( $value ): array {
	$value = (array) $value;

	return [
		'version'           => \max( 1, (int) ( $value['version'] ?? 1 ) ),
		'days'              => \min( 395, \max( 30, (int) ( $value['days'] ?? 180 ) ) ),
		'title'             => \sanitize_text_field( (string) ( $value['title'] ?? '' ) ),
		'message'           => \sanitize_textarea_field( (string) ( $value['message'] ?? '' ) ),
		'categories'        => \array_combine( CATEGORIES, \array_map( fn( $c ) => ! empty( $value['categories'][ $c ] ), CATEGORIES ) ),
		'category_texts'    => sanitize_category_texts( $value['category_texts'] ?? [] ),
		'custom_categories' => sanitize_custom_categories( $value['custom_categories'] ?? [] ),
		'gtm_id'            => sanitize_gtm_id( $value['gtm_id'] ?? '' ),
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
 * The settings page.
 *
 * @return void
 */
function render_page(): void {
	if ( ! \current_user_can( CAPABILITY ) ) {
		return;
	}

	$settings = get_config();
	$texts    = get_texts();
	$defaults = default_texts();
	$name     = static fn( string $key ): string => \esc_attr( OPTION . '[' . $key . ']' );
	?>
	<div class="wrap">
		<h1><?php \esc_html_e( 'Cookie consent', 'isudev-consent' ); ?></h1>
		<form method="post" action="options.php">
			<?php \settings_fields( 'isudev_consent' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ic-gtm-id"><?php \esc_html_e( 'Google Tag Manager', 'isudev-consent' ); ?></label></th>
					<td>
						<input type="text" id="ic-gtm-id" class="regular-text code" name="<?php echo $name( 'gtm_id' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in $name. ?>" value="<?php echo \esc_attr( $settings['gtm_id'] ); ?>" placeholder="GTM-XXXXXXX" pattern="GTM-[A-Za-z0-9]{4,12}" autocomplete="off">
						<p class="description"><?php \esc_html_e( 'Container ID, e.g. GTM-ABC1234. Leave empty to load no tag. Consent Mode v2 is set before GTM.', 'isudev-consent' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ic-title"><?php \esc_html_e( 'Title', 'isudev-consent' ); ?></label></th>
					<td><input type="text" id="ic-title" class="regular-text" name="<?php echo $name( 'title' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in $name. ?>" value="<?php echo \esc_attr( $settings['title'] ); ?>" placeholder="<?php echo \esc_attr( $texts['title'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><?php \esc_html_e( 'Gravity Forms reCAPTCHA', 'isudev-consent' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo $name( 'gf_recaptcha_net' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in $name. ?>" value="1"<?php \checked( $settings['gf_recaptcha_net'] ); ?>> <?php \esc_html_e( 'Load GF CAPTCHA from recaptcha.net', 'isudev-consent' ); ?></label>
						<p class="description"><?php \esc_html_e( 'Replaces the Gravity Forms reCAPTCHA script host to avoid unnecessary google.com cookies.', 'isudev-consent' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ic-message"><?php \esc_html_e( 'Message', 'isudev-consent' ); ?></label></th>
					<td><textarea id="ic-message" class="large-text" rows="4" name="<?php echo $name( 'message' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in $name. ?>" placeholder="<?php echo \esc_attr( $texts['message'] ); ?>"><?php echo \esc_textarea( $settings['message'] ); ?></textarea>
					<p class="description"><?php \esc_html_e( 'Empty = the default text. The privacy policy link comes from Settings → Privacy.', 'isudev-consent' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><?php \esc_html_e( 'Categories', 'isudev-consent' ); ?></th>
					<td>
						<table class="widefat striped" role="presentation" style="max-width:960px">
							<thead><tr><th style="width:110px"><?php \esc_html_e( 'Shown', 'isudev-consent' ); ?></th><th style="width:30%"><?php \esc_html_e( 'Name', 'isudev-consent' ); ?></th><th><?php \esc_html_e( 'Description', 'isudev-consent' ); ?></th></tr></thead>
							<tbody>
								<?php foreach ( [ 'necessary', ...CATEGORIES ] as $category ) : ?>
									<tr>
										<td>
											<?php if ( 'necessary' === $category ) : ?>
												<?php echo \esc_html( $defaults['always'] ); ?>
											<?php else : ?>
												<input type="checkbox" name="<?php echo $name( 'categories' ) . '[' . \esc_attr( $category ) . ']'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped. ?>" value="1" aria-label="<?php echo \esc_attr( $defaults[ $category ] ); ?>"<?php \checked( $settings['categories'][ $category ] ); ?>>
											<?php endif; ?>
											<br><code><?php echo \esc_html( $category ); ?></code>
										</td>
										<td><input type="text" class="widefat" name="<?php echo $name( 'category_texts' ) . '[' . \esc_attr( $category ) . '][name]'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped. ?>" value="<?php echo \esc_attr( $settings['category_texts'][ $category ]['name'] ); ?>" placeholder="<?php echo \esc_attr( $defaults[ $category ] ); ?>" aria-label="<?php \esc_attr_e( 'Name', 'isudev-consent' ); ?>"></td>
										<td><textarea class="widefat" rows="2" name="<?php echo $name( 'category_texts' ) . '[' . \esc_attr( $category ) . '][desc]'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped. ?>" placeholder="<?php echo \esc_attr( $defaults[ $category . '_d' ] ); ?>" aria-label="<?php \esc_attr_e( 'Description', 'isudev-consent' ); ?>"><?php echo \esc_textarea( $settings['category_texts'][ $category ]['desc'] ); ?></textarea></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
						<p class="description"><?php \esc_html_e( 'Show only the categories the site really uses. Empty name or description = the default text. Consent Mode: preferences = functionality/personalization storage, analytics = analytics_storage, marketing = ad_storage, ad_user_data, ad_personalization.', 'isudev-consent' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php \esc_html_e( 'Custom categories', 'isudev-consent' ); ?></th>
					<td>
						<table class="widefat striped" role="presentation" style="max-width:960px">
							<thead><tr><th style="width:160px"><?php \esc_html_e( 'ID', 'isudev-consent' ); ?></th><th style="width:25%"><?php \esc_html_e( 'Name', 'isudev-consent' ); ?></th><th><?php \esc_html_e( 'Description', 'isudev-consent' ); ?></th><th style="width:90px"></th></tr></thead>
							<tbody id="ic-custom-rows">
								<?php
								foreach ( $settings['custom_categories'] as $index => $category ) {
									render_custom_category_row( (string) $index, $category );
								}
								?>
							</tbody>
						</table>
						<template id="ic-custom-template"><?php render_custom_category_row( '__i__', [] ); ?></template>
						<p><button type="button" class="button" id="ic-custom-add"><?php \esc_html_e( 'Add category', 'isudev-consent' ); ?></button></p>
						<p class="description"><?php \esc_html_e( 'Shown in the banner after the built-in categories. The ID (lowercase letters, digits, - and _; empty = made from the name) is used in the cookie, the dataLayer consent object and to release <script type="text/plain" data-consent="ID">. Custom categories do not change Google Consent Mode. Raise the policy version after adding one.', 'isudev-consent' ); ?></p>
						<script>
						( () => {
							const rows = document.getElementById( 'ic-custom-rows' );
							const template = document.getElementById( 'ic-custom-template' );
							let next = rows.children.length;

							document.getElementById( 'ic-custom-add' ).addEventListener( 'click', () => {
								rows.insertAdjacentHTML( 'beforeend', template.innerHTML.replaceAll( '__i__', String( next++ ) ) );
								rows.lastElementChild.querySelector( 'input' ).focus();
							} );
							rows.addEventListener( 'click', ( e ) => e.target.closest( '.ic-custom-remove' )?.closest( 'tr' ).remove() );
						} )();
						</script>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ic-version"><?php \esc_html_e( 'Policy version', 'isudev-consent' ); ?></label></th>
					<td><input type="number" min="1" id="ic-version" class="small-text" name="<?php echo $name( 'version' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in $name. ?>" value="<?php echo \esc_attr( (string) $settings['version'] ); ?>">
					<p class="description"><?php \esc_html_e( 'Raise it after adding a new tool or purpose: every visitor is asked again.', 'isudev-consent' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="ic-days"><?php \esc_html_e( 'Remember the choice for (days)', 'isudev-consent' ); ?></label></th>
					<td><input type="number" min="30" max="395" id="ic-days" class="small-text" name="<?php echo $name( 'days' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in $name. ?>" value="<?php echo \esc_attr( (string) $settings['days'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><?php \esc_html_e( 'Google Tag Manager', 'isudev-consent' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo $name( 'gravity_datalayer' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in $name. ?>" value="1"<?php \checked( $settings['gravity_datalayer'] ); ?>> <?php \esc_html_e( 'Add Gravity Forms DataLayer events', 'isudev-consent' ); ?></label>
						<p class="description"><?php \esc_html_e( 'Pushes gform_submit after a successful Gravity Forms submission. Events are sent only after analytics or marketing consent.', 'isudev-consent' ); ?></p>
					</td>
				</tr>
			</table>
			<?php \submit_button(); ?>
		</form>
		<h2><?php \esc_html_e( 'Consent log', 'isudev-consent' ); ?></h2>
		<p><?php \esc_html_e( 'Pseudonymous record of choices (random ID, choices, policy version, time, hashed network address), kept for 2 years, to demonstrate consent. Re-open the banner with any link to #cookie-settings or an element with data-consent-open.', 'isudev-consent' ); ?></p>
		<?php render_log_summary(); ?>
	</div>
	<?php
}

/**
 * One editable custom category row (also used, with index `__i__`, as the "Add category" template).
 *
 * @param string                                           $index    Row index in the posted array.
 * @param array{id?: string, name?: string, desc?: string} $category Saved category.
 * @return void
 */
function render_custom_category_row( string $index, array $category ): void {
	$field = static fn( string $key ): string => \esc_attr( OPTION . '[custom_categories][' . $index . '][' . $key . ']' );
	?>
	<tr>
		<td><input type="text" class="widefat code" name="<?php echo $field( 'id' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in $field. ?>" value="<?php echo \esc_attr( $category['id'] ?? '' ); ?>" pattern="[a-z0-9_\-]{1,32}" maxlength="32" aria-label="<?php \esc_attr_e( 'ID', 'isudev-consent' ); ?>"></td>
		<td><input type="text" class="widefat" name="<?php echo $field( 'name' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in $field. ?>" value="<?php echo \esc_attr( $category['name'] ?? '' ); ?>" aria-label="<?php \esc_attr_e( 'Name', 'isudev-consent' ); ?>"></td>
		<td><textarea class="widefat" rows="2" name="<?php echo $field( 'desc' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in $field. ?>" aria-label="<?php \esc_attr_e( 'Description', 'isudev-consent' ); ?>"><?php echo \esc_textarea( $category['desc'] ?? '' ); ?></textarea></td>
		<td><button type="button" class="button-link button-link-delete ic-custom-remove"><?php \esc_html_e( 'Remove', 'isudev-consent' ); ?></button></td>
	</tr>
	<?php
}
