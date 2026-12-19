<?php
/**
 * سازگاری با نسخه‌های قدیمی‌تر وردپرس.
 *
 * افزونه از وردپرس 5.0 و PHP 7.0 به بالا کار می‌کند. توابع تاریخ و منطقهٔ زمانی
 * که در وردپرس 5.3 اضافه شدند، اینجا در صورت نبودن تعریف می‌شوند تا همهٔ بخش‌ها
 * روی نسخه‌های قدیمی‌تر هم بدون خطا اجرا شوند.
 *
 * @package Siteban
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wp_timezone_string' ) ) {
	/**
	 * نام یا آفست منطقهٔ زمانی سایت.
	 *
	 * @return string
	 */
	function wp_timezone_string() {
		$timezone_string = get_option( 'timezone_string' );

		if ( $timezone_string ) {
			return $timezone_string;
		}

		$offset    = (float) get_option( 'gmt_offset' );
		$hours     = (int) $offset;
		$minutes   = ( $offset - $hours );
		$sign      = ( $offset < 0 ) ? '-' : '+';
		$abs_hour  = abs( $hours );
		$abs_mins  = abs( $minutes * 60 );
		$tz_offset = sprintf( '%s%02d:%02d', $sign, $abs_hour, $abs_mins );

		return $tz_offset;
	}
}

if ( ! function_exists( 'wp_timezone' ) ) {
	/**
	 * شیء منطقهٔ زمانی سایت.
	 *
	 * @return DateTimeZone
	 */
	function wp_timezone() {
		static $timezone = null;

		if ( null !== $timezone ) {
			return $timezone;
		}

		$timezone_string = get_option( 'timezone_string' );

		if ( $timezone_string ) {
			$timezone = new DateTimeZone( $timezone_string );
			return $timezone;
		}

		$offset    = (float) get_option( 'gmt_offset' );
		$hours     = (int) $offset;
		$minutes   = ( $offset - $hours );
		$sign      = ( $offset < 0 ) ? '-' : '+';
		$abs_hour  = abs( $hours );
		$abs_mins  = abs( $minutes * 60 );
		$tz_offset = sprintf( '%s%02d:%02d', $sign, $abs_hour, $abs_mins );

		$timezone = new DateTimeZone( $tz_offset );

		return $timezone;
	}
}

if ( ! function_exists( 'wp_date' ) ) {
	/**
	 * قالب‌بندی تاریخ بر اساس منطقهٔ زمانی و زبان سایت.
	 *
	 * @param string          $format    قالب تاریخ.
	 * @param int|float|null  $timestamp زمان یونیکس.
	 * @param DateTimeZone    $timezone  منطقهٔ زمانی (اختیاری).
	 * @return string|false
	 */
	function wp_date( $format, $timestamp = null, $timezone = null ) {
		global $wp_locale;

		if ( null === $timestamp ) {
			$timestamp = time();
		} elseif ( ! is_numeric( $timestamp ) ) {
			return false;
		}

		if ( ! $timezone ) {
			$timezone = wp_timezone();
		}

		$datetime = date_create( '@' . (int) $timestamp );
		if ( ! $datetime ) {
			return false;
		}
		$datetime->setTimezone( $timezone );

		if ( empty( $wp_locale ) || empty( $wp_locale->month ) || empty( $wp_locale->weekday ) ) {
			$date = $datetime->format( $format );
		} else {
			// قالب کوتاه r اجزای قابل ترجمه دارد؛ بازش می‌کنیم.
			$format = preg_replace( '/(?<!\\\\)r/', DATE_RFC2822, $format );

			$new_format    = '';
			$format_length = strlen( $format );
			$month         = $wp_locale->get_month( $datetime->format( 'm' ) );
			$weekday       = $wp_locale->get_weekday( $datetime->format( 'w' ) );

			for ( $i = 0; $i < $format_length; $i++ ) {
				switch ( $format[ $i ] ) {
					case 'D':
						$new_format .= addcslashes( $wp_locale->get_weekday_abbrev( $weekday ), '\\A..Za..z' );
						break;
					case 'F':
						$new_format .= addcslashes( $month, '\\A..Za..z' );
						break;
					case 'l':
						$new_format .= addcslashes( $weekday, '\\A..Za..z' );
						break;
					case 'M':
						$new_format .= addcslashes( $wp_locale->get_month_abbrev( $month ), '\\A..Za..z' );
						break;
					case 'a':
						$new_format .= addcslashes( $wp_locale->get_meridiem( $datetime->format( 'a' ) ), '\\A..Za..z' );
						break;
					case 'A':
						$new_format .= addcslashes( $wp_locale->get_meridiem( $datetime->format( 'A' ) ), '\\A..Za..z' );
						break;
					case '\\':
						$new_format .= $format[ $i ];

						// نویسه‌ای که بعد از بک‌اسلش می‌آید بدون ترجمه اضافه می‌شود.
						if ( $i < $format_length ) {
							$new_format .= $format[ ++$i ];
						}
						break;
					default:
						$new_format .= $format[ $i ];
						break;
				}
			}

			$date = $datetime->format( $new_format );

			if ( function_exists( 'wp_maybe_decline_date' ) ) {
				$date = wp_maybe_decline_date( $date );
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$date = apply_filters( 'wp_date', $date, $format, $timestamp, $timezone );
		}

		return $date;
	}
}
