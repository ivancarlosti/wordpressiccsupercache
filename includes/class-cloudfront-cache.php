<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Amazon CloudFront page cache controller.
 *
 * CloudFront exposes no `PURGE` verb: a purge is the `CreateInvalidation` API
 * call, an XML request signed with AWS Signature Version 4. The signer lives in
 * `includes/class-cloudfront-signer.php` so the plugin keeps working without
 * the AWS SDK, and this class only deals with settings, the invalidation batch,
 * the throttle and the `Cache-Control` headers CloudFront needs at the origin.
 *
 * @package   ICC_GG_WordPress_Super_Cache
 * @category  General
 * @author    Ivan Carlos
 * @copyright 2007-2026 Ivan Carlos Consultoria
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GPL-3.0-or-later
 */

/**
 * CloudFront cache class definition
 */
class ICC_GG_WordPress_Super_Cache_CloudFront_Cache
{
	/**
	 * Option name holding the CloudFront settings.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'icc_gg_wordpress_super_cache_cloudfront_cache';

	/**
	 * Option name holding the last invalidation that was created.
	 *
	 * @var string
	 */
	const LAST_INVALIDATION_OPTION = 'icc_gg_wordpress_super_cache_cloudfront_last_invalidation';

	/**
	 * Transient holding the last connection test.
	 *
	 * @var string
	 */
	const TEST_TRANSIENT = 'icc_gg_wordpress_super_cache_cloudfront_test';

	/**
	 * Transient used to throttle automatic invalidations.
	 *
	 * @var string
	 */
	const THROTTLE_TRANSIENT = 'icc_gg_wordpress_super_cache_cloudfront_throttle';

	/**
	 * CloudFront API version used in every request path.
	 *
	 * @var string
	 */
	const API_VERSION = '2020-05-31';

	/**
	 * CloudFront API host.
	 *
	 * @var string
	 */
	const API_HOST = 'https://cloudfront.amazonaws.com';

	/**
	 * XML namespace of the CloudFront API.
	 *
	 * @var string
	 */
	const API_NAMESPACE = 'http://cloudfront.amazonaws.com/doc/2020-05-31/';

	/**
	 * Maximum number of paths sent in a single invalidation batch.
	 *
	 * @var int
	 */
	const MAX_PATHS = 100;

	/**
	 * Singleton instance of self.
	 *
	 * @var ICC_GG_WordPress_Super_Cache_CloudFront_Cache|null
	 */
	private static $instance;

	/**
	 * Resolved settings, or null when they still need to be read.
	 *
	 * @var array|null
	 */
	private $settings = null;

	/**
	 * Create (if needed) and return a singleton of self.
	 *
	 * @return ICC_GG_WordPress_Super_Cache_CloudFront_Cache
	 */
	public static function instance()
	{
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct()
	{
		// The page cache registry registers the shared purge hooks.
		add_action( 'send_headers', [ $this, 'send_cache_headers' ] );
	}

	/**
	 * Returns the default settings.
	 *
	 * @return array
	 */
	public function defaults()
	{
		return [
			'enabled' => false,
			'distribution_id' => '',
			'access_key_id' => '',
			'secret_access_key' => '',
			'session_token' => '',
			'paths' => 'wildcard',
			'throttle' => 30,
			'timeout' => 5,
			'max_age' => 600,
			'send_cache_headers' => true,
			'auto_purge' => true,
		];
	}

	/**
	 * Returns the stored settings.
	 *
	 * @return array
	 */
	public function get_settings()
	{
		if ( ! isset( $this->settings ) ) {
			$stored = get_option( self::OPTION_KEY, [] );
			$stored = is_array( $stored ) ? $stored : [];

			$this->settings = wp_parse_args( $stored, $this->defaults() );
		}

		return $this->settings;
	}

	/**
	 * Reads a single setting.
	 *
	 * @param string $key Setting name.
	 * @return mixed
	 */
	public function get_setting( $key )
	{
		$settings = $this->get_settings();

		return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
	}

	/**
	 * Forgets the cached settings, e.g. after they were updated.
	 *
	 * @return void
	 */
	public function flush_settings_cache()
	{
		$this->settings = null;
	}

	/**
	 * Whether CloudFront is the active page cache backend.
	 *
	 * @return bool
	 */
	public function is_enabled()
	{
		if ( defined( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_ENABLED' ) ) {
			return (bool) ICC_GG_SUPER_CACHE_CLOUDFRONT_ENABLED;
		}

		return ICC_GG_WordPress_Super_Cache_Page_Cache::instance()->is_active(
			ICC_GG_WordPress_Super_Cache_Page_Cache::CLOUDFRONT
		);
	}

	/**
	 * Whether invalidations should be created automatically when content changes.
	 *
	 * @return bool
	 */
	public function auto_purge_enabled()
	{
		if ( defined( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_AUTO_PURGE' ) ) {
			return (bool) ICC_GG_SUPER_CACHE_CLOUDFRONT_AUTO_PURGE;
		}

		return (bool) $this->get_setting( 'auto_purge' );
	}

	/**
	 * Whether a setting is overridden by a constant in `wp-config.php`.
	 *
	 * @param string $key Setting name.
	 * @return bool
	 */
	public function is_overridden( $key )
	{
		switch ( $key ) {
			case 'enabled':
				return defined( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_ENABLED' );

			case 'auto_purge':
				return defined( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_AUTO_PURGE' );

			case 'distribution_id':
				return defined( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_DISTRIBUTION_ID' );

			case 'access_key_id':
				return defined( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_ACCESS_KEY_ID' );

			case 'secret_access_key':
				return defined( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_SECRET_ACCESS_KEY' );

			case 'session_token':
				return defined( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_SESSION_TOKEN' );
		}

		return false;
	}

	/**
	 * Sanitizes the submitted settings.
	 *
	 * An empty secret field keeps the stored secret: the field is always empty
	 * in the form because the value is never printed back to the browser.
	 *
	 * @param array $input Raw, unslashed settings.
	 * @return array
	 */
	public function sanitize_settings( $input )
	{
		$input = is_array( $input ) ? $input : [];

		$distribution = isset( $input['distribution_id'] ) ? strtoupper( sanitize_text_field( (string) $input['distribution_id'] ) ) : '';
		$distribution = preg_replace( '/[^A-Z0-9]/', '', (string) $distribution );

		$secret = isset( $input['secret_access_key'] ) ? trim( sanitize_text_field( (string) $input['secret_access_key'] ) ) : '';

		if ( '' === $secret ) {
			$secret = (string) $this->get_setting( 'secret_access_key' );
		}

		return [
			'enabled' => ! empty( $input['enabled'] ),
			'distribution_id' => $distribution,
			'access_key_id' => isset( $input['access_key_id'] ) ? trim( sanitize_text_field( (string) $input['access_key_id'] ) ) : '',
			'secret_access_key' => $secret,
			'session_token' => isset( $input['session_token'] ) ? trim( sanitize_text_field( (string) $input['session_token'] ) ) : '',
			'paths' => ( isset( $input['paths'] ) && 'url' === $input['paths'] ) ? 'url' : 'wildcard',
			'throttle' => min( 600, max( 0, isset( $input['throttle'] ) ? (int) $input['throttle'] : 30 ) ),
			'timeout' => min( 30, max( 1, isset( $input['timeout'] ) ? (int) $input['timeout'] : 5 ) ),
			'max_age' => min( 604800, max( 0, isset( $input['max_age'] ) ? (int) $input['max_age'] : 600 ) ),
			'send_cache_headers' => ! empty( $input['send_cache_headers'] ),
			'auto_purge' => ! empty( $input['auto_purge'] ),
		];
	}

	/**
	 * Returns the distribution id, honouring the constant override.
	 *
	 * @return string
	 */
	public function distribution_id()
	{
		if ( defined( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_DISTRIBUTION_ID' ) ) {
			return trim( (string) ICC_GG_SUPER_CACHE_CLOUDFRONT_DISTRIBUTION_ID );
		}

		return trim( (string) $this->get_setting( 'distribution_id' ) );
	}

	/**
	 * Returns the signed AWS credentials.
	 *
	 * @return array{access_key_id:string,secret_access_key:string,session_token:string,region:string}
	 */
	public function credentials()
	{
		$signer = 'ICC_GG_WordPress_Super_Cache_CloudFront_Signer';
		$defaults = $signer::default_scope();

		$access_key_id = defined( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_ACCESS_KEY_ID' )
			? (string) ICC_GG_SUPER_CACHE_CLOUDFRONT_ACCESS_KEY_ID
			: (string) $this->get_setting( 'access_key_id' );

		$secret = defined( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_SECRET_ACCESS_KEY' )
			? (string) ICC_GG_SUPER_CACHE_CLOUDFRONT_SECRET_ACCESS_KEY
			: (string) $this->get_setting( 'secret_access_key' );

		$token = defined( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_SESSION_TOKEN' )
			? (string) ICC_GG_SUPER_CACHE_CLOUDFRONT_SESSION_TOKEN
			: (string) $this->get_setting( 'session_token' );

		$region = defined( 'ICC_GG_SUPER_CACHE_CLOUDFRONT_REGION' ) && ICC_GG_SUPER_CACHE_CLOUDFRONT_REGION
			? (string) ICC_GG_SUPER_CACHE_CLOUDFRONT_REGION
			: $defaults['region'];

		return [
			'access_key_id' => trim( $access_key_id ),
			'secret_access_key' => trim( $secret ),
			'session_token' => trim( $token ),
			'region' => $region,
		];
	}

	/**
	 * Whether a distribution and a credential pair are available.
	 *
	 * @return bool
	 */
	public function is_configured()
	{
		$credentials = $this->credentials();

		return '' !== $this->distribution_id()
			&& '' !== $credentials['access_key_id']
			&& '' !== $credentials['secret_access_key'];
	}

	/**
	 * Returns the human readable status of the CloudFront integration.
	 *
	 * @return string
	 */
	public function get_status()
	{
		if ( ! $this->is_enabled() ) {
			return __( 'Disabled', 'icc-gg-wordpress-super-cache' );
		}

		if ( ! $this->is_configured() ) {
			return __( 'Enabled (not configured)', 'icc-gg-wordpress-super-cache' );
		}

		return $this->auto_purge_enabled()
			? __( 'Enabled (auto purge)', 'icc-gg-wordpress-super-cache' )
			: __( 'Enabled (manual purge)', 'icc-gg-wordpress-super-cache' );
	}

	/**
	 * Builds the URL of an API operation.
	 *
	 * @param string $path Operation path, e.g. `distribution/ID/invalidation`.
	 * @return string
	 */
	public function api_url( $path )
	{
		return self::API_HOST . '/' . self::API_VERSION . '/' . ltrim( (string) $path, '/' );
	}

	/**
	 * Sends a signed request to the CloudFront API.
	 *
	 * @param string $method HTTP method.
	 * @param string $path   Operation path.
	 * @param string $body   Request body.
	 * @return array{code:int,body:string}|WP_Error
	 */
	protected function api_request( $method, $path, $body = '' )
	{
		$url = $this->api_url( $path );
		$headers = [ 'Content-Type' => 'text/xml; charset=UTF-8' ];

		$signed = ICC_GG_WordPress_Super_Cache_CloudFront_Signer::sign(
			$method,
			$url,
			(string) $body,
			$headers,
			$this->credentials()
		);

		/**
		 * Filters whether SSL certificates are verified when calling CloudFront.
		 *
		 * @param bool $verify Whether to verify certificates.
		 */
		$sslverify = (bool) apply_filters( 'icc_gg_wordpress_super_cache_cloudfront_sslverify', true );

		$request = [
			'method' => strtoupper( (string) $method ),
			'timeout' => max( 1, (int) $this->get_setting( 'timeout' ) ),
			'headers' => array_merge( $headers, $signed ),
			'sslverify' => $sslverify,
		];

		if ( '' !== (string) $body ) {
			$request['body'] = (string) $body;
		}

		$response = wp_remote_request( $url, $request );

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'cloudfront_unreachable',
				sprintf(
					// translators: %s = The reason the request failed.
					__( 'CloudFront could not be reached: %s', 'icc-gg-wordpress-super-cache' ),
					$response->get_error_message()
				)
			);
		}

		return [
			'code' => (int) wp_remote_retrieve_response_code( $response ),
			'body' => (string) wp_remote_retrieve_body( $response ),
		];
	}

	/**
	 * Extracts the error code and message of an API error response.
	 *
	 * @param string $body Response body.
	 * @return string
	 */
	protected function parse_error( $body )
	{
		$body = (string) $body;
		$code = '';
		$message = '';

		$xml = $this->load_xml( $body );

		if ( $xml instanceof SimpleXMLElement ) {
			$nodes = $xml->children( self::API_NAMESPACE );

			if ( ! isset( $nodes->Error ) ) {
				$nodes = $xml;
			}

			if ( isset( $nodes->Error->Code ) ) {
				$code = (string) $nodes->Error->Code;
				$message = isset( $nodes->Error->Message ) ? (string) $nodes->Error->Message : '';
			}
		}

		if ( '' === $code && preg_match( '#<Code>([^<]+)</Code>#', $body, $matches ) ) {
			$code = $matches[1];
		}

		if ( '' === $message && preg_match( '#<Message>([^<]*)</Message>#', $body, $matches ) ) {
			$message = $matches[1];
		}

		if ( '' === $message ) {
			$message = __( 'the request was rejected without a message', 'icc-gg-wordpress-super-cache' );
		}

		$hints = [
			'AccessDenied' => __( 'check that the IAM policy allows cloudfront:CreateInvalidation and cloudfront:GetDistribution.', 'icc-gg-wordpress-super-cache' ),
			'InvalidClientTokenId' => __( 'check the access key id.', 'icc-gg-wordpress-super-cache' ),
			'SignatureDoesNotMatch' => __( 'check the secret access key and the server clock.', 'icc-gg-wordpress-super-cache' ),
			'NoSuchDistribution' => __( 'check the distribution id.', 'icc-gg-wordpress-super-cache' ),
			'TooManyInvalidationsInProgress' => __( 'CloudFront is already running too many invalidations; try again in a few minutes.', 'icc-gg-wordpress-super-cache' ),
			'BatchTooLarge' => __( 'the request contains too many paths.', 'icc-gg-wordpress-super-cache' ),
		];

		if ( isset( $hints[ $code ] ) ) {
			return $code . ': ' . $message . ' (' . $hints[ $code ] . ')';
		}

		return '' === $code ? $message : $code . ': ' . $message;
	}

	/**
	 * Parses an XML document without network access or entity expansion.
	 *
	 * @param string $body XML document.
	 * @return SimpleXMLElement|false
	 */
	protected function load_xml( $body )
	{
		$body = (string) $body;

		if ( '' === $body || ! function_exists( 'simplexml_load_string' ) ) {
			return false;
		}

		$use_errors = libxml_use_internal_errors( true );
		$xml = simplexml_load_string( $body, 'SimpleXMLElement', LIBXML_NONET );

		libxml_clear_errors();
		libxml_use_internal_errors( $use_errors );

		return $xml;
	}

	/**
	 * Reads the id and the status of an invalidation response or summary.
	 *
	 * @param string $body Response body.
	 * @return array{id:string,status:string}
	 */
	protected function parse_invalidation( $body )
	{
		$body = (string) $body;
		$result = [
			'id' => '',
			'status' => '',
		];

		$xml = $this->load_xml( $body );

		if ( $xml instanceof SimpleXMLElement ) {
			$nodes = $xml->children( self::API_NAMESPACE );

			if ( ! isset( $nodes->Id ) ) {
				$nodes = $xml;
			}

			$result['id'] = isset( $nodes->Id ) ? trim( (string) $nodes->Id ) : '';
			$result['status'] = isset( $nodes->Status ) ? trim( (string) $nodes->Status ) : '';
		}

		if ( '' === $result['id'] && preg_match( '#<Id>([^<]+)</Id>#', $body, $matches ) ) {
			$result['id'] = trim( $matches[1] );
		}

		if ( '' === $result['status'] && preg_match( '#<Status>([^<]+)</Status>#', $body, $matches ) ) {
			$result['status'] = trim( $matches[1] );
		}

		return $result;
	}

	/**
	 * Reads the interesting fields of a distribution.
	 *
	 * @param string $body Response body.
	 * @return array{id:string,status:string,domain:string,enabled:string,comment:string}
	 */
	protected function parse_distribution( $body )
	{
		$body = (string) $body;
		$result = [
			'id' => $this->distribution_id(),
			'status' => '',
			'domain' => '',
			'enabled' => '',
			'comment' => '',
		];

		$xml = $this->load_xml( $body );

		if ( $xml instanceof SimpleXMLElement ) {
			$nodes = $xml->children( self::API_NAMESPACE );

			if ( ! isset( $nodes->Status ) ) {
				$nodes = $xml;
			}

			$result['id'] = isset( $nodes->Id ) ? trim( (string) $nodes->Id ) : $result['id'];
			$result['status'] = isset( $nodes->Status ) ? trim( (string) $nodes->Status ) : '';
			$result['domain'] = isset( $nodes->DomainName ) ? trim( (string) $nodes->DomainName ) : '';
			$result['enabled'] = isset( $nodes->DistributionConfig->Enabled ) ? trim( (string) $nodes->DistributionConfig->Enabled ) : '';

			if ( isset( $nodes->DistributionConfig->Comment ) ) {
				$result['comment'] = trim( (string) $nodes->DistributionConfig->Comment );
			}
		}

		if ( '' === $result['domain'] && preg_match( '#<DomainName>([^<]+)</DomainName>#', $body, $matches ) ) {
			$result['domain'] = trim( $matches[1] );
		}

		if ( '' === $result['status'] && preg_match( '#<Status>([^<]+)</Status>#', $body, $matches ) ) {
			$result['status'] = trim( $matches[1] );
		}

		return $result;
	}

	/**
	 * Builds the XML body of an invalidation batch.
	 *
	 * @param string[] $paths Paths to invalidate.
	 * @return string
	 */
	protected function batch_xml( array $paths )
	{
		$items = '';

		foreach ( $paths as $path ) {
			$items .= '<Path>' . htmlspecialchars( (string) $path, ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '</Path>';
		}

		$reference = 'icc-gg-' . substr( md5( home_url( '/' ) . '|' . microtime( true ) . '|' . wp_rand() ), 0, 24 );

		return '<?xml version="1.0" encoding="UTF-8"?>'
			. '<InvalidationBatch xmlns="' . self::API_NAMESPACE . '">'
			. '<Paths><Quantity>' . count( $paths ) . '</Quantity><Items>' . $items . '</Items></Paths>'
			. '<CallerReference>' . htmlspecialchars( $reference, ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '</CallerReference>'
			. '</InvalidationBatch>';
	}

	/**
	 * Returns the paths the next invalidation should contain.
	 *
	 * @param string $url Optional URL that triggered the purge.
	 * @return string[]
	 */
	public function invalidation_paths( $url = '' )
	{
		$paths = 'url' === $this->get_setting( 'paths' ) ? $this->url_paths( $url ) : [ '/*' ];

		/**
		 * Filters the paths of the next CloudFront invalidation.
		 *
		 * A wildcard path such as `/*` counts as one path against the CloudFront
		 * allowance, while every distinct URL counts as one.
		 *
		 * @param string[] $paths Paths to invalidate.
		 * @param string   $url   URL that triggered the purge, if any.
		 */
		$paths = apply_filters( 'icc_gg_wordpress_super_cache_cloudfront_invalidation_paths', $paths, $url );

		$clean = [];

		foreach ( (array) $paths as $path ) {
			$path = $this->normalise_path( $path );

			if ( '' !== $path ) {
				$clean[ $path ] = $path;
			}
		}

		return array_slice( array_values( $clean ), 0, self::MAX_PATHS );
	}

	/**
	 * Returns the paths of a URL, with and without the trailing slash.
	 *
	 * @param string $url URL to purge.
	 * @return string[]
	 */
	public function url_paths( $url = '' )
	{
		$target = '' === (string) $url ? home_url( '/' ) : (string) $url;
		$parts = wp_parse_url( $target );

		if ( ! is_array( $parts ) ) {
			return [];
		}

		$path = isset( $parts['path'] ) && '' !== $parts['path'] ? $parts['path'] : '/';
		$paths = [ $path ];

		// `/about` and `/about/` are two different objects in CloudFront.
		if ( '/' !== $path ) {
			$paths[] = '/' === substr( $path, -1 ) ? rtrim( $path, '/' ) : $path . '/';
		}

		return $paths;
	}

	/**
	 * Normalises one invalidation path.
	 *
	 * Accepts a bare path, a full URL or the plugin wildcard, always returning
	 * a path that starts with a slash.
	 *
	 * @param string $path Path or URL.
	 * @return string
	 */
	public function normalise_path( $path )
	{
		$path = trim( (string) $path );

		if ( '' === $path ) {
			return '';
		}

		if ( false !== strpos( $path, '://' ) ) {
			$parts = wp_parse_url( $path );
			$path = is_array( $parts ) && isset( $parts['path'] ) ? $parts['path'] : '';
		}

		$path = '/' . ltrim( $path, '/' );

		return '/' === $path ? '/' : $path;
	}

	/**
	 * Seconds left before the next automatic invalidation is allowed.
	 *
	 * @return int
	 */
	public function throttle_remaining()
	{
		$throttle = (int) $this->get_setting( 'throttle' );

		if ( $throttle < 1 ) {
			return 0;
		}

		$last = (int) get_transient( self::THROTTLE_TRANSIENT );

		if ( $last < 1 ) {
			return 0;
		}

		$elapsed = time() - $last;

		return $elapsed < $throttle ? $throttle - $elapsed : 0;
	}

	/**
	 * Returns the last invalidation that was created.
	 *
	 * @return array{id:string,status:string,paths:string[],time:int}
	 */
	public function last_invalidation()
	{
		$stored = get_option( self::LAST_INVALIDATION_OPTION, [] );
		$stored = is_array( $stored ) ? $stored : [];

		return wp_parse_args(
			$stored,
			[
				'id' => '',
				'status' => '',
				'paths' => [],
				'time' => 0,
			]
		);
	}

	/**
	 * Creates an invalidation for the given paths.
	 *
	 * A throttled call is not an error: it returns a result with `throttled`
	 * set, so a bulk edit does not queue one invalidation per post.
	 *
	 * @param string[] $paths Paths to invalidate.
	 * @param bool     $force Whether to ignore the throttle.
	 * @return array{id:string,status:string,paths:string[],throttled:bool,message:string}|WP_Error
	 */
	public function invalidate( $paths, $force = false )
	{
		if ( ! $this->is_configured() ) {
			return new WP_Error(
				'cloudfront_not_configured',
				__( 'The CloudFront distribution id and the AWS credentials are not configured.', 'icc-gg-wordpress-super-cache' )
			);
		}

		$clean = [];

		foreach ( (array) $paths as $path ) {
			$path = $this->normalise_path( $path );

			if ( '' !== $path ) {
				$clean[ $path ] = $path;
			}
		}

		$paths = array_slice( array_values( $clean ), 0, self::MAX_PATHS );

		if ( ! $paths ) {
			return new WP_Error(
				'cloudfront_no_paths',
				__( 'No CloudFront invalidation path was given.', 'icc-gg-wordpress-super-cache' )
			);
		}

		$remaining = $this->throttle_remaining();

		if ( ! $force && $remaining > 0 ) {
			return [
				'id' => '',
				'status' => '',
				'paths' => $paths,
				'throttled' => true,
				'message' => sprintf(
					// translators: %d = Number of seconds left before the next invalidation.
					__( 'Skipped: the previous invalidation was created less than %d seconds ago.', 'icc-gg-wordpress-super-cache' ),
					$remaining
				),
			];
		}

		$response = $this->api_request(
			'POST',
			'distribution/' . rawurlencode( $this->distribution_id() ) . '/invalidation',
			$this->batch_xml( $paths )
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( 201 !== $response['code'] ) {
			return new WP_Error(
				'cloudfront_status',
				sprintf(
					// translators: 1: HTTP status code, 2: Error returned by CloudFront.
					__( 'CloudFront answered with HTTP %1$d: %2$s', 'icc-gg-wordpress-super-cache' ),
					$response['code'],
					$this->parse_error( $response['body'] )
				)
			);
		}

		$invalidation = $this->parse_invalidation( $response['body'] );

		$record = [
			'id' => $invalidation['id'],
			'status' => $invalidation['status'],
			'paths' => $paths,
			'time' => time(),
		];

		update_option( self::LAST_INVALIDATION_OPTION, $record, false );
		set_transient( self::THROTTLE_TRANSIENT, time(), HOUR_IN_SECONDS );

		return [
			'id' => $record['id'],
			'status' => $record['status'],
			'paths' => $paths,
			'throttled' => false,
			'message' => '' === $record['id']
				? __( 'CloudFront accepted the invalidation request.', 'icc-gg-wordpress-super-cache' )
				: sprintf(
					// translators: 1: Invalidation id, 2: Invalidation status.
					__( 'CloudFront created invalidation %1$s with status %2$s.', 'icc-gg-wordpress-super-cache' ),
					$record['id'],
					'' === $record['status'] ? __( 'InProgress', 'icc-gg-wordpress-super-cache' ) : $record['status']
				),
		];
	}

	/**
	 * Purges the distribution, either everything or one URL.
	 *
	 * @param string $url   Optional URL; ignored when the wildcard mode is on.
	 * @param bool   $force Whether to ignore the throttle.
	 * @return true|WP_Error
	 */
	public function purge( $url = '', $force = false )
	{
		if ( ! $this->is_enabled() ) {
			return new WP_Error(
				'disabled',
				__( 'The CloudFront cache is disabled.', 'icc-gg-wordpress-super-cache' )
			);
		}

		if ( ! $this->is_configured() ) {
			return new WP_Error(
				'cloudfront_not_configured',
				__( 'The CloudFront distribution id and the AWS credentials are not configured.', 'icc-gg-wordpress-super-cache' )
			);
		}

		$paths = $this->invalidation_paths( $url );
		$result = $this->invalidate( $paths, (bool) $force );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		/**
		 * Fires after a CloudFront invalidation was accepted.
		 *
		 * @param string[] $paths  Invalidated paths.
		 * @param string   $id     Invalidation id, empty when throttled.
		 * @param array    $result Full invalidation result.
		 */
		do_action( 'icc_gg_wordpress_super_cache_cloudfront_purged', $paths, $result['id'], $result );

		return true;
	}

	/**
	 * Reads the distribution and its latest invalidation.
	 *
	 * Both calls are read-only and free, so the Test Connection button never
	 * spends an invalidation just to check the credentials.
	 *
	 * @return array{configured:bool,ok:bool,distribution:array,invalidations:array,message:string}
	 */
	public function probe()
	{
		$probe = [
			'configured' => $this->is_configured(),
			'ok' => false,
			'distribution' => [],
			'invalidations' => [],
			'message' => '',
		];

		if ( ! $probe['configured'] ) {
			$probe['message'] = __( 'Save the distribution id and the AWS credentials first.', 'icc-gg-wordpress-super-cache' );

			return $probe;
		}

		$path = 'distribution/' . rawurlencode( $this->distribution_id() );
		$response = $this->api_request( 'GET', $path );

		if ( is_wp_error( $response ) ) {
			$probe['message'] = $response->get_error_message();

			return $probe;
		}

		if ( 200 !== $response['code'] ) {
			$probe['message'] = sprintf(
				// translators: 1: HTTP status code, 2: Error returned by CloudFront.
				__( 'CloudFront answered with HTTP %1$d: %2$s', 'icc-gg-wordpress-super-cache' ),
				$response['code'],
				$this->parse_error( $response['body'] )
			);

			return $probe;
		}

		$probe['ok'] = true;
		$probe['distribution'] = $this->parse_distribution( $response['body'] );

		$list = $this->api_request( 'GET', $path . '/invalidations?MaxItems=1' );

		if ( is_wp_error( $list ) ) {
			$probe['message'] = $list->get_error_message();

			return $probe;
		}

		if ( 200 === $list['code'] ) {
			$probe['invalidations'] = $this->parse_invalidation( $list['body'] );
		}

		$status = isset( $probe['distribution']['status'] ) ? $probe['distribution']['status'] : '';

		$probe['message'] = ( '' !== $status && 'Deployed' !== $status )
			? sprintf(
				// translators: %s = Distribution status reported by CloudFront.
				__( 'The distribution was read, but its status is %s. Wait until it is Deployed.', 'icc-gg-wordpress-super-cache' ),
				$status
			)
			: __( 'The distribution was read and the credentials can list its invalidations.', 'icc-gg-wordpress-super-cache' );

		if ( 200 !== $list['code'] ) {
			$probe['message'] = sprintf(
				// translators: 1: HTTP status code, 2: Error returned by CloudFront.
				__( 'The distribution was read, but listing its invalidations failed with HTTP %1$d: %2$s', 'icc-gg-wordpress-super-cache' ),
				$list['code'],
				$this->parse_error( $list['body'] )
			);
		}

		return $probe;
	}

	/**
	 * Tests the credentials and creates one real invalidation.
	 *
	 * @return array{ok:bool,probe:array,purge:array,message:string}
	 */
	public function test()
	{
		$probe = $this->probe();

		$invalidation = $probe['configured']
			? $this->invalidate( $this->invalidation_paths(), true )
			: new WP_Error( 'cloudfront_not_configured', $probe['message'] );

		$ok = ! is_wp_error( $invalidation );

		$result = [
			'ok' => $probe['ok'] && $ok,
			'probe' => $probe,
			'purge' => [
				'ok' => $ok,
				'id' => $ok ? (string) $invalidation['id'] : '',
				'status' => $ok ? (string) $invalidation['status'] : '',
				'message' => $ok ? $invalidation['message'] : $invalidation->get_error_message(),
			],
		];

		if ( $probe['ok'] && $ok ) {
			$result['message'] = __( 'The credentials work and CloudFront accepted the invalidation. It is applied in a few seconds.', 'icc-gg-wordpress-super-cache' );
		} elseif ( $ok ) {
			$result['message'] = __( 'Invalidations are accepted, but the distribution could not be read. Check cloudfront:GetDistribution and cloudfront:ListInvalidations.', 'icc-gg-wordpress-super-cache' );
		} elseif ( $probe['ok'] ) {
			$result['message'] = __( 'The distribution was read, but the invalidation was rejected. Check the cloudfront:CreateInvalidation permission.', 'icc-gg-wordpress-super-cache' );
		} else {
			$result['message'] = $probe['message'];
		}

		return $result;
	}

	/**
	 * Tells CloudFront which responses it may store.
	 *
	 * CloudFront only caches a response when the origin allows it, so the plugin
	 * has to send the header: dynamic WordPress pages carry no `Cache-Control` at
	 * all. Personal requests get `no-store` instead, because a distribution whose
	 * cache policy ignores cookies would happily store them otherwise.
	 *
	 * @return void
	 */
	public function send_cache_headers()
	{
		if ( headers_sent() || ! $this->is_enabled() ) {
			return;
		}

		if ( ! (bool) $this->get_setting( 'send_cache_headers' ) ) {
			return;
		}

		if ( ! $this->is_cacheable_request() ) {
			header( 'Cache-Control: no-store, private, max-age=0' );

			return;
		}

		/** This filter is documented in includes/class-cloudfront-cache.php */
		$max_age = (int) apply_filters(
			'icc_gg_wordpress_super_cache_cloudfront_max_age',
			(int) $this->get_setting( 'max_age' )
		);

		if ( $max_age < 1 ) {
			return;
		}

		header( 'Cache-Control: public, max-age=' . $max_age . ', s-maxage=' . $max_age );
		header( 'Expires: ' . gmdate( 'D, d M Y H:i:s', time() + $max_age ) . ' GMT' );
	}

	/**
	 * Whether the current request may be cached at the edge.
	 *
	 * @return bool
	 */
	public function is_cacheable_request()
	{
		$method = isset( $_SERVER['REQUEST_METHOD'] )
			? strtoupper( sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) )
			: 'GET';

		if ( ! in_array( $method, [ 'GET', 'HEAD' ], true ) ) {
			return false;
		}

		if ( is_admin() || is_user_logged_in() || is_404() || is_search() || is_feed() || is_trackback() || is_robots() ) {
			return false;
		}

		if ( function_exists( 'is_preview' ) && is_preview() ) {
			return false;
		}

		if ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) {
			return false;
		}

		if ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) {
			return false;
		}

		$cookies = isset( $_COOKIE ) && is_array( $_COOKIE ) ? array_keys( $_COOKIE ) : [];

		foreach ( $cookies as $name ) {
			foreach ( $this->blocking_cookies() as $needle ) {
				if ( false !== stripos( (string) $name, (string) $needle ) ) {
					return false;
				}
			}
		}

		return ! $this->is_excluded_target( $this->request_target() );
	}

	/**
	 * Cookies that always prevent a response from being cached.
	 *
	 * @return string[]
	 */
	protected function blocking_cookies()
	{
		if ( function_exists( 'icc_gg_page_cache_blocking_cookies' ) ) {
			return icc_gg_page_cache_blocking_cookies();
		}

		return [
			'comment_author',
			'wordpress_logged_in',
			'wordpress_sec',
			'wp-postpass',
			'wp_woocommerce_session',
			'woocommerce_items_in_cart',
			'woocommerce_cart_hash',
			'edd_items_in_cart',
			'PHPSESSID',
			'comment_author_email',
		];
	}

	/**
	 * Returns the path and query string of the current request.
	 *
	 * @return string
	 */
	protected function request_target()
	{
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '/';
		$path = wp_parse_url( $uri, PHP_URL_PATH );
		$query = wp_parse_url( $uri, PHP_URL_QUERY );

		$target = is_string( $path ) && '' !== $path ? $path : '/';

		return is_string( $query ) && '' !== $query ? $target . '?' . $query : $target;
	}

	/**
	 * Whether a path is excluded by the Page Cache settings.
	 *
	 * The patterns support `*` wildcards and a `regex:` prefix, exactly like the
	 * exclusions of the PHP page cache.
	 *
	 * @param string $target Path and query string.
	 * @return bool
	 */
	public function is_excluded_target( $target )
	{
		$target = (string) $target;

		if ( '' === $target ) {
			return false;
		}

		if ( preg_match( '#^/(wp-admin|wp-login\.php|wp-json|wp-cron\.php|xmlrpc\.php|wp-comments-post\.php|wp-signup\.php|wp-activate\.php|wp-trackback\.php|feed|comments/feed)(/|$|\?)#i', $target ) ) {
			return true;
		}

		$settings = ICC_GG_WordPress_Super_Cache_Local_Cache::instance()->get_setting( 'exclude_urls' );
		$lines = preg_split( '/[\r\n]+/', (string) $settings );

		foreach ( (array) $lines as $line ) {
			$line = trim( (string) $line );

			if ( '' === $line ) {
				continue;
			}

			if ( 0 === strpos( $line, 'regex:' ) ) {
				$regex = trim( substr( $line, 6 ) );

				if ( '' !== $regex && 1 === @preg_match( $regex, $target ) ) {
					return true;
				}

				continue;
			}

			if ( preg_match( '#^' . str_replace( '\*', '.*', preg_quote( $line, '#' ) ) . '#i', $target ) ) {
				return true;
			}
		}

		return false;
	}
}
