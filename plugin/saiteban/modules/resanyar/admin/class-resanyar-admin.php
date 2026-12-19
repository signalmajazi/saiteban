<?php
/**
 * Admin menu, pages and form handlers.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin controller.
 */
class Resanyar_Admin {

	const CAPABILITY = 'manage_options';
	const MENU_SLUG  = 'resanyar';
	const TAB_PREFIX = 'resanyar-';

	/**
	 * Tabs: slug => [title, view].
	 *
	 * @return array
	 */
	public static function pages() {
		return array(
			'resanyar-platforms' => array(
				'title' => __( 'پلتفرم‌ها', 'resanyar' ),
				'view'  => 'platforms',
			),
			'resanyar-bot'       => array(
				'title' => __( 'ربات پیام‌رسان', 'resanyar' ),
				'view'  => 'bot',
			),
			'resanyar-template'  => array(
				'title' => __( 'قالب پیام', 'resanyar' ),
				'view'  => 'template',
			),
			'resanyar-general'   => array(
				'title' => __( 'تنظیمات عمومی', 'resanyar' ),
				'view'  => 'general',
			),
			'resanyar-test'      => array(
				'title' => __( 'تست ارسال', 'resanyar' ),
				'view'  => 'test',
			),
			'resanyar-stats'     => array(
				'title' => __( 'آمار ارسال', 'resanyar' ),
				'view'  => 'stats',
			),
			'resanyar-logs'      => array(
				'title' => __( 'گزارش‌ها', 'resanyar' ),
				'view'  => 'logs',
			),
		);
	}

	/**
	 * Register hooks.
	 */
	public function __construct() {
		// Priority 11: after Siteban registers its own top-level menu.
		add_action( 'admin_menu', array( $this, 'menu' ), 11 );
		add_action( 'admin_menu', array( $this, 'redirect_legacy_page' ), 999 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'in_admin_header', array( $this, 'clear_foreign_notices' ), 1 );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		add_action( 'admin_post_resanyar_save_general', array( $this, 'save_general' ) );
		add_action( 'admin_post_resanyar_save_platforms', array( $this, 'save_platforms' ) );
		add_action( 'admin_post_resanyar_save_bot', array( $this, 'save_bot' ) );
		add_action( 'admin_post_resanyar_save_template', array( $this, 'save_template' ) );
		add_action( 'admin_post_resanyar_clear_logs', array( $this, 'clear_logs' ) );
		add_action( 'admin_post_resanyar_clear_stats', array( $this, 'clear_stats' ) );
		if ( defined( 'RESANYAR_STANDALONE' ) ) {
			add_filter( 'plugin_action_links_' . RESANYAR_BASENAME, array( $this, 'action_links' ) );
		}
	}

	/**
	 * Whether the current admin screen belongs to the plugin.
	 *
	 * @return bool
	 */
	public function is_plugin_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only screen detection.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return self::MENU_SLUG === $page;
	}

	/**
	 * Remove notices injected by WordPress and other plugins on plugin pages
	 * so they cannot push the plugin header and navigation out of place.
	 *
	 * @return void
	 */
	public function clear_foreign_notices() {
		if ( ! $this->is_plugin_page() ) {
			return;
		}

		foreach ( array( 'admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices' ) as $hook ) {
			remove_all_actions( $hook );
		}
	}

	/**
	 * Add a body class used to scope admin styles to plugin pages.
	 *
	 * @param string $classes Existing classes.
	 * @return string
	 */
	public function body_class( $classes ) {
		if ( $this->is_plugin_page() ) {
			$classes .= ' rsn-admin';
		}
		return $classes;
	}

	/**
	 * Vector icon used for the plugin entry in the admin sidebar.
	 *
	 * @return string Data URI.
	 */
	protected static function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="#f0f0f1" d="M2.01 21 23 12 2.01 3 2 10l15 2-15 2z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}

	/**
	 * Inline vector icon for a navigation tab.
	 *
	 * @param string $slug Page slug.
	 * @return string SVG markup.
	 */
	protected static function nav_icon( $slug ) {
		$icons = array(
			'resanyar'           => '<rect x="3" y="3" width="7" height="7" rx="1.6"/><rect x="14" y="3" width="7" height="7" rx="1.6"/><rect x="3" y="14" width="7" height="7" rx="1.6"/><rect x="14" y="14" width="7" height="7" rx="1.6"/>',
			'resanyar-platforms' => '<circle cx="6" cy="12" r="2.4"/><circle cx="17.5" cy="6" r="2.4"/><circle cx="17.5" cy="18" r="2.4"/><path d="M8.1 10.9 15.4 7.4M8.1 13.1l7.3 3.5"/>',
			'resanyar-bot'       => '<rect x="4" y="8" width="16" height="11" rx="2.6"/><path d="M12 8V4M8.5 13h.01M15.5 13h.01M9 16h6"/>',
			'resanyar-template'  => '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M7 8.5h10M7 12h10M7 15.5h6"/>',
			'resanyar-general'   => '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2.2"/><circle cx="8" cy="17" r="2.2"/>',
			'resanyar-test'      => '<path d="M4 12l15-7-4.5 14-3-5.5L4 12z"/>',
			'resanyar-stats'     => '<path d="M5 20V10M12 20V4M19 20v-7"/>',
			'resanyar-logs'      => '<path d="M5 6h.01M5 12h.01M5 18h.01M9 6h10M9 12h10M9 18h10"/>',
		);

		$inner = isset( $icons[ $slug ] ) ? $icons[ $slug ] : $icons['resanyar'];
		return '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>';
	}

	/**
	 * URL of one of the plugin admin pages.
	 *
	 * All tabs live inside the single "ارسال و انتشار" screen; the tab slug
	 * is passed as a query argument so only one WordPress admin page exists.
	 *
	 * @param string $slug Page or tab slug.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function page_url( $slug, array $args = array() ) {
		$pages = self::pages();
		$base  = array( 'page' => self::MENU_SLUG );

		if ( isset( $pages[ $slug ] ) ) {
			$base['tab'] = substr( $slug, strlen( self::TAB_PREFIX ) );
		}

		return add_query_arg( array_merge( $base, $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Resolve the requested tab slug from the query arguments.
	 *
	 * @return string Full tab slug; falls back to the first tab.
	 */
	protected static function current_tab() {
		$pages = self::pages();
		$keys  = array_keys( $pages );
		$first = isset( $keys[0] ) ? $keys[0] : '';

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read only tab detection.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( '' !== $tab ) {
			$candidate = self::TAB_PREFIX . $tab;
			if ( isset( $pages[ $candidate ] ) ) {
				return $candidate;
			}
		}

		// Direct links such as ?page=resanyar-platforms are still accepted.
		if ( isset( $pages[ $page ] ) ) {
			return $page;
		}

		return $first;
	}

	/**
	 * Register the single "ارسال و انتشار" menu entry.
	 *
	 * All other screens are tabs inside this page, so the Siteban sidebar
	 * stays short. Standalone mode gets a single top-level menu instead.
	 *
	 * @return void
	 */
	public function menu() {
		$title = __( 'ارسال و انتشار', 'resanyar' );

		if ( ! defined( 'RESANYAR_STANDALONE' ) && class_exists( 'SB_Admin' ) ) {
			add_submenu_page(
				SB_Admin::SLUG,
				$title . ' — ' . __( 'سایت‌بان', 'resanyar' ),
				$title,
				self::CAPABILITY,
				self::MENU_SLUG,
				array( $this, 'render_page' )
			);
			return;
		}

		add_menu_page(
			$title,
			$title,
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			self::menu_icon(),
			58
		);
	}

	/**
	 * Redirect old per-tab URLs (?page=resanyar-platforms) to the new
	 * tabbed URL so bookmarks and cached links keep working.
	 *
	 * @return void
	 */
	public function redirect_legacy_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only redirect detection.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( '' === $page || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$pages = self::pages();
		if ( isset( $pages[ $page ] ) ) {
			wp_safe_redirect( self::page_url( $page ) );
			exit;
		}
	}

	/**
	 * Enqueue admin assets on plugin pages and post editors.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function assets( $hook ) {
		$is_plugin_page = false !== strpos( (string) $hook, 'resanyar' );
		$screen         = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_editor      = $screen && 'post' === $screen->base && in_array( $screen->post_type, Resanyar_Settings::post_types(), true );

		if ( ! $is_plugin_page && ! $is_editor ) {
			return;
		}

		wp_enqueue_style(
			'resanyar-admin',
			RESANYAR_URL . 'admin/css/admin.css',
			array(),
			RESANYAR_VERSION
		);

		wp_enqueue_script(
			'resanyar-admin',
			RESANYAR_URL . 'admin/js/admin.js',
			array(),
			RESANYAR_VERSION,
			true
		);

		$site_types = array();
		foreach ( Resanyar_Template::site_types() as $type => $info ) {
			$site_types[ $type ] = array(
				'label'   => $info['label'],
				'default' => $info['default'],
			);
		}

		wp_localize_script(
			'resanyar-admin',
			'ResanyarData',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( Resanyar_Ajax::NONCE ),
				'postId'    => $is_editor && ! empty( $_GET['post'] ) ? absint( $_GET['post'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'siteType'  => Resanyar_Settings::site_type(),
				'siteTypes' => $site_types,
				'i18n'            => array(
					'sending'         => __( 'در حال ارسال…', 'resanyar' ),
					'send'            => __( 'ارسال', 'resanyar' ),
					'sendAll'         => __( 'ارسال به همهٔ کانال‌ها', 'resanyar' ),
					'working'         => __( 'در حال انجام…', 'resanyar' ),
					'networkError'    => __( 'ارتباط با سرور برقرار نشد؛ دوباره تلاش کنید.', 'resanyar' ),
					'selectPost'      => __( 'برای پیش‌نمایش، یک مطلب جست‌وجو و انتخاب کنید.', 'resanyar' ),
					'noResults'       => __( 'مطلبی یافت نشد.', 'resanyar' ),
					'confirmClear'    => __( 'این مورد برای همیشه حذف می‌شود. ادامه می‌دهید؟', 'resanyar' ),
					'copied'          => __( 'کپی شد', 'resanyar' ),
					'defaultTemplate' => __( 'قالب پیش‌فرض', 'resanyar' ),
					'customTemplate'  => __( 'قالب سفارشی', 'resanyar' ),
					'testing'         => __( 'در حال تست…', 'resanyar' ),
					'connectionOk'    => __( 'اتصال برقرار است.', 'resanyar' ),
					'connectionFail'  => __( 'اتصال برقرار نشد.', 'resanyar' ),
					'lookupEmpty'     => __( 'شناسهٔ عددی مطلب را وارد کنید.', 'resanyar' ),
					'lookupLoading'   => __( 'در حال آوردن مطلب…', 'resanyar' ),
					'lookupFound'     => __( 'مطلب انتخاب شد:', 'resanyar' ),
					'botActionFail'   => __( 'انجام این عملیات ممکن نشد.', 'resanyar' ),
				),
			)
		);
	}

	/**
	 * Render the current plugin page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'دسترسی شما به این صفحه مجاز نیست.', 'resanyar' ) );
		}

		$page  = self::current_tab();
		$pages = self::pages();

		if ( ! isset( $pages[ $page ] ) ) {
			return;
		}

		$view    = $pages[ $page ]['view'];
		$view    = preg_replace( '/[^a-z0-9_\-]/', '', $view );
		$file    = RESANYAR_DIR . 'admin/views/' . $view . '.php';
		$message = isset( $_GET['resanyar_notice'] ) ? sanitize_key( wp_unslash( $_GET['resanyar_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! file_exists( $file ) ) {
			return;
		}

		$settings = Resanyar_Settings::all();
		$manager  = Resanyar_Plugin::instance()->manager;
		$senders  = $manager->all();

		$bundled = ! defined( 'RESANYAR_STANDALONE' ) && class_exists( 'SB_Admin' );

		if ( $bundled ) {
			SB_Admin::render_site_header( 'send', 'ارسال خودکار مطالب به پیام‌رسان‌ها' );
			echo '<div class="rsn-wrap">';
			$this->render_tabs( $page, $pages );
		} else {
			echo '<div class="wrap rsn-wrap" dir="rtl">';
			$this->render_header( $page, $pages );
		}

		if ( 'saved' === $message ) {
			echo '<div class="notice notice-success is-dismissible rsn-notice"><p>' . esc_html__( 'تنظیمات با موفقیت ذخیره شد.', 'resanyar' ) . '</p></div>';
		} elseif ( 'webhook_failed' === $message ) {
			$sync_error = get_transient( 'resanyar_bot_sync_' . get_current_user_id() );
			delete_transient( 'resanyar_bot_sync_' . get_current_user_id() );
			echo '<div class="notice notice-warning is-dismissible rsn-notice"><p>' . esc_html__( 'تنظیمات ذخیره شد، اما ثبت خودکار وب‌هوک انجام نشد: ', 'resanyar' ) . esc_html( is_string( $sync_error ) ? $sync_error : '' ) . ' ' . esc_html__( 'در بخش «وب‌هوک و تست» همین صفحه می‌توانید دوباره ثبت و تست کنید.', 'resanyar' ) . '</p></div>';
		} elseif ( 'cleared' === $message ) {
			echo '<div class="notice notice-success is-dismissible rsn-notice"><p>' . esc_html__( 'با موفقیت پاک شد.', 'resanyar' ) . '</p></div>';
		} elseif ( 'invalid' === $message ) {
			echo '<div class="notice notice-error is-dismissible rsn-notice"><p>' . esc_html__( 'درخواست نامعتبر بود.', 'resanyar' ) . '</p></div>';
		}

		include $file;

		echo '</div>';
		if ( $bundled ) {
			echo '</div>';
		}
	}

	/**
	 * Render the secondary tab bar under the Siteban header.
	 *
	 * @param string $current Current page slug.
	 * @param array  $pages   All pages.
	 * @return void
	 */
	protected function render_tabs( $current, array $pages ) {
		?>
		<nav class="rsn-tabs" aria-label="<?php esc_attr_e( 'بخش‌های ارسال', 'resanyar' ); ?>">
			<?php foreach ( $pages as $slug => $page ) : ?>
				<?php $is_active = $slug === $current; ?>
				<a
					class="rsn-tabs__item<?php echo $is_active ? ' is-active' : ''; ?>"
					href="<?php echo esc_url( self::page_url( $slug ) ); ?>"
					<?php echo $is_active ? 'aria-current="page"' : ''; ?>
				>
					<span class="rsn-tabs__icon" aria-hidden="true"><?php echo self::nav_icon( $slug ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static inline SVG. ?></span>
					<span><?php echo esc_html( $page['title'] ); ?></span>
				</a>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/**
	 * Render the top navigation header.
	 *
	 * @param string $current Current page slug.
	 * @param array  $pages   All pages.
	 * @return void
	 */
	protected function render_header( $current, array $pages ) {
		?>
		<header class="rsn-header">
			<div class="rsn-header__brand">
				<span class="rsn-header__mark" aria-hidden="true">
					<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12l16-7-5 16-3.5-6.5L4 12z"/></svg>
				</span>
				<div>
					<h1 class="rsn-header__title"><?php esc_html_e( 'ارسال و انتشار', 'resanyar' ); ?></h1>
					<p class="rsn-header__sub"><?php esc_html_e( 'ارسال خودکار مطالب به پیام‌رسان‌ها', 'resanyar' ); ?></p>
				</div>
			</div>
			<nav class="rsn-nav" aria-label="<?php esc_attr_e( 'منوی ارسال و انتشار', 'resanyar' ); ?>">
				<?php foreach ( $pages as $slug => $page ) : ?>
					<?php $is_active = $slug === $current; ?>
					<a
						class="rsn-nav__item<?php echo $is_active ? ' is-active' : ''; ?>"
						href="<?php echo esc_url( self::page_url( $slug ) ); ?>"
						<?php echo $is_active ? 'aria-current="page"' : ''; ?>
					>
						<span class="rsn-nav__icon" aria-hidden="true"><?php echo self::nav_icon( $slug ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static inline SVG. ?></span>
						<span><?php echo esc_html( $page['title'] ); ?></span>
					</a>
				<?php endforeach; ?>
			</nav>
			<span class="rsn-header__version"><?php echo esc_html( RESANYAR_VERSION ); ?></span>
		</header>
		<?php
	}

	/**
	 * Redirect after a form action.
	 *
	 * @param string $page   Page slug.
	 * @param string $notice Notice key.
	 * @return void
	 */
	protected function redirect( $page, $notice ) {
		wp_safe_redirect( self::page_url( $page, array( 'resanyar_notice' => $notice ) ) );
		exit;
	}

	/**
	 * Validate a submitted admin-post request.
	 *
	 * @param string $action Nonce action.
	 * @param string $field  Nonce field.
	 * @return void
	 */
	protected function guard( $action, $field ) {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'دسترسی شما به این عملیات مجاز نیست.', 'resanyar' ), 403 );
		}

		$nonce = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			$this->redirect( self::MENU_SLUG, 'invalid' );
		}
	}

	/**
	 * Save general settings.
	 *
	 * @return void
	 */
	public function save_general() {
		$this->guard( 'resanyar_save_general', 'resanyar_nonce' );

		$input = isset( $_POST['resanyar'] ) && is_array( $_POST['resanyar'] ) ? wp_unslash( $_POST['resanyar'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in Resanyar_Settings::sanitize_general().
		Resanyar_Settings::update_section( 'general', Resanyar_Settings::sanitize_general( $input ) );

		$this->redirect( 'resanyar-general', 'saved' );
	}

	/**
	 * Save platform settings.
	 *
	 * @return void
	 */
	public function save_platforms() {
		$this->guard( 'resanyar_save_platforms', 'resanyar_nonce' );

		$input = isset( $_POST['resanyar'] ) && is_array( $_POST['resanyar'] ) ? wp_unslash( $_POST['resanyar'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in Resanyar_Settings::sanitize_platforms().
		Resanyar_Settings::update_section( 'platforms', Resanyar_Settings::sanitize_platforms( $input ) );

		$this->redirect( 'resanyar-platforms', 'saved' );
	}

	/**
	 * Save bot settings.
	 *
	 * @return void
	 */
	public function save_bot() {
		$this->guard( 'resanyar_save_bot', 'resanyar_nonce' );

		$input = isset( $_POST['resanyar'] ) && is_array( $_POST['resanyar'] ) ? wp_unslash( $_POST['resanyar'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in Resanyar_Settings::sanitize_bot().
		$clean = Resanyar_Settings::sanitize_bot( $input );
		Resanyar_Settings::update_section( 'bot', $clean );

		if ( ! empty( $clean['enabled'] ) && '' !== $clean['platform'] ) {
			$sync = Resanyar_Bot::sync_webhook();
			if ( empty( $sync['ok'] ) ) {
				set_transient( 'resanyar_bot_sync_' . get_current_user_id(), (string) $sync['error'], 5 * MINUTE_IN_SECONDS );
				$this->redirect( 'resanyar-bot', 'webhook_failed' );
			}
		}

		$this->redirect( 'resanyar-bot', 'saved' );
	}

	/**
	 * Save template and field mapping.
	 *
	 * @return void
	 */
	public function save_template() {
		$this->guard( 'resanyar_save_template', 'resanyar_nonce' );

		$input = isset( $_POST['resanyar'] ) && is_array( $_POST['resanyar'] ) ? wp_unslash( $_POST['resanyar'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in Resanyar_Settings::sanitize_template().
		$clean = Resanyar_Settings::sanitize_template( $input );

		$all                          = Resanyar_Settings::all();
		$all['site_type']             = $clean['site_type'];
		$all['templates']             = $clean['templates'];
		$all['labels']                = $clean['labels'];
		$all['emoji']                 = $clean['emoji'];
		$all['fields']                = $clean['fields'];
		$all['general']['bold_title'] = empty( $input['bold_title'] ) ? 0 : 1;
		unset( $all['template'] );
		update_option( Resanyar_Settings::OPTION, $all );
		Resanyar_Settings::flush_cache();

		$this->redirect( 'resanyar-template', 'saved' );
	}

	/**
	 * Clear debug log entries.
	 *
	 * @return void
	 */
	public function clear_logs() {
		$this->guard( 'resanyar_clear_logs', 'resanyar_nonce' );
		Resanyar_Logger::clear();
		$this->redirect( 'resanyar-logs', 'cleared' );
	}

	/**
	 * Clear statistics rows.
	 *
	 * @return void
	 */
	public function clear_stats() {
		$this->guard( 'resanyar_clear_stats', 'resanyar_nonce' );
		Resanyar_Stats::delete_all();
		$this->redirect( 'resanyar-stats', 'cleared' );
	}

	/**
	 * Add a settings shortcut in the plugins list.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$custom = array(
			'<a href="' . esc_url( self::page_url( self::MENU_SLUG ) ) . '">' . esc_html__( 'ارسال و انتشار', 'resanyar' ) . '</a>',
			'<a href="' . esc_url( self::page_url( 'resanyar-general' ) ) . '">' . esc_html__( 'تنظیمات', 'resanyar' ) . '</a>',
		);

		return array_merge( $custom, (array) $links );
	}
}
