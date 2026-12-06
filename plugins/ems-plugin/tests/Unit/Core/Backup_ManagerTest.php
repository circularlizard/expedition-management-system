<?php
namespace EMS\Tests\Unit\Core;

use EMS\Contracts\BackupContributorInterface;
use EMS\Core\Backup_Manager;
use EMS\Tests\EMSTestCase;
use Brain\Monkey\Functions;
use Mockery;

class Backup_ManagerTest extends EMSTestCase {

	public function test_contributor_registration_and_getters(): void {
		$manager = new Backup_Manager();

		$contributor = Mockery::mock( BackupContributorInterface::class );
		$contributor->shouldReceive( 'getBackupTables' )->andReturn( array( 'ems_custom_table' ) );
		$contributor->shouldReceive( 'getBackupPostTypes' )->andReturn( array( 'custom_cpt' ) );
		$contributor->shouldReceive( 'getBackupOptionNames' )->andReturn( array( 'custom_option' ) );

		$manager->register_contributor( $contributor );

		$this->assertCount( 1, $manager->get_contributors() );
		$this->assertContains( 'ems_custom_table', $manager->get_all_tables() );
		$this->assertContains( 'ems_osm_explorers', $manager->get_all_tables() );
		$this->assertContains( 'custom_cpt', $manager->get_all_cpts() );
		$this->assertContains( 'expedition', $manager->get_all_cpts() );
		$this->assertContains( 'custom_option', $manager->get_contributor_option_names() );
	}

	public function test_export_backup_structure(): void {
		global $wpdb;

		$wpdb = Mockery::mock( 'stdClass' );
		$wpdb->prefix = 'wp_';
		$wpdb->options = 'wp_options';

		$wpdb->shouldReceive( 'esc_like' )->with( 'ems_' )->andReturn( 'ems_' );
		$wpdb->shouldReceive( 'prepare' )->andReturn( 'SELECT ...' );
		$wpdb->shouldReceive( 'get_results' )->andReturn( array() );

		Functions\when( 'get_posts' )->justReturn( array() );

		$manager = new Backup_Manager();

		$contributor = Mockery::mock( BackupContributorInterface::class );
		$contributor->shouldReceive( 'getBackupTables' )->andReturn( array() );
		$contributor->shouldReceive( 'getBackupPostTypes' )->andReturn( array() );
		$contributor->shouldReceive( 'getBackupOptionNames' )->andReturn( array( 'contributor_opt' ) );
		$contributor->shouldReceive( 'exportData' )->andReturn( array( 'custom_key' => 'custom_val' ) );

		Functions\when( 'get_option' )->alias( function ( $name ) {
			if ( $name === 'contributor_opt' ) {
				return 'saved_contributor_val';
			}
			return false;
		} );

		$manager->register_contributor( $contributor );

		$export = $manager->export_backup();

		$this->assertSame( '1.0.0', $export['version'] );
		$this->assertArrayHasKey( 'exported_at', $export );
		$this->assertArrayHasKey( 'options', $export );
		$this->assertSame( 'saved_contributor_val', $export['options']['contributor_opt'] );
		$this->assertArrayHasKey( 'tables', $export );
		$this->assertArrayHasKey( 'cpts', $export );
		$this->assertArrayHasKey( 'contributors', $export );
	}

	public function test_generate_parity_manifest(): void {
		global $wpdb;

		$wpdb = Mockery::mock( 'stdClass' );
		$wpdb->prefix = 'wp_';
		$wpdb->options = 'wp_options';

		$wpdb->shouldReceive( 'get_var' )->andReturn( '5' );
		$wpdb->shouldReceive( 'esc_like' )->with( 'ems_' )->andReturn( 'ems_' );
		$wpdb->shouldReceive( 'prepare' )->andReturn( 'SELECT COUNT(*) ...' );

		Functions\when( 'wp_count_posts' )->alias( function () {
			$obj = new \stdClass();
			$obj->publish = 3;
			return $obj;
		} );

		$manager = new Backup_Manager();
		$manifest = $manager->generate_parity_manifest();

		$this->assertArrayHasKey( 'generated_at', $manifest );
		$this->assertArrayHasKey( 'tables', $manifest );
		$this->assertArrayHasKey( 'cpts', $manifest );
		$this->assertSame( 5, $manifest['options_count'] );
		$this->assertNotEmpty( $manifest['checksum'] );
	}

	public function test_import_backup(): void {
		global $wpdb;

		$wpdb = Mockery::mock( 'stdClass' );
		$wpdb->prefix = 'wp_';

		$truncatedTables = array();
		$wpdb->shouldReceive( 'query' )->andReturnUsing( function ( $query ) use ( &$truncatedTables ) {
			if ( str_contains( $query, 'TRUNCATE TABLE' ) ) {
				$truncatedTables[] = trim( $query );
			}
			return true;
		} );

		$insertedRows = array();
		$wpdb->shouldReceive( 'insert' )->andReturnUsing( function ( $table, $row ) use ( &$insertedRows ) {
			$insertedRows[] = array( 'table' => $table, 'row' => $row );
			return 1;
		} );

		$updatedOptions = array();
		Functions\when( 'update_option' )->alias( function ( $key, $val ) use ( &$updatedOptions ) {
			$updatedOptions[ $key ] = $val;
			return true;
		} );

		$manager = new Backup_Manager();

		$contributor = Mockery::mock( BackupContributorInterface::class );
		$contributor->shouldReceive( 'getBackupTables' )->andReturn( array() );
		$contributor->shouldReceive( 'getBackupPostTypes' )->andReturn( array() );
		$contributor->shouldReceive( 'getBackupOptionNames' )->andReturn( array() );
		$contributor->shouldReceive( 'importData' )->once()->with( array( 'imported' => true ) )->andReturn( true );

		$manager->register_contributor( $contributor );

		$payload = array(
			'version'      => '1.0.0',
			'options'      => array(
				'ems_setting_one' => 'alpha',
			),
			'tables'       => array(
				'ems_osm_explorers' => array(
					array( 'id' => 1, 'first_name' => 'John' ),
				),
			),
			'cpts'         => array(),
			'contributors' => array(
				get_class( $contributor ) => array( 'imported' => true ),
			),
		);

		$result = $manager->import_backup( $payload );

		$this->assertTrue( $result );
		$this->assertSame( 'alpha', $updatedOptions['ems_setting_one'] );
		$this->assertCount( 1, $truncatedTables );
		$this->assertCount( 1, $insertedRows );
		$this->assertSame( 'wp_ems_osm_explorers', $insertedRows[0]['table'] );
	}

	public function test_expeditions_module_registers_cohort_tables_as_backup_contributor(): void {
		$manager = new Backup_Manager();
		$module  = new \EMS\Modules\Expeditions\ExpeditionsModule();

		$this->assertInstanceOf( BackupContributorInterface::class, $module );

		$manager->register_contributor( $module );

		$tables = $manager->get_all_tables();
		$this->assertContains( 'ems_cohorts', $tables );
		$this->assertContains( 'ems_cohort_members', $tables );
		$this->assertContains( 'ems_teammate_preferences', $tables );
		$this->assertSame( array(), $module->getBackupPostTypes() );
		$this->assertSame( array(), $module->getBackupOptionNames() );
		$this->assertSame( array(), $module->exportData() );
		$this->assertTrue( $module->importData( array() ) );
	}

	public function test_import_backup_ignores_arbitrary_core_wordpress_options_and_secrets(): void {
		$updated = array();
		$deleted = array();
		Functions\when( 'update_option' )->alias( function ( $key, $val ) use ( &$updated ) {
			$updated[ $key ] = $val;
			return true;
		} );
		Functions\when( 'delete_option' )->alias( function ( $key ) use ( &$deleted ) {
			$deleted[] = $key;
			return true;
		} );

		$manager = new Backup_Manager();
		$result  = $manager->import_backup(
			array(
				'version' => '1.0.0',
				'options' => array(
					'ems_allowed_opt'       => 'ok',
					'users_can_register'    => 1,
					'default_role'          => 'administrator',
					'active_plugins'        => null,
					'ems_osm_client_secret' => 'tampered-secret',
				),
			)
		);

		$this->assertTrue( $result );
		$this->assertSame( array( 'ems_allowed_opt' => 'ok' ), $updated );
		$this->assertSame( array(), $deleted );
	}

	public function test_import_backup_blocks_serialized_php_objects_in_cpt_meta(): void {
		$added_meta = array();
		Functions\when( 'wp_insert_post' )->justReturn( 501 );
		Functions\when( 'is_serialized' )->alias( static fn( $v ) => is_string( $v ) && ( str_starts_with( $v, 'O:' ) || str_starts_with( $v, 'a:' ) ) );
		Functions\when( 'add_post_meta' )->alias( static function ( $post_id, $key, $val ) use ( &$added_meta ) {
			$added_meta[] = array( 'post_id' => $post_id, 'key' => $key, 'val' => $val );
			return 1;
		} );

		$manager = new Backup_Manager();
		$result  = $manager->import_backup(
			array(
				'version' => '1.0.0',
				'cpts'    => array(
					'expedition' => array(
						array(
							'post' => array( 'post_title' => 'Safe Expedition' ),
							'meta' => array(
								'malicious_obj' => array( 'O:8:"stdClass":1:{s:1:"a";s:1:"b";}' ),
								'safe_array'    => array( 'a:1:{s:3:"foo";s:3:"bar";}' ),
								'plain_str'     => array( 'hello' ),
							),
						),
					),
				),
			)
		);

		$this->assertTrue( $result );
		$this->assertCount( 2, $added_meta );
		$this->assertSame( 'safe_array', $added_meta[0]['key'] );
		$this->assertSame( array( 'foo' => 'bar' ), $added_meta[0]['val'] );
		$this->assertSame( 'plain_str', $added_meta[1]['key'] );
		$this->assertSame( 'hello', $added_meta[1]['val'] );
	}

	public function test_default_tables_include_osm_events_and_attendance(): void {
		$manager = new Backup_Manager();
		$tables  = $manager->get_all_tables();

		$this->assertContains( 'ems_osm_events', $tables );
		$this->assertContains( 'ems_osm_event_attendance', $tables );
	}

	public function test_import_backup_remaps_cpt_ids_for_team_parent_and_relational_tables(): void {
		$inserted_posts = array();
		$next_id        = 900;
		Functions\when( 'wp_insert_post' )->alias(
			static function ( array $post_arr ) use ( &$inserted_posts, &$next_id ): int {
				$new_id           = $next_id++;
				$inserted_posts[] = array(
					'new_id'      => $new_id,
					'post_type'   => $post_arr['post_type'] ?? '',
					'post_parent' => $post_arr['post_parent'] ?? 0,
				);
				return $new_id;
			}
		);
		Functions\when( 'is_serialized' )->justReturn( false );
		Functions\when( 'add_post_meta' )->justReturn( 1 );

		$inserted_rows = array();
		global $wpdb;
		$wpdb = new class( $inserted_rows ) {
			public string $prefix = 'wp_';
			/** @var array<int, array<string, mixed>> */
			private array $rows;

			/** @param array<int, array<string, mixed>> $rows */
			public function __construct( array &$rows ) {
				$this->rows = &$rows;
			}

			public function query( string $sql ): bool {
				return true;
			}

			public function insert( string $table, array $row ): int {
				$this->rows[] = array( 'table' => $table, 'row' => $row );
				return 1;
			}
		};

		$manager = new Backup_Manager();
		$result  = $manager->import_backup(
			array(
				'version' => '1.0.0',
				'cpts'    => array(
					'expedition' => array(
						array(
							'post' => array( 'ID' => 10, 'post_title' => 'Silver Practice' ),
							'meta' => array(),
						),
					),
					'team'       => array(
						array(
							'post' => array( 'ID' => 20, 'post_parent' => 10, 'post_title' => 'H-SP1-1' ),
							'meta' => array(),
						),
					),
				),
				'tables'  => array(
					'ems_team_members'           => array(
						array( 'id' => 1, 'team_post_id' => 20, 'scout_id' => 30001 ),
					),
					'ems_volunteer_availability' => array(
						array( 'id' => 2, 'expedition_post_id' => 10, 'volunteer_id' => 5 ),
					),
				),
			)
		);

		$this->assertTrue( $result );
		// Expedition 10 -> 900, Team 20 -> 901 with post_parent remapped 10 -> 900.
		$this->assertSame( 900, $inserted_posts[0]['new_id'] );
		$this->assertSame( 901, $inserted_posts[1]['new_id'] );
		$this->assertSame( 900, $inserted_posts[1]['post_parent'] );
		// Relational table foreign keys remapped to 901 and 900.
		$this->assertSame( 901, $inserted_rows[0]['row']['team_post_id'] );
		$this->assertSame( 900, $inserted_rows[1]['row']['expedition_post_id'] );
	}
}
