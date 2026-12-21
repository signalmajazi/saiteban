/* سایت‌بان — پوسته اپ، مسیریابی، اتصال و قفل */
(function (global) {
	'use strict';

	var App = {
		session: null,
		dashboard: null,
		pages: {},
		locked: false,
		lastNotificationId: null,
		pollTimer: null,
		hideAt: 0,
		installPrompt: null,
		lastDash: null
	};

	var TABS = [
		{ name: 'dashboard', label: 'خانه', icon: 'home' },
		{ name: 'orders', label: 'سفارش‌ها', icon: 'cart', module: 'woo', badge: 'orders_pending' },
		{ name: 'content', label: 'محتوا', icon: 'pen', module: 'content' },
		{ name: 'comments', label: 'دیدگاه', icon: 'comment', module: 'comments', badge: 'comments_pending' },
		{ name: 'more', label: 'بیشتر', icon: 'menu' }
	];

	/**
	 * اعمال تم اپ روی ریشه سند.
	 *
	 * @param {string} theme auto | light | dark
	 */
	App.applyTheme = function (theme) {
		var root = document.documentElement;
		var value = ['light', 'dark'].indexOf(theme) > -1 ? theme : '';

		if (value) {
			root.setAttribute('data-theme', value);
		} else {
			root.removeAttribute('data-theme');
		}

		var meta = document.querySelector('meta[name="theme-color"]');

		if (meta) {
			var dark = value === 'dark' || (!value && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
			meta.setAttribute('content', dark ? '#0b1120' : '#0f766e');
		}
	};

	App.register = function (name, page) {
		App.pages[name] = page;
	};

	/**
	 * آیا یک بخش در تنظیمات سایت روشن است.
	 * اگر نشست هنوز نیامده باشد، روشن فرض می‌شود تا صفحه با خطای
	 * «modules undefined» باز نشود.
	 *
	 * @param {string} name نام بخش.
	 * @returns {boolean}
	 */
	App.module = function (name) {
		if (!App.session || !App.session.modules || typeof App.session.modules !== 'object') {
			return true;
		}

		return App.session.modules[name] !== 0 && App.session.modules[name] !== false;
	};

	/**
	 * پنهان‌کردن قطعی صفحه شروع.
	 * علاوه بر hidden، عنصر از DOM حذف می‌شود تا هیچ قاعده CSS
	 * نتواند دوباره آن را نشان دهد.
	 */
	function hideBoot() {
		var node = document.getElementById('boot');

		if (!node) {
			return;
		}

		node.hidden = true;
		node.style.display = 'none';

		if (node.parentNode) {
			node.parentNode.removeChild(node);
		}
	}

	/* ---------- مسیر ---------- */

	function parseHash() {
		var raw = String(location.hash || '').replace(/^#\/?/, '');
		var queryIndex = raw.indexOf('?');
		var pathPart = queryIndex === -1 ? raw : raw.slice(0, queryIndex);
		var queryPart = queryIndex === -1 ? '' : raw.slice(queryIndex + 1);
		var parts = pathPart.split('/').filter(Boolean);

		return {
			name: parts[0] || 'dashboard',
			id: parts[1] || '',
			parts: parts,
			query: new URLSearchParams(queryPart)
		};
	}

	App.go = function (path, replace) {
		var target = '#/' + String(path).replace(/^#?\/?/, '');

		if (location.hash === target) {
			render();
			return;
		}

		if (replace) {
			history.replaceState(null, '', target);
			render();
		} else {
			location.hash = target;
		}
	};

	/**
	 * گرداننده‌های برگشت.
	 *
	 * صفحه‌هایی که تمام‌صفحه باز می‌شوند (مثل تنظیم قفل) با این فهرست
	 * می‌توانند برگشت را خودشان مدیریت کنند تا کاربر از برنامه بیرون نیفتد.
	 */
	App.backHandlers = [];

	/**
	 * ثبت گرداننده برگشت.
	 *
	 * @param {Function} handler تابعی که true برمی‌گرداند اگر مدیریت کرد.
	 * @returns {Function} تابع حذف.
	 */
	App.pushBackHandler = function (handler) {
		App.backHandlers.push(handler);

		return function () {
			var index = App.backHandlers.indexOf(handler);

			if (index > -1) {
				App.backHandlers.splice(index, 1);
			}
		};
	};

	/**
	 * اجرای گرداننده برگشت فعال (تازه‌ترین اول).
	 *
	 * @returns {boolean} درست اگر یکی مدیریت کرد.
	 */
	App.runBackHandler = function () {
		for (var i = App.backHandlers.length - 1; i >= 0; i--) {
			try {
				if (App.backHandlers[i]()) {
					return true;
				}
			} catch (error) {
				/* نادیده: گرداننده خراب نباید برگشت را قفل کند */
			}
		}

		return false;
	};

	App.back = function () {
		// اگر کشوی منو باز است، اول همان بسته می‌شود.
		if (closeDrawer()) {
			return;
		}

		// اگر پنجره‌ای (انتخاب تصویر، بلوک، تنظیمات…) باز است، اول همان
		// بسته می‌شود. قبلاً برگشت کاربر را از صفحه بیرون می‌برد و نوشته
		// نیمه‌کاره رها می‌شد.
		if (UI.closeTopSheet && UI.closeTopSheet()) {
			return;
		}

		if (App.runBackHandler()) {
			return;
		}

		if (history.length > 1) {
			history.back();
		} else {
			App.go('dashboard', true);
		}
	};

	/**
	 * دکمه برگشت سخت‌افزاری گوشی (اندروید).
	 *
	 * APK این تابع را صدا می‌زند؛ «1» یعنی خودمان مدیریت کردیم و «0»
	 * یعنی اپ باید مسیر پیش‌فرض (بازگشت یا بستن) را اجرا کند.
	 *
	 * @returns {string}
	 */
	window.__sbHardwareBack = function () {
		if (closeDrawer()) {
			return '1';
		}

		if (UI.closeTopSheet && UI.closeTopSheet()) {
			return '1';
		}

		if (App.runBackHandler()) {
			return '1';
		}

		return '0';
	};

	/* ---------- پوسته ---------- */

	function tabBar(active) {
		var modules = (App.session && App.session.modules) || {};
		var counts = (App.session && App.session.counts) || {};

		// صفحه‌های زیرمجموعه هم تب مربوط خودشان را روشن نگه می‌دارند.
		var parents = {
			content: 'content',
			terms: 'content',
			media: 'content',
			comments: 'comments',
			orders: 'orders',
			products: 'orders',
			'product-edit': 'orders',
			coupons: 'more',
			customers: 'more',
			reviews: 'more',
			'woo-reports': 'more',
			'woo-settings': 'more',
			health: 'more',
			users: 'more',
			plugins: 'more',
			site: 'more',
			themes: 'more',
			menus: 'more',
			widgets: 'more',
			'site-settings': 'more',
			logs: 'more',
			settings: 'more',
			about: 'more',
			resanyar: 'more',
			search: 'dashboard'
		};

		var current = parents[active] || active;

		var items = TABS.filter(function (tab) {
			return !tab.module || modules[tab.module];
		}).map(function (tab) {
			var badge = '';
			var value = tab.badge ? Number(counts[tab.badge] || 0) : 0;

			if (value > 0) {
				badge = '<span class="tab-badge">' + (value > 99 ? '99+' : UI.num(value)) + '</span>';
			}

			if (tab.name === 'more') {
				return '<button type="button" class="tab tab-menu' + (current === 'more' ? ' active' : '') + '" data-action="drawer" aria-label="منوی بخش‌ها">' +
					'<span class="tab-ico">' + Icons.svg('menu', 21) + '</span>' +
					'<span class="tab-label">منو</span>' +
					'</button>';
			}

			return '<a href="#/' + tab.name + '" class="tab' + (current === tab.name ? ' active' : '') + '" ' +
				'aria-label="' + UI.esc(tab.label) + '"' + (current === tab.name ? ' aria-current="page"' : '') + '>' +
				badge +
				'<span class="tab-ico">' + Icons.svg(tab.icon, 21) + '</span>' +
				'<span class="tab-label">' + UI.esc(tab.label) + '</span>' +
				'</a>';
		});

		return '<nav class="tabbar">' + items.join('') + '</nav>';
	}

	function topBar(options) {
		options = options || {};
		var site = (App.session && App.session.site) || {};
		var counts = (App.session && App.session.counts) || {};
		var unread = Number(counts.notifications_unread || 0);

		var right = '';

		if (options.back) {
			right += '<button class="icon-btn" data-action="back" aria-label="بازگشت">' + Icons.svg('back', 20) + '</button>';
		}

		right += '<button class="icon-btn" data-action="refresh" aria-label="تازه‌سازی">' + Icons.svg('refresh', 19) + '</button>';

		if (Store.hasLock()) {
			right += '<button class="icon-btn" data-action="lock" aria-label="قفل">' + Icons.svg('lock', 19) + '</button>';
		}

		right += '<button class="icon-btn" data-action="notifications" aria-label="اعلان‌ها">' + Icons.svg('bell', 19) +
			(unread > 0 ? '<span class="badge-dot">' + (unread > 9 ? '9+' : UI.num(unread)) + '</span>' : '') +
			'</button>';

		return '<header class="topbar">' +
			'<div class="topbar-title">' +
			'<span class="topbar-logo">' + Icons.svg('shield', 20) + '</span>' +
			'<div style="min-width:0">' +
			'<div class="topbar-page">' + UI.esc(options.title || 'سایت‌بان') + '</div>' +
			'<span class="site">' + UI.esc(site.name || '') + '</span>' +
			'</div>' +
			'</div>' +
			'<div class="topbar-actions">' + right + '</div>' +
			'</header>';
	}

	App.shell = function (inner, options) {
		options = options || {};
		var app = document.getElementById('app');
		var route = parseHash();
		// نام صفحه‌ای که واقعاً رندر شده را می‌گیریم؛ اگر کاربر سریع منو
		// را عوض کند، هش ممکن است جلوتر از محتوای فعلی باشد.
		var active = options.tab || route.name;

		app.innerHTML =
			(options.offline ? '<div class="offline-bar">حالت آفلاین — اتصال برقرار نیست</div>' : '') +
			topBar(options) +
			'<main class="page" id="page">' + inner + '</main>' +
			tabBar(active);
	};

	/* ---------- کشوی منو ---------- */

	var drawerEl = null;

	function drawerGroups() {
		var modules = (App.session && App.session.modules) || {};
		var groups = [];

		groups.push({
			title: '',
			items: [{ path: 'dashboard', icon: 'home', label: 'خانه' }]
		});

		var content = [];

		if (modules.content) {
			content.push({ path: 'content', icon: 'pen', label: 'نوشته‌ها' });
			content.push({ path: 'content?type=page', icon: 'file', label: 'برگه‌ها' });

			var contentCounts = (App.session && App.session.counts) || {};

			(Array.isArray(contentCounts.post_types) ? contentCounts.post_types : []).forEach(function (type) {
				if (type && type.slug) {
					content.push({
						path: 'content?type=' + encodeURIComponent(type.slug),
						icon: 'file',
						label: type.name || type.slug
					});
				}
			});

			content.push({ path: 'terms', icon: 'tag', label: 'طبقه‌بندی‌ها' });
			content.push({ path: 'content?status=trash', icon: 'trash', label: 'زباله‌دان' });
		}
		if (modules.media) {
			content.push({ path: 'media', icon: 'image', label: 'رسانه' });
		}
		if (modules.comments) {
			content.push({ path: 'comments', icon: 'comment', label: 'دیدگاه‌ها' });
		}
		if (content.length) {
			groups.push({ title: 'محتوا', items: content });
		}

		if (modules.resanyar) {
			groups.push({
				title: 'انتشار',
				items: [{
					path: 'resanyar',
					icon: 'send',
					label: 'ارسال و انتشار',
					sub: 'پیام‌رسان‌ها، قالب پیام، ربات و آمار'
				}]
			});
		}

		if (modules.woo) {
			groups.push({
				title: 'فروشگاه',
				items: [
					{ path: 'orders', icon: 'cart', label: 'سفارش‌ها' },
					{ path: 'products', icon: 'box', label: 'محصولات' },
					{ path: 'coupons', icon: 'tag', label: 'کوپن‌های تخفیف' },
					{ path: 'customers', icon: 'users', label: 'مشتریان' },
					{ path: 'reviews', icon: 'comment', label: 'دیدگاه‌های محصول' },
					{ path: 'woo-reports', icon: 'chart', label: 'گزارش فروش' },
					{ path: 'woo-settings', icon: 'gear', label: 'تنظیمات فروشگاه' }
				]
			});
		}

		var manage = [];

		if (modules.health) {
			manage.push({ path: 'health', icon: 'pulse', label: 'سلامت و امنیت' });
		}
		if (modules.users) {
			manage.push({ path: 'users', icon: 'users', label: 'کاربران' });
		}
		if (modules.plugins) {
			manage.push({ path: 'plugins', icon: 'puzzle', label: 'افزونه‌ها' });
		}
		if (modules.site) {
			manage.push({ path: 'site', icon: 'globe', label: 'سایت و قالب' });
			manage.push({ path: 'themes', icon: 'palette', label: 'قالب‌ها' });
			manage.push({ path: 'menus', icon: 'list', label: 'منوها' });
			manage.push({ path: 'widgets', icon: 'grid', label: 'ویجت‌ها' });
			manage.push({ path: 'site-settings', icon: 'sliders', label: 'تنظیمات سایت' });
			manage.push({ path: 'logs', icon: 'file', label: 'لاگ خطا' });
		}
		if (manage.length) {
			groups.push({ title: 'مدیریت سایت', items: manage });
		}

		groups.push({
			title: 'برنامه',
			items: [
				{ path: 'more', icon: 'grid', label: 'همهٔ بخش‌ها', sub: 'فهرست کامل امکانات' },
				{ path: 'settings', icon: 'sparkle', label: 'تنظیمات اپ' },
				{ path: 'about', icon: 'shield', label: 'درباره' }
			]
		});

		return groups;
	}

	/**
	 * بستن کشوی منو.
	 * @returns {boolean} درست اگر باز بود و بسته شد.
	 */
	function closeDrawer() {
		if (!drawerEl) {
			return false;
		}

		var node = drawerEl;
		drawerEl = null;
		var sheet = node.querySelector('.drawer');
		if (sheet) {
			sheet.style.transition = '';
			sheet.style.transform = '';
		}
		node.classList.remove('open');
		document.body.classList.remove('drawer-open');

		setTimeout(function () {
			if (node.parentNode) {
				node.parentNode.removeChild(node);
			}
		}, 200);

		return true;
	}

	/**
	 * باز کردن کشوی منوی دسته‌بندی‌شده.
	 */
	function openDrawer() {
		if (drawerEl) {
			return;
		}

		var route = parseHash();
		var current = route.name;
		var aliases = { 'product-edit': 'products', search: 'dashboard', media: 'content', terms: 'content' };
		current = aliases[current] || current;
		var site = (App.session && App.session.site) || {};
		var groups = drawerGroups();

		var html = '<div class="drawer-backdrop" data-drawer-close></div>' +
			'<aside class="drawer" role="dialog" aria-modal="true" aria-label="منوی سایت‌بان">' +
			'<div class="drawer-head">' +
			'<span class="topbar-logo">' + Icons.svg('shield', 20) + '</span>' +
			'<div class="drawer-site"><strong>' + UI.esc(site.name || 'سایت‌بان') + '</strong>' +
			'<span dir="ltr">' + UI.esc((site.url || '').replace(/^https?:\/\//, '').replace(/\/$/, '')) + '</span></div>' +
			'<button type="button" class="icon-btn" data-drawer-close aria-label="بستن">' + Icons.svg('close', 18) + '</button>' +
			'</div>' +
			'<nav class="drawer-body">' + groups.map(function (group) {
				return (group.title ? '<div class="drawer-group-title">' + UI.esc(group.title) + '</div>' : '') +
					'<div class="drawer-group">' + group.items.map(function (item) {
						var active = current === item.path;
						return '<a href="#/' + item.path + '" class="drawer-item' + (active ? ' active' : '') + (item.sub ? ' featured' : '') + '" data-drawer-link>' +
							'<span class="drawer-ico">' + Icons.svg(item.icon, 18) + '</span>' +
							'<span class="drawer-text"><span>' + UI.esc(item.label) + '</span>' +
							(item.sub ? '<em>' + UI.esc(item.sub) + '</em>' : '') +
							'</span>' +
							'<span class="drawer-chev">' + Icons.svg('back', 15) + '</span>' +
							'</a>';
					}).join('') + '</div>';
			}).join('') + '</nav>' +
			'</aside>';

		drawerEl = document.createElement('div');
		drawerEl.className = 'drawer-root';
		drawerEl.innerHTML = html;
		document.body.appendChild(drawerEl);
		document.body.classList.add('drawer-open');

		function show() {
			if (drawerEl) {
				drawerEl.classList.add('open');
			}
		}

		if (window.requestAnimationFrame) {
			window.requestAnimationFrame(show);
		} else {
			setTimeout(show, 10);
		}

		drawerEl.addEventListener('click', function (event) {
			if (event.target.closest('[data-drawer-close]')) {
				closeDrawer();
				return;
			}

			if (event.target.closest('[data-drawer-link]')) {
				closeDrawer();
			}
		});

		// کشیدن به پایین برای بستن کشو؛ اسکرول داخلی منو دست‌نخورده می‌ماند
		// و دیگر روی صفحهٔ پشت کشو تازه‌سازی اجرا نمی‌شود.
		var sheet = drawerEl.querySelector('.drawer');
		var body = drawerEl.querySelector('.drawer-body');
		var startY = 0;
		var startX = 0;
		var dragging = false;
		var delta = 0;

		drawerEl.addEventListener('touchstart', function (event) {
			if (event.touches.length !== 1 || !sheet) {
				dragging = false;
				return;
			}
			if (body && body.scrollTop > 0) {
				dragging = false;
				return;
			}
			startY = event.touches[0].clientY;
			startX = event.touches[0].clientX;
			delta = 0;
			dragging = true;
		}, { passive: true });

		drawerEl.addEventListener('touchmove', function (event) {
			if (!dragging || event.touches.length !== 1) {
				return;
			}
			var dy = event.touches[0].clientY - startY;
			var dx = event.touches[0].clientX - startX;
			if (Math.abs(dx) > Math.abs(dy)) {
				dragging = false;
				return;
			}
			if (dy <= 0) {
				// حرکت به بالا یعنی اسکرول منو؛ اسکرول طبیعی ادامه پیدا کند.
				dragging = false;
				delta = 0;
				sheet.style.transition = '';
				sheet.style.transform = '';
				return;
			}
			delta = dy;
			if (event.cancelable) {
				event.preventDefault();
			}
			sheet.style.transition = 'none';
			sheet.style.transform = 'translateY(' + Math.min(dy, window.innerHeight || 800) + 'px)';
		}, { passive: false });

		function endDrawerDrag() {
			if (!dragging) {
				return;
			}
			dragging = false;
			var shouldClose = delta > 90;
			delta = 0;
			if (!sheet) {
				return;
			}
			sheet.style.transition = '';
			sheet.style.transform = '';
			if (shouldClose) {
				closeDrawer();
			}
		}

		drawerEl.addEventListener('touchend', endDrawerDrag, { passive: true });
		drawerEl.addEventListener('touchcancel', endDrawerDrag, { passive: true });
	}

	/* ---------- رندر ---------- */

	App.renderSeq = App.renderSeq || 0;

	async function render() {
		closeDrawer();

		if (App.locked) {
			return;
		}

		if (!API.site) {
			renderConnect();
			return;
		}

		var seq = ++App.renderSeq;
		var route = parseHash();
		var page = App.pages[route.name] || App.pages.dashboard;

		function stale() {
			return seq !== App.renderSeq || App.locked;
		}

		// صفحه داشبورد خودش نشست را همراه داده می‌آورد؛ درخواست /me اضافه
		// فقط یک رفت‌وبرگشت کامل به سایت اضافه می‌کند و باز شدن اپ را کند می‌کند.
		if (!App.session && route.name !== 'dashboard') {
			try {
				App.session = await API.get('/me');
			} catch (error) {
				if (stale()) {
					return;
				}
				handleLost(error);
				return;
			}
			if (stale()) {
				return;
			}
		}

		if (!page) {
			App.shell(UI.empty('🧭', 'این بخش وجود ندارد.'), { tab: route.name });
			return;
		}

		try {
			var result = await page(route);
			// مسیر عوض شده: نتیجه این رندر قدیمی است و نباید صفحه را عوض کند.
			if (stale()) {
				return;
			}
			var html = typeof result === 'string' ? result : result.html;

			App.shell(html, {
				title: (result && result.title) || 'سایت‌بان',
				back: !!(result && result.back),
				offline: !navigator.onLine,
				tab: route.name
			});

			// محتوای تازه بلافاصله از بالای صفحه دیده شود، حتی پیش از
			// کامل‌شدن mount.
			scrollToTop();

			if (result && typeof result.mount === 'function') {
				result.mount(document.getElementById('page'), route);
			}
		} catch (error) {
			if (stale()) {
				return;
			}
			if (error.status === 401) {
				handleLost(error);
				return;
			}

			App.shell(
				'<div class="notice warn">' + UI.esc(error.message || 'خطای نامشخص') + '</div>' +
				'<button class="btn btn-primary btn-block" data-action="refresh">تلاش دوباره</button>',
				{ back: route.name !== 'dashboard', tab: route.name }
			);
		}

		scrollToTop();
	}

	/**
	 * بردن صفحه به بالا.
	 *
	 * چرا چند روش؟
	 * در WebView اندروید گاهی بدنه صفحه اسکرول‌کننده اصلی است و گاهی
	 * عنصر ریشه؛ و اگر محتوا تازه ساخته شده باشد، یک بار اسکرول کافی
	 * نیست. برای همین هم اسکرول‌کننده واقعی پیدا می‌شود و هم چند بار
	 * (بلافاصله، بعد از رسم و کمی بعد) صفر می‌شود.
	 */
	App.scrollTop = scrollToTop;

	function scrollToTop() {
		function reset() {
			try {
				window.scrollTo(0, 0);
				document.documentElement.scrollTop = 0;
				document.body.scrollTop = 0;

				if (document.scrollingElement) {
					document.scrollingElement.scrollTop = 0;
				}

				var app = document.getElementById('app');

				if (app) {
					app.scrollTop = 0;
				}

				var page = document.getElementById('page');

				if (page) {
					page.scrollTop = 0;
				}
			} catch (error) {
				/* نادیده */
			}
		}

		reset();

		if (typeof window.requestAnimationFrame === 'function') {
			window.requestAnimationFrame(reset);
		}

		setTimeout(reset, 60);
		setTimeout(reset, 220);
	}

	/**
	 * نسخه فعلی اپ.
	 * @returns {string}
	 */
	App.version = function () {
		if (global.SitebanNative && typeof global.SitebanNative.version === 'function') {
			try {
				var value = String(global.SitebanNative.version() || '');
				if (/^\d+(\.\d+)+$/.test(value)) {
					return value;
				}
			} catch (error) {
				/* نادیده */
			}
		}
		return 'web';
	};

	/**
	 * مقایسه دو نسخه عددی.
	 * @param {string} a نسخه اول.
	 * @param {string} b نسخه دوم.
	 * @returns {number} مثبت اگر a بزرگ‌تر باشد.
	 */
	App.compareVersions = function (a, b) {
		var left = String(a || '').split('.').map(function (part) { return parseInt(part, 10) || 0; });
		var right = String(b || '').split('.').map(function (part) { return parseInt(part, 10) || 0; });
		var size = Math.max(left.length, right.length);

		for (var i = 0; i < size; i++) {
			var diff = (left[i] || 0) - (right[i] || 0);
			if (diff !== 0) {
				return diff;
			}
		}

		return 0;
	};

	/**
	 * باز کردن یک آدرس بیرونی (مثل پیشخوان وردپرس).
	 * در اپ اندروید همان WebView خودش باز می‌کند تا کاربر از برنامه بیرون نرود.
	 * @param {string} url آدرس.
	 */
	/**
	 * اعلام آدرس سایت متصل به APK.
	 *
	 * فقط همین دامنه بعد از این داخل اپ باز می‌شود و لینک‌های ناشناس به
	 * مرورگر می‌روند؛ این‌طور هیچ صفحه‌ای بیرون از سایت کاربر به پل بومی
	 * (اثر انگشت) دسترسی ندارد.
	 */
	App.syncOrigin = function () {
		try {
			if (!global.SitebanNative || typeof global.SitebanNative.setOrigin !== 'function') {
				return;
			}

			var base = (API.site && API.site.base) || '';

			if (base) {
				global.SitebanNative.setOrigin(base);
			}
		} catch (error) {
			// بی‌اثر است؛ فقط محدودیت اضافه نمی‌شود.
		}
	};

	App.openUrl = function (url) {
		var target = String(url || '').trim();

		if (!target) {
			return;
		}

		if (/SitebanApp\//.test(navigator.userAgent)) {
			location.href = 'siteban://open?url=' + encodeURIComponent(target);
			return;
		}

		location.href = target;
	};

	/**
	 * ورود یک‌کلیکی به پیشخوان وردپرس.
	 *
	 * افزونه یک لینک ورود یک‌بارمصرف دوساعته می‌سازد؛ کاربر بدون دانستن نام
	 * کاربری و رمز وردپرس وارد پیشخوان می‌شود. لینک بعد از ورود باطل می‌شود.
	 *
	 * @param {HTMLElement} button دکمه‌ای که وضعیت انتظار رویش نشان داده می‌شود.
	 * @returns {Promise<void>}
	 */
	App.openWpAdmin = async function (button) {
		var label = button ? button.innerHTML : '';
		var base = (API.site && API.site.base) || '';

		if (button) {
			button.disabled = true;
			button.innerHTML = '<span class="spin"></span> در حال ساخت لینک ورود…';
		}

		try {
			var result = await API.post('/admin-login', {});
			var url = result && result.url;

			if (!url) {
				throw new Error('لینک ورود ساخته نشد. یک بار دیگر تلاش کنید.');
			}

			App.openUrl(url);
		} catch (error) {
			// اگر ساخت لینک ممکن نبود، مسیر جایگزین پیشنهاد می‌شود.
			UI.sheet({
				title: 'ورود به پیشخوان',
				html: '<p class="small">' + UI.esc(error.message || 'ورود خودکار ممکن نشد.') + '</p>' +
					'<p class="tiny muted">می‌توانید صفحه ورود وردپرس را باز کنید و با نام کاربری خودتان وارد شوید.</p>' +
					'<div class="row" style="margin-top:14px;gap:8px">' +
					'<button class="btn btn-block" data-go-login' + (base ? '' : ' disabled') + '>باز کردن صفحه ورود وردپرس</button>' +
					'<button class="btn btn-ghost btn-block" data-close>بستن</button>' +
					'</div>',
				onMount: function (root, close) {
					root.querySelector('[data-close]').addEventListener('click', close);

					var go = root.querySelector('[data-go-login]');
					if (base) {
						go.addEventListener('click', function () {
							close();
							App.openUrl(base.replace(/\/$/, '') + '/wp-login.php');
						});
					}
				}
			});
		} finally {
			if (button) {
				button.disabled = false;
				button.innerHTML = label;
			}
		}
	};

	App.refresh = async function (silent) {
		if (App.refreshing) {
			return;
		}

		App.refreshing = true;

		// همهٔ کش‌ها پاک می‌شوند تا دادهٔ تازه از سایت گرفته شود.
		API.clearCache();
		App.session = null;
		App.lastDash = null;

		var buttons = document.querySelectorAll('[data-action="refresh"]');
		buttons.forEach(function (button) {
			button.classList.add('spinning');
		});

		try {
			await render();

			if (!silent) {
				UI.toast('اطلاعات به‌روز شد', 'ok');
			}
		} catch (error) {
			if (!silent) {
				UI.toast(error.message || 'به‌روزرسانی انجام نشد', 'err');
			}
		} finally {
			App.refreshing = false;
			document.querySelectorAll('[data-action="refresh"]').forEach(function (button) {
				button.classList.remove('spinning');
			});
		}
	};

	/* ---------- کشیدن به پایین برای تازه‌سازی ---------- */

	(function setupPullToRefresh() {
		var THRESHOLD = 72;
		var startY = 0;
		var pulling = false;
		var distance = 0;
		var indicator = null;

		function atTop() {
			var y = window.scrollY || document.documentElement.scrollTop || document.body.scrollTop || 0;
			return y <= 0;
		}

		function blocked(target) {
			if (App.locked || !API.site || App.refreshing) {
				return true;
			}
			// وقتی کشوی منو یا پنجره‌ای باز است، کشیدن انگشت نباید صفحه را
			// تازه‌سازی کند؛ همان حرکت باید داخل خود کشو/پنجره کار کند.
			if (document.body.classList.contains('drawer-open') || (UI.sheetStack && UI.sheetStack.length)) {
				return true;
			}
			if (target && target.closest && target.closest('input, textarea, select, .pattern-wrap, .pin-pad, .drawer-root, .sheet-backdrop, .sheet')) {
				return true;
			}
			return !atTop();
		}

		function ensureIndicator() {
			if (indicator && document.body.contains(indicator)) {
				return indicator;
			}
			indicator = document.createElement('div');
			indicator.className = 'ptr';
			indicator.setAttribute('aria-hidden', 'true');
			indicator.innerHTML =
				'<span class="ptr-dot">' + Icons.svg('refresh', 16) + '</span>' +
				'<span class="ptr-text">برای تازه‌سازی بکشید</span>';
			document.body.appendChild(indicator);
			return indicator;
		}

		function paint(ready) {
			var el = ensureIndicator();
			var text = el.querySelector('.ptr-text');

			el.style.transform = 'translate(-50%, ' + Math.max(-54, Math.min(0, distance - 54)) + 'px)';
			el.classList.toggle('ready', ready);

			if (text) {
				text.textContent = ready ? 'برای تازه‌سازی رها کنید' : 'برای تازه‌سازی بکشید';
			}
		}

		function reset() {
			pulling = false;
			distance = 0;
			if (indicator) {
				indicator.classList.remove('ready', 'loading');
				indicator.style.transform = 'translate(-50%, -54px)';
			}
		}

		document.addEventListener('touchstart', function (event) {
			if (event.touches.length !== 1 || blocked(event.target)) {
				pulling = false;
				return;
			}
			startY = event.touches[0].clientY;
			pulling = true;
			distance = 0;
		}, { passive: true });

		document.addEventListener('touchmove', function (event) {
			if (!pulling) {
				return;
			}
			if (event.touches.length !== 1 || !atTop()) {
				reset();
				return;
			}
			var delta = event.touches[0].clientY - startY;
			if (delta <= 0) {
				reset();
				return;
			}
			distance = Math.min(120, delta * 0.6);
			if (distance > 6 && event.cancelable) {
				event.preventDefault();
			}
			paint(distance >= THRESHOLD);
		}, { passive: false });

		function finish() {
			if (!pulling) {
				return;
			}
			var ready = distance >= THRESHOLD;
			reset();

			if (ready) {
				var el = ensureIndicator();
				el.classList.add('loading');
				App.refresh(true).then(function () {
					el.classList.remove('loading');
				}, function () {
					el.classList.remove('loading');
				});
			}
		}

		document.addEventListener('touchend', finish, { passive: true });
		document.addEventListener('touchcancel', reset, { passive: true });
	})();

	// خطاهایی که یعنی کلید این دستگاه دیگر روی سایت معتبر نیست.
	var HARD_AUTH_CODES = [
		'sb_device_revoked',
		'sb_unknown_device',
		'sb_bad_secret',
		'sb_missing_token',
		'sb_bad_token',
		'sb_user_missing'
	];

	/**
	 * آیا خطا یعنی اتصال باید از نو ساخته شود؟
	 * @param {object} error خطای API.
	 * @returns {boolean}
	 */
	function isHardAuthError(error) {
		if (!error || error.status !== 401) {
			return false;
		}

		// پیام ناشناخته از سایت (مثلاً فایروال یا افزونه امنیتی) دلیل پاک‌کردن اتصال نیست.
		if (!error.code) {
			return false;
		}

		return HARD_AUTH_CODES.indexOf(error.code) !== -1;
	}

	function handleLost(error) {
		App.session = null;

		if (!isHardAuthError(error)) {
			var app = document.getElementById('app');
			var message = (error && error.message) || 'شروع نشست ممکن نشد.';

			app.hidden = false;
			app.innerHTML =
				'<div class="auth-wrap">' +
				'<div class="auth-logo">🛡</div>' +
				'<h1 class="auth-title">دسترسی به حساب سایت باز نشد</h1>' +
				'<p class="auth-sub">' + UI.esc(message) + '</p>' +
				'<button class="btn btn-primary btn-block" id="lost-retry">تلاش دوباره</button>' +
				'<button class="btn btn-block btn-ghost" id="lost-other" style="margin-top:8px">اتصال با کد تازه</button>' +
				'<button class="btn btn-block btn-ghost" id="lost-diag" style="margin-top:8px">🩺 بررسی مشکل اتصال</button>' +
				'</div>';

			app.querySelector('#lost-retry').addEventListener('click', function () {
				location.reload();
			});

			app.querySelector('#lost-other').addEventListener('click', function () {
				renderConnect('با آدرس اتصال تازه از پیشخوان، دوباره وصل شوید.');
			});

			app.querySelector('#lost-diag').addEventListener('click', async function () {
				var steps = await API.diagnose(API.site ? API.site.base : '');
				UI.sheet({
					title: 'نتیجه بررسی اتصال',
					html: '<div class="stack">' + steps.map(function (item) {
						return '<div class="row-between small" style="align-items:flex-start;gap:10px;padding:8px 0;border-bottom:1px dashed var(--line)">' +
							'<span style="white-space:nowrap">' + (item.ok ? '✅' : '❌') + ' ' + UI.esc(item.step) + '</span>' +
							'<span class="tiny muted" style="text-align:left">' + UI.esc(item.detail) + '</span>' +
							'</div>';
					}).join('') + '</div>'
				});
			});

			return;
		}

		if (API.site) {
			Store.removeSite(API.site.id);
			API.site = Store.active();
			API.router = API.site ? API.site.router : 'pretty';
		}

		App.locked = false;
		renderConnect('دسترسی این دستگاه لغو شده است؛ با کد تازه وصل شوید.');
	}

	/* ================= آدرس سایت ================= */

	function normalizeUrlInput(value) {
		return String(value || '').trim().replace(/\s+/g, '');
	}

	async function connectSite(rawBase, code, onProgress) {
		var base = normalizeUrlInput(rawBase);
		var cleanCode = String(code || '').toUpperCase().replace(/[^A-Z0-9]/g, '');

		// اگر کاربر کل «آدرس اتصال» را چسبانده باشد، همان‌جا آدرس و کد جدا می‌شوند.
		var link = API.parsePairLink(base);

		if (link && link.code) {
			if (link.base) {
				base = link.base;
			}
			if (!cleanCode || cleanCode.length !== 8) {
				cleanCode = link.code;
			}
		}

		if (!base) {
			throw new Error('آدرس سایت را وارد کنید.');
		}

		if (cleanCode.length !== 8) {
			throw new Error('کد اتصال باید ۸ کاراکتر باشد.');
		}

		if (onProgress) {
			onProgress('در حال بررسی سایت…');
		}

		var result = await API.pair(base, cleanCode);

		if (onProgress) {
			onProgress('در حال آماده‌سازی…');
		}

		App.session = null;
		App.lastNotificationId = null;

		return result;
	}

	/* ================= صفحه اتصال ================= */

	function renderConnect(notice) {
		App.locked = false;
		closeDrawer();

		var app = document.getElementById('app');
		var boot = document.getElementById('boot');
		var sites = Store.sites();
		var hashRoute = parseHash();
		var presetCode = hashRoute.query.get('c') || '';
		var siteParam = hashRoute.query.get('site') || '';
		var prefill = siteParam;

		hideBoot();

		app.hidden = false;

		app.innerHTML =
			'<div class="auth-wrap">' +
			'<div class="auth-logo">🛡</div>' +
			'<h1 class="auth-title">سایت‌بان</h1>' +
			'<p class="auth-sub">مدیریت سایت وردپرس از گوشی — امن، بدون سرور واسط</p>' +

			(notice ? '<div class="notice warn">' + UI.esc(notice) + '</div>' : '') +

			'<div class="card" id="connect-card">' +
			'<div class="field">' +
			'<label>لینک اتصال</label>' +
			'<input class="input" id="pair-site" inputmode="url" autocomplete="off" dir="ltr" placeholder="https://example.com/saiteban/#/pair?c=ABC12345" value="' + UI.esc(prefill) + '" />' +
			'<em class="hint">در پیشخوان: سایت‌بان → اتصال اپ → «ساخت آدرس اتصال» و بعد «کپی آدرس اتصال». همان لینک را اینجا بچسبانید؛ آدرس سایت و کد با هم وارد می‌شوند.</em>' +
			'</div>' +

			'<div class="field">' +
			'<label>کد اتصال</label>' +
			'<input class="input code-input" id="pair-code" inputmode="text" autocomplete="off" maxlength="8" placeholder="ABCD2345" value="' + UI.esc(presetCode) + '" />' +
			'<em class="hint">اگر لینک اتصال را چسبانده باشید، این کادر خودش پر می‌شود. کد فقط یک‌بار و تا ۱۰ دقیقه معتبر است.</em>' +
			'</div>' +

			'<button class="btn btn-primary btn-block" id="pair-submit">اتصال به سایت</button>' +
			'<div class="row" style="gap:8px;margin-top:8px">' +
			'<button class="btn" id="pair-test" style="flex:1">' + Icons.svg('pulse', 15) + ' آزمون اتصال</button>' +
			'<button class="btn" id="pair-scan" style="flex:1">' + Icons.svg('search', 15) + ' اسکن QR</button>' +
			'</div>' +
			'<button class="btn btn-block btn-ghost" id="pair-diag" style="margin-top:8px">' + Icons.svg('shield', 15) + ' بررسی مشکل اتصال</button>' +
			'<div id="pair-error" class="notice warn hidden" style="margin-top:12px"></div>' +
			'<div id="pair-progress" class="tiny muted hidden" style="margin-top:10px;text-align:center"></div>' +
			'</div>' +

			(sites.length ? '<div class="card">' +
				'<div class="card-title">سایت‌های قبلی</div>' +
				'<div class="stack">' + sites.map(function (site) {
					var active = Store.active() && Store.active().id === site.id;
					return '<div class="site-row" data-old-card="' + UI.esc(site.id) + '">' +
						'<button class="site-row-main" data-old="' + UI.esc(site.id) + '">' +
						'<span class="menu-ico">' + Icons.svg('globe', 18) + '</span>' +
						'<span style="flex:1;min-width:0;margin-inline-start:8px;text-align:right">' +
						'<strong style="display:block">' + UI.esc(site.name) + (active ? ' <span class="pill ok">فعال</span>' : '') + '</strong>' +
						'<span class="tiny muted" dir="ltr" style="display:block;overflow:hidden;text-overflow:ellipsis">' + UI.esc(site.base) + '</span>' +
						'</span>' +
						'</button>' +
						'<button class="btn btn-sm" data-rename-site="' + UI.esc(site.id) + '" aria-label="تغییر نام سایت">' + Icons.svg('pen', 14) + '</button>' +
						'<button class="btn btn-sm btn-danger" data-delete-site="' + UI.esc(site.id) + '" aria-label="حذف سایت">' + Icons.svg('trash', 14) + '</button>' +
						'</div>';
				}).join('') + '</div></div>' : '') +

			'<div class="card">' +
			'<div class="card-title">چطور وصل شوم؟</div>' +
			'<ol class="auth-steps">' +
			'<li>افزونه «سایت‌بان» را در سایت وردپرس نصب و فعال کنید.</li>' +
			'<li>در پیشخوان به «سایت‌بان → اتصال اپ» بروید.</li>' +
			'<li>دکمه «ساخت آدرس اتصال» را بزنید.</li>' +
			'<li>«کپی آدرس اتصال» را بزنید و همان را در کادر بالا بچسبانید.</li>' +
			'<li>بعد از اتصال، یک رمز چهار تا شش رقمی یا الگو برای خود برنامه می‌گذارید.</li>' +
			'</ol>' +
			'<p class="tiny muted" style="margin-top:10px">این اپ رمز وردپرس شما را نمی‌گیرد؛ فقط با لینک و کد افزونه یک کلید مخصوص همین گوشی می‌سازد و بعد رمز خود برنامه را می‌گذارید.</p>' +
			'</div>' +

			'<div id="install-slot"></div>' +
			'</div>';

		var siteInput = app.querySelector('#pair-site');
		var codeInput = app.querySelector('#pair-code');
		var button = app.querySelector('#pair-submit');
		var errorBox = app.querySelector('#pair-error');
		var progress = app.querySelector('#pair-progress');



		function showError(message) {
			errorBox.textContent = message;
			errorBox.classList.remove('hidden');
		}

		function normalizeCode(value) {
			return String(value || '').toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 8);
		}

		codeInput.addEventListener('input', function () {
			codeInput.value = normalizeCode(codeInput.value);
		});

		// چسباندن «آدرس اتصال» در کادر آدرس سایت: آدرس و کد با هم پر می‌شوند.
		function absorbConnectLink() {
			var value = siteInput.value.trim();

			if (value.length < 12 || !/[?&#]c=/.test(value)) {
				return;
			}

			var link = API.parsePairLink(value);

			if (!link || !link.code) {
				return;
			}

			if (link.base) {
				siteInput.value = link.base;
			}

			codeInput.value = link.code;
		}

		siteInput.addEventListener('paste', function () {
			setTimeout(absorbConnectLink, 30);
		});

		siteInput.addEventListener('blur', absorbConnectLink);

		function buttonLabel() {
			return 'اتصال به سایت';
		}

		function busy(state, label) {
			button.disabled = state;
			button.innerHTML = state ? '<span class="spin"></span> ' + UI.esc(label || 'در حال اتصال…') : UI.esc(buttonLabel());
		}

		async function submit() {
			errorBox.classList.add('hidden');
			errorBox.textContent = '';
			progress.classList.remove('hidden');
			progress.textContent = 'در حال بررسی سایت…';
			busy(true);

			try {
				var result = await connectSite(siteInput.value, codeInput.value);

				progress.textContent = '';
				progress.classList.add('hidden');

				UI.toast('به ' + result.record.name + ' متصل شدید', 'ok');

				history.replaceState(null, '', '#/dashboard');

				if (Store.hasLock()) {
					App.locked = false;
					enterApp();
				} else {
					renderLockSetup({ firstRun: true });
				}
			} catch (error) {
				progress.classList.add('hidden');
				showError(error.message);
				busy(false);
			}
		}

		button.addEventListener('click', submit);

		codeInput.addEventListener('keydown', function (event) {
			if (event.key === 'Enter') {
				submit();
			}
		});

		siteInput.addEventListener('keydown', function (event) {
			if (event.key === 'Enter') {
				codeInput.focus();
			}
		});

		function connectTarget() {
			return normalizeUrlInput(siteInput.value);
		}

		app.querySelector('#pair-test').addEventListener('click', async function () {
			var target = connectTarget();
			errorBox.classList.add('hidden');

			if (!target) {
				showError('آدرس سایت را وارد کنید.');
				return;
			}

			progress.classList.remove('hidden');
			progress.textContent = 'در حال آزمون اتصال…';

			var probe = await API.probe(target);

			progress.classList.add('hidden');

			if (!probe.ok) {
				showError(probe.message);
				return;
			}

			var info = probe.info || {};

			UI.sheet({
				title: 'آزمون اتصال موفق بود',
				html:
					'<div class="stack">' +
					'<div class="row-between small"><span class="muted">سایت</span><span>' + UI.esc(info.site || '') + '</span></div>' +
					'<div class="row-between small"><span class="muted">افزونه سایت‌بان</span><span>نسخه ' + UI.esc(info.version || '') + '</span></div>' +
					'<div class="row-between small"><span class="muted">مسیر پاسخ‌دهنده</span><span dir="ltr">' + UI.esc(probe.router) + '</span></div>' +
					'<div class="row-between small"><span class="muted">HTTPS</span><span>' + (info.https ? 'فعال' : 'غیرفعال — اپ اندروید به HTTPS نیاز دارد') + '</span></div>' +
					'<div class="row-between small"><span class="muted">کد اتصال</span><span>یک‌بارمصرف، اعتبار ۱۰ دقیقه</span></div>' +
					'</div>' +
					'<p class="tiny muted" style="margin-top:10px">حالا می‌توانید وارد شوید.</p>'
			});
		});

		app.querySelector('#pair-diag').addEventListener('click', async function () {
			var target = connectTarget();
			errorBox.classList.add('hidden');
			progress.classList.remove('hidden');
			progress.textContent = 'در حال بررسی…';

			var steps = await API.diagnose(target);

			progress.classList.add('hidden');

			UI.sheet({
				title: 'نتیجه بررسی اتصال',
				html: '<div class="stack">' + steps.map(function (item) {
					return '<div class="row-between small" style="align-items:flex-start;gap:10px;padding:8px 0;border-bottom:1px dashed var(--line)">' +
						'<span style="white-space:nowrap">' + (item.ok ? '✅' : '❌') + ' ' + UI.esc(item.step) + '</span>' +
						'<span class="tiny muted" style="text-align:left">' + UI.esc(item.detail) + '</span>' +
						'</div>';
				}).join('') + '</div>' +
				'<p class="tiny muted" style="margin-top:10px">اگر «دسترسی به سرور» سبز بود ولی «REST» قرمز، مشکل از هدر CORS یا فایروال سایت است.</p>'
			});
		});

		app.querySelector('#pair-scan').addEventListener('click', function () {
			scanQR(function (text) {
				var parsed = API.parsePairLink(text);

				if (!parsed || !parsed.code) {
					showError('در تصویر کد اتصال پیدا نشد.');
					return;
				}

				if (parsed.base) {
					siteInput.value = parsed.base;
				}

				codeInput.value = parsed.code;

				if (!normalizeUrlInput(siteInput.value)) {
					showError('آدرس سایت را وارد کنید.');
					siteInput.focus();
					return;
				}

				submit();
			});
		});

		app.querySelectorAll('[data-old]').forEach(function (node) {
			node.addEventListener('click', function () {
				var id = node.getAttribute('data-old');
				API.useSite(id);
				App.session = null;

				if (Store.hasLock()) {
					showLockScreen();
				} else {
					enterApp();
				}
			});
		});

		// تغییر نام نمایشی سایت (فقط در همین گوشی).
		app.querySelectorAll('[data-rename-site]').forEach(function (node) {
			node.addEventListener('click', function () {
				var id = node.getAttribute('data-rename-site');
				var site = Store.site(id);

				if (!site) {
					return;
				}

				UI.sheet({
					title: 'تغییر نام سایت',
					html:
						'<div class="field"><label>نام نمایشی</label>' +
						'<input class="input" id="rename-value" value="' + UI.esc(site.name || '') + '" /></div>' +
						'<p class="tiny muted" style="margin-bottom:10px">فقط نامی که در این برنامه دیده می‌شود عوض می‌شود؛ نام واقعی سایت تغییر نمی‌کند.</p>' +
						'<button class="btn btn-primary btn-block" id="rename-save">ذخیره</button>',
					onMount: function (sheet, close) {
						sheet.querySelector('#rename-save').addEventListener('click', function () {
							var value = sheet.querySelector('#rename-value').value.trim();

							if (!value) {
								UI.toast('نام را بنویسید', 'err');
								return;
							}

							Store.updateSite(id, { name: value, customName: true });

							if (API.site && API.site.id === id) {
								API.site.name = value;
							}

							close();
							UI.toast('نام ذخیره شد', 'ok');
							renderConnect();
						});
					}
				});
			});
		});

		// حذف سایت از این گوشی (و ابطال دستگاه روی خود سایت، اگر در دسترس بود).
		app.querySelectorAll('[data-delete-site]').forEach(function (node) {
			node.addEventListener('click', function () {
				var id = node.getAttribute('data-delete-site');
				var site = Store.site(id);

				if (!site) {
					return;
				}

				UI.confirm('سایت «' + (site.name || site.base) + '» از این برنامه حذف شود؟ برای اتصال دوباره به کد تازه یا رمز نیاز دارید.', async function () {
					var current = API.site;
					var currentRouter = API.router;

					// یک بار دستگاه را روی خود سایت باطل می‌کنیم تا کلید قدیمی بی‌اثر شود.
					API.site = site;
					API.router = site.router || 'pretty';

					try {
						await API.post('/logout', {});
					} catch (error) {
						/* اگر سایت در دسترس نبود، فقط از گوشی حذف می‌شود. */
					}

					API.site = current;
					API.router = currentRouter;

					Store.removeSite(id);
					App.session = null;

					if (current && current.id !== id) {
						API.useSite(current.id);
					} else {
						API.site = Store.active();
						API.router = API.site ? API.site.router : 'pretty';
					}

					UI.toast('سایت حذف شد', 'ok');
					renderConnect();
				}, 'حذف سایت');
			});
		});

		renderInstallCard(app.querySelector('#install-slot'));

		// اگر اپ از روی خود سایت وردپرس سرو می‌شود، آدرس را از قبل پر کن.
		// (روی هاست ثابت مثل GitHub Pages این کار انجام نمی‌شود.)
		function autoConnect() {
			if (presetCode && normalizeUrlInput(siteInput.value)) {
				submit();
			}
		}

		if (!prefill) {
			detectSelfHosted().then(function (detected) {
				if (detected && siteInput && !siteInput.value.trim()) {
					siteInput.value = detected;
					autoConnect();
				}
			});
		}

		if (presetCode && prefill) {
			setTimeout(submit, 400);
		} else if (presetCode) {
			setTimeout(autoConnect, 1200);
		}
	}

	/* ---------- کارت نصب ---------- */

	/**
	 * آیا همین دامنه یک سایت وردپرس با سایت‌بان است؟
	 * @returns {Promise<string>} آدرس یا رشته خالی.
	 */
	async function detectSelfHosted() {
		var path = String(location.pathname || '');

		// فقط در مسیر /saiteban/ معنی دارد.
		if (!/\/saiteban\/?$/i.test(path)) {
			return '';
		}

		try {
			var response = await fetch('/wp-json/saiteban/v1/ping', {
				headers: { Accept: 'application/json' },
				credentials: 'omit',
				cache: 'no-store'
			});

			if (!response.ok) {
				return '';
			}

			var data = await response.json();

			return data && data.plugin === 'saiteban' ? location.origin : '';
		} catch (error) {
			return '';
		}
	}

	function renderInstallCard(slot) {
		if (!slot) {
			return;
		}

		var standalone = window.matchMedia('(display-mode: standalone)').matches
			|| navigator.standalone === true
			|| /SitebanApp/i.test(navigator.userAgent);

		if (standalone) {
			slot.innerHTML = '';
			return;
		}

		var isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent);

		slot.innerHTML =
			'<div class="card install-card">' +
			'<div class="card-title">📲 نصب روی گوشی</div>' +
			'<p class="small muted" style="margin:0 0 10px">این اپ را روی صفحه اصلی نصب کنید تا تمام‌صفحه و با آیکون خودش باز شود.</p>' +
			(isIOS
				? '<p class="small">در سافاری: دکمه <strong>اشتراک‌گذاری</strong> → <strong>Add to Home Screen</strong></p>'
				: '<button class="btn btn-block" id="install-app">نصب روی گوشی</button>' +
					'<p class="tiny muted" style="margin-top:8px;text-align:center">یا از منوی مرورگر «افزودن به صفحه اصلی» را بزنید.</p>') +
			'</div>';

		var button = slot.querySelector('#install-app');

		if (button) {
			button.addEventListener('click', async function () {
				if (!App.installPrompt) {
					UI.toast('از منوی مرورگر «افزودن به صفحه اصلی» را بزنید.', 'err');
					return;
				}

				App.installPrompt.prompt();
				await App.installPrompt.userChoice;
				App.installPrompt = null;
			});
		}
	}

	/* ================= صفحه قفل ================= */

	function showLockScreen() {
		App.locked = true;
		closeDrawer();
		document.body.classList.add('lock-screen');

		var app = document.getElementById('app');
		var boot = document.getElementById('boot');
		var site = API.site || {};
		var lock = Store.lock();

		hideBoot();

		app.hidden = false;

		var blocked = Lock.blockedUntil();

		if (blocked > 0) {
			app.innerHTML = '<div class="auth-wrap"><div class="lock-body"><div class="lock-head">' +
				'<div class="lock-avatar">' + Icons.svg('clock', 30) + '</div><h2>کمی صبر کنید</h2>' +
				'<p class="lock-sub" data-wait></p></div></div></div>';

			var waitNode = app.querySelector('[data-wait]');

			var tick = function () {
				var left = Lock.blockedUntil();

				if (left <= 0) {
					showLockScreen();
					return;
				}

				waitNode.textContent = 'تا ' + UI.num(Math.ceil(left / 1000)) + ' ثانیه دیگر دوباره تلاش کنید.';
				setTimeout(tick, 500);
			};

			tick();
			return;
		}

		var bioReady = lock.type === 'bio' && (lock.native || !!Lock.hasNativeBridge() || !!lock.credId);
		var host = document.createElement('div');
		host.className = 'auth-wrap';
		app.innerHTML = '';
		app.appendChild(host);

		function unlocked() {
			Lock.resetFailures();
			App.locked = false;
			App.bioPrompted = false;

			// کلاس صفحه قفل تا آماده‌شدن صفحهٔ اصلی می‌ماند تا کارت هنگام
			// وارده‌شدن باریک نشود.
			Promise.resolve(enterApp()).catch(function () {}).then(function () {
				document.body.classList.remove('lock-screen');
			});
		}

		function wrong(entered) {
			var state = Lock.registerFailure();
			var expected = Store.lock().len || 0;

			if (state.delay) {
				UI.toast('تلاش‌های ناموفق زیاد شد؛ ' + UI.num(state.delay) + ' ثانیه صبر کنید.', 'err');
				setTimeout(showLockScreen, 50);
			} else if (expected && entered !== expected) {
				UI.toast('رمز شما ' + UI.num(expected) + ' رقم است؛ ' + UI.num(entered) + ' رقم وارد کردید.', 'err');
			}

			return false;
		}

		function forgot() {
			UI.confirm(
				'اگر قفل را فراموش کرده‌اید، باید با یک کد اتصال تازه از پیشخوان سایت دوباره وصل شوید. ادامه می‌دهید؟',
				function () {
					Store.clearLock();
					document.body.classList.remove('lock-screen');
					if (API.site) {
						Store.removeSite(API.site.id);
						API.site = Store.active();
					}
					App.locked = false;
					renderConnect('برای بازیابی دسترسی، کد اتصال تازه بسازید.');
				},
				'شروع دوباره'
			);
		}

		var extra =
			'<div class="lock-foot">' +
			'<button class="btn btn-ghost btn-sm" data-forgot>رمز را فراموش کرده‌ام</button>' +
			'</div>';

		if (lock.type === 'pattern') {
			Lock.renderPattern(host, {
				title: 'الگو را بکشید',
				subtitle: site.name || '',
				icon: 'grid',
				extra: extra,
				onSubmit: function (seq) {
					return Lock.checkPattern(lockedLock(), seq).then(function (ok) {
						if (ok) {
							unlocked();
							return true;
						}
						return wrong();
					});
				}
			});
		} else {
			Lock.renderPinPad(host, {
				title: bioReady ? 'رمز یا اثر انگشت' : 'رمز را وارد کنید',
				subtitle: site.name || '',
				length: lock.len || 4,
				icon: bioReady ? 'fingerprint' : 'lock',
				bio: bioReady,
				extra: extra,
				onBio: bioReady ? runBio : null,
				onSubmit: function (pin) {
					return Lock.checkPin(lockedLock(), pin).then(function (ok) {
						if (ok) {
							unlocked();
							return true;
						}
						return wrong(pin.length);
					}).catch(function (error) {
						UI.toast('بررسی رمز ممکن نشد: ' + error.message, 'err');
						return false;
					});
				}
			});
		}

		var forgotButton = host.querySelector('[data-forgot]');

		if (forgotButton) {
			forgotButton.addEventListener('click', forgot);
		}

		var bioAttempts = 0;
		var bioBusy = false;

		if (bioReady) {
			// یک بار خودکار پیشنهاد می‌شود؛ نه در هر بار رندر.
			if (!App.bioPrompted) {
				App.bioPrompted = true;
				setTimeout(runBio, 450);
			} else {
				Lock.showNotice('برای ورود دکمه اثر انگشت را بزنید.', '');
			}
		}

		async function runBio() {
			if (bioBusy) {
				return;
			}

			bioBusy = true;
			bioAttempts += 1;

			Lock.showNotice('در انتظار تأیید اثر انگشت…', '');

			try {
				var ok = await Lock.verifyBio(lockedLock());

				if (ok) {
					Lock.clearNotice();
					unlocked();
					return;
				}

				Lock.showNotice('تأیید انجام نشد. دوباره تلاش کنید یا رمز را بزنید.', 'err');
			} catch (error) {
				var reason = (error && error.message) ? String(error.message) : '';

				// پیام خود سیستم‌عامل را نشان می‌دهیم، نه یک جمله کلی.
				Lock.showNotice(
					reason && reason !== 'لغو شد.'
						? 'اثر انگشت انجام نشد: ' + reason + ' — می‌توانید رمز را وارد کنید.'
						: 'اثر انگشت لغو شد. رمز را وارد کنید یا دوباره تلاش کنید.',
					'err'
				);

				// بعد از چند خطای پشت‌سرهم، دکمه اثر انگشت را کنار می‌گذاریم
				// تا کاربر گیر نکند و مستقیم رمز بزند.
				if (bioAttempts >= 3) {
					var bioBtn = host.querySelector('[data-bio]');

					if (bioBtn) {
						bioBtn.hidden = true;
					}
				}
			} finally {
				bioBusy = false;
			}
		}
	}

	function lockedLock() {
		return Store.lock();
	}

	/* ================= تنظیم قفل ================= */

	function renderLockSetup(options) {
		options = options || {};

		var app = document.getElementById('app');
		var boot = document.getElementById('boot');
		var site = API.site || {};

		hideBoot();

		document.body.classList.remove('lock-screen');
		App.bioPrompted = false;

		app.hidden = false;
		app.innerHTML = '';

		var host = document.createElement('div');
		host.className = 'auth-wrap';

		var step = 'choose';
		var removeBack = null;

		// برگشت (دکمه اپ و دکمه گوشی) اول یک مرحله عقب می‌رود و اگر در
		// مرحله اول بودیم، از تنظیم قفل بیرون می‌آید؛ برنامه بسته نمی‌شود.
		if (App.pushBackHandler) {
			removeBack = App.pushBackHandler(function () {
				if (step === 'choose') {
					finish();
					return true;
				}

				paintChoose();
				return true;
			});
		}

		function paintChoose() {
			step = 'choose';

			host.innerHTML =
				'<div class="lock-body">' +
				(!options.firstRun
					? '<button class="btn btn-sm btn-ghost lock-back" data-lock-back>' + Icons.svg('back', 15) + ' بازگشت</button>'
					: '') +
				'<div class="lock-head">' +
				'<div class="lock-avatar">' + Icons.svg('lock', 30) + '</div>' +
				'<h2>' + (options.firstRun ? 'یک قفل برای اپ بگذارید' : 'قفل اپ') + '</h2>' +
				'<p class="lock-sub">' + UI.esc(site.name || '') + ' — هر بار باز کردن اپ از شما رمز می‌خواهد.</p>' +
				'</div>' +

				'<div class="lock-options">' +
				'<button class="lock-option" data-type="pin"><span class="lo-icon">' + Icons.svg('grid', 20) + '</span><span class="lo-text"><strong>پین عددی</strong><em>۴ تا ۶ رقم؛ ساده و سریع</em></span><span class="lo-arrow">' + Icons.svg('back', 18) + '</span></button>' +
				'<button class="lock-option" data-type="pattern"><span class="lo-icon">' + Icons.svg('star', 20) + '</span><span class="lo-text"><strong>الگوی ۹ نقطه‌ای</strong><em>بدون نگاه‌کردن هم می‌شود کشید</em></span><span class="lo-arrow">' + Icons.svg('back', 18) + '</span></button>' +
				'<button class="lock-option" data-type="bio" hidden><span class="lo-icon">' + Icons.svg('shield', 20) + '</span><span class="lo-text"><strong>اثر انگشت / چهره</strong><em>با پین پشتیبان برای مواقع لازم</em></span><span class="lo-arrow">' + Icons.svg('back', 18) + '</span></button>' +
				'</div>' +

				'<p class="tiny muted lock-note">این رمز فقط برای باز کردن همین برنامه است و ربطی به رمز وردپرس ندارد.</p>' +

				(options.firstRun
					? '<button class="btn btn-ghost btn-block" data-skip style="margin-top:14px">فعلاً بدون قفل</button>'
					: '<button class="btn btn-block" data-cancel style="margin-top:14px">انصراف</button>') +
				'</div>';

			host.querySelectorAll('[data-type]').forEach(function (button) {
				button.addEventListener('click', function () {
					var type = button.getAttribute('data-type');

					if (type === 'pin') {
						paintPin();
					} else if (type === 'pattern') {
						paintPattern();
					} else {
						paintBio();
					}
				});
			});

			var skip = host.querySelector('[data-skip]');
			if (skip) {
				skip.addEventListener('click', function () {
					Store.clearLock();
					finish();
				});
			}

			var cancel = host.querySelector('[data-cancel]');
			if (cancel) {
				cancel.addEventListener('click', function () {
					finish();
				});
			}

			var backTop = host.querySelector('[data-lock-back]');
			if (backTop) {
				backTop.addEventListener('click', finish);
			}
		}

		function finish() {
			if (removeBack) {
				removeBack();
				removeBack = null;
			}

			if (options.onDone) {
				options.onDone();
			} else {
				enterApp();
			}
		}

		function paintPin() {
			// انتخاب طول پین: ۴ رقم سریع‌تر، ۶ رقم امن‌تر.
			host.innerHTML =
				'<div class="lock-body">' +
				'<div class="lock-head">' +
				'<div class="lock-avatar">' + Icons.svg('grid', 30) + '</div>' +
				'<h2>طول پین را انتخاب کنید</h2>' +
				'<p class="lock-sub">هر بار باز کردن اپ همین تعداد رقم می‌خواهید.</p>' +
				'</div>' +
				'<div class="lock-options">' +
				'<button class="lock-option" data-len="4"><span class="lo-icon">4</span><span class="lo-text"><strong>۴ رقمی</strong><em>سریع‌تر، برای گوشی شخصی</em></span><span class="lo-arrow">' + Icons.svg('back', 18) + '</span></button>' +
				'<button class="lock-option" data-len="6"><span class="lo-icon">6</span><span class="lo-text"><strong>۶ رقمی</strong><em>امن‌تر، پیشنهادی</em></span><span class="lo-arrow">' + Icons.svg('back', 18) + '</span></button>' +
				'</div>' +
				'<button class="btn btn-ghost btn-block" data-back style="margin-top:14px">بازگشت</button>' +
				'</div>';

			host.querySelectorAll('[data-len]').forEach(function (button) {
				button.addEventListener('click', function () {
					startPin(Number(button.getAttribute('data-len')));
				});
			});

			host.querySelector('[data-back]').addEventListener('click', paintChoose);
		}

		function startPin(length) {
			var first = '';

			Lock.renderPinPad(host, {
				title: 'پین جدید را وارد کنید',
				subtitle: length + ' رقم، بعد «تأیید» را بزنید',
				length: length,
				min: length,
				confirm: true,
				icon: 'pin',
				onSubmit: function (value) {
					first = value;

					setTimeout(function () {
						Lock.renderPinPad(host, {
							title: 'پین را دوباره وارد کنید',
							subtitle: 'برای اطمینان',
							length: length,
							min: length,
							icon: 'pin',
							wrongMessage: 'تکرار پین مطابقت ندارد',
							onSubmit: async function (second) {
								if (second !== first) {
									return false;
								}

								var lock = await Lock.makePin(first);
								Store.setLock(lock);
								UI.toast('قفل پین فعال شد', 'ok');
								finish();
								return true;
							}
						});
					}, 200);

					return true;
				}
			});
		}

		function paintPattern() {
			var first = null;

			Lock.renderPattern(host, {
				title: 'الگوی جدید را بکشید',
				subtitle: 'حداقل ۴ نقطه',
				onSubmit: function (seq) {
					first = seq.slice();

					setTimeout(function () {
						Lock.renderPattern(host, {
							title: 'الگو را دوباره بکشید',
							subtitle: 'برای اطمینان',
							wrongMessage: 'الگو مطابقت ندارد',
							onSubmit: async function (second) {
								if (second.join('') !== first.join('')) {
									return false;
								}

								var lock = await Lock.makePattern(first);
								Store.setLock(lock);
								UI.toast('قفل الگو فعال شد', 'ok');
								finish();
								return true;
							}
						});
					}, 200);

					return true;
				}
			});
		}

		function paintBio() {
			Lock.renderPinPad(host, {
				title: 'پین پشتیبان بگیرید',
				subtitle: 'اگر اثر انگشت یا چهره کار نکرد، با این وارد می‌شوید',
				length: 6,
				min: 4,
				confirm: true,
				icon: 'pin',
				onSubmit: async function (pin) {
					var useNative = Lock.hasNativeBridge();
					var lock;

					try {
						if (useNative) {
							// در اپ اندروید، تأیید با اثر انگشت خود سیستم انجام می‌شود.
							lock = await Lock.makeBio(pin, true);
						} else {
							var credId = await Lock.registerBio();
							lock = await Lock.makeBio(pin, false);
							lock.credId = credId;
						}

						Store.setLock(lock);
						UI.toast('قفل اثر انگشت فعال شد', 'ok');
						finish();
						return true;
					} catch (error) {
						// اگر بیومتریک ممکن نشد، پین به‌تنهایی ذخیره می‌شود.
						var fallback = await Lock.makePin(pin);
						Store.setLock(fallback);
						UI.toast('اثر انگشت ثبت نشد؛ پین فعال شد.', 'err');
						finish();
						return true;
					}
				}
			});
		}

		paintChoose();

		Lock.bioSupported().then(function (supported) {
			var bioButton = host.querySelector('[data-type="bio"]');
			if (bioButton && supported) {
				bioButton.hidden = false;
			}
		});

		app.appendChild(host);
	}

	App.openLockSettings = renderLockSetup;

	/* ================= ورود به اپ ================= */

	async function enterApp() {
		var boot = document.getElementById('boot');
		var app = document.getElementById('app');

		hideBoot();

		app.hidden = false;

		App.syncOrigin();

		try {
			App.session = await API.get('/me');
		} catch (error) {
			if (error.status === 401) {
				handleLost(error);
				return;
			}

			app.innerHTML =
				'<div class="auth-wrap">' +
				'<div class="auth-logo">🛡</div>' +
				'<h1 class="auth-title">سایت در دسترس نیست</h1>' +
				'<p class="auth-sub">' + UI.esc(error.message) + '</p>' +
				'<button class="btn btn-primary btn-block" id="retry">تلاش دوباره</button>' +
				'<button class="btn btn-block btn-ghost" id="other" style="margin-top:8px">سایت دیگر / اتصال دوباره</button>' +
				'</div>';

			app.querySelector('#retry').addEventListener('click', function () {
				location.reload();
			});

			app.querySelector('#other').addEventListener('click', function () {
				renderConnect();
			});

			return;
		}

		await render();
		startPolling();
	}

	/* ---------- داشبورد ---------- */

	var iconByType = {
		order_new: 'cart',
		order_status: 'box',
		comment_new: 'comment',
		user_new: 'users',
		update_available: 'download',
		login_fail: 'lock',
		ssl_expiring: 'shield',
		disk_low: 'cloud'
	};

	App.register('dashboard', async function () {
		// کش کوتاه‌مدت: برگشت به خانه فوراً باز می‌شود و درخواست تکراری
		// نمی‌فرستد. دکمه بروزرسانی و ورود دوباره به اپ آن را تازه می‌کند.
		var cached = App.lastDash;
		var data;

		if (cached && Date.now() - cached.at < 45000) {
			data = cached.data;
		} else {
			data = await API.get('/dashboard');
			App.lastDash = { at: Date.now(), data: data };
		}

		App.dashboard = data;
		App.session = data.session;

		var site = data.session.site;

		// شمارش‌ها از پاسخ /stats می‌آید؛ اگر نبود از نشست.
		// (نسخه‌های قبلی کلیدهای آمار را نداشتند و همه صفر می‌شدند.)
		var counts = data.stats || data.session.counts || {};
		var visits = data.visits || null;
		var woo = data.woo;
		var health = data.health;
		var user = data.session.user || {};
		var symbol = (woo && woo.symbol) || '';
		var html = '';

		/* ---------- هدر خوش‌آمد ---------- */
		var hour = new Date().getHours();
		var greeting = hour < 12 ? 'صبح بخیر' : (hour < 18 ? 'ظهر بخیر' : 'شب بخیر');

		html += '<section class="dash-hero">' +
			'<div class="dash-hero-main">' +
			'<div class="dash-hello">' + UI.esc(greeting) + '، ' + UI.esc((user.name || '').split(' ')[0] || 'مدیر') + '</div>' +
			'<div class="dash-site">' + UI.esc(site.name || '') + '</div>' +
			'<div class="dash-sub">' + Icons.svg('globe', 13) + ' <span dir="ltr">' + UI.esc((site.url || '').replace(/^https?:\/\//, '').replace(/\/$/, '')) + '</span>' +
			'<span class="dot-sep"></span>' + Icons.svg('pulse', 13) + ' وردپرس ' + UI.esc(site.wp_version || '') + '</div>' +
			((Number(counts.comments_pending) || Number(counts.orders_pending) || Number(counts.updates))
				? '<div class="dash-badges">' +
					(Number(counts.comments_pending) ? '<span class="dash-badge">' + UI.num(counts.comments_pending) + ' دیدگاه در انتظار</span>' : '') +
					(Number(counts.orders_pending) ? '<span class="dash-badge">' + UI.num(counts.orders_pending) + ' سفارش در انتظار</span>' : '') +
					(Number(counts.updates) ? '<span class="dash-badge">' + UI.num(counts.updates) + ' بروزرسانی</span>' : '') +
					'</div>'
				: '') +
			'</div>' +
			'<button class="dash-new" data-nav="content/new" aria-label="نوشته جدید">' + Icons.svg('plus', 22) + '</button>' +
			'</section>' +

			// جست‌وجوی سراسری در نوشته، رسانه، کاربر و محصول.
			'<button class="dash-search" data-nav="search">' +
			Icons.svg('search', 17) + '<span>جست‌وجو در نوشته‌ها، رسانه، کاربران…</span></button>';

		// کارت برجستهٔ ارسال و انتشار روی صفحه خانه.
		if (App.module('resanyar')) {
			html += '<button class="dash-feature" data-nav="resanyar">' +
				'<span class="dash-feature-ico">' + Icons.svg('send', 22) + '</span>' +
				'<span class="dash-feature-body"><strong>ارسال و انتشار</strong>' +
				'<em>ارسال نوشته به پیام‌رسان‌ها و شبکه‌ها؛ پلتفرم‌ها، قالب پیام، ربات و آمار</em></span>' +
				'<span class="dash-feature-go">' + Icons.svg('back', 18) + '</span>' +
				'</button>';
		}

		// ورود یک‌کلیکی به پیشخوان وردپرس؛ بدون نام کاربری و رمز وردپرس.
		html += '<div class="quick-actions">' +
			'<button class="quick-action" data-open-admin>' + Icons.svg('globe', 18) + '<span>پیشخوان وردپرس</span></button>' +
			'<button class="quick-action" data-nav="content/new">' + Icons.svg('pen', 18) + '<span>نوشته جدید</span></button>' +
			'<button class="quick-action" data-nav="media">' + Icons.svg('image', 18) + '<span>رسانه</span></button>' +
			'</div>';

		/* ---------- هشدارها ---------- */
		if (counts.notifications_unread) {
			html += '<div class="notice">' + Icons.svg('bell', 16) + ' ' + UI.num(counts.notifications_unread) + ' اعلان خوانده‌نشده دارید.</div>';
		}

		if (data.session.license && data.session.license.demo) {
			html += '<div class="notice">حالت نمایشی فعال است؛ محدودیت لایسنس اعمال نمی‌شود.</div>';
		} else if (data.session.license && data.session.license.blocking) {
			html += '<div class="notice warn">لایسنس معتبر نیست: فقط مشاهده فعال است.</div>';
		}

		/* ---------- آمار سایت ---------- */
		var stats = [
			{ label: 'نوشته', value: counts.posts || 0, icon: 'pen', nav: 'content' },
			{ label: 'برگه', value: counts.pages || 0, icon: 'file', nav: 'content?type=page' },
			{ label: 'دیدگاه', value: counts.comments || 0, icon: 'comment', nav: 'comments' },
			{ label: 'رسانه', value: counts.media || 0, icon: 'image', nav: 'media' }
		];

		if (typeof counts.products !== 'undefined' && Number(counts.products) > 0) {
			stats.push({ label: 'محصول', value: counts.products || 0, icon: 'box', nav: 'products' });
		}

		// انواع سفارشی محتوا (فیلم، سریال، خبر، صفحه فرود، وبلاگ، …) هم شمرده می‌شوند
		// و هرکدام فهرست مخصوص خودش را باز می‌کند.
		var customTypes = [];

		(Array.isArray(counts.post_types) ? counts.post_types : []).forEach(function (type) {
			if (!type || !type.slug) {
				return;
			}

			customTypes.push(type);

			if (Number(type.count) > 0) {
				stats.push({
					label: type.name,
					value: type.count,
					icon: 'video',
					nav: 'content?type=' + encodeURIComponent(type.slug)
				});
			}
		});

		stats.push({ label: 'کاربر', value: counts.users || 0, icon: 'users', nav: 'users' });

		html += '<section class="stat-grid">' + stats.map(function (item) {
			return '<button class="stat-card" data-nav="' + item.nav + '">' +
				'<span class="stat-icon">' + Icons.svg(item.icon, 20) + '</span>' +
				'<span class="stat-value">' + UI.num(item.value) + '</span>' +
				'<span class="stat-label">' + UI.esc(item.label) + '</span>' +
				'</button>';
		}).join('') + '</section>';

		/* ---------- همه بخش‌های سایت ---------- */
		var sections = [
			{ path: 'content', icon: 'pen', label: 'نوشته‌ها' },
			{ path: 'content?type=page', icon: 'file', label: 'برگه‌ها' },
			{ path: 'media', icon: 'image', label: 'رسانه' },
			{ path: 'terms', icon: 'tag', label: 'طبقه‌بندی‌ها' },
			{ path: 'comments', icon: 'comment', label: 'دیدگاه‌ها' },
			{ path: 'content?status=trash', icon: 'trash', label: 'زباله‌دان' },
			{ path: 'users', icon: 'users', label: 'کاربران' },
			{ path: 'plugins', icon: 'puzzle', label: 'افزونه‌ها' },
			{ path: 'site', icon: 'globe', label: 'سایت و قالب' },
			{ path: 'themes', icon: 'image', label: 'قالب‌ها' },
			{ path: 'menus', icon: 'list', label: 'منوها' },
			{ path: 'widgets', icon: 'grid', label: 'ویجت‌ها' },
			{ path: 'site-settings', icon: 'gear', label: 'تنظیمات سایت' },
			{ path: 'logs', icon: 'file', label: 'لاگ خطا' },
			{ path: 'health', icon: 'pulse', label: 'سلامت و امنیت' }
		];

		if (typeof counts.products !== 'undefined') {
			sections.splice(2, 0, { path: 'products', icon: 'box', label: 'محصولات' });
			sections.splice(3, 0, { path: 'orders', icon: 'cart', label: 'سفارش‌ها' });
		}

		// انواع سفارشی محتوا (وبلاگ، صفحه فرود، فیلم، خبر و…) هرکدام کاشی جدا دارند.
		customTypes.forEach(function (type) {
			sections.push({
				path: 'content?type=' + encodeURIComponent(type.slug),
				icon: 'file',
				label: type.name
			});
		});

		html += '<details class="card fold-card">' +
			'<summary class="fold-head"><span class="fold-title">' + Icons.svg('grid', 17) + ' همه بخش‌ها' +
			'<span class="fold-count">' + UI.num(sections.length) + '</span></span>' +
			'<span class="fold-chev">' + Icons.svg('chevron', 18) + '</span></summary>' +
			'<div class="section-grid">' + sections.map(function (item) {
				return '<button class="section-tile" data-section="' + UI.esc(item.path) + '">' +
					'<span class="section-ico">' + Icons.svg(item.icon, 20) + '</span>' +
					'<span>' + UI.esc(item.label) + '</span>' +
					'</button>';
			}).join('') + '</div>' +
			'<div class="fold-foot"><button class="btn btn-sm btn-block btn-ghost" data-nav="more">' +
			Icons.svg('grid', 15) + ' دیدن همهٔ بخش‌ها در «بیشتر»</button></div>' +
			'</details>';

		/* ---------- آمار بازدید ---------- */
		if (visits && visits.available) {
			var todayVisits = Number(visits.today || 0);
			var yesterdayVisits = Number(visits.yesterday || 0);
			var vdelta = yesterdayVisits > 0 ? Math.round(((todayVisits - yesterdayVisits) / yesterdayVisits) * 100) : 0;
			var maxVisit = Math.max.apply(null, (visits.series || [0]).concat([1]));
			var sourceLabel = visits.source_label || '';

			html += '<div class="card visit-card">' +
				'<div class="card-title">' + Icons.svg('chart', 17) + ' بازدید سایت' +
				(sourceLabel ? '<span class="tiny muted" style="font-weight:500">' + UI.esc(sourceLabel) + '</span>' : '') +
				'</div>' +
				'<div class="visit-head">' +
				'<div class="visit-big"><span class="visit-num">' + UI.num(todayVisits) + '</span>' +
				'<span class="tiny muted">بازدید امروز</span></div>' +
				'<div class="visit-side">' +
				'<div class="tiny"><span class="muted">یکتای امروز: </span><strong>' + UI.num(visits.today_uniq || 0) + '</strong></div>' +
				'<div class="tiny"><span class="muted">۷ روز: </span><strong>' + UI.num(visits.week || 0) + '</strong></div>' +
				(Number(visits.total) > 0
					? '<div class="tiny"><span class="muted">کل: </span><strong>' + UI.num(visits.total) + '</strong></div>'
					: '') +
				'</div>' +
				'</div>' +
				(yesterdayVisits > 0
					? '<div class="visit-delta ' + (vdelta >= 0 ? 'up' : 'down') + '">' + (vdelta >= 0 ? '▲ ' : '▼ ') + UI.num(Math.abs(vdelta)) + '٪ نسبت به دیروز</div>'
					: '') +
				'<div class="visit-bars">' + (visits.series || []).map(function (value, index) {
					var height = Math.max(4, Math.round((Number(value) / maxVisit) * 100));
					return '<div class="visit-bar" title="' + UI.num(value) + '"><span style="height:' + height + '%"></span>' +
						'<em>' + UI.esc((visits.labels || [])[index] || '') + '</em></div>';
				}).join('') + '</div>' +
				(visits.empty
					? '<p class="tiny muted" style="margin-top:8px">افزونه ' + UI.esc(sourceLabel || 'آمار') + ' روی سایت هست ولی هنوز داده‌ای ثبت نکرده است. آمار از اولین بازدید بعد از نصب افزونه پر می‌شود.</p>'
					: (visits.source === 'internal'
						? '<p class="tiny muted" style="margin-top:8px">شمارنده داخلی سایت‌بان. برای اعداد دقیق‌تر، افزونه آمار (مثل WP Statistics) را روی سایت فعال کنید.</p>'
						: '<p class="tiny muted" style="margin-top:8px">اعداد مستقیم از جدول‌های ' + UI.esc(sourceLabel) + ' خوانده شده است.</p>')) +
				'</div>';
		} else {
			html += '<div class="card">' +
				'<div class="card-title">' + Icons.svg('chart', 17) + ' بازدید سایت</div>' +
				'<p class="small muted">هنوز آماری ثبت نشده است.</p>' +
				'<p class="tiny muted" style="margin-top:6px">شمارش از اولین بازدید صفحه‌های سایت شروع می‌شود. اگر افزونه آمار (WP Statistics، Koko، Slimstat) روی سایت فعال باشد، اعداد همان‌ها نمایش داده می‌شود.</p>' +
				'</div>';
		}

		/* ---------- کارهای امروز ---------- */
		var todos = [];

		if (Number(counts.orders_pending) > 0) {
			todos.push({
				icon: 'cart',
				title: UI.num(counts.orders_pending) + ' سفارش در انتظار',
				sub: 'وضعیت سفارش‌ها را بررسی کنید',
				nav: 'orders'
			});
		}

		if (Number(counts.comments_pending) > 0) {
			todos.push({
				icon: 'comment',
				title: UI.num(counts.comments_pending) + ' دیدگاه در انتظار تأیید',
				sub: 'تأیید یا اسپم کنید',
				nav: 'comments'
			});
		}

		if (Number(counts.updates) > 0) {
			todos.push({
				icon: 'bolt',
				title: UI.num(counts.updates) + ' بروزرسانی آماده',
				sub: 'افزونه، قالب یا هسته وردپرس',
				nav: 'health'
			});
		}

		if (counts.drafts) {
			todos.push({
				icon: 'file',
				title: UI.num(counts.drafts) + ' پیش‌نویس نیمه‌کاره',
				sub: 'ادامه بدهید و منتشر کنید',
				nav: 'content'
			});
		}

		if (todos.length) {
			html += '<div class="card">' +
				'<div class="card-title">' + Icons.svg('bolt', 17) + ' کارهای امروز</div>' +
				'<div class="todo-list">' + todos.map(function (item) {
					return '<button class="todo" data-nav="' + item.nav + '">' +
						'<span class="todo-icon">' + Icons.svg(item.icon, 18) + '</span>' +
						'<span class="todo-body"><strong>' + item.title + '</strong><span class="tiny muted">' + item.sub + '</span></span>' +
						'<span class="todo-arrow">' + Icons.svg('back', 16) + '</span>' +
						'</button>';
				}).join('') + '</div></div>';
		}

		/* ---------- ووکامرس ---------- */
		if (woo) {
			var today = Number(woo.revenue.today || 0);
			var yesterday = Number(woo.revenue.yesterday || 0);
			var delta = yesterday > 0 ? Math.round(((today - yesterday) / yesterday) * 100) : 0;

			html += '<div class="card">' +
				'<div class="card-title">فروش امروز<span class="link" data-nav="orders">همه سفارش‌ها</span></div>' +
				'<div class="metric-grid">' +
				'<div class="metric ' + (delta >= 0 ? 'up' : 'down') + '">' +
				'<span class="label">درآمد امروز</span>' +
				'<div class="value">' + UI.money(today, symbol) + '</div>' +
				'<span class="sub">' + (delta === 0 ? 'بدون تغییر' : (delta > 0 ? '▲ ' : '▼ ') + UI.num(Math.abs(delta)) + '٪ نسبت به دیروز') + '</span>' +
				'</div>' +
				'<div class="metric">' +
				'<span class="label">سفارش امروز</span>' +
				'<div class="value">' + UI.num(woo.orders.today || 0) + '</div>' +
				'<span class="sub">' + UI.num(woo.pending || 0) + ' سفارش در انتظار</span>' +
				'</div>' +
				'</div>' +
				chart(woo.chart) +
				'</div>';

			if (woo.low_stock && woo.low_stock.length) {
				html += '<div class="card">' +
					'<div class="card-title">' + Icons.svg('box', 17) + ' موجودی رو به اتمام</div>' +
					'<div class="stack">' +
					woo.low_stock.map(function (item) {
						return '<div class="row-between small"><span>' + UI.esc(UI.trim(item.name, 42)) + '</span><span class="pill warn">' + UI.num(item.stock) + ' عدد</span></div>';
					}).join('') +
					'</div></div>';
			}
		}

		/* ---------- سلامت ---------- */
		if (health) {
			html += '<div class="card">' +
				'<div class="row" style="gap:16px">' +
				'<div class="score-ring" style="--score:' + Number(health.score || 0) + '"><span>' + UI.num(health.score || 0) + '</span></div>' +
				'<div style="flex:1">' +
				'<div style="font-weight:700;margin-bottom:4px">سلامت سایت</div>' +
				'<div class="tiny muted">وردپرس ' + UI.esc(health.core.version) + ' • PHP ' + UI.esc(health.php.version) + '</div>' +
				'<div class="row" style="gap:6px;margin-top:8px;flex-wrap:wrap">' +
				'<span class="pill ' + (health.updates.plugins + health.updates.themes + health.updates.core ? 'warn' : 'ok') + '">' + (health.updates.plugins + health.updates.themes + health.updates.core ? UI.num(health.updates.plugins + health.updates.themes + health.updates.core) + ' بروزرسانی' : 'همه‌چیز بروز') + '</span>' +
				'<span class="pill ' + (health.ssl.enabled ? 'ok' : 'danger') + '">' + (health.ssl.enabled ? 'SSL فعال' : 'بدون SSL') + '</span>' +
				(health.disk.percent !== null ? '<span class="pill ' + (health.disk.percent < 15 ? 'warn' : '') + '">فضا ' + UI.num(health.disk.percent) + '٪</span>' : '') +
				'</div>' +
				'</div>' +
				'</div>' +
				'<button class="btn btn-sm btn-block" data-nav="health" style="margin-top:12px">مشاهده جزئیات سلامت</button>' +
				'</div>';
		}

		/* ---------- رویدادها ---------- */
		var notifications = data.notifications || [];

		html += '<div class="card">' +
			'<div class="card-title">' + Icons.svg('clock', 17) + ' رویدادهای اخیر</div>';

		if (!notifications.length) {
			html += '<div class="empty small">فعلاً رویدادی ثبت نشده است.</div>';
		} else {
			html += '<div class="timeline">' + notifications.map(function (item) {
				return '<div class="timeline-item">' +
					'<div class="small timeline-title"><span class="timeline-ico">' + Icons.svg(iconByType[item.type] || 'pulse', 15) + '</span>' + UI.esc(item.title) + '</div>' +
					(item.body ? '<div class="tiny muted">' + UI.esc(UI.trim(item.body, 90)) + '</div>' : '') +
					'<div class="tiny muted">' + UI.relative(item.date) + '</div>' +
					'</div>';
			}).join('') + '</div>';
		}

		html += '</div>';

		/* ---------- آخرین محتوا ---------- */
		var recent = (data.content && data.content.recent) || [];

		if (recent.length) {
			html += '<div class="card">' +
				'<div class="card-title">آخرین تغییرات محتوا<span class="link" data-nav="content">همه</span></div>' +
				'<div class="stack">' + recent.map(function (post) {
					return '<div class="row-between small" data-nav="content/' + post.id + '" style="cursor:pointer">' +
						'<span>' + UI.esc(UI.trim(post.title, 40)) + '</span>' +
						UI.statusPill(post.status) +
						'</div>';
				}).join('') + '</div></div>';
		}

		html += '<p class="tiny muted" style="text-align:center;padding:8px 0 20px">' + UI.esc(site.name) + ' • نسخه اپ ' + UI.esc(site.plugin_version) + '</p>';

		return {
			html: html,
			title: 'خانه',
			mount: function (root) {
				root.addEventListener('click', function (event) {
					var admin = event.target.closest('[data-open-admin]');

					if (admin) {
						App.openWpAdmin(admin);
						return;
					}

					var section = event.target.closest('[data-section]');
					if (section) {
						App.go(section.getAttribute('data-section'));
						return;
					}

					var nav = event.target.closest('[data-nav]');
					if (nav) {
						App.go(nav.getAttribute('data-nav'));
					}
				});
			}
		};
	});

	function chart(items) {
		if (!items || !items.length) {
			return '';
		}

		var max = Math.max.apply(null, items.map(function (item) {
			return Number(item.total || 0);
		}));

		if (max <= 0) {
			return '';
		}

		return '<div class="chart-wrap"><div class="chart">' + items.map(function (item) {
			var height = Math.max(4, Math.round((Number(item.total || 0) / max) * 80));
			return '<div class="bar" style="height:' + height + 'px" title="' + UI.esc(item.label) + '">' +
				'<span>' + UI.esc(item.label) + '</span></div>';
		}).join('') + '</div></div>';
	}

	/* ---------- اعلان‌ها ---------- */

	function openNotifications() {
		API.get('/notifications', { per_page: 30 }).then(function (data) {
			var items = data.items || [];

			UI.sheet({
				title: 'اعلان‌ها',
				html: items.length
					? '<div class="timeline">' + items.map(function (item) {
						return '<div class="timeline-item">' +
							'<div class="small timeline-title"><span class="timeline-ico">' + Icons.svg(iconByType[item.type] || 'pulse', 15) + '</span>' + UI.esc(item.title) + '</div>' +
							(item.body ? '<div class="tiny muted">' + UI.esc(item.body) + '</div>' : '') +
							'<div class="tiny muted">' + UI.relative(item.date) + '</div>' +
							'</div>';
					}).join('') + '</div>' +
					'<button class="btn btn-block" id="mark-all" style="margin-top:10px">همه را خوانده‌شده کن</button>'
					: UI.empty('🔔', 'اعلانی ندارید.'),
				onMount: function (root, close) {
					var markAll = root.querySelector('#mark-all');

					if (!markAll) {
						return;
					}

					markAll.addEventListener('click', async function () {
						try {
							await API.post('/notifications/read', { all: true });
							App.session = null;
							close();
							UI.toast('همه اعلان‌ها خوانده شد', 'ok');
							render();
						} catch (error) {
							UI.toast(error.message, 'err');
						}
					});
				}
			});

			if (data.unread) {
				API.post('/notifications/read', { all: true }).catch(function () {});
			}
		}).catch(function (error) {
			UI.toast(error.message, 'err');
		});
	}

	/* ---------- پایش دوره‌ای ---------- */

	function startPolling() {
		if (App.pollTimer) {
			clearInterval(App.pollTimer);
		}

		App.pollTimer = setInterval(async function () {
			if (document.hidden || !API.site || App.locked) {
				return;
			}

			try {
				var query = App.lastNotificationId ? { since_id: App.lastNotificationId } : { per_page: 1 };
				var data = await API.get('/notifications', query);
				var items = data.items || [];

				if (items.length) {
					var latest = items[0];

					if (App.lastNotificationId && latest.id > App.lastNotificationId) {
						UI.toast(latest.title, latest.type === 'order_new' ? 'ok' : '');
					}

					App.lastNotificationId = Math.max(App.lastNotificationId || 0, latest.id);
				}

				if (data.unread !== undefined && App.session && App.session.counts) {
					var previous = App.session.counts.notifications_unread;
					App.session.counts.notifications_unread = data.unread;

					if (previous !== data.unread) {
						updateBadges();
					}
				}
			} catch (error) {
				/* شبکه قطع است */
			}
		}, 25000);
	}

	function updateBadges() {
		var dot = document.querySelector('[data-action="notifications"] .badge-dot');
		var unread = Number((App.session && App.session.counts && App.session.counts.notifications_unread) || 0);

		if (!dot && unread > 0) {
			render();
			return;
		}

		if (dot) {
			if (unread > 0) {
				dot.textContent = unread > 9 ? '9+' : UI.num(unread);
			} else {
				dot.remove();
			}
		}
	}

	/* ---------- بستن خودکار ---------- */

	function timeoutMs() {
		var seconds = Store.lockTimeout();

		if (seconds < 0) {
			return Infinity;
		}

		return seconds * 1000;
	}

	document.addEventListener('visibilitychange', function () {
		if (!Store.hasLock() || !API.site) {
			return;
		}

		if (document.hidden) {
			App.hideAt = Date.now();
			return;
		}

		if (App.hideAt && Date.now() - App.hideAt >= timeoutMs()) {
			showLockScreen();
		}

		App.hideAt = 0;
	});

	/* ---------- رویدادهای عمومی ---------- */

	document.addEventListener('click', function (event) {
		var action = event.target.closest('[data-action]');

		if (!action) {
			return;
		}

		var name = action.getAttribute('data-action');

		if (name === 'refresh') {
			App.refresh();
		} else if (name === 'drawer') {
			openDrawer();
		} else if (name === 'back') {
			App.back();
		} else if (name === 'notifications') {
			openNotifications();
		} else if (name === 'lock') {
			showLockScreen();
		}
	});

	window.addEventListener('hashchange', function () {
		if (!App.locked) {
			render();
		}
	});

	window.addEventListener('online', function () {
		UI.toast('اتصال برقرار شد', 'ok');
		if (!App.locked) {
			App.refresh();
		}
	});

	window.addEventListener('offline', function () {
		UI.toast('اتصال قطع شد', 'err');
	});

	window.addEventListener('beforeinstallprompt', function (event) {
		event.preventDefault();
		App.installPrompt = event;
	});

	/* ---------- شروع ---------- */

	App.lockNow = showLockScreen;
	App.showConnect = renderConnect;
	App.lockSetup = renderLockSetup;

	/**
	 * ثبت سرویس‌ورکر برای نصب کامل PWA.
	 * داخل اپ اندروید لازم نیست.
	 */
	function registerWorker() {
		if (!('serviceWorker' in navigator) || /SitebanApp/i.test(navigator.userAgent)) {
			return;
		}

		var url = 'sw.js';

		// روی مسیرهای تودرتو، مسیر نسبی را دقیق نگه می‌داریم.
		try {
			url = new URL('sw.js', location.href.replace(/#.*$/, '')).toString();
		} catch (error) {
			url = 'sw.js';
		}

		navigator.serviceWorker.register(url, { scope: './' }).catch(function () {
			/* بدون سرویس‌ورکر هم اپ کار می‌کند */
		});
	}

	function boot() {
		API.onUnauthorized = function (error) {
			handleLost(error);
		};

		registerWorker();

		Store.load();

		App.applyTheme(Store.theme());

		var site = Store.active();

		if (!site) {
			renderConnect();
			return;
		}

		// مسیر و روش احراز هویتی که بار قبل جواب داده، مستقیم استفاده شود.
		API.router = site.router || 'pretty';

		API.useSite(site.id);

		if (Store.hasLock()) {
			showLockScreen();
			return;
		}

		enterApp();
	}

	/**
	 * اگر راه‌اندازی اپ شکست خورد، صفحه شروع نباید روی صفحه بماند.
	 * @param {string} message پیام.
	 */
	function showFatal(message) {
		var app = document.getElementById('app');

		hideBoot();

		if (!app) {
			return;
		}

		app.hidden = false;
		app.innerHTML =
			'<div class="auth-wrap">' +
			'<div class="auth-logo">⚠️</div>' +
			'<h1 class="auth-title">اپ اجرا نشد</h1>' +
			'<p class="auth-sub">' + UI.esc(message || 'خطای نامشخص') + '</p>' +
			'<button class="btn btn-primary btn-block" id="fatal-retry">تلاش دوباره</button>' +
			'</div>';

		var retry = document.getElementById('fatal-retry');

		if (retry) {
			retry.addEventListener('click', function () {
				location.reload();
			});
		}
	}

	window.addEventListener('error', function (event) {
		// فقط خطاهای پیش از آماده شدن اپ را نشان می‌دهیم.
		if (!App.session && !API.site) {
			showFatal(event && event.message ? event.message : 'خطا در بارگذاری');
		}
	});

	global.App = App;

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () {
			try {
				boot();
			} catch (error) {
				showFatal(error && error.message ? error.message : 'خطا در راه‌اندازی');
			}
		});
	} else {
		try {
			boot();
		} catch (error) {
			showFatal(error && error.message ? error.message : 'خطا در راه‌اندازی');
		}
	}
})(window);
