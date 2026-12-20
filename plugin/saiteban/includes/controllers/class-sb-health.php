<?php
/**
 * سلامت سایت، بروزرسانی‌ها، کش، نگهداری و لاگ‌ها.
 *
 * @package Siteban
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * کنترلر سلامت.
 */
class SB_Health {

	/**
	 * نمای کامل سلامت.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response
	 */
	public static function index( $request ) {
		$snapshot = self::snapshot();
		$snapshot['activity'] = current_user_can( 'manage_options' ) ? SB_Activity::recent( 1, 12 ) : null;

		return rest_ensure_response( $snapshot );
	}

	/**
	 * داده سلامت (مشترک با داشبورد).
	 *
	 * @return array
	 */
	public static function snapshot() {
		$core = get_site_transient( 'update_core' );
		$core_update = '';
		if ( $core && ! empty( $core->updates ) && 'upgrade' === $core->updates[0]->response ) {
			$core_update = $core->updates[0]->current;
		}

		$plugin_updates = get_site_transient( 'update_plugins' );
		$theme_updates  = get_site_transient( 'update_themes' );

		$ssl = get_option( 'saiteban_ssl_info', array() );

		$free  = @disk_free_space( ABSPATH );
		$total = @disk_total_space( ABSPATH );

		$checks = array();

		if ( version_compare( PHP_VERSION, SAITEBAN_MIN_PHP, '<' ) ) {
			$checks[] = array(
				'level'   => 'warn',
				'label'   => 'نسخه PHP',
				'message' => sprintf( 'نسخه PHP پایین‌تر از %s است؛ افزونه به PHP %s یا بالاتر نیاز دارد.', SAITEBAN_MIN_PHP, SAITEBAN_MIN_PHP ),
			);
		} elseif ( version_compare( PHP_VERSION, '8.2', '<' ) ) {
			$checks[] = array(
				'level'   => 'info',
				'label'   => 'نسخه PHP',
				'message' => 'PHP 8.2 یا بالاتر توصیه می‌شود.',
			);
		}

		if ( version_compare( get_bloginfo( 'version' ), SAITEBAN_MIN_WP, '<' ) ) {
			$checks[] = array(
				'level'   => 'warn',
				'label'   => 'نسخه وردپرس',
				'message' => sprintf( 'افزونه به وردپرس %s یا بالاتر نیاز دارد.', SAITEBAN_MIN_WP ),
			);
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$checks[] = array(
				'level'   => 'warn',
				'label'   => 'حالت اشکال‌زدایی',
				'message' => 'WP_DEBUG فعال است؛ روی سایت زنده توصیه نمی‌شود.',
			);
		}

		if ( ! defined( 'DISALLOW_FILE_EDIT' ) || ! DISALLOW_FILE_EDIT ) {
			$checks[] = array(
				'level'   => 'info',
				'label'   => 'ویرایشگر فایل',
				'message' => 'ویرایش فایل از پیشخوان وردپرس باز است.',
			);
		}

		if ( 'https' !== wp_parse_url( home_url(), PHP_URL_SCHEME ) ) {
			$checks[] = array(
				'level'   => 'error',
				'label'   => 'SSL',
				'message' => 'سایت روی HTTP اجرا می‌شود.',
			);
		}

		if ( ! empty( $ssl['days'] ) && (int) $ssl['days'] <= 14 ) {
			$checks[] = array(
				'level'   => 'warn',
				'label'   => 'انقضای SSL',
				'message' => sprintf( '%d روز تا انقضا', (int) $ssl['days'] ),
			);
		}

		$problems = 0;
		foreach ( $checks as $check ) {
			if ( 'error' === $check['level'] ) {
				$problems += 2;
			} elseif ( 'warn' === $check['level'] ) {
				$problems += 1;
			}
		}

		$score = max( 0, 100 - ( $problems * 8 ) );

		return array(
			'score'    => $score,
			'checks'   => $checks,
			'core'     => array(
				'version'    => get_bloginfo( 'version' ),
				'update'     => $core_update,
				'needs_update' => (bool) $core_update,
			),
			'php'      => array(
				'version'     => PHP_VERSION,
				'limit'       => ini_get( 'memory_limit' ),
				'max_upload'  => ini_get( 'upload_max_filesize' ),
				'timezone'    => wp_timezone_string(),
				'server'      => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '',
			),
			'database' => array(
				'version' => self::db_version(),
				'size'    => self::db_size(),
			),
			'disk'     => array(
				'free'    => $free ? (int) $free : 0,
				'total'   => $total ? (int) $total : 0,
				'percent' => ( $free && $total ) ? (int) round( ( $free / $total ) * 100 ) : null,
			),
			'ssl'      => array(
				'days'    => isset( $ssl['days'] ) ? $ssl['days'] : null,
				'enabled' => 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ),
			),
			'updates'  => array(
				'plugins' => ( $plugin_updates && ! empty( $plugin_updates->response ) ) ? count( $plugin_updates->response ) : 0,
				'themes'  => ( $theme_updates && ! empty( $theme_updates->response ) ) ? count( $theme_updates->response ) : 0,
				'core'    => $core_update ? 1 : 0,
			),
			'maintenance' => file_exists( ABSPATH . '.maintenance' ),
			'debug'    => array(
				'wp_debug'   => defined( 'WP_DEBUG' ) && WP_DEBUG,
				'file_edit'  => ! defined( 'DISALLOW_FILE_EDIT' ) || ! DISALLOW_FILE_EDIT,
				'permalinks' => (bool) get_option( 'permalink_structure' ),
			),
			'cron'     => array(
				'disabled'    => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
				'next'        => wp_next_scheduled( 'wp_version_check' ),
				'late'        => self::cron_late_count(),
			),
		);
	}

	/**
	 * تعداد رویدادهای کرون عقب‌افتاده.
	 *
	 * @return int
	 */
	private static function cron_late_count() {
		$cron = _get_cron_array();
		if ( ! is_array( $cron ) ) {
			return 0;
		}

		$late = 0;
		foreach ( $cron as $timestamp => $hooks ) {
			if ( $timestamp < time() - ( 2 * HOUR_IN_SECONDS ) ) {
				$late++;
			}
		}
		return $late;
	}

	/**
	 * نسخه سرور دیتابیس.
	 *
	 * @return string
	 */
	private static function db_version() {
		global $wpdb;
		return method_exists( $wpdb, 'db_version' ) ? (string) $wpdb->db_version() : '';
	}

	/**
	 * حجم پایگاه داده.
	 *
	 * @return int
	 */
	private static function db_size() {
		global $wpdb;

		$size = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT SUM(data_length + index_length) FROM information_schema.TABLES WHERE table_schema = %s',
				DB_NAME
			)
		);

		return $size ? (int) $size : 0;
	}

	/**
	 * فهرست به‌روزرسانی‌های ترجمه (بسته‌های زبانی).
	 *
	 * @return array
	 */
	private static function translation_updates() {
		require_once ABSPATH . 'wp-admin/includes/update.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		$installed_plugins = get_plugins();
		$installed_themes  = wp_get_themes();
		$items             = array();

		foreach ( (array) wp_get_translation_updates() as $update ) {
			$type     = isset( $update->type ) ? (string) $update->type : '';
			$slug     = isset( $update->slug ) ? (string) $update->slug : '';
			$language = isset( $update->language ) ? (string) $update->language : '';

			if ( '' === $type || '' === $language ) {
				continue;
			}

			$name = 'هسته وردپرس';

			if ( 'plugin' === $type ) {
				$name = $slug;
				foreach ( $installed_plugins as $file => $data ) {
					$dir = dirname( $file ) === '.' ? basename( $file, '.php' ) : dirname( $file );
					if ( $dir === $slug ) {
						$name = $data['Name'];
						break;
					}
				}
			} elseif ( 'theme' === $type ) {
				$name = isset( $installed_themes[ $slug ] ) ? $installed_themes[ $slug ]->get( 'Name' ) : $slug;
			}

			$items[] = array(
				'id'       => $type . ':' . $slug . ':' . $language,
				'type'     => $type,
				'slug'     => $slug,
				'language' => $language,
				'name'     => $name,
				'version'  => isset( $update->version ) ? (string) $update->version : '',
			);
		}

		return $items;
	}

	/**
	 * پیدا کردن بسته ترجمه با شناسه.
	 *
	 * @param string $id شناسه type:slug:language.
	 * @return object|null
	 */
	private static function find_translation_update( $id ) {
		foreach ( (array) wp_get_translation_updates() as $update ) {
			$type     = isset( $update->type ) ? (string) $update->type : '';
			$slug     = isset( $update->slug ) ? (string) $update->slug : '';
			$language = isset( $update->language ) ? (string) $update->language : '';

			if ( $type . ':' . $slug . ':' . $language === $id ) {
				return $update;
			}
		}

		return null;
	}

	/**
	 * اجرای یک بسته ترجمه.
	 *
	 * @param object $update بسته ترجمه.
	 * @param array  $messages پیام‌ها.
	 * @return true|WP_Error
	 */
	private static function run_translation_update( $update, &$messages ) {
		$skin     = new Automatic_Upgrader_Skin();
		$upgrader = new Language_Pack_Upgrader( $skin );
		$result   = $upgrader->bulk_upgrade( array( $update ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$single = is_array( $result ) ? reset( $result ) : $result;

		if ( is_wp_error( $single ) ) {
			return $single;
		}

		if ( true !== $single ) {
			foreach ( (array) $skin->get_upgrade_messages() as $message ) {
				$messages[] = wp_strip_all_tags( (string) $message );
			}
			return new WP_Error( 'sb_translation_failed', implode( ' ', array_slice( $messages, -2 ) ) ?: 'به‌روزرسانی ترجمه ناموفق بود.' );
		}

		return true;
	}

	/**
	 * لیست بروزرسانی‌های موجود.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response
	 */
	public static function updates( $request ) {
		require_once ABSPATH . 'wp-admin/includes/update.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		wp_update_plugins();
		wp_update_themes();
		wp_version_check();

		$plugins_t = get_site_transient( 'update_plugins' );
		$themes_t  = get_site_transient( 'update_themes' );
		$core_t    = get_site_transient( 'update_core' );

		$plugins = array();
		$current = get_plugins();

		if ( $plugins_t && ! empty( $plugins_t->response ) ) {
			foreach ( $plugins_t->response as $file => $info ) {
				$data = isset( $current[ $file ] ) ? $current[ $file ] : array();
				$plugins[] = array(
					'file'    => $file,
					'slug'    => isset( $info->slug ) ? $info->slug : dirname( $file ),
					'name'    => isset( $data['Name'] ) ? $data['Name'] : $file,
					'current' => isset( $data['Version'] ) ? $data['Version'] : '',
					'new'     => isset( $info->new_version ) ? $info->new_version : '',
					'active'  => is_plugin_active( $file ),
				);
			}
		}

		$themes = array();
		$installed_themes = wp_get_themes();

		if ( $themes_t && ! empty( $themes_t->response ) ) {
			foreach ( $themes_t->response as $slug => $info ) {
				$themes[] = array(
					'slug'    => $slug,
					'name'    => isset( $installed_themes[ $slug ] ) ? $installed_themes[ $slug ]->get( 'Name' ) : $slug,
					'current' => isset( $info['version'] ) ? $info['version'] : '',
					'new'     => isset( $info['new_version'] ) ? $info['new_version'] : '',
				);
			}
		}

		$core = array();
		if ( $core_t && ! empty( $core_t->updates ) && 'upgrade' === $core_t->updates[0]->response ) {
			$core = array(
				'current' => get_bloginfo( 'version' ),
				'new'     => $core_t->updates[0]->current,
			);
		}

		$translations = self::translation_updates();

		return rest_ensure_response(
			array(
				'core'         => $core,
				'plugins'      => $plugins,
				'themes'       => $themes,
				'translations' => $translations,
				'total'        => count( $plugins ) + count( $themes ) + count( $translations ) + ( $core ? 1 : 0 ),
				'backup_enabled' => (bool) SB_Settings::get( 'backup_before_update', 1 ),
			)
		);
	}

	/**
	 * اجرای بروزرسانی.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function apply_update( $request ) {
		$kind = (string) $request->get_param( 'kind' );
		$slug = (string) $request->get_param( 'slug' );

		if ( ! in_array( $kind, array( 'plugin', 'theme', 'core', 'translation' ), true ) ) {
			return SB_Auth::error( 'sb_bad_kind', 'نوع بروزرسانی نامعتبر است.', 400 );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		$backup = null;
		if ( SB_Settings::get( 'backup_before_update', 1 ) && ! in_array( $kind, array( 'core', 'translation' ), true ) ) {
			$backup = self::backup( $kind, $slug );
		}

		$skin     = new Automatic_Upgrader_Skin();
		$messages = array();

		if ( 'translation' === $kind ) {
			if ( ! current_user_can( 'update_languages' ) && ! current_user_can( 'manage_options' ) ) {
				return SB_Auth::error( 'sb_forbidden', 'اجازه به‌روزرسانی ترجمه‌ها را ندارید.', 403 );
			}

			$translation = self::find_translation_update( $slug );

			if ( ! $translation ) {
				return SB_Auth::error( 'sb_not_found', 'بسته ترجمه پیدا نشد.', 404 );
			}

			$result = self::run_translation_update( $translation, $messages );

			if ( is_wp_error( $result ) ) {
				return SB_Auth::error( 'sb_update_failed', $result->get_error_message(), 500 );
			}

			wp_update_plugins();
			wp_update_themes();
			wp_version_check();

			SB_Activity::log( 'update_applied', 'translation', 0, sprintf( 'بروزرسانی ترجمه انجام شد: %s', $slug ) );

			return rest_ensure_response(
				array(
					'ok'       => true,
					'kind'     => $kind,
					'slug'     => $slug,
					'messages' => array_slice( $messages, -4 ),
					'backup'   => null,
				)
			);
		}

		if ( 'plugin' === $kind ) {
			$upgrader = new Plugin_Upgrader( $skin );
			$result   = $upgrader->upgrade( $slug );
		} elseif ( 'theme' === $kind ) {
			$upgrader = new Theme_Upgrader( $skin );
			$result   = $upgrader->upgrade( $slug );
		} else {
			$upgrader = new Core_Upgrader( $skin );
			$result   = $upgrader->upgrade( isset( $GLOBALS['wp_version'] ) ? $GLOBALS['wp_version'] : get_bloginfo( 'version' ) );
			$slug     = 'core';
		}

		if ( empty( $result ) || is_wp_error( $result ) || true !== $result ) {
			$error = is_wp_error( $result ) ? $result->get_error_message() : 'بروزرسانی ناموفق بود.';
			return SB_Auth::error( 'sb_update_failed', $error, 500 );
		}

		foreach ( (array) $skin->get_upgrade_messages() as $message ) {
			$messages[] = wp_strip_all_tags( (string) $message );
		}

		wp_update_plugins();
		wp_update_themes();
		wp_version_check();

		SB_Activity::log( 'update_applied', $kind, 0, sprintf( 'بروزرسانی %s انجام شد: %s', $kind, $slug ) );

		return rest_ensure_response(
			array(
				'ok'       => true,
				'kind'     => $kind,
				'slug'     => $slug,
				'messages' => array_slice( $messages, -4 ),
				'backup'   => is_array( $backup ) ? $backup : null,
			)
		);
	}

	/**
	 * پشتیبان‌گیری از پوشه افزونه یا قالب.
	 *
	 * @param string $kind plugin|theme.
	 * @param string $slug نام.
	 * @return array|WP_Error
	 */
	public static function backup( $kind, $slug ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'sb_zip', 'پسوند Zip روی این هاست فعال نیست.' );
		}

		$base = 'plugin' === $kind ? WP_PLUGIN_DIR : get_theme_root();
		$path = 'plugin' === $kind ? WP_PLUGIN_DIR . '/' . $slug : get_theme_root() . '/' . $slug;

		if ( ! is_dir( $path ) || 0 !== strpos( realpath( $path ), realpath( $base ) ) ) {
			return new WP_Error( 'sb_bad_path', 'مسیر بروزرسانی معتبر نیست.' );
		}

		$dir = self::backup_dir();

		$zip_path = $dir . '/' . sanitize_file_name( $kind . '-' . $slug . '-' . gmdate( 'Ymd-His' ) ) . '.zip';

		$zip = new ZipArchive();
		if ( true !== $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return new WP_Error( 'sb_zip_open', 'ساخت فایل پشتیبان ممکن نشد.' );
		}

		$files  = 0;
		$bytes  = 0;
		$limit  = 150 * MB_IN_BYTES;

		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::LEAVES_ONLY
			);
		} catch ( Exception $e ) {
			return new WP_Error( 'sb_backup_read', 'خواندن پوشه برای پشتیبان‌گیری ممکن نشد.' );
		}

		foreach ( $iterator as $file ) {
			if ( $file->isDir() ) {
				continue;
			}

			$size = $file->getSize();
			$bytes += $size;

			if ( $files > 8000 || $bytes > $limit ) {
				$zip->close();
				@unlink( $zip_path );
				return new WP_Error( 'sb_backup_too_big', 'حجم پوشه برای پشتیبان‌گیری در این حالت زیاد است.' );
			}

			$zip->addFile( $file->getPathname(), substr( $file->getPathname(), strlen( $path ) + 1 ) );
			$files++;
		}

		$zip->close();

		SB_Activity::log( 'backup_created', 'backup', 0, 'پشتیبان قبل از بروزرسانی: ' . basename( $zip_path ) );

		return array(
			'file'  => basename( $zip_path ),
			'bytes' => (int) @filesize( $zip_path ),
			'files' => $files,
		);
	}

	/**
	 * پوشه پشتیبان.
	 *
	 * @return string
	 */
	private static function backup_dir() {
		$upload = wp_upload_dir();
		$dir    = trailingslashit( $upload['basedir'] ) . 'saiteban-backups';

		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		if ( ! is_dir( $dir ) ) {
			$dir = trailingslashit( WP_CONTENT_DIR ) . 'saiteban-backups';
			wp_mkdir_p( $dir );
		}

		return $dir;
	}

	/**
	 * مسیر امن یک فایل پشتیبان داخل پوشه پشتیبان.
	 *
	 * @param string $name نام فایل.
	 * @return string|WP_Error
	 */
	private static function backup_path( $name ) {
		$name = basename( (string) $name );

		if ( '' === $name || ! preg_match( '/^[A-Za-z0-9._-]+\.(zip|sql)$/', $name ) ) {
			return new WP_Error( 'sb_bad_file', 'نام فایل پشتیبان معتبر نیست.' );
		}

		$dir  = realpath( self::backup_dir() );
		$path = realpath( self::backup_dir() . '/' . $name );

		if ( ! $dir || ! $path || 0 !== strpos( $path, $dir ) || ! is_file( $path ) ) {
			return new WP_Error( 'sb_not_found', 'فایل پشتیبان پیدا نشد.' );
		}

		return $path;
	}

	/**
	 * نوع پشتیبان از روی نام فایل.
	 *
	 * @param string $name نام فایل.
	 * @return string
	 */
	private static function backup_type( $name ) {
		if ( 0 === strpos( $name, 'db-' ) ) {
			return 'database';
		}
		if ( 0 === strpos( $name, 'plugin-' ) ) {
			return 'plugin';
		}
		if ( 0 === strpos( $name, 'theme-' ) ) {
			return 'theme';
		}
		return 'other';
	}

	/**
	 * لیست پشتیبان‌ها.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response
	 */
	public static function backups( $request ) {
		$dir  = self::backup_dir();
		$out  = array();
		$files = array_merge( (array) glob( $dir . '/*.zip' ), (array) glob( $dir . '/*.sql' ) );

		if ( ! empty( $files ) ) {
			usort( $files, static function ( $a, $b ) {
				return (int) @filemtime( $b ) <=> (int) @filemtime( $a );
			} );

			foreach ( array_slice( $files, 0, 40 ) as $file ) {
				$name = basename( $file );
				$out[] = array(
					'file'  => $name,
					'type'  => self::backup_type( $name ),
					'size'  => (int) @filesize( $file ),
					'date'  => gmdate( 'c', (int) @filemtime( $file ) ),
				);
			}
		}

		return rest_ensure_response(
			array(
				'items'      => $out,
				'can_restore'=> current_user_can( 'manage_options' ),
				'zip'        => class_exists( 'ZipArchive' ),
			)
		);
	}

	/**
	 * پشتیبان‌گیری از پایگاه داده (فایل SQL، در صورت وجود Zip فشرده می‌شود).
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function db_backup( $request ) {
		global $wpdb;

		if ( ! current_user_can( 'manage_options' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه پشتیبان‌گیری از پایگاه داده را ندارید.', 403 );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 );
		}

		$dir = self::backup_dir();

		if ( ! is_dir( $dir ) || ! is_writable( $dir ) ) {
			return SB_Auth::error( 'sb_write_failed', 'پوشه پشتیبان قابل نوشتن نیست.', 500 );
		}

		$name     = 'db-' . gmdate( 'Ymd-His' ) . '.sql';
		$path     = $dir . '/' . $name;
		$fh       = @fopen( $path, 'w' );

		if ( ! $fh ) {
			return SB_Auth::error( 'sb_write_failed', 'ساخت فایل پشتیبان ممکن نشد.', 500 );
		}

		fwrite( $fh, "-- Siteban database backup\n-- " . gmdate( 'c' ) . "\nSET FOREIGN_KEY_CHECKS=0;\n" );

		$tables  = $wpdb->get_col( 'SHOW TABLES' );
		$rows    = 0;
		$errors  = array();
		$limit   = 150 * MB_IN_BYTES;
		$started = time();

		foreach ( (array) $tables as $table ) {
			$safe = str_replace( '`', '``', $table );

			$create = $wpdb->get_row( "SHOW CREATE TABLE `{$safe}`", ARRAY_N );

			if ( empty( $create[1] ) ) {
				$errors[] = 'ساختار جدول خوانده نشد: ' . $table;
				continue;
			}

			fwrite( $fh, "DROP TABLE IF EXISTS `{$safe}`;\n" . $create[1] . ";\n" );

			$offset = 0;
			$chunk  = 300;

			while ( true ) {
				$data = $wpdb->get_results( "SELECT * FROM `{$safe}` LIMIT {$chunk} OFFSET {$offset}", ARRAY_N );

				if ( empty( $data ) ) {
					break;
				}

				$columns = $wpdb->get_col_info( 'name' );
				$cols    = array_map( static function ( $col ) {
					return '`' . str_replace( '`', '``', $col ) . '`';
				}, $columns );

				$values = array();

				foreach ( $data as $row ) {
					$parts = array();
					foreach ( $row as $value ) {
						if ( null === $value ) {
							$parts[] = 'NULL';
						} else {
							$parts[] = "'" . esc_sql( (string) $value ) . "'";
						}
					}
					$values[] = '(' . implode( ',', $parts ) . ')';
				}

				$line = 'INSERT INTO `' . $safe . '` (' . implode( ',', $cols ) . ') VALUES ' . implode( ',', $values ) . ";\n";
				fwrite( $fh, $line );

				$rows  += count( $data );
				$offset += $chunk;

				if ( ftell( $fh ) > $limit || ( time() - $started ) > 120 ) {
					$errors[] = 'پشتیبان‌گیری به سقف حجم یا زمان رسید و ناقص است: ' . $table;
					break 2;
				}
			}
		}

		fwrite( $fh, "SET FOREIGN_KEY_CHECKS=1;\n" );
		fclose( $fh );

		// فشرده‌سازی در صورت وجود ZipArchive.
		if ( class_exists( 'ZipArchive' ) ) {
			$zip_path = preg_replace( '/\.sql$/', '.zip', $path );
			$zip      = new ZipArchive();

			if ( true === $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
				$zip->addFile( $path, 'backup.sql' );
				$zip->close();
				@unlink( $path );
				$name = basename( $zip_path );
				$path = $zip_path;
			}
		}

		$size = (int) @filesize( $path );

		SB_Activity::log( 'db_backup_created', 'backup', 0, 'پشتیبان پایگاه داده ساخته شد: ' . $name );

		return rest_ensure_response(
			array(
				'ok'      => empty( $errors ),
				'file'    => $name,
				'size'    => $size,
				'tables'  => count( (array) $tables ),
				'rows'    => $rows,
				'warnings'=> $errors,
				'message' => 'پشتیبان پایگاه داده ساخته شد (' . size_format( $size ) . ').',
			)
		);
	}

	/**
	 * کلید امضای لینک دانلود.
	 *
	 * @return string
	 */
	private static function download_secret() {
		$secret = get_option( 'saiteban_download_secret' );

		if ( ! $secret ) {
			$secret = SB_Crypto::random_hex( 32 );
			update_option( 'saiteban_download_secret', $secret, false );
		}

		return (string) $secret;
	}

	/**
	 * ساخت لینک دانلود امضاشده و کوتاه‌مدت برای پشتیبان.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function backup_link( $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه دانلود پشتیبان را ندارید.', 403 );
		}

		$path = self::backup_path( (string) $request->get_param( 'file' ) );

		if ( is_wp_error( $path ) ) {
			return SB_Auth::error( $path->get_error_code(), $path->get_error_message(), 404 );
		}

		$file = basename( $path );
		$exp  = time() + 600;
		$sig  = hash_hmac( 'sha256', $file . '|' . $exp, self::download_secret() );
		$url  = rest_url( SAITEBAN_REST_NS . '/backup/file' );
		$url  = add_query_arg(
			array(
				'file' => rawurlencode( $file ),
				'exp'  => $exp,
				'sig'  => $sig,
			),
			$url
		);

		return rest_ensure_response(
			array(
				'url'     => $url,
				'file'    => $file,
				'exp'     => $exp,
				'sig'     => $sig,
				'expires' => $exp,
			)
		);
	}

	/**
	 * ارسال فایل پشتیبان با لینک امضاشده (بدون احراز هویت دستگاه).
	 *
	 * @param WP_REST_Request $request درخواست.
	 */
	public static function serve_backup( $request ) {
		$file = basename( (string) $request->get_param( 'file' ) );
		$exp  = (int) $request->get_param( 'exp' );
		$sig  = (string) $request->get_param( 'sig' );

		if ( $exp < time() ) {
			status_header( 403 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo 'expired';
			exit;
		}

		$known = hash_hmac( 'sha256', $file . '|' . $exp, self::download_secret() );

		if ( ! hash_equals( $known, $sig ) ) {
			status_header( 403 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo 'forbidden';
			exit;
		}

		$path = self::backup_path( $file );

		if ( is_wp_error( $path ) ) {
			status_header( 404 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo 'not found';
			exit;
		}

		$ext  = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$mime = 'zip' === $ext ? 'application/zip' : 'application/sql';

		while ( ob_get_level() ) {
			ob_end_clean();
		}

		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Content-Disposition: attachment; filename="' . $file . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path );
		exit;
	}

	/**
	 * بازگردانی پایگاه داده از پشتیبان (فقط پشتیبان پایگاه داده).
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function restore_backup( $request ) {
		global $wpdb;

		if ( ! current_user_can( 'manage_options' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه بازگردانی پشتیبان را ندارید.', 403 );
		}

		if ( 'database' !== self::backup_type( basename( (string) $request->get_param( 'file' ) ) ) ) {
			return SB_Auth::error( 'sb_not_db', 'فقط پشتیبان پایگاه داده قابل بازگردانی است.', 400 );
		}

		$path = self::backup_path( (string) $request->get_param( 'file' ) );

		if ( is_wp_error( $path ) ) {
			return SB_Auth::error( $path->get_error_code(), $path->get_error_message(), 404 );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 );
		}

		$sql_path = $path;
		$temp     = '';

		if ( 'zip' === strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ) {
			if ( ! class_exists( 'ZipArchive' ) ) {
				return SB_Auth::error( 'sb_zip', 'پسوند Zip روی این هاست فعال نیست.', 500 );
			}

			$zip = new ZipArchive();

			if ( true !== $zip->open( $path ) ) {
				return SB_Auth::error( 'sb_zip_open', 'باز کردن فایل پشتیبان ممکن نشد.', 500 );
			}

			$index = false;
			for ( $i = 0; $i < $zip->numFiles; $i++ ) {
				$entry = $zip->getNameIndex( $i );
				if ( '.sql' === strtolower( substr( (string) $entry, -4 ) ) ) {
					$index = $i;
					break;
				}
			}

			if ( false === $index ) {
				$zip->close();
				return SB_Auth::error( 'sb_bad_backup', 'فایل SQL داخل بسته پشتیبان پیدا نشد.', 400 );
			}

			$temp = wp_tempnam( 'sb-restore.sql' );
			$data = $zip->getFromIndex( $index );
			$zip->close();

			if ( false === $data || false === file_put_contents( $temp, $data ) ) {
				return SB_Auth::error( 'sb_restore_read', 'خواندن فایل پشتیبان ممکن نشد.', 500 );
			}

			$sql_path = $temp;
		}

		$fh = @fopen( $sql_path, 'r' );

		if ( ! $fh ) {
			if ( $temp ) {
				@unlink( $temp );
			}
			return SB_Auth::error( 'sb_restore_read', 'خواندن فایل پشتیبان ممکن نشد.', 500 );
		}

		$done     = 0;
		$failed   = array();
		$buffer   = '';

		while ( ! feof( $fh ) ) {
			$line = fgets( $fh );

			if ( false === $line ) {
				break;
			}

			$trim = trim( $line );

			if ( '' === $trim || 0 === strpos( $trim, '--' ) ) {
				continue;
			}

			$buffer .= $line;

			if ( ';' !== substr( $trim, -1 ) ) {
				continue;
			}

			$statement = trim( $buffer );
			$buffer    = '';

			if ( '' === $statement ) {
				continue;
			}

			$result = $wpdb->query( $statement ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

			if ( false === $result ) {
				$failed[] = array(
					'error' => $wpdb->last_error,
					'query' => substr( $statement, 0, 120 ),
				);
			} else {
				$done++;
			}
		}

		fclose( $fh );

		if ( $temp ) {
			@unlink( $temp );
		}

		wp_cache_flush();

		SB_Activity::log( 'db_backup_restored', 'backup', 0, 'پایگاه داده بازگردانی شد: ' . basename( $path ) );

		return rest_ensure_response(
			array(
				'ok'         => empty( $failed ),
				'statements' => $done,
				'failed'     => array_slice( $failed, 0, 10 ),
				'message'    => empty( $failed )
					? 'پایگاه داده با موفقیت بازگردانی شد.'
					: 'بازگردانی انجام شد ولی ' . count( $failed ) . ' دستور خطا داد.',
			)
		);
	}

	/**
	 * حذف فایل پشتیبان.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_backup( $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه حذف پشتیبان را ندارید.', 403 );
		}

		$path = self::backup_path( (string) $request->get_param( 'file' ) );

		if ( is_wp_error( $path ) ) {
			return SB_Auth::error( $path->get_error_code(), $path->get_error_message(), 404 );
		}

		$name = basename( $path );

		if ( ! @unlink( $path ) ) {
			return SB_Auth::error( 'sb_delete_failed', 'حذف فایل پشتیبان ممکن نشد.', 500 );
		}

		SB_Activity::log( 'backup_deleted', 'backup', 0, 'پشتیبان حذف شد: ' . $name );

		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * به‌روزرسانی دسته‌ای افزونه‌ها، قالب‌ها و هسته.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function bulk_update( $request ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 );
		}

		$items = $request->get_param( 'items' );

		if ( ! is_array( $items ) ) {
			$items = array();
		}

		// حالت «همه»: فهرست بروزرسانی‌های فعلی را جمع کن.
		if ( filter_var( $request->get_param( 'all' ), FILTER_VALIDATE_BOOLEAN ) ) {
			wp_update_plugins();
			wp_update_themes();
			wp_version_check();

			$plugins_t = get_site_transient( 'update_plugins' );
			$themes_t  = get_site_transient( 'update_themes' );
			$core_t    = get_site_transient( 'update_core' );

			if ( $plugins_t && ! empty( $plugins_t->response ) ) {
				foreach ( array_keys( $plugins_t->response ) as $file ) {
					$items[] = array( 'kind' => 'plugin', 'slug' => $file );
				}
			}

			if ( $themes_t && ! empty( $themes_t->response ) ) {
				foreach ( array_keys( $themes_t->response ) as $stylesheet ) {
					$items[] = array( 'kind' => 'theme', 'slug' => $stylesheet );
				}
			}

			if ( $core_t && ! empty( $core_t->updates ) && 'upgrade' === $core_t->updates[0]->response ) {
				$items[] = array( 'kind' => 'core', 'slug' => 'core' );
			}

			foreach ( self::translation_updates() as $translation ) {
				$items[] = array( 'kind' => 'translation', 'slug' => $translation['id'] );
			}
		}

		if ( empty( $items ) ) {
			return SB_Auth::error( 'sb_no_updates', 'بروزرسانی‌ای برای انجام وجود ندارد.', 400 );
		}

		$results = array();

		foreach ( array_slice( $items, 0, 50 ) as $item ) {
			$kind = isset( $item['kind'] ) ? (string) $item['kind'] : '';
			$slug = isset( $item['slug'] ) ? (string) $item['slug'] : '';

			if ( ! in_array( $kind, array( 'plugin', 'theme', 'core', 'translation' ), true ) || '' === $slug ) {
				$results[] = array( 'kind' => $kind, 'slug' => $slug, 'ok' => false, 'message' => 'درخواست نامعتبر.' );
				continue;
			}

			$skin     = new Automatic_Upgrader_Skin();
			$messages = array();

			if ( 'translation' === $kind ) {
				if ( ! current_user_can( 'update_languages' ) && ! current_user_can( 'manage_options' ) ) {
					$results[] = array( 'kind' => $kind, 'slug' => $slug, 'ok' => false, 'message' => 'اجازه به‌روزرسانی ترجمه‌ها را ندارید.' );
					continue;
				}
				$translation = self::find_translation_update( $slug );
				if ( ! $translation ) {
					$results[] = array( 'kind' => $kind, 'slug' => $slug, 'ok' => false, 'message' => 'بسته ترجمه پیدا نشد.' );
					continue;
				}
				$result = self::run_translation_update( $translation, $messages );
				if ( true === $result ) {
					SB_Activity::log( 'update_applied', $kind, 0, sprintf( 'بروزرسانی ترجمه انجام شد: %s', $slug ) );
					$results[] = array( 'kind' => $kind, 'slug' => $slug, 'ok' => true, 'message' => 'به‌روزرسانی شد.' );
				} else {
					$results[] = array( 'kind' => $kind, 'slug' => $slug, 'ok' => false, 'message' => $result->get_error_message() );
				}
				continue;
			}

			if ( 'core' === $kind ) {
				if ( ! current_user_can( 'update_core' ) ) {
					$results[] = array( 'kind' => $kind, 'slug' => $slug, 'ok' => false, 'message' => 'اجازه به‌روزرسانی هسته را ندارید.' );
					continue;
				}
				$upgrader = new Core_Upgrader( $skin );
				$result   = $upgrader->upgrade( isset( $GLOBALS['wp_version'] ) ? $GLOBALS['wp_version'] : get_bloginfo( 'version' ) );
			} elseif ( 'plugin' === $kind ) {
				if ( ! current_user_can( 'update_plugins' ) ) {
					$results[] = array( 'kind' => $kind, 'slug' => $slug, 'ok' => false, 'message' => 'اجازه به‌روزرسانی افزونه را ندارید.' );
					continue;
				}
				$upgrader = new Plugin_Upgrader( $skin );
				$result   = $upgrader->upgrade( $slug );
			} else {
				if ( ! current_user_can( 'update_themes' ) ) {
					$results[] = array( 'kind' => $kind, 'slug' => $slug, 'ok' => false, 'message' => 'اجازه به‌روزرسانی قالب را ندارید.' );
					continue;
				}
				$upgrader = new Theme_Upgrader( $skin );
				$result   = $upgrader->upgrade( $slug );
			}

			if ( is_wp_error( $result ) ) {
				$results[] = array( 'kind' => $kind, 'slug' => $slug, 'ok' => false, 'message' => $result->get_error_message() );
			} elseif ( empty( $result ) || true !== $result ) {
				foreach ( (array) $skin->get_upgrade_messages() as $message ) {
					$messages[] = wp_strip_all_tags( (string) $message );
				}
				$results[] = array( 'kind' => $kind, 'slug' => $slug, 'ok' => false, 'message' => implode( ' ', array_slice( $messages, -2 ) ) ?: 'بروزرسانی ناموفق بود.' );
			} else {
				SB_Activity::log( 'update_applied', $kind, 0, sprintf( 'بروزرسانی %s انجام شد: %s', $kind, $slug ) );
				$results[] = array( 'kind' => $kind, 'slug' => $slug, 'ok' => true, 'message' => 'به‌روزرسانی شد.' );
			}
		}

		wp_update_plugins();
		wp_update_themes();
		wp_version_check();

		$done   = count( array_filter( $results, static function ( $row ) { return $row['ok']; } ) );
		$failed = count( $results ) - $done;

		return rest_ensure_response(
			array(
				'ok'      => $failed === 0,
				'results' => $results,
				'updated' => $done,
				'failed'  => $failed,
				'message' => $done . ' مورد به‌روزرسانی شد' . ( $failed ? ' و ' . $failed . ' ناموفق بود.' : '.' ),
			)
		);
	}

	/**
	 * پاک‌سازی کش.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response
	 */
	public static function clear_cache( $request ) {
		$target = (string) $request->get_param( 'target' );
		$target = in_array( $target, array( 'auto', 'object', 'page', 'all' ), true ) ? $target : 'all';
		$done   = array();

		if ( in_array( $target, array( 'object', 'all' ), true ) ) {
			wp_cache_flush();
			$done[] = 'کش آبجکت';
		}

		if ( in_array( $target, array( 'page', 'all', 'auto' ), true ) ) {
			if ( function_exists( 'rocket_clean_domain' ) ) {
				rocket_clean_domain();
				$done[] = 'WP Rocket';
			}

			if ( has_action( 'litespeed_purge_all' ) ) {
				do_action( 'litespeed_purge_all' );
				$done[] = 'LiteSpeed';
			}

			if ( function_exists( 'w3tc_flush_all' ) ) {
				w3tc_flush_all();
				$done[] = 'W3 Total Cache';
			}

			if ( function_exists( 'wp_cache_clear_cache' ) ) {
				wp_cache_clear_cache();
				$done[] = 'WP Super Cache';
			}

			if ( function_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
				autoptimizeCache::clearall();
				$done[] = 'Autoptimize';
			}

			if ( class_exists( '\Elementor\Plugin' ) ) {
				do_action( 'elementor/core/files/clear_cache' );
				$done[] = 'المنتور';
			}
		}

		if ( empty( $done ) ) {
			$done[] = 'کش آبجکت';
			wp_cache_flush();
		}

		SB_Activity::log( 'cache_cleared', 'cache', 0, 'پاک‌سازی کش: ' . implode( '، ', $done ) );

		return rest_ensure_response(
			array(
				'ok'      => true,
				'cleared' => $done,
			)
		);
	}

	/**
	 * حالت تعمیرات.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function maintenance( $request ) {
		$enable = filter_var( $request->get_param( 'enabled' ), FILTER_VALIDATE_BOOLEAN );
		$file   = ABSPATH . '.maintenance';

		if ( $enable ) {
			$content = "<?php\n\$upgrading = " . time() . ";\n";
			if ( false === @file_put_contents( $file, $content ) ) {
				return SB_Auth::error( 'sb_write_failed', 'ساخت فایل تعمیرات ممکن نشد (دسترسی نوشتن).', 500 );
			}
		} else {
			if ( file_exists( $file ) ) {
				@unlink( $file );
			}
		}

		SB_Activity::log( $enable ? 'maintenance_on' : 'maintenance_off', 'site', 0, $enable ? 'حالت تعمیرات روشن شد' : 'حالت تعمیرات خاموش شد' );

		return rest_ensure_response(
			array(
				'ok'          => true,
				'maintenance' => file_exists( $file ),
			)
		);
	}

	/**
	 * گزارش فعالیت.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response
	 */
	public static function activity( $request ) {
		$paging = SB_REST::pagination( $request, 30, 100 );
		$data   = SB_Activity::recent( $paging['page'], $paging['per_page'] );

		return rest_ensure_response( $data );
	}

	/**
	 * لاگ ورودها.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response
	 */
	public static function logins( $request ) {
		global $wpdb;

		$paging = SB_REST::pagination( $request, 30, 100 );
		$table  = SB_Install::table( 'logins' );

		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", $paging['per_page'], $paging['offset'] ),
			ARRAY_A
		);

		$total    = (int) $wpdb->get_var( "SELECT COUNT(id) FROM {$table}" );
		$failed   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(id) FROM {$table} WHERE success = 0 AND created_at > %s", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
		$blocked  = SB_Settings::blocked_ips();

		$items = array();
		foreach ( (array) $rows as $row ) {
			$items[] = array(
				'id'        => (int) $row['id'],
				'ip'        => $row['ip'],
				'username'  => $row['username'],
				'success'   => (int) $row['success'] === 1,
				'agent'     => $row['user_agent'],
				'date'      => $row['created_at'],
				'is_blocked' => in_array( $row['ip'], $blocked, true ),
			);
		}

		return rest_ensure_response(
			array(
				'items'         => $items,
				'total'         => $total,
				'failed_24h'    => $failed,
				'blocked_ips'   => $blocked,
				'pages'         => (int) ceil( $total / $paging['per_page'] ),
				'guard'         => SB_Settings::get( 'login_guard', array() ),
			)
		);
	}

	/**
	 * مسدود/آزاد کردن IP.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function block_ip( $request ) {
		$ip    = trim( (string) $request->get_param( 'ip' ) );
		$block = filter_var( $request->get_param( 'block' ), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );

		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return SB_Auth::error( 'sb_bad_ip', 'آدرس IP معتبر نیست.', 400 );
		}

		$ips = SB_Settings::set_blocked_ip( $ip, null === $block ? true : $block );

		SB_Activity::log( 'ip_' . ( $block ? 'blocked' : 'unblocked' ), 'ip', 0, 'تغییر وضعیت IP: ' . $ip );

		return rest_ensure_response( array( 'ok' => true, 'blocked_ips' => $ips ) );
	}
}
