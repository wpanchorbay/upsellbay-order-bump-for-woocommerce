<?php
/**
 * Route-level tests for the checkout bump toggle.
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
use WPAnchorBay\UpsellBay\Domain\Rules\RuleEvaluator;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleParser;

/**
 * Switching a checkout bump off and on again fires the accepted hook once.
 */
class BumpToggleRouteTest extends TestCase {

	/**
	 * In-memory WooCommerce session state.
	 *
	 * @var array<string, mixed>
	 */
	private array $session_state = [];

	/**
	 * Offer IDs reported as accepted.
	 *
	 * @var array<int, int>
	 */
	private array $accepted = [];

	protected function setUp(): void {
		parent::setUp();
		$this->session_state             = [];
		$this->accepted                  = [];
		$GLOBALS['upsellbay_test_hooks'] = [];

		add_action(
			Constants::hook_name( 'offer_accepted' ),
			function ( $offer_id ): void {
				$this->accepted[] = (int) $offer_id;
			}
		);
	}

	protected function tearDown(): void {
		$GLOBALS['upsellbay_test_hooks'] = [];
		parent::tearDown();
	}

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
	 * Build the route over an in-memory session.
	 *
	 * @param string $cart_item_key Key the add-to-cart adapter returns; empty means WooCommerce refused.
	 */
	private function routes( string $cart_item_key = 'item-key' ): PublicOfferRoutes {
		$session = $this->session();

		return new PublicOfferRoutes(
			static fn ( int $id ): ?array => [
				'id'   => $id,
				'meta' => [
					'_ub_offer_type'       => 'checkout_bump',
					'_ub_status'           => 'active',
					'_ub_offer_product_id' => 55,
					'_ub_discount_type'    => 'none',
					'_ub_discount_value'   => '0',
					'_ub_rules'            => [],
					'_ub_rules_match'      => 'all',
				],
			],
			new CartMutator(
				$session,
				new CartValidator(
					new RuleEvaluator( new RuleParser() ),
					new DiscountCalculator(),
					static fn ( int $product_id ): array => [
						'id'           => 55,
						'price'        => '30.00',
						'purchasable'  => true,
						'visible'      => true,
						'in_stock'     => true,
						'stock_status' => 'instock',
						'type'         => 'simple',
						'subscription' => false,
					]
				),
				new DiscountCalculator(),
				static fn (): string => $cart_item_key,
				static fn (): bool => true,
				static fn (): bool => false
			),
			$session,
			static fn (): bool => true,
			new Settings( static fn (): array => [ 'enabled' => true ] )
		);
	}

	/**
	 * Call the toggle route.
	 *
	 * @param PublicOfferRoutes $routes   Route object.
	 * @param bool              $accepted Whether the shopper switches the bump on.
	 * @return mixed
	 */
	private function toggle( PublicOfferRoutes $routes, bool $accepted ) {
		return $routes->bump_toggle(
			[
				'offer_id'  => 9,
				'placement' => 'checkout_bump',
				'accepted'  => $accepted,
				'token'     => $this->session()->ensure_token(),
			]
		);
	}

	public function test_on_off_on_fires_the_accepted_hook_once(): void {
		$routes = $this->routes();

		$this->toggle( $routes, true );
		$this->toggle( $routes, false );
		$this->toggle( $routes, true );

		$this->assertSame( [ 9 ], $this->accepted );
	}

	public function test_a_refused_add_does_not_use_up_the_claim(): void {
		$this->toggle( $this->routes( '' ), true );
		$this->assertSame( [], $this->accepted );

		$this->toggle( $this->routes( 'item-key' ), true );
		$this->assertSame( [ 9 ], $this->accepted );
	}

	public function test_the_next_order_counts_again(): void {
		$routes = $this->routes();

		$this->toggle( $routes, true );
		$this->session()->reset_accept_claims();
		$this->toggle( $routes, false );
		$this->toggle( $routes, true );

		$this->assertSame( [ 9, 9 ], $this->accepted );
	}

	public function test_switching_off_never_fires_the_hook(): void {
		$this->toggle( $this->routes(), false );

		$this->assertSame( [], $this->accepted );
	}
}
