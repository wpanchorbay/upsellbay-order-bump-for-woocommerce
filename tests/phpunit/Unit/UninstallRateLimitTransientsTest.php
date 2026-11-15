<?php
/**
 * Unit tests for uninstall cleanup of rate-limit transients.
 *
 * The public endpoints write `upsellbay_rate_<hash>` transients. A cleanup
 * uninstall removed the settings and offers but left those rows behind.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Test uninstall.php through a stubbed harness in a separate PHP process.
 */
class UninstallRateLimitTransientsTest extends TestCase {

	/**
	 * Run the harness and decode what it deleted.
	 *
	 * @param bool $cleanup Whether the merchant opted in to data cleanup.
	 * @return array<string, mixed>
	 */
	private function run_uninstall( bool $cleanup ): array {
		$command = escapeshellarg( PHP_BINARY ) . ' '
			. escapeshellarg( dirname( __DIR__ ) . '/fixtures/uninstall-harness.php' ) . ' '
			. ( $cleanup ? '1' : '0' );

		$output = shell_exec( $command );
		$this->assertIsString( $output );

		$decoded = json_decode( (string) $output, true );
		$this->assertIsArray( $decoded, (string) $output );

		return $decoded;
	}

	/**
	 * A cleanup uninstall removes this plugin's rate-limit transients, orphaned
	 * timeouts included, and nobody else's.
	 */
	public function test_cleanup_removes_rate_limit_transients(): void {
		$deleted    = $this->run_uninstall( true );
		$transients = $deleted['transients'];
		sort( $transients );

		$this->assertSame( [ 'upsellbay_rate_aaa', 'upsellbay_rate_orphan' ], $transients );
		$this->assertContains( 'upsellbay_settings', $deleted['options'] );
		$this->assertSame( [ 'wpab_banner_dismissed' ], $deleted['user_meta'], 'The opt-in also removes the shared banner flag.' );
	}

	/**
	 * Without the opt-in nothing is touched, transients included.
	 */
	public function test_default_uninstall_preserves_everything(): void {
		$deleted = $this->run_uninstall( false );

		$this->assertSame( [], $deleted['transients'] );
		$this->assertSame( [], $deleted['options'] );
		$this->assertSame( [], $deleted['queries'] );
		$this->assertSame( [], $deleted['user_meta'] );
	}
}
