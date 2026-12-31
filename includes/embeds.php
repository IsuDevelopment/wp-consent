<?php
/**
 * Embedded content (YouTube, Vimeo, Google Maps, social posts…) waits for consent. The server only renames the
 * attributes that load it: <iframe src> → data-consent-src, <script src> → type="text/plain" data-consent, for every
 * visitor, so the HTML stays cacheable. consent.js puts a placeholder over the frame and loads it once allowed.
 *
 * Covered: blocks, post content (oEmbed, shortcodes) and text widgets. Not covered: frames added by a page builder's
 * or theme's own JavaScript.
 *
 * @package IsuDev\Consent
 */

declare( strict_types = 1 );

namespace IsuDev\Consent;

defined( 'ABSPATH' ) || exit;

\add_filter( 'render_block', __NAMESPACE__ . '\\block_embeds', 99 );
\add_filter( 'the_content', __NAMESPACE__ . '\\block_embeds', 99 );
\add_filter( 'widget_text_content', __NAMESPACE__ . '\\block_embeds', 99 );
\add_filter( 'widget_custom_html_content', __NAMESPACE__ . '\\block_embeds', 99 );

/**
 * Service behind an embed URL, or '' when it is not a known one.
 *
 * @param string $url Frame or script address.
 * @return string
 */
function embed_service( string $url ): string {
	$parts = \wp_parse_url( \html_entity_decode( \trim( $url ) ) );
	$host  = \strtolower( (string) ( $parts['host'] ?? '' ) );

	if ( '' === $host ) {
		return '';
	}

	if ( \preg_match( '/(^|\.)google\.[a-z.]{2,6}$/', $host ) ) {
		return \str_starts_with( $host, 'maps.' ) || \str_starts_with( (string) ( $parts['path'] ?? '' ), '/maps' ) ? 'Google Maps' : '';
	}

	/**
	 * Filter the blocked services: domain (with its subdomains) => name shown to the visitor.
	 *
	 * @param array<string, string> $services Services.
	 */
	$services = (array) \apply_filters(
		'isudev_consent_embed_services',
		[
			'youtube.com'          => 'YouTube',
			'youtube-nocookie.com' => 'YouTube',
			'vimeo.com'            => 'Vimeo',
			'dailymotion.com'      => 'Dailymotion',
			'facebook.com'         => 'Facebook',
			'facebook.net'         => 'Facebook',
			'instagram.com'        => 'Instagram',
			'tiktok.com'           => 'TikTok',
			'twitter.com'          => 'X (Twitter)',
			'x.com'                => 'X (Twitter)',
			'spotify.com'          => 'Spotify',
			'soundcloud.com'       => 'SoundCloud',
		]
	);

	foreach ( $services as $domain => $service ) {
		if ( $host === $domain || \str_ends_with( $host, '.' . $domain ) ) {
			return (string) $service;
		}
	}

	return '';
}

/**
 * Category that releases embeds: marketing, else preferences, else any the visitor can switch. '' = nothing to ask
 * for, so nothing is blocked.
 *
 * @return string
 */
function embed_category(): string {
	$ids = \array_column( get_categories(), 'id' );

	foreach ( [ 'marketing', 'preferences' ] as $id ) {
		if ( \in_array( $id, $ids, true ) ) {
			return $id;
		}
	}

	return (string) ( $ids[0] ?? '' );
}

/**
 * Hold back the known third-party frames and embed scripts in a piece of HTML.
 *
 * @param mixed $html HTML.
 * @return mixed
 */
function block_embeds( $html ) {
	if ( ! \is_string( $html ) || ( false === \stripos( $html, '<iframe' ) && false === \stripos( $html, '<script' ) ) ) {
		return $html;
	}

	if ( ! get_config()['block_embeds'] || ! is_active() || ( \defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return $html;
	}

	$category = embed_category();

	if ( '' === $category ) {
		return $html;
	}

	$tags = new \WP_HTML_Tag_Processor( $html );

	while ( $tags->next_tag() ) {
		$tag = $tags->get_tag();
		$src = \in_array( $tag, [ 'IFRAME', 'SCRIPT' ], true ) ? $tags->get_attribute( 'src' ) : null;

		// A tag the site owner marked by hand keeps its own category.
		if ( ! \is_string( $src ) || null !== $tags->get_attribute( 'data-consent' ) ) {
			continue;
		}

		$service = embed_service( $src );

		if ( '' === $service ) {
			continue;
		}

		$tags->set_attribute( 'data-consent', $category );

		if ( 'IFRAME' === $tag ) {
			$tags->set_attribute( 'data-consent-src', $src );
			$tags->set_attribute( 'data-consent-service', $service );
			$tags->remove_attribute( 'src' );
		} else {
			$tags->set_attribute( 'type', 'text/plain' );
		}
	}

	return $tags->get_updated_html();
}
