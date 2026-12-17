<?php
/**
 * کتابخانه رسانه.
 *
 * @package Siteban
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * کنترلر رسانه.
 */
class SB_Media {

	/**
	 * لیست فایل‌ها.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response
	 */
	public static function index( $request ) {
		$paging = SB_REST::pagination( $request, 36, 96 );

		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => $paging['per_page'],
			'offset'         => $paging['offset'],
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		$search = (string) $request->get_param( 'search' );
		if ( '' !== $search ) {
			$args['s'] = sanitize_text_field( $search );
		}

		$mime  = (string) $request->get_param( 'mime' );
		$mimes = self::mime_groups();

		if ( isset( $mimes[ $mime ] ) ) {
			$args['post_mime_type'] = $mimes[ $mime ];
		}

		$query = new WP_Query( $args );

		$items = array();
		foreach ( $query->posts as $attachment ) {
			$items[] = self::shape( $attachment );
		}

		return rest_ensure_response(
			array(
				'items'    => $items,
				'total'    => (int) $query->found_posts,
				'pages'    => (int) $query->max_num_pages,
				'page'     => $paging['page'],
				'per_page' => $paging['per_page'],
				'counts'   => self::counts(),
			)
		);
	}

	/**
	 * گروه‌های MIME برای فیلتر کتابخانه.
	 *
	 * @return array
	 */
	private static function mime_groups() {
		return array(
			'image'    => 'image',
			'video'    => 'video',
			'audio'    => 'audio',
			'document' => array(
				'application/pdf',
				'application/msword',
				'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				'application/vnd.ms-excel',
				'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
				'application/vnd.ms-powerpoint',
				'application/vnd.openxmlformats-officedocument.presentationml.presentation',
				'application/zip',
				'text/csv',
				'text/plain',
				'text/rtf',
			),
		);
	}

	/**
	 * نوع یک فایل بر اساس MIME.
	 *
	 * @param string $mime نوع MIME.
	 * @return string image|video|audio|document|other
	 */
	public static function kind_of( $mime ) {
		$mime = strtolower( (string) $mime );

		if ( 0 === strpos( $mime, 'image/' ) ) {
			return 'image';
		}

		if ( 0 === strpos( $mime, 'video/' ) ) {
			return 'video';
		}

		if ( 0 === strpos( $mime, 'audio/' ) ) {
			return 'audio';
		}

		if ( in_array( $mime, self::mime_groups()['document'], true ) ) {
			return 'document';
		}

		return 'other';
	}

	/**
	 * شمارش فایل‌ها به تفکیک نوع (تصویر، ویدیو، صدا، سند).
	 *
	 * یک کوئری گروه‌بندی روی MIME و کش کوتاه؛ در فهرست‌های بزرگ هم سریع است.
	 *
	 * @param bool $fresh نادیده گرفتن کش.
	 * @return array
	 */
	public static function counts( $fresh = false ) {
		if ( ! $fresh ) {
			$cached = get_transient( 'sb_media_counts' );

			if ( is_array( $cached ) && isset( $cached['all'] ) ) {
				return $cached;
			}
		}

		global $wpdb;

		$rows = $wpdb->get_results(
			"SELECT post_mime_type, COUNT(*) AS total FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status <> 'trash' GROUP BY post_mime_type"
		);

		$counts = array(
			'all'      => 0,
			'image'    => 0,
			'video'    => 0,
			'audio'    => 0,
			'document' => 0,
			'other'    => 0,
		);

		foreach ( (array) $rows as $row ) {
			$total               = (int) $row->total;
			$counts['all']      += $total;
			$counts[ self::kind_of( $row->post_mime_type ) ] += $total;
		}

		set_transient( 'sb_media_counts', $counts, 300 );

		return $counts;
	}

	/**
	 * پاک‌کردن کش شمارش رسانه.
	 */
	public static function flush_counts() {
		delete_transient( 'sb_media_counts' );
	}

	/**
	 * آپلود فایل.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function store( $request ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه بارگذاری فایل را ندارید.', 403 );
		}

		$files = $request->get_file_params();

		if ( empty( $files['file'] ) ) {
			return SB_Auth::error( 'sb_no_file', 'فایلی ارسال نشده است.', 400 );
		}

		$file = $files['file'];

		if ( ! empty( $file['error'] ) ) {
			return SB_Auth::error( 'sb_upload_error', 'بارگذاری فایل ناموفق بود (کد ' . (int) $file['error'] . ').', 400 );
		}

		$max_mb = max( 1, (int) SB_Settings::get( 'max_upload_mb', 16 ) );
		if ( $file['size'] > $max_mb * MB_IN_BYTES ) {
			return SB_Auth::error( 'sb_too_large', sprintf( 'حجم فایل بیشتر از %d مگابایت است.', $max_mb ), 400 );
		}

		$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'] );
		if ( empty( $check['type'] ) ) {
			return SB_Auth::error( 'sb_bad_type', 'این نوع فایل مجاز نیست.', 400 );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		$attachment_id = media_handle_upload(
			'file',
			0,
			array(
				'post_title' => sanitize_text_field( (string) $request->get_param( 'title' ) ),
			),
			array( 'test_form' => false )
		);

		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		$alt = (string) $request->get_param( 'alt' );
		if ( '' !== $alt ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
		}

		SB_Activity::log( 'media_uploaded', 'attachment', $attachment_id, 'فایل بارگذاری شد: ' . basename( get_attached_file( $attachment_id ) ) );
		self::flush_counts();

		return rest_ensure_response( self::shape( get_post( $attachment_id ) ) );
	}

	/**
	 * حذف فایل.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function destroy( $request ) {
		$id   = (int) $request->get_param( 'id' );
		$post = get_post( $id );

		if ( ! $post || 'attachment' !== $post->post_type ) {
			return SB_Auth::error( 'sb_not_found', 'فایل یافت نشد.', 404 );
		}

		if ( ! current_user_can( 'delete_post', $id ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه حذف این فایل را ندارید.', 403 );
		}

		$name = basename( (string) get_attached_file( $id ) );
		wp_delete_attachment( $id, true );

		SB_Activity::log( 'media_deleted', 'attachment', $id, 'فایل حذف شد: ' . $name );
		self::flush_counts();

		return rest_ensure_response( array( 'ok' => true, 'id' => $id ) );
	}

	/**
	 * برش، چرخش و تغییر اندازه تصویر.
	 *
	 * چرا نسخه تازه؟
	 * تصویر اصلی هیچ‌وقت بازنویسی نمی‌شود؛ نتیجه ویرایش یک فایل تازه در
	 * کتابخانه است. این‌طور اگر کاربر از نتیجه راضی نبود، نسخه اصلی سالم
	 * می‌ماند و در نوشته‌های قبلی هم چیزی خراب نمی‌شود.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function edit( $request ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه ویرایش فایل را ندارید.', 403 );
		}

		$id   = (int) $request->get_param( 'id' );
		$post = get_post( $id );

		if ( ! $post || 'attachment' !== $post->post_type ) {
			return SB_Auth::error( 'sb_not_found', 'تصویر پیدا نشد.', 404 );
		}

		if ( 0 !== strpos( (string) $post->post_mime_type, 'image/' ) ) {
			return SB_Auth::error( 'sb_not_image', 'فقط تصویر قابل ویرایش است.', 400 );
		}

		$path = get_attached_file( $id );

		if ( ! $path || ! file_exists( $path ) ) {
			return SB_Auth::error( 'sb_missing_file', 'فایل تصویر روی سرور پیدا نشد.', 404 );
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		$editor = wp_get_image_editor( $path );

		if ( is_wp_error( $editor ) ) {
			return SB_Auth::error( 'sb_editor', 'این تصویر قابل ویرایش نیست: ' . $editor->get_error_message(), 400 );
		}

		$size   = $editor->get_size();
		$width  = isset( $size['width'] ) ? (int) $size['width'] : 0;
		$height = isset( $size['height'] ) ? (int) $size['height'] : 0;

		$changed = array();

		// ۱) چرخش.
		$rotate = (int) $request->get_param( 'rotate' );

		if ( in_array( $rotate, array( 90, 180, 270 ), true ) ) {
			$editor->rotate( $rotate );
			$changed[] = 'چرخش ' . $rotate . ' درجه';
		}

		// ۲) برش ناحیه‌ای (واحد: پیکسل روی تصویر اصلی).
		$crop = $request->get_param( 'crop' );

		if ( is_array( $crop ) ) {
			$cx = (int) ( $crop['x'] ?? 0 );
			$cy = (int) ( $crop['y'] ?? 0 );
			$cw = (int) ( $crop['width'] ?? 0 );
			$ch = (int) ( $crop['height'] ?? 0 );

			$cx = max( 0, min( $cx, $width - 1 ) );
			$cy = max( 0, min( $cy, $height - 1 ) );
			$cw = max( 1, min( $cw, $width - $cx ) );
			$ch = max( 1, min( $ch, $height - $cy ) );

			if ( $cw !== $width || $ch !== $height || $cx > 0 || $cy > 0 ) {
				$editor->crop( $cx, $cy, $cw, $ch );
				$changed[] = 'برش';
			}
		}

		// ۳) تغییر اندازه.
		$new_w = (int) $request->get_param( 'width' );
		$new_h = (int) $request->get_param( 'height' );

		if ( $new_w > 0 || $new_h > 0 ) {
			$new_w = $new_w > 0 ? max( 16, min( 6000, $new_w ) ) : 0;
			$new_h = $new_h > 0 ? max( 16, min( 6000, $new_h ) ) : 0;

			$editor->resize( $new_w ? $new_w : null, $new_h ? $new_h : null, false );
			$changed[] = 'تغییر اندازه';
		}

		if ( empty( $changed ) ) {
			return SB_Auth::error( 'sb_nothing', 'تغییری برای اعمال نیست.', 400 );
		}

		$ext = pathinfo( $path, PATHINFO_EXTENSION );
		$ext = $ext ? $ext : 'jpg';

		$filename = wp_unique_filename( dirname( $path ), 'sb-edit-' . time() . '.' . $ext );
		$saved    = $editor->save( dirname( $path ) . '/' . $filename );

		if ( is_wp_error( $saved ) ) {
			return SB_Auth::error( 'sb_save_failed', 'ذخیره تصویر ممکن نشد: ' . $saved->get_error_message(), 500 );
		}

		$file = $saved['path'] ?? ( dirname( $path ) . '/' . $filename );
		$mime = $saved['mime-type'] ?? $post->post_mime_type;

		$title = (string) $post->post_title;
		$title = '' !== $title ? $title . ' (ویرایش)' : 'تصویر ویرایش‌شده';

		$new_id = wp_insert_attachment(
			array(
				'post_mime_type' => $mime,
				'post_title'     => sanitize_text_field( $title ),
				'post_content'   => '',
				'post_status'    => 'inherit',
			),
			$file
		);

		if ( is_wp_error( $new_id ) || ! $new_id ) {
			return SB_Auth::error( 'sb_insert_failed', 'ثبت تصویر تازه ممکن نشد.', 500 );
		}

		wp_update_attachment_metadata( $new_id, wp_generate_attachment_metadata( $new_id, $file ) );

		$alt = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		if ( '' !== $alt ) {
			update_post_meta( $new_id, '_wp_attachment_image_alt', $alt );
		}

		SB_Activity::log( 'media_edited', 'attachment', (int) $new_id, 'تصویر ویرایش شد: ' . implode( '، ', $changed ) );
		self::flush_counts();

		return rest_ensure_response(
			array_merge(
				self::shape( get_post( $new_id ) ),
				array( 'ok' => true, 'source_id' => $id, 'changes' => $changed )
			)
		);
	}

	/**
	 * جزئیات یک فایل.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function show( $request ) {
		$id   = (int) $request->get_param( 'id' );
		$post = get_post( $id );

		if ( ! $post || 'attachment' !== $post->post_type ) {
			return SB_Auth::error( 'sb_not_found', 'فایل یافت نشد.', 404 );
		}

		$data           = self::shape( $post );
		$data['caption'] = $post->post_excerpt;
		$data['description'] = $post->post_content;
		$data['author']  = get_the_author_meta( 'display_name', (int) $post->post_author );
		$data['date']    = $post->post_date_gmt;
		$data['path']    = current_user_can( 'upload_files' ) ? (string) get_attached_file( $id ) : '';
		$data['parent']  = (int) $post->post_parent;
		$data['can_edit']= current_user_can( 'edit_post', $id );

		return rest_ensure_response( $data );
	}

	/**
	 * ویرایش عنوان، متن جایگزین، توضیح و توضیح کوتاه فایل.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update( $request ) {
		$id   = (int) $request->get_param( 'id' );
		$post = get_post( $id );

		if ( ! $post || 'attachment' !== $post->post_type ) {
			return SB_Auth::error( 'sb_not_found', 'فایل یافت نشد.', 404 );
		}

		if ( ! current_user_can( 'edit_post', $id ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه ویرایش این فایل را ندارید.', 403 );
		}

		$data = array( 'ID' => $id );

		$title = $request->get_param( 'title' );
		if ( null !== $title ) {
			$data['post_title'] = sanitize_text_field( (string) $title );
		}

		$caption = $request->get_param( 'caption' );
		if ( null !== $caption ) {
			$data['post_excerpt'] = sanitize_textarea_field( (string) $caption );
		}

		$description = $request->get_param( 'description' );
		if ( null !== $description ) {
			$data['post_content'] = wp_kses_post( (string) $description );
		}

		if ( count( $data ) > 1 ) {
			$result = wp_update_post( $data, true );
			if ( is_wp_error( $result ) ) {
				return SB_Auth::error( 'sb_failed', $result->get_error_message(), 400 );
			}
		}

		$alt = $request->get_param( 'alt' );
		if ( null !== $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( (string) $alt ) );
		}

		SB_Activity::log( 'media_updated', 'attachment', $id, 'مشخصات فایل ویرایش شد' );

		return rest_ensure_response( self::shape( get_post( $id ) ) );
	}

	/**
	 * حذف دسته‌ای فایل‌ها.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function bulk( $request ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return SB_Auth::error( 'sb_forbidden', 'اجازه حذف فایل‌ها را ندارید.', 403 );
		}

		$ids = $request->get_param( 'ids' );

		if ( is_string( $ids ) ) {
			$ids = array_values( array_filter( array_map( 'intval', explode( ',', $ids ) ) ) );
		}

		if ( ! is_array( $ids ) || empty( $ids ) ) {
			return SB_Auth::error( 'sb_no_ids', 'فایلی انتخاب نشده است.', 400 );
		}

		$done   = 0;
		$failed = 0;

		foreach ( array_slice( array_map( 'intval', $ids ), 0, 50 ) as $id ) {
			$post = get_post( $id );

			if ( ! $post || 'attachment' !== $post->post_type || ! current_user_can( 'delete_post', $id ) ) {
				$failed++;
				continue;
			}

			if ( wp_delete_attachment( $id, true ) ) {
				$done++;
			} else {
				$failed++;
			}
		}

		SB_Activity::log( 'media_bulk_deleted', 'attachment', 0, 'حذف دسته‌ای فایل‌ها: ' . $done . ' مورد' );
		self::flush_counts();

		return rest_ensure_response(
			array(
				'ok'      => $failed === 0,
				'done'    => $done,
				'failed'  => $failed,
				'message' => $done . ' فایل حذف شد' . ( $failed ? ' و ' . $failed . ' ناموفق بود.' : '.' ),
			)
		);
	}

	/**
	 * شکل خروجی فایل.
	 *
	 * @param WP_Post $attachment فایل.
	 * @return array
	 */
	private static function shape( $attachment ) {
		$meta   = wp_get_attachment_metadata( $attachment->ID );
		$sizes  = array();
		$mime   = (string) $attachment->post_mime_type;
		$kind   = self::kind_of( $mime );
		$url    = wp_get_attachment_url( $attachment->ID );
		$image  = wp_get_attachment_image_url( $attachment->ID, 'medium' );

		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $key => $size ) {
				$size_url = wp_get_attachment_image_url( $attachment->ID, $key );
				if ( $size_url ) {
					$sizes[ $key ] = $size_url;
				}
			}
		}

		$file = (string) get_attached_file( $attachment->ID );

		return array(
			'id'        => (int) $attachment->ID,
			'title'     => $attachment->post_title ? $attachment->post_title : basename( $file ),
			'filename'  => basename( $file ),
			'mime'      => $mime,
			'kind'      => $kind,
			'is_image'  => 'image' === $kind,
			'is_video'  => 'video' === $kind,
			'is_audio'  => 'audio' === $kind,
			'url'       => $url,
			'thumb'     => $image ? $image : ( 'image' === $kind ? $url : '' ),
			'sizes'     => $sizes,
			'width'     => isset( $meta['width'] ) ? (int) $meta['width'] : 0,
			'height'    => isset( $meta['height'] ) ? (int) $meta['height'] : 0,
			'filesize'  => isset( $meta['filesize'] ) ? (int) $meta['filesize'] : 0,
			'duration'  => isset( $meta['length_formatted'] ) ? (string) $meta['length_formatted'] : '',
			'alt'       => (string) get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true ),
			'date'      => $attachment->post_date_gmt,
		);
	}
}
