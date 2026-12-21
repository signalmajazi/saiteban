/* سایت‌بان — سفارش‌ها و محصولات */
(function () {
	'use strict';

	var filterState = {
		orders: { status: 'all', search: '' },
		products: { stock: 'all', search: '' }
	};

	/* ---------- سفارش‌ها ---------- */

	App.register('orders', async function (route) {
		if (!App.module('woo')) {
			return { html: UI.empty('🛒', 'بخش فروشگاه در تنظیمات خاموش است.'), title: 'سفارش‌ها' };
		}

		if (route.id) {
			return orderDetail(Number(route.id));
		}

		var state = filterState.orders;
		var data = await API.get('/woo/orders', {
			status: state.status === 'all' ? '' : state.status,
			search: state.search,
			per_page: 20
		});

		var statuses = [{ slug: 'all', label: 'همه' }].concat(data.statuses || []);
		var symbol = (App.session.site && App.session.site.currency_symbol) || '';

		var html =
			'<div class="seg" id="order-filter">' +
			statuses.map(function (item) {
				return '<button data-status="' + UI.esc(item.slug) + '" class="' + (state.status === item.slug ? 'active' : '') + '">' + UI.esc(item.label) + '</button>';
			}).join('') +
			'</div>' +
			'<div class="search"><input class="input" id="order-search" placeholder="جست‌وجوی سفارش، نام یا ایمیل" value="' + UI.esc(state.search) + '" /></div>';

		if (!data.items.length) {
			html += UI.empty('📦', 'سفارشی پیدا نشد.');
		} else {
			html += '<div class="list">' + data.items.map(function (order) {
				return '<div class="list-item" data-order="' + order.id + '">' +
					'<div class="main">' +
					'<div class="title">#' + UI.esc(order.number) + ' — ' + UI.esc(order.customer || 'مهمان') + '</div>' +
					'<div class="meta">' +
					'<span>' + UI.money(order.total, symbol) + '</span>' +
					'<span>' + UI.relative(order.date) + '</span>' +
					'<span>' + UI.num(order.items_count) + ' قلم</span>' +
					'</div>' +
					'</div>' +
					UI.statusPill(order.status, order.status_label) +
					'</div>';
			}).join('') + '</div>';

			if (data.pages > 1) {
				html += '<p class="tiny muted" style="text-align:center;margin-top:10px">' + UI.num(data.total) + ' سفارش</p>';
			}
		}

		return {
			html: html,
			title: 'سفارش‌ها',
			mount: function (root) {
				root.querySelectorAll('[data-status]').forEach(function (button) {
					button.addEventListener('click', function () {
						filterState.orders.status = button.getAttribute('data-status');
						App.go('orders');
					});
				});

				var search = root.querySelector('#order-search');
				search.addEventListener('input', UI.debounce(function () {
					filterState.orders.search = search.value.trim();
					App.go('orders');
				}, 500));

				root.querySelectorAll('[data-order]').forEach(function (item) {
					item.addEventListener('click', function () {
						App.go('orders/' + item.getAttribute('data-order'));
					});
				});
			}
		};
	});

	async function orderDetail(id) {
		var order = await API.get('/woo/orders/' + id);
		var symbol = (App.session.site && App.session.site.currency_symbol) || order.currency || '';

		var itemsHtml = (order.items || []).map(function (item) {
			return '<div class="row-between small" style="padding:6px 0;border-bottom:1px dashed var(--line)">' +
				'<span>' + UI.esc(item.name) + ' × ' + UI.num(item.qty) + '</span>' +
				'<span>' + UI.money(item.total, symbol) + '</span>' +
				'</div>';
		}).join('');

		var phone = String(order.phone || '').replace(/[^0-9+]/g, '');
		var contact = '';

		if (phone) {
			contact = '<div class="row" style="gap:8px;margin-top:10px">' +
				'<a class="btn btn-sm" style="flex:1" href="tel:' + UI.esc(phone) + '">📞 تماس</a>' +
				'<a class="btn btn-sm" style="flex:1" target="_blank" rel="noopener" href="https://wa.me/' + UI.esc(phone.replace(/^\+/, '')) + '">💬 واتساپ</a>' +
				(order.email ? '<a class="btn btn-sm" style="flex:1" href="mailto:' + UI.esc(order.email) + '">✉️ ایمیل</a>' : '') +
				'</div>';
		}

		var notesHtml = (order.notes || []).map(function (note) {
			return '<div class="timeline-item">' +
				'<div class="small">' + UI.esc(UI.trim(note.text, 160)) + '</div>' +
				'<div class="tiny muted">' + UI.relative(note.date) + '</div>' +
				'</div>';
		}).join('');

		var html =
			'<div class="card">' +
			'<div class="row-between">' +
			'<div>' +
			'<div style="font-weight:800;font-size:18px">#' + UI.esc(order.number) + '</div>' +
			'<div class="tiny muted">' + UI.dateTime(order.date) + '</div>' +
			'</div>' +
			UI.statusPill(order.status, order.status_label) +
			'</div>' +

			'<div class="metric-grid" style="margin-top:12px">' +
			'<div class="metric"><span class="label">مبلغ کل</span><div class="value">' + UI.money(order.total, symbol) + '</div></div>' +
			'<div class="metric"><span class="label">روش پرداخت</span><div class="value" style="font-size:13px">' + UI.esc(order.payment || '—') + '</div></div>' +
			'</div>' +
			contact +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">اقلام سفارش</div>' +
			itemsHtml +
			'<div class="row-between small" style="margin-top:10px"><span class="muted">جمع</span><span>' + UI.money(order.subtotal, symbol) + '</span></div>' +
			'<div class="row-between small"><span class="muted">ارسال</span><span>' + UI.money(order.shipping, symbol) + '</span></div>' +
			(order.discount ? '<div class="row-between small"><span class="muted">تخفیف</span><span>-' + UI.money(order.discount, symbol) + '</span></div>' : '') +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">مشتری</div>' +
			'<div class="small">' + UI.esc(order.customer || 'مهمان') + '</div>' +
			(order.address ? '<div class="tiny muted">' + UI.esc(order.address) + (order.postcode ? ' — کد پستی ' + UI.esc(order.postcode) : '') + '</div>' : '') +
			(order.note ? '<div class="notice" style="margin-top:10px">یادداشت مشتری: ' + UI.esc(order.note) + '</div>' : '') +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">تغییر وضعیت</div>' +
			'<div class="seg" id="status-list">' +
			(order.statuses || []).map(function (item) {
				return '<button data-set-status="' + UI.esc(item.slug) + '" class="' + (item.slug === order.status ? 'active' : '') + '">' + UI.esc(item.label) + '</button>';
			}).join('') +
			'</div>' +
			'<div class="field" style="margin-top:8px">' +
			'<label>یادداشت (اختیاری)</label>' +
			'<input class="input" id="status-note" placeholder="مثلاً: مرسوله تحویل پست شد" />' +
			'</div>' +
			'<label class="row small" style="gap:8px"><input type="checkbox" id="status-notify" /> ارسال ایمیل اطلاع‌رسانی به مشتری</label>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">کد رهگیری</div>' +
			'<div class="row" style="gap:8px">' +
			'<input class="input" id="tracking-code" placeholder="کد رهگیری پستی" value="' + UI.esc(order.tracking || '') + '" style="flex:1" />' +
			'<button class="btn btn-primary btn-sm" id="save-tracking">ثبت</button>' +
			'</div>' +
			'</div>' +

			(notesHtml ? '<div class="card"><div class="card-title">تاریخچه</div><div class="timeline">' + notesHtml + '</div></div>' : '') +

			'<div class="card">' +
			'<button class="btn btn-block" id="open-admin">مشاهده در پیشخوان وردپرس</button>' +
			'</div>';

		return {
			html: html,
			title: 'سفارش #' + order.number,
			back: true,
			mount: function (root) {
				root.querySelectorAll('[data-set-status]').forEach(function (button) {
					button.addEventListener('click', async function () {
						var status = button.getAttribute('data-set-status');
						var note = root.querySelector('#status-note').value;
						var notify = root.querySelector('#status-notify').checked;

						button.disabled = true;
						try {
							await API.post('/woo/orders/' + id + '/status', { status: status, note: note, notify: notify });
							UI.toast('وضعیت سفارش تغییر کرد', 'ok');
							App.refresh(true);
						} catch (error) {
							UI.toast(error.message, 'err');
						} finally {
							button.disabled = false;
						}
					});
				});

				root.querySelector('#save-tracking').addEventListener('click', async function () {
					var code = root.querySelector('#tracking-code').value.trim();
					if (!code) {
						UI.toast('کد رهگیری را وارد کنید', 'err');
						return;
					}
					try {
						await API.post('/woo/orders/' + id + '/tracking', { tracking_code: code });
						UI.toast('کد رهگیری ثبت شد', 'ok');
					} catch (error) {
						UI.toast(error.message, 'err');
					}
				});

				root.querySelector('#open-admin').addEventListener('click', function () {
					var base = (App.session.site && App.session.site.url) || location.origin;
					window.open(base.replace(/\/$/, '') + '/wp-admin/post.php?post=' + id + '&action=edit', '_blank', 'noopener');
				});
			}
		};
	}

	/* ---------- محصولات ---------- */

	App.register('products', async function (route) {
		if (!App.module('woo')) {
			return { html: UI.empty('🛍', 'بخش فروشگاه خاموش است.'), title: 'محصولات' };
		}

		if (route.id) {
			return productDetail(Number(route.id));
		}

		var state = filterState.products;
		var data = await API.get('/woo/products', {
			search: state.search,
			stock_status: state.stock === 'all' ? '' : state.stock,
			per_page: 30
		});

		var symbol = (App.session.site && App.session.site.currency_symbol) || '';
		var filters = [
			{ slug: 'all', label: 'همه' },
			{ slug: 'instock', label: 'موجود' },
			{ slug: 'outofstock', label: 'ناموجود' },
			{ slug: 'onbackorder', label: 'پیش‌خرید' }
		];

		var html =
			'<div class="row" style="gap:6px;margin-bottom:10px">' +
			'<button class="btn btn-sm" data-shortcut="coupons" style="flex:1">' + Icons.svg('tag', 14) + ' کوپن‌ها</button>' +
			'<button class="btn btn-sm" data-shortcut="customers" style="flex:1">' + Icons.svg('users', 14) + ' مشتریان</button>' +
			'<button class="btn btn-sm" data-shortcut="reviews" style="flex:1">' + Icons.svg('comment', 14) + ' دیدگاه‌ها</button>' +
			'<button class="btn btn-sm" data-shortcut="woo-reports" style="flex:1">' + Icons.svg('chart', 14) + ' گزارش</button>' +
			'</div>' +
			'<button class="btn btn-primary btn-block" id="new-product" style="margin-bottom:10px">' + Icons.svg('plus', 16) + ' محصول جدید</button>' +
			'<div class="seg">' + filters.map(function (item) {
				return '<button data-stock="' + item.slug + '" class="' + (state.stock === item.slug ? 'active' : '') + '">' + item.label + '</button>';
			}).join('') + '</div>' +
			'<div class="search"><input class="input" id="product-search" placeholder="جست‌وجوی محصول یا SKU" value="' + UI.esc(state.search) + '" /></div>';

		if (!data.items.length) {
			html += UI.empty('📦', 'محصولی پیدا نشد.');
		} else {
			html += '<div class="list">' + data.items.map(function (product) {
				var stockText = product.stock === null ? product.stock_status : UI.num(product.stock) + ' عدد';
				return '<div class="list-item" data-product="' + product.id + '">' +
					'<img class="thumb" src="' + UI.esc(product.image || UI.placeholder) + '" alt="" loading="lazy" onerror="this.src=\'' + UI.placeholder + '\'" />' +
					'<div class="main">' +
					'<div class="title">' + UI.esc(product.name) + '</div>' +
					'<div class="meta">' +
					'<span>' + UI.money(product.price, symbol) + '</span>' +
					'<span>' + UI.esc(stockText) + '</span>' +
					(product.virtual ? '<span class="pill info">مجازی</span>' : '') +
					(product.downloadable ? '<span class="pill">دانلودی</span>' : '') +
					'</div>' +
					'</div>' +
					UI.statusPill(product.stock_status) +
					'</div>';
			}).join('') + '</div>';
		}



		return {
			html: html,
			title: 'محصولات',
			mount: function (root) {
				root.querySelectorAll('[data-stock]').forEach(function (button) {
					button.addEventListener('click', function () {
						filterState.products.stock = button.getAttribute('data-stock');
						App.go('products');
					});
				});

				var search = root.querySelector('#product-search');
				search.addEventListener('input', UI.debounce(function () {
					filterState.products.search = search.value.trim();
					App.go('products');
				}, 500));

				root.querySelectorAll('[data-product]').forEach(function (item) {
					item.addEventListener('click', function () {
						App.go('products/' + item.getAttribute('data-product'));
					});
				});

				root.querySelectorAll('[data-shortcut]').forEach(function (button) {
					button.addEventListener('click', function () {
						App.go(button.getAttribute('data-shortcut'));
					});
				});

				root.querySelector('#new-product').addEventListener('click', function () {
					App.go('product-edit/0');
				});
			}
		};
	});

	async function productDetail(id) {
		var product = await API.get('/woo/products/' + id);
		var symbol = (App.session.site && App.session.site.currency_symbol) || '';

		var badges = [];
		if (product.virtual) {
			badges.push('<span class="pill info">مجازی</span>');
		}
		if (product.downloadable) {
			badges.push('<span class="pill">دانلودی</span>');
		}
		if (product.featured) {
			badges.push('<span class="pill warn">ویژه</span>');
		}
		if (product.type_label) {
			badges.push('<span class="pill">' + UI.esc(product.type_label) + '</span>');
		}

		var html =
			'<div class="card">' +
			'<div class="row" style="gap:12px">' +
			(product.image ? '<img src="' + UI.esc(product.image) + '" alt="" style="width:76px;height:76px;border-radius:14px;object-fit:cover" />' : '') +
			'<div style="flex:1;min-width:0">' +
			'<div style="font-weight:700">' + UI.esc(product.name) + '</div>' +
			'<div class="tiny muted">SKU: ' + UI.esc(product.sku || '—') + ' • ' + UI.num(product.total_sales) + ' فروش</div>' +
			'<div style="margin-top:6px;display:flex;gap:6px;flex-wrap:wrap;align-items:center">' + UI.statusPill(product.stock_status) + badges.join('') + '</div>' +
			'</div>' +
			'</div>' +

			'<div class="metric-grid" style="margin-top:12px">' +
			'<div class="metric"><span class="label">قیمت</span><div class="value" style="font-size:15px">' + UI.money(product.price, symbol) + '</div></div>' +
			'<div class="metric"><span class="label">موجودی</span><div class="value">' + (product.stock === null ? '—' : UI.num(product.stock)) + '</div></div>' +
			'</div>' +

			(product.short_description ? '<div class="tiny muted" style="margin-top:10px">' + UI.esc(UI.trim(String(product.short_description).replace(/<[^>]+>/g, ' '), 200)) + '</div>' : '') +
			'</div>' +

			(product.permalink
				? '<div class="card">' +
					'<div class="card-title">لینک محصول</div>' +
					'<div class="tiny muted" dir="ltr" style="word-break:break-all;margin-bottom:8px">' + UI.esc(product.permalink) + '</div>' +
					'<div class="row" style="gap:8px">' +
					'<a class="btn btn-sm" style="flex:1" href="' + UI.esc(product.permalink) + '" target="_blank" rel="noopener">' + Icons.svg('eye', 14) + ' مشاهده صفحه</a>' +
					'<button type="button" class="btn btn-sm" style="flex:1" data-copy-link="' + UI.esc(product.permalink) + '">' + Icons.svg('link', 14) + ' کپی لینک</button>' +
					'</div>' +
					'</div>'
				: '') +

			(product.downloadable
				? '<div class="card">' +
					'<div class="card-title">' + Icons.svg('download', 17) + ' فایل‌های دانلودی</div>' +
					((product.downloads || []).length
						? (product.downloads || []).map(function (file) {
							return '<div class="row-between small" style="gap:8px;padding:8px 0;border-bottom:1px dashed var(--line)">' +
								'<div style="min-width:0;flex:1">' +
								'<div style="font-weight:600">' + UI.esc(file.name || 'فایل دانلودی') + '</div>' +
								'<div class="tiny muted" dir="ltr" style="word-break:break-all">' + UI.esc(file.file || '') + '</div>' +
								'</div>' +
								(file.file ? '<button type="button" class="btn btn-sm" data-copy-link="' + UI.esc(file.file) + '">کپی</button>' : '') +
								'</div>';
						}).join('')
						: '<p class="tiny muted" style="margin:0">فایلی برای این محصول ثبت نشده است. از «ویرایش کامل محصول» اضافه کنید.</p>') +
					'<div class="tiny muted" style="margin-top:8px">' +
					'سقف دانلود: ' + (Number(product.download_limit) === -1 || product.download_limit === undefined || product.download_limit === null ? 'نامحدود' : UI.num(product.download_limit)) +
					' • اعتبار لینک: ' + (Number(product.download_expiry) === -1 || product.download_expiry === undefined || product.download_expiry === null ? 'نامحدود' : UI.num(product.download_expiry) + ' روز') +
					'</div>' +
					'</div>'
				: '');

		if (!product.can_edit) {
			html += '<div class="notice warn">این محصول از نوع متغیر است؛ قیمت و موجودی هر تنوع باید در پیشخوان مدیریت شود.</div>' +
				'<div class="card"><button class="btn btn-block" data-admin>مشاهده در پیشخوان</button></div>';
		} else {
			html +=
				'<div class="card">' +
				'<div class="card-title">قیمت</div>' +
				'<div class="field"><label>قیمت عادی</label><input class="input" id="regular-price" inputmode="decimal" value="' + UI.esc(product.regular_price) + '" /></div>' +
				'<div class="field"><label>قیمت فروش ویژه (خالی = بدون تخفیف)</label><input class="input" id="sale-price" inputmode="decimal" value="' + UI.esc(product.sale_price === null ? '' : product.sale_price) + '" /></div>' +
				'<button class="btn btn-primary btn-block" id="save-price">ذخیره قیمت</button>' +
				'</div>' +

				'<div class="card">' +
				'<div class="card-title">موجودی</div>' +
				'<div class="row" style="gap:8px">' +
				'<button class="btn btn-sm" data-stock-step="-1">−</button>' +
				'<input class="input" id="stock-value" inputmode="numeric" value="' + UI.esc(product.stock === null ? 0 : product.stock) + '" style="text-align:center" />' +
				'<button class="btn btn-sm" data-stock-step="1">+</button>' +
				'</div>' +
				'<button class="btn btn-primary btn-block" id="save-stock" style="margin-top:10px">ذخیره موجودی</button>' +
				'</div>' +

					'<div class="card">' +
				'<div class="card-title">نوع محصول</div>' +
				'<label class="check-row"><input type="checkbox" id="quick-virtual"' + (product.virtual ? ' checked' : '') + ' /> محصول مجازی (بدون ارسال)</label>' +
				'<label class="check-row"><input type="checkbox" id="quick-downloadable"' + (product.downloadable ? ' checked' : '') + ' /> محصول قابل دانلود</label>' +
				'<button class="btn btn-block" id="save-digital" style="margin-top:8px">ذخیره نوع محصول</button>' +
				'</div>' +

				'<div class="card">' +
				'<button class="btn btn-primary btn-block" data-full-edit>' + Icons.svg('pen', 15) + ' ویرایش کامل محصول</button>' +
				'<button class="btn btn-block" data-admin style="margin-top:8px">مشاهده در پیشخوان</button>' +
				'</div>';
		}

		return {
			html: html,
			title: 'محصول',
			back: true,
			mount: function (root) {
				root.querySelectorAll('[data-copy-link]').forEach(function (button) {
					button.addEventListener('click', function () {
						var link = button.getAttribute('data-copy-link') || '';

						if (navigator.clipboard && navigator.clipboard.writeText) {
							navigator.clipboard.writeText(link).then(function () {
								UI.toast('لینک کپی شد', 'ok');
							}).catch(function () {
								UI.toast('کپی لینک ممکن نشد', 'err');
							});
						} else {
							UI.toast('کپی لینک در این دستگاه پشتیبانی نمی‌شود', 'err');
						}
					});
				});

				var fullEdit = root.querySelector('[data-full-edit]');
				if (fullEdit) {
					fullEdit.addEventListener('click', function () {
						App.go('product-edit/' + id);
					});
				}

				var admin = root.querySelector('[data-admin]');
				if (admin) {
					admin.addEventListener('click', function () {
						var base = (App.session.site && App.session.site.url) || location.origin;
						window.open(base.replace(/\/$/, '') + '/wp-admin/post.php?post=' + id + '&action=edit', '_blank', 'noopener');
					});
				}

				var quickDownloadable = root.querySelector('#quick-downloadable');
				var quickVirtual = root.querySelector('#quick-virtual');
				if (quickDownloadable && quickVirtual) {
					quickDownloadable.addEventListener('change', function () {
						if (quickDownloadable.checked) {
							quickVirtual.checked = true;
						}
					});
					root.querySelector('#save-digital').addEventListener('click', async function () {
						var button = this;
						button.disabled = true;
						try {
							await API.post('/woo/products/' + id + '/update', {
								virtual: quickVirtual.checked,
								downloadable: quickDownloadable.checked
							});
							UI.toast('نوع محصول ذخیره شد', 'ok');
							App.go('products/' + id, true);
						} catch (error) {
							UI.toast(error.message, 'err');
						} finally {
							button.disabled = false;
						}
					});
				}

				var savePrice = root.querySelector('#save-price');
				if (savePrice) {
					savePrice.addEventListener('click', async function () {
						savePrice.disabled = true;
						try {
							await API.post('/woo/products/' + id + '/price', {
								regular_price: root.querySelector('#regular-price').value,
								sale_price: root.querySelector('#sale-price').value
							});
							UI.toast('قیمت ذخیره شد', 'ok');
							App.go('products/' + id, true);
						} catch (error) {
							UI.toast(error.message, 'err');
						} finally {
							savePrice.disabled = false;
						}
					});
				}

				root.querySelectorAll('[data-stock-step]').forEach(function (button) {
					button.addEventListener('click', function () {
						var input = root.querySelector('#stock-value');
						var value = Number(input.value || 0) + Number(button.getAttribute('data-stock-step'));
						input.value = Math.max(0, value);
					});
				});

				var saveStock = root.querySelector('#save-stock');
				if (saveStock) {
					saveStock.addEventListener('click', async function () {
						saveStock.disabled = true;
						try {
							await API.post('/woo/products/' + id + '/stock', {
								stock: Number(root.querySelector('#stock-value').value || 0)
							});
							UI.toast('موجودی ذخیره شد', 'ok');
							App.go('products/' + id, true);
						} catch (error) {
							UI.toast(error.message, 'err');
						} finally {
							saveStock.disabled = false;
						}
					});
				}
			}
		};
	}

	function newProductSheet() {
		UI.sheet({
			title: 'محصول جدید',
			html:
				'<div class="field"><label>نام محصول</label><input class="input" id="np-name" /></div>' +
				'<div class="field"><label>قیمت</label><input class="input" id="np-price" inputmode="decimal" /></div>' +
				'<div class="field"><label>موجودی</label><input class="input" id="np-stock" inputmode="numeric" value="0" /></div>' +
				'<button class="btn btn-primary btn-block" id="np-save">ساخت محصول</button>',
			onMount: function (root, close) {
				var button = root.querySelector('#np-save');

				button.addEventListener('click', async function () {
					var name = root.querySelector('#np-name').value.trim();
					if (!name) {
						UI.toast('نام محصول لازم است', 'err');
						return;
					}

					button.disabled = true;
					try {
						await API.post('/woo/products', {
							name: name,
							regular_price: root.querySelector('#np-price').value,
							stock_quantity: Number(root.querySelector('#np-stock').value || 0),
							status: 'draft'
						});
						close();
						UI.toast('محصول به‌صورت پیش‌نویس ساخته شد', 'ok');
						App.go('products');
					} catch (error) {
						UI.toast(error.message, 'err');
					} finally {
						button.disabled = false;
					}
				});
			}
		});
	}
})();
