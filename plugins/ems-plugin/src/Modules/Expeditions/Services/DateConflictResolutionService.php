<?php
declare(strict_types=1);

namespace EMS\Modules\Expeditions\Services;

/**
 * Analyzes team allocations for date conflicts (unavailable placements and split-date members)
 * and computes ranked, constraint-checked Move / Swap / Partner Assignment proposals.
 *
 * Shared by both the Team Builder UI (DateConflictResolverModal) and the Matched-View PDF Report.
 */
class DateConflictResolutionService {

	private const MAX_PROPOSALS_PER_CONFLICT = 3;

	/**
	 * @param array<int, array<string, mixed>> $all_teams
	 * @param array<int, array<int, int>>      $avoid_edges  Symmetric map: signup_id => list of avoided signup_ids
	 * @param array<int, array<int, int>>      $prefer_edges Map: signup_id => list of preferred signup_ids
	 * @return array{
	 *   summary: array{total_conflicts: int, unavailable_count: int, split_date_count: int, solvable_count: int},
	 *   conflicts: array<int, array<string, mixed>>
	 * }
	 */
	public function analyze(
		array $all_teams,
		array $avoid_edges = array(),
		array $prefer_edges = array()
	): array {
		$teams_by_id = array();
		foreach ( $all_teams as $team ) {
			$tid                 = (int) ( $team['team_post_id'] ?? $team['id'] ?? 0 );
			$teams_by_id[ $tid ] = $team;
		}

		$conflicts         = array();
		$unavailable_count = 0;
		$split_date_count  = 0;
		$solvable_count    = 0;
		$seen_split_signups = array();

		foreach ( $all_teams as $team ) {
			$team_id    = (int) ( $team['team_post_id'] ?? $team['id'] ?? 0 );
			$stage      = (string) ( $team['stage'] ?? 'practice' );
			$event_code = strtoupper( trim( (string) ( $team['expedition_code'] ?? '' ) ) );
			$members    = is_array( $team['members'] ?? null ) ? $team['members'] : array();

			foreach ( $members as $member ) {
				$signup_id = (int) ( $member['expedition_signup_id'] ?? 0 );
				if ( $signup_id <= 0 ) {
					continue;
				}

				$is_unavailable = ( $member['is_available_for_assigned'] ?? true ) === false;
				$is_split       = ! empty( $member['is_split'] );

				if ( ! $is_unavailable && ! $is_split ) {
					continue;
				}

				// Deduplicate split-date conflicts when the explorer appears in two different stage teams.
				if ( ! $is_unavailable ) {
					if ( isset( $seen_split_signups[ $signup_id ] ) ) {
						continue;
					}
					$seen_split_signups[ $signup_id ] = true;
				}

				$conflict_type = $is_unavailable ? 'unavailable' : 'split_date';
				if ( $is_unavailable ) {
					++$unavailable_count;
				} else {
					++$split_date_count;
				}

				$avail_codes = $this->get_stage_avail_codes( $member, $stage );
				$proposals   = $is_unavailable
					? $this->propose_for_unavailable( $team, $member, $all_teams, $avoid_edges, $prefer_edges )
					: $this->propose_for_split_date( $team, $member, $teams_by_id, $all_teams, $avoid_edges, $prefer_edges );

				if ( ! empty( $proposals ) ) {
					++$solvable_count;
				}

				$explorer_name = trim( (string) ( $member['first_name'] ?? '' ) . ' ' . (string) ( $member['last_name'] ?? '' ) );
				$partner_code  = isset( $member['paired_partner_team_code'] ) ? (string) $member['paired_partner_team_code'] : null;
				$other_code    = isset( $member['other_stage_team_code'] ) ? (string) $member['other_stage_team_code'] : null;

				if ( $is_unavailable ) {
					$reason = sprintf(
						'Assigned to %s (%s) which is not in their available %s dates.',
						(string) ( $team['name'] ?? '' ),
						$event_code,
						$stage === 'practice' ? 'Practice' : 'Qualifier'
					);
				} else {
					$other_stage_label = $stage === 'practice' ? 'Qualifier' : 'Practice';
					$reason            = $other_code
						? sprintf(
							'In %s for %s, but assigned to %s (instead of paired %s) for %s.',
							(string) ( $team['name'] ?? '' ),
							$stage === 'practice' ? 'Practice' : 'Qualifier',
							$other_code,
							$partner_code ?: 'partner team',
							$other_stage_label
						)
						: sprintf(
							'In %s for %s, but not assigned to paired %s team %s.',
							(string) ( $team['name'] ?? '' ),
							$stage === 'practice' ? 'Practice' : 'Qualifier',
							$other_stage_label,
							$partner_code ?: ''
						);
				}

				$conflicts[] = array(
					'conflict_id'              => "{$stage}_{$team_id}_{$signup_id}",
					'conflict_type'            => $conflict_type,
					'stage'                    => $stage,
					'expedition_signup_id'     => $signup_id,
					'scout_id'                 => (int) ( $member['scout_id'] ?? 0 ),
					'explorer_name'            => $explorer_name,
					'unit_name'                => (string) ( $member['unit_name'] ?? 'Unassigned' ),
					'team_post_id'             => $team_id,
					'team_name'                => (string) ( $team['name'] ?? '' ),
					'expedition_code'          => $event_code,
					'available_codes'          => $avail_codes,
					'other_stage_team_code'    => $other_code,
					'paired_partner_team_id'   => isset( $member['paired_partner_team_id'] ) ? (int) $member['paired_partner_team_id'] : null,
					'paired_partner_team_name' => $partner_code,
					'reason'                   => trim( $reason ),
					'proposals'                => $proposals,
				);
			}
		}

		// Sort unavailable conflicts first, then by explorer name.
		usort(
			$conflicts,
			static function ( array $a, array $b ): int {
				if ( $a['conflict_type'] !== $b['conflict_type'] ) {
					return $a['conflict_type'] === 'unavailable' ? -1 : 1;
				}
				return strcasecmp( (string) $a['explorer_name'], (string) $b['explorer_name'] );
			}
		);

		return array(
			'summary'   => array(
				'total_conflicts'   => count( $conflicts ),
				'unavailable_count' => $unavailable_count,
				'split_date_count'  => $split_date_count,
				'solvable_count'    => $solvable_count,
			),
			'conflicts' => $conflicts,
		);
	}

	/**
	 * @param array<string, mixed>             $source_team
	 * @param array<string, mixed>             $member
	 * @param array<int, array<string, mixed>> $all_teams
	 * @param array<int, array<int, int>>      $avoid_edges
	 * @param array<int, array<int, int>>      $prefer_edges
	 * @return array<int, array<string, mixed>>
	 */
	private function propose_for_unavailable(
		array $source_team,
		array $member,
		array $all_teams,
		array $avoid_edges,
		array $prefer_edges
	): array {
		$source_id      = (int) ( $source_team['team_post_id'] ?? $source_team['id'] ?? 0 );
		$stage          = (string) ( $source_team['stage'] ?? 'practice' );
		$level          = strtolower( (string) ( $source_team['dofe_level'] ?? '' ) );
		$transport      = strtolower( (string) ( $source_team['transport_mode'] ?? '' ) );
		$avail_codes    = $this->get_stage_avail_codes( $member, $stage );
		$candidates     = array();

		if ( empty( $avail_codes ) ) {
			return array();
		}

		foreach ( $all_teams as $target_team ) {
			$target_id = (int) ( $target_team['team_post_id'] ?? $target_team['id'] ?? 0 );
			if ( $target_id <= 0 || $target_id === $source_id ) {
				continue;
			}
			if ( (string) ( $target_team['stage'] ?? '' ) !== $stage ) {
				continue;
			}
			if ( $level !== '' && strtolower( (string) ( $target_team['dofe_level'] ?? '' ) ) !== $level ) {
				continue;
			}
			if ( $transport !== '' && strtolower( (string) ( $target_team['transport_mode'] ?? '' ) ) !== $transport ) {
				continue;
			}

			$target_event_code = strtoupper( trim( (string) ( $target_team['expedition_code'] ?? '' ) ) );
			if ( $target_event_code === '' || ! in_array( $target_event_code, $avail_codes, true ) ) {
				continue;
			}

			$move = $this->evaluate_move( $source_team, $target_team, $member, $avoid_edges, $prefer_edges, true );
			if ( $move !== null ) {
				$candidates[] = $move;
			}

			$swaps = $this->evaluate_swaps( $source_team, $target_team, $member, $avoid_edges, $prefer_edges, true );
			foreach ( $swaps as $swap ) {
				$candidates[] = $swap;
			}
		}

		return $this->rank_and_trim( $candidates );
	}

	/**
	 * @param array<string, mixed>             $team
	 * @param array<string, mixed>             $member
	 * @param array<int, array<string, mixed>> $teams_by_id
	 * @param array<int, array<string, mixed>> $all_teams
	 * @param array<int, array<int, int>>      $avoid_edges
	 * @param array<int, array<int, int>>      $prefer_edges
	 * @return array<int, array<string, mixed>>
	 */
	private function propose_for_split_date(
		array $team,
		array $member,
		array $teams_by_id,
		array $all_teams,
		array $avoid_edges,
		array $prefer_edges
	): array {
		$stage         = (string) ( $team['stage'] ?? 'practice' );
		$other_stage   = $stage === 'practice' ? 'qualifier' : 'practice';
		$signup_id     = (int) ( $member['expedition_signup_id'] ?? 0 );
		$scout_id      = (int) ( $member['scout_id'] ?? 0 );
		$explorer_name = trim( (string) ( $member['first_name'] ?? '' ) . ' ' . (string) ( $member['last_name'] ?? '' ) );

		$partner_id         = isset( $member['paired_partner_team_id'] ) ? (int) $member['paired_partner_team_id'] : 0;
		$other_stage_tid    = isset( $member['other_stage_team_id'] ) ? (int) $member['other_stage_team_id'] : 0;
		$other_stage_avail  = $this->get_stage_avail_codes( $member, $other_stage );
		$candidates         = array();

		// Option 1: Unallocated in other stage — propose direct partner assignment if available.
		if ( $other_stage_tid <= 0 && $partner_id > 0 && isset( $teams_by_id[ $partner_id ] ) ) {
			$partner_team  = $teams_by_id[ $partner_id ];
			$partner_event = strtoupper( trim( (string) ( $partner_team['expedition_code'] ?? '' ) ) );
			$partner_mems  = is_array( $partner_team['members'] ?? null ) ? $partner_team['members'] : array();

			if (
				$partner_event !== ''
				&& in_array( $partner_event, $other_stage_avail, true )
				&& count( $partner_mems ) < 7
				&& ! $this->has_avoid_conflict( $signup_id, $partner_mems, $avoid_edges )
			) {
				$new_size  = count( $partner_mems ) + 1;
				$positives = array(
					'Reunites Practice & Qualifier team',
					sprintf( '%s becomes %d/7', (string) ( $partner_team['name'] ?? '' ), $new_size ),
				);
				$impact_a = $this->build_explorer_impact(
					$member,
					array(),
					$partner_mems,
					$prefer_edges
				);
				$candidates[] = array(
					'type'           => 'assign',
					'score'          => 130,
					'summary'        => sprintf(
						'Add %s to paired %s team %s (%s)',
						$explorer_name,
						$other_stage === 'practice' ? 'Practice' : 'Qualifier',
						(string) ( $partner_team['name'] ?? '' ),
						$partner_event
					),
					'positives'      => $positives,
					'warnings'       => array(),
					'impact'         => array(
						'explorer_a' => $impact_a,
						'explorer_b' => null,
					),
					'action_payload' => array(
						'from_team_id'       => 0,
						'to_team_id'         => $partner_id,
						'member_a_signup_id' => $signup_id,
						'member_a_scout_id'  => $scout_id,
						'member_b_signup_id' => null,
						'member_b_scout_id'  => null,
						'member_b_name'      => null,
					),
				);
			}
		}

		// Option 2: Allocated to a different team in the other stage — propose moving/swapping into the paired partner team.
		if ( $other_stage_tid > 0 && $partner_id > 0 && $other_stage_tid !== $partner_id
			&& isset( $teams_by_id[ $other_stage_tid ], $teams_by_id[ $partner_id ] )
		) {
			$other_source  = $teams_by_id[ $other_stage_tid ];
			$partner_team  = $teams_by_id[ $partner_id ];
			$partner_event = strtoupper( trim( (string) ( $partner_team['expedition_code'] ?? '' ) ) );

			if ( $partner_event !== '' && in_array( $partner_event, $other_stage_avail, true ) ) {
				$move = $this->evaluate_move( $other_source, $partner_team, $member, $avoid_edges, $prefer_edges, false );
				if ( $move !== null ) {
					$candidates[] = $move;
				}
				foreach ( $this->evaluate_swaps( $other_source, $partner_team, $member, $avoid_edges, $prefer_edges, false ) as $swap ) {
					$candidates[] = $swap;
				}
			}
		}

		return $this->rank_and_trim( $candidates );
	}

	/**
	 * @param array<string, mixed>        $source_team
	 * @param array<string, mixed>        $target_team
	 * @param array<string, mixed>        $member
	 * @param array<int, array<int, int>> $avoid_edges
	 * @param array<int, array<int, int>> $prefer_edges
	 * @return array<string, mixed>|null
	 */
	private function evaluate_move(
		array $source_team,
		array $target_team,
		array $member,
		array $avoid_edges,
		array $prefer_edges,
		bool $resolves_unavailable
	): ?array {
		$source_id   = (int) ( $source_team['team_post_id'] ?? $source_team['id'] ?? 0 );
		$target_id   = (int) ( $target_team['team_post_id'] ?? $target_team['id'] ?? 0 );
		$source_mems = is_array( $source_team['members'] ?? null ) ? $source_team['members'] : array();
		$target_mems = is_array( $target_team['members'] ?? null ) ? $target_team['members'] : array();
		$signup_id   = (int) ( $member['expedition_signup_id'] ?? 0 );
		$scout_id    = (int) ( $member['scout_id'] ?? 0 );

		// Hard capacity cap: never exceed 7 members on target team.
		if ( count( $target_mems ) >= 7 ) {
			return null;
		}
		// Hard avoid check.
		if ( $this->has_avoid_conflict( $signup_id, $target_mems, $avoid_edges ) ) {
			return null;
		}

		$source_new_size = max( 0, count( $source_mems ) - 1 );
		$target_new_size = count( $target_mems ) + 1;
		$source_fa       = $this->count_fa( $source_mems );
		$target_fa       = $this->count_fa( $target_mems );
		$member_fa       = ! empty( $member['has_valid_first_aid'] );
		$source_new_fa   = $source_fa - ( $member_fa ? 1 : 0 );
		$target_new_fa   = $target_fa + ( $member_fa ? 1 : 0 );

		$score     = $resolves_unavailable ? 100 : 110;
		$positives = array();
		$warnings  = array();

		if ( $resolves_unavailable ) {
			$positives[] = 'Resolves unavailable date';
		} else {
			$positives[] = 'Reunites Practice & Qualifier team';
		}

		if ( $source_new_size >= 4 ) {
			$score      += 20;
			$positives[] = sprintf(
				'Sizes stay valid (%s: %d/7, %s: %d/7)',
				(string) ( $source_team['name'] ?? '' ),
				$source_new_size,
				(string) ( $target_team['name'] ?? '' ),
				$target_new_size
			);
		} else {
			$score     -= 40;
			$warnings[] = sprintf(
				'Leaves %s under-sized (%d/7)',
				(string) ( $source_team['name'] ?? '' ),
				$source_new_size
			);
		}

		if ( $source_fa >= 2 && $source_new_fa < 2 ) {
			$score     -= 30;
			$warnings[] = sprintf( 'Drops %s to %d FA', (string) ( $source_team['name'] ?? '' ), $source_new_fa );
		} elseif ( $source_new_fa >= 2 && $target_new_fa >= 2 ) {
			$score      += 10;
			$positives[] = '≥2 FA preserved on both teams';
		}

		$source_without_a = array_values(
			array_filter(
				$source_mems,
				static fn( array $m ): bool => (int) ( $m['expedition_signup_id'] ?? 0 ) !== $signup_id
			)
		);
		$impact_a   = $this->build_explorer_impact( $member, $source_without_a, $target_mems, $prefer_edges );
		$wish_gain  = count( $impact_a['wishlist_matched'] );
		$wish_loss  = count( $impact_a['wishlist_left_behind'] );
		$score     += ( $wish_gain * 15 ) - ( $wish_loss * 10 );
		if ( $wish_gain > 0 ) {
			$positives[] = 'Matches wishlist: ' . implode( ', ', $impact_a['wishlist_matched'] );
		}
		if ( $wish_loss > 0 ) {
			$warnings[] = 'Leaves behind wishlist: ' . implode( ', ', $impact_a['wishlist_left_behind'] );
		}

		if ( ! empty( $impact_a['unit_mates_matched'] ) ) {
			$score += 5;
		}

		$notif = strtolower( (string) ( $member['notification_status'] ?? 'draft' ) );
		if ( $notif === 'notified' || $notif === 're_notify_needed' ) {
			$score     -= 5;
			$warnings[] = 'Explorer already notified (re-notify needed)';
		}

		$explorer_name = trim( (string) ( $member['first_name'] ?? '' ) . ' ' . (string) ( $member['last_name'] ?? '' ) );

		return array(
			'type'           => 'move',
			'score'          => $score,
			'summary'        => sprintf(
				'Move %s from %s to %s (%s)',
				$explorer_name,
				(string) ( $source_team['name'] ?? '' ),
				(string) ( $target_team['name'] ?? '' ),
				strtoupper( (string) ( $target_team['expedition_code'] ?? '' ) )
			),
			'positives'      => $positives,
			'warnings'       => $warnings,
			'impact'         => array(
				'explorer_a' => $impact_a,
				'explorer_b' => null,
			),
			'action_payload' => array(
				'from_team_id'       => $source_id,
				'to_team_id'         => $target_id,
				'member_a_signup_id' => $signup_id,
				'member_a_scout_id'  => $scout_id,
				'member_b_signup_id' => null,
				'member_b_scout_id'  => null,
				'member_b_name'      => null,
			),
		);
	}

	/**
	 * @param array<string, mixed>        $source_team
	 * @param array<string, mixed>        $target_team
	 * @param array<string, mixed>        $member_a
	 * @param array<int, array<int, int>> $avoid_edges
	 * @param array<int, array<int, int>> $prefer_edges
	 * @return array<int, array<string, mixed>>
	 */
	private function evaluate_swaps(
		array $source_team,
		array $target_team,
		array $member_a,
		array $avoid_edges,
		array $prefer_edges,
		bool $resolves_unavailable
	): array {
		$source_id    = (int) ( $source_team['team_post_id'] ?? $source_team['id'] ?? 0 );
		$target_id    = (int) ( $target_team['team_post_id'] ?? $target_team['id'] ?? 0 );
		$stage        = (string) ( $source_team['stage'] ?? 'practice' );
		$source_event = strtoupper( trim( (string) ( $source_team['expedition_code'] ?? '' ) ) );
		$source_mems  = is_array( $source_team['members'] ?? null ) ? $source_team['members'] : array();
		$target_mems  = is_array( $target_team['members'] ?? null ) ? $target_team['members'] : array();

		$a_signup_id = (int) ( $member_a['expedition_signup_id'] ?? 0 );
		$a_scout_id  = (int) ( $member_a['scout_id'] ?? 0 );
		$a_name      = trim( (string) ( $member_a['first_name'] ?? '' ) . ' ' . (string) ( $member_a['last_name'] ?? '' ) );
		$a_fa        = ! empty( $member_a['has_valid_first_aid'] );

		$source_fa = $this->count_fa( $source_mems );
		$target_fa = $this->count_fa( $target_mems );

		$source_without_a = array_values(
			array_filter(
				$source_mems,
				static fn( array $m ): bool => (int) ( $m['expedition_signup_id'] ?? 0 ) !== $a_signup_id
			)
		);

		$proposals = array();

		foreach ( $target_mems as $member_b ) {
			$b_signup_id = (int) ( $member_b['expedition_signup_id'] ?? 0 );
			if ( $b_signup_id <= 0 || $b_signup_id === $a_signup_id ) {
				continue;
			}

			// Member B must be explicitly available for source_team's event.
			$b_avail = $this->get_stage_avail_codes( $member_b, $stage );
			if ( $source_event === '' || ! in_array( $source_event, $b_avail, true ) ) {
				continue;
			}

			$target_without_b = array_values(
				array_filter(
					$target_mems,
					static fn( array $m ): bool => (int) ( $m['expedition_signup_id'] ?? 0 ) !== $b_signup_id
				)
			);

			// Hard avoid check for both directions.
			if (
				$this->has_avoid_conflict( $a_signup_id, $target_without_b, $avoid_edges )
				|| $this->has_avoid_conflict( $b_signup_id, $source_without_a, $avoid_edges )
			) {
				continue;
			}

			$b_scout_id = (int) ( $member_b['scout_id'] ?? 0 );
			$b_name     = trim( (string) ( $member_b['first_name'] ?? '' ) . ' ' . (string) ( $member_b['last_name'] ?? '' ) );
			$b_fa       = ! empty( $member_b['has_valid_first_aid'] );

			$new_source_fa = $source_fa - ( $a_fa ? 1 : 0 ) + ( $b_fa ? 1 : 0 );
			$new_target_fa = $target_fa - ( $b_fa ? 1 : 0 ) + ( $a_fa ? 1 : 0 );

			$score     = $resolves_unavailable ? 95 : 100;
			$positives = array(
				$resolves_unavailable ? 'Resolves unavailable date' : 'Reunites Practice & Qualifier team',
				sprintf(
					'Preserves team sizes (%s: %d/7, %s: %d/7)',
					(string) ( $source_team['name'] ?? '' ),
					count( $source_mems ),
					(string) ( $target_team['name'] ?? '' ),
					count( $target_mems )
				),
			);
			$warnings  = array();

			// Double-win if B is also unavailable on target_team.
			if ( ( $member_b['is_available_for_assigned'] ?? true ) === false ) {
				$score      += 40;
				$positives[] = sprintf( 'Also resolves %s\'s date conflict', $b_name );
			}

			if ( $source_fa >= 2 && $new_source_fa < 2 ) {
				$score     -= 30;
				$warnings[] = sprintf( 'Drops %s to %d FA', (string) ( $source_team['name'] ?? '' ), $new_source_fa );
			}
			if ( $target_fa >= 2 && $new_target_fa < 2 ) {
				$score     -= 30;
				$warnings[] = sprintf( 'Drops %s to %d FA', (string) ( $target_team['name'] ?? '' ), $new_target_fa );
			}
			if ( $new_source_fa >= 2 && $new_target_fa >= 2 ) {
				$score      += 15;
				$positives[] = '≥2 FA preserved on both teams';
			}

			$b_notif = strtolower( (string) ( $member_b['notification_status'] ?? 'draft' ) );
			$b_offer = strtolower( (string) ( $member_b['offer_status'] ?? 'pending' ) );
			if ( $b_notif === 'notified' || $b_notif === 're_notify_needed' || $b_offer === 'accepted' ) {
				$score     -= 20;
				$warnings[] = sprintf( '%s already notified/accepted', $b_name );
			}

			if ( empty( $member_b['is_split'] ) && ! empty( $member_b['paired_partner_team_id'] ) ) {
				$score     -= 15;
				$warnings[] = sprintf( 'Splits %s across Practice/Qualifier', $b_name );
			}

			$impact_a    = $this->build_explorer_impact( $member_a, $source_without_a, $target_without_b, $prefer_edges );
			$impact_b    = $this->build_explorer_impact( $member_b, $target_without_b, $source_without_a, $prefer_edges );
			$a_wish_gain = count( $impact_a['wishlist_matched'] );
			$a_wish_loss = count( $impact_a['wishlist_left_behind'] );
			$b_wish_loss = count( $impact_b['wishlist_left_behind'] );
			$score      += ( $a_wish_gain * 15 ) - ( $a_wish_loss * 10 ) - ( $b_wish_loss * 10 );

			if ( $a_wish_gain > 0 ) {
				$positives[] = sprintf( 'Matches wishlist for %s: %s', $a_name, implode( ', ', $impact_a['wishlist_matched'] ) );
			}
			if ( $a_wish_loss > 0 ) {
				$warnings[] = sprintf( 'Leaves behind wishlist for %s: %s', $a_name, implode( ', ', $impact_a['wishlist_left_behind'] ) );
			}
			if ( $b_wish_loss > 0 ) {
				$warnings[] = sprintf( 'Leaves behind wishlist for %s: %s', $b_name, implode( ', ', $impact_b['wishlist_left_behind'] ) );
			}

			$proposals[] = array(
				'type'           => 'swap',
				'score'          => $score,
				'summary'        => sprintf(
					'Swap %s (%s) with %s (%s)',
					$a_name,
					(string) ( $source_team['name'] ?? '' ),
					$b_name,
					(string) ( $target_team['name'] ?? '' )
				),
				'positives'      => $positives,
				'warnings'       => $warnings,
				'impact'         => array(
					'explorer_a' => $impact_a,
					'explorer_b' => $impact_b,
				),
				'action_payload' => array(
					'from_team_id'       => $source_id,
					'to_team_id'         => $target_id,
					'member_a_signup_id' => $a_signup_id,
					'member_a_scout_id'  => $a_scout_id,
					'member_b_signup_id' => $b_signup_id,
					'member_b_scout_id'  => $b_scout_id,
					'member_b_name'      => $b_name,
				),
			);
		}

		return $proposals;
	}

	/**
	 * @param array<int, array<string, mixed>> $candidates
	 * @return array<int, array<string, mixed>>
	 */
	private function rank_and_trim( array $candidates ): array {
		usort(
			$candidates,
			static function ( array $a, array $b ): int {
				if ( $a['score'] !== $b['score'] ) {
					return $b['score'] <=> $a['score'];
				}
				return strcmp( (string) $a['summary'], (string) $b['summary'] );
			}
		);

		return array_slice( $candidates, 0, self::MAX_PROPOSALS_PER_CONFLICT );
	}

	/**
	 * @param array<string, mixed> $member
	 * @return array<int, string>
	 */
	private function get_stage_avail_codes( array $member, string $stage ): array {
		$key = $stage === 'practice' ? 'practice_avail' : 'qualifier_avail';
		$raw = $member[ $key ] ?? array();
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( $raw as $code ) {
			$norm = strtoupper( trim( (string) $code ) );
			if ( $norm !== '' ) {
				$out[] = $norm;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * @param array<int, array<string, mixed>> $members
	 * @param array<int, array<int, int>>      $avoid_edges
	 */
	private function has_avoid_conflict( int $signup_id, array $members, array $avoid_edges ): bool {
		$avoided = $avoid_edges[ $signup_id ] ?? array();
		foreach ( $members as $m ) {
			$other_id = (int) ( $m['expedition_signup_id'] ?? 0 );
			if ( $other_id <= 0 ) {
				continue;
			}
			if ( in_array( $other_id, $avoided, true ) ) {
				return true;
			}
			$other_avoids = $avoid_edges[ $other_id ] ?? array();
			if ( in_array( $signup_id, $other_avoids, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array<int, array<string, mixed>> $members
	 */
	private function count_fa( array $members ): int {
		$count = 0;
		foreach ( $members as $m ) {
			if ( ! empty( $m['has_valid_first_aid'] ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Builds unit composition and named teammate impact (wishlist + same-unit) for an explorer move.
	 *
	 * @param array<string, mixed>             $member
	 * @param array<int, array<string, mixed>> $source_remaining_members
	 * @param array<int, array<string, mixed>> $target_members
	 * @param array<int, array<int, int>>      $prefer_edges
	 * @return array{
	 *   name: string,
	 *   unit_name: string,
	 *   target_team_units: array<string, int>,
	 *   wishlist_matched: array<int, string>,
	 *   wishlist_left_behind: array<int, string>,
	 *   unit_mates_matched: array<int, string>,
	 *   unit_mates_left_behind: array<int, string>
	 * }
	 */
	private function build_explorer_impact(
		array $member,
		array $source_remaining_members,
		array $target_members,
		array $prefer_edges
	): array {
		$signup_id = (int) ( $member['expedition_signup_id'] ?? 0 );
		$name      = trim( (string) ( $member['first_name'] ?? '' ) . ' ' . (string) ( $member['last_name'] ?? '' ) );
		$unit_name = trim( (string) ( $member['unit_name'] ?? '' ) ) ?: 'Unassigned';

		$target_units = array();
		foreach ( $target_members as $tm ) {
			$u                  = trim( (string) ( $tm['unit_name'] ?? '' ) ) ?: 'Unassigned';
			$target_units[ $u ] = ( $target_units[ $u ] ?? 0 ) + 1;
		}

		return array(
			'name'                   => $name,
			'unit_name'              => $unit_name,
			'target_team_units'      => $target_units,
			'wishlist_matched'       => $this->find_preferred_names( $signup_id, $target_members, $prefer_edges ),
			'wishlist_left_behind'   => $this->find_preferred_names( $signup_id, $source_remaining_members, $prefer_edges ),
			'unit_mates_matched'     => $this->find_same_unit_names( $unit_name, $target_members ),
			'unit_mates_left_behind' => $this->find_same_unit_names( $unit_name, $source_remaining_members ),
		);
	}

	/**
	 * Finds names of teammates who share a wishlist edge (either direction) with $signup_id.
	 *
	 * @param array<int, array<string, mixed>> $members
	 * @param array<int, array<int, int>>      $prefer_edges
	 * @return array<int, string>
	 */
	private function find_preferred_names( int $signup_id, array $members, array $prefer_edges ): array {
		$outgoing = $prefer_edges[ $signup_id ] ?? array();
		$names    = array();
		foreach ( $members as $m ) {
			$other_id = (int) ( $m['expedition_signup_id'] ?? 0 );
			if ( $other_id <= 0 || $other_id === $signup_id ) {
				continue;
			}
			$other_outgoing = $prefer_edges[ $other_id ] ?? array();
			if ( in_array( $other_id, $outgoing, true ) || in_array( $signup_id, $other_outgoing, true ) ) {
				$m_name = trim( (string) ( $m['first_name'] ?? '' ) . ' ' . (string) ( $m['last_name'] ?? '' ) );
				if ( $m_name !== '' ) {
					$names[] = $m_name;
				}
			}
		}
		return $names;
	}

	/**
	 * Finds names of teammates in the same Explorer Scout Unit.
	 *
	 * @param array<int, array<string, mixed>> $members
	 * @return array<int, string>
	 */
	private function find_same_unit_names( string $unit_name, array $members ): array {
		$norm = strtolower( trim( $unit_name ) );
		if ( $norm === '' || $norm === 'unassigned' ) {
			return array();
		}
		$names = array();
		foreach ( $members as $m ) {
			if ( strtolower( trim( (string) ( $m['unit_name'] ?? '' ) ) ) === $norm ) {
				$m_name = trim( (string) ( $m['first_name'] ?? '' ) . ' ' . (string) ( $m['last_name'] ?? '' ) );
				if ( $m_name !== '' ) {
					$names[] = $m_name;
				}
			}
		}
		return $names;
	}
}
