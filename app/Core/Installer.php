<?php
/**
 * Lifecycle installer and migration shell.
 *
 * @package UpsellBay\Core
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles activation, deactivation, upgrades, and opt-in cleanup.
 *
 * This plugin creates the offer CPT. Additional schema (such as an
 * aggregate stats table or logs table) can be managed by an extension's own installer.
 *
 * @since 1.0.0
 */
final class Installer {
	/**
	 * Settings service.
	 *
	 * @since 1.0.0
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Schema migration callback.
	 *
	 * @var callable(): void
	 */
	private $schema_migrator;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param Settings      $settings        Settings service.
	 * @param callable|null $schema_migrator Optional schema migration callback.
	 */
	public function __construct( Settings $settings, ?callable $schema_migrator = null ) {
		$this->settings        = $settings;
		$this->schema_migrator = $schema_migrator ?? [ $this, 'migrate_schema' ];
	}

	/**
	 * Activation lifecycle.
	 *
	 * @since 1.0.0
	 */
	public function activate(): void {
		$this->register_offer_post_type();
		$this->settings->seed_defaults();
		( $this->schema_migrator )();

		if ( function_exists( 'update_option' ) ) {
			update_option( Constants::DB_VERSION_OPTION, Constants::DB_VERSION, false );
		}

		if ( function_exists( 'flush_rewrite_rules' ) ) {
			flush_rewrite_rules();
		}
	}

	/**
	 * Deactivation lifecycle.
	 *
	 * @since 1.0.0
	 */
	public function deactivate(): void {

		if ( function_exists( 'flush_rewrite_rules' ) ) {
			flush_rewrite_rules();
		}
	}

	/**
	 * Runtime self-healing upgrade checks.
	 *
	 * @since 1.0.0
	 */
	public function maybe_upgrade(): void {
		( $this->schema_migrator )();
	}

	/**
	 * Register the offer CPT before rewrite flushes.
	 *
	 * @since 1.0.0
	 */
	public function register_offer_post_type(): void {
		if ( ! function_exists( 'register_post_type' ) ) {
			return;
		}

		register_post_type(
			Constants::OFFER_POST_TYPE,
			[
				'labels'              => [
					'name'          => __( 'UpsellBay Offers', 'upsellbay-order-bump-for-woocommerce' ),
					'singular_name' => __( 'UpsellBay Offer', 'upsellbay-order-bump-for-woocommerce' ),
				],
				'public'              => false,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'supports'            => [ 'title', 'revisions', 'page-attributes' ],
				'capability_type'     => 'shop_order',
				'map_meta_cap'        => true,
				'exclude_from_search' => true,
				'rewrite'             => false,
				'query_var'           => false,
			]
		);
	}

	/**
	 * No-op schema migration for the base plugin.
	 * Extensions can manage their own aggregate stats and logs tables.
	 *
	 * @since 1.0.0
	 */
	public function migrate_schema(): void {
		// This plugin does not create aggregate stats or logs tables.
		// Extensions can manage their own tables via their own installer.
	}

	/**
	 * Opt-in uninstall cleanup. Data is preserved by default.
	 *
	 * @since 1.0.0
	 */
	public function uninstall(): void {
		$settings = $this->settings->all();
		if ( true !== ( $settings['cleanup_on_delete'] ?? false ) ) {
			return;
		}

		if ( function_exists( 'delete_option' ) ) {
			delete_option( Constants::SETTINGS_OPTION );
			delete_option( Constants::DB_VERSION_OPTION );
		}

		if ( isset( $GLOBALS['wpdb'] ) ) {
			$wpdb = $GLOBALS['wpdb'];
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- One-time uninstall cleanup, not a cached runtime read.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_ub_' ) . '%' ) );
			$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_type = '" . esc_sql( Constants::OFFER_POST_TYPE ) . "'" );
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	}
}
