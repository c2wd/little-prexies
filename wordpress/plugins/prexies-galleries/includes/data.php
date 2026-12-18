<?php
/**
 * Data shaping shared by the REST API and the theme.
 * The shapes match the static build's assets/js/data.js so the same front-end scripts run on both.
 */

namespace Prexies\Galleries;

defined( 'ABSPATH' ) || exit;

/** Bumped whenever galleries or photos change; part of every cache key. */
function cache_version(): string {
	$v = get_option( 'prexies_cache_v' );
	if ( ! $v ) {
		$v = (string) time();
		update_option( 'prexies_cache_v', $v, true );
	}
	return $v;
}
function bust_cache(): void {
	update_option( 'prexies_cache_v', (string) microtime( true ), true );
}
add_action( 'save_post_' . CPT, __NAMESPACE__ . '\\bust_cache' );
add_action( 'deleted_post', __NAMESPACE__ . '\\bust_cache' );
add_action( 'add_attachment', fn( $id ) => attachment_gallery_id( (int) $id ) && bust_cache() );
add_action( 'edit_attachment', fn( $id ) => attachment_gallery_id( (int) $id ) && bust_cache() );
add_action( 'set_object_terms', fn( $id, $terms, $tt, $tax ) => in_array( $tax, [ 'jersey', 'photo_type', 'sport', 'level', 'season' ], true ) && bust_cache(), 10, 4 );
foreach ( [ 'created_term', 'edited_term', 'delete_term' ] as $hook ) {
	add_action( $hook, __NAMESPACE__ . '\\bust_cache' );
}

/** Image reference used by the front end's photo() helper: it picks the closest size for a width. */
function image_ref( int $attachment_id ): ?array {
	if ( ! $attachment_id || ! wp_attachment_is_image( $attachment_id ) ) {
		return null;
	}
	$full = wp_get_attachment_image_src( $attachment_id, 'full' );
	if ( ! $full ) {
		return null;
	}
	$grid = wp_get_attachment_image_src( $attachment_id, SIZE_GRID ) ?: $full;
	$view = wp_get_attachment_image_src( $attachment_id, SIZE_VIEW ) ?: $full;
	return [
		'grid' => $grid[0],
		'view' => $view[0],
		'full' => $view[0], // the clean original is never linked; w/h still give its true size
		'w'    => (int) $full[1],
		'h'    => (int) $full[2],
	];
}

/**
 * Format a stored event date (Y-m-d) for display. It's a calendar date, not a moment in time, so it
 * is formatted as-is: through wp_date() it would be read as UTC midnight and shift to the day before
 * in US timezones.
 */
function format_event_date( string $date, string $format ): string {
	$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', substr( $date, 0, 10 ), new \DateTimeZone( 'UTC' ) );
	return $d ? wp_date( $format, $d->getTimestamp(), new \DateTimeZone( 'UTC' ) ) : $date;
}

function event_date( int $gallery_id ): string {
	$date = (string) get_post_meta( $gallery_id, '_px_event_date', true );
	return $date ?: get_the_date( 'Y-m-d', $gallery_id );
}

function first_term_name( int $post_id, string $tax ): string {
	$terms = get_the_terms( $post_id, $tax );
	return $terms && ! is_wp_error( $terms ) ? $terms[0]->name : '';
}

function first_term( int $post_id, string $tax ): ?\WP_Term {
	$terms = get_the_terms( $post_id, $tax );
	return $terms && ! is_wp_error( $terms ) ? $terms[0] : null;
}

/** All of a gallery's levels, in the usual order (Varsity first), then any others A to Z. */
function level_names( int $post_id ): array {
	$terms = get_the_terms( $post_id, 'level' );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return [];
	}
	$names = array_map( fn( $t ) => $t->name, $terms );
	$rank  = array_flip( LEVELS );
	usort( $names, fn( $a, $b ) => ( $rank[ $a ] ?? 999 ) <=> ( $rank[ $b ] ?? 999 ) ?: strcasecmp( $a, $b ) );
	return $names;
}

/** "Varsity", "JH & Varsity", "JH, Varsity & Youth". */
function level_label( array $names ): string {
	if ( count( $names ) < 2 ) {
		return (string) ( $names[0] ?? '' );
	}
	return implode( ', ', array_slice( $names, 0, -1 ) ) . ' & ' . end( $names );
}

/** One gallery in the front end's shape. */
function gallery_data( int $gallery_id ): array {
	$sport   = first_term( $gallery_id, 'sport' );
	$levels  = level_names( $gallery_id );
	$level   = level_label( $levels );
	$date    = event_date( $gallery_id );
	$cover   = (int) get_post_thumbnail_id( $gallery_id );
	$photos  = gallery_photo_ids( $gallery_id );
	$cover   = $cover ?: ( $photos[0] ?? 0 );
	$name    = $sport ? $sport->name : '';
	return [
		'id'        => $gallery_id,
		'slug'      => get_post_field( 'post_name', $gallery_id ),
		'title'     => html_entity_decode( get_the_title( $gallery_id ), ENT_QUOTES ),
		'sport'     => $name,
		'sportSlug' => $sport ? $sport->slug : '',
		'level'     => $level, // all levels, ready to show
		'levels'    => $levels, // each one, for filtering
		'meta'      => trim( $name . ( $level ? ' · ' . $level : '' ), ' ·' ),
		'date'      => format_event_date( $date, 'M d, Y' ),
		'iso'       => $date,
		'season'    => first_term_name( $gallery_id, 'season' ),
		'schoolYear' => gallery_season( $gallery_id ),
		'count'     => count( $photos ),
		'venue'     => (string) get_post_meta( $gallery_id, '_px_venue', true ),
		'opponent'  => (string) get_post_meta( $gallery_id, '_px_opponent', true ),
		'homeAway'  => (string) get_post_meta( $gallery_id, '_px_home_away', true ),
		'img'       => image_ref( $cover ),
		'url'       => get_permalink( $gallery_id ),
	];
}

/** Every published gallery, newest event first (cached until anything changes). */
function galleries_data(): array {
	$key    = 'prexies_galleries_' . VERSION . '_' . cache_version();
	$cached = get_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$ids = get_posts(
		[
			'post_type'      => CPT,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		]
	);
	$out = array_map( __NAMESPACE__ . '\\gallery_data', array_map( 'intval', $ids ) );
	usort( $out, fn( $a, $b ) => strcmp( $b['iso'], $a['iso'] ) );
	set_transient( $key, $out, DAY_IN_SECONDS );
	return $out;
}

/** Sports in their set order, with gallery counts and a tile image. */
function sports_data(): array {
	$key    = 'prexies_sports_' . cache_version();
	$cached = get_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$terms = get_terms( [ 'taxonomy' => 'sport', 'hide_empty' => false ] );
	if ( is_wp_error( $terms ) ) {
		return [];
	}
	$galleries = galleries_data();
	$out       = [];
	foreach ( $terms as $t ) {
		$mine  = array_values( array_filter( $galleries, fn( $g ) => $g['sportSlug'] === $t->slug ) );
		$image = image_ref( (int) get_term_meta( $t->term_id, 'image_id', true ) ) ?? ( $mine[0]['img'] ?? null );
		$out[] = [
			'slug'      => $t->slug,
			'name'      => html_entity_decode( $t->name, ENT_QUOTES ),
			'season'    => get_term_meta( $t->term_id, 'season', true ) ?: 'All Year',
			'galleries' => count( $mine ),
			'img'       => $image,
			'order'     => (int) get_term_meta( $t->term_id, 'order', true ),
		];
	}
	usort( $out, fn( $a, $b ) => $a['order'] <=> $b['order'] ?: strcmp( $a['name'], $b['name'] ) );
	set_transient( $key, $out, DAY_IN_SECONDS );
	return $out;
}

/** One photo in the front end's shape. $n is its 1-based position in the gallery. */
function photo_data( int $attachment_id, int $n ): ?array {
	$ref = image_ref( $attachment_id );
	if ( ! $ref ) {
		return null;
	}
	$terms = photo_terms( $attachment_id );
	return [
		'pid'      => $attachment_id,
		'id'       => $ref,
		'n'        => str_pad( (string) $n, 3, '0', STR_PAD_LEFT ),
		'file'     => source_name( $attachment_id ),
		'w'        => $ref['w'],
		'h'        => $ref['h'],
		'tag'      => $terms['types'][0] ?? '',
		'types'    => $terms['types'],
		'jersey'   => $terms['jerseys'][0] ?? '',
		'jerseys'  => $terms['jerseys'],
		'download' => rest_url( 'prexies/v1/download/' . $attachment_id ),
		'crop'     => rest_url( 'prexies/v1/crop/' . $attachment_id ),
	];
}

/** The filename as exported from Lightroom (WordPress tidies the stored name). */
function source_name( int $attachment_id ): string {
	return (string) get_post_meta( $attachment_id, '_px_source_name', true ) ?: wp_basename( (string) get_attached_file( $attachment_id ) );
}

/** All visible photos in a gallery (cached). */
function photos_data( int $gallery_id ): array {
	$key    = 'prexies_photos_' . $gallery_id . '_' . cache_version();
	$cached = get_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$out = [];
	$n   = 0;
	foreach ( gallery_photo_ids( $gallery_id ) as $id ) {
		$p = photo_data( $id, ++$n );
		if ( $p ) {
			$out[] = $p;
		}
	}
	set_transient( $key, $out, DAY_IN_SECONDS );
	return $out;
}

/**
 * Photos tagged with any of $jerseys, optionally limited to some galleries. Newest galleries first.
 * Returns [ [ 'gallery' => slug, 'photo' => photo_data ], ... ].
 */
function jersey_photos( array $jerseys, ?array $gallery_slugs = null, int $limit = 600 ): array {
	$jerseys = array_values( array_unique( array_filter( array_map( __NAMESPACE__ . '\\jersey_key', $jerseys ), 'strlen' ) ) );
	if ( ! $jerseys ) {
		return [];
	}
	$galleries = galleries_data();
	if ( null !== $gallery_slugs ) {
		$galleries = array_values( array_filter( $galleries, fn( $g ) => in_array( $g['slug'], $gallery_slugs, true ) ) );
	}
	$out = [];
	foreach ( $galleries as $g ) {
		foreach ( photos_data( $g['id'] ) as $p ) {
			if ( array_intersect( $jerseys, $p['jerseys'] ) ) {
				$out[] = [ 'gallery' => $g['slug'], 'photo' => $p ];
				if ( count( $out ) >= $limit ) {
					return $out;
				}
			}
		}
	}
	return $out;
}

/** Site URLs the front end links to. The theme creates these pages on activation. */
function site_urls(): array {
	$page = function ( string $path ): string {
		$p = get_page_by_path( $path );
		return $p ? get_permalink( $p ) : home_url( '/' . $path . '/' );
	};
	return [
		'home'      => home_url( '/' ),
		'sports'    => $page( 'sports' ),
		'galleries' => get_post_type_archive_link( CPT ) ?: home_url( '/galleries/' ),
		'search'    => home_url( '/' ),
		'contact'   => $page( 'contact' ),
		'downloads' => $page( 'downloads' ),
		'how'       => $page( 'how-it-works' ),
		'favorites' => $page( 'favorites' ),
	];
}
