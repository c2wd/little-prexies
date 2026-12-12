<?php
/**
 * Content model: the gallery post type, its taxonomies and meta, and photo taxonomies.
 */

namespace Prexies\Galleries;

defined( 'ABSPATH' ) || exit;

/** Sports with their season, in display order. Seeded on activation; editable afterwards. */
const SPORTS = [
	'football'        => [ 'Football', 'Fall' ],
	'basketball'      => [ 'Basketball', 'Winter' ],
	'volleyball'      => [ 'Volleyball', 'Fall' ],
	'soccer'          => [ 'Soccer', 'Fall' ],
	'softball'        => [ 'Softball', 'Spring' ],
	'baseball'        => [ 'Baseball', 'Spring' ],
	'track-and-field' => [ 'Track & Field', 'Spring' ],
	'wrestling'       => [ 'Wrestling', 'Winter' ],
	'cheer-and-dance' => [ 'Cheer & Dance', 'All Year' ],
];
const SEASONS     = [ 'Fall', 'Winter', 'Spring', 'All Year' ];
const LEVELS      = [ 'Varsity', 'JV', 'Freshman', 'Girls Varsity', 'Boys Varsity', 'Girls JV', 'Boys JV' ];
const PHOTO_TYPES = [ 'Action', 'Sideline', 'Team', 'Portraits' ]; // only the defaults created on activation

/**
 * The photo types, as managed under Media → Photo Types, in the order they were added.
 * Everything that lists or accepts types uses this, so adding, renaming or deleting one shows everywhere.
 */
function photo_types(): array {
	$terms = get_terms( [ 'taxonomy' => 'photo_type', 'hide_empty' => false, 'orderby' => 'term_id', 'fields' => 'names' ] );
	return is_wp_error( $terms ) ? [] : array_values( $terms );
}

add_action( 'init', __NAMESPACE__ . '\\register_content' );

function register_content(): void {
	register_post_type(
		CPT,
		[
			'labels'        => [
				'name'               => __( 'Galleries', 'prexies-galleries' ),
				'singular_name'      => __( 'Gallery', 'prexies-galleries' ),
				'add_new_item'       => __( 'Add New Gallery', 'prexies-galleries' ),
				'edit_item'          => __( 'Edit Gallery', 'prexies-galleries' ),
				'new_item'           => __( 'New Gallery', 'prexies-galleries' ),
				'view_item'          => __( 'View Gallery', 'prexies-galleries' ),
				'search_items'       => __( 'Search Galleries', 'prexies-galleries' ),
				'not_found'          => __( 'No galleries yet.', 'prexies-galleries' ),
				'all_items'          => __( 'All Galleries', 'prexies-galleries' ),
				'featured_image'     => __( 'Cover photo', 'prexies-galleries' ),
				'set_featured_image' => __( 'Set cover photo', 'prexies-galleries' ),
			],
			'public'        => true,
			'has_archive'   => 'galleries',
			'rewrite'       => [ 'slug' => 'galleries', 'with_front' => false ],
			'menu_icon'     => 'dashicons-format-gallery',
			'menu_position' => 5,
			'supports'      => [ 'title', 'thumbnail', 'excerpt' ],
			'show_in_rest'  => true,
		]
	);

	$gallery_tax = [
		'sport'  => [ __( 'Sports', 'prexies-galleries' ), __( 'Sport', 'prexies-galleries' ), 'sport' ],
		'level'  => [ __( 'Levels', 'prexies-galleries' ), __( 'Level', 'prexies-galleries' ), 'level' ],
		'season' => [ __( 'Seasons', 'prexies-galleries' ), __( 'Season', 'prexies-galleries' ), 'season' ],
	];
	foreach ( $gallery_tax as $tax => [ $plural, $single, $slug ] ) {
		register_taxonomy(
			$tax,
			CPT,
			[
				'labels'            => [ 'name' => $plural, 'singular_name' => $single, 'add_new_item' => sprintf( __( 'Add New %s', 'prexies-galleries' ), $single ) ],
				'public'            => true,
				'hierarchical'      => true, // checkbox UI in the editor
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'rewrite'           => [ 'slug' => $slug, 'with_front' => false ],
			]
		);
	}

	// Photo taxonomies live on attachments. Not public: no archive pages to index.
	register_taxonomy(
		'jersey',
		'attachment',
		[
			'labels'                => [ 'name' => __( 'Jersey numbers', 'prexies-galleries' ), 'singular_name' => __( 'Jersey number', 'prexies-galleries' ) ],
			'public'                => false,
			'show_ui'               => true,
			'show_admin_column'     => true,
			'show_in_rest'          => true,
			'hierarchical'          => false,
			'update_count_callback' => '_update_generic_term_count',
		]
	);
	register_taxonomy(
		'photo_type',
		'attachment',
		[
			'labels'                => [ 'name' => __( 'Photo types', 'prexies-galleries' ), 'singular_name' => __( 'Photo type', 'prexies-galleries' ) ],
			'public'                => false,
			'show_ui'               => true,
			'show_admin_column'     => true,
			'show_in_rest'          => true,
			'hierarchical'          => false,
			'update_count_callback' => '_update_generic_term_count',
		]
	);

	// Game details on each gallery.
	$meta = [
		'_px_event_date' => 'string', // Y-m-d
		'_px_opponent'   => 'string',
		'_px_venue'      => 'string',
		'_px_home_away'  => 'string', // home | away | neutral
	];
	foreach ( $meta as $key => $type ) {
		register_post_meta(
			CPT,
			$key,
			[
				'type'          => $type,
				'single'        => true,
				'show_in_rest'  => true,
				'auth_callback' => fn() => current_user_can( 'edit_posts' ),
			]
		);
	}

	// Sport term meta: season, tile image and order.
	register_term_meta( 'sport', 'season', [ 'type' => 'string', 'single' => true, 'show_in_rest' => true ] );
	register_term_meta( 'sport', 'order', [ 'type' => 'integer', 'single' => true, 'show_in_rest' => true ] );
	register_term_meta( 'sport', 'image_id', [ 'type' => 'integer', 'single' => true, 'show_in_rest' => true ] );
}

/** Activation: register, seed the default terms, turn off attachment pages, flush rewrites. */
function activate(): void {
	register_content();
	seed_terms();
	update_option( 'wp_attachment_pages_enabled', 0 );
	install_stats_table();
	flush_rewrite_rules();
}

function seed_terms(): void {
	$i = 0;
	foreach ( SPORTS as $slug => [ $name, $season ] ) {
		$term = term_exists( $slug, 'sport' );
		if ( ! $term ) {
			$term = wp_insert_term( $name, 'sport', [ 'slug' => $slug ] );
		}
		if ( ! is_wp_error( $term ) ) {
			$id = (int) $term['term_id'];
			if ( ! get_term_meta( $id, 'season', true ) ) {
				update_term_meta( $id, 'season', $season );
			}
			if ( '' === get_term_meta( $id, 'order', true ) ) {
				update_term_meta( $id, 'order', $i );
			}
		}
		++$i;
	}
	foreach ( LEVELS as $name ) {
		if ( ! term_exists( $name, 'level' ) ) {
			wp_insert_term( $name, 'level' );
		}
	}
	foreach ( PHOTO_TYPES as $name ) {
		if ( ! term_exists( $name, 'photo_type' ) ) {
			wp_insert_term( $name, 'photo_type' );
		}
	}
	$season = current_school_year();
	if ( ! term_exists( $season, 'season' ) ) {
		wp_insert_term( $season, 'season' );
	}
}

/** "2026-27" for dates from July 2026 to June 2027. */
function current_school_year( ?int $time = null ): string {
	$time  = $time ?? time();
	$year  = (int) gmdate( 'Y', $time );
	$start = (int) gmdate( 'n', $time ) >= 7 ? $year : $year - 1;
	return sprintf( '%d-%02d', $start, ( $start + 1 ) % 100 );
}

/** Is this post a gallery (or an attachment that belongs to one)? */
function is_gallery( $post ): bool {
	$post = get_post( $post );
	return $post && CPT === $post->post_type;
}

function attachment_gallery_id( int $attachment_id ): int {
	$parent = (int) wp_get_post_parent_id( $attachment_id );
	return $parent && is_gallery( $parent ) ? $parent : 0;
}

/** Photos are attachments whose parent is a gallery, and that aren't hidden. */
function gallery_photo_ids( int $gallery_id, bool $include_hidden = false ): array {
	$args = [
		'post_type'      => 'attachment',
		'post_parent'    => $gallery_id,
		'post_status'    => 'inherit',
		'post_mime_type' => 'image',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'orderby'        => [ 'menu_order' => 'ASC', 'title' => 'ASC' ],
		'no_found_rows'  => true,
	];
	if ( ! $include_hidden ) {
		$args['meta_query'] = [ [ 'key' => '_prexies_hidden', 'compare' => 'NOT EXISTS' ] ];
	}
	return array_map( 'intval', get_posts( $args ) );
}

/** On save, default the season term from the event date, and keep the cover set. */
add_action(
	'save_post_' . CPT,
	function ( int $post_id ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$date = get_post_meta( $post_id, '_px_event_date', true );
		if ( $date && ! has_term( '', 'season', $post_id ) ) {
			$year = current_school_year( strtotime( $date ) );
			wp_set_object_terms( $post_id, $year, 'season' );
		}
		if ( ! has_post_thumbnail( $post_id ) ) {
			$first = gallery_photo_ids( $post_id );
			if ( $first ) {
				set_post_thumbnail( $post_id, $first[0] );
			}
		}
	},
	20
);
