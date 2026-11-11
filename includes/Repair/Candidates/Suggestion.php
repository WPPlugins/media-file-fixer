<?php
/**
 * One suggested replacement.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair\Candidates;

use MediaFileFixer\Media\MediaTypes;

defined( 'ABSPATH' ) || exit;

/**
 * A Media Library file the matcher found, why, and how sure it is.
 *
 * A suggestion is a **proposal for a person**, never an instruction. It carries the attachment ID
 * the repair would be given if somebody chooses it, and the repair then runs exactly as it would
 * for a file picked by hand — Analyze, Preview, Snapshot, Repair, Verify, Log — with every check it
 * already makes. Nothing in this class or the matcher starts a repair.
 */
final class Suggestion {

	/**
	 * Attachment ID.
	 *
	 * @var int
	 */
	public $attachment_id;

	/**
	 * Confidence value.
	 *
	 * @var string
	 */
	public $confidence;

	/**
	 * Ranking points. Internal: used to order suggestions, never shown as a number.
	 *
	 * @var int
	 */
	public $score;

	/**
	 * Signal keys that matched, in the order they were found.
	 *
	 * @var string[]
	 */
	public $signals;

	/**
	 * Reasons, as shown to the person.
	 *
	 * @var string[]
	 */
	public $reasons;

	/**
	 * File name.
	 *
	 * @var string
	 */
	public $file_name;

	/**
	 * The file's address.
	 *
	 * @var string
	 */
	public $url;

	/**
	 * A small preview address ('' when there is none to show).
	 *
	 * @var string
	 */
	public $thumbnail;

	/**
	 * Width (0 when not an image or unknown).
	 *
	 * @var int
	 */
	public $width;

	/**
	 * Height (0 when not an image or unknown).
	 *
	 * @var int
	 */
	public $height;

	/**
	 * Upload date (UTC).
	 *
	 * @var string
	 */
	public $uploaded;

	/**
	 * MediaTypes value.
	 *
	 * @var string
	 */
	public $media_type;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $values Values.
	 */
	public function __construct( array $values ) {
		$this->attachment_id = (int) ( $values['attachment_id'] ?? 0 );
		$this->confidence    = Confidence::is_valid( (string) ( $values['confidence'] ?? '' ) ) ? (string) $values['confidence'] : Confidence::POSSIBLE;
		$this->score         = (int) ( $values['score'] ?? 0 );
		$this->signals       = array_values( array_map( 'strval', (array) ( $values['signals'] ?? array() ) ) );
		$this->reasons       = array_values( array_map( 'strval', (array) ( $values['reasons'] ?? array() ) ) );
		$this->file_name     = (string) ( $values['file_name'] ?? '' );
		$this->url           = (string) ( $values['url'] ?? '' );
		$this->thumbnail     = (string) ( $values['thumbnail'] ?? '' );
		$this->width         = (int) ( $values['width'] ?? 0 );
		$this->height        = (int) ( $values['height'] ?? 0 );
		$this->uploaded      = (string) ( $values['uploaded'] ?? '' );
		$this->media_type    = (string) ( $values['media_type'] ?? MediaTypes::OTHER );
	}

	/**
	 * Whether this suggestion identifies the file well enough to be a strong match.
	 *
	 * @return bool
	 */
	public function is_strong(): bool {
		return Confidence::STRONG === $this->confidence;
	}

	/**
	 * The suggestion as plain data, for screens, REST responses and Pro.
	 *
	 * Deliberately no score: it orders the list, and printing it would invite reading it as a
	 * probability, which it is not.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'attachment_id' => $this->attachment_id,
			'confidence'    => $this->confidence,
			'label'         => Confidence::label( $this->confidence ),
			'tone'          => Confidence::tone( $this->confidence ),
			'signals'       => $this->signals,
			'reasons'       => $this->reasons,
			'file_name'     => $this->file_name,
			'url'           => $this->url,
			'thumbnail'     => $this->thumbnail,
			'width'         => $this->width,
			'height'        => $this->height,
			'uploaded'      => $this->uploaded,
			'media_type'    => $this->media_type,
		);
	}
}
