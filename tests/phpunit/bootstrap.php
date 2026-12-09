<?php
/**
 * PHPUnit bootstrap file.
 *
 * @package WPAnchorBay\UpsellBay\Tests
 */

declare( strict_types=1 );

// Load Composer autoloader
$autoloader = dirname( __DIR__, 2 ) . '/vendor/autoload.php';
if ( file_exists( $autoloader ) ) {
	require_once $autoloader;
}

// Define plugin constants if not already defined
if ( ! defined( 'UPSELLBAY_VERSION' ) ) {
	define( 'UPSELLBAY_VERSION', '1.0.4' );
}
if ( ! defined( 'UPSELLBAY_FILE' ) ) {
	define( 'UPSELLBAY_FILE', dirname( __DIR__, 2 ) . '/upsellbay-order-bump-for-woocommerce.php' );
}
if ( ! defined( 'UPSELLBAY_DIR' ) ) {
	define( 'UPSELLBAY_DIR', dirname( __DIR__, 2 ) . '/' );
}
if ( ! defined( 'UPSELLBAY_URL' ) ) {
	define( 'UPSELLBAY_URL', 'http://example.test/wp-content/plugins/upsellbay-order-bump-for-woocommerce/' );
}
if ( ! defined( 'UPSELLBAY_BASENAME' ) ) {
	define( 'UPSELLBAY_BASENAME', 'upsellbay-order-bump-for-woocommerce/upsellbay-order-bump-for-woocommerce.php' );
}

// Mock WordPress functions for unit tests
if ( ! function_exists( '__' ) ) {
	function __( string $text, string $domain = 'default' ): string {
		return $text;
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( string $text, string $domain = 'default' ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( string $text, string $domain = 'default' ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( string $url ): string {
		return filter_var( $url, FILTER_SANITIZE_URL ) ?: '';
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( string $str ): string {
		return strip_tags( trim( $str ) );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( string $key ): string {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ) ?? '';
	}
}

if ( ! function_exists( 'absint' ) ) {
	function absint( $maybeint ): int {
		return abs( (int) $maybeint );
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data, int $options = 0, int $depth = 512 ) {
		return json_encode( $data, $options, $depth );
	}
}

if ( ! function_exists( 'wp_kses_post' ) ) {
	function wp_kses_post( string $data ): string {
		return strip_tags( $data, '<a><br><em><strong><p><ul><ol><li>' );
	}
}

if ( ! function_exists( 'wp_kses' ) ) {
	function wp_kses( string $string, array $allowed_html ): string {
		return strip_tags( $string );
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( string $text ): string {
		return trim( strip_tags( $text ) );
	}
}

if ( ! function_exists( 'wp_get_attachment_image_url' ) ) {
	function wp_get_attachment_image_url( $attachment_id, $size = 'thumbnail' ) {
		return false;
	}
}

// Plain price markup as wc_price() prints it for a single amount.
if ( ! function_exists( 'wc_price' ) ) {
	function wc_price( float $price ): string {
		return '<span class="woocommerce-Price-amount amount"><bdi><span class="woocommerce-Price-currencySymbol">&#36;</span>'
			. number_format( $price, 2 ) . '</bdi></span>';
	}
}

/**
 * Display price as the shop shows it. Tests stand in for the "display prices in
 * the shop" tax setting by setting $GLOBALS['upsellbay_test_tax_multiplier']
 * (1.2 = tax added for display).
 */
if ( ! function_exists( 'wc_get_price_to_display' ) ) {
	function wc_get_price_to_display( $product, array $args = [] ) {
		$price = $args['price'] ?? $product->get_price();

		return (float) $price * (float) ( $GLOBALS['upsellbay_test_tax_multiplier'] ?? 1.0 );
	}
}

/**
 * Controllable wc_get_product() stub: tests populate
 * $GLOBALS['upsellbay_test_products'] keyed by ID.
 */
if ( ! function_exists( 'wc_get_product' ) ) {
	function wc_get_product( $product_id = 0 ) {
		return $GLOBALS['upsellbay_test_products'][ (int) $product_id ] ?? false;
	}
}

/**
 * Storefront conditionals and script enqueue stand-ins. Everything defaults to
 * "not on checkout, not admin" so tests that do not care see no change; tests
 * flip $GLOBALS['upsellbay_test_is_checkout'] and ['upsellbay_test_blocks'] (a
 * list of block names the current post contains) and read the enqueue log from
 * $GLOBALS['upsellbay_test_enqueued_scripts'].
 */
if ( ! function_exists( 'is_checkout' ) ) {
	function is_checkout(): bool {
		return true === ( $GLOBALS['upsellbay_test_is_checkout'] ?? false );
	}
}

if ( ! function_exists( 'has_block' ) ) {
	function has_block( string $block_name, $post = null ): bool {
		return in_array( $block_name, (array) ( $GLOBALS['upsellbay_test_blocks'] ?? [] ), true );
	}
}

if ( ! function_exists( 'is_admin' ) ) {
	function is_admin(): bool {
		return false;
	}
}

if ( ! function_exists( 'plugins_url' ) ) {
	function plugins_url( string $path = '', string $plugin = '' ): string {
		return 'http://example.test/wp-content/plugins/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'wp_enqueue_script' ) ) {
	function wp_enqueue_script( string $handle, string $src = '', array $deps = [], $ver = false, $in_footer = false ): void {
		$GLOBALS['upsellbay_test_enqueued_scripts'][] = $handle;
	}
}

// A minimal but real hook registry. The previous no-op stubs made every
// extension seam untestable: a filter that prunes an add-on's settings keys,
// or one that reports a placement as already rendered, only misbehaves once a
// callback is actually attached.
$GLOBALS['upsellbay_test_hooks'] = [];

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
		$GLOBALS['upsellbay_test_hooks'][ $hook ][ $priority ][] = [
			'callback'      => $callback,
			'accepted_args' => $accepted_args,
		];

		return true;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( string $hook, $value, ...$args ) {
		$registered = $GLOBALS['upsellbay_test_hooks'][ $hook ] ?? [];
		if ( [] === $registered ) {
			return $value;
		}

		ksort( $registered );
		foreach ( $registered as $callbacks ) {
			foreach ( $callbacks as $entry ) {
				$accepted = max( 1, (int) $entry['accepted_args'] );
				$value    = ( $entry['callback'] )( ...array_slice( array_merge( [ $value ], $args ), 0, $accepted ) );
			}
		}

		return $value;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
		return add_filter( $hook, $callback, $priority, $accepted_args );
	}
}

if ( ! function_exists( 'do_action' ) ) {
	function do_action( string $hook, ...$args ): void {
		$registered = $GLOBALS['upsellbay_test_hooks'][ $hook ] ?? [];
		if ( [] === $registered ) {
			return;
		}

		ksort( $registered );
		foreach ( $registered as $callbacks ) {
			foreach ( $callbacks as $entry ) {
				$accepted = max( 1, (int) $entry['accepted_args'] );
				( $entry['callback'] )( ...array_slice( $args, 0, $accepted ) );
			}
		}
	}
}

if ( ! function_exists( 'wp_timezone' ) ) {
	function wp_timezone(): DateTimeZone {
		return new DateTimeZone( (string) ( $GLOBALS['upsellbay_test_timezone'] ?? 'UTC' ) );
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $option, $default = false ) {
		return $default;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( string $option, $value, $autoload = null ): bool {
		return true;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( string $option ): bool {
		return true;
	}
}

if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( int $post_id, string $key = '', bool $single = false ) {
		return $single ? '' : array();
	}
}

if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( int $post_id, string $meta_key, $meta_value, $prev_value = '' ): bool {
		return true;
	}
}

if ( ! function_exists( 'delete_post_meta' ) ) {
	function delete_post_meta( int $post_id, string $meta_key, $meta_value = '' ): bool {
		return true;
	}
}

if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( string $transient ) {
		return false;
	}
}

if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( string $transient, $value, int $expiration = 0 ): bool {
		return true;
	}
}

if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( string $transient ): bool {
		return true;
	}
}

if ( ! function_exists( 'current_time' ) ) {
	function current_time( string $type, bool $gmt = false ): string {
		return gmdate( $type );
	}
}

if ( ! function_exists( 'wp_generate_password' ) ) {
	function wp_generate_password( int $length = 12, bool $special_chars = true, bool $extra_special_chars = false ): string {
		return bin2hex( random_bytes( (int) ceil( $length / 2 ) ) );
	}
}

if ( ! function_exists( 'wp_hash' ) ) {
	function wp_hash( string $data, string $scheme = 'auth' ): string {
		return hash( 'sha256', $data );
	}
}

if ( ! function_exists( 'wp_create_nonce' ) ) {
	function wp_create_nonce( string $action = '' ): string {
		return md5( $action . time() );
	}
}

if ( ! function_exists( 'wp_verify_nonce' ) ) {
	function wp_verify_nonce( string $nonce, string $action = '' ): int {
		return 1;
	}
}

if ( ! class_exists( 'WC_Subscriptions_Product' ) ) {
	/**
	 * Stub matching the real WooCommerce Subscriptions class the discount
	 * applier and validators check for, so their subscription bailout
	 * branches are testable without the actual extension installed.
	 */
	class WC_Subscriptions_Product {
		/**
		 * Controls what is_subscription() returns for the next check.
		 *
		 * @var bool
		 */
		public static bool $is_subscription_result = false;

		/**
		 * Mirrors the real static API.
		 *
		 * @param mixed $product Product.
		 */
		public static function is_subscription( $product ): bool {
			unset( $product );
			return self::$is_subscription_result;
		}
	}
}

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
}

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}

if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
/**
 * Controllable get_post() stub.
 *
 * Lets tests exercise OfferRepository's real WordPress read adapter, which is
 * where the post_type and post_status gates live. Tests populate
 * $GLOBALS['upsellbay_test_posts'] keyed by ID.
 */
if ( ! function_exists( 'get_post' ) ) {
	function get_post( $post_id = null, $output = 'OBJECT' ) {
		$posts = $GLOBALS['upsellbay_test_posts'] ?? [];

		return $posts[ (int) $post_id ] ?? null;
	}
}
