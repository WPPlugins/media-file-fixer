<?php
/**
 * Reference (usage) data emitted by reference providers.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Usage;

defined( 'ABSPATH' ) || exit;

/**
 * Describes one place where a media resource is used, precisely enough to locate and repair it
 * later (CLAUDE.md "references" table). Validated on construction.
 *
 * Public contract for reference providers, including Media File Fixer Pro integrations.
 */
final class ReferenceData {

	const MAX_RAW_VALUE_BYTES  = 8192;
	const MAX_FIELD_PATH_BYTES = 2048;

	/**
	 * Provider (integration) ID, e.g. "wordpress-core".
	 *
	 * @var string
	 */
	public $provider;

	/**
	 * Provider-specific location kind, e.g. "post_content".
	 *
	 * @var string
	 */
	public $source;

	/**
	 * ObjectType value.
	 *
	 * @var string
	 */
	public $object_type;

	/**
	 * Object ID (0 for options).
	 *
	 * @var int
	 */
	public $object_id;

	/**
	 * Post type / taxonomy.
	 *
	 * @var string
	 */
	public $object_subtype;

	/**
	 * Field: post_content, meta key, option name.
	 *
	 * @var string
	 */
	public $field;

	/**
	 * Structured position inside the field (block path, attribute, occurrence).
	 *
	 * @var array<string, mixed>
	 */
	public $field_path;

	/**
	 * Exact stored reference (URL as written or ID).
	 *
	 * @var string
	 */
	public $raw_value;

	/**
	 * Attachment ID explicitly present at the location.
	 *
	 * @var int|null
	 */
	public $attachment_id;

	/**
	 * ReferenceType value (usage or record).
	 *
	 * @var string
	 */
	public $reference_type;

	/**
	 * Constructor.
	 *
	 * @param string               $provider       Provider ID.
	 * @param string               $source         Source kind.
	 * @param string               $object_type    ObjectType value.
	 * @param int                  $object_id      Object ID.
	 * @param string               $field          Field.
	 * @param string               $raw_value      Raw reference.
	 * @param array<string, mixed> $field_path     Position inside the field.
	 * @param string               $object_subtype Post type / taxonomy.
	 * @param int|null             $attachment_id  Explicit attachment ID.
	 * @param string               $reference_type ReferenceType value.
	 * @throws \InvalidArgumentException When a value is invalid.
	 */
	public function __construct( string $provider, string $source, string $object_type, int $object_id, string $field, string $raw_value, array $field_path = array(), string $object_subtype = '', ?int $attachment_id = null, string $reference_type = ReferenceType::USAGE ) {
		foreach ( array(
			'provider' => $provider,
			'source'   => $source,
		) as $name => $value ) {
			if ( ! preg_match( '/^[a-z0-9][a-z0-9_.\-]{0,63}$/', $value ) ) {
				throw new \InvalidArgumentException( sprintf( 'Invalid reference %s.', esc_html( $name ) ) );
			}
		}

		if ( ! ObjectType::is_valid( $object_type ) ) {
			throw new \InvalidArgumentException( 'Invalid reference object type.' );
		}

		if ( $object_id < 0 || ( ObjectType::OPTION !== $object_type && 0 === $object_id ) ) {
			throw new \InvalidArgumentException( 'Invalid reference object ID.' );
		}

		if ( strlen( $field ) > 191 || strlen( $object_subtype ) > 64 ) {
			throw new \InvalidArgumentException( 'Reference field or subtype too long.' );
		}

		if ( '' === $raw_value || strlen( $raw_value ) > self::MAX_RAW_VALUE_BYTES ) {
			throw new \InvalidArgumentException( 'Reference raw value is empty or too long.' );
		}

		if ( null !== $attachment_id && $attachment_id <= 0 ) {
			throw new \InvalidArgumentException( 'Invalid reference attachment ID.' );
		}

		if ( ! ReferenceType::is_valid( $reference_type ) ) {
			throw new \InvalidArgumentException( 'Invalid reference type.' );
		}

		$this->provider       = $provider;
		$this->source         = $source;
		$this->object_type    = $object_type;
		$this->object_id      = $object_id;
		$this->object_subtype = $object_subtype;
		$this->field          = $field;
		$this->field_path     = self::canonicalize( $field_path );
		$this->raw_value      = $raw_value;
		$this->attachment_id  = $attachment_id;
		$this->reference_type = $reference_type;

		if ( strlen( $this->field_path_json() ) > self::MAX_FIELD_PATH_BYTES ) {
			throw new \InvalidArgumentException( 'Reference field path too large.' );
		}
	}

	/**
	 * Deterministic JSON of the field path.
	 *
	 * @return string
	 */
	public function field_path_json(): string {
		return (string) wp_json_encode( $this->field_path );
	}

	/**
	 * Unique hash of this usage location for a given resource (references.reference_hash).
	 *
	 * @param string $resource_identity_hash Resource identity hash.
	 * @return string
	 */
	public function hash( string $resource_identity_hash ): string {
		return hash(
			'sha256',
			implode(
				"\x1F",
				array( $this->provider, $this->source, $this->object_type, (string) $this->object_id, $this->field, $this->field_path_json(), $resource_identity_hash )
			)
		);
	}

	/**
	 * Recursively sorts associative keys so equal paths hash identically.
	 *
	 * @param array<mixed> $value Value.
	 * @return array<mixed>
	 */
	private static function canonicalize( array $value ): array {
		foreach ( $value as $key => $item ) {
			if ( is_array( $item ) ) {
				$value[ $key ] = self::canonicalize( $item );
			}
		}

		if ( array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
			ksort( $value );
		}

		return $value;
	}
}
