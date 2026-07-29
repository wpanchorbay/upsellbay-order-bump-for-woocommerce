<?php
/**
 * Request-boundary sanitization helpers.
 *
 * @package UpsellBay\Core
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sanitizes superglobal payloads before they travel through the plugin.
 *
 * Admin screens hand a request array to their handlers, and those handlers
 * expose it to extension hooks. Sanitizing only where each field is finally
 * read leaves the raw array in circulation, so everything is cleaned here at
 * the point of entry and narrowed again by each field's own validator.
 *
 * @since 1.0.0
 */
final class Request {

	/**
	 * Recursively sanitize a request payload.
	 *
	 * Scalars become plain text by default. Two exceptions keep their meaning:
	 * keys listed in $rich_keys may carry the limited HTML `wp_kses_post()`
	 * allows, and keys listed in $json_keys hold encoded structures that are
	 * decoded, sanitized member by member, and re-encoded — plain-text
	 * sanitization would corrupt them.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string|int, mixed> $data      Raw (already unslashed) request data.
	 * @param array<int, string>       $rich_keys Keys permitted to contain limited HTML.
	 * @param array<int, string>       $json_keys Keys holding a JSON-encoded structure.
	 * @return array<string|int, mixed>
	 */
	public static function sanitize( array $data, array $rich_keys = [], array $json_keys = [] ): array {
		$clean = [];

		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				$clean[ $key ] = self::sanitize( $value, $rich_keys, $json_keys );
				continue;
			}

			if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
				$clean[ $key ] = $value;
				continue;
			}

			if ( null === $value ) {
				$clean[ $key ] = '';
				continue;
			}

			$string = (string) $value;

			if ( is_string( $key ) && in_array( $key, $json_keys, true ) ) {
				$clean[ $key ] = self::sanitize_json_string( $string );
				continue;
			}

			if ( is_string( $key ) && in_array( $key, $rich_keys, true ) ) {
				$clean[ $key ] = function_exists( 'wp_kses_post' ) ? wp_kses_post( $string ) : wp_strip_all_tags( $string );
				continue;
			}

			$clean[ $key ] = sanitize_text_field( $string );
		}

		return $clean;
	}

	/**
	 * Sanitize a nonce value taken from a request payload.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string|int, mixed> $data Request data.
	 * @param string                   $key  Nonce field name.
	 */
	public static function nonce( array $data, string $key = 'nonce' ): string {
		return isset( $data[ $key ] ) && is_scalar( $data[ $key ] )
			? sanitize_text_field( (string) $data[ $key ] )
			: '';
	}

	/**
	 * Sanitize a JSON-encoded string without destroying its structure.
	 *
	 * Anything that does not decode to an array is treated as untrusted text
	 * and reduced to an empty structure, so a malformed payload can never pass
	 * through unsanitized.
	 *
	 * @param string $value Raw JSON string.
	 */
	private static function sanitize_json_string( string $value ): string {
		if ( '' === trim( $value ) ) {
			return '';
		}

		$decoded = json_decode( $value, true );

		if ( ! is_array( $decoded ) ) {
			return '';
		}

		$clean = self::sanitize( $decoded );

		return function_exists( 'wp_json_encode' ) ? (string) wp_json_encode( $clean ) : (string) wp_json_encode( $clean );
	}
}
