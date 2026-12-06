<?php
declare(strict_types=1);

namespace EMS\Tests\Unit\Modules\Expeditions\Services;

use EMS\Modules\Expeditions\Services\DateConflictResolutionService;
use EMS\Tests\EMSTestCase;

class DateConflictResolutionServiceTest extends EMSTestCase {

	/**
	 * @param array<string, mixed> $overrides
	 * @return array<string, mixed>
	 */
	private function makeMember( int $signupId, string $first, string $last, array $overrides = array() ): array {
		return array_merge(
			array(
				'expedition_signup_id'     => $signupId,
				'scout_id'                 => 30000 + $signupId,
				'first_name'               => $first,
				'last_name'                => $last,
				'unit_name'                => 'Pentland ESU',
				'has_valid_first_aid'      => false,
				'notification_status'      => 'draft',
				'offer_status'             => 'pending',
				'practice_avail'           => array( 'H-SP1', 'H-SP2' ),
				'qualifier_avail'          => array( 'H-SQ1', 'H-SQ2' ),
				'is_available_for_assigned' => true,
				'is_split'                 => false,
				'other_stage_team_id'      => null,
				'other_stage_team_code'    => null,
				'paired_partner_team_id'   => null,
				'paired_partner_team_code' => null,
				'paired_partner_event_code' => null,
			),
			$overrides
		);
	}

	/**
	 * @param array<int, array<string, mixed>> $members
	 * @param array<string, mixed> $overrides
	 * @return array<string, mixed>
	 */
	private function makeTeam( int $id, string $name, string $eventCode, string $stage, array $members, array $overrides = array() ): array {
		return array_merge(
			array(
				'team_post_id'    => $id,
				'name'            => $name,
				'expedition_id'   => 500 + $id,
				'expedition_code' => $eventCode,
				'start_date'      => '2026-04-10',
				'stage'           => $stage,
				'dofe_level'      => 'silver',
				'transport_mode'  => 'foot',
				'members'         => $members,
			),
			$overrides
		);
	}

	public function test_proposes_direct_move_for_unavailable_member_when_target_has_capacity(): void {
		$ben = $this->makeMember( 10, 'Ben', 'Jones', array(
			'practice_avail'            => array( 'H-SP2' ),
			'is_available_for_assigned' => false,
		) );

		$team1 = $this->makeTeam( 101, 'H-SP1-1', 'H-SP1', 'practice', array(
			$ben,
			$this->makeMember( 11, 'A', 'One', array( 'has_valid_first_aid' => true ) ),
			$this->makeMember( 12, 'B', 'Two', array( 'has_valid_first_aid' => true ) ),
			$this->makeMember( 13, 'C', 'Three' ),
			$this->makeMember( 14, 'D', 'Four' ),
		) );

		$team2 = $this->makeTeam( 102, 'H-SP2-1', 'H-SP2', 'practice', array(
			$this->makeMember( 21, 'E', 'Five', array( 'has_valid_first_aid' => true ) ),
			$this->makeMember( 22, 'F', 'Six', array( 'has_valid_first_aid' => true ) ),
			$this->makeMember( 23, 'G', 'Seven' ),
			$this->makeMember( 24, 'H', 'Eight' ),
			$this->makeMember( 25, 'I', 'Nine' ),
		) );

		$service = new DateConflictResolutionService();
		$result  = $service->analyze( array( $team1, $team2 ) );

		$this->assertSame( 1, $result['summary']['total_conflicts'] );
		$this->assertSame( 1, $result['summary']['unavailable_count'] );
		$this->assertSame( 1, $result['summary']['solvable_count'] );

		$conflict = $result['conflicts'][0];
		$this->assertSame( 'unavailable', $conflict['conflict_type'] );
		$this->assertSame( 10, $conflict['expedition_signup_id'] );
		$this->assertNotEmpty( $conflict['proposals'] );

		$top = $conflict['proposals'][0];
		$this->assertSame( 'move', $top['type'] );
		$this->assertSame( 101, $top['action_payload']['from_team_id'] );
		$this->assertSame( 102, $top['action_payload']['to_team_id'] );
		$this->assertSame( 10, $top['action_payload']['member_a_signup_id'] );
		$this->assertEmpty( $top['warnings'] );
	}

	public function test_proposes_swap_when_target_team_is_full_at_seven_members(): void {
		$ben = $this->makeMember( 10, 'Ben', 'Jones', array(
			'practice_avail'            => array( 'H-SP2' ),
			'is_available_for_assigned' => false,
		) );

		$team1 = $this->makeTeam( 101, 'H-SP1-1', 'H-SP1', 'practice', array(
			$ben,
			$this->makeMember( 11, 'A', 'One', array( 'has_valid_first_aid' => true ) ),
			$this->makeMember( 12, 'B', 'Two', array( 'has_valid_first_aid' => true ) ),
			$this->makeMember( 13, 'C', 'Three' ),
		) );

		$eve = $this->makeMember( 20, 'Eve', 'Scott', array(
			'practice_avail' => array( 'H-SP1', 'H-SP2' ),
		) );

		$team2 = $this->makeTeam( 102, 'H-SP2-1', 'H-SP2', 'practice', array(
			$eve,
			$this->makeMember( 21, 'E', 'Five', array( 'has_valid_first_aid' => true ) ),
			$this->makeMember( 22, 'F', 'Six', array( 'has_valid_first_aid' => true ) ),
			$this->makeMember( 23, 'G', 'Seven', array( 'practice_avail' => array( 'H-SP2' ) ) ),
			$this->makeMember( 24, 'H', 'Eight', array( 'practice_avail' => array( 'H-SP2' ) ) ),
			$this->makeMember( 25, 'I', 'Nine', array( 'practice_avail' => array( 'H-SP2' ) ) ),
			$this->makeMember( 26, 'J', 'Ten', array( 'practice_avail' => array( 'H-SP2' ) ) ),
		) );

		$service = new DateConflictResolutionService();
		$result  = $service->analyze( array( $team1, $team2 ) );

		$conflict = $result['conflicts'][0];
		$this->assertNotEmpty( $conflict['proposals'] );

		$top = $conflict['proposals'][0];
		$this->assertSame( 'swap', $top['type'] );
		$this->assertSame( 101, $top['action_payload']['from_team_id'] );
		$this->assertSame( 102, $top['action_payload']['to_team_id'] );
		$this->assertSame( 10, $top['action_payload']['member_a_signup_id'] );
		$this->assertSame( 20, $top['action_payload']['member_b_signup_id'] );
		$this->assertSame( 'Eve Scott', $top['action_payload']['member_b_name'] );
	}

	public function test_never_proposes_move_or_swap_violating_avoid_edge(): void {
		$ben = $this->makeMember( 10, 'Ben', 'Jones', array(
			'practice_avail'            => array( 'H-SP2' ),
			'is_available_for_assigned' => false,
		) );

		$team1 = $this->makeTeam( 101, 'H-SP1-1', 'H-SP1', 'practice', array(
			$ben,
			$this->makeMember( 11, 'A', 'One', array( 'has_valid_first_aid' => true ) ),
			$this->makeMember( 12, 'B', 'Two', array( 'has_valid_first_aid' => true ) ),
			$this->makeMember( 13, 'C', 'Three' ),
			$this->makeMember( 14, 'D', 'Four' ),
		) );

		$frank = $this->makeMember( 21, 'Frank', 'Hill', array(
			'practice_avail' => array( 'H-SP2' ),
		) );

		$team2 = $this->makeTeam( 102, 'H-SP2-1', 'H-SP2', 'practice', array(
			$frank,
			$this->makeMember( 22, 'F', 'Six', array( 'has_valid_first_aid' => true ) ),
			$this->makeMember( 23, 'G', 'Seven', array( 'has_valid_first_aid' => true ) ),
			$this->makeMember( 24, 'H', 'Eight' ),
		) );

		$avoidEdges = array(
			10 => array( 21 ),
			21 => array( 10 ),
		);

		$service = new DateConflictResolutionService();
		$result  = $service->analyze( array( $team1, $team2 ), $avoidEdges );

		$this->assertSame( 1, $result['summary']['total_conflicts'] );
		$this->assertSame( 0, $result['summary']['solvable_count'] );
		$this->assertEmpty( $result['conflicts'][0]['proposals'] );
	}

	public function test_proposes_assign_to_partner_for_unallocated_split_date_member(): void {
		$alice = $this->makeMember( 30, 'Alice', 'Smith', array(
			'practice_avail'            => array( 'H-SP1' ),
			'qualifier_avail'           => array( 'H-SQ1', 'H-SQ2' ),
			'is_available_for_assigned' => true,
			'is_split'                  => true,
			'other_stage_team_id'       => null,
			'other_stage_team_code'     => null,
			'paired_partner_team_id'    => 201,
			'paired_partner_team_code'  => 'H-SQ1-1',
			'paired_partner_event_code' => 'H-SQ1',
		) );

		$practiceTeam = $this->makeTeam( 101, 'H-SP1-1', 'H-SP1', 'practice', array(
			$alice,
			$this->makeMember( 31, 'A', 'One', array( 'has_valid_first_aid' => true ) ),
			$this->makeMember( 32, 'B', 'Two', array( 'has_valid_first_aid' => true ) ),
			$this->makeMember( 33, 'C', 'Three' ),
		) );

		$qualTeam = $this->makeTeam( 201, 'H-SQ1-1', 'H-SQ1', 'qualifier', array(
			$this->makeMember( 31, 'A', 'One', array( 'has_valid_first_aid' => true ) ),
			$this->makeMember( 32, 'B', 'Two', array( 'has_valid_first_aid' => true ) ),
			$this->makeMember( 33, 'C', 'Three' ),
			$this->makeMember( 34, 'D', 'Four' ),
		) );

		$service = new DateConflictResolutionService();
		$result  = $service->analyze( array( $practiceTeam, $qualTeam ) );

		$this->assertSame( 1, $result['summary']['split_date_count'] );
		$this->assertSame( 1, $result['summary']['solvable_count'] );

		$top = $result['conflicts'][0]['proposals'][0];
		$this->assertSame( 'assign', $top['type'] );
		$this->assertSame( 201, $top['action_payload']['to_team_id'] );
		$this->assertSame( 30, $top['action_payload']['member_a_signup_id'] );
	}

	public function test_includes_unit_and_named_teammate_impact_for_moves_and_swaps(): void {
		$ben = $this->makeMember( 10, 'Ben', 'Jones', array(
			'unit_name'                 => 'Pentland ESU',
			'practice_avail'            => array( 'H-SP2' ),
			'is_available_for_assigned' => false,
		) );
		$alice = $this->makeMember( 11, 'Alice', 'Smith', array(
			'unit_name'           => 'Pentland ESU',
			'has_valid_first_aid' => true,
		) );
		$cara = $this->makeMember( 12, 'Cara', 'Lee', array(
			'unit_name'           => 'Leith ESU',
			'has_valid_first_aid' => true,
		) );

		$team1 = $this->makeTeam( 101, 'H-SP1-1', 'H-SP1', 'practice', array(
			$ben,
			$alice,
			$cara,
			$this->makeMember( 13, 'Dan', 'Hill', array( 'unit_name' => 'Leith ESU' ) ),
		) );

		$eve = $this->makeMember( 20, 'Eve', 'Scott', array(
			'unit_name'      => 'Braid ESU',
			'practice_avail' => array( 'H-SP1', 'H-SP2' ),
		) );
		$sam = $this->makeMember( 21, 'Sam', 'Green', array(
			'unit_name'           => 'Pentland ESU',
			'has_valid_first_aid' => true,
			'practice_avail'      => array( 'H-SP2' ),
		) );
		$fiona = $this->makeMember( 22, 'Fiona', 'Reid', array(
			'unit_name'           => 'Braid ESU',
			'has_valid_first_aid' => true,
			'practice_avail'      => array( 'H-SP2' ),
		) );

		$team2 = $this->makeTeam( 102, 'H-SP2-1', 'H-SP2', 'practice', array(
			$eve,
			$sam,
			$fiona,
			$this->makeMember( 23, 'G', 'Seven', array( 'unit_name' => 'Braid ESU', 'practice_avail' => array( 'H-SP2' ) ) ),
			$this->makeMember( 24, 'H', 'Eight', array( 'unit_name' => 'Braid ESU', 'practice_avail' => array( 'H-SP2' ) ) ),
			$this->makeMember( 25, 'I', 'Nine', array( 'unit_name' => 'Braid ESU', 'practice_avail' => array( 'H-SP2' ) ) ),
			$this->makeMember( 26, 'J', 'Ten', array( 'unit_name' => 'Braid ESU', 'practice_avail' => array( 'H-SP2' ) ) ),
		) );

		$preferEdges = array(
			10 => array( 11, 21 ),
			20 => array( 22 ),
		);

		$service = new DateConflictResolutionService();
		$result  = $service->analyze( array( $team1, $team2 ), array(), $preferEdges );

		$top = $result['conflicts'][0]['proposals'][0];
		$this->assertSame( 'swap', $top['type'] );
		$this->assertArrayHasKey( 'impact', $top );

		$impA = $top['impact']['explorer_a'];
		$this->assertSame( 'Ben Jones', $impA['name'] );
		$this->assertSame( 'Pentland ESU', $impA['unit_name'] );
		$this->assertSame( array( 'Sam Green' ), $impA['wishlist_matched'] );
		$this->assertSame( array( 'Alice Smith' ), $impA['wishlist_left_behind'] );
		$this->assertSame( array( 'Sam Green' ), $impA['unit_mates_matched'] );
		$this->assertSame( array( 'Alice Smith' ), $impA['unit_mates_left_behind'] );
		$this->assertSame( array( 'Pentland ESU' => 1, 'Braid ESU' => 5 ), $impA['target_team_units'] );

		$impB = $top['impact']['explorer_b'];
		$this->assertNotNull( $impB );
		$this->assertSame( 'Eve Scott', $impB['name'] );
		$this->assertSame( 'Braid ESU', $impB['unit_name'] );
		$this->assertSame( array(), $impB['wishlist_matched'] );
		$this->assertSame( array( 'Fiona Reid' ), $impB['wishlist_left_behind'] );
		$this->assertSame( array(), $impB['unit_mates_matched'] );
		$this->assertCount( 5, $impB['unit_mates_left_behind'] );
	}
}
