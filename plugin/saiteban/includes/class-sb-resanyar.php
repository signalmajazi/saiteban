<?php
/**
 * Resanyar module bridge.
 *
 * Loads the bundled Resanyar (رسانیار) module inside Siteban so its senders,
 * template engine, stats, logs and messenger bot work without a separate
 * plugin. When the standalone Resanyar plugin is already active, the existing
 * classes are reused instead of loading the bundled copy twice.
 *
 * @package Siteban
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resanyar loader and lifecycle hooks.
 */
class SB_Resanyar {

	const VERSION = '1.8.2';

	/**
	 * Register Resanyar with WordPress.
	 *
	 * @return void
	 */
	public static function init() {
		$already_loaded = class_exists( 'Resanyar_Plugin', false ) || function_exists( 'resanyar_local_timestamp' );

		if ( ! $already_loaded ) {
			if ( ! defined( 'RESANYAR_VERSION' ) ) {
				define( 'RESANYAR_VERSION', self::VERSION );
			}
			if ( ! defined( 'RESANYAR_FILE' ) ) {
				define( 'RESANYAR_FILE', SAITEBAN_DIR . 'modules/resanyar/resanyar.php' );
			}
			if ( ! defined( 'RESANYAR_DIR' ) ) {
				define( 'RESANYAR_DIR', SAITEBAN_DIR . 'modules/resanyar/' );
			}
			if ( ! defined( 'RESANYAR_URL' ) ) {
				define( 'RESANYAR_URL', SAITEBAN_URL . 'modules/resanyar/' );
			}
			if ( ! defined( 'RESANYAR_BASENAME' ) ) {
				define( 'RESANYAR_BASENAME', 'saiteban/modules/resanyar/resanyar.php' );
			}

			spl_autoload_register( array( __CLASS__, 'autoload' ) );
			require_once RESANYAR_DIR . 'includes/helpers.php';
		}

		if ( ! class_exists( 'Resanyar_Plugin', false ) ) {
			self::autoload( 'Resanyar_Plugin' );
		}

		if ( class_exists( 'Resanyar_Plugin' ) ) {
			Resanyar_Plugin::instance();
		}
	}

	/**
	 * Autoload Resanyar classes from the bundled module directory.
	 *
	 * @param string $class_name Class name.
	 * @return void
	 */
	public static function autoload( $class_name ) {
		if ( 0 !== strpos( $class_name, 'Resanyar_' ) || class_exists( $class_name, false ) ) {
			return;
		}

		if ( ! defined( 'RESANYAR_DIR' ) ) {
			return;
		}

		$slug = strtolower( str_replace( '_', '-', $class_name ) );
		$file = 'class-' . $slug . '.php';

		$directories = array(
			RESANYAR_DIR . 'includes/',
			RESANYAR_DIR . 'includes/senders/',
			RESANYAR_DIR . 'includes/bot/',
			RESANYAR_DIR . 'includes/modules/',
			RESANYAR_DIR . 'admin/',
		);

		foreach ( $directories as $directory ) {
			if ( file_exists( $directory . $file ) ) {
				require_once $directory . $file;
				return;
			}
		}
	}

	/**
	 * Run Resanyar activation routines (called by SB_Install).
	 *
	 * @return void
	 */
	public static function activate() {
		if ( class_exists( 'Resanyar_Activator' ) ) {
			Resanyar_Activator::activate();
		}
	}

	/**
	 * Run Resanyar deactivation routines (called by SB_Install).
	 *
	 * @return void
	 */
	public static function deactivate() {
		if ( class_exists( 'Resanyar_Activator' ) ) {
			Resanyar_Activator::deactivate();
		}
	}

	/**
	 * Make sure the Resanyar tables exist after an update.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( class_exists( 'Resanyar_Stats' ) && is_callable( array( 'Resanyar_Stats', 'maybe_install' ) ) ) {
			Resanyar_Stats::maybe_install();
		}
	}

	/**
	 * Whether the bundled module is the active Resanyar implementation.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return class_exists( 'Resanyar_Settings' ) && class_exists( 'Resanyar_Manager' );
	}
}
