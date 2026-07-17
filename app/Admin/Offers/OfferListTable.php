<?php
/**
 * Offer list table data adapter.
 *
 * @package UpsellBay\Admin\Offers
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Admin\Offers;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use WPAnchorBay\UpsellBay\Data\OfferRepository;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferService;

/**
 * Provides native list-table compatible offer rows and actions.
 *
 * @since 1.0.0
 */
final class OfferListTable {
	/**
	 * Offer repository.
	 *
	 * @since 1.0.0
	 *
	 * @var OfferRepository
	 */
	private OfferRepository $repository;

	/**
	 * Offer service.
	 *
	 * @since 1.0.0
	 *
	 * @var OfferService
	 */
	private OfferService $service;

	/**
	 * Total rows after filters and before pagination.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	private int $last_total_items = 0;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param OfferRepository $repository Offer repository.
	 * @param OfferService    $service    Offer service.
	 */
	public function __construct( OfferRepository $repository, OfferService $service ) {
		$this->repository = $repository;
		$this->service    = $service;
	}

	/**
	 * Return normalized rows for list-table rendering.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @return array<int, array<string, mixed>>
	 */
	public function rows( array $filters = [] ): array {
		$filters = $this->normalize_filters( $filters );
		$rows    = [];

		// Pre-compute context for preview links.
		$context = [];
		if ( function_exists( 'wc_get_checkout_url' ) ) {
			$context['checkout_url'] = wc_get_checkout_url();
		}
		if ( function_exists( 'wc_get_cart_url' ) ) {
			$context['cart_url'] = wc_get_cart_url();
		}
		if ( function_exists( 'wc_get_orders' ) ) {
			$latest_orders = wc_get_orders(
				[
					'limit'   => 1,
					'orderby' => 'date',
					'order'   => 'DESC',
					'status'  => [ 'wc-processing', 'wc-completed', 'wc-on-hold' ],
				]
			);
			if ( is_array( $latest_orders ) && [] !== $latest_orders && is_callable( [ $latest_orders[0], 'get_checkout_order_received_url' ] ) ) {
				$context['order_received_url'] = $latest_orders[0]->get_checkout_order_received_url();
			}
		}

		$preview_builder = new \WPAnchorBay\UpsellBay\Admin\PreviewLinks();

		foreach ( $this->repository->query( $filters ) as $offer ) {
			$meta      = is_array( $offer['meta'] ?? null ) ? $offer['meta'] : [];
			$placement = (string) ( $meta['_ub_offer_type'] ?? '' );
			$status    = (string) ( $meta['_ub_status'] ?? '' );

			if ( '' !== $filters['placement'] && $placement !== $filters['placement'] ) {
				continue;
			}

			if ( '' !== $filters['status'] && $status !== $filters['status'] ) {
				continue;
			}

			$id = (int) ( $offer['id'] ?? $offer['ID'] ?? 0 );

			$preview = $preview_builder->for_offer( $offer, $context );

			$rows[] = [
				'id'          => $id,
				'title'       => (string) ( $offer['title'] ?? $offer['post_title'] ?? '' ),
				'placement'   => $placement,
				'status'      => $status,
				'priority'    => (int) ( $meta['_ub_priority'] ?? 0 ),
				'views'       => $this->repository->get_counter( $id, 'views' ),
				'accepts'     => $this->repository->get_counter( $id, 'accepts' ),
				'preview_url' => $preview['available'] ? $preview['url'] : '',
				'preview_msg' => $preview['message'],
			];
		}

		$rows = $this->apply_search_filter( $rows, $filters['search'] );
		$rows = $this->sort_rows( $rows, $filters['orderby'], $filters['order'] );

		$this->last_total_items = count( $rows );

		if ( $filters['per_page'] > 0 ) {
			return array_slice( $rows, ( $filters['paged'] - 1 ) * $filters['per_page'], $filters['per_page'] );
		}

		return $rows;
	}

	/**
	 * Return the filtered row count from the last rows call.
	 *
	 * @since 1.0.0
	 */
	public function last_total_items(): int {
		return $this->last_total_items;
	}

	/**
	 * Return overview data for the offers tab.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, int>
	 */
	public function overview_data(): array {
		$offers = $this->repository->query(
			[
				'limit' => -1,
			]
		);

		$summary = [
			'total_offers'      => 0,
			'active_offers'     => 0,
			'paused_offers'     => 0,
			'draft_offers'      => 0,
			'conflicted_offers' => 0,
		];

		foreach ( $offers as $offer ) {
			++$summary['total_offers'];

			$meta   = is_array( $offer['meta'] ?? null ) ? $offer['meta'] : [];
			$status = (string) ( $meta['_ub_status'] ?? 'draft' );

			if ( in_array( $status, [ 'active', 'paused', 'draft' ], true ) ) {
				++$summary[ $status . '_offers' ];
			}
		}

		return $summary;
	}

	/**
	 * Return sortable table columns.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, string>
	 */
	public function sortable_columns(): array {
		return [ 'title', 'placement', 'status', 'priority', 'views', 'accepts' ];
	}

	/**
	 * Return supported bulk actions.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, string>
	 */
	public function bulk_actions(): array {
		return [ 'pause', 'duplicate', 'trash' ];
	}

	/**
	 * Handle a nonce/capability-checked row action.
	 *
	 * @since 1.0.0
	 *
	 * @param string $action   Action.
	 * @param int    $offer_id Offer ID.
	 */
	public function handle_row_action( string $action, int $offer_id ): bool {
		if ( $offer_id < 1 ) {
			return false;
		}

		if ( 'pause' === $action ) {
			return $this->service->pause( $offer_id );
		}

		if ( 'duplicate' === $action ) {
			return $this->service->duplicate( $offer_id ) > 0;
		}

		if ( 'trash' === $action || 'delete' === $action ) {
			return $this->service->delete( $offer_id );
		}

		return false;
	}

	/**
	 * Normalize supported table controls.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $filters Raw filters.
	 * @return array{placement: string, status: string, search: string, orderby: string, order: string, paged: int, per_page: int}
	 */
	private function normalize_filters( array $filters ): array {
		$allowed_orderby = $this->sortable_columns();
		$orderby         = (string) ( $filters['orderby'] ?? 'priority' );
		$order           = strtolower( (string) ( $filters['order'] ?? 'asc' ) );

		return [
			'placement' => $this->sanitize_key( (string) ( $filters['placement'] ?? '' ) ),
			'status'    => $this->sanitize_key( (string) ( $filters['status'] ?? '' ) ),
			'search'    => strtolower( trim( (string) ( $filters['search'] ?? $filters['s'] ?? '' ) ) ),
			'orderby'   => in_array( $orderby, $allowed_orderby, true ) ? $orderby : 'priority',
			'order'     => 'desc' === $order ? 'desc' : 'asc',
			'paged'     => max( 1, (int) ( $filters['paged'] ?? 1 ) ),
			'per_page'  => max( 0, (int) ( $filters['per_page'] ?? 0 ) ),
		];
	}

	/**
	 * Apply a simple merchant-facing search across visible row fields.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $rows    Rows.
	 * @param string                           $search  Search term.
	 * @return array<int, array<string, mixed>>
	 */
	private function apply_search_filter( array $rows, string $search ): array {
		if ( '' === $search ) {
			return $rows;
		}

		return array_values(
			array_filter(
				$rows,
				static function ( array $row ) use ( $search ): bool {
					$haystack = strtolower( implode( ' ', [ $row['title'], $row['placement'], $row['status'] ] ) );
					return str_contains( $haystack, $search );
				}
			)
		);
	}

	/**
	 * Sort list-table rows.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $rows     Rows.
	 * @param string                           $orderby  Column key.
	 * @param string                           $order    Sort direction.
	 * @return array<int, array<string, mixed>>
	 */
	private function sort_rows( array $rows, string $orderby, string $order ): array {
		usort(
			$rows,
			static function ( array $a, array $b ) use ( $orderby, $order ): int {
				$a_value = $a[ $orderby ] ?? '';
				$b_value = $b[ $orderby ] ?? '';

				if ( in_array( $orderby, [ 'priority', 'views', 'accepts' ], true ) ) {
					$result = (float) $a_value <=> (float) $b_value;
				} else {
					$result = strnatcasecmp( (string) $a_value, (string) $b_value );
				}

				return 'desc' === $order ? -$result : $result;
			}
		);

		return $rows;
	}

	/**
	 * Sanitize a table-control key.
	 *
	 * @since 1.0.0
	 *
	 * @param string $value Raw value.
	 */
	private function sanitize_key( string $value ): string {
		if ( function_exists( 'sanitize_key' ) ) {
			return sanitize_key( $value );
		}

		return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', $value ) ?? '' );
	}
}
