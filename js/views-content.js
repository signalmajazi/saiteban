/* سایت‌بان — محتوا، رسانه و دیدگاه‌ها */
(function () {
	'use strict';

	var contentState = { type: 'post', status: 'any', search: '', page: 1, lang: '' };
	window.__sbContentState = contentState;
	var commentState = { status: 'hold', search: '' };
	var mediaState = { search: '', mime: '', page: 1 };
	var contentFocusSearch = false;

	/**
	 * ساخت نشانی صفحه محتوا با فیلترهای فعلی.
	 *
	 * @param {object} overrides مقدارهای جایگزین.
	 * @returns {string}
	 */
	function contentUrl(overrides) {
		var state = {
			type: contentState.type,
			status: contentState.status,
			search: contentState.search,
			page: contentState.page,
			lang: contentState.lang
		};
		var key;

		overrides = overrides || {};

		for (key in overrides) {
			if (Object.prototype.hasOwnProperty.call(overrides, key)) {
				state[key] = overrides[key];
			}
		}

		var params = [];

		if (state.type && state.type !== 'post') {
			params.push('type=' + encodeURIComponent(state.type));
		}
		if (state.status && state.status !== 'any') {
			params.push('status=' + encodeURIComponent(state.status));
		}
		if (state.page && Number(state.page) > 1) {
			params.push('page=' + encodeURIComponent(state.page));
		}
		if (state.lang) {
			params.push('lang=' + encodeURIComponent(state.lang));
		}
		if (state.search) {
			params.push('s=' + encodeURIComponent(state.search));
		}

		return 'content' + (params.length ? '?' + params.join('&') : '');
	}

	/* ---------- لیست محتوا ---------- */

	App.register('content', async function (route) {
		if (!App.module('content')) {
			return { html: UI.empty('📝', 'بخش محتوا خاموش است.'), title: 'محتوا' };
		}

		if (route.id) {
			if (route.id === 'new') {
				var newType = route.query && route.query.get('type');
				if (newType) {
					contentState.type = newType;
				}
				return SBEditor.render(0);
			}
			return SBEditor.render(Number(route.id));
		}

		// فیلترهای این صفحه از آدرس خوانده می‌شوند تا هر بخش (برگه‌ها،
		// قالب‌ها، وبلاگ، صفحه فرود و…) نشانی مستقل و قابل‌اشتراک داشته باشد
		// و دکمه بازگشت مرورگر هم درست کار کند.
		var query = route.query || new URLSearchParams();
		contentState.type = query.get('type') || 'post';
		contentState.status = query.get('status') || 'any';
		contentState.page = Math.max(1, parseInt(query.get('page'), 10) || 1);
		contentState.lang = query.get('lang') || '';
		contentState.search = query.get('s') || '';

		// انواع محتوای همین سایت (نوشته، برگه، فیلم، خبر، …).
		var typeList = [];

		try {
			var typesData = await API.get('/types');
			typeList = (typesData.items || []).filter(function (item) {
				return Number(item.count) > 0 || item.slug === 'post' || item.slug === 'page';
			});
		} catch (error) {
			typeList = [];
		}

		if (!typeList.length) {
			typeList = [{ slug: 'post', name: 'نوشته‌ها' }, { slug: 'page', name: 'برگه‌ها' }];
		}

		// اگر نوع انتخاب‌شده در این سایت نیست، برگرد به نوشته.
		if (!typeList.some(function (item) { return item.slug === contentState.type; })) {
			contentState.type = 'post';
		}

		var data = await API.get('/posts', {
			type: contentState.type,
			status: contentState.status,
			search: contentState.search,
			page: contentState.page,
			per_page: 20,
			lang: contentState.lang
		});

		var statuses = [
			{ slug: 'any', label: 'همه' },
			{ slug: 'publish', label: 'منتشرشده' },
			{ slug: 'draft', label: 'پیش‌نویس' },
			{ slug: 'pending', label: 'در انتظار' },
			{ slug: 'future', label: 'زمان‌بندی' },
			{ slug: 'trash', label: 'زباله‌دان' }
		];

		var statusCounts = data.status_counts || null;

		var isPage = contentState.type === 'page';
		var typeIcons = { post: 'pen', page: 'file', product: 'box' };
		var currentType = typeList.filter(function (item) { return item.slug === contentState.type; })[0];
		var currentLabel = (currentType && currentType.name) || (isPage ? 'برگه' : 'نوشته');

		var html =
			'<div class="content-hero">' +
			'<div class="content-top">' +
			'<button class="btn btn-primary btn-sm" id="new-post-top">' + Icons.svg('plus', 16) + ' ' + (isPage ? 'برگه جدید' : 'نوشته جدید') + '</button>' +
			'<span class="content-count tiny muted">' + UI.num(data.total || 0) + ' مورد</span>' +
			'<button class="btn btn-sm" id="export-csv">' + Icons.svg('download', 14) + ' CSV</button>' +
			'</div>' +
			'<div class="seg seg-block type-tabs" role="tablist">' + typeList.map(function (item) {
				var active = contentState.type === item.slug;

				return '<button type="button" role="tab" aria-selected="' + (active ? 'true' : 'false') + '" data-type="' + UI.esc(item.slug) + '" class="type-tab' + (active ? ' active' : '') + '" title="' + UI.esc(item.name) + '">' +
					'<span class="type-ico">' + Icons.svg(typeIcons[item.slug] || 'video', 15) + '</span>' +
					'<span class="type-name">' + UI.esc(item.name) + '</span>' +
					'<span class="type-count">' + UI.num(item.count || 0) + '</span>' +
					'</button>';
			}).join('') + '</div>' +
			'<div class="search"><input class="input" id="content-search" placeholder="جست‌وجو در ' + UI.esc(currentLabel) + '" value="' + UI.esc(contentState.search) + '" /></div>' +
			'<div class="seg status-tabs">' + statuses.map(function (item) {
				var count = statusCounts && typeof statusCounts[item.slug] !== 'undefined' ? statusCounts[item.slug] : null;

				return '<button type="button" data-status="' + item.slug + '" class="' + (contentState.status === item.slug ? 'active' : '') + '">' +
					'<span>' + item.label + '</span>' +
					(count !== null ? '<span class="seg-count">' + UI.num(count) + '</span>' : '') +
					'</button>';
			}).join('') + '</div>' +
			((data.languages && data.languages.length > 1)
				? '<div class="seg">' +
					'<button data-lang="" class="' + (!contentState.lang ? 'active' : '') + '">همه زبان‌ها</button>' +
					data.languages.map(function (lang) {
						return '<button data-lang="' + UI.esc(lang.slug) + '" class="' + (contentState.lang === lang.slug ? 'active' : '') + '">' + UI.esc(lang.name || lang.slug) + '</button>';
					}).join('') + '</div>'
				: '') +
			'</div>';

		if (!data.items.length) {
			html += '<div class="empty-state">' +
				'<div class="empty-icon">' + Icons.svg(isPage ? 'file' : 'pen', 30) + '</div>' +
				'<strong>' + (isPage ? 'برگه‌ای' : 'نوشته‌ای') + ' نیست</strong>' +
				'<p class="tiny muted">' + (contentState.search ? 'برای این جست‌وجو چیزی پیدا نشد.' : 'اولین ' + (isPage ? 'برگه' : 'نوشته') + ' را بسازید.') + '</p>' +
				'<button class="btn btn-primary" id="new-post">' + Icons.svg('plus', 18) + ' ' + (isPage ? 'برگه جدید' : 'نوشته جدید') + '</button>' +
				'</div>';
		} else {
			var isTrashView = contentState.status === 'trash';

			// نوار انتخاب بالای فهرست است و با تیک‌خوردن هر مورد، به پایین صفحه
			// (بالای نوار تب‌ها) می‌چسبد تا روی فهرست بلند از دید خارج نشود.
			html += '<div class="bulk-bar" id="post-bulk">' +
				'<label class="bulk-all"><input type="checkbox" id="post-select-all" /><span>انتخاب همه</span></label>' +
				'<span class="bulk-count" id="post-bulk-count">برای ویرایش یا حذف، موارد را تیک بزنید</span>' +
				'<div class="bulk-actions">' +
				'<button type="button" class="btn btn-sm" id="post-bulk-edit" style="display:none">ویرایش</button>' +
				(isTrashView
					? '<button type="button" class="btn btn-sm" data-post-bulk="restore">بازگردانی</button>' +
						'<button type="button" class="btn btn-sm btn-danger" data-post-bulk="delete">حذف قطعی</button>'
					: '<button type="button" class="btn btn-sm" data-post-bulk="status" data-bulk-status="publish">انتشار</button>' +
						'<button type="button" class="btn btn-sm" data-post-bulk="status" data-bulk-status="draft">پیش‌نویس</button>' +
						'<button type="button" class="btn btn-sm" data-post-bulk="trash">زباله‌دان</button>' +
						'<button type="button" class="btn btn-sm btn-danger" data-post-bulk="delete">حذف قطعی</button>') +
				'<button type="button" class="btn btn-sm btn-ghost" id="post-bulk-clear">لغو</button>' +
				'</div>' +
				'</div>';

			html += '<div class="post-cards">' + data.items.map(function (post) {
				var excerpt = UI.trim(post.excerpt || '', 110);
				var badges = '';

				if (post.rating) {
					badges += '<span class="pill info">' + Icons.svg('star', 12) + ' ' + UI.esc(post.rating) + '</span>';
				}

				if (post.comment_count) {
					badges += '<span class="pill">' + Icons.svg('comment', 12) + ' ' + UI.num(post.comment_count) + '</span>';
				}

				if (post.reading_time) {
					badges += '<span class="pill">' + Icons.svg('clock', 12) + ' ' + UI.num(post.reading_time) + ' دقیقه</span>';
				}

				return '<article class="post-card" data-post="' + post.id + '">' +
					'<div class="post-card-thumb">' +
					(post.featured
						? '<img src="' + UI.esc(post.featured_url || post.featured) + '" alt="" loading="lazy" />'
						: '<span class="ph">' + Icons.svg('image', 22) + '</span>') +
					'</div>' +
					'<div class="post-card-body">' +
					'<div class="post-card-top">' + UI.statusPill(post.status) +
					(post.status === 'trash'
						? '<button type="button" class="btn btn-sm btn-primary" data-restore-post="' + post.id + '">بازگردانی</button>'
						: '') +
					'<label class="post-check-wrap" title="انتخاب برای ویرایش یا حذف">' +
					'<input type="checkbox" class="post-check" data-post-check="' + post.id + '" aria-label="انتخاب ' + UI.esc(post.title) + '" />' +
					'</label>' +
					'</div>' +
					'<h3 class="post-card-title">' + UI.esc(post.title) + '</h3>' +
					(excerpt ? '<p class="post-card-excerpt">' + UI.esc(excerpt) + '</p>' : '') +
					'<div class="post-card-meta">' +
					'<span>' + Icons.svg('clock', 12) + ' ' + UI.relative(post.modified) + '</span>' +
					badges +
					'</div>' +
					'</div>' +
					'</article>';
			}).join('') + '</div>';

			if (data.pages > 1) {
				html += '<div class="pager">' +
					'<button class="btn btn-sm" data-page="' + (contentState.page - 1) + '"' + (contentState.page <= 1 ? ' disabled' : '') + '>قبلی</button>' +
					'<span class="tiny muted">صفحه ' + UI.num(contentState.page) + ' از ' + UI.num(data.pages) + '</span>' +
					'<button class="btn btn-sm" data-page="' + (contentState.page + 1) + '"' + (contentState.page >= data.pages ? ' disabled' : '') + '>بعدی</button>' +
					'</div>';
			}
		}

		return {
			html: html,
			title: (currentType && currentType.name) || 'محتوا',
			mount: function (root) {
				root.querySelectorAll('[data-type]').forEach(function (button) {
					button.addEventListener('click', function () {
						App.go(contentUrl({
							type: button.getAttribute('data-type'),
							page: 1
						}));
					});
				});

				root.querySelectorAll('[data-status]').forEach(function (button) {
					button.addEventListener('click', function () {
						App.go(contentUrl({
							status: button.getAttribute('data-status'),
							page: 1
						}));
					});
				});

				root.querySelectorAll('[data-page]').forEach(function (button) {
					button.addEventListener('click', function () {
						if (button.disabled) {
							return;
						}
						App.go(contentUrl({ page: Number(button.getAttribute('data-page')) }));
					});
				});

				var search = root.querySelector('#content-search');

				if (search) {
					if (contentFocusSearch) {
						contentFocusSearch = false;
						search.focus();
						search.setSelectionRange(search.value.length, search.value.length);
					}

					search.addEventListener('input', UI.debounce(function () {
						contentFocusSearch = true;
						App.go(contentUrl({
							search: search.value.trim(),
							page: 1
						}), true);
					}, 500));
				}

				root.querySelectorAll('[data-lang]').forEach(function (button) {
					button.addEventListener('click', function () {
						App.go(contentUrl({
							lang: button.getAttribute('data-lang'),
							page: 1
						}));
					});
				});

				var exportButton = root.querySelector('#export-csv');
				if (exportButton) {
					exportButton.addEventListener('click', async function () {
						exportButton.disabled = true;
						try {
							var result = await API.get('/posts/export', {
								type: contentState.type,
								status: contentState.status,
								search: contentState.search
							});
							var blob = new Blob([result.csv || ''], { type: 'text/csv;charset=utf-8' });
							var url = URL.createObjectURL(blob);
							var link = document.createElement('a');
							link.href = url;
							link.download = result.filename || 'posts.csv';
							document.body.appendChild(link);
							link.click();
							document.body.removeChild(link);
							setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
							UI.toast(UI.num(result.count || 0) + ' مورد در فایل CSV ذخیره شد', 'ok');
						} catch (error) {
							UI.toast(error.message, 'err');
						}
						exportButton.disabled = false;
					});
				}

				var bulkBar = root.querySelector('#post-bulk');
				var selectAll = root.querySelector('#post-select-all');

				function selectedPostIds() {
					var ids = [];
					root.querySelectorAll('[data-post-check]').forEach(function (input) {
						if (input.checked) {
							ids.push(Number(input.getAttribute('data-post-check')));
						}
					});
					return ids;
				}

				function refreshPostBulk() {
					var ids = selectedPostIds();
					var checks = root.querySelectorAll('[data-post-check]');

					checks.forEach(function (input) {
						var card = input.closest('.post-card');
						if (card) {
							card.classList.toggle('is-selected', input.checked);
						}
					});

					if (selectAll) {
						selectAll.checked = checks.length > 0 && ids.length === checks.length;
						selectAll.indeterminate = ids.length > 0 && ids.length < checks.length;
						selectAll.disabled = checks.length === 0;
					}

					if (!bulkBar) {
						return;
					}

					var count = bulkBar.querySelector('#post-bulk-count');
					if (count) {
						count.textContent = ids.length
							? UI.num(ids.length) + ' مورد انتخاب شد'
							: 'برای ویرایش یا حذف، موارد را تیک بزنید';
					}

					bulkBar.classList.toggle('has-selection', ids.length > 0);
					bulkBar.querySelectorAll('[data-post-bulk]').forEach(function (button) {
						button.disabled = ids.length === 0;
					});
					var editButton = bulkBar.querySelector('#post-bulk-edit');
					if (editButton) {
						editButton.style.display = ids.length === 1 ? '' : 'none';
						editButton.disabled = ids.length !== 1;
					}
				}

				// تیک‌ها، انتخاب همه و دکمه‌های عملیات دسته‌ای با یک شنوندهٔ مشترک
				// روی ریشهٔ صفحه مدیریت می‌شوند تا بعد از هر رندر دوباره وصل شوند.
				root.addEventListener('change', function (event) {
					var check = event.target.closest('[data-post-check]');

					if (check) {
						refreshPostBulk();
						return;
					}

					if (event.target.id === 'post-select-all') {
						var on = event.target.checked;
						root.querySelectorAll('[data-post-check]').forEach(function (input) {
							input.checked = on;
						});
						refreshPostBulk();
					}
				});

				root.addEventListener('click', async function (event) {
					var editSelected = event.target.closest('#post-bulk-edit');
					if (editSelected) {
						var editIds = selectedPostIds();
						if (editIds.length === 1) {
							App.go('content/' + editIds[0]);
						}
						return;
					}

					var clear = event.target.closest('#post-bulk-clear');
					if (clear) {
						root.querySelectorAll('[data-post-check]').forEach(function (input) {
							input.checked = false;
						});
						refreshPostBulk();
						return;
					}

					var bulkButton = event.target.closest('[data-post-bulk]');
					if (bulkButton) {
						if (bulkButton.disabled) {
							return;
						}
						var action = bulkButton.getAttribute('data-post-bulk');
						var ids = selectedPostIds();
						if (!ids.length) {
							return;
						}
						var payload = { action: action, ids: ids };
						if (action === 'status') {
							payload.status = bulkButton.getAttribute('data-bulk-status');
						}
						var confirmText = action === 'delete'
							? 'این ' + UI.num(ids.length) + ' مورد برای همیشه حذف شوند؟'
							: 'عملیات دسته‌ای روی ' + UI.num(ids.length) + ' مورد انجام شود؟';

						UI.confirm(confirmText, async function () {
							bulkButton.disabled = true;
							try {
								var result = await API.post('/posts/bulk', payload);
								UI.toast(result.message || 'انجام شد', result.failed ? 'err' : 'ok');
								App.go(contentUrl(), true);
							} catch (error) {
								UI.toast(error.message, 'err');
								bulkButton.disabled = false;
							}
						}, 'تأیید');
						return;
					}

					var restore = event.target.closest('[data-restore-post]');
					if (restore) {
						restore.disabled = true;

						try {
							await API.post('/posts/' + restore.getAttribute('data-restore-post') + '/restore', {});
							UI.toast('بازگردانده شد', 'ok');
							App.go(contentUrl(), true);
						} catch (error) {
							UI.toast(error.message, 'err');
							restore.disabled = false;
						}
						return;
					}

					var card = event.target.closest('[data-post]');
					if (card) {
						// تیک انتخاب نباید ویرایشگر را باز کند.
						if (event.target.closest('[data-post-check], .post-check-wrap')) {
							return;
						}

						App.go('content/' + card.getAttribute('data-post'));
					}
				});

				refreshPostBulk();

				['#new-post', '#new-post-top'].forEach(function (selector) {
					var node = root.querySelector(selector);

					if (node) {
						node.addEventListener('click', function () {
							App.go('content/new');
						});
					}
				});
			}
		};
	});

	/* ---------- انتخابگر رسانه ---------- */

	/* انتخاب‌گر مشترک رسانه در ui.js است؛ اینجا فقط میان‌بر نگه داشته می‌شود. */
	function pickMedia(callback, options) {
		UI.pickMedia(callback, options);
	}

	/* ---------- رسانه ---------- */

	var MEDIA_KINDS = [
		{ slug: '', label: 'همه', icon: 'grid' },
		{ slug: 'image', label: 'تصاویر', icon: 'image' },
		{ slug: 'video', label: 'ویدیوها', icon: 'video' },
		{ slug: 'audio', label: 'صداها', icon: 'music' },
		{ slug: 'document', label: 'اسناد', icon: 'file' }
	];

	var MEDIA_KIND_LABELS = {
		image: 'تصویر',
		video: 'ویدیو',
		audio: 'صدا',
		document: 'سند',
		other: 'فایل'
	};

	function mediaKindOf(item) {
		if (item.kind) {
			return item.kind;
		}

		if (item.is_image) {
			return 'image';
		}

		var mime = String(item.mime || '');

		if (mime.indexOf('video/') === 0) {
			return 'video';
		}

		if (mime.indexOf('audio/') === 0) {
			return 'audio';
		}

		return 'other';
	}

	function mediaTile(item) {
		var kind = mediaKindOf(item);
		var inner;

		if (kind === 'image') {
			inner = '<img src="' + UI.esc(item.url || item.thumb) + '" alt="' + UI.esc(item.alt || item.title || '') + '" loading="lazy" decoding="async" />';
		} else if (kind === 'video' && item.thumb) {
			inner = '<img src="' + UI.esc(item.thumb) + '" alt="" loading="lazy" decoding="async" />' +
				'<span class="media-badge">' + Icons.svg('video', 12) + (item.duration ? ' ' + UI.esc(item.duration) : '') + '</span>';
		} else if (kind === 'video') {
			inner = '<div class="media-kind">' + Icons.svg('video', 24) + '<span>' + (item.duration ? UI.esc(item.duration) : 'ویدیو') + '</span></div>';
		} else if (kind === 'audio') {
			inner = '<div class="media-kind">' + Icons.svg('music', 24) + '<span>' + UI.esc((item.mime || '').split('/').pop() || 'صدا') + '</span></div>';
		} else {
			var name = String(item.filename || item.title || '');
			var ext = name.indexOf('.') > -1 ? name.split('.').pop() : 'file';

			inner = '<div class="media-kind">' + Icons.svg('file', 24) + '<span>' + UI.esc(String(ext).slice(0, 5)) + '</span></div>';
		}

		return '<div class="media-item media-' + kind + '" data-media="' + item.id + '" title="' + UI.esc(item.title || '') + '">' +
			'<input type="checkbox" class="media-check" data-media-check="' + item.id + '" aria-label="انتخاب" />' +
			inner +
			'</div>';
	}

	function mediaSection(kind, list, total) {
		if (!list.length) {
			return '';
		}

		var meta = MEDIA_KINDS.filter(function (k) { return k.slug === kind; })[0] || { label: 'سایر', icon: 'file' };
		var shown = typeof total === 'number' && total > 0 ? total : list.length;

		return '<div class="media-section" data-media-section="' + kind + '">' +
			'<div class="media-section-head">' + Icons.svg(meta.icon, 15) +
			'<span>' + meta.label + '</span>' +
			'<span class="type-count">' + UI.num(shown) + '</span></div>' +
			'<div class="media-grid">' + list.map(mediaTile).join('') + '</div>' +
			'</div>';
	}

	App.register('media', async function () {
		if (!App.module('media')) {
			return { html: UI.empty('🖼', 'بخش رسانه خاموش است.'), title: 'رسانه' };
		}

		var query = { per_page: 36, page: mediaState.page || 1, search: mediaState.search };

		if (mediaState.mime) {
			query.mime = mediaState.mime;
		}

		var data = await API.get('/media', query);
		var items = data.items || [];
		var counts = data.counts || {};
		var total = typeof counts.all !== 'undefined' ? counts.all : (data.total || 0);

		var html =
			'<div class="row media-actions">' +
			'<button class="btn btn-primary btn-sm" id="upload-media">' + Icons.svg('plus', 16) + ' آپلود فایل</button>' +
			'<span class="content-count tiny muted">' + UI.num(total) + ' فایل</span>' +
			'</div>' +
			'<input type="file" id="media-file" multiple class="hidden" />' +
			'<div class="search"><input class="input" id="media-search" placeholder="جست‌وجوی نام فایل" value="' + UI.esc(mediaState.search) + '" /></div>' +
			'<div class="seg seg-block media-tabs" role="tablist">' + MEDIA_KINDS.map(function (item) {
				var active = (mediaState.mime || '') === item.slug;
				var count = item.slug === '' ? total : (counts[item.slug] || 0);

				return '<button type="button" role="tab" aria-selected="' + (active ? 'true' : 'false') + '" data-mime="' + item.slug + '" class="type-tab' + (active ? ' active' : '') + '" title="' + item.label + '">' +
					'<span class="type-ico">' + Icons.svg(item.icon, 15) + '</span>' +
					'<span class="type-name">' + item.label + '</span>' +
					'<span class="type-count">' + UI.num(count) + '</span>' +
					'</button>';
			}).join('') + '</div>' +
			'<div class="media-toolbar">' +
			'<label class="row tiny" style="gap:6px;flex:1"><input type="checkbox" id="media-check-all" /> انتخاب همه</label>' +
			'<button class="btn btn-sm btn-danger" id="media-bulk-delete" style="display:none"></button>' +
			'</div>';

		if (!items.length) {
			html += UI.empty('🖼', mediaState.search ? 'فایلی با این نام پیدا نشد.' : 'فایلی در این بخش نیست.');
		} else if (mediaState.mime) {
			html += mediaSection(mediaState.mime, items, counts[mediaState.mime]);
		} else {
			// نمای «همه»: هر نوع در بخش جدا تا عکس‌ها و ویدیوها قاطی نشوند.
			var groups = { image: [], video: [], audio: [], document: [], other: [] };

			items.forEach(function (item) {
				var kind = mediaKindOf(item);
				(groups[kind] || groups.other).push(item);
			});

			['image', 'video', 'audio', 'document', 'other'].forEach(function (kind) {
				html += mediaSection(kind, groups[kind], mediaState.search ? 0 : (kind === 'other' ? 0 : counts[kind]));
			});
		}

		if (data.pages > 1) {
			var current = data.page || 1;

			html += '<div class="pager">' +
				'<button class="btn btn-sm" data-media-page="' + (current - 1) + '"' + (current <= 1 ? ' disabled' : '') + '>قبلی</button>' +
				'<span class="tiny muted">صفحه ' + UI.num(current) + ' از ' + UI.num(data.pages) + '</span>' +
				'<button class="btn btn-sm" data-media-page="' + (current + 1) + '"' + (current >= data.pages ? ' disabled' : '') + '>بعدی</button>' +
				'</div>';
		}

		return {
			html: html,
			title: 'رسانه',
			back: true,
			mount: function (root) {
				var search = root.querySelector('#media-search');
				search.addEventListener('input', UI.debounce(function () {
					mediaState.search = search.value.trim();
					mediaState.page = 1;
					App.go('media', true);
				}, 500));

				root.querySelectorAll('[data-mime]').forEach(function (button) {
					button.addEventListener('click', function () {
						mediaState.mime = button.getAttribute('data-mime');
						mediaState.page = 1;
						App.go('media', true);
					});
				});

				root.querySelectorAll('[data-media-page]').forEach(function (button) {
					button.addEventListener('click', function () {
						if (button.disabled) {
							return;
						}
						mediaState.page = Number(button.getAttribute('data-media-page')) || 1;
						if (App.scrollTop) {
							App.scrollTop();
						}
						App.go('media', true);
					});
				});

				var input = root.querySelector('#media-file');

				root.querySelector('#upload-media').addEventListener('click', function () {
					input.click();
				});

				input.addEventListener('change', async function () {
					var files = Array.prototype.slice.call(input.files || []);
					if (!files.length) {
						return;
					}
					var done = 0;
					var failed = 0;
					for (var i = 0; i < files.length; i++) {
						UI.toast('در حال آپلود ' + UI.num(i + 1) + ' از ' + UI.num(files.length) + '…');
						try {
							await API.upload('/media', files[i], { title: files[i].name });
							done++;
						} catch (error) {
							failed++;
						}
					}
					UI.toast(UI.num(done) + ' فایل آپلود شد' + (failed ? ' و ' + UI.num(failed) + ' ناموفق بود.' : '.'), failed ? 'err' : 'ok');
					if (done) {
						mediaState.page = 1;
						mediaState.mime = '';
						App.go('media', true);
					}
				});

				var checkAll = root.querySelector('#media-check-all');
				var bulkDelete = root.querySelector('#media-bulk-delete');

				function selectedMediaIds() {
					var ids = [];
					root.querySelectorAll('[data-media-check]').forEach(function (box) {
						if (box.checked) {
							ids.push(Number(box.getAttribute('data-media-check')));
						}
					});
					return ids;
				}

				function refreshMediaBulk() {
					var ids = selectedMediaIds();
					if (bulkDelete) {
						bulkDelete.style.display = ids.length ? '' : 'none';
						bulkDelete.textContent = 'حذف ' + UI.num(ids.length) + ' فایل';
					}
				}

				if (checkAll) {
					checkAll.addEventListener('change', function () {
						root.querySelectorAll('[data-media-check]').forEach(function (box) {
							box.checked = checkAll.checked;
						});
						refreshMediaBulk();
					});
				}

				root.querySelectorAll('[data-media-check]').forEach(function (box) {
					box.addEventListener('click', function (event) {
						event.stopPropagation();
					});
					box.addEventListener('change', refreshMediaBulk);
				});

				if (bulkDelete) {
					bulkDelete.addEventListener('click', function () {
						var ids = selectedMediaIds();
						if (!ids.length) {
							return;
						}
						UI.confirm('این ' + UI.num(ids.length) + ' فایل برای همیشه حذف شوند؟', async function () {
							bulkDelete.disabled = true;
							try {
								var result = await API.post('/media/bulk', { ids: ids });
								UI.toast(result.message || 'حذف شد', result.failed ? 'err' : 'ok');
								App.go('media', true);
							} catch (error) {
								UI.toast(error.message, 'err');
								bulkDelete.disabled = false;
							}
						}, 'حذف فایل‌ها');
					});
				}

				root.querySelectorAll('[data-media]').forEach(function (node) {
					node.addEventListener('click', function (event) {
						if (event.target.closest('[data-media-check]')) {
							return;
						}
						var id = Number(node.getAttribute('data-media'));
						var media = items.filter(function (row) {
							return row.id === id;
						})[0];

						if (!media) {
							return;
						}

						var kind = mediaKindOf(media);
						var preview;

						if (kind === 'video') {
							preview = '<video src="' + UI.esc(media.url) + '" controls playsinline preload="metadata" style="width:100%;max-height:55vh;border-radius:14px;background:#000"></video>';
						} else if (kind === 'audio') {
							preview = '<audio src="' + UI.esc(media.url) + '" controls preload="metadata" style="width:100%"></audio>';
						} else if (kind === 'image') {
							preview = '<img src="' + UI.esc(media.url) + '" alt="' + UI.esc(media.alt || media.title || '') + '" style="width:100%;border-radius:14px" />';
						} else {
							preview = '<div class="media-file-box">' + Icons.svg('file', 34) +
								'<div class="small" style="margin-top:6px;overflow-wrap:anywhere">' + UI.esc(media.filename || media.title || '') + '</div></div>';
						}

						UI.sheet({
							title: media.title,
							html:
								preview +
								'<p class="tiny muted" style="margin-top:8px">' + (MEDIA_KIND_LABELS[kind] || 'فایل') + ' • ' + UI.esc(media.mime) + ' • ' + UI.bytes(media.filesize) +
								(media.width ? ' • ' + UI.num(media.width) + '×' + UI.num(media.height) : '') +
								(media.duration ? ' • ' + UI.esc(media.duration) : '') + '</p>' +
								'<div class="row" style="gap:8px;margin-top:10px">' +
								(media.is_image
									? '<button class="btn btn-sm btn-primary" id="edit-file" style="flex:1">' + Icons.svg('pen', 14) + ' ویرایش و برش</button>'
									: '') +
								'<button class="btn btn-sm" id="open-file" style="flex:1">باز کردن</button>' +
								'</div>' +
								'<button class="btn btn-sm btn-block" id="edit-meta" style="margin-top:8px">ویرایش عنوان، متن جایگزین و توضیح</button>' +
								'<button class="btn btn-sm btn-danger btn-block" id="del-file" style="margin-top:8px">حذف فایل</button>',
							onMount: function (sheet, close) {
								var metaBtn = sheet.querySelector('#edit-meta');

								if (metaBtn) {
									metaBtn.addEventListener('click', async function () {
										close();
										try {
											var info = await API.get('/media/' + media.id);
											UI.sheet({
												title: 'ویرایش مشخصات فایل',
												html:
													'<div class="field"><label>عنوان</label><input class="input" id="m-title" value="' + UI.esc(info.title || '') + '" /></div>' +
													'<div class="field"><label>متن جایگزین (alt)</label><input class="input" id="m-alt" value="' + UI.esc(info.alt || '') + '" /></div>' +
													'<div class="field"><label>زیرنویس</label><textarea class="textarea" id="m-caption" style="min-height:70px">' + UI.esc(info.caption || '') + '</textarea></div>' +
													'<div class="field"><label>توضیح</label><textarea class="textarea" id="m-desc" style="min-height:90px">' + UI.esc(info.description || '') + '</textarea></div>' +
													'<button class="btn btn-primary btn-block" id="m-save">ذخیره</button>',
												onMount: function (mSheet, mClose) {
													mSheet.querySelector('#m-save').addEventListener('click', async function () {
														var save = mSheet.querySelector('#m-save');
														save.disabled = true;
														try {
															await API.post('/media/' + media.id + '/update', {
																title: mSheet.querySelector('#m-title').value.trim(),
																alt: mSheet.querySelector('#m-alt').value.trim(),
																caption: mSheet.querySelector('#m-caption').value,
																description: mSheet.querySelector('#m-desc').value
															});
															UI.toast('مشخصات ذخیره شد', 'ok');
															mClose();
															App.go('media', true);
														} catch (error) {
															UI.toast(error.message, 'err');
															save.disabled = false;
														}
													});
												}
											});
										} catch (error) {
											UI.toast(error.message, 'err');
										}
									});
								}

								var editBtn = sheet.querySelector('#edit-file');

								if (editBtn) {
									editBtn.addEventListener('click', function () {
										close();

										ImageEditor.open(media, function (updated) {
											if (updated) {
												UI.toast('نسخه تازه در کتابخانه ساخته شد', 'ok');
												App.go('media', true);
											}
										});
									});
								}

								sheet.querySelector('#open-file').addEventListener('click', function () {
									window.open(media.url, '_blank', 'noopener');
								});

								sheet.querySelector('#del-file').addEventListener('click', function () {
									close();
									UI.confirm('این فایل برای همیشه حذف شود؟', async function () {
										try {
											await API.del('/media/' + media.id);
											UI.toast('حذف شد', 'ok');
											App.go('media', true);
										} catch (error) {
											UI.toast(error.message, 'err');
										}
									}, 'حذف');
								});
							}
						});
					});
				});
			}
		};
	});

	/* ---------- دیدگاه‌ها ---------- */

	App.register('comments', async function () {
		if (!App.module('comments')) {
			return { html: UI.empty('💬', 'بخش دیدگاه‌ها خاموش است.'), title: 'دیدگاه‌ها' };
		}

		var data = await API.get('/comments', {
			status: commentState.status,
			search: commentState.search,
			per_page: 25
		});

		var counts = data.counts || {};
		var filters = [
			{ slug: 'hold', label: 'در انتظار (' + UI.num(counts.pending || 0) + ')' },
			{ slug: 'approve', label: 'تأییدشده' },
			{ slug: 'spam', label: 'اسپم' },
			{ slug: 'all', label: 'همه' }
		];

		var html =
			'<div class="seg">' + filters.map(function (item) {
				return '<button data-cstatus="' + item.slug + '" class="' + (commentState.status === item.slug ? 'active' : '') + '">' + item.label + '</button>';
			}).join('') + '</div>' +
			'<div class="row" style="gap:8px;margin-bottom:8px">' +
			'<label class="row tiny" style="gap:6px;flex:1"><input type="checkbox" id="comment-check-all" /> انتخاب همه</label>' +
			'<button class="btn btn-sm btn-danger" id="comment-bulk-delete" style="display:none"></button>' +
			'</div>' +
			'<div class="card" id="comment-bulk" style="display:none">' +
			'<div class="small" id="comment-bulk-count" style="margin-bottom:8px"></div>' +
			'<div class="row" style="gap:6px;flex-wrap:wrap">' +
			'<button class="btn btn-sm" data-cbulk="approve">تأیید</button>' +
			'<button class="btn btn-sm" data-cbulk="unapprove">در انتظار</button>' +
			'<button class="btn btn-sm" data-cbulk="spam">اسپم</button>' +
			'<button class="btn btn-sm" data-cbulk="trash">زباله‌دان</button>' +
			'<button class="btn btn-sm btn-danger" data-cbulk="delete">حذف قطعی</button>' +
			'</div>' +
			'</div>';

		if (!data.items.length) {
			html += UI.empty('💬', 'دیدگاهی در این بخش نیست.');
		} else {
			html += data.items.map(function (comment) {
				var actions = '';

				if (comment.status !== 'approved') {
					actions += '<button class="btn btn-sm" data-approve="' + comment.id + '">تأیید</button>';
				}
				actions += '<button class="btn btn-sm" data-edit-comment="' + comment.id + '">ویرایش</button>';
				actions += '<button class="btn btn-sm" data-reply="' + comment.id + '">پاسخ</button>';
				actions += '<button class="btn btn-sm btn-danger" data-spam="' + comment.id + '">اسپم</button>';
				actions += '<button class="btn btn-sm" data-trash="' + comment.id + '">حذف</button>';

				return '<div class="card">' +
					'<div class="row" style="gap:10px;align-items:flex-start">' +
					'<input type="checkbox" data-comment-check="' + comment.id + '" aria-label="انتخاب" style="margin-top:4px" />' +
					'<img class="avatar" src="' + UI.esc(comment.avatar) + '" alt="" />' +
					'<div style="flex:1;min-width:0">' +
					'<div class="row-between"><strong class="small">' + UI.esc(comment.author) + '</strong>' + UI.statusPill(comment.status === 'approved' ? 'approved' : (comment.status === 'pending' ? 'pending_comment' : comment.status)) + '</div>' +
					'<div class="tiny muted">' + UI.relative(comment.date) + ' • ' + UI.esc(UI.trim(comment.post_title, 30)) + '</div>' +
					'<div class="small" style="margin-top:6px">' + UI.esc(UI.trim(comment.content, 240)) + '</div>' +
					'</div>' +
					'</div>' +
					'<div class="row" style="gap:6px;margin-top:10px;flex-wrap:wrap">' + actions + '</div>' +
					'</div>';
			}).join('');
		}

		return {
			html: html,
			title: 'دیدگاه‌ها',
			back: true,
			mount: function (root) {
				root.querySelectorAll('[data-cstatus]').forEach(function (button) {
					button.addEventListener('click', function () {
						commentState.status = button.getAttribute('data-cstatus');
						App.go('comments', true);
					});
				});

				function moderate(id, action) {
					API.post('/comments/' + id + '/moderate', { action: action })
						.then(function () {
							UI.toast('انجام شد', 'ok');
							App.session = null;
							App.go('comments', true);
						})
						.catch(function (error) {
							UI.toast(error.message, 'err');
						});
				}

				var commentBulk = root.querySelector('#comment-bulk');
				var commentBulkDelete = root.querySelector('#comment-bulk-delete');
				var commentCheckAll = root.querySelector('#comment-check-all');

				function selectedCommentIds() {
					var ids = [];
					root.querySelectorAll('[data-comment-check]').forEach(function (box) {
						if (box.checked) {
							ids.push(Number(box.getAttribute('data-comment-check')));
						}
					});
					return ids;
				}

				function refreshCommentBulk() {
					var ids = selectedCommentIds();
					if (commentBulk) {
						commentBulk.style.display = ids.length ? '' : 'none';
						var count = commentBulk.querySelector('#comment-bulk-count');
						if (count) {
							count.textContent = UI.num(ids.length) + ' دیدگاه انتخاب شد';
						}
					}
					if (commentBulkDelete) {
						commentBulkDelete.style.display = ids.length ? '' : 'none';
						commentBulkDelete.textContent = 'حذف ' + UI.num(ids.length) + ' دیدگاه';
					}
				}

				if (commentCheckAll) {
					commentCheckAll.addEventListener('change', function () {
						root.querySelectorAll('[data-comment-check]').forEach(function (box) {
							box.checked = commentCheckAll.checked;
						});
						refreshCommentBulk();
					});
				}

				root.querySelectorAll('[data-comment-check]').forEach(function (box) {
					box.addEventListener('change', refreshCommentBulk);
				});

				if (commentBulk) {
					commentBulk.querySelectorAll('[data-cbulk]').forEach(function (button) {
						button.addEventListener('click', function () {
							var action = button.getAttribute('data-cbulk');
							var ids = selectedCommentIds();
							if (!ids.length) {
								return;
							}
							UI.confirm(action === 'delete'
								? 'این ' + UI.num(ids.length) + ' دیدگاه برای همیشه حذف شوند؟'
								: 'عملیات دسته‌ای روی ' + UI.num(ids.length) + ' دیدگاه انجام شود؟', async function () {
								button.disabled = true;
								try {
									var result = await API.post('/comments/bulk', { action: action, ids: ids });
									UI.toast(result.message || 'انجام شد', result.failed ? 'err' : 'ok');
									App.session = null;
									App.go('comments', true);
								} catch (error) {
									UI.toast(error.message, 'err');
									button.disabled = false;
								}
							}, 'تأیید');
						});
					});
				}

				if (commentBulkDelete) {
					commentBulkDelete.addEventListener('click', function () {
						var ids = selectedCommentIds();
						if (!ids.length) {
							return;
						}
						UI.confirm('این ' + UI.num(ids.length) + ' دیدگاه برای همیشه حذف شوند؟', async function () {
							commentBulkDelete.disabled = true;
							try {
								var result = await API.post('/comments/bulk', { action: 'delete', ids: ids });
								UI.toast(result.message || 'حذف شد', result.failed ? 'err' : 'ok');
								App.session = null;
								App.go('comments', true);
							} catch (error) {
								UI.toast(error.message, 'err');
								commentBulkDelete.disabled = false;
							}
						}, 'حذف دیدگاه‌ها');
					});
				}

				root.querySelectorAll('[data-edit-comment]').forEach(function (button) {
					button.addEventListener('click', function () {
						var id = Number(button.getAttribute('data-edit-comment'));
						var comment = data.items.filter(function (row) { return row.id === id; })[0];
						if (!comment) {
							return;
						}

						var statusValue = comment.status === 'approved' ? 'approve' : (comment.status === 'pending' ? 'hold' : comment.status);

						UI.sheet({
							title: 'ویرایش دیدگاه',
							html:
								'<div class="field"><label>نام نویسنده</label><input class="input" id="ce-author" value="' + UI.esc(comment.author || '') + '" /></div>' +
								'<div class="field"><label>ایمیل</label><input class="input" id="ce-email" dir="ltr" value="' + UI.esc(comment.email || '') + '" /></div>' +
								'<div class="field"><label>متن دیدگاه</label><textarea class="textarea" id="ce-content" style="min-height:140px">' + UI.esc(comment.content || '') + '</textarea></div>' +
								'<div class="field"><label>وضعیت</label><select class="input" id="ce-status">' +
								'<option value="approve"' + (statusValue === 'approve' ? ' selected' : '') + '>تأییدشده</option>' +
								'<option value="hold"' + (statusValue === 'hold' ? ' selected' : '') + '>در انتظار</option>' +
								'<option value="spam"' + (statusValue === 'spam' ? ' selected' : '') + '>اسپم</option>' +
								'<option value="trash"' + (statusValue === 'trash' ? ' selected' : '') + '>زباله‌دان</option>' +
								'</select></div>' +
								'<button class="btn btn-primary btn-block" id="ce-save">ذخیره</button>',
							onMount: function (sheet, close) {
								sheet.querySelector('#ce-save').addEventListener('click', async function () {
									var content = sheet.querySelector('#ce-content').value.trim();
									if (!content) {
										UI.toast('متن دیدگاه خالی است', 'err');
										return;
									}
									var save = sheet.querySelector('#ce-save');
									save.disabled = true;
									try {
										await API.post('/comments/' + id + '/edit', {
											author: sheet.querySelector('#ce-author').value.trim(),
											email: sheet.querySelector('#ce-email').value.trim(),
											content: content,
											status: sheet.querySelector('#ce-status').value
										});
										UI.toast('دیدگاه ویرایش شد', 'ok');
										close();
										App.session = null;
										App.go('comments', true);
									} catch (error) {
										UI.toast(error.message, 'err');
										save.disabled = false;
									}
								});
							}
						});
					});
				});

				root.querySelectorAll('[data-approve]').forEach(function (button) {
					button.addEventListener('click', function () {
						moderate(button.getAttribute('data-approve'), 'approve');
					});
				});

				root.querySelectorAll('[data-spam]').forEach(function (button) {
					button.addEventListener('click', function () {
						moderate(button.getAttribute('data-spam'), 'spam');
					});
				});

				root.querySelectorAll('[data-trash]').forEach(function (button) {
					button.addEventListener('click', function () {
						moderate(button.getAttribute('data-trash'), 'trash');
					});
				});

				root.querySelectorAll('[data-reply]').forEach(function (button) {
					button.addEventListener('click', function () {
						var id = button.getAttribute('data-reply');

						UI.sheet({
							title: 'پاسخ به دیدگاه',
							html:
								'<div class="field"><textarea class="textarea" id="reply-text" style="min-height:110px" placeholder="متن پاسخ…"></textarea></div>' +
								'<button class="btn btn-primary btn-block" id="reply-send">ارسال پاسخ</button>',
							onMount: function (sheet, close) {
								sheet.querySelector('#reply-send').addEventListener('click', async function () {
									var content = sheet.querySelector('#reply-text').value.trim();
									if (!content) {
										UI.toast('متن پاسخ خالی است', 'err');
										return;
									}
									try {
										await API.post('/comments/' + id + '/reply', { content: content });
										close();
										UI.toast('پاسخ ارسال شد', 'ok');
										App.go('comments', true);
									} catch (error) {
										UI.toast(error.message, 'err');
									}
								});
							}
						});
					});
				});
			}
		};
	});

	/* ---------- طبقه‌بندی‌ها ---------- */

	var termsState = { type: 'post' };

	App.register('terms', async function () {
		if (!App.module('content')) {
			return { html: UI.empty(Icons.svg('tag', 30), 'بخش محتوا خاموش است.'), title: 'طبقه‌بندی‌ها' };
		}

		var types = [];

		try {
			var typesData = await API.get('/types');
			types = (typesData.items || []).filter(function (item) {
				return item.slug !== 'page';
			});
		} catch (error) {
			types = [];
		}

		if (!types.length) {
			types = [{ slug: 'post', name: 'نوشته‌ها' }];
		}

		if (!types.some(function (item) { return item.slug === termsState.type; })) {
			termsState.type = types[0].slug;
		}

		var data = await API.get('/taxonomies', { type: termsState.type });
		var taxonomies = (data.items || []).filter(function (item) {
			return item.slug !== 'post_format';
		});

		var html =
			'<div class="seg seg-block">' + types.map(function (item) {
				return '<button data-term-type="' + UI.esc(item.slug) + '" class="' + (termsState.type === item.slug ? 'active' : '') + '">' +
					UI.esc(item.name) + '</button>';
			}).join('') + '</div>';

		if (!taxonomies.length) {
			html += UI.empty(Icons.svg('tag', 30), 'طبقه‌بندی‌ای برای این نوع محتوا نیست.');
		}

		taxonomies.forEach(function (tax) {
			html += '<div class="card" data-tax-manage="' + UI.esc(tax.slug) + '">' +
				'<div class="card-title">' + Icons.svg('tag', 17) + ' ' + UI.esc(tax.label) +
				'<span class="tiny muted">' + UI.num((tax.terms || []).length) + '</span></div>' +
				'<div class="stack">' + (tax.terms || []).map(function (term) {
					return '<div class="row-between small">' +
						'<span>' + UI.esc(term.name) + '</span>' +
						'<span class="row" style="gap:8px">' +
						'<span class="pill">' + UI.num(term.count) + '</span>' +
						'<button class="link" data-edit-term="' + term.id + '" data-name="' + UI.esc(term.name) + '" data-slug="' + UI.esc(term.slug || '') + '" data-tax="' + UI.esc(tax.slug) + '">ویرایش</button>' +
						'<button class="link" data-del-term="' + term.id + '" data-tax="' + UI.esc(tax.slug) + '">حذف</button>' +
						'</span></div>';
				}).join('') + '</div>' +
				'<div class="new-term">' +
				'<input class="input" data-new-term-name="' + UI.esc(tax.slug) + '" placeholder="نام ' + UI.esc(tax.singular || tax.label) + ' تازه" />' +
				'<button class="btn btn-sm" data-new-term-save="' + UI.esc(tax.slug) + '">افزودن</button>' +
				'</div></div>';
		});

		return {
			html: html,
			title: 'طبقه‌بندی‌ها',
			back: true,
			mount: function (root) {
				root.querySelectorAll('[data-term-type]').forEach(function (button) {
					button.addEventListener('click', function () {
						termsState.type = button.getAttribute('data-term-type');
						App.go('terms', true);
					});
				});

				root.querySelectorAll('[data-new-term-save]').forEach(function (button) {
					button.addEventListener('click', async function () {
						var slug = button.getAttribute('data-new-term-save');
						var input = root.querySelector('[data-new-term-name="' + slug + '"]');
						var name = input ? input.value.trim() : '';

						if (!name) {
							UI.toast('نام را بنویسید', 'err');
							return;
						}

						button.disabled = true;

						try {
							await API.post('/terms', { taxonomy: slug, name: name, type: termsState.type });
							UI.toast('اضافه شد', 'ok');
							App.go('terms', true);
						} catch (error) {
							UI.toast(error.message, 'err');
							button.disabled = false;
						}
					});
				});

				root.querySelectorAll('[data-edit-term]').forEach(function (button) {
					button.addEventListener('click', function () {
						var id = button.getAttribute('data-edit-term');

						UI.sheet({
							title: 'ویرایش ترم',
							html:
								'<div class="field"><label>نام</label><input class="input" id="te-name" value="' + UI.esc(button.getAttribute('data-name')) + '" /></div>' +
								'<div class="field"><label>نامک (slug)</label><input class="input" id="te-slug" dir="ltr" value="' + UI.esc(button.getAttribute('data-slug')) + '" /></div>' +
								'<div class="field"><label>توضیح</label><textarea class="textarea" id="te-desc" style="min-height:70px"></textarea></div>' +
								'<button class="btn btn-primary btn-block" id="te-save">ذخیره</button>',
							onMount: function (sheet, close) {
								sheet.querySelector('#te-save').addEventListener('click', async function () {
									var name = sheet.querySelector('#te-name').value.trim();
									if (!name) {
										UI.toast('نام را بنویسید', 'err');
										return;
									}
									var payload = { name: name, slug: sheet.querySelector('#te-slug').value.trim() };
									var desc = sheet.querySelector('#te-desc').value;
									if (desc.trim()) {
										payload.description = desc;
									}
									var save = sheet.querySelector('#te-save');
									save.disabled = true;
									try {
										await API.put('/terms/' + id, payload);
										UI.toast('ترم ویرایش شد', 'ok');
										close();
										App.go('terms', true);
									} catch (error) {
										UI.toast(error.message, 'err');
										save.disabled = false;
									}
								});
							}
						});
					});
				});

				root.querySelectorAll('[data-del-term]').forEach(function (button) {
					button.addEventListener('click', function () {
						var id = button.getAttribute('data-del-term');
						var tax = button.getAttribute('data-tax');

						UI.confirm('این ترم حذف شود؟ نوشته‌ها پاک نمی‌شوند، فقط از این دسته خارج می‌شوند.', async function () {
							try {
								await API.del('/terms/' + id, { taxonomy: tax, type: termsState.type });
								UI.toast('حذف شد', 'ok');
								App.go('terms', true);
							} catch (error) {
								UI.toast(error.message, 'err');
							}
						}, 'حذف');
					});
				});
			}
		};
	});

	/* ---------- جست‌وجوی سراسری ---------- */

	App.register('search', async function (route) {
		var term = (route.query && route.query.get('q')) || '';

		var html =
			'<div class="search search-hero">' +
			'<input class="input" id="global-search" placeholder="جست‌وجو در نوشته‌ها، رسانه، کاربران و محصولات" value="' + UI.esc(term) + '" autofocus />' +
			'</div>' +
			'<div id="search-results">' +
			(term ? UI.loading('در حال جست‌وجو…') : '<div class="empty small">عبارتی بنویسید تا در همه بخش‌های سایت جست‌وجو شود.</div>') +
			'</div>';

		return {
			html: html,
			title: 'جست‌وجو',
			back: true,
			mount: function (root) {
				var input = root.querySelector('#global-search');
				var results = root.querySelector('#search-results');

				async function run(value) {
					var query = value.trim();

					if (!query) {
						results.innerHTML = '<div class="empty small">عبارتی بنویسید تا در همه بخش‌های سایت جست‌وجو شود.</div>';
						return;
					}

					results.innerHTML = UI.loading('در حال جست‌وجو…');

					var tasks = [
						API.get('/posts', { search: query, per_page: 8 }).then(function (data) {
							return { key: 'content', title: 'نوشته‌ها', items: (data.items || []).map(function (post) {
								return {
									title: post.title,
									sub: post.status,
									nav: 'content/' + post.id,
									icon: 'pen'
								};
							}) };
						}).catch(function () { return null; }),

						API.get('/media', { search: query, per_page: 8 }).then(function (data) {
							return { key: 'media', title: 'رسانه', items: (data.items || []).map(function (item) {
								return {
									title: item.title,
									sub: item.mime,
									nav: 'media',
									icon: 'image'
								};
							}) };
						}).catch(function () { return null; })
					];

					if (App.module('users')) {
						tasks.push(API.get('/users', { search: query, per_page: 8 }).then(function (data) {
							return { key: 'users', title: 'کاربران', items: (data.items || []).map(function (user) {
								return {
									title: user.name,
									sub: user.email,
									nav: 'users',
									icon: 'users'
								};
							}) };
						}).catch(function () { return null; }));
					}

					if (App.module('woo')) {
						tasks.push(API.get('/woo/products', { search: query, per_page: 8 }).then(function (data) {
							return { key: 'products', title: 'محصولات', items: (data.items || []).map(function (product) {
								return {
									title: product.name,
									sub: product.price,
									nav: 'products/' + product.id,
									icon: 'box'
								};
							}) };
						}).catch(function () { return null; }));
					}

					var groups = (await Promise.all(tasks)).filter(function (group) {
						return group && group.items.length;
					});

					if (!groups.length) {
						results.innerHTML = UI.empty(Icons.svg('search', 30), 'چیزی برای «' + query + '» پیدا نشد.');
						return;
					}

					results.innerHTML = groups.map(function (group) {
						return '<div class="card">' +
							'<div class="card-title">' + Icons.svg(group.items[0].icon, 17) + ' ' + UI.esc(group.title) +
							'<span class="tiny muted">' + UI.num(group.items.length) + '</span></div>' +
							'<div class="list">' + group.items.map(function (item) {
								return '<div class="list-item" data-go="' + UI.esc(item.nav) + '">' +
									'<span class="menu-ico">' + Icons.svg(item.icon, 18) + '</span>' +
									'<div class="main"><div class="title">' + UI.esc(UI.trim(item.title, 60)) + '</div>' +
									'<div class="meta">' + UI.esc(UI.trim(item.sub, 40)) + '</div></div>' +
									'<span class="muted">›</span></div>';
							}).join('') + '</div></div>';
					}).join('');

					results.querySelectorAll('[data-go]').forEach(function (row) {
						row.addEventListener('click', function () {
							App.go(row.getAttribute('data-go'));
						});
					});
				}

				input.addEventListener('input', UI.debounce(function () {
					var value = input.value;

					// نشانی هم به‌روز شود تا با برگشت، همان جست‌وجو بماند.
					if (history.replaceState) {
						history.replaceState(null, '', '#/search?q=' + encodeURIComponent(value));
					}

					run(value);
				}, 400));

				if (term) {
					run(term);
				}
			}
		};
	});
})();
