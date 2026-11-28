<?php
declare(strict_types=1);

namespace EMS\Modules\Notifications\Services;

use EMS\Services\DeadlinePolicyService;

/**
 * Generates and verifies stateless HMAC-SHA256 signed Place Offer action tokens
 * for passwordless Parent/Carer and Networker responses.
 */
class OfferActionTokenService {

	private DeadlinePolicyService $deadlinePolicy;

	public function __construct( ?DeadlinePolicyService $deadlinePolicy = null ) {
		$this->deadlinePolicy = $deadlinePolicy ?? new DeadlinePolicyService();
	}

	/**
	 * Generates a stateless HMAC-SHA256 signed token.
	 */
	public function generateToken(
		int $tmId,
		int $signupId,
		string $actorRole,
		int $offerEpoch,
		?int $exp = null
	): string {
		$role = in_array( $actorRole, array( 'parent', 'networker' ), true ) ? $actorRole : 'parent';
		if ( $exp === null ) {
			$cutoff = $this->deadlinePolicy->getPlaceOfferHardCutoffTimestamp();
			// If no hard cutoff is configured, default to 90 days from offer epoch (or now).
			$base = $offerEpoch > 0 ? $offerEpoch : time();
			$exp  = $cutoff ?? ( $base + ( 90 * 86400 ) );
		}

		$payload = array(
			'tm_id'       => $tmId,
			'signup_id'   => $signupId,
			'actor_role'  => $role,
			'offer_epoch' => $offerEpoch,
			'exp'         => $exp,
		);

		$encodedPayload = $this->base64UrlEncode( (string) json_encode( $payload ) );
		$signature      = hash_hmac( 'sha256', $encodedPayload, $this->getSigningKey(), true );
		$encodedSig     = $this->base64UrlEncode( $signature );

		return $encodedPayload . '.' . $encodedSig;
	}

	/**
	 * Verifies the HMAC-SHA256 signature and decodes the payload without mutating state.
	 *
	 * @return array{tm_id: int, signup_id: int, actor_role: string, offer_epoch: int, exp: int}|\WP_Error
	 */
	public function verifyTokenSignature( string $token ): array|\WP_Error {
		$token = trim( $token );
		if ( $token === '' || ! str_contains( $token, '.' ) ) {
			return new \WP_Error( 'ems_invalid_offer_token', 'Invalid or malformed offer token.', array( 'status' => 400 ) );
		}

		$parts = explode( '.', $token, 2 );
		if ( count( $parts ) !== 2 || $parts[0] === '' || $parts[1] === '' ) {
			return new \WP_Error( 'ems_invalid_offer_token', 'Invalid or malformed offer token.', array( 'status' => 400 ) );
		}

		list( $encodedPayload, $encodedSig ) = $parts;

		$expectedSig = hash_hmac( 'sha256', $encodedPayload, $this->getSigningKey(), true );
		$actualSig   = $this->base64UrlDecode( $encodedSig );
		if ( $actualSig === false || ! hash_equals( $expectedSig, $actualSig ) ) {
			return new \WP_Error( 'ems_invalid_offer_signature', 'Offer token signature verification failed.', array( 'status' => 403 ) );
		}

		$rawJson = $this->base64UrlDecode( $encodedPayload );
		if ( $rawJson === false ) {
			return new \WP_Error( 'ems_invalid_offer_token', 'Offer token payload could not be decoded.', array( 'status' => 400 ) );
		}

		$data = json_decode( $rawJson, true );
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'ems_invalid_offer_token', 'Offer token payload is invalid.', array( 'status' => 400 ) );
		}

		$tmId       = (int) ( $data['tm_id'] ?? 0 );
		$signupId   = (int) ( $data['signup_id'] ?? 0 );
		$actorRole  = (string) ( $data['actor_role'] ?? '' );
		$offerEpoch = (int) ( $data['offer_epoch'] ?? 0 );
		$exp        = (int) ( $data['exp'] ?? 0 );

		if ( $tmId <= 0 || $signupId <= 0 || ! in_array( $actorRole, array( 'parent', 'networker' ), true ) ) {
			return new \WP_Error( 'ems_invalid_offer_token', 'Offer token is missing required claims.', array( 'status' => 400 ) );
		}

		return array(
			'tm_id'       => $tmId,
			'signup_id'   => $signupId,
			'actor_role'  => $actorRole,
			'offer_epoch' => $offerEpoch,
			'exp'         => $exp,
		);
	}

	/**
	 * Evaluates whether a verified token is still active (not superseded by re-notification
	 * and not past the hard cutoff / expiry).
	 *
	 * @param array{tm_id: int, signup_id: int, actor_role: string, offer_epoch: int, exp: int} $payload
	 * @return array{is_superseded: bool, is_expired: bool, is_valid: bool}
	 */
	public function evaluateTokenState( array $payload, ?string $memberNotifiedAt, ?int $nowTs = null ): array {
		$now           = $nowTs ?? time();
		$memberEpoch   = $memberNotifiedAt ? (int) strtotime( $memberNotifiedAt ) : 0;
		$isSuperseded  = $memberEpoch <= 0 || $memberEpoch !== (int) $payload['offer_epoch'];

		// Enforce live DeadlinePolicyService hard cutoff (with rolling grace) in addition to token exp.
		$policyCutoff  = $this->deadlinePolicy->getPlaceOfferHardCutoffTimestamp( $memberNotifiedAt );
		$effectiveExp  = $policyCutoff ?? (int) $payload['exp'];
		$isExpired     = $effectiveExp > 0 && $now > $effectiveExp;

		return array(
			'is_superseded' => $isSuperseded,
			'is_expired'    => $isExpired,
			'is_valid'      => ! $isSuperseded && ! $isExpired,
		);
	}

	/**
	 * Builds the three signed action URLs sharing the same token.
	 *
	 * @return array{offer_accept_url: string, offer_query_url: string, offer_decline_url: string}
	 */
	public function buildActionUrls( string $token, ?string $baseUrl = null ): array {
		$base = $baseUrl ?? ( function_exists( 'home_url' ) ? (string) home_url( '/expedition-offer/' ) : '/expedition-offer/' );
		$sep  = str_contains( $base, '?' ) ? '&' : '?';
		$enc  = rawurlencode( $token );

		return array(
			'offer_accept_url'  => $base . $sep . 't=' . $enc . '&action=accept',
			'offer_query_url'   => $base . $sep . 't=' . $enc . '&action=query',
			'offer_decline_url' => $base . $sep . 't=' . $enc . '&action=decline',
		);
	}

	private function getSigningKey(): string {
		if ( function_exists( 'wp_salt' ) ) {
			return (string) wp_salt( 'auth' );
		}
		return 'ems-offer-token-salt';
	}

	private function base64UrlEncode( string $data ): string {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}

	private function base64UrlDecode( string $data ): string|false {
		$remainder = strlen( $data ) % 4;
		if ( $remainder > 0 ) {
			$data .= str_repeat( '=', 4 - $remainder );
		}
		return base64_decode( strtr( $data, '-_', '+/' ), true );
	}
}
