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
	$settings = get_option( 'upsellbay_settings', [] );

	if ( ! is_array( $settings ) || empty( $settings['cleanup_on_delete'] ) ) {
		return;
	}

	delete_option( 'upsellbay_settings' );
	delete_option( 'upsellbay_db_version' );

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
		upsellbay_uninstall_site();
		restore_current_blog();
	}
} else {
	upsellbay_uninstall_site();
}
