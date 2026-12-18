<?php
/**
 * Little Prexies theme.
 *
 * Each template calls lp_render( '<key>' ), which prints the shared head/nav/footer around the
 * page parts generated from the static design build. Page scripts are the same ES modules the
 * static build uses; they read window.PREXIES (printed here) instead of the stand-in data.
 */

defined( 'ABSPATH' ) || exit;

const LP_VERSION = '0.4.17';

/** Per page: stylesheets (after main.css) and the page script. */
const LP_PAGES = [
	'index'     => [ 'css' => [], 'js' => 'main.js' ],
	'gallery'   => [ 'css' => [ 'gallery.css' ], 'js' => 'gallery.js' ],
	'sports'    => [ 'css' => [ 'sports.css' ], 'js' => 'sports.js' ],
	'galleries' => [ 'css' => [ 'galleries.css' ], 'js' => 'galleries.js' ],
	'how'       => [ 'css' => [ 'pages.css' ], 'js' => 'how.js' ],
	'downloads' => [ 'css' => [ 'pages.css' ], 'js' => 'downloads.js' ],
	'contact'   => [ 'css' => [ 'pages.css' ], 'js' => 'contact.js' ],
	'search'    => [ 'css' => [ 'search.css' ], 'js' => 'search.js' ],
	'404'       => [ 'css' => [ 'pages.css' ], 'js' => '404.js' ],
	'favorites' => [ 'css' => [ 'pages.css', 'favorites.css' ], 'js' => 'favorites-page.js' ],
	// any page added in WP admin (singular.php); not built from a static page
	'page'      => [ 'css' => [ 'pages.css', 'page.css' ], 'js' => 'page.js' ],
];

/** Pages without generated parts borrow another page's body-start/after-footer parts (sprites, cursor, grain). */
const LP_PART_FALLBACK = [ 'page' => 'how' ];

/** Pages the theme needs, created on activation if missing: slug => title. */
const LP_REQUIRED_PAGES = [
	'sports'       => 'Sports',
	'how-it-works' => 'How it works',
	'downloads'    => 'Downloads',
	'contact'      => 'Contact',
	'favorites'    => 'Favorites',
];

$GLOBALS['lp_page'] = 'index';

require_once __DIR__ . '/inc/menus.php';
require_once __DIR__ . '/inc/branding.php';
require_once __DIR__ . '/inc/seo.php';

/* ------------------------------------------------------------------ */
/* Setup                                                               */
/* ------------------------------------------------------------------ */
add_action(
	'after_setup_theme',
	function (): void {
		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );
		add_theme_support( 'html5', [ 'search-form', 'gallery', 'caption', 'style', 'script' ] );
	}
);

// Pages get an Excerpt box in the editor: its text is the intro under the page title (singular.php)
// and, in search results, the page's description unless the SEO box has its own.
add_action(
	'init',
	function (): void {
		add_post_type_support( 'page', 'excerpt' );
	}
);

add_action(
	'after_switch_theme',
	function (): void {
		foreach ( LP_REQUIRED_PAGES as $slug => $title ) {
			if ( ! get_page_by_path( $slug ) ) {
				wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => $title ] );
			}
		}
		flush_rewrite_rules();
	}
);

/** Render a page: header (head, body-start parts, nav), main, footer, post parts. */
function lp_render( string $key ): void {
	$GLOBALS['lp_page'] = isset( LP_PAGES[ $key ] ) ? $key : 'index';
	get_header();
	lp_part( 'main' );
	get_footer();
}

function lp_page(): string {
	return $GLOBALS['lp_page'];
}

/** Include parts/generated/<page>-<slot>.php. */
function lp_part( string $slot ): void {
	$page = lp_page();
	if ( isset( LP_PART_FALLBACK[ $page ] ) ) {
		if ( 'main' === $slot ) {
			return; // the template prints its own <main>
		}
		$page = LP_PART_FALLBACK[ $page ];
	}
	$file = get_theme_file_path( 'parts/generated/' . $page . '-' . $slot . '.php' );
	if ( ! is_readable( $file ) ) {
		return;
	}
	if ( 'pre' === $slot ) {
		// the SVG sprite is here: swap in the custom icon if one is set (inc/branding.php)
		ob_start();
		include $file;
		echo lp_swap_crest( (string) ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput -- our own markup
		return;
	}
	if ( 'main' === $slot ) {
		// fill in what the page script would, for crawlers that don't run it (inc/seo.php)
		ob_start();
		include $file;
		echo lp_fill_main( (string) ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput -- our own markup
		return;
	}
	include $file;
}

/** Body class from the static page (e.g. "is-loading" on the home page). */
function lp_body_class(): string {
	static $map = null;
	$map = $map ?? (array) include get_theme_file_path( 'inc/generated-pages.php' );
	if ( 'page' === lp_page() ) {
		return 'page-basic';
	}
	return (string) ( $map[ lp_page() ] ?? '' );
}

/** URLs for the static page names used in the generated parts. */
function lp_url( string $key ): string {
	if ( function_exists( 'Prexies\\Galleries\\site_urls' ) ) {
		$urls = Prexies\Galleries\site_urls();
	} else {
		$urls = [
			'home'      => home_url( '/' ),
			'sports'    => home_url( '/sports/' ),
			'galleries' => home_url( '/galleries/' ),
			'how'       => home_url( '/how-it-works/' ),
			'downloads' => home_url( '/downloads/' ),
			'contact'   => home_url( '/contact/' ),
			'favorites' => home_url( '/favorites/' ),
		];
	}
	if ( 'search' === $key ) {
		return add_query_arg( 's', '', home_url( '/' ) );
	}
	return $urls[ $key ] ?? home_url( '/' );
}

/* ------------------------------------------------------------------ */
/* Assets                                                              */
/* ------------------------------------------------------------------ */
add_action(
	'wp_enqueue_scripts',
	function (): void {
		$page = LP_PAGES[ lp_page() ];
		$ver  = LP_VERSION . '-' . filemtime( get_theme_file_path( 'assets/js/' . $page['js'] ) );
		wp_enqueue_style( 'lp-fonts', 'https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@500;700;800;900&family=Inter+Tight:wght@400;500;600&family=JetBrains+Mono:wght@400;500&display=swap', [], null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_enqueue_style( 'lp-main', get_theme_file_uri( 'assets/css/main.css' ), [], $ver );
		foreach ( $page['css'] as $css ) {
			wp_enqueue_style( 'lp-' . basename( $css, '.css' ), get_theme_file_uri( 'assets/css/' . $css ), [ 'lp-main' ], $ver );
		}
		wp_enqueue_script( 'lp-page', get_theme_file_uri( 'assets/js/' . $page['js'] ), [], $ver, [ 'in_footer' => false ] );
		wp_add_inline_script( 'lp-page', 'window.PREXIES = ' . wp_json_encode( lp_frontend_data() ) . ';', 'before' );
	},
	// after core, so lp_page() is set: templates call lp_render() before get_header() fires wp_head
	20
);

/** Page scripts are ES modules. */
add_filter(
	'script_loader_tag',
	function ( string $tag, string $handle ): string {
		return 'lp-page' === $handle ? str_replace( '<script ', '<script type="module" ', $tag ) : $tag;
	},
	10,
	2
);

/** Import map for the libraries the modules import (printed before any module). */
add_action(
	'wp_head',
	function (): void {
		$map = [
			'imports' => [
				'three' => 'https://cdn.jsdelivr.net/npm/three@0.187.0/build/three.module.min.js',
				'gsap'  => 'https://cdn.jsdelivr.net/npm/gsap@3.15.1/index.js',
				'gsap/' => 'https://cdn.jsdelivr.net/npm/gsap@3.15.1/',
				'lenis' => 'https://cdn.jsdelivr.net/npm/lenis@1.3.30/dist/lenis.mjs',
			],
		];
		// The theme's own modules import each other by relative path, with no ?ver. Map each one to a
		// versioned URL so a deploy never mixes a fresh page script with a cached older common.js.
		foreach ( glob( get_theme_file_path( 'assets/js/*.js' ) ) ?: [] as $file ) {
			$url                      = get_theme_file_uri( 'assets/js/' . basename( $file ) );
			$map['imports'][ $url ] = $url . '?ver=' . LP_VERSION . '-' . filemtime( $file );
		}
		echo '<script type="importmap">' . wp_json_encode( $map, JSON_UNESCAPED_SLASHES ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	},
	1
);

add_action(
	'wp_head',
	function (): void {
		echo '<meta name="theme-color" content="#0b0b0c">' . "\n";
		foreach ( [ 'https://fonts.googleapis.com', 'https://fonts.gstatic.com', 'https://cdn.jsdelivr.net' ] as $origin ) {
			printf( '<link rel="preconnect" href="%s" crossorigin>' . "\n", esc_url( $origin ) );
		}
	},
	2
);

/* ------------------------------------------------------------------ */
/* Data for the page scripts (window.PREXIES)                          */
/* ------------------------------------------------------------------ */
function lp_frontend_data(): array {
	$ns = 'Prexies\\Galleries\\';
	if ( ! function_exists( $ns . 'galleries_data' ) ) {
		return [ 'missingPlugin' => true ]; // scripts fall back to the static stand-in data
	}
	$galleries = Prexies\Galleries\galleries_data();
	$data      = [
		'urls'      => array_merge( Prexies\Galleries\site_urls(), [ 'search' => home_url( '/' ) ] ),
		'rest'      => esc_url_raw( rest_url( 'prexies/v1/' ) ),
		'sports'    => Prexies\Galleries\sports_data(),
		'galleries' => $galleries,
		'types'     => function_exists( $ns . 'photo_types' ) ? Prexies\Galleries\photo_types() : null,
		'stats'     => [
			'photos'    => array_sum( array_column( $galleries, 'count' ) ),
			'galleries' => count( $galleries ),
			'sports'    => count( array_unique( array_filter( array_column( $galleries, 'sportSlug' ) ) ) ),
		],
	];

	if ( 'index' === lp_page() ) {
		// Hero ring: the photos picked in Galleries → Homepage (topped up with the latest covers);
		// older plugin versions: a photo from each of the latest galleries.
		$data['heroPhotos'] = function_exists( 'Prexies\\Galleries\\hero_photos' )
			? Prexies\Galleries\hero_photos( $galleries )
			: array_values( array_filter( array_map( fn( $g ) => $g['img'], array_slice( $galleries, 0, 14 ) ) ) );
	}
	if ( 'gallery' === lp_page() && is_singular( Prexies\Galleries\CPT ) ) {
		$id              = get_queried_object_id();
		$slug            = get_post_field( 'post_name', $id );
		$data['current'] = $slug;
		$data['photos']  = [ $slug => Prexies\Galleries\photos_data( $id ) ];
		// Drafts/previews aren't in galleries_data(): add this one so the page can render.
		if ( ! array_filter( $galleries, fn( $g ) => $g['slug'] === $slug ) ) {
			$data['galleries'][] = Prexies\Galleries\gallery_data( $id );
		}
	}
	return $data;
}

/* ------------------------------------------------------------------ */
/* Search & SEO                                                        */
/* ------------------------------------------------------------------ */
// The search page is rendered by search.js; skip WordPress's own post query work.
add_action(
	'pre_get_posts',
	function ( WP_Query $q ): void {
		if ( $q->is_main_query() && ! is_admin() && $q->is_search() ) {
			$q->set( 'posts_per_page', 1 );
			$q->set( 'post_type', 'page' );
		}
	}
);
// An empty ?s= still shows the search page instead of the home page.
add_filter(
	'request',
	function ( array $vars ): array {
		if ( isset( $_GET['s'] ) && '' === $_GET['s'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			$vars['s'] = ' ';
		}
		return $vars;
	}
);
add_filter(
	'wp_robots',
	function ( array $robots ): array {
		if ( is_search() || is_404() || is_page( 'favorites' ) ) {
			$robots['noindex'] = true;
		}
		return $robots;
	}
);

/**
 * Body classes: only the page's own class plus a few WordPress state classes.
 * WordPress adds generic ones like "search" and "page" that collide with the theme's components
 * (e.g. .search is the search-box component).
 */
add_filter(
	'body_class',
	function ( array $classes, array $extra ): array {
		$keep = [ 'admin-bar', 'logged-in', 'no-customize-support', 'customize-support' ];
		return array_values( array_unique( array_merge( $extra, array_intersect( $classes, $keep ) ) ) );
	},
	99,
	2
);

/** Titles: "Senior Night · Football · Varsity — Little Prexies". */
add_filter(
	'document_title_parts',
	function ( array $parts ): array {
		if ( is_singular( 'prexies_gallery' ) && function_exists( 'Prexies\\Galleries\\gallery_data' ) ) {
			$g              = Prexies\Galleries\gallery_data( get_queried_object_id() );
			$parts['title'] = trim( $g['title'] . ' · ' . $g['meta'], ' ·' );
		} elseif ( is_post_type_archive( 'prexies_gallery' ) ) {
			$parts['title'] = 'Galleries';
		} elseif ( is_search() ) {
			$parts['title'] = 'Search';
		}
		return $parts;
	}
);
add_filter( 'document_title_separator', fn() => '—' );

/* Keep the front end lean: no emoji script, no block library CSS (no blocks are used). */
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );
add_action(
	'wp_enqueue_scripts',
	function (): void {
		wp_dequeue_style( 'wp-block-library' );
		wp_dequeue_style( 'global-styles' );
		wp_dequeue_style( 'classic-theme-styles' );
	},
	100
);
