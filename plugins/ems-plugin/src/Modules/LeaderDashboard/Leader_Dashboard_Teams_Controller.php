<?php
declare(strict_types=1);

namespace EMS\Modules\LeaderDashboard;

use EMS\Core\Feature_Flags;
use EMS\Data\Expedition_Repository;
use EMS\Modules\Expeditions\Services\TeamReportService;
use EMS\Services\LeaderAccessScopeService;

/**
 * Read-only REST controller for the Leader Dashboard Teams tab.
 *
 * Owned by LeaderDashboardModule (keeping PortalModule decoupled), enforces:
 * - Coordinator visibility gate (ems_leader_teams_visibility: hidden | review | confirmed)
 * - Expeditions module feature-flag fault isolation
 * - Unit / All-Units scoping via LeaderAccessScopeService
 * - Cross-unit field redaction (other-unit teammates reduced to Name + Unit only)
 */
class Leader_Dashboard_Teams_Controller {

	private LeaderAccessScopeService $scope_service;
	private ?TeamReportService $report_service;
	private ?Expedition_Repository $expedition_repo;

	public function __construct(
		?LeaderAccessScopeService $scope_service = null,
		?TeamReportService $report_service = null,
		?Expedition_Repository $expedition_repo = null
	) {
		$this->scope_service   = $scope_service ?? new LeaderAccessScopeService();
		$this->report_service  = $report_service;
		$this->expedition_repo = $expedition_repo;
	}

	public function register_routes(): void {
		register_rest_route(
			'ems/v1',
			'/leader-dashboard/teams',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_teams' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);
	}

	public function check_permission(): bool {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		if (
			current_user_can( 'manage_options' )
			|| current_user_can( 'view_all_ems_units' )
			|| current_user_can( 'access_ems_leader_portal' )
		) {
			return true;
		}
		$scope = $this->scope_service->resolve( (int) get_current_user_id() );
		return ! empty( $scope['has_any_scope'] );
	}

	public function get_teams( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$user_id  = (int) get_current_user_id();
		$is_admin = current_user_can( 'manage_options' );
		$scope    = $this->scope_service->resolve( $user_id );

		$visibility = strtolower( trim( (string) get_option( 'ems_leader_teams_visibility', 'hidden' ) ) );
		if ( ! in_array( $visibility, array( 'hidden', 'review', 'confirmed' ), true ) ) {
			$visibility = 'hidden';
		}

		// Fault isolation: if the Expeditions module is disabled, degrade gracefully.
		if ( ! Feature_Flags::is_enabled( 'expeditions' ) ) {
			return new \WP_REST_Response(
				array(
					'visibility'          => 'unavailable',
					'is_admin'            => $is_admin,
					'scope_labels'        => $scope['scope_labels'],
					'is_all_units'        => $scope['is_all'],
					'events_legend'       => array(),
					'paired_rows'         => array(),
					'unpaired_qualifiers' => array(),
				),
				200
			);
		}

		if ( $visibility === 'hidden' && ! $is_admin ) {
			return new \WP_REST_Response(
				array(
					'visibility'          => 'hidden',
					'is_admin'            => false,
					'scope_labels'        => $scope['scope_labels'],
					'is_all_units'        => $scope['is_all'],
					'events_legend'       => array(),
					'paired_rows'         => array(),
					'unpaired_qualifiers' => array(),
				),
				200
			);
		}

		$levels    = $this->parse_levels( (string) ( $request->get_param( 'dofe_level' ) ?? 'all' ) );
		$transport = sanitize_text_field( (string) ( $request->get_param( 'transport_mode' ) ?? 'hillwalking' ) );

		$report_svc = $this->report_service ?? new TeamReportService();
		$report     = $report_svc->build_report_data( $levels, $transport );

		$filtered_pairs = array();
		foreach ( (array) ( $report['paired_rows'] ?? array() ) as $pair ) {
			$practice  = is_array( $pair['practice'] ?? null ) ? $pair['practice'] : null;
			$qualifier = is_array( $pair['qualifier'] ?? null ) ? $pair['qualifier'] : null;

			if ( $visibility === 'confirmed' && ! $is_admin ) {
				if ( $practice !== null && ! $this->is_team_confirmed( $practice ) ) {
					$practice = null;
				}
				if ( $qualifier !== null && ! $this->is_team_confirmed( $qualifier ) ) {
					$qualifier = null;
				}
				if ( $practice === null && $qualifier === null ) {
					continue;
				}
			}

			$can_see_p = $practice !== null && $this->scope_service->can_view_team( $scope, $practice );
			$can_see_q = $qualifier !== null && $this->scope_service->can_view_team( $scope, $qualifier );
			if ( ! $can_see_p && ! $can_see_q ) {
				continue;
			}

			$unified = is_array( $pair['unified_members'] ?? null ) ? $pair['unified_members'] : array();
			$redacted_unified = array();
			foreach ( $unified as $m ) {
				if ( is_array( $m ) ) {
					$redacted_unified[] = $this->redact_member( $scope, $m );
				}
			}

			$filtered_pairs[] = array(
				'practice'        => $practice !== null ? $this->summarize_team_header( $practice ) : null,
				'qualifier'       => $qualifier !== null ? $this->summarize_team_header( $qualifier ) : null,
				'split_count'     => (int) ( $pair['split_count'] ?? 0 ),
				'unified_members' => $redacted_unified,
			);
		}

		$filtered_unpaired = array();
		foreach ( (array) ( $report['unpaired_qualifiers'] ?? array() ) as $uq ) {
			if ( ! is_array( $uq ) ) {
				continue;
			}
			if ( $visibility === 'confirmed' && ! $is_admin && ! $this->is_team_confirmed( $uq ) ) {
				continue;
			}
			if ( ! $this->scope_service->can_view_team( $scope, $uq ) ) {
				continue;
			}

			$redacted_members = array();
			foreach ( (array) ( $uq['members'] ?? array() ) as $m ) {
				if ( is_array( $m ) ) {
					$redacted_members[] = $this->redact_member( $scope, array_merge( $m, array( 'membership' => 'qualifier_only' ) ) );
				}
			}

			$filtered_unpaired[] = array(
				'practice'        => null,
				'qualifier'       => $this->summarize_team_header( $uq ),
				'split_count'     => 0,
				'unified_members' => $redacted_members,
			);
		}

		$available_scopes = $this->resolve_available_scopes();

		return new \WP_REST_Response(
			array(
				'visibility'          => $visibility,
				'is_admin'            => $is_admin,
				'scope_labels'        => $scope['scope_labels'],
				'is_all_units'        => $scope['is_all'],
				'available_scopes'    => $available_scopes,
				'events_legend'       => $report['events_legend'] ?? array(),
				'paired_rows'         => $filtered_pairs,
				'unpaired_qualifiers' => $filtered_unpaired,
			),
			200
		);
	}

	/**
	 * Computes scheduled DofE levels and transport modes from active non-archived expeditions.
	 *
	 * @return array{levels: array<int, string>, transports: array<int, string>, by_level: array<string, array<int, string>>}
	 */
	private function resolve_available_scopes(): array {
		$repo = $this->expedition_repo;
		if ( $repo === null ) {
			if ( ! function_exists( 'get_posts' ) ) {
				return array( 'levels' => array(), 'transports' => array(), 'by_level' => array() );
			}
			$repo = new Expedition_Repository();
		}

		$level_order     = array( 'bronze', 'silver', 'gold' );
		$transport_order = array( 'hillwalking', 'biking', 'paddling' );
		$levels_found    = array();
		$modes_found     = array();
		$by_level        = array();

		foreach ( $repo->list_all_chronological() as $ev ) {
			$status = strtolower( trim( (string) ( $ev['ems_status'] ?? '' ) ) );
			if ( $status === 'archived' ) {
				continue;
			}
			$type = strtolower( trim( (string) ( $ev['ems_type'] ?? '' ) ) );
			if ( $type !== 'practice' && $type !== 'qualifying' && $type !== 'qualifier' ) {
				continue;
			}
			$lvl  = strtolower( trim( (string) ( $ev['ems_level'] ?? '' ) ) );
			$mode = $this->normalize_ui_transport( (string) ( $ev['ems_transport'] ?? 'hillwalking' ) );

			if ( ! in_array( $mode, $transport_order, true ) ) {
				continue;
			}

			$ev_levels = $lvl === 'multiple' ? $level_order : ( in_array( $lvl, $level_order, true ) ? array( $lvl ) : array() );
			foreach ( $ev_levels as $l ) {
				$levels_found[ $l ]      = true;
				$modes_found[ $mode ]    = true;
				$by_level[ $l ][ $mode ] = true;
			}
		}

		$ordered_levels = array_values( array_filter( $level_order, static fn( string $l ): bool => isset( $levels_found[ $l ] ) ) );
		$ordered_modes  = array_values( array_filter( $transport_order, static fn( string $m ): bool => isset( $modes_found[ $m ] ) ) );
		$ordered_by_lvl = array();
		foreach ( $ordered_levels as $l ) {
			$ordered_by_lvl[ $l ] = array_values(
				array_filter( $transport_order, static fn( string $m ): bool => isset( $by_level[ $l ][ $m ] ) )
			);
		}

		return array(
			'levels'     => $ordered_levels,
			'transports' => $ordered_modes,
			'by_level'   => $ordered_by_lvl,
		);
	}

	private function normalize_ui_transport( string $raw ): string {
		$n = strtolower( trim( $raw ) );
		if ( $n === 'foot' || $n === 'walking' || $n === 'hillwalking' ) {
			return 'hillwalking';
		}
		if ( $n === 'bike' || $n === 'cycling' || $n === 'biking' ) {
			return 'biking';
		}
		if ( $n === 'canoe' || $n === 'paddle' || $n === 'paddling' ) {
			return 'paddling';
		}
		return $n;
	}

	/**
	 * Strips sensitive/non-essential fields for teammates outside the leader's own unit scope.
	 *
	 * @param array<string, mixed> $scope
	 * @param array<string, mixed> $member
	 * @return array<string, mixed>
	 */
	private function redact_member( array $scope, array $member ): array {
		$in_scope = $this->scope_service->is_member_in_scope( $scope, $member );

		if ( ! $in_scope ) {
			return array(
				'explorer_name' => (string) ( $member['explorer_name'] ?? '' ),
				'unit_name'     => (string) ( $member['unit_name'] ?? 'Unassigned' ),
				'membership'    => (string) ( $member['membership'] ?? 'both' ),
				'is_own_scope'  => false,
			);
		}

		$result = array(
			'explorer_name'         => (string) ( $member['explorer_name'] ?? '' ),
			'unit_name'             => (string) ( $member['unit_name'] ?? 'Unassigned' ),
			'membership'            => (string) ( $member['membership'] ?? 'both' ),
			'is_own_scope'          => true,
			'has_valid_first_aid'   => ! empty( $member['has_valid_first_aid'] ),
			'practice_unavailable'  => ! empty( $member['practice_unavailable'] ),
			'qualifier_unavailable' => ! empty( $member['qualifier_unavailable'] ),
			'practice_alt_codes'    => (array) ( $member['practice_alt_codes'] ?? $member['alternate_codes'] ?? array() ),
			'qualifier_alt_codes'   => (array) ( $member['qualifier_alt_codes'] ?? array() ),
			'other_stage_team_code' => $member['other_stage_team_code'] ?? null,
			'offer_badge'           => (string) ( $member['offer_badge'] ?? 'Draft' ),
		);

		// ASN status flag (never free-text notes) is shown only for All-Units leaders/admins.
		if ( ! empty( $scope['is_all'] ) ) {
			$result['has_asn']    = ! empty( $member['has_asn'] );
			$result['asn_status'] = $member['asn_status'] ?? null;
		}

		return $result;
	}

	/**
	 * @param array<string, mixed> $team
	 * @return array<string, mixed>
	 */
	private function summarize_team_header( array $team ): array {
		return array(
			'team_post_id'     => (int) ( $team['team_post_id'] ?? 0 ),
			'name'             => (string) ( $team['name'] ?? '' ),
			'expedition_code'  => (string) ( $team['expedition_code'] ?? '' ),
			'expedition_title' => (string) ( $team['expedition_title'] ?? '' ),
			'start_date'       => (string) ( $team['start_date'] ?? '' ),
			'date_label'       => (string) ( $team['date_label'] ?? '' ),
			'stage'            => (string) ( $team['stage'] ?? 'practice' ),
			'dofe_level'       => (string) ( $team['dofe_level'] ?? '' ),
			'member_count'     => (int) ( $team['member_count'] ?? 0 ),
			'size_ok'          => ! empty( $team['size_ok'] ),
			'fa_count'         => (int) ( $team['fa_count'] ?? 0 ),
			'fa_ok'            => ! empty( $team['fa_ok'] ),
		);
	}

	/**
	 * @param array<string, mixed> $team
	 */
	private function is_team_confirmed( array $team ): bool {
		foreach ( (array) ( $team['members'] ?? array() ) as $m ) {
			$notif = strtolower( (string) ( $m['notification_status'] ?? 'draft' ) );
			$offer = strtolower( (string) ( $m['offer_status'] ?? 'pending' ) );
			if ( $notif === 'notified' || $offer === 'accepted' ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @return array<int, string>
	 */
	private function parse_levels( string $raw ): array {
		$cleaned = strtolower( trim( sanitize_text_field( $raw ) ) );
		$allowed = array( 'bronze', 'silver', 'gold' );
		if ( $cleaned === '' || $cleaned === 'all' ) {
			return $allowed;
		}
		$out = array();
		foreach ( explode( ',', $cleaned ) as $part ) {
			$norm = trim( $part );
			if ( in_array( $norm, $allowed, true ) && ! in_array( $norm, $out, true ) ) {
				$out[] = $norm;
			}
		}
		return ! empty( $out ) ? $out : $allowed;
	}
}
