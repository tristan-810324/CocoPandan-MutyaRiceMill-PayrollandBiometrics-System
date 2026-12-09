# Browser tests (Playwright)

Automated checks that open the real portal in a browser, sign in as each role, and walk
through the main pages and actions. They catch problems that the page-level smoke tests
miss, such as a broken login form, a button that submits the wrong form, or a download that never starts.

**Written for:** the developer. Read this before running the tests.

---

## 1. What is covered

The suite runs 93 checks (`e2e.js`):

| Area | Checks |
|---|---|
| Login | Wrong password is refused. Each role (owner, admin, finance, employee) signs in and lands on its own home page. |
| Owner | Opens every owner, admin, finance, and shared page. Downloads an attendance PDF and a payroll Excel report. Saves settings. Refuses an out-of-range setting. |
| Admin | Posts an announcement. Gets a 403 on owner-only pages (team, settings). |
| Finance | Sees the payroll periods and opens a period. |
| Employee | Opens help. Gets a 403 on the audit log. |
| All pages | No server error page, no raw translation keys shown (for example `finance.col_net`), and no uncaught browser errors. |
| Language | The login page renders in Tagalog. |

Each run saves screenshots and a `results.json` file in `tests/e2e/output/`.

---

## 2. Safety rules

- The tests only write to the **`mutya_test`** database. Never point them at `mutya1` or `mutya11`.
- The seed and reset scripts refuse to run unless `DB_NAME=mutya_test`.
- Mail is sent to the log only (`MAIL_DRIVER=log`), so no real email goes out.
- Test accounts use the password `Test-pass-123!`. Do not use these accounts on a live server.

---

## 3. One-time setup

Requirements: PHP and MySQL from XAMPP, and Node.js 18 or newer.

```bash
cd tests/e2e
npm install                 # installs Playwright
npx playwright install chromium   # downloads the browser (once per machine)
```

If the browser download fails, the test prints an error with the missing path. Run the
`npx playwright install chromium` command again with internet access.

---

## 4. Running the tests

**Step 1. Reset the test database** (loads `database.sql` into `mutya_test` and adds the seed accounts). You do not need to run this by hand: `npm test` runs it first, so every run starts from the same data. Run it alone only if you want to inspect the fresh data:

```bash
npm run reset-db
```

**Step 2. Start the test server** from the project root, in a separate terminal:

```bash
DB_NAME=mutya_test MAIL_DRIVER=log APP_URL=http://127.0.0.1:8099 \
  /c/xampp/php/php.exe -S 127.0.0.1:8099 -t .
```

Leave this running. Check it with `curl -I http://127.0.0.1:8099/auth/login.php`. You should see `200 OK`.

**Step 3. Run the suite:**

```bash
npm test
```

A passing run ends with `105/105 checks passed`. The process exits with code 0 on success and 1 when any check fails.

To test a different address, set `MUTYA_BASE_URL`, for example:
`MUTYA_BASE_URL=http://localhost:8080 npm test`.

---

## 5. Reading the results

- **Console:** each line starts with `PASS` or `FAIL`. Failed lines include a short detail.
- **`output/results.json`:** all checks with their status and detail.
- **`output/screenshots/`:** full-page screenshots of the main pages. Look here first when a check fails.

---

## 6. When a check fails

| Symptom | Likely cause |
|---|---|
| `signs in and lands on home` shows `/auth/login.php` | The test database was not reset, or the test server is not running against `mutya_test`. Run `npm run reset-db` and check the server. |
| `no server error` fails | Open `storage/logs/app-YYYY-MM.log` and read the newest `ERROR` line. |
| `no raw translation keys` fails | A `t()` key is missing. Run `php tools/check-i18n.php` to see which one. |
| A download check fails | The export failed. Check the log for the report or Pdf/Xlsx error. |
| `Timeout` in a `waitFor` | The page is slow or stuck. Check the test server output. |

---

## 7. Adding a check

Add a block to `e2e.js` that uses the existing helpers:

- `login(page, email)` signs in through the real form.
- `checkPage(page, label)` checks for server errors and raw keys.
- `record(name, ok, detail)` adds a line to the results.
- `shot(page, name)` saves a screenshot.

Keep each check independent. Clear cookies between roles with `context.clearCookies()`.
