<?php
/**
 * ObjectType state vocabulary.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Usage;

use MediaFileFixer\Support\States;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress object types that can hold media references (references.object_type).
 */
final class ObjectType extends States {

	/**
	 * Posts, pages, attachments and custom post types.
	 */
	const POST = 'post';

	/**
	 * Taxonomy terms.
	 */
	const TERM = 'term';

	/**
	 * Users.
	 */
	const USER = 'user';

	/**
	 * Comments.
	 */
	const COMMENT = 'comment';

	/**
	 * Options (object_id is 0).
	 */
	const OPTION = 'option';

	/**
	 * {@inheritDoc}
	 */
	public static function all(): array {
		return array(
			self::POST,
			self::TERM,
			self::USER,
			self::COMMENT,
			self::OPTION,
		);
	}
}
