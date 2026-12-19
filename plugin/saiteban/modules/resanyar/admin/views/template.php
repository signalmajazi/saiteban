<?php
/**
 * Template and field mapping view.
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

$site_types      = Resanyar_Template::site_types();
$detected_type   = Resanyar_Template::detect_site_type();
$current_type    = Resanyar_Settings::site_type();
$templates       = Resanyar_Settings::templates();
$fields          = isset( $settings['fields'] ) ? $settings['fields'] : array();
$placeholders    = Resanyar_Template::placeholders();
$current_default = Resanyar_Template::default_template( $current_type );
$is_default      = isset( $templates[ $current_type ] ) && trim( $templates[ $current_type ] ) === trim( $current_default );

$field_sources = array(
	'title'       => array(
		'auto'       => __( 'خودکار (فیلد ACF یا عنوان مطلب)', 'resanyar' ),
		'post_title' => __( 'عنوان مطلب', 'resanyar' ),
		'meta'       => __( 'فیلد دلخواه / ACF', 'resanyar' ),
	),
	'description' => array(
		'auto'         => __( 'خودکار (فیلد ACF، خلاصه یا متن)', 'resanyar' ),
		'post_excerpt' => __( 'خلاصه (چکیده)', 'resanyar' ),
		'post_content' => __( 'متن کامل مطلب', 'resanyar' ),
		'meta'         => __( 'فیلد دلخواه / ACF', 'resanyar' ),
	),
	'image'       => array(
		'auto'     => __( 'خودکار (تصویر شاخص یا فیلد ACF)', 'resanyar' ),
		'featured' => __( 'تصویر شاخص', 'resanyar' ),
		'meta'     => __( 'فیلد دلخواه / ACF', 'resanyar' ),
		'none'     => __( 'بدون تصویر', 'resanyar' ),
	),
);

$field_labels = array(
	'title'       => __( 'عنوان', 'resanyar' ),
	'description' => __( 'توضیحات', 'resanyar' ),
	'image'       => __( 'تصویر', 'resanyar' ),
);
?>
<div class="rsn-page">
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rsn-form" id="rsn-template-form">
		<input type="hidden" name="action" value="resanyar_save_template" />
		<?php wp_nonce_field( 'resanyar_save_template', 'resanyar_nonce' ); ?>

		<div class="rsn-page__head">
			<div>
				<h2 class="rsn-page__title"><?php esc_html_e( 'قالب پیام و فیلدها', 'resanyar' ); ?></h2>
				<p class="rsn-page__lead"><?php esc_html_e( 'نوع سایت خود را انتخاب کنید تا قالب مخصوص همان نوع (خبری، فیلم، فروشگاهی یا وبلاگ) بارگذاری شود. هر نوع سایت قالب جداگانهٔ خود را دارد و می‌توانید آن را دلخواه تغییر دهید.', 'resanyar' ); ?></p>
			</div>
		</div>

		<section class="rsn-card rsn-site-card">
			<header class="rsn-card__head">
				<h3><?php esc_html_e( 'نوع سایت', 'resanyar' ); ?></h3>
				<span class="rsn-pill rsn-pill--ok">
					<?php
					printf(
						/* translators: %s: detected site type label. */
						esc_html__( 'تشخیص خودکار: %s', 'resanyar' ),
						esc_html( Resanyar_Template::site_type_label( $detected_type ) )
					);
					?>
				</span>
			</header>
			<p class="rsn-help"><?php esc_html_e( 'نوع سایت از روی افزونه‌ها و نوع‌های محتوای فعال سایت حدس زده می‌شود؛ اگر درست نیست، نوع درست را انتخاب کنید. با انتخاب هر نوع، قالب اختصاصی همان نوع نمایش داده می‌شود و قالب‌های دیگر حفظ می‌شوند.', 'resanyar' ); ?></p>

			<div class="rsn-check-grid rsn-site-types">
				<?php foreach ( $site_types as $type => $info ) : ?>
					<label class="rsn-check rsn-check--card<?php echo $type === $current_type ? ' is-checked' : ''; ?>">
						<input
							type="radio"
							name="resanyar[site_type]"
							value="<?php echo esc_attr( $type ); ?>"
							<?php checked( $current_type, $type ); ?>
							data-site-type-input
						/>
						<span>
							<strong><?php echo esc_html( $info['label'] ); ?></strong>
							<small><?php echo esc_html( $info['description'] ); ?></small>
						</span>
					</label>
				<?php endforeach; ?>
			</div>
		</section>

		<div class="rsn-grid rsn-grid--template">
			<div class="rsn-stack">
				<section class="rsn-card">
					<header class="rsn-card__head">
						<h3><?php esc_html_e( 'فیلدهای مطلب', 'resanyar' ); ?></h3>
					</header>
					<p class="rsn-help"><?php esc_html_e( 'برای هر بخش پیام، منبع داده را انتخاب کنید. اگر «فیلد دلخواه» را انتخاب کردید، کلید متافیلد را وارد کنید (مثلاً year یا movie_poster). فیلدهای ACF نیز پشتیبانی می‌شوند.', 'resanyar' ); ?></p>

					<div class="rsn-mapping">
						<?php foreach ( $field_sources as $field_key => $sources ) : ?>
							<?php
							$source_keys = is_array( $sources ) ? array_keys( $sources ) : array();
							$row         = isset( $fields[ $field_key ] ) ? $fields[ $field_key ] : array(
								'source'   => isset( $source_keys[0] ) ? (string) $source_keys[0] : '',
								'meta_key' => '',
							);
							$source = isset( $row['source'] ) ? $row['source'] : '';
							$meta   = isset( $row['meta_key'] ) ? $row['meta_key'] : '';
							?>
							<div class="rsn-mapping__row" data-field="<?php echo esc_attr( $field_key ); ?>">
								<div class="rsn-field">
									<label for="rsn-field-<?php echo esc_attr( $field_key ); ?>"><?php echo esc_html( $field_labels[ $field_key ] ); ?></label>
									<select id="rsn-field-<?php echo esc_attr( $field_key ); ?>" name="resanyar[fields][<?php echo esc_attr( $field_key ); ?>][source]" data-source-select="<?php echo esc_attr( $field_key ); ?>">
										<?php foreach ( $sources as $value => $label ) : ?>
											<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $source, $value ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
								<div class="rsn-field rsn-mapping__meta" data-meta-row="<?php echo esc_attr( $field_key ); ?>">
									<label for="rsn-field-<?php echo esc_attr( $field_key ); ?>-meta"><?php esc_html_e( 'کلید متافیلد', 'resanyar' ); ?></label>
									<input
										type="text"
										id="rsn-field-<?php echo esc_attr( $field_key ); ?>-meta"
										name="resanyar[fields][<?php echo esc_attr( $field_key ); ?>][meta_key]"
										value="<?php echo esc_attr( $meta ); ?>"
										dir="ltr"
										spellcheck="false"
										placeholder="custom_key"
									/>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</section>

				<section class="rsn-card">
					<header class="rsn-card__head">
						<h3><?php esc_html_e( 'ایموجی هر بخش پیام', 'resanyar' ); ?></h3>
					</header>
					<p class="rsn-help"><?php esc_html_e( 'ایموجی دلخواه هر بخش پیام را از منوی کشویی انتخاب کنید؛ همان ایموجی کنار همان بخش در پیام ارسالی نمایش داده می‌شود. برای حذف ایموجی، گزینهٔ «بدون ایموجی» را انتخاب کنید.', 'resanyar' ); ?></p>

					<?php
					$emoji_settings = Resanyar_Settings::emoji_settings();
					$emoji_options  = Resanyar_Template::emoji_options();
					?>
					<div class="rsn-emoji-grid">
						<?php foreach ( Resanyar_Template::emoji_items() as $emoji_key => $emoji_info ) : ?>
							<?php $emoji_current = isset( $emoji_settings[ $emoji_key ] ) ? (string) $emoji_settings[ $emoji_key ] : ''; ?>
							<div class="rsn-emoji-item">
								<label for="rsn-emoji-<?php echo esc_attr( $emoji_key ); ?>"><?php echo esc_html( $emoji_info['label'] ); ?></label>
								<select
									id="rsn-emoji-<?php echo esc_attr( $emoji_key ); ?>"
									name="resanyar[emoji][<?php echo esc_attr( $emoji_key ); ?>]"
									data-emoji-input="<?php echo esc_attr( $emoji_key ); ?>"
								>
									<option value="" <?php selected( $emoji_current, '' ); ?>><?php esc_html_e( 'بدون ایموجی', 'resanyar' ); ?></option>
									<?php if ( '' !== $emoji_current && ! in_array( $emoji_current, $emoji_options, true ) ) : ?>
										<option value="<?php echo esc_attr( $emoji_current ); ?>" selected="selected"><?php echo esc_html( $emoji_current ); ?></option>
									<?php endif; ?>
									<?php foreach ( Resanyar_Template::emoji_groups() as $emoji_group => $emoji_group_items ) : ?>
										<optgroup label="<?php echo esc_attr( $emoji_group ); ?>">
											<?php foreach ( $emoji_group_items as $emoji_choice ) : ?>
												<option value="<?php echo esc_attr( $emoji_choice ); ?>" <?php selected( $emoji_current, $emoji_choice ); ?>><?php echo esc_html( $emoji_choice ); ?></option>
											<?php endforeach; ?>
										</optgroup>
									<?php endforeach; ?>
								</select>
							</div>
						<?php endforeach; ?>
					</div>
				</section>

				<section class="rsn-card">
					<header class="rsn-card__head">
						<h3>
							<?php esc_html_e( 'برچسب‌های پیام', 'resanyar' ); ?>
							<span class="rsn-type-badge" data-label-type-label><?php echo esc_html( Resanyar_Template::site_type_label( $current_type ) ); ?></span>
						</h3>
					</header>
					<p class="rsn-help"><?php esc_html_e( 'برچسب هر بخش پیام را می‌توانید دلخواه تغییر دهید؛ مثلاً برای خبر «ادامه مطلب» و برای فیلم «دیدن فیلم». فهرست پیشنهادها هنگام تایپ باز می‌شود و اگر برچسبی را خالی بگذارید، فقط مقدار آن بخش بدون برچسب نمایش داده می‌شود. هر نوع سایت برچسب‌های جداگانهٔ خود را دارد.', 'resanyar' ); ?></p>

					<?php foreach ( $site_types as $type => $info ) : ?>
						<?php $type_labels = Resanyar_Settings::label_settings( $type ); ?>
						<div class="rsn-label-grid" data-label-group="<?php echo esc_attr( $type ); ?>"<?php echo $type === $current_type ? '' : ' hidden'; ?>>
							<?php foreach ( Resanyar_Template::label_items() as $label_key => $label_title ) : ?>
								<?php
								$label_value = isset( $type_labels[ $label_key ] ) ? (string) $type_labels[ $label_key ] : '';
								$suggestions = Resanyar_Template::label_suggestions();
								$suggestion_list = isset( $suggestions[ $label_key ] ) ? implode( '، ', $suggestions[ $label_key ] ) : '';
								$placeholder     = isset( $suggestions[ $label_key ][0] ) ? $suggestions[ $label_key ][0] : '';
								?>
								<div class="rsn-field">
									<label for="rsn-label-<?php echo esc_attr( $type . '-' . $label_key ); ?>"><?php echo esc_html( $label_title ); ?></label>
									<input
										type="text"
										id="rsn-label-<?php echo esc_attr( $type . '-' . $label_key ); ?>"
										name="resanyar[labels][<?php echo esc_attr( $type ); ?>][<?php echo esc_attr( $label_key ); ?>]"
										value="<?php echo esc_attr( $label_value ); ?>"
										placeholder="<?php echo esc_attr( $placeholder ); ?>"
										title="<?php echo esc_attr( $suggestion_list ); ?>"
										list="rsn-label-suggestions-<?php echo esc_attr( $label_key ); ?>"
										dir="auto"
										data-label-input="<?php echo esc_attr( $label_key ); ?>"
									/>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endforeach; ?>

					<?php foreach ( Resanyar_Template::label_suggestions() as $suggestion_key => $suggestion_items ) : ?>
						<datalist id="rsn-label-suggestions-<?php echo esc_attr( $suggestion_key ); ?>">
							<?php foreach ( $suggestion_items as $suggestion ) : ?>
								<option value="<?php echo esc_attr( $suggestion ); ?>"></option>
							<?php endforeach; ?>
						</datalist>
					<?php endforeach; ?>
				</section>

				<section class="rsn-card">
					<header class="rsn-card__head">
						<h3>
							<?php esc_html_e( 'متن قالب', 'resanyar' ); ?>
							<span class="rsn-type-badge" data-template-type-label><?php echo esc_html( Resanyar_Template::site_type_label( $current_type ) ); ?></span>
						</h3>
						<span class="rsn-pill <?php echo $is_default ? 'rsn-pill--off' : 'rsn-pill--ok'; ?>" data-template-state>
							<?php echo $is_default ? esc_html__( 'قالب پیش‌فرض', 'resanyar' ) : esc_html__( 'قالب سفارشی', 'resanyar' ); ?>
						</span>
					</header>

					<div class="rsn-placeholders">
						<span class="rsn-placeholders__label"><?php esc_html_e( 'برای درج، روی جای‌نگهدار کلیک کنید:', 'resanyar' ); ?></span>
						<?php foreach ( $placeholders as $token => $description ) : ?>
							<button
								type="button"
								class="rsn-chip"
								data-insert-placeholder="<?php echo esc_attr( $token ); ?>"
								title="<?php echo esc_attr( $description ); ?>"
							><?php echo esc_html( $token ); ?></button>
						<?php endforeach; ?>
					</div>

					<textarea
						class="rsn-template-editor"
						id="rsn-template"
						name="resanyar[templates][<?php echo esc_attr( $current_type ); ?>]"
						rows="12"
						spellcheck="false"
						dir="auto"
						data-template-editor
					><?php echo esc_textarea( isset( $templates[ $current_type ] ) ? $templates[ $current_type ] : $current_default ); ?></textarea>

					<?php foreach ( $site_types as $type => $info ) : ?>
						<input
							type="hidden"
							name="resanyar[templates][<?php echo esc_attr( $type ); ?>]"
							value="<?php echo esc_attr( isset( $templates[ $type ] ) ? $templates[ $type ] : $info['default'] ); ?>"
							data-template-store="<?php echo esc_attr( $type ); ?>"
							<?php disabled( $type, $current_type ); ?>
						/>
					<?php endforeach; ?>

					<div class="rsn-template-actions">
						<button type="button" class="rsn-btn rsn-btn--ghost rsn-btn--sm" data-template-reset>
							<?php esc_html_e( 'بازگردانی به قالب پیش‌فرض این نوع', 'resanyar' ); ?>
						</button>
					</div>

					<?php $bold_title = (int) Resanyar_Settings::get_general( 'bold_title', 1 ); ?>
					<label class="rsn-check rsn-bold-toggle">
						<input type="checkbox" name="resanyar[bold_title]" value="1" <?php checked( $bold_title, 1 ); ?> data-bold-title />
						<span>
							<strong><?php esc_html_e( 'بولد شدن عنوان در پیام', 'resanyar' ); ?></strong>
							<small><?php esc_html_e( 'عنوان مطلب در تلگرام، بله، سروش و ایتا به‌صورت بولد نمایش داده می‌شود. در روبیکا که متن ساده می‌پذیرد، عنوان بدون بولد ارسال می‌شود.', 'resanyar' ); ?></small>
						</span>
					</label>

					<p class="rsn-help"><?php esc_html_e( 'پیام‌ها به‌صورت خودکار برای هر پیام‌رسان آماده می‌شوند و طول هر پیام با محدودیت همان پیام‌رسان هماهنگ می‌شود. اگر عنوان را از قالب حذف کنید، بولد هم انجام نمی‌شود.', 'resanyar' ); ?></p>
				</section>
			</div>

			<div class="rsn-stack">
				<section class="rsn-card rsn-preview">
					<header class="rsn-card__head">
						<h3><?php esc_html_e( 'پیش‌نمایش پیام', 'resanyar' ); ?></h3>
						<span class="rsn-preview__length" id="rsn-preview-length"></span>
					</header>

					<div class="rsn-preview__search">
						<label for="rsn-preview-search"><?php esc_html_e( 'مطلب نمونه', 'resanyar' ); ?></label>
						<div class="rsn-search">
							<input
								type="search"
								id="rsn-preview-search"
								placeholder="<?php esc_attr_e( 'عنوان مطلب را جست‌وجو کنید…', 'resanyar' ); ?>"
								autocomplete="off"
								data-preview-search
							/>
							<ul class="rsn-search__results" data-preview-results hidden></ul>
						</div>
						<input type="hidden" id="rsn-preview-post" value="" data-preview-post />
					</div>

					<div class="rsn-preview__stage">
						<div class="rsn-preview__image" data-preview-image hidden></div>
						<div class="rsn-preview__bubble" data-preview-caption>
							<span class="rsn-preview__empty"><?php esc_html_e( 'یکی از مطالب سایت را انتخاب کنید تا پیام نهایی همان‌طور که ارسال می‌شود نمایش داده شود.', 'resanyar' ); ?></span>
						</div>
					</div>

					<div class="rsn-preview__actions">
						<button type="button" class="rsn-btn rsn-btn--ghost" data-preview-run>
							<?php esc_html_e( 'به‌روزرسانی پیش‌نمایش', 'resanyar' ); ?>
						</button>
					</div>
				</section>

				<section class="rsn-card">
					<header class="rsn-card__head">
						<h3><?php esc_html_e( 'راهنمای جای‌نگهدارها', 'resanyar' ); ?></h3>
					</header>
					<ul class="rsn-placeholder-guide">
						<?php foreach ( $placeholders as $token => $description ) : ?>
							<li>
								<code><?php echo esc_html( $token ); ?></code>
								<span><?php echo esc_html( $description ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>
			</div>
		</div>

		<div class="rsn-form__footer">
			<button type="submit" class="rsn-btn rsn-btn--primary"><?php esc_html_e( 'ذخیرهٔ تغییرات', 'resanyar' ); ?></button>
		</div>
	</form>
</div>
