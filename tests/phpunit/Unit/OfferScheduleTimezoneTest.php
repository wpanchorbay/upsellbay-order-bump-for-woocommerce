<?php
/**
 * Unit tests for offer schedule handling.
 *
 * Two defects shipped in 1.0.0 met here, both in a feature the readme sells
 * ("Scheduled Promotions"):
 *
 * - Schedule boundaries were parsed with a bare strtotime(). WordPress pins
 *   PHP's default timezone to UTC, so the wall-clock time the merchant typed
 *   was read as UTC and every boundary moved by the store's offset.
 * - The stored `Y-m-d H:i:s` value was echoed straight into an
 *   `<input type="datetime-local">`, which only accepts `Y-m-d\TH:i`. Browsers
 *   discard anything else, so the field rendered blank on re-edit and the next
 *   save wrote the empty value back, silently clearing the schedule.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferPrioritizer;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferSchema;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferValidator;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleEvaluator;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleParser;

/**
 * Test schedule parsing, storage, and evaluation against the store timezone.
 */
class OfferScheduleTimezoneTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['upsellbay_test_timezone'] = 'Asia/Dhaka';
	}

	protected function tearDown(): void {
		$GLOBALS['upsellbay_test_timezone'] = 'UTC';
		parent::tearDown();
	}

	/**
	 * Build a scheduled offer for the prioritizer.
	 *
	 * @param string $start Start value.
	 * @param string $end   End value.
	 * @return array<string, mixed>
	 */
	private function scheduled_offer( string $start, string $end ): array {
		return [
			'id'   => 7,
			'meta' => [
				'_ub_offer_type'       => OfferSchema::TYPE_CHECKOUT_BUMP,
				'_ub_status'           => 'active',
				'_ub_offer_product_id' => 42,
				'_ub_rules'            => [],
				'_ub_rules_match'      => 'all',
				'_ub_hide_if_in_cart'  => false,
				'_ub_start_at'         => $start,
				'_ub_end_at'           => $end,
			],
		];
	}

	/**
	 * Evaluate an offer at a fixed moment.
	 *
	 * @param array<string, mixed> $offer Offer.
	 * @param int                  $now   Clock value.
	 * @return array<string, mixed>
	 */
	private function evaluate_at( array $offer, int $now ): array {
		$prioritizer = new OfferPrioritizer(
			new RuleEvaluator( new RuleParser() ),
			static fn (): bool => true,
			static fn (): int => $now
		);

		return $prioritizer->evaluate( $offer, OfferSchema::TYPE_CHECKOUT_BUMP, [] );
	}

	/**
	 * A promotion ending at 23:59 store time must still be live at 22:00 store
	 * time. Read as UTC on a UTC+6 store, that boundary lands at 17:59 store
	 * time and the offer disappears six hours early.
	 */
	public function test_end_boundary_uses_store_timezone_not_utc(): void {
		$offer = $this->scheduled_offer( '2026-09-01 00:00:00', '2026-09-01 23:59:00' );

		// 2026-09-01 22:00 in Asia/Dhaka.
		$now = ( new \DateTimeImmutable( '2026-09-01 22:00:00', new \DateTimeZone( 'Asia/Dhaka' ) ) )->getTimestamp();

		$result = $this->evaluate_at( $offer, $now );

		$this->assertTrue( $result['eligible'], 'A promotion ending at 23:59 store time must still run at 22:00 store time.' );
		$this->assertNotContains( 'expired', $result['reasons'] );
	}

	/**
	 * The mirror case: an offer starting at 09:00 store time must not be live
	 * at 08:00 store time.
	 */
	public function test_start_boundary_uses_store_timezone_not_utc(): void {
		$offer = $this->scheduled_offer( '2026-09-01 09:00:00', '2026-09-30 23:59:00' );

		$before = ( new \DateTimeImmutable( '2026-09-01 08:00:00', new \DateTimeZone( 'Asia/Dhaka' ) ) )->getTimestamp();
		$after  = ( new \DateTimeImmutable( '2026-09-01 09:30:00', new \DateTimeZone( 'Asia/Dhaka' ) ) )->getTimestamp();

		$early = $this->evaluate_at( $offer, $before );
		$this->assertFalse( $early['eligible'] );
		$this->assertContains( 'not_started', $early['reasons'] );

		// Read as UTC on a UTC+6 store this is still six hours short of the
		// start, so the offer stays hidden through its own first morning.
		$live = $this->evaluate_at( $offer, $after );
		$this->assertTrue( $live['eligible'], 'A promotion starting at 09:00 store time must run at 09:30 store time.' );
		$this->assertNotContains( 'not_started', $live['reasons'] );
	}

	/**
	 * Past the end boundary the offer must still expire.
	 */
	public function test_offer_expires_after_the_end_boundary(): void {
		$offer = $this->scheduled_offer( '2026-09-01 00:00:00', '2026-09-01 23:59:00' );

		$now = ( new \DateTimeImmutable( '2026-09-02 00:30:00', new \DateTimeZone( 'Asia/Dhaka' ) ) )->getTimestamp();

		$result = $this->evaluate_at( $offer, $now );

		$this->assertFalse( $result['eligible'] );
		$this->assertContains( 'expired', $result['reasons'] );
	}

	/**
	 * Storage keeps the wall-clock time the merchant typed. Anything else would
	 * shift the value shown back to them in the editor.
	 */
	public function test_normalize_preserves_the_entered_wall_clock(): void {
		$validator = new OfferValidator( new OfferSchema() );

		$meta = $validator->normalize(
			[
				'_ub_offer_type' => OfferSchema::TYPE_CHECKOUT_BUMP,
				'_ub_start_at'   => '2026-09-01T09:00',
				'_ub_end_at'     => '2026-09-30T23:59',
			]
		);

		$this->assertSame( '2026-09-01 09:00:00', $meta['_ub_start_at'] );
		$this->assertSame( '2026-09-30 23:59:00', $meta['_ub_end_at'] );
	}

	/**
	 * An unparseable schedule value clears rather than resolving to "now".
	 */
	public function test_unparseable_schedule_value_becomes_null(): void {
		$validator = new OfferValidator( new OfferSchema() );

		$meta = $validator->normalize(
			[
				'_ub_offer_type' => OfferSchema::TYPE_CHECKOUT_BUMP,
				'_ub_start_at'   => 'not a date',
			]
		);

		$this->assertNull( $meta['_ub_start_at'] );
	}

	/**
	 * What normalize() stores must survive a round trip back into the editor's
	 * datetime-local input, or the schedule is silently lost on the next save.
	 */
	public function test_stored_value_round_trips_into_a_datetime_local_input(): void {
		$validator = new OfferValidator( new OfferSchema() );

		$meta = $validator->normalize(
			[
				'_ub_offer_type' => OfferSchema::TYPE_CHECKOUT_BUMP,
				'_ub_start_at'   => '2026-09-01T09:00',
			]
		);

		$input_value = substr( str_replace( ' ', 'T', (string) $meta['_ub_start_at'] ), 0, 16 );

		$this->assertMatchesRegularExpression(
			'/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/',
			$input_value,
			'A datetime-local input discards any value that is not Y-m-d\TH:i.'
		);
		$this->assertSame( '2026-09-01T09:00', $input_value );
	}

	/**
	 * Pin the editor to the formatting helper. Echoing the raw stored value into
	 * the input is the exact defect this release fixes, and no linter reads HTML
	 * built by string concatenation.
	 */
	public function test_offer_editor_formats_schedule_values_for_the_input(): void {
		$source = (string) file_get_contents( dirname( __DIR__, 3 ) . '/app/Admin/Offers/OfferEditPage.php' );

		$this->assertStringContainsString(
			'type="datetime-local"',
			$source,
			'The schedule fields are expected to render as datetime-local inputs.'
		);
		$this->assertStringContainsString(
			'$this->datetime_local_value(',
			$source,
			'Schedule values must be formatted for the input, not echoed raw.'
		);
	}
}
