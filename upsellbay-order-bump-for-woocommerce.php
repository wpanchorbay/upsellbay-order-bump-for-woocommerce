<?php
/**
 * Plugin Name:       UpsellBay - Order Bump for WooCommerce
 * Plugin URI:        https://wpanchorbay.com/plugins/upsellbay/
 * Description:       WooCommerce-native order bump offers on classic and Block checkout. Increase average order value without replacing checkout.
 * Version:           1.0.3
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Author:            WPAnchorBay
 * Author URI:        https://wpanchorbay.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       upsellbay-order-bump-for-woocommerce
 * Domain Path:       /languages
 * Requires Plugins:  woocommerce
 * WC requires at least: 9.0
 * WC tested up to:   11.3
 *
 * @package UpsellBay
 */

declare( strict_types=1 );

use WPAnchorBay\UpsellBay\Core\Constants;
use WPAnchorBay\UpsellBay\Core\Installer;
use WPAnchorBay\UpsellBay\Core\Platform;
use WPAnchorBay\UpsellBay\Core\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'UPSELLBAY_VERSION' ) ) {
	define( 'UPSELLBAY_VERSION', '1.0.3' );
}

$upsellbay_autoload = __DIR__ . '/vendor/autoload.php';
if ( file_exists( $upsellbay_autoload ) ) {
	require_once $upsellbay_autoload;
} else {
	require_once __DIR__ . '/app/Core/Constants.php';
	require_once __DIR__ . '/app/Core/Container.php';
	require_once __DIR__ . '/app/Core/Hooks.php';
	require_once __DIR__ . '/app/Core/Request.php';
	require_once __DIR__ . '/app/Core/Settings.php';
	require_once __DIR__ . '/app/Core/Platform.php';
	require_once __DIR__ . '/app/Core/Installer.php';
	require_once __DIR__ . '/app/Domain/Offers/ValidationResult.php';
	require_once __DIR__ . '/app/Domain/Offers/OfferSchema.php';
	require_once __DIR__ . '/app/Domain/Offers/OfferDefaults.php';
	require_once __DIR__ . '/app/Domain/Offers/OfferValidator.php';
	require_once __DIR__ . '/app/Domain/Offers/OfferPrioritizer.php';
	require_once __DIR__ . '/app/Domain/Offers/OfferEligibility.php';
	require_once __DIR__ . '/app/Domain/Rules/RuleDefinitions.php';
	require_once __DIR__ . '/app/Domain/Rules/RuleParser.php';
	require_once __DIR__ . '/app/Domain/Rules/RuleEvaluator.php';
	require_once __DIR__ . '/app/Data/OfferRepository.php';
	require_once __DIR__ . '/app/Data/CartSession.php';
	require_once __DIR__ . '/app/Domain/Discounts/DiscountCalculator.php';
	require_once __DIR__ . '/app/Domain/Discounts/DiscountApplier.php';
	require_once __DIR__ . '/app/Domain/Cart/CartLines.php';
	require_once __DIR__ . '/app/Domain/Cart/CartValidator.php';
	require_once __DIR__ . '/app/Domain/Cart/CartMutator.php';
	require_once __DIR__ . '/app/Domain/Attribution/AttributionWriter.php';
	require_once __DIR__ . '/app/Domain/Attribution/AttributionReader.php';
	require_once __DIR__ . '/app/Domain/Storefront/OfferRendererInterface.php';
	require_once __DIR__ . '/app/Domain/Storefront/AbstractOfferRenderer.php';
	require_once __DIR__ . '/app/Domain/Storefront/OfferPriceMarkup.php';
	require_once __DIR__ . '/app/Domain/Storefront/ClassicCheckoutBump.php';
	require_once __DIR__ . '/app/Domain/Storefront/PlacementRenderer.php';
	require_once __DIR__ . '/app/Domain/Storefront/StorefrontController.php';
	require_once __DIR__ . '/app/Integrations/WooCommerce/BlockCheckoutIntegration.php';
	require_once __DIR__ . '/app/Integrations/WooCommerce/StoreApiExtender.php';
	require_once __DIR__ . '/app/Domain/Offers/OfferService.php';
	require_once __DIR__ . '/app/Core/Plugin.php';
	require_once __DIR__ . '/app/Utils/TokenHelper.php';
	require_once __DIR__ . '/app/Utils/RateLimiter.php';
	require_once __DIR__ . '/app/Utils/ColorHelper.php';
	require_once __DIR__ . '/app/Utils/PriceLabel.php';
	require_once __DIR__ . '/app/Api/ProductsController.php';
	require_once __DIR__ . '/app/Api/Routes/OfferPreviewRoute.php';
	require_once __DIR__ . '/app/Api/Routes/ProductsRoute.php';
	require_once __DIR__ . '/app/Api/Routes/PublicOfferRoutes.php';
	require_once __DIR__ . '/app/Admin/AdminAssets.php';
	require_once __DIR__ . '/app/Admin/AdminPage.php';
	require_once __DIR__ . '/app/Admin/AdminPageRegistrar.php';
	require_once __DIR__ . '/app/Admin/CompatibilityNotice.php';
	require_once __DIR__ . '/app/Admin/DealPromo.php';
	require_once __DIR__ . '/app/Admin/PluginActionLinks.php';
	require_once __DIR__ . '/app/Admin/PreviewLinks.php';
	require_once __DIR__ . '/app/Admin/OverviewSummary.php';
	require_once __DIR__ . '/app/Admin/Navigation/AdminTab.php';
	require_once __DIR__ . '/app/Admin/Navigation/TabFactory.php';
	require_once __DIR__ . '/app/Admin/Navigation/TabNavigation.php';
	require_once __DIR__ . '/app/Admin/Navigation/TabRegistry.php';
	require_once __DIR__ . '/app/Admin/Navigation/TabRouter.php';
	require_once __DIR__ . '/app/Admin/Offers/OfferEditPage.php';
	require_once __DIR__ . '/app/Admin/Offers/OfferListTable.php';
	require_once __DIR__ . '/app/Admin/Offers/OfferSectionNavigation.php';
	require_once __DIR__ . '/app/Admin/Offers/OffersPage.php';
	require_once __DIR__ . '/app/Admin/Dashboard/DashboardPage.php';
	require_once __DIR__ . '/app/Admin/Help/HelpPage.php';
	require_once __DIR__ . '/app/Admin/Settings/SettingsSectionInterface.php';
	require_once __DIR__ . '/app/Admin/Settings/AbstractSettingsSection.php';
	require_once __DIR__ . '/app/Admin/Settings/BasicSection.php';
	require_once __DIR__ . '/app/Admin/Settings/DataSection.php';
	require_once __DIR__ . '/app/Admin/Settings/SettingsPage.php';
	require_once __DIR__ . '/app/Admin/Settings/SettingsSectionNavigation.php';
	require_once __DIR__ . '/app/Admin/Settings/StyleSection.php';
	require_once __DIR__ . '/app/Admin/Wizard/WizardController.php';
}

// Shared WPAnchorBay deal banner: administrators only, closable, no external requests. It must load
// at file scope so its close handler registers on admin-ajax requests too.
if ( is_admin() ) {
	require_once __DIR__ . '/includes/wpab-banner/wpab-banner-loader.php';
}

Constants::init( __FILE__ );

add_action( 'before_woocommerce_init', [ Plugin::instance(), 'declare_wc_feature_compatibility' ] );

register_activation_hook(
	__FILE__,
	static function (): void {
		$result = Platform::check(
			PHP_VERSION,
			isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '',
			Platform::is_woocommerce_active()
		);

		if ( ! $result['ok'] && function_exists( 'deactivate_plugins' ) ) {
			deactivate_plugins( plugin_basename( __FILE__ ) );
			wp_die( esc_html( implode( ' ', $result['errors'] ) ) );
		}

		Plugin::instance()->container()->get( Installer::class )->activate();
	}
);

register_deactivation_hook(
	__FILE__,
	static function (): void {
		Plugin::instance()->container()->get( Installer::class )->deactivate();
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		// Translations are not loaded manually here: WordPress does it for
		// directory-hosted plugins automatically since 4.6, and this plugin
		// requires a far newer version.
		Plugin::instance()->init();
	}
);
