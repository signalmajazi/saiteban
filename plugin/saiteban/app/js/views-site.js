/* سایت‌بان — افزونه‌ها، قالب‌ها و نمای سایت */
(function () {
	'use strict';

	var pluginFilter = { filter: 'all', search: '' };

	function sectionTitle(key) {
		var map = {
			description: 'توضیحات',
			installation: 'نصب',
			changelog: 'تغییرات',
			faq: 'پرسش‌های متداول',
			screenshots: 'تصاویر'
		};
		return map[key] || key;
	}

	/* ---------- افزونه‌ها ---------- */

	App.register('plugins', async function () {
		if (!App.module('plugins')) {
			return { html: UI.empty('🧩', 'بخش افزونه‌ها خاموش است.'), title: 'افزونه‌ها' };
		}

		var data = await API.get('/plugins', {
			filter: pluginFilter.filter === 'all' ? '' : pluginFilter.filter,
			search: pluginFilter.search
		});

		var counts = data.counts || {
			total: data.total || 0,
			active: data.active || 0,
			inactive: Math.max(0, (data.total || 0) - (data.active || 0)),
			updates: data.updates || 0
		};

		var filters = [
			{ slug: 'all', label: 'همه (' + UI.num(counts.total) + ')' },
			{ slug: 'active', label: 'فعال (' + UI.num(counts.active) + ')' },
			{ slug: 'inactive', label: 'غیرفعال (' + UI.num(counts.inactive) + ')' },
			{ slug: 'updates', label: 'بروزرسانی (' + UI.num(counts.updates) + ')' }
		];

		var html =
			// افزودن همیشه اول است؛ بعد فهرست و جست‌وجو.
			'<div class="row" style="gap:8px;margin-bottom:10px">' +
			'<button class="btn btn-primary" id="plugin-browse" style="flex:1">' + Icons.svg('plus', 15) + ' نصب از مخزن</button>' +
			'<button class="btn" id="plugin-upload" style="flex:1">' + Icons.svg('box', 15) + ' آپلود zip</button>' +
			'</div>' +
			'<input type="file" id="plugin-file" accept=".zip" class="hidden" />' +
			'<div class="seg">' + filters.map(function (item) {
				return '<button data-pfilter="' + item.slug + '" class="' + (pluginFilter.filter === item.slug ? 'active' : '') + '">' + item.label + '</button>';
			}).join('') + '</div>' +
			'<div class="search"><input class="input" id="plugin-search" placeholder="جست‌وجوی افزونه" value="' + UI.esc(pluginFilter.search) + '" /></div>';

		if (counts.updates > 0 && data.can_update !== false) {
			html += '<button class="btn btn-primary btn-block" id="plugin-update-all" style="margin-bottom:10px">' +
				Icons.svg('refresh', 15) + ' به‌روزرسانی همه (' + UI.num(counts.updates) + ')</button>';
		}

		if (!data.items.length) {
			html += UI.empty('🧩', 'افزونه‌ای پیدا نشد.');
		} else {
			html += '<div class="row" style="gap:8px;margin-bottom:6px">' +
				'<label class="row tiny" style="gap:6px;flex:1"><input type="checkbox" id="plugin-check-all" /> انتخاب همه</label>' +
				'<span class="tiny muted">' + UI.num(data.total) + ' افزونه</span>' +
				'</div>' +
				'<div class="card" id="plugin-bulk" style="display:none;padding:10px">' +
				'<div class="small" id="plugin-bulk-count" style="margin-bottom:8px"></div>' +
				'<div class="row" style="gap:6px;flex-wrap:wrap">' +
				'<button class="btn btn-sm" data-pbulk="activate">فعال‌سازی</button>' +
				'<button class="btn btn-sm" data-pbulk="deactivate">غیرفعال‌سازی</button>' +
				'<button class="btn btn-sm btn-primary" data-pbulk="update">' + Icons.svg('refresh', 13) + ' بروزرسانی</button>' +
				'<button class="btn btn-sm btn-danger" data-pbulk="delete">حذف</button>' +
				'</div>' +
				'</div>' +
				'<div class="list">' + data.items.map(function (plugin) {
				var meta = [plugin.version ? 'نسخه ' + plugin.version : '', plugin.author];

				return '<div class="list-item" data-plugin="' + UI.esc(plugin.file) + '">' +
					(plugin.is_self
						? '<span style="width:18px"></span>'
						: '<input type="checkbox" data-pcheck="' + UI.esc(plugin.file) + '" aria-label="انتخاب" />') +
					'<div class="main">' +
					'<div class="title">' + UI.esc(plugin.name) + '</div>' +
					'<div class="meta">' + meta.filter(Boolean).map(function (part) {
						return '<span>' + UI.esc(part) + '</span>';
					}).join('') + '</div>' +
					'</div>' +
					(plugin.update ? '<span class="pill warn">' + UI.esc(plugin.update) + '</span>' : '') +
					'<span class="pill ' + (plugin.active ? 'ok' : '') + '">' + (plugin.active ? 'فعال' : 'غیرفعال') + '</span>' +
					'</div>';
			}).join('') + '</div>';
		}

		return {
			html: html,
			title: 'افزونه‌ها',
			back: true,
			mount: function (root) {
				root.querySelectorAll('[data-pfilter]').forEach(function (button) {
					button.addEventListener('click', function () {
						pluginFilter.filter = button.getAttribute('data-pfilter');
						App.go('plugins', true);
					});
				});

				var search = root.querySelector('#plugin-search');
				search.addEventListener('input', UI.debounce(function () {
					pluginFilter.search = search.value.trim();
					App.go('plugins', true);
				}, 500));

				var checkAll = root.querySelector('#plugin-check-all');
				var bulkBar = root.querySelector('#plugin-bulk');

				function selectedFiles() {
					var list = [];
					root.querySelectorAll('[data-pcheck]').forEach(function (input) {
						if (input.checked) {
							list.push(input.getAttribute('data-pcheck'));
						}
					});
					return list;
				}

				function refreshBulk() {
					var list = selectedFiles();
					if (!bulkBar) {
						return;
					}
					bulkBar.style.display = list.length ? '' : 'none';
					var count = bulkBar.querySelector('#plugin-bulk-count');
					if (count) {
						count.textContent = UI.num(list.length) + ' افزونه انتخاب شد';
					}
				}

				if (checkAll) {
					checkAll.addEventListener('change', function () {
						root.querySelectorAll('[data-pcheck]').forEach(function (input) {
							input.checked = checkAll.checked;
						});
						refreshBulk();
					});
				}

				root.querySelectorAll('[data-pcheck]').forEach(function (input) {
					input.addEventListener('click', function (event) {
						event.stopPropagation();
					});
					input.addEventListener('change', refreshBulk);
				});

				if (bulkBar) {
					bulkBar.querySelectorAll('[data-pbulk]').forEach(function (button) {
						button.addEventListener('click', function () {
							var action = button.getAttribute('data-pbulk');
							var files = selectedFiles();
							if (!files.length) {
								return;
							}
							var labels = { activate: 'فعال‌سازی', deactivate: 'غیرفعال‌سازی', delete: 'حذف', update: 'بروزرسانی' };

							if (action === 'update') {
								var updatable = data.items.filter(function (plugin) {
									return files.indexOf(plugin.file) > -1 && plugin.update;
								}).map(function (plugin) { return plugin.file; });

								if (!updatable.length) {
									UI.toast('برای افزونه‌های انتخاب‌شده بروزرسانی موجود نیست', 'err');
									return;
								}

								UI.confirm('به‌روزرسانی ' + UI.num(updatable.length) + ' افزونه انجام شود؟', async function () {
									button.disabled = true;
									try {
										var result = await API.post('/plugins/update', { files: updatable });
										UI.toast(result.message || 'به‌روزرسانی انجام شد', result.failed ? 'err' : 'ok');
										App.session = null;
										App.go('plugins', true);
									} catch (error) {
										UI.toast(error.message, 'err');
										button.disabled = false;
									}
								}, 'بروزرسانی');
								return;
							}

							UI.confirm(labels[action] + ' ' + UI.num(files.length) + ' افزونه انجام شود؟' + (action === 'delete' ? ' حذف برگشت‌پذیر نیست.' : ''), async function () {
								button.disabled = true;
								try {
									var result = await API.post('/plugins/bulk', { action: action, files: files });
									UI.toast(result.message || 'انجام شد', result.failed ? 'err' : 'ok');
									App.session = null;
									App.go('plugins', true);
								} catch (error) {
									UI.toast(error.message, 'err');
									button.disabled = false;
								}
							}, labels[action]);
						});
					});
				}

				var updateAll = root.querySelector('#plugin-update-all');
				if (updateAll) {
					updateAll.addEventListener('click', async function () {
						var fresh;
						try {
							fresh = await API.get('/plugins', { filter: 'updates', search: '' });
						} catch (error) {
							UI.toast(error.message, 'err');
							return;
						}
						var files = (fresh.items || []).filter(function (plugin) { return plugin.update; }).map(function (plugin) { return plugin.file; });
						if (!files.length) {
							UI.toast('بروزرسانی‌ای موجود نیست', 'err');
							return;
						}
						UI.confirm('همهٔ ' + UI.num(files.length) + ' افزونهٔ دارای بروزرسانی به‌روز شوند؟', async function () {
							updateAll.disabled = true;
							updateAll.innerHTML = '<span class="spin"></span> در حال به‌روزرسانی…';
							try {
								var result = await API.post('/plugins/update', { files: files });
								UI.toast(result.message || 'به‌روزرسانی انجام شد', result.failed ? 'err' : 'ok');
								App.session = null;
								App.go('plugins', true);
							} catch (error) {
								UI.toast(error.message, 'err');
								updateAll.disabled = false;
								updateAll.innerHTML = Icons.svg('refresh', 15) + ' به‌روزرسانی همه';
							}
						}, 'به‌روزرسانی همه');
					});
				}

				root.querySelectorAll('[data-plugin]').forEach(function (node) {
					node.addEventListener('click', function () {
						var file = node.getAttribute('data-plugin');
						var plugin = data.items.filter(function (row) {
							return row.file === file;
						})[0];

						if (plugin) {
							pluginSheet(plugin);
						}
					});
				});

				root.querySelector('#plugin-browse').addEventListener('click', browsePlugins);

				var input = root.querySelector('#plugin-file');
				root.querySelector('#plugin-upload').addEventListener('click', function () {
					input.click();
				});

				input.addEventListener('change', async function () {
					if (!input.files.length) {
						return;
					}
					UI.toast('در حال آپلود و نصب…');
					try {
						var result = await API.upload('/plugins/upload', input.files[0], {});
						UI.toast(result.message || 'نصب شد', 'ok');
						App.go('plugins', true);
					} catch (error) {
						UI.toast(error.message, 'err');
					}
				});
			}
		};
	});

	function pluginSheet(plugin) {
		UI.sheet({
			title: plugin.name,
			html:
				'<div class="tiny muted" style="margin-bottom:10px">' + UI.esc(plugin.file) +
				(plugin.version ? ' • نسخه ' + UI.esc(plugin.version) : '') + '</div>' +
				(plugin.description ? '<p class="small">' + UI.esc(UI.trim(plugin.description, 400)) + '</p>' : '') +
				(plugin.update ? '<div class="notice warn">نسخه ' + UI.esc(plugin.update) + ' در دسترس است.</div>' +
					'<button class="btn btn-primary btn-block" data-update style="margin-top:8px">' + Icons.svg('refresh', 15) + ' به‌روزرسانی به ' + UI.esc(plugin.update) + '</button>' : '') +

				'<div class="stack" style="margin-top:12px">' +
				(plugin.is_self
					? '<p class="tiny muted">افزونه سایت‌بان از داخل خودش قابل تغییر نیست.</p>'
					: (plugin.active
						? '<button class="btn btn-block" data-deactivate>غیرفعال کردن</button>'
						: '<button class="btn btn-primary btn-block" data-activate>فعال کردن</button>')) +
				(!plugin.active && !plugin.is_self ? '<button class="btn btn-danger btn-block" data-delete>حذف افزونه</button>' : '') +
				'<button class="btn btn-block btn-sm" data-pdetails>جزئیات از مخزن وردپرس</button>' +
				'</div>' +
				'<div id="plugin-details" style="margin-top:12px"></div>',

			onMount: function (sheet, close) {
				var detailsButton = sheet.querySelector('[data-pdetails]');
				var detailsBox = sheet.querySelector('#plugin-details');

				if (detailsButton) {
					detailsButton.addEventListener('click', async function () {
						detailsButton.disabled = true;
						detailsBox.innerHTML = UI.loading('در حال دریافت اطلاعات…');
						try {
							var info = await API.get('/plugins/details', { file: plugin.file, slug: plugin.slug });
							var sections = info.sections || {};
							var html = '<div class="small" style="line-height:1.9">' +
								'<div class="row-between"><span class="muted">نسخه مخزن</span><span>' + UI.esc(info.version || '—') + '</span></div>' +
								'<div class="row-between"><span class="muted">نیاز به وردپرس</span><span>' + UI.esc(info.requires || '—') + '</span></div>' +
								'<div class="row-between"><span class="muted">نیاز به PHP</span><span>' + UI.esc(info.requires_php || '—') + '</span></div>' +
								'<div class="row-between"><span class="muted">آخرین به‌روزرسانی</span><span>' + UI.esc(info.last_updated || '—') + '</span></div>' +
								'<div class="row-between"><span class="muted">نصب فعال</span><span>' + UI.num(info.active_installs || 0) + '</span></div>' +
								'</div>';
							Object.keys(sections).forEach(function (key) {
								if (key === 'description' || key === 'installation' || key === 'changelog' || key === 'faq' || key === 'screenshots') {
									html += '<div class="small" style="margin-top:10px"><strong>' + UI.esc(sectionTitle(key)) + '</strong>' +
										'<div class="muted">' + sections[key] + '</div></div>';
								}
							});
							if (info.homepage) {
								html += '<button class="btn btn-sm btn-block" data-phome style="margin-top:10px">صفحهٔ افزونه</button>';
							}
							detailsBox.innerHTML = html;
							var home = detailsBox.querySelector('[data-phome]');
							if (home) {
								home.addEventListener('click', function () {
									App.openUrl(info.homepage);
								});
							}
						} catch (error) {
							detailsBox.innerHTML = '<p class="small muted">' + UI.esc(error.message) + '</p>';
						}
						detailsButton.disabled = false;
					});
				}

				var updateButton = sheet.querySelector('[data-update]');
				if (updateButton) {
					updateButton.addEventListener('click', function () {
						UI.confirm('افزونه «' + plugin.name + '» به‌روزرسانی شود؟', async function () {
							updateButton.disabled = true;
							updateButton.innerHTML = '<span class="spin"></span>';
							try {
								var result = await API.post('/plugins/update', { files: [plugin.file] });
								var row = (result.results || [])[0] || {};
								UI.toast(row.message || result.message || 'به‌روزرسانی انجام شد', row.ok ? 'ok' : 'err');
								if (row.ok !== false) {
									close();
									App.session = null;
									App.go('plugins', true);
								} else {
									updateButton.disabled = false;
									updateButton.textContent = 'به‌روزرسانی';
								}
							} catch (error) {
								UI.toast(error.message, 'err');
								updateButton.disabled = false;
								updateButton.textContent = 'به‌روزرسانی';
							}
						}, 'به‌روزرسانی');
					});
				}

				var actions = {
					'[data-activate]': function () {
						return API.post('/plugins/activate', { file: plugin.file }).then(function () {
							UI.toast('فعال شد', 'ok');
							close();
							App.go('plugins', true);
						});
					},
					'[data-deactivate]': function () {
						return API.post('/plugins/deactivate', { file: plugin.file }).then(function () {
							UI.toast('غیرفعال شد', 'ok');
							close();
							App.go('plugins', true);
						});
					}
				};

				Object.keys(actions).forEach(function (selector) {
					var button = sheet.querySelector(selector);
					if (!button) {
						return;
					}
					button.addEventListener('click', function () {
						button.disabled = true;
						actions[selector]().catch(function (error) {
							UI.toast(error.message, 'err');
							button.disabled = false;
						});
					});
				});

				var del = sheet.querySelector('[data-delete]');
				if (del) {
					del.addEventListener('click', function () {
						close();
						UI.confirm('افزونه «' + plugin.name + '» برای همیشه حذف شود؟', async function () {
							try {
								await API.post('/plugins/delete', { file: plugin.file });
								UI.toast('حذف شد', 'ok');
								App.go('plugins', true);
							} catch (error) {
								UI.toast(error.message, 'err');
							}
						}, 'حذف');
					});
				}
			}
		});
	}

	function installsLabel(value) {
		var n = Number(value) || 0;

		if (n >= 1000000) {
			return UI.num(Math.floor(n / 100000) / 10) + ' میلیون+';
		}

		if (n >= 1000) {
			return UI.num(Math.floor(n / 100) / 10) + ' هزار+';
		}

		return UI.num(n);
	}

	function starsHtml(rating) {
		var value = Math.max(0, Math.min(5, Math.round((Number(rating) || 0) / 20)));

		return '<span class="stars">' + [1, 2, 3, 4, 5].map(function (index) {
			return '<span class="' + (index <= value ? 'on' : '') + '">' + Icons.svg('star', 11) + '</span>';
		}).join('') + '</span>';
	}

	function repoIcon(item, size) {
		size = size || 44;

		if (item.icon) {
			return '<img class="repo-icon" src="' + UI.esc(item.icon) + '" width="' + size + '" height="' + size + '" alt="" loading="lazy" />';
		}

		return '<span class="repo-icon repo-icon-empty">' + Icons.svg('puzzle', Math.round(size / 2)) + '</span>';
	}

	function repoActionHtml(item) {
		if (item.active) {
			return '<span class="pill ok">فعال</span>';
		}

		if (item.installed) {
			return '<button class="btn btn-sm" data-repo-activate="' + UI.esc(item.file || '') + '">فعال‌سازی</button>';
		}

		return '<button class="btn btn-sm btn-primary" data-repo-install="' + UI.esc(item.slug) + '">نصب</button>';
	}

	function repoDetails(slug, onChanged) {
		UI.sheet({
			title: 'جزئیات افزونه',
			html: '<div id="repo-detail-body">' + UI.loading('در حال دریافت اطلاعات…') + '</div>',
			onMount: function (sheet, close) {
				var body = sheet.querySelector('#repo-detail-body');
				var current = null;

				function render(item) {
					var sections = item.sections || {};
					var keys = ['description', 'installation', 'faq', 'screenshots', 'changelog', 'reviews'];
					var html =
						'<div class="repo-detail-head">' +
						repoIcon(item, 64) +
						'<div class="main"><div class="repo-detail-name">' + UI.esc(item.name) + '</div>' +
						'<div class="tiny muted">' + UI.esc(item.author || '') + (item.version ? ' • نسخه ' + UI.esc(item.version) : '') + '</div>' +
						'<div class="meta">' + starsHtml(item.rating) + '<span>' + UI.num(item.num_ratings || 0) + ' رأی</span><span>' + installsLabel(item.active_installs) + ' نصب</span></div>' +
						'</div></div>' +
						(item.banner ? '<img class="repo-banner" src="' + UI.esc(item.banner) + '" alt="" loading="lazy" />' : '') +
						'<div class="row" style="gap:8px;margin:10px 0">' +
						(current.active ? '<span class="pill ok">فعال است</span>' :
							(current.installed ? '<button class="btn btn-primary" id="repo-detail-activate" style="flex:1">فعال‌سازی</button>' :
								'<button class="btn btn-primary" id="repo-detail-install" style="flex:1">' + Icons.svg('download', 15) + ' نصب و فعال‌سازی</button>')) +
						(item.homepage ? '<button class="btn" id="repo-detail-site">' + Icons.svg('globe', 15) + ' صفحه افزونه</button>' : '') +
						'</div>' +
						'<div class="repo-facts tiny">' +
						(item.requires ? '<span>نیاز به وردپرس ' + UI.esc(item.requires) + '+</span>' : '') +
						(item.requires_php ? '<span>PHP ' + UI.esc(item.requires_php) + '+' : '') +
						(item.tested ? '<span>آزمایش با ' + UI.esc(item.tested) + '</span>' : '') +
						(item.last_updated ? '<span>آخرین بروزرسانی: ' + UI.esc(item.last_updated) + '</span>' : '') +
						'</div>';

					keys.forEach(function (key) {
						if (sections[key]) {
							html += '<details class="repo-section"' + (key === 'description' ? ' open' : '') + '><summary>' + UI.esc(sectionTitle(key)) + '</summary><div class="repo-prose">' + sections[key] + '</div></details>';
						}
					});

					body.innerHTML = html;

					var siteButton = body.querySelector('#repo-detail-site');
					if (siteButton) {
						siteButton.addEventListener('click', function () {
							App.openUrl(item.homepage);
						});
					}

					var installButton = body.querySelector('#repo-detail-install');
					if (installButton) {
						installButton.addEventListener('click', async function () {
							installButton.disabled = true;
							installButton.innerHTML = '<span class="spin"></span> در حال نصب…';
							try {
								var result = await API.post('/plugins/install', { slug: item.slug, activate: true });
								UI.toast(result.message || 'نصب شد', 'ok');
								current.installed = true;
								current.active = !!result.active;
								current.file = result.file || current.file;
								render(current);
								if (onChanged) { onChanged(); }
							} catch (error) {
								UI.toast(error.message, 'err');
								installButton.disabled = false;
								installButton.innerHTML = Icons.svg('download', 15) + ' نصب و فعال‌سازی';
							}
						});
					}

					var activateButton = body.querySelector('#repo-detail-activate');
					if (activateButton) {
						activateButton.addEventListener('click', async function () {
							activateButton.disabled = true;
							try {
								await API.post('/plugins/activate', { file: current.file });
								UI.toast('فعال شد', 'ok');
								current.active = true;
								render(current);
								if (onChanged) { onChanged(); }
							} catch (error) {
								UI.toast(error.message, 'err');
								activateButton.disabled = false;
							}
						});
					}
				}

				API.get('/plugins/details', { slug: slug }).then(function (item) {
					current = item;
					render(item);
				}).catch(function (error) {
					body.innerHTML = '<div class="notice err">' + UI.esc(error.message) + '</div>';
				});
			}
		});
	}

	function browsePlugins() {
		UI.sheet({
			title: 'نصب افزونه از مخزن وردپرس',
			html:
				'<div class="repo-store">' +
				'<div class="search"><input class="input" id="store-q" placeholder="نام افزونه، مثلاً woocommerce" /></div>' +
				'<div class="seg" id="store-tabs"></div>' +
				'<div class="chip-row" id="store-cats"></div>' +
				'<div class="row" id="store-summary" style="justify-content:space-between;margin:6px 0"><span class="tiny muted" id="store-total"></span></div>' +
				'<div id="store-results" class="repo-list"></div>' +
				'</div>',
			onMount: function (sheet) {
				var input = sheet.querySelector('#store-q');
				var tabsEl = sheet.querySelector('#store-tabs');
				var catsEl = sheet.querySelector('#store-cats');
				var results = sheet.querySelector('#store-results');
				var totalEl = sheet.querySelector('#store-total');

				var state = {
					tab: 'popular',
					category: '',
					q: '',
					page: 1,
					items: [],
					total: 0,
					hasMore: false,
					seq: 0,
					meta: { tabs: [], categories: [] }
				};

				function renderTabs() {
					var tabs = state.meta.tabs && state.meta.tabs.length ? state.meta.tabs : [
						{ slug: 'search', label: 'جست‌وجو' },
						{ slug: 'popular', label: 'محبوب‌ترین' },
						{ slug: 'new', label: 'تازه‌ترین' },
						{ slug: 'recommended', label: 'پیشنهادی' },
						{ slug: 'featured', label: 'ویژه' },
						{ slug: 'favorites', label: 'محبوب وردپرس' }
					];

					tabsEl.innerHTML = tabs.map(function (tab) {
						return '<button data-tab="' + tab.slug + '" class="' + (state.tab === tab.slug ? 'active' : '') + '">' + UI.esc(tab.label) + '</button>';
					}).join('');
					tabsEl.querySelectorAll('[data-tab]').forEach(function (button) {
						button.addEventListener('click', function () {
							state.tab = button.getAttribute('data-tab');
							state.q = '';
							input.value = '';
							load(true);
						});
					});
				}

				function renderCats() {
					var cats = state.meta.categories || [];
					if (!cats.length) {
						catsEl.innerHTML = '';
						return;
					}

					catsEl.innerHTML = '<button data-cat="" class="chip' + (state.category === '' ? ' active' : '') + '">همه دسته‌ها</button>' +
						cats.map(function (cat) {
							return '<button data-cat="' + cat.slug + '" class="chip' + (state.category === cat.slug ? ' active' : '') + '">' + UI.esc(cat.label) + '</button>';
						}).join('');
					catsEl.querySelectorAll('[data-cat]').forEach(function (button) {
						button.addEventListener('click', function () {
							state.category = button.getAttribute('data-cat');
							load(true);
						});
					});
				}

				function renderList(append) {
					if (!append) {
						results.innerHTML = '';
					}

					var html = state.items.map(function (item) {
						return '<div class="repo-card" data-slug="' + UI.esc(item.slug) + '">' +
							repoIcon(item) +
							'<div class="main">' +
							'<div class="title">' + UI.esc(item.name) + '</div>' +
							'<div class="meta"><span>' + UI.esc(UI.trim(item.author || '', 40)) + '</span>' +
							'<span>' + installsLabel(item.installs) + ' نصب</span>' +
							'<span>' + starsHtml(item.rating) + '</span></div>' +
							'<div class="repo-desc">' + UI.esc(UI.trim(item.description || '', 140)) + '</div>' +
							'</div>' +
							'<div class="repo-side">' + repoActionHtml(item) + '</div>' +
							'</div>';
					}).join('');

					if (!state.items.length) {
						html = '<div class="empty"><div>' + Icons.svg('search', 26) + '</div><div class="empty-title">افزونه‌ای پیدا نشد</div><div class="empty-sub">عبارت دیگری را جست‌وجو کنید یا دسته را عوض کنید.</div></div>';
					}

					results.innerHTML = html + (state.hasMore
						? '<button class="btn btn-block" id="store-more" style="margin:10px 0">نمایش بیشتر</button>'
						: '');

					results.querySelectorAll('.repo-card').forEach(function (card) {
						card.addEventListener('click', function (event) {
							if (event.target.closest('button')) {
								return;
							}
							repoDetails(card.getAttribute('data-slug'), function () {
								var item = state.items.filter(function (row) { return row.slug === card.getAttribute('data-slug'); })[0];
								if (item) {
									refreshCard(card, item);
								}
							});
						});
					});

					results.querySelectorAll('[data-repo-install]').forEach(function (button) {
						button.addEventListener('click', async function (event) {
							event.stopPropagation();
							var slug = button.getAttribute('data-repo-install');
							var card = button.closest('.repo-card');
							var item = state.items.filter(function (row) { return row.slug === slug; })[0];
							button.disabled = true;
							button.innerHTML = '<span class="spin"></span>';
							try {
								var result = await API.post('/plugins/install', { slug: slug, activate: true });
								UI.toast(result.message || 'نصب شد', 'ok');
								if (item) {
									item.installed = true;
									item.active = !!result.active;
									item.file = result.file || '';
									refreshCard(card, item);
								}
							} catch (error) {
								UI.toast(error.message, 'err');
								button.disabled = false;
								button.textContent = 'نصب';
							}
						});
					});

					results.querySelectorAll('[data-repo-activate]').forEach(function (button) {
						button.addEventListener('click', async function (event) {
							event.stopPropagation();
							var file = button.getAttribute('data-repo-activate');
							var card = button.closest('.repo-card');
							var slug = card.getAttribute('data-slug');
							var item = state.items.filter(function (row) { return row.slug === slug; })[0];
							button.disabled = true;
							try {
								await API.post('/plugins/activate', { file: file });
								UI.toast('فعال شد', 'ok');
								if (item) {
									item.active = true;
									refreshCard(card, item);
								}
							} catch (error) {
								UI.toast(error.message, 'err');
								button.disabled = false;
							}
						});
					});

					var more = results.querySelector('#store-more');
					if (more) {
						more.addEventListener('click', function () {
							state.page += 1;
							load(false);
						});
					}
				}

				function refreshCard(card, item) {
					var side = card.querySelector('.repo-side');
					if (side) {
						side.innerHTML = repoActionHtml(item);
						side.querySelectorAll('[data-repo-activate]').forEach(function (button) {
							button.addEventListener('click', async function (event) {
								event.stopPropagation();
								button.disabled = true;
								try {
									await API.post('/plugins/activate', { file: item.file });
									UI.toast('فعال شد', 'ok');
									item.active = true;
									refreshCard(card, item);
								} catch (error) {
									UI.toast(error.message, 'err');
									button.disabled = false;
								}
							});
						});
					}
				}

				async function load(reset) {
					var seq = ++state.seq;

					if (reset) {
						state.page = 1;
						state.items = [];
						results.innerHTML = UI.loading('در حال دریافت از مخزن وردپرس…');
						totalEl.textContent = '';
					}

					var params = {
						tab: state.tab,
						category: state.category,
						page: state.page
					};

					if (state.q) {
						params.q = state.q;
					}

					try {
						var data = await API.get('/plugins/search', params);

						// پاسخ قدیمی‌تر نباید نتیجه جست‌وجوی تازه را پاک کند.
						if (seq !== state.seq) {
							return;
						}

						state.meta.tabs = data.tabs || state.meta.tabs;
						state.meta.categories = data.categories || state.meta.categories;
						state.total = data.total || 0;
						state.hasMore = !!data.has_more;

						if (reset) {
							state.items = data.items || [];
						} else {
							state.items = state.items.concat(data.items || []);
						}

						if (reset) {
							renderCats();
						}

						renderTabs();

						totalEl.textContent = state.total
							? UI.num(state.total) + ' افزونه یافت شد'
							: (state.tab === 'search' && state.q ? 'افزونه‌ای پیدا نشد' : '');
						renderList(false);
					} catch (error) {
						if (seq !== state.seq) {
							return;
						}
						results.innerHTML = '<div class="notice err">' + UI.esc(error.message) + '</div>';
					}
				}

				function runSearch() {
					var query = input.value.trim();
					state.q = query;

					if (query.length >= 2) {
						state.tab = 'search';
					} else if (state.tab === 'search') {
						state.tab = 'popular';
					}

					load(true);
				}

				var search = UI.debounce(runSearch, 450);

				input.addEventListener('input', search);
				input.addEventListener('keydown', function (event) {
					if (event.key === 'Enter') {
						event.preventDefault();
						runSearch();
					}
				});

				// بارگذاری اولیه از خود load رد می‌شود تا با جست‌وجوی سریع تضاد نکند.
				load(true);
			}
		});
	}

	/* ---------- سایت ---------- */

	App.register('site', async function () {
		if (!App.module('site')) {
			return { html: UI.empty('🌐', 'بخش سایت خاموش است.'), title: 'سایت' };
		}

		var data = await API.get('/site');
		var counts = data.counts || {};
		var env = data.env || {};
		var settings = data.settings || {};
		var theme = data.theme || {};

		var countItems = [
			['نوشته', counts.posts],
			['برگه', counts.pages],
			['پیش‌نویس', counts.drafts],
			['رسانه', counts.media],
			['کاربر', counts.users],
			['دیدگاه', counts.comments]
		];

		if (counts.products !== undefined) {
			countItems.splice(1, 0, ['محصول', counts.products]);
		}

		var html =
			'<div class="card">' +
			'<div class="row" style="gap:12px">' +
			(theme.screenshot ? '<img src="' + UI.esc(theme.screenshot) + '" alt="" style="width:70px;height:70px;border-radius:14px;object-fit:cover" />' : '') +
			'<div style="flex:1;min-width:0">' +
			'<div style="font-weight:700">' + UI.esc(data.site.name) + '</div>' +
			'<div class="tiny muted">' + UI.esc(data.site.url) + '</div>' +
			'<div class="tiny muted">قالب: ' + UI.esc(theme.name) + ' ' + UI.esc(theme.version) + (theme.parent ? ' — فرزند ' + UI.esc(theme.parent) : '') + '</div>' +
			'</div>' +
			'</div>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">محتوای سایت</div>' +
			'<div class="metric-grid">' + countItems.map(function (item) {
				return '<div class="metric"><span class="label">' + item[0] + '</span><div class="value">' + UI.num(item[1] || 0) + '</div></div>';
			}).join('') + '</div>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">محیط اجرا</div>' +
			'<div class="row-between small"><span class="muted">وردپرس</span><span>' + UI.esc(env.wp) + '</span></div>' +
			'<div class="row-between small"><span class="muted">PHP</span><span>' + UI.esc(env.php) + '</span></div>' +
			'<div class="row-between small"><span class="muted">حافظه / حداکثر آپلود</span><span>' + UI.esc(env.memory || '—') + ' / ' + UI.esc(env.upload_max || '—') + '</span></div>' +
			'<div class="row-between small"><span class="muted">HTTPS</span><span class="pill ' + (env.https ? 'ok' : 'danger') + '">' + (env.https ? 'فعال' : 'غیرفعال') + '</span></div>' +
			'<div class="row-between small"><span class="muted">چندسایتی</span><span>' + (env.multisite ? 'بله' : 'خیر') + '</span></div>' +
			'<div class="row-between small"><span class="muted">سرور</span><span class="tiny">' + UI.esc(env.server || '—') + '</span></div>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">قالب‌ها<span class="link" data-goto="themes">مدیریت</span></div>' +
			'<div class="small">' + UI.esc(theme.name) + ' ' + UI.esc(theme.version) + '</div>' +
			'<div class="tiny muted">' + UI.esc(theme.author || '') + (theme.updates ? ' • ' + UI.num(theme.updates) + ' بروزرسانی' : '') + '</div>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">تنظیمات عمومی</div>' +
			'<div class="field"><label>عنوان سایت</label><input class="input" id="site-title" value="' + UI.esc(settings.title) + '"' + (settings.can_edit ? '' : ' disabled') + ' /></div>' +
			'<div class="field"><label>توضیح کوتاه</label><input class="input" id="site-tagline" value="' + UI.esc(settings.tagline) + '"' + (settings.can_edit ? '' : ' disabled') + ' /></div>' +
			'<div class="row-between small"><span class="muted">منطقه زمانی</span><span>' + UI.esc(settings.timezone) + '</span></div>' +
			'<div class="row-between small"><span class="muted">ساختار پیوند</span><span class="tiny">' + UI.esc(settings.permalink || 'ساده') + '</span></div>' +
			'<div class="row-between small"><span class="muted">ثبت‌نام کاربر</span><span>' + (settings.users_can_register ? 'باز' : 'بسته') + '</span></div>' +
			(settings.can_edit ? '<button class="btn btn-primary btn-block" id="save-site" style="margin-top:10px">ذخیره تنظیمات</button>' : '') +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">لاگ خطا<span class="link" data-goto="logs">مشاهده</span></div>' +
			'<div class="tiny muted">' + (env.has_debug_log ? 'لاگ خطا فعال است و خطاها داخل پوشه آپلودها ثبت می‌شوند.' : 'لاگ داخلی افزونه فعال است و از این پس خطاها اینجا ثبت می‌شوند.') + '</div>' +
			'</div>';

		return {
			html: html,
			title: 'سایت',
			back: true,
			mount: function (root) {
				root.querySelectorAll('[data-goto]').forEach(function (node) {
					node.addEventListener('click', function () {
						App.go(node.getAttribute('data-goto'));
					});
				});

				var save = root.querySelector('#save-site');
				if (save) {
					save.addEventListener('click', async function () {
						save.disabled = true;
						try {
							var result = await API.put('/site/settings', {
								title: root.querySelector('#site-title').value,
								tagline: root.querySelector('#site-tagline').value
							});
							UI.toast(result.message || 'ذخیره شد', 'ok');
							App.session = null;
							App.go('site', true);
						} catch (error) {
							UI.toast(error.message, 'err');
						} finally {
							save.disabled = false;
						}
					});
				}
			}
		};
	});

	/* ---------- قالب‌ها ---------- */

	App.register('themes', async function () {
		if (!App.module('site')) {
			return { html: UI.empty('🎨', 'بخش سایت خاموش است.'), title: 'قالب‌ها' };
		}

		var data = await API.get('/site/themes');
		var items = data.items || [];
		var active = items.filter(function (row) { return row.active; })[0];

		var hasUpdates = items.some(function (row) { return !!row.update; });

		var html =
			'<div class="row" style="gap:8px;margin-bottom:10px">' +
			'<button class="btn btn-primary" id="theme-browse" style="flex:1">' + Icons.svg('plus', 15) + ' نصب قالب از مخزن</button>' +
			(hasUpdates ? '<button class="btn" id="themes-update-all" style="flex:1">' + Icons.svg('refresh', 15) + ' بروزرسانی قالب‌ها</button>' : '') +
			'</div>' +

			(active
				? '<div class="card active-theme-card">' +
				'<div class="card-title">' + Icons.svg('check', 17) + ' قالب فعال</div>' +
				'<div class="row" style="gap:12px">' +
				(active.screenshot ? '<img class="theme-shot" src="' + UI.esc(active.screenshot) + '" alt="" loading="lazy" />' : '') +
				'<div style="flex:1;min-width:0">' +
				'<strong>' + UI.esc(active.name) + '</strong>' +
				'<div class="tiny muted">نسخه ' + UI.esc(active.version) + ' • ' + UI.esc(active.author || '—') + '</div>' +
				(active.parent ? '<div class="tiny muted">قالب مادر: ' + UI.esc(active.parent) + '</div>' : '') +
				'</div>' +
				'</div>' +
				'<button class="btn btn-sm btn-block" id="customize-theme" style="margin-top:10px">' +
				Icons.svg('gear', 16) + ' سفارشی‌سازی ظاهر سایت</button>' +
				'</div>'
				: '') +

			'<div class="card-title" style="margin:4px 0 10px">' + Icons.svg('grid', 17) + ' همه قالب‌ها (' + UI.num(items.length) + ')</div>' +
			'<div class="theme-cards">' + items.map(function (theme) {
				return '<button class="theme-card ' + (theme.active ? 'active' : '') + '" data-theme-card="' + UI.esc(theme.stylesheet) + '">' +
					'<div class="theme-thumb">' +
					(theme.screenshot
						? '<img src="' + UI.esc(theme.screenshot) + '" alt="" loading="lazy" />'
						: '<span class="ph">' + Icons.svg('image', 20) + '</span>') +
					'</div>' +
					'<div class="theme-info">' +
					'<strong>' + UI.esc(theme.name) + '</strong>' +
					'<span class="tiny muted">' + UI.esc(theme.version) + '</span>' +
					'</div>' +
					(theme.active ? '<span class="pill ok">فعال</span>' : '') +
					(theme.update ? '<span class="pill warn">بروزرسانی</span>' : '') +
					'</button>';
			}).join('') + '</div>';

		return {
			html: html,
			title: 'قالب‌ها',
			back: true,
			mount: function (root) {
				var customize = root.querySelector('#customize-theme');

				if (customize) {
					customize.addEventListener('click', function () {
						if (API.site) {
							App.openUrl(API.site.base + '/wp-admin/customize.php');
						}
					});
				}

				root.querySelectorAll('[data-theme-card]').forEach(function (node) {
					node.addEventListener('click', function () {
						var stylesheet = node.getAttribute('data-theme-card');
						var theme = items.filter(function (row) {
							return row.stylesheet === stylesheet;
						})[0];

						if (theme) {
							themeSheet(theme);
						}
					});
				});

				root.querySelector('#theme-browse').addEventListener('click', browseThemes);

				var updateAll = root.querySelector('#themes-update-all');
				if (updateAll) {
					updateAll.addEventListener('click', function () {
						var stylesheets = items.filter(function (row) { return !!row.update; }).map(function (row) {
							return row.stylesheet;
						});

						UI.confirm('قالب‌های دارای بروزرسانی (' + UI.num(stylesheets.length) + ' مورد) به‌روزرسانی شوند؟', async function () {
							updateAll.disabled = true;
							updateAll.innerHTML = '<span class="spin"></span> در حال بروزرسانی…';
							try {
								var result = await API.post('/site/themes/update', { stylesheets: stylesheets });
								UI.toast(result.message || 'انجام شد', result.failed ? 'err' : 'ok');
								App.session = null;
								App.go('themes', true);
							} catch (error) {
								UI.toast(error.message, 'err');
								updateAll.disabled = false;
								updateAll.textContent = 'بروزرسانی قالب‌ها';
							}
						}, 'بروزرسانی');
					});
				}
			}
		};
	});

	function themeSheet(theme) {
		UI.sheet({
			title: theme.name,
			html:
				'<div class="tiny muted" style="margin-bottom:10px">' + UI.esc(theme.stylesheet) +
				(theme.version ? ' • نسخه ' + UI.esc(theme.version) : '') + '</div>' +
				(theme.screenshot ? '<img src="' + UI.esc(theme.screenshot) + '" alt="" style="width:100%;max-height:180px;object-fit:cover;border-radius:12px;margin-bottom:10px" />' : '') +
				(theme.description ? '<p class="small">' + UI.esc(UI.trim(theme.description, 400)) + '</p>' : '') +
				(theme.update ? '<div class="notice warn">نسخه ' + UI.esc(theme.update) + ' در دسترس است.</div>' +
					'<button class="btn btn-primary btn-block" data-tupdate style="margin-top:8px">' + Icons.svg('refresh', 15) + ' به‌روزرسانی به ' + UI.esc(theme.update) + '</button>' : '') +
				'<div class="stack" style="margin-top:12px">' +
				(theme.active
					? '<span class="pill ok" style="align-self:center">قالب فعال سایت است</span>'
					: '<button class="btn btn-primary btn-block" data-tactivate>فعال کردن</button>') +
				(theme.active ? '' : '<button class="btn btn-danger btn-block" data-tdelete>حذف قالب</button>') +
				'<button class="btn btn-sm btn-block" data-tdetails>جزئیات از مخزن وردپرس</button>' +
				'</div>' +
				'<div id="theme-details" style="margin-top:12px"></div>',
			onMount: function (sheet, close) {
				var activate = sheet.querySelector('[data-tactivate]');
				if (activate) {
					activate.addEventListener('click', function () {
						UI.confirm('قالب «' + theme.name + '» فعال شود؟ ظاهر سایت تغییر می‌کند.', async function () {
							try {
								await API.post('/site/themes/activate', { stylesheet: theme.stylesheet });
								UI.toast('قالب فعال شد', 'ok');
								close();
								App.session = null;
								App.go('themes', true);
							} catch (error) {
								UI.toast(error.message, 'err');
							}
						}, 'فعال‌سازی');
					});
				}

				var update = sheet.querySelector('[data-tupdate]');
				if (update) {
					update.addEventListener('click', function () {
						UI.confirm('قالب «' + theme.name + '» بروزرسانی شود؟', async function () {
							update.disabled = true;
							update.innerHTML = '<span class="spin"></span>';
							try {
								var result = await API.post('/site/themes/update', { stylesheet: theme.stylesheet });
								var row = (result.results || [])[0] || {};
								UI.toast(row.message || result.message || 'بروزرسانی انجام شد', row.ok === false ? 'err' : 'ok');
								if (row.ok !== false) {
									close();
									App.session = null;
									App.go('themes', true);
								} else {
									update.disabled = false;
									update.textContent = 'بروزرسانی';
								}
							} catch (error) {
								UI.toast(error.message, 'err');
								update.disabled = false;
								update.textContent = 'بروزرسانی';
							}
						}, 'بروزرسانی');
					});
				}

				var del = sheet.querySelector('[data-tdelete]');
				if (del) {
					del.addEventListener('click', function () {
						UI.confirm('قالب «' + theme.name + '» برای همیشه حذف شود؟', async function () {
							try {
								await API.post('/site/themes/delete', { stylesheet: theme.stylesheet });
								UI.toast('قالب حذف شد', 'ok');
								close();
								App.session = null;
								App.go('themes', true);
							} catch (error) {
								UI.toast(error.message, 'err');
							}
						}, 'حذف قالب');
					});
				}

				var detailsButton = sheet.querySelector('[data-tdetails]');
				var detailsBox = sheet.querySelector('#theme-details');
				if (detailsButton) {
					detailsButton.addEventListener('click', async function () {
						detailsButton.disabled = true;
						detailsBox.innerHTML = UI.loading('در حال دریافت اطلاعات…');
						try {
							var info = await API.get('/site/themes/details', { stylesheet: theme.stylesheet });
							var sections = info.sections || {};
							var html = '<div class="small" style="line-height:1.9">' +
								'<div class="row-between"><span class="muted">نسخه مخزن</span><span>' + UI.esc(info.version || '—') + '</span></div>' +
								'<div class="row-between"><span class="muted">نیاز به وردپرس</span><span>' + UI.esc(info.requires || '—') + '</span></div>' +
								'<div class="row-between"><span class="muted">نیاز به PHP</span><span>' + UI.esc(info.requires_php || '—') + '</span></div>' +
								'<div class="row-between"><span class="muted">نصب فعال</span><span>' + UI.num(info.active_installs || 0) + '</span></div>' +
								'</div>';
							Object.keys(sections).forEach(function (key) {
								if (key === 'description' || key === 'installation' || key === 'changelog' || key === 'faq' || key === 'screenshots') {
									html += '<div class="small" style="margin-top:10px"><strong>' + UI.esc(sectionTitle(key)) + '</strong>' +
										'<div class="muted">' + sections[key] + '</div></div>';
								}
							});
							detailsBox.innerHTML = html;
						} catch (error) {
							detailsBox.innerHTML = '<p class="small muted">' + UI.esc(error.message) + '</p>';
						}
						detailsButton.disabled = false;
					});
				}
			}
		});
	}

	function browseThemes() {
		UI.sheet({
			title: 'نصب قالب از مخزن وردپرس',
			html:
				'<div class="search"><input class="input" id="tstore-q" placeholder="نام قالب، مثلاً astra" dir="ltr" /></div>' +
				'<div id="tstore-results" class="small muted">حداقل دو حرف تایپ کنید.</div>',
			onMount: function (sheet) {
				var input = sheet.querySelector('#tstore-q');
				var results = sheet.querySelector('#tstore-results');

				var run = UI.debounce(async function () {
					var query = input.value.trim();
					if (query.length < 2) {
						results.innerHTML = '<span class="small muted">حداقل دو حرف تایپ کنید.</span>';
						return;
					}

					results.innerHTML = UI.loading('در حال جست‌وجو…');

					try {
						var data = await API.get('/site/themes/search', { q: query });
						var items = data.items || [];

						if (!items.length) {
							results.innerHTML = '<span class="small muted">نتیجه‌ای نبود.</span>';
							return;
						}

						results.innerHTML = items.map(function (item) {
							return '<div class="list-item" style="border:1px solid var(--line);border-radius:12px;margin-bottom:6px" data-tslug="' + UI.esc(item.slug) + '">' +
								'<div class="main"><div class="title">' + UI.esc(item.name) + '</div>' +
								'<div class="meta"><span>' + UI.num(item.installs) + ' نصب</span>' +
								'<span>⭐ ' + UI.num(item.rating) + '/100</span>' +
								(item.installed ? '<span>نصب‌شده</span>' : '') + '</div></div>' +
								(item.installed ? '<span class="pill ok">نصب است</span>' : '<button class="btn btn-sm btn-primary" data-tinstall>نصب</button>') +
								'</div>';
						}).join('');

						results.querySelectorAll('[data-tinstall]').forEach(function (button) {
							button.addEventListener('click', async function () {
								var slug = button.closest('[data-tslug]').getAttribute('data-tslug');
								button.disabled = true;
								button.innerHTML = '<span class="spin"></span>';
								try {
									var result = await API.post('/site/themes/install', { slug: slug, activate: false });
									UI.toast(result.message || 'نصب شد', 'ok');
									button.outerHTML = '<span class="pill ok">نصب شد</span>';
								} catch (error) {
									UI.toast(error.message, 'err');
									button.disabled = false;
									button.textContent = 'نصب';
								}
							});
						});
					} catch (error) {
						results.innerHTML = '<span class="small">' + UI.esc(error.message) + '</span>';
					}
				}, 500);

				input.addEventListener('input', run);
			}
		});
	}

	/* ---------- لاگ خطا ---------- */

	App.register('logs', async function () {
		if (!App.module('site')) {
			return { html: UI.empty('🪵', 'بخش سایت خاموش است.'), title: 'لاگ خطا' };
		}

		var data = await API.get('/site/logs', { lines: 150 });

		if (!data.available) {
			return {
				html: '<div class="card"><p class="small">' + UI.esc(data.message) + '</p></div>',
				title: 'لاگ خطا',
				back: true
			};
		}

		var lines = data.lines || [];

		var html =
			'<div class="card">' +
			'<div class="row-between small">' +
			'<span class="muted">' + UI.bytes(data.size) + ' • ' + UI.relative(data.modified) + '</span>' +
			'<button class="btn btn-sm" id="refresh-logs">تازه‌سازی</button>' +
			'</div>' +
			(data.truncated ? '<p class="tiny muted" style="margin-top:6px">فقط انتهای فایل نمایش داده می‌شود.</p>' : '') +
			'</div>' +

			(lines.length
				? '<div class="card" style="padding:0;overflow:hidden">' + lines.map(function (line) {
					var color = line.level === 'error' ? 'var(--danger)' : (line.level === 'warn' ? 'var(--warn)' : 'var(--muted)');
					return '<div style="padding:8px 12px;border-bottom:1px solid var(--line);font-family:Consolas,monospace;font-size:11px;direction:ltr;text-align:left;color:' + color + ';word-break:break-word">' + UI.esc(line.text) + '</div>';
				}).join('') + '</div>'
				: UI.empty('✅', 'لاگ خالی است.')) +

			'<button class="btn btn-danger btn-block" id="clear-logs" style="margin-top:12px">خالی کردن لاگ</button>';

		return {
			html: html,
			title: 'لاگ خطا',
			back: true,
			mount: function (root) {
				root.querySelector('#refresh-logs').addEventListener('click', function () {
					App.go('logs', true);
				});

				root.querySelector('#clear-logs').addEventListener('click', function () {
					UI.confirm('کل فایل لاگ خالی شود؟', async function () {
						try {
							await API.post('/site/logs/clear', {});
							UI.toast('لاگ خالی شد', 'ok');
							App.go('logs', true);
						} catch (error) {
							UI.toast(error.message, 'err');
						}
					}, 'خالی کردن');
				});
			}
		};
	});
	/**
	 * برچسب فارسی سطح دسترسی دستگاه.
	 *
	 * @param {string} scope سطح.
	 * @returns {string}
	 */
	function scopeLabel(scope) {
		return { admin: 'مدیر کامل', write: 'ویرایشگر', read: 'فقط مشاهده' }[scope] || scope || '—';
	}

	/* ---------- تنظیمات سایت ---------- */

	App.register('site-settings', async function () {
		if (!App.module('site')) {
			return { html: UI.empty(Icons.svg('gear', 30), 'بخش سایت خاموش است.'), title: 'تنظیمات سایت' };
		}

		var data = await API.get('/site/settings');
		var canEdit = !!data.can_edit;
		var disabled = canEdit ? '' : ' disabled';
		var siteApp = { enabled: false };
		try {
			siteApp = await API.get('/site/app');
		} catch (error) {
			/* اگر در دسترس نبود، کارت با مقدارهای پیش‌فرض می‌آید. */
		}

		var roleOptions = (data.role_slugs || []).map(function (slug, index) {
			return '<option value="' + UI.esc(slug) + '"' + (data.default_role === slug ? ' selected' : '') + '>' +
				UI.esc((data.roles || [])[index] || slug) + '</option>';
		}).join('');

		var permalinks = [
			{ value: '', label: 'ساده (/?p=123)' },
			{ value: '/%postname%/', label: 'نام نوشته' },
			{ value: '/%year%/%monthnum%/%postname%/', label: 'سال/ماه/نام نوشته' },
			{ value: '/%category%/%postname%/', label: 'دسته/نام نوشته' },
			{ value: '/archives/%post_id%', label: 'شناسه در archives' }
		];

		var permalinkOptions = permalinks.map(function (item) {
			return '<option value="' + UI.esc(item.value) + '"' +
				((data.permalink_structure || '') === item.value ? ' selected' : '') + '>' +
				UI.esc(item.label) + '</option>';
		}).join('');

		function pageOptions(selected) {
			return '<option value="0">— انتخاب کنید —</option>' + (data.pages || []).map(function (page) {
				return '<option value="' + page.id + '"' + (Number(selected) === Number(page.id) ? ' selected' : '') + '>' + UI.esc(page.title) + '</option>';
			}).join('');
		}

		var languageOptions = (data.languages && data.languages.length ? data.languages : [
			{ value: 'fa_IR', label: 'فارسی' },
			{ value: '', label: 'انگلیسی (آمریکا)' }
		]).map(function (item) {
			var current = data.language === 'fa_IR' ? 'fa_IR' : (data.language || '');
			return '<option value="' + UI.esc(item.value) + '"' + (current === item.value ? ' selected' : '') + '>' + UI.esc(item.label) + '</option>';
		}).join('');

		var timezones = [
			{ value: 'Asia/Tehran', label: 'تهران (ایران)' },
			{ value: 'Asia/Kabul', label: 'کابل' },
			{ value: 'Asia/Baghdad', label: 'بغداد' },
			{ value: 'Asia/Dubai', label: 'دبی' },
			{ value: 'Asia/Istanbul', label: 'استانبول' },
			{ value: 'Europe/London', label: 'لندن' },
			{ value: 'Europe/Berlin', label: 'برلین' },
			{ value: 'America/New_York', label: 'نیویورک' },
			{ value: 'UTC', label: 'UTC' }
		];
		if (data.timezone_string && !timezones.some(function (item) { return item.value === data.timezone_string; })) {
			timezones.unshift({ value: data.timezone_string, label: data.timezone_string });
		}
		var timezoneOptions = timezones.map(function (item) {
			return '<option value="' + UI.esc(item.value) + '"' + (data.timezone_string === item.value ? ' selected' : '') + '>' + UI.esc(item.label) + '</option>';
		}).join('');

		var weekDays = ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه'];
		var weekOptions = weekDays.map(function (label, index) {
			return '<option value="' + index + '"' + (Number(data.start_of_week || 0) === index ? ' selected' : '') + '>' + label + '</option>';
		}).join('');

		var html =
			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('globe', 17) + ' هویت سایت</div>' +
			'<div class="field"><label>عنوان سایت</label><input class="input" id="s-title" value="' + UI.esc(data.title) + '"' + disabled + ' /></div>' +
			'<div class="field"><label>توضیح کوتاه</label><input class="input" id="s-tagline" value="' + UI.esc(data.tagline) + '"' + disabled + ' /></div>' +
			'<div class="field"><label>ایمیل مدیر</label><input class="input" id="s-email" dir="ltr" value="' + UI.esc(data.admin_email) + '"' + disabled + ' /></div>' +
			'<div class="tiny muted">آدرس سایت: <span dir="ltr">' + UI.esc(data.url) + '</span></div>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('headline', 17) + ' نمایش و نشانی</div>' +
			'<div class="grid-2">' +
			'<div class="field"><label>تعداد نوشته در هر صفحه</label><input class="input" id="s-per-page" inputmode="numeric" value="' + UI.num(data.posts_per_page) + '"' + disabled + ' /></div>' +
			'<div class="field"><label>تعداد نوشته در فید RSS</label><input class="input" id="s-rss-count" inputmode="numeric" value="' + UI.num(data.posts_per_rss || 10) + '"' + disabled + ' /></div>' +
			'</div>' +
			'<label class="row-between small" style="padding:8px 0;border-bottom:1px dashed var(--line)">' +
			'<span>در فید RSS فقط خلاصه نوشته‌ها نمایش داده شود</span>' +
			'<input type="checkbox" id="s-rss-excerpt"' + (data.rss_use_excerpt ? ' checked' : '') + disabled + ' /></label>' +
			'<div class="field"><label>صفحه اصلی سایت</label><select class="select" id="s-front-page"' + disabled + '>' +
			'<option value="0"' + (Number(data.front_page_id || 0) === 0 ? ' selected' : '') + '>آخرین نوشته‌ها</option>' +
			(data.pages || []).map(function (page) {
				return '<option value="' + page.id + '"' + (Number(data.front_page_id) === Number(page.id) ? ' selected' : '') + '>برگه: ' + UI.esc(page.title) + '</option>';
			}).join('') + '</select></div>' +
			'<div class="field"><label>برگه نوشته‌ها (اختیاری)</label><select class="select" id="s-posts-page"' + disabled + '>' + pageOptions(data.posts_page_id) + '</select></div>' +
			'<div class="field"><label>ساختار پیوند یکتا</label><select class="select" id="s-permalink" dir="ltr"' + disabled + '>' + permalinkOptions + '</select></div>' +
			'<div class="grid-2">' +
			'<div class="field"><label>پیشوند دسته</label><input class="input" id="s-cat-base" dir="ltr" value="' + UI.esc(data.category_base || '') + '" placeholder="category"' + disabled + ' /></div>' +
			'<div class="field"><label>پیشوند برچسب</label><input class="input" id="s-tag-base" dir="ltr" value="' + UI.esc(data.tag_base || '') + '" placeholder="tag"' + disabled + ' /></div>' +
			'</div>' +
			'<label class="row-between small" style="padding:8px 0">' +
			'<span>سایت در موتورهای جست‌وجو دیده شود</span>' +
			'<input type="checkbox" id="s-public"' + (Number(data.blog_public) ? ' checked' : '') + disabled + ' /></label>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('pen', 17) + ' نوشتن</div>' +
			'<div class="field"><label>دسته پیش‌فرض نوشته</label><select class="select" id="s-def-cat"' + disabled + '>' +
			(data.categories || []).map(function (cat) {
				return '<option value="' + cat.id + '"' + (Number(data.default_category) === Number(cat.id) ? ' selected' : '') + '>' +
					UI.esc(cat.name) + '</option>';
			}).join('') + '</select></div>' +
			'<div class="field"><label>قالب پیش‌فرض نوشته</label><select class="select" id="s-def-format"' + disabled + '>' +
			(data.formats || []).map(function (item) {
				return '<option value="' + UI.esc(item.value) + '"' + (data.default_post_format === item.value ? ' selected' : '') + '>' +
					UI.esc(item.label) + '</option>';
			}).join('') + '</select></div>' +
			'<label class="row-between small" style="padding:8px 0;border-bottom:1px dashed var(--line)">' +
			'<span>پیوند (Trackback/Pingback) روی نوشته‌های تازه باز باشد</span>' +
			'<input type="checkbox" id="s-ping-status"' + (data.default_ping_status !== 'closed' ? ' checked' : '') + disabled + ' /></label>' +
			'<label class="row-between small" style="padding:8px 0;border-bottom:1px dashed var(--line)">' +
			'<span>اعلان پیوند به نوشته‌های تازه ارسال شود</span>' +
			'<input type="checkbox" id="s-pingback"' + (Number(data.default_pingback_flag) ? ' checked' : '') + disabled + ' /></label>' +
			'<label class="row-between small" style="padding:8px 0">' +
			'<span>شکلک‌ها (ایموجی‌ها) در نوشته‌ها فعال باشد</span>' +
			'<input type="checkbox" id="s-smilies"' + (Number(data.use_smilies) ? ' checked' : '') + disabled + ' /></label>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('comment', 17) + ' دیدگاه و عضویت</div>' +
			'<label class="row-between small" style="padding:8px 0;border-bottom:1px dashed var(--line)">' +
			'<span>دیدگاه‌ها روی نوشته‌های تازه باز باشد</span>' +
			'<input type="checkbox" id="s-comments"' + (data.comments_open ? ' checked' : '') + disabled + ' /></label>' +
			'<label class="row-between small" style="padding:8px 0;border-bottom:1px dashed var(--line)">' +
			'<span>برای ثبت دیدگاه، ورود لازم باشد</span>' +
			'<input type="checkbox" id="s-comment-reg"' + (Number(data.comment_registration) ? ' checked' : '') + disabled + ' /></label>' +
			'<label class="row-between small" style="padding:8px 0;border-bottom:1px dashed var(--line)">' +
			'<span>دیدگاه‌ها پیش از انتشار تأیید شوند</span>' +
			'<input type="checkbox" id="s-comment-mod"' + (Number(data.comment_moderation) ? ' checked' : '') + disabled + ' /></label>' +
			'<label class="row-between small" style="padding:8px 0;border-bottom:1px dashed var(--line)">' +
			'<span>دیدگاه‌های قبلاً تأییدشده بدون بازبینی دوباره منتشر شوند</span>' +
			'<input type="checkbox" id="s-comment-whitelist"' + (Number(data.comment_whitelist) ? ' checked' : '') + disabled + ' /></label>' +
			'<label class="row-between small" style="padding:8px 0;border-bottom:1px dashed var(--line)">' +
			'<span>نام و ایمیل برای ثبت دیدگاه الزامی باشد</span>' +
			'<input type="checkbox" id="s-require-name"' + (Number(data.require_name_email) ? ' checked' : '') + disabled + ' /></label>' +
			'<label class="row-between small" style="padding:8px 0;border-bottom:1px dashed var(--line)">' +
			'<span>پاسخ‌های تو در تو (نردبانی) برای دیدگاه‌ها</span>' +
			'<input type="checkbox" id="s-thread"' + (Number(data.thread_comments) ? ' checked' : '') + disabled + ' /></label>' +
			'<div class="grid-2" style="margin-top:8px">' +
			'<div class="field"><label>حداکثر عمق پاسخ‌ها</label><input class="input" id="s-thread-depth" inputmode="numeric" value="' + UI.num(data.thread_comments_depth || 5) + '"' + disabled + ' /></div>' +
			'<div class="field"><label>بستن دیدگاه بعد از (روز)</label><input class="input" id="s-comment-days" inputmode="numeric" value="' + UI.num(data.close_comments_days_old || 0) + '"' + disabled + ' /></div>' +
			'</div>' +
			'<label class="row-between small" style="padding:8px 0;border-bottom:1px dashed var(--line)">' +
			'<span>دیدگاه‌های نوشته‌های قدیمی بسته شوند</span>' +
			'<input type="checkbox" id="s-close-old"' + (Number(data.close_comments_for_old_posts) ? ' checked' : '') + disabled + ' /></label>' +
			'<label class="row-between small" style="padding:8px 0;border-bottom:1px dashed var(--line)">' +
			'<span>دیدگاه‌ها صفحه‌بندی شوند</span>' +
			'<input type="checkbox" id="s-page-comments"' + (Number(data.page_comments) ? ' checked' : '') + disabled + ' /></label>' +
			'<div class="grid-2" style="margin-top:8px">' +
			'<div class="field"><label>تعداد دیدگاه در هر صفحه</label><input class="input" id="s-comments-per-page" inputmode="numeric" value="' + UI.num(data.comments_per_page || 50) + '"' + disabled + ' /></div>' +
			'<div class="field"><label>صفحه پیش‌فرض</label><select class="select" id="s-def-comments-page"' + disabled + '>' +
			'<option value="newest"' + (data.default_comments_page !== 'oldest' ? ' selected' : '') + '>جدیدترین</option>' +
			'<option value="oldest"' + (data.default_comments_page === 'oldest' ? ' selected' : '') + '>قدیمی‌ترین</option>' +
			'</select></div>' +
			'</div>' +
			'<label class="row-between small" style="padding:8px 0;border-bottom:1px dashed var(--line)">' +
			'<span>تصویر کاربر (آواتار) نمایش داده شود</span>' +
			'<input type="checkbox" id="s-show-avatars"' + (Number(data.show_avatars) ? ' checked' : '') + disabled + ' /></label>' +
			'<div class="field" style="margin-top:10px"><label>ترتیب نمایش دیدگاه‌ها</label><select class="select" id="s-comment-order"' + disabled + '>' +
			'<option value="asc"' + (data.comment_order === 'asc' ? ' selected' : '') + '>قدیم به جدید</option>' +
			'<option value="desc"' + (data.comment_order === 'desc' ? ' selected' : '') + '>جدید به قدیم</option>' +
			'</select></div>' +
			'<label class="row-between small" style="padding:8px 0;border-bottom:1px dashed var(--line)">' +
			'<span>ثبت‌نام کاربران باز باشد</span>' +
			'<input type="checkbox" id="s-register"' + (data.users_can_register ? ' checked' : '') + disabled + ' /></label>' +
			'<div class="field" style="margin-top:10px"><label>نقش پیش‌فرض کاربر جدید</label>' +
			'<select class="select" id="s-role"' + disabled + '>' + roleOptions + '</select></div>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('image', 17) + ' اندازه تصویرها</div>' +
			'<div class="grid-2">' +
			'<div class="field"><label>بندانگشتی (عرض)</label><input class="input" id="s-thumb-w" inputmode="numeric" value="' + UI.num(data.thumbnail_size_w || 0) + '"' + disabled + ' /></div>' +
			'<div class="field"><label>بندانگشتی (ارتفاع)</label><input class="input" id="s-thumb-h" inputmode="numeric" value="' + UI.num(data.thumbnail_size_h || 0) + '"' + disabled + ' /></div>' +
			'<div class="field"><label>متوسط (عرض)</label><input class="input" id="s-medium-w" inputmode="numeric" value="' + UI.num(data.medium_size_w || 0) + '"' + disabled + ' /></div>' +
			'<div class="field"><label>متوسط (ارتفاع)</label><input class="input" id="s-medium-h" inputmode="numeric" value="' + UI.num(data.medium_size_h || 0) + '"' + disabled + ' /></div>' +
			'<div class="field"><label>بزرگ (عرض)</label><input class="input" id="s-large-w" inputmode="numeric" value="' + UI.num(data.large_size_w || 0) + '"' + disabled + ' /></div>' +
			'<div class="field"><label>بزرگ (ارتفاع)</label><input class="input" id="s-large-h" inputmode="numeric" value="' + UI.num(data.large_size_h || 0) + '"' + disabled + ' /></div>' +
			'<div class="field"><label>متوسط بزرگ (عرض)</label><input class="input" id="s-med-large-w" inputmode="numeric" value="' + UI.num(data.medium_large_size_w || 0) + '"' + disabled + ' /></div>' +
			'</div>' +
			'<label class="row-between small" style="padding:8px 0;border-bottom:1px dashed var(--line)">' +
			'<span>برش تصویر بندانگشتی</span>' +
			'<input type="checkbox" id="s-thumb-crop"' + (Number(data.thumbnail_crop) ? ' checked' : '') + disabled + ' /></label>' +
			'<label class="row-between small" style="padding:8px 0">' +
			'<span>رسانه‌ها در پوشه سال/ماه ذخیره شوند</span>' +
			'<input type="checkbox" id="s-uploads-folder"' + (Number(data.uploads_use_yearmonth_folders) ? ' checked' : '') + disabled + ' /></label>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('clock', 17) + ' زمان و زبان</div>' +
			'<div class="field"><label>زبان سایت</label><select class="select" id="s-language"' + disabled + '>' + languageOptions + '</select></div>' +
			'<div class="field"><label>منطقه زمانی</label><select class="select" id="s-timezone"' + disabled + '>' + timezoneOptions + '</select></div>' +
			'<div class="grid-2">' +
			'<div class="field"><label>قالب تاریخ</label><input class="input" id="s-date-format" dir="ltr" value="' + UI.esc(data.date_format) + '"' + disabled + ' />' +
			'<span class="tiny muted">مثلاً Y/m/d</span></div>' +
			'<div class="field"><label>قالب ساعت</label><input class="input" id="s-time-format" dir="ltr" value="' + UI.esc(data.time_format) + '"' + disabled + ' /></div>' +
			'</div>' +
			'<div class="field"><label>اول هفته</label><select class="select" id="s-start-week"' + disabled + '>' + weekOptions + '</select></div>' +
			'<div class="tiny muted">فعلی: ' + UI.esc(data.timezone) + ' • ' + UI.esc(data.language) + '</div>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('shield', 17) + ' حریم خصوصی</div>' +
			'<div class="field"><label>برگه سیاست حریم خصوصی</label><select class="select" id="s-privacy-page"' + disabled + '>' + pageOptions(data.wp_page_for_privacy_policy) + '</select></div>' +
			'</div>' +

			/* --- تبدیل سایت به اپ نصب‌شدنی روی گوشی --- */
			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('box', 17) + ' تبدیل سایت به اپ (نصب روی گوشی)</div>' +
			'<p class="tiny muted" style="line-height:1.9">با روشن کردن این گزینه، سایت شما روی گوشی مثل یک اپ واقعی نصب می‌شود؛ با آیکون و نام خودش باز می‌شود و تمام‌صفحه نمایش داده می‌شود.</p>' +
			'<label class="row-between small" style="padding:8px 0;border-bottom:1px dashed var(--line)">' +
			'<span>سایت به‌صورت اپ نصب‌شدنی باشد</span>' +
			'<input type="checkbox" id="app-enabled"' + (siteApp.enabled ? ' checked' : '') + disabled + ' /></label>' +
			'<div class="field"><label>نام اپ</label><input class="input" id="app-name" value="' + UI.esc(siteApp.name || '') + '" placeholder="نام سایت" ' + disabled + ' /></div>' +
			'<div class="field"><label>نام کوتاه (زیر آیکون)</label><input class="input" id="app-short" value="' + UI.esc(siteApp.short_name || '') + '"' + disabled + ' /></div>' +
			'<div class="field"><label>آدرس آیکون اپ</label><input class="input" id="app-icon" dir="ltr" value="' + UI.esc(siteApp.icon || '') + '" placeholder="https://…/icon.png"' + disabled + ' />' +
			'<span class="tiny muted">اگر خالی باشد از آیکون سایت وردپرس استفاده می‌شود.</span></div>' +
			'<div class="grid-2">' +
			'<div class="field"><label>رنگ اصلی</label><input class="input" type="color" id="app-theme" value="' + UI.esc(siteApp.theme_color || '#0f172a') + '"' + disabled + ' /></div>' +
			'<div class="field"><label>رنگ پس‌زمینه</label><input class="input" type="color" id="app-bg" value="' + UI.esc(siteApp.background_color || '#ffffff') + '"' + disabled + ' /></div>' +
			'</div>' +
			'<div class="field"><label>حالت نمایش</label><select class="select" id="app-display"' + disabled + '>' +
			['standalone', 'minimal-ui', 'fullscreen', 'browser'].map(function (value) {
				var labels = { standalone: 'تمام‌صفحه (بدون نوار مرورگر)', 'minimal-ui': 'کمینه', fullscreen: 'تمام‌صفحه کامل', browser: 'در مرورگر' };
				return '<option value="' + value + '"' + ((siteApp.display || 'standalone') === value ? ' selected' : '') + '>' + labels[value] + '</option>';
			}).join('') +
			'</select></div>' +
			'<div class="field"><label>آدرسی که اپ باز می‌کند</label><input class="input" id="app-start" dir="ltr" value="' + UI.esc(siteApp.start_url || '') + '" placeholder="' + UI.esc(siteApp.site_url || '') + '"' + disabled + ' />' +
			'<span class="tiny muted">خالی باشد، صفحه اصلی سایت باز می‌شود.</span></div>' +
			(canEdit ? '<button class="btn btn-primary btn-block" id="save-site-app">' + Icons.svg('check', 16) + ' ذخیره تنظیمات اپ</button>' : '') +
			'<div class="tiny muted" style="margin-top:8px;line-height:1.9">پس از ذخیره، آدرس سایت را روی گوشی باز کنید و گزینه «افزودن به صفحه اصلی» یا «نصب اپ» را بزنید: <span dir="ltr">' + UI.esc(data.url) + '</span></div>' +
			'</div>' +

			(canEdit
				? '<button class="btn btn-primary btn-block" id="save-site-settings">' + Icons.svg('check', 18) + ' ذخیره تنظیمات</button>'
				: '<div class="notice warn">برای تغییر تنظیمات سایت به سطح دسترسی «مدیر کامل» نیاز است.</div>') +

			'<button class="btn btn-block" id="open-wp-settings" style="margin-top:8px">' + Icons.svg('gear', 16) + ' تنظیمات کامل در پیشخوان وردپرس</button>';

		return {
			html: html,
			title: 'تنظیمات سایت',
			back: true,
			mount: function (root) {
				var wpButton = root.querySelector('#open-wp-settings');

				if (wpButton) {
					wpButton.addEventListener('click', function () {
						if (API.site) {
							App.openUrl(API.site.base + '/wp-admin/options-general.php');
						}
					});
				}

				var saveApp = root.querySelector('#save-site-app');
				if (saveApp) {
					saveApp.addEventListener('click', async function () {
						saveApp.disabled = true;
						saveApp.innerHTML = '<span class="spin"></span> ذخیره…';
						try {
							await API.put('/site/app', {
								site_app: {
									enabled: root.querySelector('#app-enabled').checked,
									name: root.querySelector('#app-name').value.trim(),
									short_name: root.querySelector('#app-short').value.trim(),
									icon: root.querySelector('#app-icon').value.trim(),
									theme_color: root.querySelector('#app-theme').value,
									background_color: root.querySelector('#app-bg').value,
									display: root.querySelector('#app-display').value,
									start_url: root.querySelector('#app-start').value.trim()
								}
							});
							UI.toast('تنظیمات اپ ذخیره شد', 'ok');
						} catch (error) {
							UI.toast(error.message, 'err');
						}
						saveApp.disabled = false;
						saveApp.innerHTML = Icons.svg('check', 16) + ' ذخیره تنظیمات اپ';
					});
				}

				var save = root.querySelector('#save-site-settings');

				if (!save) {
					return;
				}

				function value(selector) {
					var node = root.querySelector(selector);
					return node ? node.value : '';
				}

				function checked(selector) {
					var node = root.querySelector(selector);
					return node ? node.checked : false;
				}

				save.addEventListener('click', async function () {
					save.disabled = true;
					save.innerHTML = '<span class="spin"></span> ذخیره…';

					try {
						await API.put('/site/settings', {
							title: value('#s-title'),
							tagline: value('#s-tagline'),
							admin_email: value('#s-email'),
							posts_per_page: Number(value('#s-per-page')) || 10,
							permalink: value('#s-permalink'),
							category_base: value('#s-cat-base'),
							tag_base: value('#s-tag-base'),
							blog_public: checked('#s-public'),
							comments_open: checked('#s-comments'),
							comment_registration: checked('#s-comment-reg'),
							comment_moderation: checked('#s-comment-mod'),
							comment_order: value('#s-comment-order'),
							close_comments_days_old: Number(value('#s-comment-days')) || 0,
							users_can_register: checked('#s-register'),
							default_role: value('#s-role'),
							thumbnail_size_w: Number(value('#s-thumb-w')) || 0,
							thumbnail_size_h: Number(value('#s-thumb-h')) || 0,
							medium_size_w: Number(value('#s-medium-w')) || 0,
							medium_size_h: Number(value('#s-medium-h')) || 0,
							large_size_w: Number(value('#s-large-w')) || 0,
							large_size_h: Number(value('#s-large-h')) || 0,
							default_category: Number(value('#s-def-cat')) || 0,
							default_post_format: value('#s-def-format'),
							language: value('#s-language'),
							timezone_string: value('#s-timezone'),
							date_format: value('#s-date-format'),
							time_format: value('#s-time-format'),
							start_of_week: Number(value('#s-start-week')) || 0,
							posts_per_rss: Number(value('#s-rss-count')) || 10,
							rss_use_excerpt: checked('#s-rss-excerpt'),
							front_page_id: Number(value('#s-front-page')) || 0,
							posts_page_id: Number(value('#s-posts-page')) || 0,
							wp_page_for_privacy_policy: Number(value('#s-privacy-page')) || 0,
							default_ping_status: checked('#s-ping-status') ? 'open' : 'closed',
							default_pingback_flag: checked('#s-pingback'),
							use_smilies: checked('#s-smilies'),
							comment_whitelist: checked('#s-comment-whitelist'),
							require_name_email: checked('#s-require-name'),
							thread_comments: checked('#s-thread'),
							thread_comments_depth: Number(value('#s-thread-depth')) || 5,
							close_comments_for_old_posts: checked('#s-close-old'),
							page_comments: checked('#s-page-comments'),
							comments_per_page: Number(value('#s-comments-per-page')) || 50,
							default_comments_page: value('#s-def-comments-page'),
							show_avatars: checked('#s-show-avatars'),
							medium_large_size_w: Number(value('#s-med-large-w')) || 0,
							thumbnail_crop: checked('#s-thumb-crop'),
							uploads_use_yearmonth_folders: checked('#s-uploads-folder')
						});

						UI.toast('تنظیمات سایت ذخیره شد', 'ok');
						App.session = null;
					} catch (error) {
						UI.toast(error.message, 'err');
					}

					save.disabled = false;
					save.innerHTML = Icons.svg('check', 18) + ' ذخیره تنظیمات';
				});
			}
		};
	});

	/* ---------- منوها ---------- */

	App.register('menus', async function () {
		if (!App.module('site')) {
			return { html: UI.empty(Icons.svg('list', 30), 'بخش سایت خاموش است.'), title: 'منوها' };
		}

		var data = await API.get('/menus');
		var menus = data.items || [];
		var canEdit = !!data.can_edit;
		var locations = data.locations || [];

		var html = '';

		if (canEdit) {
			html += '<div class="row" style="gap:8px;margin-bottom:10px">' +
				'<button class="btn btn-sm btn-primary" id="new-menu" style="flex:1">' + Icons.svg('plus', 15) + ' منوی تازه</button>' +
				'</div>';
		}

		if (!menus.length) {
			html += UI.empty(Icons.svg('list', 30), 'منویی در این سایت ساخته نشده است.');
		}

		menus.forEach(function (menu) {
			html += '<div class="card" data-menu="' + menu.id + '">' +
				'<div class="card-title">' + Icons.svg('list', 17) + ' ' + UI.esc(menu.name) +
				'<span class="row" style="gap:10px">' +
				'<span class="tiny muted">' + UI.num(menu.count) + ' آیتم</span>' +
				(canEdit
					? '<button class="link" data-rename-menu="' + menu.id + '" data-name="' + UI.esc(menu.name) + '">تغییر نام</button>' +
						'<button class="link danger" data-del-menu="' + menu.id + '">حذف</button>'
					: '') +
				'</span></div>' +
				renderMenuItems(menu.items || [], 0, canEdit) +
				(canEdit
					? '<button class="btn btn-sm btn-block" data-add-menu-item="' + menu.id + '" style="margin-top:10px">' +
						Icons.svg('plus', 14) + ' آیتم تازه</button>' +
						'<div class="menu-form hidden" data-menu-form="' + menu.id + '">' +
						'<input class="input" data-menu-title placeholder="عنوان" />' +
						'<input class="input" data-menu-url dir="ltr" placeholder="https://example.com" />' +
						'<div class="row" style="gap:6px">' +
						'<button class="btn btn-sm btn-primary" data-save-menu-item="' + menu.id + '" style="flex:1">افزودن</button>' +
						'<button class="btn btn-sm btn-ghost" data-cancel-menu-item="' + menu.id + '">انصراف</button>' +
						'</div></div>'
					: '') +
				'</div>';
		});

		if (locations.length) {
			html += '<div class="card">' +
				'<div class="card-title">' + Icons.svg('pin', 17) + ' جای منوها در قالب</div>' +
				locations.map(function (location) {
					var options = '<option value="0">— خالی —</option>' + menus.map(function (menu) {
						return '<option value="' + menu.id + '"' + (menu.id === location.menu_id ? ' selected' : '') + '>' +
							UI.esc(menu.name) + '</option>';
					}).join('');

					return '<div class="field"><label>' + UI.esc(location.label) + '</label>' +
						'<select class="select" data-location="' + UI.esc(location.slug) + '"' + (canEdit ? '' : ' disabled') + '>' + options + '</select></div>';
				}).join('') +
				'</div>';
		}

		function renderMenuItems(items, depth, editable) {
			if (!items.length) {
				return '<div class="tiny muted">آیتمی ندارد.</div>';
			}

			return '<div class="menu-tree">' + items.map(function (item) {
				return '<div class="menu-node" style="padding-inline-start:' + (depth * 14) + 'px">' +
					'<div class="row-between small">' +
					'<span class="menu-node-title">' + UI.esc(item.title) + '</span>' +
					(editable
						? '<span class="row" style="gap:8px">' +
							'<button class="link" data-move-item="' + item.id + '" data-dir="up" title="بالا">▲</button>' +
							'<button class="link" data-move-item="' + item.id + '" data-dir="down" title="پایین">▼</button>' +
							'<button class="link" data-edit-item="' + item.id + '" data-title="' + UI.esc(item.title) + '" data-url="' + UI.esc(item.url) + '">ویرایش</button>' +
							'<button class="link danger" data-del-menu-item="' + item.id + '">حذف</button>' +
							'</span>'
						: '') +
					'</div>' +
					'<div class="tiny muted" dir="ltr">' + UI.esc(item.url) + '</div>' +
					renderMenuItems(item.children || [], depth + 1, editable) +
					'</div>';
			}).join('') + '</div>';
		}

		return {
			html: html,
			title: 'منوها',
			back: true,
			mount: function (root) {
				var reload = function () {
					App.go('menus', true);
				};

				var newBtn = root.querySelector('#new-menu');

				if (newBtn) {
					newBtn.addEventListener('click', function () {
						UI.sheet({
							title: 'منوی تازه',
							html: '<div class="field"><label>نام منو</label><input class="input" id="nm-name" placeholder="مثلاً منوی اصلی" /></div>' +
								'<button class="btn btn-primary btn-block" id="nm-save">ساخت منو</button>',
							onMount: function (sheet, close) {
								sheet.querySelector('#nm-save').addEventListener('click', async function () {
									var name = sheet.querySelector('#nm-name').value.trim();

									if (!name) {
										UI.toast('نام را بنویسید', 'err');
										return;
									}

									try {
										await API.post('/menus', { name: name });
										close();
										UI.toast('منو ساخته شد', 'ok');
										reload();
									} catch (error) {
										UI.toast(error.message, 'err');
									}
								});
							}
						});
					});
				}

				root.querySelectorAll('[data-rename-menu]').forEach(function (button) {
					button.addEventListener('click', function () {
						var id = button.getAttribute('data-rename-menu');

						UI.sheet({
							title: 'تغییر نام منو',
							html: '<div class="field"><label>نام تازه</label><input class="input" id="rn-name" value="' + UI.esc(button.getAttribute('data-name')) + '" /></div>' +
								'<button class="btn btn-primary btn-block" id="rn-save">ذخیره</button>',
							onMount: function (sheet, close) {
								sheet.querySelector('#rn-save').addEventListener('click', async function () {
									var name = sheet.querySelector('#rn-name').value.trim();

									if (!name) {
										UI.toast('نام را بنویسید', 'err');
										return;
									}

									try {
										await API.put('/menus/' + id, { name: name });
										close();
										UI.toast('نام عوض شد', 'ok');
										reload();
									} catch (error) {
										UI.toast(error.message, 'err');
									}
								});
							}
						});
					});
				});

				root.querySelectorAll('[data-del-menu]').forEach(function (button) {
					button.addEventListener('click', function () {
						var id = button.getAttribute('data-del-menu');

						UI.confirm('این منو و همه آیتم‌هایش حذف شود؟', async function () {
							try {
								await API.del('/menus/' + id);
								UI.toast('منو حذف شد', 'ok');
								reload();
							} catch (error) {
								UI.toast(error.message, 'err');
							}
						}, 'حذف منو');
					});
				});

				root.querySelectorAll('[data-add-menu-item]').forEach(function (button) {
					button.addEventListener('click', function () {
						var id = button.getAttribute('data-add-menu-item');
						var form = root.querySelector('[data-menu-form="' + id + '"]');

						if (form) {
							form.classList.toggle('hidden');
						}
					});
				});

				root.querySelectorAll('[data-cancel-menu-item]').forEach(function (button) {
					button.addEventListener('click', function () {
						var form = root.querySelector('[data-menu-form="' + button.getAttribute('data-cancel-menu-item') + '"]');
						if (form) {
							form.classList.add('hidden');
						}
					});
				});

				root.querySelectorAll('[data-save-menu-item]').forEach(function (button) {
					button.addEventListener('click', async function () {
						var id = button.getAttribute('data-save-menu-item');
						var form = root.querySelector('[data-menu-form="' + id + '"]');
						var title = form.querySelector('[data-menu-title]').value.trim();
						var url = form.querySelector('[data-menu-url]').value.trim();

						if (!title || !url) {
							UI.toast('عنوان و نشانی را بنویسید', 'err');
							return;
						}

						button.disabled = true;

						try {
							await API.post('/menus/' + id + '/items', { title: title, url: url });
							UI.toast('آیتم اضافه شد', 'ok');
							reload();
						} catch (error) {
							UI.toast(error.message, 'err');
							button.disabled = false;
						}
					});
				});

				root.querySelectorAll('[data-edit-item]').forEach(function (button) {
					button.addEventListener('click', function () {
						var id = button.getAttribute('data-edit-item');

						UI.sheet({
							title: 'ویرایش آیتم منو',
							html: '<div class="field"><label>عنوان</label><input class="input" id="ei-title" value="' + UI.esc(button.getAttribute('data-title')) + '" /></div>' +
								'<div class="field"><label>نشانی</label><input class="input" id="ei-url" dir="ltr" value="' + UI.esc(button.getAttribute('data-url')) + '" /></div>' +
								'<button class="btn btn-primary btn-block" id="ei-save">ذخیره</button>',
							onMount: function (sheet, close) {
								sheet.querySelector('#ei-save').addEventListener('click', async function () {
									var title = sheet.querySelector('#ei-title').value.trim();
									var url = sheet.querySelector('#ei-url').value.trim();

									if (!title || !url) {
										UI.toast('عنوان و نشانی لازم است', 'err');
										return;
									}

									try {
										await API.put('/menus/items/' + id, { title: title, url: url });
										close();
										UI.toast('ذخیره شد', 'ok');
										reload();
									} catch (error) {
										UI.toast(error.message, 'err');
									}
								});
							}
						});
					});
				});

				root.querySelectorAll('[data-move-item]').forEach(function (button) {
					button.addEventListener('click', async function () {
						try {
							await API.post('/menus/items/' + button.getAttribute('data-move-item') + '/move', {
								direction: button.getAttribute('data-dir')
							});
							reload();
						} catch (error) {
							UI.toast(error.message, 'err');
						}
					});
				});

				root.querySelectorAll('[data-del-menu-item]').forEach(function (button) {
					button.addEventListener('click', function () {
						var id = button.getAttribute('data-del-menu-item');

						UI.confirm('این آیتم از منو حذف شود؟', async function () {
							try {
								await API.del('/menus/items/' + id);
								UI.toast('حذف شد', 'ok');
								reload();
							} catch (error) {
								UI.toast(error.message, 'err');
							}
						}, 'حذف');
					});
				});

				root.querySelectorAll('[data-location]').forEach(function (select) {
					select.addEventListener('change', async function () {
						try {
							await API.post('/menus/location', {
								location: select.getAttribute('data-location'),
								menu_id: Number(select.value)
							});
							UI.toast('جای منو ذخیره شد', 'ok');
						} catch (error) {
							UI.toast(error.message, 'err');
						}
					});
				});
			}
		};
	});

	/* ---------- ویجت‌ها ---------- */

	App.register('widgets', async function () {
		if (!App.module('site')) {
			return { html: UI.empty(Icons.svg('grid', 30), 'بخش سایت خاموش است.'), title: 'ویجت‌ها' };
		}

		var data = await API.get('/widgets');
		var sidebars = data.sidebars || [];
		var canEdit = !!data.can_edit;
		var types = data.types || [];

		var html = '<p class="tiny muted" style="margin-bottom:10px">ویجت‌های هر ناحیه قالب؛ می‌توانید اضافه، ویرایش، جابه‌جا یا حذف کنید.</p>';

		sidebars.forEach(function (sidebar) {
			html += '<div class="card" data-sidebar="' + UI.esc(sidebar.id) + '">' +
				'<div class="card-title">' + Icons.svg('grid', 17) + ' ' + UI.esc(sidebar.name) +
				'<span class="tiny muted">' + UI.num(sidebar.items.length) + '</span></div>' +
				(sidebar.items.length
					? '<div class="stack">' + sidebar.items.map(function (item) {
						return '<div class="widget-row">' +
							'<div style="flex:1;min-width:0">' +
							'<div class="small" style="font-weight:600">' + UI.esc(item.title || item.name) + '</div>' +
							'<div class="tiny muted">' + UI.esc(item.name) + '</div>' +
							'</div>' +
							(canEdit
								? '<span class="row" style="gap:8px">' +
									'<button class="link" data-edit-widget="' + UI.esc(item.id) + '" data-title="' + UI.esc(item.title || '') + '">ویرایش</button>' +
									'<button class="link" data-move-widget="' + UI.esc(item.id) + '">جابه‌جایی</button>' +
									'<button class="link danger" data-del-widget="' + UI.esc(item.id) + '">حذف</button>' +
									'</span>'
								: '') +
							'</div>';
					}).join('') + '</div>'
					: '<div class="tiny muted">خالی است.</div>') +
				(canEdit
					? '<button class="btn btn-sm btn-block" data-add-widget="' + UI.esc(sidebar.id) + '" style="margin-top:10px">' +
						Icons.svg('plus', 14) + ' ویجت تازه</button>'
					: '') +
				'</div>';
		});

		var inactive = data.inactive || [];

		if (inactive.length) {
			html += '<div class="card">' +
				'<div class="card-title">' + Icons.svg('box', 17) + ' ویجت‌های غیرفعال</div>' +
				'<div class="stack">' + inactive.map(function (item) {
					return '<div class="widget-row">' +
						'<div style="flex:1;min-width:0"><div class="small">' + UI.esc(item.name) + '</div></div>' +
						(canEdit
							? '<span class="row" style="gap:8px">' +
								'<button class="link" data-enable-widget="' + UI.esc(item.id) + '">فعال‌سازی</button>' +
								'<button class="link danger" data-del-widget="' + UI.esc(item.id) + '">حذف</button>' +
								'</span>'
							: '') +
						'</div>';
				}).join('') + '</div></div>';
		}

		return {
			html: html,
			title: 'ویجت‌ها',
			back: true,
			mount: function (root) {
				var reload = function () {
					App.go('widgets', true);
				};

				async function move(widget, sidebar) {
					try {
						await API.post('/widgets/move', { widget: widget, sidebar: sidebar });
						UI.toast('جابه‌جا شد', 'ok');
						reload();
					} catch (error) {
						UI.toast(error.message, 'err');
					}
				}

				root.querySelectorAll('[data-add-widget]').forEach(function (button) {
					button.addEventListener('click', function () {
						var sidebar = button.getAttribute('data-add-widget');

						UI.sheet({
							title: 'ویجت تازه',
							html: '<div class="field"><label>نوع ویجت</label><select class="select" id="aw-type">' +
								types.map(function (type) {
									return '<option value="' + UI.esc(type.slug) + '">' + UI.esc(type.label) + '</option>';
								}).join('') + '</select></div>' +
								'<div class="field"><label>عنوان (اختیاری)</label><input class="input" id="aw-title" /></div>' +
								'<button class="btn btn-primary btn-block" id="aw-save">افزودن</button>',
							onMount: function (sheet, close) {
								sheet.querySelector('#aw-save').addEventListener('click', async function () {
									try {
										await API.post('/widgets', {
											type: sheet.querySelector('#aw-type').value,
											title: sheet.querySelector('#aw-title').value.trim(),
											sidebar: sidebar
										});
										close();
										UI.toast('ویجت اضافه شد', 'ok');
										reload();
									} catch (error) {
										UI.toast(error.message, 'err');
									}
								});
							}
						});
					});
				});

				root.querySelectorAll('[data-edit-widget]').forEach(function (button) {
					button.addEventListener('click', function () {
						var widget = button.getAttribute('data-edit-widget');

						UI.sheet({
							title: 'عنوان ویجت',
							html: '<div class="field"><label>عنوان</label><input class="input" id="ew-title" value="' + UI.esc(button.getAttribute('data-title')) + '" /></div>' +
								'<button class="btn btn-primary btn-block" id="ew-save">ذخیره</button>',
							onMount: function (sheet, close) {
								sheet.querySelector('#ew-save').addEventListener('click', async function () {
									try {
										await API.put('/widgets', {
											widget: widget,
											title: sheet.querySelector('#ew-title').value.trim()
										});
										close();
										UI.toast('ذخیره شد', 'ok');
										reload();
									} catch (error) {
										UI.toast(error.message, 'err');
									}
								});
							}
						});
					});
				});

				root.querySelectorAll('[data-del-widget]').forEach(function (button) {
					button.addEventListener('click', function () {
						var widget = button.getAttribute('data-del-widget');

						UI.confirm('این ویجت حذف شود؟', async function () {
							try {
								await API.del('/widgets', { widget: widget });
								UI.toast('حذف شد', 'ok');
								reload();
							} catch (error) {
								UI.toast(error.message, 'err');
							}
						}, 'حذف');
					});
				});

				root.querySelectorAll('[data-move-widget]').forEach(function (button) {
					button.addEventListener('click', function () {
						var widget = button.getAttribute('data-move-widget');

						UI.sheet({
							title: 'انتقال ویجت',
							html: '<div class="stack">' +
								sidebars.map(function (sidebar) {
									return '<button class="btn btn-block" data-target="' + UI.esc(sidebar.id) + '">' + UI.esc(sidebar.name) + '</button>';
								}).join('') +
								'<button class="btn btn-block btn-ghost" data-target="">غیرفعال کردن</button>' +
								'</div>',
							onMount: function (sheet, close) {
								sheet.querySelectorAll('[data-target]').forEach(function (target) {
									target.addEventListener('click', function () {
										close();
										move(widget, target.getAttribute('data-target'));
									});
								});
							}
						});
					});
				});

				root.querySelectorAll('[data-enable-widget]').forEach(function (button) {
					button.addEventListener('click', function () {
						var widget = button.getAttribute('data-enable-widget');
						var first = sidebars[0];

						if (!first) {
							UI.toast('ناحیه ویجتی در قالب نیست', 'err');
							return;
						}

						move(widget, first.id);
					});
				});
			}
		};
	});

	App.register('about', async function () {
		var site = (App.session && App.session.site) || {};
		var profile = (App.session && App.session.profile) || {};
		var user = (App.session && App.session.user) || {};
		var version = App.version();

		var html =
			'<div class="about-hero">' +
			'<div class="about-logo">' + Icons.svg('shield', 34) + '</div>' +
			'<h2>سایت‌بان</h2>' +
			'<p class="tiny">مدیریت سایت وردپرس از گوشی</p>' +
			'<span class="pill">نسخه ' + UI.esc(version) + '</span>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('globe', 17) + ' سایت متصل</div>' +
			'<div class="row-between small"><span class="muted">نام</span><span>' + UI.esc(site.name || '—') + '</span></div>' +
			'<div class="row-between small"><span class="muted">آدرس</span><span dir="ltr">' + UI.esc((site.url || '').replace(/^https?:\/\//, '')) + '</span></div>' +
			'<div class="row-between small"><span class="muted">وردپرس</span><span>' + UI.esc(site.wp_version || '—') + '</span></div>' +
			'<div class="row-between small"><span class="muted">افزونه سایت‌بان</span><span>' + UI.esc(site.plugin_version || '—') + '</span></div>' +
			(profile.label ? '<div class="row-between small"><span class="muted">نوع سایت</span><span>' + UI.esc(profile.label) + '</span></div>' : '') +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('puzzle', 17) + ' سازگاری با این سایت</div>' +
			((profile.integrations || []).length
				? '<p class="tiny muted" style="margin-bottom:8px">این افزونه‌ها روی سایت شما شناسایی شدند و امکاناتشان داخل اپ می‌آید:</p>' +
					'<div class="chip-row">' + (profile.integrations || []).map(function (item) {
						return '<span class="chip active">' + UI.esc(item.label) + '</span>';
					}).join('') + '</div>'
				: '<p class="tiny muted">افزونه خاصی شناسایی نشد؛ اپ با هر سایت وردپرسی کار می‌کند و فیلدهای خود سایت را می‌خواند.</p>') +
			((profile.post_types || []).length
				? '<p class="tiny muted" style="margin-top:10px">نوع محتوا: ' +
					(profile.post_types || []).map(function (type) {
						return UI.esc(type.name || type.slug);
					}).join(' • ') + '</p>'
				: '') +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('users', 17) + ' حساب شما</div>' +
			'<div class="row-between small"><span class="muted">نام</span><span>' + UI.esc(user.name || '—') + '</span></div>' +
			'<div class="row-between small"><span class="muted">ایمیل</span><span dir="ltr">' + UI.esc(user.email || '—') + '</span></div>' +
			'<div class="row-between small"><span class="muted">سطح دستگاه</span><span>' + UI.esc(scopeLabel((App.session.device || {}).scope)) + '</span></div>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('lock', 17) + ' امنیت</div>' +
			'<p class="tiny muted">این برنامه رمز وردپرس شما را ذخیره نمی‌کند. هر گوشی یک کلید اختصاصی دارد و هر درخواست امضای HMAC دارد.</p>' +
			'<p class="tiny muted" style="margin-top:6px">برای قطع دسترسی این گوشی، از پیشخوان سایت → سایت‌بان → اتصال اپ اقدام کنید.</p>' +
			'</div>' +

			'<div class="card">' +
			'<div class="card-title">' + Icons.svg('sparkle', 17) + ' امکانات</div>' +
			'<div class="about-features">' +
			[
				{ icon: 'pen', text: 'نوشتن و ویرایش مطلب با فیلدهای خود سایت' },
				{ icon: 'chart', text: 'آمار محتوا و بازدید' },
				{ icon: 'cart', text: 'سفارش‌ها و محصولات ووکامرس' },
				{ icon: 'comment', text: 'تأیید و پاسخ دیدگاه‌ها' },
				{ icon: 'puzzle', text: 'نصب و مدیریت افزونه‌ها' },
				{ icon: 'image', text: 'آپلود و مدیریت رسانه' },
				{ icon: 'users', text: 'مدیریت کاربران و نقش‌ها' },
				{ icon: 'pulse', text: 'سلامت، بروزرسانی و امنیت' }
			].map(function (item) {
				return '<div class="about-feature">' + Icons.svg(item.icon, 16) + '<span>' + item.text + '</span></div>';
			}).join('') +
			'</div>' +
			'</div>' +

			'<p class="tiny muted" style="text-align:center;padding:10px 0 24px">سایت‌بان — بدون سرور واسط، داده‌ها از سایت خودتان خارج نمی‌شود.</p>';

		return { html: html, title: 'درباره', back: true };
	});

})();
