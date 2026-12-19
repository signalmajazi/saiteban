<?php
/**
 * Soroush Plus sender.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Soroush Plus sender.
 */
class Resanyar_Sender_Soroush extends Resanyar_Sender_Base {

	/**
	 * Platform key.
	 *
	 * @var string
	 */
	protected $platform = 'soroush';

	/**
	 * Display name.
	 *
	 * @var string
	 */
	protected $name = 'سروش پلاس';

	/**
	 * Monogram.
	 *
	 * @var string
	 */
	protected $monogram = 'سر';

	/**
	 * Docs hint.
	 *
	 * @var string
	 */
	protected $docs_hint = 'از @BotFather در سروش پلاس توکن ربات را دریافت کنید، ربات را در کانال ادمین کنید و شناسهٔ کانال را وارد نمایید.';

	/**
	 * API base used by the connection test.
	 *
	 * @param array $config Platform config.
	 * @return string
	 */
	protected function connection_base( array $config ) {
		return 'https://api.splus.ir/bot' . rawurlencode( trim( (string) $config['token'] ) ) . '/';
	}

	/**
	 * Send via Soroush Plus Bot API.
	 *
	 * @param array $data   Prepared data.
	 * @param array $config Platform config.
	 * @return array
	 */
	protected function dispatch( array $data, array $config ) {
		$token   = trim( (string) $config['token'] );
		$chat_id = trim( (string) $config['chat_id'] );
		$base    = 'https://api.splus.ir/bot' . rawurlencode( $token ) . '/';
		$args    = $this->http_args( $config );

		if ( ! empty( $data['image_url'] ) ) {
			$response = Resanyar_Http::post_fields(
				$base . 'sendPhoto',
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
			$base . 'sendMessage',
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
