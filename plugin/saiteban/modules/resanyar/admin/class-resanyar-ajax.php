<?php
/**
 * AJAX endpoints.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX handlers.
 */
class Resanyar_Ajax {

	const NONCE = 'resanyar_ajax';

	/**
	 * Register hooks.
	 */
	public function __construct() {
		add_action( 'wp_ajax_resanyar_post_status', array( $this, 'post_status' ) );
		add_action( 'wp_ajax_resanyar_manual_send', array( $this, 'manual_send' ) );
		add_action( 'wp_ajax_resanyar_test_send', array( $this, 'test_send' ) );
		add_action( 'wp_ajax_resanyar_preview', array( $this, 'preview' ) );
		add_action( 'wp_ajax_resanyar_search_posts', array( $this, 'search_posts' ) );
		add_action( 'wp_ajax_resanyar_lookup_post', array( $this, 'lookup_post' ) );
		add_action( 'wp_ajax_resanyar_test_connection', array( $this, 'test_connection' ) );
		add_action( 'wp_ajax_resanyar_bot_action', array( $this, 'bot_action' ) );
	}

	/**
	 * Verify the AJAX nonce.
	 *
	 * @return void
	 */
	protected function verify_nonce() {
		check_ajax_referer( self::NONCE, 'nonce' );
	}

	/**
	 * Return the live status of all platforms for a post.
	 *
	 * @return void
	 */
	public function post_status() {
		$this->verify_nonce();

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( __( 'دسترسی مجاز نیست.', 'resanyar' ) );
		}

		wp_send_json_success(
			array(
				'status' => Resanyar_Plugin::instance()->manager->post_status( $post_id ),
			)
		);
	}

	/**
	 * Send a post now from the meta box.
	 *
	 * @return void
	 */
	public function manual_send() {
		$this->verify_nonce();

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'دسترسی مجاز نیست.', 'resanyar' ) );
		}

		$post_id  = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$platform = isset( $_POST['platform'] ) ? sanitize_key( wp_unslash( $_POST['platform'] ) ) : '';
		$manager  = Resanyar_Plugin::instance()->manager;

		if ( ! $post_id || ! $platform ) {
			wp_send_json_error( __( 'پارامترهای درخواست نامعتبر است.', 'resanyar' ) );
		}

		$post = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_type, Resanyar_Settings::post_types(), true ) ) {
			wp_send_json_error( __( 'مطلب یافت نشد.', 'resanyar' ) );
		}

		if ( 'all' === $platform ) {
			$platforms = array();
			foreach ( $manager->all() as $key => $sender ) {
				if ( $sender->is_enabled() && $sender->is_send_enabled_for_post( $post_id ) ) {
					$platforms[] = $key;
				}
			}
			if ( empty( $platforms ) ) {
				wp_send_json_error( __( 'هیچ پلتفرم فعالی برای ارسال وجود ندارد.', 'resanyar' ) );
			}
		} else {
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
				'message'  => ! empty( $result['success'] ) ? __( 'با موفقیت ارسال شد.', 'resanyar' ) : ( isset( $result['error'] ) ? $result['error'] : __( 'خطای نامشخص', 'resanyar' ) ),
			);
		}

		wp_send_json_success(
			array(
				'results' => $results,
				'status'  => $manager->post_status( $post_id ),
			)
		);
	}

	/**
	 * Send a test message.
	 *
	 * @return void
	 */
	public function test_send() {
		$this->verify_nonce();

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'دسترسی مجاز نیست.', 'resanyar' ) );
		}

		$post_id  = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$platform = isset( $_POST['platform'] ) ? sanitize_key( wp_unslash( $_POST['platform'] ) ) : '';
		$manager  = Resanyar_Plugin::instance()->manager;

		if ( ! $post_id || ! $platform || ! $manager->get( $platform ) ) {
			wp_send_json_error( __( 'مطلب یا پلتفرم انتخاب‌شده نامعتبر است.', 'resanyar' ) );
		}

		$result = Resanyar_Dispatcher::send_now( $post_id, $platform, 'test' );

		if ( ! empty( $result['success'] ) ) {
			wp_send_json_success(
				array(
					'message' => __( 'پیام آزمایشی با موفقیت ارسال شد.', 'resanyar' ),
					'status'  => $manager->post_status( $post_id ),
				)
			);
		}

		wp_send_json_error( isset( $result['error'] ) ? $result['error'] : __( 'ارسال ناموفق بود.', 'resanyar' ) );
	}

	/**
	 * Preview the caption for a post using the current (unsaved) template.
	 *
	 * @return void
	 */
	public function preview() {
		$this->verify_nonce();

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'دسترسی مجاز نیست.', 'resanyar' ) );
		}

		$post_id  = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$template = isset( $_POST['template'] ) ? sanitize_textarea_field( wp_unslash( $_POST['template'] ) ) : '';

		if ( ! $post_id || ! get_post( $post_id ) ) {
			wp_send_json_error( __( 'برای پیش‌نمایش، یک مطلب انتخاب کنید.', 'resanyar' ) );
		}

		if ( '' === trim( $template ) ) {
			$template = Resanyar_Settings::template();
		}

		$args = array();
		if ( isset( $_POST['emoji'] ) && is_string( $_POST['emoji'] ) && '' !== $_POST['emoji'] ) {
			$emoji_input = json_decode( wp_unslash( $_POST['emoji'] ), true );
			if ( is_array( $emoji_input ) ) {
				$args['emoji'] = Resanyar_Settings::sanitize_emoji( $emoji_input );
			}
		}
		if ( isset( $_POST['site_type'] ) ) {
			$site_type = sanitize_key( wp_unslash( $_POST['site_type'] ) );
			if ( Resanyar_Template::is_site_type( $site_type ) ) {
				$args['site_type'] = $site_type;
			}
		}

		$label_type = isset( $args['site_type'] ) ? $args['site_type'] : Resanyar_Settings::site_type();
		if ( isset( $_POST['labels'] ) && is_string( $_POST['labels'] ) && '' !== $_POST['labels'] ) {
			$labels_input = json_decode( wp_unslash( $_POST['labels'] ), true );
			if ( is_array( $labels_input ) ) {
				$clean_labels          = Resanyar_Settings::sanitize_labels( array( 'labels' => array( $label_type => $labels_input ) ) );
				$args['labels']        = isset( $clean_labels[ $label_type ] ) ? $clean_labels[ $label_type ] : array();
			}
		}

		$bold = isset( $_POST['bold_title'] ) ? ( ! empty( $_POST['bold_title'] ) ? 1 : 0 ) : (int) Resanyar_Settings::get_general( 'bold_title', 1 );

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

		wp_send_json_success(
			array(
				'caption'      => $data['caption'],
				'caption_html' => $caption_html,
				'length'       => mb_strlen( $data['caption'] ),
				'image_url'    => $data['image_url'],
			)
		);
	}

	/**
	 * Search published posts of the supported types.
	 *
	 * @return void
	 */
	public function search_posts() {
		$this->verify_nonce();

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( __( 'دسترسی مجاز نیست.', 'resanyar' ) );
		}

		$search = isset( $_POST['s'] ) ? sanitize_text_field( wp_unslash( $_POST['s'] ) ) : '';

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
		foreach ( $query->posts as $post ) {
			$items[] = array(
				'id'    => (int) $post->ID,
				'title' => wp_strip_all_tags( get_the_title( $post ) ),
				'date'  => get_the_date( '', $post ),
			);
		}

		wp_send_json_success( array( 'items' => $items ) );
	}

	/**
	 * Find a single post by its numeric ID.
	 *
	 * @return void
	 */
	public function lookup_post() {
		$this->verify_nonce();

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( __( 'دسترسی مجاز نیست.', 'resanyar' ) );
		}

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post || ! in_array( $post->post_type, Resanyar_Settings::post_types(), true ) ) {
			wp_send_json_error( __( 'مطلبی با این شناسه پیدا نشد.', 'resanyar' ) );
		}

		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			wp_send_json_error( __( 'دسترسی به این مطلب مجاز نیست.', 'resanyar' ) );
		}

		wp_send_json_success(
			array(
				'id'     => (int) $post->ID,
				'title'  => wp_strip_all_tags( get_the_title( $post ) ),
				'date'   => get_the_date( '', $post ),
				'status' => $post->post_status,
			)
		);
	}

	/**
	 * Test the bot token/connection of one platform or all platforms.
	 *
	 * @return void
	 */
	public function test_connection() {
		$this->verify_nonce();

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'دسترسی مجاز نیست.', 'resanyar' ) );
		}

		$platform = isset( $_POST['platform'] ) ? sanitize_key( wp_unslash( $_POST['platform'] ) ) : '';
		$manager  = Resanyar_Plugin::instance()->manager;
		$senders  = $manager->all();

		if ( 'all' === $platform ) {
			$keys = array_keys( $senders );
		} elseif ( isset( $senders[ $platform ] ) ) {
			$keys = array( $platform );
		} else {
			wp_send_json_error( __( 'پلتفرم انتخاب‌شده نامعتبر است.', 'resanyar' ) );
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
					? ( isset( $test['message'] ) ? $test['message'] : __( 'اتصال برقرار است.', 'resanyar' ) )
					: ( isset( $test['error'] ) ? $test['error'] : __( 'اتصال برقرار نشد.', 'resanyar' ) ),
			);
		}

		wp_send_json_success( array( 'results' => $results ) );
	}

	/**
	 * Bot webhook operations from the bot page: status, set, delete, test and
	 * sending the main button menu to an allowed chat.
	 *
	 * @return void
	 */
	public function bot_action() {
		$this->verify_nonce();

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'دسترسی مجاز نیست.', 'resanyar' ) );
		}

		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( ! in_array( $op, array( 'status', 'set', 'delete', 'test', 'sendmenu', 'testcomment' ), true ) ) {
			wp_send_json_error( __( 'درخواست نامعتبر است.', 'resanyar' ) );
		}

		if ( 'testcomment' === $op ) {
			$bot   = Resanyar_Plugin::instance()->bot;
			$rows  = ( $bot && $bot->comments )
				? $bot->comments->test_notification()
				: array(
					array(
						'name'    => __( 'تست اطلاع‌رسانی دیدگاه', 'resanyar' ),
						'success' => false,
						'message' => __( 'ماژول دیدگاه‌ها در دسترس نیست.', 'resanyar' ),
					),
				);
			wp_send_json_success( array( 'rows' => $rows ) );
		}

		$api = Resanyar_Bot::configured_api();
		if ( ! $api ) {
			wp_send_json_success(
				array(
					'rows' => array(
						array(
							'name'    => __( 'ربات آماده نیست', 'resanyar' ),
							'success' => false,
							'message' => __( 'ابتدا ربات را فعال کنید، پلتفرم را انتخاب کنید، توکن پلتفرم را در صفحهٔ پلتفرم‌ها وارد کنید و تنظیمات را ذخیره کنید.', 'resanyar' ),
						),
					),
				)
			);
		}

		$rows = array();

		if ( 'set' === $op ) {
			$sync = Resanyar_Bot::sync_webhook();
			$rows[] = array(
				'name'    => __( 'ثبت وب‌هوک و دستورها', 'resanyar' ),
				'success' => ! empty( $sync['ok'] ),
				'message' => ! empty( $sync['ok'] )
					? __( 'آدرس وب‌هوک و منوی دستورها در پیام‌رسان ثبت شد.', 'resanyar' )
					: $sync['error'],
			);
			$rows = array_merge( $rows, $this->bot_status_rows( $api ) );
		} elseif ( 'delete' === $op ) {
			$result = $api->delete_webhook();
			$rows[] = array(
				'name'    => __( 'حذف وب‌هوک', 'resanyar' ),
				'success' => ! empty( $result['success'] ),
				'message' => ! empty( $result['success'] )
					? __( 'وب‌هوک حذف شد؛ دیگر پیامی به سایت فرستاده نمی‌شود.', 'resanyar' )
					: ( isset( $result['error'] ) ? $result['error'] : __( 'حذف وب‌هوک ناموفق بود.', 'resanyar' ) ),
			);
		} elseif ( 'test' === $op ) {
			$rows = $this->bot_status_rows( $api );
			$rows[] = $this->bot_ping_row();
		} elseif ( 'sendmenu' === $op ) {
			$target = $this->bot_allowed_target();
			if ( ! $target ) {
				$rows[] = array(
					'name'    => __( 'ارسال منوی دکمه‌ای', 'resanyar' ),
					'success' => false,
					'message' => __( 'ابتدا شناسهٔ کاربر یا گفت‌وگوی مجاز را وارد و ذخیره کنید تا پیام تست به آن ارسال شود.', 'resanyar' ),
				);
			} else {
				$bot    = Resanyar_Plugin::instance()->bot;
				$result = $bot ? $bot->send_main_menu( $api, $target ) : array(
					'success' => false,
					'error'   => __( 'ربات در دسترس نیست.', 'resanyar' ),
				);
				$rows[] = array(
					'name'    => __( 'ارسال منوی دکمه‌ای', 'resanyar' ),
					'success' => ! empty( $result['success'] ),
					'message' => ! empty( $result['success'] )
						? sprintf(
							/* translators: %s: chat ID. */
							__( 'منوی دکمه‌ای به گفت‌وگوی %s فرستاده شد؛ پیام‌رسان را باز کنید.', 'resanyar' ),
							(string) $target
						)
						: ( isset( $result['error'] ) ? $result['error'] : __( 'ارسال پیام ناموفق بود.', 'resanyar' ) ),
				);
			}
		} else {
			$rows = $this->bot_status_rows( $api );
		}

		wp_send_json_success( array( 'rows' => $rows ) );
	}

	/**
	 * Connection and webhook status rows.
	 *
	 * @param Resanyar_Bot_Api $api Bot API client.
	 * @return array
	 */
	protected function bot_status_rows( Resanyar_Bot_Api $api ) {
		$rows = array();

		$me = $api->get_me();
		if ( ! empty( $me['success'] ) && is_array( $me['data'] ) ) {
			$username = isset( $me['data']['username'] ) ? (string) $me['data']['username'] : '';
			$name     = isset( $me['data']['first_name'] ) ? (string) $me['data']['first_name'] : '';
			$rows[]   = array(
				'name'    => __( 'اتصال به پیام‌رسان', 'resanyar' ),
				'success' => true,
				'message' => trim( $name . ( '' !== $username ? ' (@' . $username . ')' : '' ) ),
			);
		} else {
			$rows[] = array(
				'name'    => __( 'اتصال به پیام‌رسان', 'resanyar' ),
				'success' => false,
				'message' => isset( $me['error'] ) ? (string) $me['error'] : __( 'اتصال برقرار نشد.', 'resanyar' ),
			);
		}

		$info    = $api->get_webhook_info();
		$current = Resanyar_Bot::configured_webhook_url();

		if ( empty( $info['success'] ) || ! is_array( $info['data'] ) ) {
			$rows[] = array(
				'name'    => __( 'وضعیت وب‌هوک', 'resanyar' ),
				'success' => false,
				'message' => isset( $info['error'] ) ? (string) $info['error'] : __( 'وضعیت وب‌هوک دریافت نشد.', 'resanyar' ),
			);
			return $rows;
		}

		$data       = $info['data'];
		$registered = isset( $data['url'] ) ? (string) $data['url'] : '';
		$pending    = isset( $data['pending_update_count'] ) ? (int) $data['pending_update_count'] : 0;

		if ( '' === $registered ) {
			$rows[] = array(
				'name'    => __( 'وضعیت وب‌هوک', 'resanyar' ),
				'success' => false,
				'message' => __( 'در پیام‌رسان وب‌هوکی ثبت نشده است؛ دکمهٔ «ثبت وب‌هوک» را بزنید.', 'resanyar' ),
			);
			return $rows;
		}

		$parts = array(
			sprintf(
				/* translators: %s: masked webhook URL. */
				__( 'آدرس ثبت‌شده: %s', 'resanyar' ),
				$this->mask_secret( $registered )
			),
			sprintf(
				/* translators: %d: number of pending updates. */
				__( 'پیام‌های در انتظار پردازش: %d', 'resanyar' ),
				$pending
			),
		);

		if ( ! empty( $data['last_error_message'] ) ) {
			$parts[] = sprintf(
				/* translators: %s: last webhook error message. */
				__( 'آخرین خطای پیام‌رسان: %s', 'resanyar' ),
				(string) $data['last_error_message']
			);
		}

		$matches = $this->same_webhook( $registered, $current );
		if ( ! $matches ) {
			$parts[] = __( 'آدرس ثبت‌شده با آدرس این سایت یکی نیست؛ دکمهٔ «ثبت وب‌هوک» را بزنید.', 'resanyar' );
		}

		$rows[] = array(
			'name'    => __( 'وضعیت وب‌هوک', 'resanyar' ),
			'success' => $matches,
			'message' => implode( ' — ', $parts ),
		);

		return $rows;
	}

	/**
	 * Whether the site's webhook endpoint answers a signed empty POST.
	 *
	 * @return array
	 */
	protected function bot_ping_row() {
		$url = Resanyar_Bot::configured_webhook_url();
		if ( '' === $url ) {
			return array(
				'name'    => __( 'تست نقطهٔ پایانی وب‌هوک', 'resanyar' ),
				'success' => false,
				'message' => __( 'پلتفرم یا کد امنیتی وب‌هوک تنظیم نشده است.', 'resanyar' ),
			);
		}

		$response = Resanyar_Http::post_json( $url, new stdClass(), array( 'timeout' => 15 ) );
		$ok       = ! empty( $response['ok'] ) && 200 === (int) $response['code'];

		return array(
			'name'    => __( 'تست نقطهٔ پایانی وب‌هوک', 'resanyar' ),
			'success' => $ok,
			'message' => $ok
				? __( 'آدرس وب‌هوک از اینترنت در دسترس است و کد امنیتی را می‌پذیرد.', 'resanyar' )
				: sprintf(
					/* translators: %s: HTTP error or status. */
					__( 'پاسخ درست دریافت نشد؛ ممکن است افزونهٔ امنیتی، کش یا قواعد سرور جلوی درخواست‌ها را بگیرد. جزئیات: %s', 'resanyar' ),
					! empty( $response['error'] ) ? (string) $response['error'] : ( 'HTTP ' . (int) $response['code'] )
				),
		);
	}

	/**
	 * First allowed chat, or first allowed user, for test messages.
	 *
	 * @return string Empty string when no allow-list is configured.
	 */
	protected function bot_allowed_target() {
		$bot   = Resanyar_Settings::bot();
		$chats = Resanyar_Settings::sanitize_id_list( isset( $bot['allowed_chats'] ) ? $bot['allowed_chats'] : '' );
		if ( ! empty( $chats ) ) {
			return (string) $chats[0];
		}
		$users = Resanyar_Settings::sanitize_id_list( isset( $bot['allowed_users'] ) ? $bot['allowed_users'] : '' );
		return ! empty( $users ) ? (string) $users[0] : '';
	}

	/**
	 * Compare two webhook URLs ignoring the secret query value order.
	 *
	 * @param string $a URL.
	 * @param string $b URL.
	 * @return bool
	 */
	protected function same_webhook( $a, $b ) {
		if ( '' === $a || '' === $b ) {
			return false;
		}
		$base_a = strtok( $a, '?' );
		$base_b = strtok( $b, '?' );
		return untrailingslashit( (string) $base_a ) === untrailingslashit( (string) $base_b );
	}

	/**
	 * Hide the webhook secret before showing a URL in the admin.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	protected function mask_secret( $url ) {
		return (string) preg_replace( '/([?&]secret=)[^&]*/i', '$1••••', (string) $url );
	}
}
