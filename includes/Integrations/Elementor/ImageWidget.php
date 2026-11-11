<?php
/**
 * One Elementor Image widget, as discovered in `_elementor_data`.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Integrations\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * The media an Elementor Image widget points at, and enough to find that widget again.
 *
 * An Image widget stores the picture as `settings.image.url` plus `settings.image.id`, and the size
 * it should be rendered at as `settings.image_size`. Those are three values describing **one**
 * picture, so this is one location: the person sees a single image in the page, and repairing it
 * means writing the address and the attachment together.
 */
final class ImageWidget {

	/**
	 * Elementor's own id for the widget (stable across edits and reordering).
	 *
	 * @var string
	 */
	public $widget_id;

	/**
	 * Where the widget sits in the tree ("0.elements.0"), for display and diagnosis only.
	 *
	 * @var string
	 */
	public $path;

	/**
	 * The address the widget names.
	 *
	 * @var string
	 */
	public $url;

	/**
	 * The attachment the widget names, or 0 when it names none.
	 *
	 * @var int
	 */
	public $attachment_id;

	/**
	 * The Elementor image size setting ("large", "full", "custom", or '' when unset).
	 *
	 * @var string
	 */
	public $size;

	/**
	 * Constructor.
	 *
	 * @param string $widget_id     Widget id.
	 * @param string $path          Position in the tree.
	 * @param string $url           Address.
	 * @param int    $attachment_id Attachment.
	 * @param string $size          Size setting.
	 */
	public function __construct( string $widget_id, string $path, string $url, int $attachment_id, string $size ) {
		$this->widget_id     = $widget_id;
		$this->path          = $path;
		$this->url           = $url;
		$this->attachment_id = $attachment_id > 0 ? $attachment_id : 0;
		$this->size          = $size;
	}

	/**
	 * The locator stored with the reference, so the widget can be found again when repairing.
	 *
	 * Keyed on Elementor's widget id rather than the position, because a person reordering the page
	 * must not move the location. The path and size are recorded for the screens.
	 *
	 * @return array<string, mixed>
	 */
	public function field_path(): array {
		return array_filter(
			array(
				'widget' => $this->widget_id,
				'type'   => 'image',
				'path'   => $this->path,
				'size'   => $this->size,
			),
			static function ( $value ): bool {
				return '' !== $value;
			}
		);
	}
}
