<?php
/**
 * احراز هویت دستگاه‌ها و امضای درخواست.
 *
 * @package Siteban
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * مدیریت دستگاه‌های متصل به اپ.
 */
class SB_Auth {

	const SCOPES       = array( 'read' => 1, 'write' => 2, 'admin' => 3 );
	const CLOCK_SKEW   = 300;
	const RATE_LIMIT   = 180;
	const PAIR_WINDOW  = 900;
	const PAIRING_TTL  = 600; // ۱۰ دقیقه.
	const PAIR_CODE_TRIES = 5; // حداکثر تلاش اشتباه برای هر کد.

	/**
	 * ثبت هوک‌ها.
	 */
	public static function init() {
		// احراز هویت روی REST از طریق permission_callback انجام می‌شود.
	}

	/**
	 * آی‌پی کاربر.
	 *
	 * @return string
	 */
	public static function client_ip() {
		$keys = array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR' );
		foreach ( $keys as $key ) {
			if ( empty( $_SERVER[ $key ] ) ) {
				continue;
			}
			$value = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
			$parts = explode( ',', $value );
			$ip    = trim( $parts[0] );
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return $ip;
			}
		}
		return '0.0.0.0';
	}

	/**
	 * ساخت کد اتصال یک‌بارمصرف.
	 *
	 * @param string $scope   سطح دسترسی دستگاه.
	 * @param int    $user_id کاربر مالک دستگاه.
	 * @param string $label   نام دستگاه.
	 * @param int    $ttl     عمر کد به ثانیه (صفر = مقدار تنظیمات).
	 * @return array{code:string,expires:int,expires_at:string}
	 */
	public static function create_pairing_code( $scope = 'admin', $user_id = 0, $label = '', $ttl = 0 ) {
		$scope = self::normalize_scope( $scope );
		$ttl   = $ttl > 0 ? (int) $ttl : self::PAIRING_TTL;
		$ttl   = min( max( 120, $ttl ), self::PAIRING_TTL );
		$code  = SB_Crypto::pairing_code( 8 );

		$data = array(
			'scope'   => $scope,
			'user_id' => $user_id ? (int) $user_id : get_current_user_id(),
			'label'   => substr( sanitize_text_field( $label ), 0, 60 ),
			'ip'      => self::client_ip(),
			'created' => time(),
		);

		set_transient( 'sb_pair_' . SB_Crypto::hash( $code ), $data, $ttl );

		return array(
			'code'       => $code,
			'expires'    => $ttl,
			'expires_at' => gmdate( 'c', time() + $ttl ),
		);
	}

	/**
	 * نرمال‌سازی سطح دسترسی.
	 *
	 * @param string $scope ورودی.
	 * @return string
	 */
	public static function normalize_scope( $scope ) {
		$scope = strtolower( (string) $scope );
		return isset( self::SCOPES[ $scope ] ) ? $scope : 'read';
	}

	/**
	 * مصرف کد اتصال و ساخت دستگاه.
	 *
	 * @param string $code    کد اتصال.
	 * @param array  $device  اطلاعات دستگاه (name, platform).
	 * @return array|WP_Error
	 */
	public static function pair( $code, $device ) {
		$code = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $code ) );

		if ( strlen( $code ) !== 8 ) {
			return new WP_Error( 'sb_invalid_code', 'کد اتصال نامعتبر است.', array( 'status' => 400 ) );
		}

		$ip_key = 'sb_pairfail_' . md5( self::client_ip() );
		$fails  = (int) get_transient( $ip_key );
		if ( $fails >= 12 ) {
			return new WP_Error( 'sb_rate_limited', 'تعداد تلاش‌ها بیش از حد مجاز است. چند دقیقه دیگر دوباره امتحان کنید.', array( 'status' => 429 ) );
		}

		$hash = SB_Crypto::hash( $code );
		$key  = 'sb_pair_' . $hash;

		// حداقل عمر باقی‌ماندهٔ کد: اگر سایت در همان لحظه ساخته شده باشد
		// باز هم باید چند ثانیه فرصت اتصال باشد، ولی هرگز بیشتر از ۱۰ دقیقه نیست.
		$tries_key = 'sb_pair_try_' . $hash;
		$tries     = (int) get_transient( $tries_key );
		if ( $tries >= self::PAIR_CODE_TRIES ) {
			delete_transient( $key );
			set_transient( $ip_key, $fails + 1, self::PAIR_WINDOW );
			return new WP_Error( 'sb_code_locked', 'این کد اتصال به دلیل تلاش‌های ناموفق باطل شد. از پیشخوان کد تازه بسازید.', array( 'status' => 429 ) );
		}

		$data = get_transient( $key );

		if ( ! is_array( $data ) || empty( $data['user_id'] ) ) {
			set_transient( $ip_key, $fails + 1, self::PAIR_WINDOW );
			return new WP_Error( 'sb_code_expired', 'کد اتصال منقضی شده یا وجود ندارد. از پیشخوان سایت کد تازه بسازید.', array( 'status' => 400 ) );
		}

		// عمر کد مستقل از کش آبجکت هم بررسی می‌شود.
		if ( ! empty( $data['created'] ) && ( time() - (int) $data['created'] ) > self::PAIRING_TTL ) {
			delete_transient( $key );
			set_transient( $ip_key, $fails + 1, self::PAIR_WINDOW );
			return new WP_Error( 'sb_code_expired', 'کد اتصال منقضی شده است. از پیشخوان سایت کد تازه بسازید.', array( 'status' => 400 ) );
		}

		$user = get_user_by( 'id', (int) $data['user_id'] );
		if ( ! $user ) {
			delete_transient( $key );
			return new WP_Error( 'sb_user_missing', 'کاربر مربوط به این کد یافت نشد.', array( 'status' => 400 ) );
		}

		$allowed_roles = (array) SB_Settings::get( 'allowed_roles', array() );
		$user_roles    = (array) $user->roles;
		if ( ! array_intersect( $user_roles, $allowed_roles ) && ! user_can( $user, 'manage_options' ) ) {
			set_transient( $tries_key, $tries + 1, self::PAIRING_TTL );
			return new WP_Error( 'sb_role_not_allowed', 'نقش این کاربر برای اتصال به اپ مجاز نیست.', array( 'status' => 403 ) );
		}

		$scope = self::normalize_scope( $data['scope'] ?? 'read' );
		$label = ! empty( $data['label'] ) ? $data['label'] : '';

		// سقف دستگاه پیش از مصرف کد بررسی می‌شود تا کد بی‌دلیل نسوزد.
		$max = (int) SB_Settings::get( 'max_devices', 3 );
		if ( $max > 0 && self::active_device_count() >= $max ) {
			return new WP_Error(
				'sb_device_limit',
				sprintf( 'سقف دستگاه‌های متصل (%d دستگاه) پر است. در تنظیمات اپ یکی از دستگاه‌های قبلی را خارج کنید.', $max ),
				array( 'status' => 403 )
			);
		}

		// مصرف یک‌بارهٔ اتمیک: delete_transient فقط وقتی true برمی‌گرداند که همین
		// درخواست ردیف را برداشته باشد؛ دو درخواست هم‌زمان نمی‌توانند هر دو وارد شوند.
		if ( ! delete_transient( $key ) ) {
			return new WP_Error( 'sb_code_used', 'این کد اتصال قبلاً استفاده شده است. از پیشخوان کد تازه بسازید.', array( 'status' => 400 ) );
		}

		return self::open_session( $user, $device, $scope, $label, 'pair' );
	}

	/**
	 * تعداد دستگاه‌های فعال.
	 *
	 * @return int
	 */
	public static function active_device_count() {
		global $wpdb;
		$table = SB_Install::table( 'devices' );
		return (int) $wpdb->get_var( "SELECT COUNT(id) FROM {$table} WHERE revoked = 0" );
	}

	/**
	 * ساخت نشست دستگاه برای یک کاربر (مشترک بین کد اتصال، رمز و رمز برنامه).
	 *
	 * @param WP_User $user          کاربر.
	 * @param array   $device        نام و پلتفرم دستگاه.
	 * @param string  $scope         سطح دسترسی.
	 * @param string  $fallback_name نام پیش‌فرض دستگاه.
	 * @param string  $via           راه اتصال.
	 * @return array|WP_Error
	 */
	private static function open_session( $user, $device, $scope, $fallback_name = '', $via = 'pair' ) {
		global $wpdb;

		$max = (int) SB_Settings::get( 'max_devices', 3 );

		if ( $max > 0 && self::active_device_count() >= $max ) {
			return new WP_Error(
				'sb_device_limit',
				sprintf( 'سقف دستگاه‌های متصل (%d دستگاه) پر است. در تنظیمات اپ یکی از دستگاه‌های قبلی را خارج کنید.', $max ),
				array( 'status' => 403 )
			);
		}

		$token  = SB_Crypto::new_device_token();
		$name   = ! empty( $device['name'] ) ? substr( sanitize_text_field( $device['name'] ), 0, 60 ) : ( $fallback_name ? $fallback_name : 'دستگاه بدون نام' );
		$plat   = ! empty( $device['platform'] ) ? substr( sanitize_text_field( $device['platform'] ), 0, 30 ) : '';
		$row_id = self::insert_device(
			array(
				'device_id'   => $token['device_id'],
				'secret_hash' => SB_Crypto::hash( $token['secret'] ),
				'name'        => $name,
				'platform'    => $plat,
				'user_id'     => (int) $user->ID,
				'scope'       => self::normalize_scope( $scope ),
			)
		);

		if ( is_wp_error( $row_id ) ) {
			return $row_id;
		}

		// نشست‌های قبلیِ همین نوع گوشی که هیچ‌وقت استفاده نشده‌اند بسته می‌شوند؛
		// تا وقتی اتصال بارها تکرار شود، فهرست دستگاه‌ها پر از ردیف تکراری نشود.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . SB_Install::table( 'devices' ) . "
				SET revoked = 1
				WHERE user_id = %d AND platform = %s AND id <> %d AND revoked = 0
				AND ( last_seen_at IS NULL OR last_seen_at = created_at )",
				(int) $user->ID,
				$plat,
				(int) $row_id
			)
		);

		SB_Activity::log( 'device_paired', 'device', $row_id, sprintf( 'دستگاه «%s» به حساب متصل شد (%s)', $name, $via ), (int) $user->ID );

		return array(
			'token'     => $token['token'],
			'device_id' => $token['device_id'],
			'secret'    => $token['secret'],
			'scope'     => self::normalize_scope( $scope ),
			'user'      => array(
				'id'        => (int) $user->ID,
				'name'      => $user->display_name,
				'login'     => $user->user_login,
				'roles'     => array_values( (array) $user->roles ),
				'avatar'    => get_avatar_url( $user->ID, array( 'size' => 96 ) ),
			),
		);
	}

	/**
	 * بررسی مجاز بودن نقش کاربر برای اتصال.
	 *
	 * @param WP_User $user کاربر.
	 * @return true|WP_Error
	 */
	private static function check_user_role( $user ) {
		$allowed_roles = (array) SB_Settings::get( 'allowed_roles', array() );
		$user_roles    = (array) $user->roles;

		if ( ! array_intersect( $user_roles, $allowed_roles ) && ! user_can( $user, 'manage_options' ) ) {
			return new WP_Error( 'sb_role_not_allowed', 'نقش این کاربر برای اتصال به اپ مجاز نیست.', array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * سطح دسترسی مناسب برای یک کاربر.
	 *
	 * @param WP_User $user کاربر.
	 * @return string
	 */
	private static function scope_for_user( $user ) {
		if ( user_can( $user, 'manage_options' ) ) {
			return 'admin';
		}
		if ( user_can( $user, 'edit_posts' ) ) {
			return 'write';
		}
		return 'read';
	}

	/**
	 * محدودیت تلاش ورود با رمز.
	 *
	 * @param bool $fail ثبت یک تلاش ناموفق.
	 * @return true|WP_Error
	 */
	private static function login_throttle( $fail = false ) {
		$key  = 'sb_loginfail_' . md5( self::client_ip() );
		$rows = (int) get_transient( $key );

		if ( $rows >= 10 ) {
			return new WP_Error( 'sb_rate_limited', 'تعداد تلاش‌های ورود بیش از حد مجاز است. چند دقیقه دیگر امتحان کنید.', array( 'status' => 429 ) );
		}

		if ( $fail ) {
			set_transient( $key, $rows + 1, 10 * MINUTE_IN_SECONDS );
		}

		return true;
	}

	/**
	 * ورود با نام کاربری و رمز وردپرس.
	 *
	 * @param array $params login, password, device.
	 * @return array|WP_Error
	 */
	public static function login_password( array $params ) {
		$throttle = self::login_throttle();
		if ( is_wp_error( $throttle ) ) {
			return $throttle;
		}

		$login    = sanitize_user( (string) ( $params['login'] ?? '' ), true );
		$password = (string) ( $params['password'] ?? '' );

		if ( '' === $login || '' === $password ) {
			return new WP_Error( 'sb_credentials_missing', 'نام کاربری و رمز عبور را وارد کنید.', array( 'status' => 400 ) );
		}

		$user = wp_authenticate( $login, $password );

		if ( is_wp_error( $user ) ) {
			self::login_throttle( true );
			return new WP_Error( 'sb_bad_credentials', 'نام کاربری یا رمز عبور درست نیست.', array( 'status' => 401 ) );
		}

		$role = self::check_user_role( $user );
		if ( is_wp_error( $role ) ) {
			return $role;
		}

		$scope = self::scope_for_user( $user );
		if ( isset( $params['scope'] ) ) {
			$want = self::normalize_scope( $params['scope'] );
			if ( self::SCOPES[ $want ] <= self::SCOPES[ $scope ] ) {
				$scope = $want;
			}
		}

		return self::open_session( $user, (array) ( $params['device'] ?? array() ), $scope, '', 'password' );
	}

	/**
	 * ورود با Application Password وردپرس.
	 *
	 * @param array $params login, password, device.
	 * @return array|WP_Error
	 */
	public static function login_app_password( array $params ) {
		$throttle = self::login_throttle();
		if ( is_wp_error( $throttle ) ) {
			return $throttle;
		}

		$login    = sanitize_user( (string) ( $params['login'] ?? '' ), true );
		$password = trim( (string) ( $params['password'] ?? '' ) );

		if ( '' === $login || '' === $password ) {
			return new WP_Error( 'sb_credentials_missing', 'نام کاربری و رمز برنامه را وارد کنید.', array( 'status' => 400 ) );
		}

		if ( ! function_exists( 'wp_is_application_passwords_available' ) || ! wp_is_application_passwords_available() || ! class_exists( 'WP_Application_Passwords' ) ) {
			return new WP_Error( 'sb_app_passwords_unavailable', 'رمز برنامه در این سایت فعال نیست.', array( 'status' => 400 ) );
		}

		$user = get_user_by( 'login', $login );
		if ( ! $user ) {
			$user = get_user_by( 'email', $login );
		}

		if ( ! $user || ! wp_is_application_passwords_available_for_user( $user ) ) {
			self::login_throttle( true );
			return new WP_Error( 'sb_bad_credentials', 'نام کاربری یا رمز برنامه درست نیست.', array( 'status' => 401 ) );
		}

		$check = WP_Application_Passwords::check_password( $password, $user->ID );

		if ( empty( $check ) ) {
			self::login_throttle( true );
			return new WP_Error( 'sb_bad_credentials', 'نام کاربری یا رمز برنامه درست نیست.', array( 'status' => 401 ) );
		}

		$role = self::check_user_role( $user );
		if ( is_wp_error( $role ) ) {
			return $role;
		}

		return self::open_session( $user, (array) ( $params['device'] ?? array() ), self::scope_for_user( $user ), '', 'app_password' );
	}

	/**
	 * تغییر نام دستگاه.
	 *
	 * @param int    $id   شناسه ردیف.
	 * @param string $name نام تازه.
	 * @return bool
	 */
	public static function rename_device( $id, $name ) {
		global $wpdb;

		$name = substr( sanitize_text_field( (string) $name ), 0, 60 );

		if ( '' === $name ) {
			return false;
		}

		$table = SB_Install::table( 'devices' );
		$done  = $wpdb->update( $table, array( 'name' => $name ), array( 'id' => (int) $id ), array( '%s' ), array( '%d' ) );

		return false !== $done;
	}

	/**
	 * ساخت دستگاه آزمایشی برای «آزمون اتصال» پیشخوان.
	 *
	 * @param array $token   خروجی new_device_token.
	 * @param int   $user_id کاربر.
	 * @return int|WP_Error شناسه ردیف.
	 */
	public static function create_test_device( $token, $user_id ) {
		return self::insert_device(
			array(
				'device_id'   => $token['device_id'],
				'secret_hash' => SB_Crypto::hash( $token['secret'] ),
				'name'        => 'آزمون اتصال پیشخوان',
				'platform'    => 'selftest',
				'user_id'     => (int) $user_id,
				'scope'       => 'read',
			)
		);
	}

	/**
	 * درج دستگاه.
	 *
	 * @param array $args داده‌ها.
	 * @return int|WP_Error
	 */
	private static function insert_device( array $args ) {
		global $wpdb;

		$ok = $wpdb->insert(
			SB_Install::table( 'devices' ),
			array(
				'device_id'   => $args['device_id'],
				'secret_hash' => $args['secret_hash'],
				'name'        => $args['name'],
				'platform'    => $args['platform'],
				'user_id'     => $args['user_id'],
				'scope'       => $args['scope'],
				'created_at'  => current_time( 'mysql', true ),
				'last_seen_at' => current_time( 'mysql', true ),
				'last_ip'     => self::client_ip(),
				'revoked'     => 0,
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d' )
		);

		if ( ! $ok ) {
			return new WP_Error( 'sb_db_error', 'ثبت دستگاه ممکن نشد.', array( 'status' => 500 ) );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * یافتن دستگاه با شناسه.
	 *
	 * @param string $device_id شناسه.
	 * @return array|null
	 */
	public static function get_device( $device_id ) {
		global $wpdb;
		$table = SB_Install::table( 'devices' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE device_id = %s LIMIT 1", $device_id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * لیست دستگاه‌ها.
	 *
	 * @return array
	 */
	public static function list_devices() {
		global $wpdb;
		$table = SB_Install::table( 'devices' );
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 100", ARRAY_A );
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$user   = get_user_by( 'id', (int) $row['user_id'] );
			$out[]  = array(
				'id'        => (int) $row['id'],
				'name'      => $row['name'],
				'platform'  => $row['platform'],
				'scope'     => $row['scope'],
				'user'      => $user ? $user->display_name : '—',
				'user_id'   => (int) $row['user_id'],
				'ip'        => $row['last_ip'],
				'created'   => $row['created_at'],
				'last_seen' => $row['last_seen_at'],
				'revoked'   => (int) $row['revoked'],
			);
		}
		return $out;
	}

	/**
	 * ابطال دستگاه.
	 *
	 * @param int $id شناسه ردیف.
	 * @return bool
	 */
	public static function revoke_device( $id ) {
		global $wpdb;
		$table = SB_Install::table( 'devices' );
		$done  = $wpdb->update( $table, array( 'revoked' => 1 ), array( 'id' => (int) $id ), array( '%d' ), array( '%d' ) );
		if ( $done ) {
			SB_Activity::log( 'device_revoked', 'device', (int) $id, 'دستگاه از اپ خارج شد' );
		}
		return (bool) $done;
	}

	/**
	 * ابطال همه دستگاه‌های فعال (اختیاری به‌جز دستگاه فعلی).
	 *
	 * @param int $except_id شناسه دستگاهی که باید بماند.
	 * @return int تعداد دستگاه‌های خارج‌شده.
	 */
	public static function revoke_all_devices( $except_id = 0 ) {
		global $wpdb;
		$table = SB_Install::table( 'devices' );
		$except_id = (int) $except_id;
		$where = 'revoked = 0' . ( $except_id > 0 ? $wpdb->prepare( ' AND id <> %d', $except_id ) : '' );
		$ids   = $wpdb->get_col( "SELECT id FROM {$table} WHERE {$where}" );
		if ( $ids ) {
			$wpdb->query( "UPDATE {$table} SET revoked = 1 WHERE {$where}" );
			SB_Activity::log( 'devices_revoked', 'device', 0, 'خروج از همه دستگاه‌ها: ' . count( $ids ) . ' مورد' );
		}
		return $ids ? count( $ids ) : 0;
	}

	/**
	 * حذف دستگاه (استفاده در پاک‌سازی).
	 *
	 * @param int $id شناسه.
	 * @return bool
	 */
	public static function delete_device( $id ) {
		global $wpdb;
		$table = SB_Install::table( 'devices' );
		return (bool) $wpdb->delete( $table, array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * احراز هویت درخواست REST.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return array|WP_Error
	 */
	public static function authenticate( $request ) {
		$header = (string) $request->get_header( 'authorization' );

		// برخی هاست‌های اشتراکی هدر Authorization را حذف می‌کنند؛ مسیر جایگزین.
		if ( '' === trim( $header ) ) {
			$header = (string) $request->get_header( 'x_sb_authorization' );
		}

		$device_id = '';
		$secret    = '';

		if ( preg_match( '/^Bearer\s+([A-Za-z0-9.]+)$/', trim( $header ), $matches ) ) {
			$parts = explode( '.', $matches[1] );

			if ( 2 === count( $parts ) ) {
				list( $device_id, $secret ) = $parts;
			}
		}

		// حالت «پارامتر»: بعضی سایت‌ها هر درخواستی با هدر Authorization را رد می‌کنند
		// (افزونه امنیتی یا WAF). اپ در این حالت کلید را در پارامتر می‌فرستد.
		if ( '' === $device_id ) {
			$device_id = (string) ( $request->get_param( 'sb_d' ) ? $request->get_param( 'sb_d' ) : $request->get_header( 'x_sb_device' ) );
			$secret    = (string) ( $request->get_param( 'sb_s' ) ? $request->get_param( 'sb_s' ) : $request->get_header( 'x_sb_secret' ) );
		}

		$device_id = preg_replace( '/[^A-Za-z0-9]/', '', $device_id );
		$secret    = preg_replace( '/[^A-Za-z0-9]/', '', $secret );

		if ( '' === $device_id || '' === $secret ) {
			return self::error( 'sb_missing_token', 'برای دسترسی به این بخش، اپ باید به سایت متصل شود.', 401 );
		}

		$device = self::get_device( $device_id );
		if ( ! $device ) {
			return self::error( 'sb_unknown_device', 'این دستگاه در سایت ثبت نشده است.', 401 );
		}

		if ( (int) $device['revoked'] === 1 ) {
			return self::error( 'sb_device_revoked', 'دسترسی این دستگاه لغو شده است. دوباره به اپ متصل شوید.', 401 );
		}

		if ( ! SB_Crypto::equals( $device['secret_hash'], SB_Crypto::hash( $secret ) ) ) {
			return self::error( 'sb_bad_secret', 'کلید دستگاه معتبر نیست.', 401 );
		}

		$signed = self::verify_signature( $request, $secret );
		if ( is_wp_error( $signed ) ) {
			return $signed;
		}

		if ( ! self::check_rate_limit( $device_id ) ) {
			return self::error( 'sb_rate_limited', 'تعداد درخواست‌ها زیاد است؛ کمی صبر کنید.', 429 );
		}

		$user = get_user_by( 'id', (int) $device['user_id'] );
		if ( ! $user ) {
			return self::error( 'sb_user_missing', 'کاربر این دستگاه یافت نشد.', 401 );
		}

		wp_set_current_user( (int) $user->ID );

		self::touch_device( $device );

		return $device;
	}

	/**
	 * بررسی امضای درخواست.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @param string          $secret  کلید.
	 * @return true|WP_Error
	 */
	private static function verify_signature( $request, $secret ) {
		$ts    = (string) $request->get_header( 'x_sb_timestamp' );
		$nonce = (string) $request->get_header( 'x_sb_nonce' );
		$sig   = (string) $request->get_header( 'x_sb_signature' );
		$route = (string) $request->get_header( 'x_sb_route' );

		if ( '' === $ts ) {
			$ts = (string) $request->get_param( 'sb_ts' );
		}

		if ( '' === $nonce ) {
			$nonce = (string) $request->get_param( 'sb_n' );
		}

		if ( '' === $sig ) {
			$sig = (string) $request->get_param( 'sb_sig' );
		}

		if ( '' === $route ) {
			$route = (string) $request->get_param( 'sb_route' );
		}

		if ( '' === $ts || '' === $nonce || '' === $sig || '' === $route ) {
			return self::error( 'sb_unsigned', 'درخواست امضا نشده است.', 401 );
		}

		if ( ! preg_match( '/^[0-9]{1,12}$/', $ts ) || abs( time() - (int) $ts ) > self::CLOCK_SKEW ) {
			return self::error( 'sb_clock', 'ساعت دستگاه با سایت هم‌خوان نیست.', 401 );
		}

		if ( ! preg_match( '/^[A-Za-z0-9]{8,64}$/', $nonce ) ) {
			return self::error( 'sb_bad_nonce', 'نانس نامعتبر است.', 401 );
		}

		if ( 0 !== strpos( $route, '/' . SAITEBAN_REST_NS . '/' ) ) {
			return self::error( 'sb_route_mismatch', 'مسیر امضاشده معتبر نیست.', 401 );
		}

		// مسیر امضاشده باید دقیقاً همان مسیری باشد که واقعاً اجرا می‌شود؛
		// وگرنه امضای یک درخواست روی مسیر دیگری پذیرفته می‌شد.
		$actual = (string) $request->get_route();

		if ( '' !== $actual && trailingslashit( $actual ) !== trailingslashit( $route ) ) {
			return self::error( 'sb_route_mismatch', 'مسیر امضاشده با درخواست هم‌خوان نیست.', 401 );
		}

		$nonce_key = 'sb_n_' . md5( $route . '|' . $nonce );
		if ( get_transient( $nonce_key ) ) {
			return self::error( 'sb_replay', 'این درخواست تکراری است.', 401 );
		}

		$content_type = $request->get_content_type();
		$content_type = is_array( $content_type ) && isset( $content_type['value'] ) ? (string) $content_type['value'] : '';
		$body_hash    = ( 0 === strpos( $content_type, 'multipart/' ) ) ? '-' : hash( 'sha256', (string) $request->get_body() );

		$payload  = SB_Crypto::signing_payload( $request->get_method(), $route, $ts, $nonce, $body_hash );
		$expected = SB_Crypto::hmac( $secret, $payload );

		if ( ! SB_Crypto::equals( $expected, strtolower( $sig ) ) ) {
			return self::error( 'sb_bad_signature', 'امضای درخواست معتبر نیست.', 401 );
		}

		set_transient( $nonce_key, 1, self::CLOCK_SKEW + 60 );

		return true;
	}

	/**
	 * محدودیت نرخ درخواست.
	 *
	 * @param string $device_id شناسه دستگاه.
	 * @return bool
	 */
	private static function check_rate_limit( $device_id ) {
		$key   = 'sb_rl_' . md5( $device_id . '|' . floor( time() / 60 ) );
		$count = (int) get_transient( $key );

		if ( $count >= self::RATE_LIMIT ) {
			return false;
		}

		set_transient( $key, $count + 1, 90 );
		return true;
	}

	/**
	 * ثبت آخرین فعالیت دستگاه (حداکثر هر دقیقه).
	 *
	 * @param array $device دستگاه.
	 */
	private static function touch_device( $device ) {
		global $wpdb;

		$last = $device['last_seen_at'] ? strtotime( $device['last_seen_at'] . ' UTC' ) : 0;
		if ( $last && ( time() - $last ) < 60 ) {
			return;
		}

		$wpdb->update(
			SB_Install::table( 'devices' ),
			array(
				'last_seen_at' => current_time( 'mysql', true ),
				'last_ip'      => self::client_ip(),
			),
			array( 'id' => (int) $device['id'] ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * سطح عددی یک scope.
	 *
	 * @param string $scope نام.
	 * @return int
	 */
	public static function scope_level( $scope ) {
		return isset( self::SCOPES[ $scope ] ) ? self::SCOPES[ $scope ] : 0;
	}

	/**
	 * بررسی سطح دسترسی دستگاه و کاربر.
	 *
	 * @param array  $device   دستگاه.
	 * @param string $required نیاز.
	 * @return true|WP_Error
	 */
	public static function require_scope( $device, $required ) {
		if ( self::scope_level( $device['scope'] ) < self::scope_level( $required ) ) {
			return self::error( 'sb_scope_denied', 'این دستگاه اجازه این کار را ندارد.', 403 );
		}

		switch ( $required ) {
			case 'admin':
				$allowed = current_user_can( 'manage_options' );
				break;
			case 'write':
				$allowed = current_user_can( 'edit_posts' ) || current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
				break;
			default:
				$allowed = current_user_can( 'read' );
				break;
		}

		if ( ! $allowed ) {
			return self::error( 'sb_capability_denied', 'حساب شما مجوز لازم برای این عملیات را ندارد.', 403 );
		}

		return true;
	}

	/**
	 * ساخت خطای استاندارد.
	 *
	 * @param string $code    کد.
	 * @param string $message پیام.
	 * @param int    $status  وضعیت HTTP.
	 * @return WP_Error
	 */
	public static function error( $code, $message, $status = 400 ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
