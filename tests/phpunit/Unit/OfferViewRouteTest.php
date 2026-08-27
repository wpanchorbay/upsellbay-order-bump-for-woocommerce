<?php
/**
 * Unit tests for the offer-view route.
 *
 * Block Checkout renders from the Store API cart response, which is also
 * fetched on the cart page and re-fetched on every cart mutation, so the server
 * cannot tell a real impression from a background refresh. The block reports
 * what it displayed to this route instead. It carries the same guards as every
 * other public offer route: an unauthenticated caller must not be able to
 * inflate a merchant's numbers or write meta onto an arbitrary post.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Api\Routes\PublicOfferRoutes;
use WPAnchorBay\UpsellBay\Core\Constants;
use WPAnchorBay\UpsellBay\Core\Settings;
use WPAnchorBay\UpsellBay\Data\CartSession;
use WPAnchorBay\UpsellBay\Domain\Cart\CartMutator;
use WPAnchorBay\UpsellBay\Domain\Cart\CartValidator;
use WPAnchorBay\UpsellBay\Domain\Discounts\DiscountCalculator;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferSchema;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleEvaluator;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleParser;

/**
 * Test the offer-view route's guards and its counting side effect.
 */
class OfferViewRouteTest extends TestCase {

	/**
	 * In-memory WooCommerce session state.
	 *
	 * @var array<string, mixed>
	 */
	private array $session_state = [];

	/**
	 * Offer IDs reported as viewed.
	 *
	 * @var array<int, int>
	 */
	private array $viewed = [];

	protected function setUp(): void {
		parent::setUp();
		$this->session_state             = [];
		$this->viewed                    = [];
		$GLOBALS['upsellbay_test_hooks'] = [];

		add_action(
			Constants::hook_name( 'offer_viewed' ),
			function ( $offer_id ): void {
				$this->viewed[] = (int) $offer_id;
			}
		);
	}

	protected function tearDown(): void {
		$GLOBALS['upsellbay_test_hooks'] = [];
		parent::tearDown();
	}

	/**
	 * Build the route object over an in-memory session.
	 *
	 * @param bool $offer_exists Whether the offer loader resolves the ID.
	 * @param bool $rate_limited Whether the rate limiter rejects the call.
	 */
	private function routes( bool $offer_exists = true, bool $rate_limited = false ): PublicOfferRoutes {
		$session = $this->session();

		return new PublicOfferRoutes(
			static fn ( int $id ): ?array => $offer_exists
				? [
					'id'   => $id,
					'meta' => [ '_ub_offer_type' => OfferSchema::TYPE_CHECKOUT_BUMP ],
				]
				: null,
			new CartMutator(
				$session,
				new CartValidator( new RuleEvaluator( new RuleParser() ), new DiscountCalculator() ),
				new DiscountCalculator(),
				static fn (): string => 'item-key',
				static fn (): bool => true,
				static fn (): bool => true
			),
			$session,
			static fn (): bool => ! $rate_limited,
			new Settings( static fn (): array => [ 'enabled' => true ] )
		);
	}

	/**
	 * A cart session backed by an array rather than WooCommerce.
	 */
	private function session(): CartSession {
		return new CartSession(
			function ( string $key ) {
				return $this->session_state[ $key ] ?? null;
			},
			function ( string $key, $value ): void {
				$this->session_state[ $key ] = $value;
			}
		);
	}

	/**
	 * Read a status code off whatever the route returned.
	 *
	 * @param mixed $response Route response.
	 */
	private function status( $response ): int {
		if ( is_array( $response ) ) {
			return (int) ( $response['status'] ?? 0 );
		}

		return (int) $response->get_status();
	}

	/**
	 * A shopper carrying the token this session issued records a view.
	 */
	public function test_a_valid_session_token_records_a_view(): void {
		$routes = $this->routes();
		$token  = $this->session()->ensure_token();

		$response = $routes->offer_view(
			[
				'offer_id'  => 9,
				'placement' => OfferSchema::TYPE_CHECKOUT_BUMP,
				'token'     => $token,
			]
		);

		$this->assertSame( 200, $this->status( $response ) );
		$this->assertSame( [ 9 ], $this->viewed );
	}

	/**
	 * No token, no count. Otherwise anyone could inflate a merchant's numbers.
	 */
	public function test_an_invalid_token_is_rejected(): void {
		$routes = $this->routes();
		$this->session()->ensure_token();

		$response = $routes->offer_view(
			[
				'offer_id'  => 9,
				'placement' => OfferSchema::TYPE_CHECKOUT_BUMP,
				'token'     => 'not-the-issued-token',
			]
		);

		$this->assertSame( 403, $this->status( $response ) );
		$this->assertSame( [], $this->viewed );
	}

	/**
	 * The offer is resolved before the action fires, so a caller-supplied ID
	 * cannot drive a counter write onto an arbitrary post.
	 */
	public function test_an_unknown_offer_does_not_fire_the_view_action(): void {
		$routes = $this->routes( false );
		$token  = $this->session()->ensure_token();

		$response = $routes->offer_view(
			[
				'offer_id'  => 9,
				'placement' => OfferSchema::TYPE_CHECKOUT_BUMP,
				'token'     => $token,
			]
		);

		$this->assertSame( 404, $this->status( $response ) );
		$this->assertSame( [], $this->viewed );
	}

	/**
	 * Rate limiting runs ahead of the token check, as it does for every other
	 * public offer route.
	 */
	public function test_rate_limiting_applies_to_view_reports(): void {
		$routes = $this->routes( true, true );
		$token  = $this->session()->ensure_token();

		$response = $routes->offer_view(
			[
				'offer_id'  => 9,
				'placement' => OfferSchema::TYPE_CHECKOUT_BUMP,
				'token'     => $token,
			]
		);

		$this->assertSame( 429, $this->status( $response ) );
		$this->assertSame( [], $this->viewed );
	}

	/**
	 * A placement the merchant has switched off records nothing, matching the
	 * accept path: the master switches gate the write, not just the render.
	 */
	public function test_a_disabled_placement_records_nothing(): void {
		$session = $this->session();
		$routes  = new PublicOfferRoutes(
			static fn ( int $id ): ?array => [ 'id' => $id, 'meta' => [] ],
			new CartMutator(
				$session,
				new CartValidator( new RuleEvaluator( new RuleParser() ), new DiscountCalculator() ),
				new DiscountCalculator(),
				static fn (): string => 'item-key',
				static fn (): bool => true,
				static fn (): bool => true
			),
			$session,
			static fn (): bool => true,
			new Settings( static fn (): array => [ 'enabled' => false ] )
		);

		$response = $routes->offer_view(
			[
				'offer_id'  => 9,
				'placement' => OfferSchema::TYPE_CHECKOUT_BUMP,
				'token'     => $session->ensure_token(),
			]
		);

		$this->assertSame( 403, $this->status( $response ) );
		$this->assertSame( [], $this->viewed );
	}
}
