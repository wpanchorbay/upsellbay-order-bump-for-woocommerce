<?php
/**
 * Unit tests for DiscountCalculator class.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Domain\Discounts\DiscountCalculator;

/**
 * Test DiscountCalculator class.
 */
class DiscountCalculatorTest extends TestCase {

	/**
	 * Test calculate with no discount.
	 */
	public function test_calculate_no_discount(): void {
		$calculator = new DiscountCalculator();
		$result     = $calculator->calculate( 100.00, array( '_ub_discount_type' => 'none' ) );

		$this->assertIsArray( $result );
		$this->assertSame( '100.000000', $result['original_price'] );
		$this->assertSame( '100.000000', $result['offer_price'] );
		$this->assertSame( '0.000000', $result['discount_amount'] );
		$this->assertSame( 'none', $result['discount_type'] );
	}

	/**
	 * Test calculate with percentage discount.
	 */
	public function test_calculate_percent_discount(): void {
		$calculator = new DiscountCalculator();
		$result     = $calculator->calculate(
			100.00,
			array(
				'_ub_discount_type'  => 'percent',
				'_ub_discount_value' => 10,
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( '100.000000', $result['original_price'] );
		$this->assertSame( '90.000000', $result['offer_price'] );
		$this->assertSame( '10.000000', $result['discount_amount'] );
		$this->assertSame( 'percent', $result['discount_type'] );
	}

	/**
	 * Test calculate with fixed amount discount.
	 */
	public function test_calculate_fixed_amount_discount(): void {
		$calculator = new DiscountCalculator();
		$result     = $calculator->calculate(
			100.00,
			array(
				'_ub_discount_type'  => 'fixed_amount',
				'_ub_discount_value' => 15,
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( '100.000000', $result['original_price'] );
		$this->assertSame( '85.000000', $result['offer_price'] );
		$this->assertSame( '15.000000', $result['discount_amount'] );
		$this->assertSame( 'fixed_amount', $result['discount_type'] );
	}

	/**
	 * Test calculate with fixed price.
	 */
	public function test_calculate_fixed_price(): void {
		$calculator = new DiscountCalculator();
		$result     = $calculator->calculate(
			100.00,
			array(
				'_ub_discount_type'  => 'fixed_price',
				'_ub_discount_value' => 75,
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( '100.000000', $result['original_price'] );
		$this->assertSame( '75.000000', $result['offer_price'] );
		$this->assertSame( '25.000000', $result['discount_amount'] );
		$this->assertSame( 'fixed_price', $result['discount_type'] );
	}

	/**
	 * Test calculate with negative price returns null.
	 */
	public function test_calculate_negative_price(): void {
		$calculator = new DiscountCalculator();
		$result     = $calculator->calculate( -10.00, array( '_ub_discount_type' => 'none' ) );

		$this->assertNull( $result );
	}

	/**
	 * Test calculate with invalid discount type returns null.
	 */
	public function test_calculate_invalid_discount_type(): void {
		$calculator = new DiscountCalculator();
		$result     = $calculator->calculate( 100.00, array( '_ub_discount_type' => 'invalid' ) );

		$this->assertNull( $result );
	}

	/**
	 * Test calculate with percentage over 100 caps at 100.
	 */
	public function test_calculate_percent_over_100(): void {
		$calculator = new DiscountCalculator();
		$result     = $calculator->calculate(
			100.00,
			array(
				'_ub_discount_type'  => 'percent',
				'_ub_discount_value' => 150,
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( '0.000000', $result['offer_price'] );
		$this->assertSame( '100.000000', $result['discount_amount'] );
	}
}