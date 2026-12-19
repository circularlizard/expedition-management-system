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

	public function test_expedition_cost_resolves_from_qualifier_only_and_blank_when_unaligned_or_empty(): void {
		Functions\when( 'get_bloginfo' )->justReturn( 'SE Explorer Expeditions' );
		Functions\when( 'home_url' )->alias(
			static fn( string $path = '' ) => 'https://example.com' . $path
		);
		Functions\when( 'get_option' )->alias(
			static function ( string $key, mixed $default = false ) {
				if ( $key === 'ems_expedition_place_offer_parent_body' ) {
					return '<p>Cost:{{expedition_cost}}</p>';
				}
				return $default;
			}
		);
		Functions\when( 'get_permalink' )->justReturn( false );
		Functions\when( 'apply_filters' )->alias(
			static fn( string $hook, $value ) => $value
		);
		Functions\when( 'get_post_meta' )->alias(
			static function ( int $post_id, string $key, bool $single = false ) {
				$meta = array(
					101 => array(
						'ems_type'          => 'practice',
						'ems_start_date'    => '2027-06-05',
						'_ems_cost_display' => '£95',
					),
					201 => array(
						'_ems_stage'        => 'qualifier',
						'ems_start_date'    => '2027-07-18',
						'_ems_cost_display' => '£120–150',
					),
					202 => array(
						'ems_type'          => 'qualifying',
						'ems_start_date'    => '2027-08-01',
						'_ems_cost_display' => '',
					),
					301 => array(
						'ems_type'          => 'training',
						'ems_start_date'    => '2027-05-01',
						'_ems_cost_display' => '£30',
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
					// Signup 701: Practice (£95) + Qualifier (£120–150) -> should resolve £120–150
					array(
						'expedition_signup_id' => 701,
						'team_post_id'         => 11,
						'expedition_id'        => 101,
						'exp_type'             => 'practice',
					),
					array(
						'expedition_signup_id' => 701,
						'team_post_id'         => 12,
						'expedition_id'        => 201,
						'exp_type'             => 'qualifying',
					),
					// Signup 702: Practice (£95) + Training (£30), NO Qualifier -> must resolve ""
					array(
						'expedition_signup_id' => 702,
						'team_post_id'         => 13,
						'expedition_id'        => 101,
						'exp_type'             => 'practice',
					),
					array(
						'expedition_signup_id' => 702,
						'team_post_id'         => 14,
						'expedition_id'        => 301,
						'exp_type'             => 'training',
					),
					// Signup 703: Practice (£95) + Qualifier with blank cost -> must resolve "" (no fallback)
					array(
						'expedition_signup_id' => 703,
						'team_post_id'         => 15,
						'expedition_id'        => 101,
						'exp_type'             => 'practice',
					),
					array(
						'expedition_signup_id' => 703,
						'team_post_id'         => 16,
						'expedition_id'        => 202,
						'exp_type'             => 'qualifying',
					),
				);
			}
		};

		$dispatcher    = new ExpeditionOfferDispatcher( $wpdb, new Email_Template_Registry(), new Email_Template_Service() );
		$resolveMethod = new \ReflectionMethod( ExpeditionOfferDispatcher::class, 'resolve_expedition_dates_for_explorers' );
		$resolveMethod->setAccessible( true );
		$buildMethod   = new \ReflectionMethod( ExpeditionOfferDispatcher::class, 'build_replacements' );
		$buildMethod->setAccessible( true );
		$renderMethod  = new \ReflectionMethod( ExpeditionOfferDispatcher::class, 'render_offer_email' );
		$renderMethod->setAccessible( true );

		$explorers = array(
			array( 'expedition_signup_id' => 701, 'first_name' => 'A', 'last_name' => 'One', 'availability_override' => '' ),
			array( 'expedition_signup_id' => 702, 'first_name' => 'B', 'last_name' => 'Two', 'availability_override' => '' ),
			array( 'expedition_signup_id' => 703, 'first_name' => 'C', 'last_name' => 'Three', 'availability_override' => '' ),
		);

		$resolved = $resolveMethod->invoke( $dispatcher, $explorers );

		$this->assertSame( '£120–150', $resolved[701]['expedition_cost'] );
		$this->assertSame( '', $resolved[702]['expedition_cost'] );
		$this->assertSame( '', $resolved[703]['expedition_cost'] );

		$rep701 = $buildMethod->invoke( $dispatcher, $explorers[0], $resolved[701], '', '31 Dec' );
		$rep702 = $buildMethod->invoke( $dispatcher, $explorers[1], $resolved[702], '', '31 Dec' );
		$rep703 = $buildMethod->invoke( $dispatcher, $explorers[2], $resolved[703], '', '31 Dec' );

		$this->assertSame( '£120–150', $rep701['{{expedition_cost}}'] );
		$this->assertSame( '', $rep702['{{expedition_cost}}'] );
		$this->assertSame( '', $rep703['{{expedition_cost}}'] );

		$rendered701 = $renderMethod->invoke( $dispatcher, $rep701, 'expedition_place_offer_parent' );
		$rendered702 = $renderMethod->invoke( $dispatcher, $rep702, 'expedition_place_offer_parent' );

		$this->assertSame( '<p>Cost:£120–150</p>', $rendered701['message'] );
		$this->assertSame( '<p>Cost:</p>', $rendered702['message'] );
	}
}
