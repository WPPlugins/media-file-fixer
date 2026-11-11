<?php
/**
 * A media file name, read the way WordPress writes them.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair\Candidates;

defined( 'ABSPATH' ) || exit;

/**
 * Splits a file name into the parts WordPress itself adds, so two names can be compared by what
 * they mean rather than by their characters.
 *
 * WordPress derives every generated image from one original and names it by appending to the
 * original's name: `photo-300x200.jpg` is the 300 × 200 size of `photo.jpg`, `photo-scaled.jpg` is
 * the big-image copy of it, `photo-rotated.jpg` an orientation fix, `photo-e1712345678901.jpg` an
 * edit made in the Media Library. All of them are **one image family**, and the family's name is
 * `photo`. Comparing raw file names would treat each as an unrelated file; this class is what lets
 * the matcher see one image instead.
 *
 * A trailing `-2` is deliberately **not** stripped into the family name. WordPress adds it when a
 * name is already taken, but people also name files `step-2.jpg` on purpose, and folding the two
 * together would match `step-1` with `step-2`. A copy number is kept and reported as its own,
 * weaker signal instead.
 *
 * Pure string work: no WordPress function and no filesystem, so it is unit-tested on its own.
 */
final class FileName {

	/**
	 * The name as given, lower-cased.
	 *
	 * @var string
	 */
	public $basename;

	/**
	 * Extension without the dot, lower-cased ('' when there is none).
	 *
	 * @var string
	 */
	public $extension;

	/**
	 * The name without its extension.
	 *
	 * @var string
	 */
	public $stem;

	/**
	 * The image family's name: the stem with WordPress's size, scaled, rotated and edit suffixes
	 * removed, and separators normalised.
	 *
	 * @var string
	 */
	public $family;

	/**
	 * Width named by a generated-size suffix, or 0.
	 *
	 * @var int
	 */
	public $width = 0;

	/**
	 * Height named by a generated-size suffix, or 0.
	 *
	 * @var int
	 */
	public $height = 0;

	/**
	 * Whether the name carries a generated-size suffix (`-300x200`).
	 *
	 * @var bool
	 */
	public $is_generated_size = false;

	/**
	 * Constructor.
	 *
	 * @param string $basename File name.
	 */
	private function __construct( string $basename ) {
		$this->basename = strtolower( trim( $basename ) );
	}

	/**
	 * Reads a file name (a path is reduced to its last segment).
	 *
	 * @param string $name File name or path.
	 * @return self
	 */
	public static function parse( string $name ): self {
		$name     = str_replace( '\\', '/', $name );
		$position = strrpos( $name, '/' );
		$file     = new self( false === $position ? $name : substr( $name, $position + 1 ) );
		$dot      = strrpos( $file->basename, '.' );

		$file->extension = false === $dot || 0 === $dot ? '' : substr( $file->basename, $dot + 1 );
		$file->stem      = false === $dot || 0 === $dot ? $file->basename : substr( $file->basename, 0, $dot );

		$family = $file->stem;

		// Order matters: WordPress writes `photo-scaled-300x200.jpg` (a size of the scaled copy) and
		// `photo-e1712345678901-300x200.jpg` (a size of an edit), so the size comes off first.
		if ( 1 === preg_match( '/^(.+)-(\d{1,5})x(\d{1,5})$/', $family, $size ) ) {
			$family                  = $size[1];
			$file->width             = (int) $size[2];
			$file->height            = (int) $size[3];
			$file->is_generated_size = true;
		}

		$family = (string) preg_replace( '/-e\d{13}$/', '', $family );
		$family = (string) preg_replace( '/-(scaled|rotated)$/', '', $family );

		$file->family = self::normalize( $family );

		return $file;
	}

	/**
	 * A name with case and separators normalised: `Hero_Banner` and `hero-banner` are one name.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function normalize( string $name ): string {
		$name = strtolower( $name );
		$name = (string) preg_replace( '/[\s_.+]+/', '-', $name );
		$name = (string) preg_replace( '/-{2,}/', '-', $name );

		return trim( $name, '-' );
	}

	/**
	 * The words of the family name.
	 *
	 * @return string[]
	 */
	public function words(): array {
		return array_values( array_filter( explode( '-', $this->family ), 'strlen' ) );
	}

	/**
	 * The original file this name belongs to: the family name with the extension.
	 *
	 * For `photo-300x200.jpg` that is `photo.jpg`; for `photo.jpg` it is itself. Comparing these is
	 * how a missing generated size is matched to an original that still exists.
	 *
	 * @return string
	 */
	public function original(): string {
		return '' === $this->extension ? $this->family : $this->family . '.' . $this->extension;
	}

	/**
	 * Whether another family name is this one with a WordPress copy number (`photo` and `photo-2`).
	 *
	 * @param FileName $other Other name.
	 * @return string|null The copy suffix (e.g. "-2"), or null when it is not a numbered copy.
	 */
	public function copy_suffix( FileName $other ): ?string {
		foreach ( array( array( $this->family, $other->family ), array( $other->family, $this->family ) ) as $pair ) {
			list( $short, $long ) = $pair;

			if ( '' !== $short && 0 === strpos( $long, $short . '-' ) && 1 === preg_match( '/^-\d{1,3}$/', substr( $long, strlen( $short ) ) ) ) {
				return substr( $long, strlen( $short ) );
			}
		}

		return null;
	}

	/**
	 * Whether another family name shares this one's words, without being the same name.
	 *
	 * Explainable by construction: every word of the shorter name appears in the longer one, and
	 * the shorter name is distinctive enough to mean something — at least two words, or one word of
	 * five letters or more. `banner` and `banner-final` qualify; `img` and `img-2034` do not, because
	 * "img" says nothing about which image.
	 *
	 * @param FileName $other Other name.
	 * @return bool
	 */
	public function shares_words( FileName $other ): bool {
		if ( $this->family === $other->family ) {
			return false;
		}

		$mine   = $this->words();
		$theirs = $other->words();
		$short  = count( $mine ) <= count( $theirs ) ? $mine : $theirs;
		$long   = count( $mine ) <= count( $theirs ) ? $theirs : $mine;

		if ( empty( $short ) || array_diff( $short, $long ) ) {
			return false;
		}

		return count( $short ) >= 2 || strlen( (string) $short[0] ) >= 5;
	}
}
