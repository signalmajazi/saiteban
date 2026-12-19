<?php
/**
 * Statistics view.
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

$platform = isset( $_GET['platform'] ) ? sanitize_key( wp_unslash( $_GET['platform'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

$result  = Resanyar_Stats::query(
	array(
		'platform' => $platform,
		'status'   => $status,
		'page'     => $paged,
	)
);
$summary = Resanyar_Stats::summary();
$totals  = Resanyar_Stats::totals();

$statuses = array(
	''        => __( 'همه', 'resanyar' ),
	'success' => __( 'موفق', 'resanyar' ),
	'error'   => __( 'ناموفق', 'resanyar' ),
);
?>
<div class="rsn-page">
	<div class="rsn-page__head">
		<div>
			<h2 class="rsn-page__title"><?php esc_html_e( 'آمار ارسال', 'resanyar' ); ?></h2>
			<p class="rsn-page__lead">
				<?php
				printf(
					/* translators: 1: total attempts, 2: success count, 3: error count. */
					esc_html__( 'مجموع %1$s تلاش ارسال: %2$s موفق و %3$s ناموفق.', 'resanyar' ),
					esc_html( number_format_i18n( $totals['success'] + $totals['error'] ) ),
					esc_html( number_format_i18n( $totals['success'] ) ),
					esc_html( number_format_i18n( $totals['error'] ) )
				);
				?>
			</p>
		</div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm('<?php echo esc_js( __( 'همهٔ رکوردهای آمار حذف شوند؟', 'resanyar' ) ); ?>');">
			<input type="hidden" name="action" value="resanyar_clear_stats" />
			<?php wp_nonce_field( 'resanyar_clear_stats', 'resanyar_nonce' ); ?>
			<button type="submit" class="rsn-btn rsn-btn--danger-ghost"><?php esc_html_e( 'پاک‌کردن آمار', 'resanyar' ); ?></button>
		</form>
	</div>

	<section class="rsn-cards rsn-cards--five">
		<?php foreach ( $senders as $key => $sender ) : ?>
			<?php $row = isset( $summary[ $key ] ) ? $summary[ $key ] : array( 'success' => 0, 'error' => 0 ); ?>
			<div class="rsn-card rsn-stat rsn-stat--compact">
				<div class="rsn-stat__head">
					<span class="rsn-logo rsn-logo--<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $sender->get_monogram() ); ?></span>
					<span class="rsn-stat__label"><?php echo esc_html( $sender->get_name() ); ?></span>
				</div>
				<strong class="rsn-stat__value"><?php echo esc_html( number_format_i18n( $row['success'] + $row['error'] ) ); ?></strong>
				<span class="rsn-stat__note">
					<span class="rsn-text-ok"><?php echo esc_html( number_format_i18n( $row['success'] ) ); ?> <?php esc_html_e( 'موفق', 'resanyar' ); ?></span>
					·
					<span class="rsn-text-err"><?php echo esc_html( number_format_i18n( $row['error'] ) ); ?> <?php esc_html_e( 'خطا', 'resanyar' ); ?></span>
				</span>
			</div>
		<?php endforeach; ?>
	</section>

	<section class="rsn-card">
		<header class="rsn-card__head">
			<h3><?php esc_html_e( 'جزئیات ارسال‌ها', 'resanyar' ); ?></h3>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="rsn-filters">
				<input type="hidden" name="page" value="resanyar-stats" />

				<select name="platform" aria-label="<?php esc_attr_e( 'فیلتر پلتفرم', 'resanyar' ); ?>">
					<option value=""><?php esc_html_e( 'همهٔ پلتفرم‌ها', 'resanyar' ); ?></option>
					<?php foreach ( $senders as $key => $sender ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $platform, $key ); ?>><?php echo esc_html( $sender->get_name() ); ?></option>
					<?php endforeach; ?>
				</select>

				<select name="status" aria-label="<?php esc_attr_e( 'فیلتر وضعیت', 'resanyar' ); ?>">
					<?php foreach ( $statuses as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>

				<button type="submit" class="rsn-btn rsn-btn--ghost rsn-btn--sm"><?php esc_html_e( 'فیلتر', 'resanyar' ); ?></button>
			</form>
		</header>

		<?php if ( empty( $result['rows'] ) ) : ?>
			<p class="rsn-empty"><?php esc_html_e( 'رکوردی با این فیلتر یافت نشد.', 'resanyar' ); ?></p>
		<?php else : ?>
			<div class="rsn-table-wrap">
				<table class="rsn-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'مطلب', 'resanyar' ); ?></th>
							<th><?php esc_html_e( 'پلتفرم', 'resanyar' ); ?></th>
							<th><?php esc_html_e( 'نتیجه', 'resanyar' ); ?></th>
							<th><?php esc_html_e( 'زمان', 'resanyar' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $result['rows'] as $row ) : ?>
							<?php
							$post_id   = (int) $row['post_id'];
							$title     = get_the_title( $post_id );
							$edit_link = get_edit_post_link( $post_id );
							$is_ok     = 'success' === $row['status'];
							?>
							<tr>
								<td>
									<?php if ( $edit_link ) : ?>
										<a href="<?php echo esc_url( $edit_link ); ?>"><?php echo esc_html( $title ? $title : '#' . $post_id ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $title ? $title : __( 'مطلب حذف‌شده', 'resanyar' ) ); ?>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( isset( $senders[ $row['platform'] ] ) ? $senders[ $row['platform'] ]->get_name() : $row['platform'] ); ?></td>
								<td>
									<span class="rsn-pill rsn-pill--<?php echo $is_ok ? 'ok' : 'err'; ?>">
										<?php echo $is_ok ? esc_html__( 'موفق', 'resanyar' ) : esc_html__( 'ناموفق', 'resanyar' ); ?>
									</span>
									<?php if ( ! $is_ok && ! empty( $row['error_message'] ) ) : ?>
										<span class="rsn-cell-note" title="<?php echo esc_attr( $row['error_message'] ); ?>"><?php echo esc_html( $row['error_message'] ); ?></span>
									<?php endif; ?>
								</td>
								<td class="rsn-cell-time">
									<?php $created_ts = resanyar_local_timestamp( $row['created_at'] ); ?>
									<span class="rsn-time-ago"><?php echo esc_html( resanyar_time_ago( $created_ts ) ); ?></span>
									<span class="rsn-time-full"><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $created_ts ) ); ?></span>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<?php if ( $result['pages'] > 1 ) : ?>
				<div class="rsn-pagination">
					<?php
					for ( $i = 1; $i <= $result['pages']; $i++ ) {
						$url = Resanyar_Admin::page_url(
							'resanyar-stats',
							array_filter(
								array(
									'platform' => $platform,
									'status'   => $status,
									'paged'    => $i,
								)
							)
						);
						printf(
							'<a class="rsn-page-btn%1$s" href="%2$s">%3$s</a>',
							$i === $paged ? ' is-active' : '',
							esc_url( $url ),
							esc_html( number_format_i18n( $i ) )
						);
					}
					?>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</section>
</div>
