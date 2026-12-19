<?php
declare(strict_types=1);

namespace EMS\Tests\Unit\Modules\Notifications;

use Brain\Monkey\Functions;
use EMS\Modules\Notifications\Public_Offer_Token_Controller;
use EMS\Modules\Notifications\Services\OfferActionTokenService;
use EMS\Services\DeadlinePolicyService;
use EMS\Tests\EMSTestCase;
use Mockery;

class OfferActionTokenAndControllerTest extends EMSTestCase {

	public function test_token_service_signs_verifies_and_invalidates_on_notified_at_or_cutoff(): void {
		Functions\when( 'wp_salt' )->justReturn( 'test-auth-salt-123456' );
		Functions\when( 'get_option' )->alias(
			static function ( string $k, $default = false ) {
				if ( $k === DeadlinePolicyService::OPTION_NAME ) {
					return array(
						'place_offer' => array(
							'communicated_date' => '2026-06-10',
							'hard_cutoff_date'  => '2026-06-15',
							'grace_days'        => 0,
						),
					);
				}
				return $default;
			}
		);
		Functions\when( 'home_url' )->justReturn( 'https://example.org/expedition-offer/' );

		$service = new OfferActionTokenService();
		$epoch   = strtotime( '2026-06-01 10:00:00' );
		$token   = $service->generateToken( 412, 104, 'parent', $epoch );

		$urls = $service->buildActionUrls( $token );
		$this->assertStringContainsString( 'action=accept', $urls['offer_accept_url'] );
		$this->assertStringContainsString( 'action=query', $urls['offer_query_url'] );
		$this->assertStringContainsString( 'action=decline', $urls['offer_decline_url'] );

		$payload = $service->verifyTokenSignature( $token );
		$this->assertIsArray( $payload );
		$this->assertSame( 412, $payload['tm_id'] );
		$this->assertSame( 104, $payload['signup_id'] );
		$this->assertSame( 'parent', $payload['actor_role'] );

		// Valid before cutoff and matching notified_at
		$validState = $service->evaluateTokenState( $payload, '2026-06-01 10:00:00', strtotime( '2026-06-12 12:00:00' ) );
		$this->assertTrue( $validState['is_valid'] );
		$this->assertFalse( $validState['is_superseded'] );
		$this->assertFalse( $validState['is_expired'] );

		// Reassignment / re-notification changes notified_at -> immediately superseded
		$superseded = $service->evaluateTokenState( $payload, '2026-06-02 09:00:00', strtotime( '2026-06-12 12:00:00' ) );
		$this->assertFalse( $superseded['is_valid'] );
		$this->assertTrue( $superseded['is_superseded'] );

		// Past hard cutoff -> expired
		$expired = $service->evaluateTokenState( $payload, '2026-06-01 10:00:00', strtotime( '2026-06-16 00:01:00' ) );
		$this->assertFalse( $expired['is_valid'] );
		$this->assertTrue( $expired['is_expired'] );
	}

	public function test_get_offer_token_is_strictly_read_only_and_redacts_pii(): void {
		Functions\when( 'wp_salt' )->justReturn( 'test-auth-salt-123456' );
		Functions\when( 'get_option' )->alias(
			static function ( string $k, $default = false ) {
				if ( $k === DeadlinePolicyService::OPTION_NAME ) {
					return array(
						'place_offer' => array(
							'communicated_date' => '2099-06-10',
							'hard_cutoff_date'  => '2099-06-15',
							'grace_days'        => 0,
						),
					);
				}
				return $default;
			}
		);

		$wpdb           = Mockery::mock( 'wpdb' );
		$wpdb->prefix   = 'wp_';
		$wpdb->posts    = 'wp_posts';
		$wpdb->postmeta = 'wp_postmeta';

		$wpdb->shouldReceive( 'prepare' )->atLeast()->once()->andReturn( 'SELECT ...' );
		$wpdb->shouldReceive( 'get_row' )->atLeast()->once()->andReturn(
			array(
				'id'                      => 412,
				'team_post_id'            => 55,
				'scout_id'                => 1001,
				'expedition_signup_id'    => 104,
				'notified_at'             => '2026-06-01 10:00:00',
				'offer_status'            => 'pending',
				'availability_override'   => 'matched',
				'first_name'              => 'Amy',
				'last_name'               => 'Brown',
				'dofe_level'              => 'silver',
				'transport_mode'          => 'foot',
				'team_code'               => 'S-FOOT-01',
				'resolved_explorer_email' => 'amy@example.com',
				'resolved_parent_email'   => 'parent@example.com',
			)
		);
		// Ensure zero write calls on GET (no query, insert, or update).
		$wpdb->shouldReceive( 'get_results' )->andReturn( array() );
		$wpdb->shouldNotReceive( 'query' );
		$wpdb->shouldNotReceive( 'insert' );
		$wpdb->shouldNotReceive( 'update' );

		$tokenSvc = new OfferActionTokenService();
		$token    = $tokenSvc->generateToken( 412, 104, 'parent', strtotime( '2026-06-01 10:00:00' ) );

		$controller = new Public_Offer_Token_Controller( $wpdb, $tokenSvc );
		$request    = new \WP_REST_Request( 'GET', '/ems/v1/public/offer-token' );
		$request->set_param( 't', $token );

		$response = $controller->get_offer_context( $request );
		$this->assertInstanceOf( \WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertSame( 'Amy Brown', $data['explorer_name'] );
		$this->assertSame( 'Amy Brown', $data['explorer_display_name'] );
		$this->assertTrue( $data['can_respond'] );
		$this->assertSame( 'S-FOOT-01', $data['team_code'] );
		$this->assertSame( 'parent', $data['actor_role'] );
		$this->assertArrayHasKey( 'offer_acceptance_declaration', $data );
		$this->assertArrayHasKey( 'offer_decline_disclaimer', $data );
		$this->assertArrayHasKey( 'offer_change_response_notice', $data );
		// Strict PII redaction: no emails, no teammates, no ASN/medical fields.
		$this->assertArrayNotHasKey( 'resolved_explorer_email', $data );
		$this->assertArrayNotHasKey( 'resolved_parent_email', $data );
		$this->assertArrayNotHasKey( 'teammates', $data );
		$this->assertArrayNotHasKey( 'additional_support_needs', $data );
	}

	public function test_post_respond_requires_declaration_on_accept_and_persists_when_checked(): void {
		Functions\when( 'wp_salt' )->justReturn( 'test-auth-salt-123456' );
		Functions\when( 'sanitize_textarea_field' )->returnArg();
		Functions\when( 'current_time' )->justReturn( '2026-06-02 14:00:00' );
		Functions\when( 'is_email' )->alias( static fn( $e ) => is_string( $e ) && str_contains( $e, '@' ) );
		Functions\when( 'get_bloginfo' )->justReturn( 'SE Explorer Expeditions' );
		Functions\when( 'get_option' )->alias(
			static function ( string $k, $default = false ) {
				if ( $k === DeadlinePolicyService::OPTION_NAME ) {
					return array(
						'place_offer' => array(
							'communicated_date' => '2099-06-10',
							'hard_cutoff_date'  => '2099-06-15',
							'grace_days'        => 0,
						),
					);
				}
				return $default;
			}
		);

		$wpdb           = Mockery::mock( 'wpdb' );
		$wpdb->prefix   = 'wp_';
		$wpdb->posts    = 'wp_posts';
		$wpdb->postmeta = 'wp_postmeta';

		$wpdb->shouldReceive( 'prepare' )->andReturn( 'SQL' );
		$wpdb->shouldReceive( 'get_row' )->atLeast()->twice()->andReturn(
			array(
				'id'                      => 412,
				'team_post_id'            => 55,
				'scout_id'                => 1001,
				'expedition_signup_id'    => 104,
				'notified_at'             => '2026-06-01 10:00:00',
				'offer_status'            => 'pending',
				'availability_override'   => 'matched',
				'first_name'              => 'Amy',
				'last_name'               => 'Brown',
				'dofe_level'              => 'silver',
				'transport_mode'          => 'foot',
				'team_code'               => 'S-FOOT-01',
				'resolved_explorer_email' => 'amy@example.com',
				'resolved_parent_email'   => 'parent@example.com',
			)
		);
		$wpdb->shouldReceive( 'query' )->once()->andReturn( 1 );

		$mailed = array();
		Functions\when( 'wp_mail' )->alias(
			static function ( $to, $subject ) use ( &$mailed ) {
				$mailed[] = $to;
				return true;
			}
		);

		$tokenSvc   = new OfferActionTokenService();
		$wpdb->shouldReceive( 'get_results' )->andReturn( array() );
		$token      = $tokenSvc->generateToken( 412, 104, 'parent', strtotime( '2026-06-01 10:00:00' ) );
		$controller = new Public_Offer_Token_Controller( $wpdb, $tokenSvc );

		// 1. Missing declaration -> 400 ems_declaration_required
		$reqMissingDecl = Mockery::mock( \WP_REST_Request::class );
		$reqMissingDecl->shouldReceive( 'get_json_params' )->andReturn(
			array(
				't'                    => $token,
				'action'               => 'accept',
				'declaration_accepted' => false,
			)
		);
		$err = $controller->respond_with_token( $reqMissingDecl );
		$this->assertInstanceOf( \WP_Error::class, $err );
		$this->assertSame( 'ems_declaration_required', $err->get_error_code() );

		// 2. Declaration checked -> 200 accepted + receipt sent
		$reqOk = Mockery::mock( \WP_REST_Request::class );
		$reqOk->shouldReceive( 'get_json_params' )->andReturn(
			array(
				't'                    => $token,
				'action'               => 'accept',
				'declaration_accepted' => true,
			)
		);
		$res = $controller->respond_with_token( $reqOk );
		$this->assertInstanceOf( \WP_REST_Response::class, $res );
		$this->assertSame( 200, $res->get_status() );
		$data = $res->get_data();
		$this->assertSame( 'accepted', $data['offer_status'] );
		$this->assertSame( 'email_link', $data['responded_via'] );
		$this->assertSame( 'parent', $data['responded_actor_role'] );
		$this->assertSame( array( 'amy@example.com' ), $mailed );
	}

	public function test_offer_confirmation_receipt_renders_qualifier_cost_and_blanks_unaligned(): void {
		Functions\when( 'wp_salt' )->justReturn( 'test-auth-salt-123456' );
		Functions\when( 'sanitize_textarea_field' )->returnArg();
		Functions\when( 'current_time' )->justReturn( '2026-06-02 14:00:00' );
		Functions\when( 'is_email' )->alias( static fn( $e ) => is_string( $e ) && str_contains( $e, '@' ) );
		Functions\when( 'get_bloginfo' )->justReturn( 'SE Explorer Expeditions' );
		Functions\when( 'get_option' )->alias(
			static function ( string $key, mixed $default = false ) {
				if ( $key === DeadlinePolicyService::OPTION_NAME ) {
					return array(
						'place_offer' => array(
							'communicated_date' => '2099-06-10',
							'hard_cutoff_date'  => '2099-06-15',
							'grace_days'        => 0,
						),
					);
				}
				if ( $key === 'ems_offer_response_receipt_body' ) {
					return '<p>Confirmed {{team_code}} | Cost:[{{expedition_cost}}]</p>';
				}
				return $default;
			}
		);
		Functions\when( 'get_post_meta' )->alias(
			static function ( int $post_id, string $key, bool $single = false ) {
				$meta = array(
					501 => array( 'ems_type' => 'practice', '_ems_cost_display' => '£85' ),
					502 => array( 'ems_type' => 'qualifying', '_ems_cost_display' => '£120–150' ),
				);
				return $meta[ $post_id ][ $key ] ?? '';
			}
		);

		$captured_bodies = array();
		Functions\when( 'wp_mail' )->alias(
			static function ( $to, $subject, $body ) use ( &$captured_bodies ) {
				$captured_bodies[] = $body;
				return true;
			}
		);

		$wpdb = Mockery::mock( 'wpdb' );
		$wpdb->prefix   = 'wp_';
		$wpdb->posts    = 'wp_posts';
		$wpdb->postmeta = 'wp_postmeta';
		$wpdb->shouldReceive( 'prepare' )->andReturnArg( 0 );
		$wpdb->shouldReceive( 'insert' )->andReturn( 1 );
		$wpdb->shouldReceive( 'query' )->andReturn( 1 );

		$base_row = array(
			'id'                      => 412,
			'team_post_id'            => 55,
			'scout_id'                => 9001,
			'expedition_signup_id'    => 104,
			'notified_at'             => '2026-06-01 10:00:00',
			'offer_status'            => 'pending',
			'availability_override'   => 'matched',
			'first_name'              => 'Amy',
			'last_name'               => 'Brown',
			'dofe_level'              => 'silver',
			'transport_mode'          => 'foot',
			'team_code'               => 'S-FOOT-01',
			'resolved_explorer_email' => 'amy@example.com',
			'resolved_parent_email'   => 'parent@example.com',
		);

		// First respond: aligned to Practice + Qualifier -> £120–150
		$wpdb->shouldReceive( 'get_row' )->once()->andReturn( $base_row );
		$wpdb->shouldReceive( 'get_results' )->once()->andReturn(
			array(
				array( 'team_post_id' => 54, 'cohort_id' => 1, 'expedition_id' => 501, 'team_code' => 'S-P1', 'exp_type' => 'practice' ),
				array( 'team_post_id' => 55, 'cohort_id' => 1, 'expedition_id' => 502, 'team_code' => 'S-Q1', 'exp_type' => 'qualifying' ),
			)
		);

		$tokenSvc   = new OfferActionTokenService();
		$token      = $tokenSvc->generateToken( 412, 104, 'parent', strtotime( '2026-06-01 10:00:00' ) );
		$controller = new Public_Offer_Token_Controller( $wpdb, $tokenSvc );

		$req = Mockery::mock( \WP_REST_Request::class );
		$req->shouldReceive( 'get_json_params' )->andReturn(
			array( 't' => $token, 'action' => 'accept', 'declaration_accepted' => true )
		);
		$res = $controller->respond_with_token( $req );
		$this->assertInstanceOf( \WP_REST_Response::class, $res );
		$this->assertSame( 200, $res->get_status() );
		$this->assertSame( '<p>Confirmed S-P1 / S-Q1 | Cost:[£120–150]</p>', $captured_bodies[0] ?? '' );

		// Second respond: Practice-only (no Qualifier) -> blank ""
		$wpdb2 = Mockery::mock( 'wpdb' );
		$wpdb2->prefix   = 'wp_';
		$wpdb2->posts    = 'wp_posts';
		$wpdb2->postmeta = 'wp_postmeta';
		$wpdb2->shouldReceive( 'prepare' )->andReturnArg( 0 );
		$wpdb2->shouldReceive( 'insert' )->andReturn( 1 );
		$wpdb2->shouldReceive( 'query' )->andReturn( 1 );
		$wpdb2->shouldReceive( 'get_row' )->twice()->andReturn( $base_row, null );
		$wpdb2->shouldReceive( 'get_results' )->once()->andReturn(
			array(
				array( 'team_post_id' => 54, 'cohort_id' => 1, 'expedition_id' => 501, 'team_code' => 'S-P1', 'exp_type' => 'practice' ),
			)
		);

		$controller2 = new Public_Offer_Token_Controller( $wpdb2, $tokenSvc );
		$res2        = $controller2->respond_with_token( $req );
		$this->assertInstanceOf( \WP_REST_Response::class, $res2 );
		$this->assertSame( 200, $res2->get_status() );
		$this->assertSame( '<p>Confirmed S-P1 | Cost:[]</p>', $captured_bodies[1] ?? '' );
	}
}
