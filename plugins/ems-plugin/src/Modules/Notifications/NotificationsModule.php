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
