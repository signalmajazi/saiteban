<?php
/**
 * Plugin Name: سایت‌بان | Siteban
 * Plugin URI:  https://zhaket.com/
 * Description: مدیریت سایت وردپرس از گوشی؛ اپلیکیشن اندروید (APK) و وب نصب‌شدنی با آدرس سایت، کد اتصال و قفل پین/الگو/بیومتریک. بدون سرور واسط.
 * Version:     2.20.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author:      signalmajazi
 * Author URI:  https://github.com/signalmajazi
 * Text Domain: saiteban
 * Domain Path: /languages
 * License:     GPL-2.0-or-later
 * WC requires at least: 3.0
 * WC tested up to: 9.9
 *
 * @package Siteban
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * لایسنس راست‌چین.
 * فایل لایسنس باید بدون تغییر و بدون کدگذاری، در ریشه افزونه و کنار همین فایل بماند.
 * این بخش پیش از هر کد وابسته به لایسنس اجرا می‌شود تا کلاس لایسنس در دسترس باشد.
 */
$rtlLicenseFilePath = __DIR__ . DIRECTORY_SEPARATOR . 'RTL_License_9aa903b443b18662.php';

if ( is_file( $rtlLicenseFilePath ) ) {
	require_once $rtlLicenseFilePath;
}

// این نسخه با لایسنس راست‌چین منتشر می‌شود؛ حتی نبودن فایل لایسنس یعنی قفل.
define( 'SAITEBAN_RTL_LICENSE', true );

define( 'SAITEBAN_VERSION', '2.20.0' );
define( 'SAITEBAN_MIN_WP', '6.4' );
define( 'SAITEBAN_MIN_PHP', '8.1' );
define( 'SAITEBAN_FILE', __FILE__ );
define( 'SAITEBAN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SAITEBAN_URL', plugin_dir_url( __FILE__ ) );
define( 'SAITEBAN_REST_NS', 'saiteban/v1' );
define( 'SAITEBAN_APP_SLUG', 'saiteban' );

/**
 * شناسه محصول در ژاکت. هنگام انتشار، مقدار واقعی را اینجا قرار دهید.
 * تا زمانی که خالی است، افزونه در حالت «بدون لایسنس» کار می‌کند.
 */
if ( ! defined( 'SAITEBAN_PRODUCT_TOKEN' ) ) {
	define( 'SAITEBAN_PRODUCT_TOKEN', '' );
}

/*
 * حداقل نسخه: وردپرس ۶.۴ و PHP 8.1.
 * روی نسخه‌های قدیمی‌تر افزونه بارگذاری نمی‌شود و فقط هشدار نمایش داده می‌شود.
 */
$saiteban_wp_ok  = isset( $GLOBALS['wp_version'] ) && version_compare( (string) $GLOBALS['wp_version'], SAITEBAN_MIN_WP, '>=' );
$saiteban_php_ok = version_compare( PHP_VERSION, SAITEBAN_MIN_PHP, '>=' );

if ( ! $saiteban_wp_ok || ! $saiteban_php_ok ) {
	add_action(
		'admin_notices',
		static function () {
			$messages = array();
			if ( ! version_compare( PHP_VERSION, SAITEBAN_MIN_PHP, '>=' ) ) {
				$messages[] = sprintf( 'نسخه PHP این سایت %s است؛ افزونه سایت‌بان به PHP %s یا بالاتر نیاز دارد.', PHP_VERSION, SAITEBAN_MIN_PHP );
			}
			if ( isset( $GLOBALS['wp_version'] ) && ! version_compare( (string) $GLOBALS['wp_version'], SAITEBAN_MIN_WP, '>=' ) ) {
				$messages[] = sprintf( 'نسخه وردپرس این سایت %s است؛ افزونه سایت‌بان به وردپرس %s یا بالاتر نیاز دارد.', $GLOBALS['wp_version'], SAITEBAN_MIN_WP );
			}
			echo '<div class="notice notice-error"><p><strong>سایت‌بان:</strong> ' . esc_html( implode( ' ', $messages ) ) . ' تا بروزرسانی نشود، افزونه غیرفعال می‌ماند.</p></div>';
		}
	);
	return;
}

require_once SAITEBAN_DIR . 'includes/sb-loader.php';
require_once SAITEBAN_DIR . 'includes/compat.php';
require_once SAITEBAN_DIR . 'includes/class-sb-logger.php';
require_once SAITEBAN_DIR . 'includes/class-sb-safe.php';
require_once SAITEBAN_DIR . 'includes/class-sb-analytics.php';
require_once SAITEBAN_DIR . 'includes/class-sb-stats.php';
require_once SAITEBAN_DIR . 'includes/class-sb-fields.php';
require_once SAITEBAN_DIR . 'includes/class-sb-frontend.php';
require_once SAITEBAN_DIR . 'includes/class-sb-install.php';
require_once SAITEBAN_DIR . 'includes/class-sb-settings.php';
require_once SAITEBAN_DIR . 'includes/class-sb-crypto.php';
require_once SAITEBAN_DIR . 'includes/class-sb-activity.php';
require_once SAITEBAN_DIR . 'includes/class-sb-auth.php';
require_once SAITEBAN_DIR . 'includes/class-sb-notifier.php';
require_once SAITEBAN_DIR . 'includes/class-sb-license.php';
require_once SAITEBAN_DIR . 'includes/class-sb-app.php';
require_once SAITEBAN_DIR . 'includes/class-sb-site-app.php';
require_once SAITEBAN_DIR . 'includes/class-sb-connect.php';
require_once SAITEBAN_DIR . 'includes/class-sb-security.php';
require_once SAITEBAN_DIR . 'includes/class-sb-rest.php';
require_once SAITEBAN_DIR . 'includes/class-sb-resanyar.php';
require_once SAITEBAN_DIR . 'includes/class-sb-cors.php';
require_once SAITEBAN_DIR . 'includes/controllers/class-sb-content.php';
require_once SAITEBAN_DIR . 'includes/controllers/class-sb-media.php';
require_once SAITEBAN_DIR . 'includes/controllers/class-sb-comments.php';
require_once SAITEBAN_DIR . 'includes/controllers/class-sb-health.php';
require_once SAITEBAN_DIR . 'includes/controllers/class-sb-users.php';
require_once SAITEBAN_DIR . 'includes/controllers/class-sb-woo.php';
require_once SAITEBAN_DIR . 'includes/controllers/class-sb-plugins.php';
require_once SAITEBAN_DIR . 'includes/controllers/class-sb-site.php';
require_once SAITEBAN_DIR . 'includes/controllers/class-sb-feed.php';
require_once SAITEBAN_DIR . 'includes/controllers/class-sb-config.php';
require_once SAITEBAN_DIR . 'includes/controllers/class-sb-menus.php';
require_once SAITEBAN_DIR . 'includes/controllers/class-sb-resanyar-rest.php';
require_once SAITEBAN_DIR . 'admin/class-sb-admin.php';

/**
 * راه‌اندازی افزونه.
 */
function saiteban_boot() {
	SB_Safe::init();

	// لاگ داخلی پیش از بقیه بخش‌ها روشن می‌شود تا خطای آن‌ها هم ثبت شود.
	SB_Safe::guard( 'logger', array( 'SB_Logger', 'init' ) );

	// هر بخش جداگانه اجرا می‌شود؛ خطای یک بخش نباید کل سایت را بخواباند.
	$parts = array(
		'install'  => array( 'SB_Install', 'maybe_upgrade' ),
		'cors'     => array( 'SB_Cors', 'init' ),
		'auth'     => array( 'SB_Auth', 'init' ),
		'security' => array( 'SB_Security', 'init' ),
		'notifier' => array( 'SB_Notifier', 'init' ),
		'stats'    => array( 'SB_Stats', 'init' ),
		'frontend' => array( 'SB_Frontend', 'init' ),
		'admin'    => array( 'SB_Admin', 'init' ),
		'resanyar' => array( 'SB_Resanyar', 'init' ),
	);

	// در «حالت ایمن» بخش‌های عمومی اپ خاموش می‌شوند تا سایت بالا بماند.
	if ( ! SB_Safe::is_safe_mode() ) {
		$parts['app']     = array( 'SB_App', 'init' );
		$parts['site_app'] = array( 'SB_Site_App', 'init' );
		$parts['connect'] = array( 'SB_Connect', 'init' );
	}

	foreach ( $parts as $label => $callback ) {
		SB_Safe::guard( $label, $callback );
	}

	SB_Safe::guard( 'license_notice', static function () {
		add_action( 'admin_notices', array( 'SB_License', 'admin_notice' ) );
	} );

	SB_Safe::guard( 'rest', static function () {
		add_action( 'rest_api_init', array( 'SB_REST', 'register_routes' ) );
	} );

	// دانلود APK همیشه کار کند، حتی در حالت ایمن؛ فایل ایستا است و به اپ وابسته نیست.
	SB_Safe::guard( 'apk', static function () {
		add_action( 'template_redirect', array( 'SB_App', 'maybe_serve_apk' ), 0 );
	} );

	add_action( 'init', 'saiteban_load_textdomain' );
}
add_action( 'plugins_loaded', 'saiteban_boot', 5 );

/**
 * بارگذاری فایل ترجمه.
 */
function saiteban_load_textdomain() {
	load_plugin_textdomain( 'saiteban', false, dirname( plugin_basename( SAITEBAN_FILE ) ) . '/languages' );
}

register_activation_hook( __FILE__, array( 'SB_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SB_Install', 'deactivate' ) );

/**
 * اعلام سازگاری با HPOS ووکامرس.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SAITEBAN_FILE, true );
		}
	}
);
