<?php
/**
 * ReferenceType state vocabulary.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Usage;

use MediaFileFixer\Support\States;

defined( 'ABSPATH' ) || exit;

/**
 * Kinds of references (references.reference_type).
 */
final class ReferenceType extends States {

	/**
	 * Content uses the resource (post content, featured image, …). Counts as a usage.
	 */
	const USAGE = 'usage';

	/**
	 * A record that owns the resource without using it (a Media Library attachment's file). Never a usage.
	 */
	const RECORD = 'record';

	/**
	 * Output produced from another reference, not a place anyone can edit. Never a usage.
	 *
	 * A page builder that keeps the page in its own storage writes a copy of the rendered page into
	 * `post_content` for plugins that read it — Elementor does this with `save_plain_text()`. The copy
	 * genuinely contains the media, so it is worth recording: it keeps the file discovered, validated
	 * and reported even when the thing that produced it is a widget this plugin cannot read.
	 *
	 * But it is not a location. Nobody can edit it, changing it fixes nothing (the builder overwrites
	 * it on the next save), and counting it would show one image the person sees once as two places.
	 * So it is recorded, never counted as a usage, and never repaired.
	 */
	const GENERATED = 'generated';

	/**
	 * {@inheritDoc}
	 */
	public static function all(): array {
		return array(
			self::USAGE,
			self::RECORD,
			self::GENERATED,
		);
	}
}
