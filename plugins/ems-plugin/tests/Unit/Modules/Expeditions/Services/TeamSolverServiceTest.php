<?php
declare(strict_types=1);

namespace EMS\Tests\Unit\Modules\Expeditions\Services;

use Brain\Monkey\Functions;
use EMS\Data\Team_Repository;
use EMS\Modules\Expeditions\Services\TeamSolverService;
use EMS\Modules\Expeditions\Services\WishlistMatcherService;
use EMS\Modules\Expeditions\Services\WishlistPreferenceRepository;
use EMS\Tests\EMSTestCase;

class TeamSolverServiceTest extends EMSTestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'get_option' )->justReturn( array() );
	}

	private function makeSignup( int $id, string $first, string $last, string $level = 'silver', string $type = 'Hillwalking', string $unit = 'Lauderdale ESU', string $fa = 'none' ): array {
		return array(
			'id'                     => $id,
			'scout_id'               => 1000 + $id,
			'unit_id'                => 10,
			'unit_name'              => $unit,
			'explorer_first_name'    => $first,
			'explorer_last_name'     => $last,
			'dofe_level'             => $level,
			'expedition_preferences' => json_encode(
				array(
					'exped_type'            => $type,
					'exped_practice_dates'  => array( 'H-SP1', 'H-SP2' ),
					'exped_qualifier_dates' => array( 'H-SQ1' ),
					'exped_team_names'      => '',
				)
			),
			'first_aid_status'       => $fa,
			'first_aid_expiry'       => null,
			'osm_first_aid_level'    => null,
			'resolved_unit_name'     => $unit,
			'unit_short_code'        => 'LAU',
		);
	}

	private function mockPost( int $id, string $type, string $title, int $parent = 0 ): object {
		$p              = new \stdClass();
		$p->ID          = $id;
		$p->post_type   = $type;
		$p->post_title  = $title;
		$p->post_status = 'publish';
		$p->post_parent = $parent;
		return $p;
	}

	public function test_propose_enforces_max_teams_and_continues_practice_sequence_naming(): void {
		$signups = array();
		for ( $i = 1; $i <= 10; $i++ ) {
			$signups[] = $this->makeSignup( $i, 'Explorer', (string) $i, 'silver', 'Hillwalking', 'Lauderdale ESU', $i === 1 ? 'first-aid-yes' : 'none' );
		}

		// Expedition 101 (H-SP1, practice) has max_teams = 2 and 1 locked team H-SP1-1.
		// Expedition 102 (H-SP2, practice) has max_teams = 0 (uncapped).
		// Expedition 201 (H-SQ1, qualifier) is uncapped.
		$expPosts = array(
			$this->mockPost( 101, 'expedition', 'Silver Practice 1' ),
			$this->mockPost( 102, 'expedition', 'Silver Practice 2' ),
			$this->mockPost( 201, 'expedition', 'Silver Qualifier 1' ),
		);
		$teamPosts = array(
			$this->mockPost( 501, 'team', 'Team H-SP1-1', 101 ),
		);

		$meta = array(
			101 => array(
				'ems_event_code'  => 'H-SP1',
				'ems_level'       => 'silver',
				'ems_transport'   => 'hillwalking',
				'ems_type'        => 'practice',
				'ems_status'      => 'active',
				'_ems_max_teams'  => '2',
			),
			102 => array(
				'ems_event_code'  => 'H-SP2',
				'ems_level'       => 'silver',
				'ems_transport'   => 'hillwalking',
				'ems_type'        => 'practice',
				'ems_status'      => 'active',
				'_ems_max_teams'  => '0',
			),
			201 => array(
				'ems_event_code'  => 'H-SQ1',
				'ems_level'       => 'silver',
				'ems_transport'   => 'hillwalking',
				'ems_type'        => 'qualifying',
				'ems_status'      => 'active',
			),
			501 => array(
				'ems_team_code'   => 'H-SP1-1',
				'ems_team_number' => '1',
			),
		);

		Functions\when( 'get_posts' )->alias(
			static function ( array $args ) use ( $expPosts, $teamPosts ): array {
				if ( ( $args['post_type'] ?? '' ) === 'expedition' ) {
					return $expPosts;
				}
				if ( ( $args['post_type'] ?? '' ) === 'team' ) {
					return $teamPosts;
				}
				return array();
			}
		);
		Functions\when( 'get_post_meta' )->alias(
			static function ( int $postId, string $key, bool $single = false ) use ( $meta ) {
				return $meta[ $postId ][ $key ] ?? '';
			}
		);

		$wpdb         = \Mockery::mock( \wpdb::class );
		$wpdb->prefix = 'wp_';
		$wpdb->shouldReceive( 'prepare' )->andReturnUsing(
			static fn( string $q, ...$args ): string => vsprintf( str_replace( array( '%d', '%s' ), array( '%s', "'%s'" ), $q ), $args )
		);
		$wpdb->shouldReceive( 'get_results' )->andReturnUsing(
			static function ( string $query ) use ( $signups ): array {
				if ( str_contains( $query, 'ems_expedition_signups' ) ) {
					return $signups;
				}
				if ( str_contains( $query, 'ems_team_members' ) ) {
					return array(
						array(
							'team_post_id'        => 501,
							'expedition_signup_id' => 999,
							'notification_status' => 'notified',
						),
					);
				}
				if ( str_contains( $query, 'ems_teammate_preferences' ) ) {
					return array();
				}
				return array();
			}
		);

		$solver = new TeamSolverService( $wpdb );
		$result = $solver->propose(
			array(
				'scope'          => 'bucket',
				'dofe_level'     => 'silver',
				'transport_mode' => 'foot',
			)
		);

		// 10 explorers -> 2 teams (sizes between 4 and 7).
		$this->assertCount( 2, $result['proposed_teams'] );
		foreach ( $result['proposed_teams'] as $pt ) {
			$this->assertGreaterThanOrEqual( 4, count( $pt['members'] ) );
			$this->assertLessThanOrEqual( 7, count( $pt['members'] ) );
			$this->assertMatchesRegularExpression( '/^H-SP[12]-\d+$/', $pt['team_name'] );
		}

		// H-SP1 has 1 locked team and max_teams = 2, so total_teams on H-SP1 must not exceed 2.
		$capByCode = array();
		foreach ( $result['expedition_capacity'] as $cap ) {
			$capByCode[ $cap['event_code'] ] = $cap;
		}
		$this->assertLessThanOrEqual( 2, $capByCode['H-SP1']['total_teams'] );

		// If any proposed team was placed on H-SP1, it must be named H-SP1-2 (continuing after locked H-SP1-1).
		foreach ( $result['proposed_teams'] as $pt ) {
			if ( $pt['practice_code'] === 'H-SP1' ) {
				$this->assertSame( 'H-SP1-2', $pt['team_name'] );
			}
		}
	}

	public function test_apply_writes_strictly_draft_clears_only_drafts_preserves_notified_and_never_calls_wp_mail(): void {
		$mailCalled = false;
		Functions\when( 'wp_mail' )->alias(
			static function () use ( &$mailCalled ): bool {
				$mailCalled = true;
				return true;
			}
		);

		$teamPosts = array(
			$this->mockPost( 601, 'team', 'Team H-SP1-1', 101 ), // 100% draft -> should be cleared
			$this->mockPost( 602, 'team', 'Team H-SP1-2', 101 ), // has notified member -> MUST be preserved
		);

		$meta = array(
			101 => array( 'ems_level' => 'silver', 'ems_transport' => 'hillwalking' ),
			601 => array( 'ems_team_code' => 'H-SP1-1' ),
			602 => array( 'ems_team_code' => 'H-SP1-2' ),
		);

		Functions\when( 'get_posts' )->alias( static fn() => $teamPosts );
		Functions\when( 'get_post_meta' )->alias( static fn( int $id, string $key ) => $meta[ $id ][ $key ] ?? '' );

		$trashedIds = array();
		Functions\when( 'wp_trash_post' )->alias(
			static function ( int $id ) use ( &$trashedIds ): bool {
				$trashedIds[] = $id;
				return true;
			}
		);

		$wpdb         = \Mockery::mock( \wpdb::class );
		$wpdb->prefix = 'wp_';
		$wpdb->shouldReceive( 'prepare' )->andReturnUsing(
			static fn( string $q, ...$args ): string => vsprintf( str_replace( array( '%d', '%s' ), array( '%s', "'%s'" ), $q ), $args )
		);
		$wpdb->shouldReceive( 'get_col' )->andReturnUsing(
			static function ( string $query ): array {
				if ( str_contains( $query, '601' ) ) {
					return array( 'draft', 'draft' );
				}
				if ( str_contains( $query, '602' ) ) {
					return array( 'notified', 'draft' );
				}
				return array();
			}
		);

		$deletedTeams = array();
		$wpdb->shouldReceive( 'delete' )->andReturnUsing(
			static function ( string $table, array $where ) use ( &$deletedTeams ): int {
				$deletedTeams[] = (int) ( $where['team_post_id'] ?? 0 );
				return 1;
			}
		);

		$insertedMembers = array();
		$wpdb->shouldReceive( 'insert' )->andReturnUsing(
			static function ( string $table, array $data ) use ( &$insertedMembers ): int {
				$insertedMembers[] = $data;
				return 1;
			}
		);

		$teamRepo = \Mockery::mock( Team_Repository::class );
		$teamRepo->shouldReceive( 'create' )
			->with( 101, 'H-SP1', 'H-SP1-3' )
			->once()
			->andReturn( 701 );
		$teamRepo->shouldReceive( 'create' )
			->with( 201, 'H-SQ1', null )
			->once()
			->andReturn( 702 );

		$solver = new TeamSolverService( $wpdb, null, null, $teamRepo );
		$result = $solver->apply(
			array(
				'replace_existing_drafts' => true,
				'buckets'                 => array(
					array(
						'dofe_level'     => 'silver',
						'transport_mode' => 'foot',
					),
				),
				'proposed_teams'          => array(
					array(
						'team_name'               => 'H-SP1-3',
						'dofe_level'              => 'silver',
						'transport_mode'          => 'foot',
						'practice_expedition_id'  => 101,
						'practice_code'           => 'H-SP1',
						'qualifier_expedition_id' => 201,
						'qualifier_code'          => 'H-SQ1',
						'members'                 => array(
							array( 'expedition_signup_id' => 11, 'scout_id' => 1011 ),
							array( 'expedition_signup_id' => 12, 'scout_id' => 1012 ),
							array( 'expedition_signup_id' => 13, 'scout_id' => 1013 ),
							array( 'expedition_signup_id' => 14, 'scout_id' => 1014 ),
						),
					),
				),
			)
		);

		$this->assertFalse( $mailCalled, 'wp_mail() must NEVER be called by TeamSolverService::apply()' );
		$this->assertSame( 1, $result['cleared_draft_teams'] );
		$this->assertSame( 1, $result['preserved_notified_teams'] );
		$this->assertSame( array( 601 ), $trashedIds );
		$this->assertSame( array( 601 ), $deletedTeams );
		$this->assertSame( 2, $result['created_teams'] );
		$this->assertSame( 8, $result['created_members'] );

		foreach ( $insertedMembers as $row ) {
			$this->assertSame( 'draft', $row['notification_status'] );
		}
	}

	public function test_bucket_scoped_unknown_code_warnings_and_duplicate_code_post_title_fallback(): void {
		$silverSignups = array();
		for ( $i = 1; $i <= 4; $i++ ) {
			$silverSignups[] = $this->makeSignup( $i, 'Silver', (string) $i, 'silver', 'Hillwalking', 'Lauderdale ESU' );
		}

		$goldSignup = $this->makeSignup( 5, 'Gold', 'Explorer', 'gold', 'Hillwalking', 'Lauderdale ESU' );
		$goldSignup['expedition_preferences'] = json_encode(
			array(
				'exped_type'            => 'Hillwalking',
				'exped_practice_dates'  => array( 'H-GP2', 'G-UNKNOWN' ),
				'exped_qualifier_dates' => array( 'H-GQ1' ),
				'exped_team_names'      => '',
			)
		);
		$signups = array_merge( $silverSignups, array( $goldSignup ) );

		$expPosts = array(
			$this->mockPost( 101, 'expedition', 'H-SP1' ),
			$this->mockPost( 201, 'expedition', 'H-SQ1' ),
			$this->mockPost( 15493, 'expedition', 'H-GP1' ),
			$this->mockPost( 15494, 'expedition', 'H-GP2' ),
		);
		$meta = array(
			101   => array( 'ems_event_code' => 'H-SP1', 'ems_level' => 'silver', 'ems_transport' => 'hillwalking', 'ems_type' => 'practice', 'ems_status' => 'active' ),
			201   => array( 'ems_event_code' => 'H-SQ1', 'ems_level' => 'silver', 'ems_transport' => 'hillwalking', 'ems_type' => 'qualifying', 'ems_status' => 'active' ),
			15493 => array( 'ems_event_code' => 'H-GP1', 'ems_level' => 'gold', 'ems_transport' => 'hillwalking', 'ems_type' => 'practice', 'ems_status' => 'active' ),
			// Duplicate ems_event_code 'H-GP1' should fall back to post_title 'H-GP2'.
			15494 => array( 'ems_event_code' => 'H-GP1', 'ems_level' => 'gold', 'ems_transport' => 'hillwalking', 'ems_type' => 'practice', 'ems_status' => 'active' ),
		);

		Functions\when( 'get_posts' )->alias(
			static function ( array $args ) use ( $expPosts ): array {
				return ( $args['post_type'] ?? '' ) === 'expedition' ? $expPosts : array();
			}
		);
		Functions\when( 'get_post_meta' )->alias(
			static function ( int $postId, string $key, bool $single = false ) use ( $meta ) {
				return $meta[ $postId ][ $key ] ?? '';
			}
		);

		$wpdb         = \Mockery::mock( \wpdb::class );
		$wpdb->prefix = 'wp_';
		$wpdb->shouldReceive( 'get_results' )->andReturnUsing(
			static function ( string $query ) use ( $signups ): array {
				if ( str_contains( $query, 'ems_expedition_signups' ) ) {
					return $signups;
				}
				return array();
			}
		);

		$solver = new TeamSolverService( $wpdb );
		$result = $solver->propose(
			array(
				'scope'          => 'bucket',
				'dofe_level'     => 'silver',
				'transport_mode' => 'foot',
			)
		);

		// Gold unknown code 'G-UNKNOWN' must NOT be warned about when solving Silver.
		$joinedWarnings = implode( ' ', $result['warnings'] );
		$this->assertStringNotContainsString( 'G-UNKNOWN', $joinedWarnings );

		// Also verify full_season expedition_capacity has #15494 resolved as H-GP2.
		$full = $solver->propose( array( 'scope' => 'full_season' ) );
		$codesById = array();
		foreach ( $full['expedition_capacity'] as $cap ) {
			$codesById[ $cap['expedition_id'] ] = $cap['event_code'];
		}
		$this->assertSame( 'H-GP1', $codesById[15493] );
		$this->assertSame( 'H-GP2', $codesById[15494] );
	}

	public function test_unit_preference_bonus_and_solo_gender_penalty(): void {
		Functions\when( 'get_option' )->alias(
			static function ( string $key, $default = false ) {
				if ( $key === 'ems_explorer_genders' ) {
					return array(
						1 => 'male',
						2 => 'male',
						3 => 'male',
						4 => 'male',
						5 => 'male',
						6 => 'male',
						7 => 'female',
						8 => 'female',
					);
				}
				return $default;
			}
		);

		// 8 explorers: 6 males, 2 females (IDs 7 & 8).
		// Explorer 1 has a unit_preference for 'Tormain ESU', and explorers 2, 3, 4 are in 'Tormain ESU'.
		$signups = array(
			$this->makeSignup( 1, 'Alex', 'One', 'silver', 'Hillwalking', 'Lauderdale ESU' ),
			$this->makeSignup( 2, 'Ben', 'Two', 'silver', 'Hillwalking', 'Tormain ESU' ),
			$this->makeSignup( 3, 'Cal', 'Three', 'silver', 'Hillwalking', 'Tormain ESU' ),
			$this->makeSignup( 4, 'Dan', 'Four', 'silver', 'Hillwalking', 'Tormain ESU' ),
			$this->makeSignup( 5, 'Eli', 'Five', 'silver', 'Hillwalking', 'Lauderdale ESU' ),
			$this->makeSignup( 6, 'Fin', 'Six', 'silver', 'Hillwalking', 'Lauderdale ESU' ),
			$this->makeSignup( 7, 'Gia', 'Seven', 'silver', 'Hillwalking', 'Lauderdale ESU' ),
			$this->makeSignup( 8, 'Hana', 'Eight', 'silver', 'Hillwalking', 'Lauderdale ESU' ),
		);

		$expPosts = array(
			$this->mockPost( 101, 'expedition', 'H-SP1' ),
			$this->mockPost( 201, 'expedition', 'H-SQ1' ),
		);
		$meta = array(
			101 => array( 'ems_event_code' => 'H-SP1', 'ems_level' => 'silver', 'ems_transport' => 'hillwalking', 'ems_type' => 'practice', 'ems_status' => 'active' ),
			201 => array( 'ems_event_code' => 'H-SQ1', 'ems_level' => 'silver', 'ems_transport' => 'hillwalking', 'ems_type' => 'qualifying', 'ems_status' => 'active' ),
		);

		Functions\when( 'get_posts' )->alias(
			static function ( array $args ) use ( $expPosts ): array {
				return ( $args['post_type'] ?? '' ) === 'expedition' ? $expPosts : array();
			}
		);
		Functions\when( 'get_post_meta' )->alias(
			static function ( int $postId, string $key, bool $single = false ) use ( $meta ) {
				return $meta[ $postId ][ $key ] ?? '';
			}
		);

		$edges = array(
			array(
				'id'               => 1,
				'source_signup_id' => 1,
				'target_signup_id' => null,
				'unit_hint'        => 'Tormain ESU',
				'preference_type'  => 'prefer',
				'match_status'     => 'unit_preference',
				'confidence_score' => 90,
			),
		);

		$wpdb         = \Mockery::mock( \wpdb::class );
		$wpdb->prefix = 'wp_';
		$wpdb->shouldReceive( 'get_results' )->andReturnUsing(
			static function ( string $query ) use ( $signups, $edges ): array {
				if ( str_contains( $query, 'ems_expedition_signups' ) ) {
					return $signups;
				}
				if ( str_contains( $query, 'ems_teammate_preferences' ) ) {
					return $edges;
				}
				return array();
			}
		);

		$solver = new TeamSolverService( $wpdb );
		$result = $solver->propose(
			array(
				'scope'          => 'bucket',
				'dofe_level'     => 'silver',
				'transport_mode' => 'foot',
			)
		);

		$this->assertCount( 2, $result['proposed_teams'] );
		$this->assertSame( array(), $result['compromises']['solo_gender_teams'], 'Solver should avoid 1-girl teams' );

		// Verify gender is included on every member DTO and both females are on the same team.
		$femaleTeamCounts = array();
		foreach ( $result['proposed_teams'] as $team ) {
			$fCount = 0;
			foreach ( $team['members'] as $m ) {
				$this->assertArrayHasKey( 'gender', $m );
				if ( $m['gender'] === 'female' ) {
					++$fCount;
				}
			}
			$femaleTeamCounts[] = $fCount;
		}
		sort( $femaleTeamCounts );
		$this->assertSame( array( 0, 2 ), $femaleTeamCounts );
	}

	public function test_propose_bucket_scope_supports_multiple_levels(): void {
		\Brain\Monkey\Functions\when( 'get_posts' )->alias(
			static function ( array $args ): array {
				if ( ( $args['post_type'] ?? '' ) === 'expedition' ) {
					return array(
						(object) array( 'ID' => 301, 'post_title' => 'H-BP1' ),
						(object) array( 'ID' => 302, 'post_title' => 'H-BQ1' ),
						(object) array( 'ID' => 303, 'post_title' => 'H-SP1' ),
						(object) array( 'ID' => 304, 'post_title' => 'H-SQ1' ),
					);
				}
				return array();
			}
		);

		$meta = array(
			301 => array( 'ems_status' => 'active', 'ems_type' => 'practice', 'ems_event_code' => 'H-BP1', 'ems_level' => 'bronze', 'ems_transport' => 'hillwalking' ),
			302 => array( 'ems_status' => 'active', 'ems_type' => 'qualifying', 'ems_event_code' => 'H-BQ1', 'ems_level' => 'bronze', 'ems_transport' => 'hillwalking' ),
			303 => array( 'ems_status' => 'active', 'ems_type' => 'practice', 'ems_event_code' => 'H-SP1', 'ems_level' => 'silver', 'ems_transport' => 'hillwalking' ),
			304 => array( 'ems_status' => 'active', 'ems_type' => 'qualifying', 'ems_event_code' => 'H-SQ1', 'ems_level' => 'silver', 'ems_transport' => 'hillwalking' ),
		);
		\Brain\Monkey\Functions\when( 'get_post_meta' )->alias(
			static function ( int $id, string $key, bool $single = false ) use ( $meta ) {
				return $meta[ $id ][ $key ] ?? '';
			}
		);

		$signups = array();
		for ( $i = 1; $i <= 4; $i++ ) {
			$signups[] = array(
				'id'                     => $i,
				'scout_id'               => 500 + $i,
				'unit_id'                => 1,
				'unit_name'              => 'Unit A',
				'explorer_first_name'    => 'Bronze',
				'explorer_last_name'     => "E{$i}",
				'dofe_level'             => 'bronze',
				'first_aid_status'       => 'none',
				'osm_first_aid_level'    => 'none',
				'expedition_preferences' => wp_json_encode(
					array(
						'exped_type'            => 'Hillwalking',
						'exped_practice_dates'  => array( 'H-BP1' ),
						'exped_qualifier_dates' => array( 'H-BQ1' ),
					)
				),
			);
		}
		for ( $i = 5; $i <= 8; $i++ ) {
			$signups[] = array(
				'id'                     => $i,
				'scout_id'               => 500 + $i,
				'unit_id'                => 1,
				'unit_name'              => 'Unit A',
				'explorer_first_name'    => 'Silver',
				'explorer_last_name'     => "E{$i}",
				'dofe_level'             => 'silver',
				'first_aid_status'       => 'none',
				'osm_first_aid_level'    => 'none',
				'expedition_preferences' => wp_json_encode(
					array(
						'exped_type'            => 'Hillwalking',
						'exped_practice_dates'  => array( 'H-SP1' ),
						'exped_qualifier_dates' => array( 'H-SQ1' ),
					)
				),
			);
		}

		$wpdb         = \Mockery::mock( \wpdb::class );
		$wpdb->prefix = 'wp_';
		$wpdb->shouldReceive( 'get_results' )->andReturnUsing(
			static function ( string $query ) use ( $signups ): array {
				if ( str_contains( $query, 'ems_expedition_signups' ) ) {
					return $signups;
				}
				return array();
			}
		);

		$solver = new TeamSolverService( $wpdb );
		$result = $solver->propose(
			array(
				'scope'          => 'bucket',
				'dofe_level'     => 'bronze,silver',
				'dofe_levels'    => array( 'bronze', 'silver' ),
				'transport_mode' => 'foot',
			)
		);

		$this->assertCount( 2, $result['proposed_teams'] );
		$this->assertSame( 8, $result['stats']['total_explorers'] );
	}

	public function test_propose_prefers_same_district_and_avoids_solo_district_member(): void {
		\Brain\Monkey\Functions\when( 'get_posts' )->alias(
			static function ( array $args ): array {
				if ( ( $args['post_type'] ?? '' ) === 'expedition' ) {
					return array(
						(object) array( 'ID' => 401, 'post_title' => 'H-SP1' ),
						(object) array( 'ID' => 402, 'post_title' => 'H-SQ1' ),
					);
				}
				return array();
			}
		);

		$meta = array(
			401 => array( 'ems_status' => 'active', 'ems_type' => 'practice', 'ems_event_code' => 'H-SP1', 'ems_level' => 'silver', 'ems_transport' => 'hillwalking' ),
			402 => array( 'ems_status' => 'active', 'ems_type' => 'qualifying', 'ems_event_code' => 'H-SQ1', 'ems_level' => 'silver', 'ems_transport' => 'hillwalking' ),
		);
		\Brain\Monkey\Functions\when( 'get_post_meta' )->alias(
			static function ( int $id, string $key, bool $single = false ) use ( $meta ) {
				return $meta[ $id ][ $key ] ?? '';
			}
		);

		// 4 explorers from District A (4 different units) and 4 explorers from District B (4 different units).
		// With same_district (+3) and solo_unit_district_penalty (-30), the 2 teams of 4 should be [4 from A] and [4 from B].
		$signups = array();
		for ( $i = 1; $i <= 4; $i++ ) {
			$signups[] = array(
				'id'                     => $i,
				'scout_id'               => 600 + $i,
				'unit_id'                => $i,
				'unit_name'              => "Unit A{$i}",
				'unit_district'          => 'District Alpha',
				'explorer_first_name'    => 'Alpha',
				'explorer_last_name'     => "E{$i}",
				'dofe_level'             => 'silver',
				'first_aid_status'       => 'none',
				'osm_first_aid_level'    => 'none',
				'expedition_preferences' => wp_json_encode(
					array(
						'exped_type'            => 'Hillwalking',
						'exped_practice_dates'  => array( 'H-SP1' ),
						'exped_qualifier_dates' => array( 'H-SQ1' ),
					)
				),
			);
		}
		for ( $i = 5; $i <= 8; $i++ ) {
			$signups[] = array(
				'id'                     => $i,
				'scout_id'               => 600 + $i,
				'unit_id'                => $i,
				'unit_name'              => "Unit B{$i}",
				'unit_district'          => 'District Beta',
				'explorer_first_name'    => 'Beta',
				'explorer_last_name'     => "E{$i}",
				'dofe_level'             => 'silver',
				'first_aid_status'       => 'none',
				'osm_first_aid_level'    => 'none',
				'expedition_preferences' => wp_json_encode(
					array(
						'exped_type'            => 'Hillwalking',
						'exped_practice_dates'  => array( 'H-SP1' ),
						'exped_qualifier_dates' => array( 'H-SQ1' ),
					)
				),
			);
		}

		$wpdb         = \Mockery::mock( \wpdb::class );
		$wpdb->prefix = 'wp_';
		$wpdb->shouldReceive( 'get_results' )->andReturnUsing(
			static function ( string $query ) use ( $signups ): array {
				if ( str_contains( $query, 'ems_expedition_signups' ) ) {
					return $signups;
				}
				return array();
			}
		);

		$solver = new TeamSolverService( $wpdb );
		$result = $solver->propose(
			array(
				'scope'          => 'bucket',
				'dofe_level'     => 'silver',
				'transport_mode' => 'foot',
			)
		);

		$this->assertCount( 2, $result['proposed_teams'] );
		$teamUnitPrefixes = array();
		foreach ( $result['proposed_teams'] as $team ) {
			$prefixes = array_unique(
				array_map(
					static fn( array $m ): string => substr( (string) $m['unit_name'], 0, 6 ),
					$team['members']
				)
			);
			$this->assertCount( 1, $prefixes, 'Each team should stay within a single district when 4+4 are available' );
			$teamUnitPrefixes[] = $prefixes[0];
		}
		sort( $teamUnitPrefixes );
		$this->assertSame( array( 'Unit A', 'Unit B' ), $teamUnitPrefixes );
	}

	public function test_propose_respects_included_expedition_codes_and_records_date_conflict_pending(): void {
		$signups = array();
		for ( $i = 1; $i <= 3; $i++ ) {
			$signups[] = $this->makeSignup( $i, 'Avail', (string) $i, 'silver', 'Hillwalking', 'Lauderdale ESU' );
		}
		// Explorer 4 is ONLY available for H-SP1 (which will be unchecked).
		$exp4                           = $this->makeSignup( 4, 'Conflict', 'Explorer', 'silver', 'Hillwalking', 'Lauderdale ESU' );
		$exp4['expedition_preferences'] = wp_json_encode(
			array(
				'exped_type'            => 'Hillwalking',
				'exped_practice_dates'  => array( 'H-SP1' ),
				'exped_qualifier_dates' => array( 'H-SQ1' ),
				'exped_team_names'      => '',
			)
		);
		$signups[]                      = $exp4;

		$expPosts = array(
			$this->mockPost( 101, 'expedition', 'Silver Practice 1' ),
			$this->mockPost( 102, 'expedition', 'Silver Practice 2' ),
			$this->mockPost( 201, 'expedition', 'Silver Qualifier 1' ),
		);
		$meta     = array(
			101 => array(
				'ems_event_code' => 'H-SP1',
				'ems_level'      => 'silver',
				'ems_transport'  => 'hillwalking',
				'ems_type'       => 'practice',
				'ems_status'     => 'active',
				'ems_start_date' => '2026-05-28',
			),
			102 => array(
				'ems_event_code' => 'H-SP2',
				'ems_level'      => 'silver',
				'ems_transport'  => 'hillwalking',
				'ems_type'       => 'practice',
				'ems_status'     => 'active',
				'ems_start_date' => '2026-06-11',
			),
			201 => array(
				'ems_event_code' => 'H-SQ1',
				'ems_level'      => 'silver',
				'ems_transport'  => 'hillwalking',
				'ems_type'       => 'qualifying',
				'ems_status'     => 'active',
				'ems_start_date' => '2026-07-02',
			),
		);

		Functions\when( 'get_posts' )->alias(
			static fn( array $args ): array => ( $args['post_type'] ?? '' ) === 'expedition' ? $expPosts : array()
		);
		Functions\when( 'get_post_meta' )->alias(
			static fn( int $postId, string $key ): string => (string) ( $meta[ $postId ][ $key ] ?? '' )
		);

		$wpdb         = \Mockery::mock( \wpdb::class );
		$wpdb->prefix = 'wp_';
		$wpdb->shouldReceive( 'get_results' )->andReturnUsing(
			static fn( string $query ): array => str_contains( $query, 'ems_expedition_signups' ) ? $signups : array()
		);

		$solver = new TeamSolverService( $wpdb );
		$result = $solver->propose(
			array(
				'scope'                     => 'bucket',
				'dofe_level'                => 'silver',
				'transport_mode'            => 'foot',
				'included_expedition_codes' => array( 'H-SP2', 'H-SQ1' ),
			)
		);

		$this->assertCount( 1, $result['proposed_teams'] );
		$this->assertSame( 'H-SP2', $result['proposed_teams'][0]['practice_code'] );
		$this->assertSame( 'H-SQ1', $result['proposed_teams'][0]['qualifier_code'] );

		$capCodes = array_column( $result['expedition_capacity'], 'event_code' );
		$this->assertNotContains( 'H-SP1', $capCodes );
		$this->assertContains( 'H-SP2', $capCodes );

		$conflicts = $result['compromises']['date_conflict_pending'];
		$this->assertCount( 1, $conflicts );
		$this->assertSame( 4, $conflicts[0]['expedition_signup_id'] );
		$this->assertSame( 'Conflict Explorer', $conflicts[0]['explorer_name'] );
		$this->assertSame( 'practice', $conflicts[0]['stage'] );
		$this->assertSame( 'H-SP2', $conflicts[0]['event_code'] );
	}

	public function test_small_team_penalty_prefers_5_plus_5_and_avoids_forced_4_on_14_explorers(): void {
		$this->assertArrayHasKey( 'small_team_penalty', TeamSolverService::DEFAULT_WEIGHTS );
		$this->assertLessThan( 0, TeamSolverService::DEFAULT_WEIGHTS['small_team_penalty'] );

		$expPosts = array(
			$this->mockPost( 101, 'expedition', 'Silver Practice 1' ),
			$this->mockPost( 201, 'expedition', 'Silver Qualifier 1' ),
		);
		$meta     = array(
			101 => array( 'ems_event_code' => 'H-SP1', 'ems_level' => 'silver', 'ems_transport' => 'hillwalking', 'ems_type' => 'practice', 'ems_status' => 'active' ),
			201 => array( 'ems_event_code' => 'H-SQ1', 'ems_level' => 'silver', 'ems_transport' => 'hillwalking', 'ems_type' => 'qualifying', 'ems_status' => 'active' ),
		);

		Functions\when( 'get_posts' )->alias(
			static fn( array $args ): array => ( $args['post_type'] ?? '' ) === 'expedition' ? $expPosts : array()
		);
		Functions\when( 'get_post_meta' )->alias(
			static fn( int $postId, string $key ): string => (string) ( $meta[ $postId ][ $key ] ?? '' )
		);

		// Case A: 10 explorers from the same unit (without small_team_penalty, quadratic same_unit bonus favors 6+4 or 7+3).
		// With small_team_penalty, solver must prefer 5+5 over 6+4.
		$tenSignups = array();
		for ( $i = 1; $i <= 10; $i++ ) {
			$tenSignups[] = $this->makeSignup( $i, 'Exp', (string) $i, 'silver', 'Hillwalking', 'Same Unit ESU' );
		}

		$wpdb1         = \Mockery::mock( \wpdb::class );
		$wpdb1->prefix = 'wp_';
		$wpdb1->shouldReceive( 'get_results' )->andReturnUsing(
			static fn( string $query ): array => str_contains( $query, 'ems_expedition_signups' ) ? $tenSignups : array()
		);

		$solver1 = new TeamSolverService( $wpdb1 );
		$res10   = $solver1->propose( array( 'scope' => 'bucket', 'dofe_level' => 'silver', 'transport_mode' => 'foot' ) );
		$sizes10 = array_map( static fn( array $t ): int => count( $t['members'] ), $res10['proposed_teams'] );
		sort( $sizes10 );
		$this->assertSame( array( 5, 5 ), $sizes10, '10 uniform explorers should partition as 5+5 rather than 6+4' );

		// Case B: 14 explorers should partition as 7+7 (k=2) rather than forcing a brittle 5+5+4 (k=3).
		$fourteenSignups = array();
		for ( $i = 1; $i <= 14; $i++ ) {
			$fourteenSignups[] = $this->makeSignup( $i, 'Exp', (string) $i, 'silver', 'Hillwalking', 'Unit ' . ( $i % 2 ) );
		}

		$wpdb2         = \Mockery::mock( \wpdb::class );
		$wpdb2->prefix = 'wp_';
		$wpdb2->shouldReceive( 'get_results' )->andReturnUsing(
			static fn( string $query ): array => str_contains( $query, 'ems_expedition_signups' ) ? $fourteenSignups : array()
		);

		$solver2 = new TeamSolverService( $wpdb2 );
		$res14   = $solver2->propose( array( 'scope' => 'bucket', 'dofe_level' => 'silver', 'transport_mode' => 'foot' ) );
		$sizes14 = array_map( static fn( array $t ): int => count( $t['members'] ), $res14['proposed_teams'] );
		sort( $sizes14 );
		$this->assertSame( array( 7, 7 ), $sizes14, '14 explorers should partition as 7+7 instead of forcing a 4-person team' );
	}

	public function test_small_team_penalty_still_allows_teams_of_4_when_unavoidable_or_dates_require(): void {
		$expPosts = array(
			$this->mockPost( 101, 'expedition', 'Silver Practice 1' ),
			$this->mockPost( 102, 'expedition', 'Silver Practice 2' ),
			$this->mockPost( 201, 'expedition', 'Silver Qualifier 1' ),
		);
		$meta     = array(
			101 => array( 'ems_event_code' => 'H-SP1', 'ems_level' => 'silver', 'ems_transport' => 'hillwalking', 'ems_type' => 'practice', 'ems_status' => 'active' ),
			102 => array( 'ems_event_code' => 'H-SP2', 'ems_level' => 'silver', 'ems_transport' => 'hillwalking', 'ems_type' => 'practice', 'ems_status' => 'active' ),
			201 => array( 'ems_event_code' => 'H-SQ1', 'ems_level' => 'silver', 'ems_transport' => 'hillwalking', 'ems_type' => 'qualifying', 'ems_status' => 'active' ),
		);

		Functions\when( 'get_posts' )->alias(
			static fn( array $args ): array => ( $args['post_type'] ?? '' ) === 'expedition' ? $expPosts : array()
		);
		Functions\when( 'get_post_meta' )->alias(
			static fn( int $postId, string $key ): string => (string) ( $meta[ $postId ][ $key ] ?? '' )
		);

		// Case A: 8 explorers -> must still produce 4+4.
		$eightSignups = array();
		for ( $i = 1; $i <= 8; $i++ ) {
			$eightSignups[] = $this->makeSignup( $i, 'Exp', (string) $i );
		}
		$wpdb1         = \Mockery::mock( \wpdb::class );
		$wpdb1->prefix = 'wp_';
		$wpdb1->shouldReceive( 'get_results' )->andReturnUsing(
			static fn( string $query ): array => str_contains( $query, 'ems_expedition_signups' ) ? $eightSignups : array()
		);
		$res8   = ( new TeamSolverService( $wpdb1 ) )->propose( array( 'scope' => 'bucket', 'dofe_level' => 'silver', 'transport_mode' => 'foot' ) );
		$sizes8 = array_map( static fn( array $t ): int => count( $t['members'] ), $res8['proposed_teams'] );
		sort( $sizes8 );
		$this->assertSame( array( 4, 4 ), $sizes8 );

		// Case B: 10 explorers where 6 can ONLY do H-SP1 and 4 can ONLY do H-SP2 -> code_availability (+80) outweighs small_team_penalty (-35), so 6+4 is chosen with 0 date conflicts.
		$splitSignups = array();
		for ( $i = 1; $i <= 10; $i++ ) {
			$s                           = $this->makeSignup( $i, 'Exp', (string) $i );
			$pCodes                      = $i <= 6 ? array( 'H-SP1' ) : array( 'H-SP2' );
			$s['expedition_preferences'] = json_encode(
				array(
					'exped_type'            => 'Hillwalking',
					'exped_practice_dates'  => $pCodes,
					'exped_qualifier_dates' => array( 'H-SQ1' ),
					'exped_team_names'      => '',
				)
			);
			$splitSignups[]              = $s;
		}
		$wpdb2         = \Mockery::mock( \wpdb::class );
		$wpdb2->prefix = 'wp_';
		$wpdb2->shouldReceive( 'get_results' )->andReturnUsing(
			static fn( string $query ): array => str_contains( $query, 'ems_expedition_signups' ) ? $splitSignups : array()
		);
		$resSplit   = ( new TeamSolverService( $wpdb2 ) )->propose( array( 'scope' => 'bucket', 'dofe_level' => 'silver', 'transport_mode' => 'foot' ) );
		$sizesSplit = array_map( static fn( array $t ): int => count( $t['members'] ), $resSplit['proposed_teams'] );
		sort( $sizesSplit );
		$this->assertSame( array( 4, 6 ), $sizesSplit, 'Date availability must outweigh small_team_penalty' );
		$this->assertCount( 0, $resSplit['compromises']['date_conflict_pending'] );
	}

	public function test_propose_emits_warning_when_duplicate_active_signups_exist_in_bucket(): void {
		$expPosts = array(
			$this->mockPost( 101, 'expedition', 'Silver Practice 1' ),
			$this->mockPost( 201, 'expedition', 'Silver Qualifier 1' ),
		);
		$meta     = array(
			101 => array( 'ems_event_code' => 'H-SP1', 'ems_level' => 'silver', 'ems_transport' => 'hillwalking', 'ems_type' => 'practice', 'ems_status' => 'active' ),
			201 => array( 'ems_event_code' => 'H-SQ1', 'ems_level' => 'silver', 'ems_transport' => 'hillwalking', 'ems_type' => 'qualifying', 'ems_status' => 'active' ),
		);
		Functions\when( 'get_posts' )->alias(
			static fn( array $args ): array => ( $args['post_type'] ?? '' ) === 'expedition' ? $expPosts : array()
		);
		Functions\when( 'get_post_meta' )->alias(
			static fn( int $postId, string $key ): string => (string) ( $meta[ $postId ][ $key ] ?? '' )
		);

		$dupA = $this->makeSignup( 11, 'Alice', 'Smith' );
		$dupB = $this->makeSignup( 14, 'Alice', 'Smith' );
		$dupB['scout_id'] = $dupA['scout_id']; // Same scout_id!
		$signups = array(
			$dupA,
			$dupB,
			$this->makeSignup( 12, 'Ben', 'Jones' ),
			$this->makeSignup( 13, 'Cara', 'Lee' ),
		);

		$wpdb         = \Mockery::mock( \wpdb::class );
		$wpdb->prefix = 'wp_';
		$wpdb->shouldReceive( 'get_results' )->andReturnUsing(
			static fn( string $query ): array => str_contains( $query, 'ems_expedition_signups' ) ? $signups : array()
		);

		$result = ( new TeamSolverService( $wpdb ) )->propose(
			array( 'scope' => 'bucket', 'dofe_level' => 'silver', 'transport_mode' => 'foot' )
		);

		$warningJoined = implode( "\n", $result['warnings'] );
		$this->assertStringContainsString( 'Duplicate active expedition sign-ups detected for Alice Smith (#11, #14)', $warningJoined );
	}
}
