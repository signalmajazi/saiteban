<?php
/**
 * خواندن آمار بازدید از افزونه‌های تحلیلی که روی سایت نصب‌اند.
 *
 * چرا؟
 * شمارنده داخلی سایت‌بان فقط وقتی کار می‌کند که PHP برای هر بازدید اجرا شود.
 * روی سایت‌هایی که افزونه کش دارند (WP Rocket، LiteSpeed، Cloudflare APO…)
 * صفحه از کش سرو می‌شود و شمارنده صفر می‌ماند.
 *
 * این کلاس فقط عدد واقعی می‌خواند: اگر افزونه آمار روی سایت باشد، مستقیم از
 * جدول‌های خودش خوانده می‌شود و اگر داده‌ای نبود، صفر گزارش می‌شود (نه عدد
 * ساختگی). تنها وقتی هیچ افزونه آماری نیست، شمارنده داخلی سایت‌بان استفاده
 * می‌شود و همین هم در خروجی اعلام می‌شود.
 *
 * منابع پشتیبانی‌شده:
 *   - WP Statistics (نسخه ۱۳ و ۱۴ به بعد، با تشخیص ساختار واقعی جدول‌ها)
 *   - Google Analytics 4 (Data API با حساب سرویس، اگر در تنظیمات وصل شده باشد)
 *   - Koko Analytics
 *   - Slimstat
 *   - Independent Analytics
 *   - Burst Statistics
 *   - Matomo for WordPress
 *   - Jetpack Stats (اگر تابع قدیمی‌اش موجود باشد)
 *
 * @package Siteban
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * منابع آمار بازدید.
 */
class SB_Analytics {

	const CACHE_KEY = 'sb_analytics_cache';
	const CACHE_TTL = 600;

	/**
	 * آیا جدولی با این نام وجود دارد.
	 *
	 * @param string $table نام کامل جدول.
	 * @return bool
	 */
	private static function has_table( $table ) {
		global $wpdb;

		static $cache = array();

		if ( '' === (string) $table ) {
			return false;
		}

		if ( isset( $cache[ $table ] ) ) {
			return $cache[ $table ];
		}

		$found = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$cache[ $table ] = is_array( $found ) && in_array( $table, $found, true );

		return $cache[ $table ];
	}

	/**
	 * ستون‌های یک جدول (نام جدول فقط از پیشوند و پسوندهای شناخته‌شده ساخته می‌شود).
	 *
	 * @param string $table نام کامل جدول.
	 * @return array
	 */
	private static function columns( $table ) {
		global $wpdb;

		static $cache = array();

		if ( isset( $cache[ $table ] ) ) {
			return $cache[ $table ];
		}

		$out  = array();
		$rows = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}`", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		foreach ( (array) $rows as $row ) {
			if ( ! empty( $row['Field'] ) ) {
				$out[] = (string) $row['Field'];
			}
		}

		$cache[ $table ] = $out;

		return $out;
	}

	/**
	 * افزونه WP Statistics روی سایت فعال است؟
	 *
	 * وجود جدول‌ها کافی نیست؛ اگر افزونه غیرفعال باشد داده‌ها دیگر به‌روز
	 * نمی‌شوند و نمایش آن‌ها به‌عنوان آمار زنده گمراه‌کننده است.
	 *
	 * @return bool
	 */
	private static function wp_statistics_active() {
		return defined( 'WP_STATISTICS_VERSION' ) || class_exists( 'WP_Statistics' ) || function_exists( 'wp_statistics_visit' );
	}

	/**
	 * فهرست منابع موجود روی سایت.
	 *
	 * @return array
	 */
	public static function sources() {
		global $wpdb;

		$out = array();

		$wps_visitor = $wpdb->prefix . 'statistics_visitor';
		$wps_visit   = $wpdb->prefix . 'statistics_visit';

		if ( self::wp_statistics_active() && ( self::has_table( $wps_visitor ) || self::has_table( $wps_visit ) ) ) {
			$out[] = array(
				'slug'  => 'wp-statistics',
				'label' => 'WP Statistics',
				'table' => self::has_table( $wps_visitor ) ? $wps_visitor : $wps_visit,
			);
		}

		if ( self::ga4_configured() ) {
			$out[] = array( 'slug' => 'ga4', 'label' => 'Google Analytics 4', 'table' => '' );
		}

		if ( self::has_table( $wpdb->prefix . 'koko_analytics_dates' ) && self::has_table( $wpdb->prefix . 'koko_analytics_statistics' ) ) {
			$out[] = array( 'slug' => 'koko', 'label' => 'Koko Analytics', 'table' => $wpdb->prefix . 'koko_analytics_dates' );
		}

		if ( self::has_table( $wpdb->prefix . 'slim_stats' ) ) {
			$out[] = array( 'slug' => 'slimstat', 'label' => 'Slimstat', 'table' => $wpdb->prefix . 'slim_stats' );
		}

		if ( self::has_table( $wpdb->prefix . 'independent_analytics_views' ) ) {
			$out[] = array( 'slug' => 'independent', 'label' => 'Independent Analytics', 'table' => $wpdb->prefix . 'independent_analytics_views' );
		}

		if ( self::has_table( $wpdb->prefix . 'burst_statistics' ) ) {
			$out[] = array( 'slug' => 'burst', 'label' => 'Burst Statistics', 'table' => $wpdb->prefix . 'burst_statistics' );
		}

		if ( self::has_table( $wpdb->prefix . 'matomo_log_visit' ) ) {
			$out[] = array( 'slug' => 'matomo', 'label' => 'Matomo', 'table' => $wpdb->prefix . 'matomo_log_visit' );
		}

		if ( class_exists( 'Jetpack' ) && function_exists( 'stats_get_csv' ) ) {
			$out[] = array( 'slug' => 'jetpack', 'label' => 'Jetpack Stats', 'table' => '' );
		}

		return $out;
	}

	/**
	 * آمار بازدید از منبع بیرونی.
	 *
	 * @param bool $fresh نادیده گرفتن کش.
	 * @return array|null null یعنی منبعی نیست.
	 */
	public static function external( $fresh = false ) {
		if ( ! $fresh ) {
			$cached = get_transient( self::CACHE_KEY );

			if ( is_array( $cached ) && isset( $cached['available'] ) ) {
				return $cached['available'] ? $cached : null;
			}
		}

		$list = self::sources();

		foreach ( $list as $source ) {
			$data = self::read( $source );

			if ( is_array( $data ) && ! empty( $data['available'] ) ) {
				set_transient( self::CACHE_KEY, $data, self::CACHE_TTL );

				return $data;
			}
		}

		// منبع هست ولی هنوز داده‌ای ثبت نکرده: صفر را با نام همان منبع
		// برمی‌گردانیم تا کاربر بداند چرا عدد صفر است.
		if ( $list ) {
			$first = $list[0];

			$empty = self::shape( $first['slug'], $first['label'], array( 0, 0, 0, 0, 0, 0, 0 ), 0, 0, 0, 0, 0, 0, 0 );
			$empty['empty'] = true;

			set_transient( self::CACHE_KEY, $empty, self::CACHE_TTL );

			return $empty;
		}

		set_transient( self::CACHE_KEY, array( 'available' => false ), self::CACHE_TTL );

		return null;
	}

	/**
	 * خواندن از یک منبع.
	 *
	 * @param array $source منبع.
	 * @return array|null
	 */
	private static function read( $source ) {
		switch ( $source['slug'] ) {
			case 'wp-statistics':
				return self::read_wp_statistics( $source );

			case 'ga4':
				return self::read_ga4( $source );

			case 'koko':
				return self::read_koko( $source );

			case 'slimstat':
				return self::read_slimstat( $source );

			case 'independent':
				return self::read_independent( $source );

			case 'burst':
				return self::read_burst( $source );

			case 'matomo':
				return self::read_matomo( $source );

			case 'jetpack':
				return self::read_jetpack( $source );
		}

		return null;
	}

	/**
	 * هفت روز اخیر به وقت محلی سایت.
	 *
	 * @return array
	 */
	private static function days() {
		$out = array();

		for ( $i = 6; $i >= 0; $i-- ) {
			$out[] = wp_date( 'Y-m-d', strtotime( '-' . $i . ' days' ) );
		}

		return $out;
	}

	/**
	 * نیمه‌شب محلی یک روز، به وقت UTC (برای ستون‌های timestamp).
	 *
	 * @param string $day تاریخ Y-m-d.
	 * @return int
	 */
	private static function local_midnight( $day ) {
		try {
			$zone = wp_timezone();
			$date = new DateTimeImmutable( $day . ' 00:00:00', $zone );

			return $date->getTimestamp();
		} catch ( Exception $error ) {
			return (int) strtotime( $day . ' 00:00:00' );
		}
	}

	/**
	 * خروجی یکدست.
	 *
	 * @param string $slug      نام فنی منبع.
	 * @param string $label     نام نمایشی.
	 * @param array  $series    هفت عدد روزانه (قدیم به جدید).
	 * @param int    $today     امروز.
	 * @param int    $todayUniq امروز یکتا.
	 * @param int    $yesterday دیروز.
	 * @param int    $week      هفت روز.
	 * @param int    $weekUniq  هفت روز یکتا.
	 * @param int    $total     کل.
	 * @param int    $totalUniq کل یکتا.
	 * @return array
	 */
	private static function shape( $slug, $label, $series, $today, $todayUniq, $yesterday, $week, $weekUniq, $total, $totalUniq ) {
		$labels = array();

		foreach ( self::days() as $day ) {
			$labels[] = wp_date( 'j M', strtotime( $day ) );
		}

		return array(
			'available'    => true,
			'source'       => $slug,
			'source_label' => $label,
			'today'        => (int) $today,
			'today_uniq'   => (int) $todayUniq,
			'yesterday'    => (int) $yesterday,
			'week'         => (int) $week,
			'week_uniq'    => (int) $weekUniq,
			'total'        => (int) $total,
			'total_uniq'   => (int) $totalUniq,
			'series'       => array_map( 'intval', array_values( $series ) ),
			'labels'       => $labels,
		);
	}

	/**
	 * WP Statistics.
	 *
	 * نسخه ۱۴ به بعد جدول statistics_visit را کنار گذاشته و بازدیدها را در
	 * statistics_visitor نگه می‌دارد: هر ردیف یک بازدیدکننده در یک روز با
	 * ستون hits (تعداد بازدید همان نفر) و last_counter (تاریخ). پس:
	 *   بازدید = SUM(hits) و بازدیدکننده یکتا = COUNT(*)
	 * نسخه‌های قدیم‌تر (۱۳ و قبل) جدول statistics_visit با ستون‌های visit و
	 * (در برخی نسخه‌ها) visitor دارند. ساختار واقعی ستون‌ها بررسی می‌شود تا
	 * هیچ‌وقت ستون ناموجود خوانده نشود.
	 *
	 * @param array $source منبع.
	 * @return array|null
	 */
	private static function read_wp_statistics( $source ) {
		global $wpdb;

		$prefix     = $wpdb->prefix;
		$visitor    = $prefix . 'statistics_visitor';
		$visit      = $prefix . 'statistics_visit';
		$historical = $prefix . 'statistics_historical';
		$days       = self::days();

		// نسخه ۱۴+: جدول بازدیدکننده‌ها.
		if ( self::has_table( $visitor ) ) {
			$cols = self::columns( $visitor );

			if ( in_array( 'last_counter', $cols, true ) && in_array( 'hits', $cols, true ) ) {
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT last_counter AS day, COALESCE(SUM(hits),0) AS views, COUNT(*) AS uniq
						FROM `{$visitor}`
						WHERE last_counter >= %s AND last_counter <= %s
						GROUP BY last_counter ORDER BY last_counter ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$days[0],
						$days[6]
					),
					ARRAY_A
				);

				if ( is_array( $rows ) ) {
					$map = array();

					foreach ( $rows as $row ) {
						$map[ (string) $row['day'] ] = array(
							'views' => (int) $row['views'],
							'uniq'  => (int) $row['uniq'],
						);
					}

					$total_views = (int) $wpdb->get_var( "SELECT COALESCE(SUM(hits),0) FROM `{$visitor}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
					$total_uniq  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$visitor}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

					// آمار پیش از مهاجرت به نسخه ۱۴ در جدول historical ذخیره شده است.
					if ( self::has_table( $historical ) ) {
						$total_views += (int) $wpdb->get_var( "SELECT COALESCE(SUM(value),0) FROM `{$historical}` WHERE category = 'visits' AND page_id = 0 AND uri = ''" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
						$total_uniq  += (int) $wpdb->get_var( "SELECT COALESCE(SUM(value),0) FROM `{$historical}` WHERE category = 'visitors'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
					}

					return self::series_from_map( $map, 'wp-statistics', $source['label'], $total_views, $total_uniq );
				}
			}
		}

		// نسخه‌های قدیمی: جدول statistics_visit.
		if ( self::has_table( $visit ) ) {
			$cols     = self::columns( $visit );
			$has_uniq = in_array( 'visitor', $cols, true );

			if ( ! in_array( 'last_counter', $cols, true ) || ! in_array( 'visit', $cols, true ) ) {
				return null;
			}

			$select = $has_uniq
				? 'last_counter AS day, COALESCE(SUM(visit),0) AS views, COALESCE(SUM(visitor),0) AS uniq'
				: 'last_counter AS day, COALESCE(SUM(visit),0) AS views';

			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT {$select} FROM `{$visit}` WHERE last_counter >= %s AND last_counter <= %s GROUP BY last_counter ORDER BY last_counter ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$days[0],
					$days[6]
				),
				ARRAY_A
			);

			if ( ! is_array( $rows ) ) {
				return null;
			}

			$map = array();

			foreach ( $rows as $row ) {
				$map[ (string) $row['day'] ] = array(
					'views' => (int) $row['views'],
					'uniq'  => $has_uniq ? (int) $row['uniq'] : 0,
				);
			}

			$total      = (int) $wpdb->get_var( "SELECT COALESCE(SUM(visit),0) FROM `{$visit}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$total_uniq = $has_uniq ? (int) $wpdb->get_var( "SELECT COALESCE(SUM(visitor),0) FROM `{$visit}`" ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

			// ستون visitor در نسخه ۱۳ نبود؛ یکتا را از جدول بازدیدکننده‌ها می‌شماریم.
			if ( ! $has_uniq && self::has_table( $visitor ) ) {
				$vrows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT last_counter AS day, COUNT(*) AS uniq FROM `{$visitor}` WHERE last_counter >= %s AND last_counter <= %s GROUP BY last_counter", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$days[0],
						$days[6]
					),
					ARRAY_A
				);

				foreach ( (array) $vrows as $row ) {
					if ( isset( $map[ (string) $row['day'] ] ) ) {
						$map[ (string) $row['day'] ]['uniq'] = (int) $row['uniq'];
					}
				}

				$total_uniq = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$visitor}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			}

			return self::series_from_map( $map, 'wp-statistics', $source['label'], $total, $total_uniq );
		}

		return null;
	}

	/**
	 * تنظیمات Google Analytics 4 ذخیره شده است؟
	 *
	 * @return bool
	 */
	private static function ga4_configured() {
		$conf = self::ga4_config();

		return '' !== $conf['property'] && '' !== $conf['email'] && '' !== $conf['key'];
	}

	/**
	 * خواندن تنظیمات GA4 از تنظیمات افزونه.
	 *
	 * @return array{property:string,email:string,key:string}
	 */
	private static function ga4_config() {
		$out = array(
			'property' => '',
			'email'    => '',
			'key'      => '',
		);

		if ( ! class_exists( 'SB_Settings' ) ) {
			return $out;
		}

		$raw = SB_Settings::get( 'analytics_ga4', array() );

		if ( ! is_array( $raw ) ) {
			return $out;
		}

		$property = preg_replace( '/[^0-9]/', '', (string) ( $raw['property'] ?? '' ) );
		$json     = json_decode( (string) ( $raw['key'] ?? '' ), true );

		if ( ! is_array( $json ) || empty( $json['client_email'] ) || empty( $json['private_key'] ) ) {
			return $out;
		}

		$out['property'] = (string) $property;
		$out['email']    = sanitize_email( (string) $json['client_email'] );
		$out['key']      = (string) $json['private_key'];

		return $out;
	}

	/**
	 * توکن دسترسی Google از حساب سرویس (RS256 JWT).
	 *
	 * @param string $email ایمیل حساب سرویس.
	 * @param string $key   کلید خصوصی.
	 * @return string خالی یعنی خطا.
	 */
	private static function ga4_token( $email, $key ) {
		$cached = get_transient( 'sb_ga4_token' );

		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		if ( ! function_exists( 'openssl_sign' ) ) {
			return '';
		}

		$now   = time();
		$claim = array(
			'iss'   => $email,
			'scope' => 'https://www.googleapis.com/auth/analytics.readonly',
			'aud'   => 'https://oauth2.googleapis.com/token',
			'iat'   => $now,
			'exp'   => $now + 3500,
		);

		$b64 = static function ( $data ) {
			return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		};

		$header    = $b64( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) );
		$payload   = $b64( wp_json_encode( $claim ) );
		$unsigned  = $header . '.' . $payload;
		$signature = '';

		if ( ! openssl_sign( $unsigned, $signature, $key, OPENSSL_ALGO_SHA256 ) ) {
			return '';
		}

		$response = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			array(
				'timeout' => 8,
				'body'    => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $unsigned . '.' . $b64( $signature ),
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return '';
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) || empty( $body['access_token'] ) ) {
			return '';
		}

		$token = (string) $body['access_token'];
		$ttl   = isset( $body['expires_in'] ) ? max( 60, (int) $body['expires_in'] - 120 ) : 3000;

		set_transient( 'sb_ga4_token', $token, $ttl );

		return $token;
	}

	/**
	 * یک درخواست runReport به GA4 Data API.
	 *
	 * @param string $token    توکن دسترسی.
	 * @param string $property شناسه ملک.
	 * @param array  $payload  بدنه.
	 * @return array|null
	 */
	private static function ga4_report( $token, $property, $payload ) {
		$response = wp_remote_post(
			'https://analyticsdata.googleapis.com/v1beta/properties/' . $property . ':runReport',
			array(
				'timeout' => 10,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		return is_array( $body ) ? $body : null;
	}

	/**
	 * Google Analytics 4 (Data API با حساب سرویس).
	 *
	 * @param array $source منبع.
	 * @return array|null
	 */
	private static function read_ga4( $source ) {
		$conf = self::ga4_config();

		if ( '' === $conf['property'] || '' === $conf['email'] || '' === $conf['key'] ) {
			return null;
		}

		$token = self::ga4_token( $conf['email'], $conf['key'] );

		if ( '' === $token ) {
			return null;
		}

		$days = self::days();

		// سری هفت‌روزه.
		$report = self::ga4_report(
			$token,
			$conf['property'],
			array(
				'dateRanges' => array(
					array(
						'startDate' => $days[0],
						'endDate'   => $days[6],
					),
				),
				'dimensions' => array( array( 'name' => 'date' ) ),
				'metrics'    => array(
					array( 'name' => 'screenPageViews' ),
					array( 'name' => 'totalUsers' ),
				),
				'orderBys'   => array(
					array( 'dimension' => array( 'dimensionName' => 'date' ) ),
				),
				'limit'      => '10',
			)
		);

		if ( null === $report ) {
			return null;
		}

		$map = array();

		foreach ( (array) ( $report['rows'] ?? array() ) as $row ) {
			$raw = (string) ( $row['dimensionValues'][0]['value'] ?? '' );

			if ( 8 !== strlen( $raw ) ) {
				continue;
			}

			$day = substr( $raw, 0, 4 ) . '-' . substr( $raw, 4, 2 ) . '-' . substr( $raw, 6, 2 );

			$map[ $day ] = array(
				'views' => (int) ( $row['metricValues'][0]['value'] ?? 0 ),
				'uniq'  => (int) ( $row['metricValues'][1]['value'] ?? 0 ),
			);
		}

		// کل بازدیدها از ابتدا.
		$total_views = 0;
		$total_uniq  = 0;
		$all         = self::ga4_report(
			$token,
			$conf['property'],
			array(
				'dateRanges' => array(
					array(
						'startDate' => '2015-01-01',
						'endDate'   => 'today',
					),
				),
				'metrics'    => array(
					array( 'name' => 'screenPageViews' ),
					array( 'name' => 'totalUsers' ),
				),
				'limit'      => '1',
			)
		);

		if ( is_array( $all ) && ! empty( $all['rows'][0]['metricValues'] ) ) {
			$total_views = (int) ( $all['rows'][0]['metricValues'][0]['value'] ?? 0 );
			$total_uniq  = (int) ( $all['rows'][0]['metricValues'][1]['value'] ?? 0 );
		}

		return self::series_from_map( $map, 'ga4', $source['label'], $total_views, $total_uniq );
	}

	/**
	 * Koko Analytics.
	 *
	 * @param array $source منبع.
	 * @return array|null
	 */
	private static function read_koko( $source ) {
		global $wpdb;

		$dates = $source['table'];
		$stats = $wpdb->prefix . 'koko_analytics_statistics';
		$days  = self::days();

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT d.date AS day, COALESCE(SUM(s.pageviews),0) AS views, COALESCE(SUM(s.visitors),0) AS uniq
				FROM {$dates} d
				LEFT JOIN {$stats} s ON s.date_id = d.id
				WHERE d.date >= %s
				GROUP BY d.date ORDER BY d.date ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$days[0]
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return null;
		}

		$map = array();

		foreach ( $rows as $row ) {
			$map[ (string) $row['day'] ] = array(
				'views' => (int) $row['views'],
				'uniq'  => (int) $row['uniq'],
			);
		}

		$total = (int) $wpdb->get_var( "SELECT COALESCE(SUM(pageviews),0) FROM {$stats}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return self::series_from_map( $map, 'koko', $source['label'], $total );
	}

	/**
	 * Slimstat.
	 *
	 * @param array $source منبع.
	 * @return array|null
	 */
	private static function read_slimstat( $source ) {
		global $wpdb;

		$table = $source['table'];
		$days  = self::days();

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(FROM_UNIXTIME(dt)) AS day, COUNT(*) AS views, COUNT(DISTINCT ip) AS uniq
				FROM {$table} WHERE dt >= %d
				GROUP BY day ORDER BY day ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::local_midnight( $days[0] )
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return null;
		}

		$map = array();

		foreach ( $rows as $row ) {
			$map[ (string) $row['day'] ] = array(
				'views' => (int) $row['views'],
				'uniq'  => (int) $row['uniq'],
			);
		}

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return self::series_from_map( $map, 'slimstat', $source['label'], $total );
	}

	/**
	 * Independent Analytics.
	 *
	 * @param array $source منبع.
	 * @return array|null
	 */
	private static function read_independent( $source ) {
		global $wpdb;

		$table = $source['table'];
		$days  = self::days();

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(created_at) AS day, COUNT(*) AS views, COUNT(DISTINCT visitor_id) AS uniq
				FROM {$table} WHERE created_at >= %s
				GROUP BY day ORDER BY day ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$days[0] . ' 00:00:00'
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return null;
		}

		$map = array();

		foreach ( $rows as $row ) {
			$map[ (string) $row['day'] ] = array(
				'views' => (int) $row['views'],
				'uniq'  => (int) $row['uniq'],
			);
		}

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return self::series_from_map( $map, 'independent', $source['label'], $total );
	}

	/**
	 * Burst Statistics.
	 *
	 * @param array $source منبع.
	 * @return array|null
	 */
	private static function read_burst( $source ) {
		global $wpdb;

		$table = $source['table'];
		$days  = self::days();

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(FROM_UNIXTIME(time)) AS day, COUNT(*) AS views, COUNT(DISTINCT uid) AS uniq
				FROM {$table} WHERE time >= %d
				GROUP BY day ORDER BY day ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::local_midnight( $days[0] )
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return null;
		}

		$map = array();

		foreach ( $rows as $row ) {
			$map[ (string) $row['day'] ] = array(
				'views' => (int) $row['views'],
				'uniq'  => (int) $row['uniq'],
			);
		}

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return self::series_from_map( $map, 'burst', $source['label'], $total );
	}

	/**
	 * Matomo for WordPress.
	 *
	 * @param array $source منبع.
	 * @return array|null
	 */
	private static function read_matomo( $source ) {
		global $wpdb;

		$table = $source['table'];
		$days  = self::days();

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(visit_first_action_time) AS day, COUNT(*) AS views, COUNT(DISTINCT idvisitor) AS uniq
				FROM {$table} WHERE visit_first_action_time >= %s
				GROUP BY day ORDER BY day ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$days[0] . ' 00:00:00'
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return null;
		}

		$map = array();

		foreach ( $rows as $row ) {
			$map[ (string) $row['day'] ] = array(
				'views' => (int) $row['views'],
				'uniq'  => (int) $row['uniq'],
			);
		}

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return self::series_from_map( $map, 'matomo', $source['label'], $total );
	}

	/**
	 * Jetpack Stats (فقط اگر تابع قدیمی در دسترس باشد).
	 *
	 * @param array $source منبع.
	 * @return array|null
	 */
	private static function read_jetpack( $source ) {
		if ( ! function_exists( 'stats_get_csv' ) ) {
			return null;
		}

		try {
			$rows = stats_get_csv( 'postviews', array( 'days' => 7 ) );
		} catch ( Throwable $error ) {
			return null;
		}

		if ( ! is_array( $rows ) || empty( $rows ) ) {
			return null;
		}

		// Jetpack ردیف‌ها را از جدید به قدیم می‌دهد.
		$map = array();

		foreach ( $rows as $row ) {
			$date = isset( $row['date'] ) ? substr( (string) $row['date'], 0, 10 ) : '';

			if ( '' === $date ) {
				continue;
			}

			$map[ $date ] = array(
				'views' => isset( $row['views'] ) ? (int) $row['views'] : 0,
				'uniq'  => 0,
			);
		}

		return self::series_from_map( $map, 'jetpack', $source['label'], 0 );
	}

	/**
	 * ساخت خروجی یکدست از نقشه روزها.
	 *
	 * @param array  $map        نقشه روز => views/uniq.
	 * @param string $slug       نام فنی.
	 * @param string $label      نام نمایشی.
	 * @param int    $total      کل بازدید از ابتدا.
	 * @param int    $total_uniq کل بازدیدکننده یکتا از ابتدا.
	 * @return array|null
	 */
	private static function series_from_map( $map, $slug, $label, $total = 0, $total_uniq = 0 ) {
		$days      = self::days();
		$series    = array();
		$week      = 0;
		$week_uniq = 0;

		foreach ( $days as $day ) {
			$views = isset( $map[ $day ] ) ? (int) $map[ $day ]['views'] : 0;

			$series[]   = $views;
			$week      += $views;
			$week_uniq += isset( $map[ $day ] ) ? (int) $map[ $day ]['uniq'] : 0;
		}

		$today     = $days[6];
		$yesterday = $days[5];

		$out = self::shape(
			$slug,
			$label,
			$series,
			isset( $map[ $today ] ) ? $map[ $today ]['views'] : 0,
			isset( $map[ $today ] ) ? $map[ $today ]['uniq'] : 0,
			isset( $map[ $yesterday ] ) ? $map[ $yesterday ]['views'] : 0,
			$week,
			$week_uniq,
			$total,
			$total_uniq
		);

		// منبع فعال است ولی هنوز هیچ داده‌ای ثبت نکرده.
		$out['empty'] = ( 0 === $week && 0 === (int) $total );

		return $out;
	}
}
