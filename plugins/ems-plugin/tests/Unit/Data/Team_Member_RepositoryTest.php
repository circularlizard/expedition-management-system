<?php
namespace EMS\Tests\Unit\Data;

use EMS\Data\Team_Member_Repository;
use EMS\Data\Team_Repository;
use EMS\Tests\EMSTestCase;
use Brain\Monkey\Functions;

class Team_Member_RepositoryTest extends EMSTestCase {
    protected function setUp(): void {
        parent::setUp();
        if ( ! defined( 'ARRAY_A' ) ) {
            define( 'ARRAY_A', 2 );
        }
    }


    private function mock_wpdb(): \Mockery\MockInterface {
        $wpdb = \Mockery::mock( 'stdClass' );
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive( 'prepare' )->andReturnUsing(
            static function ( $q, ...$args ) {
                $i = 0;
                return preg_replace_callback( '/%d/', static function () use ( &$args, &$i ) { return $args[$i++] ?? 0; }, $q );
            }
        );
        return $wpdb;
    }

    public function test_assign_explorer_to_team(): void {
        $wpdb = $this->mock_wpdb();
        $wpdb->insert_id = 1;
        $wpdb->shouldReceive( 'get_var' )->andReturn( null );
        $wpdb->shouldReceive( 'insert' )->andReturn( 1 );

        Functions\when( 'current_time' )->justReturn( '2026-06-13 12:00:00' );

        $repo = new Team_Member_Repository( $wpdb );
        $id = $repo->assign( 20, 50, 1 );

        $this->assertEquals( 1, $id );
    }

    public function test_prevents_duplicate_assignment(): void {
        $wpdb = $this->mock_wpdb();
        $wpdb->shouldReceive( 'get_var' )->andReturn( 1 );

        $repo = new Team_Member_Repository( $wpdb );

        $this->expectException( \InvalidArgumentException::class );
        $this->expectExceptionMessageMatches( '/already assigned/i' );

        $repo->assign( 20, 50, 1 );
    }

    public function test_list_by_team(): void {
        $wpdb = $this->mock_wpdb();
        $wpdb->shouldReceive( 'get_results' )->andReturn( [
            [ 'id' => 1, 'user_id' => 50, 'added_by' => 1, 'added_at' => '2026-06-13 12:00:00' ],
            [ 'id' => 2, 'user_id' => 51, 'added_by' => 1, 'added_at' => '2026-06-13 12:01:00' ],
        ] );

        $repo = new Team_Member_Repository( $wpdb );
        $members = $repo->list_by_team( 20 );

        $this->assertCount( 2, $members );
    }

    public function test_list_by_expedition(): void {
        Functions\when( 'get_posts' )->justReturn( [ 20, 21 ] );

        $wpdb = $this->mock_wpdb();
        $wpdb->shouldReceive( 'get_results' )->andReturn( [
            [ 'id' => 1, 'team_post_id' => 20, 'user_id' => 50 ],
            [ 'id' => 2, 'team_post_id' => 21, 'user_id' => 51 ],
        ] );

        $repo = new Team_Member_Repository( $wpdb );
        $members = $repo->list_by_expedition( 10 );

        $this->assertCount( 2, $members );
    }

    public function test_list_unassigned_for_expedition(): void {
        Functions\when( 'get_posts' )->justReturn( [ 20 ] );
        Functions\when( 'get_users' )->alias(
            static function ( $args ) {
                return [
                    50 => (object) [ 'ID' => 50 ],
                    51 => (object) [ 'ID' => 51 ],
                ];
            }
        );
        Functions\when( 'get_user_meta' )->justReturn( '' );

        $wpdb = $this->mock_wpdb();
        $wpdb->shouldReceive( 'get_row' )->andReturn( null );

        $repo = new Team_Member_Repository( $wpdb );
        $unassigned = $repo->list_unassigned( 10 );

        $this->assertCount( 2, $unassigned );
    }

    public function test_list_unassigned_excludes_assigned_users(): void {
        Functions\when( 'get_posts' )->justReturn( [ 20 ] );
        Functions\when( 'get_users' )->alias(
            static function ( $args ) {
                return [
                    50 => (object) [ 'ID' => 50 ],
                    51 => (object) [ 'ID' => 51 ],
                ];
            }
        );
        Functions\when( 'get_user_meta' )->justReturn( '' );

        $wpdb = $this->mock_wpdb();
        $wpdb->shouldReceive( 'get_row' )
            ->with( \Mockery::on( static function ( $q ) { return strpos( $q, 'user_id = 50' ) !== false; } ) )
            ->andReturn( (object) [ 'id' => 1 ] )
            ->once();
        $wpdb->shouldReceive( 'get_row' )
            ->with( \Mockery::on( static function ( $q ) { return strpos( $q, 'user_id = 51' ) !== false; } ) )
            ->andReturn( null )
            ->once();

        $repo = new Team_Member_Repository( $wpdb );
        $unassigned = $repo->list_unassigned( 10 );

        $this->assertCount( 1, $unassigned );
        $this->assertEquals( 51, $unassigned[0]['ID'] );
    }

    public function test_remove_deletes_team_when_last_member_removed(): void {
        $wpdb = $this->mock_wpdb();
        // Deletion query succeeds with 1 row deleted
        $wpdb->shouldReceive( 'query' )->once()->andReturn( 1 );
        // list_by_team query returns empty array
        $wpdb->shouldReceive( 'get_results' )->once()->andReturn( [] );

        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key, $single ) {
                if ( $key === 'ems_team_code' ) {
                    return 'H-SP1-1';
                }
                return '';
            }
        );

        $team_repo = \Mockery::mock( Team_Repository::class );
        $team_repo->shouldReceive( 'delete' )->with( 20 )->once()->andReturn( true );

        $repo = new Team_Member_Repository( $wpdb, $team_repo );
        $result = $repo->remove( 20, 1001 );

        $this->assertTrue( $result );
    }

    public function test_remove_does_not_delete_team_when_remaining_members_exist(): void {
        $wpdb = $this->mock_wpdb();
        $wpdb->shouldReceive( 'query' )->once()->andReturn( 1 );
        // list_by_team returns remaining member
        $wpdb->shouldReceive( 'get_results' )->once()->andReturn( [
            [ 'id' => 2, 'team_post_id' => 20, 'scout_id' => 1002, 'user_id' => 0, 'added_by' => 1, 'added_at' => '2026-06-13 12:00:00' ],
        ] );

        $team_repo = \Mockery::mock( Team_Repository::class );
        $team_repo->shouldNotReceive( 'delete' );

        $repo = new Team_Member_Repository( $wpdb, $team_repo );
        $result = $repo->remove( 20, 1001 );

        $this->assertTrue( $result );
    }

    public function test_remove_does_not_delete_unallocated_team_when_empty(): void {
        $wpdb = $this->mock_wpdb();
        $wpdb->shouldReceive( 'query' )->once()->andReturn( 1 );
        $wpdb->shouldReceive( 'get_results' )->once()->andReturn( [] );

        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key, $single ) {
                if ( $key === 'ems_team_code' ) {
                    return 'UNALLOCATED';
                }
                return '';
            }
        );

        $team_repo = \Mockery::mock( Team_Repository::class );
        $team_repo->shouldNotReceive( 'delete' );

        $repo = new Team_Member_Repository( $wpdb, $team_repo );
        $result = $repo->remove( 20, 1001 );

        $this->assertTrue( $result );
    }

    public function test_remove_returns_false_when_deletion_fails(): void {
        $wpdb = $this->mock_wpdb();
        $wpdb->shouldReceive( 'query' )->once()->andReturn( 0 );

        $team_repo = \Mockery::mock( Team_Repository::class );
        $team_repo->shouldNotReceive( 'delete' );

        $repo = new Team_Member_Repository( $wpdb, $team_repo );
        $result = $repo->remove( 20, 1001 );

        $this->assertFalse( $result );
    }

    public function test_remove_guards_against_scout_id_zero(): void {
        $wpdb = $this->mock_wpdb();
        $wpdb->shouldNotReceive( 'query' );

        $team_repo = \Mockery::mock( Team_Repository::class );
        $repo      = new Team_Member_Repository( $wpdb, $team_repo );

        $this->assertFalse( $repo->remove( 20, 0 ) );
    }

    public function test_assign_rejects_zero_scout_id_without_expedition_signup_id(): void {
        $wpdb      = $this->mock_wpdb();
        $team_repo = \Mockery::mock( Team_Repository::class );
        $repo      = new Team_Member_Repository( $wpdb, $team_repo );

        $this->expectException( \InvalidArgumentException::class );
        $repo->assign( 20, 0, 1 );
    }

    public function test_assign_supports_unmatched_explorer_with_expedition_signup_id(): void {
        $wpdb = $this->mock_wpdb();
        $wpdb->shouldReceive( 'get_var' )->once()->andReturn( null );
        $wpdb->shouldReceive( 'insert' )->once()->with(
            'wp_ems_team_members',
            \Mockery::on( static fn( array $d ) => $d['team_post_id'] === 20 && $d['scout_id'] === 0 && $d['expedition_signup_id'] === 99 ),
            \Mockery::type( 'array' )
        )->andReturn( 1 );
        $wpdb->insert_id = 42;

        $team_repo = \Mockery::mock( Team_Repository::class );
        $repo      = new Team_Member_Repository( $wpdb, $team_repo );

        $this->assertSame( 42, $repo->assign( 20, 0, 1, 0, 99 ) );
    }
}
