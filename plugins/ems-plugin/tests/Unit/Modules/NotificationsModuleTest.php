<?php
namespace EMS\Tests\Unit\Modules;

use Brain\Monkey\Functions;
use EMS\Contracts\BackupContributorInterface;
use EMS\Modules\Notifications\NotificationsModule;
use EMS\Modules\Notifications\Services\BroadcastDispatchQueue;
use EMS\Modules\Notifications\Services\DeadlineReminderCron;
use EMS\Tests\EMSTestCase;

class NotificationsModuleTest extends EMSTestCase {

	public function test_getters_and_backup_contributor(): void {
		$module = new NotificationsModule();
		$this->assertSame( 'notifications', $module->getSlug() );
		$this->assertFalse( $module->isAlwaysOn() );
		$this->assertInstanceOf( BackupContributorInterface::class, $module );
		$this->assertSame(
			array( 'ems_email_templates', 'ems_notification_logs' ),
			$module->getBackupTables()
		);
		$this->assertSame( array(), $module->getBackupPostTypes() );
		$this->assertSame( array(), $module->getBackupOptionNames() );
		$this->assertSame( array(), $module->exportData() );
		$this->assertTrue( $module->importData( array() ) );
	}

	public function test_register_and_boot(): void {
		Functions\stubs( array( 'add_shortcode' ) );

		$module = new NotificationsModule();
		$module->register();
		$module->boot();

		$this->assertTrue( (bool) has_action( BroadcastDispatchQueue::CRON_HOOK ) );
		$this->assertTrue( (bool) has_action( DeadlineReminderCron::CRON_HOOK ) );
		$this->assertTrue( (bool) has_action( 'init', array( $module, 'ensure_offer_confirm_page' ) ) );
		$this->assertTrue( (bool) has_action( 'rest_api_init' ) );
		$this->assertTrue( (bool) has_action( 'ems.signup.form_submitted' ) );
		$this->assertTrue( (bool) has_filter( 'ems_customize_leader_invite_email', array( $module, 'filter_leader_invite_email' ) ) );
	}

	public function test_render_offer_confirm_shortcode_respects_feature_flag(): void {
		Functions\when( 'get_option' )->alias(
			static function ( $key, $default = false ) {
				if ( $key === 'ems_feature_flags' ) {
					return array( 'notifications' => false );
				}
				return $default;
			}
		);

		$module = new NotificationsModule();
		$output = $module->render_offer_confirm_shortcode();

		$this->assertStringContainsString( 'ems-shortcode-disabled', $output );
		$this->assertStringContainsString( 'currently disabled', $output );
	}
}
