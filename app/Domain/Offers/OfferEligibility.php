<?php
/**
 * Shared offer eligibility predicate.
 *
 * @package UpsellBay\Domain\Offers
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Domain\Offers;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use WPAnchorBay\UpsellBay\Core\Settings;

/**
 * Decides whether an offer may act right now, independent of the request path.
 *
 * The render path (OfferPrioritizer), the accept path (CartValidator) and the
 * price-apply step (Plugin::apply_offer_discounts) all consult this one class.
 * When each path kept its own copy of these checks they drifted: the accept
 * path skipped the schedule and trigger checks, so a shopper could claim an
 * expired or not-yet-started offer by posting its ID directly.
 *
 * @since 1.0.2
 */
final class OfferEligibility {
	/**
	 * Placement availability callback (master switch, placement switch, test mode).
	 *
	 * @var callable(string): bool
	 */
	private $placement_available;

	/**
	 * Clock callback.
	 *
	 * @var callable(): int
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @since 1.0.2
	 *
	 * @param callable|null $placement_available Placement availability callback. Defaults to Settings.
	 * @param callable|null $clock               Clock callback.
	 */
	public function __construct( ?callable $placement_available = null, ?callable $clock = null ) {
		if ( null === $placement_available ) {
			$settings            = new Settings();
			$placement_available = [ $settings, 'placement_available' ];
		}

		$this->placement_available = $placement_available;
		$this->clock               = $clock ?? static fn (): int => time();
	}

	/**
	 * Return the reasons an offer may not act for a placement and context.
	 *
	 * Covers status, placement, the merchant's switches (including test mode),
	 * the schedule window and the trigger product/category shortcuts. Rules,
	 * product checks and session state (dismissals) stay with the callers.
	 *
	 * @since 1.0.2
	 *
	 * @param array<string, mixed> $offer     Offer.
	 * @param string               $placement Placement key.
	 * @param array<string, mixed> $context   Server-derived evaluation context.
	 * @return array<int, string>
	 */
	public function reasons( array $offer, string $placement, array $context ): array {
		$reasons = $this->standing_reasons( $offer, $placement );
		$meta    = is_array( $offer['meta'] ?? null ) ? $offer['meta'] : [];

		if ( ! $this->matches_triggers( $meta, $context ) ) {
			$reasons[] = 'trigger_mismatch';
		}

		return $reasons;
	}

	/**
	 * Return the reasons an offer may not act, ignoring the shopper's context.
	 *
	 * Used on its own by the price-apply step, which re-checks an accepted offer
	 * on every cart calculation: pausing, unpublishing or scheduling out a
	 * mispriced offer must take its price out of carts that already hold it.
	 *
	 * @since 1.0.2
	 *
	 * @param array<string, mixed> $offer     Offer.
	 * @param string               $placement Placement key.
	 * @return array<int, string>
	 */
	public function standing_reasons( array $offer, string $placement ): array {
		$meta    = is_array( $offer['meta'] ?? null ) ? $offer['meta'] : [];
		$reasons = [];

		if ( ( $meta['_ub_offer_type'] ?? '' ) !== $placement ) {
			$reasons[] = 'placement_mismatch';
		}

		if ( 'active' !== ( $meta['_ub_status'] ?? '' ) ) {
			$reasons[] = 'inactive_offer';
		}

		// The repository returns only published posts, but an offer array can
		// also come from an add-on or a cached payload; honour its post status
		// when it carries one.
		$post_status = (string) ( $offer['status'] ?? '' );
		if ( '' !== $post_status && 'publish' !== $post_status ) {
			$reasons[] = 'inactive_offer';
		}

		if ( ! ( $this->placement_available )( $placement ) ) {
			$reasons[] = 'placement_unavailable';
		}

		$start_at = $this->datetime_to_timestamp( $meta['_ub_start_at'] ?? null );
		$end_at   = $this->datetime_to_timestamp( $meta['_ub_end_at'] ?? null );
		$current  = ( $this->clock )();

		if ( null !== $start_at && $start_at > $current ) {
			$reasons[] = 'not_started';
		}

		if ( null !== $end_at && $end_at < $current ) {
			$reasons[] = 'expired';
		}

		return array_values( array_unique( $reasons ) );
	}

	/**
	 * Return the reasons a discount already in the cart must no longer apply.
	 *
	 * A missing offer (deleted, trashed, unpublished) yields `offer_missing`;
	 * otherwise the offer is judged against its own placement.
	 *
	 * For a checkout bump, the trigger products/categories are re-checked
	 * against the cart as well, so a shopper cannot add the trigger product,
	 * accept the bump, remove the trigger and keep the discount. The re-check
	 * is limited to checkout bumps on purpose: a bump is triggered by cart
	 * contents only, so the cart is the whole of its trigger context. Offers
	 * from other placements (for example an add-on's product-page offer that
	 * triggers on the viewed product) were accepted against context a totals
	 * run does not have, and re-checking them here would strip a valid price.
	 *
	 * @since 1.0.2
	 *
	 * @param array<string, mixed>|null $offer        Loaded offer, or null when it no longer loads.
	 * @param array<string, mixed>|null $cart_context Cart-derived context (cart_product_ids,
	 *                                                cart_category_ids), without the offer's own line.
	 *                                                Null skips the trigger re-check.
	 * @return array<int, string>
	 */
	public function accepted_offer_reasons( ?array $offer, ?array $cart_context = null ): array {
		if ( null === $offer ) {
			return [ 'offer_missing' ];
		}

		$meta    = is_array( $offer['meta'] ?? null ) ? $offer['meta'] : [];
		$type    = (string) ( $meta['_ub_offer_type'] ?? '' );
		$reasons = $this->standing_reasons( $offer, $type );

		if ( null !== $cart_context && OfferSchema::TYPE_CHECKOUT_BUMP === $type ) {
			$cart_only = [
				'cart_product_ids'  => $cart_context['cart_product_ids'] ?? [],
				'cart_category_ids' => $cart_context['cart_category_ids'] ?? [],
			];

			if ( ! $this->matches_triggers( $meta, $cart_only ) ) {
				$reasons[] = 'trigger_mismatch';
			}
		}

		return $reasons;
	}

	/**
	 * Check trigger product/category shortcuts against the context.
	 *
	 * @param array<string, mixed> $meta    Offer meta.
	 * @param array<string, mixed> $context Evaluation context.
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
	 * Convert a stored schedule value to a timestamp.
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
	 * @since 1.0.2
	 */
	public static function site_timezone(): \DateTimeZone {
		if ( function_exists( 'wp_timezone' ) ) {
			return wp_timezone();
		}

		return new \DateTimeZone( 'UTC' );
	}
}
