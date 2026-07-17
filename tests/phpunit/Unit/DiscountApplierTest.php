<?php
/**
 * Unit tests for DiscountApplier class.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Domain\Discounts\DiscountApplier;

if ( ! class_exists( __NAMESPACE__ . '\\Test_Cart_Product' ) ) {
	/**
	 * Minimal WC_Product double exposing only what DiscountApplier touches.
	 */
	class Test_Cart_Product {
		/**
		 * Current price.
		 *
		 * @var string
		 */
		public string $price;

		/**
		 * Constructor.
		 *
		 * @param string $price Price.
		 */
		public function __construct( string $price ) {
			$this->price = $price;
		}

		/**
		 * Set price.
		 *
		 * @param string $price Price.
		 */
		public function set_price( string $price ): void {
			$this->price = $price;
		}
	}
}

/**
 * Test DiscountApplier class.
 */
class DiscountApplierTest extends TestCase {

	protected function tearDown(): void {
		\WC_Subscriptions_Product::$is_subscription_result = false;
		parent::tearDown();
	}

	/**
	 * Test a normal product receives the stored offer price.
	 */
	public function test_apply_to_cart_item_sets_offer_price(): void {
		$product = new Test_Cart_Product( '30.000000' );

		( new DiscountApplier() )->apply_to_cart_item(
			array(
				'data'            => $product,
				'_ub_offer_price' => '21.000000',
			)
		);

		$this->assertSame( '21.000000', $product->price );
	}

	/**
	 * Test a subscription product's price is left untouched.
	 *
	 * A discounted price on the initial cart item would carry forward into
	 * every recurring renewal, not just the first charge.
	 */
	public function test_apply_to_cart_item_skips_subscription_products(): void {
		$product                                            = new Test_Cart_Product( '30.000000' );
		\WC_Subscriptions_Product::$is_subscription_result = true;

		( new DiscountApplier() )->apply_to_cart_item(
			array(
				'data'            => $product,
				'_ub_offer_price' => '21.000000',
			)
		);

		$this->assertSame( '30.000000', $product->price );
	}

	/**
	 * Test a missing offer price leaves the product untouched.
	 */
	public function test_apply_to_cart_item_without_offer_price_does_nothing(): void {
		$product = new Test_Cart_Product( '30.000000' );

		( new DiscountApplier() )->apply_to_cart_item( array( 'data' => $product ) );

		$this->assertSame( '30.000000', $product->price );
	}
}
