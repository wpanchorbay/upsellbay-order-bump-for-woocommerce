<?php
/**
 * Unit tests for when the Block Checkout script is enqueued.
 *
 * The script used to be enqueued from the Checkout block's registration hook,
 * which fires on `init` for every request and so put the script on every
 * storefront page. It must wait for the parsed query to know it is on checkout.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Core\Settings;
use WPAnchorBay\UpsellBay\Data\CartSession;
use WPAnchorBay\UpsellBay\Integrations\WooCommerce\BlockCheckoutIntegration;

/**
 * Test the Block Checkout asset hook timing.
 */
class BlockCheckoutAssetHookTest extends TestCase {

	protected function setUp(): void {
		$this->reset_globals();
	}

	protected function tearDown(): void {
		$this->reset_globals();
	}

	/**
	 * Clear hook, checkout-state and enqueue-log globals.
	 */
	private function reset_globals(): void {
		$GLOBALS['upsellbay_test_hooks'] = [];
		unset(
			$GLOBALS['upsellbay_test_is_checkout'],
			$GLOBALS['upsellbay_test_blocks'],
			$GLOBALS['upsellbay_test_enqueued_scripts']
		);
	}

	/**
	 * Build the integration with offers enabled and an in-memory cart session.
	 */
	private function integration(): BlockCheckoutIntegration {
		$store = [];

		return new BlockCheckoutIntegration(
			new Settings(
				static function (): array {
					return [];
				},
				static function (): bool {
					return true;
				}
			),
			new CartSession(
				static function ( string $key ) use ( &$store ) {
					return $store[ $key ] ?? [];
				},
				static function ( string $key, $value ) use ( &$store ): void {
					$store[ $key ] = $value;
				}
			)
		);
	}

	public function test_nothing_is_enqueued_when_the_page_is_not_checkout(): void {
		$GLOBALS['upsellbay_test_is_checkout'] = false;
		$GLOBALS['upsellbay_test_blocks']      = [];

		$this->integration()->enqueue_asset();

		$this->assertSame( [], $GLOBALS['upsellbay_test_enqueued_scripts'] ?? [] );
	}

	public function test_script_is_enqueued_when_only_the_checkout_block_is_present(): void {
		$GLOBALS['upsellbay_test_is_checkout'] = false;
		$GLOBALS['upsellbay_test_blocks']      = [ 'woocommerce/checkout' ];

		$this->integration()->enqueue_asset();

		$this->assertSame( [ 'upsellbay-block-checkout' ], $GLOBALS['upsellbay_test_enqueued_scripts'] ?? [] );
	}

	public function test_asset_is_enqueued_after_the_query_is_known_not_on_init_registration(): void {
		( new BlockCheckoutIntegration() )->register_hooks();

		$this->assertNotEmpty(
			$GLOBALS['upsellbay_test_hooks']['wp_enqueue_scripts'] ?? [],
			'The checkout script must be enqueued on wp_enqueue_scripts, where is_checkout() is reliable.'
		);
		$this->assertArrayNotHasKey(
			'woocommerce_blocks_checkout_block_registration',
			$GLOBALS['upsellbay_test_hooks'],
			'The registration hook fires on init for every page and must not enqueue the script.'
		);
	}
}
