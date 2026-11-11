<?php
/**
 * Invalid state exception.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when a value is not an allowed state or a transition is not permitted.
 */
final class InvalidStateException extends \DomainException {
}
