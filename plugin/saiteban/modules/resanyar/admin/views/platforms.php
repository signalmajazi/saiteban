<?php
/**
 * Platforms view.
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

$platforms = isset( $settings['platforms'] ) ? $settings['platforms'] : array();
$focus     = isset( $_GET['focus'] ) ? sanitize_key( wp_unslash( $_GET['focus'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
?>
<div class="rsn-page">
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rsn-form">
		<input type="hidden" name="action" value="resanyar_save_platforms" />
		<?php wp_nonce_field( 'resanyar_save_platforms', 'resanyar_nonce' ); ?>

		<div class="rsn-page__head">
			<div>
				<h2 class="rsn-page__title"><?php esc_html_e( 'پلتفرم‌ها', 'resanyar' ); ?></h2>
				<p class="rsn-page__lead"><?php esc_html_e( 'هر پیام‌رسانی که می‌خواهید مطالب به آن ارسال شود را فعال و تنظیم کنید. تأخیر ارسال به شما اجازه می‌دهد ارسال هر پلتفرم را کمی با فاصله انجام دهید.', 'resanyar' ); ?></p>
			</div>
		</div>

		<div class="rsn-platform-grid">
			<?php foreach ( $senders as $key => $sender ) : ?>
				<?php
				$config  = isset( $platforms[ $key ] ) ? $platforms[ $key ] : array();
				$enabled = ! empty( $config['enabled'] );
				$token    = isset( $config['token'] ) ? $config['token'] : '';
				$delay    = isset( $config['delay'] ) ? (int) $config['delay'] : 30;
				$no_ssl   = ! empty( $config['disable_ssl'] );
				$focused  = $focus === $key;
				$is_hook  = ( 'webhook' === $key );
				$channels = $is_hook ? array() : Resanyar_Settings::platform_channels( $key );
				if ( ! $is_hook && empty( $channels ) ) {
					$channels = array(
						array(
							'chat_id' => '',
							'label'   => '',
						),
					);
				}
				?>
				<section class="rsn-card rsn-platform<?php echo $enabled ? ' is-enabled' : ''; ?><?php echo $focused ? ' is-focused' : ''; ?>" id="rsn-platform-<?php echo esc_attr( $key ); ?>" data-platform="<?php echo esc_attr( $key ); ?>">
					<header class="rsn-platform__head">
						<span class="rsn-logo rsn-logo--lg rsn-logo--<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $sender->get_monogram() ); ?></span>
						<div class="rsn-platform__title">
							<h3><?php echo esc_html( $sender->get_name() ); ?></h3>
							<span class="rsn-platform__state" data-state-label>
								<?php echo $enabled ? esc_html__( 'فعال', 'resanyar' ) : esc_html__( 'غیرفعال', 'resanyar' ); ?>
							</span>
						</div>
						<label class="rsn-switch" aria-label="<?php esc_attr_e( 'فعال‌سازی پلتفرم', 'resanyar' ); ?>">
							<input type="checkbox" name="resanyar[<?php echo esc_attr( $key ); ?>][enabled]" value="1" <?php checked( $enabled ); ?> />
							<span class="rsn-switch__track"><span class="rsn-switch__thumb"></span></span>
						</label>
					</header>

					<p class="rsn-platform__hint"><?php echo esc_html( $sender->get_docs_hint() ); ?></p>

					<div class="rsn-field">
						<label for="rsn-<?php echo esc_attr( $key ); ?>-token"><?php echo $is_hook ? esc_html__( 'کلید امضای درخواست (HMAC-SHA256)', 'resanyar' ) : esc_html__( 'توکن ربات', 'resanyar' ); ?></label>
						<div class="rsn-input-wrap rsn-input-wrap--secret">
							<input
								type="password"
								id="rsn-<?php echo esc_attr( $key ); ?>-token"
								name="resanyar[<?php echo esc_attr( $key ); ?>][token]"
								value="<?php echo esc_attr( $token ); ?>"
								autocomplete="off"
								spellcheck="false"
								dir="ltr"
								placeholder="<?php echo $is_hook ? esc_attr__( 'یک رشتهٔ تصادفی و طولانی', 'resanyar' ) : esc_attr__( 'مثلاً 123456:ABC-DEF…', 'resanyar' ); ?>"
							/>
							<button type="button" class="rsn-eye" data-toggle-secret="<?php echo esc_attr( $key ); ?>" aria-label="<?php esc_attr_e( 'نمایش یا پنهان‌کردن توکن', 'resanyar' ); ?>">
								<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg>
							</button>
						</div>
					</div>

					<?php if ( $is_hook ) : ?>
						<div class="rsn-field">
							<label for="rsn-<?php echo esc_attr( $key ); ?>-url"><?php esc_html_e( 'آدرس وب‌هوک', 'resanyar' ); ?></label>
							<input
								type="url"
								id="rsn-<?php echo esc_attr( $key ); ?>-url"
								name="resanyar[<?php echo esc_attr( $key ); ?>][url]"
								value="<?php echo esc_attr( isset( $config['url'] ) ? $config['url'] : '' ); ?>"
								dir="ltr"
								spellcheck="false"
								placeholder="https://example.com/webhook"
							/>
							<p class="rsn-help"><?php esc_html_e( 'بدنهٔ درخواست JSON است و با کلید بالا امضا می‌شود. سرویس مقصد می‌تواند امضای سربرگ X-Resanyar-Signature را با فرمول sha256=HMAC(بدنه) بررسی کند.', 'resanyar' ); ?></p>
						</div>
					<?php else : ?>
						<div class="rsn-field">
							<label><?php esc_html_e( 'کانال‌ها و گروه‌ها', 'resanyar' ); ?></label>
							<div class="rsn-channels" data-channels data-channel-next="<?php echo esc_attr( count( $channels ) ); ?>">
								<input type="hidden" name="resanyar[<?php echo esc_attr( $key ); ?>][channels_present]" value="1" />
								<div class="rsn-channels__rows" data-channel-rows>
									<?php foreach ( array_values( $channels ) as $index => $channel ) : ?>
										<div class="rsn-channel" data-channel-row>
											<input
												type="text"
												name="resanyar[<?php echo esc_attr( $key ); ?>][channels][<?php echo (int) $index; ?>][chat_id]"
												value="<?php echo esc_attr( $channel['chat_id'] ); ?>"
												dir="ltr"
												spellcheck="false"
												placeholder="<?php esc_attr_e( '@channel یا -1001234567890', 'resanyar' ); ?>"
												aria-label="<?php esc_attr_e( 'شناسهٔ کانال یا گروه', 'resanyar' ); ?>"
											/>
											<input
												type="text"
												name="resanyar[<?php echo esc_attr( $key ); ?>][channels][<?php echo (int) $index; ?>][label]"
												value="<?php echo esc_attr( $channel['label'] ); ?>"
												placeholder="<?php esc_attr_e( 'برچسب (اختیاری)', 'resanyar' ); ?>"
												aria-label="<?php esc_attr_e( 'برچسب کانال', 'resanyar' ); ?>"
											/>
											<button type="button" class="rsn-channel__remove" data-remove-channel aria-label="<?php esc_attr_e( 'حذف کانال', 'resanyar' ); ?>">×</button>
										</div>
									<?php endforeach; ?>
								</div>
								<template data-channel-template>
									<div class="rsn-channel" data-channel-row>
										<input
											type="text"
											name="resanyar[<?php echo esc_attr( $key ); ?>][channels][__i__][chat_id]"
											value=""
											dir="ltr"
											spellcheck="false"
											placeholder="<?php esc_attr_e( '@channel یا -1001234567890', 'resanyar' ); ?>"
											aria-label="<?php esc_attr_e( 'شناسهٔ کانال یا گروه', 'resanyar' ); ?>"
										/>
										<input
											type="text"
											name="resanyar[<?php echo esc_attr( $key ); ?>][channels][__i__][label]"
											value=""
											placeholder="<?php esc_attr_e( 'برچسب (اختیاری)', 'resanyar' ); ?>"
											aria-label="<?php esc_attr_e( 'برچسب کانال', 'resanyar' ); ?>"
										/>
										<button type="button" class="rsn-channel__remove" data-remove-channel aria-label="<?php esc_attr_e( 'حذف کانال', 'resanyar' ); ?>">×</button>
									</div>
								</template>
								<button type="button" class="rsn-btn rsn-btn--ghost rsn-btn--small" data-add-channel><?php esc_html_e( 'افزودن کانال', 'resanyar' ); ?></button>
							</div>
							<p class="rsn-help"><?php esc_html_e( 'می‌توانید تا ۲۰ کانال یا گروه اضافه کنید؛ مطلب برای همهٔ آن‌ها ارسال می‌شود و اگر ارسال به یکی ناموفق باشد، فقط همان کانال دوباره تلاش می‌شود.', 'resanyar' ); ?></p>
						</div>
					<?php endif; ?>

					<?php if ( 'telegram' === $key ) : ?>
						<div class="rsn-subgroup">
							<label class="rsn-check">
								<input type="checkbox" name="resanyar[telegram][proxy_enabled]" value="1" <?php checked( ! empty( $config['proxy_enabled'] ) ); ?> />
								<span><?php esc_html_e( 'استفاده از سرور واسط اختصاصی', 'resanyar' ); ?></span>
							</label>
							<div class="rsn-field">
								<label for="rsn-telegram-proxy"><?php esc_html_e( 'آدرس سرور واسط', 'resanyar' ); ?></label>
								<input
									type="url"
									id="rsn-telegram-proxy"
									name="resanyar[telegram][proxy_url]"
									value="<?php echo esc_attr( isset( $config['proxy_url'] ) ? $config['proxy_url'] : '' ); ?>"
									dir="ltr"
									placeholder="https://api.telegram.org"
								/>
								<p class="rsn-help"><?php esc_html_e( 'در حالت پیش‌فرض پیام‌ها مستقیم به api.telegram.org ارسال می‌شوند. این گزینه را فقط اگر سرور واسط اختصاصی خودتان را دارید پر کنید.', 'resanyar' ); ?></p>
							</div>
						</div>
					<?php endif; ?>

					<div class="rsn-platform__row">
						<div class="rsn-field rsn-field--small">
							<label for="rsn-<?php echo esc_attr( $key ); ?>-delay"><?php esc_html_e( 'تأخیر ارسال (ثانیه)', 'resanyar' ); ?></label>
							<input
								type="number"
								id="rsn-<?php echo esc_attr( $key ); ?>-delay"
								name="resanyar[<?php echo esc_attr( $key ); ?>][delay]"
								value="<?php echo esc_attr( $delay ); ?>"
								min="0"
								max="86400"
								step="1"
							/>
						</div>
						<label class="rsn-check rsn-check--ssl">
							<input type="checkbox" name="resanyar[<?php echo esc_attr( $key ); ?>][disable_ssl]" value="1" <?php checked( $no_ssl ); ?> />
							<span><?php esc_html_e( 'غیرفعال‌کردن بررسی گواهی SSL', 'resanyar' ); ?></span>
						</label>
					</div>
					<p class="rsn-help"><?php esc_html_e( 'تأخیر پیش‌فرض ۳۰ ثانیه است. گزینهٔ SSL را فقط در صورت خطای گواهی در سرور خود فعال کنید.', 'resanyar' ); ?></p>
				</section>
			<?php endforeach; ?>
		</div>

		<div class="rsn-form__footer">
			<button type="submit" class="rsn-btn rsn-btn--primary"><?php esc_html_e( 'ذخیرهٔ تغییرات', 'resanyar' ); ?></button>
			<span class="rsn-help"><?php esc_html_e( 'توکن‌ها به‌صورت امن در پایگاه‌دادهٔ سایت ذخیره می‌شوند و هرگز در گزارش‌ها نمایش داده نمی‌شوند.', 'resanyar' ); ?></span>
		</div>
	</form>
</div>
