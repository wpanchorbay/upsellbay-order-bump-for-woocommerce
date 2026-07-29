<?php
/**
 * Unit tests for the repository's read guards.
 *
 * The read adapter decides which post IDs count as usable offers, and every
 * mutator and counter is gated behind it. Two guards live there, each closing a
 * defect found in review:
 *
 * - post_type: without it a caller-supplied ID could rename, trash, or write
 *   meta onto any post.
 * - post_status: without it the read path returned trashed offers that the
 *   render path already excludes, so a deleted offer stayed claimable through
 *   the public write endpoints — trashing changes post_status but leaves the
 *   `_ub_status` meta reading "active", which is all the cart validator checks.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Core\Constants;
use WPAnchorBay\UpsellBay\Data\OfferRepository;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferSchema;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferValidator;

/**
 * Test OfferRepository read/mutator guards against the real adapter.
 */
class OfferRepositoryGuardTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['upsellbay_test_posts'] = [];
	}

	protected function tearDown(): void {
		$GLOBALS['upsellbay_test_posts'] = [];
		parent::tearDown();
	}

	/**
	 * Register a fake post for the get_post() stub to return.
	 *
	 * @param int    $id     Post ID.
	 * @param string $type   Post type.
	 * @param string $status Post status.
	 */
	private function givenPost( int $id, string $type, string $status ): void {
		$GLOBALS['upsellbay_test_posts'][ $id ] = [
			'ID'          => $id,
			'post_type'   => $type,
			'post_status' => $status,
			'post_title'  => 'Fixture',
		];
	}

	/**
	 * Build a repository using the real WordPress read adapter.
	 */
	private function repository(): OfferRepository {
		return new OfferRepository( new OfferValidator( new OfferSchema() ) );
	}

	/**
	 * A published offer resolves normally.
	 */
	public function test_published_offer_resolves(): void {
		$this->givenPost( 101, Constants::OFFER_POST_TYPE, 'publish' );

		$this->assertNotNull( $this->repository()->get( 101 ) );
	}

	/**
	 * A trashed offer must not resolve — this is what kept deleted offers
	 * claimable through the public endpoints.
	 */
	public function test_trashed_offer_does_not_resolve(): void {
		$this->givenPost( 102, Constants::OFFER_POST_TYPE, 'trash' );

		$this->assertNull( $this->repository()->get( 102 ) );
	}

	/**
	 * A post of another type never resolves, whatever its status.
	 */
	public function test_other_post_types_never_resolve(): void {
		$this->givenPost( 103, 'page', 'publish' );
		$this->givenPost( 104, 'product', 'publish' );

		$this->assertNull( $this->repository()->get( 103 ) );
		$this->assertNull( $this->repository()->get( 104 ) );
	}

	/**
	 * An unknown ID resolves to nothing rather than erroring.
	 */
	public function test_unknown_id_resolves_to_null(): void {
		$this->assertNull( $this->repository()->get( 999 ) );
	}

	/**
	 * Counters refuse every ID the read guard rejects, so a public endpoint
	 * cannot turn them into an arbitrary postmeta write.
	 */
	public function test_counters_refuse_guarded_ids(): void {
		$repo = $this->repository();

		$this->givenPost( 201, 'page', 'publish' );
		$this->givenPost( 202, Constants::OFFER_POST_TYPE, 'trash' );

		$this->assertFalse( $repo->increment_counter( 201, 'dismissals' ), 'A page must not accept counter meta.' );
		$this->assertFalse( $repo->increment_counter( 202, 'dismissals' ), 'A trashed offer must not accept counter meta.' );
		$this->assertFalse( $repo->increment_counter( 0, 'dismissals' ) );
		$this->assertFalse( $repo->increment_counter( -5, 'dismissals' ) );
	}

	/**
	 * Mutators refuse the same IDs, so a mistyped or hostile ID cannot rename
	 * or trash somebody else's post.
	 */
	public function test_mutators_refuse_guarded_ids(): void {
		$repo = $this->repository();

		$this->givenPost( 301, 'page', 'publish' );

		$this->assertFalse( $repo->update( 301, [ 'title' => 'Hijacked', 'meta' => [] ] ) );
		$this->assertFalse( $repo->pause( 301 ) );
		$this->assertFalse( $repo->activate( 301 ) );
		$this->assertFalse( $repo->trash( 301 ) );
	}
}
