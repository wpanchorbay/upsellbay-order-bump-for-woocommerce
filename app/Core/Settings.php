<?php
/**
 * Normalized plugin settings.
 *
 * @package UpsellBay\Core
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * Reads, normalizes, and writes the single UpsellBay settings option.
 *
 * @since 1.0.0
 */
final class Settings {
	public const DEFAULT_ACCENT_COLOR = '#3858e9';

	/**
	 * Option reader callback.
	 *
	 * @since 1.0.0
	 *
	 * @var callable(): mixed
	 */
	private $reader;

	/**
	 * Option writer callback.
	 *
	 * @since 1.0.0
	 *
	 * @var callable(array<string, mixed>): bool
	 */
	private $writer;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param callable|null $reader Optional reader.
	 * @param callable|null $writer Optional writer.
	 */
	public function __construct( ?callable $reader = null, ?callable $writer = null ) {
		$this->reader = $reader ?? static function (): array {
			if ( function_exists( 'get_option' ) ) {
				$value = get_option( Constants::SETTINGS_OPTION, [] );
				return is_array( $value ) ? $value : [];
			}

			return [];
		};
		$this->writer = $writer ?? static function ( array $value ): bool {
			if ( function_exists( 'update_option' ) ) {
				return update_option( Constants::SETTINGS_OPTION, $value, false );
			}

			return true;
		};
	}

	/**
	 * Get normalized settings.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		$value = ( $this->reader )();
			return $this->normalize( is_array( $value ) ? $value : [] );
	}

	/**
	 * Seed default settings when the option does not exist.
	 *
	 * @since 1.0.0
	 */
	public function seed_defaults(): bool {
		return ( $this->writer )( $this->defaults() );
	}

	/**
	 * Get max display count for a placement.
	 *
	 * @since 1.0.0
	 *
	 * @param string $placement Placement key.
	 * @return int
	 */
	public function placement_max_display( string $placement ): int {
		$all     = $this->all();
		$default = $this->defaults()['placement_max_display'][ $placement ] ?? 1;

		return isset( $all['placement_max_display'][ $placement ] ) ? max( 1, (int) $all['placement_max_display'][ $placement ] ) : $default;
	}

	/**
	 * Update settings after normalization.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $value Raw settings.
	 */
	public function update( array $value ): bool {
		return ( $this->writer )( $this->normalize( $value ) );
	}

	/**
	 * Return defaults.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	public function defaults(): array {
		return [
			'enabled'               => true,
			'test_mode'             => false,
			'placements'            => [
				'checkout_bump' => true,
			],
			'placement_max_display' => [
				'checkout_bump' => 1,
			],
			'style_tokens'          => [
				'accent_color' => self::DEFAULT_ACCENT_COLOR,
				'button_style' => 'theme',
			],
			'cleanup_on_delete'     => false,
			'notice_dismissals'     => [],
			'wizard_completed'      => false,
			'wizard_completed_at'   => 0,
			'first_offer_id'        => 0,
		];
	}

	/**
	 * Normalize settings into a complete shape.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $value Raw settings.
	 * @return array<string, mixed>
	 */
	public function normalize( array $value ): array {
		$defaults = $this->defaults();
		$settings = array_replace_recursive( $defaults, $value );

		$settings['enabled']             = $this->to_bool( $settings['enabled'] );
		$settings['test_mode']           = $this->to_bool( $settings['test_mode'] );
		$settings['cleanup_on_delete']   = $this->to_bool( $settings['cleanup_on_delete'] );
		$settings['wizard_completed']    = $this->to_bool( $settings['wizard_completed'] );
		$settings['wizard_completed_at'] = max( 0, (int) $settings['wizard_completed_at'] );
		$settings['first_offer_id']      = max( 0, (int) $settings['first_offer_id'] );

		$placements = [];
		foreach ( $defaults['placements'] as $key => $default ) {
			$placements[ $key ] = $this->to_bool( $settings['placements'][ $key ] ?? $default );
		}
		$settings['placements'] = $placements;

		if ( ! is_array( $settings['placement_max_display'] ) ) {
			$settings['placement_max_display'] = [];
		}

		$max_display = [];
		foreach ( $defaults['placement_max_display'] as $key => $default ) {
			$val                 = isset( $settings['placement_max_display'][ $key ] ) ? (int) $settings['placement_max_display'][ $key ] : $default;
			$max_display[ $key ] = max( 1, $val );
		}
		$settings['placement_max_display'] = $max_display;

		if ( ! is_array( $settings['notice_dismissals'] ) ) {
			$settings['notice_dismissals'] = [];
		}

		return $settings;
	}

	/**
	 * Cast common checkbox values to booleans.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Raw value.
	 */
	private function to_bool( $value ): bool {
		return in_array( $value, [ true, 1, '1', 'yes', 'on' ], true );
	}
}
