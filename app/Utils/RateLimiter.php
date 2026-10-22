<?php
/**
 * Public endpoint rate limiter foundation.
 *
 * @package UpsellBay\Utils
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Utils;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use WPAnchorBay\UpsellBay\Core\Constants;

/**
 * Rate limits public write endpoints by endpoint and client key.
 *
 * @since 1.0.0
 */
final class RateLimiter {
	/**
	 * Separator between the address part and the verified session part of a client key.
	 *
	 * @since 1.0.2
	 */
	private const SESSION_SEPARATOR = '|session:';

	/**
	 * How many times the per-session limit the address-only bucket allows.
	 *
	 * @since 1.0.2
	 */
	private const IP_CEILING_FACTOR = 5;

	/**
	 * Transient reader.
	 *
	 * @var callable(string): ?array<string, int>
	 */
	private $reader;

	/**
	 * Transient writer.
	 *
	 * @var callable(string, array<string, int>, int): void
	 */
	private $writer;

	/**
	 * Time provider.
	 *
	 * @var callable(): int
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param callable|null $reader Optional reader.
	 * @param callable|null $writer Optional writer.
	 * @param callable|null $clock  Optional clock.
	 */
	public function __construct( ?callable $reader = null, ?callable $writer = null, ?callable $clock = null ) {
		$this->reader = $reader ?? static function ( string $key ): ?array {
			if ( ! function_exists( 'get_transient' ) ) {
				return null;
			}

			$value = get_transient( $key );
			return is_array( $value ) ? $value : null;
		};
		$this->writer = $writer ?? static function ( string $key, array $value, int $ttl ): void {
			if ( function_exists( 'set_transient' ) ) {
				set_transient( $key, $value, $ttl );
			}
		};
		$this->clock  = $clock ?? static fn (): int => time();
	}

	/**
	 * Record a hit and return whether it is allowed.
	 *
	 * @since 1.0.0
	 *
	 * @param string $endpoint Endpoint key.
	 * @param string $client_key IP/session/client key.
	 * @param int    $limit Max hits.
	 * @param int    $ttl Window length in seconds.
	 */
	public function hit( string $endpoint, string $client_key, int $limit = 30, int $ttl = 60 ): bool {
		$allowed = $this->count_hit( $this->key( $endpoint, $client_key ), $limit, $ttl );

		// A verified session cookie is cheap to mint, so every new session would
		// otherwise start a fresh bucket. The address-only bucket above it has a
		// higher ceiling and is counted in the same hit.
		$separator = strpos( $client_key, self::SESSION_SEPARATOR );
		if ( false !== $separator ) {
			$ip_allowed = $this->count_hit(
				$this->key( $endpoint, substr( $client_key, 0, $separator ) ),
				$limit * self::IP_CEILING_FACTOR,
				$ttl
			);
			$allowed    = $allowed && $ip_allowed;
		}

		return $allowed;
	}

	/**
	 * Count one hit against a single bucket.
	 *
	 * @since 1.0.2
	 *
	 * @param string $key   Storage key.
	 * @param int    $limit Max hits.
	 * @param int    $ttl   Window length in seconds.
	 */
	private function count_hit( string $key, int $limit, int $ttl ): bool {
		$now    = ( $this->clock )();
		$record = ( $this->reader )( $key );

		if ( ! is_array( $record ) || ( $record['expires'] ?? 0 ) <= $now ) {
			$record = [
				'count'   => 0,
				'expires' => $now + $ttl,
			];
		}

		++$record['count'];
		( $this->writer )( $key, $record, $ttl );

		return $record['count'] <= $limit;
	}

	/**
	 * Return a rate-limit client key the caller cannot rotate.
	 *
	 * The key always starts with the hashed client address (REMOTE_ADDR only;
	 * forwarded headers are client-controlled and never trusted). A WooCommerce
	 * customer ID is added on top only when it comes from a session cookie whose
	 * HMAC WooCommerce verified (WC_Session_Handler::get_session_cookie()).
	 *
	 * Neither has_session() nor get_customer_id() is proof: has_session() is
	 * true for any cookie value, and when the cookie fails verification
	 * WooCommerce mints a fresh random customer ID on every request. Keying on
	 * that ID would give a forged cookie a new bucket (and a new transient) per
	 * request. A verified cookie can only be issued by WooCommerce itself, and
	 * its bucket still sits under the client's address.
	 *
	 * @since 1.0.2
	 *
	 * @param object|null $session        WooCommerce session handler, if loaded.
	 * @param string      $remote_address Client address (REMOTE_ADDR).
	 */
	public static function client_key( ?object $session, string $remote_address ): string {
		$key = '' === $remote_address ? 'guest' : 'ip:' . hash( 'sha256', $remote_address );

		if ( null === $session || ! method_exists( $session, 'get_session_cookie' ) ) {
			return $key;
		}

		$cookie = $session->get_session_cookie();
		if ( ! is_array( $cookie ) || ! isset( $cookie[0] ) || ! is_string( $cookie[0] ) || '' === $cookie[0] ) {
			return $key;
		}

		return $key . self::SESSION_SEPARATOR . $cookie[0];
	}

	/**
	 * Build a storage key without exposing the raw client value.
	 *
	 * @since 1.0.0
	 *
	 * @param string $endpoint Endpoint key.
	 * @param string $client_key Client key.
	 */
	private function key( string $endpoint, string $client_key ): string {
		return Constants::OPTION_PREFIX . 'rate_' . md5( $endpoint . '|' . $client_key );
	}
}
