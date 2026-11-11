<?php
/**
 * External media validation (facts only).
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Validation;

use MediaFileFixer\Core\Settings;
use MediaFileFixer\Database\Entities\MediaResource;

defined( 'ABSPATH' ) || exit;

/**
 * Checks externally hosted media with SafeHttpClient when external checks are enabled, and detects
 * references to a previous domain of this site (local evidence only, no request needed).
 *
 * This is the only caller of SafeHttpClient, so it is where consent is enforced. A request needs both
 * the scan's snapshot and the setting as it stands now: a scan started without consent stays without
 * it, and turning the setting off stops a scan that was started with it, from the next batch on.
 *
 * Old-domain evidence: the external URL's path is under this site's uploads URL path and that
 * uploads-relative file belongs to a local attachment or exists locally — or the host is listed with
 * `media_file_fixer_previous_domains`. CDNs that serve this site's uploads should be declared as local
 * hosts (`media_file_fixer_local_hosts`) so they are not reported.
 */
class ExternalValidator {

	/**
	 * HTTP client.
	 *
	 * @var SafeHttpClient
	 */
	private $client;

	/**
	 * Path mapper.
	 *
	 * @var LocalPaths
	 */
	private $paths;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param SafeHttpClient $client   HTTP client.
	 * @param LocalPaths     $paths    Path mapper.
	 * @param Settings       $settings Settings.
	 */
	public function __construct( SafeHttpClient $client, LocalPaths $paths, Settings $settings ) {
		$this->client   = $client;
		$this->paths    = $paths;
		$this->settings = $settings;
	}

	/**
	 * Validates an external resource.
	 *
	 * @param MediaResource     $media   Resource.
	 * @param ValidationBatch   $batch      Prefetched data.
	 * @param ValidationOptions $options    Options.
	 * @param float             $time_limit Seconds allowed for the HTTP check.
	 * @return ValidationResult
	 */
	public function validate( MediaResource $media, ValidationBatch $batch, ValidationOptions $options, float $time_limit ): ValidationResult {
		$url   = (string) $media->url;
		$facts = array();
		$old   = $this->old_domain( $url, $batch );

		if ( null !== $old ) {
			$facts['old_domain'] = $old;
		}

		if ( ! $options->external || ! $this->settings->get( Settings::EXTERNAL_CHECKS ) ) {
			return ValidationResult::unchecked( ValidationResult::KIND_EXTERNAL, 'external_checks_disabled', $facts );
		}

		$check         = $this->client->check( $url, $time_limit );
		$facts['http'] = $check->to_array();

		if ( HttpCheck::BLOCKED === $check->outcome ) {
			return ValidationResult::unchecked( ValidationResult::KIND_EXTERNAL, $check->code, $facts );
		}

		if ( HttpCheck::ERROR === $check->outcome && 'deadline' === $check->code ) {
			return ValidationResult::unchecked( ValidationResult::KIND_EXTERNAL, 'deadline', $facts );
		}

		return ValidationResult::checked( ValidationResult::KIND_EXTERNAL, $facts, $check->status );
	}

	/**
	 * Uploads-relative path of an external URL under an uploads-like path, or null.
	 *
	 * @param string $url External URL.
	 * @return string|null
	 */
	public function uploads_relative( string $url ): ?string {
		$prefix = $this->paths->uploads_url_path();
		$path   = wp_parse_url( $url, PHP_URL_PATH );

		if ( null === $prefix || ! is_string( $path ) ) {
			return null;
		}

		$decoded = rawurldecode( $path );

		if ( 0 !== strpos( $decoded, $prefix . '/' ) ) {
			return null;
		}

		$relative = ltrim( substr( $decoded, strlen( $prefix ) ), '/' );

		return '' === $relative || false !== strpos( '/' . $relative . '/', '/../' ) ? null : $relative;
	}

	/**
	 * Old-domain evidence.
	 *
	 * @param string          $url   External URL.
	 * @param ValidationBatch $batch Prefetched data.
	 * @return array<string, mixed>|null
	 */
	private function old_domain( string $url, ValidationBatch $batch ): ?array {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

		/**
		 * Filters host names that are previous domains of this site (e.g. an old staging or pre-migration
		 * domain). References to them are reported as old domain references whatever their path.
		 *
		 * @since 0.3.0
		 *
		 * @param string[] $hosts Host names.
		 */
		$previous = array_map( 'strtolower', array_map( 'strval', (array) apply_filters( 'media_file_fixer_previous_domains', array() ) ) );
		$relative = $this->uploads_relative( $url );

		if ( in_array( $host, $previous, true ) ) {
			return array(
				'host'       => $host,
				'matched_by' => 'previous_domain',
			);
		}

		if ( null === $relative ) {
			return null;
		}

		$owner = $batch->old_domain_owners[ $relative ] ?? null;
		$file  = $this->paths->uploads_file( $relative );
		$local = null !== $file && $this->paths->is_safe_file( $file );

		if ( null === $owner && ! $local ) {
			return null;
		}

		return array(
			'host'              => $host,
			'matched_by'        => 'local_uploads_file',
			'relative_path'     => $relative,
			'attachment_id'     => null === $owner ? null : $owner['attachment_id'],
			'local_file_exists' => $local,
		);
	}
}
