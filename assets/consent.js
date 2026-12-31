/**
 * IsuDev Consent banner. No dependencies. Shows the banner when there is no valid choice, stores it in a
 * first-party cookie, updates Google Consent Mode, pushes `consent_update` to the dataLayer, runs
 * `<script type="text/plain" data-consent="analytics|marketing|preferences|<custom id>">` once allowed, logs the
 * choice and fires `isudev-consent:ready` (stored choice) / `isudev-consent:change` (new choice) on `window`.
 * Embeds held back by the server (`<iframe data-consent data-consent-src>`) get a placeholder until allowed.
 * Withdrawing a category deletes its known cookies and reloads the page, the only way to stop scripts already running.
 * Re-open: any `a[href="#cookie-settings"]` or `[data-consent-open]`, or `window.isudevConsentApi.open()`.
 */
(() => {
	const cfg = window.isudevConsentConfig;

	if (!cfg) {
		return;
	}

	// Category ID → key in the cookie's `c` (built-ins are short, custom ones use their ID).
	const KEYS = { preferences: 'p', analytics: 'a', marketing: 'm' };

	cfg.categories.forEach((cat) => (KEYS[cat.id] = cat.key));
	const t = cfg.texts;
	const preview = new URLSearchParams(window.location.search).has('isudev-consent-preview');
	// Cookies of common tools by category key, deleted when the visitor withdraws it.
	const TRACES = {
		a: /^(_ga|_gid|_gat|_dc_gtm_|_hj|_clck|_clsk|_pk_)/,
		m: /^(_fbp|_fbc|_gcl_|_gac_|_ttp|_uet|_pin_|_ttclid)/,
	};
	const OPENERS = 'a[href$="#cookie-settings"], [data-consent-open]:not(.ic-embed *)';
	let root = null;
	let lastFocus = null;

	const read = () => {
		const m = document.cookie.match(new RegExp('(?:^|; )' + cfg.cookie + '=([^;]+)'));

		try {
			const s = m ? JSON.parse(decodeURIComponent(m[1])) : null;

			return s && s.v === cfg.version ? s : null;
		} catch {
			return null;
		}
	};

	// randomUUID needs a secure context; the fallback only has to be unique enough for a log key.
	const uuid = () => {
		if (window.crypto?.randomUUID) {
			return window.crypto.randomUUID();
		}

		const hex = Array.from({ length: 32 }, () => Math.floor(Math.random() * 16).toString(16)).join('');

		return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-4${hex.slice(13, 16)}-${'89ab'[Math.floor(Math.random() * 4)]}${hex.slice(17, 20)}-${hex.slice(20)}`;
	};

	// { preferences, analytics, marketing, …custom IDs } as booleans.
	const toConsent = (c) => {
		const consent = { preferences: !!c.p, analytics: !!c.a, marketing: !!c.m };

		cfg.categories.forEach((cat) => (consent[cat.id] = !!c[cat.key]));

		return consent;
	};

	const allows = (c, category) => category === 'necessary' || !!c?.[KEYS[category]];

	// Release snippets marked with their category, in page order: an external file loads before the next one runs, so
	// inline code can use it (unless it is `async`). `data-type` keeps e.g. "module".
	const runScripts = async (c) => {
		for (const el of document.querySelectorAll('script[type="text/plain"][data-consent]')) {
			if (!allows(c, el.dataset.consent)) {
				continue;
			}

			const s = document.createElement('script');

			[...el.attributes].forEach((a) => a.name !== 'type' && s.setAttribute(a.name, a.value));
			if (el.dataset.type) {
				s.type = el.dataset.type;
			}
			if (el.nonce) {
				s.nonce = el.nonce;
			}
			s.text = el.text;

			const wait =
				s.hasAttribute('src') &&
				!s.hasAttribute('async') &&
				new Promise((resolve) => {
					s.onload = resolve;
					s.onerror = resolve;
				});

			el.replaceWith(s);
			await wait;
		}
	};

	const loadEmbed = (frame) => {
		frame.src = frame.dataset.consentSrc;
		frame.removeAttribute('data-consent-src');
		frame.style.removeProperty('display');
		frame.previousElementSibling?.matches('.ic-embed') && frame.previousElementSibling.remove();
	};

	// A placeholder of the same size takes the frame's place, so nothing jumps when the content loads.
	const renderEmbeds = (c) => {
		document.querySelectorAll('iframe[data-consent-src]').forEach((frame) => {
			if (allows(c, frame.dataset.consent)) {
				loadEmbed(frame);
				return;
			}
			if (frame.previousElementSibling?.matches('.ic-embed')) {
				return;
			}

			const showBtn = el('button', { type: 'button', class: 'ic-btn is-primary', text: t.embed_show });
			const box = el('div', { class: ('ic-embed ' + cfg.look).trim(), style: cfg.style }, [
				el('p', { class: 'ic-embed-text', text: t.embed.replace('%s', frame.dataset.consentService || '') }),
				el('div', { class: 'ic-embed-actions' }, [
					showBtn,
					el('button', { type: 'button', class: 'ic-btn', 'data-consent-open': '', text: t.reopen }),
				]),
			]);

			// Responsive wrappers position the frame absolutely; otherwise copy its size.
			if (window.getComputedStyle(frame).position === 'absolute') {
				box.classList.add('is-cover');
			} else {
				const { width, height } = frame.getBoundingClientRect();

				box.style.maxWidth = width ? width + 'px' : '';
				box.style.minHeight = (height || 200) + 'px';
			}

			showBtn.addEventListener('click', () => {
				loadEmbed(frame);
				frame.tabIndex = -1;
				frame.focus();
			});
			frame.before(box);
			frame.style.display = 'none';
			loadCss();
		});
	};

	// WP Consent API plugin (Site Kit, WooCommerce…): its cookies must follow this choice, also when it expired.
	const syncConsentApi = (c) => {
		if (!window.wp_set_consent || !window.consent_api) {
			return;
		}

		const set = (category, on) => window.wp_set_consent(category, on ? 'allow' : 'deny');

		window.wp_consent_type = 'optin';
		set('functional', true);
		set('preferences', c.p);
		set('statistics', c.a);
		set('statistics-anonymous', c.a);
		set('marketing', c.m);
	};

	const deleteTraces = (keys) => {
		const labels = window.location.hostname.split('.');
		const domains = ['', ...labels.map((_, i) => ';domain=' + labels.slice(i).join('.'))];

		document.cookie.split('; ').forEach((pair) => {
			const name = pair.split('=')[0];

			if (keys.some((key) => TRACES[key]?.test(name))) {
				domains.forEach((domain) => (document.cookie = name + '=;path=/;max-age=0' + domain));
			}
		});
	};

	// fromHead: the head script already sent the update, only announce it and release snippets.
	const apply = (c, fromHead = false, action = null) => {
		const consent = toConsent(c);

		const g = (on) => (on ? 'granted' : 'denied');

		window.dataLayer = window.dataLayer || [];
		window.gtag =
			window.gtag ||
			function () {
				window.dataLayer.push(arguments);
			};
		if (!fromHead) {
			window.gtag('consent', 'update', {
				functionality_storage: g(c.p),
				personalization_storage: g(c.p),
				analytics_storage: g(c.a),
				ad_storage: g(c.m),
				ad_user_data: g(c.m),
				ad_personalization: g(c.m),
			});
		}
		window.dataLayer.push({
			event: fromHead ? 'consent_ready' : 'consent_update',
			consent,
		});

		syncConsentApi(c);
		window.isudevConsentGtm?.(c);
		runScripts(c);
		renderEmbeds(c);

		window.dispatchEvent(
			new CustomEvent(fromHead ? 'isudev-consent:ready' : 'isudev-consent:change', {
				detail: { consent, action, state: window.isudevConsent },
			})
		);
	};

	const save = (c, action) => {
		if (preview) {
			hide();
			return;
		}

		const prev = read();
		const withdrawn = Object.keys(prev?.c || {}).filter((key) => prev.c[key] && !c[key]);
		const state = { v: cfg.version, t: Date.now(), id: prev?.id || uuid(), c };

		document.cookie =
			cfg.cookie +
			'=' +
			encodeURIComponent(JSON.stringify(state)) +
			';path=/;max-age=' +
			cfg.days * 86400 +
			';SameSite=Lax' +
			(window.location.protocol === 'https:' ? ';Secure' : '');
		window.isudevConsent = state;
		apply(c, false, action);

		const body = JSON.stringify({ id: state.id, v: cfg.version, c, action });

		if (!navigator.sendBeacon?.(cfg.log, new Blob([body], { type: 'application/json' }))) {
			fetch(cfg.log, {
				method: 'POST',
				body,
				headers: { 'Content-Type': 'application/json' },
				keepalive: true,
			}).catch(() => {});
		}

		hide();

		if (withdrawn.length) {
			deleteTraces(withdrawn);
			window.location.reload();
			return;
		}

		showReopen();
	};

	const all = (on) => {
		const c = {};

		cfg.categories.forEach((cat) => (c[cat.key] = on ? 1 : 0));

		return c;
	};

	const el = (tag, props = {}, children = []) => {
		const node = document.createElement(tag);

		Object.entries(props).forEach(([k, v]) => (k === 'text' ? (node.textContent = v) : v !== undefined && node.setAttribute(k, v)));
		children.forEach((child) => child && node.append(child));

		return node;
	};

	const loadCss = () =>
		new Promise((resolve) => {
			if (document.getElementById('isudev-consent-css')) {
				resolve();
				return;
			}

			const link = el('link', { id: 'isudev-consent-css', rel: 'stylesheet', href: cfg.css });

			link.onload = resolve;
			link.onerror = resolve;
			document.head.append(link);
		});

	// Small button that brings the settings back, only when the page has no such link of its own.
	const showReopen = async () => {
		if (!cfg.reopen || !cfg.categories.length || document.querySelector(OPENERS)) {
			return;
		}

		await loadCss();
		document.body.append(
			el('button', {
				type: 'button',
				class: ('ic-reopen ' + cfg.look).trim(),
				style: cfg.style,
				'data-consent-open': '',
				text: t.reopen,
			})
		);
	};

	// Layer 1: message + Settings / Reject / Accept (same size; Accept is the filled one). Layer 2 (settings):
	// categories with switches + Reject / Save / Allow all. Reject stays on both layers (EDPB: as easy as accepting).
	const build = (openSettings) => {
		const state = read();
		const current = state?.c || {};
		// Closing without a choice is not consent, so × and Escape exist only when there is nothing left to choose.
		const closable = !!state || preview || !cfg.categories.length;
		const option = (cat, locked) => {
			const id = 'ic-' + cat.id;
			const head = el('div', { class: 'ic-option-head' }, [
				locked
					? el('span', { class: 'ic-option-title', text: cat.name })
					: el('label', { for: id, class: 'ic-option-title', text: cat.name }),
			]);

			if (locked) {
				head.append(el('span', { class: 'ic-always', text: t.always }));
			} else {
				const input = el('input', {
					type: 'checkbox',
					role: 'switch',
					id,
					'data-cat': cat.id,
					class: 'ic-switch',
				});

				input.checked = !!current[cat.key];
				head.append(input);
			}

			return el('div', { class: 'ic-option' }, [
				head,
				cat.desc ? el('p', { class: 'ic-option-text', text: cat.desc }) : null,
			]);
		};

		const policy = () => (cfg.policy ? el('a', { href: cfg.policy, text: t.policy }) : null);
		const settings = el('div', { class: 'ic-settings', id: 'ic-settings' }, [
			el('p', { class: 'ic-intro', text: t.intro + ' ' }, [policy()]),
			option({ id: 'necessary', name: t.necessary, desc: t.necessary_d }, true),
			...cfg.categories.map((cat) => option(cat, false)),
			// The ID lets a visitor ask about, and the owner find, this entry in the consent log.
			state &&
				el('p', {
					class: 'ic-record',
					text: t.record
						.replace('%1$s', new Date(state.t).toLocaleDateString(document.documentElement.lang || undefined))
						.replace('%2$s', state.id),
				}),
		]);
		const button = (text, name) => el('button', { type: 'button', class: 'ic-btn ' + name, text });
		const toggle = button(t.settings, 'ic-toggle');
		const reject = button(t.reject, 'ic-reject');
		const saveBtn = button(t.save, 'ic-save');
		const accept = button(t.accept, 'is-primary');
		const allow = button(t.allow_all, 'is-primary');
		const message = el('p', { class: 'ic-text', id: 'ic-text', text: t.message + ' ' }, [policy()]);

		toggle.setAttribute('aria-controls', 'ic-settings');

		const setLayer = (open) => {
			settings.hidden = !open;
			message.hidden = open;
			toggle.hidden = open;
			accept.hidden = open;
			saveBtn.hidden = !open;
			allow.hidden = !open;
			toggle.setAttribute('aria-expanded', String(open));
		};

		setLayer(openSettings);
		toggle.addEventListener('click', () => {
			setLayer(true);
			settings.querySelector('input')?.focus();
		});
		saveBtn.addEventListener('click', () => {
			const c = all(false);

			settings.querySelectorAll('input[data-cat]').forEach((input) => {
				c[KEYS[input.dataset.cat]] = input.checked ? 1 : 0;
			});
			save(c, 'custom');
		});
		accept.addEventListener('click', () => save(all(true), 'accept_all'));
		allow.addEventListener('click', () => save(all(true), 'accept_all'));
		reject.addEventListener('click', () => save(all(false), 'reject_all'));

		const close = closable && el('button', { type: 'button', class: 'ic-close', 'aria-label': t.close, text: '×' });

		close && close.addEventListener('click', hide);

		const banner = el(
			'div',
			{
				class: ('ic-banner ' + cfg.look).trim(),
				style: cfg.style,
				role: 'dialog',
				'aria-modal': 'false',
				'aria-labelledby': 'ic-title',
				'aria-describedby': 'ic-text',
			},
			[
				el('div', { class: 'ic-inner' }, [
					close,
					el('p', { class: 'ic-title', id: 'ic-title', text: t.title }),
					message,
					settings,
					cfg.categories.length
						? el('div', { class: 'ic-actions' }, [toggle, reject, saveBtn, accept, allow])
						: null,
				]),
			]
		);

		banner.addEventListener('keydown', (e) => {
			if (e.key === 'Escape' && closable) {
				hide();
			}
		});

		return banner;
	};

	const show = async (openSettings = false, focus = false) => {
		await loadCss();
		hide();
		lastFocus = focus ? document.activeElement : null;
		root = build(openSettings);
		// First in the page: the banner covers content, so the keyboard has to reach it first.
		document.body.prepend(root);

		if (focus) {
			(root.querySelector('input') || root.querySelector('button'))?.focus({ preventScroll: true });
		}
	};

	const hide = () => {
		root?.remove();
		root = null;
		lastFocus?.focus?.();
		lastFocus = null;
	};

	document.addEventListener('click', (e) => {
		const trigger = e.target.closest?.('a[href$="#cookie-settings"], [data-consent-open]');

		if (trigger) {
			e.preventDefault();
			show(true, true);
		}
	});

	// Public API for themes/plugins: current choice, a single category check and re-opening the settings.
	window.isudevConsentApi = {
		get: () => {
			const s = read();

			return s ? toConsent(s.c || {}) : null;
		},
		has: (category) => allows(read()?.c, category),
		open: () => show(true, true),
	};

	const stored = read();

	if (stored) {
		apply(stored.c || {}, true);
		showReopen();
	} else {
		// An old "allow" of the WP Consent API must not outlive an expired choice or a raised policy version.
		if (window.consent_api && document.cookie.includes(window.consent_api.cookie_prefix + '_')) {
			syncConsentApi({});
		}
		runScripts({});
		renderEmbeds({});
	}

	if (preview || (!stored && cfg.categories.length)) {
		show();
	}
})();
