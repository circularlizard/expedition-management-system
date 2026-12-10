<?php
declare(strict_types=1);

namespace EMS\Modules\Notifications\Services;

/**
 * Resolves single-recipient-unit email envelopes from template addressing_policy
 * rules, enforcing zero-exposure privacy, email deduplication, and parental-consent
 * separation for Place Offers.
 */
class TemplateRecipientResolver {

	public const DEFAULT_SHARED_MAILBOX = 'expeditions@sesscouts.org.uk';

	/**
	 * Returns the canonical default addressing_policy structure.
	 *
	 * @param array<string, mixed> $overrides
	 * @return array<string, mixed>
	 */
	public static function defaultPolicy( array $overrides = array() ): array {
		$defaults = array(
			'primary_to'              => 'explorer',
			'cc_rules'                => array(
				'linked_parents' => true,
				'second_parent'  => true,
				'unit_leader'    => false,
				'assigned_lic'   => false,
				'custom_emails'  => array(),
			),
			'bcc_rules'               => array(
				'unit_leader'    => false,
				'assigned_lic'   => false,
				'shared_mailbox' => false,
				'custom_emails'  => array(),
			),
			'leader_copy_mode'        => 'single_digest',
			'allow_dispatch_override' => true,
			'reply_to'                => self::DEFAULT_SHARED_MAILBOX,
		);

		return self::mergePolicyArrays( $defaults, $overrides );
	}

	/**
	 * Normalizes a raw addressing_policy (JSON string or array) with optional overrides.
	 *
	 * @param mixed                $raw
	 * @param array<string, mixed> $overrides
	 * @return array<string, mixed>
	 */
	public static function normalizePolicy( mixed $raw, array $overrides = array() ): array {
		$parsed = array();
		if ( is_string( $raw ) && trim( $raw ) !== '' ) {
			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) ) {
				$parsed = $decoded;
			}
		} elseif ( is_array( $raw ) ) {
			$parsed = $raw;
		}

		$base = self::mergePolicyArrays( self::defaultPolicy(), $parsed );
		if ( ! empty( $overrides ) ) {
			$base = self::mergePolicyArrays( $base, $overrides );
		}

		$allowedPrimary = array( 'explorer', 'parent', 'unit_leader', 'lic', 'admin', 'volunteer' );
		if ( ! in_array( $base['primary_to'], $allowedPrimary, true ) ) {
			$base['primary_to'] = 'explorer';
		}

		$allowedCopyModes = array( 'single_digest', 'per_email_bcc' );
		if ( ! in_array( $base['leader_copy_mode'], $allowedCopyModes, true ) ) {
			$base['leader_copy_mode'] = 'single_digest';
		}

		$base['allow_dispatch_override'] = (bool) $base['allow_dispatch_override'];
		$base['reply_to']                = self::normalizeEmail( $base['reply_to'] ?? '' );

		foreach ( array( 'linked_parents', 'second_parent', 'unit_leader', 'assigned_lic' ) as $k ) {
			$base['cc_rules'][ $k ] = (bool) ( $base['cc_rules'][ $k ] ?? false );
		}
		$base['cc_rules']['custom_emails'] = self::normalizeEmailList( $base['cc_rules']['custom_emails'] ?? array() );

		foreach ( array( 'unit_leader', 'assigned_lic', 'shared_mailbox' ) as $k ) {
			$base['bcc_rules'][ $k ] = (bool) ( $base['bcc_rules'][ $k ] ?? false );
		}
		$base['bcc_rules']['custom_emails'] = self::normalizeEmailList( $base['bcc_rules']['custom_emails'] ?? array() );

		return $base;
	}

	/**
	 * Normalizes and validates a single email address (lowercase, trimmed).
	 */
	public static function normalizeEmail( mixed $raw ): string {
		if ( ! is_string( $raw ) ) {
			return '';
		}
		$clean = strtolower( trim( (string) preg_replace( '/[\r\n\t]+/', '', $raw ) ) );
		if ( $clean === '' ) {
			return '';
		}
		return filter_var( $clean, FILTER_VALIDATE_EMAIL ) !== false ? $clean : '';
	}

	/**
	 * @param mixed $raw
	 * @return array<int, string>
	 */
	public static function normalizeEmailList( mixed $raw ): array {
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/[\s,;]+/', $raw ) ?: array();
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$unique = array();
		foreach ( $raw as $item ) {
			$email = self::normalizeEmail( $item );
			if ( $email !== '' ) {
				$unique[ $email ] = $email;
			}
		}
		return array_values( $unique );
	}

	/**
	 * Determines whether a participant is an adult Networker (age >= 18 on offer date
	 * or member of a Network unit).
	 *
	 * @param array<string, mixed> $participant
	 */
	public function isAdultParticipant( array $participant, ?string $referenceDate = null ): bool {
		if ( ! empty( $participant['is_networker'] ) ) {
			return true;
		}

		$unitFields = array(
			(string) ( $participant['unit_name'] ?? '' ),
			(string) ( $participant['patrol'] ?? '' ),
			(string) ( $participant['access_type'] ?? '' ),
			(string) ( $participant['section_type'] ?? '' ),
		);
		foreach ( $unitFields as $field ) {
			if ( $field !== '' && ( stripos( $field, 'network' ) !== false ) ) {
				return true;
			}
		}

		$dob = trim( (string) ( $participant['dob'] ?? $participant['osm_dob'] ?? $participant['signup_dob'] ?? '' ) );
		if ( $dob === '' ) {
			return false;
		}

		try {
			$dobDate = new \DateTimeImmutable( $dob );
			$refDate = new \DateTimeImmutable( $referenceDate ?? gmdate( 'Y-m-d' ) );
			$age     = $dobDate->diff( $refDate )->y;
			return $dobDate <= $refDate && $age >= 18;
		} catch ( \Throwable ) {
			return false;
		}
	}

	/**
	 * Resolves a single zero-exposure message envelope for a recipient unit.
	 *
	 * @param array<string, mixed> $context
	 * @param array<string, mixed> $policy
	 * @return array<string, mixed>
	 */
	public function resolveEnvelope( array $context, array $policy ): array {
		$policy = self::normalizePolicy( $policy );

		$explorerEmails = $this->collectExplorerEmails( $context );
		$parentEmails   = $this->collectParentEmails( $context );
		$unitLeader     = self::normalizeEmail( $context['unit_leader_email'] ?? $context['leader_email'] ?? '' );
		$assignedLic    = self::normalizeEmail( $context['assigned_lic_email'] ?? $context['lic_email'] ?? '' );
		$sharedMailbox  = self::normalizeEmail( $context['shared_mailbox'] ?? $this->getSharedMailbox() );

		$primaryTo = '';
		$cc        = array();

		switch ( $policy['primary_to'] ) {
			case 'parent':
				$primaryTo = $parentEmails[0] ?? '';
				if ( ! empty( $policy['cc_rules']['second_parent'] ) && count( $parentEmails ) > 1 ) {
					foreach ( array_slice( $parentEmails, 1 ) as $extraParent ) {
						$cc[ $extraParent ] = $extraParent;
					}
				}
				break;

			case 'unit_leader':
				$primaryTo = $unitLeader;
				break;

			case 'lic':
				$primaryTo = $assignedLic;
				break;

			case 'admin':
				$primaryTo = $sharedMailbox;
				break;

			case 'volunteer':
				$primaryTo = self::normalizeEmail( $context['volunteer_email'] ?? $context['email'] ?? '' );
				break;

			case 'explorer':
			default:
				$primaryTo = $explorerEmails[0] ?? '';
				// Informational broadcast fallback: promote parent email when explorer email is blank.
				if ( $primaryTo === '' && ! empty( $parentEmails ) ) {
					$primaryTo = $parentEmails[0];
				}
				if ( ! empty( $policy['cc_rules']['linked_parents'] ) ) {
					foreach ( $parentEmails as $pEmail ) {
						$cc[ $pEmail ] = $pEmail;
					}
				} elseif ( ! empty( $policy['cc_rules']['second_parent'] ) && count( $parentEmails ) > 1 ) {
					foreach ( array_slice( $parentEmails, 1 ) as $extraParent ) {
						$cc[ $extraParent ] = $extraParent;
					}
				}
				break;
		}

		if ( $primaryTo === '' ) {
			return array(
				'status'             => 'skipped_no_email',
				'to'                 => '',
				'cc'                 => array(),
				'bcc'                => array(),
				'digest_bcc_targets' => array(),
				'reply_to'           => $policy['reply_to'],
			);
		}

		// Additional CC rules.
		if ( ! empty( $policy['cc_rules']['unit_leader'] ) && $unitLeader !== '' ) {
			$cc[ $unitLeader ] = $unitLeader;
		}
		if ( ! empty( $policy['cc_rules']['assigned_lic'] ) && $assignedLic !== '' ) {
			$cc[ $assignedLic ] = $assignedLic;
		}
		foreach ( (array) ( $policy['cc_rules']['custom_emails'] ?? array() ) as $customCc ) {
			$cc[ $customCc ] = $customCc;
		}

		// Strip any CC matching To:.
		unset( $cc[ $primaryTo ] );
		$ccList = array_values( $cc );

		// Resolve BCC targets.
		$bccTargets = array();
		if ( ! empty( $policy['bcc_rules']['unit_leader'] ) && $unitLeader !== '' ) {
			$bccTargets[ $unitLeader ] = $unitLeader;
		}
		if ( ! empty( $policy['bcc_rules']['assigned_lic'] ) && $assignedLic !== '' ) {
			$bccTargets[ $assignedLic ] = $assignedLic;
		}
		if ( ! empty( $policy['bcc_rules']['shared_mailbox'] ) && $sharedMailbox !== '' ) {
			$bccTargets[ $sharedMailbox ] = $sharedMailbox;
		}
		foreach ( (array) ( $policy['bcc_rules']['custom_emails'] ?? array() ) as $customBcc ) {
			$bccTargets[ $customBcc ] = $customBcc;
		}

		$bccList          = array();
		$digestBccTargets = array();

		if ( $policy['leader_copy_mode'] === 'per_email_bcc' ) {
			unset( $bccTargets[ $primaryTo ] );
			foreach ( $ccList as $ccAddr ) {
				unset( $bccTargets[ $ccAddr ] );
			}
			$bccList = array_values( $bccTargets );
		} else {
			$digestBccTargets = array_values( $bccTargets );
		}

		return array(
			'status'             => 'ready',
			'to'                 => $primaryTo,
			'cc'                 => $ccList,
			'bcc'                => $bccList,
			'digest_bcc_targets' => $digestBccTargets,
			'reply_to'           => $policy['reply_to'],
		);
	}

	/**
	 * Resolves role-separated Place Offer envelopes for a participant.
	 *
	 * @param array<string, mixed> $participant
	 * @param array<string, mixed> $parentPolicy
	 * @param array<string, mixed> $explorerPolicy
	 * @return array<string, mixed>
	 */
	public function resolvePlaceOfferEnvelopes(
		array $participant,
		array $parentPolicy,
		array $explorerPolicy,
		?string $offerDate = null
	): array {
		$parentPolicy   = self::normalizePolicy( $parentPolicy );
		$explorerPolicy = self::normalizePolicy( $explorerPolicy );

		$isAdult        = $this->isAdultParticipant( $participant, $offerDate );
		$explorerEmails = $this->collectExplorerEmails( $participant );
		$parentEmails   = $this->collectParentEmails( $participant );
		$explorerEmail  = $explorerEmails[0] ?? '';

		// Case 1: Adult Networker (18+ or Network unit) -> receives consent-capable offer directly.
		if ( $isAdult ) {
			$targetEmail = $explorerEmail !== '' ? $explorerEmail : ( $parentEmails[0] ?? '' );
			if ( $targetEmail === '' ) {
				return array(
					'is_adult'       => true,
					'blocked'        => true,
					'blocker_reason' => 'missing_email',
					'envelopes'      => array(),
				);
			}

			$adultContext                        = $participant;
			$adultContext['resolved_parent_email'] = $targetEmail;
			$adultContext['p1_email1']             = $targetEmail;
			$adultContext['p1_email2']             = '';
			$adultContext['p2_email1']             = '';
			$adultContext['p2_email2']             = '';
			$adultContext['parent_email']          = '';
			$adultContext['signup_parent_email']   = '';

			$adultPolicy                              = $parentPolicy;
			$adultPolicy['primary_to']                = 'parent';
			$adultPolicy['cc_rules']['second_parent'] = false;

			$envelope                         = $this->resolveEnvelope( $adultContext, $adultPolicy );
			$envelope['template_slug']        = 'expedition_place_offer_parent';
			$envelope['actor_role']           = 'networker';
			$envelope['include_action_links'] = true;

			return array(
				'is_adult'       => true,
				'blocked'        => false,
				'blocker_reason' => null,
				'envelopes'      => array( $envelope ),
			);
		}

		// Case 2: Under-18 Explorer with missing parent email -> hard pre-flight blocker.
		if ( empty( $parentEmails ) ) {
			return array(
				'is_adult'       => false,
				'blocked'        => true,
				'blocker_reason' => 'missing_parent_email',
				'envelopes'      => array(),
			);
		}

		// Parent envelope (always sent with signed action links).
		$parentPolicy['primary_to'] = 'parent';
		$parentEnvelope                         = $this->resolveEnvelope( $participant, $parentPolicy );
		$parentEnvelope['template_slug']        = 'expedition_place_offer_parent';
		$parentEnvelope['actor_role']           = 'parent';
		$parentEnvelope['include_action_links'] = true;

		$envelopes = array( $parentEnvelope );

		// Explorer info-only envelope: only when explorer email is present AND distinct from all parent emails.
		$sharedWithParent = $explorerEmail !== '' && in_array( $explorerEmail, $parentEmails, true );
		if ( $explorerEmail !== '' && ! $sharedWithParent ) {
			$expPolicy                                  = $explorerPolicy;
			$expPolicy['primary_to']                    = 'explorer';
			$expPolicy['cc_rules']['linked_parents']    = false;
			$expPolicy['cc_rules']['second_parent']     = false;

			$expContext                           = $participant;
			$expContext['resolved_parent_email']  = '';
			$expContext['parent_email']           = '';
			$expContext['signup_parent_email']    = '';
			$expContext['p1_email1']              = '';
			$expContext['p1_email2']              = '';
			$expContext['p2_email1']              = '';
			$expContext['p2_email2']              = '';

			$explorerEnvelope                         = $this->resolveEnvelope( $expContext, $expPolicy );
			$explorerEnvelope['template_slug']        = 'expedition_place_offer_explorer';
			$explorerEnvelope['actor_role']           = 'explorer';
			$explorerEnvelope['include_action_links'] = false;

			if ( $explorerEnvelope['status'] === 'ready' ) {
				$envelopes[] = $explorerEnvelope;
			}
		}

		return array(
			'is_adult'       => false,
			'blocked'        => false,
			'blocker_reason' => null,
			'envelopes'      => $envelopes,
		);
	}

	/**
	 * Collects deduplicated explorer email addresses in priority order.
	 *
	 * @param array<string, mixed> $context
	 * @return array<int, string>
	 */
	public function collectExplorerEmails( array $context ): array {
		$candidates = array(
			$context['resolved_explorer_email'] ?? '',
			$context['explorer_email'] ?? '',
			$context['osm_email1'] ?? '',
			$context['email1'] ?? '',
			$context['email'] ?? '',
		);

		return self::normalizeEmailList( $candidates );
	}

	/**
	 * Collects deduplicated parent email addresses in priority order (Parent 1, then Parent 2).
	 *
	 * @param array<string, mixed> $context
	 * @return array<int, string>
	 */
	public function collectParentEmails( array $context ): array {
		$candidates = array(
			$context['resolved_parent_email'] ?? '',
			$context['osm_p1_email1'] ?? '',
			$context['p1_email1'] ?? '',
			$context['osm_p1_email2'] ?? '',
			$context['p1_email2'] ?? '',
			$context['parent_email'] ?? '',
			$context['signup_parent_email'] ?? '',
			$context['osm_p2_email1'] ?? '',
			$context['p2_email1'] ?? '',
			$context['osm_p2_email2'] ?? '',
			$context['p2_email2'] ?? '',
		);

		return self::normalizeEmailList( $candidates );
	}

	/**
	 * Builds a formatted [Leader / Archive Copy] HTML summary email containing
	 * batch metadata, a recipient roster table, and a redacted sample body.
	 *
	 * @param array<int, array<string, mixed>> $rosterRows
	 */
	public static function buildDigestHtml(
		string $batchId,
		string $timestamp,
		array $rosterRows,
		string $sampleBody,
		string $scopeLabel = '',
		bool $redactActionLinks = true
	): string {
		$esc = static fn( string $v ): string => htmlspecialchars( $v, ENT_QUOTES, 'UTF-8' );
		$count = count( $rosterRows );

		$bodyHtml = $sampleBody;
		if ( $redactActionLinks && $bodyHtml !== '' ) {
			$bodyHtml = (string) preg_replace(
				'#https?://[^\s"\'<>]+/expedition-offer/[^\s"\'<>]*#i',
				'#signed-action-link-redacted',
				$bodyHtml
			);
		}

		$tableRowsHtml = '';
		foreach ( $rosterRows as $r ) {
			$ccArr = is_array( $r['cc'] ?? null ) ? $r['cc'] : array();
			$tableRowsHtml .= sprintf(
				'<tr>'
				. '<td style="padding:6px 8px;border:1px solid #cbd5e1;">%s</td>'
				. '<td style="padding:6px 8px;border:1px solid #cbd5e1;">%s</td>'
				. '<td style="padding:6px 8px;border:1px solid #cbd5e1;">%s</td>'
				. '<td style="padding:6px 8px;border:1px solid #cbd5e1;">%s</td>'
				. '<td style="padding:6px 8px;border:1px solid #cbd5e1;">%s</td>'
				. '<td style="padding:6px 8px;border:1px solid #cbd5e1;">%s</td>'
				. '</tr>',
				$esc( (string) ( $r['explorer_name'] ?? 'Explorer' ) ),
				$esc( (string) ( $r['unit_name'] ?? '—' ) ),
				$esc( (string) ( $r['team_code'] ?? '—' ) ),
				$esc( (string) ( $r['to'] ?? '—' ) ),
				$esc( ! empty( $ccArr ) ? implode( ', ', $ccArr ) : '—' ),
				$esc( (string) ( $r['delivery_label'] ?? 'Sent' ) )
			);
		}

		$tableHtml = $count > 0
			? '<table style="border-collapse:collapse;width:100%;font-size:13px;margin:12px 0;">'
			. '<thead><tr style="background:#f1f5f9;text-align:left;">'
			. '<th style="padding:6px 8px;border:1px solid #cbd5e1;">Explorer</th>'
			. '<th style="padding:6px 8px;border:1px solid #cbd5e1;">Unit</th>'
			. '<th style="padding:6px 8px;border:1px solid #cbd5e1;">Team</th>'
			. '<th style="padding:6px 8px;border:1px solid #cbd5e1;">To</th>'
			. '<th style="padding:6px 8px;border:1px solid #cbd5e1;">CC</th>'
			. '<th style="padding:6px 8px;border:1px solid #cbd5e1;">Delivery</th>'
			. '</tr></thead><tbody>' . $tableRowsHtml . '</tbody></table>'
			: '';

		$scopeLine = $scopeLabel !== ''
			? '<br/><strong>Scope:</strong> ' . $esc( $scopeLabel )
			: '';

		return sprintf(
			'<div style="font-family:sans-serif;font-size:14px;color:#1e293b;">'
			. '<div style="background:#f8fafc;border:1px solid #cbd5e1;padding:12px;margin-bottom:14px;border-radius:6px;">'
			. '<strong>[Leader / Archive Copy]</strong> Batch <code>%s</code>%s<br/>'
			. '<strong>Recipients:</strong> %d &middot; <strong>Dispatched:</strong> %s'
			. '</div>'
			. '%s'
			. '<p style="font-size:12px;color:#64748b;margin:12px 0 6px;"><strong>Sample Email Body</strong> (live parent action links are redacted in leader/archive copies):</p>'
			. '<div style="border:1px solid #e2e8f0;padding:12px;border-radius:6px;">%s</div>'
			. '</div>',
			$esc( $batchId ),
			$scopeLine,
			$count,
			$esc( $timestamp ),
			$tableHtml,
			$bodyHtml
		);
	}

	private function getSharedMailbox(): string {
		if ( function_exists( 'get_option' ) ) {
			$configured = trim( (string) get_option( 'ems_offer_query_email', '' ) );
			$clean      = self::normalizeEmail( $configured );
			if ( $clean !== '' ) {
				return $clean;
			}
		}
		return self::DEFAULT_SHARED_MAILBOX;
	}

	/**
	 * @param array<string, mixed> $base
	 * @param array<string, mixed> $overrides
	 * @return array<string, mixed>
	 */
	private static function mergePolicyArrays( array $base, array $overrides ): array {
		foreach ( $overrides as $k => $v ) {
			if ( is_array( $v ) && isset( $base[ $k ] ) && is_array( $base[ $k ] ) && ! array_is_list( $v ) ) {
				$base[ $k ] = self::mergePolicyArrays( $base[ $k ], $v );
			} else {
				$base[ $k ] = $v;
			}
		}
		return $base;
	}
}
