<?php
/**
 * Deterministic replacement suggestions.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair\Candidates;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Database\DatabaseException;
use MediaFileFixer\Database\Entities\MediaResource;
use MediaFileFixer\Database\Repositories\WordPressContentRepository;
use MediaFileFixer\Media\MediaTypes;
use MediaFileFixer\Media\SiteContext;
use MediaFileFixer\Repair\ReplacementRules;
use MediaFileFixer\Validation\LocalPaths;

defined( 'ABSPATH' ) || exit;

/**
 * Finds Media Library files that probably are the missing one, and says why.
 *
 * **It suggests; it never repairs.** The result is a short list a person chooses from. Choosing one
 * hands its attachment ID to the ordinary "Use Another File" repair, which then runs through every
 * step and check it always runs. Nothing here writes, and nothing here is called by the repair.
 *
 * **Deterministic and explainable.** Every signal is a comparison of facts WordPress stores — file
 * names, the original a scaled image came from, generated sizes, dimensions, titles, upload months.
 * No AI, no external service, no edit-distance score nobody could explain. Each suggestion carries
 * the reasons it was made, a level (strong or possible) rather than a percentage, and the same
 * library always yields the same list in the same order (ties broken by attachment ID).
 *
 * **Safe before it is clever.** A candidate is dropped before any signal is asked unless it is a
 * real attachment in the Media Library, is not the missing file's own attachment, is the same kind
 * of media by the very rule the repair applies (`ReplacementRules`), has a file on this server, and
 * has an address on this site. Below "possible" nothing is suggested at all.
 *
 * **Bounded.** Two capped lookups (`POOL` each) find the pool; the comparisons run in memory on
 * that pool only; the filesystem is touched for at most `MAX_CHECKED` of them. It never walks the
 * Media Library.
 *
 * Integrations add evidence through `media_file_fixer_replacement_signals` (see
 * `CandidateSignalInterface`); they cannot add candidates or relax the safety rules.
 */
class CandidateMatcher {

	/**
	 * Most suggestions ever returned.
	 */
	const LIMIT = 5;

	/**
	 * Most attachments each lookup may return.
	 */
	const POOL = 40;

	/**
	 * Most candidates whose file and address are checked on disk for one request.
	 */
	const MAX_CHECKED = 15;

	/**
	 * Media Library statuses a candidate may have (the same the scanner reads).
	 */
	const STATUSES = array( 'inherit', 'private' );

	const SAME_FILE_NAME  = 'same_file_name';
	const SAME_ORIGINAL   = 'same_original';
	const GENERATED_SIZE  = 'generated_size';
	const SAME_NAME       = 'same_name';
	const NUMBERED_COPY   = 'numbered_copy';
	const SIMILAR_NAME    = 'similar_name';
	const SAME_TITLE      = 'same_title';
	const SAME_DIMENSIONS = 'same_dimensions';
	const SAME_SHAPE      = 'same_shape';
	const SAME_FOLDER     = 'same_folder';

	/**
	 * Ranking points of each built-in signal.
	 *
	 * They order suggestions and nothing else; confidence comes from *which* signals matched, by the
	 * rules in `confidence()`, never from a total crossing a threshold.
	 */
	const WEIGHTS = array(
		self::SAME_FILE_NAME  => 100,
		self::SAME_ORIGINAL   => 90,
		self::GENERATED_SIZE  => 80,
		self::SAME_NAME       => 60,
		self::NUMBERED_COPY   => 40,
		self::SAME_DIMENSIONS => 30,
		self::SIMILAR_NAME    => 25,
		self::SAME_SHAPE      => 20,
		self::SAME_TITLE      => 15,
		self::SAME_FOLDER     => 10,
	);

	/**
	 * Signals that identify the file on their own.
	 */
	const IDENTIFYING = array( self::SAME_FILE_NAME, self::SAME_ORIGINAL, self::GENERATED_SIZE );

	/**
	 * Signals that only ever confirm a name.
	 */
	const CORROBORATING = array( self::SAME_DIMENSIONS, self::SAME_SHAPE, self::SAME_FOLDER );

	/**
	 * Content reads.
	 *
	 * @var WordPressContentRepository
	 */
	private $content;

	/**
	 * Safe filesystem paths.
	 *
	 * @var LocalPaths
	 */
	private $paths;

	/**
	 * This site's addresses.
	 *
	 * @var SiteContext
	 */
	private $site;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param WordPressContentRepository $content Content reads.
	 * @param LocalPaths                 $paths   Safe filesystem paths.
	 * @param SiteContext                $site    This site's addresses.
	 * @param LoggerInterface            $logger  Logger.
	 */
	public function __construct( WordPressContentRepository $content, LocalPaths $paths, SiteContext $site, LoggerInterface $logger ) {
		$this->content = $content;
		$this->paths   = $paths;
		$this->site    = $site;
		$this->logger  = $logger;
	}

	/**
	 * Suggested replacements for a resource, best first.
	 *
	 * @param MediaResource $media The file that needs replacing.
	 * @param int           $limit How many at most (1–5).
	 * @return Suggestion[] Empty when nothing is confident enough to suggest.
	 */
	public function suggest( MediaResource $media, int $limit = self::LIMIT ): array {
		$target = ReplacementTarget::from_resource( $media );

		if ( null === $target ) {
			return array();
		}

		try {
			$ids = $this->content->attachment_candidates( $target->file->words(), self::STATUSES, self::POOL );
			$ids = array_values( array_diff( $ids, array( $target->attachment_id ) ) );

			if ( empty( $ids ) ) {
				return array();
			}

			$details  = $this->content->attachment_details( $ids );
			$metadata = $this->content->attachment_metadata( $ids );
		} catch ( DatabaseException $exception ) {
			$this->logger->warning( 'Replacement suggestions could not be read.', array( 'resource_id' => $target->resource_id ) );

			return array();
		}

		$extensions = $this->extension_signals();
		$ranked     = array();

		foreach ( $ids as $id ) {
			if ( ! isset( $details[ $id ] ) ) {
				continue;
			}

			$candidate = CandidateFile::from_rows( $id, $details[ $id ], (array) ( $metadata[ $id ] ?? array() ) );

			if ( ! $this->admissible( $target, $candidate ) ) {
				continue;
			}

			$evidence   = $this->evidence( $target, $candidate, $extensions );
			$confidence = $this->confidence( $evidence );

			if ( null === $confidence ) {
				continue;
			}

			$ranked[] = array(
				'candidate'  => $candidate,
				'evidence'   => $evidence,
				'confidence' => $confidence,
				'score'      => array_sum( array_column( $evidence, 'weight' ) ),
			);
		}//end foreach

		usort( $ranked, array( self::class, 'compare' ) );

		$limit       = max( 1, min( self::LIMIT, $limit ) );
		$suggestions = array();
		$checked     = 0;

		// The shortlist's posts and post meta in two queries, so checking each file on the server
		// below costs nothing per candidate: the work stays the same however many are checked.
		$shortlist = array();

		foreach ( array_slice( $ranked, 0, self::MAX_CHECKED ) as $entry ) {
			$shortlist[] = (int) $entry['candidate']->id;
		}

		if ( ! empty( $shortlist ) ) {
			_prime_post_caches( $shortlist, false, true );
		}

		foreach ( $ranked as $entry ) {
			if ( count( $suggestions ) >= $limit || $checked >= self::MAX_CHECKED ) {
				break;
			}

			++$checked;

			$url = $this->usable_url( $target, $entry['candidate'] );

			if ( null === $url ) {
				continue;
			}

			$suggestions[] = $this->suggestion( $target, $entry, $url );
		}

		return $suggestions;
	}

	/**
	 * Ranking order: strong before possible, then more evidence, then the newer upload.
	 *
	 * The final tie-break on ID makes the order a pure function of the library, so the same issue
	 * shows the same list every time it is opened.
	 *
	 * @param array<string, mixed> $a Ranked entry.
	 * @param array<string, mixed> $b Ranked entry.
	 * @return int
	 */
	public static function compare( array $a, array $b ): int {
		return array( Confidence::rank( (string) $a['confidence'] ), - (int) $a['score'], - (int) $a['candidate']->id )
			<=> array( Confidence::rank( (string) $b['confidence'] ), - (int) $b['score'], - (int) $b['candidate']->id );
	}

	/**
	 * The safety rules a candidate must pass before any evidence is weighed.
	 *
	 * The ones that need the filesystem (does the file exist, is the address on this site) run
	 * later, on the shortlist only, in `usable_url()`.
	 *
	 * @param ReplacementTarget $target    The missing file.
	 * @param CandidateFile     $candidate Candidate.
	 * @return bool
	 */
	public function admissible( ReplacementTarget $target, CandidateFile $candidate ): bool {
		if ( ! in_array( $candidate->status, self::STATUSES, true ) || '' === $candidate->attached_file ) {
			return false;
		}

		// Never the missing file's own attachment: replacing a file with itself repairs nothing.
		if ( $target->attachment_id > 0 && $candidate->id === $target->attachment_id ) {
			return false;
		}

		// The same rule the repair applies, so nothing suggested can then be refused for its type.
		if ( true !== ReplacementRules::compatible( $target->media_type, $candidate->attached_file ) ) {
			return false;
		}

		// The stored MIME type must agree with the extension: a file called .jpg that WordPress
		// recorded as a PDF is not a valid image, whatever its name says.
		return '' === $candidate->mime_type || MediaTypes::from_mime( $candidate->mime_type ) === $candidate->media_type();
	}

	/**
	 * The evidence a candidate shows, in a fixed order.
	 *
	 * @param ReplacementTarget                       $target     The missing file.
	 * @param CandidateFile                           $candidate  Candidate.
	 * @param array<string, CandidateSignalInterface> $extensions Extension signals, by key.
	 * @return array<int, array{key: string, label: string, weight: int, identifies: bool}>
	 */
	public function evidence( ReplacementTarget $target, CandidateFile $candidate, array $extensions = array() ): array {
		$found = array();
		$file  = $target->file;

		$add = static function ( string $key, string $label ) use ( &$found ): void {
			$found[] = array(
				'key'        => $key,
				'label'      => $label,
				'weight'     => self::WEIGHTS[ $key ],
				'identifies' => in_array( $key, self::IDENTIFYING, true ),
			);
		};

		$same_file = $candidate->file->basename === $file->basename;

		if ( $same_file ) {
			$add(
				self::SAME_FILE_NAME,
				'' !== $target->folder && '' !== $candidate->folder && $target->folder !== $candidate->folder
					/* translators: %s: File name. */
					? sprintf( __( 'Same file name (%s), in another folder', 'media-file-fixer' ), $candidate->file->basename )
					/* translators: %s: File name. */
					: sprintf( __( 'Same file name (%s)', 'media-file-fixer' ), $candidate->file->basename )
			);
		}

		// A generated size of the missing file's original, or the original itself, is the same
		// image. A candidate that is itself named like a generated size is not an original, so it
		// never qualifies here — the original is what should be suggested.
		$same_original = ! $same_file && ! $candidate->file->is_generated_size && $candidate->original_name() === $file->original();

		if ( $same_original ) {
			/* translators: %s: File name. */
			$add( self::SAME_ORIGINAL, sprintf( __( 'Same original file name (%s)', 'media-file-fixer' ), $file->original() ) );
		}

		if ( isset( $candidate->sizes[ $file->basename ] ) ) {
			/* translators: %s: File name of the missing generated size. */
			$add( self::GENERATED_SIZE, sprintf( __( 'Its generated sizes include %s', 'media-file-fixer' ), $file->basename ) );
		}

		$same_name = ! $same_file && ! $same_original && $candidate->file->family === $file->family;

		if ( $same_name ) {
			/* translators: %s: Name of the file without size suffix or extension. */
			$add( self::SAME_NAME, sprintf( __( 'Same name (%s)', 'media-file-fixer' ), $file->family ) );
		}

		$copy = $same_file || $same_original || $same_name ? null : $file->copy_suffix( $candidate->file );

		if ( null !== $copy ) {
			/* translators: %s: Copy number WordPress added, e.g. "-2". */
			$add( self::NUMBERED_COPY, sprintf( __( 'Same name with a copy number added (%s)', 'media-file-fixer' ), $copy ) );
		}

		if ( ! $same_file && ! $same_original && ! $same_name && null === $copy && $file->shares_words( $candidate->file ) ) {
			/* translators: %s: File name of the candidate. */
			$add( self::SIMILAR_NAME, sprintf( __( 'Similar file name (%s)', 'media-file-fixer' ), $candidate->file->basename ) );
		}

		if ( $candidate->file->family !== $file->family && '' !== $candidate->title && FileName::normalize( $candidate->title ) === $file->family ) {
			$add( self::SAME_TITLE, __( "Its title matches the missing file's name", 'media-file-fixer' ) );
		}

		if ( $file->is_generated_size && $candidate->has_dimensions( $file->width, $file->height ) ) {
			/* translators: 1: Width in pixels. 2: Height in pixels. */
			$add( self::SAME_DIMENSIONS, sprintf( __( 'Same image dimensions (%1$d × %2$d)', 'media-file-fixer' ), $file->width, $file->height ) );
		} elseif ( $file->is_generated_size && $candidate->has_proportions( $file->width, $file->height ) ) {
			$add( self::SAME_SHAPE, __( 'Same proportions as the missing image', 'media-file-fixer' ) );
		}

		if ( '' !== $target->folder && $candidate->folder === $target->folder ) {
			/* translators: %s: Uploads folder, e.g. 2024/05. */
			$add( self::SAME_FOLDER, sprintf( __( 'Uploaded in the same month (%s)', 'media-file-fixer' ), $target->folder ) );
		}

		foreach ( $extensions as $key => $signal ) {
			try {
				if ( $signal->matches( $target, $candidate ) ) {
					$found[] = array(
						'key'        => $key,
						'label'      => (string) $signal->label( $target, $candidate ),
						'weight'     => max( 1, min( 100, (int) $signal->weight() ) ),
						'identifies' => (bool) $signal->identifies(),
						'extension'  => true,
					);
				}
			} catch ( \Throwable $error ) {
				// One misbehaving integration must not take suggestions away from everyone else.
				$this->logger->warning( 'A replacement signal failed and was skipped.', array( 'signal' => $key ) );
			}
		}

		return $found;
	}

	/**
	 * The confidence the evidence supports, or null when it supports none.
	 *
	 * - Strong: a signal that identifies the file, or the same name confirmed by dimensions,
	 *   proportions or upload month.
	 * - Possible: any name evidence on its own — the same name, a copy number, shared words, a
	 *   matching title, or an integration's signal.
	 * - Nothing: dimensions, proportions or an upload month without a name to go with them. Two
	 *   unrelated photos can share all three.
	 *
	 * @param array<int, array<string, mixed>> $evidence Evidence.
	 * @return string|null Confidence value.
	 */
	public function confidence( array $evidence ): ?string {
		$keys = array_column( $evidence, 'key' );
		$name = array_diff( $keys, self::CORROBORATING );

		if ( empty( $name ) ) {
			return null;
		}

		foreach ( $evidence as $item ) {
			if ( ! empty( $item['identifies'] ) ) {
				return Confidence::STRONG;
			}
		}

		if ( in_array( self::SAME_NAME, $keys, true ) && array_intersect( $keys, self::CORROBORATING ) ) {
			return Confidence::STRONG;
		}

		return Confidence::POSSIBLE;
	}

	/**
	 * The candidate's address, when its file exists on this server and the address is on this site.
	 *
	 * The same file check the repair makes (`get_attached_file()` then `LocalPaths::is_safe_file()`),
	 * so a suggestion is never a file the repair would refuse as missing.
	 *
	 * @param ReplacementTarget $target    The missing file.
	 * @param CandidateFile     $candidate Candidate.
	 * @return string|null
	 */
	private function usable_url( ReplacementTarget $target, CandidateFile $candidate ): ?string {
		$file = get_attached_file( $candidate->id );

		if ( ! is_string( $file ) || '' === $file || ! $this->paths->is_safe_file( $file ) ) {
			return null;
		}

		$url = wp_get_attachment_url( $candidate->id );

		if ( ! is_string( $url ) || ! $this->is_local( $url ) ) {
			return null;
		}

		// The missing file's own address is never its replacement.
		if ( '' !== $target->url && strtolower( $this->path_of( $url ) ) === strtolower( $this->path_of( $target->url ) ) ) {
			return null;
		}

		return $url;
	}

	/**
	 * Whether an address is http(s) on one of this site's hosts.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	private function is_local( string $url ): bool {
		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) ) {
			return false;
		}

		$scheme    = strtolower( (string) $parts['scheme'] );
		$port      = isset( $parts['port'] ) ? (int) $parts['port'] : 0;
		$default   = ( 'https' === $scheme && 443 === $port ) || ( 'http' === $scheme && 80 === $port );
		$authority = strtolower( (string) $parts['host'] ) . ( $port > 0 && ! $default ? ':' . $port : '' );

		return $this->site->is_local_authority( $authority );
	}

	/**
	 * The path of an address.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private function path_of( string $url ): string {
		return rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	}

	/**
	 * A suggestion from a ranked entry.
	 *
	 * @param ReplacementTarget    $target The missing file.
	 * @param array<string, mixed> $entry  Ranked entry.
	 * @param string               $url    The candidate's address.
	 * @return Suggestion
	 */
	private function suggestion( ReplacementTarget $target, array $entry, string $url ): Suggestion {
		$candidate = $entry['candidate'];
		$reasons   = array_column( $entry['evidence'], 'label' );

		// A possible match says plainly that the kind of file agrees, so "similar name" never reads
		// as the only thing that was checked.
		if ( Confidence::POSSIBLE === $entry['confidence'] ) {
			/* translators: %s: Kind of media, e.g. "Image". */
			$reasons[] = sprintf( __( 'Same kind of file (%s)', 'media-file-fixer' ), MediaTypes::get( $target->media_type )['label'] );
		}

		return new Suggestion(
			array(
				'attachment_id' => $candidate->id,
				'confidence'    => $entry['confidence'],
				'score'         => $entry['score'],
				'signals'       => array_column( $entry['evidence'], 'key' ),
				'reasons'       => $reasons,
				'file_name'     => wp_basename( $candidate->attached_file ),
				'url'           => $url,
				'thumbnail'     => MediaTypes::IMAGE === $target->media_type ? $this->thumbnail( $candidate, $url ) : '',
				'width'         => $candidate->width,
				'height'        => $candidate->height,
				'uploaded'      => $candidate->date_gmt,
				'media_type'    => $candidate->media_type(),
			)
		);
	}

	/**
	 * A small preview: the thumbnail size when its file exists, else the image itself.
	 *
	 * @param CandidateFile $candidate Candidate.
	 * @param string        $url       The candidate's (verified) address.
	 * @return string
	 */
	private function thumbnail( CandidateFile $candidate, string $url ): string {
		$source = wp_get_attachment_image_src( $candidate->id, 'thumbnail' );

		if ( is_array( $source ) && is_string( $source[0] ) && $source[0] !== $url && $this->is_local( $source[0] ) ) {
			$mapped = $this->paths->map_url( $source[0] );

			if ( null !== $mapped && $this->paths->is_safe_file( (string) $mapped['path'] ) ) {
				return $source[0];
			}
		}

		return $url;
	}

	/**
	 * Signals added by integrations, by key, in key order.
	 *
	 * @return array<string, CandidateSignalInterface>
	 */
	private function extension_signals(): array {
		/**
		 * Filters the extra evidence replacement suggestions may weigh.
		 *
		 * Each entry must implement `CandidateSignalInterface`. A signal only adds evidence about a
		 * candidate the matcher already found and judged safe; it cannot add candidates, relax a
		 * safety rule, or start a repair. A key a built-in signal uses is ignored.
		 *
		 * @since 1.0.0
		 *
		 * @param CandidateSignalInterface[] $signals Signals.
		 */
		$signals = apply_filters( 'media_file_fixer_replacement_signals', array() );
		$valid   = array();

		foreach ( (array) $signals as $signal ) {
			if ( ! $signal instanceof CandidateSignalInterface ) {
				continue;
			}

			$key = sanitize_key( $signal->key() );

			if ( '' === $key || isset( self::WEIGHTS[ $key ] ) || isset( $valid[ $key ] ) ) {
				continue;
			}

			$valid[ $key ] = $signal;
		}

		ksort( $valid );

		return $valid;
	}
}
