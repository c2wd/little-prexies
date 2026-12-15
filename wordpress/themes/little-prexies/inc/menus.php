<?php
/**
 * Menus you can edit in Appearance → Menus: the main nav and the three footer columns.
 *
 * On first run the theme makes the four menus with the site's standard links and assigns them, so
 * there's something to edit. Until a location has a menu, it shows those same standard links.
 * A footer column with an empty menu is hidden; the column heading is the menu's name.
 * The Follow menu also fills the contact page's "Follow along" list.
 */

defined( 'ABSPATH' ) || exit;

const LP_MENUS = [
	'primary'        => [ 'label' => 'Main navigation', 'name' => 'Main' ],
	'footer-explore' => [ 'label' => 'Footer: column 1', 'name' => 'Explore' ],
	'footer-help'    => [ 'label' => 'Footer: column 2', 'name' => 'Help' ],
	'footer-follow'  => [ 'label' => 'Footer: column 3', 'name' => 'Follow' ],
];

add_action(
	'after_setup_theme',
	function (): void {
		register_nav_menus( array_map( fn( $m ) => $m['label'], LP_MENUS ) );
	}
);

/**
 * The standard links for a location: [ title, key or URL, extra ].
 * A key is one of lp_url()'s keys; extra 'query' is appended to it.
 */
function lp_default_links( string $location ): array {
	switch ( $location ) {
		case 'primary':
			return [
				[ __( 'Sports', 'little-prexies' ), 'sports' ],
				[ __( 'Galleries', 'little-prexies' ), 'galleries' ],
				[ __( 'Downloads', 'little-prexies' ), 'downloads' ],
				[ __( 'How it works', 'little-prexies' ), 'how' ],
				[ __( 'Contact', 'little-prexies' ), 'contact' ],
			];
		case 'footer-explore':
			return [
				[ __( 'Sports', 'little-prexies' ), 'sports' ],
				[ __( 'Galleries', 'little-prexies' ), 'galleries' ],
				[ __( 'Downloads', 'little-prexies' ), 'downloads' ],
				[ __( 'How it works', 'little-prexies' ), 'how' ],
			];
		case 'footer-help':
			return [
				[ __( 'Contact', 'little-prexies' ), 'contact' ],
				[ __( 'Photo removal request', 'little-prexies' ), 'contact', '?topic=removal#message' ],
				[ __( 'Usage & sharing', 'little-prexies' ), 'downloads', '#usage' ],
				[ __( 'Log in', 'little-prexies' ), 'login' ],
			];
		case 'footer-follow':
			return [
				[ 'Instagram', '#' ],
				[ 'Facebook', '#' ],
				[ 'X / Twitter', '#' ],
			];
	}
	return [];
}

function lp_default_url( string $target, string $extra = '' ): string {
	if ( 'login' === $target ) {
		return wp_login_url();
	}
	if ( '#' === $target || str_contains( $target, '/' ) ) {
		return $target;
	}
	return lp_url( $target ) . $extra;
}

/**
 * Links for a location as [ [ 'title', 'url', 'target', 'current' ], … ], or null to hide it
 * (a menu is assigned but empty).
 */
function lp_menu_links( string $location ): ?array {
	$locations = get_nav_menu_locations();
	if ( ! empty( $locations[ $location ] ) && wp_get_nav_menu_object( $locations[ $location ] ) ) {
		$items = wp_get_nav_menu_items( $locations[ $location ], [ 'update_post_term_cache' => false ] ) ?: [];
		$items = array_filter( $items, fn( $i ) => ! $i->menu_item_parent ); // one level: the design has no dropdowns
		if ( ! $items ) {
			return null;
		}
		return array_map(
			fn( $i ) => [
				'title'   => $i->title,
				'url'     => $i->url,
				'target'  => $i->target,
				'current' => lp_is_current( $i->url, $i ),
			],
			array_values( $items )
		);
	}
	return array_map(
		function ( $d ) {
			$url = lp_default_url( $d[1], $d[2] ?? '' );
			return [ 'title' => $d[0], 'url' => $url, 'target' => '', 'current' => empty( $d[2] ) && lp_is_current( $url ) ];
		},
		lp_default_links( $location )
	);
}

/** Is this link the page being viewed? A gallery counts as being in Galleries. */
function lp_is_current( string $url, ?WP_Post $item = null ): bool {
	if ( $item && 'post_type' === $item->type && is_singular() && (int) $item->object_id === get_queried_object_id() ) {
		return true;
	}
	if ( '' === $url || '#' === $url[0] ) {
		return false;
	}
	// compare paths only (links may differ in scheme or host)
	$norm = fn( $u ) => untrailingslashit( (string) wp_parse_url( (string) $u, PHP_URL_PATH ) );
	if ( $norm( $url ) === $norm( lp_url( 'home' ) ) ) {
		return is_front_page();
	}
	$here = $norm( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only compared
	if ( $norm( $url ) === $here ) {
		return true;
	}
	return 'gallery' === lp_page() && $norm( $url ) === $norm( lp_url( 'galleries' ) );
}

function lp_print_links( array $links, bool $mark_current ): void {
	foreach ( $links as $l ) {
		$attrs = '';
		if ( $mark_current && $l['current'] ) {
			$attrs .= ' aria-current="page"';
		}
		if ( '_blank' === $l['target'] ) {
			$attrs .= ' target="_blank" rel="noopener"';
		}
		printf( '<a href="%s"%s>%s</a>', esc_url( $l['url'] ), $attrs, esc_html( $l['title'] ) );
	}
}

/** The main nav links. */
function lp_nav_menu(): void {
	lp_print_links( lp_menu_links( 'primary' ) ?? [], true );
}

/** One footer column: heading (the menu's name) and links. Nothing if its menu is empty. */
function lp_footer_menu( string $location ): void {
	$links = lp_menu_links( $location );
	if ( null === $links ) {
		return;
	}
	$locations = get_nav_menu_locations();
	$menu      = ! empty( $locations[ $location ] ) ? wp_get_nav_menu_object( $locations[ $location ] ) : null;
	$heading   = $menu ? $menu->name : LP_MENUS[ $location ]['name'];
	echo '<div class="footer__col"><h4>' . esc_html( $heading ) . '</h4>';
	lp_print_links( $links, false );
	echo '</div>';
}

/** Contact page "Follow along": the same links as the Follow footer column. Nothing if that menu is empty. */
function lp_follow_block(): void {
	$links = lp_menu_links( 'footer-follow' );
	if ( ! $links ) {
		return;
	}
	echo '<div class="cinfo__block"><span class="field__label">' . esc_html__( 'Follow along', 'little-prexies' ) . '</span><ul class="cinfo__social">';
	foreach ( $links as $l ) {
		$attrs = '_blank' === $l['target'] ? ' target="_blank" rel="noopener"' : '';
		printf( '<li><a href="%s"%s>%s<svg><use href="#arrow"/></svg></a></li>', esc_url( $l['url'] ), $attrs, esc_html( $l['title'] ) );
	}
	echo '</ul></div>';
}

/* ------------------------------------------------------------------ */
/* First run: make the menus with the standard links                   */
/* ------------------------------------------------------------------ */

/** Create and assign any of the four menus not set up yet. Runs once (option lp_menus_seeded). */
function lp_seed_menus(): void {
	if ( get_option( 'lp_menus_seeded' ) ) {
		return;
	}
	$locations = get_nav_menu_locations();
	foreach ( LP_MENUS as $location => $m ) {
		if ( ! empty( $locations[ $location ] ) ) {
			continue;
		}
		$menu = wp_get_nav_menu_object( $m['name'] );
		$id   = $menu ? $menu->term_id : wp_create_nav_menu( $m['name'] );
		if ( is_wp_error( $id ) ) {
			continue;
		}
		if ( ! $menu ) {
			foreach ( lp_default_links( $location ) as $pos => $d ) {
				wp_update_nav_menu_item( $id, 0, lp_menu_item_args( $d, $pos + 1 ) );
			}
		}
		$locations[ $location ] = $id;
	}
	set_theme_mod( 'nav_menu_locations', $locations );
	update_option( 'lp_menus_seeded', 1, false );
}
add_action( 'after_switch_theme', 'lp_seed_menus', 20 );
add_action( 'admin_init', 'lp_seed_menus' ); // themes activated before menus existed

/** Menu item fields for a standard link: pages and the galleries archive are linked as objects so renames follow. */
function lp_menu_item_args( array $d, int $position ): array {
	$args = [
		'menu-item-title'    => $d[0],
		'menu-item-status'   => 'publish',
		'menu-item-position' => $position,
	];
	$pages = [ 'sports' => 'sports', 'downloads' => 'downloads', 'how' => 'how-it-works', 'contact' => 'contact' ];
	$page  = isset( $pages[ $d[1] ] ) && empty( $d[2] ) ? get_page_by_path( $pages[ $d[1] ] ) : null;
	if ( $page ) {
		return $args + [
			'menu-item-type'      => 'post_type',
			'menu-item-object'    => 'page',
			'menu-item-object-id' => $page->ID,
		];
	}
	if ( 'galleries' === $d[1] && post_type_exists( 'prexies_gallery' ) ) {
		return $args + [
			'menu-item-type'   => 'post_type_archive',
			'menu-item-object' => 'prexies_gallery',
		];
	}
	$url = 'login' === $d[1] ? site_url( 'wp-login.php', 'login' ) : lp_default_url( $d[1], $d[2] ?? '' );
	return $args + [
		'menu-item-type' => 'custom',
		'menu-item-url'  => $url,
	];
}
