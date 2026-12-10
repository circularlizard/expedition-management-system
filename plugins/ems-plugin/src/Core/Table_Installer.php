<?php
namespace EMS\Core;

class Table_Installer {
	public const EMS_DB_VERSION = '1.0.56';

	public function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql = $this->generate_sql( $wpdb->prefix, $wpdb->get_charset_collate() );

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		$this->run_migrations( $wpdb );

		if ( function_exists( 'update_option' ) ) {
			update_option( 'ems_db_schema_version', self::EMS_DB_VERSION );
		}

		if ( function_exists( 'get_option' ) && function_exists( 'update_option' ) ) {
			if ( get_option( \EMS\Modules\Volunteers\Volunteer_Constants::OPTION_NON_EVENT_ROLES, null ) === null ) {
				update_option(
					\EMS\Modules\Volunteers\Volunteer_Constants::OPTION_NON_EVENT_ROLES,
					\EMS\Modules\Volunteers\Volunteer_Constants::default_non_event_roles()
				);
			}
			$admin_email = get_option( \EMS\Modules\Volunteers\Volunteer_Constants::OPTION_ADMIN_EMAIL, '' );
			if ( ! is_string( $admin_email ) || trim( $admin_email ) === '' ) {
				update_option(
					\EMS\Modules\Volunteers\Volunteer_Constants::OPTION_ADMIN_EMAIL,
					\EMS\Modules\Volunteers\Volunteer_Constants::DEFAULT_ADMIN_EMAIL
				);
			}
		}
	}

	/**
	 * Idempotent column/index migrations for tables that already existed before
	 * a schema change. dbDelta is unreliable at ALTERing existing tables, so we
	 * apply additive changes explicitly here.
	 */
	private function run_migrations( object $wpdb ): void {
		$table = $wpdb->prefix . 'ems_team_members';

		if ( ! $this->column_exists( $wpdb, $table, 'scout_id' ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN scout_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER team_post_id" );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD KEY idx_scout_id (scout_id)" );
		}

		if ( ! $this->column_exists( $wpdb, $table, 'expedition_signup_id' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN expedition_signup_id BIGINT UNSIGNED NULL AFTER user_id" );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD KEY idx_expedition_signup (expedition_signup_id)" );
		}

		if ( ! $this->column_exists( $wpdb, $table, 'cohort_id' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN cohort_id BIGINT UNSIGNED NULL AFTER expedition_signup_id" );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD KEY idx_cohort (cohort_id)" );
		}

		if ( ! $this->column_exists( $wpdb, $table, 'availability_override' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN availability_override VARCHAR(32) NULL AFTER cohort_id" );
		}

		if ( ! $this->column_exists( $wpdb, $table, 'notification_status' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN notification_status VARCHAR(20) NOT NULL DEFAULT 'draft' AFTER availability_override" );
		}

		if ( ! $this->column_exists( $wpdb, $table, 'notified_at' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN notified_at DATETIME NULL AFTER notification_status" );
		}

		if ( ! $this->column_exists( $wpdb, $table, 'notified_by' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN notified_by BIGINT UNSIGNED NULL AFTER notified_at" );
		}

		if ( ! $this->column_exists( $wpdb, $table, 'offer_status' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN offer_status VARCHAR(20) NOT NULL DEFAULT 'pending' AFTER notified_by" );
		}

		if ( ! $this->column_exists( $wpdb, $table, 'offer_query_message' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN offer_query_message TEXT NULL AFTER offer_status" );
		}

		if ( ! $this->column_exists( $wpdb, $table, 'offer_responded_at' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN offer_responded_at DATETIME NULL AFTER offer_query_message" );
		}

		if ( ! $this->column_exists( $wpdb, $table, 'offer_responded_by' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN offer_responded_by BIGINT UNSIGNED NULL AFTER offer_responded_at" );
		}

		if ( ! $this->column_exists( $wpdb, $table, 'responded_via' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN responded_via VARCHAR(32) NULL AFTER offer_responded_by" );
		}

		if ( ! $this->column_exists( $wpdb, $table, 'responded_actor_role' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN responded_actor_role VARCHAR(32) NULL AFTER responded_via" );
		}

		$cohort_members_table = $wpdb->prefix . 'ems_cohort_members';
		if ( ! $this->column_exists( $wpdb, $cohort_members_table, 'practice_team_post_id_override' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$cohort_members_table} ADD COLUMN practice_team_post_id_override BIGINT UNSIGNED NULL AFTER member_status" );
		}
		if ( ! $this->column_exists( $wpdb, $cohort_members_table, 'qualifier_team_post_id_override' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$cohort_members_table} ADD COLUMN qualifier_team_post_id_override BIGINT UNSIGNED NULL AFTER practice_team_post_id_override" );
		}

		$explorers_table = $wpdb->prefix . 'ems_osm_explorers';
		if ( ! $this->column_exists( $wpdb, $explorers_table, 'first_aid_level' ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$explorers_table} ADD COLUMN first_aid_level VARCHAR(30) NOT NULL DEFAULT 'none' AFTER patrol" );
		}

		if ( ! $this->column_exists( $wpdb, $explorers_table, 'last_local_update_at' ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$explorers_table} ADD COLUMN last_local_update_at DATETIME DEFAULT NULL AFTER first_aid_level" );
		}

		if ( ! $this->column_exists( $wpdb, $explorers_table, 'last_ems_push_at' ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$explorers_table} ADD COLUMN last_ems_push_at DATETIME DEFAULT NULL AFTER last_local_update_at" );
		}

		if ( ! $this->column_exists( $wpdb, $explorers_table, 'dofe_number' ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$explorers_table} ADD COLUMN dofe_number VARCHAR(50) DEFAULT NULL AFTER first_aid_level" );
		}

		if ( ! $this->column_exists( $wpdb, $explorers_table, 'additional_support_needs' ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$explorers_table} ADD COLUMN additional_support_needs TEXT DEFAULT NULL AFTER dofe_number" );
		}

		if ( ! $this->column_exists( $wpdb, $explorers_table, 'gender' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$explorers_table} ADD COLUMN gender VARCHAR(20) DEFAULT NULL AFTER patrol" );
		}

		$signups_table = $wpdb->prefix . 'ems_expedition_signups';
		if ( ! $this->column_exists( $wpdb, $signups_table, 'gender' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$signups_table} ADD COLUMN gender VARCHAR(20) DEFAULT NULL AFTER dob" );
		}

		$participant_table = $wpdb->prefix . 'ems_participant_signups';
		if ( ! $this->column_exists( $wpdb, $participant_table, 'leader_email' ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$participant_table} ADD COLUMN leader_email VARCHAR(100) DEFAULT NULL AFTER parent_email" );
		}
		if ( ! $this->column_exists( $wpdb, $participant_table, 'kanban_stage' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$participant_table} ADD COLUMN kanban_stage VARCHAR(24) NOT NULL DEFAULT 'new' AFTER signup_status" );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$participant_table} ADD KEY idx_kanban_stage (kanban_stage)" );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "UPDATE {$participant_table} SET kanban_stage = 'new' WHERE kanban_stage = 'to_process'" );
		if ( ! $this->column_exists( $wpdb, $participant_table, 'processing_notes' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$participant_table} ADD COLUMN processing_notes TEXT NULL AFTER kanban_stage" );
		}

		$expedition_signups_table = $wpdb->prefix . 'ems_expedition_signups';
		if ( ! $this->column_exists( $wpdb, $expedition_signups_table, 'kanban_stage' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$expedition_signups_table} ADD COLUMN kanban_stage VARCHAR(24) NOT NULL DEFAULT 'new' AFTER signup_status" );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$expedition_signups_table} ADD KEY idx_kanban_stage (kanban_stage)" );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "UPDATE {$expedition_signups_table} SET kanban_stage = 'new' WHERE kanban_stage = 'to_process'" );
		if ( ! $this->column_exists( $wpdb, $expedition_signups_table, 'processing_notes' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$expedition_signups_table} ADD COLUMN processing_notes TEXT NULL AFTER kanban_stage" );
		}
		if ( ! $this->column_exists( $wpdb, $expedition_signups_table, 'participant_place_allocated' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$expedition_signups_table} ADD COLUMN participant_place_allocated TINYINT(1) NOT NULL DEFAULT 0 AFTER processing_notes" );
		}
		if ( ! $this->column_exists( $wpdb, $expedition_signups_table, 'participant_signup_id' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$expedition_signups_table} ADD COLUMN participant_signup_id BIGINT UNSIGNED NULL AFTER participant_place_allocated" );
		}

		$notif_table = $wpdb->prefix . 'ems_notification_logs';
		if ( $this->column_exists( $wpdb, $notif_table, 'id' ) ) {
			if ( ! $this->column_exists( $wpdb, $notif_table, 'batch_id' ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( "ALTER TABLE {$notif_table} ADD COLUMN batch_id VARCHAR(36) NULL AFTER trigger_type" );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( "ALTER TABLE {$notif_table} ADD KEY idx_batch_id (batch_id)" );
			}
			if ( ! $this->column_exists( $wpdb, $notif_table, 'dispatch_mode' ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( "ALTER TABLE {$notif_table} ADD COLUMN dispatch_mode VARCHAR(24) NOT NULL DEFAULT 'immediate' AFTER batch_id" );
			}
			if ( ! $this->column_exists( $wpdb, $notif_table, 'recipient_to' ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( "ALTER TABLE {$notif_table} ADD COLUMN recipient_to VARCHAR(255) NOT NULL DEFAULT '' AFTER dispatch_mode" );
			}
			if ( ! $this->column_exists( $wpdb, $notif_table, 'recipient_cc' ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( "ALTER TABLE {$notif_table} ADD COLUMN recipient_cc TEXT NULL AFTER recipient_to" );
			}
			if ( ! $this->column_exists( $wpdb, $notif_table, 'recipient_bcc' ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( "ALTER TABLE {$notif_table} ADD COLUMN recipient_bcc TEXT NULL AFTER recipient_cc" );
			}
			if ( ! $this->column_exists( $wpdb, $notif_table, 'target_signup_id' ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( "ALTER TABLE {$notif_table} ADD COLUMN target_signup_id BIGINT UNSIGNED NULL AFTER target_scout_id" );
			}
			if ( ! $this->column_exists( $wpdb, $notif_table, 'target_signup_type' ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( "ALTER TABLE {$notif_table} ADD COLUMN target_signup_type VARCHAR(16) NULL AFTER target_signup_id" );
			}
			if ( ! $this->column_exists( $wpdb, $notif_table, 'metadata' ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( "ALTER TABLE {$notif_table} ADD COLUMN metadata LONGTEXT NULL AFTER error_message" );
			}
		}

		$templates_table = $wpdb->prefix . 'ems_email_templates';
		if ( $this->column_exists( $wpdb, $templates_table, 'id' ) ) {
			if ( ! $this->column_exists( $wpdb, $templates_table, 'addressing_policy' ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( "ALTER TABLE {$templates_table} ADD COLUMN addressing_policy LONGTEXT NULL AFTER body" );
			}
		}
		if ( ! $this->column_exists( $wpdb, $expedition_signups_table, 'dob' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$expedition_signups_table} ADD COLUMN dob DATE DEFAULT NULL AFTER dofe_level" );
		}
		if ( ! $this->column_exists( $wpdb, $expedition_signups_table, 'dofe_registered' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$expedition_signups_table} ADD COLUMN dofe_registered VARCHAR(50) NOT NULL DEFAULT 'n' AFTER dob" );
		}
		if ( ! $this->column_exists( $wpdb, $expedition_signups_table, 'dofe_number' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$expedition_signups_table} ADD COLUMN dofe_number VARCHAR(50) DEFAULT NULL AFTER dofe_registered" );
		}
		if ( ! $this->column_exists( $wpdb, $expedition_signups_table, 'asn_validated' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$expedition_signups_table} ADD COLUMN asn_validated TINYINT(1) DEFAULT NULL AFTER additional_support_needs" );
		}

		$avail_table = $wpdb->prefix . 'ems_volunteer_availability';
		if ( ! $this->column_exists( $wpdb, $avail_table, 'volunteer_id' ) ) {
			// Add column
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$avail_table} ADD COLUMN volunteer_id BIGINT UNSIGNED NOT NULL AFTER id" );
			// Add key
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$avail_table} ADD KEY idx_volunteer_expedition (volunteer_id, expedition_post_id)" );
			// Allow user_id to be NULL as it is deprecated for guests
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$avail_table} MODIFY COLUMN user_id BIGINT UNSIGNED DEFAULT NULL" );
		}

		if ( ! $this->column_exists( $wpdb, $avail_table, 'updated_at' ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$avail_table} ADD COLUMN updated_at DATETIME DEFAULT NULL AFTER confirmed_by" );
		}

		if ( ! $this->column_exists( $wpdb, $avail_table, 'signup_type' ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$avail_table} ADD COLUMN signup_type VARCHAR(20) NOT NULL DEFAULT 'part' AFTER updated_at" );
		}

		if ( ! $this->column_exists( $wpdb, $avail_table, 'availability_status' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$avail_table} ADD COLUMN availability_status VARCHAR(24) NOT NULL DEFAULT 'yes' AFTER signup_type" );
		}

		if ( ! $this->column_exists( $wpdb, $avail_table, 'attendance_scope' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$avail_table} ADD COLUMN attendance_scope VARCHAR(16) NOT NULL DEFAULT 'full' AFTER availability_status" );
		}

		if ( ! $this->column_exists( $wpdb, $avail_table, 'partial_notes' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$avail_table} ADD COLUMN partial_notes TEXT DEFAULT NULL AFTER attendance_scope" );
		}

		if ( ! $this->column_exists( $wpdb, $avail_table, 'partial_details_json' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$avail_table} ADD COLUMN partial_details_json TEXT DEFAULT NULL AFTER partial_notes" );
		}

		$vol_table = $wpdb->prefix . 'ems_volunteers';
		if ( ! $this->column_exists( $wpdb, $vol_table, 'constraints' ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$vol_table} ADD COLUMN constraints TEXT DEFAULT NULL AFTER preferred_roles" );
		}

		if ( ! $this->column_exists( $wpdb, $vol_table, 'holds_adult_role' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$vol_table} ADD COLUMN holds_adult_role TINYINT(1) DEFAULT NULL AFTER constraints" );
		}

		if ( ! $this->column_exists( $wpdb, $vol_table, 'scouts_membership_number' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$vol_table} ADD COLUMN scouts_membership_number VARCHAR(64) DEFAULT NULL AFTER holds_adult_role" );
		}

		if ( ! $this->column_exists( $wpdb, $vol_table, 'holds_scouts_pvg' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$vol_table} ADD COLUMN holds_scouts_pvg VARCHAR(24) DEFAULT NULL AFTER scouts_membership_number" );
		}

		if ( ! $this->column_exists( $wpdb, $vol_table, 'permits_qualifications_json' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$vol_table} ADD COLUMN permits_qualifications_json TEXT DEFAULT NULL AFTER holds_scouts_pvg" );
		}

		if ( ! $this->column_exists( $wpdb, $vol_table, 'non_event_roles_json' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$vol_table} ADD COLUMN non_event_roles_json TEXT DEFAULT NULL AFTER permits_qualifications_json" );
		}

		if ( ! $this->column_exists( $wpdb, $vol_table, 'max_practice_events' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$vol_table} ADD COLUMN max_practice_events INT UNSIGNED DEFAULT NULL AFTER non_event_roles_json" );
		}

		if ( ! $this->column_exists( $wpdb, $vol_table, 'max_qualifier_events' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$vol_table} ADD COLUMN max_qualifier_events INT UNSIGNED DEFAULT NULL AFTER max_practice_events" );
		}

		if ( ! $this->column_exists( $wpdb, $vol_table, 'max_total_events' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$vol_table} ADD COLUMN max_total_events INT UNSIGNED DEFAULT NULL AFTER max_qualifier_events" );
		}

		$explorers_table = $wpdb->prefix . 'ems_osm_explorers';
		if ( ! $this->column_exists( $wpdb, $explorers_table, 'email1' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$explorers_table} ADD COLUMN email1 VARCHAR(100) NOT NULL DEFAULT '' AFTER last_name" );
		}
		if ( ! $this->column_exists( $wpdb, $explorers_table, 'email2' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$explorers_table} ADD COLUMN email2 VARCHAR(100) NOT NULL DEFAULT '' AFTER email1" );
		}
		if ( ! $this->column_exists( $wpdb, $explorers_table, 'p1_email1' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$explorers_table} ADD COLUMN p1_email1 VARCHAR(100) NOT NULL DEFAULT '' AFTER email2" );
		}
		if ( ! $this->column_exists( $wpdb, $explorers_table, 'p1_email2' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$explorers_table} ADD COLUMN p1_email2 VARCHAR(100) NOT NULL DEFAULT '' AFTER p1_email1" );
		}
		if ( ! $this->column_exists( $wpdb, $explorers_table, 'p2_email1' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$explorers_table} ADD COLUMN p2_email1 VARCHAR(100) NOT NULL DEFAULT '' AFTER p1_email2" );
		}
		if ( ! $this->column_exists( $wpdb, $explorers_table, 'p2_email2' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$explorers_table} ADD COLUMN p2_email2 VARCHAR(100) NOT NULL DEFAULT '' AFTER p2_email1" );
		}

		// Backfill existing emails if columns were just added
		if ( $this->column_exists( $wpdb, $explorers_table, 'email1' ) && $this->column_exists( $wpdb, $explorers_table, 'email' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "UPDATE {$explorers_table} SET email1 = email WHERE email1 = '' AND email != ''" );
		}
		if ( $this->column_exists( $wpdb, $explorers_table, 'p1_email1' ) && $this->column_exists( $wpdb, $explorers_table, 'parent_email' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "UPDATE {$explorers_table} SET p1_email1 = parent_email WHERE p1_email1 = '' AND parent_email != ''" );
		}

		// Migrate legacy statuses to 'submitted'
		$wpdb->query( "UPDATE {$wpdb->prefix}ems_participant_signups SET signup_status = 'submitted' WHERE signup_status IN ('received', 'allocated')" );
		$wpdb->query( "UPDATE {$wpdb->prefix}ems_expedition_signups SET signup_status = 'submitted' WHERE signup_status = 'pending'" );

		$units_table = $wpdb->prefix . 'ems_units';
		if ( ! $this->column_exists( $wpdb, $units_table, 'created_at' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$units_table} ADD COLUMN created_at DATETIME NOT NULL AFTER leader_email" );
		}
		if ( ! $this->column_exists( $wpdb, $units_table, 'secondary_leader_emails' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$units_table} ADD COLUMN secondary_leader_emails TEXT DEFAULT NULL AFTER leader_email" );
		}

		$this->migrate_season_deprecation( $wpdb );
		$this->migrate_units_table( $wpdb );
	}

	private function column_exists( object $wpdb, string $table, string $column ): bool {
		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s',
				$table,
				$column
			)
		);

		return ! empty( $found ) && strtolower( (string) $found ) === strtolower( $column );
	}

	private function migrate_season_deprecation( object $wpdb ): void {
		if ( get_option( 'ems_season_migration_done' ) ) {
			return;
		}

		// Detach all expedition posts from any season parent.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			"UPDATE {$wpdb->posts} SET post_parent = 0 WHERE post_type = 'expedition'"
		);

		// Collect all season post IDs before deleting.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$season_ids = $wpdb->get_col(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'season'"
		);

		if ( ! empty( $season_ids ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $season_ids ), '%d' ) );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->postmeta} WHERE post_id IN ({$placeholders})",
					...$season_ids
				)
			);
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->posts} WHERE ID IN ({$placeholders})",
					...$season_ids
				)
			);
		}

		if ( ! get_option( 'ems_unallocated_migration_done' ) ) {
			$expedition_ids = $wpdb->get_col(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'expedition' AND post_status = 'publish'"
			);
			foreach ( $expedition_ids as $event_id ) {
				$event_id        = (int) $event_id;
				$has_unallocated = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT p.ID FROM {$wpdb->posts} p
                     INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                     WHERE p.post_type = 'team' AND p.post_parent = %d
                     AND pm.meta_key = 'ems_team_code' AND pm.meta_value = 'UNALLOCATED'
                     LIMIT 1",
						$event_id
					)
				);

				if ( ! $has_unallocated ) {
					$post_id = wp_insert_post(
						array(
							'post_type'   => 'team',
							'post_title'  => 'Unallocated',
							'post_status' => 'publish',
							'post_parent' => $event_id,
						),
						true
					);

					if ( ! is_wp_error( $post_id ) ) {
						update_post_meta( $post_id, 'ems_team_code', 'UNALLOCATED' );
						update_post_meta( $post_id, 'ems_team_number', 0 );
					}
				}
			}
			update_option( 'ems_unallocated_migration_done', 1 );
		}

		update_option( 'ems_season_migration_done', 1 );
	}

	private function migrate_units_table( object $wpdb ): void {
		$units_table = $wpdb->prefix . 'ems_units';

		if ( ! $this->column_exists( $wpdb, $units_table, 'patrol_id' ) ) {
			// Already migrated
			return;
		}

		// 1. Fetch old rows
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$old_rows = $wpdb->get_results( "SELECT * FROM {$units_table}", ARRAY_A );

		// 2. Extract master units (legacy patrol mappings are ignored as ems_unit_patrols is deprecated)
		$master_units = array();
		$next_generated_unit_id = 900000;

		if ( ! empty( $old_rows ) && is_array( $old_rows ) ) {
			foreach ( $old_rows as $row ) {
				$patrol_id = isset( $row['patrol_id'] ) ? (int) $row['patrol_id'] : 0;
				$unit_id = ! empty( $row['unit_id'] ) ? (int) $row['unit_id'] : null;

				// Determine if this row contains unit information
				$has_unit_info = ! empty( $row['unit_id'] ) || ! empty( $row['short_code'] ) || ! empty( $row['leader_email'] );

				if ( $patrol_id < 0 ) {
					// Custom manual unit
					if ( ! $unit_id ) {
						$unit_id = $next_generated_unit_id++;
					}
					$master_key = (string) $unit_id;
					$master_units[ $master_key ] = array(
						'unit_id'      => $unit_id,
						'district'     => '',
						'name'         => $row['name'] ?? '',
						'short_code'   => $row['short_code'] ?: ( $row['name'] ?? '' ),
						'leader_email' => $row['leader_email'] ?? '',
						'created_at'   => $row['synced_at'] ?? current_time( 'mysql' ),
						'updated_at'   => $row['updated_at'] ?? null,
					);
				} elseif ( $has_unit_info ) {
					// Synced patrol with unit info
					if ( ! $unit_id ) {
						$unit_id = $next_generated_unit_id++;
					}
					$master_key = (string) $unit_id;
					if ( ! isset( $master_units[ $master_key ] ) ) {
						$master_units[ $master_key ] = array(
							'unit_id'      => $unit_id,
							'district'     => '',
							'name'         => $row['name'] ?? '',
							'short_code'   => $row['short_code'] ?: ( $row['name'] ?? '' ),
							'leader_email' => $row['leader_email'] ?? '',
							'created_at'   => current_time( 'mysql' ),
							'updated_at'   => $row['updated_at'] ?? null,
						);
					}
				}
			}
		}

		// 3. Truncate units table
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "TRUNCATE TABLE {$units_table}" );

		// 4. Temporarily add the district column and make columns nullable/clean so schema alterations can be run safely
		if ( ! $this->column_exists( $wpdb, $units_table, 'district' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$units_table} ADD COLUMN district VARCHAR(100) NOT NULL DEFAULT '' AFTER unit_id" );
		}

		// 5. Insert migrated master units
		foreach ( $master_units as $unit ) {
			$wpdb->insert(
				$units_table,
				$unit,
				array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
			);
		}

		// 6. Drop obsolete columns from ems_units
		// Drop unique key index first if it exists to allow column drops
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$index_exists = $wpdb->get_row( $wpdb->prepare( "SHOW INDEX FROM {$units_table} WHERE Key_name = %s", 'idx_patrol_section' ) );
		if ( ! empty( $index_exists ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$units_table} DROP INDEX idx_patrol_section" );
		}

		$cols_to_drop = array( 'patrol_id', 'section_id', 'active', 'synced_at', 'leader_first_name', 'leader_last_name' );
		foreach ( $cols_to_drop as $col ) {
			if ( $this->column_exists( $wpdb, $units_table, $col ) ) {
				try {
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$wpdb->query( "ALTER TABLE {$units_table} DROP COLUMN {$col}" );
				} catch ( \Exception $e ) {
					error_log( "[EMS Migration] Failed to drop column {$col}: " . $e->getMessage() );
				}
			}
		}

		// Drop legacy table ems_unit_leaders if it exists
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}ems_unit_leaders" );
	}

	public function generate_sql( string $prefix = '', string $charset = '' ): array {
		$sql = array();

		$sql[] = "CREATE TABLE IF NOT EXISTS {$prefix}ems_team_members (
            id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            team_post_id          BIGINT UNSIGNED NOT NULL,
            scout_id              BIGINT UNSIGNED NOT NULL DEFAULT 0,
            user_id               BIGINT UNSIGNED NOT NULL DEFAULT 0,
            expedition_signup_id  BIGINT UNSIGNED          NULL,
            cohort_id             BIGINT UNSIGNED          NULL,
            availability_override VARCHAR(32)              NULL,
            notification_status   VARCHAR(20)     NOT NULL DEFAULT 'draft',
            notified_at           DATETIME                 NULL,
            notified_by           BIGINT UNSIGNED          NULL,
            offer_status          VARCHAR(20)     NOT NULL DEFAULT 'pending',
            offer_query_message   TEXT                     NULL,
            offer_responded_at    DATETIME                 NULL,
            offer_responded_by    BIGINT UNSIGNED          NULL,
            responded_via         VARCHAR(32)              NULL,
            responded_actor_role  VARCHAR(32)              NULL,
            added_by              BIGINT UNSIGNED NOT NULL,
            added_at              DATETIME        NOT NULL,
            PRIMARY KEY  (id),
            KEY idx_team_post_id (team_post_id),
            KEY idx_scout_id (scout_id),
            KEY idx_user_id (user_id),
            KEY idx_expedition_signup (expedition_signup_id),
            KEY idx_cohort (cohort_id)
        ) {$charset};";

		$sql[] = "CREATE TABLE IF NOT EXISTS {$prefix}ems_volunteers (
            id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            osm_user_id     BIGINT UNSIGNED          DEFAULT NULL,
            user_id         BIGINT UNSIGNED          DEFAULT NULL,
            first_name      VARCHAR(255)    NOT NULL DEFAULT '',
            last_name       VARCHAR(255)    NOT NULL DEFAULT '',
            email           VARCHAR(255)    NOT NULL DEFAULT '',
            phone           VARCHAR(50)              DEFAULT NULL,
            dbs_number      VARCHAR(100)             DEFAULT NULL,
            qualifications  LONGTEXT                 DEFAULT NULL,
            preferred_roles             LONGTEXT                 DEFAULT NULL,
            constraints                 TEXT                     DEFAULT NULL,
            holds_adult_role            TINYINT(1)               DEFAULT NULL,
            scouts_membership_number    VARCHAR(64)              DEFAULT NULL,
            holds_scouts_pvg            VARCHAR(24)              DEFAULT NULL,
            permits_qualifications_json TEXT                     DEFAULT NULL,
            non_event_roles_json        TEXT                     DEFAULT NULL,
            max_practice_events         INT UNSIGNED             DEFAULT NULL,
            max_qualifier_events        INT UNSIGNED             DEFAULT NULL,
            max_total_events            INT UNSIGNED             DEFAULT NULL,
            created_at                  DATETIME        NOT NULL,
            updated_at      DATETIME        NOT NULL,
            PRIMARY KEY (id),
            KEY idx_email (email),
            KEY idx_osm_user_id (osm_user_id),
            KEY idx_user_id (user_id)
        ) {$charset};";

		$sql[] = "CREATE TABLE IF NOT EXISTS {$prefix}ems_volunteer_availability (
            id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            volunteer_id        BIGINT UNSIGNED NOT NULL,
            user_id             BIGINT UNSIGNED          DEFAULT NULL,
            expedition_post_id  BIGINT UNSIGNED NOT NULL,
            date                DATE            NOT NULL,
            overnight           TINYINT(1)      NOT NULL DEFAULT 0,
            confirmed           TINYINT(1)      NOT NULL DEFAULT 0,
            confirmed_by        BIGINT UNSIGNED          DEFAULT NULL,
            updated_at          DATETIME                 DEFAULT NULL,
            signup_type         VARCHAR(20)     NOT NULL DEFAULT 'part',
            availability_status VARCHAR(24)     NOT NULL DEFAULT 'yes',
            attendance_scope    VARCHAR(16)     NOT NULL DEFAULT 'full',
            partial_notes       TEXT                     DEFAULT NULL,
            partial_details_json TEXT                    DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_volunteer_expedition (volunteer_id, expedition_post_id),
            KEY idx_user_expedition (user_id, expedition_post_id),
            KEY idx_date (date)
        ) {$charset};";

		$sql[] = "CREATE TABLE IF NOT EXISTS {$prefix}ems_route_submissions (
            id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            team_post_id    BIGINT UNSIGNED NOT NULL,
            version         INT             NOT NULL DEFAULT 1,
            file_type       VARCHAR(20)     NOT NULL,
            wp_media_id     BIGINT UNSIGNED NOT NULL,
            submitted_by    BIGINT UNSIGNED NOT NULL,
            submitted_at    DATETIME        NOT NULL,
            feedback        TEXT                     DEFAULT NULL,
            status          VARCHAR(30)     NOT NULL DEFAULT 'pending',
            PRIMARY KEY (id),
            KEY idx_team_post_id (team_post_id)
        ) {$charset};";

		$sql[] = "CREATE TABLE IF NOT EXISTS {$prefix}ems_osm_explorers (
            id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            scout_id             BIGINT UNSIGNED NOT NULL,
            wp_user_id           BIGINT UNSIGNED          DEFAULT NULL,
            section_id           BIGINT UNSIGNED NOT NULL,
            first_name           VARCHAR(100)    NOT NULL DEFAULT '',
            last_name            VARCHAR(100)    NOT NULL DEFAULT '',
            email                VARCHAR(100)    NOT NULL DEFAULT '',
            parent_email         VARCHAR(100)    NOT NULL DEFAULT '',
            email1               VARCHAR(100)    NOT NULL DEFAULT '',
            email2               VARCHAR(100)    NOT NULL DEFAULT '',
            p1_email1            VARCHAR(100)    NOT NULL DEFAULT '',
            p1_email2            VARCHAR(100)    NOT NULL DEFAULT '',
            p2_email1            VARCHAR(100)    NOT NULL DEFAULT '',
            p2_email2            VARCHAR(100)    NOT NULL DEFAULT '',
            patrol               VARCHAR(100)    NOT NULL DEFAULT '',
            gender               VARCHAR(20)              DEFAULT NULL,
            first_aid_level      VARCHAR(30)     NOT NULL DEFAULT 'none',
            dofe_number          VARCHAR(50)              DEFAULT NULL,
            additional_support_needs TEXT                 DEFAULT NULL,
            last_local_update_at DATETIME                 DEFAULT NULL,
            last_ems_push_at     DATETIME                 DEFAULT NULL,
            synced_at            DATETIME        NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_scout_id (scout_id),
            KEY idx_section_id (section_id),
            KEY idx_wp_user_id (wp_user_id)
        ) {$charset};";

		$sql[] = "CREATE TABLE IF NOT EXISTS {$prefix}ems_audit_logs (
            id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id                BIGINT UNSIGNED NOT NULL,
            action                 VARCHAR(100)    NOT NULL,
            target_scout_id        BIGINT UNSIGNED DEFAULT NULL,
            ip_address             VARCHAR(45)     NOT NULL,
            user_agent             VARCHAR(255)    NOT NULL,
            timestamp              DATETIME        NOT NULL,
            PRIMARY KEY (id),
            KEY idx_user_id (user_id),
            KEY idx_target_scout_id (target_scout_id)
        ) {$charset};";

		$sql[] = "CREATE TABLE IF NOT EXISTS {$prefix}ems_osm_events (
            id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id     BIGINT UNSIGNED NOT NULL,
            section_id   BIGINT UNSIGNED NOT NULL,
            name         VARCHAR(255)    NOT NULL DEFAULT '',
            start_date   DATETIME                 DEFAULT NULL,
            end_date     DATETIME                 DEFAULT NULL,
            location     VARCHAR(255)    NOT NULL DEFAULT '',
            yes_members  INT             NOT NULL DEFAULT 0,
            yes_leaders  INT             NOT NULL DEFAULT 0,
            no           INT             NOT NULL DEFAULT 0,
            synced_at    DATETIME        NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_event_section (event_id, section_id),
            KEY idx_section_id (section_id)
        ) {$charset};";

		$sql[] = "CREATE TABLE IF NOT EXISTS {$prefix}ems_osm_event_attendance (
            id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id   BIGINT UNSIGNED NOT NULL,
            scout_id   BIGINT UNSIGNED NOT NULL,
            status     VARCHAR(50)     NOT NULL DEFAULT '',
            synced_at  DATETIME        NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_event_scout (event_id, scout_id),
            KEY idx_event_id (event_id),
            KEY idx_scout_id (scout_id)
        ) {$charset};";

		$sql[] = "CREATE TABLE IF NOT EXISTS {$prefix}ems_units (
            id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            unit_id           BIGINT UNSIGNED          DEFAULT NULL,
            district          VARCHAR(100)    NOT NULL DEFAULT '',
            name              VARCHAR(100)    NOT NULL DEFAULT '',
            short_code        VARCHAR(100)             DEFAULT NULL,
            leader_email            VARCHAR(100)    NOT NULL DEFAULT '',
            secondary_leader_emails TEXT                     DEFAULT NULL,
            created_at              DATETIME        NOT NULL,
            updated_at        DATETIME                 DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_unit_id (unit_id),
            UNIQUE KEY idx_short_code (short_code)
        ) {$charset};";


		$sql[] = "CREATE TABLE IF NOT EXISTS {$prefix}ems_participant_signups (
            id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            scout_id               BIGINT UNSIGNED NOT NULL,
            parent_user_id         BIGINT UNSIGNED NOT NULL,
            unit_id                BIGINT UNSIGNED          DEFAULT NULL,
            unit_name              VARCHAR(100)             DEFAULT NULL,
            explorer_first_name    VARCHAR(100)    NOT NULL DEFAULT '',
            explorer_last_name     VARCHAR(100)    NOT NULL DEFAULT '',
            explorer_email         VARCHAR(100)    NOT NULL DEFAULT '',
            parent_email           VARCHAR(100)             DEFAULT NULL,
            leader_email           VARCHAR(100)             DEFAULT NULL,
            dofe_level             VARCHAR(20)     NOT NULL,
            dob                    DATE                     DEFAULT NULL,
            dofe_registered        VARCHAR(30)     NOT NULL DEFAULT 'n',
            dofe_number            VARCHAR(20)              DEFAULT NULL,
            dofe_org               VARCHAR(100)             DEFAULT NULL,
            bronze_completion      TEXT                     DEFAULT NULL,
            silver_completion      TEXT                     DEFAULT NULL,
            signup_status          VARCHAR(30)     NOT NULL DEFAULT 'submitted',
            kanban_stage           VARCHAR(24)     NOT NULL DEFAULT 'new',
            processing_notes       TEXT                     DEFAULT NULL,
            payment_status         VARCHAR(30)     NOT NULL DEFAULT 'pending',
            processed_by           BIGINT UNSIGNED          DEFAULT NULL,
            processed_at           DATETIME                 DEFAULT NULL,
            form_submission_id     BIGINT UNSIGNED NOT NULL,
            created_at             DATETIME        NOT NULL,
            updated_at             DATETIME        NOT NULL,
            PRIMARY KEY (id),
            KEY idx_scout_id (scout_id),
            KEY idx_parent_user_id (parent_user_id),
            KEY idx_unit_id (unit_id),
            KEY idx_kanban_stage (kanban_stage)
        ) {$charset};";

		$sql[] = "CREATE TABLE IF NOT EXISTS {$prefix}ems_expedition_signups (
            id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            scout_id               BIGINT UNSIGNED NOT NULL,
            parent_user_id         BIGINT UNSIGNED NOT NULL,
            unit_id                BIGINT UNSIGNED          DEFAULT NULL,
            unit_name              VARCHAR(100)             DEFAULT NULL,
            explorer_first_name    VARCHAR(100)    NOT NULL DEFAULT '',
            explorer_last_name     VARCHAR(100)    NOT NULL DEFAULT '',
            explorer_email         VARCHAR(100)    NOT NULL DEFAULT '',
            parent_email           VARCHAR(100)             DEFAULT NULL,
            leader_email           VARCHAR(100)             DEFAULT NULL,
            dofe_level             VARCHAR(20)     NOT NULL,
            dob                    DATE                     DEFAULT NULL,
            gender                 VARCHAR(20)              DEFAULT NULL,
            dofe_registered        VARCHAR(50)     NOT NULL DEFAULT 'n',
            dofe_number            VARCHAR(50)              DEFAULT NULL,
            expedition_preferences TEXT                     DEFAULT NULL,
            additional_support_needs TEXT                   DEFAULT NULL,
            asn_validated          TINYINT(1)               DEFAULT NULL,
            first_aid_status       VARCHAR(30)     NOT NULL DEFAULT 'none',
            first_aid_expiry           DATE                     DEFAULT NULL,
            signup_status              VARCHAR(30)     NOT NULL DEFAULT 'submitted',
            kanban_stage               VARCHAR(24)     NOT NULL DEFAULT 'new',
            processing_notes           TEXT                     DEFAULT NULL,
            participant_place_allocated TINYINT(1)     NOT NULL DEFAULT 0,
            participant_signup_id      BIGINT UNSIGNED          DEFAULT NULL,
            form_submission_id         BIGINT UNSIGNED NOT NULL,
            created_at             DATETIME        NOT NULL,
            updated_at             DATETIME        NOT NULL,
            PRIMARY KEY (id),
            KEY idx_scout_id (scout_id),
            KEY idx_parent_user_id (parent_user_id),
            KEY idx_unit_id (unit_id),
            KEY idx_kanban_stage (kanban_stage)
        ) {$charset};";

		$sql[] = "CREATE TABLE IF NOT EXISTS {$prefix}dofe_route_cards (
            id                     BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            expedition_id          BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            team_id                BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            day_number             INT(11) NOT NULL DEFAULT 1,
            route_title            VARCHAR(255) NOT NULL DEFAULT '',
            header_data            LONGTEXT NULL,
            route_data             LONGTEXT NOT NULL,
            status                 VARCHAR(50) NOT NULL DEFAULT 'draft',
            approved_by            BIGINT(20) UNSIGNED NULL,
            approved_at            DATETIME NULL,
            pdf_file_path          VARCHAR(255) NULL,
            created_at             DATETIME NOT NULL,
            updated_at             DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY exp_team_day (expedition_id, team_id, day_number)
        ) {$charset};";

		$sql[] = "CREATE TABLE IF NOT EXISTS {$prefix}ems_cohorts (
            id                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name                    VARCHAR(120)    NOT NULL,
            dofe_level              VARCHAR(20)     NOT NULL,
            transport_mode          VARCHAR(20)     NOT NULL DEFAULT 'foot',
            practice_expedition_id  BIGINT UNSIGNED NULL,
            qualifier_expedition_id BIGINT UNSIGNED NULL,
            practice_team_post_id   BIGINT UNSIGNED NULL,
            qualifier_team_post_id  BIGINT UNSIGNED NULL,
            cohort_status           VARCHAR(32)     NOT NULL DEFAULT 'forming',
            notes                   TEXT            NULL,
            created_by              BIGINT UNSIGNED NOT NULL,
            created_at              DATETIME        NOT NULL,
            updated_at              DATETIME        NOT NULL,
            PRIMARY KEY  (id),
            KEY idx_level_mode (dofe_level, transport_mode),
            KEY idx_practice_exp (practice_expedition_id),
            KEY idx_qualifier_exp (qualifier_expedition_id)
        ) {$charset};";

		$sql[] = "CREATE TABLE IF NOT EXISTS {$prefix}ems_cohort_members (
            id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            cohort_id             BIGINT UNSIGNED NOT NULL,
            expedition_signup_id  BIGINT UNSIGNED NOT NULL,
            scout_id              BIGINT UNSIGNED NOT NULL DEFAULT 0,
            availability_override VARCHAR(32)     NULL,
            member_status         VARCHAR(32)     NOT NULL DEFAULT 'active',
            practice_team_post_id_override  BIGINT UNSIGNED NULL,
            qualifier_team_post_id_override BIGINT UNSIGNED NULL,
            notes                 TEXT            NULL,
            added_by              BIGINT UNSIGNED NOT NULL,
            created_at            DATETIME        NOT NULL,
            updated_at            DATETIME        NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uniq_cohort_signup (cohort_id, expedition_signup_id),
            KEY idx_cohort (cohort_id),
            KEY idx_signup (expedition_signup_id),
            KEY idx_scout (scout_id)
        ) {$charset};";

		$sql[] = "CREATE TABLE IF NOT EXISTS {$prefix}ems_notification_logs (
            id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            template_slug          VARCHAR(64)     NOT NULL,
            trigger_type           VARCHAR(24)     NOT NULL,
            batch_id               VARCHAR(36)              NULL,
            dispatch_mode          VARCHAR(24)     NOT NULL DEFAULT 'immediate',
            recipient_to           VARCHAR(255)    NOT NULL DEFAULT '',
            recipient_cc           TEXT                     NULL,
            recipient_bcc          TEXT                     NULL,
            recipient_email        VARCHAR(190)    NOT NULL,
            cc_emails              TEXT                     DEFAULT NULL,
            subject                VARCHAR(255)    NOT NULL,
            target_scout_id        BIGINT UNSIGNED NOT NULL DEFAULT 0,
            target_signup_id       BIGINT UNSIGNED          DEFAULT NULL,
            target_signup_type     VARCHAR(16)              DEFAULT NULL,
            target_team_id         BIGINT UNSIGNED          DEFAULT NULL,
            target_expedition_id   BIGINT UNSIGNED          DEFAULT NULL,
            dedupe_key             VARCHAR(128)             DEFAULT NULL,
            status                 VARCHAR(20)     NOT NULL DEFAULT 'sent',
            error_message          TEXT                     DEFAULT NULL,
            metadata               LONGTEXT                 DEFAULT NULL,
            triggered_by           BIGINT UNSIGNED NOT NULL DEFAULT 0,
            sent_at                DATETIME        NOT NULL,
            PRIMARY KEY (id),
            KEY idx_sent_at (sent_at),
            KEY idx_dedupe_key (dedupe_key),
            KEY idx_batch_id (batch_id),
            KEY idx_target_scout (target_scout_id),
            KEY idx_template (template_slug)
        ) {$charset};";

		$sql[] = "CREATE TABLE IF NOT EXISTS {$prefix}ems_email_templates (
            id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            slug              VARCHAR(64)     NOT NULL,
            label             VARCHAR(120)    NOT NULL DEFAULT '',
            category          VARCHAR(64)     NOT NULL DEFAULT '',
            description       TEXT                     NULL,
            subject           TEXT            NOT NULL,
            reply_to          VARCHAR(255)    NOT NULL DEFAULT '',
            body              LONGTEXT        NOT NULL,
            addressing_policy LONGTEXT                 NULL,
            is_system         TINYINT(1)      NOT NULL DEFAULT 0,
            created_at        DATETIME        NOT NULL,
            updated_at        DATETIME        NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_slug (slug)
        ) {$charset};";

		$sql[] = "CREATE TABLE IF NOT EXISTS {$prefix}ems_teammate_preferences (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            source_signup_id BIGINT UNSIGNED NOT NULL,
            target_signup_id BIGINT UNSIGNED NULL,
            wishlist_hash CHAR(32) NOT NULL,
            raw_token VARCHAR(255) NOT NULL,
            unit_hint VARCHAR(120) NULL,
            preference_type VARCHAR(16) NOT NULL DEFAULT 'prefer',
            match_status VARCHAR(24) NOT NULL DEFAULT 'not_found',
            confidence_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
            candidate_ids_json TEXT NULL,
            flag_negation TINYINT(1) NOT NULL DEFAULT 0,
            reviewed_by BIGINT UNSIGNED NULL,
            reviewed_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_source_signup (source_signup_id),
            KEY idx_source_hash (source_signup_id, wishlist_hash),
            KEY idx_target_signup (target_signup_id),
            KEY idx_match_status (match_status)
        ) {$charset};";

		return $sql;
	}

	public function get_table_names(): array {
		global $wpdb;
		return array(
			'volunteers'             => $wpdb->prefix . 'ems_volunteers',
			'team_members'           => $wpdb->prefix . 'ems_team_members',
			'volunteer_availability' => $wpdb->prefix . 'ems_volunteer_availability',
			'route_submissions'      => $wpdb->prefix . 'ems_route_submissions',
			'dofe_route_cards'       => $wpdb->prefix . 'dofe_route_cards',
			'osm_explorers'          => $wpdb->prefix . 'ems_osm_explorers',
			'osm_events'             => $wpdb->prefix . 'ems_osm_events',
			'osm_event_attendance'   => $wpdb->prefix . 'ems_osm_event_attendance',
			'units'                  => $wpdb->prefix . 'ems_units',
			'participant_signups'    => $wpdb->prefix . 'ems_participant_signups',
			'expedition_signups'     => $wpdb->prefix . 'ems_expedition_signups',
			'audit_logs'             => $wpdb->prefix . 'ems_audit_logs',
			'cohorts'                => $wpdb->prefix . 'ems_cohorts',
			'cohort_members'         => $wpdb->prefix . 'ems_cohort_members',
			'notification_logs'      => $wpdb->prefix . 'ems_notification_logs',
			'email_templates'        => $wpdb->prefix . 'ems_email_templates',
			'teammate_preferences'   => $wpdb->prefix . 'ems_teammate_preferences',
		);
	}
}
