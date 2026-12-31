<?php
/**
 * Test page and settings for tests/banner.js: wp eval-file tests/setup.php '{"theme":"light"}' (settings on top of the defaults of a new site).
 * Overwrites the plugin's settings: run it on a disposable site only.
 *
 * @package IsuDev\Consent
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Page content under test.

$isudev_consent_values = (array) json_decode( $args[0] ?? '{}', true );
update_option(
	'isudev_consent',
	$isudev_consent_values + [
		'block_embeds' => true,
		'float_button' => true,
	]
);

$isudev_consent_page = get_page_by_path( 'consent-test' );
kses_remove_filters();
wp_insert_post(
	[
		'ID'           => $isudev_consent_page ? $isudev_consent_page->ID : 0,
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Consent test',
		'post_name'    => 'consent-test',
		'post_content' => wp_slash(
			'<!-- wp:html --><script type="text/plain" data-consent="analytics">window.runs=(window.runs||0)+1</script>
<script type="text/plain" data-consent="necessary">window.necessary=1</script>
<script type="text/plain" data-consent="analytics" src="https://lib.test/lib.js"></script>
<script type="text/plain" data-consent="analytics">window.order=typeof window.LIB</script>
<iframe width="560" height="315" src="https://www.youtube.com/embed/abc?a=1&amp;b=2" title="Film"></iframe>
<iframe width="300" height="200" src="https://www.google.com/maps/embed?pb=1" title="Mapa"></iframe>
<iframe width="300" height="100" src="https://own.test/frame" title="Own"></iframe>
<script async src="https://platform.twitter.com/widgets.js"></script><!-- /wp:html -->
<!-- wp:embed {"url":"https://youtu.be/abc","type":"video","providerNameSlug":"youtube","responsive":true,"className":"wp-embed-aspect-16-9 wp-has-aspect-ratio"} --><figure class="wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube wp-embed-aspect-16-9 wp-has-aspect-ratio"><div class="wp-block-embed__wrapper"><iframe width="500" height="281" src="https://www.youtube.com/embed/xyz" title="Embed"></iframe></div></figure><!-- /wp:embed -->'
		),
	]
);
