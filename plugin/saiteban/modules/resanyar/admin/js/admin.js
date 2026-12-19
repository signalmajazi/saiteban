/* Resanyar admin scripts */
(function () {
	'use strict';

	var data = window.ResanyarData || {};
	var i18n = data.i18n || {};

	function $(selector, root) {
		return (root || document).querySelector(selector);
	}

	function $all(selector, root) {
		return Array.prototype.slice.call((root || document).querySelectorAll(selector));
	}

	function ajax(action, params) {
		var body = new URLSearchParams();
		body.append('action', action);
		body.append('nonce', data.nonce || '');
		Object.keys(params || {}).forEach(function (key) {
			body.append(key, params[key]);
		});

		return fetch(data.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		}).then(function (response) {
			return response.json().catch(function () {
				throw new Error(i18n.networkError || 'Network error');
			});
		});
	}

	function errorMessage(result) {
		if (result && typeof result.data === 'string' && result.data) {
			return result.data;
		}
		if (result && result.data && result.data.message) {
			return result.data.message;
		}
		return i18n.networkError || 'Error';
	}

	/*
	 * Busy state: only toggles a class and disables the button, so the
	 * original label and markup always come back intact.
	 */
	function setBusy(btn, busy, busyLabel) {
		if (!btn) {
			return;
		}
		if (busy) {
			if (!btn.hasAttribute('data-label')) {
				btn.setAttribute('data-label', btn.textContent);
			}
			btn.classList.add('is-busy');
			btn.setAttribute('aria-busy', 'true');
			btn.disabled = true;
			btn.textContent = busyLabel || i18n.working || '…';
		} else {
			btn.classList.remove('is-busy');
			btn.removeAttribute('aria-busy');
			btn.disabled = false;
			if (btn.hasAttribute('data-label')) {
				btn.textContent = btn.getAttribute('data-label');
			}
		}
	}

	/* ---------------------------------------------------------------
	 * Meta box
	 * ------------------------------------------------------------- */
	function initMetabox() {
		var box = $('.rsn-metabox');
		if (!box) {
			return;
		}

		var boxPostId = parseInt(box.getAttribute('data-post-id'), 10);
		var postId = boxPostId > 0 ? boxPostId : (parseInt(data.postId, 10) || 0);
		var allBtn = $('.rsn-send-all', box);
		var resultBox = $('.rsn-metabox__result', box);

		function refreshStatus(status) {
			if (!status) {
				return;
			}
			Object.keys(status).forEach(function (platform) {
				var el = $('[data-rsn-status="' + platform + '"]', box);
				if (!el) {
					return;
				}
				el.className = 'rsn-status rsn-status--' + status[platform].state;
				var label = $('.rsn-status__label', el);
				if (label) {
					label.textContent = status[platform].label || '';
				}
				var note = $('.rsn-status__note', el);
				if (status[platform].note) {
					if (!note) {
						note = document.createElement('span');
						note.className = 'rsn-status__note';
						el.appendChild(note);
					}
					note.textContent = status[platform].note;
				} else if (note) {
					note.remove();
				}
			});
		}

		function showResults(items) {
			if (!resultBox) {
				return;
			}
			resultBox.innerHTML = '';
			(items || []).forEach(function (item) {
				var p = document.createElement('p');
				p.className = item.success ? 'is-ok' : 'is-err';
				p.textContent = item.name + ': ' + item.message;
				resultBox.appendChild(p);
			});
		}

		function setAllDisabled(disabled) {
			$all('button', box).forEach(function (btn) {
				btn.disabled = disabled;
			});
		}

		$all('.rsn-send-one', box).forEach(function (btn) {
			btn.addEventListener('click', function () {
				if (!postId || btn.disabled) {
					return;
				}
				var platform = btn.getAttribute('data-platform');
				setAllDisabled(true);
				setBusy(btn, true, i18n.sending || '…');

				ajax('resanyar_manual_send', { post_id: postId, platform: platform })
					.then(function (result) {
						if (result && result.success) {
							showResults(result.data.results);
							refreshStatus(result.data.status);
						} else {
							showResults([{ success: false, name: platform, message: errorMessage(result) }]);
						}
					})
					.catch(function (err) {
						showResults([{ success: false, name: platform, message: err.message }]);
					})
					.then(function () {
						setBusy(btn, false);
						setAllDisabled(false);
					});
			});
		});

		if (allBtn) {
			allBtn.addEventListener('click', function () {
				if (!postId || allBtn.disabled) {
					return;
				}
				setAllDisabled(true);
				setBusy(allBtn, true, i18n.sending || '…');

				ajax('resanyar_manual_send', { post_id: postId, platform: 'all' })
					.then(function (result) {
						if (result && result.success) {
							showResults(result.data.results);
							refreshStatus(result.data.status);
						} else {
							showResults([{ success: false, name: '', message: errorMessage(result) }]);
						}
					})
					.catch(function (err) {
						showResults([{ success: false, name: '', message: err.message }]);
					})
					.then(function () {
						setBusy(allBtn, false);
						setAllDisabled(false);
					});
			});
		}
	}

	/* ---------------------------------------------------------------
	 * Checkboxes & radios
	 * ------------------------------------------------------------- */
	function initChecks() {
		function sync(input) {
			var label = input.closest('.rsn-check');
			if (label) {
				label.classList.toggle('is-checked', input.checked);
			}
		}

		$all('.rsn-check input[type="checkbox"], .rsn-check input[type="radio"]').forEach(function (input) {
			sync(input);
			input.addEventListener('change', function () {
				if (input.type === 'radio' && input.name) {
					$all('input[type="radio"][name="' + input.name.replace(/"/g, '\\"') + '"]').forEach(sync);
				} else {
					sync(input);
				}
			});
		});
	}

	/* ---------------------------------------------------------------
	 * Platform settings
	 * ------------------------------------------------------------- */
	function initPlatforms() {
		$all('.rsn-platform').forEach(function (card) {
			var toggle = $('.rsn-switch input', card);
			var label = $('[data-state-label]', card);
			if (toggle && label) {
				toggle.addEventListener('change', function () {
					card.classList.toggle('is-enabled', toggle.checked);
					label.textContent = toggle.checked ? 'فعال' : 'غیرفعال';
				});
			}
		});

		$all('[data-toggle-secret]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var input = document.getElementById('rsn-' + btn.getAttribute('data-toggle-secret') + '-token');
				if (input) {
					input.type = input.type === 'password' ? 'text' : 'password';
				}
			});
		});
	}

	/* ---------------------------------------------------------------
	 * Template editor & preview
	 * ------------------------------------------------------------- */
	function initTemplate() {
		var form = $('#rsn-template-form');
		if (!form) {
			return;
		}

		var textarea = $('#rsn-template');
		var previewCaption = $('[data-preview-caption]');
		var previewImage = $('[data-preview-image]');
		var previewLength = $('#rsn-preview-length');
		var previewPostInput = $('[data-preview-post]');
		var searchInput = $('[data-preview-search]');
		var searchResults = $('[data-preview-results]');
		var previewBtn = $('[data-preview-run]');
		var boldInput = $('[data-bold-title]', form);

		// Per-site-type templates.
		var stores = {};
		$all('[data-template-store]', form).forEach(function (input) {
			stores[input.getAttribute('data-template-store')] = input;
		});

		var siteTypes = data.siteTypes || {};
		var currentType = data.siteType || '';
		if (!siteTypes[currentType]) {
			var typeKeys = Object.keys(siteTypes);
			currentType = typeKeys.length ? typeKeys[0] : '';
		}

		var typeLabel = $('[data-template-type-label]', form);
		var statePill = $('[data-template-state]', form);
		var resetBtn = $('[data-template-reset]', form);

		function defaultFor(type) {
			return siteTypes[type] && siteTypes[type].default ? siteTypes[type].default : '';
		}

		function storeCurrent() {
			if (textarea && stores[currentType]) {
				stores[currentType].value = textarea.value;
			}
		}

		function syncTextareaField() {
			if (textarea) {
				textarea.name = 'resanyar[templates][' + currentType + ']';
			}
			// Keep all hidden stores enabled so edits made on another site type
			// are still submitted when switching types before saving.
			Object.keys(stores).forEach(function (type) {
				stores[type].disabled = false;
			});
		}

		function refreshTypeUi() {
			var label = (siteTypes[currentType] && siteTypes[currentType].label) || '';
			if (typeLabel) {
				typeLabel.textContent = label;
			}
			$all('[data-label-group]', form).forEach(function (group) {
				group.hidden = group.getAttribute('data-label-group') !== currentType;
			});
			var labelType = $('[data-label-type-label]', form);
			if (labelType) {
				labelType.textContent = label;
			}
			if (statePill && textarea) {
				var isDefault = textarea.value.trim() === defaultFor(currentType).trim();
				statePill.textContent = isDefault
					? (i18n.defaultTemplate || 'قالب پیش‌فرض')
					: (i18n.customTemplate || 'قالب سفارشی');
				statePill.classList.toggle('rsn-pill--off', isDefault);
				statePill.classList.toggle('rsn-pill--ok', !isDefault);
			}
		}

		function selectType(type) {
			if (!type || type === currentType || !siteTypes[type]) {
				return;
			}
			storeCurrent();
			currentType = type;
			var next = stores[type] ? stores[type].value : '';
			if (!next || !next.trim()) {
				next = defaultFor(type);
			}
			if (textarea) {
				textarea.value = next;
			}
			syncTextareaField();
			refreshTypeUi();
			if (previewPostInput && previewPostInput.value) {
				runPreview();
			}
		}

		$all('[data-site-type-input]', form).forEach(function (radio) {
			radio.addEventListener('change', function () {
				if (radio.checked) {
					selectType(radio.value);
				}
			});
		});

		if (textarea) {
			textarea.addEventListener('input', function () {
				storeCurrent();
				refreshTypeUi();
			});
		}

		if (resetBtn && textarea) {
			resetBtn.addEventListener('click', function () {
				textarea.value = defaultFor(currentType);
				storeCurrent();
				refreshTypeUi();
				textarea.focus();
			});
		}

		if (form) {
			form.addEventListener('submit', function () {
				storeCurrent();
				if (textarea) {
					// The synced hidden input is the single source submitted for the active type.
					textarea.removeAttribute('name');
				}
			});
		}
		syncTextareaField();
		refreshTypeUi();

		// Show / hide meta key input based on selected source.
		function syncMetaRows() {
			$all('[data-source-select]').forEach(function (select) {
				var field = select.getAttribute('data-source-select');
				var row = $('[data-meta-row="' + field + '"]', form);
				if (row) {
					row.classList.toggle('is-hidden', select.value !== 'meta');
				}
			});
		}

		$all('[data-source-select]', form).forEach(function (select) {
			select.addEventListener('change', syncMetaRows);
		});
		syncMetaRows();

		// Insert placeholder at cursor.
		$all('[data-insert-placeholder]', form).forEach(function (chip) {
			chip.addEventListener('click', function () {
				if (!textarea) {
					return;
				}
				var token = chip.getAttribute('data-insert-placeholder');
				var start = textarea.selectionStart;
				var end = textarea.selectionEnd;
				var value = textarea.value;
				textarea.value = value.slice(0, start) + token + value.slice(end);
				textarea.selectionStart = textarea.selectionEnd = start + token.length;
				textarea.focus();
				textarea.dispatchEvent(new Event('input', { bubbles: true }));
			});
		});

		function collectEmoji() {
			var map = {};
			$all('[data-emoji-input]', form).forEach(function (input) {
				map[input.getAttribute('data-emoji-input')] = input.value.trim();
			});
			return map;
		}

		function collectLabels() {
			var map = {};
			var group = $('[data-label-group="' + currentType + '"]', form);
			if (!group) {
				return map;
			}
			$all('[data-label-input]', group).forEach(function (input) {
				map[input.getAttribute('data-label-input')] = input.value.trim();
			});
			return map;
		}

		$all('[data-emoji-input]', form).forEach(function (input) {
			input.addEventListener('change', function () {
				if (previewPostInput && previewPostInput.value) {
					runPreview();
				}
			});
		});

		if (boldInput) {
			boldInput.addEventListener('change', function () {
				if (previewPostInput && previewPostInput.value) {
					runPreview();
				}
			});
		}

		form.addEventListener('change', function (event) {
			if (event.target && event.target.hasAttribute && event.target.hasAttribute('data-label-input')) {
				if (previewPostInput && previewPostInput.value) {
					runPreview();
				}
			}
		});

		// Post search helper.
		function bindSearch(input, resultsEl, onSelect) {
			if (!input || !resultsEl) {
				return;
			}
			var timer = null;

			function render(items) {
				resultsEl.innerHTML = '';
				if (!items.length) {
					var empty = document.createElement('li');
					empty.className = 'rsn-search__empty';
					empty.textContent = i18n.noResults || '';
					resultsEl.appendChild(empty);
					resultsEl.hidden = false;
					return;
				}
				items.forEach(function (item) {
					var li = document.createElement('li');
					var strong = document.createElement('strong');
					strong.textContent = item.title || '#' + item.id;
					var small = document.createElement('small');
					small.textContent = item.date || '';
					li.appendChild(strong);
					li.appendChild(small);
					li.addEventListener('click', function () {
						onSelect(item);
						resultsEl.hidden = true;
						input.value = item.title || '#' + item.id;
					});
					resultsEl.appendChild(li);
				});
				resultsEl.hidden = false;
			}

			input.addEventListener('input', function () {
				clearTimeout(timer);
				var term = input.value.trim();
				if (term.length < 2) {
					resultsEl.hidden = true;
					return;
				}
				timer = setTimeout(function () {
					ajax('resanyar_search_posts', { s: term })
						.then(function (result) {
							if (result && result.success) {
								render(result.data.items || []);
							}
						})
						.catch(function () {});
				}, 300);
			});

			document.addEventListener('click', function (event) {
				if (!resultsEl.contains(event.target) && event.target !== input) {
					resultsEl.hidden = true;
				}
			});
		}

		function runPreview() {
			if (!previewPostInput || !previewPostInput.value) {
				return;
			}
			setBusy(previewBtn, true, i18n.working || '…');
			ajax('resanyar_preview', {
				post_id: previewPostInput.value,
				template: textarea ? textarea.value : '',
				site_type: currentType,
				labels: JSON.stringify(collectLabels()),
				bold_title: boldInput && boldInput.checked ? 1 : 0,
				emoji: JSON.stringify(collectEmoji())
			})
				.then(function (result) {
					if (!result || !result.success) {
						return;
					}
					var d = result.data;
					if (previewCaption) {
						if (d.caption_html) {
							previewCaption.innerHTML = d.caption_html;
						} else {
							previewCaption.textContent = d.caption || '';
						}
					}
					if (previewLength) {
						previewLength.textContent = 'طول پیام: ' + Number(d.length || 0).toLocaleString('fa-IR') + ' نویسه';
					}
					if (previewImage) {
						if (d.image_url) {
							previewImage.style.backgroundImage = 'url("' + String(d.image_url).replace(/"/g, '\\"') + '")';
							previewImage.hidden = false;
						} else {
							previewImage.hidden = true;
							previewImage.style.backgroundImage = '';
						}
					}
				})
				.catch(function () {})
				.then(function () {
					setBusy(previewBtn, false);
				});
		}

		bindSearch(searchInput, searchResults, function (item) {
			if (previewPostInput) {
				previewPostInput.value = item.id;
			}
			runPreview();
		});

		if (previewBtn) {
			previewBtn.addEventListener('click', function () {
				if (previewPostInput && previewPostInput.value) {
					runPreview();
				}
			});
		}
	}

	/* ---------------------------------------------------------------
	 * Test send
	 * ------------------------------------------------------------- */
	function initTest() {
		var searchInput = $('[data-test-search]');
		var page = searchInput ? searchInput.closest('.rsn-page') : null;
		if (!page) {
			return;
		}

		var postInput = $('[data-test-post]', page);
		var selectedLabel = $('[data-test-selected-post]', page);
		var searchResults = $('[data-test-results]', page);
		var sendBtn = $('[data-test-send]', page);
		var spinner = $('[data-test-spinner]', page);
		var outputCard = $('[data-test-results-card]', page);
		var output = $('[data-test-output]', page);
		var idInput = $('[data-test-id]', page);
		var lookupBtn = $('[data-test-lookup]', page);
		var idStatus = $('[data-test-id-status]', page);
		var timer = null;

		function labelFor(platform) {
			var input = $('.rsn-test-platform[value="' + platform + '"]');
			if (!input) {
				return platform;
			}
			var card = input.closest('.rsn-check--card');
			var strong = card ? $('strong', card) : null;
			return strong ? strong.textContent : platform;
		}

		function selectPost(item) {
			var title = item.title || '#' + item.id;
			if (postInput) {
				postInput.value = item.id;
			}
			if (searchInput) {
				searchInput.value = title;
			}
			searchResults.hidden = true;
			if (selectedLabel) {
				var extra = item.date ? ' (' + item.date + ')' : '';
				selectedLabel.textContent = (i18n.lookupFound || 'مطلب انتخاب شد:') + ' ' + title + extra;
				selectedLabel.hidden = false;
			}
		}

		function renderResults(items) {
			searchResults.innerHTML = '';
			if (!items.length) {
				var li = document.createElement('li');
				li.className = 'rsn-search__empty';
				li.textContent = i18n.noResults || '';
				searchResults.appendChild(li);
				searchResults.hidden = false;
				return;
			}
			items.forEach(function (item) {
				var li = document.createElement('li');
				var strong = document.createElement('strong');
				strong.textContent = item.title || '#' + item.id;
				var small = document.createElement('small');
				small.textContent = item.date || '';
				li.appendChild(strong);
				li.appendChild(small);
				li.addEventListener('click', function () {
					selectPost(item);
				});
				searchResults.appendChild(li);
			});
			searchResults.hidden = false;
		}

		searchInput.addEventListener('input', function () {
			clearTimeout(timer);
			var term = searchInput.value.trim();
			if (term.length < 2) {
				searchResults.hidden = true;
				return;
			}
			timer = setTimeout(function () {
				ajax('resanyar_search_posts', { s: term })
					.then(function (result) {
						if (result && result.success) {
							renderResults(result.data.items || []);
						}
					})
					.catch(function () {});
			}, 300);
		});

		document.addEventListener('click', function (event) {
			if (searchResults && !searchResults.contains(event.target) && event.target !== searchInput) {
				searchResults.hidden = true;
			}
		});

		function setIdStatus(text, isError) {
			if (!idStatus) {
				return;
			}
			if (!text) {
				idStatus.hidden = true;
				idStatus.textContent = '';
				return;
			}
			idStatus.textContent = text;
			idStatus.classList.toggle('is-error', !!isError);
			idStatus.hidden = false;
		}

		function lookupById() {
			if (!idInput || !lookupBtn) {
				return;
			}
			var id = idInput.value.replace(/[^0-9]/g, '');
			idInput.value = id;
			if (!id) {
				setIdStatus(i18n.lookupEmpty || 'شناسهٔ عددی مطلب را وارد کنید.', true);
				idInput.focus();
				return;
			}
			setIdStatus(i18n.lookupLoading || 'در حال آوردن مطلب…', false);
			setBusy(lookupBtn, true, i18n.lookupLoading || '…');
			ajax('resanyar_lookup_post', { post_id: id })
				.then(function (result) {
					if (result && result.success) {
						setIdStatus('', false);
						selectPost(result.data);
					} else {
						setIdStatus(errorMessage(result), true);
					}
				})
				.catch(function (err) {
					setIdStatus(err.message, true);
				})
				.then(function () {
					setBusy(lookupBtn, false);
				});
		}

		if (lookupBtn) {
			lookupBtn.addEventListener('click', lookupById);
		}
		if (idInput) {
			idInput.addEventListener('keydown', function (event) {
				if (event.key === 'Enter') {
					event.preventDefault();
					lookupById();
				}
			});
		}

		function renderOutput(rows) {
			output.innerHTML = '';
			rows.forEach(function (row) {
				var div = document.createElement('div');
				div.className = 'rsn-result ' + (row.success ? 'rsn-result--ok' : 'rsn-result--err');
				var body = document.createElement('div');
				body.className = 'rsn-result__body';
				var strong = document.createElement('strong');
				strong.textContent = row.name || '';
				var span = document.createElement('span');
				span.textContent = row.success ? (row.message || '') : (row.error || row.message || '');
				body.appendChild(strong);
				body.appendChild(span);
				div.appendChild(body);
				output.appendChild(div);
			});
			if (outputCard) {
				outputCard.hidden = false;
			}
		}

		var sending = false;
		if (sendBtn) {
			sendBtn.addEventListener('click', function () {
				if (sending) {
					return;
				}
				var postId = postInput ? postInput.value : '';
				var platforms = $all('.rsn-test-platform:checked').map(function (el) {
					return el.value;
				});

				if (!postId) {
					renderOutput([{ success: false, name: 'انتخاب مطلب', error: i18n.selectPost || '' }]);
					return;
				}
				if (!platforms.length) {
					renderOutput([{ success: false, name: 'انتخاب پلتفرم', error: 'دست‌کم یک پلتفرم را انتخاب کنید.' }]);
					return;
				}

				sending = true;
				setBusy(sendBtn, true, i18n.sending || '…');
				if (spinner) {
					spinner.hidden = false;
				}

				var rows = [];
				var chain = Promise.resolve();

				platforms.forEach(function (platform) {
					chain = chain.then(function () {
						return ajax('resanyar_test_send', { post_id: postId, platform: platform })
							.then(function (result) {
								if (result && result.success) {
									rows.push({
										success: true,
										name: labelFor(platform),
										message: result.data.message || ''
									});
								} else {
									rows.push({
										success: false,
										name: labelFor(platform),
										error: errorMessage(result)
									});
								}
							})
							.catch(function (err) {
								rows.push({ success: false, name: labelFor(platform), error: err.message });
							});
					});
				});

				chain.then(function () {
					renderOutput(rows);
					sending = false;
					setBusy(sendBtn, false);
					if (spinner) {
						spinner.hidden = true;
					}
				});
			});
		}

		/* Connection tests (getMe) */
		var connectionCard = $('[data-connection-card]', page);
		var connectionOutput = $('[data-connection-output]', page);
		var connectionBusy = false;

		function renderConnection(rows) {
			if (!connectionOutput) {
				return;
			}
			var placeholder = $('[data-connection-placeholder]', page);
			if (placeholder) {
				placeholder.hidden = true;
			}
			connectionOutput.innerHTML = '';
			rows.forEach(function (row) {
				var div = document.createElement('div');
				div.className = 'rsn-result ' + (row.success ? 'rsn-result--ok' : 'rsn-result--err');
				var body = document.createElement('div');
				body.className = 'rsn-result__body';
				var strong = document.createElement('strong');
				strong.textContent = row.name || labelFor(row.platform);
				var span = document.createElement('span');
				span.textContent = row.success
					? (row.message || i18n.connectionOk || 'اتصال برقرار است.')
					: (row.error || row.message || i18n.connectionFail || 'اتصال برقرار نشد.');
				body.appendChild(strong);
				body.appendChild(span);
				div.appendChild(body);
				connectionOutput.appendChild(div);
			});
			connectionOutput.hidden = false;
		}

		function runConnectionTest(platform, clickedBtn) {
			if (!platform || connectionBusy) {
				return;
			}
			connectionBusy = true;
			var buttons = connectionCard ? $all('[data-connection-test]', connectionCard) : [];
			buttons.forEach(function (btn) {
				btn.disabled = true;
			});
			setBusy(clickedBtn, true, i18n.testing || '…');

			ajax('resanyar_test_connection', { platform: platform })
				.then(function (result) {
					if (result && result.success) {
						renderConnection(result.data.results || []);
					} else {
						var name = platform === 'all' ? 'تست اتصال' : labelFor(platform);
						renderConnection([{ success: false, platform: platform, name: name, error: errorMessage(result) }]);
					}
				})
				.catch(function (err) {
					var name = platform === 'all' ? 'تست اتصال' : labelFor(platform);
					renderConnection([{ success: false, platform: platform, name: name, error: err.message }]);
				})
				.then(function () {
					connectionBusy = false;
					setBusy(clickedBtn, false);
					buttons.forEach(function (btn) {
						btn.disabled = false;
					});
				});
		}

		if (connectionCard) {
			$all('[data-connection-test]', connectionCard).forEach(function (btn) {
				btn.addEventListener('click', function () {
					runConnectionTest(btn.getAttribute('data-connection-test'), btn);
				});
			});
		}
	}

	/* ---------------------------------------------------------------
	 * Multi-channel repeater
	 * ------------------------------------------------------------- */
	function initChannels() {
		$all('[data-channels]').forEach(function (box) {
			var rows = $('[data-channel-rows]', box);
			var tpl = $('template[data-channel-template]', box);
			var add = $('[data-add-channel]', box);
			var next = parseInt(box.getAttribute('data-channel-next'), 10) || 0;
			if (!rows) {
				return;
			}

			function bindRemove(btn) {
				btn.addEventListener('click', function () {
					var row = btn.closest('[data-channel-row]');
					if (!row) {
						return;
					}
					if ($all('[data-channel-row]', rows).length <= 1) {
						$all('input[type="text"]', row).forEach(function (input) {
							input.value = '';
						});
						return;
					}
					row.parentNode.removeChild(row);
				});
			}

			$all('[data-remove-channel]', rows).forEach(bindRemove);

			if (add && tpl) {
				add.addEventListener('click', function () {
					if ($all('[data-channel-row]', rows).length >= 20) {
						return;
					}
					var wrap = document.createElement('div');
					wrap.innerHTML = tpl.innerHTML.replace(/__i__/g, String(next)).trim();
					var row = wrap.firstElementChild;
					if (!row) {
						return;
					}
					next += 1;
					box.setAttribute('data-channel-next', String(next));
					rows.appendChild(row);
					$all('[data-remove-channel]', row).forEach(bindRemove);
					var first = $('input[type="text"]', row);
					if (first) {
						first.focus();
					}
				});
			}
		});
	}

	/* ---------------------------------------------------------------
	 * Bot page: webhook actions and tests
	 * ------------------------------------------------------------- */
	function initBot() {
		var output = $('[data-rsn-bot-output]');
		var buttons = $all('[data-rsn-bot-op]');
		if (!output || !buttons.length) {
			return;
		}
		var busy = false;

		function render(rows) {
			output.innerHTML = '';
			(rows || []).forEach(function (row) {
				var div = document.createElement('div');
				div.className = 'rsn-result ' + (row.success ? 'rsn-result--ok' : 'rsn-result--err');
				var body = document.createElement('div');
				body.className = 'rsn-result__body';
				var strong = document.createElement('strong');
				strong.textContent = row.name || '';
				var span = document.createElement('span');
				span.textContent = row.message || '';
				body.appendChild(strong);
				body.appendChild(span);
				div.appendChild(body);
				output.appendChild(div);
			});
			output.hidden = false;
		}

		buttons.forEach(function (btn) {
			btn.addEventListener('click', function () {
				if (busy) {
					return;
				}
				var op = btn.getAttribute('data-rsn-bot-op');
				if (!op) {
					return;
				}
				busy = true;
				buttons.forEach(function (b) {
					b.disabled = true;
				});
				setBusy(btn, true, i18n.working || '…');
				ajax('resanyar_bot_action', { op: op })
					.then(function (result) {
						if (result && result.success) {
							render(result.data && result.data.rows);
						} else {
							render([{ success: false, name: i18n.botActionFail || 'انجام این عملیات ممکن نشد.', message: errorMessage(result) }]);
						}
					})
					.catch(function (err) {
						render([{ success: false, name: i18n.botActionFail || 'انجام این عملیات ممکن نشد.', message: err.message }]);
					})
					.then(function () {
						busy = false;
						setBusy(btn, false);
						buttons.forEach(function (b) {
							b.disabled = false;
						});
					});
			});
		});
	}

	/* ---------------------------------------------------------------
	 * Copy buttons
	 * ------------------------------------------------------------- */
	function initCopy() {
		function fallbackCopy(text) {
			var area = document.createElement('textarea');
			area.value = text;
			area.setAttribute('readonly', 'readonly');
			area.style.position = 'fixed';
			area.style.opacity = '0';
			document.body.appendChild(area);
			area.select();
			try {
				document.execCommand('copy');
			} catch (err) {
				/* Ignore copy errors. */
			}
			document.body.removeChild(area);
		}

		$all('[data-rsn-copy]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var text = btn.getAttribute('data-rsn-copy') || '';
				if (!text) {
					return;
				}
				var label = btn.textContent;
				var done = function () {
					btn.textContent = i18n.copied || 'Copied';
					window.setTimeout(function () {
						btn.textContent = label;
					}, 1600);
				};
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(text).then(done).catch(function () {
						fallbackCopy(text);
						done();
					});
				} else {
					fallbackCopy(text);
					done();
				}
			});
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		initMetabox();
		initChecks();
		initPlatforms();
		initChannels();
		initCopy();
		initTemplate();
		initTest();
		initBot();
	});
})();
