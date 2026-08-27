<?php
/**
 * Unit tests for the per-request placement render guard.
 *
 * Both this plugin and the Pro add-on attach a checkout bump renderer to
 * WooCommerce's own `woocommerce_review_order_before_submit` action. With both
 * active the shopper saw the same offer twice, as two identical sibling boxes,
 * because neither side knew the other had rendered. The host owns the offer
 * post type and the placement seam, so the host is where the guard belongs.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Core\Constants;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferPrioritizer;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferSchema;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleEvaluator;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleParser;
use WPAnchorBay\UpsellBay\Domain\Storefront\OfferRendererInterface;
use WPAnchorBay\UpsellBay\Domain\Storefront\PlacementRenderer;

/**
 * Test that a placement renders at most once per request.
 */
class PlacementRenderOnceTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		PlacementRenderer::reset_rendered();
		$GLOBALS['upsellbay_test_hooks'] = [];
	}

	protected function tearDown(): void {
		PlacementRenderer::reset_rendered();
		$GLOBALS['upsellbay_test_hooks'] = [];
		parent::tearDown();
	}

	/**
	 * A renderer that emits a recognisable marker.
	 */
	private function renderer(): OfferRendererInterface {
		return new class() implements OfferRendererInterface {
			/**
			 * Render an offer card.
			 *
			 * @param array<string, mixed> $offer   Offer.
			 * @param array<string, mixed> $context Context.
			 */
			public function render_offer( array $offer, array $context = [] ): string {
				return '<div class="upsellbay-offer" data-id="' . (int) ( $offer['id'] ?? 0 ) . '"></div>';
			}
		};
	}

	/**
	 * Build a renderer coordinator with one eligible checkout bump.
	 */
	private function coordinator(): PlacementRenderer {
		return new PlacementRenderer(
			new OfferPrioritizer(
				new RuleEvaluator( new RuleParser() ),
				static fn (): bool => true,
				static fn (): int => 1780000000
			),
			[ OfferSchema::TYPE_CHECKOUT_BUMP => $this->renderer() ],
			null,
			static fn (): string => '2026-06-01'
		);
	}

	/**
	 * One eligible offer.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function offers(): array {
		return [
			[
				'id'   => 11,
				'meta' => [
					'_ub_offer_type'       => OfferSchema::TYPE_CHECKOUT_BUMP,
					'_ub_status'           => 'active',
					'_ub_offer_product_id' => 42,
					'_ub_rules'            => [],
					'_ub_rules_match'      => 'all',
					'_ub_hide_if_in_cart'  => false,
				],
			],
		];
	}

	/**
	 * The first render produces markup; a second call in the same request does
	 * not, so a second renderer on the same WooCommerce hook cannot duplicate it.
	 */
	public function test_second_render_of_a_placement_is_empty(): void {
		$renderer = $this->coordinator();
		$offers   = $this->offers();

		$first = $renderer->render( OfferSchema::TYPE_CHECKOUT_BUMP, $offers );
		$this->assertStringContainsString( 'upsellbay-offer', $first );

		$second = $renderer->render( OfferSchema::TYPE_CHECKOUT_BUMP, $offers );
		$this->assertSame( '', $second, 'A placement must render at most once per request.' );
	}

	/**
	 * The guard is per request, not permanent — the next request renders again.
	 */
	public function test_reset_allows_the_next_request_to_render(): void {
		$renderer = $this->coordinator();
		$offers   = $this->offers();

		$renderer->render( OfferSchema::TYPE_CHECKOUT_BUMP, $offers );
		PlacementRenderer::reset_rendered();

		$this->assertStringContainsString(
			'upsellbay-offer',
			$renderer->render( OfferSchema::TYPE_CHECKOUT_BUMP, $offers )
		);
	}

	/**
	 * A separate instance of the coordinator still sees the placement as taken.
	 * An add-on builds its own object graph, so an instance-level flag would not
	 * have closed the duplicate.
	 */
	public function test_guard_is_shared_across_instances(): void {
		$this->coordinator()->render( OfferSchema::TYPE_CHECKOUT_BUMP, $this->offers() );

		$this->assertSame(
			'',
			$this->coordinator()->render( OfferSchema::TYPE_CHECKOUT_BUMP, $this->offers() ),
			'The render guard must hold across separately constructed coordinators.'
		);
	}

	/**
	 * An add-on that rendered first can claim the placement through the public
	 * filter, and the host then stands down instead of adding a second box.
	 */
	public function test_an_extension_can_claim_the_placement_first(): void {
		add_filter(
			Constants::hook_name( 'placement_already_rendered' ),
			static fn ( $rendered, $placement = '' ) => OfferSchema::TYPE_CHECKOUT_BUMP === $placement ? true : $rendered,
			10,
			2
		);

		$this->assertSame(
			'',
			$this->coordinator()->render( OfferSchema::TYPE_CHECKOUT_BUMP, $this->offers() )
		);
	}

	/**
	 * Claiming one placement must not silence another.
	 */
	public function test_the_guard_is_scoped_to_a_single_placement(): void {
		PlacementRenderer::mark_rendered( 'cart_crosssell' );

		$this->assertStringContainsString(
			'upsellbay-offer',
			$this->coordinator()->render( OfferSchema::TYPE_CHECKOUT_BUMP, $this->offers() )
		);
	}
}
