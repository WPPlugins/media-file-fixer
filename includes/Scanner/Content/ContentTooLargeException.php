<?php
/**
 * Content too large exception.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner\Content;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when stored content is larger than the scanner is allowed to parse.
 */
final class ContentTooLargeException extends \RuntimeException {
}
