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

class TeamControllerBulkTest extends EMSTestCase {

	public function test_bulk_copy_teams_supports_per_team_targets_and_strictly_sets_draft_status(): void {
		global $wpdb;
		$wpdb         = \Mockery::mock( \wpdb::class );
		$wpdb->prefix = 'wp_';

		Functions\when( 'absint' )->alias( static fn( $v ): int => abs( (int) $v ) );
		Functions\when( 'get_post_meta' )->alias(
			static fn( int $post_id ): string => $post_id === 501 ? 'H-SQ1-1' : 'H-SQ2-1'
		);
		Functions\when( 'get_the_title' )->justReturn( 'Copied Team' );

		$wpdb->shouldReceive( 'prepare' )->andReturnUsing(
			static fn( string $q, ...$args ): string => vsprintf( str_replace( array( '%d', '%s' ), array( '%s', "'%s'" ), $q ), $args )
		);

		$wpdb->shouldReceive( 'get_results' )->twice()->andReturn(
			array(
				array( 'scout_id' => 3001, 'user_id' => 0, 'expedition_signup_id' => 61 ),
				array( 'scout_id' => 3002, 'user_id' => 0, 'expedition_signup_id' => 62 ),
			),
			array(
				array( 'scout_id' => 3003, 'user_id' => 0, 'expedition_signup_id' => 63 ),
			)
		);

		$insertedStatuses = array();
		$wpdb->shouldReceive( 'insert' )->times( 3 )->andReturnUsing(
			static function ( string $table, array $data ) use ( &$insertedStatuses ): int {
				$insertedStatuses[] = $data['notification_status'] ?? null;
				return 1;
			}
		);

		$expeditions = \Mockery::mock( Expedition_Repository::class );
		$expeditions->shouldReceive( 'get_by_id' )->with( 201 )->once()->andReturn(
			array( 'ID' => 201, 'ems_event_code' => 'H-SQ1' )
		);
		$expeditions->shouldReceive( 'get_by_id' )->with( 202 )->once()->andReturn(
			array( 'ID' => 202, 'ems_event_code' => 'H-SQ2' )
		);

		$teams = \Mockery::mock( Team_Repository::class );
		$teams->shouldReceive( 'create' )->with( 201, 'H-SQ1', null )->once()->andReturn( 501 );
		$teams->shouldReceive( 'create' )->with( 202, 'H-SQ2', null )->once()->andReturn( 502 );

		$transitions = \Mockery::mock( SignupStatusTransitionService::class );
		$transitions->shouldReceive( 'on_team_member_added' )->times( 3 );

		$controller = new TeamController(
			$expeditions,
			$teams,
			\Mockery::mock( Team_Member_Repository::class ),
			$transitions
		);

		$req = new \WP_REST_Request();
		$req->set_body_params(
			array(
				'items' => array(
					array( 'source_team_id' => 11, 'target_expedition_id' => 201 ),
					array( 'source_team_id' => 12, 'target_expedition_id' => 202 ),
				),
			)
		);

		$res = $controller->bulk_copy_teams( $req );
		$this->assertInstanceOf( \WP_REST_Response::class, $res );
		$this->assertSame( 201, $res->get_status() );

		$data = $res->get_data();
		$this->assertSame( 2, $data['created_count'] );
		$this->assertSame( 3, $data['total_members_copied'] );
		$this->assertSame( 0, $data['failed_count'] );
		$this->assertSame( array( 'draft', 'draft', 'draft' ), $insertedStatuses );
	}

	public function test_bulk_move_teams_with_draft_only_skips_teams_with_notified_members(): void {
		global $wpdb;
		$wpdb         = \Mockery::mock( \wpdb::class );
		$wpdb->prefix = 'wp_';

		Functions\when( 'absint' )->alias( static fn( $v ): int => abs( (int) $v ) );

		$wpdb->shouldReceive( 'prepare' )->andReturnUsing(
			static fn( string $q, ...$args ): string => vsprintf( str_replace( array( '%d', '%s' ), array( '%s', "'%s'" ), $q ), $args )
		);

		// First team (11) is draft-only (0 notified); second team (12) has 2 notified members.
		$wpdb->shouldReceive( 'get_var' )->andReturn( '0', '0', '2' );
		$wpdb->shouldReceive( 'query' )->once()->andReturn( 0 );

		$expeditions = \Mockery::mock( Expedition_Repository::class );
		$expeditions->shouldReceive( 'get_by_id' )->with( 101 )->twice()->andReturn(
			array( 'ID' => 101, 'ems_type' => 'practice', 'ems_level' => 'silver', 'ems_transport' => 'hillwalking', 'ems_event_code' => 'H-SP1' )
		);
		$expeditions->shouldReceive( 'get_by_id' )->with( 102 )->twice()->andReturn(
			array( 'ID' => 102, 'ems_type' => 'practice', 'ems_level' => 'silver', 'ems_transport' => 'hillwalking', 'ems_event_code' => 'H-SP2' )
		);

		$teams = \Mockery::mock( Team_Repository::class );
		$teams->shouldReceive( 'get_by_id' )->with( 11 )->twice()->andReturn(
			array( 'ID' => 11, 'event_id' => 101, 'ems_team_code' => 'H-SP1-1' ),
			array( 'ID' => 11, 'event_id' => 102, 'ems_team_code' => 'H-SP2-1' )
		);
		$teams->shouldReceive( 'get_by_id' )->with( 12 )->once()->andReturn(
			array( 'ID' => 12, 'event_id' => 101, 'ems_team_code' => 'H-SP1-2' )
		);
		$teams->shouldReceive( 'move' )->with( 11, 102, 'H-SP2' )->once();

		$controller = new TeamController(
			$expeditions,
			$teams,
			\Mockery::mock( Team_Member_Repository::class ),
			\Mockery::mock( SignupStatusTransitionService::class )
		);

		$req = new \WP_REST_Request();
		$req->set_body_params(
			array(
				'team_ids'        => array( 11, 12 ),
				'target_event_id' => 102,
				'draft_only'      => true,
			)
		);

		$res = $controller->bulk_move_teams( $req );
		$this->assertInstanceOf( \WP_REST_Response::class, $res );
		$this->assertSame( 200, $res->get_status() );

		$data = $res->get_data();
		$this->assertSame( 1, $data['moved_count'] );
		$this->assertSame( 1, $data['skipped_count'] );
		$this->assertSame( 0, $data['failed_count'] );
		$this->assertSame( 12, $data['skipped'][0]['team_post_id'] );
		$this->assertSame( 'notified_members', $data['skipped'][0]['reason'] );
	}

	public function test_bulk_move_teams_validates_required_fields(): void {
		$controller = new TeamController(
			\Mockery::mock( Expedition_Repository::class ),
			\Mockery::mock( Team_Repository::class ),
			\Mockery::mock( Team_Member_Repository::class ),
			\Mockery::mock( SignupStatusTransitionService::class )
		);

		$req = new \WP_REST_Request();
		$req->set_body_params( array( 'team_ids' => array(), 'target_event_id' => 0 ) );

		$res = $controller->bulk_move_teams( $req );
		$this->assertInstanceOf( \WP_Error::class, $res );
		$this->assertSame( 'ems_invalid_request', $res->get_error_code() );
	}
}
