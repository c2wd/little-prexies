<?php
/**
 * Jersey-number suggestions with the Claude API.
 *
 * Reads the numbers on players' jerseys in a photo and stores them as *suggestions*; nothing is tagged until
 * the photographer accepts them (Photos panel or `wp prexies suggest`). Off until an API key is configured:
 *
 *   define( 'PREXIES_ANTHROPIC_API_KEY', 'sk-ant-...' );   // or the ANTHROPIC_API_KEY environment variable
 *   define( 'PREXIES_AI_MODEL', 'claude-haiku-5-5' );       // optional
 *   define( 'PREXIES_AI_TEAM_HINT', 'The Prexies wear red and black.' );  // optional, helps skip opponents
 *   define( 'PREXIES_AI_AUTO', true );                       // optional: queue new untagged uploads automatically
 *
 * Uses the official Anthropic PHP SDK (vendor/, `composer install`). Its HTTP requests go through WordPress's
 * HTTP API via a small PSR-18 adapter, so no extra HTTP library is bundled.
 */

namespace Prexies\Galleries;

defined( 'ABSPATH' ) || exit;

const AI_DEFAULT_MODEL = 'claude-haiku-5-5';
const AI_META          = '_px_ai';
const AI_CRON          = 'prexies_ai_run';
const AI_BATCH         = 12; // photos per background run

function ai_config(): array {
	$c = fn( $name, $default = '' ) => defined( $name ) ? constant( $name ) : $default;
	return [
		'key'       => (string) ( $c( 'PREXIES_ANTHROPIC_API_KEY' ) ?: getenv( 'ANTHROPIC_API_KEY' ) ?: '' ),
		'model'     => (string) $c( 'PREXIES_AI_MODEL', AI_DEFAULT_MODEL ),
		'team_hint' => (string) $c( 'PREXIES_AI_TEAM_HINT', '' ),
		'auto'      => (bool) $c( 'PREXIES_AI_AUTO', true ),
	];
}

function ai_enabled(): bool {
	return '' !== ai_config()['key'] && is_readable( PREXIES_GALLERIES_DIR . 'vendor/autoload.php' );
}

/* ------------------------------------------------------------------ */
/* SDK bootstrap                                                       */
/* ------------------------------------------------------------------ */
function ai_client(): \Anthropic\Client {
	static $client = null;
	if ( $client ) {
		return $client;
	}
	require_once PREXIES_GALLERIES_DIR . 'vendor/autoload.php';
	require_once __DIR__ . '/wp-http-client.php';
	// The SDK finds its HTTP client through php-http/discovery: offer WordPress's.
	\Http\Discovery\Psr18ClientDiscovery::prependStrategy( WpHttpStrategy::class );
	$client = new \Anthropic\Client(
		apiKey: ai_config()['key'],
		requestOptions: [ 'maxRetries' => 2, 'timeout' => 120.0 ],
	);
	return $client;
}

/* ------------------------------------------------------------------ */
/* Reading one photo                                                   */
/* ------------------------------------------------------------------ */
const AI_SYSTEM = <<<'TXT'
You read jersey numbers in high school sports photos so a team photographer can tag which athletes appear.

Report every number that is printed on a player's uniform (jersey, shorts or warm-up) and readable in the photo, including numbers that are partly hidden but still clearly identifiable. Ignore numbers that are not on a player's uniform: scoreboards, banners, signs, yard lines, field markings, equipment, and spectators' clothing.

For each number, say which team the player is on: "prexies" if they are on the home team described below, "opponent" if they are clearly on the other team, or "unsure" if you can't tell. Say how confident you are in the digits themselves: "high" when they are fully legible, "medium" when partly hidden or blurred but most likely right, "low" when it is a guess.

If no uniform numbers are readable, return an empty list. Report each number once per photo.
TXT;

/** JSON schema for structured output. */
function ai_schema(): array {
	return [
		'type'                 => 'object',
		'properties'           => [
			'numbers' => [
				'type'  => 'array',
				'items' => [
					'type'                 => 'object',
					'properties'           => [
						'number'     => [ 'type' => 'string', 'description' => 'The digits on the uniform, e.g. "7" or "13".' ],
						'team'       => [ 'type' => 'string', 'enum' => [ 'prexies', 'opponent', 'unsure' ] ],
						'confidence' => [ 'type' => 'string', 'enum' => [ 'high', 'medium', 'low' ] ],
					],
					'required'             => [ 'number', 'team', 'confidence' ],
					'additionalProperties' => false,
				],
			],
		],
		'required'             => [ 'numbers' ],
		'additionalProperties' => false,
	];
}

/** The image block: the 1800px viewer copy (base64 from disk, or its public URL if it's only in the bucket). */
function ai_image_block( int $id ) {
	$meta = wp_get_attachment_metadata( $id );
	$rel  = (string) get_post_meta( $id, '_wp_attached_file', true );
	$dir  = dirname( $rel );
	$file = $meta['sizes'][ SIZE_VIEW ]['file'] ?? '';
	[ $basedir ] = uploads_base();
	$path = $file ? $basedir . ( '.' === $dir ? '' : $dir . '/' ) . $file : $basedir . $rel;
	if ( is_readable( $path ) && filesize( $path ) < 4 * MB_IN_BYTES ) {
		return [ 'type' => 'base64', 'mediaType' => 'image/jpeg', 'data' => base64_encode( (string) file_get_contents( $path ) ) ]; // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions
	}
	// Only in the bucket: fetch the viewer copy and send it inline (works for private buckets too).
	if ( $file && is_offloaded( $id ) && storage_enabled() && ! hidden_token( $id ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$tmp = wp_tempnam( 'prexies-ai' );
		$got = ( new S3() )->get_to_file( ( '.' === $dir ? '' : $dir . '/' ) . $file, $tmp );
		$data = is_wp_error( $got ) ? '' : (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_delete_file( $tmp );
		if ( '' !== $data ) {
			return [ 'type' => 'base64', 'mediaType' => 'image/jpeg', 'data' => base64_encode( $data ) ]; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		}
	}
	$src = wp_get_attachment_image_src( $id, SIZE_VIEW );
	if ( $src && str_starts_with( $src[0], 'https://' ) ) {
		return [ 'type' => 'url', 'url' => $src[0] ];
	}
	return new \WP_Error( 'no_image', 'No readable image for this photo.' );
}

/**
 * Ask Claude for the jersey numbers in one photo and store them as a suggestion.
 * Returns the stored record, or WP_Error.
 */
function suggest_jerseys( int $id ) {
	if ( ! ai_enabled() ) {
		return new \WP_Error( 'ai_off', 'Jersey suggestions are not configured (no API key).' );
	}
	$gallery = attachment_gallery_id( $id );
	if ( ! $gallery ) {
		return new \WP_Error( 'not_gallery', 'Not a gallery photo.' );
	}
	$source = ai_image_block( $id );
	if ( is_wp_error( $source ) ) {
		return $source;
	}
	$cfg     = ai_config();
	$sport   = first_term_name( $gallery, 'sport' );
	$context = 'Sport: ' . ( $sport ?: 'unknown' ) . '.';
	$opp     = (string) get_post_meta( $gallery, '_px_opponent', true );
	if ( $opp ) {
		$context .= ' Opponent: ' . $opp . '.';
	}
	$context .= ' Home team: the Prexies. ' . ( $cfg['team_hint'] ?: '' );

	// Server-side refusal fallback exists on Opus/Sonnet-class models only; Haiku rejects a fallback list and
	// ignores "default", so for Haiku (the default) refusals are handled below, client-side.
	$fallback = str_contains( $cfg['model'], 'haiku' ) ? [] : [
		'fallbacks' => 'default',
		'betas'     => [ 'server-side-fallback-2026-07-01' ],
	];

	try {
		$message = ai_client()->beta->messages->create(
			...$fallback,
			model: $cfg['model'],
			maxTokens: 4000,
			system: AI_SYSTEM,
			messages: [
				[
					'role'    => 'user',
					'content' => [
						[ 'type' => 'image', 'source' => $source ],
						[ 'type' => 'text', 'text' => trim( $context ) . "\n\nWhich jersey numbers are readable in this photo?" ],
					],
				],
			],
			outputConfig: [
				'effort' => 'low', // a quick visual read, not a reasoning task
				'format' => [ 'type' => 'json_schema', 'schema' => ai_schema() ],
			],
		);
	} catch ( \Anthropic\Core\Exceptions\APIStatusException $e ) {
		return ai_store_error( $id, 'API error (' . $e->getType() . '): ' . $e->getMessage() );
	} catch ( \Throwable $e ) {
		return ai_store_error( $id, 'Request failed: ' . $e->getMessage() );
	}

	$usage = [ 'in' => (int) ( $message->usage->inputTokens ?? 0 ), 'out' => (int) ( $message->usage->outputTokens ?? 0 ) ];
	if ( 'refusal' === $message->stopReason ) {
		$record = [ 'status' => 'refused', 'numbers' => [], 'model' => (string) $message->model, 'at' => time(), 'usage' => $usage ];
		update_post_meta( $id, AI_META, $record );
		return $record;
	}
	if ( 'max_tokens' === $message->stopReason ) {
		return ai_store_error( $id, 'The response was cut off (max_tokens).' );
	}
	$text = '';
	foreach ( $message->content as $block ) {
		if ( 'text' === $block->type ) {
			$text = $block->text;
			break;
		}
	}
	$data = json_decode( $text, true );
	if ( ! is_array( $data ) || ! isset( $data['numbers'] ) || ! is_array( $data['numbers'] ) ) {
		return ai_store_error( $id, 'Unexpected response.' );
	}

	$numbers = [];
	foreach ( $data['numbers'] as $n ) {
		$num = preg_replace( '/\D/', '', (string) ( $n['number'] ?? '' ) );
		if ( '' === $num || strlen( $num ) > 2 || 'opponent' === ( $n['team'] ?? '' ) || 'low' === ( $n['confidence'] ?? '' ) ) {
			continue; // only Prexies (or unsure) numbers we're reasonably sure of
		}
		$num             = (string) (int) $num;
		$numbers[ $num ] = [ 'number' => $num, 'confidence' => (string) $n['confidence'], 'team' => (string) $n['team'] ];
	}
	$record = [
		'status'  => 'done',
		'numbers' => array_values( $numbers ),
		'model'   => (string) $message->model,
		'at'      => time(),
		'usage'   => $usage,
	];
	update_post_meta( $id, AI_META, $record );
	delete_post_meta( $id, '_px_ai_queued' );
	return $record;
}

function ai_store_error( int $id, string $msg ): \WP_Error {
	update_post_meta( $id, AI_META, [ 'status' => 'error', 'numbers' => [], 'error' => $msg, 'at' => time() ] );
	delete_post_meta( $id, '_px_ai_queued' );
	return new \WP_Error( 'ai_failed', $msg );
}

/** The current suggestion for a photo: numbers not already tagged. */
function ai_suggestion( int $id ): array {
	$rec = get_post_meta( $id, AI_META, true );
	if ( ! is_array( $rec ) || 'done' !== ( $rec['status'] ?? '' ) || ! empty( $rec['dismissed'] ) ) {
		return [];
	}
	$tagged = photo_terms( $id )['jerseys'];
	return array_values( array_filter( $rec['numbers'], fn( $n ) => ! in_array( $n['number'], $tagged, true ) ) );
}

/** Accept: tag the suggested numbers. */
function ai_accept( int $id ): array {
	$nums = array_column( ai_suggestion( $id ), 'number' );
	if ( $nums ) {
		wp_set_object_terms( $id, $nums, 'jersey', true );
	}
	return $nums;
}

function ai_dismiss( int $id ): void {
	$rec = get_post_meta( $id, AI_META, true );
	if ( is_array( $rec ) ) {
		$rec['dismissed'] = true;
		update_post_meta( $id, AI_META, $rec );
	}
}

/* ------------------------------------------------------------------ */
/* Queue: new untagged uploads are read in the background              */
/* ------------------------------------------------------------------ */

/** Gallery photos with no jersey tags and no suggestion yet. */
function ai_pending_ids( int $gallery_id = 0, int $limit = -1 ): array {
	$args = [
		'post_type'      => 'attachment',
		'post_status'    => 'inherit',
		'post_mime_type' => 'image',
		'posts_per_page' => $limit,
		'fields'         => 'ids',
		'orderby'        => 'ID',
		'order'          => 'ASC',
		'meta_query'     => [ [ 'key' => AI_META, 'compare' => 'NOT EXISTS' ], [ 'key' => '_prexies_hidden', 'compare' => 'NOT EXISTS' ] ], // phpcs:ignore WordPress.DB.SlowDBQuery
		'tax_query'      => [ [ 'taxonomy' => 'jersey', 'operator' => 'NOT EXISTS' ] ], // phpcs:ignore WordPress.DB.SlowDBQuery
	];
	if ( $gallery_id ) {
		$args['post_parent'] = $gallery_id;
	} else {
		$args['post_parent__in'] = get_posts( [ 'post_type' => CPT, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ] ) ?: [ 0 ];
	}
	return array_map( 'intval', get_posts( $args ) );
}

add_filter(
	'wp_generate_attachment_metadata',
	function ( array $metadata, int $id, string $context = 'create' ): array {
		if ( 'create' === $context && ai_enabled() && ai_config()['auto'] && attachment_gallery_id( $id ) && ! photo_terms( $id )['jerseys'] ) {
			update_post_meta( $id, '_px_ai_queued', 1 );
			if ( ! wp_next_scheduled( AI_CRON ) ) {
				wp_schedule_single_event( time() + 30, AI_CRON );
			}
		}
		return $metadata;
	},
	40,
	3
);

add_action(
	AI_CRON,
	function (): void {
		if ( ! ai_enabled() ) {
			return;
		}
		$ids = get_posts( [ 'post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => AI_BATCH, 'fields' => 'ids', 'meta_key' => '_px_ai_queued', 'meta_value' => 1 ] ); // phpcs:ignore WordPress.DB.SlowDBQuery
		foreach ( $ids as $id ) {
			suggest_jerseys( (int) $id );
		}
		if ( count( $ids ) === AI_BATCH ) {
			wp_schedule_single_event( time() + 10, AI_CRON ); // more waiting
		}
		bust_cache();
	}
);

/* ------------------------------------------------------------------ */
/* Admin AJAX: run on a gallery, accept, dismiss                       */
/* ------------------------------------------------------------------ */
add_action(
	'wp_ajax_prexies_ai',
	function (): void {
		check_ajax_referer( NONCE );
		$gallery = absint( $_POST['gallery_id'] ?? 0 );
		if ( ! $gallery || ! is_gallery( $gallery ) || ! current_user_can( 'edit_post', $gallery ) ) {
			wp_send_json_error( [ 'message' => __( 'Not allowed.', 'prexies-galleries' ) ], 403 );
		}
		$do = sanitize_key( $_POST['do'] ?? '' );

		if ( 'run' === $do ) {
			if ( ! ai_enabled() ) {
				wp_send_json_error( [ 'message' => __( 'Add PREXIES_ANTHROPIC_API_KEY to wp-config.php to turn on jersey suggestions.', 'prexies-galleries' ) ], 400 );
			}
			$done   = [];
			$errors = [];
			foreach ( ai_pending_ids( $gallery, 3 ) as $id ) {
				$res = suggest_jerseys( $id );
				if ( is_wp_error( $res ) ) {
					$errors[] = $res->get_error_message();
				}
				$done[] = photo_card_data( $id );
			}
			bust_cache();
			wp_send_json_success( [ 'photos' => $done, 'remaining' => count( ai_pending_ids( $gallery ) ), 'errors' => $errors ] );
		}

		$ids = array_values( array_filter( array_map( 'absint', (array) ( $_POST['ids'] ?? [] ) ), fn( $id ) => attachment_gallery_id( $id ) === $gallery ) );
		foreach ( $ids as $id ) {
			if ( 'accept' === $do ) {
				ai_accept( $id );
			} elseif ( 'dismiss' === $do ) {
				ai_dismiss( $id );
			}
		}
		bust_cache();
		wp_send_json_success( [ 'photos' => array_map( __NAMESPACE__ . '\\photo_card_data', $ids ) ] );
	}
);
