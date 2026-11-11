<?php
/**
 * Repair refusal.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when a repair must not start or must not continue. The message is written for the person
 * who asked for the repair and can be shown as-is; nothing has been changed when it is thrown.
 */
class RepairRefusedException extends \RuntimeException {
}
