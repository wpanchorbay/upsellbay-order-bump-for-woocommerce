<?php
/**
 * Release gate: readme.txt must describe the plugin that actually ships.
 *
 * Automated tooling (Plugin Check, PHPCS, PHPStan) validates code but never
 * reads the readme's prose, so documentation silently drifts from behaviour.
 * A review of this plugin found five such defects at once: a documented admin
 * menu path that did not exist, two targeting-rule labels that did not match
 * the UI, a placement claim true of only one of the two checkouts, and an
 * asset-loading claim that was false for Block checkout.
 *
 * Every assertion here corresponds to a real defect found by hand. When a
 * claim in readme.txt stops being true, this fails.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferSchema;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleDefinitions;

/**
 * Verify readme.txt against the shipping source.
 */
class ReadmeClaimsTest extends TestCase {

	private const SLUG = 'upsellbay-order-bump-for-woocommerce';

	/**
	 * Plugin root directory.
	 */
	private static function root(): string {
		return dirname( __DIR__, 3 );
	}

	/**
	 * Read a file from the plugin root.
	 *
	 * @param string $relative Relative path.
	 */
	private static function file( string $relative ): string {
		$path = self::root() . '/' . ltrim( $relative, '/' );
		self::assertFileExists( $path, "Expected file to exist: {$relative}" );

		return (string) file_get_contents( $path );
	}

	private function readme(): string {
		return self::file( 'readme.txt' );
	}

	private function mainFile(): string {
		return self::file( self::SLUG . '.php' );
	}

	/**
	 * Pull a `Field: value` line out of the plugin header block.
	 *
	 * @param string $field Field name.
	 */
	private function header( string $field ): ?string {
		$pattern = '/^[ \t\/*#@]*' . preg_quote( $field, '/' ) . ':\s*(.+)$/mi';

		return preg_match( $pattern, $this->mainFile(), $m ) ? trim( $m[1] ) : null;
	}

	/**
	 * Pull a `Field: value` line out of the readme header block.
	 *
	 * @param string $field Field name.
	 */
	private function readmeField( string $field ): ?string {
		$pattern = '/^' . preg_quote( $field, '/' ) . ':\s*(.+)$/mi';

		return preg_match( $pattern, $this->readme(), $m ) ? trim( $m[1] ) : null;
	}

	/**
	 * Return the bullet list under a `= Heading =` section of the readme.
	 *
	 * @param string $heading Section heading text.
	 * @return array<int, string>
	 */
	private function bulletsUnder( string $heading ): array {
		$readme = $this->readme();
		$start  = strpos( $readme, '= ' . $heading . ' =' );
		if ( false === $start ) {
			return [];
		}

		$rest = substr( $readme, $start );
		// Stop at the next heading of any level.
		$end   = preg_split( '/\n(?:=+ )/', $rest, 2 );
		$block = $end[0];

		preg_match_all( '/^\* (.+)$/m', $block, $m );

		return array_map( 'trim', $m[1] );
	}

	/**
	 * PHP files that actually ship (excludes dev/test tooling).
	 *
	 * @return array<int, string>
	 */
	private function shippedPhpFiles(): array {
		$root  = self::root();
		$files = [ $root . '/' . self::SLUG . '.php', $root . '/uninstall.php' ];

		$dirs = [ $root . '/app', $root . '/templates' ];
		foreach ( $dirs as $dir ) {
			if ( ! is_dir( $dir ) ) {
				continue;
			}
			$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir ) );
			foreach ( $it as $f ) {
				if ( $f->isFile() && 'php' === $f->getExtension() ) {
					$files[] = $f->getPathname();
				}
			}
		}

		return $files;
	}

	// ---------------------------------------------------------------- metadata

	/**
	 * Header Version and readme Stable tag must be identical.
	 */
	public function test_version_matches_stable_tag(): void {
		$this->assertSame(
			$this->header( 'Version' ),
			$this->readmeField( 'Stable tag' ),
			'Plugin header Version must equal readme.txt Stable tag.'
		);
	}

	/**
	 * Text Domain must equal the plugin slug, or translations never load.
	 */
	public function test_text_domain_matches_slug(): void {
		$this->assertSame( self::SLUG, $this->header( 'Text Domain' ) );
	}

	/**
	 * Requirements must agree between the header and the readme.
	 */
	public function test_requirements_agree(): void {
		$this->assertSame( $this->header( 'Requires at least' ), $this->readmeField( 'Requires at least' ) );
		$this->assertSame( $this->header( 'Requires PHP' ), $this->readmeField( 'Requires PHP' ) );
	}

	/**
	 * Tested-up-to values take major.minor only; a three-part value is a hard
	 * Plugin Check error (invalid_tested_upto_minor).
	 */
	public function test_tested_up_to_is_major_minor_only(): void {
		$this->assertMatchesRegularExpression( '/^\d+\.\d+$/', (string) $this->readmeField( 'Tested up to' ) );
		$this->assertMatchesRegularExpression( '/^\d+\.\d+$/', (string) $this->header( 'WC tested up to' ) );
	}

	/**
	 * Readme structure: title line, tag count, short description length.
	 */
	public function test_readme_structure(): void {
		$lines = explode( "\n", $this->readme() );
		$this->assertMatchesRegularExpression( '/^=== .+ ===$/', trim( $lines[0] ), 'First line must be === Plugin Name ===' );

		$tags = array_filter( array_map( 'trim', explode( ',', (string) $this->readmeField( 'Tags' ) ) ) );
		$this->assertGreaterThanOrEqual( 1, count( $tags ) );
		$this->assertLessThanOrEqual( 5, count( $tags ), 'WordPress.org allows at most 5 tags.' );

		// Short description is the first non-empty line after the header block.
		$body  = preg_split( '/^\s*$/m', $this->readme(), 3 );
		$short = trim( explode( "\n", trim( $body[1] ) )[0] );
		$this->assertNotSame( '', $short );
		$this->assertLessThanOrEqual( 150, strlen( $short ), "Short description must be <=150 chars, got " . strlen( $short ) );
	}

	/**
	 * A declared Screenshots section requires matching image files, or the
	 * directory listing renders broken placeholders.
	 *
	 * Screenshots are never part of the plugin package: WordPress.org serves
	 * them from the repository's top-level `assets/` directory, which is
	 * committed to SVN separately from `trunk/`. The release-asset staging
	 * directory therefore lives outside this repository, and its location is
	 * passed in via UPSELLBAY_WPORG_ASSETS. Without it there is nothing local
	 * to check, so the test reports why it could not run rather than passing
	 * silently.
	 */
	public function test_screenshots_section_has_matching_files(): void {
		$readme = $this->readme();
		if ( false === strpos( $readme, '== Screenshots ==' ) ) {
			$this->assertTrue( true, 'No screenshots declared.' );
			return;
		}

		$assets = (string) getenv( 'UPSELLBAY_WPORG_ASSETS' );
		if ( '' === $assets || ! is_dir( $assets ) ) {
			$this->markTestSkipped( 'Set UPSELLBAY_WPORG_ASSETS to the WordPress.org assets directory to verify screenshots.' );
		}

		preg_match_all( '/^\d+\.\s+.+$/m', substr( $readme, strpos( $readme, '== Screenshots ==' ) ), $m );
		$this->assertNotEmpty( $m[0], 'A Screenshots section must list at least one screenshot.' );

		foreach ( array_keys( $m[0] ) as $i ) {
			$n     = $i + 1;
			$found = glob( rtrim( $assets, '/' ) . "/screenshot-{$n}.{png,jpg,jpeg,gif}", GLOB_BRACE );
			$this->assertNotEmpty( $found, "readme declares screenshot {$n} but no screenshot-{$n}.* file exists in the WordPress.org assets directory." );
		}
	}

	// ------------------------------------------------------- claims vs. code

	/**
	 * The documented admin menu path must match the menu actually registered.
	 *
	 * The readme previously said "WooCommerce → Order Bumps" while the plugin
	 * registered "UpsellBay", sending every new user to a menu item that did
	 * not exist.
	 */
	public function test_documented_admin_menu_path_matches_registered_menu(): void {
		$registrar = self::file( 'app/Admin/AdminPageRegistrar.php' );

		$this->assertMatchesRegularExpression(
			"/'menu_title'\s*=>\s*__\(\s*'([^']+)'/",
			$registrar,
			'Could not locate the registered menu_title.'
		);
		preg_match( "/'menu_title'\s*=>\s*__\(\s*'([^']+)'/", $registrar, $m );
		$registered = $m[1];

		// Parent menu the submenu is attached to.
		$this->assertStringContainsString( "'woocommerce',", $registrar, 'Expected the page to be a WooCommerce submenu.' );

		preg_match_all( '/WooCommerce\s*(?:→|->|&rarr;|>)\s*([A-Za-z0-9 ]+)/u', $this->readme(), $paths );
		$this->assertNotEmpty( $paths[1], 'readme.txt should document the admin menu path.' );

		// The capture may run on into surrounding prose ("… and create your
		// first bump"), so require the documented path to *begin* with the
		// registered menu title rather than equal the whole trailing phrase.
		foreach ( $paths[1] as $documented ) {
			$documented = trim( $documented );
			$this->assertStringStartsWith(
				$registered,
				$documented,
				"readme documents 'WooCommerce → {$documented}' but the plugin registers '{$registered}'."
			);
		}
	}

	/**
	 * Every targeting rule the readme lists must be a real rule label, and the
	 * readme must list all of them.
	 *
	 * Two labels previously drifted: "Stock status is" (really "Offered product
	 * stock status is") and "Exclude if a product is already in the cart"
	 * (really "Exclude if cart contains product").
	 */
	public function test_documented_rule_labels_match_rule_definitions(): void {
		$documented = $this->bulletsUnder( 'Targeting Rules' );
		$this->assertNotEmpty( $documented, 'readme.txt should list the targeting rules.' );

		$config = ( new RuleDefinitions() )->admin_config();
		$actual = array_values( array_map( static fn ( array $r ): string => $r['label'], $config['rules'] ) );

		sort( $documented );
		sort( $actual );

		$this->assertSame(
			$actual,
			$documented,
			"readme.txt targeting rules must match RuleDefinitions labels exactly.\n"
			. 'Documented but not real: ' . implode( ', ', array_diff( $documented, $actual ) ) . "\n"
			. 'Real but undocumented: ' . implode( ', ', array_diff( $actual, $documented ) )
		);
	}

	/**
	 * Discount options named in the readme must be the ones the schema allows.
	 */
	public function test_documented_discount_count_matches_schema(): void {
		$types = ( new OfferSchema() )->discount_types();
		$this->assertCount(
			count( $types ),
			array_filter(
				[ 'no discount', 'fixed amount', 'percentage', 'fixed offer price' ],
				fn ( string $needle ): bool => false !== stripos( $this->readme(), $needle )
			),
			'readme.txt must describe every discount type in OfferSchema::discount_types().'
		);
	}

	/**
	 * The "up to N offers per placement" claim must match the settings UI cap.
	 */
	public function test_documented_offer_cap_matches_settings_ui(): void {
		$settings = self::file( 'app/Admin/Settings/SettingsPage.php' );
		$this->assertMatchesRegularExpression( '/max="(\d+)"/', $settings );
		preg_match( '/max="(\d+)"/', $settings, $m );
		$cap = (int) $m[1];

		$words = [ 1 => 'one', 2 => 'two', 3 => 'three', 4 => 'four', 5 => 'five' ];
		$this->assertStringContainsString(
			$words[ $cap ] ?? (string) $cap,
			strtolower( $this->readme() ),
			"Settings allow up to {$cap} offers per placement; readme.txt must say so."
		);
	}

	/**
	 * The readme claims no outbound requests. Prove it against shipped code.
	 */
	public function test_no_remote_requests_claim_holds(): void {
		$claims = [ 'no external or remote request', 'makes no outbound requests', 'does not connect to third-party services' ];
		$made   = array_filter( $claims, fn ( string $needle ): bool => false !== stripos( $this->readme(), $needle ) );
		if ( [] === $made ) {
			$this->markTestSkipped( 'readme no longer claims zero remote requests.' );
		}

		$offenders = [];
		foreach ( $this->shippedPhpFiles() as $path ) {
			$code = (string) file_get_contents( $path );
			if ( preg_match( '/\b(wp_remote_(get|post|request|head)|curl_init|fsockopen)\s*\(/', $code ) ) {
				$offenders[] = str_replace( self::root() . '/', '', $path );
			}
		}

		$this->assertSame( [], $offenders, 'readme claims no remote requests, but these files make them: ' . implode( ', ', $offenders ) );
	}

	/**
	 * The free plugin must not advertise or reference a paid tier.
	 *
	 * One exception since 1.0.3: the campaign sale line in DealPromo, shown only on the UpsellBay
	 * page during a WPAnchorBay sale (Forhad, 2026-11-15). Nothing else may name the paid tier.
	 */
	public function test_no_paid_tier_references(): void {
		$pattern = '/\b(upsellbay\s+pro|pro\s+version|premium|upgrade\s+to)\b/i';
		$allowed = [ 'app/Admin/DealPromo.php' ];

		$this->assertDoesNotMatchRegularExpression( $pattern, $this->readme(), 'readme.txt must not reference a paid tier.' );

		$offenders = [];
		foreach ( $this->shippedPhpFiles() as $path ) {
			if ( in_array( str_replace( self::root() . '/', '', $path ), $allowed, true ) ) {
				continue;
			}
			if ( preg_match( $pattern, (string) file_get_contents( $path ) ) ) {
				$offenders[] = str_replace( self::root() . '/', '', $path );
			}
		}

		$this->assertSame( [], $offenders, 'Shipped code must not reference a paid tier: ' . implode( ', ', $offenders ) );
	}

	/**
	 * One text domain everywhere, matching the slug.
	 *
	 * A single stray domain in a JS file silently dropped its string from the
	 * translation template.
	 */
	public function test_single_text_domain_across_php_and_js(): void {
		$offenders = [];

		foreach ( $this->shippedPhpFiles() as $path ) {
			preg_match_all( "/(?:__|_e|esc_html__|esc_attr__|esc_html_e|esc_attr_e|_n|_x)\(\s*[^)]*?['\"]([a-z0-9-]+)['\"]\s*\)/", (string) file_get_contents( $path ), $m );
			foreach ( array_unique( $m[1] ) as $domain ) {
				if ( self::SLUG !== $domain ) {
					$offenders[] = str_replace( self::root() . '/', '', $path ) . " => {$domain}";
				}
			}
		}

		$src = self::root() . '/src';
		if ( is_dir( $src ) ) {
			$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $src ) );
			foreach ( $it as $f ) {
				if ( ! $f->isFile() || 'js' !== $f->getExtension() ) {
					continue;
				}
				preg_match_all( '/__\(\s*(["\'])(?:\\\\.|(?!\1).)*\1\s*,\s*(["\'])([a-z0-9-]+)\2/', (string) file_get_contents( $f->getPathname() ), $m );
				foreach ( array_unique( $m[3] ) as $domain ) {
					if ( self::SLUG !== $domain ) {
						$offenders[] = str_replace( self::root() . '/', '', $f->getPathname() ) . " => {$domain}";
					}
				}
			}
		}

		$this->assertSame( [], $offenders, 'All translated strings must use the "' . self::SLUG . '" text domain: ' . implode( '; ', $offenders ) );
	}

	/**
	 * If the readme says uncompiled sources ship, they must actually ship —
	 * this is what satisfies the human-readable-source guideline.
	 */
	public function test_source_availability_claim_holds(): void {
		if ( false === stripos( $this->readme(), 'src/' ) ) {
			$this->markTestSkipped( 'readme makes no claim about shipping sources.' );
		}

		$this->assertDirectoryExists( self::root() . '/src', 'readme says src/ ships, so it must exist.' );

		$distignore = self::root() . '/.distignore';
		if ( is_file( $distignore ) ) {
			$this->assertDoesNotMatchRegularExpression(
				'/^src\/?$/m',
				(string) file_get_contents( $distignore ),
				'readme says src/ ships, but .distignore excludes it from the package.'
			);
		}
	}
}
