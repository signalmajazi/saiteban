<?php
/**
 * Meta box and post list column.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post editing UI.
 */
class Resanyar_Metabox {

	const NONCE_ACTION = 'resanyar_save_metabox';
	const NONCE_FIELD  = 'resanyar_metabox_nonce';

	/**
	 * Register hooks.
	 */
	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'register' ) );
		add_action( 'save_post', array( $this, 'save' ), 10, 2 );

		foreach ( Resanyar_Settings::post_types() as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", array( $this, 'add_column' ) );
			add_action( "manage_{$post_type}_posts_custom_column", array( $this, 'render_column' ), 10, 2 );
		}
	}

	/**
	 * Register meta boxes for all supported post types.
	 *
	 * @return void
	 */
	public function register() {
		foreach ( Resanyar_Settings::post_types() as $post_type ) {
			add_meta_box(
				'resanyar_send_box',
				__( 'ارسال با پیام‌رسان‌ها', 'resanyar' ),
				array( $this, 'render' ),
				$post_type,
				'side',
				'high'
			);
		}
	}

	/**
	 * Render the meta box.
	 *
	 * @param WP_Post $post Post object.
	 * @return void
	 */
	public function render( $post ) {
		$manager   = Resanyar_Plugin::instance()->manager;
		$senders   = $manager->all();
		$status    = $manager->post_status( $post->ID );
		$can_send  = current_user_can( 'manage_options' );
		$platforms = $senders;

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		include RESANYAR_DIR . 'admin/views/metabox.php';
	}

	/**
	 * Save the per-post platform toggles.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @return void
	 */
	public function save( $post_id, $post ) {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$selected = isset( $_POST['resanyar_send'] ) && is_array( $_POST['resanyar_send'] ) ? wp_unslash( $_POST['resanyar_send'] ) : array();
		$changed  = false;

		foreach ( Resanyar_Plugin::instance()->manager->all() as $key => $sender ) {
			$value    = ( isset( $selected[ $key ] ) && '1' === (string) $selected[ $key ] ) ? '1' : '0';
			$previous = get_post_meta( $post_id, '_resanyar_send_' . $key, true );
			$previous = ( '' === $previous || false === $previous ) ? '1' : (string) $previous;
			if ( $previous !== $value ) {
				$changed = true;
			}
			update_post_meta( $post_id, '_resanyar_send_' . $key, $value );
		}

		$this->save_schedule( $post_id, $changed );
	}

	/**
	 * Save the optional custom send time of a post.
	 *
	 * The value is submitted from a datetime-local input in the site timezone.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	protected function save_schedule( $post_id, $platforms_changed = false ) {
		$raw = isset( $_POST['resanyar_schedule_at'] ) ? sanitize_text_field( wp_unslash( $_POST['resanyar_schedule_at'] ) ) : '';
		$raw = trim( $raw );

		$timestamp = 0;
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})(?::\d{2})?$/', $raw, $matches ) ) {
			// datetime-local submits "Y-m-d\TH:i"; normalize it for the parser.
			$parsed = resanyar_local_timestamp( $matches[1] . ' ' . $matches[2] . ':00' );
			if ( $parsed > time() ) {
				$timestamp = (int) $parsed;
			}
		}

		$previous = Resanyar_Dispatcher::get_schedule_time( $post_id );

		if ( $timestamp > 0 ) {
			update_post_meta( $post_id, Resanyar_Dispatcher::SCHEDULE_META, $timestamp );
		} else {
			delete_post_meta( $post_id, Resanyar_Dispatcher::SCHEDULE_META );
		}

		if ( ( $timestamp !== $previous || $platforms_changed ) && 'publish' === get_post_status( $post_id ) ) {
			Resanyar_Dispatcher::reschedule_post( $post_id );
		}
	}

	/**
	 * Add the status column to post lists.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public function add_column( $columns ) {
		$columns['resanyar_status'] = __( 'ارسال', 'resanyar' );
		return $columns;
	}

	/**
	 * Render the status column.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public function render_column( $column, $post_id ) {
		if ( 'resanyar_status' !== $column ) {
			return;
		}

		$manager = Resanyar_Plugin::instance()->manager;
		$status  = $manager->post_status( $post_id );

		echo '<span class="rsn-mini-list">';
		$latest_sent = 0;
		foreach ( $manager->all() as $key => $sender ) {
			$state = isset( $status[ $key ] ) ? $status[ $key ] : array(
				'state' => 'idle',
				'label' => '',
			);

			$sent_time = $sender->get_sent_time( $post_id );
			$tooltip   = $sender->get_name() . ': ' . $state['label'];
			if ( $sent_time ) {
				$latest_sent = max( $latest_sent, (int) $sent_time );
				$tooltip    .= ' — ' . resanyar_time_ago( $sent_time );
			}

			printf(
				'<span class="rsn-mini rsn-mini--%1$s" title="%2$s">%3$s</span>',
				esc_attr( $state['state'] ),
				esc_attr( $tooltip ),
				esc_html( $sender->get_monogram() )
			);
		}
		echo '</span>';

		if ( $latest_sent ) {
			echo '<span class="rsn-mini-time">' . esc_html( sprintf( /* translators: %s: relative time. */ __( 'ارسال: %s', 'resanyar' ), resanyar_time_ago( $latest_sent ) ) ) . '</span>';
		}
	}
}
