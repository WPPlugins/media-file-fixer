<?php
/**
 * Repair action keys.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair;

defined( 'ABSPATH' ) || exit;

/**
 * Names of the repair operations stored in `repairs.action`.
 *
 * Only `regenerate_sizes` is implemented (Phase 7.1). The other keys are reserved so history rows
 * written by later versions and by Pro keep one vocabulary; nothing in the UI offers them yet.
 */
final class RepairAction {

	/**
	 * Regenerates image sizes WordPress expects but cannot find, from the attachment's own image.
	 */
	const REGENERATE_SIZES = 'regenerate_sizes';

	/**
	 * Points one usage location at a different file from the Media Library.
	 */
	const REPLACE_RESOURCE = 'replace_resource';

	/**
	 * Corrects the address stored in one usage location.
	 */
	const FIX_URL = 'fix_url';

	/**
	 * Puts back what an earlier repair replaced, from its snapshot.
	 */
	const ROLLBACK = 'rollback';

	/**
	 * A Pro bulk operation: the parent row grouping several different issues repaired together.
	 *
	 * Written only by Media File Fixer Pro, which repairs each member through this plugin's own
	 * pipeline and records this row to group them. The key lives here because `repairs.action` has
	 * one vocabulary for both plugins — this class has said so since Phase 7.1 — and because the
	 * history screen would otherwise print the raw key where a label belongs.
	 *
	 * Free never writes it. Repairing one issue, including every location of its file, is a free
	 * feature and is recorded as a `single` repair exactly as before (ADR-048).
	 */
	const BULK_REPAIR = 'bulk_repair';

	/**
	 * Reserved for later phases.
	 */
	const REMOVE_REFERENCE = 'remove_reference';

	const RECONNECT_ATTACHMENT = 'reconnect_attachment';

	const IMPORT_EXTERNAL = 'import_external';

	/**
	 * Labels of the actions that exist today.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::REGENERATE_SIZES => __( 'Regenerate missing image sizes', 'media-file-fixer' ),
			self::REPLACE_RESOURCE => __( 'Use another file here', 'media-file-fixer' ),
			self::FIX_URL          => __( 'Correct the address', 'media-file-fixer' ),
			self::ROLLBACK         => __( 'Undo a repair', 'media-file-fixer' ),
			self::BULK_REPAIR      => __( 'Bulk repair', 'media-file-fixer' ),
		);
	}

	/**
	 * Human label of an action key.
	 *
	 * @param string $action Action key.
	 * @return string
	 */
	public static function label( string $action ): string {
		$labels = self::labels();

		return (string) ( $labels[ $action ] ?? $action );
	}
}
