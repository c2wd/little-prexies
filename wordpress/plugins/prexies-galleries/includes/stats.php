<?php
/**
 * Download stats: how often each photo is downloaded or cropped, per size, per day.
 * No visitor data is stored (no IPs, no cookies). Editors' own downloads and obvious bots aren't counted.
 */

namespace Prexies\Galleries;

defined( 'ABSPATH' ) || exit;

const STATS_DB_VERSION = '1';

function stats_table(): string {
	global $wpdb;
	return $wpdb->prefix . 'prexies_downloads';
}

/** Create/upgrade the table (on activation, and lazily if the plugin was updated in place). */
function install_stats_table(): void {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = stats_table();
	$charset = $wpdb->get_charset_collate();
	dbDelta(
		"CREATE TABLE $table (
			photo_id bigint(20) unsigned NOT NULL,
			gallery_id bigint(20) unsigned NOT NULL,
			kind varchar(40) NOT NULL,
			day date NOT NULL,
			hits int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (photo_id,kind,day),
			KEY gallery_day (gallery_id,day),
			KEY day (day)
		) $charset;"
	);
	update_option( 'prexies_stats_db', STATS_DB_VERSION );
}
add_action(
	'plugins_loaded',
	function (): void {
		if ( STATS_DB_VERSION !== get_option( 'prexies_stats_db' ) ) {
			install_stats_table();
		}
	}
);

/** Should this request be counted? */
function count_this_request(): bool {
	if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
		return false; // the photographer testing their own galleries
	}
	$ua = strtolower( (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ) );
	return '' !== $ua && ! preg_match( '/bot|crawl|spider|slurp|preview|facebookexternalhit|curl|wget|python-requests|headless/', $ua );
}

/** Record one download ('S'…'original') or crop ('crop:Instagram Portrait'). */
function record_download( int $photo_id, string $kind ): void {
	$gallery = attachment_gallery_id( $photo_id );
	if ( ! $gallery || ! count_this_request() ) {
		return;
	}
	global $wpdb;
	$kind = substr( sanitize_text_field( $kind ), 0, 40 );
	$wpdb->query( // phpcs:ignore WordPress.DB
		$wpdb->prepare(
			'INSERT INTO ' . stats_table() . ' (photo_id, gallery_id, kind, day, hits) VALUES (%d, %d, %s, %s, 1) ON DUPLICATE KEY UPDATE hits = hits + 1', // phpcs:ignore WordPress.DB.PreparedSQL
			$photo_id,
			$gallery,
			$kind,
			gmdate( 'Y-m-d' )
		)
	);
}

/** Crops happen in the browser; the gallery page reports them here (fire-and-forget). */
add_action(
	'rest_api_init',
	function (): void {
		register_rest_route(
			'prexies/v1',
			'/stat',
			[
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'args'                => [
					'photo' => [ 'type' => 'integer', 'required' => true ],
					'kind'  => [ 'type' => 'string', 'required' => true ],
				],
				'callback'            => function ( \WP_REST_Request $r ) {
					$kind = (string) $r['kind'];
					if ( ! preg_match( '/^crop:[A-Za-z\/ -]{1,32}$/', $kind ) ) {
						return new \WP_Error( 'invalid', 'Unknown stat.', [ 'status' => 400 ] );
					}
					$id = (int) $r['photo'];
					if ( 'publish' === get_post_status( attachment_gallery_id( $id ) ) && ! get_post_meta( $id, '_prexies_hidden', true ) ) {
						record_download( $id, $kind );
					}
					return rest_ensure_response( [ 'ok' => true ] );
				},
			]
		);
	}
);

/* ------------------------------------------------------------------ */
/* Queries                                                             */
/* ------------------------------------------------------------------ */
function stats_for_gallery( int $gallery_id ): array {
	global $wpdb;
	$t      = stats_table();
	$total  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(hits),0) FROM $t WHERE gallery_id = %d", $gallery_id ) ); // phpcs:ignore WordPress.DB
	$week   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(hits),0) FROM $t WHERE gallery_id = %d AND day >= %s", $gallery_id, gmdate( 'Y-m-d', strtotime( '-6 days' ) ) ) ); // phpcs:ignore WordPress.DB
	$kinds  = $wpdb->get_results( $wpdb->prepare( "SELECT kind, SUM(hits) AS n FROM $t WHERE gallery_id = %d GROUP BY kind ORDER BY n DESC", $gallery_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
	$photos = $wpdb->get_results( $wpdb->prepare( "SELECT photo_id, SUM(hits) AS n FROM $t WHERE gallery_id = %d GROUP BY photo_id ORDER BY n DESC LIMIT 6", $gallery_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
	return [ 'total' => $total, 'week' => $week, 'kinds' => $kinds, 'top' => $photos ];
}

/** photo_id => total, for one gallery (Photos panel badges). */
function photo_download_counts( int $gallery_id ): array {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT photo_id, SUM(hits) AS n FROM ' . stats_table() . ' WHERE gallery_id = %d GROUP BY photo_id', $gallery_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
	return array_column( $rows, 'n', 'photo_id' );
}

function gallery_download_totals(): array {
	global $wpdb;
	$rows = $wpdb->get_results( 'SELECT gallery_id, SUM(hits) AS n FROM ' . stats_table() . ' GROUP BY gallery_id', ARRAY_A ); // phpcs:ignore WordPress.DB
	return array_column( $rows, 'n', 'gallery_id' );
}

/* ------------------------------------------------------------------ */
/* Admin                                                               */
/* ------------------------------------------------------------------ */
add_action(
	'add_meta_boxes_' . CPT,
	function (): void {
		add_meta_box( 'prexies_stats', __( 'Downloads', 'prexies-galleries' ), __NAMESPACE__ . '\\render_stats_box', CPT, 'normal', 'high' ); // registered after Photos, so it sits right under it
	}
);

/* A box order saved from dragging boxes around may still put Downloads in the sidebar: move it under Photos. */
add_filter(
	'get_user_option_meta-box-order_' . CPT,
	function ( $order ) {
		if ( ! is_array( $order ) || ! isset( $order['side'] ) ) {
			return $order;
		}
		$side = array_filter( explode( ',', (string) $order['side'] ) );
		if ( ! in_array( 'prexies_stats', $side, true ) ) {
			return $order;
		}
		$order['side'] = implode( ',', array_diff( $side, [ 'prexies_stats' ] ) );
		$normal        = array_values( array_diff( array_filter( explode( ',', (string) ( $order['normal'] ?? '' ) ) ), [ 'prexies_stats' ] ) );
		$at            = array_search( 'prexies_photos', $normal, true );
		array_splice( $normal, false === $at ? count( $normal ) : $at + 1, 0, [ 'prexies_stats' ] );
		$order['normal'] = implode( ',', $normal );
		return $order;
	}
);

function render_stats_box( \WP_Post $post ): void {
	$s = stats_for_gallery( $post->ID );
	if ( ! $s['total'] ) {
		echo '<p>' . esc_html__( 'No downloads yet.', 'prexies-galleries' ) . '</p>';
		return;
	}
	printf(
		'<p style="font-size:14px"><strong style="font-size:22px">%s</strong> %s<br><span class="description">%s</span></p>',
		esc_html( number_format_i18n( $s['total'] ) ),
		esc_html__( 'downloads & crops', 'prexies-galleries' ),
		/* translators: %s: number */
		esc_html( sprintf( __( '%s in the last 7 days', 'prexies-galleries' ), number_format_i18n( $s['week'] ) ) )
	);
	echo '<table class="widefat striped" style="margin-bottom:10px;max-width:420px"><tbody>';
	foreach ( $s['kinds'] as $k ) {
		$label = str_starts_with( $k['kind'], 'crop:' ) ? __( 'Crop', 'prexies-galleries' ) . ' · ' . substr( $k['kind'], 5 ) : ( 'original' === $k['kind'] ? __( 'Original', 'prexies-galleries' ) : $k['kind'] );
		printf( '<tr><td>%s</td><td style="text-align:right">%s</td></tr>', esc_html( $label ), esc_html( number_format_i18n( (int) $k['n'] ) ) );
	}
	echo '</tbody></table><p><strong>' . esc_html__( 'Most downloaded', 'prexies-galleries' ) . '</strong></p><div style="display:grid;grid-template-columns:repeat(auto-fill,150px);gap:8px">';
	foreach ( $s['top'] as $p ) {
		$thumb = wp_get_attachment_image_src( (int) $p['photo_id'], 'thumbnail' );
		printf(
			'<div style="position:relative;width:150px;height:150px"><img src="%s" alt="" width="150" height="150" style="width:150px;height:150px;object-fit:cover;display:block"><span style="position:absolute;right:4px;bottom:4px;background:#1d2327;color:#fff;font-size:12px;padding:2px 6px;border-radius:2px">%s</span></div>',
			esc_url( $thumb ? $thumb[0] : '' ),
			esc_html( number_format_i18n( (int) $p['n'] ) )
		);
	}
	echo '</div>';
}

/* "Downloads" column on the galleries list. */
add_filter(
	'manage_' . CPT . '_posts_columns',
	function ( array $cols ): array {
		$cols['px_downloads'] = __( 'Downloads', 'prexies-galleries' );
		return $cols;
	},
	20
);
add_action(
	'manage_' . CPT . '_posts_custom_column',
	function ( string $col, int $post_id ): void {
		static $totals = null;
		if ( 'px_downloads' === $col ) {
			$totals = $totals ?? gallery_download_totals();
			echo esc_html( number_format_i18n( (int) ( $totals[ $post_id ] ?? 0 ) ) );
		}
	},
	10,
	2
);

/* Dashboard: this week's most downloaded galleries. */
add_action(
	'wp_dashboard_setup',
	function (): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'prexies_stats',
			__( 'Prexies galleries: downloads this week', 'prexies-galleries' ),
			function (): void {
				global $wpdb;
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT gallery_id, SUM(hits) AS n FROM ' . stats_table() . ' WHERE day >= %s GROUP BY gallery_id ORDER BY n DESC LIMIT 8', gmdate( 'Y-m-d', strtotime( '-6 days' ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
				if ( ! $rows ) {
					echo '<p>' . esc_html__( 'No downloads in the last 7 days.', 'prexies-galleries' ) . '</p>';
					return;
				}
				echo '<table class="widefat striped"><tbody>';
				foreach ( $rows as $r ) {
					printf( '<tr><td><a href="%s">%s</a></td><td style="text-align:right">%s</td></tr>', esc_url( (string) get_edit_post_link( (int) $r['gallery_id'] ) ), esc_html( get_the_title( (int) $r['gallery_id'] ) ), esc_html( number_format_i18n( (int) $r['n'] ) ) );
				}
				echo '</tbody></table>';
			}
		);
	}
);

/* Remove a photo's stats with the photo. */
add_action(
	'delete_attachment',
	function ( int $id ): void {
		global $wpdb;
		$wpdb->delete( stats_table(), [ 'photo_id' => $id ], [ '%d' ] ); // phpcs:ignore WordPress.DB
	}
);
