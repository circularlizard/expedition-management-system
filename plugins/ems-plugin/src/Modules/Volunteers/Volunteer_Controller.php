<?php
namespace EMS\Modules\Volunteers;

use EMS\Core\Event_Bus;
use EMS\Core\Feature_Flags;
use EMS\Data\Expedition_Repository;
use EMS\Data\Volunteer_Repository;

class Volunteer_Controller {
	private Volunteer_Repository $repo;
	private Expedition_Repository $expeditions_repo;
	private Volunteer_Magic_Link $magic_link;

	public function __construct(
		?Volunteer_Repository $repo = null,
		?Expedition_Repository $expeditions_repo = null,
		?Volunteer_Magic_Link $magic_link = null
	) {
		$this->repo             = $repo ?: new Volunteer_Repository();
		$this->expeditions_repo = $expeditions_repo ?: new Expedition_Repository();
		$this->magic_link       = $magic_link ?: new Volunteer_Magic_Link();
	}

	public function register_routes(): void {
		register_rest_route(
			'ems/v1',
			'/volunteers',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_volunteers' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			'ems/v1',
			'/volunteers/signup',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'signup' ),
				'permission_callback' => '__return_true', // Public endpoint
			)
		);

		register_rest_route(
			'ems/v1',
			'/volunteers/events',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_public_events' ),
				'permission_callback' => '__return_true', // Public endpoint
			)
		);

		register_rest_route(
			'ems/v1',
			'/volunteers/portal-state',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_portal_state' ),
				'permission_callback' => '__return_true', // Public endpoint (token or session)
			)
		);

		register_rest_route(
			'ems/v1',
			'/volunteers/assign',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'assign' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			'ems/v1',
			'/volunteers/save',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save_volunteer_admin' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			'ems/v1',
			'/volunteers/availability',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save_availability_admin' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			'ems/v1',
			'/volunteers/settings',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_portal_settings' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_portal_settings' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);
	}

	private function check_feature_enabled(): ?\WP_Error {
		if ( ! Feature_Flags::is_enabled( 'volunteers' ) ) {
			return new \WP_Error(
				'ems_volunteers_disabled',
				'Volunteer portal is currently unavailable.',
				array( 'status' => 503 )
			);
		}
		return null;
	}

	public function get_public_events( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->check_feature_enabled() ) {
			return $err;
		}

		$scope  = trim( (string) $request->get_param( 'scope' ) );
		$events = $this->get_public_events_list();
		if ( $scope !== '' ) {
			$normalized_scope = self::normalize_scope_slug( $scope );
			if ( $normalized_scope !== '' ) {
				$events = array_values(
					array_filter(
						$events,
						static fn( array $ev ): bool => self::event_matches_scope( $ev, $normalized_scope )
					)
				);
			}
		}

		return new \WP_REST_Response( array( 'events' => $events ), 200 );
	}

	/**
	 * Returns upcoming Training, Practice, and Qualifier expeditions filtered against site timezone.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function get_public_events_list(): array {
		$today      = $this->get_site_today();
		$raw_events = $this->expeditions_repo->list_all_chronological();
		$events     = array();

		foreach ( $raw_events as $event ) {
			$status = strtolower( trim( (string) ( $event['ems_status'] ?? '' ) ) );
			if ( $status === 'archived' ) {
				continue;
			}

			$raw_excluded = $event['_ems_exclude_from_volunteer_portal'] ?? '0';
			$is_excluded  = $raw_excluded === true || $raw_excluded === 1 || $raw_excluded === '1' || $raw_excluded === 'true';
			if ( $is_excluded ) {
				continue;
			}

			$stage = strtolower( trim( (string) ( $event['ems_type'] ?? '' ) ) );
			if ( $stage === 'qualifying' ) {
				$stage = 'qualifier';
			}
			if ( ! in_array( $stage, Volunteer_Constants::ALLOWED_EVENT_STAGES, true ) ) {
				continue;
			}

			$start_date = trim( (string) ( $event['ems_start_date'] ?? '' ) );
			$end_date   = trim( (string) ( $event['ems_end_date'] ?? '' ) );
			$cutoff     = $end_date !== '' ? $end_date : $start_date;

			// Filter out past expeditions evaluated against site timezone.
			if ( $cutoff !== '' && $cutoff < $today ) {
				continue;
			}

			$details = trim( (string) ( $event['ems_joining_instructions'] ?? '' ) );
			if ( $details === '' ) {
				$details = trim( (string) ( $event['ems_route_info'] ?? '' ) );
			}

			$raw_level        = strtolower( trim( (string) ( $event['ems_level'] ?? '' ) ) );
			$raw_trans        = strtolower( trim( (string) ( $event['ems_transport'] ?? '' ) ) );
			$raw_location     = trim( (string) ( $event['ems_start_location'] ?? '' ) );
			$general_location = trim( (string) ( $event['ems_general_location'] ?? $event['ems_location_name'] ?? '' ) );
			if ( $general_location === '' && $raw_location !== '' && ! preg_match( '/^-?\d+(?:\.\d+)?\s*,\s*-?\d+(?:\.\d+)?$/', $raw_location ) ) {
				$general_location = $raw_location;
			}

			$raw_scopes = (string) ( $event['ems_volunteer_scopes'] ?? '' );
			$scopes     = array();
			if ( $raw_scopes !== '' ) {
				foreach ( preg_split( '/[\s,;]+/', $raw_scopes ) ?: array() as $token ) {
					$slug = self::normalize_scope_slug( $token );
					if ( $slug !== '' && ! in_array( $slug, $scopes, true ) ) {
						$scopes[] = $slug;
					}
				}
			}

			$events[] = array(
				'id'              => (int) $event['ID'],
				'title'           => (string) ( $event['post_title'] ?? '' ),
				'code'            => (string) ( $event['ems_event_code'] ?? $event['ems_expedition_code'] ?? '' ),
				'stage'           => $stage,
				'awardLevel'      => $raw_level !== '' ? ucfirst( $raw_level ) : '',
				'transportMode'   => $raw_trans !== '' ? ucfirst( $raw_trans ) : '',
				'startDate'       => $start_date,
				'endDate'         => $end_date,
				'startTime'       => trim( (string) ( $event['ems_start_time'] ?? '' ) ),
				'endTime'         => trim( (string) ( $event['ems_end_time'] ?? '' ) ),
				'location'        => $raw_location,
				'generalLocation' => $general_location,
				'details'         => $details,
				'scopes'          => $scopes,
			);
		}

		return $events;
	}

	private static function normalize_scope_slug( string $raw ): string {
		$slug = strtolower( trim( $raw ) );
		$slug = preg_replace( '/[^a-z0-9]+/', '-', $slug ) ?? '';
		return trim( $slug, '-' );
	}

	/**
	 * @param array<string, mixed> $event
	 */
	private static function event_matches_scope( array $event, string $normalized_scope ): bool {
		$scopes = is_array( $event['scopes'] ?? null ) ? $event['scopes'] : array();
		if ( ! empty( $scopes ) ) {
			foreach ( $scopes as $tag ) {
				if ( self::normalize_scope_slug( (string) $tag ) === $normalized_scope ) {
					return true;
				}
			}
			return false;
		}

		$haystack_parts = array(
			(string) ( $event['title'] ?? '' ),
			(string) ( $event['code'] ?? '' ),
			(string) ( $event['generalLocation'] ?? '' ),
			(string) ( $event['location'] ?? '' ),
		);
		$haystack = self::normalize_scope_slug( implode( ' ', $haystack_parts ) );
		if ( $haystack === '' ) {
			return false;
		}
		return $haystack === $normalized_scope || str_contains( '-' . $haystack . '-', '-' . $normalized_scope . '-' );
	}

	public function get_portal_state( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->check_feature_enabled() ) {
			return $err;
		}

		$token              = trim( (string) $request->get_param( 'token' ) );
		$authenticatedEmail = $this->get_authenticated_user_email();
		$volunteer          = null;

		if ( $token !== '' ) {
			$verified = $this->magic_link->verify( $token );
			if ( $verified === null ) {
				return new \WP_Error(
					'ems_invalid_magic_link',
					'This magic link is invalid or has expired.',
					array( 'status' => 403 )
				);
			}

			$volunteer = $this->repo->find_by_id( $verified['volunteer_id'] );
			if ( $volunteer === null || Volunteer_Repository::normalize_email( (string) ( $volunteer['email'] ?? '' ) ) !== $verified['email'] ) {
				return new \WP_Error(
					'ems_invalid_magic_link',
					'This magic link does not match an active volunteer record.',
					array( 'status' => 403 )
				);
			}
		} elseif ( $authenticatedEmail !== null ) {
			$user_id   = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
			$volunteer = $user_id > 0 ? $this->repo->find_by_user_id( $user_id ) : null;
			if ( $volunteer === null ) {
				$volunteer = $this->repo->find_by_email( $authenticatedEmail );
			}
		}

		$emailMismatch = false;
		$accountExists = false;
		$profile       = null;
		$availability  = array();

		if ( $volunteer !== null ) {
			$recordEmail = Volunteer_Repository::normalize_email( (string) ( $volunteer['email'] ?? '' ) );
			if ( $authenticatedEmail !== null && $recordEmail !== '' && $authenticatedEmail !== $recordEmail ) {
				// Never merge mismatched login and volunteer record emails.
				$emailMismatch = true;
			}
			$accountExists = $recordEmail !== '' && function_exists( 'email_exists' ) ? (bool) email_exists( $recordEmail ) : false;

			$permits_raw = $volunteer['permits_qualifications'] ?? array( 'slugs' => array(), 'other_details' => '' );
			$non_event   = (array) ( $volunteer['non_event_roles'] ?? array() );

			foreach ( (array) ( $volunteer['availability'] ?? array() ) as $avail ) {
				$exp_id          = (int) ( $avail['expedition_post_id'] ?? 0 );
				$partial_details = is_array( $avail['partial_details'] ?? null ) ? $avail['partial_details'] : null;
				$is_partial      = ( $avail['availability_status'] ?? 'yes' ) !== 'no'
					&& ( $avail['attendance_scope'] ?? 'full' ) === 'partial';
				$partial_days    = $is_partial && is_array( $partial_details['days'] ?? null )
					? array_values( array_filter( array_map( 'strval', $partial_details['days'] ) ) )
					: array();
				$raw_overnight   = $is_partial
					? sanitize_key( (string) ( $partial_details['canStayOvernight'] ?? '' ) )
					: '';
				$partial_overnight = in_array( $raw_overnight, array( 'yes', 'no', 'unsure' ), true )
					? $raw_overnight
					: '';
				$partial_nights  = $is_partial && $partial_overnight !== 'no' && is_array( $partial_details['nights'] ?? null )
					? array_values( array_filter( array_map( 'strval', $partial_details['nights'] ) ) )
					: array();
				$availability[]  = array(
					'expeditionId'     => $exp_id,
					'expeditionPostId' => $exp_id,
					'status'           => (string) ( $avail['availability_status'] ?? 'yes' ),
					'attendanceScope'  => (string) ( $avail['attendance_scope'] ?? 'full' ),
					'partialDays'      => $partial_days,
					'partialNights'    => $partial_nights,
					'partialOvernight' => $partial_overnight,
					'partialNotes'     => $avail['partial_notes'] ?? '',
					'partialDetails'   => $partial_details,
				);
			}

			$derived_pathway = ! empty( $availability ) && ! empty( $non_event )
				? 'both'
				: ( ! empty( $non_event ) && empty( $availability ) ? 'non_event' : 'expeditions' );

			$profile = array(
				'id'                     => (int) $volunteer['id'],
				'pathway'                => $derived_pathway,
				'firstName'              => (string) ( $volunteer['first_name'] ?? '' ),
				'lastName'               => (string) ( $volunteer['last_name'] ?? '' ),
				'email'                  => $recordEmail,
				'phone'                  => (string) ( $volunteer['phone'] ?? '' ),
				'holdsAdultRole'         => $volunteer['holds_adult_role'] ?? null,
				'scoutsMembershipNumber' => $volunteer['scouts_membership_number'] ?? null,
				'holdsScoutsPvg'         => $volunteer['holds_scouts_pvg'] ?? null,
				'permitsQualifications'  => array_values( array_intersect( (array) ( $permits_raw['slugs'] ?? array() ), array_keys( Volunteer_Constants::canonical_permits() ) ) ),
				'permitsOtherDetails'    => (string) ( $permits_raw['other_details'] ?? '' ),
				'nonEventRoles'          => $non_event,
				'maxPracticeEvents'      => $volunteer['max_practice_events'] ?? null,
				'maxQualifierEvents'     => $volunteer['max_qualifier_events'] ?? null,
				'maxTotalEvents'         => $volunteer['max_total_events'] ?? null,
			);
		}

		return new \WP_REST_Response(
			array(
				'mode'               => $volunteer !== null ? 'returning' : 'new',
				'profile'            => $profile,
				'availability'       => $availability,
				'events'             => $this->get_public_events_list(),
				'emailMismatch'      => $emailMismatch,
				'accountExists'      => $accountExists,
				'magicTokenValid'    => true,
				'authenticatedEmail' => $authenticatedEmail,
				'nonEventRoles'      => array_map(
					static function ( array $role ): array {
						$role['infoUrl'] = $role['info_url'];
						return $role;
					},
					Volunteer_Constants::get_non_event_roles( true )
				),
				'permitsCatalog'     => Volunteer_Constants::grouped_permits(),
			),
			200
		);
	}

	public function check_permission(): bool {
		return current_user_can( 'manage_options' );
	}

	public function get_volunteers( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->check_feature_enabled() ) {
			return $err;
		}
		$data = $this->repo->get_volunteers();
		return new \WP_REST_Response( $data, 200 );
	}

	public function signup( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->check_feature_enabled() ) {
			return $err;
		}

		$params = $request->get_json_params() ?: array();

		// Prevent privilege escalation: never trust client-supplied user_id or osm_user_id on public signup.
		unset( $params['user_id'], $params['osm_user_id'] );

		// If a magic-link token is provided, strictly verify it.
		$token = trim( (string) ( $params['token'] ?? '' ) );
		if ( $token !== '' ) {
			$verified = $this->magic_link->verify( $token );
			if ( $verified === null ) {
				return new \WP_Error(
					'ems_invalid_magic_link',
					'This magic link is invalid or has expired.',
					array( 'status' => 403 )
				);
			}
		}

		// Normalize email case-insensitively.
		if ( isset( $params['email'] ) ) {
			$params['email'] = Volunteer_Repository::normalize_email( (string) $params['email'] );
		}

		$is_portal_payload = array_key_exists( 'pathway', $params )
			|| array_key_exists( 'holdsAdultRole', $params )
			|| array_key_exists( 'holds_adult_role', $params )
			|| array_key_exists( 'availability', $params )
			|| array_key_exists( 'nonEventRoles', $params )
			|| array_key_exists( 'non_event_roles', $params )
			|| array_key_exists( 'permitsQualifications', $params )
			|| array_key_exists( 'permits_qualifications', $params )
			|| array_key_exists( 'maxPracticeEvents', $params )
			|| array_key_exists( 'max_practice_events', $params )
			|| array_key_exists( 'maxQualifierEvents', $params )
			|| array_key_exists( 'max_qualifier_events', $params )
			|| array_key_exists( 'maxTotalEvents', $params )
			|| array_key_exists( 'max_total_events', $params );

		$pathway = sanitize_key( (string) ( $params['pathway'] ?? 'expeditions' ) );
		if ( $is_portal_payload && ! in_array( $pathway, Volunteer_Constants::PATHWAYS, true ) ) {
			return new \WP_Error(
				'ems_invalid_pathway',
				'Invalid volunteer pathway.',
				array( 'status' => 400 )
			);
		}

		$validated_permits = array( 'slugs' => array(), 'other_details' => '' );
		$validated_roles   = array();
		$validated_avail   = array();
		$holds_adult_role  = null;
		$membership_num    = null;
		$holds_pvg         = null;
		$event_limits      = array(
			'max_practice_events'  => null,
			'max_qualifier_events' => null,
			'max_total_events'     => null,
		);

		if ( $is_portal_payload ) {
			// Conditional compliance validation.
			$raw_adult = $params['holdsAdultRole'] ?? $params['holds_adult_role'] ?? null;
			if ( $raw_adult !== null && $raw_adult !== '' ) {
				$holds_adult_role = filter_var( $raw_adult, FILTER_VALIDATE_BOOLEAN );
				$membership_num   = trim( sanitize_text_field( (string) ( $params['scoutsMembershipNumber'] ?? $params['scouts_membership_number'] ?? '' ) ) );

				if ( $holds_adult_role ) {
					if ( $membership_num === '' ) {
						return new \WP_Error(
							'ems_membership_number_required',
							'Scouts Membership Number is required when you hold an adult role in Scouts.',
							array( 'status' => 400 )
						);
					}
					$holds_pvg = null;
				} else {
					$raw_pvg = sanitize_key( (string) ( $params['holdsScoutsPvg'] ?? $params['holds_scouts_pvg'] ?? '' ) );
					if ( $raw_pvg !== '' && ! in_array( $raw_pvg, Volunteer_Constants::PVG_STATUSES, true ) ) {
						return new \WP_Error(
							'ems_invalid_pvg_status',
							'Invalid Scouts PVG status.',
							array( 'status' => 400 )
						);
					}
					$holds_pvg = $raw_pvg !== '' ? $raw_pvg : null;
				}
			}

			// Canonical permits validation (rejects winter/climbing/unknown permits).
			$raw_permits   = $params['permitsQualifications'] ?? $params['permits_qualifications'] ?? array();
			$permit_slugs  = is_array( $raw_permits ) && isset( $raw_permits['slugs'] )
				? (array) $raw_permits['slugs']
				: (array) $raw_permits;
			$other_details = trim( sanitize_text_field( (string) (
				$params['permitsOtherDetails']
				?? $params['otherPermitDetails']
				?? $params['other_permit_details']
				?? ( is_array( $raw_permits ) ? ( $raw_permits['other_details'] ?? '' ) : '' )
			) ) );

			$canonical_keys = array_keys( Volunteer_Constants::canonical_permits() );
			foreach ( $permit_slugs as $slug ) {
				$clean_slug = sanitize_key( (string) $slug );
				if ( $clean_slug === '' ) {
					continue;
				}
				if ( ! in_array( $clean_slug, $canonical_keys, true ) ) {
					return new \WP_Error(
						'ems_invalid_permit',
						sprintf( 'Invalid permit or qualification: %s', $clean_slug ),
						array( 'status' => 400 )
					);
				}
				$validated_permits['slugs'][] = $clean_slug;
			}
			$validated_permits['slugs']         = array_values( array_unique( $validated_permits['slugs'] ) );
			$validated_permits['other_details'] = $other_details;

			// Non-event roles validation.
			$raw_roles      = (array) ( $params['nonEventRoles'] ?? $params['non_event_roles'] ?? array() );
			$allowed_roles  = array_column( Volunteer_Constants::get_non_event_roles( false ), 'slug' );
			foreach ( $raw_roles as $role_slug ) {
				$clean_role = sanitize_key( (string) $role_slug );
				if ( $clean_role === '' ) {
					continue;
				}
				if ( ! in_array( $clean_role, $allowed_roles, true ) ) {
					return new \WP_Error(
						'ems_invalid_non_event_role',
						sprintf( 'Invalid non-event role: %s', $clean_role ),
						array( 'status' => 400 )
					);
				}
				$validated_roles[] = $clean_role;
			}
			$validated_roles = array_values( array_unique( $validated_roles ) );

			// Availability normalization.
			if ( $pathway !== 'non_event' && isset( $params['availability'] ) && is_array( $params['availability'] ) ) {
				foreach ( $params['availability'] as $item ) {
					if ( ! is_array( $item ) ) {
						continue;
					}
					$exp_id = (int) ( $item['expeditionId'] ?? $item['expeditionPostId'] ?? $item['expedition_post_id'] ?? 0 );
					if ( $exp_id <= 0 ) {
						continue;
					}
					$avail_status = sanitize_key( (string) ( $item['status'] ?? $item['availability_status'] ?? 'no' ) );
					if ( ! in_array( $avail_status, Volunteer_Constants::AVAILABILITY_STATUSES, true ) ) {
						return new \WP_Error(
							'ems_invalid_availability_status',
							'Invalid availability status.',
							array( 'status' => 400 )
						);
					}
					$scope = sanitize_key( (string) ( $item['attendanceScope'] ?? $item['attendance_scope'] ?? 'full' ) );
					if ( ! in_array( $scope, Volunteer_Constants::ATTENDANCE_SCOPES, true ) ) {
						$scope = 'full';
					}
					$is_partial   = $avail_status !== 'no' && $scope === 'partial';
					$notes        = $is_partial
						? trim( sanitize_textarea_field( (string) ( $item['partialNotes'] ?? $item['partial_notes'] ?? '' ) ) )
						: '';
					$raw_days     = $is_partial
						? ( $item['partialDays'] ?? $item['partial_days'] ?? ( is_array( $item['partialDetails'] ?? null ) ? ( $item['partialDetails']['days'] ?? array() ) : array() ) )
						: array();
					$partial_days = array();
					if ( $is_partial && is_array( $raw_days ) ) {
						foreach ( $raw_days as $day ) {
							$clean_day = trim( sanitize_text_field( (string) $day ) );
							if ( $clean_day !== '' ) {
								$partial_days[] = $clean_day;
							}
						}
						$partial_days = array_values( array_unique( $partial_days ) );
					}

					$raw_overnight = $is_partial
						? sanitize_key( (string) ( $item['partialOvernight'] ?? $item['partial_overnight'] ?? ( is_array( $item['partialDetails'] ?? null ) ? ( $item['partialDetails']['canStayOvernight'] ?? '' ) : '' ) ) )
						: '';
					$partial_overnight = in_array( $raw_overnight, array( 'yes', 'no', 'unsure' ), true )
						? $raw_overnight
						: '';

					$raw_nights     = ( $is_partial && $partial_overnight !== 'no' )
						? ( $item['partialNights'] ?? $item['partial_nights'] ?? ( is_array( $item['partialDetails'] ?? null ) ? ( $item['partialDetails']['nights'] ?? array() ) : array() ) )
						: array();
					$partial_nights = array();
					if ( $is_partial && $partial_overnight !== 'no' && is_array( $raw_nights ) ) {
						foreach ( $raw_nights as $night ) {
							$clean_night = trim( sanitize_text_field( (string) $night ) );
							if ( $clean_night !== '' ) {
								$partial_nights[] = $clean_night;
							}
						}
						$partial_nights = array_values( array_unique( $partial_nights ) );
					}

					$partial_details_payload = null;
					if ( $is_partial && ( ! empty( $partial_days ) || ! empty( $partial_nights ) || $partial_overnight !== '' ) ) {
						$partial_details_payload = array(
							'days'             => $partial_days,
							'nights'           => $partial_nights,
							'canStayOvernight' => $partial_overnight,
						);
					}

					$validated_avail[] = array(
						'expeditionId'     => $exp_id,
						'status'           => $avail_status,
						'attendanceScope'  => $avail_status === 'no' ? 'full' : $scope,
						'partialDays'      => $partial_days,
						'partialNights'    => $partial_nights,
						'partialOvernight' => $partial_overnight,
						'partialNotes'     => $notes !== '' ? $notes : null,
						'partialDetails'   => $partial_details_payload,
					);
				}
			}

			$params['holds_adult_role']         = $holds_adult_role;
			$params['scouts_membership_number'] = $membership_num !== '' ? $membership_num : null;
			$params['holds_scouts_pvg']         = $holds_pvg;
			$params['permits_qualifications']   = $validated_permits;
			$params['non_event_roles']          = $validated_roles;

			$limit_key_map = array(
				'max_practice_events'  => 'maxPracticeEvents',
				'max_qualifier_events' => 'maxQualifierEvents',
				'max_total_events'     => 'maxTotalEvents',
			);
			foreach ( $limit_key_map as $snake => $camel ) {
				if ( array_key_exists( $camel, $params ) || array_key_exists( $snake, $params ) ) {
					$parsed_limit = $this->parse_event_limit_param( $params[ $camel ] ?? $params[ $snake ] ?? null );
					if ( is_wp_error( $parsed_limit ) ) {
						return $parsed_limit;
					}
					$event_limits[ $snake ] = $parsed_limit;
					$params[ $snake ]       = $parsed_limit;
				}
			}
		}

		try {
			$volunteer = $this->repo->save_volunteer( $params, false );
			$vol_id    = (int) $volunteer['id'];
			$is_new    = (bool) ( $volunteer['is_new'] ?? true );

			if ( $is_portal_payload && $pathway !== 'non_event' && ! empty( $validated_avail ) ) {
				$this->repo->save_portal_availability( $vol_id, $validated_avail );
			} else {
				$expedition_post_id = isset( $params['expedition_post_id'] ) ? (int) $params['expedition_post_id'] : 0;
				$shifts             = isset( $params['shifts'] ) ? (array) $params['shifts'] : array();
				$signup_type        = isset( $params['signup_type'] ) ? sanitize_text_field( $params['signup_type'] ) : 'part';

				if ( $expedition_post_id > 0 && ! empty( $shifts ) ) {
					$this->repo->save_availability( $vol_id, $expedition_post_id, $shifts, $signup_type );
				}
			}

			$vol_email  = Volunteer_Repository::normalize_email( (string) ( $volunteer['email'] ?? $params['email'] ?? '' ) );
			$portal_url = ( new \EMS\Core\Access_Control_Guard() )->get_volunteer_portal_url();
			$magic_url  = $vol_id > 0 && $vol_email !== ''
				? $this->magic_link->build_portal_url( $portal_url, $vol_id, $vol_email )
				: $portal_url;

			$event_name    = $is_new ? 'ems.volunteer.signup_submitted' : 'ems.volunteer.signup_updated';
			$event_payload = array(
				'volunteer_id'             => $vol_id,
				'is_new'                   => $is_new,
				'email'                    => $vol_email,
				'first_name'               => (string) ( $volunteer['first_name'] ?? $params['firstName'] ?? $params['first_name'] ?? '' ),
				'last_name'                => (string) ( $volunteer['last_name'] ?? $params['lastName'] ?? $params['last_name'] ?? '' ),
				'phone'                    => (string) ( $volunteer['phone'] ?? $params['phone'] ?? '' ),
				'pathway'                  => $pathway,
				'holds_adult_role'         => $holds_adult_role,
				'scouts_membership_number' => $membership_num,
				'holds_scouts_pvg'         => $holds_pvg,
				'permits_qualifications'   => $validated_permits,
				'non_event_roles'          => $validated_roles,
				'max_practice_events'      => $event_limits['max_practice_events'],
				'max_qualifier_events'     => $event_limits['max_qualifier_events'],
				'max_total_events'         => $event_limits['max_total_events'],
				'availability'             => $validated_avail,
				'magic_link_url'           => $magic_url,
			);

			if ( class_exists( Event_Bus::class ) ) {
				Event_Bus::dispatch( $event_name, (object) $event_payload );
			}

			$account_exists = $vol_email !== '' && function_exists( 'email_exists' ) ? (bool) email_exists( $vol_email ) : false;

			return new \WP_REST_Response(
				array(
					'success'       => true,
					'volunteer_id'  => $vol_id,
					'is_new'        => $is_new,
					'isUpdate'      => ! $is_new,
					'accountExists' => $account_exists,
					'magicToken'    => $vol_id > 0 && $vol_email !== '' ? $this->magic_link->generate( $vol_id, $vol_email ) : '',
					'profile'       => $is_portal_payload ? array(
						'id'                     => $vol_id,
						'pathway'                => $pathway,
						'firstName'              => (string) ( $volunteer['first_name'] ?? $params['firstName'] ?? $params['first_name'] ?? '' ),
						'lastName'               => (string) ( $volunteer['last_name'] ?? $params['lastName'] ?? $params['last_name'] ?? '' ),
						'email'                  => $vol_email,
						'phone'                  => (string) ( $volunteer['phone'] ?? $params['phone'] ?? '' ),
						'holdsAdultRole'         => (bool) $holds_adult_role,
						'scoutsMembershipNumber' => $membership_num !== '' ? $membership_num : null,
						'holdsScoutsPvg'         => $holds_pvg,
						'permitsQualifications'  => $validated_permits['slugs'],
						'permitsOtherDetails'    => $validated_permits['other_details'],
						'nonEventRoles'          => $validated_roles,
						'maxPracticeEvents'      => $event_limits['max_practice_events'],
						'maxQualifierEvents'     => $event_limits['max_qualifier_events'],
						'maxTotalEvents'         => $event_limits['max_total_events'],
					) : null,
					'message'       => $is_new ? 'Thank you! Your volunteer registration has been saved.' : 'Your volunteer availability and details have been updated.',
				),
				200
			);
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'ems_volunteer_signup_failed',
				$e->getMessage(),
				array( 'status' => 400 )
			);
		}
	}

	public function assign( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->check_feature_enabled() ) {
			return $err;
		}

		$params             = $request->get_json_params() ?: array();
		$volunteer_id       = isset( $params['volunteer_id'] ) ? (int) $params['volunteer_id'] : 0;
		$expedition_post_id = isset( $params['expedition_post_id'] ) ? (int) $params['expedition_post_id'] : 0;
		$confirmed          = isset( $params['confirmed'] ) ? (int) $params['confirmed'] : 0;

		if ( $volunteer_id <= 0 || $expedition_post_id <= 0 ) {
			return new \WP_Error(
				'ems_invalid_params',
				'Invalid volunteer or expedition ID.',
				array( 'status' => 400 )
			);
		}

		// Find all availability records for this volunteer and event, and update them
		$table = $this->repo->get_availability_table();
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE volunteer_id = %d AND expedition_post_id = %d",
				$volunteer_id,
				$expedition_post_id
			)
		);

		$success = false;
		foreach ( $rows as $row ) {
			$success = $this->repo->confirm_availability( (int) $row->id, $confirmed );
		}

		if ( ! $success ) {
			return new \WP_Error(
				'ems_volunteer_assign_failed',
				'Failed to assign volunteer availability.',
				array( 'status' => 400 )
			);
		}

		return new \WP_REST_Response(
			array(
				'success' => true,
			),
			200
		);
	}

	public function save_volunteer_admin( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->check_feature_enabled() ) {
			return $err;
		}

		$params = $request->get_json_params() ?: array();
		try {
			$volunteer = $this->repo->save_volunteer( $params, true );
			return new \WP_REST_Response(
				array(
					'success'   => true,
					'volunteer' => $volunteer,
				),
				200
			);
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'ems_volunteer_save_failed',
				$e->getMessage(),
				array( 'status' => 400 )
			);
		}
	}

	public function save_availability_admin( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->check_feature_enabled() ) {
			return $err;
		}

		$params             = $request->get_json_params() ?: array();
		$volunteer_id       = isset( $params['volunteer_id'] ) ? (int) $params['volunteer_id'] : 0;
		$expedition_post_id = isset( $params['expedition_post_id'] ) ? (int) $params['expedition_post_id'] : 0;
		$shifts             = isset( $params['shifts'] ) ? (array) $params['shifts'] : array();
		$signup_type        = isset( $params['signup_type'] ) ? sanitize_text_field( $params['signup_type'] ) : 'part';

		if ( $volunteer_id <= 0 || $expedition_post_id <= 0 ) {
			return new \WP_Error(
				'ems_invalid_params',
				'Invalid volunteer or expedition ID.',
				array( 'status' => 400 )
			);
		}

		try {
			$this->repo->save_availability( $volunteer_id, $expedition_post_id, $shifts, $signup_type );
			return new \WP_REST_Response(
				array(
					'success' => true,
				),
				200
			);
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'ems_volunteer_availability_failed',
				$e->getMessage(),
				array( 'status' => 400 )
			);
		}
	}

	/**
	 * Returns admin-configurable Volunteer Portal setup settings.
	 */
	public function get_portal_settings( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$disabled = $this->check_feature_enabled();
		if ( $disabled ) {
			return $disabled;
		}

		return new \WP_REST_Response( $this->build_portal_settings_payload(), 200 );
	}

	/**
	 * Validates and saves admin-configurable Volunteer Portal setup settings.
	 */
	public function save_portal_settings( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$disabled = $this->check_feature_enabled();
		if ( $disabled ) {
			return $disabled;
		}

		$params = $request->get_json_params();
		if ( empty( $params ) ) {
			$params = $request->get_params();
		}

		if ( array_key_exists( 'adminEmail', $params ) ) {
			$raw_email = trim( (string) $params['adminEmail'] );
			$email     = sanitize_email( $raw_email );
			if ( $email === '' || ! is_email( $email ) ) {
				return new \WP_Error(
					'ems_invalid_admin_email',
					'Please enter a valid coordinator notification email address.',
					array( 'status' => 400 )
				);
			}
			update_option( Volunteer_Constants::OPTION_ADMIN_EMAIL, strtolower( $email ) );
		}

		$raw_roles = $params['nonEventRoles'] ?? null;
		if ( ! is_array( $raw_roles ) ) {
			return new \WP_Error(
				'ems_invalid_non_event_roles',
				'nonEventRoles must be an array of support role definitions.',
				array( 'status' => 400 )
			);
		}

		$seen_slugs = array();
		foreach ( $raw_roles as $index => $role ) {
			if ( ! is_array( $role ) ) {
				return new \WP_Error(
					'ems_invalid_non_event_roles',
					sprintf( 'Support role #%d must be an object.', $index + 1 ),
					array( 'status' => 400 )
				);
			}
			$label = sanitize_text_field( (string) ( $role['label'] ?? '' ) );
			$slug  = sanitize_key( (string) ( $role['slug'] ?? '' ) );
			if ( $label === '' ) {
				return new \WP_Error(
					'ems_invalid_non_event_roles',
					sprintf( 'Support role #%d requires a label.', $index + 1 ),
					array( 'status' => 400 )
				);
			}
			if ( $slug === '' ) {
				return new \WP_Error(
					'ems_invalid_non_event_roles',
					sprintf( 'Support role "%s" requires a valid slug.', $label ),
					array( 'status' => 400 )
				);
			}
			if ( isset( $seen_slugs[ $slug ] ) ) {
				return new \WP_Error(
					'ems_invalid_non_event_roles',
					sprintf( 'Duplicate support role slug "%s".', $slug ),
					array( 'status' => 400 )
				);
			}
			$seen_slugs[ $slug ] = true;

			$raw_url = trim( (string) ( $role['infoUrl'] ?? $role['info_url'] ?? '' ) );
			if ( $raw_url !== '' && ! preg_match( '#^https?://#i', $raw_url ) ) {
				return new \WP_Error(
					'ems_invalid_non_event_roles',
					sprintf( 'Role description URL for "%s" must start with http:// or https://.', $label ),
					array( 'status' => 400 )
				);
			}
		}

		$sanitized_roles = Volunteer_Constants::sanitize_non_event_roles( $raw_roles, false );
		update_option( Volunteer_Constants::OPTION_NON_EVENT_ROLES, $sanitized_roles );

		return new \WP_REST_Response(
			array_merge(
				array( 'success' => true ),
				$this->build_portal_settings_payload()
			),
			200
		);
	}

	/**
	 * Builds the serialized payload for GET/POST /volunteers/settings.
	 *
	 * @return array<string, mixed>
	 */
	private function build_portal_settings_payload(): array {
		$portal_url = ( new \EMS\Core\Access_Control_Guard() )->get_volunteer_portal_url();
		$map_role   = static fn( array $role ): array => array(
			'slug'        => $role['slug'],
			'label'       => $role['label'],
			'description' => $role['description'],
			'infoUrl'     => $role['info_url'],
			'enabled'     => $role['enabled'],
		);

		return array(
			'nonEventRoles' => array_map( $map_role, Volunteer_Constants::get_non_event_roles( false ) ),
			'defaultRoles'  => array_map( $map_role, Volunteer_Constants::default_non_event_roles() ),
			'adminEmail'    => Volunteer_Constants::get_admin_email(),
			'portalUrl'     => $portal_url,
		);
	}

	private function get_site_today(): string {
		if ( function_exists( 'wp_timezone' ) ) {
			try {
				return ( new \DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
			} catch ( \Throwable ) {
				// Fallback below.
			}
		}
		return function_exists( 'current_time' ) ? (string) current_time( 'Y-m-d' ) : gmdate( 'Y-m-d' );
	}

	private function get_authenticated_user_email(): ?string {
		if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ) {
			return null;
		}
		if ( ! function_exists( 'wp_get_current_user' ) ) {
			return null;
		}
		$user = wp_get_current_user();
		if ( ! is_object( $user ) || empty( $user->user_email ) ) {
			return null;
		}
		$normalized = Volunteer_Repository::normalize_email( (string) $user->user_email );
		return $normalized !== '' ? $normalized : null;
	}

	/**
	 * Parses and validates an optional non-negative integer event limit parameter.
	 *
	 * @param mixed $raw
	 * @return int|null|\WP_Error
	 */
	private function parse_event_limit_param( mixed $raw ): int|null|\WP_Error {
		if ( $raw === null || $raw === '' ) {
			return null;
		}
		if ( is_bool( $raw ) || is_array( $raw ) || is_object( $raw ) ) {
			return new \WP_Error(
				'ems_invalid_event_limit',
				'Maximum event preferences must be whole numbers of 0 or greater.',
				array( 'status' => 400 )
			);
		}
		if ( is_int( $raw ) ) {
			if ( $raw < 0 ) {
				return new \WP_Error(
					'ems_invalid_event_limit',
					'Maximum event preferences must be whole numbers of 0 or greater.',
					array( 'status' => 400 )
				);
			}
			return $raw;
		}
		$str = trim( (string) $raw );
		if ( $str === '' ) {
			return null;
		}
		if ( ! ctype_digit( $str ) ) {
			return new \WP_Error(
				'ems_invalid_event_limit',
				'Maximum event preferences must be whole numbers of 0 or greater.',
				array( 'status' => 400 )
			);
		}
		return (int) $str;
	}
}
