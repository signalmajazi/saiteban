<?php
/**
 * تبدیل سایت وردپرس به اپلیکیشن نصب‌شدنی روی گوشی (PWA).
 *
 * سایت با manifest و سرویس‌ورکر خودش روی گوشی نصب می‌شود و مثل یک اپ
 * تمام‌صفحه باز می‌شود.
 *
 * @package Siteban
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * مدیریت «سایت به اپ».
 */
class SB_Site_App {

	const QUERY_MANIFEST = 'saiteban_manifest';
	const QUERY_SW       = 'saiteban_sw';

	/**
	 * هوک‌ها.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite_rules' ), 5 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'serve' ), 0 );
		add_action( 'wp_head', array( __CLASS__, 'head_links' ), 2 );
	}

	/**
	 * قواعد بازنویسی.
	 */
	public static function add_rewrite_rules() {
		if ( ! isset( $GLOBALS['wp_rewrite'] ) || ! is_object( $GLOBALS['wp_rewrite'] ) ) {
			return;
		}

		add_rewrite_rule( '^saiteban-manifest\.webmanifest$', 'index.php?' . self::QUERY_MANIFEST . '=1', 'top' );
		add_rewrite_rule( '^saiteban-app-sw\.js$', 'index.php?' . self::QUERY_SW . '=1', 'top' );
	}

	/**
	 * متغیرهای کوئری.
	 *
	 * @param array $vars متغیرها.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = self::QUERY_MANIFEST;
		$vars[] = self::QUERY_SW;
		return $vars;
	}

	/**
	 * تنظیمات با مقدارهای پیش‌فرض.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = (array) SB_Settings::get( 'site_app', array() );

		$name = isset( $saved['name'] ) ? trim( (string) $saved['name'] ) : '';
		if ( '' === $name ) {
			$name = wp_strip_all_tags( get_bloginfo( 'name' ) );
		}

		$short = isset( $saved['short_name'] ) ? trim( (string) $saved['short_name'] ) : '';
		if ( '' === $short ) {
			$short = $name;
		}

		$icon = isset( $saved['icon'] ) ? trim( (string) $saved['icon'] ) : '';
		if ( '' === $icon ) {
			$icon = (string) get_site_icon_url( 512 );
		}

		$display = isset( $saved['display'] ) ? (string) $saved['display'] : 'standalone';
		if ( ! in_array( $display, array( 'standalone', 'minimal-ui', 'fullscreen', 'browser' ), true ) ) {
			$display = 'standalone';
		}

		$theme = self::color( isset( $saved['theme_color'] ) ? $saved['theme_color'] : '', '#0f172a' );
		$bg    = self::color( isset( $saved['background_color'] ) ? $saved['background_color'] : '', '#ffffff' );

		return array(
			'enabled'          => ! empty( $saved['enabled'] ),
			'name'             => $name,
			'short_name'       => $short,
			'icon'             => $icon,
			'theme_color'      => $theme,
			'background_color' => $bg,
			'display'          => $display,
			'start_url'        => isset( $saved['start_url'] ) ? trim( (string) $saved['start_url'] ) : '',
		);
	}

	/**
	 * رنگ معتبر یا رنگ پیش‌فرض.
	 *
	 * @param string $value مقدار.
	 * @param string $fallback پیش‌فرض.
	 * @return string
	 */
	private static function color( $value, $fallback ) {
		$value = trim( (string) $value );
		return preg_match( '/^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/', $value ) ? $value : $fallback;
	}

	/**
	 * آیا قابلیت فعال است.
	 *
	 * @return bool
	 */
	public static function enabled() {
		$settings = self::settings();
		return ! empty( $settings['enabled'] );
	}

	/**
	 * آدرس manifest.
	 *
	 * @return string
	 */
	public static function manifest_url() {
		if ( SB_App::pretty_permalinks() ) {
			return home_url( '/saiteban-manifest.webmanifest' );
		}
		return add_query_arg( self::QUERY_MANIFEST, '1', home_url( '/' ) );
	}

	/**
	 * آدرس سرویس‌ورکر.
	 *
	 * @return string
	 */
	public static function sw_url() {
		if ( SB_App::pretty_permalinks() ) {
			return home_url( '/saiteban-app-sw.js' );
		}
		return add_query_arg( self::QUERY_SW, '1', home_url( '/' ) );
	}

	/**
	 * آیکون‌های manifest.
	 *
	 * @param array $settings تنظیمات.
	 * @return array
	 */
	private static function icons( $settings ) {
		$icons = array();
		$icon  = (string) $settings['icon'];

		if ( '' !== $icon ) {
			$icons[] = array(
				'src'     => $icon,
				'sizes'   => '192x192',
				'type'    => 'image/png',
				'purpose' => 'any',
			);
			$icons[] = array(
				'src'     => $icon,
				'sizes'   => '512x512',
				'type'    => 'image/png',
				'purpose' => 'any maskable',
			);
			return $icons;
		}

		$base = plugins_url( 'app/icons/', SAITEBAN_FILE );

		$icons[] = array(
			'src'     => $base . 'icon-192.png',
			'sizes'   => '192x192',
			'type'    => 'image/png',
			'purpose' => 'any',
		);
		$icons[] = array(
			'src'     => $base . 'icon-512.png',
			'sizes'   => '512x512',
			'type'    => 'image/png',
			'purpose' => 'any',
		);

		return $icons;
	}

	/**
	 * داده manifest.
	 *
	 * @return array
	 */
	public static function manifest() {
		$settings = self::settings();
		$start    = '' !== $settings['start_url'] ? $settings['start_url'] : home_url( '/' );

		return array(
			'name'             => $settings['name'],
			'short_name'       => $settings['short_name'],
			'description'      => wp_strip_all_tags( get_bloginfo( 'description' ) ),
			'lang'             => str_replace( '_', '-', get_locale() ),
			'dir'              => is_rtl() ? 'rtl' : 'ltr',
			'start_url'        => $start,
			'scope'            => home_url( '/' ),
			'display'          => $settings['display'],
			'orientation'      => 'any',
			'background_color' => $settings['background_color'],
			'theme_color'      => $settings['theme_color'],
			'icons'            => self::icons( $settings ),
			'id'               => home_url( '/' ),
		);
	}

	/**
	 * افزودن لینک manifest و متاها به سر صفحه سایت.
	 */
	public static function head_links() {
		if ( is_admin() || is_feed() || ! self::enabled() ) {
			return;
		}

		$settings = self::settings();
		$manifest = esc_url( self::manifest_url() );
		$icon     = esc_url( $settings['icon'] );
		$sw       = esc_url( self::sw_url() );
		$theme    = esc_attr( $settings['theme_color'] );

		echo "\n<!-- Siteban: site as app -->\n";
		echo '<link rel="manifest" href="' . $manifest . '" />' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<meta name="theme-color" content="' . $theme . '" />' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<meta name="mobile-web-app-capable" content="yes" />' . "\n";
		echo '<meta name="apple-mobile-web-app-capable" content="yes" />' . "\n";
		echo '<meta name="apple-mobile-web-app-title" content="' . esc_attr( $settings['short_name'] ) . '" />' . "\n";

		if ( '' !== $settings['icon'] ) {
			echo '<link rel="apple-touch-icon" href="' . $icon . '" />' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		$scope = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$scope = is_string( $scope ) && '' !== $scope ? $scope : '/';

		echo '<script>if("serviceWorker" in navigator){window.addEventListener("load",function(){navigator.serviceWorker.register(' . wp_json_encode( $sw ) . ',{scope:' . wp_json_encode( $scope ) . '}).catch(function(){});});}</script>' . "\n";
	}

	/**
	 * ارسال manifest یا سرویس‌ورکر.
	 */
	public static function serve() {
		$manifest = (bool) get_query_var( self::QUERY_MANIFEST );
		$sw       = (bool) get_query_var( self::QUERY_SW );

		if ( ! $manifest && ! $sw ) {
			return;
		}

		nocache_headers();
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );

		if ( ! self::enabled() ) {
			status_header( 404 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo 'Not found';
			exit;
		}

		if ( $manifest ) {
			status_header( 200 );
			header( 'Content-Type: application/manifest+json; charset=utf-8' );
			header( 'Cache-Control: no-cache, must-revalidate, max-age=0' );
			echo wp_json_encode( self::manifest(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
			exit;
		}

		status_header( 200 );
		header( 'Content-Type: application/javascript; charset=utf-8' );
		header( 'Service-Worker-Allowed: /' );
		header( 'Cache-Control: no-cache, must-revalidate, max-age=0' );
		echo self::sw_script(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * کد سرویس‌ورکر (شبکه اول، کش پشتیبان).
	 *
	 * @return string
	 */
	private static function sw_script() {
		$version = rawurlencode( SAITEBAN_VERSION );

		return <<<JS
const SB_CACHE = 'sb-site-app-{$version}';
self.addEventListener('install', function (e) {
	self.skipWaiting();
});
self.addEventListener('activate', function (e) {
	e.waitUntil(caches.keys().then(function (keys) {
		return Promise.all(keys.filter(function (key) {
			return key.indexOf('sb-site-app-') === 0 && key !== SB_CACHE;
		}).map(function (key) { return caches.delete(key); }));
	}).then(function () { return self.clients.claim(); }));
});
self.addEventListener('fetch', function (e) {
	var req = e.request;
	if (req.method !== 'GET' || new URL(req.url).origin !== self.location.origin) {
		return;
	}
	e.respondWith(fetch(req).then(function (res) {
		if (res && res.ok && res.type === 'basic') {
			var copy = res.clone();
			caches.open(SB_CACHE).then(function (cache) { cache.put(req, copy); });
		}
		return res;
	}).catch(function () {
		return caches.match(req).then(function (cached) {
			return cached || caches.match('/');
		});
	}));
});
JS;
	}

	/**
	 * داده REST برای صفحه تنظیمات.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response
	 */
	public static function rest_get( $request ) {
		$settings = self::settings();

		return rest_ensure_response(
			array(
				'enabled'          => (bool) $settings['enabled'],
				'name'             => $settings['name'],
				'short_name'       => $settings['short_name'],
				'icon'             => $settings['icon'],
				'theme_color'      => $settings['theme_color'],
				'background_color' => $settings['background_color'],
				'display'          => $settings['display'],
				'start_url'        => $settings['start_url'],
				'manifest_url'     => self::manifest_url(),
				'sw_url'           => self::sw_url(),
				'site_url'         => home_url( '/' ),
				'pretty'           => SB_App::pretty_permalinks(),
			)
		);
	}

	/**
	 * ذخیره تنظیمات «سایت به اپ».
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response
	 */
	public static function rest_save( $request ) {
		$current = (array) SB_Settings::get( 'site_app', array() );
		$incoming = $request->get_param( 'site_app' );
		$incoming = is_array( $incoming ) ? $incoming : array();

		$start = isset( $incoming['start_url'] ) ? trim( (string) $incoming['start_url'] ) : '';

		if ( '' !== $start ) {
			$start = esc_url_raw( $start );
			$home  = wp_parse_url( home_url( '/' ) );
			$target = wp_parse_url( $start );

			// فقط آدرس‌های همین سایت پذیرفته می‌شوند.
			if ( empty( $target['host'] ) ) {
				$start = home_url( '/' . ltrim( $start, '/' ) );
			} elseif ( ! empty( $home['host'] ) && $target['host'] !== $home['host'] ) {
				$start = '';
			}
		}

		$display = isset( $incoming['display'] ) ? sanitize_key( (string) $incoming['display'] ) : 'standalone';
		if ( ! in_array( $display, array( 'standalone', 'minimal-ui', 'fullscreen', 'browser' ), true ) ) {
			$display = 'standalone';
		}

		$saved = array_merge(
			$current,
			array(
				'enabled'          => ! empty( $incoming['enabled'] ) ? 1 : 0,
				'name'             => isset( $incoming['name'] ) ? sanitize_text_field( (string) $incoming['name'] ) : '',
				'short_name'       => isset( $incoming['short_name'] ) ? sanitize_text_field( (string) $incoming['short_name'] ) : '',
				'icon'             => isset( $incoming['icon'] ) ? esc_url_raw( (string) $incoming['icon'] ) : '',
				'theme_color'      => self::color( isset( $incoming['theme_color'] ) ? $incoming['theme_color'] : '', '#0f172a' ),
				'background_color' => self::color( isset( $incoming['background_color'] ) ? $incoming['background_color'] : '', '#ffffff' ),
				'display'          => $display,
				'start_url'        => $start,
			)
		);

		SB_Settings::set( array( 'site_app' => $saved ) );

		// قواعد بازنویسی تازه روی این سایت ثبت شود.
		if ( function_exists( 'flush_rewrite_rules' ) ) {
			SB_App::add_rewrite_rules();
			self::add_rewrite_rules();
			flush_rewrite_rules( false );
		}

		SB_Activity::log( 'site_app_updated', 'site', 0, 'تنظیمات «سایت به اپ» ذخیره شد' );

		return self::rest_get( $request );
	}
}
