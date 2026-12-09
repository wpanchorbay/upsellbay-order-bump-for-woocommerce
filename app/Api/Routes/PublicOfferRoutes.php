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
use WPAnchorBay\UpsellBay\Core\Settings;
use WPAnchorBay\UpsellBay\Data\CartSession;
use WPAnchorBay\UpsellBay\Domain\Cart\CartMutator;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferSchema;
use WPAnchorBay\UpsellBay\Utils\RateLimiter;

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
	 * @param callable    $offer_loader Offer loader.
	 * @param CartMutator $cart         Cart mutator.
	 * @param CartSession $session      Cart session.
	 * @param callable    $rate_limit   Rate limiter.
	 * @param Settings    $settings     Plugin settings.
	 */
	public function __construct(
		callable $offer_loader,
		CartMutator $cart,
		CartSession $session,
		callable $rate_limit,
		Settings $settings
	) {
		$this->offer_loader = $offer_loader;
		$this->cart         = $cart;
		$this->session      = $session;
		$this->rate_limit   = $rate_limit;
		$this->settings     = $settings;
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
					'offer_id'  => [
						'required'          => true,
						'type'              => 'integer',
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
						'validate_callback' => static fn( $value ) => absint( $value ) > 0,
					],
					'placement' => [
						'required'          => false,
						'type'              => 'string',
						'default'           => 'checkout_bump',
						'sanitize_callback' => 'sanitize_key',
						'validate_callback' => static fn( $value ) => in_array(
							sanitize_key( $value ),
							( new OfferSchema() )->offer_types(),
							true
						),
					],
					'accepted'  => [
						'required'          => true,
						'type'              => 'boolean',
						'sanitize_callback' => 'rest_sanitize_boolean',
					],
					'token'     => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					],
				],
			]
		);
		register_rest_route(
			Constants::REST_NAMESPACE,
			'/offer-view',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'offer_view' ],
				'permission_callback' => '__return_true',
				'args'                => [
					'offer_id'  => [
						'required'          => true,
						'type'              => 'integer',
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
						'validate_callback' => static fn( $value ) => absint( $value ) > 0,
					],
					'placement' => [
						'required'          => false,
						'type'              => 'string',
						'default'           => 'checkout_bump',
						'sanitize_callback' => 'sanitize_key',
						'validate_callback' => static fn( $value ) => in_array(
							sanitize_key( $value ),
							( new OfferSchema() )->offer_types(),
							true
						),
					],
					'token'     => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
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
					'offer_id'  => [
						'required'          => true,
						'type'              => 'integer',
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
						'validate_callback' => static fn( $value ) => absint( $value ) > 0,
					],
					'placement' => [
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					],
					'token'     => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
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
		$params    = $this->params( $request );
		$placement = (string) ( $params['placement'] ?? 'checkout_bump' );
		$guard     = $this->guard( 'bump_toggle', $params, $placement );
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

		$context = $this->build_request_context( $placement );

		$result = true === ( $params['accepted'] ?? false )
			? $this->cart->accept( $offer, $placement, $context )
			: $this->cart->remove( (int) $params['offer_id'] );

		// Count an accept once per shopper session, so toggling a bump off and on is one accept.
		if (
			true === ( $params['accepted'] ?? false )
			&& true === ( $result['success'] ?? false )
			&& $this->session->claim_accept_count( (int) $params['offer_id'] )
		) {
			Hooks::action(
				'offer_accepted',
				(int) $params['offer_id'],
				(string) ( $params['placement'] ?? 'checkout_bump' ),
				$result
			);
		}

		if ( true !== ( $result['success'] ?? false ) && isset( $result['errors'] ) ) {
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
			'product_in_stock'     => __(
				'This product is currently out of stock.',
				'upsellbay-order-bump-for-woocommerce'
			),
			'product_purchasable'  => __(
				'This product is not currently available for purchase.',
				'upsellbay-order-bump-for-woocommerce'
			),
			'missing_product'      => __( 'This product could not be found.', 'upsellbay-order-bump-for-woocommerce' ),
			'rules_failed'         => __(
				'You are no longer eligible for this offer.',
				'upsellbay-order-bump-for-woocommerce'
			),
			'placement_mismatch'   => __(
				'This offer is not valid for this placement.',
				'upsellbay-order-bump-for-woocommerce'
			),
			'subscription_discount_blocked' => __(
				'Discounts cannot be applied to subscription products.',
				'upsellbay-order-bump-for-woocommerce'
			),
			'add_to_cart_failed'   => __(
				'This product could not be added to your cart. Please try again.',
				'upsellbay-order-bump-for-woocommerce'
			),
			'unsupported_product_type' => __(
				'This product is not supported as an offer.',
				'upsellbay-order-bump-for-woocommerce'
			),
			'inactive_offer', 'not_started', 'expired', 'trigger_mismatch', 'placement_unavailable' => __(
				'This offer is not currently available.',
				'upsellbay-order-bump-for-woocommerce'
			),
			default                => __(
				'Unable to add this offer. Please try again.',
				'upsellbay-order-bump-for-woocommerce'
			),
		};
	}

	/**
	 * Build a cart-like rule context from the current session.
	 *
	 * Every value here is derived server-side from the WooCommerce session, cart,
	 * and current user. Eligibility must never be decided from request-supplied
	 * context, or a shopper could satisfy targeting rules they do not meet by
	 * naming a product they never viewed.
	 *
	 * @param string $placement Placement key.
	 * @return array<string, mixed>
	 */
	private function build_request_context( string $placement ): array {
		$context = [
			'source_context'      => $placement,
			'viewed_product_id'   => 0,
			'cart_product_ids'    => [],
			'cart_category_ids'   => [],
			'cart_tag_ids'        => [],
			'viewed_category_ids' => [],
			'viewed_tag_ids'      => [],
			'cart_subtotal'       => '0',
		];

		if ( function_exists( 'WC' ) && WC()->cart ) {
			$context['cart_subtotal'] = (string) WC()->cart->get_subtotal();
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

		return $context;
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
	 * Record that an offer was displayed to the shopper.
	 *
	 * Classic checkout renders server-side, so PlacementRenderer counts the view
	 * as it writes the markup. Block Checkout renders from the Store API cart
	 * response, which is also fetched on the cart page and re-fetched on every
	 * cart mutation — counting there would record views for offers that were
	 * never on screen. The block reports its own views through this route
	 * instead, so both checkouts count what a shopper actually saw.
	 *
	 * @since 1.0.1
	 *
	 * @param mixed $request Request or array.
	 * @return array<string, mixed>|\WP_REST_Response
	 */
	public function offer_view( $request ) {
		$params    = $this->params( $request );
		$placement = (string) ( $params['placement'] ?? 'checkout_bump' );
		$guard     = $this->guard( 'offer_view', $params, $placement );
		if ( null !== $guard ) {
			return $guard;
		}

		$offer_id = (int) $params['offer_id'];

		// Resolve the offer before acting on the ID, for the same reason
		// dismiss() does: listeners on this action increment per-offer meta.
		if ( null === ( $this->offer_loader )( $offer_id ) ) {
			return $this->response(
				404,
				[
					'success' => false,
					'message' => __( 'Offer not found.', 'upsellbay-order-bump-for-woocommerce' ),
				]
			);
		}

		Hooks::action( 'offer_viewed', $offer_id, $placement );

		return $this->response(
			200,
			[
				'success' => true,
				'notices' => [],
			]
		);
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
		$params    = $this->params( $request );
		$placement = (string) ( $params['placement'] ?? '' );
		$guard     = $this->guard( 'dismiss', $params, $placement );
		if ( null !== $guard ) {
			return $guard;
		}

		$offer_id = (int) $params['offer_id'];

		// Resolve the offer before acting on the ID. Without this the endpoint
		// accepts any positive integer, and listeners on `offer_dismissed`
		// (which increment a per-offer counter) would write meta onto arbitrary
		// posts on behalf of an unauthenticated caller.
		if ( null === ( $this->offer_loader )( $offer_id ) ) {
			return $this->response(
				404,
				[
					'success' => false,
					'message' => __( 'Offer not found.', 'upsellbay-order-bump-for-woocommerce' ),
				]
			);
		}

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
	 * @param string               $endpoint  Endpoint key.
	 * @param array<string, mixed> $params    Params.
	 * @param string               $placement Placement key, or '' to skip the placement gate.
	 * @return array<string, mixed>|\WP_REST_Response|null
	 */
	private function guard( string $endpoint, array $params, string $placement ) {
		// WooCommerce only calls wc_load_cart() for frontend requests.
		// REST API requests skip it, leaving WC()->session null.
		// Our endpoints need the session to validate the shopper token, and to
		// derive a rate-limit bucket the caller cannot choose.
		if ( function_exists( 'wc_load_cart' ) && ( ! function_exists( 'WC' ) || null === WC()->session ) ) {
			wc_load_cart();
		}

		$token = (string) ( $params['token'] ?? '' );

		// A request with no token at all can never be authorized. Refusing it
		// here costs nothing and writes no rate-limit transient, so tokenless
		// floods cannot fill wp_options.
		if ( '' === $token ) {
			return $this->invalid_token( $endpoint, $params );
		}

		// Rate-limit before authorization so rejected requests (invalid tokens
		// included) cannot run unthrottled work — such as the extension token
		// validator hooked below.
		if ( ! ( $this->rate_limit )( $endpoint, $this->rate_limit_key() ) ) {
			Hooks::action( 'api_request_failed', $endpoint, 'rate_limited', $params );
			return $this->response(
				429,
				[
					'success' => false,
					'message' => __( 'Too many requests.', 'upsellbay-order-bump-for-woocommerce' ),
				]
			);
		}

		/**
		 * Authorize a public offer action that carries a non-session token.
		 *
		 * The per-session shopper token is checked first and short-circuits this
		 * filter, so a valid checkout-bump request never invokes add-on code. An
		 * add-on returns true only when its own proof of ownership validates for
		 * endpoints where the WooCommerce session is unavailable (for example a
		 * post-purchase, order-bound signed token). Contract: the default MUST
		 * stay false; callbacks are consulted only after the session token has
		 * failed, run after rate-limiting but before the offer's own eligibility
		 * checks, and must be cheap (O(1); no uncached remote or database calls).
		 *
		 * @since 1.0.0
		 *
		 * @param bool                 $valid    Whether the token authorizes the action. Default false.
		 * @param string               $endpoint Endpoint key.
		 * @param array<string, mixed> $params   Request params.
		 * @param string               $token    Submitted token.
		 */
		$authorized = $this->session->validate_token( $token )
			|| (bool) Hooks::filter( 'offer_action_token_valid', false, $endpoint, $params, $token );

		if ( ! $authorized ) {
			return $this->invalid_token( $endpoint, $params );
		}

		// The merchant's master switches must gate the write path as well as the
		// render path. Without this an offer post left `active` stays claimable
		// after offers are switched off, a placement is disabled, or test mode is
		// turned on to end a promotion.
		if ( '' !== $placement && ! $this->settings->placement_available( $placement ) ) {
			Hooks::action( 'api_request_failed', $endpoint, 'placement_unavailable', $params );
			return $this->response(
				403,
				[
					'success' => false,
					'message' => __( 'This offer is not currently available.', 'upsellbay-order-bump-for-woocommerce' ),
				]
			);
		}

		return null;
	}

	/**
	 * Build the rejection for a missing or invalid token.
	 *
	 * @param string               $endpoint Endpoint key.
	 * @param array<string, mixed> $params   Params.
	 * @return array<string, mixed>|\WP_REST_Response
	 */
	private function invalid_token( string $endpoint, array $params ) {
		Hooks::action( 'api_request_failed', $endpoint, 'invalid_token', $params );

		return $this->response(
			403,
			[
				'success' => false,
				'message' => __( 'Invalid session token.', 'upsellbay-order-bump-for-woocommerce' ),
			]
		);
	}

	/**
	 * Return a rate-limit bucket key the caller cannot rotate.
	 *
	 * @since 1.0.0
	 */
	private function rate_limit_key(): string {
		$address = isset( $_SERVER['REMOTE_ADDR'] )
			? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) )
			: '';

		return RateLimiter::client_key(
			function_exists( 'WC' ) && isset( WC()->session ) ? WC()->session : null,
			$address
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
