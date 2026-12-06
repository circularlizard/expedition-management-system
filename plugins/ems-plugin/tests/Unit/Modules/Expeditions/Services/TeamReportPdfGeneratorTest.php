<?php
declare(strict_types=1);

namespace EMS\Tests\Unit\Modules\Expeditions\Services;

use EMS\Modules\Expeditions\Services\TeamReportPdfGenerator;
use EMS\Tests\EMSTestCase;

class TeamReportPdfGeneratorTest extends EMSTestCase {

	/**
	 * @return array<string, mixed>
	 */
	private function sampleReportData(): array {
		return array(
			'scope' => array(
				'levels'          => array( 'silver' ),
				'level_label'     => 'Silver',
				'transport_mode'  => 'foot',
				'transport_label' => 'Hillwalking',
				'generated_at'    => '2026-12-05 17:50 UTC',
			),
			'summary' => array(
				'total_teams'              => 2,
				'paired_count'             => 1,
				'unpaired_practice_count'  => 0,
				'unpaired_qualifier_count' => 0,
				'allocated_explorers'      => 2,
				'unallocated_explorers'    => 1,
				'size_warning_teams'       => 2,
				'low_fa_teams'             => 2,
				'split_date_members'       => 1,
				'unavailable_placements'   => 1,
				'total_conflicts'          => 1,
				'solvable_conflicts'       => 1,
			),
			'events_legend' => array(
				array(
					'event_code' => 'H-SP1',
					'title'      => 'Pentlands Practice 1',
					'stage'      => 'practice',
					'start_date' => '2026-04-10',
					'end_date'   => '2026-04-12',
					'date_label' => '10–12 Apr',
				),
				array(
					'event_code' => 'H-SP2',
					'title'      => 'Lammermuirs Practice 2',
					'stage'      => 'practice',
					'start_date' => '2026-04-24',
					'end_date'   => '2026-04-26',
					'date_label' => '24–26 Apr',
				),
				array(
					'event_code' => 'H-SQ1',
					'title'      => 'Borders Qualifier 1',
					'stage'      => 'qualifier',
					'start_date' => '2026-06-05',
					'end_date'   => '2026-06-07',
					'date_label' => '5–7 Jun',
				),
			),
			'paired_rows' => array(
				array(
					'practice' => array(
						'team_post_id'    => 101,
						'name'            => 'H-SP1-1',
						'expedition_code' => 'H-SP1',
						'date_label'      => '10–12 Apr',
						'stage'           => 'practice',
						'member_count'    => 2,
						'size_ok'         => false,
						'fa_count'        => 1,
						'fa_ok'           => false,
						'unit_count'      => 1,
						'members'         => array(
							array(
								'expedition_signup_id'      => 10,
								'explorer_name'             => 'Alice Smith',
								'unit_name'                 => 'Pentland ESU',
								'has_valid_first_aid'       => true,
								'has_asn'                   => true,
								'asn_status'                => 'validated',
								'offer_badge'               => 'Accepted',
								'is_available_for_assigned' => true,
								'alternate_codes'           => array( 'H-SP2' ),
								'alternate_dates_display'   => 'H-SP2 (24–26 Apr)',
								'is_split'                  => false,
								'other_stage_team_code'     => 'H-SQ1-1',
								'wishlist'                  => 'Ben Jones',
								'offer_query_message'       => null,
							),
							array(
								'expedition_signup_id'      => 11,
								'explorer_name'             => 'Ben Jones',
								'unit_name'                 => 'Pentland ESU',
								'has_valid_first_aid'       => false,
								'has_asn'                   => false,
								'asn_status'                => null,
								'offer_badge'               => 'Draft',
								'is_available_for_assigned' => false,
								'alternate_codes'           => array( 'H-SP2' ),
								'alternate_dates_display'   => 'H-SP2 (24–26 Apr)',
								'is_split'                  => true,
								'other_stage_team_code'     => null,
								'wishlist'                  => 'Alice Smith',
								'offer_query_message'       => null,
							),
						),
					),
					'qualifier' => array(
						'team_post_id'    => 201,
						'name'            => 'H-SQ1-1',
						'expedition_code' => 'H-SQ1',
						'date_label'      => '5–7 Jun',
						'stage'           => 'qualifier',
						'member_count'    => 1,
						'size_ok'         => false,
						'fa_count'        => 1,
						'fa_ok'           => false,
						'unit_count'      => 1,
						'members'         => array(
							array(
								'expedition_signup_id'      => 10,
								'explorer_name'             => 'Alice Smith',
								'unit_name'                 => 'Pentland ESU',
								'has_valid_first_aid'       => true,
								'has_asn'                   => true,
								'asn_status'                => 'validated',
								'offer_badge'               => 'Accepted',
								'is_available_for_assigned' => true,
								'alternate_codes'           => array(),
								'alternate_dates_display'   => 'Only assigned',
								'is_split'                  => false,
								'other_stage_team_code'     => 'H-SP1-1',
								'wishlist'                  => 'Ben Jones',
								'offer_query_message'       => null,
							),
						),
					),
					'split_count' => 1,
					'conflicts'   => array(
						array(
							'explorer_name' => 'Ben Jones',
							'conflict_type' => 'unavailable',
							'reason'        => 'Assigned to H-SP1-1 (H-SP1) which is not in their available Practice dates.',
							'proposals'     => array(
								array(
									'type'      => 'move',
									'summary'   => 'Move Ben Jones from H-SP1-1 to H-SP2-1 (H-SP2)',
									'positives' => array( 'Resolves unavailable date' ),
									'warnings'  => array(),
								),
							),
						),
					),
				),
			),
			'unpaired_qualifiers' => array(),
			'conflicts'           => array(),
			'conflict_summary'    => array(
				'total_conflicts'   => 1,
				'unavailable_count' => 1,
				'split_date_count'  => 0,
				'solvable_count'    => 1,
			),
			'unallocated' => array(
				array(
					'expedition_signup_id' => 99,
					'explorer_name'        => 'Dana Kerr',
					'unit_name'            => 'Pentland ESU',
					'dofe_level'           => 'silver',
					'has_valid_first_aid'  => false,
					'has_asn'              => true,
					'asn_status'           => 'unreviewed',
					'missing_stages'       => array( 'Practice', 'Qualifier' ),
					'practice_avail'       => array( 'H-SP1', 'H-SP2' ),
					'qualifier_avail'      => array( 'H-SQ1' ),
					'wishlist'             => 'Alice Smith',
				),
			),
			'explorer_index' => array(
				array(
					'first_name'     => 'Ben',
					'last_name'      => 'Jones',
					'explorer_name'  => 'Ben Jones',
					'unit_name'      => 'Pentland ESU',
					'practice_team'  => 'H-SP1-1',
					'qualifier_team' => null,
					'has_fa'         => false,
					'has_asn'        => false,
					'is_unavailable' => true,
					'is_split'       => true,
				),
				array(
					'first_name'     => 'Dana',
					'last_name'      => 'Kerr',
					'explorer_name'  => 'Dana Kerr',
					'unit_name'      => 'Pentland ESU',
					'practice_team'  => null,
					'qualifier_team' => null,
					'has_fa'         => false,
					'has_asn'        => true,
					'is_unavailable' => false,
					'is_split'       => false,
				),
				array(
					'first_name'     => 'Alice',
					'last_name'      => 'Smith',
					'explorer_name'  => 'Alice Smith',
					'unit_name'      => 'Pentland ESU',
					'practice_team'  => 'H-SP1-1',
					'qualifier_team' => 'H-SQ1-1',
					'has_fa'         => true,
					'has_asn'        => true,
					'is_unavailable' => false,
					'is_split'       => false,
				),
			),
		);
	}

	public function test_generate_html_contains_matched_pairs_alt_dates_proposals_feedback_box_and_appendix(): void {
		$html = TeamReportPdfGenerator::generate_html( $this->sampleReportData() );

		$this->assertStringContainsString( 'EMS Team Allocation Review Report', $html );
		$this->assertStringContainsString( 'DRAFT FOR REVIEW', $html );
		$this->assertStringContainsString( 'H-SP1-1', $html );
		$this->assertStringContainsString( 'H-SQ1-1', $html );
		$this->assertStringContainsString( 'H-SP2', $html );
		$this->assertStringContainsString( 'ASN: Validated', $html );
		$this->assertStringContainsString( 'Proposed Conflict Solutions', $html );
		$this->assertStringContainsString( 'Move Ben Jones from H-SP1-1 to H-SP2-1 (H-SP2)', $html );
		$this->assertStringContainsString( 'Reviewer Comments / Notes', $html );
		$this->assertStringContainsString( 'Unallocated Explorers', $html );
		$this->assertStringContainsString( 'Dana Kerr', $html );
		$this->assertStringContainsString( 'Appendix B: Explorer Index', $html );
		$this->assertStringContainsString( 'Smith, Alice', $html );
		$this->assertStringNotContainsString( '&harr;', $html );
		$this->assertStringNotContainsString( '↔', $html );
	}

	public function test_generate_pdf_returns_valid_pdf_binary(): void {
		$pdfBytes = TeamReportPdfGenerator::generate_pdf( $this->sampleReportData() );

		$this->assertStringStartsWith( '%PDF-', $pdfBytes );
		$this->assertGreaterThan( 1000, strlen( $pdfBytes ) );
	}
}
