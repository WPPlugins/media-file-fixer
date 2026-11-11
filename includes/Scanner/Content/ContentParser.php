<?php
/**
 * Post content parser facade.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner\Content;

defined( 'ABSPATH' ) || exit;

/**
 * Parses stored post content for media occurrences. Never executes shortcodes, blocks' render
 * callbacks, or filters such as `the_content`: only stored markup and block attributes are read.
 */
class ContentParser {

	/**
	 * Default maximum content size parsed (bytes).
	 */
	const DEFAULT_MAX_BYTES = 5242880;

	/**
	 * Block extractor.
	 *
	 * @var BlockReferenceExtractor
	 */
	private $blocks;

	/**
	 * Constructor.
	 *
	 * @param BlockReferenceExtractor $blocks Block extractor.
	 */
	public function __construct( BlockReferenceExtractor $blocks ) {
		$this->blocks = $blocks;
	}

	/**
	 * Media occurrences in stored content.
	 *
	 * @param string $content Stored post content.
	 * @return ContentOccurrence[]
	 * @throws ContentTooLargeException When content exceeds the configured maximum.
	 */
	public function parse( string $content ): array {
		if ( strlen( $content ) > self::max_bytes() ) {
			throw new ContentTooLargeException( 'Content exceeds the maximum parsed size.' );
		}

		return $this->blocks->extract( $content );
	}

	/**
	 * Largest content parsed, in bytes (at least 1 KB).
	 *
	 * @return int
	 */
	public static function max_bytes(): int {
		/**
		 * Filters the largest post content (bytes) the scanner parses; larger content is reported as a skipped item.
		 *
		 * @since 0.1.0
		 *
		 * @param int $max_bytes Maximum bytes.
		 */
		return max( 1024, (int) apply_filters( 'media_file_fixer_max_content_bytes', self::DEFAULT_MAX_BYTES ) );
	}
}
