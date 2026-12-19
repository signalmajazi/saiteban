<?php
/**
 * General settings view.
 *
 * @package Resanyar
 *
 * @var array                               $settings Plugin settings.
 * @var Resanyar_Manager                    $manager  Sender manager.
 * @var array<string, Resanyar_Sender_Base> $senders  Registered senders.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$general    = isset( $settings['general'] ) ? $settings['general'] : array();
$selected   = isset( $general['post_types'] ) && is_array( $general['post_types'] ) ? $general['post_types'] : array( 'post' );
$post_types = get_post_types( array( 'public' => true ), 'objects' );
unset( $post_types['attachment'] );
?>
<div class="rsn-page">
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rsn-form">
		<input type="hidden" name="action" value="resanyar_save_general" />
		<?php wp_nonce_field( 'resanyar_save_general', 'resanyar_nonce' ); ?>

		<div class="rsn-page__head">
			<div>
				<h2 class="rsn-page__title"><?php esc_html_e( 'تنظیمات عمومی', 'resanyar' ); ?></h2>
				<p class="rsn-page__lead"><?php esc_html_e( 'مشخص کنید ارسال خودکار روی کدام نوع محتوا کار کند و رفتار کلی ارسال چگونه باشد.', 'resanyar' ); ?></p>
			</div>
		</div>

		<section class="rsn-card">
			<header class="rsn-card__head">
				<h3><?php esc_html_e( 'نوع محتوای پشتیبانی‌شده', 'resanyar' ); ?></h3>
			</header>
			<p class="rsn-help"><?php esc_html_e( 'هر نوع محتوایی که انتخاب کنید، هنگام انتشار به‌صورت خودکار به پیام‌رسان‌های فعال ارسال می‌شود و جعبهٔ ارسال دستی نیز در ویرایشگر آن نمایش داده می‌شود.', 'resanyar' ); ?></p>

			<div class="rsn-check-grid">
				<?php foreach ( $post_types as $type => $object ) : ?>
					<label class="rsn-check rsn-check--card">
						<input
							type="checkbox"
							name="resanyar[post_types][]"
							value="<?php echo esc_attr( $type ); ?>"
							<?php checked( in_array( $type, $selected, true ) ); ?>
						/>
						<span>
							<strong><?php echo esc_html( $object->labels->name ); ?></strong>
							<small><?php echo esc_html( $type ); ?></small>
						</span>
					</label>
				<?php endforeach; ?>
			</div>
		</section>

		<div class="rsn-grid rsn-grid--two">
			<section class="rsn-card">
				<header class="rsn-card__head">
					<h3><?php esc_html_e( 'رفتار ارسال', 'resanyar' ); ?></h3>
				</header>

				<label class="rsn-check rsn-check--row">
					<input type="checkbox" name="resanyar[send_on_update]" value="1" <?php checked( ! empty( $general['send_on_update'] ) ); ?> />
					<span>
						<strong><?php esc_html_e( 'ارسال مجدد پس از ویرایش مطلب', 'resanyar' ); ?></strong>
						<small><?php esc_html_e( 'اگر مطلب منتشرشده‌ای که هنوز به یک پلتفرم ارسال نشده ویرایش شود، ارسال برای همان پلتفرم زمان‌بندی می‌شود. مطالبی که قبلاً ارسال شده‌اند دوباره فرستاده نمی‌شوند.', 'resanyar' ); ?></small>
					</span>
				</label>

				<label class="rsn-check rsn-check--row">
					<input type="checkbox" name="resanyar[send_image]" value="1" <?php checked( ! isset( $general['send_image'] ) || ! empty( $general['send_image'] ) ); ?> />
					<span>
						<strong><?php esc_html_e( 'ارسال تصویر شاخص همراه پیام', 'resanyar' ); ?></strong>
						<small><?php esc_html_e( 'اگر خاموش باشد، همهٔ پیام‌ها فقط به‌صورت متنی ارسال می‌شوند. اگر تصویر دانلود نشود، پیام به‌صورت خودکار متنی می‌رود.', 'resanyar' ); ?></small>
					</span>
				</label>

				<label class="rsn-check rsn-check--row">
					<input type="checkbox" name="resanyar[debug_mode]" value="1" <?php checked( ! empty( $general['debug_mode'] ) ); ?> />
					<span>
						<strong><?php esc_html_e( 'ثبت گزارش کامل', 'resanyar' ); ?></strong>
						<small><?php esc_html_e( 'رویدادهای عادی ارسال نیز در صفحهٔ گزارش‌ها ذخیره می‌شوند. خطاها همیشه ثبت می‌شوند.', 'resanyar' ); ?></small>
					</span>
				</label>
			</section>

			<section class="rsn-card">
				<header class="rsn-card__head">
					<h3><?php esc_html_e( 'متن و طول پیام', 'resanyar' ); ?></h3>
				</header>

				<div class="rsn-field">
					<label for="rsn-website-url"><?php esc_html_e( 'آدرس وب‌سایت (برای جای‌نگهدار {website_url} و {post_link})', 'resanyar' ); ?></label>
					<input
						type="url"
						id="rsn-website-url"
						name="resanyar[website_url]"
						value="<?php echo esc_attr( isset( $general['website_url'] ) ? $general['website_url'] : '' ); ?>"
						dir="ltr"
						placeholder="https://example.com"
					/>
					<p class="rsn-help"><?php esc_html_e( 'اگر خالی باشد، آدرس اصلی همین سایت استفاده می‌شود. لینک پست کوتاه ساخته می‌شود تا پیام شلوغ نشود (مثلاً https://example.com/16663).', 'resanyar' ); ?></p>
				</div>

				<div class="rsn-field">
					<label for="rsn-link-format"><?php esc_html_e( 'قالب لینک پست ({post_link})', 'resanyar' ); ?></label>
					<?php $link_format = isset( $general['link_format'] ) ? $general['link_format'] : 'site_id'; ?>
					<select id="rsn-link-format" name="resanyar[link_format]">
						<option value="site_id" <?php selected( $link_format, 'site_id' ); ?>><?php esc_html_e( 'آدرس سایت + شناسهٔ عددی (مثلاً https://example.com/16663)', 'resanyar' ); ?></option>
						<option value="wp_short" <?php selected( $link_format, 'wp_short' ); ?>><?php esc_html_e( 'لینک کوتاه پیش‌فرض وردپرس (مثلاً https://example.com/?p=16663)', 'resanyar' ); ?></option>
						<option value="permalink" <?php selected( $link_format, 'permalink' ); ?>><?php esc_html_e( 'لینک کامل و دائمی مطلب (نشانی پیش‌فرض وردپرس)', 'resanyar' ); ?></option>
					</select>
					<p class="rsn-help"><?php esc_html_e( 'حالت پیشنهادی، «آدرس سایت + شناسهٔ عددی» است؛ کوتاه است و به نامک طولانی مطلب وابسته نیست.', 'resanyar' ); ?></p>
				</div>

				<div class="rsn-field">
					<label for="rsn-footer"><?php esc_html_e( 'متن پایانی', 'resanyar' ); ?></label>
					<textarea id="rsn-footer" name="resanyar[footer_text]" rows="3" dir="auto"><?php echo esc_textarea( isset( $general['footer_text'] ) ? $general['footer_text'] : '' ); ?></textarea>
					<p class="rsn-help"><?php esc_html_e( 'این متن همیشه در پایین همهٔ پیام‌های ارسالی اضافه می‌شود، حتی اگر در قالب جای‌نگهدار {footer} نباشد.', 'resanyar' ); ?></p>
				</div>

				<div class="rsn-field rsn-field--small">
					<label for="rsn-max-desc"><?php esc_html_e( 'حداکثر طول توضیحات (نویسه)', 'resanyar' ); ?></label>
					<input
						type="number"
						id="rsn-max-desc"
						name="resanyar[max_description]"
						value="<?php echo esc_attr( isset( $general['max_description'] ) ? (int) $general['max_description'] : 600 ); ?>"
						min="0"
						max="5000"
						step="50"
					/>
					<p class="rsn-help"><?php esc_html_e( 'توضیحات طولانی‌تر کوتاه می‌شوند. مقدار ۰ یعنی بدون محدودیت.', 'resanyar' ); ?></p>
				</div>
			</section>

			<section class="rsn-card">
				<header class="rsn-card__head">
					<h3><?php esc_html_e( 'تلاش مجدد و هشدار خطا', 'resanyar' ); ?></h3>
				</header>

				<label class="rsn-check rsn-check--row">
					<input type="checkbox" name="resanyar[retry_enabled]" value="1" <?php checked( ! isset( $general['retry_enabled'] ) || ! empty( $general['retry_enabled'] ) ); ?> />
					<span>
						<strong><?php esc_html_e( 'تلاش مجدد خودکار در صورت خطا', 'resanyar' ); ?></strong>
						<small><?php esc_html_e( 'اگر ارسال خودکار ناموفق باشد، با فاصلهٔ چند دقیقه‌ای دوباره تلاش می‌شود. فقط کانال‌هایی که ارسالشان ناموفق بوده دوباره ارسال می‌شوند.', 'resanyar' ); ?></small>
					</span>
				</label>

				<div class="rsn-field rsn-field--small">
					<label for="rsn-retry-max"><?php esc_html_e( 'حداکثر تعداد تلاش مجدد', 'resanyar' ); ?></label>
					<input
						type="number"
						id="rsn-retry-max"
						name="resanyar[retry_max]"
						value="<?php echo esc_attr( isset( $general['retry_max'] ) ? (int) $general['retry_max'] : 3 ); ?>"
						min="1"
						max="10"
						step="1"
					/>
					<p class="rsn-help"><?php esc_html_e( 'فاصلهٔ تلاش‌ها به‌صورت تدریجی زیاد می‌شود (۱، ۲، ۴ و … دقیقه، حداکثر ۱۵ دقیقه).', 'resanyar' ); ?></p>
				</div>

				<label class="rsn-check rsn-check--row">
					<input type="checkbox" name="resanyar[notify_errors]" value="1" <?php checked( ! isset( $general['notify_errors'] ) || ! empty( $general['notify_errors'] ) ); ?> />
					<span>
						<strong><?php esc_html_e( 'اطلاع‌رسانی خطای نهایی به مدیر', 'resanyar' ); ?></strong>
						<small><?php esc_html_e( 'پس از پایان همهٔ تلاش‌ها، یک ایمیل به مدیر سایت و در صورت فعال‌بودن ربات، یک پیام به گفت‌وگوهای مجاز فرستاده می‌شود.', 'resanyar' ); ?></small>
					</span>
				</label>
			</section>
		</div>

		<div class="rsn-form__footer">
			<button type="submit" class="rsn-btn rsn-btn--primary"><?php esc_html_e( 'ذخیرهٔ تغییرات', 'resanyar' ); ?></button>
		</div>
	</form>
</div>
