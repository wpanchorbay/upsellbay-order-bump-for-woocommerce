<?php
/**
 * Unit tests for the no-vendor class loading fallback.
 *
 * The WordPress.org zip ships without vendor/, so the main plugin file loads
 * every class through a hand-kept require_once list. A class missing from that
 * list fatals on every directory install, and nothing else notices because the
 * dev checkout has vendor/. This test keeps the list and app/ in step.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Compares app/ with the main file's fallback require list.
 */
final class NoVendorFallbackTest extends TestCase {

	/**
	 * Every PHP file under app/ is listed in the fallback, and nothing else is.
	 */
	public function test_fallback_require_list_matches_app_directory(): void {
		$root   = dirname( __DIR__, 3 );
		$source = (string) file_get_contents( $root . '/upsellbay-order-bump-for-woocommerce.php' );

		preg_match_all( "#__DIR__ \\. '/(app/[A-Za-z0-9/_]+\\.php)'#", $source, $matches );
		$required = array_unique( $matches[1] );
		sort( $required );

		$on_disk = array();
		$files   = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/app', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			// Syncthing leaves *.sync-conflict-* copies on a dev machine; they never ship.
			if ( 'php' === $file->getExtension() && false === strpos( $file->getFilename(), '.sync-conflict-' ) ) {
				$on_disk[] = substr( $file->getPathname(), strlen( $root ) + 1 );
			}
		}
		sort( $on_disk );

		$this->assertSame(
			array(),
			array_values( array_diff( $on_disk, $required ) ),
			'Add these files to the require_once fallback in the main plugin file.'
		);
		$this->assertSame(
			array(),
			array_values( array_diff( $required, $on_disk ) ),
			'These fallback entries point at files that do not exist.'
		);
	}
}
