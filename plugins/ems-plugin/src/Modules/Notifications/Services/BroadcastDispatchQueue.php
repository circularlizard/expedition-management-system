<?php
declare(strict_types=1);

namespace EMS\Modules\Notifications\Services;

/**
 * Queues individual zero-exposure outbound emails into ems_notification_logs under
 * a shared batch_id and processes them in 20-message chunks via WP-Cron.
 */
class BroadcastDispatchQueue {

	public const CRON_HOOK  = 'ems_process_notification_batch';
	public const CHUNK_SIZE = 20;

	private ?object $wpdb;

	public function __construct( ?object $wpdb = null ) {
		$this->wpdb = $wpdb;
	}

	private function get_wpdb(): \wpdb {
		if ( $this->wpdb === null ) {
			global $wpdb;
			$this->wpdb = $wpdb;
		}
		/** @var \wpdb */
		return $this->wpdb;
	}

	/**
	 * Queues a batch of individual recipient messages and optional single_digest copy.
	 *
	 * @param array<int, array<string, mixed>> $items
	 * @param array<string, mixed>             $digestConfig
	 */
	public function queueBatch( array $items, array $digestConfig = array(), ?string $batchId = null ): string {
		$wpdb      = $this->get_wpdb();
		$table     = $wpdb->prefix . 'ems_notification_logs';
		$batchUuid = $batchId ?: $this->generateUuid();
		$now       = function_exists( 'current_time' ) ? (string) current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' );
		$userId    = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;

		$queuedCount   = 0;
		$sampleSubject = '';
		$sampleBody    = '';
		$templateSlug  = 'general_cohort_update';

		foreach ( $items as $item ) {
			$to      = TemplateRecipientResolver::normalizeEmail( $item['recipient_to'] ?? '' );
			$ccList  = TemplateRecipientResolver::normalizeEmailList( $item['recipient_cc'] ?? array() );
			$bccList = TemplateRecipientResolver::normalizeEmailList( $item['recipient_bcc'] ?? array() );
			$ccStr   = ! empty( $ccList ) ? implode( ', ', $ccList ) : null;
			$bccStr  = ! empty( $bccList ) ? implode( ', ', $bccList ) : null;

			$status = (string) ( $item['status'] ?? ( $to !== '' ? 'queued' : 'skipped_no_email' ) );
			if ( $to === '' ) {
				$status = 'skipped_no_email';
			}

			$slug    = (string) ( $item['template_slug'] ?? $templateSlug );
			$subject = (string) ( $item['subject'] ?? '' );
			$body    = (string) ( $item['body'] ?? '' );
			$headers = is_array( $item['headers'] ?? null ) ? $item['headers'] : array();

			$templateSlug = $slug;
			if ( $status === 'queued' ) {
				++$queuedCount;
				if ( $sampleSubject === '' ) {
					$sampleSubject = $subject;
					$sampleBody    = $body;
				}
			}

			$metadata = array(
				'body'     => $body,
				'headers'  => $headers,
				'reply_to' => (string) ( $item['reply_to'] ?? '' ),
				'context'  => is_array( $item['context'] ?? null ) ? $item['context'] : array(),
			);

			$wpdb->insert(
				$table,
				array(
					'template_slug'        => substr( $slug, 0, 64 ),
					'trigger_type'         => (string) ( $item['trigger_type'] ?? 'manual' ),
					'batch_id'             => $batchUuid,
					'dispatch_mode'        => (string) ( $item['dispatch_mode'] ?? 'batched' ),
					'recipient_to'         => substr( $to, 0, 255 ),
					'recipient_cc'         => $ccStr,
					'recipient_bcc'        => $bccStr,
					'recipient_email'      => substr( $to, 0, 190 ),
					'cc_emails'            => $ccStr,
					'subject'              => substr( $subject, 0, 255 ),
					'target_scout_id'      => (int) ( $item['target_scout_id'] ?? 0 ),
					'target_signup_id'     => isset( $item['target_signup_id'] ) && (int) $item['target_signup_id'] > 0 ? (int) $item['target_signup_id'] : null,
					'target_signup_type'   => $item['target_signup_type'] ?? null,
					'target_team_id'       => isset( $item['target_team_id'] ) && (int) $item['target_team_id'] > 0 ? (int) $item['target_team_id'] : null,
					'target_expedition_id' => isset( $item['target_expedition_id'] ) && (int) $item['target_expedition_id'] > 0 ? (int) $item['target_expedition_id'] : null,
					'dedupe_key'           => $item['dedupe_key'] ?? null,
					'status'               => $status,
					'metadata'             => wp_json_encode( $metadata ),
					'triggered_by'         => $userId,
					'sent_at'              => $now,
				)
			);
		}

		// Queue single_digest copy if configured and at least 1 message was queued.
		$digestRecipients = TemplateRecipientResolver::normalizeEmailList( $digestConfig['recipients'] ?? array() );
		if ( $queuedCount > 0 && ! empty( $digestRecipients ) ) {
			$primaryDigest = $digestRecipients[0];
			$extraDigest   = array_slice( $digestRecipients, 1 );
			$filterSummary = trim( (string) ( $digestConfig['filter_summary'] ?? 'Cohort / Team Broadcast' ) );
			$digestSubject = '[Leader / Archive Copy] ' . ( $sampleSubject !== '' ? $sampleSubject : $templateSlug );
			$rosterRows = array();
			foreach ( $items as $it ) {
				if ( ( $it['status'] ?? 'queued' ) === 'skipped_no_email' ) {
					continue;
				}
				$rosterRows[] = array(
					'explorer_name'  => (string) ( $it['explorer_name'] ?? 'Explorer' ),
					'unit_name'      => (string) ( $it['unit_name'] ?? '—' ),
					'team_code'      => (string) ( $it['team_code'] ?? '—' ),
					'to'             => (string) ( $it['recipient_to'] ?? '' ),
					'cc'             => (array) ( $it['recipient_cc'] ?? array() ),
					'delivery_label' => 'Queued',
				);
			}
			$digestBody = TemplateRecipientResolver::buildDigestHtml(
				$batchUuid,
				gmdate( 'Y-m-d H:i:s' ) . ' UTC',
				$rosterRows,
				$sampleBody,
				$filterSummary,
				true
			);

			$digestHeaders = array( 'Content-Type: text/html; charset=UTF-8' );
			if ( ! empty( $digestConfig['reply_to'] ) ) {
				$digestHeaders[] = 'Reply-To: ' . (string) $digestConfig['reply_to'];
			}

			$wpdb->insert(
				$table,
				array(
					'template_slug'      => substr( $templateSlug, 0, 64 ),
					'trigger_type'       => (string) ( $digestConfig['trigger_type'] ?? 'manual' ),
					'batch_id'           => $batchUuid,
					'dispatch_mode'      => 'digest_copy',
					'recipient_to'       => substr( $primaryDigest, 0, 255 ),
					'recipient_cc'       => null,
					'recipient_bcc'      => ! empty( $extraDigest ) ? implode( ', ', $extraDigest ) : null,
					'recipient_email'    => substr( $primaryDigest, 0, 190 ),
					'cc_emails'          => null,
					'subject'            => substr( $digestSubject, 0, 255 ),
					'target_scout_id'    => 0,
					'status'             => 'queued',
					'metadata'           => wp_json_encode(
						array(
							'body'    => $digestBody,
							'headers' => $digestHeaders,
						)
					),
					'triggered_by'       => $userId,
					'sent_at'            => $now,
				)
			);
		}

		if ( $queuedCount > 0 && function_exists( 'wp_schedule_single_event' ) ) {
			wp_schedule_single_event( time(), self::CRON_HOOK, array( $batchUuid ) );
		}

		return $batchUuid;
	}

	/**
	 * WP-Cron entrypoint to process a chunk of queued messages.
	 */
	public static function run_scheduled( ?string $batchId = null ): void {
		( new self() )->processBatchChunk( $batchId, self::CHUNK_SIZE );
	}

	/**
	 * Processes up to $limit queued rows for a batch (or globally if $batchId is null).
	 *
	 * @return array{processed: int, sent: int, failed: int, remaining: int}
	 */
	public function processBatchChunk( ?string $batchId = null, int $limit = self::CHUNK_SIZE ): array {
		$wpdb  = $this->get_wpdb();
		$table = $wpdb->prefix . 'ems_notification_logs';
		$limit = max( 1, $limit );

		if ( $batchId !== null && $batchId !== '' ) {
			$sql = $wpdb->prepare(
				"SELECT id, batch_id, recipient_to, recipient_cc, recipient_bcc, subject, metadata
				 FROM {$table}
				 WHERE status = 'queued' AND batch_id = %s
				 ORDER BY id ASC
				 LIMIT %d",
				$batchId,
				$limit
			);
		} else {
			$sql = $wpdb->prepare(
				"SELECT id, batch_id, recipient_to, recipient_cc, recipient_bcc, subject, metadata
				 FROM {$table}
				 WHERE status = 'queued'
				 ORDER BY id ASC
				 LIMIT %d",
				$limit
			);
		}

		$rows      = $wpdb->get_results( $sql, ARRAY_A ) ?: array();
		$processed = 0;
		$sent      = 0;
		$failed    = 0;
		$now       = function_exists( 'current_time' ) ? (string) current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' );

		foreach ( $rows as $row ) {
			++$processed;
			$id      = (int) $row['id'];
			$to      = trim( (string) ( $row['recipient_to'] ?? '' ) );
			$subject = (string) ( $row['subject'] ?? '' );
			$meta    = json_decode( (string) ( $row['metadata'] ?? '{}' ), true );
			$body    = is_array( $meta ) ? (string) ( $meta['body'] ?? '' ) : '';
			$headers = is_array( $meta ) && is_array( $meta['headers'] ?? null )
				? $meta['headers']
				: array( 'Content-Type: text/html; charset=UTF-8' );

			if ( ! empty( $row['recipient_cc'] ) ) {
				$headers[] = 'Cc: ' . (string) $row['recipient_cc'];
			}
			if ( ! empty( $row['recipient_bcc'] ) ) {
				$headers[] = 'Bcc: ' . (string) $row['recipient_bcc'];
			}

			$ok = false;
			if ( $to !== '' && function_exists( 'wp_mail' ) ) {
				$ok = (bool) wp_mail( $to, $subject, $body, $headers );
			}

			if ( $ok ) {
				++$sent;
				$wpdb->update(
					$table,
					array(
						'status'        => 'sent',
						'error_message' => null,
						'sent_at'       => $now,
					),
					array( 'id' => $id )
				);
			} else {
				++$failed;
				$wpdb->update(
					$table,
					array(
						'status'        => 'failed',
						'error_message' => $to === '' ? 'Missing recipient email.' : 'wp_mail() returned false.',
						'sent_at'       => $now,
					),
					array( 'id' => $id )
				);
			}
		}

		$remaining = 0;
		if ( $batchId !== null && $batchId !== '' ) {
			$remaining = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} WHERE status = 'queued' AND batch_id = %s",
					$batchId
				)
			);
			if ( $remaining > 0 && function_exists( 'wp_schedule_single_event' ) ) {
				wp_schedule_single_event( time() + 15, self::CRON_HOOK, array( $batchId ) );
			}
		}

		return array(
			'processed' => $processed,
			'sent'      => $sent,
			'failed'    => $failed,
			'remaining' => $remaining,
		);
	}

	/**
	 * Returns live progress counts for a batch.
	 *
	 * @return array<string, mixed>
	 */
	public function getBatchProgress( string $batchId ): array {
		$wpdb  = $this->get_wpdb();
		$table = $wpdb->prefix . 'ems_notification_logs';

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT status, COUNT(*) AS cnt FROM {$table} WHERE batch_id = %s GROUP BY status",
				$batchId
			),
			ARRAY_A
		) ?: array();

		$counts = array(
			'queued'           => 0,
			'sent'             => 0,
			'failed'           => 0,
			'skipped_no_email' => 0,
		);
		$total  = 0;

		foreach ( $rows as $row ) {
			$st  = (string) ( $row['status'] ?? '' );
			$cnt = (int) ( $row['cnt'] ?? 0 );
			if ( array_key_exists( $st, $counts ) ) {
				$counts[ $st ] = $cnt;
			}
			$total += $cnt;
		}

		$status = 'completed';
		if ( $total === 0 ) {
			$status = 'not_found';
		} elseif ( $counts['queued'] > 0 && ( $counts['sent'] > 0 || $counts['failed'] > 0 ) ) {
			$status = 'processing';
		} elseif ( $counts['queued'] > 0 ) {
			$status = 'queued';
		} elseif ( $counts['failed'] > 0 ) {
			$status = 'completed_with_errors';
		}

		return array(
			'batch_id'         => $batchId,
			'total'            => $total,
			'queued'           => $counts['queued'],
			'sent'             => $counts['sent'],
			'failed'           => $counts['failed'],
			'skipped_no_email' => $counts['skipped_no_email'],
			'status'           => $status,
		);
	}

	private function generateUuid(): string {
		if ( function_exists( 'wp_generate_uuid4' ) ) {
			return (string) wp_generate_uuid4();
		}
		$data    = random_bytes( 16 );
		$data[6] = chr( ( ord( $data[6] ) & 0x0f ) | 0x40 );
		$data[8] = chr( ( ord( $data[8] ) & 0x3f ) | 0x80 );
		return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $data ), 4 ) );
	}
}
