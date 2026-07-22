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

$upsellbay_settings = get_option( 'upsellbay_settings', [] );

// Conservative default: preserve data. Delete only if the merchant opted in
// (the Data settings section stores this choice under 'cleanup_on_delete').
$upsellbay_cleanup_on_delete = is_array( $upsellbay_settings ) && ! empty( $upsellbay_settings['cleanup_on_delete'] );

if ( ! $upsellbay_cleanup_on_delete ) {
	return;
}

// Drop options.
delete_option( 'upsellbay_settings' );
delete_option( 'upsellbay_db_version' );

// Remove offer posts.
$upsellbay_offers = get_posts(
	[
		'post_type'        => 'upsellbay_offer',
		'post_status'      => 'any',
		'numberposts'      => -1,
		'fields'           => 'ids',
		'delete_with_meta' => true,
	]
);

if ( is_array( $upsellbay_offers ) ) {
	foreach ( $upsellbay_offers as $upsellbay_offer_id ) {
		wp_delete_post( (int) $upsellbay_offer_id, true );
	}
}
