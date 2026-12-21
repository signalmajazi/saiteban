/* سایت‌بان — ارسال و انتشار: پلتفرم‌ها، قالب، ربات، ارسال، آمار و گزارش‌ها */
(function () {
	'use strict';

	var state = {
		tab: 'home',
		siteType: '',
		postId: 0,
		postQuery: '',
		searched: false,
		posts: [],
		stats: { platform: '', status: '', page: 1 }
	};

	var tabs = [
		{ key: 'home', label: 'پیشخوان', sub: 'نمای کلی وضعیت ارسال', icon: 'home' },
		{ key: 'platforms', label: 'پلتفرم‌های ارسال', sub: 'فعال‌سازی، توکن و کانال‌ها', icon: 'send' },
		{ key: 'general', label: 'تنظیمات عمومی', sub: 'نوع سایت و گزینه‌های کلی', icon: 'sliders' },
		{ key: 'template', label: 'قالب پیام', sub: 'متن، برچسب‌ها و پیش‌نمایش', icon: 'palette' },
		{ key: 'bot', label: 'ربات پیام‌رسان', sub: 'کاربران مجاز، وب‌هوک و پاسخ‌ها', icon: 'bot' },
		{ key: 'send', label: 'ارسال مطلب', sub: 'جست‌وجو و ارسال فوری یا زمان‌بندی‌شده', icon: 'bolt' },
		{ key: 'stats', label: 'آمار ارسال', sub: 'موفق و ناموفق به تفکیک پلتفرم', icon: 'chart' },
		{ key: 'logs', label: 'گزارش‌ها', sub: 'رویدادها و خطاهای ارسال', icon: 'file' }
	];

	function canManage() {
		return !!(
			App.session &&
			App.session.device &&
			App.session.device.scope === 'admin' &&
			App.session.user &&
			App.session.user.can &&
			App.session.user.can.admin
		);
	}

	function adminDisabled() {
		return canManage() ? '' : ' disabled';
	}

	function adminNote() {
		return canManage()
			? ''
			: '<div class="notice warn">فقط دستگاه سطح مدیر می‌تواند تنظیمات ارسال را تغییر دهد؛ این دستگاه فقط مشاهده می‌کند.</div>';
	}

	/* شمارش معکوس ارسال بعدی.
	 * مبنا زمان سرور است (next_send_ts و server_now)؛ اختلاف ساعت گوشی با سرور
	 * یک بار حساب می‌شود و بعد فقط از زمان باقی‌مانده کم می‌شود، پس عدد
	 * هرگز بالا نمی‌رود. */
	function faTime(totalSeconds) {
		var m = Math.floor(totalSeconds / 60);
		var s = totalSeconds % 60;
		var sec = s < 10 ? '۰' + UI.num(s) : UI.num(s);
		return (m > 0 ? UI.num(m) + ' دقیقه و ' : '') + sec + ' ثانیه';
	}

	function countdownBox(detail) {
		if (!detail || !detail.next_send_ts) {
			return '';
		}
		return '<div class="ry-countdown" data-ry-countdown>' +
			Icons.svg('clock', 15) +
			'<span>ارسال بعدی تا <strong data-ry-cd-text>—</strong></span>' +
			'</div>';
	}

	function mountCountdown(root, detail, onDue) {
		var box = root.querySelector('[data-ry-countdown]');
		if (!box || !detail || !detail.next_send_ts) {
			return;
		}

		var target = Number(detail.next_send_ts) * 1000;
		var serverNow = Number(detail.server_now || 0) * 1000;
		var offset = serverNow ? (serverNow - Date.now()) : 0;
		var text = box.querySelector('[data-ry-cd-text]');
		var done = false;
		var timer = null;

		function tick() {
			if (!document.body.contains(box)) {
				clearTimeout(timer);
				return;
			}

			var left = target - (Date.now() + offset);

			if (left <= 0) {
				if (text) {
					text.textContent = 'همین حالا';
				}
				box.classList.add('due');
				if (!done) {
					done = true;
					if (typeof onDue === 'function') {
						setTimeout(onDue, 1800);
					}
				}
				return;
			}

			if (text) {
				text.textContent = faTime(Math.ceil(left / 1000));
			}
			timer = setTimeout(tick, 500);
		}

		tick();
	}

	function go() {
		App.go('resanyar');
	}

	function currentTab() {
		return tabs.filter(function (item) {
			return item.key === state.tab;
		})[0] || tabs[0];
	}

	function tabSeg() {
		var current = currentTab();

		return '<div class="ry-nav" id="ry-tabs">' +
			'<button type="button" class="ry-nav-toggle" data-ry-nav-toggle aria-expanded="false">' +
			'<span class="ry-nav-ico">' + Icons.svg(current.icon, 19) + '</span>' +
			'<span class="ry-nav-label"><em>بخش فعلی</em><strong>' + UI.esc(current.label) + '</strong></span>' +
			'<span class="ry-nav-chev">' + Icons.svg('chevron', 18) + '</span>' +
			'</button>' +
			'<div class="ry-nav-panel" hidden>' + tabs.map(function (item) {
				return '<button type="button" class="ry-nav-item' + (item.key === current.key ? ' active' : '') + '" data-ry-tab="' + item.key + '">' +
					'<span class="ry-nav-ico">' + Icons.svg(item.icon, 18) + '</span>' +
					'<span class="ry-nav-label"><strong>' + UI.esc(item.label) + '</strong><em>' + UI.esc(item.sub) + '</em></span>' +
					(item.key === current.key ? '<span class="ry-nav-dot">' + Icons.svg('check', 16) + '</span>' : '') +
					'</button>';
			}).join('') + '</div>' +
			'</div>';
	}

	function statePill(key, label) {
		var map = { sent: 'ok', queued: 'info', error: 'danger' };
		return '<span class="pill ' + (map[key] || '') + '">' + UI.esc(label || key || '—') + '</span>';
	}

	function levelPill(level, label) {
		var map = { error: 'danger', warning: 'warn', success: 'ok' };
		return '<span class="pill ' + (map[level] || '') + '">' + UI.esc(label || level || '') + '</span>';
	}

	function statCard(icon, value, label) {
		return '<div class="stat-card">' +
			'<span class="stat-icon">' + Icons.svg(icon, 20) + '</span>' +
			'<span class="stat-value">' + UI.num(value) + '</span>' +
			'<span class="stat-label">' + UI.esc(label) + '</span>' +
			'</div>';
	}

	function showRows(title, rows) {
		rows = Array.isArray(rows) ? rows : [];
		UI.sheet({
			title: title,
			html: rows.length
				? '<div class="list">' + rows.map(function (row) {
					return '<div class="list-item">' +
						'<div class="main">' +
						'<div class="title">' + UI.esc(row.name || row.platform || '') + '</div>' +
						'<div class="meta">' + UI.esc(row.message || '') + '</div>' +
						'</div>' +
						'<span class="pill ' + (row.success ? 'ok' : 'danger') + '">' + (row.success ? 'موفق' : 'ناموفق') + '</span>' +
						'</div>';
				}).join('') + '</div>'
				: '<div class="empty">نتیجه‌ای ثبت نشد.</div>'
		});
	}

	/* ================= پیشخوان ================= */

	async function renderHome() {
		var data = await API.get('/resanyar');
		var stats = data.stats || {};

		var html =
			'<div class="stat-grid">' +
			statCard('send', data.enabled_platforms || 0, 'پلتفرم فعال از ' + UI.num(data.total_platforms || 0)) +
			statCard('users', data.channels || 0, 'کانال') +
			statCard('check', stats.success || 0, 'ارسال موفق') +
			statCard('pulse', stats.error || 0, 'ارسال ناموفق') +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('send', 17) + ' پلتفرم‌ها' +
			'<button type="button" class="link" data-ry-tab="platforms">مدیریت</button></div>' +
			'<div class="list">' + (data.platforms || []).map(function (item) {
				return '<div class="list-item">' +
					'<span class="menu-ico" style="font-weight:700">' + UI.esc(item.monogram || '') + '</span>' +
					'<div class="main">' +
					'<div class="title">' + UI.esc(item.name) + '</div>' +
					'<div class="meta"><span>' + (item.key === 'webhook' ? 'وب‌هوک' : UI.num(item.channels || 0) + ' کانال') + '</span></div>' +
					'</div>' +
					'<span class="pill ' + (item.enabled ? 'ok' : '') + '">' + (item.enabled ? 'فعال' : 'غیرفعال') + '</span>' +
					'</div>';
			}).join('') + '</div></div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('comment', 17) + ' ربات' +
			'<button type="button" class="link" data-ry-tab="bot">تنظیمات</button></div>' +
			'<div class="row-between small">' +
			'<span>وضعیت ربات</span>' +
			'<span class="pill ' + (data.bot_enabled ? 'ok' : '') + '">' + (data.bot_enabled ? 'فعال' : 'غیرفعال') + '</span>' +
			'</div>' +
			(data.bot_platform ? '<div class="tiny muted" style="margin-top:6px">پلتفرم ربات: ' + UI.esc(data.bot_platform) + '</div>' : '') +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('pulse', 17) + ' آخرین ارسال‌ها' +
			'<button type="button" class="link" data-ry-tab="stats">همه</button></div>' +
			((data.recent || []).length
				? '<div class="list">' + data.recent.map(function (row) {
					return '<div class="list-item">' +
						'<div class="main">' +
						'<div class="title">' + UI.esc(row.post_title || '—') + '</div>' +
						'<div class="meta"><span>' + UI.esc(row.platform_name || row.platform || '') + '</span><span>' + UI.esc(row.time || '') + '</span></div>' +
						(row.message ? '<div class="tiny muted">' + UI.esc(UI.trim(row.message, 120)) + '</div>' : '') +
						'</div>' +
						statePill(row.status, row.status === 'success' ? 'موفق' : 'ناموفق') +
						'</div>';
				}).join('') + '</div>'
				: UI.empty(Icons.svg('send', 30), 'هنوز ارسالی ثبت نشده است.')) +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('file', 17) + ' آخرین گزارش‌ها' +
			'<button type="button" class="link" data-ry-tab="logs">همه</button></div>' +
			((data.logs || []).length
				? '<div class="list">' + data.logs.slice(0, 5).map(function (row) {
					return '<div class="list-item">' +
						'<div class="main">' +
						'<div class="title" style="font-weight:600">' + UI.esc(UI.trim(row.message, 140)) + '</div>' +
						'<div class="meta"><span>' + UI.esc(row.platform_name || '') + '</span><span>' + UI.esc(row.time_label || '') + '</span></div>' +
						'</div>' +
						levelPill(row.level, row.level_label) +
						'</div>';
				}).join('') + '</div>'
				: UI.empty(Icons.svg('file', 30), 'گزارشی ثبت نشده است.')) +
			'</div>';

		return { html: html, mount: function () {} };
	}

	/* ================= پلتفرم‌ها ================= */

	function channelRow(channel) {
		return '<div class="row" data-ry-channel style="gap:6px;margin-bottom:6px">' +
			'<input class="input" dir="ltr" data-ry-chat placeholder="شناسهٔ کانال یا گفت‌وگو (chat_id)" value="' + UI.esc(channel.chat_id || '') + '"' + adminDisabled() + ' />' +
			'<input class="input" data-ry-chlabel placeholder="نام (اختیاری)" value="' + UI.esc(channel.label || '') + '"' + adminDisabled() + ' />' +
			'<button type="button" class="btn btn-sm btn-ghost" data-ry-remove-channel' + adminDisabled() + '>' + Icons.svg('trash', 15) + '</button>' +
			'</div>';
	}

	function platformCard(row, open) {
		var isHook = !!row.is_webhook;
		var html =
			'<details class="card fold-card ry-platform-fold" data-ry-platform="' + UI.esc(row.key) + '"' + (open ? ' open' : '') + '>' +
			'<summary class="fold-head">' +
			'<span class="fold-title">' + Icons.svg(isHook ? 'link' : 'send', 17) + ' ' + UI.esc(row.name) +
			'<span class="pill ' + (row.enabled ? 'ok' : '') + '">' + (row.enabled ? 'فعال' : 'غیرفعال') + '</span></span>' +
			'<span class="fold-chev">' + Icons.svg('chevron', 18) + '</span>' +
			'</summary>' +
			'<div class="fold-body">' +
			(row.hint ? '<p class="tiny muted" style="margin-bottom:8px">' + UI.esc(row.hint) + '</p>' : '') +
			'<label class="switch-row"><input type="checkbox" data-ry-pf="enabled"' + (row.enabled ? ' checked' : '') + adminDisabled() + ' />' +
			'<span>فعال‌سازی ' + UI.esc(row.name) + '</span></label>' +

			'<div class="field" style="margin-top:8px"><label>' + UI.esc(row.token_label || 'توکن ربات') + '</label>' +
			'<input class="input" dir="ltr" data-ry-pf="token" autocomplete="off" placeholder="' +
			(row.has_token ? 'ذخیره شده: ' + UI.esc(row.token_hint || '') + ' — برای تغییر مقدار جدید' : 'مقدار را وارد کنید') + '"' + adminDisabled() + ' /></div>' +
			(row.has_token
				? '<label class="switch-row"><input type="checkbox" data-ry-pf="clear_token"' + adminDisabled() + ' /><span>پاک‌کردن توکن ذخیره‌شده</span></label>'
				: '') +

			(isHook
				? '<div class="field"><label>آدرس دریافت وب‌هوک</label>' +
					'<input class="input" dir="ltr" data-ry-pf="url" placeholder="https://example.com/..." value="' + UI.esc(row.url || '') + '"' + adminDisabled() + ' /></div>'
				: '<div class="field"><label>کانال‌ها (حداکثر ۲۰)</label>' +
					'<div data-ry-channels>' + (row.channels || []).map(channelRow).join('') + '</div>' +
					'<button type="button" class="btn btn-sm" data-ry-add-channel' + adminDisabled() + '>' + Icons.svg('plus', 15) + ' افزودن کانال</button>' +
					'</div>' +
					'<div class="grid-2">' +
					'<div class="field"><label>فاصلهٔ ارسال (ثانیه)</label>' +
					'<input class="input" type="number" min="0" data-ry-pf="delay" value="' + Number(row.delay || 0) + '"' + adminDisabled() + ' /></div>' +
					'</div>' +
					'<label class="switch-row"><input type="checkbox" data-ry-pf="disable_ssl"' + (row.disable_ssl ? ' checked' : '') + adminDisabled() + ' />' +
					'<span>غیرفعال‌کردن بررسی SSL</span></label>') +

			(row.key === 'telegram'
				? '<label class="switch-row"><input type="checkbox" data-ry-pf="proxy_enabled"' + (row.proxy_enabled ? ' checked' : '') + adminDisabled() + ' />' +
					'<span>استفاده از پروکسی تلگرام</span></label>' +
					'<div class="field"><label>آدرس پروکسی</label>' +
					'<input class="input" dir="ltr" data-ry-pf="proxy_url" placeholder="socks5://127.0.0.1:1080" value="' + UI.esc(row.proxy_url || '') + '"' + adminDisabled() + ' /></div>'
				: '') +

			'<button type="button" class="btn btn-sm btn-block" data-ry-test="' + UI.esc(row.key) + '" style="margin-top:8px"' + adminDisabled() + '>' +
			Icons.svg('pulse', 15) + ' تست اتصال</button>' +
			'</div>' +
			'</details>';

		return html;
	}

	function collectPlatforms(root) {
		var out = {};
		root.querySelectorAll('[data-ry-platform]').forEach(function (card) {
			var key = card.getAttribute('data-ry-platform');
			var row = {};
			card.querySelectorAll('[data-ry-pf]').forEach(function (input) {
				var name = input.getAttribute('data-ry-pf');
				if (input.type === 'checkbox') {
					row[name] = input.checked ? 1 : 0;
				} else {
					row[name] = input.value;
				}
			});
			if (key !== 'webhook') {
				row.channels = [];
				card.querySelectorAll('[data-ry-channel]').forEach(function (line) {
					var chat = line.querySelector('[data-ry-chat]');
					var label = line.querySelector('[data-ry-chlabel]');
					var chatId = chat ? chat.value.trim() : '';
					if (chatId) {
						row.channels.push({ chat_id: chatId, label: label ? label.value.trim() : '' });
					}
				});
			}
			out[key] = row;
		});
		return out;
	}

	async function renderPlatforms() {
		var data = await API.get('/resanyar/settings');
		var platforms = data.platforms || [];

		var html = adminNote() +
			'<div class="row" style="gap:8px;margin-bottom:10px">' +
			'<button type="button" class="btn btn-sm" id="ry-test-all"' + adminDisabled() + '>' + Icons.svg('pulse', 15) + ' تست اتصال همه</button>' +
			'</div>' +
			platforms.map(function (row, index) {
				return platformCard(row, index === 0);
			}).join('') +
			(canManage()
				? '<button type="button" class="btn btn-primary btn-block" id="ry-save-platforms">' + Icons.svg('check', 17) + ' ذخیره پلتفرم‌ها</button>'
				: '');

		return {
			html: html,
			mount: function (root) {
				root.querySelectorAll('[data-ry-add-channel]').forEach(function (btn) {
					btn.addEventListener('click', function () {
						var card = btn.closest('[data-ry-platform]');
						var box = card.querySelector('[data-ry-channels]');
						if (box.querySelectorAll('[data-ry-channel]').length >= 20) {
							UI.toast('حداکثر ۲۰ کانال مجاز است.', 'err');
							return;
						}
						box.insertAdjacentHTML('beforeend', channelRow({}));
					});
				});

				root.addEventListener('click', function (event) {
					var remove = event.target.closest('[data-ry-remove-channel]');
					if (remove) {
						var line = remove.closest('[data-ry-channel]');
						if (line) {
							line.remove();
						}
					}
				});

				root.querySelectorAll('[data-ry-test]').forEach(function (btn) {
					btn.addEventListener('click', async function () {
						btn.disabled = true;
						try {
							var result = await API.post('/resanyar/test-connection', { platform: btn.getAttribute('data-ry-test') });
							showRows('نتیجه تست اتصال', result.results || []);
						} catch (error) {
							UI.toast(error.message, 'err');
						}
						btn.disabled = false;
					});
				});

				var testAll = root.querySelector('#ry-test-all');
				if (testAll) {
					testAll.addEventListener('click', async function () {
						testAll.disabled = true;
						try {
							var result = await API.post('/resanyar/test-connection', { platform: 'all' });
							showRows('نتیجه تست اتصال', result.results || []);
						} catch (error) {
							UI.toast(error.message, 'err');
						}
						testAll.disabled = false;
					});
				}

				var save = root.querySelector('#ry-save-platforms');
				if (save) {
					save.addEventListener('click', async function () {
						save.disabled = true;
						try {
							await API.put('/resanyar/platforms', { platforms: collectPlatforms(root) });
							UI.toast('پلتفرم‌ها ذخیره شد', 'ok');
							API.clearCache();
							go();
						} catch (error) {
							UI.toast(error.message, 'err');
							save.disabled = false;
						}
					});
				}
			}
		};
	}

	/* ================= تنظیمات عمومی ================= */

	async function renderGeneral() {
		var data = await API.get('/resanyar/settings');
		var general = data.general || {};
		var postTypes = (data.meta && data.meta.post_types) || [];
		var selectedTypes = Array.isArray(general.post_types) ? general.post_types : ['post'];

		var html = adminNote() +
			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('file', 17) + ' نوع‌های محتوا</div>' +
			postTypes.map(function (type) {
				return '<label class="switch-row"><input type="checkbox" data-ry-g-type="' + UI.esc(type.slug) + '"' +
					(selectedTypes.indexOf(type.slug) > -1 ? ' checked' : '') + adminDisabled() + ' />' +
					'<span>' + UI.esc(type.label) + ' <span class="tiny muted">(' + UI.esc(type.slug) + ')</span></span></label>';
			}).join('') +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('gear', 17) + ' ارسال</div>' +
			'<div class="field"><label>متن پایانی پیام‌ها</label>' +
			'<textarea class="textarea" id="ry-g-footer"' + adminDisabled() + '>' + UI.esc(general.footer_text || '') + '</textarea></div>' +
			'<div class="field"><label>آدرس سایت</label>' +
			'<input class="input" dir="ltr" id="ry-g-website" placeholder="https://example.com" value="' + UI.esc(general.website_url || '') + '"' + adminDisabled() + ' /></div>' +
			'<div class="field"><label>شکل لینک</label>' +
			'<select class="select" id="ry-g-link"' + adminDisabled() + '>' +
			'<option value="site_id"' + (general.link_format === 'site_id' ? ' selected' : '') + '>آدرس سایت + شناسهٔ عددی</option>' +
			'<option value="wp_short"' + (general.link_format === 'wp_short' ? ' selected' : '') + '>لینک کوتاه وردپرس (?p=)</option>' +
			'<option value="permalink"' + (general.link_format === 'permalink' ? ' selected' : '') + '>لینک کامل و دائمی مطلب</option>' +
			'</select></div>' +
			'<div class="field"><label>حداکثر طول توضیحات (نویسه)</label>' +
			'<input class="input" type="number" min="50" max="4000" id="ry-g-maxdesc" value="' + Number(general.max_description || 1200) + '"' + adminDisabled() + ' /></div>' +
			'<label class="switch-row"><input type="checkbox" id="ry-g-sendimage"' + (general.send_image ? ' checked' : '') + adminDisabled() + ' /><span>ارسال تصویر شاخص</span></label>' +
			'<label class="switch-row"><input type="checkbox" id="ry-g-update"' + (general.send_on_update ? ' checked' : '') + adminDisabled() + ' /><span>ارسال هنگام ویرایش مطلب</span></label>' +
			'<label class="switch-row"><input type="checkbox" id="ry-g-retry"' + (general.retry_enabled ? ' checked' : '') + adminDisabled() + ' /><span>تلاش دوباره در صورت خطا</span></label>' +
			'<div class="field"><label>حداکثر تلاش دوباره</label>' +
			'<input class="input" type="number" min="1" max="10" id="ry-g-retrymax" value="' + Number(general.retry_max || 3) + '"' + adminDisabled() + ' /></div>' +
			'<label class="switch-row"><input type="checkbox" id="ry-g-notify"' + (general.notify_errors ? ' checked' : '') + adminDisabled() + ' /><span>اطلاع‌رسانی خطاها</span></label>' +
			'<label class="switch-row"><input type="checkbox" id="ry-g-debug"' + (general.debug_mode ? ' checked' : '') + adminDisabled() + ' /><span>حالت اشکال‌زدایی</span></label>' +
			'</div>' +
			(canManage()
				? '<button type="button" class="btn btn-primary btn-block" id="ry-save-general">' + Icons.svg('check', 17) + ' ذخیره تنظیمات</button>'
				: '');

		return {
			html: html,
			mount: function (root) {
				var save = root.querySelector('#ry-save-general');
				if (!save) {
					return;
				}
				save.addEventListener('click', async function () {
					save.disabled = true;
					var types = [];
					root.querySelectorAll('[data-ry-g-type]').forEach(function (input) {
						if (input.checked) {
							types.push(input.getAttribute('data-ry-g-type'));
						}
					});
					var generalBody = {
						post_types: types,
						footer_text: root.querySelector('#ry-g-footer').value,
						website_url: root.querySelector('#ry-g-website').value.trim(),
						link_format: root.querySelector('#ry-g-link').value,
						max_description: Number(root.querySelector('#ry-g-maxdesc').value || 1200),
						send_image: root.querySelector('#ry-g-sendimage').checked ? 1 : 0,
						send_on_update: root.querySelector('#ry-g-update').checked ? 1 : 0,
						retry_enabled: root.querySelector('#ry-g-retry').checked ? 1 : 0,
						retry_max: Number(root.querySelector('#ry-g-retrymax').value || 3),
						notify_errors: root.querySelector('#ry-g-notify').checked ? 1 : 0,
						debug_mode: root.querySelector('#ry-g-debug').checked ? 1 : 0
					};
					try {
						await API.put('/resanyar/general', { general: generalBody });
						UI.toast('تنظیمات ذخیره شد', 'ok');
						API.clearCache();
						go();
					} catch (error) {
						UI.toast(error.message, 'err');
						save.disabled = false;
					}
				});
			}
		};
	}

	/* ================= قالب ================= */

	async function renderTemplate() {
		var data = await API.get('/resanyar/settings');
		var meta = data.meta || {};
		var types = meta.site_types || [];
		var current = state.siteType || data.site_type || (types[0] && types[0].key) || 'news';
		var found = false;
		types.forEach(function (item) {
			if (item.key === current) {
				found = true;
			}
		});
		if (!found && types.length) {
			current = types[0].key;
		}

		var templates = data.templates || {};
		var labels = (data.labels && data.labels[current]) || {};
		var labelNames = {};
		(meta.label_items || []).forEach(function (item) {
			labelNames[item.key] = item.label;
		});
		var suggestions = meta.label_suggestions || {};
		var boldTitle = data.general ? data.general.bold_title : 1;
		var placeholders = meta.placeholders || [];

		var html = adminNote() +
			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('grid', 17) + ' نوع سایت</div>' +
			'<div class="chip-row">' + types.map(function (item) {
				return '<button type="button" class="chip ' + (item.key === current ? 'active' : '') + '" data-ry-type="' + UI.esc(item.key) + '">' +
					UI.esc(item.label) + '</button>';
			}).join('') + '</div>' +
			(types.filter(function (item) { return item.key === current; }).map(function (item) {
				return '<p class="tiny muted" style="margin-top:8px">' + UI.esc(item.description || '') + '</p>';
			}).join('')) +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('pen', 17) + ' قالب پیام' +
			(types.length ? '' : '') + '</div>' +
			'<div class="field"><textarea class="textarea" id="ry-tpl" rows="10" style="min-height:220px" dir="auto"' + adminDisabled() + '>' +
			UI.esc(templates[current] || '') + '</textarea></div>' +
			'<label class="switch-row"><input type="checkbox" id="ry-bold"' + (boldTitle ? ' checked' : '') + adminDisabled() + ' /><span>عنوان درشت</span></label>' +
			'<div class="tiny muted" style="margin:8px 0 4px">جای‌نگهدارها را بزنید تا به قالب اضافه شوند:</div>' +
			'<div class="chip-row">' + placeholders.map(function (item) {
				return '<button type="button" class="chip" data-ry-token="' + UI.esc(item.token) + '" title="' + UI.esc(item.label) + '">' +
					UI.esc(item.token) + '</button>';
			}).join('') + '</div>' +
			'<button type="button" class="btn btn-sm btn-block" id="ry-preview" style="margin-top:10px">' + Icons.svg('eye', 15) + ' پیش‌نمایش</button>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('tag', 17) + ' برچسب‌ها</div>' +
			Object.keys(labels).map(function (key) {
				var placeholder = (suggestions[current] && suggestions[current][key]) || '';
				return '<div class="field"><label>' + UI.esc(labelNames[key] || key) + '</label>' +
					'<input class="input" data-ry-label="' + UI.esc(key) + '" value="' + UI.esc(labels[key] || '') + '" placeholder="' + UI.esc(placeholder) + '"' + adminDisabled() + ' /></div>';
			}).join('') +
			'</div>' +
			(canManage()
				? '<button type="button" class="btn btn-primary btn-block" id="ry-save-template">' + Icons.svg('check', 17) + ' ذخیره قالب</button>'
				: '');

		function collectTemplate() {
			var tpl = rootValue('#ry-tpl');
			var labelBody = {};
			rootValueAll('[data-ry-label]').forEach(function (input) {
				labelBody[input.getAttribute('data-ry-label')] = input.value;
			});
			var body = {
				site_type: current,
				templates: {},
				labels: {}
			};
			body.templates[current] = tpl;
			body.labels[current] = labelBody;
			body.bold_title = rootChecked('#ry-bold');
			return body;
		}

		var scopeRoot = null;
		function rootValue(selector) {
			var el = scopeRoot ? scopeRoot.querySelector(selector) : null;
			return el ? el.value : '';
		}
		function rootValueAll(selector) {
			return scopeRoot ? Array.prototype.slice.call(scopeRoot.querySelectorAll(selector)) : [];
		}
		function rootChecked(selector) {
			var el = scopeRoot ? scopeRoot.querySelector(selector) : null;
			return !!(el && el.checked);
		}

		return {
			html: html,
			mount: function (root) {
				scopeRoot = root;
				root.querySelectorAll('[data-ry-type]').forEach(function (btn) {
					btn.addEventListener('click', function () {
						state.siteType = btn.getAttribute('data-ry-type');
						go();
					});
				});
				root.querySelectorAll('[data-ry-token]').forEach(function (btn) {
					btn.addEventListener('click', function () {
						var area = root.querySelector('#ry-tpl');
						if (!area || area.disabled) {
							return;
						}
						var token = btn.getAttribute('data-ry-token');
						var start = area.selectionStart || area.value.length;
						var end = area.selectionEnd || area.value.length;
						area.value = area.value.slice(0, start) + token + area.value.slice(end);
						area.focus();
						area.selectionStart = area.selectionEnd = start + token.length;
					});
				});
				var preview = root.querySelector('#ry-preview');
				if (preview) {
					preview.addEventListener('click', async function () {
						preview.disabled = true;
						var body = collectTemplate();
						try {
							var result = await API.post('/resanyar/preview', {
								post_id: 0,
								site_type: body.site_type,
								template: body.templates[current],
								labels: JSON.stringify(body.labels[current]),
								bold_title: body.bold_title
							});
							UI.sheet({
								title: 'پیش‌نمایش پیام',
								html: '<div class="small" style="white-space:pre-wrap;line-height:1.9">' + UI.esc(result.caption || '') + '</div>' +
									(result.image_url ? '<div class="tiny muted" style="margin-top:8px" dir="ltr">' + UI.esc(result.image_url) + '</div>' : '') +
									'<div class="tiny muted" style="margin-top:8px">' + UI.num(result.length || 0) + ' نویسه</div>'
							});
						} catch (error) {
							UI.toast(error.message, 'err');
						}
						preview.disabled = false;
					});
				}
				var save = root.querySelector('#ry-save-template');
				if (save) {
					save.addEventListener('click', async function () {
						save.disabled = true;
						try {
							var body = collectTemplate();
							await API.put('/resanyar/template', {
								template: body,
								bold_title: body.bold_title
							});
							UI.toast('قالب ذخیره شد', 'ok');
							API.clearCache();
							go();
						} catch (error) {
							UI.toast(error.message, 'err');
							save.disabled = false;
						}
					});
				}
			}
		};
	}

	/* ================= ربات ================= */

	function selectOptions(items, value, emptyLabel) {
		var html = emptyLabel ? '<option value="">' + UI.esc(emptyLabel) + '</option>' : '';
		(items || []).forEach(function (item) {
			var key = String(item.value !== undefined ? item.value : item.slug !== undefined ? item.slug : item.id);
			html += '<option value="' + UI.esc(key) + '"' + (String(value) === key ? ' selected' : '') + '>' + UI.esc(item.label || item.name || key) + '</option>';
		});
		return html;
	}

	async function renderBot() {
		var data = await API.get('/resanyar/settings');
		var bot = data.bot || {};
		var meta = data.meta || {};

		var html = adminNote() +
			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('comment', 17) + ' ربات</div>' +
			'<label class="switch-row"><input type="checkbox" id="ry-b-enabled"' + (bot.enabled ? ' checked' : '') + adminDisabled() + ' /><span>فعال‌سازی ربات</span></label>' +
			'<div class="field"><label>پلتفرم ربات</label>' +
			'<select class="select" id="ry-b-platform"' + adminDisabled() + '>' +
			selectOptions(meta.bot_platforms || [], bot.platform || '', '— انتخاب کنید —') +
			'</select></div>' +
			'<div class="field"><label>شناسهٔ کاربران مجاز (هر خط یک شناسه)</label>' +
			'<textarea class="textarea" id="ry-b-users" dir="ltr"' + adminDisabled() + '>' + UI.esc(bot.allowed_users || '') + '</textarea></div>' +
			'<div class="field"><label>شناسهٔ گفت‌وگوهای مجاز (هر خط یک شناسه)</label>' +
			'<textarea class="textarea" id="ry-b-chats" dir="ltr"' + adminDisabled() + '>' + UI.esc(bot.allowed_chats || '') + '</textarea></div>' +
			(bot.webhook_url
				? '<div class="field"><label>آدرس وب‌هوک</label><input class="input" dir="ltr" readonly value="' + UI.esc(bot.webhook_url) + '" /></div>'
				: '') +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('pen', 17) + ' انتشار از ربات</div>' +
			'<label class="switch-row"><input type="checkbox" id="ry-b-pub"' + (bot.publish_enabled ? ' checked' : '') + adminDisabled() + ' /><span>امکان انتشار مطلب از ربات</span></label>' +
			'<div class="field"><label>نوع محتوا</label>' +
			'<select class="select" id="ry-b-ptype"' + adminDisabled() + '>' +
			selectOptions(bot.post_types || [], bot.publish_post_type || 'post', '') +
			'</select></div>' +
			'<div class="field"><label>طبقه‌بندی</label>' +
			'<select class="select" id="ry-b-tax"' + adminDisabled() + '>' +
			selectOptions(bot.taxonomies || [], bot.publish_taxonomy || '', 'بدون طبقه‌بندی') +
			'</select></div>' +
			'<div class="field"><label>وضعیت انتشار</label>' +
			'<select class="select" id="ry-b-status"' + adminDisabled() + '>' +
			'<option value="draft"' + (bot.publish_status === 'draft' ? ' selected' : '') + '>پیش‌نویس</option>' +
			'<option value="pending"' + (bot.publish_status === 'pending' ? ' selected' : '') + '>در انتظار بررسی</option>' +
			'<option value="publish"' + (bot.publish_status === 'publish' ? ' selected' : '') + '>منتشرشده</option>' +
			'</select></div>' +
			'<div class="field"><label>تعداد دسته‌های نمایش‌داده‌شده</label>' +
			'<input class="input" type="number" min="1" max="40" id="ry-b-cats" value="' + Number(bot.publish_categories || 12) + '"' + adminDisabled() + ' /></div>' +
			'<div class="field"><label>نویسندهٔ مطالب</label>' +
			'<select class="select" id="ry-b-author"' + adminDisabled() + '>' +
			selectOptions((bot.authors || []).map(function (u) { return { value: u.id, label: u.name }; }), bot.author || 0, 'خودکار') +
			'</select></div>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('bell', 17) + ' دیدگاه‌ها</div>' +
			'<label class="switch-row"><input type="checkbox" id="ry-b-comments"' + (bot.comments_enabled ? ' checked' : '') + adminDisabled() + ' /><span>اطلاع‌رسانی دیدگاه‌ها در ربات</span></label>' +
			'<div class="field"><label>روش اطلاع‌رسانی</label>' +
			'<select class="select" id="ry-b-cmode"' + adminDisabled() + '>' +
			'<option value="buttons"' + (bot.comments_mode === 'buttons' ? ' selected' : '') + '>با دکمه‌های تأیید/رد</option>' +
			'<option value="notify"' + (bot.comments_mode === 'notify' ? ' selected' : '') + '>فقط اطلاع‌رسانی</option>' +
			'</select></div>' +
			'<div class="field"><label>وضعیت دیدگاه‌های ارسالی</label>' +
			'<select class="select" id="ry-b-cstatus"' + adminDisabled() + '>' +
			'<option value="all"' + (bot.comments_status === 'all' ? ' selected' : '') + '>همه</option>' +
			'<option value="pending"' + (bot.comments_status === 'pending' ? ' selected' : '') + '>در انتظار تأیید</option>' +
			'</select></div>' +
			'</div>' +
			(canManage()
				? '<button type="button" class="btn btn-primary btn-block" id="ry-save-bot">' + Icons.svg('check', 17) + ' ذخیره ربات</button>' +
					'<div class="card" style="margin-top:12px">' +
					'<div class="card-title">' + Icons.svg('bolt', 17) + ' عملیات وب‌هوک</div>' +
					'<div class="row" style="flex-wrap:wrap;gap:8px">' +
					'<button type="button" class="btn btn-sm" data-ry-bot="status">بررسی وضعیت</button>' +
					'<button type="button" class="btn btn-sm" data-ry-bot="set">ثبت وب‌هوک</button>' +
					'<button type="button" class="btn btn-sm btn-danger" data-ry-bot="delete">حذف وب‌هوک</button>' +
					'<button type="button" class="btn btn-sm" data-ry-bot="test">تست ربات</button>' +
					'<button type="button" class="btn btn-sm" data-ry-bot="sendmenu">ارسال منوی دکمه‌ای</button>' +
					'<button type="button" class="btn btn-sm" data-ry-bot="testcomment">تست دیدگاه</button>' +
					'</div></div>'
				: '');

		return {
			html: html,
			mount: function (root) {
				var save = root.querySelector('#ry-save-bot');
				if (save) {
					save.addEventListener('click', async function () {
						save.disabled = true;
						var body = {
							enabled: root.querySelector('#ry-b-enabled').checked ? 1 : 0,
							platform: root.querySelector('#ry-b-platform').value,
							allowed_users: root.querySelector('#ry-b-users').value,
							allowed_chats: root.querySelector('#ry-b-chats').value,
							publish_enabled: root.querySelector('#ry-b-pub').checked ? 1 : 0,
							publish_post_type: root.querySelector('#ry-b-ptype').value,
							publish_taxonomy: root.querySelector('#ry-b-tax').value,
							publish_status: root.querySelector('#ry-b-status').value,
							publish_categories: Number(root.querySelector('#ry-b-cats').value || 12),
							author: Number(root.querySelector('#ry-b-author').value || 0),
							comments_enabled: root.querySelector('#ry-b-comments').checked ? 1 : 0,
							comments_mode: root.querySelector('#ry-b-cmode').value,
							comments_status: root.querySelector('#ry-b-cstatus').value
						};
						try {
							await API.put('/resanyar/bot', { bot: body });
							UI.toast('تنظیمات ربات ذخیره شد', 'ok');
							API.clearCache();
							go();
						} catch (error) {
							UI.toast(error.message, 'err');
							save.disabled = false;
						}
					});
				}

				root.querySelectorAll('[data-ry-bot]').forEach(function (btn) {
					btn.addEventListener('click', async function () {
						var op = btn.getAttribute('data-ry-bot');
						btn.disabled = true;
						try {
							var result = await API.post('/resanyar/bot/action', { op: op });
							showRows('نتیجه عملیات ربات', result.rows || []);
						} catch (error) {
							UI.toast(error.message, 'err');
						}
						btn.disabled = false;
					});
				});
			}
		};
	}

	/* ================= ارسال ================= */

	function sendResultRows(result) {
		return (result.results || []).map(function (row) {
			return { name: row.name || row.platform, success: !!row.success, message: row.message };
		});
	}

	async function renderSend() {
		var html = '';
		var detail = null;

		if (state.postId) {
			try {
				detail = await API.get('/resanyar/posts/' + state.postId);
			} catch (error) {
				detail = null;
				state.postId = 0;
			}
		}

		if (detail) {
			var disabled = adminDisabled();
			html +=
				'<div class="card">' +
				'<div class="card-title">' + Icons.svg('send', 17) + ' ' + UI.esc(detail.title || 'مطلب') + '</div>' +
				'<div class="tiny muted" style="margin-bottom:8px">' + UI.esc(detail.date || '') + ' — ' +
				UI.esc(detail.status === 'publish' ? 'منتشرشده' : detail.status) + '</div>' +
				(detail.supports
					? '<div class="list">' + (detail.platforms || []).map(function (row) {
						return '<div class="list-item">' +
							'<label class="row" style="gap:8px;flex:1;min-width:0">' +
							'<input type="checkbox" data-ry-plat="' + UI.esc(row.key) + '"' + (row.active ? ' checked' : '') + disabled + ' />' +
							'<div class="main" style="min-width:0">' +
							'<div class="title">' + UI.esc(row.name) + '</div>' +
							(row.note ? '<div class="meta"><span>' + UI.esc(row.note) + '</span></div>' : '') +
							'</div>' +
							'</label>' +
							statePill(row.state, row.label) +
							'<button type="button" class="btn btn-sm" data-ry-test-send="' + UI.esc(row.key) + '"' + disabled + '>تست</button>' +
							'</div>';
					}).join('') + '</div>'
					: '<div class="notice">این نوع محتوا در تنظیمات ارسال فعال نیست.</div>') +
				'</div>' +
				'<div class="card">' +
				'<div class="card-title">' + Icons.svg('calendar', 17) + ' زمان‌بندی</div>' +
				'<div class="field"><label>زمان ارسال (خالی = ارسال فوری)</label>' +
				'<input class="input" type="datetime-local" id="ry-schedule" value="' + UI.esc(detail.schedule_at || '') + '"' + disabled + ' /></div>' +
				countdownBox(detail) +
				(detail.can_send
					? '<button type="button" class="btn btn-sm btn-block" id="ry-save-schedule">' + Icons.svg('calendar', 15) + ' ذخیره پلتفرم‌ها و زمان‌بندی</button>' +
						'<button type="button" class="btn btn-primary btn-block" id="ry-send-now" style="margin-top:8px">' + Icons.svg('send', 16) + ' ارسال فوری به همه</button>'
					: '') +
				'<button type="button" class="btn btn-ghost btn-block" id="ry-back-posts" style="margin-top:8px">بازگشت به فهرست مطالب</button>' +
				'</div>';
		} else {
			html +=
				'<div class="search"><input class="input" id="ry-post-q" placeholder="جست‌وجوی مطلب برای ارسال…" value="' + UI.esc(state.postQuery) + '" /></div>' +
				'<button type="button" class="btn btn-primary btn-block" id="ry-post-search" style="margin-bottom:10px">' + Icons.svg('search', 16) + ' جست‌وجو</button>';

			if (state.searched) {
				html += (state.posts || []).length
					? '<div class="list">' + state.posts.map(function (item) {
						return '<div class="list-item" data-ry-post="' + item.id + '">' +
							'<div class="main">' +
							'<div class="title">' + UI.esc(item.title || '—') + '</div>' +
							'<div class="meta"><span>' + UI.esc(item.date || '') + '</span></div>' +
							'</div>' +
							Icons.svg('send', 16) +
							'</div>';
					}).join('') + '</div>'
					: UI.empty(Icons.svg('search', 30), 'مطلبی پیدا نشد.');
			} else {
				html += '<p class="tiny muted">نام مطلب را جست‌وجو کنید و سپس پلتفرم‌ها و زمان ارسال را انتخاب کنید.</p>';
			}
		}

		return {
			html: html,
			mount: function (root) {
				var searchBtn = root.querySelector('#ry-post-search');
				if (searchBtn) {
					searchBtn.addEventListener('click', async function () {
						state.postQuery = (root.querySelector('#ry-post-q').value || '').trim();
						searchBtn.disabled = true;
						try {
							var result = await API.get('/resanyar/posts', { s: state.postQuery });
							state.posts = result.items || [];
							state.searched = true;
							go();
						} catch (error) {
							UI.toast(error.message, 'err');
							searchBtn.disabled = false;
						}
					});
				}
				root.querySelectorAll('[data-ry-post]').forEach(function (item) {
					item.addEventListener('click', function () {
						state.postId = Number(item.getAttribute('data-ry-post'));
						go();
					});
				});
				var back = root.querySelector('#ry-back-posts');
				if (back) {
					back.addEventListener('click', function () {
						state.postId = 0;
						go();
					});
				}

				function selectedPlatforms() {
					var map = {};
					root.querySelectorAll('[data-ry-plat]').forEach(function (input) {
						map[input.getAttribute('data-ry-plat')] = input.checked ? 1 : 0;
					});
					return map;
				}

				if (detail) {
					mountCountdown(root, detail, function () {
						API.clearCache();
						go();
					});
				}

				var saveSchedule = root.querySelector('#ry-save-schedule');
				if (saveSchedule) {
					saveSchedule.addEventListener('click', async function () {
						saveSchedule.disabled = true;
						try {
							await API.post('/resanyar/posts/' + state.postId + '/schedule', {
								platforms: selectedPlatforms(),
								schedule_at: root.querySelector('#ry-schedule').value || ''
							});
							UI.toast('زمان‌بندی ذخیره شد', 'ok');
							API.clearCache();
							go();
						} catch (error) {
							UI.toast(error.message, 'err');
							saveSchedule.disabled = false;
						}
					});
				}

				var sendNow = root.querySelector('#ry-send-now');
				if (sendNow) {
					sendNow.addEventListener('click', function () {
						UI.confirm('مطلب به همهٔ پلتفرم‌های فعال ارسال شود؟', async function () {
							try {
								var result = await API.post('/resanyar/send', { post_id: state.postId, platform: 'all' });
								showRows('نتیجه ارسال', sendResultRows(result));
								API.clearCache();
								go();
							} catch (error) {
								UI.toast(error.message, 'err');
							}
						}, 'ارسال');
					});
				}

				root.querySelectorAll('[data-ry-test-send]').forEach(function (btn) {
					btn.addEventListener('click', async function () {
						btn.disabled = true;
						try {
							var result = await API.post('/resanyar/test-send', {
								post_id: state.postId,
								platform: btn.getAttribute('data-ry-test-send')
							});
							UI.toast(result.message || 'پیام آزمایشی ارسال شد', 'ok');
						} catch (error) {
							UI.toast(error.message, 'err');
						}
						btn.disabled = false;
					});
				});
			}
		};
	}

	/* ================= آمار ================= */

	async function renderStats() {
		var data = await API.get('/resanyar/stats', {
			platform: state.stats.platform,
			status: state.stats.status,
			page: state.stats.page,
			per_page: 20
		});
		var totals = data.totals || {};
		var platforms = data.platforms || {};

		var html =
			'<div class="stat-grid">' +
			statCard('check', totals.success || 0, 'ارسال موفق') +
			statCard('pulse', totals.error || 0, 'ارسال ناموفق') +
			statCard('send', data.total || 0, 'کل ردیف‌ها') +
			'</div>' +

			'<div class="seg">' +
			'<button type="button" class="' + (!state.stats.platform ? 'active' : '') + '" data-ry-stat-platform="">همه پلتفرم‌ها</button>' +
			Object.keys(platforms).map(function (key) {
				return '<button type="button" class="' + (state.stats.platform === key ? 'active' : '') + '" data-ry-stat-platform="' + UI.esc(key) + '">' +
					UI.esc(platforms[key]) + '</button>';
			}).join('') +
			'</div>' +
			'<div class="seg">' +
			'<button type="button" class="' + (!state.stats.status ? 'active' : '') + '" data-ry-stat-status="">همه</button>' +
			'<button type="button" class="' + (state.stats.status === 'success' ? 'active' : '') + '" data-ry-stat-status="success">موفق</button>' +
			'<button type="button" class="' + (state.stats.status === 'error' ? 'active' : '') + '" data-ry-stat-status="error">ناموفق</button>' +
			'</div>' +

			((data.items || []).length
				? '<div class="list">' + data.items.map(function (row) {
					return '<div class="list-item">' +
						'<div class="main">' +
						'<div class="title">' + UI.esc(row.post_title || '—') + '</div>' +
						'<div class="meta"><span>' + UI.esc(row.platform_name || row.platform || '') + '</span><span>' + UI.esc(row.time || '') + '</span></div>' +
						(row.message ? '<div class="tiny muted">' + UI.esc(UI.trim(row.message, 140)) + '</div>' : '') +
						'</div>' +
						statePill(row.status, row.status === 'success' ? 'موفق' : 'ناموفق') +
						'</div>';
				}).join('') + '</div>'
				: UI.empty(Icons.svg('chart', 30), 'آماری با این فیلترها ثبت نشده است.')) +

			((data.pages || 1) > 1
				? '<div class="row" style="gap:8px;margin-top:10px">' +
					'<button type="button" class="btn btn-sm" id="ry-stat-prev"' + (state.stats.page <= 1 ? ' disabled' : '') + '>قبلی</button>' +
					'<span class="tiny muted" style="flex:1;text-align:center">صفحه ' + UI.num(data.page) + ' از ' + UI.num(data.pages) + '</span>' +
					'<button type="button" class="btn btn-sm" id="ry-stat-next"' + (state.stats.page >= data.pages ? ' disabled' : '') + '>بعدی</button>' +
					'</div>'
				: '') +
			(canManage()
				? '<button type="button" class="btn btn-sm btn-danger btn-block" id="ry-clear-stats" style="margin-top:10px">' + Icons.svg('trash', 15) + ' پاک‌کردن آمار</button>'
				: '');

		return {
			html: html,
			mount: function (root) {
				root.querySelectorAll('[data-ry-stat-platform]').forEach(function (btn) {
					btn.addEventListener('click', function () {
						state.stats.platform = btn.getAttribute('data-ry-stat-platform');
						state.stats.page = 1;
						go();
					});
				});
				root.querySelectorAll('[data-ry-stat-status]').forEach(function (btn) {
					btn.addEventListener('click', function () {
						state.stats.status = btn.getAttribute('data-ry-stat-status');
						state.stats.page = 1;
						go();
					});
				});
				var prev = root.querySelector('#ry-stat-prev');
				if (prev) {
					prev.addEventListener('click', function () {
						state.stats.page = Math.max(1, state.stats.page - 1);
						go();
					});
				}
				var next = root.querySelector('#ry-stat-next');
				if (next) {
					next.addEventListener('click', function () {
						state.stats.page = state.stats.page + 1;
						go();
					});
				}
				var clear = root.querySelector('#ry-clear-stats');
				if (clear) {
					clear.addEventListener('click', function () {
						UI.confirm('همهٔ آمار ارسال پاک شود؟', async function () {
							try {
								await API.post('/resanyar/stats/clear', {});
								UI.toast('آمار پاک شد', 'ok');
								state.stats.page = 1;
								API.clearCache();
								go();
							} catch (error) {
								UI.toast(error.message, 'err');
							}
						}, 'پاک‌کردن');
					});
				}
			}
		};
	}

	/* ================= گزارش‌ها ================= */

	async function renderLogs() {
		var data = await API.get('/resanyar/logs');
		var html =
			'<div class="tiny muted" style="margin-bottom:8px">' + UI.num(data.total || 0) + ' گزارش ذخیره شده' +
			((data.total || 0) > (data.items || []).length ? ' (نمایش ' + UI.num((data.items || []).length) + ' مورد آخر)' : '') + '</div>' +
			((data.items || []).length
				? '<div class="list">' + data.items.map(function (row) {
					return '<div class="list-item">' +
						'<div class="main">' +
						'<div class="title" style="font-weight:600">' + UI.esc(row.message || '') + '</div>' +
						'<div class="meta"><span>' + UI.esc(row.platform_name || '') + '</span><span>' + UI.esc(row.time_label || '') + '</span></div>' +
						'</div>' +
						levelPill(row.level, row.level_label) +
						'</div>';
				}).join('') + '</div>'
				: UI.empty(Icons.svg('file', 30), 'گزارشی ثبت نشده است.')) +
			(canManage()
				? '<button type="button" class="btn btn-sm btn-danger btn-block" id="ry-clear-logs" style="margin-top:10px">' + Icons.svg('trash', 15) + ' پاک‌کردن گزارش‌ها</button>'
				: '');

		return {
			html: html,
			mount: function (root) {
				var clear = root.querySelector('#ry-clear-logs');
				if (clear) {
					clear.addEventListener('click', function () {
						UI.confirm('همهٔ گزارش‌های ارسال پاک شود؟', async function () {
							try {
								await API.post('/resanyar/logs/clear', {});
								UI.toast('گزارش‌ها پاک شد', 'ok');
								API.clearCache();
								go();
							} catch (error) {
								UI.toast(error.message, 'err');
							}
						}, 'پاک‌کردن');
					});
				}
			}
		};
	}

	/* ================= صفحه اصلی ارسال و انتشار ================= */

	App.register('resanyar', async function () {
		if (!App.module('resanyar')) {
			return { html: UI.empty(Icons.svg('send', 30), 'بخش ارسال و انتشار خاموش است.'), title: 'ارسال و انتشار' };
		}

		var page;
		try {
			if (state.tab === 'platforms') {
				page = await renderPlatforms();
			} else if (state.tab === 'general') {
				page = await renderGeneral();
			} else if (state.tab === 'template') {
				page = await renderTemplate();
			} else if (state.tab === 'bot') {
				page = await renderBot();
			} else if (state.tab === 'send') {
				page = await renderSend();
			} else if (state.tab === 'stats') {
				page = await renderStats();
			} else if (state.tab === 'logs') {
				page = await renderLogs();
			} else {
				page = await renderHome();
			}
		} catch (error) {
			return {
				html: tabSeg() + '<div class="notice err">' + UI.esc(error.message || 'خطا در دریافت اطلاعات ارسال') + '</div>',
				title: 'ارسال و انتشار',
				mount: bindTabs
			};
		}

		return {
			html: tabSeg() + page.html,
			title: 'ارسال و انتشار',
			mount: function (root) {
				bindTabs(root);
				if (typeof page.mount === 'function') {
					page.mount(root);
				}
			}
		};
	});

	function bindTabs(root) {
		var nav = root.querySelector('#ry-tabs');
		var toggle = root.querySelector('[data-ry-nav-toggle]');

		if (nav && toggle) {
			toggle.addEventListener('click', function () {
				var panel = nav.querySelector('.ry-nav-panel');
				var open = !nav.classList.contains('open');

				nav.classList.toggle('open', open);
				toggle.setAttribute('aria-expanded', open ? 'true' : 'false');

				if (panel) {
					panel.hidden = !open;
				}
			});
		}

		root.querySelectorAll('[data-ry-tab]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				state.tab = btn.getAttribute('data-ry-tab');
				if (state.tab !== 'send') {
					state.postId = 0;
				}
				go();
			});
		});
	}

	/* ================= کارت ارسال در ویرایشگر نوشته ================= */

	App.resanyarEditor = async function (host, postId, postType) {
		if (!host || !postId || !App.module('resanyar')) {
			return;
		}

		var detail;
		try {
			detail = await API.get('/resanyar/posts/' + postId);
		} catch (error) {
			return;
		}
		if (!detail || !detail.supports) {
			return;
		}

		var disabled = adminDisabled();
		var stateMap = { sent: 'ok', queued: 'info', error: 'danger' };

		host.innerHTML =
			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('send', 18) + ' ارسال با پیام‌رسان‌ها</div>' +
			(adminNote()) +
			'<div class="list">' + (detail.platforms || []).map(function (row) {
				return '<div class="list-item">' +
					'<label class="row" style="gap:8px;flex:1;min-width:0">' +
					'<input type="checkbox" data-ry-ed-plat="' + UI.esc(row.key) + '"' + (row.active ? ' checked' : '') + disabled + ' />' +
					'<div class="main" style="min-width:0">' +
					'<div class="title">' + UI.esc(row.name) + '</div>' +
					(!row.enabled ? '<div class="meta"><span>در تنظیمات ارسال غیرفعال است</span></div>' : '') +
					(row.note ? '<div class="meta"><span>' + UI.esc(row.note) + '</span></div>' : '') +
					'</div>' +
					'</label>' +
					'<span class="pill ' + (stateMap[row.state] || '') + '">' + UI.esc(row.label || row.state || '') + '</span>' +
					'</div>';
			}).join('') + '</div>' +
			'<div class="field" style="margin-top:8px"><label>زمان ارسال دلخواه</label>' +
			'<input class="input" type="datetime-local" data-ry-ed-schedule value="' + UI.esc(detail.schedule_at || '') + '"' + disabled + ' /></div>' +
			countdownBox(detail) +
			(detail.can_send
				? '<button type="button" class="btn btn-sm btn-block" data-ry-ed-save>' + Icons.svg('calendar', 15) + ' ذخیره زمان‌بندی و پلتفرم‌ها</button>' +
					'<button type="button" class="btn btn-primary btn-sm btn-block" data-ry-ed-send style="margin-top:8px">' + Icons.svg('send', 15) + ' ارسال فوری به همه</button>'
				: '') +
			'</div>';

		function selected() {
			var map = {};
			host.querySelectorAll('[data-ry-ed-plat]').forEach(function (input) {
				map[input.getAttribute('data-ry-ed-plat')] = input.checked ? 1 : 0;
			});
			return map;
		}

		mountCountdown(host, detail, function () {
			API.clearCache();
			refresh();
		});

		function refresh() {
			host.innerHTML = '';
			App.resanyarEditor(host, postId, postType);
		}

		var save = host.querySelector('[data-ry-ed-save]');
		if (save) {
			save.addEventListener('click', async function () {
				save.disabled = true;
				try {
					await API.post('/resanyar/posts/' + postId + '/schedule', {
						platforms: selected(),
						schedule_at: host.querySelector('[data-ry-ed-schedule]').value || ''
					});
					UI.toast('زمان‌بندی ارسال ذخیره شد', 'ok');
					API.clearCache();
					refresh();
				} catch (error) {
					UI.toast(error.message, 'err');
					save.disabled = false;
				}
			});
		}

		var send = host.querySelector('[data-ry-ed-send]');
		if (send) {
			send.addEventListener('click', function () {
				UI.confirm('این مطلب به همهٔ پلتفرم‌های فعال ارسال شود؟', async function () {
					try {
						var result = await API.post('/resanyar/send', { post_id: postId, platform: 'all' });
						showRows('نتیجه ارسال', sendResultRows(result));
						API.clearCache();
						refresh();
					} catch (error) {
						UI.toast(error.message, 'err');
					}
				}, 'ارسال');
			});
		}
	};
})();
