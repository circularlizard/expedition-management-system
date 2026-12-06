<?php
declare(strict_types=1);

namespace EMS\Tests\Unit\Modules\LeaderDashboard;

use Brain\Monkey\Functions;
use EMS\Modules\Expeditions\Services\TeamReportService;
use EMS\Modules\LeaderDashboard\Leader_Dashboard_Teams_Controller;
use EMS\Services\LeaderAccessScopeService;
use EMS\Tests\EMSTestCase;

class LeaderDashboardTeamsControllerTest extends EMSTestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'get_posts' )->justReturn( array() );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function sampleReport(): array {
		return array(
			'events_legend' => array(
				array( 'event_code' => 'H-SP2', 'stage' => 'practice', 'date_label' => '4–6 Jun' ),
			),
			'paired_rows'   => array(
				array(
					'practice'        => array(
						'team_post_id'    => 101,
						'name'            => 'H-SP2-2',
						'expedition_code' => 'H-SP2',
						'date_label'      => '4–6 Jun',
						'stage'           => 'practice',
						'dofe_level'      => 'silver',
						'member_count'    => 2,
						'size_ok'         => false,
						'fa_count'        => 1,
						'fa_ok'           => false,
						'members'         => array(
							array(
								'explorer_name'       => 'Kara Lear',
								'unit_name'           => 'PE-Wildfire',
								'notification_status' => 'notified',
								'offer_status'        => 'pending',
							),
							array(
								'explorer_name'       => 'Dylan Ballantyne',
								'unit_name'           => 'BR-SMESU',
								'notification_status' => 'draft',
								'offer_status'        => 'pending',
							),
						),
					),
					'qualifier'       => null,
					'split_count'     => 0,
					'unified_members' => array(
						array(
							'explorer_name'         => 'Kara Lear',
							'unit_name'             => 'PE-Wildfire',
							'membership'            => 'practice_only',
							'has_valid_first_aid'   => true,
							'has_asn'               => true,
							'asn_status'            => 'unreviewed',
							'practice_alt_codes'    => array( 'H-SP1', 'H-SP3' ),
							'qualifier_alt_codes'   => array(),
							'practice_unavailable'  => false,
							'qualifier_unavailable' => false,
							'wishlist'              => 'Maisie McCulloch',
							'offer_badge'           => 'Offer Sent',
						),
						array(
							'explorer_name'         => 'Dylan Ballantyne',
							'unit_name'             => 'BR-SMESU',
							'membership'            => 'practice_only',
							'has_valid_first_aid'   => true,
							'has_asn'               => true,
							'asn_status'            => 'validated',
							'practice_alt_codes'    => array( 'H-SP3' ),
							'qualifier_alt_codes'   => array(),
							'practice_unavailable'  => false,
							'qualifier_unavailable' => false,
							'wishlist'              => 'Anyone from SMESU',
							'offer_badge'           => 'Draft',
						),
					),
				),
			),
			'unpaired_qualifiers' => array(),
		);
	}

	public function test_redacts_other_unit_teammates_to_name_and_unit_only(): void {
		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\when( 'get_option' )->alias(
			static function ( string $key, $default = false ) {
				if ( $key === 'ems_leader_teams_visibility' ) {
					return 'review';
				}
				if ( $key === 'ems_feature_flags' ) {
					return array( 'expeditions' => true );
				}
				return $default;
			}
		);

		$scopeSvc = \Mockery::mock( LeaderAccessScopeService::class )->makePartial();
		$scopeSvc->shouldReceive( 'resolve' )->once()->andReturn(
			array(
				'is_all'        => false,
				'unit_ids'      => array( 1001 ),
				'unit_names'    => array( 'PE-Wildfire' ),
				'scope_labels'  => array( 'PE-Wildfire' ),
				'has_any_scope' => true,
			)
		);

		$reportSvc = \Mockery::mock( TeamReportService::class );
		$reportSvc->shouldReceive( 'build_report_data' )->once()->andReturn( $this->sampleReport() );

		$controller = new Leader_Dashboard_Teams_Controller( $scopeSvc, $reportSvc );
		$req        = new \WP_REST_Request();
		$res        = $controller->get_teams( $req );

		$this->assertInstanceOf( \WP_REST_Response::class, $res );
		$data = $res->get_data();
		$this->assertSame( 'review', $data['visibility'] );
		$this->assertCount( 1, $data['paired_rows'] );

		$members = $data['paired_rows'][0]['unified_members'];
		// Own-unit explorer Kara Lear keeps in-scope fields (no wishlist or ASN for unit-only leader).
		$this->assertTrue( $members[0]['is_own_scope'] );
		$this->assertSame( array( 'H-SP1', 'H-SP3' ), $members[0]['practice_alt_codes'] );
		$this->assertTrue( $members[0]['has_valid_first_aid'] );
		$this->assertArrayNotHasKey( 'wishlist', $members[0] );

		// Other-unit teammate Dylan Ballantyne is strictly Name + Unit + membership + is_own_scope=false.
		$this->assertFalse( $members[1]['is_own_scope'] );
		$this->assertSame( 'Dylan Ballantyne', $members[1]['explorer_name'] );
		$this->assertSame( 'BR-SMESU', $members[1]['unit_name'] );
		$this->assertArrayNotHasKey( 'practice_alt_codes', $members[1] );
		$this->assertArrayNotHasKey( 'has_valid_first_aid', $members[1] );
		$this->assertArrayNotHasKey( 'has_asn', $members[1] );
		$this->assertArrayNotHasKey( 'wishlist', $members[1] );
	}

	public function test_returns_empty_when_visibility_is_hidden_for_non_admin(): void {
		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\when( 'get_option' )->alias(
			static function ( string $key, $default = false ) {
				if ( $key === 'ems_leader_teams_visibility' ) {
					return 'hidden';
				}
				if ( $key === 'ems_feature_flags' ) {
					return array( 'expeditions' => true );
				}
				return $default;
			}
		);

		$scopeSvc = \Mockery::mock( LeaderAccessScopeService::class )->makePartial();
		$scopeSvc->shouldReceive( 'resolve' )->once()->andReturn(
			array(
				'is_all'        => false,
				'unit_ids'      => array( 1001 ),
				'unit_names'    => array( 'PE-Wildfire' ),
				'scope_labels'  => array( 'PE-Wildfire' ),
				'has_any_scope' => true,
			)
		);

		$reportSvc = \Mockery::mock( TeamReportService::class );
		$reportSvc->shouldNotReceive( 'build_report_data' );

		$controller = new Leader_Dashboard_Teams_Controller( $scopeSvc, $reportSvc );
		$res        = $controller->get_teams( new \WP_REST_Request() );
		$data       = $res->get_data();

		$this->assertSame( 'hidden', $data['visibility'] );
		$this->assertEmpty( $data['paired_rows'] );
	}

	public function test_degrades_gracefully_when_expeditions_feature_flag_is_disabled(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'get_option' )->alias(
			static function ( string $key, $default = false ) {
				if ( $key === 'ems_leader_teams_visibility' ) {
					return 'review';
				}
				if ( $key === 'ems_feature_flags' ) {
					return array( 'expeditions' => false );
				}
				return $default;
			}
		);

		$scopeSvc = \Mockery::mock( LeaderAccessScopeService::class )->makePartial();
		$scopeSvc->shouldReceive( 'resolve' )->once()->andReturn(
			array(
				'is_all'        => true,
				'unit_ids'      => array(),
				'unit_names'    => array(),
				'scope_labels'  => array( 'All Units' ),
				'has_any_scope' => true,
			)
		);

		$reportSvc = \Mockery::mock( TeamReportService::class );
		$reportSvc->shouldNotReceive( 'build_report_data' );

		$controller = new Leader_Dashboard_Teams_Controller( $scopeSvc, $reportSvc );
		$res        = $controller->get_teams( new \WP_REST_Request() );
		$data       = $res->get_data();

		$this->assertSame( 'unavailable', $data['visibility'] );
		$this->assertEmpty( $data['paired_rows'] );
	}

	public function test_admin_sees_all_teams_even_when_visibility_is_hidden(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'get_option' )->alias(
			static function ( string $key, $default = false ) {
				if ( $key === 'ems_leader_teams_visibility' ) {
					return 'hidden';
				}
				if ( $key === 'ems_feature_flags' ) {
					return array( 'expeditions' => true );
				}
				return $default;
			}
		);

		$scopeSvc = \Mockery::mock( LeaderAccessScopeService::class )->makePartial();
		$scopeSvc->shouldReceive( 'resolve' )->once()->andReturn(
			array(
				'is_all'        => true,
				'unit_ids'      => array(),
				'unit_names'    => array(),
				'scope_labels'  => array( 'All Units' ),
				'has_any_scope' => true,
			)
		);

		$reportSvc = \Mockery::mock( TeamReportService::class );
		$reportSvc->shouldReceive( 'build_report_data' )->once()->andReturn( $this->sampleReport() );

		$controller = new Leader_Dashboard_Teams_Controller( $scopeSvc, $reportSvc );
		$res        = $controller->get_teams( new \WP_REST_Request() );
		$data       = $res->get_data();

		$this->assertTrue( $data['is_admin'] );
		$this->assertTrue( $data['is_all_units'] );
		$this->assertCount( 1, $data['paired_rows'] );
	}
}
