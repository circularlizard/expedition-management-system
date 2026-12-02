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
}
