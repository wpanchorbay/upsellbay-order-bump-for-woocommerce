<?php
/**
 * Storefront placement hook controller.
 *
 * @package UpsellBay\Domain\Storefront
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Domain\Storefront;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use WPAnchorBay\UpsellBay\Core\Constants;
use WPAnchorBay\UpsellBay\Core\Settings;
use WPAnchorBay\UpsellBay\Data\CartSession;
use WPAnchorBay\UpsellBay\Data\OfferRepository;
use WPAnchorBay\UpsellBay\Domain\Cart\CartLines;

/**
 * Connects WooCommerce storefront hooks to the placement renderer.
 *
 * This plugin registers the checkout bump hook by default. Additional
 * placements can be registered through the upsellbay_register_placements filter.
 *
 * @since 1.0.0
 */
final class StorefrontController {

	/**
	 * Offer repository.
	 *
	 * @var OfferRepository
	 */
	private OfferRepository $offers;

	/**
	 * Placement renderer.
	 *
	 * @var PlacementRenderer
	 */
	private PlacementRenderer $renderer;

	/**
	 * Cart session.
	 *
	 * @var CartSession
	 */
	private CartSession $session;

	/**
	 * Plugin settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param OfferRepository   $offers   Offer repository.
	 * @param PlacementRenderer $renderer Placement renderer.
	 * @param CartSession       $session  Cart session.
	 * @param Settings          $settings Plugin settings.
	 */
	public function __construct(
		OfferRepository $offers,
		PlacementRenderer $renderer,
		CartSession $session,
		Settings $settings
	) {
		$this->offers   = $offers;
		$this->renderer = $renderer;
		$this->session  = $session;
		$this->settings = $settings;
	}

	/**
	 * Register storefront hooks.
	 *
	 * @since 1.0.0
	 */
	public function register_hooks(): void {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}

		// Start WC session early so the cookie is set before output begins.
		add_action( 'template_redirect', [ $this, 'maybe_start_session' ] );

		add_action( 'woocommerce_review_order_before_submit', [ $this, 'render_checkout_bump' ] );

		add_action( 'wp_footer', [ $this, 'output_token_fragment' ] );
		add_filter( 'woocommerce_add_to_cart_fragments', [ $this, 'add_token_fragment' ] );

		// Extension seam: add-ons can register additional placement hooks via the upsellbay_register_placements filter.
		// This plugin renders checkout_bump by default; extensions can hook into 'upsellbay_loaded' to register their own placements.
	}

	/**
	 * Start the WooCommerce session and generate the offer token before output.
	 *
	 * WC session cookies must be sent before headers are flushed.
	 * Offer render hooks fire mid-page (after headers are sent),
	 * so we initialise the session here on `template_redirect`.
	 *
	 * @since 1.0.0
	 */
	public function maybe_start_session(): void {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}

		if ( ! function_exists( 'is_checkout' ) ) {
			return;
		}

		if ( ! is_checkout() ) {
			return;
		}

		// Force-start the session so the cookie is sent with this response.
		//
		// This only helps guests. A logged-in shopper already satisfies
		// has_session(), and WooCommerce will not adopt a signed-in customer's
		// session cookie on an anonymous request anyway — verified against a
		// live store. Their offer actions are authorised by the REST nonce the
		// storefront config carries instead.
		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}

		// Pre-generate the token so it is persisted in the now-active session.
		$this->session->ensure_token();
	}

	/**
	 * Render the classic checkout bump placement.
	 *
	 * @since 1.0.0
	 */
	public function render_checkout_bump(): void {
		if ( function_exists( 'is_checkout' ) && ! is_checkout() ) {
			return;
		}

		$limit = $this->settings->placement_max_display( 'checkout_bump' );
		$this->echo_placement( 'checkout_bump', $this->context(), $limit );
	}

	/**
	 * Render and echo a placement.
	 *
	 * @param string               $placement Placement key.
	 * @param array<string, mixed> $context   Context.
	 * @param int                  $limit     Limit.
	 */
	private function echo_placement( string $placement, array $context, int $limit ): void {
		if ( ! $this->should_render_placement( $placement ) ) {
			return;
		}

		$html = $this->renderer->render( $placement, $this->offers->query( [ 'limit' => 50 ] ), $context, $limit );
		if ( '' === $html ) {
			return;
		}

		$this->enqueue_assets();
		$this->enqueue_styles();
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderers escape offer content.
	}

	/**
	 * Build a lightweight context from the current WooCommerce request.
	 *
	 * @return array<string, mixed>
	 */
	private function context(): array {
		$context = [
			'cart_product_ids'    => [],
			'cart_category_ids'   => [],
			'cart_tag_ids'        => [],
			'viewed_category_ids' => [],
			'viewed_tag_ids'      => [],
			'dismissed_offer_ids' => array_keys( $this->session->state()['dismissed'] ?? [] ),
			'cart_subtotal'       => '0',
			'source_context'      => '',
			'is_preview'          => $this->is_preview_request(),
		];

		if ( function_exists( 'get_the_ID' ) ) {
			$viewed_product_id              = (int) get_the_ID();
			$context['viewed_product_id']   = $viewed_product_id;
			$context['viewed_category_ids'] = $this->product_term_ids( $viewed_product_id, 'product_cat' );
			$context['viewed_tag_ids']      = $this->product_term_ids( $viewed_product_id, 'product_tag' );
		}

		if ( function_exists( 'WC' ) && WC()->cart ) {
			$context['cart_subtotal'] = (string) WC()->cart->get_subtotal();
			$context['cart_lines']    = CartLines::from_cart_items( WC()->cart->get_cart() );
			foreach ( WC()->cart->get_cart() as $cart_item ) {
				$product_id = (int) ( $cart_item['product_id'] ?? 0 );
				if ( $product_id > 0 ) {
					$context['cart_product_ids'][] = $product_id;
					$context['cart_category_ids']  = array_merge(
						$context['cart_category_ids'],
						$this->product_term_ids( $product_id, 'product_cat' )
					);
					$context['cart_tag_ids']       = array_merge(
						$context['cart_tag_ids'],
						$this->product_term_ids( $product_id, 'product_tag' )
					);
				}
			}
		}

		if ( function_exists( 'wp_get_current_user' ) ) {
			$user                  = wp_get_current_user();
			$context['user_roles'] = $user->roles;
		}

		if ( function_exists( 'get_current_user_id' ) ) {
			$customer_id = get_current_user_id();
			if ( $customer_id > 0 ) {
				$context['customer_order_count']    = function_exists( 'wc_get_customer_order_count' )
					? wc_get_customer_order_count( $customer_id )
					: 0;
				$context['customer_lifetime_spend'] = function_exists( 'wc_get_customer_total_spent' )
					? wc_get_customer_total_spent( $customer_id )
					: '0';
			}
		}

		// Merchant previews should remain inspectable even after a local dismiss action.
		if (
			true === $context['is_preview']
			// phpcs:ignore WordPress.WP.Capabilities.Unknown
			|| ( function_exists( 'current_user_can' ) && current_user_can( 'manage_woocommerce' ) )
		) {
			$context['dismissed_offer_ids'] = [];
		}

		return $context;
	}

	/**
	 * Determine whether a storefront placement can render for this request.
	 *
	 * Delegates to Settings so the render path and the public REST write path
	 * share one gate and cannot drift apart.
	 *
	 * @param string $placement Placement key.
	 */
	private function should_render_placement( string $placement ): bool {
		return $this->settings->placement_available( $placement );
	}

	/**
	 * Return whether this request is an authorized merchant preview.
	 *
	 * The query argument alone is not authorization: it only expresses intent.
	 * Without the capability check any visitor could surface test-mode offers.
	 *
	 * @since 1.0.0
	 */
	private function is_preview_request(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display toggle, authorized by capability below.
		if ( ! isset( $_GET['upsellbay_preview'] ) ) {
			return false;
		}

		return function_exists( 'current_user_can' ) && current_user_can( 'manage_woocommerce' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown
	}

	/**
	 * Return product term IDs when WordPress taxonomy helpers are available.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $taxonomy   Taxonomy.
	 * @return array<int, int>
	 */
	private function product_term_ids( int $product_id, string $taxonomy ): array {
		if ( $product_id <= 0 || ! function_exists( 'wp_get_post_terms' ) ) {
			return [];
		}

		$terms = wp_get_post_terms( $product_id, $taxonomy, [ 'fields' => 'ids' ] );
		if ( ! is_array( $terms ) ) {
			return [];
		}

		return array_values( array_filter( array_map( 'intval', $terms ) ) );
	}

	/**
	 * Enqueue placement-specific frontend assets.
	 */
	private function enqueue_assets(): void {
		if ( ! function_exists( 'wp_enqueue_script' ) || '' === Constants::plugin_file() ) {
			return;
		}

		$handle     = Constants::asset_handle( 'checkout-bump' );
		$asset_file = dirname( Constants::plugin_file() ) . '/assets/frontend/classic-checkout.asset.php';
		$asset      = file_exists( $asset_file ) ? require $asset_file : [
			'dependencies' => [],
			'version'      => Constants::VERSION,
		];

		wp_enqueue_script(
			$handle,
			plugins_url( 'assets/frontend/classic-checkout.js', Constants::plugin_file() ),
			$asset['dependencies'] ?? [],
			$asset['version'] ?? Constants::VERSION,
			true
		);
		Constants::set_script_translations( $handle );

		if ( function_exists( 'wp_localize_script' ) && function_exists( 'rest_url' ) ) {
			wp_localize_script(
				Constants::asset_handle( 'checkout-bump' ),
				'upsellbayOBStorefront',
				[
					'restUrl' => rest_url( Constants::REST_NAMESPACE ),
					'token'   => $this->session->ensure_token(),
					// Without a REST nonce, WordPress treats a cookie-carrying
					// request as anonymous (it calls wp_set_current_user( 0 )),
					// so a logged-in shopper's accept lands in a different
					// WooCommerce session than the one that issued the token.
					'nonce'   => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '',
				]
			);
		}
	}

	/**
	 * Enqueue scoped storefront styles and merchant style tokens.
	 */
	private function enqueue_styles(): void {
		if ( ! function_exists( 'wp_enqueue_style' ) ) {
			return;
		}

		$handle   = Constants::asset_handle( 'storefront' );
		$css_file = dirname( Constants::plugin_file() ) . '/assets/frontend/storefront.css';
		$version  = file_exists( $css_file ) ? (string) filemtime( $css_file ) : Constants::VERSION;

		wp_enqueue_style(
			$handle,
			plugins_url( 'assets/frontend/storefront.css', Constants::plugin_file() ),
			[],
			$version
		);

		if ( ! function_exists( 'wp_add_inline_style' ) ) {
			return;
		}

		$tokens       = $this->settings->all()['style_tokens'] ?? [];
		$accent_color = (string) ( $tokens['accent_color'] ?? Settings::DEFAULT_ACCENT_COLOR );
		$text_color   = \WPAnchorBay\UpsellBay\Utils\ColorHelper::get_contrasting_text_color( $accent_color );
		$button_style = (string) ( $tokens['button_style'] ?? 'theme' );

		$css  = '.upsellbay-offer{--upsellbay-accent:' . esc_attr( $accent_color ) . ';';
		$css .= '--upsellbay-accent-text:' . esc_attr( $text_color ) . ';}';

		if ( 'outline' === $button_style ) {
			$css .= '.upsellbay-offer .upsellbay-offer__button{background:transparent;color:var(--upsellbay-text);'
				. 'border:1px solid var(--upsellbay-accent);}';
			$css .= '.upsellbay-offer .upsellbay-offer__button:hover,.upsellbay-offer .upsellbay-offer__button:focus{'
				. 'background:var(--upsellbay-accent);color:var(--upsellbay-accent-text);}';
		}

		wp_add_inline_style( $handle, $css );
	}

	/**
	 * Output the initial token fragment container.
	 *
	 * @since 1.0.0
	 */
	public function output_token_fragment(): void {
		$token = $this->session->ensure_token();
		echo '<div id="upsellbay-token-fragment" data-token="' . esc_attr( $token ) . '" style="display:none;"></div>';
	}

	/**
	 * Refresh the token fragment via WooCommerce AJAX.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, string> $fragments Cart fragments.
	 * @return array<string, string>
	 */
	public function add_token_fragment( array $fragments ): array {
		$token                                     = $this->session->ensure_token();
		$fragments['div#upsellbay-token-fragment'] = '<div id="upsellbay-token-fragment" data-token="'
			. esc_attr( $token ) . '" style="display:none;"></div>';
		return $fragments;
	}
}
