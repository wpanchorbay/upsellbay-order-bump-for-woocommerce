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

		return isset( $all['placement_max_display'][ $placement ] )
			? max( 1, (int) $all['placement_max_display'][ $placement ] )
			: $default;
	}

	/**
	 * Return whether a placement may act for the current request.
	 *
	 * Single source of truth for the merchant's three master switches. Both the
	 * render path and the public REST write path must consult this: gating only
	 * the render path would let a shopper accept an offer the merchant has
	 * already switched off, since the offer post itself is still `active`.
	 *
	 * @since 1.0.0
	 *
	 * @param string $placement Placement key.
	 */
	public function placement_available( string $placement ): bool {
		$settings = $this->all();

		if ( true !== ( $settings['enabled'] ?? true ) ) {
			return false;
		}

		if ( false === ( $settings['placements'][ $placement ] ?? true ) ) {
			return false;
		}

		if ( true === ( $settings['test_mode'] ?? false ) ) {
			return function_exists( 'current_user_can' )
				// phpcs:ignore WordPress.WP.Capabilities.Unknown
				&& current_user_can( 'manage_woocommerce' );
		}

		return true;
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
		$defaults = [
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
			'wizard_completed'      => false,
		];

		/**
		 * Filter the settings defaults so an add-on can contribute its own keys.
		 *
		 * The normalize() pass rebuilds `placements` and `placement_max_display`
		 * strictly from these defaults, so a key missing here is pruned from the
		 * shared option every time the merchant saves the host's settings. An
		 * add-on registering an extra placement must add it here to survive.
		 *
		 * The host's own keys are re-applied afterwards, so a callback can add
		 * to the defaults but never remove or retype what this plugin needs.
		 *
		 * @since 1.0.1
		 *
		 * @param array<string, mixed> $defaults Settings defaults.
		 */
		$filtered = Hooks::filter( 'settings_defaults', $defaults );
		if ( ! is_array( $filtered ) ) {
			return $defaults;
		}

		$filtered['placements']            = array_merge(
			is_array( $filtered['placements'] ?? null ) ? $filtered['placements'] : [],
			$defaults['placements']
		);
		$filtered['placement_max_display'] = array_merge(
			is_array( $filtered['placement_max_display'] ?? null ) ? $filtered['placement_max_display'] : [],
			$defaults['placement_max_display']
		);

		return array_merge( $defaults, $filtered );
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

		$settings['enabled']           = $this->to_bool( $settings['enabled'] );
		$settings['test_mode']         = $this->to_bool( $settings['test_mode'] );
		$settings['cleanup_on_delete'] = $this->to_bool( $settings['cleanup_on_delete'] );
		$settings['wizard_completed']  = $this->to_bool( $settings['wizard_completed'] );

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
			$val                 = isset( $settings['placement_max_display'][ $key ] )
				? (int) $settings['placement_max_display'][ $key ]
				: $default;
			$max_display[ $key ] = max( 1, $val );
		}
		$settings['placement_max_display'] = $max_display;

		// Style tokens are emitted into an inline <style> block, so they are
		// re-validated here rather than trusting whatever wrote the option
		// (WP-CLI, a migration, or an extension saving through the settings hook).
		$tokens       = is_array( $settings['style_tokens'] ?? null ) ? $settings['style_tokens'] : [];
		$accent       = isset( $tokens['accent_color'] )
			? (string) $tokens['accent_color']
			: self::DEFAULT_ACCENT_COLOR;
		$accent_valid = function_exists( 'sanitize_hex_color' )
			? sanitize_hex_color( $accent )
			: ( preg_match( '/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $accent ) ? $accent : null );
		$button_style = isset( $tokens['button_style'] ) ? (string) $tokens['button_style'] : 'theme';

		$settings['style_tokens'] = [
			'accent_color' => ( is_string( $accent_valid ) && '' !== $accent_valid )
				? $accent_valid
				: self::DEFAULT_ACCENT_COLOR,
			'button_style' => in_array( $button_style, [ 'theme', 'outline' ], true ) ? $button_style : 'theme',
		];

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
