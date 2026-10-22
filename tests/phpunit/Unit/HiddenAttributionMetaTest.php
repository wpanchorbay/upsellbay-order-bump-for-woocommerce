<?php
/**
 * Unit tests for hiding attribution meta on the admin order screen.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Core\Constants;
use WPAnchorBay\UpsellBay\Core\Plugin;

/**
 * Covers Plugin::hide_attribution_item_meta().
 */
final class HiddenAttributionMetaTest extends TestCase {

	/**
	 * Every attribution key is hidden and WooCommerce's own list is kept.
	 */
	public function test_attribution_keys_are_added_to_the_hidden_list(): void {
		$hidden = Plugin::instance()->hide_attribution_item_meta( [ '_reduced_stock' ] );

		$this->assertContains( '_reduced_stock', $hidden );
		$this->assertContains( Constants::ATTRIBUTION_OFFER_ID, $hidden );
		$this->assertContains( Constants::ATTRIBUTION_DISCOUNT_AMOUNT, $hidden );
		$this->assertContains( Constants::ATTRIBUTION_FOLLOW_ON_ORDER, $hidden );
		$this->assertSame( $hidden, array_values( array_unique( $hidden ) ) );
	}

	/**
	 * A non-array value from another filter does not break the list.
	 */
	public function test_non_array_input_is_tolerated(): void {
		$this->assertContains(
			Constants::ATTRIBUTION_OFFER_TYPE,
			Plugin::instance()->hide_attribution_item_meta( null )
		);
	}
}
