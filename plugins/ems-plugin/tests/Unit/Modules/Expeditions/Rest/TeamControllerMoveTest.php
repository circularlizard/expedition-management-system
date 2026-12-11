<?php
declare(strict_types=1);

namespace EMS\Tests\Unit\Modules\Expeditions\Rest;

use Brain\Monkey\Functions;
use EMS\Data\Expedition_Repository;
use EMS\Data\Team_Member_Repository;
use EMS\Data\Team_Repository;
use EMS\Modules\Expeditions\Rest\TeamController;
use EMS\Modules\Signups\Services\SignupStatusTransitionService;
use EMS\Tests\EMSTestCase;

class TeamControllerMoveTest extends EMSTestCase {

	private function mockTeamPost( int $id ): object {
		$p              = new \stdClass();
		$p->ID          = $id;
		$p->post_type   = 'team';
		$p->post_status = 'publish';
		return $p;
	}

	public function test_move_team_member_moves_draft_member_and_keeps_draft_status(): void {
		global $wpdb;
		$wpdb         = \Mockery::mock( \wpdb::class );
		$wpdb->prefix = 'wp_';

		$post10 = $this->mockTeamPost( 10 );
		$post20 = $this->mockTeamPost( 20 );
		Functions\when( 'get_post' )->alias(
			static fn( int $id ) => $id === 10 ? $post10 : ( $id === 20 ? $post20 : null )
		);
		Functions\when( 'absint' )->alias( static fn( $v ): int => abs( (int) $v ) );

		$wpdb->shouldReceive( 'prepare' )->andReturnUsing(
			static fn( string $q, ...$args ): string => vsprintf( str_replace( array( '%d', '%s' ), array( '%s', "'%s'" ), $q ), $args )
		);

		$wpdb->shouldReceive( 'get_row' )->once()->andReturn(
			array(
				'id'                   => 100,
				'team_post_id'         => 10,
				'scout_id'             => 3001,
				'user_id'              => 0,
				'expedition_signup_id' => 55,
				'notification_status'  => 'draft',
			)
		);
		$wpdb->shouldReceive( 'get_var' )->once()->andReturn( null );
		$wpdb->shouldReceive( 'delete' )->once()->with( 'wp_ems_team_members', array( 'id' => 100 ), array( '%d' ) )->andReturn( 1 );

		$insertedData = null;
		$wpdb->shouldReceive( 'insert' )->once()->andReturnUsing(
			static function ( string $table, array $data ) use ( &$insertedData ): int {
				$insertedData = $data;
				return 1;
			}
		);

		$transitions = \Mockery::mock( SignupStatusTransitionService::class );
		$transitions->shouldReceive( 'on_team_member_added' )->once()->with( 20, 55, 3001 );

		$controller = new TeamController(
			\Mockery::mock( Expedition_Repository::class ),
			\Mockery::mock( Team_Repository::class ),
			\Mockery::mock( Team_Member_Repository::class ),
			$transitions
		);

		$req = new \WP_REST_Request();
		$req->set_param( 'id', 10 );
		$req->set_body_params(
			array(
				'target_team_id'       => 20,
				'expedition_signup_id' => 55,
			)
		);

		$res = $controller->move_team_member( $req );
		$this->assertInstanceOf( \WP_REST_Response::class, $res );
		$this->assertSame( 200, $res->get_status() );
		$data = $res->get_data();
		$this->assertTrue( $data['moved'] );
		$this->assertSame( 10, $data['from_team_id'] );
		$this->assertSame( 20, $data['to_team_id'] );
		$this->assertSame( 'draft', $data['notification_status'] );
		$this->assertSame( 'draft', $insertedData['notification_status'] );
		$this->assertSame( 20, $insertedData['team_post_id'] );
	}

	public function test_move_team_member_marks_notified_member_as_re_notify_needed(): void {
		global $wpdb;
		$wpdb         = \Mockery::mock( \wpdb::class );
		$wpdb->prefix = 'wp_';

		$post10 = $this->mockTeamPost( 10 );
		$post20 = $this->mockTeamPost( 20 );
		Functions\when( 'get_post' )->alias(
			static fn( int $id ) => $id === 10 ? $post10 : ( $id === 20 ? $post20 : null )
		);
		Functions\when( 'absint' )->alias( static fn( $v ): int => abs( (int) $v ) );

		$wpdb->shouldReceive( 'prepare' )->andReturnUsing(
			static fn( string $q, ...$args ): string => vsprintf( str_replace( array( '%d', '%s' ), array( '%s', "'%s'" ), $q ), $args )
		);

		$wpdb->shouldReceive( 'get_row' )->once()->andReturn(
			array(
				'id'                   => 101,
				'team_post_id'         => 10,
				'scout_id'             => 3002,
				'user_id'              => 0,
				'expedition_signup_id' => 56,
				'notification_status'  => 'notified',
			)
		);
		$wpdb->shouldReceive( 'get_var' )->once()->andReturn( null );
		$wpdb->shouldReceive( 'delete' )->once()->andReturn( 1 );

		$insertedData = null;
		$wpdb->shouldReceive( 'insert' )->once()->andReturnUsing(
			static function ( string $table, array $data ) use ( &$insertedData ): int {
				$insertedData = $data;
				return 1;
			}
		);

		$transitions = \Mockery::mock( SignupStatusTransitionService::class );
		$transitions->shouldReceive( 'on_team_member_added' )->once()->with( 20, 56, 3002 );

		$controller = new TeamController(
			\Mockery::mock( Expedition_Repository::class ),
			\Mockery::mock( Team_Repository::class ),
			\Mockery::mock( Team_Member_Repository::class ),
			$transitions
		);

		$req = new \WP_REST_Request();
		$req->set_param( 'id', 10 );
		$req->set_body_params(
			array(
				'target_team_id'       => 20,
				'expedition_signup_id' => 56,
			)
		);

		$res = $controller->move_team_member( $req );
		$this->assertInstanceOf( \WP_REST_Response::class, $res );
		$this->assertSame( 're_notify_needed', $res->get_data()['notification_status'] );
		$this->assertSame( 're_notify_needed', $insertedData['notification_status'] );
	}

	public function test_move_team_member_returns_wp_error_for_same_team_or_missing_member(): void {
		global $wpdb;
		$wpdb         = \Mockery::mock( \wpdb::class );
		$wpdb->prefix = 'wp_';

		$post10 = $this->mockTeamPost( 10 );
		$post20 = $this->mockTeamPost( 20 );
		Functions\when( 'get_post' )->alias(
			static fn( int $id ) => $id === 10 ? $post10 : ( $id === 20 ? $post20 : null )
		);
		Functions\when( 'absint' )->alias( static fn( $v ): int => abs( (int) $v ) );

		$wpdb->shouldReceive( 'prepare' )->andReturnUsing( fn( $sql ) => $sql );
		$wpdb->shouldReceive( 'get_row' )->once()->andReturn( null );

		$controller = new TeamController(
			\Mockery::mock( Expedition_Repository::class ),
			\Mockery::mock( Team_Repository::class ),
			\Mockery::mock( Team_Member_Repository::class )
		);

		$sameReq = new \WP_REST_Request();
		$sameReq->set_param( 'id', 10 );
		$sameReq->set_body_params( array( 'target_team_id' => 10, 'expedition_signup_id' => 55 ) );
		$this->assertInstanceOf( \WP_Error::class, $controller->move_team_member( $sameReq ) );

		$missingReq = new \WP_REST_Request();
		$missingReq->set_param( 'id', 10 );
		$missingReq->set_body_params( array( 'target_team_id' => 20, 'expedition_signup_id' => 999 ) );
		$this->assertInstanceOf( \WP_Error::class, $controller->move_team_member( $missingReq ) );
	}

	public function test_move_team_moves_team_renumbers_and_marks_notified_members_for_renotification(): void {
		global $wpdb;
		$wpdb         = \Mockery::mock( \wpdb::class );
		$wpdb->prefix = 'wp_';

		Functions\when( 'absint' )->alias( static fn( $v ): int => abs( (int) $v ) );
		$wpdb->shouldReceive( 'prepare' )->andReturnUsing(
			static fn( string $q, ...$args ): string => vsprintf( str_replace( array( '%d', '%s' ), array( '%s', "'%s'" ), $q ), $args )
		);
		$wpdb->shouldReceive( 'query' )->once()->andReturn( 2 );
		$wpdb->shouldReceive( 'get_var' )->once()->andReturn( '2' );

		$expeditions = \Mockery::mock( Expedition_Repository::class );
		$expeditions->shouldReceive( 'get_by_id' )->with( 100 )->andReturn(
			array(
				'ID'             => 100,
				'ems_event_code' => 'H-SP1',
				'ems_type'       => 'practice',
				'ems_level'      => 'silver',
				'ems_transport'  => 'foot',
			)
		);
		$expeditions->shouldReceive( 'get_by_id' )->with( 200 )->andReturn(
			array(
				'ID'             => 200,
				'ems_event_code' => 'H-SP2',
				'ems_type'       => 'practice',
				'ems_level'      => 'silver',
				'ems_transport'  => 'hillwalking',
			)
		);

		$teams = \Mockery::mock( Team_Repository::class );
		$teams->shouldReceive( 'get_by_id' )->with( 10 )->andReturn(
			array(
				'ID'            => 10,
				'event_id'      => 100,
				'ems_team_code' => 'H-SP1-1',
			),
			array(
				'ID'            => 10,
				'event_id'      => 200,
				'ems_team_code' => 'H-SP2-1',
			)
		);
		$teams->shouldReceive( 'move' )->once()->with( 10, 200, 'H-SP2' )->andReturn( true );

		$controller = new TeamController(
			$expeditions,
			$teams,
			\Mockery::mock( Team_Member_Repository::class )
		);

		$req = new \WP_REST_Request();
		$req->set_param( 'id', 10 );
		$req->set_body_params( array( 'target_event_id' => 200 ) );

		$res = $controller->move_team( $req );
		$this->assertInstanceOf( \WP_REST_Response::class, $res );
		$this->assertSame( 200, $res->get_status() );
		$data = $res->get_data();
		$this->assertTrue( $data['moved'] );
		$this->assertSame( 10, $data['team_post_id'] );
		$this->assertSame( 'H-SP2-1', $data['name'] );
		$this->assertSame( 100, $data['from_event_id'] );
		$this->assertSame( 200, $data['to_event_id'] );
		$this->assertSame( 2, $data['re_notify_count'] );
	}

	public function test_move_team_rejects_incompatible_type_level_same_event_and_unallocated(): void {
		Functions\when( 'absint' )->alias( static fn( $v ): int => abs( (int) $v ) );

		$expeditions = \Mockery::mock( Expedition_Repository::class );
		$expeditions->shouldReceive( 'get_by_id' )->with( 100 )->andReturn(
			array(
				'ID'             => 100,
				'ems_event_code' => 'H-SP1',
				'ems_type'       => 'practice',
				'ems_level'      => 'silver',
				'ems_transport'  => 'foot',
			)
		);
		$expeditions->shouldReceive( 'get_by_id' )->with( 200 )->andReturn(
			array(
				'ID'             => 200,
				'ems_event_code' => 'H-SQ1',
				'ems_type'       => 'qualifying',
				'ems_level'      => 'silver',
				'ems_transport'  => 'foot',
			)
		);
		$expeditions->shouldReceive( 'get_by_id' )->with( 300 )->andReturn(
			array(
				'ID'             => 300,
				'ems_event_code' => 'H-BP1',
				'ems_type'       => 'practice',
				'ems_level'      => 'bronze',
				'ems_transport'  => 'foot',
			)
		);

		$teams = \Mockery::mock( Team_Repository::class );
		$teams->shouldReceive( 'get_by_id' )->with( 10 )->andReturn(
			array(
				'ID'            => 10,
				'event_id'      => 100,
				'ems_team_code' => 'H-SP1-1',
			)
		);
		$teams->shouldReceive( 'get_by_id' )->with( 99 )->andReturn(
			array(
				'ID'            => 99,
				'event_id'      => 100,
				'ems_team_code' => 'UNALLOCATED',
			)
		);
		$teams->shouldReceive( 'move' )->once()->with( 10, 100, 'H-SP1' )->andThrow(
			new \InvalidArgumentException( 'Team is already in the target event.' )
		);

		$controller = new TeamController(
			$expeditions,
			$teams,
			\Mockery::mock( Team_Member_Repository::class )
		);

		$unallocReq = new \WP_REST_Request();
		$unallocReq->set_param( 'id', 99 );
		$unallocReq->set_body_params( array( 'target_event_id' => 200 ) );
		$unallocRes = $controller->move_team( $unallocReq );
		$this->assertInstanceOf( \WP_Error::class, $unallocRes );
		$this->assertSame( 'ems_cannot_move_unallocated', $unallocRes->get_error_code() );

		$diffTypeReq = new \WP_REST_Request();
		$diffTypeReq->set_param( 'id', 10 );
		$diffTypeReq->set_body_params( array( 'target_event_id' => 200 ) );
		$diffTypeRes = $controller->move_team( $diffTypeReq );
		$this->assertInstanceOf( \WP_Error::class, $diffTypeRes );
		$this->assertSame( 'ems_incompatible_event_type', $diffTypeRes->get_error_code() );

		$diffLevelReq = new \WP_REST_Request();
		$diffLevelReq->set_param( 'id', 10 );
		$diffLevelReq->set_body_params( array( 'target_event_id' => 300 ) );
		$diffLevelRes = $controller->move_team( $diffLevelReq );
		$this->assertInstanceOf( \WP_Error::class, $diffLevelRes );
		$this->assertSame( 'ems_incompatible_event_level', $diffLevelRes->get_error_code() );

		$sameEventReq = new \WP_REST_Request();
		$sameEventReq->set_param( 'id', 10 );
		$sameEventReq->set_body_params( array( 'target_event_id' => 100 ) );
		$sameEventRes = $controller->move_team( $sameEventReq );
		$this->assertInstanceOf( \WP_Error::class, $sameEventRes );
		$this->assertSame( 'ems_team_already_in_event', $sameEventRes->get_error_code() );
	}

	public function test_resync_qualifier_applies_move_and_assign_actions_and_validates_payload(): void {
		global $wpdb;
		$wpdb         = \Mockery::mock( \wpdb::class );
		$wpdb->prefix = 'wp_';

		$post20 = $this->mockTeamPost( 20 );
		$post30 = $this->mockTeamPost( 30 );
		Functions\when( 'get_post' )->alias(
			static fn( int $id ) => $id === 20 ? $post20 : ( $id === 30 ? $post30 : null )
		);
		Functions\when( 'absint' )->alias( static fn( $v ): int => abs( (int) $v ) );

		$wpdb->shouldReceive( 'prepare' )->andReturnUsing(
			static fn( string $q, ...$args ): string => vsprintf( str_replace( array( '%d', '%s' ), array( '%s', "'%s'" ), $q ), $args )
		);

		// First action: move notified member 55 from team 20 -> team 30
		$wpdb->shouldReceive( 'get_row' )->once()->andReturn(
			array(
				'id'                   => 101,
				'team_post_id'         => 20,
				'scout_id'             => 3001,
				'user_id'              => 0,
				'expedition_signup_id' => 55,
				'notification_status'  => 'notified',
			)
		);
		// Second action: assign member 56 to team 30
		$wpdb->shouldReceive( 'get_var' )->twice()->andReturn( null, null );
		$wpdb->shouldReceive( 'delete' )->once()->with( 'wp_ems_team_members', array( 'id' => 101 ), array( '%d' ) )->andReturn( 1 );
		$wpdb->shouldReceive( 'insert' )->twice()->andReturn( 1 );

		$transitions = \Mockery::mock( SignupStatusTransitionService::class );
		$transitions->shouldReceive( 'on_team_member_added' )->once()->with( 30, 55, 3001 );
		$transitions->shouldReceive( 'on_team_member_added' )->once()->with( 30, 56, 3002 );

		$controller = new TeamController(
			\Mockery::mock( Expedition_Repository::class ),
			\Mockery::mock( Team_Repository::class ),
			\Mockery::mock( Team_Member_Repository::class ),
			$transitions
		);

		$emptyReq = new \WP_REST_Request();
		$emptyReq->set_body_params( array( 'actions' => array() ) );
		$emptyRes = $controller->resync_qualifier( $emptyReq );
		$this->assertInstanceOf( \WP_Error::class, $emptyRes );
		$this->assertSame( 'ems_missing_actions', $emptyRes->get_error_code() );

		$req = new \WP_REST_Request();
		$req->set_body_params(
			array(
				'actions' => array(
					array(
						'type'                 => 'move',
						'from_team_id'         => 20,
						'to_team_id'           => 30,
						'expedition_signup_id' => 55,
						'scout_id'             => 3001,
					),
					array(
						'type'                 => 'assign',
						'to_team_id'           => 30,
						'expedition_signup_id' => 56,
						'scout_id'             => 3002,
					),
				),
			)
		);

		$res = $controller->resync_qualifier( $req );
		$this->assertInstanceOf( \WP_REST_Response::class, $res );
		$this->assertSame( 200, $res->get_status() );
		$data = $res->get_data();
		$this->assertSame( 2, $data['applied_count'] );
		$this->assertSame( 0, $data['skipped_count'] );
		$this->assertSame( 1, $data['re_notify_count'] );
		$this->assertSame( array(), $data['errors'] );
	}

	public function test_list_teams_preserves_training_stage_for_training_events(): void {
		$team_post = (object) array(
			'ID'          => 90,
			'post_type'   => 'team',
			'post_status' => 'publish',
			'post_title'  => 'H-TR1-A',
			'post_parent' => 301,
		);

		Functions\when( 'get_posts' )->justReturn( array( $team_post ) );
		Functions\when( 'get_post_meta' )->alias(
			static function ( int $post_id, string $key, bool $single = false ) {
				if ( $post_id === 90 && $key === 'ems_team_code' ) {
					return 'H-TR1-A';
				}
				if ( $post_id === 301 ) {
					return match ( $key ) {
						'ems_level'      => 'silver',
						'ems_transport'  => 'hillwalking',
						'ems_type'       => 'training',
						'ems_event_code' => 'H-TR1',
						'ems_start_date' => '2027-04-10',
						default          => '',
					};
				}
				return '';
			}
		);
		Functions\when( 'get_the_title' )->justReturn( 'Hillwalking Training 1' );
		Functions\when( 'get_option' )->justReturn( array() );

		global $wpdb;
		$wpdb         = \Mockery::mock( 'wpdb' );
		$wpdb->prefix = 'wp_';
		$wpdb->shouldReceive( 'prepare' )->andReturnUsing( static fn( $q ) => $q );
		$wpdb->shouldReceive( 'get_results' )->andReturn( array() );

		$controller = new TeamController(
			\Mockery::mock( Expedition_Repository::class ),
			\Mockery::mock( Team_Repository::class ),
			\Mockery::mock( Team_Member_Repository::class )
		);

		$req = new \WP_REST_Request();
		$req->set_param( 'dofe_level', 'silver' );
		$req->set_param( 'transport_mode', 'foot' );

		$res  = $controller->list_teams( $req );
		$data = $res->get_data();

		$this->assertSame( 200, $res->get_status() );
		$this->assertCount( 1, $data );
		$this->assertSame( 'training', $data[0]['stage'] );
		$this->assertSame( 'H-TR1-A', $data[0]['team_code'] );
	}
}
