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
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param RuleEvaluator $rules             Rule evaluator.
	 * @param callable|null $product_available Product availability callback.
	 * @param callable|null $clock             Clock callback.
	 */
	public function __construct( RuleEvaluator $rules, ?callable $product_available = null, ?callable $clock = null ) {
		$this->rules             = $rules;
		$this->product_available = $product_available ?? [ $this, 'is_product_available' ];
		$this->clock             = $clock ?? static fn (): int => time();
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
		$meta    = is_array( $offer['meta'] ?? null ) ? $offer['meta'] : [];
		$reasons = [];

		if ( ( $meta['_ub_offer_type'] ?? '' ) !== $placement ) {
			$reasons[] = 'placement_mismatch';
		}

		if ( 'active' !== ( $meta['_ub_status'] ?? '' ) ) {
			$reasons[] = 'inactive_offer';
		}

		$offer_id   = (int) ( $offer['id'] ?? 0 );
		$dismissed  = is_array( $context['dismissed_offer_ids'] ?? null )
			? array_map( 'intval', $context['dismissed_offer_ids'] )
			: [];
		$product_id = (int) ( $meta['_ub_offer_product_id'] ?? 0 );
		$cart_ids   = is_array( $context['cart_product_ids'] ?? null )
			? array_map( 'intval', $context['cart_product_ids'] )
			: [];
		$in_cart    = in_array( $product_id, $cart_ids, true );

		if ( in_array( $offer_id, $dismissed, true ) ) {
			$reasons[] = 'dismissed_in_session';
		}

		$hide_if_in_cart = (bool) ( $meta['_ub_hide_if_in_cart'] ?? true );
		if ( $in_cart && $hide_if_in_cart ) {
			$reasons[] = 'product_already_in_cart';
		}

		$start_at     = $this->datetime_to_timestamp( $meta['_ub_start_at'] ?? null );
		$end_at       = $this->datetime_to_timestamp( $meta['_ub_end_at'] ?? null );
		$current      = ( $this->clock )();
		$rules        = is_array( $meta['_ub_rules'] ?? null ) ? $meta['_ub_rules'] : [];
		$rules_match  = (string) ( $meta['_ub_rules_match'] ?? 'all' );
		$rule_context = $this->context_for_offer( $context, $product_id );

		if ( null !== $start_at && $start_at > $current ) {
			$reasons[] = 'not_started';
		}

		if ( null !== $end_at && $end_at < $current ) {
			$reasons[] = 'expired';
		}

		if ( $product_id <= 0 ) {
			$reasons[] = 'missing_product';
		} elseif ( ! ( $this->product_available )( $product_id, $placement ) ) {
			$reasons[] = 'product_unavailable';
		}

		if ( ! $this->matches_triggers( $meta, $rule_context ) ) {
			$reasons[] = 'trigger_mismatch';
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
	 * Check legacy trigger product/category shortcuts against the storefront context.
	 *
	 * @param array<string, mixed> $meta    Offer meta.
	 * @param array<string, mixed> $context Storefront context.
	 */
	private function matches_triggers( array $meta, array $context ): bool {
		$product_ids  = $this->int_list( $meta['_ub_trigger_product_ids'] ?? [] );
		$category_ids = $this->int_list( $meta['_ub_trigger_category_ids'] ?? [] );

		if ( [] === $product_ids && [] === $category_ids ) {
			return true;
		}

		$context_products   = array_merge(
			$this->int_list( $context['cart_product_ids'] ?? [] ),
			$this->int_list( [ $context['viewed_product_id'] ?? 0 ] )
		);
		$context_categories = array_merge(
			$this->int_list( $context['cart_category_ids'] ?? [] ),
			$this->int_list( $context['viewed_category_ids'] ?? [] )
		);

		return ( [] !== $product_ids && [] !== array_intersect( $product_ids, $context_products ) )
			|| ( [] !== $category_ids && [] !== array_intersect( $category_ids, $context_categories ) );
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
	 * Normalize integer lists.
	 *
	 * @param mixed $value Raw value.
	 * @return array<int, int>
	 */
	private function int_list( $value ): array {
		$values = is_array( $value ) ? $value : [ $value ];

		return array_values(
			array_filter(
				array_map( 'intval', $values ),
				static fn ( int $item ): bool => $item > 0
			)
		);
	}

	/**
	 * Convert a date string to a timestamp.
	 *
	 * @param mixed $value Date value.
	 */
	private function datetime_to_timestamp( $value ): ?int {
		$value = trim( (string) ( $value ?? '' ) );
		if ( '' === $value ) {
			return null;
		}

		// Schedule values are stored as the wall-clock time the merchant typed,
		// with no timezone marker. WordPress pins PHP's default timezone to UTC,
		// so a bare strtotime() reads "09:00" as 09:00 UTC and shifts every
		// boundary by the store's offset. Anchor to the site timezone instead.
		try {
			return ( new \DateTimeImmutable( $value, self::site_timezone() ) )->getTimestamp();
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/**
	 * Return the store's configured timezone.
	 *
	 * Falls back to UTC when WordPress is not loaded, so the domain layer stays
	 * testable outside a WordPress runtime.
	 *
	 * @since 1.0.1
	 */
	public static function site_timezone(): \DateTimeZone {
		if ( function_exists( 'wp_timezone' ) ) {
			return wp_timezone();
		}

		return new \DateTimeZone( 'UTC' );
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
