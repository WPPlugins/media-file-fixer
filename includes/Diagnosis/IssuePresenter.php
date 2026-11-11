<?php
/**
 * Display data for one issue.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Diagnosis;

use MediaFileFixer\Database\Entities\Issue;
use MediaFileFixer\Database\Entities\MediaResource;
use MediaFileFixer\Media\ResourceHealth;

defined( 'ABSPATH' ) || exit;

/**
 * Turns an issue row into the values the Issues screens and the REST actions both show: status and
 * severity badges, which actions apply, and the health to display next to it.
 *
 * Shared so that a row updated by JavaScript after an action says exactly what a reloaded page says.
 */
class IssuePresenter {

	/**
	 * Status keys with their labels, in lifecycle order.
	 *
	 * @return array<string, string>
	 */
	public static function statuses(): array {
		$labels = array();

		foreach ( array( IssueStatus::OPEN, IssueStatus::IGNORED, IssueStatus::RESOLVED ) as $status ) {
			$labels[ $status ] = self::status( $status )['label'];
		}

		return $labels;
	}

	/**
	 * Status badge.
	 *
	 * @param string $status IssueStatus value.
	 * @return array{key: string, label: string, tone: string}
	 */
	public static function status( string $status ): array {
		$statuses = array(
			IssueStatus::OPEN     => array( __( 'Open', 'media-file-fixer' ), 'danger' ),
			IssueStatus::IGNORED  => array( __( 'Ignored', 'media-file-fixer' ), 'neutral' ),
			IssueStatus::RESOLVED => array( __( 'Resolved', 'media-file-fixer' ), 'success' ),
		);
		$found    = $statuses[ $status ] ?? array( $status, 'neutral' );

		return array(
			'key'   => $status,
			'label' => (string) $found[0],
			'tone'  => (string) $found[1],
		);
	}

	/**
	 * Severity badge.
	 *
	 * @param string $severity Severity value.
	 * @return array{key: string, label: string, tone: string}
	 */
	public static function severity( string $severity ): array {
		$definition = Severity::get( $severity );

		return array(
			'key'   => $severity,
			'label' => null === $definition ? $severity : (string) $definition['label'],
			'tone'  => null === $definition ? 'neutral' : (string) $definition['tone'],
		);
	}

	/**
	 * Which actions apply to an issue.
	 *
	 * Re-checking always applies (it answers "is this still a problem?"); ignoring and restoring
	 * follow the lifecycle: open issues can be ignored, ignored issues can be restored, and a
	 * resolved issue is history that only a new detection can reopen.
	 *
	 * @param string $status IssueStatus value.
	 * @return array{recheck: bool, ignore: bool, restore: bool}
	 */
	public static function actions( string $status ): array {
		return array(
			'recheck' => IssueStatus::RESOLVED !== $status,
			'ignore'  => IssueStatus::OPEN === $status,
			'restore' => IssueStatus::IGNORED === $status,
		);
	}

	/**
	 * Health label of a resource, with an open issue never reading "Healthy".
	 *
	 * @param string $health   ResourceHealth value.
	 * @param string $status   Issue status.
	 * @param string $severity Issue severity.
	 * @return array{key: string, label: string}
	 */
	public static function health( string $health, string $status, string $severity ): array {
		if ( ResourceHealth::HEALTHY === $health && IssueStatus::OPEN === $status ) {
			// ADR-041: a file with an open issue is never healthy.
			$health = Severity::CRITICAL === $severity ? ResourceHealth::BROKEN : ResourceHealth::AT_RISK;
		}

		$labels = array(
			ResourceHealth::HEALTHY    => __( 'Healthy', 'media-file-fixer' ),
			ResourceHealth::BROKEN     => __( 'Broken', 'media-file-fixer' ),
			ResourceHealth::AT_RISK    => __( 'At risk', 'media-file-fixer' ),
			ResourceHealth::UNVERIFIED => __( 'Could not verify', 'media-file-fixer' ),
			ResourceHealth::UNCHECKED  => __( 'Not checked', 'media-file-fixer' ),
			ResourceHealth::UNKNOWN    => __( 'Not checked yet', 'media-file-fixer' ),
		);

		return array(
			'key'   => $health,
			'label' => (string) ( $labels[ $health ] ?? '' ),
		);
	}

	/**
	 * Everything an action response needs to refresh a row or the detail view.
	 *
	 * @param Issue              $issue Issue.
	 * @param MediaResource|null $media Resource the issue belongs to.
	 * @return array<string, mixed>
	 */
	public static function describe( Issue $issue, ?MediaResource $media = null ): array {
		$type   = IssueTypes::get( $issue->issue_type );
		$health = null === $media ? ResourceHealth::UNKNOWN : $media->health_status;

		return array(
			'id'           => (int) $issue->id,
			'issue_type'   => $issue->issue_type,
			'type_label'   => (string) ( $type['label'] ?? $issue->issue_type ),
			'status'       => self::status( $issue->status ),
			'severity'     => self::severity( $issue->severity ),
			'health'       => self::health( $health, $issue->status, $issue->severity ),
			'cause_text'   => CauseLabels::describe( $issue->cause_code, (array) $issue->details ),
			'actions'      => self::actions( $issue->status ),
			'last_checked' => self::date( null === $media ? '' : (string) $media->last_checked_at ),
			'resolution'   => (string) $issue->resolution,
			// A re-check that was not allowed to contact the host says nothing about a problem only the
			// host can answer. An old-domain reference is judged locally, so it was really re-checked.
			'not_checked'  => null !== $media && 'external_checks_disabled' === ( $media->validation['reason'] ?? '' ) && IssueTypes::OLD_DOMAIN_REFERENCE !== $issue->issue_type,
		);
	}

	/**
	 * Formats a stored UTC datetime in the site's date and time format.
	 *
	 * @param string $datetime UTC datetime ('' when never).
	 * @return string
	 */
	public static function date( string $datetime ): string {
		if ( '' === $datetime ) {
			return '';
		}

		$timestamp = strtotime( $datetime . ' UTC' );

		if ( false === $timestamp ) {
			return '';
		}

		return (string) date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}
}
