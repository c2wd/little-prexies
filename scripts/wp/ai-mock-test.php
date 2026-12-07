<?php
/**
 * Dev only: exercise jersey suggestions end to end WITHOUT calling the real API.
 * WordPress's HTTP API is intercepted (pre_http_request), so the official SDK builds and sends a real
 * request, and gets back canned responses. Nothing is billed.
 *
 *   npm run wp -- eval-file wp-content/prexies-dev/ai-mock-test.php <attachment_id>
 */
use Prexies\Galleries as PG;

$id = (int) ( $args[0] ?? 0 );
putenv( 'ANTHROPIC_API_KEY=sk-ant-mock-not-a-real-key' );
if ( ! PG\ai_enabled() ) {
	WP_CLI::error( 'ai_enabled() is false (vendor/ missing?)' );
}

$captured = [];
$mode     = 'ok';
$calls    = 0;
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( &$captured, &$mode, &$calls ) {
		if ( ! str_contains( $url, 'api.anthropic.com' ) ) {
			return $pre;
		}
		++$calls;
		$captured = [ 'url' => $url, 'headers' => $args['headers'], 'body' => json_decode( $args['body'], true ) ];
		$json     = fn( $code, $body ) => [ 'headers' => [ 'content-type' => 'application/json', 'request-id' => 'req_mock' ], 'body' => wp_json_encode( $body ), 'response' => [ 'code' => $code, 'message' => 'x' ], 'cookies' => [] ];
		if ( 'rate' === $mode ) {
			return $json( 429, [ 'type' => 'error', 'error' => [ 'type' => 'rate_limit_error', 'message' => 'Rate limited (mock)' ] ] );
		}
		$text = wp_json_encode(
			[
				'numbers' => [
					[ 'number' => '13', 'team' => 'prexies', 'confidence' => 'high' ],
					[ 'number' => '22', 'team' => 'opponent', 'confidence' => 'high' ],
					[ 'number' => '7', 'team' => 'unsure', 'confidence' => 'medium' ],
					[ 'number' => '88', 'team' => 'prexies', 'confidence' => 'low' ],
				],
			]
		);
		return $json(
			200,
			[
				'id'            => 'msg_mock',
				'type'          => 'message',
				'role'          => 'assistant',
				'model'         => $captured['body']['model'],
				'content'       => 'refusal' === $mode ? [] : [ [ 'type' => 'text', 'text' => $text ] ],
				'stop_reason'   => 'refusal' === $mode ? 'refusal' : 'end_turn',
				'stop_sequence' => null,
				'usage'         => [ 'input_tokens' => 1450, 'output_tokens' => 120 ],
			]
		);
	},
	10,
	3
);

WP_CLI::log( "== 1. normal response, photo #$id" );
delete_post_meta( $id, PG\AI_META );
$res = PG\suggest_jerseys( $id );
if ( is_wp_error( $res ) ) {
	WP_CLI::error( $res->get_error_message() );
}
$b   = $captured['body'];
$img = $b['messages'][0]['content'][0];
WP_CLI::log( 'POST ' . $captured['url'] );
WP_CLI::log( 'header names: ' . implode( ', ', array_keys( $captured['headers'] ) ) );
WP_CLI::log( 'anthropic-beta: ' . ( $captured['headers']['anthropic-beta'] ?? '(none)' ) . ' | anthropic-version: ' . ( $captured['headers']['anthropic-version'] ?? '?' ) . ' | API key sent (Authorization: Bearer): ' . ( str_starts_with( (string) ( $captured['headers']['Authorization'] ?? '' ), 'Bearer sk-ant-mock' ) ? 'yes' : 'no' ) );
WP_CLI::log( 'model=' . $b['model'] . ' max_tokens=' . $b['max_tokens'] . ' fallbacks=' . wp_json_encode( $b['fallbacks'] ?? null ) . ' effort=' . ( $b['output_config']['effort'] ?? '?' ) . ' format=' . ( $b['output_config']['format']['type'] ?? '?' ) );
WP_CLI::log( 'image: type=' . $img['type'] . ' source=' . $img['source']['type'] . ' media_type=' . ( $img['source']['media_type'] ?? '-' ) . ' bytes(b64)=' . strlen( $img['source']['data'] ?? '' ) );
WP_CLI::log( 'text: ' . str_replace( "\n", ' | ', $b['messages'][0]['content'][1]['text'] ) );
WP_CLI::log( 'stored: ' . wp_json_encode( $res ) );
WP_CLI::log( 'suggestion (untagged numbers): ' . wp_json_encode( array_column( PG\ai_suggestion( $id ), 'number' ) ) );
$before = PG\photo_terms( $id )['jerseys'];
$acc    = PG\ai_accept( $id );
WP_CLI::log( 'accept -> tagged ' . wp_json_encode( $acc ) . ' ; jerseys now ' . wp_json_encode( PG\photo_terms( $id )['jerseys'] ) . ' ; suggestion left ' . wp_json_encode( PG\ai_suggestion( $id ) ) );

WP_CLI::log( '== 2. refusal' );
$mode = 'refusal';
$res  = PG\suggest_jerseys( $id );
WP_CLI::log( 'stored: ' . wp_json_encode( $res ) );

WP_CLI::log( '== 3. rate limited (429) every time' );
$mode  = 'rate';
$calls = 0;
$t     = microtime( true );
$res   = PG\suggest_jerseys( $id );
WP_CLI::log( sprintf( 'attempts=%d elapsed=%.1fs result=%s', $calls, microtime( true ) - $t, is_wp_error( $res ) ? $res->get_error_message() : 'ok?!' ) );

// leave the photo as it was
wp_set_object_terms( $id, $before, 'jersey', false );
delete_post_meta( $id, PG\AI_META );
PG\bust_cache();
WP_CLI::success( 'mock test done; photo restored' );
