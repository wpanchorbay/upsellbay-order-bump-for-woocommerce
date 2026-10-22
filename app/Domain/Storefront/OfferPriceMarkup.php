<?php
/**
 * Offer price markup.
 *
 * @package UpsellBay\Domain\Storefront
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Domain\Storefront;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use WPAnchorBay\UpsellBay\Domain\Discounts\DiscountCalculator;

/**
 * Builds the price block of an offer card for both checkouts.
 *
 * Shows the offer price, the regular price struck through when the shopper
 * pays less than it, and the saving. The struck and offer amounts are hidden
 * from assistive technology and repeated as labelled screen-reader text, the
 * same pattern WooCommerce uses for sale prices, so a screen reader reads
 * "Original price: $20.00. Offer price: $15.00. You save $5.00" instead of
 * two unlabelled amounts.
 *
 * Every amount comes from the product and the offer's server-side discount
 * rules; nothing is read from the request.
 *
 * @since 1.0.2
 */
final class OfferPriceMarkup {
	/**
	 * Discount calculator.
	 *
	 * @var DiscountCalculator
	 */
	private DiscountCalculator $discounts;

	/**
	 * Constructor.
	 *
	 * @since 1.0.2
	 *
	 * @param DiscountCalculator $discounts Discount calculator.
	 */
	public function __construct( DiscountCalculator $discounts ) {
		$this->discounts = $discounts;
	}

	/**
	 * Return the price block wrapped in its container, or '' when there is no price.
	 *
	 * @since 1.0.2
	 *
	 * @param object|null          $product Product object.
	 * @param array<string, mixed> $meta    Offer meta.
	 * @param string               $id      Optional element ID, so the offer control can reference it.
	 * @return string Escaped HTML.
	 */
	public function render( ?object $product, array $meta, string $id = '' ): string {
		$inner = $this->inner_html( $product, $meta );
		if ( '' === $inner ) {
			return '';
		}

		$id_attr = '' !== $id ? ' id="' . $this->esc_attr( $id ) . '"' : '';

		return '<div class="upsellbay-offer__price"' . $id_attr . '>' . $inner . '</div>';
	}

	/**
	 * Return the price block content without its container.
	 *
	 * @since 1.0.2
	 *
	 * @param object|null          $product Product object.
	 * @param array<string, mixed> $meta    Offer meta.
	 * @return string Escaped HTML, or '' when the product has no price.
	 */
	public function inner_html( ?object $product, array $meta ): string {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_price' ) ) {
			return '';
		}

		$discount = $this->discounts->calculate( (string) $product->get_price(), $meta );
		if ( null === $discount ) {
			return '';
		}

		// Show every amount the way the shop shows prices (including or
		// excluding tax), and derive the saving from the shown amounts so the
		// struck price minus the offer price always equals "You save".
		$offer_price = $this->display_price( $product, (float) $discount['offer_price'] );
		$was_price   = $this->display_price(
			$product,
			max( (float) $discount['original_price'], $this->regular_price( $product ) )
		);
		$saving      = round( $was_price - $offer_price, $this->decimals() );
		$offer_html  = $this->format_price( $offer_price );

		/* translators: %s: offer price, for example "$15.00". */
		$offer_label = sprintf( __( 'Offer price: %s.', 'upsellbay-order-bump-for-woocommerce' ), $offer_html );

		$current = $this->element( $saving > 0 ? 'ins' : 'span', 'upsellbay-offer__price-current', $offer_html, true )
			. $this->element( 'span', 'screen-reader-text', $offer_label );

		if ( $saving <= 0 ) {
			return $current;
		}

		$was_html = $this->format_price( $was_price );
		/* translators: %s: price before the offer, for example "$20.00". */
		$was_label   = sprintf( __( 'Original price: %s.', 'upsellbay-order-bump-for-woocommerce' ), $was_html );
		$saving_text = sprintf(
			/* translators: %s: amount saved with the offer, for example "$5.00". */
			__( 'You save %s', 'upsellbay-order-bump-for-woocommerce' ),
			$this->format_price( $saving )
		);

		return $this->element( 'del', 'upsellbay-offer__price-original', $was_html, true )
			. $this->element( 'span', 'screen-reader-text', $was_label ) . ' '
			. $current
			. $this->element( 'span', 'upsellbay-offer__price-saving', $saving_text );
	}

	/**
	 * Wrap price content in an element.
	 *
	 * @param string $tag         Tag name, one of a fixed set used above.
	 * @param string $css_class   Class attribute.
	 * @param string $content     Price HTML or label, filtered through the post allowlist here.
	 * @param bool   $aria_hidden Whether to hide the element from assistive technology.
	 */
	private function element( string $tag, string $css_class, string $content, bool $aria_hidden = false ): string {
		$hidden = $aria_hidden ? ' aria-hidden="true"' : '';

		return '<' . $tag . ' class="' . $this->esc_attr( $css_class ) . '"' . $hidden . '>'
			. $this->kses_post( $content ) . '</' . $tag . '>';
	}

	/**
	 * Regular price of the product, or 0 when it has none.
	 *
	 * @param object $product Product object.
	 */
	private function regular_price( object $product ): float {
		if ( ! method_exists( $product, 'get_regular_price' ) ) {
			return 0.0;
		}

		$regular = $product->get_regular_price();

		return is_numeric( $regular ) ? (float) $regular : 0.0;
	}

	/**
	 * Convert a stored (catalogue) price to the amount the shop displays.
	 *
	 * Uses wc_get_price_to_display(), which applies the store's tax display
	 * setting. The card sits in checkout, so it uses the cart/checkout setting:
	 * the line it adds is shown in the order review under that same setting.
	 * The result is rounded to the store's decimals so the saving is computed
	 * from the amounts the shopper sees.
	 *
	 * @param object $product Product object.
	 * @param float  $price   Catalogue price.
	 */
	private function display_price( object $product, float $price ): float {
		if ( function_exists( 'wc_get_price_to_display' ) ) {
			$price = (float) wc_get_price_to_display(
				$product,
				[
					'price'           => $price,
					'qty'             => 1,
					'display_context' => 'cart',
				]
			);
		}

		return round( $price, $this->decimals() );
	}

	/**
	 * Number of decimals the store shows prices with.
	 */
	private function decimals(): int {
		return function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;
	}

	/**
	 * Format a price through WooCommerce.
	 *
	 * @param float $price Price.
	 */
	private function format_price( float $price ): string {
		return function_exists( 'wc_price' ) ? (string) wc_price( $price ) : '$' . number_format( $price, 2, '.', '' );
	}

	/**
	 * Escape an attribute.
	 *
	 * @param string $value Value.
	 */
	private function esc_attr( string $value ): string {
		return function_exists( 'esc_attr' ) ? esc_attr( $value ) : htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Allow price markup through the post allowlist.
	 *
	 * @param string $value Value.
	 */
	private function kses_post( string $value ): string {
		return function_exists( 'wp_kses_post' )
			? wp_kses_post( $value )
			: htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' );
	}
}
