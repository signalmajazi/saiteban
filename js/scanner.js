/*
 * سایت‌بان — اسکنر کد QR با دوربین
 *
 * چرا این فایل؟
 * دکمه «اسکن QR» در صفحه اتصال به تابع scanQR نیاز داشت ولی این تابع
 * هیچ‌جا تعریف نشده بود و کلیک روی دکمه خطای «scanQR is not defined»
 * می‌داد و پنجره اسکنر اصلاً باز نمی‌شد.
 *
 * حالا این اسکنر:
 *   - پیش‌نمایش زنده دوربین پشت گوشی را نشان می‌دهد،
 *   - کد QR را با jsQR (بدون وابستگی به BarcodeDetector که در WebView
 *     اندروید وجود ندارد) از قاب‌های ویدیو می‌خواند،
 *   - اگر دوربین در دسترس نبود یا اجازه داده نشد، از عکس گالری هم
 *     می‌تواند کد را بخواند،
 *   - اگر چراغ (فلش) دوربین پشتیبانی شود دکمه‌اش را نشان می‌دهد.
 */
(function (global) {
	'use strict';

	var activeScan = null;

	function stopStream(stream) {
		if (!stream) {
			return;
		}

		try {
			stream.getTracks().forEach(function (track) {
				try {
					track.stop();
				} catch (error) {
					/* نادیده */
				}
			});
		} catch (error) {
			/* نادیده */
		}
	}

	/**
	 * خواندن کد QR از یک عنصر ویدیو یا تصویر.
	 *
	 * @param {HTMLVideoElement|HTMLImageElement} source منبع تصویر.
	 * @param {HTMLCanvasElement}                 canvas بوم کمکی.
	 * @return {string} متن کد یا رشته خالی.
	 */
	function decodeSource(source, canvas) {
		var width = source.videoWidth || source.naturalWidth || source.width || 0;
		var height = source.videoHeight || source.naturalHeight || source.height || 0;

		if (!width || !height) {
			return '';
		}

		var decoder = global.jsQR;

		if (typeof decoder !== 'function') {
			return '';
		}

		// برای سرعت، تصویر بزرگ را کوچک می‌کنیم؛ کد QR در ۷۲۰ پیکسل هنوز خوانا است.
		var max = 720;
		var scale = Math.min(1, max / Math.max(width, height));
		var w = Math.max(1, Math.round(width * scale));
		var h = Math.max(1, Math.round(height * scale));

		canvas.width = w;
		canvas.height = h;

		var ctx = canvas.getContext('2d', { willReadFrequently: true });

		if (!ctx) {
			return '';
		}

		ctx.drawImage(source, 0, 0, w, h);

		var image;

		try {
			image = ctx.getImageData(0, 0, w, h);
		} catch (error) {
			return '';
		}

		try {
			var result = decoder(image.data, w, h, { inversionAttempts: 'attemptBoth' });

			if (result && result.data) {
				return String(result.data);
			}
		} catch (error) {
			/* قاب ناقص؛ قاب بعدی امتحان می‌شود. */
		}

		return '';
	}

	/**
	 * باز کردن پنجره اسکن کد QR.
	 *
	 * @param {Function} onResult با متن خوانده‌شده صدا زده می‌شود.
	 * @param {Object}   options  { title }
	 * @return {Object|null} کنترلر پنجره { close }.
	 */
	global.scanQR = function (onResult, options) {
		options = options || {};

		if (typeof global.UI === 'undefined' || typeof global.UI.sheet !== 'function') {
			if (typeof onResult === 'function') {
				global.alert('اسکنر در این نسخه در دسترس نیست.');
			}
			return null;
		}

		if (activeScan) {
			activeScan.close();
		}

		var closed = false;
		var stream = null;
		var rafId = 0;
		var lastScan = 0;
		var video = null;
		var canvas = document.createElement('canvas');
		var sheet = null;
		var torchTrack = null;
		var torchOn = false;

		function showMessage(text) {
			var box = sheet && sheet.element ? sheet.element.querySelector('#qr-msg') : null;

			if (!box) {
				return;
			}

			box.textContent = text;
			box.classList.remove('hidden');
		}

		function clearMessage() {
			var box = sheet && sheet.element ? sheet.element.querySelector('#qr-msg') : null;

			if (box) {
				box.classList.add('hidden');
				box.textContent = '';
			}
		}

		function setStatus(text) {
			var node = sheet && sheet.element ? sheet.element.querySelector('#qr-hint') : null;

			if (node && text) {
				node.textContent = text;
			}
		}

		function stop() {
			if (rafId) {
				cancelAnimationFrame(rafId);
				rafId = 0;
			}

			if (stream) {
				stopStream(stream);
				stream = null;
			}

			if (video) {
				// خالی‌کردن srcObject به‌همراه stop ترک‌ها دوربین را خاموش می‌کند.
				try {
					video.srcObject = null;
				} catch (error) {
					/* نادیده */
				}
			}
		}

		function finish(text) {
			if (closed) {
				return;
			}

			closed = true;
			stop();

			if (activeScan === controller) {
				activeScan = null;
			}

			if (sheet) {
				sheet.close();
			}

			var value = String(text || '').trim();

			if (value && typeof onResult === 'function') {
				onResult(value);
			}
		}

		function tick() {
			if (closed) {
				return;
			}

			rafId = requestAnimationFrame(tick);

			var now = Date.now();

			if (now - lastScan < 140) {
				return;
			}

			if (!video || video.readyState < 2 || !video.videoWidth) {
				return;
			}

			lastScan = now;

			var text = decodeSource(video, canvas);

			if (text) {
				finish(text);
			}
		}

		function setupTorch() {
			var button = sheet && sheet.element ? sheet.element.querySelector('#qr-torch') : null;

			if (!button || !stream) {
				return;
			}

			try {
				var track = stream.getVideoTracks ? stream.getVideoTracks()[0] : null;

				if (!track || typeof track.getCapabilities !== 'function') {
					return;
				}

				var caps = track.getCapabilities();

				if (!caps || !caps.torch) {
					return;
				}

				torchTrack = track;
				button.hidden = false;
				button.addEventListener('click', function () {
					torchOn = !torchOn;
					try {
						track.applyConstraints({ advanced: [{ torch: torchOn }] }).catch(function () {});
					} catch (error) {
						/* نادیده */
					}
					button.classList.toggle('active', torchOn);
				});
			} catch (error) {
				/* دوربین‌های قدیمی پشتیبانی ندارند. */
			}
		}

		function startCamera() {
			if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
				showMessage('این دستگاه دوربین را در دسترس صفحه قرار نمی‌دهد. از دکمه «انتخاب عکس» استفاده کنید یا لینک را دستی بچسبانید.');
				setStatus('می‌توانید عکسی از کد QR انتخاب کنید.');
				return;
			}

			setStatus('در حال روشن کردن دوربین…');

			var attempts = [
				{ audio: false, video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } } },
				{ audio: false, video: { facingMode: 'environment' } },
				{ audio: false, video: true }
			];

			function tryNext(index) {
				if (closed) {
					return;
				}

				if (index >= attempts.length) {
					showMessage('دسترسی به دوربین ممکن نشد. اگر اجازه دوربین را رد کرده‌اید از تنظیمات برنامه اجازه دهید، یا از «انتخاب عکس» استفاده کنید.');
					setStatus('می‌توانید عکسی از کد QR انتخاب کنید.');
					return;
				}

				navigator.mediaDevices.getUserMedia(attempts[index]).then(function (mediaStream) {
					if (closed) {
						stopStream(mediaStream);
						return;
					}

					stream = mediaStream;

					try {
						video.srcObject = mediaStream;
						video.setAttribute('playsinline', '');
						video.muted = true;
						var playing = video.play();
						if (playing && typeof playing.catch === 'function') {
							playing.catch(function () {});
						}
					} catch (error) {
						/* نادیده */
					}

					clearMessage();
					setStatus('کد QR را داخل کادر بگیرید؛ خودش تشخیص داده می‌شود.');
					setupTorch();
					tick();
				}).catch(function (error) {
					if (closed) {
						return;
					}

					var name = error && error.name ? error.name : '';

					// اگر کاربر اجازه نداده، تلاش دوباره فایده ندارد.
					if (name === 'NotAllowedError' || name === 'SecurityError' || name === 'PermissionDeniedError') {
						showMessage('اجازه دسترسی به دوربین داده نشد. از تنظیمات برنامه دوربین را مجاز کنید یا از «انتخاب عکس» استفاده کنید.');
						setStatus('می‌توانید عکسی از کد QR انتخاب کنید.');
						return;
					}

					if (name === 'NotFoundError' || name === 'DevicesNotFoundError' || name === 'OverconstrainedError') {
						tryNext(index + 1);
						return;
					}

					tryNext(index + 1);
				});
			}

			tryNext(0);
		}

		function decodeFile(file) {
			if (!file) {
				return;
			}

			var url = URL.createObjectURL(file);
			var image = new Image();

			image.onload = function () {
				var text = decodeSource(image, canvas);

				URL.revokeObjectURL(url);

				if (text) {
					finish(text);
				} else {
					showMessage('در این عکس کد QR پیدا نشد. عکس واضح‌تری انتخاب کنید.');
				}
			};

			image.onerror = function () {
				URL.revokeObjectURL(url);
				showMessage('خواندن این عکس ممکن نشد.');
			};

			image.src = url;
		}

		var controller = {
			close: function () {
				if (sheet) {
					sheet.close();
				}
			}
		};

		activeScan = controller;

		sheet = global.UI.sheet({
			title: options.title || 'اسکن کد QR',
			html:
				'<div class="qr-scanner">' +
				'<div class="qr-cam">' +
				'<video id="qr-video" playsinline muted autoplay></video>' +
				'<div class="qr-frame" aria-hidden="true"></div>' +
				'</div>' +
				'<div class="notice warn hidden" id="qr-msg" style="margin-top:10px"></div>' +
				'<p class="tiny muted" id="qr-hint" style="margin:10px 0;text-align:center">در حال آماده‌سازی…</p>' +
				'<div class="row" style="gap:8px">' +
				'<button type="button" class="btn btn-sm" id="qr-torch" hidden>چراغ</button>' +
				'<button type="button" class="btn btn-sm" id="qr-file-btn" style="flex:1">انتخاب عکس از گالری</button>' +
				'</div>' +
				'<input type="file" id="qr-file" accept="image/*" class="hidden" />' +
				'<p class="tiny muted" style="margin-top:10px">کد QR باید در پیشخوان سایت (سایت‌بان → اتصال اپ) ساخته شده باشد.</p>' +
				'</div>',
			onMount: function (root, close) {
				video = root.querySelector('#qr-video');
				var fileInput = root.querySelector('#qr-file');

				root.querySelector('#qr-file-btn').addEventListener('click', function () {
					fileInput.click();
				});

				fileInput.addEventListener('change', function () {
					var file = fileInput.files && fileInput.files[0];

					if (file) {
						decodeFile(file);
					}

					fileInput.value = '';
				});

				startCamera();

				return function () {
					closed = true;
					stop();

					if (activeScan === controller) {
						activeScan = null;
					}
				};
			},
			onClose: function () {
				closed = true;
				stop();
			}
		});

		return controller;
	};
})(window);
