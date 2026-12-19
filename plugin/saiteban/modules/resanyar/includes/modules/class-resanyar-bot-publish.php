<?php
/**
 * "Publish from messenger" module.
 *
 * Lets whitelisted bot administrators create a post by sending text and an
 * optional photo. Flow: text -> category buttons -> review -> create.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bot publishing module.
 */
class Resanyar_Bot_Publish {

	/**
	 * Maximum title length.
	 */
	const MAX_TITLE = 200;

	/**
	 * Maximum content length.
	 */
	const MAX_CONTENT = 50000;

	/**
	 * Maximum number of category buttons.
	 */
	const MAX_CATEGORIES = 12;

	/**
	 * Bot core.
	 *
	 * @var Resanyar_Bot
	 */
	protected $bot;

	/**
	 * Constructor.
	 *
	 * @param Resanyar_Bot $bot Bot core.
	 */
	public function __construct( Resanyar_Bot $bot ) {
		$this->bot = $bot;
	}

	/**
	 * Whether the feature is enabled in settings.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return (bool) Resanyar_Settings::get_bot( 'publish_enabled', 1 ) && (bool) Resanyar_Settings::get_bot( 'enabled', 0 );
	}

	/**
	 * Allowed post type.
	 *
	 * @return string
	 */
	protected function post_type() {
		$type   = sanitize_key( (string) Resanyar_Settings::get_bot( 'publish_post_type', 'post' ) );
		$public = get_post_types( array( 'public' => true ), 'names' );
		unset( $public['attachment'] );
		return isset( $public[ $type ] ) ? $type : 'post';
	}

	/**
	 * Taxonomy used for the category buttons: the taxonomy chosen in the
	 * settings when it belongs to the selected post type, otherwise the
	 * primary public taxonomy of that post type. This makes the bot show the
	 * categories of a custom post type (e.g. a blog or movie type) instead of
	 * always showing the default post categories.
	 *
	 * @return string Taxonomy name or empty string.
	 */
	protected function taxonomy() {
		$post_type  = $this->post_type();
		$taxonomies = get_object_taxonomies( $post_type, 'names' );
		if ( empty( $taxonomies ) ) {
			return '';
		}

		$saved = sanitize_key( (string) Resanyar_Settings::get_bot( 'publish_taxonomy', '' ) );
		if ( '' !== $saved && in_array( $saved, $taxonomies, true ) && taxonomy_exists( $saved ) ) {
			return $saved;
		}

		// Prefer a taxonomy that belongs only to this post type (for example
		// the category taxonomy of a custom "blog" or "movie" post type).
		foreach ( $taxonomies as $taxonomy ) {
			$object = get_taxonomy( $taxonomy );
			if ( ! $object || ( empty( $object->public ) && empty( $object->show_ui ) ) ) {
				continue;
			}
			$types = array_values( (array) $object->object_type );
			if ( array( $post_type ) === $types ) {
				return $taxonomy;
			}
		}

		foreach ( array( 'category', 'post_tag' ) as $preferred ) {
			if ( in_array( $preferred, $taxonomies, true ) && taxonomy_exists( $preferred ) ) {
				return $preferred;
			}
		}

		foreach ( $taxonomies as $taxonomy ) {
			$object = get_taxonomy( $taxonomy );
			if ( $object && ( ! empty( $object->public ) || ! empty( $object->show_ui ) ) ) {
				return $taxonomy;
			}
		}

		return '';
	}

	/**
	 * Start a new publish flow from a text message.
	 *
	 * @param Resanyar_Bot_Api $api      Bot API.
	 * @param string           $platform Platform key.
	 * @param int              $chat_id  Chat ID.
	 * @param int              $user_id  User ID.
	 * @param string           $text     Message text.
	 * @return void
	 */
	public function start( Resanyar_Bot_Api $api, $platform, $chat_id, $user_id, $text ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return;
		}

		if ( mb_strlen( $text ) > self::MAX_CONTENT + self::MAX_TITLE + 10 ) {
			$api->send_message( $chat_id, esc_html__( 'متن طولانی‌تر از حد مجاز است. متن کوتاه‌تری بفرستید.', 'resanyar' ) );
			return;
		}

		$state = array(
			'flow'  => 'publish',
			'step'  => 'category',
			'text'  => $text,
			'cat'   => 0,
			'image' => 0,
		);
		$this->bot->set_state( $platform, $chat_id, $user_id, $state );

		$keyboard = $this->category_keyboard();
		$api->send_message(
			$chat_id,
			esc_html__( 'دستهٔ مطلب را انتخاب کنید:', 'resanyar' ),
			$keyboard
		);
	}

	/**
	 * Inline keyboard with the site categories.
	 *
	 * @return array
	 */
	protected function category_keyboard() {
		$rows     = array();
		$taxonomy = $this->taxonomy();

		if ( '' !== $taxonomy && taxonomy_exists( $taxonomy ) ) {
			$limit = max( 1, min( self::MAX_CATEGORIES, (int) Resanyar_Settings::get_bot( 'publish_categories', 12 ) ) );
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'number'     => $limit,
					'orderby'    => 'count',
					'order'      => 'DESC',
				)
			);

			foreach ( is_wp_error( $terms ) ? array() : (array) $terms as $term ) {
				if ( ! $term instanceof WP_Term ) {
					continue;
				}
				$label = wp_strip_all_tags( $term->name );
				if ( mb_strlen( $label ) > 30 ) {
					$label = mb_substr( $label, 0, 29 ) . '…';
				}
				$rows[] = array(
					array(
						'text'          => $label,
						'callback_data' => 'rsnpub:cat:' . (int) $term->term_id,
					),
				);
			}
		}

		$rows[] = array(
			array(
				'text'          => __( 'بدون دسته', 'resanyar' ),
				'callback_data' => 'rsnpub:cat:0',
			),
			array(
				'text'          => __( 'انصراف', 'resanyar' ),
				'callback_data' => 'rsnpub:cancel',
			),
		);

		return $rows;
	}

	/**
	 * Keyboard shown on the review step.
	 *
	 * @param bool $has_image Whether an image is attached.
	 * @return array
	 */
	protected function review_keyboard( $has_image ) {
		$rows = array(
			array(
				array(
					'text'          => __( 'ثبت مطلب', 'resanyar' ),
					'callback_data' => 'rsnpub:ok',
				),
				array(
					'text'          => __( 'تغییر دسته', 'resanyar' ),
					'callback_data' => 'rsnpub:back',
				),
			),
			array(
				array(
					'text'          => $has_image ? __( 'تغییر تصویر', 'resanyar' ) : __( 'افزودن تصویر', 'resanyar' ),
					'callback_data' => 'rsnpub:img',
				),
				array(
					'text'          => __( 'انصراف', 'resanyar' ),
					'callback_data' => 'rsnpub:cancel',
				),
			),
		);

		return $rows;
	}

	/**
	 * Split message text into a title and content.
	 *
	 * @param string $text Raw text.
	 * @return array{title:string,content:string}
	 */
	protected function split_text( $text ) {
		$text  = str_replace( array( "\r\n", "\r" ), "\n", trim( (string) $text ) );
		$parts = explode( "\n", $text, 2 );

		$title   = isset( $parts[0] ) ? trim( $parts[0] ) : '';
		$content = isset( $parts[1] ) ? trim( $parts[1] ) : '';

		$title = sanitize_text_field( $title );
		if ( mb_strlen( $title ) > self::MAX_TITLE ) {
			$title = mb_substr( $title, 0, self::MAX_TITLE - 1 ) . '…';
		}

		$content = wp_kses_post( $content );
		if ( mb_strlen( $content ) > self::MAX_CONTENT ) {
			$content = mb_substr( $content, 0, self::MAX_CONTENT );
		}

		return array(
			'title'   => $title,
			'content' => $content,
		);
	}

	/**
	 * Category label for a term ID.
	 *
	 * @param int $term_id Term ID.
	 * @return string
	 */
	protected function category_label( $term_id ) {
		$term_id  = absint( $term_id );
		$taxonomy = $this->taxonomy();
		if ( ! $term_id || '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
			return __( 'بدون دسته', 'resanyar' );
		}
		$term = get_term( $term_id, $taxonomy );
		if ( ! $term instanceof WP_Term ) {
			return __( 'بدون دسته', 'resanyar' );
		}
		return wp_strip_all_tags( $term->name );
	}

	/**
	 * Review summary text.
	 *
	 * @param array $state State data.
	 * @return string
	 */
	protected function summary( array $state ) {
		$parts   = $this->split_text( isset( $state['text'] ) ? $state['text'] : '' );
		$title   = $parts['title'];
		if ( mb_strlen( $title ) > 120 ) {
			$title = mb_substr( $title, 0, 119 ) . '…';
		}
		$preview = $parts['content'];
		if ( mb_strlen( $preview ) > 400 ) {
			$preview = mb_substr( $preview, 0, 399 ) . '…';
		}

		$lines = array(
			'<b>' . esc_html__( 'پیش‌نمایش مطلب', 'resanyar' ) . '</b>',
			'',
			'<b>' . esc_html__( 'عنوان:', 'resanyar' ) . '</b> ' . esc_html( '' !== $title ? $title : '—' ),
			'<b>' . esc_html__( 'دسته:', 'resanyar' ) . '</b> ' . esc_html( $this->category_label( isset( $state['cat'] ) ? $state['cat'] : 0 ) ),
			'<b>' . esc_html__( 'تصویر:', 'resanyar' ) . '</b> ' . esc_html( ! empty( $state['image'] ) ? __( 'دارد', 'resanyar' ) : __( 'ندارد', 'resanyar' ) ),
		);

		if ( '' !== $preview ) {
			$lines[] = '';
			$lines[] = esc_html( $preview );
		}

		return implode( "\n", $lines );
	}

	/**
	 * Handle a photo message during the publish flow.
	 *
	 * @param Resanyar_Bot_Api $api      Bot API.
	 * @param string           $platform Platform key.
	 * @param int              $chat_id  Chat ID.
	 * @param int              $user_id  User ID.
	 * @param array            $message  Incoming message.
	 * @param array            $state    Current state.
	 * @return void
	 */
	public function handle_photo( Resanyar_Bot_Api $api, $platform, $chat_id, $user_id, array $message, array $state ) {
		$photos = isset( $message['photo'] ) && is_array( $message['photo'] ) ? $message['photo'] : array();
		$file_id = '';

		if ( ! empty( $photos ) ) {
			$largest = end( $photos );
			$file_id = is_array( $largest ) && isset( $largest['file_id'] ) ? (string) $largest['file_id'] : '';
		} elseif ( ! empty( $message['document'] ) && is_array( $message['document'] ) ) {
			// A photo sent "as a file" arrives as a document; accept it when it
			// is an image so quality is preserved.
			$mime = isset( $message['document']['mime_type'] ) ? strtolower( (string) $message['document']['mime_type'] ) : '';
			if ( 0 === strpos( $mime, 'image/' ) && ! empty( $message['document']['file_id'] ) ) {
				$file_id = (string) $message['document']['file_id'];
			}
		}

		if ( '' === $file_id ) {
			return;
		}

		$file = $api->get_file( $file_id );
		if ( empty( $file['success'] ) ) {
			$api->send_message( $chat_id, esc_html__( 'دریافت تصویر از پیام‌رسان ممکن نشد. دوباره تلاش کنید.', 'resanyar' ) );
			return;
		}

		$download = $api->download_image( $file['file_path'] );
		if ( empty( $download ) ) {
			$api->send_message( $chat_id, esc_html__( 'فایل ارسالی تصویر معتبر (JPG، PNG، GIF یا WebP) نیست یا بیش از حد بزرگ است.', 'resanyar' ) );
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$attachment_id = media_handle_sideload(
			array(
				'name'     => $download['name'],
				'tmp_name' => $download['path'],
			),
			0,
			null,
			array( 'test_form' => false )
		);

		if ( file_exists( $download['path'] ) ) {
			@unlink( $download['path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		if ( is_wp_error( $attachment_id ) ) {
			$api->send_message( $chat_id, esc_html__( 'ذخیرهٔ تصویر در کتابخانهٔ رسانه ممکن نشد.', 'resanyar' ) );
			return;
		}

		$this->delete_unused_image( isset( $state['image'] ) ? (int) $state['image'] : 0 );

		$state['image'] = (int) $attachment_id;
		$state['step']  = 'review';
		$this->bot->set_state( $platform, $chat_id, $user_id, $state );

		$api->send_message( $chat_id, $this->summary( $state ), $this->review_keyboard( true ) );
	}

	/**
	 * Delete an uploaded attachment that belongs to a cancelled/abandoned flow.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return void
	 */
	protected function delete_unused_image( $attachment_id ) {
		$attachment_id = (int) $attachment_id;
		if ( $attachment_id > 0 && 'attachment' === get_post_type( $attachment_id ) ) {
			wp_delete_attachment( $attachment_id, true );
		}
	}

	/**
	 * Handle an inline button press of this module.
	 *
	 * @param Resanyar_Bot_Api $api        Bot API.
	 * @param string           $platform   Platform key.
	 * @param int              $chat_id    Chat ID.
	 * @param int              $user_id    User ID.
	 * @param int              $message_id Message ID.
	 * @param string           $data       Callback data.
	 * @param string           $query_id   Callback query ID.
	 * @return void
	 */
	public function handle_callback( Resanyar_Bot_Api $api, $platform, $chat_id, $user_id, $message_id, $data, $query_id ) {
		$action = substr( (string) $data, strlen( 'rsnpub:' ) );
		$state  = $this->bot->get_state( $platform, $chat_id, $user_id );

		if ( empty( $state['flow'] ) || 'publish' !== $state['flow'] ) {
			$api->answer_callback( $query_id, __( 'این درخواست منقضی شده است. متن مطلب را دوباره بفرستید.', 'resanyar' ) );
			return;
		}

		if ( 'cancel' === $action ) {
			$this->delete_unused_image( isset( $state['image'] ) ? (int) $state['image'] : 0 );
			$this->bot->clear_state( $platform, $chat_id, $user_id );
			$api->answer_callback( $query_id, __( 'لغو شد.', 'resanyar' ) );
			$api->edit_message( $chat_id, $message_id, esc_html__( 'ساخت مطلب لغو شد.', 'resanyar' ), array() );
			return;
		}

		if ( 'back' === $action ) {
			$state['step'] = 'category';
			$this->bot->set_state( $platform, $chat_id, $user_id, $state );
			$api->answer_callback( $query_id );
			$api->edit_message( $chat_id, $message_id, esc_html__( 'دستهٔ مطلب را انتخاب کنید:', 'resanyar' ), $this->category_keyboard() );
			return;
		}

		if ( 'img' === $action ) {
			$state['step'] = 'image';
			$this->bot->set_state( $platform, $chat_id, $user_id, $state );
			$api->answer_callback( $query_id );
			$api->edit_message(
				$chat_id,
				$message_id,
				esc_html__( 'تصویر را به‌صورت عکس بفرستید. برای لغو /cancel را ارسال کنید.', 'resanyar' ),
				array(
					array(
						array(
							'text'          => __( 'بازگشت', 'resanyar' ),
							'callback_data' => 'rsnpub:review',
						),
						array(
							'text'          => __( 'انصراف', 'resanyar' ),
							'callback_data' => 'rsnpub:cancel',
						),
					),
				)
			);
			return;
		}

		if ( 'review' === $action ) {
			$state['step'] = 'review';
			$this->bot->set_state( $platform, $chat_id, $user_id, $state );
			$api->answer_callback( $query_id );
			$api->edit_message( $chat_id, $message_id, $this->summary( $state ), $this->review_keyboard( ! empty( $state['image'] ) ) );
			return;
		}

		if ( 0 === strpos( $action, 'cat:' ) ) {
			$term_id  = absint( substr( $action, 4 ) );
			$cat      = 0;
			$taxonomy = $this->taxonomy();
			if ( $term_id > 0 && '' !== $taxonomy && taxonomy_exists( $taxonomy ) ) {
				$term = get_term( $term_id, $taxonomy );
				if ( $term instanceof WP_Term ) {
					$cat = (int) $term->term_id;
				}
			}

			$state['cat']  = $cat;
			$state['step'] = 'review';
			$this->bot->set_state( $platform, $chat_id, $user_id, $state );
			$api->answer_callback( $query_id );
			$api->edit_message( $chat_id, $message_id, $this->summary( $state ), $this->review_keyboard( ! empty( $state['image'] ) ) );
			return;
		}

		if ( 'ok' === $action ) {
			$this->create_post( $api, $platform, $chat_id, $user_id, $message_id, $state, $query_id );
			return;
		}

		$api->answer_callback( $query_id );
	}

	/**
	 * Create the post from the confirmed state.
	 *
	 * @param Resanyar_Bot_Api $api        Bot API.
	 * @param string           $platform   Platform key.
	 * @param int              $chat_id    Chat ID.
	 * @param int              $user_id    User ID.
	 * @param int              $message_id Message ID.
	 * @param array            $state      State data.
	 * @param string           $query_id   Callback query ID.
	 * @return void
	 */
	protected function create_post( Resanyar_Bot_Api $api, $platform, $chat_id, $user_id, $message_id, array $state, $query_id ) {
		$parts = $this->split_text( isset( $state['text'] ) ? $state['text'] : '' );
		if ( '' === $parts['title'] && '' === $parts['content'] ) {
			$api->answer_callback( $query_id, __( 'متنی برای ثبت وجود ندارد.', 'resanyar' ) );
			return;
		}

		$author = $this->bot->admin_user_id();
		if ( ! $author ) {
			$api->answer_callback( $query_id, __( 'نویسندهٔ معتبری برای مطلب یافت نشد.', 'resanyar' ) );
			return;
		}

		$status = sanitize_key( (string) Resanyar_Settings::get_bot( 'publish_status', 'draft' ) );
		if ( ! in_array( $status, array( 'draft', 'publish', 'pending' ), true ) ) {
			$status = 'draft';
		}

		$post_type = $this->post_type();
		$postarr   = array(
			'post_title'   => $parts['title'],
			'post_content' => $parts['content'],
			'post_status'  => $status,
			'post_type'    => $post_type,
			'post_author'  => $author,
		);

		$cat      = isset( $state['cat'] ) ? absint( $state['cat'] ) : 0;
		$taxonomy = $this->taxonomy();

		$post_id = wp_insert_post( $postarr, true );
		if ( is_wp_error( $post_id ) ) {
			$api->answer_callback( $query_id, __( 'ثبت مطلب ناموفق بود.', 'resanyar' ) );
			$api->send_message(
				$chat_id,
				sprintf(
					/* translators: %s: error message. */
					esc_html__( 'ثبت مطلب ناموفق بود: %s', 'resanyar' ),
					esc_html( $post_id->get_error_message() )
				)
			);
			return;
		}

		if ( $cat && '' !== $taxonomy && taxonomy_exists( $taxonomy ) && is_object_in_taxonomy( $post_type, $taxonomy ) ) {
			wp_set_object_terms( $post_id, array( $cat ), $taxonomy );
		}

		$image = isset( $state['image'] ) ? (int) $state['image'] : 0;
		if ( $image > 0 && 'attachment' === get_post_type( $image ) ) {
			if ( post_type_supports( $post_type, 'thumbnail' ) ) {
				set_post_thumbnail( $post_id, $image );
				wp_update_post(
					array(
						'ID'          => $image,
						'post_parent' => $post_id,
					)
				);
			} else {
				$this->delete_unused_image( $image );
			}
		}

		$this->bot->clear_state( $platform, $chat_id, $user_id );
		$api->answer_callback( $query_id, __( 'مطلب ثبت شد.', 'resanyar' ) );

		$link = get_edit_post_link( $post_id, 'raw' );
		if ( ! $link ) {
			$link = admin_url( 'post.php?post=' . $post_id . '&action=edit' );
		}

		$status_label = $status;
		if ( 'publish' === $status ) {
			$status_label = __( 'منتشرشده', 'resanyar' );
		} elseif ( 'pending' === $status ) {
			$status_label = __( 'در انتظار بررسی', 'resanyar' );
		} else {
			$status_label = __( 'پیش‌نویس', 'resanyar' );
		}

		$text = implode(
			"\n",
			array(
				'<b>' . esc_html__( 'مطلب ثبت شد ✅', 'resanyar' ) . '</b>',
				'<b>' . esc_html__( 'عنوان:', 'resanyar' ) . '</b> ' . esc_html( $parts['title'] ),
				'<b>' . esc_html__( 'وضعیت:', 'resanyar' ) . '</b> ' . esc_html( $status_label ),
				'<b>' . esc_html__( 'ویرایش:', 'resanyar' ) . '</b> ' . esc_html( $link ),
			)
		);

		$api->edit_message( $chat_id, $message_id, $text, array() );
	}
}
