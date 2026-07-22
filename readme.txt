=== UpsellBay – Order Bump for WooCommerce ===
Contributors: wpanchorbay
Tags: woocommerce, order bump, checkout, aov, upsell
Requires at least: 6.6
Tested up to: 7.0
Requires PHP: 7.4
WC requires at least: 9.0
WC tested up to: 10.9
Requires Plugins: woocommerce
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add a native WooCommerce order bump to your classic and Block checkout. One relevant, attributable offer on checkout.

== Description ==

UpsellBay – Order Bump for WooCommerce lets you add one relevant order bump to your existing WooCommerce checkout — on both the Classic and Block checkout — without replacing your checkout page, without a funnel builder, and without touching your theme templates.

The free plugin focuses on the single highest-impact AOV action: an offer presented at checkout, above the Place Order button, that the shopper can accept with a single click before completing their order.

= Key features =

* One classic + Block checkout order bump
* Product picker with native WooCommerce Search select
* Optional discount: none, fixed amount, percentage, or fixed offer price
* Simple targeting rule: cart contains product or category (AND/OR)
* WooCommerce session-safe cart mutation; no persistent coupons for the bump
* Order-item attribution for accepted bumps (uses WooCommerce CRUD only; HPOS-safe)
* Aggregate accept counter per bump (views, accepts, dismissals)
* Native WooCommerce admin UI under WooCommerce → Order Bumps
* First-run setup wizard for the first offer
* Test mode to preview the bump safely
* Compatible with WooCommerce High-Performance Order Storage (HPOS) and Cart/Checkout Blocks

= Pro upgrade =

Upgrade to **UpsellBay Pro** to add product page offers, cart cross-sell offers, thank-you follow-on offers, multi-bump display, advanced rules (user role, order count, lifetime spend), a revenue dashboard, and offer import/export. The Pro add-on attaches to this free plugin through documented hooks; deactivating Pro keeps your bumps running normally.

== Installation ==

1. Install WooCommerce if it is not already active.
2. Upload the plugin ZIP under Plugins → Add New → Upload Plugin.
3. Activate the plugin.
4. Go to WooCommerce → Order Bumps and create your first bump.

== Frequently Asked Questions ==

= Does this replace my checkout? =
No. The plugin is additive. It renders an offer on your existing classic or Block checkout and never replaces the checkout page.

= Does it work with WooCommerce Blocks checkout? =
Yes. The free plugin supports both the Classic checkout and the WooCommerce Cart/Checkout Blocks checkout.

= Does it work with HPOS (High-Performance Order Storage)? =
Yes. The plugin uses WooCommerce order and order-item CRUD APIs only and declares HPOS compatibility through the documented WooCommerce API.

= Will it slow my checkout? =
No. The bump is rendered server-side during checkout; no global scripts or remote calls are loaded on checkout.

= What happens if I deactivate the plugin? =
Your bumps stop rendering, but your offer data is preserved. You can reactivate the plugin at any time.

== Changelog ==

= 1.0.0 =
* Initial release.
* One classic + Block checkout order bump.
* Simple cart product/category targeting rule.
* Percentage, fixed amount, and fixed offer price discounts.
* Order-item attribution (HPOS-safe).
* Aggregate accept counter (views, accepts, dismissals).
* First-run setup wizard and test mode.

== Upgrade Notice ==

= 1.0.0 =
Initial release.

== Screenshots ==

1. The order bump displayed above the Place Order button on the checkout.
2. Creating an order bump in WooCommerce → Order Bumps.
3. The first-run setup wizard for your first offer.