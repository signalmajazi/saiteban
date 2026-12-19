<?php
/**
 * Test send view.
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

$recent = Resanyar_Stats::recent( 1 );
?>
<div class="rsn-page">
	<div class="rsn-page__head">
		<div>
			<h2 class="rsn-page__title"><?php esc_html_e( 'تست ارسال', 'resanyar' ); ?></h2>
			<p class="rsn-page__lead"><?php esc_html_e( 'یک مطلب نمونه را انتخاب کنید و پیام ساخته‌شده را به پلتفرم‌های دلخواه بفرستید تا از صحت اتصال و قالب مطمئن شوید. این ارسال‌ها در آمار ثبت می‌شوند.', 'resanyar' ); ?></p>
		</div>
	</div>

	<div class="rsn-grid rsn-grid--two">
		<section class="rsn-card">
			<header class="rsn-card__head">
				<h3><?php esc_html_e( '۱. انتخاب مطلب', 'resanyar' ); ?></h3>
			</header>

			<div class="rsn-field">
				<label for="rsn-test-search"><?php esc_html_e( 'جست‌وجوی مطلب', 'resanyar' ); ?></label>
				<div class="rsn-search">
					<input
						type="search"
						id="rsn-test-search"
						placeholder="<?php esc_attr_e( 'عنوان مطلب را بنویسید…', 'resanyar' ); ?>"
						autocomplete="off"
						data-test-search
					/>
					<ul class="rsn-search__results" data-test-results hidden></ul>
				</div>
				<input type="hidden" id="rsn-test-post" value="" data-test-post />
				<p class="rsn-selected-post" data-test-selected-post hidden></p>
			</div>

			<div class="rsn-field rsn-id-lookup">
				<label for="rsn-test-id"><?php esc_html_e( 'یا شناسهٔ عددی مطلب را وارد کنید', 'resanyar' ); ?></label>
				<div class="rsn-id-lookup__row">
					<input
						type="number"
						id="rsn-test-id"
						min="1"
						step="1"
						inputmode="numeric"
						dir="ltr"
						placeholder="16663"
						autocomplete="off"
						data-test-id
					/>
					<button type="button" class="rsn-btn rsn-btn--ghost rsn-btn--sm" data-test-lookup>
						<?php esc_html_e( 'آوردن مطلب', 'resanyar' ); ?>
					</button>
				</div>
				<p class="rsn-help"><?php esc_html_e( 'شناسهٔ عددی مطلب (مثلاً 16663) را وارد کنید تا مطلب منتشرشده پیدا شود و بتوانید همان را برای تست ارسال کنید.', 'resanyar' ); ?></p>
				<p class="rsn-help rsn-id-lookup__status" data-test-id-status hidden></p>
			</div>
		</section>

		<section class="rsn-card">
			<header class="rsn-card__head">
				<h3><?php esc_html_e( '۲. انتخاب پلتفرم‌ها', 'resanyar' ); ?></h3>
			</header>

			<div class="rsn-check-grid rsn-check-grid--compact">
				<?php foreach ( $senders as $key => $sender ) : ?>
					<label class="rsn-check rsn-check--card">
						<input type="checkbox" class="rsn-test-platform" value="<?php echo esc_attr( $key ); ?>" <?php checked( $sender->is_enabled() ); ?> />
						<span>
							<span class="rsn-logo rsn-logo--<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $sender->get_monogram() ); ?></span>
							<strong><?php echo esc_html( $sender->get_name() ); ?></strong>
							<small>
								<?php
								if ( $sender->is_configured() ) {
									esc_html_e( 'آماده', 'resanyar' );
								} elseif ( 'webhook' === $key ) {
									esc_html_e( 'آدرس یا کلید امضا وارد نشده', 'resanyar' );
								} else {
									esc_html_e( 'توکن یا شناسه وارد نشده', 'resanyar' );
								}
								?>
							</small>
						</span>
					</label>
				<?php endforeach; ?>
			</div>

			<div class="rsn-test__actions">
				<button type="button" class="rsn-btn rsn-btn--primary" data-test-send>
					<?php esc_html_e( 'ارسال پیام آزمایشی', 'resanyar' ); ?>
				</button>
				<span class="rsn-spinner" data-test-spinner hidden></span>
			</div>
		</section>
	</div>

	<div class="rsn-grid rsn-grid--two">
		<section class="rsn-card" data-connection-card>
			<header class="rsn-card__head">
				<h3><?php esc_html_e( 'تست اتصال پلتفرم‌ها', 'resanyar' ); ?></h3>
				<button type="button" class="rsn-btn rsn-btn--ghost rsn-btn--sm" data-connection-test="all">
					<?php esc_html_e( 'تست همه', 'resanyar' ); ?>
				</button>
			</header>
			<p class="rsn-help"><?php esc_html_e( 'با این تست، توکن ربات هر پلتفرم مستقیم از سرور خود پیام‌رسان بررسی می‌شود و برای وب‌هوک یک درخواست آزمایشی (ping) به آدرس ثبت‌شده فرستاده می‌شود؛ بدون اینکه پیامی به کانال یا گروه ارسال شود. برای این کار توکن و دسترسی اینترنت سرور لازم است.', 'resanyar' ); ?></p>

			<div class="rsn-connection-list">
				<?php foreach ( $senders as $key => $sender ) : ?>
					<?php
					if ( 'webhook' === $key ) {
						$status = $sender->is_configured()
							? __( 'آدرس و کلید امضا ثبت شده', 'resanyar' )
							: __( 'آدرس یا کلید امضا وارد نشده', 'resanyar' );
					} else {
						$config = $sender->get_config();
						$status = '' !== trim( (string) ( isset( $config['token'] ) ? $config['token'] : '' ) )
							? __( 'توکن ثبت شده', 'resanyar' )
							: __( 'توکن وارد نشده', 'resanyar' );
					}
					?>
					<div class="rsn-connection-row">
						<span class="rsn-connection-row__name">
							<span class="rsn-logo rsn-logo--<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $sender->get_monogram() ); ?></span>
							<strong><?php echo esc_html( $sender->get_name() ); ?></strong>
							<small><?php echo esc_html( $status ); ?></small>
						</span>
						<button type="button" class="rsn-btn rsn-btn--ghost rsn-btn--sm" data-connection-test="<?php echo esc_attr( $key ); ?>">
							<?php esc_html_e( 'تست اتصال', 'resanyar' ); ?>
						</button>
					</div>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="rsn-card">
			<header class="rsn-card__head">
				<h3><?php esc_html_e( 'نتیجهٔ تست اتصال', 'resanyar' ); ?></h3>
			</header>
			<p class="rsn-help" data-connection-placeholder><?php esc_html_e( 'هنوز تستی انجام نشده است. روی «تست اتصال» یکی از پلتفرم‌ها یا «تست همه» بزنید تا نتیجه همین‌جا نمایش داده شود.', 'resanyar' ); ?></p>
			<div class="rsn-test-results rsn-connection-results" data-connection-output></div>
		</section>
	</div>

	<section class="rsn-card" data-test-results-card hidden>
		<header class="rsn-card__head">
			<h3><?php esc_html_e( 'نتیجهٔ ارسال', 'resanyar' ); ?></h3>
		</header>
		<div class="rsn-test-results" data-test-output></div>
	</section>

	<?php if ( ! empty( $recent ) ) : ?>
		<?php $last = $recent[0]; ?>
		<p class="rsn-help">
			<?php
			printf(
				/* translators: 1: post title, 2: platform name, 3: relative time. */
				esc_html__( 'آخرین تلاش ثبت‌شده: «%1$s» برای %2$s، %3$s.', 'resanyar' ),
				esc_html( get_the_title( (int) $last['post_id'] ) ? get_the_title( (int) $last['post_id'] ) : __( 'مطلب حذف‌شده', 'resanyar' ) ),
				esc_html( isset( $senders[ $last['platform'] ] ) ? $senders[ $last['platform'] ]->get_name() : $last['platform'] ),
				esc_html( resanyar_time_ago( resanyar_local_timestamp( $last['created_at'] ) ) )
			);
			?>
		</p>
	<?php endif; ?>

	<section class="rsn-card rsn-tips">
		<header class="rsn-card__head">
			<h3><?php esc_html_e( 'نکته‌های تست', 'resanyar' ); ?></h3>
		</header>
		<ul class="rsn-placeholder-guide">
			<li><code><?php esc_html_e( 'اتصال ناموفق', 'resanyar' ); ?></code><span><?php esc_html_e( 'یعنی توکن ربات اشتباه است، آدرس وب‌هوک مقصد در دسترس نیست یا سرور سایت به پیام‌رسان دسترسی ندارد.', 'resanyar' ); ?></span></li>
			<li><code><?php esc_html_e( 'توکن ناقص', 'resanyar' ); ?></code><span><?php esc_html_e( 'توکن را کامل و بدون فاصله از پنل ربات کپی کنید.', 'resanyar' ); ?></span></li>
			<li><code><?php esc_html_e( 'وب‌هوک', 'resanyar' ); ?></code><span><?php esc_html_e( 'برای وب‌هوک، آدرس مقصد باید پاسخ موفق بدهد و کلید امضا با تنظیمات مقصد یکی باشد.', 'resanyar' ); ?></span></li>
			<li><code><?php esc_html_e( 'ارسال آزمایشی', 'resanyar' ); ?></code><span><?php esc_html_e( 'برای بررسی قالب پیام و تصویر، از بخش «انتخاب مطلب» و «انتخاب پلتفرم‌ها» در بالای همین صفحه استفاده کنید.', 'resanyar' ); ?></span></li>
		</ul>
	</section>
</div>
