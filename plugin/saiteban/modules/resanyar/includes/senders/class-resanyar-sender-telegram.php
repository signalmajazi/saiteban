<?php
/**
 * Telegram sender.
 *
 * Sends directly to api.telegram.org by default. An optional proxy address can
 * be configured by the site owner; no third-party proxy is used implicitly.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Telegram sender.
 */
class Resanyar_Sender_Telegram extends Resanyar_Sender_Base {

	const DIRECT_BASE = 'https://api.telegram.org';

	/**
	 * Platform key.
	 *
	 * @var string
	 */
	protected $platform = 'telegram';

	/**
	 * Display name.
	 *
	 * @var string
	 */
	protected $name = 'تلگرام';

	/**
	 * Monogram.
	 *
	 * @var string
	 */
	protected $monogram = 'تل';

	/**
	 * Docs hint.
	 *
	 * @var string
	 */
	protected $docs_hint = 'از @BotFather توکن ربات را بگیرید و ربات را در کانال ادمین کنید. اگر اتصال مستقیم به api.telegram.org برقرار نیست، می‌توانید آدرس سرور واسط اختصاصی خود را وارد کنید.';

	/**
	 * Get the API base URL.
	 *
	 * @param array $config Platform config.
	 * @return string
	 */
	protected function get_base( array $config ) {
		if ( ! empty( $config['proxy_enabled'] ) && ! empty( $config['proxy_url'] ) ) {
			$proxy = untrailingslashit( trim( (string) $config['proxy_url'] ) );
			if ( wp_http_validate_url( $proxy ) ) {
				return $proxy;
			}
		}

		return self::DIRECT_BASE;
	}

	/**
	 * API base used by the connection test.
	 *
	 * @param array $config Platform config.
	 * @return string
	 */
	protected function connection_base( array $config ) {
		return $this->get_base( $config ) . '/bot' . rawurlencode( trim( (string) $config['token'] ) ) . '/';
	}

	/**
	 * Send via Telegram Bot API.
	 *
	 * @param array $data   Prepared data.
	 * @param array $config Platform config.
	 * @return array
	 */
	protected function dispatch( array $data, array $config ) {
		$token   = trim( (string) $config['token'] );
		$chat_id = trim( (string) $config['chat_id'] );
		$base    = $this->get_base( $config );
		$url     = $base . '/bot' . rawurlencode( $token ) . '/';
		$args    = $this->http_args( $config, 60 );

		if ( ! empty( $data['image_url'] ) ) {
			$response = Resanyar_Http::post_fields(
				$url . 'sendPhoto',
				$this->with_format(
					array(
						'chat_id' => $chat_id,
						'photo'   => $data['image_url'],
					),
					$data,
					$this->max_caption,
					'caption'
				),
				$args
			);

			return $this->check_response( $response );
		}

		$response = Resanyar_Http::post_fields(
			$url . 'sendMessage',
			$this->with_format(
				array( 'chat_id' => $chat_id ),
				$data,
				$this->max_text,
				'text'
			),
			$args
		);

		return $this->check_response( $response );
	}
}
