<?php
namespace EMS;

use EMS\Admin\Admin_Page;
use EMS\Admin\Diagnostic_Panel;
use EMS\Admin\Settings_Page;
use EMS\Core\CPT_Registry;
use EMS\Core\Table_Installer;
use EMS\Integrations\Drivers\Live_Driver;
use EMS\Integrations\Drivers\Mock_Driver;
use EMS\Integrations\OSM_API_Client;
use EMS\Integrations\OSM_Parser;
use EMS\Integrations\Rate_Limiter;
use EMS\Integrations\TutorLMS_Client;

class Plugin {
	private CPT_Registry $cpt_registry;
	private \EMS\Core\Module_Registry $module_registry;
	private \EMS\Core\Backup_Manager $backup_manager;
	private static bool $is_access_denied = false;

	public function __construct() {
		\EMS\Core\Legacy_Aliases::register_aliases();
		$this->cpt_registry    = new CPT_Registry();
		$this->module_registry = new \EMS\Core\Module_Registry();
		$this->backup_manager  = new \EMS\Core\Backup_Manager();
		$this->module_registry->register_module( new \EMS\Modules\Signups\SignupsModule() );
		$this->module_registry->register_module( new \EMS\Modules\Expeditions\ExpeditionsModule() );
		$this->module_registry->register_module( new \EMS\Modules\Volunteers\VolunteersModule() );
		$this->module_registry->register_module( new \EMS\Modules\LeaderDashboard\LeaderDashboardModule() );
		$this->module_registry->register_module( new \EMS\Modules\Portal\PortalModule() );
		$this->module_registry->register_module( new \EMS\Modules\Notifications\NotificationsModule() );
		$this->module_registry->register_module( new \EMS\Modules\RouteEngine\RouteEngineModule() );
		foreach ( $this->module_registry->get_modules() as $module ) {
			if ( $module instanceof \EMS\Contracts\BackupContributorInterface ) {
				$this->backup_manager->register_contributor( $module );
			}
		}
		$this->init_hooks();
		$this->module_registry->boot_all();
		add_shortcode( 'ems-volunteer-signup', array( $this, 'render_volunteer_signup_shortcode' ) );
		add_shortcode( 'ems-volunteer-portal', array( $this, 'render_volunteer_portal_shortcode' ) );
		add_shortcode( 'ems-portal', array( $this, 'render_portal_shortcode' ) );
		add_shortcode( 'ems-leader-dashboard', array( $this, 'render_leader_dashboard_shortcode' ) );
		add_shortcode( 'ems_signup_banner', array( $this, 'render_signup_banner_shortcode' ) );
	}

	private function init_hooks(): void {
		add_action( 'init', array( $this->cpt_registry, 'register' ) );
		add_action( 'init', array( $this, 'disable_emoji_cdn' ) );
		add_action( 'admin_bar_menu', array( $this, 'register_admin_bar_menu' ), 45 );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_and_enqueue_frontend_assets' ) );
		add_action( 'template_redirect', array( $this, 'send_portal_nocache_headers' ) );
		add_action( 'init', array( new \EMS\Core\Role_Manager(), 'register_roles' ) );
		add_action( 'ems_daily_log_cleanup', array( '\\EMS\\Core\\Log_Rotator', 'purge_old_logs' ) );

		add_action( 'wp_login', function( $user_login, $user ) {
			$u_id = ( $user instanceof \WP_User ) ? $user->ID : null;
			if ( $u_id ) {
				update_user_meta( (int) $u_id, 'ems_last_login_at', current_time( 'mysql' ) );
			}
			\EMS\Core\Audit_Logger::log( 'login_success', null, $u_id );
		}, 10, 2 );

		add_action( 'after_password_reset', function( $user ) {
			( new \EMS\Data\Unit_Repository() )->handle_leader_password_reset_redirect( $user );
		}, 10, 1 );

		add_filter( 'login_redirect', function( $redirect_to, $requested_redirect_to, $user ) {
			return ( new \EMS\Data\Unit_Repository() )->filter_leader_login_redirect(
				(string) $redirect_to,
				(string) $requested_redirect_to,
				$user
			);
		}, 10, 3 );

		add_filter( 'wp_redirect', function( $location, $status ) {
			return ( new \EMS\Data\Unit_Repository() )->filter_leader_wp_redirect(
				(string) $location,
				(int) $status
			);
		}, 10, 2 );

		add_action( 'admin_init', function() {
			( new \EMS\Data\Unit_Repository() )->maybe_redirect_leader_from_admin();
		}, 1 );
		add_action( 'template_redirect', array( $this, 'restrict_signup_page_access' ) );

		add_action( 'wp_login_failed', function( $username ) {
			\EMS\Core\Audit_Logger::log( 'login_failure' );
		} );

		static $logout_user_id = 0;

		add_action( 'clear_auth_cookie', function() use ( &$logout_user_id ) {
			$logout_user_id = get_current_user_id();
		} );

		add_action( 'wp_logout', function() use ( &$logout_user_id ) {
			\EMS\Core\Audit_Logger::log( 'logout', null, $logout_user_id ?: null );
			$logout_user_id = 0;
		} );

		add_filter( 'logout_redirect', array( $this, 'add_logout_param_to_redirect' ), 10, 3 );
		add_action( 'wp_head', array( $this, 'clear_session_cache_on_logout_landing' ) );
		add_action( 'login_head', array( $this, 'clear_session_cache_on_logout_landing' ) );

		$admin_page       = new Admin_Page( new Diagnostic_Panel() );
		$unit_leader_page = new \EMS\Modules\LeaderDashboard\Unit_Leader_Page();
		$settings_page    = new Settings_Page();

		$menu_manager = new \EMS\Admin\Menu_Manager(
			$admin_page,
			$unit_leader_page,
			$settings_page
		);
		$menu_manager->init();

		$api_mode   = get_option( 'ems_api_mode', 'mock' );
		$driver     = ( $api_mode === 'live' ) ? new Live_Driver() : new Mock_Driver();
		$osm_client = new OSM_API_Client( $driver, new OSM_Parser(), new Rate_Limiter( 10, 1.0 ) );

		new \EMS\Integrations\OIDC_Login_Handler(
			$osm_client,
			new OSM_Parser(),
			new \EMS\Data\OSM_Explorer_Repository()
		);

		$fluent_sync = new \EMS\Integrations\Fluent_Forms_Sync();
		$fluent_sync->init_hooks();

		new \EMS\Core\Access_Control_Guard();

		// REST API (core admin controllers; domain module routes are registered by Module_Registry)
		add_action(
			'rest_api_init',
			function () use ( $osm_client ) {
				$sync_preview_controller = new \EMS\Admin\Sync_Preview_Controller( $osm_client );
				$sync_preview_controller->register_routes();

				$audit_controller = new \EMS\Admin\Audit_Log_Controller();
				$audit_controller->register_routes();

				register_rest_route(
					'ems/v1',
					'/sync-status',
					array(
						'methods'             => 'GET',
						'callback'            => function () {
							$status = get_transient( 'ems_sync_status' ) ?: array( 'state' => 'idle' );
							$result = get_transient( 'ems_last_sync_result' ) ?: array();
							$state  = $status['state'] ?? 'idle';
							return rest_ensure_response(
								array(
									'state'            => $state,
									'queued_at'        => $status['queued_at'] ?? null,
									'started_at'       => $status['started_at'] ?? null,
									'completed_at'     => $status['completed_at'] ?? null,
									'members_upserted'    => $state === 'running'
										? (int) ( $status['members_upserted'] ?? 0 )
										: (int) ( $result['members_upserted'] ?? 0 ),
									'members_failed'      => (int) ( $result['members_failed'] ?? 0 ),
									'new_explorers_count' => $state === 'running'
										? (int) ( $status['new_explorers_count'] ?? 0 )
										: count( (array) ( $result['new_explorers'] ?? array() ) ),
									'events_upserted'  => $state === 'running'
										? (int) ( $status['events_upserted'] ?? 0 )
										: (int) ( $result['events_upserted'] ?? 0 ),
									'events_failed'    => (int) ( $result['events_failed'] ?? 0 ),
									'error_count'      => count( $result['errors'] ?? array() ),
								)
							);
						},
						'permission_callback' => function () {
							return current_user_can( 'manage_options' );
						},
					)
				);
			}
		);

		// Settings page "Fetch sections from OSM" handler — mock mode only for now (live deferred to 1.10 OAuth callback)
		add_action(
			'admin_post_ems_fetch_sections',
			function () {
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_safe_redirect( admin_url( 'admin.php?page=ems-units-sync&tab=sections&error=forbidden' ) );
					exit;
				}
				check_admin_referer( 'ems_fetch_sections' );

				$api_mode = get_option( 'ems_api_mode', 'mock' );
				$parser   = new OSM_Parser();

				if ( in_array( $api_mode, array( 'live', 'live-auth-only', 'live-limited' ), true ) ) {
					$handler = new \EMS\Admin\OSM_Sync_Auth_Handler();
					$handler->initiate(
						function ( string $token ) use ( $parser ) {
							$driver     = new Live_Driver();
							$osm_client = new OSM_API_Client( $driver, $parser, new Rate_Limiter( 500, 0.1 ) );
							$osm_client->set_access_token( $token );
							$payload = $osm_client->get_data_payload();
							set_transient( 'ems_available_sections', $parser->parse_section_names( $payload ), HOUR_IN_SECONDS );
							wp_safe_redirect( admin_url( 'admin.php?page=ems-units-sync&tab=sections&fetched=1' ) );
						},
						'fetch_sections'
					);
				} else {
					$driver     = new Mock_Driver();
					$osm_client = new OSM_API_Client( $driver, $parser, new Rate_Limiter( 10, 1.0 ) );
					$payload    = $osm_client->get_data_payload();
					set_transient( 'ems_available_sections', $parser->parse_section_names( $payload ), HOUR_IN_SECONDS );
					wp_safe_redirect( admin_url( 'admin.php?page=ems-units-sync&tab=sections&fetched=1' ) );
				}
				exit;
			}
		);

		// OSM Pushback authentication handler
		add_action(
			'admin_post_ems_pushback_auth',
			function () {
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_safe_redirect( admin_url( 'admin.php?page=ems-units-sync&tab=pushback&error=forbidden' ) );
					exit;
				}
				check_admin_referer( 'ems_pushback_auth' );
				( new \EMS\Admin\OSM_Sync_Auth_Handler() )->initiate( null, 'pushback' );
				exit;
			}
		);

		// OSM Reference page "Sync from OSM" form handler
		add_action(
			'admin_post_ems_sync_osm',
			function () {
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_safe_redirect( admin_url( 'admin.php?page=ems-units-sync&error=forbidden' ) );
					exit;
				}
				check_admin_referer( 'ems_sync_osm' );

				$api_mode = get_option( 'ems_api_mode', 'mock' );

				if ( in_array( $api_mode, array( 'live', 'live-auth-only', 'live-limited' ), true ) ) {
					( new \EMS\Admin\OSM_Sync_Auth_Handler() )->initiate(
						function ( string $token ) use ( $api_mode ) {
							$parser     = new OSM_Parser();
							$driver     = new Live_Driver();
							$osm_client = new OSM_API_Client( $driver, $parser, new Rate_Limiter( 500, 0.1 ) );
							$osm_client->set_access_token( $token );
							$payload          = $osm_client->get_data_payload();
							$section_ids      = $parser->parse_section_ids( $payload );
							$managed_sections = (array) get_option( 'ems_managed_sections', array() );
							$managed_ids      = array_map( 'intval', array_keys( $managed_sections ) );
							$all_ids          = array_unique( array_merge( $section_ids, $managed_ids ) );
							$member_limit     = ( $api_mode === 'live-limited' ) ? max( 1, (int) get_option( 'ems_sync_limit', 5 ) ) : 0;
							$sync_ids         = ( $api_mode === 'live-limited' ) ? array_slice( $managed_ids ?: $all_ids, 0, 1 ) : ( $managed_ids ?: $all_ids );
							$encrypted_token = \EMS\Core\Encryption::encrypt( $token );
							set_transient(
								'ems_pending_sync_job',
								array(
									'token'        => $encrypted_token !== false ? $encrypted_token : $token,
									'token_enc'    => $encrypted_token !== false,
									'payload'      => $payload,
									'sync_ids'     => $sync_ids,
									'api_mode'     => $api_mode,
									'member_limit' => $member_limit,
								),
								5 * MINUTE_IN_SECONDS
							);
							set_transient(
								'ems_sync_status',
								array(
									'state'     => 'queued',
									'queued_at' => time(),
								),
								HOUR_IN_SECONDS
							);
							wp_schedule_single_event( time(), 'ems_run_osm_sync' );
							spawn_cron();
							wp_safe_redirect( admin_url( 'admin.php?page=ems-units-sync&sync=running' ) );
						}
					);
				} else {
					$parser     = new OSM_Parser();
					$driver     = new Mock_Driver();
					$logger     = new \EMS\Integrations\OSM_Sync_Logger();
					$osm_client = new OSM_API_Client( $driver, $parser, new Rate_Limiter( 10, 1.0 ), $logger );

					$payload     = $osm_client->get_data_payload();
					$section_ids = $parser->parse_section_ids( $payload );

					set_transient( 'ems_last_payload_dump', $payload, HOUR_IN_SECONDS );
					set_transient( 'ems_available_sections', $parser->parse_section_names( $payload ), HOUR_IN_SECONDS );

					$managed_sections = (array) get_option( 'ems_managed_sections', array() );
					$managed_ids      = array_map( 'intval', array_keys( $managed_sections ) );
					$all_ids          = array_unique( array_merge( $section_ids, $managed_ids ) );

					delete_transient( 'ems_sync_status' );

					( new \EMS\Integrations\OSM_Reference_Sync( $osm_client, $parser ) )
					->sync( $all_ids, $payload, $api_mode, 0, $logger );

					wp_safe_redirect( admin_url( 'admin.php?page=ems-units-sync&sync=success' ) );
				}
				exit;
			}
		);

		// OSM OAuth Callback — stores job, redirects immediately, cron runs sync
		add_action(
			'admin_post_ems_osm_callback',
			function () {
				$handler = new \EMS\Admin\OSM_Sync_Auth_Handler();
				$handler->handle_callback(
					function ( string $token, string $mode = 'sync' ) {
						if ( $mode === 'pushback' ) {
							return;
						}
						if ( $mode === 'fetch_sections' ) {
							$parser     = new OSM_Parser();
							$driver     = new Live_Driver();
							$osm_client = new OSM_API_Client( $driver, $parser, new Rate_Limiter( 500, 0.1 ) );
							$osm_client->set_access_token( $token );
							try {
								$payload = $osm_client->get_data_payload();
								set_transient( 'ems_available_sections', $parser->parse_section_names( $payload ), HOUR_IN_SECONDS );
							} catch ( \Exception $e ) {
								error_log( '[EMS] Fetch sections callback failed: ' . $e->getMessage() );
							}
							return;
						}
						$api_mode   = get_option( 'ems_api_mode', 'mock' );
						$parser     = new OSM_Parser();
						$driver     = new Live_Driver();
						$osm_client = new OSM_API_Client( $driver, $parser, new Rate_Limiter( 500, 0.1 ) );
						$osm_client->set_access_token( $token );

						try {
								$payload = $osm_client->get_data_payload();
						} catch ( \EMS\Integrations\Exceptions\Api_Response_Exception $e ) {
							error_log( '[EMS] getDataPayload failed: ' . $e->getMessage() );
							wp_safe_redirect( admin_url( 'admin.php?page=ems-units-sync&error=payload_failed&error_msg=' . rawurlencode( substr( $e->getMessage(), 0, 100 ) ) ) );
							return;
						} catch ( \EMS\Integrations\Exceptions\Api_Blocked_Exception $e ) {
							update_option( 'ems_api_blocked', true );
							wp_safe_redirect( admin_url( 'admin.php?page=ems-units-sync&error=api_blocked' ) );
							return;
						}

						set_transient( 'ems_last_payload_dump', $payload, HOUR_IN_SECONDS );
						set_transient( 'ems_available_sections', $parser->parse_section_names( $payload ), HOUR_IN_SECONDS );

						if ( $api_mode === 'live-auth-only' ) {
							( new \EMS\Integrations\OSM_Sync_Logger() )->persist();
							wp_safe_redirect( admin_url( 'admin.php?page=ems-units-sync&sync=auth_only' ) );
							return;
						}

						$section_ids      = $parser->parse_section_ids( $payload );
						$managed_sections = (array) get_option( 'ems_managed_sections', array() );
						$managed_ids      = array_map( 'intval', array_keys( $managed_sections ) );
						$all_ids          = array_unique( array_merge( $section_ids, $managed_ids ) );

						$member_limit = ( $api_mode === 'live-limited' )
						? max( 1, (int) get_option( 'ems_sync_limit', 5 ) )
						: 0;

						$sync_ids = ( $api_mode === 'live-limited' )
						? array_slice( $managed_ids ?: $all_ids, 0, 1 )
						: ( $managed_ids ?: $all_ids );

						$encrypted_token = \EMS\Core\Encryption::encrypt( $token );
						set_transient(
							'ems_pending_sync_job',
							array(
								'token'        => $encrypted_token !== false ? $encrypted_token : $token,
								'token_enc'    => $encrypted_token !== false,
								'payload'      => $payload,
								'sync_ids'     => $sync_ids,
								'api_mode'     => $api_mode,
								'member_limit' => $member_limit,
							),
							5 * MINUTE_IN_SECONDS
						);

						set_transient(
							'ems_sync_status',
							array(
								'state'     => 'queued',
								'queued_at' => time(),
							),
							HOUR_IN_SECONDS
						);

						wp_schedule_single_event( time(), 'ems_run_osm_sync' );
						spawn_cron();

						wp_safe_redirect( admin_url( 'admin.php?page=ems-units-sync&sync=running' ) );
					}
				);
			}
		);

		// Background cron: run the actual sync job
		add_action(
			'ems_run_osm_sync',
			function () {
				$job = get_transient( 'ems_pending_sync_job' );
				if ( empty( $job ) ) {
					return;
				}
				delete_transient( 'ems_pending_sync_job' );

				set_transient(
					'ems_sync_status',
					array(
						'state'      => 'running',
						'started_at' => gmdate( 'c' ),
					),
					HOUR_IN_SECONDS
				);

				$parser     = new OSM_Parser();
				$driver     = new Live_Driver();
				$logger     = new \EMS\Integrations\OSM_Sync_Logger();
				$osm_client = new OSM_API_Client( $driver, $parser, new Rate_Limiter( 500, 0.1 ), $logger );
				$job_token = (string) ( $job['token'] ?? '' );
				if ( ! empty( $job['token_enc'] ) && $job_token !== '' ) {
					$decrypted = \EMS\Core\Encryption::decrypt( $job_token );
					$job_token = $decrypted !== false ? $decrypted : '';
				}
				$osm_client->set_access_token( $job_token );

				\EMS\Core\Audit_Logger::log( 'sync_start' );

				$result = ( new \EMS\Integrations\OSM_Reference_Sync( $osm_client, $parser ) )
				->sync( $job['sync_ids'], $job['payload'], $job['api_mode'], $job['member_limit'], $logger );

				if ( ! empty( $result->errors ) ) {
					\EMS\Core\Audit_Logger::log( 'sync_failure' );
				} else {
					\EMS\Core\Audit_Logger::log( 'sync_success' );
				}

				delete_transient( 'ems_sync_status' );
			}
		);

		// Cancel a stuck/queued sync
		add_action(
			'admin_post_ems_cancel_sync',
			function () {
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_die( 'Forbidden' );
				}
				check_admin_referer( 'ems_cancel_sync' );
				delete_transient( 'ems_sync_status' );
				delete_transient( 'ems_pending_sync_job' );
				wp_safe_redirect( admin_url( 'admin.php?page=ems-units-sync' ) );
				exit;
			}
		);

		// Clear API blocked flag
		add_action(
			'admin_post_ems_clear_api_block',
			function () {
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_die( 'Forbidden' );
				}
				check_admin_referer( 'ems_clear_api_block' );
				delete_option( 'ems_api_blocked' );
				wp_safe_redirect( admin_url( 'admin.php?page=ems-units-sync&block_cleared=1' ) );
				exit;
			}
		);

		// Purge OSM reference data
		add_action(
			'admin_post_ems_purge_osm_data',
			function () {
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_die( 'Forbidden' );
				}
				check_admin_referer( 'ems_purge_osm_data' );

				if ( empty( $_POST['ems_purge_phrase'] ) || sanitize_text_field( wp_unslash( $_POST['ems_purge_phrase'] ) ) !== 'PURGE SYSTEM' ) {
					wp_die( 'Error: Invalid confirmation phrase.' );
				}

				global $wpdb;
				$tables = array(
					'ems_team_members',
					'ems_volunteer_availability',
					'ems_route_submissions',
					'ems_osm_explorers',
					'ems_osm_events',
					'ems_osm_event_attendance',
					'ems_units',
					'ems_volunteers',
					'ems_participant_signups',
					'ems_expedition_signups',
					'ems_audit_logs',
				);
				foreach ( $tables as $table ) {
					$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}{$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL
				}

				$posts = get_posts(
					array(
						'post_type'   => array( 'team', 'expedition' ),
						'post_status' => 'any',
						'numberposts' => -1,
						'fields'      => 'ids',
					)
				);
				foreach ( $posts as $post_id ) {
					wp_delete_post( $post_id, true );
				}

				delete_transient( 'ems_last_sync_result' );
				delete_transient( 'ems_last_sync_log' );
				delete_transient( 'ems_last_payload_dump' );
				delete_transient( 'ems_available_sections' );
				delete_transient( 'ems_sync_status' );
				delete_transient( 'ems_pending_sync_job' );

				wp_safe_redirect( admin_url( 'admin.php?page=ems-settings&tab=general&purged=1' ) );
				exit;
			}
		);

		// Seed test data
		add_action(
			'admin_post_ems_seed_test_data',
			function () {
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_die( 'Forbidden' );
				}
				check_admin_referer( 'ems_seed_test_data' );

				try {
					$seeder  = new \EMS\Data\Database_Seeder();
					$results = $seeder->seed();

					wp_safe_redirect( admin_url( 'admin.php?page=ems-settings&tab=general&seeded=1&p_count=' . $results['participant_count'] . '&e_count=' . $results['expedition_count'] ) );
					exit;
				} catch ( \Exception $e ) {
					wp_safe_redirect( admin_url( 'admin.php?page=ems-settings&tab=general&seed_error=' . urlencode( $e->getMessage() ) ) );
					exit;
				}
			}
		);

		// Sync log download handler
		add_action(
			'admin_post_ems_download_sync_log',
			function () {
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_die( 'Forbidden' );
				}
				check_admin_referer( 'ems_download_sync_log' );

				$log  = get_transient( 'ems_last_sync_log' );
				$json = wp_json_encode( $log ?? array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
				$name = 'ems-sync-log-' . gmdate( 'Ymd-His' ) . '.json';

				header( 'Content-Type: application/json; charset=utf-8' );
				header( 'Content-Disposition: attachment; filename="' . $name . '"' );
				header( 'Content-Length: ' . strlen( $json ) );
				echo $json; // phpcs:ignore WordPress.Security.EscapeOutput
				exit;
			}
		);

		// Clear cached OSM token on WP logout
		add_action(
			'wp_logout',
			function () {
				( new \EMS\Admin\OSM_Sync_Auth_Handler() )->clear_cached_token();
			}
		);

		// Support for ES Modules in Admin
		add_filter(
			'script_loader_tag',
			function ( $tag, $handle, $src ) {
				if ( str_starts_with( $handle, 'ems-' ) ) {
					return sprintf(
						'<script type="module" src="%s" id="%s-js"></script>',
						esc_url( $src ),
						esc_attr( $handle )
					);
				}
				return $tag;
			},
			10,
			3
		);
	}

	public static function activate(): void {
		( new Table_Installer() )->install();
		( new \EMS\Core\Role_Manager() )->register_roles();
		\EMS\Core\Log_Rotator::register_cron();
		if ( \EMS\Core\Feature_Flags::is_enabled( 'notifications' ) ) {
			\EMS\Modules\Notifications\Services\DeadlineReminderCron::register_cron();
		}
		update_option( 'ems_db_version', EMS_VERSION );
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'ems_db_version' ) !== EMS_VERSION ) {
			( new Table_Installer() )->install();
			( new \EMS\Core\Role_Manager() )->register_roles();
			\EMS\Core\Log_Rotator::register_cron();
			if ( \EMS\Core\Feature_Flags::is_enabled( 'notifications' ) ) {
				\EMS\Modules\Notifications\Services\DeadlineReminderCron::register_cron();
			}
			update_option( 'ems_db_version', EMS_VERSION );
		}
	}

	/**
	 * Returns a cache-busting version string based on file modification time.
	 */
	private function get_asset_version( string $rel_path ): string {
		$file_path = plugin_dir_path( EMS_PLUGIN_FILE ) . ltrim( $rel_path, '/' );
		return file_exists( $file_path ) ? (string) filemtime( $file_path ) : EMS_VERSION;
	}

	/**
	 * Sends no-cache HTTP headers on pages hosting authenticated portal shortcodes.
	 */
	public function send_portal_nocache_headers(): void {
		global $post;
		if ( ! is_a( $post, 'WP_Post' ) ) {
			return;
		}
		if (
			has_shortcode( $post->post_content, 'ems-portal' ) ||
			has_shortcode( $post->post_content, 'ems-volunteer-portal' ) ||
			has_shortcode( $post->post_content, 'ems-leader-dashboard' ) ||
			has_shortcode( $post->post_content, 'ems-lic-dashboard' )
		) {
			if ( function_exists( 'nocache_headers' ) ) {
				nocache_headers();
			}
		}
	}

	public function register_and_enqueue_frontend_assets(): void {
		$css_path            = plugin_dir_url( EMS_PLUGIN_FILE ) . 'assets/js/ems-admin.css';
		$css_ver             = $this->get_asset_version( 'assets/js/ems-admin.css' );
		$portal_css_path     = plugin_dir_url( EMS_PLUGIN_FILE ) . 'assets/js/ems-portal.css';
		$portal_css_ver      = $this->get_asset_version( 'assets/js/ems-portal.css' );
		$volunteer_js            = plugin_dir_url( EMS_PLUGIN_FILE ) . 'assets/js/volunteer-signup.js';
		$volunteer_js_ver        = $this->get_asset_version( 'assets/js/volunteer-signup.js' );
		$volunteer_portal_js     = plugin_dir_url( EMS_PLUGIN_FILE ) . 'assets/js/volunteer-portal.js';
		$volunteer_portal_js_ver = $this->get_asset_version( 'assets/js/volunteer-portal.js' );
		$portal_js           = plugin_dir_url( EMS_PLUGIN_FILE ) . 'assets/js/ems-portal.js';
		$portal_js_ver       = $this->get_asset_version( 'assets/js/ems-portal.js' );
		$leader_dashboard_js = plugin_dir_url( EMS_PLUGIN_FILE ) . 'assets/js/leader-dashboard.js';
		$leader_js_ver       = $this->get_asset_version( 'assets/js/leader-dashboard.js' );

		wp_register_style( 'ems-admin', $css_path, array(), $css_ver );
		wp_register_style( 'ems-portal', $portal_css_path, array(), $portal_css_ver );
		wp_register_script(
			'ems-volunteer-signup',
			$volunteer_js,
			array(),
			$volunteer_js_ver,
			true
		);
		wp_register_script(
			'ems-volunteer-portal',
			$volunteer_portal_js,
			array(),
			$volunteer_portal_js_ver,
			true
		);
		wp_register_script(
			'ems-portal',
			$portal_js,
			array(),
			$portal_js_ver,
			true
		);
		wp_register_script(
			'ems-leader-dashboard',
			$leader_dashboard_js,
			array(),
			$leader_js_ver,
			true
		);

		$fluent_sync_js     = plugin_dir_url( EMS_PLUGIN_FILE ) . 'assets/js/fluent-forms-sync.js';
		$fluent_sync_js_ver = $this->get_asset_version( 'assets/js/fluent-forms-sync.js' );
		wp_register_script(
			'ems-fluent-forms-sync',
			$fluent_sync_js,
			array( 'jquery' ),
			$fluent_sync_js_ver,
			true
		);

		global $post;
		if ( is_a( $post, 'WP_Post' ) ) {
			if ( has_shortcode( $post->post_content, 'ems-volunteer-signup' ) ) {
				wp_enqueue_style( 'ems-portal' );
				wp_enqueue_script( 'ems-volunteer-signup' );
			}
			if ( has_shortcode( $post->post_content, 'ems-volunteer-portal' ) ) {
				wp_enqueue_style( 'ems-portal' );
				wp_enqueue_script( 'ems-volunteer-portal' );
			}
			if ( has_shortcode( $post->post_content, 'ems-portal' ) ) {
				wp_enqueue_style( 'ems-portal' );
				wp_enqueue_script( 'ems-portal' );
			}
			if ( has_shortcode( $post->post_content, 'ems-leader-dashboard' ) ) {
				wp_enqueue_style( 'ems-portal' );
				wp_enqueue_script( 'ems-leader-dashboard' );
			}
		}
	}

	public function render_leader_dashboard_shortcode(): string {
		return \EMS\Core\Shortcode_Boundary::execute( function() {
			if ( function_exists( 'nocache_headers' ) && ! headers_sent() ) {
				nocache_headers();
			}

			if ( ! \EMS\Core\Feature_Flags::is_enabled( 'leader_dashboard' ) && ! \EMS\Core\Feature_Flags::is_enabled( 'leader-dashboard' ) ) {
				return '<div class="ems-error-boundary ems-shortcode-disabled"><p>The leader dashboard is currently disabled or undergoing maintenance.</p></div>';
			}

			wp_enqueue_style( 'ems-portal' );
			wp_enqueue_script( 'ems-leader-dashboard' );

			$current_user  = wp_get_current_user();
			$logged_in     = $current_user->exists();
			$scope_service = new \EMS\Services\LeaderAccessScopeService();
			$scope         = $logged_in ? $scope_service->resolve( (int) $current_user->ID ) : array(
				'is_all'        => false,
				'unit_ids'      => array(),
				'unit_names'    => array(),
				'scope_labels'  => array(),
				'has_any_scope' => false,
			);
			$is_admin      = $logged_in && current_user_can( 'manage_options' );
			$can_access    = $logged_in && (
				current_user_can( 'access_ems_leader_portal' )
				|| $is_admin
				|| ! empty( $scope['has_any_scope'] )
			);

			$teams_visibility = strtolower( trim( (string) get_option( 'ems_leader_teams_visibility', 'hidden' ) ) );
			if ( ! in_array( $teams_visibility, array( 'hidden', 'review', 'confirmed' ), true ) ) {
				$teams_visibility = 'hidden';
			}

			$user_data = array(
				'logged_in'        => $logged_in,
				'display_name'     => $logged_in ? ( $current_user->display_name ?: $current_user->user_email ) : '',
				'can_access'       => $can_access,
				'is_admin'         => $is_admin,
				'is_all_units'     => ! empty( $scope['is_all'] ),
				'scope_labels'     => $scope['scope_labels'],
				'teams_visibility' => $teams_visibility,
			);

			$current_url = home_url( add_query_arg( array(), $GLOBALS['wp']->request ?? '' ) );

			global $wpdb;
			$units = array();
			if ( $can_access && isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'get_results' ) ) {
				$all_units = ( new \EMS\Data\Unit_Repository( $wpdb ) )->list_active_units();

				foreach ( $all_units as $unit ) {
					// Never expose adult leader emails in client-localized HTML payloads.
					unset( $unit['leader_email'], $unit['secondary_leader_emails'] );
					$units[] = $unit;
				}
			}

			$manifest_path = plugin_dir_path( EMS_PLUGIN_FILE ) . 'assets/build-manifest.json';
			$server_build  = '';
			if ( file_exists( $manifest_path ) ) {
				$manifest_raw = file_get_contents( $manifest_path );
				if ( is_string( $manifest_raw ) ) {
					$manifest_data = json_decode( $manifest_raw, true );
					if ( is_array( $manifest_data ) && ! empty( $manifest_data['built_at'] ) && is_string( $manifest_data['built_at'] ) ) {
						$server_build = $manifest_data['built_at'];
					}
				}
			}

			wp_localize_script(
				'ems-leader-dashboard',
				'emsLeaderDashboard',
				array(
					'root_url'   => get_rest_url( null, 'ems/v1' ),
					'nonce'      => wp_create_nonce( 'wp_rest' ),
					'plugin_url' => plugin_dir_url( EMS_PLUGIN_FILE ),
					'login_url'  => wp_login_url( $current_url ),
					'logout_url' => wp_logout_url( $current_url ),
					'user_data'  => $user_data,
					'units'      => $units,
					'build_info' => array(
						'plugin_version' => defined( 'EMS_VERSION' ) ? EMS_VERSION : '',
						'server_build'   => $server_build,
					),
				)
			);

			return '<div id="ems-leader-dashboard-root"></div>';
		}, array(), null, 'ems-leader-dashboard' );
	}

	public function render_volunteer_signup_shortcode(): string {
		return \EMS\Core\Shortcode_Boundary::execute( function() {
			if ( ! \EMS\Core\Feature_Flags::is_enabled( 'volunteers' ) ) {
				return '<div class="ems-volunteer-root"><div class="ems-error-boundary ems-shortcode-disabled"><p>Volunteer signup is currently disabled or undergoing maintenance.</p></div></div>';
			}

			wp_enqueue_style( 'ems-portal' );
			wp_enqueue_script( 'ems-volunteer-signup' );

			$current_user = wp_get_current_user();
			$user_data    = array(
				'logged_in'  => $current_user->exists(),
				'first_name' => $current_user->exists() ? ( $current_user->user_firstname ?: $current_user->display_name ) : '',
				'last_name'  => $current_user->exists() ? $current_user->user_lastname : '',
				'email'      => $current_user->exists() ? $current_user->user_email : '',
				'is_osm'     => $current_user->exists() && ! empty( get_user_meta( $current_user->ID, 'ems_access_type', true ) ),
			);

			// Determine current page URL for redirecting back after login
			$current_url = home_url( add_query_arg( array(), $GLOBALS['wp']->request ?? '' ) );

			wp_localize_script(
				'ems-volunteer-signup',
				'emsVolunteerSignup',
				array(
					'root_url'  => get_rest_url( null, 'ems/v1' ),
					'nonce'     => wp_create_nonce( 'wp_rest' ),
					'login_url' => wp_login_url( $current_url ),
					'user_data' => $user_data,
				)
			);

			return '<div id="ems-volunteer-signup-root" class="ems-volunteer-root"></div>';
		}, array(), null, 'ems-volunteer-signup' );
	}

	public function render_volunteer_portal_shortcode(): string {
		return \EMS\Core\Shortcode_Boundary::execute( function() {
			if ( function_exists( 'nocache_headers' ) && ! headers_sent() ) {
				nocache_headers();
			}

			if ( ! \EMS\Core\Feature_Flags::is_enabled( 'volunteers' ) ) {
				return '<div class="ems-volunteer-root"><div class="ems-error-boundary ems-shortcode-disabled"><p>Volunteer sign-up and the volunteer portal are currently unavailable.</p></div></div>';
			}

			wp_enqueue_style( 'ems-portal' );
			wp_enqueue_script( 'ems-volunteer-portal' );

			$current_user = wp_get_current_user();
			$portal_url   = get_permalink() ?: home_url( add_query_arg( array(), $GLOBALS['wp']->request ?? '' ) );
			$raw_magic_token = $_GET['token'] ?? ( $_GET['ems_volunteer_token'] ?? '' );
			$magic_token     = $raw_magic_token !== ''
				? sanitize_text_field( wp_unslash( (string) $raw_magic_token ) )
				: '';
			$raw_scope       = $_GET['scope'] ?? '';
			$scope_filter    = $raw_scope !== ''
				? sanitize_text_field( wp_unslash( (string) $raw_scope ) )
				: '';

			$raw_roles = get_option( 'ems_volunteer_non_event_roles', array() );
			if ( ! is_array( $raw_roles ) || empty( $raw_roles ) ) {
				$raw_roles = array(
					array(
						'slug'        => 'kit_logistics',
						'label'       => 'Kit & Logistics Support',
						'description' => 'Help prepare, check, and maintain group expedition kit and equipment.',
						'info_url'    => 'https://www.sesscouts.org.uk/expeditions',
						'enabled'     => true,
					),
					array(
						'slug'        => 'transport_driver',
						'label'       => 'Transport / Minibus Driver',
						'description' => 'Support weekend drop-offs, pick-ups, or equipment transport between venues.',
						'info_url'    => 'https://www.sesscouts.org.uk/expeditions',
						'enabled'     => true,
					),
					array(
						'slug'        => 'admin_coordinator',
						'label'       => 'Admin & Parent Communications',
						'description' => 'Assist with pre-event paperwork, route card admin, and participant communications.',
						'info_url'    => 'https://www.sesscouts.org.uk/expeditions',
						'enabled'     => true,
					),
				);
			}

			$non_event_roles = array();
			foreach ( $raw_roles as $role ) {
				if ( ! is_array( $role ) ) {
					continue;
				}
				$enabled = isset( $role['enabled'] ) ? (bool) $role['enabled'] : true;
				if ( ! $enabled ) {
					continue;
				}
				$non_event_roles[] = array(
					'slug'        => sanitize_key( (string) ( $role['slug'] ?? '' ) ),
					'label'       => sanitize_text_field( (string) ( $role['label'] ?? '' ) ),
					'description' => sanitize_text_field( (string) ( $role['description'] ?? '' ) ),
					'infoUrl'     => esc_url_raw( (string) ( $role['infoUrl'] ?? $role['info_url'] ?? '' ) ),
					'enabled'     => true,
				);
			}

			$user_payload = $current_user->exists()
				? array(
					'id'          => (int) $current_user->ID,
					'email'       => (string) $current_user->user_email,
					'firstName'   => (string) ( $current_user->user_firstname ?: $current_user->display_name ),
					'lastName'    => (string) $current_user->user_lastname,
					'displayName' => (string) ( $current_user->display_name ?: $current_user->user_email ),
				)
				: null;

			wp_localize_script(
				'ems-volunteer-portal',
				'emsVolunteerPortal',
				array(
					'restUrl'       => rest_url( 'ems/v1' ),
					'nonce'         => wp_create_nonce( 'wp_rest' ),
					'portalUrl'     => $portal_url,
					'loginUrl'      => wp_login_url( $portal_url ),
					'registerUrl'   => wp_registration_url(),
					'pluginUrl'     => defined( 'EMS_PLUGIN_URL' ) ? EMS_PLUGIN_URL : '',
					'osmLogoUrl'    => site_url( '/wp-content/uploads/2026/02/osm-logo-wo.webp' ),
					'currentUser'   => $user_payload,
					'magicToken'    => $magic_token,
					'scopeFilter'   => $scope_filter,
					'nonEventRoles' => $non_event_roles,
				)
			);

			return '<div id="ems-volunteer-portal-root" class="ems-volunteer-root"></div>';
		}, array(), null, 'ems-volunteer-portal' );
	}

	public function render_portal_shortcode(): string {
		return \EMS\Core\Shortcode_Boundary::execute( function() {
			if ( function_exists( 'nocache_headers' ) && ! headers_sent() ) {
				nocache_headers();
			}

			if ( ! \EMS\Core\Feature_Flags::is_enabled( 'portal' ) ) {
				return '<div class="ems-portal-root"><div class="ems-error-boundary ems-shortcode-disabled"><p>The portal is currently disabled or undergoing maintenance.</p></div></div>';
			}

			wp_enqueue_style( 'ems-portal' );
			wp_enqueue_script( 'ems-portal' );

			$current_user = wp_get_current_user();
			$user_data    = array(
				'logged_in'   => $current_user->exists(),
				'first_name'  => $current_user->exists() ? ( $current_user->user_firstname ?: $current_user->display_name ) : '',
				'last_name'   => $current_user->exists() ? $current_user->user_lastname : '',
				'email'       => $current_user->exists() ? $current_user->user_email : '',
				'access_type' => $current_user->exists() ? get_user_meta( $current_user->ID, 'ems_access_type', true ) : '',
				'is_admin'    => current_user_can( 'manage_options' ),
			);

			$current_url = home_url( add_query_arg( array(), $GLOBALS['wp']->request ?? '' ) );

			wp_localize_script(
				'ems-portal',
				'emsPortal',
				array(
					'root_url'  => get_rest_url( null, 'ems/v1' ),
					'nonce'     => wp_create_nonce( 'wp_rest' ),
					'login_url' => wp_login_url( $current_url ),
					'user_data' => $user_data,
				)
			);

			return '<div id="ems-portal-root" class="ems-portal-root"></div>';
		}, array(), null, 'ems-portal' );
	}

	public function render_signup_banner_shortcode( $atts ): string {
		return \EMS\Core\Shortcode_Boundary::execute( function() use ( $atts ) {
			$atts = shortcode_atts(
				array(
					'form_id'            => '6',
					'type'               => 'participant',
					'scout_field'        => 'signup_child',
					'unit_field'         => 'signup_unit',
					'parent_email_field' => 'signup_parent_email',
					'parent_otp_field'   => 'signup_parent_otp_code',
					'explorer_otp_field' => 'signup_explorer_otp_code',
					'headline'           => __( 'Speed up your DofE registration', 'ems-plugin' ),
					'message'            => __( "Log in with Online Scout Manager to auto-fill your child's details and skip email confirmation.", 'ems-plugin' ),
				),
				$atts,
				'ems_signup_banner'
			);

			$form_id            = (int) $atts['form_id'];
			$type               = sanitize_text_field( $atts['type'] );
			$scout_field        = sanitize_text_field( $atts['scout_field'] );
			$unit_field         = sanitize_text_field( $atts['unit_field'] );
			$parent_email_field = sanitize_text_field( $atts['parent_email_field'] );
			$parent_otp_field   = sanitize_text_field( $atts['parent_otp_field'] );
			$explorer_otp_field = sanitize_text_field( $atts['explorer_otp_field'] );
			$headline           = sanitize_text_field( $atts['headline'] );
			$message            = sanitize_text_field( $atts['message'] );
			$first_name_field   = 'signup_child_name';

			if ( in_array( $type, array( 'participant', 'expedition' ), true ) ) {
				$existing_mappings = get_option( "ems_{$type}_form_mappings", array() );
				$first_name_field  = $existing_mappings['first_name_field'] ?? 'signup_child_name';
			}

			wp_enqueue_style( 'ems-portal' );

			$otp_css = '<style>' .
				'.ems-otp-wrap button { background-color: #5c2d8b !important; color: #ffffff !important; border: none !important; padding: 6px 14px !important; border-radius: 4px !important; font-size: 14px !important; font-weight: 600 !important; cursor: pointer !important; transition: background-color 0.2s ease-in-out !important; display: inline-block !important; }' .
				'.ems-otp-wrap button:hover:not(:disabled) { background-color: #4a2072 !important; }' .
				'.ems-otp-wrap button:disabled { background-color: #cccccc !important; color: #666666 !important; cursor: not-allowed !important; }' .
				'</style>';

			if ( $this->is_logged_in_parent_or_network() ) {
				return $otp_css . '<style>.ff-el-group:has([name^="' . esc_attr( $first_name_field ) . '"]) { display: none !important; } .ff-el-group:has([name^="' . esc_attr( $parent_otp_field ) . '"]), .ems-otp-wrap[data-target="' . esc_attr( $parent_email_field ) . '"] { display: none !important; }</style>';
			}

			$style = $otp_css . '<style>.ff-el-group:has(select[name="' . esc_attr($scout_field) . '"]), .ff-el-group:has([name="' . esc_attr($scout_field) . '"]) { display: none !important; }</style>';
			$login_url = esc_url( wp_login_url( get_permalink() ) );
			$logo_url  = esc_url( site_url( '/wp-content/uploads/2026/02/osm-logo-wo.webp' ) );

			return $style . '<div class="ems-login-banner ems-card ems-p-20 ems-mb-24" style="border: 2px solid #5c2d8b; background-color: #f7f3fc; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); display: flex; justify-content: space-between; align-items: center; gap: 20px; flex-wrap: wrap;">' .
				'<div class="ems-login-banner__text" style="flex: 1; min-width: 280px;">' .
				'<h4 class="ems-m-0" style="margin: 0 0 6px 0; color: #411f62; font-size: 18px; font-weight: 700;">' . esc_html( $headline ) . '</h4>' .
				'<p class="ems-meta-text ems-m-0 ems-small-text" style="margin: 0; color: #50575e; font-size: 14px; line-height: 1.4;">' . esc_html( $message ) . '</p>' .
				'</div>' .
				'<div class="oauth-login-button-container" style="flex-shrink: 0;">' .
				'<a class="oauth-login-button oauth-login-button--osm" href="' . $login_url . '" style="background-color:#411f62;color:#fff;border:solid #5c2d8b;border-width:1px 1px calc(1px + 1px);border-radius:4px;padding:10px 15px;font-size:16px;display:inline-flex;align-items:center;text-decoration:none;gap:10px;">' .
				'<img class="oauth-login-button__icon" src="' . $logo_url . '" alt="OSM" style="height:24px;width:auto;vertical-align:middle;display:inline-block;">' .
				'<span class="oauth-login-button__text" style="font-weight:600;">' . esc_html__( 'Login with OSM', 'ems-plugin' ) . '</span>' .
				'</a>' .
				'</div>' .
				'</div>';
		}, (array) $atts, null, 'ems_signup_banner' );
	}

	public function is_logged_in_parent_or_network(): bool {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		$user = wp_get_current_user();
		if ( ! $user instanceof \WP_User ) {
			return false;
		}
		$roles = (array) $user->roles;
		return in_array( 'administrator', $roles, true ) ||
		       in_array( 'ems_parent', $roles, true ) ||
		       in_array( 'ems_network_member', $roles, true );
	}

	public function restrict_signup_page_access(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}

		$post = get_post();
		if ( ! $post ) {
			return;
		}

		if ( has_shortcode( $post->post_content, 'ems_signup_banner' ) ) {
			if ( ! $this->is_logged_in_parent_or_network() ) {
				self::$is_access_denied = true;
				add_filter( 'the_content', array( $this, 'render_friendly_access_denied_content' ), 999 );
			}
		}
	}

	public function render_friendly_access_denied_content( $content ) {
		if ( ! self::$is_access_denied ) {
			return $content;
		}

		$redirect_url = esc_url( home_url( '/' ) );
		$logout_url = esc_url( wp_logout_url( get_permalink() ) );
		ob_start();
		?>
		<div class="ems-access-denied-wrap" style="padding: 40px 20px; background: #f7f9fa; display: flex; align-items: center; justify-content: center; min-height: 40vh; margin: 20px 0;">
			<div class="ems-access-denied-container" style="background: #fff; padding: 40px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); max-width: 500px; width: 100%; text-align: center; box-sizing: border-box; margin: 0 auto;">
				<div class="ems-access-denied-icon">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="48" height="48" style="fill: #dc3232; margin: 0 auto 20px auto; display: block;">
						<path d="M12 2c-2.76 0-5 2.24-5 5v3H6c-1.1 0-2 .9-2 2v8c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2v-8c0-1.1-.9-2-2-2h-1V7c0-2.76-2.24-5-5-5zm-3 5c0-1.66 1.34-3 3-3s3 1.34 3 3v3H9V7zm3 9c-.83 0-1.5-.67-1.5-1.5S11.17 13 12 13s1.5.67 1.5 1.5S12.83 16 12 16z"/>
					</svg>
				</div>
				<h1 style="font-size: 24px; margin: 0 0 16px 0; color: #23282d; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;"><?php esc_html_e( 'Access Restricted', 'ems-plugin' ); ?></h1>
				<p style="font-size: 15px; line-height: 1.6; color: #646970; margin: 0 0 24px 0; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;">
					<?php esc_html_e( 'To sign up for an expedition or DofE place you need to be either a parent/carer or a network member. If we have not identified your role correctly, please sign up without logging in.', 'ems-plugin' ); ?>
				</p>

				<div class="ems-access-denied-actions" style="display: flex; flex-direction: column; gap: 12px;">
					<a href="<?php echo $logout_url; ?>" class="ems-btn-primary" style="display: inline-block; text-decoration: none; padding: 12px 20px; border-radius: 4px; font-weight: 500; font-size: 14px; background: #007cba; color: #fff; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; text-align: center;">
						<?php esc_html_e( 'Log Out to Sign Up', 'ems-plugin' ); ?>
					</a>
					<a href="<?php echo $redirect_url; ?>" class="ems-btn-secondary" style="display: inline-block; text-decoration: none; padding: 12px 20px; border-radius: 4px; font-weight: 500; font-size: 14px; border: 1px solid #ccc; color: #333; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; text-align: center;">
						<?php esc_html_e( 'Home', 'ems-plugin' ); ?>
					</a>
				</div>
			</div>
		</div>
		<script type="text/javascript">
			if (typeof sessionStorage !== 'undefined') {
				sessionStorage.clear();
			}
		</script>
		<?php
		return ob_get_clean();
	}

	public function add_logout_param_to_redirect( $redirect_to, $requested_redirect_to, $user ) {
		return add_query_arg( 'ems_logout', '1', $redirect_to );
	}

	public function clear_session_cache_on_logout_landing(): void {
		if ( isset( $_GET['ems_logout'] ) || ( isset( $_GET['loggedout'] ) && $_GET['loggedout'] === 'true' ) ) {
			?>
			<script type="text/javascript">
				if (typeof sessionStorage !== 'undefined') {
					sessionStorage.clear();
					if (window.history && window.history.replaceState) {
						var url = new URL(window.location.href);
						url.searchParams.delete('ems_logout');
						window.history.replaceState({}, '', url.pathname + url.search);
					}
				}
			</script>
			<?php
		}
	}

	/**
	 * Disables WordPress Twemoji replacement scripts and styles that fetch SVG emojis
	 * from external CDNs (s.w.org), which are frequently blocked by restrictive VPNs.
	 */
	/**
	 * Registers an EMS shortcut menu under the site name in the frontend WordPress toolbar.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar WordPress admin bar instance.
	 */
	public function register_admin_bar_menu( \WP_Admin_Bar $wp_admin_bar ): void {
		if ( is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$wp_admin_bar->add_node(
			array(
				'id'     => 'ems-admin-bar',
				'parent' => 'site-name',
				'title'  => __( 'EMS', 'ems-plugin' ),
				'href'   => admin_url( 'admin.php?page=ems' ),
			)
		);

		$sub_items = array(
			array(
				'id'    => 'ems-admin-bar-signups',
				'title' => __( 'Sign-ups', 'ems-plugin' ),
				'href'  => admin_url( 'admin.php?page=ems' ),
			),
			array(
				'id'    => 'ems-admin-bar-expeditions',
				'title' => __( 'Expeditions & Teams', 'ems-plugin' ),
				'href'  => admin_url( 'admin.php?page=ems-expeditions' ),
			),
			array(
				'id'    => 'ems-admin-bar-teams',
				'title' => __( 'Teams', 'ems-plugin' ),
				'href'  => admin_url( 'admin.php?page=ems-expeditions&tab=team-builder' ),
			),
			array(
				'id'    => 'ems-admin-bar-emails',
				'title' => __( 'Emails & Notifications', 'ems-plugin' ),
				'href'  => admin_url( 'admin.php?page=ems-emails' ),
			),
			array(
				'id'    => 'ems-admin-bar-volunteers',
				'title' => __( 'Volunteers', 'ems-plugin' ),
				'href'  => admin_url( 'admin.php?page=ems-volunteers' ),
			),
			array(
				'id'    => 'ems-admin-bar-units-sync',
				'title' => __( 'Units & OSM Sync', 'ems-plugin' ),
				'href'  => admin_url( 'admin.php?page=ems-units-sync' ),
			),
			array(
				'id'    => 'ems-admin-bar-settings',
				'title' => __( 'Settings', 'ems-plugin' ),
				'href'  => admin_url( 'admin.php?page=ems-settings' ),
			),
		);

		foreach ( $sub_items as $item ) {
			$wp_admin_bar->add_node(
				array(
					'id'     => $item['id'],
					'parent' => 'ems-admin-bar',
					'title'  => $item['title'],
					'href'   => $item['href'],
				)
			);
		}
	}

	public function disable_emoji_cdn(): void {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
	}
}

