<?php
/**
 * Reading and writing an Elementor page's own storage.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Integrations\Elementor;

use MediaFileFixer\Contracts\LoggerInterface;

defined( 'ABSPATH' ) || exit;

/**
 * The one place that touches `_elementor_data`.
 *
 * Elementor does not keep the page in `post_content`. The page lives in the `_elementor_data` post
 * meta — a JSON tree of sections, columns, containers and widgets — and Elementor renders from that
 * on every request. Whatever sits in `post_content` is a copy it rewrites whenever the page is
 * saved.
 *
 * That is why rewriting `post_content` looked like a repair and was not: the broken address vanished
 * from everything a scan could see while the widget went on naming the deleted file. Repairing an
 * Elementor image means changing the widget, in the tree, where Elementor will read it.
 *
 * Doing that safely means never treating the stored JSON as text. The tree is decoded, the one
 * widget is changed in place, and the tree is encoded again — so every other widget and every
 * unrelated setting comes back out byte for byte as it went in. There is no string replacement
 * anywhere in this class, which is what CLAUDE.md principle 3 requires of builder data.
 *
 * Elementor's own APIs are used when Elementor is loaded (`Document::update_json_meta()` to write,
 * `Db::save_plain_text()` to regenerate the copy, `Files_Manager::clear_cache()` to drop the
 * generated CSS, `Group_Control_Image_Size` to render). Each one is optional: the class falls back to
 * plain post meta so that reading and repairing still behave predictably if Elementor is not
 * available in the request, and the write is verified by reading it back either way.
 */
class ElementorDocument {

	/**
	 * Where Elementor keeps the page.
	 */
	const DATA_META = '_elementor_data';

	/**
	 * Meta that says the page is built with Elementor.
	 */
	const MODE_META = '_elementor_edit_mode';

	/**
	 * Deepest tree this class will walk, so corrupt or hostile data cannot recurse without end.
	 */
	const MAX_DEPTH = 32;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Whether Elementor is rendering this site.
	 *
	 * @var bool
	 */
	private $active;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger.
	 * @param bool|null       $active Whether Elementor is rendering this site; null works it out.
	 */
	public function __construct( LoggerInterface $logger, ?bool $active = null ) {
		$this->logger = $logger;
		$this->active = null === $active ? self::elementor_loaded() : $active;
	}

	/**
	 * Whether Elementor is rendering this site, and therefore whether its data is live.
	 *
	 * An injected fact rather than a global reach: the container works it out from Elementor's own
	 * constant, and anything that needs to reason about a site where Elementor is *not* running — a
	 * test, a migration tool — says so instead of manipulating constants.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return $this->active;
	}

	/**
	 * Whether Elementor's plugin is loaded in this request.
	 *
	 * @return bool
	 */
	public static function elementor_loaded(): bool {
		return defined( 'ELEMENTOR_VERSION' );
	}

	/**
	 * Whether a post is built with Elementor.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public function is_elementor_page( int $post_id ): bool {
		return $post_id > 0 && 'builder' === (string) get_post_meta( $post_id, self::MODE_META, true );
	}

	/**
	 * The stored JSON of a page's Elementor data, exactly as it sits in the database.
	 *
	 * This is the value a snapshot records and a rollback compares against, so it is deliberately the
	 * raw string and not a decoded tree.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public function raw( int $post_id ): string {
		if ( $post_id < 1 ) {
			return '';
		}

		$stored = get_post_meta( $post_id, self::DATA_META, true );

		return is_string( $stored ) ? $stored : '';
	}

	/**
	 * The element tree of a page, or an empty list when there is none or it cannot be read.
	 *
	 * @param int $post_id Post ID.
	 * @return array<int, mixed>
	 */
	public function elements( int $post_id ): array {
		return $this->decode( $this->raw( $post_id ) );
	}

	/**
	 * Decodes stored Elementor JSON.
	 *
	 * @param string $json Stored JSON.
	 * @return array<int, mixed>
	 */
	public function decode( string $json ): array {
		if ( '' === trim( $json ) ) {
			return array();
		}

		$decoded = json_decode( $json, true );

		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Encodes an element tree the way Elementor stores it.
	 *
	 * @param array<int, mixed> $elements Element tree.
	 * @return string
	 */
	public function encode( array $elements ): string {
		return (string) wp_json_encode( $elements );
	}

	/**
	 * Every Image widget in a tree, in the order they appear.
	 *
	 * Recurses through whatever holds children — `section`/`column` on older pages, `container` on
	 * newer ones, and any nesting of them — because the shape of the tree is Elementor's business and
	 * only the widgets matter here.
	 *
	 * A widget with no address is skipped: Elementor renders nothing for it (`render()` returns early
	 * on an empty `image.url`), so there is no image to report. A widget with no id of its own is
	 * skipped too, because it could not be found again reliably in order to repair it — the generated
	 * `post_content` copy still keeps such an image discovered and reported.
	 *
	 * @param array<int, mixed> $elements Element tree.
	 * @return ImageWidget[]
	 */
	public function image_widgets( array $elements ): array {
		$found = array();

		$this->walk(
			$elements,
			'',
			0,
			function ( array $element, string $path ) use ( &$found ): void {
				$widget = $this->read_image_widget( $element, $path );

				if ( null !== $widget ) {
					$found[] = $widget;
				}
			}
		);

		return $found;
	}

	/**
	 * The Image widget an element describes, or null when it is not one.
	 *
	 * @param array<string, mixed> $element Element.
	 * @param string               $path    Position in the tree.
	 * @return ImageWidget|null
	 */
	private function read_image_widget( array $element, string $path ): ?ImageWidget {
		if ( ! $this->is_image_widget( $element ) ) {
			return null;
		}

		$settings = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();
		$image    = isset( $settings['image'] ) && is_array( $settings['image'] ) ? $settings['image'] : array();
		$url      = isset( $image['url'] ) && is_scalar( $image['url'] ) ? trim( (string) $image['url'] ) : '';
		$widget   = isset( $element['id'] ) && is_scalar( $element['id'] ) ? trim( (string) $element['id'] ) : '';

		if ( '' === $url || '' === $widget ) {
			return null;
		}

		return new ImageWidget(
			$widget,
			$path,
			$url,
			isset( $image['id'] ) && is_numeric( $image['id'] ) ? (int) $image['id'] : 0,
			isset( $settings['image_size'] ) && is_scalar( $settings['image_size'] ) ? (string) $settings['image_size'] : ''
		);
	}

	/**
	 * Whether an element is an Image widget.
	 *
	 * Deliberately narrow. Free 1.0 supports the Image widget and nothing else: background images,
	 * galleries, carousels, custom CSS and every other Elementor media setting are stored differently
	 * and have not been verified, so this plugin does not claim to repair them.
	 *
	 * @param array<string, mixed> $element Element.
	 * @return bool
	 */
	private function is_image_widget( array $element ): bool {
		return 'widget' === ( isset( $element['elType'] ) ? (string) $element['elType'] : '' )
			&& 'image' === ( isset( $element['widgetType'] ) ? (string) $element['widgetType'] : '' );
	}

	/**
	 * Walks a tree, calling back for every element with its path.
	 *
	 * @param array<int, mixed> $elements Elements.
	 * @param string            $prefix   Path of the parent.
	 * @param int               $depth    Current depth.
	 * @param callable          $callback Receives (array $element, string $path).
	 * @return void
	 */
	private function walk( array $elements, string $prefix, int $depth, callable $callback ): void {
		if ( $depth > self::MAX_DEPTH ) {
			return;
		}

		foreach ( $elements as $index => $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			$path = '' === $prefix ? (string) $index : $prefix . '.' . $index;

			$callback( $element, $path );

			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$this->walk( $element['elements'], $path . '.elements', $depth + 1, $callback );
			}
		}
	}

	/**
	 * A copy of the tree with one Image widget pointed at a different file.
	 *
	 * The widget is found by Elementor's own id, and exactly one widget must carry it: a tree with
	 * duplicate ids (which a broken import can produce) is refused rather than guessed at, exactly as
	 * a content repair refuses an occurrence it cannot place.
	 *
	 * Only `settings.image.url` and `settings.image.id` are written. Every other setting of that
	 * widget — alignment, spacing, link, caption, hover animation — and every other widget in the
	 * page are left untouched, because the tree is rebuilt from the decoded original rather than
	 * edited as text.
	 *
	 * @param array<int, mixed> $elements      Element tree.
	 * @param string            $widget_id     Widget to change.
	 * @param int               $attachment_id Replacement attachment.
	 * @param string            $url           Replacement address.
	 * @return array<int, mixed>|\WP_Error
	 */
	public function retarget( array $elements, string $widget_id, int $attachment_id, string $url ) {
		if ( '' === $widget_id || '' === $url ) {
			return new \WP_Error( 'media_file_fixer_elementor_no_target', __( 'This Elementor image could not be identified, so nothing was changed.', 'media-file-fixer' ) );
		}

		$matches = 0;
		$updated = $this->retarget_in( $elements, $widget_id, $attachment_id, $url, 0, $matches );

		if ( 1 !== $matches ) {
			return new \WP_Error(
				'media_file_fixer_elementor_not_found',
				0 === $matches
					? __( 'This Elementor image is no longer in the page where it was found. Scan again and try once more.', 'media-file-fixer' )
					: __( 'The page holds more than one Elementor widget with the same identifier, so this image cannot be changed safely. Re-save the page in Elementor and scan again.', 'media-file-fixer' )
			);
		}

		return $updated;
	}

	/**
	 * Recursive half of `retarget()`.
	 *
	 * @param array<int, mixed> $elements      Elements.
	 * @param string            $widget_id     Widget to change.
	 * @param int               $attachment_id Replacement attachment.
	 * @param string            $url           Replacement address.
	 * @param int               $depth         Current depth.
	 * @param int               $matches       Running count of widgets changed.
	 * @return array<int, mixed>
	 */
	private function retarget_in( array $elements, string $widget_id, int $attachment_id, string $url, int $depth, int &$matches ): array {
		if ( $depth > self::MAX_DEPTH ) {
			return $elements;
		}

		foreach ( $elements as $index => $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( $this->is_image_widget( $element ) && (string) ( $element['id'] ?? '' ) === $widget_id ) {
				++$matches;

				$elements[ $index ]['settings']['image']['url'] = $url;
				// Elementor writes an empty string, not a zero, when a widget names no attachment —
				// and `get_attachment_image_html()` then renders the address itself.
				$elements[ $index ]['settings']['image']['id'] = $attachment_id > 0 ? $attachment_id : '';
			}

			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$elements[ $index ]['elements'] = $this->retarget_in( $element['elements'], $widget_id, $attachment_id, $url, $depth + 1, $matches );
			}
		}

		return $elements;
	}

	/**
	 * Saves Elementor data and makes sure the page really holds it.
	 *
	 * Written through Elementor's own `Document::update_json_meta()` where Elementor is loaded, which
	 * is the API that handles the slashing WordPress would otherwise strip. The stored value is then
	 * read back and compared with what was meant to be written, so a repair never reports success on
	 * a save that did not land.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $json    JSON to store.
	 * @return true|\WP_Error
	 */
	public function save( int $post_id, string $json ) {
		if ( $post_id < 1 || '' === $json ) {
			return new \WP_Error( 'media_file_fixer_elementor_not_saved', __( 'The Elementor page could not be changed.', 'media-file-fixer' ) );
		}

		$document = $this->document( $post_id );
		$elements = $this->decode( $json );

		if ( null !== $document && ! empty( $elements ) ) {
			$document->update_json_meta( self::DATA_META, $elements );
		} else {
			// `wp_slash` for the same reason Elementor does it: `update_post_meta` unslashes.
			update_post_meta( $post_id, self::DATA_META, wp_slash( $json ) );
		}

		clean_post_cache( $post_id );

		if ( $this->raw( $post_id ) !== $json ) {
			return new \WP_Error( 'media_file_fixer_elementor_not_saved', __( 'The Elementor page did not keep the change, so nothing was repaired.', 'media-file-fixer' ) );
		}

		return true;
	}

	/**
	 * Brings everything Elementor derives from the page back in line with it.
	 *
	 * Two things are generated from `_elementor_data` and would otherwise still describe the old
	 * file: the plain-text copy in `post_content`, and the per-page CSS Elementor writes to the
	 * uploads folder. Both are regenerated through Elementor's own APIs, so the result is whatever
	 * Elementor itself would have produced on a save.
	 *
	 * Best effort by design: the repair has already been verified against the widget by the time this
	 * runs, and a cache that cannot be dropped must not turn a good repair into a failure. Elementor
	 * rebuilds both on its next save in any case.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function refresh_generated( int $post_id ): void {
		if ( $post_id < 1 || ! $this->is_active() ) {
			return;
		}

		try {
			$plugin = $this->plugin();

			if ( null !== $plugin && isset( $plugin->db ) && method_exists( $plugin->db, 'save_plain_text' ) ) {
				$plugin->db->save_plain_text( $post_id );
				clean_post_cache( $post_id );
			}

			if ( null !== $plugin && isset( $plugin->files_manager ) && method_exists( $plugin->files_manager, 'clear_cache' ) ) {
				$plugin->files_manager->clear_cache();
			}
		} catch ( \Throwable $exception ) {
			$this->logger->warning(
				'Elementor generated data could not be refreshed after a repair.',
				array(
					'post_id'   => $post_id,
					'exception' => get_class( $exception ),
				)
			);
		}
	}

	/**
	 * The `<img>` Elementor would render for a widget, or null when it cannot be worked out.
	 *
	 * This is not an imitation of the front end: it is the same static method the Image widget's
	 * `render()` calls (`Group_Control_Image_Size::get_attachment_image_html()`), given the widget's
	 * own settings. Asking it is how a repair can promise that a visitor will see the replacement,
	 * without making an HTTP request to the site from inside an admin request.
	 *
	 * @param array<string, mixed> $settings Widget settings.
	 * @return string|null
	 */
	public function rendered_image_html( array $settings ): ?string {
		if ( ! class_exists( '\Elementor\Group_Control_Image_Size' ) || ! isset( $settings['image'] ) ) {
			return null;
		}

		try {
			$html = \Elementor\Group_Control_Image_Size::get_attachment_image_html( $settings );
		} catch ( \Throwable $exception ) {
			$this->logger->warning( 'Elementor could not render a repaired image for checking.', array( 'exception' => get_class( $exception ) ) );

			return null;
		}

		return is_string( $html ) ? $html : null;
	}

	/**
	 * The settings of one Image widget in a page, or null when it is not there.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $widget_id Widget id.
	 * @return array<string, mixed>|null
	 */
	public function widget_settings( int $post_id, string $widget_id ): ?array {
		$found = null;

		$this->walk(
			$this->elements( $post_id ),
			'',
			0,
			function ( array $element ) use ( $widget_id, &$found ): void {
				if ( null === $found && $this->is_image_widget( $element ) && (string) ( $element['id'] ?? '' ) === $widget_id ) {
					$found = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();
				}
			}
		);

		return $found;
	}

	/**
	 * Elementor's document for a post, when Elementor is loaded and knows it.
	 *
	 * @param int $post_id Post ID.
	 * @return object|null
	 */
	private function document( int $post_id ) {
		$plugin = $this->plugin();

		if ( null === $plugin || ! isset( $plugin->documents ) ) {
			return null;
		}

		try {
			$document = $plugin->documents->get( $post_id );
		} catch ( \Throwable $exception ) {
			return null;
		}

		return is_object( $document ) && method_exists( $document, 'update_json_meta' ) ? $document : null;
	}

	/**
	 * Elementor's plugin instance, or null when Elementor is not loaded.
	 *
	 * @return object|null
	 */
	private function plugin() {
		if ( ! $this->is_active() || ! class_exists( '\Elementor\Plugin' ) ) {
			return null;
		}

		$instance = \Elementor\Plugin::$instance;

		return is_object( $instance ) ? $instance : null;
	}
}
