<?php
/**
 * Small client for the Telegram-compatible bot APIs (Bale and Telegram).
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bot API client.
 */
class Resanyar_Bot_Api {

	/**
	 * Platform key (bale|telegram).
	 *
	 * @var string
	 */
	protected $platform;

	/**
	 * Bot token.
	 *
	 * @var string
	 */
	protected $token;

	/**
	 * Platform configuration.
	 *
	 * @var array
	 */
	protected $config;

	/**
	 * Constructor.
	 *
	 * @param string $platform Platform key.
	 * @param array  $config   Platform configuration.
	 */
	protected function __construct( $platform, array $config ) {
		$this->platform = $platform;
		$this->config   = $config;
		$this->token    = trim( (string) ( isset( $config['token'] ) ? $config['token'] : '' ) );
	}

	/**
	 * Build a client for a bot platform when its token is configured.
	 *
	 * @param string $platform Platform key.
	 * @return Resanyar_Bot_Api|null
	 */
	public static function for_platform( $platform ) {
		$platform = sanitize_key( $platform );
		if ( ! in_array( $platform, Resanyar_Settings::bot_platform_keys(), true ) ) {
			return null;
		}

		$config = Resanyar_Settings::platform( $platform );
		if ( '' === trim( (string) ( isset( $config['token'] ) ? $config['token'] : '' ) ) ) {
			return null;
		}

		return new self( $platform, $config );
	}

	/**
	 * Platform key.
	 *
	 * @return string
	 */
	public function get_platform() {
		return $this->platform;
	}

	/**
	 * Official API host root, used when no proxy is configured.
	 *
	 * @return string
	 */
	protected function official_root() {
		return 'telegram' === $this->platform ? 'https://api.telegram.org' : 'https://tapi.bale.ai';
	}

	/**
	 * API host root (without /bot<token>).
	 *
	 * @return string
	 */
	protected function root() {
		if ( 'telegram' === $this->platform ) {
			if ( ! empty( $this->config['proxy_enabled'] ) && ! empty( $this->config['proxy_url'] ) ) {
				$proxy = untrailingslashit( trim( (string) $this->config['proxy_url'] ) );
				if ( wp_http_validate_url( $proxy ) ) {
					return $proxy;
				}
			}
		}

		return $this->official_root();
	}

	/**
	 * URL-safe token segment. The colon that separates the bot ID from the
	 * secret is kept as-is, which every Bot API server accepts in a path.
	 *
	 * @return string
	 */
	protected function token_segment() {
		return str_replace( '%3A', ':', rawurlencode( $this->token ) );
	}

	/**
	 * Bot API method URL.
	 *
	 * @param string $method API method name.
	 * @return string
	 */
	protected function method_url( $method ) {
		return $this->root() . '/bot' . $this->token_segment() . '/' . $method;
	}

	/**
	 * Normalize and encode a file path returned by getFile.
	 *
	 * The messengers may return paths with characters such as spaces, plus
	 * signs or unicode, so each segment is encoded instead of rejecting the
	 * whole path. Traversal, control characters and query/fragment separators
	 * are still refused.
	 *
	 * @param string $file_path Raw file path.
	 * @return string Encoded path or empty string when invalid.
	 */
	protected function normalize_file_path( $file_path ) {
		$file_path = str_replace( '\\', '/', trim( (string) $file_path ) );
		$file_path = ltrim( $file_path, '/' );

		if ( '' === $file_path || false !== strpos( $file_path, '..' ) || preg_match( '#[\x00-\x1F\x7F?\#]#', $file_path ) ) {
			return '';
		}

		$parts = array();
		foreach ( explode( '/', $file_path ) as $part ) {
			if ( '' === $part ) {
				continue;
			}
			$decoded = rawurldecode( $part );
			if ( '' === $decoded || '.' === $decoded || '..' === $decoded ) {
				return '';
			}
			$parts[] = rawurlencode( $decoded );
		}

		return implode( '/', $parts );
	}

	/**
	 * Download URL for a file returned by getFile.
	 *
	 * @param string $file_path File path reported by the platform.
	 * @param string $root      Optional API host root override.
	 * @return string
	 */
	public function file_url( $file_path, $root = '' ) {
		$path = $this->normalize_file_path( $file_path );
		if ( '' === $path ) {
			return '';
		}

		$base = '' !== $root ? untrailingslashit( (string) $root ) : $this->root();

		return $base . '/file/bot' . $this->token_segment() . '/' . $path;
	}

	/**
	 * Call a Bot API method.
	 *
	 * @param string $method  Method name.
	 * @param array  $params  Parameters.
	 * @param int    $timeout Timeout in seconds.
	 * @return array{success:bool,data?:mixed,error?:string}
	 */
	public function call( $method, array $params = array(), $timeout = 20 ) {
		$method = preg_replace( '/[^A-Za-z]/', '', (string) $method );
		if ( '' === $method ) {
			return array(
				'success' => false,
				'error'   => __( 'نام متد ربات نامعتبر است.', 'resanyar' ),
			);
		}

		$args = array(
			'timeout'   => absint( $timeout ),
			'sslverify' => empty( $this->config['disable_ssl'] ),
		);

		// JSON body with object values (keyboards, booleans) is accepted by both
		// Telegram and Bale; form-encoded arrays with JSON strings are not reliable.
		// An empty PHP array would encode as [] which some servers reject, so
		// send an empty object for parameterless methods (getMe, getWebhookInfo…).
		$payload  = empty( $params ) ? new stdClass() : $params;
		$response = Resanyar_Http::post_json( $this->method_url( $method ), $payload, $args );

		return $this->parse_response( $response );
	}

	/**
	 * Call a Bot API method with query-string parameters (GET).
	 *
	 * Used as a fallback where a server does not accept a JSON body for a
	 * particular method.
	 *
	 * @param string $method  Method name.
	 * @param array  $params  Parameters.
	 * @param int    $timeout Timeout in seconds.
	 * @return array{success:bool,data?:mixed,error?:string}
	 */
	protected function call_get( $method, array $params = array(), $timeout = 20 ) {
		$method = preg_replace( '/[^A-Za-z]/', '', (string) $method );
		if ( '' === $method ) {
			return array(
				'success' => false,
				'error'   => __( 'نام متد ربات نامعتبر است.', 'resanyar' ),
			);
		}

		$url = $this->method_url( $method );
		if ( ! empty( $params ) ) {
			$url .= '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
		}

		$response = Resanyar_Http::get(
			$url,
			array(
				'timeout'   => absint( $timeout ),
				'sslverify' => empty( $this->config['disable_ssl'] ),
			)
		);

		return $this->parse_response( $response );
	}

	/**
	 * Turn a normalized HTTP response into a Bot API result.
	 *
	 * @param array $response Response from Resanyar_Http.
	 * @return array{success:bool,data?:mixed,error?:string}
	 */
	protected function parse_response( array $response ) {
		$data = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : array();

		if ( ! empty( $data['ok'] ) || ( isset( $data['status'] ) && 'OK' === $data['status'] ) ) {
			return array(
				'success' => true,
				'data'    => isset( $data['result'] ) ? $data['result'] : $data,
			);
		}

		$error = ! empty( $response['error'] ) ? (string) $response['error'] : '';
		if ( '' === $error ) {
			$error = Resanyar_Http::extract_error( $data );
		}
		if ( '' === $error ) {
			$error = __( 'پاسخ نامعتبر از سرویس پیام‌رسان.', 'resanyar' );
		}

		return array(
			'success' => false,
			'error'   => $error,
		);
	}

	/**
	 * Send a text message with an optional inline keyboard.
	 *
	 * @param string     $chat_id  Chat ID.
	 * @param string     $text     HTML message text.
	 * @param array|null $keyboard Inline keyboard rows.
	 * @return array
	 */
	public function send_message( $chat_id, $text, $keyboard = null ) {
		$text = (string) $text;
		if ( mb_strlen( $text ) > 4000 ) {
			$text = mb_substr( $text, 0, 3997 ) . '…';
		}

		$params = array(
			'chat_id'                  => trim( (string) $chat_id ),
			'text'                     => $text,
			'parse_mode'               => 'HTML',
			'disable_web_page_preview' => true,
		);

		if ( is_array( $keyboard ) && ! empty( $keyboard ) ) {
			$params['reply_markup'] = array( 'inline_keyboard' => array_values( $keyboard ) );
		}

		return $this->call( 'sendMessage', $params );
	}

	/**
	 * Edit the text and keyboard of a message previously sent by the bot.
	 *
	 * @param string     $chat_id    Chat ID.
	 * @param int        $message_id Message ID.
	 * @param string     $text       HTML message text.
	 * @param array|null $keyboard   Inline keyboard rows.
	 * @return array
	 */
	public function edit_message( $chat_id, $message_id, $text, $keyboard = null ) {
		$text = (string) $text;
		if ( mb_strlen( $text ) > 4000 ) {
			$text = mb_substr( $text, 0, 3997 ) . '…';
		}

		if ( absint( $message_id ) <= 0 ) {
			return $this->send_message( $chat_id, $text, is_array( $keyboard ) && ! empty( $keyboard ) ? $keyboard : null );
		}

		$params = array(
			'chat_id'                  => trim( (string) $chat_id ),
			'message_id'               => absint( $message_id ),
			'text'                     => $text,
			'parse_mode'               => 'HTML',
			'disable_web_page_preview' => true,
		);

		if ( is_array( $keyboard ) ) {
			$params['reply_markup'] = array( 'inline_keyboard' => array_values( $keyboard ) );
		}

		$result = $this->call( 'editMessageText', $params );
		if ( empty( $result['success'] ) && isset( $result['error'] ) ) {
			$error = (string) $result['error'];
			if ( false !== stripos( $error, 'not modified' ) ) {
				return array( 'success' => true );
			}
			// The original message may be too old or deleted; send a fresh one.
			if ( false !== stripos( $error, 'not found' ) || false !== stripos( $error, 'can\'t be edited' ) || false !== stripos( $error, 'message_id_invalid' ) ) {
				return $this->send_message( $chat_id, $text, is_array( $keyboard ) && ! empty( $keyboard ) ? $keyboard : null );
			}
		}

		return $result;
	}

	/**
	 * Acknowledge a callback query (stops the loading spinner on the button).
	 *
	 * @param string $callback_id Callback query ID.
	 * @param string $text        Optional toast text.
	 * @return array
	 */
	public function answer_callback( $callback_id, $text = '' ) {
		$params = array( 'callback_query_id' => (string) $callback_id );
		if ( '' !== $text ) {
			$params['text'] = mb_substr( (string) $text, 0, 180 );
		}

		return $this->call( 'answerCallbackQuery', $params );
	}

	/**
	 * Basic information about the bot (getMe).
	 *
	 * @return array
	 */
	public function get_me() {
		return $this->call( 'getMe', array(), 15 );
	}

	/**
	 * Register the webhook URL with the messenger.
	 *
	 * The webhook secret travels inside the URL query string, which both Bale
	 * and Telegram preserve when calling the endpoint.
	 *
	 * @param string $url Public webhook URL.
	 * @return array
	 */
	public function set_webhook( $url ) {
		return $this->call( 'setWebhook', array( 'url' => (string) $url ), 20 );
	}

	/**
	 * Remove the registered webhook.
	 *
	 * @return array
	 */
	public function delete_webhook() {
		return $this->call( 'deleteWebhook', array(), 15 );
	}

	/**
	 * Current webhook state reported by the messenger.
	 *
	 * @return array
	 */
	public function get_webhook_info() {
		return $this->call( 'getWebhookInfo', array(), 15 );
	}

	/**
	 * Publish the chat command menu.
	 *
	 * @param array $commands List of command/description pairs.
	 * @return array
	 */
	public function set_commands( array $commands ) {
		return $this->call( 'setMyCommands', array( 'commands' => array_values( $commands ) ), 10 );
	}

	/**
	 * Resolve a file ID to its remote file path.
	 *
	 * @param string $file_id Platform file ID.
	 * @return array{success:bool,file_path?:string,error?:string}
	 */
	public function get_file( $file_id ) {
		$file_id = trim( (string) $file_id );
		if ( '' === $file_id ) {
			return array(
				'success' => false,
				'error'   => __( 'شناسهٔ فایل خالی است.', 'resanyar' ),
			);
		}

		// JSON POST is supported by Telegram and Bale, but some servers only
		// accept query parameters for getFile; retry with GET when needed.
		$result = $this->call( 'getFile', array( 'file_id' => $file_id ) );
		if ( empty( $result['success'] ) ) {
			$first_error = isset( $result['error'] ) ? (string) $result['error'] : '';
			$fallback    = $this->call_get( 'getFile', array( 'file_id' => $file_id ) );
			if ( ! empty( $fallback['success'] ) ) {
				$result = $fallback;
			} else {
				$second_error = isset( $fallback['error'] ) ? (string) $fallback['error'] : '';
				Resanyar_Logger::error(
					sprintf(
						/* translators: 1: first error, 2: second error. */
						__( 'دریافت اطلاعات تصویر از پیام‌رسان ناموفق بود: %1$s | %2$s', 'resanyar' ),
						'' !== $first_error ? $first_error : '—',
						'' !== $second_error ? $second_error : '—'
					),
					$this->platform
				);
			}
		}

		$data = ! empty( $result['success'] ) && is_array( $result['data'] ) ? $result['data'] : array();
		$path = '';
		foreach ( array( 'file_path', 'filePath', 'path' ) as $key ) {
			if ( ! empty( $data[ $key ] ) && is_string( $data[ $key ] ) ) {
				$path = trim( $data[ $key ] );
				break;
			}
		}

		if ( '' === $path ) {
			$error = ! empty( $result['error'] ) ? (string) $result['error'] : __( 'فایل در پیام‌رسان یافت نشد.', 'resanyar' );
			Resanyar_Logger::error(
				sprintf(
					/* translators: %s: error message. */
					__( 'مسیر تصویر در پاسخ پیام‌رسان پیدا نشد: %s', 'resanyar' ),
					$error
				),
				$this->platform
			);
			return array(
				'success' => false,
				'error'   => $error,
			);
		}

		if ( '' === $this->normalize_file_path( $path ) ) {
			Resanyar_Logger::error(
				sprintf(
					/* translators: %s: file path. */
					__( 'مسیر فایل تصویر نامعتبر است: %s', 'resanyar' ),
					Resanyar_Logger::redact( $path )
				),
				$this->platform
			);
			return array(
				'success' => false,
				'error'   => __( 'مسیر فایل نامعتبر است.', 'resanyar' ),
			);
		}

		return array(
			'success'   => true,
			'file_path' => $path,
		);
	}

	/**
	 * Fetch the raw bytes of a file URL.
	 *
	 * Redirects are followed because the messenger may hand out a storage URL
	 * that redirects; WordPress' download_url() is used as a fallback, which is
	 * the method the previous plugin relied on.
	 *
	 * @param string $url File URL.
	 * @return string File body or empty string on failure.
	 */
	protected function fetch_file( $url ) {
		$limit = 10 * MB_IN_BYTES;
		$args  = array(
			'timeout'             => 30,
			'redirection'         => 5,
			'limit_response_size' => $limit,
			'sslverify'           => empty( $this->config['disable_ssl'] ),
			'user-agent'          => 'Resanyar/' . RESANYAR_VERSION,
		);

		$response = wp_remote_get( $url, $args );

		if ( ! is_wp_error( $response ) ) {
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( $code >= 200 && $code < 300 ) {
				$body = (string) wp_remote_retrieve_body( $response );
				if ( '' !== $body && strlen( $body ) <= $limit ) {
					return $body;
				}
			}
			Resanyar_Logger::error(
				sprintf(
					/* translators: %d: HTTP status code. */
					__( 'دانلود تصویر از پیام‌رسان ناموفق بود (کد %d).', 'resanyar' ),
					$code
				),
				$this->platform
			);
		} else {
			Resanyar_Logger::error(
				sprintf(
					/* translators: %s: error message. */
					__( 'دانلود تصویر از پیام‌رسان ناموفق بود: %s', 'resanyar' ),
					Resanyar_Logger::redact( $response->get_error_message() )
				),
				$this->platform
			);
		}

		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			Resanyar_Logger::error(
				sprintf(
					/* translators: %s: error message. */
					__( 'دانلود جایگزین تصویر ناموفق بود: %s', 'resanyar' ),
					Resanyar_Logger::redact( $tmp->get_error_message() )
				),
				$this->platform
			);
			return '';
		}

		$body = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Temporary file.
		@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		if ( '' === $body || strlen( $body ) > $limit ) {
			return '';
		}

		return $body;
	}

	/**
	 * Download a file sent to the bot into a temporary image file.
	 *
	 * @param string $file_path File path from get_file().
	 * @return array{path:string,name:string,mime:string}|null
	 */
	public function download_image( $file_path ) {
		$roots = array( $this->root() );
		if ( untrailingslashit( $this->official_root() ) !== untrailingslashit( $this->root() ) ) {
			$roots[] = $this->official_root();
		}

		$body = '';
		foreach ( $roots as $root ) {
			$url = $this->file_url( $file_path, $root );
			if ( '' === $url ) {
				return null;
			}
			$body = $this->fetch_file( $url );
			if ( '' !== $body ) {
				break;
			}
		}

		if ( '' === $body ) {
			return null;
		}

		$path = function_exists( 'wp_tempnam' ) ? wp_tempnam( 'resanyar-bot' ) : tempnam( get_temp_dir(), 'resanyar_bot_' );
		if ( ! $path ) {
			return null;
		}

		if ( false === file_put_contents( $path, $body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary file.
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return null;
		}

		$mime = '';
		if ( function_exists( 'wp_get_image_mime' ) ) {
			$mime = (string) wp_get_image_mime( $path );
		}
		if ( '' === $mime && function_exists( 'getimagesize' ) ) {
			$info = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_array( $info ) && ! empty( $info['mime'] ) ) {
				$mime = (string) $info['mime'];
			}
		}
		$mime = strtolower( trim( $mime ) );
		if ( 'image/jpg' === $mime ) {
			$mime = 'image/jpeg';
		}

		$types = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
		);

		if ( ! isset( $types[ $mime ] ) ) {
			Resanyar_Logger::error(
				sprintf(
					/* translators: %s: mime type. */
					__( 'فایل دانلودشده تصویر معتبر نیست (نوع: %s).', 'resanyar' ),
					'' !== $mime ? $mime : '—'
				),
				$this->platform
			);
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return null;
		}

		$name = 'bot-image.' . $types[ $mime ];
		$base = basename( str_replace( '\\', '/', (string) $file_path ) );
		$base = sanitize_file_name( rawurldecode( $base ) );
		if ( '' !== $base ) {
			$ext = strtolower( (string) pathinfo( $base, PATHINFO_EXTENSION ) );
			if ( '' === $ext ) {
				$base .= '.' . $types[ $mime ];
			} elseif ( in_array( $ext, array( 'jpg', 'jpeg' ), true ) && 'jpg' === $types[ $mime ] ) {
				// Keep the original extension.
			} elseif ( $ext === $types[ $mime ] ) {
				// Keep the original extension.
			} else {
				$base = (string) pathinfo( $base, PATHINFO_FILENAME ) . '.' . $types[ $mime ];
			}
			if ( '' !== trim( $base, '.' ) ) {
				$name = $base;
			}
		}

		return array(
			'path' => $path,
			'name' => $name,
			'mime' => $mime,
		);
	}

	/**
	 * Send a short notification to the configured admin chats.
	 *
	 * Used for failure alerts and other system messages. Never throws.
	 *
	 * @param string $text Plain text message.
	 * @return void
	 */
	public static function notify_admins( $text ) {
		try {
			$bot = Resanyar_Settings::bot();
			if ( empty( $bot['enabled'] ) ) {
				return;
			}

			$platform = sanitize_key( isset( $bot['platform'] ) ? $bot['platform'] : '' );
			$api      = self::for_platform( $platform );
			if ( ! $api ) {
				return;
			}

			$chats = Resanyar_Settings::sanitize_id_list( isset( $bot['allowed_chats'] ) ? $bot['allowed_chats'] : '' );
			foreach ( array_slice( $chats, 0, 5 ) as $chat_id ) {
				$api->send_message( $chat_id, esc_html( (string) $text ) );
			}
		} catch ( \Throwable $exception ) {
			// Notifications are best-effort and must never break the main flow.
		}
	}
}
