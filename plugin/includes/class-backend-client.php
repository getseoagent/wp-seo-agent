<?php
declare(strict_types=1);

namespace SeoAgent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Backend_Client {

	/** Refresh ahead of expiry so an in-flight request never carries a token that's about to die. */
	private const REFRESH_GRACE_SECONDS = 60;

	public static function backend_url(): string {
		$configured = defined( 'SEO_AGENT_BACKEND_URL' ) ? (string) SEO_AGENT_BACKEND_URL : '';
		if ( $configured !== '' ) {
			return rtrim( $configured, '/' );
		}
		return 'http://localhost:8787';
	}

	/**
	 * Returns a fresh JWT, minting one via /auth/token if no cached token exists or
	 * the cached one is within REFRESH_GRACE_SECONDS of its expiry. Throws on backend error.
	 */
	public static function get_jwt(): string {
		$cached = License::get_cached_jwt();
		if ( is_string( $cached ) && $cached !== '' ) {
			return $cached;
		}
		return self::mint_and_cache();
	}

	/** Force a fresh mint on next call. Use after the backend rejects the cached token (401). */
	public static function clear_jwt(): void {
		License::clear_cached_jwt();
	}

	/**
	 * GETs /license/{key}/details from the backend with a Bearer JWT minted
	 * for this license. Returns the decoded payload or null on any failure.
	 * Subscription tab uses this to render tier / next-charge / card last-4.
	 */
	public static function get_license_status( string $licenseKey ): ?array {
		return self::backend_get( '/license/' . rawurlencode( $licenseKey ) . '/details' );
	}

	/**
	 * POSTs /license/{key}/cancel. Returns true on 200, false on anything
	 * else. The backend just sets recurring_state='cancelled'; the license
	 * keeps `status='active'` so the customer retains access until expires_at.
	 */
	public static function cancel_license( string $licenseKey ): bool {
		$result = self::backend_post( '/license/' . rawurlencode( $licenseKey ) . '/cancel', array() );
		return $result !== null;
	}

	// -------------------------------------------------------------------------
	// GSC proxy methods — forward to backend /gsc/* with user JWT.
	// -------------------------------------------------------------------------

	/**
	 * Builds the OAuth connect URL that the user's browser should be redirected
	 * to. The JWT is passed as a query-string token so the backend can identify
	 * the authenticated user without a separate API call from the browser.
	 */
	public static function gsc_connect_url(): string {
		$jwt = self::get_jwt();
		return self::backend_url() . '/gsc/connect?token=' . rawurlencode( (string) $jwt );
	}

	/** @return array<string,mixed>|null */
	public static function get_gsc_status(): ?array {
		return self::backend_get( '/gsc/status' );
	}

	/**
	 * @param array<string,mixed> $body
	 * @return array<string,mixed>|null
	 */
	public static function gsc_select_property( array $body ): ?array {
		return self::backend_post( '/gsc/select-property', $body );
	}

	/** @return array<string,mixed>|null */
	public static function gsc_disconnect(): ?array {
		return self::backend_post( '/gsc/disconnect', array() );
	}

	// -------------------------------------------------------------------------
	// Audit upload proxy — forward a raw CSV to the backend.
	// -------------------------------------------------------------------------

	/**
	 * Forwards a raw CSV body to the backend /audit/upload endpoint for the
	 * given chat session. Returns an array with 'status' (HTTP status code, or 0
	 * on transport failure) and 'data' (decoded JSON body or null).
	 *
	 * @return array{status: int, data: array<string,mixed>|null}
	 */
	public static function upload_audit( string $csv, string $session_id ): array {
		try {
			$jwt = self::get_jwt();
		} catch ( \Throwable $e ) {
			return array(
				'status' => 0,
				'data'   => null,
			);
		}
		$url      = self::backend_url() . '/audit/upload?session_id=' . rawurlencode( $session_id );
		$response = wp_remote_post(
			$url,
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $jwt,
					'Content-Type'  => 'text/csv',
				),
				'body'    => $csv,
				'timeout' => 30,
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'status' => 0,
				'data'   => null,
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return array(
			'status' => $code,
			'data'   => is_array( $body ) ? $body : null,
		);
	}

	// -------------------------------------------------------------------------
	// Private HTTP helpers — shared by all proxy methods.
	// -------------------------------------------------------------------------

	/**
	 * Issues an authenticated GET to a backend path. Returns the decoded JSON
	 * body array on HTTP 200, null on any failure (WP_Error, non-200, bad JSON).
	 *
	 * @param string $path e.g. '/gsc/status'
	 * @return array<string,mixed>|null
	 */
	private static function backend_get( string $path ): ?array {
		try {
			$jwt = self::get_jwt();
		} catch ( \Throwable $e ) {
			return null;
		}
		$response = wp_remote_get(
			self::backend_url() . $path,
			array(
				'headers' => array( 'Authorization' => 'Bearer ' . $jwt ),
				'timeout' => 10,
			)
		);
		if ( is_wp_error( $response ) ) {
			return null;
		}
		if ( (int) wp_remote_retrieve_response_code( $response ) !== 200 ) {
			return null;
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return is_array( $body ) ? $body : null;
	}

	/**
	 * Issues an authenticated POST to a backend path with a JSON body. Returns
	 * the decoded JSON body array on HTTP 200, null on any failure.
	 *
	 * @param string               $path e.g. '/gsc/disconnect'
	 * @param array<string,mixed>  $data Will be JSON-encoded as the request body.
	 * @return array<string,mixed>|null
	 */
	private static function backend_post( string $path, array $data ): ?array {
		try {
			$jwt = self::get_jwt();
		} catch ( \Throwable $e ) {
			return null;
		}
		$response = wp_remote_post(
			self::backend_url() . $path,
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $jwt,
					'Content-Type'  => 'application/json',
				),
				'body'    => (string) wp_json_encode( $data ),
				'timeout' => 10,
			)
		);
		if ( is_wp_error( $response ) ) {
			return null;
		}
		if ( (int) wp_remote_retrieve_response_code( $response ) !== 200 ) {
			return null;
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return is_array( $body ) ? $body : null;
	}

	private static function mint_and_cache(): string {
		$url     = self::backend_url() . '/auth/token';
		$payload = wp_json_encode(
			array(
				'license_key' => License::get_license_key(),
				'site_url'    => self::site_url(),
			)
		);

		$response = wp_remote_post(
			$url,
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => $payload,
				'timeout' => 10,
			)
		);

		if ( is_wp_error( $response ) ) {
			// Exception messages flow to error_log/wp_die, never to HTML output.
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new \RuntimeException( 'auth/token request failed: ' . $response->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( $code !== 200 ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new \RuntimeException( "auth/token returned HTTP $code: $body" );
		}

		$data = json_decode( $body, true );
		if ( ! is_array( $data ) || ! isset( $data['token'], $data['expires_at'] ) || ! is_string( $data['token'] ) || ! is_string( $data['expires_at'] ) ) {
			throw new \RuntimeException( 'auth/token returned malformed response' );
		}
		$expUnix = strtotime( $data['expires_at'] );
		if ( $expUnix === false ) {
			throw new \RuntimeException( 'auth/token returned unparseable expires_at' );
		}

		// License::get_cached_jwt() compares exp <= time(), so we shorten the
		// stored exp by REFRESH_GRACE_SECONDS — no separate "almost-expired" check needed.
		License::cache_jwt( $data['token'], $expUnix - self::REFRESH_GRACE_SECONDS );

		return $data['token'];
	}

	private static function site_url(): string {
		if ( function_exists( 'home_url' ) ) {
			$u = home_url();
			if ( is_string( $u ) && $u !== '' ) {
				return $u;
			}
		}
		return defined( 'WP_HOME' ) ? (string) WP_HOME : '';
	}
}
