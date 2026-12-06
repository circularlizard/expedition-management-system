<?php
declare(strict_types=1);

namespace EMS\Tests\Unit\Modules\Expeditions\Rest;

use Brain\Monkey\Functions;
use EMS\Data\Expedition_Repository;
use EMS\Data\Team_Member_Repository;
use EMS\Data\Team_Repository;
use EMS\Modules\Expeditions\Rest\TeamController;
use EMS\Modules\Expeditions\Services\TeamReportService;
use EMS\Modules\Signups\Services\SignupStatusTransitionService;
use EMS\Tests\EMSTestCase;

class TeamControllerReportAndSwapTest extends EMSTestCase {

	private function mockTeamPost( int $id ): object {
		$p              = new \stdClass();
		$p->ID          = $id;
		$p->post_type   = 'team';
		$p->post_status = 'publish';
		return $p;
	}

	public function test_get_conflict_solutions_returns_summary_and_conflicts(): void {
		$reportService = \Mockery::mock( TeamReportService::class );
		$reportService->shouldReceive( 'build_report_data' )
			->once()
			->with( array( 'silver' ), 'hillwalking' )
			->andReturn(
				array(
					'scope'            => array( 'level_label' => 'Silver', 'transport_label' => 'Hillwalking' ),
					'conflict_summary' => array( 'total_conflicts' => 1, 'solvable_count' => 1 ),
					'conflicts'        => array( array( 'conflict_id' => 'practice_101_10' ) ),
				)
			);

		$controller = new TeamController(
			\Mockery::mock( Expedition_Repository::class ),
			\Mockery::mock( Team_Repository::class ),
			\Mockery::mock( Team_Member_Repository::class ),
			null,
			null,
			null,
			null,
			$reportService
		);

		$req = new \WP_REST_Request();
		$req->set_param( 'dofe_level', 'silver' );
		$req->set_param( 'transport_mode', 'hillwalking' );

		$res = $controller->get_conflict_solutions( $req );
		$this->assertInstanceOf( \WP_REST_Response::class, $res );
		$this->assertSame( 200, $res->get_status() );
		$data = $res->get_data();
		$this->assertSame( 1, $data['summary']['total_conflicts'] );
		$this->assertCount( 1, $data['conflicts'] );
	}

	public function test_swap_team_members_atomically_swaps_and_updates_notification_status(): void {
		global $wpdb;
		$wpdb         = \Mockery::mock( \wpdb::class );
		$wpdb->prefix = 'wp_';

		$post101 = $this->mockTeamPost( 101 );
		$post102 = $this->mockTeamPost( 102 );
		Functions\when( 'get_post' )->alias(
			static fn( int $id ) => $id === 101 ? $post101 : ( $id === 102 ? $post102 : null )
		);
		Functions\when( 'absint' )->alias( static fn( $v ): int => abs( (int) $v ) );

		$wpdb->shouldReceive( 'prepare' )->andReturnUsing(
			static fn( string $q, ...$args ): string => vsprintf( str_replace( array( '%d', '%s' ), array( '%s', "'%s'" ), $q ), $args )
		);

		$wpdb->shouldReceive( 'get_row' )->twice()->andReturn(
			array(
				'id'                   => 501,
				'team_post_id'         => 101,
				'scout_id'             => 3010,
				'user_id'              => 0,
				'expedition_signup_id' => 10,
				'notification_status'  => 'notified',
			),
			array(
				'id'                   => 502,
				'team_post_id'         => 102,
				'scout_id'             => 3020,
				'user_id'              => 0,
				'expedition_signup_id' => 20,
				'notification_status'  => 'draft',
			)
		);

		$wpdb->shouldReceive( 'delete' )->once()->with( 'wp_ems_team_members', array( 'id' => 501 ), array( '%d' ) )->andReturn( 1 );
		$wpdb->shouldReceive( 'delete' )->once()->with( 'wp_ems_team_members', array( 'id' => 502 ), array( '%d' ) )->andReturn( 1 );

		$inserts = array();
		$wpdb->shouldReceive( 'insert' )->twice()->andReturnUsing(
			static function ( string $table, array $data ) use ( &$inserts ): int {
				$inserts[] = $data;
				return 1;
			}
		);

		$transitions = \Mockery::mock( SignupStatusTransitionService::class );
		$transitions->shouldReceive( 'on_team_member_added' )->once()->with( 102, 10, 3010 );
		$transitions->shouldReceive( 'on_team_member_added' )->once()->with( 101, 20, 3020 );

		$controller = new TeamController(
			\Mockery::mock( Expedition_Repository::class ),
			\Mockery::mock( Team_Repository::class ),
			\Mockery::mock( Team_Member_Repository::class ),
			$transitions
		);

		$req = new \WP_REST_Request();
		$req->set_body_params(
			array(
				'team_a_id'          => 101,
				'member_a_signup_id' => 10,
				'team_b_id'          => 102,
				'member_b_signup_id' => 20,
			)
		);

		$res = $controller->swap_team_members( $req );
		$this->assertInstanceOf( \WP_REST_Response::class, $res );
		$this->assertSame( 200, $res->get_status() );
		$data = $res->get_data();
		$this->assertTrue( $data['swapped'] );
		$this->assertSame( 're_notify_needed', $data['member_a_notification_status'] );
		$this->assertSame( 'draft', $data['member_b_notification_status'] );
		$this->assertSame( 102, $inserts[0]['team_post_id'] );
		$this->assertSame( 're_notify_needed', $inserts[0]['notification_status'] );
		$this->assertSame( 101, $inserts[1]['team_post_id'] );
		$this->assertSame( 'draft', $inserts[1]['notification_status'] );
	}

	public function test_swap_team_members_rejects_same_team(): void {
		Functions\when( 'absint' )->alias( static fn( $v ): int => abs( (int) $v ) );

		$controller = new TeamController(
			\Mockery::mock( Expedition_Repository::class ),
			\Mockery::mock( Team_Repository::class ),
			\Mockery::mock( Team_Member_Repository::class )
		);

		$req = new \WP_REST_Request();
		$req->set_body_params(
			array(
				'team_a_id'          => 101,
				'member_a_signup_id' => 10,
				'team_b_id'          => 101,
				'member_b_signup_id' => 20,
			)
		);

		$res = $controller->swap_team_members( $req );
		$this->assertInstanceOf( \WP_Error::class, $res );
		$this->assertSame( 'ems_same_team', $res->get_error_code() );
	}
}
