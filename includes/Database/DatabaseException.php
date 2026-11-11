<?php
/**
 * Database exception.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when a database operation fails. Messages never contain query values.
 */
final class DatabaseException extends \RuntimeException {
}
