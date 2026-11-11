<?php
/**
 * Shared machinery for repairs that change one usage location.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair\Actions;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Database\Entities\Issue;
use MediaFileFixer\Database\Entities\MediaResource;
use MediaFileFixer\Database\Entities\Reference;
use MediaFileFixer\Database\Entities\Repair;
use MediaFileFixer\Database\Repositories\ReferenceRepository;
use MediaFileFixer\Database\Repositories\RepairRepository;
use MediaFileFixer\Database\Repositories\ResourceRepository;
use MediaFileFixer\Database\Repositories\WordPressContentRepository;
use MediaFileFixer\Integrations\BuilderSources;
use MediaFileFixer\Integrations\Elementor\ElementorDocument;
use MediaFileFixer\Integrations\Elementor\Providers\ImageWidgetProvider;
use MediaFileFixer\Media\MediaTypes;
use MediaFileFixer\Media\ResourceIdentity;
use MediaFileFixer\Media\UrlNormalizer;
use MediaFileFixer\Repair\ContentRewriter;
use MediaFileFixer\Repair\FieldState;
use MediaFileFixer\Repair\ImageMarkupRewriter;
use MediaFileFixer\Repair\RepairActionInterface;
use MediaFileFixer\Repair\RepairItemStatus;
use MediaFileFixer\Repair\RepairOutcome;
use MediaFileFixer\Repair\RepairPlan;
use MediaFileFixer\Repair\RepairRequest;
use MediaFileFixer\Repair\RepairStatus;
use MediaFileFixer\Repair\ReplacementRules;
use MediaFileFixer\Repair\VerificationStatus;
use MediaFileFixer\Usage\LocationKey;
use MediaFileFixer\Usage\ObjectType;
use MediaFileFixer\Usage\ReferenceType;
use MediaFileFixer\Validation\LocalPaths;

defined( 'ABSPATH' ) || exit;

/**
 * Base for repairs that point usage locations of one file at a different file.
 *
 * Both repairs built on it (replace with a Media Library file, fix a URL) change exactly the places
 * the person chose: one occurrence inside a post's content, one featured image, or — with *Repair
 * All Locations* — every place that still uses the file. Everything else in the content is left byte
 * for byte as it was, and no other file is touched.
 *
 * Repairing several places is all or nothing. Every change is worked out on a copy first, so a
 * location that has moved since the last scan stops the repair while the site is still untouched;
 * and if a page will not stay written, the pages already written are put straight back. The original
 * of every field is snapshotted before anything is saved, so a failed repair leaves the site exactly
 * as it was.
 */
abstract class ReferenceRepair implements RepairActionInterface {

	/**
	 * Most usage locations one repair will take on.
	 *
	 * A ceiling rather than a page size: the work happens inside one admin request, so a file used in
	 * an implausible number of places is refused outright instead of being repaired half way.
	 */
	const MAX_USAGES = 2000;

	/**
	 * A location inside a post's stored content.
	 */
	const STORAGE_CONTENT = 'content';

	/**
	 * A location held in a plain post meta value (the featured image).
	 */
	const STORAGE_META = 'meta';

	/**
	 * A location inside an Elementor page's own JSON storage.
	 */
	const STORAGE_ELEMENTOR = 'elementor';

	/**
	 * Repairs.
	 *
	 * @var RepairRepository
	 */
	protected $repairs;

	/**
	 * References.
	 *
	 * @var ReferenceRepository
	 */
	protected $references;

	/**
	 * Resources.
	 *
	 * @var ResourceRepository
	 */
	protected $resources;

	/**
	 * Content rewriter.
	 *
	 * @var ContentRewriter
	 */
	protected $rewriter;

	/**
	 * URL normalization.
	 *
	 * @var UrlNormalizer
	 */
	protected $normalizer;

	/**
	 * Paths.
	 *
	 * @var LocalPaths
	 */
	protected $paths;

	/**
	 * Stored content (reading a post's current value and putting a snapshot back).
	 *
	 * @var WordPressContentRepository
	 */
	protected $content;

	/**
	 * Image markup rewriter (the attachment a repaired image element claims to be).
	 *
	 * @var ImageMarkupRewriter
	 */
	protected $markup;

	/**
	 * Page builders that own a post's content (their locations are never rewritten).
	 *
	 * @var BuilderSources
	 */
	protected $builders;

	/**
	 * Elementor's own storage (the source of truth for an Elementor page).
	 *
	 * @var ElementorDocument
	 */
	protected $elementor;

	/**
	 * Locations left alone because a builder owns them, by reference ID. Rebuilt on every `targets()`.
	 *
	 * @var array<int, array{key: string, label: string, source: string}>
	 */
	protected $skipped = array();

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	protected $logger;

	/**
	 * Constructor.
	 *
	 * @param RepairRepository           $repairs    Repairs.
	 * @param ReferenceRepository        $references References.
	 * @param ResourceRepository         $resources  Resources.
	 * @param ContentRewriter            $rewriter   Content rewriter.
	 * @param UrlNormalizer              $normalizer URL normalization.
	 * @param LocalPaths                 $paths      Paths.
	 * @param WordPressContentRepository $content    Stored content.
	 * @param ImageMarkupRewriter        $markup     Image markup rewriter.
	 * @param BuilderSources             $builders   Builder detection.
	 * @param ElementorDocument          $elementor  Elementor storage.
	 * @param LoggerInterface            $logger     Logger.
	 */
	public function __construct(
		RepairRepository $repairs,
		ReferenceRepository $references,
		ResourceRepository $resources,
		ContentRewriter $rewriter,
		UrlNormalizer $normalizer,
		LocalPaths $paths,
		WordPressContentRepository $content,
		ImageMarkupRewriter $markup,
		BuilderSources $builders,
		ElementorDocument $elementor,
		LoggerInterface $logger
	) {
		$this->repairs    = $repairs;
		$this->references = $references;
		$this->resources  = $resources;
		$this->rewriter   = $rewriter;
		$this->normalizer = $normalizer;
		$this->paths      = $paths;
		$this->content    = $content;
		$this->markup     = $markup;
		$this->builders   = $builders;
		$this->elementor  = $elementor;
		$this->logger     = $logger;
	}

	/**
	 * The replacement this repair would put in place, or an error explaining why it cannot.
	 *
	 * @param Issue         $issue   Issue.
	 * @param MediaResource $media   Resource.
	 * @param RepairRequest $request What was chosen on screen.
	 * @return array{url: string, attachment_id: int, label: string}|\WP_Error
	 */
	abstract protected function replacement( Issue $issue, MediaResource $media, RepairRequest $request );

	/**
	 * First line of the plan, describing where the replacement comes from.
	 *
	 * @param array{url: string, attachment_id: int, label: string} $replacement Replacement.
	 * @return string
	 */
	abstract protected function source_step( array $replacement ): string;

	/**
	 * {@inheritDoc}
	 *
	 * @param Issue         $issue Issue.
	 * @param MediaResource $media Resource.
	 */
	public function supports( Issue $issue, MediaResource $media ): bool {
		unset( $issue );

		// Anything that is used somewhere can have that usage pointed at another file.
		return (int) $media->reference_count > 0 || count( $this->usages( (int) $media->id ) ) > 0;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Issue         $issue   Issue.
	 * @param MediaResource $media   Resource.
	 * @param RepairRequest $request Request.
	 */
	public function analyze( Issue $issue, MediaResource $media, RepairRequest $request ): RepairPlan {
		$targets = $this->targets( $media, $request );

		if ( is_wp_error( $targets ) ) {
			return RepairPlan::impossible( $this->id(), $targets->get_error_message() );
		}

		$replacement = $this->replacement( $issue, $media, $request );

		if ( is_wp_error( $replacement ) ) {
			return RepairPlan::impossible( $this->id(), $replacement->get_error_message() );
		}

		$compatible = $this->compatible( $media, $replacement['url'] );

		if ( is_wp_error( $compatible ) ) {
			return RepairPlan::impossible( $this->id(), $compatible->get_error_message() );
		}

		// Work out every change on a copy first. If a single location cannot be placed exactly, the
		// whole repair is refused here — before anything is snapshotted or written.
		$planned = $this->plan_changes( $targets, $replacement, $media );

		if ( is_wp_error( $planned ) ) {
			return RepairPlan::impossible( $this->id(), $planned->get_error_message() );
		}

		// Counted and listed as locations — one per image — not as the addresses inside them.
		$items     = $this->location_items( $targets, $replacement );
		$locations = $this->locations_count( $targets );
		$rebuilds  = $this->rebuilds_image_markup( $targets, $replacement, $media );
		$widgets   = $this->elementor_count( $targets );
		$steps     = $this->plan_steps( $items, $replacement, $locations, $rebuilds, $widgets );
		$skipped   = $this->skipped_builder();

		if ( null !== $skipped ) {
			// Said before the person confirms, so the outcome is not a surprise.
			$steps[] = $this->builders->skipped_note( $skipped['builder'], $skipped['count'] );
		}

		return RepairPlan::possible(
			$this->id(),
			$steps,
			$this->plan_safeguards( $locations, $rebuilds, $widgets ),
			$items
		);
	}

	/**
	 * Whether this repair will also correct which attachment the image markup claims to be.
	 *
	 * @param Reference[]                                           $targets     Locations to change.
	 * @param array{url: string, attachment_id: int, label: string} $replacement Replacement.
	 * @param MediaResource|null                                    $media       Resource being repaired.
	 * @return bool
	 */
	protected function rebuilds_image_markup( array $targets, array $replacement, ?MediaResource $media ): bool {
		$new_attachment = (int) $replacement['attachment_id'];

		if ( $new_attachment < 1 ) {
			return false;
		}

		foreach ( $targets as $reference ) {
			if ( null === $this->element_key( $reference ) ) {
				continue;
			}

			$claimed = $this->claimed_attachment( $targets, (int) $reference->object_id, (string) $reference->field, $media );

			if ( $claimed > 0 && $claimed !== $new_attachment ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The lines shown before a repair runs.
	 *
	 * @param array<int, array<string, mixed>>                      $items       Planned changes.
	 * @param array{url: string, attachment_id: int, label: string} $replacement Replacement.
	 * @param int                                                   $count       How many places change.
	 * @param bool                                                  $rebuilds    Whether image markup is corrected too.
	 * @param int                                                   $elementor   How many of the places are Elementor widgets.
	 * @return string[]
	 */
	protected function plan_steps( array $items, array $replacement, int $count, bool $rebuilds = false, int $elementor = 0 ): array {
		$steps = array( $this->source_step( $replacement ) );

		if ( $count > 1 ) {
			$steps[] = sprintf(
				/* translators: %s: Number of usage locations that will be changed. */
				_n( 'Change %s place that uses this file:', 'Change all %s places that use this file:', $count, 'media-file-fixer' ),
				number_format_i18n( $count )
			);

			foreach ( $items as $item ) {
				$steps[] = sprintf(
					/* translators: 1: Content title and location, 2: Value stored today, 3: Value after the repair. */
					__( '%1$s — from %2$s to %3$s.', 'media-file-fixer' ),
					(string) $item['location'],
					(string) $item['old'],
					(string) $item['new']
				);
			}
		} else {
			$first   = $items[0];
			$steps[] = sprintf(
				/* translators: 1: Content title and location, 2: Value stored today, 3: Value after the repair. */
				__( 'Change this one place — %1$s — from %2$s to %3$s.', 'media-file-fixer' ),
				(string) $first['location'],
				(string) $first['old'],
				(string) $first['new']
			);
		}//end if

		if ( $rebuilds ) {
			$steps[] = __( 'Tell each of those images it is the new file, and clear the sizes WordPress worked out for the old one so it works them out again. A size list left pointing at the old file would still load a missing image.', 'media-file-fixer' );
		}

		if ( $elementor > 0 ) {
			$steps[] = sprintf(
				/* translators: %s: Number of Elementor Image widgets. */
				_n(
					'Change the image in %s Elementor Image widget, where Elementor itself keeps it — both the file and which Media Library item it is. Everything else about the widget stays as it is.',
					'Change the image in %s Elementor Image widgets, where Elementor itself keeps it — both the file and which Media Library item it is. Everything else about those widgets stays as it is.',
					$elementor,
					'media-file-fixer'
				),
				number_format_i18n( $elementor )
			);
			$steps[] = __( 'Have Elementor rebuild what it derives from the page: its plain-text copy of the content and its generated stylesheet.', 'media-file-fixer' );
		}

		$steps[] = $elementor > 0
			? __( 'Read the page back, find the images again the way a scan does, and check that Elementor now renders the new file and no longer mentions the old one — then check the file and the issue again.', 'media-file-fixer' )
			: __( 'Check that the content really holds the new value and no longer mentions the old file, then check the file and the issue again.', 'media-file-fixer' );

		return $steps;
	}

	/**
	 * What the repair promises not to touch.
	 *
	 * @param int  $count     How many places change.
	 * @param bool $rebuilds  Whether image markup is corrected too.
	 * @param int  $elementor How many of the places are Elementor widgets.
	 * @return string[]
	 */
	protected function plan_safeguards( int $count, bool $rebuilds = false, int $elementor = 0 ): array {
		$safeguards = array(
			$count > 1
				? __( 'Only the places listed above change, and only the images they belong to. Nothing else on those pages is touched.', 'media-file-fixer' )
				: __( 'Only this one place changes, and only the image it belongs to. Other places that use the same file are left alone.', 'media-file-fixer' ),
			$rebuilds
				? __( 'On those images, only the file, which file they say they are, and the sizes and dimensions WordPress derives from it change. WordPress writes the sizes and dimensions again itself.', 'media-file-fixer' )
				: __( 'The rest of the content stays exactly as it is, character for character.', 'media-file-fixer' ),
			__( 'No file is deleted, moved or overwritten.', 'media-file-fixer' ),
			$count > 1
				? __( 'Every page is saved first. If any one of them cannot be changed, they are all put back and nothing is repaired.', 'media-file-fixer' )
				: __( 'The content is saved first, so it can be put back if anything goes wrong.', 'media-file-fixer' ),
		);

		if ( $elementor > 0 ) {
			$safeguards[] = __( 'The Elementor page is changed where Elementor stores it, widget by widget — never by searching and replacing text in its data. Every other widget, and every other setting of the widgets that do change, is left exactly as it is.', 'media-file-fixer' );
		}

		return $safeguards;
	}

	/**
	 * How many of the locations are Elementor Image widgets.
	 *
	 * @param Reference[] $targets Locations to change.
	 * @return int
	 */
	protected function elementor_count( array $targets ): int {
		$widgets = 0;

		foreach ( $targets as $reference ) {
			if ( $this->is_elementor( $reference ) ) {
				++$widgets;
			}
		}

		return $widgets;
	}

	/**
	 * {@inheritDoc}
	 */
	public function reversible(): bool {
		// The whole field was stored before the change, so putting it back restores it exactly.
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Issue         $issue   Issue.
	 * @param MediaResource $media   Resource.
	 * @param RepairRequest $request Request.
	 */
	public function snapshot( Issue $issue, MediaResource $media, RepairRequest $request ): array {
		unset( $issue );

		$targets = $this->targets( $media, $request );

		if ( is_wp_error( $targets ) ) {
			return array();
		}

		// One snapshot per field, however many occurrences inside it are about to change: several
		// images in the same page share a single `post_content` value.
		$snapshots = array();

		foreach ( $targets as $reference ) {
			$key = FieldState::key( ObjectType::POST, (int) $reference->object_id, (string) $reference->field );

			if ( isset( $snapshots[ $key ] ) ) {
				continue;
			}

			$snapshots[ $key ] = array(
				'object_type' => ObjectType::POST,
				'object_id'   => (int) $reference->object_id,
				'field'       => (string) $reference->field,
				'value'       => (string) $this->current_value( $reference ),
				'format'      => 'raw',
			);
		}

		return array_values( $snapshots );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Repair        $repair  Repair row.
	 * @param RepairPlan    $plan    Plan.
	 * @param Issue         $issue   Issue.
	 * @param MediaResource $media   Resource.
	 * @param RepairRequest $request Request.
	 */
	public function apply( Repair $repair, RepairPlan $plan, Issue $issue, MediaResource $media, RepairRequest $request ): RepairOutcome {
		$targets = $this->targets( $media, $request );

		if ( is_wp_error( $targets ) ) {
			return $this->failure( $targets->get_error_message() );
		}

		$replacement = $this->replacement( $issue, $media, $request );

		if ( is_wp_error( $replacement ) ) {
			return $this->failure( $replacement->get_error_message() );
		}

		// Everything is worked out before anything is written, so a location that has moved since the
		// last scan stops the repair while the site is still untouched.
		$planned = $this->plan_changes( $targets, $replacement, $media );

		if ( is_wp_error( $planned ) ) {
			return $this->failure( $planned->get_error_message() );
		}

		$items = array();

		foreach ( $targets as $reference ) {
			$items[ (int) $reference->id ] = $this->repairs->add_item(
				(int) $repair->id,
				array(
					'provider'    => (string) $reference->provider,
					'source'      => (string) $reference->source,
					'object_type' => (string) $reference->object_type,
					'object_id'   => (int) $reference->object_id,
					'field'       => (string) $reference->field,
					'field_path'  => (array) $reference->field_path,
				),
				(string) $reference->raw_value,
				$this->new_stored_value( $reference, $replacement ),
				null,
				(int) $reference->id
			);
		}

		$written = $this->write_all( $planned );

		if ( is_wp_error( $written ) ) {
			foreach ( $items as $item_id ) {
				$this->repairs->transition_item( $item_id, RepairItemStatus::FAILED, $written->get_error_message() );
			}

			return $this->failure( $written->get_error_message() );
		}

		$changed = array();
		$touched = array( (int) $media->id );

		foreach ( $targets as $reference ) {
			$this->repairs->transition_item( $items[ (int) $reference->id ], RepairItemStatus::APPLIED );

			// The old location is no longer a usage; the new file is indexed by the next scan.
			$this->references->deactivate( (int) $reference->id );

			// Repairing one image can free several media files at once (the original and the generated
			// sizes its `srcset` named), so every one of them is recounted and looked at again — not
			// just the file whose issue was being repaired.
			$touched[] = (int) $reference->resource_id;

			$changed[] = array(
				'reference_id' => (int) $reference->id,
				'object_id'    => (int) $reference->object_id,
				'field'        => (string) $reference->field,
				'old'          => (string) $reference->raw_value,
				'new'          => $this->new_stored_value( $reference, $replacement ),
				// Recorded so verification can ask whether the location really names the replacement,
				// not merely some address, and so undo knows what this repair put there.
				'attachment'   => (int) $replacement['attachment_id'],
			);
		}//end foreach

		$touched = array_values( array_unique( array_filter( $touched ) ) );

		$this->resources->recount_references( $touched );

		$new_resource = $this->register_replacement( $replacement );
		$first        = $changed[0];
		$locations    = $this->locations_count( $targets );

		return new RepairOutcome(
			RepairStatus::COMPLETED,
			VerificationStatus::PENDING,
			$this->success_message( $plan, $locations ),
			// Counted as locations, which is what the message, the history and the arithmetic about
			// what is left all have to agree on. Every individual reference is in `changes`.
			$locations,
			0,
			array(
				// The first change stays at the top level so anything reading a single repair keeps
				// working; `changes` carries every location for verification and undo.
				'reference_id' => $first['reference_id'],
				'object_id'    => $first['object_id'],
				'field'        => $first['field'],
				'old'          => $first['old'],
				'new'          => $first['new'],
				'changes'      => $changed,
				'locations'    => $locations,
				'revalidate'   => array_values( array_unique( array_filter( array_merge( $touched, array( $new_resource ) ) ) ) ),
			)
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Repair        $repair Repair row.
	 * @param Issue         $issue  Issue.
	 * @param MediaResource $media  Resource.
	 */
	public function verify( Repair $repair, Issue $issue, MediaResource $media ): bool {
		unset( $issue, $media );

		$result  = (array) $repair->result;
		$changes = isset( $result['changes'] ) && is_array( $result['changes'] )
			? $result['changes']
			: array( $result );

		if ( empty( $changes ) ) {
			return false;
		}

		// Every place that still exists must hold the new value. A location can also have stopped
		// existing: the responsive variants an image repair rebuilds are attributes WordPress derives
		// from the attachment, and dropping them so core can write them again for the new file is a
		// stronger outcome than leaving them behind, not a weaker one.
		foreach ( $changes as $change ) {
			if ( ! $this->holds_change( (array) $change ) ) {
				return false;
			}
		}

		// The pages it changed must no longer reference what it replaced, and must really hold the new
		// value. Writing the new address somewhere is not the same as the old file being gone: one
		// `<img>` names the same image in `src` and in every `srcset` candidate, so a repair can write
		// the new address into one of them and leave the others naming a file that does not exist.
		// Asking the discovery parser again — the same reading a scan does — is what makes it a promise.
		return $this->replaced_values_gone( $changes )
			&& $this->replacement_present( $changes )
			&& $this->elementor_verified( $changes );
	}

	/**
	 * Whether every Elementor widget this repair changed is genuinely repaired.
	 *
	 * The check a `post_content` repair cannot make for Elementor, and the one the staging failure
	 * needed. The page is read again from `_elementor_data`, the widgets are discovered again with
	 * the same code a scan uses, and the widget this repair claims to have changed has to show the
	 * replacement — its address and the attachment it says it is — with no trace of what was
	 * replaced. Then Elementor's own rendering is asked what a visitor would receive.
	 *
	 * @param array<int, mixed> $changes Recorded changes.
	 * @return bool
	 */
	protected function elementor_verified( array $changes ): bool {
		foreach ( $changes as $change ) {
			$change    = (array) $change;
			$reference = $this->references->find( (int) ( $change['reference_id'] ?? 0 ) );

			if ( null === $reference || ! $this->is_elementor( $reference ) ) {
				continue;
			}

			if ( ! $this->elementor_widget_repaired( $reference, $change ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether one Elementor Image widget now shows the replacement and nothing of the old file.
	 *
	 * @param Reference            $reference Reference that was changed.
	 * @param array<string, mixed> $change    Recorded change.
	 * @return bool
	 */
	protected function elementor_widget_repaired( Reference $reference, array $change ): bool {
		$post_id    = (int) $reference->object_id;
		$widget_id  = $this->widget_id( $reference );
		$new_url    = (string) ( $change['new'] ?? '' );
		$old_url    = (string) ( $change['old'] ?? '' );
		$expected   = (int) ( $change['attachment'] ?? 0 );
		$old_attach = (int) $reference->attachment_id;
		$widget     = $this->elementor_widget( $post_id, $widget_id );

		if ( null === $widget || '' === $new_url ) {
			$this->logger->warning(
				'A repaired Elementor image could not be found in the page again.',
				array(
					'post_id' => $post_id,
					'widget'  => $widget_id,
				)
			);

			return false;
		}

		// What discovery now reads from the page: the address, and the attachment it names.
		if ( $widget->url !== $new_url || $widget->url === $old_url ) {
			return false;
		}

		if ( $expected > 0 && $widget->attachment_id !== $expected ) {
			return false;
		}

		if ( $old_attach > 0 && $widget->attachment_id === $old_attach ) {
			return false;
		}

		return $this->elementor_renders_replacement( $post_id, $widget_id, $new_url, $old_url, $expected, $old_attach );
	}

	/**
	 * Whether Elementor's own rendering of a widget serves the replacement.
	 *
	 * Asks the exact function the Image widget renders through, so this is what a visitor receives
	 * rather than a guess about it. Elementor renders either the attachment at the size the widget
	 * asks for — in which case the markup carries the attachment it came from — or the address
	 * itself, so one of those two has to name the replacement, and neither may name what was
	 * replaced.
	 *
	 * Skipped only when Elementor is not loaded in this request and therefore cannot be asked; the
	 * stored widget has already been checked by then.
	 *
	 * @param int    $post_id    Post ID.
	 * @param string $widget_id  Widget id.
	 * @param string $new_url    Address the repair wrote.
	 * @param string $old_url    Address it replaced.
	 * @param int    $expected   Replacement attachment, or 0 when there is none.
	 * @param int    $old_attach Attachment that was replaced, or 0.
	 * @return bool
	 */
	protected function elementor_renders_replacement( int $post_id, string $widget_id, string $new_url, string $old_url, int $expected, int $old_attach ): bool {
		$settings = $this->elementor->widget_settings( $post_id, $widget_id );

		if ( null === $settings ) {
			return false;
		}

		$html = $this->elementor->rendered_image_html( $settings );

		if ( null === $html ) {
			return true;
		}

		if ( '' === trim( $html ) ) {
			$this->logger->warning( 'A repaired Elementor image renders nothing at all.', array( 'post_id' => $post_id ) );

			return false;
		}

		if ( '' !== $old_url && false !== strpos( $html, $old_url ) ) {
			return false;
		}

		if ( $old_attach > 0 && false !== strpos( $html, 'wp-image-' . $old_attach ) ) {
			return false;
		}

		$names_replacement = false !== strpos( $html, $new_url )
			|| ( $expected > 0 && false !== strpos( $html, 'wp-image-' . $expected ) );

		if ( ! $names_replacement ) {
			$this->logger->warning( 'A repaired Elementor image does not render the replacement.', array( 'post_id' => $post_id ) );
		}

		return $names_replacement;
	}

	/**
	 * One Image widget as discovery now reads it from the page, or null when it is not there.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $widget_id Widget id.
	 * @return \MediaFileFixer\Integrations\Elementor\ImageWidget|null
	 */
	protected function elementor_widget( int $post_id, string $widget_id ) {
		if ( '' === $widget_id ) {
			return null;
		}

		foreach ( $this->elementor->image_widgets( $this->elementor->elements( $post_id ) ) as $widget ) {
			if ( $widget->widget_id === $widget_id ) {
				return $widget;
			}
		}

		return null;
	}

	/**
	 * Whether the image elements a repair rewrote have stopped referencing the file it replaced.
	 *
	 * Scoped to the elements the repair touched, not to the whole page. A repair of one chosen
	 * location leaves the other locations alone on purpose — the issue stays open for them and the
	 * message counts them — so the old address being elsewhere on the page is expected. What must
	 * never happen is the *repaired* element still naming the old file in one of its other
	 * attributes, because the browser is free to load any of them.
	 *
	 * @param array<int, mixed> $changes Recorded changes.
	 * @return bool
	 */
	protected function replaced_values_gone( array $changes ): bool {
		$elements = array();

		foreach ( $changes as $change ) {
			$change    = (array) $change;
			$old       = (string) ( $change['old'] ?? '' );
			$new       = (string) ( $change['new'] ?? '' );
			$reference = $this->references->find( (int) ( $change['reference_id'] ?? 0 ) );

			// A location whose old and new values are the same was not really replaced.
			if ( null === $reference || '' === $old || $old === $new ) {
				continue;
			}

			$key = $this->element_key( $reference );

			if ( null === $key ) {
				// Not an image element: the single location is checked by `holds_change()`.
				continue;
			}

			if ( ! isset( $elements[ $key ] ) ) {
				$elements[ $key ] = array(
					'object_id' => (int) $reference->object_id,
					'locator'   => (array) $reference->field_path,
					'values'    => array(),
				);
			}

			$elements[ $key ]['values'][] = $old;
		}//end foreach

		foreach ( $elements as $element ) {
			$post = get_post( (int) $element['object_id'] );

			if ( ! $post instanceof \WP_Post ) {
				return false;
			}

			$remaining = $this->rewriter->still_referenced( (string) $post->post_content, $element['values'], $element['locator'] );

			if ( ! empty( $remaining ) ) {
				$this->logger->warning(
					'A repaired image still referenced the file it replaced.',
					array(
						'object_id' => (int) $element['object_id'],
						'remaining' => count( $remaining ),
					)
				);

				return false;
			}
		}//end foreach

		return true;
	}

	/**
	 * Whether one changed location really holds what the repair wrote.
	 *
	 * @param array<string, mixed> $change Recorded change.
	 * @return bool
	 */
	private function holds_change( array $change ): bool {
		$reference = $this->references->find( (int) ( $change['reference_id'] ?? 0 ) );
		$new_value = (string) ( $change['new'] ?? '' );

		if ( null === $reference || '' === $new_value ) {
			return false;
		}

		if ( $this->is_meta( $reference ) ) {
			return (string) get_post_meta( (int) $reference->object_id, (string) $reference->field, true ) === $new_value;
		}

		if ( $this->is_elementor( $reference ) ) {
			$widget = $this->elementor_widget( (int) $reference->object_id, $this->widget_id( $reference ) );

			return null !== $widget && $widget->url === $new_value;
		}

		$post = get_post( (int) $reference->object_id );

		if ( ! $post instanceof \WP_Post ) {
			return false;
		}

		if ( $this->rewriter->holds( (string) $post->post_content, $reference, $new_value ) ) {
			return true;
		}

		// The location may no longer exist, because rebuilding an image's responsive variants means
		// removing the stale ones. That is only acceptable if its element has stopped naming the old
		// file altogether.
		return array() === $this->rewriter->still_referenced(
			(string) $post->post_content,
			array( (string) ( $change['old'] ?? '' ) ),
			(array) $reference->field_path
		);
	}

	/**
	 * Whether every page a repair changed really holds the replacement now.
	 *
	 * The companion to "the old file is gone": a repair that only deleted things would satisfy that on
	 * its own, so the new address has to be there as well.
	 *
	 * @param array<int, mixed> $changes Recorded changes.
	 * @return bool
	 */
	protected function replacement_present( array $changes ): bool {
		$fields = array();

		foreach ( $changes as $change ) {
			$change    = (array) $change;
			$object_id = (int) ( $change['object_id'] ?? 0 );
			$field     = (string) ( $change['field'] ?? '' );
			$new       = (string) ( $change['new'] ?? '' );

			if ( $object_id < 1 || '' === $field || '' === $new ) {
				continue;
			}

			$fields[ $object_id . '|' . $field ][] = $new;
		}

		foreach ( $fields as $key => $values ) {
			list( $object_id, $field ) = explode( '|', (string) $key, 2 );

			if ( '_thumbnail_id' === $field ) {
				if ( ! in_array( (string) get_post_meta( (int) $object_id, $field, true ), $values, true ) ) {
					return false;
				}

				continue;
			}

			if ( ElementorDocument::DATA_META === $field ) {
				// Answered properly by `elementor_verified()`, which reads the widget rather than the
				// copy of the page Elementor regenerates — the copy would agree either way.
				continue;
			}

			$post = get_post( (int) $object_id );

			if ( ! $post instanceof \WP_Post || array() === $this->rewriter->still_referenced( (string) $post->post_content, $values ) ) {
				return false;
			}
		}//end foreach

		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Repair               $repair   Repair row.
	 * @param array<string, mixed> $snapshot Original values by field.
	 */
	public function revert( Repair $repair, array $snapshot ): void {
		$result   = (array) $repair->result;
		$changes  = isset( $result['changes'] ) && is_array( $result['changes'] )
			? $result['changes']
			: array( $result );
		$restored = array();

		foreach ( $changes as $change ) {
			$change    = (array) $change;
			$object_id = (int) ( $change['object_id'] ?? 0 );
			$field     = (string) ( $change['field'] ?? '' );

			if ( $object_id < 1 || '' === $field ) {
				continue;
			}

			$key      = FieldState::key( ObjectType::POST, $object_id, $field );
			$original = $snapshot[ $key ] ?? null;

			// Several changed occurrences can share one field; putting the whole field back once
			// restores all of them.
			if ( is_string( $original ) && ! isset( $restored[ $key ] ) ) {
				$restored[ $key ] = true;

				if ( '_thumbnail_id' === $field ) {
					update_post_meta( $object_id, $field, $original );
				} elseif ( ElementorDocument::DATA_META === $field ) {
					$this->restore_elementor( $object_id, $original );
				} else {
					$this->restore_content( $object_id, $original );
				}
			}

			// The location is a usage again.
			$reference_id = (int) ( $change['reference_id'] ?? 0 );

			if ( $reference_id > 0 ) {
				$this->references->activate( $reference_id );
			}
		}//end foreach

		if ( ! empty( $restored ) ) {
			$this->resources->recount_references( array( (int) ( $repair->resource_id ?? 0 ) ) );
		}
	}

	/**
	 * The usage locations this repair will change.
	 *
	 * Either every place that still uses the file (Repair All Locations) or the single one chosen on
	 * screen. Both come from the usage index, so a place the scanner never recorded is never touched.
	 *
	 * @param MediaResource $media   Resource.
	 * @param RepairRequest $request Request.
	 * @return Reference[]|\WP_Error
	 */
	protected function targets( MediaResource $media, RepairRequest $request ) {
		if ( ! $request->all_locations ) {
			$reference = $this->reference_of( $media, $request );

			return is_wp_error( $reference ) ? $reference : $this->repairable( $this->with_coupled( array( $reference ) ) );
		}

		$usages = $this->usages( (int) $media->id );

		if ( empty( $usages ) ) {
			return new \WP_Error( 'media_file_fixer_no_usage', __( 'This file is not used in any scanned content, so there is no location to change.', 'media-file-fixer' ) );
		}

		if ( count( $usages ) > self::MAX_USAGES ) {
			return new \WP_Error(
				'media_file_fixer_too_many_usages',
				sprintf(
					/* translators: %s: Largest number of locations one repair will change. */
					__( 'This file is used in more places than one repair can change safely (the limit is %s). Repair the locations a few at a time instead.', 'media-file-fixer' ),
					number_format_i18n( self::MAX_USAGES )
				)
			);
		}

		return $this->repairable( $this->with_coupled( $usages ) );
	}

	/**
	 * Drops locations whose content a page builder owns, which this plugin must not rewrite.
	 *
	 * Elementor and builders like it keep the page in their own storage and leave only a copy in
	 * `post_content`. Rewriting that copy takes the broken address out of everything a scan can see
	 * while the widget still names the deleted file, so the page stays broken and the issue is
	 * reported as fixed. Those locations are therefore not repairable at all: they are left exactly as
	 * they are, the issue stays open for them, and the plan says so.
	 *
	 * Locations in ordinary content are still repaired, so one Elementor page does not stop a file
	 * being repaired everywhere else it is used.
	 *
	 * @param Reference[] $targets Locations a repair would change.
	 * @return Reference[]|\WP_Error
	 */
	protected function repairable( array $targets ) {
		$keep          = array();
		$skipped       = array();
		$this->skipped = array();

		foreach ( $targets as $reference ) {
			// Only `post_content` can be a builder's generated copy. A featured image is a real meta
			// value, and a builder's own storage — an Elementor widget — is the source of truth and is
			// repaired through its own adapter, so neither is refused here.
			$builder = 'post_content' === (string) $reference->field
				? $this->builders->controlling( (int) $reference->object_id )
				: null;

			if ( null === $builder ) {
				$keep[] = $reference;
				continue;
			}

			$skipped[ $builder['key'] ]            = $builder;
			$this->skipped[ (int) $reference->id ] = $builder;
		}

		if ( ! empty( $keep ) ) {
			return $keep;
		}

		// Nothing left to repair: every place that uses this file is inside content a builder owns.
		$builder = reset( $skipped );

		return new \WP_Error(
			'media_file_fixer_builder_controlled',
			false === $builder
				? __( 'This file is not used in any content this plugin can repair.', 'media-file-fixer' )
				: $this->builders->reason( $builder )
		);
	}

	/**
	 * How many locations a builder owns among the targets, and which builder.
	 *
	 * @return array{count: int, builder: array{key: string, label: string, source: string}}|null
	 */
	protected function skipped_builder(): ?array {
		if ( empty( $this->skipped ) ) {
			return null;
		}

		return array(
			'count'   => count( $this->skipped ),
			'builder' => reset( $this->skipped ),
		);
	}

	/**
	 * The chosen locations plus the rest of the same image element.
	 *
	 * An `<img>` describes **one** image in several places at once: `src` and every `srcset`
	 * candidate. WordPress writes the generated sizes into `srcset`, so a single deleted attachment
	 * turns into several media files as far as the usage index is concerned — the original and one per
	 * size — each with its own issue.
	 *
	 * Repairing only the location that happens to belong to the issue being repaired would leave the
	 * other addresses in the *same tag* pointing at files that are gone. The browser is free to choose
	 * any of them, so the image still breaks, while the issue is reported as repaired. The repair
	 * therefore takes the whole element: every address in it is part of the one thing being replaced.
	 *
	 * Only `src` and `srcset` of the same element are added, and only locations the scanner recorded.
	 * A link to the file elsewhere on the page, or a second image, is a different location and is left
	 * alone unless it was chosen too.
	 *
	 * @param Reference[] $chosen Locations the request selected.
	 * @return Reference[]
	 */
	protected function with_coupled( array $chosen ): array {
		$elements = array();

		foreach ( $chosen as $reference ) {
			$key = $this->element_key( $reference );

			if ( null !== $key ) {
				$elements[ $key ] = (int) $reference->object_id;
			}
		}

		if ( empty( $elements ) ) {
			return $chosen;
		}

		$selected = array();

		foreach ( $chosen as $reference ) {
			$selected[ (int) $reference->id ] = $reference;
		}

		foreach ( array_unique( array_values( $elements ) ) as $object_id ) {
			foreach ( $this->references->for_object( ObjectType::POST, $object_id ) as $sibling ) {
				$key = $this->element_key( $sibling );

				if ( null === $key || ! isset( $elements[ $key ] ) || isset( $selected[ (int) $sibling->id ] ) ) {
					continue;
				}

				if ( ReferenceType::USAGE !== (string) $sibling->reference_type ) {
					continue;
				}

				$selected[ (int) $sibling->id ] = $sibling;
			}
		}

		return array_values( $selected );
	}

	/**
	 * How many **locations** a set of references is, as a person counts them.
	 *
	 * One `<img>` is one location however many addresses it holds internally. WordPress puts the
	 * original in `src` and each generated size in `srcset`, so an image the person sees once is five
	 * or six references in the usage index — and reporting "All 80 locations now point at the new
	 * file" for 16 images is not a number anyone can check against the page. The references stay as
	 * they are (a repair needs every one of them, and undo needs them individually); only the counting
	 * changes.
	 *
	 * @param Reference[] $references References.
	 * @return int
	 */
	protected function locations_count( array $references ): int {
		return LocationKey::count( $references );
	}

	/**
	 * One entry per location, for the plan and the change list a person reads.
	 *
	 * Several references in the same image collapse into the entry for that image, described by the
	 * address the browser actually loads (`src`) where there is one.
	 *
	 * @param Reference[]                                           $references  References.
	 * @param array{url: string, attachment_id: int, label: string} $replacement Replacement.
	 * @return array<int, array<string, mixed>>
	 */
	protected function location_items( array $references, array $replacement ): array {
		$items = array();

		foreach ( $references as $reference ) {
			$key  = LocationKey::for_reference( $reference );
			$path = (array) $reference->field_path;
			$item = array(
				'reference_id' => (int) $reference->id,
				'location'     => $this->describe_location( $reference ),
				'old'          => (string) $reference->raw_value,
				'new'          => $this->new_stored_value( $reference, $replacement ),
				'url'          => $replacement['url'],
			);

			if ( ! isset( $items[ $key ] ) ) {
				$items[ $key ] = $item;
				continue;
			}

			// Prefer the address the browser loads, so the line a person reads is the one they can see.
			if ( 'src' === ( $path['attr'] ?? '' ) ) {
				$items[ $key ] = $item;
			}
		}//end foreach

		return array_values( $items );
	}

	/**
	 * Identifier of the image element a reference sits in, or null when it is not one.
	 *
	 * Built from the location the scanner recorded: the content item, the field, the block, and the
	 * tag with its position inside that block. Only `img` `src` and `srcset` count — they are the only
	 * attributes that describe the same single image.
	 *
	 * @param Reference $reference Reference.
	 * @return string|null
	 */
	protected function element_key( Reference $reference ): ?string {
		return LocationKey::element( $reference );
	}

	/**
	 * Works out the new value of every field a repair would write, without writing anything.
	 *
	 * Occurrences that share a field are rewritten one after another on the same value, so a page
	 * that uses the file three times ends up with one new `post_content` holding all three changes.
	 * Any location that can no longer be placed exactly fails the whole set: a repair of several
	 * places is all or nothing.
	 *
	 * @param Reference[]                                           $targets     Locations to change.
	 * @param array{url: string, attachment_id: int, label: string} $replacement Replacement.
	 * @param MediaResource|null                                    $media       Resource being repaired.
	 * @return array<string, array{object_id: int, field: string, before: string, after: string, meta: bool}>|\WP_Error
	 */
	protected function plan_changes( array $targets, array $replacement, ?MediaResource $media = null ) {
		$fields = array();
		$trees  = array();

		foreach ( $targets as $reference ) {
			$object_id = (int) $reference->object_id;
			$field     = (string) $reference->field;
			$key       = FieldState::key( ObjectType::POST, $object_id, $field );
			$new_value = $this->new_stored_value( $reference, $replacement );

			if ( ! get_post( $object_id ) instanceof \WP_Post ) {
				return new \WP_Error( 'media_file_fixer_content_missing', __( 'The content this file is used in no longer exists.', 'media-file-fixer' ) );
			}

			if ( $this->is_meta( $reference ) ) {
				$fields[ $key ] = array(
					'object_id' => $object_id,
					'field'     => $field,
					'before'    => (string) $this->current_value( $reference ),
					'after'     => $new_value,
					'kind'      => self::STORAGE_META,
				);

				continue;
			}

			if ( $this->is_elementor( $reference ) ) {
				if ( ! isset( $fields[ $key ] ) ) {
					$current        = (string) $this->current_value( $reference );
					$trees[ $key ]  = $this->elementor->decode( $current );
					$fields[ $key ] = array(
						'object_id' => $object_id,
						'field'     => $field,
						'before'    => $current,
						'after'     => $current,
						'kind'      => self::STORAGE_ELEMENTOR,
					);
				}

				// Never string surgery on builder JSON: the tree is changed in place, so every other
				// widget and every unrelated setting survives untouched. Several widgets in one page
				// accumulate on the same tree, which is what makes repairing them atomic.
				$retargeted = $this->elementor->retarget( $trees[ $key ], $this->widget_id( $reference ), (int) $replacement['attachment_id'], $new_value );

				if ( is_wp_error( $retargeted ) ) {
					return $retargeted;
				}

				$trees[ $key ] = $retargeted;

				continue;
			}//end if

			if ( ! isset( $fields[ $key ] ) ) {
				$current        = (string) $this->current_value( $reference );
				$fields[ $key ] = array(
					'object_id' => $object_id,
					'field'     => $field,
					'before'    => $current,
					'after'     => $current,
					'kind'      => self::STORAGE_CONTENT,
				);
			}

			$rewritten = $this->rewriter->replace( $fields[ $key ]['after'], $reference, $new_value );

			if ( is_wp_error( $rewritten ) ) {
				return $rewritten;
			}

			$fields[ $key ]['after'] = $rewritten;
		}//end foreach

		foreach ( $trees as $key => $tree ) {
			$fields[ $key ]['after'] = $this->elementor->encode( $tree );

			if ( $fields[ $key ]['after'] === $fields[ $key ]['before'] ) {
				return new \WP_Error( 'media_file_fixer_nothing_to_change', __( 'This Elementor image already points at that file.', 'media-file-fixer' ) );
			}
		}

		return $this->align_markup( $fields, $targets, $replacement, $media );
	}

	/**
	 * Elementor's own id for the widget a reference points at.
	 *
	 * @param Reference $reference Reference.
	 * @return string
	 */
	protected function widget_id( Reference $reference ): string {
		$path = (array) $reference->field_path;

		return isset( $path['widget'] ) ? (string) $path['widget'] : '';
	}

	/**
	 * Brings the rest of a repaired image's markup in line with the file it now points at.
	 *
	 * Replacing the addresses makes the page load again; it does not make the stored image *correct*.
	 * The element still says which attachment it is (`class="wp-image-123"`), still carries the
	 * responsive variants and dimensions WordPress worked out for the old file, and the block still
	 * names the old attachment. Left alone, the editor opens a block whose image no longer exists and
	 * WordPress cannot rebuild the variants, because the attachment it is told to read is gone.
	 *
	 * So once the addresses are right, the attachment the markup claims is corrected and the values
	 * WordPress derives from it are dropped, for the elements this repair has just written. Core
	 * rebuilds them from the replacement on the next render — the same code that wrote them
	 * originally, so the outcome is whatever WordPress itself would have produced.
	 *
	 * This never changes an element the repair did not touch: an element qualifies only by holding the
	 * exact address just written *and* still claiming the old attachment.
	 *
	 * @param array<string, array{object_id: int, field: string, before: string, after: string, meta: bool}> $fields      Planned field values.
	 * @param Reference[]                                                                                    $targets     Locations being changed.
	 * @param array{url: string, attachment_id: int, label: string}                                          $replacement Replacement.
	 * @param MediaResource|null                                                                             $media       Resource being repaired.
	 * @return array<string, array{object_id: int, field: string, before: string, after: string, meta: bool}>
	 */
	protected function align_markup( array $fields, array $targets, array $replacement, ?MediaResource $media ) {
		$new_attachment = (int) $replacement['attachment_id'];
		$new_url        = (string) $replacement['url'];

		if ( $new_attachment < 1 || '' === $new_url ) {
			// Nothing to point the markup at (a plain address fix); the addresses are all there is.
			return $fields;
		}

		foreach ( $fields as $key => $change ) {
			// Only stored HTML carries the attributes WordPress derives from an attachment. A featured
			// image is an id, and Elementor rebuilds its own markup from the widget on every render.
			if ( self::STORAGE_CONTENT !== $change['kind'] || $change['before'] === $change['after'] ) {
				continue;
			}

			$old_attachment = $this->claimed_attachment( $targets, (int) $change['object_id'], (string) $change['field'], $media );

			if ( $old_attachment < 1 || $old_attachment === $new_attachment ) {
				continue;
			}

			$elements = $this->markup->retarget_elements( (string) $change['after'], $new_url, $old_attachment, $new_attachment );

			if ( $elements['elements'] < 1 ) {
				continue;
			}

			$blocks = $this->markup->retarget_block_ids( $elements['content'], $old_attachment, $new_attachment );

			$fields[ $key ]['after'] = $blocks['content'];
		}//end foreach

		return $fields;
	}

	/**
	 * Which attachment the markup at a location still claims to show.
	 *
	 * Taken from what the scanner recorded at the location itself (`wp-image-123`, a block's `id`),
	 * because a deleted attachment leaves no trace on the media file row — the file is all that is
	 * left of it. The resource's own attachment is the fallback for a file that is still in the
	 * Media Library.
	 *
	 * @param Reference[]        $targets   Locations being changed.
	 * @param int                $object_id Content item.
	 * @param string             $field     Field.
	 * @param MediaResource|null $media     Resource being repaired.
	 * @return int
	 */
	protected function claimed_attachment( array $targets, int $object_id, string $field, ?MediaResource $media ): int {
		foreach ( $targets as $reference ) {
			if ( (int) $reference->object_id !== $object_id || (string) $reference->field !== $field ) {
				continue;
			}

			if ( null !== $this->element_key( $reference ) && (int) $reference->attachment_id > 0 ) {
				return (int) $reference->attachment_id;
			}
		}

		return null === $media ? 0 : (int) $media->attachment_id;
	}

	/**
	 * Writes every planned field, putting them all back if any one of them will not stay written.
	 *
	 * @param array<string, array{object_id: int, field: string, before: string, after: string, meta: bool}> $planned Planned field values.
	 * @return true|\WP_Error
	 */
	protected function write_all( array $planned ) {
		$done = array();

		foreach ( $planned as $change ) {
			$written = $this->write_field( $change );

			if ( is_wp_error( $written ) ) {
				$this->undo_writes( $done );

				return $written;
			}

			$done[] = $change;
		}

		return true;
	}

	/**
	 * Puts already-written fields back after a later one failed, so the repair changes nothing.
	 *
	 * @param array<int, array{object_id: int, field: string, before: string, after: string, meta: bool}> $done Fields already written.
	 * @return void
	 */
	protected function undo_writes( array $done ): void {
		foreach ( array_reverse( $done ) as $change ) {
			if ( self::STORAGE_META === $change['kind'] ) {
				update_post_meta( (int) $change['object_id'], (string) $change['field'], (string) $change['before'] );

				continue;
			}

			if ( self::STORAGE_ELEMENTOR === $change['kind'] ) {
				$this->restore_elementor( (int) $change['object_id'], (string) $change['before'] );

				continue;
			}

			$this->restore_content( (int) $change['object_id'], (string) $change['before'] );
		}
	}

	/**
	 * Writes one planned field, whichever kind of storage it lives in.
	 *
	 * @param array{object_id: int, field: string, before: string, after: string, kind: string} $change Planned change.
	 * @return true|\WP_Error
	 */
	protected function write_field( array $change ) {
		if ( self::STORAGE_META === $change['kind'] ) {
			return $this->write_meta( (int) $change['object_id'], (string) $change['field'], (string) $change['after'] );
		}

		if ( self::STORAGE_ELEMENTOR === $change['kind'] ) {
			return $this->write_elementor( (int) $change['object_id'], (string) $change['after'] );
		}

		return $this->write_content( (int) $change['object_id'], (string) $change['before'], (string) $change['after'] );
	}

	/**
	 * Writes an Elementor page's own storage and brings what Elementor derives from it back in line.
	 *
	 * @param int    $object_id Post ID.
	 * @param string $json      Elementor data to store.
	 * @return true|\WP_Error
	 */
	protected function write_elementor( int $object_id, string $json ) {
		$saved = $this->elementor->save( $object_id, $json );

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		// The plain-text copy in `post_content` and the generated CSS both describe the old file until
		// Elementor rewrites them, so they are rewritten now rather than left to the next save.
		$this->elementor->refresh_generated( $object_id );

		return true;
	}

	/**
	 * Puts an Elementor page's own storage back as it was.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $json    Elementor data as it was.
	 * @return void
	 */
	protected function restore_elementor( int $post_id, string $json ): void {
		$restored = $this->elementor->save( $post_id, $json );

		if ( is_wp_error( $restored ) ) {
			$this->logger->error(
				'Elementor data could not be put back after a repair.',
				array(
					'post_id' => $post_id,
					'code'    => $restored->get_error_code(),
				)
			);

			return;
		}

		$this->elementor->refresh_generated( $post_id );
	}

	/**
	 * Writes a featured image (a meta value, not content).
	 *
	 * @param int    $object_id Post ID.
	 * @param string $field     Meta key.
	 * @param string $new_value Value to store.
	 * @return true|\WP_Error
	 */
	protected function write_meta( int $object_id, string $field, string $new_value ) {
		update_post_meta( $object_id, $field, $new_value );

		return (string) get_post_meta( $object_id, $field, true ) === $new_value
			? true
			: new \WP_Error( 'media_file_fixer_not_saved', __( 'The featured image could not be changed.', 'media-file-fixer' ) );
	}

	/**
	 * Saves rewritten content and checks that nothing else moved.
	 *
	 * @param int    $object_id Post ID.
	 * @param string $before    Content as it was.
	 * @param string $after     Content to store.
	 * @return true|\WP_Error
	 */
	protected function write_content( int $object_id, string $before, string $after ) {
		$saved = wp_update_post(
			array(
				'ID'           => $object_id,
				'post_content' => $after,
			),
			true
		);

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		clean_post_cache( $object_id );
		$stored = get_post( $object_id );

		// Saving runs WordPress's content filters; anything but our exact change is put straight back.
		if ( ! $stored instanceof \WP_Post || (string) $stored->post_content !== $after ) {
			$this->restore_content( $object_id, $before );

			return new \WP_Error( 'media_file_fixer_content_filtered', __( 'Saving the content changed more than this repair intended, so it was put back exactly as it was.', 'media-file-fixer' ) );
		}

		return true;
	}

	/**
	 * Puts stored content back byte for byte.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $content Content as it was.
	 * @return void
	 */
	protected function restore_content( int $post_id, string $content ): void {
		try {
			$this->content->restore_post_content( $post_id, $content );
		} catch ( \Throwable $exception ) {
			$this->logger->error(
				'Content could not be put back after a repair.',
				array(
					'post_id'   => $post_id,
					'exception' => get_class( $exception ),
				)
			);
		}
	}

	/**
	 * Active usage references of a resource.
	 *
	 * @param int $resource_id Resource ID.
	 * @return Reference[]
	 */
	protected function usages( int $resource_id ): array {
		// Every usage, not a screenful. Repairing "all locations" has to mean all of them: stopping at
		// a page size would leave the rest pointing at the broken file while the repair reported
		// success for "all" of them. One past the ceiling, so the caller can tell there are too many.
		$all   = array();
		$page  = 200;
		$taken = 0;

		while ( $taken <= self::MAX_USAGES ) {
			$batch  = $this->references->for_resource( $resource_id, $page, $taken, true, ReferenceType::USAGE );
			$found  = count( $batch );
			$all    = array_merge( $all, $batch );
			$taken += $found;

			if ( $found < $page ) {
				break;
			}
		}

		return $all;
	}

	/**
	 * The usage location a request selected, or the only one there is.
	 *
	 * @param MediaResource $media   Resource.
	 * @param RepairRequest $request Request.
	 * @return Reference|\WP_Error
	 */
	protected function reference_of( MediaResource $media, RepairRequest $request ) {
		$usages = $this->usages( (int) $media->id );

		if ( empty( $usages ) ) {
			return new \WP_Error( 'media_file_fixer_no_usage', __( 'This file is not used in any scanned content, so there is no location to change.', 'media-file-fixer' ) );
		}

		if ( $request->reference_id > 0 ) {
			foreach ( $usages as $usage ) {
				if ( (int) $usage->id === $request->reference_id ) {
					return $usage;
				}
			}

			return new \WP_Error( 'media_file_fixer_unknown_usage', __( 'That location is not one of the places this file is used.', 'media-file-fixer' ) );
		}

		if ( count( $usages ) > 1 ) {
			return new \WP_Error( 'media_file_fixer_choose_usage', __( 'This file is used in more than one place. Choose which one to change.', 'media-file-fixer' ) );
		}

		return $usages[0];
	}

	/**
	 * Whether a reference lives in post meta (the featured image) rather than in content.
	 *
	 * @param Reference $reference Reference.
	 * @return bool
	 */
	protected function is_meta( Reference $reference ): bool {
		return '_thumbnail_id' === (string) $reference->field;
	}

	/**
	 * Whether a reference is an Elementor Image widget in a page's own storage.
	 *
	 * @param Reference $reference Reference.
	 * @return bool
	 */
	protected function is_elementor( Reference $reference ): bool {
		return ImageWidgetProvider::SOURCE === (string) $reference->source
			&& ElementorDocument::DATA_META === (string) $reference->field;
	}

	/**
	 * The value that will be stored at the location (a URL, or an attachment ID for featured images).
	 *
	 * @param Reference                                             $reference   Reference.
	 * @param array{url: string, attachment_id: int, label: string} $replacement Replacement.
	 * @return string
	 */
	protected function new_stored_value( Reference $reference, array $replacement ): string {
		return $this->is_meta( $reference ) ? (string) $replacement['attachment_id'] : $replacement['url'];
	}

	/**
	 * The value stored at a location right now (used as the snapshot).
	 *
	 * @param Reference $reference Reference.
	 * @return string
	 */
	protected function current_value( Reference $reference ): string {
		if ( $this->is_meta( $reference ) ) {
			return (string) get_post_meta( (int) $reference->object_id, (string) $reference->field, true );
		}

		if ( $this->is_elementor( $reference ) ) {
			// The raw JSON, so the snapshot and a later rollback compare byte for byte.
			return $this->elementor->raw( (int) $reference->object_id );
		}

		$post = get_post( (int) $reference->object_id );

		return $post instanceof \WP_Post ? (string) $post->post_content : '';
	}

	/**
	 * Whether a replacement may stand in for the file being repaired.
	 *
	 * Images replace images, documents replace documents, and only file types WordPress itself
	 * allows are accepted.
	 *
	 * @param MediaResource $media Resource being repaired.
	 * @param string        $url   Replacement URL.
	 * @return true|\WP_Error
	 */
	protected function compatible( MediaResource $media, string $url ) {
		// One rule, shared with the candidate matcher, so a suggestion can never be something this
		// repair would then refuse (ReplacementRules).
		return ReplacementRules::compatible( (string) $media->media_type, wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
	}

	/**
	 * Records the replacement as a known resource so its own health is checked.
	 *
	 * @param array{url: string, attachment_id: int, label: string} $replacement Replacement.
	 * @return int Resource ID, or 0 when it could not be recorded.
	 */
	protected function register_replacement( array $replacement ): int {
		$normalized = $this->normalizer->normalize( $replacement['url'] );

		if ( null === $normalized ) {
			return 0;
		}

		$name      = wp_basename( (string) wp_parse_url( $replacement['url'], PHP_URL_PATH ) );
		$extension = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );

		try {
			return $this->resources->upsert(
				ResourceIdentity::from_url( $normalized ),
				0,
				array_filter(
					array(
						'file_name'     => $name,
						'media_type'    => MediaTypes::from_extension( $extension ) ?? MediaTypes::OTHER,
						'attachment_id' => $replacement['attachment_id'] > 0 ? $replacement['attachment_id'] : null,
					),
					static function ( $value ): bool {
						return null !== $value;
					}
				)
			);
		} catch ( \Throwable $exception ) {
			$this->logger->warning( 'The replacement file could not be recorded.', array( 'exception' => get_class( $exception ) ) );

			return 0;
		}
	}

	/**
	 * Human description of where a reference sits.
	 *
	 * @param Reference $reference Reference.
	 * @return string
	 */
	protected function describe_location( Reference $reference ): string {
		$post  = get_post( (int) $reference->object_id );
		$title = $post instanceof \WP_Post ? trim( wp_strip_all_tags( $post->post_title ) ) : '';
		$title = '' === $title ? sprintf( /* translators: %d: Content ID. */ __( 'Item #%d', 'media-file-fixer' ), (int) $reference->object_id ) : $title;
		$where = \MediaFileFixer\Usage\UsageLabels::source_label( (string) $reference->source, (string) $reference->provider );
		$place = \MediaFileFixer\Usage\UsageLabels::occurrence_label( (array) $reference->field_path, (string) $reference->source );

		return '' === $place ? $title . ' · ' . $where : $title . ' · ' . $where . ' · ' . $place;
	}

	/**
	 * Message shown after a successful change.
	 *
	 * @param RepairPlan $plan    Plan.
	 * @param int        $changed How many locations were changed.
	 * @return string
	 */
	protected function success_message( RepairPlan $plan, int $changed = 1 ): string {
		unset( $plan );

		if ( $changed > 1 ) {
			return sprintf(
				/* translators: %s: Number of usage locations that were repaired. */
				_n( '%s location now points at the new file.', 'All %s locations now point at the new file.', $changed, 'media-file-fixer' ),
				number_format_i18n( $changed )
			);
		}

		return __( 'The selected location now points at the new file.', 'media-file-fixer' );
	}

	/**
	 * A failed outcome that changed nothing.
	 *
	 * @param string $message Reason.
	 * @return RepairOutcome
	 */
	protected function failure( string $message ): RepairOutcome {
		return new RepairOutcome( RepairStatus::FAILED, VerificationStatus::FAILED, $message, 0, 1 );
	}
}
