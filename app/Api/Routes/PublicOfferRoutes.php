<?php
/**
 * Public offer interaction routes.
 *
 * @package UpsellBay\Api\Routes
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Api\Routes;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use WPAnchorBay\UpsellBay\Core\Constants;
use WPAnchorBay\UpsellBay\Core\Hooks;
use WPAnchorBay\UpsellBay\Data\CartSession;
use WPAnchorBay\UpsellBay\Domain\Cart\CartMutator;
use WPAnchorBay\UpsellBay\Utils\TokenHelper;

/**
 * Shopper-safe public REST route handlers.
 *
 * @since 1.0.0
 */
final class PublicOfferRoutes {
	/**
	 * Offer loader callback.
	 *
	 * @var callable(int): ?array<string, mixed>
	 */
	private $offer_loader;

	/**
	 * Cart mutator.
	 *
	 * @var CartMutator
	 */
	private CartMutator $cart;

	/**
	 * Cart session.
	 *
	 * @var CartSession
	 */
	private CartSession $session;

	/**
	 * Rate-limit callback.
	 *
	 * @var callable(string, string): bool
	 */
	private $rate_limit;

	/**
	 * Token helper.
	 *
	 * @var TokenHelper
	 */
	private TokenHelper $tokens;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param callable         $offer_loader Offer loader.
	 * @param CartMutator      $cart         Cart mutator.
	 * @param CartSession      $session      Cart session.
	 * @param callable         $rate_limit   Rate limiter.
	 * @param TokenHelper|null $tokens       Token helper.
	 */
	public function __construct( callable $offer_loader, CartMutator $cart, CartSession $session, callable $rate_limit, ?TokenHelper $tokens = null ) {
		$this->offer_loader = $offer_loader;
		$this->cart         = $cart;
		$this->session      = $session;
		$this->rate_limit   = $rate_limit;
		$this->tokens       = $tokens ?? new TokenHelper();
	}

	/**
	 * Register WordPress REST routes.
	 *
	 * @since 1.0.0
	 */
	public function register_routes(): void {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}

		register_rest_route(
			Constants::REST_NAMESPACE,
			'/bump-toggle',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'bump_toggle' ],
				'permission_callback' => '__return_true',
				'args'                => [
					'offer_id'          => [
						'required'          => true,
						'type'              => 'integer',
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
						'validate_callback' => static fn( $value ) => absint( $value ) > 0,
					],
					'placement'         => [
						'required'          => false,
						'type'              => 'string',
						'default'           => 'checkout_bump',
						'sanitize_callback' => 'sanitize_key',
						'validate_callback' => static fn( $value ) => in_array(
							sanitize_key( $value ),
							[ 'checkout_bump', 'cart_crosssell', 'product_upsell', 'thankyou_offer' ],
							true
						),
					],
					'accepted'          => [
						'required'          => true,
						'type'              => 'boolean',
						'sanitize_callback' => 'rest_sanitize_boolean',
					],
					'token'             => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					],
					'viewed_product_id' => [
						'required'          => false,
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					],
				],
			]
		);
		register_rest_route(
			Constants::REST_NAMESPACE,
			'/cart-offer-add',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'cart_offer_add' ],
				'permission_callback' => '__return_true',
				'args'                => [
					'offer_id'          => [
						'required'          => true,
						'type'              => 'integer',
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
						'validate_callback' => static fn( $value ) => absint( $value ) > 0,
					],
					'placement'         => [
						'required'          => false,
						'type'              => 'string',
						'default'           => 'cart_crosssell',
						'sanitize_callback' => 'sanitize_key',
						'validate_callback' => static fn( $value ) => in_array(
							sanitize_key( $value ),
							[ 'checkout_bump', 'cart_crosssell', 'product_upsell', 'thankyou_offer' ],
							true
						),
					],
					'source_order_id'   => [
						'required'          => false,
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					],
					'source_order_key'  => [
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					],
					'token'             => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					],
					'viewed_product_id' => [
						'required'          => false,
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					],
				],
			]
		);
		register_rest_route(
			Constants::REST_NAMESPACE,
			'/dismiss',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'dismiss' ],
				'permission_callback' => '__return_true',
				'args'                => [
					'offer_id'          => [
						'required'          => true,
						'type'              => 'integer',
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
						'validate_callback' => static fn( $value ) => absint( $value ) > 0,
					],
					'placement'         => [
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					],
					'source_order_id'   => [
						'required'          => false,
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					],
					'source_order_key'  => [
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					],
					'token'             => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					],
					'viewed_product_id' => [
						'required'          => false,
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					],
				],
			]
		);
	}

	/**
	 * Toggle a checkout bump.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $request Request or array.
	 * @return array<string, mixed>|\WP_REST_Response
	 */
	public function bump_toggle( $request ) {
		$params = $this->params( $request );
		$guard  = $this->guard( 'bump_toggle', $params );
		if ( null !== $guard ) {
			return $guard;
		}

		$offer = ( $this->offer_loader )( (int) $params['offer_id'] );
		if ( null === $offer ) {
			return $this->response(
				404,
				[
					'success' => false,
					'message' => __( 'Offer not found.', 'upsellbay-order-bump-for-woocommerce' ),
				]
			);
		}

		$placement = (string) ( $params['placement'] ?? 'checkout_bump' );
		$context   = $this->build_request_context( $params, $placement );

		$result = true === ( $params['accepted'] ?? false )
			? $this->cart->accept( $offer, $placement, $context )
			: $this->cart->remove( (int) $params['offer_id'] );

		if ( true === ( $params['accepted'] ?? false ) && true === ( $result['success'] ?? false ) ) {
			Hooks::action( 'offer_accepted', (int) $params['offer_id'], (string) ( $params['placement'] ?? 'checkout_bump' ), $result );
		}

		if ( true !== ( $result['success'] ?? false ) && isset( $result['errors'] ) ) {
			$result['message'] = $this->error_message( (array) $result['errors'] );
		}

		return $this->response( true === ( $result['success'] ?? false ) ? 200 : 400, $result + [ 'notices' => [] ] );
	}

	/**
	 * Add a product-page or cart offer.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $request Request or array.
	 * @return array<string, mixed>|\WP_REST_Response
	 */
	public function cart_offer_add( $request ) {
		$params = $this->params( $request );
		$guard  = $this->guard( 'cart_offer_add', $params );
		if ( null !== $guard ) {
			return $guard;
		}

		$offer = ( $this->offer_loader )( (int) $params['offer_id'] );
		if ( null === $offer ) {
			return $this->response(
				404,
				[
					'success' => false,
					'message' => __( 'Offer not found.', 'upsellbay-order-bump-for-woocommerce' ),
				]
			);
		}

		$placement = (string) ( $params['placement'] ?? 'cart_crosssell' );

		if ( 'thankyou_offer' === $placement ) {
			$context = $this->source_order_context( $params );
			if ( null === $context ) {
				return $this->response(
					400,
					[
						'success' => false,
						'message' => __( 'This order could not be verified for the follow-on offer.', 'upsellbay-order-bump-for-woocommerce' ),
						'notices' => [],
					]
				);
			}
		} else {
			$context = $this->build_request_context( $params, $placement );
		}

		$result = $this->cart->accept(
			$offer,
			$placement,
			$context
		);

		if ( true === ( $result['success'] ?? false ) ) {
			Hooks::action( 'offer_accepted', (int) $params['offer_id'], $placement, $result );
			$result['message'] = __( 'Offer added to your cart.', 'upsellbay-order-bump-for-woocommerce' );
		} elseif ( isset( $result['errors'] ) ) {
			$result['message'] = $this->error_message( (array) $result['errors'] );
		}

		return $this->response( true === ( $result['success'] ?? false ) ? 200 : 400, $result + [ 'notices' => [] ] );
	}

	/**
	 * Map internal validator errors to safe shopper-facing messages.
	 *
	 * @param array<int, string> $errors Validator error keys.
	 */
	private function error_message( array $errors ): string {
		$first = $errors[0] ?? 'unknown';

		return match ( $first ) {
			'product_in_stock'     => __( 'This product is currently out of stock.', 'upsellbay-order-bump-for-woocommerce' ),
			'product_purchasable'  => __( 'This product is not currently available for purchase.', 'upsellbay-order-bump-for-woocommerce' ),
			'missing_product'      => __( 'This product could not be found.', 'upsellbay-order-bump-for-woocommerce' ),
			'rules_failed'         => __( 'You are no longer eligible for this offer.', 'upsellbay-order-bump-for-woocommerce' ),
			'placement_mismatch'   => __( 'This offer is not valid for this placement.', 'upsellbay-order-bump-for-woocommerce' ),
			'subscription_discount_blocked' => __( 'Discounts cannot be applied to subscription products.', 'upsellbay-order-bump-for-woocommerce' ),
			default                => __( 'Unable to add this offer. Please try again.', 'upsellbay-order-bump-for-woocommerce' ),
		};
	}

	/**
	 * Build a cart-like rule context from a verified source order.
	 *
	 * @param array<string, mixed> $params Request params.
	 * @return array<string, mixed>|null Null when the order cannot be verified.
	 */
	private function source_order_context( array $params ): ?array {
		$order_id = (int) ( $params['source_order_id'] ?? 0 );
		if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
			return null;
		}

		$order = wc_get_order( $order_id );
		if ( ! is_object( $order ) || ! $this->can_use_source_order( $order, (string) ( $params['source_order_key'] ?? '' ) ) ) {
			return null;
		}

		$product_ids  = [];
		$category_ids = [];
		$tag_ids      = [];

		if ( method_exists( $order, 'get_items' ) ) {
			foreach ( $order->get_items() as $item ) {
				$product_id = $this->order_item_product_id( $item );
				if ( $product_id <= 0 ) {
					continue;
				}

				$product_ids[] = $product_id;
				$category_ids  = array_merge( $category_ids, $this->product_term_ids( $product_id, 'product_cat' ) );
				$tag_ids       = array_merge( $tag_ids, $this->product_term_ids( $product_id, 'product_tag' ) );
			}
		}

		return [
			'cart_product_ids'    => array_values( array_unique( $product_ids ) ),
			'cart_category_ids'   => array_values( array_unique( $category_ids ) ),
			'cart_tag_ids'        => array_values( array_unique( $tag_ids ) ),
			'cart_subtotal'       => method_exists( $order, 'get_subtotal' ) ? (string) $order->get_subtotal() : '0',
			'source_context'      => 'thankyou',
			'source_order_id'     => $order_id,
			'source_order_status' => method_exists( $order, 'get_status' ) ? (string) $order->get_status() : '',
		];
	}

	/**
	 * Build a cart-like rule context from the current session.
	 *
	 * @param array<string, mixed> $params Request params.
	 * @param string               $placement Placement key.
	 * @return array<string, mixed>
	 */
	private function build_request_context( array $params, string $placement ): array {
		$context = [
			'source_context'      => $placement,
			'source_order_id'     => (int) ( $params['source_order_id'] ?? 0 ),
			'viewed_product_id'   => (int) ( $params['viewed_product_id'] ?? 0 ),
			'cart_product_ids'    => [],
			'cart_category_ids'   => [],
			'cart_tag_ids'        => [],
			'viewed_category_ids' => [],
			'viewed_tag_ids'      => [],
			'cart_subtotal'       => '0',
		];

		if ( $context['viewed_product_id'] > 0 ) {
			$context['viewed_category_ids'] = $this->product_term_ids( $context['viewed_product_id'], 'product_cat' );
			$context['viewed_tag_ids']      = $this->product_term_ids( $context['viewed_product_id'], 'product_tag' );
		}

		if ( function_exists( 'WC' ) && WC()->cart ) {
			$context['cart_subtotal'] = (string) WC()->cart->get_subtotal();
			foreach ( WC()->cart->get_cart() as $cart_item ) {
				$product_id = (int) ( $cart_item['product_id'] ?? 0 );
				if ( $product_id > 0 ) {
					$context['cart_product_ids'][] = $product_id;
					$context['cart_category_ids']  = array_merge( $context['cart_category_ids'], $this->product_term_ids( $product_id, 'product_cat' ) );
					$context['cart_tag_ids']       = array_merge( $context['cart_tag_ids'], $this->product_term_ids( $product_id, 'product_tag' ) );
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
				$context['customer_order_count']    = function_exists( 'wc_get_customer_order_count' ) ? wc_get_customer_order_count( $customer_id ) : 0;
				$context['customer_lifetime_spend'] = function_exists( 'wc_get_customer_total_spent' ) ? wc_get_customer_total_spent( $customer_id ) : '0';
			}
		}

		return $context;
	}

	/**
	 * Confirm the shopper can use a source order for follow-on eligibility.
	 *
	 * @param object $order Source order.
	 * @param string $source_order_key Submitted source order key.
	 */
	private function can_use_source_order( object $order, string $source_order_key ): bool {
		$status = method_exists( $order, 'get_status' ) ? (string) $order->get_status() : '';
		if ( in_array( $status, [ 'failed', 'cancelled', 'refunded' ], true ) ) {
			return false;
		}

		if ( '' !== $source_order_key && method_exists( $order, 'get_order_key' ) && hash_equals( (string) $order->get_order_key(), $source_order_key ) ) {
			return true;
		}

		$order_user_id = method_exists( $order, 'get_user_id' ) ? (int) $order->get_user_id() : 0;
		$current_user  = function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0;

		return $order_user_id > 0 && $order_user_id === $current_user;
	}

	/**
	 * Return the product ID represented by an order item.
	 *
	 * @param mixed $item Order item.
	 */
	private function order_item_product_id( $item ): int {
		if ( is_object( $item ) && method_exists( $item, 'get_product_id' ) ) {
			return (int) $item->get_product_id();
		}

		if ( is_array( $item ) ) {
			return (int) ( $item['product_id'] ?? 0 );
		}

		return 0;
	}

	/**
	 * Return product term IDs when taxonomy helpers are available.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $taxonomy Taxonomy name.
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
	 * Dismiss an offer for the current session.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $request Request or array.
	 * @return array<string, mixed>|\WP_REST_Response
	 */
	public function dismiss( $request ) {
		$params = $this->params( $request );
		$guard  = $this->guard( 'dismiss', $params );
		if ( null !== $guard ) {
			return $guard;
		}

		$offer_id  = (int) $params['offer_id'];
		$placement = (string) ( $params['placement'] ?? '' );
		$this->session->dismiss_offer( $offer_id, $placement );
		Hooks::action( 'offer_dismissed', $offer_id, $placement );

		return $this->response(
			200,
			[
				'success' => true,
				'notices' => [],
			]
		);
	}

	/**
	 * Run shared public endpoint guards.
	 *
	 * @param string               $endpoint Endpoint key.
	 * @param array<string, mixed> $params   Params.
	 * @return array<string, mixed>|\WP_REST_Response|null
	 */
	private function guard( string $endpoint, array $params ) {
		$client_key = (string) ( $params['token'] ?? $params['_wpnonce'] ?? 'guest' );

		// WooCommerce only calls wc_load_cart() for frontend requests.
		// REST API requests skip it, leaving WC()->session null.
		// Our endpoints need the session to validate the shopper token.
		if ( function_exists( 'wc_load_cart' ) && ( ! function_exists( 'WC' ) || null === WC()->session ) ) {
			wc_load_cart();
		}

		$token = (string) ( $params['token'] ?? '' );
		if ( '' === $token || ( ! $this->session->validate_token( $token ) && ! $this->validate_thankyou_action_token( $endpoint, $params, $token ) ) ) {
			Hooks::action( 'api_request_failed', $endpoint, 'invalid_token', $params );
			return $this->response(
				403,
				[
					'success' => false,
					'message' => __( 'Invalid session token.', 'upsellbay-order-bump-for-woocommerce' ),
				]
			);
		}

		if ( ! ( $this->rate_limit )( $endpoint, $client_key ) ) {
			Hooks::action( 'api_request_failed', $endpoint, 'rate_limited', $params );
			return $this->response(
				429,
				[
					'success' => false,
					'message' => __( 'Too many requests.', 'upsellbay-order-bump-for-woocommerce' ),
				]
			);
		}

		return null;
	}

	/**
	 * Validate a stateless thank-you action token.
	 *
	 * WooCommerce can rotate the cart session after checkout. Thank-you offers
	 * therefore use an order-bound signed token and still verify the source
	 * order before accepting the offer.
	 *
	 * @param string               $endpoint Endpoint key.
	 * @param array<string, mixed> $params   Request params.
	 * @param string               $token    Submitted token.
	 */
	private function validate_thankyou_action_token( string $endpoint, array $params, string $token ): bool {
		if ( ! in_array( $endpoint, [ 'cart_offer_add', 'dismiss' ], true ) ) {
			return false;
		}

		if ( 'thankyou_offer' !== (string) ( $params['placement'] ?? '' ) ) {
			return false;
		}

		$order_id  = (int) ( $params['source_order_id'] ?? 0 );
		$order_key = (string) ( $params['source_order_key'] ?? '' );
		if ( $order_id <= 0 || '' === $order_key ) {
			return false;
		}

		return $this->tokens->verify_action(
			$token,
			'thankyou_offer',
			[
				'source_order_id'  => $order_id,
				'source_order_key' => $order_key,
			]
		);
	}

	/**
	 * Normalize request params.
	 *
	 * @param mixed $request Request.
	 * @return array<string, mixed>
	 */
	private function params( $request ): array {
		if ( is_array( $request ) ) {
			return $request;
		}

		if ( is_object( $request ) && method_exists( $request, 'get_params' ) ) {
			$params = $request->get_params();
			return is_array( $params ) ? $params : [];
		}

		return [];
	}

	/**
	 * Build a response array.
	 *
	 * @param int                  $status Status.
	 * @param array<string, mixed> $data   Data.
	 * @return array<string, mixed>|\WP_REST_Response
	 */
	private function response( int $status, array $data ) {
		if ( class_exists( '\WP_REST_Response' ) ) {
			return new \WP_REST_Response( $data, $status );
		}

		return [
			'status' => $status,
			'data'   => $data,
		];
	}
}
