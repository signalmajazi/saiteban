#!/usr/bin/env node
/**
 * آزمون دود رابط کاربری (بدون مرورگر).
 *
 * چرا؟
 * چون نمی‌شود مرورگر اجرا کرد، این اسکریپت همان HTML و JS واقعی اپ را در
 * jsdom بار می‌کند و مطمئن می‌شود:
 *   - صفحه خانه با «همه بخش‌ها» و دکمه پیشخوان وردپرس ساخته می‌شود،
 *   - صفحه دیدگاه‌ها بدون خطا رندر می‌شود،
 *   - انتخاب‌گر تصویر شاخص در ویرایشگر واقعاً باز می‌شود و تصویر را برمی‌گرداند.
 *
 * اجرا:  node tools/ui-smoke.js
 */

'use strict';

const fs = require('fs');
const path = require('path');
const { JSDOM, VirtualConsole } = require('jsdom');

const APP = path.join(__dirname, '..', 'plugin', 'saiteban', 'app');
const BASE = 'https://example.test';

const virtualConsole = new VirtualConsole();
const pageErrors = [];

virtualConsole.on('jsdomError', (error) => {
	pageErrors.push(error.message);
});
virtualConsole.on('error', (message) => {
	pageErrors.push(String(message));
});

const html = fs.readFileSync(path.join(APP, 'index.html'), 'utf8');
const dom = new JSDOM(html, {
	url: BASE + '/saiteban/index.html',
	runScripts: 'outside-only',
	pretendToBeVisual: true,
	virtualConsole
});

const { window } = dom;

/* ---------- بدل شبکه ---------- */

const media = [
	{ id: 11, title: 'پوستر ۱', url: BASE + '/a.jpg', thumb: BASE + '/a-300.jpg', kind: 'image', is_image: true, mime: 'image/jpeg', filesize: 1200 },
	{ id: 12, title: 'پوستر ۲', url: BASE + '/b.jpg', thumb: BASE + '/b-300.jpg', kind: 'image', is_image: true, mime: 'image/jpeg', filesize: 2400 },
	{ id: 13, title: 'تیزر', url: BASE + '/v.mp4', thumb: '', kind: 'video', is_video: true, mime: 'video/mp4', filesize: 9000000, duration: '01:20' }
];

const routes = {
	'/me': {
		site: { name: 'سایت نمونه', url: BASE, wp_version: '6.7', plugin_version: '2.5.0', base: BASE },
		device: { scope: 'admin', name: 'گوشی' },
		user: { name: 'مدیر', email: 'a@b.c', can: { admin: true } },
		modules: { content: 1, media: 1, comments: 1, health: 1, users: 1, plugins: 1, site: 1, resanyar: 1 },
		counts: { posts: 12, pages: 3, comments: 4, media: 8, users: 2, products: 0, drafts: 1, comments_pending: 2, post_types: [{ slug: 'movie', name: 'فیلم‌ها', count: 5 }, { slug: 'blog', name: 'وبلاگ', count: 0 }] },
		license: {},
		profile: { kind: 'video' }
	},
	'/dashboard': {
		session: {
			site: { name: 'سایت نمونه', url: BASE, wp_version: '6.7', plugin_version: '2.5.0' },
			device: { scope: 'admin' },
			user: { name: 'مدیر', can: { admin: true } },
			counts: { posts: 12, pages: 3, comments: 4, media: 8, users: 2, products: 0, post_types: [{ slug: 'movie', name: 'فیلم‌ها', count: 5 }, { slug: 'blog', name: 'وبلاگ', count: 0 }] },
			modules: { content: 1, media: 1, comments: 1, health: 1, users: 1, plugins: 1, site: 1 },
			license: {}
		},
		stats: { posts: 12, pages: 3, comments: 4, media: 8, users: 2, products: 0 },
		visits: null,
		woo: null,
		health: null,
		notifications: [],
		content: { recent: [] }
	},
	'/comments': {
		counts: { pending: 2, approved: 1, spam: 0 },
		items: [
			{
				id: 5,
				author: 'کاربر',
				avatar: BASE + '/av.png',
				date: '2026-12-01T10:00:00',
				post_title: 'یک نوشته با عنوان خیلی طولانی برای آزمون سرریز',
				content: 'دیدگاه کوتاه',
				status: 'pending'
			}
		]
	},
	'/media': { items: media, total: 3, pages: 1, page: 1, counts: { all: 3, image: 2, video: 1, audio: 0, document: 0, other: 0 } },
	'/types': {
		items: [
			{ slug: 'post', name: 'نوشته‌ها', count: 12 },
			{ slug: 'movie', name: 'فیلم‌ها', count: 5 },
			{ slug: 'page', name: 'برگه‌ها', count: 3 },
			{ slug: 'blog', name: 'وبلاگ', count: 2 }
		]
	},
	'/taxonomies': {
		items: [
			{ slug: 'category', label: 'دسته‌ها', singular: 'دسته', hierarchical: true, terms: [{ id: 1, name: 'خبر', slug: 'news', count: 3 }] },
			{ slug: 'genre', label: 'ژانرها', singular: 'ژانر', hierarchical: false, terms: [{ id: 7, name: 'اکشن', slug: 'action', count: 9 }] }
		]
	},
	'/posts': { items: [], total: 0, pages: 1, page: 1, status_counts: { any: 17, publish: 12, draft: 3, pending: 1, future: 1, private: 0, trash: 2 } },
	'/fields': { items: [] },
	'/page-options': { pages: [{ id: 20, title: 'درباره', parent: 0 }], templates: [{ value: 'full-width.php', label: 'تمام‌عرض' }] },
	'/site/settings': {
		title: 'سایت نمونه', tagline: 'تست', admin_email: 'a@b.c', url: BASE,
		timezone: 'Asia/Tehran', date_format: 'Y/m/d', language: 'fa_IR',
		permalink_structure: '/%postname%/', posts_per_page: 10,
		comments_open: true, users_can_register: false, default_role: 'subscriber',
		role_slugs: ['administrator', 'editor', 'subscriber'],
		roles: ['مدیر', 'ویرایشگر', 'مشترک'],
		can_edit: true, blog_public: 1, comment_order: 'asc'
	},
	'/menus': {
		can_edit: true,
		items: [{
			id: 3, name: 'منوی اصلی', slug: 'main', count: 2,
			items: [{ id: 10, title: 'خانه', url: BASE + '/', children: [] }]
		}],
		locations: [{ slug: 'primary', label: 'منوی اصلی قالب', menu_id: 3 }]
	},
	'/resanyar': {
		enabled_platforms: 1, total_platforms: 2, channels: 2,
		stats: { success: 5, error: 1 }, bot_enabled: true, bot_platform: 'telegram',
		platforms: [
			{ key: 'eitaa', name: 'ایتا', monogram: 'ای', enabled: true, channels: 2 },
			{ key: 'bale', name: 'بله', monogram: 'بل', enabled: false, channels: 0 }
		],
		recent: [{ id: 1, post_id: 5, post_title: 'خبر تازه', platform: 'eitaa', platform_name: 'ایتا', status: 'success', message: 'ارسال شد', time: '2026-12-19 10:00' }],
		logs: [{ time: 1, time_label: '2026-12-19 10:00', level: 'info', level_label: 'اطلاع', platform: 'eitaa', platform_name: 'ایتا', message: 'ارسال موفق' }]
	},
	'/resanyar/settings': {
		general: { post_types: ['post'], send_on_update: 0, footer_text: '', website_url: BASE, link_format: 'site_id', send_image: 1, bold_title: 1, max_description: 1200, debug_mode: 0, retry_enabled: 1, retry_max: 3, notify_errors: 1 },
		site_type: 'news', detected: 'news',
		templates: { news: '{title}\n\n{description}' },
		labels: { news: { title: 'عنوان' } },
		emoji: { title: '📰' },
		fields: { title: { source: 'auto', meta_key: '' }, description: { source: 'auto', meta_key: '' }, image: { source: 'auto', meta_key: '' } },
		platforms: [
			{ key: 'eitaa', name: 'ایتا', monogram: 'ای', hint: '', enabled: true, has_token: true, token_hint: 'abc123…', token_label: 'توکن ربات', chat_id: '-100', channels: [{ chat_id: '-100', label: 'کانال خبر' }], delay: 30, disable_ssl: false, is_webhook: false },
			{ key: 'webhook', name: 'وب‌هوک', monogram: 'WH', hint: '', enabled: false, has_token: false, token_hint: '', token_label: 'کلید امضای درخواست (HMAC-SHA256)', chat_id: '', channels: [], delay: 30, disable_ssl: false, is_webhook: true, url: '' }
		],
		bot: { enabled: true, platform: 'telegram', allowed_users: '111', allowed_chats: '', has_secret: true, webhook_url: BASE + '/?resanyar_bot=1&secret=••••', publish_enabled: true, publish_post_type: 'post', publish_taxonomy: '', publish_status: 'draft', publish_categories: 12, comments_enabled: false, comments_mode: 'buttons', comments_status: 'all', author: 0, commands: [], post_types: [{ slug: 'post', label: 'نوشته‌ها' }], taxonomies: [{ slug: 'category', label: 'دسته‌ها' }], authors: [{ id: 1, name: 'مدیر' }] },
		meta: {
			post_types: [{ slug: 'post', label: 'نوشته‌ها' }],
			taxonomies: [{ slug: 'category', label: 'دسته‌ها' }],
			site_types: [{ key: 'news', label: 'خبری', description: 'سایت خبری', default: '{title}' }],
			placeholders: [{ token: '{title}', label: 'عنوان' }, { token: '{description}', label: 'توضیحات' }],
			emoji_items: [{ key: 'title', label: 'عنوان', default: '📰' }],
			emoji_groups: [],
			label_items: [{ key: 'title', label: 'عنوان' }],
			label_suggestions: { news: { title: 'عنوان' } },
			bot_platforms: [{ key: 'telegram', label: 'تلگرام' }, { key: 'bale', label: 'بله' }],
			platform_names: { eitaa: 'ایتا', webhook: 'وب‌هوک' },
			version: '1.8.2', platform_keys: ['eitaa', 'telegram', 'bale', 'webhook']
		}
	},
	'/resanyar/stats': { items: [], total: 0, pages: 1, page: 1, totals: { success: 5, error: 1 }, summary: [], platforms: { eitaa: 'ایتا' } },
	'/resanyar/logs': { items: [], total: 0 },
	'/resanyar/posts': { items: [{ id: 5, title: 'خبر تازه', date: '2026-12-19' }] },
	'/woo/products': {
		items: [{
			id: 9, name: 'کتاب PDF', status: 'publish', featured: false, sku: 'BK-1', type: 'simple',
			price: 120000, regular_price: 120000, sale_price: null, stock: null, stock_status: 'instock',
			manage_stock: false, image: '', permalink: BASE + '/product/book', categories: ['کتاب'], tags: [],
			total_sales: 3, virtual: true, downloadable: true, can_edit: true, variations: 0
		}],
		total: 1, pages: 1, page: 1
	},
	'/woo/product-terms': {
		categories: [{ id: 3, name: 'کتاب', parent: 0, count: 1 }],
		tags: [{ id: 4, name: 'دانلودی', parent: 0, count: 1 }],
		shipping_classes: [{ id: 8, name: 'پستی', parent: 0, count: 0 }],
		statuses: [{ slug: 'publish', label: 'منتشرشده' }, { slug: 'draft', label: 'پیش‌نویس' }]
	},
	'/woo/products/9': {
		id: 9, name: 'کتاب PDF', status: 'publish', featured: false, sku: 'BK-1', type: 'simple', type_label: 'ساده',
		price: 120000, regular_price: 120000, sale_price: null, stock: null, stock_status: 'instock',
		image: '', image_id: 0, gallery: [], permalink: BASE + '/product/book', categories: ['کتاب'],
		category_list: [{ id: 3, name: 'کتاب', slug: 'book' }], tags: ['دانلودی'], total_sales: 3,
		virtual: true, downloadable: true, can_edit: true, variations: 0
	},
	'/widgets': {
		can_edit: true,
		types: [{ slug: 'text', label: 'متن / HTML' }, { slug: 'search', label: 'جست‌وجو' }],
		sidebars: [{ id: 'sidebar-1', name: 'ستون کنار', description: '', items: [{ id: 'search-2', name: 'جست‌وجو', type: 'search', empty: false }] }],
		inactive: []
	}
};

function payloadFor(url) {
	const raw = String(url);
	const query = new URLSearchParams(raw.indexOf('?') > -1 ? raw.slice(raw.indexOf('?') + 1) : '');
	// مسیر ممکن است در sb_route باشد (حالت پارامتر) یا در path.
	const clean = raw.replace(/^https?:\/\/[^/]+/, '').split('?')[0];
	const marker = '/saiteban/v1';
	const index = clean.indexOf(marker);
	let route = index === -1 ? clean : clean.slice(index + marker.length);

	if (route === '/' && query.get('sb_route')) {
		route = '/' + String(query.get('sb_route')).replace(/^\/+/, '');
	}

	if (route === '/media' && query.get('mime')) {
		const mime = query.get('mime');
		return Object.assign({}, routes['/media'], {
			items: media.filter((item) => item.kind === mime),
			total: media.filter((item) => item.kind === mime).length
		});
	}

	if (route === '/users') {
		const page = Math.max(1, parseInt(query.get('page') || '1', 10) || 1);
		const perPage = Math.max(1, parseInt(query.get('per_page') || '25', 10) || 25);
		const all = [{
			id: 1, login: 'admin', name: 'مدیر اصلی', email: 'admin@example.test',
			role: 'administrator', role_label: 'مدیر', roles: ['administrator'],
			avatar: BASE + '/a.png', registered: '2025-01-01T00:00:00', posts: 3,
			is_self: true, is_admin: true, phone: '09120000000', can_edit: true
		}];

		for (let i = 2; i <= 130; i++) {
			all.push({
				id: i, login: 'user' + i, name: 'کاربر ' + i, email: 'user' + i + '@example.test',
				role: 'subscriber', role_label: 'مشترک', roles: ['subscriber'],
				avatar: BASE + '/u.png', registered: '2025-06-01T00:00:00', posts: 0,
				is_self: false, is_admin: false, phone: '', can_edit: true
			});
		}

		return {
			items: all.slice((page - 1) * perPage, page * perPage),
			total: all.length,
			pages: Math.ceil(all.length / perPage),
			roles: [{ slug: 'administrator', label: 'مدیر' }, { slug: 'subscriber', label: 'مشترک' }],
			page,
			per_page: perPage
		};
	}

	if (route === '/posts' && (query.get('type') === 'page' || query.get('type') === 'blog')) {
		const status = query.get('status') === 'trash' ? 'trash' : 'publish';
		const isPage = query.get('type') === 'page';

		return {
			items: [
				{ id: 31, title: isPage ? 'برگه نمونه' : 'نوشتهٔ وبلاگ', status, excerpt: 'خلاصه', featured: '', modified: '2026-12-19T10:00:00' },
				{ id: 32, title: (isPage ? 'برگه ' : 'نوشتهٔ ') + 'دوم', status: 'publish', excerpt: '', featured: '', modified: '2026-12-18T10:00:00' }
			],
			total: 2,
			pages: 1,
			page: 1,
			status_counts: { any: 2, publish: 2, draft: 0, pending: 0, future: 0, trash: status === 'trash' ? 2 : 0 }
		};
	}

	if (/^\/woo\/products\/\d+\/(update|price|stock)$/.test(route)) {
		return routes['/woo/products/9'];
	}

	if (routes[route]) {
		return routes[route];
	}

	if (/^\/resanyar\/posts\/\d+$/.test(route)) {
		return {
			id: 5, title: 'خبر تازه', date: '2026-12-19', status: 'publish', is_published: true, supports: true,
			platforms: [
				{ key: 'eitaa', name: 'ایتا', monogram: 'ای', enabled: true, active: true, state: 'sent', label: 'ارسال شده', note: 'دیروز' },
				{ key: 'bale', name: 'بله', monogram: 'بل', enabled: false, active: false, state: 'disabled', label: 'غیرفعال', note: '' }
			],
			can_send: true, schedule_at: '', schedule_ts: 0
		};
	}

	if (/^\/posts\/\d+$/.test(route)) {
		return {
			id: 0,
			type: 'movie',
			status: 'draft',
			title: 'یک فیلم',
			content: '<p>پاراگراف اول با <strong>تأکید</strong>.</p><h2>تیتر بخش</h2><p>پاراگراف دوم.</p>',
			excerpt: '',
			featured_id: 0,
			featured: '',
			categories: [],
			tags: [],
			taxonomies: {},
			field_schema: [],
			fields: {}
		};
	}

	return { ok: true, items: [] };
}

window.__requests = [];
window.__requestsMeta = [];

window.fetch = function (url, options) {
	window.__requests.push(String(url));
	window.__requestsMeta.push({
		url: String(url),
		method: (options && options.method) || 'GET',
		body: options && options.body ? String(options.body) : ''
	});
	const text = JSON.stringify(payloadFor(String(url)));

	return Promise.resolve({
		ok: true,
		status: 200,
		headers: { get: () => 'application/json' },
		text: () => Promise.resolve(text),
		json: () => Promise.resolve(JSON.parse(text))
	});
};

// jsdom اخیر crypto.subtle دارد؛ اگر نداشت تنها چیزی که لازم است نانس است.
if (!window.crypto || !window.crypto.getRandomValues) {
	Object.defineProperty(window, 'crypto', {
		configurable: true,
		value: { getRandomValues: (buffer) => buffer }
	});
}

window.matchMedia = window.matchMedia || function () {
	return { matches: false, addEventListener() {}, removeEventListener() {}, addListener() {}, removeListener() {} };
};

window.scrollTo = () => {};

/* ---------- بارگذاری اسکریپت‌های واقعی اپ ---------- */

const scripts = [
	'icons.js', 'store.js', 'ui.js', 'image-editor.js', 'api.js', 'qr.js', 'jsqr.js', 'scanner.js', 'lock.js', 'app.js',
	'views-sale.js', 'views-store.js', 'editor.js', 'views-content.js', 'views-system.js', 'views-site.js', 'views-resanyar.js'
];

window.localStorage.setItem('sb.store.v2', JSON.stringify({
	v: 2,
	activeId: 'site-1',
	sites: [{
		id: 'site-1',
		base: BASE,
		router: 'pretty',
		auth: 'header',
		name: 'سایت نمونه',
		deviceId: 'dev',
		secret: 'sec',
		scope: 'admin',
		addedAt: Date.now(),
		lastUsed: Date.now()
	}],
	lock: { type: 'none', salt: '', hash: '', iter: 0, credId: '', timeout: 60 }
}));

for (const file of scripts) {
	try {
		window.eval(fs.readFileSync(path.join(APP, 'js', file), 'utf8'));
	} catch (error) {
		console.error('خطا در بارگذاری ' + file + ': ' + error.message);
		process.exit(1);
	}
}

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

async function go(hash) {
	window.location.hash = hash;
	await wait(900);
}

const problems = [];

function check(label, condition) {
	if (condition) {
		console.log('  ✓ ' + label);
	} else {
		console.log('  ✗ ' + label);
		problems.push(label);
	}
}

(async () => {
	window.document.dispatchEvent(new window.Event('DOMContentLoaded'));
	await wait(700);

	const doc = window.document;
	const app = doc.getElementById('app');

	console.log('صفحه خانه:');
	app.querySelector('[data-nav="dashboard"]');
	check('دکمه پیشخوان وردپرس هست', !!app.querySelector('[data-open-admin]'));
	check('همه بخش‌ها نمایش داده می‌شود', app.querySelectorAll('.section-grid .section-tile').length >= 9);
	check('کارت آمار ساخته شد', app.querySelectorAll('.stat-card').length >= 4);

	console.log('صفحه دیدگاه‌ها:');
	await go('#/comments');
	check('کارت دیدگاه ساخته شد', !!app.querySelector('.card .avatar'));
	check('دکمه‌های اقدام دیدگاه هست', app.querySelectorAll('[data-approve]').length === 1);

	console.log('ویرایشگر و تصویر شاخص:');
	await go('#/content/new');
	const pick = app.querySelector('#pick-featured');
	check('دکمه «از رسانه» هست', !!pick);

	if (pick) {
		pick.dispatchEvent(new window.Event('click', { bubbles: true }));
		await wait(300);

		const sheet = doc.querySelector('#sheet-host .sheet');
		check('پنجره انتخاب تصویر باز شد', !!sheet);
		check('تصاویر کتابخانه نشان داده شد', (doc.querySelectorAll('#sheet-host [data-pick]').length === 2));

		const first = doc.querySelector('#sheet-host [data-pick]');
		if (first) {
			first.dispatchEvent(new window.Event('click', { bubbles: true }));
			await wait(200);

			const preview = app.querySelector('#featured-box img');
			check('تصویر کامل انتخابی در پیش‌نمایش نشست', !!preview && /(^|\/)a\.jpg$/.test(preview.getAttribute('src')));
			check('دکمه حذف تصویر فعال شد', !app.querySelector('#clear-featured').classList.contains('hidden'));
		}
	}

	console.log('دکمه برگشت و جای جست‌وجو:');
	var imageBtn = app.querySelector('[data-insert="image"]');
	if (imageBtn) {
		imageBtn.dispatchEvent(new window.Event('click', { bubbles: true }));
		await wait(250);
		check('پنجره تصویر باز شد', !!doc.querySelector('#sheet-host .sheet-backdrop'));
		check('برگشت اول پنجره را می‌بندد', window.__sbHardwareBack() === '1');
		await wait(150);
		check('پنجره بعد از برگشت بسته شد', !doc.querySelector('#sheet-host .sheet-backdrop'));
		check('برگشت دوم مسیر را عوض می‌کند', window.__sbHardwareBack() === '0');
	}

	var taxMore = app.querySelector('[data-tax-more]');
	if (taxMore) {
		taxMore.dispatchEvent(new window.Event('click', { bubbles: true }));
		await wait(200);
		var card = app.querySelector('[data-tax-card="category"]');
		var searchBox = card ? card.querySelector('[data-tax-filter]') : null;
		var shortChips = card ? card.querySelector('[data-tax-chips]') : null;
		check('جست‌وجو بالای فهرست است', !!searchBox && card.firstElementChild.nextElementSibling === searchBox.parentNode);
		check('فهرست کوتاه هنگام باز شدن پنهان می‌شود', !!shortChips && shortChips.classList.contains('hidden'));
	}

	console.log('متن نوشته و حالت HTML:');
	await go('#/content');
	await go('#/content/5');
	var bodyBox = app.querySelector('#post-content');
	check('متن نوشته در ویرایشگر غنی است', !!bodyBox && bodyBox.getAttribute('contenteditable') === 'true');
	check('متن خوانا نمایش داده می‌شود نه کد', !!bodyBox && bodyBox.textContent.indexOf('پاراگراف اول') > -1);
	check('دکمه کد HTML هست', !!app.querySelector('#toggle-html'));

	if (app.querySelector('#toggle-html')) {
		app.querySelector('#toggle-html').dispatchEvent(new window.Event('click', { bubbles: true }));
		await wait(120);
		var source = app.querySelector('#post-source');
		check('در حالت HTML کد خام دیده می‌شود', !!source && source.value.indexOf('<p>') > -1);

		app.querySelector('#toggle-html').dispatchEvent(new window.Event('click', { bubbles: true }));
		await wait(120);
	}

	console.log('درج عکس و ابزار برش:');
	var imgBtn = app.querySelector('[data-insert="image"]');
	check('دکمه تصویر در نوار ابزار هست', !!imgBtn);

	if (imgBtn) {
		imgBtn.dispatchEvent(new window.Event('click', { bubbles: true }));
		await wait(300);

		var pickItem = doc.querySelector('#sheet-host [data-pick]');
		check('انتخاب‌گر تصویر باز شد', !!pickItem);

		if (pickItem) {
			pickItem.dispatchEvent(new window.Event('click', { bubbles: true }));
			await wait(250);

			check('پنجره بازبینی تصویر باز شد', !!doc.querySelector('#sheet-host [data-edit-image]'));

			var editBtn = doc.querySelector('#sheet-host [data-edit-image]');
			if (editBtn) {
				editBtn.dispatchEvent(new window.Event('click', { bubbles: true }));
				await wait(250);
				check('ابزار برش تصویر باز شد', !!doc.querySelector('#ie-stage') && !!doc.querySelector('#ie-box'));

				var cancel = doc.querySelector('#ie-cancel');
				if (cancel) {
					cancel.dispatchEvent(new window.Event('click', { bubbles: true }));
					await wait(150);
				}
			}

			var insertBtn = doc.querySelector('#rv-insert');
			if (insertBtn) {
				insertBtn.dispatchEvent(new window.Event('click', { bubbles: true }));
				await wait(150);
				check('عکس در متن درج شد', app.querySelector('#post-content').innerHTML.indexOf('sb-figure') > -1);
			}
		}
	}

	console.log('عکس داخل متن:');
	var insertedImg = app.querySelector('#post-content img');
	check('عکس در متن واقعاً دیده می‌شود', !!insertedImg);

	if (insertedImg) {
		insertedImg.dispatchEvent(new window.Event('click', { bubbles: true }));
		await wait(250);
		check('منوی عکس باز شد', !!doc.querySelector('[data-img="edit"]') || !!doc.querySelector('[data-img="replace"]'));

		var closeImg = doc.querySelector('#sheet-host .sheet-backdrop');
		if (closeImg) {
			closeImg.dispatchEvent(new window.Event('click', { bubbles: true }));
			await wait(150);
		}
	}

	console.log('بلوک‌های محتوا و فیلد دلخواه:');
	var blockBtn = app.querySelector('[data-insert="more"]');
	check('دکمه افزودن بلوک هست', !!blockBtn);

	if (blockBtn) {
		blockBtn.dispatchEvent(new window.Event('click', { bubbles: true }));
		await wait(250);

		var sheet = doc.querySelector('#sheet-host .sheet');
		check('کتابخانه بلوک باز شد', !!sheet);
		check('بلوک جدول و چند عکس هست', !!doc.querySelector('[data-block="table"]') && !!doc.querySelector('[data-block="grid3"]'));

		var tableBlock = doc.querySelector('[data-block="table"]');
		if (tableBlock) {
			tableBlock.dispatchEvent(new window.Event('click', { bubbles: true }));
			await wait(150);
			check('جدول در متن درج شد', app.querySelector('#post-content').innerHTML.indexOf('sb-table') > -1);
		}
	}

	check('کارت فیلد دلخواه هست', !!app.querySelector('#add-custom-field'));

	var addCustom = app.querySelector('#add-custom-field');
	if (addCustom) {
		addCustom.dispatchEvent(new window.Event('click', { bubbles: true }));
		await wait(120);
		check('ردیف فیلد دلخواه ساخته شد', !!app.querySelector('[data-custom-key]'));
	}

	console.log('طبقه‌بندی‌ها (ژانر):');
	await go('#/content');
	await go('#/content/new');
	const taxLabels = Array.from(app.querySelectorAll('[data-tax-term]')).map((node) => node.getAttribute('data-tax-term'));
	check('تاکسونومی ژانر با گزینه‌هایش آمد', app.querySelector('[data-tax-term="genre"][data-term-id="7"]') !== null);
	check('تاکسونومی دسته هم آمد', app.querySelector('[data-tax-term="category"]') !== null);
	check('دکمه ساخت ترم تازه هست', !!app.querySelector('[data-add-term="genre"]'));

	console.log('دکمه افزودن در بخش‌ها:');
	await go('#/plugins');
	var pluginHtml = app.innerHTML;
	check('افزودن افزونه اول صفحه است', pluginHtml.indexOf('plugin-browse') > -1 &&
		pluginHtml.indexOf('plugin-browse') < pluginHtml.indexOf('plugin-search'));

	await go('#/users');
	var usersPage = app.innerHTML;
	var newUserAt = usersPage.indexOf('new-user');
	var userListAt = usersPage.indexOf('class="list"');
	check('کاربر جدید اول صفحه است', newUserAt > -1 && (userListAt === -1 || newUserAt < userListAt));

	await go('#/media');
	check('آپلود عکس اول صفحه است', app.innerHTML.indexOf('upload-media') < app.innerHTML.indexOf('media-search'));
	check('تب‌های تفکیک رسانه با شمارش هست', app.querySelectorAll('.media-tabs .type-tab').length === 5);
	check('شمارش تصویر و ویدیو داخل تب‌هاست', app.querySelector('.media-tabs [data-mime="image"] .type-count').textContent.trim() === window.UI.num(2) &&
		app.querySelector('.media-tabs [data-mime="video"] .type-count').textContent.trim() === window.UI.num(1));
	check('عکس‌ها و ویدیوها در بخش جدا آمده‌اند', !!app.querySelector('[data-media-section="image"] .media-item') &&
		!!app.querySelector('[data-media-section="video"] .media-item.media-video'));
	check('ویدیو به جای تصویر با آیکون ویدیو نشان داده شد', !app.querySelector('[data-media="13"] img') &&
		!!app.querySelector('[data-media="13"] .media-kind'));

	var videoCard = app.querySelector('[data-media="13"]');
	if (videoCard) {
		videoCard.dispatchEvent(new window.Event('click', { bubbles: true }));
		await wait(250);
		check('پنجره ویدیو پخش‌کننده ویدیو دارد', !!doc.querySelector('#sheet-host video'));
		var backdrop = doc.querySelector('#sheet-host .sheet-backdrop');
		if (backdrop) {
			backdrop.dispatchEvent(new window.Event('click', { bubbles: true }));
			await wait(120);
		}
	}

	await go('#/media');
	app.querySelector('.media-tabs [data-mime="video"]').dispatchEvent(new window.Event('click', { bubbles: true }));
	await wait(500);
	check('تب ویدیو فقط ویدیوها را نشان می‌دهد', app.querySelectorAll('.media-section').length === 1 &&
		!!app.querySelector('[data-media="13"]') && !app.querySelector('[data-media="11"]'));

	console.log('منوی پایین و مسیرهای مستقل:');
	await go('#/dashboard');
	check('دکمه منو در نوار پایین است', !!app.querySelector('.tabbar .tab-menu'));
	check('دکمه منو از نوار بالا حذف شد', !app.querySelector('.topbar [data-action="drawer"]'));
	app.querySelector('.tabbar .tab-menu').dispatchEvent(new window.Event('click', { bubbles: true }));
	await wait(250);
	check('کشوی منو از پایین باز شد', !!doc.querySelector('.drawer-root.open .drawer'));
	check('منو برگه‌ها را جدا دارد', !!doc.querySelector('.drawer [href="#/content?type=page"]'));
	check('منو وبلاگ را جدا دارد', !!doc.querySelector('.drawer [href="#/content?type=blog"]'));
	check('منو قالب‌ها را جدا دارد', !!doc.querySelector('.drawer [href="#/themes"]'));
	check('منو کاربران را دارد', !!doc.querySelector('.drawer [href="#/users"]'));
	check('کشوی منو کشیدن به پایین برای بستن دارد', fs.readFileSync(path.join(APP, 'js', 'app.js'), 'utf8').indexOf('endDrawerDrag') > -1);
	check('اسکرول داخلی کشو از صفحهٔ پشت جدا شده', /\.drawer-body\s*\{[^}]*overscroll-behavior:\s*contain/.test(fs.readFileSync(path.join(APP, 'css', 'app.css'), 'utf8')));
	// کشیدن داخل منو نباید تازه‌سازی صفحه را فعال کند و باید کشو را ببندد.
	var drawerNode = doc.querySelector('.drawer-root');
	if (drawerNode) {
		var tstart = new window.Event('touchstart', { bubbles: true, cancelable: true });
		tstart.touches = [{ clientX: 100, clientY: 100 }];
		drawerNode.dispatchEvent(tstart);
		var tmove = new window.Event('touchmove', { bubbles: true, cancelable: true });
		tmove.touches = [{ clientX: 100, clientY: 230 }];
		drawerNode.dispatchEvent(tmove);
		await wait(30);
		check('کشیدن به پایین داخل منو، تازه‌سازی صفحه را فعال نمی‌کند', !doc.querySelector('.ptr'));
		var tend = new window.Event('touchend', { bubbles: true });
		tend.touches = [];
		drawerNode.dispatchEvent(tend);
		await wait(60);
		check('کشیدن به پایین کشوی منو را می‌بندد', !doc.querySelector('.drawer-root.open'));
	}
	var drawerClose = doc.querySelector('.drawer [data-drawer-close]');
	if (drawerClose) {
		drawerClose.dispatchEvent(new window.Event('click', { bubbles: true }));
		await wait(150);
	}

	await go('#/content?type=page');
	check('برگه‌ها فهرست برگه را باز می‌کند', app.querySelector('.type-tabs .type-tab.active') &&
		app.querySelector('.type-tabs .type-tab.active').getAttribute('data-type') === 'page');
	check('برگه جدید پیشنهاد می‌شود', app.innerHTML.indexOf('برگه جدید') > -1);
	check('درخواست نوشته‌ها با نوع page رفته', window.__requests.some(function (url) {
		return /\/posts\?/.test(url) && decodeURIComponent(url).indexOf('type=page') > -1;
	}));

	await go('#/content?type=blog');
	check('وبلاگ نوع سفارشی خودش را باز می‌کند', app.querySelector('.type-tabs .type-tab.active') &&
		app.querySelector('.type-tabs .type-tab.active').getAttribute('data-type') === 'blog');
	check('کارت وبلاگ و تیک انتخاب دارد', !!app.querySelector('.post-card [data-post-check]'));
	check('نوار عملیات بالای فهرست نوشته‌هاست', app.innerHTML.indexOf('id="post-bulk"') > -1 &&
		app.innerHTML.indexOf('id="post-bulk"') < app.innerHTML.indexOf('class="post-cards"'));

	var selectAll = app.querySelector('#post-select-all');
	check('نوار عملیات دسته‌ای و انتخاب همه هست', !!selectAll && !!app.querySelector('#post-bulk'));
	if (selectAll) {
		var singleCheck = app.querySelector('[data-post-check]');
		singleCheck.checked = true;
		singleCheck.dispatchEvent(new window.Event('change', { bubbles: true }));
		check('نوار عملیات با تیک‌زدن به حالت چسبان می‌رود', app.querySelector('#post-bulk').classList.contains('has-selection'));
		check('دکمه ویرایش برای انتخاب تکی دیده می‌شود', app.querySelector('#post-bulk-edit').style.display !== 'none');
		check('دکمه‌های دسته‌ای با انتخاب تکی فعال‌اند', !app.querySelector('[data-post-bulk="trash"]').disabled);
		singleCheck.checked = false;
		singleCheck.dispatchEvent(new window.Event('change', { bubbles: true }));
		check('برداشتن تیک نوار را برمی‌گرداند', !app.querySelector('#post-bulk').classList.contains('has-selection') &&
			app.querySelector('#post-bulk-edit').style.display === 'none');

		selectAll.checked = true;
		selectAll.dispatchEvent(new window.Event('change', { bubbles: true }));
		check('انتخاب همه همه تیک‌ها را می‌زند', app.querySelectorAll('[data-post-check]:checked').length === 2);
		check('شمارنده انتخاب درست است', app.querySelector('#post-bulk-count').textContent.indexOf(window.UI.num(2)) > -1);
		check('دکمه‌های دسته‌ای فعال شدند', !app.querySelector('[data-post-bulk="trash"]').disabled);
		check('دکمه ویرایش با انتخاب چندتایی پنهان است', app.querySelector('#post-bulk-edit').style.display === 'none');
		app.querySelector('#post-bulk-clear').dispatchEvent(new window.Event('click', { bubbles: true }));
		check('لغو انتخاب تیک‌ها را برمی‌دارد', app.querySelectorAll('[data-post-check]:checked').length === 0);
		check('دکمه‌های دسته‌ای بی‌انتخاب غیرفعال‌اند', app.querySelector('[data-post-bulk="trash"]').disabled);
	}
	var appCssEarly = fs.readFileSync(path.join(APP, 'css', 'app.css'), 'utf8');
	check('نوار انتخابِ فعال در پایین صفحه چسبان است', /\.bulk-bar\.has-selection\s*\{[^}]*position:\s*fixed/.test(appCssEarly));
	check('دکمه تکثیر روی نوشته‌ها نیست', !app.querySelector('[data-dup-post]'));

	await go('#/content?type=page&status=trash');
	check('زباله‌دان همین نوع را نشان می‌دهد', app.querySelector('.status-tabs [data-status="trash"].active') &&
		!!app.querySelector('[data-restore-post]') && !!app.querySelector('[data-post-bulk="restore"]'));

	await go('#/content/31');
	await wait(400);
	check('دکمه کپی در ویرایشگر حذف شد', !doc.querySelector('#duplicate-post'));

	await go('#/users');
	await wait(1200);
	check('همهٔ ۱۳۰ کاربر خوانده شد', app.querySelectorAll('.list .user-row').length === 130);
	check('شمارش کل کاربران درست است', app.querySelector('.users-summary').textContent.indexOf(window.UI.num(130)) > -1);
	check('نشان مدیر کنار کاربر مدیر است', !!app.querySelector('.user-row .pill.ok'));
	check('فیلتر نقش و جست‌وجو هست', !!app.querySelector('#users-role-filter') && !!app.querySelector('#users-search'));

	// فرم کاربر جدید باید همه فیلدهای کاربری وردپرس و شماره موبایل را داشته باشد.
	var newUserBtn = app.querySelector('#new-user');
	if (newUserBtn) {
		newUserBtn.dispatchEvent(new window.Event('click', { bubbles: true }));
		await wait(200);
		['nu-login', 'nu-email', 'nu-first', 'nu-last', 'nu-phone', 'nu-display', 'nu-nick', 'nu-website', 'nu-pass', 'nu-role', 'nu-bio', 'nu-notify']
			.forEach(function (id) {
				check('فیلد کاربر جدید ' + id + ' هست', !!doc.querySelector('#sheet-host #' + id));
			});
		var fill = {
			'nu-login': 'newuser', 'nu-email': 'new@example.test', 'nu-first': 'سارا', 'nu-last': 'محمدی',
			'nu-phone': '09121234567', 'nu-display': 'سارا محمدی', 'nu-nick': 'سارا', 'nu-website': 'https://example.test',
			'nu-pass': 'secret1234', 'nu-bio': 'نویسنده'
		};
		Object.keys(fill).forEach(function (id) {
			var node = doc.querySelector('#sheet-host #' + id);
			if (node) {
				node.value = fill[id];
			}
		});
		var saveNew = doc.querySelector('#sheet-host #nu-save');
		if (saveNew) {
			saveNew.dispatchEvent(new window.Event('click', { bubbles: true }));
			await wait(200);
		}
		var createCall = window.__requestsMeta.filter(function (item) {
			return item.method === 'POST' && /\/users(\?|$)/.test(item.url);
		})[0];
		check('درخواست ساخت کاربر با همه فیلدها رفته', !!createCall &&
			createCall.body.indexOf('09121234567') > -1 && createCall.body.indexOf('secret1234') > -1 &&
			createCall.body.indexOf('new@example.test') > -1);
	}
	var adminRow = app.querySelector('.user-row[data-user="1"]');
	if (adminRow) {
		adminRow.dispatchEvent(new window.Event('click', { bubbles: true }));
		await wait(250);
		check('پنجره کاربر فرم ایمیل دارد', !!doc.querySelector('#sheet-host #us-mail-send'));
		check('فرم ویرایش مشخصات کاربر هست', !!doc.querySelector('#sheet-host #us-phone') && !!doc.querySelector('#sheet-host #us-save-info'));
		check('پیامک و تماس برای کاربر با شماره هست', !!doc.querySelector('#sheet-host a[href^="sms:"]') && !!doc.querySelector('#sheet-host a[href^="tel:"]'));
		var userBackdrop = doc.querySelector('#sheet-host .sheet-backdrop');
		if (userBackdrop) {
			userBackdrop.dispatchEvent(new window.Event('click', { bubbles: true }));
			await wait(120);
		}
	}

	console.log('افزونه و صفحه قفل:');
	var cssText = fs.readFileSync(path.join(APP, 'css', 'app.css'), 'utf8');
	var appJs = fs.readFileSync(path.join(APP, 'js', 'app.js'), 'utf8');
	var headerPhp = fs.readFileSync(path.join(__dirname, '..', 'plugin', 'saiteban', 'admin', 'views', 'header.php'), 'utf8');
	var connectPhp = fs.readFileSync(path.join(__dirname, '..', 'plugin', 'saiteban', 'admin', 'views', 'connect.php'), 'utf8');
	var rsnAdmin = fs.readFileSync(path.join(__dirname, '..', 'plugin', 'saiteban', 'modules', 'resanyar', 'admin', 'class-resanyar-admin.php'), 'utf8');
	check('کارت قفل همیشه تمام‌عرض است', /\.auth-wrap\s*\{[^}]*width:\s*100%/.test(cssText));
	check('صفحه قفل تا آماده‌شدن اپ باریک نمی‌شود', appJs.indexOf('Promise.resolve(enterApp())') > -1);
	check('زیرمنوی تمیز در سربرگ مشترک هست', headerPhp.indexOf('sb-subnav') > -1);
	check('کارت «باز کردن در مرورگر» حذف شد', connectPhp.indexOf('در مرورگر باز کنید') === -1);
	check('صفحه ارسال یک ردیف زیرمنو دارد نه دو ردیف', rsnAdmin.indexOf('render_tabs(') === -1 && rsnAdmin.indexOf("'icon'   => self::nav_icon( $slug )") > -1);

	console.log('آمار داخل دکمه‌های بالای محتوا:');
	await go('#/content');
	check('تب‌های نوع محتوا آمار داخل خودشان دارند', app.querySelectorAll('.type-tabs .type-tab .type-count').length >= 3);
	check('شمارش وضعیت‌ها داخل دکمه‌هاست', app.querySelector('.status-tabs [data-status="publish"] .seg-count') &&
		app.querySelector('.status-tabs [data-status="publish"] .seg-count').textContent.trim() === window.UI.num(12));
	check('شمارش همه بدون زباله‌دان درست است', app.querySelector('.status-tabs [data-status="any"] .seg-count').textContent.trim() === window.UI.num(17));

	console.log('منوها و ویجت‌ها:');
	await go('#/menus');
	check('منو و آیتمش آمد', !!app.querySelector('[data-menu="3"]') && app.textContent.indexOf('خانه') > -1);
	check('دکمه منوی تازه هست', !!app.querySelector('#new-menu'));
	check('ویرایش و حذف آیتم منو هست', !!app.querySelector('[data-edit-item]') && !!app.querySelector('[data-del-menu-item]'));
	check('جابه‌جایی آیتم منو هست', !!app.querySelector('[data-move-item]'));
	check('اتصال منو به جایگاه قالب هست', !!app.querySelector('[data-location]'));

	await go('#/widgets');
	check('ناحیه ویجت آمد', app.textContent.indexOf('ستون کنار') > -1);
	check('افزودن ویجت هست', !!app.querySelector('[data-add-widget]'));
	check('ویرایش و حذف ویجت هست', !!app.querySelector('[data-edit-widget]') && !!app.querySelector('[data-del-widget]'));

	console.log('زباله‌دان و نسخه‌ها:');
	await go('#/content');
	var trashBtn = app.querySelector('[data-status="trash"]');
	check('فیلتر زباله‌دان هست', !!trashBtn);

	await go('#/content/5');
	check('دکمه نسخه‌های قبلی هست', !!app.querySelector('#open-revisions'));

	console.log('تنظیمات سایت:');
	await go('#/site-settings');
	check('ساختار پیوند یکتا هست', !!app.querySelector('#s-permalink'));
	check('تنظیم اندازه تصویر هست', !!app.querySelector('#s-thumb-w'));

	console.log('جست‌وجوی سراسری:');
	await go('#/search');
	check('کادر جست‌وجو باز شد', !!app.querySelector('#global-search'));

	console.log('برگشت در تغییر رمز:');
	await go('#/more');
	var lockBtn = app.querySelector('#lock-settings');
	check('دکمه تغییر رمز در کارت امنیت هست', !!lockBtn);

	if (lockBtn) {
		lockBtn.dispatchEvent(new window.Event('click', { bubbles: true }));
		await wait(300);
		check('صفحه قفل باز شد', !!doc.querySelector('[data-type="pin"]'));
		check('برگشت از صفحه قفل اپ را بیرون نمی‌برد', window.__sbHardwareBack() === '1');
		await wait(250);
		check('بعد از برگشت به صفحه قبل برگشتیم', !!app.querySelector('#lock-settings'));
	}

	console.log('رسانیار:');
	await go('#/more');
	check('پیوند رسانیار در منوی بیشتر هست', !!app.querySelector('[data-nav="resanyar"]'));

	await go('#/resanyar');
	check('تب‌های رسانیار آمد', app.querySelectorAll('#ry-tabs [data-ry-tab]').length === 8);
	check('پیشخوان رسانیار آمار و پلتفرم‌ها را نشان می‌دهد', app.textContent.indexOf('ایتا') > -1 && app.querySelectorAll('.stat-card').length >= 4);
	check('پیشخوان ربات و آخرین ارسال‌ها را نشان می‌دهد', app.textContent.indexOf('خبر تازه') > -1);

	app.querySelector('[data-ry-tab="platforms"]').dispatchEvent(new window.Event('click', { bubbles: true }));
	await wait(700);
	check('کارت پلتفرم ایتا با کانالش آمد', !!app.querySelector('[data-ry-platform="eitaa"]') && !!app.querySelector('[data-ry-chat]'));
	check('توکن ذخیره‌شده پنهان است و فقط راهنما دارد', app.querySelector('[data-ry-platform="eitaa"] [data-ry-pf="token"]').placeholder.indexOf('abc123') > -1 &&
		app.querySelector('[data-ry-platform="eitaa"] [data-ry-pf="token"]').value === '');
	check('دکمه تست اتصال و ذخیره هست', !!app.querySelector('[data-ry-test="eitaa"]') && !!app.querySelector('#ry-save-platforms'));

	app.querySelector('[data-ry-tab="general"]').dispatchEvent(new window.Event('click', { bubbles: true }));
	await wait(700);
	check('تنظیمات عمومی رسانیار آمد', !!app.querySelector('#ry-g-footer') && !!app.querySelector('#ry-save-general'));

	app.querySelector('[data-ry-tab="template"]').dispatchEvent(new window.Event('click', { bubbles: true }));
	await wait(700);
	check('قالب و جای‌نگهدارها آمدند', !!app.querySelector('#ry-tpl') && !!app.querySelector('[data-ry-token="{title}"]') && !!app.querySelector('#ry-preview'));
	check('برچسب‌های قالب آمدند', !!app.querySelector('[data-ry-label="title"]'));

	app.querySelector('[data-ry-tab="bot"]').dispatchEvent(new window.Event('click', { bubbles: true }));
	await wait(700);
	check('تنظیمات ربات آمد', !!app.querySelector('#ry-b-enabled') && !!app.querySelector('#ry-save-bot'));
	check('عملیات وب‌هوک ربات هست', !!app.querySelector('[data-ry-bot="set"]') && !!app.querySelector('[data-ry-bot="delete"]'));

	app.querySelector('[data-ry-tab="send"]').dispatchEvent(new window.Event('click', { bubbles: true }));
	await wait(700);
	check('جست‌وجوی مطلب برای ارسال آمد', !!app.querySelector('#ry-post-search'));
	app.querySelector('#ry-post-q').value = 'خبر';
	app.querySelector('#ry-post-search').dispatchEvent(new window.Event('click', { bubbles: true }));
	await wait(700);
	app.querySelector('[data-ry-post="5"]').dispatchEvent(new window.Event('click', { bubbles: true }));
	await wait(700);
	check('جزئیات مطلب با پلتفرم‌ها آمد', !!app.querySelector('[data-ry-plat="eitaa"]') && !!app.querySelector('#ry-send-now'));
	check('زمان‌بندی ارسال آمد', !!app.querySelector('#ry-schedule') && !!app.querySelector('#ry-save-schedule'));

	app.querySelector('[data-ry-tab="stats"]').dispatchEvent(new window.Event('click', { bubbles: true }));
	await wait(700);
	check('آمار رسانیار و فیلترها آمدند', !!app.querySelector('[data-ry-stat-platform="eitaa"]') && !!app.querySelector('[data-ry-stat-status="error"]'));
	check('پاک‌کردن آمار هست', !!app.querySelector('#ry-clear-stats'));

	app.querySelector('[data-ry-tab="logs"]').dispatchEvent(new window.Event('click', { bubbles: true }));
	await wait(700);
	check('گزارش‌ها و پاک‌کردنشان آمدند', !!app.querySelector('#ry-clear-logs'));

	console.log('کارت رسانیار در ویرایشگر:');
	await go('#/content/5');
	await wait(500);
	check('کارت رسانیار در ویرایشگر ساخته شد', !!app.querySelector('#resanyar-editor-host [data-ry-ed-plat="eitaa"]'));
	check('وضعیت ارسال و زمان‌بندی در کارت هست', !!app.querySelector('[data-ry-ed-schedule]') && !!app.querySelector('[data-ry-ed-save]'));

	console.log('اسکنر QR:');
	check('تابع scanQR و دیکودر jsQR بارگذاری شدند', typeof window.scanQR === 'function' && typeof window.jsQR === 'function');
	window.scanQR(function () {});
	await wait(80);
	check('پنجره اسکنر QR باز می‌شود', !!doc.querySelector('#sheet-host .qr-scanner') && !!doc.querySelector('#qr-video') && !!doc.querySelector('#qr-file-btn'));
	var qrBackdrop = doc.querySelector('#sheet-host .sheet-backdrop');
	if (qrBackdrop) {
		qrBackdrop.dispatchEvent(new window.Event('click', { bubbles: true }));
		await wait(80);
	}
	check('پنجره اسکنر QR بسته می‌شود', !doc.querySelector('#sheet-host .qr-scanner'));

	console.log('محصولات ووکامرس:');
	await go('#/products');
	check('لیست محصولات نشان مجازی و دانلودی دارد', !!app.querySelector('[data-product="9"]') &&
		app.querySelector('[data-product="9"]').textContent.indexOf('مجازی') > -1 &&
		app.querySelector('[data-product="9"]').textContent.indexOf('دانلودی') > -1);
	await go('#/products/9');
	check('صفحه محصول لینک محصول و کلید کپی دارد', !!app.querySelector('[data-copy-link]'));
	check('صفحه محصول نوع مجازی/دانلودی را نشان می‌دهد', app.textContent.indexOf('قابل دانلود') > -1 && !!app.querySelector('#save-digital'));
	await go('#/product-edit/9');
	check('فرم ویرایش محصول فایل‌های دانلودی را نشان می‌دهد', !!app.querySelector('#pe-downloads') && !!app.querySelector('#pe-add-download') &&
		!app.querySelector('#pe-download-box').classList.contains('hidden'));
	check('فرم ویرایش فیلدهای مالیات، نمایش، ارسال و فروش ویژه دارد', !!app.querySelector('#pe-tax-status') &&
		!!app.querySelector('#pe-visibility') && !!app.querySelector('#pe-shipping-class') && !!app.querySelector('#pe-sale-from') &&
		!!app.querySelector('#pe-purchase-note') && !!app.querySelector('#pe-upsells'));
	app.querySelector('#pe-add-download').dispatchEvent(new window.Event('click', { bubbles: true }));
	await wait(40);
	var dlRows = app.querySelectorAll('#pe-downloads [data-dl]');
	check('دکمه افزودن فایل دانلودی ردیف می‌سازد', dlRows.length === 1);
	if (dlRows.length) {
		var dlName = dlRows[0].querySelector('[data-dl-name]');
		var dlFile = dlRows[0].querySelector('[data-dl-file]');
		dlName.value = 'کتاب نمونه';
		dlName.dispatchEvent(new window.Event('input', { bubbles: true }));
		dlFile.value = 'https://example.test/book.pdf';
		dlFile.dispatchEvent(new window.Event('input', { bubbles: true }));
	}
	app.querySelector('#pe-virtual').checked = true;
	app.querySelector('#pe-downloadable').checked = true;
	app.querySelector('#pe-downloadable').dispatchEvent(new window.Event('change', { bubbles: true }));
	var beforeSave = window.__requestsMeta.length;
	app.querySelector('#pe-save').dispatchEvent(new window.Event('click', { bubbles: true }));
	await wait(80);
	var saveReq = window.__requestsMeta.slice(beforeSave).filter(function (req) {
		return req.url.indexOf('/woo/products/9/update') > -1 && req.method === 'POST';
	})[0];
	check('ذخیره محصول فایل دانلودی و فیلدهای جدید را می‌فرستد', !!saveReq && saveReq.url.indexOf('/woo/products/9/update') > -1 &&
		saveReq.body.indexOf('book.pdf') > -1 && saveReq.body.indexOf('downloadable') > -1 &&
		saveReq.body.indexOf('catalog_visibility') > -1 && saveReq.body.indexOf('tax_status') > -1);

	if (pageErrors.length) {
		console.log('\nخطاهای صفحه:');
		pageErrors.forEach((line) => console.log('  - ' + line));
		problems.push('خطای اجرای صفحه');
	}

	if (problems.length) {
		console.log('\nنتیجه: ' + problems.length + ' مورد ناموفق.');
		process.exit(1);
	}

	console.log('\nنتیجه: همه بررسی‌ها موفق.');
	process.exit(0);
})();
