<?php
/**
 * Search and answer engines: what the galleries tell The SEO Framework, plus the parts no SEO plugin knows.
 *
 * - Gallery titles, descriptions and structured data (ImageGallery about a SportsEvent), made from the
 *   gallery's sport, level, date, venue and photo count. A description typed into a gallery's SEO box wins.
 * - Social and structured-data images use the watermarked viewer size, never the clean original.
 * - The sport, level and season tag archives redirect to the matching filtered Galleries page, so there
 *   is one page per filter to index; author archives go to the home page.
 * - Sitemaps leave out users, the tag archives and the Favorites page.
 * - /llms.txt: a plain-text guide to the site for AI assistants.
 *
 * Works with The SEO Framework; with no SEO plugin active it prints a gallery's description, social tags and
 * structured data itself.
 */

namespace Prexies\Galleries;

defined( 'ABSPATH' ) || exit;

const TAG_REDIRECTS = [ 'sport' => 'sport', 'level' => 'level', 'season' => 'school-year' ]; // taxonomy => Galleries URL param

function tsf_active(): bool {
	return defined( 'THE_SEO_FRAMEWORK_VERSION' );
}

/** Some other SEO plugin is printing the head tags: leave the head alone. */
function other_seo_active(): bool {
	return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' );
}

/** The gallery a TSF query refers to (null args = the current page), or 0. */
function seo_gallery_id( ?array $args = null ): int {
	if ( null === $args ) {
		return is_singular( CPT ) ? (int) get_queried_object_id() : 0;
	}
	if ( ! empty( $args['tax'] ) || ! empty( $args['pta'] ) || empty( $args['id'] ) ) {
		return 0;
	}
	return CPT === get_post_type( (int) $args['id'] ) ? (int) $args['id'] : 0;
}

/**
 * The most the SEO Framework counts as a good title: gallery part + separator + site name.
 * (Over this it shows "too long"; Google also cuts long titles off.)
 */
const TITLE_BUDGET = 65;

/**
 * "Wash High vs South Allegheny · Football · Varsity". With $fit (the browser-tab and social title) it is
 * shortened to stay in budget: levels already named in the gallery title are left out, then levels, then the
 * sport, until it fits. The description and structured data always carry the full set.
 */
function gallery_seo_title( int $id, bool $fit = true ): string {
	$g    = gallery_data( $id );
	$full = trim( $g['title'] . ' · ' . $g['meta'], ' ·' );
	if ( ! $fit ) {
		return $full;
	}
	$site   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$room   = (int) apply_filters( 'prexies_title_budget', TITLE_BUDGET ) - ( 3 + mb_strlen( $site ) );
	$levels = array_values(
		array_filter(
			$g['levels'],
			fn( $l ) => ! preg_match( '/(?<!\w)' . preg_quote( html_entity_decode( $l, ENT_QUOTES ), '/' ) . '(?!\w)/iu', $g['title'] )
		)
	);
	$tries  = [];
	if ( '' !== $g['sport'] ) {
		$tries[] = implode( ' · ', array_filter( [ $g['title'], $g['sport'], level_label( $levels ) ] ) );
		$tries[] = $g['title'] . ' · ' . $g['sport'];
	}
	$tries[] = $g['title'];
	foreach ( $tries as $try ) {
		if ( mb_strlen( html_entity_decode( $try, ENT_QUOTES ) ) <= $room ) {
			return $try;
		}
	}
	return $g['title'];
}

/** "124 photos from Wash High vs South Allegheny: Varsity Football, Oct 03, 2026 at Wash High Stadium. …" */
function gallery_seo_description( int $id ): string {
	$g    = gallery_data( $id );
	$what = trim( $g['level'] . ' ' . $g['sport'] );
	$text = sprintf(
		/* translators: 1: photo count, 2: gallery title */
		_n( '%1$s photo from %2$s', '%1$s photos from %2$s', max( 1, $g['count'] ), 'prexies-galleries' ),
		number_format_i18n( $g['count'] ),
		$g['title']
	);
	$bits = array_filter( [ $what, $g['date'] ] );
	if ( $bits ) {
		$text .= ': ' . implode( ', ', $bits );
	}
	if ( '' !== $g['venue'] ) {
		$text .= ' ' . __( 'at', 'prexies-galleries' ) . ' ' . $g['venue'];
	}
	$text .= '. ' . __( 'Find your athlete by jersey number, then download or share the photos.', 'prexies-galleries' );
	return $text;
}

/** The watermarked viewer-size image for an attachment: [ url, width, height ] or null. */
function seo_image( int $attachment_id ): ?array {
	if ( ! $attachment_id ) {
		return null;
	}
	$src = wp_get_attachment_image_src( $attachment_id, SIZE_VIEW );
	return $src ? [ $src[0], (int) $src[1], (int) $src[2] ] : null;
}

/**
 * Who runs the site, added to the SEO plugin's Organization: where it's based, what it covers,
 * and how to get in touch (the contact page, not an email address).
 */
function organization_details(): array {
	$contact = ( $p = get_page_by_path( 'contact' ) ) && 'publish' === $p->post_status ? get_permalink( $p ) : '';
	return array_filter(
		[
			'description'  => 'Game-day photo galleries of Washington High School Prexies sports, by one photographer.',
			'address'      => [ '@type' => 'PostalAddress', 'addressLocality' => 'Washington', 'addressRegion' => 'PA', 'addressCountry' => 'US' ],
			'areaServed'   => 'Washington, PA',
			'knowsAbout'   => 'Washington High School Prexies sports',
			'contactPoint' => $contact ? [
				'@type'             => 'ContactPoint',
				'contactType'       => 'customer support',
				'url'               => $contact,
				'availableLanguage' => 'English',
				'areaServed'        => 'US',
			] : null,
		]
	);
}

/** schema.org entities for a gallery: the ImageGallery page and the game it covers. */
function gallery_schema( int $id ): array {
	$g     = gallery_data( $id );
	$url   = get_permalink( $id );
	$cover = (int) get_post_thumbnail_id( $id ) ?: ( gallery_photo_ids( $id )[0] ?? 0 );
	$img   = seo_image( $cover );
	$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

	$event = array_filter(
		[
			'@type'       => 'SportsEvent',
			'@id'         => $url . '#event',
			'name'        => $g['title'],
			'sport'       => $g['sport'] ?: null,
			'startDate'   => $g['iso'] ?: null,
			'eventStatus' => 'https://schema.org/EventScheduled',
			'location'    => '' !== $g['venue'] ? [ '@type' => 'Place', 'name' => $g['venue'] ] : null,
			'description' => trim( $g['level'] . ' ' . $g['sport'] ) ?: null,
		]
	);
	$gallery = array_filter(
		[
			'@type'         => 'ImageGallery',
			'@id'           => $url . '#gallery',
			'url'           => $url,
			'name'          => gallery_seo_title( $id, false ),
			'description'   => gallery_seo_description( $id ),
			'datePublished' => get_the_date( 'c', $id ),
			'dateModified'  => get_the_modified_date( 'c', $id ),
			'numberOfItems' => $g['count'],
			'about'         => [ '@id' => $url . '#event' ],
			'primaryImageOfPage' => $img ? [ '@type' => 'ImageObject', 'url' => $img[0], 'width' => $img[1], 'height' => $img[2] ] : null,
			'publisher'     => [ '@type' => 'Organization', 'name' => $site, 'url' => home_url( '/' ) ],
			'isAccessibleForFree' => true,
		]
	);
	return [ $gallery, $event ];
}

/* ------------------------------------------------------------------ */
/* The SEO Framework                                                   */
/* ------------------------------------------------------------------ */

add_filter(
	'the_seo_framework_title_from_generation',
	fn( $title, $args = null ) => ( $id = seo_gallery_id( $args ) ) ? gallery_seo_title( $id ) : $title,
	10,
	2
);

// Only used when the gallery's own SEO description box is empty.
add_filter(
	'the_seo_framework_description_excerpt',
	fn( $excerpt, $args = null ) => ( $id = seo_gallery_id( $args ) ) ? gallery_seo_description( $id ) : $excerpt,
	10,
	2
);

// TSF asks for 'full'; for gallery photos that's the clean original. Use the watermarked viewer size everywhere.
add_filter(
	'the_seo_framework_image_generation_params',
	function ( $params ) {
		if ( is_array( $params ) && ( $params['size'] ?? 'full' ) === 'full' ) {
			$params['size'] = SIZE_VIEW;
		}
		return $params;
	}
);

add_filter(
	'the_seo_framework_schema_graph_data',
	function ( $graph, $args = null ) {
		$graph = (array) $graph;
		$page  = null === $args && is_page() ? get_post_field( 'post_name', get_queried_object_id() ) : '';
		$types = [ 'contact' => 'ContactPage', 'about' => 'AboutPage' ];
		foreach ( $graph as &$entity ) {
			$type = (array) ( $entity['@type'] ?? [] );
			if ( in_array( 'Organization', $type, true ) ) {
				$entity += organization_details();
			} elseif ( isset( $types[ $page ] ) && in_array( 'WebPage', $type, true ) ) {
				$entity['@type'] = $types[ $page ];
			}
		}
		unset( $entity );
		$id = seo_gallery_id( $args );
		return $id ? array_merge( $graph, gallery_schema( $id ) ) : $graph;
	},
	10,
	2
);

add_filter(
	'the_seo_framework_sitemap_exclude_ids',
	function ( $ids ) {
		$fav = get_page_by_path( 'favorites' );
		return $fav ? array_merge( (array) $ids, [ $fav->ID ] ) : $ids;
	}
);

// TSF's sitemap lists posts and pages, not post type archives: add the Galleries page.
add_filter(
	'the_seo_framework_sitemap_additional_urls',
	function ( $urls ) {
		$urls[] = get_post_type_archive_link( CPT );
		return $urls;
	}
);

/* ------------------------------------------------------------------ */
/* No SEO plugin: print the basics ourselves                           */
/* ------------------------------------------------------------------ */

add_action(
	'wp_head',
	function (): void {
		if ( tsf_active() || other_seo_active() ) {
			return;
		}
		$id = seo_gallery_id(); // the theme handles its other pages
		if ( $id ) {
			$desc = (string) get_post_field( 'post_excerpt', $id ) ?: gallery_seo_description( $id );
			$img  = seo_image( (int) get_post_thumbnail_id( $id ) ?: ( gallery_photo_ids( $id )[0] ?? 0 ) );
			$tags = [
				'og:type'        => 'website',
				'og:title'       => gallery_seo_title( $id ),
				'og:description' => $desc,
				'og:url'         => get_permalink( $id ),
				'og:image'       => $img[0] ?? '',
				'og:image:width' => $img[1] ?? '',
				'og:image:height' => $img[2] ?? '',
			];
		} else {
			return;
		}
		if ( '' !== $desc ) {
			printf( '<meta name="description" content="%s">' . "\n", esc_attr( wp_strip_all_tags( $desc ) ) );
		}
		$tags['og:site_name'] = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		foreach ( array_filter( $tags ) as $prop => $val ) {
			printf( '<meta property="%s" content="%s">' . "\n", esc_attr( $prop ), esc_attr( wp_strip_all_tags( (string) $val ) ) );
		}
		echo '<meta name="twitter:card" content="' . ( empty( $tags['og:image'] ) ? 'summary' : 'summary_large_image' ) . '">' . "\n";
		if ( $id ) {
			print_json_ld( gallery_schema( $id ) );
		}
	},
	5
);

/** Print a JSON-LD @graph. */
function print_json_ld( array $graph ): void {
	echo '<script type="application/ld+json">' . wp_json_encode( [ '@context' => 'https://schema.org', '@graph' => array_values( $graph ) ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput
}

/* ------------------------------------------------------------------ */
/* One indexable page per filter                                       */
/* ------------------------------------------------------------------ */

add_action(
	'template_redirect',
	function (): void {
		// /galleries/?sport=football is the filtered Galleries page itself (the taxonomy's query var also
		// matches there): leave it alone. Only the tag archives (/sport/football/) redirect to it.
		$on_galleries = '' !== (string) get_query_var( 'post_type' );
		foreach ( TAG_REDIRECTS as $tax => $param ) {
			if ( ! $on_galleries && is_tax( $tax ) ) {
				$term = get_queried_object();
				$val  = 'level' === $tax ? $term->name : $term->slug; // the Galleries page matches levels by name
				wp_safe_redirect( add_query_arg( $param, rawurlencode( $val ), get_post_type_archive_link( CPT ) ), 301 );
				exit;
			}
		}
		if ( is_author() ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	},
	1
);

// WordPress's own sitemap (used when no SEO plugin replaces it).
add_filter( 'wp_sitemaps_add_provider', fn( $provider, $name ) => 'users' === $name ? false : $provider, 10, 2 );
add_filter( 'wp_sitemaps_taxonomies', fn( $taxes ) => array_diff_key( $taxes, TAG_REDIRECTS ) );
add_filter(
	'wp_sitemaps_posts_query_args',
	function ( $args, $post_type ) {
		$fav = 'page' === $post_type ? get_page_by_path( 'favorites' ) : null;
		if ( $fav ) {
			$args['post__not_in'] = array_merge( $args['post__not_in'] ?? [], [ $fav->ID ] );
		}
		return $args;
	},
	10,
	2
);

/* ------------------------------------------------------------------ */
/* /llms.txt                                                           */
/* ------------------------------------------------------------------ */

add_action(
	'init',
	function (): void {
		add_rewrite_rule( '^llms\.txt$', 'index.php?prexies_llms=1', 'top' );
	}
);
add_filter( 'query_vars', fn( $vars ) => array_merge( $vars, [ 'prexies_llms' ] ) );
add_filter( 'redirect_canonical', fn( $redirect ) => get_query_var( 'prexies_llms' ) ? false : $redirect ); // no trailing slash added

add_action(
	'template_redirect',
	function (): void {
		if ( ! get_query_var( 'prexies_llms' ) ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo llms_txt(); // phpcs:ignore WordPress.Security.EscapeOutput -- plain text
		exit;
	},
	0
);

/** The llms.txt body (Markdown, per llmstxt.org). */
function llms_txt(): string {
	$name  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$tag   = wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES );
	$clean = fn( $s ) => trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $s ) ) );
	$out   = "# $name\n\n";
	if ( '' !== $tag ) {
		$out .= '> ' . $clean( $tag ) . "\n\n";
	}
	$out .= "Game-day photo galleries of Washington High School (Washington, PA) Prexies sports teams, taken by one photographer. Every gallery is free to browse. Visitors find an athlete by jersey number, then download or share photos for personal use.\n\n";

	$contact = ( $p = get_page_by_path( 'contact' ) ) && 'publish' === $p->post_status ? get_permalink( $p ) : home_url( '/contact/' );
	$out    .= "## When to use this site\n\n";
	$out    .= "- Use it for photos of Washington High School (Washington, PA) Prexies sports: games, senior nights, media days and team portraits.\n";
	$out    .= "- To find one athlete, open the gallery for that game and search their jersey number (for example #13). Galleries can also be filtered by photo type.\n";
	$out    .= "- Galleries usually go live within 48 hours of the final whistle, so a game from the last two days may not be posted yet.\n";
	$out    .= "- Photos are free to download for personal use: sharing on social media, printing at home, recruiting profiles. They may not be sold or used in ads or merchandise without permission.\n";
	$out    .= "- This site has no scores, schedules or rosters, and covers only Washington High School.\n";
	$out    .= "- To request a game, ask for a photo to be taken down, or get help with a download, send people to the contact page: $contact\n\n";

	$out .= "## Pages\n\n";
	foreach ( [ 'galleries' => 'Galleries', 'sports' => 'Sports', 'how-it-works' => 'How it works', 'downloads' => 'Downloads', 'contact' => 'Contact', 'about' => 'About', 'privacy' => 'Privacy policy' ] as $slug => $label ) {
		if ( 'galleries' === $slug ) {
			$p   = null;
			$url = get_post_type_archive_link( CPT );
		} elseif ( 'privacy' === $slug ) {
			$p   = ( $pid = (int) get_option( 'wp_page_for_privacy_policy' ) ) ? get_post( $pid ) : null;
			$url = $p && 'publish' === $p->post_status ? get_permalink( $p ) : '';
		} else {
			$p   = get_page_by_path( $slug );
			$url = $p && 'publish' === $p->post_status ? get_permalink( $p ) : '';
		}
		if ( $url ) {
			$desc = 'galleries' === $slug ? 'every gallery, filterable by sport, level and season' : ( $p && has_excerpt( $p ) ? $clean( get_the_excerpt( $p ) ) : '' );
			$out .= "- [$label]($url)" . ( $desc ? ": $desc" : '' ) . "\n";
		}
	}

	$galleries = array_slice( galleries_data(), 0, 50 );
	if ( $galleries ) {
		$out .= "\n## Recent galleries\n\n";
		foreach ( $galleries as $g ) {
			$bits = array_filter( [ $g['meta'], $g['date'], $g['count'] . ' photos' ] );
			$out .= '- [' . $g['title'] . '](' . $g['url'] . '): ' . implode( ', ', $bits ) . "\n";
		}
	}
	return $out;
}
