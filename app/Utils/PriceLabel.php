<?php
/**
 * Plain-text price label helper.
 *
 * @package UpsellBay\Utils
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Utils;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds a price string that is safe to drop into a plain-text label.
 *
 * @since 1.0.2
 */
final class PriceLabel {
	/**
	 * Format a product's current price as plain text, for example "$36.00".
	 *
	 * Built from numeric prices, not from get_price_html(): for a product on
	 * sale that markup carries the screen-reader spans ("Original price was: ...",
	 * "Current price is: ..."), which survive tag stripping as visible text.
	 *
	 * Prices follow the store's "display prices in the shop" tax setting. A
	 * variable product shows its lowest price, or "min - max" when the variations
	 * differ; a grouped product shows its lowest child price.
	 *
	 * @since 1.0.2
	 *
	 * @param object $product WooCommerce product (anything with get_price()).
	 * @return string Plain price, or an empty string when the product has no price.
	 */
	public static function for_product( $product ): string {
		if ( ! is_object( $product ) || ! function_exists( 'wc_price' ) ) {
			return '';
		}

		if ( method_exists( $product, 'get_variation_price' ) ) {
			return self::range( self::variation_price( $product, 'min' ), self::variation_price( $product, 'max' ) );
		}

		if ( method_exists( $product, 'is_type' ) && $product->is_type( 'grouped' ) ) {
			$lowest = self::lowest_child_price( $product );

			return self::range( $lowest, $lowest );
		}

		$price = self::display_price( $product );

		return self::range( $price, $price );
	}

	/**
	 * Variation price for the "min" or "max" end, tax-display aware.
	 *
	 * @since 1.0.2
	 *
	 * @param object $product Variable product.
	 * @param string $which   Either "min" or "max".
	 * @return float|null Price, or null when there is none.
	 */
	private static function variation_price( $product, string $which ): ?float {
		$price = $product->get_variation_price( $which, true );

		return ( '' === $price || null === $price || ! is_numeric( $price ) ) ? null : (float) $price;
	}

	/**
	 * Lowest priced child of a grouped product.
	 *
	 * @since 1.0.2
	 *
	 * @param object $product Grouped product.
	 * @return float|null Lowest child price, or null when no child has one.
	 */
	private static function lowest_child_price( $product ): ?float {
		if ( ! method_exists( $product, 'get_children' ) || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		$lowest = null;
		foreach ( (array) $product->get_children() as $child_id ) {
			$child = wc_get_product( $child_id );
			if ( ! is_object( $child ) ) {
				continue;
			}

			$price = self::display_price( $child );
			if ( null !== $price && ( null === $lowest || $price < $lowest ) ) {
				$lowest = $price;
			}
		}

		return $lowest;
	}

	/**
	 * Current price of a simple product as shown in the shop (tax-display aware).
	 *
	 * @since 1.0.2
	 *
	 * @param object $product Product with get_price().
	 * @return float|null Price, or null when the product has no numeric price.
	 */
	private static function display_price( $product ): ?float {
		if ( ! method_exists( $product, 'get_price' ) ) {
			return null;
		}

		$price = $product->get_price();
		if ( '' === $price || null === $price || ! is_numeric( $price ) ) {
			return null;
		}

		if ( function_exists( 'wc_get_price_to_display' ) ) {
			return (float) wc_get_price_to_display( $product );
		}

		return (float) $price;
	}

	/**
	 * Format one price or a "min - max" range as plain text.
	 *
	 * @since 1.0.2
	 *
	 * @param float|null $min Lowest price.
	 * @param float|null $max Highest price.
	 * @return string Plain text, empty when there is no price.
	 */
	private static function range( ?float $min, ?float $max ): string {
		if ( null === $min && null === $max ) {
			return '';
		}

		$min = $min ?? $max;
		$max = $max ?? $min;

		$text = self::plain( (float) $min );
		if ( abs( (float) $max - (float) $min ) >= 0.00001 ) {
			$text .= ' – ' . self::plain( (float) $max );
		}

		return $text;
	}

	/**
	 * Strip a formatted price down to plain text.
	 *
	 * @since 1.0.2
	 *
	 * @param float $price Numeric price.
	 * @return string
	 */
	private static function plain( float $price ): string {
		return trim( html_entity_decode( wp_strip_all_tags( wc_price( $price ) ), ENT_QUOTES, 'UTF-8' ) );
	}
}
