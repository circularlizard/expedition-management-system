<?php
namespace EMS\Modules\Notifications;

use EMS\Core\Audit_Logger;
use EMS\Modules\Notifications\Services\TemplateRecipientResolver;

/**
 * REST Controller for viewing, editing, resetting, and testing registered email templates.
 */
class Email_Templates_Controller {

	private Email_Template_Registry $registry;
	private Email_Template_Service $service;

	public function __construct(
		?Email_Template_Registry $registry = null,
		?Email_Template_Service $service = null
	) {
		$this->registry = $registry ?? new Email_Template_Registry();
		$this->service  = $service ?? new Email_Template_Service();
	}

	/**
	 * Registers REST API routes under ems/v1.
	 */
	public function register_routes(): void {
		register_rest_route(
			'ems/v1',
			'/email-templates',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_templates' ),
				'permission_callback' => fn() => current_user_can( 'manage_options' ),
			)
		);

		register_rest_route(
			'ems/v1',
			'/email-templates/(?P<slug>[a-z0-9_-]+)',
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'update_template' ),
				'permission_callback' => fn() => current_user_can( 'manage_options' ),
			)
		);

		register_rest_route(
			'ems/v1',
			'/email-templates/(?P<slug>[a-z0-9_-]+)/reset',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'reset_template' ),
				'permission_callback' => fn() => current_user_can( 'manage_options' ),
			)
		);

		register_rest_route(
			'ems/v1',
			'/email-templates/(?P<slug>[a-z0-9_-]+)/test',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'send_test_email' ),
				'permission_callback' => fn() => current_user_can( 'manage_options' ),
			)
		);

		register_rest_route(
			'ems/v1',
			'/notifications/templates',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'list_templates' ),
					'permission_callback' => fn() => current_user_can( 'manage_options' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create_template' ),
					'permission_callback' => fn() => current_user_can( 'manage_options' ),
				),
			)
		);

		register_rest_route(
			'ems/v1',
			'/notifications/templates/(?P<id>[a-z0-9_-]+)',
			array(
				array(
					'methods'             => 'PATCH,PUT',
					'callback'            => array( $this, 'update_template_by_id' ),
					'permission_callback' => fn() => current_user_can( 'manage_options' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete_template_by_id' ),
					'permission_callback' => fn() => current_user_can( 'manage_options' ),
				),
			)
		);
	}

	/**
	 * Lists all registered email templates with current saved values and available tokens.
	 */
	public function list_templates(): \WP_REST_Response {
		$result = array();
		foreach ( $this->registry->all() as $def ) {
			$result[] = $this->hydrate_template( $def );
		}
		return new \WP_REST_Response( $result, 200 );
	}

	/**
	 * Updates subject, reply_to, and HTML body for a registered template.
	 */
	public function update_template( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$slug = sanitize_key( (string) $request->get_param( 'slug' ) );
		$def  = $this->registry->get( $slug );
		if ( ! $def ) {
			return new \WP_Error( 'ems_template_not_found', 'Email template not found.', array( 'status' => 404 ) );
		}

		$params = $this->extract_params( $request, array( 'subject', 'reply_to', 'body', 'addressing_policy' ) );

		if ( array_key_exists( 'subject', $params ) ) {
			update_option( (string) $def['subject_option'], sanitize_text_field( (string) $params['subject'] ) );
		}
		if ( array_key_exists( 'reply_to', $params ) ) {
			update_option( (string) $def['reply_to_option'], sanitize_text_field( (string) $params['reply_to'] ) );
		}
		if ( array_key_exists( 'body', $params ) ) {
			update_option( (string) $def['body_option'], wp_kses_post( (string) $params['body'] ) );
		}
		if ( array_key_exists( 'addressing_policy', $params ) ) {
			$policyOpt = (string) ( $def['addressing_policy_option'] ?? ( 'ems_tpl_policy_' . $slug ) );
			$cleanPol  = TemplateRecipientResolver::normalizePolicy( $params['addressing_policy'] );
			update_option( $policyOpt, wp_json_encode( $cleanPol ) );
		}

		Audit_Logger::log( 'email_template_updated_' . $slug );

		return new \WP_REST_Response( $this->hydrate_template( $def ), 200 );
	}

	/**
	 * Creates a custom email template with optional addressing_policy JSON.
	 */
	public function create_template( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$params = $this->extract_params( $request, array( 'slug', 'label', 'category', 'description', 'subject', 'reply_to', 'body', 'addressing_policy' ) );
		$slug   = sanitize_key( (string) ( $params['slug'] ?? '' ) );
		if ( $slug === '' ) {
			return new \WP_Error( 'ems_invalid_template_slug', 'Template slug is required.', array( 'status' => 400 ) );
		}

		$policy = TemplateRecipientResolver::normalizePolicy( $params['addressing_policy'] ?? array() );
		$custom = get_option( 'ems_custom_email_templates', array() );
		if ( ! is_array( $custom ) ) {
			$custom = array();
		}

		$custom[ $slug ] = array(
			'slug'                     => $slug,
			'label'                    => sanitize_text_field( (string) ( $params['label'] ?? $slug ) ),
			'category'                 => sanitize_text_field( (string) ( $params['category'] ?? 'Custom' ) ),
			'description'              => sanitize_text_field( (string) ( $params['description'] ?? '' ) ),
			'subject_option'           => 'ems_tpl_subject_' . $slug,
			'reply_to_option'          => 'ems_tpl_reply_to_' . $slug,
			'body_option'              => 'ems_tpl_body_' . $slug,
			'addressing_policy_option' => 'ems_tpl_policy_' . $slug,
			'default_subject'          => sanitize_text_field( (string) ( $params['subject'] ?? '' ) ),
			'default_body'             => wp_kses_post( (string) ( $params['body'] ?? '' ) ),
			'addressing_policy'        => $policy,
			'tokens'                   => array(),
		);

		update_option( 'ems_custom_email_templates', $custom );
		update_option( 'ems_tpl_subject_' . $slug, $custom[ $slug ]['default_subject'] );
		update_option( 'ems_tpl_reply_to_' . $slug, sanitize_text_field( (string) ( $params['reply_to'] ?? '' ) ) );
		update_option( 'ems_tpl_body_' . $slug, $custom[ $slug ]['default_body'] );
		update_option( 'ems_tpl_policy_' . $slug, wp_json_encode( $policy ) );

		$this->registry->register_template( $custom[ $slug ] );
		Audit_Logger::log( 'email_template_created_' . $slug );

		return new \WP_REST_Response( $this->hydrate_template( $custom[ $slug ] ), 201 );
	}

	/**
	 * Updates a template via /notifications/templates/{id} (slug or id).
	 */
	public function update_template_by_id( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$slug = sanitize_key( (string) $request->get_param( 'id' ) );
		$request->set_param( 'slug', $slug );
		return $this->update_template( $request );
	}

	/**
	 * Deletes a custom template via /notifications/templates/{id}.
	 */
	public function delete_template_by_id( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$slug = sanitize_key( (string) $request->get_param( 'id' ) );
		if ( $this->registry->get( $slug ) !== null ) {
			return new \WP_Error( 'ems_cannot_delete_system_template', 'System templates cannot be deleted.', array( 'status' => 403 ) );
		}

		$custom = get_option( 'ems_custom_email_templates', array() );
		if ( ! is_array( $custom ) || ! isset( $custom[ $slug ] ) ) {
			return new \WP_Error( 'ems_template_not_found', 'Email template not found.', array( 'status' => 404 ) );
		}

		unset( $custom[ $slug ] );
		update_option( 'ems_custom_email_templates', $custom );
		Audit_Logger::log( 'email_template_deleted_' . $slug );

		return new \WP_REST_Response( array( 'deleted' => true, 'slug' => $slug ), 200 );
	}

	/**
	 * Resets a registered template back to its default subject, reply_to, and body.
	 */
	public function reset_template( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$slug = sanitize_key( (string) $request->get_param( 'slug' ) );
		$def  = $this->registry->get( $slug );
		if ( ! $def ) {
			return new \WP_Error( 'ems_template_not_found', 'Email template not found.', array( 'status' => 404 ) );
		}

		delete_option( (string) $def['subject_option'] );
		delete_option( (string) $def['reply_to_option'] );
		delete_option( (string) $def['body_option'] );
		delete_option( (string) ( $def['addressing_policy_option'] ?? ( 'ems_tpl_policy_' . $slug ) ) );

		Audit_Logger::log( 'email_template_reset_' . $slug );

		return new \WP_REST_Response( $this->hydrate_template( $def ), 200 );
	}

	/**
	 * Sends a test HTML email for a template using sample token values.
	 */
	public function send_test_email( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$slug = sanitize_key( (string) $request->get_param( 'slug' ) );
		$def  = $this->registry->get( $slug );
		if ( ! $def ) {
			return new \WP_Error( 'ems_template_not_found', 'Email template not found.', array( 'status' => 404 ) );
		}

		$params = $this->extract_params( $request, array( 'to', 'subject', 'reply_to', 'body' ) );

		$to = sanitize_email( (string) ( $params['to'] ?? '' ) );
		if ( $to === '' || ! is_email( $to ) ) {
			return new \WP_Error( 'ems_invalid_recipient', 'Please provide a valid recipient email address.', array( 'status' => 400 ) );
		}

		$live_site_name = function_exists( 'get_bloginfo' ) ? trim( (string) get_bloginfo( 'name' ) ) : '';
		if ( $live_site_name !== '' && function_exists( 'wp_specialchars_decode' ) ) {
			$live_site_name = wp_specialchars_decode( $live_site_name, ENT_QUOTES );
		}

		$sample_tokens = array();
		$sample_names  = array();
		foreach ( (array) ( $def['tokens'] ?? array() ) as $tok ) {
			$raw_token = (string) ( $tok['token'] ?? '' );
			$key       = trim( $raw_token, '{}' );
			if ( $key !== '' ) {
				$example = ( $key === 'site_name' && $live_site_name !== '' )
					? $live_site_name
					: (string) ( $tok['example'] ?? $key );
				$sample_tokens[ $raw_token ] = $example;
				$sample_names[ $key ]        = $example;
			}
		}

		$subject_override = isset( $params['subject'] ) ? sanitize_text_field( (string) $params['subject'] ) : null;
		$body_override    = isset( $params['body'] ) ? wp_kses_post( (string) $params['body'] ) : null;
		$reply_to         = isset( $params['reply_to'] )
			? sanitize_text_field( (string) $params['reply_to'] )
			: (string) get_option( (string) $def['reply_to_option'], '' );

		$raw_subject = $subject_override !== null
			? $subject_override
			: (string) get_option( (string) $def['subject_option'], (string) $def['default_subject'] );
		$raw_body    = $body_override !== null
			? $body_override
			: (string) get_option( (string) $def['body_option'], (string) $def['default_body'] );

		// Expand any parameterized list tokens (e.g. {{explorer_list_osm levels="bronze"}}) with sample HTML.
		$expanded_body = preg_replace_callback(
			'/\{\{\s*([a-z0-9_]+)(?:\s+levels\s*=\s*(["\'])([^"\']*)\2)?\s*\}\}/i',
			static function ( array $matches ) use ( $sample_names ): string {
				$name = strtolower( $matches[1] );
				return $sample_names[ $name ] ?? $matches[0];
			},
			$raw_body
		);
		$raw_body = is_string( $expanded_body ) ? $expanded_body : $raw_body;

		$rendered = $this->service->render( $raw_subject, $raw_body, $sample_tokens );
		$headers  = $this->service->build_headers( (string) $def['reply_to_option'], $sample_tokens, array(), true );
		if ( $reply_to !== '' ) {
			$clean_reply = sanitize_text_field( str_replace( array( "\r", "\n" ), '', $reply_to ) );
			if ( $clean_reply !== '' ) {
				$headers[] = 'Reply-To: ' . $clean_reply;
			}
		}

		$sent = (bool) wp_mail( $to, $rendered['subject'], $rendered['message'], $headers );

		if ( ! $sent ) {
			return new \WP_Error( 'ems_mail_failed', 'Failed to send test email via wp_mail.', array( 'status' => 500 ) );
		}

		return new \WP_REST_Response(
			array(
				'sent'    => true,
				'to'      => $to,
				'subject' => $rendered['subject'],
			),
			200
		);
	}

	/**
	 * Extracts JSON body params or falls back to named WP_REST_Request params.
	 *
	 * @param \WP_REST_Request  $request REST request.
	 * @param array<int,string> $fields  Allowed fallback parameter names.
	 * @return array<string, mixed>
	 */
	private function extract_params( \WP_REST_Request $request, array $fields ): array {
		$params = $request->get_json_params();
		if ( is_array( $params ) && ! empty( $params ) ) {
			return $params;
		}
		$fallback = array();
		foreach ( $fields as $field ) {
			$val = $request->get_param( $field );
			if ( $val !== null ) {
				$fallback[ $field ] = $val;
			}
		}
		return $fallback;
	}

	/**
	 * @param array<string, mixed> $def Template definition.
	 * @return array<string, mixed>
	 */
	private function hydrate_template( array $def ): array {
		$saved_subject  = get_option( (string) $def['subject_option'], false );
		$saved_reply_to = get_option( (string) $def['reply_to_option'], false );
		$saved_body     = get_option( (string) $def['body_option'], false );
		$policy_opt     = (string) ( $def['addressing_policy_option'] ?? ( 'ems_tpl_policy_' . $def['slug'] ) );
		$saved_policy   = get_option( $policy_opt, false );
		$default_policy = TemplateRecipientResolver::normalizePolicy( $def['addressing_policy'] ?? array() );
		$policy         = ( $saved_policy !== false && $saved_policy !== '' )
			? TemplateRecipientResolver::normalizePolicy( $saved_policy )
			: $default_policy;

		return array(
			'slug'              => $def['slug'],
			'label'             => $def['label'],
			'category'          => $def['category'],
			'description'       => $def['description'],
			'subject'           => $saved_subject !== false && $saved_subject !== '' ? (string) $saved_subject : (string) $def['default_subject'],
			'reply_to'          => $saved_reply_to !== false ? (string) $saved_reply_to : '',
			'body'              => $saved_body !== false && $saved_body !== '' ? (string) $saved_body : (string) $def['default_body'],
			'default_subject'   => $def['default_subject'],
			'default_body'      => $def['default_body'],
			'addressing_policy' => $policy,
			'is_customized'     => ( $saved_subject !== false && $saved_subject !== '' ) || ( $saved_body !== false && $saved_body !== '' ) || ( $saved_reply_to !== false && $saved_reply_to !== '' ) || ( $saved_policy !== false && $saved_policy !== '' ),
			'tokens'            => $def['tokens'],
		);
	}
}
