<?php
/**
 * مدیریت افزونه‌ها از اپ.
 *
 * @package Siteban
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * نصب، فعال‌سازی، غیرفعال‌سازی و حذف افزونه.
 */
class SB_Plugins {

	/**
	 * فایل خود افزونه (قابل حذف نیست).
	 */
	const SELF_BASENAME = 'saiteban/saiteban.php';

	/**
	 * اعتبارسنجی نام فایل افزونه.
	 *
	 * @param string $file نام فایل.
	 * @return string فایل معتبر یا رشته خالی.
	 */
	private static function valid_file( $file ) {
		$file = (string) $file;
		$file = str_replace( '\\', '/', $file );

		if ( preg_match( '#^[A-Za-z0-9._\-]+(/[A-Za-z0-9._\-]+)?\.php$#', $file ) ) {
			return $file;
		}

		return '';
	}

	/**
	 * بارگذاری توابع لازم وردپرس.
	 */
	private static function load() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';
	}

	/**
	 * لیست افزونه‌های نصب‌شده.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response
	 */
	public static function index( $request ) {
		self::load();
		wp_update_plugins();

		$all     = get_plugins();
		$updates = get_site_transient( 'update_plugins' );
		$update  = ( $updates && ! empty( $updates->response ) ) ? $updates->response : array();

		$search = strtolower( trim( (string) $request->get_param( 'search' ) ) );
		$only   = (string) $request->get_param( 'filter' );

		$items = array();
		$counts = array( 'total' => 0, 'active' => 0, 'inactive' => 0, 'updates' => 0 );

		foreach ( $all as $file => $data ) {
			$is_active = is_plugin_active( $file );
			$has_update = isset( $update[ $file ] );

			$counts['total']++;
			$counts[ $is_active ? 'active' : 'inactive' ]++;
			if ( $has_update ) {
				$counts['updates']++;
			}

			$item = array(
				'file'        => $file,
				'slug'        => dirname( $file ) === '.' ? basename( $file, '.php' ) : dirname( $file ),
				'name'        => $data['Name'],
				'version'     => $data['Version'],
				'author'      => wp_strip_all_tags( $data['Author'] ),
				'description' => wp_strip_all_tags( $data['Description'] ),
				'active'      => (bool) $is_active,
				'is_self'     => self::SELF_BASENAME === $file,
				'update'      => $has_update ? (string) $update[ $file ]->new_version : '',
				'requires_php'=> isset( $data['RequiresPHP'] ) ? $data['RequiresPHP'] : '',
				'requires_wp' => isset( $data['RequiresWP'] ) ? $data['RequiresWP'] : '',
			);

			if ( 'active' === $only && ! $is_active ) {
				continue;
			}
			if ( 'inactive' === $only && $is_active ) {
				continue;
			}
			if ( 'updates' === $only && ! $has_update ) {
				continue;
			}

			if ( '' !== $search ) {
				$haystack = strtolower( $item['name'] . ' ' . $item['slug'] . ' ' . $item['description'] );
				if ( false === strpos( $haystack, $search ) ) {
					continue;
				}
			}

			$items[] = $item;
		}

		// فعال‌ها اول.
		usort(
			$items,
			static function ( $a, $b ) {
				if ( $a['active'] === $b['active'] ) {
					return strcasecmp( $a['name'], $b['name'] );
				}
				return $a['active'] ? -1 : 1;
			}
		);

		return rest_ensure_response(
			array(
				'items'      => $items,
				'total'      => $counts['total'],
				'active'     => $counts['active'],
				'inactive'   => $counts['inactive'],
				'updates'    => $counts['updates'],
				'counts'     => $counts,
				'can_install'=> current_user_can( 'install_plugins' ),
				'can_delete' => current_user_can( 'delete_plugins' ),
				'can_update' => current_user_can( 'update_plugins' ),
			)
		);
	}

	/**
	 * فعال‌سازی.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function activate( $request ) {
		self::load();

		$file = self::valid_file( (string) $request->get_param( 'file' ) );

		if ( '' === $file || ! file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
			return SB_Auth::error( 'sb_not_found', 'افزونه پیدا نشد.', 404 );
		}

		if ( ! current_user_can( 'activate_plugins' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه فعال‌سازی افزونه را ندارید.', 403 );
		}

		$result = activate_plugin( $file, '', false, true );

		if ( is_wp_error( $result ) ) {
			return SB_Auth::error( 'sb_activate_failed', $result->get_error_message(), 400 );
		}

		SB_Activity::log( 'plugin_activated', 'plugin', 0, 'افزونه فعال شد: ' . $file );

		return rest_ensure_response( array( 'ok' => true, 'active' => true ) );
	}

	/**
	 * غیرفعال‌سازی.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function deactivate( $request ) {
		self::load();

		$file = self::valid_file( (string) $request->get_param( 'file' ) );

		if ( '' === $file || ! file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
			return SB_Auth::error( 'sb_not_found', 'افزونه پیدا نشد.', 404 );
		}

		if ( self::SELF_BASENAME === $file ) {
			return SB_Auth::error( 'sb_self_plugin', 'افزونه سایت‌بان را از داخل خودش نمی‌توانید غیرفعال کنید.', 400 );
		}

		if ( ! current_user_can( 'activate_plugins' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه غیرفعال‌سازی افزونه را ندارید.', 403 );
		}

		deactivate_plugins( array( $file ), true );

		SB_Activity::log( 'plugin_deactivated', 'plugin', 0, 'افزونه غیرفعال شد: ' . $file );

		return rest_ensure_response( array( 'ok' => true, 'active' => false ) );
	}

	/**
	 * حذف افزونه (فقط غیرفعال).
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function destroy( $request ) {
		self::load();

		$file = self::valid_file( (string) $request->get_param( 'file' ) );

		if ( '' === $file || ! file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
			return SB_Auth::error( 'sb_not_found', 'افزونه پیدا نشد.', 404 );
		}

		if ( self::SELF_BASENAME === $file ) {
			return SB_Auth::error( 'sb_self_plugin', 'افزونه سایت‌بان را از داخل خودش نمی‌توانید حذف کنید.', 400 );
		}

		if ( is_plugin_active( $file ) ) {
			return SB_Auth::error( 'sb_plugin_active', 'اول افزونه را غیرفعال کنید، بعد حذف.', 400 );
		}

		if ( ! current_user_can( 'delete_plugins' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه حذف افزونه را ندارید.', 403 );
		}

		$result = delete_plugins( array( $file ) );

		if ( is_wp_error( $result ) ) {
			return SB_Auth::error( 'sb_delete_failed', $result->get_error_message(), 400 );
		}

		SB_Activity::log( 'plugin_deleted', 'plugin', 0, 'افزونه حذف شد: ' . $file );

		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * فهرست دسته‌بندی‌های محبوب مخزن وردپرس.
	 *
	 * @return array
	 */
	public static function categories() {
		return array(
			array( 'slug' => 'woocommerce', 'label' => 'ووکامرس و فروشگاه' ),
			array( 'slug' => 'ecommerce', 'label' => 'فروشگاهی' ),
			array( 'slug' => 'seo', 'label' => 'سئو' ),
			array( 'slug' => 'security', 'label' => 'امنیت' ),
			array( 'slug' => 'cache', 'label' => 'کش و سرعت' ),
			array( 'slug' => 'performance', 'label' => 'بهینه‌سازی' ),
			array( 'slug' => 'backup', 'label' => 'پشتیبان‌گیری' ),
			array( 'slug' => 'contact-form', 'label' => 'فرم تماس' ),
			array( 'slug' => 'forms', 'label' => 'فرم‌ها' ),
			array( 'slug' => 'gallery', 'label' => 'گالری و تصویر' ),
			array( 'slug' => 'slider', 'label' => 'اسلایدر' ),
			array( 'slug' => 'analytics', 'label' => 'آمار و تحلیل' ),
			array( 'slug' => 'social-media', 'label' => 'شبکه‌های اجتماعی' ),
			array( 'slug' => 'editor', 'label' => 'ویرایشگر' ),
			array( 'slug' => 'page-builder', 'label' => 'صفحه‌ساز' ),
			array( 'slug' => 'multilingual', 'label' => 'چندزبانه' ),
			array( 'slug' => 'translation', 'label' => 'ترجمه' ),
			array( 'slug' => 'email', 'label' => 'ایمیل و خبرنامه' ),
			array( 'slug' => 'marketing', 'label' => 'بازاریابی' ),
			array( 'slug' => 'payment', 'label' => 'پرداخت' ),
			array( 'slug' => 'shipping', 'label' => 'ارسال' ),
			array( 'slug' => 'menu', 'label' => 'منو' ),
			array( 'slug' => 'widget', 'label' => 'ویجت' ),
			array( 'slug' => 'accessibility', 'label' => 'دسترس‌پذیری' ),
		);
	}

	/**
	 * تب‌های مخزن.
	 *
	 * @return array
	 */
	public static function tabs() {
		return array(
			array( 'slug' => 'popular', 'label' => 'محبوب‌ترین' ),
			array( 'slug' => 'new', 'label' => 'تازه‌ترین' ),
			array( 'slug' => 'recommended', 'label' => 'پیشنهادی' ),
			array( 'slug' => 'featured', 'label' => 'ویژه' ),
			array( 'slug' => 'favorites', 'label' => 'محبوب وردپرس' ),
			array( 'slug' => 'search', 'label' => 'جست‌وجو' ),
		);
	}

	/**
	 * جست‌وجو و مرور مخزن وردپرس.
	 *
	 * پشتیبانی از تب‌ها (محبوب، تازه، پیشنهادی، ویژه، محبوب وردپرس)،
	 * دسته‌بندی‌ها، صفحه‌بندی و جست‌وجوی متنی؛ مثل بخش افزونه‌های خود وردپرس.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function search( $request ) {
		self::load();
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

		$query    = sanitize_text_field( (string) $request->get_param( 'q' ) );
		$tab      = sanitize_key( (string) $request->get_param( 'tab' ) );
		$category = sanitize_key( (string) $request->get_param( 'category' ) );
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = (int) $request->get_param( 'per_page' );
		$per_page = $per_page > 0 ? min( 48, max( 6, $per_page ) ) : 24;

		$allowed_tabs = array( 'popular', 'new', 'recommended', 'featured', 'favorites', 'search' );

		if ( '' === $tab || ! in_array( $tab, $allowed_tabs, true ) ) {
			$tab = '' !== $query ? 'search' : 'popular';
		}

		$base = array(
			'tabs'       => self::tabs(),
			'categories' => self::categories(),
			'tab'        => $tab,
			'page'       => $page,
			'per_page'   => $per_page,
		);

		if ( 'search' === $tab && strlen( $query ) < 2 ) {
			return rest_ensure_response(
				array_merge(
					$base,
					array( 'items' => array(), 'total' => 0, 'pages' => 0, 'has_more' => false )
				)
			);
		}

		$args = array(
			'per_page' => $per_page,
			'page'     => $page,
			'fields'   => array(
				'short_description' => true,
				'icons'             => true,
				'banners'           => true,
				'active_installs'   => true,
				'rating'            => true,
				'num_ratings'       => true,
				'tested'            => true,
				'requires'          => true,
				'requires_php'      => true,
				'last_updated'      => true,
			),
		);

		if ( 'search' === $tab ) {
			$args['search'] = $query;
		} else {
			$args['browse'] = $tab;

			if ( 'favorites' === $tab ) {
				$args['user'] = 'wordpressdotorg';
			}
		}

		if ( '' !== $category ) {
			$args['tag'] = $category;
		}

		$api = plugins_api( 'query_plugins', $args );

		if ( is_wp_error( $api ) ) {
			return SB_Auth::error( 'sb_catalog_unavailable', 'دسترسی به مخزن وردپرس ممکن نشد: ' . $api->get_error_message(), 400 );
		}

		$installed = get_plugins();
		$slugs     = array();

		foreach ( array_keys( $installed ) as $file ) {
			$slugs[] = dirname( $file ) === '.' ? basename( $file, '.php' ) : dirname( $file );
		}

		$updates = get_site_transient( 'update_plugins' );
		$has_up  = ( $updates && ! empty( $updates->response ) ) ? array_keys( (array) $updates->response ) : array();

		$active = array_flip( (array) get_option( 'active_plugins', array() ) );

		$items = array();

		foreach ( (array) $api->plugins as $plugin ) {
			$slug = isset( $plugin->slug ) ? (string) $plugin->slug : '';

			if ( '' === $slug ) {
				continue;
			}

			$installed_file = '';

			foreach ( array_keys( $installed ) as $file ) {
				$dir = dirname( $file ) === '.' ? basename( $file, '.php' ) : dirname( $file );
				if ( $dir === $slug ) {
					$installed_file = $file;
					break;
				}
			}

			$items[] = array(
				'slug'         => $slug,
				'name'         => wp_strip_all_tags( (string) $plugin->name ),
				'author'       => isset( $plugin->author ) ? wp_strip_all_tags( $plugin->author ) : '',
				'description'  => wp_strip_all_tags( isset( $plugin->short_description ) ? $plugin->short_description : '' ),
				'rating'       => isset( $plugin->rating ) ? (int) $plugin->rating : 0,
				'num_ratings'  => isset( $plugin->num_ratings ) ? (int) $plugin->num_ratings : 0,
				'installs'     => isset( $plugin->active_installs ) ? (int) $plugin->active_installs : 0,
				'icon'         => isset( $plugin->icons['2x'] ) ? esc_url_raw( (string) $plugin->icons['2x'] ) : ( isset( $plugin->icons['1x'] ) ? esc_url_raw( (string) $plugin->icons['1x'] ) : ( isset( $plugin->icons['svg'] ) ? esc_url_raw( (string) $plugin->icons['svg'] ) : '' ) ),
				'banner'       => isset( $plugin->banners['low'] ) ? esc_url_raw( (string) $plugin->banners['low'] ) : ( isset( $plugin->banners['high'] ) ? esc_url_raw( (string) $plugin->banners['high'] ) : '' ),
				'tested'       => isset( $plugin->tested ) ? (string) $plugin->tested : '',
				'requires'     => isset( $plugin->requires ) ? (string) $plugin->requires : '',
				'requires_php' => isset( $plugin->requires_php ) ? (string) $plugin->requires_php : '',
				'last_updated' => isset( $plugin->last_updated ) ? (string) $plugin->last_updated : '',
				'installed'    => '' !== $installed_file,
				'active'       => '' !== $installed_file && isset( $active[ $installed_file ] ),
				'file'         => $installed_file,
				'has_update'   => '' !== $installed_file && in_array( $installed_file, $has_up, true ),
			);
		}

		$total = isset( $api->total ) ? (int) $api->total : count( $items );
		$pages = isset( $api->pages ) ? (int) $api->pages : ( $total > 0 ? (int) ceil( $total / $per_page ) : 0 );

		return rest_ensure_response(
			array_merge(
				$base,
				array(
					'items'    => $items,
					'total'    => $total,
					'pages'    => $pages,
					'has_more' => $page < $pages,
				)
			)
		);
	}

	/**
	 * نصب از مخزن وردپرس.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function install( $request ) {
		self::load();

		if ( ! current_user_can( 'install_plugins' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه نصب افزونه را ندارید.', 403 );
		}

		$slug     = strtolower( (string) $request->get_param( 'slug' ) );
		$activate = filter_var( $request->get_param( 'activate' ), FILTER_VALIDATE_BOOLEAN );

		$result = self::install_from_repo( $slug, $activate );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * نصب یک افزونه از مخزن وردپرس (قابل استفاده در بخش‌های دیگر مثل فرم تماس).
	 *
	 * @param string $slug     نامک افزونه.
	 * @param bool   $activate فعال‌سازی بعد از نصب.
	 * @return array|WP_Error
	 */
	public static function install_from_repo( $slug, $activate = false ) {
		self::load();
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

		$slug = strtolower( (string) $slug );

		if ( ! preg_match( '/^[a-z0-9][a-z0-9-]{1,70}$/', $slug ) ) {
			return SB_Auth::error( 'sb_bad_slug', 'نامک افزونه معتبر نیست.', 400 );
		}

		$source = self::download_url( $slug );

		if ( is_wp_error( $source ) ) {
			return $source;
		}

		$skin     = new Automatic_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );
		$result   = $upgrader->install( $source );

		if ( is_wp_error( $result ) ) {
			return SB_Auth::error( 'sb_install_failed', $result->get_error_message(), 500 );
		}

		if ( true !== $result ) {
			$messages = $skin->get_upgrade_messages();
			return SB_Auth::error( 'sb_install_failed', implode( ' ', array_map( 'wp_strip_all_tags', (array) $messages ) ) ?: 'نصب انجام نشد.', 500 );
		}

		$file    = (string) $upgrader->plugin_info();
		$message = 'افزونه نصب شد.';

		if ( $activate && $file ) {
			$activated = activate_plugin( $file, '', false, true );
			if ( is_wp_error( $activated ) ) {
				$message = 'نصب شد ولی فعال‌سازی ناموفق بود: ' . $activated->get_error_message();
			} else {
				$message = 'نصب و فعال شد.';
			}
		}

		SB_Activity::log( 'plugin_installed', 'plugin', 0, 'افزونه نصب شد: ' . $slug );

		return array(
			'ok'      => true,
			'file'    => $file,
			'active'  => $file ? is_plugin_active( $file ) : false,
			'message' => $message,
		);
	}

	/**
	 * نصب از فایل zip.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function upload( $request ) {
		self::load();
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		if ( ! current_user_can( 'install_plugins' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه نصب افزونه را ندارید.', 403 );
		}

		$files = $request->get_file_params();

		if ( empty( $files['file'] ) || ! empty( $files['file']['error'] ) ) {
			return SB_Auth::error( 'sb_no_file', 'فایل zip ارسال نشده است.', 400 );
		}

		$name = isset( $files['file']['name'] ) ? (string) $files['file']['name'] : '';

		if ( '.zip' !== strtolower( substr( $name, -4 ) ) ) {
			return SB_Auth::error( 'sb_bad_type', 'فقط فایل zip مجاز است.', 400 );
		}

		$max_mb = max( 1, (int) SB_Settings::get( 'max_upload_mb', 16 ) );
		if ( $files['file']['size'] > $max_mb * 4 * MB_IN_BYTES ) {
			return SB_Auth::error( 'sb_too_large', 'حجم فایل بیشتر از حد مجاز است.', 400 );
		}

		$overrides = array(
			'test_form' => false,
			'test_type' => false,
			'mimes'     => array( 'zip' => 'application/zip' ),
		);

		$uploaded = wp_handle_upload( $files['file'], $overrides );

		if ( isset( $uploaded['error'] ) ) {
			return SB_Auth::error( 'sb_upload_failed', $uploaded['error'], 400 );
		}

		$skin     = new Automatic_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );
		$result   = $upgrader->install( $uploaded['file'] );

		if ( ! empty( $uploaded['file'] ) && file_exists( $uploaded['file'] ) ) {
			@unlink( $uploaded['file'] );
		}

		if ( is_wp_error( $result ) ) {
			return SB_Auth::error( 'sb_install_failed', $result->get_error_message(), 500 );
		}

		if ( true !== $result ) {
			return SB_Auth::error( 'sb_install_failed', 'فایل نصب نشد؛ ساختار zip را بررسی کنید.', 500 );
		}

		$file = (string) $upgrader->plugin_info();

		SB_Activity::log( 'plugin_uploaded', 'plugin', 0, 'افزونه از فایل نصب شد: ' . $name );

		return rest_ensure_response(
			array(
				'ok'      => true,
				'file'    => $file,
				'message' => 'افزونه نصب شد.',
			)
		);
	}

	/**
	 * فهرست فایل‌های افزونه از پارامترهای درخواست (تکی یا دسته‌ای).
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return string[]
	 */
	private static function files_param( $request ) {
		$raw = $request->get_param( 'files' );

		if ( is_string( $raw ) ) {
			$raw = array_values( array_filter( array_map( 'trim', explode( ',', $raw ) ) ) );
		}

		if ( ! is_array( $raw ) || empty( $raw ) ) {
			$raw = array( $request->get_param( 'file' ) );
		}

		$files = array();

		foreach ( $raw as $file ) {
			$valid = self::valid_file( (string) $file );
			if ( '' !== $valid && ! in_array( $valid, $files, true ) ) {
				$files[] = $valid;
			}
		}

		return $files;
	}

	/**
	 * به‌روزرسانی یک یا چند افزونه.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update( $request ) {
		self::load();
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		if ( ! current_user_can( 'update_plugins' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه به‌روزرسانی افزونه را ندارید.', 403 );
		}

		$files = self::files_param( $request );

		if ( empty( $files ) ) {
			return SB_Auth::error( 'sb_no_files', 'افزونه‌ای انتخاب نشده است.', 400 );
		}

		// فهرست بروزرسانی‌های موجود را تازه کن.
		wp_update_plugins();
		$transient = get_site_transient( 'update_plugins' );
		$available = ( $transient && ! empty( $transient->response ) ) ? $transient->response : array();

		$results = array();

		foreach ( $files as $file ) {
			if ( ! file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
				$results[] = array( 'file' => $file, 'ok' => false, 'message' => 'افزونه پیدا نشد.' );
				continue;
			}

			if ( ! isset( $available[ $file ] ) ) {
				$results[] = array( 'file' => $file, 'ok' => false, 'message' => 'نسخه جدیدی برای این افزونه نیست.' );
				continue;
			}

			$skin     = new Automatic_Upgrader_Skin();
			$upgrader = new Plugin_Upgrader( $skin );
			$result   = $upgrader->upgrade( $file );

			if ( is_wp_error( $result ) ) {
				$results[] = array( 'file' => $file, 'ok' => false, 'message' => $result->get_error_message() );
			} elseif ( true !== $result ) {
				$messages  = $skin->get_upgrade_messages();
				$text      = trim( implode( ' ', array_map( 'wp_strip_all_tags', (array) $messages ) ) );
				$results[] = array( 'file' => $file, 'ok' => false, 'message' => $text ? $text : 'به‌روزرسانی انجام نشد.' );
			} else {
				SB_Activity::log( 'plugin_updated', 'plugin', 0, 'افزونه به‌روزرسانی شد: ' . $file );
				$results[] = array( 'file' => $file, 'ok' => true, 'message' => 'به‌روزرسانی شد.' );
			}
		}

		wp_clean_plugins_cache( false );
		wp_update_plugins();

		$done    = count( array_filter( $results, static function ( $row ) { return $row['ok']; } ) );
		$failed  = count( $results ) - $done;

		return rest_ensure_response(
			array(
				'ok'      => $failed === 0,
				'results' => $results,
				'updated' => $done,
				'failed'  => $failed,
				'message' => $done . ' افزونه به‌روزرسانی شد' . ( $failed ? ' و ' . $failed . ' ناموفق بود.' : '.' ),
			)
		);
	}

	/**
	 * عملیات دسته‌ای: فعال‌سازی، غیرفعال‌سازی یا حذف.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function bulk( $request ) {
		self::load();

		$action = (string) $request->get_param( 'action' );
		$files  = self::files_param( $request );

		if ( ! in_array( $action, array( 'activate', 'deactivate', 'delete' ), true ) ) {
			return SB_Auth::error( 'sb_bad_action', 'عملیات نامعتبر است.', 400 );
		}

		if ( empty( $files ) ) {
			return SB_Auth::error( 'sb_no_files', 'افزونه‌ای انتخاب نشده است.', 400 );
		}

		$results = array();

		foreach ( $files as $file ) {
			if ( ! file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
				$results[] = array( 'file' => $file, 'ok' => false, 'message' => 'افزونه پیدا نشد.' );
				continue;
			}

			if ( self::SELF_BASENAME === $file && 'activate' !== $action ) {
				$results[] = array( 'file' => $file, 'ok' => false, 'message' => 'افزونه سایت‌بان را نمی‌توان از داخل خودش غیرفعال یا حذف کرد.' );
				continue;
			}

			if ( 'activate' === $action ) {
				if ( ! current_user_can( 'activate_plugins' ) ) {
					$results[] = array( 'file' => $file, 'ok' => false, 'message' => 'اجازه فعال‌سازی ندارید.' );
					continue;
				}
				$result = activate_plugin( $file, '', false, true );
				if ( is_wp_error( $result ) ) {
					$results[] = array( 'file' => $file, 'ok' => false, 'message' => $result->get_error_message() );
				} else {
					$results[] = array( 'file' => $file, 'ok' => true, 'message' => 'فعال شد.' );
				}
			} elseif ( 'deactivate' === $action ) {
				if ( ! current_user_can( 'activate_plugins' ) ) {
					$results[] = array( 'file' => $file, 'ok' => false, 'message' => 'اجازه غیرفعال‌سازی ندارید.' );
					continue;
				}
				deactivate_plugins( array( $file ), true );
				$results[] = array( 'file' => $file, 'ok' => true, 'message' => 'غیرفعال شد.' );
			} else {
				if ( is_plugin_active( $file ) ) {
					$results[] = array( 'file' => $file, 'ok' => false, 'message' => 'اول افزونه را غیرفعال کنید، بعد حذف.' );
					continue;
				}
				if ( ! current_user_can( 'delete_plugins' ) ) {
					$results[] = array( 'file' => $file, 'ok' => false, 'message' => 'اجازه حذف ندارید.' );
					continue;
				}
				$result = delete_plugins( array( $file ) );
				if ( is_wp_error( $result ) ) {
					$results[] = array( 'file' => $file, 'ok' => false, 'message' => $result->get_error_message() );
				} else {
					$results[] = array( 'file' => $file, 'ok' => true, 'message' => 'حذف شد.' );
				}
			}
		}

		$done   = count( array_filter( $results, static function ( $row ) { return $row['ok']; } ) );
		$failed = count( $results ) - $done;

		SB_Activity::log( 'plugin_bulk', 'plugin', 0, 'عملیات دسته‌ای افزونه‌ها: ' . $action . ' (' . $done . ' موفق، ' . $failed . ' ناموفق)' );

		return rest_ensure_response(
			array(
				'ok'      => $failed === 0,
				'results' => $results,
				'done'    => $done,
				'failed'  => $failed,
				'message' => $done . ' مورد انجام شد' . ( $failed ? ' و ' . $failed . ' ناموفق بود.' : '.' ),
			)
		);
	}

	/**
	 * جزئیات یک افزونه نصب‌شده از مخزن (توضیح، تغییرات، نسخه‌ها).
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function details( $request ) {
		self::load();
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

		$file = self::valid_file( (string) $request->get_param( 'file' ) );
		$slug = strtolower( (string) $request->get_param( 'slug' ) );

		if ( '' === $file && '' === $slug ) {
			return SB_Auth::error( 'sb_not_found', 'افزونه مشخص نشده است.', 400 );
		}

		if ( '' === $slug && '' !== $file ) {
			$slug = dirname( $file ) === '.' ? basename( $file, '.php' ) : dirname( $file );
		}

		if ( ! preg_match( '/^[a-z0-9][a-z0-9-]{0,70}$/', $slug ) ) {
			return SB_Auth::error( 'sb_bad_slug', 'نامک افزونه معتبر نیست.', 400 );
		}

		$info = plugins_api(
			'plugin_information',
			array(
				'slug'   => $slug,
				'fields' => array(
					'sections'        => true,
					'short_description' => true,
					'description'     => true,
					'icons'           => true,
					'banners'         => true,
					'active_installs' => true,
					'versions'        => true,
					'requires'        => true,
					'requires_php'    => true,
					'rating'          => true,
				),
			)
		);

		if ( is_wp_error( $info ) ) {
			return SB_Auth::error( 'sb_catalog_unavailable', 'اطلاعات افزونه از مخزن وردپرس خوانده نشد: ' . $info->get_error_message(), 400 );
		}

		$sections = array();

		if ( isset( $info->sections ) && is_array( $info->sections ) ) {
			foreach ( $info->sections as $key => $value ) {
				$sections[ $key ] = wp_kses_post( wpautop( (string) $value ) );
			}
		}

		$update = get_site_transient( 'update_plugins' );
		$has_update = ( $update && ! empty( $update->response ) && '' !== $file && isset( $update->response[ $file ] ) );

		return rest_ensure_response(
			array(
				'slug'           => $slug,
				'file'           => $file,
				'name'           => isset( $info->name ) ? wp_strip_all_tags( $info->name ) : $slug,
				'author'         => isset( $info->author ) ? wp_strip_all_tags( $info->author ) : '',
				'homepage'       => isset( $info->homepage ) ? esc_url_raw( (string) $info->homepage ) : '',
				'version'        => isset( $info->version ) ? (string) $info->version : '',
				'installed'      => isset( $info->installed ) ? (string) $info->installed : '',
				'new_version'    => $has_update ? (string) $update->response[ $file ]->new_version : '',
				'requires'       => isset( $info->requires ) ? (string) $info->requires : '',
				'requires_php'   => isset( $info->requires_php ) ? (string) $info->requires_php : '',
				'tested'         => isset( $info->tested ) ? (string) $info->tested : '',
				'last_updated'   => isset( $info->last_updated ) ? (string) $info->last_updated : '',
				'rating'         => isset( $info->rating ) ? (float) $info->rating : 0,
				'num_ratings'    => isset( $info->num_ratings ) ? (int) $info->num_ratings : 0,
				'active_installs'=> isset( $info->active_installs ) ? (int) $info->active_installs : 0,
				'icon'           => isset( $info->icons['1x'] ) ? esc_url_raw( (string) $info->icons['1x'] ) : '',
				'banner'         => isset( $info->banners['low'] ) ? esc_url_raw( (string) $info->banners['low'] ) : ( isset( $info->banners['high'] ) ? esc_url_raw( (string) $info->banners['high'] ) : '' ),
				'sections'       => $sections,
			)
		);
	}

	/**
	 * دریافت لینک دانلود افزونه از مخزن.
	 *
	 * @param string $slug نامک.
	 * @return string|WP_Error
	 */
	private static function download_url( $slug ) {
		$info = plugins_api( 'plugin_information', array( 'slug' => $slug, 'fields' => array( 'sections' => false ) ) );

		if ( ! is_wp_error( $info ) && ! empty( $info->download_link ) ) {
			return (string) $info->download_link;
		}

		// جایگزین: آدرس مستقیم مخزن.
		$url = 'https://downloads.wordpress.org/plugin/' . $slug . '.zip';

		$probe = wp_remote_head( $url, array( 'timeout' => 10 ) );

		if ( is_wp_error( $probe ) ) {
			return SB_Auth::error( 'sb_catalog_unavailable', 'دسترسی به مخزن وردپرس ممکن نشد.', 400 );
		}

		$code = (int) wp_remote_retrieve_response_code( $probe );

		if ( $code < 200 || $code >= 400 ) {
			return SB_Auth::error( 'sb_not_found', 'افزونه‌ای با این نامک در مخزن وردپرس پیدا نشد.', 404 );
		}

		return $url;
	}
}
