<?php
/**
 * Consent log: table {prefix}isudev_consent_log and public POST /wp-json/isudev-consent/v1/log (sent with
 * sendBeacon). Pseudonymous: random consent ID from the cookie, choices, policy version, action, time and a salted
 * hash of the truncated network address (IPv4 /24, IPv6 /48). Rate limited per network; rows older than 2 years
 * are pruned daily. Used to demonstrate consent (GDPR art. 7(1)).
 *
 * @package IsuDev\Consent
 */

declare( strict_types = 1 );

namespace IsuDev\Consent;

defined( 'ABSPATH' ) || exit;

const DB_VERSION        = '3';
const DB_VERSION_OPTION = 'isudev_consent_db';
const RATE_LIMIT        = 120; // Per 10 minutes and network. High on purpose: behind a proxy many visitors share one address.
const PRUNE_HOOK        = 'isudev_consent_prune';

\add_action( 'init', __NAMESPACE__ . '\\maybe_install' );
\add_action( 'admin_init', __NAMESPACE__ . '\\schedule_prune' );
\add_action( PRUNE_HOOK, __NAMESPACE__ . '\\prune_log' );
\add_action( 'admin_post_isudev_consent_export', __NAMESPACE__ . '\\export_log' );
\add_action( 'rest_api_init', __NAMESPACE__ . '\\register_route' );

/**
 * Table name.
 *
 * @return string
 */
function log_table(): string {
	global $wpdb;

	return $wpdb->prefix . 'isudev_consent_log';
}

/**
 * Create or update the table when the schema version changes.
 *
 * @return void
 */
function maybe_install(): void {
	if ( DB_VERSION !== \get_option( DB_VERSION_OPTION ) ) {
		install_log_table();
	}
}

/**
 * Create the table.
 *
 * @return void
 */
function install_log_table(): void {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	\dbDelta(
		'CREATE TABLE ' . log_table() . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		consent_id char(36) NOT NULL,
		choices text NOT NULL,
		action varchar(20) NOT NULL,
		version smallint(5) unsigned NOT NULL,
		ip_hash char(64) NOT NULL,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY consent_id (consent_id),
		KEY created_at (created_at),
		KEY network (ip_hash,created_at)
	) {$wpdb->get_charset_collate()};"
	);

	\update_option( DB_VERSION_OPTION, DB_VERSION, true ); // Autoloaded: read on every request.
}

/**
 * Public route (anonymous visitors give consent too).
 *
 * @return void
 */
function register_route(): void {
	\register_rest_route(
		'isudev-consent/v1',
		'/log',
		[
			'methods'             => 'POST',
			'callback'            => __NAMESPACE__ . '\\store',
			'permission_callback' => '__return_true',
			'args'                => [
				'id'     => [
					'type'     => 'string',
					'required' => true,
					'pattern'  => '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$',
				],
				'v'      => [
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => MAX_VERSION,
				],
				'c'      => [ 'type' => 'object' ],
				'action' => [
					'type' => 'string',
					'enum' => [ 'accept_all', 'reject_all', 'custom' ],
				],
			],
		]
	);
}

/**
 * Salted hash of the truncated client address.
 *
 * @return string
 */
function ip_hash(): string {
	/**
	 * Filter the client address, e.g. to read the header set by a trusted proxy (Cloudflare, load balancer).
	 *
	 * @param string $ip Address from REMOTE_ADDR.
	 */
	$ip  = (string) \apply_filters( 'isudev_consent_client_ip', \wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated below.
	$raw = \filter_var( $ip, FILTER_VALIDATE_IP ) ? (string) \inet_pton( $ip ) : '';
	$ip  = '' === $raw ? '' : (string) \inet_ntop( \str_pad( \substr( $raw, 0, \strlen( $raw ) > 4 ? 6 : 3 ), \strlen( $raw ), "\0" ) );

	return \hash_hmac( 'sha256', $ip, \wp_salt( 'nonce' ) );
}

/**
 * Store one choice.
 *
 * @param \WP_REST_Request $request Request.
 * @return \WP_REST_Response|\WP_Error
 */
function store( \WP_REST_Request $request ) {
	global $wpdb;

	$hash  = ip_hash();
	$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ip_hash = %s AND created_at >= %s', log_table(), $hash, \gmdate( 'Y-m-d H:i:s', \time() - 10 * MINUTE_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.

	if ( $count >= RATE_LIMIT ) {
		return new \WP_Error( 'isudev_consent_rate', 'Too many requests.', [ 'status' => 429 ] );
	}

	$choices = (array) $request->get_param( 'c' );
	$flags   = \array_map( fn( $c ) => $c . '=' . ( empty( $choices[ KEYS[ $c ] ] ) ? 0 : 1 ), CATEGORIES );

	// Custom categories: stored under their own ID.
	foreach ( get_categories() as $category ) {
		if ( ! isset( KEYS[ $category['id'] ] ) ) {
			$flags[] = $category['id'] . '=' . ( empty( $choices[ $category['key'] ] ) ? 0 : 1 );
		}
	}

	$flags = \implode( ',', $flags );

	$stored = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
		log_table(),
		[
			'consent_id' => (string) $request->get_param( 'id' ),
			'choices'    => $flags,
			'action'     => (string) ( $request->get_param( 'action' ) ?? 'custom' ),
			'version'    => (int) ( $request->get_param( 'v' ) ?? 1 ),
			'ip_hash'    => $hash,
			'created_at' => \current_time( 'mysql', true ),
		]
	);

	if ( ! $stored ) {
		return new \WP_Error( 'isudev_consent_store', 'The choice could not be recorded.', [ 'status' => 500 ] );
	}

	return new \WP_REST_Response( null, 204 );
}

/**
 * Daily retention cleanup.
 *
 * @return void
 */
function schedule_prune(): void {
	if ( ! \wp_next_scheduled( PRUNE_HOOK ) ) {
		\wp_schedule_event( \time() + HOUR_IN_SECONDS, 'daily', PRUNE_HOOK );
	}
}

/**
 * Delete rows older than 2 years.
 *
 * @return void
 */
function prune_log(): void {
	global $wpdb;

	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', log_table(), \gmdate( 'Y-m-d H:i:s', \time() - 2 * YEAR_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
}

/**
 * Download the whole log as CSV (evidence for an audit or a visitor's question, found by the consent ID the visitor
 * sees in the banner settings).
 *
 * @return void
 */
function export_log(): void {
	global $wpdb;

	if ( ! \current_user_can( CAPABILITY ) ) {
		\wp_die( \esc_html__( 'You are not allowed to do this.', 'isudev-consent' ), '', [ 'response' => 403 ] );
	}

	\check_admin_referer( 'isudev_consent_export' );
	\nocache_headers();
	\header( 'Content-Type: text/csv; charset=utf-8' );
	\header( 'Content-Disposition: attachment; filename="consent-log-' . \gmdate( 'Y-m-d' ) . '.csv"' );

	$out  = \fopen( 'php://output', 'w' );
	$last = 0;

	if ( ! $out ) {
		exit;
	}

	\fputcsv( $out, [ 'consent_id', 'date_utc', 'action', 'choices', 'policy_version' ], ',', '"', '' );

	do {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table, admin only.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, consent_id, created_at, action, choices, version FROM %i WHERE id > %d ORDER BY id LIMIT 1000', log_table(), $last ), ARRAY_A );

		foreach ( $rows as $row ) {
			$last = (int) $row['id'];
			unset( $row['id'] );
			\fputcsv( $out, $row, ',', '"', '' );
		}
	} while ( $rows );

	exit;
}

/**
 * Totals for the settings page (last 30 days).
 *
 * @return void
 */
function render_log_summary(): void {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table, admin only.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT action, COUNT(*) AS n FROM %i WHERE created_at >= %s GROUP BY action', log_table(), \gmdate( 'Y-m-d H:i:s', \time() - 30 * DAY_IN_SECONDS ) ), ARRAY_A );

	if ( ! $rows ) {
		echo '<p>' . \esc_html__( 'No choices recorded in the last 30 days.', 'isudev-consent' ) . '</p>';
		return;
	}

	$labels = [
		'accept_all' => \__( 'Accepted all', 'isudev-consent' ),
		'reject_all' => \__( 'Rejected all', 'isudev-consent' ),
		'custom'     => \__( 'Custom choice', 'isudev-consent' ),
	];

	echo '<table class="widefat striped" style="max-width:420px"><thead><tr><th>' . \esc_html__( 'Last 30 days', 'isudev-consent' ) . '</th><th>' . \esc_html__( 'Choices', 'isudev-consent' ) . '</th><th>%</th></tr></thead><tbody>';

	$total = \array_sum( \array_column( $rows, 'n' ) );

	foreach ( $rows as $row ) {
		\printf( '<tr><td>%s</td><td>%d</td><td>%d%%</td></tr>', \esc_html( $labels[ $row['action'] ] ?? $row['action'] ), (int) $row['n'], (int) \round( 100 * $row['n'] / $total ) );
	}

	echo '</tbody></table>';
}
