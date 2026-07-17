#!/bin/bash
# Build production package
# Usage: ./scripts/build-package.sh [--versioned]
#
# Default: slug-only zip name (upsellbay-order-bump-for-woocommerce.zip) for
# WordPress.org compatibility. Pass --versioned for a version-suffixed name
# (upsellbay-order-bump-for-woocommerce-x.y.z.zip), useful for GitHub releases
# or archival purposes.

set -e

PLUGIN_SLUG="upsellbay-order-bump-for-woocommerce"
VERSION=$(grep "Version:" upsellbay-order-bump-for-woocommerce.php | head -1 | cut -d: -f2 | xargs)
BUILD_DIR="dist"

PACKAGE_NAME="${PLUGIN_SLUG}.zip"
for arg in "$@"; do
	if [ "$arg" = "--versioned" ]; then
		PACKAGE_NAME="${PLUGIN_SLUG}-${VERSION}.zip"
	fi
done

echo "========================================="
echo "Building Production Package"
echo "========================================="
echo "Plugin: $PLUGIN_SLUG"
echo "Version: $VERSION"
echo ""

# Clean build directory
rm -rf "$BUILD_DIR"
mkdir -p "$BUILD_DIR"

# This plugin ships with zero runtime Composer dependencies (composer.json's "require" is
# PHP-version-only) and vendor/ is excluded from the release zip via .distignore — the main
# plugin file falls back to loading classes directly when vendor/autoload.php is absent. So
# there is nothing to install here. Do NOT add a `composer install --no-dev` step: running it
# in this working tree (rather than an isolated staging copy) silently strips phpcs/phpstan/
# phpunit out of the developer's own vendor/, since --no-dev removes require-dev packages in
# place. If a future change adds a real runtime Composer dependency, stop excluding vendor/ in
# .distignore and run `composer install --no-dev` inside the $PLUGIN_DIR staging copy below
# (after the rsync step), never in this directory.

echo "1. Building assets..."
npm run build 2>/dev/null || echo "Asset build skipped (no build script configured)"
echo ""

echo "2. Creating package..."
# Create temporary directory for packaging
TEMP_DIR=$(mktemp -d)
PLUGIN_DIR="$TEMP_DIR/$PLUGIN_SLUG"
mkdir -p "$PLUGIN_DIR"

# Copy files, excluding everything listed in .distignore (single source of truth).
rsync -av --exclude-from='.distignore' ./ "$PLUGIN_DIR/"

# Create ZIP
cd "$TEMP_DIR"
zip -r "$OLDPWD/$BUILD_DIR/$PACKAGE_NAME" "$PLUGIN_SLUG"
cd "$OLDPWD"

# Cleanup
rm -rf "$TEMP_DIR"

echo ""
echo "3. Package created: $BUILD_DIR/$PACKAGE_NAME"
echo ""

# Show package size
SIZE=$(du -h "$BUILD_DIR/$PACKAGE_NAME" | cut -f1)
echo "Package size: $SIZE"
echo ""

echo "========================================="
echo "Build complete!"
echo "========================================="
echo ""
echo "Next steps:"
echo "  1. Test the package in a clean WordPress installation"
echo "  2. Upload to WordPress.org or your distribution channel"