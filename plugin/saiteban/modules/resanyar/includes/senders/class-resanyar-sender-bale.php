<?php
/**
 * Bale sender.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bale sender.
 */
class Resanyar_Sender_Bale extends Resanyar_Sender_Base {

	/**
	 * Platform key.
	 *
	 * @var string
	 */
	protected $platform = 'bale';

	/**
	 * Display name.
	 *
	 * @var string
	 */
	protected $name = 'بله';

	/**
	 * Monogram.
	 *
	 * @var string
	 */
	protected $monogram = 'بل';

	/**
	 * Docs hint.
	 *
	 * @var string
	 */
	protected $docs_hint = 'در بله با @BotFather یک ربات بسازید، توکن را بردارید و ربات را در کانال خود ادمین کنید. شناسهٔ کانال را به شکل @channel یا عدد chat_id وارد کنید.';

	/**
	 * API base used by the connection test.
	 *
	 * @param array $config Platform config.
	 * @return string
	 */
	protected function connection_base( array $config ) {
		return 'https://tapi.bale.ai/bot' . rawurlencode( trim( (string) $config['token'] ) ) . '/';
	}

	/**
	 * Send via Bale Bot API.
	 *
	 * @param array $data   Prepared data.
	 * @param array $config Platform config.
	 * @return array
	 */
	protected function dispatch( array $data, array $config ) {
		$token   = trim( (string) $config['token'] );
		$chat_id = trim( (string) $config['chat_id'] );
		$base    = 'https://tapi.bale.ai/bot' . rawurlencode( $token ) . '/';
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
