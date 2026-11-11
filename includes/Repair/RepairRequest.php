<?php
/**
 * What the person asked a repair to do.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair;

defined( 'ABSPATH' ) || exit;

/**
 * The choices made on screen before a repair runs: which repair, which usage location it applies to,
 * and the replacement that was picked. Values are sanitized here once, so actions never see raw input.
 */
final class RepairRequest {

	/**
	 * Where a replacement may be recorded as coming from.
	 */
	const SOURCES = array( 'library', 'upload', 'suggestion' );

	/**
	 * Action key ('' = let the registry choose).
	 *
	 * @var string
	 */
	public $action;

	/**
	 * Usage location to change (0 = the only one, or not applicable).
	 *
	 * @var int
	 */
	public $reference_id;

	/**
	 * Replacement attachment chosen in the Media Library (0 = none).
	 *
	 * @var int
	 */
	public $attachment_id;

	/**
	 * Corrected URL typed by the person ('' = none).
	 *
	 * @var string
	 */
	public $url;

	/**
	 * Where the replacement came from: `library` (picked by hand), `upload`, `suggestion` (chosen
	 * from the replacement suggestions) or ''.
	 *
	 * Recorded with the repair for the history only. It changes nothing about how the repair runs:
	 * a suggested file goes through exactly the checks a hand-picked one does.
	 *
	 * @var string
	 */
	public $source;

	/**
	 * Whether every place that still uses the file should be repaired, not just one.
	 *
	 * @var bool
	 */
	public $all_locations;

	/**
	 * Constructor.
	 *
	 * @param string $action        Action key.
	 * @param int    $reference_id  Usage location.
	 * @param int    $attachment_id Replacement attachment.
	 * @param string $url           Corrected URL.
	 * @param string $source        Where the replacement came from.
	 * @param bool   $all_locations Repair every place that uses the file, not just one.
	 */
	public function __construct( string $action = '', int $reference_id = 0, int $attachment_id = 0, string $url = '', string $source = '', bool $all_locations = false ) {
		$this->action        = sanitize_key( $action );
		$this->reference_id  = max( 0, $reference_id );
		$this->attachment_id = max( 0, $attachment_id );
		$this->url           = esc_url_raw( trim( $url ) );
		$this->source        = in_array( $source, self::SOURCES, true ) ? $source : '';
		$this->all_locations = $all_locations;
	}

	/**
	 * Builds a request from REST parameters.
	 *
	 * @param array<string, mixed> $params Request parameters.
	 * @return self
	 */
	public static function from_params( array $params ): self {
		return new self(
			(string) ( $params['action'] ?? '' ),
			(int) ( $params['reference_id'] ?? 0 ),
			(int) ( $params['attachment_id'] ?? 0 ),
			(string) ( $params['url'] ?? '' ),
			(string) ( $params['source'] ?? '' ),
			! empty( $params['all_locations'] ) && 'false' !== $params['all_locations'] && '0' !== $params['all_locations']
		);
	}

	/**
	 * The request as it is stored with the repair history.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'action'        => $this->action,
			'reference_id'  => $this->reference_id,
			'attachment_id' => $this->attachment_id,
			'url'           => $this->url,
			'source'        => $this->source,
			'all_locations' => $this->all_locations,
		);
	}
}
