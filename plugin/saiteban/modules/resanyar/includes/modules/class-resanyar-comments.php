<?php
/**
 * Comment management module.
 *
 * Sends new comments to the bot chat with inline buttons to approve, hold,
 * mark as spam, trash or reply. Includes an optional notify-only mode.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Comment module.
 */
class Resanyar_Comments {

	/**
	 * Comment meta flag for comments created by the bot.
	 */
	const BOT_META = '_resanyar_cm_bot';

	/**
	 * Comment meta flag storing the notification timestamp.
	 */
	const NOTIFIED_META = '_resanyar_cm_notified';

	/**
	 * Bot core.
	 *
	 * @var Resanyar_Bot
	 */
	protected $bot;

	/**
	 * Guards against notifying about a comment created by the module itself.
	 *
	 * @var bool
	 */
	protected static $suppress = false;

	/**
	 * Constructor.
	 *
	 * @param Resanyar_Bot $bot Bot core.
	 */
	public function __construct( Resanyar_Bot $bot ) {
		$this->bot = $bot;

		add_action( 'wp_insert_comment', array( $this, 'on_insert_comment' ), 20, 2 );
		add_action( 'transition_comment_status', array( $this, 'on_transition_status' ), 20, 3 );
	}

	/**
	 * Whether the feature is enabled and usable.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return (bool) Resanyar_Settings::get_bot( 'enabled', 0 )
			&& (bool) Resanyar_Settings::get_bot( 'comments_enabled', 0 )
			&& null !== $this->api();
	}

	/**
	 * Human readable reason why the feature is not usable.
	 *
	 * @return string Empty string when enabled and ready.
	 */
	public function disabled_reason() {
		if ( ! Resanyar_Settings::get_bot( 'enabled', 0 ) ) {
			return __( 'ربات خاموش است؛ تیک «فعال‌کردن ربات» را در بخش «اتصال ربات» بزنید و ذخیره کنید.', 'resanyar' );
		}

		if ( ! Resanyar_Settings::get_bot( 'comments_enabled', 0 ) ) {
			return __( 'اطلاع‌رسانی دیدگاه‌ها خاموش است؛ تیک «فعال‌کردن اطلاع‌رسانی دیدگاه‌ها» را بزنید و ذخیره کنید.', 'resanyar' );
		}

		$platform = sanitize_key( (string) Resanyar_Settings::get_bot( 'platform', '' ) );
		if ( '' === $platform ) {
			return __( 'پلتفرم ربات انتخاب نشده است؛ در بخش «اتصال ربات» بله یا تلگرام را انتخاب و ذخیره کنید.', 'resanyar' );
		}

		if ( null === $this->api() ) {
			return __( 'توکن ربات برای پلتفرم انتخاب‌شده ثبت نشده است؛ آن را در صفحهٔ «پلتفرم‌ها» وارد کنید.', 'resanyar' );
		}

		return '';
	}

	/**
	 * Bot API client for the configured platform.
	 *
	 * @return Resanyar_Bot_Api|null
	 */
	protected function api() {
		$platform = sanitize_key( (string) Resanyar_Settings::get_bot( 'platform', '' ) );
		return Resanyar_Bot_Api::for_platform( $platform );
	}

	/**
	 * Send a test notification and report the state of every prerequisite so
	 * the admin can see why new comments do or do not reach the bot.
	 *
	 * @return array<int, array{name:string,success:bool,message:string}>
	 */
	public function test_notification() {
		$rows = array();

		$reason = $this->disabled_reason();
		$rows[] = array(
			'name'    => __( 'وضعیت اطلاع‌رسانی دیدگاه‌ها', 'resanyar' ),
			'success' => '' === $reason,
			'message' => '' === $reason ? __( 'فعال و آماده است.', 'resanyar' ) : $reason,
		);

		$status = sanitize_key( (string) Resanyar_Settings::get_bot( 'comments_status', 'all' ) );
		$mode   = sanitize_key( (string) Resanyar_Settings::get_bot( 'comments_mode', 'buttons' ) );
		$rows[] = array(
			'name'    => __( 'فیلتر دیدگاه‌ها', 'resanyar' ),
			'success' => true,
			'message' => sprintf(
				/* translators: 1: status filter label, 2: mode label. */
				__( 'دیدگاه‌های قابل ارسال: %1$s — حالت کار: %2$s', 'resanyar' ),
				'pending' === $status ? __( 'فقط در انتظار تأیید', 'resanyar' ) : __( 'همهٔ دیدگاه‌های جدید', 'resanyar' ),
				'notify' === $mode ? __( 'فقط اطلاع‌رسانی', 'resanyar' ) : __( 'همراه دکمه‌ها', 'resanyar' )
			),
		);

		$api = $this->api();
		if ( ! $api || '' !== $reason ) {
			return $rows;
		}

		$chats = $this->targets();
		if ( empty( $chats ) ) {
			$rows[] = array(
				'name'    => __( 'گفت‌وگوهای دریافت‌کننده', 'resanyar' ),
				'success' => false,
				'message' => __( 'هیچ گفت‌وگو یا کاربر مجازی ثبت نشده است؛ در بخش «دسترسی مجاز» شناسهٔ گفت‌وگو یا کاربر خود را وارد و ذخیره کنید.', 'resanyar' ),
			);
			return $rows;
		}

		$rows[] = array(
			'name'    => __( 'گفت‌وگوهای دریافت‌کننده', 'resanyar' ),
			'success' => true,
			'message' => sprintf(
				/* translators: %s: comma separated chat IDs. */
				__( 'اعلان به این شناسه‌ها فرستاده می‌شود: %s', 'resanyar' ),
				implode( '، ', array_map( 'strval', $chats ) )
			),
		);

		$text = '<b>' . esc_html__( 'تست اطلاع‌رسانی دیدگاه', 'resanyar' ) . '</b>' . "\n"
			. esc_html__( 'این یک پیام آزمایشی است؛ اگر آن را می‌بینید، ارسال دیدگاه‌های جدید به ربات درست کار می‌کند.', 'resanyar' );

		foreach ( $chats as $chat_id ) {
			$result = $api->send_message( $chat_id, $text );
			$ok     = ! empty( $result['success'] );
			if ( ! $ok ) {
				$error = isset( $result['error'] ) ? (string) $result['error'] : __( 'بدون جزئیات', 'resanyar' );
				Resanyar_Logger::error(
					sprintf(
						/* translators: 1: chat ID, 2: error reason. */
						__( 'ارسال پیام آزمایشی دیدگاه به گفت‌وگو ناموفق بود (گفت‌وگو: %1$s): %2$s', 'resanyar' ),
						(string) $chat_id,
						$error
					),
					'bot'
				);
			}
			$rows[] = array(
				'name'    => sprintf(
					/* translators: %s: chat ID. */
					__( 'ارسال تست به گفت‌وگوی %s', 'resanyar' ),
					(string) $chat_id
				),
				'success' => $ok,
				'message' => $ok
					? __( 'پیام آزمایشی فرستاده شد؛ پیام‌رسان را باز کنید.', 'resanyar' )
					: sprintf(
						/* translators: %s: error reason. */
						__( 'ارسال ناموفق بود: %s', 'resanyar' ),
						isset( $result['error'] ) ? (string) $result['error'] : __( 'بدون جزئیات', 'resanyar' )
					),
			);
		}

		return $rows;
	}

	/**
	 * Chat IDs that receive comment notifications.
	 *
	 * @return string[]
	 */
	protected function targets() {
		$chats = Resanyar_Settings::sanitize_id_list( (string) Resanyar_Settings::get_bot( 'allowed_chats', '' ) );

		// In Telegram and Bale a private chat ID equals the user ID, so the
		// allowed users also receive notifications in their private chat.
		$users = Resanyar_Settings::sanitize_id_list( (string) Resanyar_Settings::get_bot( 'allowed_users', '' ) );
		$chats = array_merge( $chats, $users );

		if ( empty( $chats ) ) {
			$platform = sanitize_key( (string) Resanyar_Settings::get_bot( 'platform', '' ) );
			foreach ( Resanyar_Settings::platform_channels( $platform ) as $channel ) {
				if ( ! empty( $channel['chat_id'] ) ) {
					$chats[] = (string) $channel['chat_id'];
				}
			}
		}

		return array_slice( array_values( array_unique( $chats ) ), 0, 10 );
	}

	/**
	 * Whether the comment should be skipped.
	 *
	 * @param WP_Comment $comment Comment.
	 * @return bool
	 */
	protected function should_skip( $comment ) {
		if ( ! $comment instanceof WP_Comment ) {
			return true;
		}

		if ( ! in_array( $comment->comment_type, array( '', 'comment' ), true ) ) {
			return true;
		}

		if ( in_array( (string) $comment->comment_approved, array( 'spam', 'trash' ), true ) ) {
			return true;
		}

		if ( get_comment_meta( $comment->comment_ID, self::BOT_META, true ) ) {
			return true;
		}

		// Comments created by the bot core itself (replies sent from the chat).
		if ( get_comment_meta( $comment->comment_ID, self::NOTIFIED_META, true ) ) {
			return true;
		}

		/**
		 * Filter whether a new comment should be skipped by the bot.
		 *
		 * @param bool       $skip    Whether to skip. Default false.
		 * @param WP_Comment $comment Comment being inserted.
		 */
		return (bool) apply_filters( 'resanyar_skip_comment_notification', false, $comment );
	}

	/**
	 * Whether a comment matches the configured notification status.
	 *
	 * @param WP_Comment $comment Comment.
	 * @return bool
	 */
	protected function matches_status( $comment ) {
		$status = sanitize_key( (string) Resanyar_Settings::get_bot( 'comments_status', 'all' ) );
		if ( 'pending' === $status ) {
			return '0' === (string) $comment->comment_approved;
		}

		return in_array( (string) $comment->comment_approved, array( '0', '1' ), true );
	}

	/**
	 * Notify about a newly inserted comment.
	 *
	 * @param int        $comment_id Comment ID.
	 * @param WP_Comment $comment    Comment object.
	 * @return void
	 */
	public function on_insert_comment( $comment_id, $comment ) {
		if ( self::$suppress ) {
			return;
		}

		$reason = $this->disabled_reason();
		if ( '' !== $reason ) {
			Resanyar_Logger::info(
				sprintf(
					/* translators: %s: reason. */
					__( 'اطلاع‌رسانی دیدگاه انجام نشد: %s', 'resanyar' ),
					$reason
				),
				'bot'
			);
			return;
		}

		if ( ! $comment instanceof WP_Comment || $this->should_skip( $comment ) ) {
			return;
		}

		if ( ! $this->matches_status( $comment ) ) {
			Resanyar_Logger::info(
				sprintf(
					/* translators: %d: comment ID. */
					__( 'اطلاع‌رسانی دیدگاه شمارهٔ %d انجام نشد: وضعیت دیدگاه با فیلتر انتخاب‌شده هم‌خوان نیست.', 'resanyar' ),
					(int) $comment_id
				),
				'bot'
			);
			return;
		}

		$this->notify( $comment );
	}

	/**
	 * Notify when a comment is approved later and was not notified yet.
	 *
	 * @param string     $new_status New status.
	 * @param string     $old_status Old status.
	 * @param WP_Comment $comment    Comment object.
	 * @return void
	 */
	public function on_transition_status( $new_status, $old_status, $comment ) {
		if ( self::$suppress ) {
			return;
		}

		if ( 'approve' !== $new_status ) {
			return;
		}

		if ( ! $this->is_enabled() || ! $comment instanceof WP_Comment ) {
			return;
		}

		if ( 'all' !== sanitize_key( (string) Resanyar_Settings::get_bot( 'comments_status', 'all' ) ) ) {
			return;
		}

		if ( $this->should_skip( $comment ) || get_comment_meta( $comment->comment_ID, self::NOTIFIED_META, true ) ) {
			return;
		}

		$this->notify( $comment );
	}

	/**
	 * Send the notification message for a comment.
	 *
	 * @param WP_Comment $comment Comment.
	 * @return void
	 */
	protected function notify( $comment ) {
		$api = $this->api();
		if ( ! $api ) {
			return;
		}

		if ( get_comment_meta( $comment->comment_ID, self::NOTIFIED_META, true ) ) {
			return;
		}

		$chats = $this->targets();
		if ( empty( $chats ) ) {
			Resanyar_Logger::warning(
				sprintf(
					/* translators: %d: comment ID. */
					__( 'اطلاع‌رسانی دیدگاه شمارهٔ %d انجام نشد: هیچ گفت‌وگو یا کاربر مجازی ثبت نشده است.', 'resanyar' ),
					(int) $comment->comment_ID
				),
				'bot'
			);
			return;
		}

		$post      = get_post( (int) $comment->comment_post_ID );
		$post_name = $post ? wp_strip_all_tags( get_the_title( $post ) ) : '';
		if ( mb_strlen( $post_name ) > 80 ) {
			$post_name = mb_substr( $post_name, 0, 79 ) . '…';
		}

		$author = trim( (string) $comment->comment_author );
		if ( '' === $author ) {
			$author = __( 'مهمان', 'resanyar' );
		}
		if ( mb_strlen( $author ) > 60 ) {
			$author = mb_substr( $author, 0, 59 ) . '…';
		}

		$body = wp_strip_all_tags( (string) $comment->comment_content );
		$body = trim( preg_replace( '/\s+/u', ' ', $body ) );
		if ( mb_strlen( $body ) > 500 ) {
			$body = mb_substr( $body, 0, 499 ) . '…';
		}

		$link = get_comment_link( $comment );
		$link = is_string( $link ) ? $link : '';

		$status_label = $this->status_label( $comment->comment_approved );

		$lines = array(
			'<b>' . esc_html__( 'دیدگاه جدید', 'resanyar' ) . '</b>',
			'<b>' . esc_html__( 'مطلب:', 'resanyar' ) . '</b> ' . esc_html( $post_name ),
			'<b>' . esc_html__( 'فرستنده:', 'resanyar' ) . '</b> ' . esc_html( $author ),
			'<b>' . esc_html__( 'وضعیت:', 'resanyar' ) . '</b> ' . esc_html( $status_label ),
		);
		if ( '' !== $body ) {
			$lines[] = '';
			$lines[] = esc_html( $body );
		}
		if ( '' !== $link ) {
			$lines[] = '';
			$lines[] = esc_html( $link );
		}

		$mode     = sanitize_key( (string) Resanyar_Settings::get_bot( 'comments_mode', 'buttons' ) );
		$keyboard = ( 'buttons' === $mode ) ? $this->keyboard( $comment ) : null;

		$sent = false;
		foreach ( $chats as $chat_id ) {
			$result = $api->send_message( $chat_id, implode( "\n", $lines ), $keyboard );
			if ( ! empty( $result['success'] ) ) {
				$sent = true;
			} else {
				$reason = isset( $result['error'] ) ? (string) $result['error'] : ( isset( $result['description'] ) ? (string) $result['description'] : '' );
				Resanyar_Logger::error(
					sprintf(
						/* translators: 1: chat ID, 2: error reason. */
						__( 'ارسال اطلاع‌رسانی دیدگاه به گفت‌وگو ناموفق بود (گفت‌وگو: %1$s): %2$s', 'resanyar' ),
						(string) $chat_id,
						'' !== $reason ? $reason : __( 'بدون جزئیات', 'resanyar' )
					),
					'bot'
				);
			}
		}

		// Only mark as notified when at least one chat received the message so
		// a failed send can be retried by approving/inserting again.
		if ( $sent ) {
			update_comment_meta( $comment->comment_ID, self::NOTIFIED_META, time() );
		}
	}

	/**
	 * Inline keyboard for a comment notification.
	 *
	 * @param WP_Comment $comment Comment.
	 * @return array
	 */
	protected function keyboard( $comment ) {
		$id = (int) $comment->comment_ID;

		// Every comment shows the full set of moderation actions, whatever its
		// current status, so the admin always sees the same buttons.
		return array(
			array(
				array(
					'text'          => __( '✅ تأیید', 'resanyar' ),
					'callback_data' => 'rsncm:approve:' . $id,
				),
				array(
					'text'          => __( '⛔ رد', 'resanyar' ),
					'callback_data' => 'rsncm:hold:' . $id,
				),
			),
			array(
				array(
					'text'          => __( '🚫 اسپم', 'resanyar' ),
					'callback_data' => 'rsncm:spam:' . $id,
				),
				array(
					'text'          => __( '🗑 حذف', 'resanyar' ),
					'callback_data' => 'rsncm:trash:' . $id,
				),
			),
			array(
				array(
					'text'          => __( '💬 پاسخ', 'resanyar' ),
					'callback_data' => 'rsncm:reply:' . $id,
				),
			),
		);
	}

	/**
	 * Apply a moderation action to a comment and verify the stored result.
	 *
	 * Runs with notifications suppressed so moving a comment between states
	 * never re-sends it to the chat.
	 *
	 * @param string     $action  One of approve, hold, spam or trash.
	 * @param WP_Comment $comment Comment.
	 * @return array{success:bool,message:string,status:string}
	 */
	protected function apply_action( $action, $comment ) {
		$id      = (int) $comment->comment_ID;
		$current = (string) $comment->comment_approved;

		$targets = array(
			'approve' => '1',
			'hold'    => '0',
			'spam'    => 'spam',
			'trash'   => 'trash',
		);

		if ( ! isset( $targets[ $action ] ) ) {
			return array(
				'success' => false,
				'message' => __( 'عملیات نامعتبر است.', 'resanyar' ),
				'status'  => $current,
			);
		}

		$target = $targets[ $action ];

		if ( $current === $target ) {
			return array(
				'success' => true,
				'message' => $this->status_message( $action, true ),
				'status'  => $current,
			);
		}

		$previous_suppress = self::$suppress;
		self::$suppress    = true;
		try {
			switch ( $action ) {
				case 'approve':
					wp_set_comment_status( $id, 'approve' );
					break;
				case 'hold':
					wp_set_comment_status( $id, 'hold' );
					break;
				case 'spam':
					wp_spam_comment( $id );
					break;
				case 'trash':
					wp_trash_comment( $id );
					break;
			}
		} finally {
			self::$suppress = $previous_suppress;
		}

		clean_comment_cache( $id );
		$fresh  = get_comment( $id );
		$status = $fresh instanceof WP_Comment ? (string) $fresh->comment_approved : '';
		$ok     = ( $status === $target );

		return array(
			'success' => $ok,
			'message' => $this->status_message( $action, $ok ),
			'status'  => $status,
		);
	}

	/**
	 * Result message for a moderation action.
	 *
	 * @param string $action  Action key.
	 * @param bool   $success Whether it succeeded.
	 * @return string
	 */
	protected function status_message( $action, $success ) {
		if ( ! $success ) {
			switch ( $action ) {
				case 'approve':
					return __( 'تأیید دیدگاه ممکن نشد.', 'resanyar' );
				case 'hold':
					return __( 'رد دیدگاه ممکن نشد.', 'resanyar' );
				case 'spam':
					return __( 'علامت‌زدن به‌عنوان اسپم ممکن نشد.', 'resanyar' );
				case 'trash':
					return __( 'حذف دیدگاه ممکن نشد.', 'resanyar' );
				default:
					return __( 'انجام این عملیات ممکن نشد.', 'resanyar' );
			}
		}

		switch ( $action ) {
			case 'approve':
				return __( 'دیدگاه تأیید شد.', 'resanyar' );
			case 'hold':
				return __( 'دیدگاه رد شد و در حالت در انتظار تأیید قرار گرفت.', 'resanyar' );
			case 'spam':
				return __( 'دیدگاه به‌عنوان اسپم علامت خورد.', 'resanyar' );
			case 'trash':
				return __( 'دیدگاه به زباله‌دان منتقل شد.', 'resanyar' );
			default:
				return __( 'انجام شد.', 'resanyar' );
		}
	}

	/**
	 * Human readable label for a comment status value.
	 *
	 * @param string $status comment_approved value.
	 * @return string
	 */
	protected function status_label( $status ) {
		switch ( (string) $status ) {
			case '1':
				return __( 'تأییدشده', 'resanyar' );
			case '0':
				return __( 'در انتظار تأیید', 'resanyar' );
			case 'spam':
				return __( 'اسپم', 'resanyar' );
			case 'trash':
				return __( 'حذف‌شده (زباله‌دان)', 'resanyar' );
			default:
				return __( 'نامشخص', 'resanyar' );
		}
	}

	/**
	 * Handle an inline button press of this module.
	 *
	 * @param Resanyar_Bot_Api $api        Bot API.
	 * @param string           $platform   Platform key.
	 * @param int              $chat_id    Chat ID.
	 * @param int              $user_id    User ID.
	 * @param int              $message_id Message ID.
	 * @param string           $data       Callback data.
	 * @param string           $query_id   Callback query ID.
	 * @return void
	 */
	public function handle_callback( Resanyar_Bot_Api $api, $platform, $chat_id, $user_id, $message_id, $data, $query_id ) {
		if ( ! Resanyar_Settings::get_bot( 'comments_enabled', 0 ) ) {
			$api->answer_callback( $query_id, __( 'مدیریت دیدگاه‌ها خاموش است.', 'resanyar' ) );
			return;
		}

		if ( 'buttons' !== sanitize_key( (string) Resanyar_Settings::get_bot( 'comments_mode', 'buttons' ) ) ) {
			$api->answer_callback( $query_id, __( 'حالت اطلاع‌رسانی فعال است.', 'resanyar' ) );
			return;
		}

		$rest   = substr( (string) $data, strlen( 'rsncm:' ) );
		$parts  = explode( ':', $rest, 2 );
		$action = isset( $parts[0] ) ? sanitize_key( $parts[0] ) : '';
		$id     = isset( $parts[1] ) ? absint( $parts[1] ) : 0;

		if ( 'cancel' === $action ) {
			$this->bot->clear_state( $platform, $chat_id, $user_id );
			$api->answer_callback( $query_id, __( 'لغو شد.', 'resanyar' ) );
			return;
		}

		if ( $id <= 0 ) {
			$api->answer_callback( $query_id );
			return;
		}

		$comment = get_comment( $id );
		if ( ! $comment instanceof WP_Comment ) {
			$api->answer_callback( $query_id, __( 'دیدگاه یافت نشد.', 'resanyar' ) );
			return;
		}

		if ( 'reply' === $action ) {
			$this->bot->set_state(
				$platform,
				$chat_id,
				$user_id,
				array(
					'flow'       => 'comment_reply',
					'comment_id' => (int) $comment->comment_ID,
				)
			);
			$api->answer_callback( $query_id );
			$api->send_message(
				$chat_id,
				esc_html__( 'متن پاسخ را بفرستید. برای لغو /cancel را ارسال کنید.', 'resanyar' ),
				array(
					array(
						array(
							'text'          => __( 'انصراف', 'resanyar' ),
							'callback_data' => 'rsncm:cancel:0',
						),
					),
				)
			);
			return;
		}

		$outcome = $this->apply_action( $action, $comment );
		if ( ! $outcome['success'] ) {
			$api->answer_callback( $query_id, $outcome['message'] );
			return;
		}

		$api->answer_callback( $query_id, $outcome['message'] );

		$text = '<b>' . esc_html( $outcome['message'] ) . '</b>' . "\n" . sprintf(
			/* translators: 1: comment ID, 2: status label. */
			esc_html__( 'شناسهٔ دیدگاه: %1$d' . "\n" . 'وضعیت فعلی: %2$s', 'resanyar' ),
			$id,
			esc_html( $this->status_label( $outcome['status'] ) )
		);

		// Approve and reject keep the buttons so the decision can be changed;
		// spam and trash are final from the chat and receive a plain receipt.
		$keyboard = in_array( $action, array( 'approve', 'hold' ), true ) ? $this->keyboard( $comment ) : array();

		$api->edit_message( $chat_id, $message_id, $text, $keyboard );
	}

	/**
	 * Handle the reply text while in the comment reply flow.
	 *
	 * @param Resanyar_Bot_Api $api      Bot API.
	 * @param string           $platform Platform key.
	 * @param int              $chat_id  Chat ID.
	 * @param int              $user_id  User ID.
	 * @param string           $text     Reply text.
	 * @param array            $state    Conversation state.
	 * @return void
	 */
	public function handle_reply_text( Resanyar_Bot_Api $api, $platform, $chat_id, $user_id, $text, array $state ) {
		$comment_id = isset( $state['comment_id'] ) ? absint( $state['comment_id'] ) : 0;
		$parent     = $comment_id ? get_comment( $comment_id ) : null;

		if ( ! $parent instanceof WP_Comment ) {
			$this->bot->clear_state( $platform, $chat_id, $user_id );
			$api->send_message( $chat_id, esc_html__( 'دیدگاه مورد نظر یافت نشد.', 'resanyar' ) );
			return;
		}

		$content = sanitize_textarea_field( wp_unslash( (string) $text ) );
		if ( '' === trim( $content ) ) {
			$api->send_message( $chat_id, esc_html__( 'متن پاسخ خالی است.', 'resanyar' ) );
			return;
		}
		if ( mb_strlen( $content ) > 5000 ) {
			$content = mb_substr( $content, 0, 5000 );
		}

		$admin_id = $this->bot->admin_user_id();
		if ( ! $admin_id ) {
			$api->send_message( $chat_id, esc_html__( 'نویسندهٔ معتبری برای پاسخ یافت نشد.', 'resanyar' ) );
			return;
		}

		$user = get_userdata( $admin_id );
		if ( ! $user ) {
			$api->send_message( $chat_id, esc_html__( 'نویسندهٔ معتبری برای پاسخ یافت نشد.', 'resanyar' ) );
			return;
		}

		// Do not announce the bot's own reply back to the chat.
		$previous_suppress = self::$suppress;
		self::$suppress    = true;
		try {
			$reply_id = wp_insert_comment(
				array(
					'comment_post_ID'      => (int) $parent->comment_post_ID,
					'comment_parent'       => (int) $parent->comment_ID,
					'comment_content'      => $content,
					'comment_author'       => $user->display_name,
					'comment_author_email' => $user->user_email,
					'comment_author_url'   => '',
					'user_id'              => (int) $admin_id,
					'comment_approved'     => 1,
					'comment_type'         => 'comment',
				)
			);
		} finally {
			self::$suppress = $previous_suppress;
		}

		if ( ! $reply_id ) {
			$api->send_message( $chat_id, esc_html__( 'ثبت پاسخ ناموفق بود.', 'resanyar' ) );
			return;
		}

		update_comment_meta( $reply_id, self::BOT_META, 1 );
		update_comment_meta( $reply_id, self::NOTIFIED_META, time() );
		$this->bot->clear_state( $platform, $chat_id, $user_id );

		$api->send_message(
			$chat_id,
			sprintf(
				/* translators: %d: reply comment ID. */
				esc_html__( 'پاسخ ثبت شد (شناسه: %d).', 'resanyar' ),
				(int) $reply_id
			)
		);
	}
}
