<?php
/**
 * Uninstall entry point.
 *
 * Data is removed only when "Delete Data on Uninstall" was enabled. Media files are never deleted.
 *
 * @package MediaFileFixer
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/Autoloader.php';

MediaFileFixer\Autoloader::register( 'MediaFileFixer\\', __DIR__ . '/includes/' );
MediaFileFixer\Core\Uninstaller::uninstall();
