<?php
namespace EMS\Integrations;

use EMS\Data\Signup_Repository;
class Fluent_Forms_Sync {
	private Signup_Repository $signup_repo;
	/** @var \wpdb */
	private $wpdb;
	private bool $parent_email_verified = false;
	private bool $explorer_email_verified = false;

	public function __construct( ?Signup_Repository $signup_repo = null, ?object $wpdb = null ) {
		if ( $wpdb === null ) {
			global $wpdb;
		}
		$this->wpdb        = $wpdb;
		$this->signup_repo = $signup_repo ?: new Signup_Repository( $wpdb );
	}

	public function init_hooks(): void {
		// Dropdown dynamic choices population filter
		add_filter( 'fluentform/rendering_field_data_select', array( $this, 'populate_child_dropdown' ), 10, 2 );

		// Validation bypass for dynamically generated dropdown choices
		add_filter( 'fluentform/validate_input_item_select', array( $this, 'bypass_dropdown_validation' ), 10, 2 );

		// Form validation hook (Fluent Forms passes $errors, $formData, $form, $fields)
		add_filter( 'fluentform/validation_errors', array( $this, 'validate_submission' ), 10, 3 );

		// Form submission callback
		add_action( 'fluentform/submission_inserted', array( $this, 'handle_submission' ), 10, 3 );

		// Stripe Payment status callbacks
		add_action( 'fluentform/after_payment_status_change', array( $this, 'handle_payment_status' ), 10, 2 );

		// Enqueue form interaction script
		add_action( 'fluentform/before_form_render', array( $this, 'enqueue_form_script' ), 10, 1 );

		// Hidden email field pre-population
		add_filter( 'fluentform/rendering_field_data_input_email', array( $this, 'populate_parent_email' ), 10, 2 );

		// OTP verification hooks
		add_action( 'wp_ajax_send_fluent_otp', array( $this, 'handle_send_fluent_otp' ) );
		add_action( 'wp_ajax_nopriv_send_fluent_otp', array( $this, 'handle_send_fluent_otp' ) );
		add_action( 'wp_ajax_verify_fluent_otp', array( $this, 'handle_verify_fluent_otp' ) );
		add_action( 'wp_ajax_nopriv_verify_fluent_otp', array( $this, 'handle_verify_fluent_otp' ) );

		add_filter( 'fluentform/validate_input_item_email', array( $this, 'validate_email_otp' ), 10, 5 );
		add_filter( 'fluentform/validation_rules', array( $this, 'bypass_otp_required_validation' ), 10, 2 );
		add_filter( 'fluentform/rendering_field_data_input_text', array( $this, 'bypass_otp_frontend_required' ), 10, 2 );
		add_filter( 'fluentform/rendering_field_data_input_number', array( $this, 'bypass_otp_frontend_required' ), 10, 2 );
	}

	/**
	 * Dynamically populate child dropdown select field
	 */
	public function populate_child_dropdown( array $data, $form ): array {
		if ( ( $data['attributes']['name'] ?? '' ) !== 'signup_child' ) {
			return $data;
		}

		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return $data;
		}

		$children_meta = $this->get_allowed_children_for_user( $user_id );
		if ( empty( $children_meta ) || ! is_array( $children_meta ) ) {
			return $data;
		}

		$options = array();
		foreach ( $children_meta as $child ) {
			$scout_id = (int) ( $child['scout_id'] ?? 0 );
			if ( ! $scout_id ) {
				continue;
			}

			// Resolve name from synced local explorers table
			$explorer = $this->wpdb->get_row(
				$this->wpdb->prepare(
					"SELECT first_name, last_name FROM {$this->wpdb->prefix}ems_osm_explorers WHERE scout_id = %d",
					$scout_id
				),
				ARRAY_A
			);

			$first_name = $explorer['first_name'] ?? $child['first_name'] ?? '';
			$last_name  = $explorer['last_name'] ?? $child['last_name'] ?? '';
			$label      = trim( "{$first_name} {$last_name}" ) ?: "Explorer #{$scout_id}";
			$value      = (string) $scout_id;

			$options[] = array(
				'label'      => $label,
				'value'      => $value,
				'calc_value' => '',
			);
		}

		if ( ! empty( $options ) ) {
			$data['settings']['advanced_options'] = $options;
		}

		return $data;
	}

	/**
	 * Bypass Fluent Forms dropdown mismatch validation
	 */
	public function bypass_dropdown_validation( $errors, $field ) {
		$field_name = $field['attributes']['name'] ?? '';
		if ( $field_name === 'signup_child' || $field_name === 'signup_unit' ) {
			return '';
		}

		$participant_config = get_option( 'ems_participant_form_mappings', array() );
		$expedition_config = get_option( 'ems_expedition_form_mappings', array() );
		$mapped_fields = array_filter( array(
			$participant_config['esu_patrol_field'] ?? '',
			$expedition_config['esu_patrol_field'] ?? '',
		) );

		if ( in_array( $field_name, $mapped_fields, true ) ) {
			return '';
		}

		return $errors;
	}

	/**
	 * Resolve ESU unit mapping details for a child, including leader email.
	 */
	private function resolve_unit_for_child( array $child ): array {
		$scout_id    = (int) ( $child['scout_id'] ?? 0 );
		$section_ids = (array) ( $child['section_ids'] ?? array() );

		if ( $scout_id ) {
			$explorer = $this->wpdb->get_row(
				$this->wpdb->prepare(
					"SELECT section_id FROM {$this->wpdb->prefix}ems_osm_explorers WHERE scout_id = %d",
					$scout_id
				),
				ARRAY_A
			);
			if ( ! empty( $explorer ) && ! empty( $explorer['section_id'] ) ) {
				$section_ids[] = (int) $explorer['section_id'];
			}
		}

		$section_ids = array_unique( array_filter( array_map( 'intval', $section_ids ) ) );

		if ( ! empty( $section_ids ) ) {
			foreach ( $section_ids as $sec_id ) {
				$unit = $this->wpdb->get_row(
					$this->wpdb->prepare(
						"SELECT short_code, unit_id, leader_email FROM {$this->wpdb->prefix}ems_units WHERE unit_id = %d LIMIT 1",
						$sec_id
					),
					ARRAY_A
				);
				if ( ! empty( $unit ) ) {
					return array(
						'short_code'   => $unit['short_code'] ?: '',
						'unit_id'      => (int) $unit['unit_id'],
						'leader_email' => $unit['leader_email'] ?: '',
					);
				}
			}
		}

		return array(
			'short_code'   => '',
			'unit_id'      => 0,
			'leader_email' => '',
		);
	}

	/**
	 * Validate submission constraints
	 */
	public function validate_submission( array $errors, $formData, $form = null ): array {
		if ( $form === null ) {
			$form     = $formData;
			$formData = $_POST;
		}
		$formData            = is_array( $formData ) ? $formData : array();
		$form_id             = (int) ( is_array( $form ) ? ( $form['id'] ?? 0 ) : ( $form->id ?? 0 ) );
		$participant_form_id = (int) get_option( 'ems_fluent_participant_form_id', 6 );
		$expedition_form_id  = (int) get_option( 'ems_fluent_expedition_form_id', 7 );

		if ( $form_id === $participant_form_id ) {
			$config = get_option( 'ems_participant_form_mappings', array() );
			$config = array_merge(
				array(
					'scout_id_field'   => 'signup_child',
					'dofe_level_field' => 'signup_level',
				),
				$config
			);
		} elseif ( $form_id === $expedition_form_id ) {
			$config = get_option( 'ems_expedition_form_mappings', array() );
			$config = array_merge(
				array(
					'scout_id_field'   => 'signup_child',
					'dofe_level_field' => 'signup_level',
				),
				$config
			);
		} else {
			return $errors;
		}

		$scout_field = $config['scout_id_field'] ?? 'signup_child';
		$level_field = $config['dofe_level_field'] ?? 'signup_level';

		$submitted_child = isset( $formData[ $scout_field ] ) ? sanitize_text_field( wp_unslash( (string) $formData[ $scout_field ] ) ) : '';
		$submitted_level = isset( $formData[ $level_field ] ) ? strtolower( sanitize_text_field( wp_unslash( (string) $formData[ $level_field ] ) ) ) : '';
		$forged_scoutid  = isset( $formData['signup_scoutid'] ) ? (int) $formData['signup_scoutid'] : 0;

		$candidate_scout_id = ! empty( $submitted_child ) ? (int) $submitted_child : $forged_scoutid;
		if ( $candidate_scout_id > 0 ) {
			$user_id = get_current_user_id();
			if ( $user_id === 0 ) {
				$errors[ $scout_field ] = array( __( 'You do not have permission to register this child.', 'ems-plugin' ) );
			} else {
				$children_meta = $this->get_allowed_children_for_user( $user_id );
				$allowed_ids   = array_map( 'intval', array_column( $children_meta, 'scout_id' ) );

				if ( ! in_array( $candidate_scout_id, $allowed_ids, true ) ) {
					$errors[ $scout_field ] = array( __( 'You do not have permission to register this child.', 'ems-plugin' ) );
				}
			}
		}

		if ( ! empty( $submitted_level ) && ! in_array( $submitted_level, array( 'bronze', 'silver', 'gold' ), true ) ) {
			$errors[ $level_field ] = array( __( 'Invalid DofE Level selected.', 'ems-plugin' ) );
		}

		return $errors;
	}

	/**
	 * Handle Fluent Forms successful submission inserting
	 */
	public function handle_submission( $entryId, $formData, $form ): void {
		$form_id             = (int) ( is_array( $form ) ? ( $form['id'] ?? 0 ) : ( $form->id ?? 0 ) );
		$participant_form_id = (int) get_option( 'ems_fluent_participant_form_id', 6 );
		$expedition_form_id  = (int) get_option( 'ems_fluent_expedition_form_id', 7 );

		if ( $form_id === $participant_form_id ) {
			$this->save_participant_submission( (int) $entryId, $formData, $this->get_participant_config() );
		} elseif ( $form_id === $expedition_form_id ) {
			$this->save_expedition_submission( (int) $entryId, $formData, $this->get_expedition_config() );
		}
	}

	private function get_participant_config(): array {
		$config = get_option( 'ems_participant_form_mappings', array() );
		return array_merge(
			array(
				'scout_id_field'          => 'signup_child',
				'first_name_field'        => 'signup_child_name',
				'last_name_field'         => 'signup_child_name',
				'dofe_level_field'        => 'signup_level',
				'dob_field'               => 'signup_dob',
				'dofe_registered_field'   => 'signup_dofe_registered',
				'dofe_number_field'       => 'signup_dofe_number',
				'dofe_org_field'          => 'signup_dofe_org',
				'bronze_completion_field' => 'signup_bronze_completion',
				'silver_completion_field' => 'signup_silver_completion',
				'esu_patrol_field'        => 'signup_unit',
				'explorer_email_field'    => 'signup_explorer_email',
				'parent_email_field'      => 'signup_parent_email',
				'leader_email_field'      => 'signup_leader_email',
			),
			is_array( $config ) ? $config : array()
		);
	}

	private function get_expedition_config(): array {
		$config = get_option( 'ems_expedition_form_mappings', array() );
		return array_merge(
			array(
				'scout_id_field'               => 'signup_child',
				'first_name_field'             => 'signup_child_name',
				'last_name_field'              => 'signup_child_name',
				'dob_field'                    => 'signup_dob',
				'dofe_level_field'             => 'signup_level',
				'dofe_registered_field'        => 'signup_edofe_registered',
				'dofe_number_field'            => 'signup_dofe_number',
				'esu_patrol_field'             => 'signup_unit',
				'explorer_email_field'         => 'signup_email',
				'parent_email_field'           => 'signup_parent_email',
				'leader_email_field'           => 'signup_leader_email',
				'exped_type_field'             => 'exped_type',
				'exped_type_bronze_field'      => 'exped_type_bronze',
				'bronze_dates_field'           => 'exped_bronze_dates',
				'practice_dates_field'         => 'exped_practice_dates',
				'qualifier_dates_field'        => 'exped_qualifier_dates',
				'silver_practice_dates_field'  => 'exped_silver_practice_dates',
				'gold_practice_dates_field'    => 'exped_gold_practice_dates',
				'silver_qualifier_dates_field' => 'exped_silver_qualifier_dates',
				'gold_qualifier_dates_field'   => 'exped_gold_qualifier_dates',
				'team_names_field'             => 'exped_team_names',
				'asn_field'                    => 'description',
				'first_aid_field'              => 'input_radio',
				'first_aid_expiry_field'       => 'datetime',
			),
			is_array( $config ) ? $config : array()
		);
	}

	private function parse_name_and_scout_id( array $formData, array $config, bool $skip_ownership_check = false ): array {
		$submitted_child = $formData[ $config['scout_id_field'] ] ?? '';
		$scout_id        = 0;
		$first_name      = '';
		$last_name       = '';

		if ( ! empty( $submitted_child ) ) {
			$candidate_id = (int) $submitted_child;
			$user_id      = get_current_user_id();
			$authorized   = $skip_ownership_check;

			if ( ! $authorized && $candidate_id > 0 && $user_id > 0 ) {
				if ( function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) ) {
					$authorized = true;
				} else {
					$children_meta = $this->get_allowed_children_for_user( $user_id );
					$allowed_ids   = array_map( 'intval', array_column( $children_meta, 'scout_id' ) );
					$authorized    = in_array( $candidate_id, $allowed_ids, true );
				}
			}

			if ( $authorized ) {
				$scout_id = $candidate_id;
				$explorer = $this->wpdb->get_row(
					$this->wpdb->prepare(
						"SELECT first_name, last_name FROM {$this->wpdb->prefix}ems_osm_explorers WHERE scout_id = %d",
						$scout_id
					),
					ARRAY_A
				);
				if ( $explorer ) {
					$first_name = $explorer['first_name'] ?? '';
					$last_name  = $explorer['last_name'] ?? '';
				}
			}
		}

		$child_name_input = $formData[ $config['first_name_field'] ] ?? null;
		if ( is_array( $child_name_input ) ) {
			$first_name = $child_name_input['first_name'] ?? $first_name;
			$last_name  = $child_name_input['last_name'] ?? $last_name;
		} else {
			if ( ! empty( $config['first_name_field'] ) && ! empty( $formData[ $config['first_name_field'] ] ) ) {
				$first_name = $formData[ $config['first_name_field'] ];
			}
			if ( ! empty( $config['last_name_field'] ) && ! empty( $formData[ $config['last_name_field'] ] ) ) {
				$last_name = $formData[ $config['last_name_field'] ];
			}
		}

		return array( $scout_id, $first_name, $last_name );
	}

	private function build_participant_submission_data( int $entryId, array $formData, array $config, bool $skip_ownership_check = false ): array {
		list( $scout_id, $first_name, $last_name ) = $this->parse_name_and_scout_id( $formData, $config, $skip_ownership_check );

		$explorer_email = sanitize_email( $formData[ $config['explorer_email_field'] ] ?? '' );
		$parent_email   = sanitize_email( $formData[ $config['parent_email_field'] ] ?? '' );

		if ( $scout_id === 0 ) {
			$scout_id = $this->lookup_known_scout_id( (string) $first_name, (string) $last_name, $explorer_email, $parent_email );
		}

		$dob = $formData[ $config['dob_field'] ] ?? null;
		if ( ! empty( $dob ) ) {
			// Fluent Forms sometimes formats dates as YYYY-MM-DD or d/m/Y.
			// We store standard YYYY-MM-DD.
			if ( strpos( $dob, '/' ) !== false ) {
				$parts = explode( '/', $dob );
				if ( count( $parts ) === 3 ) {
					$dob = "{$parts[2]}-{$parts[1]}-{$parts[0]}";
				}
			}
		}

		$bronze = $formData[ $config['bronze_completion_field'] ] ?? null;
		$silver = $formData[ $config['silver_completion_field'] ] ?? null;

		$submitted_unit = sanitize_text_field( $formData[ $config['esu_patrol_field'] ] ?? '' );
		$unit_details   = $this->resolve_submission_unit( $formData, $config, $submitted_unit );

		$insert_data = array(
			'scout_id'            => $scout_id,
			'parent_user_id'      => get_current_user_id(),
			'unit_id'             => $unit_details['unit_id'] ?: null,
			'unit_name'           => $unit_details['unit_name'],
			'explorer_first_name' => sanitize_text_field( $first_name ),
			'explorer_last_name'  => sanitize_text_field( $last_name ),
			'explorer_email'      => $explorer_email,
			'parent_email'        => $parent_email,
			'dofe_level'          => strtolower( sanitize_text_field( $formData[ $config['dofe_level_field'] ] ?? '' ) ),
			'dob'                 => $dob,
			'dofe_registered'     => sanitize_text_field( $formData[ $config['dofe_registered_field'] ] ?? 'n' ),
			'dofe_number'         => sanitize_text_field( $formData[ $config['dofe_number_field'] ] ?? '' ),
			'dofe_org'            => sanitize_text_field( $formData[ $config['dofe_org_field'] ] ?? '' ),
			'bronze_completion'   => $bronze,
			'silver_completion'   => $silver,
			'signup_status'       => 'submitted',
			'payment_status'      => 'pending',
			'form_submission_id'  => $entryId,
		);

		$leader_email = sanitize_email( $formData[ $config['leader_email_field'] ] ?? '' );
		$insert_data['leader_email'] = ! empty( $unit_details['leader_email'] ) ? $unit_details['leader_email'] : $leader_email;

		return $insert_data;
	}

	private function save_participant_submission( int $entryId, array $formData, array $config ): void {
		$insert_data = $this->build_participant_submission_data( $entryId, $formData, $config );
		$this->signup_repo->create_participant_signup( $insert_data );

		if ( ! empty( $insert_data['scout_id'] ) ) {
			$this->backfill_companion_scout_id(
				'expedition',
				(int) $insert_data['scout_id'],
				$insert_data['explorer_first_name'],
				$insert_data['explorer_last_name'],
				$insert_data['explorer_email'],
				$insert_data['parent_email']
			);
		}
	}

	private function build_expedition_submission_data( int $entryId, array $formData, array $config, bool $skip_ownership_check = false ): array {
		list( $scout_id, $first_name, $last_name ) = $this->parse_name_and_scout_id( $formData, $config, $skip_ownership_check );

		$level = strtolower( sanitize_text_field( $formData[ $config['dofe_level_field'] ?? 'signup_level' ] ?? '' ) );

		$resolve_field = function ( array $candidates ) use ( $formData ) {
			foreach ( $candidates as $key ) {
				if ( empty( $key ) ) {
					continue;
				}
				if ( isset( $formData[ $key ] ) ) {
					return $formData[ $key ];
				}
				$underscored = str_replace( '-', '_', $key );
				if ( isset( $formData[ $underscored ] ) ) {
					return $formData[ $underscored ];
				}
				$hyphenated = str_replace( '_', '-', $key );
				if ( isset( $formData[ $hyphenated ] ) ) {
					return $formData[ $hyphenated ];
				}
			}
			return null;
		};

		if ( $level === 'silver' ) {
			$practice_dates  = $resolve_field( array( $config['silver_practice_dates_field'] ?? 'exped_silver_practice_dates', 'exped_silver_practice_dates', $config['practice_dates_field'] ?? 'exped_practice_dates' ) );
			$qualifier_dates = $resolve_field( array( $config['silver_qualifier_dates_field'] ?? 'exped_silver_qualifier_dates', 'exped_silver_qualifier_dates', $config['qualifier_dates_field'] ?? 'exped_qualifier_dates' ) );
		} elseif ( $level === 'gold' ) {
			$practice_dates  = $resolve_field( array( $config['gold_practice_dates_field'] ?? 'exped_gold_practice_dates', 'exped_gold_practice_dates', $config['practice_dates_field'] ?? 'exped_practice_dates' ) );
			$qualifier_dates = $resolve_field( array( $config['gold_qualifier_dates_field'] ?? 'exped_gold_qualifier_dates', 'exped_gold_qualifier_dates', $config['qualifier_dates_field'] ?? 'exped_qualifier_dates' ) );
		} else {
			$practice_dates  = $resolve_field( array( $config['bronze_dates_field'] ?? 'exped_bronze_dates', 'exped_bronze_dates', $config['practice_dates_field'] ?? 'exped_practice_dates' ) );
			$qualifier_dates = $resolve_field( array( $config['bronze_dates_field'] ?? 'exped_bronze_dates', 'exped_bronze_dates', $config['qualifier_dates_field'] ?? 'exped_qualifier_dates' ) );
		}

		$exped_type_key        = $config['exped_type_field'] ?? 'exped_type';
		$exped_type_bronze_key = $config['exped_type_bronze_field'] ?? 'exped_type_bronze';
		$exped_type            = null;
		if ( $level === 'bronze' && ! empty( $formData[ $exped_type_bronze_key ] ) ) {
			$exped_type = $formData[ $exped_type_bronze_key ];
		} elseif ( isset( $formData[ $exped_type_key ] ) && $formData[ $exped_type_key ] !== '' ) {
			$exped_type = $formData[ $exped_type_key ];
		} elseif ( ! empty( $formData[ $exped_type_bronze_key ] ) ) {
			$exped_type = $formData[ $exped_type_bronze_key ];
		}

		$prefs = array();
		if ( $exped_type !== null ) {
			$prefs['exped_type'] = $exped_type;
		}
		if ( $practice_dates !== null ) {
			$prefs['exped_practice_dates'] = $practice_dates;
		}
		if ( $qualifier_dates !== null ) {
			$prefs['exped_qualifier_dates'] = $qualifier_dates;
		}
		$team_names_key = $config['team_names_field'] ?? 'exped_team_names';
		if ( isset( $formData[ $team_names_key ] ) ) {
			$prefs['exped_team_names'] = $formData[ $team_names_key ];
		}

		$dob_key = $config['dob_field'] ?? 'signup_dob';
		$dob     = $formData[ $dob_key ] ?? null;
		if ( ! empty( $dob ) && is_string( $dob ) && strpos( $dob, '/' ) !== false ) {
			$parts = explode( '/', $dob );
			if ( count( $parts ) === 3 ) {
				$dob = "{$parts[2]}-{$parts[1]}-{$parts[0]}";
			}
		}

		$dofe_reg_key    = $config['dofe_registered_field'] ?? 'signup_edofe_registered';
		$dofe_registered = sanitize_text_field( (string) ( $formData[ $dofe_reg_key ] ?? $formData['signup_edofe_registered'] ?? $formData['signup_dofe_registered'] ?? 'n' ) );

		$dofe_num_key = $config['dofe_number_field'] ?? 'signup_dofe_number';
		$dofe_number  = ! empty( $formData[ $dofe_num_key ] ) ? sanitize_text_field( (string) $formData[ $dofe_num_key ] ) : null;

		$fa_expiry = $formData[ $config['first_aid_expiry_field'] ] ?? null;
		if ( ! empty( $fa_expiry ) ) {
			if ( strpos( $fa_expiry, '/' ) !== false ) {
				$parts = explode( '/', $fa_expiry );
				if ( count( $parts ) === 3 ) {
					$fa_expiry = "{$parts[2]}-{$parts[1]}-{$parts[0]}";
				}
			}
		} else {
			$fa_expiry = null;
		}

		$submitted_unit = sanitize_text_field( $formData[ $config['esu_patrol_field'] ] ?? '' );
		$unit_details   = $this->resolve_submission_unit( $formData, $config, $submitted_unit );

		$explorer_email_raw = $formData[ $config['explorer_email_field'] ] ?? $formData['signup_email'] ?? $formData['signup_explorer_email'] ?? '';
		$explorer_email     = sanitize_email( (string) $explorer_email_raw );
		$parent_email       = sanitize_email( $formData[ $config['parent_email_field'] ] ?? '' );

		if ( $scout_id === 0 ) {
			$scout_id = $this->lookup_known_scout_id( (string) $first_name, (string) $last_name, $explorer_email, $parent_email );
		}

		$asn_raw = $formData[ $config['asn_field'] ] ?? $formData['description'] ?? $formData['exped_asn'] ?? '';

		$insert_data = array(
			'scout_id'                 => $scout_id,
			'parent_user_id'           => get_current_user_id(),
			'unit_id'                  => $unit_details['unit_id'] ?: null,
			'unit_name'                => $unit_details['unit_name'],
			'explorer_first_name'      => sanitize_text_field( $first_name ),
			'explorer_last_name'       => sanitize_text_field( $last_name ),
			'explorer_email'           => $explorer_email,
			'parent_email'             => $parent_email,
			'dofe_level'               => $level,
			'dob'                      => $dob ?: null,
			'dofe_registered'          => $dofe_registered,
			'dofe_number'              => $dofe_number,
			'expedition_preferences'   => $prefs,
			'additional_support_needs' => sanitize_textarea_field( (string) $asn_raw ),
			'first_aid_status'         => sanitize_text_field( $formData[ $config['first_aid_field'] ] ?? 'none' ),
			'first_aid_expiry'         => $fa_expiry,
			'signup_status'            => 'submitted',
			'form_submission_id'       => $entryId,
		);

		$leader_email = sanitize_email( $formData[ $config['leader_email_field'] ] ?? '' );
		$insert_data['leader_email'] = ! empty( $unit_details['leader_email'] ) ? $unit_details['leader_email'] : $leader_email;

		return $insert_data;
	}

	private function save_expedition_submission( int $entryId, array $formData, array $config ): void {
		$insert_data = $this->build_expedition_submission_data( $entryId, $formData, $config );
		$this->signup_repo->create_expedition_signup( $insert_data );

		if ( ! empty( $insert_data['scout_id'] ) ) {
			$this->backfill_companion_scout_id(
				'participant',
				(int) $insert_data['scout_id'],
				$insert_data['explorer_first_name'],
				$insert_data['explorer_last_name'],
				$insert_data['explorer_email'],
				$insert_data['parent_email']
			);
		}
	}

	private function lookup_known_scout_id( string $first_name, string $last_name, string $explorer_email, string $parent_email ): int {
		$first_name_lower = strtolower( trim( $first_name ) );
		$last_name_lower  = strtolower( trim( $last_name ) );
		$explorer_email   = trim( $explorer_email );
		$parent_email     = trim( $parent_email );

		if ( method_exists( $this->wpdb, 'get_row' ) && method_exists( $this->wpdb, 'prepare' ) ) {
			// Check participant table
			$part_row = $this->wpdb->get_row(
				$this->wpdb->prepare(
					"SELECT scout_id FROM {$this->wpdb->prefix}ems_participant_signups WHERE scout_id > 0 AND signup_status = 'submitted' AND ((explorer_email = %s AND explorer_email != '') OR (LOWER(explorer_first_name) = %s AND LOWER(explorer_last_name) = %s AND parent_email = %s)) LIMIT 1",
					$explorer_email,
					$first_name_lower,
					$last_name_lower,
					$parent_email
				),
				ARRAY_A
			);
			if ( ! empty( $part_row['scout_id'] ) ) {
				return (int) $part_row['scout_id'];
			}

			// Check expedition table
			$exp_row = $this->wpdb->get_row(
				$this->wpdb->prepare(
					"SELECT scout_id FROM {$this->wpdb->prefix}ems_expedition_signups WHERE scout_id > 0 AND signup_status = 'submitted' AND ((explorer_email = %s AND explorer_email != '') OR (LOWER(explorer_first_name) = %s AND LOWER(explorer_last_name) = %s AND parent_email = %s)) LIMIT 1",
					$explorer_email,
					$first_name_lower,
					$last_name_lower,
					$parent_email
				),
				ARRAY_A
			);
			if ( ! empty( $exp_row['scout_id'] ) ) {
				return (int) $exp_row['scout_id'];
			}
		}

		return 0;
	}

	private function backfill_companion_scout_id( string $target_type, int $scout_id, string $first_name, string $last_name, string $explorer_email, string $parent_email ): void {
		if ( ! method_exists( $this->wpdb, 'query' ) || ! method_exists( $this->wpdb, 'prepare' ) ) {
			return;
		}

		$table = $target_type === 'participant'
			? "{$this->wpdb->prefix}ems_participant_signups"
			: "{$this->wpdb->prefix}ems_expedition_signups";

		$first_name_lower = strtolower( trim( $first_name ) );
		$last_name_lower  = strtolower( trim( $last_name ) );
		$explorer_email   = trim( $explorer_email );
		$parent_email     = trim( $parent_email );

		$this->wpdb->query(
			$this->wpdb->prepare(
				"UPDATE {$table} SET scout_id = %d WHERE scout_id = 0 AND signup_status = 'submitted' AND ((explorer_email = %s AND explorer_email != '') OR (LOWER(explorer_first_name) = %s AND LOWER(explorer_last_name) = %s AND (parent_email = %s OR parent_email = '' OR %s = '')))",
				$scout_id,
				$explorer_email,
				$first_name_lower,
				$last_name_lower,
				$parent_email,
				$parent_email
			)
		);
	}

	/**
	 * Re-sync existing active signups from Fluent Forms submissions.
	 * Updates records using current field mappings and archives records whose submission or form was deleted.
	 *
	 * @return array{updated: int, archived: int}
	 */
	public function resync_existing_signups(): array {
		$updated  = 0;
		$archived = 0;

		$part_config = $this->get_participant_config();
		$exp_config  = $this->get_expedition_config();

		$forms_table     = $this->wpdb->prefix . 'fluentform_forms';
		$has_forms_table = method_exists( $this->wpdb, 'get_var' )
			&& method_exists( $this->wpdb, 'prepare' )
			&& $this->wpdb->get_var( $this->wpdb->prepare( 'SHOW TABLES LIKE %s', $forms_table ) ) === $forms_table;

		$fetch_valid_submission = function ( int $submission_id ) use ( $has_forms_table, $forms_table ): ?array {
			if ( $submission_id <= 0 ) {
				return null;
			}
			$sub = $this->wpdb->get_row(
				$this->wpdb->prepare(
					"SELECT id, form_id, response, status FROM {$this->wpdb->prefix}fluentform_submissions WHERE id = %d",
					$submission_id
				),
				ARRAY_A
			);
			if ( ! $sub || ( $sub['status'] ?? '' ) === 'trashed' ) {
				return null;
			}
			if ( $has_forms_table ) {
				$form_id     = (int) ( $sub['form_id'] ?? 0 );
				$form_exists = $this->wpdb->get_var(
					$this->wpdb->prepare(
						"SELECT id FROM {$forms_table} WHERE id = %d",
						$form_id
					)
				);
				if ( empty( $form_exists ) ) {
					return null;
				}
			}
			return $sub;
		};

		// 1. Participant signups
		$participant_rows = $this->signup_repo->get_participant_signups( 'submitted' );
		foreach ( $participant_rows as $row ) {
			$signup_id     = (int) ( $row['id'] ?? 0 );
			$submission_id = (int) ( $row['form_submission_id'] ?? 0 );
			$sub           = $fetch_valid_submission( $submission_id );

			if ( ! $sub ) {
				$this->signup_repo->archive_participant_signup( $signup_id );
				++$archived;
				continue;
			}

			$form_data = json_decode( (string) ( $sub['response'] ?? '' ), true );
			if ( ! is_array( $form_data ) ) {
				continue;
			}

			$parsed = $this->build_participant_submission_data( $submission_id, $form_data, $part_config, true );
			if ( ! empty( $row['scout_id'] ) ) {
				$parsed['scout_id'] = (int) $row['scout_id'];
			}
			if ( ! empty( $row['unit_id'] ) ) {
				$parsed['unit_id']      = (int) $row['unit_id'];
				$parsed['unit_name']    = $row['unit_name'] ?? $parsed['unit_name'];
				$parsed['leader_email'] = ! empty( $row['leader_email'] ) ? $row['leader_email'] : $parsed['leader_email'];
			}
			if ( ! empty( $row['dofe_number'] ) && empty( $parsed['dofe_number'] ) ) {
				$parsed['dofe_number'] = $row['dofe_number'];
			}

			if ( $this->signup_repo->update_participant_signup_from_sync( $signup_id, $parsed ) ) {
				++$updated;
			}
		}

		// 2. Expedition signups
		$expedition_rows = $this->signup_repo->get_expedition_signups( 'submitted' );
		foreach ( $expedition_rows as $row ) {
			$signup_id     = (int) ( $row['id'] ?? 0 );
			$submission_id = (int) ( $row['form_submission_id'] ?? 0 );
			$sub           = $fetch_valid_submission( $submission_id );

			if ( ! $sub ) {
				$this->signup_repo->archive_expedition_signup( $signup_id );
				++$archived;
				continue;
			}

			$form_data = json_decode( (string) ( $sub['response'] ?? '' ), true );
			if ( ! is_array( $form_data ) ) {
				continue;
			}

			$parsed = $this->build_expedition_submission_data( $submission_id, $form_data, $exp_config, true );
			if ( ! empty( $row['scout_id'] ) ) {
				$parsed['scout_id'] = (int) $row['scout_id'];
			}
			if ( ! empty( $row['unit_id'] ) ) {
				$parsed['unit_id']      = (int) $row['unit_id'];
				$parsed['unit_name']    = $row['unit_name'] ?? $parsed['unit_name'];
				$parsed['leader_email'] = ! empty( $row['leader_email'] ) ? $row['leader_email'] : $parsed['leader_email'];
			}

			if ( $this->signup_repo->update_expedition_signup_from_sync( $signup_id, $parsed ) ) {
				++$updated;
			}
		}

		return array(
			'updated'  => $updated,
			'archived' => $archived,
		);
	}

	public function handle_payment_status( $status, $submission ): void {
		$entryId = (int) ( is_object( $submission )
			? ( $submission->id ?? 0 )
			: ( is_array( $submission ) ? ( $submission['id'] ?? 0 ) : $submission ) );

		if ( $entryId <= 0 ) {
			return;
		}

		$mapped_status = in_array( $status, array( 'paid', 'succeeded' ), true ) ? 'paid' : 'pending';

		// Check participant signup
		$p_existing = $this->signup_repo->get_participant_signup( $entryId );
		if ( $p_existing && $p_existing['payment_status'] === 'paid' && $mapped_status !== 'paid' ) {
			return;
		}

		// Check expedition signup
		$e_existing = $this->signup_repo->get_expedition_signup( $entryId );
		if ( $e_existing && $e_existing['payment_status'] === 'paid' && $mapped_status !== 'paid' ) {
			return;
		}

		$this->signup_repo->update_payment_status_by_submission_id( $entryId, $mapped_status );
	}

	public function populate_parent_email( array $data, $form ): array {
		$form_id             = (int) ( is_array( $form ) ? ( $form['id'] ?? 0 ) : ( $form->id ?? 0 ) );
		$participant_form_id = (int) get_option( 'ems_fluent_participant_form_id', 6 );
		$expedition_form_id  = (int) get_option( 'ems_fluent_expedition_form_id', 7 );

		$target_field = 'signup_parent_email';
		if ( $form_id === $participant_form_id ) {
			$config       = get_option( 'ems_participant_form_mappings', array() );
			$target_field = $config['parent_email_field'] ?? 'signup_parent_email';
		} elseif ( $form_id === $expedition_form_id ) {
			$config       = get_option( 'ems_expedition_form_mappings', array() );
			$target_field = $config['parent_email_field'] ?? 'signup_parent_email';
		}

		if ( ( $data['attributes']['name'] ?? '' ) !== $target_field ) {
			return $data;
		}

		$user = get_userdata( get_current_user_id() );
		if ( $user && ! empty( $user->user_email ) ) {
			$data['attributes']['value']    = $user->user_email;
			$data['settings']['value']      = $user->user_email;
			$data['attributes']['readonly'] = 'readonly';

			$classes = $data['attributes']['class'] ?? '';
			if ( strpos( $classes, 'ff-read-only' ) === false ) {
				$data['attributes']['class'] = trim( $classes . ' ff-read-only' );
			}
		}
		return $data;
	}

	public function populate_explorer_email( array $data, $form ): array {
		$form_id             = (int) ( is_array( $form ) ? ( $form['id'] ?? 0 ) : ( $form->id ?? 0 ) );
		$participant_form_id = (int) get_option( 'ems_fluent_participant_form_id', 6 );
		$expedition_form_id  = (int) get_option( 'ems_fluent_expedition_form_id', 7 );

		$target_field = 'signup_explorer_email';
		if ( $form_id === $participant_form_id ) {
			$config       = get_option( 'ems_participant_form_mappings', array() );
			$target_field = $config['explorer_email_field'] ?? 'signup_explorer_email';
		} elseif ( $form_id === $expedition_form_id ) {
			$config       = get_option( 'ems_expedition_form_mappings', array() );
			$target_field = $config['explorer_email_field'] ?? 'signup_explorer_email';
		}

		$field_name = $data['attributes']['name'] ?? '';
		$allowed_explorer_fields = array_unique( array( $target_field, 'signup_email', 'signup_explorer_email' ) );
		if ( ! in_array( $field_name, $allowed_explorer_fields, true ) ) {
			return $data;
		}

		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return $data;
		}

		$children_meta = $this->get_allowed_children_for_user( $user_id );
		if ( empty( $children_meta ) || ! is_array( $children_meta ) ) {
			return $data;
		}

		$temp_children = array();
		$encrypted     = get_transient( 'ems_sess_children_' . $user_id );
		if ( $encrypted !== false ) {
			$decrypted = \EMS\Core\Encryption::decrypt( $encrypted );
			if ( $decrypted !== false ) {
				$temp_children = json_decode( $decrypted, true ) ?: array();
			}
		}
		$temp_by_id = array_column( $temp_children, null, 'scout_id' );

		foreach ( $children_meta as $child ) {
			$scout_id = (int) ( $child['scout_id'] ?? 0 );
			if ( ! $scout_id ) {
				continue;
			}

			$child_enrich = $temp_by_id[ $scout_id ] ?? array();
			$email        = $child_enrich['email'] ?? '';

			if ( ! empty( $email ) ) {
				$data['attributes']['value'] = $email;
				$data['settings']['value']   = $email;

				// Add ff-read-only class
				if ( isset( $data['attributes']['class'] ) && is_array( $data['attributes']['class'] ) ) {
					if ( ! in_array( 'ff-read-only', $data['attributes']['class'], true ) ) {
						$data['attributes']['class'][] = 'ff-read-only';
					}
				} else {
					$current_class = $data['attributes']['class'] ?? '';
					if ( strpos( $current_class, 'ff-read-only' ) === false ) {
						$data['attributes']['class'] = trim( $current_class . ' ff-read-only' );
					}
				}

				return $data;
			}
		}

		return $data;
	}

	public function populate_leader_email( array $data, $form ): array {
		$form_id             = (int) ( is_array( $form ) ? ( $form['id'] ?? 0 ) : ( $form->id ?? 0 ) );
		$participant_form_id = (int) get_option( 'ems_fluent_participant_form_id', 6 );
		$expedition_form_id  = (int) get_option( 'ems_fluent_expedition_form_id', 7 );

		$target_field = 'signup_leader_email';
		if ( $form_id === $participant_form_id ) {
			$config       = get_option( 'ems_participant_form_mappings', array() );
			$target_field = $config['leader_email_field'] ?? 'signup_leader_email';
		} elseif ( $form_id === $expedition_form_id ) {
			$config       = get_option( 'ems_expedition_form_mappings', array() );
			$target_field = $config['leader_email_field'] ?? 'signup_leader_email';
		}

		if ( ( $data['attributes']['name'] ?? '' ) !== $target_field ) {
			return $data;
		}

		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return $data;
		}

		$children_meta = $this->get_allowed_children_for_user( $user_id );
		if ( empty( $children_meta ) || ! is_array( $children_meta ) ) {
			return $data;
		}

		foreach ( $children_meta as $child ) {
			$res = $this->resolve_unit_for_child( $child );
			if ( ! empty( $res['leader_email'] ) ) {
				$data['attributes']['value'] = $res['leader_email'];
				$data['settings']['value']   = $res['leader_email'];
				return $data;
			}
		}

		return $data;
	}

	public function enqueue_form_script( $form ): void {
		$form_id             = (int) ( is_array( $form ) ? ( $form['id'] ?? 0 ) : ( $form->id ?? 0 ) );
		$participant_form_id = (int) get_option( 'ems_fluent_participant_form_id', 6 );
		$expedition_form_id  = (int) get_option( 'ems_fluent_expedition_form_id', 7 );

		if ( $form_id !== $participant_form_id && $form_id !== $expedition_form_id ) {
			return;
		}

		$user_id       = get_current_user_id();
		$children_meta = $user_id ? $this->get_allowed_children_for_user( $user_id ) : array();
		if ( ! is_array( $children_meta ) ) {
			$children_meta = array();
		}

		// Leader emails are resolved strictly server-side from wp_ems_units on submission
		// and must never be embedded in unauthenticated signup page HTML.
		$unit_mappings = array();

		$config = array();
		if ( $form_id === $participant_form_id ) {
			$config = get_option( 'ems_participant_form_mappings', array() );
		} elseif ( $form_id === $expedition_form_id ) {
			$config = get_option( 'ems_expedition_form_mappings', array() );
		}

		$js_fields = array(
			'scoutField'         => $config['scout_id_field'] ?? 'signup_child',
			'unitField'          => $config['esu_patrol_field'] ?? 'signup_unit',
			'explorerEmailField' => $config['explorer_email_field'] ?? 'signup_explorer_email',
			'leaderEmailField'   => $config['leader_email_field'] ?? 'signup_leader_email',
			'parentEmailField'   => $config['parent_email_field'] ?? 'signup_parent_email',
			'parentOtpField'     => $config['parent_otp_field'] ?? 'signup_parent_otp_code',
			'explorerOtpField'   => $config['explorer_otp_field'] ?? 'signup_explorer_otp_code',
			'firstNameField'     => $config['first_name_field'] ?? 'signup_child_name',
			'lastNameField'      => $config['last_name_field'] ?? 'signup_child_name',
			'dobField'           => $config['dob_field'] ?? 'signup_dob',
			'ajaxUrl'            => admin_url( 'admin-ajax.php' ),
			'nonce'              => wp_create_nonce( 'fluent_otp_nonce' ),
			'isLoggedIn'         => $this->is_logged_in_parent_or_network(),
			'formId'             => $form_id,
		);

		$js_mappings = array();
		foreach ( $children_meta as $child ) {
			$scout_id = (int) ( $child['scout_id'] ?? 0 );
			if ( ! $scout_id ) {
				continue;
			}

			$res = $this->resolve_unit_for_child( $child );

			$js_mappings[ $scout_id ] = array(
				'firstName'     => $child['first_name'] ?? '',
				'lastName'      => $child['last_name'] ?? '',
				'unitCode'      => $res['short_code'],
				'unitId'        => $res['unit_id'],
				'explorerEmail' => '',
				'dob'           => '',
				'leaderEmail'   => $res['leader_email'],
			);
		}

		$fluent_sync_path = function_exists( 'plugin_dir_path' ) ? plugin_dir_path( EMS_PLUGIN_FILE ) . 'assets/js/fluent-forms-sync.js' : '';
		$fluent_sync_ver  = ( $fluent_sync_path !== '' && file_exists( $fluent_sync_path ) ) ? (string) filemtime( $fluent_sync_path ) : EMS_VERSION;
		wp_enqueue_script(
			'ems-fluent-forms-sync',
			plugin_dir_url( EMS_PLUGIN_FILE ) . 'assets/js/fluent-forms-sync.js',
			array( 'jquery' ),
			$fluent_sync_ver,
			true
		);
		?>
		<script type="text/javascript">
			if (typeof window.emsFormMappings === 'undefined') {
				window.emsFormMappings = new Object();
			}
			if (typeof window.emsUnitMappings === 'undefined') {
				window.emsUnitMappings = new Object();
			}
			if (typeof window.emsFields === 'undefined') {
				window.emsFields = <?php echo wp_json_encode( $js_fields ); ?>;
			}
			Object.assign(window.emsFormMappings, <?php echo wp_json_encode( $js_mappings ); ?>);
			Object.assign(window.emsUnitMappings, <?php echo wp_json_encode( $unit_mappings ); ?>);
		</script>
		<?php
	}

	private function get_allowed_children_for_user( int $user_id ): array {
		$children = get_user_meta( $user_id, 'ems_children', true );
		if ( ! empty( $children ) && is_array( $children ) ) {
			return $children;
		}

		$access_type = get_user_meta( $user_id, 'ems_access_type', true );
		if ( $access_type === 'member' || $access_type === 'network_member' ) {
			$scout_ids = get_user_meta( $user_id, 'ems_scout_ids', true ) ?: array();
			if ( ! empty( $scout_ids ) ) {
				$user = get_userdata( $user_id );
				return array(
					array(
						'scout_id'    => (int) $scout_ids[0],
						'first_name'  => get_user_meta( $user_id, 'first_name', true ) ?: ( $user->first_name ?? '' ),
						'last_name'   => get_user_meta( $user_id, 'last_name', true ) ?: ( $user->last_name ?? '' ),
						'section_ids' => get_user_meta( $user_id, 'ems_section_ids', true ) ?: array(),
						'patrol'      => get_user_meta( $user_id, 'ems_unit', true ) ?: '',
					)
				);
			}
		}
		return array();
	}

	/**
	 * Returns the allowlist of email field names permitted for OTP dispatch.
	 *
	 * @return string[]
	 */
	private function get_allowed_otp_field_names(): array {
		$participant_cfg = get_option( 'ems_participant_form_mappings', array() );
		$expedition_cfg  = get_option( 'ems_expedition_form_mappings', array() );

		$fields = array(
			'signup_parent_email',
			'signup_explorer_email',
			'signup_email',
		);

		foreach ( array( $participant_cfg, $expedition_cfg ) as $cfg ) {
			if ( ! is_array( $cfg ) ) {
				continue;
			}
			foreach ( array( 'parent_email_field', 'explorer_email_field' ) as $key ) {
				if ( ! empty( $cfg[ $key ] ) && is_string( $cfg[ $key ] ) ) {
					$fields[] = sanitize_key( $cfg[ $key ] );
				}
			}
		}

		return array_values( array_unique( array_filter( $fields ) ) );
	}

	private function current_user_email_matches( string $email ): bool {
		if ( $email === '' || ! function_exists( 'wp_get_current_user' ) ) {
			return false;
		}
		$user = wp_get_current_user();
		if ( ! $user instanceof \WP_User || empty( $user->user_email ) ) {
			return false;
		}
		return strcasecmp( trim( $email ), trim( (string) $user->user_email ) ) === 0;
	}

	public function handle_send_fluent_otp(): void {
		check_ajax_referer( 'fluent_otp_nonce', 'security' );

		$email      = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$field_name = isset( $_POST['field_name'] ) ? sanitize_key( wp_unslash( $_POST['field_name'] ) ) : '';

		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Please provide a valid email address.', 'ems-plugin' ) ) );
		}

		if ( ! in_array( $field_name, $this->get_allowed_otp_field_names(), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid email field.', 'ems-plugin' ) ) );
		}

		// Rate-limit strictly by normalized email (independent of field_name) to prevent flooding.
		$rate_limit_key = 'fluent_otp_limit_' . md5( strtolower( $email ) );
		if ( get_transient( $rate_limit_key ) ) {
			wp_send_json_error( array( 'message' => __( 'Please wait 60 seconds before requesting another code.', 'ems-plugin' ) ) );
		}

		$otp = wp_rand( 100000, 999999 );
		$transient_key = 'fluent_otp_' . md5( $email . '_' . $field_name );

		set_transient( $transient_key, hash( 'sha256', (string) $otp ), 30 * MINUTE_IN_SECONDS );
		set_transient( $rate_limit_key, true, 60 );

		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		if ( \EMS\Core\Feature_Flags::is_enabled( 'notifications' ) ) {
			$service   = new \EMS\Modules\Notifications\Email_Template_Service();
			$mail_sent = $service->send(
				$email,
				\EMS\Modules\Notifications\Email_Template_Registry::OPTION_OTP_SUBJECT,
				\EMS\Modules\Notifications\Email_Template_Registry::DEFAULT_OTP_SUBJECT,
				\EMS\Modules\Notifications\Email_Template_Registry::OPTION_OTP_BODY,
				\EMS\Modules\Notifications\Email_Template_Registry::DEFAULT_OTP_BODY,
				\EMS\Modules\Notifications\Email_Template_Registry::OPTION_OTP_REPLY_TO,
				array(
					'{{otp}}'       => (string) $otp,
					'{{site_name}}' => $site_name,
				),
				true
			);
		} else {
			$subject   = sprintf( '[%s] Email Verification Code', $site_name );
			$body      = sprintf( 'Your verification code is: %s', (string) $otp );
			$mail_sent = (bool) wp_mail( $email, $subject, $body );
		}

		if ( $mail_sent ) {
			wp_send_json_success( array( 'message' => __( 'Verification code sent to your email.', 'ems-plugin' ) ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Failed to send verification email. Please try again.', 'ems-plugin' ) ) );
		}
	}

	public function handle_verify_fluent_otp(): void {
		check_ajax_referer( 'fluent_otp_nonce', 'security' );

		$email      = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$field_name = isset( $_POST['field_name'] ) ? sanitize_key( wp_unslash( $_POST['field_name'] ) ) : '';
		$code       = isset( $_POST['code'] ) ? sanitize_text_field( trim( wp_unslash( $_POST['code'] ) ) ) : '';

		if ( ! is_email( $email ) || empty( $code ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid parameters.', 'ems-plugin' ) ) );
		}

		$transient_key = 'fluent_otp_' . md5( $email . '_' . $field_name );
		$attempts_key  = 'fluent_otp_att_' . md5( $email . '_' . $field_name );
		$stored_hash   = get_transient( $transient_key );

		if ( ! $stored_hash ) {
			wp_send_json_error( array( 'message' => __( 'Verification code has expired or not requested.', 'ems-plugin' ) ) );
		}

		$attempts = (int) get_transient( $attempts_key );
		if ( $attempts >= 5 ) {
			delete_transient( $transient_key );
			delete_transient( $attempts_key );
			wp_send_json_error( array( 'message' => __( 'Too many incorrect attempts. Please request a new verification code.', 'ems-plugin' ) ) );
		}

		$ttl           = defined( 'MINUTE_IN_SECONDS' ) ? 15 * MINUTE_IN_SECONDS : 900;
		$expected_hash = hash( 'sha256', $code );

		if ( hash_equals( $stored_hash, $expected_hash ) || hash_equals( $stored_hash, 'VERIFIED_' . $expected_hash ) ) {
			delete_transient( $attempts_key );
			set_transient( $transient_key, 'VERIFIED_' . $expected_hash, $ttl );
			wp_send_json_success( array( 'message' => __( 'Email verified!', 'ems-plugin' ) ) );
		} else {
			set_transient( $attempts_key, $attempts + 1, $ttl );
			wp_send_json_error( array( 'message' => __( 'Incorrect verification code.', 'ems-plugin' ) ) );
		}
	}

	public function validate_email_otp( $errorMessage, $field, $formData, $fields, $form ) {
		$form_id             = (int) ( is_array( $form ) ? ( $form['id'] ?? 0 ) : ( $form->id ?? 0 ) );
		$participant_form_id = (int) get_option( 'ems_fluent_participant_form_id', 6 );
		$expedition_form_id  = (int) get_option( 'ems_fluent_expedition_form_id', 7 );

		$config = array();
		if ( $form_id === $participant_form_id ) {
			$config = get_option( 'ems_participant_form_mappings', array() );
		} elseif ( $form_id === $expedition_form_id ) {
			$config = get_option( 'ems_expedition_form_mappings', array() );
		}

		$parent_email_field   = $config['parent_email_field'] ?? 'signup_parent_email';
		$parent_otp_field     = $config['parent_otp_field'] ?? 'signup_parent_otp_code';
		$explorer_email_field = $config['explorer_email_field'] ?? 'signup_explorer_email';
		$explorer_otp_field   = $config['explorer_otp_field'] ?? 'signup_explorer_otp_code';

		$current_field = $field['name'] ?? '';
		if ( empty( $config['explorer_email_field'] ) && in_array( $current_field, array( 'signup_email', 'signup_explorer_email' ), true ) ) {
			$explorer_email_field = $current_field;
		} elseif ( empty( $config['explorer_email_field'] ) && ! isset( $formData[ $explorer_email_field ] ) && isset( $formData['signup_email'] ) ) {
			$explorer_email_field = 'signup_email';
		}

		if ( $current_field !== $parent_email_field && $current_field !== $explorer_email_field ) {
			return $errorMessage;
		}

		$email = isset( $formData[ $current_field ] ) ? sanitize_email( $formData[ $current_field ] ) : '';
		if ( empty( $email ) ) {
			return $errorMessage;
		}

		if ( $current_field === $parent_email_field && $this->is_logged_in_parent_or_network() && $this->current_user_email_matches( $email ) ) {
			return $errorMessage;
		}

		if ( $current_field === $explorer_email_field ) {
			$parent_email = isset( $formData[ $parent_email_field ] ) ? sanitize_email( $formData[ $parent_email_field ] ) : '';
			if ( $email === $parent_email ) {
				if ( $this->is_logged_in_parent_or_network() && $this->current_user_email_matches( $parent_email ) ) {
					return $errorMessage;
				}
				if ( $this->parent_email_verified ) {
					return $errorMessage;
				}
				$parent_code = isset( $formData[ $parent_otp_field ] ) ? sanitize_text_field( trim( $formData[ $parent_otp_field ] ) ) : '';
				if ( ! empty( $parent_code ) ) {
					$parent_transient_key = 'fluent_otp_' . md5( $parent_email . '_' . $parent_email_field );
					$parent_stored_hash   = get_transient( $parent_transient_key );
					if ( $parent_stored_hash && hash_equals( $parent_stored_hash, hash( 'sha256', $parent_code ) ) ) {
						return $errorMessage;
					}
				}
			}
		} elseif ( $current_field === $parent_email_field ) {
			$explorer_email = isset( $formData[ $explorer_email_field ] ) ? sanitize_email( $formData[ $explorer_email_field ] ) : '';
			if ( $email === $explorer_email ) {
				if ( $this->explorer_email_verified ) {
					return $errorMessage;
				}
				$explorer_code = isset( $formData[ $explorer_otp_field ] ) ? sanitize_text_field( trim( $formData[ $explorer_otp_field ] ) ) : '';
				if ( ! empty( $explorer_code ) ) {
					$explorer_transient_key = 'fluent_otp_' . md5( $explorer_email . '_' . $explorer_email_field );
					$explorer_stored_hash   = get_transient( $explorer_transient_key );
					if ( $explorer_stored_hash && hash_equals( $explorer_stored_hash, hash( 'sha256', $explorer_code ) ) ) {
						return $errorMessage;
					}
				}
			}
		}

		$otp_field_name = ( $current_field === $parent_email_field ) ? $parent_otp_field : $explorer_otp_field;
		$user_otp       = isset( $formData[ $otp_field_name ] ) ? sanitize_text_field( trim( $formData[ $otp_field_name ] ) ) : '';

		if ( empty( $user_otp ) ) {
			return __( 'Please verify this email address with the 6-digit code.', 'ems-plugin' );
		}

		$transient_key = 'fluent_otp_' . md5( $email . '_' . $current_field );
		$attempts_key  = 'fluent_otp_att_' . md5( $email . '_' . $current_field );
		$stored_hash   = get_transient( $transient_key );

		if ( ! $stored_hash ) {
			return __( 'The verification code has expired or was not requested.', 'ems-plugin' );
		}

		$attempts = (int) get_transient( $attempts_key );
		if ( $attempts >= 5 ) {
			delete_transient( $transient_key );
			delete_transient( $attempts_key );
			return __( 'Too many incorrect attempts. Please request a new verification code.', 'ems-plugin' );
		}

		$expected_hash = hash( 'sha256', $user_otp );
		if ( ! hash_equals( $stored_hash, $expected_hash ) && ! hash_equals( $stored_hash, 'VERIFIED_' . $expected_hash ) ) {
			$ttl = defined( 'MINUTE_IN_SECONDS' ) ? 15 * MINUTE_IN_SECONDS : 900;
			set_transient( $attempts_key, $attempts + 1, $ttl );
			return __( 'The verification code is incorrect.', 'ems-plugin' );
		}

		if ( $current_field === $parent_email_field ) {
			$this->parent_email_verified = true;
		} elseif ( $current_field === $explorer_email_field ) {
			$this->explorer_email_verified = true;
		}

		delete_transient( $transient_key );
		delete_transient( 'fluent_otp_att_' . md5( $email . '_' . $current_field ) );

		return $errorMessage;
	}

	public function bypass_otp_required_validation( $rules, $form ) {
		if ( ! $this->is_logged_in_parent_or_network() ) {
			return $rules;
		}

		$form_id             = (int) ( is_array( $form ) ? ( $form['id'] ?? 0 ) : ( $form->id ?? 0 ) );
		$participant_form_id = (int) get_option( 'ems_fluent_participant_form_id', 6 );
		$expedition_form_id  = (int) get_option( 'ems_fluent_expedition_form_id', 7 );

		$config = array();
		if ( $form_id === $participant_form_id ) {
			$config = get_option( 'ems_participant_form_mappings', array() );
		} elseif ( $form_id === $expedition_form_id ) {
			$config = get_option( 'ems_expedition_form_mappings', array() );
		}

		$parent_otp_field = $config['parent_otp_field'] ?? 'signup_parent_otp_code';

		if ( isset( $rules[ $parent_otp_field ]['required'] ) ) {
			unset( $rules[ $parent_otp_field ]['required'] );
		}

		return $rules;
	}

	public function bypass_otp_frontend_required( array $data, $form ): array {
		if ( ! $this->is_logged_in_parent_or_network() ) {
			return $data;
		}

		$form_id             = (int) ( is_array( $form ) ? ( $form['id'] ?? 0 ) : ( $form->id ?? 0 ) );
		$participant_form_id = (int) get_option( 'ems_fluent_participant_form_id', 6 );
		$expedition_form_id  = (int) get_option( 'ems_fluent_expedition_form_id', 7 );

		$config = array();
		if ( $form_id === $participant_form_id ) {
			$config = get_option( 'ems_participant_form_mappings', array() );
		} elseif ( $form_id === $expedition_form_id ) {
			$config = get_option( 'ems_expedition_form_mappings', array() );
		}

		$parent_otp_field = $config['parent_otp_field'] ?? 'signup_parent_otp_code';

		if ( ( $data['attributes']['name'] ?? '' ) === $parent_otp_field ) {
			unset( $data['attributes']['required'] );
			if ( isset( $data['settings']['validation_rules']['required'] ) ) {
				unset( $data['settings']['validation_rules']['required'] );
			}
		}

		return $data;
	}

	private function resolve_submission_unit( array $formData, array $config, string $submitted_unit_value ): array {
		$unit_id = 0;

		// 1. Check if signup_unitid is present in form data
		if ( ! empty( $formData['signup_unitid'] ) ) {
			$unit_id = (int) $formData['signup_unitid'];
		}

		// 2. Check if the submitted unit field contains a numeric unit ID
		if ( ! $unit_id && is_numeric( $submitted_unit_value ) ) {
			$unit_id = (int) $submitted_unit_value;
		}

		$unit = null;
		if ( $unit_id ) {
			$unit = $this->wpdb->get_row(
				$this->wpdb->prepare(
					"SELECT name, short_code, unit_id, leader_email FROM {$this->wpdb->prefix}ems_units WHERE unit_id = %d LIMIT 1",
					$unit_id
				),
				ARRAY_A
			);
		}

		// 3. Fallback: match by string short_code or name
		if ( empty( $unit ) && ! empty( $submitted_unit_value ) ) {
			$unit = $this->wpdb->get_row(
				$this->wpdb->prepare(
					"SELECT name, short_code, unit_id, leader_email FROM {$this->wpdb->prefix}ems_units WHERE short_code = %s OR name = %s LIMIT 1",
					$submitted_unit_value,
					$submitted_unit_value
				),
				ARRAY_A
			);
		}

		if ( ! empty( $unit ) ) {
			return array(
				'unit_id'      => (int) $unit['unit_id'],
				'unit_name'    => $unit['short_code'] ?: $unit['name'],
				'leader_email' => $unit['leader_email'] ?: '',
			);
		}

		return array(
			'unit_id'      => 0,
			'unit_name'    => $submitted_unit_value,
			'leader_email' => '',
		);
	}

	private function is_logged_in_parent_or_network(): bool {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		$user = wp_get_current_user();
		if ( ! $user instanceof \WP_User ) {
			return false;
		}
		$roles = (array) $user->roles;
		return in_array( 'administrator', $roles, true ) ||
		       in_array( 'ems_parent', $roles, true ) ||
		       in_array( 'ems_network_member', $roles, true );
	}
}
