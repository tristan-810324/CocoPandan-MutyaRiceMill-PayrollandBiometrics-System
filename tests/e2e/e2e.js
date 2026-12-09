// Browser end-to-end checks for Mutya Rice Mill, run against the test server (mutya_test only).
// Uses the real login form and the real pages. Usage: node e2e.js
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const BASE = process.env.MUTYA_BASE_URL || 'http://127.0.0.1:8099';
const PASS = 'Test-pass-123!';
const SHOTS = path.join(__dirname, 'output', 'screenshots');
fs.mkdirSync(SHOTS, { recursive: true });

const results = [];
function record(name, ok, detail = '') {
  results.push({ name, ok, detail });
  console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${detail ? '  -- ' + detail : ''}`);
}

// The app asks before risky actions with its own modal (#confirm-dialog), not window.confirm.
// Click its OK button and wait for the form submission to start.
async function confirmModal(page) {
  const ok = page.locator('#confirm-dialog [data-confirm-ok]');
  await ok.waitFor({ state: 'visible', timeout: 5000 });
  // Wait for the POST and its redirect to finish, so the next goto does not abort it
  await Promise.all([page.waitForNavigation({ waitUntil: 'load', timeout: 15000 }), ok.click()]);
}

async function login(page, email, password = PASS) {
  await page.goto(BASE + '/auth/login.php');
  await page.fill('input[name=email]', email);
  await page.fill('input[name=password]', password);
  await Promise.all([
    page.waitForLoadState('domcontentloaded'),
    page.click('form.auth-form button[type=submit]'),
  ]);
}

/** Checks a loaded page for server errors and untranslated keys. */
async function checkPage(page, label) {
  const html = await page.content();
  const serverError = /Something went wrong|Fatal error|Stack trace|ErrorException|Parse error/i.test(html);
  const raw = [...html.matchAll(/>([a-z][a-z0-9_]*\.[a-z0-9_.]+)</g)].map((m) => m[1]).filter((k) => !/\.(php|css|js|png)$/.test(k));
  record(`${label}: no server error`, !serverError);
  record(`${label}: no raw translation keys`, raw.length === 0, raw.slice(0, 5).join(', '));
  return !serverError;
}

async function shot(page, name) {
  await page.screenshot({ path: path.join(SHOTS, name + '.png'), fullPage: true });
}

(async () => {
  const browser = await chromium.launch();
  const context = await browser.newContext({ acceptDownloads: true, viewport: { width: 1280, height: 900 } });
  const page = await context.newPage();
  const consoleErrors = [];
  page.on('pageerror', (e) => consoleErrors.push(String(e)));

  // 1. Login form rejects a wrong password and does not sign in
  await login(page, 'owner@test.local', 'wrong-password-123');
  record('wrong password is refused', (await page.content()).includes('auth-alert') || page.url().includes('login.php'));
  await shot(page, '01-login-error');

  // 2. Each role signs in and lands on its home page
  const roles = [
    { label: 'owner', email: 'owner@test.local', home: '/owner/index.php' },
    { label: 'admin', email: 'ana.admin@test.local', home: '/admin/index.php' },
    { label: 'finance', email: 'fe.finance@test.local', home: '/finance/index.php' },
    { label: 'employee', email: 'juan@test.local', home: '/employee/index.php' },
  ];
  for (const r of roles) {
    await login(page, r.email);
    const landed = page.url();
    record(`${r.label} signs in and lands on home`, landed.includes(r.home) || landed.includes('/' + r.home.split('/')[1] + '/'), landed.replace(BASE, ''));
    await checkPage(page, `${r.label} home`);
    await shot(page, `02-${r.label}-home`);
    // Sign out through the logout link if it exists, otherwise clear the session
    await context.clearCookies();
  }

  // 3. Owner walks every nav page and checks each one loads
  await login(page, 'owner@test.local');
  const ownerPages = [
    '/owner/approvals.php', '/owner/team.php', '/owner/settings.php', '/rates.php',
    '/reports.php', '/audit.php', '/help.php', '/admin/employees.php', '/admin/attendance.php',
    '/admin/leave.php', '/admin/schedule.php', '/admin/devices.php', '/admin/holidays.php',
    '/admin/cash-advances.php', '/admin/announcements.php', '/admin/setup.php',
    '/finance/payroll.php', '/finance/pay-profiles.php', '/finance/gov-forms.php', '/profile.php', '/notifications.php',
  ];
  for (const p of ownerPages) {
    const resp = await page.goto(BASE + p);
    const status = resp ? resp.status() : 0;
    record(`owner opens ${p}`, status === 200, `HTTP ${status}`);
    if (status === 200) await checkPage(page, `owner ${p}`);
  }
  await shot(page, '03-owner-audit');
  await page.goto(BASE + '/audit.php');

  // 4. Owner downloads a report as PDF and as Excel
  await page.goto(BASE + '/reports.php?report=attendance_summary');
  const [pdfDl] = await Promise.all([
    page.waitForEvent('download', { timeout: 15000 }).catch(() => null),
    page.click('a:has-text("PDF")').catch(() => {}),
  ]);
  record('owner downloads attendance summary PDF', !!pdfDl, pdfDl ? pdfDl.suggestedFilename() : 'no download');
  await page.goto(BASE + '/reports.php?report=payroll_register');
  const [xlsxDl] = await Promise.all([
    page.waitForEvent('download', { timeout: 15000 }).catch(() => null),
    page.click('a:has-text("Excel")').catch(() => {}),
  ]);
  record('owner downloads payroll register Excel', !!xlsxDl, xlsxDl ? xlsxDl.suggestedFilename() : 'no download');

  // 5. Owner saves settings (writes the same value back, so nothing real changes)
  await page.goto(BASE + '/owner/settings.php');
  const grace = await page.inputValue('input[name=grace_minutes]');
  await page.click('form[action*="settings.php"] button[type=submit]');
  await page.waitForLoadState('domcontentloaded');
  const saved = (await page.content()).includes('Settings saved') || (await page.content()).includes('Na-save ang settings');
  record('owner saves settings', saved, 'grace_minutes=' + grace);

  // 6. Owner rejects an out-of-range setting
  await page.goto(BASE + '/owner/settings.php');
  await page.fill('input[name=grace_minutes]', '999');
  await page.click('form[action*="settings.php"] button[type=submit]');
  await page.waitForLoadState('domcontentloaded');
  const rejected = (await page.content()).includes('not valid') || (await page.content()).includes('hindi tamang');
  record('out-of-range setting is refused', rejected);
  await shot(page, '04-owner-settings-error');

  // 7. Admin posts an announcement
  await context.clearCookies();
  await login(page, 'ana.admin@test.local');
  await page.goto(BASE + '/admin/announcements.php');
  const title = 'E2E test ' + Date.now();
  await page.fill('input[name=title]', title);
  await page.fill('textarea[name=body]', 'Automated browser test announcement.');
  await page.click('form[action*="announcements.php"] button[type=submit]');
  await page.waitForLoadState('domcontentloaded');
  record('admin posts an announcement', (await page.content()).includes(title));
  await shot(page, '05-admin-announcements');

  // 8. Admin cannot open owner-only pages
  const ownerOnly = await page.goto(BASE + '/owner/team.php');
  record('admin is blocked from owner team page', ownerOnly && ownerOnly.status() === 403, 'HTTP ' + (ownerOnly ? ownerOnly.status() : '?'));
  const ownerOnly2 = await page.goto(BASE + '/owner/settings.php');
  record('admin is blocked from owner settings page', ownerOnly2 && ownerOnly2.status() === 403, 'HTTP ' + (ownerOnly2 ? ownerOnly2.status() : '?'));

  // 9. Finance opens the payroll period and the period page
  await context.clearCookies();
  await login(page, 'fe.finance@test.local');
  await page.goto(BASE + '/finance/payroll.php');
  const periodLink = await page.$('a[href*="finance/period.php"]');
  record('finance sees payroll periods', !!periodLink);
  if (periodLink) {
    await periodLink.click();
    await page.waitForLoadState('domcontentloaded');
    await checkPage(page, 'finance period');
    await shot(page, '06-finance-period');
  }

  // 10. Employee sees the help page and only its own pages
  await context.clearCookies();
  await login(page, 'juan@test.local');
  const empHelp = await page.goto(BASE + '/help.php');
  record('employee opens help', empHelp && empHelp.status() === 200);
  const empAudit = await page.goto(BASE + '/audit.php');
  record('employee is blocked from audit log', empAudit && empAudit.status() === 403, 'HTTP ' + (empAudit ? empAudit.status() : '?'));
  await checkPage(page, 'employee help');
  await shot(page, '07-employee-help');

  // 11. Language toggle on the login page switches to Tagalog (signed out first)
  await context.clearCookies();
  await page.goto(BASE + '/auth/login.php');
  await page.click('button[name=lang][value=tl]');
  await page.waitForLoadState('domcontentloaded');
  const htmlLang = await page.getAttribute('html', 'lang');
  record('login page switches to Tagalog', htmlLang === 'tl' && (await page.content()).includes('Maligayang pagbabalik'), 'html lang=' + htmlLang);
  await checkPage(page, 'login in Tagalog');
  await shot(page, '08-login-tl');
  await page.click('button[name=lang][value=en]');
  await page.waitForLoadState('domcontentloaded');

  // ---------------------------------------------------------------
  // Flows: data actually changes and the change shows up for the other roles
  // ---------------------------------------------------------------

  // 12. Biometric punch through the bridge endpoint shows on the employee's home page
  const bridgeKey = 'TEST-BRIDGE-KEY-0123456789abcdef';
  const today = new Date();
  const ymd = today.toISOString().slice(0, 10);
  const punchTime = ymd + ' 07:04:00';
  const api = await context.request.post(BASE + '/api/bridge.php', {
    headers: { Authorization: 'Bearer ' + bridgeKey, 'Content-Type': 'application/json' },
    data: { serial: 'ZK-TEST-1', heartbeat: { last_seen: punchTime, failed_reads: 0 }, punches: [{ pin: '5', time: punchTime, verify: 'fp' }] },
  });
  const apiBody = await api.json().catch(() => ({}));
  // "already" means an identical punch was stored by an earlier run, which is also a success (the bridge is idempotent)
  record('bridge accepts a punch from the device', api.status() === 200 && apiBody.results && ['applied', 'already'].includes(apiBody.results[0]), JSON.stringify(apiBody.results || apiBody));
  const badKey = await context.request.post(BASE + '/api/bridge.php', { headers: { Authorization: 'Bearer nope-nope-nope-nope-nope' }, data: {} });
  record('bridge refuses a wrong key', badKey.status() === 401, 'HTTP ' + badKey.status());

  // 13. Employee sees the punch on the home page after the device sends it
  await context.clearCookies();
  await login(page, 'juan@test.local');
  await page.goto(BASE + '/employee/index.php');
  const homeHtml = await page.content();
  record('employee home shows the biometric punch', homeHtml.includes('07:04') || homeHtml.includes('7:04'), 'looking for 7:04');
  await shot(page, '09-employee-after-punch');

  // 14. Employee files a vacation leave request
  await page.goto(BASE + '/employee/leave.php?tab=file');
  // 11 days ahead (meets the 3-day notice), moved forward to a Monday-Friday so it is not a rest day (juan's rest days are Sat/Sun)
  const leaveDay = new Date(Date.now() + 11 * 86400000);
  while (leaveDay.getUTCDay() === 0 || leaveDay.getUTCDay() === 6) leaveDay.setUTCDate(leaveDay.getUTCDate() + 1);
  const future = leaveDay.toISOString().slice(0, 10);
  const leaveForm = page.locator('form[data-leave-form]');
  const typeValue = await leaveForm.locator('select[name=leave_type_id] option').nth(1).getAttribute('value');
  await leaveForm.locator('select[name=leave_type_id]').selectOption(typeValue);
  await leaveForm.locator('input[name=start_date]').fill(future);
  await leaveForm.locator('input[name=end_date]').fill(future);
  await leaveForm.locator('textarea[name=reason]').fill('E2E test leave request');
  await leaveForm.locator('button[type=submit]').click();
  await page.waitForLoadState('domcontentloaded');
  // The "mine" tab lists requests by date (the reason is not shown there), so look for the formatted date
  await page.goto(BASE + '/employee/leave.php?tab=mine');
  const afterLeave = await page.content();
  const mon = leaveDay.toLocaleString('en-US', { month: 'short', timeZone: 'UTC' });
  const shownDate = `${mon} ${leaveDay.getUTCDate()}, ${leaveDay.getUTCFullYear()}`;
  record('employee leave request is saved and listed', afterLeave.includes(shownDate), shownDate);
  await shot(page, '10-employee-leave');

  // 15. Payroll cycle: finance computes, submits; owner approves; finance releases; employee sees the payslip
  await context.clearCookies();
  await login(page, 'fe.finance@test.local');
  await page.goto(BASE + '/finance/payroll.php');
  const periodHref = await page.getAttribute('a[href*="finance/period.php"]', 'href');
  record('finance can open a payroll period', !!periodHref, periodHref || 'no period');
  if (periodHref) {
    await page.goto(new URL(periodHref, BASE).href);
    await page.click('form[action*="period.php"] button:has-text("Compute"), form[action*="period.php"] button:has-text("Recompute")').catch(() => {});
    await page.waitForLoadState('domcontentloaded');
    const computed = (await page.content()).includes('name="ack[]"') || (await page.content()).includes('Submit to Owner');
    record('finance computes the period', computed);
    const boxes = await page.locator('input[name="ack[]"]').count();
    for (let i = 0; i < boxes; i++) await page.locator('input[name="ack[]"]').nth(i).check();
    if ((await page.content()).includes('Submit to Owner')) {
      await page.click('button:has-text("Submit to Owner")');
      await page.waitForLoadState('domcontentloaded');
    }
    record('finance submits the period to the owner', (await page.content()).includes('Waiting for the Owner') || (await page.content()).includes('Naghihintay ng approval'));

    await context.clearCookies();
    await login(page, 'owner@test.local');
    await page.goto(new URL(periodHref, BASE).href);
    await page.click('form[action*="period.php"] button:has-text("Approve")');
    await confirmModal(page);
    // On a fresh load the Approve button is gone once the period is finalized (it only exists while submitted)
    await page.goto(new URL(periodHref, BASE).href);
    record('owner approves the period', (await page.locator('form[action*="period.php"] button:has-text("Approve")').count()) === 0);

    await context.clearCookies();
    await login(page, 'fe.finance@test.local');
    await page.goto(new URL(periodHref, BASE).href);
    await page.click('form[action*="period.php"] button:has-text("Release payslips")');
    await confirmModal(page);
    await page.goto(new URL(periodHref, BASE).href);
    record('finance releases the payslips', (await page.content()).includes('Released on'));
    await shot(page, '11-finance-released');

    await context.clearCookies();
    await login(page, 'juan@test.local');
    await page.goto(BASE + '/employee/payslips.php');
    const payslipLinks = await page.locator('a[href*="payslip.php"]').count();
    record('employee sees the released payslip', payslipLinks > 0, payslipLinks + ' payslip link(s)');
  }

  // 16. Mobile layout: the employee home has no sideways scrolling on a phone-sized screen
  const phone = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
  const mp = await phone.newPage();
  await mp.goto(BASE + '/auth/login.php');
  await mp.fill('input[name=email]', 'juan@test.local');
  await mp.fill('input[name=password]', PASS);
  await Promise.all([mp.waitForLoadState('domcontentloaded'), mp.click('form.auth-form button[type=submit]')]);
  await mp.goto(BASE + '/employee/index.php');
  const overflow = await mp.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  record('employee home fits a phone screen (no sideways scroll)', overflow <= 1, overflow + ' px overflow');
  await mp.screenshot({ path: path.join(SHOTS, '12-mobile-employee.png'), fullPage: true });
  await phone.close();

  record('no uncaught page errors in the browser', consoleErrors.length === 0, consoleErrors.slice(0, 3).join(' | '));

  await browser.close();
  const failed = results.filter((r) => !r.ok);
  console.log(`\n${results.length - failed.length}/${results.length} checks passed`);
  fs.writeFileSync(path.join(__dirname, 'output', 'results.json'), JSON.stringify(results, null, 2));
  process.exit(failed.length ? 1 : 0);
})().catch((e) => {
  console.error('E2E crashed:', e);
  process.exit(2);
});
