<?php
/**
 * Crawlable pages: the parts of the design that JavaScript fills in, filled in on the server too, so
 * search engines and AI assistants that don't run scripts still see them.
 *
 * - Gallery pages: the title, breadcrumbs, details (sport, level, date, venue, photo count) and hero image.
 * - Galleries page: a plain list of every gallery inside <noscript>.
 * - How it works: the FAQ as FAQPage structured data (through The SEO Framework when it's active).
 * - Page descriptions from the design's pages, used when a page's own SEO description is empty.
 *
 * Descriptions, social tags and gallery structured data come from the Prexies Galleries plugin (seo.php).
 */

defined( 'ABSPATH' ) || exit;

/** Fill in a page's <main> markup before it is printed (called from lp_part()). */
function lp_fill_main( string $html ): string {
	if ( 'gallery' === lp_page() && is_singular( 'prexies_gallery' ) && function_exists( 'Prexies\\Galleries\\gallery_data' ) ) {
		return lp_fill_gallery( $html, Prexies\Galleries\gallery_data( get_queried_object_id() ) );
	}
	if ( 'galleries' === lp_page() && function_exists( 'Prexies\\Galleries\\galleries_data' ) ) {
		return str_replace( '</main>', lp_galleries_noscript() . '</main>', $html );
	}
	return $html;
}

function lp_fill_gallery( string $html, array $g ): string {
	$title = esc_html( $g['title'] );
	$rows  = '';
	foreach ( [ 'Sport' => $g['sport'], 'Level' => $g['level'], 'Date' => $g['date'], 'Venue' => $g['venue'], 'Photos' => $g['count'] ] as $k => $v ) {
		$rows .= '<div><dt>' . esc_html( $k ) . '</dt><dd>' . esc_html( (string) $v ) . '</dd></div>';
	}
	$sport_url = $g['sportSlug'] ? add_query_arg( 'sport', $g['sportSlug'], get_post_type_archive_link( 'prexies_gallery' ) ) : get_post_type_archive_link( 'prexies_gallery' );
	$swaps     = [
		'data-crumb-title>Gallery<' => 'data-crumb-title>' . $title . '<',
		'data-gtitle>Gallery<'      => 'data-gtitle>' . $title . '<',
		'data-gmeta></dl>'          => 'data-gmeta>' . $rows . '</dl>',
	];
	$html = strtr( $html, $swaps );
	// the sport crumb: real link and name (the script points it at the sport's page once it runs)
	$html = preg_replace(
		'#<a href="[^"]*" data-crumb-sport>Sport</a>#',
		'<a href="' . esc_url( $sport_url ) . '" data-crumb-sport>' . esc_html( $g['sport'] ?: 'Sport' ) . '</a>',
		$html,
		1
	);
	if ( ! empty( $g['img']['view'] ) ) {
		$html = str_replace( '<img data-ghero-img alt="">', '<img data-ghero-img src="' . esc_url( $g['img']['view'] ) . '" alt="" fetchpriority="high">', $html );
	}
	return $html;
}

/** Every gallery as plain links, for crawlers without JavaScript. */
function lp_galleries_noscript(): string {
	$items = '';
	foreach ( Prexies\Galleries\galleries_data() as $g ) {
		$items .= sprintf( '<li><a href="%s">%s</a> · %s · %s</li>', esc_url( $g['url'] ), esc_html( $g['title'] ), esc_html( $g['meta'] ), esc_html( $g['date'] ) );
	}
	return $items ? '<noscript><section class="wrap" style="padding:40px 0"><h2>' . esc_html__( 'All galleries', 'little-prexies' ) . '</h2><ul>' . $items . '</ul></section></noscript>' : '';
}

/* ------------------------------------------------------------------ */
/* FAQ structured data (How it works)                                  */
/* ------------------------------------------------------------------ */

function lp_faq_schema(): ?array {
	$file = get_theme_file_path( 'inc/generated-faq.php' );
	$faq  = is_readable( $file ) ? (array) include $file : [];
	if ( ! $faq ) {
		return null;
	}
	return [
		'@type'      => 'FAQPage',
		'@id'        => get_permalink() . '#faq',
		'mainEntity' => array_map(
			fn( $qa ) => [
				'@type'          => 'Question',
				'name'           => $qa[0],
				'acceptedAnswer' => [ '@type' => 'Answer', 'text' => $qa[1] ],
			],
			$faq
		),
	];
}

function lp_is_faq_page(): bool {
	return 'how' === lp_page() && is_page();
}

add_filter(
	'the_seo_framework_schema_graph_data',
	function ( $graph, $args = null ) {
		if ( null === $args && lp_is_faq_page() && ( $faq = lp_faq_schema() ) ) {
			$graph[] = $faq;
		}
		return $graph;
	},
	10,
	2
);

add_action(
	'wp_head',
	function (): void {
		if ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) || ! lp_is_faq_page() || ! ( $faq = lp_faq_schema() ) ) {
			return;
		}
		echo '<script type="application/ld+json">' . wp_json_encode( [ '@context' => 'https://schema.org' ] + $faq, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	}
);

/* ------------------------------------------------------------------ */
/* Page descriptions                                                   */
/* ------------------------------------------------------------------ */

/** The design's description for a page key ('index', 'galleries', …), with the site title swapped in. */
function lp_page_description( string $key ): string {
	static $all = null;
	$all  = $all ?? (array) include get_theme_file_path( 'inc/generated-descriptions.php' );
	$desc = (string) ( $all[ $key ] ?? '' );
	return str_replace( 'Little Prexies', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $desc );
}

/** The page key a TSF query refers to (null = this request), or ''. Galleries are the plugin's job. */
function lp_seo_page_key( ?array $args ): string {
	if ( null === $args ) {
		if ( is_singular( 'prexies_gallery' ) ) {
			return '';
		}
		return is_front_page() ? 'index' : ( is_post_type_archive( 'prexies_gallery' ) ? 'galleries' : ( is_page() ? lp_page() : '' ) );
	}
	if ( ( $args['pta'] ?? '' ) === 'prexies_gallery' ) {
		return 'galleries';
	}
	if ( ! empty( $args['tax'] ) || empty( $args['id'] ) || 'page' !== get_post_type( (int) $args['id'] ) ) {
		return '';
	}
	$id = (int) $args['id'];
	if ( (int) get_option( 'page_on_front' ) === $id ) {
		return 'index';
	}
	$slugs = [ 'sports' => 'sports', 'how-it-works' => 'how', 'downloads' => 'downloads', 'contact' => 'contact', 'favorites' => 'favorites' ];
	return $slugs[ get_post_field( 'post_name', $id ) ] ?? '';
}

add_filter(
	'the_seo_framework_description_excerpt',
	function ( $excerpt, $args = null ) {
		$key = lp_seo_page_key( $args );
		if ( $key && ( $d = lp_page_description( $key ) ) ) {
			return $d;
		}
		// Pages added in WP admin: the Excerpt box (also the page's hero lede) beats the start of the text.
		$id = null === $args ? ( is_page() ? get_queried_object_id() : 0 ) : ( empty( $args['tax'] ) && empty( $args['pta'] ) ? (int) ( $args['id'] ?? 0 ) : 0 );
		$post = $id ? get_post( $id ) : null;
		return $post && 'page' === $post->post_type && '' !== trim( $post->post_excerpt ) ? wp_strip_all_tags( $post->post_excerpt ) : $excerpt;
	},
	20,
	2
);

/** No SEO plugin: print the description and basic social tags for the theme's pages. */
add_action(
	'wp_head',
	function (): void {
		if ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) || defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) ) {
			return;
		}
		$key  = lp_seo_page_key( null );
		$desc = $key ? ( ( is_page() && has_excerpt() ) ? get_the_excerpt() : lp_page_description( $key ) ) : '';
		if ( '' === $desc ) {
			return;
		}
		$url = is_front_page() ? home_url( '/' ) : ( is_post_type_archive() ? get_post_type_archive_link( 'prexies_gallery' ) : get_permalink() );
		printf( '<meta name="description" content="%s">' . "\n", esc_attr( $desc ) );
		foreach ( [ 'og:type' => 'website', 'og:site_name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), 'og:title' => wp_get_document_title(), 'og:description' => $desc, 'og:url' => $url ] as $p => $v ) {
			printf( '<meta property="%s" content="%s">' . "\n", esc_attr( $p ), esc_attr( $v ) );
		}
		echo '<meta name="twitter:card" content="summary">' . "\n";
	},
	5
);
