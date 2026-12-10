<?php
namespace EMS\Data;

class Volunteer_Repository {
	private $wpdb;

	public function __construct( $wpdb = null ) {
		if ( $wpdb === null ) {
			global $wpdb;
		}
		$this->wpdb = $wpdb;
	}

	public function get_table(): string {
		return $this->wpdb->prefix . 'ems_volunteers';
	}

	public function get_availability_table(): string {
		return $this->wpdb->prefix . 'ems_volunteer_availability';
	}

	public static function normalize_email( string $email ): string {
		$sanitized = function_exists( 'sanitize_email' ) ? sanitize_email( $email ) : trim( $email );
		return strtolower( trim( (string) $sanitized ) );
	}

	public function save_volunteer( array $data, bool $is_admin = false ): array {
		$email = self::normalize_email( (string) ( $data['email'] ?? '' ) );
		if ( empty( $email ) ) {
			throw new \Exception( 'Email is required for volunteer signup.' );
		}

		$table    = $this->get_table();
		$existing = $this->wpdb->get_row(
			$this->wpdb->prepare( "SELECT * FROM {$table} WHERE LOWER(email) = %s", $email )
		);

		$now = current_time( 'mysql' );

		$first_name = sanitize_text_field( (string) ( $data['first_name'] ?? $data['firstName'] ?? '' ) );
		$last_name  = sanitize_text_field( (string) ( $data['last_name'] ?? $data['lastName'] ?? '' ) );
		$phone      = sanitize_text_field( (string) ( $data['phone'] ?? '' ) );

		$fields = array(
			'first_name'      => $first_name,
			'last_name'       => $last_name,
			'email'           => $email,
			'phone'           => $phone,
			'dbs_number'      => sanitize_text_field( (string) ( $data['dbs_number'] ?? '' ) ),
			'qualifications'  => isset( $data['qualifications'] ) ? wp_json_encode( $data['qualifications'] ) : null,
			'preferred_roles' => isset( $data['preferred_roles'] ) ? wp_json_encode( $data['preferred_roles'] ) : null,
			'constraints'     => isset( $data['constraints'] ) ? ( is_array( $data['constraints'] ) ? wp_json_encode( $data['constraints'] ) : $data['constraints'] ) : null,
			'updated_at'      => $now,
		);

		// Additive Phase 2A fields (only set when provided or when creating/updating via portal).
		if ( array_key_exists( 'holds_adult_role', $data ) || array_key_exists( 'holdsAdultRole', $data ) ) {
			$raw_adult = $data['holds_adult_role'] ?? $data['holdsAdultRole'] ?? null;
			if ( $raw_adult === null || $raw_adult === '' ) {
				$fields['holds_adult_role'] = null;
			} else {
				$fields['holds_adult_role'] = filter_var( $raw_adult, FILTER_VALIDATE_BOOLEAN ) ? 1 : 0;
			}
		}

		if ( array_key_exists( 'scouts_membership_number', $data ) || array_key_exists( 'scoutsMembershipNumber', $data ) ) {
			$mem_num = sanitize_text_field( (string) ( $data['scouts_membership_number'] ?? $data['scoutsMembershipNumber'] ?? '' ) );
			$fields['scouts_membership_number'] = $mem_num !== '' ? $mem_num : null;
		}

		if ( array_key_exists( 'holds_scouts_pvg', $data ) || array_key_exists( 'holdsScoutsPvg', $data ) || ( isset( $fields['holds_adult_role'] ) && $fields['holds_adult_role'] === 1 ) ) {
			if ( isset( $fields['holds_adult_role'] ) && $fields['holds_adult_role'] === 1 ) {
				$fields['holds_scouts_pvg'] = null;
			} else {
				$pvg = sanitize_key( (string) ( $data['holds_scouts_pvg'] ?? $data['holdsScoutsPvg'] ?? '' ) );
				$fields['holds_scouts_pvg'] = $pvg !== '' ? $pvg : null;
			}
		}

		if ( array_key_exists( 'permits_qualifications_json', $data ) ) {
			$fields['permits_qualifications_json'] = is_string( $data['permits_qualifications_json'] )
				? $data['permits_qualifications_json']
				: wp_json_encode( $data['permits_qualifications_json'] );
		} elseif ( array_key_exists( 'permits_qualifications', $data ) || array_key_exists( 'permitsQualifications', $data ) ) {
			$permits_val = $data['permits_qualifications'] ?? $data['permitsQualifications'];
			$fields['permits_qualifications_json'] = wp_json_encode( $permits_val );
		}

		if ( array_key_exists( 'non_event_roles_json', $data ) ) {
			$fields['non_event_roles_json'] = is_string( $data['non_event_roles_json'] )
				? $data['non_event_roles_json']
				: wp_json_encode( $data['non_event_roles_json'] );
		} elseif ( array_key_exists( 'non_event_roles', $data ) || array_key_exists( 'nonEventRoles', $data ) ) {
			$roles_val = $data['non_event_roles'] ?? $data['nonEventRoles'];
			$fields['non_event_roles_json'] = wp_json_encode( array_values( (array) $roles_val ) );
		}

		$limit_keys = array(
			'max_practice_events'  => 'maxPracticeEvents',
			'max_qualifier_events' => 'maxQualifierEvents',
			'max_total_events'     => 'maxTotalEvents',
		);
		foreach ( $limit_keys as $snake => $camel ) {
			if ( array_key_exists( $snake, $data ) || array_key_exists( $camel, $data ) ) {
				$fields[ $snake ] = $this->parse_nullable_non_negative_int( $data[ $snake ] ?? $data[ $camel ] ?? null );
			}
		}

		if ( $is_admin ) {
			if ( isset( $data['osm_user_id'] ) ) {
				$fields['osm_user_id'] = (int) $data['osm_user_id'];
			}
			if ( isset( $data['user_id'] ) ) {
				$fields['user_id'] = (int) $data['user_id'];
			}
		}

		$is_new = false;
		if ( $existing ) {
			if ( ! $is_admin ) {
				// Prevent unauthenticated overwrite of DBS number if empty in new submission
				if ( ! empty( $existing->dbs_number ) && empty( $fields['dbs_number'] ) ) {
					$fields['dbs_number'] = $existing->dbs_number;
				}
				// Preserve existing user_id and osm_user_id linkages
				if ( isset( $existing->user_id ) && $existing->user_id !== null ) {
					$fields['user_id'] = (int) $existing->user_id;
				}
				if ( isset( $existing->osm_user_id ) && $existing->osm_user_id !== null ) {
					$fields['osm_user_id'] = (int) $existing->osm_user_id;
				}
			}

			$this->wpdb->update(
				$table,
				$fields,
				array( 'id' => $existing->id )
			);
			$fields['id'] = (int) $existing->id;
		} else {
			$is_new               = true;
			$fields['created_at'] = $now;
			$this->wpdb->insert( $table, $fields );
			$fields['id'] = (int) $this->wpdb->insert_id;
		}

		$fields['is_new'] = $is_new;

		return $fields;
	}

	public function save_availability( int $volunteer_id, int $expedition_post_id, array $shifts, string $signup_type = 'part' ): void {
		$table = $this->get_availability_table();

		// Clear existing availability for this volunteer and expedition
		$this->wpdb->query(
			$this->wpdb->prepare(
				"DELETE FROM {$table} WHERE volunteer_id = %d AND expedition_post_id = %d",
				$volunteer_id,
				$expedition_post_id
			)
		);

		$now = current_time( 'mysql' );

		// Insert new records
		foreach ( $shifts as $shift ) {
			$this->wpdb->insert(
				$table,
				array(
					'volunteer_id'       => $volunteer_id,
					'expedition_post_id' => $expedition_post_id,
					'date'               => sanitize_text_field( $shift['date'] ),
					'overnight'          => empty( $shift['overnight'] ) ? 0 : 1,
					'confirmed'          => 0,
					'updated_at'         => $now,
					'signup_type'        => sanitize_text_field( $signup_type ),
				)
			);
		}
	}

	/**
	 * Saves portal availability entries (Yes / No / If Needed + Full / Partial + notes).
	 * Clears partial_notes and partial_details_json when status is 'no' or scope is 'full'.
	 *
	 * @param int                             $volunteer_id
	 * @param array<int, array<string,mixed>> $entries
	 */
	public function save_portal_availability( int $volunteer_id, array $entries ): void {
		$table = $this->get_availability_table();
		$now   = current_time( 'mysql' );

		foreach ( $entries as $entry ) {
			$expedition_id = (int) ( $entry['expeditionId'] ?? $entry['expedition_post_id'] ?? 0 );
			if ( $expedition_id <= 0 ) {
				continue;
			}

			$status = sanitize_key( (string) ( $entry['status'] ?? $entry['availability_status'] ?? 'no' ) );
			if ( ! in_array( $status, array( 'yes', 'no', 'if_needed' ), true ) ) {
				$status = 'no';
			}

			$scope = sanitize_key( (string) ( $entry['attendanceScope'] ?? $entry['attendance_scope'] ?? 'full' ) );
			if ( ! in_array( $scope, array( 'full', 'partial' ), true ) ) {
				$scope = 'full';
			}

			$partial_notes = null;
			$partial_json  = null;
			if ( $status !== 'no' && $scope === 'partial' ) {
				$raw_notes     = trim( sanitize_textarea_field( (string) ( $entry['partialNotes'] ?? $entry['partial_notes'] ?? '' ) ) );
				$partial_notes = $raw_notes !== '' ? $raw_notes : null;
				if ( isset( $entry['partialDetails'] ) && is_array( $entry['partialDetails'] ) ) {
					$partial_json = wp_json_encode( $entry['partialDetails'] );
				}
			} else {
				// Switching to 'no' or 'full' clears partial notes.
				$scope = 'full';
			}

			$event_date = sanitize_text_field( (string) ( $entry['date'] ?? '' ) );
			if ( $event_date === '' && function_exists( 'get_post_meta' ) ) {
				$event_date = (string) get_post_meta( $expedition_id, 'ems_start_date', true );
			}
			if ( $event_date === '' ) {
				$event_date = current_time( 'Y-m-d' );
			}

			$existing = $this->wpdb->get_row(
				$this->wpdb->prepare(
					"SELECT id, confirmed, confirmed_by FROM {$table} WHERE volunteer_id = %d AND expedition_post_id = %d LIMIT 1",
					$volunteer_id,
					$expedition_id
				)
			);

			$row_data = array(
				'volunteer_id'         => $volunteer_id,
				'expedition_post_id'   => $expedition_id,
				'date'                 => $event_date,
				'overnight'            => ( $status !== 'no' && $scope === 'full' ) ? 1 : 0,
				'signup_type'          => $scope === 'partial' ? 'part' : 'full',
				'availability_status'  => $status,
				'attendance_scope'     => $scope,
				'partial_notes'        => $partial_notes,
				'partial_details_json' => $partial_json,
				'updated_at'           => $now,
			);

			if ( $existing ) {
				$this->wpdb->update(
					$table,
					$row_data,
					array( 'id' => (int) $existing->id )
				);
			} else {
				$row_data['confirmed']    = 0;
				$row_data['confirmed_by'] = null;
				$this->wpdb->insert( $table, $row_data );
			}
		}
	}

	public function find_by_id( int $id ): ?array {
		$v_table = $this->get_table();
		$row     = $this->wpdb->get_row(
			$this->wpdb->prepare( "SELECT * FROM {$v_table} WHERE id = %d", $id ),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return null;
		}
		return $this->hydrate_volunteer( $row );
	}

	public function find_by_email( string $email ): ?array {
		$normalized = self::normalize_email( $email );
		if ( $normalized === '' ) {
			return null;
		}
		$v_table = $this->get_table();
		$row     = $this->wpdb->get_row(
			$this->wpdb->prepare( "SELECT * FROM {$v_table} WHERE LOWER(email) = %s LIMIT 1", $normalized ),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return null;
		}
		return $this->hydrate_volunteer( $row );
	}

	public function find_by_user_id( int $user_id ): ?array {
		if ( $user_id <= 0 ) {
			return null;
		}
		$v_table = $this->get_table();
		$row     = $this->wpdb->get_row(
			$this->wpdb->prepare( "SELECT * FROM {$v_table} WHERE user_id = %d LIMIT 1", $user_id ),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return null;
		}
		return $this->hydrate_volunteer( $row );
	}

	public function confirm_availability( int $id, int $confirmed ): bool {
		$table   = $this->get_availability_table();
		$user_id = get_current_user_id();
		$now     = current_time( 'mysql' );

		$updated = $this->wpdb->update(
			$table,
			array(
				'confirmed'    => $confirmed,
				'confirmed_by' => $confirmed !== 0 ? $user_id : null,
				'updated_at'   => $now,
			),
			array( 'id' => $id )
		);

		if ( ! $updated ) {
			return false;
		}

		// Fetch row info to enforce double-booking lock rules
		$row = $this->wpdb->get_row(
			$this->wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id )
		);

		if ( $row ) {
			if ( $confirmed === 1 ) {
				// Find all dates this volunteer is assigned to on this event
				$assigned_dates = $this->wpdb->get_col(
					$this->wpdb->prepare(
						"SELECT DISTINCT date FROM {$table} WHERE volunteer_id = %d AND expedition_post_id = %d AND confirmed = 1",
						$row->volunteer_id,
						$row->expedition_post_id
					)
				);

				if ( ! empty( $assigned_dates ) ) {
					$placeholders = implode( ',', array_fill( 0, count( $assigned_dates ), '%s' ) );
					// Lock out alternatives for all overlapping dates
					$this->wpdb->query(
						$this->wpdb->prepare(
							"UPDATE {$table} SET confirmed = -1 WHERE volunteer_id = %d AND expedition_post_id != %d AND confirmed = 0 AND date IN ({$placeholders})",
							$row->volunteer_id,
							$row->expedition_post_id,
							...$assigned_dates
						)
					);
				}
			} elseif ( $confirmed === 0 ) {
				// Find dates that are no longer confirmed on this event
				$released_dates = $this->wpdb->get_col(
					$this->wpdb->prepare(
						"SELECT DISTINCT date FROM {$table} WHERE volunteer_id = %d AND expedition_post_id = %d AND confirmed = 0",
						$row->volunteer_id,
						$row->expedition_post_id
					)
				);

				if ( ! empty( $released_dates ) ) {
					// Release lockout: Reset other conflicted events back to 0 (unless locked by another confirmed event)
					foreach ( $released_dates as $date ) {
						$has_other_confirmed = $this->wpdb->get_var(
							$this->wpdb->prepare(
								"SELECT COUNT(*) FROM {$table} WHERE volunteer_id = %d AND date = %s AND confirmed = 1",
								$row->volunteer_id,
								$date
							)
						);
						if ( ! $has_other_confirmed ) {
							$this->wpdb->query(
								$this->wpdb->prepare(
									"UPDATE {$table} SET confirmed = 0 WHERE volunteer_id = %d AND date = %s AND confirmed = -1",
									$row->volunteer_id,
									$date
								)
							);
						}
					}
				}
			}
		}

		return true;
	}

	public function get_volunteers(): array {
		$v_table    = $this->get_table();
		$volunteers = $this->wpdb->get_results( "SELECT * FROM {$v_table}", ARRAY_A );
		if ( empty( $volunteers ) ) {
			return array();
		}

		foreach ( $volunteers as &$v ) {
			$v = $this->hydrate_volunteer( $v );
		}

		return $volunteers;
	}

	private function hydrate_volunteer( array $v ): array {
		$a_table = $this->get_availability_table();

		$v['id']              = (int) $v['id'];
		$v['osm_user_id']     = ! empty( $v['osm_user_id'] ) ? (int) $v['osm_user_id'] : null;
		$v['user_id']         = ! empty( $v['user_id'] ) ? (int) $v['user_id'] : null;
		$v['qualifications']  = ! empty( $v['qualifications'] ) ? ( json_decode( (string) $v['qualifications'], true ) ?: array() ) : array();
		$v['preferred_roles'] = ! empty( $v['preferred_roles'] ) ? ( json_decode( (string) $v['preferred_roles'], true ) ?: array() ) : array();
		$v['constraints']     = ! empty( $v['constraints'] ) ? ( json_decode( (string) $v['constraints'], true ) ?: array() ) : array();

		$v['holds_adult_role']         = isset( $v['holds_adult_role'] ) && $v['holds_adult_role'] !== null
			? (bool) (int) $v['holds_adult_role']
			: null;
		$v['scouts_membership_number'] = $v['scouts_membership_number'] ?? null;
		$v['holds_scouts_pvg']         = $v['holds_scouts_pvg'] ?? null;

		$permits_decoded = ! empty( $v['permits_qualifications_json'] )
			? json_decode( (string) $v['permits_qualifications_json'], true )
			: null;
		$v['permits_qualifications'] = is_array( $permits_decoded ) ? $permits_decoded : array( 'slugs' => array(), 'other_details' => '' );

		$non_event_decoded = ! empty( $v['non_event_roles_json'] )
			? json_decode( (string) $v['non_event_roles_json'], true )
			: null;
		$v['non_event_roles']      = is_array( $non_event_decoded ) ? $non_event_decoded : array();
		$v['max_practice_events']  = $this->parse_nullable_non_negative_int( $v['max_practice_events'] ?? null );
		$v['max_qualifier_events'] = $this->parse_nullable_non_negative_int( $v['max_qualifier_events'] ?? null );
		$v['max_total_events']     = $this->parse_nullable_non_negative_int( $v['max_total_events'] ?? null );

		$availability = $this->wpdb->get_results(
			$this->wpdb->prepare( "SELECT * FROM {$a_table} WHERE volunteer_id = %d", $v['id'] ),
			ARRAY_A
		);

		$v['availability'] = is_array( $availability ) ? $availability : array();
		foreach ( $v['availability'] as &$avail ) {
			$avail['id']                  = (int) $avail['id'];
			$avail['volunteer_id']        = (int) $avail['volunteer_id'];
			$avail['user_id']             = ! empty( $avail['user_id'] ) ? (int) $avail['user_id'] : null;
			$avail['expedition_post_id']  = (int) $avail['expedition_post_id'];
			$avail['overnight']           = (int) $avail['overnight'];
			$avail['confirmed']           = (int) $avail['confirmed'];
			$avail['confirmed_by']        = ! empty( $avail['confirmed_by'] ) ? (int) $avail['confirmed_by'] : null;
			$avail['signup_type']         = $avail['signup_type'] ?? 'part';
			$avail['availability_status'] = $avail['availability_status'] ?? 'yes';
			$avail['attendance_scope']    = $avail['attendance_scope'] ?? 'full';
			$avail['partial_notes']       = $avail['partial_notes'] ?? null;
			$avail['partial_details']     = ! empty( $avail['partial_details_json'] )
				? ( json_decode( (string) $avail['partial_details_json'], true ) ?: null )
				: null;
		}

		return $v;
	}

	/**
	 * Parses a nullable non-negative integer from DB/request input.
	 *
	 * @param mixed $value
	 */
	private function parse_nullable_non_negative_int( mixed $value ): ?int {
		if ( $value === null || $value === '' ) {
			return null;
		}
		if ( is_int( $value ) ) {
			return $value >= 0 ? $value : null;
		}
		if ( is_string( $value ) ) {
			$trimmed = trim( $value );
			if ( $trimmed === '' || ! ctype_digit( $trimmed ) ) {
				return null;
			}
			return (int) $trimmed;
		}
		if ( is_numeric( $value ) ) {
			$int_val = (int) $value;
			return $int_val >= 0 ? $int_val : null;
		}
		return null;
	}
}
