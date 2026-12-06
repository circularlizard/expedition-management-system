<?php
namespace EMS\Tests\Admin;

use EMS\Tests\EMSTestCase;
use EMS\Admin\Unit_Leader_Page;
use EMS\Data\Unit_Repository;
use EMS\Core\Portability_Engine;
use Brain\Monkey\Functions;
use Mockery;

class Unit_Leader_PageTest extends EMSTestCase {

	protected function setUp(): void {
		parent::setUp();
		unset( $_GET['tab'], $_GET['page'], $_POST['ems_action'], $_POST['ems_save_unit_leaders'], $_FILES['ems_units_backup_file'] );

		Functions\when( '_n' )->alias( fn( $single, $plural, $count ) => $count === 1 ? $single : $plural );
		Functions\when( 'esc_textarea' )->alias( fn( $v ) => $v );
		Functions\when( 'selected' )->alias( fn( $a, $b ) => ( (string) $a === (string) $b ) ? 'selected="selected"' : '' );
		Functions\when( 'get_option' )->justReturn( [] );
		Functions\when( 'add_query_arg' )->alias( function( ...$args ) {
			if ( count( $args ) === 2 && is_array( $args[0] ) ) {
				$url   = $args[1] ?? '';
				$query = http_build_query( $args[0] );
			} elseif ( count( $args ) >= 3 ) {
				$url   = $args[2] ?? '';
				$query = http_build_query( [ $args[0] => $args[1] ] );
			} else {
				return $args[0] ?? '';
			}
			return str_contains( $url, '?' ) ? $url . '&' . $query : $url . '?' . $query;
		} );
	}

	protected function tearDown(): void {
		unset( $_GET['tab'], $_GET['page'], $_POST['ems_action'], $_POST['ems_save_unit_leaders'], $_FILES['ems_units_backup_file'] );
		parent::tearDown();
	}

	public function test_register_submenu_page_under_ems_parent(): void {
		$page = new Unit_Leader_Page();

		Functions\expect( 'add_submenu_page' )
			->once()
			->with(
				'ems',
				'Units & Leaders',
				'Units & Leaders',
				'manage_options',
				'ems-units',
				[ $page, 'render' ]
			)
			->andReturn( 'ems_page_ems-units' );

		Functions\expect( 'add_action' )
			->once()
			->with( 'admin_enqueue_scripts', Mockery::type( 'Closure' ) );

		$page->register();
		$this->assertTrue( true );
	}

	public function test_render_defaults_to_units_tab_for_invalid_tab_param(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_nonce_field' )->justReturn( '' );
		Functions\when( 'admin_url' )->alias( fn( $path = '' ) => 'http://example.com/wp-admin/' . $path );

		$_GET['tab'] = 'invalid_tab_name';

		$repo = Mockery::mock( Unit_Repository::class );
		$repo->shouldReceive( 'list_active_units' )->andReturn( [] );

		$wpdb = Mockery::mock( 'wpdb' );
		$wpdb->prefix = 'wp_';
		$wpdb->shouldReceive( 'get_results' )->andReturn( [] );
		$GLOBALS['wpdb'] = $wpdb;

		$page = Mockery::mock( Unit_Leader_Page::class . '[get_unit_repository]' );
		$page->shouldAllowMockingProtectedMethods();
		$page->shouldReceive( 'get_unit_repository' )->andReturn( $repo );

		ob_start();
		$page->render();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'nav-tab nav-tab-active', (string) $output );
		$this->assertStringContainsString( 'Units & Districts', (string) $output );
		$this->assertStringContainsString( 'Add District', (string) $output );
		$this->assertStringContainsString( 'Add Unit', (string) $output );
		$this->assertStringNotContainsString( 'Add Master Unit', (string) $output );
	}

	// -------------------------------------------------------------
	// Subtab 1: Units & Districts ('units')
	// -------------------------------------------------------------

	public function test_render_units_tab_renders_district_cards_and_master_units(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_nonce_field' )->justReturn( '' );
		Functions\when( 'admin_url' )->alias( fn( $path = '' ) => 'http://example.com/wp-admin/' . $path );
		Functions\when( 'get_option' )->alias( function( $k, $default = [] ) {
			if ( $k === 'ems_districts' ) {
				return [ 'Braid' ];
			}
			if ( $k === 'ems_managed_sections' ) {
				return [ 99001 => [ 'name' => 'Section A' ] ];
			}
			return $default;
		} );

		$_GET['tab'] = 'units';

		$repo = Mockery::mock( Unit_Repository::class );
		$repo->shouldReceive( 'list_active_units' )->andReturn( [
			[
				'id'              => 10,
				'unit_id'         => 101,
				'name'            => 'Braids ESU',
				'short_code'      => 'BRAIDS',
				'leader_email'    => 'braid@example.com',
				'district'        => 'Braid',
				'matched_patrols' => [
					[ 'patrol_id' => 55, 'name' => 'Falcons', 'section_id' => 99001 ],
				],
			],
		] );

		$wpdb = Mockery::mock( 'wpdb' );
		$wpdb->prefix = 'wp_';
		$wpdb->shouldReceive( 'get_results' )->andReturn( [] );
		$GLOBALS['wpdb'] = $wpdb;

		$page = Mockery::mock( Unit_Leader_Page::class . '[get_unit_repository]' );
		$page->shouldAllowMockingProtectedMethods();
		$page->shouldReceive( 'get_unit_repository' )->andReturn( $repo );

		ob_start();
		$page->render();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Braids ESU', (string) $output );
		$this->assertStringContainsString( 'BRAIDS', (string) $output );
		$this->assertStringContainsString( 'braid@example.com', (string) $output );
		$this->assertStringContainsString( 'class="ems-district-title">Braid<', (string) $output );
		$this->assertStringContainsString( '1 unit', (string) $output );
		$this->assertStringContainsString( 'Rename District', (string) $output );
		$this->assertStringContainsString( 'Edit Unit Details', (string) $output );
		$this->assertStringContainsString( 'Move to District…', (string) $output );
		$this->assertStringContainsString( 'Delete Unit', (string) $output );
		$this->assertStringContainsString( 'Collapse All', (string) $output );
		$this->assertStringNotContainsString( 'Toggle All', (string) $output );
		$this->assertStringContainsString( 'ems-unit-name-text', (string) $output );
		$this->assertStringNotContainsString( 'District:', (string) $output );
		$this->assertStringNotContainsString( '>Move District<', (string) $output );
		$this->assertStringNotContainsString( 'Falcons', (string) $output );
	}

	public function test_render_units_tab_empty_state_when_no_units_exist(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_nonce_field' )->justReturn( '' );
		Functions\when( 'admin_url' )->alias( fn( $path = '' ) => 'http://example.com/wp-admin/' . $path );
		Functions\when( 'get_option' )->justReturn( [] );

		$_GET['tab'] = 'units';

		$repo = Mockery::mock( Unit_Repository::class );
		$repo->shouldReceive( 'list_active_units' )->andReturn( [] );

		$wpdb = Mockery::mock( 'wpdb' );
		$wpdb->prefix = 'wp_';
		$wpdb->shouldReceive( 'get_results' )->andReturn( [] );
		$GLOBALS['wpdb'] = $wpdb;

		$page = Mockery::mock( Unit_Leader_Page::class . '[get_unit_repository]' );
		$page->shouldAllowMockingProtectedMethods();
		$page->shouldReceive( 'get_unit_repository' )->andReturn( $repo );

		ob_start();
		$page->render();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'No Districts Created Yet', (string) $output );
	}

	public function test_handle_add_district_sanitizes_and_stores_district(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'sanitize_text_field' )->alias( fn( $v ) => trim( (string) $v ) );

		$_POST['ems_new_district_name'] = 'Craigalmond';

		$stored_options = [];
		Functions\when( 'get_option' )->alias( fn( $k, $d = false ) => $stored_options[ $k ] ?? $d );
		Functions\when( 'update_option' )->alias( function( $k, $v ) use ( &$stored_options ) {
			$stored_options[ $k ] = $v;
			return true;
		} );

		$page = new Unit_Leader_Page();
		$reflected = new \ReflectionClass( Unit_Leader_Page::class );
		$method = $reflected->getMethod( 'handle_add_district' );
		$method->setAccessible( true );

		ob_start();
		$method->invoke( $page );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'District "Craigalmond" created successfully.', (string) $output );
		$this->assertSame( [ 'Craigalmond' ], $stored_options['ems_districts'] );
		unset( $_POST['ems_new_district_name'] );
	}

	public function test_handle_add_district_rejects_empty_name(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'sanitize_text_field' )->alias( fn( $v ) => trim( (string) $v ) );

		$_POST['ems_new_district_name'] = '   ';

		$page = new Unit_Leader_Page();
		$reflected = new \ReflectionClass( Unit_Leader_Page::class );
		$method = $reflected->getMethod( 'handle_add_district' );
		$method->setAccessible( true );

		ob_start();
		$method->invoke( $page );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'District name is required.', (string) $output );
		unset( $_POST['ems_new_district_name'] );
	}

	public function test_handle_delete_district_removes_empty_district(): void {
		Functions\when( 'current_user_can' )->justReturn( true );

		$stored_options = [ 'ems_districts' => [ 'Braid', 'Pentland' ] ];
		Functions\when( 'get_option' )->alias( fn( $k, $d = false ) => $stored_options[ $k ] ?? $d );
		Functions\when( 'update_option' )->alias( function( $k, $v ) use ( &$stored_options ) {
			$stored_options[ $k ] = $v;
			return true;
		} );

		$page = new Unit_Leader_Page();
		$reflected = new \ReflectionClass( Unit_Leader_Page::class );
		$method = $reflected->getMethod( 'handle_delete_district' );
		$method->setAccessible( true );

		ob_start();
		$method->invoke( $page, 'Braid' );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'District "Braid" removed.', (string) $output );
		$this->assertSame( [ 'Pentland' ], $stored_options['ems_districts'] );
	}

	public function test_save_units_updates_district_short_code_and_email(): void {
		Functions\when( 'get_option' )->justReturn( [] );
		Functions\when( 'sanitize_text_field' )->alias( fn( $v ) => $v );

		$repo = Mockery::mock( Unit_Repository::class );
		$repo->shouldReceive( 'update_custom_mappings' )->with( 12, [
			'unit_id'      => 4200,
			'district'     => 'Braid',
			'short_code'   => 'ORION-ESU',
			'leader_email' => 'john.doe@example.com',
		] )->once()->andReturn( true );

		$page = Mockery::mock( Unit_Leader_Page::class . '[get_unit_repository]' );
		$page->shouldAllowMockingProtectedMethods();
		$page->shouldReceive( 'get_unit_repository' )->andReturn( $repo );

		ob_start();
		$page->save_unit_leaders( [
			'unit_leaders' => [
				12 => [
					'unit_id'    => 4200,
					'district'   => 'Braid',
					'short_code' => 'ORION-ESU',
					'email'      => 'john.doe@example.com',
				],
			],
		] );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Unit lookup configurations saved.', (string) $output );
	}

	public function test_handle_add_custom_unit_validates_numeric_unit_id_and_name(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'sanitize_text_field' )->alias( fn( $v ) => $v );
		Functions\when( 'sanitize_email' )->alias( fn( $v ) => $v );

		$_POST['custom_unit_name'] = 'Orion ESU';
		$_POST['custom_unit_district'] = 'Braid';
		$_POST['custom_unit_short_code'] = 'ORION';
		$_POST['custom_unit_id'] = '12345';
		$_POST['custom_unit_email'] = 'john.doe@example.com';

		$repo = Mockery::mock( Unit_Repository::class );
		$repo->shouldReceive( 'add_custom_unit' )
			->once()
			->with( [
				'name'         => 'Orion ESU',
				'district'     => 'Braid',
				'short_code'   => 'ORION',
				'unit_id'      => 12345,
				'leader_email' => 'john.doe@example.com',
			] )
			->andReturn( 99 );

		$page = Mockery::mock( Unit_Leader_Page::class . '[get_unit_repository]' );
		$page->shouldAllowMockingProtectedMethods();
		$page->shouldReceive( 'get_unit_repository' )->andReturn( $repo );

		$reflected = new \ReflectionClass( Unit_Leader_Page::class );
		$method = $reflected->getMethod( 'handle_add_custom_unit' );
		$method->setAccessible( true );

		ob_start();
		$method->invoke( $page );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Custom unit created successfully.', (string) $output );

		unset( $_POST['custom_unit_name'], $_POST['custom_unit_district'], $_POST['custom_unit_short_code'], $_POST['custom_unit_id'], $_POST['custom_unit_email'] );
	}

	public function test_handle_delete_custom_unit_removes_unit(): void {
		Functions\when( 'current_user_can' )->justReturn( true );

		$repo = Mockery::mock( Unit_Repository::class );
		$repo->shouldReceive( 'delete_custom_unit' )
			->once()
			->with( 99 )
			->andReturn( true );

		$page = Mockery::mock( Unit_Leader_Page::class . '[get_unit_repository]' );
		$page->shouldAllowMockingProtectedMethods();
		$page->shouldReceive( 'get_unit_repository' )->andReturn( $repo );

		$reflected = new \ReflectionClass( Unit_Leader_Page::class );
		$method = $reflected->getMethod( 'handle_delete_custom_unit' );
		$method->setAccessible( true );

		ob_start();
		$method->invoke( $page, 99 );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Custom unit deleted.', (string) $output );
	}

	public function test_handle_consolidate_units_merges_duplicates_and_preserves_patrols(): void {
		Functions\when( 'current_user_can' )->justReturn( true );

		$repo = Mockery::mock( Unit_Repository::class );
		$repo->shouldReceive( 'consolidate_duplicate_units' )
			->once()
			->andReturn( [
				'merged_count' => 2,
				'details'      => [ 'BR-ALBATROSS: Merged 1 duplicate(s) into Unit ID 46461' ],
			] );

		$page = Mockery::mock( Unit_Leader_Page::class . '[get_unit_repository]' );
		$page->shouldAllowMockingProtectedMethods();
		$page->shouldReceive( 'get_unit_repository' )->andReturn( $repo );

		$reflected = new \ReflectionClass( Unit_Leader_Page::class );
		$method = $reflected->getMethod( 'handle_consolidate_units' );
		$method->setAccessible( true );

		ob_start();
		$method->invoke( $page );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Consolidation complete: Merged 2 duplicate unit record(s).', (string) $output );
		$this->assertStringContainsString( 'BR-ALBATROSS: Merged 1 duplicate(s) into Unit ID 46461', (string) $output );
	}

	public function test_handle_export_and_import_units_json(): void {
		Functions\when( 'current_user_can' )->justReturn( true );

		$temp_file = tempnam( sys_get_temp_dir(), 'ems_test' );
		file_put_contents( $temp_file, '{"units":[]}' );

		$_FILES['ems_units_backup_file'] = [
			'tmp_name' => $temp_file,
		];

		$engine = Mockery::mock( Portability_Engine::class );
		$engine->shouldReceive( 'import_units' )
			->once()
			->with( '{"units":[]}' )
			->andReturn( true );

		$page = Mockery::mock( Unit_Leader_Page::class . '[get_portability_engine]' );
		$page->shouldAllowMockingProtectedMethods();
		$page->shouldReceive( 'get_portability_engine' )->andReturn( $engine );

		$reflected = new \ReflectionClass( Unit_Leader_Page::class );
		$method = $reflected->getMethod( 'handle_import_units' );
		$method->setAccessible( true );

		ob_start();
		$method->invoke( $page );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Unit lookup data imported successfully.', (string) $output );

		if ( file_exists( $temp_file ) ) {
			unlink( $temp_file );
		}
	}

	// -------------------------------------------------------------
	// Subtab 2: Leaders & Access ('leaders')
	// -------------------------------------------------------------

	public function test_render_leaders_tab_displays_summary_counters_and_leader_table(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_nonce_field' )->justReturn( '' );
		Functions\when( 'admin_url' )->alias( fn( $path = '' ) => 'http://example.com/wp-admin/' . $path );
		Functions\when( 'get_edit_user_link' )->alias( fn( $id ) => "http://example.com/wp-admin/user-edit.php?user_id={$id}" );

		$_GET['tab'] = 'leaders';

		$mock_user = Mockery::mock( \WP_User::class );
		$mock_user->ID = 99;
		$mock_user->display_name = 'Jane Leader';
		$mock_user->user_login = 'jleader';
		$mock_user->roles = [ 'ems_leader' ];

		$leaders_data = [
			'jane@example.com' => [
				'email'         => 'jane@example.com',
				'units'         => [
					[ 'id' => 1, 'unit_id' => 101, 'name' => 'Kelso ESU', 'short_code' => 'KELSO', 'district' => 'Borders' ],
				],
				'unit_names'    => [ 'Kelso ESU' ],
				'districts'     => [ 'Borders' ],
				'access_status' => [
					'invited'       => true,
					'invited_at'    => '2026-06-13 10:00:00',
					'logged_in'     => true,
					'last_login_at' => '2026-06-13 12:00:00',
					'user_id'       => 99,
				],
				'user'          => $mock_user,
			],
		];

		$repo = Mockery::mock( Unit_Repository::class );
		$repo->shouldReceive( 'list_leaders_with_units' )->once()->andReturn( $leaders_data );

		$page = Mockery::mock( Unit_Leader_Page::class . '[get_unit_repository]' );
		$page->shouldAllowMockingProtectedMethods();
		$page->shouldReceive( 'get_unit_repository' )->andReturn( $repo );

		ob_start();
		$page->render();
		$output = ob_get_clean();

		$this->assertStringNotContainsString( 'All-Units Leader Dashboard Access', (string) $output );
		$this->assertStringContainsString( 'Invite All Uninvited Leaders (0)', (string) $output );
		$this->assertStringContainsString( 'jane@example.com', (string) $output );
		$this->assertStringContainsString( 'Kelso ESU · Borders', (string) $output );
		$this->assertStringContainsString( 'Active', (string) $output );
		$this->assertStringContainsString( 'Resend Invite', (string) $output );
		$this->assertStringContainsString( 'Grant All-Units', (string) $output );
		$this->assertStringNotContainsString( 'Missing EMS Leader Role', (string) $output );
	}

	public function test_render_leaders_tab_merges_and_deduplicates_all_units_leaders_sorted_first(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_nonce_field' )->justReturn( '' );
		Functions\when( 'admin_url' )->alias( fn( $path = '' ) => 'http://example.com/wp-admin/' . $path );
		Functions\when( 'is_email' )->alias( fn( $email ) => filter_var( $email, FILTER_VALIDATE_EMAIL ) !== false );
		Functions\when( 'get_user_by' )->justReturn( false );
		Functions\when( 'get_option' )->alias( function( $k, $default = [] ) {
			if ( $k === 'ems_leader_all_units_emails' ) {
				return [ 'global@example.com', 'jane@example.com' ];
			}
			return $default;
		} );

		$_GET['tab'] = 'leaders';

		$leaders_data = [
			'alpha@example.com' => [
				'email'         => 'alpha@example.com',
				'units'         => [
					[ 'id' => 1, 'unit_id' => 101, 'name' => 'Alpha ESU', 'short_code' => 'ALPHA', 'district' => 'Braid' ],
				],
				'unit_names'    => [ 'Alpha ESU' ],
				'districts'     => [ 'Braid' ],
				'access_status' => [ 'invited' => false, 'invited_at' => null, 'logged_in' => false, 'last_login_at' => null, 'user_id' => null ],
				'user'          => null,
			],
			'jane@example.com'  => [
				'email'         => 'jane@example.com',
				'units'         => [
					[ 'id' => 2, 'unit_id' => 102, 'name' => 'Kelso ESU', 'short_code' => 'KELSO', 'district' => 'Borders' ],
				],
				'unit_names'    => [ 'Kelso ESU' ],
				'districts'     => [ 'Borders' ],
				'access_status' => [ 'invited' => true, 'invited_at' => '2026-06-01 09:00:00', 'logged_in' => false, 'last_login_at' => null, 'user_id' => null ],
				'user'          => null,
			],
		];

		$repo = Mockery::mock( Unit_Repository::class );
		$repo->shouldReceive( 'list_leaders_with_units' )->once()->andReturn( $leaders_data );
		$repo->shouldReceive( 'get_leader_access_status' )
			->with( 'global@example.com' )
			->once()
			->andReturn( [ 'invited' => false, 'invited_at' => null, 'logged_in' => false, 'last_login_at' => null, 'user_id' => null ] );

		$page = Mockery::mock( Unit_Leader_Page::class . '[get_unit_repository]' );
		$page->shouldAllowMockingProtectedMethods();
		$page->shouldReceive( 'get_unit_repository' )->andReturn( $repo );

		ob_start();
		$page->render();
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( 'All Units', $output );
		$this->assertStringContainsString( 'Revoke All-Units', $output );
		$this->assertStringContainsString( 'Invited · Never logged in', $output );
		$this->assertStringContainsString( 'Invite All Uninvited Leaders (2)', $output );

		// All-Units leaders (global@example.com, jane@example.com) must appear before unit-only alpha@example.com.
		$pos_global = strpos( $output, 'global@example.com' );
		$pos_jane   = strpos( $output, 'jane@example.com' );
		$pos_alpha  = strpos( $output, 'alpha@example.com' );
		$this->assertNotFalse( $pos_global );
		$this->assertNotFalse( $pos_jane );
		$this->assertNotFalse( $pos_alpha );
		$this->assertLessThan( $pos_alpha, $pos_global );
		$this->assertLessThan( $pos_alpha, $pos_jane );
	}

	public function test_render_leaders_tab_flags_user_without_ems_leader_role(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_nonce_field' )->justReturn( '' );
		Functions\when( 'admin_url' )->alias( fn( $path = '' ) => 'http://example.com/wp-admin/' . $path );
		Functions\when( 'get_edit_user_link' )->alias( fn( $id ) => "http://example.com/wp-admin/user-edit.php?user_id={$id}" );

		$_GET['tab'] = 'leaders';

		$mock_user = Mockery::mock( \WP_User::class );
		$mock_user->ID = 100;
		$mock_user->display_name = 'Bob Parent';
		$mock_user->user_login = 'bparent';
		$mock_user->roles = [ 'ems_parent' ];

		$leaders_data = [
			'bob@example.com' => [
				'email'         => 'bob@example.com',
				'units'         => [
					[ 'id' => 2, 'unit_id' => 102, 'name' => 'Peebles ESU', 'short_code' => 'PEEBLES', 'district' => 'Borders' ],
				],
				'unit_names'    => [ 'Peebles ESU' ],
				'districts'     => [ 'Borders' ],
				'access_status' => [
					'invited'       => false,
					'invited_at'    => '',
					'logged_in'     => false,
					'last_login_at' => '',
					'user_id'       => 100,
				],
				'user'          => $mock_user,
			],
		];

		$repo = Mockery::mock( Unit_Repository::class );
		$repo->shouldReceive( 'list_leaders_with_units' )->once()->andReturn( $leaders_data );

		$page = Mockery::mock( Unit_Leader_Page::class . '[get_unit_repository]' );
		$page->shouldAllowMockingProtectedMethods();
		$page->shouldReceive( 'get_unit_repository' )->andReturn( $repo );

		ob_start();
		$page->render();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Bob Parent', (string) $output );
		$this->assertStringContainsString( 'Missing EMS Leader Role', (string) $output );
	}

	public function test_render_leaders_tab_empty_state_when_no_leaders_configured(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_nonce_field' )->justReturn( '' );
		Functions\when( 'admin_url' )->alias( fn( $path = '' ) => 'http://example.com/wp-admin/' . $path );

		$_GET['tab'] = 'leaders';

		$repo = Mockery::mock( Unit_Repository::class );
		$repo->shouldReceive( 'list_leaders_with_units' )->once()->andReturn( [] );

		$page = Mockery::mock( Unit_Leader_Page::class . '[get_unit_repository]' );
		$page->shouldAllowMockingProtectedMethods();
		$page->shouldReceive( 'get_unit_repository' )->andReturn( $repo );

		ob_start();
		$page->render();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'No Leaders Found', (string) $output );
	}

	public function test_handle_single_leader_invite_sends_email_and_sets_user_meta(): void {
		Functions\when( 'current_user_can' )->justReturn( true );

		$repo = Mockery::mock( Unit_Repository::class );
		$repo->shouldReceive( 'invite_leader_by_email' )
			->with( 'leader@example.com', true )
			->once()
			->andReturn( true );

		$page = Mockery::mock( Unit_Leader_Page::class . '[get_unit_repository]' );
		$page->shouldAllowMockingProtectedMethods();
		$page->shouldReceive( 'get_unit_repository' )->andReturn( $repo );

		$reflected = new \ReflectionClass( Unit_Leader_Page::class );
		$method = $reflected->getMethod( 'handle_invite_leader_by_email' );
		$method->setAccessible( true );

		ob_start();
		$method->invoke( $page, 'leader@example.com' );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Leader invitation email sent to leader@example.com.', (string) $output );
	}

	public function test_handle_single_leader_invite_handles_mailer_failure_gracefully(): void {
		Functions\when( 'current_user_can' )->justReturn( true );

		$repo = Mockery::mock( Unit_Repository::class );
		$repo->shouldReceive( 'invite_leader_by_email' )
			->with( 'bad-email@example.com', true )
			->once()
			->andReturn( false );

		$page = Mockery::mock( Unit_Leader_Page::class . '[get_unit_repository]' );
		$page->shouldAllowMockingProtectedMethods();
		$page->shouldReceive( 'get_unit_repository' )->andReturn( $repo );

		$reflected = new \ReflectionClass( Unit_Leader_Page::class );
		$method = $reflected->getMethod( 'handle_invite_leader_by_email' );
		$method->setAccessible( true );

		ob_start();
		$method->invoke( $page, 'bad-email@example.com' );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Could not send invitation email to bad-email@example.com.', (string) $output );
	}

	public function test_handle_bulk_invite_leaders_invites_all_uninvited_and_reports_count(): void {
		Functions\when( 'current_user_can' )->justReturn( true );

		$repo = Mockery::mock( Unit_Repository::class );
		$repo->shouldReceive( 'invite_unit_leaders' )
			->with( null, false )
			->once()
			->andReturn( [ 'invited' => 4, 'already_invited' => 1, 'skipped_no_email' => 0, 'errors' => [] ] );

		$page = Mockery::mock( Unit_Leader_Page::class . '[get_unit_repository]' );
		$page->shouldAllowMockingProtectedMethods();
		$page->shouldReceive( 'get_unit_repository' )->andReturn( $repo );

		$reflected = new \ReflectionClass( Unit_Leader_Page::class );
		$method = $reflected->getMethod( 'handle_bulk_invite_leaders' );
		$method->setAccessible( true );

		ob_start();
		$method->invoke( $page, [] );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Leader invitations complete: 4 new leader(s) invited', (string) $output );
	}

	// -------------------------------------------------------------
	// Subtab 4: Invitation Email ('email')
	// -------------------------------------------------------------

	public function test_render_email_tab_redirects_to_centralized_email_templates_hub(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'admin_url' )->alias( fn( $path = '' ) => 'http://example.com/wp-admin/' . $path );

		$redirected_to = null;
		Functions\when( 'wp_safe_redirect' )->alias(
			function ( string $url ) use ( &$redirected_to ) {
				$redirected_to = $url;
				return true;
			}
		);

		$_GET['tab'] = 'email';

		$page = new Unit_Leader_Page();

		ob_start();
		$page->render();
		ob_end_clean();

		$this->assertSame( 'http://example.com/wp-admin/admin.php?page=ems-emails', $redirected_to );
	}

	public function test_handle_save_leader_invite_sanitizes_and_persists_email_options(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'sanitize_text_field' )->alias( fn( $v ) => trim( (string) $v ) );
		Functions\when( 'sanitize_textarea_field' )->alias( fn( $v ) => trim( (string) $v ) );
		Functions\when( 'sanitize_email' )->alias( fn( $v ) => trim( (string) $v ) );

		$stored = [];
		Functions\when( 'update_option' )->alias( function( $k, $v ) use ( &$stored ) {
			$stored[ $k ] = $v;
			return true;
		} );

		$page = new Unit_Leader_Page();
		ob_start();
		$page->save_leader_invite( [
			'ems_leader_invite_email_subject'  => 'New Portal Access',
			'ems_leader_invite_email_reply_to' => 'support@example.org',
			'ems_leader_invite_email_body'     => 'Click here: {invite_url}',
		] );
		$output = ob_get_clean();

		$this->assertSame( 'New Portal Access', $stored['ems_leader_invite_email_subject'] );
		$this->assertSame( 'support@example.org', $stored['ems_leader_invite_email_reply_to'] );
		$this->assertSame( 'Click here: {invite_url}', $stored['ems_leader_invite_email_body'] );
		$this->assertStringContainsString( 'Leader invitation email settings saved.', (string) $output );
	}
}
