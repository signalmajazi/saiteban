<?php
/**
 * Dashboard view.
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

$totals   = Resanyar_Stats::totals();
$summary  = Resanyar_Stats::summary();
$recent   = Resanyar_Stats::recent( 6 );
$enabled  = 0;
$ready    = 0;

foreach ( $senders as $sender ) {
	if ( $sender->is_enabled() ) {
		$enabled++;
		if ( $sender->is_configured() ) {
			$ready++;
		}
	}
}

$success_rate = ( $totals['success'] + $totals['error'] ) > 0
	? round( $totals['success'] * 100 / ( $totals['success'] + $totals['error'] ) )
	: 0;
?>
<div class="rsn-page">
	<section class="rsn-hero">
		<div>
			<h2 class="rsn-page__title"><?php esc_html_e( 'پیشخوان رسانیار', 'resanyar' ); ?></h2>
			<p class="rsn-page__lead"><?php esc_html_e( 'هر مطلب منتشرشده را به‌صورت خودکار و با قالب دلخواه شما به کانال‌ها و گروه‌های پیام‌رسان‌ها بفرستید.', 'resanyar' ); ?></p>
		</div>
		<div class="rsn-hero__actions">
			<a class="rsn-btn rsn-btn--primary" href="<?php echo esc_url( Resanyar_Admin::page_url( 'resanyar-platforms' ) ); ?>"><?php esc_html_e( 'تنظیم پلتفرم‌ها', 'resanyar' ); ?></a>
			<a class="rsn-btn rsn-btn--ghost" href="<?php echo esc_url( Resanyar_Admin::page_url( 'resanyar-test' ) ); ?>"><?php esc_html_e( 'ارسال آزمایشی', 'resanyar' ); ?></a>
		</div>
	</section>

	<section class="rsn-cards rsn-cards--four">
		<div class="rsn-card rsn-stat">
			<span class="rsn-stat__label"><?php esc_html_e( 'پلتفرم‌های فعال', 'resanyar' ); ?></span>
			<strong class="rsn-stat__value"><?php echo esc_html( number_format_i18n( $enabled ) ); ?></strong>
			<span class="rsn-stat__note">
				<?php
				printf(
					/* translators: %s: number of configured platforms. */
					esc_html__( '%s پلتفرم آمادهٔ ارسال است.', 'resanyar' ),
					esc_html( number_format_i18n( $ready ) )
				);
				?>
			</span>
		</div>
		<div class="rsn-card rsn-stat">
			<span class="rsn-stat__label"><?php esc_html_e( 'ارسال‌های موفق', 'resanyar' ); ?></span>
			<strong class="rsn-stat__value rsn-stat__value--ok"><?php echo esc_html( number_format_i18n( $totals['success'] ) ); ?></strong>
			<span class="rsn-stat__note"><?php esc_html_e( 'از ابتدای نصب تاکنون', 'resanyar' ); ?></span>
		</div>
		<div class="rsn-card rsn-stat">
			<span class="rsn-stat__label"><?php esc_html_e( 'ارسال‌های ناموفق', 'resanyar' ); ?></span>
			<strong class="rsn-stat__value rsn-stat__value--err"><?php echo esc_html( number_format_i18n( $totals['error'] ) ); ?></strong>
			<span class="rsn-stat__note">
				<a href="<?php echo esc_url( Resanyar_Admin::page_url( 'resanyar-stats' ) ); ?>"><?php esc_html_e( 'مشاهدهٔ جزئیات', 'resanyar' ); ?></a>
			</span>
		</div>
		<div class="rsn-card rsn-stat">
			<span class="rsn-stat__label"><?php esc_html_e( 'نرخ موفقیت', 'resanyar' ); ?></span>
			<strong class="rsn-stat__value"><?php echo esc_html( number_format_i18n( $success_rate ) . '٪' ); ?></strong>
			<span class="rsn-stat__note"><?php esc_html_e( 'از مجموع تلاش‌های ثبت‌شده', 'resanyar' ); ?></span>
		</div>
	</section>

	<div class="rsn-grid rsn-grid--sidebar">
		<section class="rsn-card">
			<header class="rsn-card__head">
				<h3><?php esc_html_e( 'وضعیت پلتفرم‌ها', 'resanyar' ); ?></h3>
				<a class="rsn-link" href="<?php echo esc_url( Resanyar_Admin::page_url( 'resanyar-platforms' ) ); ?>"><?php esc_html_e( 'مدیریت', 'resanyar' ); ?></a>
			</header>

			<ul class="rsn-platform-list">
				<?php foreach ( $senders as $key => $sender ) : ?>
					<?php
					$is_enabled   = $sender->is_enabled();
					$is_configured = $sender->is_configured();
					$row          = isset( $summary[ $key ] ) ? $summary[ $key ] : array( 'success' => 0, 'error' => 0 );

					if ( $is_enabled && $is_configured ) {
						$state = __( 'فعال', 'resanyar' );
						$pill  = 'ok';
					} elseif ( $is_enabled ) {
						$state = __( 'ناقص', 'resanyar' );
						$pill  = 'warn';
					} else {
						$state = __( 'غیرفعال', 'resanyar' );
						$pill  = 'off';
					}
					?>
					<li class="rsn-platform-list__item">
						<span class="rsn-logo rsn-logo--<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $sender->get_monogram() ); ?></span>
						<div class="rsn-platform-list__main">
							<strong><?php echo esc_html( $sender->get_name() ); ?></strong>
							<span>
								<?php
								printf(
									/* translators: 1: success count, 2: error count. */
									esc_html__( 'موفق: %1$s · خطا: %2$s', 'resanyar' ),
									esc_html( number_format_i18n( $row['success'] ) ),
									esc_html( number_format_i18n( $row['error'] ) )
								);
								?>
							</span>
						</div>
						<span class="rsn-pill rsn-pill--<?php echo esc_attr( $pill ); ?>"><?php echo esc_html( $state ); ?></span>
						<a class="rsn-link" href="<?php echo esc_url( Resanyar_Admin::page_url( 'resanyar-platforms', array( 'focus' => $key ) ) ); ?>"><?php esc_html_e( 'تنظیم', 'resanyar' ); ?></a>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>

		<section class="rsn-card">
			<header class="rsn-card__head">
				<h3><?php esc_html_e( 'آخرین ارسال‌ها', 'resanyar' ); ?></h3>
				<a class="rsn-link" href="<?php echo esc_url( Resanyar_Admin::page_url( 'resanyar-stats' ) ); ?>"><?php esc_html_e( 'همه', 'resanyar' ); ?></a>
			</header>

			<?php if ( empty( $recent ) ) : ?>
				<p class="rsn-empty"><?php esc_html_e( 'هنوز ارسالی ثبت نشده است. پس از انتشار نخستین مطلب، نتیجه اینجا نمایش داده می‌شود.', 'resanyar' ); ?></p>
			<?php else : ?>
				<ul class="rsn-activity">
					<?php foreach ( $recent as $row ) : ?>
						<?php
						$platform_name = isset( $senders[ $row['platform'] ] ) ? $senders[ $row['platform'] ]->get_name() : $row['platform'];
						$post_title    = get_the_title( (int) $row['post_id'] );
						$post_title    = $post_title ? $post_title : __( 'مطلب حذف‌شده', 'resanyar' );
						$is_success    = 'success' === $row['status'];
						$timestamp     = resanyar_local_timestamp( $row['created_at'] );
						?>
						<li class="rsn-activity__item rsn-activity__item--<?php echo $is_success ? 'ok' : 'err'; ?>">
							<span class="rsn-activity__dot"></span>
							<div class="rsn-activity__body">
								<strong><?php echo esc_html( $post_title ); ?></strong>
								<span><?php echo esc_html( $platform_name ); ?> · <?php echo esc_html( resanyar_time_ago( $timestamp ) ); ?></span>
							</div>
							<span class="rsn-pill rsn-pill--<?php echo $is_success ? 'ok' : 'err'; ?>">
								<?php echo $is_success ? esc_html__( 'موفق', 'resanyar' ) : esc_html__( 'خطا', 'resanyar' ); ?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
	</div>

	<section class="rsn-card rsn-setup">
		<header class="rsn-card__head">
			<h3><?php esc_html_e( 'شروع سریع', 'resanyar' ); ?></h3>
		</header>
		<ol class="rsn-steps">
			<li>
				<a href="<?php echo esc_url( Resanyar_Admin::page_url( 'resanyar-platforms' ) ); ?>"><?php esc_html_e( 'یک پلتفرم را فعال کنید', 'resanyar' ); ?></a>
				<span><?php esc_html_e( 'توکن ربات و شناسهٔ کانال را وارد کنید.', 'resanyar' ); ?></span>
			</li>
			<li>
				<a href="<?php echo esc_url( Resanyar_Admin::page_url( 'resanyar-template' ) ); ?>"><?php esc_html_e( 'قالب پیام را بسازید', 'resanyar' ); ?></a>
				<span><?php esc_html_e( 'جای‌نگهدارها را با فیلدهای مطلب خود پر کنید.', 'resanyar' ); ?></span>
			</li>
			<li>
				<a href="<?php echo esc_url( Resanyar_Admin::page_url( 'resanyar-general' ) ); ?>"><?php esc_html_e( 'نوع محتوا را مشخص کنید', 'resanyar' ); ?></a>
				<span><?php esc_html_e( 'نوشته، برگه یا هر نوع محتوای دیگری را انتخاب کنید.', 'resanyar' ); ?></span>
			</li>
			<li>
				<a href="<?php echo esc_url( Resanyar_Admin::page_url( 'resanyar-test' ) ); ?>"><?php esc_html_e( 'یک ارسال آزمایشی بگیرید', 'resanyar' ); ?></a>
				<span><?php esc_html_e( 'پیش از انتشار عمومی، اتصال را بررسی کنید.', 'resanyar' ); ?></span>
			</li>
		</ol>
	</section>
</div>
