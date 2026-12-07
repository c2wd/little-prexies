<?php
/**
 * A PSR-18 HTTP client backed by WordPress's HTTP API (wp_remote_request), plus a php-http/discovery
 * strategy that offers it. Lets the Anthropic SDK run inside WordPress without bundling Guzzle (which often
 * clashes with other plugins' copies) and honours WordPress's proxy and SSL settings.
 * Loaded only when jersey suggestions are used (after vendor/autoload.php).
 */

namespace Prexies\Galleries;

use Http\Discovery\Strategy\DiscoveryStrategy;
use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

defined( 'ABSPATH' ) || exit;

final class WpHttpException extends \RuntimeException implements ClientExceptionInterface {}

final class WpHttpClient implements ClientInterface {
	public function sendRequest( RequestInterface $request ): ResponseInterface {
		$headers = [];
		foreach ( $request->getHeaders() as $name => $values ) {
			$headers[ $name ] = implode( ', ', $values );
		}
		$res = wp_remote_request(
			(string) $request->getUri(),
			[
				'method'      => $request->getMethod(),
				'headers'     => $headers,
				'body'        => (string) $request->getBody(),
				'timeout'     => 120,
				'redirection' => 3,
				'httpversion' => '1.1',
			]
		);
		if ( is_wp_error( $res ) ) {
			throw new WpHttpException( $res->get_error_message() );
		}
		$out_headers = [];
		foreach ( wp_remote_retrieve_headers( $res ) as $name => $value ) {
			$out_headers[ $name ] = $value;
		}
		return new Response(
			(int) wp_remote_retrieve_response_code( $res ),
			$out_headers,
			(string) wp_remote_retrieve_body( $res )
		);
	}
}

/** Offered first to Psr18ClientDiscovery::find(). */
final class WpHttpStrategy implements DiscoveryStrategy {
	public static function getCandidates( $type ) {
		if ( ClientInterface::class === $type ) {
			return [ [ 'class' => WpHttpClient::class, 'condition' => WpHttpClient::class ] ];
		}
		return [];
	}
}
