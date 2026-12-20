<?php
/**
 * مدیریت کاربران.
 *
 * @package Siteban
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * کنترلر کاربران.
 */
class SB_Users {

	/**
	 * لیست کاربران.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response
	 */
	public static function index( $request ) {
		$paging = SB_REST::pagination( $request, 25, 100 );

		$args = array(
			'number'  => $paging['per_page'],
			'offset'  => $paging['offset'],
			'orderby' => 'registered',
			'order'   => 'DESC',
			'fields'  => 'all',
		);

		$search = (string) $request->get_param( 'search' );
		if ( '' !== $search ) {
			$args['search'] = '*' . sanitize_text_field( $search ) . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name', 'user_nicename' );
		}

		$role = (string) $request->get_param( 'role' );
		if ( '' !== $role && 'all' !== $role ) {
			$args['role'] = sanitize_key( $role );
		}

		$query = new WP_User_Query( $args );

		$items = array();
		foreach ( $query->get_results() as $user ) {
			$items[] = self::shape( $user );
		}

		return rest_ensure_response(
			array(
				'items'    => $items,
				'total'    => (int) $query->get_total(),
				'pages'    => (int) ceil( $query->get_total() / $paging['per_page'] ),
				'roles'    => self::roles(),
				'page'     => $paging['page'],
				'per_page' => $paging['per_page'],
			)
		);
	}

	/**
	 * نقش‌های موجود.
	 *
	 * @return array
	 */
	private static function roles() {
		$names = wp_roles()->get_names();
		$out   = array();

		foreach ( $names as $slug => $label ) {
			$out[] = array(
				'slug'  => $slug,
				'label' => translate_user_role( $label ),
			);
		}

		return $out;
	}

	/**
	 * ساخت کاربر.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function store( $request ) {
		$login = sanitize_user( (string) $request->get_param( 'username' ), true );
		$email = sanitize_email( (string) $request->get_param( 'email' ) );
		$pass  = (string) $request->get_param( 'password' );

		if ( '' === $login || '' === $email ) {
			return SB_Auth::error( 'sb_missing', 'نام کاربری و ایمیل لازم است.', 400 );
		}

		if ( ! is_email( $email ) ) {
			return SB_Auth::error( 'sb_bad_email', 'ایمیل معتبر نیست.', 400 );
		}

		$generated = false;
		if ( strlen( $pass ) < 8 ) {
			$pass      = wp_generate_password( 16, true, false );
			$generated = true;
		}

		if ( username_exists( $login ) || email_exists( $email ) ) {
			return SB_Auth::error( 'sb_exists', 'این نام کاربری یا ایمیل قبلاً ثبت شده است.', 400 );
		}

		$role = sanitize_key( (string) $request->get_param( 'role' ) );
		if ( ! in_array( $role, array_keys( wp_roles()->get_names() ), true ) ) {
			$role = 'subscriber';
		}

		$first_name = sanitize_text_field( (string) $request->get_param( 'first_name' ) );
		$last_name  = sanitize_text_field( (string) $request->get_param( 'last_name' ) );
		$display    = sanitize_text_field( (string) $request->get_param( 'display_name' ) );
		if ( '' === $display ) {
			$display = sanitize_text_field( (string) $request->get_param( 'name' ) );
		}
		if ( '' === $display ) {
			$display = trim( $first_name . ' ' . $last_name );
		}
		if ( '' === $display ) {
			$display = $login;
		}

		$data = array(
			'user_login'   => $login,
			'user_email'   => $email,
			'user_pass'    => $pass,
			'display_name' => $display,
			'first_name'   => $first_name,
			'last_name'    => $last_name,
			'nickname'     => sanitize_text_field( (string) $request->get_param( 'nickname' ) ),
			'user_url'     => esc_url_raw( (string) $request->get_param( 'website' ) ),
			'description'  => sanitize_textarea_field( (string) $request->get_param( 'description' ) ),
			'role'         => $role,
		);

		$user_id = wp_insert_user( $data );

		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		$phone = self::clean_phone( (string) $request->get_param( 'phone' ) );
		if ( '' === $phone ) {
			$phone = self::clean_phone( (string) $request->get_param( 'mobile' ) );
		}
		if ( '' !== $phone ) {
			self::save_phone( $user_id, $phone );
		}

		$notify = (bool) $request->get_param( 'notify' );
		if ( $notify ) {
			wp_new_user_notification( $user_id, null, 'user' );
		}

		SB_Activity::log( 'user_created', 'user', $user_id, 'کاربر ساخته شد: ' . $login );

		return rest_ensure_response(
			array(
				'ok'               => true,
				'user'             => self::shape( get_user_by( 'id', $user_id ) ),
				'generated_password' => $generated ? $pass : '',
				'message'          => 'کاربر ساخته شد.',
			)
		);
	}

	/**
	 * پاک‌سازی شماره تلفن.
	 *
	 * @param string $value مقدار ورودی.
	 * @return string
	 */
	private static function clean_phone( $value ) {
		$value = trim( sanitize_text_field( $value ) );

		return '' === $value ? '' : preg_replace( '/[^0-9+\-\s()]/', '', $value );
	}

	/**
	 * ذخیره شماره تلفن در متاهای رایج کاربر (ووکامرس و متای ساده).
	 *
	 * @param int    $user_id شناسهٔ کاربر.
	 * @param string $phone   شماره تلفن.
	 */
	private static function save_phone( $user_id, $phone ) {
		update_user_meta( $user_id, 'billing_phone', $phone );
		update_user_meta( $user_id, 'phone', $phone );
		update_user_meta( $user_id, 'mobile', $phone );
	}

	/**
	 * ویرایش کاربر.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update( $request ) {
		$id   = (int) $request->get_param( 'id' );
		$user = get_user_by( 'id', $id );

		if ( ! $user ) {
			return SB_Auth::error( 'sb_not_found', 'کاربر یافت نشد.', 404 );
		}

		$data = array( 'ID' => $id );

		if ( $request->has_param( 'name' ) ) {
			$data['display_name'] = sanitize_text_field( (string) $request->get_param( 'name' ) );
		}

		if ( $request->has_param( 'first_name' ) ) {
			$data['first_name'] = sanitize_text_field( (string) $request->get_param( 'first_name' ) );
		}

		if ( $request->has_param( 'last_name' ) ) {
			$data['last_name'] = sanitize_text_field( (string) $request->get_param( 'last_name' ) );
		}

		if ( $request->has_param( 'nickname' ) ) {
			$data['nickname'] = sanitize_text_field( (string) $request->get_param( 'nickname' ) );
		}

		if ( $request->has_param( 'website' ) ) {
			$data['user_url'] = esc_url_raw( (string) $request->get_param( 'website' ) );
		}

		if ( $request->has_param( 'description' ) ) {
			$data['description'] = sanitize_textarea_field( (string) $request->get_param( 'description' ) );
		}

		if ( $request->has_param( 'display_name' ) ) {
			$display = sanitize_text_field( (string) $request->get_param( 'display_name' ) );
			if ( '' !== $display ) {
				$data['display_name'] = $display;
			}
		}

		$email = sanitize_email( (string) $request->get_param( 'email' ) );
		if ( '' !== $email ) {
			if ( ! is_email( $email ) ) {
				return SB_Auth::error( 'sb_bad_email', 'ایمیل معتبر نیست.', 400 );
			}
			if ( (int) email_exists( $email ) && (int) email_exists( $email ) !== $id ) {
				return SB_Auth::error( 'sb_email_taken', 'این ایمیل برای کاربر دیگری ثبت شده است.', 400 );
			}
			$data['user_email'] = $email;
		}

		$role = sanitize_key( (string) $request->get_param( 'role' ) );
		if ( '' !== $role ) {
			if ( ! in_array( $role, array_keys( wp_roles()->get_names() ), true ) ) {
				return SB_Auth::error( 'sb_bad_role', 'نقش نامعتبر است.', 400 );
			}

			if ( $id === get_current_user_id() && 'administrator' !== $role ) {
				return SB_Auth::error( 'sb_self_demote', 'نمی‌توانید نقش مدیر را از حساب خودتان بردارید.', 400 );
			}

			$data['role'] = $role;
		}

		$result = wp_update_user( $data );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( $request->has_param( 'phone' ) || $request->has_param( 'mobile' ) ) {
			$phone = self::clean_phone( (string) $request->get_param( 'phone' ) );
			if ( '' === $phone ) {
				$phone = self::clean_phone( (string) $request->get_param( 'mobile' ) );
			}
			self::save_phone( $id, $phone );
		}

		SB_Activity::log( 'user_updated', 'user', $id, 'کاربر ویرایش شد: ' . $user->user_login );

		return rest_ensure_response( array( 'ok' => true, 'user' => self::shape( get_user_by( 'id', $id ) ) ) );
	}

	/**
	 * تغییر رمز.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function password( $request ) {
		$id   = (int) $request->get_param( 'id' );
		$user = get_user_by( 'id', $id );

		if ( ! $user ) {
			return SB_Auth::error( 'sb_not_found', 'کاربر یافت نشد.', 404 );
		}

		$password = (string) $request->get_param( 'password' );

		if ( '' === $password ) {
			$reset_key = get_password_reset_key( $user );
			if ( is_wp_error( $reset_key ) ) {
				return $reset_key;
			}

			$link = network_site_url( 'wp-login.php?action=rp&key=' . $reset_key . '&login=' . rawurlencode( $user->user_login ), 'login' );
			$sent = wp_mail(
				$user->user_email,
				'بازیابی رمز عبور',
				"برای تعیین رمز جدید از این پیوند استفاده کنید:\n" . $link
			);

			SB_Activity::log( 'password_reset_sent', 'user', $id, 'پیوند بازیابی رمز ارسال شد' );

			return rest_ensure_response(
				array(
					'ok'      => (bool) $sent,
					'link'    => $link,
					'message' => $sent ? 'پیوند بازیابی به ایمیل کاربر ارسال شد.' : 'ارسال ایمیل ممکن نشد؛ پیوند را دستی ارسال کنید.',
				)
			);
		}

		$result = SB_Security::set_password( $id, $password );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		SB_Activity::log( 'password_changed', 'user', $id, 'رمز عبور تغییر کرد و همه نشست‌ها بسته شد' );

		return rest_ensure_response( array( 'ok' => true, 'message' => 'رمز عبور تغییر کرد و نشست‌های فعال بسته شد.' ) );
	}

	/**
	 * بستن نشست‌های کاربر.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function revoke_sessions( $request ) {
		$id = (int) $request->get_param( 'id' );

		if ( ! get_user_by( 'id', $id ) ) {
			return SB_Auth::error( 'sb_not_found', 'کاربر یافت نشد.', 404 );
		}

		WP_Session_Tokens::get_instance( $id )->destroy_all();

		SB_Activity::log( 'sessions_revoked', 'user', $id, 'همه نشست‌های کاربر بسته شد' );

		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * حذف کاربر.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function destroy( $request ) {
		$id = (int) $request->get_param( 'id' );

		if ( $id === get_current_user_id() ) {
			return SB_Auth::error( 'sb_self_delete', 'حساب خودتان را نمی‌توانید حذف کنید.', 400 );
		}

		$user = get_user_by( 'id', $id );
		if ( ! $user ) {
			return SB_Auth::error( 'sb_not_found', 'کاربر یافت نشد.', 404 );
		}

		require_once ABSPATH . 'wp-admin/includes/user.php';

		$login = $user->user_login;
		if ( ! wp_delete_user( $id ) ) {
			return SB_Auth::error( 'sb_failed', 'حذف کاربر ممکن نشد.', 400 );
		}

		SB_Activity::log( 'user_deleted', 'user', $id, 'کاربر حذف شد: ' . $login );

		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * شکل خروجی کاربر.
	 *
	 * @param WP_User $user کاربر.
	 * @return array
	 */
	private static function shape( $user ) {
		$roles = (array) $user->roles;

		$role_names = wp_roles()->get_names();
		$primary    = $roles ? reset( $roles ) : '';
		$label      = '';

		if ( '' !== $primary && isset( $role_names[ $primary ] ) ) {
			$label = translate_user_role( $role_names[ $primary ] );
		}

		return array(
			'id'           => (int) $user->ID,
			'login'        => $user->user_login,
			'name'         => $user->display_name,
			'display_name' => $user->display_name,
			'first_name'   => (string) get_user_meta( $user->ID, 'first_name', true ),
			'last_name'    => (string) get_user_meta( $user->ID, 'last_name', true ),
			'nickname'     => (string) get_user_meta( $user->ID, 'nickname', true ),
			'website'      => $user->user_url,
			'description'  => (string) $user->description,
			'email'        => $user->user_email,
			'role'         => $primary,
			'role_label'   => $label,
			'roles'        => array_values( $roles ),
			'avatar'       => get_avatar_url( $user->ID, array( 'size' => 96 ) ),
			'registered'   => $user->user_registered,
			'posts'        => (int) count_user_posts( $user->ID, 'post' ),
			'is_self'      => (int) $user->ID === get_current_user_id(),
			'is_admin'     => self::is_admin_user( $user ),
			'phone'        => self::phone_of( $user->ID ),
			'can_edit'     => current_user_can( 'edit_user', $user->ID ),
		);
	}

	/**
	 * آیا این کاربر مدیر سایت است؟
	 *
	 * @param WP_User $user کاربر.
	 * @return bool
	 */
	private static function is_admin_user( $user ) {
		if ( in_array( 'administrator', (array) $user->roles, true ) ) {
			return true;
		}

		return is_multisite() && is_super_admin( $user->ID );
	}

	/**
	 * شماره تلفن ثبت‌شدهٔ کاربر (پروفایل ووکامرس یا متای سفارشی).
	 *
	 * @param int $user_id شناسهٔ کاربر.
	 * @return string
	 */
	private static function phone_of( $user_id ) {
		$keys = array( 'billing_phone', 'phone', 'mobile', 'shipping_phone' );

		foreach ( $keys as $key ) {
			$value = get_user_meta( $user_id, $key, true );

			if ( is_string( $value ) && '' !== trim( $value ) ) {
				return trim( $value );
			}
		}

		return '';
	}

	/**
	 * ارسال ایمیل به کاربر از پیشخوان.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function email( $request ) {
		$id   = (int) $request->get_param( 'id' );
		$user = get_user_by( 'id', $id );

		if ( ! $user ) {
			return SB_Auth::error( 'sb_not_found', 'کاربر یافت نشد.', 404 );
		}

		$subject = sanitize_text_field( (string) $request->get_param( 'subject' ) );
		$message = sanitize_textarea_field( (string) $request->get_param( 'message' ) );

		if ( '' === $subject || '' === $message ) {
			return SB_Auth::error( 'sb_missing', 'موضوع و متن پیام لازم است.', 400 );
		}

		if ( ! is_email( $user->user_email ) ) {
			return SB_Auth::error( 'sb_bad_email', 'ایمیل این کاربر معتبر نیست.', 400 );
		}

		$sent = wp_mail( $user->user_email, $subject, $message );

		SB_Activity::log(
			'user_email_sent',
			'user',
			$id,
			$sent ? 'ایمیل به کاربر ارسال شد: ' . $user->user_login : 'ارسال ایمیل ممکن نشد: ' . $user->user_login
		);

		if ( ! $sent ) {
			return SB_Auth::error( 'sb_mail_failed', 'ارسال ایمیل ممکن نشد. تنظیمات ایمیل سایت یا افزونه SMTP را بررسی کنید.', 400 );
		}

		return rest_ensure_response(
			array(
				'ok'      => true,
				'message' => 'ایمیل به ' . $user->user_email . ' ارسال شد.',
			)
		);
	}
}
