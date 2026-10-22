<?php
/**
 * Cart line summary for offer eligibility.
 *
 * @package UpsellBay\Domain\Cart
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Domain\Cart;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use WPAnchorBay\UpsellBay\Core\Constants;

/**
 * Tells an offer's own accepted cart line apart from other lines of the same product.
 *
 * "Hide if in cart" exists so an offer is not pushed for a product the shopper
 * already chose. The line an offer added itself is not such a choice: hiding the
 * offer because of it took the card away the moment the shopper ticked it, so
 * they could neither see it applied nor untick it.
 *
 * Contexts carry the summary under the `cart_lines` key, a list of
 * `[ 'product_id' => int, 'offer_id' => int ]`, where `offer_id` is 0 for a line
 * no offer added.
 *
 * @since 1.0.2
 */
final class CartLines {
	/**
	 * Summarise WooCommerce cart items for an eligibility context.
	 *
	 * @since 1.0.2
	 *
	 * @param array<mixed> $cart_items Cart items as WC()->cart->get_cart() returns them.
	 * @return array<int, array{product_id: int, offer_id: int}>
	 */
	public static function from_cart_items( array $cart_items ): array {
		$lines = [];

		foreach ( $cart_items as $cart_item ) {
			if ( ! is_array( $cart_item ) ) {
				continue;
			}

			$product_id = (int) ( $cart_item['product_id'] ?? 0 );
			if ( $product_id <= 0 ) {
				continue;
			}

			$lines[] = [
				'product_id' => $product_id,
				'offer_id'   => max( 0, (int) ( $cart_item[ Constants::ATTRIBUTION_OFFER_ID ] ?? 0 ) ),
			];
		}

		return $lines;
	}

	/**
	 * Whether the cart holds the line this offer added.
	 *
	 * @since 1.0.2
	 *
	 * @param array<string, mixed> $context  Evaluation context.
	 * @param int                  $offer_id Offer ID.
	 */
	public static function has_offer_line( array $context, int $offer_id ): bool {
		if ( $offer_id <= 0 ) {
			return false;
		}

		foreach ( self::lines( $context ) as $line ) {
			if ( $offer_id === $line['offer_id'] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether hide-if-in-cart should hide the offer for another line of its product.
	 *
	 * True when the product is in the cart on a line this offer did not add,
	 * and the offer's own line is not in the cart. While the offer's own line
	 * is there the card stays visible (ticked) even if the shopper also added
	 * the product separately: hiding it then would leave the accepted line with
	 * no control to untick it.
	 *
	 * Without a `cart_lines` summary (a context built by an older caller or an
	 * add-on) every cart line counts, which is how hide-if-in-cart behaved before.
	 *
	 * @since 1.0.2
	 *
	 * @param array<string, mixed> $context    Evaluation context.
	 * @param int                  $product_id Offered product ID.
	 * @param int                  $offer_id   Offer ID.
	 */
	public static function has_other_line_for_product( array $context, int $product_id, int $offer_id ): bool {
		if ( $product_id <= 0 ) {
			return false;
		}

		if ( ! is_array( $context['cart_lines'] ?? null ) ) {
			$cart_ids = is_array( $context['cart_product_ids'] ?? null )
				? array_map( 'intval', $context['cart_product_ids'] )
				: [];

			return in_array( $product_id, $cart_ids, true );
		}

		if ( self::has_offer_line( $context, $offer_id ) ) {
			return false;
		}

		foreach ( self::lines( $context ) as $line ) {
			if ( $product_id === $line['product_id'] && ( $offer_id <= 0 || $offer_id !== $line['offer_id'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Read normalised lines from a context.
	 *
	 * @param array<string, mixed> $context Evaluation context.
	 * @return array<int, array{product_id: int, offer_id: int}>
	 */
	private static function lines( array $context ): array {
		$raw   = is_array( $context['cart_lines'] ?? null ) ? $context['cart_lines'] : [];
		$lines = [];

		foreach ( $raw as $line ) {
			if ( ! is_array( $line ) ) {
				continue;
			}

			$lines[] = [
				'product_id' => (int) ( $line['product_id'] ?? 0 ),
				'offer_id'   => (int) ( $line['offer_id'] ?? 0 ),
			];
		}

		return $lines;
	}
}
