/* سایت‌بان — سلامت، کاربران و تنظیمات */
(function () {
	'use strict';

	/* ---------- منوی بیشتر ---------- */

	function menuItemHtml(item) {
		return '<div class="list-item" data-nav="' + item.path + '">' +
			'<span class="menu-ico">' + Icons.svg(item.icon, 20) + '</span>' +
			'<div class="main"><div class="title">' + UI.esc(item.title) + '</div>' +
			'<div class="meta">' + UI.esc(item.sub) + '</div></div>' +
			'<span class="muted menu-arrow">' + Icons.svg('back', 15) + '</span>' +
			'</div>';
	}

	function menuGroupHtml(title, icon, items) {
		if (!items.length) {
			return '';
		}

		return '<details class="card fold-card menu-group">' +
			'<summary class="fold-head"><span class="fold-title">' + Icons.svg(icon, 17) + ' ' + UI.esc(title) +
			'<span class="fold-count">' + UI.num(items.length) + '</span></span>' +
			'<span class="fold-chev">' + Icons.svg('chevron', 18) + '</span></summary>' +
			'<div class="list">' + items.map(menuItemHtml).join('') + '</div>' +
			'</details>';
	}

	App.register('more', async function () {
		var modules = (App.session && App.session.modules) || {};
		var user = (App.session && App.session.user) || {};
		var site = (App.session && App.session.site) || {};

		var storeLinks = [];
		var contentLinks = [];
		var manageLinks = [];
		var appLinks = [];

		if (modules.woo) {
			storeLinks.push({ path: 'products', icon: 'box', title: 'محصولات', sub: 'ساخت و ویرایش کامل، قیمت، موجودی' });
			storeLinks.push({ path: 'coupons', icon: 'tag', title: 'کوپن‌های تخفیف', sub: 'ساخت، محدودیت و انقضا' });
			storeLinks.push({ path: 'customers', icon: 'users', title: 'مشتریان فروشگاه', sub: 'سفارش‌ها و مجموع خرید' });
			storeLinks.push({ path: 'reviews', icon: 'comment', title: 'دیدگاه‌های محصول', sub: 'تأیید، پاسخ و حذف' });
			storeLinks.push({ path: 'woo-reports', icon: 'chart', title: 'گزارش فروش', sub: 'نمودار روزانه و پرفروش‌ها' });
			storeLinks.push({ path: 'woo-settings', icon: 'gear', title: 'تنظیمات فروشگاه', sub: 'واحد پول، ارسال، مالیات' });
		}
		if (modules.media) {
			contentLinks.push({ path: 'media', icon: 'image', title: 'رسانه', sub: 'آپلود و مدیریت فایل' });
		}
		if (modules.content) {
			contentLinks.push({ path: 'terms', icon: 'tag', title: 'طبقه‌بندی‌ها', sub: 'دسته، برچسب، ژانر و هر تاکسونومی' });
		}
		if (modules.comments) {
			contentLinks.push({ path: 'comments', icon: 'comment', title: 'دیدگاه‌ها', sub: 'تأیید و پاسخ' });
		}
		if (modules.health) {
			manageLinks.push({ path: 'health', icon: 'pulse', title: 'سلامت و امنیت', sub: 'بروزرسانی، کش، ورودها' });
		}
		if (modules.users) {
			manageLinks.push({ path: 'users', icon: 'users', title: 'کاربران', sub: 'نقش‌ها و رمز عبور' });
		}
		if (modules.plugins) {
			manageLinks.push({ path: 'plugins', icon: 'puzzle', title: 'افزونه‌ها', sub: 'نصب، فعال/غیرفعال و حذف' });
		}
		if (modules.site) {
			manageLinks.push({ path: 'site', icon: 'globe', title: 'سایت و قالب', sub: 'نمای کلی، قالب، تنظیمات، لاگ' });
			manageLinks.push({ path: 'themes', icon: 'palette', title: 'قالب‌ها', sub: 'فعال‌سازی و سفارشی‌سازی' });
			manageLinks.push({ path: 'menus', icon: 'list', title: 'منوها', sub: 'آیتم‌های منوی سایت' });
			manageLinks.push({ path: 'widgets', icon: 'grid', title: 'ویجت‌ها', sub: 'نواحی قالب و ویجت‌ها' });
			manageLinks.push({ path: 'site-settings', icon: 'sliders', title: 'تنظیمات سایت', sub: 'عنوان، نمایش محتوا، دیدگاه، عضویت' });
			manageLinks.push({ path: 'logs', icon: 'file', title: 'لاگ خطا', sub: 'خطاهای ثبت‌شده سایت' });
		}

		appLinks.push({ path: 'settings', icon: 'sparkle', title: 'تنظیمات اپ', sub: 'ظاهر، بخش‌ها، تلگرام و اعلان‌ها' });
		appLinks.push({ path: 'about', icon: 'shield', title: 'درباره', sub: 'نسخه، سایت متصل و امکانات' });

		var html =
			'<div class="card">' +
			'<div class="row" style="gap:12px">' +
			'<img class="avatar" src="' + UI.esc(user.avatar || UI.placeholder) + '" alt="" style="width:52px;height:52px" />' +
			'<div style="flex:1">' +
			'<div style="font-weight:700">' + UI.esc(user.name || '') + '</div>' +
			'<div class="tiny muted">' + UI.esc(user.email || '') + '</div>' +
			'</div>' +
			'<span class="pill">' + UI.esc(scopeLabel(App.session.device.scope)) + '</span>' +
			'</div>' +
			'</div>' +

			// کارت برجستهٔ ارسال و انتشار در بالای منوی بیشتر.
			(modules.resanyar
				? '<button class="dash-feature" data-nav="resanyar">' +
					'<span class="dash-feature-ico">' + Icons.svg('send', 22) + '</span>' +
					'<span class="dash-feature-body"><strong>ارسال و انتشار</strong>' +
					'<em>پلتفرم‌ها، قالب پیام، ربات، ارسال، آمار و گزارش‌ها</em></span>' +
					'<span class="dash-feature-go">' + Icons.svg('back', 18) + '</span>' +
					'</button>'
				: '') +

			menuGroupHtml('فروشگاه', 'cart', storeLinks) +
			menuGroupHtml('محتوا و رسانه', 'pen', contentLinks) +
			menuGroupHtml('مدیریت سایت', 'sliders', manageLinks) +
			menuGroupHtml('برنامه', 'sparkle', appLinks) +

			// پیشخوان وردپرس در صفحه خانه است؛ این‌جا تکرار نمی‌شود.
			'<details class="card fold-card security-card">' +
			'<summary class="fold-head"><span class="fold-title">' + Icons.svg('shield', 18) + ' امنیت اپ' +
			'<span class="pill ' + (Store.hasLock() ? 'ok' : 'warn') + '">' + (Store.hasLock() ? 'قفل فعال' : 'قفل خاموش') + '</span></span>' +
			'<span class="fold-chev">' + Icons.svg('chevron', 18) + '</span></summary>' +
			'<div class="fold-body">' +
			'<div class="security-row">' +
			'<span class="security-ico">' + Icons.svg('lock', 18) + '</span>' +
			'<div style="flex:1;min-width:0">' +
			'<div class="small" style="font-weight:600">قفل برنامه</div>' +
			'<div class="tiny muted">' + (Store.hasLock() ? 'روشن — با رمز یا اثر انگشت' : 'خاموش — هر کسی که گوشی را باز کند وارد می‌شود') + '</div>' +
			'</div>' +
			'<span class="pill ' + (Store.hasLock() ? 'ok' : 'warn') + '">' + (Store.hasLock() ? 'فعال' : 'غیرفعال') + '</span>' +
			'</div>' +
			'<div class="security-actions">' +
			'<button class="btn btn-sm btn-primary" id="lock-settings">' +
			Icons.svg('keypad', 15) + ' ' + (Store.hasLock() ? 'تغییر رمز' : 'گذاشتن رمز') +
			'</button>' +
			'<button class="btn btn-sm" id="lock-biometric">' + Icons.svg('fingerprint', 15) + ' اثر انگشت</button>' +
			'<button class="btn btn-sm btn-ghost" id="lock-now">' + Icons.svg('lock', 15) + ' قفل فوری</button>' +
			'</div>' +
			'<div class="tiny muted" style="margin-top:8px">جلسه این گوشی با کلید اختصاصی و امضای هر درخواست محافظت می‌شود؛ رمز وردپرس جایی ذخیره نمی‌شود.</div>' +
			'</div>' +
			'</details>' +

			'<div class="card" style="margin-top:12px">' +
			'<div class="card-title">سایت‌های این اپ<span class="link" id="add-site">+ افزودن</span></div>' +
			Store.sites().map(function (item) {
				var active = API.site && API.site.id === item.id;
				return '<div class="site-switch ' + (active ? 'active' : '') + '" data-switch="' + UI.esc(item.id) + '">' +
					'<span class="menu-ico">' + Icons.svg('globe', 18) + '</span>' +
					'<div style="flex:1;min-width:0">' +
					'<div class="small" style="font-weight:600">' + UI.esc(item.name) + (active ? ' ✓' : '') + '</div>' +
					'<div class="tiny muted" dir="ltr" style="overflow:hidden;text-overflow:ellipsis">' + UI.esc(item.base) + '</div>' +
					'</div>' +
					(active ? '' : '<span class="pill">تعویض</span>') +
					'</div>';
			}).join('') +
			'</div>' +

			'<div class="card" id="app-update-card">' +
			'<div class="card-title">نسخه برنامه</div>' +
			'<div class="small">نسخه فعلی: <strong>' + UI.esc(App.version()) + '</strong>' +
			(API.site && API.site.plugin_version ? ' • افزونه: ' + UI.esc(site.plugin_version || '') : '') +
			'</div>' +
			'<div id="app-update-slot" class="tiny muted" style="margin-top:8px">در حال بررسی نسخه تازه…</div>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">درباره</div>' +
			'<div class="small muted">' + UI.esc(site.name || '') + '</div>' +
			'<div class="tiny muted">وردپرس ' + UI.esc(site.wp_version || '') + ' • افزونه سایت‌بان ' + UI.esc(site.plugin_version || '') + '</div>' +
			'<div class="tiny muted">آدرس اپ: <span dir="ltr">' + UI.esc(API.site ? API.site.base : '') + '</span></div>' +
			'</div>' +

			'<button class="btn btn-block btn-danger" id="logout" style="margin-top:4px">قطع اتصال این گوشی از این سایت</button>' +
			'<p class="tiny muted" style="text-align:center;margin-top:14px">سایت‌بان — مدیریت سایت از گوشی</p>';

		return {
			html: html,
			title: 'بیشتر',
			mount: function (root) {
				var updateSlot = root.querySelector('#app-update-slot');

				if (updateSlot) {
					API.get('/app').then(function (info) {
						var apk = (info && info.apk) || {};
						var current = App.version();

						if (!apk.available || !apk.url) {
							updateSlot.textContent = 'نسخه اندروید روی این سایت میزبانی نمی‌شود.';
							return;
						}

						if (current !== 'web' && App.compareVersions(apk.version, current) > 0) {
							updateSlot.innerHTML =
								'<div style="margin-bottom:8px">نسخه ' + UI.esc(apk.version) + ' آماده است.</div>' +
								'<button class="btn btn-block btn-primary" id="app-download">⬇️ دانلود نسخه جدید</button>';

							root.querySelector('#app-download').addEventListener('click', function () {
								App.openUrl(apk.url);
							});
							return;
						}

						updateSlot.innerHTML =
							'نسخه ' + UI.esc(apk.version) + ' روی سایت شما آماده است' +
							(current === 'web' ? ' (این نسخه در مرورگر اجرا می‌شود).' : ' و به‌روز هستید.') +
							'<button class="btn btn-block btn-ghost" id="app-download" style="margin-top:8px">⬇️ دانلود APK</button>';

						root.querySelector('#app-download').addEventListener('click', function () {
							App.openUrl(apk.url);
						});
					}).catch(function () {
						updateSlot.textContent = 'بررسی نسخه انجام نشد.';
					});
				}


				var lockNow = root.querySelector('#lock-now');

				if (lockNow) {
					lockNow.addEventListener('click', function () {
						App.lockNow();
					});
				}

				var bioBtn = root.querySelector('#lock-biometric');

				if (bioBtn) {
					bioBtn.addEventListener('click', function () {
						if (!Store.hasLock()) {
							UI.toast('اول یک رمز برای برنامه بگذارید', 'err');
							return;
						}

						UI.toast('برای فعال‌کردن اثر انگشت، در صفحه قفل دکمه اثر انگشت را بزنید.', 'ok');
					});
				}

				root.querySelectorAll('[data-nav]').forEach(function (item) {
					item.addEventListener('click', function () {
						App.go(item.getAttribute('data-nav'));
					});
				});

				root.querySelector('[data-switch]') && root.querySelectorAll('[data-switch]').forEach(function (node) {
					node.addEventListener('click', function () {
						var id = node.getAttribute('data-switch');

						if (API.site && API.site.id === id) {
							return;
						}

						API.useSite(id);
						App.session = null;
						App.lastNotificationId = null;
						location.hash = '#/dashboard';

						if (Store.hasLock()) {
							App.lockNow();
						} else {
							location.reload();
						}
					});
				});

				root.querySelector('#add-site').addEventListener('click', function () {
					App.showConnect();
				});

				root.querySelector('#lock-settings').addEventListener('click', function () {
					App.lockSetup({
						onDone: function () {
							App.session = null;
							App.go('more', true);
						}
					});
				});

				root.querySelector('#logout').addEventListener('click', function () {
					UI.confirm('این گوشی از این سایت قطع شود؟ برای اتصال دوباره به کد جدید نیاز دارید.', async function () {
						var remaining = await API.logout();
						App.session = null;

						if (remaining) {
							location.hash = '#/dashboard';

							if (Store.hasLock()) {
								App.lockNow();
							} else {
								location.reload();
							}
						} else {
							App.showConnect('از سایت قطع شدید.');
						}
					}, 'قطع اتصال');
				});

			}
		};
	});

	function scopeLabel(scope) {
		return { admin: 'مدیر کامل', write: 'ویرایشگر', read: 'فقط مشاهده' }[scope] || scope || '';
	}

	/* ---------- سلامت ---------- */

	App.register('health', async function () {
		if (!App.module('health')) {
			return { html: UI.empty('🩺', 'بخش سلامت خاموش است.'), title: 'سلامت' };
		}

		var health = await API.get('/health');
		var canAdmin = App.session.device.scope === 'admin' && App.session.user.can.admin;

		var checks = (health.checks || []).map(function (check) {
			var cls = check.level === 'error' ? 'danger' : (check.level === 'warn' ? 'warn' : 'info');
			return '<div class="row-between small" style="padding:6px 0;border-bottom:1px dashed var(--line)">' +
				'<span>' + UI.esc(check.label) + '</span>' +
				'<span class="pill ' + cls + '">' + UI.esc(check.message) + '</span>' +
				'</div>';
		}).join('');

		var html =
			'<div class="card">' +
			'<div class="row" style="gap:16px">' +
			'<div class="score-ring" style="--score:' + Number(health.score || 0) + '"><span>' + UI.num(health.score || 0) + '</span></div>' +
			'<div style="flex:1">' +
			'<div style="font-weight:700">امتیاز سلامت</div>' +
			'<div class="tiny muted">وردپرس ' + UI.esc(health.core.version) + (health.core.update ? ' → ' + UI.esc(health.core.update) : '') + '</div>' +
			'<div class="tiny muted">PHP ' + UI.esc(health.php.version) + ' • حافظه ' + UI.esc(health.php.limit || '—') + '</div>' +
			'</div>' +
			'</div>' +
			(checks ? '<div style="margin-top:12px">' + checks + '</div>' : '<p class="tiny muted" style="margin-top:10px">مشکلی پیدا نشد.</p>') +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">اطلاعات سرور</div>' +
			'<div class="row-between small"><span class="muted">حجم دیتابیس</span><span>' + UI.bytes(health.database.size) + '</span></div>' +
			'<div class="row-between small"><span class="muted">فضای آزاد</span><span>' + UI.bytes(health.disk.free) + (health.disk.percent !== null ? ' (' + UI.num(health.disk.percent) + '٪)' : '') + '</span></div>' +
			'<div class="row-between small"><span class="muted">SSL</span><span>' + (health.ssl.days !== null ? UI.num(health.ssl.days) + ' روز' : (health.ssl.enabled ? 'فعال' : 'غیرفعال')) + '</span></div>' +
			'<div class="row-between small"><span class="muted">کرون</span><span>' + (health.cron.disabled ? 'غیرفعال' : (health.cron.late ? UI.num(health.cron.late) + ' عقب‌افتاده' : 'سالم')) + '</span></div>' +
			'</div>' +

			'<div class="card" id="updates-card">' +
			'<div class="card-title">بروزرسانی‌ها</div>' +
			'<div id="updates-body">' + UI.loading('در حال بررسی بروزرسانی…') + '</div>' +
			'</div>' +

			(canAdmin ? '<div class="card" id="backups-card">' +
				'<div class="card-title">پشتیبان پایگاه داده</div>' +
				'<p class="tiny muted" style="margin-bottom:8px">از جدول‌های وردپرس پشتیبان بگیرید، دانلود کنید یا در صورت خرابی بازگردانید.</p>' +
				'<button class="btn btn-block btn-primary" id="backup-create">' + Icons.svg('cloud', 15) + ' ساخت پشتیبان تازه</button>' +
				'<div id="backups-body" style="margin-top:10px">' + UI.loading() + '</div>' +
				'</div>' : '') +

			(canAdmin ? '<div class="card">' +
				'<div class="card-title">ابزارهای سریع</div>' +
				'<div class="stack">' +
				'<button class="btn btn-block" id="clear-cache">🧹 پاک‌سازی کش</button>' +
				'<button class="btn btn-block" id="toggle-maintenance">' + (health.maintenance ? '🔓 خاموش کردن حالت تعمیرات' : '🔧 حالت تعمیرات') + '</button>' +
				'</div>' +
				'</div>' : '') +

			(canAdmin ? '<div class="card"><div class="card-title">گزارش فعالیت</div><div id="activity-body">' + UI.loading() + '</div></div>' : '') +

			(canAdmin ? '<div class="card"><div class="card-title">ورودهای اخیر</div><div id="logins-body">' + UI.loading() + '</div></div>' : '');

		return {
			html: html,
			title: 'سلامت سایت',
			back: true,
			mount: function (root) {
				loadUpdates(root, canAdmin);

				if (canAdmin) {
					root.querySelector('#clear-cache').addEventListener('click', async function () {
						try {
							var result = await API.post('/health/cache/clear', { target: 'auto' });
							UI.toast('کش پاک شد: ' + (result.cleared || []).join('، '), 'ok');
						} catch (error) {
							UI.toast(error.message, 'err');
						}
					});

					root.querySelector('#toggle-maintenance').addEventListener('click', async function () {
						var enable = !String(root.querySelector('#toggle-maintenance').textContent).includes('خاموش');
						try {
							await API.post('/health/maintenance', { enabled: enable });
							UI.toast(enable ? 'حالت تعمیرات روشن شد' : 'حالت تعمیرات خاموش شد', 'ok');
							App.go('health', true);
						} catch (error) {
							UI.toast(error.message, 'err');
						}
					});

					loadActivity(root);
					loadLogins(root);

					root.querySelector('#backup-create').addEventListener('click', function (event) {
						var button = event.currentTarget;

						UI.confirm('از پایگاه داده پشتیبان تازه ساخته شود؟ بسته به حجم سایت ممکن است کمی طول بکشد.', async function () {
							button.disabled = true;
							button.innerHTML = '<span class="spin"></span> در حال ساخت پشتیبان…';

							try {
								var result = await API.post('/health/backups', {});
								UI.toast(result.message || 'پشتیبان ساخته شد', 'ok');
								loadBackups(root);
							} catch (error) {
								UI.toast(error.message, 'err');
							}

							button.disabled = false;
							button.innerHTML = Icons.svg('cloud', 15) + ' ساخت پشتیبان تازه';
						}, 'ساخت پشتیبان');
					});

					loadBackups(root);
				}
			}
		};
	});

	function loadBackups(root) {
		var body = root.querySelector('#backups-body');
		if (!body) {
			return;
		}

		API.get('/health/backups').then(function (data) {
			var items = data.items || [];

			if (!items.length) {
				body.innerHTML = '<p class="small muted">هنوز پشتیبانی ساخته نشده است.</p>';
				return;
			}

			body.innerHTML =
				(data.zip === false ? '<p class="tiny muted" style="margin-bottom:8px">پسوند Zip روی این هاست فعال نیست؛ فایل‌ها با پسوند sql ذخیره می‌شوند.</p>' : '') +
				items.map(function (item) {
					return '<div style="padding:9px 0;border-bottom:1px dashed var(--line)">' +
						'<div class="row-between small" style="gap:8px">' +
						'<div style="min-width:0;flex:1">' +
						'<div style="font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" dir="ltr">' + UI.esc(item.file) + '</div>' +
						'<div class="tiny muted">' + UI.bytes(item.size || 0) + ' • ' + UI.relative(item.date) + ' • ' + (item.type === 'database' ? 'پایگاه داده' : 'کامل') + '</div>' +
						'</div>' +
						'</div>' +
						'<div class="row" style="gap:6px;margin-top:8px">' +
						'<button class="btn btn-sm" data-bdownload="' + UI.esc(item.file) + '">' + Icons.svg('download', 14) + ' دانلود</button>' +
						(item.type === 'database' && data.can_restore
							? '<button class="btn btn-sm" data-brestore="' + UI.esc(item.file) + '">' + Icons.svg('refresh', 14) + ' بازگردانی</button>'
							: '') +
						'<button class="btn btn-sm btn-danger" data-bdelete="' + UI.esc(item.file) + '" aria-label="حذف">' + Icons.svg('trash', 14) + '</button>' +
						'</div>' +
						'</div>';
				}).join('');

			body.querySelectorAll('[data-bdownload]').forEach(function (button) {
				button.addEventListener('click', async function () {
					var file = button.getAttribute('data-bdownload');
					button.disabled = true;

					try {
						var link = await API.post('/health/backups/link', { file: file });
						App.openUrl(API.url('/backup/file', { file: link.file || file, exp: link.exp, sig: link.sig }));
					} catch (error) {
						UI.toast(error.message, 'err');
					}

					button.disabled = false;
				});
			});

			body.querySelectorAll('[data-brestore]').forEach(function (button) {
				button.addEventListener('click', function () {
					var file = button.getAttribute('data-brestore');

					UI.confirm('پایگاه داده با فایل «' + file + '» بازگردانی شود؟ محتوای فعلی پایگاه داده جایگزین می‌شود و این کار برگشت‌پذیر نیست.', async function () {
						button.disabled = true;
						button.innerHTML = '<span class="spin"></span>';

						try {
							var result = await API.post('/health/backups/restore', { file: file });
							UI.toast(result.message || 'بازگردانی انجام شد', 'ok');
							App.session = null;
							App.go('health', true);
						} catch (error) {
							UI.toast(error.message, 'err');
							button.disabled = false;
							button.innerHTML = Icons.svg('refresh', 14) + ' بازگردانی';
						}
					}, 'بازگردانی پایگاه داده');
				});
			});

			body.querySelectorAll('[data-bdelete]').forEach(function (button) {
				button.addEventListener('click', function () {
					var file = button.getAttribute('data-bdelete');

					UI.confirm('فایل پشتیبان «' + file + '» حذف شود؟', async function () {
						try {
							await API.post('/health/backups/delete', { file: file });
							UI.toast('فایل حذف شد', 'ok');
							loadBackups(root);
						} catch (error) {
							UI.toast(error.message, 'err');
						}
					}, 'حذف پشتیبان');
				});
			});
		}).catch(function () {
			body.innerHTML = '<p class="small muted">دریافت فهرست پشتیبان‌ها ممکن نشد.</p>';
		});
	}

	function loadUpdates(root, canAdmin) {
		var body = root.querySelector('#updates-body');
		if (!body) {
			return;
		}

		API.get('/health/updates').then(function (data) {
			var rows = [];

			if (data.core && data.core.new) {
				rows.push(row('هسته وردپرس', data.core.current + ' → ' + data.core.new, canAdmin ? { kind: 'core', slug: 'core' } : null));
			}

			(data.plugins || []).forEach(function (plugin) {
				rows.push(row(plugin.name, plugin.current + ' → ' + plugin.new, canAdmin ? { kind: 'plugin', slug: plugin.file } : null));
			});

			(data.themes || []).forEach(function (theme) {
				rows.push(row(theme.name, theme.current + ' → ' + theme.new, canAdmin ? { kind: 'theme', slug: theme.slug } : null));
			});

			(data.translations || []).forEach(function (translation) {
				var lang = translation.language === 'fa_IR' ? 'فارسی' : translation.language;
				rows.push(row(
					'ترجمه ' + lang + ' — ' + translation.name,
					'نسخه ' + (translation.version || 'جدید'),
					canAdmin ? { kind: 'translation', slug: translation.id } : null
				));
			});

			if (!rows.length) {
				body.innerHTML = '<p class="small muted">همه‌چیز به‌روز است.</p>';
				return;
			}

			body.innerHTML =
				(data.backup_enabled ? '<p class="tiny muted" style="margin-bottom:8px">قبل از بروزرسانی از افزونه/قالب پشتیبان گرفته می‌شود.</p>' : '') +
				(canAdmin && rows.length > 1
					? '<button class="btn btn-primary btn-block btn-sm" id="updates-all" style="margin-bottom:10px">' + Icons.svg('refresh', 15) + ' به‌روزرسانی همه (' + UI.num(rows.length) + ' مورد)</button>'
					: '') +
				rows.join('');

			var allButton = body.querySelector('#updates-all');
			if (allButton) {
				allButton.addEventListener('click', function () {
					UI.confirm('همهٔ موارد نمایش‌داده‌شده به‌روزرسانی شوند؟ ممکن است چند لحظه طول بکشد.', async function () {
						allButton.disabled = true;
						allButton.innerHTML = '<span class="spin"></span> در حال به‌روزرسانی…';

						try {
							var result = await API.post('/health/updates/bulk', { all: true });
							var lines = (result.results || []).map(function (item) {
								return (item.ok ? '✓ ' : '✗ ') + item.slug + (item.ok ? '' : ' — ' + (item.message || ''));
							});
							UI.toast(result.message || 'به‌روزرسانی انجام شد', result.failed ? 'err' : 'ok');
							if (lines.length && result.failed) {
								UI.sheet({
									title: 'نتیجهٔ به‌روزرسانی‌ها',
									html: '<div class="small" style="line-height:1.9">' + lines.map(function (line) {
										return '<div dir="auto">' + UI.esc(line) + '</div>';
									}).join('') + '</div>'
								});
							}
							App.session = null;
							App.go('health', true);
						} catch (error) {
							UI.toast(error.message, 'err');
							allButton.disabled = false;
							allButton.innerHTML = Icons.svg('refresh', 15) + ' به‌روزرسانی همه';
						}
					}, 'به‌روزرسانی همه');
				});
			}

			body.querySelectorAll('[data-apply]').forEach(function (button) {
				button.addEventListener('click', function () {
					var kind = button.getAttribute('data-kind');
					var slug = button.getAttribute('data-slug');

					UI.confirm('بروزرسانی انجام شود؟', async function () {
						button.disabled = true;
						button.innerHTML = '<span class="spin"></span>';
						try {
							var result = await API.post('/health/updates/apply', { kind: kind, slug: slug });
							var backup = result.backup ? ' (پشتیبان: ' + result.backup.file + ')' : '';
							UI.toast('بروزرسانی انجام شد' + backup, 'ok');
							App.session = null;
							App.go('health', true);
						} catch (error) {
							UI.toast(error.message, 'err');
							button.disabled = false;
							button.textContent = 'بروزرسانی';
						}
					}, 'بروزرسانی');
				});
			});
		}).catch(function (error) {
			body.innerHTML = '<p class="small muted">' + UI.esc(error.message) + '</p>';
		});

		function row(name, versions, action) {
			return '<div class="row-between small" style="padding:8px 0;border-bottom:1px dashed var(--line)">' +
				'<div style="min-width:0"><div style="font-weight:600">' + UI.esc(name) + '</div>' +
				'<div class="tiny muted">' + UI.esc(versions) + '</div></div>' +
				(action
					? '<button class="btn btn-sm btn-primary" data-apply data-kind="' + action.kind + '" data-slug="' + UI.esc(action.slug) + '">بروزرسانی</button>'
					: '<span class="pill info">فقط مدیر</span>') +
				'</div>';
		}
	}

	function loadActivity(root) {
		var body = root.querySelector('#activity-body');
		if (!body) {
			return;
		}

		API.get('/health/activity', { per_page: 15 }).then(function (data) {
			if (!data.items || !data.items.length) {
				body.innerHTML = '<p class="small muted">گزارشی نیست.</p>';
				return;
			}

			body.innerHTML = '<div class="timeline">' + data.items.map(function (item) {
				return '<div class="timeline-item">' +
					'<div class="small">' + UI.esc(item.summary || item.action) + '</div>' +
					'<div class="tiny muted">' + UI.esc(item.user) + ' • ' + UI.relative(item.date) + '</div>' +
					'</div>';
			}).join('') + '</div>';
		}).catch(function () {
			body.innerHTML = '<p class="small muted">دریافت گزارش ممکن نشد.</p>';
		});
	}

	function loadLogins(root) {
		var body = root.querySelector('#logins-body');
		if (!body) {
			return;
		}

		API.get('/health/logins', { per_page: 10 }).then(function (data) {
			var items = data.items || [];

			var blocked = (data.blocked_ips || []).map(function (ip) {
				return '<span class="pill danger">' + UI.esc(ip) + ' <button data-unblock="' + UI.esc(ip) + '" style="border:0;background:none;color:inherit;cursor:pointer">✕</button></span>';
			}).join(' ');

			var rows = items.map(function (item) {
				return '<div class="row-between small" style="padding:5px 0">' +
					'<span>' + UI.esc(item.username || '—') + '</span>' +
					'<span class="tiny muted">' + UI.esc(item.ip) + ' • ' + UI.relative(item.date) + '</span>' +
					(item.success
						? '<span class="pill ok">موفق</span>'
						: '<button class="btn btn-sm" data-block="' + UI.esc(item.ip) + '">' + (item.is_blocked ? 'آزاد' : 'مسدود') + '</button>') +
					'</div>';
			}).join('');

			body.innerHTML =
				'<div class="tiny muted" style="margin-bottom:8px">' + UI.num(data.failed_24h || 0) + ' ورود ناموفق در ۲۴ ساعت گذشته</div>' +
				(blocked ? '<div class="row" style="flex-wrap:wrap;gap:6px;margin-bottom:8px">' + blocked + '</div>' : '') +
				(rows || '<p class="small muted">ورودی ثبت نشده است.</p>');

			body.querySelectorAll('[data-block]').forEach(function (button) {
				button.addEventListener('click', function () {
					var ip = button.getAttribute('data-block');
					API.post('/health/logins/block', { ip: ip, block: true })
						.then(function () {
							UI.toast('IP مسدود شد', 'ok');
							loadLogins(root);
						})
						.catch(function (error) {
							UI.toast(error.message, 'err');
						});
				});
			});

			body.querySelectorAll('[data-unblock]').forEach(function (button) {
				button.addEventListener('click', function () {
					var ip = button.getAttribute('data-unblock');
					API.post('/health/logins/block', { ip: ip, block: false })
						.then(function () {
							UI.toast('IP آزاد شد', 'ok');
							loadLogins(root);
						})
						.catch(function (error) {
							UI.toast(error.message, 'err');
						});
				});
			});
		}).catch(function () {
			body.innerHTML = '<p class="small muted">دریافت ورودها ممکن نشد.</p>';
		});
	}

	/* ---------- کاربران ---------- */

	var usersFocusSearch = false;

	function userRoleLabel(user, roles) {
		if (user.role_label) {
			return user.role_label;
		}

		var match = (roles || []).filter(function (role) {
			return role.slug === user.role;
		})[0];

		return (match && match.label) || user.role || 'کاربر';
	}

	App.register('users', async function (route) {
		if (!App.module('users')) {
			return { html: UI.empty('👥', 'بخش کاربران خاموش است.'), title: 'کاربران' };
		}

		var query = route.query || new URLSearchParams();
		var search = (query.get('q') || '').trim();
		var roleFilter = query.get('role') || 'all';

		var params = { search: search };
		if (roleFilter && roleFilter !== 'all') {
			params.role = roleFilter;
		}

		var first = await API.get('/users', Object.assign({ per_page: 100, page: 1 }, params));
		var items = (first.items || []).slice();
		var roles = first.roles || [];
		var total = Number(first.total || items.length);
		var pages = Math.max(1, Number(first.pages || Math.ceil(total / 100)));

		// همهٔ کاربران سایت خوانده می‌شوند، نه فقط صفحهٔ اول؛ تا سقف ۳۰ صفحه.
		for (var pageNo = 2; pageNo <= pages && pageNo <= 30 && items.length < 3000; pageNo++) {
			var nextPage = await API.get('/users', Object.assign({ per_page: 100, page: pageNo }, params));
			var batch = nextPage.items || [];

			if (!batch.length) {
				break;
			}

			items = items.concat(batch);
		}

		var adminCount = items.filter(function (user) {
			return user.is_admin;
		}).length;

		var filtered = Boolean(search) || (roleFilter && roleFilter !== 'all');

		var html =
			'<div class="users-summary">' +
			'<div class="users-stat"><strong>' + UI.num(total) + '</strong><span>' + (filtered ? 'نتیجهٔ فیلتر' : 'کل کاربران') + '</span></div>' +
			'<div class="users-stat"><strong>' + UI.num(adminCount) + '</strong><span>مدیر سایت' + (filtered ? ' (در این فهرست)' : '') + '</span></div>' +
			'<div class="users-stat"><strong>' + UI.num(Math.max(0, total - adminCount)) + '</strong><span>کاربر عادی</span></div>' +
			'</div>' +

			'<div class="users-tools">' +
			'<div class="search"><input class="input" id="users-search" placeholder="جست‌وجوی نام، ایمیل یا نام کاربری" value="' + UI.esc(search) + '" /></div>' +
			'<select class="select" id="users-role-filter" aria-label="فیلتر بر اساس نقش">' +
			'<option value="all"' + (roleFilter === 'all' || !roleFilter ? ' selected' : '') + '>همهٔ نقش‌ها</option>' +
			roles.map(function (role) {
				return '<option value="' + UI.esc(role.slug) + '"' + (roleFilter === role.slug ? ' selected' : '') + '>' + UI.esc(role.label) + '</option>';
			}).join('') +
			'</select>' +
			'<button class="btn btn-primary btn-block" id="new-user">' + Icons.svg('plus', 16) + ' کاربر جدید</button>' +
			'</div>' +

			(items.length
				? '<div class="list">' + items.map(function (user) {
					var roleLabel = userRoleLabel(user, roles);

					return '<div class="list-item user-row" data-user="' + user.id + '">' +
						'<img class="avatar" src="' + UI.esc(user.avatar) + '" alt="" loading="lazy" />' +
						'<div class="main">' +
						'<div class="title">' + UI.esc(user.name) +
						(user.is_self ? ' <span class="pill">شما</span>' : '') +
						(user.is_admin ? ' <span class="pill ok">مدیر</span>' : '') +
						'</div>' +
						'<div class="meta">' +
						'<span class="role-chip">' + UI.esc(roleLabel) + '</span>' +
						(user.email ? '<span class="user-contact" dir="ltr">' + UI.esc(user.email) + '</span>' : '') +
						(user.phone ? '<span class="user-contact" dir="ltr">' + UI.esc(user.phone) + '</span>' : '') +
						'</div>' +
						'</div>' +
						'<span class="muted">›</span>' +
						'</div>';
				}).join('') + '</div>'
				: '<div class="empty-state">' +
					'<div class="empty-icon">' + Icons.svg('users', 30) + '</div>' +
					'<strong>کاربری پیدا نشد</strong>' +
					'<p class="tiny muted">' + (filtered ? 'عبارت جست‌وجو یا نقش را عوض کنید.' : 'هنوز کاربری ثبت نشده است.') + '</p>' +
					'</div>');

		return {
			html: html,
			title: 'کاربران',
			back: true,
			mount: function (root) {
				var searchInput = root.querySelector('#users-search');
				var roleSelect = root.querySelector('#users-role-filter');

				if (usersFocusSearch && searchInput) {
					usersFocusSearch = false;
					searchInput.focus();
					searchInput.setSelectionRange(searchInput.value.length, searchInput.value.length);
				}

				function usersUrl(overrides) {
					var state = { q: search, role: roleFilter };
					Object.keys(overrides || {}).forEach(function (key) {
						state[key] = overrides[key];
					});

					var parts = [];
					if (state.q) {
						parts.push('q=' + encodeURIComponent(state.q));
					}
					if (state.role && state.role !== 'all') {
						parts.push('role=' + encodeURIComponent(state.role));
					}

					return 'users' + (parts.length ? '?' + parts.join('&') : '');
				}

				if (searchInput) {
					searchInput.addEventListener('input', UI.debounce(function () {
						usersFocusSearch = true;
						App.go(usersUrl({ q: searchInput.value.trim() }), true);
					}, 450));
				}

				if (roleSelect) {
					roleSelect.addEventListener('change', function () {
						App.go(usersUrl({ role: roleSelect.value }), true);
					});
				}

				root.addEventListener('click', function (event) {
					var row = event.target.closest('[data-user]');

					if (row) {
						var id = Number(row.getAttribute('data-user'));
						var user = items.filter(function (item) {
							return item.id === id;
						})[0];

						if (user) {
							userSheet(user, roles);
						}
						return;
					}

					if (event.target.closest('#new-user')) {
						openNewUserSheet(roles);
					}
				});
			}
		};
	});

	function openNewUserSheet(roles) {
		UI.sheet({
			title: 'کاربر جدید',
			html:
				'<div class="field"><label>نام کاربری *</label><input class="input" id="nu-login" dir="ltr" autocomplete="off" /></div>' +
				'<div class="field"><label>ایمیل *</label><input class="input" id="nu-email" type="email" dir="ltr" autocomplete="off" /></div>' +
				'<div class="row" style="gap:8px">' +
				'<div class="field" style="flex:1"><label>نام</label><input class="input" id="nu-first" /></div>' +
				'<div class="field" style="flex:1"><label>نام خانوادگی</label><input class="input" id="nu-last" /></div>' +
				'</div>' +
				'<div class="field"><label>شماره موبایل</label><input class="input" id="nu-phone" type="tel" dir="ltr" inputmode="tel" placeholder="09xxxxxxxxx" /></div>' +
				'<div class="field"><label>نام نمایشی</label><input class="input" id="nu-display" placeholder="خالی = نام و نام خانوادگی یا نام کاربری" /></div>' +
				'<div class="field"><label>نام مستعار</label><input class="input" id="nu-nick" /></div>' +
				'<div class="field"><label>وب‌سایت</label><input class="input" id="nu-website" type="url" dir="ltr" placeholder="https://" /></div>' +
				'<div class="field"><label>رمز عبور</label><input class="input" id="nu-pass" type="text" dir="ltr" placeholder="حداقل ۸ کاراکتر (خالی = ساخت خودکار)" /></div>' +
				'<div class="field"><label>نقش</label><select class="select" id="nu-role">' +
				roles.map(function (role) {
					return '<option value="' + UI.esc(role.slug) + '">' + UI.esc(role.label) + '</option>';
				}).join('') +
				'</select></div>' +
				'<div class="field"><label>دربارهٔ کاربر</label><textarea class="textarea" id="nu-bio" style="min-height:72px" placeholder="معرفی کوتاه…"></textarea></div>' +
				'<label class="check-row" style="display:flex;align-items:center;gap:8px;margin:4px 0 12px;font-size:12.5px">' +
				'<input type="checkbox" id="nu-notify" checked /><span>ارسال ایمیل اطلاع‌رسانی حساب به کاربر</span></label>' +
				'<button class="btn btn-primary btn-block" id="nu-save">ساخت کاربر</button>',
			onMount: function (sheet, close) {
				var saveButton = sheet.querySelector('#nu-save');

				saveButton.addEventListener('click', async function () {
					saveButton.disabled = true;
					try {
						var result = await API.post('/users', {
							username: sheet.querySelector('#nu-login').value.trim(),
							email: sheet.querySelector('#nu-email').value.trim(),
							password: sheet.querySelector('#nu-pass').value,
							first_name: sheet.querySelector('#nu-first').value.trim(),
							last_name: sheet.querySelector('#nu-last').value.trim(),
							phone: sheet.querySelector('#nu-phone').value.trim(),
							display_name: sheet.querySelector('#nu-display').value.trim(),
							nickname: sheet.querySelector('#nu-nick').value.trim(),
							website: sheet.querySelector('#nu-website').value.trim(),
							description: sheet.querySelector('#nu-bio').value.trim(),
							role: sheet.querySelector('#nu-role').value,
							notify: sheet.querySelector('#nu-notify').checked
						});
						close();
						UI.toast(result && result.generated_password
							? 'کاربر ساخته شد. رمز موقت: ' + result.generated_password
							: 'کاربر ساخته شد', 'ok');
						App.go('users', true);
					} catch (error) {
						UI.toast(error.message, 'err');
						saveButton.disabled = false;
					}
				});
			}
		});
	}

	function userSheet(user, roles) {
		var roleLabel = userRoleLabel(user, roles);
		var phone = String(user.phone || '').replace(/[^\d+]/g, '');

		var contactHtml =
			'<div class="contact-box">' +
			'<div class="card-title">' + Icons.svg('send', 17) + ' ارتباط با کاربر</div>' +
			(user.is_admin ? '<p class="tiny muted">این کاربر مدیر سایت است و به همهٔ بخش‌های پیشخوان دسترسی دارد.</p>' : '') +
			(user.email
				? '<div class="field"><label>ایمیل به ' + UI.esc(user.email) + '</label>' +
					'<input class="input" id="us-mail-subject" placeholder="موضوع پیام" />' +
					'<textarea class="textarea" id="us-mail-body" style="min-height:84px;margin-top:6px" placeholder="متن پیام…"></textarea></div>' +
					'<button class="btn btn-primary btn-block" id="us-mail-send">' + Icons.svg('mail', 16) + ' ارسال ایمیل</button>'
				: '<p class="tiny muted">ایمیلی برای این کاربر ثبت نشده است.</p>') +
			(phone
				? '<div class="contact-row">' +
					'<a class="btn btn-sm" href="sms:' + UI.esc(phone) + '">' + Icons.svg('comment', 15) + ' پیامک</a>' +
					'<a class="btn btn-sm" href="tel:' + UI.esc(phone) + '">' + Icons.svg('phone', 15) + ' تماس</a>' +
					'</div>' +
					'<p class="tiny muted" dir="ltr" style="text-align:center;margin-top:4px">' + UI.esc(phone) + '</p>'
				: '<p class="tiny muted">شماره تلفنی برای این کاربر ثبت نشده است.</p>') +
			'</div>';

		UI.sheet({
			title: user.name,
			html:
				'<div class="row" style="gap:12px;margin-bottom:14px">' +
				'<img class="avatar" src="' + UI.esc(user.avatar) + '" alt="" style="width:56px;height:56px" />' +
				'<div style="min-width:0">' +
				'<div class="title" style="font-weight:700">' + UI.esc(user.name) +
				(user.is_admin ? ' <span class="pill ok">مدیر</span>' : '') + '</div>' +
				'<div class="tiny muted">' + UI.esc(roleLabel) + ' • ' + UI.num(user.posts) + ' نوشته • عضویت ' + UI.relative(user.registered) + '</div>' +
				(user.email ? '<div class="tiny muted" dir="ltr" style="text-align:right">' + UI.esc(user.email) + '</div>' : '') +
				'</div>' +
				'</div>' +

				contactHtml +

				'<div class="field"><label>نقش</label><select class="select" id="us-role">' +
				roles.map(function (role) {
					return '<option value="' + UI.esc(role.slug) + '"' + (role.slug === user.role ? ' selected' : '') + '>' + UI.esc(role.label) + '</option>';
				}).join('') +
				'</select></div>' +
				'<button class="btn btn-block" id="us-save-role">ذخیره نقش</button>' +

				'<div class="card-title" style="margin-top:18px">' + Icons.svg('users', 17) + ' اطلاعات کاربر</div>' +
				'<div class="row" style="gap:8px">' +
				'<div class="field" style="flex:1"><label>نام</label><input class="input" id="us-first" value="' + UI.esc(user.first_name || '') + '" /></div>' +
				'<div class="field" style="flex:1"><label>نام خانوادگی</label><input class="input" id="us-last" value="' + UI.esc(user.last_name || '') + '" /></div>' +
				'</div>' +
				'<div class="field"><label>شماره موبایل</label><input class="input" id="us-phone" type="tel" dir="ltr" inputmode="tel" value="' + UI.esc(user.phone || '') + '" /></div>' +
				'<div class="field"><label>نام نمایشی</label><input class="input" id="us-display" value="' + UI.esc(user.display_name || user.name || '') + '" /></div>' +
				'<div class="field"><label>نام مستعار</label><input class="input" id="us-nick" value="' + UI.esc(user.nickname || '') + '" /></div>' +
				'<div class="field"><label>وب‌سایت</label><input class="input" id="us-website" type="url" dir="ltr" value="' + UI.esc(user.website || '') + '" /></div>' +
				'<div class="field"><label>دربارهٔ کاربر</label><textarea class="textarea" id="us-bio" style="min-height:72px">' + UI.esc(user.description || '') + '</textarea></div>' +
				'<button class="btn btn-block" id="us-save-info">ذخیره اطلاعات کاربر</button>' +

				'<div class="field" style="margin-top:16px"><label>رمز عبور جدید (خالی = ارسال پیوند بازیابی)</label>' +
				'<input class="input" id="us-pass" type="text" dir="ltr" /></div>' +
				'<button class="btn btn-block" id="us-reset">تغییر / ارسال پیوند</button>' +

				'<button class="btn btn-block" id="us-sessions" style="margin-top:10px">بستن همه نشست‌ها</button>' +
				(!user.is_self ? '<button class="btn btn-danger btn-block" id="us-delete" style="margin-top:10px">حذف کاربر</button>' : ''),
			onMount: function (sheet, close) {
				var mailButton = sheet.querySelector('#us-mail-send');

				if (mailButton) {
					mailButton.addEventListener('click', async function () {
						var subject = sheet.querySelector('#us-mail-subject').value.trim();
						var body = sheet.querySelector('#us-mail-body').value.trim();

						if (!subject || !body) {
							UI.toast('موضوع و متن پیام را بنویسید.', 'err');
							return;
						}

						mailButton.disabled = true;
						try {
							var result = await API.post('/users/' + user.id + '/email', { subject: subject, message: body });
							UI.toast(result.message || 'ایمیل ارسال شد', 'ok');
							sheet.querySelector('#us-mail-subject').value = '';
							sheet.querySelector('#us-mail-body').value = '';
						} catch (error) {
							UI.toast(error.message, 'err');
						}
						mailButton.disabled = false;
					});
				}

				sheet.querySelector('#us-save-role').addEventListener('click', async function () {
					try {
						await API.put('/users/' + user.id, { role: sheet.querySelector('#us-role').value });
						UI.toast('نقش ذخیره شد', 'ok');
						close();
						App.go('users', true);
					} catch (error) {
						UI.toast(error.message, 'err');
					}
				});

				var saveInfo = sheet.querySelector('#us-save-info');
				if (saveInfo) {
					saveInfo.addEventListener('click', async function () {
						saveInfo.disabled = true;
						try {
							await API.put('/users/' + user.id, {
								first_name: sheet.querySelector('#us-first').value.trim(),
								last_name: sheet.querySelector('#us-last').value.trim(),
								phone: sheet.querySelector('#us-phone').value.trim(),
								display_name: sheet.querySelector('#us-display').value.trim(),
								nickname: sheet.querySelector('#us-nick').value.trim(),
								website: sheet.querySelector('#us-website').value.trim(),
								description: sheet.querySelector('#us-bio').value.trim()
							});
							UI.toast('اطلاعات کاربر ذخیره شد', 'ok');
							close();
							App.go('users', true);
						} catch (error) {
							UI.toast(error.message, 'err');
							saveInfo.disabled = false;
						}
					});
				}

				sheet.querySelector('#us-reset').addEventListener('click', async function () {
					try {
						var result = await API.post('/users/' + user.id + '/password', {
							password: sheet.querySelector('#us-pass').value
						});
						UI.toast(result.message || 'انجام شد', 'ok');
						close();
					} catch (error) {
						UI.toast(error.message, 'err');
					}
				});

				sheet.querySelector('#us-sessions').addEventListener('click', async function () {
					try {
						await API.post('/users/' + user.id + '/revoke-sessions', {});
						UI.toast('نشست‌ها بسته شد', 'ok');
					} catch (error) {
						UI.toast(error.message, 'err');
					}
				});

				var del = sheet.querySelector('#us-delete');
				if (del) {
					del.addEventListener('click', function () {
						close();
						UI.confirm('کاربر «' + user.name + '» حذف شود؟', async function () {
							try {
								await API.del('/users/' + user.id);
								UI.toast('کاربر حذف شد', 'ok');
								App.go('users', true);
							} catch (error) {
								UI.toast(error.message, 'err');
							}
						}, 'حذف');
					});
				}
			}
		});
	}

	/* ---------- تنظیمات ---------- */

	App.register('settings', async function () {
		var config = await API.get('/config');

		// اگر سرور فیلدی را نفرستد، صفحه نباید با خطا بسته شود.
		config = config || {};
		config.modules = config.modules || {};
		config.telegram = config.telegram || {};
		config.telegram.events = config.telegram.events || [];
		config.license = config.license || {};
		config.events = config.events || [];
		config.quiet_hours = config.quiet_hours || {};
		config.login_guard = config.login_guard || {};
		config.license_toggle = config.license_toggle || {};
		config.allowed_roles = config.allowed_roles || [];
		config.cors_origins = config.cors_origins || [];

		var session = App.session || {};
		var canAdmin = !!(
			session.device && session.device.scope === 'admin' &&
			session.user && session.user.can && session.user.can.admin
		);

		var moduleLabels = {
			content: 'محتوا',
			media: 'رسانه',
			comments: 'دیدگاه‌ها',
			health: 'سلامت و امنیت',
			users: 'کاربران',
			woo: 'ووکامرس',
			plugins: 'افزونه‌ها',
			site: 'سایت و قالب',
			resanyar: 'ارسال و انتشار'
		};

		var events = config.events;
		var selectedEvents = config.telegram.events;

		var themes = [
			{ slug: 'auto', label: 'خودکار', sub: 'مطابق گوشی' },
			{ slug: 'light', label: 'روشن', sub: 'همیشه سفید' },
			{ slug: 'dark', label: 'تیره', sub: 'همیشه شب' }
		];

		var currentTheme = Store.theme();

		var html =
			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('sparkle', 17) + ' ظاهر برنامه</div>' +
			'<div class="theme-grid">' + themes.map(function (item) {
				return '<button class="theme-choice ' + (currentTheme === item.slug ? 'active' : '') + '" data-theme="' + item.slug + '">' +
					'<span class="theme-swatch ' + item.slug + '"></span>' +
					'<strong>' + item.label + '</strong>' +
					'<span class="tiny">' + item.sub + '</span>' +
					'</button>';
			}).join('') + '</div>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('grid', 17) + ' بخش‌های اپ</div>' +
			'<p class="tiny muted" style="margin-bottom:8px">این بخش‌ها از خود سایت خوانده می‌شوند؛ اگر افزونه‌ای روی سایت فعال نباشد، بخشش هم نمایش داده نمی‌شود.</p>' +
			Object.keys(moduleLabels).map(function (key) {
				var report = (App.session && App.session.module_report && App.session.module_report[key]) || {};
				var unavailable = report.available === false;

				return '<label class="row-between small" style="padding:8px 0;border-bottom:1px dashed var(--line);' + (unavailable ? 'opacity:.55' : '') + '">' +
					'<span style="display:flex;flex-direction:column;gap:2px">' +
					'<span>' + moduleLabels[key] + '</span>' +
					(unavailable && report.reason ? '<span class="tiny muted">' + UI.esc(report.reason) + '</span>' : '') +
					'</span>' +
					'<input type="checkbox" data-module="' + key + '"' + (config.modules[key] ? ' checked' : '') +
					(unavailable || !canAdmin ? ' disabled' : '') + ' />' +
					'</label>';
			}).join('') +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">اعلان تلگرام</div>' +
			'<div class="field"><label>توکن ربات ' + (config.telegram.has_token ? '(ذخیره شده: ' + UI.esc(config.telegram.token_hint) + ')' : '') + '</label>' +
			'<input class="input" id="tg-token" dir="ltr" placeholder="' + (config.telegram.has_token ? 'برای تغییر مقدار جدید' : '123456:ABC…') + '" /></div>' +
			'<div class="field"><label>شناسه چت</label><input class="input" id="tg-chat" dir="ltr" value="' + UI.esc(config.telegram.chat_id) + '" /></div>' +
			'<label class="row-between small" style="padding:6px 0"><span>فعال</span><input type="checkbox" id="tg-enabled"' + (config.telegram.enabled ? ' checked' : '') + ' /></label>' +
			'<div class="tiny muted" style="margin:10px 0 6px">رویدادها</div>' +
			'<div class="row" style="flex-wrap:wrap;gap:6px">' +
			events.map(function (event) {
				return '<label class="row tiny" style="gap:6px;border:1px solid var(--line);border-radius:999px;padding:4px 10px">' +
					'<input type="checkbox" data-event="' + event.slug + '"' + (selectedEvents.indexOf(event.slug) > -1 ? ' checked' : '') + ' />' +
					'<span>' + UI.esc(event.label) + '</span></label>';
			}).join('') +
			'</div>' +
			'<button class="btn btn-block" id="tg-test" style="margin-top:10px">ارسال پیام آزمایشی</button>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">ساعت سکوت</div>' +
			'<label class="row-between small"><span>فعال</span><input type="checkbox" id="quiet-enabled"' + (config.quiet_hours.enabled ? ' checked' : '') + ' /></label>' +
			'<div class="row" style="gap:8px;margin-top:8px">' +
			'<input type="time" class="input" id="quiet-from" value="' + UI.esc(config.quiet_hours.from) + '" />' +
			'<input type="time" class="input" id="quiet-to" value="' + UI.esc(config.quiet_hours.to) + '" />' +
			'</div>' +
			'</div>' +

			(canAdmin ? '<div class="card" id="lock-admin-card">' +
				'<div class="card-title">' + Icons.svg('lock', 17) + ' قفل ورود پیشخوان وردپرس</div>' +
				'<label class="row-between small" style="padding:6px 0">' +
				'<span>ورود به پیشخوان فقط از داخل اپ</span>' +
				'<input type="checkbox" id="lock-admin-login"' + (config.lock_admin_login ? ' checked' : '') + (config.lock_admin_login_bypass ? ' disabled' : '') + ' />' +
				'</label>' +
				'<p class="tiny muted" style="line-height:1.9">وقتی روشن باشد، صفحهٔ ورود وردپرس (wp-login.php)، بازیابی رمز و ثبت‌نام از هر مرورگر و هر لینکی بسته می‌شود و نشست‌های مرورگری که از اپ نیامده‌اند هم قطع می‌شوند. ورود از دکمهٔ «ورود به پیشخوان» داخل اپ همچنان کار می‌کند.</p>' +
				(config.lock_admin_login_bypass ? '<div class="notice warn">در فایل wp-config.php ثابت SAITEBAN_ALLOW_ADMIN_LOGIN فعال است؛ تا وقتی آن ثابت را بردارید این قفل اعمال نمی‌شود.</div>' : '') +
				'<div class="tiny muted" style="margin-top:6px">باز کردن اضطراری بدون اپ: در wp-config.php این خط را اضافه کنید:<br><code dir="ltr">define( \'SAITEBAN_ALLOW_ADMIN_LOGIN\', true );</code></div>' +
				'</div>' : '') +

			(canAdmin ? '<div class="card">' +
				'<div class="card-title">اعلان‌های اپ</div>' +
				'<p class="tiny muted" style="margin-bottom:8px">این موارد در اعلان‌های اپ (مثلاً دیدگاه تازه) نمایش داده می‌شوند.</p>' +
				(function () {
					var prefs = config.notification_prefs || {};
					var labels = {
						comment_new: 'دیدگاه تازه',
						update_available: 'به‌روزرسانی موجود',
						connection_error: 'خطای اتصال به سایت'
					};
					return Object.keys(labels).map(function (key) {
						return '<label class="row-between small" style="padding:8px 0;border-bottom:1px dashed var(--line)">' +
							'<span>' + labels[key] + '</span>' +
							'<input type="checkbox" data-pref="' + key + '"' + (prefs[key] ? ' checked' : '') + ' />' +
							'</label>';
					}).join('');
				})() +
				'<button class="btn btn-block btn-sm" id="save-prefs" style="margin-top:10px">ذخیرهٔ اعلان‌ها</button>' +
				'</div>' : '') +

			(canAdmin ? '<button class="btn btn-primary btn-block" id="save-config">ذخیره تنظیمات</button>' : '<p class="tiny muted">برای تغییر تنظیمات، اتصال با دسترسی مدیر لازم است.</p>');

		return {
			html: html,
			title: 'تنظیمات',
			back: true,
			mount: function (root) {
				root.querySelectorAll('[data-theme]').forEach(function (button) {
					button.addEventListener('click', function () {
						var value = button.getAttribute('data-theme');

						Store.setTheme(value);

						root.querySelectorAll('[data-theme]').forEach(function (node) {
							node.classList.toggle('active', node === button);
						});

						UI.toast('ظاهر برنامه عوض شد', 'ok');
					});
				});
				if (canAdmin) {
					var lockAdmin = root.querySelector('#lock-admin-login');

					if (lockAdmin) {
						lockAdmin.addEventListener('change', function () {
							if (!lockAdmin.checked) {
								return;
							}

							lockAdmin.checked = false;
							UI.confirm('با روشن‌کردن این قفل، ورود به پیشخوان وردپرس از مرورگر و همهٔ لینک‌ها بسته می‌شود و فقط از داخل اپ می‌توانید وارد شوید. مطمئنید؟', function () {
								lockAdmin.checked = true;
								UI.toast('برای اعمال، تنظیمات را ذخیره کنید', 'ok');
							}, 'روشن کن');
						});
					}

					root.querySelector('#save-config').addEventListener('click', async function (event) {
						var button = event.currentTarget;
						var modules = {};

						root.querySelectorAll('[data-module]').forEach(function (input) {
							modules[input.getAttribute('data-module')] = input.checked ? 1 : 0;
						});

						var selected = [];
						root.querySelectorAll('[data-event]').forEach(function (input) {
							if (input.checked) {
								selected.push(input.getAttribute('data-event'));
							}
						});

						button.disabled = true;
						button.innerHTML = '<span class="spin"></span> ذخیره…';

						try {
							var lockEl = root.querySelector('#lock-admin-login');

							await API.put('/config', {
								modules: modules,
								lock_admin_login: lockEl ? lockEl.checked : undefined,
								telegram: {
									enabled: root.querySelector('#tg-enabled').checked,
									token: root.querySelector('#tg-token').value.trim(),
									chat_id: root.querySelector('#tg-chat').value.trim(),
									events: selected
								},
								quiet_hours: {
									enabled: root.querySelector('#quiet-enabled').checked,
									from: root.querySelector('#quiet-from').value,
									to: root.querySelector('#quiet-to').value
								}
							});
							UI.toast('تنظیمات ذخیره شد', 'ok');
							App.session = null;
							App.go('settings', true);
						} catch (error) {
							UI.toast(error.message, 'err');
							button.disabled = false;
							button.textContent = 'ذخیره تنظیمات';
						}
					});

					var prefsButton = root.querySelector('#save-prefs');
					if (prefsButton) {
						prefsButton.addEventListener('click', async function () {
							var prefs = {};
							root.querySelectorAll('[data-pref]').forEach(function (input) {
								prefs[input.getAttribute('data-pref')] = input.checked ? 1 : 0;
							});
							prefsButton.disabled = true;
							try {
								await API.put('/config/notification-prefs', { prefs: prefs });
								UI.toast('اعلان‌ها ذخیره شد', 'ok');
							} catch (error) {
								UI.toast(error.message, 'err');
							}
							prefsButton.disabled = false;
						});
					}

				}

				root.querySelector('#tg-test').addEventListener('click', async function () {
					try {
						var result = await API.post('/config/test-telegram', {});
						UI.toast(result.message || 'ارسال شد', 'ok');
					} catch (error) {
						UI.toast(error.message, 'err');
					}
				});
			}
		};
	});

})();
