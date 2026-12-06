<?php
namespace EMS\Data;

class Signup_Repository {
	private object $wpdb;

	public function __construct( ?object $wpdb = null ) {
		if ( $wpdb === null ) {
			global $wpdb;
		}
		$this->wpdb = $wpdb;
	}

	/**
	 * Create a new Participant Place signup
	 */
	public function create_participant_signup( array $data ): int {
		$now = current_time( 'mysql' );

		$insert_data = array(
			'scout_id'            => (int) ( $data['scout_id'] ?? 0 ),
			'parent_user_id'      => (int) ( $data['parent_user_id'] ?? get_current_user_id() ),
			'unit_id'             => ! empty( $data['unit_id'] ) ? (int) $data['unit_id'] : null,
			'unit_name'           => sanitize_text_field( $data['unit_name'] ?? '' ),
			'explorer_first_name' => sanitize_text_field( $data['explorer_first_name'] ?? '' ),
			'explorer_last_name'  => sanitize_text_field( $data['explorer_last_name'] ?? '' ),
			'explorer_email'      => sanitize_email( $data['explorer_email'] ?? '' ),
			'parent_email'        => sanitize_email( $data['parent_email'] ?? '' ),
			'leader_email'        => sanitize_email( $data['leader_email'] ?? '' ),
			'dofe_level'          => strtolower( sanitize_text_field( $data['dofe_level'] ?? '' ) ),
			'dob'                 => ! empty( $data['dob'] ) ? sanitize_text_field( $data['dob'] ) : null,
			'dofe_registered'     => sanitize_text_field( $data['dofe_registered'] ?? 'n' ),
			'dofe_number'         => ! empty( $data['dofe_number'] ) ? sanitize_text_field( $data['dofe_number'] ) : null,
			'dofe_org'            => ! empty( $data['dofe_org'] ) ? sanitize_text_field( $data['dofe_org'] ) : null,
			'bronze_completion'   => ! empty( $data['bronze_completion'] ) ? ( is_array( $data['bronze_completion'] ) ? json_encode( $data['bronze_completion'] ) : $data['bronze_completion'] ) : null,
			'silver_completion'   => ! empty( $data['silver_completion'] ) ? ( is_array( $data['silver_completion'] ) ? json_encode( $data['silver_completion'] ) : $data['silver_completion'] ) : null,
			'signup_status'       => sanitize_text_field( $data['signup_status'] ?? 'submitted' ),
			'kanban_stage'        => sanitize_text_field( $data['kanban_stage'] ?? 'new' ),
			'payment_status'      => sanitize_text_field( $data['payment_status'] ?? 'pending' ),
			'form_submission_id'  => (int) ( $data['form_submission_id'] ?? 0 ),
			'created_at'          => $now,
			'updated_at'          => $now,
		);

		$format = array(
			'%d',
			'%d',
			'%d',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%d',
			'%s',
			'%s',
		);

		$result = $this->wpdb->insert(
			"{$this->wpdb->prefix}ems_participant_signups",
			$insert_data,
			$format
		);

		if ( $result === false ) {
			return 0;
		}

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * Create a new Expedition signup
	 */
	public function create_expedition_signup( array $data ): int {
		$now = current_time( 'mysql' );

		$insert_data = array(
			'scout_id'                 => (int) ( $data['scout_id'] ?? 0 ),
			'parent_user_id'           => (int) ( $data['parent_user_id'] ?? get_current_user_id() ),
			'unit_id'                  => ! empty( $data['unit_id'] ) ? (int) $data['unit_id'] : null,
			'unit_name'                => sanitize_text_field( $data['unit_name'] ?? '' ),
			'explorer_first_name'      => sanitize_text_field( $data['explorer_first_name'] ?? '' ),
			'explorer_last_name'       => sanitize_text_field( $data['explorer_last_name'] ?? '' ),
			'explorer_email'           => sanitize_email( $data['explorer_email'] ?? '' ),
			'parent_email'             => sanitize_email( $data['parent_email'] ?? '' ),
			'leader_email'             => sanitize_email( $data['leader_email'] ?? '' ),
			'dofe_level'               => strtolower( sanitize_text_field( $data['dofe_level'] ?? '' ) ),
			'dob'                      => ! empty( $data['dob'] ) ? sanitize_text_field( $data['dob'] ) : null,
			'dofe_registered'          => sanitize_text_field( $data['dofe_registered'] ?? 'n' ),
			'dofe_number'              => ! empty( $data['dofe_number'] ) ? sanitize_text_field( $data['dofe_number'] ) : null,
			'expedition_preferences'   => ! empty( $data['expedition_preferences'] ) ? ( is_array( $data['expedition_preferences'] ) ? json_encode( $data['expedition_preferences'] ) : $data['expedition_preferences'] ) : null,
			'additional_support_needs' => ! empty( $data['additional_support_needs'] ) ? sanitize_textarea_field( $data['additional_support_needs'] ) : null,
			'first_aid_status'         => sanitize_text_field( $data['first_aid_status'] ?? 'none' ),
			'first_aid_expiry'         => ! empty( $data['first_aid_expiry'] ) ? sanitize_text_field( $data['first_aid_expiry'] ) : null,
			'signup_status'            => sanitize_text_field( $data['signup_status'] ?? 'submitted' ),
			'kanban_stage'             => sanitize_text_field( $data['kanban_stage'] ?? 'new' ),
			'form_submission_id'       => (int) ( $data['form_submission_id'] ?? 0 ),
			'created_at'               => $now,
			'updated_at'               => $now,
		);

		$format = array(
			'%d',
			'%d',
			'%d',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%d',
			'%s',
			'%s',
		);

		$result = $this->wpdb->insert(
			"{$this->wpdb->prefix}ems_expedition_signups",
			$insert_data,
			$format
		);

		if ( $result === false ) {
			return 0;
		}

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * Get a participant signup record by ID
	 */
	public function get_participant_signup( int $id ): ?array {
		$sql = "SELECT * FROM {$this->wpdb->prefix}ems_participant_signups WHERE id = %d";
		$row = $this->wpdb->get_row( $this->wpdb->prepare( $sql, $id ), ARRAY_A );
		return $row ?: null;
	}

	/**
	 * Get an expedition signup record by ID
	 */
	public function get_expedition_signup( int $id ): ?array {
		$sql = "SELECT e.*, COALESCE(NULLIF(e.dofe_number, ''), p.dofe_number) AS dofe_number
                FROM {$this->wpdb->prefix}ems_expedition_signups e
                LEFT JOIN (
                    SELECT p1.scout_id, p1.dofe_number
                    FROM {$this->wpdb->prefix}ems_participant_signups p1
                    INNER JOIN (
                        SELECT scout_id, MAX(id) as max_id
                        FROM {$this->wpdb->prefix}ems_participant_signups
                        WHERE dofe_number IS NOT NULL AND dofe_number != ''
                        GROUP BY scout_id
                    ) p2 ON p1.id = p2.max_id
                ) p ON (e.scout_id > 0 AND e.scout_id = p.scout_id)
                WHERE e.id = %d";
		$row = $this->wpdb->get_row( $this->wpdb->prepare( $sql, $id ), ARRAY_A );
		return $row ?: null;
	}

	/**
	 * Update payment status of a signup by Fluent Form submission entry ID
	 */
	public function update_payment_status_by_submission_id( int $form_submission_id, string $status ): bool {
		$now              = current_time( 'mysql' );
		$sanitized_status = sanitize_text_field( $status );

		$p_result = $this->wpdb->update(
			"{$this->wpdb->prefix}ems_participant_signups",
			array(
				'payment_status' => $sanitized_status,
				'updated_at'     => $now,
			),
			array( 'form_submission_id' => $form_submission_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		return $p_result !== false;
	}

	public function get_participant_signups( string $status = 'all' ): array {
		$osm_cols = 'o.email1 AS osm_email1, o.email2 AS osm_email2, o.p1_email1 AS osm_p1_email1, o.p1_email2 AS osm_p1_email2, o.p2_email1 AS osm_p2_email1, o.p2_email2 AS osm_p2_email2';

		if ( $status === 'all' ) {
			$sql = "SELECT p.*, CASE WHEN o.scout_id IS NOT NULL THEN 1 ELSE 0 END AS is_synced_osm, {$osm_cols} 
                    FROM {$this->wpdb->prefix}ems_participant_signups p
                    LEFT JOIN {$this->wpdb->prefix}ems_osm_explorers o ON (p.scout_id > 0 AND p.scout_id = o.scout_id)
                    ORDER BY p.created_at DESC";
			return $this->wpdb->get_results( $sql, ARRAY_A ) ?: array();
		}

		$db_status = 'submitted';
		if ( $status === 'archived' ) {
			$db_status = 'archived';
		}

		$sql = "SELECT p.*, CASE WHEN o.scout_id IS NOT NULL THEN 1 ELSE 0 END AS is_synced_osm, {$osm_cols} 
                FROM {$this->wpdb->prefix}ems_participant_signups p
                LEFT JOIN {$this->wpdb->prefix}ems_osm_explorers o ON (p.scout_id > 0 AND p.scout_id = o.scout_id)
                WHERE p.signup_status = %s 
                ORDER BY p.created_at DESC";
		return $this->wpdb->get_results( $this->wpdb->prepare( $sql, $db_status ), ARRAY_A ) ?: array();
	}

	/**
	 * Get expedition signups filtered by status
	 */
	public function get_expedition_signups( string $status = 'all' ): array {
		$join_sql = "LEFT JOIN (
            SELECT p1.scout_id, p1.dofe_number
            FROM {$this->wpdb->prefix}ems_participant_signups p1
            INNER JOIN (
                SELECT scout_id, MAX(id) as max_id
                FROM {$this->wpdb->prefix}ems_participant_signups
                WHERE dofe_number IS NOT NULL AND dofe_number != ''
                GROUP BY scout_id
            ) p2 ON p1.id = p2.max_id
        ) p ON (e.scout_id > 0 AND e.scout_id = p.scout_id)
        LEFT JOIN {$this->wpdb->prefix}ems_osm_explorers o ON (e.scout_id > 0 AND e.scout_id = o.scout_id)";

		$osm_cols = 'o.email1 AS osm_email1, o.email2 AS osm_email2, o.p1_email1 AS osm_p1_email1, o.p1_email2 AS osm_p1_email2, o.p2_email1 AS osm_p2_email1, o.p2_email2 AS osm_p2_email2';

		if ( $status === 'all' ) {
			$sql = "SELECT e.*, COALESCE(NULLIF(e.dofe_number, ''), p.dofe_number) AS dofe_number, CASE WHEN o.scout_id IS NOT NULL THEN 1 ELSE 0 END AS is_synced_osm, {$osm_cols} 
                    FROM {$this->wpdb->prefix}ems_expedition_signups e 
                    {$join_sql}
                    ORDER BY e.created_at DESC";
			return $this->wpdb->get_results( $sql, ARRAY_A ) ?: array();
		}

		$db_status = 'submitted';
		if ( $status === 'archived' ) {
			$db_status = 'archived';
		}

		$sql = "SELECT e.*, COALESCE(NULLIF(e.dofe_number, ''), p.dofe_number) AS dofe_number, CASE WHEN o.scout_id IS NOT NULL THEN 1 ELSE 0 END AS is_synced_osm, {$osm_cols} 
                FROM {$this->wpdb->prefix}ems_expedition_signups e 
                {$join_sql}
                WHERE e.signup_status = %s 
                ORDER BY e.created_at DESC";
		return $this->wpdb->get_results( $this->wpdb->prepare( $sql, $db_status ), ARRAY_A ) ?: array();
	}

	/**
	 * Process (allocate) a participant place signup
	 */
	public function process_participant_signup( int $id, int $user_id, ?string $dofe_number = null ): bool {
		$update_data = array(
			'processed_by'  => $user_id,
			'processed_at'  => current_time( 'mysql' ),
			'updated_at'    => current_time( 'mysql' ),
		);

		$format = array( '%d', '%s', '%s' );

		if ( ! empty( $dofe_number ) ) {
			$update_data['dofe_number'] = sanitize_text_field( $dofe_number );
			$format[]                   = '%s';
		}

		$result = $this->wpdb->update(
			"{$this->wpdb->prefix}ems_participant_signups",
			$update_data,
			array( 'id' => $id ),
			$format,
			array( '%d' )
		);
		return $result !== false;
	}

	/**
	 * Archive a participant signup
	 */
	public function archive_participant_signup( int $id ): bool {
		$result = $this->wpdb->update(
			"{$this->wpdb->prefix}ems_participant_signups",
			array(
				'signup_status' => 'archived',
				'updated_at'    => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		return $result !== false;
	}

	/**
	 * Archive an expedition signup
	 */
	public function archive_expedition_signup( int $id ): bool {
		$result = $this->wpdb->update(
			"{$this->wpdb->prefix}ems_expedition_signups",
			array(
				'signup_status' => 'archived',
				'updated_at'    => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		return $result !== false;
	}

	/**
	 * Update additive processing status & notes without altering signup_status.
	 */
	public function update_kanban_stage( int $id, string $signup_type, string $kanban_stage, ?string $processing_notes = null ): bool {
		$valid_stages = $signup_type === 'participant'
			? array( 'new', 'on_hold', 'place_allocated', 'cancelled' )
			: array( 'new', 'team_allocated', 'expedition_completed', 'cancelled', 'withdrawn' );

		if ( ! in_array( $kanban_stage, $valid_stages, true ) ) {
			return false;
		}

		$table = $signup_type === 'participant'
			? "{$this->wpdb->prefix}ems_participant_signups"
			: "{$this->wpdb->prefix}ems_expedition_signups";

		$data   = array(
			'kanban_stage' => $kanban_stage,
			'updated_at'   => current_time( 'mysql' ),
		);
		$format = array( '%s', '%s' );

		if ( $processing_notes !== null ) {
			$data['processing_notes'] = sanitize_textarea_field( $processing_notes );
			$format[]                 = '%s';
		}

		$result = $this->wpdb->update(
			$table,
			$data,
			array( 'id' => $id ),
			$format,
			array( '%d' )
		);

		return $result !== false;
	}

	/**
	 * Set or clear participant_place_allocated (and optional participant_signup_id) on an expedition signup.
	 */
	public function set_participant_place_allocated( int $expedition_signup_id, bool $allocated, ?int $participant_signup_id = null ): bool {
		$data   = array(
			'participant_place_allocated' => $allocated ? 1 : 0,
			'updated_at'                  => current_time( 'mysql' ),
		);
		$format = array( '%d', '%s' );

		if ( $participant_signup_id !== null ) {
			$data['participant_signup_id'] = $participant_signup_id > 0 ? $participant_signup_id : null;
			$format[]                      = $participant_signup_id > 0 ? '%d' : '%s';
		}

		$result = $this->wpdb->update(
			"{$this->wpdb->prefix}ems_expedition_signups",
			$data,
			array( 'id' => $expedition_signup_id ),
			$format,
			array( '%d' )
		);

		return $result !== false;
	}

	/**
	 * Sync a Participant Place allocation (or de-allocation) to matching Expedition signups at the same DofE level.
	 *
	 * @return int[] IDs of updated expedition signups.
	 */
	public function sync_participant_place_allocation_to_expeditions( int $participant_signup_id, bool $allocated ): array {
		$participant = $this->get_participant_signup( $participant_signup_id );
		if ( ! $participant ) {
			return array();
		}

		$exp_table  = "{$this->wpdb->prefix}ems_expedition_signups";
		$now        = current_time( 'mysql' );
		$dofe_level = strtolower( trim( (string) ( $participant['dofe_level'] ?? '' ) ) );
		$scout_id   = (int) ( $participant['scout_id'] ?? 0 );

		if ( ! $allocated ) {
			// Clear only rows explicitly linked to this participant signup.
			$linked_ids = $this->wpdb->get_col(
				$this->wpdb->prepare(
					"SELECT id FROM {$exp_table} WHERE participant_signup_id = %d",
					$participant_signup_id
				)
			) ?: array();

			if ( ! empty( $linked_ids ) ) {
				$this->wpdb->query(
					$this->wpdb->prepare(
						"UPDATE {$exp_table} SET participant_place_allocated = 0, participant_signup_id = NULL, updated_at = %s WHERE participant_signup_id = %d",
						$now,
						$participant_signup_id
					)
				);
			}

			return array_map( 'intval', $linked_ids );
		}

		if ( $scout_id > 0 ) {
			$matched_ids = $this->wpdb->get_col(
				$this->wpdb->prepare(
					"SELECT id FROM {$exp_table} WHERE scout_id = %d AND LOWER(dofe_level) = %s",
					$scout_id,
					$dofe_level
				)
			) ?: array();
		} else {
			$first_name   = strtolower( trim( (string) ( $participant['explorer_first_name'] ?? '' ) ) );
			$last_name    = strtolower( trim( (string) ( $participant['explorer_last_name'] ?? '' ) ) );
			$parent_email = strtolower( trim( (string) ( $participant['parent_email'] ?? '' ) ) );

			$matched_ids = $this->wpdb->get_col(
				$this->wpdb->prepare(
					"SELECT id FROM {$exp_table}
					 WHERE scout_id = 0
					   AND LOWER(dofe_level) = %s
					   AND LOWER(TRIM(explorer_first_name)) = %s
					   AND LOWER(TRIM(explorer_last_name)) = %s
					   AND LOWER(TRIM(COALESCE(parent_email, ''))) = %s",
					$dofe_level,
					$first_name,
					$last_name,
					$parent_email
				)
			) ?: array();
		}

		$matched_ids = array_map( 'intval', $matched_ids );
		foreach ( $matched_ids as $exp_id ) {
			$this->set_participant_place_allocated( $exp_id, true, $participant_signup_id );
		}

		return $matched_ids;
	}

	/**
	 * Copy canonical OSM explorer/parent emails onto all active sign-up rows for a scout_id.
	 */
	public function sync_contacts_from_osm( int $scout_id, string $explorer_email, string $parent_email ): int {
		if ( $scout_id <= 0 ) {
			return 0;
		}

		$now           = current_time( 'mysql' );
		$clean_exp     = sanitize_email( $explorer_email );
		$clean_parent  = sanitize_email( $parent_email );
		$updated_total = 0;

		foreach ( array( 'ems_participant_signups', 'ems_expedition_signups' ) as $suffix ) {
			$table = $this->wpdb->prefix . $suffix;
			$data  = array( 'updated_at' => $now );
			$fmt   = array( '%s' );

			if ( $clean_exp !== '' ) {
				$data['explorer_email'] = $clean_exp;
				$fmt[]                  = '%s';
			}
			if ( $clean_parent !== '' ) {
				$data['parent_email'] = $clean_parent;
				$fmt[]                = '%s';
			}

			if ( count( $data ) === 1 ) {
				continue;
			}

			$res = $this->wpdb->update(
				$table,
				$data,
				array(
					'scout_id'      => $scout_id,
					'signup_status' => 'submitted',
				),
				$fmt,
				array( '%d', '%s' )
			);

			if ( is_int( $res ) ) {
				$updated_total += $res;
			}
		}

		return $updated_total;
	}

	/**
	 * Reconcile / match unmatched signups (scout_id = 0) to a synced OSM explorer.
	 */
	public function reconcile_signup( int $signup_id, string $signup_type, int $scout_id ): bool {
		if ( $signup_type === 'participant' ) {
			$signup = $this->get_participant_signup( $signup_id );
		} else {
			$signup = $this->get_expedition_signup( $signup_id );
		}

		if ( ! $signup ) {
			return false;
		}

		$first_name   = $signup['explorer_first_name'];
		$last_name    = $signup['explorer_last_name'];
		$email        = $signup['explorer_email'];
		$parent_email = $signup['parent_email'];

		$this->wpdb->query( 'START TRANSACTION' );

		// Explicitly update current record if unlinked
		if ( $signup_type === 'participant' ) {
			$this->wpdb->query(
				$this->wpdb->prepare(
					"UPDATE {$this->wpdb->prefix}ems_participant_signups SET scout_id = %d WHERE id = %d",
					$scout_id,
					$signup_id
				)
			);
		} else {
			$this->wpdb->query(
				$this->wpdb->prepare(
					"UPDATE {$this->wpdb->prefix}ems_expedition_signups SET scout_id = %d WHERE id = %d",
					$scout_id,
					$signup_id
				)
			);
		}

		// Batch update participant places
		$p_sql = $this->wpdb->prepare(
			"UPDATE {$this->wpdb->prefix}ems_participant_signups 
			SET scout_id = %d 
			WHERE scout_id = 0 AND signup_status = 'submitted' AND (
				(explorer_email = %s AND explorer_email != '') OR 
				(LOWER(explorer_first_name) = LOWER(%s) AND LOWER(explorer_last_name) = LOWER(%s) AND (parent_email = %s OR parent_email = '' OR %s = ''))
			)",
			$scout_id,
			$email,
			$first_name,
			$last_name,
			$parent_email,
			$parent_email
		);
		$this->wpdb->query( $p_sql );

		// Batch update expedition preferences
		$e_sql = $this->wpdb->prepare(
			"UPDATE {$this->wpdb->prefix}ems_expedition_signups 
			SET scout_id = %d 
			WHERE scout_id = 0 AND signup_status = 'submitted' AND (
				(explorer_email = %s AND explorer_email != '') OR 
				(LOWER(explorer_first_name) = LOWER(%s) AND LOWER(explorer_last_name) = LOWER(%s) AND (parent_email = %s OR parent_email = '' OR %s = ''))
			)",
			$scout_id,
			$email,
			$first_name,
			$last_name,
			$parent_email,
			$parent_email
		);
		$this->wpdb->query( $e_sql );

		// Atomically propagate scout_id to team_members and cohort_members anchored on expedition_signup_id.
		if ( $signup_type !== 'participant' ) {
			$this->wpdb->query(
				$this->wpdb->prepare(
					"UPDATE {$this->wpdb->prefix}ems_team_members SET scout_id = %d WHERE expedition_signup_id = %d",
					$scout_id,
					$signup_id
				)
			);
			$this->wpdb->query(
				$this->wpdb->prepare(
					"UPDATE {$this->wpdb->prefix}ems_cohort_members SET scout_id = %d WHERE expedition_signup_id = %d",
					$scout_id,
					$signup_id
				)
			);
		}

		$this->wpdb->query(
			$this->wpdb->prepare(
				"UPDATE {$this->wpdb->prefix}ems_team_members tm
				INNER JOIN {$this->wpdb->prefix}ems_expedition_signups s ON s.id = tm.expedition_signup_id
				SET tm.scout_id = s.scout_id
				WHERE tm.scout_id = 0 AND s.scout_id = %d",
				$scout_id
			)
		);

		$this->wpdb->query(
			$this->wpdb->prepare(
				"UPDATE {$this->wpdb->prefix}ems_cohort_members cm
				INNER JOIN {$this->wpdb->prefix}ems_expedition_signups s ON s.id = cm.expedition_signup_id
				SET cm.scout_id = s.scout_id
				WHERE cm.scout_id = 0 AND s.scout_id = %d",
				$scout_id
			)
		);

		$this->wpdb->query( 'COMMIT' );
		return true;
	}

	/**
	 * Auto-heal paired signups where one is matched to OSM (scout_id > 0)
	 * and the other is unmatched (scout_id = 0).
	 */
	public function auto_heal_paired_scout_ids(): void {
		$p_sql = "UPDATE {$this->wpdb->prefix}ems_participant_signups p
			INNER JOIN {$this->wpdb->prefix}ems_expedition_signups e
			ON (
				(p.explorer_email = e.explorer_email AND p.explorer_email != '')
				OR (
					LOWER(p.explorer_first_name) = LOWER(e.explorer_first_name)
					AND LOWER(p.explorer_last_name) = LOWER(e.explorer_last_name)
					AND (p.parent_email = e.parent_email OR p.parent_email = '' OR e.parent_email = '' OR p.unit_name = e.unit_name)
				)
			)
			SET p.scout_id = e.scout_id
			WHERE p.scout_id = 0 AND e.scout_id > 0 AND p.signup_status = 'submitted' AND e.signup_status = 'submitted'";

		$e_sql = "UPDATE {$this->wpdb->prefix}ems_expedition_signups e
			INNER JOIN {$this->wpdb->prefix}ems_participant_signups p
			ON (
				(e.explorer_email = p.explorer_email AND e.explorer_email != '')
				OR (
					LOWER(e.explorer_first_name) = LOWER(p.explorer_first_name)
					AND LOWER(e.explorer_last_name) = LOWER(p.explorer_last_name)
					AND (e.parent_email = p.parent_email OR e.parent_email = '' OR p.parent_email = '' OR e.unit_name = p.unit_name)
				)
			)
			SET e.scout_id = p.scout_id
			WHERE e.scout_id = 0 AND p.scout_id > 0 AND e.signup_status = 'submitted' AND p.signup_status = 'submitted'";

		$tm_sql = "UPDATE {$this->wpdb->prefix}ems_team_members tm
			INNER JOIN {$this->wpdb->prefix}ems_expedition_signups s ON s.id = tm.expedition_signup_id
			SET tm.scout_id = s.scout_id
			WHERE tm.scout_id = 0 AND s.scout_id > 0";

		$cm_sql = "UPDATE {$this->wpdb->prefix}ems_cohort_members cm
			INNER JOIN {$this->wpdb->prefix}ems_expedition_signups s ON s.id = cm.expedition_signup_id
			SET cm.scout_id = s.scout_id
			WHERE cm.scout_id = 0 AND s.scout_id > 0";

		$this->wpdb->query( $p_sql );
		$this->wpdb->query( $e_sql );
		$this->wpdb->query( $tm_sql );
		$this->wpdb->query( $cm_sql );
	}

	/**
	 * Unlink a matched signup back to guest status (scout_id = 0).
	 */
	public function unlink_signup( int $signup_id, string $signup_type ): bool {
		if ( $signup_type === 'participant' ) {
			$signup = $this->get_participant_signup( $signup_id );
		} else {
			$signup = $this->get_expedition_signup( $signup_id );
		}

		if ( ! $signup || (int) $signup['scout_id'] === 0 ) {
			return false;
		}

		$scout_id     = (int) $signup['scout_id'];
		$first_name   = $signup['explorer_first_name'];
		$last_name    = $signup['explorer_last_name'];
		$email        = $signup['explorer_email'];
		$parent_email = $signup['parent_email'];

		// Enforce safety constraint: explorer must not be assigned to any teams
		$assigned = $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->wpdb->prefix}ems_team_members WHERE scout_id = %d",
				$scout_id
			)
		);
		if ( $assigned > 0 ) {
			throw new \RuntimeException( 'Cannot unlink explorer who is currently assigned to a team.' );
		}

		$this->wpdb->query( 'START TRANSACTION' );

		// Batch update participant places back to 0
		$p_sql = $this->wpdb->prepare(
			"UPDATE {$this->wpdb->prefix}ems_participant_signups 
			SET scout_id = 0 
			WHERE scout_id = %d AND signup_status = 'submitted' AND (
				(explorer_email = %s AND explorer_email != '') OR 
				(LOWER(explorer_first_name) = LOWER(%s) AND LOWER(explorer_last_name) = LOWER(%s) AND parent_email = %s)
			)",
			$scout_id,
			$email,
			$first_name,
			$last_name,
			$parent_email
		);
		$this->wpdb->query( $p_sql );

		// Batch update expedition preferences back to 0
		$e_sql = $this->wpdb->prepare(
			"UPDATE {$this->wpdb->prefix}ems_expedition_signups 
			SET scout_id = 0 
			WHERE scout_id = %d AND signup_status = 'submitted' AND (
				(explorer_email = %s AND explorer_email != '') OR 
				(LOWER(explorer_first_name) = LOWER(%s) AND LOWER(explorer_last_name) = LOWER(%s) AND parent_email = %s)
			)",
			$scout_id,
			$email,
			$first_name,
			$last_name,
			$parent_email
		);
		$this->wpdb->query( $e_sql );

		$this->wpdb->query( 'COMMIT' );
		return true;
	}

	/**
	 * Update the selected unit on a signup entry and any paired signups for the same explorer.
	 *
	 * @return array{unit_id: int, unit_name: string, leader_email: string}|false
	 */
	public function update_signup_unit( int $signup_id, string $signup_type, int $unit_id ): array|false {
		if ( $signup_type === 'participant' ) {
			$signup = $this->get_participant_signup( $signup_id );
		} else {
			$signup = $this->get_expedition_signup( $signup_id );
		}

		if ( ! $signup ) {
			return false;
		}

		$unit = $this->wpdb->get_row(
			$this->wpdb->prepare(
				"SELECT unit_id, short_code, name, leader_email FROM {$this->wpdb->prefix}ems_units WHERE unit_id = %d",
				$unit_id
			),
			ARRAY_A
		);

		if ( ! $unit ) {
			return false;
		}

		$resolved_unit_id = (int) $unit['unit_id'];
		$unit_name        = ! empty( $unit['short_code'] ) ? (string) $unit['short_code'] : (string) $unit['name'];
		$leader_email     = (string) ( $unit['leader_email'] ?? '' );
		$now              = current_time( 'mysql' );

		$scout_id     = (int) ( $signup['scout_id'] ?? 0 );
		$first_name   = (string) ( $signup['explorer_first_name'] ?? '' );
		$last_name    = (string) ( $signup['explorer_last_name'] ?? '' );
		$email        = (string) ( $signup['explorer_email'] ?? '' );
		$parent_email = (string) ( $signup['parent_email'] ?? '' );

		$this->wpdb->query( 'START TRANSACTION' );

		if ( $scout_id > 0 ) {
			$p_sql = $this->wpdb->prepare(
				"UPDATE {$this->wpdb->prefix}ems_participant_signups
				SET unit_id = %d, unit_name = %s, leader_email = %s, updated_at = %s
				WHERE scout_id = %d",
				$resolved_unit_id,
				$unit_name,
				$leader_email,
				$now,
				$scout_id
			);
			$e_sql = $this->wpdb->prepare(
				"UPDATE {$this->wpdb->prefix}ems_expedition_signups
				SET unit_id = %d, unit_name = %s, leader_email = %s, updated_at = %s
				WHERE scout_id = %d",
				$resolved_unit_id,
				$unit_name,
				$leader_email,
				$now,
				$scout_id
			);
		} else {
			$p_id  = $signup_type === 'participant' ? $signup_id : 0;
			$e_id  = $signup_type === 'expedition' ? $signup_id : 0;
			$p_sql = $this->wpdb->prepare(
				"UPDATE {$this->wpdb->prefix}ems_participant_signups
				SET unit_id = %d, unit_name = %s, leader_email = %s, updated_at = %s
				WHERE id = %d OR (
					scout_id = 0 AND (
						(explorer_email = %s AND explorer_email != '') OR
						(LOWER(explorer_first_name) = LOWER(%s) AND LOWER(explorer_last_name) = LOWER(%s) AND parent_email = %s)
					)
				)",
				$resolved_unit_id,
				$unit_name,
				$leader_email,
				$now,
				$p_id,
				$email,
				$first_name,
				$last_name,
				$parent_email
			);
			$e_sql = $this->wpdb->prepare(
				"UPDATE {$this->wpdb->prefix}ems_expedition_signups
				SET unit_id = %d, unit_name = %s, leader_email = %s, updated_at = %s
				WHERE id = %d OR (
					scout_id = 0 AND (
						(explorer_email = %s AND explorer_email != '') OR
						(LOWER(explorer_first_name) = LOWER(%s) AND LOWER(explorer_last_name) = LOWER(%s) AND parent_email = %s)
					)
				)",
				$resolved_unit_id,
				$unit_name,
				$leader_email,
				$now,
				$e_id,
				$email,
				$first_name,
				$last_name,
				$parent_email
			);
		}

		$this->wpdb->query( $p_sql );
		$this->wpdb->query( $e_sql );

		$this->wpdb->query( 'COMMIT' );

		return array(
			'unit_id'      => $resolved_unit_id,
			'unit_name'    => $unit_name,
			'leader_email' => $leader_email,
		);
	}

	/**
	 * Update the DofE level on a signup entry and any paired signups for the same explorer.
	 *
	 * @return array{dofe_level: string}|false
	 */
	public function update_signup_level( int $signup_id, string $signup_type, string $dofe_level ): array|false {
		$valid_levels = array( 'bronze', 'silver', 'gold' );
		$level        = strtolower( trim( $dofe_level ) );
		if ( ! in_array( $level, $valid_levels, true ) ) {
			return false;
		}

		if ( $signup_type === 'participant' ) {
			$signup = $this->get_participant_signup( $signup_id );
		} else {
			$signup = $this->get_expedition_signup( $signup_id );
		}

		if ( ! $signup ) {
			return false;
		}

		$now          = current_time( 'mysql' );
		$scout_id     = (int) ( $signup['scout_id'] ?? 0 );
		$first_name   = (string) ( $signup['explorer_first_name'] ?? '' );
		$last_name    = (string) ( $signup['explorer_last_name'] ?? '' );
		$email        = (string) ( $signup['explorer_email'] ?? '' );
		$parent_email = (string) ( $signup['parent_email'] ?? '' );

		$this->wpdb->query( 'START TRANSACTION' );

		if ( $scout_id > 0 ) {
			$p_sql = $this->wpdb->prepare(
				"UPDATE {$this->wpdb->prefix}ems_participant_signups
				SET dofe_level = %s, updated_at = %s
				WHERE scout_id = %d",
				$level,
				$now,
				$scout_id
			);
			$e_sql = $this->wpdb->prepare(
				"UPDATE {$this->wpdb->prefix}ems_expedition_signups
				SET dofe_level = %s, updated_at = %s
				WHERE scout_id = %d",
				$level,
				$now,
				$scout_id
			);
		} else {
			$p_id  = $signup_type === 'participant' ? $signup_id : 0;
			$e_id  = $signup_type === 'expedition' ? $signup_id : 0;
			$p_sql = $this->wpdb->prepare(
				"UPDATE {$this->wpdb->prefix}ems_participant_signups
				SET dofe_level = %s, updated_at = %s
				WHERE id = %d OR (
					scout_id = 0 AND (
						(explorer_email = %s AND explorer_email != '') OR
						(LOWER(explorer_first_name) = LOWER(%s) AND LOWER(explorer_last_name) = LOWER(%s) AND parent_email = %s)
					)
				)",
				$level,
				$now,
				$p_id,
				$email,
				$first_name,
				$last_name,
				$parent_email
			);
			$e_sql = $this->wpdb->prepare(
				"UPDATE {$this->wpdb->prefix}ems_expedition_signups
				SET dofe_level = %s, updated_at = %s
				WHERE id = %d OR (
					scout_id = 0 AND (
						(explorer_email = %s AND explorer_email != '') OR
						(LOWER(explorer_first_name) = LOWER(%s) AND LOWER(explorer_last_name) = LOWER(%s) AND parent_email = %s)
					)
				)",
				$level,
				$now,
				$e_id,
				$email,
				$first_name,
				$last_name,
				$parent_email
			);
		}

		$this->wpdb->query( $p_sql );
		$this->wpdb->query( $e_sql );

		$this->wpdb->query( 'COMMIT' );

		return array(
			'dofe_level' => $level,
		);
	}

	public function has_additional_support_needs( int $scout_id ): bool {
		if ( $scout_id <= 0 ) {
			return false;
		}
		$exp_asn = $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT additional_support_needs FROM {$this->wpdb->prefix}ems_expedition_signups WHERE scout_id = %d AND additional_support_needs != '' LIMIT 1",
				$scout_id
			)
		);
		return ! empty( $exp_asn );
	}

	/**
	 * Get participant signups for CSV export
	 */
	public function get_participant_signups_for_export( string $status = 'all', string $level = 'all' ): array {
		$conditions = array();
		$params     = array();

		if ( $status !== 'all' ) {
			$conditions[] = 'p.signup_status = %s';
			$params[]     = sanitize_text_field( $status );
		}
		if ( $level !== 'all' ) {
			$conditions[] = 'p.dofe_level = %s';
			$params[]     = sanitize_text_field( $level );
		}

		$where = '';
		if ( ! empty( $conditions ) ) {
			$where = 'WHERE ' . implode( ' AND ', $conditions );
		}

		$sql = "SELECT p.*, 
                       u1.display_name AS processed_by_name,
                       o.wp_user_id AS osm_wp_user_id,
                       CASE WHEN o.scout_id IS NOT NULL THEN 1 ELSE 0 END AS has_osm_record
                FROM {$this->wpdb->prefix}ems_participant_signups p
                LEFT JOIN {$this->wpdb->base_prefix}users u1 ON p.processed_by = u1.ID
                LEFT JOIN {$this->wpdb->prefix}ems_osm_explorers o ON (p.scout_id > 0 AND p.scout_id = o.scout_id)
                {$where}
                ORDER BY p.created_at DESC";

		if ( ! empty( $params ) ) {
			$sql = $this->wpdb->prepare( $sql, $params );
		}

		return $this->wpdb->get_results( $sql, ARRAY_A ) ?: array();
	}

	/**
	 * Update an existing participant signup record from a Fluent Forms re-sync.
	 */
	public function update_participant_signup_from_sync( int $id, array $data ): bool {
		$now = current_time( 'mysql' );

		$update_data = array(
			'scout_id'            => (int) ( $data['scout_id'] ?? 0 ),
			'unit_id'             => ! empty( $data['unit_id'] ) ? (int) $data['unit_id'] : null,
			'unit_name'           => sanitize_text_field( $data['unit_name'] ?? '' ),
			'explorer_first_name' => sanitize_text_field( $data['explorer_first_name'] ?? '' ),
			'explorer_last_name'  => sanitize_text_field( $data['explorer_last_name'] ?? '' ),
			'explorer_email'      => sanitize_email( $data['explorer_email'] ?? '' ),
			'parent_email'        => sanitize_email( $data['parent_email'] ?? '' ),
			'leader_email'        => sanitize_email( $data['leader_email'] ?? '' ),
			'dofe_level'          => strtolower( sanitize_text_field( $data['dofe_level'] ?? '' ) ),
			'dob'                 => ! empty( $data['dob'] ) ? sanitize_text_field( $data['dob'] ) : null,
			'dofe_registered'     => sanitize_text_field( $data['dofe_registered'] ?? 'n' ),
			'dofe_number'         => ! empty( $data['dofe_number'] ) ? sanitize_text_field( $data['dofe_number'] ) : null,
			'dofe_org'            => ! empty( $data['dofe_org'] ) ? sanitize_text_field( $data['dofe_org'] ) : null,
			'bronze_completion'   => ! empty( $data['bronze_completion'] ) ? ( is_array( $data['bronze_completion'] ) ? json_encode( $data['bronze_completion'] ) : $data['bronze_completion'] ) : null,
			'silver_completion'   => ! empty( $data['silver_completion'] ) ? ( is_array( $data['silver_completion'] ) ? json_encode( $data['silver_completion'] ) : $data['silver_completion'] ) : null,
			'updated_at'          => $now,
		);

		$result = $this->wpdb->update(
			"{$this->wpdb->prefix}ems_participant_signups",
			$update_data,
			array( 'id' => $id ),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		return $result !== false;
	}

	/**
	 * Update an existing expedition signup record from a Fluent Forms re-sync.
	 */
	public function update_expedition_signup_from_sync( int $id, array $data ): bool {
		$now = current_time( 'mysql' );

		$update_data = array(
			'scout_id'                 => (int) ( $data['scout_id'] ?? 0 ),
			'unit_id'                  => ! empty( $data['unit_id'] ) ? (int) $data['unit_id'] : null,
			'unit_name'                => sanitize_text_field( $data['unit_name'] ?? '' ),
			'explorer_first_name'      => sanitize_text_field( $data['explorer_first_name'] ?? '' ),
			'explorer_last_name'       => sanitize_text_field( $data['explorer_last_name'] ?? '' ),
			'explorer_email'           => sanitize_email( $data['explorer_email'] ?? '' ),
			'parent_email'             => sanitize_email( $data['parent_email'] ?? '' ),
			'leader_email'             => sanitize_email( $data['leader_email'] ?? '' ),
			'dofe_level'               => strtolower( sanitize_text_field( $data['dofe_level'] ?? '' ) ),
			'dob'                      => ! empty( $data['dob'] ) ? sanitize_text_field( $data['dob'] ) : null,
			'dofe_registered'          => sanitize_text_field( $data['dofe_registered'] ?? 'n' ),
			'dofe_number'              => ! empty( $data['dofe_number'] ) ? sanitize_text_field( $data['dofe_number'] ) : null,
			'expedition_preferences'   => ! empty( $data['expedition_preferences'] ) ? ( is_array( $data['expedition_preferences'] ) ? json_encode( $data['expedition_preferences'] ) : $data['expedition_preferences'] ) : null,
			'additional_support_needs' => ! empty( $data['additional_support_needs'] ) ? sanitize_textarea_field( $data['additional_support_needs'] ) : null,
			'first_aid_status'         => sanitize_text_field( $data['first_aid_status'] ?? 'none' ),
			'first_aid_expiry'         => ! empty( $data['first_aid_expiry'] ) ? sanitize_text_field( $data['first_aid_expiry'] ) : null,
			'updated_at'               => $now,
		);

		$result = $this->wpdb->update(
			"{$this->wpdb->prefix}ems_expedition_signups",
			$update_data,
			array( 'id' => $id ),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		return $result !== false;
	}

	/**
	 * Update leader validation for an expedition signup.
	 *
	 * @param int $id Signup ID.
	 * @param int|null $validated 1 for validated, 0 for not validated, null for unreviewed.
	 */
	public function update_expedition_signup_asn_validation( int $id, ?int $validated ): bool {
		$now = current_time( 'mysql' );

		$update_data = array(
			'asn_validated' => $validated !== null ? (int) $validated : null,
			'updated_at'    => $now,
		);

		$format = array(
			$validated !== null ? '%d' : null,
			'%s',
		);

		$result = $this->wpdb->update(
			"{$this->wpdb->prefix}ems_expedition_signups",
			$update_data,
			array( 'id' => $id ),
			$format,
			array( '%d' )
		);

		return $result !== false;
	}

	/**
	 * Update leader validation for all expedition signups of a scout.
	 *
	 * @param int $scout_id Scout ID.
	 * @param int|null $validated 1 for validated, 0 for not validated, null for unreviewed.
	 */
	public function update_scout_asn_validation( int $scout_id, ?int $validated ): bool {
		if ( $scout_id <= 0 ) {
			return false;
		}
		$now = current_time( 'mysql' );

		$update_data = array(
			'asn_validated' => $validated !== null ? (int) $validated : null,
			'updated_at'    => $now,
		);

		$format = array(
			$validated !== null ? '%d' : null,
			'%s',
		);

		$result = $this->wpdb->update(
			"{$this->wpdb->prefix}ems_expedition_signups",
			$update_data,
			array( 'scout_id' => $scout_id ),
			$format,
			array( '%d' )
		);

		return $result !== false;
	}
}
