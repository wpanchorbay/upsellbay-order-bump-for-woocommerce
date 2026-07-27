<?php
/**
 * PHPStan bootstrap stub for WordPress/WooCommerce globals.
 *
 * @package WPAnchorBay\UpsellBay
 */

namespace {

define( 'ABSPATH', __DIR__ . '/' );
define( 'UPSELLBAY_VERSION', '1.0.0' );
define( 'UPSELLBAY_FILE', __FILE__ );
define( 'UPSELLBAY_DIR', __DIR__ . '/' );
define( 'UPSELLBAY_URL', 'https://example.test/' );
define( 'UPSELLBAY_BASENAME', 'upsellbay-order-bump-for-woocommerce/upsellbay-order-bump-for-woocommerce.php' );

function __( $text, $domain = 'default' ) {
	return $text; }
function esc_html__( $text, $domain = 'default' ) {
	return $text; }
function esc_html( $text ) {
	return $text; }
function esc_attr( $text ) {
	return $text; }
function esc_url( $url ) {
	return $url; }
function sanitize_text_field( $value ) {
	return $value; }
function wp_unslash( $value ) {
	return $value; }
function current_time( $type ) {
	return gmdate( $type ); }
function get_option( $name, $default = false ) {
	return $default; }
function update_option( $name, $value, $autoload = null ) {
	return true; }
function delete_option( $name ) {
	return true; }
function add_option( $name, $value, $deprecated = '', $autoload = 'yes' ) {
	return true; }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	return true; }
function do_action( $hook, ...$args ) {}
function apply_filters( $hook, $value, ...$args ) {
	return $value; }
function register_post_type( $type, $args = [] ) {
	return new WP_Error(); }
function post_type_exists( $type ) {
	return false; }
function get_posts( $args = [] ) {
	return []; }
function wp_delete_post( $id, $force = false ) {
	return null; }
function plugin_basename( $file ) {
	return $file; }
function plugin_dir_path( $file ) {
	return __DIR__ . '/'; }
function plugin_dir_url( $file ) {
	return 'https://example.test/'; }
function load_plugin_textdomain( $domain, $deprecated = false, $mu_rel_path = false ) {
	return true; }
function is_plugin_active( $plugin ) {
	return false; }
function get_current_user_id() {
	return 1; }
function current_user_can( $cap, ...$args ) {
	return true; }

class WP_Error {
	public function get_error_message() {
		return ''; }
	public function get_error_data() {
		return []; }
	public function get_error_messages() {
		return []; }
}
class WC_Coupon {}
class WC_Product {}
function wc_get_product( $id ) {
	return null; }
function wc_get_order( $id ) {
	return null; }

}

namespace Automattic\WooCommerce\StoreApi\Schemas\V1 {
	if ( ! class_exists( CartSchema::class ) ) {
		class CartSchema {
			public const IDENTIFIER = 'cart';
		}
	}
}
