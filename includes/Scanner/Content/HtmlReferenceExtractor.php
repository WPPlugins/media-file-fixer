<?php
/**
 * HTML media reference extractor.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner\Content;

use MediaFileFixer\Media\MediaTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Finds media URLs in an HTML fragment with WordPress's structured, error-tolerant
 * WP_HTML_Tag_Processor (no regex HTML parsing).
 *
 * Supported: img src/srcset, source src/srcset, video src/poster, audio src, a href / embed src /
 * object data / iframe src when the URL has a supported media extension, and url() in any inline
 * style attribute (supported extensions only). Script/style element contents are never inspected.
 */
final class HtmlReferenceExtractor {

	/**
	 * Attribute rules per tag: attribute => [media hint|null, requires extension, is srcset].
	 *
	 * @return array<string, array<string, array{0: string|null, 1: bool, 2: bool}>>
	 */
	private static function rules(): array {
		return array(
			'img'    => array(
				'src'    => array( MediaTypes::IMAGE, false, false ),
				'srcset' => array( MediaTypes::IMAGE, false, true ),
			),
			'source' => array(
				'src'    => array( null, false, false ),
				'srcset' => array( MediaTypes::IMAGE, false, true ),
			),
			'video'  => array(
				'src'    => array( MediaTypes::VIDEO, false, false ),
				'poster' => array( MediaTypes::IMAGE, false, false ),
			),
			'audio'  => array(
				'src' => array( MediaTypes::AUDIO, false, false ),
			),
			'a'      => array(
				'href' => array( null, true, false ),
			),
			'embed'  => array(
				'src' => array( null, true, false ),
			),
			'object' => array(
				'data' => array( null, true, false ),
			),
			'iframe' => array(
				'src' => array( null, true, false ),
			),
		);
	}

	/**
	 * Extracts occurrences from HTML.
	 *
	 * @param string               $html   HTML fragment.
	 * @param array<string, mixed> $prefix Locator prefix (e.g. block path).
	 * @return ContentOccurrence[]
	 */
	public function extract( string $html, array $prefix = array() ): array {
		if ( '' === trim( $html ) || false === strpos( $html, '<' ) ) {
			return array();
		}

		$processor   = new \WP_HTML_Tag_Processor( $html );
		$rules       = self::rules();
		$counts      = array();
		$occurrences = array();

		while ( $processor->next_tag() ) {
			$tag            = strtolower( (string) $processor->get_tag() );
			$index          = $counts[ $tag ] ?? 0;
			$counts[ $tag ] = $index + 1;
			$hint_id        = $this->attachment_hint( $processor );
			$location       = array_merge(
				$prefix,
				array(
					'tag'   => $tag,
					'index' => $index,
				)
			);

			foreach ( $rules[ $tag ] ?? array() as $attribute => $rule ) {
				$value = $processor->get_attribute( $attribute );

				if ( ! is_string( $value ) || '' === trim( $value ) ) {
					continue;
				}

				if ( $rule[2] ) {
					foreach ( SrcsetParser::urls( $value ) as $candidate => $url ) {
						$occurrences[] = new ContentOccurrence(
							ContentOccurrence::KIND_URL,
							$url,
							array_merge(
								$location,
								array(
									'attr'      => $attribute,
									'candidate' => $candidate,
								)
							),
							$rule[0],
							$rule[1],
							$hint_id
						);
					}
					continue;
				}

				$occurrences[] = new ContentOccurrence( ContentOccurrence::KIND_URL, trim( $value ), array_merge( $location, array( 'attr' => $attribute ) ), $rule[0], $rule[1], $hint_id );
			}//end foreach

			$style = $processor->get_attribute( 'style' );

			if ( is_string( $style ) ) {
				foreach ( CssUrlExtractor::urls( $style ) as $candidate => $url ) {
					$occurrences[] = new ContentOccurrence(
						ContentOccurrence::KIND_URL,
						$url,
						array_merge(
							$location,
							array(
								'attr'      => 'style',
								'candidate' => $candidate,
							)
						),
						null,
						true,
						$hint_id
					);
				}
			}
		}//end while

		return $occurrences;
	}

	/**
	 * Attachment ID declared on the element by WordPress conventions (class wp-image-N, data-id).
	 *
	 * @param \WP_HTML_Tag_Processor $processor Processor positioned on a tag.
	 * @return int|null
	 */
	private function attachment_hint( \WP_HTML_Tag_Processor $processor ): ?int {
		$class = $processor->get_attribute( 'class' );

		if ( is_string( $class ) && preg_match( '/(?:^|\s)wp-image-(\d+)(?:\s|$)/', $class, $matches ) ) {
			return (int) $matches[1] > 0 ? (int) $matches[1] : null;
		}

		$data_id = $processor->get_attribute( 'data-id' );

		if ( is_string( $data_id ) && ctype_digit( $data_id ) && (int) $data_id > 0 ) {
			return (int) $data_id;
		}

		return null;
	}
}
