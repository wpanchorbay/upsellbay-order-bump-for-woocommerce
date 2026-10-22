<?php
/**
 * Offer prioritizer.
 *
 * @package UpsellBay\Domain\Offers
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Domain\Offers;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use WPAnchorBay\UpsellBay\Core\Hooks;
use WPAnchorBay\UpsellBay\Domain\Cart\CartLines;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleEvaluator;

/**
 * Selects eligible offers for a storefront placement.
 *
 * @since 1.0.0
 */
final class OfferPrioritizer {
	/**
	 * Rule evaluator.
	 *
	 * @var RuleEvaluator
	 */
	private RuleEvaluator $rules;

	/**
	 * Product availability callback.
	 *
	 * @var callable(int, string): bool
	 */
	private $product_available;

	/**
	 * Clock callback.
	 *
	 * @var callable(): int
	 */
	private $clock;

	/**
	 * Shared eligibility predicate (status, placement, switches, schedule, triggers).
	 *
	 * @var OfferEligibility
	 */
	private OfferEligibility $eligibility;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @since 1.0.2 Added the `$eligibility` parameter.
	 *
	 * @param RuleEvaluator         $rules             Rule evaluator.
	 * @param callable|null         $product_available Product availability callback.
	 * @param callable|null         $clock             Clock callback.
	 * @param OfferEligibility|null $eligibility       Shared eligibility predicate.
	 */
	public function __construct(
		RuleEvaluator $rules,
		?callable $product_available = null,
		?callable $clock = null,
		?OfferEligibility $eligibility = null
	) {
		$this->rules             = $rules;
		$this->product_available = $product_available ?? [ $this, 'is_product_available' ];
		$this->clock             = $clock ?? static fn (): int => time();
		$this->eligibility       = $eligibility ?? new OfferEligibility( null, $this->clock );
	}

	/**
	 * Select eligible offers for a placement.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $offers    Offers.
	 * @param string                           $placement Placement key.
	 * @param array<string, mixed>             $context   Evaluation context.
	 * @param int                              $limit     Max offers.
	 * @return array<int, array<string, mixed>>
	 */
	public function select( array $offers, string $placement, array $context = [], int $limit = 1 ): array {
		$eligible = array_values(
			array_filter(
				$offers,
				fn ( array $offer ): bool => $this->evaluate( $offer, $placement, $context )['eligible']
			)
		);

		usort(
			$eligible,
			static function ( array $a, array $b ): int {
				$a_meta = is_array( $a['meta'] ?? null ) ? $a['meta'] : [];
				$b_meta = is_array( $b['meta'] ?? null ) ? $b['meta'] : [];

				$priority_compare = (int) ( $a_meta['_ub_priority'] ?? 0 ) <=> (int) ( $b_meta['_ub_priority'] ?? 0 );
				if ( 0 !== $priority_compare ) {
					return $priority_compare;
				}

				return (int) ( $a['id'] ?? 0 ) <=> (int) ( $b['id'] ?? 0 );
			}
		);

		$eligible = array_slice( $eligible, 0, max( 0, $limit ) );

		/**
		 * Filter eligible offers after rule, schedule, status, and product checks.
		 *
		 * @since 1.0.0
		 *
		 * @param array<int, array<string, mixed>> $eligible  Eligible offers.
		 * @param string                           $placement Placement key.
		 * @param array<string, mixed>             $context   Rule context.
		 */
		return Hooks::filter( 'eligible_offers', $eligible, $placement, $context );
	}

	/**
	 * Evaluate one offer and return normalized eligibility reasons.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $offer     Offer.
	 * @param string               $placement Placement key.
	 * @param array<string, mixed> $context   Evaluation context.
	 * @return array{eligible: bool, reasons: array<int, string>}
	 */
	public function evaluate( array $offer, string $placement, array $context = [] ): array {
		$meta       = is_array( $offer['meta'] ?? null ) ? $offer['meta'] : [];
		$offer_id   = (int) ( $offer['id'] ?? 0 );
		$product_id = (int) ( $meta['_ub_offer_product_id'] ?? 0 );

		// Status, placement, master switches, schedule and triggers come from
		// the predicate the accept path and the price-apply step also use.
		$rule_context = $this->context_for_offer( $context, $product_id );
		$reasons      = $this->eligibility->reasons( $offer, $placement, $rule_context );

		$dismissed = is_array( $context['dismissed_offer_ids'] ?? null )
			? array_map( 'intval', $context['dismissed_offer_ids'] )
			: [];

		// The line this offer added does not count, and while it is in the cart
		// no other line of the product hides the card either: an accepted bump
		// must stay on screen, ticked, so the shopper can see it applied and
		// untick it.
		$in_cart = CartLines::has_other_line_for_product( $context, $product_id, $offer_id );

		if ( in_array( $offer_id, $dismissed, true ) ) {
			$reasons[] = 'dismissed_in_session';
		}

		$hide_if_in_cart = (bool) ( $meta['_ub_hide_if_in_cart'] ?? true );
		if ( $in_cart && $hide_if_in_cart ) {
			$reasons[] = 'product_already_in_cart';
		}

		$rules       = is_array( $meta['_ub_rules'] ?? null ) ? $meta['_ub_rules'] : [];
		$rules_match = (string) ( $meta['_ub_rules_match'] ?? 'all' );

		if ( $product_id <= 0 ) {
			$reasons[] = 'missing_product';
		} elseif ( ! ( $this->product_available )( $product_id, $placement ) ) {
			$reasons[] = 'product_unavailable';
		}

		if ( ! $this->rules->matches( $rules, $rules_match, $rule_context ) ) {
			$reasons[] = 'rules_failed';
		}

		return [
			'eligible' => [] === $reasons,
			'reasons'  => array_values( array_unique( $reasons ) ),
		];
	}

	/**
	 * Add offer-specific values required by rule evaluation.
	 *
	 * @param array<string, mixed> $context    Shared storefront context.
	 * @param int                  $product_id Offered product ID.
	 * @return array<string, mixed>
	 */
	private function context_for_offer( array $context, int $product_id ): array {
		if ( isset( $context['stock_status'] ) || $product_id <= 0 || ! function_exists( 'wc_get_product' ) ) {
			return $context;
		}

		$product = wc_get_product( $product_id );
		if ( $product && method_exists( $product, 'get_stock_status' ) ) {
			$context['stock_status'] = (string) $product->get_stock_status();
		}

		return $context;
	}

	/**
	 * Return the store's configured timezone.
	 *
	 * Kept for callers that predate OfferEligibility, which now owns the logic.
	 *
	 * @since 1.0.1
	 */
	public static function site_timezone(): \DateTimeZone {
		return OfferEligibility::site_timezone();
	}

	/**
	 * Default product availability adapter.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $placement  Placement key.
	 */
	private function is_product_available( int $product_id, string $placement = '' ): bool {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return true;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return false;
		}

		if ( 'checkout_bump' === $placement ) {
			$type = $product->get_type();
			if ( ! in_array( $type, [ 'simple', 'variation' ], true ) ) {
				return false;
			}
		}

		return ( ! method_exists( $product, 'is_purchasable' ) || $product->is_purchasable() )
			&& ( ! method_exists( $product, 'is_in_stock' ) || $product->is_in_stock() );
	}
}
