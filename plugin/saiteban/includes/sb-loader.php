<?php
/**
 * بارگذار فایل‌های کدگذاری‌شده سایت‌بان.
 *
 * در بسته نهایی، فایل‌های مهم افزونه کدگذاری می‌شوند و هنگام اجرا از همین
 * مسیر باز می‌شوند. فایل اصلی افزونه، فایل لایسنس راست‌چین و همین فایل
 * کدگذاری نمی‌شوند.
 *
 * توجه: eval در خود فایل کدگذاری‌شده (stub) صدا زده می‌شود، نه داخل تابع
 * زیر؛ چون eval داخل تابع، متغیرهای محلی فایلی که stub را include کرده
 * (مثل قالب‌های پیشخوان) نمی‌بیند.
 *
 * @package Siteban
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'saiteban_unpack' ) ) {
	/**
	 * باز کردن داده یک فایل کدگذاری‌شده و برگرداندن کد PHP آن.
	 *
	 * @param string $blob داده کدگذاری‌شده.
	 * @param string $key  کلید فایل.
	 * @return string|null
	 */
	function saiteban_unpack( $blob, $key ) {
		$raw = base64_decode( strtr( (string) $blob, '-_', '+/' ), true );

		if ( false === $raw || strlen( $raw ) < 18 ) {
			return null;
		}

		$flag = $raw[0];
		$iv   = substr( $raw, 1, 16 );
		$body = substr( $raw, 17 );

		$length = strlen( $body );
		$stream = '';

		for ( $i = 0; strlen( $stream ) < $length; $i++ ) {
			$stream .= hash( 'sha256', $key . $iv . pack( 'N', $i ), true );
		}

		$code = $body ^ substr( $stream, 0, $length );

		if ( 'z' === $flag ) {
			if ( ! function_exists( 'gzinflate' ) ) {
				return null;
			}
			$code = @gzinflate( $code );
		}

		if ( ! is_string( $code ) || '' === $code ) {
			return null;
		}

		return $code;
	}
}
