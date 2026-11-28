<?php
namespace EMS\Tests\Unit\Core;

use EMS\Core\Table_Installer;
use EMS\Tests\EMSTestCase;

class Table_InstallerTest extends EMSTestCase {
    public function test_generate_sql_contains_team_members_columns(): void {
        $installer = new Table_Installer();
        $sql = $installer->generate_sql( 'wp_', '' );

        $team_members_sql = null;
        foreach ( $sql as $statement ) {
            if ( strpos( $statement, 'ems_team_members' ) !== false ) {
                $team_members_sql = $statement;
                break;
            }
        }

        $this->assertNotNull( $team_members_sql );
        $this->assertStringContainsString( 'team_post_id', $team_members_sql );
        $this->assertStringContainsString( 'scout_id', $team_members_sql );
        $this->assertStringContainsString( 'KEY idx_scout_id', $team_members_sql );
        $this->assertStringContainsString( 'user_id', $team_members_sql );
        $this->assertStringContainsString( 'added_by', $team_members_sql );
        $this->assertStringContainsString( 'added_at', $team_members_sql );
        $this->assertStringContainsString( 'KEY idx_team_post_id', $team_members_sql );
        $this->assertStringContainsString( 'KEY idx_user_id', $team_members_sql );
        $this->assertStringContainsString( 'expedition_signup_id', $team_members_sql );
        $this->assertStringContainsString( 'cohort_id', $team_members_sql );
        $this->assertStringContainsString( 'availability_override', $team_members_sql );
        $this->assertStringContainsString( 'notification_status', $team_members_sql );
        $this->assertStringContainsString( 'notified_at', $team_members_sql );
        $this->assertStringContainsString( 'notified_by', $team_members_sql );
		$this->assertStringContainsString( 'KEY idx_expedition_signup', $team_members_sql );
		$this->assertStringContainsString( 'KEY idx_cohort', $team_members_sql );
		$this->assertStringContainsString( 'responded_via', $team_members_sql );
		$this->assertStringContainsString( 'responded_actor_role', $team_members_sql );
	}

	public function test_generate_sql_contains_all_tables(): void {
		$installer = new Table_Installer();
		$sql = $installer->generate_sql( 'wp_', '' );

		$this->assertCount( 17, $sql );

		$all_sql = implode( ' ', $sql );
		$this->assertStringContainsString( 'ems_volunteers', $all_sql );
		$this->assertStringContainsString( 'ems_team_members', $all_sql );
		$this->assertStringContainsString( 'ems_volunteer_availability', $all_sql );
		$this->assertStringContainsString( 'ems_route_submissions', $all_sql );
		$this->assertStringContainsString( 'ems_osm_explorers', $all_sql );
		$this->assertStringContainsString( 'ems_osm_events', $all_sql );
		$this->assertStringContainsString( 'ems_osm_event_attendance', $all_sql );
		$this->assertStringContainsString( 'ems_units', $all_sql );
		$this->assertStringNotContainsString( 'ems_unit_patrols', $all_sql );
		$this->assertStringContainsString( 'ems_participant_signups', $all_sql );
		$this->assertStringContainsString( 'ems_expedition_signups', $all_sql );
		$this->assertStringContainsString( 'ems_audit_logs', $all_sql );
		$this->assertStringContainsString( 'wp_dofe_route_cards', $all_sql );
		$this->assertStringContainsString( 'ems_teammate_preferences', $all_sql );
		$this->assertStringContainsString( 'ems_email_templates', $all_sql );
		$this->assertStringContainsString( 'addressing_policy', $all_sql );
		$this->assertStringContainsString( 'batch_id', $all_sql );

        // Verify ems_units has refactored columns
        $units_sql = null;
        foreach ( $sql as $statement ) {
            if ( strpos( $statement, 'ems_units (' ) !== false ) {
                $units_sql = $statement;
                break;
            }
        }
        $this->assertNotNull( $units_sql );
        $this->assertStringContainsString( 'district', $units_sql );
        $this->assertStringContainsString( 'unit_id', $units_sql );
        $this->assertStringNotContainsString( 'patrol_id', $units_sql );
        $this->assertStringNotContainsString( 'leader_first_name', $units_sql );

        // Verify ems_volunteers statement contains constraints column
        $vol_sql = null;
        foreach ( $sql as $statement ) {
            if ( strpos( $statement, 'ems_volunteers' ) !== false ) {
                $vol_sql = $statement;
                break;
            }
        }
        $this->assertNotNull( $vol_sql );
        $this->assertStringContainsString( 'constraints', $vol_sql );
    }

    public function test_generate_sql_with_charset(): void {
        $installer = new Table_Installer();
        $sql = $installer->generate_sql( '', 'DEFAULT CHARSET=utf8mb4' );

        $all_sql = implode( ' ', $sql );
        $this->assertStringContainsString( 'DEFAULT CHARSET=utf8mb4', $all_sql );
    }

    public function test_get_table_names_returns_correct_prefix(): void {
        global $wpdb;
        $wpdb = (object) [
            'prefix' => 'wp_',
        ];

        $names = ( new Table_Installer() )->get_table_names();

        $this->assertEquals( 'wp_ems_volunteers', $names['volunteers'] );
        $this->assertEquals( 'wp_ems_team_members', $names['team_members'] );
        $this->assertEquals( 'wp_ems_volunteer_availability', $names['volunteer_availability'] );
        $this->assertEquals( 'wp_ems_route_submissions', $names['route_submissions'] );
        $this->assertEquals( 'wp_ems_osm_explorers', $names['osm_explorers'] );
        $this->assertEquals( 'wp_ems_osm_events', $names['osm_events'] );
        $this->assertEquals( 'wp_ems_osm_event_attendance', $names['osm_event_attendance'] );
        $this->assertEquals( 'wp_ems_units', $names['units'] );
        $this->assertArrayNotHasKey( 'unit_patrols', $names );
        $this->assertEquals( 'wp_ems_participant_signups', $names['participant_signups'] );
        $this->assertEquals( 'wp_ems_expedition_signups', $names['expedition_signups'] );
        $this->assertEquals( 'wp_dofe_route_cards', $names['dofe_route_cards'] );
        $this->assertEquals( 'wp_ems_cohorts', $names['cohorts'] );
        $this->assertEquals( 'wp_ems_cohort_members', $names['cohort_members'] );
    }

    public function test_route_submissions_includes_status_and_feedback(): void {
        $installer = new Table_Installer();
        $sql = $installer->generate_sql( '', '' );

        $route_sql = null;
        foreach ( $sql as $statement ) {
            if ( strpos( $statement, 'ems_route_submissions' ) !== false ) {
                $route_sql = $statement;
                break;
            }
        }

        $this->assertNotNull( $route_sql );
        $this->assertStringContainsString( 'status', $route_sql );
        $this->assertStringContainsString( "DEFAULT 'pending'", $route_sql );
        $this->assertStringContainsString( 'feedback', $route_sql );
        $this->assertStringContainsString( 'version', $route_sql );
    }

    public function test_osm_explorers_has_scout_id_unique_key(): void {
        $installer = new Table_Installer();
        $sql = $installer->generate_sql( '', '' );

        $explorers_sql = null;
        foreach ( $sql as $statement ) {
            if ( strpos( $statement, 'ems_osm_explorers' ) !== false ) {
                $explorers_sql = $statement;
                break;
            }
        }

        $this->assertNotNull( $explorers_sql );
        $this->assertStringContainsString( 'scout_id', $explorers_sql );
        $this->assertStringContainsString( 'wp_user_id', $explorers_sql );
        $this->assertStringContainsString( 'section_id', $explorers_sql );
        $this->assertStringContainsString( 'first_aid_level', $explorers_sql );
        $this->assertStringContainsString( 'dofe_number', $explorers_sql );
        $this->assertStringContainsString( "DEFAULT 'none'", $explorers_sql );
        $this->assertStringContainsString( 'UNIQUE KEY idx_scout_id', $explorers_sql );
        $this->assertStringContainsString( 'email1', $explorers_sql );
        $this->assertStringContainsString( 'email2', $explorers_sql );
        $this->assertStringContainsString( 'p1_email1', $explorers_sql );
        $this->assertStringContainsString( 'p1_email2', $explorers_sql );
        $this->assertStringContainsString( 'p2_email1', $explorers_sql );
        $this->assertStringContainsString( 'p2_email2', $explorers_sql );
    }

    public function test_participant_signups_columns(): void {
        $installer = new Table_Installer();
        $sql = $installer->generate_sql( '', '' );

        $participant_sql = null;
        foreach ( $sql as $statement ) {
            if ( strpos( $statement, 'ems_participant_signups' ) !== false ) {
                $participant_sql = $statement;
                break;
            }
        }

        $this->assertNotNull( $participant_sql );
        $this->assertStringContainsString( 'scout_id', $participant_sql );
        $this->assertStringContainsString( 'dob', $participant_sql );
        $this->assertStringContainsString( 'dofe_registered', $participant_sql );
        $this->assertStringContainsString( 'dofe_number', $participant_sql );
        $this->assertStringContainsString( 'dofe_org', $participant_sql );
        $this->assertStringContainsString( 'bronze_completion', $participant_sql );
        $this->assertStringContainsString( 'silver_completion', $participant_sql );
        $this->assertStringContainsString( "DEFAULT 'submitted'", $participant_sql );
        $this->assertStringContainsString( 'processed_by', $participant_sql );
        $this->assertStringContainsString( 'processed_at', $participant_sql );
    }

    public function test_expedition_signups_columns(): void {
        $installer = new Table_Installer();
        $sql = $installer->generate_sql( '', '' );

        $exped_sql = null;
        foreach ( $sql as $statement ) {
            if ( strpos( $statement, 'ems_expedition_signups' ) !== false ) {
                $exped_sql = $statement;
                break;
            }
        }

        $this->assertNotNull( $exped_sql );
        $this->assertStringContainsString( 'scout_id', $exped_sql );
        $this->assertStringContainsString( 'dob', $exped_sql );
        $this->assertStringContainsString( 'dofe_registered', $exped_sql );
        $this->assertStringContainsString( 'dofe_number', $exped_sql );
        $this->assertStringContainsString( 'expedition_preferences', $exped_sql );
        $this->assertStringContainsString( 'additional_support_needs', $exped_sql );
        $this->assertStringContainsString( 'first_aid_status', $exped_sql );
        $this->assertStringContainsString( 'first_aid_expiry', $exped_sql );
        $this->assertStringContainsString( "DEFAULT 'submitted'", $exped_sql );
    }

    public function test_osm_explorers_has_timestamp_columns(): void {
        $installer = new Table_Installer();
        $sql = $installer->generate_sql( '', '' );

        $explorers_sql = null;
        foreach ( $sql as $statement ) {
            if ( strpos( $statement, 'ems_osm_explorers' ) !== false ) {
                $explorers_sql = $statement;
                break;
            }
        }

        $this->assertNotNull( $explorers_sql );
        $this->assertStringContainsString( 'last_local_update_at', $explorers_sql );
        $this->assertStringContainsString( 'last_ems_push_at', $explorers_sql );
        $this->assertStringContainsString( 'synced_at', $explorers_sql );
    }

    public function test_volunteer_availability_includes_indexes(): void {
        $installer = new Table_Installer();
        $sql = $installer->generate_sql( '', '' );

        $avail_sql = null;
        foreach ( $sql as $statement ) {
            if ( strpos( $statement, 'ems_volunteer_availability' ) !== false ) {
                $avail_sql = $statement;
                break;
            }
        }

        $this->assertNotNull( $avail_sql );
        $this->assertStringContainsString( 'signup_type', $avail_sql );
        $this->assertStringContainsString( 'KEY idx_volunteer_expedition', $avail_sql );
        $this->assertStringContainsString( 'KEY idx_user_expedition', $avail_sql );
        $this->assertStringContainsString( 'KEY idx_date', $avail_sql );
    }

    public function test_cohorts_and_cohort_members_tables_schema(): void {
        $installer = new Table_Installer();
        $sql = $installer->generate_sql( 'wp_', '' );

        $cohorts_sql = null;
        $members_sql = null;
        foreach ( $sql as $statement ) {
            if ( strpos( $statement, 'wp_ems_cohorts (' ) !== false ) {
                $cohorts_sql = $statement;
            }
            if ( strpos( $statement, 'wp_ems_cohort_members (' ) !== false ) {
                $members_sql = $statement;
            }
        }

        $this->assertNotNull( $cohorts_sql );
        $this->assertStringContainsString( 'dofe_level', $cohorts_sql );
        $this->assertStringContainsString( 'transport_mode', $cohorts_sql );
        $this->assertStringContainsString( 'practice_expedition_id', $cohorts_sql );
        $this->assertStringContainsString( 'qualifier_expedition_id', $cohorts_sql );
        $this->assertStringContainsString( 'practice_team_post_id', $cohorts_sql );
        $this->assertStringContainsString( 'qualifier_team_post_id', $cohorts_sql );
        $this->assertStringContainsString( 'cohort_status', $cohorts_sql );
        $this->assertStringContainsString( 'PRIMARY KEY  (id)', $cohorts_sql );
        $this->assertStringContainsString( 'KEY idx_level_mode (dofe_level, transport_mode)', $cohorts_sql );
        $this->assertStringContainsString( 'KEY idx_practice_exp (practice_expedition_id)', $cohorts_sql );
        $this->assertStringContainsString( 'KEY idx_qualifier_exp (qualifier_expedition_id)', $cohorts_sql );

        $this->assertNotNull( $members_sql );
        $this->assertStringContainsString( 'cohort_id', $members_sql );
        $this->assertStringContainsString( 'expedition_signup_id', $members_sql );
        $this->assertStringContainsString( 'scout_id', $members_sql );
        $this->assertStringContainsString( 'availability_override', $members_sql );
        $this->assertStringContainsString( 'member_status', $members_sql );
        $this->assertStringContainsString( 'PRIMARY KEY  (id)', $members_sql );
        $this->assertStringContainsString( 'UNIQUE KEY uniq_cohort_signup (cohort_id, expedition_signup_id)', $members_sql );
        $this->assertStringContainsString( 'KEY idx_cohort (cohort_id)', $members_sql );
        $this->assertStringContainsString( 'KEY idx_signup (expedition_signup_id)', $members_sql );
        $this->assertStringContainsString( 'KEY idx_scout (scout_id)', $members_sql );
    }
}
