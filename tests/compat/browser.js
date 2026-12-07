// Browser compatibility check (run with: WP_ROOT=<site root> AUTH_JSON=<cookies> [PRO_PAGES=slug,slug] node wp72.js): jQuery Migrate 3.6 warnings (SCRIPT_DEBUG), console errors, menu icon, main flow.
const fs = require('fs'), path = require('path'), puppeteer = require('puppeteer-core');
const cookies = JSON.parse(fs.readFileSync(process.env.AUTH_JSON, 'utf8'));
const OUT = process.env.OUT_DIR || __dirname;
const SITE = 'https://test-wordpress.test', BASE = SITE + '/wp-admin/admin.php?page=';
const sleep = ms => new Promise(r => setTimeout(r, ms));
(async () => {
	const b = await puppeteer.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true, acceptInsecureCerts: true, args: ['--ignore-certificate-errors', '--lang=en-US'] });
	const p = await b.newPage();
	await p.setViewport({ width: 1440, height: 1000, deviceScaleFactor: 2 });
	await p.setCookie(...Object.entries(cookies).map(([name, value]) => ({ name, value, domain: 'test-wordpress.test', path: '/', secure: true, httpOnly: true })));
	// jQuery Migrate sets migrateDeduplicateWarnings = true when it loads, so the served copy is patched in the test only:
	// every warning is reported, not only the first of its kind (another plugin may trigger it first).
	const migrateSrc = fs.readFileSync(process.env.WP_ROOT + '/wp-includes/js/jquery/jquery-migrate.js', 'utf8').replace('jQuery.migrateDeduplicateWarnings = true;', 'jQuery.migrateDeduplicateWarnings = false;');
	await p.setRequestInterception(true);
	p.on('request', r => {
		if (/\/jquery-migrate(\.min)?\.js/.test(r.url())) { r.respond({ status: 200, contentType: 'application/javascript', body: migrateSrc }); return; }
		r.continue();
	});
	const migrate = [], errors = [];
	p.on('console', async m => {
		const t = m.text();
		if (/JQMIGRATE/.test(t)) {
			// Stack of the caller tells which script used the deprecated API.
			const loc = m.stackTrace().map(s => (s.url || '').replace(/^.*\/wp-content\/plugins\//, 'P:').replace(/^.*\/wp-includes\//, 'I:').replace(/\?.*$/, '') + ':' + s.lineNumber).filter(u => !/jquery-migrate/.test(u)).slice(0, 3).join(' < ');
			migrate.push(p.url().replace(BASE, '') + ' :: ' + t.replace('JQMIGRATE: ', '') + ' :: ' + loc);
		}
		if (m.type() === 'error' && !/favicon/.test(JSON.stringify(m.location()))) errors.push(p.url().replace(SITE, '') + ' :: ' + t);
	});
	p.on('pageerror', e => errors.push('PAGEERROR ' + p.url().replace(SITE, '') + ' :: ' + e.message));
	const idle = async () => { await sleep(400); await p.waitForFunction(() => !window.jQuery || jQuery.active === 0, { timeout: 60000 }); await sleep(300); };

	await p.goto(BASE + 'ubdwp_admin', { waitUntil: 'networkidle2' });
	const env = await p.evaluate(() => ({ wp: document.body.className.match(/branch-[\d-]+/)?.[0], jq: jQuery.fn.jquery, migrate: jQuery.migrateVersion, migrateMute: jQuery.migrateMute }));
	console.log('env', JSON.stringify(env));
	// Menu icon of the plugin vs a core icon
	const icon = await p.evaluate(() => {
		const li = document.querySelector('#toplevel_page_ubdwp_admin .wp-menu-image');
		const core = document.querySelector('#menu-users .wp-menu-image');
		const cs = el => el && getComputedStyle(el);
		return {
			plugin: li && { cls: li.className, bg: cs(li).backgroundImage.slice(0, 60), size: cs(li).backgroundSize, inlineSvg: !!li.querySelector('svg'), w: li.getBoundingClientRect().width, h: li.getBoundingClientRect().height },
			core: core && { cls: core.className, inlineSvg: !!core.querySelector('svg'), before: getComputedStyle(core, '::before').content },
		};
	});
	console.log('icon', JSON.stringify(icon));
	const menu = await p.$('#toplevel_page_ubdwp_admin');
	await menu.screenshot({ path: path.join(OUT, 'menu72.png') });
	const users = await p.$('#menu-users');
	await users.screenshot({ path: path.join(OUT, 'menu72-users.png') });

	// Main flow: existing users search (select2), find users preview, table paging/sort/search, reassign select2, dialog
	await p.click('#ubdwp_step_1 .select2-selection--multiple'); await p.keyboard.type('js72', { delay: 40 }); await sleep(1500); await p.keyboard.press('Escape');
	await p.evaluate(() => { jQuery('#ubdwp_filter_type').val('find_users').trigger('change'); jQuery('#ubdwp_user_email_equal').val('endswith_str').trigger('change'); jQuery('#ubdwp_user_email').val('@js72.example.test'); jQuery('#ubdwp_registration_date_compare').val('between').trigger('change'); });
	await p.click('.ubdwp-preview-button'); await idle();
	const rows = await p.$$eval('#ubdwp_user_table tbody tr', t => t.length);
	console.log('preview rows', rows);
	await p.click('#ubdwp_user_table thead th:nth-child(3)'); await idle();
	await p.type('#ubdwp_user_table_wrapper .dt-search input', 'js72_2'); await idle();
	await p.evaluate(() => { const i = document.querySelector('#ubdwp_user_table_wrapper .dt-search input'); i.value = ''; i.dispatchEvent(new Event('input', { bubbles: true })); }); await idle();
	await p.click('#ubdwp_user_table tbody tr:first-child .select2-selection--single'); await p.keyboard.type('admin', { delay: 40 }); await sleep(1500); await p.keyboard.press('Escape');
	await p.click('#ubdwp_select_all');
	await p.click('.ubdwp-delete-button');
	await p.waitForFunction(() => document.querySelector('#ubdwp_confirm_modal').open && /Selected users/.test(document.querySelector('#ubdwp_delete_summary').innerText), { timeout: 30000 });
	console.log('dialog', (await p.$eval('#ubdwp_delete_summary', e => e.innerText)).replace(/\n/g, ' | '));
	await p.click('#ubdwp_cancel_delete'); await idle();
	await p.click('.ubdwp-previous-step'); await sleep(300);
	await p.evaluate(() => jQuery('#ubdwp_filter_type').val('find_users_by_woocommerce_filters').trigger('change'));
	await p.click('.ubdwp-filter-woocommerce .select2-selection--multiple'); await p.keyboard.type('a', { delay: 40 }); await sleep(1500); await p.keyboard.press('Escape');

	for (const slug of ['ubdwp_admin_jobs', 'ubdwp_admin_logs', 'ubdwp_admin_settings', ...(process.env.PRO_PAGES ? process.env.PRO_PAGES.split(',') : [])]) {
		await p.goto(BASE + slug, { waitUntil: 'networkidle2' }); await idle();
	}
	await p.evaluate(() => { const i = document.querySelector('.dt-search input'); });
	await p.goto(BASE + 'ubdwp_admin_logs', { waitUntil: 'networkidle2' }); await idle();
	await p.type('.dt-search input', 'js72'); await idle();

	const uniq = [...new Set(migrate)].filter(w => /P:users-bulk-delete-with-preview/.test(w));
	console.log('all migrate warnings:', migrate.length);
	console.log('\nJQMIGRATE warnings from our plugins: ' + uniq.length + '\n ' + uniq.join('\n '));
	console.log('\nconsole errors: ' + errors.length + '\n ' + [...new Set(errors)].join('\n '));
	await b.close();
})().catch(e => { console.error('crashed', e.message); process.exit(1); });
