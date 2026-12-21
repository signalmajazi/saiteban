/* سایت‌بان — فروشگاه: کوپن، مشتری، دیدگاه، گزارش، تنظیمات و ویرایش کامل محصول */
(function () {
	'use strict';

	function noWoo() {
		return { html: UI.empty('🛒', 'ووکامرس نصب نیست.'), title: 'فروشگاه' };
	}

	function symbol() {
		return (App.session.site && App.session.site.currency_symbol) || '';
	}

	function chipList(items, selected, key) {
		return '<div class="chip-row">' + items.map(function (item) {
			var id = Number(item.id || 0);
			var on = selected.indexOf(id) !== -1;
			return '<button type="button" class="chip' + (on ? ' active' : '') + '" data-' + key + '="' + id + '">' +
				UI.esc(item.name) + (item.count ? ' <span class="tiny muted">' + UI.num(item.count) + '</span>' : '') + '</button>';
		}).join('') + '</div>';
	}

	/* ================= کوپن‌ها ================= */

	var couponSearch = '';

	App.register('coupons', async function () {
		if (!App.module('woo')) {
			return noWoo();
		}

		var data = await API.get('/woo/coupons', { search: couponSearch, per_page: 30 });
		var typeLabels = { fixed_cart: 'تخفیف مبلغ سبد', percent: 'درصدی', fixed_product: 'مبلغ ثابت محصول' };

		var html =
			'<button class="btn btn-primary btn-block" id="new-coupon" style="margin-bottom:10px">' + Icons.svg('plus', 16) + ' کوپن جدید</button>' +
			'<div class="search"><input class="input" id="coupon-search" placeholder="جست‌وجوی کد کوپن" value="' + UI.esc(couponSearch) + '" /></div>';

		if (!data.items.length) {
			html += UI.empty('🎟', 'کوپنی پیدا نشد.');
		} else {
			html += '<div class="list">' + data.items.map(function (item) {
				var amount = Number(item.amount || 0);
				var value = item.discount_type === 'percent' ? UI.num(amount) + '٪' : UI.money(amount, symbol());
				var expired = item.date_expires && item.date_expires < new Date().toISOString().slice(0, 10);
				return '<div class="list-item" data-coupon="' + item.id + '">' +
					'<div class="main">' +
					'<div class="title" dir="ltr" style="text-align:right">' + UI.esc(item.code) + '</div>' +
					'<div class="meta"><span>' + UI.esc(typeLabels[item.discount_type] || item.discount_type) + '</span><span>' + value + '</span></div>' +
					'</div>' +
					'<span class="pill ' + (expired ? 'danger' : 'ok') + '">' +
					(expired ? 'منقضی' : UI.num(item.used_by_count) + ' استفاده') + '</span>' +
					'</div>';
			}).join('') + '</div>';
		}

		return {
			html: html,
			title: 'کوپن‌ها',
			mount: function (root) {
				root.querySelector('#new-coupon').addEventListener('click', function () {
					couponSheet(null);
				});
				var search = root.querySelector('#coupon-search');
				search.addEventListener('input', UI.debounce(function () {
					couponSearch = search.value.trim();
					App.go('coupons');
				}, 500));
				root.querySelectorAll('[data-coupon]').forEach(function (item) {
					item.addEventListener('click', async function () {
						try {
							var coupon = await API.get('/woo/coupons/' + item.getAttribute('data-coupon'));
							couponSheet(coupon);
						} catch (error) {
							UI.toast(error.message, 'err');
						}
					});
				});
			}
		};
	});

	function couponSheet(coupon) {
		var editing = Boolean(coupon && coupon.id);
		var c = coupon || {
			code: '', description: '', discount_type: 'fixed_cart', amount: 0,
			free_shipping: false, individual_use: false, date_expires: '',
			usage_limit: 0, usage_limit_per_user: 0, minimum_amount: '', maximum_amount: '',
			email_restrictions: []
		};

		var types = [
			{ slug: 'fixed_cart', label: 'مبلغ ثابت روی سبد' },
			{ slug: 'percent', label: 'درصدی' },
			{ slug: 'fixed_product', label: 'مبلغ ثابت روی محصول' }
		];

		UI.sheet({
			title: editing ? 'ویرایش کوپن' : 'کوپن جدید',
			html:
				'<div class="field"><label>کد کوپن</label><input class="input" id="cp-code" dir="ltr" value="' + UI.esc(c.code) + '" /></div>' +
				'<div class="field"><label>نوع تخفیف</label><select class="input" id="cp-type">' +
				types.map(function (t) {
					return '<option value="' + t.slug + '"' + (c.discount_type === t.slug ? ' selected' : '') + '>' + t.label + '</option>';
				}).join('') +
				'</select></div>' +
				'<div class="field"><label>مقدار</label><input class="input" id="cp-amount" inputmode="decimal" value="' + UI.esc(c.amount) + '" /></div>' +
				'<div class="field"><label>توضیح</label><input class="input" id="cp-desc" value="' + UI.esc(c.description || '') + '" /></div>' +
				'<div class="field"><label>تاریخ انقضا (خالی = بدون انقضا)</label><input class="input" id="cp-expires" type="date" value="' + UI.esc(c.date_expires || '') + '" /></div>' +
				'<div class="row" style="gap:10px">' +
				'<div class="field" style="flex:1"><label>سقف استفاده کلی</label><input class="input" id="cp-limit" inputmode="numeric" value="' + UI.esc(c.usage_limit || 0) + '" /></div>' +
				'<div class="field" style="flex:1"><label>سقف هر کاربر</label><input class="input" id="cp-limit-user" inputmode="numeric" value="' + UI.esc(c.usage_limit_per_user || 0) + '" /></div>' +
				'</div>' +
				'<div class="row" style="gap:10px">' +
				'<div class="field" style="flex:1"><label>حداقل مبلغ سبد</label><input class="input" id="cp-min" inputmode="decimal" value="' + UI.esc(c.minimum_amount || '') + '" /></div>' +
				'<div class="field" style="flex:1"><label>حداکثر مبلغ سبد</label><input class="input" id="cp-max" inputmode="decimal" value="' + UI.esc(c.maximum_amount || '') + '" /></div>' +
				'</div>' +
				'<div class="field"><label>ایمیل‌های مجاز (با ویرگول جدا کنید، خالی = همه)</label><input class="input" id="cp-emails" dir="ltr" value="' + UI.esc((c.email_restrictions || []).join(', ')) + '" /></div>' +
				'<label class="check-row"><input type="checkbox" id="cp-free"' + (c.free_shipping ? ' checked' : '') + ' /> ارسال رایگان</label>' +
				'<label class="check-row"><input type="checkbox" id="cp-individual"' + (c.individual_use ? ' checked' : '') + ' /> فقط به‌تنهایی قابل استفاده باشد</label>' +
				'<button class="btn btn-primary btn-block" id="cp-save" style="margin-top:12px">' + (editing ? 'ذخیره تغییرات' : 'ساخت کوپن') + '</button>' +
				(editing ? '<button class="btn btn-danger btn-block" id="cp-delete" style="margin-top:8px">' + Icons.svg('trash', 15) + ' حذف کوپن</button>' : ''),
			onMount: function (root, close) {
				var save = root.querySelector('#cp-save');

				save.addEventListener('click', async function () {
					var code = root.querySelector('#cp-code').value.trim();
					if (!code) {
						UI.toast('کد کوپن لازم است', 'err');
						return;
					}
					var payload = {
						code: code,
						discount_type: root.querySelector('#cp-type').value,
						amount: root.querySelector('#cp-amount').value,
						description: root.querySelector('#cp-desc').value,
						date_expires: root.querySelector('#cp-expires').value,
						usage_limit: Number(root.querySelector('#cp-limit').value || 0),
						usage_limit_per_user: Number(root.querySelector('#cp-limit-user').value || 0),
						minimum_amount: root.querySelector('#cp-min').value,
						maximum_amount: root.querySelector('#cp-max').value,
						email_restrictions: root.querySelector('#cp-emails').value,
						free_shipping: root.querySelector('#cp-free').checked,
						individual_use: root.querySelector('#cp-individual').checked
					};
					if (editing) {
						payload.id = c.id;
					}

					save.disabled = true;
					try {
						await API.post('/woo/coupons/save', payload);
						close();
						UI.toast(editing ? 'کوپن ذخیره شد' : 'کوپن ساخته شد', 'ok');
						App.go('coupons', true);
					} catch (error) {
						UI.toast(error.message, 'err');
					} finally {
						save.disabled = false;
					}
				});

				var del = root.querySelector('#cp-delete');
				if (del) {
					del.addEventListener('click', function () {
						UI.confirm('کوپن «' + c.code + '» برای همیشه حذف شود؟', async function () {
							try {
								await API.post('/woo/coupons/' + c.id + '/delete', {});
								close();
								UI.toast('کوپن حذف شد', 'ok');
								App.go('coupons', true);
							} catch (error) {
								UI.toast(error.message, 'err');
							}
						}, 'حذف');
					});
				}
			}
		});
	}

	/* ================= مشتریان ================= */

	var customerState = { search: '', role: 'all' };

	App.register('customers', async function (route) {
		if (!App.module('woo')) {
			return noWoo();
		}

		if (route.id) {
			return customerDetail(Number(route.id));
		}

		var data = await API.get('/woo/customers', {
			search: customerState.search,
			role: customerState.role,
			per_page: 30
		});

		var roles = [
			{ slug: 'all', label: 'همه' },
			{ slug: 'customer', label: 'مشتری' },
			{ slug: 'subscriber', label: 'عضو خبرنامه' }
		];

		var html =
			'<div class="seg">' + roles.map(function (item) {
				return '<button data-role="' + item.slug + '" class="' + (customerState.role === item.slug ? 'active' : '') + '">' + item.label + '</button>';
			}).join('') + '</div>' +
			'<div class="search"><input class="input" id="customer-search" placeholder="جست‌وجوی نام، نام کاربری یا ایمیل" value="' + UI.esc(customerState.search) + '" /></div>';

		if (!data.items.length) {
			html += UI.empty('👥', 'مشتری‌ای پیدا نشد.');
		} else {
			html += '<div class="list">' + data.items.map(function (item) {
				return '<div class="list-item" data-customer="' + item.id + '">' +
					'<div class="main">' +
					'<div class="title">' + UI.esc(item.name || item.username) + '</div>' +
					'<div class="meta"><span dir="ltr">' + UI.esc(item.email || '—') + '</span></div>' +
					'<div class="meta"><span>' + UI.num(item.orders) + ' سفارش</span><span>' + UI.money(item.spent, symbol()) + '</span></div>' +
					'</div>' +
					'</div>';
			}).join('') + '</div>';
		}

		return {
			html: html,
			title: 'مشتریان',
			mount: function (root) {
				root.querySelectorAll('[data-role]').forEach(function (button) {
					button.addEventListener('click', function () {
						customerState.role = button.getAttribute('data-role');
						App.go('customers');
					});
				});
				var search = root.querySelector('#customer-search');
				search.addEventListener('input', UI.debounce(function () {
					customerState.search = search.value.trim();
					App.go('customers');
				}, 500));
				root.querySelectorAll('[data-customer]').forEach(function (item) {
					item.addEventListener('click', function () {
						App.go('customers/' + item.getAttribute('data-customer'));
					});
				});
			}
		};
	});

	async function customerDetail(id) {
		var customer = await API.get('/woo/customers/' + id);

		var ordersHtml = (customer.recent || []).map(function (order) {
			return '<div class="list-item" data-order="' + order.id + '">' +
				'<div class="main">' +
				'<div class="title">#' + UI.num(order.id) + ' • ' + UI.esc(order.date || '') + '</div>' +
				'<div class="meta"><span>' + UI.money(order.total, symbol()) + '</span></div>' +
				'</div>' + UI.statusPill(order.status) +
				'</div>';
		}).join('');

		return {
			html:
				'<div class="card">' +
				'<div class="row" style="gap:12px">' +
				'<img class="avatar" src="' + UI.placeholder + '" alt="" style="width:52px;height:52px" />' +
				'<div style="flex:1;min-width:0">' +
				'<div style="font-weight:700">' + UI.esc(customer.name || customer.username) + '</div>' +
				'<div class="tiny muted" dir="ltr" style="text-align:right">' + UI.esc(customer.email || '') + '</div>' +
				'<div class="tiny muted">عضو از ' + UI.esc(customer.registered || '—') + '</div>' +
				'</div>' +
				'</div>' +
				'<div class="metric-grid" style="margin-top:12px">' +
				'<div class="metric"><span class="label">سفارش‌ها</span><div class="value">' + UI.num(customer.orders) + '</div></div>' +
				'<div class="metric"><span class="label">مجموع خرید</span><div class="value" style="font-size:15px">' + UI.money(customer.spent, symbol()) + '</div></div>' +
				'</div>' +
				(customer.phone || customer.address
					? '<div class="tiny" style="margin-top:10px"><span class="muted">تماس: </span><span dir="ltr">' + UI.esc(customer.phone || '—') + '</span></div>' +
					'<div class="tiny"><span class="muted">آدرس: </span>' + UI.esc(customer.address || '—') + '</div>'
					: '') +
				'</div>' +
				'<div class="card"><div class="card-title">آخرین سفارش‌ها</div>' +
				(ordersHtml ? '<div class="list">' + ordersHtml + '</div>' : UI.empty('🧾', 'سفارشی ثبت نشده.')) +
				'</div>',
			title: 'مشتری',
			back: true,
			mount: function (root) {
				root.querySelectorAll('[data-order]').forEach(function (item) {
					item.addEventListener('click', function () {
						App.go('orders/' + item.getAttribute('data-order'));
					});
				});
			}
		};
	}

	/* ================= دیدگاه‌های محصول ================= */

	var reviewState = { status: 'all' };

	App.register('reviews', async function (route) {
		if (!App.module('woo')) {
			return noWoo();
		}

		var data = await API.get('/woo/reviews', {
			status: reviewState.status === 'all' ? '' : reviewState.status,
			per_page: 30
		});

		var filters = [
			{ slug: 'all', label: 'همه' },
			{ slug: 'hold', label: 'در انتظار' },
			{ slug: 'approve', label: 'تأییدشده' },
			{ slug: 'spam', label: 'اسپم' }
		];

		var html = '<div class="seg">' + filters.map(function (item) {
			return '<button data-rstatus="' + item.slug + '" class="' + (reviewState.status === item.slug ? 'active' : '') + '">' + item.label + '</button>';
		}).join('') + '</div>';

		if (!data.items.length) {
			html += UI.empty('💬', 'دیدگاهی پیدا نشد.');
		} else {
			html += '<div class="list">' + data.items.map(function (item) {
				var stars = item.rating ? '<span class="stars">' + '★'.repeat(Math.max(0, Math.min(5, item.rating))) + '</span>' : '';
				return '<div class="list-item review-item" data-review="' + item.id + '">' +
					'<div class="main">' +
					'<div class="title">' + UI.esc(item.author || 'مهمان') + ' ' + stars + '</div>' +
					'<div class="tiny muted">روی «' + UI.esc(item.product ? item.product.name : '') + '» • ' + UI.esc(item.date || '') + '</div>' +
					'<div class="small" style="margin-top:4px">' + UI.esc(item.content) + '</div>' +
					'</div>' + UI.statusPill(item.status) +
					'</div>';
			}).join('') + '</div>';
		}

		return {
			html: html,
			title: 'دیدگاه‌های محصول',
			mount: function (root) {
				root.querySelectorAll('[data-rstatus]').forEach(function (button) {
					button.addEventListener('click', function () {
						reviewState.status = button.getAttribute('data-rstatus');
						App.go('reviews');
					});
				});

				root.querySelectorAll('[data-review]').forEach(function (row) {
					row.addEventListener('click', function () {
						var id = Number(row.getAttribute('data-review'));
						var item = data.items.filter(function (r) { return r.id === id; })[0];
						if (item) {
							reviewSheet(item);
						}
					});
				});
			}
		};
	});

	function reviewSheet(item) {
		UI.sheet({
			title: 'مدیریت دیدگاه',
			html:
				'<div class="card" style="margin-bottom:10px">' +
				'<div class="small" style="font-weight:600">' + UI.esc(item.author || 'مهمان') + '</div>' +
				'<div class="tiny muted">' + UI.esc(item.product ? item.product.name : '') + '</div>' +
				'<p class="small" style="margin-top:8px">' + UI.esc(item.content) + '</p>' +
				'</div>' +
				'<div class="field"><label>پاسخ شما</label><textarea class="input" id="rv-reply" rows="3"></textarea></div>' +
				'<button class="btn btn-primary btn-block" id="rv-send">' + Icons.svg('send', 15) + ' ارسال پاسخ</button>' +
				'<div class="row" style="gap:8px;margin-top:10px">' +
				'<button class="btn btn-sm" data-rv="approve" style="flex:1">تأیید</button>' +
				'<button class="btn btn-sm" data-rv="hold" style="flex:1">در انتظار</button>' +
				'<button class="btn btn-sm" data-rv="spam" style="flex:1">اسپم</button>' +
				'</div>' +
				'<button class="btn btn-danger btn-block" id="rv-delete" style="margin-top:8px">' + Icons.svg('trash', 15) + ' حذف دیدگاه</button>',
			onMount: function (root, close) {
				root.querySelector('#rv-send').addEventListener('click', async function () {
					var content = root.querySelector('#rv-reply').value.trim();
					if (!content) {
						UI.toast('متن پاسخ را بنویسید', 'err');
						return;
					}
					try {
						await API.post('/woo/reviews/' + item.id + '/reply', { content: content });
						UI.toast('پاسخ ارسال شد', 'ok');
						close();
						App.go('reviews', true);
					} catch (error) {
						UI.toast(error.message, 'err');
					}
				});

				root.querySelectorAll('[data-rv]').forEach(function (button) {
					button.addEventListener('click', async function () {
						try {
							await API.post('/woo/reviews/' + item.id + '/status', { status: button.getAttribute('data-rv') });
							UI.toast('وضعیت دیدگاه تغییر کرد', 'ok');
							close();
							App.go('reviews', true);
						} catch (error) {
							UI.toast(error.message, 'err');
						}
					});
				});

				root.querySelector('#rv-delete').addEventListener('click', function () {
					UI.confirm('این دیدگاه برای همیشه حذف شود؟', async function () {
						try {
							await API.post('/woo/reviews/' + item.id + '/delete', {});
							close();
							UI.toast('دیدگاه حذف شد', 'ok');
							App.go('reviews', true);
						} catch (error) {
							UI.toast(error.message, 'err');
						}
					}, 'حذف');
				});
			}
		});
	}

	/* ================= گزارش‌ها ================= */

	var reportDays = 30;

	App.register('woo-reports', async function () {
		if (!App.module('woo')) {
			return noWoo();
		}

		var data = await API.get('/woo/reports', { days: reportDays });
		var sym = data.symbol || symbol();
		var max = Math.max.apply(null, (data.daily || []).map(function (d) { return Number(d.total || 0); }).concat([1]));

		var range = [{ d: 7, l: '۷ روز' }, { d: 30, l: '۳۰ روز' }, { d: 90, l: '۹۰ روز' }];

		var chart = '<div class="chart-wrap"><div class="chart">' + (data.daily || []).map(function (d, index) {
			var ratio = Math.max(0.03, Number(d.total || 0) / max);
			var showLabel = (data.daily.length <= 10) || (index % Math.ceil(data.daily.length / 7) === 0);
			return '<div class="bar" style="height:' + Math.round(ratio * 100) + '%" title="' + UI.esc(d.date + ': ' + UI.money(d.total, sym)) + '">' +
				(showLabel ? '<span>' + UI.esc(d.date.slice(5)) + '</span>' : '') + '</div>';
		}).join('') + '</div></div>';

		var products = (data.products || []).map(function (p, index) {
			return '<div class="list-item" data-rproduct="' + p.id + '">' +
				'<div class="main"><div class="title">' + UI.num(index + 1) + '. ' + UI.esc(p.name) + '</div>' +
				'<div class="meta"><span>' + UI.num(p.qty) + ' فروش</span><span>' + UI.money(p.total, sym) + '</span></div></div>' +
				'</div>';
		}).join('');

		var statuses = (data.statuses || []).map(function (s) {
			return '<div class="row-between small" style="padding:4px 0"><span>' + UI.statusPill(s.status, s.label) + '</span>' +
				'<span>' + UI.num(s.count) + ' سفارش • ' + UI.money(s.total, sym) + '</span></div>';
		}).join('');

		var payments = (data.payments || []).map(function (p) {
			return '<div class="row-between small" style="padding:4px 0"><span>' + UI.esc(p.label) + '</span>' +
				'<span>' + UI.num(p.count) + ' • ' + UI.money(p.total, sym) + '</span></div>';
		}).join('');

		var html =
			'<div class="seg" id="report-range">' + range.map(function (r) {
				return '<button data-days="' + r.d + '" class="' + (reportDays === r.d ? 'active' : '') + '">' + r.l + '</button>';
			}).join('') + '</div>' +
			'<div class="metric-grid" style="margin-top:10px">' +
			'<div class="metric"><span class="label">فروش</span><div class="value" style="font-size:15px">' + UI.money(data.total, sym) + '</div></div>' +
			'<div class="metric"><span class="label">سفارش</span><div class="value">' + UI.num(data.orders) + '</div></div>' +
			'<div class="metric"><span class="label">میانگین سبد</span><div class="value" style="font-size:15px">' + UI.money(data.average, sym) + '</div></div>' +
			'<div class="metric"><span class="label">اقلام فروش‌رفته</span><div class="value">' + UI.num(data.items) + '</div></div>' +
			'</div>' +
			'<div class="card"><div class="card-title">فروش روزانه</div>' + chart + '</div>' +
			'<div class="card"><div class="card-title">پرفروش‌ترین محصولات</div>' +
			(products ? '<div class="list">' + products + '</div>' : UI.empty('📦', 'در این بازه فروشی ثبت نشده.')) + '</div>' +
			'<div class="card"><div class="card-title">وضعیت سفارش‌ها</div>' + (statuses || '<div class="tiny muted">داده‌ای نیست</div>') + '</div>' +
			'<div class="card"><div class="card-title">روش‌های پرداخت</div>' + (payments || '<div class="tiny muted">داده‌ای نیست</div>') + '</div>';

		return {
			html: html,
			title: 'گزارش فروش',
			mount: function (root) {
				root.querySelectorAll('[data-days]').forEach(function (button) {
					button.addEventListener('click', function () {
						reportDays = Number(button.getAttribute('data-days'));
						App.go('woo-reports');
					});
				});
				root.querySelectorAll('[data-rproduct]').forEach(function (item) {
					item.addEventListener('click', function () {
						App.go('products/' + item.getAttribute('data-rproduct'));
					});
				});
			}
		};
	});

	/* ================= تنظیمات فروشگاه ================= */

	App.register('woo-settings', async function () {
		if (!App.module('woo')) {
			return noWoo();
		}

		var s = await API.get('/woo/settings');

		var html =
			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('gear', 17) + ' تنظیمات عمومی فروشگاه</div>' +
			'<div class="field"><label>واحد پول</label><select class="input" id="ws-currency">' +
			(s.currencies || []).map(function (c) {
				return '<option value="' + c.code + '"' + (c.code === s.currency ? ' selected' : '') + '>' + UI.esc(c.label) + '</option>';
			}).join('') + '</select></div>' +
			'<div class="field"><label>جای نماد واحد پول</label><select class="input" id="ws-pos">' +
			(s.price_positions || []).map(function (p) {
				return '<option value="' + p.slug + '"' + (p.slug === s.currency_pos ? ' selected' : '') + '>' + p.label + '</option>';
			}).join('') + '</select></div>' +
			'<div class="row" style="gap:10px">' +
			'<div class="field" style="flex:1"><label>تعداد اعشار</label><input class="input" id="ws-dec" inputmode="numeric" value="' + UI.esc(s.price_decimals) + '" /></div>' +
			'<div class="field" style="flex:1"><label>جداکننده هزارگان</label><input class="input" id="ws-th" dir="ltr" value="' + UI.esc(s.price_thousand_sep) + '" /></div>' +
			'<div class="field" style="flex:1"><label>جداکننده اعشار</label><input class="input" id="ws-ds" dir="ltr" value="' + UI.esc(s.price_decimal_sep) + '" /></div>' +
			'</div>' +
			'<div class="field"><label>نام فروشگاه</label><input class="input" id="ws-name" value="' + UI.esc(s.store_name || '') + '" /></div>' +
			'<div class="field"><label>نشانی</label><input class="input" id="ws-address" value="' + UI.esc(s.store_address || '') + '" /></div>' +
			'<div class="row" style="gap:10px">' +
			'<div class="field" style="flex:1"><label>شهر</label><input class="input" id="ws-city" value="' + UI.esc(s.store_city || '') + '" /></div>' +
			'<div class="field" style="flex:1"><label>کد پستی</label><input class="input" id="ws-post" dir="ltr" value="' + UI.esc(s.store_postcode || '') + '" /></div>' +
			'</div>' +
			'<div class="field"><label>کشور/استان (مثل IR:THR)</label><input class="input" id="ws-country" dir="ltr" value="' + UI.esc(s.store_country || '') + '" /></div>' +
			'<div class="row" style="gap:10px">' +
			'<div class="field" style="flex:1"><label>واحد وزن</label><input class="input" id="ws-weight" dir="ltr" value="' + UI.esc(s.weight_unit || '') + '" /></div>' +
			'<div class="field" style="flex:1"><label>واحد ابعاد</label><input class="input" id="ws-dim" dir="ltr" value="' + UI.esc(s.dimension_unit || '') + '" /></div>' +
			'</div>' +
			'</div>' +
			'<div class="card">' +
			'<div class="card-title">گزینه‌های فروش</div>' +
			'<label class="check-row"><input type="checkbox" id="ws-tax"' + (s.calc_taxes ? ' checked' : '') + ' /> محاسبه مالیات</label>' +
			'<label class="check-row"><input type="checkbox" id="ws-coupons"' + (s.enable_coupons ? ' checked' : '') + ' /> فعال بودن کوپن تخفیف</label>' +
			'<label class="check-row"><input type="checkbox" id="ws-guest"' + (s.enable_guest_checkout ? ' checked' : '') + ' /> خرید بدون ثبت‌نام</label>' +
			'<label class="check-row"><input type="checkbox" id="ws-reviews"' + (s.enable_reviews ? ' checked' : '') + ' /> دیدگاه و امتیاز محصول</label>' +
			'<button class="btn btn-primary btn-block" id="ws-save" style="margin-top:12px">ذخیره تنظیمات</button>' +
			'</div>';

		return {
			html: html,
			title: 'تنظیمات فروشگاه',
			mount: function (root) {
				var save = root.querySelector('#ws-save');
				save.addEventListener('click', async function () {
					save.disabled = true;
					try {
						await API.post('/woo/settings', {
							currency: root.querySelector('#ws-currency').value,
							currency_pos: root.querySelector('#ws-pos').value,
							price_decimals: Number(root.querySelector('#ws-dec').value || 0),
							price_thousand_sep: root.querySelector('#ws-th').value,
							price_decimal_sep: root.querySelector('#ws-ds').value,
							store_name: root.querySelector('#ws-name').value,
							store_address: root.querySelector('#ws-address').value,
							store_city: root.querySelector('#ws-city').value,
							store_postcode: root.querySelector('#ws-post').value,
							store_country: root.querySelector('#ws-country').value,
							weight_unit: root.querySelector('#ws-weight').value,
							dimension_unit: root.querySelector('#ws-dim').value,
							calc_taxes: root.querySelector('#ws-tax').checked,
							enable_coupons: root.querySelector('#ws-coupons').checked,
							enable_guest_checkout: root.querySelector('#ws-guest').checked,
							enable_reviews: root.querySelector('#ws-reviews').checked
						});
						UI.toast('تنظیمات فروشگاه ذخیره شد', 'ok');
					} catch (error) {
						UI.toast(error.message, 'err');
					} finally {
						save.disabled = false;
					}
				});
			}
		};
	});

	/* ================= ویرایش کامل محصول ================= */

	function toLocalInput(ts) {
		if (!ts) {
			return '';
		}

		var date = new Date(Number(ts) * 1000);

		if (isNaN(date.getTime())) {
			return '';
		}

		function pad(n) {
			return String(n).padStart(2, '0');
		}

		return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate()) +
			'T' + pad(date.getHours()) + ':' + pad(date.getMinutes());
	}

	function fromLocalInput(value) {
		if (!value) {
			return '';
		}

		var date = new Date(value);

		if (isNaN(date.getTime())) {
			return '';
		}

		return date.toISOString();
	}

	function parseIdList(value) {
		return String(value || '').split(/[,\s،]+/).map(function (part) {
			return Number(part.trim());
		}).filter(function (n) {
			return n > 0;
		});
	}

	App.register('product-edit', async function (route) {
		if (!App.module('woo')) {
			return noWoo();
		}

		var id = Number(route.id || 0);
		var terms = await API.get('/woo/product-terms');
		var product = null;

		if (id > 0) {
			product = await API.get('/woo/products/' + id);
		}

		var p = product || {
			name: '', status: 'draft', featured: false, regular_price: '', sale_price: '',
			sku: '', description: '', short_description: '', virtual: false, downloadable: false,
			stock: null, stock_status: 'instock', backorders: 'no', weight: '', dimensions: { length: '', width: '', height: '' },
			image: '', gallery: [], category_list: [], tags: [], attributes: [], manage_stock: false,
			downloads: [], download_limit: -1, download_expiry: -1, product_url: '', button_text: '',
			tax_status: 'taxable', tax_class: '', catalog_visibility: 'visible', menu_order: 0,
			sold_individually: false, reviews_allowed: true, purchase_note: '', shipping_class_id: 0,
			upsell_ids: [], cross_sell_ids: [], sale_from: null, sale_to: null, type: 'simple'
		};

		var isExternal = p.type === 'external';
		var catIds = (p.category_list || []).map(function (c) { return Number(c.id); });
		var galleryIds = (p.gallery || []).map(function (g) { return Number(g.id); });

		var statuses = terms.statuses || [
			{ slug: 'publish', label: 'منتشرشده' }, { slug: 'draft', label: 'پیش‌نویس' },
			{ slug: 'pending', label: 'در انتظار بررسی' }, { slug: 'private', label: 'خصوصی' }
		];

		var shippingClasses = [{ id: 0, name: 'بدون کلاس ارسال' }].concat(terms.shipping_classes || []);

		var html =
			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('box', 17) + ' ' + (id ? 'ویرایش محصول' : 'محصول جدید') + '</div>' +
			'<div class="field"><label>نام محصول *</label><input class="input" id="pe-name" value="' + UI.esc(p.name) + '" /></div>' +
			'<div class="field"><label>وضعیت</label><select class="input" id="pe-status">' +
			statuses.map(function (st) {
				return '<option value="' + st.slug + '"' + (p.status === st.slug ? ' selected' : '') + '>' + UI.esc(st.label) + '</option>';
			}).join('') + '</select></div>' +
			'<label class="check-row"><input type="checkbox" id="pe-featured"' + (p.featured ? ' checked' : '') + ' /> محصول ویژه</label>' +
			'<div class="field"><label>تصویر اصلی</label>' +
			'<div class="row" style="gap:10px;align-items:center">' +
			'<div id="pe-image-box" style="width:64px;height:64px;border-radius:12px;overflow:hidden;background:var(--surface-2, #eef2f7);flex:none">' +
			(p.image ? '<img src="' + UI.esc(p.image) + '" style="width:100%;height:100%;object-fit:cover" alt="" />' : '') +
			'</div>' +
			'<button type="button" class="btn btn-sm" id="pe-pick-image">' + Icons.svg('image', 15) + ' انتخاب تصویر</button>' +
			'<button type="button" class="btn btn-sm btn-ghost' + (p.image ? '' : ' hidden') + '" id="pe-clear-image">حذف</button>' +
			'</div></div>' +
			'<div class="field"><label>گالری تصاویر</label>' +
			'<div id="pe-gallery" class="row" style="gap:6px;flex-wrap:wrap;margin-bottom:8px"></div>' +
			'<button type="button" class="btn btn-sm" id="pe-pick-gallery">' + Icons.svg('grid', 15) + ' افزودن از رسانه</button>' +
			'</div>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">قیمت و کد کالا</div>' +
			'<div class="row" style="gap:10px">' +
			'<div class="field" style="flex:1"><label>قیمت عادی</label><input class="input" id="pe-regular" inputmode="decimal" value="' + UI.esc(p.regular_price || '') + '" /></div>' +
			'<div class="field" style="flex:1"><label>قیمت فروش ویژه</label><input class="input" id="pe-sale" inputmode="decimal" value="' + UI.esc(p.sale_price === null || p.sale_price === '' ? '' : p.sale_price) + '" /></div>' +
			'</div>' +
			'<div class="row" style="gap:10px">' +
			'<div class="field" style="flex:1"><label>شروع فروش ویژه</label><input class="input" type="datetime-local" id="pe-sale-from" value="' + UI.esc(toLocalInput(p.sale_from)) + '" /></div>' +
			'<div class="field" style="flex:1"><label>پایان فروش ویژه</label><input class="input" type="datetime-local" id="pe-sale-to" value="' + UI.esc(toLocalInput(p.sale_to)) + '" /></div>' +
			'</div>' +
			'<div class="field"><label>SKU (کد کالا)</label><input class="input" id="pe-sku" dir="ltr" value="' + UI.esc(p.sku || '') + '" /></div>' +
			'<label class="check-row"><input type="checkbox" id="pe-virtual"' + (p.virtual ? ' checked' : '') + ' /> محصول مجازی (بدون ارسال)</label>' +
			'<label class="check-row"><input type="checkbox" id="pe-downloadable"' + (p.downloadable ? ' checked' : '') + ' /> محصول قابل دانلود</label>' +
			'<p class="tiny muted" id="pe-virtual-hint" style="margin:6px 0 0' + (p.virtual ? '' : ';display:none') + '">محصول مجازی ارسال فیزیکی ندارد؛ با تیک «قابل دانلود» فایل‌های دانلودی همین‌جا نمایش داده می‌شوند.</p>' +

			(isExternal
				? '<div class="field" style="margin-top:10px"><label>لینک محصول (آدرس بیرونی)</label><input class="input" id="pe-product-url" dir="ltr" placeholder="https://example.com/product" value="' + UI.esc(p.product_url || '') + '" /></div>' +
					'<div class="field"><label>متن دکمه</label><input class="input" id="pe-button-text" placeholder="خرید از فروشگاه" value="' + UI.esc(p.button_text || '') + '" /></div>'
				: '') +
			'</div>' +

			'<div class="card' + (p.downloadable ? '' : ' hidden') + '" id="pe-download-box">' +
			'<div class="card-title">' + Icons.svg('download', 17) + ' فایل‌های دانلودی</div>' +
			'<div id="pe-downloads"></div>' +
			'<button type="button" class="btn btn-sm" id="pe-add-download">' + Icons.svg('plus', 14) + ' افزودن فایل دانلودی</button>' +
			'<div class="row" style="gap:10px;margin-top:10px">' +
			'<div class="field" style="flex:1"><label>سقف تعداد دانلود (خالی = نامحدود)</label><input class="input" id="pe-dl-limit" inputmode="numeric" value="' + UI.esc(p.download_limit === -1 || p.download_limit === undefined || p.download_limit === null ? '' : p.download_limit) + '" /></div>' +
			'<div class="field" style="flex:1"><label>اعتبار لینک — روز (خالی = نامحدود)</label><input class="input" id="pe-dl-expiry" inputmode="numeric" value="' + UI.esc(p.download_expiry === -1 || p.download_expiry === undefined || p.download_expiry === null ? '' : p.download_expiry) + '" /></div>' +
			'</div>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">موجودی و ارسال</div>' +
			'<label class="check-row"><input type="checkbox" id="pe-manage"' + (p.stock !== null ? ' checked' : '') + ' /> مدیریت موجودی</label>' +
			'<div class="row" style="gap:10px">' +
			'<div class="field" style="flex:1"><label>تعداد موجودی</label><input class="input" id="pe-stock" inputmode="numeric" value="' + UI.esc(p.stock === null ? 0 : p.stock) + '" /></div>' +
			'<div class="field" style="flex:1"><label>وضعیت موجودی</label><select class="input" id="pe-stock-status">' +
			[{ s: 'instock', l: 'موجود' }, { s: 'outofstock', l: 'ناموجود' }, { s: 'onbackorder', l: 'پیش‌خرید' }].map(function (o) {
				return '<option value="' + o.s + '"' + (p.stock_status === o.s ? ' selected' : '') + '>' + o.l + '</option>';
			}).join('') + '</select></div>' +
			'</div>' +
			'<div class="field"><label>سفارش در صورت نبود موجودی</label><select class="input" id="pe-backorders">' +
			[{ s: 'no', l: 'نپذیر' }, { s: 'notify', l: 'با اطلاع مشتری' }, { s: 'yes', l: 'بپذیر' }].map(function (o) {
				return '<option value="' + o.s + '"' + (p.backorders === o.s ? ' selected' : '') + '>' + o.l + '</option>';
			}).join('') + '</select></div>' +
			'<div class="row" style="gap:8px">' +
			'<div class="field" style="flex:1"><label>وزن</label><input class="input" id="pe-weight" inputmode="decimal" value="' + UI.esc(p.weight || '') + '" /></div>' +
			'<div class="field" style="flex:1"><label>طول</label><input class="input" id="pe-length" inputmode="decimal" value="' + UI.esc((p.dimensions && p.dimensions.length) || '') + '" /></div>' +
			'<div class="field" style="flex:1"><label>عرض</label><input class="input" id="pe-width" inputmode="decimal" value="' + UI.esc((p.dimensions && p.dimensions.width) || '') + '" /></div>' +
			'<div class="field" style="flex:1"><label>ارتفاع</label><input class="input" id="pe-height" inputmode="decimal" value="' + UI.esc((p.dimensions && p.dimensions.height) || '') + '" /></div>' +
			'</div>' +
			'<div class="field"><label>کلاس ارسال</label><select class="input" id="pe-shipping-class">' +
			shippingClasses.map(function (sc) {
				return '<option value="' + Number(sc.id) + '"' + (Number(p.shipping_class_id || 0) === Number(sc.id) ? ' selected' : '') + '>' + UI.esc(sc.name) + '</option>';
			}).join('') + '</select></div>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">نمایش و مالیات</div>' +
			'<div class="field"><label>وضعیت مالیات</label><select class="input" id="pe-tax-status">' +
			[{ s: 'taxable', l: 'مشمول مالیات' }, { s: 'shipping', l: 'فقط هزینه ارسال' }, { s: 'none', l: 'بدون مالیات' }].map(function (o) {
				return '<option value="' + o.s + '"' + (p.tax_status === o.s ? ' selected' : '') + '>' + o.l + '</option>';
			}).join('') + '</select></div>' +
			'<div class="field"><label>کلاس مالیاتی</label><input class="input" id="pe-tax-class" dir="ltr" placeholder="standard" value="' + UI.esc(p.tax_class || '') + '" /></div>' +
			'<div class="field"><label>نمایش محصول</label><select class="input" id="pe-visibility">' +
			[{ s: 'visible', l: 'فروشگاه و جستجو' }, { s: 'catalog', l: 'فقط فروشگاه' }, { s: 'search', l: 'فقط جستجو' }, { s: 'hidden', l: 'پنهان' }].map(function (o) {
				return '<option value="' + o.s + '"' + (p.catalog_visibility === o.s ? ' selected' : '') + '>' + o.l + '</option>';
			}).join('') + '</select></div>' +
			'<div class="field"><label>ترتیب نمایش (عدد کوچک‌تر = بالاتر)</label><input class="input" id="pe-menu-order" inputmode="numeric" value="' + UI.esc(Number(p.menu_order || 0)) + '" /></div>' +
			'<label class="check-row"><input type="checkbox" id="pe-sold-individually"' + (p.sold_individually ? ' checked' : '') + ' /> فروش تکی (در هر سفارش فقط یک عدد)</label>' +
			'<label class="check-row"><input type="checkbox" id="pe-reviews"' + (p.reviews_allowed !== false ? ' checked' : '') + ' /> اجازه ثبت دیدگاه برای این محصول</label>' +
			'<div class="field"><label>یادداشت خرید (برای مشتری)</label><textarea class="input" id="pe-purchase-note" rows="2">' + UI.esc(p.purchase_note || '') + '</textarea></div>' +
			'<div class="field"><label>محصولات پیشنهادی (شناسه‌ها با ویرگول)</label><input class="input" id="pe-upsells" dir="ltr" value="' + UI.esc((p.upsell_ids || []).join(', ')) + '" /></div>' +
			'<div class="field"><label>محصولات مکمل (شناسه‌ها با ویرگول)</label><input class="input" id="pe-cross-sells" dir="ltr" value="' + UI.esc((p.cross_sell_ids || []).join(', ')) + '" /></div>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">دسته‌بندی و برچسب</div>' +
			'<div class="tiny muted" style="margin-bottom:6px">دسته‌های محصول (چندتایی)</div>' +
			chipList(terms.categories || [], catIds, 'pe-cat') +
			'<div class="field" style="margin-top:10px"><label>برچسب‌ها (با ویرگول جدا کنید)</label><input class="input" id="pe-tags" value="' + UI.esc((p.tags || []).join(', ')) + '" /></div>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">ویژگی‌ها</div>' +
			'<div id="pe-attrs"></div>' +
			'<button type="button" class="btn btn-sm" id="pe-add-attr">' + Icons.svg('plus', 14) + ' افزودن ویژگی</button>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">توضیحات</div>' +
			'<div class="field"><label>توضیح کوتاه</label><textarea class="input" id="pe-short" rows="2">' + UI.esc(p.short_description || '') + '</textarea></div>' +
			'<div class="field"><label>توضیح کامل</label><textarea class="input" id="pe-desc" rows="5">' + UI.esc(p.description || '') + '</textarea></div>' +
			'</div>' +

			'<button class="btn btn-primary btn-block" id="pe-save">' + (id ? 'ذخیره تغییرات' : 'ساخت محصول') + '</button>' +
			(id
				? '<div class="row" style="gap:8px;margin-top:8px">' +
					'<button class="btn btn-sm" id="pe-duplicate" style="flex:1">کپی محصول</button>' +
					'<button class="btn btn-sm btn-danger" id="pe-delete" style="flex:1">' + Icons.svg('trash', 14) + ' حذف محصول</button>' +
					'</div>'
				: '');

		return {
			html: html,
			title: id ? 'ویرایش محصول' : 'محصول جدید',
			back: true,
			mount: function (root) {
				var imageId = p.image_id ? Number(p.image_id) : 0;
				var selectedCats = catIds.slice();
				var gallery = galleryIds.slice();
				var downloads = (p.downloads || []).map(function (d) {
					return {
						id: d.id || '',
						name: d.name || '',
						file: d.file || ''
					};
				});
				var attrs = (p.attributes || []).map(function (a) {
					return {
						name: a.name || '',
						values: Array.isArray(a.values) ? a.values.join('|') : (a.values || ''),
						visible: a.visible !== false,
						variation: Boolean(a.variation)
					};
				});

				function renderGallery() {
					var box = root.querySelector('#pe-gallery');
					box.innerHTML = gallery.map(function (gid, index) {
						return '<span class="pill" style="gap:6px">' + UI.num(gid) +
							' <button type="button" data-rm-gallery="' + index + '" style="border:0;background:none;color:inherit;cursor:pointer">×</button></span>';
					}).join('') || '<span class="tiny muted">تصویری انتخاب نشده</span>';
					box.querySelectorAll('[data-rm-gallery]').forEach(function (button) {
						button.addEventListener('click', function () {
							gallery.splice(Number(button.getAttribute('data-rm-gallery')), 1);
							renderGallery();
						});
					});
				}

				function renderAttrs() {
					var box = root.querySelector('#pe-attrs');
					box.innerHTML = attrs.map(function (a, index) {
						return '<div class="attr-row" data-attr="' + index + '" style="border:1px solid var(--border, #e2e8f0);border-radius:12px;padding:10px;margin-bottom:8px">' +
							'<div class="row" style="gap:8px">' +
							'<input class="input" data-attr-name placeholder="نام ویژگی (مثل رنگ)" value="' + UI.esc(a.name) + '" style="flex:1" />' +
							'<button type="button" class="btn btn-sm btn-ghost" data-attr-remove>×</button>' +
							'</div>' +
							'<input class="input" data-attr-values placeholder="مقادیر با | جدا شود: قرمز|آبی" value="' + UI.esc(a.values) + '" style="margin-top:6px" />' +
							'<div class="row" style="gap:10px;margin-top:6px">' +
							'<label class="check-row"><input type="checkbox" data-attr-visible' + (a.visible ? ' checked' : '') + ' /> نمایش در صفحه محصول</label>' +
							'</div>' +
							'</div>';
					}).join('');
					box.querySelectorAll('[data-attr]').forEach(function (row) {
						var index = Number(row.getAttribute('data-attr'));
						row.querySelector('[data-attr-name]').addEventListener('input', function (e) { attrs[index].name = e.target.value; });
						row.querySelector('[data-attr-values]').addEventListener('input', function (e) { attrs[index].values = e.target.value; });
						row.querySelector('[data-attr-visible]').addEventListener('change', function (e) { attrs[index].visible = e.target.checked; });
						row.querySelector('[data-attr-remove]').addEventListener('click', function () {
							attrs.splice(index, 1);
							renderAttrs();
						});
					});
				}

				function renderDownloads() {
					var box = root.querySelector('#pe-downloads');

					if (!downloads.length) {
						box.innerHTML = '<p class="tiny muted" style="margin:0 0 8px">هنوز فایلی اضافه نشده. آدرس فایل (مثلاً لینک مستقیم یا فایل رسانه) را وارد کنید.</p>';
						return;
					}

					box.innerHTML = downloads.map(function (d, index) {
						return '<div class="dl-row" data-dl="' + index + '" style="border:1px solid var(--line);border-radius:12px;padding:10px;margin-bottom:8px">' +
							'<div class="row" style="gap:8px">' +
							'<input class="input" data-dl-name placeholder="نام فایل (مثلاً کتاب PDF)" value="' + UI.esc(d.name || '') + '" style="flex:1;min-width:0" />' +
							'<button type="button" class="btn btn-sm btn-ghost" data-dl-remove aria-label="حذف فایل">×</button>' +
							'</div>' +
							'<input class="input" data-dl-file dir="ltr" placeholder="https://example.com/file.zip" value="' + UI.esc(d.file || '') + '" style="margin-top:6px" />' +
							'</div>';
					}).join('');

					box.querySelectorAll('[data-dl]').forEach(function (rowEl) {
						var index = Number(rowEl.getAttribute('data-dl'));
						rowEl.querySelector('[data-dl-name]').addEventListener('input', function (e) { downloads[index].name = e.target.value; });
						rowEl.querySelector('[data-dl-file]').addEventListener('input', function (e) { downloads[index].file = e.target.value; });
						rowEl.querySelector('[data-dl-remove]').addEventListener('click', function () {
							downloads.splice(index, 1);
							renderDownloads();
						});
					});
				}

				function toggleDigital() {
					var isVirtual = root.querySelector('#pe-virtual').checked;
					var isDownloadable = root.querySelector('#pe-downloadable').checked;

					root.querySelector('#pe-download-box').classList.toggle('hidden', !isDownloadable);
					root.querySelector('#pe-virtual-hint').style.display = (isVirtual || isDownloadable) ? '' : 'none';
				}

				root.querySelector('#pe-downloadable').addEventListener('change', function () {
					// مثل پیشخوان ووکامرس: محصول قابل دانلود همیشه مجازی هم هست.
					if (this.checked) {
						root.querySelector('#pe-virtual').checked = true;
					}
					toggleDigital();
				});

				root.querySelector('#pe-virtual').addEventListener('change', toggleDigital);

				root.querySelector('#pe-add-download').addEventListener('click', function () {
					downloads.push({ id: '', name: '', file: '' });
					renderDownloads();
					var inputs = root.querySelectorAll('[data-dl-file]');
					if (inputs.length) {
						inputs[inputs.length - 1].focus();
					}
				});

				renderGallery();
				renderAttrs();
				renderDownloads();
				toggleDigital();

				root.querySelector('#pe-add-attr').addEventListener('click', function () {
					attrs.push({ name: '', values: '', visible: true, variation: false });
					renderAttrs();
				});

				root.querySelector('#pe-pick-image').addEventListener('click', function () {
					UI.pickMedia(function (media) {
						if (!media) {
							return;
						}
						imageId = Number(media.id);
						root.querySelector('#pe-image-box').innerHTML = '<img src="' + UI.esc(media.thumb || media.url) + '" style="width:100%;height:100%;object-fit:cover" alt="" />';
						root.querySelector('#pe-clear-image').classList.remove('hidden');
					}, { title: 'انتخاب تصویر محصول' });
				});

				root.querySelector('#pe-clear-image').addEventListener('click', function () {
					imageId = 0;
					root.querySelector('#pe-image-box').innerHTML = '';
					root.querySelector('#pe-clear-image').classList.add('hidden');
				});

				root.querySelector('#pe-pick-gallery').addEventListener('click', function () {
					UI.pickMedia(function (media) {
						if (!media) {
							return;
						}
						var list = Array.isArray(media) ? media : [media];
						list.forEach(function (m) {
							if (gallery.indexOf(Number(m.id)) === -1) {
								gallery.push(Number(m.id));
								if (p.gallery) {
									p.gallery.push({ id: Number(m.id), url: m.thumb || m.url });
								}
							}
						});
						renderGallery();
					}, { title: 'انتخاب تصاویر گالری', multi: true });
				});

				root.querySelectorAll('[data-pe-cat]').forEach(function (chip) {
					chip.addEventListener('click', function () {
						var cid = Number(chip.getAttribute('data-pe-cat'));
						var at = selectedCats.indexOf(cid);
						if (at === -1) {
							selectedCats.push(cid);
							chip.classList.add('active');
						} else {
							selectedCats.splice(at, 1);
							chip.classList.remove('active');
						}
					});
				});

				var save = root.querySelector('#pe-save');
				save.addEventListener('click', async function () {
					var name = root.querySelector('#pe-name').value.trim();
					if (!name) {
						UI.toast('نام محصول لازم است', 'err');
						return;
					}

					var manage = root.querySelector('#pe-manage').checked;
					var isDownloadable = root.querySelector('#pe-downloadable').checked;
					var dlLimit = root.querySelector('#pe-dl-limit').value.trim();
					var dlExpiry = root.querySelector('#pe-dl-expiry').value.trim();

					var payload = {
						name: name,
						status: root.querySelector('#pe-status').value,
						featured: root.querySelector('#pe-featured').checked,
						regular_price: root.querySelector('#pe-regular').value,
						sale_price: root.querySelector('#pe-sale').value,
						sale_from: fromLocalInput(root.querySelector('#pe-sale-from').value),
						sale_to: fromLocalInput(root.querySelector('#pe-sale-to').value),
						sku: root.querySelector('#pe-sku').value,
						description: root.querySelector('#pe-desc').value,
						short_description: root.querySelector('#pe-short').value,
						virtual: root.querySelector('#pe-virtual').checked,
						downloadable: isDownloadable,
						downloads: isDownloadable ? downloads.map(function (d) {
							return { id: d.id || '', name: String(d.name || '').trim(), file: String(d.file || '').trim() };
						}).filter(function (d) { return d.file; }) : [],
						download_limit: dlLimit === '' ? -1 : Number(dlLimit),
						download_expiry: dlExpiry === '' ? -1 : Number(dlExpiry),
						manage_stock: manage,
						stock_quantity: manage ? Number(root.querySelector('#pe-stock').value || 0) : null,
						stock_status: root.querySelector('#pe-stock-status').value,
						backorders: root.querySelector('#pe-backorders').value,
						weight: root.querySelector('#pe-weight').value,
						length: root.querySelector('#pe-length').value,
						width: root.querySelector('#pe-width').value,
						height: root.querySelector('#pe-height').value,
						shipping_class_id: Number(root.querySelector('#pe-shipping-class').value || 0),
						tax_status: root.querySelector('#pe-tax-status').value,
						tax_class: root.querySelector('#pe-tax-class').value,
						catalog_visibility: root.querySelector('#pe-visibility').value,
						menu_order: Number(root.querySelector('#pe-menu-order').value || 0),
						sold_individually: root.querySelector('#pe-sold-individually').checked,
						reviews_allowed: root.querySelector('#pe-reviews').checked,
						purchase_note: root.querySelector('#pe-purchase-note').value,
						upsell_ids: parseIdList(root.querySelector('#pe-upsells').value),
						cross_sell_ids: parseIdList(root.querySelector('#pe-cross-sells').value),
						image_id: imageId,
						gallery_ids: gallery,
						categories: selectedCats,
						tags: root.querySelector('#pe-tags').value,
						attributes: attrs.filter(function (a) { return a.name.trim(); }).map(function (a) {
							return {
								name: a.name.trim(),
								values: a.values,
								visible: a.visible,
								variation: a.variation
							};
						})
					};

					if (isExternal) {
						payload.product_url = root.querySelector('#pe-product-url').value.trim();
						payload.button_text = root.querySelector('#pe-button-text').value.trim();
					}

					save.disabled = true;
					try {
						var result = id
							? await API.post('/woo/products/' + id + '/update', payload)
							: await API.post('/woo/products', payload);
						UI.toast(id ? 'محصول ذخیره شد' : 'محصول ساخته شد', 'ok');
						App.go('products/' + result.id, true);
					} catch (error) {
						UI.toast(error.message, 'err');
					} finally {
						save.disabled = false;
					}
				});

				var del = root.querySelector('#pe-delete');
				if (del) {
					del.addEventListener('click', function () {
						UI.confirm('محصول «' + p.name + '» حذف شود؟', async function () {
							try {
								await API.post('/woo/products/' + id + '/delete', { force: false });
								UI.toast('محصول به زباله‌دان منتقل شد', 'ok');
								App.go('products', true);
							} catch (error) {
								UI.toast(error.message, 'err');
							}
						}, 'حذف');
					});
				}

				var dup = root.querySelector('#pe-duplicate');
				if (dup) {
					dup.addEventListener('click', async function () {
						try {
							var copy = await API.post('/woo/products/' + id + '/duplicate', {});
							UI.toast('کپی محصول ساخته شد', 'ok');
							App.go('product-edit/' + copy.id, true);
						} catch (error) {
							UI.toast(error.message, 'err');
						}
					});
				}
			}
		};
	});
})();
