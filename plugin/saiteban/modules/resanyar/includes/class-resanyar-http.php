<?php
/**
 * Thin wrapper around the WordPress HTTP API.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTTP client.
 */
class Resanyar_Http {

	/**
	 * Perform a request and normalize the response.
	 *
	 * @param string $method HTTP method.
	 * @param string $url    Request URL.
	 * @param array  $args   wp_remote_request arguments.
	 * @return array{ok:bool,code:int,data:mixed,error:string}
	 */
	protected static function request( $method, $url, array $args = array() ) {
		$defaults = array(
			'method'      => $method,
			'timeout'     => 30,
			'redirection' => 3,
			'user-agent'  => 'Resanyar/' . RESANYAR_VERSION . '; ' . home_url(),
		);

		$args     = array_merge( $defaults, $args );
		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'    => false,
				'code'  => 0,
				'data'  => null,
				'error' => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		$data = '' !== $body ? json_decode( $body, true ) : null;

		$error = '';
		if ( $code < 200 || $code >= 300 ) {
			$error = self::extract_error( $data, $body );
			if ( '' === $error ) {
				/* translators: %d: HTTP status code. */
				$error = sprintf( __( 'پاسخ نامعتبر سرور (کد %d)', 'resanyar' ), $code );
			}
		} elseif ( '' !== $body && ! is_array( $data ) ) {
			$error = __( 'پاسخ سرور قابل خواندن نیست.', 'resanyar' );
		}

		return array(
			'ok'    => '' === $error,
			'code'  => $code,
			'data'  => $data,
			'error' => $error,
		);
	}

	/**
	 * POST a JSON payload.
	 *
	 * @param string $url     URL.
	 * @param array  $payload Payload.
	 * @param array  $args    Extra arguments.
	 * @return array
	 */
	public static function post_json( $url, $payload, array $args = array() ) {
		$args['headers'] = array_merge(
			isset( $args['headers'] ) ? (array) $args['headers'] : array(),
			array( 'Content-Type' => 'application/json; charset=utf-8' )
		);
		$args['body']    = wp_json_encode( $payload );

		return self::request( 'POST', $url, $args );
	}

	/**
	 * POST regular form fields.
	 *
	 * @param string $url    URL.
	 * @param array  $fields Fields.
	 * @param array  $args   Extra arguments.
	 * @return array
	 */
	public static function post_fields( $url, array $fields, array $args = array() ) {
		$args['body'] = $fields;

		return self::request( 'POST', $url, $args );
	}

	/**
	 * POST a multipart form with one uploaded file.
	 *
	 * @param string $url        URL.
	 * @param array  $fields     Text fields.
	 * @param array  $file       File data: path, name, mime.
	 * @param array  $args       Extra arguments.
	 * @return array
	 */
	public static function post_multipart( $url, array $fields, array $file, array $args = array() ) {
		if ( empty( $file['path'] ) || ! is_readable( $file['path'] ) ) {
			return array(
				'ok'    => false,
				'code'  => 0,
				'data'  => null,
				'error' => __( 'فایل ارسالی قابل خواندن نیست.', 'resanyar' ),
			);
		}

		$boundary = '----resanyar' . wp_generate_password( 24, false, false );
		$body     = '';

		foreach ( $fields as $name => $value ) {
			if ( null === $value || '' === $value ) {
				continue;
			}
			$body .= '--' . $boundary . "\r\n";
			$body .= 'Content-Disposition: form-data; name="' . str_replace( '"', '', $name ) . '"' . "\r\n\r\n";
			$body .= (string) $value . "\r\n";
		}

		$file_name = isset( $file['name'] ) ? $file['name'] : basename( $file['path'] );
		$file_mime = isset( $file['mime'] ) && $file['mime'] ? $file['mime'] : 'application/octet-stream';
		$contents  = file_get_contents( $file['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local temporary file.

		if ( false === $contents ) {
			return array(
				'ok'    => false,
				'code'  => 0,
				'data'  => null,
				'error' => __( 'خطا در خواندن فایل تصویر.', 'resanyar' ),
			);
		}

		$body .= '--' . $boundary . "\r\n";
		$body .= 'Content-Disposition: form-data; name="file"; filename="' . str_replace( '"', '', $file_name ) . '"' . "\r\n";
		$body .= 'Content-Type: ' . $file_mime . "\r\n\r\n";
		$body .= $contents . "\r\n";
		$body .= '--' . $boundary . "--\r\n";

		$args['headers'] = array_merge(
			isset( $args['headers'] ) ? (array) $args['headers'] : array(),
			array( 'Content-Type' => 'multipart/form-data; boundary=' . $boundary )
		);
		$args['body']    = $body;

		return self::request( 'POST', $url, $args );
	}

	/**
	 * GET a URL.
	 *
	 * @param string $url  URL.
	 * @param array  $args Arguments.
	 * @return array
	 */
	public static function get( $url, array $args = array() ) {
		return self::request( 'GET', $url, $args );
	}

	/**
	 * Extract a readable error message from an API response.
	 *
	 * @param mixed  $data    Decoded response.
	 * @param string $body    Raw body.
	 * @return string
	 */
	public static function extract_error( $data, $body = '' ) {
		if ( is_array( $data ) ) {
			$candidates = array();
			foreach ( array( 'description', 'message', 'error', 'status', 'status_det' ) as $key ) {
				if ( isset( $data[ $key ] ) && is_string( $data[ $key ] ) && '' !== $data[ $key ] ) {
					$candidates[] = $data[ $key ];
				}
			}
			if ( isset( $data['data'] ) && is_array( $data['data'] ) ) {
				foreach ( array( 'description', 'message', 'status' ) as $key ) {
					if ( isset( $data['data'][ $key ] ) && is_string( $data['data'][ $key ] ) && '' !== $data['data'][ $key ] ) {
						$candidates[] = $data['data'][ $key ];
					}
				}
			}
			if ( $candidates ) {
				return trim( ' :' !== implode( ' : ', $candidates ) ? implode( ' - ', array_unique( $candidates ) ) : '' );
			}
		}

		if ( is_string( $body ) && '' !== $body ) {
			$preview = wp_strip_all_tags( $body );
			if ( function_exists( 'mb_substr' ) ) {
				$preview = mb_substr( $preview, 0, 200 );
			} else {
				$preview = substr( $preview, 0, 200 );
			}
			return trim( $preview );
		}

		return '';
	}
}
