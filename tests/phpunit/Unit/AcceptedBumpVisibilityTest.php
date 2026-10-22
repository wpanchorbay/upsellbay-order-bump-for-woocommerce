<?php
/**
 * Unit tests for an accepted checkout bump staying on screen.
 *
 * A blind shopper test found that ticking the bump made the card disappear:
 * "Hide if in cart" (on by default) saw the line the offer had just added and
 * hid the offer, so the shopper could neither see it applied nor untick it.
 * The offer's own line no longer counts; any other line of the product does.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Core\Constants;
use WPAnchorBay\UpsellBay\Domain\Cart\CartLines;
use WPAnchorBay\UpsellBay\Domain\Discounts\DiscountCalculator;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferEligibility;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferPrioritizer;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferSchema;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleEvaluator;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleParser;
use WPAnchorBay\UpsellBay\Domain\Storefront\ClassicCheckoutBump;
use WPAnchorBay\UpsellBay\Domain\Storefront\OfferPriceMarkup;
use WPAnchorBay\UpsellBay\Domain\Storefront\PlacementRenderer;

/**
 * Test hide-if-in-cart against the offer's own accepted line.
 */
class AcceptedBumpVisibilityTest extends TestCase {

	private const OFFER_ID   = 11;
	private const PRODUCT_ID = 42;

	protected function setUp(): void {
		parent::setUp();
		PlacementRenderer::reset_rendered();
		$GLOBALS['upsellbay_test_hooks']    = [];
		$GLOBALS['upsellbay_test_products'] = [ self::PRODUCT_ID => $this->product( '20', '20' ) ];
	}

	protected function tearDown(): void {
		PlacementRenderer::reset_rendered();
		$GLOBALS['upsellbay_test_hooks']    = [];
		$GLOBALS['upsellbay_test_products'] = [];
		parent::tearDown();
	}

	/**
	 * A product stand-in with a name and prices.
	 *
	 * @param string $price   Current price.
	 * @param string $regular Regular price.
	 */
	private function product( string $price, string $regular ): object {
		return new class( $price, $regular ) {
			/**
			 * Current price.
			 *
			 * @var string
			 */
			private string $price;

			/**
			 * Regular price.
			 *
			 * @var string
			 */
			private string $regular;

			/**
			 * Constructor.
			 *
			 * @param string $price   Current price.
			 * @param string $regular Regular price.
			 */
			public function __construct( string $price, string $regular ) {
				$this->price   = $price;
				$this->regular = $regular;
			}

			/**
			 * Product name.
			 */
			public function get_name(): string {
				return 'Gift Wrap';
			}

			/**
			 * Current price.
			 */
			public function get_price(): string {
				return $this->price;
			}

			/**
			 * Regular price.
			 */
			public function get_regular_price(): string {
				return $this->regular;
			}
		};
	}

	/**
	 * A checkout bump with hide-if-in-cart left at its default (on).
	 *
	 * @param array<string, mixed> $meta Meta overrides.
	 * @return array<string, mixed>
	 */
	private function offer( array $meta = [] ): array {
		return [
			'id'   => self::OFFER_ID,
			'meta' => array_merge(
				[
					'_ub_offer_type'       => OfferSchema::TYPE_CHECKOUT_BUMP,
					'_ub_status'           => 'active',
					'_ub_offer_product_id' => self::PRODUCT_ID,
					'_ub_discount_type'    => 'percent',
					'_ub_discount_value'   => '25',
					'_ub_headline'         => 'Add gift wrap',
					'_ub_show_image'       => true,
					'_ub_rules'            => [],
					'_ub_rules_match'      => 'all',
					'_ub_hide_if_in_cart'  => true,
				],
				$meta
			),
		];
	}

	/**
	 * Prioritizer with every external check passing.
	 */
	private function prioritizer(): OfferPrioritizer {
		return new OfferPrioritizer(
			new RuleEvaluator( new RuleParser() ),
			static fn (): bool => true,
			static fn (): int => 1780000000,
			new OfferEligibility( static fn (): bool => true, static fn (): int => 1780000000 )
		);
	}

	/**
	 * Context for a cart made of the given lines, built the way the storefront builds it.
	 *
	 * @param array<int, array<string, mixed>> $cart_items Cart items.
	 * @return array<string, mixed>
	 */
	private function context( array $cart_items ): array {
		return [
			'cart_product_ids' => array_map( static fn ( array $item ): int => (int) $item['product_id'], $cart_items ),
			'cart_lines'       => CartLines::from_cart_items( $cart_items ),
		];
	}

	/**
	 * The line this offer added.
	 *
	 * @return array<string, mixed>
	 */
	private function own_line(): array {
		return [
			'product_id'                    => self::PRODUCT_ID,
			Constants::ATTRIBUTION_OFFER_ID => self::OFFER_ID,
		];
	}

	/**
	 * A line the shopper added themselves.
	 *
	 * @return array<string, mixed>
	 */
	private function shopper_line(): array {
		return [ 'product_id' => self::PRODUCT_ID ];
	}

	public function test_own_accepted_line_does_not_hide_the_offer(): void {
		$result = $this->prioritizer()->evaluate(
			$this->offer(),
			OfferSchema::TYPE_CHECKOUT_BUMP,
			$this->context( [ $this->own_line() ] )
		);

		$this->assertTrue( $result['eligible'], 'The line the offer added must not hide it: ' . implode( ', ', $result['reasons'] ) );
	}

	public function test_other_line_of_the_product_still_hides_the_offer(): void {
		$result = $this->prioritizer()->evaluate(
			$this->offer(),
			OfferSchema::TYPE_CHECKOUT_BUMP,
			$this->context( [ $this->shopper_line() ] )
		);

		$this->assertFalse( $result['eligible'] );
		$this->assertContains( 'product_already_in_cart', $result['reasons'] );
	}

	/**
	 * After accepting, the shopper adds the same product separately: the card
	 * stays visible and ticked so the accepted line can still be unticked.
	 */
	public function test_own_line_keeps_the_offer_visible_next_to_a_shopper_line(): void {
		$context = $this->context( [ $this->own_line(), $this->shopper_line() ] );
		$result  = $this->prioritizer()->evaluate( $this->offer(), OfferSchema::TYPE_CHECKOUT_BUMP, $context );

		$this->assertTrue( $result['eligible'], implode( ', ', $result['reasons'] ) );
		$this->assertNotContains( 'product_already_in_cart', $result['reasons'] );

		$html = ( new ClassicCheckoutBump( new DiscountCalculator() ) )->render_offer( $this->offer(), $context );
		$this->assertMatchesRegularExpression( '/<input[^>]*class="upsellbay-offer__checkbox"[^>]*\schecked[\s>]/', $html );
	}

	public function test_line_added_by_another_offer_hides_the_offer(): void {
		$result = $this->prioritizer()->evaluate(
			$this->offer(),
			OfferSchema::TYPE_CHECKOUT_BUMP,
			$this->context(
				[
					[
						'product_id'                    => self::PRODUCT_ID,
						Constants::ATTRIBUTION_OFFER_ID => 99,
					],
				]
			)
		);

		$this->assertContains( 'product_already_in_cart', $result['reasons'] );
	}

	/**
	 * A context without the line summary (an older caller or an add-on) keeps
	 * the previous behaviour: any cart line of the product hides the offer.
	 */
	public function test_context_without_line_summary_keeps_previous_behaviour(): void {
		$result = $this->prioritizer()->evaluate(
			$this->offer(),
			OfferSchema::TYPE_CHECKOUT_BUMP,
			[ 'cart_product_ids' => [ self::PRODUCT_ID ] ]
		);

		$this->assertContains( 'product_already_in_cart', $result['reasons'] );
	}

	/**
	 * After the shopper ticks the bump, the next checkout refresh still renders
	 * the card, ticked, so it can be unticked.
	 */
	public function test_offer_remains_rendered_and_ticked_after_accept(): void {
		$renderer = new PlacementRenderer(
			$this->prioritizer(),
			[ OfferSchema::TYPE_CHECKOUT_BUMP => new ClassicCheckoutBump( new DiscountCalculator() ) ],
			null,
			static fn (): string => '2026-06-01'
		);

		$html = $renderer->render(
			OfferSchema::TYPE_CHECKOUT_BUMP,
			[ $this->offer() ],
			$this->context( [ $this->own_line() ] )
		);

		$this->assertStringContainsString( 'data-upsellbay-offer-id="11"', $html );
		$this->assertMatchesRegularExpression( '/<input[^>]*class="upsellbay-offer__checkbox"[^>]*\schecked[\s>]/', $html );
	}

	public function test_offer_not_yet_accepted_renders_unticked(): void {
		$html = ( new ClassicCheckoutBump( new DiscountCalculator() ) )->render_offer( $this->offer(), $this->context( [] ) );

		$this->assertStringContainsString( 'upsellbay-offer__checkbox', $html );
		$this->assertDoesNotMatchRegularExpression( '/\schecked[\s>]/', $html );
	}

	public function test_card_shows_product_name_as_text_and_describes_the_checkbox_with_it(): void {
		$html = ( new ClassicCheckoutBump( new DiscountCalculator() ) )->render_offer( $this->offer(), [] );

		$this->assertStringContainsString(
			'<span class="upsellbay-offer__product-name" id="upsellbay-bump-name-11">Gift Wrap</span>',
			$html
		);
		$this->assertStringContainsString( 'aria-describedby="upsellbay-bump-name-11 upsellbay-bump-price-11"', $html );
	}

	public function test_price_shows_struck_price_offer_price_and_saving(): void {
		$html = ( new OfferPriceMarkup( new DiscountCalculator() ) )->inner_html(
			$this->product( '20', '20' ),
			$this->offer()['meta']
		);

		$this->assertStringContainsString( '<del class="upsellbay-offer__price-original" aria-hidden="true">', $html );
		$this->assertStringContainsString( 'Original price: ', $html );
		$this->assertStringContainsString( 'Offer price: ', $html );
		$this->assertStringContainsString( '15.00', $html );
		$this->assertMatchesRegularExpression( '/You save [^<]*5\.00/', $html );
	}

	public function test_price_without_saving_shows_only_the_offer_price(): void {
		$html = ( new OfferPriceMarkup( new DiscountCalculator() ) )->inner_html(
			$this->product( '20', '20' ),
			$this->offer( [ '_ub_discount_type' => 'none' ] )['meta']
		);

		$this->assertStringNotContainsString( '<del', $html );
		$this->assertStringNotContainsString( 'You save', $html );
		$this->assertStringContainsString( 'Offer price: ', $html );
	}

	/**
	 * A product on sale strikes its regular price, as WooCommerce does.
	 */
	public function test_sale_product_strikes_the_regular_price(): void {
		$html = ( new OfferPriceMarkup( new DiscountCalculator() ) )->inner_html(
			$this->product( '16', '20' ),
			$this->offer( [ '_ub_discount_type' => 'none' ] )['meta']
		);

		$this->assertStringContainsString( '20.00', $html );
		$this->assertMatchesRegularExpression( '/You save [^<]*4\.00/', $html );
	}
}
