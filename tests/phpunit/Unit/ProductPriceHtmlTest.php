<?php
/**
 * Unit tests for the product price markup the offer editor renders.
 *
 * The editor puts the product search payload's `price` into the page as HTML.
 * It came straight from get_price_html(), which any plugin or theme can change
 * through the woocommerce_get_price_html filter, so script markup there ran in
 * the merchant's admin. The REST layer now passes it through wp_kses_post().
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Api\ProductsController;

/**
 * Test ProductsController's product payload.
 */
class ProductPriceHtmlTest extends TestCase {

	/**
	 * Format one product through the controller's private formatter.
	 *
	 * @param string $price_html Price markup the product reports.
	 * @return array<string, mixed>
	 */
	private function format( string $price_html ): array {
		$product = new class( $price_html ) {
			/**
			 * Price HTML.
			 *
			 * @var string
			 */
			private string $price_html;

			/**
			 * Constructor.
			 *
			 * @param string $price_html Price HTML.
			 */
			public function __construct( string $price_html ) {
				$this->price_html = $price_html;
			}

			/** ID. */
			public function get_id(): int {
				return 55;
			}

			/** Name. */
			public function get_name(): string {
				return 'Gift wrap';
			}

			/** SKU. */
			public function get_sku(): string {
				return 'GW';
			}

			/** Image ID. */
			public function get_image_id(): int {
				return 0;
			}

			/** Price. */
			public function get_price(): string {
				return '5';
			}

			/** Regular price. */
			public function get_regular_price(): string {
				return '5';
			}

			/** Price HTML. */
			public function get_price_html(): string {
				return $this->price_html;
			}
		};

		$method = new \ReflectionMethod( ProductsController::class, 'format_product' );
		$method->setAccessible( true );

		return $method->invoke( new ProductsController(), $product );
	}

	/**
	 * Script markup injected into the price HTML does not reach the editor.
	 */
	public function test_price_html_is_sanitized(): void {
		$payload = $this->format( '<strong>$5.00</strong><script>alert(1)</script><img src=x onerror=alert(2)>' );

		$this->assertStringNotContainsString( '<script', $payload['price'] );
		$this->assertStringNotContainsString( 'onerror', $payload['price'] );
		$this->assertStringContainsString( '<strong>$5.00</strong>', $payload['price'] );
	}
}
