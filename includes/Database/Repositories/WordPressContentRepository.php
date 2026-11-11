<?php
/**
 * Read-only access to WordPress core content for scanning.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database\Repositories;

defined( 'ABSPATH' ) || exit;

/**
 * Keyset-batched reads of posts, featured images and attachments.
 *
 * Direct queries on purpose: WP_Query/get_post_meta would prime object caches that grow for the
 * whole request and skew memory on large sites. Never writes. All batches use `ID > cursor ORDER BY
 * ID LIMIT n` (no OFFSET).
 */
class WordPressContentRepository extends Repository {

	/**
	 * Largest IN list per query.
	 */
	const IN_CHUNK = 100;

	/**
	 * Writes exactly these bytes back into a post's content.
	 *
	 * The only write in this repository, and only for putting a **stored snapshot** back: the value has
	 * already been in the database, and WordPress's save filters must not change it again while a repair
	 * is undoing itself. Repairs make their own changes through `wp_update_post()`.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $content Content to store.
	 * @return void
	 * @throws \MediaFileFixer\Database\DatabaseException When the content cannot be written.
	 */
	public function restore_post_content( int $post_id, string $content ): void {
		global $wpdb;

		$this->guard(
			static function () use ( $wpdb, $post_id, $content ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Restores exact bytes without save filters; the post cache is cleared below.
				return $wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $post_id ) );
			},
			'content.restore_post_content'
		);

		clean_post_cache( $post_id );
	}

	/**
	 * Number of posts of the given types and statuses.
	 *
	 * @param string[] $types    Post types.
	 * @param string[] $statuses Post statuses.
	 * @return int
	 */
	public function count_posts( array $types, array $statuses ): int {
		if ( empty( $types ) || empty( $statuses ) ) {
			return 0;
		}

		$wpdb = $this->wpdb;
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared -- %s lists sized to validated type/status arrays.
		$sql = $wpdb->prepare(
			'SELECT COUNT(*) FROM %i WHERE post_type IN (' . $this->placeholders( $types, '%s' ) . ') AND post_status IN (' . $this->placeholders( $statuses, '%s' ) . ')',
			array_merge( array( $wpdb->posts ), $types, $statuses )
		);
		// phpcs:enable

		return (int) $this->fetch_var( $sql, 'content.count_posts' );
	}

	/**
	 * Next batch of posts without their content: ID, post_type and content size in bytes.
	 *
	 * @param string[] $types    Post types.
	 * @param string[] $statuses Post statuses.
	 * @param int      $after_id Cursor.
	 * @param int      $limit    Batch size.
	 * @return array<int, array{ID: string, post_type: string, bytes: string}>
	 */
	public function posts_after( array $types, array $statuses, int $after_id, int $limit ): array {
		if ( empty( $types ) || empty( $statuses ) ) {
			return array();
		}

		$wpdb = $this->wpdb;
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared -- %s lists sized to validated type/status arrays.
		$sql = $wpdb->prepare(
			'SELECT ID, post_type, LENGTH(post_content) AS bytes FROM %i WHERE ID > %d AND post_type IN (' . $this->placeholders( $types, '%s' ) . ') AND post_status IN (' . $this->placeholders( $statuses, '%s' ) . ') ORDER BY ID ASC LIMIT %d',
			array_merge( array( $wpdb->posts, $after_id ), $types, $statuses, array( max( 1, $limit ) ) )
		);
		// phpcs:enable

		return $this->fetch_all( $sql, 'content.posts_after' );
	}

	/**
	 * Stored content of posts.
	 *
	 * @param int[] $ids Post IDs.
	 * @return array<int, string> ID => post_content.
	 */
	public function post_contents( array $ids ): array {
		$ids    = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		$wpdb   = $this->wpdb;
		$result = array();

		foreach ( array_chunk( $ids, self::IN_CHUNK ) as $chunk ) {
			// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared -- %d list sized to the int-cast chunk.
			$sql = $wpdb->prepare(
				'SELECT ID, post_content FROM %i WHERE ID IN (' . $this->placeholders( $chunk ) . ')',
				array_merge( array( $wpdb->posts ), $chunk )
			);
			// phpcs:enable

			foreach ( $this->fetch_all( $sql, 'content.post_contents' ) as $row ) {
				$result[ (int) $row['ID'] ] = (string) $row['post_content'];
			}
		}

		return $result;
	}

	/**
	 * Number of posts (types/statuses) with a featured image meta row.
	 *
	 * @param string[] $types    Post types.
	 * @param string[] $statuses Post statuses.
	 * @return int
	 */
	public function count_featured_images( array $types, array $statuses ): int {
		return $this->count_posts_with_meta( '_thumbnail_id', $types, $statuses );
	}

	/**
	 * Number of posts (types/statuses) carrying a meta row.
	 *
	 * @param string   $meta_key Meta key.
	 * @param string[] $types    Post types.
	 * @param string[] $statuses Post statuses.
	 * @return int
	 */
	public function count_posts_with_meta( string $meta_key, array $types, array $statuses ): int {
		if ( '' === $meta_key || empty( $types ) || empty( $statuses ) ) {
			return 0;
		}

		$wpdb = $this->wpdb;
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- %s lists sized to validated arrays; meta_key is indexed.
		$sql = $wpdb->prepare(
			'SELECT COUNT(DISTINCT p.ID) FROM %i p INNER JOIN %i m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type IN (' . $this->placeholders( $types, '%s' ) . ') AND p.post_status IN (' . $this->placeholders( $statuses, '%s' ) . ')',
			array_merge( array( $wpdb->posts, $wpdb->postmeta, $meta_key ), $types, $statuses )
		);
		// phpcs:enable

		return (int) $this->fetch_var( $sql, 'content.count_posts_with_meta' );
	}

	/**
	 * Next batch of featured image assignments (ID, post_type, meta_value).
	 *
	 * One row per post: the first `_thumbnail_id` row, which is the one WordPress uses. Duplicate
	 * meta rows therefore never consume batch slots or end a batch early.
	 *
	 * @param string[] $types    Post types.
	 * @param string[] $statuses Post statuses.
	 * @param int      $after_id Cursor.
	 * @param int      $limit    Batch size.
	 * @return array<int, array{ID: string, post_type: string, meta_value: string}>
	 */
	public function featured_images_after( array $types, array $statuses, int $after_id, int $limit ): array {
		return $this->posts_with_meta_after( '_thumbnail_id', $types, $statuses, $after_id, $limit );
	}

	/**
	 * Next batch of posts carrying a meta row (ID, post_type, meta_value).
	 *
	 * One row per post: the first row for that key, which is the one WordPress uses. Duplicate meta
	 * rows therefore never consume batch slots or end a batch early.
	 *
	 * @param string   $meta_key Meta key.
	 * @param string[] $types    Post types.
	 * @param string[] $statuses Post statuses.
	 * @param int      $after_id Cursor.
	 * @param int      $limit    Batch size.
	 * @return array<int, array{ID: string, post_type: string, meta_value: string}>
	 */
	public function posts_with_meta_after( string $meta_key, array $types, array $statuses, int $after_id, int $limit ): array {
		if ( '' === $meta_key || empty( $types ) || empty( $statuses ) ) {
			return array();
		}

		$wpdb = $this->wpdb;
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- %s lists sized to validated arrays; meta_key is indexed.
		$sql = $wpdb->prepare(
			'SELECT p.ID, p.post_type, (SELECT m.meta_value FROM %i m WHERE m.post_id = p.ID AND m.meta_key = %s ORDER BY m.meta_id ASC LIMIT 1) AS meta_value FROM %i p WHERE p.ID > %d AND p.post_type IN (' . $this->placeholders( $types, '%s' ) . ') AND p.post_status IN (' . $this->placeholders( $statuses, '%s' ) . ') AND EXISTS (SELECT 1 FROM %i e WHERE e.post_id = p.ID AND e.meta_key = %s) ORDER BY p.ID ASC LIMIT %d',
			array_merge( array( $wpdb->postmeta, $meta_key, $wpdb->posts, $after_id ), $types, $statuses, array( $wpdb->postmeta, $meta_key, max( 1, $limit ) ) )
		);
		// phpcs:enable

		return $this->fetch_all( $sql, 'content.posts_with_meta_after' );
	}

	/**
	 * Number of Media Library attachments.
	 *
	 * @param string[] $statuses Attachment statuses.
	 * @return int
	 */
	public function count_attachments( array $statuses ): int {
		$wpdb = $this->wpdb;
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared -- %s list sized to the fixed status array.
		$sql = $wpdb->prepare(
			'SELECT COUNT(*) FROM %i WHERE post_type = %s AND post_status IN (' . $this->placeholders( $statuses, '%s' ) . ')',
			array_merge( array( $wpdb->posts, 'attachment' ), $statuses )
		);
		// phpcs:enable

		return (int) $this->fetch_var( $sql, 'content.count_attachments' );
	}

	/**
	 * Next batch of attachments (ID, post_mime_type, attached_file or null).
	 *
	 * One row per attachment (its first `_wp_attached_file` row, as WordPress reads it), so corrupted
	 * duplicate meta rows can never shorten a batch and end enumeration early.
	 *
	 * @param string[] $statuses Attachment statuses.
	 * @param int      $after_id Cursor.
	 * @param int      $limit    Batch size.
	 * @return array<int, array{ID: string, post_mime_type: string, attached_file: string|null}>
	 */
	public function attachments_after( array $statuses, int $after_id, int $limit ): array {
		$wpdb = $this->wpdb;
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- %s list sized to the fixed status array; meta_key is indexed.
		$sql = $wpdb->prepare(
			'SELECT p.ID, p.post_mime_type, (SELECT m.meta_value FROM %i m WHERE m.post_id = p.ID AND m.meta_key = %s ORDER BY m.meta_id ASC LIMIT 1) AS attached_file FROM %i p WHERE p.ID > %d AND p.post_type = %s AND p.post_status IN (' . $this->placeholders( $statuses, '%s' ) . ') ORDER BY p.ID ASC LIMIT %d',
			array_merge( array( $wpdb->postmeta, '_wp_attached_file', $wpdb->posts, $after_id, 'attachment' ), $statuses, array( max( 1, $limit ) ) )
		);
		// phpcs:enable

		return $this->fetch_all( $sql, 'content.attachments_after' );
	}

	/**
	 * Attachment IDs whose `_wp_attached_file` equals one of the given uploads-relative paths.
	 *
	 * @param string[] $files Uploads-relative files.
	 * @return array<string, int> File => attachment ID (lowest ID wins for duplicates).
	 */
	public function attachment_ids_for_files( array $files ): array {
		$files  = array_values( array_unique( array_filter( array_map( 'strval', $files ) ) ) );
		$wpdb   = $this->wpdb;
		$result = array();

		foreach ( array_chunk( $files, self::IN_CHUNK ) as $chunk ) {
			// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- %s list sized to the chunk; lookup by indexed meta_key.
			$sql = $wpdb->prepare(
				'SELECT post_id, meta_value FROM %i WHERE meta_key = %s AND meta_value IN (' . $this->placeholders( $chunk, '%s' ) . ') ORDER BY post_id ASC',
				array_merge( array( $wpdb->postmeta, '_wp_attached_file' ), $chunk )
			);
			// phpcs:enable

			foreach ( $this->fetch_all( $sql, 'content.attachment_ids_for_files' ) as $row ) {
				if ( ! isset( $result[ $row['meta_value'] ] ) ) {
					$result[ (string) $row['meta_value'] ] = (int) $row['post_id'];
				}
			}
		}

		return $result;
	}

	/**
	 * Attachment facts for IDs: post type, MIME type and attached file.
	 *
	 * @param int[] $ids Post IDs.
	 * @return array<int, array{post_type: string, mime_type: string, attached_file: string}>
	 */
	public function attachments( array $ids ): array {
		$ids    = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		$wpdb   = $this->wpdb;
		$result = array();

		foreach ( array_chunk( $ids, self::IN_CHUNK ) as $chunk ) {
			// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- %d list sized to the int-cast chunk.
			$sql = $wpdb->prepare(
				'SELECT p.ID, p.post_type, p.post_mime_type, m.meta_value AS attached_file FROM %i p LEFT JOIN %i m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.ID IN (' . $this->placeholders( $chunk ) . ') ORDER BY p.ID ASC',
				array_merge( array( $wpdb->posts, $wpdb->postmeta, '_wp_attached_file' ), $chunk )
			);
			// phpcs:enable

			foreach ( $this->fetch_all( $sql, 'content.attachments' ) as $row ) {
				if ( ! isset( $result[ (int) $row['ID'] ] ) ) {
					$result[ (int) $row['ID'] ] = array(
						'post_type'     => (string) $row['post_type'],
						'mime_type'     => (string) $row['post_mime_type'],
						'attached_file' => (string) $row['attached_file'],
					);
				}
			}
		}

		return $result;
	}

	/**
	 * Media Library attachments whose name could belong to a file family, exact names first.
	 *
	 * Two bounded lookups, each capped at `$limit`, and nothing else — this runs when a person opens
	 * an issue, so it must never walk the whole Media Library:
	 *
	 * 1. **Slug prefix** on `post_name`, which WordPress indexes. An upload's slug is its file name, so
	 *    this finds `photo`, `photo-2` and `photo-scaled`'s attachment cheaply.
	 * 2. **Attached-file name** on `_wp_attached_file`, filtered on the indexed `meta_key`. This finds
	 *    the files whose slug came from an embedded title instead of the file name, which WordPress
	 *    does for photos carrying IPTC metadata. It reads that one key's rows, never all post meta.
	 *
	 * The name is matched **word by word with any one separator between the words**: each word is
	 * escaped and the gaps are LIKE's single-character wildcard, so `chair_final` finds `chair-final`,
	 * `chair_final` and `chair.final` alike. The matcher compares names with their separators
	 * normalised, so a lookup that did not would never offer it the files it would recognise. Anything
	 * extra this lets through is weighed and discarded by the matcher, never suggested on its own.
	 *
	 * Within each lookup, **exact family matches come first** and then everything else newest first.
	 * The cap is what keeps this bounded, and ordering by ID alone would let it cost the right answer:
	 * a library holding forty newer `photo-NNN` uploads would push an older, exactly named `photo.jpg`
	 * out of the pool. An exact match is the slug itself, or an attached file named the family (or its
	 * `-scaled` big-image copy) with any extension, in any folder. The extra ordering only sorts the
	 * rows the bounded `WHERE` already matched.
	 *
	 * The same library always yields the same pool.
	 *
	 * @param string[] $words    The family's words, lower-case (at least three characters in all).
	 * @param string[] $statuses Attachment statuses.
	 * @param int      $limit    Maximum IDs per lookup (1–200).
	 * @return int[]
	 */
	public function attachment_candidates( array $words, array $statuses, int $limit ): array {
		$wpdb  = $this->wpdb;
		$limit = max( 1, min( 200, $limit ) );
		$words = array_values( array_filter( array_map( 'strval', $words ), 'strlen' ) );
		$ids   = array();

		if ( strlen( implode( '', $words ) ) < 3 ) {
			return array();
		}

		// Each word escaped; the joins left as `_`, LIKE's "any one character", so any separator fits.
		$stem = implode( '_', array_map( array( $wpdb, 'esc_like' ), $words ) );

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared -- %s list sized to the fixed status array.
		$sql = $wpdb->prepare(
			'SELECT ID FROM %i WHERE post_type = %s AND post_status IN (' . $this->placeholders( $statuses, '%s' ) . ') AND post_name LIKE %s ORDER BY CASE WHEN post_name LIKE %s THEN 0 ELSE 1 END, ID DESC LIMIT %d',
			array_merge( array( $wpdb->posts, 'attachment' ), $statuses, array( $stem . '%', $stem, $limit ) )
		);
		// phpcs:enable

		foreach ( $this->fetch_all( $sql, 'content.attachment_candidates.slug' ) as $row ) {
			$ids[ (int) $row['ID'] ] = true;
		}

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- %s list sized to the fixed status array; filtered on the indexed meta_key.
		$sql = $wpdb->prepare(
			'SELECT m.post_id FROM %i m INNER JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = %s AND (m.meta_value LIKE %s OR m.meta_value LIKE %s) AND p.post_type = %s AND p.post_status IN (' . $this->placeholders( $statuses, '%s' ) . ') ORDER BY CASE WHEN m.meta_value LIKE %s OR m.meta_value LIKE %s OR m.meta_value LIKE %s OR m.meta_value LIKE %s THEN 0 ELSE 1 END, m.post_id DESC LIMIT %d',
			array_merge(
				array( $wpdb->postmeta, $wpdb->posts, '_wp_attached_file', $stem . '%', '%/' . $stem . '%', 'attachment' ),
				$statuses,
				array( $stem . '.%', '%/' . $stem . '.%', $stem . '_scaled.%', '%/' . $stem . '_scaled.%', $limit )
			)
		);
		// phpcs:enable

		foreach ( $this->fetch_all( $sql, 'content.attachment_candidates.file' ) as $row ) {
			$ids[ (int) $row['post_id'] ] = true;
		}

		$ids = array_keys( $ids );
		rsort( $ids );

		return $ids;
	}

	/**
	 * What a replacement suggestion shows and compares: title, slug, upload date, MIME type and file.
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return array<int, array{title: string, slug: string, date_gmt: string, mime_type: string, status: string, attached_file: string}>
	 */
	public function attachment_details( array $ids ): array {
		$ids    = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		$wpdb   = $this->wpdb;
		$result = array();

		foreach ( array_chunk( $ids, self::IN_CHUNK ) as $chunk ) {
			// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- %d list sized to the int-cast chunk.
			$sql = $wpdb->prepare(
				'SELECT p.ID, p.post_title, p.post_name, p.post_date_gmt, p.post_mime_type, p.post_status, (SELECT m.meta_value FROM %i m WHERE m.post_id = p.ID AND m.meta_key = %s ORDER BY m.meta_id ASC LIMIT 1) AS attached_file FROM %i p WHERE p.post_type = %s AND p.ID IN (' . $this->placeholders( $chunk ) . ') ORDER BY p.ID DESC',
				array_merge( array( $wpdb->postmeta, '_wp_attached_file', $wpdb->posts, 'attachment' ), $chunk )
			);
			// phpcs:enable

			foreach ( $this->fetch_all( $sql, 'content.attachment_details' ) as $row ) {
				$result[ (int) $row['ID'] ] = array(
					'title'         => (string) $row['post_title'],
					'slug'          => (string) $row['post_name'],
					'date_gmt'      => (string) $row['post_date_gmt'],
					'mime_type'     => (string) $row['post_mime_type'],
					'status'        => (string) $row['post_status'],
					'attached_file' => (string) $row['attached_file'],
				);
			}
		}

		return $result;
	}

	/**
	 * Attachment metadata arrays for IDs (unserialized without allowing classes).
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return array<int, array<string, mixed>>
	 */
	public function attachment_metadata( array $ids ): array {
		$ids    = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		$wpdb   = $this->wpdb;
		$result = array();

		foreach ( array_chunk( $ids, self::IN_CHUNK ) as $chunk ) {
			// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- %d list sized to the int-cast chunk.
			$sql = $wpdb->prepare(
				'SELECT post_id, meta_value FROM %i WHERE meta_key = %s AND post_id IN (' . $this->placeholders( $chunk ) . ')',
				array_merge( array( $wpdb->postmeta, '_wp_attachment_metadata' ), $chunk )
			);
			// phpcs:enable

			foreach ( $this->fetch_all( $sql, 'content.attachment_metadata' ) as $row ) {
				$raw = (string) $row['meta_value'];
				// Never instantiate objects from stored data (object injection hardening).
				$value = is_serialized( $raw ) ? @unserialize( trim( $raw ), array( 'allowed_classes' => false ) ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- Hardened unserialize of attachment metadata.

				if ( is_array( $value ) && ! isset( $result[ (int) $row['post_id'] ] ) ) {
					$result[ (int) $row['post_id'] ] = $value;
				}
			}
		}

		return $result;
	}
}
