<?php
/**
 * Shared normalization and persistence pipeline for discovered references.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Database\Repositories\ReferenceRepository;
use MediaFileFixer\Database\Repositories\ResourceRepository;
use MediaFileFixer\Media\MediaTypes;
use MediaFileFixer\Media\NormalizedUrl;
use MediaFileFixer\Media\ResourceIdentity;
use MediaFileFixer\Media\UrlNormalizer;
use MediaFileFixer\Usage\DiscoverySinkInterface;
use MediaFileFixer\Usage\ReferenceData;

defined( 'ABSPATH' ) || exit;

/**
 * Raw reference → normalizer → resource identity → deduplication → persistence.
 *
 * Buffers one provider batch, resolves attachments with batched queries, upserts each unique
 * resource once, then upserts every reference. Idempotent: re-processing a batch after a crash
 * produces no duplicates. No validation: nothing here decides whether media is broken.
 */
class DiscoveryPipeline implements DiscoverySinkInterface {

	/**
	 * URL entries: [url, location, media hint, require extension].
	 *
	 * @var array<int, array{0: string, 1: ReferenceData, 2: string|null, 3: bool}>
	 */
	private $urls = array();

	/**
	 * Attachment entries: [id, location, known].
	 *
	 * @var array<int, array{0: int, 1: ReferenceData, 2: array<string, mixed>}>
	 */
	private $attachments = array();

	/**
	 * Item errors: [object type, object id, reason].
	 *
	 * @var array<int, array{0: string, 1: int, 2: string}>
	 */
	private $errors = array();

	/**
	 * Normalizer.
	 *
	 * @var UrlNormalizer
	 */
	private $normalizer;

	/**
	 * Attachment resolver.
	 *
	 * @var AttachmentResolver
	 */
	private $resolver;

	/**
	 * Resources.
	 *
	 * @var ResourceRepository
	 */
	private $resources;

	/**
	 * References.
	 *
	 * @var ReferenceRepository
	 */
	private $references;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param UrlNormalizer       $normalizer Normalizer.
	 * @param AttachmentResolver  $resolver   Attachment resolver.
	 * @param ResourceRepository  $resources  Resources.
	 * @param ReferenceRepository $references References.
	 * @param LoggerInterface     $logger     Logger.
	 */
	public function __construct( UrlNormalizer $normalizer, AttachmentResolver $resolver, ResourceRepository $resources, ReferenceRepository $references, LoggerInterface $logger ) {
		$this->normalizer = $normalizer;
		$this->resolver   = $resolver;
		$this->resources  = $resources;
		$this->references = $references;
		$this->logger     = $logger;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string        $url               URL.
	 * @param ReferenceData $location          Location.
	 * @param string|null   $media_hint        Media hint.
	 * @param bool          $require_extension Require extension.
	 */
	public function add_url( string $url, ReferenceData $location, ?string $media_hint = null, bool $require_extension = false ): void {
		$this->urls[] = array( $url, $location, $media_hint, $require_extension );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int                  $attachment_id Attachment ID.
	 * @param ReferenceData        $location      Location.
	 * @param array<string, mixed> $known         Known data.
	 */
	public function add_attachment( int $attachment_id, ReferenceData $location, array $known = array() ): void {
		if ( $attachment_id > 0 ) {
			$this->attachments[] = array( $attachment_id, $location, $known );
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type Object type.
	 * @param int    $object_id   Object ID.
	 * @param string $reason      Reason.
	 */
	public function item_error( string $object_type, int $object_id, string $reason ): void {
		$this->errors[] = array( $object_type, $object_id, substr( sanitize_text_field( $reason ), 0, 120 ) );
	}

	/**
	 * Normalizes, deduplicates and persists everything buffered, then clears the buffer.
	 *
	 * @param int $scan_id Scan ID.
	 * @return array{references: int, resources: int, skipped: int, errors: int, error_samples: array<int, array{object: string, reason: string}>}
	 */
	public function flush( int $scan_id ): array {
		$base    = null === $this->resolver->base_url() ? null : $this->normalizer->normalize( $this->resolver->base_url() . '/' );
		$entries = array();
		$skipped = 0;

		// 1. Attachments referenced by ID → current file URL identity (ADR-030), else attachment identity.
		$lookup = array();
		foreach ( $this->attachments as $attachment ) {
			if ( ! array_key_exists( 'attached_file', $attachment[2] ) ) {
				$lookup[] = $attachment[0];
			}
		}
		$facts = empty( $lookup ) ? array() : $this->resolver->resolve_ids( $lookup );

		foreach ( $this->attachments as list( $id, $location, $known ) ) {
			$info = array_key_exists( 'attached_file', $known )
				? array(
					'exists'        => $known['exists'] ?? true,
					'attached_file' => (string) $known['attached_file'],
					'mime_type'     => (string) ( $known['mime_type'] ?? '' ),
				)
				: ( $facts[ $id ] ?? array(
					'exists'        => false,
					'attached_file' => '',
					'mime_type'     => '',
				) );

			$url        = $info['exists'] ? $this->resolver->url_for_attached_file( $info['attached_file'] ) : null;
			$normalized = null === $url ? null : $this->normalizer->normalize( $url );
			$attributes = array( 'attachment_id' => $id );

			if ( '' !== $info['mime_type'] ) {
				$attributes['mime_type']  = $info['mime_type'];
				$attributes['media_type'] = MediaTypes::from_mime( $info['mime_type'] );
			}

			if ( null !== $normalized ) {
				$identity = ResourceIdentity::from_url( $normalized );
				$relative = null === $base ? null : AttachmentResolver::relative_path( $normalized, $base );

				if ( null !== $relative ) {
					$attributes['file_path'] = $relative;
				}

				if ( ! isset( $attributes['media_type'] ) ) {
					$attributes['media_type'] = MediaTypes::from_extension( MediaTypes::extension_of( $normalized->path() ) ) ?? MediaTypes::OTHER;
				}
			} else {
				$identity = ResourceIdentity::for_attachment( $id );
			}

			$entries[] = array( $identity, $location, $attributes, null );
		}//end foreach

		// 2. URLs → normalized URL identity; eligibility by extension/context.
		foreach ( $this->urls as list( $raw, $location, $hint, $require_extension ) ) {
			$normalized = $this->normalizer->normalize( $raw );

			if ( null === $normalized ) {
				++$skipped;
				continue;
			}

			$type = MediaTypes::from_extension( MediaTypes::extension_of( $normalized->path() ) );

			if ( null === $type && $require_extension ) {
				++$skipped;
				continue;
			}

			$attributes = array( 'media_type' => $type ?? $hint ?? MediaTypes::OTHER );
			$relative   = null === $base ? null : AttachmentResolver::relative_path( $normalized, $base );

			if ( null !== $relative ) {
				$attributes['file_path'] = $relative;
			}

			$entries[] = array( ResourceIdentity::from_url( $normalized ), $location, $attributes, $relative );
		}//end foreach

		// 3. Map local upload files to their attachment and generated size, in one batch.
		$owners = $this->resolver->resolve_files( array_values( array_filter( array_column( $entries, 3 ) ) ) );

		foreach ( $entries as $index => $entry ) {
			if ( null !== $entry[3] && isset( $owners[ $entry[3] ] ) ) {
				$entries[ $index ][2]['attachment_id'] = $owners[ $entry[3] ]['attachment_id'];

				if ( null !== $owners[ $entry[3] ]['size_name'] ) {
					$entries[ $index ][2]['size_name'] = $owners[ $entry[3] ]['size_name'];
				}
			}
		}

		// 4. Upsert each unique resource once (first non-empty attribute wins within the batch).
		$unique = array();
		foreach ( $entries as $entry ) {
			$hash = $entry[0]->hash();

			if ( ! isset( $unique[ $hash ] ) ) {
				$unique[ $hash ] = array( $entry[0], $entry[2] );
				continue;
			}

			$unique[ $hash ][1] = $unique[ $hash ][1] + $entry[2];
		}

		$resource_ids = array();
		foreach ( $unique as $hash => list( $identity, $attributes ) ) {
			$resource_ids[ $hash ] = $this->resources->upsert( $identity, $scan_id, $attributes );
		}

		// 5. Upsert every reference (idempotent by location hash).
		$written = 0;
		foreach ( $entries as $entry ) {
			$hash = $entry[0]->hash();
			$this->references->upsert( $resource_ids[ $hash ], $hash, $entry[1], $scan_id );
			++$written;
		}

		$samples = array();
		foreach ( array_slice( $this->errors, 0, 5 ) as $error ) {
			$samples[] = array(
				'object' => $error[0] . ' #' . $error[1],
				'reason' => $error[2],
			);
		}

		if ( ! empty( $this->errors ) ) {
			$this->logger->warning(
				'Discovery skipped content items.',
				array(
					'scan_id' => $scan_id,
					'count'   => count( $this->errors ),
					'samples' => $samples,
				)
			);
		}

		$result = array(
			'references'    => $written,
			'resources'     => count( $resource_ids ),
			'skipped'       => $skipped,
			'errors'        => count( $this->errors ),
			'error_samples' => $samples,
		);

		$this->urls        = array();
		$this->attachments = array();
		$this->errors      = array();

		return $result;
	}
}
