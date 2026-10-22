<?php
/**
 * Unit tests for the public-endpoint rate-limit bucket key.
 *
 * The bucket was keyed on WC()->session->get_customer_id(). For a cookieless
 * guest WooCommerce mints a fresh random ID on every request, so each request
 * got its own bucket (no limit at all) and wrote its own transient before the
 * token was rejected, flooding wp_options. has_session() did not fix it: it is
 * true for any (forged) cookie value, so only a verified cookie counts.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Api\Routes\PublicOfferRoutes;
use WPAnchorBay\UpsellBay\Core\Settings;
use WPAnchorBay\UpsellBay\Data\CartSession;
use WPAnchorBay\UpsellBay\Domain\Cart\CartMutator;
use WPAnchorBay\UpsellBay\Domain\Cart\CartValidator;
use WPAnchorBay\UpsellBay\Domain\Discounts\DiscountCalculator;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleEvaluator;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleParser;
use WPAnchorBay\UpsellBay\Utils\RateLimiter;

if ( ! class_exists( __NAMESPACE__ . '\\Test_Wc_Session' ) ) {
	/**
	 * Minimal WC_Session_Handler double.
	 */
	class Test_Wc_Session {
		/**
		 * Whether a session cookie (or logged-in user) exists.
		 *
		 * @var bool
		 */
		private bool $has_session;

		/**
		 * Customer ID. Empty means "mint a fresh random ID on every call", as
		 * WooCommerce does when the session cookie fails verification.
		 *
		 * @var string
		 */
		private string $customer_id;

		/**
		 * Customer ID from a session cookie that passed HMAC verification, or
		 * null when there is no verified cookie.
		 *
		 * @var string|null
		 */
		private ?string $verified_id;

		/**
		 * Constructor.
		 *
		 * @param bool        $has_session Whether has_session() reports a session.
		 * @param string      $customer_id Customer ID ('' rotates per call).
		 * @param string|null $verified_id Customer ID in a verified cookie.
		 */
		public function __construct( bool $has_session, string $customer_id, ?string $verified_id = null ) {
			$this->has_session = $has_session;
			$this->customer_id = $customer_id;
			$this->verified_id = $verified_id;
		}

		/**
		 * Mirrors WC_Session_Handler::has_session(): true for any cookie value.
		 */
		public function has_session(): bool {
			return $this->has_session;
		}

		/**
		 * Mirrors WC_Session::get_customer_id().
		 */
		public function get_customer_id(): string {
			return '' === $this->customer_id ? 't_' . bin2hex( random_bytes( 8 ) ) : $this->customer_id;
		}

		/**
		 * Mirrors WC_Session_Handler::get_session_cookie(): false unless the
		 * cookie's HMAC verified.
		 *
		 * @return array<int, string>|false
		 */
		public function get_session_cookie() {
			if ( null === $this->verified_id ) {
				return false;
			}

			return [ $this->verified_id, '9999999999', '9999999999', 'hash' ];
		}
	}
}

/**
 * Test RateLimiter::client_key() and the tokenless short-circuit.
 */
class RateLimitKeyTest extends TestCase {

	/**
	 * A cookieless guest gets the same bucket on every request, whatever random
	 * customer ID WooCommerce minted for it.
	 */
	public function test_cookieless_guest_is_keyed_on_address(): void {
		$first  = RateLimiter::client_key( new Test_Wc_Session( false, 't_' . md5( 'one' ) ), '203.0.113.9' );
		$second = RateLimiter::client_key( new Test_Wc_Session( false, 't_' . md5( 'two' ) ), '203.0.113.9' );

		$this->assertSame( $first, $second );
		$this->assertSame( 'ip:' . hash( 'sha256', '203.0.113.9' ), $first );
	}

	/**
	 * A forged session cookie makes has_session() true while WooCommerce mints a
	 * new customer ID per request; the bucket must not follow that ID.
	 */
	public function test_forged_cookie_does_not_rotate_the_bucket(): void {
		$session = new Test_Wc_Session( true, '' );

		$this->assertNotSame( $session->get_customer_id(), $session->get_customer_id() );

		$first  = RateLimiter::client_key( $session, '203.0.113.9' );
		$second = RateLimiter::client_key( $session, '203.0.113.9' );

		$this->assertSame( $first, $second );
		$this->assertSame( 'ip:' . hash( 'sha256', '203.0.113.9' ), $first );
	}

	/**
	 * A has_session() user whose stable customer ID is not backed by a verified
	 * cookie (for example a logged-in user without a cart cookie) shares the
	 * address bucket.
	 */
	public function test_unverified_customer_id_is_ignored(): void {
		$this->assertSame(
			'ip:' . hash( 'sha256', '203.0.113.9' ),
			RateLimiter::client_key( new Test_Wc_Session( true, 'abc123' ), '203.0.113.9' )
		);
	}

	/**
	 * A verified session cookie adds a per-session bucket under the address.
	 */
	public function test_verified_cookie_is_keyed_on_address_and_customer(): void {
		$this->assertSame(
			'ip:' . hash( 'sha256', '203.0.113.9' ) . '|session:abc123',
			RateLimiter::client_key( new Test_Wc_Session( true, 'abc123', 'abc123' ), '203.0.113.9' )
		);
	}

	/**
	 * No session handler and no address still yields one shared bucket.
	 */
	public function test_no_session_and_no_address_is_shared(): void {
		$this->assertSame( 'guest', RateLimiter::client_key( null, '' ) );
	}

	/**
	 * Build a limiter over an in-memory store with a fixed clock.
	 *
	 * @param array<string, array<string, int>> $store Backing store.
	 */
	private function limiter( array &$store ): RateLimiter {
		return new RateLimiter(
			static function ( string $key ) use ( &$store ): ?array {
				return $store[ $key ] ?? null;
			},
			static function ( string $key, array $value ) use ( &$store ): void {
				$store[ $key ] = $value;
			},
			static fn (): int => 1000
		);
	}

	/**
	 * Many verified sessions from one address are cut off by the address bucket.
	 */
	public function test_many_sessions_from_one_address_hit_the_outer_bucket(): void {
		$store   = [];
		$limiter = $this->limiter( $store );
		$allowed = 0;

		for ( $i = 0; $i < 40; $i++ ) {
			$key = RateLimiter::client_key( new Test_Wc_Session( true, 's' . $i, 's' . $i ), '203.0.113.9' );
			if ( $limiter->hit( 'bump-toggle', $key, 3, 60 ) ) {
				++$allowed;
			}
		}

		// Ceiling is 5 x 3 = 15; every session stays under its own limit of 3.
		$this->assertSame( 15, $allowed );
	}

	/**
	 * One session still hits its own limit before the address ceiling.
	 */
	public function test_one_session_hits_its_own_limit_first(): void {
		$store   = [];
		$limiter = $this->limiter( $store );
		$key     = RateLimiter::client_key( new Test_Wc_Session( true, 'abc', 'abc' ), '203.0.113.9' );
		$results = [];

		for ( $i = 0; $i < 5; $i++ ) {
			$results[] = $limiter->hit( 'bump-toggle', $key, 3, 60 );
		}

		$this->assertSame( [ true, true, true, false, false ], $results );
	}

	/**
	 * Cookieless guests keep the single address bucket with the plain limit.
	 */
	public function test_guest_bucket_is_unchanged(): void {
		$store   = [];
		$limiter = $this->limiter( $store );
		$key     = RateLimiter::client_key( null, '203.0.113.9' );
		$results = [];

		for ( $i = 0; $i < 5; $i++ ) {
			$results[] = $limiter->hit( 'bump-toggle', $key, 3, 60 );
		}

		$this->assertSame( [ true, true, true, false, false ], $results );
		$this->assertCount( 1, $store );
	}

	/**
	 * A request carrying no token is refused before the rate limiter writes.
	 */
	public function test_tokenless_request_writes_no_rate_limit_record(): void {
		$hits    = 0;
		$state   = [];
		$session = new CartSession(
			static function ( string $key ) use ( &$state ) {
				return $state[ $key ] ?? null;
			},
			static function ( string $key, $value ) use ( &$state ): void {
				$state[ $key ] = $value;
			}
		);
		$routes  = new PublicOfferRoutes(
			static fn ( int $id ): ?array => null,
			new CartMutator(
				$session,
				new CartValidator( new RuleEvaluator( new RuleParser() ), new DiscountCalculator() ),
				new DiscountCalculator(),
				static fn (): string => 'item-key',
				static fn (): bool => true,
				static fn (): bool => true
			),
			$session,
			static function () use ( &$hits ): bool {
				++$hits;
				return true;
			},
			new Settings( static fn (): array => [ 'enabled' => true ] )
		);

		$response = $routes->dismiss(
			[
				'offer_id'  => 9,
				'placement' => 'checkout_bump',
				'token'     => '',
			]
		);
		$status   = is_array( $response ) ? (int) $response['status'] : (int) $response->get_status();

		$this->assertSame( 403, $status );
		$this->assertSame( 0, $hits );
	}
}
