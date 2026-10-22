<?php
/**
 * Unit tests for the plain-text price label.
 *
 * Rule-value search labels were built from get_price_html(). For a product on
 * sale that markup carries WooCommerce's screen-reader spans, which survive tag
 * stripping and showed up as "Original price was: ..." in the label.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Utils\PriceLabel;

/**
 * Test the price label built for product search labels.
 */
class PriceLabelTest extends TestCase {

	/**
	 * Build a stand-in product with a sale-style price HTML.
	 *
	 * @param mixed $price Current price returned by get_price().
	 * @return object
	 */
	private function product( $price ): object {
		return new class( $price ) {
			/**
			 * Current price.
			 *
			 * @var mixed
			 */
			private $price;

			/**
			 * Constructor.
			 *
			 * @param mixed $price Current price.
			 */
			public function __construct( $price ) {
				$this->price = $price;
			}

			/**
			 * Current price.
			 *
			 * @return mixed
			 */
			public function get_price() {
				return $this->price;
			}

			/**
			 * Sale markup, as WooCommerce prints it, with the screen-reader text.
			 *
			 * @return string
			 */
			public function get_price_html(): string {
				return '<del aria-hidden="true">$45.00</del> <span class="screen-reader-text">Original price was: $45.00.</span>'
					. '<ins aria-hidden="true">$36.00</ins><span class="screen-reader-text">Current price is: $36.00.</span>';
			}
		};
	}

	/**
	 * Build a stand-in variable product with the given min and max variation prices.
	 *
	 * @param mixed $min Lowest variation price.
	 * @param mixed $max Highest variation price.
	 * @return object
	 */
	private function variable( $min, $max ): object {
		return new class( $min, $max ) {
			/**
			 * Variation prices keyed by "min" and "max".
			 *
			 * @var array<string, mixed>
			 */
			private array $prices;

			/**
			 * Constructor.
			 *
			 * @param mixed $min Lowest price.
			 * @param mixed $max Highest price.
			 */
			public function __construct( $min, $max ) {
				$this->prices = [
					'min' => $min,
					'max' => $max,
				];
			}

			/**
			 * Plain get_price() of a variable product is its lowest price.
			 *
			 * @return mixed
			 */
			public function get_price() {
				return $this->prices['min'];
			}

			/**
			 * Variation price, as WC_Product_Variable returns it.
			 *
			 * @param string $min_or_max Either "min" or "max".
			 * @param bool   $display    Whether to apply the tax-display setting.
			 * @return mixed
			 */
			public function get_variation_price( $min_or_max = 'min', $display = false ) {
				$price = $this->prices[ $min_or_max ];
				$rate  = $display ? (float) ( $GLOBALS['upsellbay_test_tax_multiplier'] ?? 1.0 ) : 1.0;

				return is_numeric( $price ) ? (float) $price * $rate : $price;
			}
		};
	}

	/**
	 * Build a stand-in grouped product whose children are registered for wc_get_product().
	 *
	 * @param array<int, mixed> $child_prices Child prices keyed by child ID.
	 * @return object
	 */
	private function grouped( array $child_prices ): object {
		$GLOBALS['upsellbay_test_products'] = [];
		foreach ( $child_prices as $child_id => $price ) {
			$GLOBALS['upsellbay_test_products'][ $child_id ] = $this->product( $price );
		}

		return new class( array_keys( $child_prices ) ) {
			/**
			 * Child IDs.
			 *
			 * @var array<int, int>
			 */
			private array $children;

			/**
			 * Constructor.
			 *
			 * @param array<int, int> $children Child IDs.
			 */
			public function __construct( array $children ) {
				$this->children = $children;
			}

			/**
			 * A grouped product has no price of its own.
			 *
			 * @return string
			 */
			public function get_price() {
				return '';
			}

			/**
			 * Child IDs.
			 *
			 * @return array<int, int>
			 */
			public function get_children(): array {
				return $this->children;
			}

			/**
			 * Product type check.
			 *
			 * @param string $type Type to test.
			 * @return bool
			 */
			public function is_type( $type ): bool {
				return 'grouped' === $type;
			}
		};
	}

	protected function tearDown(): void {
		unset( $GLOBALS['upsellbay_test_tax_multiplier'], $GLOBALS['upsellbay_test_products'] );
	}

	public function test_variable_product_with_differing_prices_shows_a_range(): void {
		$this->assertSame( '$10.00 – $20.00', PriceLabel::for_product( $this->variable( '10', '20' ) ) );
	}

	public function test_variable_product_with_equal_prices_shows_one_price(): void {
		$this->assertSame( '$10.00', PriceLabel::for_product( $this->variable( '10', '10' ) ) );
	}

	public function test_variable_product_without_a_price_gives_an_empty_label(): void {
		$this->assertSame( '', PriceLabel::for_product( $this->variable( '', '' ) ) );
	}

	public function test_grouped_product_shows_its_lowest_child_price(): void {
		$this->assertSame( '$7.50', PriceLabel::for_product( $this->grouped( [ 11 => '12', 12 => '7.5', 13 => '30' ] ) ) );
	}

	public function test_grouped_product_skips_unpriced_children(): void {
		$this->assertSame( '$12.00', PriceLabel::for_product( $this->grouped( [ 11 => '', 12 => '12' ] ) ) );
		$this->assertSame( '', PriceLabel::for_product( $this->grouped( [ 11 => '', 12 => 'free' ] ) ) );
		$this->assertSame( '', PriceLabel::for_product( $this->grouped( [] ) ) );
	}

	public function test_simple_price_follows_the_shop_tax_display_setting(): void {
		$GLOBALS['upsellbay_test_tax_multiplier'] = 1.2;

		$this->assertSame( '$12.00', PriceLabel::for_product( $this->product( '10' ) ) );
	}

	public function test_variable_range_follows_the_shop_tax_display_setting(): void {
		$GLOBALS['upsellbay_test_tax_multiplier'] = 1.5;

		$this->assertSame( '$15.00 – $30.00', PriceLabel::for_product( $this->variable( '10', '20' ) ) );
	}

	public function test_grouped_price_follows_the_shop_tax_display_setting(): void {
		$GLOBALS['upsellbay_test_tax_multiplier'] = 2.0;

		$this->assertSame( '$20.00', PriceLabel::for_product( $this->grouped( [ 11 => '10', 12 => '15' ] ) ) );
	}

	public function test_range_label_has_no_markup_or_entities(): void {
		$label = PriceLabel::for_product( $this->variable( '10', '20' ) );

		$this->assertSame( $label, strip_tags( $label ) );
		$this->assertStringNotContainsString( '&', $label );
	}

	public function test_sale_product_label_is_the_current_price_only(): void {
		$label = PriceLabel::for_product( $this->product( '36' ) );

		$this->assertSame( '$36.00', $label );
		$this->assertStringNotContainsString( 'Original price', $label );
		$this->assertStringNotContainsString( 'Current price', $label );
	}

	public function test_label_contains_no_markup_or_entities(): void {
		$label = PriceLabel::for_product( $this->product( '12.5' ) );

		$this->assertSame( '$12.50', $label );
		$this->assertSame( $label, strip_tags( $label ) );
		$this->assertStringNotContainsString( '&#', $label );
	}

	public function test_missing_or_non_numeric_price_gives_an_empty_label(): void {
		$this->assertSame( '', PriceLabel::for_product( $this->product( '' ) ) );
		$this->assertSame( '', PriceLabel::for_product( $this->product( 'free' ) ) );
		$this->assertSame( '', PriceLabel::for_product( new \stdClass() ) );
	}
}
