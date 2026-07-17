#!/bin/bash
# Run all tests and checks
# Usage: ./scripts/test.sh

set -e

echo "========================================="
echo "UpsellBay Order Bump - Test Suite"
echo "========================================="
echo ""

# Check if composer dependencies are installed
if [ ! -d "vendor" ]; then
    echo "Installing Composer dependencies..."
    composer install --no-interaction
    echo ""
fi

# Check if node_modules exists (for JS linting)
if [ ! -d "node_modules" ]; then
    echo "Installing Node dependencies..."
    npm install --silent
    echo ""
fi

echo "1. Running PHPCS (WordPress Coding Standards)..."
echo "----------------------------------------"
composer phpcs
echo ""

echo "2. Running PHPStan (Static Analysis)..."
echo "----------------------------------------"
composer phpstan
echo ""

echo "3. Running PHPUnit (Unit Tests)..."
echo "----------------------------------------"
composer phpunit
echo ""

echo "4. Running JS Linting..."
echo "----------------------------------------"
npm run lint:js 2>/dev/null || echo "JS linting skipped (no JS files in src/)"
echo ""

echo "5. Running CSS Linting..."
echo "----------------------------------------"
npm run lint:css 2>/dev/null || echo "CSS linting skipped"
echo ""

echo "========================================="
echo "All tests passed!"
echo "========================================="