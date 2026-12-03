<?php
/**
 * Standalone checks for the hand-rolled AWS Signature Version 4 signer.
 *
 * Usage: php tests/cloudfront-signer.php
 *
 * No WordPress or AWS account is needed. The first case replays the published
 * `get-vanilla` request of the AWS SigV4 test suite, so the canonical request,
 * the string to sign and the signing key chain are compared with a known-good
 * reference instead of with themselves.
 *
 * @package ICC_GG_WordPress_Super_Cache
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/' );

require dirname( __DIR__ ) . '/includes/class-cloudfront-signer.php';

$signer_class = 'ICC_GG_WordPress_Super_Cache_CloudFront_Signer';
$failures     = 0;

/**
 * Records one assertion.
 *
 * @param string $label     Description of the expectation.
 * @param bool   $condition Result of the expectation.
 * @param string $detail    Extra context shown on failure.
 * @return void
 */
function icc_assert( $label, $condition, $detail = '' )
{
	global $failures;

	if ( $condition ) {
		echo "ok - {$label}\n";

		return;
	}

	++$failures;

	echo "not ok - {$label}" . ( '' !== $detail ? " ({$detail})" : '' ) . "\n";
}

$vanilla_url = 'https://example.amazonaws.com/';

$vanilla_headers = [
	'Host' => 'example.amazonaws.com',
	'X-Amz-Date' => '20150830T123600Z',
];

$vanilla_credentials = [
	'access_key_id' => 'AKIDEXAMPLE',
	'secret_access_key' => 'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY',
	'region' => 'us-east-1',
	'service' => 'service',
];

$canonical = $signer_class::canonical_request( 'GET', $vanilla_url, '', $vanilla_headers );

$expected_canonical = "GET\n"
	. "/\n"
	. "\n"
	. "host:example.amazonaws.com\n"
	. "x-amz-date:20150830T123600Z\n"
	. "\n"
	. "host;x-amz-date\n"
	. 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

icc_assert(
	'canonical request matches the get-vanilla vector',
	$expected_canonical === $canonical['request'],
	str_replace( "\n", '\\n', $canonical['request'] )
);

// The vector signs only host and x-amz-date; sign() always signs the payload
// hash too, so the reference signature is rebuilt from the canonical request.
$scope = '20150830/us-east-1/service/aws4_request';
$vector_signature = hash_hmac(
	'sha256',
	$signer_class::string_to_sign( $canonical['request'], '20150830T123600Z', $scope ),
	$signer_class::signing_key(
		'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY',
		'20150830',
		'us-east-1',
		'service'
	)
);

icc_assert(
	'signing key chain reproduces the get-vanilla signature',
	'5fa00fa31553b73ebf1942676e86291e8372ff2a2260956d9b8aae1d763fbf31' === $vector_signature,
	$vector_signature
);

$signed_vanilla = $signer_class::sign( 'GET', $vanilla_url, '', $vanilla_headers, $vanilla_credentials, '20150830T123600Z' );

icc_assert(
	'authorization header carries the credential scope and signed headers',
	0 === strpos(
		$signed_vanilla['Authorization'],
		'AWS4-HMAC-SHA256 Credential=AKIDEXAMPLE/' . $scope . ', SignedHeaders=host;x-amz-content-sha256;x-amz-date, Signature='
	),
	$signed_vanilla['Authorization']
);

icc_assert(
	'signature is a 64 characters hex digest',
	1 === preg_match( '/, Signature=[0-9a-f]{64}$/', $signed_vanilla['Authorization'] )
);

icc_assert(
	'an unsigned request hashes the empty payload',
	'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855' === $signed_vanilla['X-Amz-Content-Sha256']
);

icc_assert(
	'no session token header is sent without a token',
	! isset( $signed_vanilla['X-Amz-Security-Token'] )
);

// The invalidation request the controller builds.
$invalidation_url = 'https://cloudfront.amazonaws.com/2020-05-31/distribution/E1PA6795UKMFR9/invalidation';
$invalidation_body = '<InvalidationBatch><Paths><Quantity>1</Quantity><Items><Path>/*</Path></Items></Paths>'
	. '<CallerReference>icc-gg-1</CallerReference></InvalidationBatch>';

$cloudfront_credentials = [
	'access_key_id' => 'AKIDEXAMPLE',
	'secret_access_key' => 'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY',
	'region' => 'us-east-1',
];

$signed_invalidation = $signer_class::sign(
	'POST',
	$invalidation_url,
	$invalidation_body,
	[ 'Content-Type' => 'text/xml; charset=UTF-8' ],
	$cloudfront_credentials,
	'20150830T123600Z'
);

icc_assert(
	'cloudfront requests are scoped to the global endpoint region',
	false !== strpos( $signed_invalidation['Authorization'], 'Credential=AKIDEXAMPLE/20150830/us-east-1/cloudfront/aws4_request' ),
	$signed_invalidation['Authorization']
);

icc_assert(
	'content type is part of the signed headers',
	false !== strpos( $signed_invalidation['Authorization'], 'SignedHeaders=content-type;host;x-amz-content-sha256;x-amz-date' ),
	$signed_invalidation['Authorization']
);

icc_assert(
	'the body hash is the payload hash',
	hash( 'sha256', $invalidation_body ) === $signed_invalidation['X-Amz-Content-Sha256']
);

$signed_with_token = $signer_class::sign(
	'POST',
	$invalidation_url,
	$invalidation_body,
	[],
	[
		'access_key_id' => 'AKIDEXAMPLE',
		'secret_access_key' => 'secret',
		'session_token' => 'SESSIONTOKEN',
	],
	'20150830T123600Z'
);

icc_assert(
	'a session token is sent and signed',
	isset( $signed_with_token['X-Amz-Security-Token'] )
		&& false !== strpos(
			$signed_with_token['Authorization'],
			'SignedHeaders=host;x-amz-content-sha256;x-amz-date;x-amz-security-token'
		),
	$signed_with_token['Authorization']
);

icc_assert(
	'the signing region and service can be overridden',
	false !== strpos(
		$signer_class::sign(
			'POST',
			$invalidation_url,
			'',
			[],
			[
				'access_key_id' => 'AKIDEXAMPLE',
				'secret_access_key' => 'secret',
				'region' => 'eu-west-1',
				'service' => 'cloudfront',
			],
			'20150830T123600Z'
		)['Authorization'],
		'/20150830/eu-west-1/cloudfront/aws4_request'
	)
);

icc_assert(
	'path segments are RFC 3986 encoded',
	'/about%20us/%C3%A7%C3%A3o/' === $signer_class::canonical_uri( 'https://example.com/about%20us/%C3%A7%C3%A3o/' )
);

icc_assert(
	'an encoded path is not encoded twice',
	'/caf%C3%A9/' === $signer_class::canonical_uri( 'https://example.com/caf%C3%A9/' )
);

icc_assert(
	'a missing path becomes the root',
	'/' === $signer_class::canonical_uri( 'https://example.com' )
);

icc_assert(
	'query pairs are sorted',
	'a=1&b=2&c=3' === $signer_class::canonical_query( 'https://example.com/?c=3&a=1&b=2' )
);

icc_assert(
	'query values are encoded',
	'a%20b=c%2Fd' === $signer_class::canonical_query( 'https://example.com/?a%20b=c%2Fd' )
);

icc_assert(
	'non default ports stay in the host',
	'example.com:8080' === $signer_class::host( 'http://example.com:8080/x' )
);

icc_assert(
	'default ports are dropped',
	'example.com' === $signer_class::host( 'https://example.com:443/x' )
);

if ( $failures > 0 ) {
	echo "\n{$failures} assertion(s) failed.\n";
	exit( 1 );
}

echo "\nAll assertions passed.\n";
