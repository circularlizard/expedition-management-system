<?php
namespace EMS\Modules\Notifications;

use EMS\Data\Unit_Repository;
use EMS\Modules\Signups\Signup_Chaser_Controller;

/**
 * Central declarative registry for all EMS email templates and their shortcodes.
 */
class Email_Template_Registry {

	public const OPTION_OTP_SUBJECT  = 'ems_otp_email_subject';
	public const OPTION_OTP_REPLY_TO = 'ems_otp_email_reply_to';
	public const OPTION_OTP_BODY     = 'ems_otp_email_body';

	public const DEFAULT_OTP_SUBJECT = '[{{site_name}}] Your Verification Code: {{otp}}';
	public const DEFAULT_OTP_BODY    = "<p>Hello,</p>\n<p>Your verification code is: <strong>{{otp}}</strong></p>\n<p>This code is valid for 30 minutes. If you did not request this code, please ignore this email.</p>\n<p>Regards,<br>{{site_name}}</p>";

	public const OPTION_PLACE_OFFER_SUBJECT      = 'ems_expedition_place_offer_subject';
	public const OPTION_PLACE_OFFER_REPLY_TO     = 'ems_expedition_place_offer_reply_to';
	public const OPTION_PLACE_OFFER_BODY         = 'ems_expedition_place_offer_body';
	public const OPTION_ACCEPTANCE_DEADLINE      = 'ems_expedition_offer_acceptance_deadline';
	public const DEFAULT_ACCEPTANCE_DEADLINE     = '31 Dec';
	public const DEFAULT_PLACE_OFFER_SUBJECT     = '[{{site_name}}] Expedition Place Offer — Team {{team_code}}';
	public const DEFAULT_PLACE_OFFER_BODY        = "<p>Hi {{explorer_name}},</p>\n<p>We are pleased to offer you a place on <strong>Team {{team_code}}</strong> for your upcoming DofE Expedition.</p>\n<p><strong>Expedition Dates:</strong></p>\n<ul>\n<li><strong>Training:</strong> {{training_dates}}</li>\n<li><strong>Practice Expedition:</strong> {{practice_dates}}</li>\n<li><strong>Qualifying Expedition:</strong> {{qualifier_dates}}</li>\n</ul>\n<p><strong>Your Teammates:</strong></p>\n{{teammates_list}}\n{{date_conflict_notice}}\n<p>Please confirm your place via the Explorer Portal by <strong>{{acceptance_deadline}}</strong>:</p>\n<p><a href=\"{{portal_offer_url}}\">{{portal_offer_url}}</a></p>\n<p>Regards,<br>{{site_name}}</p>";

	public const OPTION_OFFER_REMINDER_SUBJECT   = 'ems_place_offer_reminder_subject';
	public const OPTION_OFFER_REMINDER_REPLY_TO  = 'ems_place_offer_reminder_reply_to';
	public const OPTION_OFFER_REMINDER_BODY      = 'ems_place_offer_reminder_body';
	public const DEFAULT_OFFER_REMINDER_SUBJECT  = '[{{site_name}}] Reminder: Confirm Expedition Place Offer — Team {{team_code}}';
	public const DEFAULT_OFFER_REMINDER_BODY     = "<p>Hi {{explorer_name}},</p>\n<p>This is a reminder that your expedition place offer for <strong>Team {{team_code}}</strong> is still awaiting a response from a parent, guardian, or networker.</p>\n<p>Please respond via the Participant Portal by <strong>{{acceptance_deadline}}</strong>:</p>\n<p><a href=\"{{portal_offer_url}}\">{{portal_offer_url}}</a></p>\n<p>Regards,<br>{{site_name}}</p>";

	public const DEFAULT_PLACE_OFFER_PARENT_SUBJECT = '[{{site_name}}] Action Required: Expedition Place Offer for {{explorer_name}} — Team {{team_code}}';
	public const DEFAULT_PLACE_OFFER_PARENT_BODY    = "<p>Hello,</p>\n<p>We are pleased to offer <strong>{{explorer_name}}</strong> a place on <strong>Team {{team_code}}</strong> for their upcoming DofE Expedition.</p>\n<p><strong>Expedition Dates:</strong></p>\n<ul>\n<li><strong>Training:</strong> {{training_dates}}</li>\n<li><strong>Practice Expedition:</strong> {{practice_dates}}</li>\n<li><strong>Qualifying Expedition:</strong> {{qualifier_dates}}</li>\n</ul>\n<p><strong>Teammates:</strong></p>\n{{teammates_list}}\n{{date_conflict_notice}}\n<p>Please respond by <strong>{{acceptance_deadline}}</strong> using one of the options below:</p>\n<p><a href=\"{{offer_accept_url}}\">Accept Place Offer</a> | <a href=\"{{offer_query_url}}\">Query Offer</a> | <a href=\"{{offer_decline_url}}\">Decline Offer</a></p>\n<p>You can also view details in the Participant Portal: <a href=\"{{portal_offer_url}}\">{{portal_offer_url}}</a></p>\n<p>Regards,<br>{{site_name}}</p>";

	public const DEFAULT_PLACE_OFFER_EXPLORER_SUBJECT = '[{{site_name}}] Your Expedition Place Offer — Team {{team_code}}';
	public const DEFAULT_PLACE_OFFER_EXPLORER_BODY    = "<p>Hi {{explorer_name}},</p>\n<p>Great news! You have been allocated a place on <strong>Team {{team_code}}</strong> for your upcoming DofE Expedition.</p>\n<p><strong>Expedition Dates:</strong></p>\n<ul>\n<li><strong>Training:</strong> {{training_dates}}</li>\n<li><strong>Practice Expedition:</strong> {{practice_dates}}</li>\n<li><strong>Qualifying Expedition:</strong> {{qualifier_dates}}</li>\n</ul>\n<p><strong>Your Teammates:</strong></p>\n{{teammates_list}}\n{{date_conflict_notice}}\n<p>Your parent/carer has been sent the formal acceptance link and needs to confirm your place by <strong>{{acceptance_deadline}}</strong>.</p>\n<p>You can view your expedition details in the Explorer Portal: <a href=\"{{portal_offer_url}}\">{{portal_offer_url}}</a></p>\n<p>Regards,<br>{{site_name}}</p>";

	/**
	 * @var array<string, array<string, mixed>>
	 */
	private array $templates = array();

	public function __construct() {
		$this->register_core_templates();
	}

	/**
	 * Resolve the canonical Participant Portal URL.
	 *
	 * Checks the `ems_portal_page_id` option first when WordPress permalink
	 * functions are available, falling back to `home_url( '/expedition-portal/' )`.
	 */
	public static function resolve_portal_url(): string {
		$portal_url = function_exists( 'home_url' )
			? (string) home_url( '/expedition-portal/' )
			: '/expedition-portal/';

		if ( function_exists( 'get_option' ) && function_exists( 'get_permalink' ) ) {
			$portal_page_id = (int) get_option( 'ems_portal_page_id', 0 );
			if ( $portal_page_id > 0 ) {
				$permalink = get_permalink( $portal_page_id );
				if ( $permalink ) {
					$portal_url = (string) $permalink;
				}
			}
		}

		return $portal_url;
	}

	/**
	 * Registers a template definition (or overrides an existing slug).
	 *
	 * @param array<string, mixed> $definition Template definition.
	 */
	public function register_template( array $definition ): void {
		$slug = sanitize_key( (string) ( $definition['slug'] ?? '' ) );
		if ( $slug === '' ) {
			return;
		}
		$definition['slug'] = $slug;
		if ( empty( $definition['addressing_policy_option'] ) ) {
			$definition['addressing_policy_option'] = 'ems_tpl_policy_' . $slug;
		}
		$definition['addressing_policy'] = \EMS\Modules\Notifications\Services\TemplateRecipientResolver::normalizePolicy(
			$definition['addressing_policy'] ?? array()
		);
		$this->templates[ $slug ] = $definition;
	}

	/**
	 * Returns all registered template definitions.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function all(): array {
		return array_values( $this->templates );
	}

	/**
	 * Returns the effective normalized addressing_policy for a template slug,
	 * merging any saved wp_options override over the registry default.
	 *
	 * @param string $slug Template slug.
	 * @return array<string, mixed>
	 */
	public function get_effective_policy( string $slug ): array {
		$def       = $this->get( $slug );
		$default   = is_array( $def ) ? ( $def['addressing_policy'] ?? array() ) : array();
		$policyOpt = is_array( $def ) && ! empty( $def['addressing_policy_option'] )
			? (string) $def['addressing_policy_option']
			: 'ems_tpl_policy_' . sanitize_key( $slug );

		$saved = function_exists( 'get_option' ) ? get_option( $policyOpt, null ) : null;
		if ( is_array( $saved ) ) {
			return \EMS\Modules\Notifications\Services\TemplateRecipientResolver::normalizePolicy( $saved );
		}
		if ( is_string( $saved ) && trim( $saved ) !== '' ) {
			return \EMS\Modules\Notifications\Services\TemplateRecipientResolver::normalizePolicy( $saved );
		}
		return \EMS\Modules\Notifications\Services\TemplateRecipientResolver::normalizePolicy( $default );
	}

	/**
	 * Retrieves a single template definition by slug.
	 *
	 * @param string $slug Template slug.
	 * @return array<string, mixed>|null
	 */
	public function get( string $slug ): ?array {
		$key = sanitize_key( $slug );
		return $this->templates[ $key ] ?? null;
	}

	private function register_core_templates(): void {
		$live_site_name = 'SE Explorer Expeditions';

		$this->register_template(
			array(
				'slug'            => 'leader_invite',
				'label'           => 'Unit Leader Invitation',
				'category'        => 'Unit Leaders',
				'description'     => 'Sent when inviting a unit leader to set their password and access the Unit Leader Dashboard.',
				'subject_option'  => 'ems_leader_invite_email_subject',
				'reply_to_option' => 'ems_leader_invite_email_reply_to',
				'body_option'     => 'ems_leader_invite_email_body',
				'default_subject'   => Unit_Repository::DEFAULT_INVITE_SUBJECT,
				'default_body'      => Unit_Repository::DEFAULT_INVITE_BODY,
				'addressing_policy' => array(
					'primary_to'              => 'unit_leader',
					'cc_rules'                => array( 'linked_parents' => false, 'second_parent' => false ),
					'allow_dispatch_override' => false,
				),
				'tokens'          => array(
					array(
						'token'       => '{{unit_name}}',
						'label'       => 'Assigned Units',
						'description' => 'Formatted list of assigned unit names (e.g. Kelso ESU and Peebles ESU)',
						'example'     => 'Kelso ESU',
					),
					array(
						'token'       => '{{set_password_url}}',
						'label'       => 'Set Password URL',
						'description' => 'Single-use password reset / activation link',
						'example'     => 'https://example.com/wp-login.php?action=rp&key=sample',
					),
					array(
						'token'       => '{{dashboard_url}}',
						'label'       => 'Dashboard URL',
						'description' => 'URL to the front-end Unit Leader Dashboard',
						'example'     => 'https://example.com/leader-dashboard/',
					),
					array(
						'token'       => '{{user_email}}',
						'label'       => 'Leader Email',
						'description' => 'Recipient leader login email address',
						'example'     => 'leader@kelso.scouts.org.uk',
					),
					array(
						'token'       => '{{site_name}}',
						'label'       => 'Site Name',
						'description' => 'WordPress site title',
						'example'     => $live_site_name,
					),
				),
			)
		);

		$this->register_template(
			array(
				'slug'            => 'osm_share_request',
				'label'           => 'OSM Share Request',
				'category'        => 'Signups & Chasers',
				'description'     => 'Sent to unit leaders from the Missing OSM Records tab requesting OSM record sharing.',
				'subject_option'  => Signup_Chaser_Controller::OPTION_OSM_SHARE_SUBJECT,
				'reply_to_option' => Signup_Chaser_Controller::OPTION_OSM_SHARE_REPLY_TO,
				'body_option'     => Signup_Chaser_Controller::OPTION_OSM_SHARE_BODY,
				'default_subject'   => Signup_Chaser_Controller::DEFAULT_OSM_SHARE_SUBJECT,
				'default_body'      => Signup_Chaser_Controller::DEFAULT_OSM_SHARE_BODY,
				'addressing_policy' => array(
					'primary_to'              => 'unit_leader',
					'cc_rules'                => array( 'linked_parents' => false, 'second_parent' => false ),
					'allow_dispatch_override' => true,
				),
				'tokens'          => array(
					array(
						'token'       => '{{unit_name}}',
						'label'       => 'Unit Name',
						'description' => 'Explorer Unit name',
						'example'     => 'Kelso ESU',
					),
					array(
						'token'           => '{{explorer_list_osm}}',
						'label'           => 'Unsynced Explorers List',
						'description'     => 'HTML list of unit explorers not yet synced with OSM, grouped by DofE level and sorted by first name. Supports levels="..." filter.',
						'supports_levels' => true,
						'example'         => '<h4>Bronze</h4><ul><li>Amy Brown</li></ul>',
					),
					array(
						'token'           => '{{explorer_list}}',
						'label'           => 'All Unit Explorers List',
						'description'     => 'HTML list of all signed-up explorers in the unit, grouped by DofE level. Supports levels="..." filter.',
						'supports_levels' => true,
						'example'         => '<h4>Bronze</h4><ul><li>Amy Brown</li><li>Chris Davis</li></ul>',
					),
					array(
						'token'       => '{{explorer_count}}',
						'label'       => 'Unsynced Count',
						'description' => 'Number of unsynced explorers included in the email',
						'example'     => '2',
					),
					array(
						'token'       => '{{leader_email}}',
						'label'       => 'Leader Email',
						'description' => 'Unit leader email address',
						'example'     => 'leader@kelso.scouts.org.uk',
					),
					array(
						'token'       => '{{site_name}}',
						'label'       => 'Site Name',
						'description' => 'WordPress site title',
						'example'     => $live_site_name,
					),
				),
			)
		);

		$this->register_template(
			array(
				'slug'            => 'unpaired_chase',
				'label'           => 'Unpaired Signups Chase',
				'category'        => 'Signups & Chasers',
				'description'     => 'Sent to unit leaders from the Unpaired Signups tab to follow up explorers missing either a Place or Expedition form.',
				'subject_option'  => Signup_Chaser_Controller::OPTION_UNPAIRED_SUBJECT,
				'reply_to_option' => Signup_Chaser_Controller::OPTION_UNPAIRED_REPLY_TO,
				'body_option'     => Signup_Chaser_Controller::OPTION_UNPAIRED_BODY,
				'default_subject'   => Signup_Chaser_Controller::DEFAULT_UNPAIRED_SUBJECT,
				'default_body'      => Signup_Chaser_Controller::DEFAULT_UNPAIRED_BODY,
				'addressing_policy' => array(
					'primary_to'              => 'unit_leader',
					'cc_rules'                => array( 'linked_parents' => false, 'second_parent' => false ),
					'allow_dispatch_override' => true,
				),
				'tokens'          => array(
					array(
						'token'       => '{{unit_name}}',
						'label'       => 'Unit Name',
						'description' => 'Explorer Unit name',
						'example'     => 'Kelso ESU',
					),
					array(
						'token'           => '{{place_only_explorer_list}}',
						'label'           => 'Place Only Explorers List',
						'description'     => 'HTML list of explorers with a Participant Place signup but no Expedition signup. Supports levels="..." filter.',
						'supports_levels' => true,
						'example'         => '<h4>Bronze</h4><ul><li>Liam Scott</li></ul>',
					),
					array(
						'token'           => '{{exped_only_explorer_list}}',
						'label'           => 'Expedition Only Explorers List',
						'description'     => 'HTML list of explorers with an Expedition signup but no Participant Place signup. Supports levels="..." filter.',
						'supports_levels' => true,
						'example'         => '<h4>Silver</h4><ul><li>Maya Patel</li></ul>',
					),
					array(
						'token'           => '{{explorer_list}}',
						'label'           => 'All Unit Explorers List',
						'description'     => 'HTML list of all signed-up explorers in the unit, grouped by DofE level. Supports levels="..." filter.',
						'supports_levels' => true,
						'example'         => '<h4>Bronze</h4><ul><li>Liam Scott</li></ul>',
					),
					array(
						'token'       => '{{place_only_count}}',
						'label'       => 'Place Only Count',
						'description' => 'Number of Place Only explorers',
						'example'     => '1',
					),
					array(
						'token'       => '{{exped_only_count}}',
						'label'       => 'Expedition Only Count',
						'description' => 'Number of Expedition Only explorers',
						'example'     => '1',
					),
					array(
						'token'       => '{{leader_email}}',
						'label'       => 'Leader Email',
						'description' => 'Unit leader email address',
						'example'     => 'leader@kelso.scouts.org.uk',
					),
					array(
						'token'       => '{{site_name}}',
						'label'       => 'Site Name',
						'description' => 'WordPress site title',
						'example'     => $live_site_name,
					),
				),
			)
		);

		$this->register_template(
			array(
				'slug'            => 'individual_chase',
				'label'           => 'Individual / Parent Anomaly Chase',
				'category'        => 'Signups & Chasers',
				'description'     => 'Sent directly to an Explorer and/or Parent/Guardian from the Anomalies & Chasers screen.',
				'subject_option'  => Signup_Chaser_Controller::OPTION_INDIVIDUAL_CHASE_SUBJECT,
				'reply_to_option' => Signup_Chaser_Controller::OPTION_INDIVIDUAL_CHASE_REPLY_TO,
				'body_option'     => Signup_Chaser_Controller::OPTION_INDIVIDUAL_CHASE_BODY,
				'default_subject'   => Signup_Chaser_Controller::DEFAULT_INDIVIDUAL_CHASE_SUBJECT,
				'default_body'      => Signup_Chaser_Controller::DEFAULT_INDIVIDUAL_CHASE_BODY,
				'addressing_policy' => array(
					'primary_to'              => 'explorer',
					'cc_rules'                => array( 'linked_parents' => true, 'second_parent' => true ),
					'allow_dispatch_override' => true,
				),
				'tokens'          => array(
					array(
						'token'       => '{{explorer_name}}',
						'label'       => 'Explorer Name',
						'description' => 'Full name of the explorer',
						'example'     => 'Amy Brown',
					),
					array(
						'token'       => '{{explorer_first_name}}',
						'label'       => 'Explorer First Name',
						'description' => 'First name of the explorer',
						'example'     => 'Amy',
					),
					array(
						'token'       => '{{dofe_level}}',
						'label'       => 'DofE Level',
						'description' => 'Explorer DofE award level',
						'example'     => 'Bronze',
					),
					array(
						'token'       => '{{unit_name}}',
						'label'       => 'Unit Name',
						'description' => 'Explorer Unit name',
						'example'     => 'Kelso ESU',
					),
					array(
						'token'       => '{{anomalies_list}}',
						'label'       => 'Anomalies List',
						'description' => 'Comma-separated list of detected anomaly labels for this explorer',
						'example'     => 'Place Without Expedition, Missing eDofE',
					),
					array(
						'token'       => '{{site_name}}',
						'label'       => 'Site Name',
						'description' => 'WordPress site title',
						'example'     => $live_site_name,
					),
				),
			)
		);

		$this->register_template(
			array(
				'slug'            => 'fluent_otp',
				'label'           => 'Email OTP Verification',
				'category'        => 'System & Verification',
				'description'     => 'Sent when an applicant verifies their email address via OTP during Fluent Forms signup.',
				'subject_option'  => self::OPTION_OTP_SUBJECT,
				'reply_to_option' => self::OPTION_OTP_REPLY_TO,
				'body_option'     => self::OPTION_OTP_BODY,
				'default_subject'   => self::DEFAULT_OTP_SUBJECT,
				'default_body'      => self::DEFAULT_OTP_BODY,
				'addressing_policy' => array(
					'primary_to'              => 'explorer',
					'cc_rules'                => array( 'linked_parents' => false, 'second_parent' => false ),
					'allow_dispatch_override' => false,
				),
				'tokens'          => array(
					array(
						'token'       => '{{otp}}',
						'label'       => 'Verification Code',
						'description' => '6-digit one-time verification code',
						'example'     => '482910',
					),
					array(
						'token'       => '{{site_name}}',
						'label'       => 'Site Name',
						'description' => 'WordPress site title',
						'example'     => $live_site_name,
					),
				),
			)
		);

		$this->register_template(
			array(
				'slug'            => 'expedition_place_offer',
				'label'           => 'Expedition Place Offer',
				'category'        => 'Expeditions & Teams',
				'description'     => 'Sent manually to explorers (and CC parent/guardian) offering their Practice and/or Qualifying expedition team place.',
				'subject_option'  => self::OPTION_PLACE_OFFER_SUBJECT,
				'reply_to_option' => self::OPTION_PLACE_OFFER_REPLY_TO,
				'body_option'     => self::OPTION_PLACE_OFFER_BODY,
				'default_subject'   => self::DEFAULT_PLACE_OFFER_SUBJECT,
				'default_body'      => self::DEFAULT_PLACE_OFFER_BODY,
				'addressing_policy' => array(
					'primary_to'              => 'parent',
					'cc_rules'                => array( 'linked_parents' => false, 'second_parent' => true ),
					'allow_dispatch_override' => true,
				),
				'tokens'          => array(
					array(
						'token'       => '{{explorer_name}}',
						'label'       => 'Explorer Name',
						'description' => 'Full name of the explorer',
						'example'     => 'Amy Brown',
					),
					array(
						'token'       => '{{team_code}}',
						'label'       => 'Team Code',
						'description' => 'Assigned team code or cohort name',
						'example'     => 'B-FOOT-01',
					),
					array(
						'token'       => '{{training_dates}}',
						'label'       => 'Training Dates',
						'description' => 'Formatted Training event dates and times (or TBC / Not assigned)',
						'example'     => '8 May 2027 (09:00 – 17:00)',
					),
					array(
						'token'       => '{{practice_dates}}',
						'label'       => 'Practice Dates',
						'description' => 'Formatted Practice expedition dates and times (or TBC / Not assigned)',
						'example'     => '16–17 May 2026 (09:00 – 17:00)',
					),
					array(
						'token'       => '{{qualifier_dates}}',
						'label'       => 'Qualifier Dates',
						'description' => 'Formatted Qualifying expedition dates and times (or TBC / Not assigned)',
						'example'     => '20–21 Jun 2026 (09:00 – 17:00)',
					),
					array(
						'token'       => '{{expedition_cost}}',
						'label'       => 'Expedition Cost',
						'description' => 'Programme/expedition cost from the aligned Qualifying expedition (blank if unaligned or unset)',
						'example'     => '£120–150',
					),
					array(
						'token'       => '{{teammates_list}}',
						'label'       => 'Teammates List',
						'description' => 'HTML list of other explorers in the same cohort/team',
						'example'     => '<ul><li>Chris Davis</li><li>Liam Scott</li></ul>',
					),
					array(
						'token'       => '{{date_conflict_notice}}',
						'label'       => 'Date Conflict Notice',
						'description' => 'Optional notice shown when the explorer has a pending date conflict',
						'example'     => '<p><strong>Note:</strong> A date conflict is currently flagged for review.</p>',
					),
					array(
						'token'       => '{{portal_offer_url}}',
						'label'       => 'Portal Offer URL',
						'description' => 'Link to the Participant Portal to accept or query the offer',
						'example'     => 'https://example.com/expedition-portal/',
					),
					array(
						'token'       => '{{acceptance_deadline}}',
						'label'       => 'Acceptance Deadline',
						'description' => 'Deadline date for confirming the expedition place (defaults to 31 Dec)',
						'example'     => self::DEFAULT_ACCEPTANCE_DEADLINE,
					),
					array(
						'token'       => '{{site_name}}',
						'label'       => 'Site Name',
						'description' => 'WordPress site title',
						'example'     => $live_site_name,
					),
				),
			)
		);

		$this->register_template(
			array(
				'slug'            => 'place_offer_reminder',
				'label'           => 'Place Offer Deadline Reminder',
				'category'        => 'Expeditions & Teams',
				'description'     => 'Automated daily cron reminder sent 3 days before and on the configured Place Offer communicated deadline for pending offers.',
				'subject_option'  => self::OPTION_OFFER_REMINDER_SUBJECT,
				'reply_to_option' => self::OPTION_OFFER_REMINDER_REPLY_TO,
				'body_option'     => self::OPTION_OFFER_REMINDER_BODY,
				'default_subject' => self::DEFAULT_OFFER_REMINDER_SUBJECT,
				'default_body'    => self::DEFAULT_OFFER_REMINDER_BODY,
				'tokens'          => array(
					array(
						'token'       => '{{explorer_name}}',
						'label'       => 'Explorer Name',
						'description' => 'Full name of the explorer',
						'example'     => 'Amy Brown',
					),
					array(
						'token'       => '{{team_code}}',
						'label'       => 'Team Code',
						'description' => 'Assigned team code',
						'example'     => 'B-FOOT-01',
					),
					array(
						'token'       => '{{acceptance_deadline}}',
						'label'       => 'Communicated Deadline',
						'description' => 'Configured communicated deadline date',
						'example'     => '2026-12-15',
					),
					array(
						'token'       => '{{portal_offer_url}}',
						'label'       => 'Portal Offer URL',
						'description' => 'Link to the Participant Portal',
						'example'     => 'https://example.com/expedition-portal/',
					),
					array(
						'token'       => '{{expedition_cost}}',
						'label'       => 'Expedition Cost',
						'description' => 'Programme/expedition cost from the aligned Qualifying expedition (blank if unaligned or unset)',
						'example'     => '£120–150',
					),
					array(
						'token'       => '{{site_name}}',
						'label'       => 'Site Name',
						'description' => 'WordPress site title',
						'example'     => $live_site_name,
					),
				),
				'addressing_policy' => array(
					'primary_to'              => 'parent',
					'cc_rules'                => array( 'linked_parents' => true, 'second_parent' => true ),
					'allow_dispatch_override' => false,
				),
			)
		);

		$this->register_system_broadcast_and_offer_templates( $live_site_name );
	}

	private function register_system_broadcast_and_offer_templates( string $live_site_name ): void {
		$commonOfferTokens = array(
			array( 'token' => '{{explorer_name}}', 'label' => 'Explorer Name', 'description' => 'Full name of the explorer', 'example' => 'Amy Brown' ),
			array( 'token' => '{{team_code}}', 'label' => 'Team Code', 'description' => 'Assigned team code', 'example' => 'B-FOOT-01' ),
			array( 'token' => '{{training_dates}}', 'label' => 'Training Dates', 'description' => 'Training event dates and times', 'example' => '8 May 2027 (09:00 – 17:00)' ),
			array( 'token' => '{{practice_dates}}', 'label' => 'Practice Dates', 'description' => 'Practice expedition dates and times', 'example' => '16–17 May 2026 (09:00 – 17:00)' ),
			array( 'token' => '{{qualifier_dates}}', 'label' => 'Qualifier Dates', 'description' => 'Qualifying expedition dates and times', 'example' => '20–21 Jun 2026 (09:00 – 17:00)' ),
			array( 'token' => '{{expedition_cost}}', 'label' => 'Expedition Cost', 'description' => 'Programme/expedition cost from the aligned Qualifying expedition (blank if unaligned or unset)', 'example' => '£120–150' ),
			array( 'token' => '{{teammates_list}}', 'label' => 'Teammates List', 'description' => 'HTML list of teammates', 'example' => '<ul><li>Chris Davis</li></ul>' ),
			array( 'token' => '{{date_conflict_notice}}', 'label' => 'Date Conflict Notice', 'description' => 'Optional date conflict notice', 'example' => '' ),
			array( 'token' => '{{portal_offer_url}}', 'label' => 'Portal Offer URL', 'description' => 'Link to the Participant Portal', 'example' => 'https://example.com/expedition-portal/' ),
			array( 'token' => '{{acceptance_deadline}}', 'label' => 'Acceptance Deadline', 'description' => 'Deadline date', 'example' => self::DEFAULT_ACCEPTANCE_DEADLINE ),
			array( 'token' => '{{site_name}}', 'label' => 'Site Name', 'description' => 'WordPress site title', 'example' => $live_site_name ),
		);

		$this->register_template(
			array(
				'slug'              => 'expedition_place_offer_parent',
				'label'             => 'Expedition Place Offer (Parent / Networker)',
				'category'          => 'Expeditions & Teams',
				'description'       => 'Consent-gated Place Offer sent to Parents/Carers (or adult Networkers) containing signed Accept/Query/Decline links.',
				'subject_option'    => 'ems_expedition_place_offer_parent_subject',
				'reply_to_option'   => 'ems_expedition_place_offer_parent_reply_to',
				'body_option'       => 'ems_expedition_place_offer_parent_body',
				'default_subject'   => self::DEFAULT_PLACE_OFFER_PARENT_SUBJECT,
				'default_body'      => self::DEFAULT_PLACE_OFFER_PARENT_BODY,
				'addressing_policy' => array(
					'primary_to'              => 'parent',
					'cc_rules'                => array( 'linked_parents' => false, 'second_parent' => true ),
					'bcc_rules'               => array( 'unit_leader' => false, 'assigned_lic' => false, 'shared_mailbox' => false ),
					'leader_copy_mode'        => 'single_digest',
					'allow_dispatch_override' => true,
				),
				'tokens'            => array_merge(
					$commonOfferTokens,
					array(
						array( 'token' => '{{offer_accept_url}}', 'label' => 'Accept Offer URL', 'description' => 'Signed link to accept offer', 'example' => 'https://example.com/expedition-offer/?action=accept' ),
						array( 'token' => '{{offer_query_url}}', 'label' => 'Query Offer URL', 'description' => 'Signed link to query offer', 'example' => 'https://example.com/expedition-offer/?action=query' ),
						array( 'token' => '{{offer_decline_url}}', 'label' => 'Decline Offer URL', 'description' => 'Signed link to decline offer', 'example' => 'https://example.com/expedition-offer/?action=decline' ),
					)
				),
			)
		);

		$this->register_template(
			array(
				'slug'              => 'expedition_place_offer_explorer',
				'label'             => 'Expedition Place Offer (Under-18 Explorer Info Only)',
				'category'          => 'Expeditions & Teams',
				'description'       => 'Informational Place Offer sent to under-18 Explorers with a distinct email address. Contains zero action links.',
				'subject_option'    => 'ems_expedition_place_offer_explorer_subject',
				'reply_to_option'   => 'ems_expedition_place_offer_explorer_reply_to',
				'body_option'       => 'ems_expedition_place_offer_explorer_body',
				'default_subject'   => self::DEFAULT_PLACE_OFFER_EXPLORER_SUBJECT,
				'default_body'      => self::DEFAULT_PLACE_OFFER_EXPLORER_BODY,
				'addressing_policy' => array(
					'primary_to'              => 'explorer',
					'cc_rules'                => array( 'linked_parents' => false, 'second_parent' => false ),
					'bcc_rules'               => array( 'unit_leader' => false, 'assigned_lic' => false, 'shared_mailbox' => false ),
					'leader_copy_mode'        => 'single_digest',
					'allow_dispatch_override' => false,
				),
				'tokens'            => $commonOfferTokens,
			)
		);

		$this->register_template(
			array(
				'slug'              => 'offer_response_receipt',
				'label'             => 'Place Offer Response Receipt',
				'category'          => 'Expeditions & Teams',
				'description'       => 'Confirmation receipt sent to Explorer and linked Parent(s) after responding to a Place Offer.',
				'subject_option'    => 'ems_offer_response_receipt_subject',
				'reply_to_option'   => 'ems_offer_response_receipt_reply_to',
				'body_option'       => 'ems_offer_response_receipt_body',
				'default_subject'   => '[{{site_name}}] Place Offer Response Recorded ({{offer_status}}) — Team {{team_code}}',
				'default_body'      => "<p>Hello,</p>\n<p>We have recorded a response of <strong>{{offer_status}}</strong> for <strong>{{explorer_name}}</strong> on <strong>Team {{team_code}}</strong>.</p>\n<p><strong>Recorded via:</strong> {{responded_actor_role}}</p>\n<p>Regards,<br>{{site_name}}</p>",
				'addressing_policy' => array(
					'primary_to'              => 'explorer',
					'cc_rules'                => array( 'linked_parents' => true, 'second_parent' => true ),
					'allow_dispatch_override' => false,
				),
				'tokens'            => array(
					array( 'token' => '{{explorer_name}}', 'label' => 'Explorer Name', 'description' => 'Full name', 'example' => 'Amy Brown' ),
					array( 'token' => '{{team_code}}', 'label' => 'Team Code', 'description' => 'Team code', 'example' => 'B-FOOT-01' ),
					array( 'token' => '{{offer_status}}', 'label' => 'Offer Status', 'description' => 'accepted / queried / declined', 'example' => 'accepted' ),
					array( 'token' => '{{responded_actor_role}}', 'label' => 'Actor Role', 'description' => 'parent / networker', 'example' => 'parent' ),
					array( 'token' => '{{expedition_cost}}', 'label' => 'Expedition Cost', 'description' => 'Programme/expedition cost from the aligned Qualifying expedition (blank if unaligned or unset)', 'example' => '£120–150' ),
					array( 'token' => '{{site_name}}', 'label' => 'Site Name', 'description' => 'Site title', 'example' => $live_site_name ),
				),
			)
		);

		$this->register_template(
			array(
				'slug'              => 'offer_queried_admin',
				'label'             => 'Place Offer Queried (Admin Alert)',
				'category'          => 'Expeditions & Teams',
				'description'       => 'Alert sent to the shared expeditions mailbox when a Parent or Networker queries a Place Offer.',
				'subject_option'    => 'ems_offer_queried_admin_subject',
				'reply_to_option'   => 'ems_offer_queried_admin_reply_to',
				'body_option'       => 'ems_offer_queried_admin_body',
				'default_subject'   => '[{{site_name}}] Place Offer Queried — {{explorer_name}} (Team {{team_code}})',
				'default_body'      => "<p>A Place Offer has been queried:</p>\n<ul><li><strong>Explorer:</strong> {{explorer_name}}</li><li><strong>Team:</strong> {{team_code}}</li><li><strong>Note:</strong> {{query_message}}</li></ul>",
				'addressing_policy' => array(
					'primary_to'              => 'admin',
					'cc_rules'                => array( 'linked_parents' => false, 'second_parent' => false ),
					'allow_dispatch_override' => false,
				),
				'tokens'            => array(
					array( 'token' => '{{explorer_name}}', 'label' => 'Explorer Name', 'description' => 'Full name', 'example' => 'Amy Brown' ),
					array( 'token' => '{{team_code}}', 'label' => 'Team Code', 'description' => 'Team code', 'example' => 'B-FOOT-01' ),
					array( 'token' => '{{query_message}}', 'label' => 'Query Message', 'description' => 'Query note submitted', 'example' => 'Date clash with exams' ),
					array( 'token' => '{{site_name}}', 'label' => 'Site Name', 'description' => 'Site title', 'example' => $live_site_name ),
				),
			)
		);

		$this->register_template(
			array(
				'slug'              => 'general_cohort_update',
				'label'             => 'General Cohort Update',
				'category'          => 'Broadcasts & Updates',
				'description'       => 'Manual cohort-wide broadcast sent individually to each Explorer with linked Parent(s) in CC.',
				'subject_option'    => 'ems_general_cohort_update_subject',
				'reply_to_option'   => 'ems_general_cohort_update_reply_to',
				'body_option'       => 'ems_general_cohort_update_body',
				'default_subject'   => '[{{site_name}}] {{dofe_level}} Expedition Update',
				'default_body'      => "<p>Hi {{explorer_name}},</p>\n<p>Here is an important update regarding your upcoming {{dofe_level}} ({{transport_mode}}) expedition.</p>\n<p>Visit the Explorer Portal anytime: <a href=\"{{portal_url}}\">{{portal_url}}</a></p>\n<p>Regards,<br>{{site_name}}</p>",
				'addressing_policy' => array(
					'primary_to'              => 'explorer',
					'cc_rules'                => array( 'linked_parents' => true, 'second_parent' => true ),
					'bcc_rules'               => array( 'unit_leader' => false, 'assigned_lic' => false, 'shared_mailbox' => false ),
					'leader_copy_mode'        => 'single_digest',
					'allow_dispatch_override' => true,
				),
				'tokens'            => array(
					array( 'token' => '{{explorer_name}}', 'label' => 'Explorer Name', 'description' => 'Full name', 'example' => 'Amy Brown' ),
					array( 'token' => '{{dofe_level}}', 'label' => 'DofE Level', 'description' => 'Award level', 'example' => 'Silver' ),
					array( 'token' => '{{transport_mode}}', 'label' => 'Transport Mode', 'description' => 'Transport mode', 'example' => 'Foot' ),
					array( 'token' => '{{unit_name}}', 'label' => 'Unit Name', 'description' => 'Explorer Unit name', 'example' => 'Kelso ESU' ),
					array( 'token' => '{{team_code}}', 'label' => 'Team Code', 'description' => 'Assigned team code', 'example' => 'S-FOOT-01' ),
					array( 'token' => '{{portal_url}}', 'label' => 'Portal URL', 'description' => 'Participant Portal URL', 'example' => 'https://example.com/expedition-portal/' ),
					array( 'token' => '{{site_name}}', 'label' => 'Site Name', 'description' => 'Site title', 'example' => $live_site_name ),
				),
			)
		);

		$this->register_template(
			array(
				'slug'              => 'team_update',
				'label'             => 'Team Update',
				'category'          => 'Broadcasts & Updates',
				'description'       => 'Manual team-specific broadcast sent individually to each team member with linked Parent(s) in CC and 1 LiC summary copy.',
				'subject_option'    => 'ems_team_update_subject',
				'reply_to_option'   => 'ems_team_update_reply_to',
				'body_option'       => 'ems_team_update_body',
				'default_subject'   => '[{{site_name}}] Team {{team_code}} Update',
				'default_body'      => "<p>Hi {{explorer_name}},</p>\n<p>Here is an update for <strong>Team {{team_code}}</strong>.</p>\n<p>Regards,<br>{{site_name}}</p>",
				'addressing_policy' => array(
					'primary_to'              => 'explorer',
					'cc_rules'                => array( 'linked_parents' => true, 'second_parent' => true ),
					'bcc_rules'               => array( 'assigned_lic' => true ),
					'leader_copy_mode'        => 'single_digest',
					'allow_dispatch_override' => true,
				),
				'tokens'            => array(
					array( 'token' => '{{explorer_name}}', 'label' => 'Explorer Name', 'description' => 'Full name', 'example' => 'Amy Brown' ),
					array( 'token' => '{{team_code}}', 'label' => 'Team Code', 'description' => 'Team code', 'example' => 'S-FOOT-01' ),
					array( 'token' => '{{portal_url}}', 'label' => 'Portal URL', 'description' => 'Participant Portal URL', 'example' => 'https://example.com/expedition-portal/' ),
					array( 'token' => '{{site_name}}', 'label' => 'Site Name', 'description' => 'Site title', 'example' => $live_site_name ),
				),
			)
		);

		$this->register_template(
			array(
				'slug'              => 'signup_received',
				'label'             => 'Sign-up Received Confirmation',
				'category'          => 'Signups & Chasers',
				'description'       => 'Transactional confirmation sent to Explorer and linked Parent(s) when a sign-up is received.',
				'subject_option'    => 'ems_signup_received_subject',
				'reply_to_option'   => 'ems_signup_received_reply_to',
				'body_option'       => 'ems_signup_received_body',
				'default_subject'   => '[{{site_name}}] Sign-up Received — {{explorer_name}}',
				'default_body'      => "<p>Hi {{explorer_name}},</p>\n<p>Thank you for submitting your {{dofe_level}} sign-up.</p>\n<p>Regards,<br>{{site_name}}</p>",
				'addressing_policy' => array(
					'primary_to'              => 'explorer',
					'cc_rules'                => array( 'linked_parents' => true, 'second_parent' => true ),
					'allow_dispatch_override' => false,
				),
				'tokens'            => array(
					array( 'token' => '{{explorer_name}}', 'label' => 'Explorer Name', 'description' => 'Full name', 'example' => 'Amy Brown' ),
					array( 'token' => '{{dofe_level}}', 'label' => 'DofE Level', 'description' => 'Award level', 'example' => 'Silver' ),
					array( 'token' => '{{site_name}}', 'label' => 'Site Name', 'description' => 'Site title', 'example' => $live_site_name ),
				),
			)
		);

		$this->register_template(
			array(
				'slug'              => 'signup_chaser',
				'label'             => 'Sign-up Chaser',
				'category'          => 'Signups & Chasers',
				'description'       => 'Chaser sent to Explorers with linked Parent(s) in CC and Unit Leader digest copy.',
				'subject_option'    => 'ems_signup_chaser_subject',
				'reply_to_option'   => 'ems_signup_chaser_reply_to',
				'body_option'       => 'ems_signup_chaser_body',
				'default_subject'   => '[{{site_name}}] Action Required: Complete Your {{dofe_level}} Sign-up',
				'default_body'      => "<p>Hi {{explorer_name}},</p>\n<p>Please complete your outstanding {{dofe_level}} sign-up step.</p>\n<p>Regards,<br>{{site_name}}</p>",
				'addressing_policy' => array(
					'primary_to'              => 'explorer',
					'cc_rules'                => array( 'linked_parents' => true, 'second_parent' => true ),
					'bcc_rules'               => array( 'unit_leader' => true ),
					'leader_copy_mode'        => 'single_digest',
					'allow_dispatch_override' => true,
				),
				'tokens'            => array(
					array( 'token' => '{{explorer_name}}', 'label' => 'Explorer Name', 'description' => 'Full name', 'example' => 'Amy Brown' ),
					array( 'token' => '{{dofe_level}}', 'label' => 'DofE Level', 'description' => 'Award level', 'example' => 'Silver' ),
					array( 'token' => '{{site_name}}', 'label' => 'Site Name', 'description' => 'Site title', 'example' => $live_site_name ),
				),
			)
		);

		$this->register_template(
			array(
				'slug'              => 'training_reminder',
				'label'             => 'Training Reminder',
				'category'          => 'Expeditions & Teams',
				'description'       => 'Automated reminder for outstanding online training modules.',
				'subject_option'    => 'ems_training_reminder_subject',
				'reply_to_option'   => 'ems_training_reminder_reply_to',
				'body_option'       => 'ems_training_reminder_body',
				'default_subject'   => '[{{site_name}}] Training Reminder — {{explorer_name}}',
				'default_body'      => "<p>Hi {{explorer_name}},</p>\n<p>Please ensure your required DofE expedition training modules are completed before your expedition.</p>\n<p>Regards,<br>{{site_name}}</p>",
				'addressing_policy' => array(
					'primary_to'              => 'explorer',
					'cc_rules'                => array( 'linked_parents' => true, 'second_parent' => true ),
					'allow_dispatch_override' => false,
				),
				'tokens'            => array(
					array( 'token' => '{{explorer_name}}', 'label' => 'Explorer Name', 'description' => 'Full name', 'example' => 'Amy Brown' ),
					array( 'token' => '{{site_name}}', 'label' => 'Site Name', 'description' => 'Site title', 'example' => $live_site_name ),
				),
			)
		);

		$this->register_template(
			array(
				'slug'              => 'route_card_due',
				'label'             => 'Route Card Due Reminder',
				'category'          => 'Route Cards',
				'description'       => 'Automated reminder for teams whose route card is approaching its communicated deadline.',
				'subject_option'    => 'ems_route_card_due_subject',
				'reply_to_option'   => 'ems_route_card_due_reply_to',
				'body_option'       => 'ems_route_card_due_body',
				'default_subject'   => '[{{site_name}}] Route Card Reminder — Team {{team_code}}',
				'default_body'      => "<p>Hi {{explorer_name}},</p>\n<p>This is a friendly reminder that your Route Card for <strong>Team {{team_code}}</strong> is due by <strong>{{route_deadline}}</strong>.</p>\n<p><a href=\"{{portal_url}}\">{{portal_url}}</a></p>\n<p>Regards,<br>{{site_name}}</p>",
				'addressing_policy' => array(
					'primary_to'              => 'explorer',
					'cc_rules'                => array( 'linked_parents' => true, 'second_parent' => true ),
					'bcc_rules'               => array( 'assigned_lic' => true ),
					'leader_copy_mode'        => 'single_digest',
					'allow_dispatch_override' => false,
				),
				'tokens'            => array(
					array( 'token' => '{{explorer_name}}', 'label' => 'Explorer Name', 'description' => 'Full name', 'example' => 'Amy Brown' ),
					array( 'token' => '{{team_code}}', 'label' => 'Team Code', 'description' => 'Team code', 'example' => 'S-FOOT-01' ),
					array( 'token' => '{{route_deadline}}', 'label' => 'Route Deadline', 'description' => 'Route deadline date', 'example' => '2026-05-01' ),
					array( 'token' => '{{portal_url}}', 'label' => 'Portal URL', 'description' => 'Portal URL', 'example' => 'https://example.com/expedition-portal/' ),
					array( 'token' => '{{site_name}}', 'label' => 'Site Name', 'description' => 'Site title', 'example' => $live_site_name ),
				),
			)
		);

		$this->register_template(
			array(
				'slug'              => 'route_card_submitted',
				'label'             => 'Route Card Submitted',
				'category'          => 'Route Cards',
				'description'       => 'Notification sent to the assigned Leader in Charge (CC shared mailbox) when a team submits a route card.',
				'subject_option'    => 'ems_route_card_submitted_subject',
				'reply_to_option'   => 'ems_route_card_submitted_reply_to',
				'body_option'       => 'ems_route_card_submitted_body',
				'default_subject'   => '[{{site_name}}] Route Card Submitted — Team {{team_code}}',
				'default_body'      => "<p>Team <strong>{{team_code}}</strong> has submitted a route card for review.</p>",
				'addressing_policy' => array(
					'primary_to'              => 'lic',
					'cc_rules'                => array( 'linked_parents' => false, 'second_parent' => false, 'custom_emails' => array( 'expeditions@sesscouts.org.uk' ) ),
					'allow_dispatch_override' => false,
				),
				'tokens'            => array(
					array( 'token' => '{{team_code}}', 'label' => 'Team Code', 'description' => 'Team code', 'example' => 'S-FOOT-01' ),
					array( 'token' => '{{site_name}}', 'label' => 'Site Name', 'description' => 'Site title', 'example' => $live_site_name ),
				),
			)
		);

		$this->register_template(
			array(
				'slug'              => 'route_card_reviewed',
				'label'             => 'Route Card Reviewed',
				'category'          => 'Route Cards',
				'description'       => 'Notification sent to Explorers (CC linked Parents, BCC LiC digest) when a route card is reviewed.',
				'subject_option'    => 'ems_route_card_reviewed_subject',
				'reply_to_option'   => 'ems_route_card_reviewed_reply_to',
				'body_option'       => 'ems_route_card_reviewed_body',
				'default_subject'   => '[{{site_name}}] Route Card Reviewed — Team {{team_code}}',
				'default_body'      => "<p>Hi {{explorer_name}},</p>\n<p>Your route card for <strong>Team {{team_code}}</strong> has been reviewed. Please check the Explorer Portal for details.</p>\n<p>Regards,<br>{{site_name}}</p>",
				'addressing_policy' => array(
					'primary_to'              => 'explorer',
					'cc_rules'                => array( 'linked_parents' => true, 'second_parent' => true ),
					'bcc_rules'               => array( 'assigned_lic' => true ),
					'leader_copy_mode'        => 'single_digest',
					'allow_dispatch_override' => false,
				),
				'tokens'            => array(
					array( 'token' => '{{explorer_name}}', 'label' => 'Explorer Name', 'description' => 'Full name', 'example' => 'Amy Brown' ),
					array( 'token' => '{{team_code}}', 'label' => 'Team Code', 'description' => 'Team code', 'example' => 'S-FOOT-01' ),
					array( 'token' => '{{site_name}}', 'label' => 'Site Name', 'description' => 'Site title', 'example' => $live_site_name ),
				),
			)
		);

		$this->register_template(
			array(
				'slug'              => 'volunteer_signup_confirmation',
				'label'             => 'Volunteer Sign-Up Confirmation',
				'category'          => 'Volunteers',
				'description'       => 'Sent to the volunteer when they submit or update their availability and compliance details.',
				'subject_option'    => 'ems_volunteer_signup_confirmation_subject',
				'reply_to_option'   => 'ems_volunteer_signup_confirmation_reply_to',
				'body_option'       => 'ems_volunteer_signup_confirmation_body',
				'default_subject'   => '[{{site_name}}] Volunteer Availability Confirmation',
				'default_body'      => "<p>Hi {{volunteer_name}},</p>\n<p>Thank you for {{action_label}} your volunteer details with {{site_name}}.</p>\n<p><strong>Expedition Availability (Yes / If Needed):</strong></p>\n{{availability_summary}}\n<p><strong>Maximum Event Limits:</strong></p>\n{{event_limits_summary}}\n<p><strong>Non-Event / Support Roles:</strong></p>\n{{non_event_roles_summary}}\n<p><strong>Scouts Role, PVG &amp; Permits:</strong></p>\n{{compliance_summary}}\n<p>You can update your availability or details at any time using your personal link:</p>\n<p><a href=\"{{magic_link_url}}\">{{magic_link_url}}</a></p>\n<p>If you have any questions, please contact us at <a href=\"mailto:expeditions@sesscouts.org.uk\">expeditions@sesscouts.org.uk</a>.</p>\n<p>Regards,<br>{{site_name}}</p>",
				'addressing_policy' => array(
					'primary_to'              => 'volunteer',
					'cc_rules'                => array(),
					'bcc_rules'               => array(),
					'leader_copy_mode'        => 'per_email_bcc',
					'allow_dispatch_override' => false,
					'reply_to'                => 'expeditions@sesscouts.org.uk',
				),
				'tokens'            => array(
					array( 'token' => '{{volunteer_name}}', 'label' => 'Volunteer Name', 'description' => 'Volunteer full name', 'example' => 'Jane Doe' ),
					array( 'token' => '{{action_label}}', 'label' => 'Action Label', 'description' => 'submitting / updating', 'example' => 'submitting' ),
					array( 'token' => '{{availability_summary}}', 'label' => 'Availability Summary', 'description' => 'HTML summary of Yes / If Needed events', 'example' => '<p>None</p>' ),
					array( 'token' => '{{event_limits_summary}}', 'label' => 'Event Limits Summary', 'description' => 'HTML summary of maximum Practice / Qualifier / Total limits', 'example' => '<ul><li>Max Practice: 2</li></ul>' ),
					array( 'token' => '{{non_event_roles_summary}}', 'label' => 'Non-Event Roles', 'description' => 'HTML list of non-event roles', 'example' => '<p>None</p>' ),
					array( 'token' => '{{compliance_summary}}', 'label' => 'Compliance Summary', 'description' => 'HTML summary of adult role, membership, PVG, permits', 'example' => '<ul><li>Adult Role: Yes</li></ul>' ),
					array( 'token' => '{{magic_link_url}}', 'label' => 'Magic Link URL', 'description' => 'Returning portal link', 'example' => 'https://example.org/volunteer-portal/?token=...' ),
					array( 'token' => '{{site_name}}', 'label' => 'Site Name', 'description' => 'Site title', 'example' => $live_site_name ),
				),
			)
		);

		$this->register_template(
			array(
				'slug'              => 'volunteer_signup_admin_notice',
				'label'             => 'Volunteer Sign-Up Admin Notice',
				'category'          => 'Volunteers',
				'description'       => 'Sent to the expedition admin mailbox when a volunteer submits or updates their availability.',
				'subject_option'    => 'ems_volunteer_signup_admin_subject',
				'reply_to_option'   => 'ems_volunteer_signup_admin_reply_to',
				'body_option'       => 'ems_volunteer_signup_admin_body',
				'default_subject'   => '[{{site_name}}] Volunteer {{action_title}}: {{volunteer_name}}',
				'default_body'      => "<p>A volunteer has {{action_label}} their details via the Volunteer Portal.</p>\n<p><strong>Name:</strong> {{volunteer_name}}<br><strong>Email:</strong> {{volunteer_email}}<br><strong>Phone:</strong> {{volunteer_phone}}<br><strong>Pathway:</strong> {{pathway}}</p>\n<p><strong>Expedition Availability:</strong></p>\n{{availability_summary}}\n<p><strong>Maximum Event Limits:</strong></p>\n{{event_limits_summary}}\n<p><strong>Non-Event / Support Roles:</strong></p>\n{{non_event_roles_summary}}\n<p><strong>Scouts Role, PVG &amp; Permits:</strong></p>\n{{compliance_summary}}",
				'addressing_policy' => array(
					'primary_to'              => 'admin',
					'cc_rules'                => array(),
					'bcc_rules'               => array(),
					'leader_copy_mode'        => 'per_email_bcc',
					'allow_dispatch_override' => false,
					'reply_to'                => 'expeditions@sesscouts.org.uk',
				),
				'tokens'            => array(
					array( 'token' => '{{volunteer_name}}', 'label' => 'Volunteer Name', 'description' => 'Volunteer full name', 'example' => 'Jane Doe' ),
					array( 'token' => '{{volunteer_email}}', 'label' => 'Volunteer Email', 'description' => 'Volunteer email', 'example' => 'jane@example.org' ),
					array( 'token' => '{{volunteer_phone}}', 'label' => 'Volunteer Phone', 'description' => 'Volunteer phone', 'example' => '07700 900000' ),
					array( 'token' => '{{action_title}}', 'label' => 'Action Title', 'description' => 'Sign-Up / Update', 'example' => 'Sign-Up' ),
					array( 'token' => '{{action_label}}', 'label' => 'Action Label', 'description' => 'submitted / updated', 'example' => 'submitted' ),
					array( 'token' => '{{pathway}}', 'label' => 'Pathway', 'description' => 'expeditions / non_event / both', 'example' => 'both' ),
					array( 'token' => '{{availability_summary}}', 'label' => 'Availability Summary', 'description' => 'HTML summary', 'example' => '' ),
					array( 'token' => '{{event_limits_summary}}', 'label' => 'Event Limits Summary', 'description' => 'HTML summary of maximum Practice / Qualifier / Total limits', 'example' => '' ),
					array( 'token' => '{{non_event_roles_summary}}', 'label' => 'Non-Event Roles', 'description' => 'HTML list', 'example' => '' ),
					array( 'token' => '{{compliance_summary}}', 'label' => 'Compliance Summary', 'description' => 'HTML summary', 'example' => '' ),
					array( 'token' => '{{site_name}}', 'label' => 'Site Name', 'description' => 'Site title', 'example' => $live_site_name ),
				),
			)
		);
	}
}
