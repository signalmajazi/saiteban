<?php
/**
 * نمای کلی سایت، قالب‌ها، تنظیمات عمومی و لاگ خطا.
 *
 * @package Siteban
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * کنترلر سایت.
 */
class SB_Site {

	/**
	 * نمای کلی سایت.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response
	 */
	public static function overview( $request ) {
		global $wpdb;

		$counts = array(
			'posts'    => (int) wp_count_posts( 'post' )->publish,
			'pages'    => (int) wp_count_posts( 'page' )->publish,
			'drafts'   => (int) wp_count_posts( 'post' )->draft + (int) wp_count_posts( 'page' )->draft,
			'media'    => (int) $wpdb->get_var( "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'attachment'" ),
			'users'    => (int) count_users()['total_users'],
			'comments' => (int) wp_count_comments()->approved,
		);

		if ( class_exists( 'WooCommerce' ) ) {
			$counts['products'] = (int) $wpdb->get_var( "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish'" );
		}

		$theme     = wp_get_theme();
		$parent    = $theme->parent();
		$uploads   = wp_upload_dir();
		$debug_log = WP_CONTENT_DIR . '/debug.log';
		$is_admin  = current_user_can( 'manage_options' );

		return rest_ensure_response(
			array(
				'site'      => SB_REST::site_info(),
				'counts'    => $counts,
				'theme'     => array(
					'name'    => $theme->get( 'Name' ),
					'version' => $theme->get( 'Version' ),
					'author'  => wp_strip_all_tags( $theme->get( 'Author' ) ),
					'stylesheet' => get_stylesheet(),
					'template'   => get_template(),
					'parent'     => $parent ? $parent->get( 'Name' ) : '',
					'screenshot' => $theme->get_screenshot(),
					'updates'    => self::theme_updates(),
				),
				'env'       => array(
					'wp'         => get_bloginfo( 'version' ),
					'php'        => PHP_VERSION,
					'memory'     => ini_get( 'memory_limit' ),
					'upload_max' => ini_get( 'upload_max_filesize' ),
					'post_max'   => ini_get( 'post_max_size' ),
					'max_exec'   => ini_get( 'max_execution_time' ),
					'server'     => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '',
					'https'      => is_ssl(),
					'multisite'  => is_multisite(),
					// مسیرهای سرور و فایل لاگ فقط برای مدیر.
					'uploads_dir'=> $is_admin ? $uploads['basedir'] : '',
					'debug_log'  => $is_admin && file_exists( $debug_log ) && is_readable( $debug_log ) ? $debug_log : '',
					'has_debug_log' => file_exists( $debug_log ) && is_readable( $debug_log ),
				),
				'settings'  => self::settings_data(),
			)
		);
	}

	/**
	 * لیست قالب‌های نصب‌شده.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response
	 */
	public static function themes( $request ) {
		$themes   = wp_get_themes();
		$active   = get_stylesheet();
		$updates  = get_site_transient( 'update_themes' );
		$response = ( $updates && ! empty( $updates->response ) ) ? $updates->response : array();

		$items = array();

		foreach ( $themes as $stylesheet => $theme ) {
			$parent = $theme->parent();

			$items[] = array(
				'stylesheet'  => $stylesheet,
				'name'        => $theme->get( 'Name' ),
				'version'     => $theme->get( 'Version' ),
				'author'      => wp_strip_all_tags( $theme->get( 'Author' ) ),
				'description' => wp_strip_all_tags( $theme->get( 'Description' ) ),
				'screenshot'  => $theme->get_screenshot(),
				'active'      => $stylesheet === $active,
				'parent'      => $parent ? $parent->get( 'Name' ) : '',
				'update'      => isset( $response[ $stylesheet ]['new_version'] ) ? (string) $response[ $stylesheet ]['new_version'] : '',
			);
		}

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
				'items' => $items,
				'can_switch' => current_user_can( 'switch_themes' ),
			)
		);
	}

	/**
	 * فعال‌سازی قالب.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function activate_theme( $request ) {
		if ( ! current_user_can( 'switch_themes' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه تغییر قالب را ندارید.', 403 );
		}

		$stylesheet = sanitize_text_field( (string) $request->get_param( 'stylesheet' ) );
		$theme      = wp_get_theme( $stylesheet );

		if ( ! $theme->exists() ) {
			return SB_Auth::error( 'sb_not_found', 'قالب پیدا نشد.', 404 );
		}

		switch_theme( $theme->get_stylesheet() );

		SB_Activity::log( 'theme_activated', 'theme', 0, 'قالب فعال شد: ' . $theme->get( 'Name' ) );

		return rest_ensure_response(
			array(
				'ok'    => true,
				'theme' => array(
					'name'       => $theme->get( 'Name' ),
					'stylesheet' => $theme->get_stylesheet(),
				),
			)
		);
	}

	/**
	 * بارگذاری توابع مدیریت قالب.
	 */
	private static function load_theme_libs() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';
	}

	/**
	 * فهرست استایل‌شیت‌های قالب از پارامتر (تکی یا دسته‌ای).
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return string[]
	 */
	private static function stylesheets_param( $request ) {
		$raw = $request->get_param( 'stylesheets' );

		if ( is_string( $raw ) ) {
			$raw = array_values( array_filter( array_map( 'trim', explode( ',', $raw ) ) ) );
		}

		if ( ! is_array( $raw ) || empty( $raw ) ) {
			$raw = array( $request->get_param( 'stylesheet' ) );
		}

		$list = array();

		foreach ( $raw as $stylesheet ) {
			$stylesheet = sanitize_key( (string) $stylesheet );
			if ( '' !== $stylesheet && ! in_array( $stylesheet, $list, true ) ) {
				$list[] = $stylesheet;
			}
		}

		return $list;
	}

	/**
	 * حذف قالب (غیرفعال و غیروالد قالب فعال).
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_theme( $request ) {
		self::load_theme_libs();

		if ( ! current_user_can( 'delete_themes' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه حذف قالب را ندارید.', 403 );
		}

		$stylesheet = sanitize_key( (string) $request->get_param( 'stylesheet' ) );
		$theme      = wp_get_theme( $stylesheet );

		if ( '' === $stylesheet || ! $theme->exists() ) {
			return SB_Auth::error( 'sb_not_found', 'قالب پیدا نشد.', 404 );
		}

		$active = get_stylesheet();
		$parent = get_template();

		if ( $stylesheet === $active || $stylesheet === $parent ) {
			return SB_Auth::error( 'sb_theme_active', 'قالب فعال یا والد قالب فعال را نمی‌توان حذف کرد.', 400 );
		}

		$result = delete_theme( $stylesheet );

		if ( is_wp_error( $result ) ) {
			return SB_Auth::error( 'sb_delete_failed', $result->get_error_message(), 400 );
		}

		if ( ! $result ) {
			return SB_Auth::error( 'sb_delete_failed', 'حذف قالب انجام نشد.', 500 );
		}

		SB_Activity::log( 'theme_deleted', 'theme', 0, 'قالب حذف شد: ' . $theme->get( 'Name' ) );

		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * به‌روزرسانی یک یا چند قالب.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_themes( $request ) {
		self::load_theme_libs();
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		if ( ! current_user_can( 'update_themes' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه به‌روزرسانی قالب را ندارید.', 403 );
		}

		$list = self::stylesheets_param( $request );

		if ( empty( $list ) ) {
			return SB_Auth::error( 'sb_no_files', 'قالبی انتخاب نشده است.', 400 );
		}

		wp_update_themes();
		$transient = get_site_transient( 'update_themes' );
		$available = ( $transient && ! empty( $transient->response ) ) ? $transient->response : array();

		$results = array();

		foreach ( $list as $stylesheet ) {
			if ( ! wp_get_theme( $stylesheet )->exists() ) {
				$results[] = array( 'stylesheet' => $stylesheet, 'ok' => false, 'message' => 'قالب پیدا نشد.' );
				continue;
			}

			if ( ! isset( $available[ $stylesheet ] ) ) {
				$results[] = array( 'stylesheet' => $stylesheet, 'ok' => false, 'message' => 'نسخه جدیدی برای این قالب نیست.' );
				continue;
			}

			$skin     = new Automatic_Upgrader_Skin();
			$upgrader = new Theme_Upgrader( $skin );
			$result   = $upgrader->upgrade( $stylesheet );

			if ( is_wp_error( $result ) ) {
				$results[] = array( 'stylesheet' => $stylesheet, 'ok' => false, 'message' => $result->get_error_message() );
			} elseif ( true !== $result ) {
				$messages  = $skin->get_upgrade_messages();
				$text      = trim( implode( ' ', array_map( 'wp_strip_all_tags', (array) $messages ) ) );
				$results[] = array( 'stylesheet' => $stylesheet, 'ok' => false, 'message' => $text ? $text : 'به‌روزرسانی انجام نشد.' );
			} else {
				SB_Activity::log( 'theme_updated', 'theme', 0, 'قالب به‌روزرسانی شد: ' . $stylesheet );
				$results[] = array( 'stylesheet' => $stylesheet, 'ok' => true, 'message' => 'به‌روزرسانی شد.' );
			}
		}

		wp_clean_themes_cache();
		wp_update_themes();

		$done   = count( array_filter( $results, static function ( $row ) { return $row['ok']; } ) );
		$failed = count( $results ) - $done;

		return rest_ensure_response(
			array(
				'ok'      => $failed === 0,
				'results' => $results,
				'updated' => $done,
				'failed'  => $failed,
				'message' => $done . ' قالب به‌روزرسانی شد' . ( $failed ? ' و ' . $failed . ' ناموفق بود.' : '.' ),
			)
		);
	}

	/**
	 * جست‌وجو در مخزن قالب‌های وردپرس.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function search_themes( $request ) {
		self::load_theme_libs();
		require_once ABSPATH . 'wp-admin/includes/theme-install.php';

		$query = sanitize_text_field( (string) $request->get_param( 'q' ) );

		if ( strlen( $query ) < 2 ) {
			return rest_ensure_response( array( 'items' => array() ) );
		}

		$api = themes_api(
			'query_themes',
			array(
				'search'   => $query,
				'per_page' => 12,
				'page'     => 1,
				'fields'   => array(
					'description' => true,
					'screenshot_url' => true,
					'rating'      => true,
					'active_installs' => true,
				),
			)
		);

		if ( is_wp_error( $api ) ) {
			return SB_Auth::error( 'sb_catalog_unavailable', 'دسترسی به مخزن قالب‌ها ممکن نشد: ' . $api->get_error_message(), 400 );
		}

		$installed = wp_get_themes();
		$slugs     = array_keys( $installed );
		$items     = array();

		foreach ( (array) $api->themes as $theme ) {
			$slug = isset( $theme->slug ) ? sanitize_key( (string) $theme->slug ) : '';

			if ( '' === $slug ) {
				continue;
			}

			$items[] = array(
				'slug'        => $slug,
				'name'        => wp_strip_all_tags( $theme->name ),
				'author'      => isset( $theme->author ) ? wp_strip_all_tags( $theme->author ) : '',
				'description' => wp_strip_all_tags( isset( $theme->description ) ? $theme->description : '' ),
				'rating'      => isset( $theme->rating ) ? (float) $theme->rating : 0,
				'installs'    => isset( $theme->active_installs ) ? (int) $theme->active_installs : 0,
				'preview'     => isset( $theme->screenshot_url ) ? esc_url_raw( (string) $theme->screenshot_url ) : '',
				'installed'   => in_array( $slug, $slugs, true ),
			);
		}

		return rest_ensure_response( array( 'items' => $items ) );
	}

	/**
	 * نصب قالب از مخزن وردپرس.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function install_theme( $request ) {
		self::load_theme_libs();
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/theme-install.php';

		if ( ! current_user_can( 'install_themes' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه نصب قالب را ندارید.', 403 );
		}

		$slug = strtolower( (string) $request->get_param( 'slug' ) );

		if ( ! preg_match( '/^[a-z0-9][a-z0-9-]{1,70}$/', $slug ) ) {
			return SB_Auth::error( 'sb_bad_slug', 'نامک قالب معتبر نیست.', 400 );
		}

		$info = themes_api( 'theme_information', array( 'slug' => $slug ) );
		$url  = ( ! is_wp_error( $info ) && ! empty( $info->download_link ) )
			? (string) $info->download_link
			: 'https://downloads.wordpress.org/theme/' . $slug . '.zip';

		$skin     = new Automatic_Upgrader_Skin();
		$upgrader = new Theme_Upgrader( $skin );
		$result   = $upgrader->install( $url );

		if ( is_wp_error( $result ) ) {
			return SB_Auth::error( 'sb_install_failed', $result->get_error_message(), 500 );
		}

		if ( true !== $result ) {
			$messages = $skin->get_upgrade_messages();
			return SB_Auth::error( 'sb_install_failed', trim( implode( ' ', array_map( 'wp_strip_all_tags', (array) $messages ) ) ) ?: 'نصب قالب انجام نشد.', 500 );
		}

		$stylesheet = (string) $upgrader->theme_info();
		$activate   = filter_var( $request->get_param( 'activate' ), FILTER_VALIDATE_BOOLEAN );
		$message    = 'قالب نصب شد.';

		if ( $activate && $stylesheet && current_user_can( 'switch_themes' ) ) {
			switch_theme( $stylesheet );
			$message = 'قالب نصب و فعال شد.';
		}

		SB_Activity::log( 'theme_installed', 'theme', 0, 'قالب نصب شد: ' . $slug );

		return rest_ensure_response(
			array(
				'ok'         => true,
				'stylesheet' => $stylesheet,
				'message'    => $message,
			)
		);
	}

	/**
	 * جزئیات قالب از مخزن وردپرس.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function theme_details( $request ) {
		self::load_theme_libs();
		require_once ABSPATH . 'wp-admin/includes/theme-install.php';

		$stylesheet = sanitize_key( (string) $request->get_param( 'stylesheet' ) );

		if ( '' === $stylesheet ) {
			return SB_Auth::error( 'sb_not_found', 'قالب مشخص نشده است.', 400 );
		}

		$info = themes_api(
			'theme_information',
			array(
				'slug'   => $stylesheet,
				'fields' => array(
					'sections'        => true,
					'description'     => true,
					'screenshot_url'  => true,
					'rating'          => true,
					'active_installs' => true,
					'requires'        => true,
					'requires_php'    => true,
				),
			)
		);

		if ( is_wp_error( $info ) ) {
			return SB_Auth::error( 'sb_catalog_unavailable', 'اطلاعات قالب از مخزن وردپرس خوانده نشد: ' . $info->get_error_message(), 400 );
		}

		$sections = array();
		if ( isset( $info->sections ) && is_array( $info->sections ) ) {
			foreach ( $info->sections as $key => $value ) {
				$sections[ $key ] = wp_kses_post( wpautop( (string) $value ) );
			}
		}

		return rest_ensure_response(
			array(
				'stylesheet'      => $stylesheet,
				'name'            => isset( $info->name ) ? wp_strip_all_tags( $info->name ) : $stylesheet,
				'author'          => isset( $info->author ) ? wp_strip_all_tags( $info->author ) : '',
				'homepage'        => isset( $info->homepage ) ? esc_url_raw( (string) $info->homepage ) : '',
				'version'         => isset( $info->version ) ? (string) $info->version : '',
				'requires'        => isset( $info->requires ) ? (string) $info->requires : '',
				'requires_php'    => isset( $info->requires_php ) ? (string) $info->requires_php : '',
				'rating'          => isset( $info->rating ) ? (float) $info->rating : 0,
				'active_installs' => isset( $info->active_installs ) ? (int) $info->active_installs : 0,
				'preview'         => isset( $info->screenshot_url ) ? esc_url_raw( (string) $info->screenshot_url ) : '',
				'sections'        => $sections,
			)
		);
	}

	/**
	 * خواندن تنظیمات عمومی.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response
	 */
	public static function settings( $request ) {
		return rest_ensure_response( self::settings_data() );
	}

	/**
	 * فهرست زبان‌های قابل انتخاب سایت.
	 *
	 * @return array
	 */
	private static function available_languages() {
		$list = array(
			array( 'value' => 'fa_IR', 'label' => 'فارسی' ),
			array( 'value' => '', 'label' => 'انگلیسی (آمریکا)' ),
		);

		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		$installed = function_exists( 'get_available_languages' ) ? get_available_languages() : array();

		foreach ( (array) $installed as $locale ) {
			if ( 'fa_IR' === $locale ) {
				continue;
			}
			$list[] = array( 'value' => $locale, 'label' => $locale );
		}

		return $list;
	}

	/**
	 * داده تنظیمات عمومی (فقط خواندنی + چند مورد قابل ویرایش).
	 *
	 * @return array
	 */
	private static function settings_data() {
		$is_admin = current_user_can( 'manage_options' );

		return array(
			'title'            => get_option( 'blogname' ),
			'tagline'          => get_option( 'blogdescription' ),
			'url'              => home_url( '/' ),
			'admin_email'      => $is_admin ? get_option( 'admin_email' ) : '',
			'timezone'         => wp_timezone_string(),
			'timezone_string'  => (string) get_option( 'timezone_string' ),
			'date_format'      => get_option( 'date_format' ),
			'time_format'      => get_option( 'time_format' ),
			'start_of_week'    => (int) get_option( 'start_of_week' ),
			'language'         => get_option( 'WPLANG' ) ? get_option( 'WPLANG' ) : 'fa_IR',
			'languages'        => self::available_languages(),
			'permalink'        => (string) get_option( 'permalink_structure' ),
			'posts_per_page'   => (int) get_option( 'posts_per_page' ),
			'posts_per_rss'    => (int) get_option( 'posts_per_rss', 10 ),
			'rss_use_excerpt'  => (bool) get_option( 'rss_use_excerpt' ),
			'pages'            => array_map(
				static function ( $page ) {
					return array( 'id' => (int) $page->ID, 'title' => get_the_title( $page ) );
				},
				(array) get_posts(
					array(
						'post_type'      => 'page',
						'post_status'    => 'publish',
						'posts_per_page' => 200,
						'orderby'        => 'title',
						'order'          => 'ASC',
					)
				)
			),
			'comments_open'    => (bool) get_option( 'default_comment_status' ) && 'open' === get_option( 'default_comment_status' ),
			'comments_moderation' => (bool) get_option( 'comment_moderation' ),
			'users_can_register'  => (bool) get_option( 'users_can_register' ),
			'default_role'     => (string) get_option( 'default_role' ),
			'front_page'       => 'posts' === get_option( 'show_on_front' ) ? 'posts' : (int) get_option( 'page_on_front' ),
			'front_page_id'    => (int) get_option( 'page_on_front' ),
			'posts_page_id'    => (int) get_option( 'page_for_posts' ),
			// خواندن/نوشتن.
			'blog_public'      => (int) get_option( 'blog_public', 1 ),
			'blog_charset'     => (string) get_option( 'blog_charset' ),
			'show_on_front'    => (string) get_option( 'show_on_front' ),

			// پیوند یکتا.
			'permalink_structure' => (string) get_option( 'permalink_structure' ),
			'category_base'    => (string) get_option( 'category_base' ),
			'tag_base'         => (string) get_option( 'tag_base' ),

			// گفت‌وگو.
			'comment_registration' => (int) get_option( 'comment_registration' ),
			'close_comments_for_old_posts' => (int) get_option( 'close_comments_for_old_posts' ),
			'close_comments_days_old'      => (int) get_option( 'close_comments_days_old', 14 ),
			'comment_order'    => (string) get_option( 'comment_order', 'asc' ),
			'comment_moderation' => (int) get_option( 'comment_moderation' ),

			// رسانه.
			'thumbnail_size_w' => (int) get_option( 'thumbnail_size_w', 150 ),
			'thumbnail_size_h' => (int) get_option( 'thumbnail_size_h', 150 ),
			'medium_size_w'    => (int) get_option( 'medium_size_w', 300 ),
			'medium_size_h'    => (int) get_option( 'medium_size_h', 300 ),
			'large_size_w'     => (int) get_option( 'large_size_w', 1024 ),
			'large_size_h'     => (int) get_option( 'large_size_h', 1024 ),

			// نوشتن.
			'default_category'    => (int) get_option( 'default_category' ),
			'default_post_format' => (string) get_option( 'default_post_format' ),
			'default_ping_status' => (string) get_option( 'default_ping_status', 'open' ),
			'default_pingback_flag' => (int) get_option( 'default_pingback_flag', 1 ),
			'use_smilies'         => (int) get_option( 'use_smilies' ),
			'comment_whitelist'   => (int) get_option( 'comment_previously_approved', 1 ),
			'require_name_email'   => (int) get_option( 'require_name_email', 1 ),
			'thread_comments'     => (int) get_option( 'thread_comments', 1 ),
			'thread_comments_depth' => (int) get_option( 'thread_comments_depth', 5 ),
			'page_comments'       => (int) get_option( 'page_comments' ),
			'comments_per_page'   => (int) get_option( 'comments_per_page', 50 ),
			'default_comments_page' => (string) get_option( 'default_comments_page', 'newest' ),
			'show_avatars'        => (int) get_option( 'show_avatars', 1 ),
			'thumbnail_crop'      => (int) get_option( 'thumbnail_crop', 1 ),
			'medium_large_size_w' => (int) get_option( 'medium_large_size_w', 768 ),
			'uploads_use_yearmonth_folders' => (int) get_option( 'uploads_use_yearmonth_folders', 1 ),
			'wp_page_for_privacy_policy'    => (int) get_option( 'wp_page_for_privacy_policy' ),
			'categories'          => array_map(
				static function ( $term ) {
					return array( 'id' => (int) $term->term_id, 'name' => $term->name );
				},
				(array) get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false, 'number' => 300 ) )
			),
			'formats'             => array(
				array( 'value' => '', 'label' => 'استاندارد' ),
				array( 'value' => 'aside', 'label' => 'یادداشت' ),
				array( 'value' => 'gallery', 'label' => 'گالری' ),
				array( 'value' => 'link', 'label' => 'پیوند' ),
				array( 'value' => 'image', 'label' => 'تصویر' ),
				array( 'value' => 'quote', 'label' => 'نقل قول' ),
				array( 'value' => 'status', 'label' => 'وضعیت' ),
				array( 'value' => 'video', 'label' => 'ویدیو' ),
				array( 'value' => 'audio', 'label' => 'صدا' ),
			),

			'editable'         => array(
				'title', 'tagline', 'posts_per_page', 'posts_per_rss', 'rss_use_excerpt',
				'comments_open', 'users_can_register',
				'default_role', 'front_page_id', 'posts_page_id', 'date_format', 'time_format',
				'start_of_week', 'timezone_string', 'language', 'admin_email',
				'blog_public', 'permalink', 'category_base', 'tag_base',
				'comment_registration', 'close_comments_for_old_posts', 'close_comments_days_old',
				'comment_order', 'comment_moderation', 'comment_whitelist', 'require_name_email',
				'thread_comments', 'thread_comments_depth', 'page_comments', 'comments_per_page',
				'default_comments_page', 'show_avatars',
				'default_ping_status', 'default_pingback_flag', 'use_smilies',
				'thumbnail_size_w', 'thumbnail_size_h', 'medium_size_w', 'medium_size_h',
				'medium_large_size_w', 'thumbnail_crop', 'uploads_use_yearmonth_folders',
				'large_size_w', 'large_size_h', 'wp_page_for_privacy_policy',
			),
			'can_edit'         => current_user_can( 'manage_options' ),
			'roles'            => array_map(
				static function ( $role ) {
					return (string) $role['name'];
				},
				array_values( wp_roles()->roles )
			),
			'role_slugs'       => array_keys( wp_roles()->roles ),
		);
	}

	/**
	 * ویرایش محدود تنظیمات عمومی.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_settings( $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه تغییر تنظیمات را ندارید.', 403 );
		}

		$changes = array();

		if ( $request->has_param( 'title' ) ) {
			$title = sanitize_text_field( (string) $request->get_param( 'title' ) );
			if ( '' !== $title ) {
				update_option( 'blogname', $title );
				$changes[] = 'عنوان سایت';
			}
		}

		if ( $request->has_param( 'tagline' ) ) {
			update_option( 'blogdescription', sanitize_text_field( (string) $request->get_param( 'tagline' ) ) );
			$changes[] = 'توضیح کوتاه';
		}

		if ( $request->has_param( 'admin_email' ) ) {
			$email = sanitize_email( (string) $request->get_param( 'admin_email' ) );

			if ( is_email( $email ) ) {
				update_option( 'admin_email', $email );
				$changes[] = 'ایمیل مدیر';
			}
		}

		if ( $request->has_param( 'posts_per_page' ) ) {
			update_option( 'posts_per_page', max( 1, min( 100, (int) $request->get_param( 'posts_per_page' ) ) ) );
			$changes[] = 'تعداد نوشته در هر صفحه';
		}

		if ( $request->has_param( 'comments_open' ) ) {
			$open = filter_var( $request->get_param( 'comments_open' ), FILTER_VALIDATE_BOOLEAN );
			update_option( 'default_comment_status', $open ? 'open' : 'closed' );
			$changes[] = 'وضعیت پیش‌فرض دیدگاه';
		}

		if ( $request->has_param( 'users_can_register' ) ) {
			update_option( 'users_can_register', filter_var( $request->get_param( 'users_can_register' ), FILTER_VALIDATE_BOOLEAN ) ? 1 : 0 );
			$changes[] = 'ثبت‌نام کاربران';
		}

		if ( $request->has_param( 'default_role' ) ) {
			$role  = sanitize_key( (string) $request->get_param( 'default_role' ) );
			$valid = array_keys( wp_roles()->roles );

			if ( in_array( $role, $valid, true ) ) {
				update_option( 'default_role', $role );
				$changes[] = 'نقش پیش‌فرض';
			}
		}

		if ( $request->has_param( 'front_page_id' ) ) {
			$page_id = (int) $request->get_param( 'front_page_id' );

			if ( $page_id > 0 && 'page' === get_post_type( $page_id ) ) {
				update_option( 'show_on_front', 'page' );
				update_option( 'page_on_front', $page_id );
				$changes[] = 'صفحه اصلی';
			} elseif ( 0 === $page_id ) {
				update_option( 'show_on_front', 'posts' );
				$changes[] = 'صفحه اصلی';
			}
		}

		if ( $request->has_param( 'blog_public' ) ) {
			update_option( 'blog_public', filter_var( $request->get_param( 'blog_public' ), FILTER_VALIDATE_BOOLEAN ) ? 1 : 0 );
			$changes[] = 'دیده‌شدن در موتور جست‌وجو';
		}

		if ( $request->has_param( 'permalink' ) ) {
			$structure = (string) $request->get_param( 'permalink' );
			$allowed   = array( '', '/%postname%/', '/%year%/%monthnum%/%postname%/', '/archives/%post_id%', '/%category%/%postname%/' );

			if ( in_array( $structure, $allowed, true ) ) {
				update_option( 'permalink_structure', $structure );
				$changes[] = 'ساختار پیوند یکتا';
			}
		}

		foreach ( array( 'category_base', 'tag_base' ) as $base_key ) {
			if ( $request->has_param( $base_key ) ) {
				update_option( $base_key, sanitize_title( (string) $request->get_param( $base_key ) ) );
				$changes[] = 'پیشوند نشانی';
			}
		}

		foreach ( array( 'comment_registration', 'close_comments_for_old_posts', 'comment_moderation' ) as $flag ) {
			if ( $request->has_param( $flag ) ) {
				update_option( $flag, filter_var( $request->get_param( $flag ), FILTER_VALIDATE_BOOLEAN ) ? 1 : 0 );
				$changes[] = 'تنظیم گفت‌وگو';
			}
		}

		if ( $request->has_param( 'close_comments_days_old' ) ) {
			update_option( 'close_comments_days_old', max( 0, min( 365, (int) $request->get_param( 'close_comments_days_old' ) ) ) );
			$changes[] = 'بستن دیدگاه قدیمی';
		}

		if ( $request->has_param( 'comment_order' ) ) {
			$order = 'desc' === (string) $request->get_param( 'comment_order' ) ? 'desc' : 'asc';
			update_option( 'comment_order', $order );
			$changes[] = 'ترتیب دیدگاه‌ها';
		}

		if ( $request->has_param( 'default_category' ) ) {
			$cat_id = (int) $request->get_param( 'default_category' );

			if ( $cat_id > 0 && 'category' === get_term( $cat_id )->taxonomy ) {
				update_option( 'default_category', $cat_id );
				$changes[] = 'دسته پیش‌فرض';
			}
		}

		if ( $request->has_param( 'default_post_format' ) ) {
			$format = sanitize_key( (string) $request->get_param( 'default_post_format' ) );
			update_option( 'default_post_format', $format );
			$changes[] = 'قالب پیش‌فرض نوشته';
		}

		if ( $request->has_param( 'default_ping_status' ) ) {
			$ping = 'closed' === (string) $request->get_param( 'default_ping_status' ) ? 'closed' : 'open';
			update_option( 'default_ping_status', $ping );
			$changes[] = 'وضعیت پیوندها';
		}

		foreach ( array( 'thumbnail_size_w', 'thumbnail_size_h', 'medium_size_w', 'medium_size_h', 'large_size_w', 'large_size_h' ) as $size_key ) {
			if ( $request->has_param( $size_key ) ) {
				update_option( $size_key, max( 0, min( 4000, (int) $request->get_param( $size_key ) ) ) );
				$changes[] = 'اندازه تصویرها';
			}
		}

		if ( $request->has_param( 'timezone_string' ) ) {
			$tz = sanitize_text_field( (string) $request->get_param( 'timezone_string' ) );
			if ( '' === $tz || in_array( $tz, timezone_identifiers_list(), true ) ) {
				update_option( 'timezone_string', $tz );
				if ( '' === $tz ) {
					update_option( 'gmt_offset', 0 );
				}
				$changes[] = 'منطقه زمانی';
			}
		}

		if ( $request->has_param( 'date_format' ) ) {
			$format = sanitize_text_field( (string) $request->get_param( 'date_format' ) );
			if ( '' !== $format ) {
				update_option( 'date_format', $format );
				$changes[] = 'قالب تاریخ';
			}
		}

		if ( $request->has_param( 'time_format' ) ) {
			$format = sanitize_text_field( (string) $request->get_param( 'time_format' ) );
			if ( '' !== $format ) {
				update_option( 'time_format', $format );
				$changes[] = 'قالب ساعت';
			}
		}

		if ( $request->has_param( 'start_of_week' ) ) {
			update_option( 'start_of_week', max( 0, min( 6, (int) $request->get_param( 'start_of_week' ) ) ) );
			$changes[] = 'اول هفته';
		}

		if ( $request->has_param( 'language' ) ) {
			$locale = sanitize_text_field( (string) $request->get_param( 'language' ) );
			$valid  = wp_list_pluck( self::available_languages(), 'value' );

			if ( in_array( $locale, $valid, true ) ) {
				update_option( 'WPLANG', $locale );
				$changes[] = 'زبان سایت';
			}
		}

		if ( $request->has_param( 'posts_per_rss' ) ) {
			update_option( 'posts_per_rss', max( 1, min( 100, (int) $request->get_param( 'posts_per_rss' ) ) ) );
			$changes[] = 'تعداد نوشته در فید';
		}

		if ( $request->has_param( 'rss_use_excerpt' ) ) {
			update_option( 'rss_use_excerpt', filter_var( $request->get_param( 'rss_use_excerpt' ), FILTER_VALIDATE_BOOLEAN ) ? 1 : 0 );
			$changes[] = 'نمایش خلاصه در فید';
		}

		if ( $request->has_param( 'posts_page_id' ) ) {
			$page_id = (int) $request->get_param( 'posts_page_id' );
			if ( 0 === $page_id || ( $page_id > 0 && 'page' === get_post_type( $page_id ) ) ) {
				update_option( 'page_for_posts', $page_id );
				$changes[] = 'برگه نوشته‌ها';
			}
		}

		if ( $request->has_param( 'wp_page_for_privacy_policy' ) ) {
			$page_id = (int) $request->get_param( 'wp_page_for_privacy_policy' );
			if ( 0 === $page_id || ( $page_id > 0 && 'page' === get_post_type( $page_id ) ) ) {
				update_option( 'wp_page_for_privacy_policy', $page_id );
				$changes[] = 'برگه حریم خصوصی';
			}
		}

		foreach ( array( 'comment_whitelist', 'require_name_email', 'thread_comments', 'page_comments', 'show_avatars', 'default_pingback_flag', 'use_smilies', 'thumbnail_crop', 'uploads_use_yearmonth_folders' ) as $flag ) {
			if ( $request->has_param( $flag ) ) {
				update_option( $flag, filter_var( $request->get_param( $flag ), FILTER_VALIDATE_BOOLEAN ) ? 1 : 0 );
				$changes[] = 'تنظیمات سایت';
			}
		}

		if ( $request->has_param( 'thread_comments_depth' ) ) {
			update_option( 'thread_comments_depth', max( 2, min( 10, (int) $request->get_param( 'thread_comments_depth' ) ) ) );
			$changes[] = 'عمق پاسخ دیدگاه';
		}

		if ( $request->has_param( 'comments_per_page' ) ) {
			update_option( 'comments_per_page', max( 1, min( 200, (int) $request->get_param( 'comments_per_page' ) ) ) );
			$changes[] = 'تعداد دیدگاه در صفحه';
		}

		if ( $request->has_param( 'default_comments_page' ) ) {
			$page = 'oldest' === (string) $request->get_param( 'default_comments_page' ) ? 'oldest' : 'newest';
			update_option( 'default_comments_page', $page );
			$changes[] = 'صفحه پیش‌فرض دیدگاه';
		}

		if ( $request->has_param( 'medium_large_size_w' ) ) {
			update_option( 'medium_large_size_w', max( 0, min( 4000, (int) $request->get_param( 'medium_large_size_w' ) ) ) );
			$changes[] = 'اندازه تصویرها';
		}

		if ( $changes ) {
			// تغییر ساختار پیوند یکتا نیاز به بازسازی قواعد دارد.
			if ( in_array( 'ساختار پیوند یکتا', $changes, true ) || in_array( 'پیشوند نشانی', $changes, true ) ) {
				SB_Install::queue_rewrite_refresh();
			}

			SB_Activity::log( 'site_settings_updated', 'site', 0, 'تغییر تنظیمات: ' . implode( '، ', $changes ) );
		}

		return rest_ensure_response(
			array(
				'ok'       => true,
				'settings' => self::settings_data(),
				'message'  => $changes ? 'ذخیره شد.' : 'تغییری اعمال نشد.',
			)
		);
	}

	/**
	 * خواندن انتهای لاگ خطا.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function logs( $request ) {
		$path = WP_CONTENT_DIR . '/debug.log';

		if ( ! file_exists( $path ) ) {
			return rest_ensure_response(
				array(
					'available' => false,
					'message'   => 'فایل debug.log وجود ندارد. برای فعال‌سازی، WP_DEBUG_LOG را در wp-config.php روشن کنید.',
					'lines'     => array(),
				)
			);
		}

		if ( ! is_readable( $path ) ) {
			return rest_ensure_response(
				array(
					'available' => false,
					'message'   => 'فایل لاگ قابل خواندن نیست (دسترسی فایل).',
					'lines'     => array(),
				)
			);
		}

		$limit = (int) $request->get_param( 'lines' );
		$limit = $limit > 0 ? min( 400, $limit ) : 120;

		$size  = (int) @filesize( $path );
		$handle = @fopen( $path, 'rb' );

		if ( ! $handle ) {
			return rest_ensure_response( array( 'available' => false, 'message' => 'باز کردن لاگ ممکن نشد.', 'lines' => array() ) );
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
			if ( false !== stripos( $line, 'fatal' ) ) {
				$level = 'error';
			} elseif ( false !== stripos( $line, 'warning' ) ) {
				$level = 'warn';
			} elseif ( false !== stripos( $line, 'notice' ) || false !== stripos( $line, 'deprecated' ) ) {
				$level = 'notice';
			}
			$out[] = array( 'text' => $line, 'level' => $level );
		}

		return rest_ensure_response(
			array(
				'available' => true,
				'size'      => $size,
				'modified'  => gmdate( 'c', (int) @filemtime( $path ) ),
				'truncated' => $size > $read,
				'lines'     => array_reverse( $out ),
			)
		);
	}

	/**
	 * پاک کردن لاگ خطا.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function clear_logs( $request ) {
		$path = WP_CONTENT_DIR . '/debug.log';

		if ( file_exists( $path ) && is_writable( $path ) ) {
			@file_put_contents( $path, '' );
			SB_Activity::log( 'debug_log_cleared', 'site', 0, 'لاگ خطا خالی شد' );
		}

		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * تعداد بروزرسانی قالب‌ها.
	 *
	 * @return int
	 */
	private static function theme_updates() {
		$updates = get_site_transient( 'update_themes' );
		return ( $updates && ! empty( $updates->response ) ) ? count( $updates->response ) : 0;
	}
}
