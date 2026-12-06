<?php
declare(strict_types=1);

namespace EMS\Tests\Unit\Modules\Expeditions\Services;

use EMS\Modules\Expeditions\Services\TeamReportService;
use EMS\Tests\EMSTestCase;

class TeamReportServiceTest extends EMSTestCase {

	public function test_pairs_practice_and_qualifier_by_member_overlap_and_computes_alt_dates_and_redaction(): void {
		$events = array(
			array(
				'id'         => 1,
				'event_code' => 'H-SP1',
				'title'      => 'Pentlands Practice 1',
				'stage'      => 'practice',
				'start_date' => '2026-04-10',
				'end_date'   => '2026-04-12',
			),
			array(
				'id'         => 2,
				'event_code' => 'H-SP2',
				'title'      => 'Lammermuirs Practice 2',
				'stage'      => 'practice',
				'start_date' => '2026-04-24',
				'end_date'   => '2026-04-26',
			),
			array(
				'id'         => 3,
				'event_code' => 'H-SQ1',
				'title'      => 'Borders Qualifier 1',
				'stage'      => 'qualifier',
				'start_date' => '2026-06-05',
				'end_date'   => '2026-06-07',
			),
			array(
				'id'         => 4,
				'event_code' => 'H-SQ2',
				'title'      => 'Borders Qualifier 2',
				'stage'      => 'qualifier',
				'start_date' => '2026-06-19',
				'end_date'   => '2026-06-21',
			),
		);

		$alicePrefs = wp_json_encode( array(
			'exped_practice_dates'  => array( 'H-SP1', 'H-SP2' ),
			'exped_qualifier_dates' => array( 'H-SQ1', 'H-SQ2' ),
			'exped_team_names'      => 'Ben Jones',
		) );
		$benPrefs = wp_json_encode( array(
			'exped_practice_dates'  => array( 'H-SP2' ),
			'exped_qualifier_dates' => array( 'H-SQ1' ),
			'exped_team_names'      => 'Alice Smith',
		) );

		$practiceTeam = array(
			'team_post_id'     => 101,
			'name'             => 'H-SP1-1',
			'expedition_id'    => 1,
			'expedition_code'  => 'H-SP1',
			'expedition_title' => 'Pentlands Practice 1',
			'start_date'       => '2026-04-10',
			'end_date'         => '2026-04-12',
			'stage'            => 'practice',
			'dofe_level'       => 'silver',
			'transport_mode'   => 'foot',
			'members'          => array(
				array(
					'expedition_signup_id'     => 10,
					'scout_id'                 => 30010,
					'first_name'               => 'Alice',
					'last_name'                => 'Smith',
					'unit_name'                => 'Pentland ESU',
					'first_aid_status'         => 'first_response',
					'first_aid_expiry'         => '2027-01-01',
					'first_aid_level'          => null,
					'additional_support_needs' => 'Severe nut allergy and EpiPen',
					'asn_validated'            => 1,
					'explorer_email'           => 'alice@example.com',
					'parent_email'             => 'parent@example.com',
					'notification_status'      => 'notified',
					'offer_status'             => 'accepted',
					'expedition_preferences'   => $alicePrefs,
				),
				array(
					'expedition_signup_id'     => 11,
					'scout_id'                 => 30011,
					'first_name'               => 'Ben',
					'last_name'                => 'Jones',
					'unit_name'                => 'Pentland ESU',
					'first_aid_status'         => 'none',
					'first_aid_expiry'         => null,
					'first_aid_level'          => null,
					'additional_support_needs' => '',
					'asn_validated'            => null,
					'explorer_email'           => 'ben@example.com',
					'parent_email'             => null,
					'notification_status'      => 'draft',
					'offer_status'             => 'pending',
					'expedition_preferences'   => $benPrefs,
				),
			),
		);

		$qualTeam = array(
			'team_post_id'     => 201,
			'name'             => 'H-SQ1-1',
			'expedition_id'    => 3,
			'expedition_code'  => 'H-SQ1',
			'expedition_title' => 'Borders Qualifier 1',
			'start_date'       => '2026-06-05',
			'end_date'         => '2026-06-07',
			'stage'            => 'qualifier',
			'dofe_level'       => 'silver',
			'transport_mode'   => 'foot',
			'members'          => array(
				array(
					'expedition_signup_id'     => 10,
					'scout_id'                 => 30010,
					'first_name'               => 'Alice',
					'last_name'                => 'Smith',
					'unit_name'                => 'Pentland ESU',
					'first_aid_status'         => 'first_response',
					'first_aid_expiry'         => '2027-01-01',
					'first_aid_level'          => null,
					'additional_support_needs' => 'Severe nut allergy and EpiPen',
					'asn_validated'            => 1,
					'notification_status'      => 'notified',
					'offer_status'             => 'accepted',
					'expedition_preferences'   => $alicePrefs,
				),
				array(
					'expedition_signup_id'     => 12,
					'scout_id'                 => 30012,
					'first_name'               => 'Cara',
					'last_name'                => 'Lee',
					'unit_name'                => 'Braid ESU',
					'first_aid_status'         => 'none',
					'first_aid_expiry'         => null,
					'first_aid_level'          => null,
					'additional_support_needs' => '',
					'asn_validated'            => null,
					'notification_status'      => 'draft',
					'offer_status'             => 'pending',
					'expedition_preferences'   => wp_json_encode( array(
						'exped_practice_dates'  => array( 'H-SP1' ),
						'exped_qualifier_dates' => array( 'H-SQ1' ),
					) ),
				),
			),
		);

		$unpairedQual = array(
			'team_post_id'     => 202,
			'name'             => 'H-SQ2-1',
			'expedition_id'    => 4,
			'expedition_code'  => 'H-SQ2',
			'expedition_title' => 'Borders Qualifier 2',
			'start_date'       => '2026-06-19',
			'end_date'         => '2026-06-21',
			'stage'            => 'qualifier',
			'dofe_level'       => 'silver',
			'transport_mode'   => 'foot',
			'members'          => array(
				array(
					'expedition_signup_id'     => 15,
					'scout_id'                 => 30015,
					'first_name'               => 'Solo',
					'last_name'                => 'Walker',
					'unit_name'                => 'Braid ESU',
					'first_aid_status'         => 'none',
					'first_aid_expiry'         => null,
					'first_aid_level'          => null,
					'additional_support_needs' => '',
					'asn_validated'            => null,
					'notification_status'      => 'draft',
					'offer_status'             => 'pending',
					'expedition_preferences'   => wp_json_encode( array(
						'exped_qualifier_dates' => array( 'H-SQ2' ),
					) ),
				),
			),
		);

		$signups = array(
			array(
				'id'                       => 99,
				'scout_id'                 => 30099,
				'explorer_first_name'      => 'Dana',
				'explorer_last_name'       => 'Kerr',
				'unit_name'                => 'Pentland ESU',
				'dofe_level'               => 'silver',
				'first_aid_status'         => 'none',
				'first_aid_expiry'         => null,
				'additional_support_needs' => 'Asthma inhaler',
				'asn_validated'            => 0,
				'signup_status'            => 'submitted',
				'expedition_preferences'   => wp_json_encode( array(
					'exped_type'            => 'hillwalking',
					'exped_practice_dates'  => array( 'H-SP1', 'H-SP2' ),
					'exped_qualifier_dates' => array( 'H-SQ1' ),
					'exped_team_names'      => 'Alice Smith',
				) ),
			),
		);

		$service = new TeamReportService();
		$report  = $service->assemble_report(
			array( 'silver' ),
			'foot',
			$events,
			array( $practiceTeam, $qualTeam, $unpairedQual ),
			$signups,
			array(),
			'2026-12-05 17:50 UTC'
		);

		// Pairing check
		$this->assertCount( 1, $report['paired_rows'] );
		$this->assertSame( 'H-SP1-1', $report['paired_rows'][0]['practice']['name'] );
		$this->assertSame( 'H-SQ1-1', $report['paired_rows'][0]['qualifier']['name'] );
		$this->assertSame( 2, $report['paired_rows'][0]['split_count'] );
		$this->assertCount( 1, $report['unpaired_qualifiers'] );
		$this->assertSame( 'H-SQ2-1', $report['unpaired_qualifiers'][0]['name'] );

		// Alternate dates & redaction check on Alice & Ben
		$practiceMembers = $report['paired_rows'][0]['practice']['members'];
		$alice           = $practiceMembers[0];
		$ben             = $practiceMembers[1];

		$this->assertTrue( $alice['is_available_for_assigned'] );
		$this->assertSame( array( 'H-SP2' ), $alice['alternate_codes'] );
		$this->assertTrue( $alice['has_asn'] );
		$this->assertSame( 'validated', $alice['asn_status'] );
		$this->assertArrayNotHasKey( 'additional_support_needs', $alice );
		$this->assertArrayNotHasKey( 'explorer_email', $alice );
		$this->assertArrayNotHasKey( 'parent_email', $alice );

		$this->assertFalse( $ben['is_available_for_assigned'] );
		$this->assertSame( array( 'H-SP2' ), $ben['alternate_codes'] );
		$this->assertTrue( $ben['is_split'] );

		// Unallocated appendix check
		$this->assertCount( 1, $report['unallocated'] );
		$this->assertSame( 'Dana Kerr', $report['unallocated'][0]['explorer_name'] );
		$this->assertSame( array( 'Practice', 'Qualifier' ), $report['unallocated'][0]['missing_stages'] );
		$this->assertSame( 'unreviewed', $report['unallocated'][0]['asn_status'] );
		$this->assertArrayNotHasKey( 'additional_support_needs', $report['unallocated'][0] );

		// Unified members deduplication check (Alice shared once, Ben practice_only, Cara qualifier_only)
		$unified = $report['paired_rows'][0]['unified_members'];
		$this->assertCount( 3, $unified );
		$this->assertSame( 'both', $unified[0]['membership'] );
		$this->assertSame( 'Alice Smith', $unified[0]['explorer_name'] );
		$this->assertSame( 'practice_only', $unified[1]['membership'] );
		$this->assertSame( 'qualifier_only', $unified[2]['membership'] );

		// Alphabetical Explorer Index check (Jones, Kerr, Lee, Smith, Walker)
		$indexNames = array_column( $report['explorer_index'], 'explorer_name' );
		$this->assertSame(
			array( 'Ben Jones', 'Dana Kerr', 'Cara Lee', 'Alice Smith', 'Solo Walker' ),
			$indexNames
		);
	}
}
