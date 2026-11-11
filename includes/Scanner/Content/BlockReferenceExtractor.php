<?php
/**
 * Gutenberg block media reference extractor.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner\Content;

use MediaFileFixer\Media\MediaTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Walks `parse_blocks()` output. Every block's own markup (innerHTML, which excludes inner blocks)
 * goes through the HTML extractor, so media inside any block — core, third-party or classic
 * freeform content — is found once. Supported core media blocks additionally contribute their
 * attributes:
 *
 * - URL attributes (cover `url`, media-text `mediaUrl`, file `href`, video/audio `src`) that equal
 *   a URL already found in the block's markup are the same visual occurrence: they are recorded as
 *   `linked_attrs` on that occurrence (so a future repair updates both) instead of a duplicate.
 *   A URL attribute with no matching markup becomes its own occurrence.
 * - ID attributes (`id`, `mediaId`) describe the block's own media only: URL attribute occurrences,
 *   markup linked to them, and the block's primary element (`primary`, e.g. `video.src` — never a
 *   video's `poster`). When nothing describes that media, the ID becomes an ID-based occurrence.
 *   Legacy gallery `ids` are used only when the gallery has neither markup media nor inner blocks.
 */
final class BlockReferenceExtractor {

	/**
	 * HTML extractor.
	 *
	 * @var HtmlReferenceExtractor
	 */
	private $html;

	/**
	 * Constructor.
	 *
	 * @param HtmlReferenceExtractor $html HTML extractor.
	 */
	public function __construct( HtmlReferenceExtractor $html ) {
		$this->html = $html;
	}

	/**
	 * Media attribute definitions per block name.
	 *
	 * @return array<string, array{url: string[], id: string[], ids: string[], hint: string|null, primary: string[]}>
	 */
	public static function block_attributes(): array {
		$map = array(
			'core/image'      => array(
				'url'     => array( 'url' ),
				'id'      => array( 'id' ),
				'ids'     => array(),
				'hint'    => MediaTypes::IMAGE,
				'primary' => array( 'img.src', 'img.srcset' ),
			),
			'core/gallery'    => array(
				'url'     => array(),
				'id'      => array(),
				'ids'     => array( 'ids' ),
				'hint'    => MediaTypes::IMAGE,
				'primary' => array(),
			),
			'core/cover'      => array(
				'url'     => array( 'url' ),
				'id'      => array( 'id' ),
				'ids'     => array(),
				'hint'    => null,
				'primary' => array( 'img.src', 'video.src' ),
			),
			'core/media-text' => array(
				'url'     => array( 'mediaUrl' ),
				'id'      => array( 'mediaId' ),
				'ids'     => array(),
				'hint'    => null,
				'primary' => array( 'img.src', 'img.srcset', 'video.src' ),
			),
			'core/file'       => array(
				'url'     => array( 'href' ),
				'id'      => array( 'id' ),
				'ids'     => array(),
				'hint'    => null,
				'primary' => array( 'a.href', 'object.data' ),
			),
			'core/video'      => array(
				'url'     => array( 'src' ),
				'id'      => array( 'id' ),
				'ids'     => array(),
				'hint'    => MediaTypes::VIDEO,
				'primary' => array( 'video.src' ),
			),
			'core/audio'      => array(
				'url'     => array( 'src' ),
				'id'      => array( 'id' ),
				'ids'     => array(),
				'hint'    => MediaTypes::AUDIO,
				'primary' => array( 'audio.src' ),
			),
		);

		/**
		 * Filters which block attributes hold media URLs or attachment IDs.
		 *
		 * @since 0.1.0
		 *
		 * @param array<string, array{url: string[], id: string[], ids: string[], hint: string|null, primary: string[]}> $map Block name => attribute names; `primary` lists "tag.attr" markup the ID attribute describes.
		 */
		$filtered = apply_filters( 'media_file_fixer_block_media_attributes', $map );

		return is_array( $filtered ) ? $filtered : $map;
	}

	/**
	 * Extracts occurrences from post content.
	 *
	 * @param string $content Stored post content.
	 * @return ContentOccurrence[]
	 */
	public function extract( string $content ): array {
		if ( '' === trim( $content ) ) {
			return array();
		}

		return $this->walk( parse_blocks( $content ), '', self::block_attributes() );
	}

	/**
	 * Recursively extracts from blocks.
	 *
	 * @param array<int, mixed>                   $blocks      Parsed blocks.
	 * @param string                              $parent_path Parent path ("" for top level).
	 * @param array<string, array<string, mixed>> $definitions Block attribute definitions.
	 * @return ContentOccurrence[]
	 */
	private function walk( array $blocks, string $parent_path, array $definitions ): array {
		$occurrences = array();

		foreach ( array_values( $blocks ) as $index => $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$path   = '' === $parent_path ? (string) $index : $parent_path . '.' . $index;
			$name   = isset( $block['blockName'] ) && is_string( $block['blockName'] ) ? $block['blockName'] : null;
			$prefix = null === $name ? array( 'block' => $path ) : array(
				'block' => $path,
				'name'  => $name,
			);
			$html   = isset( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ? $block['innerHTML'] : '';
			$found  = $this->html->extract( $html, $prefix );
			$inner  = isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ? $block['innerBlocks'] : array();

			if ( null !== $name && isset( $definitions[ $name ] ) ) {
				$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
				$found = $this->apply_block_attributes( $found, $attrs, $definitions[ $name ], $prefix, ! empty( $inner ) );
			}

			$occurrences = array_merge( $occurrences, $found );

			if ( ! empty( $inner ) ) {
				$occurrences = array_merge( $occurrences, $this->walk( $inner, $path, $definitions ) );
			}
		}//end foreach

		return $occurrences;
	}

	/**
	 * Merges block attributes into the block's markup occurrences.
	 *
	 * @param ContentOccurrence[]  $found            Markup occurrences of this block.
	 * @param array<string, mixed> $attrs            Block attributes.
	 * @param array<string, mixed> $definition       Attribute definition.
	 * @param array<string, mixed> $prefix           Locator prefix.
	 * @param bool                 $has_inner_blocks Whether the block has inner blocks.
	 * @return ContentOccurrence[]
	 */
	private function apply_block_attributes( array $found, array $attrs, array $definition, array $prefix, bool $has_inner_blocks ): array {
		$hint = $definition['hint'] ?? null;

		foreach ( (array) ( $definition['url'] ?? array() ) as $attribute ) {
			$value = isset( $attrs[ $attribute ] ) && is_string( $attrs[ $attribute ] ) ? trim( $attrs[ $attribute ] ) : '';

			if ( '' === $value ) {
				continue;
			}

			$linked = false;

			foreach ( $found as $occurrence ) {
				if ( ContentOccurrence::KIND_URL === $occurrence->kind && $this->same_url( $occurrence->value, $value ) ) {
					$links                                  = (array) ( $occurrence->field_path['linked_attrs'] ?? array() );
					$links[]                                = $attribute;
					$occurrence->field_path['linked_attrs'] = array_values( array_unique( $links ) );
					$linked                                 = true;
				}
			}

			if ( ! $linked ) {
				$found[] = new ContentOccurrence( ContentOccurrence::KIND_URL, $value, array_merge( $prefix, array( 'attr' => $attribute ) ), $hint );
			}
		}//end foreach

		$block_id = null;

		foreach ( (array) ( $definition['id'] ?? array() ) as $attribute ) {
			if ( isset( $attrs[ $attribute ] ) && is_numeric( $attrs[ $attribute ] ) && (int) $attrs[ $attribute ] > 0 ) {
				$block_id = array(
					'attr' => $attribute,
					'id'   => (int) $attrs[ $attribute ],
				);
				break;
			}
		}

		$has_urls  = false;
		$described = false;
		$primary   = array_map( 'strval', (array) ( $definition['primary'] ?? array() ) );

		foreach ( $found as $occurrence ) {
			if ( ContentOccurrence::KIND_URL !== $occurrence->kind ) {
				continue;
			}

			$has_urls = true;

			if ( ! $this->describes_block_media( $occurrence, $primary ) ) {
				continue;
			}

			$described = true;

			if ( null !== $block_id && null === $occurrence->attachment_id ) {
				$occurrence->attachment_id = $block_id['id'];
			}

			if ( null === $occurrence->media_hint && null !== $hint ) {
				$occurrence->media_hint = $hint;
			}
		}//end foreach

		if ( null !== $block_id && ! $described ) {
			$found[] = new ContentOccurrence( ContentOccurrence::KIND_ATTACHMENT, (string) $block_id['id'], array_merge( $prefix, array( 'attr' => $block_id['attr'] ) ), $hint, false, $block_id['id'] );
		}

		if ( ! $has_urls && ! $has_inner_blocks ) {
			foreach ( (array) ( $definition['ids'] ?? array() ) as $attribute ) {
				foreach ( array_values( (array) ( $attrs[ $attribute ] ?? array() ) ) as $candidate => $id ) {
					if ( is_numeric( $id ) && (int) $id > 0 ) {
						$found[] = new ContentOccurrence(
							ContentOccurrence::KIND_ATTACHMENT,
							(string) (int) $id,
							array_merge(
								$prefix,
								array(
									'attr'      => $attribute,
									'candidate' => $candidate,
								)
							),
							$hint,
							false,
							(int) $id
						);
					}
				}
			}
		}//end if

		return $found;
	}

	/**
	 * Whether an occurrence is the block's own media (so the block's ID and type hint apply to it).
	 *
	 * @param ContentOccurrence $occurrence URL occurrence.
	 * @param string[]          $primary    "tag.attr" of the block's primary media markup.
	 * @return bool
	 */
	private function describes_block_media( ContentOccurrence $occurrence, array $primary ): bool {
		$path = $occurrence->field_path;

		if ( ! empty( $path['linked_attrs'] ) || ! isset( $path['tag'] ) ) {
			// Linked to, or created from, a block URL attribute.
			return true;
		}

		return in_array( $path['tag'] . '.' . ( $path['attr'] ?? '' ), $primary, true );
	}

	/**
	 * Whether a block attribute URL denotes the same stored URL as a markup URL.
	 *
	 * @param string $markup    URL from markup (entities decoded).
	 * @param string $attribute URL from block attributes.
	 * @return bool
	 */
	private function same_url( string $markup, string $attribute ): bool {
		return trim( $markup ) === trim( html_entity_decode( $attribute, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}
}
