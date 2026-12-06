<?php
declare(strict_types=1);

namespace EMS\Modules\Expeditions\Services;

use EMS\Data\Expedition_Repository;
use EMS\Data\Signup_Repository;

/**
 * Aggregates matched-view (Practice ↔ Qualifier) team data, alternate available dates,
 * GDPR-safe ASN status flags, unallocated explorers, and date-conflict proposals.
 *
 * Shared by both the Matched-View PDF Report and the Team Builder Conflict Resolver UI.
 */
class TeamReportService {

	private const VALID_FIRST_AID = array(
		'first-aid-yes',
		'first_response',
		'first-response',
		'full_first_aid',
		'first_aider',
		'first_aid_plus',
	);

	private ?Expedition_Repository $expeditions;
	private ?Signup_Repository $signups;
	private ?WishlistPreferenceRepository $preference_repo;
	private DateConflictResolutionService $conflict_resolver;

	public function __construct(
		?Expedition_Repository $expeditions = null,
		?Signup_Repository $signups = null,
		?WishlistPreferenceRepository $preference_repo = null,
		?DateConflictResolutionService $conflict_resolver = null
	) {
		$this->expeditions       = $expeditions;
		$this->signups           = $signups;
		$this->preference_repo   = $preference_repo;
		$this->conflict_resolver = $conflict_resolver ?? new DateConflictResolutionService();
	}

	/**
	 * Loads live data from WordPress CPTs and EMS tables and builds the matched-view report.
	 *
	 * @param array<int, string> $levels
	 * @return array<string, mixed>
	 */
	public function build_report_data( array $levels, string $transport_mode ): array {
		$norm_levels = $this->normalize_levels( $levels );
		$norm_mode   = $this->normalize_transport( $transport_mode );

		$exp_repo    = $this->expeditions ?? new Expedition_Repository();
		$signup_repo = $this->signups ?? new Signup_Repository();
		$pref_repo   = $this->preference_repo ?? new WishlistPreferenceRepository();

		// 1. Load matching non-archived events.
		$raw_events = $exp_repo->list_all_chronological();
		$events     = array();
		foreach ( $raw_events as $ev ) {
			$ev_status = strtolower( trim( (string) ( $ev['ems_status'] ?? '' ) ) );
			if ( $ev_status === 'archived' ) {
				continue;
			}
			$ev_level = strtolower( trim( (string) ( $ev['ems_level'] ?? '' ) ) );
			$ev_mode  = $this->normalize_transport( (string) ( $ev['ems_transport'] ?? 'foot' ) );
			$ev_type  = strtolower( trim( (string) ( $ev['ems_type'] ?? '' ) ) );

			if ( $ev_type !== 'practice' && $ev_type !== 'qualifying' && $ev_type !== 'qualifier' ) {
				continue;
			}
			if ( ! empty( $norm_levels ) && ! in_array( $ev_level, $norm_levels, true ) && $ev_level !== 'multiple' ) {
				continue;
			}
			if ( $norm_mode !== '' && $ev_mode !== $norm_mode ) {
				continue;
			}

			$code = strtoupper( trim( (string) ( $ev['ems_event_code'] ?? '' ) ) );
			if ( $code === '' ) {
				continue;
			}

			$events[] = array(
				'id'         => (int) ( $ev['ID'] ?? 0 ),
				'event_code' => $code,
				'title'      => (string) ( $ev['post_title'] ?? '' ),
				'stage'      => $ev_type === 'practice' ? 'practice' : 'qualifier',
				'level'      => $ev_level,
				'start_date' => (string) ( $ev['ems_start_date'] ?? '' ),
				'end_date'   => (string) ( $ev['ems_end_date'] ?? '' ),
			);
		}

		// 2. Load matching teams and their members.
		$teams = $this->load_teams_for_scope( $norm_levels, $norm_mode );

		// 3. Load active expedition signups for unallocated appendix.
		$all_signups = $signup_repo->get_expedition_signups( 'all' );

		// 4. Load active preference edges (avoid & prefer).
		$active_edges = $pref_repo->getActiveEdges();

		$generated_at = function_exists( 'current_time' )
			? (string) current_time( 'Y-m-d H:i' )
			: gmdate( 'Y-m-d H:i' ) . ' UTC';

		return $this->assemble_report(
			$norm_levels,
			$norm_mode,
			$events,
			$teams,
			$all_signups,
			$active_edges,
			$generated_at
		);
	}

	/**
	 * Pure deterministic report assembly (unit-testable without WPDB).
	 *
	 * @param array<int, string>               $levels
	 * @param array<int, array<string, mixed>> $events
	 * @param array<int, array<string, mixed>> $teams
	 * @param array<int, array<string, mixed>> $signups
	 * @param array<int, array<string, mixed>> $preference_edges
	 * @return array<string, mixed>
	 */
	public function assemble_report(
		array $levels,
		string $transport_mode,
		array $events,
		array $teams,
		array $signups,
		array $preference_edges,
		string $generated_at
	): array {
		$norm_levels = $this->normalize_levels( $levels );
		$norm_mode   = $this->normalize_transport( $transport_mode );

		// Build event legend & lookup map.
		$events_legend       = array();
		$event_date_map      = array();
		$bronze_prac_codes   = array();
		$bronze_qual_codes   = array();

		foreach ( $events as $ev ) {
			$code       = strtoupper( trim( (string) ( $ev['event_code'] ?? '' ) ) );
			$stage      = (string) ( $ev['stage'] ?? 'practice' );
			$start_date = (string) ( $ev['start_date'] ?? '' );
			$end_date   = (string) ( $ev['end_date'] ?? '' );
			$date_label = self::format_date_range( $start_date, $end_date );

			if ( $code !== '' ) {
				$event_date_map[ $code ] = $date_label;
				if ( $stage === 'practice' ) {
					$bronze_prac_codes[] = $code;
				} else {
					$bronze_qual_codes[] = $code;
				}
			}

			$events_legend[] = array(
				'event_code' => $code,
				'title'      => (string) ( $ev['title'] ?? '' ),
				'stage'      => $stage,
				'start_date' => $start_date,
				'end_date'   => $end_date,
				'date_label' => $date_label,
			);
		}

		// Ensure any event referenced by a loaded team is also present in the Event Dates Key.
		foreach ( $teams as $t ) {
			$t_code = strtoupper( trim( (string) ( $t['expedition_code'] ?? '' ) ) );
			if ( $t_code === '' || isset( $event_date_map[ $t_code ] ) ) {
				continue;
			}
			$t_start = (string) ( $t['start_date'] ?? '' );
			$t_end   = (string) ( $t['end_date'] ?? '' );
			$t_stage = (string) ( $t['stage'] ?? 'practice' );
			$t_label = self::format_date_range( $t_start, $t_end );
			$event_date_map[ $t_code ] = $t_label;
			$events_legend[]           = array(
				'event_code' => $t_code,
				'title'      => (string) ( $t['expedition_title'] ?? '' ),
				'stage'      => $t_stage,
				'start_date' => $t_start,
				'end_date'   => $t_end,
				'date_label' => $t_label,
			);
		}
		usort(
			$events_legend,
			static function ( array $a, array $b ): int {
				if ( $a['stage'] !== $b['stage'] ) {
					return $a['stage'] === 'practice' ? -1 : 1;
				}
				$cmp = strcmp( (string) $a['start_date'], (string) $b['start_date'] );
				return $cmp !== 0 ? $cmp : strcmp( (string) $a['event_code'], (string) $b['event_code'] );
			}
		);

		// Build preference edge maps (avoid & prefer).
		$avoid_edges  = array();
		$prefer_edges = array();
		foreach ( $preference_edges as $edge ) {
			$src = (int) ( $edge['source_signup_id'] ?? 0 );
			$tgt = (int) ( $edge['target_signup_id'] ?? 0 );
			if ( $src <= 0 || $tgt <= 0 || $src === $tgt ) {
				continue;
			}
			$ptype = strtolower( (string) ( $edge['preference_type'] ?? 'prefer' ) );
			if ( $ptype === 'avoid' ) {
				$avoid_edges[ $src ][] = $tgt;
				$avoid_edges[ $tgt ][] = $src;
			} else {
				$prefer_edges[ $src ][] = $tgt;
			}
		}

		// Track assignments by stage: signup_id => ['team_id' => int, 'team_name' => string].
		$prac_assign = array();
		$qual_assign = array();
		foreach ( $teams as $t ) {
			$tid   = (int) ( $t['team_post_id'] ?? $t['id'] ?? 0 );
			$tname = (string) ( $t['name'] ?? $t['team_code'] ?? '' );
			$stage = (string) ( $t['stage'] ?? 'practice' );
			foreach ( (array) ( $t['members'] ?? array() ) as $m ) {
				$sid = (int) ( $m['expedition_signup_id'] ?? 0 );
				if ( $sid <= 0 ) {
					continue;
				}
				if ( $stage === 'practice' ) {
					$prac_assign[ $sid ] = array( 'team_id' => $tid, 'team_name' => $tname );
				} else {
					$qual_assign[ $sid ] = array( 'team_id' => $tid, 'team_name' => $tname );
				}
			}
		}

		// Pair Practice ↔ Qualifier teams by maximum signup_id overlap (mirrors CohortsContinuityView).
		$practice_list = array_values( array_filter( $teams, static fn( array $t ): bool => ( $t['stage'] ?? '' ) === 'practice' ) );
		$qual_list     = array_values( array_filter( $teams, static fn( array $t ): bool => ( $t['stage'] ?? '' ) !== 'practice' ) );

		$used_qual_ids  = array();
		$raw_pairs      = array();
		$partner_map    = array(); // team_id => partner team array

		foreach ( $practice_list as $p_team ) {
			$p_id  = (int) ( $p_team['team_post_id'] ?? $p_team['id'] ?? 0 );
			$p_set = $this->extract_signup_id_set( $p_team );

			$best_q       = null;
			$best_overlap = 0;

			foreach ( $qual_list as $q_team ) {
				$q_id = (int) ( $q_team['team_post_id'] ?? $q_team['id'] ?? 0 );
				if ( isset( $used_qual_ids[ $q_id ] ) ) {
					continue;
				}
				$overlap = 0;
				foreach ( (array) ( $q_team['members'] ?? array() ) as $qm ) {
					$q_sid = (int) ( $qm['expedition_signup_id'] ?? 0 );
					if ( $q_sid > 0 && isset( $p_set[ $q_sid ] ) ) {
						++$overlap;
					}
				}
				if ( $overlap > $best_overlap ) {
					$best_overlap = $overlap;
					$best_q       = $q_team;
				}
			}

			if ( $best_q !== null && $best_overlap > 0 ) {
				$q_id                   = (int) ( $best_q['team_post_id'] ?? $best_q['id'] ?? 0 );
				$used_qual_ids[ $q_id ] = true;
				$partner_map[ $p_id ]   = $best_q;
				$partner_map[ $q_id ]   = $p_team;
				$raw_pairs[]            = array( 'practice' => $p_team, 'qualifier' => $best_q );
			} else {
				$raw_pairs[] = array( 'practice' => $p_team, 'qualifier' => null );
			}
		}

		$raw_unpaired_quals = array();
		foreach ( $qual_list as $q_team ) {
			$q_id = (int) ( $q_team['team_post_id'] ?? $q_team['id'] ?? 0 );
			if ( ! isset( $used_qual_ids[ $q_id ] ) ) {
				$raw_unpaired_quals[] = $q_team;
			}
		}

		// Enrich every team with GDPR-safe member metadata, alternate dates, FA, split flags.
		$enriched_by_id = array();
		$all_enriched   = array();
		foreach ( $teams as $t ) {
			$tid                    = (int) ( $t['team_post_id'] ?? $t['id'] ?? 0 );
			$partner                = $partner_map[ $tid ] ?? null;
			$enriched               = $this->enrich_team(
				$t,
				$partner,
				$prac_assign,
				$qual_assign,
				$event_date_map,
				$bronze_prac_codes,
				$bronze_qual_codes
			);
			$enriched_by_id[ $tid ] = $enriched;
			$all_enriched[]         = $enriched;
		}

		// Run shared DateConflictResolutionService.
		$conflict_analysis = $this->conflict_resolver->analyze( $all_enriched, $avoid_edges, $prefer_edges );
		$conflicts_by_team = array();
		foreach ( $conflict_analysis['conflicts'] as $c ) {
			$cid                         = (int) ( $c['team_post_id'] ?? 0 );
			$conflicts_by_team[ $cid ][] = $c;
		}

		// Assemble final paired_rows and unpaired_qualifiers.
		$paired_rows             = array();
		$unpaired_practice_count = 0;

		foreach ( $raw_pairs as $pair ) {
			$p_id = (int) ( $pair['practice']['team_post_id'] ?? $pair['practice']['id'] ?? 0 );
			$q_id = $pair['qualifier'] !== null
				? (int) ( $pair['qualifier']['team_post_id'] ?? $pair['qualifier']['id'] ?? 0 )
				: 0;

			$p_enriched = $enriched_by_id[ $p_id ];
			$q_enriched = $q_id > 0 ? $enriched_by_id[ $q_id ] : null;

			if ( $q_enriched === null ) {
				++$unpaired_practice_count;
			}

			$split_count = 0;
			if ( $q_enriched !== null ) {
				$p_set = $this->extract_signup_id_set( $p_enriched );
				$q_set = $this->extract_signup_id_set( $q_enriched );
				foreach ( array_keys( $p_set ) as $sid ) {
					if ( ! isset( $q_set[ $sid ] ) ) {
						++$split_count;
					}
				}
				foreach ( array_keys( $q_set ) as $sid ) {
					if ( ! isset( $p_set[ $sid ] ) ) {
						++$split_count;
					}
				}
			}

			$pair_conflicts = array_merge(
				$conflicts_by_team[ $p_id ] ?? array(),
				$q_id > 0 ? ( $conflicts_by_team[ $q_id ] ?? array() ) : array()
			);

			$paired_rows[] = array(
				'practice'        => $p_enriched,
				'qualifier'       => $q_enriched,
				'unified_members' => $this->build_unified_pair_members( $p_enriched, $q_enriched ),
				'split_count'     => $split_count,
				'conflicts'       => $pair_conflicts,
			);
		}

		$unpaired_qualifiers = array();
		foreach ( $raw_unpaired_quals as $uq ) {
			$q_id                     = (int) ( $uq['team_post_id'] ?? $uq['id'] ?? 0 );
			$uq_enriched              = $enriched_by_id[ $q_id ];
			$uq_enriched['conflicts'] = $conflicts_by_team[ $q_id ] ?? array();
			$unpaired_qualifiers[]    = $uq_enriched;
		}

		// Build Unallocated Explorers appendix.
		$unallocated = $this->build_unallocated_list(
			$signups,
			$norm_levels,
			$norm_mode,
			$prac_assign,
			$qual_assign,
			$bronze_prac_codes,
			$bronze_qual_codes
		);

		// Build alphabetical Explorer Index across all allocated and unallocated explorers.
		$explorer_index = $this->build_explorer_index( $all_enriched, $unallocated );

		// Compute executive summary KPIs.
		$allocated_signup_ids = array_unique( array_merge( array_keys( $prac_assign ), array_keys( $qual_assign ) ) );
		$size_warning_teams   = 0;
		$low_fa_teams         = 0;
		$unavailable_count    = 0;
		$split_members_count  = 0;

		foreach ( $all_enriched as $et ) {
			if ( empty( $et['size_ok'] ) ) {
				++$size_warning_teams;
			}
			if ( empty( $et['fa_ok'] ) ) {
				++$low_fa_teams;
			}
			foreach ( (array) ( $et['members'] ?? array() ) as $m ) {
				if ( ( $m['is_available_for_assigned'] ?? true ) === false ) {
					++$unavailable_count;
				}
				if ( ! empty( $m['is_split'] ) ) {
					++$split_members_count;
				}
			}
		}

		return array(
			'scope'               => array(
				'levels'          => $norm_levels,
				'level_label'     => $this->format_level_label( $norm_levels ),
				'transport_mode'  => $norm_mode,
				'transport_label' => $this->format_transport_label( $norm_mode ),
				'generated_at'    => $generated_at,
			),
			'summary'             => array(
				'total_teams'              => count( $all_enriched ),
				'paired_count'             => count( $paired_rows ) - $unpaired_practice_count,
				'unpaired_practice_count'  => $unpaired_practice_count,
				'unpaired_qualifier_count' => count( $unpaired_qualifiers ),
				'allocated_explorers'      => count( $allocated_signup_ids ),
				'unallocated_explorers'    => count( $unallocated ),
				'size_warning_teams'       => $size_warning_teams,
				'low_fa_teams'             => $low_fa_teams,
				'split_date_members'       => $split_members_count,
				'unavailable_placements'   => $unavailable_count,
				'total_conflicts'          => $conflict_analysis['summary']['total_conflicts'],
				'solvable_conflicts'       => $conflict_analysis['summary']['solvable_count'],
			),
			'events_legend'       => $events_legend,
			'paired_rows'         => $paired_rows,
			'unpaired_qualifiers' => $unpaired_qualifiers,
			'conflicts'           => $conflict_analysis['conflicts'],
			'conflict_summary'    => $conflict_analysis['summary'],
			'unallocated'         => $unallocated,
			'explorer_index'      => $explorer_index,
		);
	}

	/**
	 * Merges Practice and Qualifier members of a matched pair into one deduplicated roster:
	 * shared members first, then Practice-only split members, then Qualifier-only split members.
	 *
	 * @param array<string, mixed>|null $practice
	 * @param array<string, mixed>|null $qualifier
	 * @return array<int, array<string, mixed>>
	 */
	private function build_unified_pair_members( ?array $practice, ?array $qualifier ): array {
		$p_members = is_array( $practice['members'] ?? null ) ? $practice['members'] : array();
		$q_members = is_array( $qualifier['members'] ?? null ) ? $qualifier['members'] : array();

		$q_by_key = array();
		foreach ( $q_members as $idx => $qm ) {
			$key              = $this->member_identity_key( $qm, 'q_' . $idx );
			$q_by_key[ $key ] = $qm;
		}

		$shared     = array();
		$prac_only  = array();
		$qual_only  = array();
		$seen_q_keys = array();

		foreach ( $p_members as $idx => $pm ) {
			$key = $this->member_identity_key( $pm, 'p_' . $idx );
			if ( isset( $q_by_key[ $key ] ) && ! isset( $seen_q_keys[ $key ] ) ) {
				$seen_q_keys[ $key ] = true;
				$qm                  = $q_by_key[ $key ];
				$shared[]            = $this->merge_member_pair( $pm, $qm, 'both' );
			} else {
				$prac_only[] = $this->merge_member_pair( $pm, null, 'practice_only' );
			}
		}

		foreach ( $q_members as $idx => $qm ) {
			$key = $this->member_identity_key( $qm, 'q_' . $idx );
			if ( ! isset( $seen_q_keys[ $key ] ) ) {
				$qual_only[] = $this->merge_member_pair( null, $qm, 'qualifier_only' );
			}
		}

		return array_merge( $shared, $prac_only, $qual_only );
	}

	/**
	 * @param array<string, mixed> $member
	 */
	private function member_identity_key( array $member, string $fallback ): string {
		$sid = (int) ( $member['expedition_signup_id'] ?? 0 );
		if ( $sid > 0 ) {
			return 's_' . $sid;
		}
		$scout = (int) ( $member['scout_id'] ?? 0 );
		if ( $scout > 0 ) {
			return 'sc_' . $scout;
		}
		return $fallback;
	}

	/**
	 * @param array<string, mixed>|null $pm
	 * @param array<string, mixed>|null $qm
	 * @return array<string, mixed>
	 */
	private function merge_member_pair( ?array $pm, ?array $qm, string $membership ): array {
		$base = $pm ?? $qm ?? array();

		$p_unavail = $pm !== null && ( $pm['is_available_for_assigned'] ?? true ) === false;
		$q_unavail = $qm !== null && ( $qm['is_available_for_assigned'] ?? true ) === false;

		$p_alt = $pm !== null ? (array) ( $pm['alternate_codes'] ?? array() ) : array();
		$q_alt = $qm !== null ? (array) ( $qm['alternate_codes'] ?? array() ) : array();

		$query_msg = (string) ( $pm['offer_query_message'] ?? $qm['offer_query_message'] ?? '' );
		$offer     = (string) ( $pm['offer_badge'] ?? $qm['offer_badge'] ?? 'Draft' );
		if ( $qm !== null && in_array( (string) ( $qm['offer_badge'] ?? '' ), array( 'Queried', 'Declined' ), true ) ) {
			$offer = (string) $qm['offer_badge'];
		}

		return array(
			'expedition_signup_id'    => (int) ( $base['expedition_signup_id'] ?? 0 ),
			'explorer_name'           => (string) ( $base['explorer_name'] ?? '' ),
			'unit_name'               => (string) ( $base['unit_name'] ?? 'Unassigned' ),
			'membership'              => $membership,
			'has_valid_first_aid'     => ! empty( $pm['has_valid_first_aid'] ) || ! empty( $qm['has_valid_first_aid'] ),
			'has_asn'                 => ! empty( $base['has_asn'] ),
			'asn_status'              => $base['asn_status'] ?? null,
			'offer_badge'             => $offer,
			'offer_query_message'     => $query_msg !== '' ? $query_msg : null,
			'practice_unavailable'    => $p_unavail,
			'qualifier_unavailable'   => $q_unavail,
			'practice_alt_codes'      => $p_alt,
			'qualifier_alt_codes'     => $q_alt,
			'other_stage_team_code'   => $base['other_stage_team_code'] ?? null,
			'wishlist'                => (string) ( $base['wishlist'] ?? '' ),
		);
	}

	/**
	 * Builds an alphabetical directory of all explorers (allocated + unallocated) for quick lookup.
	 *
	 * @param array<int, array<string, mixed>> $all_enriched_teams
	 * @param array<int, array<string, mixed>> $unallocated
	 * @return array<int, array<string, mixed>>
	 */
	private function build_explorer_index( array $all_enriched_teams, array $unallocated ): array {
		$by_key = array();

		foreach ( $all_enriched_teams as $team ) {
			$stage     = (string) ( $team['stage'] ?? 'practice' );
			$team_name = (string) ( $team['name'] ?? '' );
			foreach ( (array) ( $team['members'] ?? array() ) as $idx => $m ) {
				$key = $this->member_identity_key( $m, 't_' . $team_name . '_' . $idx );
				if ( ! isset( $by_key[ $key ] ) ) {
					$by_key[ $key ] = array(
						'first_name'     => (string) ( $m['first_name'] ?? '' ),
						'last_name'      => (string) ( $m['last_name'] ?? '' ),
						'explorer_name'  => (string) ( $m['explorer_name'] ?? '' ),
						'unit_name'      => (string) ( $m['unit_name'] ?? 'Unassigned' ),
						'practice_team'  => null,
						'qualifier_team' => null,
						'has_fa'         => false,
						'has_asn'        => ! empty( $m['has_asn'] ),
						'is_unavailable' => false,
						'is_split'       => false,
					);
				}
				if ( $stage === 'practice' ) {
					$by_key[ $key ]['practice_team'] = $team_name;
				} else {
					$by_key[ $key ]['qualifier_team'] = $team_name;
				}
				if ( ! empty( $m['has_valid_first_aid'] ) ) {
					$by_key[ $key ]['has_fa'] = true;
				}
				if ( ( $m['is_available_for_assigned'] ?? true ) === false ) {
					$by_key[ $key ]['is_unavailable'] = true;
				}
				if ( ! empty( $m['is_split'] ) ) {
					$by_key[ $key ]['is_split'] = true;
				}
			}
		}

		foreach ( $unallocated as $idx => $u ) {
			$sid = (int) ( $u['expedition_signup_id'] ?? 0 );
			$key = $sid > 0 ? 's_' . $sid : 'u_' . $idx;
			if ( ! isset( $by_key[ $key ] ) ) {
				$full  = trim( (string) ( $u['explorer_name'] ?? '' ) );
				$parts = preg_split( '/\s+/', $full ) ?: array( $full );
				$last  = count( $parts ) > 1 ? (string) array_pop( $parts ) : $full;
				$first = implode( ' ', $parts );

				$by_key[ $key ] = array(
					'first_name'     => $first,
					'last_name'      => $last,
					'explorer_name'  => $full,
					'unit_name'      => (string) ( $u['unit_name'] ?? 'Unassigned' ),
					'practice_team'  => null,
					'qualifier_team' => null,
					'has_fa'         => ! empty( $u['has_valid_first_aid'] ),
					'has_asn'        => ! empty( $u['has_asn'] ),
					'is_unavailable' => false,
					'is_split'       => false,
				);
			}
		}

		$list = array_values( $by_key );
		usort(
			$list,
			static function ( array $a, array $b ): int {
				$cmp = strcasecmp( (string) $a['last_name'], (string) $b['last_name'] );
				if ( $cmp !== 0 ) {
					return $cmp;
				}
				return strcasecmp( (string) $a['first_name'], (string) $b['first_name'] );
			}
		);

		return $list;
	}

	/**
	 * @param array<string, mixed>                                  $team
	 * @param array<string, mixed>|null                             $partner
	 * @param array<int, array{team_id: int, team_name: string}>    $prac_assign
	 * @param array<int, array{team_id: int, team_name: string}>    $qual_assign
	 * @param array<string, string>                                 $event_date_map
	 * @param array<int, string>                                    $bronze_prac_codes
	 * @param array<int, string>                                    $bronze_qual_codes
	 * @return array<string, mixed>
	 */
	private function enrich_team(
		array $team,
		?array $partner,
		array $prac_assign,
		array $qual_assign,
		array $event_date_map,
		array $bronze_prac_codes,
		array $bronze_qual_codes
	): array {
		$team_id    = (int) ( $team['team_post_id'] ?? $team['id'] ?? 0 );
		$stage      = (string) ( $team['stage'] ?? 'practice' );
		$is_prac    = $stage === 'practice';
		$event_code = strtoupper( trim( (string) ( $team['expedition_code'] ?? '' ) ) );
		$start_date = (string) ( $team['start_date'] ?? '' );
		$end_date   = (string) ( $team['end_date'] ?? '' );
		$dofe_level = strtolower( trim( (string) ( $team['dofe_level'] ?? '' ) ) );

		$partner_id         = $partner !== null ? (int) ( $partner['team_post_id'] ?? $partner['id'] ?? 0 ) : null;
		$partner_code       = $partner !== null ? (string) ( $partner['name'] ?? $partner['team_code'] ?? '' ) : null;
		$partner_event_code = $partner !== null ? strtoupper( trim( (string) ( $partner['expedition_code'] ?? '' ) ) ) : null;
		$partner_set        = $partner !== null ? $this->extract_signup_id_set( $partner ) : array();

		$enriched_members = array();
		$fa_count         = 0;
		$units            = array();

		foreach ( (array) ( $team['members'] ?? array() ) as $m ) {
			$signup_id = (int) ( $m['expedition_signup_id'] ?? 0 );
			$scout_id  = (int) ( $m['scout_id'] ?? 0 );
			$first     = trim( (string) ( $m['first_name'] ?? '' ) );
			$last      = trim( (string) ( $m['last_name'] ?? '' ) );
			$full_name = trim( $first . ' ' . $last );
			$unit_name = trim( (string) ( $m['unit_name'] ?? '' ) ) ?: 'Unassigned';
			$units[ strtolower( $unit_name ) ] = true;

			$prefs      = $this->decode_prefs( $m['expedition_preferences'] ?? null );
			$prac_avail = $this->extract_avail_codes( $prefs, 'practice', $dofe_level, $bronze_prac_codes );
			$qual_avail = $this->extract_avail_codes( $prefs, 'qualifier', $dofe_level, $bronze_qual_codes );

			$stage_avail  = $is_prac ? $prac_avail : $qual_avail;
			$is_available = ( $event_code === '' || empty( $stage_avail ) )
				? true
				: in_array( $event_code, $stage_avail, true );

			$alt_codes = array_values(
				array_filter(
					$stage_avail,
					static fn( string $c ): bool => $c !== $event_code
				)
			);

			$alt_display_parts = array();
			foreach ( $alt_codes as $ac ) {
				$d = $event_date_map[ $ac ] ?? '';
				$alt_display_parts[] = $d !== '' ? "{$ac} ({$d})" : $ac;
			}
			if ( ! empty( $alt_display_parts ) ) {
				$alt_display = implode( ', ', $alt_display_parts );
			} elseif ( ! empty( $stage_avail ) && $is_available ) {
				$alt_display = 'Only assigned';
			} else {
				$alt_display = 'None listed';
			}

			$valid_fa = self::has_valid_first_aid(
				$m['first_aid_level'] ?? null,
				$m['first_aid_status'] ?? null,
				$m['first_aid_expiry'] ?? null,
				$start_date !== '' ? $start_date : null
			);
			if ( $valid_fa ) {
				++$fa_count;
			}

			$asn_info = $this->resolve_asn_flag(
				$m['additional_support_needs'] ?? null,
				$m['asn_validated'] ?? null
			);

			$other_assign = $is_prac
				? ( $qual_assign[ $signup_id ] ?? null )
				: ( $prac_assign[ $signup_id ] ?? null );

			$is_split = $partner !== null && $signup_id > 0 && ! isset( $partner_set[ $signup_id ] );

			$enriched_members[] = array(
				'expedition_signup_id'      => $signup_id,
				'scout_id'                  => $scout_id,
				'first_name'                => $first,
				'last_name'                 => $last,
				'explorer_name'             => $full_name,
				'unit_name'                 => $unit_name,
				'has_valid_first_aid'       => $valid_fa,
				'has_asn'                   => $asn_info['has_asn'],
				'asn_status'                => $asn_info['asn_status'],
				'notification_status'       => (string) ( $m['notification_status'] ?? 'draft' ),
				'offer_status'              => (string) ( $m['offer_status'] ?? 'pending' ),
				'offer_badge'               => $this->resolve_offer_badge(
					(string) ( $m['offer_status'] ?? 'pending' ),
					(string) ( $m['notification_status'] ?? 'draft' )
				),
				'offer_query_message'       => ! empty( $m['offer_query_message'] ) ? (string) $m['offer_query_message'] : null,
				'practice_avail'            => $prac_avail,
				'qualifier_avail'           => $qual_avail,
				'is_available_for_assigned' => $is_available,
				'alternate_codes'           => $alt_codes,
				'alternate_dates_display'   => $alt_display,
				'is_split'                  => $is_split,
				'other_stage_team_id'       => $other_assign ? $other_assign['team_id'] : null,
				'other_stage_team_code'     => $other_assign ? $other_assign['team_name'] : null,
				'paired_partner_team_id'    => $partner_id,
				'paired_partner_team_code'  => $partner_code,
				'paired_partner_event_code' => $partner_event_code,
				'wishlist'                  => trim( (string) ( $prefs['exped_team_names'] ?? '' ) ),
			);
		}

		$member_count = count( $enriched_members );

		return array(
			'team_post_id'     => $team_id,
			'name'             => (string) ( $team['name'] ?? $team['team_code'] ?? '' ),
			'expedition_id'    => (int) ( $team['expedition_id'] ?? 0 ),
			'expedition_code'  => $event_code,
			'expedition_title' => (string) ( $team['expedition_title'] ?? '' ),
			'start_date'       => $start_date,
			'end_date'         => $end_date,
			'date_label'       => self::format_date_range( $start_date, $end_date ),
			'stage'            => $stage,
			'dofe_level'       => $dofe_level,
			'transport_mode'   => (string) ( $team['transport_mode'] ?? 'foot' ),
			'member_count'     => $member_count,
			'size_ok'          => $member_count >= 4 && $member_count <= 7,
			'fa_count'         => $fa_count,
			'fa_ok'            => $fa_count >= 2,
			'unit_count'       => count( $units ),
			'members'          => $enriched_members,
		);
	}

	/**
	 * @param array<int, array<string, mixed>>                   $signups
	 * @param array<int, string>                                 $norm_levels
	 * @param array<int, array{team_id: int, team_name: string}> $prac_assign
	 * @param array<int, array{team_id: int, team_name: string}> $qual_assign
	 * @param array<int, string>                                 $bronze_prac_codes
	 * @param array<int, string>                                 $bronze_qual_codes
	 * @return array<int, array<string, mixed>>
	 */
	private function build_unallocated_list(
		array $signups,
		array $norm_levels,
		string $norm_mode,
		array $prac_assign,
		array $qual_assign,
		array $bronze_prac_codes,
		array $bronze_qual_codes
	): array {
		$out = array();

		foreach ( $signups as $s ) {
			$status = strtolower( trim( (string) ( $s['signup_status'] ?? '' ) ) );
			if ( $status === 'archived' || $status === 'withdrawn' || $status === 'cancelled' ) {
				continue;
			}
			$s_level = strtolower( trim( (string) ( $s['dofe_level'] ?? '' ) ) );
			if ( ! empty( $norm_levels ) && ! in_array( $s_level, $norm_levels, true ) ) {
				continue;
			}

			$prefs  = $this->decode_prefs( $s['expedition_preferences'] ?? null );
			$s_mode = $this->normalize_transport(
				(string) ( $prefs['exped_type'] ?? $prefs['exped_type_bronze'] ?? 'hillwalking' )
			);
			if ( $norm_mode !== '' && $s_mode !== $norm_mode ) {
				continue;
			}

			$sid      = (int) ( $s['id'] ?? 0 );
			$in_prac  = isset( $prac_assign[ $sid ] );
			$in_qual  = isset( $qual_assign[ $sid ] );
			if ( $in_prac && $in_qual ) {
				continue;
			}

			$missing = array();
			if ( ! $in_prac ) {
				$missing[] = 'Practice';
			}
			if ( ! $in_qual ) {
				$missing[] = 'Qualifier';
			}

			$asn_info = $this->resolve_asn_flag(
				$s['additional_support_needs'] ?? null,
				$s['asn_validated'] ?? null
			);

			$out[] = array(
				'expedition_signup_id' => $sid,
				'scout_id'             => (int) ( $s['scout_id'] ?? 0 ),
				'explorer_name'        => trim(
					(string) ( $s['explorer_first_name'] ?? '' ) . ' ' . (string) ( $s['explorer_last_name'] ?? '' )
				),
				'unit_name'            => trim( (string) ( $s['unit_name'] ?? '' ) ) ?: 'Unassigned',
				'dofe_level'           => $s_level,
				'has_valid_first_aid'  => self::has_valid_first_aid(
					null,
					$s['first_aid_status'] ?? null,
					$s['first_aid_expiry'] ?? null,
					null
				),
				'has_asn'              => $asn_info['has_asn'],
				'asn_status'           => $asn_info['asn_status'],
				'missing_stages'       => $missing,
				'practice_avail'       => $this->extract_avail_codes( $prefs, 'practice', $s_level, $bronze_prac_codes ),
				'qualifier_avail'      => $this->extract_avail_codes( $prefs, 'qualifier', $s_level, $bronze_qual_codes ),
				'wishlist'             => trim( (string) ( $prefs['exped_team_names'] ?? '' ) ),
			);
		}

		usort(
			$out,
			static fn( array $a, array $b ): int => strcasecmp( (string) $a['explorer_name'], (string) $b['explorer_name'] )
		);

		return $out;
	}

	/**
	 * Loads team CPT posts + joined member rows for the given scope.
	 *
	 * @param array<int, string> $norm_levels
	 * @return array<int, array<string, mixed>>
	 */
	private function load_teams_for_scope( array $norm_levels, string $norm_mode ): array {
		$team_posts = get_posts(
			array(
				'post_type'      => 'team',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);

		if ( ! is_array( $team_posts ) || empty( $team_posts ) ) {
			return array();
		}

		global $wpdb;
		$tm_table        = $wpdb->prefix . 'ems_team_members';
		$signups_table   = $wpdb->prefix . 'ems_expedition_signups';
		$explorers_table = $wpdb->prefix . 'ems_osm_explorers';

		$results = array();
		foreach ( $team_posts as $tp ) {
			$tid       = (int) $tp->ID;
			$team_code = trim( (string) get_post_meta( $tid, 'ems_team_code', true ) );
			if ( strtoupper( $team_code ) === 'UNALLOCATED' || strtoupper( trim( (string) $tp->post_title ) ) === 'UNALLOCATED' ) {
				continue;
			}

			$exp_id = (int) $tp->post_parent;
			if ( $exp_id <= 0 ) {
				continue;
			}

			$ev_level     = strtolower( trim( (string) get_post_meta( $exp_id, 'ems_level', true ) ) );
			$ev_transport = $this->normalize_transport( (string) ( get_post_meta( $exp_id, 'ems_transport', true ) ?: 'foot' ) );
			$ev_type      = strtolower( trim( (string) get_post_meta( $exp_id, 'ems_type', true ) ) );
			$stage        = ( $ev_type === 'practice' ) ? 'practice' : 'qualifier';

			if ( ! empty( $norm_levels ) && ! in_array( $ev_level, $norm_levels, true ) && $ev_level !== 'multiple' ) {
				continue;
			}
			if ( $norm_mode !== '' && $ev_transport !== $norm_mode ) {
				continue;
			}

			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT tm.id, tm.team_post_id, tm.expedition_signup_id,
						COALESCE(NULLIF(s.scout_id, 0), tm.scout_id) AS scout_id,
						tm.notification_status, tm.offer_status, tm.offer_query_message,
						s.unit_name, s.dofe_level, s.first_aid_status, s.first_aid_expiry,
						s.expedition_preferences, s.additional_support_needs, s.asn_validated,
						COALESCE(NULLIF(e.first_name, ''), s.explorer_first_name, '') AS first_name,
						COALESCE(NULLIF(e.last_name, ''), s.explorer_last_name, '') AS last_name,
						e.first_aid_level
					FROM {$tm_table} tm
					LEFT JOIN {$signups_table} s ON tm.expedition_signup_id = s.id
					LEFT JOIN {$explorers_table} e ON (COALESCE(NULLIF(s.scout_id, 0), tm.scout_id) > 0 AND COALESCE(NULLIF(s.scout_id, 0), tm.scout_id) = e.scout_id)
					WHERE tm.team_post_id = %d
					ORDER BY tm.id ASC",
					$tid
				),
				ARRAY_A
			) ?: array();

			$results[] = array(
				'team_post_id'     => $tid,
				'name'             => $team_code !== '' ? $team_code : (string) $tp->post_title,
				'expedition_id'    => $exp_id,
				'expedition_code'  => (string) ( get_post_meta( $exp_id, 'ems_event_code', true ) ?: get_post_meta( $exp_id, 'ems_expedition_code', true ) ?: '' ),
				'expedition_title' => (string) get_the_title( $exp_id ),
				'start_date'       => (string) get_post_meta( $exp_id, 'ems_start_date', true ),
				'end_date'         => (string) get_post_meta( $exp_id, 'ems_end_date', true ),
				'stage'            => $stage,
				'dofe_level'       => $ev_level,
				'transport_mode'   => $ev_transport,
				'members'          => $rows,
			);
		}

		return $results;
	}

	/**
	 * @param array<string, mixed> $team
	 * @return array<int, true>
	 */
	private function extract_signup_id_set( array $team ): array {
		$set = array();
		foreach ( (array) ( $team['members'] ?? array() ) as $m ) {
			$sid = (int) ( $m['expedition_signup_id'] ?? 0 );
			if ( $sid > 0 ) {
				$set[ $sid ] = true;
			}
		}
		return $set;
	}

	/**
	 * @param mixed $raw
	 * @return array<string, mixed>
	 */
	private function decode_prefs( mixed $raw ): array {
		if ( is_array( $raw ) ) {
			return $raw;
		}
		if ( is_string( $raw ) && $raw !== '' ) {
			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}
		return array();
	}

	/**
	 * @param array<string, mixed> $prefs
	 * @param array<int, string>   $bronze_fallback
	 * @return array<int, string>
	 */
	private function extract_avail_codes( array $prefs, string $stage, string $dofe_level, array $bronze_fallback ): array {
		if ( $stage === 'practice' ) {
			$raw = $prefs['exped_practice_dates']
				?? $prefs['exped_silver_practice_dates']
				?? $prefs['exped_gold_practice_dates']
				?? array();
		} else {
			$raw = $prefs['exped_qualifier_dates']
				?? $prefs['exped_silver_qualifier_dates']
				?? $prefs['exped_gold_qualifier_dates']
				?? array();
		}

		if ( ! is_array( $raw ) ) {
			$raw = $raw !== '' && $raw !== null ? array( $raw ) : array();
		}

		$codes = array();
		foreach ( $raw as $c ) {
			$norm = strtoupper( trim( (string) $c ) );
			if ( $norm !== '' ) {
				$codes[] = $norm;
			}
		}
		$codes = array_values( array_unique( $codes ) );

		if ( empty( $codes ) && $dofe_level === 'bronze' && ! empty( $bronze_fallback ) ) {
			return array_values( array_unique( $bronze_fallback ) );
		}

		return $codes;
	}

	/**
	 * @param mixed $asn_raw
	 * @param mixed $asn_validated
	 * @return array{has_asn: bool, asn_status: ?string}
	 */
	private function resolve_asn_flag( mixed $asn_raw, mixed $asn_validated ): array {
		$text = strtolower( trim( (string) ( $asn_raw ?? '' ) ) );
		$none = array( '', 'none', 'n/a', 'na', 'no', 'nil', '-' );
		if ( in_array( $text, $none, true ) ) {
			return array( 'has_asn' => false, 'asn_status' => null );
		}
		$val = $asn_validated !== null ? (int) $asn_validated : 0;
		if ( $val === 1 ) {
			return array( 'has_asn' => true, 'asn_status' => 'validated' );
		}
		if ( $val === 2 ) {
			return array( 'has_asn' => true, 'asn_status' => 'action_needed' );
		}
		return array( 'has_asn' => true, 'asn_status' => 'unreviewed' );
	}

	private function resolve_offer_badge( string $offer_status, string $notif_status ): string {
		$offer = strtolower( trim( $offer_status ) );
		$notif = strtolower( trim( $notif_status ) );
		if ( $offer === 'accepted' ) {
			return 'Accepted';
		}
		if ( $offer === 'queried' ) {
			return 'Queried';
		}
		if ( $offer === 'declined' ) {
			return 'Declined';
		}
		if ( $notif === 'notified' ) {
			return 'Offer Sent';
		}
		if ( $notif === 're_notify_needed' ) {
			return 'Re-notify';
		}
		return 'Draft';
	}

	public static function has_valid_first_aid(
		?string $first_aid_level,
		?string $first_aid_status,
		?string $expiry,
		?string $on_date
	): bool {
		$level     = strtolower( trim( (string) ( $first_aid_level ?? '' ) ) );
		$status    = strtolower( trim( (string) ( $first_aid_status ?? '' ) ) );
		$effective = ( $level !== '' && $level !== 'none' ) ? $level : $status;
		if ( ! in_array( $effective, self::VALID_FIRST_AID, true ) ) {
			return false;
		}
		if ( $expiry !== null && $expiry !== '' && $on_date !== null && $on_date !== '' ) {
			return $expiry >= $on_date;
		}
		return true;
	}

	public static function format_date_range( string $start_date, string $end_date ): string {
		if ( $start_date === '' ) {
			return '';
		}
		$s_ts = strtotime( $start_date );
		if ( $s_ts === false ) {
			return $start_date;
		}
		if ( $end_date === '' || $end_date === $start_date ) {
			return gmdate( 'j M', $s_ts );
		}
		$e_ts = strtotime( $end_date );
		if ( $e_ts === false ) {
			return gmdate( 'j M', $s_ts );
		}
		if ( gmdate( 'M', $s_ts ) === gmdate( 'M', $e_ts ) ) {
			return gmdate( 'j', $s_ts ) . '–' . gmdate( 'j M', $e_ts );
		}
		return gmdate( 'j M', $s_ts ) . '–' . gmdate( 'j M', $e_ts );
	}

	/**
	 * @param array<int, string> $levels
	 * @return array<int, string>
	 */
	private function normalize_levels( array $levels ): array {
		$allowed = array( 'bronze', 'silver', 'gold' );
		$out     = array();
		foreach ( $levels as $l ) {
			$norm = strtolower( trim( $l ) );
			if ( $norm === 'all' ) {
				return $allowed;
			}
			if ( in_array( $norm, $allowed, true ) && ! in_array( $norm, $out, true ) ) {
				$out[] = $norm;
			}
		}
		return $out;
	}

	private function normalize_transport( string $raw ): string {
		$n = strtolower( trim( $raw ) );
		if ( $n === 'hillwalking' || $n === 'walking' || $n === 'foot' ) {
			return 'foot';
		}
		if ( $n === 'bike' || $n === 'cycling' || $n === 'biking' ) {
			return 'biking';
		}
		if ( $n === 'canoe' || $n === 'paddle' || $n === 'paddling' ) {
			return 'paddling';
		}
		return $n;
	}

	/**
	 * @param array<int, string> $levels
	 */
	private function format_level_label( array $levels ): string {
		if ( empty( $levels ) || count( $levels ) === 3 ) {
			return 'All Levels';
		}
		return implode( ', ', array_map( 'ucfirst', $levels ) );
	}

	private function format_transport_label( string $norm_mode ): string {
		return match ( $norm_mode ) {
			'foot'     => 'Hillwalking',
			'biking'   => 'Biking',
			'paddling' => 'Paddling',
			default    => ucfirst( $norm_mode ?: 'All Modes' ),
		};
	}
}
