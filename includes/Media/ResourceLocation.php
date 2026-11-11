<?php
/**
 * ResourceLocation state vocabulary.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Media;

use MediaFileFixer\Support\States;

defined( 'ABSPATH' ) || exit;

/**
 * Where a resource lives (resources.location).
 */
final class ResourceLocation extends States {

	/**
	 * Served by this site.
	 */
	const LOCAL = 'local';

	/**
	 * Served by another host.
	 */
	const EXTERNAL = 'external';

	/**
	 * {@inheritDoc}
	 */
	public static function all(): array {
		return array(
			self::LOCAL,
			self::EXTERNAL,
		);
	}
}
