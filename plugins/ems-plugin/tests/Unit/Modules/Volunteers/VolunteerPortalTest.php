<?php
declare(strict_types=1);

namespace EMS\Tests\Unit\Modules\Volunteers;

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use EMS\Core\Access_Control_Guard;
use EMS\Core\Event_Bus;
use EMS\Core\Feature_Flags;
use EMS\Core\Role_Manager;
use EMS\Core\Table_Installer;
use EMS\Data\Expedition_Repository;
use EMS\Data\Volunteer_Repository;
use EMS\Modules\Notifications\Email_Template_Registry;
use EMS\Modules\Notifications\NotificationsModule;
use EMS\Modules\Notifications\Services\NotificationDispatcher;
use EMS\Modules\Notifications\Services\TemplateRecipientResolver;
use EMS\Modules\Notifications\Services\VolunteerIcsGenerator;
use EMS\Modules\Volunteers\Volunteer_Constants;
use EMS\Modules\Volunteers\Volunteer_Controller;
use EMS\Modules\Volunteers\Volunteer_Magic_Link;
use EMS\Tests\EMSTestCase;
use EMSRoute\Core\REST\Route_Card_Controller;

class VolunteerPortalTest extends EMSTestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'get_option' )->alias( fn( $opt, $default = false ) => $default );
		Functions\when( 'home_url' )->alias( fn( $path = '' ) => 'https://example.org' . $path );
		Functions\when( 'admin_url' )->alias( fn( $path = '' ) => 'https://example.org/wp-admin/' . ltrim( (string) $path, '/' ) );
		Functions\when( 'wp_json_encode' )->alias( fn( $data ) => json_encode( $data ) );
		Functions\when( 'is_email' )->alias( fn( $email ) => filter_var( $email, FILTER_VALIDATE_EMAIL ) !== false );
		Functions\when( 'is_user_logged_in' )->justReturn( false );
		Functions\when( 'email_exists' )->justReturn( false );
		Functions\when( 'get_posts' )->justReturn( array() );
	}

	public function test_table_installer_bumps_db_version_and_includes_additive_columns(): void {
		$this->assertSame( '1.0.56', Table_Installer::EMS_DB_VERSION );

		$installer = new Table_Installer();
		$refl      = new \ReflectionMethod( Table_Installer::class, 'generate_sql' );
		$refl->setAccessible( true );
		$sql = implode( "\n", $refl->invoke( $installer, 'wp_', 'utf8mb4_unicode_ci' ) );

		$this->assertStringContainsString( 'holds_adult_role', $sql );
		$this->assertStringContainsString( 'scouts_membership_number', $sql );
		$this->assertStringContainsString( 'holds_scouts_pvg', $sql );
		$this->assertStringContainsString( 'permits_qualifications_json', $sql );
		$this->assertStringContainsString( 'non_event_roles_json', $sql );
		$this->assertStringContainsString( 'max_practice_events', $sql );
		$this->assertStringContainsString( 'max_qualifier_events', $sql );
		$this->assertStringContainsString( 'max_total_events', $sql );

		$this->assertStringContainsString( 'availability_status', $sql );
		$this->assertStringContainsString( 'attendance_scope', $sql );
		$this->assertStringContainsString( 'partial_notes', $sql );
		$this->assertStringContainsString( 'partial_details_json', $sql );
	}

	public function test_role_manager_registers_ems_volunteer_role(): void {
		$addedRoles = array();
		Functions\when( 'remove_role' )->justReturn( true );
		Functions\when( 'get_role' )->alias( function ( $slug ) {
			return null;
		} );
		Functions\when( 'add_role' )->alias( function ( $slug, $name, $caps ) use ( &$addedRoles ) {
			$addedRoles[ $slug ] = array(
				'name' => $name,
				'caps' => $caps,
			);
			return true;
		} );

		( new Role_Manager() )->register_roles();

		$this->assertArrayHasKey( 'ems_volunteer', $addedRoles );
		$this->assertSame( array( 'read' => true ), $addedRoles['ems_volunteer']['caps'] );
	}

	public function test_feature_flag_disabled_blocks_rest_guard_and_controller(): void {
		Functions\when( 'get_option' )->alias( function ( $opt, $default = false ) {
			if ( $opt === 'ems_feature_flags' ) {
				return array( 'volunteers' => false );
			}
			return $default;
		} );

		$this->assertFalse( Feature_Flags::is_enabled( 'volunteers' ) );

		$guard   = new Access_Control_Guard();
		$request = \Mockery::mock( \WP_REST_Request::class );
		$request->shouldReceive( 'get_route' )->andReturn( '/ems/v1/volunteers/events' );
		$result  = $guard->guard_rest_volunteers( null, null, $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'ems_volunteers_disabled', $result->get_error_code() );
		$this->assertSame( 503, $result->get_error_data()['status'] );

		$controller = new Volunteer_Controller(
			\Mockery::mock( Volunteer_Repository::class ),
			\Mockery::mock( Expedition_Repository::class )
		);
		$ctrlResp = $controller->get_public_events( $request );
		$this->assertInstanceOf( \WP_Error::class, $ctrlResp );
		$this->assertSame( 'ems_volunteers_disabled', $ctrlResp->get_error_code() );
	}

	public function test_access_control_guard_redirects_ems_volunteer_login_to_portal(): void {
		Functions\when( 'get_posts' )->justReturn( array(
			(object) array(
				'ID'           => 99,
				'post_content' => 'Welcome [ems-volunteer-portal] here',
			),
		) );
		Functions\when( 'get_permalink' )->alias( fn( $id ) => "https://example.org/page-{$id}/" );

		$guard = new Access_Control_Guard();

		$volunteerUser        = new \WP_User( 12 );
		$volunteerUser->roles = array( 'ems_volunteer' );

		// No explicit redirect_to -> goes to [ems-volunteer-portal] page.
		$redirect = $guard->redirect_volunteer_login( 'https://example.org/wp-admin/', '', $volunteerUser );
		$this->assertSame( 'https://example.org/page-99/', $redirect );

		// Explicit redirect_to -> preserved.
		$explicit = $guard->redirect_volunteer_login( 'https://example.org/custom/', 'https://example.org/custom/', $volunteerUser );
		$this->assertSame( 'https://example.org/custom/', $explicit );
	}

	public function test_route_card_controller_denies_general_volunteer(): void {
		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\when( 'get_current_user_id' )->justReturn( 77 );
		Functions\when( 'wp_get_current_user' )->alias( function () {
			$u        = new \WP_User( 77 );
			$u->roles = array( 'ems_volunteer' );
			return $u;
		} );

		$routeCardCtrl = new Route_Card_Controller();
		$request       = new \WP_REST_Request( 'GET', '/ems-route/v1/card/1/2/1' );
		$allowed       = $routeCardCtrl->check_leader_permission( $request );

		$this->assertFalse( $allowed );
	}

	public function test_canonical_permits_exclude_winter_and_climbing_permits(): void {
		$permits = Volunteer_Constants::canonical_permits();
		foreach ( array_keys( $permits ) as $slug ) {
			$this->assertStringNotContainsString( 'climbing', $slug );
			if ( ! str_starts_with( $slug, 'mta_' ) ) {
				$this->assertStringNotContainsString( 'winter', $slug );
			}
		}
		$this->assertArrayHasKey( 'hillwalking_t1_summer_leadership', $permits );
		$this->assertArrayHasKey( 'biking_e2_summer_supervisory', $permits );
		$this->assertArrayHasKey( 'scouts_first_response', $permits );
		$this->assertArrayHasKey( 'scouts_full_first_aid', $permits );
		$this->assertArrayHasKey( 'dofe_assessor', $permits );
		$this->assertArrayNotHasKey( 'other', $permits );
		$this->assertArrayNotHasKey( 'mta_other', $permits );
		$this->assertSame( 'Terrain 1 — Leadership', $permits['hillwalking_t1_summer_leadership'] );
		$this->assertSame( 'Environment 2 — Supervisory', $permits['biking_e2_summer_supervisory'] );
		$this->assertSame( 'Restricted Permit', $permits['hillwalking_summer_restricted'] );
		$this->assertSame( 'Restricted Permit', $permits['biking_summer_restricted'] );
		$this->assertSame( 'Other First Aid Qualification', $permits['first_aid'] );
		$this->assertSame( 'Scouts First Response', $permits['scouts_first_response'] );
		$this->assertSame( 'Scouts Full First Aid', $permits['scouts_full_first_aid'] );
		$this->assertSame( 'DofE Assessor', $permits['dofe_assessor'] );
	}

	public function test_signup_validation_enforces_adult_role_membership_and_rejects_invalid_permits(): void {
		$repo       = \Mockery::mock( Volunteer_Repository::class );
		$controller = new Volunteer_Controller( $repo, \Mockery::mock( Expedition_Repository::class ) );

		// 1. Adult role = true without membership number -> 400.
		$req1 = \Mockery::mock( \WP_REST_Request::class );
		$req1->shouldReceive( 'get_json_params' )->andReturn( array(
			'pathway'        => 'non_event',
			'firstName'      => 'Alex',
			'lastName'       => 'Smith',
			'email'          => 'Alex.Smith@Example.org',
			'holdsAdultRole' => true,
		) );
		$res1 = $controller->signup( $req1 );
		$this->assertInstanceOf( \WP_Error::class, $res1 );
		$this->assertSame( 'ems_membership_number_required', $res1->get_error_code() );

		// 2. Invalid/winter/climbing permit -> 400.
		$req2 = \Mockery::mock( \WP_REST_Request::class );
		$req2->shouldReceive( 'get_json_params' )->andReturn( array(
			'pathway'                => 'non_event',
			'firstName'              => 'Alex',
			'lastName'               => 'Smith',
			'email'                  => 'alex@example.org',
			'holdsAdultRole'         => false,
			'holdsScoutsPvg'         => 'in_progress',
			'permitsQualifications'  => array( 'climbing_single_pitch' ),
		) );
		$res2 = $controller->signup( $req2 );
		$this->assertInstanceOf( \WP_Error::class, $res2 );
		$this->assertSame( 'ems_invalid_permit', $res2->get_error_code() );
	}

	public function test_signup_normalizes_email_forces_pvg_null_for_adults_and_clears_partial_notes_on_no(): void {
		$capturedSave  = null;
		$capturedAvail = null;

		$repo = \Mockery::mock( Volunteer_Repository::class );
		$repo->shouldReceive( 'save_volunteer' )->once()->andReturnUsing( function ( $data ) use ( &$capturedSave ) {
			$capturedSave = $data;
			return array(
				'id'         => 55,
				'email'      => $data['email'],
				'first_name' => 'Alex',
				'last_name'  => 'Smith',
				'is_new'     => true,
			);
		} );
		$repo->shouldReceive( 'save_portal_availability' )->once()->andReturnUsing( function ( $vid, $avail ) use ( &$capturedAvail ) {
			$capturedAvail = $avail;
		} );

		Actions\expectDone( 'ems.volunteer.signup_submitted' )
			->once()
			->with( \Mockery::on( function ( $payload ) {
				return is_object( $payload )
					&& ( $payload->email ?? '' ) === 'alex.smith@example.org'
					&& ( $payload->volunteer_id ?? 0 ) === 55;
			} ) );

		$controller = new Volunteer_Controller( $repo, \Mockery::mock( Expedition_Repository::class ) );
		$req        = \Mockery::mock( \WP_REST_Request::class );
		$req->shouldReceive( 'get_json_params' )->andReturn( array(
			'pathway'                => 'both',
			'firstName'              => 'Alex',
			'lastName'               => 'Smith',
			'email'                  => '  ALEX.Smith@Example.ORG ',
			'holdsAdultRole'         => true,
			'scoutsMembershipNumber' => '12345678',
			'holdsScoutsPvg'         => 'yes', // Must be forced null when holdsAdultRole = true.
			'permitsQualifications'  => array(
				'slugs'         => array( 'hillwalking_t1_summer_leadership', 'scouts_first_response' ),
				'other_details' => 'Water safety',
			),
			'nonEventRoles'          => array( 'equipment_kit_support' ),
			'availability'           => array(
				array(
					'expeditionId'     => 101,
					'status'           => 'no',
					'attendanceScope'  => 'partial',
					'partialDays'      => array( '2026-05-02' ),
					'partialNights'    => array( '2026-05-02' ),
					'partialOvernight' => 'yes',
					'partialNotes'     => 'Should be cleared when status is no',
				),
				array(
					'expeditionId'     => 102,
					'status'           => 'if_needed',
					'attendanceScope'  => 'partial',
					'partialDays'      => array( '2026-06-13', '2026-06-14' ),
					'partialNights'    => array( '2026-06-13' ),
					'partialOvernight' => '',
					'partialNotes'     => 'Friday/Saturday only, 1 night',
				),
				array(
					'expeditionId'     => 103,
					'status'           => 'yes',
					'attendanceScope'  => 'full',
					'partialDays'      => array( '2026-07-10' ),
					'partialNights'    => array( '2026-07-10' ),
					'partialOvernight' => 'yes',
					'partialNotes'     => 'Should be cleared when scope is full',
				),
			),
		) );

		$resp = $controller->signup( $req );
		$this->assertInstanceOf(
			\WP_REST_Response::class,
			$resp,
			$resp instanceof \WP_Error ? $resp->get_error_code() . ': ' . $resp->get_error_message() : ''
		);
		$this->assertSame( 200, $resp->get_status() );

		$this->assertSame( 'alex.smith@example.org', $capturedSave['email'] );
		$this->assertTrue( $capturedSave['holds_adult_role'] );
		$this->assertNull( $capturedSave['holds_scouts_pvg'] );
		$this->assertSame( 'Water safety', $capturedSave['permits_qualifications']['other_details'] );

		$this->assertCount( 3, $capturedAvail );
		$this->assertSame( 'full', $capturedAvail[0]['attendanceScope'] );
		$this->assertSame( array(), $capturedAvail[0]['partialDays'] );
		$this->assertSame( array(), $capturedAvail[0]['partialNights'] );
		$this->assertSame( '', $capturedAvail[0]['partialOvernight'] );
		$this->assertNull( $capturedAvail[0]['partialNotes'] );
		$this->assertNull( $capturedAvail[0]['partialDetails'] );
		$this->assertSame( 'partial', $capturedAvail[1]['attendanceScope'] );
		$this->assertSame( array( '2026-06-13', '2026-06-14' ), $capturedAvail[1]['partialDays'] );
		$this->assertSame( array( '2026-06-13' ), $capturedAvail[1]['partialNights'] );
		$this->assertSame( '', $capturedAvail[1]['partialOvernight'] );
		$this->assertSame(
			array(
				'days'             => array( '2026-06-13', '2026-06-14' ),
				'nights'           => array( '2026-06-13' ),
				'canStayOvernight' => '',
			),
			$capturedAvail[1]['partialDetails']
		);
		$this->assertSame( 'Friday/Saturday only, 1 night', $capturedAvail[1]['partialNotes'] );
		$this->assertSame( 'full', $capturedAvail[2]['attendanceScope'] );
		$this->assertSame( array(), $capturedAvail[2]['partialDays'] );
		$this->assertSame( array(), $capturedAvail[2]['partialNights'] );
		$this->assertSame( '', $capturedAvail[2]['partialOvernight'] );
		$this->assertNull( $capturedAvail[2]['partialNotes'] );
		$this->assertNull( $capturedAvail[2]['partialDetails'] );
	}

	public function test_get_public_events_filters_past_and_non_expedition_stages(): void {
		Functions\when( 'wp_timezone' )->justReturn( new \DateTimeZone( 'Europe/London' ) );
		$today    = ( new \DateTimeImmutable( 'now', new \DateTimeZone( 'Europe/London' ) ) );
		$past     = $today->modify( '-5 days' )->format( 'Y-m-d' );
		$future   = $today->modify( '+14 days' )->format( 'Y-m-d' );
		$future2  = $today->modify( '+16 days' )->format( 'Y-m-d' );

		$expRepo = \Mockery::mock( Expedition_Repository::class );
		$expRepo->shouldReceive( 'list_all_chronological' )->once()->andReturn( array(
			array(
				'ID'                 => 1,
				'post_title'         => 'Past Training',
				'ems_event_code'     => 'TRN-00',
				'ems_type'           => 'training',
				'ems_start_date'     => $past,
				'ems_end_date'       => $past,
				'ems_status'         => 'active',
			),
			array(
				'ID'                 => 2,
				'post_title'         => 'Social Night',
				'ems_event_code'     => 'SOC-01',
				'ems_type'           => 'social',
				'ems_start_date'     => $future,
				'ems_end_date'       => $future2,
				'ems_status'         => 'active',
			),
			array(
				'ID'                 => 3,
				'post_title'         => 'Upcoming Qualifier',
				'ems_event_code'     => 'QUL-01',
				'ems_type'           => 'qualifier',
				'ems_level'          => 'gold',
				'ems_transport'      => 'foot',
				'ems_start_date'     => $future,
				'ems_end_date'       => $future2,
				'ems_start_time'     => '08:30',
				'ems_end_time'       => '17:00',
				'ems_start_location' => 'Pentlands',
				'ems_status'         => 'active',
			),
			array(
				'ID'                 => 4,
				'post_title'         => 'Upcoming Qualifying Expedition',
				'ems_event_code'     => 'QUL-02',
				'ems_type'           => 'qualifying',
				'ems_level'          => 'silver',
				'ems_transport'      => 'foot',
				'ems_start_date'     => $future,
				'ems_end_date'       => $future2,
				'ems_start_time'     => '09:00',
				'ems_end_time'       => '16:30',
				'ems_start_location' => 'Lammermuirs',
				'ems_status'         => 'active',
			),
		) );

		$controller = new Volunteer_Controller( \Mockery::mock( Volunteer_Repository::class ), $expRepo );
		$resp       = $controller->get_public_events( new \WP_REST_Request( 'GET', '/ems/v1/volunteers/events' ) );

		$this->assertSame( 200, $resp->get_status() );
		$events = $resp->get_data()['events'];
		$this->assertCount( 2, $events );
		$this->assertSame( 3, $events[0]['id'] );
		$this->assertSame( 'qualifier', $events[0]['stage'] );
		$this->assertSame( 'Gold', $events[0]['awardLevel'] );
		$this->assertSame( 'Foot', $events[0]['transportMode'] );
		$this->assertSame( '08:30', $events[0]['startTime'] );
		$this->assertSame( '17:00', $events[0]['endTime'] );
		$this->assertSame( 4, $events[1]['id'] );
		$this->assertSame( 'qualifier', $events[1]['stage'] );
		$this->assertSame( 'Silver', $events[1]['awardLevel'] );
	}

	public function test_magic_link_verification_rejects_tampered_and_separates_mismatched_emails(): void {
		$magic = new Volunteer_Magic_Link( 'unit-test-secret-key' );
		$token = $magic->generate( 42, 'volunteer@example.org' );

		$verified = $magic->verify( $token );
		$this->assertNotNull( $verified );
		$this->assertSame( 42, $verified['volunteer_id'] );
		$this->assertSame( 'volunteer@example.org', $verified['email'] );

		// Tampered signature / malformed token rejected outright.
		$this->assertNull( $magic->verify( $token . 'tampered' ) );
		$this->assertNull( $magic->verify( 'not-a-valid-token' ) );

		// Expired token rejected.
		$expiredPayload = rtrim( strtr( base64_encode( json_encode( array( 'vid' => 42, 'email' => 'volunteer@example.org', 'exp' => time() - 10 ) ) ), '+/', '-_' ), '=' );
		$this->assertNull( $magic->verify( $expiredPayload . '.invalidsig' ) );

		// Portal state with tampered token -> 403.
		$repo       = \Mockery::mock( Volunteer_Repository::class );
		$expRepo    = \Mockery::mock( Expedition_Repository::class );
		$controller = new Volunteer_Controller( $repo, $expRepo, $magic );
		$badReq     = new \WP_REST_Request( 'GET', '/ems/v1/volunteers/portal-state' );
		$badReq->set_param( 'token', $token . 'x' );
		$badResp = $controller->get_portal_state( $badReq );
		$this->assertInstanceOf( \WP_Error::class, $badResp );
		$this->assertSame( 403, $badResp->get_error_data()['status'] );

		// Portal state with valid token + different logged-in user -> emailMismatch = true, record email preserved.
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'wp_get_current_user' )->alias( function () {
			$u             = new \WP_User( 5 );
			$u->user_email = 'other.person@example.org';
			return $u;
		} );
		$repo->shouldReceive( 'find_by_id' )->with( 42 )->andReturn( array(
			'id'           => 42,
			'first_name'   => 'Sam',
			'last_name'    => 'Taylor',
			'email'        => 'volunteer@example.org',
			'availability' => array(
				array(
					'expedition_post_id'  => 10,
					'availability_status' => 'yes',
					'attendance_scope'    => 'partial',
					'partial_notes'       => 'Daytime only',
					'partial_details'     => array( 'days' => array( '2026-09-12' ), 'nights' => array( '2026-09-12' ), 'canStayOvernight' => 'yes' ),
				),
			),
		) );
		$expRepo->shouldReceive( 'list_all_chronological' )->andReturn( array() );

		$okReq = new \WP_REST_Request( 'GET', '/ems/v1/volunteers/portal-state' );
		$okReq->set_param( 'token', $token );
		$okResp = $controller->get_portal_state( $okReq );

		$this->assertSame( 200, $okResp->get_status() );
		$data = $okResp->get_data();
		$this->assertTrue( $data['emailMismatch'] );
		$this->assertSame( 'volunteer@example.org', $data['profile']['email'] );
		$this->assertSame( 'other.person@example.org', $data['authenticatedEmail'] );
		$this->assertSame( array( '2026-09-12' ), $data['availability'][0]['partialDays'] );
		$this->assertSame( array( '2026-09-12' ), $data['availability'][0]['partialNights'] );
		$this->assertSame( 'yes', $data['availability'][0]['partialOvernight'] );
		$this->assertNotEmpty( $data['nonEventRoles'][0]['infoUrl'] );
	}

	public function test_ics_generator_and_notifications_module_attachment_rules(): void {
		$icsGen     = new VolunteerIcsGenerator();
		$eventsById = array(
			10 => array(
				'ID'                 => 10,
				'post_title'         => 'Practice Weekend',
				'ems_event_code'     => 'PRC-01',
				'ems_start_date'     => '2026-09-12',
				'ems_end_date'       => '2026-09-13',
				'ems_start_location' => 'Pentland Hills',
			),
			11 => array(
				'ID'                 => 11,
				'post_title'         => 'Qualifier Weekend',
				'ems_event_code'     => 'QUL-01',
				'ems_start_date'     => '2026-10-03',
				'ems_end_date'       => '2026-10-04',
				'ems_start_location' => 'Cairngorms',
			),
		);

		// 1. Mixed yes (with partial days), if_needed, and no -> only yes and if_needed included.
		$ics = $icsGen->generateContent(
			array(
				array(
					'expeditionId'     => 10,
					'status'           => 'yes',
					'attendanceScope'  => 'partial',
					'partialDays'      => array( '2026-09-12' ),
					'partialNights'    => array( '2026-09-12' ),
					'partialOvernight' => 'yes',
					'partialNotes'     => 'One night only',
				),
				array( 'expeditionId' => 11, 'status' => 'no', 'attendanceScope' => 'full' ),
			),
			$eventsById,
			'vol@example.org'
		);
		$this->assertNotNull( $ics );
		$this->assertStringContainsString( 'Practice Weekend', $ics );
		$this->assertStringContainsString( 'Days: 2026-09-12', $ics );
		$this->assertStringContainsString( 'Nights: 2026-09-12', $ics );
		$this->assertStringContainsString( 'Overnight: Yes\\, can stay overnight', $ics );
		$this->assertStringContainsString( 'STATUS:TENTATIVE', $ics );
		$this->assertStringNotContainsString( 'Qualifier Weekend', $ics );

		// 2. All 'no' -> returns null (never creates an empty .ics).
		$emptyIcs = $icsGen->generateContent(
			array(
				array( 'expeditionId' => 10, 'status' => 'no', 'attendanceScope' => 'full' ),
			),
			$eventsById,
			'vol@example.org'
		);
		$this->assertNull( $emptyIcs );

		// 3. NotificationsModule dispatches both volunteer confirmation (with .ics) and admin notice,
		//    leading with dates, plain-language availability, limits, roles, compliance, magic link on own line, and contact email.
		$sentCalls = array();
		Functions\when( 'wp_mail' )->alias( function ( $to, $subject, $message, $headers = array(), $attachments = array() ) use ( &$sentCalls ) {
			$sentCalls[] = array(
				'to'          => $to,
				'subject'     => $subject,
				'message'     => $message,
				'attachments' => $attachments,
			);
			return true;
		} );

		$eventsById[10]['ems_start_time'] = '09:00';
		$eventsById[10]['ems_end_time']   = '16:30';
		$eventsById[12] = array(
			'ID'             => 12,
			'post_title'     => 'Gold Qualifier Cairngorms',
			'ems_start_date' => '2026-10-03',
			'ems_end_date'   => '2026-10-05',
			'ems_start_time' => '08:30',
			'ems_end_time'   => '17:00',
		);

		$mod = new NotificationsModule();
		$mod->on_volunteer_signup(
			array(
				'volunteer_id'             => 88,
				'is_new'                   => true,
				'email'                    => 'vol@example.org',
				'first_name'               => 'Jane',
				'last_name'                => 'Doe',
				'pathway'                  => 'both',
				'holds_adult_role'         => true,
				'scouts_membership_number' => '123456',
				'permits_qualifications'   => array(
					'slugs'         => array( 'hillwalking_t1_summer_leadership' ),
					'other_details' => '',
				),
				'non_event_roles'          => array( 'equipment_kit_support' ),
				'max_practice_events'      => 2,
				'max_qualifier_events'     => 1,
				'max_total_events'         => 3,
				'availability'             => array(
					array( 'expeditionId' => 10, 'status' => 'yes', 'attendanceScope' => 'full' ),
					array(
						'expeditionId'     => 12,
						'status'           => 'if_needed',
						'attendanceScope'  => 'partial',
						'partialDays'      => array( '2026-10-03', '2026-10-04' ),
						'partialNights'    => array( '2026-10-03' ),
						'partialOvernight' => 'yes',
						'partialNotes'     => 'Available Sat & Sun',
					),
					array( 'expeditionId' => 11, 'status' => 'no', 'attendanceScope' => 'full' ),
				),
				'events_by_id'             => $eventsById,
				'magic_link_url'           => 'https://example.org/volunteer-portal/?token=abc',
			)
		);

		$this->assertCount( 2, $sentCalls );
		$this->assertSame( 'vol@example.org', $sentCalls[0]['to'] );
		$this->assertCount( 1, $sentCalls[0]['attachments'] );
		$this->assertStringEndsWith( '.ics', $sentCalls[0]['attachments'][0] );
		$this->assertSame( Volunteer_Constants::DEFAULT_ADMIN_EMAIL, $sentCalls[1]['to'] );
		$this->assertEmpty( $sentCalls[1]['attachments'] );

		$volunteerBody = $sentCalls[0]['message'];
		// Leads with date + time context before expedition title and plain-language availability.
		$this->assertStringContainsString(
			'<strong>12–13 Sep 2026 (09:00 – 16:30)</strong> — <strong>Practice Weekend</strong> — Yes, entire event',
			$volunteerBody
		);
		$this->assertStringContainsString(
			'<strong>3–5 Oct 2026 (08:30 – 17:00)</strong> — <strong>Gold Qualifier Cairngorms</strong> — If Needed, some of it',
			$volunteerBody
		);
		$this->assertStringContainsString( 'Days: Sat 3 Oct, Sun 4 Oct', $volunteerBody );
		$this->assertStringContainsString( 'Overnights: Sat 3 Oct Overnight', $volunteerBody );
		$this->assertStringContainsString( 'Overnight: Yes', $volunteerBody );
		$this->assertStringNotContainsString( 'Qualifier Weekend', $volunteerBody );
		// Clean sections for limits, roles, Scouts role/permits, magic link on own line, and contact email.
		$this->assertStringContainsString( 'Max Practice:</strong> 2', $volunteerBody );
		$this->assertStringContainsString( 'Max Qualifier:</strong> 1', $volunteerBody );
		$this->assertStringContainsString( 'Max Total:</strong> 3', $volunteerBody );
		$this->assertStringContainsString( 'Equipment & Kit Support', $volunteerBody );
		$this->assertStringContainsString( 'Terrain 1 — Leadership', $volunteerBody );
		$this->assertStringContainsString( 'Adult Role in Scouts:</strong> Yes', $volunteerBody );
		$this->assertStringContainsString( '<p><a href="https://example.org/volunteer-portal/?token=abc">https://example.org/volunteer-portal/?token=abc</a></p>', $volunteerBody );
		$this->assertStringContainsString( 'expeditions@sesscouts.org.uk', $volunteerBody );
	}

	public function test_public_events_expose_general_location_and_skip_raw_coordinates(): void {
		$expRepo = $this->createMock( Expedition_Repository::class );
		$expRepo->method( 'list_all_chronological' )->willReturn(
			array(
				array(
					'ID'                   => 301,
					'post_title'           => 'Gold Practice Pentlands',
					'ems_status'           => 'active',
					'ems_type'             => 'practice',
					'ems_level'            => 'gold',
					'ems_transport'        => 'hillwalking',
					'ems_start_date'       => '2027-06-04',
					'ems_start_time'       => '16:00',
					'ems_end_date'         => '2027-06-06',
					'ems_end_time'         => '16:00',
					'ems_start_location'   => '55.864200, -3.188300',
					'ems_general_location' => 'Pentland Hills',
				),
				array(
					'ID'                 => 302,
					'post_title'         => 'Silver Qualifier Lomond',
					'ems_status'         => 'active',
					'ems_type'           => 'qualifier',
					'ems_level'          => 'silver',
					'ems_transport'      => 'hillwalking',
					'ems_start_date'     => '2027-07-10',
					'ems_end_date'       => '2027-07-12',
					'ems_start_location' => '56.200000, -3.250000',
				),
			)
		);

		$controller = new Volunteer_Controller(
			$this->createMock( Volunteer_Repository::class ),
			$expRepo,
			new Volunteer_Magic_Link()
		);

		$res = $controller->get_public_events( new \WP_REST_Request() );
		$this->assertSame( 200, $res->get_status() );
		$data = $res->get_data();
		$this->assertCount( 2, $data['events'] );
		$this->assertSame( 'Pentland Hills', $data['events'][0]['generalLocation'] );
		$this->assertSame( '', $data['events'][1]['generalLocation'] );
	}

	public function test_event_limit_preferences_persist_validate_and_surface_in_portal_and_emails(): void {
		$capturedVolunteerData = null;
		$repo                  = $this->createMock( Volunteer_Repository::class );
		$repo->method( 'save_volunteer' )->willReturnCallback(
			function ( array $data ) use ( &$capturedVolunteerData ) {
				$capturedVolunteerData = $data;
				return array(
					'id'                   => 77,
					'is_new'               => true,
					'email'                => $data['email'],
					'first_name'           => $data['firstName'] ?? '',
					'last_name'            => $data['lastName'] ?? '',
					'phone'                => $data['phone'] ?? '',
					'max_practice_events'  => $data['max_practice_events'] ?? null,
					'max_qualifier_events' => $data['max_qualifier_events'] ?? null,
					'max_total_events'     => $data['max_total_events'] ?? null,
				);
			}
		);
		$repo->method( 'find_by_id' )->willReturn(
			array(
				'id'                       => 77,
				'email'                    => 'limits@example.org',
				'first_name'               => 'Alex',
				'last_name'                => 'Walker',
				'phone'                    => '',
				'holds_adult_role'         => true,
				'scouts_membership_number' => '998877',
				'holds_scouts_pvg'         => null,
				'permits_qualifications'   => array( 'slugs' => array(), 'other_details' => '' ),
				'non_event_roles'          => array(),
				'max_practice_events'      => 2,
				'max_qualifier_events'     => 1,
				'max_total_events'         => 3,
				'availability'             => array(),
			)
		);

		$expRepo = $this->createMock( Expedition_Repository::class );
		$expRepo->method( 'list_all_chronological' )->willReturn( array() );

		$magic      = new Volunteer_Magic_Link();
		$controller = new Volunteer_Controller( $repo, $expRepo, $magic );

		// Invalid negative limit is rejected with 400.
		$badReq = \Mockery::mock( \WP_REST_Request::class );
		$badReq->shouldReceive( 'get_json_params' )->andReturn(
			array(
				'pathway'                => 'expeditions',
				'firstName'              => 'Alex',
				'lastName'               => 'Walker',
				'email'                  => 'limits@example.org',
				'holdsAdultRole'         => true,
				'scoutsMembershipNumber' => '998877',
				'maxPracticeEvents'      => -1,
			)
		);
		$badRes = $controller->signup( $badReq );
		$this->assertInstanceOf( \WP_Error::class, $badRes );
		$this->assertSame( 'ems_invalid_event_limit', $badRes->get_error_code() );

		// Non-numeric strings ("e", "1.5") are rejected with 400 on Qualifier and Total limits too.
		foreach ( array(
			array( 'maxPracticeEvents' => 'e' ),
			array( 'maxQualifierEvents' => 'abc' ),
			array( 'maxTotalEvents' => '1.5' ),
		) as $invalidLimits ) {
			$invalidReq = \Mockery::mock( \WP_REST_Request::class );
			$invalidReq->shouldReceive( 'get_json_params' )->andReturn(
				array_merge(
					array(
						'pathway'                => 'expeditions',
						'firstName'              => 'Alex',
						'lastName'               => 'Walker',
						'email'                  => 'limits@example.org',
						'holdsAdultRole'         => true,
						'scoutsMembershipNumber' => '998877',
					),
					$invalidLimits
				)
			);
			$invalidRes = $controller->signup( $invalidReq );
			$this->assertInstanceOf( \WP_Error::class, $invalidRes );
			$this->assertSame( 'ems_invalid_event_limit', $invalidRes->get_error_code() );
		}

		// Valid limits persist and return in signup response and portal state.
		$goodReq = \Mockery::mock( \WP_REST_Request::class );
		$goodReq->shouldReceive( 'get_json_params' )->andReturn(
			array(
				'pathway'                => 'expeditions',
				'firstName'              => 'Alex',
				'lastName'               => 'Walker',
				'email'                  => 'limits@example.org',
				'holdsAdultRole'         => true,
				'scoutsMembershipNumber' => '998877',
				'maxPracticeEvents'      => 2,
				'maxQualifierEvents'     => 1,
				'maxTotalEvents'         => 3,
			)
		);
		$goodRes = $controller->signup( $goodReq );
		$this->assertInstanceOf( \WP_REST_Response::class, $goodRes );
		$this->assertSame( 200, $goodRes->get_status() );
		$this->assertSame( 2, $capturedVolunteerData['max_practice_events'] );
		$this->assertSame( 1, $capturedVolunteerData['max_qualifier_events'] );
		$this->assertSame( 3, $capturedVolunteerData['max_total_events'] );

		$goodData = $goodRes->get_data();
		$this->assertSame( 2, $goodData['profile']['maxPracticeEvents'] );
		$this->assertSame( 1, $goodData['profile']['maxQualifierEvents'] );
		$this->assertSame( 3, $goodData['profile']['maxTotalEvents'] );

		$token    = $magic->generate( 77, 'limits@example.org' );
		$stateReq = new \WP_REST_Request( 'GET', '/ems/v1/volunteers/portal-state' );
		$stateReq->set_param( 'token', $token );
		$stateRes = $controller->get_portal_state( $stateReq );
		$this->assertInstanceOf( \WP_REST_Response::class, $stateRes );
		$stateData = $stateRes->get_data();
		$this->assertSame( 2, $stateData['profile']['maxPracticeEvents'] );
		$this->assertSame( 1, $stateData['profile']['maxQualifierEvents'] );
		$this->assertSame( 3, $stateData['profile']['maxTotalEvents'] );

		// NotificationsModule surfaces Event Limit Preferences in emails.
		$bodies = array();
		Functions\when( 'wp_mail' )->alias( function ( $to, $subject, $message ) use ( &$bodies ) {
			$bodies[] = $message;
			return true;
		} );
		( new NotificationsModule() )->on_volunteer_signup(
			array(
				'volunteer_id'         => 77,
				'is_new'               => true,
				'email'                => 'limits@example.org',
				'first_name'           => 'Alex',
				'last_name'            => 'Walker',
				'pathway'              => 'expeditions',
				'max_practice_events'  => 2,
				'max_qualifier_events' => 1,
				'max_total_events'     => 3,
				'availability'         => array(),
			)
		);
		$this->assertCount( 2, $bodies );
		$this->assertStringContainsString( 'Max Practice:</strong> 2', $bodies[0] );
		$this->assertStringContainsString( 'Max Qualifier:</strong> 1', $bodies[0] );
		$this->assertStringContainsString( 'Max Total:</strong> 3', $bodies[0] );
	}

	public function test_portal_settings_endpoints_validate_and_persist_non_event_roles_and_admin_email(): void {
		$storedOptions = array();
		Functions\when( 'get_option' )->alias( function ( $opt, $default = false ) use ( &$storedOptions ) {
			return array_key_exists( $opt, $storedOptions ) ? $storedOptions[ $opt ] : $default;
		} );
		Functions\when( 'update_option' )->alias( function ( $opt, $val ) use ( &$storedOptions ) {
			$storedOptions[ $opt ] = $val;
			return true;
		} );

		$controller = new Volunteer_Controller(
			\Mockery::mock( Volunteer_Repository::class ),
			$this->createMock( Expedition_Repository::class )
		);

		$getReq = new \WP_REST_Request( 'GET', '/ems/v1/volunteers/settings' );
		$getRes = $controller->get_portal_settings( $getReq );
		$this->assertInstanceOf( \WP_REST_Response::class, $getRes );
		$this->assertSame( 200, $getRes->get_status() );
		$getData = $getRes->get_data();
		$this->assertNotEmpty( $getData['nonEventRoles'] );
		$this->assertNotEmpty( $getData['defaultRoles'] );
		$this->assertSame( Volunteer_Constants::DEFAULT_ADMIN_EMAIL, $getData['adminEmail'] );

		// Reject invalid email.
		$badEmailReq = \Mockery::mock( \WP_REST_Request::class );
		$badEmailReq->shouldReceive( 'get_json_params' )->andReturn( array(
			'adminEmail'    => 'not-an-email',
			'nonEventRoles' => array(),
		) );
		$badEmailRes = $controller->save_portal_settings( $badEmailReq );
		$this->assertInstanceOf( \WP_Error::class, $badEmailRes );
		$this->assertSame( 'ems_invalid_admin_email', $badEmailRes->get_error_code() );

		// Reject invalid role URL.
		$badUrlReq = \Mockery::mock( \WP_REST_Request::class );
		$badUrlReq->shouldReceive( 'get_json_params' )->andReturn( array(
			'adminEmail'    => 'coord@example.org',
			'nonEventRoles' => array(
				array(
					'slug'        => 'kit_support',
					'label'       => 'Kit Support',
					'description' => 'Help with kit',
					'infoUrl'     => 'javascript:alert(1)',
					'enabled'     => true,
				),
			),
		) );
		$badUrlRes = $controller->save_portal_settings( $badUrlReq );
		$this->assertInstanceOf( \WP_Error::class, $badUrlRes );
		$this->assertSame( 'ems_invalid_non_event_roles', $badUrlRes->get_error_code() );

		// Valid payload persists options and returns updated state.
		$goodReq = \Mockery::mock( \WP_REST_Request::class );
		$goodReq->shouldReceive( 'get_json_params' )->andReturn( array(
			'adminEmail'    => 'Volunteers@Example.org',
			'nonEventRoles' => array(
				array(
					'slug'        => 'kit_support',
					'label'       => 'Kit Support',
					'description' => 'Maintain shared tents and stoves.',
					'infoUrl'     => 'https://example.org/roles/kit',
					'enabled'     => true,
				),
				array(
					'slug'        => 'legacy_role',
					'label'       => 'Legacy Role',
					'description' => 'Archived role',
					'infoUrl'     => '',
					'enabled'     => false,
				),
			),
		) );
		$goodRes = $controller->save_portal_settings( $goodReq );
		$this->assertInstanceOf( \WP_REST_Response::class, $goodRes );
		$this->assertSame( 200, $goodRes->get_status() );
		$this->assertSame( 'volunteers@example.org', $storedOptions[ Volunteer_Constants::OPTION_ADMIN_EMAIL ] );
		$this->assertCount( 2, $storedOptions[ Volunteer_Constants::OPTION_NON_EVENT_ROLES ] );
		$this->assertSame( 'https://example.org/roles/kit', $storedOptions[ Volunteer_Constants::OPTION_NON_EVENT_ROLES ][0]['info_url'] );
		$this->assertFalse( $storedOptions[ Volunteer_Constants::OPTION_NON_EVENT_ROLES ][1]['enabled'] );
	}

	public function test_volunteer_portal_assets_keep_elementor_isolation_and_non_mandatory_permits_copy(): void {
		$pluginRoot     = dirname( __DIR__, 4 );
		$complianceFile = $pluginRoot . '/resources/js/volunteer-portal/ComplianceForm.tsx';
		$cssFile        = $pluginRoot . '/resources/css/ems-portal.css';

		$this->assertFileExists( $complianceFile );
		$this->assertFileExists( $cssFile );

		$complianceSrc = (string) file_get_contents( $complianceFile );
		$this->assertStringContainsString( 'Permits and qualifications are not mandatory at all to volunteer', $complianceSrc );
		$this->assertStringContainsString( 'operational planning and matching you to suitable roles', $complianceSrc );
		$this->assertDoesNotMatchRegularExpression( '/working\s+towards?/i', $complianceSrc );

		$cssSrc = (string) file_get_contents( $cssFile );
		$this->assertStringContainsString( '.ems-volunteer-root .ems-vp-section-note', $cssSrc );
		$this->assertStringContainsString( '.ems-volunteer-root .ems-vp-filter-actions', $cssSrc );
		$this->assertStringContainsString( '.ems-volunteer-root .ems-vp-submit-row', $cssSrc );
		$this->assertStringContainsString( '.ems-volunteer-root .ems-vp-toggle-group', $cssSrc );
		$this->assertStringContainsString( '.ems-volunteer-root .ems-vp-badge-stage--training', $cssSrc );
		$this->assertStringContainsString( '.ems-volunteer-root .ems-vp-badge-stage--practice', $cssSrc );
		$this->assertStringContainsString( '.ems-volunteer-root .ems-vp-badge-stage--qualifier', $cssSrc );
		$this->assertStringContainsString( '.ems-volunteer-root .ems-vp-collapsed-summary', $cssSrc );
		$this->assertStringContainsString( '.ems-volunteer-root .ems-vp-availability-groups', $cssSrc );
		$this->assertStringContainsString( '.ems-volunteer-root .ems-vp-section-body', $cssSrc );

		$matrixFile = $pluginRoot . '/resources/js/volunteer-portal/AvailabilityMatrix.tsx';
		$this->assertFileExists( $matrixFile );
		$matrixSrc = (string) file_get_contents( $matrixFile );
		$expPos    = strpos( $matrixSrc, 'id="ems-vp-expeditions-section"' );
		$trnPos    = strpos( $matrixSrc, 'id="ems-vp-training-section"' );
		$this->assertNotFalse( $expPos );
		$this->assertNotFalse( $trnPos );
		$this->assertLessThan( $trnPos, $expPos, 'Expeditions section must appear before Training section.' );
		$this->assertStringContainsString( 'Hide expeditions', $matrixSrc );
		$this->assertStringContainsString( 'Hide training', $matrixSrc );
		$this->assertStringContainsString( '.ems-volunteer-root .ems-vp-scope-banner', $cssSrc );
	}

	public function test_excluded_events_are_omitted_and_scope_query_filters_public_events(): void {
		$expRepo = $this->createMock( Expedition_Repository::class );
		$expRepo->method( 'list_all_chronological' )->willReturn(
			array(
				array(
					'ID'                                 => 201,
					'post_title'                         => 'Pentland Silver Practice',
					'ems_event_code'                     => 'SP-PNT',
					'ems_type'                           => 'practice',
					'ems_level'                          => 'silver',
					'ems_transport'                      => 'hillwalking',
					'ems_start_date'                     => '2027-05-08',
					'ems_end_date'                       => '2027-05-09',
					'ems_status'                         => 'active',
					'_ems_exclude_from_volunteer_portal' => '0',
					'ems_volunteer_scopes'               => 'Pentland, Hillwalking',
				),
				array(
					'ID'                                 => 202,
					'post_title'                         => 'Lothian Gold Qualifier',
					'ems_event_code'                     => 'GQ-LOT',
					'ems_type'                           => 'qualifying',
					'ems_level'                          => 'gold',
					'ems_transport'                      => 'hillwalking',
					'ems_start_date'                     => '2027-06-12',
					'ems_end_date'                       => '2027-06-14',
					'ems_status'                         => 'active',
					'_ems_exclude_from_volunteer_portal' => '0',
					'ems_volunteer_scopes'               => 'lothian',
				),
				array(
					'ID'                                 => 203,
					'post_title'                         => 'Internal Kit Check',
					'ems_event_code'                     => 'INT-01',
					'ems_type'                           => 'training',
					'ems_level'                          => 'bronze',
					'ems_transport'                      => 'hillwalking',
					'ems_start_date'                     => '2027-04-10',
					'ems_end_date'                       => '2027-04-10',
					'ems_status'                         => 'active',
					'_ems_exclude_from_volunteer_portal' => '1',
					'ems_volunteer_scopes'               => 'pentland',
				),
			)
		);

		$repo       = $this->createMock( Volunteer_Repository::class );
		$controller = new Volunteer_Controller( $repo, $expRepo, new Volunteer_Magic_Link() );

		// Unscoped request returns non-excluded events with normalized scopes.
		$allReq = \Mockery::mock( \WP_REST_Request::class );
		$allReq->shouldReceive( 'get_param' )->with( 'scope' )->andReturn( '' );
		$allRes = $controller->get_public_events( $allReq );
		$this->assertInstanceOf( \WP_REST_Response::class, $allRes );
		$allData = $allRes->get_data();
		$this->assertCount( 2, $allData['events'] );
		$this->assertSame( array( 201, 202 ), array_column( $allData['events'], 'id' ) );
		$this->assertSame( array( 'pentland', 'hillwalking' ), $allData['events'][0]['scopes'] );

		// Scoped request (?scope=pentland) returns only matching non-excluded events.
		$scopedReq = \Mockery::mock( \WP_REST_Request::class );
		$scopedReq->shouldReceive( 'get_param' )->with( 'scope' )->andReturn( '  Pentland ' );
		$scopedRes = $controller->get_public_events( $scopedReq );
		$this->assertInstanceOf( \WP_REST_Response::class, $scopedRes );
		$scopedData = $scopedRes->get_data();
		$this->assertCount( 1, $scopedData['events'] );
		$this->assertSame( 201, $scopedData['events'][0]['id'] );

		// Portal state also omits excluded events while returning all non-excluded events.
		$stateReq = \Mockery::mock( \WP_REST_Request::class );
		$stateReq->shouldReceive( 'get_param' )->with( 'token' )->andReturn( '' );
		$stateRes = $controller->get_portal_state( $stateReq );
		$this->assertInstanceOf( \WP_REST_Response::class, $stateRes );
		$stateData = $stateRes->get_data();
		$this->assertSame( array( 201, 202 ), array_column( $stateData['events'], 'id' ) );
	}

	public function test_signup_saves_other_details_without_other_checkbox_and_formats_notification(): void {
		$capturedSave = null;

		$repo = \Mockery::mock( Volunteer_Repository::class );
		$repo->shouldReceive( 'save_volunteer' )->once()->andReturnUsing( function ( $data ) use ( &$capturedSave ) {
			$capturedSave = $data;
			return array(
				'id'         => 77,
				'email'      => $data['email'],
				'first_name' => 'Sam',
				'last_name'  => 'Taylor',
				'is_new'     => true,
			);
		} );
		$repo->shouldReceive( 'save_portal_availability' )->zeroOrMoreTimes();

		Actions\expectDone( 'ems.volunteer.signup_submitted' )->once();

		$controller = new Volunteer_Controller( $repo, \Mockery::mock( Expedition_Repository::class ) );
		$req        = \Mockery::mock( \WP_REST_Request::class );
		$req->shouldReceive( 'get_json_params' )->andReturn( array(
			'pathway'                => 'non_event',
			'firstName'              => 'Sam',
			'lastName'               => 'Taylor',
			'email'                  => 'sam.taylor@example.org',
			'holdsAdultRole'         => false,
			'holdsScoutsPvg'         => 'yes',
			'permitsQualifications'  => array(),
			'permitsOtherDetails'    => 'REC Outdoor First Aid 16hr, expires Oct 2027',
			'nonEventRoles'          => array( 'equipment_kit_support' ),
			'availability'           => array(),
		) );

		$res = $controller->signup( $req );
		$this->assertInstanceOf( \WP_REST_Response::class, $res );
		$this->assertSame( array(), $capturedSave['permits_qualifications']['slugs'] );
		$this->assertSame( 'REC Outdoor First Aid 16hr, expires Oct 2027', $capturedSave['permits_qualifications']['other_details'] );

		$notifications = new \EMS\Modules\Notifications\NotificationsModule();
		$method        = new \ReflectionMethod( $notifications, 'format_volunteer_compliance_html' );
		$method->setAccessible( true );
		$html = $method->invoke(
			$notifications,
			array(
				'holds_adult_role'       => false,
				'holds_scouts_pvg'       => 'yes',
				'permits_qualifications' => $capturedSave['permits_qualifications'],
			)
		);
		$this->assertStringContainsString( 'REC Outdoor First Aid 16hr, expires Oct 2027', $html );
	}
}
