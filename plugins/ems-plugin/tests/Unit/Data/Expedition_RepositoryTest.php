<?php
namespace EMS\Tests\Unit\Data;

use EMS\Data\Expedition_Repository;
use EMS\Tests\EMSTestCase;
use Brain\Monkey\Functions;

class Expedition_RepositoryTest extends EMSTestCase {
    public function test_create_expedition_with_valid_fields(): void {
        Functions\when( 'get_posts' )->alias(
            static function ( $args ) {
                return [];
            }
        );
        Functions\when( 'wp_insert_post' )->alias(
            static function ( $post ) {
                return 10;
            }
        );
        Functions\when( 'update_post_meta' )->justReturn( true );
        Functions\when( 'is_wp_error' )->justReturn( false );

        $repo = new Expedition_Repository();
        $id = $repo->create( [
            'post_title'     => 'Pentland Hills',
            'ems_event_code' => 'SP1',
            'ems_level'      => 'silver',
            'ems_type'       => 'qualifying',
            'ems_start_date' => '2026-08-01',
            'ems_end_date'   => '2026-08-03',
        ] );

        $this->assertEquals( 10, $id );
    }

    public function test_create_requires_expedition_code(): void {
        Functions\when( 'wp_insert_post' )->justReturn( 11 );
        Functions\when( 'update_post_meta' )->justReturn( true );

        $repo = new Expedition_Repository();

        $this->expectException( \InvalidArgumentException::class );
        $this->expectExceptionMessageMatches( '/ems_event_code/i' );

        $repo->create( [
            'post_title' => 'No Code',
            'ems_level'  => 'bronze',
        ] );
    }

    public function test_create_rejects_duplicate_code(): void {
        Functions\when( 'get_posts' )->alias(
            static function ( $args ) {
                if ( isset( $args['meta_query'] ) ) {
                    return [ (object) [ 'ID' => 10 ] ];
                }
                return [];
            }
        );

        $repo = new Expedition_Repository();

        $this->expectException( \InvalidArgumentException::class );
        $this->expectExceptionMessageMatches( '/duplicate.*code/i' );

        $repo->create( [
            'post_title'     => 'Duplicate',
            'ems_event_code' => 'SP1',
            'season_id'      => 5,
        ] );
    }

    public function test_get_by_id_returns_expedition(): void {
        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                $post = new \stdClass();
                $post->ID          = $id;
                $post->post_title  = 'Pentland Hills';
                $post->post_status = 'publish';
                $post->post_type   = 'expedition';
                return $post;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            static function ( $id, $key, $single ) {
                $meta = [
                    'ems_event_code'        => 'SP1',
                    'ems_level'             => 'silver',
                    'ems_first_aid_level'   => 'first_response',
                ];
                return $single && isset( $meta[$key] ) ? $meta[$key] : '';
            }
        );

        $repo = new Expedition_Repository();
        $expedition = $repo->get_by_id( 10 );

        $this->assertNotNull( $expedition );
        $this->assertEquals( 10, $expedition['ID'] );
        $this->assertEquals( 'SP1', $expedition['ems_event_code'] );
        $this->assertEquals( 'first_response', $expedition['ems_first_aid_level'] );
    }

    public function test_get_by_id_returns_null_for_missing(): void {
        Functions\when( 'get_post' )->justReturn( null );

        $repo = new Expedition_Repository();
        $result = $repo->get_by_id( 999 );

        $this->assertNull( $result );
    }

    public function test_get_by_id_returns_null_for_wrong_post_type(): void {
        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                $post = new \stdClass();
                $post->ID          = $id;
                $post->post_type   = 'post';
                return $post;
            }
        );

        $repo = new Expedition_Repository();
        $result = $repo->get_by_id( 999 );

        $this->assertNull( $result );
    }

    public function test_list_returns_all_expeditions(): void {
        Functions\when( 'get_posts' )->alias(
            static function ( $args ) {
                return [
                    (object) [ 'ID' => 10, 'post_title' => 'SP1', 'post_status' => 'publish', 'post_type' => 'expedition' ],
                    (object) [ 'ID' => 11, 'post_title' => 'SP2', 'post_status' => 'publish', 'post_type' => 'expedition' ],
                ];
            }
        );
        Functions\when( 'get_post_meta' )->justReturn( '' );

        $repo = new Expedition_Repository();
        $expeditions = $repo->list_all();

        $this->assertCount( 2, $expeditions );
    }

    public function test_persists_route_days_and_derives_start_end_locations(): void {
        $meta_store = [];
        Functions\when( 'wp_insert_post' )->justReturn( 42 );
        Functions\when( 'is_wp_error' )->justReturn( false );
        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                return (object) [
                    'ID'          => (int) $id,
                    'post_type'   => 'expedition',
                    'post_title'  => 'Multi-Day Route Test',
                    'post_status' => 'publish',
                    'post_parent' => 0,
                ];
            }
        );
        Functions\when( 'wp_json_encode' )->alias( static fn( $v ) => json_encode( $v ) );
        Functions\when( 'sanitize_text_field' )->alias( static fn( $v ) => trim( (string) $v ) );
        Functions\when( 'sanitize_textarea_field' )->alias( static fn( $v ) => trim( (string) $v ) );
        Functions\when( 'update_post_meta' )->alias(
            static function ( $post_id, $key, $value ) use ( &$meta_store ) {
                $meta_store[ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key, $single = true ) use ( &$meta_store ) {
                return $meta_store[ $key ] ?? '';
            }
        );

        $repo = new Expedition_Repository();
        $id   = $repo->create(
            array(
                'post_title'     => 'Multi-Day Route Test',
                'ems_event_code' => 'H-MDR1',
                'ems_start_date' => '2027-06-04',
                'ems_end_date'   => '2027-06-05',
            )
        );

        $days = array(
            array(
                'day_number'  => 1,
                'date'        => '2027-06-04',
                'start'       => array( 'id' => 'd1-s', 'label' => 'Car Park', 'lat' => 55.9533, 'lng' => -3.1883, 'notes' => 'Meet 9am' ),
                'checkpoints' => array(
                    array( 'id' => 'd1-c1', 'label' => 'CP1 Bridge', 'lat' => 55.96, 'lng' => -3.19, 'notes' => '' ),
                ),
                'end'         => array( 'id' => 'd1-e', 'label' => 'Camp 1', 'lat' => 55.97, 'lng' => -3.20, 'notes' => '' ),
            ),
            array(
                'day_number'  => 2,
                'date'        => '2027-06-05',
                'start'       => array( 'id' => 'd2-s', 'label' => 'Camp 1', 'lat' => 55.97, 'lng' => -3.20, 'notes' => '' ),
                'checkpoints' => array(),
                'end'         => array( 'id' => 'd2-e', 'label' => 'Finish Gate', 'lat' => 55.99, 'lng' => -3.22, 'notes' => 'Pickup 4pm' ),
            ),
        );

        $repo->update(
            $id,
            array(
                'ems_route_days'           => $days,
                'ems_joining_instructions' => 'Bring waterproofs and compass.',
            )
        );

        $saved = $repo->get_by_id( $id );
        $this->assertIsArray( $saved );
        $this->assertSame( 'Bring waterproofs and compass.', $saved['ems_joining_instructions'] );
        $this->assertSame( '55.953300, -3.188300', $saved['ems_start_location'] );
        $this->assertSame( '55.990000, -3.220000', $saved['ems_end_location'] );
        $this->assertCount( 2, $saved['ems_route_days'] );
        $this->assertSame( 'Car Park', $saved['ems_route_days'][0]['start']['label'] );
        $this->assertCount( 1, $saved['ems_route_days'][0]['checkpoints'] );
        $this->assertSame( 'Finish Gate', $saved['ems_route_days'][1]['end']['label'] );
    }

    public function test_exclude_from_volunteer_portal_defaults_to_zero_and_persists_with_scopes(): void {
        $meta_store = array();
        Functions\when( 'wp_insert_post' )->justReturn( 88 );
        Functions\when( 'wp_update_post' )->justReturn( 88 );
        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                return (object) [
                    'ID'          => (int) $id,
                    'post_type'   => 'expedition',
                    'post_title'  => 'Pentland Practice',
                    'post_status' => 'publish',
                    'post_parent' => 0,
                ];
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            static function ( $post_id, $key, $value ) use ( &$meta_store ) {
                $meta_store[ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key, $single = true ) use ( &$meta_store ) {
                return $meta_store[ $key ] ?? '';
            }
        );

        $repo = new Expedition_Repository();
        $id   = $repo->create(
            array(
                'post_title'     => 'Pentland Practice',
                'ems_event_code' => 'H-PNT1',
                'ems_start_date' => '2027-05-10',
                'ems_end_date'   => '2027-05-11',
            )
        );

        $initial = $repo->get_by_id( $id );
        $this->assertSame( '0', $initial['_ems_exclude_from_volunteer_portal'] );
        $this->assertSame( '', $initial['ems_volunteer_scopes'] );

        $repo->update(
            $id,
            array(
                '_ems_exclude_from_volunteer_portal' => true,
                'ems_volunteer_scopes'               => 'pentland, silver',
            )
        );

        $updated = $repo->get_by_id( $id );
        $this->assertSame( '1', $updated['_ems_exclude_from_volunteer_portal'] );
        $this->assertSame( 'pentland, silver', $updated['ems_volunteer_scopes'] );
    }

    public function test_saves_and_round_trips_cost_display_on_qualifier_event(): void {
        $meta_store = array();
        Functions\when( 'wp_insert_post' )->justReturn( 91 );
        Functions\when( 'wp_update_post' )->justReturn( 91 );
        Functions\when( 'is_wp_error' )->justReturn( false );
        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                return (object) [
                    'ID'          => (int) $id,
                    'post_type'   => 'expedition',
                    'post_title'  => 'Silver Qualifier 1',
                    'post_status' => 'publish',
                    'post_parent' => 0,
                ];
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            static function ( $post_id, $key, $value ) use ( &$meta_store ) {
                $meta_store[ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'delete_post_meta' )->alias(
            static function ( $post_id, $key ) use ( &$meta_store ) {
                unset( $meta_store[ $key ] );
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key, $single = true ) use ( &$meta_store ) {
                return $meta_store[ $key ] ?? '';
            }
        );

        $repo = new Expedition_Repository();
        $id   = $repo->create(
            array(
                'post_title'        => 'Silver Qualifier 1',
                'ems_event_code'    => 'H-SQ1',
                'ems_type'          => 'qualifying',
                'ems_start_date'    => '2027-07-10',
                'ems_end_date'      => '2027-07-12',
                '_ems_cost_display' => '  £120–150  ',
            )
        );

        $created = $repo->get_by_id( $id );
        $this->assertIsArray( $created );
        $this->assertSame( '£120–150', $created['_ems_cost_display'] );

        // Additive update without _ems_cost_display preserves existing value
        $repo->update( $id, array( 'ems_lic_name' => 'Alex Leader' ) );
        $after_additive = $repo->get_by_id( $id );
        $this->assertSame( '£120–150', $after_additive['_ems_cost_display'] );

        // Updating to free-text note persists cleanly
        $repo->update( $id, array( '_ems_cost_display' => 'TBC (approx £140)' ) );
        $after_update = $repo->get_by_id( $id );
        $this->assertSame( 'TBC (approx £140)', $after_update['_ems_cost_display'] );

        // Clearing to empty removes meta and returns blank string
        $repo->update( $id, array( '_ems_cost_display' => '' ) );
        $after_clear = $repo->get_by_id( $id );
        $this->assertSame( '', $after_clear['_ems_cost_display'] );
    }

    public function test_resolve_qualifier_cost_display_strictly_requires_qualifier_stage(): void {
        Functions\when( 'get_post_meta' )->alias(
            static function ( int $post_id, string $key, bool $single = false ) {
                $store = array(
                    10 => array( 'ems_type' => 'practice', '_ems_cost_display' => '£90' ),
                    11 => array( '_ems_stage' => 'training', '_ems_cost_display' => '£40' ),
                    12 => array( '_ems_stage' => 'qualifier', '_ems_cost_display' => '£120–150' ),
                    13 => array( 'ems_type' => 'qualifying', '_ems_cost_display' => '' ),
                );
                return $store[ $post_id ][ $key ] ?? '';
            }
        );

        $this->assertSame( '£120–150', Expedition_Repository::resolve_qualifier_cost_display( array( 12 ) ) );
        $this->assertSame( '', Expedition_Repository::resolve_qualifier_cost_display( array( 10, 11 ) ) );
        $this->assertSame( '', Expedition_Repository::resolve_qualifier_cost_display( array( 13 ) ) );
        $this->assertSame( '', Expedition_Repository::resolve_qualifier_cost_display( array() ) );
    }
}
