<?php
/**
 * لاگ خطای داخلی سایت‌بان.
 *
 * چرا؟
 * خیلی از هاست‌ها WP_DEBUG_LOG را در wp-config.php روشن نکرده‌اند و فایل
 * debug.log وجود ندارد؛ در نتیجه کاربر پیام «در wp-config روشن کنید» می‌دید
 * و هیچ خطایی برای بررسی نداشت. این کلاس بدون دست‌زدن به wp-config.php
 * خطاهای PHP و وردپرس را در پوشه آپلودها ثبت می‌کند.
 *
 * کارها:
 *   - مسیر لاگ: wp-content/uploads/saiteban-logs/error.log (اگر قابل نوشتن نبود، کنار wp-content).
 *   - مسیر error_log را فقط وقتی WP_DEBUG_LOG خاموش است به همین فایل می‌برد
 *     تا debug.log قبلی دست‌نخورده بماند.
 *   - خطاهای کشنده (fatal) را هم در shutdown ثبت می‌کند.
 *   - با فیلتر saiteban_error_log_enabled می‌توان خاموشش کرد.
 *
 * @package Siteban
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * لاگ خطای داخلی.
 */
class SB_Logger {

	const MAX_BYTES = 1048576; // ۱ مگابایت؛ بعد از آن فایل چرخشی می‌شود.

	/**
	 * آیا ثبت خطا فعال است؟
	 *
	 * @return bool
	 */
	public static function enabled() {
		$enabled = true;

		/**
		 * فعال/غیرفعال کردن لاگ داخلی.
		 *
		 * @param bool $enabled پیش‌فرض روشن.
		 */
		return (bool) apply_filters( 'saiteban_error_log_enabled', $enabled );
	}

	/**
	 * پوشه لاگ.
	 *
	 * @return string
	 */
	public static function dir() {
		$upload = wp_upload_dir();
		$dir    = trailingslashit( $upload['basedir'] ) . 'saiteban-logs';

		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		if ( is_dir( $dir ) && wp_is_writable( $dir ) ) {
			return $dir;
		}

		return '';
	}

	/**
	 * نام فایل لاگ (تصادفی تا از بیرون قابل حدس و دانلود نباشد).
	 *
	 * @return string
	 */
	private static function file_name() {
		$name = (string) get_option( 'sb_log_file', '' );

		if ( '' === $name || ! preg_match( '/^error-[a-f0-9]{16}\.log$/', $name ) ) {
			$name = 'error-' . strtolower( bin2hex( random_bytes( 8 ) ) ) . '.log';
			update_option( 'sb_log_file', $name, false );
		}

		return $name;
	}

	/**
	 * مسیر فایل لاگ.
	 *
	 * @return string خالی اگر هیچ مسیر قابل‌نوشتنی نبود.
	 */
	public static function path() {
		$dir = self::dir();

		if ( '' !== $dir ) {
			// محافظت از فایل لاگ در برابر دانلود مستقیم.
			if ( ! file_exists( $dir . '/.htaccess' ) ) {
				$rules = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
					. "<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n";
				@file_put_contents( $dir . '/.htaccess', $rules );
			}
			if ( ! file_exists( $dir . '/index.php' ) ) {
				@file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
			}

			return $dir . '/' . self::file_name();
		}

		$fallback = trailingslashit( WP_CONTENT_DIR ) . 'saiteban-error.log';

		if ( wp_is_writable( WP_CONTENT_DIR ) ) {
			return $fallback;
		}

		return '';
	}

	/**
	 * راه‌اندازی.
	 */
	public static function init() {
		if ( ! self::enabled() ) {
			return;
		}

		$path = self::path();

		if ( '' === $path ) {
			return;
		}

		// اگر خود سایت WP_DEBUG_LOG را روشن کرده، مسیرش را عوض نمی‌کنیم.
		$wp_debug_log = defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG;

		if ( ! $wp_debug_log ) {
			@ini_set( 'log_errors', '1' ); // phpcs:ignore WordPress.PHP.IniSet.Risky
			@ini_set( 'error_log', $path ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		}

		// خطاهای کشنده‌ای که به error_log نمی‌رسند را دستی ثبت می‌کنیم.
		register_shutdown_function( array( __CLASS__, 'on_shutdown' ) );
	}

	/**
	 * ثبت خطای کشنده در پایان اجرا.
	 */
	public static function on_shutdown() {
		$error = error_get_last();

		if ( ! is_array( $error ) || empty( $error['type'] ) ) {
			return;
		}

		$fatal = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR;

		if ( ! ( (int) $error['type'] & $fatal ) ) {
			return;
		}

		self::write(
			sprintf(
				'PHP Fatal error: %s in %s:%d',
				(string) $error['message'],
				(string) $error['file'],
				(int) $error['line']
			)
		);
	}

	/**
	 * نوشتن یک خط در لاگ.
	 *
	 * @param string $message متن.
	 */
	public static function write( $message ) {
		$path = self::path();

		if ( '' === $path ) {
			return;
		}

		$message = trim( (string) $message );

		if ( '' === $message ) {
			return;
		}

		// جلوگیری از تکرار بی‌پایان اگر خود این نوشتن خطا بدهد.
		static $busy = false;

		if ( $busy ) {
			return;
		}

		$busy = true;

		// چرخش ساده: اگر فایل از سقف گذشت، نسخه قبلی به error.log.1 منتقل می‌شود.
		$size = (int) @filesize( $path );

		if ( $size > self::MAX_BYTES ) {
			@rename( $path, $path . '.1' );
		}

		$line = '[' . gmdate( 'd-M-Y H:i:s' ) . ' UTC] ' . $message . "\n";
		@file_put_contents( $path, $line, FILE_APPEND | LOCK_EX );

		$busy = false;
	}

	/**
	 * خواندن انتهای لاگ.
	 *
	 * @param int $limit تعداد خط.
	 * @return array{available:bool,path:string,size:int,modified:string,truncated:bool,lines:array,message:string}
	 */
	public static function read( $limit = 120 ) {
		$limit  = max( 1, min( 400, (int) $limit ) );
		$own    = self::path();
		$legacy = WP_CONTENT_DIR . '/debug.log';

		// اول لاگ داخلی؛ اگر نبود debug.log قدیمی.
		$path = '';

		if ( '' !== $own && file_exists( $own ) && (int) @filesize( $own ) > 0 ) {
			$path = $own;
		} elseif ( file_exists( $legacy ) && (int) @filesize( $legacy ) > 0 ) {
			$path = $legacy;
		} elseif ( '' !== $own && file_exists( $own ) ) {
			$path = $own;
		}

		if ( '' === $path ) {
			return array(
				'available' => false,
				'path'      => '',
				'size'      => 0,
				'modified'  => '',
				'truncated' => false,
				'lines'     => array(),
				'message'   => 'هنوز خطایی ثبت نشده است. لاگ خطا از این پس داخل خود افزونه در پوشه آپلودها ثبت می‌شود.',
			);
		}

		if ( ! is_readable( $path ) ) {
			return array(
				'available' => false,
				'path'      => '',
				'size'      => 0,
				'modified'  => '',
				'truncated' => false,
				'lines'     => array(),
				'message'   => 'فایل لاگ قابل خواندن نیست (دسترسی فایل).',
			);
		}

		$size   = (int) @filesize( $path );
		$handle = @fopen( $path, 'rb' );

		if ( ! $handle ) {
			return array(
				'available' => false,
				'path'      => '',
				'size'      => 0,
				'modified'  => '',
				'truncated' => false,
				'lines'     => array(),
				'message'   => 'باز کردن لاگ ممکن نشد.',
			);
		}

		// خواندن انتهای فایل (حداکثر ۵۱۲ کیلوبایت).
		$read = min( $size, 512 * KB_IN_BYTES );
		@fseek( $handle, -$read, SEEK_END );
		$content = (string) fread( $handle, $read );
		fclose( $handle );

		$all   = preg_split( '/\r\n|\n|\r/', $content );
		$out   = array();
		$found = array_slice( $all, max( 0, count( $all ) - $limit ) );

		foreach ( $found as $line ) {
			$line = trim( $line );

			if ( '' === $line ) {
				continue;
			}

			$level = 'info';

			if ( false !== stripos( $line, 'fatal' ) || false !== stripos( $line, 'error' ) ) {
				$level = 'error';
			} elseif ( false !== stripos( $line, 'warning' ) ) {
				$level = 'warn';
			} elseif ( false !== stripos( $line, 'notice' ) || false !== stripos( $line, 'deprecated' ) ) {
				$level = 'notice';
			}

			$out[] = array( 'text' => $line, 'level' => $level );
		}

		return array(
			'available' => true,
			'path'      => '',
			'size'      => $size,
			'modified'  => gmdate( 'c', (int) @filemtime( $path ) ),
			'truncated' => $size > $read,
			'lines'     => array_reverse( $out ),
			'message'   => '',
		);
	}

	/**
	 * خالی کردن لاگ.
	 *
	 * @return bool
	 */
	public static function clear() {
		$cleared = false;
		$own     = self::path();

		if ( '' !== $own && file_exists( $own ) && is_writable( $own ) ) {
			$cleared = false !== @file_put_contents( $own, '' );
		}

		$legacy = WP_CONTENT_DIR . '/debug.log';

		if ( file_exists( $legacy ) && is_writable( $legacy ) ) {
			$cleared = false !== @file_put_contents( $legacy, '' );
		}

		return $cleared;
	}
}
