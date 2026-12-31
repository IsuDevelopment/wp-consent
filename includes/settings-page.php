<?php
/**
 * Settings → Cookies: banner, categories, tools and embeds, consent log.
 *
 * @package IsuDev\Consent
 */

declare( strict_types = 1 );

namespace IsuDev\Consent;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- field_name() and checked() return escaped attributes.

\add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_settings_assets' );

/**
 * Core colour picker, only on this page.
 *
 * @param string $hook Admin page.
 * @return void
 */
function enqueue_settings_assets( string $hook ): void {
	if ( 'settings_page_isudev-consent' !== $hook ) {
		return;
	}

	\wp_enqueue_style( 'wp-color-picker' );
	\wp_enqueue_script( 'wp-color-picker' );
	\wp_add_inline_script( 'wp-color-picker', 'jQuery(function($){$("#ic-accent").wpColorPicker();});' );
}

/**
 * Escaped name attribute of a field in the option array.
 *
 * @param string ...$path Keys, e.g. 'categories', 'analytics'.
 * @return string
 */
function field_name( string ...$path ): string {
	return \esc_attr( OPTION . '[' . \implode( '][', $path ) . ']' );
}

/**
 * One checkbox row of the form table.
 *
 * @param string $key         Setting.
 * @param string $heading     Row heading.
 * @param string $label       Checkbox label.
 * @param string $description Help text.
 * @return void
 */
function render_checkbox_row( string $key, string $heading, string $label, string $description ): void {
	?>
	<tr>
		<th scope="row"><?php echo \esc_html( $heading ); ?></th>
		<td>
			<label><input type="checkbox" name="<?php echo field_name( $key ); ?>" value="1"<?php \checked( ! empty( get_config()[ $key ] ) ); ?>> <?php echo \esc_html( $label ); ?></label>
			<p class="description"><?php echo \esc_html( $description ); ?></p>
		</td>
	</tr>
	<?php
}

/**
 * Radio buttons in one line.
 *
 * @param string                $key     Setting.
 * @param string                $heading Row heading.
 * @param array<string, string> $options Value => label.
 * @return void
 */
function render_radio_row( string $key, string $heading, array $options ): void {
	?>
	<tr>
		<th scope="row"><?php echo \esc_html( $heading ); ?></th>
		<td><fieldset><legend class="screen-reader-text"><?php echo \esc_html( $heading ); ?></legend>
			<?php foreach ( $options as $value => $label ) : ?>
				<label style="margin-inline-end:20px !important"><input type="radio" name="<?php echo field_name( $key ); ?>" value="<?php echo \esc_attr( $value ); ?>"<?php \checked( get_config()[ $key ], $value ); ?>> <?php echo \esc_html( $label ); ?></label>
			<?php endforeach; ?>
		</fieldset></td>
	</tr>
	<?php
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
	$defaults = default_texts();
	$gravity  = \class_exists( 'GFForms' );
	?>
	<div class="wrap">
		<h1 class="wp-heading-inline"><?php \esc_html_e( 'Cookie consent', 'isudev-consent' ); ?></h1>
		<a class="page-title-action" href="<?php echo \esc_url( \home_url( '/?isudev-consent-preview' ) ); ?>" target="_blank"><?php \esc_html_e( 'Preview the banner', 'isudev-consent' ); ?></a>
		<hr class="wp-header-end">
		<form method="post" action="options.php">
			<?php \settings_fields( 'isudev_consent' ); ?>

			<h2><?php \esc_html_e( 'Banner', 'isudev-consent' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ic-title"><?php \esc_html_e( 'Title', 'isudev-consent' ); ?></label></th>
					<td><input type="text" id="ic-title" class="regular-text" name="<?php echo field_name( 'title' ); ?>" value="<?php echo \esc_attr( $settings['title'] ); ?>" placeholder="<?php echo \esc_attr( $defaults['title'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="ic-message"><?php \esc_html_e( 'Message', 'isudev-consent' ); ?></label></th>
					<td><textarea id="ic-message" class="large-text" style="max-width:960px" rows="3" name="<?php echo field_name( 'message' ); ?>" placeholder="<?php echo \esc_attr( $defaults['message'] ); ?>"><?php echo \esc_textarea( $settings['message'] ); ?></textarea>
					<p class="description"><?php \esc_html_e( 'Empty = the default text. The privacy policy link comes from Settings → Privacy.', 'isudev-consent' ); ?></p></td>
				</tr>
				<?php
				render_radio_row(
					'position',
					\__( 'Position', 'isudev-consent' ),
					[
						'bar' => \__( 'Bar at the bottom', 'isudev-consent' ),
						'box' => \__( 'Box in the corner', 'isudev-consent' ),
					]
				);
				render_radio_row(
					'theme',
					\__( 'Colours', 'isudev-consent' ),
					[
						'dark'  => \__( 'Dark', 'isudev-consent' ),
						'light' => \__( 'Light', 'isudev-consent' ),
					]
				);
				?>
				<tr>
					<th scope="row"><label for="ic-accent"><?php \esc_html_e( 'Main button colour', 'isudev-consent' ); ?></label></th>
					<td><input type="text" id="ic-accent" name="<?php echo field_name( 'accent' ); ?>" value="<?php echo \esc_attr( $settings['accent'] ); ?>" maxlength="7">
					<p class="description"><?php \esc_html_e( 'Empty = the colour set by the theme. The text colour adjusts itself to stay readable.', 'isudev-consent' ); ?></p></td>
				</tr>
				<?php
				render_checkbox_row(
					'float_button',
					\__( 'Changing the choice', 'isudev-consent' ),
					\__( 'Show a small “Cookie settings” button', 'isudev-consent' ),
					\__( 'Visitors must be able to change their mind as easily as they agreed. The button hides by itself on pages that already have a link to #cookie-settings, e.g. in the footer.', 'isudev-consent' )
				);
				?>
				<tr>
					<th scope="row"><label for="ic-days"><?php \esc_html_e( 'Remember the choice for (days)', 'isudev-consent' ); ?></label></th>
					<td><input type="number" min="30" max="395" id="ic-days" class="small-text" name="<?php echo field_name( 'days' ); ?>" value="<?php echo \esc_attr( (string) $settings['days'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><?php \esc_html_e( 'Ask again', 'isudev-consent' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo field_name( 'ask_again' ); ?>" value="1"> <?php \esc_html_e( 'After saving, ask every visitor for consent again', 'isudev-consent' ); ?></label>
						<p class="description">
							<?php
							/* translators: %d: policy version number. */
							\printf( \esc_html__( 'Use it when a new tool starts using a category. Adding a category does it by itself. Policy version: %d', 'isudev-consent' ), (int) $settings['version'] );
							?>
						</p>
					</td>
				</tr>
			</table>

			<h2><?php \esc_html_e( 'Categories', 'isudev-consent' ); ?></h2>
			<p><?php \esc_html_e( 'Show only the categories the site really uses. Empty name or description = the default text.', 'isudev-consent' ); ?></p>
			<table class="widefat striped" style="max-width:1180px">
				<thead><tr><th style="width:130px"><?php \esc_html_e( 'Shown', 'isudev-consent' ); ?></th><th style="width:30%"><?php \esc_html_e( 'Name', 'isudev-consent' ); ?></th><th><?php \esc_html_e( 'Description', 'isudev-consent' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( [ 'necessary', ...CATEGORIES ] as $category ) : ?>
						<tr>
							<td>
								<?php if ( 'necessary' === $category ) : ?>
									<?php echo \esc_html( $defaults['always'] ); ?>
								<?php else : ?>
									<input type="checkbox" name="<?php echo field_name( 'categories', $category ); ?>" value="1" aria-label="<?php echo \esc_attr( $defaults[ $category ] ); ?>"<?php \checked( $settings['categories'][ $category ] ); ?>>
								<?php endif; ?>
								<br><code><?php echo \esc_html( $category ); ?></code>
							</td>
							<td><input type="text" class="widefat" name="<?php echo field_name( 'category_texts', $category, 'name' ); ?>" value="<?php echo \esc_attr( $settings['category_texts'][ $category ]['name'] ); ?>" placeholder="<?php echo \esc_attr( $defaults[ $category ] ); ?>" aria-label="<?php \esc_attr_e( 'Name', 'isudev-consent' ); ?>"></td>
							<td><textarea class="widefat" rows="2" name="<?php echo field_name( 'category_texts', $category, 'desc' ); ?>" placeholder="<?php echo \esc_attr( $defaults[ $category . '_d' ] ); ?>" aria-label="<?php \esc_attr_e( 'Description', 'isudev-consent' ); ?>"><?php echo \esc_textarea( $settings['category_texts'][ $category ]['desc'] ); ?></textarea></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<details style="margin-top:16px;max-width:1180px"<?php echo $settings['custom_categories'] ? ' open' : ''; ?>>
				<summary style="cursor:pointer;font-weight:600"><?php \esc_html_e( 'Custom categories', 'isudev-consent' ); ?></summary>
				<p><?php \esc_html_e( 'Shown in the banner after the built-in categories. The ID (lowercase letters, digits, - and _; empty = made from the name) releases scripts marked <script type="text/plain" data-consent="ID">. Custom categories do not change Google Consent Mode.', 'isudev-consent' ); ?></p>
				<table class="widefat striped">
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
			</details>
			<script>
			( () => {
				const rows = document.getElementById( 'ic-custom-rows' );
				const template = document.getElementById( 'ic-custom-template' );
				let next = rows.children.length;

				document.getElementById( 'ic-custom-add' ).addEventListener( 'click', () => {
					rows.insertAdjacentHTML( 'beforeend', template.innerHTML.replaceAll( '__i__', String( next++ ) ) );
					rows.lastElementChild.querySelectorAll( 'input' )[ 1 ].focus();
				} );
				rows.addEventListener( 'click', ( event ) => {
					event.target.closest( '.ic-custom-remove' )?.closest( 'tr' ).remove();
				} );
			} )();
			</script>

			<h2><?php \esc_html_e( 'Tools and embedded content', 'isudev-consent' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php
				render_checkbox_row(
					'block_embeds',
					\__( 'Videos, maps, social posts', 'isudev-consent' ),
					\__( 'Load them only after consent', 'isudev-consent' ),
					\__( 'YouTube, Vimeo, Google Maps, Facebook, Instagram, TikTok, X, Spotify and similar wait for marketing consent. Until then the visitor sees a box with a button that loads that one item.', 'isudev-consent' )
				);
				?>
				<tr>
					<th scope="row"><label for="ic-gtm-id"><?php \esc_html_e( 'Google Tag Manager', 'isudev-consent' ); ?></label></th>
					<td>
						<input type="text" id="ic-gtm-id" class="regular-text code" name="<?php echo field_name( 'gtm_id' ); ?>" value="<?php echo \esc_attr( $settings['gtm_id'] ); ?>" placeholder="GTM-XXXXXXX" pattern="\s*[Gg][Tt][Mm]-[A-Za-z0-9]{4,12}\s*" autocomplete="off">
						<p class="description"><?php \esc_html_e( 'Container ID, e.g. GTM-ABC1234. Leave empty to load no tag. Consent Mode v2 is set before GTM.', 'isudev-consent' ); ?></p>
						<p><label><input type="checkbox" name="<?php echo field_name( 'gtm_after_consent' ); ?>" value="1"<?php \checked( $settings['gtm_after_consent'] ); ?>> <?php \esc_html_e( 'Load GTM only after consent', 'isudev-consent' ); ?></label></p>
						<p class="description"><?php \esc_html_e( 'Stricter: nothing is sent to Google before the visitor agrees, but Google Ads and Analytics cannot estimate the missing conversions.', 'isudev-consent' ); ?></p>
					</td>
				</tr>
				<?php
				// Without Gravity Forms the rows would only be noise, unless one is on and may have to be switched off.
				if ( $gravity || $settings['gravity_datalayer'] ) {
					render_checkbox_row(
						'gravity_datalayer',
						'Gravity Forms',
						\__( 'Add Gravity Forms DataLayer events', 'isudev-consent' ),
						\__( 'Pushes gform_submit after a successful Gravity Forms submission. Events are sent only after analytics or marketing consent.', 'isudev-consent' )
					);
				}
				if ( $gravity || $settings['gf_recaptcha_net'] ) {
					render_checkbox_row(
						'gf_recaptcha_net',
						\__( 'Gravity Forms reCAPTCHA', 'isudev-consent' ),
						\__( 'Load GF CAPTCHA from recaptcha.net', 'isudev-consent' ),
						\__( 'Replaces the Gravity Forms reCAPTCHA script host to avoid unnecessary google.com cookies.', 'isudev-consent' )
					);
				}
				?>
			</table>
			<?php \submit_button(); ?>
		</form>

		<h2><?php \esc_html_e( 'Consent log', 'isudev-consent' ); ?></h2>
		<p style="max-width:960px"><?php \esc_html_e( 'Pseudonymous proof of consent: random ID, choices, policy version, time and a hashed network address, kept for 2 years. Visitors see their ID in the cookie settings, so you can find their entry in the CSV file.', 'isudev-consent' ); ?></p>
		<?php render_log_summary(); ?>
		<p><a class="button" href="<?php echo \esc_url( \wp_nonce_url( \admin_url( 'admin-post.php?action=isudev_consent_export' ), 'isudev_consent_export' ) ); ?>"><?php \esc_html_e( 'Download CSV', 'isudev-consent' ); ?></a></p>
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
	?>
	<tr>
		<td><input type="text" class="widefat code" name="<?php echo field_name( 'custom_categories', $index, 'id' ); ?>" value="<?php echo \esc_attr( $category['id'] ?? '' ); ?>" pattern="[a-z0-9_\-]{1,32}" maxlength="32" aria-label="<?php \esc_attr_e( 'ID', 'isudev-consent' ); ?>"></td>
		<td><input type="text" class="widefat" name="<?php echo field_name( 'custom_categories', $index, 'name' ); ?>" value="<?php echo \esc_attr( $category['name'] ?? '' ); ?>" required aria-label="<?php \esc_attr_e( 'Name', 'isudev-consent' ); ?>"></td>
		<td><textarea class="widefat" rows="2" name="<?php echo field_name( 'custom_categories', $index, 'desc' ); ?>" aria-label="<?php \esc_attr_e( 'Description', 'isudev-consent' ); ?>"><?php echo \esc_textarea( $category['desc'] ?? '' ); ?></textarea></td>
		<td><button type="button" class="button-link button-link-delete ic-custom-remove"><?php \esc_html_e( 'Remove', 'isudev-consent' ); ?></button></td>
	</tr>
	<?php
}
