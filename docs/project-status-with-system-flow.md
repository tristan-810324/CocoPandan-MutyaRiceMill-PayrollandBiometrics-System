# Mutya Rice Mill – Project Status and System Flow

Date: 2026-12-09
Written for: the developer and the business owner, to check what is built, what is missing, and what the spec says.

This file has two parts:
- **Part 1: Project status.** What is built, what is missing, and what must be decided.
- **Part 2: System flow specification.** The full content of `docs/system-flow.md`, included as is.

---

# Part 1: Project Status

## 1.1 Kailangan para mabuksan at ma-setup ang system

- `tools/create-owner.php`: hindi pa nagagawa. Kailangan ito para sa unang Owner account sa bagong install.
- Lang keys (EN at TL) para sa lahat ng bagong finance, admin, at owner pages. Kapag wala ito, raw na key ang lalabas sa screen.

## 1.2 Owner pages

- `owner/index.php`: dashboard na may KPI at 30-day trend chart.
- `owner/team.php`: listahan ng Admin at Finance accounts.
- `owner/settings.php`: company info, rules, overtime, leave, rates, at bridge key.
- `rates.php`: government rate tables na may effective dates.
- `reports.php` at `lib/Reports.php`: lahat ng report sa spec, may PDF at Excel export.
- `audit.php`: audit log na may filter at CSV export.

## 1.3 Admin at shared pages

- `admin/index.php`: dashboard ng Admin.
- `admin/announcements.php`: hindi pa naisulat.
- `help.php`: naka-link na sa sidebar, kaya 404 ngayon.

## 1.4 Infrastructure

- `cron/run.php`: para sa Windows Task Scheduler. Dito tatakbo ang auto-close, auto-absent, leave accrual, payroll compute, mail retry, daily report, at backup.
- `api/bridge.php`: endpoint na tatanggap ng punches mula sa ZKTeco bridge.
- `bridge/`: ang program na tatakbo sa mill. Hindi pa ito nagagawa.
- Backup at retention: daily dump, 30 araw na itinatago, at logs na 3 taon.

## 1.5 Fixes na kulang pa

- `employee/index.php`: payday fallback gamit ang `Payroll::nextPayDate()`.
- `Payslip::pdf`: DRAFT watermark para sa payslip na hindi pa released.
- Notification at event keys na wala pa: holiday, announcement, device, rates.

## 1.6 Hardening

- `.htaccess`: i-block ang `lib/`, `includes/`, `config/`, `lang/`, `tools/`, `cron/`, `storage/`, `bridge/`, `database/`, `docs/`. Naka-off din ang directory listing.
- `.gitignore`: i-ignore ang `storage/`.
- Paglipat ng legacy users (`tools/migrate-legacy.php`): kailangan pa ng legacy schema.

## 1.7 Testing (hindi pa nagagawa)

- `php -l` sa lahat ng bagong file.
- `php tools/check-i18n.php` hanggang maging malinis.
- Smoke test ng bawat role: owner, admin, finance, employee.
- Payroll end-to-end sa `mutya_test`: compute, submit, approve, release, payslip PDF.
- Bridge test gamit ang sample punches.

## 1.8 Cleanup (kailangan ng approval)

- Legacy files: `hr/`, `admin/admin_*.php`, `employee/employee_*.php`, `employee/generate_pdf.php`, `employee/upload_pfp.php`, at `Desktop/` sa web root. Hindi pa binubura ang mga ito.

## 1.9 Mga dapat i-confirm

- Holiday pay rule para sa absent o naka-leave (section 18.1).
- Totoong government rates. Seeded ang SSS, PhilHealth, Pag-IBIG, at BIR, pero dapat i-verify sa official tables bago ang unang payroll.
- Sino ang mag-se-setup at mag-me-maintain ng bridge sa mill (section 18.3).
- Printable ID card na may QR, kasama ba sa first release (section 18.4).
- Haba ng probation (section 18.5).
- Official BIR at agency formats. Ang gov forms ngayon ay data schedules, hindi mismong 2316, 1601-C, o R-3 layout.

**Suggested na pagkakasunod:** lang keys at `create-owner.php` muna, tapos owner pages, bridge at cron, testing, saka hardening at cleanup.

---

# Part 2: System Flow Specification

> The text below is copied from `docs/system-flow.md`. If that file changes, update this part too.

# Mutya Rice Mill – System Flow Specification

Version: 1.0 (consolidated from the walkthrough and brainstorm sessions)
Date: 2026-12-09
Written for: the developer and the business owner. This is the single reference for the rebuild. Anything not written here is not decided yet.

Status legend: **Decided** = answered in the walkthrough. **To confirm** = needs a check before build (see section 18).

---

## 1. Scope and principles

- One mill, one Owner account, online portal with HTTPS.
- The ZKTeco biometric device is at the mill. Punches reach the server through a small bridge program at the mill (section 14).
- Every automatic action is logged. Every manual override is logged with a reason.
- Each step of a process has one clear owner. Other roles can view, but do not decide.
- Build in small slices. Each slice must work and be testable before the next one starts.

---

## 2. Roles and permissions

| Role | Who | Owns |
|---|---|---|
| **Owner** | Business owner (1 account) | Final approval of payroll, leave longer than 3 days, rate and rule settings, deactivation, reopening a period, full audit log |
| **Admin** | Operations manager (also covers HR duties) | Accounts, employee records, schedules, attendance exceptions, device-down entries, leave decisions up to 3 days, holidays, cash advance requests, announcements |
| **Finance** | Payroll officer | Payroll compute and review, adjustments, submitting to Owner, payslip release |
| **Employee** | Mill staff | Own time in/out, leave requests, schedule, payslips, profile |

**Decided:** HR is merged into Admin. The old `hr` role is migrated to `admin`.

### Permission matrix

| Module | Owner | Admin | Finance | Employee |
|---|---|---|---|---|
| Create account | View | Yes | No | No |
| Suspend account | Yes | Yes | No | No |
| Deactivate account | Yes | No | No | No |
| Employee records (general fields) | View | Edit | View pay fields | Own (limited, see 3.3) |
| Sensitive IDs (SSS, TIN, bank) | Full | Last 4 digits | Full | Own, last 4 digits |
| Schedules | View | Edit | No | View own |
| Devices | View | Manage | No | No |
| Attendance | View all | Edit, approve exceptions | View (pay-relevant) | Own |
| Leave up to 3 days | View | Decide | No | Request, cancel own |
| Leave over 3 days | Decide | Recommend | No | Request, cancel own |
| Cash advance | Approve | Request | View | Own |
| Payroll compute and adjust | View | View | Compute, adjust, submit | Own payslips |
| Payroll final approval | Approve | View | No | No |
| Rates and pay rules | Edit | View | View | No |
| Reports | All | Operational | Payroll | No |
| Audit log | All | Attendance, leave, accounts | Payroll events | Own activity |
| Announcements | Post | Post | No | Read |

---

## 3. Employee lifecycle

### 3.1 Account creation (Admin)
**Decided.** No public registration page exists.

Required fields:
- Full name
- Email (this is the login ID)
- Role
- Employee code (automatic, format `MRM-0001`)
- Phone and emergency contact
- Station
- Shift (see section 4)
- Start date
- Employment type (Regular, or Probationary; see 6.1)

Steps:
1. Admin fills the form and saves. Status = `invited`.
2. System emails an invite link. The link is valid for **24 hours**.
3. The Admin can press **Resend invite** if it expires.

### 3.2 Activation and first login
**Decided.**
1. The user opens the invite link, sets a password (8+ characters, not the temporary one), and submits.
2. System sends a 6-digit OTP to the email. Valid 10 minutes, 5 attempts, resend cooldown 60 seconds.
3. The user enters the OTP. The email is now verified.
4. The account becomes `active` right away. No Admin confirmation step.
5. The user lands on the home page for their role.

### 3.3 Login after activation
- Email and password only. No OTP after the first login.
- **Lockout:** 5 wrong passwords lock the account for 15 minutes. The lock clears automatically after 15 minutes. The Admin can also unlock it immediately.
- **Forgot password:** uses an OTP sent to the email.
- **Session timeout:** 30 minutes without activity, then the user is logged out.
- Risk accepted: a leaked password opens the account without a code. A "new device" check can be added later.

### 3.4 Profile editing
- Employee can change phone and photo.
- Employee can change password (current password only, no extra OTP).
- Name, role, station, and shift are changed by Admin only.

### 3.5 Suspend and deactivate
- **Suspend** (Admin): blocks login, keeps all records.
- **Deactivate** (Owner only): permanent. Records are kept for 5 years after deactivation.

### 3.6 Offboarding (resignation or termination)
1. Admin sets the last working day.
2. A checklist runs: return company items, compute the final pay, convert unused leave to cash.
3. The account is suspended automatically after the last day.
4. Final pay is released through the normal payroll flow (section 7.9).

### 3.7 Mid-period start or exit
- Pay is prorated by the actual days worked in the period.

---

## 4. Schedules and shifts

- Each employee has a **fixed shift**.
- Admin sets the shift with an **effective date range** (for example, Shift A from 2027-01-01 until further notice). The system follows the date range.
- Schedule view for Admin: a **grid** with employees on the left and days on top. It warns when a day is short-staffed.
- Employee sees only their own schedule.
- **Shift swap:** the two employees request it, and Admin approves.
- Rest day: the employee's day off, as set in the schedule.

---

## 5. Attendance

### 5.1 Normal punch flow (biometric)
1. Employee places a finger on the ZKTeco device at the mill.
2. The bridge sends the punch (device ID, device user ID, timestamp) to the server.
3. The system maps the device user ID to the employee.
4. The system finds the next expected punch for today:
   `Time In → Lunch Out → Lunch In → Time Out`
5. The punch is saved with `source = biometric` and the `device_id`.
6. Flags are set:
   - **Late:** time in after shift start + **5-minute grace period**.
   - **Early out:** time out before shift end minus the threshold.
   - **Overtime candidate:** time out after shift end + **15 minutes**. Needs Admin approval before payroll counts it (5.5).
7. The employee sees the result on the dashboard and gets a notification (for example, "Timed in 07:04 – on time").

### 5.2 Punch rules
- Duplicate punches within 2 minutes are ignored (device double-read).
- If the expected punch is skipped, the system uses the time of day to guess (for example, a punch at 12:10 is lunch out). If unsure, the day is marked **Needs review**.
- **Rounding:** exact to the minute. No rounding.
- **Missing time out:** the day is auto-closed **2 hours after shift end** and marked **Missing punch**. Employee and Admin are notified right after the auto-close.

### 5.3 Biometric failure and Admin-assisted entry
**Decided.** No PIN and no photo fallback.

| Failure | Detection | What happens |
|---|---|---|
| Finger not read | Device logs "no match" | Employee retries. After 3 tries, Admin uses the assisted entry. |
| Network down | Heartbeat missing 2 min | Device keeps punches and syncs when back. Automatic. |
| Device broken | Admin presses **Device sira** | System runs the validation check (below). |

**Admin-assisted entry steps:**
1. Admin presses **Record attendance (device down)**, picks the employee and the punch type.
2. System validates the device. The entry is allowed only when at least one is true:
   - Heartbeat missing for 2+ minutes.
   - No successful punch from that device in the last 30 minutes during shift hours.
   - Device already marked `Down`.
3. **Validation fails** (the device looks healthy): the entry is blocked and a **warning** is written to the audit log.
4. **Validation passes:** the entry is saved with `source = admin_assisted`, the `device_id`, and the Admin's name. It is logged in the audit log as a **warning-level** event.
5. Admin-assisted entries count toward attendance and payroll. They appear in the daily report. Owner does not approve them.
6. Admin cannot enter attendance for their own punches. Owner can review all of them.
7. A device stays `Down` until it sends a successful punch again, which closes the report automatically. If it stays `Down` more than 24 hours, Owner and Admin get an alert.

### 5.4 Correction request (forgotten punch)
- Employee submits within **24 hours** of the missed punch.
- Form fields: which punch was missed (time in, lunch out, lunch in, or time out), the correct time, a reason, and optional evidence (screenshot or photo).
- Admin approves or rejects. Approved corrections count toward attendance and payroll.

### 5.5 Overtime
- Starts after shift end + 15 minutes.
- Goes into an Admin approval queue. Only approved overtime counts in payroll.

### 5.6 Absence and tardiness
- **Absent:** automatically marked when there is no punch and no approved leave for the whole day. Employee and Admin are notified.
- **Tardiness warning:** automatic. When an employee is late **more than 3 times in a calendar month**, the employee and Admin get a warning. The warning is logged in the audit log.

---

## 6. Leave

### 6.1 Employment type and eligibility
- Regular employees: full credits from the first day after probation.
- Probationary employees: credits are **pro-rated monthly** while on probation.

### 6.2 Leave types and credits (per year)

| Type | Credit | Notes |
|---|---|---|
| Vacation | 7 days | Filed at least 3 days in advance |
| Sick | 5 days | Attachment required when longer than 1 day |
| Emergency | 3 days | Can be filed late, with attachment if required by Admin |
| Maternity | 105 days | Per law |
| Paternity | 7 days | Per law |
| Solo parent | 5 days | Per law |
| Bereavement | Set in settings | For immediate family |

- **Half-day leave:** AM or PM. Deducts half a day from credits and attendance.
- **Accrual:** credits build up monthly (vacation 7 per year is about 0.58 per month).
- **Expiry:** unused credits expire at the end of the calendar year. No carry-over.
- **Overlap rule:** an employee cannot have two approved leaves that overlap.

### 6.3 Approval
- Leave of **3 days or less**: Admin decides.
- Leave of **more than 3 days**: Admin reviews, then Owner decides.
- If no replacement is found (6.4), the Admin decides the options and the approval level still follows the rule above.

### 6.4 Replacement flow
```
Submitted → Checking → Replacement search → Waiting for replacement → Waiting for approval → Approved / Rejected / Cancelled
```

1. **Submit (Employee):** type, start date, end date, half-day option, reason, optional attachment.
2. **Check (instant):** enough credits, no overlap, notice rule met. If not, the reason is shown and the request is blocked.
3. **Replacement search (per day of leave):** candidates must:
   - Be on the same station and shift type.
   - Be scheduled Off-Duty that day, or already working below the maximum hours.
   - Not be on leave and not already covering another request that day.
   - Have the matching **skill tag** for the station (for example, sack-line, milling).
   - Ranking: fewest hours this week first, then fewest recent covers, then nearest shift.
4. **Result:**
   - **Replacement found:** the replacement gets a request with **accept or decline, valid 12 hours**. If declined or expired, the next candidate is asked.
   - **No replacement found:** Admin sees the options: approve with a coverage gap (flagged in the schedule and reports), ask the employee to change dates, reject with a reason, or assign overtime to a current staff member.
5. **Decision:** according to 6.3. The employee and the replacement are notified.
6. **Schedule update:** approved leave updates the schedule. The replacement's schedule updates too.
7. **Payroll link:** paid leave is included as paid. Unpaid leave is a deduction.

### 6.5 Replacement pay
- A replacement who accepts is paid **overtime** for the hours covered.

### 6.6 Cancellation
- An approved leave can be cancelled by the employee **only before it starts**.

---

## 7. Payroll

### 7.1 Pay basis and periods
- Pay basis: **daily rate** × days worked.
- Pay periods: **1st to 15th** and **16th to end of month**.
- Pay release dates: **15th and 30th**.
- Daily cap: the existing `salary_daily_cap` setting still applies.

### 7.2 Earnings
- Basic pay (daily rate × days worked).
- Overtime (approved only): **125%** of the hourly rate.
- Night shift differential: **10% per hour** from **10 PM to 6 AM**.
- Rest day work: **130%** of the daily rate.
- Holiday pay:
  - Regular holiday: **200%** when worked. Paid even when the employee is on leave or absent, as the law requires. **To confirm** (section 18).
  - Special holiday: **130%** when worked.
- Allowances (for example, transportation, meal).
- Bonus or incentive (for example, production bonus).
- Replacement overtime (6.5).

### 7.3 Deductions
- Late: per minute.
- Absent without leave: the day's rate.
- Unpaid leave: the day's rate.
- Cash advance or salary loan installments.
- Damage or lost items.
- Government deductions: SSS, PhilHealth, Pag-IBIG, and withholding tax, computed automatically from rate tables with effective dates (7.5).

### 7.4 Adjustments
- Only Finance can add an adjustment, with a reason. Every adjustment is logged.
- Admin cannot add adjustments.

### 7.5 Government rate tables
- Rates and brackets are stored in a table with **effective dates**.
- Only Owner edits them. Every change is logged.
- Finance and Admin can view them.
- **To confirm:** verify the current rates against the official SSS, PhilHealth, Pag-IBIG, and BIR tables before build. Do not hard-code rates in the code.

### 7.6 Cash advance and salary loan
- Admin requests. Owner approves.
- Installments are deducted automatically from the payroll periods.

### 7.7 Pipeline
```
Period opened → Auto-computed (Draft) → Finance review → Submitted → Owner approved (Finalized) → Released
```

1. **Auto-compute** on period close, per employee:
   - Days worked, late minutes, early out minutes, overtime (approved only), leave (paid and unpaid), holiday, rest day, night differential.
   - Gross, deductions, net.
2. **Warnings** before submit. Finance must clear or acknowledge each one:
   - Open missing punches.
   - Pending attendance exceptions or overtime.
   - Pending leave in the period.
   - Negative or unusually high net pay.
   - Pay above the daily cap.
3. **Finance review:** adds adjustments and checks the totals.
4. **Submit:** Finance sends the period to Owner.
5. **Owner approval:** always required, even with no adjustments and no warnings. Approve (locks the period) or return with a note.
6. **Release:** payslips appear in the portal, and each employee gets an email with the PDF. A notification is sent.

### 7.8 Corrections after release
- The released period is locked.
- A mistake is corrected as an **adjustment in the next period**.
- Owner can reopen a period only with a logged reason.

### 7.9 Final pay (offboarding)
- Prorated pay for the last period (3.7).
- Unused leave credits are paid out (3.6).
- Released through the normal approval flow (7.7).

### 7.10 13th month pay
- Calculated automatically from the basic pay of the year and added in December.

### 7.11 Payslip
- One page, clean, with a breakdown of earnings and deductions.
- Available in the portal and by email as a PDF.
- Translated with the user's language setting (section 10).

---

## 8. Government forms

Generated by the system:
- **BIR 2316:** annual certificate of compensation, one per employee per year.
- **Alphalist:** annual employee list for BIR.
- **BIR 1601-C:** monthly withholding tax.
- **Monthly remittance lists:** SSS R-3, PhilHealth, and Pag-IBIG.

---

## 9. Reports

Each report has a fixed definition (what counts, date range, source) so numbers match across pages.

| Report | Who | Frequency | Content |
|---|---|---|---|
| Daily attendance | Admin | Daily, 6:00 AM email | Present, late, absent, on leave, missing punch, pending exceptions |
| Attendance summary | Admin, Owner | Monthly | Per employee: days, late count, OT hours, absences |
| Leave utilization | Admin, Owner | Monthly | Credits used, pending, coverage gaps |
| Coverage gaps | Admin | On event | Days with uncovered leave or understaffing |
| Payroll register | Finance, Owner | Per period | Per employee and totals, deduction breakdown, comparison with previous period |
| Headcount and turnover | Owner | Monthly | Active, new, deactivated, by station |
| Device health | Admin | Weekly | Uptime, admin-assisted entries used, failed reads |
| Government forms | Finance | Per schedule (section 8) | As listed in section 8 |

- Output: view on screen, export to **PDF and Excel**.

---

## 10. Notifications and language

### 10.1 Notifications
- **In-app bell** for every user, with a full list page.
- **Email** for: OTP, invite, password reset, leave decision, payslip released, critical alerts (device down over 24 hours, missing payroll input).
- No mobile push notification for now.

### 10.2 Language
- EN / TL toggle in the header of every portal.
- Saved **per user**.
- Applies to the portal, emails, and payslip PDFs.

---

## 11. Audit and trigger logs

One table records every meaningful event. It feeds the audit log and each user's activity feed.

**Table `activity_logs`**
- `id`, `created_at`
- `actor_type`: user / system / device / scheduler
- `actor_id` (nullable)
- `event` (for example `account.created`, `punch.late`, `leave.submitted`, `payroll.released`)
- `subject_type`, `subject_id`
- `result`: ok / warning / failed
- `message` (short, human-readable)
- `meta` (JSON, extra details)

**Events to log**
- Accounts: created, invite sent, OTP sent, activated, login failed, locked, unlocked, suspended, deactivated.
- Attendance: punch recorded, late, early out, missing punch auto-closed, absent auto-marked, tardiness warning, device down, admin-assisted entry (warning), correction approved or rejected, overtime approved or rejected.
- Leave: submitted, replacement requested, accepted, declined, expired, approved, rejected, cancelled, coverage gap.
- Payroll: period opened, auto-computed, warning raised, adjustment added, submitted, approved, released, reopened.
- Rates and rules: any change, who made it, old and new values.
- Reports: generated, exported, scheduled email sent.

**Who sees what**
- Owner: everything, filter by module and severity.
- Admin: attendance, leave, accounts, devices.
- Finance: payroll events and adjustments.
- Employee: only their own events.

**Retention:** trigger and audit logs are kept **3 years**.

---

## 12. Portals

### 12.1 Employee portal (mobile first)
- **Navigation:** bottom tab bar with Home, Attendance, Leave, Schedule, and Profile.
- **Home:** time in/out status now, next shift (time and station), leave balance, next payday date.
- **Attendance:** each punch with its time; day status (on time, late, missing punch, correction pending, admin-assisted); monthly totals (late, overtime, absent).
- **Correction request:** missing punch type, correct time, reason, optional evidence.
- **Leave:** one-page form with a live credit preview. My requests list with status. Cancel before start.
- **Schedule:** week view with a list below.
- **Payslips:** list, tap to view, download PDF.
- **Profile:** personal details, work details (employee code, station, shift, start date), leave credits, change password, phone and photo edit.
- **Notifications:** bell in the header.

### 12.2 Admin portal (desktop first)
- **Navigation:** left sidebar.
- **Dashboard:** attendance exceptions, leave needing action, coverage gaps, device status.
- **Employees:** search and filters (station, role, status). Status badges (active, suspended, invited). Resend invite. Excel export. Create form (section 3.1). Import from Excel.
- **Schedule:** employee-by-day grid with short-staffing warnings. Shift assignment with effective dates. Swap approvals.
- **Attendance:** daily table with filters (station, status, date). Exception queue at the top. Overtime approvals. Device status panel. **Record attendance (device down)** button.
- **Leave:** queue with urgency colors (red near the start date, yellow waiting for replacement, green ready). Replacement view.
- **Cash advance:** request form and status.
- **Devices:** add with serial number, name, station, IP, and port. **Test connection** button.
- **Holidays:** Admin enters the yearly list, Owner approves.
- **Announcements:** post to all employees.
- **Reports:** one page. Pick the report, date range, and format (PDF or Excel).
- **Audit log:** filter by event and user. Warnings highlighted. CSV export.

### 12.3 Finance portal (desktop first)
- **Dashboard:** current period status, warnings to clear, totals, payslips released.
- **Payroll period:** table per employee with columns for basic, late, overtime, leave, holiday, deductions, adjustments, and net. Click a row for details.
- **Checklist before submit:** open missing punches, pending exceptions and overtime, pending leave, negative or high net pay.
- **Adjustments:** form with reason, logged.
- **Payslip release:** one button with a confirmation dialog that shows the count and total.
- **Government forms and rates view:** read-only rates. Forms per section 8.
- **Reports:** payroll register.

### 12.4 Owner portal (desktop first)
- **Dashboard:** KPI cards at the top (headcount, attendance rate today, payroll cost this period) and a trend chart for the last 30 days.
- **Approvals inbox:** one list with type (payroll, leave over 3 days, cash advance, reopen request) and urgency. Approve, or return with a note.
- **Settings:** grace period, overtime rules, leave credits, approval threshold, government rate tables with effective dates, company name, logo, and contact info.
- **Reports:** all reports.
- **Audit log:** full access.

### 12.5 UI and design
- Theme: green, the same as the landing page and login.
- Light mode only.
- Mobile: bottom tab bar for employees. Desktop: sidebar for Admin, Finance, and Owner.

---

## 13. Security and privacy

- **Sensitive data** (SSS, TIN, bank account): encrypted in the database. Owner and Finance see full values. Admin sees the last 4 digits only.
- **Login protection:** rate limit on login, lockout (3.3).
- **Web protection:** HTTPS only, CSRF protection, XSS protection.
- **Session:** 30 minutes of inactivity.
- **Concurrent edits:** the last save wins, and the user gets a warning that the record changed.
- **Retention:** employee records kept 5 years after deactivation. Logs kept 3 years.
- **Backup:** daily, stored in a separate location, with the last 30 days kept.

---

## 14. Hosting and architecture

- The portal is online with a domain and HTTPS.
- The ZKTeco biometric is at the mill.
- A **bridge program** runs at the mill. It reads punches from the device and sends them to the server over HTTPS.
- No device port is opened to the internet.
- Automatic tasks (auto-close attendance, auto-mark absent, daily report, payroll compute, backup) run on **Windows Task Scheduler**, which calls PHP scripts.
- Single site. Single Owner account.

---

## 15. Data model changes (summary)

Existing tables to extend, and new tables to add. The exact columns are decided during each build step.

- `users`: `employee_code`, `station`, `employment_type`, `start_date`, `emergency_contact`, status values `invited / active / suspended / deactivated`, encrypted sensitive fields, `language`.
- `attendance`: `source` (biometric / admin_assisted / correction), `device_id`, `entered_by`, status for correction and exceptions.
- `shifts` and `shift_assignments`: shift definitions and per-employee assignments with `effective_from` and `effective_to`.
- `devices`: serial, name, station, IP, port, status, last heartbeat.
- `leave_requests`: add `half_day` (AM / PM), `attachment`, `decided_by`, `decision_level`.
- `leave_credits`: user, type, year, total, used, accrued.
- `leave_coverage`: leave_id, date, covered_by, status (suggested / accepted / declined / expired), pay.
- `user_skills` (or `users.skills`).
- `payroll`: status values `Draft / Review / Submitted / Finalized / Released`, plus line items.
- `payroll_items`: each earning and deduction, with type and reason.
- `cash_advances`: amount, installments, balance, approved_by.
- `rate_tables`: type (SSS, PhilHealth, Pag-IBIG, BIR, night diff, OT, holiday, rest day), value, effective_from, effective_to.
- `holidays`: date, name, type (regular / special), approved_by.
- `announcements`: title, body, posted_by, created_at.
- `activity_logs`: as in section 11.
- `system_settings`: keep the existing table for simple settings (for example `salary_daily_cap`).

---

## 16. Migration and documentation

### 16.1 Migration
- Existing users are migrated. Their passwords are reset through the invite flow.
- Existing attendance records are migrated.
- Existing `hr` role users are changed to `admin`.

### 16.2 Documentation
- A separate manual for each portal.
- A video tutorial inside the portal for each module.
- Tooltips on the pages.

---

## 17. Build order

1. **Accounts and login:** admin-created accounts, invite, first-login OTP, remove register.
2. **Shared UI kit:** layout, sidebar and bottom tabs, language toggle, notification bell, activity feed component.
3. **Employee and Admin basics:** employees, shifts, schedule grid.
4. **Time in/out:** bridge ingest from ZKTeco, punch state machine, exceptions, admin-assisted entry, correction requests, overtime approval.
5. **Leave:** credits, accrual, replacement search, approvals.
6. **Payroll:** compute, warnings, adjustments, Owner approval, payslips, cash advance.
7. **Reports and government forms.**
8. **Owner dashboard, approvals inbox, audit log.**

Each step ends with a working, testable slice before the next one starts.

---

## 18. Items to confirm before build

These are the only items not fully settled. Each needs a check, not a new design decision.

1. **Holiday pay rule for absent or on-leave employees:** confirm the exact legal rule against current labor guidance.
2. **Government rates (SSS, PhilHealth, Pag-IBIG, BIR):** confirm the current official tables before entering them in the rate table.
3. **Bridge program:** who sets it up at the mill and who maintains it.
4. **Printable employee ID card with QR code:** do it in the first release or later.
5. **Probation length:** how many months before an employee becomes regular (affects leave eligibility in 6.1).

---

## Appendix A. Default settings

| Setting | Default | Section |
|---|---|---|
| Invite expiry | 24 hours | 3.1 |
| OTP validity / attempts / cooldown | 10 min / 5 / 60 s | 3.2 |
| Lockout | 5 wrong passwords, 15 min | 3.3 |
| Session timeout | 30 min | 13 |
| Late grace period | 5 min | 5.1 |
| Overtime starts after shift end | 15 min | 5.5 |
| Missing time out auto-close | 2 hours after shift end | 5.2 |
| Correction request window | 24 hours | 5.4 |
| Device down alert | 24 hours | 5.3 |
| Tardiness warning | more than 3 times per month | 5.6 |
| Owner approval for leave | more than 3 days | 6.3 |
| Sick leave attachment | more than 1 day | 6.2 |
| Replacement reply window | 12 hours | 6.4 |
| Overtime rate | 125% | 7.2 |
| Night differential | 10%, 10 PM to 6 AM | 7.2 |
| Rest day | 130% | 7.2 |
| Regular holiday | 200% | 7.2 |
| Special holiday | 130% | 7.2 |
| Pay release dates | 15th and 30th | 7.1 |
| Daily attendance email | 6:00 AM | 9 |
| Backup | daily, 30 days kept | 13 |
| Logs retention | 3 years | 11 |
| Employee record retention | 5 years after deactivation | 13 |
