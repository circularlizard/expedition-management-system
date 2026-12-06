<?php
declare(strict_types=1);

namespace EMS\Tests\Unit\Services;

use EMS\Services\LeaderAccessScopeService;
use EMS\Tests\EMSTestCase;

class LeaderAccessScopeServiceTest extends EMSTestCase {

	public function test_primary_and_secondary_emails_both_grant_unit_access(): void {
		$units = array(
			array(
				'id'                      => 1,
				'unit_id'                 => 1001,
				'name'                    => 'Wildfire ESU',
				'short_code'              => 'PE-Wildfire',
				'leader_email'            => 'lead@wildfire.org',
				'secondary_leader_emails' => 'assistant1@wildfire.org, assistant2@wildfire.org',
			),
		);

		$svc = new LeaderAccessScopeService();

		$primary = $svc->resolve_from_data( false, 'lead@wildfire.org', array(), $units, array() );
		$this->assertFalse( $primary['is_all'] );
		$this->assertTrue( $primary['has_any_scope'] );
		$this->assertSame( array( 1001 ), $primary['unit_ids'] );
		$this->assertContains( 'PE-Wildfire', $primary['unit_names'] );

		$secondary = $svc->resolve_from_data( false, 'ASSISTANT2@wildfire.org', array(), $units, array() );
		$this->assertFalse( $secondary['is_all'] );
		$this->assertTrue( $secondary['has_any_scope'] );
		$this->assertSame( array( 1001 ), $secondary['unit_ids'] );
		$this->assertTrue( $svc->can_view_signup( $secondary, 1001, 'PE-Wildfire' ) );
		$this->assertFalse( $svc->can_view_signup( $secondary, 2002, 'BR-SMESU' ) );
	}

	public function test_custom_unit_with_null_unit_id_matches_by_unit_name(): void {
		$units = array(
			array(
				'id'                      => 2,
				'unit_id'                 => null,
				'name'                    => 'Custom-ESU',
				'short_code'              => 'Custom-ESU',
				'leader_email'            => 'custom@esu.org',
				'secondary_leader_emails' => '',
			),
		);

		$svc   = new LeaderAccessScopeService();
		$scope = $svc->resolve_from_data( false, 'custom@esu.org', array(), $units, array() );

		$this->assertTrue( $scope['has_any_scope'] );
		$this->assertEmpty( $scope['unit_ids'] );
		$this->assertTrue( $svc->can_view_signup( $scope, null, 'Custom-ESU' ) );
		$this->assertFalse( $svc->can_view_signup( $scope, null, 'Other-ESU' ) );
	}

	public function test_all_units_leader_email_grants_all_units_scope(): void {
		$svc   = new LeaderAccessScopeService();
		$scope = $svc->resolve_from_data( false, 'regional@scouts.org', array(), array(), array( 'regional@scouts.org' ) );

		$this->assertTrue( $scope['is_all'] );
		$this->assertTrue( $scope['has_any_scope'] );
		$this->assertSame( array( 'All Units' ), $scope['scope_labels'] );
		$this->assertTrue( $svc->can_view_signup( $scope, 9999, 'Any-Unit' ) );
	}

	public function test_can_view_team_and_member_scope_checks(): void {
		$svc   = new LeaderAccessScopeService();
		$scope = array(
			'is_all'        => false,
			'unit_ids'      => array( 1001 ),
			'unit_names'    => array( 'PE-Wildfire' ),
			'scope_labels'  => array( 'PE-Wildfire' ),
			'has_any_scope' => true,
		);

		$mixedTeam = array(
			'members' => array(
				array( 'explorer_name' => 'Kara Lear', 'unit_name' => 'PE-Wildfire' ),
				array( 'explorer_name' => 'Dylan Ballantyne', 'unit_name' => 'BR-SMESU' ),
			),
		);
		$otherTeam = array(
			'members' => array(
				array( 'explorer_name' => 'Dylan Ballantyne', 'unit_name' => 'BR-SMESU' ),
			),
		);

		$this->assertTrue( $svc->can_view_team( $scope, $mixedTeam ) );
		$this->assertFalse( $svc->can_view_team( $scope, $otherTeam ) );
		$this->assertTrue( $svc->is_member_in_scope( $scope, $mixedTeam['members'][0] ) );
		$this->assertFalse( $svc->is_member_in_scope( $scope, $mixedTeam['members'][1] ) );
	}
}
