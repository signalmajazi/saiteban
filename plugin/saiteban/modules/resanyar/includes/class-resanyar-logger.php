<?php
/**
 * Activity logger. Entries are stored in the database (never in a web-readable file)
 * and sensitive tokens are redacted before saving.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Logger.
 */
class Resanyar_Logger {

	const OPTION      = 'resanyar_logs';
	const MAX_ENTRIES = 300;

	/**
	 * Add an entry.
	 *
	 * Errors are always stored; other levels only when debug mode is enabled.
	 *
	 * @param string $level    info|warning|error.
	 * @param string $message  Message.
	 * @param string $platform Platform key.
	 * @return void
	 */
	public static function log( $level, $message, $platform = '' ) {
		if ( 'error' !== $level && ! Resanyar_Settings::get_general( 'debug_mode', 0 ) ) {
			return;
		}

		$entries = get_option( self::OPTION, array() );
		if ( ! is_array( $entries ) ) {
			$entries = array();
		}

		array_unshift(
			$entries,
			array(
				'time'     => time(),
				'level'    => sanitize_key( $level ),
				'platform' => sanitize_key( $platform ),
				'message'  => self::redact( $message ),
			)
		);

		$entries = array_slice( $entries, 0, self::MAX_ENTRIES );
		update_option( self::OPTION, $entries, false );
	}

	/**
	 * Log an info message.
	 *
	 * @param string $message  Message.
	 * @param string $platform Platform key.
	 * @return void
	 */
	public static function info( $message, $platform = '' ) {
		self::log( 'info', $message, $platform );
	}

	/**
	 * Log a warning.
	 *
	 * @param string $message  Message.
	 * @param string $platform Platform key.
	 * @return void
	 */
	public static function warning( $message, $platform = '' ) {
		self::log( 'warning', $message, $platform );
	}

	/**
	 * Log an error.
	 *
	 * @param string $message  Message.
	 * @param string $platform Platform key.
	 * @return void
	 */
	public static function error( $message, $platform = '' ) {
		self::log( 'error', $message, $platform );
	}

	/**
	 * Get all stored entries (newest first).
	 *
	 * @return array
	 */
	public static function all() {
		$entries = get_option( self::OPTION, array() );
		return is_array( $entries ) ? $entries : array();
	}

	/**
	 * Remove all entries.
	 *
	 * @return void
	 */
	public static function clear() {
		delete_option( self::OPTION );
	}

	/**
	 * Remove token-like values from a string.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	public static function redact( $text ) {
		$text = (string) $text;

		$patterns = array(
			'#/api/[A-Za-z0-9._\-]{6,}#'      => '/api/••••',
			'#/bot[0-9]+:[A-Za-z0-9_\-]{6,}#' => '/bot••••',
			'#/file/bot[^/\s]+/#i'            => '/file/bot••••/',
			'#/v3/[A-Za-z0-9._\-]{6,}#'       => '/v3/••••',
			'#([?&](?:token|access_token|api_key|secret)=)[^&\s]+#i' => '$1••••',
		);

		$text = preg_replace( array_keys( $patterns ), array_values( $patterns ), $text );

		return (string) $text;
	}

	/**
	 * Hide the token part of a URL for safe logging.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function safe_url( $url ) {
		$url  = (string) $url;
		$part = wp_parse_url( $url );
		if ( ! is_array( $part ) || empty( $part['host'] ) ) {
			return self::redact( $url );
		}

		$host = $part['host'];
		if ( ! empty( $part['port'] ) ) {
			$host .= ':' . $part['port'];
		}

		return $part['scheme'] . '://' . $host . '/…';
	}

	/**
	 * Human readable label for a level.
	 *
	 * @param string $level Level key.
	 * @return string
	 */
	public static function level_label( $level ) {
		$labels = array(
			'info'    => __( 'اطلاع', 'resanyar' ),
			'warning' => __( 'هشدار', 'resanyar' ),
			'error'   => __( 'خطا', 'resanyar' ),
		);

		return isset( $labels[ $level ] ) ? $labels[ $level ] : $level;
	}
}
