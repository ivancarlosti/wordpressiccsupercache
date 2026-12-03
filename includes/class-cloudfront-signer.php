<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * AWS Signature Version 4 signer for the CloudFront API.
 *
 * The plugin ships no AWS SDK, so the canonical request, the string to sign and
 * the signing key chain are built here. The class is deliberately free of
 * WordPress functions: `tests/cloudfront-signer.php` includes it directly and
 * checks it against the published `get-vanilla` test vector.
 *
 * @package   ICC_GG_WordPress_Super_Cache
 * @category  General
 * @author    Ivan Carlos
 * @copyright 2007-2026 Ivan Carlos Consultoria
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GPL-3.0-or-later
 * @link      https://docs.aws.amazon.com/general/latest/gr/signature-v4-examples.html
 */

/**
 * CloudFront signature helper class definition
 */
class ICC_GG_WordPress_Super_Cache_CloudFront_Signer
{
	/**
	 * Signature algorithm used by every request.
	 *
	 * @var string
	 */
	const ALGORITHM = 'AWS4-HMAC-SHA256';

	/**
	 * Returns the default credential scope values.
	 *
	 * @return array{region:string,service:string}
	 */
	public static function default_scope()
	{
		return [
			'region' => 'us-east-1',
			'service' => 'cloudfront',
		];
	}

	/**
	 * Returns the host, with the port when it is not the default one.
	 *
	 * @param string $url Absolute URL.
	 * @return string
	 */
	public static function host( $url )
	{
		$parts = parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}

		$host = strtolower( $parts['host'] );

		if ( isset( $parts['port'] ) ) {
			$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : 'https';
			$default = 'http' === $scheme ? 80 : 443;

			if ( (int) $parts['port'] !== $default ) {
				$host .= ':' . (int) $parts['port'];
			}
		}

		return $host;
	}

	/**
	 * Returns the canonical URI of a URL.
	 *
	 * Every path segment is encoded with the RFC 3986 unreserved set, which is
	 * what AWS expects; the separators and a trailing slash are preserved.
	 *
	 * @param string $url Absolute URL.
	 * @return string
	 */
	public static function canonical_uri( $url )
	{
		$parts = parse_url( $url );
		$path = is_array( $parts ) && isset( $parts['path'] ) ? (string) $parts['path'] : '/';

		if ( '' === $path ) {
			$path = '/';
		}

		$segments = explode( '/', $path );
		$uri = implode( '/', array_map( [ __CLASS__, 'encode_segment' ], $segments ) );

		return '' === $uri ? '/' : $uri;
	}

	/**
	 * Encodes one path segment without double encoding it.
	 *
	 * Permalinks arrive percent encoded, so the segment is decoded first: a
	 * `caf%C3%A9` slug must stay `caf%C3%A9` and never become `caf%25C3%25A9`.
	 *
	 * @param string $segment Raw or encoded path segment.
	 * @return string
	 */
	public static function encode_segment( $segment )
	{
		return rawurlencode( rawurldecode( (string) $segment ) );
	}

	/**
	 * Returns the canonical query string of a URL.
	 *
	 * Each name/value pair is encoded and the pairs are sorted in byte order,
	 * as required by Signature Version 4.
	 *
	 * @param string $url Absolute URL.
	 * @return string
	 */
	public static function canonical_query( $url )
	{
		$parts = parse_url( $url );

		if ( ! is_array( $parts ) || ! isset( $parts['query'] ) || '' === $parts['query'] ) {
			return '';
		}

		$pairs = [];

		foreach ( explode( '&', (string) $parts['query'] ) as $pair ) {
			if ( '' === $pair ) {
				continue;
			}

			$bits = explode( '=', $pair, 2 );
			$name = rawurlencode( rawurldecode( $bits[0] ) );
			$value = isset( $bits[1] ) ? rawurlencode( rawurldecode( $bits[1] ) ) : '';

			$pairs[] = $name . '=' . $value;
		}

		sort( $pairs, SORT_STRING );

		return implode( '&', $pairs );
	}

	/**
	 * Normalises a header map for signing.
	 *
	 * Names are lowercased, values trimmed and every run of whitespace
	 * collapsed to a single space.
	 *
	 * @param array $headers Header map, as `name => value`.
	 * @return array<string, string>
	 */
	public static function canonical_headers( array $headers )
	{
		$normalised = [];

		foreach ( $headers as $name => $value ) {
			$name = strtolower( trim( (string) $name ) );

			if ( '' === $name || is_array( $value ) ) {
				continue;
			}

			$normalised[ $name ] = trim( preg_replace( '/\s+/', ' ', (string) $value ) );
		}

		ksort( $normalised, SORT_STRING );

		return $normalised;
	}

	/**
	 * Builds the canonical request of a request.
	 *
	 * @param string $method  HTTP method.
	 * @param string $url     Absolute URL.
	 * @param string $body    Request body.
	 * @param array  $headers Signed header map, `name => value`.
	 * @return array{request:string,headers:array<string,string>,signed_headers:string,payload:string}
	 */
	public static function canonical_request( $method, $url, $body, array $headers )
	{
		$headers = self::canonical_headers( $headers );
		$signed_headers = implode( ';', array_keys( $headers ) );
		$payload = hash( 'sha256', (string) $body );

		$header_lines = '';

		foreach ( $headers as $name => $value ) {
			$header_lines .= $name . ':' . $value . "\n";
		}

		$request = strtoupper( (string) $method ) . "\n"
			. self::canonical_uri( $url ) . "\n"
			. self::canonical_query( $url ) . "\n"
			. $header_lines . "\n"
			. $signed_headers . "\n"
			. $payload;

		return [
			'request' => $request,
			'headers' => $headers,
			'signed_headers' => $signed_headers,
			'payload' => $payload,
		];
	}

	/**
	 * Builds the string to sign of a request.
	 *
	 * @param string $canonical_request Canonical request.
	 * @param string $amz_date          Request timestamp, `Ymd\THis\Z`.
	 * @param string $scope             Credential scope, `date/region/service/aws4_request`.
	 * @return string
	 */
	public static function string_to_sign( $canonical_request, $amz_date, $scope )
	{
		return self::ALGORITHM . "\n"
			. $amz_date . "\n"
			. $scope . "\n"
			. hash( 'sha256', $canonical_request );
	}

	/**
	 * Derives the signing key of a credential scope.
	 *
	 * @param string $secret  Secret access key.
	 * @param string $date    Request date, `Ymd`.
	 * @param string $region  AWS region.
	 * @param string $service AWS service name.
	 * @return string Raw binary key.
	 */
	public static function signing_key( $secret, $date, $region, $service )
	{
		$key = hash_hmac( 'sha256', $date, 'AWS4' . $secret, true );
		$key = hash_hmac( 'sha256', $region, $key, true );
		$key = hash_hmac( 'sha256', $service, $key, true );

		return hash_hmac( 'sha256', 'aws4_request', $key, true );
	}

	/**
	 * Signs a request and returns the headers to add to it.
	 *
	 * @param string $method      HTTP method.
	 * @param string $url         Absolute URL.
	 * @param string $body        Request body.
	 * @param array  $headers     Headers already set on the request, `name => value`.
	 * @param array  $credentials Credentials: `access_key_id`, `secret_access_key`,
	 *                            optional `session_token`, `region` and `service`.
	 * @param string $amz_date    Optional timestamp, defaults to now.
	 * @return array<string, string>
	 */
	public static function sign( $method, $url, $body, array $headers, array $credentials, $amz_date = '' )
	{
		$access_key_id = isset( $credentials['access_key_id'] ) ? (string) $credentials['access_key_id'] : '';
		$secret = isset( $credentials['secret_access_key'] ) ? (string) $credentials['secret_access_key'] : '';
		$session_token = isset( $credentials['session_token'] ) ? (string) $credentials['session_token'] : '';

		$scope_defaults = self::default_scope();
		$region = ! empty( $credentials['region'] ) ? (string) $credentials['region'] : $scope_defaults['region'];
		$service = ! empty( $credentials['service'] ) ? (string) $credentials['service'] : $scope_defaults['service'];

		if ( '' === $amz_date ) {
			$amz_date = gmdate( 'Ymd\THis\Z' );
		}

		$date = substr( $amz_date, 0, 8 );

		$headers['host'] = self::host( $url );
		$headers['x-amz-date'] = $amz_date;
		$headers['x-amz-content-sha256'] = hash( 'sha256', (string) $body );

		if ( '' !== $session_token ) {
			$headers['x-amz-security-token'] = $session_token;
		}

		$canonical = self::canonical_request( $method, $url, $body, $headers );
		$scope = $date . '/' . $region . '/' . $service . '/aws4_request';
		$signature = hash_hmac(
			'sha256',
			self::string_to_sign( $canonical['request'], $amz_date, $scope ),
			self::signing_key( $secret, $date, $region, $service )
		);

		$signed = [
			'X-Amz-Date' => $amz_date,
			'X-Amz-Content-Sha256' => $canonical['payload'],
			'Authorization' => self::ALGORITHM
				. ' Credential=' . $access_key_id . '/' . $scope
				. ', SignedHeaders=' . $canonical['signed_headers']
				. ', Signature=' . $signature,
		];

		if ( '' !== $session_token ) {
			$signed['X-Amz-Security-Token'] = $session_token;
		}

		return $signed;
	}
}
