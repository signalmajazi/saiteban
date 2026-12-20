<?php
/**
 * رسانیار از طریق REST: تنظیمات، پلتفرم‌ها، قالب، ربات، ارسال، آمار و لاگ.
 *
 * @package Siteban
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * کنترلر رسانیار.
 */
class SB_Resanyar_REST {

	/**
	 * دسترسی مدیریتی.
	 *
	 * @return true|WP_Error
	 */
	private static function manage() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'برای این کار به دسترسی مدیر نیاز است.', 403 );
		}

		if ( ! SB_Resanyar::is_available() ) {
			return SB_Auth::error( 'sb_resanyar_unavailable', 'ماژول ارسال پیام‌رسان‌ها در این سایت در دسترس نیست.', 503 );
		}

		return true;
	}

	/**
	 * بررسی دسترسی به یک مطلب.
	 *
	 * @param int $post_id شناسه مطلب.
	 * @return WP_Post|WP_Error
	 */
	private static function post( $post_id ) {
		$post = $post_id ? get_post( absint( $post_id ) ) : null;

		if ( ! $post ) {
			return SB_Auth::error( 'sb_post_missing', 'مطلب یافت نشد.', 404 );
		}

		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return SB_Auth::error( 'sb_forbidden', 'دسترسی به این مطلب مجاز نیست.', 403 );
		}

		return $post;
	}

	/**
	 * پنهان‌کردن بخش حساس توکن.
	 *
	 * @param string $token توکن.
	 * @return string
	 */
	private static function token_hint( $token ) {
		$token = (string) $token;
		if ( '' === $token ) {
			return '';
		}

		return mb_substr( $token, 0, 6 ) . '…';
	}

	/**
	 * پنهان‌کردن کد امنیتی در آدرس وب‌هوک.
	 *
	 * @param string $url آدرس.
	 * @return string
	 */
	private static function mask_secret( $url ) {
		return (string) preg_replace( '/([?&]secret=)[^&]*/i', '$1••••', (string) $url );
	}

	/**
	 * نام نمایشی پلتفرم‌ها.
	 *
	 * @return array<string, string>
	 */
	private static function platform_names() {
		$names = array();
		if ( class_exists( 'Resanyar_Plugin' ) && Resanyar_Plugin::instance()->manager ) {
			$names = Resanyar_Plugin::instance()->manager->names();
		}

		return $names;
	}

	/**
	 * فهرست کامل تنظیمات برای اپ (توکن‌ها پنهان می‌شوند).
	 *
	 * @return array
	 */
	public static function settings_payload() {
		$manager   = Resanyar_Plugin::instance()->manager;
		$senders   = $manager->all();
		$names     = $manager->names();
		$platforms = array();

		foreach ( $senders as $key => $sender ) {
			$config   = Resanyar_Settings::platform( $key );
			$is_hook  = 'webhook' === $key;
			$channels = $is_hook ? array() : Resanyar_Settings::platform_channels( $key );

			$row = array(
				'key'         => $key,
				'name'        => $sender->get_name(),
				'monogram'    => $sender->get_monogram(),
				'hint'        => $sender->get_docs_hint(),
				'enabled'     => ! empty( $config['enabled'] ),
				'has_token'   => ! empty( $config['token'] ),
				'token_hint'  => self::token_hint( isset( $config['token'] ) ? $config['token'] : '' ),
				'token_label' => $is_hook ? 'کلید امضای درخواست (HMAC-SHA256)' : 'توکن ربات',
				'chat_id'     => isset( $config['chat_id'] ) ? (string) $config['chat_id'] : '',
				'channels'    => $channels,
				'delay'       => isset( $config['delay'] ) ? (int) $config['delay'] : 30,
				'disable_ssl' => ! empty( $config['disable_ssl'] ),
				'is_webhook'  => $is_hook,
			);

			if ( 'telegram' === $key ) {
				$row['proxy_enabled'] = ! empty( $config['proxy_enabled'] );
				$row['proxy_url']     = isset( $config['proxy_url'] ) ? (string) $config['proxy_url'] : '';
			}

			if ( $is_hook ) {
				$row['url'] = isset( $config['url'] ) ? (string) $config['url'] : '';
			}

			$platforms[] = $row;
		}

		$labels = array();
		foreach ( array_keys( Resanyar_Template::site_types() ) as $type ) {
			$labels[ $type ] = Resanyar_Settings::label_settings( $type );
		}

		$post_types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type => $object ) {
			if ( 'attachment' === $type ) {
				continue;
			}
			$post_types[] = array(
				'slug'  => $type,
				'label' => $object->labels->name,
			);
		}

		$taxonomies = array();
		$skip       = array( 'nav_menu', 'link_category', 'post_format', 'wp_theme', 'wp_template_part_area', 'wp_pattern_category' );
		foreach ( get_taxonomies( array(), 'objects' ) as $taxonomy ) {
			if ( in_array( $taxonomy->name, $skip, true ) ) {
				continue;
			}
			if ( ! empty( $taxonomy->public ) || ! empty( $taxonomy->show_ui ) ) {
				$taxonomies[] = array(
					'slug'  => $taxonomy->name,
					'label' => $taxonomy->labels->name,
				);
			}
		}

		$site_types = array();
		foreach ( Resanyar_Template::site_types() as $type => $info ) {
			$site_types[] = array(
				'key'         => $type,
				'label'       => $info['label'],
				'description' => $info['description'],
				'default'     => isset( $info['default'] ) ? $info['default'] : '',
			);
		}

		$placeholders = array();
		foreach ( Resanyar_Template::placeholders() as $token => $label ) {
			$placeholders[] = array(
				'token' => $token,
				'label' => $label,
			);
		}

		$emoji_items = array();
		foreach ( Resanyar_Template::emoji_items() as $key => $info ) {
			$emoji_items[] = array(
				'key'     => $key,
				'label'   => $info['label'],
				'default' => isset( $info['default'] ) ? $info['default'] : '',
			);
		}

		$label_items = array();
		foreach ( Resanyar_Template::label_items() as $key => $label ) {
			$label_items[] = array(
				'key'   => $key,
				'label' => $label,
			);
		}

		$emoji_groups = array();
		foreach ( Resanyar_Template::emoji_groups() as $label => $items ) {
			$emoji_groups[] = array(
				'label' => $label,
				'items' => array_values( $items ),
			);
		}

		$bot_platforms = array();
		foreach ( Resanyar_Settings::bot_platform_keys() as $key ) {
			$bot_platforms[] = array(
				'key'   => $key,
				'label' => isset( $names[ $key ] ) ? $names[ $key ] : $key,
			);
		}

		return array(
			'general'     => Resanyar_Settings::general(),
			'site_type'   => Resanyar_Settings::site_type(),
			'detected'    => Resanyar_Template::detect_site_type(),
			'templates'   => Resanyar_Settings::templates(),
			'labels'      => $labels,
			'emoji'       => Resanyar_Settings::emoji_settings(),
			'fields'      => Resanyar_Settings::fields(),
			'platforms'   => $platforms,
			'bot'         => self::bot_payload(),
			'meta'        => array(
				'post_types'        => $post_types,
				'taxonomies'        => $taxonomies,
				'site_types'        => $site_types,
				'placeholders'      => $placeholders,
				'emoji_items'       => $emoji_items,
				'emoji_groups'      => $emoji_groups,
				'label_items'       => $label_items,
				'label_suggestions' => Resanyar_Template::label_suggestions(),
				'bot_platforms'     => $bot_platforms,
				'platform_names'    => $names,
				'version'           => defined( 'RESANYAR_VERSION' ) ? RESANYAR_VERSION : SB_Resanyar::VERSION,
				'platform_keys'     => Resanyar_Settings::platform_keys(),
			),
		);
	}

	/**
	 * تنظیمات ربات با مقادیر حساس پنهان.
	 *
	 * @return array
	 */
	public static function bot_payload() {
		$bot      = Resanyar_Settings::bot();
		$platform = isset( $bot['platform'] ) ? sanitize_key( (string) $bot['platform'] ) : '';
		$secret   = isset( $bot['webhook_secret'] ) ? (string) $bot['webhook_secret'] : '';
		$url      = ( '' !== $platform && '' !== $secret ) ? Resanyar_Bot::webhook_url( $platform, true ) : '';

		$taxonomies = array();
		$skip       = array( 'nav_menu', 'link_category', 'post_format', 'wp_theme', 'wp_template_part_area', 'wp_pattern_category' );
		foreach ( get_taxonomies( array(), 'objects' ) as $taxonomy ) {
			if ( in_array( $taxonomy->name, $skip, true ) ) {
				continue;
			}
			if ( ! empty( $taxonomy->public ) || ! empty( $taxonomy->show_ui ) ) {
				$taxonomies[] = array(
					'slug'  => $taxonomy->name,
					'label' => $taxonomy->labels->name,
				);
			}
		}

		$authors = array();
		$users   = get_users(
			array(
				'capability' => 'edit_posts',
				'fields'     => array( 'ID', 'display_name' ),
				'number'     => 100,
			)
		);
		foreach ( $users as $user ) {
			$authors[] = array(
				'id'   => (int) $user->ID,
				'name' => $user->display_name,
			);
		}

		return array(
			'enabled'             => ! empty( $bot['enabled'] ),
			'platform'            => $platform,
			'allowed_users'       => isset( $bot['allowed_users'] ) ? (string) $bot['allowed_users'] : '',
			'allowed_chats'       => isset( $bot['allowed_chats'] ) ? (string) $bot['allowed_chats'] : '',
			'has_secret'          => '' !== $secret,
			'webhook_url'         => self::mask_secret( $url ),
			'publish_enabled'     => isset( $bot['publish_enabled'] ) ? ! empty( $bot['publish_enabled'] ) : true,
			'publish_post_type'   => isset( $bot['publish_post_type'] ) ? (string) $bot['publish_post_type'] : 'post',
			'publish_taxonomy'    => isset( $bot['publish_taxonomy'] ) ? (string) $bot['publish_taxonomy'] : '',
			'publish_status'      => isset( $bot['publish_status'] ) ? (string) $bot['publish_status'] : 'draft',
			'publish_categories'  => isset( $bot['publish_categories'] ) ? (int) $bot['publish_categories'] : 12,
			'comments_enabled'    => ! empty( $bot['comments_enabled'] ),
			'comments_mode'       => isset( $bot['comments_mode'] ) ? (string) $bot['comments_mode'] : 'buttons',
			'comments_status'     => isset( $bot['comments_status'] ) ? (string) $bot['comments_status'] : 'all',
			'author'              => isset( $bot['author'] ) ? (int) $bot['author'] : 0,
			'commands'            => Resanyar_Bot::commands(),
			'post_types'          => self::post_types_list(),
			'taxonomies'          => $taxonomies,
			'authors'             => $authors,
		);
	}

	/**
	 * نوع‌های محتوای عمومی.
	 *
	 * @return array
	 */
	private static function post_types_list() {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type => $object ) {
			if ( 'attachment' === $type ) {
				continue;
			}
			$out[] = array(
				'slug'  => $type,
				'label' => $object->labels->name,
			);
		}

		return $out;
	}

	/**
	 * خلاصهٔ وضعیت برای صفحهٔ اصلی رسانیار.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function index( $request ) {
		if ( ! SB_Resanyar::is_available() ) {
			return SB_Auth::error( 'sb_resanyar_unavailable', 'ماژول ارسال پیام‌رسان‌ها در این سایت در دسترس نیست.', 503 );
		}

		$manager  = Resanyar_Plugin::instance()->manager;
		$senders  = $manager->all();
		$enabled  = 0;
		$channels = 0;
		$platforms = array();

		foreach ( $senders as $key => $sender ) {
			$is_enabled = $sender->is_enabled();
			if ( $is_enabled ) {
				$enabled++;
			}
			$rows = 'webhook' === $key ? 0 : count( Resanyar_Settings::platform_channels( $key ) );
			$channels += $rows;

			$platforms[] = array(
				'key'      => $key,
				'name'     => $sender->get_name(),
				'monogram' => $sender->get_monogram(),
				'enabled'  => $is_enabled,
				'channels' => $rows,
			);
		}

		$totals = Resanyar_Stats::totals();
		$bot    = Resanyar_Settings::bot();

		return rest_ensure_response(
			array(
				'enabled_platforms' => $enabled,
				'total_platforms'   => count( $senders ),
				'channels'          => $channels,
				'stats'             => array(
					'success' => (int) $totals['success'],
					'error'   => (int) $totals['error'],
				),
				'bot_enabled'       => ! empty( $bot['enabled'] ),
				'bot_platform'      => isset( $bot['platform'] ) ? (string) $bot['platform'] : '',
				'platforms'         => $platforms,
				'recent'            => self::recent_stats(),
				'logs'              => self::logs_payload( 10 ),
			)
		);
	}

	/**
	 * تنظیمات کامل.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function settings( $request ) {
		if ( ! SB_Resanyar::is_available() ) {
			return SB_Auth::error( 'sb_resanyar_unavailable', 'ماژول ارسال پیام‌رسان‌ها در این سایت در دسترس نیست.', 503 );
		}

		return rest_ensure_response( self::settings_payload() );
	}

	/**
	 * ذخیره تنظیمات عمومی.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_general( $request ) {
		$allowed = self::manage();
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$input = $request->get_param( 'general' );
		$input = is_array( $input ) ? $input : $request->get_params();

		Resanyar_Settings::update_section( 'general', Resanyar_Settings::sanitize_general( $input ) );

		return rest_ensure_response(
			array(
				'ok'      => true,
				'general' => Resanyar_Settings::general(),
			)
		);
	}

	/**
	 * ذخیره تنظیمات پلتفرم‌ها.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_platforms( $request ) {
		$allowed = self::manage();
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$input = $request->get_param( 'platforms' );
		$input = is_array( $input ) ? $input : array();

		$clean    = array();
		$platforms = Resanyar_Settings::platform_keys();

		foreach ( $platforms as $key ) {
			$row   = isset( $input[ $key ] ) && is_array( $input[ $key ] ) ? $input[ $key ] : array();
			$saved = Resanyar_Settings::platform( $key );

			// توکنی که خالی برگشته یعنی بدون تغییر؛ برای پاک‌کردن، clear_token فرستاده شود.
			$token = isset( $row['token'] ) ? trim( (string) $row['token'] ) : '';
			if ( '' === $token ) {
				if ( ! empty( $row['clear_token'] ) ) {
					$token = '';
				} elseif ( ! empty( $saved['token'] ) ) {
					$token = (string) $saved['token'];
				}
			}
			$row['token'] = $token;

			if ( 'webhook' === $key ) {
				unset( $row['channels'], $row['channels_present'] );
			} else {
				$current = Resanyar_Settings::platform_channels( $key );
				if ( ! isset( $row['channels'] ) ) {
					$row['channels'] = $current;
				}
			}

			$clean[ $key ] = $row;
		}

		if ( isset( $input['telegram'] ) && is_array( $input['telegram'] ) ) {
			$clean['telegram'] = array_merge(
				isset( $clean['telegram'] ) ? $clean['telegram'] : array(),
				array(
					'proxy_enabled' => empty( $input['telegram']['proxy_enabled'] ) ? 0 : 1,
					'proxy_url'     => isset( $input['telegram']['proxy_url'] ) ? (string) $input['telegram']['proxy_url'] : '',
				)
			);
		}

		if ( isset( $input['webhook'] ) && is_array( $input['webhook'] ) ) {
			$clean['webhook']['url'] = isset( $input['webhook']['url'] ) ? (string) $input['webhook']['url'] : '';
		}

		Resanyar_Settings::update_section( 'platforms', Resanyar_Settings::sanitize_platforms( $clean ) );

		return rest_ensure_response(
			array(
				'ok'        => true,
				'platforms' => self::settings_payload()['platforms'],
			)
		);
	}

	/**
	 * ذخیره قالب، نوع سایت، برچسب‌ها، ایموجی و فیلدها.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_template( $request ) {
		$allowed = self::manage();
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$input = $request->get_param( 'template' );
		$input = is_array( $input ) ? $input : array();

		$clean = Resanyar_Settings::sanitize_template( $input );

		Resanyar_Settings::update_section( 'site_type', $clean['site_type'] );
		Resanyar_Settings::update_section( 'templates', $clean['templates'] );
		Resanyar_Settings::update_section( 'labels', $clean['labels'] );
		Resanyar_Settings::update_section( 'emoji', $clean['emoji'] );
		Resanyar_Settings::update_section( 'fields', $clean['fields'] );

		if ( $request->has_param( 'bold_title' ) ) {
			$general               = Resanyar_Settings::general();
			$general['bold_title'] = filter_var( $request->get_param( 'bold_title' ), FILTER_VALIDATE_BOOLEAN ) ? 1 : 0;
			Resanyar_Settings::update_section( 'general', Resanyar_Settings::sanitize_general( $general ) );
		}

		$payload = self::settings_payload();

		return rest_ensure_response(
			array(
				'ok'         => true,
				'site_type'  => $payload['site_type'],
				'templates'  => $payload['templates'],
				'labels'     => $payload['labels'],
				'emoji'      => $payload['emoji'],
				'fields'     => $payload['fields'],
				'bold_title' => (int) Resanyar_Settings::get_general( 'bold_title', 1 ),
			)
		);
	}

	/**
	 * ذخیره تنظیمات ربات.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_bot( $request ) {
		$allowed = self::manage();
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$input = $request->get_param( 'bot' );
		$input = is_array( $input ) ? $input : $request->get_params();

		$clean = Resanyar_Settings::sanitize_bot( $input );
		Resanyar_Settings::update_section( 'bot', $clean );

		// اگر ربات فعال است، وب‌هوک و دستورها هم‌زمان ثبت می‌شوند.
		$sync = array();
		if ( ! empty( $clean['enabled'] ) && Resanyar_Bot::configured_api() ) {
			$sync = Resanyar_Bot::sync_webhook();
		}

		return rest_ensure_response(
			array(
				'ok'     => true,
				'bot'    => self::bot_payload(),
				'sync'   => $sync,
			)
		);
	}

	/**
	 * پیش‌نمایش پیام برای یک مطلب.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function preview( $request ) {
		if ( ! SB_Resanyar::is_available() ) {
			return SB_Auth::error( 'sb_resanyar_unavailable', 'ماژول ارسال پیام‌رسان‌ها در این سایت در دسترس نیست.', 503 );
		}

		$post_id  = absint( $request->get_param( 'post_id' ) );
		$template = (string) $request->get_param( 'template' );
		$template = '' !== trim( $template ) ? sanitize_textarea_field( $template ) : '';

		if ( ! $post_id ) {
			// بدون انتخاب مطلب، آخرین مطلب منتشرشده پیش‌نمایش داده می‌شود.
			$latest = get_posts(
				array(
					'post_type'      => Resanyar_Settings::post_types(),
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'orderby'        => 'date',
					'order'          => 'DESC',
					'fields'         => 'ids',
				)
			);
			$post_id = ! empty( $latest ) ? (int) $latest[0] : 0;
		}

		if ( ! $post_id ) {
			return SB_Auth::error( 'sb_resanyar_no_post', 'برای پیش‌نمایش، یک مطلب انتخاب کنید.', 400 );
		}

		$post = self::post( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		if ( '' === $template ) {
			$template = Resanyar_Settings::template();
		}

		$args = array();

		$emoji = $request->get_param( 'emoji' );
		if ( is_string( $emoji ) && '' !== $emoji ) {
			$emoji = json_decode( $emoji, true );
		}
		if ( is_array( $emoji ) ) {
			$args['emoji'] = Resanyar_Settings::sanitize_emoji( $emoji );
		}

		$site_type = sanitize_key( (string) $request->get_param( 'site_type' ) );
		if ( Resanyar_Template::is_site_type( $site_type ) ) {
			$args['site_type'] = $site_type;
		}

		$label_type = isset( $args['site_type'] ) ? $args['site_type'] : Resanyar_Settings::site_type();

		$labels = $request->get_param( 'labels' );
		if ( is_string( $labels ) && '' !== $labels ) {
			$labels = json_decode( $labels, true );
		}
		if ( is_array( $labels ) ) {
			$clean_labels = Resanyar_Settings::sanitize_labels( array( 'labels' => array( $label_type => $labels ) ) );
			$args['labels'] = isset( $clean_labels[ $label_type ] ) ? $clean_labels[ $label_type ] : array();
		}

		$bold = $request->has_param( 'bold_title' )
			? ( filter_var( $request->get_param( 'bold_title' ), FILTER_VALIDATE_BOOLEAN ) ? 1 : 0 )
			: (int) Resanyar_Settings::get_general( 'bold_title', 1 );

		$data               = Resanyar_Fields::collect( $post_id, isset( $args['site_type'] ) ? $args['site_type'] : null );
		$data['title_line'] = Resanyar_Template::title_line( $data, $args );
		$data['caption']    = Resanyar_Template::render( $template, $data, $args );

		$caption_html = '';
		if ( $bold ) {
			$formatted = Resanyar_Template::apply_bold_title( $data['caption'], $data['title_line'] );
			if ( $formatted !== $data['caption'] ) {
				$caption_html = $formatted;
			}
		}

		return rest_ensure_response(
			array(
				'post_id'      => (int) $post_id,
				'caption'      => $data['caption'],
				'caption_html' => $caption_html,
				'length'       => mb_strlen( $data['caption'] ),
				'image_url'    => isset( $data['image_url'] ) ? $data['image_url'] : '',
			)
		);
	}

	/**
	 * تست اتصال یک پلتفرم یا همهٔ پلتفرم‌ها.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function test_connection( $request ) {
		$allowed = self::manage();
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$platform = sanitize_key( (string) $request->get_param( 'platform' ) );
		$manager  = Resanyar_Plugin::instance()->manager;
		$senders  = $manager->all();

		if ( 'all' === $platform ) {
			$keys = array_keys( $senders );
		} elseif ( isset( $senders[ $platform ] ) ) {
			$keys = array( $platform );
		} else {
			return SB_Auth::error( 'sb_resanyar_platform', 'پلتفرم انتخاب‌شده نامعتبر است.', 400 );
		}

		$results = array();
		foreach ( $keys as $key ) {
			$sender = $senders[ $key ];
			$test   = $sender->test_connection();
			$ok     = ! empty( $test['success'] );

			$results[] = array(
				'platform' => $key,
				'name'     => $sender->get_name(),
				'success'  => $ok,
				'message'  => $ok
					? ( isset( $test['message'] ) ? $test['message'] : 'اتصال برقرار است.' )
					: ( isset( $test['error'] ) ? $test['error'] : 'اتصال برقرار نشد.' ),
			);
		}

		return rest_ensure_response( array( 'results' => $results ) );
	}

	/**
	 * ارسال آزمایشی یک مطلب.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function test_send( $request ) {
		$allowed = self::manage();
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$post_id  = absint( $request->get_param( 'post_id' ) );
		$platform = sanitize_key( (string) $request->get_param( 'platform' ) );
		$manager  = Resanyar_Plugin::instance()->manager;

		if ( ! $post_id || '' === $platform || ! $manager->get( $platform ) ) {
			return SB_Auth::error( 'sb_resanyar_invalid', 'مطلب یا پلتفرم انتخاب‌شده نامعتبر است.', 400 );
		}

		$result = Resanyar_Dispatcher::send_now( $post_id, $platform, 'test' );

		if ( ! empty( $result['success'] ) ) {
			return rest_ensure_response(
				array(
					'ok'      => true,
					'message' => 'پیام آزمایشی با موفقیت ارسال شد.',
					'status'  => $manager->post_status( $post_id ),
				)
			);
		}

		return SB_Auth::error(
			'sb_resanyar_send_failed',
			isset( $result['error'] ) ? $result['error'] : 'ارسال ناموفق بود.',
			400
		);
	}

	/**
	 * ارسال فوری مطلب به یک یا همهٔ پلتفرم‌ها.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function send( $request ) {
		$allowed = self::manage();
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$post_id  = absint( $request->get_param( 'post_id' ) );
		$platform = sanitize_key( (string) $request->get_param( 'platform' ) );
		$manager  = Resanyar_Plugin::instance()->manager;

		if ( ! $post_id || '' === $platform ) {
			return SB_Auth::error( 'sb_resanyar_invalid', 'پارامترهای درخواست نامعتبر است.', 400 );
		}

		$post = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_type, Resanyar_Settings::post_types(), true ) ) {
			return SB_Auth::error( 'sb_resanyar_no_post', 'مطلب یافت نشد.', 404 );
		}

		if ( 'all' === $platform ) {
			$platforms = array();
			foreach ( $manager->all() as $key => $sender ) {
				if ( $sender->is_enabled() && $sender->is_send_enabled_for_post( $post_id ) ) {
					$platforms[] = $key;
				}
			}
			if ( empty( $platforms ) ) {
				return SB_Auth::error( 'sb_resanyar_no_platform', 'هیچ پلتفرم فعالی برای ارسال وجود ندارد.', 400 );
			}
		} else {
			if ( ! $manager->get( $platform ) ) {
				return SB_Auth::error( 'sb_resanyar_platform', 'پلتفرم انتخاب‌شده نامعتبر است.', 400 );
			}
			$platforms = array( $platform );
		}

		$results = array();
		foreach ( $platforms as $key ) {
			$sender = $manager->get( $key );
			if ( ! $sender ) {
				continue;
			}

			$result    = Resanyar_Dispatcher::send_now( $post_id, $key, 'manual' );
			$results[] = array(
				'platform' => $key,
				'name'     => $sender->get_name(),
				'success'  => ! empty( $result['success'] ),
				'message'  => ! empty( $result['success'] )
					? 'با موفقیت ارسال شد.'
					: ( isset( $result['error'] ) ? $result['error'] : 'خطای نامشخص' ),
			);
		}

		return rest_ensure_response(
			array(
				'ok'      => true,
				'results' => $results,
				'status'  => $manager->post_status( $post_id ),
			)
		);
	}

	/**
	 * جانمایی داده‌های یک مطلب برای ویرایشگر.
	 *
	 * @param WP_Post $post مطلب.
	 * @return array
	 */
	private static function post_payload( $post ) {
		$manager = Resanyar_Plugin::instance()->manager;
		$status  = $manager->post_status( $post->ID );
		$rows    = array();

		foreach ( $manager->all() as $key => $sender ) {
			$info = isset( $status[ $key ] ) ? $status[ $key ] : array(
				'state' => 'idle',
				'label' => '',
				'note'  => '',
				'name'  => $sender->get_name(),
			);

			$rows[] = array(
				'key'         => $key,
				'name'        => $sender->get_name(),
				'monogram'    => $sender->get_monogram(),
				'enabled'     => $sender->is_enabled(),
				'active'      => $sender->is_send_enabled_for_post( $post->ID ),
				'state'       => $info['state'],
				'label'       => $info['label'],
				'note'        => isset( $info['note'] ) ? $info['note'] : '',
			);
		}

		$schedule = Resanyar_Dispatcher::get_schedule_time( $post->ID );
		$next_ts  = 0;
		foreach ( $manager->all() as $key => $sender ) {
			if ( ! $sender->is_enabled() || ! $sender->is_send_enabled_for_post( $post->ID ) || $sender->is_already_sent( $post->ID ) ) {
				continue;
			}
			$next = (int) Resanyar_Dispatcher::next_scheduled( $post->ID, $key );
			if ( $next > 0 && ( 0 === $next_ts || $next < $next_ts ) ) {
				$next_ts = $next;
			}
		}

		return array(
			'id'              => (int) $post->ID,
			'title'           => wp_strip_all_tags( get_the_title( $post ) ),
			'date'            => get_the_date( '', $post ),
			'status'          => $post->post_status,
			'is_published'    => 'publish' === $post->post_status,
			'supports'        => in_array( $post->post_type, Resanyar_Settings::post_types(), true ),
			'platforms'       => $rows,
			'can_send'        => current_user_can( 'manage_options' ),
			'schedule_at'     => $schedule > 0 ? wp_date( 'Y-m-d\TH:i', $schedule ) : '',
			'schedule_ts'     => (int) $schedule,
			'next_send_ts'    => (int) $next_ts,
			'server_now'      => time(),
		);
	}

	/**
	 * وضعیت ارسال یک مطلب.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function post_status( $request ) {
		if ( ! SB_Resanyar::is_available() ) {
			return SB_Auth::error( 'sb_resanyar_unavailable', 'ماژول ارسال پیام‌رسان‌ها در این سایت در دسترس نیست.', 503 );
		}

		$post = self::post( absint( $request->get_param( 'id' ) ) );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		return rest_ensure_response(
			array(
				'status' => Resanyar_Plugin::instance()->manager->post_status( $post->ID ),
			)
		);
	}

	/**
	 * جزئیات یک مطلب همراه پلتفرم‌ها و زمان‌بندی.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function post_detail( $request ) {
		if ( ! SB_Resanyar::is_available() ) {
			return SB_Auth::error( 'sb_resanyar_unavailable', 'ماژول ارسال پیام‌رسان‌ها در این سایت در دسترس نیست.', 503 );
		}

		$post = self::post( absint( $request->get_param( 'id' ) ) );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		return rest_ensure_response( self::post_payload( $post ) );
	}

	/**
	 * ذخیرهٔ پلتفرم‌های فعال هر مطلب و زمان ارسال دلخواه.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function post_schedule( $request ) {
		$allowed = self::manage();
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$post = self::post( absint( $request->get_param( 'id' ) ) );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$manager  = Resanyar_Plugin::instance()->manager;
		$selected = $request->get_param( 'platforms' );
		$changed  = false;

		if ( is_array( $selected ) ) {
			foreach ( $manager->all() as $key => $sender ) {
				if ( ! array_key_exists( $key, $selected ) ) {
					continue;
				}
				$value    = filter_var( $selected[ $key ], FILTER_VALIDATE_BOOLEAN ) ? '1' : '0';
				$previous = get_post_meta( $post->ID, '_resanyar_send_' . $key, true );
				$previous = ( '' === $previous || false === $previous ) ? '1' : (string) $previous;
				if ( $previous !== $value ) {
					$changed = true;
				}
				update_post_meta( $post->ID, '_resanyar_send_' . $key, $value );
			}
		}

		$raw = trim( (string) $request->get_param( 'schedule_at' ) );

		$timestamp = 0;
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})(?::\d{2})?$/', $raw, $matches ) ) {
			$parsed = resanyar_local_timestamp( $matches[1] . ' ' . $matches[2] . ':00' );
			if ( $parsed > time() ) {
				$timestamp = (int) $parsed;
			}
		}

		$previous = Resanyar_Dispatcher::get_schedule_time( $post->ID );

		if ( $timestamp > 0 ) {
			update_post_meta( $post->ID, Resanyar_Dispatcher::SCHEDULE_META, $timestamp );
		} else {
			delete_post_meta( $post->ID, Resanyar_Dispatcher::SCHEDULE_META );
		}

		if ( ( $timestamp !== $previous || $changed ) && 'publish' === get_post_status( $post->ID ) ) {
			Resanyar_Dispatcher::reschedule_post( $post->ID );
		}

		return rest_ensure_response(
			array(
				'ok'   => true,
				'post' => self::post_payload( $post ),
			)
		);
	}

	/**
	 * جست‌وجوی مطالب منتشرشده.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function search_posts( $request ) {
		if ( ! SB_Resanyar::is_available() ) {
			return SB_Auth::error( 'sb_resanyar_unavailable', 'ماژول ارسال پیام‌رسان‌ها در این سایت در دسترس نیست.', 503 );
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'دسترسی مجاز نیست.', 403 );
		}

		$search = sanitize_text_field( (string) $request->get_param( 's' ) );

		$query = new WP_Query(
			array(
				'post_type'           => Resanyar_Settings::post_types(),
				'post_status'         => 'publish',
				's'                   => $search,
				'posts_per_page'      => 15,
				'orderby'             => 'date',
				'order'               => 'DESC',
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			)
		);

		$items = array();
		foreach ( $query->posts as $item ) {
			$items[] = array(
				'id'    => (int) $item->ID,
				'title' => wp_strip_all_tags( get_the_title( $item ) ),
				'date'  => get_the_date( '', $item ),
			);
		}

		return rest_ensure_response( array( 'items' => $items ) );
	}

	/**
	 * آمار ارسال.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function stats( $request ) {
		if ( ! SB_Resanyar::is_available() ) {
			return SB_Auth::error( 'sb_resanyar_unavailable', 'ماژول ارسال پیام‌رسان‌ها در این سایت در دسترس نیست.', 503 );
		}

		$platform = sanitize_key( (string) $request->get_param( 'platform' ) );
		$status   = sanitize_key( (string) $request->get_param( 'status' ) );
		$page     = max( 1, absint( $request->get_param( 'page' ) ) );
		$per_page = absint( $request->get_param( 'per_page' ) );
		$per_page = $per_page > 0 ? min( $per_page, 100 ) : Resanyar_Stats::PER_PAGE;

		$result  = Resanyar_Stats::query(
			array(
				'platform' => $platform,
				'status'   => in_array( $status, array( 'success', 'error' ), true ) ? $status : '',
				'page'     => $page,
				'per_page' => $per_page,
			)
		);

		$names = self::platform_names();
		$rows  = array();

		foreach ( $result['rows'] as $row ) {
			$rows[] = array(
				'id'           => isset( $row['id'] ) ? (int) $row['id'] : 0,
				'post_id'      => isset( $row['post_id'] ) ? (int) $row['post_id'] : 0,
				'post_title'   => isset( $row['post_title'] ) ? (string) $row['post_title'] : '',
				'platform'     => isset( $row['platform'] ) ? (string) $row['platform'] : '',
				'platform_name'=> isset( $row['platform'] ) && isset( $names[ $row['platform'] ] ) ? $names[ $row['platform'] ] : ( isset( $row['platform'] ) ? (string) $row['platform'] : '' ),
				'status'       => isset( $row['status'] ) ? (string) $row['status'] : '',
				'context'      => isset( $row['context'] ) ? (string) $row['context'] : '',
				'message'      => isset( $row['message'] ) ? (string) $row['message'] : '',
				'created_at'   => isset( $row['created_at'] ) ? (string) $row['created_at'] : '',
				'time'         => ! empty( $row['created_at'] ) ? mysql2date( 'Y-m-d H:i', $row['created_at'] ) : '',
			);
		}

		$summary = array();
		foreach ( Resanyar_Stats::summary() as $key => $counts ) {
			$summary[] = array(
				'platform' => $key,
				'name'     => isset( $names[ $key ] ) ? $names[ $key ] : $key,
				'success'  => isset( $counts['success'] ) ? (int) $counts['success'] : 0,
				'error'    => isset( $counts['error'] ) ? (int) $counts['error'] : 0,
			);
		}

		return rest_ensure_response(
			array(
				'items'    => $rows,
				'total'    => (int) $result['total'],
				'pages'    => (int) $result['pages'],
				'page'     => $page,
				'totals'   => Resanyar_Stats::totals(),
				'summary'  => $summary,
				'platforms'=> $names,
			)
		);
	}

	/**
	 * چند ردیف آخر آمار.
	 *
	 * @return array
	 */
	private static function recent_stats() {
		$names = self::platform_names();
		$rows  = array();

		foreach ( Resanyar_Stats::recent( 5 ) as $row ) {
			$rows[] = array(
				'id'            => isset( $row['id'] ) ? (int) $row['id'] : 0,
				'post_id'       => isset( $row['post_id'] ) ? (int) $row['post_id'] : 0,
				'post_title'    => isset( $row['post_title'] ) ? (string) $row['post_title'] : '',
				'platform'      => isset( $row['platform'] ) ? (string) $row['platform'] : '',
				'platform_name' => isset( $row['platform'] ) && isset( $names[ $row['platform'] ] ) ? $names[ $row['platform'] ] : '',
				'status'        => isset( $row['status'] ) ? (string) $row['status'] : '',
				'message'       => isset( $row['message'] ) ? (string) $row['message'] : '',
				'time'          => ! empty( $row['created_at'] ) ? mysql2date( 'Y-m-d H:i', $row['created_at'] ) : '',
			);
		}

		return $rows;
	}

	/**
	 * پاک‌کردن آمار.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function clear_stats( $request ) {
		$allowed = self::manage();
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		Resanyar_Stats::delete_all();

		return rest_ensure_response(
			array(
				'ok'    => true,
				'totals'=> Resanyar_Stats::totals(),
			)
		);
	}

	/**
	 * فهرست لاگ‌ها.
	 *
	 * @param int $limit حداکثر تعداد.
	 * @return array
	 */
	private static function logs_payload( $limit = 300 ) {
		$names = self::platform_names();
		$items = array();
		$all   = Resanyar_Logger::all();

		foreach ( array_slice( $all, 0, max( 1, (int) $limit ) ) as $entry ) {
			$platform = isset( $entry['platform'] ) ? (string) $entry['platform'] : '';
			$level    = isset( $entry['level'] ) ? (string) $entry['level'] : 'info';

			$items[] = array(
				'time'          => isset( $entry['time'] ) ? (int) $entry['time'] : 0,
				'time_label'    => ! empty( $entry['time'] ) ? wp_date( 'Y-m-d H:i', (int) $entry['time'] ) : '',
				'level'         => $level,
				'level_label'   => Resanyar_Logger::level_label( $level ),
				'platform'      => $platform,
				'platform_name' => isset( $names[ $platform ] ) ? $names[ $platform ] : $platform,
				'message'       => isset( $entry['message'] ) ? (string) $entry['message'] : '',
			);
		}

		return $items;
	}

	/**
	 * لاگ‌های رسانیار.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function logs( $request ) {
		if ( ! SB_Resanyar::is_available() ) {
			return SB_Auth::error( 'sb_resanyar_unavailable', 'ماژول ارسال پیام‌رسان‌ها در این سایت در دسترس نیست.', 503 );
		}

		$all = Resanyar_Logger::all();

		return rest_ensure_response(
			array(
				'items' => self::logs_payload( 300 ),
				'total' => count( $all ),
			)
		);
	}

	/**
	 * پاک‌کردن لاگ‌ها.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function clear_logs( $request ) {
		$allowed = self::manage();
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		Resanyar_Logger::clear();

		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * ردیف‌های وضعیت اتصال و وب‌هوک ربات.
	 *
	 * @param Resanyar_Bot_Api $api کلاینت ربات.
	 * @return array
	 */
	private static function bot_status_rows( $api ) {
		$rows = array();

		$me = $api->get_me();
		if ( ! empty( $me['success'] ) && is_array( $me['data'] ) ) {
			$username = isset( $me['data']['username'] ) ? (string) $me['data']['username'] : '';
			$name     = isset( $me['data']['first_name'] ) ? (string) $me['data']['first_name'] : '';
			$rows[]   = array(
				'name'    => 'اتصال به پیام‌رسان',
				'success' => true,
				'message' => trim( $name . ( '' !== $username ? ' (@' . $username . ')' : '' ) ),
			);
		} else {
			$rows[] = array(
				'name'    => 'اتصال به پیام‌رسان',
				'success' => false,
				'message' => isset( $me['error'] ) ? (string) $me['error'] : 'اتصال برقرار نشد.',
			);
		}

		$info    = $api->get_webhook_info();
		$current = Resanyar_Bot::configured_webhook_url();

		if ( empty( $info['success'] ) || ! is_array( $info['data'] ) ) {
			$rows[] = array(
				'name'    => 'وضعیت وب‌هوک',
				'success' => false,
				'message' => isset( $info['error'] ) ? (string) $info['error'] : 'وضعیت وب‌هوک دریافت نشد.',
			);
			return $rows;
		}

		$data       = $info['data'];
		$registered = isset( $data['url'] ) ? (string) $data['url'] : '';
		$pending    = isset( $data['pending_update_count'] ) ? (int) $data['pending_update_count'] : 0;

		if ( '' === $registered ) {
			$rows[] = array(
				'name'    => 'وضعیت وب‌هوک',
				'success' => false,
				'message' => 'در پیام‌رسان وب‌هوکی ثبت نشده است؛ دکمهٔ «ثبت وب‌هوک» را بزنید.',
			);
			return $rows;
		}

		$parts = array(
			sprintf( 'آدرس ثبت‌شده: %s', self::mask_secret( $registered ) ),
			sprintf( 'پیام‌های در انتظار پردازش: %d', $pending ),
		);

		if ( ! empty( $data['last_error_message'] ) ) {
			$parts[] = sprintf( 'آخرین خطای پیام‌رسان: %s', (string) $data['last_error_message'] );
		}

		$matches = self::same_webhook( $registered, $current );
		if ( ! $matches ) {
			$parts[] = 'آدرس ثبت‌شده با آدرس این سایت یکی نیست؛ دکمهٔ «ثبت وب‌هوک» را بزنید.';
		}

		$rows[] = array(
			'name'    => 'وضعیت وب‌هوک',
			'success' => $matches,
			'message' => implode( ' — ', $parts ),
		);

		return $rows;
	}

	/**
	 * تست نقطهٔ پایانی وب‌هوک.
	 *
	 * @return array
	 */
	private static function bot_ping_row() {
		$url = Resanyar_Bot::configured_webhook_url();
		if ( '' === $url ) {
			return array(
				'name'    => 'تست نقطهٔ پایانی وب‌هوک',
				'success' => false,
				'message' => 'پلتفرم یا کد امنیتی وب‌هوک تنظیم نشده است.',
			);
		}

		$response = Resanyar_Http::post_json( $url, new stdClass(), array( 'timeout' => 15 ) );
		$ok       = ! empty( $response['ok'] ) && 200 === (int) $response['code'];

		return array(
			'name'    => 'تست نقطهٔ پایانی وب‌هوک',
			'success' => $ok,
			'message' => $ok
				? 'آدرس وب‌هوک از اینترنت در دسترس است و کد امنیتی را می‌پذیرد.'
				: sprintf(
					'پاسخ درست دریافت نشد؛ ممکن است افزونهٔ امنیتی، کش یا قواعد سرور جلوی درخواست‌ها را بگیرد. جزئیات: %s',
					! empty( $response['error'] ) ? (string) $response['error'] : ( 'HTTP ' . (int) $response['code'] )
				),
		);
	}

	/**
	 * اولین گفت‌وگو یا کاربر مجاز برای پیام آزمایشی.
	 *
	 * @return string
	 */
	private static function bot_allowed_target() {
		$bot   = Resanyar_Settings::bot();
		$chats = Resanyar_Settings::sanitize_id_list( isset( $bot['allowed_chats'] ) ? $bot['allowed_chats'] : '' );
		if ( ! empty( $chats ) ) {
			return (string) $chats[0];
		}
		$users = Resanyar_Settings::sanitize_id_list( isset( $bot['allowed_users'] ) ? $bot['allowed_users'] : '' );

		return ! empty( $users ) ? (string) $users[0] : '';
	}

	/**
	 * مقایسهٔ دو آدرس وب‌هوک بدون در نظر گرفتن کد امنیتی.
	 *
	 * @param string $a آدرس.
	 * @param string $b آدرس.
	 * @return bool
	 */
	private static function same_webhook( $a, $b ) {
		if ( '' === $a || '' === $b ) {
			return false;
		}
		$base_a = strtok( $a, '?' );
		$base_b = strtok( $b, '?' );

		return untrailingslashit( (string) $base_a ) === untrailingslashit( (string) $base_b );
	}

	/**
	 * عملیات وب‌هوک و ربات.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function bot_action( $request ) {
		$allowed = self::manage();
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$op = sanitize_key( (string) $request->get_param( 'op' ) );
		if ( ! in_array( $op, array( 'status', 'set', 'delete', 'test', 'sendmenu', 'testcomment' ), true ) ) {
			return SB_Auth::error( 'sb_resanyar_invalid', 'درخواست نامعتبر است.', 400 );
		}

		if ( 'testcomment' === $op ) {
			$bot  = Resanyar_Plugin::instance()->bot;
			$rows = ( $bot && $bot->comments )
				? $bot->comments->test_notification()
				: array(
					array(
						'name'    => 'تست اطلاع‌رسانی دیدگاه',
						'success' => false,
						'message' => 'ماژول دیدگاه‌ها در دسترس نیست.',
					),
				);

			return rest_ensure_response( array( 'rows' => $rows ) );
		}

		$api = Resanyar_Bot::configured_api();
		if ( ! $api ) {
			return rest_ensure_response(
				array(
					'rows' => array(
						array(
							'name'    => 'ربات آماده نیست',
							'success' => false,
							'message' => 'ابتدا ربات را فعال کنید، پلتفرم را انتخاب کنید، توکن پلتفرم را در صفحهٔ پلتفرم‌ها وارد کنید و تنظیمات را ذخیره کنید.',
						),
					),
				)
			);
		}

		$rows = array();

		if ( 'set' === $op ) {
			$sync   = Resanyar_Bot::sync_webhook();
			$rows[] = array(
				'name'    => 'ثبت وب‌هوک و دستورها',
				'success' => ! empty( $sync['ok'] ),
				'message' => ! empty( $sync['ok'] )
					? 'آدرس وب‌هوک و منوی دستورها در پیام‌رسان ثبت شد.'
					: $sync['error'],
			);
			$rows = array_merge( $rows, self::bot_status_rows( $api ) );
		} elseif ( 'delete' === $op ) {
			$result = $api->delete_webhook();
			$rows[] = array(
				'name'    => 'حذف وب‌هوک',
				'success' => ! empty( $result['success'] ),
				'message' => ! empty( $result['success'] )
					? 'وب‌هوک حذف شد؛ دیگر پیامی به سایت فرستاده نمی‌شود.'
					: ( isset( $result['error'] ) ? $result['error'] : 'حذف وب‌هوک ناموفق بود.' ),
			);
		} elseif ( 'test' === $op ) {
			$rows   = self::bot_status_rows( $api );
			$rows[] = self::bot_ping_row();
		} elseif ( 'sendmenu' === $op ) {
			$target = self::bot_allowed_target();
			if ( ! $target ) {
				$rows[] = array(
					'name'    => 'ارسال منوی دکمه‌ای',
					'success' => false,
					'message' => 'ابتدا شناسهٔ کاربر یا گفت‌وگوی مجاز را وارد و ذخیره کنید تا پیام تست به آن ارسال شود.',
				);
			} else {
				$bot    = Resanyar_Plugin::instance()->bot;
				$result = $bot ? $bot->send_main_menu( $api, $target ) : array(
					'success' => false,
					'error'   => 'ربات در دسترس نیست.',
				);
				$rows[] = array(
					'name'    => 'ارسال منوی دکمه‌ای',
					'success' => ! empty( $result['success'] ),
					'message' => ! empty( $result['success'] )
						? sprintf( 'منوی دکمه‌ای به گفت‌وگوی %s فرستاده شد؛ پیام‌رسان را باز کنید.', (string) $target )
						: ( isset( $result['error'] ) ? $result['error'] : 'ارسال پیام ناموفق بود.' ),
				);
			}
		} else {
			$rows = self::bot_status_rows( $api );
		}

		return rest_ensure_response( array( 'rows' => $rows ) );
	}
}
