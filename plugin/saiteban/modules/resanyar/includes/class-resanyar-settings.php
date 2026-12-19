<?php
/**
 * Settings storage and sanitization.
 *
 * All plugin settings live in a single option as an associative array.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings repository.
 */
class Resanyar_Settings {

	const OPTION = 'resanyar_settings';

	/**
	 * Platform keys managed by the plugin.
	 *
	 * @return string[]
	 */
	public static function platform_keys() {
		return array( 'eitaa', 'bale', 'telegram', 'rubika', 'soroush', 'webhook' );
	}

	/**
	 * Platforms that provide a Telegram-compatible bot API (used by the bot module).
	 *
	 * @return string[]
	 */
	public static function bot_platform_keys() {
		return array( 'bale', 'telegram' );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		$platform_defaults = array(
			'enabled'     => 0,
			'token'       => '',
			'chat_id'     => '',
			'channels'    => array(),
			'delay'       => 30,
			'disable_ssl' => 0,
		);

		$platforms = array();
		foreach ( self::platform_keys() as $key ) {
			$platforms[ $key ] = $platform_defaults;
		}
		$platforms['telegram']['proxy_enabled'] = 0;
		$platforms['telegram']['proxy_url']     = '';
		$platforms['webhook']['url']            = '';

		$templates = array();
		foreach ( Resanyar_Template::site_types() as $type => $info ) {
			$templates[ $type ] = $info['default'];
		}

		return array(
			'general'   => array(
				'post_types'      => array( 'post' ),
				'send_on_update'  => 0,
				'footer_text'     => '',
				'website_url'     => '',
				'link_format'     => 'site_id',
				'send_image'      => 1,
				'bold_title'      => 1,
				'max_description' => 1200,
				'debug_mode'      => 0,
				'retry_enabled'   => 1,
				'retry_max'       => 3,
				'notify_errors'   => 1,
			),
			'bot'       => array(
				'enabled'             => 0,
				'platform'            => '',
				'allowed_users'       => '',
				'allowed_chats'       => '',
				'webhook_secret'      => '',
				'publish_enabled'     => 1,
				'publish_post_type'   => 'post',
				'publish_taxonomy'    => '',
				'publish_status'      => 'draft',
				'publish_categories'  => 12,
				'comments_enabled'    => 0,
				'comments_mode'       => 'buttons',
				'comments_status'     => 'all',
				'author'              => 0,
			),
			'site_type' => '',
			'templates' => $templates,
			'labels'    => Resanyar_Template::label_defaults_by_type(),
			'emoji'     => Resanyar_Template::emoji_defaults(),
			'fields'    => array(
				'title'       => array(
					'source'   => 'auto',
					'meta_key' => '',
				),
				'description' => array(
					'source'   => 'auto',
					'meta_key' => '',
				),
				'image'       => array(
					'source'   => 'auto',
					'meta_key' => '',
				),
			),
			'platforms' => $platforms,
		);
	}

	/**
	 * Cached settings for the current request.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Clear the in-request cache.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		self::$cache = null;
	}

	/**
	 * Get all settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$settings = self::merge( self::defaults(), $saved );

		// Migrate the single template stored by versions before 1.1.0.
		if ( empty( $saved['templates'] ) && ! empty( $saved['template'] ) && is_string( $saved['template'] ) ) {
			$legacy_type = isset( $saved['site_type'] ) ? (string) $saved['site_type'] : '';
			$legacy_type = self::resolve_site_type( $legacy_type );
			$settings['templates'][ $legacy_type ] = $saved['template'];
		}

		// Upgrade untouched version 1.1 templates to the new ACF-ready defaults.
		foreach ( Resanyar_Template::legacy_defaults() as $legacy_type => $legacy_template ) {
			if ( isset( $settings['templates'][ $legacy_type ] ) && trim( (string) $settings['templates'][ $legacy_type ] ) === trim( $legacy_template ) ) {
				$settings['templates'][ $legacy_type ] = Resanyar_Template::default_template( $legacy_type );
			}
		}

		self::$cache = $settings;

		return self::$cache;
	}

	/**
	 * Recursively merge saved values onto defaults, keeping only known keys.
	 *
	 * @param array $defaults Default values.
	 * @param array $saved    Saved values.
	 * @return array
	 */
	private static function merge( array $defaults, array $saved ) {
		$result = $defaults;

		foreach ( $defaults as $key => $default_value ) {
			if ( ! array_key_exists( $key, $saved ) ) {
				continue;
			}

			$saved_value = $saved[ $key ];

			if ( is_array( $default_value ) && is_array( $saved_value ) ) {
				// List values (such as post_types) are replaced, not merged.
				if ( self::is_list( $default_value ) ) {
					$result[ $key ] = $saved_value;
				} elseif ( 0 === count( $default_value ) ) {
					$result[ $key ] = $saved_value;
				} else {
					$result[ $key ] = self::merge( $default_value, $saved_value );
				}
			} else {
				$result[ $key ] = $saved_value;
			}
		}

		return $result;
	}

	/**
	 * Whether an array is a sequential list.
	 *
	 * @param array $array Array to test.
	 * @return bool
	 */
	private static function is_list( array $array ) {
		return array_keys( $array ) === range( 0, count( $array ) - 1 );
	}

	/**
	 * Get the general section.
	 *
	 * @return array
	 */
	public static function general() {
		$all = self::all();
		return $all['general'];
	}

	/**
	 * Get a single general value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	public static function get_general( $key, $default = null ) {
		$general = self::general();
		return array_key_exists( $key, $general ) ? $general[ $key ] : $default;
	}

	/**
	 * Get supported post types.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = self::get_general( 'post_types', array( 'post' ) );
		if ( ! is_array( $types ) ) {
			$types = array( 'post' );
		}
		$types = array_values( array_filter( array_map( 'sanitize_key', $types ) ) );

		return $types ? $types : array( 'post' );
	}

	/**
	 * Resolve a site type key, falling back to the automatically detected type.
	 *
	 * @param string $type Stored site type key.
	 * @return string
	 */
	public static function resolve_site_type( $type = '' ) {
		$type = sanitize_key( (string) $type );
		if ( Resanyar_Template::is_site_type( $type ) ) {
			return $type;
		}

		return Resanyar_Template::detect_site_type();
	}

	/**
	 * Active site type (news|movie|music|shop|blog).
	 *
	 * @return string
	 */
	public static function site_type() {
		$all = self::all();
		return self::resolve_site_type( isset( $all['site_type'] ) ? $all['site_type'] : '' );
	}

	/**
	 * Configured emoji per item, merged with built-in defaults.
	 *
	 * @return array<string, string>
	 */
	public static function emoji_settings() {
		$all   = self::all();
		$saved = isset( $all['emoji'] ) && is_array( $all['emoji'] ) ? $all['emoji'] : array();

		return array_merge( Resanyar_Template::emoji_defaults(), $saved );
	}

	/**
	 * All site-type templates, with defaults filled in for empty values.
	 *
	 * @return array<string, string>
	 */
	public static function templates() {
		$all       = self::all();
		$templates = array();

		foreach ( Resanyar_Template::site_types() as $type => $info ) {
			$value              = isset( $all['templates'][ $type ] ) ? (string) $all['templates'][ $type ] : '';
			$templates[ $type ] = '' !== trim( $value ) ? $value : $info['default'];
		}

		return $templates;
	}

	/**
	 * Get the caption template.
	 *
	 * @param string|null $type Optional site type; defaults to the active one.
	 * @return string
	 */
	public static function template( $type = null ) {
		$type      = null === $type ? self::site_type() : self::resolve_site_type( $type );
		$templates = self::templates();

		return isset( $templates[ $type ] ) ? $templates[ $type ] : Resanyar_Template::default_template( $type );
	}

	/**
	 * Labels configured for a site type, merged with that type's defaults.
	 *
	 * @param string|null $type Site type; defaults to the active one.
	 * @return array<string, string>
	 */
	public static function label_settings( $type = null ) {
		$type     = null === $type || '' === $type ? self::site_type() : self::resolve_site_type( $type );
		$all      = self::all();
		$defaults = Resanyar_Template::label_defaults_by_type();
		$default  = isset( $defaults[ $type ] ) ? $defaults[ $type ] : array();
		$saved    = isset( $all['labels'][ $type ] ) && is_array( $all['labels'][ $type ] ) ? $all['labels'][ $type ] : array();

		return array_merge( $default, $saved );
	}

	/**
	 * Get field mapping settings.
	 *
	 * @return array
	 */
	public static function fields() {
		$all = self::all();
		return $all['fields'];
	}

	/**
	 * Get configuration for one platform merged with defaults.
	 *
	 * @param string $platform Platform key.
	 * @return array
	 */
	public static function platform( $platform ) {
		$all       = self::all();
		$platforms = $all['platforms'];
		if ( isset( $platforms[ $platform ] ) ) {
			return $platforms[ $platform ];
		}

		$defaults = self::defaults();
		return isset( $defaults['platforms'][ $platform ] ) ? $defaults['platforms'][ $platform ] : array();
	}

	/**
	 * Bot module settings.
	 *
	 * @return array
	 */
	public static function bot() {
		$all = self::all();
		return isset( $all['bot'] ) && is_array( $all['bot'] ) ? $all['bot'] : array();
	}

	/**
	 * Get a single bot setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	public static function get_bot( $key, $default = null ) {
		$bot = self::bot();
		return array_key_exists( $key, $bot ) ? $bot[ $key ] : $default;
	}

	/**
	 * Normalized channel list of a platform. Falls back to the legacy single
	 * chat_id field so settings saved by older versions keep working.
	 *
	 * @param string $platform Platform key.
	 * @return array<int, array{chat_id:string,label:string}>
	 */
	public static function platform_channels( $platform ) {
		$config   = self::platform( $platform );
		$channels = array();
		$seen     = array();

		if ( isset( $config['channels'] ) && is_array( $config['channels'] ) ) {
			foreach ( $config['channels'] as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$chat_id = isset( $row['chat_id'] ) ? trim( sanitize_text_field( (string) $row['chat_id'] ) ) : '';
				if ( '' === $chat_id || isset( $seen[ $chat_id ] ) ) {
					continue;
				}
				$seen[ $chat_id ]    = true;
				$channels[]          = array(
					'chat_id' => $chat_id,
					'label'   => isset( $row['label'] ) ? trim( sanitize_text_field( (string) $row['label'] ) ) : '',
				);
			}
		}

		if ( empty( $channels ) && ! empty( $config['chat_id'] ) ) {
			$chat_id = trim( sanitize_text_field( (string) $config['chat_id'] ) );
			if ( '' !== $chat_id ) {
				$channels[] = array(
					'chat_id' => $chat_id,
					'label'   => '',
				);
			}
		}

		return $channels;
	}

	/**
	 * Replace a top-level section and persist.
	 *
	 * @param string $section Section key (general, fields, template, platforms).
	 * @param mixed  $value   New value.
	 * @return void
	 */
	public static function update_section( $section, $value ) {
		$all              = self::all();
		$all[ $section ]  = $value;
		update_option( self::OPTION, $all );
		self::flush_cache();
	}

	/**
	 * Sanitize general settings from form input.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize_general( array $input ) {
		$public_types = get_post_types( array( 'public' => true ), 'names' );
		unset( $public_types['attachment'] );

		$post_types = array();
		if ( isset( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			foreach ( $input['post_types'] as $type ) {
				$type = sanitize_key( $type );
				if ( isset( $public_types[ $type ] ) ) {
					$post_types[] = $type;
				}
			}
		}
		$post_types = array_values( array_unique( $post_types ) );
		if ( empty( $post_types ) ) {
			$post_types = array( 'post' );
		}

		$max_description = isset( $input['max_description'] ) ? absint( $input['max_description'] ) : 1200;
		$max_description = min( $max_description, 5000 );

		$link_format = isset( $input['link_format'] ) ? sanitize_key( $input['link_format'] ) : 'site_id';
		if ( ! in_array( $link_format, array( 'site_id', 'wp_short', 'permalink' ), true ) ) {
			$link_format = 'site_id';
		}

		// The bold option is managed on the template page; keep it when the
		// general settings form (which does not contain it) is submitted.
		$current    = self::general();
		$bold_title = array_key_exists( 'bold_title', $input )
			? ( empty( $input['bold_title'] ) ? 0 : 1 )
			: ( isset( $current['bold_title'] ) ? (int) $current['bold_title'] : 1 );

		$retry_max = isset( $input['retry_max'] ) ? absint( $input['retry_max'] ) : 3;
		$retry_max = max( 1, min( 10, $retry_max ) );

		return array(
			'post_types'      => $post_types,
			'send_on_update'  => empty( $input['send_on_update'] ) ? 0 : 1,
			'footer_text'     => isset( $input['footer_text'] ) ? sanitize_textarea_field( $input['footer_text'] ) : '',
			'website_url'     => isset( $input['website_url'] ) ? untrailingslashit( esc_url_raw( trim( (string) $input['website_url'] ) ) ) : '',
			'link_format'     => $link_format,
			'send_image'      => empty( $input['send_image'] ) ? 0 : 1,
			'bold_title'      => $bold_title,
			'max_description' => $max_description,
			'debug_mode'      => empty( $input['debug_mode'] ) ? 0 : 1,
			// The general form always renders these checkboxes, so a missing key
			// in the submitted form means the box was unchecked.
			'retry_enabled'   => empty( $input['retry_enabled'] ) ? 0 : 1,
			'retry_max'       => $retry_max,
			'notify_errors'   => empty( $input['notify_errors'] ) ? 0 : 1,
		);
	}

	/**
	 * Sanitize platform settings from form input.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize_platforms( array $input ) {
		$clean = array();

		foreach ( self::platform_keys() as $key ) {
			$row    = isset( $input[ $key ] ) && is_array( $input[ $key ] ) ? $input[ $key ] : array();
			$saved  = self::platform( $key );
			$delay  = isset( $row['delay'] ) ? absint( $row['delay'] ) : ( isset( $saved['delay'] ) ? (int) $saved['delay'] : 30 );
			$delay  = min( $delay, DAY_IN_SECONDS );
			$channels = self::sanitize_channels( $row, $saved );

			$clean[ $key ] = array(
				'enabled'     => empty( $row['enabled'] ) ? 0 : 1,
				'token'       => isset( $row['token'] ) ? sanitize_text_field( $row['token'] ) : '',
				'chat_id'     => isset( $channels[0] ) ? $channels[0]['chat_id'] : '',
				'channels'    => $channels,
				'delay'       => $delay,
				'disable_ssl' => empty( $row['disable_ssl'] ) ? 0 : 1,
			);
		}

		$telegram                           = isset( $input['telegram'] ) && is_array( $input['telegram'] ) ? $input['telegram'] : array();
		$clean['telegram']['proxy_enabled'] = empty( $telegram['proxy_enabled'] ) ? 0 : 1;
		$clean['telegram']['proxy_url']     = isset( $telegram['proxy_url'] ) ? esc_url_raw( trim( (string) $telegram['proxy_url'] ) ) : '';

		$webhook                            = isset( $input['webhook'] ) && is_array( $input['webhook'] ) ? $input['webhook'] : array();
		$clean['webhook']['url']            = isset( $webhook['url'] ) ? self::sanitize_http_url( $webhook['url'] ) : '';

		return $clean;
	}

	/**
	 * Sanitize the multi-channel list of a platform.
	 *
	 * @param array $row   Submitted platform row.
	 * @param array $saved Previously saved platform config.
	 * @return array<int, array{chat_id:string,label:string}>
	 */
	protected static function sanitize_channels( array $row, array $saved ) {
		$submitted = array_key_exists( 'channels', $row ) || ! empty( $row['channels_present'] );
		if ( ! $submitted ) {
			// The form did not include the channel repeater (e.g. webhook card); keep saved values.
			$current = array();
			if ( ! empty( $saved['channels'] ) && is_array( $saved['channels'] ) ) {
				$current = $saved['channels'];
			} elseif ( ! empty( $saved['chat_id'] ) ) {
				$current = array(
					array(
						'chat_id' => $saved['chat_id'],
						'label'   => '',
					),
				);
			}
			$input_rows = $current;
		} else {
			$input_rows = isset( $row['channels'] ) && is_array( $row['channels'] ) ? $row['channels'] : array();
		}

		$channels = array();
		$seen     = array();
		foreach ( $input_rows as $item ) {
			if ( count( $channels ) >= 20 ) {
				break;
			}
			if ( ! is_array( $item ) ) {
				continue;
			}
			$chat_id = isset( $item['chat_id'] ) ? trim( sanitize_text_field( (string) $item['chat_id'] ) ) : '';
			if ( '' === $chat_id || isset( $seen[ $chat_id ] ) || mb_strlen( $chat_id ) > 120 ) {
				continue;
			}
			$label = isset( $item['label'] ) ? trim( sanitize_text_field( (string) $item['label'] ) ) : '';
			if ( mb_strlen( $label ) > 60 ) {
				$label = mb_substr( $label, 0, 60 );
			}
			$seen[ $chat_id ] = true;
			$channels[]       = array(
				'chat_id' => $chat_id,
				'label'   => $label,
			);
		}

		return $channels;
	}

	/**
	 * Sanitize an http(s) URL, returning an empty string when invalid.
	 *
	 * @param mixed $url Raw URL.
	 * @return string
	 */
	protected static function sanitize_http_url( $url ) {
		$url   = trim( (string) wp_unslash( $url ) );
		$clean = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( '' === $clean ) {
			return '';
		}
		$scheme = wp_parse_url( $clean, PHP_URL_SCHEME );
		return in_array( $scheme, array( 'http', 'https' ), true ) ? $clean : '';
	}

	/**
	 * Sanitize bot settings.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize_bot( array $input ) {
		$current = self::bot();

		$platform = isset( $input['platform'] ) ? sanitize_key( $input['platform'] ) : '';
		if ( ! in_array( $platform, self::bot_platform_keys(), true ) ) {
			$platform = '';
		}

		$secret = isset( $current['webhook_secret'] ) ? (string) $current['webhook_secret'] : '';
		if ( ! empty( $input['regenerate_secret'] ) || '' === $secret ) {
			$secret = wp_generate_password( 32, false, false );
		}

		$post_type = isset( $input['publish_post_type'] ) ? sanitize_key( $input['publish_post_type'] ) : 'post';
		$public    = get_post_types( array( 'public' => true ), 'names' );
		unset( $public['attachment'] );
		if ( ! isset( $public[ $post_type ] ) ) {
			$post_type = 'post';
		}

		$taxonomy = isset( $input['publish_taxonomy'] ) ? sanitize_key( $input['publish_taxonomy'] ) : '';
		if ( '' !== $taxonomy ) {
			$object = taxonomy_exists( $taxonomy ) ? get_taxonomy( $taxonomy ) : null;
			if ( ! $object || ( empty( $object->public ) && empty( $object->show_ui ) ) ) {
				$taxonomy = '';
			}
		}

		$status = isset( $input['publish_status'] ) ? sanitize_key( $input['publish_status'] ) : 'draft';
		if ( ! in_array( $status, array( 'draft', 'publish', 'pending' ), true ) ) {
			$status = 'draft';
		}

		$mode = isset( $input['comments_mode'] ) ? sanitize_key( $input['comments_mode'] ) : 'buttons';
		if ( ! in_array( $mode, array( 'buttons', 'notify' ), true ) ) {
			$mode = 'buttons';
		}

		$comment_status = isset( $input['comments_status'] ) ? sanitize_key( $input['comments_status'] ) : 'all';
		if ( ! in_array( $comment_status, array( 'pending', 'all' ), true ) ) {
			$comment_status = 'all';
		}

		$categories = isset( $input['publish_categories'] ) ? absint( $input['publish_categories'] ) : 12;
		$categories = min( $categories, 40 );

		$allowed_users = self::sanitize_id_list( isset( $input['allowed_users'] ) ? $input['allowed_users'] : '' );
		$allowed_chats = self::sanitize_id_list( isset( $input['allowed_chats'] ) ? $input['allowed_chats'] : '' );

		$author = isset( $input['author'] ) ? absint( $input['author'] ) : 0;
		if ( $author && ! user_can( $author, 'edit_posts' ) ) {
			$author = 0;
		}

		return array(
			'enabled'            => empty( $input['enabled'] ) ? 0 : 1,
			'platform'           => $platform,
			'allowed_users'      => implode( "\n", $allowed_users ),
			'allowed_chats'      => implode( "\n", $allowed_chats ),
			'webhook_secret'     => $secret,
			'publish_enabled'    => empty( $input['publish_enabled'] ) ? 0 : 1,
			'publish_post_type'  => $post_type,
			'publish_taxonomy'   => $taxonomy,
			'publish_status'     => $status,
			'publish_categories' => $categories,
			'comments_enabled'   => empty( $input['comments_enabled'] ) ? 0 : 1,
			'comments_mode'      => $mode,
			'comments_status'    => $comment_status,
			'author'             => $author,
		);
	}

	/**
	 * Sanitize a newline/comma separated list of numeric Telegram/Bale IDs.
	 *
	 * @param mixed $value Raw value.
	 * @return string[]
	 */
	public static function sanitize_id_list( $value ) {
		$parts = preg_split( '/[\s,;،]+/u', (string) wp_unslash( $value ) );
		$ids   = array();
		foreach ( (array) $parts as $part ) {
			$part = trim( (string) $part );
			if ( '' !== $part && preg_match( '/^-?\d{1,20}$/', $part ) ) {
				$ids[] = $part;
			}
		}
		return array_slice( array_values( array_unique( $ids ) ), 0, 100 );
	}

	/**
	 * Sanitize template and field mapping input.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize_template( array $input ) {
		$current = self::all();
		$fields  = $current['fields'];

		$input_fields = isset( $input['fields'] ) && is_array( $input['fields'] ) ? $input['fields'] : array();

		$allowed = array(
			'title'       => array( 'auto', 'post_title', 'meta' ),
			'description' => array( 'auto', 'post_excerpt', 'post_content', 'meta' ),
			'image'       => array( 'auto', 'featured', 'meta', 'none' ),
		);

		foreach ( $allowed as $field_key => $sources ) {
			$row    = isset( $input_fields[ $field_key ] ) && is_array( $input_fields[ $field_key ] ) ? $input_fields[ $field_key ] : array();
			$source = isset( $row['source'] ) ? sanitize_key( $row['source'] ) : '';

			if ( ! in_array( $source, $sources, true ) ) {
				$source = $sources[0];
			}

			$fields[ $field_key ] = array(
				'source'   => $source,
				'meta_key' => isset( $row['meta_key'] ) ? sanitize_text_field( $row['meta_key'] ) : '',
			);
		}

		$site_type = isset( $input['site_type'] ) ? sanitize_key( $input['site_type'] ) : '';
		$site_type = self::resolve_site_type( $site_type );

		$input_templates   = isset( $input['templates'] ) && is_array( $input['templates'] ) ? $input['templates'] : array();
		$current_templates = self::templates();
		$templates         = array();

		foreach ( Resanyar_Template::site_types() as $type => $info ) {
			if ( array_key_exists( $type, $input_templates ) ) {
				$value = sanitize_textarea_field( $input_templates[ $type ] );
				if ( '' === trim( $value ) ) {
					$value = $info['default'];
				}
			} elseif ( isset( $current_templates[ $type ] ) && '' !== trim( (string) $current_templates[ $type ] ) ) {
				// Not submitted (for example a hidden store): keep the saved template.
				$value = $current_templates[ $type ];
			} else {
				$value = $info['default'];
			}
			$templates[ $type ] = $value;
		}

		$input_emoji = isset( $input['emoji'] ) && is_array( $input['emoji'] ) ? $input['emoji'] : array();

		return array(
			'site_type' => $site_type,
			'templates' => $templates,
			'labels'    => self::sanitize_labels( $input ),
			'emoji'     => self::sanitize_emoji( $input_emoji ),
			'fields'    => $fields,
		);
	}

	/**
	 * Sanitize the per-type label map. An empty label is kept on purpose so
	 * the site owner can hide a label completely.
	 *
	 * @param array $input Raw form input.
	 * @return array<string, array<string, string>>
	 */
	public static function sanitize_labels( array $input ) {
		$submitted = isset( $input['labels'] ) && is_array( $input['labels'] ) ? $input['labels'] : array();
		$current   = self::all();
		$saved     = isset( $current['labels'] ) && is_array( $current['labels'] ) ? $current['labels'] : array();
		$defaults  = Resanyar_Template::label_defaults_by_type();
		$clean     = array();

		foreach ( $defaults as $type => $type_defaults ) {
			$clean[ $type ] = array();
			$rows           = isset( $submitted[ $type ] ) && is_array( $submitted[ $type ] ) ? $submitted[ $type ] : null;

			foreach ( $type_defaults as $key => $default ) {
				if ( null !== $rows && array_key_exists( $key, $rows ) && is_scalar( $rows[ $key ] ) ) {
					$value = trim( sanitize_text_field( (string) $rows[ $key ] ) );
					if ( mb_strlen( $value ) > 40 ) {
						$value = mb_substr( $value, 0, 40 );
					}
				} elseif ( isset( $saved[ $type ][ $key ] ) ) {
					$value = (string) $saved[ $type ][ $key ];
				} else {
					$value = $default;
				}

				$clean[ $type ][ $key ] = $value;
			}
		}

		return $clean;
	}

	/**
	 * Sanitize the emoji item map.
	 *
	 * @param array $input Raw emoji map.
	 * @return array<string, string>
	 */
	public static function sanitize_emoji( array $input ) {
		$clean    = array();
		$defaults = Resanyar_Template::emoji_defaults();

		foreach ( Resanyar_Template::emoji_items() as $key => $info ) {
			if ( ! array_key_exists( $key, $input ) ) {
				$clean[ $key ] = isset( $defaults[ $key ] ) ? $defaults[ $key ] : '';
				continue;
			}

			$value = sanitize_text_field( wp_unslash( (string) $input[ $key ] ) );
			$value = trim( wp_strip_all_tags( $value ) );
			if ( mb_strlen( $value ) > 8 ) {
				$value = mb_substr( $value, 0, 8 );
			}
			$clean[ $key ] = $value;
		}

		return $clean;
	}
}
