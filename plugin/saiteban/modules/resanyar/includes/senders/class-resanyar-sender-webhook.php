<?php
/**
 * Generic webhook sender for external services (n8n, Make, custom apps).
 *
 * Sends a JSON payload to an admin-configured URL and signs the raw body with
 * an HMAC-SHA256 signature so the receiving service can verify the request.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Webhook sender.
 */
class Resanyar_Sender_Webhook extends Resanyar_Sender_Base {

	/**
	 * Platform key.
	 *
	 * @var string
	 */
	protected $platform = 'webhook';

	/**
	 * Display name.
	 *
	 * @var string
	 */
	protected $name = 'وب‌هوک';

	/**
	 * Monogram.
	 *
	 * @var string
	 */
	protected $monogram = 'وب';

	/**
	 * Docs hint.
	 *
	 * @var string
	 */
	protected $docs_hint = 'آدرس یک سرویس دریافت‌کننده (مثل n8n یا وب‌سرویس اختصاصی) را وارد کنید. هر ارسال به‌صورت JSON با امضای HMAC-SHA256 در سربرگ X-Resanyar-Signature فرستاده می‌شود تا سرویس مقصد از اصالت درخواست مطمئن شود.';

	/**
	 * Whether the endpoint URL and signing secret are filled.
	 *
	 * @param array $config Platform config.
	 * @return bool
	 */
	protected function has_credentials( array $config ) {
		return '' !== $this->endpoint( $config ) && '' !== trim( (string) $config['token'] );
	}

	/**
	 * Validate and return the configured endpoint URL.
	 *
	 * @param array $config Platform config.
	 * @return string
	 */
	protected function endpoint( array $config ) {
		$url = isset( $config['url'] ) ? trim( (string) $config['url'] ) : '';
		if ( '' === $url ) {
			return '';
		}

		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || ! wp_http_validate_url( $url ) ) {
			return '';
		}

		return $url;
	}

	/**
	 * The webhook has exactly one target (the endpoint itself).
	 *
	 * @param array $config Platform config.
	 * @return array
	 */
	protected function targets( array $config ) {
		if ( '' === $this->endpoint( $config ) ) {
			return array();
		}

		return array(
			array(
				'chat_id' => '',
				'label'   => '',
				'key'     => 'default',
			),
		);
	}

	/**
	 * Send a test ping when the connection test button is used.
	 *
	 * @return array{success:bool,message?:string,error?:string}
	 */
	public function test_connection() {
		$config = $this->get_config();
		if ( ! $this->has_credentials( $config ) ) {
			return array(
				'success' => false,
				'error'   => __( 'آدرس وب‌هوک یا کلید امضا وارد نشده است.', 'resanyar' ),
			);
		}

		$payload = array(
			'event'     => 'ping',
			'site'      => array(
				'name' => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
				'url'  => home_url( '/' ),
			),
			'sent_at'   => gmdate( 'c' ),
		);

		$result = $this->deliver( $config, $payload );
		if ( ! empty( $result['success'] ) ) {
			return array(
				'success' => true,
				'message' => __( 'وب‌هوک پاسخ موفق داد.', 'resanyar' ),
			);
		}

		return array(
			'success' => false,
			'error'   => isset( $result['error'] ) ? $result['error'] : __( 'وب‌هوک پاسخ موفق نداد.', 'resanyar' ),
		);
	}

	/**
	 * Deliver the post payload to the configured endpoint.
	 *
	 * @param array $data   Prepared data.
	 * @param array $config Platform config.
	 * @return array{success:bool,error?:string}
	 */
	protected function dispatch( array $data, array $config ) {
		$payload = array(
			'event'      => 'post.published',
			'site'       => array(
				'name' => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
				'url'  => home_url( '/' ),
			),
			'post'       => array(
				'id'          => isset( $data['post_id'] ) ? absint( $data['post_id'] ) : 0,
				'title'       => isset( $data['title'] ) ? (string) $data['title'] : '',
				'link'        => isset( $data['link'] ) ? esc_url_raw( (string) $data['link'] ) : '',
				'description' => isset( $data['description'] ) ? wp_strip_all_tags( (string) $data['description'] ) : '',
				'image'       => isset( $data['image_url'] ) ? esc_url_raw( (string) $data['image_url'] ) : '',
				'categories'  => isset( $data['categories'] ) ? (string) $data['categories'] : '',
				'tags'        => isset( $data['tags'] ) ? (string) $data['tags'] : '',
				'author'      => isset( $data['author'] ) ? (string) $data['author'] : '',
				'date'        => isset( $data['date'] ) ? (string) $data['date'] : '',
				'caption'     => isset( $data['caption'] ) ? wp_strip_all_tags( (string) $data['caption'] ) : '',
			),
			'sent_at'    => gmdate( 'c' ),
		);

		return $this->deliver( $config, $payload );
	}

	/**
	 * Sign and POST a JSON payload.
	 *
	 * @param array $config  Platform config.
	 * @param array $payload Payload data.
	 * @return array{success:bool,error?:string}
	 */
	protected function deliver( array $config, array $payload ) {
		$url = $this->endpoint( $config );
		if ( '' === $url ) {
			return $this->fail( __( 'آدرس وب‌هوک معتبر نیست.', 'resanyar' ) );
		}

		$secret = trim( (string) $config['token'] );
		if ( '' === $secret ) {
			return $this->fail( __( 'کلید امضای وب‌هوک تنظیم نشده است.', 'resanyar' ) );
		}

		$body      = (string) wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$signature = 'sha256=' . hash_hmac( 'sha256', $body, $secret );

		$response = wp_remote_post(
			$url,
			array(
				'timeout'     => 20,
				'redirection' => 0,
				'sslverify'   => empty( $config['disable_ssl'] ),
				'user-agent'  => 'Resanyar/' . RESANYAR_VERSION . '; ' . home_url( '/' ),
				'headers'     => array(
					'Content-Type'         => 'application/json; charset=utf-8',
					'X-Resanyar-Event'     => isset( $payload['event'] ) ? sanitize_key( $payload['event'] ) : 'post.published',
					'X-Resanyar-Signature' => $signature,
					'X-Resanyar-Delivery'  => wp_generate_password( 16, false, false ),
				),
				'body'        => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $this->fail( $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 300 ) {
			return array( 'success' => true );
		}

		return $this->fail(
			sprintf(
				/* translators: %d: HTTP status code returned by the webhook endpoint. */
				__( 'سرویس مقصد با کد %d پاسخ داد.', 'resanyar' ),
				$code
			)
		);
	}
}
