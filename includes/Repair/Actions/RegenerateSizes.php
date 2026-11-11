<?php
/**
 * Regenerates missing image sizes from the attachment's own image.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair\Actions;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Database\Entities\Issue;
use MediaFileFixer\Database\Entities\MediaResource;
use MediaFileFixer\Database\Entities\Repair;
use MediaFileFixer\Database\Repositories\RepairRepository;
use MediaFileFixer\Diagnosis\IssueTypes;
use MediaFileFixer\Repair\FieldState;
use MediaFileFixer\Repair\RepairAction;
use MediaFileFixer\Repair\RepairActionInterface;
use MediaFileFixer\Repair\RepairItemStatus;
use MediaFileFixer\Repair\RepairOutcome;
use MediaFileFixer\Repair\RepairPlan;
use MediaFileFixer\Repair\RepairRequest;
use MediaFileFixer\Repair\RepairStatus;
use MediaFileFixer\Repair\VerificationStatus;
use MediaFileFixer\Usage\ObjectType;
use MediaFileFixer\Validation\LocalPaths;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the image sizes WordPress expects but cannot find, using the attachment's own image and
 * the WordPress image editor.
 *
 * Safety rules of this action:
 * - The original image is only ever **read**. Its path is refused as a target, and no size is
 *   generated on top of an existing file.
 * - Every generated file is written inside the uploads folder, next to the original.
 * - A size listed in the attachment's metadata is written back under exactly the file name the
 *   metadata (and therefore the content) already points at, so existing links start working again.
 * - Only sizes WordPress knows are generated: those listed in the metadata and those registered by
 *   the theme or plugins. A reference to a size nobody registered is reported as not repairable.
 * - The attachment metadata is snapshotted before it is updated, and restored when nothing worked.
 */
final class RegenerateSizes implements RepairActionInterface {

	/**
	 * Most sizes one repair may generate.
	 */
	const MAX_SIZES = 25;

	/**
	 * Repairs.
	 *
	 * @var RepairRepository
	 */
	private $repairs;

	/**
	 * Paths.
	 *
	 * @var LocalPaths
	 */
	private $paths;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param RepairRepository $repairs Repairs.
	 * @param LocalPaths       $paths   Paths.
	 * @param LoggerInterface  $logger  Logger.
	 */
	public function __construct( RepairRepository $repairs, LocalPaths $paths, LoggerInterface $logger ) {
		$this->repairs = $repairs;
		$this->paths   = $paths;
		$this->logger  = $logger;
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return RepairAction::REGENERATE_SIZES;
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return RepairAction::label( RepairAction::REGENERATE_SIZES );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Issue         $issue Issue.
	 * @param MediaResource $media Resource.
	 */
	public function supports( Issue $issue, MediaResource $media ): bool {
		unset( $media );

		// Whether it can really run is decided by analyze(), which explains any reason it cannot.
		return in_array( $issue->issue_type, array( IssueTypes::MISSING_THUMBNAIL, IssueTypes::MISSING_GENERATED_SIZE ), true );
	}

	/**
	 * {@inheritDoc}
	 */
	public function inputs(): array {
		return array(
			'needs'       => 'none',
			'location'    => false,
			'title'       => __( 'Regenerate Missing Sizes', 'media-file-fixer' ),
			'description' => __( 'Create the image sizes WordPress expects from the image you already have. Your posts and pages are not touched.', 'media-file-fixer' ),
			'choose'      => '',
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Issue         $issue   Issue.
	 * @param MediaResource $media   Resource.
	 * @param RepairRequest $request Request (not used: this repair needs no choices).
	 */
	public function analyze( Issue $issue, MediaResource $media, RepairRequest $request ): RepairPlan {
		unset( $request );

		$attachment = (int) $media->attachment_id;

		if ( ! $this->supports( $issue, $media ) ) {
			return RepairPlan::impossible( $this->id(), __( 'This issue is not about a generated image size.', 'media-file-fixer' ) );
		}

		if ( $attachment < 1 ) {
			return RepairPlan::impossible( $this->id(), __( 'This file is not linked to an item in your Media Library, so WordPress has no original to generate sizes from.', 'media-file-fixer' ) );
		}

		if ( ! wp_attachment_is_image( $attachment ) ) {
			return RepairPlan::impossible( $this->id(), __( 'Image sizes can only be generated for images in your Media Library.', 'media-file-fixer' ) );
		}

		$original = $this->original_path( $attachment );

		if ( null === $original ) {
			return RepairPlan::impossible( $this->id(), __( 'The original image is missing from the server, so there is nothing to generate the sizes from. Upload the file again first.', 'media-file-fixer' ) );
		}

		$dimensions = $this->image_size( $original );

		if ( null === $dimensions ) {
			return RepairPlan::impossible( $this->id(), __( 'The original file could not be read as an image, so WordPress cannot generate sizes from it.', 'media-file-fixer' ) );
		}

		$missing = $this->missing_sizes( $attachment, $original, $dimensions );

		if ( empty( $missing ) ) {
			return RepairPlan::impossible( $this->id(), __( 'Every image size WordPress knows about already exists. Recheck the issue to update it.', 'media-file-fixer' ) );
		}

		$names = array();

		foreach ( $missing as $size ) {
			/* translators: 1: Image size name, 2: Width in pixels, 3: Height in pixels. */
			$names[] = sprintf( __( '%1$s (%2$s × %3$s)', 'media-file-fixer' ), $size['size'], number_format_i18n( $size['width'] ), number_format_i18n( $size['height'] ) );
		}

		$steps = array(
			/* translators: %s: File name of the original image. */
			sprintf( __( 'Read the original image %s.', 'media-file-fixer' ), wp_basename( $original ) ),
			/* translators: 1: Number of sizes, 2: List of sizes. */
			sprintf( _n( 'Create %1$s missing image size: %2$s.', 'Create %1$s missing image sizes: %2$s.', count( $missing ), 'media-file-fixer' ), number_format_i18n( count( $missing ) ), implode( ', ', $names ) ),
			__( 'Record the new sizes in the attachment so WordPress and your content use them.', 'media-file-fixer' ),
			__( 'Check that each new file exists, then recheck the issue.', 'media-file-fixer' ),
		);

		$safeguards = array(
			__( 'The original image is only read, never changed or replaced.', 'media-file-fixer' ),
			__( 'No existing file is overwritten — only missing sizes are created.', 'media-file-fixer' ),
			__( 'Your posts, pages and links are not edited.', 'media-file-fixer' ),
			__( 'The attachment details are saved first, so they can be restored if anything goes wrong.', 'media-file-fixer' ),
		);

		return RepairPlan::possible( $this->id(), $steps, $safeguards, $missing );
	}

	/**
	 * {@inheritDoc}
	 */
	public function reversible(): bool {
		// This repair only ever adds missing files. Undoing it would delete images the site is now
		// using and put the thumbnails back in their broken state, so it is not offered.
		return false;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Issue         $issue   Issue.
	 * @param MediaResource $media   Resource.
	 * @param RepairRequest $request Request (not used).
	 */
	public function snapshot( Issue $issue, MediaResource $media, RepairRequest $request ): array {
		unset( $issue, $request );

		$attachment = (int) $media->attachment_id;
		$metadata   = wp_get_attachment_metadata( $attachment, true );

		return array(
			array(
				'object_type' => ObjectType::POST,
				'object_id'   => $attachment,
				'field'       => '_wp_attachment_metadata',
				'value'       => (string) wp_json_encode( is_array( $metadata ) ? $metadata : array() ),
				'format'      => 'json',
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Repair        $repair  Repair row.
	 * @param RepairPlan    $plan    Plan.
	 * @param Issue         $issue   Issue.
	 * @param MediaResource $media   Resource.
	 * @param RepairRequest $request Request (not used).
	 */
	public function apply( Repair $repair, RepairPlan $plan, Issue $issue, MediaResource $media, RepairRequest $request ): RepairOutcome {
		unset( $issue, $request );

		$attachment = (int) $media->attachment_id;
		$original   = $this->original_path( $attachment );

		if ( null === $original ) {
			return new RepairOutcome(
				RepairStatus::FAILED,
				VerificationStatus::FAILED,
				__( 'The original image is no longer on the server, so no size could be generated.', 'media-file-fixer' ),
				0,
				count( $plan->items )
			);
		}

		$metadata  = wp_get_attachment_metadata( $attachment, true );
		$metadata  = is_array( $metadata ) ? $metadata : array();
		$sizes     = isset( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ? $metadata['sizes'] : array();
		$written   = array();
		$failures  = array();
		$succeeded = 0;

		foreach ( $plan->items as $item ) {
			$item_id = $this->repairs->add_item(
				(int) $repair->id,
				array(
					'provider'    => 'wordpress-core',
					'source'      => 'attachment_metadata',
					'object_type' => ObjectType::POST,
					'object_id'   => $attachment,
					'field'       => '_wp_attachment_metadata',
					'field_path'  => array( 'size' => (string) $item['size'] ),
				),
				null,
				(string) $item['file']
			);

			$generated = $this->generate( $original, $item );

			if ( is_wp_error( $generated ) ) {
				$failures[ (string) $item['size'] ] = $generated->get_error_message();

				$this->repairs->transition_item( $item_id, RepairItemStatus::FAILED, $generated->get_error_message() );
				$this->logger->warning(
					'Image size could not be generated.',
					array(
						'attachment_id' => $attachment,
						'size'          => (string) $item['size'],
						'error'         => $generated->get_error_code(),
					)
				);
				continue;
			}

			$written[]                       = $generated['path'];
			$sizes[ (string) $item['size'] ] = array(
				'file'      => $generated['file'],
				'width'     => (int) $generated['width'],
				'height'    => (int) $generated['height'],
				'mime-type' => (string) $generated['mime-type'],
			);
			++$succeeded;

			$this->repairs->transition_item( $item_id, RepairItemStatus::APPLIED );
		}//end foreach

		if ( 0 === $succeeded ) {
			return new RepairOutcome(
				RepairStatus::FAILED,
				VerificationStatus::FAILED,
				__( 'No image size could be generated. Nothing on your site was changed.', 'media-file-fixer' ),
				0,
				count( $plan->items ),
				array( 'errors' => $failures )
			);
		}

		$metadata['sizes'] = $sizes;
		wp_update_attachment_metadata( $attachment, $metadata );

		$verified = $this->verify_files( $written );
		$failed   = count( $plan->items ) - $succeeded;

		if ( count( $verified ) !== count( $written ) ) {
			return new RepairOutcome(
				RepairStatus::PARTIAL,
				VerificationStatus::FAILED,
				__( 'Some image sizes were written but could not be read back as images afterwards.', 'media-file-fixer' ),
				$succeeded,
				$failed,
				array(
					// Every file this repair wrote, so the failed attempt can be undone completely.
					'files'    => $written,
					'verified' => $verified,
					'errors'   => $failures,
				)
			);
		}

		$message = 0 === $failed
			/* translators: %s: Number of image sizes. */
			? sprintf( _n( '%s image size was generated.', '%s image sizes were generated.', $succeeded, 'media-file-fixer' ), number_format_i18n( $succeeded ) )
			/* translators: 1: Number of generated sizes, 2: Number of sizes that failed. */
			: sprintf( __( '%1$s of %2$s image sizes were generated.', 'media-file-fixer' ), number_format_i18n( $succeeded ), number_format_i18n( $succeeded + $failed ) );

		return new RepairOutcome(
			0 === $failed ? RepairStatus::COMPLETED : RepairStatus::PARTIAL,
			VerificationStatus::PENDING,
			$message,
			$succeeded,
			$failed,
			array(
				'files'    => $written,
				'verified' => $verified,
				'errors'   => $failures,
			)
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * Every file this repair wrote is new, so removing them puts the site back as it was.
	 *
	 * @param Repair        $repair Repair row.
	 * @param Issue         $issue  Issue.
	 * @param MediaResource $media  Resource.
	 */
	public function verify( Repair $repair, Issue $issue, MediaResource $media ): bool {
		unset( $issue, $media );

		$result   = (array) $repair->result;
		$written  = (array) ( $result['files'] ?? array() );
		$verified = (array) ( $result['verified'] ?? array() );

		return ! empty( $written ) && count( $written ) === count( $verified );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Repair               $repair   Repair row.
	 * @param array<string, mixed> $snapshot Original values by field.
	 */
	public function revert( Repair $repair, array $snapshot ): void {
		$attachment = (int) ( $repair->parameters['attachment_id'] ?? 0 );
		$metadata   = $snapshot[ FieldState::key( ObjectType::POST, $attachment, '_wp_attachment_metadata' ) ] ?? null;
		$files      = (array) ( $repair->result['files'] ?? array() );

		// Files this repair created are new; removing them returns the site to its earlier state.
		foreach ( $files as $file ) {
			if ( is_string( $file ) && $this->paths->is_safe_file( $file ) ) {
				wp_delete_file( $file );
			}
		}

		if ( is_array( $metadata ) && null !== $repair->resource_id && $attachment > 0 ) {
			wp_update_attachment_metadata( $attachment, $metadata );
		}
	}

	/**
	 * Generates one size next to the original.
	 *
	 * @param string               $original Absolute path of the original image.
	 * @param array<string, mixed> $size     Planned size (size, file, width, height, crop).
	 * @return array{path: string, file: string, width: int, height: int, mime-type: string}|\WP_Error
	 */
	private function generate( string $original, array $size ) {
		$target = trailingslashit( dirname( $original ) ) . wp_basename( (string) $size['file'] );

		if ( $target === $original ) {
			return new \WP_Error( 'media_file_fixer_same_file', __( 'The size would overwrite the original image.', 'media-file-fixer' ) );
		}

		if ( file_exists( $target ) ) {
			return new \WP_Error( 'media_file_fixer_exists', __( 'The file already exists.', 'media-file-fixer' ) );
		}

		$editor = wp_get_image_editor( $original );

		if ( is_wp_error( $editor ) ) {
			return $editor;
		}

		$resized = $editor->resize( (int) $size['width'], (int) $size['height'], (bool) $size['crop'] );

		if ( is_wp_error( $resized ) ) {
			return $resized;
		}

		$saved = $editor->save( $target );

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$path = (string) ( $saved['path'] ?? $target );

		if ( ! $this->paths->is_safe_file( $path ) ) {
			return new \WP_Error( 'media_file_fixer_not_written', __( 'The generated file could not be found afterwards.', 'media-file-fixer' ) );
		}

		return array(
			'path'      => $path,
			'file'      => (string) ( $saved['file'] ?? wp_basename( $path ) ),
			'width'     => (int) ( $saved['width'] ?? $size['width'] ),
			'height'    => (int) ( $saved['height'] ?? $size['height'] ),
			'mime-type' => (string) ( $saved['mime-type'] ?? '' ),
		);
	}

	/**
	 * Files that exist, are readable and can be read as images.
	 *
	 * @param string[] $paths Written paths.
	 * @return string[]
	 */
	private function verify_files( array $paths ): array {
		$verified = array();

		foreach ( $paths as $path ) {
			if ( ! $this->paths->is_safe_file( $path ) ) {
				continue;
			}

			$size = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A damaged file must fail verification, not emit a warning.

			if ( is_array( $size ) && (int) $size[0] > 0 && (int) $size[1] > 0 ) {
				$verified[] = $path;
			}
		}

		return $verified;
	}

	/**
	 * Absolute path of the attachment's own image file, or null when it is missing.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string|null
	 */
	private function original_path( int $attachment_id ): ?string {
		$file = get_attached_file( $attachment_id );

		if ( ! is_string( $file ) || '' === $file || ! $this->paths->is_safe_file( $file ) ) {
			return null;
		}

		return $file;
	}

	/**
	 * Dimensions of an image file, or null when it cannot be read.
	 *
	 * @param string $path Absolute path.
	 * @return array{0: int, 1: int}|null
	 */
	private function image_size( string $path ): ?array {
		$size = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- An unreadable image must be reported, not emit a warning.

		return is_array( $size ) && (int) $size[0] > 0 && (int) $size[1] > 0 ? array( (int) $size[0], (int) $size[1] ) : null;
	}

	/**
	 * Sizes WordPress knows about whose files are missing.
	 *
	 * Two sources: sizes recorded in the attachment metadata (their file names are what content and
	 * WordPress already link to) and sizes registered by the theme or plugins that were never
	 * generated. Sizes larger than the original are skipped — WordPress would not create them either.
	 *
	 * @param int                   $attachment_id Attachment ID.
	 * @param string                $original      Absolute path of the original.
	 * @param array{0: int, 1: int} $dimensions Original width and height.
	 * @return array<int, array{size: string, file: string, width: int, height: int, crop: bool, source: string}>
	 */
	private function missing_sizes( int $attachment_id, string $original, array $dimensions ): array {
		$directory  = trailingslashit( dirname( $original ) );
		$registered = wp_get_registered_image_subsizes();
		$metadata   = wp_get_attachment_metadata( $attachment_id, true );
		$recorded   = is_array( $metadata ) && isset( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ? $metadata['sizes'] : array();
		$missing    = array();

		foreach ( $recorded as $name => $size ) {
			$file = isset( $size['file'] ) ? wp_basename( (string) $size['file'] ) : '';

			if ( '' === $file || file_exists( $directory . $file ) ) {
				continue;
			}

			$width  = (int) ( $size['width'] ?? 0 );
			$height = (int) ( $size['height'] ?? 0 );

			if ( $width < 1 || $height < 1 ) {
				continue;
			}

			$missing[ (string) $name ] = array(
				'size'   => (string) $name,
				'file'   => $file,
				'width'  => $width,
				'height' => $height,
				'crop'   => (bool) ( $registered[ (string) $name ]['crop'] ?? $this->looks_cropped( $dimensions, $width, $height ) ),
				'source' => 'metadata',
			);
		}//end foreach

		foreach ( $this->registered_but_missing( $attachment_id ) as $name ) {
			if ( isset( $missing[ $name ] ) || ! isset( $registered[ $name ] ) ) {
				continue;
			}

			$width  = (int) $registered[ $name ]['width'];
			$height = (int) $registered[ $name ]['height'];
			$crop   = (bool) $registered[ $name ]['crop'];
			$target = $this->planned_dimensions( $dimensions, $width, $height, $crop );

			if ( null === $target ) {
				continue;
			}

			$missing[ $name ] = array(
				'size'   => $name,
				'file'   => $this->file_name( $original, $target[0], $target[1] ),
				'width'  => $target[0],
				'height' => $target[1],
				'crop'   => $crop,
				'source' => 'registered',
			);
		}//end foreach

		return array_slice( array_values( $missing ), 0, self::MAX_SIZES );
	}

	/**
	 * Registered sizes WordPress reports as never generated.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string[]
	 */
	private function registered_but_missing( int $attachment_id ): array {
		if ( ! function_exists( 'wp_get_missing_image_subsizes' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$missing = wp_get_missing_image_subsizes( $attachment_id );

		return is_array( $missing ) ? array_map( 'strval', array_keys( $missing ) ) : array();
	}

	/**
	 * Dimensions a generated size would really have, or null when the original is too small.
	 *
	 * @param array{0: int, 1: int} $original Original width and height.
	 * @param int                   $width    Requested width.
	 * @param int                   $height   Requested height.
	 * @param bool                  $crop     Whether the size is cropped.
	 * @return array{0: int, 1: int}|null
	 */
	private function planned_dimensions( array $original, int $width, int $height, bool $crop ): ?array {
		$resized = image_resize_dimensions( $original[0], $original[1], $width, $height, $crop );

		if ( ! is_array( $resized ) ) {
			return null;
		}

		return array( (int) $resized[4], (int) $resized[5] );
	}

	/**
	 * File name WordPress uses for a generated size.
	 *
	 * @param string $original Absolute path of the original.
	 * @param int    $width    Width.
	 * @param int    $height   Height.
	 * @return string
	 */
	private function file_name( string $original, int $width, int $height ): string {
		$name      = wp_basename( $original );
		$extension = pathinfo( $name, PATHINFO_EXTENSION );
		$base      = '' === $extension ? $name : substr( $name, 0, -( strlen( $extension ) + 1 ) );

		return $base . '-' . $width . 'x' . $height . ( '' === $extension ? '' : '.' . $extension );
	}

	/**
	 * Whether recorded dimensions look like a cropped size (a different aspect ratio than the original).
	 *
	 * @param array{0: int, 1: int} $original Original width and height.
	 * @param int                   $width    Recorded width.
	 * @param int                   $height   Recorded height.
	 * @return bool
	 */
	private function looks_cropped( array $original, int $width, int $height ): bool {
		if ( $original[0] < 1 || $original[1] < 1 || $height < 1 ) {
			return false;
		}

		return abs( ( $original[0] / $original[1] ) - ( $width / $height ) ) > 0.01;
	}
}
