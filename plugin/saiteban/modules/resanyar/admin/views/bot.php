<?php
/**
 * Bot settings view.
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

$bot       = isset( $settings['bot'] ) && is_array( $settings['bot'] ) ? $settings['bot'] : array();
$platform  = isset( $bot['platform'] ) ? sanitize_key( (string) $bot['platform'] ) : '';
$platforms = Resanyar_Settings::bot_platform_keys();
$secret    = isset( $bot['webhook_secret'] ) ? (string) $bot['webhook_secret'] : '';
$webhook   = ( '' !== $platform && '' !== $secret ) ? Resanyar_Bot::webhook_url( $platform, true ) : '';

$platform_names = array();
foreach ( $platforms as $key ) {
	$sender                    = isset( $senders[ $key ] ) ? $senders[ $key ] : null;
	$platform_names[ $key ]    = $sender ? $sender->get_name() : $key;
}

$selected_platform = $platform;
$platform_config   = '' !== $selected_platform ? Resanyar_Settings::platform( $selected_platform ) : array();
$has_token         = ! empty( $platform_config['token'] );

$post_types = get_post_types( array( 'public' => true ), 'objects' );
unset( $post_types['attachment'] );

$publish_type     = isset( $bot['publish_post_type'] ) ? sanitize_key( (string) $bot['publish_post_type'] ) : 'post';
$publish_taxonomy = isset( $bot['publish_taxonomy'] ) ? sanitize_key( (string) $bot['publish_taxonomy'] ) : '';
$publish_status   = isset( $bot['publish_status'] ) ? sanitize_key( (string) $bot['publish_status'] ) : 'draft';
$comments_mode    = isset( $bot['comments_mode'] ) ? sanitize_key( (string) $bot['comments_mode'] ) : 'buttons';
$comments_state   = isset( $bot['comments_status'] ) ? sanitize_key( (string) $bot['comments_status'] ) : 'all';
$taxonomies       = array();
$skip_taxonomies  = array( 'nav_menu', 'link_category', 'post_format', 'wp_theme', 'wp_template_part_area', 'wp_pattern_category' );
foreach ( get_taxonomies( array(), 'objects' ) as $taxonomy_object ) {
	if ( in_array( $taxonomy_object->name, $skip_taxonomies, true ) ) {
		continue;
	}
	if ( ! empty( $taxonomy_object->public ) || ! empty( $taxonomy_object->show_ui ) ) {
		$taxonomies[] = $taxonomy_object;
	}
}
?>
<div class="rsn-page">
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rsn-form">
		<input type="hidden" name="action" value="resanyar_save_bot" />
		<?php wp_nonce_field( 'resanyar_save_bot', 'resanyar_nonce' ); ?>

		<div class="rsn-page__head">
			<div>
				<h2 class="rsn-page__title"><?php esc_html_e( 'ربات پیام‌رسان', 'resanyar' ); ?></h2>
				<p class="rsn-page__lead"><?php esc_html_e( 'با یک ربات بله یا تلگرام می‌توانید از داخل پیام‌رسان مطلب منتشر کنید و دیدگاه‌های جدید را تأیید، رد یا پاسخ دهید. هر دو قابلیت در همین یک ربات ادغام شده‌اند.', 'resanyar' ); ?></p>
			</div>
		</div>

		<nav class="rsn-subnav" aria-label="<?php esc_attr_e( 'بخش‌های تنظیمات ربات', 'resanyar' ); ?>">
			<a href="#rsn-bot-guide"><?php esc_html_e( 'راهنمای ربات', 'resanyar' ); ?></a>
			<a href="#rsn-bot-connect"><?php esc_html_e( 'اتصال و دسترسی', 'resanyar' ); ?></a>
			<a href="#rsn-bot-webhook"><?php esc_html_e( 'وب‌هوک و تست', 'resanyar' ); ?></a>
			<a href="#rsn-bot-publish"><?php esc_html_e( 'تنظیمات انتشار پست', 'resanyar' ); ?></a>
			<a href="#rsn-bot-comments"><?php esc_html_e( 'تنظیمات کامنت‌ها', 'resanyar' ); ?></a>
		</nav>

		<section class="rsn-card rsn-bot-guide" id="rsn-bot-guide">
			<header class="rsn-card__head">
				<h3><?php esc_html_e( 'راهنمای ربات؛ داخل ربات چه دکمه‌ای بزنم؟', 'resanyar' ); ?></h3>
			</header>
			<div class="rsn-guide-grid">
				<div class="rsn-guide-box">
					<h4><?php esc_html_e( 'این ربات چه کاری انجام می‌دهد؟', 'resanyar' ); ?></h4>
					<ul>
						<li><?php esc_html_e( 'انتشار پست: متن مطلب را در چت ربات بفرستید؛ خط اول عنوان می‌شود. دسته را انتخاب می‌کنید و مطلب را ثبت می‌کنید. تصویر هم می‌توانید اضافه کنید.', 'resanyar' ); ?></li>
						<li><?php esc_html_e( 'کامنت دیدن: دیدگاه‌های جدید با دکمه‌های تأیید، رد، اسپم، حذف و پاسخ به همین ربات می‌آیند؛ به همان دکمه‌ها جواب می‌دهید.', 'resanyar' ); ?></li>
						<li><?php esc_html_e( 'هر دو قابلیت قبلاً دو ربات جدا بودند و حالا با همین یک ربات کار می‌کنند.', 'resanyar' ); ?></li>
					</ul>
				</div>
				<div class="rsn-guide-box">
					<h4><?php esc_html_e( 'دکمه‌های داخل ربات', 'resanyar' ); ?></h4>
					<p><?php esc_html_e( 'در چت ربات /start یا /help را بفرستید تا منوی دکمه‌ای باز شود:', 'resanyar' ); ?></p>
					<ul>
						<li><code>📝 ساخت مطلب جدید</code> <?php esc_html_e( 'شروع ساخت مطلب (مثل دستور /new)', 'resanyar' ); ?></li>
						<li><code>📖 راهنمای گام‌به‌گام</code> <?php esc_html_e( 'آموزش کامل مراحل', 'resanyar' ); ?></li>
						<li><code>💬 مدیریت دیدگاه‌ها</code> <?php esc_html_e( 'توضیح دکمه‌های هر دیدگاه', 'resanyar' ); ?></li>
						<li><code>⚙️ وضعیت قابلیت‌ها</code> <?php esc_html_e( 'اینکه انتشار پست و کامنت‌ها روشن‌اند یا نه', 'resanyar' ); ?></li>
						<li><code>🆔 شناسهٔ من</code> <?php esc_html_e( 'نمایش شناسهٔ کاربر و گفت‌وگو برای فهرست مجاز', 'resanyar' ); ?></li>
					</ul>
					<p><?php esc_html_e( 'دستورها: /new ساخت مطلب، /cancel لغو، /id شناسه‌ها، /help همین راهنما.', 'resanyar' ); ?></p>
				</div>
				<div class="rsn-guide-box">
					<h4><?php esc_html_e( 'برای فعال شدن چه کنم؟', 'resanyar' ); ?></h4>
					<ol>
						<li>
							<?php
							printf(
								/* translators: %s: platforms page link. */
								esc_html__( 'توکن ربات را در صفحهٔ «%s» ثبت کنید.', 'resanyar' ),
								'<a href="' . esc_url( Resanyar_Admin::page_url( 'resanyar-platforms' ) ) . '">' . esc_html__( 'پلتفرم‌ها', 'resanyar' ) . '</a>'
							);
							?>
						</li>
						<li><?php esc_html_e( 'در بخش «اتصال ربات» همین صفحه، تیک «فعال‌کردن ربات» را بزنید، پلتفرم را انتخاب کنید و ذخیره کنید.', 'resanyar' ); ?></li>
						<li><?php esc_html_e( 'پس از ذخیره، آدرس وب‌هوک و منوی دستورها خودکار در پیام‌رسان ثبت می‌شود؛ اگر ثبت خودکار ناموفق بود، در بخش «وب‌هوک و تست» دکمهٔ «ثبت / به‌روزرسانی وب‌هوک» را بزنید.', 'resanyar' ); ?></li>
						<li><?php esc_html_e( 'در بخش «دسترسی مجاز»، شناسهٔ کاربر یا گفت‌وگوی خود را وارد و ذخیره کنید. برای دیدن شناسه پس از افزودن، /id را به ربات بفرستید.', 'resanyar' ); ?></li>
						<li><?php esc_html_e( 'برای انتشار پست، در «تنظیمات انتشار پست» تیک «فعال‌کردن ساخت مطلب از چت» و برای کامنت‌ها در «تنظیمات کامنت‌ها» تیک «فعال‌کردن اطلاع‌رسانی دیدگاه‌ها» را بزنید و ذخیره کنید.', 'resanyar' ); ?></li>
						<li><?php esc_html_e( 'در ربات /start را بفرستید و از دکمه‌های منو استفاده کنید.', 'resanyar' ); ?></li>
					</ol>
				</div>
			</div>
		</section>

		<div class="rsn-grid rsn-grid--two">
			<section class="rsn-card" id="rsn-bot-connect">
				<header class="rsn-card__head">
					<h3><?php esc_html_e( 'اتصال ربات', 'resanyar' ); ?></h3>
				</header>

				<label class="rsn-check rsn-check--row">
					<input type="checkbox" name="resanyar[enabled]" value="1" <?php checked( ! empty( $bot['enabled'] ) ); ?> />
					<span>
						<strong><?php esc_html_e( 'فعال‌کردن ربات', 'resanyar' ); ?></strong>
						<small><?php esc_html_e( 'تا وقتی این گزینه خاموش باشد، آدرس وب‌هوک درخواست‌ها را نمی‌پذیرد و هیچ پیامی پردازش نمی‌شود.', 'resanyar' ); ?></small>
					</span>
				</label>

				<div class="rsn-field">
					<label for="rsn-bot-platform"><?php esc_html_e( 'پلتفرم ربات', 'resanyar' ); ?></label>
					<select id="rsn-bot-platform" name="resanyar[platform]">
						<option value=""><?php esc_html_e( 'انتخاب کنید…', 'resanyar' ); ?></option>
						<?php foreach ( $platforms as $key ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $platform, $key ); ?>>
								<?php echo esc_html( $platform_names[ $key ] ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="rsn-help">
						<?php esc_html_e( 'توکن ربات باید از صفحهٔ پلتفرم‌ها وارد شده باشد.', 'resanyar' ); ?>
						<a href="<?php echo esc_url( Resanyar_Admin::page_url( 'resanyar-platforms' ) ); ?>"><?php esc_html_e( 'رفتن به پلتفرم‌ها', 'resanyar' ); ?></a>
					</p>
					<?php if ( '' !== $selected_platform && ! $has_token ) : ?>
						<p class="rsn-help rsn-help--warn"><?php esc_html_e( 'برای پلتفرم انتخاب‌شده هنوز توکن ثبت نشده است؛ تا وارد نشود ربات کار نمی‌کند.', 'resanyar' ); ?></p>
					<?php endif; ?>
				</div>

				<div class="rsn-field">
					<label for="rsn-bot-webhook"><?php esc_html_e( 'آدرس وب‌هوک ربات', 'resanyar' ); ?></label>
					<div class="rsn-input-wrap rsn-input-wrap--action">
						<input
							type="text"
							id="rsn-bot-webhook"
							value="<?php echo esc_attr( $webhook ); ?>"
							readonly
							dir="ltr"
							spellcheck="false"
							data-rsn-copy-input
							placeholder="<?php esc_attr_e( 'ابتدا پلتفرم را انتخاب و ذخیره کنید.', 'resanyar' ); ?>"
						/>
						<?php if ( '' !== $webhook ) : ?>
							<button type="button" class="rsn-btn rsn-btn--ghost rsn-btn--small" data-rsn-copy="<?php echo esc_attr( $webhook ); ?>">
								<?php esc_html_e( 'کپی', 'resanyar' ); ?>
							</button>
						<?php endif; ?>
					</div>
					<p class="rsn-help"><?php esc_html_e( 'این آدرس با ذخیرهٔ تنظیمات به‌صورت خودکار در پیام‌رسان ثبت می‌شود. برای ثبت دستی، همین آدرس کامل (همراه با پارامتر secret) را در setWebhook قرار دهید؛ اگر پلتفرم اجازهٔ سربرگ امن بدهد، می‌توانید به‌جای پارامتر secret از سربرگ X-Resanyar-Secret یا X-Telegram-Bot-Api-Secret-Token با همین مقدار استفاده کنید.', 'resanyar' ); ?></p>
				</div>

				<label class="rsn-check rsn-check--row">
					<input type="checkbox" name="resanyar[regenerate_secret]" value="1" />
					<span>
						<strong><?php esc_html_e( 'ساخت مجدد کد امنیتی وب‌هوک', 'resanyar' ); ?></strong>
						<small><?php esc_html_e( 'پس از ذخیره، آدرس وب‌هوک تغییر می‌کند و باید نسخهٔ جدید را در پلتفرم ثبت کنید.', 'resanyar' ); ?></small>
					</span>
				</label>
			</section>

			<section class="rsn-card" id="rsn-bot-access">
				<header class="rsn-card__head">
					<h3><?php esc_html_e( 'دسترسی مجاز', 'resanyar' ); ?></h3>
				</header>
				<p class="rsn-help"><?php esc_html_e( 'فقط کاربران یا گفت‌وگوهای فهرست‌شده می‌توانند از ربات استفاده کنند. اگر هر دو فهرست خالی باشند، همهٔ درخواست‌ها رد می‌شوند. برای دیدن شناسه‌ها، پس از افزودن خودتان در فهرست کاربر، دستور /id را به ربات بفرستید.', 'resanyar' ); ?></p>

				<div class="rsn-field">
					<label for="rsn-bot-users"><?php esc_html_e( 'شناسهٔ کاربران مجاز', 'resanyar' ); ?></label>
					<textarea id="rsn-bot-users" name="resanyar[allowed_users]" rows="4" dir="ltr" placeholder="123456789"><?php echo esc_textarea( isset( $bot['allowed_users'] ) ? $bot['allowed_users'] : '' ); ?></textarea>
					<p class="rsn-help"><?php esc_html_e( 'هر شناسه در یک خط یا با ویرگول جدا شود.', 'resanyar' ); ?></p>
				</div>

				<div class="rsn-field">
					<label for="rsn-bot-chats"><?php esc_html_e( 'شناسهٔ گفت‌وگوها یا کانال‌های مجاز', 'resanyar' ); ?></label>
					<textarea id="rsn-bot-chats" name="resanyar[allowed_chats]" rows="4" dir="ltr" placeholder="-1001234567890"><?php echo esc_textarea( isset( $bot['allowed_chats'] ) ? $bot['allowed_chats'] : '' ); ?></textarea>
					<p class="rsn-help"><?php esc_html_e( 'دیدگاه‌های جدید و هشدارهای خطای ارسال به این گفت‌وگوها فرستاده می‌شوند. اگر خالی باشد، از کانال‌های پلتفرم ربات استفاده می‌شود.', 'resanyar' ); ?></p>
				</div>
			</section>
		</div>

		<section class="rsn-card" id="rsn-bot-webhook">
			<header class="rsn-card__head">
				<h3><?php esc_html_e( 'وب‌هوک و تست ربات', 'resanyar' ); ?></h3>
			</header>
			<p class="rsn-help"><?php esc_html_e( 'با هر بار ذخیرهٔ تنظیمات (وقتی ربات فعال و پلتفرم انتخاب شده باشد)، آدرس وب‌هوک و منوی دستورها خودکار در پیام‌رسان ثبت می‌شود. اگر دکمه‌های ربات در چت نیامد یا کار نکرد، این دکمه‌ها وضعیت واقعی را از خود پیام‌رسان می‌گیرند و مشکل را نشان می‌دهند:', 'resanyar' ); ?></p>
			<div class="rsn-test__actions rsn-bot-actions">
				<button type="button" class="rsn-btn rsn-btn--primary" data-rsn-bot-op="set">
					<?php esc_html_e( 'ثبت / به‌روزرسانی وب‌هوک', 'resanyar' ); ?>
				</button>
				<button type="button" class="rsn-btn rsn-btn--ghost" data-rsn-bot-op="test">
					<?php esc_html_e( 'تست وب‌هوک و اتصال', 'resanyar' ); ?>
				</button>
				<button type="button" class="rsn-btn rsn-btn--ghost" data-rsn-bot-op="sendmenu">
					<?php esc_html_e( 'ارسال منوی دکمه‌ای به چت', 'resanyar' ); ?>
				</button>
				<button type="button" class="rsn-btn rsn-btn--ghost" data-rsn-bot-op="testcomment">
					<?php esc_html_e( 'تست اطلاع‌رسانی دیدگاه', 'resanyar' ); ?>
				</button>
				<button type="button" class="rsn-btn rsn-btn--ghost" data-rsn-bot-op="status">
					<?php esc_html_e( 'بررسی وضعیت', 'resanyar' ); ?>
				</button>
				<button type="button" class="rsn-btn rsn-btn--danger-ghost" data-rsn-bot-op="delete">
					<?php esc_html_e( 'حذف وب‌هوک', 'resanyar' ); ?>
				</button>
			</div>
			<div class="rsn-connection-results" data-rsn-bot-output hidden></div>
			<p class="rsn-help"><?php esc_html_e( '«ارسال منوی دکمه‌ای به چت» پیام منوی اصلی ربات را همراه دکمه‌ها به اولین شناسهٔ مجاز (گفت‌وگو یا کاربر) می‌فرستد تا دکمه‌ها را همان‌جا ببینید و امتحان کنید. اگر ربات هنوز در فهرست مجاز نیست، در چت ربات /start بفرستید تا شناسهٔ خودتان را نشان دهد.', 'resanyar' ); ?></p>
			<p class="rsn-help"><?php esc_html_e( '«تست اطلاع‌رسانی دیدگاه» وضعیت فعال‌بودن ربات، تیک اطلاع‌رسانی دیدگاه‌ها، پلتفرم و توکن، فیلتر دیدگاه‌ها و فهرست دریافت‌کنندگان را نشان می‌دهد و یک پیام آزمایشی به همهٔ آن‌ها می‌فرستد تا علت نیامدن دیدگاه‌ها مشخص شود. خطای ارسال در صفحهٔ «گزارش‌ها» هم ثبت می‌شود.', 'resanyar' ); ?></p>
		</section>

		<div class="rsn-grid rsn-grid--two">
			<section class="rsn-card" id="rsn-bot-publish">
				<header class="rsn-card__head">
					<h3><?php esc_html_e( 'تنظیمات انتشار پست', 'resanyar' ); ?></h3>
				</header>

				<label class="rsn-check rsn-check--row">
					<input type="checkbox" name="resanyar[publish_enabled]" value="1" <?php checked( ! empty( $bot['publish_enabled'] ) ); ?> />
					<span>
						<strong><?php esc_html_e( 'فعال‌کردن ساخت مطلب از چت', 'resanyar' ); ?></strong>
						<small><?php esc_html_e( 'کافی است متن مطلب را به ربات بفرستید؛ خط اول عنوان می‌شود. سپس دسته را انتخاب و مطلب را ثبت می‌کنید و می‌توانید یک تصویر هم اضافه کنید.', 'resanyar' ); ?></small>
					</span>
				</label>

				<div class="rsn-field">
					<label for="rsn-bot-type"><?php esc_html_e( 'نوع محتوای ساخته‌شده', 'resanyar' ); ?></label>
					<select id="rsn-bot-type" name="resanyar[publish_post_type]">
						<?php foreach ( $post_types as $type => $object ) : ?>
							<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $publish_type, $type ); ?>>
								<?php echo esc_html( $object->labels->singular_name ); ?> (<?php echo esc_html( $type ); ?>)
							</option>
						<?php endforeach; ?>
					</select>
					<p class="rsn-help"><?php esc_html_e( 'دکمه‌های دسته‌بندی در ربات از تاکسونومی همین نوع محتوا خوانده می‌شوند؛ مثلاً برای وبلاگ، دسته‌های وبلاگ نمایش داده می‌شوند نه دسته‌های نوشته‌ها.', 'resanyar' ); ?></p>
				</div>

				<div class="rsn-field">
					<label for="rsn-bot-taxonomy"><?php esc_html_e( 'دسته‌بندی (تاکسونومی) دکمه‌های ربات', 'resanyar' ); ?></label>
					<select id="rsn-bot-taxonomy" name="resanyar[publish_taxonomy]">
						<option value="" <?php selected( $publish_taxonomy, '' ); ?>><?php esc_html_e( 'خودکار (تاکسونومی اصلی همین نوع محتوا)', 'resanyar' ); ?></option>
						<?php foreach ( $taxonomies as $taxonomy ) : ?>
							<option value="<?php echo esc_attr( $taxonomy->name ); ?>" <?php selected( $publish_taxonomy, $taxonomy->name ); ?>>
								<?php echo esc_html( $taxonomy->labels->singular_name ); ?> (<?php echo esc_html( $taxonomy->name ); ?>)
							</option>
						<?php endforeach; ?>
					</select>
					<p class="rsn-help"><?php esc_html_e( 'اگر نوع محتوای ساخته‌شده را عوض کردید و تاکسونومی آن نوع فرق دارد، گزینهٔ «خودکار» را نگه دارید یا تاکسونومی همان نوع را انتخاب کنید.', 'resanyar' ); ?></p>
				</div>

				<div class="rsn-field">
					<label for="rsn-bot-status"><?php esc_html_e( 'وضعیت پیش‌فرض مطلب', 'resanyar' ); ?></label>
					<select id="rsn-bot-status" name="resanyar[publish_status]">
						<option value="draft" <?php selected( $publish_status, 'draft' ); ?>><?php esc_html_e( 'پیش‌نویس (پیشنهادی)', 'resanyar' ); ?></option>
						<option value="pending" <?php selected( $publish_status, 'pending' ); ?>><?php esc_html_e( 'در انتظار بررسی', 'resanyar' ); ?></option>
						<option value="publish" <?php selected( $publish_status, 'publish' ); ?>><?php esc_html_e( 'منتشرشده', 'resanyar' ); ?></option>
					</select>
					<p class="rsn-help"><?php esc_html_e( 'پیش‌نویس امن‌ترین گزینه است؛ مطلب پس از ثبت در پیشخوان وردپرس قابل ویرایش و انتشار است.', 'resanyar' ); ?></p>
				</div>

				<div class="rsn-field rsn-field--small">
					<label for="rsn-bot-cats"><?php esc_html_e( 'تعداد دسته‌های نمایش‌داده‌شده', 'resanyar' ); ?></label>
					<input
						type="number"
						id="rsn-bot-cats"
						name="resanyar[publish_categories]"
						value="<?php echo esc_attr( isset( $bot['publish_categories'] ) ? (int) $bot['publish_categories'] : 12 ); ?>"
						min="1"
						max="40"
						step="1"
					/>
				</div>

				<div class="rsn-field">
					<label for="rsn-bot-author"><?php esc_html_e( 'نویسندهٔ مطلب‌های ساخته‌شده', 'resanyar' ); ?></label>
					<?php
					wp_dropdown_users(
						array(
							'name'              => 'resanyar[author]',
							'id'                => 'rsn-bot-author',
							'selected'          => isset( $bot['author'] ) ? (int) $bot['author'] : 0,
							'show_option_none'  => __( 'اولین مدیر سایت', 'resanyar' ),
							'option_none_value' => 0,
							'capability'        => 'edit_posts',
						)
					);
					?>
				</div>
			</section>

			<section class="rsn-card" id="rsn-bot-comments">
				<header class="rsn-card__head">
					<h3><?php esc_html_e( 'تنظیمات کامنت‌ها', 'resanyar' ); ?></h3>
				</header>

				<label class="rsn-check rsn-check--row">
					<input type="checkbox" name="resanyar[comments_enabled]" value="1" <?php checked( ! empty( $bot['comments_enabled'] ) ); ?> />
					<span>
						<strong><?php esc_html_e( 'فعال‌کردن اطلاع‌رسانی دیدگاه‌ها', 'resanyar' ); ?></strong>
						<small><?php esc_html_e( 'دیدگاه‌های جدید به گفت‌وگوهای مجاز و چت خصوصی کاربران مجاز فرستاده می‌شوند. اسپم‌ها، دیدگاه‌های حذف‌شده و پاسخ‌هایی که خود ربات ثبت می‌کند نادیده گرفته می‌شوند.', 'resanyar' ); ?></small>
					</span>
				</label>

				<div class="rsn-field">
					<label for="rsn-bot-cmode"><?php esc_html_e( 'حالت کار', 'resanyar' ); ?></label>
					<select id="rsn-bot-cmode" name="resanyar[comments_mode]">
						<option value="buttons" <?php selected( $comments_mode, 'buttons' ); ?>><?php esc_html_e( 'همراه دکمه‌های تأیید، رد، اسپم، حذف و پاسخ', 'resanyar' ); ?></option>
						<option value="notify" <?php selected( $comments_mode, 'notify' ); ?>><?php esc_html_e( 'فقط اطلاع‌رسانی (بدون دکمه)', 'resanyar' ); ?></option>
					</select>
				</div>

				<div class="rsn-field">
					<label for="rsn-bot-cstatus"><?php esc_html_e( 'دیدگاه‌های قابل اطلاع‌رسانی', 'resanyar' ); ?></label>
					<select id="rsn-bot-cstatus" name="resanyar[comments_status]">
						<option value="all" <?php selected( $comments_state, 'all' ); ?>><?php esc_html_e( 'همهٔ دیدگاه‌های جدید (تأییدشده و در انتظار)', 'resanyar' ); ?></option>
						<option value="pending" <?php selected( $comments_state, 'pending' ); ?>><?php esc_html_e( 'فقط دیدگاه‌های در انتظار تأیید', 'resanyar' ); ?></option>
					</select>
					<p class="rsn-help"><?php esc_html_e( 'اگر سایت شما دیدگاه‌ها را خودکار تأیید می‌کند، گزینهٔ «همهٔ دیدگاه‌های جدید» را انتخاب کنید تا آن‌ها هم به ربات بیایند.', 'resanyar' ); ?></p>
				</div>

				<p class="rsn-help"><?php esc_html_e( 'دیدگاه‌های جدید به گفت‌وگوهای مجاز و همچنین به چت خصوصی کاربران مجاز فرستاده می‌شوند؛ اگر هر دو خالی باشند، از کانال‌های پلتفرم ربات استفاده می‌شود. ربات باید در آن گفت‌وگو یا کانال عضو/ادمین باشد و یک‌بار در چت آن /start زده باشید.', 'resanyar' ); ?></p>
			</section>
		</div>

		<div class="rsn-form__footer">
			<button type="submit" class="rsn-btn rsn-btn--primary"><?php esc_html_e( 'ذخیرهٔ تغییرات', 'resanyar' ); ?></button>
			<span class="rsn-help"><?php esc_html_e( 'کد امنیتی وب‌هوک فقط برای مدیران نمایش داده می‌شود و هرگز در گزارش‌ها ثبت نمی‌شود.', 'resanyar' ); ?></span>
		</div>
	</form>
</div>
