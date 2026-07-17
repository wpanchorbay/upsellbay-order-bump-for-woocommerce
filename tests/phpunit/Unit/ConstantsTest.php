<?php
/**
 * Unit tests for Constants class.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Core\Constants;

/**
 * Test Constants class.
 */
class ConstantsTest extends TestCase {

	/**
	 * Test hook_name generates correct prefix.
	 */
	public function test_hook_name(): void {
		$result = Constants::hook_name( 'test_action' );
		$this->assertSame( 'upsellbay_test_action', $result );
	}

	/**
	 * Test asset_handle generates correct prefix.
	 */
	public function test_asset_handle(): void {
		$result = Constants::asset_handle( 'admin' );
		$this->assertSame( 'upsellbay-admin', $result );
	}

	/**
	 * Test constant values.
	 */
	public function test_constant_values(): void {
		$this->assertSame( 'upsellbay-order-bump-for-woocommerce', Constants::TEXT_DOMAIN );
		$this->assertSame( 'upsellbay-order-bump-for-woocommerce', Constants::PLUGIN_SLUG );
		$this->assertSame( 'upsellbay/v1', Constants::REST_NAMESPACE );
		$this->assertSame( 'upsellbay_settings', Constants::SETTINGS_OPTION );
		$this->assertSame( 'upsellbay_offer', Constants::OFFER_POST_TYPE );
		$this->assertSame( '_ub_', Constants::META_PREFIX );
		$this->assertSame( 'upsellbay_', Constants::HOOK_PREFIX );
		$this->assertSame( 'upsellbay-', Constants::ASSET_HANDLE_PREFIX );
	}
}