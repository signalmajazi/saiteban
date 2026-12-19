<?php
/**
 * Rubika sender (Bot API v3).
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rubika sender.
 */
class Resanyar_Sender_Rubika extends Resanyar_Sender_Base {

	const API_BASE = 'https://botapi.rubika.ir/v3/';

	/**
	 * Platform key.
	 *
	 * @var string
	 */
	protected $platform = 'rubika';

	/**
	 * Display name.
	 *
	 * @var string
	 */
	protected $name = 'روبیکا';

	/**
	 * Monogram.
	 *
	 * @var string
	 */
	protected $monogram = 'رو';

	/**
	 * Text limits (characters).
	 *
	 * @var int
	 */
	protected $max_caption = 800;

	/**
	 * Text limits (characters).
	 *
	 * @var int
	 */
	protected $max_text = 800;

	/**
	 * Docs hint.
	 *
	 * @var string
	 */
	protected $docs_hint = 'در پنل ربات‌های روبیکا (botapi.rubika.ir) یک ربات بسازید، توکن آن را بردارید و ربات را در کانال ادمین کنید.';

	/**
	 * Rubika Bot API v3 only accepts plain text messages.
	 *
	 * @var bool
	 */
	protected $html_format = false;

	/**
	 * Send via Rubika Bot API v3.
	 *
	 * Files must be uploaded first (requestSendFile). If the upload fails the
	 * message falls back to sendMessage so the endpoint always matches the payload.
	 *
	 * @param array $data   Prepared data.
	 * @param array $config Platform config.
	 * @return array
	 */
	protected function dispatch( array $data, array $config ) {
		$token   = trim( (string) $config['token'] );
		$chat_id = trim( (string) $config['chat_id'] );
		$base    = self::API_BASE . rawurlencode( $token ) . '/';
		$args    = $this->http_args( $config, 45 );
		// The proven Rubika flow used cURL with SSL verification disabled;
		// keep the same behavior so the upload host certificate never blocks images.
		$args['sslverify'] = false;
		$caption = $this->limit( $data['caption'], $this->max_text );
		$file_id = '';

		if ( ! empty( $data['image_url'] ) ) {
			$file = $this->download_image( $data['image_url'] );

			if ( $file ) {
				$file_id = $this->upload_file( $base, $file, $args );
				$this->remove_file( $file );
			}

			if ( '' === $file_id ) {
				Resanyar_Logger::warning( __( 'آپلود تصویر در روبیکا انجام نشد؛ پیام به‌صورت متنی ارسال می‌شود.', 'resanyar' ), $this->platform );
			}
		}

		if ( '' !== $file_id ) {
			$payload = array(
				'chat_id' => $chat_id,
				'file_id' => $file_id,
			);
			if ( '' !== $caption ) {
				$payload['text'] = $caption;
			}

			$response = Resanyar_Http::post_json( $base . 'sendFile', $payload, $args );
		} else {
			$response = Resanyar_Http::post_json(
				$base . 'sendMessage',
				array(
					'chat_id' => $chat_id,
					'text'    => '' !== $caption ? $caption : ' ',
				),
				$args
			);
		}

		return $this->check_response( $response );
	}

	/**
	 * API base used by the connection test.
	 *
	 * @param array $config Platform config.
	 * @return string
	 */
	protected function connection_base( array $config ) {
		return self::API_BASE . rawurlencode( trim( (string) $config['token'] ) ) . '/';
	}

	/**
	 * Test the bot connection.
	 *
	 * Rubika Bot API v3 only accepts POST requests for getMe (unlike the
	 * Telegram-like GET used by the base class), so the call is sent as JSON.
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
		$args = $this->http_args( $config, 15 );
		// Match the dispatch behavior so the upload/bot host certificate never
		// blocks the connection test.
		$args['sslverify'] = false;

		$response = Resanyar_Http::post_json( $base . 'getMe', (object) array(), $args );
		$data     = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : array();

		$status = isset( $data['status'] ) && is_scalar( $data['status'] ) ? strtoupper( trim( (string) $data['status'] ) ) : '';
		$is_ok  = ( 'OK' === $status ) || ! empty( $data['ok'] );

		if ( ! $is_ok || ! empty( $response['error'] ) ) {
			$error = '';
			if ( ! empty( $response['error'] ) ) {
				$error = (string) $response['error'];
			} elseif ( 'OK' !== $status && '' !== $status ) {
				$error = Resanyar_Http::extract_error( $data );
				if ( '' === $error ) {
					$error = $status;
				}
			}
			if ( '' === $error ) {
				$error = Resanyar_Http::extract_error( $data );
			}
			return array(
				'success' => false,
				'error'   => '' !== $error ? $error : __( 'اتصال به ربات برقرار نشد.', 'resanyar' ),
			);
		}

		$name       = '';
		$candidates = array(
			array( 'bot', 'bot_title' ),
			array( 'bot', 'username' ),
			array( 'data', 'bot', 'bot_title' ),
			array( 'data', 'bot', 'username' ),
			array( 'result', 'bot_title' ),
			array( 'result', 'username' ),
			array( 'data', 'bot_title' ),
			array( 'data', 'username' ),
			array( 'bot_title' ),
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
	 * Upload an image and return its file_id.
	 *
	 * @param string $base API base URL with token.
	 * @param array  $file File data from download_image().
	 * @param array  $args HTTP arguments.
	 * @return string
	 */
	protected function upload_file( $base, array $file, array $args ) {
		$request = Resanyar_Http::post_json(
			$base . 'requestSendFile',
			array( 'type' => 'Image' ),
			$args
		);

		$response    = isset( $request['data'] ) && is_array( $request['data'] ) ? $request['data'] : array();
		$upload_url  = '';

		if ( isset( $response['data']['upload_url'] ) && is_string( $response['data']['upload_url'] ) ) {
			$upload_url = $response['data']['upload_url'];
		} elseif ( isset( $response['upload_url'] ) && is_string( $response['upload_url'] ) ) {
			$upload_url = $response['upload_url'];
		}

		$upload_url = trim( (string) $upload_url );
		$parts      = '' !== $upload_url ? wp_parse_url( $upload_url ) : array();
		$scheme     = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';

		if ( '' === $upload_url || ! in_array( $scheme, array( 'http', 'https' ), true ) || empty( $parts['host'] ) ) {
			Resanyar_Logger::warning(
				sprintf(
					/* translators: %s: error message from Rubika. */
					__( 'دریافت آدرس آپلود روبیکا ناموفق بود: %s', 'resanyar' ),
					! empty( $request['error'] ) ? $request['error'] : wp_json_encode( $response )
				),
				$this->platform
			);
			return '';
		}

		$upload_args            = $args;
		$upload_args['timeout'] = 60;
		$upload                 = $this->upload_multipart( $upload_url, $file, $upload_args );

		$upload_data = isset( $upload['data'] ) && is_array( $upload['data'] ) ? $upload['data'] : array();
		$file_id     = '';

		if ( isset( $upload_data['data']['file_id'] ) && is_scalar( $upload_data['data']['file_id'] ) ) {
			$file_id = (string) $upload_data['data']['file_id'];
		} elseif ( isset( $upload_data['file_id'] ) && is_scalar( $upload_data['file_id'] ) ) {
			$file_id = (string) $upload_data['file_id'];
		} elseif ( isset( $upload_data['data']['file']['id'] ) && is_scalar( $upload_data['data']['file']['id'] ) ) {
			$file_id = (string) $upload_data['data']['file']['id'];
		} elseif ( isset( $upload_data['file']['id'] ) && is_scalar( $upload_data['file']['id'] ) ) {
			$file_id = (string) $upload_data['file']['id'];
		}

		if ( '' !== $file_id ) {
			return $file_id;
		}

		Resanyar_Logger::warning(
			sprintf(
				/* translators: 1: HTTP code, 2: error or response preview. */
				__( 'شناسهٔ فایل آپلودشده در روبیکا دریافت نشد (کد %1$d): %2$s', 'resanyar' ),
				isset( $upload['code'] ) ? (int) $upload['code'] : 0,
				! empty( $upload['error'] ) ? $upload['error'] : wp_json_encode( $upload_data )
			),
			$this->platform
		);

		return '';
	}

	/**
	 * Upload a file to Rubika's upload host.
	 *
	 * Uses cURL with CURLFile (the method proven to work with Rubika), and falls
	 * back to the WordPress HTTP API multipart body when cURL is unavailable.
	 *
	 * @param string $url  Upload URL returned by requestSendFile.
	 * @param array  $file File data: path, name, mime.
	 * @param array  $args HTTP arguments.
	 * @return array{ok:bool,code:int,data:mixed,error:string}
	 */
	protected function upload_multipart( $url, array $file, array $args ) {
		$path = isset( $file['path'] ) ? (string) $file['path'] : '';
		if ( '' === $path || ! is_readable( $path ) ) {
			return array(
				'ok'    => false,
				'code'  => 0,
				'data'  => null,
				'error' => __( 'فایل تصویر قابل خواندن نیست.', 'resanyar' ),
			);
		}

		$mime = isset( $file['mime'] ) && $file['mime'] ? (string) $file['mime'] : 'image/jpeg';
		$name = isset( $file['name'] ) && $file['name'] ? (string) $file['name'] : basename( $path );

		if ( function_exists( 'curl_init' ) && class_exists( 'CURLFile' ) ) {
			$verify = ! empty( $args['sslverify'] );
			$ch     = curl_init( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_init -- Rubika upload requires a multipart CURLFile request.
			curl_setopt_array(
				$ch,
				array(
					CURLOPT_POST           => true,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_TIMEOUT        => isset( $args['timeout'] ) ? absint( $args['timeout'] ) : 60,
					CURLOPT_CONNECTTIMEOUT => 15,
					CURLOPT_SSL_VERIFYPEER => $verify,
					CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
					CURLOPT_POSTFIELDS     => array(
						'file' => new CURLFile( $path, $mime, $name ),
					),
				)
			);

			$body  = curl_exec( $ch ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_exec -- Rubika upload.
			$code  = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
			$err   = curl_error( $ch );
			curl_close( $ch ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_close -- Rubika upload.

			if ( false === $body ) {
				return array(
					'ok'    => false,
					'code'  => $code,
					'data'  => null,
					'error' => '' !== $err ? $err : __( 'خطا در آپلود تصویر به روبیکا.', 'resanyar' ),
				);
			}

			$decoded = json_decode( (string) $body, true );
			$valid   = $code >= 200 && $code < 300 && is_array( $decoded );

			return array(
				'ok'    => $valid,
				'code'  => $code,
				'data'  => $decoded,
				'error' => $valid ? '' : Resanyar_Http::extract_error( $decoded, (string) $body ),
			);
		}

		$upload_args             = $args;
		$upload_args['timeout']  = 60;
		$upload_args['sslverify'] = ! empty( $args['sslverify'] );

		return Resanyar_Http::post_multipart( $url, array(), $file, $upload_args );
	}
}
