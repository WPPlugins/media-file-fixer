<?php
/**
 * Occurrence-accurate content edits.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Database\Entities\Reference;
use MediaFileFixer\Scanner\Content\ContentParser;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces **one** media reference inside stored post content, leaving everything else byte for byte
 * as it was.
 *
 * The scanner records where every occurrence sits (`field_path`) and the exact value it found
 * (`raw_value`). To change one of them this class parses the current content with the same parser,
 * finds the occurrence that matches the reference, and replaces that one instance of the stored
 * value — not the first, and never all of them.
 *
 * The result is checked before it is written: the content must differ in exactly that one place, and
 * re-parsing it must show the new value at the same location. Anything else is refused, so a repair
 * can never quietly rewrite a page.
 */
class ContentRewriter {

	/**
	 * Parser (the discovery parser, so locations match what was recorded).
	 *
	 * @var ContentParser
	 */
	private $parser;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param ContentParser   $parser Parser.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct( ContentParser $parser, LoggerInterface $logger ) {
		$this->parser = $parser;
		$this->logger = $logger;
	}

	/**
	 * Content with one occurrence replaced, or an error explaining why it cannot be done safely.
	 *
	 * @param string    $content   Current content.
	 * @param Reference $reference Reference to change.
	 * @param string    $new_value Replacement value.
	 * @return string|\WP_Error
	 */
	public function replace( string $content, Reference $reference, string $new_value ) {
		$old = (string) $reference->raw_value;

		if ( '' === $old || $old === $new_value ) {
			return new \WP_Error( 'media_file_fixer_nothing_to_change', __( 'This location already holds that value.', 'media-file-fixer' ) );
		}

		$position = $this->occurrence_index( $content, $reference );

		if ( is_wp_error( $position ) ) {
			return $position;
		}

		$offset = $this->nth_position( $content, $old, $position );

		if ( null === $offset ) {
			return new \WP_Error( 'media_file_fixer_location_not_found', __( 'This location could not be found in the content any more. Scan again and try once more.', 'media-file-fixer' ) );
		}

		$updated = substr_replace( $content, $new_value, $offset, strlen( $old ) );

		return $this->confirm( $content, $updated, $reference, $new_value, $position );
	}

	/**
	 * Whether the stored content now holds the new value at the reference's location.
	 *
	 * @param string    $content   Content to check.
	 * @param Reference $reference Reference that was changed.
	 * @param string    $new_value Value the repair wrote.
	 * @return bool
	 */
	public function holds( string $content, Reference $reference, string $new_value ): bool {
		foreach ( $this->occurrences( $content ) as $occurrence ) {
			if ( $this->matches( $occurrence->field_path, (array) $reference->field_path ) ) {
				return $occurrence->value === $new_value;
			}
		}

		return false;
	}

	/**
	 * Which of these stored values the content still references, read with the discovery parser.
	 *
	 * This is the question a repair has to be able to answer before it may call an issue resolved:
	 * does the content still point at the file that was broken? Asking the parser rather than
	 * searching the text means the answer covers exactly what a scan would find — the same
	 * attributes, the same srcset candidates — and ignores anything that merely looks like a URL.
	 *
	 * Pass an element locator to ask about one element only — one `<img>` and its `srcset` rather than
	 * the whole page. That is the right question after repairing a single chosen location: other
	 * places on the page may still point at the old file on purpose, and the issue stays open for
	 * them, but the element that was repaired must be clean.
	 *
	 * @param string                    $content Content to read.
	 * @param string[]                  $values  Stored values to look for.
	 * @param array<string, mixed>|null $element Locator of the one element to look in, or null for all.
	 * @return string[] The values still referenced, in the order given.
	 */
	public function still_referenced( string $content, array $values, ?array $element = null ): array {
		$wanted = array_values( array_unique( array_filter( array_map( 'strval', $values ), 'strlen' ) ) );

		if ( empty( $wanted ) ) {
			return array();
		}

		$found = array();

		foreach ( $this->occurrences( $content ) as $occurrence ) {
			if ( null !== $element && ! $this->same_element( $occurrence->field_path, $element ) ) {
				continue;
			}

			if ( in_array( $occurrence->value, $wanted, true ) ) {
				$found[ $occurrence->value ] = true;
			}
		}

		return array_values( array_intersect( $wanted, array_keys( $found ) ) );
	}

	/**
	 * Whether two locators sit in the same element, whichever attribute of it they describe.
	 *
	 * @param array<string, mixed> $found    Locator from the content.
	 * @param array<string, mixed> $recorded Locator to compare with.
	 * @return bool
	 */
	private function same_element( array $found, array $recorded ): bool {
		foreach ( array( 'block', 'tag', 'index' ) as $key ) {
			$a = $found[ $key ] ?? null;
			$b = $recorded[ $key ] ?? null;

			if ( (string) $a !== (string) $b ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Checks the rewritten content before it is written anywhere.
	 *
	 * @param string    $before    Content before.
	 * @param string    $after     Content after.
	 * @param Reference $reference Reference.
	 * @param string    $new_value Replacement.
	 * @param int       $position  Which occurrence of the old value was replaced.
	 * @return string|\WP_Error
	 */
	private function confirm( string $before, string $after, Reference $reference, string $new_value, int $position ) {
		$old = (string) $reference->raw_value;

		if ( substr_count( $after, $old ) !== substr_count( $before, $old ) - 1 ) {
			return new \WP_Error( 'media_file_fixer_unsafe_change', __( 'The change could not be made to exactly one place, so nothing was changed.', 'media-file-fixer' ) );
		}

		if ( ! $this->holds( $after, $reference, $new_value ) ) {
			$this->logger->warning(
				'A content repair would not have landed where it was meant to.',
				array(
					'object_id' => (int) $reference->object_id,
					'position'  => $position,
				)
			);

			return new \WP_Error( 'media_file_fixer_unsafe_change', __( 'The change could not be placed exactly, so nothing was changed.', 'media-file-fixer' ) );
		}

		return $after;
	}

	/**
	 * Which occurrence of the stored value this reference is (0-based), or an error.
	 *
	 * @param string    $content   Content.
	 * @param Reference $reference Reference.
	 * @return int|\WP_Error
	 */
	private function occurrence_index( string $content, Reference $reference ) {
		$old   = (string) $reference->raw_value;
		$path  = (array) $reference->field_path;
		$index = 0;

		foreach ( $this->occurrences( $content ) as $occurrence ) {
			if ( $occurrence->value !== $old ) {
				continue;
			}

			if ( $this->matches( $occurrence->field_path, $path ) ) {
				return $index;
			}

			++$index;
		}

		return new \WP_Error( 'media_file_fixer_location_not_found', __( 'This location could not be found in the content any more. Scan again and try once more.', 'media-file-fixer' ) );
	}

	/**
	 * Occurrences in content, or an empty list when it cannot be parsed.
	 *
	 * @param string $content Content.
	 * @return \MediaFileFixer\Scanner\Content\ContentOccurrence[]
	 */
	private function occurrences( string $content ): array {
		try {
			return $this->parser->parse( $content );
		} catch ( \Throwable $exception ) {
			return array();
		}
	}

	/**
	 * Whether two locators point at the same place (ignoring anything that only describes the media).
	 *
	 * @param array<string, mixed> $found    Locator from the content.
	 * @param array<string, mixed> $recorded Locator stored with the reference.
	 * @return bool
	 */
	private function matches( array $found, array $recorded ): bool {
		foreach ( array( 'block', 'name', 'tag', 'index', 'attr', 'candidate', 'meta' ) as $key ) {
			$a = $found[ $key ] ?? null;
			$b = $recorded[ $key ] ?? null;

			if ( (string) $a !== (string) $b ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Byte offset of the n-th occurrence of a string, or null.
	 *
	 * @param string $haystack Content.
	 * @param string $needle   Value.
	 * @param int    $position 0-based occurrence.
	 * @return int|null
	 */
	private function nth_position( string $haystack, string $needle, int $position ): ?int {
		$offset = 0;

		for ( $found = 0; $found <= $position; $found++ ) {
			$at = strpos( $haystack, $needle, $offset );

			if ( false === $at ) {
				return null;
			}

			if ( $found === $position ) {
				return $at;
			}

			$offset = $at + strlen( $needle );
		}

		return null;
	}
}
