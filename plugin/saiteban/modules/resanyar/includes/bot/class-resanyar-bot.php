<?php
/**
 * Secure bot core: REST webhook, secret verification, allow-list, rate limit
 * and conversation state. Publish and comment modules plug into this class.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bot core.
 */
class Resanyar_Bot {

	const REST_NAMESPACE = 'resanyar/v1';

	/**
	 * Transient prefix for conversation state.
	 */
	const STATE_PREFIX = 'resanyar_bot_state_';

	/**
	 * Conversation state lifetime in seconds.
	 */
	const STATE_TTL = 900;

	/**
	 * Maximum requests per minute from one IP address.
	 */
	const RATE_LIMIT = 120;

	/**
	 * Maximum accepted webhook body size in bytes.
	 */
	const MAX_BODY = 524288;

	/**
	 * Publish module.
	 *
	 * @var Resanyar_Bot_Publish
	 */
	public $publish;

	/**
	 * Comment module.
	 *
	 * @var Resanyar_Comments
	 */
	public $comments;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );

		$this->publish  = new Resanyar_Bot_Publish( $this );
		$this->comments = new Resanyar_Comments( $this );
	}

	/**
	 * Register the webhook route.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/bot/(?P<platform>[a-z]+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_webhook' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Public webhook endpoint URL for a platform.
	 *
	 * @param string $platform Platform key.
	 * @param bool   $with_secret Include the secret query argument.
	 * @return string
	 */
	public static function webhook_url( $platform, $with_secret = false ) {
		$url = rest_url( self::REST_NAMESPACE . '/bot/' . sanitize_key( $platform ) );
		if ( $with_secret ) {
			$secret = (string) Resanyar_Settings::get_bot( 'webhook_secret', '' );
			if ( '' !== $secret ) {
				$url = add_query_arg( 'secret', rawurlencode( $secret ), $url );
			}
		}
		return $url;
	}

	/**
	 * Handle an incoming webhook update.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_webhook( $request ) {
		$platform = sanitize_key( (string) $request->get_param( 'platform' ) );

		if ( ! $this->verify_request( $request, $platform ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 403 );
		}

		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( $this->is_rate_limited( $platform, $ip ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 429 );
		}

		$body = (string) $request->get_body();
		if ( '' === $body || strlen( $body ) > self::MAX_BODY ) {
			return new WP_REST_Response( array( 'ok' => false ), 400 );
		}

		$update = json_decode( $body, true, 20 );
		if ( ! is_array( $update ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 400 );
		}

		try {
			$this->handle_update( $platform, $update );
		} catch ( \Throwable $exception ) {
			Resanyar_Logger::error(
				sprintf(
					/* translators: %s: error message. */
					__( 'خطا در پردازش پیام ربات: %s', 'resanyar' ),
					Resanyar_Logger::redact( $exception->getMessage() )
				),
				$platform
			);
		}

		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Verify that the bot is enabled, the platform matches and the secret is valid.
	 *
	 * @param WP_REST_Request $request  Request.
	 * @param string          $platform Platform from the route.
	 * @return bool
	 */
	protected function verify_request( $request, $platform ) {
		$bot = Resanyar_Settings::bot();

		if ( empty( $bot['enabled'] ) ) {
			return false;
		}

		$configured_platform = sanitize_key( isset( $bot['platform'] ) ? $bot['platform'] : '' );
		if ( '' === $configured_platform || $configured_platform !== $platform ) {
			return false;
		}

		if ( ! in_array( $platform, Resanyar_Settings::bot_platform_keys(), true ) ) {
			return false;
		}

		$secret = isset( $bot['webhook_secret'] ) ? (string) $bot['webhook_secret'] : '';
		if ( strlen( $secret ) < 20 ) {
			return false;
		}

		$provided = '';

		$header = $request->get_header( 'x_telegram_bot_api_secret_token' );
		if ( empty( $header ) ) {
			$header = $request->get_header( 'x-resanyar-secret' );
		}
		if ( ! empty( $header ) ) {
			$provided = (string) $header;
		} else {
			$query = $request->get_param( 'secret' );
			if ( is_string( $query ) && '' !== $query ) {
				$provided = $query;
			}
		}

		if ( '' === $provided ) {
			return false;
		}

		return hash_equals( $secret, $provided );
	}

	/**
	 * Simple per-IP rate limiting.
	 *
	 * @param string $platform Platform key.
	 * @param string $ip       Client IP.
	 * @return bool True when the limit is exceeded.
	 */
	protected function is_rate_limited( $platform, $ip ) {
		if ( '' === $ip ) {
			return false;
		}

		$key   = 'resanyar_bot_rl_' . md5( $platform . '|' . $ip );
		$count = (int) get_transient( $key );
		if ( $count >= self::RATE_LIMIT ) {
			return true;
		}

		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
		return false;
	}

	/**
	 * Whether a user/chat pair is allowed to use the bot.
	 *
	 * Both lists must be configured: an empty allow-list denies everyone.
	 *
	 * @param string $platform Platform key.
	 * @param int    $user_id  Sender user ID.
	 * @param int    $chat_id  Chat ID.
	 * @return bool
	 */
	public function is_allowed( $platform, $user_id, $chat_id ) {
		$bot   = Resanyar_Settings::bot();
		$users = Resanyar_Settings::sanitize_id_list( isset( $bot['allowed_users'] ) ? $bot['allowed_users'] : '' );
		$chats = Resanyar_Settings::sanitize_id_list( isset( $bot['allowed_chats'] ) ? $bot['allowed_chats'] : '' );

		if ( empty( $users ) && empty( $chats ) ) {
			return false;
		}

		$user_key = (string) (int) $user_id;
		$chat_key = (string) (int) $chat_id;

		if ( in_array( $user_key, $users, true ) || in_array( $chat_key, $chats, true ) ) {
			return true;
		}

		Resanyar_Logger::warning(
			sprintf(
				/* translators: 1: user ID, 2: chat ID. */
				__( 'درخواست ربات از کاربر %1$d در گفت‌وگوی %2$d رد شد (خارج از فهرست مجاز).', 'resanyar' ),
				$user_id,
				$chat_id
			),
			$platform
		);

		return false;
	}

	/**
	 * Conversation state transient key.
	 *
	 * @param string $platform Platform key.
	 * @param int    $chat_id  Chat ID.
	 * @param int    $user_id  User ID.
	 * @return string
	 */
	protected function state_key( $platform, $chat_id, $user_id ) {
		return self::STATE_PREFIX . md5( $platform . '|' . (int) $chat_id . '|' . (int) $user_id );
	}

	/**
	 * Read conversation state.
	 *
	 * @param string $platform Platform key.
	 * @param int    $chat_id  Chat ID.
	 * @param int    $user_id  User ID.
	 * @return array
	 */
	public function get_state( $platform, $chat_id, $user_id ) {
		$state = get_transient( $this->state_key( $platform, $chat_id, $user_id ) );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Store conversation state.
	 *
	 * @param string $platform Platform key.
	 * @param int    $chat_id  Chat ID.
	 * @param int    $user_id  User ID.
	 * @param array  $state    State data.
	 * @return void
	 */
	public function set_state( $platform, $chat_id, $user_id, array $state ) {
		set_transient( $this->state_key( $platform, $chat_id, $user_id ), $state, self::STATE_TTL );
	}

	/**
	 * Clear conversation state.
	 *
	 * @param string $platform Platform key.
	 * @param int    $chat_id  Chat ID.
	 * @param int    $user_id  User ID.
	 * @return void
	 */
	public function clear_state( $platform, $chat_id, $user_id ) {
		delete_transient( $this->state_key( $platform, $chat_id, $user_id ) );
	}

	/**
	 * First administrator (or the configured bot author) used for created content.
	 *
	 * @return int User ID or 0.
	 */
	public function admin_user_id() {
		static $cached = null;
		if ( null !== $cached ) {
			return $cached;
		}

		$configured = absint( Resanyar_Settings::get_bot( 'author', 0 ) );
		if ( $configured && get_userdata( $configured ) ) {
			$cached = $configured;
			return $cached;
		}

		$users = get_users(
			array(
				'role'    => 'administrator',
				'number'  => 1,
				'orderby' => 'ID',
				'order'   => 'ASC',
				'fields'  => 'ID',
			)
		);

		$cached = $users ? (int) $users[0] : 0;
		return $cached;
	}

	/**
	 * Route one decoded update to the right module.
	 *
	 * @param string $platform Platform key.
	 * @param array  $update   Decoded update.
	 * @return void
	 */
	protected function handle_update( $platform, array $update ) {
		$api = Resanyar_Bot_Api::for_platform( $platform );
		if ( ! $api ) {
			return;
		}

		if ( isset( $update['callback_query'] ) && is_array( $update['callback_query'] ) ) {
			$this->handle_callback_query( $api, $platform, $update['callback_query'] );
			return;
		}

		if ( ! isset( $update['message'] ) || ! is_array( $update['message'] ) ) {
			return;
		}

		$message = $update['message'];
		$user_id = isset( $message['from']['id'] ) ? (int) $message['from']['id'] : 0;
		$chat_id = isset( $message['chat']['id'] ) ? (int) $message['chat']['id'] : 0;

		if ( $user_id <= 0 || $chat_id <= 0 || ! empty( $message['from']['is_bot'] ) ) {
			return;
		}

		$text = isset( $message['text'] ) && is_string( $message['text'] ) ? trim( $message['text'] ) : '';

		if ( ! $this->is_allowed( $platform, $user_id, $chat_id ) ) {
			$this->maybe_send_setup_hint( $api, $chat_id, $user_id, $text );
			return;
		}

		if ( '' !== $text && '/' === $text[0] ) {
			$this->handle_command( $api, $platform, $chat_id, $user_id, $text );
			return;
		}

		$state = $this->get_state( $platform, $chat_id, $user_id );
		$flow  = isset( $state['flow'] ) ? $state['flow'] : '';

		if ( 'comment_reply' === $flow && '' !== $text && $this->comments->is_enabled() ) {
			$this->comments->handle_reply_text( $api, $platform, $chat_id, $user_id, $text, $state );
			return;
		}

		$has_photo = ! empty( $message['photo'] ) && is_array( $message['photo'] );
		$has_image_doc = ! $has_photo
			&& ! empty( $message['document'] ) && is_array( $message['document'] )
			&& isset( $message['document']['mime_type'] )
			&& 0 === strpos( strtolower( (string) $message['document']['mime_type'] ), 'image/' );

		if ( 'publish' === $flow && ( $has_photo || $has_image_doc ) ) {
			if ( ! $this->publish->is_enabled() ) {
				$api->send_message( $chat_id, esc_html__( 'قابلیت انتشار از پیام‌رسان در تنظیمات خاموش است.', 'resanyar' ) );
				return;
			}
			if ( isset( $state['step'] ) && 'image' === $state['step'] ) {
				$this->publish->handle_photo( $api, $platform, $chat_id, $user_id, $message, $state );
				return;
			}
		}

		if ( '' !== $text ) {
			if ( ! $this->publish->is_enabled() ) {
				$api->send_message( $chat_id, esc_html__( 'قابلیت انتشار از پیام‌رسان در تنظیمات خاموش است. برای دیدن راهنما و وضعیت قابلیت‌ها /help را بفرستید.', 'resanyar' ) );
				return;
			}
			$this->publish->start( $api, $platform, $chat_id, $user_id, $text );
			return;
		}

		if ( ! empty( $message['photo'] ) && $this->publish->is_enabled() ) {
			$api->send_message( $chat_id, esc_html__( 'ابتدا متن مطلب را بفرستید، سپس تصویر را اضافه کنید.', 'resanyar' ) );
		}
	}

	/**
	 * When no allow-list is configured yet, reply to /start, /help and /id with
	 * the sender's own IDs so the administrator can finish the setup. Once a
	 * list exists, unknown senders stay ignored.
	 *
	 * @param Resanyar_Bot_Api $api     Bot API client.
	 * @param int              $chat_id Chat ID.
	 * @param int              $user_id User ID.
	 * @param string           $text    Incoming text.
	 * @return void
	 */
	protected function maybe_send_setup_hint( $api, $chat_id, $user_id, $text ) {
		$bot   = Resanyar_Settings::bot();
		$users = Resanyar_Settings::sanitize_id_list( isset( $bot['allowed_users'] ) ? $bot['allowed_users'] : '' );
		$chats = Resanyar_Settings::sanitize_id_list( isset( $bot['allowed_chats'] ) ? $bot['allowed_chats'] : '' );

		if ( ! empty( $users ) || ! empty( $chats ) ) {
			return;
		}

		if ( ! preg_match( '#^/(start|help|id)(?:@\S+)?#i', trim( (string) $text ) ) ) {
			return;
		}

		$api->send_message(
			$chat_id,
			sprintf(
				/* translators: 1: user ID, 2: chat ID. */
				__( 'ربات هنوز برای کسی مجاز نشده است. در پیشخوان وردپرس، صفحهٔ «ربات»، شناسه‌های زیر را در فهرست مجاز وارد و ذخیره کنید:' . "\n\n" . 'شناسهٔ کاربر: <code>%1$d</code>' . "\n" . 'شناسهٔ گفت‌وگو: <code>%2$d</code>', 'resanyar' ),
				$user_id,
				$chat_id
			)
		);
	}

	/**
	 * Handle a callback query (inline button press).
	 *
	 * @param Resanyar_Bot_Api $api   Bot API client.
	 * @param string           $platform Platform key.
	 * @param array            $query Callback query data.
	 * @return void
	 */
	protected function handle_callback_query( $api, $platform, array $query ) {
		$user_id    = isset( $query['from']['id'] ) ? (int) $query['from']['id'] : 0;
		$chat_id    = isset( $query['message']['chat']['id'] ) ? (int) $query['message']['chat']['id'] : 0;
		$message_id = isset( $query['message']['message_id'] ) ? (int) $query['message']['message_id'] : 0;
		$query_id   = isset( $query['id'] ) ? sanitize_text_field( (string) $query['id'] ) : '';
		$data       = isset( $query['data'] ) && is_string( $query['data'] ) ? trim( $query['data'] ) : '';

		// Some updates (very old messages or inline mode) omit message.chat;
		// in a private chat the chat ID equals the user ID.
		if ( $chat_id <= 0 ) {
			$chat_id = $user_id;
		}

		if ( '' === $query_id || '' === $data || $user_id <= 0 || $chat_id <= 0 ) {
			return;
		}

		if ( ! $this->is_allowed( $platform, $user_id, $chat_id ) ) {
			$api->answer_callback( $query_id, __( 'دسترسی ندارید.', 'resanyar' ) );
			return;
		}

		if ( 0 === strpos( $data, 'rsnhelp:' ) ) {
			$this->handle_help_callback( $api, $platform, $chat_id, $user_id, $message_id, $data, $query_id );
			return;
		}

		if ( 0 === strpos( $data, 'rsnpub:' ) ) {
			if ( ! $this->publish->is_enabled() ) {
				$api->answer_callback( $query_id, __( 'این قابلیت خاموش است.', 'resanyar' ) );
				return;
			}
			$this->publish->handle_callback( $api, $platform, $chat_id, $user_id, $message_id, $data, $query_id );
			return;
		}

		if ( 0 === strpos( $data, 'rsncm:' ) ) {
			$this->comments->handle_callback( $api, $platform, $chat_id, $user_id, $message_id, $data, $query_id );
			return;
		}

		$api->answer_callback( $query_id );
	}

	/**
	 * Handle bot commands.
	 *
	 * @param Resanyar_Bot_Api $api      Bot API client.
	 * @param string           $platform Platform key.
	 * @param int              $chat_id  Chat ID.
	 * @param int              $user_id  User ID.
	 * @param string           $text     Message text.
	 * @return void
	 */
	protected function handle_command( $api, $platform, $chat_id, $user_id, $text ) {
		if ( ! preg_match( '#^/([a-zA-Z0-9_]+)(?:@\S+)?#', $text, $matches ) ) {
			return;
		}

		$command = strtolower( $matches[1] );

		switch ( $command ) {
			case 'start':
			case 'help':
				$this->clear_state( $platform, $chat_id, $user_id );
				$api->send_message( $chat_id, $this->help_text(), $this->main_keyboard() );
				break;

			case 'cancel':
				$this->clear_state( $platform, $chat_id, $user_id );
				$api->send_message( $chat_id, esc_html__( 'عملیات جاری لغو شد.', 'resanyar' ) );
				break;

			case 'new':
				$this->clear_state( $platform, $chat_id, $user_id );
				if ( ! $this->publish->is_enabled() ) {
					$api->send_message( $chat_id, esc_html__( 'قابلیت انتشار از پیام‌رسان در تنظیمات خاموش است.', 'resanyar' ) );
					break;
				}
				$api->send_message( $chat_id, esc_html__( 'متن مطلب جدید را بفرستید. خط اول به‌عنوان عنوان استفاده می‌شود.', 'resanyar' ) );
				break;

			case 'id':
				$api->send_message( $chat_id, $this->id_text( $user_id, $chat_id ) );
				break;

			default:
				$api->send_message( $chat_id, esc_html__( 'دستور شناخته نشد. برای دیدن راهنما /help را بفرستید.', 'resanyar' ) );
		}
	}

	/**
	 * Publish the bot command list to the platform so it appears in the chat menu.
	 *
	 * @return void
	 */
	public static function register_commands() {
		$result = self::sync_commands();
		return ! empty( $result['success'] );
	}

	/**
	 * Command definitions published to the messenger.
	 *
	 * @return array
	 */
	public static function commands() {
		return array(
			array(
				'command'     => 'start',
				'description' => __( 'شروع و منوی ربات', 'resanyar' ),
			),
			array(
				'command'     => 'new',
				'description' => __( 'ساخت مطلب جدید', 'resanyar' ),
			),
			array(
				'command'     => 'help',
				'description' => __( 'راهنمای ربات', 'resanyar' ),
			),
			array(
				'command'     => 'id',
				'description' => __( 'شناسهٔ من', 'resanyar' ),
			),
			array(
				'command'     => 'cancel',
				'description' => __( 'لغو عملیات جاری', 'resanyar' ),
			),
		);
	}

	/**
	 * Publish the command menu for the configured bot platform.
	 *
	 * @return array Bot API result.
	 */
	public static function sync_commands() {
		$api = self::configured_api();
		if ( ! $api ) {
			return array(
				'success' => false,
				'error'   => __( 'ربات فعال نیست یا توکن پلتفرم ثبت نشده است.', 'resanyar' ),
			);
		}

		return $api->set_commands( self::commands() );
	}

	/**
	 * Bot API client for the currently configured, enabled bot.
	 *
	 * @return Resanyar_Bot_Api|null
	 */
	public static function configured_api() {
		if ( empty( Resanyar_Settings::get_bot( 'enabled', 0 ) ) ) {
			return null;
		}

		$platform = sanitize_key( (string) Resanyar_Settings::get_bot( 'platform', '' ) );
		if ( '' === $platform ) {
			return null;
		}

		return Resanyar_Bot_Api::for_platform( $platform );
	}

	/**
	 * Public webhook URL of the configured bot (including the secret).
	 *
	 * @return string Empty string when the platform/secret is missing.
	 */
	public static function configured_webhook_url() {
		$platform = sanitize_key( (string) Resanyar_Settings::get_bot( 'platform', '' ) );
		$secret   = (string) Resanyar_Settings::get_bot( 'webhook_secret', '' );

		if ( '' === $platform || strlen( $secret ) < 20 ) {
			return '';
		}

		return self::webhook_url( $platform, true );
	}

	/**
	 * Register the webhook URL and command menu with the messenger.
	 *
	 * @return array{ok:bool,error:string}
	 */
	public static function sync_webhook() {
		$api = self::configured_api();
		if ( ! $api ) {
			return array(
				'ok'    => false,
				'error' => __( 'ربات فعال نیست یا توکن پلتفرم ثبت نشده است.', 'resanyar' ),
			);
		}

		$url = self::configured_webhook_url();
		if ( '' === $url ) {
			return array(
				'ok'    => false,
				'error' => __( 'پلتفرم یا کد امنیتی وب‌هوک تنظیم نشده است.', 'resanyar' ),
			);
		}

		$webhook = $api->set_webhook( $url );
		if ( empty( $webhook['success'] ) ) {
			return array(
				'ok'    => false,
				'error' => isset( $webhook['error'] ) ? (string) $webhook['error'] : __( 'ثبت وب‌هوک ناموفق بود.', 'resanyar' ),
			);
		}

		// Commands are a nice-to-have; keep the webhook even when they fail.
		$api->set_commands( self::commands() );

		return array(
			'ok'    => true,
			'error' => '',
		);
	}

	/**
	 * Send the main button menu to a chat (used by the admin test button).
	 *
	 * @param Resanyar_Bot_Api $api     Bot API client.
	 * @param int|string       $chat_id Target chat.
	 * @return array Bot API result.
	 */
	public function send_main_menu( Resanyar_Bot_Api $api, $chat_id ) {
		return $api->send_message( $chat_id, $this->help_text(), $this->main_keyboard() );
	}

	/**
	 * Handle a callback query from the bot menu.
	 *
	 * @param Resanyar_Bot_Api $api        Bot API client.
	 * @param string           $platform   Platform key.
	 * @param int              $chat_id    Chat ID.
	 * @param int              $user_id    User ID.
	 * @param int              $message_id Message ID.
	 * @param string           $data       Callback data.
	 * @param string           $query_id   Callback query ID.
	 * @return void
	 */
	protected function handle_help_callback( $api, $platform, $chat_id, $user_id, $message_id, $data, $query_id ) {
		$action = substr( (string) $data, strlen( 'rsnhelp:' ) );

		if ( 'new' === $action ) {
			if ( ! $this->publish->is_enabled() ) {
				$api->answer_callback( $query_id, __( 'انتشار از پیام‌رسان خاموش است.', 'resanyar' ) );
				return;
			}
			$this->clear_state( $platform, $chat_id, $user_id );
			$api->answer_callback( $query_id, __( 'متن مطلب را بفرستید.', 'resanyar' ) );
			$api->send_message( $chat_id, esc_html__( 'متن مطلب جدید را بفرستید. خط اول به‌عنوان عنوان استفاده می‌شود.', 'resanyar' ) );
			return;
		}

		if ( 'id' === $action ) {
			$api->answer_callback( $query_id );
			$api->edit_message( $chat_id, $message_id, $this->id_text( $user_id, $chat_id ), $this->back_keyboard() );
			return;
		}

		$screens = array(
			'guide'    => $this->guide_text(),
			'comments' => $this->comments_text(),
			'status'   => $this->status_text(),
		);

		$api->answer_callback( $query_id );

		if ( isset( $screens[ $action ] ) ) {
			$api->edit_message( $chat_id, $message_id, $screens[ $action ], $this->back_keyboard() );
			return;
		}

		$api->edit_message( $chat_id, $message_id, $this->help_text(), $this->main_keyboard() );
	}

	/**
	 * Whether the publish feature is usable.
	 *
	 * @return bool
	 */
	protected function publish_ready() {
		return $this->publish->is_enabled();
	}

	/**
	 * Whether the comments feature is usable.
	 *
	 * @return bool
	 */
	protected function comments_ready() {
		return $this->comments->is_enabled();
	}

	/**
	 * Configured bot platform label.
	 *
	 * @return string
	 */
	protected function platform_label() {
		$platform = sanitize_key( (string) Resanyar_Settings::get_bot( 'platform', '' ) );
		$names    = array(
			'bale'     => __( 'بله', 'resanyar' ),
			'telegram' => __( 'تلگرام', 'resanyar' ),
		);

		return isset( $names[ $platform ] ) ? $names[ $platform ] : '';
	}

	/**
	 * User and chat ID text.
	 *
	 * @param int $user_id User ID.
	 * @param int $chat_id Chat ID.
	 * @return string
	 */
	protected function id_text( $user_id, $chat_id ) {
		return sprintf(
			/* translators: 1: user ID, 2: chat ID. */
			__( 'شناسهٔ کاربر: <code>%1$d</code>' . "\n" . 'شناسهٔ گفت‌وگو: <code>%2$d</code>', 'resanyar' ),
			$user_id,
			$chat_id
		);
	}

	/**
	 * Inline keyboard shown with the main help message.
	 *
	 * @return array
	 */
	protected function main_keyboard() {
		$rows = array();

		if ( $this->publish_ready() ) {
			$rows[] = array(
				array(
					'text'          => __( '📝 ساخت مطلب جدید', 'resanyar' ),
					'callback_data' => 'rsnhelp:new',
				),
			);
		}

		$rows[] = array(
			array(
				'text'          => __( '📖 راهنمای گام‌به‌گام', 'resanyar' ),
				'callback_data' => 'rsnhelp:guide',
			),
			array(
				'text'          => __( '💬 مدیریت دیدگاه‌ها', 'resanyar' ),
				'callback_data' => 'rsnhelp:comments',
			),
		);

		$rows[] = array(
			array(
				'text'          => __( '⚙️ وضعیت قابلیت‌ها', 'resanyar' ),
				'callback_data' => 'rsnhelp:status',
			),
			array(
				'text'          => __( '🆔 شناسهٔ من', 'resanyar' ),
				'callback_data' => 'rsnhelp:id',
			),
		);

		return $rows;
	}

	/**
	 * Inline keyboard used to return to the main menu.
	 *
	 * @return array
	 */
	protected function back_keyboard() {
		return array(
			array(
				array(
					'text'          => __( '🔙 بازگشت به منو', 'resanyar' ),
					'callback_data' => 'rsnhelp:menu',
				),
			),
		);
	}

	/**
	 * Help message text.
	 *
	 * @return string
	 */
	protected function help_text() {
		$lines = array(
			'<b>' . esc_html__( 'ربات پیام‌رسان', 'resanyar' ) . '</b>',
			esc_html__( 'این ربات هم برای ساخت مطلب از چت است و هم برای مدیریت دیدگاه‌ها؛ هر دو در همین ربات انجام می‌شود.', 'resanyar' ),
			'',
			'<b>' . esc_html__( 'ساخت مطلب از چت', 'resanyar' ) . '</b>',
		);

		if ( $this->publish_ready() ) {
			$lines[] = esc_html__( 'متن مطلب را بفرستید (خط اول عنوان می‌شود) یا دکمهٔ «ساخت مطلب جدید» را بزنید. سپس دسته را انتخاب کنید، در پیش‌نمایش می‌توانید تصویر اضافه کنید و در پایان «ثبت مطلب» را بزنید.', 'resanyar' );
		} else {
			$lines[] = esc_html__( 'در حال حاضر خاموش است. مدیر سایت باید در تنظیمات ربات، بخش «تنظیمات انتشار پست»، گزینهٔ «فعال‌کردن ساخت مطلب از چت» را روشن کند.', 'resanyar' );
		}

		$lines[] = '';
		$lines[] = '<b>' . esc_html__( 'مدیریت دیدگاه‌ها', 'resanyar' ) . '</b>';

		if ( $this->comments_ready() ) {
			$lines[] = esc_html__( 'دیدگاه‌های جدید خودکار به همین گفت‌وگو می‌آیند. زیر هر دیدگاه دکمه‌های تأیید، رد، اسپم، حذف و پاسخ را می‌بینید و با همان‌ها تصمیم می‌گیرید.', 'resanyar' );
		} else {
			$lines[] = esc_html__( 'در حال حاضر خاموش است. مدیر سایت باید در تنظیمات ربات، بخش «تنظیمات کامنت‌ها»، گزینهٔ «فعال‌کردن اطلاع‌رسانی دیدگاه‌ها» را روشن کند.', 'resanyar' );
		}

		$lines[] = '';
		$lines[] = '<b>' . esc_html__( 'دستورها', 'resanyar' ) . '</b>';
		$lines[] = esc_html__( '/new ساخت مطلب جدید', 'resanyar' );
		$lines[] = esc_html__( '/cancel لغو عملیات جاری', 'resanyar' );
		$lines[] = esc_html__( '/id نمایش شناسهٔ کاربر و گفت‌وگو', 'resanyar' );
		$lines[] = esc_html__( '/help نمایش همین منو', 'resanyar' );

		return implode( "\n", $lines );
	}

	/**
	 * Step-by-step guide text.
	 *
	 * @return string
	 */
	protected function guide_text() {
		$lines = array(
			'<b>' . esc_html__( 'راهنمای گام‌به‌گام', 'resanyar' ) . '</b>',
			'',
			'<b>' . esc_html__( 'ساخت مطلب', 'resanyar' ) . '</b>',
			esc_html__( '۱. متن مطلب را بفرستید؛ خط اول عنوان و خط‌های بعد متن مطلب است.', 'resanyar' ),
			esc_html__( '۲. دستهٔ مطلب را از دکمه‌های زیر پیام انتخاب کنید.', 'resanyar' ),
			esc_html__( '۳. در پیش‌نمایش، متن و دسته را بررسی کنید:', 'resanyar' ),
			esc_html__( '• «ثبت مطلب»: مطلب ساخته می‌شود.', 'resanyar' ),
			esc_html__( '• «افزودن تصویر»: عکس را بفرستید و دوباره تأیید کنید.', 'resanyar' ),
			esc_html__( '• «تغییر دسته»: به مرحلهٔ انتخاب دسته برمی‌گردید.', 'resanyar' ),
			esc_html__( '• «انصراف»: ساخت مطلب لغو می‌شود.', 'resanyar' ),
			'',
			'<b>' . esc_html__( 'مدیریت دیدگاه‌ها', 'resanyar' ) . '</b>',
			esc_html__( 'دیدگاه جدید به‌صورت پیام با دکمه‌ها می‌آید:', 'resanyar' ),
			esc_html__( '• «تأیید»: دیدگاه منتشر می‌شود.', 'resanyar' ),
			esc_html__( '• «رد»: دیدگاه از انتشار برداشته و در حالت در انتظار تأیید نگه داشته می‌شود.', 'resanyar' ),
			esc_html__( '• «پاسخ»: متن پاسخ را بفرستید تا زیر همان دیدگاه ثبت شود.', 'resanyar' ),
			esc_html__( '• «اسپم» و «حذف»: دیدگاه را به اسپم یا زباله‌دان می‌برد.', 'resanyar' ),
			'',
			esc_html__( 'برای لغو هر مرحله /cancel و برای دیدن شناسه‌ها /id را بفرستید.', 'resanyar' ),
		);

		return implode( "\n", $lines );
	}

	/**
	 * Comments feature guide text.
	 *
	 * @return string
	 */
	protected function comments_text() {
		$lines = array(
			'<b>' . esc_html__( 'مدیریت دیدگاه‌ها', 'resanyar' ) . '</b>',
			'',
		);

		if ( ! $this->comments_ready() ) {
			$lines[] = esc_html__( 'این قابلیت الان خاموش است. مدیر سایت باید در تنظیمات ربات، بخش «تنظیمات کامنت‌ها»، تیک «فعال‌کردن اطلاع‌رسانی دیدگاه‌ها» را بزند و ذخیره کند.', 'resanyar' );
			return implode( "\n", $lines );
		}

		$mode = sanitize_key( (string) Resanyar_Settings::get_bot( 'comments_mode', 'buttons' ) );

		if ( 'notify' === $mode ) {
			$lines[] = esc_html__( 'در حال حاضر حالت «فقط اطلاع‌رسانی» فعال است؛ دیدگاه‌های جدید به این چت فرستاده می‌شوند ولی دکمه‌ای برای تأیید یا پاسخ ندارند. برای دکمه‌دار شدن، در تنظیمات ربات حالت کار را «همراه دکمه‌ها» انتخاب کنید.', 'resanyar' );
			return implode( "\n", $lines );
		}

		$lines[] = esc_html__( 'دیدگاه‌های جدید خودکار به گفت‌وگوهای مجاز فرستاده می‌شوند و زیر هر کدام این دکمه‌ها را می‌بینید:', 'resanyar' );
		$lines[] = esc_html__( '• تأیید: انتشار دیدگاه', 'resanyar' );
		$lines[] = esc_html__( '• رد: برداشتن انتشار و برگرداندن دیدگاه به حالت در انتظار', 'resanyar' );
		$lines[] = esc_html__( '• پاسخ: ثبت پاسخ شما زیر همان دیدگاه', 'resanyar' );
		$lines[] = esc_html__( '• اسپم: علامت‌زدن به‌عنوان هرزنامه', 'resanyar' );
		$lines[] = esc_html__( '• حذف: انتقال به زباله‌دان', 'resanyar' );
		$lines[] = '';
		$lines[] = esc_html__( 'اگر پیام دیدگاه‌ها نمی‌آید، بررسی کنید ربات در گفت‌وگوی مجاز عضو یا ادمین باشد و شناسهٔ گفت‌وگو در بخش «دسترسی مجاز» ثبت شده باشد.', 'resanyar' );

		return implode( "\n", $lines );
	}

	/**
	 * Current feature status text.
	 *
	 * @return string
	 */
	protected function status_text() {
		$bot      = Resanyar_Settings::bot();
		$enabled  = ! empty( $bot['enabled'] );
		$platform = $this->platform_label();
		$users    = Resanyar_Settings::sanitize_id_list( isset( $bot['allowed_users'] ) ? $bot['allowed_users'] : '' );
		$chats    = Resanyar_Settings::sanitize_id_list( isset( $bot['allowed_chats'] ) ? $bot['allowed_chats'] : '' );
		$mode     = sanitize_key( (string) Resanyar_Settings::get_bot( 'comments_mode', 'buttons' ) );
		$on       = __( 'روشن', 'resanyar' );
		$off      = __( 'خاموش', 'resanyar' );

		$lines = array(
			'<b>' . esc_html__( 'وضعیت قابلیت‌ها', 'resanyar' ) . '</b>',
			'',
			sprintf(
				/* translators: %s: on/off label. */
				__( 'ربات: %s', 'resanyar' ),
				$enabled ? $on : $off
			),
		);

		if ( '' !== $platform ) {
			$lines[] = sprintf(
				/* translators: %s: platform name. */
				__( 'پلتفرم: %s', 'resanyar' ),
				$platform
			);
		}

		$lines[] = sprintf(
			/* translators: %s: on/off label. */
			__( 'انتشار پست از چت: %s', 'resanyar' ),
			$this->publish_ready() ? $on : $off
		);
		$lines[] = sprintf(
			/* translators: %s: on/off label. */
			__( 'مدیریت دیدگاه‌ها: %s', 'resanyar' ),
			$this->comments_ready() ? $on : $off
		);

		if ( $this->comments_ready() ) {
			$lines[] = sprintf(
				/* translators: %s: comments mode label. */
				__( 'حالت دیدگاه‌ها: %s', 'resanyar' ),
				'notify' === $mode ? __( 'فقط اطلاع‌رسانی', 'resanyar' ) : __( 'همراه دکمه‌ها', 'resanyar' )
			);
		}

		$lines[] = '';
		$lines[] = sprintf(
			/* translators: 1: users count, 2: chats count. */
			__( 'فهرست مجاز: %1$d کاربر، %2$d گفت‌وگو', 'resanyar' ),
			count( $users ),
			count( $chats )
		);

		return implode( "\n", $lines );
	}
}
