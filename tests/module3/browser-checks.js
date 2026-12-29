// Module 3 browser checks: JavaScript behaviour, QR decoding, CSP errors and mobile layout (17 checks).
//
// Run AFTER tests/module3/run.php, against the same QA portal: it uses that run's QA fixtures (QA9001,
// QA-IOT-03 and QA-IOT-04). The tools are not project dependencies; install them in a scratch folder:
//     npm install puppeteer-core pngjs jsqr
//     NODE_PATH=<scratch>/node_modules node tests/module3/browser-checks.js [output-folder]
// Environment: MYFKLAB_TEST_URL (default http://127.0.0.1:8010/index.php) and BROWSER_PATH (Edge or Chrome).
const puppeteer = require('puppeteer-core');
const fs = require('fs');
const BASE = process.env.MYFKLAB_TEST_URL || 'http://127.0.0.1:8010/index.php';
const OUT = process.argv[2] || 'module3-browser-output'; fs.mkdirSync(OUT, { recursive: true });
const results = []; const problems = [];
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
async function check(id, title, fn) {
  try { const d = await fn(); results.push([id, title, 'PASS', d || '']); }
  catch (e) { results.push([id, title, 'FAIL', e.message]); }
  const r = results.at(-1); console.log(r[0], r[2], r[1], '—', r[3]);
}
const expect = (c, m) => { if (!c) throw new Error(m); };
const local = (d) => new Date(d - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16);
async function session(browser, id, width = 1366) {
  const ctx = await browser.createBrowserContext();
  const p = await ctx.newPage();
  await p.setViewport({ width, height: 900 });
  p.on('console', (m) => { if (m.type() === 'error' && !/favicon/.test(m.location()?.url ?? '')) problems.push(`${id} ${p.url()}: ${m.text()}`); });
  p.on('pageerror', (e) => problems.push(`${id} ${p.url()} pageerror: ${e.message}`));
  await p.goto(BASE + '?page=login');
  await p.type('#identifier', id); await p.type('#password', 'MyFKLab2026!');
  await Promise.all([p.waitForNavigation(), p.click('.auth-submit')]);
  return { ctx, p };
}
(async () => {
  const browser = await puppeteer.launch({ executablePath: process.env.BROWSER_PATH || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
  const { p: s } = await session(browser, 'QA9001');
  const start = new Date(Date.now() + 80 * 86400000); start.setHours(10, 0, 0, 0);
  const end = new Date(start.getTime() + 3 * 3600000);
  let reference = '';

  await check('B01', 'Return before pickup is flagged in the browser', async () => {
    await s.goto(BASE + '?page=equipment', { waitUntil: 'networkidle0' });
    await s.$eval('#start', (el, v) => { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); }, local(end));
    await s.$eval('#end', (el, v) => { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); }, local(start));
    const message = await s.$eval('#end', (el) => el.validationMessage);
    expect(message.includes('after the pickup'), 'validation message: ' + message);
    return message;
  });
  await check('B02', 'Choosing dates refreshes availability in place and keeps selections', async () => {
    await s.goto(BASE + '?page=equipment&q=QA-IOT', { waitUntil: 'networkidle0' });
    await s.$eval('#start', (el, v) => { el.value = v; el.dispatchEvent(new Event('change', { bubbles: true })); }, local(start));
    await s.$eval('#end', (el, v) => { el.value = v; el.dispatchEvent(new Event('change', { bubbles: true })); }, local(end));
    await s.waitForSelector('#borrow-form', { timeout: 5000 });
    expect(s.url().includes('start='), 'URL not updated: ' + s.url());
    await s.click('input[name="equipment_ids[]"][value="953"]');
    await s.click('input[name="equipment_ids[]"][value="954"]');
    const bar = await s.$eval('.selection-bar', (el) => !el.hidden && el.textContent.replace(/\s+/g, ' ').trim());
    expect(bar && bar.includes('2 units selected'), 'selection bar: ' + bar);
    return bar;
  });
  await check('B03', 'Review modal lists the request before it is sent; double clicks send one request', async () => {
    await s.type('#purpose', 'QA browser test request');
    await s.click('#borrow-form [type="submit"]');
    await s.waitForSelector('.modal.show', { visible: true, timeout: 5000 });
    const text = await s.$eval('.modal.show .modal-body', (el) => el.textContent.replace(/\s+/g, ' '));
    expect(text.includes('QA-IOT-03') && text.includes('QA-IOT-04') && text.includes('QA browser test request'), 'modal: ' + text);
    await s.screenshot({ path: `${OUT}/review-modal.png` });
    await Promise.all([s.waitForNavigation(), s.evaluate(() => { const b = document.querySelector('.modal.show .btn-primary'); b.click(); b.click(); })]);
    reference = new URL(s.url()).searchParams.get('reference');
    expect(/^BR-[0-9A-F]{16}$/.test(reference || ''), 'landed on ' + s.url());
    return `${text.trim().slice(0, 80)}… → ${reference}`;
  });
  await check('B04', 'The QR code decodes to the record address; it can be downloaded', async () => {
    await s.waitForSelector('canvas[data-drawn="1"]');
    // Decode outside the page (the portal's CSP rightly blocks injected scripts): read the canvas pixels as PNG.
    const dataUrl = await s.$eval('canvas[data-qr]', (c) => c.toDataURL('image/png'));
    const { PNG } = require('pngjs');
    const png = PNG.sync.read(Buffer.from(dataUrl.split(',')[1], 'base64'));
    const decoded = require('jsqr')(new Uint8ClampedArray(png.data), png.width, png.height)?.data;
    expect(decoded && decoded.includes('page=loans') && decoded.includes('reference=' + reference), 'decoded: ' + decoded);
    const client = await s.createCDPSession();
    const dir = require('path').resolve(OUT, 'downloads'); fs.mkdirSync(dir, { recursive: true });
    await client.send('Page.setDownloadBehavior', { behavior: 'allow', downloadPath: dir });
    await s.click('[data-qr-download]'); await sleep(1500);
    expect(fs.existsSync(`${dir}/${reference}.png`), 'no downloaded PNG');
    return `decoded ${decoded}; downloaded ${reference}.png`;
  });
  await check('B05', 'Cancel asks for confirmation in a modal', async () => {
    await s.click('form[data-confirm] .btn-outline-danger');
    await s.waitForSelector('.modal.show', { visible: true });
    const title = await s.$eval('.modal.show .modal-title', (el) => el.textContent);
    await s.click('.modal.show [data-bs-dismiss="modal"].btn'); await sleep(500);
    expect(new URL(s.url()).searchParams.get('reference') === reference, 'navigated away after Go back');
    return `"${title}"; Keep request leaves it unchanged`;
  });

  const { p: t } = await session(browser, 'FKST001');
  await check('B06', 'Checkout stays disabled until the student and every unit are verified', async () => {
    await t.goto(`${BASE}?page=loans&reference=${reference}`, { waitUntil: 'networkidle0' });
    const disabled = async () => t.$eval('form[data-checkout] [type="submit"]', (b) => b.disabled);
    expect(await disabled(), 'enabled before verification');
    const hint = await t.$eval('form[data-checkout] [data-ready-hint]', (el) => el.textContent.trim());
    expect(/tick the student card and \d+ more units? in step 1/i.test(hint), 'no reason shown beside the greyed-out button: ' + hint);
    await t.click('form[data-checkout] [name="identity_checked"]');
    expect(await disabled(), 'enabled with identity only');
    await t.click('[data-verify-all]');
    expect(!(await disabled()), 'still disabled after verifying all');
    const progress = await t.$eval('.verify-progress', (el) => el.textContent);
    const after = await t.$eval('form[data-checkout] [data-ready-hint]', (el) => el.textContent.trim());
    expect(after === '', 'reason still shown when ready: ' + after);
    return `${progress}; before ticking: "${hint}"`;
  });
  await check('B07', 'Changing the deadline requires the agreement checkbox', async () => {
    const hiddenBefore = await t.$eval('.deadline-agreement', (el) => el.hidden);
    const later = local(new Date(end.getTime() + 3600000));
    await t.$eval('[name="expected_return"]', (el, v) => { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); }, later);
    const state = await t.$eval('[name="deadline_agreed"]', (el) => ({ shown: !el.closest('.deadline-agreement').hidden, required: el.required }));
    expect(hiddenBefore && state.shown && state.required, JSON.stringify({ hiddenBefore, ...state }));
    await t.$eval('[name="expected_return"]', (el) => { el.value = el.dataset.requested; el.dispatchEvent(new Event('input', { bubbles: true })); });
    return 'hidden while unchanged; shown and required when changed';
  });
  await check('B16', 'Saving a pickup correction keeps the checkout ticks and revised deadline', async () => {
    const later = local(new Date(end.getTime() + 3600000));
    await t.$eval('[name="expected_return"]', (el, v) => { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); }, later);
    await t.click('[name="deadline_agreed"]');
    await t.click('details.desk-form summary');
    const corrected = local(new Date(start.getTime() + 30 * 60000));
    await t.$eval('[name="start"]', (el, v) => { el.value = v; }, corrected);
    await Promise.all([t.waitForNavigation(), t.click('details.desk-form [type="submit"]')]);
    const flash = await t.$eval('.notice', (el) => el.textContent.trim());
    const state = await t.$eval('form[data-checkout]', (f) => ({
      identity: f.querySelector('[name="identity_checked"]').checked,
      units: [...f.querySelectorAll('.verify-unit')].every((u) => u.checked),
      deadline: f.querySelector('[name="expected_return"]').value,
      agreed: f.querySelector('[name="deadline_agreed"]').checked,
      ready: !f.querySelector('[type="submit"]').disabled,
    }));
    expect(state.identity && state.units && state.deadline === later && state.agreed && state.ready, `${flash} ${JSON.stringify(state)}`);
    await t.$eval('[name="expected_return"]', (el) => { el.value = el.dataset.requested; el.dispatchEvent(new Event('input', { bubbles: true })); });
    return `${flash} Ticks, deadline ${later} and agreement kept; checkout ready`;
  });
  await check('B08', 'Checkout confirms in a modal and records the pickup', async () => {
    await t.click('form[data-checkout] [type="submit"]');
    await t.waitForSelector('.modal.show', { visible: true });
    await Promise.all([t.waitForNavigation(), t.click('.modal.show .btn-primary')]);
    const flash = await t.$eval('.notice', (el) => el.textContent.trim());
    expect(flash.includes('checkout recorded'), flash);
    return flash;
  });
  await check('B09', 'Inspection form: selection enables fields and damage needs a note', async () => {
    const submit = 'form[data-inspection] [type="submit"]';
    expect(await t.$eval(submit, (b) => b.disabled), 'enabled with nothing selected');
    await t.click('[data-select-all]');
    const label = await t.$eval(submit, (b) => b.textContent);
    expect(label.includes('2 items'), 'label ' + label);
    const select = '[data-inspection-row] select';
    await t.select(select, 'MINOR_DAMAGE');
    const note = await t.$eval('[data-inspection-row] input[type="text"]', (el) => ({ required: el.required, placeholder: el.placeholder }));
    const hint = await t.$eval('[data-inspection-row] .condition-hint', (el) => el.textContent);
    expect(note.required && note.placeholder === 'Required: describe the damage', JSON.stringify(note));
    await t.select(select, 'MISSING');
    const missing = await t.$eval('[data-inspection-row] input[type="text"]', (el) => el.placeholder);
    expect(missing === 'Required: when and where it was last seen', 'missing placeholder ' + missing);
    await t.click('.inspect-select');
    const off = await t.$eval(select, (el) => el.disabled);
    expect(off, 'condition still enabled after unselecting');
    return `${label}; note required for damage; hint "${hint}"; missing asks where it was last seen`;
  });
  await check('B10', 'Partial return through the browser', async () => {
    await t.select('[data-inspection-row]:nth-child(2) select', 'GOOD');
    await t.click(`form[data-inspection] [type="submit"]`);
    await t.waitForSelector('.modal.show', { visible: true });
    await Promise.all([t.waitForNavigation(), t.click('.modal.show .btn-primary')]);
    const flash = await t.$eval('.notice', (el) => el.textContent.trim());
    expect(flash.includes('still on loan'), flash);
    const history = await t.$$eval('.history-list li', (li) => li.map((x) => x.querySelector('strong').textContent));
    return `${flash} History: ${history.join(' → ')}`;
  });

  await check('B11', 'Dashboard charts draw and show tooltips on hover and focus', async () => {
    await s.goto(BASE + '?page=borrowing-dashboard', { waitUntil: 'networkidle0' });
    const svgs = await s.$$eval('.chart-canvas svg', (x) => x.length);
    expect(svgs >= 2, svgs + ' charts');
    const bar = await s.$('.chart-mark');
    await bar.hover();
    const tip = await s.$eval('.chart-tooltip', (el) => !el.hidden && el.textContent);
    expect(tip, 'no tooltip');
    await s.focus('.chart-canvas[data-chart="line"]');
    await s.keyboard.press('ArrowLeft');
    const lineTip = await s.$eval('.chart-canvas[data-chart="line"] .chart-tooltip', (el) => !el.hidden && el.textContent);
    const meterHidden = await s.$$eval('.report-chart > ul', (u) => u.every((x) => x.hidden));
    await s.screenshot({ path: `${OUT}/dashboard-tooltip.png`, fullPage: true });
    expect(lineTip && meterHidden, `line tooltip ${lineTip}, meters hidden ${meterHidden}`);
    return `${svgs} SVG charts; bar tooltip "${tip}"; line tooltip "${lineTip}"`;
  });
  await check('B12', 'Live deadline countdown text', async () => {
    const texts = await s.$$eval('[data-deadline]', (x) => x.map((e) => e.textContent.trim()));
    expect(texts.length && texts.every((x) => /^(Due in|Overdue by) /.test(x)), JSON.stringify(texts));
    return texts.join('; ');
  });
  await check('B13', 'Period filter submits on change', async () => {
    await Promise.all([s.waitForNavigation(), s.$eval('#from', (el) => { el.value = '2026-06-01'; el.dispatchEvent(new Event('change', { bubbles: true })); })]);
    expect(s.url().includes('from=2026-06-01'), s.url());
    return s.url().split('?')[1];
  });

  await check('B17', 'The same three borrowing tabs on every student page show where the student is', async () => {
    const seen = [];
    for (const pg of ['equipment', 'loans', 'borrowing-dashboard']) {
      await s.goto(`${BASE}?page=${pg}`, { waitUntil: 'networkidle0' });
      const tabs = await s.$$eval('.borrowing-tabs a', (a) => a.map((x) => ({ text: x.textContent.trim(), current: x.getAttribute('aria-current') === 'page', href: x.getAttribute('href') })));
      const current = tabs.filter((x) => x.current);
      expect(tabs.length === 3 && current.length === 1 && current[0].href.includes(`page=${pg}`), `${pg}: ${JSON.stringify(tabs)}`);
      seen.push(current[0].text);
    }
    await Promise.all([s.waitForNavigation(), s.click('.borrowing-tabs a[href*="page=loans"]')]);
    expect(new URL(s.url()).searchParams.get('page') === 'loans', 'My requests tab did not open the requests page');
    return `current tab on each page: ${seen.join(' → ')}; My requests tab opens the list`;
  });

  await check('B14', 'Mobile width: Module 3 pages fit without sideways scrolling', async () => {
    const out = [];
    for (const [who, pages] of [['QA9001', ['equipment', 'loans', `loans&reference=${reference}`, 'borrowing-dashboard', 'dashboard']], ['FKST001', ['loans', `loans&reference=${reference}`, 'dashboard']]]) {
      const { p, ctx } = await session(browser, who, 390);
      for (const pg of pages) {
        await p.goto(`${BASE}?page=${pg}`, { waitUntil: 'networkidle0' }); await sleep(300);
        const over = await p.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        await p.screenshot({ path: `${OUT}/mobile-${who}-${pg.replace(/[&=]/g, '_').slice(0, 40)}.png`, fullPage: true });
        out.push(`${who}:${pg.split('&')[0]}=${over}px`);
        expect(over <= 0, `${who} ${pg} overflows by ${over}px`);
      }
      await ctx.close();
    }
    return out.join(', ');
  });
  await check('B15', 'No script errors or security-policy violations on any visited page', async () => {
    expect(problems.length === 0, problems.join(' | '));
    return 'none';
  });
  const version = await browser.version();
  await browser.close();
  fs.writeFileSync(`${OUT}/results.json`, JSON.stringify({ at: new Date().toString(), results }, null, 2));
  const passed = results.filter((r) => r[2] === 'PASS').length;
  fs.writeFileSync(`${OUT}/results.md`, ['# Module 3 browser checks', '', `- Run at: ${new Date().toString()}`, `- Portal: ${BASE}`,
    `- Browser: ${version} (headless)`, `- ${results.length} checks: ${passed} PASS, ${results.length - passed} FAIL`, '',
    '| ID | Check | Result | Evidence |', '| --- | --- | --- | --- |',
    ...results.map(([id, title, result, detail]) => `| ${id} | ${title} | **${result}** | ${String(detail).replace(/\|/g, '\\|')} |`)].join('\n') + '\n');
  const fails = results.filter((r) => r[2] !== 'PASS').length;
  console.log(`\n${results.length} browser checks, ${results.length - fails} PASS, ${fails} FAIL`);
})();
