<?php
declare(strict_types=1);

namespace EMS\Modules\Notifications\Services;

use EMS\Core\Feature_Flags;
use EMS\Modules\Notifications\Email_Template_Registry;
use EMS\Modules\Notifications\Email_Template_Service;

/**
 * Centralized outbound email dispatch and notification logging service.
 *
 * Ensures all templated and transactional emails apply effective addressing
 * policies, respect the notifications module feature flag, and record
 * standardized rows in {$wpdb->prefix}ems_notification_logs.
 */
class NotificationDispatcher {

	private ?object $wpdb;
	private Email_Template_Registry $registry;
	private Email_Template_Service $template_service;
	private TemplateRecipientResolver $resolver;

	public function __construct(
		?object $wpdb = null,
		?Email_Template_Registry $registry = null,
		?Email_Template_Service $template_service = null,
		?TemplateRecipientResolver $resolver = null
	) {
		$this->wpdb             = $wpdb;
		$this->registry         = $registry ?? new Email_Template_Registry();
		$this->template_service = $template_service ?? new Email_Template_Service();
		$this->resolver         = $resolver ?? new TemplateRecipientResolver();
	}

	private function get_wpdb(): ?\wpdb {
		if ( $this->wpdb === null ) {
			global $wpdb;
			$this->wpdb = $wpdb ?? null;
		}
		return ( is_object( $this->wpdb ) && method_exists( $this->wpdb, 'insert' ) ) ? $this->wpdb : null;
	}

	/**
	 * Sends a registered template email using its effective addressing policy and logs the outcome.
	 *
	 * @param string               $slug         Template slug in Email_Template_Registry.
	 * @param array<string, mixed> $context      Recipient resolution context.
	 * @param array<string,string> $replacements Token => value map.
	 * @param array<string, mixed> $options      Optional keys: trigger_type, target_scout_id, target_signup_id, target_signup_type, metadata, headers, subject_override, body_override.
	 * @return array{sent:bool,status:string,to:string,cc:array<int,string>,bcc:array<int,string>}
	 */
	public function sendTemplated(
		string $slug,
		array $context,
		array $replacements = array(),
		array $options = array()
	): array {
		if ( ! Feature_Flags::is_enabled( 'notifications' ) ) {
			return array(
				'sent'   => false,
				'status' => 'module_disabled',
				'to'     => '',
				'cc'     => array(),
				'bcc'    => array(),
			);
		}

		$def = $this->registry->get( $slug );
		if ( ! is_array( $def ) ) {
			return array(
				'sent'   => false,
				'status' => 'unknown_template',
				'to'     => '',
				'cc'     => array(),
				'bcc'    => array(),
			);
		}

		$policy   = $this->registry->get_effective_policy( $slug );
		$envelope = $this->resolver->resolveEnvelope( $context, $policy );
		$to       = (string) ( $envelope['to'] ?? '' );
		$cc       = (array) ( $envelope['cc'] ?? array() );
		$bcc      = array_values( array_unique( array_merge( (array) ( $envelope['bcc'] ?? array() ), (array) ( $envelope['digest_bcc_targets'] ?? array() ) ) ) );

		if ( ( $envelope['status'] ?? '' ) !== 'ready' || $to === '' ) {
			return array(
				'sent'   => false,
				'status' => 'skipped_no_email',
				'to'     => '',
				'cc'     => $cc,
				'bcc'    => $bcc,
			);
		}

		$rendered = $this->template_service->resolve_template(
			(string) $def['subject_option'],
			(string) $def['default_subject'],
			(string) $def['body_option'],
			(string) $def['default_body'],
			$replacements
		);

		$subject = isset( $options['subject_override'] ) && trim( (string) $options['subject_override'] ) !== ''
			? (string) $options['subject_override']
			: $rendered['subject'];
		$message = isset( $options['body_override'] ) && trim( (string) $options['body_override'] ) !== ''
			? (string) $options['body_override']
			: $rendered['message'];

		$extra_headers = is_array( $options['headers'] ?? null ) ? $options['headers'] : array();
		if ( ! empty( $cc ) ) {
			$extra_headers[] = 'Cc: ' . implode( ', ', $cc );
		}
		if ( ! empty( $bcc ) ) {
			$extra_headers[] = 'Bcc: ' . implode( ', ', $bcc );
		}
		if ( ! empty( $envelope['reply_to'] ) && is_email( (string) $envelope['reply_to'] ) ) {
			$extra_headers[] = 'Reply-To: ' . (string) $envelope['reply_to'];
		}

		$headers = $this->template_service->build_headers(
			(string) ( $def['reply_to_option'] ?? '' ),
			$replacements,
			$extra_headers,
			true
		);

		$attachments = array();
		if ( ! empty( $options['attachments'] ) && is_array( $options['attachments'] ) ) {
			foreach ( $options['attachments'] as $att ) {
				if ( is_string( $att ) && $att !== '' ) {
					$attachments[] = $att;
				}
			}
		}

		$sent = false;
		if ( function_exists( 'wp_mail' ) ) {
			$sent = ! empty( $attachments )
				? (bool) wp_mail( $to, $subject, $message, $headers, $attachments )
				: (bool) wp_mail( $to, $subject, $message, $headers );
		}

		$this->recordLog(
			array(
				'template_slug'      => $slug,
				'trigger_type'       => (string) ( $options['trigger_type'] ?? 'manual' ),
				'dispatch_mode'      => 'immediate',
				'recipient_to'       => $to,
				'recipient_cc'       => ! empty( $cc ) ? implode( ', ', $cc ) : null,
				'recipient_bcc'      => ! empty( $bcc ) ? implode( ', ', $bcc ) : null,
				'recipient_email'    => $to,
				'cc_emails'          => ! empty( $cc ) ? implode( ', ', $cc ) : null,
				'subject'            => $subject,
				'target_scout_id'    => $options['target_scout_id'] ?? null,
				'target_signup_id'   => $options['target_signup_id'] ?? null,
				'target_signup_type' => $options['target_signup_type'] ?? null,
				'metadata'           => $options['metadata'] ?? null,
				'status'             => $sent ? 'sent' : 'failed',
				'error_message'      => $sent ? null : 'wp_mail() returned false.',
			)
		);

		return array(
			'sent'   => $sent,
			'status' => $sent ? 'sent' : 'failed',
			'to'     => $to,
			'cc'     => $cc,
			'bcc'    => $bcc,
		);
	}

	/**
	 * Sends a direct email (non-template) and logs it to ems_notification_logs.
	 *
	 * @param array<int, string>   $cc
	 * @param array<int, string>   $bcc
	 * @param array<int, string>   $headers
	 * @param array<string, mixed> $options
	 */
	public function sendRaw(
		string $template_slug,
		string $to,
		string $subject,
		string $body,
		array $cc = array(),
		array $bcc = array(),
		array $headers = array(),
		array $options = array()
	): bool {
		if ( ! Feature_Flags::is_enabled( 'notifications' ) ) {
			return false;
		}

		$to = TemplateRecipientResolver::normalizeEmail( $to );
		if ( $to === '' ) {
			return false;
		}

		$all_headers = $headers;
		if ( ! empty( $cc ) ) {
			$all_headers[] = 'Cc: ' . implode( ', ', $cc );
		}
		if ( ! empty( $bcc ) ) {
			$all_headers[] = 'Bcc: ' . implode( ', ', $bcc );
		}

		$attachments = array();
		if ( ! empty( $options['attachments'] ) && is_array( $options['attachments'] ) ) {
			foreach ( $options['attachments'] as $att ) {
				if ( is_string( $att ) && $att !== '' ) {
					$attachments[] = $att;
				}
			}
		}

		$sent = false;
		if ( function_exists( 'wp_mail' ) ) {
			if ( ! empty( $attachments ) ) {
				$sent = (bool) wp_mail( $to, $subject, $body, $all_headers, $attachments );
			} else {
				$sent = empty( $all_headers )
					? (bool) wp_mail( $to, $subject, $body )
					: (bool) wp_mail( $to, $subject, $body, $all_headers );
			}
		}

		$this->recordLog(
			array(
				'template_slug'      => $template_slug,
				'trigger_type'       => (string) ( $options['trigger_type'] ?? 'manual' ),
				'dispatch_mode'      => 'immediate',
				'recipient_to'       => (string) ( $options['recipient_to_log'] ?? $to ),
				'recipient_cc'       => ! empty( $cc ) ? implode( ', ', $cc ) : null,
				'recipient_bcc'      => ! empty( $bcc ) ? implode( ', ', $bcc ) : null,
				'recipient_email'    => (string) ( $options['recipient_to_log'] ?? $to ),
				'cc_emails'          => ! empty( $cc ) ? implode( ', ', $cc ) : null,
				'subject'            => $subject,
				'target_scout_id'    => $options['target_scout_id'] ?? null,
				'target_signup_id'   => $options['target_signup_id'] ?? null,
				'target_signup_type' => $options['target_signup_type'] ?? null,
				'metadata'           => $options['metadata'] ?? null,
				'status'             => $sent ? 'sent' : 'failed',
				'error_message'      => $sent ? null : 'wp_mail() returned false.',
			)
		);

		return $sent;
	}

	/**
	 * Records a standardized row in {$wpdb->prefix}ems_notification_logs.
	 *
	 * @param array<string, mixed> $row
	 */
	public function recordLog( array $row ): void {
		$wpdb = $this->get_wpdb();
		if ( $wpdb === null ) {
			return;
		}

		$now    = function_exists( 'current_time' ) ? (string) current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' );
		$userId = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;

		$metadata = $row['metadata'] ?? null;
		if ( is_array( $metadata ) ) {
			$metadata = function_exists( 'wp_json_encode' ) ? wp_json_encode( $metadata ) : json_encode( $metadata );
		}

		$wpdb->insert(
			$wpdb->prefix . 'ems_notification_logs',
			array(
				'template_slug'      => substr( (string) ( $row['template_slug'] ?? '' ), 0, 64 ),
				'trigger_type'       => (string) ( $row['trigger_type'] ?? 'manual' ),
				'dispatch_mode'      => (string) ( $row['dispatch_mode'] ?? 'immediate' ),
				'recipient_to'       => substr( (string) ( $row['recipient_to'] ?? '' ), 0, 255 ),
				'recipient_cc'       => $row['recipient_cc'] ?? null,
				'recipient_bcc'      => $row['recipient_bcc'] ?? null,
				'recipient_email'    => substr( (string) ( $row['recipient_email'] ?? ( $row['recipient_to'] ?? '' ) ), 0, 255 ),
				'cc_emails'          => $row['cc_emails'] ?? ( $row['recipient_cc'] ?? null ),
				'subject'            => (string) ( $row['subject'] ?? '' ),
				'target_scout_id'    => $row['target_scout_id'] ?? null,
				'target_signup_id'   => $row['target_signup_id'] ?? null,
				'target_signup_type' => $row['target_signup_type'] ?? null,
				'metadata'           => $metadata,
				'status'             => (string) ( $row['status'] ?? 'sent' ),
				'error_message'      => $row['error_message'] ?? null,
				'triggered_by'       => $row['triggered_by'] ?? $userId,
				'sent_at'            => $row['sent_at'] ?? $now,
			)
		);
	}
}
