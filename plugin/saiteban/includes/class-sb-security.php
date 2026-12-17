<?php
/**
 * لایه امنیتی: محدودیت IP مسدود و ثبت ورودهای موفق.
 *
 * @package Siteban
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * محافظت‌های پایه.
 */
class SB_Security {

	/**
	 * هوک‌ها.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'enforce_blocked_ips' ), 1 );
		add_action( 'init', array( __CLASS__, 'guard_admin_access' ), 2 );
		add_action( 'login_init', array( __CLASS__, 'block_login_page' ), 1 );
		add_action( 'wp_login', array( __CLASS__, 'log_success' ), 20, 2 );
		add_filter( 'xmlrpc_enabled', array( __CLASS__, 'maybe_disable_xmlrpc' ) );
	}

	/**
	 * نام کوکی نشانگر ورود از طریق اپ.
	 */
	const APP_COOKIE = 'saiteban_app_admin';

	/**
	 * آیا قفل ورود پیشخوان روشن است.
	 *
	 * @return bool
	 */
	public static function admin_lock_active() {
		if ( defined( 'SAITEBAN_ALLOW_ADMIN_LOGIN' ) && SAITEBAN_ALLOW_ADMIN_LOGIN ) {
			return false;
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return false;
		}

		if ( SB_Safe::is_safe_mode() ) {
			return false;
		}

		return ! empty( SB_Settings::get( 'lock_admin_login', 0 ) );
	}

	/**
	 * مقدار امضای کوکی نشانگر اپ.
	 *
	 * @param int $user_id شناسه کاربر.
	 * @param int $expires زمان انقضا.
	 * @return string
	 */
	private static function marker_signature( $user_id, $expires ) {
		return hash_hmac( 'sha256', (int) $user_id . '|' . (int) $expires, wp_salt( 'auth' ) . '|sb-app-admin' );
	}

	/**
	 * نشان‌گذاری مرورگری که از طریق لینک اپ وارد پیشخوان شده است.
	 *
	 * @param int  $user_id  شناسه کاربر.
	 * @param bool $remember مدت طولانی.
	 */
	public static function set_app_marker( $user_id, $remember = true ) {
		$expires = time() + ( $remember ? 14 * DAY_IN_SECONDS : 2 * DAY_IN_SECONDS );
		$value   = (int) $user_id . '|' . $expires . '|' . self::marker_signature( $user_id, $expires );

		$args = array(
			'expires'  => $expires,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		);

		if ( PHP_VERSION_ID >= 70300 ) {
			setcookie( self::APP_COOKIE, $value, $args );
		} else {
			setcookie( self::APP_COOKIE, $value, $expires, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		}

		$_COOKIE[ self::APP_COOKIE ] = $value;
	}

	/**
	 * پاک کردن نشانگر اپ.
	 */
	public static function clear_app_marker() {
		if ( PHP_VERSION_ID >= 70300 ) {
			setcookie(
				self::APP_COOKIE,
				'',
				array(
					'expires'  => time() - YEAR_IN_SECONDS,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => COOKIE_DOMAIN,
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		} else {
			setcookie( self::APP_COOKIE, '', time() - YEAR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		}

		unset( $_COOKIE[ self::APP_COOKIE ] );
	}

	/**
	 * آیا این مرورگر نشانگر معتبر ورود از اپ دارد.
	 *
	 * @return bool
	 */
	public static function has_valid_marker() {
		if ( empty( $_COOKIE[ self::APP_COOKIE ] ) ) {
			return false;
		}

		$parts = explode( '|', (string) wp_unslash( $_COOKIE[ self::APP_COOKIE ] ) );

		if ( 3 !== count( $parts ) ) {
			return false;
		}

		$user_id = (int) $parts[0];
		$expires = (int) $parts[1];

		if ( $user_id <= 0 || $expires < time() ) {
			return false;
		}

		if ( get_current_user_id() !== $user_id ) {
			return false;
		}

		return hash_equals( self::marker_signature( $user_id, $expires ), (string) $parts[2] );
	}

	/**
	 * مسدودکردن ورود از wp-login.php وقتی قفل روشن است.
	 *
	 * خروج از حساب و رمز صفحه‌های محافظت‌شده مجاز می‌مانند.
	 */
	public static function block_login_page() {
		if ( ! self::admin_lock_active() ) {
			return;
		}

		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'login'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( in_array( $action, array( 'logout', 'postpass' ), true ) ) {
			return;
		}

		status_header( 403 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );

		echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ورود از مرورگر غیرفعال است</title></head><body style="font-family:Tahoma,sans-serif;background:#0f172a;color:#e2e8f0;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0;padding:24px"><div style="max-width:420px;text-align:center;background:#1e293b;border:1px solid #334155;border-radius:18px;padding:28px"><div style="font-size:44px;line-height:1">🔒</div><h1 style="font-size:19px;margin:14px 0 8px">ورود به پیشخوان از مرورگر بسته است</h1><p style="font-size:13px;line-height:1.9;color:#94a3b8;margin:0">مدیر سایت ورود به پیشخوان وردپرس را فقط از داخل اپلیکیشن «سایت‌بان» فعال کرده است. برای ورود، از دکمهٔ «ورود به پیشخوان» در اپ استفاده کنید.</p></div></body></html>';
		exit;
	}

	/**
	 * بستن دسترسی پیشخوان برای نشست‌هایی که از اپ نیامده‌اند.
	 */
	public static function guard_admin_access() {
		if ( ! self::admin_lock_active() || ! is_admin() ) {
			return;
		}

		// درخواست‌های API (REST و admin-ajax) صفحهٔ پیشخوان نیستند و احراز هویت خودشان را دارند.
		if ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
			return;
		}

		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || isset( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		if ( isset( $_SERVER['REQUEST_URI'] ) && false !== strpos( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), '/wp-json/' ) ) {
			return;
		}

		if ( ! is_user_logged_in() ) {
			return;
		}

		if ( self::has_valid_marker() ) {
			return;
		}

		// درخواست‌های REST با امضای دستگاه اپ (بدون کوکی) جداگانه احراز هویت می‌شوند.
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}

		$user_id = get_current_user_id();

		wp_logout();

		if ( $user_id ) {
			SB_Activity::log( 'admin_lock_kick', 'security', 0, 'نشست پیشخوان بدون اپ بسته شد', $user_id );
		}

		nocache_headers();
		wp_safe_redirect( add_query_arg( 'saiteban_admin_locked', '1', home_url( '/' ) ) );
		exit;
	}

	/**
	 * مسدودسازی IPهای فهرست‌شده.
	 */
	public static function enforce_blocked_ips() {
		$blocked = SB_Settings::blocked_ips();
		if ( empty( $blocked ) ) {
			return;
		}

		if ( is_user_logged_in() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}

		if ( in_array( SB_Auth::client_ip(), $blocked, true ) ) {
			status_header( 403 );
			nocache_headers();
			echo '<!doctype html><html dir="rtl"><meta charset="utf-8"><title>دسترسی مسدود است</title><body style="font-family:Tahoma,sans-serif;padding:40px;text-align:center"><h1>دسترسی مسدود است</h1><p>آدرس شبکه شما توسط مدیر سایت مسدود شده است.</p></body></html>';
			exit;
		}
	}

	/**
	 * ثبت ورود موفق.
	 *
	 * @param string  $user_login نام کاربری.
	 * @param WP_User $user       کاربر.
	 */
	public static function log_success( $user_login, $user ) {
		global $wpdb;

		$wpdb->insert(
			SB_Install::table( 'logins' ),
			array(
				'ip'         => SB_Auth::client_ip(),
				'username'   => substr( (string) $user_login, 0, 120 ),
				'success'    => 1,
				'user_agent' => isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 200 ) : '',
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%d', '%s', '%s' )
		);
	}

	/**
	 * آیا XML-RPC باید غیرفعال بماند.
	 *
	 * @param bool $enabled وضعیت.
	 * @return bool
	 */
	public static function maybe_disable_xmlrpc( $enabled ) {
		if ( self::admin_lock_active() ) {
			return false;
		}
		$blocked = SB_Settings::blocked_ips();
		if ( ! empty( $blocked ) && in_array( SB_Auth::client_ip(), $blocked, true ) ) {
			return false;
		}
		return $enabled;
	}

	/**
	 * تغییر رمز عبور کاربر بدون ایمیل.
	 *
	 * @param int    $user_id  شناسه.
	 * @param string $password رمز جدید.
	 * @return true|WP_Error
	 */
	public static function set_password( $user_id, $password ) {
		if ( strlen( (string) $password ) < 8 ) {
			return new WP_Error( 'sb_weak_password', 'رمز عبور باید حداقل ۸ کاراکتر باشد.', array( 'status' => 400 ) );
		}

		$result = wp_update_user(
			array(
				'ID'        => (int) $user_id,
				'user_pass' => (string) $password,
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		WP_Session_Tokens::get_instance( (int) $user_id )->destroy_all();

		return true;
	}
}
