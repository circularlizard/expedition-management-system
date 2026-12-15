<?php
declare(strict_types=1);

namespace EMS\Modules\Expeditions\Rest;

use EMS\Core\Feature_Flags;
use EMS\Data\Expedition_Repository;
use EMS\Data\Team_Member_Repository;
use EMS\Data\Team_Repository;
use EMS\Modules\Expeditions\Services\TeamReadinessService;
use EMS\Modules\Expeditions\Services\TeamReportPdfGenerator;
use EMS\Modules\Expeditions\Services\TeamReportService;
use EMS\Modules\Expeditions\Services\TeamSolverService;
use EMS\Modules\Expeditions\Services\WishlistMatcherService;
use EMS\Modules\Expeditions\Services\WishlistPreferenceRepository;
use EMS\Modules\Notifications\Services\ExpeditionOfferDispatcher;
use EMS\Modules\Notifications\Services\NotificationDispatcher;
use EMS\Modules\Signups\Services\SignupStatusTransitionService;

/**
 * REST Controller for Event-Team Builder, Team Readiness, Offer Queries, and Notifications.
 */
class TeamController {

	private const NAMESPACE = 'ems/v1';

	private Expedition_Repository $expeditions;
	private Team_Repository $teams;
	private Team_Member_Repository $team_members;
	private ?SignupStatusTransitionService $transitions;
	private ?WishlistPreferenceRepository $preference_repo;
	private ?WishlistMatcherService $wishlist_matcher;
	private ?TeamSolverService $team_solver;
	private ?TeamReportService $report_service;

	public function __construct(
		?Expedition_Repository $expeditions = null,
		?Team_Repository $teams = null,
		?Team_Member_Repository $team_members = null,
		?SignupStatusTransitionService $transitions = null,
		?WishlistPreferenceRepository $preference_repo = null,
		?WishlistMatcherService $wishlist_matcher = null,
		?TeamSolverService $team_solver = null,
		?TeamReportService $report_service = null
	) {
		$this->expeditions      = $expeditions ?? new Expedition_Repository();
		$this->teams            = $teams ?? new Team_Repository();
		$this->team_members     = $team_members ?? new Team_Member_Repository();
		$this->transitions      = $transitions;
		$this->preference_repo  = $preference_repo;
		$this->wishlist_matcher = $wishlist_matcher;
		$this->team_solver      = $team_solver;
		$this->report_service   = $report_service;
	}

	private function get_report_service(): TeamReportService {
		if ( $this->report_service === null ) {
			$this->report_service = new TeamReportService(
				$this->expeditions,
				null,
				$this->get_preference_repo()
			);
		}
		return $this->report_service;
	}

	private function get_preference_repo(): WishlistPreferenceRepository {
		if ( $this->preference_repo === null ) {
			$this->preference_repo = new WishlistPreferenceRepository();
		}
		return $this->preference_repo;
	}

	private function get_wishlist_matcher(): WishlistMatcherService {
		if ( $this->wishlist_matcher === null ) {
			$this->wishlist_matcher = new WishlistMatcherService( null, $this->get_preference_repo() );
		}
		return $this->wishlist_matcher;
	}

	private function get_team_solver(): TeamSolverService {
		if ( $this->team_solver === null ) {
			$this->team_solver = new TeamSolverService(
				null,
				$this->get_preference_repo(),
				$this->get_wishlist_matcher(),
				$this->teams
			);
		}
		return $this->team_solver;
	}

	private function get_transitions(): SignupStatusTransitionService {
		if ( $this->transitions === null ) {
			$this->transitions = new SignupStatusTransitionService();
		}
		return $this->transitions;
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/teams-builder',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_teams' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/teams',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_team' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/teams/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_team' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array( 'id' => $this->id_arg() ),
			),
			true
		);

		register_rest_route(
			self::NAMESPACE,
			'/teams/(?P<id>\d+)/members',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'add_team_members' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array( 'id' => $this->id_arg() ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/teams/(?P<id>\d+)/members/(?P<expedition_signup_id>\d+)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'remove_team_member' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'id'                   => $this->id_arg(),
					'expedition_signup_id' => $this->id_arg(),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/teams/(?P<id>\d+)/members/move',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'move_team_member' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array( 'id' => $this->id_arg() ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/teams/(?P<id>\d+)/copy-to-event',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'copy_team_to_event' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array( 'id' => $this->id_arg() ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/teams/(?P<id>\d+)/move',
			array(
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'move_team' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array( 'id' => $this->id_arg() ),
			),
			true
		);

		register_rest_route(
			self::NAMESPACE,
			'/teams/bulk-move',
			array(
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'bulk_move_teams' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/teams/bulk-copy',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'bulk_copy_teams' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/teams/resync-qualifier',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'resync_qualifier' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/teams/resolve-query',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'resolve_member_query' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/teams-readiness',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_teams_readiness' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/expeditions/teams-readiness',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_teams_readiness' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/notifications/expedition-offers/preview',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview_notifications' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/notifications/expedition-offers/dispatch',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'dispatch_notifications' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/expeditions/notifications/preview',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview_notifications' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/expeditions/notifications/dispatch',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'dispatch_notifications' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/preferences/parse',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'parse_preferences' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/preferences/queue',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_preferences_queue' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/preferences/candidates',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_preference_candidates' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/preferences/genders',
			array(
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'update_preference_genders' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/preferences/(?P<source_signup_id>\d+)',
			array(
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'update_preference_decisions' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array( 'source_signup_id' => $this->id_arg() ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/teams/solver/weights',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_solver_weights' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_solver_weights' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/teams/solver/expeditions',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_solver_expeditions' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/teams/solver/propose',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'propose_teams' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/teams/solver/apply',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'apply_proposed_teams' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/teams-builder/report-pdf',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'export_teams_report_pdf' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/teams-builder/conflict-solutions',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_conflict_solutions' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/teams/swap-members',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'swap_team_members' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);
	}

	public function check_permission(): bool {
		return current_user_can( 'manage_options' );
	}

	public function list_teams( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$filter_level     = strtolower( sanitize_text_field( (string) ( $request->get_param( 'dofe_level' ) ?? '' ) ) );
		$filter_transport = $this->normalize_transport( (string) ( $request->get_param( 'transport_mode' ) ?? '' ) );

		$team_posts = get_posts(
			array(
				'post_type'      => 'team',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);

		if ( ! is_array( $team_posts ) || empty( $team_posts ) ) {
			return new \WP_REST_Response( array(), 200 );
		}

		global $wpdb;
		$tm_table        = $wpdb->prefix . 'ems_team_members';
		$signups_table   = $wpdb->prefix . 'ems_expedition_signups';
		$explorers_table = $wpdb->prefix . 'ems_osm_explorers';

		$gender_map = $this->get_preference_repo()->getGenderMap();
		$results    = array();
		foreach ( $team_posts as $tp ) {
			$tid       = (int) $tp->ID;
			$team_code = trim( (string) get_post_meta( $tid, 'ems_team_code', true ) );
			if ( strtoupper( $team_code ) === 'UNALLOCATED' || strtoupper( trim( (string) $tp->post_title ) ) === 'UNALLOCATED' ) {
				continue;
			}

			$exp_id = (int) $tp->post_parent;
			if ( $exp_id <= 0 ) {
				continue;
			}

			$ev_level     = strtolower( trim( (string) get_post_meta( $exp_id, 'ems_level', true ) ) );
			$ev_transport = $this->normalize_transport( (string) ( get_post_meta( $exp_id, 'ems_transport', true ) ?: 'foot' ) );
			$ev_type      = strtolower( trim( (string) get_post_meta( $exp_id, 'ems_type', true ) ) );
			$stage        = match ( $ev_type ) {
				'training' => 'training',
				'practice' => 'practice',
				default    => 'qualifier',
			};

			if ( $filter_level !== '' && $filter_level !== 'all' && $ev_level !== $filter_level && $ev_level !== 'multiple' ) {
				continue;
			}
			if ( $filter_transport !== '' && $filter_transport !== 'all' && $ev_transport !== $filter_transport ) {
				continue;
			}

			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT tm.id, tm.team_post_id, tm.expedition_signup_id,
						COALESCE(NULLIF(s.scout_id, 0), tm.scout_id) AS scout_id,
						tm.availability_override, tm.notification_status, tm.offer_status, tm.offer_query_message, tm.offer_responded_at,
						s.unit_id, s.unit_name, s.dofe_level, s.first_aid_status, s.first_aid_expiry,
						s.expedition_preferences, s.additional_support_needs, s.asn_validated, s.explorer_email, s.parent_email,
						COALESCE(NULLIF(e.first_name, ''), s.explorer_first_name, '') AS first_name,
						COALESCE(NULLIF(e.last_name, ''), s.explorer_last_name, '') AS last_name,
						e.first_aid_level, e.wp_user_id
					FROM {$tm_table} tm
					LEFT JOIN {$signups_table} s ON tm.expedition_signup_id = s.id
					LEFT JOIN {$explorers_table} e ON (COALESCE(NULLIF(s.scout_id, 0), tm.scout_id) > 0 AND COALESCE(NULLIF(s.scout_id, 0), tm.scout_id) = e.scout_id)
					WHERE tm.team_post_id = %d
					ORDER BY tm.id ASC",
					$tid
				),
				ARRAY_A
			) ?: array();

			$signup_ids = array_values(
				array_filter(
					array_map( static fn( array $r ): int => (int) ( $r['expedition_signup_id'] ?? 0 ), $rows ),
					static fn( int $id ): bool => $id > 0
				)
			);
			$edges_map = ! empty( $signup_ids ) ? $this->get_preference_repo()->getEdgesMapForSignups( $signup_ids ) : array();

			$members = array();
			foreach ( $rows as $r ) {
				$exp_signup_id = (int) ( $r['expedition_signup_id'] ?? 0 );
				$members[]     = array(
					'id'                       => (int) $r['id'],
					'team_post_id'             => $tid,
					'expedition_signup_id'     => $exp_signup_id,
					'scout_id'                 => (int) ( $r['scout_id'] ?? 0 ),
					'availability_override'    => $r['availability_override'] ?? null,
					'notification_status'      => (string) ( $r['notification_status'] ?? 'draft' ),
					'offer_status'             => (string) ( $r['offer_status'] ?? 'pending' ),
					'offer_query_message'      => $r['offer_query_message'] ?? null,
					'offer_responded_at'       => $r['offer_responded_at'] ?? null,
					'unit_id'                  => isset( $r['unit_id'] ) ? (int) $r['unit_id'] : null,
					'unit_name'                => $r['unit_name'] ?? null,
					'gender'                   => $gender_map[ $exp_signup_id ] ?? '',
					'first_name'               => (string) ( $r['first_name'] ?? '' ),
					'last_name'                => (string) ( $r['last_name'] ?? '' ),
					'explorer_email'           => (string) ( $r['explorer_email'] ?? '' ),
					'parent_email'             => $r['parent_email'] ?? null,
					'dofe_level'               => $ev_level,
					'expedition_preferences'   => $r['expedition_preferences'] ?? null,
					'teammate_preferences'     => $edges_map[ $exp_signup_id ] ?? array(),
					'additional_support_needs' => $r['additional_support_needs'] ?? null,
					'asn_validated'            => isset( $r['asn_validated'] ) ? (int) $r['asn_validated'] : null,
					'first_aid_status'         => (string) ( $r['first_aid_status'] ?? 'none' ),
					'first_aid_expiry'         => $r['first_aid_expiry'] ?? null,
					'first_aid_level'          => $r['first_aid_level'] ?? null,
					'wp_user_id'               => isset( $r['wp_user_id'] ) ? (int) $r['wp_user_id'] : null,
				);
			}

			$results[] = array(
				'id'               => $tid,
				'team_post_id'     => $tid,
				'name'             => $team_code !== '' ? $team_code : (string) $tp->post_title,
				'team_code'        => $team_code !== '' ? $team_code : (string) $tp->post_title,
				'expedition_id'    => $exp_id,
				'expedition_code'  => (string) ( get_post_meta( $exp_id, 'ems_event_code', true ) ?: get_post_meta( $exp_id, 'ems_expedition_code', true ) ?: '' ),
				'expedition_title' => (string) get_the_title( $exp_id ),
				'start_date'       => (string) get_post_meta( $exp_id, 'ems_start_date', true ),
				'end_date'         => (string) get_post_meta( $exp_id, 'ems_end_date', true ),
				'stage'            => $stage,
				'dofe_level'       => $ev_level,
				'transport_mode'   => $ev_transport,
				'members'          => $members,
				'member_count'     => count( $members ),
			);
		}

		return new \WP_REST_Response( $results, 200 );
	}

	public function create_team( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body          = $this->get_request_body( $request );
		$expedition_id = (int) ( $body['expedition_id'] ?? 0 );
		$team_code     = sanitize_text_field( (string) ( $body['team_code'] ?? '' ) );

		if ( $expedition_id <= 0 ) {
			return $this->error( 'ems_invalid_expedition', 'expedition_id is required.', 400 );
		}

		$event = $this->expeditions->get_by_id( $expedition_id );
		if ( ! $event ) {
			return $this->error( 'ems_event_not_found', 'Expedition not found.', 404 );
		}

		$event_code = (string) ( $event['ems_event_code'] ?? $event['ems_expedition_code'] ?? '' );
		$new_id     = $this->teams->create( $expedition_id, $event_code, $team_code !== '' ? $team_code : null );

		return new \WP_REST_Response(
			array(
				'id'           => $new_id,
				'team_post_id' => $new_id,
				'name'         => (string) get_post_meta( $new_id, 'ems_team_code', true ) ?: (string) get_the_title( $new_id ),
			),
			201
		);
	}

	public function delete_team( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$team_post_id = absint( $request->get_param( 'id' ) );
		$post         = get_post( $team_post_id );
		if ( ! $post || $post->post_type !== 'team' ) {
			return $this->error( 'ems_team_not_found', 'Team not found.', 404 );
		}

		global $wpdb;
		$tm_table = $wpdb->prefix . 'ems_team_members';
		$members  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT scout_id, expedition_signup_id, notification_status FROM {$tm_table} WHERE team_post_id = %d",
				$team_post_id
			),
			ARRAY_A
		) ?: array();

		foreach ( $members as $m ) {
			$notif = strtolower( (string) ( $m['notification_status'] ?? 'draft' ) );
			if ( $notif === 'notified' || $notif === 're_notify_needed' ) {
				return $this->error( 'ems_team_notified', 'Cannot delete a team that has notified members.', 409 );
			}
		}

		$wpdb->delete( $tm_table, array( 'team_post_id' => $team_post_id ), array( '%d' ) );
		wp_trash_post( $team_post_id );

		foreach ( $members as $m ) {
			$this->get_transitions()->on_team_member_removed(
				(int) ( $m['expedition_signup_id'] ?? 0 ),
				(int) ( $m['scout_id'] ?? 0 )
			);
		}

		return new \WP_REST_Response( array( 'deleted' => true, 'id' => $team_post_id ), 200 );
	}

	public function add_team_members( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$team_post_id = absint( $request->get_param( 'id' ) );
		$post         = get_post( $team_post_id );
		if ( ! $post || $post->post_type !== 'team' ) {
			return $this->error( 'ems_team_not_found', 'Team not found.', 404 );
		}

		$body       = $this->get_request_body( $request );
		$raw_ids    = (array) ( $body['expedition_signup_ids'] ?? array() );
		if ( empty( $raw_ids ) && ! empty( $body['expedition_signup_id'] ) ) {
			$raw_ids = array( $body['expedition_signup_id'] );
		}
		$signup_ids = array_values( array_unique( array_filter( array_map( 'absint', $raw_ids ) ) ) );

		// Support legacy { scout_id } payloads as a fallback.
		if ( empty( $signup_ids ) && ! empty( $body['scout_id'] ) ) {
			$legacy_scout_id = absint( $body['scout_id'] );
			if ( $legacy_scout_id <= 0 ) {
				return $this->error( 'ems_invalid_scout_id', 'Cannot allocate unmatched explorer without a Scout ID.', 400 );
			}
			try {
				$this->team_members->assign( $team_post_id, $legacy_scout_id, (int) get_current_user_id(), 0 );
				$this->get_transitions()->on_team_member_added( $team_post_id, 0, $legacy_scout_id );
				return new \WP_REST_Response( array( 'added' => 1 ), 201 );
			} catch ( \InvalidArgumentException $e ) {
				return $this->error( 'ems_member_already_in_team', $e->getMessage(), 409 );
			}
		}

		if ( empty( $signup_ids ) ) {
			return $this->error( 'ems_missing_members', 'expedition_signup_ids is required.', 400 );
		}

		global $wpdb;
		$tm_table = $wpdb->prefix . 'ems_team_members';
		$added    = 0;
		$user_id  = (int) get_current_user_id();

		foreach ( $signup_ids as $signup_id ) {
			$signup = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT id, scout_id FROM {$wpdb->prefix}ems_expedition_signups WHERE id = %d LIMIT 1",
					$signup_id
				),
				ARRAY_A
			);
			if ( ! $signup ) {
				continue;
			}
			$scout_id = (int) ( $signup['scout_id'] ?? 0 );
			$exists   = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$tm_table} WHERE team_post_id = %d AND (expedition_signup_id = %d OR (%d > 0 AND scout_id = %d)) LIMIT 1",
					$team_post_id,
					$signup_id,
					$scout_id,
					$scout_id
				)
			);
			if ( $exists ) {
				continue;
			}
			$wpdb->insert(
				$tm_table,
				array(
					'team_post_id'         => $team_post_id,
					'scout_id'             => $scout_id,
					'user_id'              => 0,
					'expedition_signup_id' => $signup_id,
					'notification_status'  => 'draft',
					'added_by'             => $user_id,
					'added_at'             => current_time( 'mysql', true ),
				),
				array( '%d', '%d', '%d', '%d', '%s', '%d', '%s' )
			);
			$this->get_transitions()->on_team_member_added( $team_post_id, $signup_id, $scout_id );
			++$added;
		}

		return new \WP_REST_Response( array( 'added' => $added ), 200 );
	}

	public function remove_team_member( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$team_post_id         = absint( $request->get_param( 'id' ) );
		$expedition_signup_id = absint( $request->get_param( 'expedition_signup_id' ) );

		if ( $expedition_signup_id <= 0 ) {
			return $this->error( 'ems_invalid_member', 'A valid expedition_signup_id or scout_id is required.', 400 );
		}

		global $wpdb;
		$tm_table = $wpdb->prefix . 'ems_team_members';
		$removed  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT scout_id, expedition_signup_id FROM {$tm_table} WHERE team_post_id = %d AND (expedition_signup_id = %d OR (%d > 0 AND scout_id = %d))",
				$team_post_id,
				$expedition_signup_id,
				$expedition_signup_id,
				$expedition_signup_id
			),
			ARRAY_A
		) ?: array();

		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$tm_table} WHERE team_post_id = %d AND (expedition_signup_id = %d OR (%d > 0 AND scout_id = %d))",
				$team_post_id,
				$expedition_signup_id,
				$expedition_signup_id,
				$expedition_signup_id
			)
		);

		if ( (int) $deleted > 0 ) {
			foreach ( $removed as $r ) {
				$this->get_transitions()->on_team_member_removed(
					(int) ( $r['expedition_signup_id'] ?? 0 ),
					(int) ( $r['scout_id'] ?? 0 )
				);
			}
		}

		return new \WP_REST_Response( array( 'removed' => (int) $deleted > 0 ), 200 );
	}

	public function move_team_member( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$source_team_id       = absint( $request->get_param( 'id' ) );
		$body                 = $this->get_request_body( $request );
		$target_team_id       = absint( $body['target_team_id'] ?? 0 );
		$expedition_signup_id = absint( $body['expedition_signup_id'] ?? 0 );
		$scout_id             = absint( $body['scout_id'] ?? 0 );

		$result = $this->execute_member_move( $source_team_id, $target_team_id, $expedition_signup_id, $scout_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new \WP_REST_Response( $result, 200 );
	}

	/**
	 * Batch-apply selected Qualifier sync actions (move / assign) to align Qualifier teams with Practice.
	 */
	public function resync_qualifier( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body    = $this->get_request_body( $request );
		$actions = $body['actions'] ?? null;

		if ( ! is_array( $actions ) || empty( $actions ) ) {
			return $this->error( 'ems_missing_actions', 'actions array is required.', 400 );
		}

		global $wpdb;
		$tm_table        = $wpdb->prefix . 'ems_team_members';
		$applied_count   = 0;
		$skipped_count   = 0;
		$re_notify_count = 0;
		$errors          = array();

		foreach ( $actions as $idx => $action ) {
			if ( ! is_array( $action ) ) {
				++$skipped_count;
				continue;
			}

			$type      = strtolower( trim( (string) ( $action['type'] ?? '' ) ) );
			$to_id     = absint( $action['to_team_id'] ?? 0 );
			$signup_id = absint( $action['expedition_signup_id'] ?? 0 );
			$scout_id  = absint( $action['scout_id'] ?? 0 );

			if ( $type === 'move' ) {
				$from_id = absint( $action['from_team_id'] ?? 0 );
				$res     = $this->execute_member_move( $from_id, $to_id, $signup_id, $scout_id );
				if ( is_wp_error( $res ) ) {
					$errors[] = array(
						'index'   => $idx,
						'code'    => $res->get_error_code(),
						'message' => $res->get_error_message(),
					);
					continue;
				}
				++$applied_count;
				if ( ( $res['notification_status'] ?? '' ) === 're_notify_needed' ) {
					++$re_notify_count;
				}
			} elseif ( $type === 'assign' ) {
				$target_post = get_post( $to_id );
				if ( ! $target_post || $target_post->post_type !== 'team' || ( $signup_id <= 0 && $scout_id <= 0 ) ) {
					$errors[] = array(
						'index'   => $idx,
						'code'    => 'ems_invalid_assign',
						'message' => 'Valid target team and member ID are required.',
					);
					continue;
				}

				$resolved_scout_id = $scout_id;
				if ( $resolved_scout_id <= 0 && $signup_id > 0 ) {
					$resolved_scout_id = (int) $wpdb->get_var(
						$wpdb->prepare(
							"SELECT scout_id FROM {$wpdb->prefix}ems_expedition_signups WHERE id = %d LIMIT 1",
							$signup_id
						)
					);
				}

				$exists = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT id FROM {$tm_table} WHERE team_post_id = %d AND ((%d > 0 AND expedition_signup_id = %d) OR (%d > 0 AND scout_id = %d)) LIMIT 1",
						$to_id,
						$signup_id,
						$signup_id,
						$resolved_scout_id,
						$resolved_scout_id
					)
				);

				if ( $exists ) {
					++$skipped_count;
					continue;
				}

				$wpdb->insert(
					$tm_table,
					array(
						'team_post_id'         => $to_id,
						'scout_id'             => $resolved_scout_id,
						'user_id'              => 0,
						'expedition_signup_id' => $signup_id > 0 ? $signup_id : null,
						'notification_status'  => 'draft',
						'added_by'             => (int) get_current_user_id(),
						'added_at'             => current_time( 'mysql', true ),
					),
					array( '%d', '%d', '%d', '%d', '%s', '%d', '%s' )
				);
				$this->get_transitions()->on_team_member_added( $to_id, $signup_id, $resolved_scout_id );
				++$applied_count;
			} else {
				++$skipped_count;
			}
		}

		return new \WP_REST_Response(
			array(
				'applied_count'   => $applied_count,
				'skipped_count'   => $skipped_count,
				're_notify_count' => $re_notify_count,
				'errors'          => $errors,
			),
			200
		);
	}

	/**
	 * Move a single member between two teams and preserve/update notification status.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	private function execute_member_move( int $source_team_id, int $target_team_id, int $expedition_signup_id = 0, int $scout_id = 0 ): array|\WP_Error {
		if ( $source_team_id <= 0 || $target_team_id <= 0 ) {
			return $this->error( 'ems_invalid_team', 'Valid source and target team IDs are required.', 400 );
		}
		if ( $source_team_id === $target_team_id ) {
			return $this->error( 'ems_same_team', 'Source and target teams must be different.', 400 );
		}
		if ( $expedition_signup_id <= 0 && $scout_id <= 0 ) {
			return $this->error( 'ems_missing_member', 'expedition_signup_id or scout_id is required.', 400 );
		}

		$source_post = get_post( $source_team_id );
		$target_post = get_post( $target_team_id );
		if ( ! $source_post || $source_post->post_type !== 'team' ) {
			return $this->error( 'ems_team_not_found', 'Source team not found.', 404 );
		}
		if ( ! $target_post || $target_post->post_type !== 'team' ) {
			return $this->error( 'ems_team_not_found', 'Target team not found.', 404 );
		}

		global $wpdb;
		$tm_table = $wpdb->prefix . 'ems_team_members';
		$lookup   = $expedition_signup_id > 0 ? $expedition_signup_id : $scout_id;
		$row      = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, team_post_id, scout_id, user_id, expedition_signup_id, notification_status
				FROM {$tm_table}
				WHERE team_post_id = %d AND (expedition_signup_id = %d OR (%d > 0 AND scout_id = %d))
				LIMIT 1",
				$source_team_id,
				$lookup,
				$lookup,
				$lookup
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return $this->error( 'ems_member_not_found', 'Member not found on source team.', 404 );
		}

		$resolved_signup_id = (int) ( $row['expedition_signup_id'] ?? $expedition_signup_id );
		$resolved_scout_id  = (int) ( $row['scout_id'] ?? $scout_id );
		$resolved_user_id   = (int) ( $row['user_id'] ?? 0 );
		$existing_notif     = strtolower( (string) ( $row['notification_status'] ?? 'draft' ) );
		$new_notif          = in_array( $existing_notif, array( 'notified', 're_notify_needed' ), true )
			? 're_notify_needed'
			: 'draft';

		$already_on_target = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$tm_table}
				WHERE team_post_id = %d AND ((%d > 0 AND expedition_signup_id = %d) OR (%d > 0 AND scout_id = %d))
				LIMIT 1",
				$target_team_id,
				$resolved_signup_id,
				$resolved_signup_id,
				$resolved_scout_id,
				$resolved_scout_id
			)
		);

		$wpdb->delete( $tm_table, array( 'id' => (int) $row['id'] ), array( '%d' ) );

		if ( ! $already_on_target ) {
			$wpdb->insert(
				$tm_table,
				array(
					'team_post_id'         => $target_team_id,
					'scout_id'             => $resolved_scout_id,
					'user_id'              => $resolved_user_id,
					'expedition_signup_id' => $resolved_signup_id > 0 ? $resolved_signup_id : null,
					'notification_status'  => $new_notif,
					'added_by'             => (int) get_current_user_id(),
					'added_at'             => current_time( 'mysql', true ),
				),
				array( '%d', '%d', '%d', '%d', '%s', '%d', '%s' )
			);
		}

		$this->get_transitions()->on_team_member_added( $target_team_id, $resolved_signup_id, $resolved_scout_id );

		return array(
			'moved'               => true,
			'from_team_id'        => $source_team_id,
			'to_team_id'          => $target_team_id,
			'notification_status' => $new_notif,
		);
	}

	public function copy_team_to_event( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$source_team_id       = absint( $request->get_param( 'id' ) );
		$body                 = $this->get_request_body( $request );
		$target_expedition_id = (int) ( $body['target_expedition_id'] ?? 0 );
		$team_code            = sanitize_text_field( (string) ( $body['team_code'] ?? '' ) );

		$result = $this->perform_copy_team_to_event( $source_team_id, $target_expedition_id, $team_code );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new \WP_REST_Response( $result, 201 );
	}

	/**
	 * Copy multiple teams to target expedition(s), strictly creating draft teams/members.
	 */
	public function bulk_copy_teams( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body  = $this->get_request_body( $request );
		$items = array();

		if ( isset( $body['items'] ) && is_array( $body['items'] ) ) {
			foreach ( $body['items'] as $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				$src_id = absint( $entry['source_team_id'] ?? $entry['team_id'] ?? 0 );
				$tgt_id = absint( $entry['target_expedition_id'] ?? $entry['target_event_id'] ?? 0 );
				$code   = sanitize_text_field( (string) ( $entry['team_code'] ?? '' ) );
				if ( $src_id > 0 && $tgt_id > 0 ) {
					$items[] = array(
						'source_team_id'       => $src_id,
						'target_expedition_id' => $tgt_id,
						'team_code'            => $code,
					);
				}
			}
		} elseif ( isset( $body['team_ids'] ) && is_array( $body['team_ids'] ) ) {
			$tgt_id = absint( $body['target_expedition_id'] ?? $body['target_event_id'] ?? 0 );
			if ( $tgt_id <= 0 ) {
				return $this->error( 'ems_invalid_expedition', 'target_expedition_id is required.', 400 );
			}
			foreach ( $body['team_ids'] as $raw_id ) {
				$src_id = absint( $raw_id );
				if ( $src_id > 0 ) {
					$items[] = array(
						'source_team_id'       => $src_id,
						'target_expedition_id' => $tgt_id,
						'team_code'            => '',
					);
				}
			}
		}

		if ( empty( $items ) ) {
			return $this->error( 'ems_invalid_request', 'At least one valid team and target expedition is required.', 400 );
		}

		$created       = array();
		$failed        = array();
		$total_members = 0;

		foreach ( $items as $item ) {
			$res = $this->perform_copy_team_to_event(
				$item['source_team_id'],
				$item['target_expedition_id'],
				$item['team_code']
			);
			if ( is_wp_error( $res ) ) {
				$failed[] = array(
					'source_team_id' => $item['source_team_id'],
					'code'           => $res->get_error_code(),
					'message'        => $res->get_error_message(),
				);
				continue;
			}
			$res['source_team_id'] = $item['source_team_id'];
			$total_members        += (int) ( $res['copied_count'] ?? 0 );
			$created[]             = $res;
		}

		return new \WP_REST_Response(
			array(
				'created_count'        => count( $created ),
				'total_members_copied' => $total_members,
				'failed_count'         => count( $failed ),
				'created'              => $created,
				'failed'               => $failed,
			),
			201
		);
	}

	/**
	 * Shared helper to copy a single team to a target expedition as draft (no emails sent).
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	private function perform_copy_team_to_event( int $source_team_id, int $target_expedition_id, string $team_code = '' ) {
		if ( $source_team_id <= 0 ) {
			return $this->error( 'ems_invalid_team', 'Valid source team ID is required.', 400 );
		}
		if ( $target_expedition_id <= 0 ) {
			return $this->error( 'ems_invalid_expedition', 'target_expedition_id is required.', 400 );
		}

		$event = $this->expeditions->get_by_id( $target_expedition_id );
		if ( ! $event ) {
			return $this->error( 'ems_event_not_found', 'Target expedition not found.', 404 );
		}

		$event_code  = (string) ( $event['ems_event_code'] ?? $event['ems_expedition_code'] ?? '' );
		$new_team_id = $this->teams->create( $target_expedition_id, $event_code, $team_code !== '' ? $team_code : null );

		global $wpdb;
		$tm_table = $wpdb->prefix . 'ems_team_members';
		$members  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT scout_id, user_id, expedition_signup_id FROM {$tm_table} WHERE team_post_id = %d ORDER BY id ASC",
				$source_team_id
			),
			ARRAY_A
		) ?: array();

		$copied  = 0;
		$user_id = (int) get_current_user_id();
		foreach ( $members as $m ) {
			$wpdb->insert(
				$tm_table,
				array(
					'team_post_id'         => $new_team_id,
					'scout_id'             => (int) ( $m['scout_id'] ?? 0 ),
					'user_id'              => (int) ( $m['user_id'] ?? 0 ),
					'expedition_signup_id' => ! empty( $m['expedition_signup_id'] ) ? (int) $m['expedition_signup_id'] : null,
					'notification_status'  => 'draft',
					'added_by'             => $user_id,
					'added_at'             => current_time( 'mysql', true ),
				),
				array( '%d', '%d', '%d', '%d', '%s', '%d', '%s' )
			);
			$this->get_transitions()->on_team_member_added(
				$new_team_id,
				(int) ( $m['expedition_signup_id'] ?? 0 ),
				(int) ( $m['scout_id'] ?? 0 )
			);
			++$copied;
		}

		return array(
			'created'             => true,
			'team_post_id'        => $new_team_id,
			'target_expedition_id'=> $target_expedition_id,
			'name'                => (string) get_post_meta( $new_team_id, 'ems_team_code', true ) ?: (string) get_the_title( $new_team_id ),
			'copied_count'        => $copied,
			'notification_status' => 'draft',
		);
	}

	/**
	 * Move a whole team (with its members) to another compatible expedition event.
	 */
	public function move_team( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$team_id         = absint( $request->get_param( 'id' ) );
		$body            = $this->get_request_body( $request );
		$target_event_id = absint( $body['target_event_id'] ?? $body['target_expedition_id'] ?? 0 );

		$result = $this->perform_move_team( $team_id, $target_event_id, false );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new \WP_REST_Response( $result, 200 );
	}

	/**
	 * Move multiple teams to a target expedition event, optionally skipping teams with notified members.
	 */
	public function bulk_move_teams( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body            = $this->get_request_body( $request );
		$raw_team_ids    = isset( $body['team_ids'] ) && is_array( $body['team_ids'] ) ? $body['team_ids'] : array();
		$target_event_id = absint( $body['target_event_id'] ?? $body['target_expedition_id'] ?? 0 );
		$draft_only      = ! empty( $body['draft_only'] );

		$team_ids = array_values( array_unique( array_filter( array_map( 'absint', $raw_team_ids ) ) ) );
		if ( empty( $team_ids ) || $target_event_id <= 0 ) {
			return $this->error( 'ems_invalid_request', 'Valid team_ids and target_event_id are required.', 400 );
		}

		$moved   = array();
		$skipped = array();
		$failed  = array();

		foreach ( $team_ids as $team_id ) {
			$res = $this->perform_move_team( $team_id, $target_event_id, $draft_only );
			if ( is_wp_error( $res ) ) {
				if ( $res->get_error_code() === 'ems_team_has_notified_members' ) {
					$skipped[] = array(
						'team_post_id' => $team_id,
						'reason'       => 'notified_members',
						'message'      => $res->get_error_message(),
					);
				} else {
					$failed[] = array(
						'team_post_id' => $team_id,
						'code'         => $res->get_error_code(),
						'message'      => $res->get_error_message(),
					);
				}
				continue;
			}
			$moved[] = $res;
		}

		return new \WP_REST_Response(
			array(
				'moved_count'   => count( $moved ),
				'skipped_count' => count( $skipped ),
				'failed_count'  => count( $failed ),
				'moved'         => $moved,
				'skipped'       => $skipped,
				'failed'        => $failed,
			),
			200
		);
	}

	/**
	 * Shared helper to move a single team to a target expedition event.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	private function perform_move_team( int $team_id, int $target_event_id, bool $draft_only ) {
		if ( $team_id <= 0 || $target_event_id <= 0 ) {
			return $this->error( 'ems_invalid_request', 'Valid team ID and target_event_id are required.', 400 );
		}

		$team = $this->teams->get_by_id( $team_id );
		if ( ! $team ) {
			return $this->error( 'ems_team_not_found', 'Team not found.', 404 );
		}

		if ( strtoupper( trim( (string) ( $team['ems_team_code'] ?? '' ) ) ) === 'UNALLOCATED' ) {
			return $this->error( 'ems_cannot_move_unallocated', 'Cannot move the Unallocated pool.', 400 );
		}

		$target = $this->expeditions->get_by_id( $target_event_id );
		if ( ! $target ) {
			return $this->error( 'ems_event_not_found', 'Target expedition not found.', 404 );
		}

		$source_event_id = (int) ( $team['event_id'] ?? 0 );
		$source          = $source_event_id > 0 ? $this->expeditions->get_by_id( $source_event_id ) : null;

		$normalize_stage = static function ( string $raw ): string {
			$t = strtolower( trim( $raw ) );
			if ( $t === 'qualifier' || $t === 'qualifying' ) {
				return 'qualifying';
			}
			return $t;
		};

		if ( $source ) {
			$src_stage = $normalize_stage( (string) ( $source['ems_type'] ?? '' ) );
			$tgt_stage = $normalize_stage( (string) ( $target['ems_type'] ?? '' ) );
			if ( $src_stage !== '' && $tgt_stage !== '' && $src_stage !== $tgt_stage ) {
				return $this->error( 'ems_incompatible_event_type', 'Cannot move between different event types.', 422 );
			}

			$src_level = strtolower( trim( (string) ( $source['ems_level'] ?? '' ) ) );
			$tgt_level = strtolower( trim( (string) ( $target['ems_level'] ?? '' ) ) );
			if ( $src_level !== '' && $tgt_level !== '' && $src_level !== 'multiple' && $tgt_level !== 'multiple' && $src_level !== $tgt_level ) {
				return $this->error( 'ems_incompatible_event_level', 'Cannot move a team to an event with a different award level.', 422 );
			}

			$src_transport = $this->normalize_transport( (string) ( $source['ems_transport'] ?? '' ) );
			$tgt_transport = $this->normalize_transport( (string) ( $target['ems_transport'] ?? '' ) );
			if ( $src_transport !== '' && $tgt_transport !== '' && $src_transport !== $tgt_transport ) {
				return $this->error( 'ems_incompatible_event_transport', 'Cannot move a team to an event with a different mode of transport.', 422 );
			}
		}

		global $wpdb;
		$tm_table = $wpdb->prefix . 'ems_team_members';

		if ( $draft_only ) {
			$notified_count = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$tm_table} WHERE team_post_id = %d AND notification_status = 'notified'",
					$team_id
				)
			);
			if ( $notified_count > 0 ) {
				return $this->error(
					'ems_team_has_notified_members',
					'Team skipped because it contains notified members.',
					409
				);
			}
		}

		$target_event_code = (string) ( $target['ems_event_code'] ?? $target['ems_expedition_code'] ?? '' );

		try {
			$this->teams->move( $team_id, $target_event_id, $target_event_code );
		} catch ( \InvalidArgumentException $e ) {
			return $this->error( 'ems_team_already_in_event', $e->getMessage(), 409 );
		}

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$tm_table} SET notification_status = 're_notify_needed' WHERE team_post_id = %d AND notification_status = 'notified'",
				$team_id
			)
		);
		$re_notify_count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$tm_table} WHERE team_post_id = %d AND notification_status = 're_notify_needed'",
				$team_id
			)
		);

		$updated  = $this->teams->get_by_id( $team_id );
		$new_code = (string) ( $updated['ems_team_code'] ?? $updated['post_title'] ?? '' );

		return array(
			'moved'           => true,
			'team_post_id'    => $team_id,
			'name'            => $new_code,
			'ems_team_code'   => $new_code,
			'from_event_id'   => $source_event_id,
			'to_event_id'     => $target_event_id,
			're_notify_count' => $re_notify_count,
		);
	}

	public function resolve_member_query( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body                 = $this->get_request_body( $request );
		$expedition_signup_id = (int) ( $body['expedition_signup_id'] ?? 0 );
		$team_post_id         = (int) ( $body['team_post_id'] ?? 0 );
		$scout_id             = (int) ( $body['scout_id'] ?? 0 );
		$reply_message        = sanitize_textarea_field( (string) ( $body['reply_message'] ?? '' ) );
		$new_status           = sanitize_key( (string) ( $body['new_status'] ?? 'pending' ) );
		if ( ! in_array( $new_status, array( 'pending', 'accepted' ), true ) ) {
			$new_status = 'pending';
		}

		global $wpdb;
		$tm_table = $wpdb->prefix . 'ems_team_members';
		if ( $expedition_signup_id > 0 ) {
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$tm_table} SET offer_status = %s, offer_query_message = NULL WHERE expedition_signup_id = %d",
					$new_status,
					$expedition_signup_id
				)
			);
		} elseif ( $team_post_id > 0 && $scout_id > 0 ) {
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$tm_table} SET offer_status = %s, offer_query_message = NULL WHERE team_post_id = %d AND scout_id = %d",
					$new_status,
					$team_post_id,
					$scout_id
				)
			);
		} else {
			return $this->error( 'ems_invalid_params', 'Missing expedition_signup_id or team_post_id/scout_id.', 400 );
		}

		if ( $reply_message !== '' && $expedition_signup_id > 0 && function_exists( 'wp_mail' ) ) {
			$signup = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT scout_id, explorer_email, parent_email, explorer_first_name, explorer_last_name FROM {$wpdb->prefix}ems_expedition_signups WHERE id = %d",
					$expedition_signup_id
				),
				ARRAY_A
			);
			if ( $signup ) {
				$candidates = array(
					(string) ( $signup['explorer_email'] ?? '' ),
					(string) ( $signup['parent_email'] ?? '' ),
				);
				$s_scout_id = (int) ( $signup['scout_id'] ?? 0 );
				if ( $s_scout_id > 0 ) {
					$osm_row = $wpdb->get_row(
						$wpdb->prepare(
							"SELECT email1, email2, p1_email1, p1_email2, p2_email1, p2_email2 FROM {$wpdb->prefix}ems_osm_explorers WHERE scout_id = %d LIMIT 1",
							$s_scout_id
						),
						ARRAY_A
					);
					if ( is_array( $osm_row ) ) {
						$candidates = array_merge(
							array(
								(string) ( $osm_row['email1'] ?? '' ),
								(string) ( $osm_row['email2'] ?? '' ),
								(string) ( $osm_row['p1_email1'] ?? '' ),
								(string) ( $osm_row['p1_email2'] ?? '' ),
								(string) ( $osm_row['p2_email1'] ?? '' ),
								(string) ( $osm_row['p2_email2'] ?? '' ),
							),
							$candidates
						);
					}
				}
				$resolver = new \EMS\Modules\Notifications\Services\TemplateRecipientResolver();
				$policy   = array(
					'primary_to' => 'explorer',
					'cc_rules'   => array(
						'linked_parents' => true,
						'second_parent'  => true,
					),
				);
				$context = array(
					'explorer_email' => (string) ( $signup['explorer_email'] ?? '' ),
					'parent_email'   => (string) ( $signup['parent_email'] ?? '' ),
					'osm_email1'     => (string) ( $osm_row['email1'] ?? '' ),
					'osm_email2'     => (string) ( $osm_row['email2'] ?? '' ),
					'osm_p1_email1'  => (string) ( $osm_row['p1_email1'] ?? '' ),
					'osm_p1_email2'  => (string) ( $osm_row['p1_email2'] ?? '' ),
					'osm_p2_email1'  => (string) ( $osm_row['p2_email1'] ?? '' ),
					'osm_p2_email2'  => (string) ( $osm_row['p2_email2'] ?? '' ),
				);
				$envelope = $resolver->resolveEnvelope( $context, $policy );
				$to       = (string) ( $envelope['to'] ?? '' );
				$cc       = (array) ( $envelope['cc'] ?? array() );

				if ( $to !== '' && Feature_Flags::is_enabled( 'notifications' ) ) {
					$name       = trim( ( $signup['explorer_first_name'] ?? '' ) . ' ' . ( $signup['explorer_last_name'] ?? '' ) );
					$subject    = 'Re: Your DofE Expedition Place Offer Query';
					$body_tx    = "Hi {$name},\n\n{$reply_message}\n\nYou can now log back into the Explorer Portal to respond to your Place Offer.\n";
					$dispatcher = new NotificationDispatcher( $wpdb );
					$dispatcher->sendRaw(
						'offer_query_reply',
						$to,
						$subject,
						$body_tx,
						$cc,
						array(),
						array( 'Content-Type: text/plain; charset=UTF-8' ),
						array(
							'trigger_type'       => 'manual',
							'target_scout_id'    => $s_scout_id,
							'target_signup_id'   => $expedition_signup_id,
							'target_signup_type' => 'expedition',
						)
					);
				}
			}
		}

		return new \WP_REST_Response(
			array(
				'resolved'     => true,
				'new_status'   => $new_status,
				'rows_updated' => (int) $updated,
			),
			200
		);
	}

	public function get_teams_readiness( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$filters = array();
		foreach ( array( 'dofe_level', 'transport_mode', 'stage' ) as $key ) {
			$val = $request->get_param( $key );
			if ( is_string( $val ) && $val !== '' ) {
				$filters[ $key ] = sanitize_text_field( $val );
			}
		}
		$exp_id = absint( $request->get_param( 'expedition_id' ) );
		if ( $exp_id > 0 ) {
			$filters['expedition_id'] = $exp_id;
		}

		$readiness = new TeamReadinessService();
		return new \WP_REST_Response( $readiness->getReadiness( $filters ), 200 );
	}

	public function preview_notifications( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( ! Feature_Flags::is_enabled( 'notifications' ) ) {
			return $this->error( 'ems_module_disabled', 'Notifications module is currently disabled.', 503 );
		}
		$dispatcher = new ExpeditionOfferDispatcher();
		try {
			$result = $dispatcher->previewBatch( $this->get_request_body( $request ) );
			return new \WP_REST_Response( $result, 200 );
		} catch ( \InvalidArgumentException $e ) {
			return $this->error( 'ems_invalid_notification_request', $e->getMessage(), 400 );
		}
	}

	public function dispatch_notifications( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( ! Feature_Flags::is_enabled( 'notifications' ) ) {
			return $this->error( 'ems_module_disabled', 'Notifications module is currently disabled.', 503 );
		}
		$dispatcher = new ExpeditionOfferDispatcher();
		try {
			$result = $dispatcher->dispatchBatch( $this->get_request_body( $request ) );
			return new \WP_REST_Response( $result, 200 );
		} catch ( \InvalidArgumentException $e ) {
			return $this->error( 'ems_invalid_notification_request', $e->getMessage(), 400 );
		}
	}

	public function parse_preferences( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body   = $this->get_request_body( $request );
		$result = $this->get_wishlist_matcher()->parseAll( $body );
		return new \WP_REST_Response( $result, 200 );
	}

	public function get_preferences_queue( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$filters = array(
			'dofe_level'     => sanitize_text_field( (string) ( $request->get_param( 'dofe_level' ) ?? '' ) ),
			'transport_mode' => sanitize_text_field( (string) ( $request->get_param( 'transport_mode' ) ?? '' ) ),
			'filter'         => sanitize_text_field( (string) ( $request->get_param( 'filter' ) ?? 'needs_review' ) ),
		);
		return new \WP_REST_Response( $this->get_wishlist_matcher()->getQueue( $filters ), 200 );
	}

	public function get_preference_candidates( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$source_signup_id = absint( $request->get_param( 'source_signup_id' ) );
		if ( $source_signup_id <= 0 ) {
			return $this->error( 'ems_invalid_source_signup', 'source_signup_id is required.', 400 );
		}
		$query      = sanitize_text_field( (string) ( $request->get_param( 'q' ) ?? '' ) );
		$candidates = $this->get_wishlist_matcher()->searchCandidates( $source_signup_id, $query );
		return new \WP_REST_Response( array( 'candidates' => $candidates ), 200 );
	}

	public function update_preference_decisions( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$source_signup_id = absint( $request->get_param( 'source_signup_id' ) );
		if ( $source_signup_id <= 0 ) {
			return $this->error( 'ems_invalid_source_signup', 'source_signup_id is required.', 400 );
		}
		$body      = $this->get_request_body( $request );
		$decisions = is_array( $body['decisions'] ?? null ) ? $body['decisions'] : array();
		$gender    = array_key_exists( 'gender', $body ) ? (string) $body['gender'] : null;
		$result    = $gender !== null
			? $this->get_wishlist_matcher()->saveDecisions( $source_signup_id, $decisions, $gender )
			: $this->get_wishlist_matcher()->saveDecisions( $source_signup_id, $decisions );
		return new \WP_REST_Response( $result, 200 );
	}

	public function update_preference_genders( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body    = $this->get_request_body( $request );
		$genders = is_array( $body['genders'] ?? null ) ? $body['genders'] : array();
		$this->get_preference_repo()->setGenders( $genders );
		return new \WP_REST_Response(
			array(
				'updated' => count( $genders ),
				'genders' => $this->get_preference_repo()->getGenderMap(),
			),
			200
		);
	}

	public function get_solver_weights(): \WP_REST_Response|\WP_Error {
		return new \WP_REST_Response(
			array( 'weights' => $this->get_team_solver()->getSavedWeights() ),
			200
		);
	}

	public function save_solver_weights( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body    = $this->get_request_body( $request );
		$weights = is_array( $body['weights'] ?? null ) ? $body['weights'] : $body;
		return new \WP_REST_Response(
			array( 'weights' => $this->get_team_solver()->saveWeights( $weights ) ),
			200
		);
	}

	public function get_solver_expeditions( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$params = array(
			'scope'          => sanitize_text_field( (string) ( $request->get_param( 'scope' ) ?? 'bucket' ) ),
			'dofe_level'     => sanitize_text_field( (string) ( $request->get_param( 'dofe_level' ) ?? '' ) ),
			'transport_mode' => sanitize_text_field( (string) ( $request->get_param( 'transport_mode' ) ?? '' ) ),
		);
		return new \WP_REST_Response(
			array( 'expeditions' => $this->get_team_solver()->getSelectableExpeditions( $params ) ),
			200
		);
	}

	public function propose_teams( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body   = $this->get_request_body( $request );
		$result = $this->get_team_solver()->propose( $body );
		return new \WP_REST_Response( $result, 200 );
	}

	public function apply_proposed_teams( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body   = $this->get_request_body( $request );
		$result = $this->get_team_solver()->apply( $body );
		return new \WP_REST_Response( $result, 200 );
	}

	public function get_conflict_solutions( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$levels    = $this->parse_levels_param( (string) ( $request->get_param( 'dofe_level' ) ?? 'silver' ) );
		$transport = sanitize_text_field( (string) ( $request->get_param( 'transport_mode' ) ?? 'foot' ) );

		$report = $this->get_report_service()->build_report_data( $levels, $transport );

		return new \WP_REST_Response(
			array(
				'scope'     => $report['scope'] ?? array(),
				'summary'   => $report['conflict_summary'] ?? array(),
				'conflicts' => $report['conflicts'] ?? array(),
			),
			200
		);
	}

	public function export_teams_report_pdf( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$levels    = $this->parse_levels_param( (string) ( $request->get_param( 'dofe_level' ) ?? 'silver' ) );
		$transport = sanitize_text_field( (string) ( $request->get_param( 'transport_mode' ) ?? 'foot' ) );

		$report = $this->get_report_service()->build_report_data( $levels, $transport );

		$level_slug     = count( $levels ) === 3 ? 'all' : implode( '-', $levels );
		$transport_slug = $this->normalize_transport( $transport ) === 'foot' ? 'hillwalking' : $this->normalize_transport( $transport );
		$date_slug      = gmdate( 'Y-m-d' );
		$filename       = sprintf( 'ems-teams-review-%s-%s-%s.pdf', $level_slug ?: 'all', $transport_slug ?: 'all', $date_slug );

		TeamReportPdfGenerator::stream_pdf( $report, $filename );

		return new \WP_REST_Response( null, 200 );
	}

	public function swap_team_members( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body = $this->get_request_body( $request );

		$team_a_id   = absint( $body['team_a_id'] ?? 0 );
		$team_b_id   = absint( $body['team_b_id'] ?? 0 );
		$a_signup_id = absint( $body['member_a_signup_id'] ?? 0 );
		$a_scout_id  = absint( $body['member_a_scout_id'] ?? 0 );
		$b_signup_id = absint( $body['member_b_signup_id'] ?? 0 );
		$b_scout_id  = absint( $body['member_b_scout_id'] ?? 0 );

		if ( $team_a_id <= 0 || $team_b_id <= 0 ) {
			return $this->error( 'ems_invalid_team', 'Valid team_a_id and team_b_id are required.', 400 );
		}
		if ( $team_a_id === $team_b_id ) {
			return $this->error( 'ems_same_team', 'Teams must be different to swap members.', 400 );
		}
		if ( ( $a_signup_id <= 0 && $a_scout_id <= 0 ) || ( $b_signup_id <= 0 && $b_scout_id <= 0 ) ) {
			return $this->error( 'ems_missing_member', 'Both members must specify an expedition_signup_id or scout_id.', 400 );
		}

		$post_a = get_post( $team_a_id );
		$post_b = get_post( $team_b_id );
		if ( ! $post_a || $post_a->post_type !== 'team' || ! $post_b || $post_b->post_type !== 'team' ) {
			return $this->error( 'ems_team_not_found', 'One or both teams were not found.', 404 );
		}

		global $wpdb;
		$tm_table = $wpdb->prefix . 'ems_team_members';

		$lookup_a = $a_signup_id > 0 ? $a_signup_id : $a_scout_id;
		$row_a    = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, team_post_id, scout_id, user_id, expedition_signup_id, notification_status
				FROM {$tm_table}
				WHERE team_post_id = %d AND (expedition_signup_id = %d OR (%d > 0 AND scout_id = %d))
				LIMIT 1",
				$team_a_id,
				$lookup_a,
				$lookup_a,
				$lookup_a
			),
			ARRAY_A
		);

		$lookup_b = $b_signup_id > 0 ? $b_signup_id : $b_scout_id;
		$row_b    = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, team_post_id, scout_id, user_id, expedition_signup_id, notification_status
				FROM {$tm_table}
				WHERE team_post_id = %d AND (expedition_signup_id = %d OR (%d > 0 AND scout_id = %d))
				LIMIT 1",
				$team_b_id,
				$lookup_b,
				$lookup_b,
				$lookup_b
			),
			ARRAY_A
		);

		if ( ! is_array( $row_a ) || ! is_array( $row_b ) ) {
			return $this->error( 'ems_member_not_found', 'One or both members were not found on their expected teams.', 404 );
		}

		$res_a_signup = (int) ( $row_a['expedition_signup_id'] ?? $a_signup_id );
		$res_a_scout  = (int) ( $row_a['scout_id'] ?? $a_scout_id );
		$res_a_user   = (int) ( $row_a['user_id'] ?? 0 );
		$a_prev_notif = strtolower( (string) ( $row_a['notification_status'] ?? 'draft' ) );
		$a_new_notif  = in_array( $a_prev_notif, array( 'notified', 're_notify_needed' ), true ) ? 're_notify_needed' : 'draft';

		$res_b_signup = (int) ( $row_b['expedition_signup_id'] ?? $b_signup_id );
		$res_b_scout  = (int) ( $row_b['scout_id'] ?? $b_scout_id );
		$res_b_user   = (int) ( $row_b['user_id'] ?? 0 );
		$b_prev_notif = strtolower( (string) ( $row_b['notification_status'] ?? 'draft' ) );
		$b_new_notif  = in_array( $b_prev_notif, array( 'notified', 're_notify_needed' ), true ) ? 're_notify_needed' : 'draft';

		$wpdb->delete( $tm_table, array( 'id' => (int) $row_a['id'] ), array( '%d' ) );
		$wpdb->delete( $tm_table, array( 'id' => (int) $row_b['id'] ), array( '%d' ) );

		$now     = current_time( 'mysql', true );
		$user_id = (int) get_current_user_id();

		// Insert A onto Team B.
		$wpdb->insert(
			$tm_table,
			array(
				'team_post_id'         => $team_b_id,
				'scout_id'             => $res_a_scout,
				'user_id'              => $res_a_user,
				'expedition_signup_id' => $res_a_signup > 0 ? $res_a_signup : null,
				'notification_status'  => $a_new_notif,
				'added_by'             => $user_id,
				'added_at'             => $now,
			),
			array( '%d', '%d', '%d', '%d', '%s', '%d', '%s' )
		);

		// Insert B onto Team A.
		$wpdb->insert(
			$tm_table,
			array(
				'team_post_id'         => $team_a_id,
				'scout_id'             => $res_b_scout,
				'user_id'              => $res_b_user,
				'expedition_signup_id' => $res_b_signup > 0 ? $res_b_signup : null,
				'notification_status'  => $b_new_notif,
				'added_by'             => $user_id,
				'added_at'             => $now,
			),
			array( '%d', '%d', '%d', '%d', '%s', '%d', '%s' )
		);

		$this->get_transitions()->on_team_member_added( $team_b_id, $res_a_signup, $res_a_scout );
		$this->get_transitions()->on_team_member_added( $team_a_id, $res_b_signup, $res_b_scout );

		return new \WP_REST_Response(
			array(
				'swapped'                      => true,
				'team_a_id'                    => $team_a_id,
				'team_b_id'                    => $team_b_id,
				'member_a_notification_status' => $a_new_notif,
				'member_b_notification_status' => $b_new_notif,
			),
			200
		);
	}

	/**
	 * @return array<int, string>
	 */
	private function parse_levels_param( string $raw ): array {
		$cleaned = strtolower( trim( sanitize_text_field( $raw ) ) );
		if ( $cleaned === '' || $cleaned === 'all' ) {
			return array( 'bronze', 'silver', 'gold' );
		}
		$allowed = array( 'bronze', 'silver', 'gold' );
		$out     = array();
		foreach ( explode( ',', $cleaned ) as $part ) {
			$norm = trim( $part );
			if ( in_array( $norm, $allowed, true ) && ! in_array( $norm, $out, true ) ) {
				$out[] = $norm;
			}
		}
		return ! empty( $out ) ? $out : array( 'silver' );
	}

	private function normalize_transport( string $raw ): string {
		$norm = strtolower( trim( $raw ) );
		if ( $norm === 'walking' || $norm === 'hillwalking' ) {
			return 'foot';
		}
		if ( $norm === 'canoe' || $norm === 'paddle' ) {
			return 'paddling';
		}
		if ( $norm === 'bike' || $norm === 'cycling' ) {
			return 'biking';
		}
		return $norm;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function get_request_body( \WP_REST_Request $request ): array {
		$json = $request->get_json_params();
		if ( is_array( $json ) && ! empty( $json ) ) {
			return $json;
		}
		if ( method_exists( $request, 'get_params' ) ) {
			return $request->get_params();
		}
		return array();
	}

	/**
	 * @return array<string, mixed>
	 */
	private function id_arg(): array {
		return array(
			'type'              => 'integer',
			'required'          => true,
			'sanitize_callback' => 'absint',
		);
	}

	private function error( string $code, string $message, int $status ): \WP_Error {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
