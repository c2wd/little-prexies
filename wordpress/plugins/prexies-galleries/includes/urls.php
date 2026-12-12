<?php
/**
 * Gallery addresses carry the school year of the event: /galleries/2026-27/wash-high-vs-fort-cherry/
 *
 * The post slug stays the gallery's ID everywhere (favorites, search, REST), so it must be unique.
 * When the same matchup comes round in a later season, its slug becomes "wash-high-vs-fort-cherry-2027-28"
 * instead of WordPress's "-2", and the address still reads /galleries/2027-28/wash-high-vs-fort-cherry/.
 * Old addresses (/galleries/<slug>/) redirect to the new ones.
 *
 * @package Prexies\Galleries
 */

namespace Prexies\Galleries;

defined( 'ABSPATH' ) || exit;

const URLS_VERSION = '2'; // bump to re-flush the rewrite rules after changing them

/** "2026-27" from the event date (or the Season term when there's no date); '' if neither. */
function gallery_season( int $id ): string {
	$date = (string) get_post_meta( $id, '_px_event_date', true );
	// While the editor is saving, the date being saved hasn't reached the meta yet.
	if ( isset( $_POST['px_event_date'], $_POST['post_ID'] ) && (int) $_POST['post_ID'] === $id ) { // phpcs:ignore WordPress.Security.NonceVerification
		$date = sanitize_text_field( wp_unslash( $_POST['px_event_date'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
	}
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return current_school_year( (int) strtotime( $date . ' 12:00:00 UTC' ) );
	}
	foreach ( (array) get_the_terms( $id, 'season' ) as $term ) {
		if ( $term instanceof \WP_Term && preg_match( '/^\d{4}-\d{2}$/', $term->slug ) ) {
			return $term->slug;
		}
	}
	return '';
}

/** The slug as shown in the address: drops a trailing "-2027-28" when it is the gallery's own season. */
function gallery_url_name( string $slug, string $season ): string {
	$tail = '-' . $season;
	return $season && str_ends_with( $slug, $tail ) && strlen( $slug ) > strlen( $tail ) ? substr( $slug, 0, -strlen( $tail ) ) : $slug;
}

/** The published gallery at /galleries/<season>/<name>/, or 0. */
function find_gallery_by_url( string $season, string $name ): int {
	global $wpdb;
	$name = sanitize_title( $name );
	if ( '' === $name ) {
		return 0;
	}
	$ids = array_map(
		'intval',
		$wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND ( post_name = %s OR post_name LIKE %s ) ORDER BY ID",
				CPT,
				$name,
				$wpdb->esc_like( $name . '-' ) . '%'
			)
		)
	);
	$ids = array_values( array_filter( $ids, fn( $id ) => gallery_url_name( get_post_field( 'post_name', $id ), gallery_season( $id ) ) === $name ) );
	foreach ( $ids as $id ) {
		if ( gallery_season( $id ) === $season ) {
			return $id;
		}
	}
	return $ids[0] ?? 0; // a season that doesn't match: the redirect below fixes the address
}

/** Gallery from a pasted address or slug (removal requests, CLI). */
function find_gallery_by_text( string $text ): int {
	if ( preg_match( '#/galleries/(?:(\d{4}-\d{2})/)?([a-z0-9-]+)#i', $text, $m ) ) {
		$id = find_gallery_by_url( (string) $m[1], $m[2] );
		if ( $id ) {
			return $id;
		}
		$text = $m[2];
	}
	$p = get_page_by_path( sanitize_title( $text ), OBJECT, CPT );
	return $p ? (int) $p->ID : 0;
}

add_action(
	'init',
	function (): void {
		add_rewrite_rule( '^galleries/(\d{4}-\d{2})/?$', 'index.php?px_season_only=$matches[1]', 'top' );
		add_rewrite_rule( '^galleries/(\d{4}-\d{2})/([^/]+)/?$', 'index.php?px_season=$matches[1]&px_gname=$matches[2]', 'top' );
		if ( get_option( 'prexies_urls_v' ) !== URLS_VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'prexies_urls_v', URLS_VERSION );
			bust_cache(); // cached gallery data holds the old links
		}
	},
	20 // after the post type is registered
);

add_filter( 'query_vars', fn( array $v ) => array_merge( $v, [ 'px_season', 'px_gname', 'px_season_only' ] ) );

add_filter(
	'request',
	function ( array $qv ): array {
		if ( empty( $qv['px_gname'] ) ) {
			return $qv;
		}
		$id = find_gallery_by_url( (string) ( $qv['px_season'] ?? '' ), (string) $qv['px_gname'] );
		return $id ? [ 'post_type' => CPT, 'p' => $id ] : [ 'error' => '404' ];
	}
);

add_filter(
	'post_type_link',
	function ( string $link, \WP_Post $post ): string {
		if ( CPT !== $post->post_type || 'publish' !== $post->post_status || '' === $post->post_name ) {
			return $link;
		}
		$season = gallery_season( $post->ID );
		return $season ? home_url( user_trailingslashit( "galleries/$season/" . gallery_url_name( $post->post_name, $season ) ) ) : $link;
	},
	10,
	2
);

/** Same matchup in another season: "name-2027-28" rather than "name-2". */
add_filter(
	'wp_unique_post_slug',
	function ( string $slug, int $post_id, string $status, string $type, int $parent, string $original ): string {
		if ( CPT !== $type || $slug === $original ) {
			return $slug; // not a gallery, or no clash
		}
		$season = gallery_season( $post_id );
		$base   = $original;
		if ( ! $season || '' === $base ) {
			return $slug;
		}
		$others = get_posts( [ 'post_type' => CPT, 'post_status' => [ 'publish', 'draft', 'pending', 'private', 'future' ], 'posts_per_page' => -1, 'fields' => 'ids', 'exclude' => [ $post_id ] ] );
		foreach ( $others as $other ) {
			$s = gallery_season( $other );
			if ( $s === $season && gallery_url_name( get_post_field( 'post_name', $other ), $s ) === $base ) {
				return $slug; // a real duplicate within the same season: keep WordPress's -2
			}
		}
		$candidate = "$base-$season";
		$taken     = get_page_by_path( $candidate, OBJECT, CPT );
		return $taken && (int) $taken->ID !== $post_id ? $slug : $candidate;
	},
	10,
	6
);

/** Send old and outdated addresses to the current one. */
add_action(
	'template_redirect',
	function (): void {
		$season_only = get_query_var( 'px_season_only' );
		if ( $season_only ) {
			wp_safe_redirect( get_post_type_archive_link( CPT ), 301 );
			exit;
		}
		if ( ! is_singular( CPT ) || is_preview() ) {
			return;
		}
		$want = get_permalink();
		$path = fn( string $u ) => untrailingslashit( (string) wp_parse_url( $u, PHP_URL_PATH ) );
		$here = (string) wp_parse_url( add_query_arg( [] ), PHP_URL_PATH );
		if ( $want && $path( $want ) !== untrailingslashit( $here ) ) {
			$qs = (string) wp_parse_url( add_query_arg( [] ), PHP_URL_QUERY );
			wp_safe_redirect( $want . ( $qs ? '?' . $qs : '' ), 301 );
			exit;
		}
	},
	1
);
