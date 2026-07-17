<?php
/**
 * Unit tests for OfferSchema class.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferSchema;

/**
 * Test OfferSchema class.
 */
class OfferSchemaTest extends TestCase {

	/**
	 * Test defaults returns expected keys.
	 */
	public function test_defaults(): void {
		$schema   = new OfferSchema();
		$defaults = $schema->defaults();

		$this->assertIsArray( $defaults );
		$this->assertArrayHasKey( '_ub_offer_type', $defaults );
		$this->assertArrayHasKey( '_ub_status', $defaults );
		$this->assertArrayHasKey( '_ub_offer_product_id', $defaults );
		$this->assertArrayHasKey( '_ub_discount_type', $defaults );
		$this->assertArrayHasKey( '_ub_discount_value', $defaults );
		$this->assertArrayHasKey( '_ub_headline', $defaults );
		$this->assertArrayHasKey( '_ub_priority', $defaults );
	}

	/**
	 * Test offer_types returns only checkout_bump.
	 */
	public function test_offer_types(): void {
		$schema = new OfferSchema();
		$types  = $schema->offer_types();

		$this->assertIsArray( $types );
		$this->assertCount( 1, $types );
		$this->assertContains( 'checkout_bump', $types );
	}

	/**
	 * Test placements returns checkout bump label.
	 */
	public function test_placements(): void {
		$schema     = new OfferSchema();
		$placements = $schema->placements();

		$this->assertIsArray( $placements );
		$this->assertArrayHasKey( 'checkout_bump', $placements );
		$this->assertSame( 'Checkout bump', $placements['checkout_bump'] );
	}

	/**
	 * Test statuses returns expected values.
	 */
	public function test_statuses(): void {
		$schema   = new OfferSchema();
		$statuses = $schema->statuses();

		$this->assertIsArray( $statuses );
		$this->assertContains( 'active', $statuses );
		$this->assertContains( 'paused', $statuses );
		$this->assertContains( 'draft', $statuses );
	}

	/**
	 * Test discount_types returns expected values.
	 */
	public function test_discount_types(): void {
		$schema = new OfferSchema();
		$types  = $schema->discount_types();

		$this->assertIsArray( $types );
		$this->assertContains( 'none', $types );
		$this->assertContains( 'percent', $types );
		$this->assertContains( 'fixed_amount', $types );
		$this->assertContains( 'fixed_price', $types );
	}
}