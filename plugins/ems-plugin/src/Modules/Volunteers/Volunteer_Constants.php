<?php
declare(strict_types=1);

namespace EMS\Modules\Volunteers;

/**
 * Canonical constants, permits/qualifications taxonomy, and default options
 * for the Volunteer Portal.
 */
class Volunteer_Constants {

	public const OPTION_NON_EVENT_ROLES = 'ems_volunteer_non_event_roles';
	public const OPTION_ADMIN_EMAIL     = 'ems_volunteer_admin_email';
	public const DEFAULT_ADMIN_EMAIL    = 'expeditions@sesscouts.org.uk';

	public const PATHWAYS = array( 'expeditions', 'non_event', 'both' );
	public const AVAILABILITY_STATUSES = array( 'yes', 'no', 'if_needed' );
	public const ATTENDANCE_SCOPES     = array( 'full', 'partial' );
	public const PVG_STATUSES          = array( 'yes', 'no', 'in_progress' );
	public const ALLOWED_EVENT_STAGES  = array( 'training', 'practice', 'qualifier' );

	/**
	 * Canonical Section 2.4 permits, qualifications & operational licences.
	 * Explicitly excludes winter hillwalking/biking permits and climbing permits.
	 *
	 * @return array<string, string> Slug => Label map.
	 */
	public static function canonical_permits(): array {
		return array(
			// Scouts Hillwalking Permits (Summer)
			'hillwalking_t1_summer_leadership'  => 'Terrain 1 — Leadership',
			'hillwalking_t1_summer_supervisory' => 'Terrain 1 — Supervisory',
			'hillwalking_t2_summer_leadership'  => 'Terrain 2 — Leadership',
			'hillwalking_t2_summer_supervisory' => 'Terrain 2 — Supervisory',
			'hillwalking_summer_restricted'     => 'Restricted Permit',

			// Scouts Biking Permits (Summer / Off-Road Cycling)
			'biking_e1_summer_leadership'       => 'Environment 1 — Leadership',
			'biking_e1_summer_supervisory'      => 'Environment 1 — Supervisory',
			'biking_e2_summer_leadership'       => 'Environment 2 — Leadership',
			'biking_e2_summer_supervisory'      => 'Environment 2 — Supervisory',
			'biking_summer_restricted'          => 'Restricted Permit',

			// Mountain Training / MTA Qualifications
			'mta_lowland_leader'                => 'Lowland Leader (LL)',
			'mta_hill_moorland_leader'          => 'Hill and Moorland Leader (HML)',
			'mta_mountain_leader_summer'        => 'Mountain Leader (ML) Summer',
			'mta_mountain_leader_winter'        => 'Mountain Leader (ML) Winter',

			// Minibus Licence, First Aid & Other
			'minibus_licence'                   => 'Minibus Licence / Driver Status',
			'scouts_first_response'             => 'Scouts First Response',
			'scouts_full_first_aid'             => 'Scouts Full First Aid',
			'first_aid'                         => 'Other First Aid Qualification',
			'dofe_assessor'                     => 'DofE Assessor',
		);
	}

	/**
	 * Returns grouped canonical permits for UI/API consumption.
	 *
	 * @return array<int, array{group: string, items: array<int, array{slug: string, label: string}>}>
	 */
	public static function grouped_permits(): array {
		$all = self::canonical_permits();
		$groups = array(
			'Scouts Hillwalking Permits (Summer)' => array(
				'hillwalking_t1_summer_leadership',
				'hillwalking_t1_summer_supervisory',
				'hillwalking_t2_summer_leadership',
				'hillwalking_t2_summer_supervisory',
				'hillwalking_summer_restricted',
			),
			'Scouts Biking Permits (Summer / Off-Road Cycling)' => array(
				'biking_e1_summer_leadership',
				'biking_e1_summer_supervisory',
				'biking_e2_summer_leadership',
				'biking_e2_summer_supervisory',
				'biking_summer_restricted',
			),
			'Mountain Training / MTA Qualifications' => array(
				'mta_lowland_leader',
				'mta_hill_moorland_leader',
				'mta_mountain_leader_summer',
				'mta_mountain_leader_winter',
			),
			'Minibus Licence, First Aid & Other' => array(
				'minibus_licence',
				'scouts_first_response',
				'scouts_full_first_aid',
				'first_aid',
				'dofe_assessor',
			),
		);

		$result = array();
		foreach ( $groups as $group_label => $slugs ) {
			$items = array();
			foreach ( $slugs as $slug ) {
				if ( isset( $all[ $slug ] ) ) {
					$items[] = array(
						'slug'  => $slug,
						'label' => $all[ $slug ],
					);
				}
			}
			$result[] = array(
				'group' => $group_label,
				'items' => $items,
			);
		}

		return $result;
	}

	/**
	 * Default configurable non-event / support roles registry.
	 *
	 * @return array<int, array{slug: string, label: string, description: string, info_url: string, enabled: bool}>
	 */
	public static function default_non_event_roles(): array {
		return array(
			array(
				'slug'        => 'equipment_kit_support',
				'label'       => 'Equipment & Kit Support',
				'description' => 'Help check, pack, and maintain shared expedition tents, stoves, and safety equipment before and after weekends.',
				'info_url'    => 'https://sesscouts.org.uk/expeditions/',
				'enabled'     => true,
			),
			array(
				'slug'        => 'transport_logistics',
				'label'       => 'Transport & Logistics Support',
				'description' => 'Assist with kit transport, minibus driving, or drop-off/pick-up logistics without needing to camp overnight.',
				'info_url'    => 'https://sesscouts.org.uk/expeditions/',
				'enabled'     => true,
			),
			array(
				'slug'        => 'admin_coordination',
				'label'       => 'Expedition Admin & Coordination',
				'description' => 'Support participant communications, paperwork checks, and pre-expedition administration.',
				'info_url'    => 'https://sesscouts.org.uk/expeditions/',
				'enabled'     => true,
			),
			array(
				'slug'        => 'route_card_reviewer',
				'label'       => 'Route Card & Planning Support',
				'description' => 'Help review Explorer route cards and provide planning feedback ahead of practice and qualifying weekends.',
				'info_url'    => 'https://sesscouts.org.uk/expeditions/',
				'enabled'     => true,
			),
		);
	}

	/**
	 * Normalizes and sanitizes a raw array of non-event role definitions.
	 *
	 * @param array<int, mixed> $roles Raw role entries.
	 * @param bool              $only_enabled Whether to filter to enabled roles only.
	 * @return array<int, array{slug: string, label: string, description: string, info_url: string, enabled: bool}>
	 */
	public static function sanitize_non_event_roles( array $roles, bool $only_enabled = false ): array {
		$normalized = array();
		$seen_slugs = array();
		foreach ( $roles as $role ) {
			if ( ! is_array( $role ) ) {
				continue;
			}
			$slug = sanitize_key( (string) ( $role['slug'] ?? '' ) );
			if ( $slug === '' || isset( $seen_slugs[ $slug ] ) ) {
				continue;
			}
			$seen_slugs[ $slug ] = true;
			$enabled             = (bool) ( $role['enabled'] ?? true );
			if ( $only_enabled && ! $enabled ) {
				continue;
			}
			$raw_url      = (string) ( $role['infoUrl'] ?? $role['info_url'] ?? '' );
			$normalized[] = array(
				'slug'        => $slug,
				'label'       => sanitize_text_field( (string) ( $role['label'] ?? $slug ) ),
				'description' => sanitize_textarea_field( (string) ( $role['description'] ?? '' ) ),
				'info_url'    => esc_url_raw( trim( $raw_url ) ),
				'enabled'     => $enabled,
			);
		}

		return $normalized;
	}

	/**
	 * Returns configured non-event roles from wp_options (falling back to defaults).
	 *
	 * @param bool $only_enabled Whether to filter to enabled roles only.
	 * @return array<int, array{slug: string, label: string, description: string, info_url: string, enabled: bool}>
	 */
	public static function get_non_event_roles( bool $only_enabled = false ): array {
		$roles = function_exists( 'get_option' )
			? get_option( self::OPTION_NON_EVENT_ROLES, null )
			: null;

		if ( ! is_array( $roles ) || empty( $roles ) ) {
			$roles = self::default_non_event_roles();
		}

		return self::sanitize_non_event_roles( $roles, $only_enabled );
	}

	/**
	 * Returns the configured expedition admin mailbox email.
	 */
	public static function get_admin_email(): string {
		$email = function_exists( 'get_option' )
			? trim( (string) get_option( self::OPTION_ADMIN_EMAIL, '' ) )
			: '';

		if ( $email !== '' && filter_var( $email, FILTER_VALIDATE_EMAIL ) !== false ) {
			return strtolower( $email );
		}

		return self::DEFAULT_ADMIN_EMAIL;
	}
}
