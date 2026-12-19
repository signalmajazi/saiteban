<?php
/**
 * Activation and deactivation routines.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lifecycle handler.
 */
class Resanyar_Activator {

	/**
	 * Plugin activation.
	 *
	 * @return void
	 */
	public static function activate() {
		Resanyar_Stats::install();
	}

	/**
	 * Plugin deactivation.
	 *
	 * @return void
	 */
	public static function deactivate() {
		Resanyar_Dispatcher::clear();
	}
}
