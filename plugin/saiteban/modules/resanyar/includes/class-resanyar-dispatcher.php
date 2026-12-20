<?php
/**
 * Scheduling and delivery dispatcher.
 *
 * Uses WP-Cron single events for automatic sends and direct calls for manual
 * or test sends. No public/unauthenticated endpoint is exposed.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dispatcher.
 */
class Resanyar_Dispatcher {

	const HOOK       = 'resanyar_send_event';
	const RETRY_HOOK = 'resanyar_retry_event';

	/**
	 * Meta key holding the optional custom send time (Unix timestamp).
	 */
	const SCHEDULE_META = '_resanyar_schedule_at';

	/**
	 * Maximum automatic retry attempts considered when looking up events.
	 */
	const MAX_LOOKUP_ATTEMPTS = 10;

	/**
	 * Custom send time configured for a post, when it is still in the future.
	 *
	 * @param int $post_id Post ID.
	 * @return int Unix timestamp or 0 when no future time is set.
	 */
	public static function get_schedule_time( $post_id ) {
		$value = (int) get_post_meta( absint( $post_id ), self::SCHEDULE_META, true );
		return ( $value > time() ) ? $value : 0;
	}

	/**
	 * Timestamp of the next pending send or retry event for a post/platform.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $platform Platform key.
	 * @return int Unix timestamp or 0.
	 */
	public static function next_scheduled( $post_id, $platform ) {
		$post_id = absint( $post_id );
		$next    = (int) wp_next_scheduled( self::HOOK, array( $post_id, $platform ) );

		for ( $attempt = 1; $attempt <= self::MAX_LOOKUP_ATTEMPTS; $attempt++ ) {
			$retry = (int) wp_next_scheduled( self::RETRY_HOOK, array( $post_id, $platform, $attempt ) );
			if ( $retry > 0 && ( 0 === $next || $retry < $next ) ) {
				$next = $retry;
			}
		}

		return $next;
	}

	/**
	 * Schedule sends for a post on every applicable enabled platform.
	 *
	 * @param int $post_id Post ID.
	 * @return int Number of scheduled/platform sends.
	 */
	public static function schedule_post( $post_id ) {
		$post_id       = absint( $post_id );
		$manager       = Resanyar_Plugin::instance()->manager;
		$count         = 0;
		$due_now       = false;
		$custom_time   = self::get_schedule_time( $post_id );

		// فقط مطلب منتشرشده ارسال می‌شود؛ مطلب زمان‌بندی‌شدهٔ وردپرس هنگام
		// انتشار (transition_post_status) دوباره اینجا زمان‌بندی می‌شود.
		if ( 'publish' !== get_post_status( $post_id ) ) {
			return 0;
		}

		foreach ( $manager->all() as $key => $sender ) {
			if ( ! $sender->is_enabled() ) {
				continue;
			}

			if ( ! $sender->is_send_enabled_for_post( $post_id ) ) {
				continue;
			}

			if ( $sender->is_already_sent( $post_id ) ) {
				continue;
			}

			if ( self::next_scheduled( $post_id, $key ) > 0 ) {
				continue;
			}

			$delay = $sender->get_delay();
			$when  = $custom_time > 0 ? $custom_time : time() + $delay;

			$scheduled = wp_schedule_single_event( $when, self::HOOK, array( $post_id, $key ) );
			if ( false === $scheduled || is_wp_error( $scheduled ) ) {
				Resanyar_Logger::warning(
					sprintf(
						/* translators: 1: post ID, 2: platform key. */
						__( 'زمان‌بندی ارسال مطلب %1$d برای %2$s ناموفق بود.', 'resanyar' ),
						$post_id,
						$key
					),
					$key
				);
				continue;
			}

			$sender->set_queued_time( $post_id, $when );
			$count++;

			if ( $when <= time() ) {
				$due_now = true;
			}

			if ( $custom_time > 0 ) {
				Resanyar_Logger::info(
					sprintf(
						/* translators: 1: post ID, 2: platform key, 3: send date. */
						__( 'ارسال مطلب %1$d برای %2$s در زمان تعیین‌شده (%3$s) زمان‌بندی شد.', 'resanyar' ),
						$post_id,
						$key,
						wp_date( 'Y-m-d H:i', $when )
					),
					$key
				);
			} else {
				Resanyar_Logger::info(
					sprintf(
						/* translators: 1: post ID, 2: delay in seconds. */
						__( 'ارسال مطلب %1$d برای %2$d ثانیه دیگر زمان‌بندی شد.', 'resanyar' ),
						$post_id,
						$delay
					),
					$key
				);
			}
		}

		if ( $due_now ) {
			self::spawn_cron();
		}

		return $count;
	}

	/**
	 * Rebuild pending send/retry events for a post (e.g. after the custom send
	 * time was changed). Already sent platforms stay skipped.
	 *
	 * @param int $post_id Post ID.
	 * @return int Number of scheduled/platform sends.
	 */
	public static function reschedule_post( $post_id ) {
		$post_id = absint( $post_id );
		$manager = Resanyar_Plugin::instance()->manager;

		foreach ( $manager->all() as $key => $sender ) {
			wp_clear_scheduled_hook( self::HOOK, array( $post_id, $key ) );
			$sender->clear_queued_time( $post_id );

			if ( $sender->is_already_sent( $post_id ) ) {
				continue;
			}

			for ( $attempt = 1; $attempt <= self::MAX_LOOKUP_ATTEMPTS; $attempt++ ) {
				wp_clear_scheduled_hook( self::RETRY_HOOK, array( $post_id, $key, $attempt ) );
			}
			$sender->reset_retry_state( $post_id );
		}

		return self::schedule_post( $post_id );
	}

	/**
	 * Cron callback: send one post to one platform.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $platform Platform key.
	 * @return void
	 */
	public static function handle_event( $post_id, $platform ) {
		self::process( $post_id, $platform, 'auto' );
	}

	/**
	 * Cron callback for a scheduled automatic retry.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $platform Platform key.
	 * @param int    $attempt  Attempt number.
	 * @return void
	 */
	public static function handle_retry( $post_id, $platform, $attempt = 1 ) {
		self::process( $post_id, $platform, 'retry' );
	}

	/**
	 * Run a scheduled send or retry.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $platform Platform key.
	 * @param string $context  auto|retry.
	 * @return void
	 */
	protected static function process( $post_id, $platform, $context ) {
		$post_id = absint( $post_id );
		$sender  = Resanyar_Plugin::instance()->manager->get( $platform );
		if ( ! $sender ) {
			return;
		}

		$sender->clear_queued_time( $post_id );

		if ( ! $sender->is_enabled() ) {
			return;
		}

		if ( ! $sender->is_send_enabled_for_post( $post_id ) ) {
			return;
		}

		if ( $sender->is_already_sent( $post_id ) ) {
			return;
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		// زمان ارسال دلخواه هنوز نرسیده است (مثلاً رویداد قدیمی مانده یا متا
		// دستی عوض شده): به‌جای ارسال زودهنگام، دوباره برای همان زمان تنظیم کن.
		$custom = (int) get_post_meta( $post_id, self::SCHEDULE_META, true );
		if ( $custom > time() ) {
			if ( ! wp_next_scheduled( self::HOOK, array( $post_id, $platform ) ) ) {
				if ( wp_schedule_single_event( $custom, self::HOOK, array( $post_id, $platform ) ) ) {
					$sender->set_queued_time( $post_id, $custom );
				}
			}
			return;
		}

		// مطلب هنوز منتشر نشده است.
		if ( 'publish' !== $post->post_status ) {
			if ( 'future' === $post->post_status ) {
				// با زمان انتشار وردپرس هماهنگ می‌شود: کمی بعد از انتشار.
				$publish_ts = (int) get_post_time( 'U', true, $post );
				$when       = max( time() + 30, $publish_ts + 10 );
				wp_clear_scheduled_hook( self::HOOK, array( $post_id, $platform ) );
				if ( wp_schedule_single_event( $when, self::HOOK, array( $post_id, $platform ) ) ) {
					$sender->set_queued_time( $post_id, $when );
				}
			}
			return;
		}

		$sender->send( $post_id, array( 'context' => $context ) );
	}

	/**
	 * Schedule an automatic retry for a failed send.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $platform Platform key.
	 * @param int    $attempt  Attempt number (1-based).
	 * @param int    $delay    Delay in seconds.
	 * @return int Timestamp of the scheduled event, or 0 on failure.
	 */
	public static function schedule_retry( $post_id, $platform, $attempt, $delay ) {
		$post_id  = absint( $post_id );
		$attempt  = max( 1, (int) $attempt );
		$when     = time() + max( 30, (int) $delay );
		$args     = array( $post_id, (string) $platform, $attempt );

		if ( ! wp_next_scheduled( self::RETRY_HOOK, $args ) ) {
			$scheduled = wp_schedule_single_event( $when, self::RETRY_HOOK, $args );
			if ( false === $scheduled || is_wp_error( $scheduled ) ) {
				return 0;
			}
		}

		$sender = Resanyar_Plugin::instance()->manager->get( $platform );
		if ( $sender ) {
			$sender->set_queued_time( $post_id, $when );
		}

		return $when;
	}

	/**
	 * Notify the site admin that sending a post failed permanently.
	 *
	 * Sends an email to the site admin address and, when the bot module is
	 * configured, a short message to the allowed chat IDs as well.
	 *
	 * @param Resanyar_Sender_Base $sender  Sender instance.
	 * @param int                  $post_id Post ID.
	 * @param string               $error   Error message.
	 * @return void
	 */
	public static function notify_failure( $sender, $post_id, $error ) {
		$post_id  = absint( $post_id );
		$post     = get_post( $post_id );
		$site     = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$title    = $post ? wp_strip_all_tags( get_the_title( $post ) ) : '';
		$platform = $sender->get_name();
		$error    = Resanyar_Logger::redact( (string) $error );
		$edit_url = admin_url( 'post.php?post=' . $post_id . '&action=edit' );

		$lines = array(
			/* translators: %s: site name. */
			sprintf( __( 'سایت: %s', 'resanyar' ), $site ),
			/* translators: %s: platform name. */
			sprintf( __( 'پلتفرم: %s', 'resanyar' ), $platform ),
			/* translators: %s: post title. */
			sprintf( __( 'مطلب: %s', 'resanyar' ), $title ),
			/* translators: %s: error message. */
			sprintf( __( 'خطا: %s', 'resanyar' ), $error ),
			/* translators: %s: post edit URL. */
			sprintf( __( 'ویرایش مطلب: %s', 'resanyar' ), $edit_url ),
		);
		$body = implode( "\n", $lines );

		$subject = sprintf(
			/* translators: 1: site name, 2: platform name. */
			__( '[%1$s] ارسال مطلب به %2$s ناموفق ماند', 'resanyar' ),
			$site,
			$platform
		);

		$mailer = function_exists( 'wp_mail' ) ? wp_mail( get_option( 'admin_email' ), $subject, $body ) : false;
		if ( ! $mailer ) {
			Resanyar_Logger::warning(
				/* translators: %s: platform name. */
				sprintf( __( 'ارسال ایمیل اطلاع‌رسانی خطا برای %s ناموفق بود.', 'resanyar' ), $platform ),
				$sender->get_platform()
			);
		}

		if ( class_exists( 'Resanyar_Bot_Api' ) ) {
			Resanyar_Bot_Api::notify_admins( $body );
		}
	}

	/**
	 * Send a post immediately (manual resend or test).
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $platform Platform key.
	 * @param string $context  manual|test.
	 * @return array
	 */
	public static function send_now( $post_id, $platform, $context = 'manual' ) {
		$sender = Resanyar_Plugin::instance()->manager->get( $platform );
		if ( ! $sender ) {
			return array(
				'success' => false,
				'error'   => __( 'پلتفرم نامعتبر است.', 'resanyar' ),
			);
		}

		return $sender->send(
			$post_id,
			array(
				'force'   => true,
				'context' => $context,
			)
		);
	}

	/**
	 * Ask WP-Cron to run due events in the background.
	 *
	 * @return void
	 */
	public static function spawn_cron() {
		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}

	/**
	 * Remove all pending events.
	 *
	 * @return void
	 */
	public static function clear() {
		wp_clear_scheduled_hook( self::HOOK );
		wp_clear_scheduled_hook( self::RETRY_HOOK );
	}
}
