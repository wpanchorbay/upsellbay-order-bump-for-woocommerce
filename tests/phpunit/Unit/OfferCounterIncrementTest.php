<?php
/**
 * Unit tests for offer performance counters.
 *
 * Two problems shipped in 1.0.0:
 *
 * - Increments were a read-modify-write in PHP, so two shoppers hitting the
 *   same offer in the same moment lost one of the two counts. Checkout traffic
 *   is exactly where that happens.
 * - Block Checkout recorded no views at all. Views were only written while
 *   rendering markup server-side, which never happens on a block store, so the
 *   dashboard read zero views against a rising accept count.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Data\OfferRepository;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferSchema;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferValidator;

/**
 * Test counter increments and the routes that drive them.
 */
class OfferCounterIncrementTest extends TestCase {

	/**
	 * Recorded increment calls.
	 *
	 * @var array<int, array{0: int, 1: string}>
	 */
	private array $increments = [];

	/**
	 * Meta store for the fallback path.
	 *
	 * @var array<string, mixed>
	 */
	private array $meta = [];

	protected function setUp(): void {
		parent::setUp();
		$this->increments                = [];
		$this->meta                      = [];
		$GLOBALS['upsellbay_test_posts'] = [
			9 => [
				'ID'          => 9,
				'post_type'   => 'upsellbay_offer',
				'post_status' => 'publish',
				'post_title'  => 'Fixture',
			],
		];
	}

	protected function tearDown(): void {
		$GLOBALS['upsellbay_test_posts'] = [];
		parent::tearDown();
	}

	/**
	 * Repository wired to record increments rather than touch a database.
	 *
	 * @param callable|null $increment Increment adapter.
	 */
	private function repository( ?callable $increment = null ): OfferRepository {
		return new OfferRepository(
			new OfferValidator( new OfferSchema() ),
			null,
			null,
			null,
			null,
			function ( int $id, string $key, $value ): bool {
				$this->meta[ $id . '|' . $key ] = $value;

				return true;
			},
			fn ( int $id, string $key ) => $this->meta[ $id . '|' . $key ] ?? '',
			null,
			$increment ?? function ( int $id, string $key ): bool {
				$this->increments[] = [ $id, $key ];

				return true;
			}
		);
	}

	/**
	 * Each counter type maps to its own meta key, and the increment goes through
	 * the atomic adapter rather than a read-then-write.
	 */
	public function test_counter_types_route_to_the_atomic_adapter(): void {
		$repository = $this->repository();

		$this->assertTrue( $repository->increment_counter( 9, 'views' ) );
		$this->assertTrue( $repository->increment_counter( 9, 'accepts' ) );
		$this->assertTrue( $repository->increment_counter( 9, 'dismissals' ) );

		$this->assertSame(
			[
				[ 9, '_ub_counter_views' ],
				[ 9, '_ub_counter_accepts' ],
				[ 9, '_ub_counter_dismissals' ],
			],
			$this->increments
		);
	}

	/**
	 * The ID guard still runs first. A counter is reachable from public
	 * endpoints, so an arbitrary post ID must never reach a meta write.
	 */
	public function test_a_non_offer_id_is_rejected_before_any_write(): void {
		$GLOBALS['upsellbay_test_posts'][12] = [
			'ID'          => 12,
			'post_type'   => 'page',
			'post_status' => 'publish',
			'post_title'  => 'Not an offer',
		];

		$this->assertFalse( $this->repository()->increment_counter( 12, 'views' ) );
		$this->assertSame( [], $this->increments );
	}

	/**
	 * Without a database the repository still counts, so the domain stays
	 * testable and a non-standard environment does not lose every metric.
	 */
	public function test_the_php_fallback_still_increments(): void {
		$repository = new OfferRepository(
			new OfferValidator( new OfferSchema() ),
			null,
			null,
			null,
			null,
			function ( int $id, string $key, $value ): bool {
				$this->meta[ $id . '|' . $key ] = $value;

				return true;
			},
			fn ( int $id, string $key ) => $this->meta[ $id . '|' . $key ] ?? ''
		);

		$repository->increment_counter( 9, 'views' );
		$repository->increment_counter( 9, 'views' );

		$this->assertSame( 2, (int) $this->meta['9|_ub_counter_views'] );
	}

	/**
	 * Block Checkout has no server-side render to count from, so the Store API
	 * data callback must stay out of the counting business and the block must
	 * report its own impressions instead.
	 */
	public function test_store_api_does_not_count_views_and_the_block_reports_them(): void {
		$root      = dirname( __DIR__, 3 );
		$extender  = (string) file_get_contents( $root . '/app/Integrations/WooCommerce/StoreApiExtender.php' );
		$routes    = (string) file_get_contents( $root . '/app/Api/Routes/PublicOfferRoutes.php' );
		$block_js  = (string) file_get_contents( $root . '/src/block-checkout/checkout-bump.js' );
		$bootstrap = (string) file_get_contents( $root . '/app/Core/Plugin.php' );

		$this->assertStringNotContainsString(
			"increment_counter",
			$extender,
			'The cart data callback also runs for the cart page and on every cart mutation, so it must not count views.'
		);
		$this->assertStringContainsString( "'/offer-view'", $routes, 'Block Checkout needs a route to report an impression to.' );
		$this->assertStringContainsString( "'/upsellbay/v1/offer-view'", $block_js, 'The block must report the offers it puts on screen.' );
		$this->assertStringContainsString( "'offer_viewed'", $bootstrap, 'A reported view must reach the counter.' );
	}
}
