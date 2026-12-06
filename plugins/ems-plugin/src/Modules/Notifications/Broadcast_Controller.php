<?php
declare(strict_types=1);

namespace EMS\Modules\Notifications;

use EMS\Core\Audit_Logger;
use EMS\Modules\Notifications\Services\BroadcastDispatchQueue;
use EMS\Modules\Notifications\Services\TemplateRecipientResolver;

/**
 * REST controller for cohort/team broadcast preview, queued dispatch,
 * live batch progress polling, and grouped 12-month dispatch archive logs.
 */
class Broadcast_Controller {

	private ?object $wpdb;
	private Email_Template_Registry $registry;
	private Email_Template_Service $template_service;
	private TemplateRecipientResolver $resolver;
	private BroadcastDispatchQueue $queue;

	public function __construct(
		?object $wpdb = null,
		?Email_Template_Registry $registry = null,
		?Email_Template_Service $template_service = null,
		?TemplateRecipientResolver $resolver = null,
		?BroadcastDispatchQueue $queue = null
	) {
		$this->wpdb             = $wpdb;
		$this->registry         = $registry ?? new Email_Template_Registry();
		$this->template_service = $template_service ?? new Email_Template_Service();
		$this->resolver         = $resolver ?? new TemplateRecipientResolver();
		$this->queue            = $queue ?? new BroadcastDispatchQueue( $wpdb );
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
			'/notifications/broadcast/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'preview_broadcast' ),
				'permission_callback' => fn() => current_user_can( 'manage_options' ),
			)
		);

		register_rest_route(
			'ems/v1',
			'/notifications/broadcast/dispatch',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'dispatch_broadcast' ),
				'permission_callback' => fn() => current_user_can( 'manage_options' ),
			)
		);

		register_rest_route(
			'ems/v1',
			'/notifications/batches/(?P<batchId>[a-zA-Z0-9-]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_batch_progress' ),
				'permission_callback' => fn() => current_user_can( 'manage_options' ),
			)
		);

		register_rest_route(
			'ems/v1',
			'/notifications/logs',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_logs' ),
				'permission_callback' => fn() => current_user_can( 'manage_options' ),
			)
		);

		register_rest_route(
			'ems/v1',
			'/notifications/leader-invite/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'preview_leader_invite' ),
				'permission_callback' => fn() => current_user_can( 'manage_options' ),
			)
		);

		register_rest_route(
			'ems/v1',
			'/notifications/leader-invite/dispatch',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'dispatch_leader_invite' ),
				'permission_callback' => fn() => current_user_can( 'manage_options' ),
			)
		);
	}

	public function preview_broadcast( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$params = $this->extract_params( $request );
		$built  = $this->build_broadcast_plan( $params );

		return new \WP_REST_Response(
			array(
				'scope'                  => $built['scope'],
				'template_slug'          => $built['template_slug'],
				'addressing_policy'      => $built['policy'],
				'recipients'             => $built['recipients'],
				'audience_summary'       => array(
					'matched_count'             => count( $built['recipients'] ),
					'parent_cc_count'           => $built['cc_count'],
					'no_email_count'            => $built['skipped_count'],
					'deduplicated_merged_count' => $built['duplicates_merged'],
				),
				'summary'                => array(
					'matched_count'             => count( $built['recipients'] ),
					'parent_cc_count'           => $built['cc_count'],
					'no_email_count'            => $built['skipped_count'],
					'deduplicated_merged_count' => $built['duplicates_merged'],
				),
				'matched_count'          => count( $built['recipients'] ),
				'ready_count'            => $built['ready_count'],
				'cc_count'               => $built['cc_count'],
				'skipped_no_email_count' => $built['skipped_count'],
				'duplicates_merged'      => $built['duplicates_merged'],
				'warnings'               => $built['warnings'],
				'blockers'               => array(),
				'sample_email'           => $built['sample_email'],
			),
			200
		);
	}

	public function dispatch_broadcast( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$params = $this->extract_params( $request );
		if ( ( $params['confirm_dispatch'] ?? false ) !== true ) {
			return new \WP_Error(
				'ems_dispatch_not_confirmed',
				'Broadcast dispatch must be confirmed with confirm_dispatch === true.',
				array( 'status' => 400 )
			);
		}

		$built = $this->build_broadcast_plan( $params );
		$items = $built['queue_items'];

		$rawIncluded = $params['included_signup_ids'] ?? $params['selected_signup_ids'] ?? null;
		$includedIds = is_array( $rawIncluded )
			? array_map( 'intval', $rawIncluded )
			: array();
		if ( ! empty( $includedIds ) ) {
			$items = array_values(
				array_filter(
					$items,
					static fn( array $item ): bool => in_array( (int) ( $item['target_signup_id'] ?? 0 ), $includedIds, true )
				)
			);
		}

		if ( empty( $items ) ) {
			return new \WP_Error( 'ems_no_recipients', 'No matching recipients to dispatch.', array( 'status' => 400 ) );
		}

		$digestConfig = array();
		if ( ( $built['policy']['leader_copy_mode'] ?? 'single_digest' ) === 'single_digest' && ! empty( $built['digest_targets'] ) ) {
			$digestConfig = array(
				'recipients'     => array_values( $built['digest_targets'] ),
				'filter_summary' => (string) ( $params['filter_summary'] ?? ucfirst( $built['scope'] ) . ' Broadcast' ),
				'reply_to'       => (string) ( $built['policy']['reply_to'] ?? '' ),
				'trigger_type'   => 'manual',
			);
		}

		$batchId = $this->queue->queueBatch( $items, $digestConfig );
		Audit_Logger::log( 'broadcast_queued_' . $built['template_slug'] );

		return new \WP_REST_Response(
			array(
				'batch_id'     => $batchId,
				'queued_count' => count( $items ),
				'status'       => 'queued',
			),
			202
		);
	}

	public function get_batch_progress( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$batchId  = sanitize_text_field( (string) $request->get_param( 'batchId' ) );
		$progress = $this->queue->getBatchProgress( $batchId );
		return new \WP_REST_Response( $progress, 200 );
	}

	public function get_logs( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$wpdb       = $this->get_wpdb();
		$logsTable  = $wpdb->prefix . 'ems_notification_logs';
		$grouped    = $request->get_param( 'grouped' );
		$isGrouped  = $grouped === null || $grouped === '' || filter_var( $grouped, FILTER_VALIDATE_BOOLEAN );
		$batchId    = sanitize_text_field( (string) ( $request->get_param( 'batch_id' ) ?? '' ) );
		$scoutId    = (int) ( $request->get_param( 'scout_id' ) ?? 0 );
		$tplSlug    = sanitize_key( (string) ( $request->get_param( 'template_slug' ) ?? '' ) );
		$limit      = max( 1, min( 200, (int) ( $request->get_param( 'limit' ) ?? 50 ) ) );
		$offset     = max( 0, (int) ( $request->get_param( 'offset' ) ?? 0 ) );

		$where = array( '1=1' );
		$args  = array();
		if ( $batchId !== '' ) {
			$where[] = 'batch_id = %s';
			$args[]  = $batchId;
		}
		if ( $scoutId > 0 ) {
			$where[] = 'target_scout_id = %d';
			$args[]  = $scoutId;
		}
		if ( $tplSlug !== '' ) {
			$where[] = 'template_slug = %s';
			$args[]  = $tplSlug;
		}
		$whereSql = implode( ' AND ', $where );

		if ( $isGrouped && $batchId === '' ) {
			$sql = "SELECT
					COALESCE(NULLIF(batch_id, ''), CONCAT('single-', id)) AS group_key,
					batch_id,
					template_slug,
					trigger_type,
					MAX(subject) AS subject,
					COUNT(*) AS total_count,
					SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent_count,
					SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed_count,
					SUM(CASE WHEN status = 'queued' THEN 1 ELSE 0 END) AS queued_count,
					SUM(CASE WHEN status = 'skipped_no_email' THEN 1 ELSE 0 END) AS skipped_count,
					MAX(sent_at) AS latest_sent_at
				FROM {$logsTable}
				WHERE {$whereSql}
				GROUP BY group_key, batch_id, template_slug, trigger_type
				ORDER BY latest_sent_at DESC
				LIMIT %d OFFSET %d";
			$args[] = $limit;
			$args[] = $offset;
			$rows   = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A ) ?: array();

			return new \WP_REST_Response(
				array(
					'grouped' => true,
					'items'   => $rows,
				),
				200
			);
		}

		$signupsTable   = $wpdb->prefix . 'ems_expedition_signups';
		$explorersTable = $wpdb->prefix . 'ems_osm_explorers';
		$unitsTable     = $wpdb->prefix . 'ems_units';
		$postmetaTable  = $wpdb->postmeta;

		$sql = "SELECT l.id, l.template_slug, l.trigger_type, l.batch_id, l.dispatch_mode,
				       COALESCE(NULLIF(l.recipient_to, ''), l.recipient_email, '') AS recipient_to,
				       COALESCE(NULLIF(l.recipient_cc, ''), l.cc_emails, '') AS recipient_cc,
				       COALESCE(l.recipient_bcc, '') AS recipient_bcc,
				       l.recipient_email, l.cc_emails,
				       l.subject, l.target_scout_id, l.target_signup_id, l.target_team_id,
				       l.status, l.error_message, l.sent_at,
				       TRIM(CONCAT(
				           COALESCE(NULLIF(e.first_name, ''), NULLIF(s.explorer_first_name, ''), ''),
				           ' ',
				           COALESCE(NULLIF(e.last_name, ''), NULLIF(s.explorer_last_name, ''), '')
				       )) AS explorer_name,
				       COALESCE(NULLIF(u.name, ''), NULLIF(s.unit_name, ''), '') AS unit_name,
				       COALESCE(NULLIF(pm_code.meta_value, ''), '') AS team_code
				FROM {$logsTable} l
				LEFT JOIN {$signupsTable} s ON (l.target_signup_id > 0 AND l.target_signup_id = s.id)
				LEFT JOIN {$explorersTable} e ON (
					(l.target_scout_id > 0 AND l.target_scout_id = e.scout_id)
					OR (s.scout_id > 0 AND s.scout_id = e.scout_id)
				)
				LEFT JOIN {$unitsTable} u ON (s.unit_id > 0 AND s.unit_id = u.unit_id)
				LEFT JOIN {$postmetaTable} pm_code ON (l.target_team_id > 0 AND pm_code.post_id = l.target_team_id AND pm_code.meta_key = 'ems_team_code')
				WHERE " . str_replace( array( 'batch_id =', 'target_scout_id =', 'template_slug =' ), array( 'l.batch_id =', 'l.target_scout_id =', 'l.template_slug =' ), $whereSql ) . "
				ORDER BY l.id DESC
				LIMIT %d OFFSET %d";
		$args[] = $limit;
		$args[] = $offset;
		$rows   = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A ) ?: array();

		return new \WP_REST_Response(
			array(
				'grouped' => false,
				'items'   => $rows,
			),
			200
		);
	}

	/**
	 * @param array<string, mixed> $params
	 * @return array<string, mixed>
	 */
	private function build_broadcast_plan( array $params ): array {
		$filters      = is_array( $params['filters'] ?? null ) ? $params['filters'] : array();
		$rawScope     = (string) ( $params['scope'] ?? $params['audience_scope'] ?? 'cohort' );
		$scope        = sanitize_key( $rawScope === 'event_team' ? 'team' : $rawScope );
		if ( ! isset( $params['dofe_levels'] ) && isset( $filters['levels'] ) ) {
			$params['dofe_levels'] = $filters['levels'];
		}
		if ( ! isset( $params['transport_mode'] ) && isset( $filters['transport_mode'] ) ) {
			$params['transport_mode'] = $filters['transport_mode'];
		}
		if ( ! isset( $params['cohort_stage'] ) && isset( $filters['cohort_stage'] ) ) {
			$params['cohort_stage'] = $filters['cohort_stage'];
		}
		if ( ! isset( $params['expedition_id'] ) && isset( $filters['expedition_id'] ) ) {
			$params['expedition_id'] = $filters['expedition_id'];
		}
		if ( ! isset( $params['team_ids'] ) && isset( $filters['team_ids'] ) ) {
			$params['team_ids'] = $filters['team_ids'];
		}
		if ( ! isset( $params['addressing_policy_override'] ) && is_array( $params['addressing_overrides'] ?? null ) ) {
			$params['addressing_policy_override'] = $params['addressing_overrides'];
		}
		$templateSlug = sanitize_key( (string) ( $params['template_slug'] ?? 'general_cohort_update' ) );
		$def          = $this->registry->get( $templateSlug ) ?? $this->registry->get( 'general_cohort_update' ) ?? array();

		$policyOpt    = (string) ( $def['addressing_policy_option'] ?? ( 'ems_tpl_policy_' . $templateSlug ) );
		$savedPolicy  = function_exists( 'get_option' ) ? get_option( $policyOpt, false ) : false;
		$basePolicy   = ( $savedPolicy !== false && $savedPolicy !== '' )
			? TemplateRecipientResolver::normalizePolicy( $savedPolicy )
			: TemplateRecipientResolver::normalizePolicy( $def['addressing_policy'] ?? array() );

		$override = is_array( $params['addressing_policy_override'] ?? null ) ? $params['addressing_policy_override'] : array();
		$policy   = ! empty( $basePolicy['allow_dispatch_override'] ) && ! empty( $override )
			? TemplateRecipientResolver::normalizePolicy( $basePolicy, $override )
			: $basePolicy;

		$rawRows     = $this->fetch_audience_rows( $scope, $params );
		$modeFilter  = strtolower( trim( (string) ( $params['transport_mode'] ?? 'all' ) ) );
		$deduplicate = (bool) ( $params['deduplicate'] ?? true );

		$mergedCount = 0;
		$rows        = array();
		$seenKeys    = array();

		foreach ( $rawRows as $row ) {
			$resolvedMode = $this->resolve_row_transport_mode( $row );
			$row['transport_mode'] = $resolvedMode;
			if ( $modeFilter !== '' && $modeFilter !== 'all' && $resolvedMode !== $modeFilter ) {
				continue;
			}

			if ( $deduplicate ) {
				$scoutId  = (int) ( $row['scout_id'] ?? 0 );
				$expEmail = TemplateRecipientResolver::normalizeEmail( $row['resolved_explorer_email'] ?? $row['explorer_email'] ?? '' );
				$dedupe   = $scoutId > 0 ? 'sc:' . $scoutId : ( $expEmail !== '' ? 'em:' . $expEmail : 'id:' . (int) ( $row['expedition_signup_id'] ?? 0 ) );
				if ( isset( $seenKeys[ $dedupe ] ) ) {
					++$mergedCount;
					continue;
				}
				$seenKeys[ $dedupe ] = true;
			}
			$rows[] = $row;
		}

		$subjectTpl = isset( $params['subject'] ) && trim( (string) $params['subject'] ) !== ''
			? sanitize_text_field( (string) $params['subject'] )
			: (string) ( function_exists( 'get_option' )
				? get_option( (string) ( $def['subject_option'] ?? '' ), (string) ( $def['default_subject'] ?? '' ) )
				: ( $def['default_subject'] ?? '' ) );
		$bodyTpl    = isset( $params['body'] ) && trim( (string) $params['body'] ) !== ''
			? ( function_exists( 'wp_kses_post' ) ? wp_kses_post( (string) $params['body'] ) : (string) $params['body'] )
			: (string) ( function_exists( 'get_option' )
				? get_option( (string) ( $def['body_option'] ?? '' ), (string) ( $def['default_body'] ?? '' ) )
				: ( $def['default_body'] ?? '' ) );

		$siteName  = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'SE Explorer Expeditions';
		$portalUrl = function_exists( 'home_url' ) ? (string) home_url( '/explorer-portal/' ) : '/explorer-portal/';

		$recipients    = array();
		$queueItems    = array();
		$digestTargets = array();
		$readyCount    = 0;
		$ccCount       = 0;
		$skippedCount  = 0;
		$sampleEmail   = null;

		foreach ( $rows as $row ) {
			$envelope = $this->resolver->resolveEnvelope( $row, $policy );
			$to       = (string) ( $envelope['to'] ?? '' );
			$cc       = (array) ( $envelope['cc'] ?? array() );
			$bcc      = (array) ( $envelope['bcc'] ?? array() );

			foreach ( (array) ( $envelope['digest_bcc_targets'] ?? array() ) as $dt ) {
				$digestTargets[ $dt ] = $dt;
			}

			$explorerName = trim( (string) ( ( $row['first_name'] ?? '' ) . ' ' . ( $row['last_name'] ?? '' ) ) );
			if ( $explorerName === '' ) {
				$explorerName = 'Explorer';
			}

			$replacements = array(
				'{{explorer_name}}'  => $explorerName,
				'{{dofe_level}}'     => ucfirst( strtolower( (string) ( $row['dofe_level'] ?? '' ) ) ),
				'{{transport_mode}}' => $row['transport_mode'] !== '' ? ucfirst( strtolower( (string) $row['transport_mode'] ) ) : 'Foot',
				'{{unit_name}}'      => (string) ( $row['unit_name'] ?? '' ),
				'{{team_code}}'      => (string) ( $row['team_code'] ?? 'TBC' ),
				'{{portal_url}}'     => $portalUrl,
				'{{site_name}}'      => $siteName,
			);

			$rendered = $this->template_service->render( $subjectTpl, $bodyTpl, $replacements );
			if ( $sampleEmail === null && $envelope['status'] === 'ready' ) {
				$sampleEmail = array(
					'to'      => $to,
					'cc'      => $cc,
					'subject' => $rendered['subject'],
					'message' => $rendered['message'],
				);
			}

			if ( $envelope['status'] === 'ready' ) {
				++$readyCount;
				$ccCount += count( $cc );
			} else {
				++$skippedCount;
			}

			$headers = array( 'Content-Type: text/html; charset=UTF-8' );
			if ( ! empty( $policy['reply_to'] ) ) {
				$headers[] = 'Reply-To: ' . (string) $policy['reply_to'];
			}

			$recipients[] = array(
				'expedition_signup_id' => (int) ( $row['expedition_signup_id'] ?? 0 ),
				'scout_id'             => (int) ( $row['scout_id'] ?? 0 ),
				'explorer_name'        => $explorerName,
				'explorer_email'       => (string) ( $row['resolved_explorer_email'] ?? '' ),
				'parent_email'         => (string) ( $row['resolved_parent_email'] ?? '' ),
				'unit_name'            => (string) ( $row['unit_name'] ?? '' ),
				'team_code'            => (string) ( $row['team_code'] ?? '' ),
				'recipient_to'         => $to,
				'recipient_cc'         => $cc,
				'to'                   => $to,
				'cc'                   => $cc,
				'bcc'                  => $bcc,
				'has_valid_email'      => $envelope['status'] === 'ready',
				'missing_parent_email' => false,
				'notification_status'  => 'draft',
				'status'               => $envelope['status'],
			);

			$queueItems[] = array(
				'template_slug'        => $templateSlug,
				'trigger_type'         => 'manual',
				'dispatch_mode'        => 'batched',
				'recipient_to'         => $to,
				'recipient_cc'         => $cc,
				'recipient_bcc'        => $bcc,
				'subject'              => $rendered['subject'],
				'body'                 => $rendered['message'],
				'headers'              => $headers,
				'reply_to'             => (string) ( $policy['reply_to'] ?? '' ),
				'target_scout_id'      => (int) ( $row['scout_id'] ?? 0 ),
				'target_signup_id'     => (int) ( $row['expedition_signup_id'] ?? 0 ),
				'target_signup_type'   => 'expedition',
				'target_team_id'       => (int) ( $row['team_post_id'] ?? 0 ),
				'target_expedition_id' => (int) ( $row['expedition_id'] ?? 0 ),
				'status'               => $envelope['status'] === 'ready' ? 'queued' : 'skipped_no_email',
			);
		}

		$warnings = array();
		if ( $skippedCount > 0 ) {
			$warnings[] = array(
				'code'    => 'skipped_no_email',
				'message' => sprintf( '%d recipient(s) have no valid email and will be skipped.', $skippedCount ),
				'count'   => $skippedCount,
			);
		}
		if ( $mergedCount > 0 ) {
			$warnings[] = array(
				'code'    => 'duplicates_merged',
				'message' => sprintf( '%d duplicate sign-up row(s) merged by Scout ID / Email.', $mergedCount ),
				'count'   => $mergedCount,
			);
		}

		return array(
			'scope'             => $scope,
			'template_slug'     => $templateSlug,
			'policy'            => $policy,
			'recipients'        => $recipients,
			'queue_items'       => $queueItems,
			'digest_targets'    => array_values( $digestTargets ),
			'ready_count'       => $readyCount,
			'cc_count'          => $ccCount,
			'skipped_count'     => $skippedCount,
			'duplicates_merged' => $mergedCount,
			'warnings'          => $warnings,
			'sample_email'      => $sampleEmail,
		);
	}

	/**
	 * @param array<string, mixed> $params
	 * @return array<int, array<string, mixed>>
	 */
	private function fetch_audience_rows( string $scope, array $params ): array {
		$wpdb             = $this->get_wpdb();
		$signupsTable     = $wpdb->prefix . 'ems_expedition_signups';
		$explorersTable   = $wpdb->prefix . 'ems_osm_explorers';
		$unitsTable       = $wpdb->prefix . 'ems_units';
		$teamMembersTable = $wpdb->prefix . 'ems_team_members';
		$postsTable       = $wpdb->posts;
		$postmetaTable    = $wpdb->postmeta;

		$where = array( "s.signup_status != 'archived'" );
		$args  = array();

		if ( ! empty( $params['exclude_declined'] ?? true ) ) {
			$where[] = "s.kanban_stage NOT IN ('cancelled', 'withdrawn')";
		}

		if ( ! empty( $params['dofe_levels'] ) && is_array( $params['dofe_levels'] ) ) {
			$levels = array_values( array_filter( array_map( 'strtolower', array_map( 'sanitize_key', $params['dofe_levels'] ) ) ) );
			if ( ! empty( $levels ) ) {
				$ph      = implode( ', ', array_fill( 0, count( $levels ), '%s' ) );
				$where[] = "LOWER(s.dofe_level) IN ({$ph})";
				$args    = array_merge( $args, $levels );
			}
		}

		if ( $scope === 'team' ) {
			$teamIds = is_array( $params['team_ids'] ?? null ) ? array_filter( array_map( 'intval', $params['team_ids'] ) ) : array();
			$expId   = (int) ( $params['expedition_id'] ?? 0 );
			if ( ! empty( $teamIds ) ) {
				$ph      = implode( ', ', array_fill( 0, count( $teamIds ), '%d' ) );
				$where[] = "tm.team_post_id IN ({$ph})";
				$args    = array_merge( $args, $teamIds );
			} elseif ( $expId > 0 ) {
				$where[] = 't.post_parent = %d';
				$args[]  = $expId;
			}
		}

		$whereSql = implode( ' AND ', $where );

		$sql = "SELECT
				s.id AS expedition_signup_id,
				s.scout_id,
				s.dofe_level,
				s.expedition_preferences,
				COALESCE(NULLIF(pm_transport.meta_value, ''), '') AS expedition_transport,
				COALESCE(NULLIF(u.name, ''), s.unit_name, '') AS unit_name,
				COALESCE(NULLIF(u.leader_email, ''), s.leader_email, '') AS unit_leader_email,
				COALESCE(NULLIF(e.first_name, ''), s.explorer_first_name) AS first_name,
				COALESCE(NULLIF(e.last_name, ''), s.explorer_last_name) AS last_name,
				COALESCE(NULLIF(e.email1, ''), NULLIF(e.email, ''), NULLIF(s.explorer_email, ''), '') AS resolved_explorer_email,
				COALESCE(NULLIF(e.p1_email1, ''), NULLIF(e.parent_email, ''), NULLIF(s.parent_email, ''), '') AS resolved_parent_email,
				e.p1_email1 AS osm_p1_email1,
				e.p1_email2 AS osm_p1_email2,
				e.p2_email1 AS osm_p2_email1,
				e.p2_email2 AS osm_p2_email2,
				s.parent_email AS signup_parent_email,
				tm.team_post_id,
				t.post_parent AS expedition_id,
				COALESCE(NULLIF(pm_code.meta_value, ''), t.post_title, '') AS team_code,
				COALESCE(NULLIF(pm_lic.meta_value, ''), '') AS assigned_lic_email
			FROM {$signupsTable} s
			LEFT JOIN {$explorersTable} e ON (s.scout_id > 0 AND s.scout_id = e.scout_id)
			LEFT JOIN {$unitsTable} u ON (s.unit_id > 0 AND s.unit_id = u.unit_id)
			LEFT JOIN {$teamMembersTable} tm ON (tm.expedition_signup_id = s.id)
			LEFT JOIN {$postsTable} t ON (t.ID = tm.team_post_id AND t.post_type = 'team')
			LEFT JOIN {$postmetaTable} pm_code ON (pm_code.post_id = t.ID AND pm_code.meta_key = 'ems_team_code')
			LEFT JOIN {$postmetaTable} pm_lic ON (pm_lic.post_id = t.post_parent AND pm_lic.meta_key = 'ems_lic_email')
			LEFT JOIN {$postmetaTable} pm_transport ON (pm_transport.post_id = t.post_parent AND pm_transport.meta_key = 'ems_transport')
			WHERE {$whereSql}
			ORDER BY s.id ASC";

		if ( ! empty( $args ) ) {
			$sql = $wpdb->prepare( $sql, ...$args );
		}

		$results = $wpdb->get_results( $sql, ARRAY_A );
		return is_array( $results ) ? $results : array();
	}

	/**
	 * Previews single or bulk Unit Leader invitations for the common dispatch modal.
	 */
	public function preview_leader_invite( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$params      = $this->extract_params( $request );
		$targetEmail = strtolower( trim( (string) ( $params['leader_email'] ?? '' ) ) );
		$unitRepo    = new \EMS\Data\Unit_Repository();
		$units       = $unitRepo->list_active_units();
		$policy      = $this->registry->get_effective_policy( 'leader_invite' );

		$byEmail = array();
		foreach ( $units as $u ) {
			$email = strtolower( trim( (string) ( $u['leader_email'] ?? '' ) ) );
			if ( $email === '' || ! is_email( $email ) ) {
				continue;
			}
			if ( $targetEmail !== '' && $email !== $targetEmail ) {
				continue;
			}
			if ( ! isset( $byEmail[ $email ] ) ) {
				$byEmail[ $email ] = array(
					'email' => $email,
					'units' => array(),
				);
			}
			$uName = trim( (string) ( $u['name'] ?? $u['short_code'] ?? '' ) );
			if ( $uName !== '' ) {
				$byEmail[ $email ]['units'][] = $uName;
			}
		}

		$allUnitsEmails = function_exists( 'get_option' ) ? get_option( 'ems_leader_all_units_emails', array() ) : array();
		if ( is_array( $allUnitsEmails ) ) {
			foreach ( $allUnitsEmails as $rawEmail ) {
				$email = strtolower( trim( (string) $rawEmail ) );
				if ( $email === '' || ! is_email( $email ) ) {
					continue;
				}
				if ( $targetEmail !== '' && $email !== $targetEmail ) {
					continue;
				}
				if ( ! isset( $byEmail[ $email ] ) ) {
					$byEmail[ $email ] = array(
						'email' => $email,
						'units' => array( 'All Units' ),
					);
				}
			}
		}

		$recipients = array();
		$idx        = 1;
		$sample     = null;
		$siteName   = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'EMS';

		foreach ( $byEmail as $email => $entry ) {
			$user          = function_exists( 'get_user_by' ) ? get_user_by( 'email', $email ) : false;
			$invitedAt     = $user ? (string) get_user_meta( (int) $user->ID, 'ems_leader_invited_at', true ) : '';
			$lastLoginAt   = $user ? (string) get_user_meta( (int) $user->ID, 'ems_last_login_at', true ) : '';
			$alreadyActive = $invitedAt !== '' || $lastLoginAt !== '';

			// Bulk mode skips already-invited leaders unless targeting a specific leader.
			if ( $targetEmail === '' && $alreadyActive ) {
				continue;
			}

			$envelope = $this->resolver->resolveEnvelope(
				array(
					'unit_leader_email' => $email,
					'leader_email'      => $email,
				),
				$policy
			);
			$unitNamesStr = implode( ', ', $entry['units'] );

			$recipients[] = array(
				'expedition_signup_id' => $idx++,
				'explorer_name'        => $user ? ( $user->display_name ?: $email ) : $email,
				'explorer_email'       => $email,
				'recipient_to'         => (string) ( $envelope['to'] ?: $email ),
				'recipient_cc'         => (array) ( $envelope['cc'] ?? array() ),
				'has_valid_email'      => true,
				'notification_status'  => $invitedAt !== '' ? 'notified' : 'draft',
				'unit_name'            => $unitNamesStr,
			);

			if ( $sample === null ) {
				$rendered = $this->template_service->resolve_template(
					'ems_leader_invite_email_subject',
					\EMS\Data\Unit_Repository::DEFAULT_INVITE_SUBJECT,
					'ems_leader_invite_email_body',
					\EMS\Data\Unit_Repository::DEFAULT_INVITE_BODY,
					array(
						'{{unit_name}}'        => $unitNamesStr ?: 'Your Unit',
						'{{units}}'            => $unitNamesStr ?: 'Your Unit',
						'{{set_password_url}}' => 'https://example.org/wp-login.php?action=rp&key=sample',
						'{{dashboard_url}}'    => home_url( '/leader-dashboard/' ),
						'{{site_name}}'        => $siteName,
						'{{user_email}}'       => $email,
					)
				);
				$sample = array(
					'to'      => (string) ( $envelope['to'] ?: $email ),
					'cc'      => (array) ( $envelope['cc'] ?? array() ),
					'subject' => $rendered['subject'],
					'message' => $rendered['message'],
				);
			}
		}

		return new \WP_REST_Response(
			array(
				'recipients'        => $recipients,
				'sample_email'      => $sample,
				'addressing_policy' => $policy,
			),
			200
		);
	}

	/**
	 * Dispatches selected Unit Leader invitations from the common dispatch modal.
	 */
	public function dispatch_leader_invite( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$params   = $this->extract_params( $request );
		$emails   = is_array( $params['emails'] ?? null ) ? $params['emails'] : array();
		$unitRepo = new \EMS\Data\Unit_Repository();

		$sent   = 0;
		$failed = 0;
		foreach ( $emails as $raw ) {
			$email = strtolower( trim( (string) $raw ) );
			if ( $email === '' || ! is_email( $email ) ) {
				++$failed;
				continue;
			}
			if ( $unitRepo->invite_leader_by_email( $email, true ) ) {
				++$sent;
			} else {
				++$failed;
			}
		}

		return new \WP_REST_Response(
			array(
				'sent_count'   => $sent,
				'failed_count' => $failed,
			),
			200
		);
	}

	/**
	 * Normalizes a signup/team row's transport mode to 'foot' | 'biking' | 'paddling' | ''.
	 *
	 * @param array<string, mixed> $row
	 */
	private function resolve_row_transport_mode( array $row ): string {
		$raw = strtolower( trim( (string) ( $row['expedition_transport'] ?? '' ) ) );
		if ( $raw === '' && ! empty( $row['expedition_preferences'] ) ) {
			$prefs = is_string( $row['expedition_preferences'] )
				? json_decode( $row['expedition_preferences'], true )
				: $row['expedition_preferences'];
			if ( is_array( $prefs ) ) {
				$raw = strtolower( trim( (string) ( $prefs['exped_type'] ?? $prefs['transport_mode'] ?? '' ) ) );
			}
		}
		if ( $raw === '' ) {
			return '';
		}
		if ( str_contains( $raw, 'bik' ) || str_contains( $raw, 'cycl' ) ) {
			return 'biking';
		}
		if ( str_contains( $raw, 'paddl' ) || str_contains( $raw, 'canoe' ) || str_contains( $raw, 'kayak' ) ) {
			return 'paddling';
		}
		if ( str_contains( $raw, 'hill' ) || str_contains( $raw, 'foot' ) || str_contains( $raw, 'walk' ) ) {
			return 'foot';
		}
		return $raw;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function extract_params( \WP_REST_Request $request ): array {
		return $request->get_json_params();
	}
}
