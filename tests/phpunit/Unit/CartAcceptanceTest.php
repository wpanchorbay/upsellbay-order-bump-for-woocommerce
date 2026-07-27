<?php
/**
 * Unit tests for cart acceptance behaviour.
 *
 * Covers two regressions: reporting success when WooCommerce refused the
 * add_to_cart call, and blocking every subscription product at accept time even
 * when the offer carries no discount (which OfferValidator allows to be saved).
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Data\CartSession;
use WPAnchorBay\UpsellBay\Domain\Cart\CartMutator;
use WPAnchorBay\UpsellBay\Domain\Cart\CartValidator;
use WPAnchorBay\UpsellBay\Domain\Discounts\DiscountCalculator;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleEvaluator;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleParser;
use WPAnchorBay\UpsellBay\Utils\TokenHelper;

/**
 * Test CartMutator and CartValidator acceptance rules.
 */
class CartAcceptanceTest extends TestCase {

	/**
	 * In-memory session store.
	 *
	 * @var array<string, mixed>
	 */
	private array $store = [];

	protected function setUp(): void {
		parent::setUp();
		$this->store = [];
	}

	/**
	 * Build an offer payload.
	 *
	 * @param string $discount_type Discount type.
	 * @return array<string, mixed>
	 */
	private function offer( string $discount_type = 'percent' ): array {
		return [
			'id'    => 128,
			'title' => 'Test bump',
			'meta'  => [
				'_ub_offer_type'        => 'checkout_bump',
				'_ub_status'            => 'active',
				'_ub_offer_product_id'  => 55,
				'_ub_discount_type'     => $discount_type,
				'_ub_discount_value'    => '50',
				'_ub_rules'             => [],
				'_ub_rules_match'       => 'all',
			],
		];
	}

	/**
	 * Build a product context array.
	 *
	 * @param bool $subscription Whether the product is a subscription.
	 * @return array<string, mixed>
	 */
	private function product( bool $subscription = false ): array {
		return [
			'id'           => 55,
			'price'        => '30.00',
			'purchasable'  => true,
			'visible'      => true,
			'in_stock'     => true,
			'stock_status' => 'instock',
			'type'         => 'simple',
			'subscription' => $subscription,
		];
	}

	/**
	 * Build a CartMutator whose add_to_cart adapter returns a fixed key.
	 *
	 * @param string               $cart_item_key Key the adapter returns.
	 * @param array<string, mixed> $product       Product context.
	 */
	private function mutator( string $cart_item_key, array $product ): CartMutator {
		$session = new CartSession(
			function ( string $key ) {
				return $this->store[ $key ] ?? [];
			},
			function ( string $key, $value ): void {
				$this->store[ $key ] = $value;
			},
			new TokenHelper()
		);

		$validator = new CartValidator(
			new RuleEvaluator( new RuleParser() ),
			new DiscountCalculator(),
			static fn ( int $product_id ): ?array => $product
		);

		return new CartMutator(
			$session,
			$validator,
			new DiscountCalculator(),
			static fn ( int $product_id, int $quantity, array $item_data ): string => $cart_item_key,
			static fn ( string $key ): bool => true,
			static fn ( string $key ): bool => false
		);
	}

	/**
	 * A successful add returns success with the cart item key.
	 */
	public function test_accept_succeeds_when_add_to_cart_returns_key(): void {
		$result = $this->mutator( 'abc123', $this->product() )
			->accept( $this->offer(), 'checkout_bump', [] );

		$this->assertTrue( $result['success'] );
		$this->assertSame( 'abc123', $result['cart_item_key'] );
	}

	/**
	 * A refused add must report failure, not a phantom success.
	 */
	public function test_accept_fails_when_add_to_cart_is_refused(): void {
		$result = $this->mutator( '', $this->product() )
			->accept( $this->offer(), 'checkout_bump', [] );

		$this->assertFalse( $result['success'] );
		$this->assertContains( 'add_to_cart_failed', $result['errors'] );
	}

	/**
	 * A discounted subscription product is rejected.
	 */
	public function test_discounted_subscription_is_rejected(): void {
		$validator = new CartValidator(
			new RuleEvaluator( new RuleParser() ),
			new DiscountCalculator(),
			fn ( int $product_id ): ?array => $this->product( true )
		);

		$result = $validator->validate( $this->offer( 'percent' ), 'checkout_bump', [] );

		$this->assertFalse( $result['valid'] );
		$this->assertContains( 'subscription_discount_blocked', $result['errors'] );
	}

	/**
	 * A subscription product with no discount is allowed, matching what
	 * OfferValidator permits at save time.
	 */
	public function test_undiscounted_subscription_is_allowed(): void {
		$validator = new CartValidator(
			new RuleEvaluator( new RuleParser() ),
			new DiscountCalculator(),
			fn ( int $product_id ): ?array => $this->product( true )
		);

		$result = $validator->validate( $this->offer( 'none' ), 'checkout_bump', [] );

		$this->assertNotContains( 'subscription_discount_blocked', $result['errors'] );
	}

	/**
	 * A product type that cannot be saved as an offer target is also rejected
	 * at accept time, so the two validators agree.
	 */
	public function test_unsupported_product_type_is_rejected(): void {
		$product         = $this->product();
		$product['type'] = 'variable';

		$validator = new CartValidator(
			new RuleEvaluator( new RuleParser() ),
			new DiscountCalculator(),
			static fn ( int $product_id ): ?array => $product
		);

		$result = $validator->validate( $this->offer(), 'checkout_bump', [] );

		$this->assertFalse( $result['valid'] );
		$this->assertContains( 'unsupported_product_type', $result['errors'] );
	}
}
