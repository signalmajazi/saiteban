<?php
/**
 * Eitaa sender (Eitaayar API).
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Eitaa sender.
 */
class Resanyar_Sender_Eitaa extends Resanyar_Sender_Base {

	/**
	 * Platform key.
	 *
	 * @var string
	 */
	protected $platform = 'eitaa';

	/**
	 * Display name.
	 *
	 * @var string
	 */
	protected $name = 'ایتا';

	/**
	 * Monogram.
	 *
	 * @var string
	 */
	protected $monogram = 'ای';

	/**
	 * Docs hint.
	 *
	 * @var string
	 */
	protected $docs_hint = 'در ایتایار (eitaayar.ir) ربات را به کانال اضافه کنید و توکن و شناسهٔ کانال (مثل @channel یا عدد chat_id) را از پنل ایتایار بردارید.';

	/**
	 * API base used by the connection test.
	 *
	 * @param array $config Platform config.
	 * @return string
	 */
	protected function connection_base( array $config ) {
		return 'https://eitaayar.ir/api/' . rawurlencode( trim( (string) $config['token'] ) ) . '/';
	}

	/**
	 * Send via Eitaayar API.
	 *
	 * Eitaayar needs the image uploaded as a file; when the image cannot be
	 * downloaded the message is delivered to the text endpoint instead.
	 *
	 * @param array $data   Prepared data.
	 * @param array $config Platform config.
	 * @return array
	 */
	protected function dispatch( array $data, array $config ) {
		$token   = trim( (string) $config['token'] );
		$chat_id = trim( (string) $config['chat_id'] );
		$base    = 'https://eitaayar.ir/api/' . rawurlencode( $token ) . '/';
		$args    = $this->http_args( $config, 60 );

		if ( ! empty( $data['image_url'] ) ) {
			$file = $this->download_image( $data['image_url'] );

			if ( $file && ( 'image/webp' === strtolower( (string) $file['mime'] ) || preg_match( '/\.webp$/i', (string) $file['name'] ) ) ) {
				// A WebP upload with a caption is rejected as a sticker by Eitaa.
				$converted = $this->convert_to_jpeg( $file );
				if ( $converted ) {
					$file = $converted;
				} else {
					$this->remove_file( $file );
					$file = null;
					Resanyar_Logger::warning( __( 'تبدیل تصویر WebP به JPEG ممکن نشد؛ پیام به‌صورت متنی ارسال می‌شود.', 'resanyar' ), $this->platform );
				}
			}

			if ( $file ) {
				$fields   = $this->with_format(
					array( 'chat_id' => $chat_id ),
					$data,
					$this->max_caption,
					'caption'
				);
				$response = Resanyar_Http::post_multipart( $base . 'sendFile', $fields, $file, $args );
				$result   = $this->check_response( $response );

				// Eitaa may reject an unknown parse_mode; retry the same image
				// as plain text before giving up on the photo.
				if ( empty( $result['success'] ) && isset( $fields['parse_mode'] ) ) {
					$response = Resanyar_Http::post_multipart(
						$base . 'sendFile',
						$this->plain_fields( $fields, $data, $this->max_caption, 'caption' ),
						$file,
						$args
					);
					$result = $this->check_response( $response );
				}

				$this->remove_file( $file );

				if ( ! empty( $result['success'] ) ) {
					return $result;
				}

				Resanyar_Logger::warning(
					sprintf(
						/* translators: %s: error message from Eitaa. */
						__( 'ارسال تصویر در ایتا انجام نشد (%s)؛ پیام به‌صورت متنی ارسال می‌شود.', 'resanyar' ),
						isset( $result['error'] ) ? $result['error'] : ''
					),
					$this->platform
				);
			} else {
				Resanyar_Logger::warning( __( 'تصویر شاخص دانلود نشد؛ پیام به‌صورت متنی ارسال می‌شود.', 'resanyar' ), $this->platform );
			}
		}

		$fields   = $this->with_format(
			array( 'chat_id' => $chat_id ),
			$data,
			$this->max_text,
			'text'
		);
		$response = Resanyar_Http::post_fields( $base . 'sendMessage', $fields, $args );
		$result   = $this->check_response( $response );

		if ( empty( $result['success'] ) && isset( $fields['parse_mode'] ) ) {
			$response = Resanyar_Http::post_fields(
				$base . 'sendMessage',
				$this->plain_fields( $fields, $data, $this->max_text, 'text' ),
				$args
			);
			$result = $this->check_response( $response );
		}

		return $result;
	}
}
