<?php
/**
 * Logs view.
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

$entries = Resanyar_Logger::all();
$debug   = ! empty( $settings['general']['debug_mode'] );
?>
<div class="rsn-page">
	<div class="rsn-page__head">
		<div>
			<h2 class="rsn-page__title"><?php esc_html_e( 'گزارش‌ها', 'resanyar' ); ?></h2>
			<p class="rsn-page__lead"><?php esc_html_e( 'رویدادهای ارسال و خطاهای پلتفرم‌ها. اطلاعات حساس مانند توکن پیش از ذخیره پنهان می‌شود.', 'resanyar' ); ?></p>
		</div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm('<?php echo esc_js( __( 'همهٔ گزارش‌ها حذف شوند؟', 'resanyar' ) ); ?>');">
			<input type="hidden" name="action" value="resanyar_clear_logs" />
			<?php wp_nonce_field( 'resanyar_clear_logs', 'resanyar_nonce' ); ?>
			<button type="submit" class="rsn-btn rsn-btn--danger-ghost" <?php disabled( empty( $entries ) ); ?>><?php esc_html_e( 'پاک‌کردن گزارش‌ها', 'resanyar' ); ?></button>
		</form>
	</div>

	<?php if ( ! $debug ) : ?>
		<div class="rsn-callout">
			<div>
				<strong><?php esc_html_e( 'ثبت گزارش کامل غیرفعال است', 'resanyar' ); ?></strong>
				<p><?php esc_html_e( 'در حال حاضر فقط خطاها ذخیره می‌شوند. برای ثبت رویدادهای عادی، گزینهٔ «ثبت گزارش کامل» را در تنظیمات عمومی فعال کنید.', 'resanyar' ); ?></p>
			</div>
			<a class="rsn-btn rsn-btn--ghost rsn-btn--sm" href="<?php echo esc_url( Resanyar_Admin::page_url( 'resanyar-general' ) ); ?>"><?php esc_html_e( 'تنظیمات عمومی', 'resanyar' ); ?></a>
		</div>
	<?php endif; ?>

	<section class="rsn-card">
		<header class="rsn-card__head">
			<h3><?php esc_html_e( 'ثبت رویدادها', 'resanyar' ); ?></h3>
			<span class="rsn-help">
				<?php
				printf(
					/* translators: %s: number of entries. */
					esc_html__( '%s رویداد ذخیره شده است.', 'resanyar' ),
					esc_html( number_format_i18n( count( $entries ) ) )
				);
				?>
			</span>
		</header>

		<?php if ( empty( $entries ) ) : ?>
			<p class="rsn-empty"><?php esc_html_e( 'هنوز رویدادی ثبت نشده است.', 'resanyar' ); ?></p>
		<?php else : ?>
			<ul class="rsn-log">
				<?php foreach ( $entries as $entry ) : ?>
					<?php
					$level      = isset( $entry['level'] ) ? $entry['level'] : 'info';
					$platform   = isset( $entry['platform'] ) ? $entry['platform'] : '';
					$platform   = isset( $senders[ $platform ] ) ? $senders[ $platform ]->get_name() : $platform;
					$entry_time = isset( $entry['time'] ) ? (int) $entry['time'] : 0;
					?>
					<li class="rsn-log__item rsn-log__item--<?php echo esc_attr( $level ); ?>">
						<span class="rsn-log__badge"><?php echo esc_html( Resanyar_Logger::level_label( $level ) ); ?></span>
						<div class="rsn-log__body">
							<p><?php echo esc_html( isset( $entry['message'] ) ? $entry['message'] : '' ); ?></p>
							<span>
								<?php if ( $platform ) : ?>
									<?php echo esc_html( $platform ); ?> ·
								<?php endif; ?>
								<?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $entry_time ) ); ?>
								(<?php echo esc_html( resanyar_time_ago( $entry_time ) ); ?>)
							</span>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>
</div>
