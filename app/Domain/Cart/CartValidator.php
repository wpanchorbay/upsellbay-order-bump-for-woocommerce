<?php
/**
 * Cart mutation validator.
 *
 * @package UpsellBay\Domain\Cart
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Domain\Cart;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use WPAnchorBay\UpsellBay\Domain\Discounts\DiscountCalculator;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferEligibility;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleEvaluator;

/**
 * Validates offer products and rules before cart mutation.
 *
 * @since 1.0.0
 */
final class CartValidator {
	/**
	 * Rule evaluator.
	 *
	 * @var RuleEvaluator
	 */
	private RuleEvaluator $rules;

	/**
	 * Discount calculator.
	 *
	 * @var DiscountCalculator
	 */
	private DiscountCalculator $discounts;

	/**
	 * Product loader callback.
	 *
	 * @var callable(int): array<string, mixed>|null
	 */
	private $product_loader;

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
	 * @param RuleEvaluator         $rules          Rule evaluator.
	 * @param DiscountCalculator    $discounts      Discount calculator.
	 * @param callable|null         $product_loader Product loader.
	 * @param OfferEligibility|null $eligibility    Shared eligibility predicate.
	 */
	public function __construct(
		RuleEvaluator $rules,
		DiscountCalculator $discounts,
		?callable $product_loader = null,
		?OfferEligibility $eligibility = null
	) {
		$this->rules          = $rules;
		$this->discounts      = $discounts;
		$this->product_loader = $product_loader ?? [ $this, 'load_product' ];
		$this->eligibility    = $eligibility ?? new OfferEligibility();
	}

	/**
	 * Validate an offer for cart mutation.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $offer     Offer.
	 * @param string               $placement Placement.
	 * @param array<string, mixed> $context   Context.
	 * @return array<string, mixed>
	 */
	public function validate( array $offer, string $placement, array $context ): array {
		$meta       = is_array( $offer['meta'] ?? null ) ? $offer['meta'] : [];
		$product_id = (int) ( $meta['_ub_offer_product_id'] ?? 0 );
		$product    = $product_id > 0 ? ( $this->product_loader )( $product_id ) : null;

		// The same predicate the render path uses. Without it a shopper holding
		// a session token could post any active offer ID and claim an expired,
		// not-yet-started or trigger-mismatched offer's discount.
		$rule_context = $this->context_for_product( $context, $product );
		$errors       = $this->eligibility->reasons( $offer, $placement, $rule_context );

		if ( ! is_array( $product ) ) {
			$errors[] = 'missing_product';
		} else {
			foreach ( [ 'purchasable', 'visible', 'in_stock' ] as $flag ) {
				if ( true !== ( $product[ $flag ] ?? false ) ) {
					$errors[] = 'product_' . $flag;
				}
			}
			// Must mirror OfferValidator's save-time allowlist exactly. A type
			// accepted here but rejected at save is dead code; a type accepted at
			// save but rejected here yields a published offer no shopper can accept.
			if ( ! in_array( (string) ( $product['type'] ?? 'simple' ), [ 'simple', 'variation' ], true ) ) {
				$errors[] = 'unsupported_product_type';
			}
			// Only a discounted subscription is blocked, matching OfferValidator.
			// Blocking every subscription would make a saved, active, no-discount
			// subscription bump permanently unacceptable.
			if ( true === ( $product['subscription'] ?? false ) && 'none' !== (string) ( $meta['_ub_discount_type'] ?? 'none' ) ) {
				$errors[] = 'subscription_discount_blocked';
			}
		}

		$rules = is_array( $meta['_ub_rules'] ?? null ) ? $meta['_ub_rules'] : [];
		if ( ! $this->rules->matches( $rules, (string) ( $meta['_ub_rules_match'] ?? 'all' ), $rule_context ) ) {
			$errors[] = 'rules_failed';
		}

		$price    = is_array( $product ) ? ( $product['price'] ?? null ) : null;
		$discount = null === $price ? null : $this->discounts->calculate( $price, $meta );
		if ( null === $discount ) {
			$errors[] = 'discount_failed';
		}

		return [
			'valid'    => [] === $errors,
			'errors'   => $errors,
			'product'  => $product,
			'discount' => $discount,
		];
	}

	/**
	 * Add product-specific values required by rule evaluation.
	 *
	 * @param array<string, mixed>      $context Shared context.
	 * @param array<string, mixed>|null $product Loaded product context.
	 * @return array<string, mixed>
	 */
	private function context_for_product( array $context, ?array $product ): array {
		if ( ! isset( $context['stock_status'] ) && is_array( $product ) && isset( $product['stock_status'] ) ) {
			$context['stock_status'] = (string) $product['stock_status'];
		}

		return $context;
	}

	/**
	 * Default WooCommerce product loader.
	 *
	 * @param int $product_id Product ID.
	 * @return array<string, mixed>|null
	 */
	private function load_product( int $product_id ): ?array {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return null;
		}

		return [
			'id'           => $product_id,
			'price'        => method_exists( $product, 'get_price' ) ? $product->get_price() : '0',
			'purchasable'  => ! method_exists( $product, 'is_purchasable' ) || $product->is_purchasable(),
			'visible'      => ! method_exists( $product, 'is_visible' ) || $product->is_visible(),
			'in_stock'     => ! method_exists( $product, 'is_in_stock' ) || $product->is_in_stock(),
			'stock_status' => method_exists( $product, 'get_stock_status' ) ? $product->get_stock_status() : '',
			'type'         => method_exists( $product, 'get_type' ) ? $product->get_type() : 'simple',
			'subscription' => class_exists( '\WC_Subscriptions_Product' ) && \WC_Subscriptions_Product::is_subscription(
				$product
			),
		];
	}
}
