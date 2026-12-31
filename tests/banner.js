/**
 * Browser checks of the banner. Needs Playwright and a disposable site with the plugin active:
 *   WP_URL=http://localhost:8899 WP="wp --allow-root --path=/tmp/wp" node tests/banner.js [screenshot-dir]
 * Every host but the site is faked, nothing leaves the machine.
 */
const { execFileSync } = require('child_process');
const path = require('path');
const { chromium } = require('playwright');

const URL_BASE = process.env.WP_URL || 'http://localhost:8899';
const [wp, ...wpArgs] = (process.env.WP || 'wp').split(' ');
const shots = process.argv[2];
const cli = (...args) => execFileSync(wp, [...wpArgs, ...args]).toString();
const setup = (config = {}) => cli('eval-file', path.join(__dirname, 'setup.php'), JSON.stringify(config));
let failed = 0;

const check = (name, ok, info) => {
	failed += ok ? 0 : 1;
	console.log(`${ok ? 'ok  ' : 'FAIL'} ${name}${ok ? '' : ' ' + JSON.stringify(info)}`);
};

(async () => {
	const browser = await chromium.launch();
	const open = async (query = '', viewport = { width: 1280, height: 800 }) => {
		const context = await browser.newContext({ viewport });
		const page = await context.newPage();

		page.external = [];
		page.errors = [];
		page.on('pageerror', (e) => page.errors.push(e.message));
		await context.route(
			(url) => !url.href.startsWith(URL_BASE),
			(route) => {
				page.external.push(route.request().url());
				const js = route.request().resourceType() === 'script';
				route.fulfill({ contentType: js ? 'text/javascript' : 'text/html', body: js ? 'window.LIB=1' : 'external' });
			}
		);
		await page.goto(`${URL_BASE}/consent-test/${query}`);
		return page;
	};
	const shot = (page, name) => shots && page.screenshot({ path: `${shots}/${name}.png` });
	const cookie = async (page) => {
		const c = (await page.context().cookies()).find((x) => x.name === 'isudev_consent');
		return c && JSON.parse(decodeURIComponent(c.value));
	};
	const button = (page, text) => page.locator('.ic-banner .ic-btn:visible', { hasText: text });

	setup();
	let p = await open();
	await p.waitForSelector('.ic-banner');
	await p.waitForSelector('.ic-embed');
	await shot(p, 'bar-dark');
	check('before a choice only the unlisted frame loads', p.external.every((u) => u.includes('own.test')) && p.external.length === 1, p.external);
	check('necessary snippets run at once', await p.evaluate(() => window.necessary === 1));
	check('4 frames, 3 placeholders', (await p.locator('.ic-embed').count()) === 3);
	const link = await p.evaluate(() => [getComputedStyle(document.querySelector('.ic-text a')).color, getComputedStyle(document.querySelector('.ic-banner')).color]);
	check('policy link has the banner text colour', link[0] === link[1], link);
	await p.keyboard.press('Tab');
	check('first Tab lands in the banner', await p.evaluate(() => !!document.activeElement.closest('.ic-banner')));
	await p.keyboard.press('Escape');
	check('no way out without a choice', (await p.locator('.ic-banner').count()) === 1 && (await p.locator('.ic-close').count()) === 0);

	await p.locator('.ic-embed .is-primary').first().click();
	await p.waitForTimeout(300);
	check('"Show content" loads one frame with its full address', p.external.includes('https://www.youtube.com/embed/abc?a=1&b=2') && !p.external.some((u) => u.includes('maps')), p.external);
	check('... and saves no consent', !(await cookie(p)));

	await button(p, 'Accept all').click();
	await p.waitForTimeout(400);
	const state = await p.evaluate(() => ({ runs: window.runs, order: window.order, embeds: document.querySelectorAll('.ic-embed').length, twitter: !!document.querySelector('script[src*="twitter"]:not([type="text/plain"])') }));
	check('accept releases snippets in order, frames and embed scripts', state.runs === 1 && state.order === 'number' && state.embeds === 0 && state.twitter, state);
	check('re-open button appears', await p.locator('.ic-reopen').isVisible());
	const id = (await cookie(p)).id;

	await p.reload();
	await p.waitForSelector('.ic-reopen');
	check('returning visitor: no banner, snippets run', (await p.locator('.ic-banner').count()) === 0 && (await p.evaluate(() => window.runs)) === 1);
	await p.locator('.ic-reopen').click();
	await p.waitForSelector('.ic-banner');
	await shot(p, 'settings-dark');
	check('settings show the consent ID', (await p.locator('.ic-record').innerText()).includes(id));
	await p.keyboard.press('Escape');
	check('Escape closes and returns focus', (await p.locator('.ic-banner').count()) === 0 && (await p.evaluate(() => document.activeElement.className.includes('ic-reopen'))));

	await p.evaluate(() => (document.cookie = '_ga=GA1.1;path=/'));
	await p.locator('.ic-reopen').click();
	await p.locator('#ic-analytics').uncheck();
	await Promise.all([p.waitForNavigation(), button(p, 'Save choices').click()]);
	await p.waitForSelector('.ic-reopen');
	const after = await p.evaluate(() => ({ runs: window.runs, ga: document.cookie.includes('_ga='), api: window.isudevConsentApi.get() }));
	check('withdrawal reloads, stops snippets, deletes _ga', !after.runs && !after.ga && !after.api.analytics && after.api.marketing, after);
	check('the consent ID stays the same', (await cookie(p)).id === id);
	check('no script errors', p.errors.length === 0, p.errors);
	const log = JSON.parse(cli('eval', `global $wpdb; echo wp_json_encode($wpdb->get_results("SELECT action, choices FROM {$wpdb->prefix}isudev_consent_log WHERE consent_id='${id}' ORDER BY id"));`));
	check('both choices are in the log', log.length === 2 && log[1].choices === 'preferences=1,analytics=0,marketing=1', log);

	p = await open('', { width: 390, height: 844 });
	await p.waitForSelector('.ic-banner');
	await shot(p, 'mobile');
	const order = await p.evaluate(() => [...document.querySelectorAll('.ic-btn')].filter((b) => b.offsetParent && b.closest('.ic-banner')).sort((a, b) => a.getBoundingClientRect().top - b.getBoundingClientRect().top).map((b) => b.textContent));
	check('phone order: Accept, Reject, Settings', order.join() === 'Accept all,Reject all,Settings', order);
	await button(p, 'Settings').click();
	await shot(p, 'mobile-settings');
	check('phone: settings fit the screen', await p.evaluate(() => document.querySelector('.ic-banner').getBoundingClientRect().top >= 0 && document.documentElement.scrollWidth <= innerWidth));

	p = await open('?isudev-consent-preview');
	await button(p, 'Reject all').click();
	check('preview saves nothing', !(await cookie(p)) && (await p.locator('.ic-banner').count()) === 0);

	setup({ theme: 'light', position: 'box', accent: '#0a5c36', gtm_id: 'GTM-ABC1234', gtm_after_consent: true });
	p = await open();
	await p.waitForSelector('.ic-banner');
	await shot(p, 'box-light');
	check('GTM waits for consent', !p.external.some((u) => u.includes('googletagmanager')));
	await button(p, 'Settings').click();
	await shot(p, 'box-light-settings');
	await button(p, 'Reject all').click();
	await p.waitForTimeout(200);
	check('GTM does not load after a refusal', !p.external.some((u) => u.includes('googletagmanager')));
	await p.locator('.ic-reopen').click();
	await button(p, 'Allow all').click();
	await p.waitForTimeout(300);
	check('GTM loads once after consent', p.external.filter((u) => u.includes('gtm.js?id=GTM-ABC1234')).length === 1, p.external);

	setup({ gtm_id: 'GTM-ABC1234', block_embeds: false, categories: { preferences: false, analytics: false, marketing: false } });
	p = await open();
	await p.waitForTimeout(400);
	check('no categories: no banner; blocking off: frames load', (await p.locator('.ic-banner').count()) === 0 && p.external.some((u) => u.includes('youtube')) && p.external.some((u) => u.includes('gtm.js')), p.external);

	setup();
	await browser.close();
	console.log(failed ? `${failed} failed` : 'all passed');
	process.exit(failed ? 1 : 0);
})();
