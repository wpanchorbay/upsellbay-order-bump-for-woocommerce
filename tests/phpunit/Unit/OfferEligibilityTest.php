<?php
/**
 * Unit tests for the shared offer eligibility predicate.
 *
 * The accept path (CartValidator) used to check status, placement, product and
 * rules but not the schedule or the trigger shortcuts, which only the render
 * path (OfferPrioritizer) checked. A shopper holding a session token could post
 * any active offer ID to bump-toggle and claim an expired, not-yet-started or
 * trigger-mismatched offer's discount. Both paths now share OfferEligibility.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Domain\Cart\CartValidator;
use WPAnchorBay\UpsellBay\Domain\Discounts\DiscountCalculator;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferEligibility;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferPrioritizer;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleEvaluator;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleParser;

/**
 * Test OfferEligibility and the paths that use it.
 */
class OfferEligibilityTest extends TestCase {

	/**
	 * Fixed clock: 2026-06-15 12:00:00 UTC.
	 */
	private const NOW = 1781524800;

	/**
	 * Build an offer.
	 *
	 * @param array<string, mixed> $meta Meta overrides.
	 * @return array<string, mixed>
	 */
	private function offer( array $meta = [] ): array {
		return [
			'id'   => 128,
			'meta' => array_merge(
				[
					'_ub_offer_type'       => 'checkout_bump',
					'_ub_status'           => 'active',
					'_ub_offer_product_id' => 55,
					'_ub_discount_type'    => 'percent',
					'_ub_discount_value'   => '50',
					'_ub_rules'            => [],
					'_ub_rules_match'      => 'all',
					'_ub_hide_if_in_cart'  => false,
				],
				$meta
			),
		];
	}

	/**
	 * Build the shared predicate.
	 *
	 * @param bool $placement_available Whether the merchant's switches allow the placement.
	 */
	private function eligibility( bool $placement_available = true ): OfferEligibility {
		return new OfferEligibility(
			static fn ( string $placement ): bool => $placement_available,
			static fn (): int => self::NOW
		);
	}

	/**
	 * Build a validator whose product always loads as a valid simple product.
	 *
	 * @param OfferEligibility $eligibility Predicate.
	 */
	private function validator( OfferEligibility $eligibility ): CartValidator {
		return new CartValidator(
			new RuleEvaluator( new RuleParser() ),
			new DiscountCalculator(),
			static fn ( int $product_id ): array => [
				'id'           => $product_id,
				'price'        => '30.00',
				'purchasable'  => true,
				'visible'      => true,
				'in_stock'     => true,
				'stock_status' => 'instock',
				'type'         => 'simple',
				'subscription' => false,
			],
			$eligibility
		);
	}

	/**
	 * Offers the accept path must refuse, with the reason it must give.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public function ineligible_offers(): array {
		return [
			'expired'          => [ [ '_ub_end_at' => '2026-06-01 00:00:00' ], 'expired' ],
			'not started'      => [ [ '_ub_start_at' => '2026-07-01 00:00:00' ], 'not_started' ],
			'trigger product'  => [ [ '_ub_trigger_product_ids' => [ 999 ] ], 'trigger_mismatch' ],
			'trigger category' => [ [ '_ub_trigger_category_ids' => [ 77 ] ], 'trigger_mismatch' ],
			'paused'           => [ [ '_ub_status' => 'paused' ], 'inactive_offer' ],
		];
	}

	/**
	 * The accept path refuses what the render path would never show.
	 *
	 * @dataProvider ineligible_offers
	 *
	 * @param array<string, mixed> $meta   Meta overrides.
	 * @param string               $reason Expected reason.
	 */
	public function test_accept_path_refuses_ineligible_offer( array $meta, string $reason ): void {
		$context = [
			'cart_product_ids'  => [ 10 ],
			'cart_category_ids' => [ 20 ],
		];

		$result = $this->validator( $this->eligibility() )->validate( $this->offer( $meta ), 'checkout_bump', $context );

		$this->assertFalse( $result['valid'] );
		$this->assertContains( $reason, $result['errors'] );
	}

	/**
	 * The render path reports the same reason, from the same predicate.
	 *
	 * @dataProvider ineligible_offers
	 *
	 * @param array<string, mixed> $meta   Meta overrides.
	 * @param string               $reason Expected reason.
	 */
	public function test_render_path_agrees( array $meta, string $reason ): void {
		$prioritizer = new OfferPrioritizer(
			new RuleEvaluator( new RuleParser() ),
			static fn (): bool => true,
			static fn (): int => self::NOW,
			$this->eligibility()
		);

		$evaluation = $prioritizer->evaluate(
			$this->offer( $meta ),
			'checkout_bump',
			[
				'cart_product_ids'  => [ 10 ],
				'cart_category_ids' => [ 20 ],
			]
		);

		$this->assertFalse( $evaluation['eligible'] );
		$this->assertContains( $reason, $evaluation['reasons'] );
	}

	/**
	 * An in-window offer whose trigger is in the cart is accepted.
	 */
	public function test_eligible_offer_is_accepted(): void {
		$offer = $this->offer(
			[
				'_ub_start_at'            => '2026-06-01 00:00:00',
				'_ub_end_at'              => '2026-07-01 00:00:00',
				'_ub_trigger_product_ids' => [ 10 ],
			]
		);

		$result = $this->validator( $this->eligibility() )->validate(
			$offer,
			'checkout_bump',
			[ 'cart_product_ids' => [ 10 ] ]
		);

		$this->assertTrue( $result['valid'], implode( ',', $result['errors'] ) );
	}

	/**
	 * The merchant's switches (and test mode, which they encode) gate the accept path.
	 */
	public function test_switched_off_placement_is_refused(): void {
		$result = $this->validator( $this->eligibility( false ) )->validate( $this->offer(), 'checkout_bump', [] );

		$this->assertContains( 'placement_unavailable', $result['errors'] );
	}

	/**
	 * A discount already in a cart is dropped once the offer stops loading.
	 */
	public function test_missing_offer_keeps_no_discount(): void {
		$this->assertSame( [ 'offer_missing' ], $this->eligibility()->accepted_offer_reasons( null ) );
	}

	/**
	 * A discount already in a cart is dropped once the offer is paused or expires.
	 */
	public function test_paused_or_expired_offer_keeps_no_discount(): void {
		$eligibility = $this->eligibility();

		$this->assertContains(
			'inactive_offer',
			$eligibility->accepted_offer_reasons( $this->offer( [ '_ub_status' => 'paused' ] ) )
		);
		$this->assertContains(
			'expired',
			$eligibility->accepted_offer_reasons( $this->offer( [ '_ub_end_at' => '2026-06-01 00:00:00' ] ) )
		);
		$this->assertSame( [], $eligibility->accepted_offer_reasons( $this->offer() ) );
	}

	/**
	 * An accepted checkout bump loses its price once its trigger leaves the cart.
	 */
	public function test_accepted_bump_rechecks_triggers_against_the_cart(): void {
		$eligibility = $this->eligibility();
		$offer       = $this->offer(
			[
				'_ub_trigger_product_ids'  => [ 10 ],
				'_ub_trigger_category_ids' => [ 7 ],
			]
		);

		$this->assertSame(
			[],
			$eligibility->accepted_offer_reasons( $offer, [ 'cart_product_ids' => [ 10, 31 ] ] )
		);
		$this->assertSame(
			[],
			$eligibility->accepted_offer_reasons( $offer, [ 'cart_category_ids' => [ 7 ] ] )
		);
		$this->assertSame(
			[ 'trigger_mismatch' ],
			$eligibility->accepted_offer_reasons(
				$offer,
				[
					'cart_product_ids'  => [ 31 ],
					'cart_category_ids' => [ 8 ],
				]
			)
		);
	}

	/**
	 * The re-check reads cart contents only: a viewed product in the context
	 * cannot stand in for a trigger that left the cart.
	 */
	public function test_accepted_bump_ignores_viewed_product_context(): void {
		$offer = $this->offer( [ '_ub_trigger_product_ids' => [ 10 ] ] );

		$this->assertSame(
			[ 'trigger_mismatch' ],
			$this->eligibility()->accepted_offer_reasons(
				$offer,
				[
					'cart_product_ids'  => [],
					'viewed_product_id' => 10,
				]
			)
		);
	}

	/**
	 * Offers from other placements (an add-on's product-page offer triggers on
	 * the viewed product) are not trigger-checked against the cart.
	 */
	public function test_other_placements_skip_the_cart_trigger_recheck(): void {
		$offer = $this->offer(
			[
				'_ub_offer_type'          => 'product_page',
				'_ub_trigger_product_ids' => [ 10 ],
			]
		);

		$this->assertSame(
			[],
			$this->eligibility()->accepted_offer_reasons( $offer, [ 'cart_product_ids' => [ 31 ] ] )
		);
	}
}
