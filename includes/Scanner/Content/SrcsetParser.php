<?php
/**
 * Srcset attribute parser.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner\Content;

defined( 'ABSPATH' ) || exit;

/**
 * Splits a `srcset` value into image candidate URLs following the HTML standard's algorithm, so
 * URLs that contain commas (e.g. CDN transforms "w_300,h_200") are not broken apart.
 */
final class SrcsetParser {

	/**
	 * Candidate URLs in order (descriptors discarded, empty candidates skipped).
	 *
	 * @param string $srcset Attribute value (entities already decoded).
	 * @return string[]
	 */
	public static function urls( string $srcset ): array {
		$urls     = array();
		$position = 0;
		$length   = strlen( $srcset );

		while ( $position < $length ) {
			// Skip whitespace and commas between candidates.
			while ( $position < $length && ( ctype_space( $srcset[ $position ] ) || ',' === $srcset[ $position ] ) ) {
				++$position;
			}

			if ( $position >= $length ) {
				break;
			}

			// The URL is a run of non-whitespace characters.
			$start = $position;
			while ( $position < $length && ! ctype_space( $srcset[ $position ] ) ) {
				++$position;
			}

			$url = substr( $srcset, $start, $position - $start );

			if ( ',' === substr( $url, -1 ) ) {
				// "url," — trailing commas end the candidate with no descriptors.
				$url = rtrim( $url, ',' );
			} else {
				// Skip descriptors up to the next comma that is not inside parentheses.
				$depth = 0;
				while ( $position < $length ) {
					$char = $srcset[ $position ];

					if ( '(' === $char ) {
						++$depth;
					} elseif ( ')' === $char && $depth > 0 ) {
						--$depth;
					} elseif ( ',' === $char && 0 === $depth ) {
						++$position;
						break;
					}

					++$position;
				}
			}//end if

			if ( '' !== $url ) {
				$urls[] = $url;
			}
		}//end while

		return $urls;
	}
}
