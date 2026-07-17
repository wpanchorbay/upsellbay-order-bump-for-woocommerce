#!/bin/bash
# Run Plugin Check (WordPress.org plugin review tool)
# Usage: ./scripts/plugin-check.sh
#
# Requirements:
# - WordPress installation with Plugin Check plugin installed
# - WP-CLI available
#
# This script runs Plugin Check via WP-CLI if available,
# otherwise provides instructions for manual testing.

set -e

PLUGIN_SLUG="upsellbay-order-bump-for-woocommerce"

echo "========================================="
echo "Plugin Check - WordPress.org Review Tool"
echo "========================================="
echo ""

# Check if WP-CLI is available
if ! command -v wp &> /dev/null; then
    echo "WP-CLI not found. Please install WP-CLI:"
    echo "  https://wp-cli.org/#installing"
    echo ""
    echo "Or run Plugin Check manually:"
    echo "  1. Install the 'Plugin Check' plugin from WordPress.org"
    echo "  2. Go to Tools > Plugin Check in WordPress admin"
    echo "  3. Select '$PLUGIN_SLUG' and run checks"
    exit 1
fi

# Check if Plugin Check is installed
if ! wp plugin is-installed plugin-check 2>/dev/null; then
    echo "Installing Plugin Check..."
    wp plugin install plugin-check --activate
    echo ""
fi

# Activate Plugin Check if not active
if ! wp plugin is-active plugin-check 2>/dev/null; then
    wp plugin activate plugin-check
fi

echo "Running Plugin Check on $PLUGIN_SLUG..."
echo "----------------------------------------"

# Run Plugin Check via WP-CLI
wp plugin check "$PLUGIN_SLUG" --require=plugin-check/cli.php 2>/dev/null || {
    echo ""
    echo "WP-CLI Plugin Check command failed."
    echo ""
    echo "Alternative: Run Plugin Check via WordPress admin:"
    echo "  1. Go to Tools > Plugin Check"
    echo "  2. Select '$PLUGIN_SLUG'"
    echo "  3. Click 'Check It!'"
    echo ""
    echo "Or use the web interface:"
    SITE_URL=$(wp option get siteurl 2>/dev/null || echo "http://localhost")
    echo "  $SITE_URL/wp-admin/tools.php?page=plugin-check"
}

echo ""
echo "========================================="
echo "Plugin Check complete"
echo "========================================="