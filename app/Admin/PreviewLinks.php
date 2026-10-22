<?php
/**
 * Admin preview link builder.
 *
 * @package UpsellBay\Admin
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use WPAnchorBay\UpsellBay\Core\Hooks;

/**
 * Builds admin-only preview links for supported offer placements.
 *
 * @since 1.0.0
 */
final class PreviewLinks {
	/**
	 * Site URL.
	 *
	 * @var string
	 */
	private string $site_url;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param string|null $site_url Site URL.
	 */
	public function __construct( ?string $site_url = null ) {
		$this->site_url = rtrim( $site_url ?? ( function_exists( 'home_url' ) ? home_url() : '' ), '/' );
	}

	/**
	 * Build a preview link from an offer and available context URLs.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $offer   Offer.
	 * @param array<string, mixed> $context Context URLs.
	 * @return array{available: bool, url: string, message: string}
	 */
	public function for_offer( array $offer, array $context = [] ): array {
		$meta       = is_array( $offer['meta'] ?? null ) ? $offer['meta'] : [];
		$placement  = (string) ( $meta['_ub_offer_type'] ?? '' );
		$product_id = (int) ( $meta['_ub_offer_product_id'] ?? 0 );
		$offer_id   = (int) ( $offer['id'] ?? 0 );

		if ( 'checkout_bump' === $placement && isset( $context['checkout_url'] ) && '' !== (string) $context['checkout_url'] ) {
			$cart_product_ids = is_array( $context['cart_product_ids'] ?? null )
				? array_map( 'intval', $context['cart_product_ids'] )
				: [];
			if ( [] === $cart_product_ids ) {
				return [
					'available' => false,
					'url'       => '',
					'message'   => __(
						'Checkout preview requires at least one item in the cart before the bump area can render.',
						'upsellbay-order-bump-for-woocommerce'
					),
				];
			}

			if ( $product_id > 0 && in_array( $product_id, $cart_product_ids, true ) ) {
				return [
					'available' => false,
					'url'       => '',
					'message'   => __(
						'Checkout preview is unavailable because the offered product is already in the cart and the bump would be hidden.',
						'upsellbay-order-bump-for-woocommerce'
					),
				];
			}

			return $this->available( (string) $context['checkout_url'], $offer_id, $placement );
		}

		$fallback = [
			'available' => false,
			'url'       => '',
			'message'   => __(
				'Preview is unavailable until the placement has enough context, such as a product URL or saved test order.',
				'upsellbay-order-bump-for-woocommerce'
			),
		];

		/**
		 * Filter the admin preview link for offer types this plugin does not render natively.
		 *
		 * Extensions that register additional offer types supply their own preview
		 * result here. The default is an "unavailable" result.
		 *
		 * @since 1.0.0
		 *
		 * @param array{available: bool, url: string, message: string} $fallback  Default preview result.
		 * @param string                                                $placement Offer type.
		 * @param array<string, mixed>                                  $offer     Offer.
		 * @param array<string, mixed>                                  $context   Context URLs.
		 */
		return Hooks::filter( 'offer_preview_link', $fallback, $placement, $offer, $context );
	}

	/**
	 * Build an available response.
	 *
	 * @param string $path      URL or path.
	 * @param int    $offer_id  Offer ID.
	 * @param string $placement Placement.
	 * @return array{available: bool, url: string, message: string}
	 */
	private function available( string $path, int $offer_id, string $placement ): array {
		$url       = str_starts_with( $path, 'http' ) ? $path : $this->site_url . '/' . ltrim( $path, '/' );
		$separator = str_contains( $url, '?' ) ? '&' : '?';

		return [
			'available' => true,
			'url'       => $url . $separator . 'upsellbay_preview=1&offer_id=' . $offer_id . '&placement='
				. rawurlencode( $placement ),
			'message'   => __(
				'Open this as an admin while test mode is enabled.',
				'upsellbay-order-bump-for-woocommerce'
			),
		];
	}
}
