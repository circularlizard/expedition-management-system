<?php
namespace EMS\Tests\Unit\Integrations;

use EMS\Integrations\OIDC_Login_Handler;
use EMS\Integrations\OSM_API_Client;
use EMS\Integrations\OSM_Parser;
use EMS\Data\OSM_Explorer_Repository;
use EMS\Tests\EMSTestCase;
use Brain\Monkey\Functions;
use Mockery;

class OIDC_Login_HandlerTest extends EMSTestCase {
    private OSM_API_Client $api_client;
    private OSM_Parser $parser;
    private \WP_User $user;

    protected function setUp(): void {
        parent::setUp();
        $this->api_client = Mockery::mock( OSM_API_Client::class );
        $this->parser     = Mockery::mock( OSM_Parser::class );
        Functions\when( 'get_option' )->alias( fn( $option, $default = false ) => $default );
        Functions\stubs( [ 'get_user_meta', 'update_user_meta' ] );

        $this->user     = Mockery::mock( \WP_User::class );
        $this->user->ID = 42;
        $this->user->shouldReceive( 'set_role' )->byDefault();
        $this->user->shouldReceive( 'add_role' )->byDefault();
    }


    public function test_handle_osm_login_does_not_store_access_token_in_session(): void {
        Functions\stubs( [ 'update_user_meta' ] );

        $this->api_client->shouldReceive( 'set_access_token' )->once()->with( 'secret-token' );
        $this->api_client->shouldReceive( 'get_data_payload' )
            ->once()
            ->withNoArgs()
            ->andReturn( [] );

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );

        if ( ! isset( $_SESSION ) ) {
            $_SESSION = [];
        }
        unset( $_SESSION['ems_osm_access_token'] );

        $integration->handle_osm_login( $this->user, [
            'osm_id'       => 999,
            'access_token' => 'secret-token',
            'patrol'       => 'Cobra',
        ] );

        $this->assertArrayNotHasKey(
            'ems_osm_access_token',
            $_SESSION,
            'Access token must NOT be stored in $_SESSION (ADR 009)'
        );
    }

    public function test_handle_osm_login_stores_osm_id_in_user_meta(): void {
        $stored = [];
        Functions\when( 'update_user_meta' )->alias( static function ( $uid, $key, $val ) use ( &$stored ): bool {
            $stored[ $key ] = $val;
            return true;
        } );

        $this->api_client->shouldReceive( 'set_access_token' )->andReturn();
        $this->api_client->shouldReceive( 'get_data_payload' )->withNoArgs()->andReturn( [] );

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );
        $integration->handle_osm_login( $this->user, [
            'osm_id'       => 999,
            'access_token' => 'secret-token',
        ] );

        $this->assertSame( 999, $stored['ems_osm_id'] );
    }

    public function test_handle_osm_login_accepts_stdclass_for_data(): void {
        $stored = [];
        Functions\when( 'update_user_meta' )->alias( static function ( $uid, $key, $val ) use ( &$stored ): bool {
            $stored[ $key ] = $val;
            return true;
        } );

        $this->api_client->shouldReceive( 'set_access_token' )->andReturn();
        $this->api_client->shouldReceive( 'get_data_payload' )->withNoArgs()->andReturn( [] );

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );
        $data = new \stdClass();
        $data->osm_id = 999;
        $data->access_token = 'secret-token';
        $data->patrol = 'Cobra';

        $integration->handle_osm_login( $this->user, $data );

        $this->assertSame( 999, $stored['ems_osm_id'] );
        $this->assertSame( 'Cobra', $stored['ems_unit'] );
    }


    public function test_handle_osm_login_stores_access_type_from_payload(): void {
        $raw_payload = json_decode(
            file_get_contents( __DIR__ . '/../../mocks/osm-get-data-payload-parent.json' ),
            true
        );
        $raw_payload['data']['globals']['roles'] = false;
        $stored = [];
        Functions\when( 'update_user_meta' )->alias( static function ( $uid, $key, $val ) use ( &$stored ): bool {
            $stored[ $key ] = $val;
            return true;
        } );

        $this->api_client->shouldReceive( 'set_access_token' )->once()->with( 'parent-token' );
        $this->api_client->shouldReceive( 'get_data_payload' )
            ->once()
            ->withNoArgs()
            ->andReturn( $raw_payload );

        $real_parser = new OSM_Parser();
        $integration = new OIDC_Login_Handler( $this->api_client, $real_parser );
        $integration->handle_osm_login( $this->user, [
            'osm_id'       => 20002,
            'access_token' => 'parent-token',
        ] );

        $this->assertSame( 'parent', $stored['ems_access_type'] );
    }

    public function test_handle_osm_login_stores_scout_ids_from_payload(): void {
        $raw_payload = json_decode(
            file_get_contents( __DIR__ . '/../../mocks/osm-get-data-payload-explorer.json' ),
            true
        );
        $stored = [];
        Functions\when( 'update_user_meta' )->alias( static function ( $uid, $key, $val ) use ( &$stored ): bool {
            $stored[ $key ] = $val;
            return true;
        } );

        $this->api_client->shouldReceive( 'set_access_token' )->once()->with( 'explorer-token' );
        $this->api_client->shouldReceive( 'get_data_payload' )
            ->once()
            ->withNoArgs()
            ->andReturn( $raw_payload );

        $integration = new OIDC_Login_Handler( $this->api_client, new OSM_Parser() );
        $integration->handle_osm_login( $this->user, [
            'osm_id'       => 20001,
            'access_token' => 'explorer-token',
        ] );

        $this->assertContains( 30001, $stored['ems_scout_ids'] );
    }

    public function test_local_user_without_access_token_gets_local_access_type(): void {
        $stored = [];
        Functions\when( 'update_user_meta' )->alias( static function ( $uid, $key, $val ) use ( &$stored ): bool {
            $stored[ $key ] = $val;
            return true;
        } );

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );
        $integration->handle_osm_login( $this->user, [ 'patrol' => 'Some Patrol' ] );

        $this->assertSame( 'local', $stored['ems_access_type'] );
    }

    public function test_local_user_without_access_token_does_not_call_api(): void {
        Functions\stubs( [ 'update_user_meta' ] );

        $this->api_client->shouldReceive( 'get_data_payload' )->never();

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );
        $this->assertNull( $integration->handle_osm_login( $this->user, [] ) );
    }

    public function test_local_user_without_access_token_throws_no_exception(): void {
        Functions\stubs( [ 'update_user_meta' ] );

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );

        $this->expectNotToPerformAssertions();
        $integration->handle_osm_login( $this->user, [] );
    }

    public function test_handle_osm_login_calls_link_wp_user_by_email_with_user_email(): void {
        Functions\stubs( [ 'update_user_meta' ] );

        $this->user->user_email = 'alice@example.com';

        $explorer_repo = Mockery::mock( OSM_Explorer_Repository::class );
        $explorer_repo->shouldReceive( 'link_wp_user_by_email' )
            ->once()
            ->with( 'alice@example.com', 42 )
            ->andReturn( 1 );

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser, $explorer_repo );
        $this->assertNull( $integration->handle_osm_login( $this->user, [] ) );
    }

    public function test_handle_osm_login_skips_link_when_user_email_is_empty(): void {
        Functions\stubs( [ 'update_user_meta' ] );

        $this->user->user_email = '';

        $explorer_repo = Mockery::mock( OSM_Explorer_Repository::class );
        $explorer_repo->shouldReceive( 'link_wp_user_by_email' )->never();

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser, $explorer_repo );
        $this->assertNull( $integration->handle_osm_login( $this->user, [] ) );
    }

    public function test_handle_user_created_calls_link_wp_user_by_email(): void {
        Functions\stubs( [ 'update_user_meta' ] );
        Functions\when( 'get_user_by' )->justReturn( $this->user );

        $this->user->user_email = 'bob@example.com';

        $explorer_repo = Mockery::mock( OSM_Explorer_Repository::class );
        $explorer_repo->shouldReceive( 'link_wp_user_by_email' )
            ->once()
            ->with( 'bob@example.com', 42 )
            ->andReturn( 1 );

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser, $explorer_repo );
        $this->assertNull( $integration->handle_user_created( 42, new \stdClass() ) );
    }

    public function test_handle_user_created_skips_link_when_user_not_found(): void {
        Functions\when( 'get_user_by' )->justReturn( false );

        $explorer_repo = Mockery::mock( OSM_Explorer_Repository::class );
        $explorer_repo->shouldReceive( 'link_wp_user_by_email' )->never();

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser, $explorer_repo );
        $this->assertNull( $integration->handle_user_created( 99, new \stdClass() ) );
    }

    public function test_handle_osm_login_assigns_ems_parent_role_for_parent_payload(): void {
        Functions\stubs( [ 'update_user_meta' ] );
        $raw_payload = [
            'data' => [
                'globals' => [
                    'member_access' => [],
                ],
            ],
        ];

        $this->api_client->shouldReceive( 'set_access_token' )->once();
        $this->api_client->shouldReceive( 'get_data_payload' )->once()->andReturn( $raw_payload );

        $this->parser->shouldReceive( 'parse_access_type' )->once()->andReturn( 'parent' );
        $this->parser->shouldReceive( 'parse_scout_ids' )->once()->andReturn( [] );
        $this->parser->shouldReceive( 'parse_section_ids' )->once()->andReturn( [] );
        $this->parser->shouldReceive( 'parse_children' )->once()->andReturn( [] );

        $this->user->shouldReceive( 'set_role' )->once()->with( 'ems_parent' );

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );
        $this->assertNull( $integration->handle_osm_login( $this->user, [ 'access_token' => 'some-token' ] ) );
    }

    public function test_handle_osm_login_assigns_ems_explorer_role_for_member_payload(): void {
        Functions\stubs( [ 'update_user_meta' ] );
        $raw_payload = [
            'data' => [
                'globals' => [
                    'member_access' => [],
                ],
            ],
        ];

        $this->api_client->shouldReceive( 'set_access_token' )->once();
        $this->api_client->shouldReceive( 'get_data_payload' )->once()->andReturn( $raw_payload );

        $this->parser->shouldReceive( 'parse_access_type' )->once()->andReturn( 'member' );
        $this->parser->shouldReceive( 'parse_scout_ids' )->once()->andReturn( [] );
        $this->parser->shouldReceive( 'parse_section_ids' )->once()->andReturn( [] );
        $this->parser->shouldReceive( 'parse_children' )->once()->andReturn( [] );

        $this->user->shouldReceive( 'set_role' )->once()->with( 'ems_explorer' );

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );
        $this->assertNull( $integration->handle_osm_login( $this->user, [ 'access_token' => 'some-token' ] ) );
    }

    public function test_handle_osm_login_assigns_ems_leader_role_for_leader_payload(): void {
        Functions\stubs( [ 'update_user_meta' ] );
        $raw_payload = [
            'data' => [
                'globals' => [
                    'member_access' => [],
                ],
            ],
        ];

        $this->api_client->shouldReceive( 'set_access_token' )->once();
        $this->api_client->shouldReceive( 'get_data_payload' )->once()->andReturn( $raw_payload );

        $this->parser->shouldReceive( 'parse_access_type' )->once()->andReturn( 'leader' );
        $this->parser->shouldReceive( 'parse_scout_ids' )->once()->andReturn( [] );
        $this->parser->shouldReceive( 'parse_section_ids' )->once()->andReturn( [] );
        $this->parser->shouldReceive( 'parse_children' )->once()->andReturn( [] );

        $this->user->shouldReceive( 'set_role' )->once()->with( 'ems_leader' );

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );
        $this->assertNull( $integration->handle_osm_login( $this->user, [ 'access_token' => 'some-token' ] ) );
    }

    public function test_handle_osm_login_does_not_escalate_to_ems_leader_when_token_or_payload_missing(): void {
        Functions\stubs( [ 'update_user_meta' ] );

        $this->api_client->shouldReceive( 'set_access_token' )->once();
        $this->api_client->shouldReceive( 'get_data_payload' )->once()->andReturn( [] );

        $this->user->shouldReceive( 'set_role' )->never();
        $this->user->shouldReceive( 'add_role' )->never();

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );
        $this->assertNull( $integration->handle_osm_login( $this->user, [ 'access_token' => 'some-token' ] ) );
    }

    public function test_handle_osm_login_never_overwrites_administrator_role(): void {
        Functions\stubs( [ 'update_user_meta' ] );
        $this->user->roles = [ 'administrator' ];

        $raw_payload = [
            'data' => [
                'globals' => [
                    'member_access' => [],
                ],
            ],
        ];

        $this->api_client->shouldReceive( 'set_access_token' )->once();
        $this->api_client->shouldReceive( 'get_data_payload' )->once()->andReturn( $raw_payload );

        $this->parser->shouldReceive( 'parse_access_type' )->once()->andReturn( 'parent' );
        $this->parser->shouldReceive( 'parse_scout_ids' )->once()->andReturn( [] );
        $this->parser->shouldReceive( 'parse_section_ids' )->once()->andReturn( [] );
        $this->parser->shouldReceive( 'parse_children' )->once()->andReturn( [] );

        $this->user->shouldReceive( 'set_role' )->never();
        $this->user->shouldReceive( 'add_role' )->never();

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );
        $this->assertNull( $integration->handle_osm_login( $this->user, [ 'access_token' => 'some-token' ] ) );
    }

    public function test_handle_osm_login_aborts_role_assignment_on_malformed_payload(): void {
        Functions\stubs( [ 'update_user_meta' ] );
        $raw_payload = [
            'data' => [
                // globals missing
            ],
        ];

        $this->api_client->shouldReceive( 'set_access_token' )->once();
        $this->api_client->shouldReceive( 'get_data_payload' )->once()->andReturn( $raw_payload );

        $this->user->shouldReceive( 'set_role' )->never();

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );
        $this->assertNull( $integration->handle_osm_login( $this->user, [ 'access_token' => 'some-token' ] ) );
    }

    public function test_handle_osm_login_updates_user_profile_first_last_name(): void {
        $stored = [];
        Functions\when( 'update_user_meta' )->alias( static function ( $uid, $key, $val ) use ( &$stored ): bool {
            $stored[ $key ] = $val;
            return true;
        } );

        $raw_payload = [
            'data' => [
                'globals' => [
                    'member_access' => [],
                    'firstname'     => 'Alice',
                    'lastname'      => 'Smith',
                ],
            ],
        ];

        $this->api_client->shouldReceive( 'set_access_token' )->once();
        $this->api_client->shouldReceive( 'get_data_payload' )->once()->andReturn( $raw_payload );

        $this->parser->shouldReceive( 'parse_access_type' )->once()->andReturn( 'local' );
        $this->parser->shouldReceive( 'parse_scout_ids' )->once()->andReturn( [] );
        $this->parser->shouldReceive( 'parse_section_ids' )->once()->andReturn( [] );
        $this->parser->shouldReceive( 'parse_children' )->once()->andReturn( [] );

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );
        $integration->handle_osm_login( $this->user, [ 'access_token' => 'some-token' ] );

        $this->assertSame( 'Alice', $stored['first_name'] );
        $this->assertSame( 'Smith', $stored['last_name'] );
    }


    public function test_handle_osm_login_leader_no_member_access_assigns_leader_role(): void {
        Functions\stubs( [ 'update_user_meta' ] );
        $raw_payload = [
            'data' => [
                'globals' => [
                    'member_access' => false,
                    'roles' => [
                        [ 'sectionid' => 85165, 'sectionname' => 'Test Section', 'section' => 'explorers' ]
                    ]
                ]
            ]
        ];

        $this->api_client->shouldReceive( 'set_access_token' )->once();
        $this->api_client->shouldReceive( 'get_data_payload' )->once()->andReturn( $raw_payload );

        $this->parser->shouldReceive( 'parse_access_type' )->once()->andReturn( 'leader' );
        $this->parser->shouldReceive( 'parse_scout_ids' )->once()->andReturn( [] );
        $this->parser->shouldReceive( 'parse_section_ids' )->once()->andReturn( [ 85165 ] );
        $this->parser->shouldReceive( 'parse_children' )->once()->andReturn( [] );

        $this->user->shouldReceive( 'set_role' )->once()->with( 'ems_leader' );

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );
        $this->assertNull( $integration->handle_osm_login( $this->user, [ 'access_token' => 'some-token' ] ) );
    }

    public function test_handle_osm_login_network_member_assigns_network_member_role(): void {
        Functions\stubs( [ 'update_user_meta' ] );
        $raw_payload = [
            'data' => [
                'globals' => [
                    'member_access' => [],
                ],
            ],
        ];

        $this->api_client->shouldReceive( 'set_access_token' )->once();
        $this->api_client->shouldReceive( 'get_data_payload' )->once()->andReturn( $raw_payload );

        $this->parser->shouldReceive( 'parse_access_type' )->once()->andReturn( 'network_member' );
        $this->parser->shouldReceive( 'parse_scout_ids' )->once()->andReturn( [ 30001 ] );
        $this->parser->shouldReceive( 'parse_section_ids' )->once()->andReturn( [ 85165 ] );
        $this->parser->shouldReceive( 'parse_children' )->once()->andReturn( [] );

        $this->user->shouldReceive( 'set_role' )->once()->with( 'ems_network_member' );

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );
        $this->assertNull( $integration->handle_osm_login( $this->user, [ 'access_token' => 'some-token' ] ) );
    }

    public function test_handle_osm_login_parent_and_leader_assigns_dual_roles(): void {
        Functions\stubs( [ 'update_user_meta' ] );
        $raw_payload = [
            'data' => [
                'globals' => [
                    'member_access' => [],
                    'roles' => [
                        [ 'sectionid' => 85165, 'sectionname' => 'Test Section', 'section' => 'explorers' ]
                    ]
                ],
            ],
        ];

        $this->api_client->shouldReceive( 'set_access_token' )->once();
        $this->api_client->shouldReceive( 'get_data_payload' )->once()->andReturn( $raw_payload );

        // Leader precedence means parse_access_type returns 'leader'
        $this->parser->shouldReceive( 'parse_access_type' )->once()->andReturn( 'leader' );
        $this->parser->shouldReceive( 'parse_scout_ids' )->once()->andReturn( [] );
        $this->parser->shouldReceive( 'parse_section_ids' )->once()->andReturn( [ 85165 ] );

        // But we have children associated
        $children = [ [ 'scout_id' => 30001, 'first_name' => 'Child', 'section_ids' => [] ] ];
        $this->parser->shouldReceive( 'parse_children' )->once()->andReturn( $children );

        $this->user->shouldReceive( 'set_role' )->once()->with( 'ems_leader' );
        $this->user->shouldReceive( 'add_role' )->once()->with( 'ems_parent' );

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );
        $this->assertNull( $integration->handle_osm_login( $this->user, [ 'access_token' => 'some-token' ] ) );
    }

    public function test_handle_osm_login_invited_leader_preserves_leader_role_and_updates_last_login(): void {
        $meta_updates = [];
        Functions\when( 'update_user_meta' )->alias( function( $id, $key, $val ) use ( &$meta_updates ) {
            $meta_updates[ $key ] = $val;
            return true;
        } );

        $raw_payload = [
            'data' => [
                'globals' => [
                    'member_access' => [],
                    'roles' => [],
                ],
            ],
        ];

        $this->api_client->shouldReceive( 'set_access_token' )->once();
        $this->api_client->shouldReceive( 'get_data_payload' )->once()->andReturn( $raw_payload );

        // OSM returns 'parent' for their access type
        $this->parser->shouldReceive( 'parse_access_type' )->once()->andReturn( 'parent' );
        $this->parser->shouldReceive( 'parse_scout_ids' )->once()->andReturn( [] );
        $this->parser->shouldReceive( 'parse_section_ids' )->once()->andReturn( [] );
        $this->parser->shouldReceive( 'parse_children' )->once()->andReturn( [] );

        // The user was already created as an ems_leader from invitation
        $this->user->roles = [ 'ems_leader' ];

        // Should set target role parent, but re-add ems_leader because user is an invited unit leader
        $this->user->shouldReceive( 'set_role' )->once()->with( 'ems_parent' );
        $this->user->shouldReceive( 'add_role' )->once()->with( 'ems_leader' );

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );
        $this->assertNull( $integration->handle_osm_login( $this->user, [ 'access_token' => 'some-token' ] ) );

        $this->assertNotEmpty( $meta_updates['ems_last_login_at'] );
    }

    public function test_handle_osm_login_unknown_role_graceful_wp_die(): void {
        Functions\stubs( [ 'update_user_meta' ] );
        $raw_payload = [
            'data' => [
                'globals' => [
                    'member_access' => false,
                    'roles' => false
                ],
            ],
        ];

        $this->api_client->shouldReceive( 'set_access_token' )->once();
        $this->api_client->shouldReceive( 'get_data_payload' )->once()->andReturn( $raw_payload );

        $this->parser->shouldReceive( 'parse_access_type' )->once()->andReturn( 'unknown' );
        $this->parser->shouldReceive( 'parse_children' )->never();
        
        $this->user->shouldReceive( 'set_role' )->never();

        // In EMSTestCase, wp_die throws an Exception
        $this->expectException( \Exception::class );

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );
        $integration->handle_osm_login( $this->user, [ 'access_token' => 'some-token' ] );
    }

    public function test_capture_token_from_response_captures_for_osm_endpoint(): void {
        OIDC_Login_Handler::reset_captured_token();

        Functions\when( 'wp_parse_url' )->alias( function ( $url, $component = -1 ) {
            return parse_url( $url, $component );
        } );
        Functions\when( 'get_option' )->alias( function ( $opt, $default = false ) {
            if ( $opt === 'ems_osm_token_url' ) return 'https://www.onlinescoutmanager.co.uk/oauth/token';
            if ( $opt === 'ems_osm_api_base_url' ) return 'https://www.onlinescoutmanager.co.uk';
            return $default;
        } );

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );
        $response    = [
            'body' => json_encode( [ 'access_token' => 'captured-osm-token' ] ),
        ];

        $result = $integration->capture_token_from_response( $response, [], 'https://www.onlinescoutmanager.co.uk/oauth/token' );
        $this->assertSame( $response, $result );

        // Now test handle_osm_login without data access_token; it should use captured token
        $this->api_client->shouldReceive( 'set_access_token' )->once()->with( 'captured-osm-token' );
        $this->api_client->shouldReceive( 'get_data_payload' )->once()->andReturn( [] );

        $integration->handle_osm_login( $this->user, [] );
    }

    public function test_capture_token_from_response_ignores_third_party_oauth_endpoint(): void {
        OIDC_Login_Handler::reset_captured_token();

        Functions\when( 'wp_parse_url' )->alias( function ( $url, $component = -1 ) {
            return parse_url( $url, $component );
        } );
        Functions\when( 'get_option' )->alias( function ( $opt, $default = false ) {
            if ( $opt === 'ems_osm_token_url' ) return 'https://www.onlinescoutmanager.co.uk/oauth/token';
            if ( $opt === 'ems_osm_api_base_url' ) return 'https://www.onlinescoutmanager.co.uk';
            return $default;
        } );

        $integration = new OIDC_Login_Handler( $this->api_client, $this->parser );
        $response    = [
            'body' => json_encode( [ 'access_token' => 'google-oauth-token' ] ),
        ];

        // Third-party token URL
        $integration->capture_token_from_response( $response, [], 'https://oauth2.googleapis.com/token' );

        // Should not call api_client because captured token remains empty
        $this->api_client->shouldReceive( 'set_access_token' )->never();
        $this->api_client->shouldReceive( 'get_data_payload' )->never();

        $this->assertNull( $integration->handle_osm_login( $this->user, [] ) );
    }
}

