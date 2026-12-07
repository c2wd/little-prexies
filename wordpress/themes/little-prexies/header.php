<?php
/**
 * Head, body-start parts (from the static page) and the nav.
 */
defined( 'ABSPATH' ) || exit;
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class( lp_body_class() ); ?>>
<?php wp_body_open(); ?>
<?php lp_part( 'pre' ); ?>

	<header class="nav" data-nav>
		<a class="nav__brand" href="<?php echo esc_url( lp_url( 'home' ) ); ?>" aria-label="<?php esc_attr_e( 'Little Prexies home', 'little-prexies' ); ?>">
			<svg class="nav__crest"><use href="#crest"/></svg>
			<span class="nav__word">Little<b>Prexies</b></span>
		</a>
		<nav class="nav__links" aria-label="<?php esc_attr_e( 'Primary', 'little-prexies' ); ?>">
			<?php
			lp_nav_link( 'sports', __( 'Sports', 'little-prexies' ) );
			lp_nav_link( 'galleries', __( 'Galleries', 'little-prexies' ) );
			lp_nav_link( 'downloads', __( 'Downloads', 'little-prexies' ) );
			lp_nav_link( 'how', __( 'How it works', 'little-prexies' ) );
			lp_nav_link( 'contact', __( 'Contact', 'little-prexies' ) );
			?>
		</nav>
		<a class="nav__fav" href="<?php echo esc_url( lp_url( 'favorites' ) ); ?>" aria-label="<?php esc_attr_e( 'Favorites', 'little-prexies' ); ?>" <?php echo 'favorites' === lp_page() ? 'aria-current="page"' : ''; ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20.5s-7.4-4.5-9.3-9.1C1.3 7.8 3.5 4.6 7 4.6c2 0 3.6 1.1 5 3 1.4-1.9 3-3 5-3 3.5 0 5.7 3.2 4.3 6.8-1.9 4.6-9.3 9.1-9.3 9.1z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg><span class="nav__fav-count" data-fav-count hidden>0</span></a>
		<a class="btn btn--sm btn--red" href="<?php echo esc_url( lp_url( 'search' ) ); ?>">
			<span><?php esc_html_e( 'Find your athlete', 'little-prexies' ); ?></span><svg><use href="#arrow"/></svg>
		</a>
		<button class="nav__menu" aria-label="<?php esc_attr_e( 'Open menu', 'little-prexies' ); ?>" data-menu-toggle><span></span><span></span></button>
	</header>

