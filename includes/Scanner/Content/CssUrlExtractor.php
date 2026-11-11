<?php
/**
 * Inline CSS url() extractor.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner\Content;

defined( 'ABSPATH' ) || exit;

/**
 * Extracts `url(...)` values from an inline `style` attribute.
 *
 * Deliberately narrow: only applied to style attribute values inside post content (never to CSS
 * files). Regex is acceptable here because the input is a single already-parsed attribute value.
 */
final class CssUrlExtractor {

	/**
	 * URLs referenced by url() in order.
	 *
	 * @param string $style Style attribute value (entities already decoded).
	 * @return string[]
	 */
	public static function urls( string $style ): array {
		if ( false === stripos( $style, 'url(' ) ) {
			return array();
		}

		// Remove CSS comments so commented-out urls are not reported.
		$style = (string) preg_replace( '#/\*.*?\*/#s', '', $style );

		preg_match_all( '/url\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^)\s]*))\s*\)/i', $style, $matches, PREG_SET_ORDER );

		$urls = array();

		foreach ( $matches as $match ) {
			$url = '' !== ( $match[1] ?? '' ) ? $match[1] : ( '' !== ( $match[2] ?? '' ) ? $match[2] : ( $match[3] ?? '' ) );
			$url = trim( stripcslashes( $url ) );

			if ( '' !== $url ) {
				$urls[] = $url;
			}
		}

		return $urls;
	}
}
