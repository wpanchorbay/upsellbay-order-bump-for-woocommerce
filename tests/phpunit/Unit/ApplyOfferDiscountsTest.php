<?php
/**
 * Unit tests for the price-apply step on accepted offers.
 *
 * Plugin::apply_offer_discounts() runs on every cart total calculation. It
 * used to keep the stored offer price when the offer no longer loaded (deleted
 * or unpublished) and never re-checked status, schedule or the merchant's
 * switches, so pausing a mispriced offer left its price in every cart that
 * already held it. It also discounted every unit after a quantity change.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Core\Container;
use WPAnchorBay\UpsellBay\Core\Plugin;
use WPAnchorBay\UpsellBay\Core\Settings;
use WPAnchorBay\UpsellBay\Data\OfferRepository;
use WPAnchorBay\UpsellBay\Domain\Discounts\DiscountApplier;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferEligibility;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferSchema;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferService;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferValidator;

require_once __DIR__ . '/DiscountQuantityTest.php';

if ( ! class_exists( __NAMESPACE__ . '\\Test_Cart' ) ) {
	/**
	 * Minimal WC_Cart double.
	 */
	class Test_Cart {
		/**
		 * Cart contents.
		 *
		 * @var array<string, array<string, mixed>>
		 */
		private array $items;

		/**
		 * Constructor.
		 *
		 * @param array<string, array<string, mixed>> $items Items.
		 */
		public function __construct( array $items ) {
			$this->items = $items;
		}

		/**
		 * Return cart contents.
		 *
		 * @return array<string, array<string, mixed>>
		 */
		public function get_cart(): array {
			return $this->items;
		}

		/**
		 * Like real WooCommerce inside woocommerce_before_calculate_totals:
		 * calculate_totals() has already reset the totals, so this reads 0.
		 */
		public function get_subtotal(): float {
			return 0.0;
		}
	}
}

/**
 * Test Plugin::apply_offer_discounts().
 */
class ApplyOfferDiscountsTest extends TestCase {

	/**
	 * Offer post status, or null when the offer no longer loads.
	 *
	 * @var string|null
	 */
	private ?string $post_status = 'publish';

	/**
	 * Stored offer meta.
	 *
	 * @var array<string, mixed>
	 */
	private array $meta = [];

	/**
	 * Settings the merchant has saved.
	 *
	 * @var array<string, mixed>
	 */
	private array $settings = [];

	protected function setUp(): void {
		parent::setUp();
		$this->post_status = 'publish';
		$this->settings    = [ 'enabled' => true ];
		$this->meta        = [
			'_ub_offer_type'       => 'checkout_bump',
			'_ub_status'           => 'active',
			'_ub_offer_product_id' => 55,
			'_ub_discount_type'    => 'fixed_price',
			'_ub_discount_value'   => '16',
			'_ub_rules'            => [],
			'_ub_rules_match'      => 'all',
		];
	}

	/**
	 * Run the price-apply step over one accepted bump line.
	 *
	 * @param int                                 $quantity    Line quantity.
	 * @param array<string, array<string, mixed>> $other_lines Other cart lines.
	 * @return string Price set on the line's product.
	 */
	private function run_apply( int $quantity = 1, array $other_lines = [] ): string {
		$container = Plugin::instance()->container();
		$validator = new OfferValidator( new OfferSchema() );

		$container->set( Settings::class, fn (): Settings => new Settings( fn (): array => $this->settings ) );
		$container->set(
			OfferService::class,
			fn (): OfferService => new OfferService(
				new OfferRepository(
					$validator,
					null,
					null,
					fn ( int $id ): ?array => null === $this->post_status
						? null
						: [
							'ID'          => $id,
							'post_status' => $this->post_status,
							'post_title'  => 'Bump',
						],
					null,
					null,
					fn ( int $id, string $key ) => $this->meta[ $key ] ?? null
				),
				$validator
			)
		);
		$container->set(
			OfferEligibility::class,
			static fn ( Container $c ): OfferEligibility => new OfferEligibility(
				[ $c->get( Settings::class ), 'placement_available' ]
			)
		);
		$container->set(
			DiscountApplier::class,
			static fn (): DiscountApplier => new DiscountApplier(
				static fn (): ?string => '18.00',
				static fn (): int => 2
			)
		);

		$product = new Test_Priced_Product( '18.00' );
		Plugin::instance()->apply_offer_discounts(
			new Test_Cart(
				array_merge(
					$other_lines,
					[
						'line' => [
							'_ub_offer_id'    => 128,
							'_ub_offer_price' => '16.000000',
							'product_id'      => 55,
							'quantity'        => $quantity,
							'data'            => $product,
						],
					]
				)
			)
		);

		return $product->price;
	}

	/**
	 * A live, published, active offer keeps its price.
	 */
	public function test_active_offer_keeps_its_price(): void {
		$this->assertSame( '16.000000', $this->run_apply() );
	}

	/**
	 * A deleted or unpublished offer no longer discounts the line.
	 */
	public function test_missing_offer_drops_the_discount(): void {
		$this->post_status = null;

		$this->assertSame( '18.00', $this->run_apply() );
	}

	/**
	 * Pausing a mispriced offer removes its price from carts already holding it.
	 */
	public function test_paused_offer_drops_the_discount(): void {
		$this->meta['_ub_status'] = 'paused';

		$this->assertSame( '18.00', $this->run_apply() );
	}

	/**
	 * An offer whose schedule has ended no longer discounts the line.
	 */
	public function test_expired_offer_drops_the_discount(): void {
		$this->meta['_ub_end_at'] = '2000-01-01 00:00';

		$this->assertSame( '18.00', $this->run_apply() );
	}

	/**
	 * Switching offers off (or turning on test mode for shoppers) drops the discount.
	 */
	public function test_switched_off_offers_drop_the_discount(): void {
		$this->settings = [ 'enabled' => false ];

		$this->assertSame( '18.00', $this->run_apply() );
	}

	/**
	 * Test mode hides the discount from shoppers.
	 */
	public function test_test_mode_drops_the_discount_for_shoppers(): void {
		$this->settings = [
			'enabled'   => true,
			'test_mode' => true,
		];

		$this->assertSame( '18.00', $this->run_apply() );
	}

	/**
	 * Raising the quantity discounts only one unit.
	 */
	public function test_raised_quantity_discounts_one_unit(): void {
		$this->assertSame( '17.00', $this->run_apply( 2 ) );
	}

	/**
	 * A bump keeps its price while its trigger product is in the cart.
	 */
	public function test_bump_keeps_its_price_while_the_trigger_is_in_the_cart(): void {
		$this->meta['_ub_trigger_product_ids'] = [ 10 ];

		$this->assertSame(
			'16.000000',
			$this->run_apply(
				1,
				[
					'trigger' => [
						'product_id' => 10,
						'quantity'   => 1,
					],
				]
			)
		);
	}

	/**
	 * Removing the trigger product after accepting the bump drops the discount.
	 */
	public function test_removed_trigger_drops_the_discount(): void {
		$this->meta['_ub_trigger_product_ids'] = [ 10 ];

		$this->assertSame(
			'18.00',
			$this->run_apply(
				1,
				[
					'other' => [
						'product_id' => 31,
						'quantity'   => 1,
					],
				]
			)
		);
	}

	/**
	 * Build a cart line priced for the subtotal sum.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $price      Unit price.
	 * @param int    $quantity   Quantity.
	 * @return array<string, mixed>
	 */
	private function priced_line( int $product_id, string $price, int $quantity = 1 ): array {
		return [
			'product_id' => $product_id,
			'quantity'   => $quantity,
			'data'       => new Test_Priced_Product( $price ),
		];
	}

	/**
	 * Build a cart-subtotal rule.
	 *
	 * @param string $operator Operator.
	 * @param string $value    Threshold.
	 * @return array<int, array<string, string>>
	 */
	private function subtotal_rule( string $operator, string $value ): array {
		return [
			[
				'type'     => 'cart_subtotal',
				'operator' => $operator,
				'value'    => $value,
			],
		];
	}

	/**
	 * A `>=` subtotal rule keeps the discount when the other lines meet the threshold.
	 */
	public function test_subtotal_gte_rule_keeps_discount_when_lines_meet_threshold(): void {
		$this->meta['_ub_rules'] = $this->subtotal_rule( 'gte', '30' );

		$this->assertSame(
			'16.000000',
			$this->run_apply( 1, [ 'a' => $this->priced_line( 10, '15.00', 2 ) ] )
		);
	}

	/**
	 * A `>=` subtotal rule strips the discount when the other lines fall short,
	 * and the bump's own line does not count toward the threshold.
	 */
	public function test_subtotal_gte_rule_strips_discount_when_lines_fall_short(): void {
		$this->meta['_ub_rules'] = $this->subtotal_rule( 'gte', '30' );

		$this->assertSame(
			'18.00',
			$this->run_apply( 1, [ 'a' => $this->priced_line( 10, '14.00', 2 ) ] )
		);
	}

	/**
	 * A `<=` subtotal rule keeps the discount under the cap and strips it over the cap.
	 */
	public function test_subtotal_lte_rule(): void {
		$this->meta['_ub_rules'] = $this->subtotal_rule( 'lte', '30' );

		$this->assertSame(
			'16.000000',
			$this->run_apply( 1, [ 'a' => $this->priced_line( 10, '10.00', 2 ) ] )
		);
		$this->assertSame(
			'18.00',
			$this->run_apply( 1, [ 'a' => $this->priced_line( 10, '20.00', 2 ) ] )
		);
	}

	/**
	 * Under `any`, removing the only product that qualified the offer drops the discount.
	 */
	public function test_any_mode_drops_discount_when_qualifying_product_is_removed(): void {
		$this->meta['_ub_rules_match'] = 'any';
		$this->meta['_ub_rules']       = [
			[
				'type'     => 'cart_product',
				'operator' => 'contains',
				'value'    => [ 10 ],
			],
		];

		$this->assertSame(
			'16.000000',
			$this->run_apply( 1, [ 'a' => $this->priced_line( 10, '5.00' ) ] )
		);
		$this->assertSame(
			'18.00',
			$this->run_apply( 1, [ 'b' => $this->priced_line( 31, '5.00' ) ] )
		);
	}

	/**
	 * Under `any`, the discount stays while another rule is still true.
	 */
	public function test_any_mode_keeps_discount_while_another_rule_is_true(): void {
		$this->meta['_ub_rules_match'] = 'any';
		$this->meta['_ub_rules']       = array_merge(
			[
				[
					'type'     => 'cart_product',
					'operator' => 'contains',
					'value'    => [ 10 ],
				],
			],
			$this->subtotal_rule( 'gte', '20' )
		);

		$this->assertSame(
			'16.000000',
			$this->run_apply( 1, [ 'b' => $this->priced_line( 31, '25.00' ) ] )
		);
	}

	/**
	 * The bump's own line cannot satisfy its own trigger.
	 */
	public function test_own_line_does_not_satisfy_the_trigger(): void {
		$this->meta['_ub_trigger_product_ids'] = [ 55 ];

		$this->assertSame( '18.00', $this->run_apply() );
	}
}
