=== UpsellBay – Order Bump for WooCommerce ===
Contributors: wpanchorbay
Tags: woocommerce, order bump, checkout, aov, upsell
Requires at least: 6.6
Tested up to: 7.0
Requires PHP: 8.0
WC requires at least: 9.0
WC tested up to: 10.9
Requires Plugins: woocommerce
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add native WooCommerce order bumps to your classic and Block checkout. Relevant, attributable offers shown before Place order.

== Description ==

UpsellBay – Order Bump for WooCommerce adds order bump offers to your existing WooCommerce checkout — on both the Classic and Block checkout — without replacing your checkout page, without a funnel builder, and without editing your theme templates.

An order bump is a single-click offer shown at checkout — above the Place order button on the Classic checkout, and in the order summary on the Block checkout. The shopper accepts it without leaving checkout, and the accepted item is attributed on the resulting order so you can see which bump earned it.

= Offers and placement =

* Order bumps on both Classic checkout and the WooCommerce Cart/Checkout Blocks checkout
* Added to your existing checkout — the page itself is never replaced
* Show up to five offers per placement, or keep it to one (configurable per placement)
* Offer product chosen with the native WooCommerce product search
* Supports simple products and product variations

= Discounts =

* Choose no discount, a fixed amount off, a percentage off, or a fixed offer price
* Prices are always recalculated server-side from the offer you configured
* Applied as a cart item price, not as a coupon — no throwaway coupon codes are created
* Discounts are never applied to subscription products

= Targeting rules =

Combine any of these with AND / OR matching:

* Cart contains product
* Cart contains category
* Cart contains tag
* Cart subtotal is
* Currently viewing product
* User role is
* Customer order count is
* Customer lifetime spend is
* Offered product stock status is
* Exclude if cart contains product

= Reporting and attribution =

* Aggregate per-offer counters for views, accepts, and dismissals
* Accepted bumps are attributed onto the order's line items using WooCommerce CRUD only
* Compatible with WooCommerce High-Performance Order Storage (HPOS)

= Admin experience =

* Native WooCommerce admin UI under WooCommerce → UpsellBay
* First-run setup wizard for your first offer
* Test mode, so offers render only for users who can manage WooCommerce while you review them
* Accent color and button style settings for the offer box
* Optional data cleanup on plugin deletion (off by default — your offers are preserved)

= For developers =

The plugin exposes filters and actions for registering additional placements and offer types, adding admin sections and columns, extending offer meta, and filtering rendered offer HTML. The uncompiled JavaScript sources ship in the plugin's `src/` directory alongside the built files in `assets/`, and are built with @wordpress/scripts.

== Installation ==

1. Install and activate WooCommerce if it is not already active.
2. Upload the plugin ZIP under Plugins → Add New → Upload Plugin.
3. Activate the plugin.
4. Go to WooCommerce → UpsellBay and create your first bump.

== Frequently Asked Questions ==

= Does this replace my checkout? =
No. The plugin is additive. It renders offers on your existing Classic or Block checkout and never replaces the checkout page.

= Does it work with the WooCommerce Blocks checkout? =
Yes. Both the Classic checkout and the Cart/Checkout Blocks checkout are supported.

= Does it work with HPOS (High-Performance Order Storage)? =
Yes. The plugin reads and writes order data through WooCommerce CRUD APIs only, and declares HPOS compatibility through the documented WooCommerce API.

= Does it create coupons? =
No. The offer price is applied to the cart item directly, so no coupon records are created in your store.

= Will it slow my checkout? =
No scripts or styles are loaded globally. The plugin loads nothing in the WordPress admin, and its checkout assets are only enqueued while you have the order bump placement enabled — on the Classic checkout, only when an offer is actually rendered. The plugin makes no external or remote requests.

= Does the plugin send any data anywhere? =
No. There is no tracking, telemetry, or outbound request of any kind. All data stays in your WordPress database.

= What happens if I deactivate the plugin? =
Your bumps stop rendering and your offer data is preserved. You can reactivate at any time. Data is only removed on deletion, and only if you explicitly enable cleanup in the settings.

== Changelog ==

= 1.0.0 =
* Initial release.
* Order bumps on Classic and Block checkout.
* Ten targeting rule types with AND / OR matching.
* No discount, fixed amount, percentage, and fixed offer price discounts.
* Configurable number of offers shown per placement.
* Order-item attribution for accepted bumps (HPOS-safe, WooCommerce CRUD only).
* Aggregate per-offer view, accept, and dismissal counters.
* First-run setup wizard and admin-only test mode.
* Accent color and button style settings.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
