<?php
namespace EMS\Tests\Unit\Admin;

use EMS\Admin\Portal_Controller;
use EMS\Data\OSM_Explorer_Repository;
use EMS\Integrations\TutorLMS_Client;
use EMS\Tests\EMSTestCase;
use Brain\Monkey\Functions;

class Portal_ControllerTest extends EMSTestCase {
    private $explorer_repo;
    private $tutor_client;

    protected function setUp(): void {
        parent::setUp();
        $this->explorer_repo = \Mockery::mock( OSM_Explorer_Repository::class );
        $this->tutor_client  = \Mockery::mock( TutorLMS_Client::class );
        Functions\when( 'current_user_can' )->justReturn( false );
    }

    public function test_get_me_unauthenticated_returns_logged_in_false(): void {
        Functions\when( 'is_user_logged_in' )->justReturn( false );
        Functions\when( 'wp_get_current_user' )->alias( function() {
            $user = \Mockery::mock('WP_User');
            $user->shouldReceive('exists')->andReturn(false);
            return $user;
        } );

        $controller = new Portal_Controller( $this->explorer_repo, $this->tutor_client );
        $request = new \WP_REST_Request( 'GET', '/ems/v1/portal/me' );
        $response = $controller->get_me( $request );

        $this->assertEquals( 200, $response->get_status() );
        $data = $response->get_data();
        $this->assertFalse( $data['logged_in'] );
    }

    public function test_get_me_parent_returns_children(): void {
        Functions\when( 'is_user_logged_in' )->justReturn( true );
        Functions\when( 'wp_get_current_user' )->alias( function() {
            $user = \Mockery::mock('WP_User');
            $user->ID = 123;
            $user->exists = true;
            $user->display_name = 'Parent Name';
            $user->shouldReceive('exists')->andReturn(true);
            return $user;
        } );

        Functions\when( 'get_user_meta' )->alias( function( $user_id, $key, $single ) {
            if ( $key === 'ems_access_type' ) {
                return 'parent';
            }
            if ( $key === 'ems_scout_ids' ) {
                return [ 30001, 30002 ];
            }
            if ( $key === 'ems_children' ) {
                return [
                    [ 'scout_id' => 30001, 'first_name' => 'David', 'last_name' => 'Strachan', 'patrol' => 'Falcons' ],
                    [ 'scout_id' => 30002, 'first_name' => 'James', 'last_name' => 'Strachan', 'patrol' => 'Kestrels' ]
                ];
            }
            return '';
        } );

        $controller = new Portal_Controller( $this->explorer_repo, $this->tutor_client );
        $request = new \WP_REST_Request( 'GET', '/ems/v1/portal/me' );
        $response = $controller->get_me( $request );

        $this->assertEquals( 200, $response->get_status() );
        $data = $response->get_data();
        $this->assertTrue( $data['logged_in'] );
        $this->assertEquals( 'parent', $data['access_type'] );
        $this->assertCount( 2, $data['profiles'] );
        $this->assertEquals( 30001, $data['profiles'][0]['scout_id'] );
    }

    public function test_get_explorer_detail_unauthorized_returns_403(): void {
        Functions\when( 'is_user_logged_in' )->justReturn( true );
        Functions\when( 'get_current_user_id' )->justReturn( 123 );
        Functions\when( 'wp_get_current_user' )->alias( function() {
            $user = \Mockery::mock('WP_User');
            $user->ID = 123;
            $user->shouldReceive('exists')->andReturn(true);
            return $user;
        } );

        Functions\when( 'get_user_meta' )->alias( function( $user_id, $key, $single ) {
            if ( $key === 'ems_access_type' ) {
                return 'member';
            }
            return '';
        } );
        Functions\when( 'current_user_can' )->justReturn( false );

        $this->explorer_repo->shouldReceive( 'find_by_scout_id' )->with( 99999 )->once()->andReturn([
            'scout_id' => 99999,
            'wp_user_id' => 999, // different user ID
        ]);

        $controller = new Portal_Controller( $this->explorer_repo, $this->tutor_client );
        $request = new \WP_REST_Request( 'GET', '/ems/v1/portal/explorer/99999' );
        $request->set_param( 'scout_id', 99999 );

        $response = $controller->get_explorer_detail( $request );
        $this->assertInstanceOf( \WP_Error::class, $response );
        $this->assertSame( 403, $response->get_error_data()['status'] );
        $this->assertSame( 'ems_forbidden', $response->get_error_code() );
    }

    public function test_get_explorer_detail_authorized_returns_payload(): void {
        Functions\when( 'is_user_logged_in' )->justReturn( true );
        Functions\when( 'get_current_user_id' )->justReturn( 123 );
        Functions\when( 'get_user_meta' )->alias( function( $user_id, $key, $single ) {
            if ( $key === 'ems_access_type' ) {
                return 'parent';
            }
            if ( $key === 'ems_scout_ids' ) {
                return [ 30001 ];
            }
            if ( $key === 'ems_training_requirements' ) {
                return [ 101, 102 ];
            }
            if ( $key === '_tutor_completed_course_101' ) {
                return true;
            }
            if ( $key === '_tutor_completed_course_102' ) {
                return false;
            }
            return '';
        } );
        Functions\when( 'current_user_can' )->justReturn( false );

        $this->explorer_repo->shouldReceive( 'find_by_scout_id' )->with( 30001 )->andReturn([
            'scout_id' => 30001,
            'wp_user_id' => 456,
            'first_name' => 'David',
            'last_name' => 'Strachan',
        ]);

        // Mock wpdb queries for signups, team memberships, and teammates
        global $wpdb;
        $wpdb = \Mockery::mock('stdClass');
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive('prepare')->andReturnUsing(function($query, ...$args) {
            return [$query, $args];
        });
        $wpdb->shouldReceive('get_var')->andReturn('');
        $wpdb->shouldReceive('get_col')->andReturn([]);
        Functions\when('get_option')->alias(fn($k, $d = false) => $d);

        $wpdb->shouldReceive('get_results')->andReturnUsing(function($prepared) {
            $query = $prepared[0];
            $args = $prepared[1];
            if (str_contains($query, 'ems_participant_signups')) {
                return [
                    [
                        'id' => 1,
                        'dofe_level' => 'silver',
                        'signup_status' => 'allocated',
                        'payment_status' => 'reconciled',
                        'created_at' => '2026-06-13 20:00:00'
                    ]
                ];
            }
            if (str_contains($query, 'ems_expedition_signups')) {
                return [];
            }
            if (str_contains($query, 'ems_team_members') && str_contains($query, 'team_post_id =')) {
                // teammates list
                return [
                    [ 'scout_id' => 30002 ]
                ];
            }
            if (str_contains($query, 'ems_team_members')) {
                // user memberships
                return [
                    [ 'team_post_id' => 777 ]
                ];
            }
            return [];
        });

        // Mock WordPress post and metadata function calls
        Functions\when( 'get_post' )->alias( function( $id ) {
            $post = new \stdClass();
            if ( $id === 777 ) {
                $post->ID = 777;
                $post->post_type = 'team';
                $post->post_parent = 888;
            } elseif ( $id === 888 ) {
                $post->ID = 888;
                $post->post_type = 'expedition';
                $post->post_title = 'Silver Qualifying Expedition';
            }
            return $post;
        } );

        Functions\when( 'get_post_meta' )->alias( function( $id, $key, $single ) {
            if ( $id === 777 ) {
                if ( $key === 'ems_team_code' ) return 'S-PR1-1';
                if ( $key === 'ems_route_status' ) return 'feedback_required';
            }
            if ( $id === 888 ) {
                if ( $key === 'ems_type' ) return 'qualifying';
                if ( $key === 'ems_level' ) return 'silver';
                if ( $key === 'ems_start_date' ) return '2026-07-20';
                if ( $key === 'ems_end_date' ) return '2026-07-23';
                if ( $key === 'ems_start_location' ) return 'Mournes';
                if ( $key === 'ems_lic_name' ) return 'John Doe';
                if ( $key === 'ems_expedition_whatsapp_parents' ) return 'https://chat.whatsapp.com/parents';
                if ( $key === 'ems_training_requirements' ) return [ 101, 102 ];
            }
            return '';
        } );

        $this->explorer_repo->shouldReceive( 'find_by_scout_id' )->with( 30002 )->andReturn([
            'scout_id' => 30002,
            'first_name' => 'Alice',
            'last_name' => 'Smith',
            'patrol' => 'Falcons',
        ]);

        $this->tutor_client->shouldReceive( 'get_all_courses' )->once()->andReturn([
            (object)[ 'ID' => 101, 'post_title' => 'First Aid Training' ],
            (object)[ 'ID' => 102, 'post_title' => 'Campcraft & Cooking' ],
        ]);

        $this->tutor_client->shouldReceive( 'get_enrollment_matrix' )
            ->once()
            ->with( [ 456 ], [ 101, 102 ] )
            ->andReturn([
                456 => [
                    101 => 'complete',
                    102 => 'in_progress',
                ]
            ]);

        Functions\when( 'get_permalink' )->alias( function($id) {
            return "https://example.com/course/" . $id;
        } );

        $controller = new Portal_Controller( $this->explorer_repo, $this->tutor_client );
        $request = new \WP_REST_Request( 'GET', '/ems/v1/portal/explorer/30001' );
        $request->set_param( 'scout_id', 30001 );

        $response = $controller->get_explorer_detail( $request );
        $this->assertEquals( 200, $response->get_status() );
        $data = $response->get_data();

        $this->assertEquals( 'David', $data['explorer']['first_name'] );
        $this->assertCount( 1, $data['signups'] );
        $this->assertEquals( 'silver', $data['signups'][0]['dofe_level'] );
        $this->assertEquals( 'participant', $data['signups'][0]['type'] ?? 'participant' );
        
        $this->assertCount( 1, $data['events']['qualifying'] );
        $this->assertEquals( 'Silver Qualifying Expedition', $data['events']['qualifying'][0]['name'] );
        
        $this->assertCount( 2, $data['training_checklist'] );
        $this->assertEquals( 'First Aid Training', $data['training_checklist'][0]['course_name'] );
        $this->assertTrue( $data['training_checklist'][0]['completed'] );
        $this->assertFalse( $data['training_checklist'][1]['completed'] );

        $this->assertEquals( 'S-PR1-1', $data['team']['team_code'] );
        $this->assertCount( 1, $data['team']['teammates'] );
        $this->assertEquals( 'Alice', $data['team']['teammates'][0]['first_name'] );
        $this->assertEquals( 'S.', $data['team']['teammates'][0]['last_initial'] );
    }

    public function test_get_me_unsynced_member_returns_fallback_profile(): void {
        Functions\when( 'is_user_logged_in' )->justReturn( true );
        Functions\when( 'wp_get_current_user' )->alias( function() {
            $user = \Mockery::mock('WP_User');
            $user->ID = 123;
            $user->exists = true;
            $user->display_name = 'Explorer Name';
            $user->first_name = 'Explorer';
            $user->last_name = 'Name';
            $user->shouldReceive('exists')->andReturn(true);
            return $user;
        } );

        Functions\when( 'get_user_meta' )->alias( function( $user_id, $key, $single ) {
            if ( $key === 'ems_access_type' ) {
                return 'member';
            }
            if ( $key === 'ems_scout_ids' ) {
                return [ 30003 ];
            }
            if ( $key === 'first_name' ) {
                return 'Explorer';
            }
            if ( $key === 'last_name' ) {
                return 'Name';
            }
            if ( $key === 'ems_unit' ) {
                return 'Falcons';
            }
            return '';
        } );

        $this->explorer_repo->shouldReceive( 'find_by_wp_user_id' )->with( 123 )->once()->andReturn( null );

        $controller = new Portal_Controller( $this->explorer_repo, $this->tutor_client );
        $request = new \WP_REST_Request( 'GET', '/ems/v1/portal/me' );
        $response = $controller->get_me( $request );

        $this->assertEquals( 200, $response->get_status() );
        $data = $response->get_data();
        $this->assertTrue( $data['logged_in'] );
        $this->assertEquals( 'member', $data['access_type'] );
        $this->assertCount( 1, $data['profiles'] );
        $this->assertEquals( 30003, $data['profiles'][0]['scout_id'] );
        $this->assertEquals( 'Explorer', $data['profiles'][0]['first_name'] );
        $this->assertEquals( 'Name', $data['profiles'][0]['last_name'] );
        $this->assertEquals( 'Falcons', $data['profiles'][0]['patrol'] );
    }

    public function test_get_explorer_detail_unsynced_parent_returns_fallback_details_and_signups(): void {
        Functions\when( 'is_user_logged_in' )->justReturn( true );
        Functions\when( 'get_current_user_id' )->justReturn( 123 );
        Functions\when( 'get_user_meta' )->alias( function( $user_id, $key, $single ) {
            if ( $key === 'ems_access_type' ) {
                return 'parent';
            }
            if ( $key === 'ems_scout_ids' ) {
                return [ 30003 ];
            }
            if ( $key === 'ems_children' ) {
                return [
                    [ 'scout_id' => 30003, 'first_name' => 'John', 'last_name' => 'Doe', 'patrol' => 'Falcons' ]
                ];
            }
            return '';
        } );
        Functions\when( 'current_user_can' )->justReturn( false );

        $this->explorer_repo->shouldReceive( 'find_by_scout_id' )->with( 30003 )->andReturn( null );

        global $wpdb;
        $wpdb = \Mockery::mock('stdClass');
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive('prepare')->andReturnUsing(function($query, ...$args) {
            return [$query, $args];
        });
        $wpdb->shouldReceive('get_var')->andReturn('');
        $wpdb->shouldReceive('get_col')->andReturn([]);
        Functions\when('get_option')->alias(fn($k, $d = false) => $d);

        $wpdb->shouldReceive('get_results')->andReturnUsing(function($prepared) {
            $query = $prepared[0];
            if (str_contains($query, 'ems_participant_signups')) {
                return [
                    [
                        'id' => 2,
                        'dofe_level' => 'silver',
                        'signup_status' => 'received',
                        'payment_status' => 'pending',
                        'created_at' => '2026-06-13 20:00:00',
                        'dob' => '2010-01-01',
                        'dofe_registered' => 'n',
                        'dofe_number' => '',
                        'dofe_org' => '',
                        'bronze_completion' => '',
                        'silver_completion' => '',
                        'form_submission_id' => 101,
                    ]
                ];
            }
            return [];
        });

        $this->tutor_client->shouldReceive( 'get_all_courses' )->once()->andReturn([]);

        $controller = new Portal_Controller( $this->explorer_repo, $this->tutor_client );
        $request = new \WP_REST_Request( 'GET', '/ems/v1/portal/explorer/30003' );
        $request->set_param( 'scout_id', 30003 );

        $response = $controller->get_explorer_detail( $request );
        $this->assertEquals( 200, $response->get_status() );
        $data = $response->get_data();

        $this->assertEquals( 'John', $data['explorer']['first_name'] );
        $this->assertEquals( 'Doe', $data['explorer']['last_name'] );
        $this->assertEquals( 'none', $data['explorer']['first_aid_level'] );
        $this->assertCount( 1, $data['signups'] );
        $this->assertEquals( 'silver', $data['signups'][0]['dofe_level'] );
    }

    public function test_check_leader_dashboard_permission_allows_leader_or_admin(): void {
        Functions\when( 'current_user_can' )->alias( function( $cap ) {
            return $cap === 'access_ems_leader_portal';
        } );

        $controller = new Portal_Controller( $this->explorer_repo, $this->tutor_client );
        $this->assertTrue( $controller->check_leader_dashboard_permission() );

        Functions\when( 'current_user_can' )->justReturn( false );
        Functions\when( 'is_user_logged_in' )->justReturn( false );
        $this->assertFalse( $controller->check_leader_dashboard_permission() );
    }

    public function test_get_leader_dashboard_signups_returns_sanitized_active_signups(): void {
        $signup_repo = \Mockery::mock( \EMS\Data\Signup_Repository::class );
        $signup_repo->shouldReceive( 'get_participant_signups' )->with( 'all' )->once()->andReturn( [
            [
                'id'                  => 10,
                'scout_id'            => 30003,
                'unit_id'             => 10,
                'unit_name'           => 'BO-Kelso',
                'district'            => 'Borders',
                'explorer_first_name' => 'Zack',
                'explorer_last_name'  => 'Adams',
                'explorer_email'      => 'zack@example.com',
                'parent_email'        => 'parent@example.com',
                'dofe_level'          => 'bronze',
                'signup_status'       => 'submitted',
                'is_synced_osm'       => 1,
                'created_at'          => '2026-08-03 10:00:00',
            ],
            [
                'id'                  => 11,
                'scout_id'            => 30004,
                'unit_id'             => 10,
                'unit_name'           => 'BO-Kelso',
                'district'            => 'Borders',
                'explorer_first_name' => 'Unsynced',
                'explorer_last_name'  => 'Scout',
                'dofe_level'          => 'bronze',
                'signup_status'       => 'submitted',
                'is_synced_osm'       => 0,
                'created_at'          => '2026-08-04 10:00:00',
            ],
            [
                'id'                  => 99,
                'scout_id'            => 30009,
                'unit_id'             => 10,
                'unit_name'           => 'BO-Kelso',
                'explorer_first_name' => 'Archived',
                'explorer_last_name'  => 'Person',
                'dofe_level'          => 'bronze',
                'signup_status'       => 'archived',
                'is_synced_osm'       => 1,
                'created_at'          => '2026-08-01 10:00:00',
            ],
        ] );

        $signup_repo->shouldReceive( 'get_expedition_signups' )->with( 'all' )->once()->andReturn( [
            [
                'id'                       => 20,
                'scout_id'                 => 30003,
                'unit_id'                  => 10,
                'unit_name'                => 'BO-Kelso',
                'explorer_first_name'      => 'Zack',
                'explorer_last_name'       => 'Adams',
                'explorer_email'           => 'zack@example.com',
                'parent_email'             => 'parent@example.com',
                'additional_support_needs' => 'Asthma inhalers',
                'dofe_level'               => 'bronze',
                'expedition_preferences'   => json_encode( [ 'exped_type' => 'Hillwalking' ] ),
                'signup_status'            => 'submitted',
                'is_synced_osm'            => 1,
                'created_at'               => '2026-08-18 10:00:00',
            ],
        ] );

        Functions\when( 'current_user_can' )->justReturn( true );

        Functions\when( 'get_option' )->justReturn( array() );
        $controller = new Portal_Controller( $this->explorer_repo, $this->tutor_client, $signup_repo );
        $request    = new \WP_REST_Request( 'GET', '/ems/v1/leader-dashboard/signups' );
        $response   = $controller->get_leader_dashboard_signups( $request );

        $this->assertEquals( 200, $response->get_status() );
        $data = $response->get_data();

        // Archived signup 99 should be excluded
        $this->assertCount( 3, $data );
        $this->assertEquals( 'participant', $data[0]['type'] );
        $this->assertEquals( 'Zack', $data[0]['explorer_first_name'] );
        $this->assertEquals( 'Borders', $data[0]['district'] );
        $this->assertTrue( $data[0]['is_synced_osm'] );
        $this->assertArrayNotHasKey( 'explorer_email', $data[0] );
        $this->assertArrayNotHasKey( 'parent_email', $data[0] );

        // Explorer with a scout_id who has not been synced from OSM must report is_synced_osm = false
        $this->assertEquals( 'Unsynced', $data[1]['explorer_first_name'] );
        $this->assertEquals( 30004, $data[1]['scout_id'] );
        $this->assertFalse( $data[1]['is_synced_osm'] );

        $this->assertEquals( 'expedition', $data[2]['type'] );
        $this->assertEquals( 'Hillwalking', $data[2]['expedition_preferences']['exped_type'] );
        $this->assertTrue( $data[2]['is_synced_osm'] );
        $this->assertArrayNotHasKey( 'additional_support_needs', $data[2] );
        $this->assertArrayNotHasKey( 'explorer_email', $data[2] );
        $this->assertArrayNotHasKey( 'parent_email', $data[2] );
    }

    public function test_check_admin_permission(): void {
        $controller = new Portal_Controller( $this->explorer_repo, $this->tutor_client );

        Functions\when( 'current_user_can' )->alias( fn( $cap ) => $cap === 'manage_options' );
        $this->assertTrue( $controller->check_admin_permission() );

        Functions\when( 'current_user_can' )->justReturn( false );
        $this->assertFalse( $controller->check_admin_permission() );
    }

    public function test_get_admin_preview_targets(): void {
        Functions\when( 'current_user_can' )->justReturn( true );

        $parent_user = \Mockery::mock( 'WP_User' );
        $parent_user->ID = 50;
        $parent_user->display_name = 'Sarah Parent';
        $parent_user->user_email = 'sarah@example.com';

        $member_user = \Mockery::mock( 'WP_User' );
        $member_user->ID = 51;
        $member_user->display_name = 'David Member';
        $member_user->user_email = 'david@example.com';

        Functions\when( 'get_users' )->alias( function( $args ) use ( $parent_user, $member_user ) {
            if ( isset( $args['meta_value'] ) && $args['meta_value'] === 'parent' ) {
                return [ $parent_user ];
            }
            if ( isset( $args['meta_value'] ) && ( $args['meta_value'] === 'member' || ( is_array( $args['meta_value'] ) && in_array( 'member', $args['meta_value'], true ) ) ) ) {
                return [ $member_user ];
            }
            return [];
        } );

        Functions\when( 'get_user_meta' )->alias( function( $user_id, $key, $single ) {
            if ( $user_id === 50 && $key === 'ems_children' ) {
                return [
                    [ 'scout_id' => 30001, 'first_name' => 'David', 'last_name' => 'Strachan' ],
                    [ 'scout_id' => 30002, 'first_name' => 'James', 'last_name' => 'Strachan' ],
                ];
            }
            if ( $user_id === 51 && $key === 'ems_scout_ids' ) {
                return [ 30001 ];
            }
            return '';
        } );

        $this->explorer_repo->shouldReceive( 'list_all' )->andReturn( [
            [
                'scout_id'   => 30001,
                'first_name' => 'David',
                'last_name'  => 'Strachan',
                'patrol'     => 'Falcons',
            ],
            [
                'scout_id'   => 30002,
                'first_name' => 'James',
                'last_name'  => 'Strachan',
                'patrol'     => 'Kestrels',
            ],
        ] );

        $controller = new Portal_Controller( $this->explorer_repo, $this->tutor_client );
        $request    = new \WP_REST_Request( 'GET', '/ems/v1/portal/admin/preview-targets' );
        $response   = $controller->get_admin_preview_targets( $request );

        $this->assertEquals( 200, $response->get_status() );
        $data = $response->get_data();

        $this->assertArrayHasKey( 'parents', $data );
        $this->assertArrayHasKey( 'members', $data );
        $this->assertArrayHasKey( 'explorers', $data );

        $this->assertCount( 1, $data['parents'] );
        $this->assertSame( 50, $data['parents'][0]['id'] );
        $this->assertStringContainsString( 'David Strachan, James Strachan', $data['parents'][0]['description'] );

        $this->assertCount( 1, $data['members'] );
        $this->assertSame( 51, $data['members'][0]['id'] );

        $this->assertCount( 2, $data['explorers'] );
        $this->assertSame( 30001, $data['explorers'][0]['scout_id'] );
    }

    public function test_get_me_admin_with_preview_user_id(): void {
        Functions\when( 'is_user_logged_in' )->justReturn( true );
        Functions\when( 'current_user_can' )->alias( fn( $cap ) => $cap === 'manage_options' );

        $admin = \Mockery::mock( 'WP_User' );
        $admin->ID = 1;
        $admin->display_name = 'Admin';
        $admin->shouldReceive( 'exists' )->andReturn( true );

        $target_parent = \Mockery::mock( 'WP_User' );
        $target_parent->ID = 50;
        $target_parent->display_name = 'Sarah Parent';
        $target_parent->first_name = 'Sarah';
        $target_parent->last_name = 'Parent';
        $target_parent->shouldReceive( 'exists' )->andReturn( true );

        Functions\when( 'wp_get_current_user' )->justReturn( $admin );
        Functions\when( 'get_user_by' )->alias( function( $field, $value ) use ( $target_parent ) {
            if ( $field === 'id' && (int) $value === 50 ) {
                return $target_parent;
            }
            return false;
        } );

        Functions\when( 'get_user_meta' )->alias( function( $user_id, $key, $single ) {
            if ( $user_id === 50 && $key === 'ems_access_type' ) {
                return 'parent';
            }
            if ( $user_id === 50 && $key === 'ems_children' ) {
                return [
                    [ 'scout_id' => 30001, 'first_name' => 'David', 'last_name' => 'Strachan', 'patrol' => 'Falcons' ],
                ];
            }
            return '';
        } );

        $controller = new Portal_Controller( $this->explorer_repo, $this->tutor_client );
        $request    = new \WP_REST_Request( 'GET', '/ems/v1/portal/me' );
        $request->set_param( 'preview_user_id', 50 );

        $response = $controller->get_me( $request );
        $this->assertEquals( 200, $response->get_status() );
        $data = $response->get_data();

        $this->assertTrue( $data['logged_in'] );
        $this->assertTrue( $data['is_admin'] );
        $this->assertTrue( $data['is_preview'] );
        $this->assertSame( 'parent', $data['access_type'] );
        $this->assertSame( 'Sarah Parent', $data['display_name'] );
        $this->assertCount( 1, $data['profiles'] );
        $this->assertSame( 30001, $data['profiles'][0]['scout_id'] );
    }

    public function test_get_me_admin_with_preview_scout_id(): void {
        Functions\when( 'is_user_logged_in' )->justReturn( true );
        Functions\when( 'current_user_can' )->alias( fn( $cap ) => $cap === 'manage_options' );

        $admin = \Mockery::mock( 'WP_User' );
        $admin->ID = 1;
        $admin->display_name = 'Admin';
        $admin->shouldReceive( 'exists' )->andReturn( true );

        Functions\when( 'wp_get_current_user' )->justReturn( $admin );

        $this->explorer_repo->shouldReceive( 'find_by_scout_id' )->with( 30002 )->andReturn( [
            'scout_id'   => 30002,
            'first_name' => 'James',
            'last_name'  => 'Strachan',
            'patrol'     => 'Kestrels',
        ] );

        $controller = new Portal_Controller( $this->explorer_repo, $this->tutor_client );
        $request    = new \WP_REST_Request( 'GET', '/ems/v1/portal/me' );
        $request->set_param( 'preview_scout_id', 30002 );

        $response = $controller->get_me( $request );
        $this->assertEquals( 200, $response->get_status() );
        $data = $response->get_data();

        $this->assertTrue( $data['logged_in'] );
        $this->assertTrue( $data['is_admin'] );
        $this->assertTrue( $data['is_preview'] );
        $this->assertSame( 'member', $data['access_type'] );
        $this->assertSame( 'James Strachan', $data['display_name'] );
        $this->assertCount( 1, $data['profiles'] );
        $this->assertSame( 30002, $data['profiles'][0]['scout_id'] );
    }

    public function test_get_me_non_admin_ignores_preview_params(): void {
        Functions\when( 'is_user_logged_in' )->justReturn( true );
        Functions\when( 'current_user_can' )->justReturn( false );

        $user = \Mockery::mock( 'WP_User' );
        $user->ID = 77;
        $user->display_name = 'Regular Explorer';
        $user->shouldReceive( 'exists' )->andReturn( true );

        Functions\when( 'wp_get_current_user' )->justReturn( $user );
        Functions\when( 'get_user_meta' )->alias( function( $user_id, $key, $single ) {
            if ( $user_id === 77 && $key === 'ems_access_type' ) {
                return 'member';
            }
            if ( $user_id === 77 && $key === 'ems_scout_ids' ) {
                return [ 99991 ];
            }
            return '';
        } );

        $this->explorer_repo->shouldReceive( 'find_by_wp_user_id' )->with( 77 )->andReturn( [
            'scout_id'   => 99991,
            'first_name' => 'Regular',
            'last_name'  => 'Explorer',
            'patrol'     => 'Otters',
        ] );

        $controller = new Portal_Controller( $this->explorer_repo, $this->tutor_client );
        $request    = new \WP_REST_Request( 'GET', '/ems/v1/portal/me' );
        $request->set_param( 'preview_user_id', 50 ); // Attempt to preview user 50
        $request->set_param( 'preview_scout_id', 30002 ); // Attempt to preview scout 30002

        $response = $controller->get_me( $request );
        $this->assertEquals( 200, $response->get_status() );
        $data = $response->get_data();

        $this->assertFalse( $data['is_admin'] );
        $this->assertFalse( $data['is_preview'] );
        $this->assertSame( 'Regular Explorer', $data['display_name'] );
        $this->assertSame( 99991, $data['profiles'][0]['scout_id'] );
    }

    public function test_leader_dashboard_signups_filters_out_of_unit_explorers_for_non_admin_leader(): void {
        global $wpdb;
        $wpdb         = \Mockery::mock( 'wpdb' );
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive( 'get_results' )->andReturn( [
            [
                'id'                      => 1,
                'unit_id'                 => 10,
                'name'                    => 'Unit A',
                'short_code'              => 'Unit A',
                'leader_email'            => 'leader-unit-a@example.org',
                'secondary_leader_emails' => '',
            ],
            [
                'id'                      => 2,
                'unit_id'                 => 20,
                'name'                    => 'Unit B',
                'short_code'              => 'Unit B',
                'leader_email'            => 'other@example.org',
                'secondary_leader_emails' => '',
            ],
        ] );

        $leader = \Mockery::mock( 'WP_User' );
        $leader->ID = 88;
        $leader->user_email = 'leader-unit-a@example.org';

        Functions\when( 'current_user_can' )->justReturn( false );
        Functions\when( 'get_current_user_id' )->justReturn( 88 );
        Functions\when( 'wp_get_current_user' )->justReturn( $leader );
        Functions\when( 'get_user_meta' )->justReturn( [] );

        $signup_repo = \Mockery::mock( \EMS\Data\Signup_Repository::class );
        $signup_repo->shouldReceive( 'get_participant_signups' )->with( 'all' )->once()->andReturn( [
            [
                'id'                  => 1,
                'scout_id'            => 1001,
                'unit_id'             => 10,
                'unit_name'           => 'Unit A',
                'explorer_first_name' => 'Alice',
                'explorer_last_name'  => 'InUnit',
                'signup_status'       => 'submitted',
            ],
            [
                'id'                  => 2,
                'scout_id'            => 2002,
                'unit_id'             => 20,
                'unit_name'           => 'Unit B',
                'explorer_first_name' => 'Bob',
                'explorer_last_name'  => 'OutOfUnit',
                'signup_status'       => 'submitted',
            ],
        ] );
        $signup_repo->shouldReceive( 'get_expedition_signups' )->with( 'all' )->once()->andReturn( [
            [
                'id'                  => 3,
                'scout_id'            => 2002,
                'unit_id'             => 20,
                'unit_name'           => 'Unit B',
                'explorer_first_name' => 'Bob',
                'explorer_last_name'  => 'OutOfUnit',
                'signup_status'       => 'submitted',
            ],
        ] );

        Functions\when( 'get_option' )->justReturn( array() );
        $controller = new Portal_Controller( $this->explorer_repo, $this->tutor_client, $signup_repo );
        $response   = $controller->get_leader_dashboard_signups( new \WP_REST_Request( 'GET', '/ems/v1/leader-dashboard/signups' ) );

        $this->assertSame( 200, $response->get_status() );
        $rows = $response->get_data();
        $this->assertCount( 1, $rows );
        $this->assertSame( 1001, $rows[0]['scout_id'] );
        $this->assertSame( 10, $rows[0]['unit_id'] );
    }
}
