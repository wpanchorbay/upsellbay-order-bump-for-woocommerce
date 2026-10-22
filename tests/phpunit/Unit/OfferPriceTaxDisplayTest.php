<?php
/**
 * Unit tests for the offer card's prices under the store's tax display setting.
 *
 * The card formatted raw get_price() amounts through wc_price(), so a store
 * that shows prices including tax saw ex-tax amounts on the card (and, with
 * no discount, a lower price than the tax-aware get_price_html() it replaced).
 * Every amount now goes through wc_get_price_to_display(), and the saving is
 * the difference of the shown amounts.
 *
 * The bootstrap's wc_get_price_to_display() stub multiplies by
 * $GLOBALS['upsellbay_test_tax_multiplier'] to stand in for "including tax".
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Domain\Discounts\DiscountCalculator;
use WPAnchorBay\UpsellBay\Domain\Storefront\OfferPriceMarkup;

/**
 * Test OfferPriceMarkup in both tax display modes.
 */
class OfferPriceTaxDisplayTest extends TestCase {

	protected function tearDown(): void {
		unset( $GLOBALS['upsellbay_test_tax_multiplier'] );
		parent::tearDown();
	}

	/**
	 * Product priced 20.00 ex tax, not on sale.
	 */
	private function product(): object {
		return new class() {
			/** Current price. */
			public function get_price(): string {
				return '20';
			}

			/** Regular price. */
			public function get_regular_price(): string {
				return '20';
			}
		};
	}

	/**
	 * Render the price block.
	 *
	 * @param array<string, mixed> $meta Offer meta.
	 */
	private function html( array $meta ): string {
		return ( new OfferPriceMarkup( new DiscountCalculator() ) )->inner_html(
			$this->product(),
			array_merge(
				[
					'_ub_discount_type'  => 'percent',
					'_ub_discount_value' => '25',
				],
				$meta
			)
		);
	}

	/**
	 * Prices shown excluding tax: the stored amounts.
	 */
	public function test_excluding_tax_shows_stored_amounts(): void {
		$GLOBALS['upsellbay_test_tax_multiplier'] = 1.0;
		$html                                     = $this->html( [] );

		$this->assertStringContainsString( '20.00', $html );
		$this->assertStringContainsString( '15.00', $html );
		$this->assertMatchesRegularExpression( '/You save [^<]*5\.00/', $html );
	}

	/**
	 * Prices shown including tax: struck price, offer price and saving all
	 * include tax and stay consistent.
	 */
	public function test_including_tax_shows_tax_inclusive_amounts(): void {
		$GLOBALS['upsellbay_test_tax_multiplier'] = 1.2;
		$html                                     = $this->html( [] );

		$this->assertStringContainsString( '24.00', $html );
		$this->assertStringContainsString( '18.00', $html );
		$this->assertMatchesRegularExpression( '/You save [^<]*6\.00/', $html );
		$this->assertStringNotContainsString( '15.00', $html );
	}

	/**
	 * With no discount the single price includes tax too (the Block Checkout
	 * case that regressed from get_price_html()).
	 */
	public function test_including_tax_without_discount(): void {
		$GLOBALS['upsellbay_test_tax_multiplier'] = 1.2;
		$html                                     = $this->html( [ '_ub_discount_type' => 'none' ] );

		$this->assertStringContainsString( '24.00', $html );
		$this->assertStringNotContainsString( '20.00', $html );
		$this->assertStringNotContainsString( 'You save', $html );
	}
}
