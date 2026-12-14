// Browser test (needs the Pro add-on with its features on, see run.sh): forum scenario: delete users found by "Find users" filters, then "New search" must keep the filter type and values;
// "Save these filters" (Pro) must open the save dialog on the results step and save the filter.
const fs = require('fs'), path = require('path'), puppeteer = require('puppeteer-core');
const cookies = JSON.parse(fs.readFileSync(process.env.AUTH_JSON, 'utf8'));
const SITE = 'https://test-wordpress.test', PAGE = SITE + '/wp-admin/admin.php?page=ubdwp_admin';
const sleep = ms => new Promise(r => setTimeout(r, ms));
const results = [];
const ok = (n, c, i = '') => results.push([c ? 'ok' : 'FAIL', n, c ? '' : i]);
(async () => {
	const b = await puppeteer.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true, acceptInsecureCerts: true, args: ['--ignore-certificate-errors', '--lang=en-US'] });
	const p = await b.newPage();
	await p.setViewport({ width: 1440, height: 1000 });
	await p.setCookie(...Object.entries(cookies).map(([name, value]) => ({ name, value, domain: 'test-wordpress.test', path: '/', secure: true, httpOnly: true })));
	const errors = [];
	p.on('pageerror', e => errors.push(e.message));
	p.on('console', m => { if (m.type() === 'error' && !/favicon|freemius/i.test(m.text())) errors.push(m.text()); });
	const idle = async () => { await sleep(400); await p.waitForFunction(() => jQuery.active === 0 && !jQuery('#ubdwp_page_loader').is(':visible'), { timeout: 60000 }); await sleep(300); };

	await p.goto(PAGE, { waitUntil: 'networkidle2' });
	// Find users: email ends with + a Pro spam-signs checkbox left off, so the type is "Find users"
	await p.evaluate(() => {
		jQuery('#ubdwp_filter_type').val('find_users').trigger('change');
		jQuery('#ubdwp_user_email_equal').val('endswith_str').trigger('change');
		jQuery('#ubdwp_user_email').val('@ns262b.example.test');
	});
	const spamGroup = () => p.evaluate(() => { const $row = jQuery('#ubdwpp_spam_disposable').closest('tr'); const $head = $row.prevAll('tr.ubdwp-filter-group').first(); return { header: $head.is(':visible'), title: $head.text().trim().slice(0, 40), collapsed: $row.hasClass('ubdwp-group-collapsed') }; });
	const g1 = await spamGroup(); console.log('spam group before', JSON.stringify(g1));
	const spamVisibleBefore = g1.header && /Spam/.test(g1.title);
	ok('Pro spam filters visible with "Find users"', spamVisibleBefore);
	await p.click('.ubdwp-preview-button'); await idle();
	ok('preview finds the 3 users', 3 === await p.$$eval('#ubdwp_user_table tbody tr', t => t.length));
	await p.click('#ubdwp_select_all');
	await p.click('.ubdwp-delete-button');
	await p.waitForFunction(() => document.querySelector('#ubdwp_confirm_modal').open && /Selected users/.test(document.querySelector('#ubdwp_delete_summary').innerText), { timeout: 30000 });
	await p.click('#ubdwp_confirm_delete');
	await p.waitForFunction(() => jQuery('#ubdwp_step_3').is(':visible'), { timeout: 60000 });
	await sleep(500);
	const step3 = await p.evaluate(() => ({
		heading: jQuery('#ubdwp_user_delete_success_heading').text().trim(),
		newSearch: jQuery('.ubdwp-new-search').is(':visible'),
		save: jQuery('#ubdwp_step_3 .ubdwpp-save-filter').is(':visible'),
	}));
	ok('step 3: deletion succeeded', /3/.test(step3.heading), step3.heading);
	ok('step 3: "New search" button visible', step3.newSearch);
	ok('step 3: Pro "Save these filters" button visible', step3.save);
	await p.screenshot({ path: path.join(process.env.OUT_DIR, 'step3.png') });

	// Pro: save the filters from the results step
	await p.click('#ubdwp_step_3 .ubdwpp-save-filter');
	await p.waitForFunction(() => document.querySelector('#ubdwpp_save_dialog').open, { timeout: 15000 }).catch(() => {});
	const dlg = await p.evaluate(() => { const d = document.querySelector('#ubdwpp_save_dialog'); const r = d.getBoundingClientRect(); return { open: d.open, visible: r.width > 0 && r.height > 0, inPage: !!d.closest('.ubdwp-page') }; });
	ok('save dialog opens and is visible on step 3', dlg.open && dlg.visible, JSON.stringify(dlg));
	await p.screenshot({ path: path.join(process.env.OUT_DIR, 'dialog.png') });
	await p.type('#ubdwpp_saved_filter_name', 'NS262 test filter');
	await p.click('.ubdwpp-save-dialog-confirm'); await idle();
	const saved = await p.evaluate(() => ({
		closed: !document.querySelector('#ubdwpp_save_dialog').open,
		notice: jQuery('#ubdwp_notices .notice:visible').text().trim().slice(0, 120),
		inPicker: jQuery('#ubdwpp_saved_filter option').filter((i, o) => /NS262 test filter/.test(o.textContent)).length,
	}));
	ok('filter saved: dialog closed, visible notice, in the picker', saved.closed && saved.notice.length > 0 && saved.inPicker === 1, JSON.stringify(saved));

	// New search keeps the type and values
	await p.click('.ubdwp-new-search'); await sleep(400);
	const back = await p.evaluate(() => ({
		step1: jQuery('#ubdwp_step_1').is(':visible'),
		step3: jQuery('#ubdwp_step_3').is(':visible'),
		type: jQuery('#ubdwp_filter_type').val(),
		email: jQuery('#ubdwp_user_email').val(),
		
		icon: jQuery('.ubdwp-step-icon.is-active').text().trim(),
	}));
	ok('New search: back on step 1', back.step1 && !back.step3 && back.icon === '1', JSON.stringify(back));
	ok('New search: filter type and values kept', back.type === 'find_users' && back.email === '@ns262b.example.test', JSON.stringify(back));
	const g2 = await spamGroup(); console.log('spam group after', JSON.stringify(g2));
	ok('New search: Pro "Spam signs" group still visible', g2.header && /Spam/.test(g2.title), JSON.stringify(g2));
	await p.click('.ubdwp-preview-button'); await idle();
	const again = await p.evaluate(() => ({ step1: jQuery('#ubdwp_step_1').is(':visible'), notice: (jQuery('#ubdwp_form_message').text() + jQuery('#ubdwp_notices').text()).trim().slice(0, 100) }));
	ok('preview again works (deleted users are gone)', again.step1 && /No users/i.test(again.notice), JSON.stringify(again));

	// Clean up the saved filter through the picker
	p.on('dialog', d => d.accept());
	await p.evaluate(() => { const o = jQuery('#ubdwpp_saved_filter option').filter((i, o) => /NS262 test filter/.test(o.textContent)); jQuery('#ubdwpp_saved_filter').val(o.val()).trigger('change'); });
	await p.click('.ubdwpp-delete-filter'); await idle();
	ok('test saved filter deleted', 0 === await p.evaluate(() => jQuery('#ubdwpp_saved_filter option').filter((i, o) => /NS262 test filter/.test(o.textContent)).length));
	ok('no JavaScript errors', errors.length === 0, errors.join(' | '));
	for (const r of results) console.log(r[0].padEnd(5), r[1], r[2] ? ' -> ' + r[2] : '');
	console.log(`RESULT: ${results.filter(r => r[0] === 'ok').length} passed, ${results.filter(r => r[0] !== 'ok').length} failed`);
	await b.close();
})().catch(e => { console.error('crashed', e.message); for (const r of results) console.log(r[0].padEnd(5), r[1], r[2] ? ' -> ' + r[2] : ''); process.exit(1); });
