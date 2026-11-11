<?php
/**
 * Page builders that keep their own source of truth for a post's content.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Tells the repair engine when a post's `post_content` is **output**, not source.
 *
 * Some page builders do not store the page in `post_content` at all. Elementor keeps it in the
 * `_elementor_data` post meta — a JSON tree of widgets, each with its own settings — and renders the
 * page from that on every request. Whatever sits in `post_content` is a copy left behind for
 * plugins that read it (search, feeds, SEO tools); Elementor never looks at it when drawing the page.
 *
 * That makes `post_content` a trap for a repair tool. Rewriting it removes the broken address from
 * everything a scan can see, so the problem *appears* fixed — while the widget still names the file
 * that was deleted and the front end still shows a blank image. This was found on staging exactly
 * that way: the plugin reported success, every issue closed, a rescan found nothing, and the page
 * was still broken.
 *
 * So a repair asks this class first. When a builder controls the content, `post_content` is treated
 * as what it is — generated output. It is still recorded (so the file stays discovered, validated and
 * reported even when it comes from a widget this plugin cannot read), but it is never counted as a
 * location and never rewritten. Repairing the file itself — regenerating missing image sizes, say —
 * is unaffected: that fixes the file on disk, which is what the widget will load.
 *
 * Where there *is* an adapter for the builder's own storage, the real location is repairable through
 * it. Free ships one for the Elementor Image widget (`Integrations\Elementor`); everything else in an
 * Elementor page is reported but not repairable.
 *
 * A builder only owns the content while it is actually running. With Elementor deactivated nothing
 * renders `_elementor_data`, so `post_content` is the live content again — ordinary, countable and
 * repairable. That is why each entry names the constant that proves the builder is loaded.
 *
 * Only builders that have actually been verified are listed. A builder that keeps its content *in*
 * `post_content` (shortcode-based ones do) is not in here, because repairing that content is real.
 */
class BuilderSources {

	/**
	 * Builders known to render from their own storage.
	 *
	 * `meta`/`value` detect a page built with the builder (`null` means the meta only has to be
	 * present and non-empty). `constant` is defined by the builder when it is loaded, so an entry
	 * only applies while the builder can actually render; an empty string means "no proof required".
	 *
	 * @return array<string, array{meta: string, value: string|null, label: string, source: string, constant: string}>
	 */
	public static function known(): array {
		$builders = array(
			'elementor' => array(
				'meta'     => '_elementor_edit_mode',
				'value'    => 'builder',
				'label'    => 'Elementor',
				// Named in the explanation so the person knows where to look.
				'source'   => '_elementor_data',
				'constant' => 'ELEMENTOR_VERSION',
			),
		);

		/**
		 * Filters the page builders whose `post_content` is generated output.
		 *
		 * A builder listed here keeps the page in its own storage and leaves only a copy in
		 * `post_content`. That copy is recorded so the media stays discovered, but it is never counted
		 * as a usage location and never repaired — changing it would hide the problem without fixing
		 * it. Remove an entry when `post_content` is the real content for that builder.
		 *
		 * Repairing a builder's own storage is a separate matter, and needs a reference provider and a
		 * repair action for it (see `Integrations\Elementor`).
		 *
		 * @since 1.0.0-rc.7
		 *
		 * @param array<string, array{meta: string, value: string|null, label: string, source: string, constant: string}> $builders Builder key => detection.
		 */
		$filtered = apply_filters( 'media_file_fixer_unrepairable_builders', $builders );

		return is_array( $filtered ) ? $filtered : $builders;
	}

	/**
	 * The builder that controls this post's content, or null when nothing does.
	 *
	 * @param int $post_id Post ID.
	 * @return array{key: string, label: string, source: string}|null
	 */
	public function controlling( int $post_id ): ?array {
		if ( $post_id < 1 ) {
			return null;
		}

		foreach ( self::known() as $key => $builder ) {
			$meta     = isset( $builder['meta'] ) ? (string) $builder['meta'] : '';
			$constant = isset( $builder['constant'] ) ? (string) $builder['constant'] : '';

			if ( '' === $meta ) {
				continue;
			}

			// A builder that is not loaded cannot render anything, so it owns nothing: `post_content`
			// is what visitors see again.
			if ( '' !== $constant && ! defined( $constant ) ) {
				continue;
			}

			$stored = get_post_meta( $post_id, $meta, true );

			if ( '' === $stored || null === $stored || false === $stored ) {
				continue;
			}

			$expected = $builder['value'] ?? null;

			if ( null !== $expected && (string) $stored !== (string) $expected ) {
				continue;
			}

			return array(
				'key'    => (string) $key,
				'label'  => isset( $builder['label'] ) ? (string) $builder['label'] : (string) $key,
				'source' => isset( $builder['source'] ) ? (string) $builder['source'] : '',
			);
		}//end foreach

		return null;
	}

	/**
	 * Why a location inside builder-generated content cannot be repaired.
	 *
	 * @param array{key: string, label: string, source: string} $builder Builder.
	 * @return string
	 */
	public function reason( array $builder ): string {
		return sprintf(
			/* translators: 1, 2, 3: Page builder name, e.g. Elementor. */
			__( 'This image sits in a copy of the page that %1$s regenerates from its own storage, so changing it here would hide the problem without fixing the image — it would still be missing on the front end. If Media File Fixer can read where %2$s really keeps this image, scanning again will offer that location instead. Otherwise, replace the image in the %3$s editor, or repair the file itself.', 'media-file-fixer' ),
			$builder['label'],
			$builder['label'],
			$builder['label']
		);
	}

	/**
	 * Short note for a plan that repairs some locations but not a builder's generated copy.
	 *
	 * @param array{key: string, label: string, source: string} $builder Builder.
	 * @param int                                               $skipped How many locations are left alone.
	 * @return string
	 */
	public function skipped_note( array $builder, int $skipped ): string {
		return sprintf(
			/* translators: 1: Number of locations, 2: Page builder name. */
			_n(
				'%1$s location is a copy of a page %2$s builds and is left alone — the issue stays open for it.',
				'%1$s locations are copies of pages %2$s builds and are left alone — the issue stays open for them.',
				$skipped,
				'media-file-fixer'
			),
			number_format_i18n( $skipped ),
			$builder['label']
		);
	}
}
