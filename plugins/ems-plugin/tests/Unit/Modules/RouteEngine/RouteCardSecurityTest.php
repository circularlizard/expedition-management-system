<?php
declare(strict_types=1);

namespace EMS\Tests\Unit\Modules\RouteEngine;

use Brain\Monkey\Functions;
use EMS\Tests\EMSTestCase;
use EMSRoute\Core\Context\Context_Manager;
use EMSRoute\Core\GPX\GPX_Enrichment_Service;
use EMSRoute\Core\PDF\Route_Card_PDF_Generator;
use EMSRoute\Core\REST\Route_Card_Controller;
use EMSRoute\Core\Storage\Route_Card_Repository;
use Mockery;
use RuntimeException;

class RouteCardSecurityTest extends EMSTestCase {

	public function test_get_card_returns_403_for_non_member_explorer(): void {
		global $wpdb;
		$wpdb         = Mockery::mock( 'wpdb' );
		$wpdb->prefix = 'wp_';
		$wpdb->shouldReceive( 'prepare' )->andReturn( 'SQL' );
		$wpdb->shouldReceive( 'get_var' )->once()->andReturn( '0' );

		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\when( 'get_current_user_id' )->justReturn( 42 );
		Functions\when( 'get_user_meta' )->justReturn( array( 1001 ) );

		$repo = Mockery::mock( Route_Card_Repository::class );
		$repo->shouldNotReceive( 'findByExpeditionTeamDay' );
		$ctx = Mockery::mock( Context_Manager::class );
		$ctx->shouldNotReceive( 'getContext' );

		$controller = new Route_Card_Controller( $repo, Mockery::mock( GPX_Enrichment_Service::class ), $ctx );

		$request = Mockery::mock( \WP_REST_Request::class );
		$request->shouldReceive( 'get_param' )->with( 'expedition_id' )->andReturn( 10 );
		$request->shouldReceive( 'get_param' )->with( 'team_id' )->andReturn( 99 );
		$request->shouldReceive( 'get_param' )->with( 'day' )->andReturn( 1 );

		$res = $controller->get_card( $request );
		$this->assertInstanceOf( \WP_Error::class, $res );
		$this->assertSame( 403, $res->get_error_data()['status'] );
	}

	public function test_save_card_blocks_non_admin_editing_approved_card(): void {
		global $wpdb;
		$wpdb         = Mockery::mock( 'wpdb' );
		$wpdb->prefix = 'wp_';
		$wpdb->shouldReceive( 'prepare' )->andReturn( 'SQL' );
		$wpdb->shouldReceive( 'get_var' )->once()->andReturn( '1' );

		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\when( 'get_current_user_id' )->justReturn( 42 );
		Functions\when( 'get_user_meta' )->justReturn( array( 1001 ) );

		$repo = Mockery::mock( Route_Card_Repository::class );
		$repo->shouldReceive( 'get' )->with( 55 )->once()->andReturn(
			array(
				'id'      => 55,
				'team_id' => 20,
				'status'  => Route_Card_Repository::STATUS_APPROVED,
			)
		);
		$repo->shouldNotReceive( 'save' );

		$controller = new Route_Card_Controller( $repo, Mockery::mock( GPX_Enrichment_Service::class ), Mockery::mock( Context_Manager::class ) );

		$request = Mockery::mock( \WP_REST_Request::class );
		$request->shouldReceive( 'get_param' )->with( 'id' )->andReturn( 55 );
		$request->shouldReceive( 'get_json_params' )->andReturn( array( 'team_id' => 20, 'route_title' => 'Tampered' ) );

		$res = $controller->save_card( $request );
		$this->assertInstanceOf( \WP_Error::class, $res );
		$this->assertSame( 403, $res->get_error_data()['status'] );
	}

	public function test_gpx_enrichment_rejects_local_file_path_string(): void {
		$service = new GPX_Enrichment_Service();

		$this->expectException( RuntimeException::class );
		$service->enrichGpx( __FILE__ );
	}

	public function test_pdf_generator_sanitizes_invalid_setting_out_time(): void {
		Functions\when( 'esc_html' )->alias( static fn( $v ) => htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8' ) );

		$html = Route_Card_PDF_Generator::generate_html(
			array(
				'day_number'  => 1,
				'route_title' => 'Day 1',
				'header_data' => array(
					'settingOutTime' => '<img src="http://169.254.169.254/latest/meta-data/">',
				),
				'legs_data'   => array(),
			)
		);

		$this->assertStringNotContainsString( '169.254.169.254', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringContainsString( '09:00', $html );
	}
}
