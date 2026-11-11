<?php
/**
 * Contextual upgrade prompts.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Admin;

use MediaFileFixer\Core\Edition;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether Pro upgrade prompts are shown and where they link.
 *
 * Prompts only ever appear inside Media File Fixer screens, next to the feature they relate to.
 * No global notices, no pop-ups. Links carry no site data.
 */
class UpgradePrompts {

	/**
	 * Pricing page.
	 */
	const PRICING_URL = 'https://mediafilefixer.com/pricing/';

	/**
	 * Help & support page.
	 */
	const SUPPORT_URL = 'https://mediafilefixer.com/support/';

	/**
	 * Whether upgrade prompts should be displayed.
	 *
	 * @return bool
	 */
	public function enabled(): bool {
		/**
		 * Filters whether Media File Fixer shows contextual Pro upgrade prompts.
		 *
		 * Off by default once Media File Fixer Pro is active: someone who already owns Pro must never
		 * be asked to buy it. Which edition is running is decided in one place (`Core\Edition`).
		 *
		 * @since 0.1.0
		 *
		 * @param bool $enabled Whether prompts are shown.
		 */
		return (bool) apply_filters( 'media_file_fixer_show_upgrade_prompts', ! Edition::is_pro() );
	}

	/**
	 * Pricing URL.
	 *
	 * @return string
	 */
	public function pricing_url(): string {
		return self::PRICING_URL;
	}

	/**
	 * Support URL.
	 *
	 * @return string
	 */
	public function support_url(): string {
		return self::SUPPORT_URL;
	}
}
