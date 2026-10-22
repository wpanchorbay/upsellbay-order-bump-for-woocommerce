<?php
/**
 * Unit tests for the one-discounted-unit guarantee.
 *
 * An accepted offer discounts one unit. A shopper who raised the bump line's
 * quantity (cart page or Store API update-item) used to get every unit at the
 * offer price: verified live, quantity 3 gave $16 x 3 against a $18 regular
 * price. The applier now sets the unit price that leaves exactly one unit
 * discounted, whatever path changed the quantity.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Domain\Discounts\DiscountApplier;

if ( ! class_exists( __NAMESPACE__ . '\\Test_Priced_Product' ) ) {
	/**
	 * Minimal WC_Product double with a readable and writable price.
	 */
	class Test_Priced_Product {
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
		 * Get price.
		 */
		public function get_price(): string {
			return $this->price;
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
 * Test DiscountApplier quantity handling.
 */
class DiscountQuantityTest extends TestCase {

	/**
	 * Build an applier with a fixed regular price and decimals.
	 *
	 * @param string|null $regular  Regular price, or null when it cannot be determined.
	 * @param int         $decimals Store price decimals.
	 */
	private function applier( ?string $regular, int $decimals = 2 ): DiscountApplier {
		return new DiscountApplier(
			static fn ( array $cart_item ): ?string => $regular,
			static fn (): int => $decimals
		);
	}

	/**
	 * Apply to a cart item and return the price set on its product.
	 *
	 * @param DiscountApplier $applier  Applier.
	 * @param string          $offer    Stored offer price.
	 * @param int             $quantity Line quantity.
	 */
	private function applied_price( DiscountApplier $applier, string $offer, int $quantity ): string {
		$product = new Test_Priced_Product( '18.00' );

		$applier->apply_to_cart_item(
			[
				'data'            => $product,
				'quantity'        => $quantity,
				'product_id'      => 55,
				'_ub_offer_price' => $offer,
			]
		);

		return $product->price;
	}

	/**
	 * The live repro: quantity 3 must total 16 + 18 + 18 = 52.00, not 48.00.
	 */
	public function test_only_one_unit_is_discounted_when_quantity_rises(): void {
		$unit = $this->applied_price( $this->applier( '18.00' ), '16.000000', 3 );

		$this->assertSame( '52.00', number_format( round( (float) $unit * 3, 2 ), 2, '.', '' ) );
		$this->assertNotSame( '16.000000', $unit );
	}

	/**
	 * An even split is exact to the store's decimals.
	 */
	public function test_even_split_is_exact(): void {
		$this->assertSame( '17.00', $this->applied_price( $this->applier( '18.00' ), '16.000000', 2 ) );
	}

	/**
	 * Quantity 1 keeps the stored offer price untouched.
	 */
	public function test_quantity_one_is_unchanged(): void {
		$this->assertSame( '16.000000', $this->applied_price( $this->applier( '18.00' ), '16.000000', 1 ) );
	}

	/**
	 * Fail closed: an unknown regular price means no discount on a raised line.
	 */
	public function test_unknown_regular_price_applies_no_discount(): void {
		$this->assertSame( '18.00', $this->applied_price( $this->applier( null ), '16.000000', 3 ) );
	}

	/**
	 * Uneven splits still land on the exact line total once WooCommerce rounds.
	 *
	 * @dataProvider uneven_cases
	 *
	 * @param string $offer    Offer price.
	 * @param string $regular  Regular price.
	 * @param int    $quantity Quantity.
	 * @param int    $decimals Store decimals.
	 * @param string $expected Expected line total.
	 */
	public function test_line_total_is_exact( string $offer, string $regular, int $quantity, int $decimals, string $expected ): void {
		$unit = $this->applier( $regular, $decimals )->unit_price( $offer, $regular, $quantity );

		$this->assertSame(
			$expected,
			number_format( round( (float) $unit * $quantity, $decimals ), $decimals, '.', '' )
		);
	}

	/**
	 * Uneven split cases.
	 *
	 * @return array<string, array{0: string, 1: string, 2: int, 3: int, 4: string}>
	 */
	public function uneven_cases(): array {
		return [
			'thirds'          => [ '9.99', '10.00', 3, 2, '29.99' ],
			'sevenths'        => [ '0.01', '19.99', 7, 2, '119.95' ],
			'large quantity'  => [ '1.00', '3.33', 999, 2, '3324.34' ],
			'three decimals'  => [ '1.001', '2.002', 3, 3, '5.005' ],
			'zero decimals'   => [ '1000', '1500', 4, 0, '5500' ],
			'free first unit' => [ '0', '12.50', 3, 2, '25.00' ],
		];
	}

	/**
	 * The default resolver reads a fresh product, not the already-priced `data`.
	 *
	 * WooCommerce runs totals more than once per request on the same cart item
	 * objects; blending against `data` would compound the discount each pass.
	 */
	public function test_repeated_totals_runs_do_not_compound(): void {
		$GLOBALS['upsellbay_test_products'][55] = new Test_Priced_Product( '18.00' );
		$applier                                = new DiscountApplier( null, static fn (): int => 2 );
		$product                                = new Test_Priced_Product( '18.00' );
		$item                                   = [
			'data'            => $product,
			'quantity'        => 3,
			'product_id'      => 55,
			'_ub_offer_price' => '16.000000',
		];

		$applier->apply_to_cart_item( $item );
		$first = $product->price;
		$applier->apply_to_cart_item( $item );

		unset( $GLOBALS['upsellbay_test_products'][55] );

		$this->assertSame( $first, $product->price );
		$this->assertSame( '52.00', number_format( round( (float) $product->price * 3, 2 ), 2, '.', '' ) );
	}
}
