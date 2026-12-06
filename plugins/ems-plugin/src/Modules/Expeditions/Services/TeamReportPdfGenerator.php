<?php
declare(strict_types=1);

namespace EMS\Modules\Expeditions\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Throwable;

/**
 * Generates A4 Landscape Matched-View Team Allocation Review PDF reports using Dompdf.
 *
 * Visual hierarchy:
 * - Primary focus: Bold, scannable team rosters (unified Practice + Qualifier table per pair,
 *   numbered rows, large Explorer Name + dedicated Unit column).
 * - Subordinate details: Quiet, muted alternate event codes and teammate preferences on the right.
 * - Appendices: Unallocated Explorers + 2-column alphabetical Explorer Index.
 */
class TeamReportPdfGenerator {

	/**
	 * Renders full HTML markup for the matched-view team review report.
	 *
	 * @param array<string, mixed> $report
	 */
	public static function generate_html( array $report ): string {
		$scope          = is_array( $report['scope'] ?? null ) ? $report['scope'] : array();
		$summary        = is_array( $report['summary'] ?? null ) ? $report['summary'] : array();
		$legend         = is_array( $report['events_legend'] ?? null ) ? $report['events_legend'] : array();
		$paired_rows    = is_array( $report['paired_rows'] ?? null ) ? $report['paired_rows'] : array();
		$unpaired_q     = is_array( $report['unpaired_qualifiers'] ?? null ) ? $report['unpaired_qualifiers'] : array();
		$unallocated    = is_array( $report['unallocated'] ?? null ) ? $report['unallocated'] : array();
		$explorer_index = is_array( $report['explorer_index'] ?? null ) ? $report['explorer_index'] : array();

		$level_label     = self::esc( (string) ( $scope['level_label'] ?? 'All Levels' ) );
		$transport_label = self::esc( (string) ( $scope['transport_label'] ?? 'Hillwalking' ) );
		$generated_at    = self::esc( (string) ( $scope['generated_at'] ?? '' ) );

		$summary_bar = self::render_summary_bar( $summary );
		$legend_html = self::render_events_legend( $legend );

		$pairs_html = '';
		if ( empty( $paired_rows ) && empty( $unpaired_q ) ) {
			$pairs_html = '<div class="empty-box">No teams found for this Level and Transport scope yet.</div>';
		} else {
			foreach ( $paired_rows as $pair ) {
				$pairs_html .= self::render_unified_team_card( $pair );
			}
			if ( ! empty( $unpaired_q ) ) {
				$pairs_html .= '<div class="section-heading">Unpaired Qualifier Teams</div>';
				foreach ( $unpaired_q as $q_team ) {
					$pairs_html .= self::render_unified_team_card(
						array(
							'practice'    => null,
							'qualifier'   => $q_team,
							'split_count' => 0,
							'conflicts'   => $q_team['conflicts'] ?? array(),
						)
					);
				}
			}
		}

		$appendix_html = self::render_unallocated_appendix( $unallocated );
		$index_html    = self::render_explorer_index( $explorer_index );

		return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<title>EMS Team Allocation Review Report - {$level_label} {$transport_label}</title>
	<style>
		@page {
			size: A4 landscape;
			margin: 10mm 10mm 12mm 10mm;
		}
		body {
			font-family: Helvetica, Arial, sans-serif;
			color: #0f172a;
			font-size: 8.5pt;
			line-height: 1.32;
			margin: 0;
			padding: 0;
		}
		.header-bar {
			width: 100%;
			border-collapse: collapse;
			border-bottom: 2px solid #1e3a8a;
			margin-bottom: 6px;
		}
		.header-bar td {
			vertical-align: bottom;
			padding-bottom: 4px;
		}
		.report-title {
			font-size: 14pt;
			font-weight: bold;
			color: #1e3a8a;
			margin: 0;
		}
		.report-subtitle {
			font-size: 8pt;
			color: #475569;
			margin: 2px 0 0 0;
		}
		.draft-pill {
			display: inline-block;
			background: #fef3c7;
			color: #92400e;
			border: 1px solid #f59e0b;
			font-size: 7.5pt;
			font-weight: bold;
			padding: 2px 8px;
			border-radius: 3px;
		}
		.meta-strip {
			width: 100%;
			border-collapse: collapse;
			margin-bottom: 8px;
			font-size: 7.5pt;
			background: #f8fafc;
			border: 1px solid #cbd5e1;
		}
		.meta-strip td {
			padding: 4px 8px;
			border-bottom: 1px solid #e2e8f0;
		}
		.meta-strip tr:last-child td {
			border-bottom: none;
		}
		.stat-item {
			display: inline-block;
			margin-right: 14px;
		}
		.stat-warn {
			color: #b45309;
			font-weight: bold;
		}
		.legend-item {
			display: inline-block;
			margin-right: 12px;
			color: #334155;
		}
		.section-heading {
			font-size: 10.5pt;
			font-weight: bold;
			color: #1e3a8a;
			border-bottom: 1.5px solid #cbd5e1;
			padding-bottom: 3px;
			margin: 12px 0 7px 0;
		}
		.team-card {
			border: 1px solid #94a3b8;
			border-radius: 4px;
			margin-bottom: 10px;
			page-break-inside: avoid;
			background: #ffffff;
		}
		.team-card-header {
			width: 100%;
			border-collapse: collapse;
			background: #eff6ff;
			border-bottom: 1.5px solid #94a3b8;
		}
		.team-card-header td {
			padding: 5px 9px;
			vertical-align: middle;
		}
		.team-stage-block {
			display: inline-block;
			margin-right: 16px;
		}
		.team-code {
			font-size: 10.5pt;
			font-weight: bold;
			color: #0f172a;
		}
		.team-dates {
			font-size: 8pt;
			color: #334155;
			margin-left: 3px;
		}
		.badge {
			display: inline-block;
			padding: 1px 5px;
			border-radius: 2px;
			font-size: 6.8pt;
			font-weight: bold;
			margin-left: 4px;
			vertical-align: middle;
		}
		.badge-prac { background: #dbeafe; color: #1e40af; }
		.badge-qual { background: #ede9fe; color: #5b21b6; }
		.badge-ok { background: #dcfce7; color: #166534; }
		.badge-warn { background: #fef3c7; color: #92400e; }
		.badge-danger { background: #fee2e2; color: #991b1b; }
		.badge-split { background: #ffedd5; color: #9a3412; }
		.badge-asn { background: #fef9c3; color: #854d0e; border: 1px solid #fde047; }
		.roster-table {
			width: 100%;
			border-collapse: collapse;
		}
		.roster-table th {
			background: #f8fafc;
			color: #64748b;
			text-align: left;
			padding: 3.5px 7px;
			border-bottom: 1px solid #cbd5e1;
			font-size: 6.5pt;
			text-transform: uppercase;
			letter-spacing: 0.3px;
		}
		.roster-table td {
			padding: 4.5px 7px;
			border-bottom: 1px solid #f1f5f9;
			vertical-align: middle;
		}
		.roster-table tr:last-child td {
			border-bottom: none;
		}
		.row-alt {
			background: #fcfdff;
		}
		.row-conflict {
			background: #fffbeb;
		}
		.col-num {
			width: 3%;
			color: #94a3b8;
			font-size: 8pt;
			text-align: center;
		}
		.col-name {
			width: 24%;
			font-size: 9.5pt;
			font-weight: bold;
			color: #0f172a;
		}
		.col-unit {
			width: 16%;
			font-size: 8.5pt;
			color: #334155;
		}
		.col-flags {
			width: 15%;
			font-size: 7pt;
		}
		.col-alt {
			width: 19%;
			font-size: 7pt;
			color: #64748b;
			line-height: 1.25;
		}
		.col-wish {
			width: 23%;
			font-size: 6.8pt;
			color: #64748b;
			font-style: italic;
			line-height: 1.25;
		}
		.stage-label {
			font-style: normal;
			font-weight: bold;
			color: #475569;
		}
		.query-note {
			font-style: normal;
			color: #92400e;
			font-weight: bold;
			display: block;
			margin-top: 2px;
		}
		.proposals-box {
			background: #fffbeb;
			border-top: 1px solid #fcd34d;
			padding: 4px 9px;
			font-size: 7.2pt;
		}
		.proposals-title {
			font-weight: bold;
			color: #92400e;
			margin-bottom: 2px;
		}
		.proposal-item {
			margin: 1px 0 1px 8px;
			color: #334155;
		}
		.feedback-box {
			border-top: 1px dashed #cbd5e1;
			background: #fafafa;
			padding: 4px 9px 14px 9px;
			font-size: 7pt;
			color: #64748b;
		}
		.empty-box {
			border: 1px solid #cbd5e1;
			padding: 12px;
			color: #64748b;
			text-align: center;
		}
		.appendix-table {
			width: 100%;
			border-collapse: collapse;
			font-size: 7.5pt;
		}
		.appendix-table th {
			background: #1e3a8a;
			color: #ffffff;
			text-align: left;
			padding: 4px 6px;
			font-size: 6.8pt;
			text-transform: uppercase;
		}
		.appendix-table td {
			border: 1px solid #cbd5e1;
			padding: 4px 6px;
			vertical-align: top;
		}
		.index-section {
			page-break-before: always;
		}
		.index-grid {
			width: 100%;
			border-collapse: collapse;
			table-layout: fixed;
		}
		.index-col {
			width: 50%;
			vertical-align: top;
			padding-right: 8px;
		}
		.index-col:last-child {
			padding-right: 0;
			padding-left: 8px;
		}
		.index-table {
			width: 100%;
			border-collapse: collapse;
			font-size: 7.5pt;
		}
		.index-table th {
			background: #e2e8f0;
			color: #334155;
			text-align: left;
			padding: 3px 5px;
			font-size: 6.5pt;
			text-transform: uppercase;
			border-bottom: 1px solid #94a3b8;
		}
		.index-table td {
			padding: 3px 5px;
			border-bottom: 1px solid #e2e8f0;
			vertical-align: middle;
		}
		.muted {
			color: #64748b;
		}
		.footer-note {
			margin-top: 8px;
			font-size: 6.5pt;
			color: #64748b;
			text-align: right;
		}
	</style>
</head>
<body>
	<table class="header-bar">
		<tr>
			<td>
				<div class="report-title">EMS Team Allocation Review Report</div>
				<div class="report-subtitle">Scope: <strong>{$level_label}</strong> &middot; <strong>{$transport_label}</strong> &middot; Matched View (Practice + Qualifier) &middot; Generated: {$generated_at}</div>
			</td>
			<td style="text-align: right;">
				<span class="draft-pill">DRAFT FOR REVIEW</span>
			</td>
		</tr>
	</table>

	<table class="meta-strip">
		{$summary_bar}
		{$legend_html}
	</table>

	{$pairs_html}
	{$appendix_html}
	{$index_html}

	<div class="footer-note">
		South East Scotland Scouts Expedition Management System &mdash; Sensitive ASN notes and personal emails omitted for safe review circulation.
	</div>
</body>
</html>
HTML;
	}

	/**
	 * Generates PDF binary bytes using Dompdf.
	 *
	 * @param array<string, mixed> $report
	 */
	public static function generate_pdf( array $report ): string {
		$html = self::generate_html( $report );

		$options = new Options();
		$options->set( 'isRemoteEnabled', false );
		$options->set( 'isHtml5ParserEnabled', true );
		$options->setDefaultFont( 'Helvetica' );

		$dompdf = new Dompdf( $options );
		$dompdf->setPaper( 'A4', 'landscape' );
		$dompdf->loadHtml( $html );
		$dompdf->render();

		$canvas = $dompdf->getCanvas();
		$font   = $dompdf->getFontMetrics()->getFont( 'Helvetica', 'normal' );
		$canvas->page_text( 745, 570, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 7.5, array( 0.39, 0.45, 0.55 ) );

		return (string) $dompdf->output();
	}

	/**
	 * Streams the PDF directly to the browser.
	 *
	 * @param array<string, mixed> $report
	 */
	public static function stream_pdf( array $report, string $filename ): void {
		try {
			$pdf_bytes = self::generate_pdf( $report );

			if ( ! headers_sent() ) {
				header( 'Content-Type: application/pdf' );
				header( 'Content-Disposition: attachment; filename="' . self::sanitize_filename( $filename ) . '"' );
				header( 'Cache-Control: private, no-store, must-revalidate' );
				header( 'Pragma: no-cache' );
				header( 'Expires: 0' );
				header( 'Content-Length: ' . strlen( $pdf_bytes ) );
			}

			echo $pdf_bytes;
			exit;
		} catch ( Throwable $e ) {
			wp_die( 'PDF Generation error: ' . esc_html( $e->getMessage() ), 'PDF Error', array( 'response' => 500 ) );
		}
	}

	/**
	 * @param array<string, mixed> $summary
	 */
	private static function render_summary_bar( array $summary ): string {
		$paired      = (int) ( $summary['paired_count'] ?? 0 );
		$total_teams = (int) ( $summary['total_teams'] ?? 0 );
		$allocated   = (int) ( $summary['allocated_explorers'] ?? 0 );
		$unallocated = (int) ( $summary['unallocated_explorers'] ?? 0 );
		$size_warns  = (int) ( $summary['size_warning_teams'] ?? 0 );
		$low_fa      = (int) ( $summary['low_fa_teams'] ?? 0 );
		$conflicts   = (int) ( $summary['total_conflicts'] ?? 0 );
		$solvable    = (int) ( $summary['solvable_conflicts'] ?? 0 );

		$un_cls   = $unallocated > 0 ? ' class="stat-warn"' : '';
		$size_cls = $size_warns > 0 ? ' class="stat-warn"' : '';
		$fa_cls   = $low_fa > 0 ? ' class="stat-warn"' : '';
		$conf_cls = $conflicts > 0 ? ' class="stat-warn"' : '';

		return <<<HTML
<tr>
	<td>
		<span class="stat-item"><strong>{$paired}</strong> Paired Teams ({$total_teams} total)</span>
		<span class="stat-item"><strong>{$allocated}</strong> Allocated</span>
		<span class="stat-item"><span{$un_cls}>{$unallocated} Unallocated</span></span>
		<span class="stat-item"><span{$size_cls}>{$size_warns} Size Warnings</span></span>
		<span class="stat-item"><span{$fa_cls}>{$low_fa} Low FA (&lt;2)</span></span>
		<span class="stat-item"><span{$conf_cls}>{$conflicts} Date Conflicts</span> ({$solvable} auto-solvable)</span>
	</td>
</tr>
HTML;
	}

	/**
	 * @param array<int, array<string, mixed>> $legend
	 */
	private static function render_events_legend( array $legend ): string {
		if ( empty( $legend ) ) {
			return '';
		}
		$items = '';
		foreach ( $legend as $ev ) {
			$code  = self::esc( (string) ( $ev['event_code'] ?? '' ) );
			$dates = self::esc( (string) ( $ev['date_label'] ?? '' ) );
			$stage = ( $ev['stage'] ?? 'practice' ) === 'practice' ? 'Prac' : 'Qual';
			$items .= "<span class=\"legend-item\"><strong>{$code}</strong> ({$stage}" . ( $dates !== '' ? ": {$dates}" : '' ) . ')</span>';
		}

		return '<tr><td><strong>Event Dates Key:</strong> ' . $items . '</td></tr>';
	}

	/**
	 * Renders a single, full-width, high-clarity matched team card.
	 *
	 * @param array<string, mixed> $pair
	 */
	private static function render_unified_team_card( array $pair ): string {
		$practice    = is_array( $pair['practice'] ?? null ) ? $pair['practice'] : null;
		$qualifier   = is_array( $pair['qualifier'] ?? null ) ? $pair['qualifier'] : null;
		$split_count = (int) ( $pair['split_count'] ?? 0 );
		$conflicts   = is_array( $pair['conflicts'] ?? null ) ? $pair['conflicts'] : array();
		$unified     = is_array( $pair['unified_members'] ?? null )
			? $pair['unified_members']
			: self::fallback_unified_members( $practice, $qualifier );

		$p_header = $practice
			? self::render_stage_header_block( $practice, 'Practice', 'badge-prac' )
			: '<span class="team-stage-block"><span class="badge badge-prac">Practice</span> <span class="muted">None linked</span></span>';

		$q_header = $qualifier
			? self::render_stage_header_block( $qualifier, 'Qualifier', 'badge-qual' )
			: '<span class="team-stage-block"><span class="badge badge-qual">Qualifier</span> <span class="muted">Not yet linked</span></span>';

		$split_badge = $split_count > 0
			? '<span class="badge badge-split">' . $split_count . ' split-date</span>'
			: '';

		$rows_html = '';
		$row_num   = 0;
		foreach ( $unified as $m ) {
			++$row_num;
			$name       = self::esc( (string) ( $m['explorer_name'] ?? '' ) );
			$unit       = self::esc( (string) ( $m['unit_name'] ?? 'Unassigned' ) );
			$membership = (string) ( $m['membership'] ?? 'both' );
			$p_unavail  = ! empty( $m['practice_unavailable'] );
			$q_unavail  = ! empty( $m['qualifier_unavailable'] );
			$is_split   = ( $practice !== null && $qualifier !== null && $membership !== 'both' );
			$has_issue  = $p_unavail || $q_unavail || $is_split;

			$row_cls = $has_issue ? ' class="row-conflict"' : ( $row_num % 2 === 0 ? ' class="row-alt"' : '' );

			$flags = '';
			if ( ! empty( $m['has_valid_first_aid'] ) ) {
				$flags .= '<span class="badge badge-ok">FA</span>';
			}
			if ( ! empty( $m['has_asn'] ) ) {
				$asn_lbl = match ( (string) ( $m['asn_status'] ?? 'unreviewed' ) ) {
					'validated'     => 'ASN: Validated',
					'action_needed' => 'ASN: Action',
					default         => 'ASN: Unreviewed',
				};
				$flags .= '<span class="badge badge-asn">' . self::esc( $asn_lbl ) . '</span>';
			}
			if ( $p_unavail ) {
				$flags .= '<span class="badge badge-danger">Unavail: Prac</span>';
			}
			if ( $q_unavail ) {
				$flags .= '<span class="badge badge-danger">Unavail: Qual</span>';
			}
			if ( $is_split ) {
				$other = trim( (string) ( $m['other_stage_team_code'] ?? '' ) );
				if ( $membership === 'practice_only' ) {
					$split_lbl = $other !== '' ? "Prac only (Qual: {$other})" : 'Prac only (No Qual)';
				} else {
					$split_lbl = $other !== '' ? "Qual only (Prac: {$other})" : 'Qual only (No Prac)';
				}
				$flags .= '<span class="badge badge-split">' . self::esc( $split_lbl ) . '</span>';
			}
			$offer = (string) ( $m['offer_badge'] ?? 'Draft' );
			if ( in_array( $offer, array( 'Queried', 'Declined', 'Accepted' ), true ) ) {
				$o_cls  = $offer === 'Accepted' ? 'badge-ok' : ( $offer === 'Declined' ? 'badge-danger' : 'badge-warn' );
				$flags .= '<span class="badge ' . $o_cls . '">' . self::esc( $offer ) . '</span>';
			}

			// Subordinate alternate dates (compact codes only — dates live in the top Event Dates Key).
			$p_alt = (array) ( $m['practice_alt_codes'] ?? array() );
			$q_alt = (array) ( $m['qualifier_alt_codes'] ?? array() );
			$alt_lines = array();
			if ( $practice !== null && $membership !== 'qualifier_only' ) {
				$alt_lines[] = '<span class="stage-label">P:</span> ' . ( ! empty( $p_alt ) ? self::esc( implode( ', ', $p_alt ) ) : 'Only assigned' );
			}
			if ( $qualifier !== null && $membership !== 'practice_only' ) {
				$alt_lines[] = '<span class="stage-label">Q:</span> ' . ( ! empty( $q_alt ) ? self::esc( implode( ', ', $q_alt ) ) : 'Only assigned' );
			}
			$alt_html = ! empty( $alt_lines ) ? implode( '<br>', $alt_lines ) : '&mdash;';

			// Subordinate teammate preferences + query note if present.
			$wish      = trim( (string) ( $m['wishlist'] ?? '' ) );
			$query_msg = trim( (string) ( $m['offer_query_message'] ?? '' ) );
			$wish_html = $wish !== '' ? self::esc( $wish ) : '&mdash;';
			if ( $query_msg !== '' ) {
				$wish_html .= '<span class="query-note">Query: ' . self::esc( $query_msg ) . '</span>';
			}

			$rows_html .= <<<HTML
<tr{$row_cls}>
	<td class="col-num">{$row_num}</td>
	<td class="col-name">{$name}</td>
	<td class="col-unit">{$unit}</td>
	<td class="col-flags">{$flags}</td>
	<td class="col-alt">{$alt_html}</td>
	<td class="col-wish">{$wish_html}</td>
</tr>
HTML;
		}

		if ( $rows_html === '' ) {
			$rows_html = '<tr><td colspan="6" class="muted" style="padding: 8px;">No members assigned.</td></tr>';
		}

		$proposals_html = self::render_pair_proposals( $conflicts );

		return <<<HTML
<div class="team-card">
	<table class="team-card-header">
		<tr>
			<td>{$p_header} {$q_header}</td>
			<td style="text-align: right;">{$split_badge}</td>
		</tr>
	</table>
	<table class="roster-table">
		<thead>
			<tr>
				<th class="col-num">#</th>
				<th class="col-name">Explorer</th>
				<th class="col-unit">Unit</th>
				<th class="col-flags">Flags</th>
				<th class="col-alt">Alt. Dates Available</th>
				<th class="col-wish">Teammate Preferences</th>
			</tr>
		</thead>
		<tbody>
			{$rows_html}
		</tbody>
	</table>
	{$proposals_html}
	<div class="feedback-box">
		<strong>Reviewer Comments / Notes:</strong>
	</div>
</div>
HTML;
	}

	/**
	 * @param array<string, mixed> $team
	 */
	private static function render_stage_header_block( array $team, string $stage_lbl, string $stage_cls ): string {
		$name     = self::esc( (string) ( $team['name'] ?? '' ) );
		$dates    = self::esc( (string) ( $team['date_label'] ?? '' ) );
		$count    = (int) ( $team['member_count'] ?? 0 );
		$size_cls = ! empty( $team['size_ok'] ) ? 'badge-ok' : 'badge-warn';
		$fa_count = (int) ( $team['fa_count'] ?? 0 );
		$fa_cls   = ! empty( $team['fa_ok'] ) ? 'badge-ok' : 'badge-warn';
		$date_str = $dates !== '' ? "({$dates})" : '';

		return "<span class=\"team-stage-block\"><span class=\"badge {$stage_cls}\">{$stage_lbl}</span> <span class=\"team-code\">{$name}</span> <span class=\"team-dates\">{$date_str}</span><span class=\"badge {$size_cls}\">{$count}/7</span><span class=\"badge {$fa_cls}\">{$fa_count} FA</span></span>";
	}

	/**
	 * Fallback merger if a caller passes practice/qualifier arrays without prebuilt unified_members.
	 *
	 * @param array<string, mixed>|null $practice
	 * @param array<string, mixed>|null $qualifier
	 * @return array<int, array<string, mixed>>
	 */
	private static function fallback_unified_members( ?array $practice, ?array $qualifier ): array {
		$p_members = is_array( $practice['members'] ?? null ) ? $practice['members'] : array();
		$q_members = is_array( $qualifier['members'] ?? null ) ? $qualifier['members'] : array();

		$q_by_id = array();
		foreach ( $q_members as $idx => $qm ) {
			$key             = (int) ( $qm['expedition_signup_id'] ?? 0 ) > 0 ? 's_' . (int) $qm['expedition_signup_id'] : 'q_' . $idx;
			$q_by_id[ $key ] = $qm;
		}

		$out  = array();
		$seen = array();
		foreach ( $p_members as $idx => $pm ) {
			$key = (int) ( $pm['expedition_signup_id'] ?? 0 ) > 0 ? 's_' . (int) $pm['expedition_signup_id'] : 'p_' . $idx;
			$qm  = $q_by_id[ $key ] ?? null;
			if ( $qm !== null ) {
				$seen[ $key ] = true;
			}
			$out[] = array(
				'explorer_name'         => (string) ( $pm['explorer_name'] ?? '' ),
				'unit_name'             => (string) ( $pm['unit_name'] ?? 'Unassigned' ),
				'membership'            => $qm !== null ? 'both' : 'practice_only',
				'has_valid_first_aid'   => ! empty( $pm['has_valid_first_aid'] ) || ! empty( $qm['has_valid_first_aid'] ),
				'has_asn'               => ! empty( $pm['has_asn'] ),
				'asn_status'            => $pm['asn_status'] ?? null,
				'offer_badge'           => (string) ( $pm['offer_badge'] ?? 'Draft' ),
				'offer_query_message'   => $pm['offer_query_message'] ?? null,
				'practice_unavailable'  => ( $pm['is_available_for_assigned'] ?? true ) === false,
				'qualifier_unavailable' => $qm !== null && ( $qm['is_available_for_assigned'] ?? true ) === false,
				'practice_alt_codes'    => (array) ( $pm['alternate_codes'] ?? array() ),
				'qualifier_alt_codes'   => $qm !== null ? (array) ( $qm['alternate_codes'] ?? array() ) : array(),
				'other_stage_team_code' => $pm['other_stage_team_code'] ?? null,
				'wishlist'              => (string) ( $pm['wishlist'] ?? '' ),
			);
		}
		foreach ( $q_members as $idx => $qm ) {
			$key = (int) ( $qm['expedition_signup_id'] ?? 0 ) > 0 ? 's_' . (int) $qm['expedition_signup_id'] : 'q_' . $idx;
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$out[] = array(
				'explorer_name'         => (string) ( $qm['explorer_name'] ?? '' ),
				'unit_name'             => (string) ( $qm['unit_name'] ?? 'Unassigned' ),
				'membership'            => 'qualifier_only',
				'has_valid_first_aid'   => ! empty( $qm['has_valid_first_aid'] ),
				'has_asn'               => ! empty( $qm['has_asn'] ),
				'asn_status'            => $qm['asn_status'] ?? null,
				'offer_badge'           => (string) ( $qm['offer_badge'] ?? 'Draft' ),
				'offer_query_message'   => $qm['offer_query_message'] ?? null,
				'practice_unavailable'  => false,
				'qualifier_unavailable' => ( $qm['is_available_for_assigned'] ?? true ) === false,
				'practice_alt_codes'    => array(),
				'qualifier_alt_codes'   => (array) ( $qm['alternate_codes'] ?? array() ),
				'other_stage_team_code' => $qm['other_stage_team_code'] ?? null,
				'wishlist'              => (string) ( $qm['wishlist'] ?? '' ),
			);
		}

		return $out;
	}

	/**
	 * @param array<int, array<string, mixed>> $conflicts
	 */
	private static function render_pair_proposals( array $conflicts ): string {
		if ( empty( $conflicts ) ) {
			return '';
		}
		$items = '';
		foreach ( $conflicts as $c ) {
			$name      = self::esc( (string) ( $c['explorer_name'] ?? '' ) );
			$proposals = is_array( $c['proposals'] ?? null ) ? $c['proposals'] : array();
			if ( empty( $proposals ) ) {
				$items .= "<div class=\"proposal-item\">- <strong>{$name}:</strong> No automatic move/swap available without violating availability or avoid rules.</div>";
				continue;
			}
			$top_two = array_slice( $proposals, 0, 2 );
			foreach ( $top_two as $idx => $p ) {
				$summary  = self::esc( str_replace( '↔', 'with', (string) ( $p['summary'] ?? '' ) ) );
				$warns    = is_array( $p['warnings'] ?? null ) ? $p['warnings'] : array();
				$warn_str = ! empty( $warns )
					? ' <span class="badge badge-warn">Note: ' . self::esc( implode( '; ', $warns ) ) . '</span>'
					: '';
				$prefix = $idx === 0 ? 'Recommended' : 'Alt option';
				$items .= "<div class=\"proposal-item\">- <strong>{$prefix}:</strong> {$summary}{$warn_str}</div>";
			}
		}

		return <<<HTML
<div class="proposals-box">
	<div class="proposals-title">Proposed Conflict Solutions (actionable in Team Builder UI):</div>
	{$items}
</div>
HTML;
	}

	/**
	 * @param array<int, array<string, mixed>> $unallocated
	 */
	private static function render_unallocated_appendix( array $unallocated ): string {
		if ( empty( $unallocated ) ) {
			return '';
		}

		$rows = '';
		foreach ( $unallocated as $u ) {
			$name    = self::esc( (string) ( $u['explorer_name'] ?? '' ) );
			$unit    = self::esc( (string) ( $u['unit_name'] ?? 'Unassigned' ) );
			$missing = self::esc( implode( ', ', (array) ( $u['missing_stages'] ?? array() ) ) );
			$prac    = self::esc( implode( ', ', (array) ( $u['practice_avail'] ?? array() ) ) ?: 'None' );
			$qual    = self::esc( implode( ', ', (array) ( $u['qualifier_avail'] ?? array() ) ) ?: 'None' );
			$wish    = self::esc( (string) ( $u['wishlist'] ?? '' ) ?: '-' );

			$flags = '';
			if ( ! empty( $u['has_valid_first_aid'] ) ) {
				$flags .= '<span class="badge badge-ok">FA</span>';
			}
			if ( ! empty( $u['has_asn'] ) ) {
				$asn_lbl = ( (string) ( $u['asn_status'] ?? '' ) ) === 'validated' ? 'ASN: Validated' : 'ASN: Unreviewed';
				$flags  .= '<span class="badge badge-asn">' . self::esc( $asn_lbl ) . '</span>';
			}

			$rows .= <<<HTML
<tr>
	<td><strong>{$name}</strong> {$flags}</td>
	<td>{$unit}</td>
	<td>{$missing}</td>
	<td class="muted">{$prac}</td>
	<td class="muted">{$qual}</td>
	<td class="muted" style="font-style: italic;">{$wish}</td>
</tr>
HTML;
		}

		$count = count( $unallocated );

		return <<<HTML
<div>
	<div class="section-heading">Appendix A: Unallocated Explorers ({$count})</div>
	<table class="appendix-table">
		<thead>
			<tr>
				<th style="width: 22%;">Explorer</th>
				<th style="width: 15%;">Unit</th>
				<th style="width: 11%;">Missing</th>
				<th style="width: 16%;">Practice Avail.</th>
				<th style="width: 16%;">Qualifier Avail.</th>
				<th style="width: 20%;">Teammate Preferences</th>
			</tr>
		</thead>
		<tbody>
			{$rows}
		</tbody>
	</table>
</div>
HTML;
	}

	/**
	 * Renders a 2-column alphabetical Explorer Index on a fresh page for rapid lookup.
	 *
	 * @param array<int, array<string, mixed>> $explorer_index
	 */
	private static function render_explorer_index( array $explorer_index ): string {
		if ( empty( $explorer_index ) ) {
			return '';
		}

		$total = count( $explorer_index );
		$half  = (int) ceil( $total / 2 );
		$left  = array_slice( $explorer_index, 0, $half );
		$right = array_slice( $explorer_index, $half );

		$left_table  = self::render_index_column_table( $left );
		$right_table = ! empty( $right ) ? self::render_index_column_table( $right ) : '';

		return <<<HTML
<div class="index-section">
	<div class="section-heading">Appendix B: Explorer Index ({$total} Explorers, A-Z by Surname)</div>
	<table class="index-grid">
		<tr>
			<td class="index-col">{$left_table}</td>
			<td class="index-col">{$right_table}</td>
		</tr>
	</table>
</div>
HTML;
	}

	/**
	 * @param array<int, array<string, mixed>> $rows
	 */
	private static function render_index_column_table( array $rows ): string {
		$tbody = '';
		foreach ( $rows as $r ) {
			$last  = trim( (string) ( $r['last_name'] ?? '' ) );
			$first = trim( (string) ( $r['first_name'] ?? '' ) );
			$label = ( $last !== '' && $first !== '' )
				? self::esc( "{$last}, {$first}" )
				: self::esc( (string) ( $r['explorer_name'] ?? '' ) );
			$unit  = self::esc( (string) ( $r['unit_name'] ?? 'Unassigned' ) );
			$prac  = ! empty( $r['practice_team'] ) ? '<strong>' . self::esc( (string) $r['practice_team'] ) . '</strong>' : '<span class="muted">Unallocated</span>';
			$qual  = ! empty( $r['qualifier_team'] ) ? '<strong>' . self::esc( (string) $r['qualifier_team'] ) . '</strong>' : '<span class="muted">Unallocated</span>';

			$flags = '';
			if ( ! empty( $r['is_unavailable'] ) ) {
				$flags .= '<span class="badge badge-danger">Unavail</span>';
			}
			if ( ! empty( $r['is_split'] ) ) {
				$flags .= '<span class="badge badge-split">Split</span>';
			}
			if ( ! empty( $r['has_fa'] ) ) {
				$flags .= '<span class="badge badge-ok">FA</span>';
			}

			$tbody .= <<<HTML
<tr>
	<td style="width: 34%;"><strong>{$label}</strong></td>
	<td style="width: 24%;" class="muted">{$unit}</td>
	<td style="width: 15%;">{$prac}</td>
	<td style="width: 15%;">{$qual}</td>
	<td style="width: 12%;">{$flags}</td>
</tr>
HTML;
		}

		return <<<HTML
<table class="index-table">
	<thead>
		<tr>
			<th>Explorer</th>
			<th>Unit</th>
			<th>Practice</th>
			<th>Qualifier</th>
			<th>Flags</th>
		</tr>
	</thead>
	<tbody>
		{$tbody}
	</tbody>
</table>
HTML;
	}

	private static function esc( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	private static function sanitize_filename( string $filename ): string {
		$clean = preg_replace( '/[^A-Za-z0-9._-]/', '-', $filename );
		return $clean !== null && $clean !== '' ? $clean : 'ems-teams-review.pdf';
	}
}
