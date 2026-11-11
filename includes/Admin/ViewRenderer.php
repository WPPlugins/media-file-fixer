<?php
/**
 * Admin template renderer.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Admin;

use MediaFileFixer\Core\Edition;
use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Database\DatabaseStatus;

defined( 'ABSPATH' ) || exit;

/**
 * Renders PHP templates from templates/admin/.
 *
 * Templates receive a `$view` array and `$this` (the renderer, for partials and icons). They
 * contain presentation only and must escape every value they print.
 */
class ViewRenderer {

	/**
	 * Absolute path of the templates directory.
	 *
	 * @var string
	 */
	private $templates_dir;

	/**
	 * Navigation registry.
	 *
	 * @var Navigation
	 */
	private $navigation;

	/**
	 * Upgrade prompts.
	 *
	 * @var UpgradePrompts
	 */
	private $upgrade_prompts;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Database status (null disables the check, e.g. in unit tests).
	 *
	 * @var DatabaseStatus|null
	 */
	private $database_status;

	/**
	 * Constructor.
	 *
	 * @param string              $templates_dir   Absolute path of templates/admin/.
	 * @param Navigation          $navigation      Navigation registry.
	 * @param UpgradePrompts      $upgrade_prompts Upgrade prompts.
	 * @param LoggerInterface     $logger          Logger.
	 * @param DatabaseStatus|null $database_status Database status.
	 */
	public function __construct( string $templates_dir, Navigation $navigation, UpgradePrompts $upgrade_prompts, LoggerInterface $logger, ?DatabaseStatus $database_status = null ) {
		$this->templates_dir   = rtrim( $templates_dir, '/\\' ) . '/';
		$this->navigation      = $navigation;
		$this->upgrade_prompts = $upgrade_prompts;
		$this->logger          = $logger;
		$this->database_status = $database_status;
	}

	/**
	 * Renders a full app screen: branded app bar with sub-navigation, notices anchor and the screen template.
	 *
	 * @param string               $screen_id Screen identifier (matches a navigation item id).
	 * @param string               $template  Screen template, e.g. "screens/dashboard".
	 * @param array<string, mixed> $view      Presentation data for the screen template.
	 * @return void
	 */
	public function screen( string $screen_id, string $template, array $view ): void {
		$this->render(
			'layout/app',
			array(
				'screen_id'       => $screen_id,
				'navigation'      => $this->navigation->items( $screen_id ),
				'upgrade_enabled' => $this->upgrade_prompts->enabled(),
				'pricing_url'     => $this->upgrade_prompts->pricing_url(),
				'support_url'     => $this->upgrade_prompts->support_url(),
				'logo_url'        => MEDIA_FILE_FIXER_URL . 'assets/images/logo-horizontal.png',
				'product'         => Edition::label(),
				'content'         => $template,
				'content_view'    => $view,
				'database_error'  => $this->database_problem(),
			)
		);
	}

	/**
	 * Database problem message for the notice area, if any. Never throws.
	 *
	 * @return string
	 */
	private function database_problem(): string {
		if ( null === $this->database_status ) {
			return '';
		}

		try {
			$problem = $this->database_status->problem();
		} catch ( \Throwable $exception ) {
			$this->logger->error( 'Database status check failed.', array( 'exception' => get_class( $exception ) ) );

			return __( 'Media File Fixer could not check its database tables.', 'media-file-fixer' );
		}

		return null === $problem ? '' : $problem['message'];
	}

	/**
	 * Renders a template.
	 *
	 * @param string               $template Template name relative to templates/admin/, without ".php".
	 * @param array<string, mixed> $view     Template data.
	 * @return void
	 */
	public function render( string $template, array $view = array() ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $view is consumed by the included template.
		$file = $this->locate( $template );

		if ( null === $file ) {
			$this->logger->error( 'Admin template not found.', array( 'template' => $template ) );
			return;
		}

		include $file;
	}

	/**
	 * Resolves a template name to a file, rejecting anything outside the templates directory.
	 *
	 * @param string $template Template name.
	 * @return string|null
	 */
	public function locate( string $template ): ?string {
		if ( ! preg_match( '#^[a-z0-9-]+(?:/[a-z0-9-]+)*$#', $template ) ) {
			return null;
		}

		$file = $this->templates_dir . $template . '.php';

		return is_readable( $file ) ? $file : null;
	}

	/**
	 * Prints an icon.
	 *
	 * @param string $name       Icon name.
	 * @param string $class_name Extra CSS classes.
	 * @return void
	 */
	public function icon( string $name, string $class_name = '' ): void {
		echo wp_kses( Icons::get( $name, $class_name ), Icons::allowed_html() );
	}
}
