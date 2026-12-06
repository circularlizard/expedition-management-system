<?php
declare(strict_types=1);

namespace EMS\Services;

use EMS\Data\Unit_Repository;

/**
 * Shared access-scope resolver for the Leader Dashboard.
 *
 * Resolves whether a WordPress user has:
 * - All-Units access (manage_options, view_all_ems_units, or email in ems_leader_all_units_emails), OR
 * - Unit-scoped access via OSM OIDC ems_section_ids, primary ems_units.leader_email,
 *   or ems_units.secondary_leader_emails (including custom units with unit_id = NULL via unit_name).
 *
 * Volunteer / supervisor views are intentionally separate and not coupled here.
 */
class LeaderAccessScopeService {

	private ?Unit_Repository $unit_repo;

	public function __construct( ?Unit_Repository $unit_repo = null ) {
		$this->unit_repo = $unit_repo;
	}

	/**
	 * Resolves the active Leader Dashboard scope for a WordPress user.
	 *
	 * @return array{
	 *   is_all: bool,
	 *   unit_ids: array<int, int>,
	 *   unit_names: array<int, string>,
	 *   scope_labels: array<int, string>,
	 *   has_any_scope: bool
	 * }
	 */
	public function resolve( int $user_id ): array {
		if ( $user_id <= 0 ) {
			return $this->empty_scope();
		}

		$is_current_user = ( (int) get_current_user_id() === $user_id );
		$is_admin_or_cap = $is_current_user
			? ( current_user_can( 'manage_options' ) || current_user_can( 'view_all_ems_units' ) )
			: ( user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'view_all_ems_units' ) );

		if ( $is_admin_or_cap ) {
			return array(
				'is_all'        => true,
				'unit_ids'      => array(),
				'unit_names'    => array(),
				'scope_labels'  => array( 'All Units' ),
				'has_any_scope' => true,
			);
		}

		$user  = $is_current_user ? wp_get_current_user() : get_userdata( $user_id );
		$email = ( $user instanceof \WP_User && ! empty( $user->user_email ) )
			? strtolower( trim( (string) $user->user_email ) )
			: '';

		$raw_all_emails = get_option( 'ems_leader_all_units_emails', array() );
		$all_emails     = is_array( $raw_all_emails ) ? $raw_all_emails : array();

		$raw_sections = get_user_meta( $user_id, 'ems_section_ids', true );
		$section_ids  = is_array( $raw_sections )
			? array_values( array_filter( array_map( 'intval', $raw_sections ), static fn( int $v ): bool => $v > 0 ) )
			: array();

		$units = array();
		$repo  = $this->unit_repo;
		if ( $repo === null ) {
			global $wpdb;
			if ( isset( $wpdb ) && is_object( $wpdb ) ) {
				$repo = new Unit_Repository( $wpdb );
			}
		}
		if ( $repo !== null ) {
			$units = $repo->list_active_units();
		}

		return $this->resolve_from_data( false, $email, $section_ids, $units, $all_emails );
	}

	/**
	 * Pure deterministic scope resolution (unit-testable without WPDB).
	 *
	 * @param array<int, int>                  $section_ids
	 * @param array<int, array<string, mixed>> $units
	 * @param array<int, mixed>                $all_units_emails
	 * @return array{
	 *   is_all: bool,
	 *   unit_ids: array<int, int>,
	 *   unit_names: array<int, string>,
	 *   scope_labels: array<int, string>,
	 *   has_any_scope: bool
	 * }
	 */
	public function resolve_from_data(
		bool $has_all_cap,
		string $user_email,
		array $section_ids,
		array $units,
		array $all_units_emails
	): array {
		$norm_email = strtolower( trim( $user_email ) );

		$norm_all_emails = array();
		foreach ( $all_units_emails as $e ) {
			$c = strtolower( trim( (string) $e ) );
			if ( $c !== '' ) {
				$norm_all_emails[] = $c;
			}
		}

		if ( $has_all_cap || ( $norm_email !== '' && in_array( $norm_email, $norm_all_emails, true ) ) ) {
			return array(
				'is_all'        => true,
				'unit_ids'      => array(),
				'unit_names'    => array(),
				'scope_labels'  => array( 'All Units' ),
				'has_any_scope' => true,
			);
		}

		$unit_ids     = array();
		$unit_names   = array();
		$scope_labels = array();

		foreach ( $section_ids as $sid ) {
			if ( $sid > 0 ) {
				$unit_ids[ $sid ] = $sid;
			}
		}

		foreach ( $units as $unit ) {
			$u_id   = isset( $unit['unit_id'] ) && $unit['unit_id'] !== null ? (int) $unit['unit_id'] : 0;
			$u_name = trim( (string) ( $unit['name'] ?? '' ) );
			$u_code = trim( (string) ( $unit['short_code'] ?? '' ) );

			$primary_email    = strtolower( trim( (string) ( $unit['leader_email'] ?? '' ) ) );
			$secondary_emails = self::parse_email_list( (string) ( $unit['secondary_leader_emails'] ?? '' ) );

			$matched = false;
			if ( $u_id > 0 && in_array( $u_id, $section_ids, true ) ) {
				$matched = true;
			}
			if ( $norm_email !== '' && $primary_email !== '' && $norm_email === $primary_email ) {
				$matched = true;
			}
			if ( $norm_email !== '' && in_array( $norm_email, $secondary_emails, true ) ) {
				$matched = true;
			}

			if ( ! $matched ) {
				continue;
			}

			if ( $u_id > 0 ) {
				$unit_ids[ $u_id ] = $u_id;
			}
			if ( $u_name !== '' ) {
				$unit_names[ strtolower( $u_name ) ] = $u_name;
			}
			if ( $u_code !== '' ) {
				$unit_names[ strtolower( $u_code ) ] = $u_code;
			}
			$label = $u_code !== '' ? $u_code : ( $u_name !== '' ? $u_name : ( $u_id > 0 ? "Unit #{$u_id}" : '' ) );
			if ( $label !== '' && ! in_array( $label, $scope_labels, true ) ) {
				$scope_labels[] = $label;
			}
		}

		$ids_list   = array_values( $unit_ids );
		$names_list = array_values( $unit_names );
		sort( $scope_labels );

		return array(
			'is_all'        => false,
			'unit_ids'      => $ids_list,
			'unit_names'    => $names_list,
			'scope_labels'  => $scope_labels,
			'has_any_scope' => ! empty( $ids_list ) || ! empty( $names_list ),
		);
	}

	/**
	 * Parses a comma/semicolon/newline-separated list of emails into normalized lowercase addresses.
	 *
	 * @return array<int, string>
	 */
	public static function parse_email_list( string $raw ): array {
		$trimmed = trim( $raw );
		if ( $trimmed === '' ) {
			return array();
		}
		$parts = preg_split( '/[,;\n]+/', $trimmed ) ?: array();
		$out   = array();
		foreach ( $parts as $p ) {
			$clean = strtolower( trim( $p ) );
			if ( $clean !== '' && ! in_array( $clean, $out, true ) ) {
				$out[] = $clean;
			}
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $scope
	 */
	public function can_view_signup( array $scope, ?int $unit_id, ?string $unit_name ): bool {
		if ( ! empty( $scope['is_all'] ) ) {
			return true;
		}
		if ( $unit_id !== null && $unit_id > 0 && in_array( $unit_id, (array) ( $scope['unit_ids'] ?? array() ), true ) ) {
			return true;
		}
		$norm_name = strtolower( trim( (string) ( $unit_name ?? '' ) ) );
		if ( $norm_name !== '' ) {
			foreach ( (array) ( $scope['unit_names'] ?? array() ) as $allowed_name ) {
				if ( strtolower( trim( (string) $allowed_name ) ) === $norm_name ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * @param array<string, mixed> $scope
	 * @param array<string, mixed> $unit
	 */
	public function can_view_unit( array $scope, array $unit ): bool {
		if ( ! empty( $scope['is_all'] ) ) {
			return true;
		}
		$u_id   = isset( $unit['unit_id'] ) && $unit['unit_id'] !== null ? (int) $unit['unit_id'] : null;
		$u_name = (string) ( $unit['name'] ?? '' );
		$u_code = (string) ( $unit['short_code'] ?? '' );
		return $this->can_view_signup( $scope, $u_id, $u_name )
			|| ( $u_code !== '' && $this->can_view_signup( $scope, null, $u_code ) );
	}

	/**
	 * @param array<string, mixed> $scope
	 * @param array<string, mixed> $member
	 */
	public function is_member_in_scope( array $scope, array $member ): bool {
		$u_id   = isset( $member['unit_id'] ) && $member['unit_id'] !== null ? (int) $member['unit_id'] : null;
		$u_name = (string) ( $member['unit_name'] ?? '' );
		return $this->can_view_signup( $scope, $u_id, $u_name );
	}

	/**
	 * Returns true if the user can view a team (All-Units, or at least one member is in their unit scope).
	 *
	 * @param array<string, mixed> $scope
	 * @param array<string, mixed> $team
	 */
	public function can_view_team( array $scope, array $team ): bool {
		if ( ! empty( $scope['is_all'] ) ) {
			return true;
		}
		$members = is_array( $team['members'] ?? null ) ? $team['members'] : array();
		foreach ( $members as $m ) {
			if ( is_array( $m ) && $this->is_member_in_scope( $scope, $m ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @return array{
	 *   is_all: bool,
	 *   unit_ids: array<int, int>,
	 *   unit_names: array<int, string>,
	 *   scope_labels: array<int, string>,
	 *   has_any_scope: bool
	 * }
	 */
	private function empty_scope(): array {
		return array(
			'is_all'        => false,
			'unit_ids'      => array(),
			'unit_names'    => array(),
			'scope_labels'  => array(),
			'has_any_scope' => false,
		);
	}
}
