<?php
namespace EMS\Data;

class Team_Member_Repository {
	private ?object $wpdb;
	private Team_Repository $teams;

	public function __construct( ?object $wpdb = null, ?Team_Repository $teams = null ) {
		$this->wpdb  = $wpdb;
		$this->teams = $teams ?: new Team_Repository( $this );
	}

	private function get_wpdb(): object {
		if ( $this->wpdb === null ) {
			global $wpdb;
			$this->wpdb = $wpdb;
		}
		return $this->wpdb;
	}

	public function assign( int $team_post_id, int $scout_id, int $added_by, int $user_id = 0, int $expedition_signup_id = 0 ): int {
		if ( $scout_id <= 0 && $expedition_signup_id <= 0 ) {
			throw new \InvalidArgumentException(
				'Cannot assign team member without a valid scout_id or expedition_signup_id.'
			);
		}

		$wpdb  = $this->get_wpdb();
		$table = $wpdb->prefix . 'ems_team_members';

		if ( $expedition_signup_id > 0 ) {
			$existing = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE team_post_id = %d AND (expedition_signup_id = %d OR (%d > 0 AND scout_id = %d))",
					$team_post_id,
					$expedition_signup_id,
					$scout_id,
					$scout_id
				)
			);
		} else {
			$existing = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE team_post_id = %d AND scout_id = %d",
					$team_post_id,
					$scout_id
				)
			);
		}

		if ( $existing ) {
			throw new \InvalidArgumentException(
				"Explorer {$scout_id} is already assigned to team {$team_post_id}."
			);
		}

		$added_at = current_time( 'mysql', true );

		$insert_data = array(
			'team_post_id' => $team_post_id,
			'scout_id'     => $scout_id,
			'user_id'      => $user_id,
			'added_by'     => $added_by,
			'added_at'     => $added_at,
		);
		$formats     = array( '%d', '%d', '%d', '%d', '%s' );
		if ( $expedition_signup_id > 0 ) {
			$insert_data['expedition_signup_id'] = $expedition_signup_id;
			$formats[]                           = '%d';
		}

		$id = $wpdb->insert(
			$table,
			$insert_data,
			$formats
		);

		if ( $id === false ) {
			throw new \RuntimeException( 'Failed to assign explorer to team: ' . $wpdb->last_error );
		}

		return (int) $wpdb->insert_id;
	}

	public function remove( int $team_post_id, int $scout_id ): bool {
		if ( $scout_id <= 0 ) {
			return false;
		}
		$wpdb  = $this->get_wpdb();
		$table = $wpdb->prefix . 'ems_team_members';

		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE team_post_id = %d AND scout_id = %d",
				$team_post_id,
				$scout_id
			)
		);

		if ( $deleted === false ) {
			return false;
		}

		if ( $deleted === 0 ) {
			return false;
		}

		$remaining = $this->list_by_team( $team_post_id );
		if ( empty( $remaining ) ) {
			$team_code = get_post_meta( $team_post_id, 'ems_team_code', true );
			if ( $team_code !== 'UNALLOCATED' ) {
				$this->teams->delete( $team_post_id );
			}
		}

		return true;
	}

	/**
	 * Remove a team member by expedition_signup_id (supports unmatched scout_id = 0)
	 * and auto-delete the team if it is now empty and not UNALLOCATED.
	 */
	public function remove_by_signup( int $team_post_id, int $expedition_signup_id ): bool {
		$wpdb  = $this->get_wpdb();
		$table = $wpdb->prefix . 'ems_team_members';

		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE team_post_id = %d AND expedition_signup_id = %d",
				$team_post_id,
				$expedition_signup_id
			)
		);

		if ( $deleted === false || $deleted === 0 ) {
			return false;
		}

		$remaining = $this->list_by_team( $team_post_id );
		if ( empty( $remaining ) ) {
			$team_code = get_post_meta( $team_post_id, 'ems_team_code', true );
			if ( $team_code !== 'UNALLOCATED' ) {
				$this->teams->delete( $team_post_id );
			}
		}

		return true;
	}

	public function move( int $scout_id, int $source_team_id, int $target_team_id, int $added_by, int $user_id = 0 ): bool {
		if ( $scout_id <= 0 ) {
			throw new \InvalidArgumentException( 'Cannot move team member without a valid scout_id.' );
		}
		if ( $source_team_id === $target_team_id ) {
			return true;
		}

		$this->remove( $source_team_id, $scout_id );
		$this->assign( $target_team_id, $scout_id, $added_by, $user_id );
		return true;
	}

	public function get_by_scout( int $scout_id, int $team_post_id ): ?array {
		$wpdb  = $this->get_wpdb();
		$table = $wpdb->prefix . 'ems_team_members';
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, team_post_id, scout_id, user_id, added_by, added_at FROM {$table} WHERE team_post_id = %d AND scout_id = %d",
				$team_post_id,
				$scout_id
			),
			ARRAY_A
		);
		return $row ?: null;
	}

	public function list_by_team( int $team_post_id ): array {
		$wpdb  = $this->get_wpdb();
		$table = $wpdb->prefix . 'ems_team_members';

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, team_post_id, scout_id, user_id, expedition_signup_id, cohort_id, notification_status, offer_status, added_by, added_at FROM {$table} WHERE team_post_id = %d ORDER BY id",
				$team_post_id
			),
			ARRAY_A
		);

		return $rows ?: array();
	}

	public function list_by_expedition( int $expedition_id ): array {
		$wpdb  = $this->get_wpdb();
		$table = $wpdb->prefix . 'ems_team_members';

		$team_ids = get_posts(
			array(
				'post_type'   => 'team',
				'post_status' => 'publish',
				'numberposts' => -1,
				'fields'      => 'ids',
				'post_parent' => $expedition_id,
			)
		);

		if ( empty( $team_ids ) ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $team_ids ), '%d' ) );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tm.id, tm.team_post_id, tm.scout_id, tm.user_id, tm.expedition_signup_id, tm.cohort_id, tm.notification_status, tm.offer_status, tm.added_by, tm.added_at
             FROM {$table} tm
             WHERE tm.team_post_id IN ({$placeholders})
             ORDER BY tm.team_post_id, tm.id",
				...$team_ids
			),
			ARRAY_A
		);

		return $rows ?: array();
	}

	public function list_unassigned( int $expedition_id ): array {
		$wpdb  = $this->get_wpdb();
		$table = $wpdb->prefix . 'ems_team_members';

		$team_ids = get_posts(
			array(
				'post_type'   => 'team',
				'post_status' => 'publish',
				'numberposts' => -1,
				'fields'      => 'ids',
				'post_parent' => $expedition_id,
			)
		);

		$explorers = get_users(
			array(
				'meta_query' => array(
					'relation' => 'OR',
					array(
						'key'     => 'ems_scout_ids',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => 'ems_scout_id',
						'compare' => 'EXISTS',
					),
				),
			)
		);

		$unassigned = array();
		foreach ( $explorers as $user ) {
			$user_id   = (int) $user->ID;
			$scout_ids = \EMS\Core\ExplorerUserResolver::getScoutIdsForUser( $user_id );

			$assigned = false;
			foreach ( $team_ids as $team_id ) {
				if ( ! empty( $scout_ids ) ) {
					$placeholders = implode( ',', array_fill( 0, count( $scout_ids ), '%d' ) );
					$params       = array_merge( array( $team_id ), $scout_ids, array( $user_id ) );
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$row = $wpdb->get_row(
						$wpdb->prepare(
							"SELECT id FROM {$table} WHERE team_post_id = %d AND (scout_id IN ({$placeholders}) OR user_id = %d) LIMIT 1",
							...$params
						)
					);
				} else {
					$row = $wpdb->get_row(
						$wpdb->prepare(
							"SELECT id FROM {$table} WHERE team_post_id = %d AND user_id = %d LIMIT 1",
							$team_id,
							$user_id
						)
					);
				}
				if ( $row ) {
					$assigned = true;
					break;
				}
			}

			if ( ! $assigned ) {
				$unassigned[] = array(
					'ID'                 => $user_id,
					'ems_scout_ids'      => $scout_ids,
					'ems_scout_id'       => ! empty( $scout_ids ) ? (string) $scout_ids[0] : get_user_meta( $user_id, 'ems_scout_id', true ),
					'ems_first_name'     => get_user_meta( $user_id, 'ems_first_name', true ),
					'ems_last_name'      => get_user_meta( $user_id, 'ems_last_name', true ),
					'ems_explorer_email' => get_user_meta( $user_id, 'ems_explorer_email', true ),
					'ems_parent_email'   => get_user_meta( $user_id, 'ems_parent_email', true ),
					'ems_unit'           => get_user_meta( $user_id, 'ems_unit', true ),
				);
			}
		}

		return $unassigned;
	}
}
