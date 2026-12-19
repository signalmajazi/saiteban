<?php
/**
 * Meta box view.
 *
 * @package Resanyar
 *
 * @var WP_Post                              $post      Current post.
 * @var array<string, Resanyar_Sender_Base>  $platforms Registered senders.
 * @var array                                $status    Status per platform.
 * @var bool                                 $can_send  Whether the user may send now.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$published = isset( $post ) && $post instanceof WP_Post && 'publish' === $post->post_status;
?>
<div class="rsn-metabox" data-post-id="<?php echo esc_attr( isset( $post ) && $post instanceof WP_Post ? $post->ID : 0 ); ?>">
	<p class="rsn-metabox__hint">
		<?php esc_html_e( 'پلتفرم‌هایی که هنگام انتشار این مطلب پیام دریافت کنند:', 'resanyar' ); ?>
	</p>

	<div class="rsn-metabox__list">
		<?php foreach ( $platforms as $key => $sender ) : ?>
			<?php
			$info     = isset( $status[ $key ] ) ? $status[ $key ] : array(
				'state' => 'idle',
				'label' => '',
				'note'  => '',
			);
			$checked  = $sender->is_send_enabled_for_post( $post->ID );
			$enabled  = $sender->is_enabled();
			$published = 'publish' === $post->post_status;
			?>
			<div class="rsn-metabox__row" data-platform="<?php echo esc_attr( $key ); ?>">
				<label class="rsn-metabox__check">
					<input
						type="checkbox"
						name="resanyar_send[<?php echo esc_attr( $key ); ?>]"
						value="1"
						<?php checked( $checked ); ?>
						<?php disabled( ! $enabled ); ?>
					/>
					<span class="rsn-logo rsn-logo--<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $sender->get_monogram() ); ?></span>
					<span class="rsn-metabox__name"><?php echo esc_html( $sender->get_name() ); ?></span>
				</label>

				<span class="rsn-status rsn-status--<?php echo esc_attr( $info['state'] ); ?>" data-rsn-status="<?php echo esc_attr( $key ); ?>">
					<span class="rsn-status__dot"></span>
					<span class="rsn-status__label"><?php echo esc_html( $info['label'] ); ?></span>
					<?php if ( ! empty( $info['note'] ) ) : ?>
						<span class="rsn-status__note"><?php echo esc_html( $info['note'] ); ?></span>
					<?php endif; ?>
				</span>

				<?php if ( $can_send && $enabled && $published ) : ?>
					<button type="button" class="button button-small rsn-send-one" data-platform="<?php echo esc_attr( $key ); ?>">
						<?php esc_html_e( 'ارسال', 'resanyar' ); ?>
					</button>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>

	<?php if ( $can_send && $published ) : ?>
		<div class="rsn-metabox__actions">
			<button type="button" class="button button-primary rsn-send-all">
				<?php esc_html_e( 'ارسال به همهٔ کانال‌ها', 'resanyar' ); ?>
			</button>
			<div class="rsn-metabox__result" aria-live="polite"></div>
		</div>
	<?php elseif ( $can_send ) : ?>
		<div class="rsn-metabox__actions">
			<p class="rsn-metabox__hint"><?php esc_html_e( 'ارسال دستی پس از انتشار مطلب فعال می‌شود؛ هنگام انتشار، پلتفرم‌های تیک‌خورده به‌صورت خودکار پیام دریافت می‌کنند.', 'resanyar' ); ?></p>
		</div>
	<?php else : ?>
		<p class="rsn-metabox__hint"><?php esc_html_e( 'برای ارسال دستی به دسترسی مدیر نیاز است.', 'resanyar' ); ?></p>
	<?php endif; ?>

	<?php
	$schedule_ts = isset( $post ) && $post instanceof WP_Post ? Resanyar_Dispatcher::get_schedule_time( $post->ID ) : 0;
	$schedule_at = $schedule_ts > 0 ? wp_date( 'Y-m-d\TH:i', $schedule_ts ) : '';
	?>
	<div class="rsn-field rsn-schedule">
		<label for="rsn-schedule-at"><?php esc_html_e( 'زمان ارسال دلخواه', 'resanyar' ); ?></label>
		<input
			type="datetime-local"
			id="rsn-schedule-at"
			name="resanyar_schedule_at"
			value="<?php echo esc_attr( $schedule_at ); ?>"
			dir="ltr"
		/>
		<p class="rsn-metabox__hint"><?php esc_html_e( 'اختیاری. اگر زمانی انتخاب شود، ارسال خودکار پلتفرم‌ها به‌جای تأخیر پیش‌فرض در همان زمان انجام می‌شود. برای حذف، مقدار را پاک کنید.', 'resanyar' ); ?></p>
	</div>

	<p class="rsn-metabox__hint">
		<a href="<?php echo esc_url( Resanyar_Admin::page_url( 'resanyar-platforms' ) ); ?>">
			<?php esc_html_e( 'تنظیمات پلتفرم‌ها', 'resanyar' ); ?>
		</a>
	</p>
</div>
