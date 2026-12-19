<?php
declare(strict_types=1);

namespace EMS\Modules\Notifications;

use EMS\Core\Audit_Logger;
use EMS\Core\Event_Bus;
use EMS\Data\Expedition_Repository;
use EMS\Modules\Notifications\Services\NotificationDispatcher;
use EMS\Modules\Notifications\Services\OfferActionTokenService;
use EMS\Modules\Notifications\Services\TemplateRecipientResolver;
use EMS\Services\DeadlinePolicyService;

/**
 * Public REST controller for signed Place Offer email action links.
 *
 * Security invariants:
 * - GET /public/offer-token is strictly read-only (link-scanner safe) and
 *   redacts teammates' names, medical/ASN details, and email addresses.
 * - POST /public/offer-token/respond performs state transitions only after
 *   validating HMAC signature, offer_epoch, hard cutoff, and acceptance declaration.
 */
class Public_Offer_Token_Controller {

	private ?object $wpdb;
	private OfferActionTokenService $token_service;
	private DeadlinePolicyService $deadline_policy;
	private TemplateRecipientResolver $resolver;
	private Email_Template_Registry $registry;
	private Email_Template_Service $template_service;

	public function __construct(
		?object $wpdb = null,
		?OfferActionTokenService $token_service = null,
		?DeadlinePolicyService $deadline_policy = null,
		?TemplateRecipientResolver $resolver = null,
		?Email_Template_Registry $registry = null,
		?Email_Template_Service $template_service = null
	) {
		$this->wpdb             = $wpdb;
		$this->token_service    = $token_service ?? new OfferActionTokenService( $deadline_policy );
		$this->deadline_policy  = $deadline_policy ?? new DeadlinePolicyService();
		$this->resolver         = $resolver ?? new TemplateRecipientResolver();
		$this->registry         = $registry ?? new Email_Template_Registry();
		$this->template_service = $template_service ?? new Email_Template_Service();
	}

	private function get_wpdb(): \wpdb {
		if ( $this->wpdb === null ) {
			global $wpdb;
			$this->wpdb = $wpdb;
		}
		/** @var \wpdb */
		return $this->wpdb;
	}

	public function register_routes(): void {
		register_rest_route(
			'ems/v1',
			'/public/offer-token',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_offer_context' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'ems/v1',
			'/public/offer-token/respond',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'respond_with_token' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Strictly read-only GET endpoint for rendering [ems-offer-confirm].
	 */
	public function get_offer_context( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$token   = (string) ( $request->get_param( 't' ) ?? '' );
		$payload = $this->token_service->verifyTokenSignature( $token );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		$row = $this->fetch_offer_row( $payload['tm_id'], $payload['signup_id'] );
		if ( $row === null ) {
			return new \WP_Error( 'ems_offer_not_found', 'Offer record not found.', array( 'status' => 404 ) );
		}

		$state      = $this->token_service->evaluateTokenState( $payload, $row['notified_at'] ?? null );
		$policies   = $this->deadline_policy->get_policies();
		$commDate   = (string) ( $policies['place_offer']['communicated_date'] ?? '' );
		$canRespond = ! $state['is_expired'] && ! $state['is_superseded'];
		$blockReason = null;
		if ( $state['is_superseded'] ) {
			$blockReason = 'This offer link is no longer active because the team allocation has been updated or re-sent.';
		} elseif ( $state['is_expired'] ) {
			$blockReason = 'The deadline to respond via this link has passed.';
		}

		$displayName = trim( (string) ( $row['explorer_name'] ?? 'Explorer' ) );

		// Strict PII redaction: never return teammates' names, medical/ASN details, or email addresses.
		return new \WP_REST_Response(
			array(
				'explorer_display_name'        => $displayName,
				'explorer_name'                => $displayName,
				'dofe_level'                   => ucfirst( strtolower( (string) ( $row['dofe_level'] ?? '' ) ) ),
				'transport_mode'               => ucfirst( strtolower( (string) ( $row['transport_mode'] ?? 'Foot' ) ) ),
				'team_code'                    => (string) ( $row['team_code'] ?? 'TBC' ),
				'training_dates'               => (string) ( $row['training_dates'] ?? 'TBC' ),
				'practice_dates'               => (string) ( $row['practice_dates'] ?? 'TBC' ),
				'qualifier_dates'              => (string) ( $row['qualifier_dates'] ?? 'TBC' ),
				'expedition_cost'              => (string) ( $row['expedition_cost'] ?? '' ),
				'date_conflict_pending'        => ( (string) ( $row['availability_override'] ?? '' ) ) === 'date_conflict_pending',
				'offer_status'                 => (string) ( $row['offer_status'] ?? 'pending' ),
				'actor_role'                   => $payload['actor_role'],
				'communicated_deadline'        => $commDate !== '' ? $commDate : null,
				'is_expired'                   => $state['is_expired'],
				'is_superseded'                => $state['is_superseded'],
				'can_respond'                  => $canRespond,
				'block_reason'                 => $blockReason,
				'offer_acceptance_declaration' => $this->deadline_policy->get_offer_acceptance_declaration(),
				'offer_decline_disclaimer'     => $this->deadline_policy->get_offer_decline_disclaimer(),
				'offer_change_response_notice' => $this->deadline_policy->get_offer_change_response_notice(),
			),
			200
		);
	}

	/**
	 * Records an offer response (accept, query, decline) via signed token.
	 */
	public function respond_with_token( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$params  = $request->get_json_params();
		$token   = (string) ( $params['t'] ?? $request->get_param( 't' ) ?? '' );
		$action  = sanitize_key( (string) ( $params['action'] ?? '' ) );
		$note    = trim( sanitize_textarea_field( (string) ( $params['message'] ?? $params['note'] ?? '' ) ) );
		$declOk  = (bool) ( $params['declaration_accepted'] ?? false );

		$payload = $this->token_service->verifyTokenSignature( $token );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		$statusMap = array(
			'accept'  => 'accepted',
			'query'   => 'queried',
			'decline' => 'declined',
		);
		if ( ! isset( $statusMap[ $action ] ) ) {
			return new \WP_Error( 'ems_invalid_offer_action', 'Action must be accept, query, or decline.', array( 'status' => 400 ) );
		}

		$row = $this->fetch_offer_row( $payload['tm_id'], $payload['signup_id'] );
		if ( $row === null ) {
			return new \WP_Error( 'ems_offer_not_found', 'Offer record not found.', array( 'status' => 404 ) );
		}

		$state = $this->token_service->evaluateTokenState( $payload, $row['notified_at'] ?? null );
		if ( $state['is_superseded'] ) {
			return new \WP_Error( 'ems_offer_superseded', 'This offer link has been superseded by a newer offer.', array( 'status' => 410 ) );
		}
		if ( $state['is_expired'] ) {
			return new \WP_Error( 'ems_offer_cutoff_passed', 'The deadline for responding to this offer has passed.', array( 'status' => 403 ) );
		}

		if ( $action === 'accept' && ! $declOk ) {
			return new \WP_Error( 'ems_declaration_required', 'You must agree to the acceptance declaration before confirming.', array( 'status' => 400 ) );
		}
		if ( $action === 'query' && $note === '' ) {
			return new \WP_Error( 'ems_query_note_required', 'Please provide a query message.', array( 'status' => 400 ) );
		}

		$newStatus = $statusMap[ $action ];
		$now       = function_exists( 'current_time' ) ? (string) current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' );
		$wpdb      = $this->get_wpdb();
		$tmTable   = $wpdb->prefix . 'ems_team_members';

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$tmTable}
				 SET offer_status = %s,
				     offer_query_message = %s,
				     offer_responded_at = %s,
				     offer_responded_by = 0,
				     responded_via = 'email_link',
				     responded_actor_role = %s
				 WHERE expedition_signup_id = %d
				   AND notification_status = 'notified'",
				$newStatus,
				$action === 'query' ? $note : null,
				$now,
				$payload['actor_role'],
				$payload['signup_id']
			)
		);

		$scoutId = (int) ( $row['scout_id'] ?? 0 );
		Audit_Logger::log( 'offer_' . $newStatus . '_via_email_link', $scoutId > 0 ? $scoutId : null, 0 );

		Event_Bus::dispatch(
			'ems.offer.responded',
			(object) array(
				'expedition_signup_id' => $payload['signup_id'],
				'team_member_id'       => $payload['tm_id'],
				'scout_id'             => $scoutId,
				'offer_status'         => $newStatus,
				'responded_via'        => 'email_link',
				'responded_actor_role' => $payload['actor_role'],
				'responded_at'         => $now,
			)
		);

		$this->send_receipt_and_admin_alert( $row, $newStatus, $payload['actor_role'], $note );

		return new \WP_REST_Response(
			array(
				'offer_status'         => $newStatus,
				'responded_via'        => 'email_link',
				'responded_actor_role' => $payload['actor_role'],
				'responded_at'         => $now,
			),
			200
		);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private function fetch_offer_row( int $tmId, int $signupId ): ?array {
		$wpdb      = $this->get_wpdb();
		$tmTable   = $wpdb->prefix . 'ems_team_members';
		$esTable   = $wpdb->prefix . 'ems_expedition_signups';
		$osmTable  = $wpdb->prefix . 'ems_osm_explorers';
		$posts     = $wpdb->posts;
		$postmeta  = $wpdb->postmeta;

		$sql = $wpdb->prepare(
			"SELECT tm.id, tm.team_post_id, tm.scout_id, tm.expedition_signup_id,
			        tm.notified_at, tm.offer_status, tm.availability_override,
			        COALESCE(NULLIF(e.first_name, ''), s.explorer_first_name) AS first_name,
			        COALESCE(NULLIF(e.last_name, ''), s.explorer_last_name) AS last_name,
			        s.dofe_level,
			        COALESCE(NULLIF(pm_tr.meta_value, ''), 'foot') AS transport_mode,
			        COALESCE(NULLIF(pm_code.meta_value, ''), t.post_title, 'TBC') AS team_code,
			        COALESCE(NULLIF(e.email1, ''), NULLIF(e.email, ''), NULLIF(s.explorer_email, ''), '') AS resolved_explorer_email,
			        COALESCE(NULLIF(e.p1_email1, ''), NULLIF(e.parent_email, ''), NULLIF(s.parent_email, ''), '') AS resolved_parent_email,
			        e.p1_email1 AS osm_p1_email1,
			        e.p2_email1 AS osm_p2_email1,
			        s.parent_email AS signup_parent_email
			 FROM {$tmTable} tm
			 INNER JOIN {$esTable} s ON s.id = tm.expedition_signup_id
			 LEFT JOIN {$osmTable} e ON (s.scout_id > 0 AND s.scout_id = e.scout_id)
			 LEFT JOIN {$posts} t ON t.ID = tm.team_post_id
			 LEFT JOIN {$postmeta} pm_code ON (pm_code.post_id = t.ID AND pm_code.meta_key = 'ems_team_code')
			 LEFT JOIN {$postmeta} pm_tr ON (pm_tr.post_id = t.post_parent AND pm_tr.meta_key = 'ems_transport')
			 WHERE tm.id = %d AND tm.expedition_signup_id = %d
			 LIMIT 1",
			$tmId,
			$signupId
		);

		$row = $wpdb->get_row( $sql, ARRAY_A );
		if ( ! is_array( $row ) || empty( $row ) ) {
			return null;
		}

		$row['explorer_name']   = trim( (string) ( ( $row['first_name'] ?? '' ) . ' ' . ( $row['last_name'] ?? '' ) ) );
		if ( $row['explorer_name'] === '' ) {
			$row['explorer_name'] = 'Explorer';
		}

		$trainingExpIds  = array();
		$practiceExpIds  = array();
		$qualifierExpIds = array();
		$teamCodes      = array();

		$cmTable      = $wpdb->prefix . 'ems_cohort_members';
		$cohortsTable = $wpdb->prefix . 'ems_cohorts';

		// 1. Inspect all team memberships for this signup to collect stage expeditions & team codes.
		$tmRows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tm.team_post_id, tm.cohort_id, t.post_parent AS expedition_id,
				        COALESCE(NULLIF(pm_code.meta_value, ''), t.post_title, '') AS team_code,
				        COALESCE(NULLIF(pm_type.meta_value, ''), NULLIF(pm_stage.meta_value, ''), '') AS exp_type
				 FROM {$tmTable} tm
				 LEFT JOIN {$posts} t ON t.ID = tm.team_post_id
				 LEFT JOIN {$postmeta} pm_code ON (pm_code.post_id = t.ID AND pm_code.meta_key = 'ems_team_code')
				 LEFT JOIN {$postmeta} pm_type ON (pm_type.post_id = t.post_parent AND pm_type.meta_key = 'ems_type')
				 LEFT JOIN {$postmeta} pm_stage ON (pm_stage.post_id = t.post_parent AND pm_stage.meta_key = '_ems_stage')
				 WHERE tm.expedition_signup_id = %d",
				$signupId
			),
			ARRAY_A
		);
		if ( is_array( $tmRows ) ) {
			foreach ( $tmRows as $tr ) {
				$code = trim( (string) ( $tr['team_code'] ?? '' ) );
				if ( $code !== '' && strtoupper( $code ) !== 'UNALLOCATED' && ! in_array( $code, $teamCodes, true ) ) {
					$teamCodes[] = $code;
				}
				$eid  = (int) ( $tr['expedition_id'] ?? 0 );
				$type = strtolower( trim( (string) ( $tr['exp_type'] ?? '' ) ) );
				if ( $eid > 0 ) {
					if ( $type === 'training' && ! in_array( $eid, $trainingExpIds, true ) ) {
						$trainingExpIds[] = $eid;
					} elseif ( $type === 'practice' && ! in_array( $eid, $practiceExpIds, true ) ) {
						$practiceExpIds[] = $eid;
					} elseif ( ( $type === 'qualifying' || $type === 'qualifier' ) && ! in_array( $eid, $qualifierExpIds, true ) ) {
						$qualifierExpIds[] = $eid;
					}
				}
			}
		}

		// 2. Fallback to cohort allocation if either stage expedition ID is still missing.
		if ( empty( $practiceExpIds ) || empty( $qualifierExpIds ) ) {
			$cohRow = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT c.practice_expedition_id, c.qualifier_expedition_id
					 FROM {$cmTable} cm
					 INNER JOIN {$cohortsTable} c ON c.id = cm.cohort_id
					 WHERE cm.expedition_signup_id = %d
					 LIMIT 1",
					$signupId
				),
				ARRAY_A
			);
			if ( is_array( $cohRow ) ) {
				if ( empty( $practiceExpIds ) && ! empty( $cohRow['practice_expedition_id'] ) ) {
					$practiceExpIds[] = (int) $cohRow['practice_expedition_id'];
				}
				if ( empty( $qualifierExpIds ) && ! empty( $cohRow['qualifier_expedition_id'] ) ) {
					$qualifierExpIds[] = (int) $cohRow['qualifier_expedition_id'];
				}
			}
		}

		if ( ! empty( $teamCodes ) ) {
			$row['team_code'] = implode( ' / ', $teamCodes );
		}
		$row['training_dates'] = ! empty( $trainingExpIds )
			? implode( "\n", array_map( fn( int $eid ): string => $this->format_expedition_dates( $eid ), $trainingExpIds ) )
			: 'TBC';
		$row['practice_dates'] = ! empty( $practiceExpIds )
			? implode( "\n", array_map( fn( int $eid ): string => $this->format_expedition_dates( $eid ), $practiceExpIds ) )
			: 'TBC';
		$row['qualifier_dates'] = ! empty( $qualifierExpIds )
			? implode( "\n", array_map( fn( int $eid ): string => $this->format_expedition_dates( $eid ), $qualifierExpIds ) )
			: 'TBC';
		$row['expedition_cost'] = Expedition_Repository::resolve_qualifier_cost_display( $qualifierExpIds, true );

		return $row;
	}

	private function format_expedition_dates( int $expeditionPostId ): string {
		if ( ! function_exists( 'get_post_meta' ) ) {
			return 'TBC';
		}
		$start     = trim( (string) get_post_meta( $expeditionPostId, 'ems_start_date', true ) );
		$end       = trim( (string) get_post_meta( $expeditionPostId, 'ems_end_date', true ) );
		$startTime = trim( (string) get_post_meta( $expeditionPostId, 'ems_start_time', true ) );
		$endTime   = trim( (string) get_post_meta( $expeditionPostId, 'ems_end_time', true ) );
		if ( $start === '' ) {
			return 'TBC';
		}
		$startTs = strtotime( $start );
		if ( $startTs === false ) {
			return $start;
		}
		if ( $end === '' || $end === $start ) {
			$dateLabel = gmdate( 'j F Y', $startTs );
			if ( $startTime !== '' && $endTime !== '' ) {
				return $dateLabel . ' (' . $startTime . ' – ' . $endTime . ')';
			}
			if ( $startTime !== '' ) {
				return $dateLabel . ' (from ' . $startTime . ')';
			}
			if ( $endTime !== '' ) {
				return $dateLabel . ' (until ' . $endTime . ')';
			}
			return $dateLabel;
		}
		$endTs = strtotime( $end );
		if ( $endTs === false ) {
			return gmdate( 'j F Y', $startTs );
		}
		if ( $startTime !== '' || $endTime !== '' ) {
			$startPart = gmdate( 'j F Y', $startTs ) . ( $startTime !== '' ? ' (' . $startTime . ')' : '' );
			$endPart   = gmdate( 'j F Y', $endTs ) . ( $endTime !== '' ? ' (' . $endTime . ')' : '' );
			return $startPart . ' – ' . $endPart;
		}
		if ( gmdate( 'Y', $startTs ) === gmdate( 'Y', $endTs ) ) {
			if ( gmdate( 'm', $startTs ) === gmdate( 'm', $endTs ) ) {
				return gmdate( 'j', $startTs ) . '–' . gmdate( 'j F Y', $endTs );
			}
			return gmdate( 'j F', $startTs ) . ' – ' . gmdate( 'j F Y', $endTs );
		}
		return gmdate( 'j F Y', $startTs ) . ' – ' . gmdate( 'j F Y', $endTs );
	}

	/**
	 * @param array<string, mixed> $row
	 */
	private function send_receipt_and_admin_alert( array $row, string $newStatus, string $actorRole, string $note ): void {
		if ( ! function_exists( 'wp_mail' ) ) {
			return;
		}

		$siteName     = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'SE Explorer Expeditions';
		$replacements = array(
			'{{explorer_name}}'        => (string) ( $row['explorer_name'] ?? 'Explorer' ),
			'{{team_code}}'            => (string) ( $row['team_code'] ?? 'TBC' ),
			'{{offer_status}}'         => $newStatus,
			'{{responded_actor_role}}' => $actorRole,
			'{{query_message}}'        => $note,
			'{{expedition_cost}}'      => (string) ( $row['expedition_cost'] ?? '' ),
			'{{site_name}}'            => $siteName,
		);

		$dispatcher = new NotificationDispatcher(
			$this->wpdb,
			$this->registry,
			$this->template_service,
			$this->resolver
		);

		$meta = array(
			'cohort_id'            => (int) ( $row['cohort_id'] ?? 0 ),
			'team_post_id'         => (int) ( $row['team_post_id'] ?? 0 ),
			'offer_status'         => $newStatus,
			'responded_actor_role' => $actorRole,
		);

		$dispatcher->sendTemplated(
			'offer_response_receipt',
			$row,
			$replacements,
			array(
				'trigger_type'       => 'event',
				'target_scout_id'    => (int) ( $row['scout_id'] ?? 0 ) ?: null,
				'target_signup_id'   => (int) ( $row['expedition_signup_id'] ?? 0 ) ?: null,
				'target_signup_type' => 'expedition',
				'metadata'           => $meta,
			)
		);

		if ( $newStatus === 'queried' ) {
			$dispatcher->sendTemplated(
				'offer_queried_admin',
				$row,
				$replacements,
				array(
					'trigger_type'       => 'event',
					'target_scout_id'    => (int) ( $row['scout_id'] ?? 0 ) ?: null,
					'target_signup_id'   => (int) ( $row['expedition_signup_id'] ?? 0 ) ?: null,
					'target_signup_type' => 'expedition',
					'metadata'           => $meta,
				)
			);
		}
	}
}
