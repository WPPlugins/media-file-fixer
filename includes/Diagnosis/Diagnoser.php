<?php
/**
 * Deterministic diagnosis of validation facts.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Diagnosis;

use MediaFileFixer\Database\Entities\MediaResource;
use MediaFileFixer\Media\MediaTypes;
use MediaFileFixer\Media\ResourceHealth;
use MediaFileFixer\Validation\HttpCheck;
use MediaFileFixer\Validation\ValidationResult;

defined( 'ABSPATH' ) || exit;

/**
 * Classifies validation facts into a health status and issues. Pure logic: no database, filesystem or
 * network access, so every rule is unit-tested.
 *
 * Health: `broken` when there is deterministic evidence the media cannot load; `at_risk` when it loads but is
 * fragile (third-party host, old domain, missing sizes); `unverified` when it was checked but the result could
 * not confirm either way; `healthy` when it loads from this site (notice-level issues allowed); `unchecked`
 * when it was not checked. Issue types are only assigned when the facts prove them (CLAUDE.md Phase 4 / 4.1).
 */
class Diagnoser {

	/**
	 * Diagnoses one resource.
	 *
	 * @param MediaResource    $media      Resource.
	 * @param ValidationResult $result     Validation facts.
	 * @param string[]         $sources    Sources of the resource's active usage references (post_content, featured_image…).
	 * @param bool             $thumbnails Whether generated-size checks ran.
	 * @return Diagnosis
	 */
	public function diagnose( MediaResource $media, ValidationResult $result, array $sources, bool $thumbnails ): Diagnosis {
		switch ( $result->kind ) {
			case ValidationResult::KIND_EXTERNAL:
				return $this->external( $media, $result );
			case ValidationResult::KIND_ATTACHMENT:
				return $this->attachment_reference( $result, $sources );
			default:
				return $this->local_file( $media, $result, $thumbnails );
		}
	}

	/**
	 * `attachment:<id>` resources (ID-based references whose attachment had no resolvable file).
	 *
	 * @param ValidationResult $result  Facts.
	 * @param string[]         $sources Usage sources.
	 * @return Diagnosis
	 */
	private function attachment_reference( ValidationResult $result, array $sources ): Diagnosis {
		$evaluated = array( IssueTypes::ATTACHMENT_MISSING, IssueTypes::MISSING_FEATURED_IMAGE, IssueTypes::MISSING_LOCAL_FILE );

		if ( ! $result->is_checked() ) {
			return new Diagnosis( ResourceHealth::UNCHECKED, array(), array() );
		}

		$id = (int) $result->fact( 'attachment_id' );

		if ( ! $result->fact( 'is_attachment' ) ) {
			$cause      = $result->fact( 'attachment_exists' ) ? 'not_an_attachment' : 'attachment_deleted';
			$detections = array();
			$details    = array( 'attachment_id' => $id );

			if ( in_array( 'featured_image', $sources, true ) ) {
				$detections[] = new IssueDetection( IssueTypes::MISSING_FEATURED_IMAGE, null, $cause, $details );
			}

			if ( empty( $detections ) || count( array_diff( $sources, array( 'featured_image' ) ) ) > 0 ) {
				$detections[] = new IssueDetection( IssueTypes::ATTACHMENT_MISSING, null, $cause, $details );
			}

			return new Diagnosis( ResourceHealth::BROKEN, $detections, $evaluated );
		}

		if ( null === $result->fact( 'attached_file' ) ) {
			return new Diagnosis( ResourceHealth::BROKEN, array( new IssueDetection( IssueTypes::MISSING_LOCAL_FILE, null, 'no_attached_file', array( 'attachment_id' => $id ) ) ), $evaluated );
		}

		if ( ! $result->fact( 'file_exists' ) ) {
			return new Diagnosis(
				ResourceHealth::BROKEN,
				array(
					new IssueDetection(
						IssueTypes::MISSING_LOCAL_FILE,
						null,
						'file_missing',
						array(
							'attachment_id' => $id,
							'attached_file' => $result->fact( 'attached_file' ),
						)
					),
				),
				$evaluated
			);
		}

		return new Diagnosis( ResourceHealth::HEALTHY, array(), $evaluated );
	}

	/**
	 * Local file URLs.
	 *
	 * @param MediaResource    $media      Resource.
	 * @param ValidationResult $result     Facts.
	 * @param bool             $thumbnails Whether generated-size checks ran.
	 * @return Diagnosis
	 */
	private function local_file( MediaResource $media, ValidationResult $result, bool $thumbnails ): Diagnosis {
		if ( ! $result->is_checked() ) {
			return new Diagnosis( ResourceHealth::UNCHECKED, array(), array() );
		}

		$is_original = (bool) $result->fact( 'is_original', false );
		$evaluated   = array( IssueTypes::MISSING_LOCAL_FILE, IssueTypes::BROKEN_LOCAL_URL, IssueTypes::BROKEN_DOCUMENT );
		$details     = array_filter(
			array(
				'relative_path' => $result->fact( 'relative_path' ),
				'attachment_id' => $result->fact( 'attachment_id' ),
				'size_name'     => $result->fact( 'size_name' ),
			),
			static function ( $value ): bool {
				return null !== $value;
			}
		);

		// A generated-size URL that content uses is always judged; metadata-wide size checks follow the setting.
		if ( ! $is_original || $thumbnails ) {
			$evaluated[] = IssueTypes::MISSING_THUMBNAIL;
		}

		if ( $thumbnails ) {
			$evaluated[] = IssueTypes::MISSING_GENERATED_SIZE;
		}

		$document = MediaTypes::DOCUMENT === $media->media_type;

		if ( ! $result->fact( 'file_exists' ) ) {
			if ( $document ) {
				return new Diagnosis( ResourceHealth::BROKEN, array( new IssueDetection( IssueTypes::BROKEN_DOCUMENT, null, 'file_missing', $details ) ), $evaluated );
			}

			if ( null === $media->attachment_id || ! $result->fact( 'attachment_exists', false ) ) {
				return new Diagnosis( ResourceHealth::BROKEN, array( new IssueDetection( IssueTypes::BROKEN_LOCAL_URL, null, 'file_missing', $details ) ), $evaluated );
			}

			if ( ! $is_original && $result->fact( 'original_exists', false ) ) {
				$cause = $result->fact( 'size_in_metadata', false ) ? 'size_file_missing' : 'size_not_in_metadata';

				// Content shows a broken image, so the used thumbnail is critical.
				return new Diagnosis( ResourceHealth::BROKEN, array( new IssueDetection( IssueTypes::MISSING_THUMBNAIL, Severity::CRITICAL, $cause, $details ) ), $evaluated );
			}

			return new Diagnosis( ResourceHealth::BROKEN, array( new IssueDetection( IssueTypes::MISSING_LOCAL_FILE, null, 'file_missing', $details ) ), $evaluated );
		}

		if ( $document && 0 === $result->fact( 'file_size' ) ) {
			return new Diagnosis( ResourceHealth::BROKEN, array( new IssueDetection( IssueTypes::BROKEN_DOCUMENT, null, 'empty_file', $details ) ), $evaluated );
		}

		if ( false === $result->fact( 'pdf_signature' ) ) {
			return new Diagnosis( ResourceHealth::BROKEN, array( new IssueDetection( IssueTypes::BROKEN_DOCUMENT, null, 'invalid_pdf', $details ) ), $evaluated );
		}

		$detections = array();

		if ( $thumbnails && $result->fact( 'metadata_missing', false ) ) {
			$detections[] = new IssueDetection( IssueTypes::MISSING_GENERATED_SIZE, null, 'attachment_metadata_missing', $details );
		}

		$missing_files = (array) $result->fact( 'missing_size_files', array() );

		if ( $thumbnails && ! empty( $missing_files ) ) {
			$detections[] = new IssueDetection( IssueTypes::MISSING_THUMBNAIL, null, 'generated_size_files_missing', $details + array( 'sizes' => array_values( $missing_files ) ) );
		}

		$missing_sizes = (array) $result->fact( 'missing_subsizes', array() );

		if ( $thumbnails && ! empty( $missing_sizes ) ) {
			$detections[] = new IssueDetection( IssueTypes::MISSING_GENERATED_SIZE, null, 'registered_sizes_not_generated', $details + array( 'sizes' => array_values( $missing_sizes ) ) );
		}

		return new Diagnosis( self::health_for( $detections ), $this->merge_same_type( $detections ), $evaluated );
	}

	/**
	 * External URLs.
	 *
	 * @param MediaResource    $media  Resource.
	 * @param ValidationResult $result Facts.
	 * @return Diagnosis
	 */
	private function external( MediaResource $media, ValidationResult $result ): Diagnosis {
		$old        = $result->fact( 'old_domain' );
		$detections = array();

		if ( is_array( $old ) ) {
			$detections[] = new IssueDetection( IssueTypes::OLD_DOMAIN_REFERENCE, null, 'previous_domain' === ( $old['matched_by'] ?? '' ) ? 'previous_domain' : 'local_uploads_file', $old );
		}

		if ( ! $result->is_checked() ) {
			// The old-domain check needs no request, so it is evaluated even when HTTP checks are off.
			return new Diagnosis( ResourceHealth::UNCHECKED, $detections, array( IssueTypes::OLD_DOMAIN_REFERENCE ) );
		}

		$evaluated = array( IssueTypes::OLD_DOMAIN_REFERENCE, IssueTypes::DEAD_EXTERNAL_FILE, IssueTypes::AT_RISK_EXTERNAL_FILE, IssueTypes::UNVERIFIED_EXTERNAL_FILE, IssueTypes::BROKEN_DOCUMENT );
		$http      = (array) $result->fact( 'http', array() );
		$status    = isset( $http['status'] ) ? (int) $http['status'] : null;
		$details   = array_filter(
			array(
				'http_status' => $status,
				'method'      => $http['method'] ?? null,
				'fallback'    => $http['fallback'] ?? null,
				'redirects'   => $http['redirects'] ?? null,
				'error'       => '' === ( $http['code'] ?? '' ) ? null : $http['code'],
				'host'        => self::host_of( (string) $media->url ),
			),
			static function ( $value ): bool {
				return null !== $value;
			}
		);

		$outcome = (string) ( $http['outcome'] ?? '' );

		$working = HttpCheck::RESPONSE === $outcome && null !== $status && $status >= 200 && $status < 300;

		if ( $working && ! $this->html_instead_of_media( $media, (string) ( $http['content_type'] ?? '' ) ) ) {
			// Works today, but depends on a host this site does not control.
			if ( empty( $detections ) ) {
				$detections[] = new IssueDetection( IssueTypes::AT_RISK_EXTERNAL_FILE, null, 'third_party_host', $details );
			}

			return new Diagnosis( ResourceHealth::AT_RISK, $detections, $evaluated );
		}

		if ( HttpCheck::RESPONSE === $outcome && in_array( $status, array( 404, 410 ), true ) ) {
			if ( empty( $detections ) ) {
				$type         = MediaTypes::DOCUMENT === $media->media_type ? IssueTypes::BROKEN_DOCUMENT : IssueTypes::DEAD_EXTERNAL_FILE;
				$detections[] = new IssueDetection( $type, null, 'http_' . $status, $details );
			}

			return new Diagnosis( ResourceHealth::BROKEN, $detections, $evaluated );
		}

		// Checked, but inconclusive: access denied, rate limited, server errors, other statuses, a web page instead of
		// the file, timeouts, DNS/TLS/connection failures, redirect loops. Neither healthy nor broken.
		if ( empty( $detections ) ) {
			if ( $working ) {
				$cause = 'unexpected_content_type';
			} elseif ( HttpCheck::RESPONSE === $outcome && null !== $status ) {
				$cause = 'http_' . $status;
			} else {
				$cause = '' === ( $http['code'] ?? '' ) ? 'request_failed' : (string) $http['code'];
			}

			$extra        = $working ? array( 'content_type' => $http['content_type'] ?? '' ) : array();
			$detections[] = new IssueDetection( IssueTypes::UNVERIFIED_EXTERNAL_FILE, null, substr( preg_replace( '/[^a-z0-9_]/', '_', strtolower( $cause ) ), 0, 64 ), $details + $extra );
		}

		return new Diagnosis( ResourceHealth::UNVERIFIED, $detections, $evaluated );
	}

	/**
	 * Lowercase host of an absolute URL (pure string parsing; keeps diagnosis free of WordPress calls).
	 *
	 * @param string $url URL.
	 * @return string|null
	 */
	private static function host_of( string $url ): ?string {
		return preg_match( '#^[a-z][a-z0-9+.\-]*://(?:[^@/?\#]*@)?(\[[^\]]+\]|[^:/?\#]+)#i', $url, $matches ) ? strtolower( $matches[1] ) : null;
	}

	/**
	 * Whether a server answered with an HTML page for a URL that should be a media file.
	 *
	 * @param MediaResource $media        Resource.
	 * @param string        $content_type Response media type.
	 * @return bool
	 */
	private function html_instead_of_media( MediaResource $media, string $content_type ): bool {
		return in_array( $content_type, array( 'text/html', 'application/xhtml+xml' ), true )
			&& in_array( $media->media_type, array( MediaTypes::IMAGE, MediaTypes::VIDEO, MediaTypes::AUDIO, MediaTypes::DOCUMENT ), true );
	}

	/**
	 * Health for a loadable local file with detections.
	 *
	 * Healthy means "validated and nothing was detected": any detection, including a notice such as a
	 * generated size that was never created, makes the file at risk (critical detections make it broken),
	 * so the health buckets stay mutually exclusive with the issue list.
	 *
	 * @param IssueDetection[] $detections Detections.
	 * @return string
	 */
	private static function health_for( array $detections ): string {
		if ( empty( $detections ) ) {
			return ResourceHealth::HEALTHY;
		}

		foreach ( $detections as $detection ) {
			if ( Severity::CRITICAL === $detection->severity ) {
				return ResourceHealth::BROKEN;
			}
		}

		return ResourceHealth::AT_RISK;
	}

	/**
	 * One detection per issue type (issues are unique per resource and type); details are merged.
	 *
	 * @param IssueDetection[] $detections Detections.
	 * @return IssueDetection[]
	 */
	private function merge_same_type( array $detections ): array {
		$merged = array();

		foreach ( $detections as $detection ) {
			if ( ! isset( $merged[ $detection->issue_type ] ) ) {
				$merged[ $detection->issue_type ] = $detection;
				continue;
			}

			$first          = $merged[ $detection->issue_type ];
			$first->details = array_merge( $first->details, array( 'additional_causes' => array_merge( (array) ( $first->details['additional_causes'] ?? array() ), array( $detection->cause_code ) ) ) );
		}

		return array_values( $merged );
	}
}
