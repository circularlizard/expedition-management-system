<?php
namespace EMS\Tests\Modules\Notifications;

use Brain\Monkey\Functions;
use EMS\Modules\Notifications\Email_Template_Registry;
use EMS\Modules\Notifications\Email_Template_Service;
use EMS\Modules\Notifications\Services\ExpeditionOfferDispatcher;
use EMS\Tests\EMSTestCase;

class ExpeditionOfferDispatcherDatesTest extends EMSTestCase {

	public function test_offer_replacements_include_training_dates_and_start_end_times(): void {
		Functions\when( 'get_bloginfo' )->justReturn( 'SE Explorer Expeditions' );
		Functions\when( 'home_url' )->alias(
			static fn( string $path = '' ) => 'https://example.com' . $path
		);
		Functions\when( 'get_option' )->alias(
			static fn( string $key, mixed $default = false ) => $default
		);
		Functions\when( 'get_permalink' )->justReturn( false );
		Functions\when( 'apply_filters' )->alias(
			static function ( string $hook, $value ) {
				return $value;
			}
		);
		Functions\when( 'get_post_meta' )->alias(
			static function ( int $post_id, string $key, bool $single = false ) {
				$meta = array(
					305 => array(
						'ems_start_date' => '2027-05-08',
						'ems_end_date'   => '2027-05-08',
						'ems_start_time' => '09:00',
						'ems_end_time'   => '17:00',
					),
					306 => array(
						'ems_start_date' => '2027-05-15',
						'ems_end_date'   => '2027-05-15',
						'ems_start_time' => '09:00',
						'ems_end_time'   => '17:00',
					),
					101 => array(
						'ems_start_date' => '2027-06-05',
						'ems_end_date'   => '2027-06-07',
						'ems_start_time' => '08:30',
						'ems_end_time'   => '',
					),
					201 => array(
						'ems_start_date' => '2027-07-18',
						'ems_end_date'   => '2027-07-20',
						'ems_start_time' => '',
						'ems_end_time'   => '16:30',
					),
					91  => array(
						'ems_team_code' => 'H-T1-1',
					),
					92  => array(
						'ems_team_code' => 'H-SP1-1',
					),
					94  => array(
						'ems_team_code' => 'H-T2-1',
					),
				);
				return $meta[ $post_id ][ $key ] ?? '';
			}
		);

		$wpdb = new class {
			public string $prefix = 'wp_';
			public string $posts = 'wp_posts';
			public string $postmeta = 'wp_postmeta';

			public function prepare( string $query, mixed ...$args ): string {
				return $query;
			}

			/**
			 * @return array<int, array<string, mixed>>
			 */
			public function get_results( string $query, string $output = ARRAY_A ): array {
				return array(
					array(
						'expedition_signup_id' => 601,
						'team_post_id'         => 91,
						'expedition_id'        => 305,
						'exp_type'             => 'training',
					),
					array(
						'expedition_signup_id' => 601,
						'team_post_id'         => 94,
						'expedition_id'        => 306,
						'exp_type'             => 'training',
					),
					array(
						'expedition_signup_id' => 601,
						'team_post_id'         => 92,
						'expedition_id'        => 101,
						'exp_type'             => 'practice',
					),
					array(
						'expedition_signup_id' => 601,
						'team_post_id'         => 93,
						'expedition_id'        => 201,
						'exp_type'             => 'qualifying',
					),
				);
			}
		};

		$dispatcher = new ExpeditionOfferDispatcher(
			$wpdb,
			new Email_Template_Registry(),
			new Email_Template_Service()
		);

		$resolveMethod = new \ReflectionMethod( ExpeditionOfferDispatcher::class, 'resolve_expedition_dates_for_explorers' );
		$resolveMethod->setAccessible( true );

		$explorers = array(
			array(
				'expedition_signup_id'  => 601,
				'first_name'            => 'Cara',
				'last_name'             => 'Reid',
				'availability_override' => '',
				'training_expedition_id' => 305,
				'training_team_post_id'  => 91,
			),
		);

		$resolved = $resolveMethod->invoke( $dispatcher, $explorers );
		$this->assertArrayHasKey( 601, $resolved );
		$this->assertSame( "8 May 2027 (09:00 – 17:00)<br>15 May 2027 (09:00 – 17:00)", $resolved[601]['training_dates'] );
		$this->assertSame( '5 June 2027 (08:30) - 7 June 2027', $resolved[601]['practice_dates'] );
		$this->assertSame( '18 July 2027 - 20 July 2027 (16:30)', $resolved[601]['qualifier_dates'] );
		$this->assertSame( 'H-T1-1 / H-T2-1 / H-SP1-1', $resolved[601]['team_code'] );

		$buildMethod = new \ReflectionMethod( ExpeditionOfferDispatcher::class, 'build_replacements' );
		$buildMethod->setAccessible( true );
		$replacements = $buildMethod->invoke(
			$dispatcher,
			$explorers[0],
			$resolved[601],
			'<ul><li>Ben Jones</li></ul>',
			'31 Dec'
		);

		$this->assertSame( "8 May 2027 (09:00 – 17:00)<br>15 May 2027 (09:00 – 17:00)", $replacements['{{training_dates}}'] );
		$this->assertSame( '5 June 2027 (08:30) - 7 June 2027', $replacements['{{practice_dates}}'] );
		$this->assertSame( '18 July 2027 - 20 July 2027 (16:30)', $replacements['{{qualifier_dates}}'] );
		$this->assertSame( 'https://example.com/expedition-portal/', $replacements['{{portal_offer_url}}'] );
	}

	public function test_resolve_portal_url_uses_ems_portal_page_id_when_configured(): void {
		Functions\when( 'home_url' )->alias(
			static fn( string $path = '' ) => 'https://example.com' . $path
		);
		Functions\when( 'get_option' )->alias(
			static fn( string $key, mixed $default = false ) => $default
		);
		Functions\when( 'get_permalink' )->justReturn( false );
		Functions\when( 'get_option' )->alias(
			static fn( string $key, mixed $default = false ) => $key === 'ems_portal_page_id' ? 42 : $default
		);
		Functions\when( 'get_permalink' )->alias(
			static fn( int $post_id ) => $post_id === 42 ? 'https://example.com/custom-expedition-portal/' : false
		);

		$this->assertSame(
			'https://example.com/custom-expedition-portal/',
			Email_Template_Registry::resolve_portal_url()
		);
	}
}
