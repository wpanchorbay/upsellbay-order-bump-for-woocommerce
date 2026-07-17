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
			$cart_product_ids = is_array( $context['cart_product_ids'] ?? null ) ? array_map( 'intval', $context['cart_product_ids'] ) : [];
			if ( [] === $cart_product_ids ) {
				return [
					'available' => false,
					'url'       => '',
					'message'   => __( 'Checkout preview requires at least one item in the cart before the bump area can render.', 'upsellbay-order-bump-for-woocommerce' ),
				];
			}

			if ( $product_id > 0 && in_array( $product_id, $cart_product_ids, true ) ) {
				return [
					'available' => false,
					'url'       => '',
					'message'   => __( 'Checkout preview is unavailable because the offered product is already in the cart and the bump would be hidden.', 'upsellbay-order-bump-for-woocommerce' ),
				];
			}

			return $this->available( (string) $context['checkout_url'], $offer_id, $placement );
		}

		if ( 'cart_crosssell' === $placement ) {
			return $this->available( (string) ( $context['cart_url'] ?? '/cart/' ), $offer_id, $placement );
		}

		if ( 'product_upsell' === $placement ) {
			$target_id   = 0;
			$trigger_ids = is_array( $meta['_ub_trigger_product_ids'] ?? null ) ? $meta['_ub_trigger_product_ids'] : [];

			if ( [] !== $trigger_ids ) {
				$target_id = (int) current( $trigger_ids );
			} else {
				$rules = is_string( $meta['_ub_rules'] ?? null ) ? json_decode( $meta['_ub_rules'], true ) : ( $meta['_ub_rules'] ?? [] );
				if ( is_array( $rules ) ) {
					foreach ( $rules as $rule ) {
						if ( is_array( $rule ) && 'viewed_product' === ( $rule['type'] ?? '' ) ) {
							$values = is_array( $rule['value'] ?? null ) ? $rule['value'] : [ $rule['value'] ?? 0 ];
							if ( [] !== $values ) {
								$target_id = (int) current( $values );
								break;
							}
						}
					}
				}
			}

			if ( $target_id > 0 ) {
				$template = (string) ( $context['product_url'] ?? '/?p=%d' );
				return $this->available( sprintf( $template, $target_id ), $offer_id, $placement );
			}

			return [
				'available' => false,
				'url'       => '',
				'message'   => __( 'To preview this offer automatically, you must target at least one specific product in your rules.', 'upsellbay-order-bump-for-woocommerce' ),
			];
		}

		if ( 'thankyou_offer' === $placement && isset( $context['order_received_url'] ) && '' !== (string) $context['order_received_url'] ) {
			return $this->available( (string) $context['order_received_url'], $offer_id, $placement );
		}

		return [
			'available' => false,
			'url'       => '',
			'message'   => __( 'Preview is unavailable until the placement has enough context, such as a product URL or saved test order.', 'upsellbay-order-bump-for-woocommerce' ),
		];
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
			'url'       => $url . $separator . 'upsellbay_preview=1&offer_id=' . $offer_id . '&placement=' . rawurlencode( $placement ),
			'message'   => __( 'Open this as an admin while test mode is enabled.', 'upsellbay-order-bump-for-woocommerce' ),
		];
	}
}
