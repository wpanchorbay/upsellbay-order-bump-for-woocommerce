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
}
