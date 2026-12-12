<?php
declare(strict_types=1);

namespace EMS\Tests\Unit\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use EMS\Services\DeadlinePolicyService;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class DeadlinePolicyServiceTest extends TestCase {
	use MockeryPHPUnitIntegration;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_evaluate_cutoff_enforces_hard_date_and_rolling_grace(): void {
		Functions\when( 'get_option' )->justReturn(
			array(
				'place_offer' => array(
					'communicated_date' => '2026-06-01',
					'hard_cutoff_date'  => '2026-06-05',
					'grace_days'        => 7,
				),
			)
		);

		$svc = new DeadlinePolicyService();

		// Before hard cutoff (2026-06-04 12:00 UTC) -> allowed
		$before = $svc->evaluate_cutoff( 'place_offer', '2026-05-20 10:00:00', strtotime( '2026-06-04 12:00:00 UTC' ) );
		$this->assertTrue( $before['allowed'] );
		$this->assertFalse( $before['grace_applied'] );
		$this->assertSame( '2026-06-05', $before['effective_hard_cutoff'] );

		// After hard cutoff (2026-06-07 12:00 UTC) with early allocation -> blocked
		$after = $svc->evaluate_cutoff( 'place_offer', '2026-05-20 10:00:00', strtotime( '2026-06-07 12:00:00 UTC' ) );
		$this->assertFalse( $after['allowed'] );

		// Late allocation (2026-06-03) + 7 grace days => effective cutoff 2026-06-10 -> allowed on 2026-06-07
		$grace = $svc->evaluate_cutoff( 'place_offer', '2026-06-03 10:00:00', strtotime( '2026-06-07 12:00:00 UTC' ) );
		$this->assertTrue( $grace['allowed'] );
		$this->assertTrue( $grace['grace_applied'] );
		$this->assertSame( '2026-06-10', $grace['effective_hard_cutoff'] );
	}

	public function test_offer_acceptance_declaration_and_hard_cutoff_timestamp(): void {
		Functions\when( 'get_option' )->alias(
			static function ( string $key, $default = false ) {
				if ( $key === DeadlinePolicyService::OPTION_NAME ) {
					return array(
						'place_offer' => array(
							'communicated_date' => '2026-06-01',
							'hard_cutoff_date'  => '2026-06-05',
							'grace_days'        => 7,
						),
					);
				}
				return $default;
			}
		);

		$svc = new DeadlinePolicyService();
		$this->assertSame( DeadlinePolicyService::DEFAULT_OFFER_ACCEPTANCE_DECLARATION, $svc->get_offer_acceptance_declaration() );
		$this->assertSame( DeadlinePolicyService::DEFAULT_OFFER_DECLINE_DISCLAIMER, $svc->get_offer_decline_disclaimer() );
		$this->assertSame( strtotime( '2026-06-05 23:59:59' ), $svc->getPlaceOfferHardCutoffTimestamp() );
		$this->assertSame( strtotime( '2026-06-10 23:59:59' ), $svc->getPlaceOfferHardCutoffTimestamp( '2026-06-03 10:00:00' ) );
	}

	public function test_rich_text_declaration_and_decline_disclaimer_preserve_safe_html(): void {
		Functions\when( 'wp_unslash' )->returnArg();
		$stored = array();
		Functions\when( 'update_option' )->alias(
			static function ( string $key, $value ) use ( &$stored ): bool {
				$stored[ $key ] = $value;
				return true;
			}
		);
		Functions\when( 'get_option' )->alias(
			static function ( string $key, $default = false ) use ( &$stored ) {
				return $stored[ $key ] ?? $default;
			}
		);

		$svc   = new DeadlinePolicyService();
		$input = '<p><strong>Confirm:</strong></p><ul><li>Item 1</li><li><a href="https://example.com">Link</a></li></ul><script>alert(1)</script>';
		$saved = $svc->save_offer_acceptance_declaration( $input );

		$this->assertStringContainsString( '<ul><li>Item 1</li>', $saved );
		$this->assertStringContainsString( '<strong>Confirm:</strong>', $saved );
		$this->assertStringContainsString( '<a href="https://example.com">Link</a>', $saved );
		$this->assertStringNotContainsString( '<script>', $saved );
		$this->assertSame( $saved, $svc->get_offer_acceptance_declaration() );

		$savedNotice = $svc->save_offer_decline_disclaimer( 'You can update your response before the deadline.' );
		$this->assertSame( 'You can update your response before the deadline.', $svc->get_offer_decline_disclaimer() );
		$this->assertSame( 'You can update your response before the deadline.', $savedNotice );

		$savedShared = $svc->save_offer_change_response_notice( '<p>Update before <strong>{{deadline}}</strong>.</p><script>alert(1)</script>' );
		$this->assertStringContainsString( '<p>Update before <strong>{{deadline}}</strong>.</p>', $savedShared );
		$this->assertStringNotContainsString( '<script>', $savedShared );
		$this->assertSame( $savedShared, $svc->get_offer_change_response_notice() );
	}
}
