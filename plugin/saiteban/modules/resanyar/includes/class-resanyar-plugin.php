<?php
/**
 * Plugin bootstrap.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class.
 */
final class Resanyar_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Resanyar_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Sender manager.
	 *
	 * @var Resanyar_Manager
	 */
	public $manager;

	/**
	 * Bot core instance.
	 *
	 * @var Resanyar_Bot
	 */
	public $bot;

	/**
	 * Get the singleton instance.
	 *
	 * @return Resanyar_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	private function __construct() {
		$this->manager = new Resanyar_Manager();

		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'admin_init', array( 'Resanyar_Stats', 'maybe_install' ) );

		// Keep the settings cache fresh when the option is changed elsewhere.
		add_action( 'update_option_' . Resanyar_Settings::OPTION, array( 'Resanyar_Settings', 'flush_cache' ) );
		add_action( 'add_option_' . Resanyar_Settings::OPTION, array( 'Resanyar_Settings', 'flush_cache' ) );
		add_action( 'delete_option_' . Resanyar_Settings::OPTION, array( 'Resanyar_Settings', 'flush_cache' ) );

		// Automatic sending.
		add_action( 'transition_post_status', array( $this, 'on_transition_post_status' ), 20, 3 );
		add_action( 'post_updated', array( $this, 'on_post_updated' ), 20, 3 );
		add_action( Resanyar_Dispatcher::HOOK, array( 'Resanyar_Dispatcher', 'handle_event' ), 10, 2 );
		add_action( Resanyar_Dispatcher::RETRY_HOOK, array( 'Resanyar_Dispatcher', 'handle_retry' ), 10, 3 );

		// Bot webhook and modules (publish from messenger, comment management).
		$this->bot = new Resanyar_Bot();

		add_action( 'init', array( $this, 'maybe_upgrade' ), 5 );

		// Admin, AJAX and meta box.
		new Resanyar_Ajax();
		new Resanyar_Metabox();

		if ( is_admin() ) {
			new Resanyar_Admin();
		}

		if ( defined( 'RESANYAR_STANDALONE' ) ) {
			register_activation_hook( RESANYAR_FILE, array( 'Resanyar_Activator', 'activate' ) );
			register_deactivation_hook( RESANYAR_FILE, array( 'Resanyar_Activator', 'deactivate' ) );
		}
	}

	/**
	 * One-time migrations for updates from older versions.
	 *
	 * @return void
	 */
	public function maybe_upgrade() {
		$installed = (string) get_option( 'resanyar_version', '' );
		if ( version_compare( $installed, RESANYAR_VERSION, '>=' ) ) {
			return;
		}

		if ( version_compare( $installed, '1.8.0', '<' ) ) {
			$settings = Resanyar_Settings::all();
			if ( isset( $settings['bot'] ) && is_array( $settings['bot'] ) ) {
				// Older versions defaulted to "pending only", which silently
				// skipped comments that WordPress published immediately.
				if ( ! isset( $settings['bot']['comments_status'] ) || 'pending' === $settings['bot']['comments_status'] ) {
					$settings['bot']['comments_status'] = 'all';
					update_option( Resanyar_Settings::OPTION, $settings );
					Resanyar_Settings::flush_cache();
				}
			}
		}

		update_option( 'resanyar_version', RESANYAR_VERSION );
	}

	/**
	 * Load translations.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'resanyar', false, dirname( RESANYAR_BASENAME ) . '/languages' );
	}

	/**
	 * Schedule automatic sends when a post is first published.
	 *
	 * @param string  $new_status New post status.
	 * @param string  $old_status Old post status.
	 * @param WP_Post $post       Post object.
	 * @return void
	 */
	public function on_transition_post_status( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || 'publish' === $old_status ) {
			return;
		}

		if ( ! $post instanceof WP_Post || ! $this->is_supported_post( $post ) ) {
			return;
		}

		Resanyar_Dispatcher::schedule_post( $post->ID );
	}

	/**
	 * Schedule sends for platforms that have not sent the post yet when an
	 * already published post is edited (optional, enabled in settings).
	 *
	 * @param int     $post_id     Post ID.
	 * @param WP_Post $post_after  Post after update.
	 * @param WP_Post $post_before Post before update.
	 * @return void
	 */
	public function on_post_updated( $post_id, $post_after, $post_before ) {
		if ( ! Resanyar_Settings::get_general( 'send_on_update', 0 ) ) {
			return;
		}

		if ( ! $post_after instanceof WP_Post || ! $post_before instanceof WP_Post ) {
			return;
		}

		if ( 'publish' !== $post_after->post_status || 'publish' !== $post_before->post_status ) {
			return;
		}

		if ( ! $this->is_supported_post( $post_after ) ) {
			return;
		}

		if ( $post_after->post_content === $post_before->post_content && $post_after->post_title === $post_before->post_title ) {
			return;
		}

		Resanyar_Dispatcher::schedule_post( $post_id );
	}

	/**
	 * Whether a post should be handled by the plugin.
	 *
	 * @param WP_Post $post Post object.
	 * @return bool
	 */
	protected function is_supported_post( $post ) {
		if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
			return false;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return false;
		}

		return in_array( $post->post_type, Resanyar_Settings::post_types(), true );
	}
}
