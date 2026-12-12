<?php
namespace EMS\Modules\Notifications;

use EMS\Contracts\BackupContributorInterface;
use EMS\Contracts\ModuleInterface;
use EMS\Core\Event_Bus;
use EMS\Core\Feature_Flags;
use EMS\Core\Shortcode_Boundary;

class NotificationsModule implements ModuleInterface, BackupContributorInterface {

	public function getSlug(): string {
		return 'notifications';
	}

	public function isAlwaysOn(): bool {
		return false;
	}

	public function register(): void {
		add_action(
			Services\BroadcastDispatchQueue::CRON_HOOK,
			array( Services\BroadcastDispatchQueue::class, 'run_scheduled' )
		);
		add_action(
			Services\DeadlineReminderCron::CRON_HOOK,
			array( Services\DeadlineReminderCron::class, 'run_scheduled' )
		);
		add_action( 'init', array( $this, 'ensure_offer_confirm_page' ), 20 );
		add_action( 'template_redirect', array( $this, 'send_offer_confirm_nocache_headers' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_and_enqueue_offer_confirm_assets' ) );
		add_shortcode( 'ems-offer-confirm', array( $this, 'render_offer_confirm_shortcode' ) );
		add_action(
			'rest_api_init',
			static function (): void {
				( new Email_Templates_Controller() )->register_routes();
				( new Broadcast_Controller() )->register_routes();
				( new Public_Offer_Token_Controller() )->register_routes();
			}
		);
	}

	public function boot(): void {
		Event_Bus::listen( 'ems.signup.form_submitted', array( $this, 'on_signup_form_submitted' ) );
		Event_Bus::listen( 'ems.volunteer.signup_submitted', array( $this, 'on_volunteer_signup' ) );
		Event_Bus::listen( 'ems.volunteer.signup_updated', array( $this, 'on_volunteer_signup' ) );
		add_filter( 'ems_customize_leader_invite_email', array( $this, 'filter_leader_invite_email' ), 10, 2 );
	}

	/**
	 * Transactional notification listener placeholder for Phase 3.
	 *
	 * @param object|mixed $payload
	 */
	public function on_signup_form_submitted( $payload ): void {
		// Log or dispatch transactional email chaser
	}

	/**
	 * Handles volunteer signup/update events via Event_Bus:
	 * sends confirmation email (with .ics attachment only when yes/if_needed events exist)
	 * and expedition admin mailbox copy, logging both in ems_notification_logs.
	 *
	 * @param array<string, mixed>|mixed $payload
	 */
	public function on_volunteer_signup(
		mixed $payload,
		?Services\NotificationDispatcher $dispatcher = null,
		?Services\VolunteerIcsGenerator $icsGenerator = null
	): void {
		if ( is_object( $payload ) ) {
			$payload = get_object_vars( $payload );
		}
		if ( ! Feature_Flags::is_enabled( 'notifications' ) || ! is_array( $payload ) ) {
			return;
		}

		$email = \EMS\Data\Volunteer_Repository::normalize_email( (string) ( $payload['email'] ?? '' ) );
		if ( $email === '' ) {
			return;
		}

		$dispatcher   = $dispatcher ?? new Services\NotificationDispatcher();
		$icsGenerator = $icsGenerator ?? new Services\VolunteerIcsGenerator();

		$isNew      = ! empty( $payload['is_new'] );
		$firstName  = trim( (string) ( $payload['first_name'] ?? '' ) );
		$lastName   = trim( (string) ( $payload['last_name'] ?? '' ) );
		$fullName   = trim( $firstName . ' ' . $lastName );
		$fullName   = $fullName !== '' ? $fullName : $email;
		$phone      = trim( (string) ( $payload['phone'] ?? '' ) );
		$pathway    = (string) ( $payload['pathway'] ?? 'expeditions' );
		$magicUrl   = (string) ( $payload['magic_link_url'] ?? '' );
		$siteName   = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'SE Explorer Expeditions';
		if ( $siteName === '' ) {
			$siteName = 'SE Explorer Expeditions';
		}

		$availability = is_array( $payload['availability'] ?? null ) ? $payload['availability'] : array();
		$eventsById   = is_array( $payload['events_by_id'] ?? null ) ? $payload['events_by_id'] : array();
		if ( empty( $eventsById ) && ! empty( $availability ) && function_exists( 'get_posts' ) ) {
			$rawEvents = ( new \EMS\Data\Expedition_Repository() )->list_all_chronological();
			foreach ( $rawEvents as $ev ) {
				if ( isset( $ev['ID'] ) ) {
					$eventsById[ (int) $ev['ID'] ] = $ev;
				}
			}
		}

		$complianceSummary    = $this->format_volunteer_compliance_html( $payload );
		$eventLimitsSummary   = $this->format_volunteer_event_limits_html( $payload );
		$nonEventRolesSummary = $this->format_volunteer_non_event_roles_html( (array) ( $payload['non_event_roles'] ?? array() ) );
		$availabilitySummary  = $this->format_volunteer_availability_html( $availability, $eventsById );

		$replacements = array(
			'{{site_name}}'               => esc_html( $siteName ),
			'{{volunteer_name}}'          => esc_html( $fullName ),
			'{{volunteer_email}}'         => esc_html( $email ),
			'{{volunteer_phone}}'         => esc_html( $phone !== '' ? $phone : 'Not provided' ),
			'{{pathway}}'                 => esc_html( $pathway ),
			'{{action_label}}'            => $isNew ? 'submitting' : 'updating',
			'{{action_title}}'            => $isNew ? 'Sign-Up' : 'Update',
			'{{compliance_summary}}'      => $complianceSummary,
			'{{event_limits_summary}}'    => $eventLimitsSummary,
			'{{non_event_roles_summary}}' => $nonEventRolesSummary,
			'{{availability_summary}}'    => $availabilitySummary,
			'{{magic_link_url}}'          => esc_url( $magicUrl ),
		);

		$icsPath = $icsGenerator->generateTempFile( $availability, $eventsById, $email );

		try {
			$dispatcher->sendTemplated(
				'volunteer_signup_confirmation',
				array(
					'volunteer_email' => $email,
					'email'           => $email,
				),
				$replacements,
				array(
					'trigger_type'       => 'event_bus',
					'target_signup_id'   => isset( $payload['volunteer_id'] ) ? (int) $payload['volunteer_id'] : null,
					'target_signup_type' => 'volunteer',
					'attachments'        => $icsPath !== null ? array( $icsPath ) : array(),
					'metadata'           => array(
						'event'        => $isNew ? 'ems.volunteer.signup_submitted' : 'ems.volunteer.signup_updated',
						'has_ics'      => $icsPath !== null,
						'volunteer_id' => $payload['volunteer_id'] ?? null,
					),
				)
			);
		} finally {
			if ( $icsPath !== null && file_exists( $icsPath ) ) {
				@unlink( $icsPath );
			}
		}

		$adminEmail        = \EMS\Modules\Volunteers\Volunteer_Constants::get_admin_email();
		$adminReplacements = $replacements;
		$adminReplacements['{{action_label}}'] = $isNew ? 'submitted' : 'updated';

		$dispatcher->sendTemplated(
			'volunteer_signup_admin_notice',
			array(
				'shared_mailbox' => $adminEmail,
			),
			$adminReplacements,
			array(
				'trigger_type'       => 'event_bus',
				'target_signup_id'   => isset( $payload['volunteer_id'] ) ? (int) $payload['volunteer_id'] : null,
				'target_signup_type' => 'volunteer',
				'metadata'           => array(
					'event'        => $isNew ? 'ems.volunteer.signup_submitted' : 'ems.volunteer.signup_updated',
					'audience'     => 'volunteer_admin',
					'volunteer_id' => $payload['volunteer_id'] ?? null,
				),
			)
		);
	}

	/**
	 * @param array<string, mixed> $payload
	 */
	private function format_volunteer_compliance_html( array $payload ): string {
		$items      = array();
		$adultRole  = $payload['holds_adult_role'] ?? null;
		if ( $adultRole === true || $adultRole === 1 ) {
			$items[] = '<li><strong>Adult Role in Scouts:</strong> Yes</li>';
			$mem     = trim( (string) ( $payload['scouts_membership_number'] ?? '' ) );
			if ( $mem !== '' ) {
				$items[] = '<li><strong>Scouts Membership Number:</strong> ' . esc_html( $mem ) . '</li>';
			}
		} elseif ( $adultRole === false || $adultRole === 0 ) {
			$items[] = '<li><strong>Adult Role in Scouts:</strong> No</li>';
			$pvg     = trim( (string) ( $payload['holds_scouts_pvg'] ?? '' ) );
			if ( $pvg !== '' ) {
				$items[] = '<li><strong>Scouts PVG:</strong> ' . esc_html( ucfirst( str_replace( '_', ' ', $pvg ) ) ) . '</li>';
			}
		}

		$permits = is_array( $payload['permits_qualifications'] ?? null ) ? $payload['permits_qualifications'] : array();
		$slugs   = is_array( $permits['slugs'] ?? null ) ? $permits['slugs'] : array();
		$other   = trim( (string) ( $permits['other_details'] ?? '' ) );
		$catalog = \EMS\Modules\Volunteers\Volunteer_Constants::canonical_permits();
		if ( ! empty( $slugs ) || $other !== '' ) {
			$labels = array();
			foreach ( $slugs as $slug ) {
				$labels[] = esc_html( $catalog[ $slug ] ?? (string) $slug );
			}
			$permText = implode( ', ', $labels );
			if ( $other !== '' ) {
				$permText = $permText !== ''
					? $permText . ' (' . esc_html( $other ) . ')'
					: esc_html( $other );
			}
			$items[] = '<li><strong>Permits &amp; Qualifications:</strong> ' . $permText . '</li>';
		}

		if ( empty( $items ) ) {
			return '<p><em>None specified</em></p>';
		}
		return '<ul>' . implode( '', $items ) . '</ul>';
	}

	/**
	 * Formats any set maximum event limits (Practice / Qualifier / Total).
	 *
	 * @param array<string, mixed> $payload
	 */
	private function format_volunteer_event_limits_html( array $payload ): string {
		$limitLabels = array(
			'max_practice_events'  => 'Max Practice',
			'max_qualifier_events' => 'Max Qualifier',
			'max_total_events'     => 'Max Total',
		);
		$items = array();
		foreach ( $limitLabels as $key => $label ) {
			if ( isset( $payload[ $key ] ) && $payload[ $key ] !== '' && $payload[ $key ] !== null ) {
				$items[] = '<li><strong>' . esc_html( $label ) . ':</strong> ' . (int) $payload[ $key ] . '</li>';
			}
		}

		if ( empty( $items ) ) {
			return '<p><em>No maximum limits set</em></p>';
		}
		return '<ul>' . implode( '', $items ) . '</ul>';
	}

	/**
	 * @param array<int, string> $roleSlugs
	 */
	private function format_volunteer_non_event_roles_html( array $roleSlugs ): string {
		if ( empty( $roleSlugs ) ) {
			return '<p><em>None selected</em></p>';
		}
		$catalog = array();
		foreach ( \EMS\Modules\Volunteers\Volunteer_Constants::get_non_event_roles( false ) as $role ) {
			$catalog[ $role['slug'] ] = $role['label'];
		}
		$items = array();
		foreach ( $roleSlugs as $slug ) {
			$items[] = '<li>' . esc_html( $catalog[ $slug ] ?? $slug ) . '</li>';
		}
		return '<ul>' . implode( '', $items ) . '</ul>';
	}

	/**
	 * Formats volunteer availability leading with expedition dates (and time context),
	 * followed by expedition name and plain-language availability.
	 *
	 * @param array<int, array<string, mixed>> $availability
	 * @param array<int, array<string, mixed>> $eventsById
	 */
	private function format_volunteer_availability_html( array $availability, array $eventsById ): string {
		$items = array();
		foreach ( $availability as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$status = strtolower( trim( (string) ( $entry['status'] ?? $entry['availability_status'] ?? 'no' ) ) );
			if ( ! in_array( $status, array( 'yes', 'if_needed' ), true ) ) {
				continue;
			}
			$expId = (int) ( $entry['expeditionId'] ?? $entry['expedition_post_id'] ?? 0 );
			$ev    = $eventsById[ $expId ] ?? array();
			$title = trim( (string) ( $entry['title'] ?? $ev['post_title'] ?? $ev['title'] ?? "Expedition #{$expId}" ) );
			$dateContext = $this->format_volunteer_event_date_context( $entry, $ev );
			$scope       = strtolower( trim( (string) ( $entry['attendanceScope'] ?? $entry['attendance_scope'] ?? 'full' ) ) );
			$notes       = trim( (string) ( $entry['partialNotes'] ?? $entry['partial_notes'] ?? '' ) );
			$partialDays = $entry['partialDays'] ?? $entry['partial_days'] ?? ( is_array( $entry['partialDetails'] ?? null ) ? ( $entry['partialDetails']['days'] ?? array() ) : array() );
			$daysList    = is_array( $partialDays )
				? array_values( array_filter( array_map( static fn( $d ): string => trim( (string) $d ), $partialDays ) ) )
				: array();
			$partialNights = $entry['partialNights'] ?? $entry['partial_nights'] ?? ( is_array( $entry['partialDetails'] ?? null ) ? ( $entry['partialDetails']['nights'] ?? array() ) : array() );
			$nightsList    = is_array( $partialNights )
				? array_values( array_filter( array_map( static fn( $n ): string => trim( (string) $n ), $partialNights ) ) )
				: array();
			$overnight   = strtolower( trim( (string) ( $entry['partialOvernight'] ?? $entry['partial_overnight'] ?? ( is_array( $entry['partialDetails'] ?? null ) ? ( $entry['partialDetails']['canStayOvernight'] ?? '' ) : '' ) ) ) );

			$statusPrefix = $status === 'if_needed' ? 'If Needed' : 'Yes';
			$plainAvailability = $scope === 'partial'
				? "{$statusPrefix}, some of it"
				: "{$statusPrefix}, entire event";

			$parts = array();
			if ( $dateContext !== '' ) {
				$parts[] = '<strong>' . esc_html( $dateContext ) . '</strong>';
			}
			$parts[] = '<strong>' . esc_html( $title ) . '</strong>';
			$parts[] = esc_html( $plainAvailability );
			$line    = implode( ' — ', $parts );

			if ( $scope === 'partial' ) {
				$partialParts = array();
				if ( ! empty( $daysList ) ) {
					$formattedDays = array_map(
						fn( string $d ): string => esc_html( $this->format_partial_date_label( $d, false ) ),
						$daysList
					);
					$partialParts[] = 'Days: ' . implode( ', ', $formattedDays );
				}
				if ( ! empty( $nightsList ) ) {
					$formattedNights = array_map(
						fn( string $n ): string => esc_html( $this->format_partial_date_label( $n, true ) ),
						$nightsList
					);
					$partialParts[] = 'Overnights: ' . implode( ', ', $formattedNights );
				}
				if ( $overnight === 'yes' ) {
					$partialParts[] = 'Overnight: Yes';
				} elseif ( $overnight === 'no' ) {
					$partialParts[] = 'Overnight: Daytime only';
				} elseif ( $overnight === 'unsure' ) {
					$partialParts[] = 'Overnight: Unsure';
				}
				if ( $notes !== '' ) {
					$partialParts[] = esc_html( $notes );
				}
				if ( ! empty( $partialParts ) ) {
					$line .= ' (' . implode( '; ', $partialParts ) . ')';
				}
			}
			$items[] = '<li>' . $line . '</li>';
		}

		if ( empty( $items ) ) {
			return '<p><em>No expedition weekends selected</em></p>';
		}
		return '<ul>' . implode( '', $items ) . '</ul>';
	}

	/**
	 * Formats the expedition date range and optional start/end time context.
	 *
	 * @param array<string, mixed> $entry
	 * @param array<string, mixed> $ev
	 */
	private function format_volunteer_event_date_context( array $entry, array $ev ): string {
		$startDate = trim( (string) ( $ev['ems_start_date'] ?? $ev['startDate'] ?? $entry['startDate'] ?? $entry['date'] ?? '' ) );
		$endDate   = trim( (string) ( $ev['ems_end_date'] ?? $ev['endDate'] ?? $entry['endDate'] ?? '' ) );
		$startTime = trim( (string) ( $ev['ems_start_time'] ?? $ev['startTime'] ?? $entry['startTime'] ?? '' ) );
		$endTime   = trim( (string) ( $ev['ems_end_time'] ?? $ev['endTime'] ?? $entry['endTime'] ?? '' ) );

		if ( $startDate === '' ) {
			return '';
		}

		$dateLabel = $startDate;
		try {
			$startDt = new \DateTimeImmutable( $startDate );
			$endDt   = $endDate !== '' ? new \DateTimeImmutable( $endDate ) : $startDt;
			if ( $endDt <= $startDt ) {
				$dateLabel = $startDt->format( 'j M Y' );
			} elseif ( $startDt->format( 'Y-m' ) === $endDt->format( 'Y-m' ) ) {
				$dateLabel = $startDt->format( 'j' ) . '–' . $endDt->format( 'j M Y' );
			} elseif ( $startDt->format( 'Y' ) === $endDt->format( 'Y' ) ) {
				$dateLabel = $startDt->format( 'j M' ) . ' – ' . $endDt->format( 'j M Y' );
			} else {
				$dateLabel = $startDt->format( 'j M Y' ) . ' – ' . $endDt->format( 'j M Y' );
			}
		} catch ( \Throwable ) {
			if ( $endDate !== '' && $endDate !== $startDate ) {
				$dateLabel = $startDate . ' – ' . $endDate;
			}
		}

		if ( $startTime !== '' && $endTime !== '' ) {
			return $dateLabel . ' (' . $startTime . ' – ' . $endTime . ')';
		}
		if ( $startTime !== '' ) {
			return $dateLabel . ' (from ' . $startTime . ')';
		}
		if ( $endTime !== '' ) {
			return $dateLabel . ' (until ' . $endTime . ')';
		}

		return $dateLabel;
	}

	private function format_partial_date_label( string $value, bool $isNight ): string {
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) === 1 ) {
			try {
				$dt    = new \DateTimeImmutable( $value );
				$label = $dt->format( 'D j M' );
				return $isNight ? $label . ' Overnight' : $label;
			} catch ( \Throwable ) {
				return $value;
			}
		}
		return $value;
	}

	/**
	 * Applies addressing policy and logs leader invite emails when Notifications is enabled.
	 *
	 * @param array<string, mixed> $email_data
	 * @param array<string, mixed> $context
	 * @return array<string, mixed>
	 */
	public function filter_leader_invite_email( array $email_data, array $context ): array {
		$user_email          = (string) ( $context['user_email'] ?? '' );
		$matching_unit_names = is_array( $context['units'] ?? null ) ? $context['units'] : array();
		$replacements        = is_array( $context['replacements'] ?? null ) ? $context['replacements'] : array();
		$default_subject     = (string) ( $context['default_subject'] ?? '' );
		$default_body        = (string) ( $context['default_body'] ?? '' );

		$email_service = new Email_Template_Service();
		$rendered      = $email_service->resolve_template(
			'ems_leader_invite_email_subject',
			$default_subject,
			'ems_leader_invite_email_body',
			$default_body,
			$replacements
		);

		$email_data['subject'] = $rendered['subject'];
		$email_data['message'] = $rendered['message'];

		$existing_headers = $email_data['headers'] ?? array();
		$was_array        = is_array( $existing_headers );
		$built_headers    = $email_service->build_headers(
			'ems_leader_invite_email_reply_to',
			$replacements,
			is_array( $existing_headers ) || is_string( $existing_headers ) ? $existing_headers : array()
		);

		$registry = new Email_Template_Registry();
		$resolver = new Services\TemplateRecipientResolver();
		$policy   = $registry->get_effective_policy( 'leader_invite' );
		$envelope = $resolver->resolveEnvelope(
			array(
				'unit_leader_email' => $user_email,
				'leader_email'      => $user_email,
			),
			$policy
		);
		$cc_list  = (array) ( $envelope['cc'] ?? array() );
		$bcc_list = array_values( array_unique( array_merge( (array) ( $envelope['bcc'] ?? array() ), (array) ( $envelope['digest_bcc_targets'] ?? array() ) ) ) );

		if ( ! empty( $cc_list ) ) {
			$built_headers[] = 'Cc: ' . implode( ', ', $cc_list );
		}
		if ( ! empty( $bcc_list ) ) {
			$built_headers[] = 'Bcc: ' . implode( ', ', $bcc_list );
		}
		$has_reply_to = false;
		foreach ( $built_headers as $h ) {
			if ( stripos( (string) $h, 'Reply-To:' ) === 0 ) {
				$has_reply_to = true;
				break;
			}
		}
		if ( ! $has_reply_to && ! empty( $envelope['reply_to'] ) && is_email( (string) $envelope['reply_to'] ) ) {
			$built_headers[] = 'Reply-To: ' . (string) $envelope['reply_to'];
		}

		if ( ! empty( $built_headers ) ) {
			$email_data['headers'] = $was_array ? $built_headers : implode( "\r\n", $built_headers );
		}

		if ( $user_email !== '' ) {
			( new Services\NotificationDispatcher() )->recordLog(
				array(
					'template_slug'   => 'leader_invite',
					'trigger_type'    => 'manual',
					'dispatch_mode'   => 'immediate',
					'recipient_to'    => $user_email,
					'recipient_cc'    => ! empty( $cc_list ) ? implode( ', ', $cc_list ) : null,
					'recipient_bcc'   => ! empty( $bcc_list ) ? implode( ', ', $bcc_list ) : null,
					'recipient_email' => $user_email,
					'cc_emails'       => ! empty( $cc_list ) ? implode( ', ', $cc_list ) : null,
					'subject'         => (string) $email_data['subject'],
					'metadata'        => array(
						'audience' => 'unit_leader',
						'units'    => $matching_unit_names,
					),
					'status'          => 'sent',
				)
			);
		}

		return $email_data;
	}

	/**
	 * Sends no-cache HTTP headers on pages hosting [ems-offer-confirm].
	 */
	public function send_offer_confirm_nocache_headers(): void {
		global $post;
		if ( ! is_a( $post, 'WP_Post' ) ) {
			return;
		}
		if ( has_shortcode( $post->post_content, 'ems-offer-confirm' ) && function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
	}

	/**
	 * Registers and conditionally enqueues [ems-offer-confirm] front-end assets.
	 */
	public function register_and_enqueue_offer_confirm_assets(): void {
		if ( ! defined( 'EMS_PLUGIN_FILE' ) ) {
			return;
		}
		$file_path = plugin_dir_path( EMS_PLUGIN_FILE ) . 'assets/js/ems-offer-confirm.js';
		$ver       = file_exists( $file_path ) ? (string) filemtime( $file_path ) : ( defined( 'EMS_VERSION' ) ? EMS_VERSION : '1.0.0' );
		$url       = plugin_dir_url( EMS_PLUGIN_FILE ) . 'assets/js/ems-offer-confirm.js';

		wp_register_script( 'ems-offer-confirm', $url, array(), $ver, true );

		global $post;
		if ( is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'ems-offer-confirm' ) ) {
			wp_enqueue_style( 'ems-portal' );
			wp_enqueue_script( 'ems-offer-confirm' );
		}
	}

	/**
	 * Renders the [ems-offer-confirm] shortcode inside a Shortcode_Boundary.
	 */
	public function render_offer_confirm_shortcode(): string {
		return Shortcode_Boundary::execute(
			function (): string {
				if ( function_exists( 'nocache_headers' ) && ! headers_sent() ) {
					nocache_headers();
				}

				if ( ! Feature_Flags::is_enabled( 'notifications' ) ) {
					return '<div class="ems-error-boundary ems-shortcode-disabled"><p>Offer confirmation is currently disabled or undergoing maintenance.</p></div>';
				}

				wp_enqueue_style( 'ems-portal' );
				wp_enqueue_script( 'ems-offer-confirm' );

				$portal_url     = home_url( '/expedition-portal/' );
				$portal_page_id = (int) get_option( 'ems_portal_page_id', 0 );
				if ( $portal_page_id > 0 ) {
					$permalink = get_permalink( $portal_page_id );
					if ( $permalink ) {
						$portal_url = $permalink;
					}
				}

				wp_localize_script(
					'ems-offer-confirm',
					'emsOfferConfirmConfig',
					array(
						'restUrl'   => get_rest_url( null, 'ems/v1' ),
						'portalUrl' => $portal_url,
					)
				);

				return '<div id="ems-offer-confirm-root" class="ems-portal-root"></div>';
			},
			array(),
			null,
			'ems-offer-confirm'
		);
	}

	/**
	 * Ensures the /expedition-offer/ WordPress page exists with the [ems-offer-confirm] shortcode.
	 */
	public function ensure_offer_confirm_page(): void {
		$page_id = (int) get_option( 'ems_offer_confirm_page_id', 0 );
		if ( $page_id > 0 && get_post_status( $page_id ) === 'publish' ) {
			return;
		}

		$existing = function_exists( 'get_page_by_path' ) ? get_page_by_path( 'expedition-offer' ) : null;
		if ( $existing instanceof \WP_Post && $existing->post_status === 'publish' ) {
			update_option( 'ems_offer_confirm_page_id', (int) $existing->ID );
			return;
		}

		$new_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Expedition Place Offer',
				'post_name'    => 'expedition-offer',
				'post_content' => '[ems-offer-confirm]',
				'post_status'  => 'publish',
			),
			true
		);
		if ( ! is_wp_error( $new_id ) ) {
			update_option( 'ems_offer_confirm_page_id', (int) $new_id );
		}
	}

	/**
	 * @return array<string>
	 */
	public function getBackupTables(): array {
		return array(
			'ems_email_templates',
			'ems_notification_logs',
		);
	}

	/**
	 * @return array<string>
	 */
	public function getBackupPostTypes(): array {
		return array();
	}

	/**
	 * @return array<string>
	 */
	public function getBackupOptionNames(): array {
		return array();
	}

	/**
	 * @return array<string, mixed>
	 */
	public function exportData(): array {
		return array();
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public function importData( array $data ): bool {
		return true;
	}
}
