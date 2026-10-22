<?php
/**
 * Cart item discount applier.
 *
 * @package UpsellBay\Domain\Discounts
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Domain\Discounts;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * Applies session-scoped offer prices to WooCommerce cart items.
 *
 * An accepted offer discounts exactly one unit. WooCommerce prices a line as
 * unit price x quantity, so when the shopper raises the line's quantity (cart
 * page, Store API update-item, or any other path) the unit price set here is
 * the blend that keeps one unit at the offer price and the rest at the
 * product's regular price.
 *
 * @since 1.0.0
 */
final class DiscountApplier {
	/**
	 * Regular price resolver.
	 *
	 * @var callable(array<string, mixed>): ?string
	 */
	private $regular_price;

	/**
	 * Price decimals provider.
	 *
	 * @var callable(): int
	 */
	private $decimals;

	/**
	 * Constructor.
	 *
	 * @since 1.0.2
	 *
	 * @param callable|null $regular_price Resolves a cart item's regular unit price, or null when unknown.
	 * @param callable|null $decimals      Returns the store's price decimals.
	 */
	public function __construct( ?callable $regular_price = null, ?callable $decimals = null ) {
		$this->regular_price = $regular_price ?? [ $this, 'wc_regular_price' ];
		$this->decimals      = $decimals ?? static fn (): int => function_exists( 'wc_get_price_decimals' )
			? (int) wc_get_price_decimals()
			: 2;
	}

	/**
	 * Apply an offer price to a cart item.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $cart_item Cart item.
	 */
	public function apply_to_cart_item( array $cart_item ): void {
		if ( ! isset( $cart_item['_ub_offer_price'], $cart_item['data'] ) || '' === (string) $cart_item['_ub_offer_price'] ) {
			return;
		}

		$product = $cart_item['data'];
		if ( ! is_object( $product ) || ! method_exists( $product, 'set_price' ) ) {
			return;
		}

		if ( class_exists( '\WC_Subscriptions_Product' ) && \WC_Subscriptions_Product::is_subscription( $product ) ) {
			return;
		}

		$offer_price = (string) $cart_item['_ub_offer_price'];
		$quantity    = max( 1, (int) ( $cart_item['quantity'] ?? 1 ) );

		if ( 1 === $quantity ) {
			$product->set_price( $offer_price );
			return;
		}

		// Fail closed: without a trustworthy regular price the extra units
		// cannot be priced, so the line keeps the product's own price.
		$regular_price = ( $this->regular_price )( $cart_item );
		if ( null === $regular_price ) {
			return;
		}

		$product->set_price( $this->unit_price( $offer_price, $regular_price, $quantity ) );
	}

	/**
	 * Return the unit price that discounts exactly one of `$quantity` units.
	 *
	 * Works in the store's minor units so the line total (unit x quantity, as
	 * WooCommerce computes it) lands exactly on offer + (quantity - 1) x regular
	 * once rounded to the store's decimals. When the line total does not divide
	 * evenly, the unit price carries extra decimals; WooCommerce keeps them
	 * until it rounds the line.
	 *
	 * @since 1.0.2
	 *
	 * @param string $offer_price   Offer price for one unit.
	 * @param string $regular_price Regular price for one unit.
	 * @param int    $quantity      Line quantity.
	 */
	public function unit_price( string $offer_price, string $regular_price, int $quantity ): string {
		if ( $quantity <= 1 ) {
			return $offer_price;
		}

		$decimals      = max( 0, ( $this->decimals )() );
		$scale         = 10 ** $decimals;
		$offer_minor   = (int) round( (float) $offer_price * $scale );
		$regular_minor = (int) round( (float) $regular_price * $scale );
		$line_minor    = $offer_minor + ( $quantity - 1 ) * $regular_minor;

		if ( 0 === $line_minor % $quantity ) {
			return number_format( intdiv( $line_minor, $quantity ) / $scale, $decimals, '.', '' );
		}

		// Ten extra decimals keep unit x quantity within half a minor unit of
		// the exact line total for any realistic quantity.
		return number_format( $line_minor / $quantity / $scale, $decimals + 10, '.', '' );
	}

	/**
	 * Default regular price resolver.
	 *
	 * Reads a fresh product object rather than the cart item's own `data`:
	 * WooCommerce runs totals more than once per request against the same cart
	 * item objects, so `data` may already carry the price set on an earlier
	 * pass.
	 *
	 * @param array<string, mixed> $cart_item Cart item.
	 */
	private function wc_regular_price( array $cart_item ): ?string {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		$product_id = (int) ( $cart_item['variation_id'] ?? 0 );
		if ( $product_id <= 0 ) {
			$product_id = (int) ( $cart_item['product_id'] ?? 0 );
		}
		if ( $product_id <= 0 ) {
			return null;
		}

		$product = wc_get_product( $product_id );
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_price' ) ) {
			return null;
		}

		$price = (string) $product->get_price();

		return is_numeric( $price ) && (float) $price >= 0 ? $price : null;
	}
}
