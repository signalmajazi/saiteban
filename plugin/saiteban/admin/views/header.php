<?php
/**
 * سربرگ مشترک صفحات پیشخوان سایت‌بان.
 *
 * @package Siteban
 * @var array  $nav     پیوندهای ناوبری.
 * @var string $active  کلید صفحهٔ فعال.
 * @var string $subtitle زیرعنوان.
 * @var array  $subnav  زیرمنوی اختیاری همین صفحه (label, url, icon, active).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$active = isset( $active ) ? (string) $active : 'dashboard';
$subnav = isset( $subnav ) && is_array( $subnav ) ? $subnav : array();
?>
<div class="wrap sb-wrap">
	<header class="sb-header">
		<a class="sb-header__brand" href="<?php echo esc_url( admin_url( 'admin.php?page=' . SB_Admin::SLUG ) ); ?>">
			<span class="sb-header__mark" aria-hidden="true">
				<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M12 3l7 3v5c0 4.4-2.9 8.3-7 9.8-4.1-1.5-7-5.4-7-9.8V6l7-3z"/><path d="m9 12 2.2 2.2L15.2 10"/></svg>
			</span>
			<span class="sb-header__text">
				<span class="sb-header__title">سایت‌بان</span>
				<span class="sb-header__sub"><?php echo esc_html( isset( $subtitle ) ? $subtitle : 'مدیریت سایت از گوشی' ); ?></span>
			</span>
		</a>

		<nav class="sb-nav" aria-label="منوی سایت‌بان">
			<?php foreach ( $nav as $key => $item ) : ?>
				<a class="sb-nav__item<?php echo $key === $active ? ' is-active' : ''; ?>" href="<?php echo esc_url( $item['url'] ); ?>"<?php echo $key === $active ? ' aria-current="page"' : ''; ?>>
					<?php echo SB_Admin::icon( $item['icon'], 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span><?php echo esc_html( $item['label'] ); ?></span>
				</a>
			<?php endforeach; ?>
		</nav>

		<span class="sb-header__version">v<?php echo esc_html( SAITEBAN_VERSION ); ?></span>
	</header>

	<?php if ( ! empty( $subnav ) ) : ?>
		<nav class="sb-subnav" aria-label="بخش‌های این صفحه">
			<?php foreach ( $subnav as $item ) : ?>
				<?php $is_active = ! empty( $item['active'] ); ?>
				<a class="sb-subnav__item<?php echo $is_active ? ' is-active' : ''; ?>" href="<?php echo esc_url( $item['url'] ); ?>"<?php echo $is_active ? ' aria-current="page"' : ''; ?>>
					<?php if ( ! empty( $item['icon'] ) ) : ?>
						<span class="sb-subnav__icon" aria-hidden="true"><?php echo $item['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static inline SVG. ?></span>
					<?php endif; ?>
					<span><?php echo esc_html( $item['label'] ); ?></span>
				</a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>
