<?php
/**
 * Abstract base class for all platform senders.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base sender.
 */
abstract class Resanyar_Sender_Base {

	/**
	 * Platform key.
	 *
	 * @var string
	 */
	protected $platform = '';

	/**
	 * Platform display name.
	 *
	 * @var string
	 */
	protected $name = '';

	/**
	 * Maximum caption length when sending an image.
	 *
	 * @var int
	 */
	protected $max_caption = 1024;

	/**
	 * Maximum text length when sending text only.
	 *
	 * @var int
	 */
	protected $max_text = 4096;

	/**
	 * Short setup hint shown in the settings panel.
	 *
	 * @var string
	 */
	protected $docs_hint = '';

	/**
	 * Short monogram shown in the UI.
	 *
	 * @var string
	 */
	protected $monogram = '';

	/**
	 * Whether the platform accepts HTML formatted messages.
	 *
	 * @var bool
	 */
	protected $html_format = true;

	/**
	 * Platform key.
	 *
	 * @return string
	 */
	public function get_platform() {
		return $this->platform;
	}

	/**
	 * Display name.
	 *
	 * @return string
	 */
	public function get_name() {
		return $this->name;
	}

	/**
	 * Short monogram.
	 *
	 * @return string
	 */
	public function get_monogram() {
		return $this->monogram ? $this->monogram : mb_substr( $this->name, 0, 1 );
	}

	/**
	 * Setup hint.
	 *
	 * @return string
	 */
	public function get_docs_hint() {
		return $this->docs_hint;
	}

	/**
	 * Test the bot connection (token validity) with a lightweight getMe call.
	 *
	 * @return array{success:bool,message?:string,error?:string}
	 */
	public function test_connection() {
		$config = $this->get_config();
		$token  = trim( (string) $config['token'] );

		if ( '' === $token ) {
			return array(
				'success' => false,
				'error'   => __( 'توکن ربات وارد نشده است.', 'resanyar' ),
			);
		}

		$base = $this->connection_base( $config );
		if ( '' === $base ) {
			return array(
				'success' => false,
				'error'   => __( 'این پلتفرم از تست اتصال پشتیبانی نمی‌کند.', 'resanyar' ),
			);
		}

		$args     = $this->http_args( $config, 12 );
		$response = Resanyar_Http::get( $base . 'getMe', $args );
		$data     = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : array();

		$is_ok = ! empty( $data['ok'] ) || ( isset( $data['status'] ) && 'OK' === $data['status'] );
		if ( ! $is_ok ) {
			$error = ! empty( $response['error'] ) ? (string) $response['error'] : Resanyar_Http::extract_error( $data );
			return array(
				'success' => false,
				'error'   => '' !== $error ? $error : __( 'اتصال به ربات برقرار نشد.', 'resanyar' ),
			);
		}

		$name     = '';
		$candidates = array(
			array( 'result', 'username' ),
			array( 'result', 'first_name' ),
			array( 'result', 'title' ),
			array( 'data', 'bot', 'username' ),
			array( 'data', 'bot', 'bot_title' ),
			array( 'data', 'bot', 'name' ),
			array( 'data', 'username' ),
			array( 'data', 'name' ),
			array( 'username' ),
		);
		foreach ( $candidates as $path ) {
			$value = $data;
			foreach ( $path as $key ) {
				if ( ! is_array( $value ) || ! isset( $value[ $key ] ) ) {
					$value = null;
					break;
				}
				$value = $value[ $key ];
			}
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				$name = trim( $value );
				break;
			}
		}

		return array(
			'success' => true,
			'message' => '' !== $name
				? sprintf(
					/* translators: %s: bot name or username. */
					__( 'اتصال برقرار است — ربات: %s', 'resanyar' ),
					$name
				)
				: __( 'اتصال برقرار است.', 'resanyar' ),
		);
	}

	/**
	 * API base URL (ending with a slash) used for the connection test.
	 *
	 * @param array $config Platform config.
	 * @return string Empty string when the platform does not support getMe.
	 */
	protected function connection_base( array $config ) {
		return '';
	}

	/**
	 * Platform settings.
	 *
	 * @return array
	 */
	public function get_config() {
		return Resanyar_Settings::platform( $this->platform );
	}

	/**
	 * Configured delay in seconds.
	 *
	 * @return int
	 */
	public function get_delay() {
		$config = $this->get_config();
		return max( 0, (int) $config['delay'] );
	}

	/**
	 * Whether the platform is enabled.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		$config = $this->get_config();
		return ! empty( $config['enabled'] );
	}

	/**
	 * Whether token and at least one chat ID are filled.
	 *
	 * @return bool
	 */
	public function is_configured() {
		$config = $this->get_config();
		return $this->has_credentials( $config ) && ! empty( $this->targets( $config ) );
	}

	/**
	 * Whether the credentials required to send are present.
	 *
	 * @param array $config Platform config.
	 * @return bool
	 */
	protected function has_credentials( array $config ) {
		return '' !== trim( (string) $config['token'] );
	}

	/**
	 * Delivery targets for a platform. Each channel configured for the platform
	 * becomes one target so a post can be sent to several groups/channels.
	 *
	 * @param array $config Platform config.
	 * @return array<int, array{chat_id:string,label:string,key:string}>
	 */
	protected function targets( array $config ) {
		$targets = array();
		foreach ( Resanyar_Settings::platform_channels( $this->platform ) as $channel ) {
			$chat_id = isset( $channel['chat_id'] ) ? trim( (string) $channel['chat_id'] ) : '';
			if ( '' === $chat_id ) {
				continue;
			}
			$targets[] = array(
				'chat_id' => $chat_id,
				'label'   => isset( $channel['label'] ) ? (string) $channel['label'] : '',
				'key'     => md5( $chat_id ),
			);
		}
		return $targets;
	}

	/**
	 * Map of channels that already received the post (channel hash => timestamp).
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, int>
	 */
	protected function get_channel_sent( $post_id ) {
		$value = get_post_meta( $post_id, $this->meta_key( 'channels_sent' ), true );
		if ( ! is_array( $value ) ) {
			return array();
		}
		$clean = array();
		foreach ( $value as $key => $time ) {
			if ( is_string( $key ) && '' !== $key ) {
				$clean[ $key ] = (int) $time;
			}
		}
		return $clean;
	}

	/**
	 * Persist the map of channels that received the post.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $map     Channel hash => timestamp.
	 * @return void
	 */
	protected function save_channel_sent( $post_id, array $map ) {
		update_post_meta( $post_id, $this->meta_key( 'channels_sent' ), $map );
	}

	/**
	 * Clear the per-channel delivery map.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	protected function clear_channel_sent( $post_id ) {
		delete_post_meta( $post_id, $this->meta_key( 'channels_sent' ) );
	}

	/**
	 * Number of automatic retries already attempted for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return int
	 */
	public function get_attempts( $post_id ) {
		return (int) get_post_meta( $post_id, $this->meta_key( 'attempts' ), true );
	}

	/**
	 * Store the retry counter.
	 *
	 * @param int $post_id  Post ID.
	 * @param int $attempts Attempt count.
	 * @return void
	 */
	public function set_attempts( $post_id, $attempts ) {
		update_post_meta( $post_id, $this->meta_key( 'attempts' ), max( 0, (int) $attempts ) );
	}

	/**
	 * Reset the retry counter and the failure notification flag.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function reset_retry_state( $post_id ) {
		delete_post_meta( $post_id, $this->meta_key( 'attempts' ) );
		delete_post_meta( $post_id, $this->meta_key( 'notified' ) );
	}

	/**
	 * Whether the admin has already been notified about the final failure.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public function is_failure_notified( $post_id ) {
		return (bool) get_post_meta( $post_id, $this->meta_key( 'notified' ), true );
	}

	/**
	 * Mark the failure notification as sent.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function mark_failure_notified( $post_id ) {
		update_post_meta( $post_id, $this->meta_key( 'notified' ), time() );
	}

	/**
	 * Meta key helper.
	 *
	 * @param string $suffix Meta suffix.
	 * @return string
	 */
	protected function meta_key( $suffix ) {
		return '_resanyar_' . $suffix . '_' . $this->platform;
	}

	/**
	 * Whether sending is allowed for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public function is_send_enabled_for_post( $post_id ) {
		return '0' !== get_post_meta( $post_id, $this->meta_key( 'send' ), true );
	}

	/**
	 * Sent timestamp.
	 *
	 * @param int $post_id Post ID.
	 * @return int|false
	 */
	public function get_sent_time( $post_id ) {
		$value = get_post_meta( $post_id, $this->meta_key( 'sent' ), true );
		return $value ? (int) $value : false;
	}

	/**
	 * Whether the post has already been sent.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public function is_already_sent( $post_id ) {
		return (bool) $this->get_sent_time( $post_id );
	}

	/**
	 * Mark the post as sent.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function mark_sent( $post_id ) {
		update_post_meta( $post_id, $this->meta_key( 'sent' ), time() );
	}

	/**
	 * Reset the sent state.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function reset_sent( $post_id ) {
		delete_post_meta( $post_id, $this->meta_key( 'sent' ) );
	}

	/**
	 * Queued timestamp.
	 *
	 * @param int $post_id Post ID.
	 * @return int
	 */
	public function get_queued_time( $post_id ) {
		return (int) get_post_meta( $post_id, $this->meta_key( 'queued' ), true );
	}

	/**
	 * Store the queued timestamp.
	 *
	 * @param int $post_id  Post ID.
	 * @param int $timestamp Scheduled timestamp.
	 * @return void
	 */
	public function set_queued_time( $post_id, $timestamp ) {
		update_post_meta( $post_id, $this->meta_key( 'queued' ), (int) $timestamp );
	}

	/**
	 * Clear the queued timestamp.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function clear_queued_time( $post_id ) {
		delete_post_meta( $post_id, $this->meta_key( 'queued' ) );
	}

	/**
	 * Last error message.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public function get_last_error( $post_id ) {
		return (string) get_post_meta( $post_id, $this->meta_key( 'error' ), true );
	}

	/**
	 * Store the last error message.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $message Error message.
	 * @return void
	 */
	public function set_last_error( $post_id, $message ) {
		$message = Resanyar_Logger::redact( $message );
		if ( mb_strlen( $message ) > 500 ) {
			$message = mb_substr( $message, 0, 500 ) . '…';
		}
		update_post_meta( $post_id, $this->meta_key( 'error' ), $message );
	}

	/**
	 * Clear the last error message.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function clear_last_error( $post_id ) {
		delete_post_meta( $post_id, $this->meta_key( 'error' ) );
	}

	/**
	 * Send a post to this platform.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $args    Optional. force (bool), context (auto|manual|test).
	 * @return array{success:bool,error?:string,skipped?:bool,message?:string}
	 */
	public function send( $post_id, array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'force'   => false,
				'context' => 'auto',
			)
		);

		$post_id = absint( $post_id );
		$post    = get_post( $post_id );

		if ( ! $post instanceof WP_Post ) {
			return $this->fail( __( 'مطلب یافت نشد.', 'resanyar' ) );
		}

		if ( ! in_array( $post->post_type, Resanyar_Settings::post_types(), true ) ) {
			return $this->fail( __( 'نوع این مطلب برای ارسال پشتیبانی نمی‌شود.', 'resanyar' ) );
		}

		if ( 'publish' !== $post->post_status || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return $this->fail( __( 'فقط مطالب منتشرشده قابل ارسال هستند.', 'resanyar' ) );
		}

		$context = sanitize_key( $args['context'] );

		if ( ! $this->is_enabled() && 'test' !== $context ) {
			return $this->fail( __( 'این پلتفرم غیرفعال است.', 'resanyar' ) );
		}

		$config = $this->get_config();
		if ( ! $this->has_credentials( $config ) ) {
			return $this->fail( __( 'توکن یا کلید تنظیم نشده است.', 'resanyar' ) );
		}

		$targets = $this->targets( $config );
		if ( empty( $targets ) ) {
			return $this->fail( __( 'شناسهٔ کانال یا گروه تنظیم نشده است.', 'resanyar' ) );
		}

		$is_test  = ( 'test' === $context );
		$sent_map = $this->get_channel_sent( $post_id );

		if ( $args['force'] && ! $is_test ) {
			$sent_map = array();
			$this->clear_channel_sent( $post_id );
			$this->reset_sent( $post_id );
			if ( 'manual' === $context ) {
				$this->reset_retry_state( $post_id );
			}
		} elseif ( ! $args['force'] && $this->is_already_sent( $post_id ) ) {
			return array(
				'success' => false,
				'skipped' => true,
				'error'   => __( 'این مطلب قبلاً ارسال شده است.', 'resanyar' ),
			);
		}

		$pending = array();
		foreach ( $targets as $index => $target ) {
			$target['position'] = $index;
			if ( $args['force'] || $is_test || ! isset( $sent_map[ $target['key'] ] ) ) {
				$pending[] = $target;
			}
		}

		if ( empty( $pending ) ) {
			return array(
				'success' => false,
				'skipped' => true,
				'error'   => __( 'این مطلب قبلاً ارسال شده است.', 'resanyar' ),
			);
		}

		$lock_key = 'resanyar_lock_' . $post_id . '_' . $this->platform;
		if ( get_transient( $lock_key ) ) {
			return $this->fail( __( 'ارسال قبلی این مطلب هنوز در حال انجام است.', 'resanyar' ) );
		}

		set_transient( $lock_key, time(), 2 * MINUTE_IN_SECONDS );

		$errors    = array();
		$successes = 0;

		try {
			$data               = Resanyar_Fields::collect( $post_id );
			$data['title_line'] = Resanyar_Template::title_line( $data );
			$data['caption']    = Resanyar_Template::render( Resanyar_Settings::template(), $data );

			if ( '' === trim( $data['caption'] ) && ( empty( $data['image_url'] ) || empty( Resanyar_Settings::get_general( 'send_image', 1 ) ) ) ) {
				$errors[] = __( 'محتوایی برای ارسال وجود ندارد.', 'resanyar' );
			} else {
				/**
				 * Fires right before a post is sent to a platform.
				 *
				 * @param int    $post_id  Post ID.
				 * @param string $platform Platform key.
				 * @param array  $data     Prepared data.
				 */
				do_action( 'resanyar_before_send', $post_id, $this->platform, $data );

				foreach ( $pending as $target ) {
					$target_config           = $config;
					$target_config['chat_id'] = $target['chat_id'];

					try {
						$result = $this->dispatch( $data, $target_config );
					} catch ( \Throwable $exception ) {
						$result = $this->fail( $exception->getMessage() );
					}

					if ( ! empty( $result['success'] ) ) {
						$successes++;
						if ( ! $is_test ) {
							$sent_map[ $target['key'] ] = time();
							$this->save_channel_sent( $post_id, $sent_map );
						}
						continue;
					}

					$message = isset( $result['error'] ) && '' !== $result['error']
						? (string) $result['error']
						: __( 'خطای نامشخص در ارسال.', 'resanyar' );

					if ( count( $targets ) > 1 ) {
						$label = '' !== $target['label']
							? $target['label']
							/* translators: %d: channel number. */
							: sprintf( __( 'کانال %d', 'resanyar' ), (int) $target['position'] + 1 );
						$message = $label . ': ' . $message;
					}

					$errors[] = $message;
				}
			}
		} catch ( \Throwable $exception ) {
			$errors[] = $exception->getMessage();
		} finally {
			delete_transient( $lock_key );
		}

		if ( empty( $errors ) && $successes > 0 ) {
			if ( ! $is_test ) {
				$this->mark_sent( $post_id );
				$this->reset_retry_state( $post_id );
			}
			$this->clear_last_error( $post_id );
			Resanyar_Stats::add( $post_id, $this->platform, 'success' );
			Resanyar_Logger::info(
				sprintf(
					/* translators: 1: post ID, 2: context, 3: number of channels. */
					__( 'مطلب %1$d با موفقیت ارسال شد (منبع: %2$s، کانال‌ها: %3$d).', 'resanyar' ),
					$post_id,
					$context,
					$successes
				),
				$this->platform
			);

			/**
			 * Fires after a successful send.
			 *
			 * @param int    $post_id  Post ID.
			 * @param string $platform Platform key.
			 * @param array  $result   Result array.
			 */
			do_action(
				'resanyar_after_send',
				$post_id,
				$this->platform,
				array(
					'success' => true,
					'channels' => $successes,
				)
			);

			return array(
				'success' => true,
				'message' => __( 'با موفقیت ارسال شد.', 'resanyar' ),
			);
		}

		if ( $successes > 0 ) {
			Resanyar_Stats::add( $post_id, $this->platform, 'success' );
		}

		$error = implode( '؛ ', array_map( array( 'Resanyar_Logger', 'redact' ), $errors ) );
		if ( '' === $error ) {
			$error = __( 'خطای نامشخص در ارسال.', 'resanyar' );
		}
		if ( $successes > 0 ) {
			$error = __( 'برخی کانال‌ها ارسال نشدند؛ ', 'resanyar' ) . $error;
		}
		$error = Resanyar_Logger::redact( $error );

		if ( ! $is_test ) {
			$this->set_last_error( $post_id, $error );
		}
		Resanyar_Stats::add( $post_id, $this->platform, 'error', $error );
		Resanyar_Logger::error(
			sprintf(
				/* translators: 1: post ID, 2: error message. */
				__( 'خطا در ارسال مطلب %1$d: %2$s', 'resanyar' ),
				$post_id,
				$error
			),
			$this->platform
		);

		$response = array(
			'success' => false,
			'error'   => $error,
		);

		if ( ! $is_test ) {
			$scheduled = $this->maybe_schedule_retry( $post_id, $context );
			if ( $scheduled ) {
				$response['retry_scheduled'] = true;
				$response['retry_at']        = $scheduled;
			} else {
				$this->maybe_notify_failure( $post_id, $error );
			}
		}

		return $response;
	}

	/**
	 * Schedule an automatic retry when a send fails.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $context Send context.
	 * @return int Timestamp of the scheduled retry, or 0 when none was scheduled.
	 */
	protected function maybe_schedule_retry( $post_id, $context ) {
		if ( ! in_array( $context, array( 'auto', 'retry' ), true ) ) {
			return 0;
		}

		if ( ! Resanyar_Settings::get_general( 'retry_enabled', 1 ) ) {
			return 0;
		}

		$max      = max( 1, min( 10, (int) Resanyar_Settings::get_general( 'retry_max', 3 ) ) );
		$attempts = $this->get_attempts( $post_id );

		if ( $attempts >= $max ) {
			return 0;
		}

		$attempts++;
		$this->set_attempts( $post_id, $attempts );

		// Back-off: 1, 2, 4, 8… minutes, capped at 15 minutes.
		$delay = min( 15 * MINUTE_IN_SECONDS, MINUTE_IN_SECONDS * (int) pow( 2, min( 4, $attempts - 1 ) ) );
		$when  = Resanyar_Dispatcher::schedule_retry( $post_id, $this->platform, $attempts, $delay );

		if ( ! $when ) {
			return 0;
		}

		Resanyar_Logger::warning(
			sprintf(
				/* translators: 1: post ID, 2: platform name, 3: attempt number, 4: max attempts, 5: delay. */
				__( 'ارسال مطلب %1$d به %2$s ناموفق بود؛ تلاش مجدد %3$d از %4$d برای %5$s دیگر زمان‌بندی شد.', 'resanyar' ),
				$post_id,
				$this->name,
				$attempts,
				$max,
				human_time_diff( time(), $when )
			),
			$this->platform
		);

		return $when;
	}

	/**
	 * Notify the site admin once after the final failed attempt.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $error   Error message.
	 * @return void
	 */
	protected function maybe_notify_failure( $post_id, $error ) {
		if ( ! Resanyar_Settings::get_general( 'notify_errors', 1 ) ) {
			return;
		}

		if ( $this->is_failure_notified( $post_id ) ) {
			return;
		}

		$this->mark_failure_notified( $post_id );
		Resanyar_Dispatcher::notify_failure( $this, $post_id, $error );
	}

	/**
	 * Build a failure result.
	 *
	 * @param string $message Error message.
	 * @return array
	 */
	protected function fail( $message ) {
		return array(
			'success' => false,
			'error'   => $message,
		);
	}

	/**
	 * Actually deliver the message to the platform API.
	 *
	 * @param array $data   Prepared post data.
	 * @param array $config Platform configuration.
	 * @return array{success:bool,error?:string}
	 */
	abstract protected function dispatch( array $data, array $config );

	/**
	 * Prepare the caption payload for the platform.
	 *
	 * The caption is truncated as plain text first, then the title line is
	 * wrapped in <b> for platforms that understand HTML messages. When the
	 * title is not found the plain text is returned without a parse mode so
	 * the message is never rejected because of stray markup.
	 *
	 * @param array $data Prepared data including caption and title_line.
	 * @param int   $max  Maximum caption length.
	 * @return array{text:string,parse_mode:string}
	 */
	protected function caption_payload( array $data, $max ) {
		$caption = isset( $data['caption'] ) ? (string) $data['caption'] : '';
		$plain   = $this->limit( $caption, $max );

		if ( ! $this->html_format || ! Resanyar_Settings::get_general( 'bold_title', 1 ) ) {
			return array(
				'text'       => $plain,
				'parse_mode' => '',
			);
		}

		$title = isset( $data['title_line'] ) ? (string) $data['title_line'] : '';
		if ( '' === trim( $title ) ) {
			return array(
				'text'       => $plain,
				'parse_mode' => '',
			);
		}

		$html = Resanyar_Template::apply_bold_title( $plain, $title );
		if ( $html === $plain ) {
			return array(
				'text'       => $plain,
				'parse_mode' => '',
			);
		}

		// The <b> tags and HTML entities count towards the platform limit.
		if ( $max > 0 && mb_strlen( $html ) > $max ) {
			$plain = $this->limit( $caption, max( 1, $max - 16 ) );
			$html  = Resanyar_Template::apply_bold_title( $plain, $title );
			if ( $html === $plain ) {
				return array(
					'text'       => $plain,
					'parse_mode' => '',
				);
			}
		}

		return array(
			'text'       => $html,
			'parse_mode' => 'HTML',
		);
	}

	/**
	 * Build the same payload without any formatting, used as a fallback when
	 * a platform rejects formatted messages.
	 *
	 * @param array  $fields Payload fields.
	 * @param array  $data   Prepared data.
	 * @param int    $max    Maximum length for this field.
	 * @param string $key    Field name (caption or text).
	 * @return array
	 */
	protected function plain_fields( array $fields, array $data, $max, $key ) {
		unset( $fields['parse_mode'] );
		$fields[ $key ] = $this->limit( isset( $data['caption'] ) ? $data['caption'] : '', $max );
		return $fields;
	}

	/**
	 * Attach the formatted caption or text and its parse mode to a payload.
	 *
	 * @param array  $fields Payload fields.
	 * @param array  $data   Prepared data.
	 * @param int    $max    Maximum length for this field.
	 * @param string $key    Field name (caption or text).
	 * @return array
	 */
	protected function with_format( array $fields, array $data, $max, $key ) {
		$payload        = $this->caption_payload( $data, $max );
		$fields[ $key ] = $payload['text'];
		if ( '' !== $payload['parse_mode'] ) {
			$fields['parse_mode'] = $payload['parse_mode'];
		}
		return $fields;
	}

	/**
	 * Truncate a string to a maximum length.
	 *
	 * @param string $text Text.
	 * @param int    $max  Max characters.
	 * @return string
	 */
	protected function limit( $text, $max ) {
		$text = (string) $text;
		if ( $max > 0 && mb_strlen( $text ) > $max ) {
			$footer = (string) Resanyar_Settings::get_general( 'footer_text', '' );
			$text   = Resanyar_Template::truncate( $text, $max, $footer );
		}
		return $text;
	}

	/**
	 * Request arguments for the WordPress HTTP API.
	 *
	 * @param array $config  Platform configuration.
	 * @param int   $timeout Timeout in seconds.
	 * @return array
	 */
	protected function http_args( array $config, $timeout = 30 ) {
		return array(
			'timeout'   => absint( $timeout ),
			'sslverify' => empty( $config['disable_ssl'] ),
		);
	}

	/**
	 * Download an image to a temporary file.
	 *
	 * @param string $url Image URL.
	 * @return array{path:string,name:string,mime:string}|null
	 */
	protected function download_image( $url ) {
		if ( ! $url ) {
			return null;
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => 30,
				'redirection'         => 3,
				'limit_response_size' => 10 * MB_IN_BYTES,
				'user-agent'          => 'Resanyar/' . RESANYAR_VERSION,
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$type = (string) wp_remote_retrieve_header( $response, 'content-type' );
		if ( '' !== $type && false === stripos( $type, 'image/' ) ) {
			return null;
		}

		$body = wp_remote_retrieve_body( $response );
		if ( '' === $body ) {
			return null;
		}

		$type  = strtolower( trim( strtok( $type, ';' ) ) );
		$types = array(
			'image/jpeg' => 'jpg',
			'image/jpg'  => 'jpg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
		);

		$mime = isset( $types[ $type ] ) ? $type : 'image/jpeg';
		$ext  = isset( $types[ $type ] ) ? $types[ $type ] : 'jpg';

		if ( function_exists( 'wp_tempnam' ) ) {
			$path = wp_tempnam( 'resanyar-' . $this->platform );
		} else {
			$path = tempnam( get_temp_dir(), 'resanyar_' );
		}

		if ( ! $path ) {
			return null;
		}

		if ( false === file_put_contents( $path, $body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary file.
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return null;
		}

		// Trust the real file contents rather than the response header so the
		// uploaded filename extension always matches the image bytes.
		$detected = '';
		if ( function_exists( 'wp_get_image_mime' ) ) {
			$detected = (string) wp_get_image_mime( $path );
		}
		if ( '' === $detected && function_exists( 'getimagesize' ) ) {
			$info = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_array( $info ) && ! empty( $info['mime'] ) ) {
				$detected = (string) $info['mime'];
			}
		}
		$detected = strtolower( trim( $detected ) );
		if ( 'image/jpg' === $detected ) {
			$detected = 'image/jpeg';
		}
		if ( isset( $types[ $detected ] ) ) {
			$mime = $detected;
			$ext  = $types[ $detected ];
		} elseif ( '' !== $detected && 0 !== strpos( $detected, 'image/' ) ) {
			// The URL did not actually return an image.
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return null;
		}

		$file = array(
			'path' => $path,
			'name' => 'image.' . $ext,
			'mime' => $mime,
		);

		if ( 'image/webp' === $mime ) {
			$converted = $this->convert_to_jpeg( $file );
			if ( $converted ) {
				return $converted;
			}
		}

		return $file;
	}

	/**
	 * Convert a downloaded image (notably WebP) to JPEG.
	 *
	 * Eitaa rejects captioned WebP files because they are treated as stickers,
	 * so images are converted before upload whenever possible.
	 *
	 * @param array $file File data: path, name, mime.
	 * @return array|null Converted file data or null when conversion is not possible.
	 */
	protected function convert_to_jpeg( array $file ) {
		$path = isset( $file['path'] ) ? (string) $file['path'] : '';
		if ( '' === $path || ! is_readable( $path ) ) {
			return null;
		}

		if ( ! function_exists( 'wp_get_image_editor' ) && file_exists( ABSPATH . 'wp-admin/includes/image.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		if ( function_exists( 'wp_get_image_editor' ) ) {
			$editor = wp_get_image_editor( $path );
			if ( ! is_wp_error( $editor ) ) {
				if ( method_exists( $editor, 'set_output_format' ) ) {
					$editor->set_output_format( 'image/jpeg' );
				}
				if ( method_exists( $editor, 'set_quality' ) ) {
					$editor->set_quality( 90 );
				}
				$new_path = $this->jpeg_path( $path );
				$saved    = $editor->save( $new_path, 'image/jpeg' );
				if ( ! is_wp_error( $saved ) && ! empty( $saved['path'] ) && file_exists( $saved['path'] ) ) {
					if ( $saved['path'] !== $path ) {
						@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					}
					return array(
						'path' => $saved['path'],
						'name' => 'image.jpg',
						'mime' => 'image/jpeg',
					);
				}
			}
		}

		if ( function_exists( 'imagecreatefromwebp' ) && function_exists( 'imagejpeg' ) && function_exists( 'imagecreatetruecolor' ) ) {
			$image = @imagecreatefromwebp( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( $image ) {
				$width  = imagesx( $image );
				$height = imagesy( $image );
				$canvas = imagecreatetruecolor( $width, $height );
				if ( $canvas ) {
					$white = imagecolorallocate( $canvas, 255, 255, 255 );
					imagefill( $canvas, 0, 0, $white );
					imagecopy( $canvas, $image, 0, 0, 0, 0, $width, $height );
					$new_path = $this->jpeg_path( $path );
					$ok       = imagejpeg( $canvas, $new_path, 90 );
					imagedestroy( $canvas );
					imagedestroy( $image );
					if ( $ok && file_exists( $new_path ) ) {
						@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
						return array(
							'path' => $new_path,
							'name' => 'image.jpg',
							'mime' => 'image/jpeg',
						);
					}
				} else {
					imagedestroy( $image );
				}
			}
		}

		if ( class_exists( 'Imagick' ) ) {
			try {
				$imagick = new Imagick( $path );
				$imagick->setImageBackgroundColor( 'white' );
				$imagick = $imagick->mergeImageLayers( Imagick::LAYERMETHOD_FLATTEN );
				$imagick->setImageFormat( 'jpeg' );
				$imagick->setImageCompressionQuality( 90 );
				$new_path = $this->jpeg_path( $path );
				if ( $imagick->writeImage( $new_path ) && file_exists( $new_path ) ) {
					$imagick->clear();
					$imagick->destroy();
					@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					return array(
						'path' => $new_path,
						'name' => 'image.jpg',
						'mime' => 'image/jpeg',
					);
				}
				$imagick->clear();
				$imagick->destroy();
			} catch ( \Throwable $exception ) {
				// Conversion failed; caller falls back to the original file.
			}
		}

		return null;
	}

	/**
	 * Build a unique temporary JPEG path based on an existing path.
	 *
	 * @param string $path Original temporary path.
	 * @return string
	 */
	protected function jpeg_path( $path ) {
		$base = preg_replace( '/\.(webp|jpe?g|png|gif)$/i', '', (string) $path );
		if ( '' === $base || null === $base ) {
			$base = (string) $path;
		}
		$candidate = $base . '.jpg';
		$index     = 1;
		while ( file_exists( $candidate ) ) {
			$candidate = $base . '-' . $index . '.jpg';
			$index++;
		}
		return $candidate;
	}

	/**
	 * Remove a temporary file.
	 *
	 * @param array|null $file File data returned by download_image().
	 * @return void
	 */
	protected function remove_file( $file ) {
		if ( is_array( $file ) && ! empty( $file['path'] ) && file_exists( $file['path'] ) ) {
			@unlink( $file['path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}

	/**
	 * Translate a standard API response into a result array.
	 *
	 * Successful responses contain `ok: true` (Telegram-like APIs) or `status: OK`.
	 *
	 * @param array $response Response from Resanyar_Http.
	 * @return array{success:bool,error?:string}
	 */
	protected function check_response( array $response ) {
		$data = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : array();

		if ( ! empty( $data['ok'] ) || ( isset( $data['status'] ) && 'OK' === $data['status'] ) ) {
			return array( 'success' => true );
		}

		if ( ! empty( $response['error'] ) ) {
			return array(
				'success' => false,
				'error'   => (string) $response['error'],
			);
		}

		return array(
			'success' => false,
			'error'   => $this->api_error( $response ),
		);
	}

	/**
	 * Extract an error message from an API response.
	 *
	 * @param array $response Response from Resanyar_Http.
	 * @return string
	 */
	protected function api_error( array $response ) {
		if ( ! empty( $response['error'] ) ) {
			return (string) $response['error'];
		}

		$error = Resanyar_Http::extract_error( isset( $response['data'] ) ? $response['data'] : null );
		return '' !== $error ? $error : __( 'پاسخ نامعتبر از سرویس پیام‌رسان.', 'resanyar' );
	}
}
