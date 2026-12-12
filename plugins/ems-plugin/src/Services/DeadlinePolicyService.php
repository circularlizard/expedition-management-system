<?php
declare(strict_types=1);

namespace EMS\Services;

/**
 * Manages configurable two-tier deadline policies (communicated soft deadline vs.
 * hard system cutoff, with rolling grace fallback for late allocations).
 */
class DeadlinePolicyService {

	public const OPTION_NAME = 'ems_deadline_policies';
	public const OPTION_OFFER_ACCEPTANCE_DECLARATION = 'ems_offer_acceptance_declaration';
	public const DEFAULT_OFFER_ACCEPTANCE_DECLARATION = 'I confirm that the participant will attend both the Practice and Qualifying expeditions, that parent/carer consent is given (where applicable), and that all required OSM payments and medical/consent details will be completed by the stated deadlines.';
	public const OPTION_OFFER_DECLINE_DISCLAIMER = 'ems_offer_decline_disclaimer';
	public const DEFAULT_OFFER_DECLINE_DISCLAIMER = 'If your plans change, you can update your response any time before the communicated response deadline.';
	public const OPTION_OFFER_CHANGE_RESPONSE_NOTICE = 'ems_offer_change_response_notice';
	public const DEFAULT_OFFER_CHANGE_RESPONSE_NOTICE = 'You can update your response any time up to {{deadline}}.';

	/**
	 * Default policy configuration.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function defaults(): array {
		return array(
			'place_offer' => array(
				'label'             => 'Place Offer Response',
				'communicated_date' => '',
				'hard_cutoff_date'  => '',
				'grace_days'        => 7,
			),
			'route_card'  => array(
				'label'             => 'Route Card Submission',
				'communicated_date' => '',
				'hard_cutoff_date'  => '',
				'grace_days'        => 7,
			),
		);
	}

	/**
	 * Returns normalized deadline policies from WordPress options.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_policies(): array {
		$defaults = self::defaults();
		$stored   = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$result = array();
		foreach ( $defaults as $key => $def ) {
			$row            = isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ? $stored[ $key ] : array();
			$result[ $key ] = array(
				'label'             => $def['label'],
				'communicated_date' => self::sanitize_date( (string) ( $row['communicated_date'] ?? '' ) ),
				'hard_cutoff_date'  => self::sanitize_date( (string) ( $row['hard_cutoff_date'] ?? '' ) ),
				'grace_days'        => max( 0, (int) ( $row['grace_days'] ?? $def['grace_days'] ) ),
			);
		}

		return $result;
	}

	/**
	 * Saves sanitized deadline policies into WordPress options.
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, array<string, mixed>>
	 */
	public function save_policies( array $input ): array {
		$defaults  = self::defaults();
		$sanitized = array();

		foreach ( $defaults as $key => $def ) {
			$row               = isset( $input[ $key ] ) && is_array( $input[ $key ] ) ? $input[ $key ] : array();
			$sanitized[ $key ] = array(
				'communicated_date' => self::sanitize_date( (string) ( $row['communicated_date'] ?? '' ) ),
				'hard_cutoff_date'  => self::sanitize_date( (string) ( $row['hard_cutoff_date'] ?? '' ) ),
				'grace_days'        => max( 0, (int) ( $row['grace_days'] ?? $def['grace_days'] ) ),
			);
		}

		update_option( self::OPTION_NAME, $sanitized );
		if ( array_key_exists( 'offer_acceptance_declaration', $input ) ) {
			$this->save_offer_acceptance_declaration( (string) $input['offer_acceptance_declaration'] );
		}
		if ( array_key_exists( 'offer_decline_disclaimer', $input ) ) {
			$this->save_offer_decline_disclaimer( (string) $input['offer_decline_disclaimer'] );
		}
		if ( array_key_exists( 'offer_change_response_notice', $input ) ) {
			$this->save_offer_change_response_notice( (string) $input['offer_change_response_notice'] );
		}
		return $this->get_policies();
	}

	/**
	 * Sanitizes rich-text policy copy while preserving safe formatting tags (lists, bold, links).
	 */
	private function sanitize_rich_text( string $raw ): string {
		$unslashed = function_exists( 'wp_unslash' ) ? (string) wp_unslash( $raw ) : $raw;
		$allowed   = array(
			'p'      => array(),
			'br'     => array(),
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
			'i'      => array(),
			'u'      => array(),
			'ul'     => array(),
			'ol'     => array(),
			'li'     => array(),
			'a'      => array(
				'href'   => true,
				'title'  => true,
				'target' => true,
				'rel'    => true,
			),
		);

		$clean = function_exists( 'wp_kses' )
			? (string) wp_kses( $unslashed, $allowed )
			: strip_tags( $unslashed, '<p><br><strong><b><em><i><u><ul><ol><li><a>' );

		return trim( $clean );
	}

	/**
	 * Returns the configurable Place Offer acceptance declaration text (may contain safe rich HTML).
	 */
	public function get_offer_acceptance_declaration(): string {
		$raw = trim( (string) get_option( self::OPTION_OFFER_ACCEPTANCE_DECLARATION, '' ) );
		return $raw !== '' ? $raw : self::DEFAULT_OFFER_ACCEPTANCE_DECLARATION;
	}

	/**
	 * Saves the Place Offer acceptance declaration rich text.
	 */
	public function save_offer_acceptance_declaration( string $declaration ): string {
		$clean = $this->sanitize_rich_text( $declaration );
		if ( $clean === '' ) {
			delete_option( self::OPTION_OFFER_ACCEPTANCE_DECLARATION );
			return self::DEFAULT_OFFER_ACCEPTANCE_DECLARATION;
		}
		update_option( self::OPTION_OFFER_ACCEPTANCE_DECLARATION, $clean );
		return $clean;
	}

	/**
	 * Returns the configurable Place Offer decline notice text.
	 */
	public function get_offer_decline_disclaimer(): string {
		$raw = trim( (string) get_option( self::OPTION_OFFER_DECLINE_DISCLAIMER, '' ) );
		return $raw !== '' ? $raw : self::DEFAULT_OFFER_DECLINE_DISCLAIMER;
	}

	/**
	 * Saves the Place Offer decline notice text.
	 */
	public function save_offer_decline_disclaimer( string $disclaimer ): string {
		$clean = $this->sanitize_rich_text( $disclaimer );
		if ( $clean === '' ) {
			delete_option( self::OPTION_OFFER_DECLINE_DISCLAIMER );
			return self::DEFAULT_OFFER_DECLINE_DISCLAIMER;
		}
		update_option( self::OPTION_OFFER_DECLINE_DISCLAIMER, $clean );
		return $clean;
	}

	/**
	 * Returns the shared configurable Place Offer change-of-mind notice text.
	 */
	public function get_offer_change_response_notice(): string {
		$raw = trim( (string) get_option( self::OPTION_OFFER_CHANGE_RESPONSE_NOTICE, '' ) );
		if ( $raw !== '' ) {
			return $raw;
		}
		$legacy = trim( (string) get_option( self::OPTION_OFFER_DECLINE_DISCLAIMER, '' ) );
		if ( $legacy !== '' && $legacy !== self::DEFAULT_OFFER_DECLINE_DISCLAIMER ) {
			return $legacy;
		}
		return self::DEFAULT_OFFER_CHANGE_RESPONSE_NOTICE;
	}

	/**
	 * Saves the shared Place Offer change-of-mind notice rich text.
	 */
	public function save_offer_change_response_notice( string $notice ): string {
		$clean = $this->sanitize_rich_text( $notice );
		if ( $clean === '' ) {
			delete_option( self::OPTION_OFFER_CHANGE_RESPONSE_NOTICE );
			return self::DEFAULT_OFFER_CHANGE_RESPONSE_NOTICE;
		}
		update_option( self::OPTION_OFFER_CHANGE_RESPONSE_NOTICE, $clean );
		return $clean;
	}

	/**
	 * Computes the effective Place Offer hard cutoff Unix timestamp (including rolling grace if applicable).
	 */
	public function getPlaceOfferHardCutoffTimestamp( ?string $allocated_at = null ): ?int {
		$policies   = $this->get_policies();
		$policy     = $policies['place_offer'] ?? array();
		$hard_date  = (string) ( $policy['hard_cutoff_date'] ?? '' );
		$grace_days = max( 0, (int) ( $policy['grace_days'] ?? 0 ) );

		if ( $hard_date === '' ) {
			return null;
		}

		$hard_ts      = strtotime( $hard_date . ' 23:59:59' );
		$effective_ts = $hard_ts !== false ? $hard_ts : 0;

		if ( $allocated_at && $grace_days > 0 ) {
			$alloc_ts = strtotime( $allocated_at );
			if ( $alloc_ts !== false ) {
				$grace_ts = strtotime( gmdate( 'Y-m-d', $alloc_ts ) . ' 23:59:59 +' . $grace_days . ' days' );
				if ( $grace_ts !== false && $grace_ts > $effective_ts ) {
					$effective_ts = $grace_ts;
				}
			}
		}

		return $effective_ts > 0 ? $effective_ts : null;
	}

	/**
	 * Evaluates whether an action is permitted under the two-tier deadline policy.
	 *
	 * @param string      $policy_key   'place_offer' or 'route_card'
	 * @param string|null $allocated_at MySQL datetime when member was notified/allocated (for rolling grace).
	 * @param int|null    $now_ts       Optional Unix timestamp override for deterministic tests.
	 * @return array<string, mixed>
	 */
	public function evaluate_cutoff( string $policy_key, ?string $allocated_at = null, ?int $now_ts = null ): array {
		$policies = $this->get_policies();
		$policy   = $policies[ $policy_key ] ?? array(
			'communicated_date' => '',
			'hard_cutoff_date'  => '',
			'grace_days'        => 0,
		);

		$now            = $now_ts ?? time();
		$comm_date      = (string) ( $policy['communicated_date'] ?? '' );
		$hard_date      = (string) ( $policy['hard_cutoff_date'] ?? '' );
		$grace_days     = max( 0, (int) ( $policy['grace_days'] ?? 0 ) );
		$grace_applied  = false;
		$effective_date = $hard_date !== '' ? $hard_date : null;

		if ( $hard_date === '' ) {
			return array(
				'allowed'               => true,
				'communicated_date'     => $comm_date !== '' ? $comm_date : null,
				'hard_cutoff_date'      => null,
				'effective_hard_cutoff' => null,
				'grace_applied'         => false,
				'reason'                => '',
			);
		}

		$hard_ts      = strtotime( $hard_date . ' 23:59:59' );
		$effective_ts = $hard_ts !== false ? $hard_ts : 0;

		if ( $allocated_at && $grace_days > 0 ) {
			$alloc_ts = strtotime( $allocated_at );
			if ( $alloc_ts !== false ) {
				$grace_ts = strtotime( gmdate( 'Y-m-d', $alloc_ts ) . ' 23:59:59 +' . $grace_days . ' days' );
				if ( $grace_ts !== false && $grace_ts > $effective_ts ) {
					$effective_ts   = $grace_ts;
					$effective_date = gmdate( 'Y-m-d', $effective_ts );
					$grace_applied  = true;
				}
			}
		}

		$allowed = $effective_ts <= 0 || $now <= $effective_ts;

		return array(
			'allowed'               => $allowed,
			'communicated_date'     => $comm_date !== '' ? $comm_date : null,
			'hard_cutoff_date'      => $hard_date,
			'effective_hard_cutoff' => $effective_date,
			'grace_applied'         => $grace_applied,
			'reason'                => $allowed
				? ''
				: sprintf( 'The hard cutoff (%s) for this action has passed.', (string) $effective_date ),
		);
	}

	private static function sanitize_date( string $raw ): string {
		$trimmed = trim( $raw );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $trimmed ) === 1 ) {
			return $trimmed;
		}
		return '';
	}
}
