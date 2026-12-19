<?php
/**
 * Sender registry.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages registered platform senders.
 */
class Resanyar_Manager {

	/**
	 * Registered senders.
	 *
	 * @var array<string, Resanyar_Sender_Base>
	 */
	private $senders = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		$defaults = array(
			'Resanyar_Sender_Eitaa',
			'Resanyar_Sender_Bale',
			'Resanyar_Sender_Telegram',
			'Resanyar_Sender_Rubika',
			'Resanyar_Sender_Soroush',
			'Resanyar_Sender_Webhook',
		);

		foreach ( $defaults as $class_name ) {
			if ( class_exists( $class_name ) ) {
				$this->register( new $class_name() );
			}
		}

		/**
		 * Allow other plugins to register additional senders.
		 *
		 * @param Resanyar_Manager $manager Manager instance.
		 */
		do_action( 'resanyar_register_senders', $this );
	}

	/**
	 * Register a sender.
	 *
	 * @param Resanyar_Sender_Base $sender Sender instance.
	 * @return void
	 */
	public function register( Resanyar_Sender_Base $sender ) {
		$key = $sender->get_platform();
		if ( '' === $key ) {
			return;
		}
		$this->senders[ $key ] = $sender;
	}

	/**
	 * Get a sender by platform key.
	 *
	 * @param string $platform Platform key.
	 * @return Resanyar_Sender_Base|null
	 */
	public function get( $platform ) {
		return isset( $this->senders[ $platform ] ) ? $this->senders[ $platform ] : null;
	}

	/**
	 * All senders.
	 *
	 * @return array<string, Resanyar_Sender_Base>
	 */
	public function all() {
		return $this->senders;
	}

	/**
	 * Platform key => display name.
	 *
	 * @return array<string, string>
	 */
	public function names() {
		$names = array();
		foreach ( $this->senders as $key => $sender ) {
			$names[ $key ] = $sender->get_name();
		}
		return $names;
	}

	/**
	 * Platform key => display name for enabled platforms.
	 *
	 * @return array<string, string>
	 */
	public function enabled() {
		$enabled = array();
		foreach ( $this->senders as $key => $sender ) {
			if ( $sender->is_enabled() ) {
				$enabled[ $key ] = $sender->get_name();
			}
		}
		return $enabled;
	}

	/**
	 * Live status of every platform for one post.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public function post_status( $post_id ) {
		$status = array();

		foreach ( $this->senders as $key => $sender ) {
			$sent_time   = $sender->get_sent_time( $post_id );
			$error       = $sender->get_last_error( $post_id );
			$is_enabled  = $sender->is_enabled();
			$post_active = $sender->is_send_enabled_for_post( $post_id );
			$next        = Resanyar_Dispatcher::next_scheduled( $post_id, $key );

			if ( $sent_time ) {
				$state = 'sent';
				$label = __( 'ارسال شده', 'resanyar' );
				$note  = resanyar_time_ago( $sent_time );
			} elseif ( ! $is_enabled ) {
				$state = 'disabled';
				$label = __( 'غیرفعال', 'resanyar' );
				$note  = '';
			} elseif ( ! $post_active ) {
				$state = 'off';
				$label = __( 'خاموش برای این مطلب', 'resanyar' );
				$note  = '';
			} elseif ( $next ) {
				$state = 'queued';
				$label = __( 'در صف ارسال', 'resanyar' );
				$note  = sprintf(
					/* translators: %s: human readable time difference. */
					__( 'تا %s دیگر', 'resanyar' ),
					human_time_diff( time(), (int) $next )
				);
			} elseif ( $error ) {
				$state = 'error';
				$label = __( 'خطا در ارسال', 'resanyar' );
				$note  = $error;
			} else {
				$state = 'idle';
				$label = __( 'آماده ارسال', 'resanyar' );
				$note  = '';
			}

			$status[ $key ] = array(
				'state' => $state,
				'label' => $label,
				'note'  => $note,
				'name'  => $sender->get_name(),
			);
		}

		return $status;
	}
}
