<?php
/**
 * Uninstall handler. Only runs when the user explicitly deletes the plugin.
 *
 * @package WPAnchorBay\UpsellBay
 * @since   1.0.0
 */

declare( strict_types=1 );

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/wpab-banner/wpab-banner-uninstall.php';

/**
 * Remove this plugin's data from the current site.
 *
 * Conservative by default: nothing is deleted unless the merchant opted in via
 * the Data settings section ('cleanup_on_delete'). Deletion goes through the
 * WordPress APIs so meta, terms, and caches are cleaned up with the posts.
 *
 * @since 1.0.0
 */
function upsellbay_uninstall_site(): void {
	if ( ! upsellbay_uninstall_requested() ) {
		return;
	}

	delete_option( 'upsellbay_settings' );
	delete_option( 'upsellbay_db_version' );

	upsellbay_uninstall_rate_limit_transients();

	$offers = get_posts(
		[
			'post_type'   => 'upsellbay_offer',
			'post_status' => 'any',
			'numberposts' => -1,
			'fields'      => 'ids',
		]
	);

	if ( ! is_array( $offers ) ) {
		return;
	}

	foreach ( $offers as $offer_id ) {
		wp_delete_post( (int) $offer_id, true );
	}
}

/**
 * Remove the public-endpoint rate-limit transients from the current site.
 *
 * Their names end in a hash, so they cannot be listed by name. The names are
 * read with a prepared query and each one is removed through
 * delete_transient(), which also clears its timeout row and any object cache
 * copy. Transients held only in a persistent object cache expire on their own
 * within a minute.
 *
 * @since 1.0.2
 */
function upsellbay_uninstall_rate_limit_transients(): void {
	global $wpdb;

	$value_prefix   = '_transient_';
	$timeout_prefix = '_transient_timeout_';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off uninstall lookup of hashed transient names; no API lists them.
	$names = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( $value_prefix . 'upsellbay_rate_' ) . '%',
			$wpdb->esc_like( $timeout_prefix . 'upsellbay_rate_' ) . '%'
		)
	);

	$transients = [];
	foreach ( (array) $names as $name ) {
		$name   = (string) $name;
		$prefix = 0 === strpos( $name, $timeout_prefix ) ? $timeout_prefix : $value_prefix;

		$transients[ substr( $name, strlen( $prefix ) ) ] = true;
	}

	foreach ( array_keys( $transients ) as $transient ) {
		delete_transient( (string) $transient );
	}
}

/**
 * Whether the merchant asked for data removal on the current site.
 *
 * @since 1.0.3
 *
 * @return bool
 */
function upsellbay_uninstall_requested(): bool {
	$settings = get_option( 'upsellbay_settings', [] );

	return is_array( $settings ) && ! empty( $settings['cleanup_on_delete'] );
}

// Read the "delete data" choice before the cleanup below removes it. On a network,
// any site that asked counts. The shared deal banner uses it last.
$upsellbay_delete_data = false;

// On a network install the settings and offers live per site, so the opt-in has
// to be read and honoured per site. Running only against the current site would
// silently leave every other site's data behind.
if ( is_multisite() ) {
	$upsellbay_site_ids = get_sites(
		[
			'fields' => 'ids',
			'number' => 0,
		]
	);

	foreach ( (array) $upsellbay_site_ids as $upsellbay_site_id ) {
		switch_to_blog( (int) $upsellbay_site_id );
		$upsellbay_delete_data = upsellbay_uninstall_requested() || $upsellbay_delete_data;
		upsellbay_uninstall_site();
		restore_current_blog();
	}
} else {
	$upsellbay_delete_data = upsellbay_uninstall_requested();
	upsellbay_uninstall_site();
}

// Last: the shared banner removes its "closed" flag only when the last WPAnchorBay plugin goes.
wpab_banner_uninstall( WP_UNINSTALL_PLUGIN, $upsellbay_delete_data );
