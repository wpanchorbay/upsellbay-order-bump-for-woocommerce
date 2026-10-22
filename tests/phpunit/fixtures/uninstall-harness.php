<?php
/**
 * Runs uninstall.php against stubbed WordPress functions and prints what it deleted.
 *
 * Used by UninstallRateLimitTransientsTest in a separate PHP process, because
 * uninstall.php runs at include time and the shared test bootstrap's
 * get_option() stub cannot report the cleanup opt-in.
 *
 * Usage: php uninstall-harness.php <cleanup: 0|1>
 *
 * @package WPAnchorBay\UpsellBay\Tests
 */

declare( strict_types=1 );

define( 'WP_UNINSTALL_PLUGIN', 'upsellbay-order-bump-for-woocommerce/upsellbay-order-bump-for-woocommerce.php' );

$GLOBALS['harness_cleanup'] = '1' === ( $argv[1] ?? '0' );
$GLOBALS['harness_deleted'] = [
	'options'    => [],
	'transients' => [],
	'queries'    => [],
];

/**
 * Stub.
 *
 * @param string $option  Option.
 * @param mixed  $default Default.
 * @return mixed
 */
function get_option( $option, $default = false ) {
	if ( 'upsellbay_settings' === $option ) {
		return [ 'cleanup_on_delete' => $GLOBALS['harness_cleanup'] ];
	}

	return $default;
}

/**
 * Stub.
 *
 * @param string $option Option.
 */
function delete_option( $option ): bool {
	$GLOBALS['harness_deleted']['options'][] = $option;
	return true;
}

/**
 * Stub.
 *
 * @param string $transient Transient.
 */
function delete_transient( $transient ): bool {
	$GLOBALS['harness_deleted']['transients'][] = $transient;
	return true;
}

/**
 * Stub.
 *
 * @param array<string, mixed> $args Args.
 * @return array<int, int>
 */
function get_posts( $args ): array {
	unset( $args );
	return [];
}

/**
 * Stub.
 */
function is_multisite(): bool {
	return false;
}

/**
 * Minimal wpdb double: records prepared queries and filters a fixed option list.
 */
final class Harness_Wpdb {
	/**
	 * Options table name.
	 *
	 * @var string
	 */
	public string $options = 'wp_options';

	/**
	 * Option names in the table.
	 *
	 * @var array<int, string>
	 */
	private array $names = [
		'_transient_upsellbay_rate_aaa',
		'_transient_timeout_upsellbay_rate_aaa',
		'_transient_timeout_upsellbay_rate_orphan',
		'_transient_other_plugin_rate_bbb',
		'upsellbay_settings',
	];

	/**
	 * Mirrors wpdb::esc_like().
	 *
	 * @param string $text Text.
	 */
	public function esc_like( string $text ): string {
		return addcslashes( $text, '_%\\' );
	}

	/**
	 * Records the query and its LIKE patterns.
	 *
	 * @param string $query Query.
	 * @param mixed  ...$args Args.
	 * @return array{query: string, args: array<int, string>}
	 */
	public function prepare( string $query, ...$args ): array {
		return [
			'query' => $query,
			'args'  => array_map( 'strval', $args ),
		];
	}

	/**
	 * Returns option names matching any recorded LIKE pattern.
	 *
	 * @param array{query: string, args: array<int, string>} $prepared Prepared query.
	 * @return array<int, string>
	 */
	public function get_col( array $prepared ): array {
		$GLOBALS['harness_deleted']['queries'][] = $prepared;

		return array_values(
			array_filter(
				$this->names,
				static function ( string $name ) use ( $prepared ): bool {
					foreach ( $prepared['args'] as $pattern ) {
						$regex = '/^' . strtr(
							preg_quote( $pattern, '/' ),
							[
								'\\\\_' => '_',
								'%'       => '.*',
								'_'       => '.',
							]
						) . '$/';
						if ( 1 === preg_match( $regex, $name ) ) {
							return true;
						}
					}

					return false;
				}
			)
		);
	}
}

$GLOBALS['wpdb'] = new Harness_Wpdb();

require dirname( __DIR__, 3 ) . '/uninstall.php';

echo json_encode( $GLOBALS['harness_deleted'] );
