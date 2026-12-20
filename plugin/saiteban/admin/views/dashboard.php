<?php
/**
 * پیشخوان سایت‌بان: نمای کلی همهٔ بخش‌ها.
 *
 * @package Siteban
 * @var array $counts        شمارش محتوا.
 * @var array $visits        آمار بازدید.
 * @var array $activity      گزارش‌های تازه.
 * @var array $health        بررسی‌های سلامت.
 * @var int   $health_failed تعداد بررسی‌های ناموفق.
 * @var array $modules       وضعیت ماژول‌ها.
 * @var array $license       وضعیت لایسنس.
 * @var bool  $safe          حالت ایمن.
 * @var int   $devices       تعداد دستگاه‌های فعال.
 * @var bool  $has_code      کد اتصال فعال.
 * @var array $sending       آمار ارسال.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$module_icons = array(
	'content'  => 'content',
	'media'    => 'media',
	'comments' => 'comments',
	'health'   => 'pulse',
	'users'    => 'users',
	'woo'      => 'woo',
	'plugins'  => 'plugins',
	'site'     => 'site',
	'resanyar' => 'send',
);

$series     = isset( $visits['series'] ) ? array_map( 'intval', (array) $visits['series'] ) : array();
$labels     = isset( $visits['labels'] ) ? (array) $visits['labels'] : array();
$series_max = ! empty( $series ) ? max( $series ) : 0;

$senders = array();
if ( $sending['available'] ) {
	$manager = Resanyar_Plugin::instance()->manager;
	if ( $manager ) {
		$senders = (array) $manager->all();
	}
}

$health_class = $health_failed ? 'warn' : 'ok';
$health_label = $health_failed ? sprintf( '%d مورد نیاز به توجه', $health_failed ) : 'همه‌چیز مرتب است';

$license_class = 'warn';
$license_label = 'بدون لایسنس';
if ( ! empty( $license['valid'] ) ) {
	$license_class = 'ok';
	$license_label = 'معتبر';
} elseif ( ! empty( $license['rtl_loaded'] ) || ! empty( $license['rtl_required'] ) ) {
	$license_label = 'لایسنس راست‌چین غیرفعال';
} elseif ( ! empty( $license['demo'] ) ) {
	$license_class = 'brand';
	$license_label = 'حالت نمایشی';
} elseif ( empty( $license['product_configured'] ) ) {
	$license_class = 'brand';
	$license_label = 'حالت توسعه';
} elseif ( empty( $license['has_key'] ) ) {
	$license_label = 'وارد نشده';
}

SB_Admin::render_site_header( 'dashboard', 'مدیریت سایت از گوشی' );
?>

<section class="sb-hero">
	<div>
		<h1>پیشخوان سایت‌بان</h1>
		<p>سلام <?php echo esc_html( wp_get_current_user()->display_name ); ?>؛ وضعیت اتصال، سلامت و بخش‌های فعال افزونه را یک‌جا ببینید.</p>
	</div>
	<div class="sb-hero__actions">
		<a class="sb-btn sb-btn--primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . SB_Admin::SLUG_CONNECT ) ); ?>">
			<?php echo SB_Admin::icon( 'phone', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			اتصال اپ
		</a>
		<a class="sb-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=' . SB_Admin::SLUG_SETTINGS ) ); ?>">
			<?php echo SB_Admin::icon( 'settings', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			تنظیمات
		</a>
	</div>
</section>

<?php if ( $safe ) : ?>
	<div class="sb-warn">حالت ایمن روشن است؛ اپ موقتاً پاسخ نمی‌دهد. برای فعال‌سازی دوباره به صفحهٔ <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . SB_Admin::SLUG_HEALTH ) ); ?>">بررسی و سلامت</a> بروید.</div>
<?php endif; ?>

<div class="sb-grid sb-grid--stats">
	<div class="sb-card sb-stat sb-stat--brand">
		<span class="sb-stat__icon"><?php echo SB_Admin::icon( 'phone', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="sb-stat__body">
			<span class="sb-stat__label">دستگاه‌های متصل</span>
			<span class="sb-stat__value"><?php echo esc_html( number_format_i18n( (int) $devices ) ); ?></span>
			<span class="sb-stat__note"><?php echo esc_html( 'تا سقف ' . (int) ( $license['max_devices'] ?? 3 ) . ' دستگاه' ); ?></span>
		</div>
	</div>

	<div class="sb-card sb-stat">
		<span class="sb-stat__icon"><?php echo SB_Admin::icon( 'eye', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="sb-stat__body">
			<span class="sb-stat__label">بازدید امروز</span>
			<span class="sb-stat__value"><?php echo esc_html( number_format_i18n( (int) ( $visits['today'] ?? 0 ) ) ); ?></span>
			<span class="sb-stat__note"><?php echo esc_html( 'دیروز: ' . number_format_i18n( (int) ( $visits['yesterday'] ?? 0 ) ) ); ?></span>
		</div>
	</div>

	<div class="sb-card sb-stat sb-stat--ok">
		<span class="sb-stat__icon"><?php echo SB_Admin::icon( 'send', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="sb-stat__body">
			<span class="sb-stat__label">ارسال موفق</span>
			<span class="sb-stat__value"><?php echo esc_html( number_format_i18n( (int) $sending['success'] ) ); ?></span>
			<span class="sb-stat__note">
				<?php
				if ( $sending['available'] ) {
					echo esc_html( sprintf( 'نرخ موفقیت %d٪ · %d خطا', (int) $sending['rate'], (int) $sending['error'] ) );
				} else {
					echo 'ماژول ارسال در دسترس نیست';
				}
				?>
			</span>
		</div>
	</div>

	<div class="sb-card sb-stat sb-stat--<?php echo esc_attr( $health_class ); ?>">
		<span class="sb-stat__icon"><?php echo SB_Admin::icon( 'shield', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="sb-stat__body">
			<span class="sb-stat__label">سلامت افزونه</span>
			<span class="sb-stat__value"><?php echo $health_failed ? esc_html( number_format_i18n( $health_failed ) ) : '✓'; ?></span>
			<span class="sb-stat__note"><?php echo esc_html( $health_label ); ?></span>
		</div>
	</div>
</div>

<div class="sb-grid">
	<div class="sb-card">
		<div class="sb-card-head">
			<h2><?php echo SB_Admin::icon( 'chart', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> بازدید ۷ روز اخیر</h2>
			<span class="sb-pill"><?php echo esc_html( 'مجموع هفته: ' . number_format_i18n( (int) ( $visits['week'] ?? 0 ) ) ); ?></span>
		</div>

		<?php if ( $series_max > 0 && count( $series ) > 1 ) : ?>
			<div class="sb-chart" role="img" aria-label="نمودار بازدید هفت روز اخیر">
				<?php foreach ( $series as $i => $value ) : ?>
					<?php $height = $series_max > 0 ? max( 6, (int) round( $value * 70 / $series_max ) ) : 6; ?>
					<div class="sb-chart__col" title="<?php echo esc_attr( ( $labels[ $i ] ?? '' ) . ': ' . number_format_i18n( $value ) ); ?>">
						<span class="sb-chart__value"><?php echo $value ? esc_html( number_format_i18n( $value ) ) : ''; ?></span>
						<span class="sb-chart__bar" style="height:<?php echo esc_attr( $height ); ?>%"></span>
						<span class="sb-chart__label"><?php echo esc_html( $labels[ $i ] ?? '' ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>
		<?php else : ?>
			<p class="sb-empty">هنوز بازدیدی ثبت نشده است. به‌محض باز شدن صفحه‌های سایت، نمودار این‌جا پر می‌شود.</p>
		<?php endif; ?>

		<div class="sb-mini-grid">
			<div class="sb-mini"><strong><?php echo esc_html( number_format_i18n( (int) ( $visits['today_uniq'] ?? 0 ) ) ); ?></strong><span>بازدیدکننده امروز</span></div>
			<div class="sb-mini"><strong><?php echo esc_html( number_format_i18n( (int) ( $visits['week_uniq'] ?? 0 ) ) ); ?></strong><span>بازدیدکننده هفته</span></div>
			<div class="sb-mini"><strong><?php echo esc_html( number_format_i18n( (int) ( $visits['total'] ?? 0 ) ) ); ?></strong><span>کل بازدیدها</span></div>
			<div class="sb-mini"><strong><?php echo esc_html( number_format_i18n( (int) ( $counts['posts'] ?? 0 ) ) ); ?></strong><span>نوشتهٔ منتشرشده</span></div>
			<div class="sb-mini"><strong><?php echo esc_html( number_format_i18n( (int) ( $counts['pages'] ?? 0 ) ) ); ?></strong><span>برگهٔ منتشرشده</span></div>
		</div>
	</div>

	<div class="sb-card">
		<div class="sb-card-head">
			<h2><?php echo SB_Admin::icon( 'send', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> ارسال به پیام‌رسان‌ها</h2>
			<?php if ( $sending['available'] ) : ?>
				<a class="sb-link" href="<?php echo esc_url( admin_url( 'admin.php?page=resanyar&tab=platforms' ) ); ?>">مدیریت پلتفرم‌ها</a>
			<?php endif; ?>
		</div>

		<?php if ( ! $sending['available'] ) : ?>
			<p class="sb-empty">ماژول ارسال در این نصب فعال نیست.</p>
		<?php elseif ( empty( $senders ) ) : ?>
			<p class="sb-empty">هنوز پلتفرمی ثبت نشده است.</p>
		<?php else : ?>
			<ul class="sb-list">
				<?php foreach ( $senders as $key => $sender ) : ?>
					<?php
					$state_pill = 'sb-pill--off';
					$state_text = 'خاموش';
					if ( $sender->is_enabled() && $sender->is_configured() ) {
						$state_pill = 'sb-pill--ok';
						$state_text = 'آماده';
					} elseif ( $sender->is_enabled() ) {
						$state_pill = 'sb-pill--warn';
						$state_text = 'تنظیم نشده';
					}
					?>
					<li class="sb-row">
						<span class="sb-platform-logo"><?php echo esc_html( $sender->get_monogram() ); ?></span>
						<span class="sb-row__main">
							<strong><?php echo esc_html( $sender->get_name() ); ?></strong>
							<span><?php echo esc_html( $sender->is_enabled() ? 'ارسال خودکار روشن است' : 'ارسال خودکار خاموش است' ); ?></span>
						</span>
						<span class="sb-pill <?php echo esc_attr( $state_pill ); ?>"><?php echo esc_html( $state_text ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<div class="sb-mini-grid" style="grid-template-columns:repeat(3,minmax(0,1fr))">
			<div class="sb-mini"><strong><?php echo esc_html( number_format_i18n( (int) $sending['enabled'] ) ); ?></strong><span>پلتفرم روشن</span></div>
			<div class="sb-mini"><strong><?php echo esc_html( number_format_i18n( (int) $sending['ready'] ) ); ?></strong><span>آماده به ارسال</span></div>
			<div class="sb-mini"><strong><?php echo esc_html( number_format_i18n( (int) $sending['total'] ) ); ?></strong><span>کل پلتفرم‌ها</span></div>
		</div>

		<?php if ( $sending['available'] ) : ?>
			<div class="sb-inline-actions" style="margin-top:14px">
				<a class="sb-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=resanyar' ) ); ?>">ارسال و انتشار</a>
				<a class="sb-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=resanyar&tab=test' ) ); ?>">ارسال آزمایشی</a>
				<a class="sb-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=resanyar&tab=stats' ) ); ?>">آمار ارسال</a>
			</div>
		<?php endif; ?>
	</div>
</div>

<div class="sb-grid">
	<div class="sb-card">
		<div class="sb-card-head">
			<h2><?php echo SB_Admin::icon( 'plugins', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> بخش‌های افزونه</h2>
			<a class="sb-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . SB_Admin::SLUG_SETTINGS ) ); ?>">مدیریت بخش‌ها</a>
		</div>

		<div class="sb-modules">
			<?php foreach ( $modules as $key => $module ) : ?>
				<?php
				$on       = ! empty( $module['enabled'] ) && ! empty( $module['available'] );
				$icon     = isset( $module_icons[ $key ] ) ? $module_icons[ $key ] : 'plugins';
				$state    = $on ? 'فعال' : ( empty( $module['available'] ) ? 'در دسترس نیست' : 'خاموش' );
				$state_ok = $on ? 'sb-pill--ok' : 'sb-pill--off';
				?>
				<div class="sb-module<?php echo $on ? '' : ' is-off'; ?>">
					<span class="sb-module__icon"><?php echo SB_Admin::icon( $icon, 17 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span class="sb-module__body">
						<strong><?php echo esc_html( $module['label'] ); ?></strong>
						<span><?php echo esc_html( ! empty( $module['reason'] ) ? $module['reason'] : $state ); ?></span>
					</span>
					<span class="sb-pill <?php echo esc_attr( $state_ok ); ?>"><?php echo esc_html( $state ); ?></span>
				</div>
			<?php endforeach; ?>
		</div>
	</div>

	<div class="sb-card">
		<div class="sb-card-head">
			<h2><?php echo SB_Admin::icon( 'clock', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> فعالیت‌های تازه</h2>
			<a class="sb-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . SB_Admin::SLUG_HEALTH ) ); ?>">همهٔ گزارش‌ها</a>
		</div>

		<?php if ( empty( $activity['items'] ) ) : ?>
			<p class="sb-empty">فعالیتی ثبت نشده است.</p>
		<?php else : ?>
			<ul class="sb-list">
				<?php foreach ( $activity['items'] as $item ) : ?>
					<li class="sb-row">
						<span class="sb-module__icon"><?php echo SB_Admin::icon( 'pulse', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="sb-row__main">
							<strong><?php echo esc_html( $item['summary'] ? $item['summary'] : $item['action'] ); ?></strong>
							<span><?php echo esc_html( $item['user'] . ' · ' . mysql2date( 'j F Y، H:i', $item['date'] ) ); ?></span>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<div class="sb-row" style="margin-top:10px;border-top:1px solid #eef1f6;border-bottom:0;padding-top:12px">
			<span class="sb-row__main">
				<strong>لایسنس</strong>
				<span><?php echo esc_html( ! empty( $license['message'] ) ? $license['message'] : $license_label ); ?></span>
			</span>
			<span class="sb-pill sb-pill--<?php echo esc_attr( 'brand' === $license_class ? 'ok' : $license_class ); ?>"><?php echo esc_html( $license_label ); ?></span>
		</div>
	</div>
</div>

<div class="sb-card">
	<div class="sb-card-head">
		<h2><?php echo SB_Admin::icon( 'arrow', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> دسترسی سریع</h2>
	</div>

	<div class="sb-quick">
		<a class="sb-quick__item" href="<?php echo esc_url( admin_url( 'admin.php?page=' . SB_Admin::SLUG_CONNECT ) ); ?>">
			<span class="sb-quick__icon"><?php echo SB_Admin::icon( 'phone', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<strong>اتصال اپ</strong>
			<span>ساخت کد QR و مدیریت دستگاه‌ها</span>
		</a>

		<?php if ( $sending['available'] ) : ?>
			<a class="sb-quick__item" href="<?php echo esc_url( admin_url( 'admin.php?page=resanyar' ) ); ?>">
				<span class="sb-quick__icon"><?php echo SB_Admin::icon( 'send', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<strong>ارسال و انتشار</strong>
				<span>پلتفرم‌ها، قالب پیام و ربات</span>
			</a>
		<?php endif; ?>

		<a class="sb-quick__item" href="<?php echo esc_url( admin_url( 'admin.php?page=' . SB_Admin::SLUG_HEALTH ) ); ?>">
			<span class="sb-quick__icon"><?php echo SB_Admin::icon( 'shield', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<strong>بررسی و سلامت</strong>
			<span>آزمون اتصال، ترمیم مسیرها و حالت ایمن</span>
		</a>

		<a class="sb-quick__item" href="<?php echo esc_url( admin_url( 'admin.php?page=' . SB_Admin::SLUG_SETTINGS ) ); ?>">
			<span class="sb-quick__icon"><?php echo SB_Admin::icon( 'settings', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<strong>تنظیمات</strong>
			<span>بخش‌ها، اعلان‌ها، امنیت و لایسنس</span>
		</a>

		<a class="sb-quick__item" href="<?php echo esc_url( admin_url( 'admin.php?page=' . SB_Admin::SLUG_SETTINGS . '#sb-modules' ) ); ?>">
			<span class="sb-quick__icon"><?php echo SB_Admin::icon( 'plugins', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<strong>مدیریت بخش‌ها</strong>
			<span>روشن و خاموش کردن امکانات اپ</span>
		</a>
	</div>
</div>
</div>
