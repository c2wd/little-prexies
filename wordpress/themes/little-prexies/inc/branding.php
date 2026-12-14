<?php
/**
 * Branding options in Appearance → Customize:
 *   Site Identity: Logo (core custom-logo: replaces the Wash High Prexies logo, assets/img/logo.svg, in the nav),
 *                  Icon (replaces the W mark everywhere else: footer, loading screen, page transitions),
 *                  Site Icon (core: the favicon; without one the theme's W favicon, assets/img/favicon.svg, is used).
 *   Colors:        Accent color (the logo blue). Lighter and darker shades are worked out from it.
 */

defined( 'ABSPATH' ) || exit;

const LP_ACCENT_DEFAULT = '#1e73be';

add_action(
	'after_setup_theme',
	function (): void {
		add_theme_support(
			'custom-logo',
			[
				'height'      => 88,
				'width'       => 320,
				'flex-height' => true,
				'flex-width'  => true,
			]
		);
	}
);

add_action(
	'customize_register',
	function ( WP_Customize_Manager $wp ): void {
		$wp->add_setting(
			'lp_icon',
			[
				'default'           => 0,
				'sanitize_callback' => 'absint',
			]
		);
		$wp->add_control(
			new WP_Customize_Media_Control(
				$wp,
				'lp_icon',
				[
					'label'       => __( 'Icon', 'little-prexies' ),
					'description' => __( 'Square mark shown in the footer, on the loading screen and during page changes. A square PNG with a transparent background works best. Leave empty for the crest.', 'little-prexies' ),
					'section'     => 'title_tagline',
					'mime_type'   => 'image',
					'priority'    => 9,
				]
			)
		);

		$wp->add_setting(
			'lp_accent',
			[
				'default'           => LP_ACCENT_DEFAULT,
				'sanitize_callback' => 'sanitize_hex_color',
			]
		);
		$wp->add_control(
			new WP_Customize_Color_Control(
				$wp,
				'lp_accent',
				[
					'label'       => __( 'Accent color', 'little-prexies' ),
					'description' => __( 'Used for buttons, highlights and the crest. Light text sits on it, so pick a fairly dark, strong color.', 'little-prexies' ),
					'section'     => 'colors',
				]
			)
		);
	}
);

/* ------------------------------------------------------------------ */
/* Accent color                                                        */
/* ------------------------------------------------------------------ */
function lp_accent(): string {
	return sanitize_hex_color( (string) get_theme_mod( 'lp_accent', LP_ACCENT_DEFAULT ) ) ?: LP_ACCENT_DEFAULT;
}

/** [ accent, hot (brighter), deep (darker) ] as hex. The default blue keeps the design's exact shades. */
function lp_accent_shades(): array {
	$hex = strtolower( lp_accent() );
	if ( LP_ACCENT_DEFAULT === $hex ) {
		return [ '#1e73be', '#409ff3', '#124572' ];
	}
	[ $h, $s, $l ] = lp_hex_to_hsl( $hex );
	return [
		$hex,
		lp_hsl_to_hex( $h, min( 1, $s + 0.15 ), min( 0.7, $l + 0.17 ) ),
		lp_hsl_to_hex( $h, $s, $l * 0.6 ),
	];
}

function lp_hex_to_hsl( string $hex ): array {
	$hex = ltrim( $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	[ $r, $g, $b ] = array_map( fn( $c ) => hexdec( $c ) / 255, str_split( $hex, 2 ) );
	$max = max( $r, $g, $b );
	$min = min( $r, $g, $b );
	$l   = ( $max + $min ) / 2;
	if ( $max === $min ) {
		return [ 0, 0, $l ];
	}
	$d = $max - $min;
	$s = $l > 0.5 ? $d / ( 2 - $max - $min ) : $d / ( $max + $min );
	if ( $max === $r ) {
		$h = ( $g - $b ) / $d + ( $g < $b ? 6 : 0 );
	} elseif ( $max === $g ) {
		$h = ( $b - $r ) / $d + 2;
	} else {
		$h = ( $r - $g ) / $d + 4;
	}
	return [ $h / 6, $s, $l ];
}

function lp_hsl_to_hex( float $h, float $s, float $l ): string {
	$hue = function ( float $p, float $q, float $t ): float {
		$t = $t < 0 ? $t + 1 : ( $t > 1 ? $t - 1 : $t );
		if ( $t < 1 / 6 ) {
			return $p + ( $q - $p ) * 6 * $t;
		}
		if ( $t < 1 / 2 ) {
			return $q;
		}
		if ( $t < 2 / 3 ) {
			return $p + ( $q - $p ) * ( 2 / 3 - $t ) * 6;
		}
		return $p;
	};
	if ( 0.0 === (float) $s ) {
		$r = $g = $b = $l;
	} else {
		$q = $l < 0.5 ? $l * ( 1 + $s ) : $l + $s - $l * $s;
		$p = 2 * $l - $q;
		$r = $hue( $p, $q, $h + 1 / 3 );
		$g = $hue( $p, $q, $h );
		$b = $hue( $p, $q, $h - 1 / 3 );
	}
	return sprintf( '#%02x%02x%02x', round( $r * 255 ), round( $g * 255 ), round( $b * 255 ) );
}

// After the theme's stylesheets, so it wins over main.css's :root.
add_action(
	'wp_head',
	function (): void {
		[ $red, $hot, $deep ] = lp_accent_shades();
		if ( LP_ACCENT_DEFAULT === $red ) {
			return;
		}
		printf( "<style id=\"lp-accent\">:root{--red:%s;--red-hot:%s;--red-deep:%s}</style>\n", esc_html( $red ), esc_html( $hot ), esc_html( $deep ) );
	},
	30
);

/* ------------------------------------------------------------------ */
/* Favicon                                                             */
/* ------------------------------------------------------------------ */
// A Site Icon (Customize → Site Identity) is printed by WordPress itself; otherwise the theme's W mark.
add_action(
	'wp_head',
	function (): void {
		if ( has_site_icon() ) {
			return;
		}
		$img = get_theme_file_uri( 'assets/img/' );
		printf( '<link rel="icon" href="%s" type="image/svg+xml">' . "\n", esc_url( $img . 'favicon.svg?v=' . LP_VERSION ) );
		printf( '<link rel="apple-touch-icon" href="%s">' . "\n", esc_url( $img . 'apple-touch-icon.png?v=' . LP_VERSION ) );
	},
	2
);

/* ------------------------------------------------------------------ */
/* Logo and icon                                                       */
/* ------------------------------------------------------------------ */
function lp_icon_url(): string {
	$id = (int) get_theme_mod( 'lp_icon', 0 );
	return $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : '';
}

/** The nav brand: the uploaded logo, or the theme's Wash High Prexies logo (SVG). */
function lp_brand(): void {
	$logo = (int) get_theme_mod( 'custom_logo', 0 );
	if ( $logo && wp_attachment_is_image( $logo ) ) {
		echo wp_get_attachment_image( $logo, 'medium', false, [ 'class' => 'nav__logo', 'alt' => get_bloginfo( 'name' ), 'loading' => false, 'fetchpriority' => 'high' ] );
		return;
	}
	printf(
		'<img class="nav__logo" src="%s" width="263" height="63" alt="%s" fetchpriority="high">',
		esc_url( get_theme_file_uri( 'assets/img/logo.svg' ) . '?v=' . LP_VERSION ),
		esc_attr__( 'Wash High Prexies', 'little-prexies' )
	);
}

/** The footer mark: the uploaded icon, or the W mark. */
function lp_footer_mark(): void {
	$url = lp_icon_url();
	if ( $url ) {
		printf( '<img class="footer__icon" src="%s" alt="" loading="lazy">', esc_url( $url ) );
		return;
	}
	echo '<svg class="footer__crest"><use href="#crest"/></svg>';
}

/**
 * With an icon set, the crest symbol in the page's SVG sprite draws the icon instead, so the
 * loading screen and page-change curtain (static markup that uses #crest) show it too.
 */
function lp_swap_crest( string $html ): string {
	$url = lp_icon_url();
	if ( ! $url ) {
		return $html;
	}
	$symbol = '<symbol id="crest" viewBox="0 0 64 64"><image href="' . esc_url( $url ) . '" width="64" height="64" preserveAspectRatio="xMidYMid meet"/></symbol>';
	return (string) preg_replace( '#<symbol id="crest".*?</symbol>#s', $symbol, $html, 1 );
}
