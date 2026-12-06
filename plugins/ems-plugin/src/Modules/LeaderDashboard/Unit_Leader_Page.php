<?php
namespace EMS\Modules\LeaderDashboard;

use EMS\Data\Unit_Repository;

class Unit_Leader_Page {

	/**
	 * Registers admin menu and init hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_handle_export' ) );

		$page_hook = add_submenu_page(
			'ems',
			__( 'Units & Leaders', 'ems-plugin' ),
			__( 'Units & Leaders', 'ems-plugin' ),
			'manage_options',
			'ems-units',
			array( $this, 'render' )
		);

		add_action(
			'admin_enqueue_scripts',
			function ( $hook ) use ( $page_hook ) {
				if ( $hook === $page_hook ) {
					$this->enqueue_assets();
				}
			}
		);
	}

	/**
	 * Enqueues styles and scripts for the Units & Leaders page.
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {
		$css_path    = plugin_dir_path( EMS_PLUGIN_FILE ) . 'assets/js/ems-admin.css';
		$css_url     = plugin_dir_url( EMS_PLUGIN_FILE ) . 'assets/js/ems-admin.css';
		$css_version = file_exists( $css_path ) ? (string) filemtime( $css_path ) : EMS_VERSION;
		wp_enqueue_style( 'ems-admin', $css_url, array(), $css_version );
	}

	/**
	 * Handles export file download before headers are sent.
	 *
	 * @return void
	 */
	public function maybe_handle_export(): void {
		if ( isset( $_POST['ems_export_units'] ) && check_admin_referer( 'ems_settings_unit_portability' ) ) {
			$this->handle_export_units();
		}
	}

	/**
	 * Gets the Unit_Repository instance.
	 *
	 * @return Unit_Repository
	 */
	protected function get_unit_repository(): Unit_Repository {
		return new Unit_Repository();
	}

	/**
	 * Dispatches POST form actions for Units & Leaders tabs.
	 */
	public function handle_post_actions(): void {
		if ( isset( $_POST['ems_save_unit_leaders'] ) && check_admin_referer( 'ems_settings_unit_leaders' ) ) {
			$this->save_unit_leaders( $_POST );
		} elseif ( isset( $_POST['ems_import_units'] ) && check_admin_referer( 'ems_settings_unit_portability' ) ) {
			$this->handle_import_units();
		} elseif ( isset( $_POST['ems_add_custom_unit'] ) && check_admin_referer( 'ems_add_custom_unit' ) ) {
			$this->handle_add_custom_unit();
		} elseif ( isset( $_POST['ems_delete_custom_unit'] ) && check_admin_referer( 'ems_settings_unit_leaders' ) ) {
			$this->handle_delete_custom_unit( (int) $_POST['ems_delete_custom_unit'] );
		} elseif ( isset( $_POST['ems_action'] ) && $_POST['ems_action'] === 'add_district' && check_admin_referer( 'ems_add_district' ) ) {
			$this->handle_add_district();
		} elseif ( isset( $_POST['ems_delete_district'] ) && check_admin_referer( 'ems_settings_unit_leaders' ) ) {
			$this->handle_delete_district( sanitize_text_field( wp_unslash( (string) $_POST['ems_delete_district'] ) ) );
		} elseif ( isset( $_POST['ems_consolidate_units'] ) && check_admin_referer( 'ems_settings_unit_leaders' ) ) {
			$this->handle_consolidate_units();
		} elseif ( isset( $_POST['ems_bulk_invite_leaders'] ) && check_admin_referer( 'ems_settings_unit_leaders' ) ) {
			$this->handle_bulk_invite_leaders( $_POST );
		} elseif ( isset( $_POST['ems_invite_leader_email'] ) && check_admin_referer( 'ems_settings_unit_leaders' ) ) {
			$this->handle_invite_leader_by_email( sanitize_email( wp_unslash( (string) $_POST['ems_invite_leader_email'] ) ) );
		} elseif ( isset( $_POST['ems_invite_single_unit'] ) && check_admin_referer( 'ems_settings_unit_leaders' ) ) {
			$this->handle_invite_single_unit( (int) $_POST['ems_invite_single_unit'], $_POST );
		} elseif ( isset( $_POST['ems_add_all_units_leader'] ) && check_admin_referer( 'ems_settings_unit_leaders' ) ) {
			$this->handle_add_all_units_leader( sanitize_email( wp_unslash( (string) ( $_POST['ems_all_units_leader_email'] ?? '' ) ) ) );
		} elseif ( isset( $_POST['ems_remove_all_units_leader'] ) && check_admin_referer( 'ems_settings_unit_leaders' ) ) {
			$this->handle_remove_all_units_leader( sanitize_email( wp_unslash( (string) $_POST['ems_remove_all_units_leader'] ) ) );
		}
	}

	/**
	 * Renders a specific Units & Leaders tab inside the consolidated Units & OSM Sync hub.
	 */
	public function render_tab_content( string $tab ): void {
		if ( $tab === 'leaders' ) {
			$this->render_leaders_tab();
		} else {
			$this->render_units_tab();
		}
	}

	/**
	 * Renders the page and dispatches tab requests.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'ems-plugin' ) );
		}

		$this->handle_post_actions();

		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'units';
		if ( $active_tab === 'leader_access' ) {
			$active_tab = 'leaders';
		}
		if ( $active_tab === 'email' ) {
			wp_safe_redirect( admin_url( 'admin.php?page=ems-emails' ) );
			return;
		}
		$valid_tabs = array( 'units', 'leaders' );
		if ( ! in_array( $active_tab, $valid_tabs, true ) ) {
			$active_tab = 'units';
		}

		$page_url = admin_url( 'admin.php?page=ems-units-sync' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Units & Leaders Management', 'ems-plugin' ); ?></h1>
			<nav class="nav-tab-wrapper" style="margin-bottom: 20px;">
				<a href="<?php echo esc_url( $page_url . '&tab=units' ); ?>"
					class="nav-tab<?php echo $active_tab === 'units' ? ' nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Units & Districts', 'ems-plugin' ); ?>
				</a>
				<a href="<?php echo esc_url( $page_url . '&tab=leaders' ); ?>"
					class="nav-tab<?php echo $active_tab === 'leaders' ? ' nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Leaders & Access', 'ems-plugin' ); ?>
				</a>
			</nav>

			<?php
			if ( $active_tab === 'leaders' ) {
				$this->render_leaders_tab();
			} else {
				$this->render_units_tab();
			}
			?>
		</div>
		<?php
	}

	// -------------------------------------------------------------
	// TAB 1: Units & Districts
	// -------------------------------------------------------------

	/**
	 * Renders the Units & Districts management tab.
	 *
	 * @return void
	 */
	public function render_units_tab(): void {
		$unit_repo        = $this->get_unit_repository();
		$units            = $unit_repo->list_active_units();
		$managed_sections = (array) get_option( 'ems_managed_sections', array() );

		// Group units by District
		$districts_option = get_option( 'ems_districts', array() );
		if ( ! is_array( $districts_option ) ) {
			$districts_option = array();
		}

		$all_districts = $districts_option;
		foreach ( $units as $u ) {
			$dist = trim( $u['district'] ?? '' );
			if ( $dist !== '' && ! in_array( $dist, $all_districts, true ) ) {
				$all_districts[] = $dist;
			}
		}
		natcasesort( $all_districts );

		$grouped_units = array();
		foreach ( $all_districts as $d ) {
			$grouped_units[ $d ] = array();
		}

		foreach ( $units as $u ) {
			$dist      = trim( $u['district'] ?? '' );
			$group_key = ( $dist !== '' ) ? $dist : '__unassigned__';
			if ( ! isset( $grouped_units[ $group_key ] ) ) {
				$grouped_units[ $group_key ] = array();
			}
			$grouped_units[ $group_key ][] = $u;
		}

		uksort(
			$grouped_units,
			function( $a, $b ) {
				if ( $a === '__unassigned__' ) {
					return 1;
				}
				if ( $b === '__unassigned__' ) {
					return -1;
				}
				return strcasecmp( $a, $b );
			}
		);
		?>
		<style>
			.ems-unit-leaders-table-container { margin-top: 12px; margin-bottom: 20px; }
			.ems-units-toolbar { display: flex; justify-content: space-between; align-items: center; margin-top: 15px; margin-bottom: 12px; flex-wrap: wrap; gap: 10px; }
			.ems-units-toolbar-actions { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
			.ems-units-manage-grid { display: grid; grid-template-columns: minmax(320px, 1.35fr) minmax(280px, 1fr); gap: 20px; margin-top: 28px; align-items: start; }
			@media (max-width: 960px) { .ems-units-manage-grid { grid-template-columns: 1fr; } }
			.ems-units-manage-grid .card { margin: 0; max-width: 100%; padding: 20px; }
			.ems-manage-divider { border: 0; border-top: 1px solid #e5e7eb; margin: 18px 0; }
			.ems-district-card { margin-top: 14px; padding: 14px 18px; max-width: 100%; border-left: 4px solid #2271b1; box-shadow: 0 1px 3px rgba(0,0,0,0.05); transition: box-shadow 0.15s ease-in-out; overflow: visible; }
			.ems-district-card.ems-unassigned-card { border-left-color: #c3c4c7; }
			.ems-district-header { display: flex; justify-content: space-between; align-items: center; padding: 2px 0; cursor: pointer; user-select: none; flex-wrap: wrap; gap: 10px; }
			.ems-district-header input, .ems-district-header button, .ems-district-header select { cursor: auto; }
			.ems-district-header-left { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
			.ems-district-header-right { display: flex; align-items: center; gap: 6px; }
			.ems-district-toggle-icon { transition: transform 0.2s ease-in-out; color: #50575e; font-size: 18px; width: 18px; height: 18px; display: inline-block; vertical-align: middle; }
			.ems-district-title { font-size: 15px; font-weight: 600; color: #1d2327; line-height: 1.3; }
			.ems-district-title--unassigned { color: #646970; }
			.ems-unit-count-badge { background: #f0f0f1; border: 1px solid #dcdcde; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 500; color: #50575e; }
			.ems-district-rename-inline { display: inline-flex; align-items: center; gap: 6px; }
			.ems-district-rename-inline[hidden] { display: none !important; }
			.ems-district-header-input { font-size: 14px; font-weight: 600; width: 220px !important; padding: 3px 8px !important; margin: 0 !important; }
			.ems-district-renamed-note { font-size: 11px; color: #996800; background: #fcf8e3; border: 1px solid #f0d78c; border-radius: 4px; padding: 1px 6px; }
			.ems-district-renamed-note[hidden] { display: none !important; }
			.ems-district-card.is-collapsed { padding-bottom: 14px; }
			.ems-district-card.is-collapsed .ems-district-toggle-icon { transform: rotate(-90deg); }
			.ems-district-card.is-collapsed .ems-district-units-table { display: none !important; }
			.ems-unit-leaders-table-container input[type="text"], .ems-unit-leaders-table-container input[type="email"], .ems-unit-leaders-table-container input[type="number"] { width: 100%; box-sizing: border-box; padding: 5px 8px; margin: 0; height: auto; min-height: 0; }
			.ems-unit-leaders-table-container td { padding: 10px 10px !important; vertical-align: middle !important; overflow: visible; }
			.ems-unit-leaders-table-container th { padding: 8px 10px !important; }
			.ems-unit-name-text { font-weight: 600; color: #1d2327; font-size: 13.5px; }
			.ems-unit-id-text { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 12.5px; color: #50575e; }
			.ems-unit-shortcode-text { display: inline-block; background: #f0f0f1; color: #2c3338; padding: 2px 7px; border-radius: 4px; font-size: 12px; font-weight: 500; }
			.ems-unit-row .ems-detail-input { display: none; }
			.ems-unit-row.is-editing-details .ems-detail-input { display: block; }
			.ems-unit-row.is-editing-details .ems-cell-display { display: none; }
			.ems-unit-row .ems-edit-done-btn { display: none; }
			.ems-unit-row.is-editing-details .ems-edit-done-btn { display: inline-flex; align-items: center; }
			.ems-unit-row.is-district-changed { background-color: #fcf8e3 !important; }
			.ems-row-move-inline { margin-top: 6px; display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
			.ems-row-move-inline[hidden] { display: none !important; }
			.ems-row-move-inline .ems-move-district-select { height: 28px; font-size: 12px; line-height: 1; padding: 2px 6px; max-width: 170px; }
			.ems-row-move-badge { display: inline-block; margin-top: 4px; font-size: 11px; color: #996800; background: #fcf8e3; border: 1px solid #f0d78c; border-radius: 4px; padding: 1px 6px; }
			.ems-row-move-badge[hidden] { display: none !important; }
			.ems-row-actions-cell { text-align: right; white-space: nowrap; width: 44px; }
			.ems-row-actions-inner { display: inline-flex; align-items: center; justify-content: flex-end; gap: 4px; }
			.ems-kebab-wrap { position: relative; display: inline-flex; align-items: center; }
			.ems-kebab-btn { display: inline-flex; align-items: center; justify-content: center; width: 28px; height: 28px; padding: 0; border: 1px solid transparent; border-radius: 4px; background: transparent; color: #50575e; font-size: 16px; font-weight: 700; letter-spacing: 1px; line-height: 1; cursor: pointer !important; transition: background 0.12s ease, border-color 0.12s ease, color 0.12s ease; }
			.ems-kebab-btn:hover, .ems-kebab-btn:focus-visible, .ems-kebab-btn[aria-expanded="true"] { background: #f0f0f1; border-color: #c3c4c7; color: #1d2327; outline: none; }
			.ems-kebab-menu { position: absolute; top: calc(100% + 4px); right: 0; z-index: 50; min-width: 175px; background: #fff; border: 1px solid #c3c4c7; border-radius: 6px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12); padding: 4px 0; text-align: left; }
			.ems-kebab-menu[hidden] { display: none !important; }
			.ems-kebab-item { display: block; width: 100%; box-sizing: border-box; padding: 7px 12px; border: 0; background: transparent; text-align: left; font-size: 13px; color: #1d2327; cursor: pointer !important; line-height: 1.4; white-space: nowrap; }
			.ems-kebab-item:hover, .ems-kebab-item:focus-visible { background: #f0f0f1; outline: none; }
			.ems-kebab-item--danger { color: #b32d2e; }
			.ems-kebab-item--danger:hover, .ems-kebab-item--danger:focus-visible { background: #fcf0f1; color: #8a2424; }
			.ems-kebab-divider { height: 1px; background: #e5e7eb; margin: 4px 0; }
		</style>

		<form method="post" id="ems_units_leaders_form">
			<?php wp_nonce_field( 'ems_settings_unit_leaders' ); ?>
			<div class="ems-unit-leaders-table-container">
				<?php if ( empty( $grouped_units ) ) : ?>
					<div class="card" style="padding: 24px; text-align: center; max-width: 100%;">
						<h3 style="margin-top: 0;"><?php esc_html_e( 'No Districts Created Yet', 'ems-plugin' ); ?></h3>
						<p class="description" style="max-width: 600px; margin: 0 auto 15px;">
							<?php esc_html_e( 'Use "Add District" or "Add Unit" below to get started.', 'ems-plugin' ); ?>
						</p>
					</div>
				<?php else : ?>
					<div class="ems-units-toolbar">
						<p class="description" style="margin: 0;">
							<?php esc_html_e( 'Units are grouped by District. Click any district header to collapse or expand it.', 'ems-plugin' ); ?>
						</p>
						<div class="ems-units-toolbar-actions">
							<button type="button" class="button" id="ems_toggle_all_districts">
								<?php esc_html_e( 'Collapse All', 'ems-plugin' ); ?>
							</button>
							<input type="submit" name="ems_save_unit_leaders" class="button button-primary" value="<?php esc_attr_e( 'Save All Units', 'ems-plugin' ); ?>" />
						</div>
					</div>
					<?php foreach ( $grouped_units as $group_key => $group_units ) :
						$is_unassigned = ( $group_key === '__unassigned__' );
						$card_class    = $is_unassigned ? 'card ems-district-card ems-unassigned-card' : 'card ems-district-card';
						?>
						<div class="<?php echo esc_attr( $card_class ); ?>" data-district-key="<?php echo esc_attr( $group_key ); ?>">
							<div class="ems-district-header" title="<?php esc_attr_e( 'Click to collapse or expand', 'ems-plugin' ); ?>">
								<div class="ems-district-header-left">
									<span class="dashicons dashicons-arrow-down-alt2 ems-district-toggle-icon" aria-hidden="true"></span>
									<?php if ( $is_unassigned ) : ?>
										<span class="ems-district-title ems-district-title--unassigned"><?php esc_html_e( 'Unassigned Units (No District)', 'ems-plugin' ); ?></span>
									<?php else : ?>
										<span class="ems-district-title"><?php echo esc_html( $group_key ); ?></span>
										<span class="ems-district-rename-inline" hidden onclick="event.stopPropagation();">
											<input type="text"
												class="ems-district-header-input"
												data-original-district="<?php echo esc_attr( $group_key ); ?>"
												value="<?php echo esc_attr( $group_key ); ?>"
												aria-label="<?php esc_attr_e( 'District name', 'ems-plugin' ); ?>" />
											<button type="button" class="button button-small ems-district-rename-done"><?php esc_html_e( 'Done', 'ems-plugin' ); ?></button>
											<button type="button" class="button button-small button-link ems-district-rename-cancel"><?php esc_html_e( 'Cancel', 'ems-plugin' ); ?></button>
										</span>
										<span class="ems-district-renamed-note" hidden><?php esc_html_e( 'Renamed · Save to apply', 'ems-plugin' ); ?></span>
									<?php endif; ?>
									<span class="ems-unit-count-badge">
										<?php echo sprintf( _n( '%d unit', '%d units', count( $group_units ), 'ems-plugin' ), count( $group_units ) ); ?>
									</span>
								</div>
								<div class="ems-district-header-right" onclick="event.stopPropagation();">
									<?php if ( ! $is_unassigned ) : ?>
										<button type="button" class="button button-secondary ems-quick-add-btn" data-district="<?php echo esc_attr( $group_key ); ?>" style="font-size: 12px; height: 28px; line-height: 26px;">
											<?php echo sprintf( esc_html__( '+ Add Unit to %s', 'ems-plugin' ), esc_html( $group_key ) ); ?>
										</button>
										<div class="ems-kebab-wrap">
											<button type="button"
												class="ems-kebab-btn ems-district-menu-btn"
												aria-haspopup="true"
												aria-expanded="false"
												aria-label="<?php echo esc_attr( sprintf( __( 'District actions for %s', 'ems-plugin' ), $group_key ) ); ?>"
												title="<?php esc_attr_e( 'District actions', 'ems-plugin' ); ?>">
												&#183;&#183;&#183;
											</button>
											<div class="ems-kebab-menu" role="menu" hidden>
												<button type="button" class="ems-kebab-item ems-rename-district-action" role="menuitem">
													<?php esc_html_e( 'Rename District', 'ems-plugin' ); ?>
												</button>
												<?php if ( empty( $group_units ) ) : ?>
													<div class="ems-kebab-divider" role="separator"></div>
													<button type="submit"
														name="ems_delete_district"
														value="<?php echo esc_attr( $group_key ); ?>"
														class="ems-kebab-item ems-kebab-item--danger"
														role="menuitem"
														onclick="return confirm('<?php echo esc_attr( sprintf( __( 'Are you sure you want to remove the empty district "%s"?', 'ems-plugin' ), $group_key ) ); ?>');">
														<?php esc_html_e( 'Delete District', 'ems-plugin' ); ?>
													</button>
												<?php endif; ?>
											</div>
										</div>
									<?php endif; ?>
								</div>
							</div>

							<table class="wp-list-table widefat striped ems-district-units-table" style="margin-top: 10px;">
								<thead>
									<tr>
										<th style="width: 19%;"><?php esc_html_e( 'Unit Name', 'ems-plugin' ); ?></th>
										<th style="width: 9%;"><?php esc_html_e( 'Unit ID', 'ems-plugin' ); ?></th>
										<th style="width: 12%;"><?php esc_html_e( 'Short Code', 'ems-plugin' ); ?></th>
										<th style="width: 26%;"><?php esc_html_e( 'Primary Email (Notifications)', 'ems-plugin' ); ?></th>
										<th style="width: 30%;">
											<?php esc_html_e( 'Secondary Access Emails', 'ems-plugin' ); ?>
											<div style="font-weight: 400; font-size: 11px; color: #646970; margin-top: 2px;">
												<?php esc_html_e( 'Comma-separated list (dashboard access only)', 'ems-plugin' ); ?>
											</div>
										</th>
										<th class="ems-row-actions-cell"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'ems-plugin' ); ?></span></th>
									</tr>
								</thead>
								<tbody>
									<?php if ( empty( $group_units ) ) : ?>
										<tr>
											<td colspan="6" style="padding: 16px; text-align: center; color: #646970; font-style: italic;">
												<?php echo sprintf( esc_html__( 'No units in %s yet. Click "+ Add Unit to %s" above or use "Move to District…" on existing units to assign them here.', 'ems-plugin' ), esc_html( $group_key ), esc_html( $group_key ) ); ?>
											</td>
										</tr>
									<?php else : ?>
										<?php foreach ( $group_units as $u ) :
											$row_id           = (int) $u['id'];
											$cur_dist         = $u['district'] ?? '';
											$unit_name        = (string) ( $u['name'] ?? '' );
											$unit_id_val      = (string) ( $u['unit_id'] ?? '' );
											$short_code_val   = (string) ( ! empty( $u['short_code'] ) ? $u['short_code'] : $unit_name );
											$leader_email     = $u['leader_email'] ?? '';
											$secondary_emails = $u['secondary_leader_emails'] ?? '';
											?>
											<tr class="ems-unit-row" data-unit-row-id="<?php echo $row_id; ?>" data-original-district="<?php echo esc_attr( $cur_dist ); ?>">
												<td>
													<input type="hidden" class="ems-unit-district-hidden"
														name="unit_leaders[<?php echo $row_id; ?>][district]"
														value="<?php echo esc_attr( $cur_dist ); ?>" />
													<span class="ems-cell-display ems-unit-name-text"><?php echo esc_html( $unit_name ); ?></span>
													<input type="text"
														class="ems-detail-input ems-detail-name-input"
														name="unit_leaders[<?php echo $row_id; ?>][name]"
														value="<?php echo esc_attr( $unit_name ); ?>"
														aria-label="<?php esc_attr_e( 'Unit Name', 'ems-plugin' ); ?>"
														required />
													<div class="ems-row-move-badge" hidden></div>
													<div class="ems-row-move-inline" hidden>
														<select class="ems-move-district-select" aria-label="<?php esc_attr_e( 'Move to District', 'ems-plugin' ); ?>">
															<option value=""><?php esc_html_e( 'Move to district…', 'ems-plugin' ); ?></option>
															<option value="__unassigned__"><?php esc_html_e( '(Unassigned)', 'ems-plugin' ); ?></option>
															<?php foreach ( $all_districts as $d ) : ?>
																<option value="<?php echo esc_attr( $d ); ?>" <?php selected( $cur_dist, $d ); ?>>
																	<?php echo esc_html( $d ); ?>
																</option>
															<?php endforeach; ?>
														</select>
														<button type="button" class="button button-small button-link ems-row-move-close"><?php esc_html_e( 'Close', 'ems-plugin' ); ?></button>
													</div>
												</td>
												<td>
													<span class="ems-cell-display ems-unit-id-text"><?php echo esc_html( $unit_id_val !== '' ? $unit_id_val : '—' ); ?></span>
													<input type="number"
														class="ems-detail-input ems-detail-id-input"
														name="unit_leaders[<?php echo $row_id; ?>][unit_id]"
														value="<?php echo esc_attr( $unit_id_val ); ?>"
														aria-label="<?php esc_attr_e( 'Unit ID', 'ems-plugin' ); ?>"
														required />
												</td>
												<td>
													<span class="ems-cell-display ems-unit-shortcode-text"><?php echo esc_html( $short_code_val ); ?></span>
													<input type="text"
														class="ems-detail-input ems-detail-shortcode-input"
														name="unit_leaders[<?php echo $row_id; ?>][short_code]"
														value="<?php echo esc_attr( $short_code_val ); ?>"
														aria-label="<?php esc_attr_e( 'Short Code', 'ems-plugin' ); ?>" />
												</td>
												<td>
													<input type="email" name="unit_leaders[<?php echo $row_id; ?>][email]"
														value="<?php echo esc_attr( $leader_email ); ?>"
														placeholder="leader@unit.org" />
												</td>
												<td>
													<textarea
														class="ems-secondary-emails-input"
														name="unit_leaders[<?php echo $row_id; ?>][secondary_emails]"
														rows="1"
														placeholder="co-leader@unit.org, assistant@unit.org"
														style="width: 100%; min-height: 30px; overflow: hidden; resize: vertical; line-height: 1.35; padding: 4px 6px; box-sizing: border-box;"
													><?php echo esc_textarea( $secondary_emails ); ?></textarea>
													<div class="ems-secondary-emails-error" style="display: none; color: #b32d2e; font-size: 11px; margin-top: 2px;"></div>
												</td>
												<td class="ems-row-actions-cell">
													<div class="ems-row-actions-inner">
														<button type="button" class="button button-small ems-edit-done-btn"><?php esc_html_e( 'Done', 'ems-plugin' ); ?></button>
														<div class="ems-kebab-wrap">
															<button type="button"
																class="ems-kebab-btn ems-row-menu-btn"
																aria-haspopup="true"
																aria-expanded="false"
																aria-label="<?php echo esc_attr( sprintf( __( 'Actions for %s', 'ems-plugin' ), $unit_name ) ); ?>"
																title="<?php esc_attr_e( 'Row actions', 'ems-plugin' ); ?>">
																&#183;&#183;&#183;
															</button>
															<div class="ems-kebab-menu" role="menu" hidden>
																<button type="button" class="ems-kebab-item ems-row-edit-action" role="menuitem">
																	<?php esc_html_e( 'Edit Unit Details', 'ems-plugin' ); ?>
																</button>
																<button type="button" class="ems-kebab-item ems-row-move-action" role="menuitem">
																	<?php esc_html_e( 'Move to District…', 'ems-plugin' ); ?>
																</button>
																<div class="ems-kebab-divider" role="separator"></div>
																<button type="submit"
																	name="ems_delete_custom_unit"
																	value="<?php echo $row_id; ?>"
																	class="ems-kebab-item ems-kebab-item--danger"
																	role="menuitem"
																	onclick="return confirm('<?php echo esc_attr( __( 'Are you sure you want to delete this unit?', 'ems-plugin' ) ); ?>');">
																	<?php esc_html_e( 'Delete Unit', 'ems-plugin' ); ?>
																</button>
															</div>
														</div>
													</div>
												</td>
											</tr>
										<?php endforeach; ?>
									<?php endif; ?>
								</tbody>
							</table>
						</div>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>
			<?php if ( ! empty( $units ) ) : ?>
				<p class="submit">
					<input type="submit" name="ems_save_unit_leaders" id="submit" class="button button-primary" value="<?php esc_attr_e( 'Save All Units', 'ems-plugin' ); ?>" />
				</p>
			<?php endif; ?>
		</form>

		<script type="text/javascript">
		document.addEventListener('DOMContentLoaded', function() {
			function closeAllMenus(exceptMenu) {
				document.querySelectorAll('.ems-kebab-menu:not([hidden])').forEach(function(menu) {
					if (menu === exceptMenu) return;
					menu.hidden = true;
					var btn = menu.parentNode ? menu.parentNode.querySelector('.ems-kebab-btn') : null;
					if (btn) btn.setAttribute('aria-expanded', 'false');
				});
			}

			// Compact kebab menus (district & row)
			document.querySelectorAll('.ems-kebab-btn').forEach(function(btn) {
				btn.addEventListener('click', function(e) {
					e.stopPropagation();
					var menu = btn.parentNode ? btn.parentNode.querySelector('.ems-kebab-menu') : null;
					if (!menu) return;
					var willOpen = menu.hidden;
					closeAllMenus(menu);
					menu.hidden = !willOpen;
					btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
				});
			});

			document.addEventListener('click', function(e) {
				if (!e.target.closest('.ems-kebab-wrap')) {
					closeAllMenus();
				}
			});

			document.addEventListener('keydown', function(e) {
				if (e.key === 'Escape') {
					closeAllMenus();
				}
			});

			// 1. Click header to collapse / expand
			document.querySelectorAll('.ems-district-header').forEach(function(header) {
				header.addEventListener('click', function(e) {
					if (e.target.closest('input, button, a, select, .ems-kebab-wrap, .ems-district-rename-inline')) {
						return;
					}
					var card = this.closest('.ems-district-card');
					if (card) {
						card.classList.toggle('is-collapsed');
						if (!card.classList.contains('is-collapsed')) {
							card.querySelectorAll('.ems-secondary-emails-input').forEach(autoResizeTextarea);
						}
					}
				});
			});

			// Auto-expand secondary email textareas & validate comma-separated addresses
			var emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
			function autoResizeTextarea(el) {
				el.style.height = 'auto';
				el.style.height = Math.max(30, el.scrollHeight) + 'px';
			}
			function validateSecondaryEmails(el) {
				var raw = (el.value || '').trim();
				var errBox = el.parentNode ? el.parentNode.querySelector('.ems-secondary-emails-error') : null;
				if (!raw) {
					el.style.borderColor = '';
					if (errBox) { errBox.style.display = 'none'; errBox.textContent = ''; }
					return true;
				}
				var parts = raw.split(/[,;\n]+/).map(function(s) { return s.trim(); }).filter(Boolean);
				var invalid = parts.filter(function(addr) { return !emailRegex.test(addr); });
				if (invalid.length > 0) {
					el.style.borderColor = '#b32d2e';
					if (errBox) {
						errBox.textContent = 'Invalid email(s): ' + invalid.join(', ');
						errBox.style.display = 'block';
					}
					return false;
				}
				el.style.borderColor = '';
				if (errBox) { errBox.style.display = 'none'; errBox.textContent = ''; }
				return true;
			}
			var secondaryInputs = document.querySelectorAll('.ems-secondary-emails-input');
			secondaryInputs.forEach(function(el) {
				autoResizeTextarea(el);
				el.addEventListener('input', function() {
					autoResizeTextarea(el);
					validateSecondaryEmails(el);
				});
				el.addEventListener('blur', function() {
					validateSecondaryEmails(el);
				});
			});
			var unitsForm = document.getElementById('ems_units_leaders_form');
			if (unitsForm) {
				unitsForm.addEventListener('submit', function(e) {
					var submitter = e.submitter || document.activeElement;
					if (submitter && (submitter.name === 'ems_delete_custom_unit' || submitter.name === 'ems_delete_district' || submitter.name === 'ems_consolidate_units')) {
						return;
					}
					var firstInvalid = null;
					secondaryInputs.forEach(function(el) {
						if (!validateSecondaryEmails(el) && !firstInvalid) {
							firstInvalid = el;
						}
					});
					if (firstInvalid) {
						e.preventDefault();
						var parentCard = firstInvalid.closest('.ems-district-card');
						if (parentCard) parentCard.classList.remove('is-collapsed');
						autoResizeTextarea(firstInvalid);
						firstInvalid.focus();
					}
				});
			}

			// 2. Expand / Collapse All button
			var toggleAllBtn = document.getElementById('ems_toggle_all_districts');
			if (toggleAllBtn) {
				var allCollapsed = false;
				toggleAllBtn.addEventListener('click', function() {
					allCollapsed = !allCollapsed;
					toggleAllBtn.textContent = allCollapsed ? 'Expand All' : 'Collapse All';
					document.querySelectorAll('.ems-district-card').forEach(function(card) {
						if (allCollapsed) {
							card.classList.add('is-collapsed');
						} else {
							card.classList.remove('is-collapsed');
							card.querySelectorAll('.ems-secondary-emails-input').forEach(autoResizeTextarea);
						}
					});
				});
			}

			// 3. District inline rename (from district ··· menu)
			function applyDistrictName(card, newDistrict) {
				var titleEl = card.querySelector('.ems-district-title');
				var quickAddBtn = card.querySelector('.ems-quick-add-btn');
				var renamedNote = card.querySelector('.ems-district-renamed-note');
				var input = card.querySelector('.ems-district-header-input');
				var orig = input ? (input.getAttribute('data-original-district') || '') : '';
				if (titleEl) {
					titleEl.textContent = newDistrict;
				}
				if (quickAddBtn) {
					quickAddBtn.setAttribute('data-district', newDistrict);
					quickAddBtn.textContent = '+ Add Unit to ' + newDistrict;
				}
				card.querySelectorAll('.ems-unit-district-hidden').forEach(function(hidden) {
					hidden.value = newDistrict;
				});
				if (renamedNote) {
					renamedNote.hidden = (newDistrict === orig);
				}
			}

			document.querySelectorAll('.ems-rename-district-action').forEach(function(actionBtn) {
				actionBtn.addEventListener('click', function() {
					closeAllMenus();
					var card = this.closest('.ems-district-card');
					if (!card) return;
					var titleEl = card.querySelector('.ems-district-title');
					var inlineWrap = card.querySelector('.ems-district-rename-inline');
					var input = card.querySelector('.ems-district-header-input');
					if (titleEl) titleEl.hidden = true;
					if (inlineWrap) inlineWrap.hidden = false;
					if (input) {
						input.focus();
						input.select();
					}
				});
			});

			document.querySelectorAll('.ems-district-header-input').forEach(function(input) {
				var card = input.closest('.ems-district-card');
				if (!card) return;
				var titleEl = card.querySelector('.ems-district-title');
				var inlineWrap = card.querySelector('.ems-district-rename-inline');
				var doneBtn = card.querySelector('.ems-district-rename-done');
				var cancelBtn = card.querySelector('.ems-district-rename-cancel');

				function finishRename(commit) {
					var currentDisplay = titleEl ? titleEl.textContent.trim() : '';
					var nextVal = commit ? input.value.trim() : currentDisplay;
					if (!nextVal) {
						nextVal = input.getAttribute('data-original-district') || currentDisplay;
					}
					input.value = nextVal;
					applyDistrictName(card, nextVal);
					if (inlineWrap) inlineWrap.hidden = true;
					if (titleEl) titleEl.hidden = false;
				}

				input.addEventListener('input', function() {
					var val = this.value.trim();
					if (val) {
						card.querySelectorAll('.ems-unit-district-hidden').forEach(function(hidden) {
							hidden.value = val;
						});
					}
				});

				input.addEventListener('keydown', function(e) {
					if (e.key === 'Enter') {
						e.preventDefault();
						finishRename(true);
					} else if (e.key === 'Escape') {
						e.preventDefault();
						finishRename(false);
					}
				});

				if (doneBtn) {
					doneBtn.addEventListener('click', function() { finishRename(true); });
				}
				if (cancelBtn) {
					cancelBtn.addEventListener('click', function() { finishRename(false); });
				}
			});

			// 4. Row inline editing ("Edit Unit Details")
			function syncRowDisplays(row) {
				var nameIn = row.querySelector('.ems-detail-name-input');
				var idIn = row.querySelector('.ems-detail-id-input');
				var codeIn = row.querySelector('.ems-detail-shortcode-input');
				var nameDisp = row.querySelector('.ems-unit-name-text');
				var idDisp = row.querySelector('.ems-unit-id-text');
				var codeDisp = row.querySelector('.ems-unit-shortcode-text');
				if (nameIn && nameDisp) nameDisp.textContent = nameIn.value.trim();
				if (idIn && idDisp) idDisp.textContent = idIn.value.trim() || '—';
				if (codeIn && codeDisp) codeDisp.textContent = codeIn.value.trim() || (nameIn ? nameIn.value.trim() : '');
			}

			function setRowEditing(row, editing) {
				row.classList.toggle('is-editing-details', editing);
				var editAction = row.querySelector('.ems-row-edit-action');
				if (editAction) {
					editAction.textContent = editing ? 'Done Editing Details' : 'Edit Unit Details';
				}
				if (editing) {
					var nameIn = row.querySelector('.ems-detail-name-input');
					if (nameIn) {
						nameIn.focus();
						nameIn.select();
					}
				} else {
					syncRowDisplays(row);
				}
			}

			document.querySelectorAll('.ems-row-edit-action').forEach(function(btn) {
				btn.addEventListener('click', function() {
					closeAllMenus();
					var row = this.closest('.ems-unit-row');
					if (!row) return;
					setRowEditing(row, !row.classList.contains('is-editing-details'));
				});
			});

			document.querySelectorAll('.ems-edit-done-btn').forEach(function(btn) {
				btn.addEventListener('click', function() {
					var row = this.closest('.ems-unit-row');
					if (row) setRowEditing(row, false);
				});
			});

			document.querySelectorAll('.ems-detail-input').forEach(function(input) {
				input.addEventListener('input', function() {
					var row = this.closest('.ems-unit-row');
					if (row) syncRowDisplays(row);
				});
			});

			// 5. Row "Move to District…" inline selector
			document.querySelectorAll('.ems-row-move-action').forEach(function(btn) {
				btn.addEventListener('click', function() {
					closeAllMenus();
					var row = this.closest('.ems-unit-row');
					if (!row) return;
					var moveWrap = row.querySelector('.ems-row-move-inline');
					if (!moveWrap) return;
					moveWrap.hidden = false;
					var select = moveWrap.querySelector('.ems-move-district-select');
					if (select) select.focus();
				});
			});

			document.querySelectorAll('.ems-row-move-close').forEach(function(btn) {
				btn.addEventListener('click', function() {
					var moveWrap = this.closest('.ems-row-move-inline');
					if (moveWrap) moveWrap.hidden = true;
				});
			});

			document.querySelectorAll('.ems-move-district-select').forEach(function(select) {
				select.addEventListener('change', function() {
					var targetDistrict = this.value;
					if (targetDistrict === '') return;
					var label = targetDistrict === '__unassigned__' ? 'Unassigned' : targetDistrict;
					var normalized = targetDistrict === '__unassigned__' ? '' : targetDistrict;
					var row = this.closest('.ems-unit-row');
					if (!row) return;
					var hidden = row.querySelector('.ems-unit-district-hidden');
					if (hidden) {
						hidden.value = normalized;
					}
					var origDist = row.getAttribute('data-original-district') || '';
					var changed = normalized !== origDist;
					row.classList.toggle('is-district-changed', changed);
					var badge = row.querySelector('.ems-row-move-badge');
					if (badge) {
						if (changed) {
							badge.textContent = 'Moving to ' + label + ' · Save to apply';
							badge.hidden = false;
						} else {
							badge.textContent = '';
							badge.hidden = true;
						}
					}
					var moveWrap = row.querySelector('.ems-row-move-inline');
					if (moveWrap) moveWrap.hidden = true;
				});
			});

			// 6. Quick Add button pre-fills District and scrolls to Add Unit
			document.querySelectorAll('.ems-quick-add-btn').forEach(function(btn) {
				btn.addEventListener('click', function() {
					var dist = this.getAttribute('data-district');
					var distInput = document.getElementById('custom_unit_district');
					var nameInput = document.getElementById('custom_unit_name');
					if (distInput) {
						distInput.value = dist;
					}
					if (nameInput) {
						nameInput.focus();
						nameInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
					}
				});
			});
		});
		</script>

		<div class="ems-units-manage-grid">
			<div class="card">
				<h3 style="margin-top: 0;"><?php esc_html_e( 'Add Unit', 'ems-plugin' ); ?></h3>
				<form method="post">
					<?php wp_nonce_field( 'ems_add_custom_unit' ); ?>
					<table class="form-table" role="presentation" style="margin-top: 0;">
						<tr>
							<th scope="row"><label for="custom_unit_district"><?php esc_html_e( 'District', 'ems-plugin' ); ?></label></th>
							<td>
								<input type="text" name="custom_unit_district" id="custom_unit_district" list="ems_existing_districts" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. Borders, Braid, Pentland', 'ems-plugin' ); ?>" />
								<datalist id="ems_existing_districts">
									<?php foreach ( $all_districts as $d ) : ?>
										<option value="<?php echo esc_attr( $d ); ?>"></option>
									<?php endforeach; ?>
								</datalist>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="custom_unit_name"><?php esc_html_e( 'Unit Name', 'ems-plugin' ); ?></label></th>
							<td><input type="text" name="custom_unit_name" id="custom_unit_name" class="regular-text" required /></td>
						</tr>
						<tr>
							<th scope="row"><label for="custom_unit_id"><?php esc_html_e( 'Unit ID (numeric)', 'ems-plugin' ); ?></label></th>
							<td><input type="number" name="custom_unit_id" id="custom_unit_id" class="regular-text" required /></td>
						</tr>
						<tr>
							<th scope="row"><label for="custom_unit_short_code"><?php esc_html_e( 'Short Code', 'ems-plugin' ); ?></label></th>
							<td><input type="text" name="custom_unit_short_code" id="custom_unit_short_code" class="regular-text" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="custom_unit_email"><?php esc_html_e( 'Leader Email', 'ems-plugin' ); ?></label></th>
							<td><input type="email" name="custom_unit_email" id="custom_unit_email" class="regular-text" /></td>
						</tr>
					</table>
					<p class="submit" style="margin-bottom: 0;">
						<input type="submit" name="ems_add_custom_unit" class="button button-primary" value="<?php esc_attr_e( 'Add Unit', 'ems-plugin' ); ?>" />
					</p>
				</form>
			</div>

			<div class="card">
				<h3 style="margin-top: 0;"><?php esc_html_e( 'Add District', 'ems-plugin' ); ?></h3>
				<p class="description" style="margin-top: 0;">
					<?php esc_html_e( 'Create an empty district group to organize your units.', 'ems-plugin' ); ?>
				</p>
				<form method="post" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-top: 10px;">
					<?php wp_nonce_field( 'ems_add_district' ); ?>
					<input type="text"
						id="ems_new_district_name"
						name="ems_new_district_name"
						placeholder="<?php esc_attr_e( 'District name (e.g. Borders, Braid)', 'ems-plugin' ); ?>"
						aria-label="<?php esc_attr_e( 'New district name', 'ems-plugin' ); ?>"
						style="flex: 1; min-width: 180px;"
						required />
					<button type="submit" name="ems_action" value="add_district" class="button button-secondary">
						<?php esc_html_e( 'Create District', 'ems-plugin' ); ?>
					</button>
				</form>

				<?php if ( ! empty( $grouped_units ) ) : ?>
					<hr class="ems-manage-divider" />
					<h3 style="margin-top: 0;"><?php esc_html_e( 'Maintenance', 'ems-plugin' ); ?></h3>
					<p class="description" style="margin-top: 0;">
						<?php esc_html_e( 'Merge duplicate units with the same name and combine their matched patrols into a single record.', 'ems-plugin' ); ?>
					</p>
					<form method="post" style="margin-top: 10px;">
						<?php wp_nonce_field( 'ems_settings_unit_leaders' ); ?>
						<button type="submit"
							name="ems_consolidate_units"
							value="1"
							class="button button-secondary"
							onclick="return confirm('<?php echo esc_attr( __( 'Consolidate duplicate units? This will merge duplicate units with the same name, combine all their matched patrols into one unit, and remove duplicate rows.', 'ems-plugin' ) ); ?>');">
							<?php esc_html_e( 'Consolidate Duplicate Units', 'ems-plugin' ); ?>
						</button>
					</form>
				<?php endif; ?>
			</div>
		</div>

		<div style="display: flex; gap: 20px; margin-top: 30px;">
			<div class="card" style="flex: 1; min-width: 280px; padding: 20px; margin: 0;">
				<h3><?php esc_html_e( 'Export Unit Lookup Table', 'ems-plugin' ); ?></h3>
				<p class="description">
					<?php esc_html_e( 'Download a JSON file containing only the Unit lookup configurations.', 'ems-plugin' ); ?>
				</p>
				<form method="post">
					<?php wp_nonce_field( 'ems_settings_unit_portability' ); ?>
					<input type="submit" name="ems_export_units" class="button button-secondary" value="<?php esc_attr_e( 'Export Units (.json)', 'ems-plugin' ); ?>" />
				</form>
			</div>

			<div class="card" style="flex: 1; min-width: 280px; padding: 20px; margin: 0;">
				<h3><?php esc_html_e( 'Import Unit Lookup Table', 'ems-plugin' ); ?></h3>
				<p class="description">
					<?php esc_html_e( 'Upload a units-only JSON backup file. Warning: This will truncate current units data and restore it from the file.', 'ems-plugin' ); ?>
				</p>
				<form method="post" enctype="multipart/form-data">
					<?php wp_nonce_field( 'ems_settings_unit_portability' ); ?>
					<p>
						<input type="file" name="ems_units_backup_file" accept=".json" required />
					</p>
					<input type="submit" name="ems_import_units" class="button button-secondary" value="<?php esc_attr_e( 'Import Units', 'ems-plugin' ); ?>" onclick="return confirm('<?php esc_attr_e( 'Are you sure? This will overwrite the current Unit lookup data.', 'ems-plugin' ); ?>');" />
				</form>
			</div>
		</div>
		<?php
	}

	// -------------------------------------------------------------
	// TAB 2: Leaders & Access
	// -------------------------------------------------------------

	/**
	 * Builds a unified, email-deduplicated list of all Leader Dashboard users,
	 * merging unit-scoped leaders with All-Units coordinators and sorting
	 * All-Units leaders to the top.
	 *
	 * @param Unit_Repository $unit_repo Unit repository instance.
	 * @return array<string, array{
	 *     email: string,
	 *     units: array<int, array<string, mixed>>,
	 *     unit_names: array<int, string>,
	 *     districts: array<int, string>,
	 *     is_all_units: bool,
	 *     access_status: array{invited: bool, invited_at: ?string, logged_in: bool, last_login_at: ?string, user_id: ?int},
	 *     user: ?\WP_User
	 * }>
	 */
	public function build_unified_leaders_list( Unit_Repository $unit_repo ): array {
		$unit_leaders = $unit_repo->list_leaders_with_units();
		$raw_all      = get_option( 'ems_leader_all_units_emails', array() );
		if ( ! is_array( $raw_all ) ) {
			$raw_all = array();
		}

		$all_units_lookup = array();
		foreach ( $raw_all as $raw_email ) {
			$clean = strtolower( trim( (string) $raw_email ) );
			if ( $clean !== '' && ( function_exists( 'is_email' ) ? is_email( $clean ) : filter_var( $clean, FILTER_VALIDATE_EMAIL ) !== false ) ) {
				$all_units_lookup[ $clean ] = true;
			}
		}

		$unified = array();
		foreach ( $unit_leaders as $raw_key => $entry ) {
			$email = strtolower( trim( $entry['email'] ) );
			if ( $email === '' ) {
				continue;
			}
			$unified[ $email ] = array(
				'email'         => $email,
				'units'         => array_values( $entry['units'] ),
				'unit_names'    => array_values( $entry['unit_names'] ),
				'districts'     => array_values( $entry['districts'] ),
				'is_all_units'  => isset( $all_units_lookup[ $email ] ),
				'access_status' => $entry['access_status'],
				'user'          => ( isset( $entry['user'] ) && $entry['user'] instanceof \WP_User ) ? $entry['user'] : null,
			);
		}

		foreach ( array_keys( $all_units_lookup ) as $email ) {
			if ( isset( $unified[ $email ] ) ) {
				$unified[ $email ]['is_all_units'] = true;
				continue;
			}
			$status  = $unit_repo->get_leader_access_status( $email );
			$wp_user = function_exists( 'get_user_by' ) ? get_user_by( 'email', $email ) : false;
			$unified[ $email ] = array(
				'email'         => $email,
				'units'         => array(),
				'unit_names'    => array(),
				'districts'     => array(),
				'is_all_units'  => true,
				'access_status' => $status,
				'user'          => ( $wp_user instanceof \WP_User ) ? $wp_user : null,
			);
		}

		uasort(
			$unified,
			static function ( array $a, array $b ): int {
				if ( $a['is_all_units'] !== $b['is_all_units'] ) {
					return $a['is_all_units'] ? -1 : 1;
				}
				return strcasecmp( $a['email'], $b['email'] );
			}
		);

		return $unified;
	}

	/**
	 * Renders the Leaders & Portal Access tab.
	 *
	 * @return void
	 */
	public function render_leaders_tab(): void {
		$unit_repo       = $this->get_unit_repository();
		$leaders         = $this->build_unified_leaders_list( $unit_repo );
		$form_action     = admin_url( 'admin.php?page=ems-units-sync&tab=leaders' );
		$uninvited_count = 0;

		$leaders_payload = array();
		foreach ( $leaders as $leader_email => $l ) {
			$status  = $l['access_status'];
			$wp_user = $l['user'];

			if ( empty( $status['invited'] ) && empty( $status['logged_in'] ) ) {
				++$uninvited_count;
			}

			$units_payload = array();
			foreach ( $l['units'] as $u ) {
				$units_payload[] = array(
					'id'        => isset( $u['id'] ) ? (int) $u['id'] : 0,
					'unitId'    => isset( $u['unit_id'] ) ? (string) $u['unit_id'] : '',
					'name'      => (string) ( $u['name'] ?? '' ),
					'shortCode' => (string) ( $u['short_code'] ?? '' ),
					'district'  => (string) ( $u['district'] ?? '' ),
				);
			}

			$leaders_payload[] = array(
				'email'        => $leader_email,
				'isAllUnits'   => (bool) $l['is_all_units'],
				'units'        => $units_payload,
				'districts'    => array_values( $l['districts'] ),
				'accessStatus' => array(
					'invited'     => ! empty( $status['invited'] ),
					'invitedAt'   => ! empty( $status['invited_at'] ) ? (string) $status['invited_at'] : null,
					'loggedIn'    => ! empty( $status['logged_in'] ),
					'lastLoginAt' => ! empty( $status['last_login_at'] ) ? (string) $status['last_login_at'] : null,
					'userId'      => isset( $status['user_id'] ) && $status['user_id'] !== null ? (int) $status['user_id'] : null,
				),
				'user'         => ( $wp_user instanceof \WP_User ) ? array(
					'id'            => (int) $wp_user->ID,
					'displayName'   => (string) ( $wp_user->display_name ?: $wp_user->user_login ),
					'userLogin'     => (string) $wp_user->user_login,
					'hasLeaderRole' => in_array( 'ems_leader', (array) $wp_user->roles, true ),
					'editUrl'       => function_exists( 'get_edit_user_link' ) ? (string) get_edit_user_link( (int) $wp_user->ID ) : '',
				) : null,
			);
		}
		?>
		<div id="ems-leader-invite-root" class="ems-leader-access">
			<div class="ems-leader-access__toolbar">
				<form method="post" action="<?php echo esc_url( $form_action ); ?>" class="ems-leader-access__grant-form">
					<?php wp_nonce_field( 'ems_settings_unit_leaders' ); ?>
					<input type="email" name="ems_all_units_leader_email" class="ems-leader-access__grant-input" placeholder="<?php esc_attr_e( '+ Grant All-Units Access (email)', 'ems-plugin' ); ?>" required />
					<button type="submit" name="ems_add_all_units_leader" value="1" class="button button-secondary">
						<?php esc_html_e( 'Add', 'ems-plugin' ); ?>
					</button>
				</form>
				<form method="post" action="<?php echo esc_url( $form_action ); ?>" style="margin: 0;">
					<?php wp_nonce_field( 'ems_settings_unit_leaders' ); ?>
					<button type="submit" name="ems_bulk_invite_leaders" value="1" class="button button-primary" data-ems-leader-invite="bulk" data-leader-email=""<?php echo $uninvited_count === 0 ? ' disabled="disabled"' : ''; ?>>
						<?php echo esc_html( sprintf( __( 'Invite All Uninvited Leaders (%d)', 'ems-plugin' ), $uninvited_count ) ); ?>
					</button>
				</form>
			</div>

			<?php if ( empty( $leaders ) ) : ?>
				<div class="card ems-leader-access__empty">
					<h3><?php esc_html_e( 'No Leaders Found', 'ems-plugin' ); ?></h3>
					<p class="description">
						<?php esc_html_e( 'No unit leader email addresses are configured. Switch to "Units & Districts" to assign leader emails to your units, or grant All-Units access above.', 'ems-plugin' ); ?>
					</p>
				</div>
			<?php else : ?>
				<table class="wp-list-table widefat striped ems-leaders-table">
					<thead>
						<tr>
							<th style="width: 22%;"><?php esc_html_e( 'Leader Email', 'ems-plugin' ); ?></th>
							<th style="width: 20%;"><?php esc_html_e( 'WordPress Account', 'ems-plugin' ); ?></th>
							<th style="width: 26%;"><?php esc_html_e( 'Assigned Units', 'ems-plugin' ); ?></th>
							<th style="width: 14%;"><?php esc_html_e( 'Status', 'ems-plugin' ); ?></th>
							<th style="width: 18%; text-align: right;"><?php esc_html_e( 'Actions', 'ems-plugin' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $leaders as $leader_email => $l ) :
							$status       = $l['access_status'];
							$wp_user      = $l['user'];
							$is_all_units = (bool) $l['is_all_units'];
							?>
							<tr>
								<td><strong><?php echo esc_html( $leader_email ); ?></strong></td>
								<td>
									<?php if ( $wp_user instanceof \WP_User ) : ?>
										<?php $has_leader_role = in_array( 'ems_leader', (array) $wp_user->roles, true ); ?>
										<div>
											<strong><?php echo esc_html( $wp_user->display_name ?: $wp_user->user_login ); ?></strong>
											<span class="ems-leader-access__user-id">(ID: <?php echo (int) $wp_user->ID; ?>)</span>
										</div>
										<?php if ( ! $has_leader_role ) : ?>
											<div style="margin-top: 4px;">
												<span class="ems-status-badge ems-status-badge--failed">
													<?php esc_html_e( 'Missing EMS Leader Role', 'ems-plugin' ); ?>
												</span>
											</div>
										<?php endif; ?>
										<?php if ( function_exists( 'get_edit_user_link' ) ) : ?>
											<div class="ems-leader-access__edit-link">
												<a href="<?php echo esc_url( (string) get_edit_user_link( (int) $wp_user->ID ) ); ?>" target="_blank" rel="noopener noreferrer">
													<?php esc_html_e( 'Edit User', 'ems-plugin' ); ?> &rarr;
												</a>
											</div>
										<?php endif; ?>
									<?php else : ?>
										<span class="ems-leader-access__no-account"><?php esc_html_e( 'No WP account yet', 'ems-plugin' ); ?></span>
									<?php endif; ?>
								</td>
								<td>
									<div class="ems-leader-access__units">
										<?php if ( $is_all_units ) : ?>
											<span class="ems-leader-access__all-units-badge"><?php esc_html_e( 'All Units', 'ems-plugin' ); ?></span>
										<?php endif; ?>
										<?php foreach ( $l['units'] as $u ) :
											$u_name = trim( (string) ( $u['name'] ?? $u['short_code'] ?? '' ) );
											$u_dist = trim( (string) ( $u['district'] ?? '' ) );
											$label  = $u_dist !== '' ? $u_name . ' · ' . $u_dist : $u_name;
											?>
											<span class="ems-leader-access__unit-tag" title="<?php echo esc_attr( sprintf( __( 'Unit ID: %s', 'ems-plugin' ), (string) ( $u['unit_id'] ?? '' ) ) ); ?>">
												<?php echo esc_html( $label ); ?>
											</span>
										<?php endforeach; ?>
									</div>
								</td>
								<td>
									<?php if ( ! empty( $status['logged_in'] ) ) : ?>
										<span class="ems-status-badge ems-status-badge--active" title="<?php echo esc_attr( sprintf( __( 'Last login: %s', 'ems-plugin' ), (string) ( $status['last_login_at'] ?? '' ) ) ); ?>">
											<?php esc_html_e( 'Active', 'ems-plugin' ); ?>
										</span>
										<?php if ( ! empty( $status['last_login_at'] ) ) : ?>
											<div class="ems-leader-access__status-meta"><?php echo esc_html( substr( (string) $status['last_login_at'], 0, 10 ) ); ?></div>
										<?php endif; ?>
									<?php elseif ( ! empty( $status['invited'] ) ) : ?>
										<span class="ems-status-badge ems-status-badge--pending" title="<?php echo esc_attr( ! empty( $status['invited_at'] ) ? sprintf( __( 'Invited: %s', 'ems-plugin' ), (string) $status['invited_at'] ) : __( 'Invited', 'ems-plugin' ) ); ?>">
											<?php esc_html_e( 'Invited · Never logged in', 'ems-plugin' ); ?>
										</span>
									<?php else : ?>
										<span class="ems-status-badge ems-status-badge--archived">
											<?php esc_html_e( 'Not Invited', 'ems-plugin' ); ?>
										</span>
									<?php endif; ?>
								</td>
								<td class="ems-leader-access__actions-cell">
									<div class="ems-leader-access__row-actions">
										<form method="post" action="<?php echo esc_url( $form_action ); ?>" style="margin: 0;">
											<?php wp_nonce_field( 'ems_settings_unit_leaders' ); ?>
											<button type="submit" name="ems_invite_leader_email" value="<?php echo esc_attr( $leader_email ); ?>" class="button button-small" data-ems-leader-invite="single" data-leader-email="<?php echo esc_attr( $leader_email ); ?>">
												<?php echo ! empty( $status['invited'] ) ? esc_html__( 'Resend Invite', 'ems-plugin' ) : esc_html__( 'Send Invite', 'ems-plugin' ); ?>
											</button>
										</form>
										<form method="post" action="<?php echo esc_url( $form_action ); ?>" style="margin: 0;">
											<?php wp_nonce_field( 'ems_settings_unit_leaders' ); ?>
											<?php if ( $is_all_units ) : ?>
												<button type="submit" name="ems_remove_all_units_leader" value="<?php echo esc_attr( $leader_email ); ?>" class="button button-small ems-leader-access__revoke-btn">
													<?php esc_html_e( 'Revoke All-Units', 'ems-plugin' ); ?>
												</button>
											<?php else : ?>
												<input type="hidden" name="ems_all_units_leader_email" value="<?php echo esc_attr( $leader_email ); ?>" />
												<button type="submit" name="ems_add_all_units_leader" value="1" class="button button-small">
													<?php esc_html_e( 'Grant All-Units', 'ems-plugin' ); ?>
												</button>
											<?php endif; ?>
										</form>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
		if ( function_exists( 'wp_enqueue_script' ) && defined( 'EMS_PLUGIN_URL' ) ) {
			$invite_js_path = defined( 'EMS_PLUGIN_FILE' ) ? plugin_dir_path( EMS_PLUGIN_FILE ) . 'assets/js/leader-invite.js' : '';
			$invite_js_ver  = ( $invite_js_path !== '' && file_exists( $invite_js_path ) )
				? (string) filemtime( $invite_js_path )
				: ( defined( 'EMS_VERSION' ) ? EMS_VERSION : '1.0.0' );

			wp_enqueue_script(
				'ems-leader-invite',
				EMS_PLUGIN_URL . 'assets/js/leader-invite.js',
				array( 'wp-element' ),
				$invite_js_ver,
				true
			);
			wp_localize_script(
				'ems-leader-invite',
				'emsLeaderInviteConfig',
				array(
					'restUrl'    => esc_url_raw( rest_url( 'ems/v1' ) ),
					'nonce'      => wp_create_nonce( 'wp_rest' ),
					'formAction' => esc_url_raw( $form_action ),
					'formNonce'  => wp_create_nonce( 'ems_settings_unit_leaders' ),
					'leaders'    => $leaders_payload,
				)
			);
		}
	}

	// -------------------------------------------------------------
	// TAB 4: Invitation Email
	// -------------------------------------------------------------
	// ACTION HANDLERS
	// -------------------------------------------------------------

	/**
	 * Saves unit lookup settings.
	 *
	 * @param array $post_data The POST data.
	 * @return void
	 */
	public function save_unit_leaders( array $post_data ): void {
		$leaders_data = $post_data['unit_leaders'] ?? array();
		$unit_repo    = $this->get_unit_repository();

		$districts = get_option( 'ems_districts', array() );
		if ( ! is_array( $districts ) ) {
			$districts = array();
		}

		$save_errors = array();

		foreach ( $leaders_data as $id => $fields ) {
			$email      = sanitize_text_field( $fields['email'] ?? '' );
			$district   = sanitize_text_field( $fields['district'] ?? '' );
			$unit_id    = empty( $fields['unit_id'] ) ? null : (int) $fields['unit_id'];
			$short_code = sanitize_text_field( $fields['short_code'] ?? '' );

			if ( $district !== '' && ! in_array( $district, $districts, true ) ) {
				$districts[] = $district;
			}

			$data = array(
				'unit_id'      => $unit_id,
				'district'     => $district,
				'short_code'   => $short_code,
				'leader_email' => $email,
			);
			if ( array_key_exists( 'secondary_emails', $fields ) ) {
				$data['secondary_leader_emails'] = sanitize_text_field( (string) $fields['secondary_emails'] );
			}
			if ( isset( $fields['name'] ) ) {
				$data['name'] = sanitize_text_field( $fields['name'] );
			}

			try {
				$unit_repo->update_custom_mappings( (int) $id, $data );
			} catch ( \Exception $e ) {
				error_log( '[EMS] Unit_Leader_Page save_unit_leaders failed: ' . $e->getMessage() );
				$unit_label    = $data['name'] ?? $short_code ?: "Unit #{$id}";
				$save_errors[] = sprintf( '%s: %s', $unit_label, $e->getMessage() );
			}
		}

		sort( $districts, SORT_NATURAL | SORT_FLAG_CASE );
		update_option( 'ems_districts', $districts );

		if ( ! empty( $save_errors ) ) {
			echo '<div class="notice notice-error is-dismissible"><p><strong>' . esc_html__( 'Some units could not be saved:', 'ems-plugin' ) . '</strong><br>' . implode( '<br>', array_map( 'esc_html', $save_errors ) ) . '</p></div>';
		} else {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Unit lookup configurations saved.', 'ems-plugin' ) . '</p></div>';
		}
	}

	private function handle_add_all_units_leader( string $email ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'ems-plugin' ) );
		}
		$clean = strtolower( trim( $email ) );
		if ( $clean === '' || ! is_email( $clean ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Please enter a valid email address.', 'ems-plugin' ) . '</p></div>';
			return;
		}
		$list = get_option( 'ems_leader_all_units_emails', array() );
		if ( ! is_array( $list ) ) {
			$list = array();
		}
		if ( ! in_array( $clean, $list, true ) ) {
			$list[] = $clean;
			sort( $list );
			update_option( 'ems_leader_all_units_emails', $list );
		}
		echo '<div class="notice notice-success is-dismissible"><p>' . sprintf( esc_html__( 'Granted All-Units Leader Dashboard access to %s.', 'ems-plugin' ), esc_html( $clean ) ) . '</p></div>';
	}

	private function handle_remove_all_units_leader( string $email ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'ems-plugin' ) );
		}
		$clean = strtolower( trim( $email ) );
		$list  = get_option( 'ems_leader_all_units_emails', array() );
		if ( ! is_array( $list ) ) {
			$list = array();
		}
		$next = array_values( array_filter( $list, static fn( $e ): bool => strtolower( trim( (string) $e ) ) !== $clean ) );
		update_option( 'ems_leader_all_units_emails', $next );
		echo '<div class="notice notice-success is-dismissible"><p>' . sprintf( esc_html__( 'Revoked All-Units Leader Dashboard access for %s.', 'ems-plugin' ), esc_html( $clean ) ) . '</p></div>';
	}

	/**
	 * Handles creating a standalone district.
	 *
	 * @return void
	 */
	private function handle_add_district(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'ems-plugin' ) );
		}

		$district = sanitize_text_field( wp_unslash( $_POST['ems_new_district_name'] ?? '' ) );
		if ( empty( $district ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'District name is required.', 'ems-plugin' ) . '</p></div>';
			return;
		}

		$districts = get_option( 'ems_districts', array() );
		if ( ! is_array( $districts ) ) {
			$districts = array();
		}

		if ( in_array( $district, $districts, true ) ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . sprintf( esc_html__( 'District "%s" already exists.', 'ems-plugin' ), esc_html( $district ) ) . '</p></div>';
			return;
		}

		$districts[] = $district;
		sort( $districts, SORT_NATURAL | SORT_FLAG_CASE );
		update_option( 'ems_districts', $districts );

		echo '<div class="notice notice-success is-dismissible"><p>' . sprintf( esc_html__( 'District "%s" created successfully.', 'ems-plugin' ), esc_html( $district ) ) . '</p></div>';
	}

	/**
	 * Handles removing an empty district.
	 *
	 * @param string $district The district name.
	 * @return void
	 */
	private function handle_delete_district( string $district ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'ems-plugin' ) );
		}

		$districts = get_option( 'ems_districts', array() );
		if ( ! is_array( $districts ) ) {
			$districts = array();
		}

		$key = array_search( $district, $districts, true );
		if ( $key !== false ) {
			unset( $districts[ $key ] );
			update_option( 'ems_districts', array_values( $districts ) );
			echo '<div class="notice notice-success is-dismissible"><p>' . sprintf( esc_html__( 'District "%s" removed.', 'ems-plugin' ), esc_html( $district ) ) . '</p></div>';
		}
	}

	/**
	 * Handles adding a custom master unit.
	 *
	 * @return void
	 */
	private function handle_add_custom_unit(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'ems-plugin' ) );
		}

		$name       = sanitize_text_field( wp_unslash( $_POST['custom_unit_name'] ?? '' ) );
		$district   = sanitize_text_field( wp_unslash( $_POST['custom_unit_district'] ?? '' ) );
		$short_code = sanitize_text_field( wp_unslash( $_POST['custom_unit_short_code'] ?? '' ) );
		$unit_id    = (int) ( $_POST['custom_unit_id'] ?? 0 );
		$email      = sanitize_email( wp_unslash( (string) ( $_POST['custom_unit_email'] ?? '' ) ) );

		if ( empty( $name ) || empty( $unit_id ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Unit Name and Unit ID are required.', 'ems-plugin' ) . '</p></div>';
			return;
		}

		$unit_repo = $this->get_unit_repository();
		try {
			$unit_repo->add_custom_unit(
				array(
					'name'         => $name,
					'district'     => $district,
					'short_code'   => $short_code ?: $name,
					'unit_id'      => $unit_id,
					'leader_email' => $email,
				)
			);
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Custom unit created successfully.', 'ems-plugin' ) . '</p></div>';
		} catch ( \Exception $e ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $e->getMessage() ) . '</p></div>';
		}
	}

	/**
	 * Handles deleting a custom unit.
	 *
	 * @param int $id The row ID.
	 * @return void
	 */
	private function handle_delete_custom_unit( int $id ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'ems-plugin' ) );
		}

		$unit_repo = $this->get_unit_repository();
		if ( $unit_repo->delete_custom_unit( $id ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Custom unit deleted.', 'ems-plugin' ) . '</p></div>';
		} else {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Failed to delete custom unit.', 'ems-plugin' ) . '</p></div>';
		}
	}

	/**
	 * Handles consolidating duplicate master units.
	 *
	 * @return void
	 */
	private function handle_consolidate_units(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'ems-plugin' ) );
		}

		$unit_repo = $this->get_unit_repository();
		$result    = $unit_repo->consolidate_duplicate_units();

		if ( $result['merged_count'] > 0 ) {
			$msg = sprintf(
				esc_html__( 'Consolidation complete: Merged %d duplicate unit record(s).', 'ems-plugin' ),
				$result['merged_count']
			);
			if ( ! empty( $result['details'] ) ) {
				$msg .= '<br><small>' . implode( '<br>', array_map( 'esc_html', $result['details'] ) ) . '</small>';
			}
			echo '<div class="notice notice-success is-dismissible"><p>' . $msg . '</p></div>';
		} else {
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html__( 'No duplicate units found. Everything is already consolidated.', 'ems-plugin' ) . '</p></div>';
		}
	}

	/**
	 * Handles sending an invitation email to a single leader.
	 *
	 * @param string $email The leader email.
	 * @return void
	 */
	private function handle_invite_leader_by_email( string $email ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'ems-plugin' ) );
		}

		$unit_repo = $this->get_unit_repository();
		$success   = $unit_repo->invite_leader_by_email( $email, true );

		if ( $success ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . sprintf( esc_html__( 'Leader invitation email sent to %s.', 'ems-plugin' ), esc_html( $email ) ) . '</p></div>';
		} else {
			echo '<div class="notice notice-error is-dismissible"><p>' . sprintf( esc_html__( 'Could not send invitation email to %s.', 'ems-plugin' ), esc_html( $email ) ) . '</p></div>';
		}
	}

	/**
	 * Handles sending an invitation for a single unit.
	 *
	 * @param int   $unit_id   The unit row ID.
	 * @param array $post_data The POST array.
	 * @return void
	 */
	private function handle_invite_single_unit( int $unit_id, array $post_data ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'ems-plugin' ) );
		}

		if ( ! empty( $post_data['unit_leaders'] ) ) {
			$this->save_unit_leaders( $post_data );
		}

		$unit_repo = $this->get_unit_repository();
		$summary   = $unit_repo->invite_unit_leaders( $unit_id, true );

		if ( $summary['invited'] > 0 ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Leader invitation email sent.', 'ems-plugin' ) . '</p></div>';
		} elseif ( ! empty( $summary['errors'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( implode( '; ', $summary['errors'] ) ) . '</p></div>';
		} else {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Please enter a valid Leader Email for this unit before sending an invite.', 'ems-plugin' ) . '</p></div>';
		}
	}

	/**
	 * Handles bulk inviting all uninvited leaders.
	 *
	 * @param array $post_data The POST array.
	 * @return void
	 */
	private function handle_bulk_invite_leaders( array $post_data ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'ems-plugin' ) );
		}

		if ( ! empty( $post_data['unit_leaders'] ) ) {
			$this->save_unit_leaders( $post_data );
		}

		$unit_repo = $this->get_unit_repository();
		$summary   = $unit_repo->invite_unit_leaders( null, false );

		echo '<div class="notice notice-success is-dismissible"><p>' .
			sprintf(
				/* translators: 1: number of invited leaders, 2: already invited count, 3: skipped without email count */
				esc_html__( 'Leader invitations complete: %1$d new leader(s) invited, %2$d already invited/active, %3$d unit(s) skipped (no email).', 'ems-plugin' ),
				$summary['invited'],
				$summary['already_invited'],
				$summary['skipped_no_email']
			) .
			'</p></div>';

		if ( ! empty( $summary['errors'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( implode( '; ', $summary['errors'] ) ) . '</p></div>';
		}
	}

	/**
	 * Gets the Portability_Engine instance.
	 *
	 * @return \EMS\Core\Portability_Engine
	 */
	protected function get_portability_engine(): \EMS\Core\Portability_Engine {
		return new \EMS\Core\Portability_Engine();
	}

	/**
	 * Handles JSON unit lookup table export.
	 *
	 * @return void
	 */
	public function handle_export_units(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'ems-plugin' ) );
		}

		$engine   = $this->get_portability_engine();
		$json     = $engine->export_units();
		$filename = 'ems-units-backup-' . current_time( 'Y-md-His' ) . '.json';

		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		echo $json;
		exit;
	}

	/**
	 * Handles importing a JSON unit lookup table.
	 *
	 * @return void
	 */
	private function handle_import_units(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'ems-plugin' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( empty( $_FILES['ems_units_backup_file']['tmp_name'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Please upload a unit lookup backup file.', 'ems-plugin' ) . '</p></div>';
			return;
		}

		try {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$file_path = sanitize_text_field( wp_unslash( $_FILES['ems_units_backup_file']['tmp_name'] ) );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$content = file_get_contents( $file_path );
			if ( ! $content ) {
				throw new \Exception( 'Failed to read uploaded file.' );
			}

			$engine = $this->get_portability_engine();
			$engine->import_units( $content );

			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Unit lookup data imported successfully.', 'ems-plugin' ) . '</p></div>';
		} catch ( \Exception $e ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( sprintf( __( 'Import failed: %s', 'ems-plugin' ), $e->getMessage() ) ) . '</p></div>';
		}
	}

	/**
	 * Saves leader invite email template settings.
	 *
	 * @param array $post The POST data.
	 * @return void
	 */
	public function save_leader_invite( array $post ): void {
		if ( isset( $post['ems_leader_invite_email_subject'] ) ) {
			$subject = sanitize_text_field( wp_unslash( (string) $post['ems_leader_invite_email_subject'] ) );
			update_option( 'ems_leader_invite_email_subject', $subject );
		}

		if ( isset( $post['ems_leader_invite_email_reply_to'] ) ) {
			$raw_reply_to = trim( (string) wp_unslash( $post['ems_leader_invite_email_reply_to'] ) );
			$reply_to     = preg_replace( '/[\r\n\t]+/', '', $raw_reply_to );
			$reply_to     = sanitize_text_field( trim( (string) $reply_to ) );
			update_option( 'ems_leader_invite_email_reply_to', $reply_to );
		}

		if ( isset( $post['ems_leader_invite_email_body'] ) ) {
			$raw_body = (string) wp_unslash( $post['ems_leader_invite_email_body'] );
			$body     = sanitize_textarea_field( $raw_body );
			update_option( 'ems_leader_invite_email_body', $body );
		}

		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Leader invitation email settings saved.', 'ems-plugin' ) . '</p></div>';
	}
}
