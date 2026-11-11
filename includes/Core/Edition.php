<?php
/**
 * Which edition of Media File Fixer is running.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Core;

defined( 'ABSPATH' ) || exit;

/**
 * The one place that answers "is Media File Fixer Pro active, and what should this install be called?".
 *
 * Free has to know this in a few places — the admin menu and app bar name the product, and the
 * contextual upgrade prompts must not nag someone who already owns Pro. Letting each of those reach
 * for `defined( 'MEDIA_FILE_FIXER_PRO_VERSION' )` or `class_exists( … )` on its own is how a codebase
 * ends up disagreeing with itself about what it is, so every such question comes through here.
 *
 * **Free never loads, calls or depends on Pro code.** It only reads a declaration: the
 * `media_file_fixer_edition` filter, whose default honours the `MEDIA_FILE_FIXER_PRO_VERSION`
 * constant that Pro defines when its plugin file loads. Pro is therefore free to change how it
 * announces itself without Free knowing, and Free behaves correctly when Pro is absent, which is the
 * normal case.
 *
 * "Pro is active" means the Pro plugin is installed and running. It says nothing about whether a
 * licence is valid or which features are entitled — Pro owns that question entirely, because Free
 * must keep working identically whatever the answer is.
 *
 * Deliberately not cached: the filter can be added after the first call (Pro declares itself on
 * `plugins_loaded`, and something may ask earlier), and a cached "no" would then be wrong for the
 * rest of the request. Applying a filter is cheap; being wrong about the product's own name is not.
 */
final class Edition {

	/**
	 * The free plugin on its own.
	 */
	const FREE = 'free';

	/**
	 * The free plugin with Media File Fixer Pro active alongside it.
	 */
	const PRO = 'pro';

	/**
	 * Whether Media File Fixer Pro is active.
	 *
	 * @return bool
	 */
	public static function is_pro(): bool {
		return self::PRO === self::slug();
	}

	/**
	 * Edition slug: `free` or `pro`.
	 *
	 * @return string
	 */
	public static function slug(): string {
		return true === self::declared()['pro'] ? self::PRO : self::FREE;
	}

	/**
	 * What this installation should be called.
	 *
	 * @return string
	 */
	public static function label(): string {
		return self::is_pro()
			? __( 'Media File Fixer Pro', 'media-file-fixer' )
			: __( 'Media File Fixer', 'media-file-fixer' );
	}

	/**
	 * The Pro plugin's version, or null when Pro is not active.
	 *
	 * @return string|null
	 */
	public static function pro_version(): ?string {
		$declared = self::declared();

		return self::is_pro() && is_string( $declared['version'] ) && '' !== $declared['version']
			? $declared['version']
			: null;
	}

	/**
	 * The edition as declared by whatever is running, normalized.
	 *
	 * @return array{pro: bool, version: string|null}
	 */
	private static function declared(): array {
		$default = array(
			// The single `defined()` check in the plugin. Pro defines this when its file loads.
			'pro'     => defined( 'MEDIA_FILE_FIXER_PRO_VERSION' ),
			'version' => defined( 'MEDIA_FILE_FIXER_PRO_VERSION' ) ? (string) constant( 'MEDIA_FILE_FIXER_PRO_VERSION' ) : null,
		);

		/**
		 * Filters which edition of Media File Fixer is running.
		 *
		 * The documented way for Media File Fixer Pro to announce itself, and the only thing the free
		 * plugin reads to find out. `pro` is whether Pro is active; `version` is Pro's version, or
		 * null. Neither says anything about licensing — that is Pro's own business.
		 *
		 * @since 1.0.0
		 *
		 * @param array{pro: bool, version: string|null} $edition Declared edition.
		 */
		$declared = apply_filters( 'media_file_fixer_edition', $default );

		if ( ! is_array( $declared ) ) {
			return $default;
		}

		$version = $declared['version'] ?? null;

		return array(
			'pro'     => ! empty( $declared['pro'] ),
			'version' => is_scalar( $version ) && '' !== (string) $version ? (string) $version : null,
		);
	}
}
