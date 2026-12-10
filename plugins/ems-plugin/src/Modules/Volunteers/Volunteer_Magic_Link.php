<?php
declare(strict_types=1);

namespace EMS\Modules\Volunteers;

/**
 * HMAC-SHA256 signed magic-link token generator and strict verifier
 * for returning Volunteer Portal access.
 */
class Volunteer_Magic_Link {

	public const DEFAULT_TTL_SECONDS = 2592000; // 30 days.

	private string $secret;

	public function __construct( ?string $secret = null ) {
		if ( is_string( $secret ) && $secret !== '' ) {
			$this->secret = $secret;
		} elseif ( function_exists( 'wp_salt' ) ) {
			$this->secret = (string) wp_salt( 'auth' );
		} elseif ( defined( 'AUTH_KEY' ) && is_string( AUTH_KEY ) && AUTH_KEY !== '' ) {
			$this->secret = AUTH_KEY;
		} else {
			$this->secret = 'ems-volunteer-magic-link-fallback-key';
		}
	}

	/**
	 * Generates a signed magic-link token for a volunteer record.
	 */
	public function generate( int $volunteer_id, string $email, int $ttl_seconds = self::DEFAULT_TTL_SECONDS ): string {
		$normalized_email = self::normalize_email( $email );
		if ( $volunteer_id <= 0 || $normalized_email === '' ) {
			throw new \InvalidArgumentException( 'Valid volunteer ID and email are required to generate a magic link.' );
		}

		$payload = array(
			'vid'   => $volunteer_id,
			'email' => $normalized_email,
			'exp'   => time() + max( 60, $ttl_seconds ),
		);

		$encoded_payload = self::base64url_encode( (string) json_encode( $payload ) );
		$signature       = $this->sign( $encoded_payload );

		return $encoded_payload . '.' . $signature;
	}

	/**
	 * Strictly verifies a magic-link token.
	 * Rejects tampered, malformed, expired, or invalid tokens outright by returning null.
	 *
	 * @return array{volunteer_id: int, email: string, exp: int}|null
	 */
	public function verify( string $token ): ?array {
		$token = trim( $token );
		if ( $token === '' || substr_count( $token, '.' ) !== 1 ) {
			return null;
		}

		[ $encoded_payload, $provided_sig ] = explode( '.', $token, 2 );
		if ( $encoded_payload === '' || $provided_sig === '' ) {
			return null;
		}

		$expected_sig = $this->sign( $encoded_payload );
		if ( ! hash_equals( $expected_sig, $provided_sig ) ) {
			return null;
		}

		$raw_json = self::base64url_decode( $encoded_payload );
		if ( $raw_json === null ) {
			return null;
		}

		$data = json_decode( $raw_json, true );
		if ( ! is_array( $data ) ) {
			return null;
		}

		$vid   = isset( $data['vid'] ) ? (int) $data['vid'] : 0;
		$email = self::normalize_email( (string) ( $data['email'] ?? '' ) );
		$exp   = isset( $data['exp'] ) ? (int) $data['exp'] : 0;

		if ( $vid <= 0 || $email === '' || $exp <= time() ) {
			return null;
		}

		return array(
			'volunteer_id' => $vid,
			'email'        => $email,
			'exp'          => $exp,
		);
	}

	/**
	 * Builds a full portal URL with the signed magic-link token query parameter.
	 */
	public function build_portal_url( string $base_url, int $volunteer_id, string $email ): string {
		$token = $this->generate( $volunteer_id, $email );
		if ( function_exists( 'add_query_arg' ) ) {
			return (string) add_query_arg( 'token', $token, $base_url );
		}
		$sep = str_contains( $base_url, '?' ) ? '&' : '?';
		return $base_url . $sep . 'token=' . rawurlencode( $token );
	}

	private function sign( string $encoded_payload ): string {
		$raw = hash_hmac( 'sha256', $encoded_payload, $this->secret, true );
		return self::base64url_encode( $raw );
	}

	private static function normalize_email( string $email ): string {
		$clean = strtolower( trim( (string) preg_replace( '/[\r\n\t]+/', '', $email ) ) );
		if ( $clean === '' || filter_var( $clean, FILTER_VALIDATE_EMAIL ) === false ) {
			return '';
		}
		return $clean;
	}

	private static function base64url_encode( string $data ): string {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}

	private static function base64url_decode( string $data ): ?string {
		$padded = strtr( $data, '-_', '+/' );
		$mod    = strlen( $padded ) % 4;
		if ( $mod !== 0 ) {
			$padded .= str_repeat( '=', 4 - $mod );
		}
		$decoded = base64_decode( $padded, true );
		return is_string( $decoded ) ? $decoded : null;
	}
}
