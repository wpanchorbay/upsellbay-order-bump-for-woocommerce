<?php
/**
 * Unit tests for OfferValidator class.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferSchema;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferValidator;

/**
 * Test OfferValidator class.
 */
class OfferValidatorTest extends TestCase {

	/**
	 * Build minimal valid active-offer meta for a given placement.
	 *
	 * @param string $type Offer type.
	 * @return array<string, mixed>
	 */
	private function base_meta( string $type ): array {
		return array(
			'_ub_offer_type'       => $type,
			'_ub_status'           => 'active',
			'_ub_offer_product_id' => 42,
			'_ub_discount_type'    => 'none',
			'_ub_discount_value'   => '0',
			'_ub_headline'         => 'Add this',
			'_ub_body'             => 'Useful add-on',
			'_ub_button_text'      => 'Add to order',
			'_ub_rules'            => array(),
			'_ub_rules_match'      => 'all',
			'_ub_show_image'       => true,
			'_ub_start_at'         => null,
			'_ub_end_at'           => null,
			'_ub_priority'         => 1,
		);
	}

	/**
	 * Test an unsupported product type is rejected on every placement.
	 *
	 * Composite, bundle, grouped, and variable-parent products must be
	 * rejected as offer targets regardless of placement — a discount
	 * applied to a third-party bundle/composite product's shared cart line
	 * can be silently overwritten by that product's own pricing logic, and
	 * this guard previously only applied to two of the four placements.
	 */
	public function test_rejects_unsupported_product_type_on_every_placement(): void {
		$product_context = static fn ( int $product_id ): array => array(
			'purchasable' => true,
			'in_stock'    => true,
			'visible'     => true,
			'type'        => 'variable',
		);

		foreach ( array( 'checkout_bump', 'product_upsell', 'cart_crosssell', 'thankyou_offer' ) as $placement ) {
			$validator = new OfferValidator( new OfferSchema(), static fn (): bool => true, $product_context );
			$result    = $validator->validate( $this->base_meta( $placement ) );

			$this->assertFalse( $result->is_valid(), "expected {$placement} to reject a variable-type product" );
			$this->assertArrayHasKey( '_ub_offer_product_id_type', $result->errors() );
		}
	}

	/**
	 * Test a simple product passes on every placement.
	 */
	public function test_accepts_simple_product_on_every_placement(): void {
		$product_context = static fn ( int $product_id ): array => array(
			'purchasable' => true,
			'in_stock'    => true,
			'visible'     => true,
			'type'        => 'simple',
		);

		foreach ( array( 'checkout_bump', 'product_upsell', 'cart_crosssell', 'thankyou_offer' ) as $placement ) {
			$validator = new OfferValidator( new OfferSchema(), static fn (): bool => true, $product_context );
			$result    = $validator->validate( $this->base_meta( $placement ) );

			$this->assertArrayNotHasKey( '_ub_offer_product_id_type', $result->errors(), "expected {$placement} to accept a simple product" );
		}
	}

	/**
	 * Test that a negative discount value is rejected, not silently clamped.
	 *
	 * validate() calls normalize() first, which clamps a negative discount
	 * value to 0 before the negativity check ever runs — so checking the
	 * already-normalized value can never actually catch a negative input.
	 * The check must run against the raw, pre-normalize value.
	 */
	public function test_rejects_negative_discount_value(): void {
		$product_context = static fn ( int $product_id ): array => array(
			'purchasable' => true,
			'in_stock'    => true,
			'visible'     => true,
			'type'        => 'simple',
		);
		$validator        = new OfferValidator( new OfferSchema(), static fn (): bool => true, $product_context );

		$meta                       = $this->base_meta( 'checkout_bump' );
		$meta['_ub_discount_type']  = 'fixed_amount';
		$meta['_ub_discount_value'] = '-10';
		$result                     = $validator->validate( $meta );

		$this->assertFalse( $result->is_valid() );
		$this->assertArrayHasKey( '_ub_discount_value', $result->errors() );
	}

	/**
	 * Test that a percentage discount over 100 is rejected.
	 */
	public function test_rejects_percent_discount_over_max(): void {
		$product_context = static fn ( int $product_id ): array => array(
			'purchasable' => true,
			'in_stock'    => true,
			'visible'     => true,
			'type'        => 'simple',
		);
		$validator        = new OfferValidator( new OfferSchema(), static fn (): bool => true, $product_context );

		$meta                       = $this->base_meta( 'checkout_bump' );
		$meta['_ub_discount_type']  = 'percent';
		$meta['_ub_discount_value'] = '150';
		$result                     = $validator->validate( $meta );

		$this->assertFalse( $result->is_valid() );
		$this->assertArrayHasKey( '_ub_discount_value_percent', $result->errors() );
	}
}
