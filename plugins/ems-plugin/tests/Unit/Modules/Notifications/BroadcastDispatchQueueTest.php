<?php
declare(strict_types=1);

namespace EMS\Tests\Unit\Modules\Notifications;

use Brain\Monkey\Functions;
use EMS\Modules\Notifications\Services\BroadcastDispatchQueue;
use EMS\Tests\EMSTestCase;
use Mockery;

class BroadcastDispatchQueueTest extends EMSTestCase {

	public function test_queue_batch_writes_individual_rows_and_single_digest_copy(): void {
		$wpdb         = Mockery::mock( 'wpdb' );
		$wpdb->prefix = 'wp_';

		$insertedRows = array();
		$wpdb->shouldReceive( 'insert' )
			->times( 3 )
			->with(
				'wp_ems_notification_logs',
				Mockery::on(
					static function ( array $data ) use ( &$insertedRows ): bool {
						$insertedRows[] = $data;
						return true;
					}
				)
			)
			->andReturn( 1 );

		Functions\when( 'current_time' )->justReturn( '2026-06-01 12:00:00' );
		Functions\when( 'get_current_user_id' )->justReturn( 5 );
		Functions\when( 'wp_generate_uuid4' )->justReturn( '11111111-2222-4333-8444-555555555555' );
		Functions\when( 'wp_json_encode' )->alias( static fn( $v ) => json_encode( $v ) );
		Functions\when( 'is_email' )->alias( static fn( $e ) => is_string( $e ) && str_contains( $e, '@' ) );

		$scheduledHook = null;
		Functions\when( 'wp_schedule_single_event' )->alias(
			static function ( $ts, $hook, $args ) use ( &$scheduledHook ): bool {
				$scheduledHook = array( $hook, $args );
				return true;
			}
		);

		$queue   = new BroadcastDispatchQueue( $wpdb );
		$batchId = $queue->queueBatch(
			array(
				array(
					'template_slug' => 'general_cohort_update',
					'recipient_to'  => 'a@example.com',
					'recipient_cc'  => array( 'pa@example.com' ),
					'subject'       => 'Silver Update',
					'body'          => '<p>Hi A</p>',
				),
				array(
					'template_slug' => 'general_cohort_update',
					'recipient_to'  => 'b@example.com',
					'subject'       => 'Silver Update',
					'body'          => '<p>Hi B</p>',
				),
			),
			array(
				'recipients'     => array( 'lic@example.com', 'expeditions@sesscouts.org.uk' ),
				'filter_summary' => 'Silver Foot',
			)
		);

		$this->assertSame( '11111111-2222-4333-8444-555555555555', $batchId );
		$this->assertCount( 3, $insertedRows );
		$this->assertSame( 'batched', $insertedRows[0]['dispatch_mode'] );
		$this->assertSame( 'queued', $insertedRows[0]['status'] );
		$this->assertSame( 'digest_copy', $insertedRows[2]['dispatch_mode'] );
		$this->assertStringStartsWith( '[Leader / Archive Copy]', $insertedRows[2]['subject'] );
		$this->assertSame( 'lic@example.com', $insertedRows[2]['recipient_to'] );
		$this->assertSame( 'expeditions@sesscouts.org.uk', $insertedRows[2]['recipient_bcc'] );
		$this->assertSame( array( BroadcastDispatchQueue::CRON_HOOK, array( $batchId ) ), $scheduledHook );
	}

	public function test_process_batch_chunk_sends_and_updates_status_and_reports_progress(): void {
		$wpdb         = Mockery::mock( 'wpdb' );
		$wpdb->prefix = 'wp_';

		$wpdb->shouldReceive( 'prepare' )->andReturn( 'SQL' );
		$wpdb->shouldReceive( 'get_results' )->twice()->andReturn(
			array(
				array(
					'id'            => 10,
					'batch_id'      => 'batch-1',
					'recipient_to'  => 'a@example.com',
					'recipient_cc'  => 'pa@example.com',
					'recipient_bcc' => null,
					'subject'       => 'Hello A',
					'metadata'      => json_encode( array( 'body' => '<p>Body A</p>', 'headers' => array( 'Content-Type: text/html; charset=UTF-8' ) ) ),
				),
				array(
					'id'            => 11,
					'batch_id'      => 'batch-1',
					'recipient_to'  => 'b@example.com',
					'recipient_cc'  => null,
					'recipient_bcc' => null,
					'subject'       => 'Hello B',
					'metadata'      => json_encode( array( 'body' => '<p>Body B</p>', 'headers' => array( 'Content-Type: text/html; charset=UTF-8' ) ) ),
				),
			),
			array(
				array( 'status' => 'sent', 'cnt' => 1 ),
				array( 'status' => 'failed', 'cnt' => 1 ),
			)
		);

		$wpdb->shouldReceive( 'update' )->twice()->andReturn( 1 );
		$wpdb->shouldReceive( 'get_var' )->once()->andReturn( '0' );

		Functions\when( 'current_time' )->justReturn( '2026-06-01 12:01:00' );
		Functions\when( 'wp_mail' )->alias(
			static fn( $to ) => $to === 'a@example.com'
		);

		$queue = new BroadcastDispatchQueue( $wpdb );
		$res   = $queue->processBatchChunk( 'batch-1', 20 );

		$this->assertSame( 2, $res['processed'] );
		$this->assertSame( 1, $res['sent'] );
		$this->assertSame( 1, $res['failed'] );
		$this->assertSame( 0, $res['remaining'] );

		$progress = $queue->getBatchProgress( 'batch-1' );
		$this->assertSame( 2, $progress['total'] );
		$this->assertSame( 1, $progress['sent'] );
		$this->assertSame( 1, $progress['failed'] );
		$this->assertSame( 'completed_with_errors', $progress['status'] );
	}
}
