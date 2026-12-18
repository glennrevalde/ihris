# G-SMaRT HRIS — Integrated Human Resource Information System

A web-based HRIS for Philippine companies built with **vanilla HTML, CSS, JavaScript, PHP 8 and MySQL/MariaDB** (no frameworks, no Composer, no npm). It implements the three integrated modules described in the *Integrated HRIS System Narrative*:

1. **Personnel Information System (PIS)** — 201 files, leaves with email approval, evaluations, salary grades, org structure, discipline.
2. **Payroll** — BIR/SSS/PhilHealth/Pag-IBIG tables, overtime and premiums, deductions, benefits, ledgers, multi-branch, reports, 13th month, final pay.
3. **Attendance Monitoring System (AMS)** — biometric and Excel/CSV imports, web/mobile clock-in with GPS geofence and selfie, unified DTR, cutoff approval that feeds payroll.

A built-in **User Manual** documents every page of all three modules, with a search and a per-page Help button. See section 11.

---

## 1. Requirements

| Item | Version |
|---|---|
| PHP | 8.0 or newer, with the `pdo_mysql`, `mbstring`, `zip` (for .xlsx import), `openssl` (for SMTP over TLS) and `fileinfo` extensions |
| Database | MySQL 5.5.3 or newer (5.5 / 5.6 / 5.7 / 8.x) or MariaDB 5.5+ (InnoDB, utf8mb4). Works with strict mode and `ONLY_FULL_GROUP_BY` on. |
| Web server | Apache (XAMPP/WAMP/LAMP) with `.htaccess` enabled, or Nginx, or `php -S` for testing |
| Browser | Any current browser. Camera and GPS for web clock-in need **HTTPS** or `http://localhost`. |

## 2. Installation (no installer — just import the SQL)

1. Copy the `ihris` folder into your web root, e.g. `C:\xampp\htdocs\ihris` (make sure `index.php` sits directly inside `htdocs\ihris`, not in `htdocs\ihris\ihris`).
2. Start **Apache** and **MySQL**.
3. Open phpMyAdmin → **Import** → choose **one** of these files from the `database` folder → **Go**:
   * `database/ihris_mysql55.sql` — clean start: all tables, statutory tables, leave types, holidays, salary grades, code of conduct and the `admin` account.
   * `database/ihris_mysql55_demo.sql` — the same plus a sample company (15 employees, two months of attendance, payroll, leaves, loans, evaluations and cases).

   The file creates the database `ihris` by itself. Importing again drops and re-creates the G-SMaRT HRIS tables, so never import over live data.
4. If your MySQL login is not `root` with a blank password on `127.0.0.1:3306`, edit `db_host`, `db_port`, `db_user`, `db_pass` (and `db_name` if you renamed the database) in `config/config.php`.
5. Open **`http://localhost/ihris/`** and sign in as `admin` / `admin123`. You will be asked to set a new password.

If the database can't be reached or hasn't been imported yet, `index.php` shows a page that says exactly what is wrong (MySQL not running, wrong password, database missing, tables missing) instead of an error.

### Upgrading an existing installation (keeps your data)

Copy the updated files over the old ones and open the site. `index.php` checks the `db_version`
setting and applies every missing database change itself (new tables, new columns, new settings),
so nothing has to be imported by hand. The current database version is **32**. Every company database
(see section 12) upgrades itself the same way the first time it is opened.

If you would rather run the SQL yourself (or the web user has no `ALTER`/`CREATE` rights), select
your HRIS database (for example `hris_web`) in phpMyAdmin and import, in order, the scripts you have not applied yet:

* `database/upgrade_to_v2_mysql55.sql` — M.A.D.A.S. attendance and payroll integration.
* `database/upgrade_to_v3_mysql55.sql` — employee's transactions with terms, logs-per-day on shifts,
  employee CSV import, audit and menu changes.
* `database/upgrade_to_v4_mysql55.sql` — CSV imports of transactions, deductions and benefits, the
  manner of posting of benefits, the deduction source of multi-location pay, corrected log types.
* `database/upgrade_to_v5_mysql55.sql` — the system name *G-SMaRT HRIS* (System Settings → System name),
  the e-mail sender name, and the new help texts of the break-log and duplicate-log policies.
* `database/upgrade_to_v6_mysql55.sql` — multi-company: join requests made with a Company Code
  (`users.reg_status`, `registered_at`, `reg_note`, `reviewed_by`, `reviewed_at`) and the hidden
  Super Admin support account (`users.is_support`). Existing accounts are unchanged.
* `database/upgrade_to_v7_mysql55.sql` — Attendance Transaction Closing (`attendance_summaries.is_closed`,
  `closed_at`, `closed_by`; the transactions of periods already approved or paid are marked closed),
  the Payroll Computation parameters saved on each run (`payroll_runs.calc_*`), page-level user access
  (`user_page_access` table, `users.page_access`) and the 3rd / 4th pay terms of fixed transactions.
* `database/upgrade_to_v8_mysql55.sql` — dynamic roles and permissions (`roles`, `permissions`,
  `role_permissions`, `user_permission_overrides`, `users.role_id`; the five existing roles are kept as
  roles), Period Closing (`period_closings`, `payroll_runs.posted_at` / `posted_by`,
  `payroll_items.posted_at` / `closing_id`; runs finalized before are marked posted) and editable ledger
  entries (`ledger_entries.edited_at`, `edited_by`, `edit_note`). The permission list itself and the
  default permissions of the existing roles are written the first time the site opens after the upgrade,
  and the module / page limits of version 7 are converted into Deny overrides, so every account keeps
  exactly the access it had.
* `database/upgrade_to_v9_mysql55.sql` — the employee masterfile additions (`employees.eye_color`,
  `religion`, `weight`, `height`, `spouse_name`, `spouse_address`, `spouse_contact`, `father_name`,
  `mother_name`; tables `employee_children`, `employee_education`, `employee_prev_employment`), the YTD
  information of the previous employer (`employee_prev_ytd`) and linked accounts of multi-company users
  (`users.linked_from`). The master database gets the table `company_user_links` by itself on the next
  page load (or import `database/ihris_master_mysql55.sql` again: it only creates what is missing).
* `database/upgrade_to_v10_mysql55.sql` — how each biometric terminal is reached (`bio_devices.conn_method`,
  `push_token_hash`, `push_token_hint`, `auto_post`, `last_push_at`, `device_info`; existing terminals keep
  the built-in protocol) and the saved column layouts of customizable reports (`report_layouts`).
* `database/upgrade_to_v11_mysql55.sql` — the default weekly day-off of the employee (`employees.day_off`,
  weekday numbers 0 = Sunday to 6; blank for everyone until set).
* `database/upgrade_to_v12_mysql55.sql` — "All companies / branches" and "All departments" of the employee
  assignment of the users (`users.scope_all_branches`, `users.scope_all_units`). Accounts that had no company
  and no department ticked get both, so they keep seeing every employee; run once, a second run changes nothing.
* `database/upgrade_to_v13_mysql55.sql` — Hold of fixed transactions (`employee_fixed_trans.status` gets `hold`,
  `held_at`, `held_by`), the reprocessing filters of the payroll run (`payroll_runs.calc_emp_ids`, `calc_branch_ids`,
  `calc_unit_ids`), the Memoranda / Announcements (`memo_templates`, `memos`; the sample formats are added the first
  time the screen opens) and the company logo on reports (settings `report_logo_*`).
* `database/upgrade_to_v14_mysql55.sql` — pre-arranged overtime of the shifts (`shifts.ot_in`, `ot_out`), the overtime
  logs and minutes of the daily time record (`dtr.ot_in`, `ot_out`, `pre_ot_minutes`, `ot_late_minutes`, `ot_ut_minutes`)
  and the NTE to-do list (`nte_todos`). The days already computed are recomputed by themselves when opened (unlocked days only).
* `database/upgrade_to_v15_mysql55.sql` — employment statuses Resigned / Terminated / Retired (`employees.employment_status`),
  the item edits of the Final Pay (`final_pay_overrides`), the penalty reset of the offenses (`conduct_offenses.reset_days`),
  the 13th month basis (settings `thirteenth_basis`, `thirteenth_fy_from`, `thirteenth_fy_to`) and the company events (`company_events`).
* `database/upgrade_to_v16_mysql55.sql` — Cancel Calculation of the final pay (`final_pays.status` Cancelled, `cancelled_at`,
  `cancelled_by`, `cancel_reason`) and the day-off of a per-date shift change (`employee_schedules.is_rest_day` may be empty =
  follow the rest days of the shift, or the default day-off of the employee on a 7-day shift). The days already computed are
  recomputed by themselves when opened (unlocked days only).
* `database/upgrade_to_v17_mysql55.sql` — the display order of the import configurations (`import_profiles.sort_order`:
  ZKTeco attlog.dat (tab), Generic CSV, Space-delimited, then the others).
* `database/upgrade_to_v18_mysql55.sql` — the Employee Loan / Deduction Request of the portal and its approval (`loan_requests`),
  the codes offered for requests (`deduction_types.ess_request`) and the longest term an employee may apply for (setting `loan_request_max_terms`).
* `database/upgrade_to_v19_mysql55.sql` — the import of an attendance record report in Excel (layout `report` of `import_profiles`
  with `rp_id_label`, `rp_name_label`, `rp_period_label`, `rp_date_format`, `rp_day_row`, `rp_time_row`, `rp_sheet`), the minimum minutes
  between logs of every import configuration (`import_profiles.min_gap`) and the ready-made **JJM Logs** configuration.
* `database/upgrade_to_v20_mysql55.sql` — the ready-made **NBJ Logs** configuration and the Other biometric IDs of an employee
  (`employee_bio_ids`: the user ID of the same person on another terminal or log file).
* `database/upgrade_to_v21_mysql55.sql` — flexible shifts (`shifts.flex_type`).
* `database/upgrade_to_v22_mysql55.sql` — re-opening a closed period by the Super Admin (`period_closings.status`, `cutoff_status_before`,
  `reopened_by`, `reopened_at`, `reopen_reason`, `reopen_log`) and the ready-made **ZKTeco attlog.xlsx** configuration.
* `database/upgrade_to_v23_mysql55.sql` — the AMS policy *# of minutes between LOGS as INVALID* (any type of log) and flexible shift types 4-6 without required hours.
* `database/upgrade_to_v24_mysql55.sql` — Hold / Resume of the transactions with terms (`employee_term_trans.status` *hold*, `held_at`, `held_by`, `hold_reason`) and the holiday rule of the daily-rated employees (`attendance_summaries.hol_in_basic`).
* `database/upgrade_to_v25_mysql55.sql` — Salary restriction: the table `user_salary_exclusions` (per user, the employees whose pay the user may not see).
* `database/upgrade_to_v27_mysql55.sql` — Per Count benefits (`benefit_types.given_at` *count*, `count_field`) and the Per Count deduction computation (`deduction_types.computation` *per_count*).
* `database/upgrade_to_v26_mysql55.sql` — longer company / branch codes (`branches.code` 40, `company_code`, `branch_code`, `init_code` 20; `log_staging.co_code`, `branch_code` 20).
* `database/upgrade_to_v28_mysql55.sql` — Pass Slip Form (Forgot to Swipe / Log): the tables `pass_slips` (the slips filed by the employees) and `form_layouts` (the customizable layout of the printed form).
* `database/upgrade_to_v29_mysql55.sql` — Undertime Form: the table `undertime_apps` (the undertime applications filed by the employees; approved ones tag the undertime as Approved).
* `database/upgrade_to_v32_mysql55.sql` — `leave_approval_steps.level`; `employee_approvers.approver_id` 0 = the Immediate Superior (approver level 1 follows the superior).
* `database/upgrade_to_v31_mysql55.sql` — ladderized approval: `employees.approval_levels`, `approval_bypass`; the tables `employee_approvers` (the approver of each level of an employee) and `request_approvals` (the levels of each overtime request, pass slip and undertime form); `approval_levels` / `current_level` on `overtime_requests`, `pass_slips` and `undertime_apps`; `leave_approval_steps.approver_title`, `can_bypass`, `acted_by` and the role `approver` / status `bypassed`. Existing requests keep their single approval.
* `database/upgrade_to_v30_mysql55.sql` — Recruitment & Onboarding: the tables `job_vacancies`, `applicants`, `applicant_documents`, `job_applications`, `application_events`, `interviews`, `interview_panel`, `job_offers`, `onboarding_templates` (with the 18 standard tasks) and `onboarding_tasks`; `employee_documents.expires_on`, `remarks`, `source` and the document types `resume`, `certificate`, `onboarding`; the careers page settings.

The scripts are written for MySQL 5.5 (no `ADD COLUMN IF NOT EXISTS`; a small stored procedure
checks `information_schema` first), are safe to run more than once and never touch existing rows
except to fill the new `shifts.logs_per_day` column from the breaks already defined.

### Quick test server

```bash
php -S 127.0.0.1:8080 -t ihris
```

### Troubleshooting

* **"Forbidden" / "You don't have permission to access this resource"**: the `app`, `config`, `database`, `pages` and `uploads` folders are blocked from the browser on purpose (their `.htaccess` files deny access). Always open the site through `http://localhost/ihris/` or `http://localhost/ihris/index.php`, never a file inside those folders (for example `…/pages/login.php`). If the site root itself says Forbidden, check the last lines of Apache's `error.log` (XAMPP: `C:\xampp\apache\logs\error.log`); it names the file and the rule that blocked it.
* **Blank page or "Parse error"**: the app needs PHP 8.0 or newer. Old XAMPP bundles that shipped with MySQL 5.5 use PHP 5.x.
* **Leave-approval email links point to the wrong address**: set `app_url` in `config/config.php` to the address people use to open the site.

## 3. Demo accounts (when demo data is loaded)

| Username | Password | Role | Person |
|---|---|---|---|
| `admin` | `admin123` (must be changed at first sign-in) | System Administrator (Super Admin) | — |
| `hr` | `hr123` | HR Officer | Maria Santos, HR Manager |
| `payroll` | `payroll123` | Payroll Officer | Jose Reyes, Finance & Payroll Manager |
| `director` | `director123` | Supervisor (department head) | Antonio Cruz, Operations Director |
| `supervisor` | `super123` | Supervisor | Liza Garcia, Sales Manager |
| `pedro` | `pedro123` | Supervisor | Pedro Ramos, Production Manager |
| `employee` | `employee123` | Employee | Mark Villanueva, Sales Associate |
| `emp-0006` … `emp-0015` | `Welcome123` | Employee | Other employees |

Demo data covers **August–September 2026**: August has approved cutoffs and finalized payroll; September has attendance with designed exceptions (unauthorized OT, missing punches, a clock-in outside the geofence), pending leaves, loans, evaluations, disciplinary cases and a retroactive step increase. Change every password before using the system with real data.

## 4. Email-based leave approval (narrative 2.2)

* Each approval stage (immediate supervisor → department head → HR) gets an email with the leave type, dates, number of days and the remaining balance, plus **Approve / Return / Disallow** buttons.
* The buttons open a tokenized page (`index.php?p=leave_action&token=…`) that works without signing in. Each link is single-use and expires.
* The employee is emailed after each decision. Every email and action is time-stamped in the leave's approval trail and in **Administration → Email Outbox**.
* **Administration → Settings → Mail** has three delivery modes:
  * **Log only** (default): nothing is sent; open the emails in *Email Outbox* and click the buttons from there. Good for testing.
  * **SMTP**: built-in client with STARTTLS/SSL and login. For Gmail use `smtp.gmail.com`, port 587, STARTTLS, and an App Password.
  * **PHP mail()**: uses the server's mailer.
* Set `app_url` in `config/config.php` correctly, because approval links are built from it.

## 5. Module map

| Narrative section | Where in the app |
|---|---|
| 2.1 Employee masterfile / digital 201 | Personnel → Employee Masterfile (personal info, SSS/PhilHealth/Pag-IBIG/TIN, employment, history, scanned documents). Changes to rate, grade, pay group or branch are logged to history and flow to payroll; a past effective date creates retroactive pay. |
| 2.2 Leave management | Personnel → Leave Types / Leave Applications / Leave Balances & Accrual; My Workspace → My Leaves. Statutory leaves seeded (SIL, VL, SL, ML 105/+15/60, PL 7, Solo Parent 7, Special Leave for Women, VAWC 10, bereavement, emergency). Monthly/annual/service-based accrual, carry-over, cash conversion, forfeiture, year-end processing. |
| 2.3 Performance evaluation | Personnel → Evaluation Cycles / Competencies & Merit Matrix; Approvals → Team Evaluations; My Workspace → My Evaluations. Weighted KPIs + Likert 1–5 (self, supervisor, 360 peer); the overall rating drives merit increases, promotion and step recommendations, and can open a disciplinary case for poor performance. |
| 2.4 Salary grades & scaling | Personnel → Salary Grade Table (SG-1…SG-6, min/mid/max, steps) and Salary Scaling Simulator (across-the-board %, RTWPB wage order, grade restructure; flags pay below minimum; preview before commit). |
| 2.5 Organizational structure | Personnel → Organization Structure (multi-level tree, heads, reports per department, approval routing). |
| 2.6 Twin-notice rule | Personnel → Disciplinary Cases (NTE with at least 5 days to answer, explanation, hearing, evaluation, Notice of Decision; each step time-stamped; printable notices). |
| 2.7 Code of conduct | Personnel → Code of Conduct & Penalties (offenses + progressive penalty matrix; prior offenses counted automatically over a rolling 12 months). |
| 3.1–3.4 Statutory tables | Payroll → BIR Withholding Tax Table, SSS Contribution Table (with generator), PhilHealth Table, Pag-IBIG Table. All editable, dated by *effective from*. |
| 3.5 OT & premiums | Payroll → Overtime / Premium Table (125%, 130%, 169%, 200%, 260%, ND 10%, combined). |
| 3.6 Lates & undertime | Payroll → Lates / Undertime Table + Administration → System Settings (per-minute or bracket deduction, grace period, habitual tardiness threshold; flagged employees can be sent to a disciplinary case from Attendance → Attendance Exceptions). |
| 3.7 Attendance integration | Payroll runs pull the approved attendance cutoff; discrepancies are listed as run exceptions before finalization. |
| 3.8 Deductions | Payroll → Deduction Types / Employee Deductions (unlimited types; Art. 113 checks for employee consent and the 20% cap on accountability deductions; minimum take-home pay floor). |
| 3.9 13th month & benefits | 13th-month runs (PD 851), de minimis ceilings with excess moved to the ₱90,000 other-benefits pool, company benefits with eligibility rules. |
| 3.10 Subsidiary ledgers | Payroll → Subsidiary Ledgers (SSS/Pag-IBIG loans, company loans, cash advances, payables, accrued benefits), posted and reconciled on every finalized run. |
| 3.11 Reports | Reports → Payroll Register, Monthly Payroll Summary (with budget variance), Branch Cost Allocation, Government Remittances (SSS R-3/R-5, PhilHealth RF-1, Pag-IBIG MCRF, BIR 1601-C), Year-to-Date & BIR 2316 (with alphalist), Department Reports, Audit Trail. |
| 3.12 Multi-branch | Payroll → Branches / Employers, default branch for statutory deductions, per-branch payslip lines, consolidated payslip, inter-branch cost allocation report. |
| 3.13 Other payroll | Pay groups, bank file, payslip PDF self-service, retroactive pay, final pay (due within 30 days of separation). |
| 4.1 Biometric summary | Attendance → Daily Time Records (punches compared with the shift: lates, undertime, OT, night differential, absences). |
| 4.2 Biometric log import | Attendance → Biometric Log Import (.txt/.dat) with configurable import profiles (delimiter, column mapping, date format, punch codes). |
| 4.3 Excel/CSV import | Attendance → Excel / CSV Import (.xlsx/.csv) with validation; unmatched or conflicting rows go to the Import Review Queue for HR. |
| 4.4 Web/mobile check-in | My Workspace → Time Clock (GPS / Selfie) (GPS geofence per branch + live selfie). Out-of-fence or unverified punches go to Attendance → Web Check-in Verification. |
| 4.5 Unified DTR & payroll push | Attendance → Cutoffs & Summaries (process, review exceptions, net out approved leaves, approve and lock, then send to payroll). |
| Recruitment & onboarding | Recruitment & Onboarding → Recruitment Dashboard, Job Vacancies, Applicants, Applications Pipeline, Interview Schedule, Job Offers, Onboarding, Onboarding Checklist Templates; public careers page `index.php?p=careers`; My Workspace → My Interviews, My Onboarding & Documents; Personnel → Employee Documents; Reports → Recruitment Report. |
| Built-in documentation | Main → User Manual (browse by section, search every article, a screenshot on every article), plus **Help** in the top bar of every screen. |

### Additions in version 3

| Request | Where in the app |
|---|---|
| Leaves deducted from the gross hours of monthly-salaried employees | Payroll System (PAY) → Payroll Transaction / Payroll Transaction II / Payroll Batch Transaction (and the same screens under Attendance). The perfect-attendance hours of the period are shown; VL, SL, EL, OL and PM lower *Hours work* automatically as they are typed and again on save. |
| Employee's transactions with **terms** (loans, advances, long-term items) | Payroll System (PAY) → Employee's Transactions: Terms (paydays), Trans. term (every pay, 1st/2nd/3rd/4th pay), monthly interest rate, interest amount, Trans/PD principal and interest, trans. date, start date, document no., Co./Branch, live preview. Listing with ST, principal, interest, terms paid, per pay, total paid, balance; **View** opens the ledger and schedule (payment outside payroll, amortization change, cancel, re-activate). Payroll runs take one installment per matching payday and post it at finalization. |
| Audit trail of all actionable items | System → Audit Trail (also under Reports): every sign-in, create, change, approval, compute, finalize, import, export, print and settings change, filterable by user, module and action, with links to the records. |
| Import multiple employees from CSV | Personnel (PIS) → Import Employees (CSV) or the Import CSV button on the Employee Masterfile: template download, validation and preview, defaults for blank columns, optional portal accounts, update-existing mode, import batches. |
| Menu "Pay Trans" renamed | Now **Payroll System (PAY)**. |
| Save & New on the employee form | Personnel (PIS) → New employee → **Save & New** keeps the company, pay code, shift, unit, type and group for the next record. |
| Import attendance logs shown in the Attendance Entry format | Attendance (AMS) → Import Attendance Logs → View: *Attendance entry format*. One row per employee and day with the log columns of the shift code (2, 4 or 6 logs), the status of the day and a link to Attendance Entry. |
| Log columns follow the shift code | Setup → Shift Table → *Logs per day* (Auto / 2 / 4 / 6). Attendance Entry shows Time in, Break out 1, Break in 1, Break out 2, Break in 2 and Time out according to the shift. |
| AMS screens renamed | Attendance Summary Entry, Attendance Summary Entry II, Attendance Batch Transaction Entry. *Approve* is now **Close attendance**: the closed period appears in the three payroll transaction screens, where the payroll master may still encode directly. |
| New employees in Payroll Transaction Setup | A newly added active employee appears in the employee list of every open period immediately. |

### Additions in version 5

| Request | Where in the app |
|---|---|
| System renamed to **G-SMaRT HRIS** | Sign-in page, sidebar, browser tab, footer, e-mails, manual. The name is the *System name* setting (System Settings → General), so it can be changed again without editing files. The folder `ihris`, the database and `config/config.php` stay as they are. |
| *No BREAK log on SHIFT w/ break as ABSENT* (every break must be logged) | Attendance → Policies. The shift is split at its breaks into work segments; a segment whose opening or closing log is missing is absent. Shift 8:00–12:00 / 1:00–5:00: logs 8:00, 12:01, 5:05 → no break in → 1:00–5:00 absent (4 hrs); logs 7:57, 5:15 → no break out and no break in → 8 hrs absent. A punch between the in and the out is placed on the nearest scheduled break log, so 8:00, 12:58, 5:05 reads as a break in with the break out missing. With *…as UNDERTIME* the same minutes are counted as undertime. The DTR shows *No break in 1 log*. Days computed before are rebuilt when shown. |
| Duplicate logs | `# of minutes between LOGS w/ same TYPE as INVALID` again drops only a repeat of the same log type (or of two untyped punches), so a short 15-minute break is always kept. |
| Multi-location hours listed by Co. / Branch | Payroll Batch Transaction and Attendance Batch Transaction Entry: choosing a company / branch lists its employees **and** everyone whose multi-location entry has hours there. Their row shows only the hours of that branch (*Part of a multi-location transaction*); saving it changes that location and the total becomes the sum of the locations again. All companies lists every transaction whole. |
| Payroll Register and payslips by branch | Payroll Batch Register → Co. / Branch: the employees of the branch plus the multi-location employees who worked there, each with only the pay earned in that branch, its share of the employer contributions and the deductions when it is the deduction source (*Branch part*). The branch totals of all branches add up to the *All* register. **Branch payslip** opens the payslip on that branch's tab. Print Payslips with a company / branch prints the branch payslip of those employees; with All, one consolidated payslip each (or split). Print and CSV export follow the same filter. |

### Additions in version 44: no attendance, transactions or payroll for the Resigned, Terminated and Retired

No database change, no stylesheet change.

| Request | Where in the app |
|---|---|
| Employment status Resigned, Terminated or Retired: not included in Payroll Runs (Process) | `payroll_run_employees()` leaves them out of the regular, special and 13th month runs (the Final Pay still pays them); a recompute removes a line computed before the status changed; the Payroll Computation form no longer offers their names in Employee / ID. |
| Not included in Process Attendance | Process Attendance, Auto-Generate and every summarizing of a period (`pay_group_employees()`) skip them. |
| Attendance Summary Entry, Attendance Summary Entry II, Attendance Batch Transaction not available to them | Not listed (`pt_period_employees(..., ['payable' => 1])`); opening one by its link shows a notice; Attendance Transaction Closing leaves them out too. |
| Payroll Transaction, Payroll Transaction II, Payroll Batch Transaction not available to them | The same; Multi-Location Entry is read-only for them; `pt_save()` refuses a transaction for them, and the CSV / Excel import of transactions rejects their rows. |
| No payroll computed, names not selectable in payroll processing | All of the above together. Their past transactions, payslips and reports stay as they were. |

### Additions in version 43: resolve payroll exceptions together, Excel export of every report

No database change. The stylesheet loads as `app.css?v=51`. New file `app/xlsxwrite.php` (Excel writer, no extension needed besides zlib); `app/bootstrap.php` loads it.

| Request | Where in the app |
|---|---|
| Copy the resolution note to the succeeding exceptions | Payroll Runs › a run › Exceptions & discrepancies: type a note on one row and press **Copy down**; the note goes to every open exception below it and they are ticked. |
| Select the attendance exceptions and resolve them all at once | The same card: **Select all open**, or **Select type** (for example Attendance Not Closed) ticks the exceptions; **Resolution note for the selected** + **Resolve selected** resolves them in one step, each row keeping its own note (an empty row note takes the note for the selected, else "Reviewed"). One row still resolves alone with its **Resolve** button or Enter. |
| Export the Payroll Batch Register to Excel, also Payroll Batch Register II | **Export Excel** beside Export CSV: title, run, selection, the Earnings / Deductions headers, one line per employee or the totals of Totals / Summary only, the department sub-totals when *Sub-total by department* is ticked, the grand total; Others and Adv./AR/Sal Loans follow what is unfolded; legal landscape, fit to the page width. |
| Excel as an option besides CSV on all the other exports (AMS, PIS, PAY) | Every *Export CSV* has an **Export Excel** beside it: Employees, Employee Documents, the Attendance Summary, Attendance Logs and Detailed reports, Approved / Unauthorized Undertime, Payroll Register (Reports), Earnings & Deductions, Loans & Ledgers, 13th Month, Remittance, Monthly, Journal, YTD alphalist, the payroll reports (Monthly Contribution, YTD, Bank / Cash listing …), the 201 Masterlisting, Bank File (Download Excel), the "Format with the employees …" of the data imports, the Recruitment lists and report and the Audit Trail. The workbook has the same columns as the CSV: bold headers kept in view, a filter on every column, amounts as numbers; employee numbers with leading zeros, TINs and account numbers stay text. |

### Additions in version 42: search as you type in the batch grid and on Multi-Location Entry

No database change. The stylesheet loads as `app.css?v=50`, the script as `app.js?v=46`.

| Request | Where in the app |
|---|---|
| Search facility on Company / branch (Masterfile Batch Edit) | Personnel › Masterfile Batch Edit: a Company / branch cell opens a search box with the matching companies / branches below it; Enter or a click picks one, Esc keeps the old value. |
| Search facility on Employee group | The same for the Employee group cells (also Department, Immediate Superior, Job, Shift, Location, Pay group, and any list longer than 10 choices in the other entry grids). |
| Multi-Location Entry from Attendance Summary Entry and Attendance Summary Entry II | *+ Add a company / branch / division* is searched as you type (code or name), its list shown over the grid. |
| Multi-Location Entry from Payroll Transaction and Payroll Transaction II | The same screen and the same search. |

### Additions in version 41: Immediate Superior as approver level 1, positions from the PIS, re-routing of pending requests

Database version **32** (applied by itself on the next page load, or import `database/upgrade_to_v32_mysql55.sql`).
The stylesheet loads as `app.css?v=49`, the script as `app.js?v=45`.

| Request | Where in the app |
|---|---|
| Rename "Immediate supervisor" to "Immediate Superior" | Employee form, Masterfile Batch Edit, the Employee Masterlist report, the employee import template, the 201 file, the DTR print and the manual. |
| The Immediate Superior is automatically Approver, level 1, with his position from the PIS | Edit employee › Approvals: level 1 shows the Immediate Superior and his position; it follows the Immediate Superior field (also when he is changed later: level 1 is stored as "the Immediate Superior"). Another approver can still be chosen for level 1. |
| Level 2, 3 … : position from the PIS when available, otherwise typed | Choosing an approver fills *Position as approver* with his position in the PIS ("From the PIS"); when the PIS has none, the field is typed. A typed position is kept; one equal to the PIS follows the PIS. |
| With 2 or more levels, the level 2 approver replaces the default "HR" step | Saving the approvers re-routes the requests still pending: a leave routed "Step 1 Supervisor, Step 2 HR" goes to the level 2 approver instead of HR (the level already approved stays approved), and the overtime, pass slips and undertime get the same levels. New requests follow the levels from the start. |

### Additions in version 40: ladderized approval of leave, overtime, pass slips and undertime

Database version **31** (applied by itself on the next page load, or import `database/upgrade_to_v31_mysql55.sql`).
The stylesheet loads as `app.css?v=48`, the script as `app.js?v=44`.

| Request | Where in the app |
|---|---|
| Ladderized approval based on the rank and position of the employee: 1, 2, 3 or more approvers | Personnel › Employee Masterfile › Edit › **Approvals**: *Approval levels* (1 to 5) and, for each level, the **approver** and his **Position as approver**. For many employees at once: Personnel › **Approval Levels & Approvers** (filter by company / branch, department, employee group, rank category or position, tick, set the levels and apply). |
| By default one approver; with 2 or more the name and position of each approver must be defined | One level with no approver named = the immediate superior (then the department head / HR) as before, and the leave follows its leave type. With 2 or more levels every level must name an approver (no duplicates, never the employee himself); the position defaults to the approver's own position. |
| Leave, overtime, pass slips and undertime follow the levels | Level 1 is e-mailed and decides first in **Approvals › Pending Approvals** (the leave also from the e-mail link); approving passes the request to the next level, the highest level completes it (the pass slip times are then posted, the undertime tagged, the overtime authorized). A rejection (Disallow / Return for a leave) at any level ends it. Each request shows its levels: approved, for approval, waiting, bypassed. |
| Allow bypass of approval | Ticked: the highest-level approver sees the request from the start ("you may approve at once") and is e-mailed when it is filed; his approval completes it and the levels still open are marked *Bypassed*. |

Approvers who are not supervisors get the Pending Approvals page by themselves. HR acts on a level only when its approver has no
active account (recorded on his behalf); the administrator may act on any level. The printed Pass Slip / Undertime forms can sign
with *Approver, level 1* to *level 5* (Form Design › Signatories).

### Fix after version 38 (2): blank Attendance Batch Transaction Entry for roles other than the administrator; menu order

No database change.

* **Blank page:** a user whose role is not an administrator role (for example *Timekeeping and Payroll Master* with the right
  *Attendance Batch Transaction Entry*) got a white page on Attendance (AMS) › Attendance Batch Transaction Entry when the period
  has many employees. For those users every page goes through a filter that hides the buttons and links they may not use; on a
  very large page (hundreds of employees, several MB of HTML) the regular expression of that filter ran out of PCRE's
  backtracking limit and returned nothing. The filter now finds the forms and links with a plain scan that works for any page
  size (`app/permissions.php`), and keeps a form as it is if a check cannot run (the server still checks every action). The
  same applies to the other large grids (Payroll Batch Transaction Entry and the like). No `php.ini` change is needed.
* **Menu:** Attendance (AMS) now lists **Attendance Entry (logs)** first, then **Process Attendance**.

### Fix after version 38: paid leave of a multi-location transaction

No database change. In Payroll › Multi-Location Entry, the paid leave hours (VL, SL, EL, OL, P/M) and the unworked holiday hours
are now paid at the company / branch where they are entered, like the hours work. Example: 8 hrs VL at NBJ Canduman and 8 hrs VL at
NBJ Basak Mandaue, at 72.75 an hour, pay VL 582.00 on each branch line of the register and on each branch payslip (before, 1,164.00
went to the deduction source). The consolidated payslip, the gross, the deductions and the net pay are unchanged. Recompute the
payroll runs that are not finalized yet to apply it (finalized runs keep their figures).

### Additions in version 38: Recruitment & Onboarding (vacancies, careers page, applicants, interviews, offers, hiring, onboarding)

Database version **30** (applied by itself on the next page load, or import `database/upgrade_to_v30_mysql55.sql`).
The stylesheet loads as `app.css?v=46`, the script as `app.js?v=43`.

**Setup**

1. Copy the files over the old ones and open the site once (the database upgrades itself to version 30), or import
   `database/upgrade_to_v30_mysql55.sql` into each company database. A new installation imports `database/ihris_mysql55.sql`
   (clean) or `database/ihris_mysql55_demo.sql` (sample data, which now includes vacancies, applicants at every stage,
   interviews, offers and a hired employee with onboarding).
2. Make sure the web server can write to `uploads/` (resumes go to `uploads/recruitment/`, documents of hires to `uploads/documents/<employee id>/`).
   The PHP `fileinfo` extension checks that each uploaded file is really a PDF, Word or image file.
3. Recruitment & Onboarding → Recruitment Dashboard → **Careers page and notifications**: the page title, introduction,
   data privacy consent, the e-mail notified of new applications and the acknowledgment e-mail to applicants.
4. Roles and Permissions: the new module **Recruitment & Onboarding** is given to the HR role. Interviewers need no
   recruitment access: My Workspace → My Interviews shows them only the interviews they sit in.
5. Share the careers page link (`index.php?p=careers`; with several companies `index.php?p=careers&company=COMPANYCODE`,
   the Recruitment Dashboard shows the right link).

| Request | Where in the app |
|---|---|
| Job vacancy management (description, qualifications, department, position, employment type, slots, deadline; draft, open, closed, filled) | Recruitment & Onboarding → **Job Vacancies**. Open vacancies with a description appear on the careers page until the deadline; a vacancy turns Filled by itself once all its slots are hired. Each vacancy has a board of its applicants by stage. |
| Applicant profiles, contact information, resumes, supporting documents and application history | Recruitment & Onboarding → **Applicants** (one profile per e-mail; walk-in, referral and job-board applicants are encoded by HR). The profile shows the documents, every application and the history of status changes. |
| Public careers page | `index.php?p=careers`: search the openings, open one, apply with the profile, resume, up to 5 supporting documents, cover letter and data privacy consent. Acknowledgment e-mail to the applicant, notification to HR. Spam protection (hidden field, minimum fill time, limits per connection). |
| Search and filter applicants by vacancy, qualifications and status | Applicants: find by name, e-mail, skills, school or course; filter by vacancy, stage, education, years of experience and source. CSV export. |
| Recruitment stages Submitted, Screening, Shortlisted, Interview, Job Offer, Hired, Rejected | Recruitment & Onboarding → **Applications Pipeline** (stage bar, bulk move with optional e-mail) and the application page (steps, screening notes and rating, interviews, recommendation, offer, hire, reject, notes). Every change is kept in the history and the audit trail. |
| Interview schedules, interviewer assignments, evaluations and hiring recommendations | Schedule on the application (date, mode, place, panel; e-mails to the panel and the applicant). **Interview Schedule** lists them by day; the interviewers rate (1-5), recommend and comment in **My Workspace → My Interviews**. The hiring recommendation is recorded on the application. |
| Job offers (position, department, salary, employment type, start date), acceptance or rejection | Prepare, send and print the offer letter on the application; record Accepted / Declined / Withdrawn. Recruitment & Onboarding → **Job Offers** lists them (salary hidden from users with a salary restriction). |
| Convert hired applicants into employee records with their information and documents | **Hire** on an application with an accepted offer: creates the employee (name, contact, birth date, sex, civil status, education, previous employer from the profile; position, department, company / branch, salary, employment type and date hired from the offer), copies the documents to the 201 file, creates the onboarding checklist and the self-service account. |
| Onboarding checklists (requirements, contract, orientation, equipment, account setup) and outstanding requirements | Recruitment & Onboarding → **Onboarding** (progress of each new hire) and **Onboarding Checklist Templates** (18 standard tasks: SSS, PhilHealth, Pag-IBIG, TIN, NBI, medical, PSA, diploma, photos, contract, orientation, ID, uniform, biometrics, HRIS account, bank account). Done / Waive, upload, person in charge, due date, notes. |
| Employee self-service | My Workspace → **My Onboarding & Documents**: the new hire uploads his requirements (HR checks and completes them) and sees the documents of his 201 file. |
| Document tracking | Personnel → **Employee Documents**: every 201-file document with its expiry date (expired, expiring in 30 / 60 / 90 days), and the missing requirements of new hires; CSV export. The 201 file takes an expiry date and remarks per document. |
| Recruitment dashboard, notifications and reports | **Recruitment Dashboard** (open vacancies and slots, pipeline, interviews, offers, hires, onboarding, manpower by department). The main Dashboard shows a Recruitment & onboarding card (applications to screen, interviews, offers waiting, overdue onboarding, interviews to evaluate, requirements to submit). Reports → **Recruitment Report** (by vacancy, stage and source; offers and acceptance rate; hires and days to hire; print and CSV). |

New tables: `job_vacancies`, `applicants`, `applicant_documents`, `job_applications`, `application_events`, `interviews`,
`interview_panel`, `job_offers`, `onboarding_templates`, `onboarding_tasks`. `employee_documents` gets `expires_on`, `remarks`,
`source` and the types Resume, Certificate / license and Onboarding. Settings group `recruitment`.

### Additions in version 37: one, two or more companies / branches on the Employee Masterfile and the Masterfile Batch Edit

No database change. The stylesheet loads as `app.css?v=45`, the script as `app.js?v=43`.

| Request | Where in the app |
|---|---|
| Employee Masterfile: Branch with incremental searching, one, two or more branches | Personnel → Employee Masterfile → **Branch**: a list of check boxes with **Find** (narrows as you type), All, Clear and Done. Nothing ticked = all branches. The list of employees follows at once. |
| Employee Masterfile: a "Company" filter, incremental searching, one, two or more companies | New **Company** filter next to Branch (the companies of the Company Table, by company code or name), with the same Find and check boxes. Company and Branch can be combined; Export CSV and Batch edit carry the choices along. |
| Masterfile Batch Edit: one, two or more companies or branches | Personnel → Masterfile Batch Edit → **Company** and **Branch** take several choices the same way; the grid refreshes when the list is closed (not while there are unsaved changes). |

A multi-choice list that would run past the right edge of the page now opens toward the left.

### Installable app (home-screen icon) for phones and computers

G-SMaRT HRIS can be installed as an app (PWA): it gets its own icon on the phone's home screen / app drawer (or the computer's Start menu / dock) and opens **full screen, without the browser bar**, always on the latest version of the site. No app store and no separate code: the same website, the same database.

* **Android (Chrome)** and **computers (Chrome / Edge)**: open the HRIS and press **Install app** (top bar, or the *Install the app* box on the sign-in page; when the browser does not offer the install itself, the button explains the steps of that browser), or use the browser menu → *Install app* / *Add to Home screen*.
* **iPhone / iPad (Safari)**: Share → **Add to Home Screen** (the sign-in page says so).
* Long-press the icon on Android for shortcuts to the Time Clock, My Daily Time Record and My Payslips.
* Without internet the app shows a *No internet connection* page with Try again, instead of the browser's error page. Pages are never stored on the phone (they hold personal and payroll data); only the stylesheet, scripts and icons are cached so the app opens quickly.
* It needs **HTTPS** (as the GPS / selfie Time Clock already does). Each client domain (e.g. hris.g-smart.net, nbjhris.g-smart.net) installs as its own app; the app name follows System Settings → System name.
* Files: `manifest.php` (app name, colors, icons, shortcuts), `sw.js` (service worker), `offline.html`, `assets/icons/` (app icons). Upload them to the same folder as `index.php`. The stylesheet loads as `app.css?v=45`, the script as `app.js?v=42`.

### Additions in version 36: Undertime Form (Approved / Unauthorized undertime) and the BDO File

Database version 29: open the site once (it upgrades by itself) or import `database/upgrade_to_v29_mysql55.sql` (MySQL 5.5, safe to run more than once; it adds the table `undertime_apps`). The stylesheet loads as `app.css?v=43`, the script as `app.js?v=40`.

| Request | Where in the app |
|---|---|
| Undertime Application Form in My Workspace, approved like a leave or an overtime request | My Workspace → **Undertime Application Form**: date, the time in / time out (they follow the logs of the employee's shift on that date: 2, 4 or 6 logs, and are filled from the logs when the day is recorded), the total hours (the Daily Time Record's undertime, or an estimate from the schedule before the day is processed) and the reason / purpose, several dates per form. The immediate superior (else the department head, else HR) is emailed and decides in Approvals → Pending Approvals; HR sees all in Attendance → **Undertime Applications**. A pending form can be cancelled; any form, or a blank one, can be printed or saved as PDF. |
| Distinction between Approved and Unauthorized undertime, nothing differs in the computation | The undertime is computed by the Daily Time Record exactly as before. A date with an approved Undertime Form is tagged **approved**, every other undertime **unauthorized**: shown under the UT column of Daily Time Records and on the day's DTR screen. |
| Reports for Approved Undertime and Unauthorized Undertime | Reports → **Approved Undertime Report** and **Unauthorized Undertime Report**: date range, company / branch, department, employee group / type, Find (as you type); one row per employee and date (shift, time in / out, undertime h:mm, form no. / approver / reason, or "pending" remarks), subtotal per employee and grand total; Print / PDF and CSV. |
| Undertime Form fully customizable (Header, Footer, Logos, Signatories): company / branch name, address, contact no., series no., logo, time in / out by the shift's logs, date of undertime, footer with the position and format of the signatories | Attendance → **Undertime Form Design**: paper (half letter landscape like the sample), margins, font; left / right logos (company logo, uploaded image or none); header lines ({company_name}, {company_address}, {branch_name}, contact no. ...); form name and series no. (HRUF-{no}, e.g. 260045) and its position; employee fields; table headings, IN / OUT pairs (by the shift or fixed), widths, rows, formats; signatories by row and column with label, caption, name printed, bold caption, Note, size, spacing; footer Note line and text. Live preview; Restore original layout. |
| A field for the Company Code provided by BDO and the 2-digit batch number, auto increment | Process & Registers → Bank File / Payroll ATM → **BDO File** box: *Company code (provided by BDO)*, saved per company / branch (Save company code); *Batch number* 01 to 99, increased after each download (with *Start again at 01 on every new upload date*); it can be typed over. |
| "BDO File", a separate file format (BDO Regular ATM Payroll File Format) | **Download BDO File**: a text file named Company code + upload date MMDDYY + batch number (e.g. XXX07311501.txt), one line per credit: the 12-digit account number, a single tab and the amount with two decimals (`000660000016<TAB>12345.00`), lines ended by CR LF. Only BDO accounts (or no bank given) with 10 to 12 digits are included (padded with zeros to 12); the others are marked in the list. The first lines are previewed before the download. |

### Additions in version 35: incremental searching everywhere and the Pass Slip Form (Forgot to Swipe/Log)

Database version 28: open the site once (it upgrades by itself) or import `database/upgrade_to_v28_mysql55.sql` (MySQL 5.5, safe to run more than once; it adds the tables `pass_slips` and `form_layouts`). The stylesheet loads as `app.css?v=42`, the script as `app.js?v=39`, the PDF script as `pdf.js?v=33`.

| Request | Where in the app |
|---|---|
| Incremental searching on the filters (Employee Leave Entry, Masterfile Batch Edit, Employee Masterfile, Employee Shift Entry, Batch Shift Define, Process Attendance, Attendance Entry, Auto-Generate, Attendance Summary Entry, Transaction Payment ...) | Every filter form that filters employees, companies / branches, departments or employee groups now works without Apply: typing in Find employee / Employee narrows the rows at once and the page refreshes with the result after a short pause (the cursor stays in the box, Enter refreshes at once); choosing a company, branch, department, group, status or period applies at once; a multi-pick list applies when it is closed. Nothing is reloaded while a grid has unsaved changes. |
| Every Employee, Company / Branch, Department and Employee Group list of the Payroll System (and the rest of the system) searchable | The drop-down lists of employees, companies / branches, departments and employee groups are type-to-search lists (type part of the name or code, arrow keys and Enter to pick); the multi-pick lists (Co. / Branch, Department, Employee group ...) always have a Find box. |
| Employee name filter in Web Check-in Verification, Overtime Authorizations and Attendance Exceptions | A new **Employee** box (name, employee no. or biometric ID) on each filter, searched as you type; the filter is kept after approving / verifying / resolving. |
| PASS SLIP FORM (Forgot to Swipe/Log) in My Workspace, approved by the immediate superior like a leave or an overtime request | My Workspace → **Pass Slip (Forgot to Swipe/Log)**: the employee enters the date(s) and only the missing time(s) in the columns of the form, with the reason, and submits; the immediate superior is emailed and decides in Approvals → Pending Approvals (HR sees every employee in Attendance → **Pass Slips (Forgot to Swipe/Log)**). Approval posts each time to the raw logs as a manual log *PASS SLIP &lt;no&gt;* and recomputes the day (a closed day or a log already there is skipped); the employee is emailed the decision. A pending slip can be cancelled. Any slip, or a blank form, can be printed or saved as PDF. |
| The form fully customizable as to Text, Margins and Logos, columns and rows | Attendance → **Pass Slip Form Design**: paper and orientation, the four margins (mm), font and size; left and right logo (company logo, uploaded image or none, with height); the header lines (company name, address, telephone numbers, any text, size / bold / italic, {company_name} {company_address} {branch_name}); the form number (e.g. HRPSF-{no}, {no} = year + running number, 26089) and the form name; the employee fields (Employee, Position, Department, Date Filed, I.D No. ... and their side); the rows (date label and format, most dates per slip, rows on a blank form, row height) and the columns (group such as MORNING / AFTERNOON, column name such as TIME IN, and the log type each one posts); reason, signatories (Requested by, Approved by, Manager, CEO, CFO, Received by ... by row and column, with Note) and footer. A live preview follows every change; Restore original layout brings back the sample form. |
| Pass slips in the role permissions | System → Roles: *Pass Slip (Forgot to Swipe/Log)* under My Workspace (View, Create, Print; every role), *Pass Slips* (View, Approve, Reject, Print; HR and Supervisor) and *Pass Slip Form Design* (View, Configure; HR). |

### Fix after version 34 (2): the other large grids no longer hang either

Every page was checked with 355 employees. The same light grid (plain cells, one editor at a time, Enter / arrow keys / Tab to move, Esc to cancel) is now used by:

* **Masterfile Batch Edit**: up to 500 employees x the chosen columns were 2,500 lists with 14,600 choices and 1,500 boxes (650-770 ms of blocking on a fast PC); now about 160 ms, no freeze when scrolling. The choices of each list column are written once; Save still sends only the changed cells; Undo changes and the change counter work as before.
* **Employee's Bank Setup**: one bank, account no. and account type per employee (700 boxes and 360 lists); Save now sends only the changed rows.
* **The grids of every CSV / Excel import** (setup tables, Payroll / Attendance Transaction, Employee's Transactions, Fixed Transactions, deductions, benefits ...): a page of 120 rows x up to 57 columns was up to 6,900 boxes. Wrong cells stay red and turn amber when corrected, Remove, Check data and Save work as before.

The screens with one checkbox per employee (Auto-Generate Transactions, Attendance Closing, Batch Shift Define, User Access) stay as they are: checkboxes are light and those pages load in about 0.1 s with 355 employees. The stylesheet loads as `app.css?v=41`, the script as `app.js?v=38`.

### Fix after version 34: "Page Unresponsive" on Attendance / Payroll Batch Transaction Entry

With several hundred employees in a period the batch grid held thousands of number inputs (348 employees x 41 columns = about 14,000), which made the browser freeze while loading, scrolling and typing. The grid is now a light grid: the cells are plain table cells and only the cell being edited holds an input. Click, tap or Tab into a cell to type; Enter or the arrow keys move to the next cell, Esc cancels the cell. Totals, the leave rule of the monthly-rated (hours work = perfect hours less leaves), View column, Split and the unsaved-changes warning work as before, and Save batch now sends only the rows that were changed. Measured with 349 employees: no freeze when scrolling or hovering (was 150-250 ms per scroll step), typing a value about 60 ms (was about 1.8 s). The stylesheet loads as `app.css?v=40`, the script as `app.js?v=37`.

### Additions in version 34: Per Count benefits and the Penalty Tickets deduction

Database version 27: open the site once (it upgrades by itself) or import `database/upgrade_to_v27_mysql55.sql` (MySQL 5.5, safe to run more than once; it adds *Per Count* to `benefit_types.given_at` and `deduction_types.computation`, and `benefit_types.count_field`). The stylesheet loads as `app.css?v=39`, the script as `app.js?v=36`.

| Request | Where in the app |
|---|---|
| Connect Meal Comp of the Payroll Transaction to the Benefits Table: "Per Count" in Given at; 100 in the Benefits Table x 11 in the Payroll Transaction = 1,100; same for Meal Compensation OT (count) | Company Parameters Setup → Benefits Table → Given at **Per Count**, then **Count from (Payroll Transaction)**: *Meal compensation (count)* or *Meal compensation OT (count)* (shown only for Per Count; one active benefit per count). The payroll pays Amount x count as a benefit line ("Meal Compensation (11 × 100.00)" = 1,100) with the benefit's tax treatment / de minimis ceiling, to every employee with the count in the period; an Employee Benefits enrollment of the benefit gives its own amount per count. Its own column in Register II, its line on the payslip. |
| Rename the tickets to "Penalty Tickets", a deduction connected to the Employee Transaction Table | Payroll Transaction Setup / II / Batch Transaction, CSV import, payslip: *Meal tickets availed (count)* is now **Penalty Tickets (count)** (column *Penalty Tickets*; the CSV key stays `tickets`). |
| A computation "Per Count" in the Employee Transaction Table: 50 x 11 tickets = 550, a deduction | Employee Transactions Table Setup → Deductions → Computation **Per Count (x Penalty Tickets)** (one active code). The payroll deducts Default amount x Penalty Tickets ("Penalty Tickets — 11 × 50.00" = 550) in the register column of the code and the Penalty Tickets line of the payslip; an Employee Term Loan/Payables deduction of the code gives its own amount per ticket and is not deducted a second time. |
| Connectivity shown on the entry screens | Under each count of the Others the Payroll Transaction screens show what applies: "Paid: x 100.00 (MEALCOMP, Meal Compensation)", "Deducted: x 50.00 (TICKETS, Penalty Tickets)", or the Payroll Parameters rate when no Per Count code is set (those rates keep working as before, their labels say so). |

### Fix after version 33: "Data too long for column 'code'" when importing the Company Table

Database version 26: open the site once (it upgrades by itself) or import `database/upgrade_to_v26_mysql55.sql` (MySQL 5.5, safe to run more than once). The Company Table's *Unique short code* takes up to 40 characters (was 20), *Company code*, *Branch code (BCde)* and *Init code* up to 20 (were 10), and so do the codes kept with the imported attendance logs. Every import of a setup table now checks each text against the size of its column at **Load and check / Check data**: a value that is too long is marked in red ("Too long: at most 40 characters, this one has 48") instead of passing the check and failing at **Save to database**; the format lists the size ("Up to 40 characters"), and the New / Edit forms of those tables stop typing at the size of the column. Nothing of a failed save is ever written (the save is one transaction).

### Additions in version 33: frozen register columns, Employee Group import, multi-company processing, final closing warning

No database change (database version stays 25). The stylesheet loads as `app.css?v=38`, the script as `app.js?v=35`.

| Request | Where in the app |
|---|---|
| Freeze the Emp. No. and Employee name when the Payroll Register is scrolled sideways | Payroll Batch Register and Register II: the two columns stay at the left (with a shadow while scrolled), on desktop and phone; in *Totals / Summary only* the Totals by columns stay instead; the department name of *Sub-total by department* stays in view. Print and CSV are unchanged. |
| Import facility for the Employee Group Table, with the rows shown in a form to edit or delete before saving | Company Parameters Setup → Employee Group Table → **Import from CSV / Excel** under the table: Download format → Load and check → every row in an editable grid (wrong cells marked with the reason, Remove per row) → Check data → Save to database. Rows are matched on the Code (update) or added. Log / Grp takes Y / N, Active takes Yes / No (or Y / N). Every import of the system now also accepts an Excel .xlsx / .xls file (first worksheet). Permission *Employee Group Table: Import* (given to the roles that can create employee groups). |
| Select 1, 2 or more companies for Process Attendance | Attendance (AMS) → Process Attendance → **Company Code** is a multi-pick (Find, All, Clear, Done); the employees of every ticked company are listed and processed; the Process panel and the audit trail show the companies. |
| A second message when closing the payroll period | Period Closing → **Close**: after the first confirmation a second window states that *Payroll Closing is the final process of the payroll period*, that the payroll computation can no longer be edited and that all transactions are posted as the final output; *I understand* must be ticked before *Yes, close the period*. The server refuses a closing without it. |
| Filters Company, Branch, Employee Group and Department in Attendance Exceptions | Attendance (AMS) → Attendance Exceptions: Company, Branch (multi), Employee Group (multi), Department (multi, with the units under it); they apply to the open exceptions and to the tardiness monitor, with the Selection line and a Clear button. |
| "Do not show zero tax withheld" in the Withholding Tax Report | Reports → Periodical / Monthly / YTD Reports → Withholding Tax Report: the checkbox lists only the employees with tax withheld (in the YTD detail the periods without tax are left out too); shown in the Selection line, the print and the CSV. |

### Additions in version 32: salary restriction per user (top management)

Database version 25: open the site once (it upgrades by itself) or import `database/upgrade_to_v25_mysql55.sql` (MySQL 5.5; it adds the table `user_salary_exclusions`). Nothing changes for a user until the Super Admin ticks employees for that user.

| Request | Where in the app |
|---|---|
| A user like the HR Officer, who may view Basic Salary, 201 Masterlisting, Payslips and Payroll Register, is restricted from the salary of certain employees (the top management); he / she sees every other employee | System → User Access & Permissions → choose the user → **Salary restriction** card: search by name, employee no. or position, filter by department, *Restricted only*, *Tick shown* / *Untick shown*; the counter shows how many are restricted, the user list shows *salary restricted (n)*. **Save access** stores it; **Copy access** copies it too; every change is in the audit trail (employee numbers added / removed). |
| What the restricted user sees | The employees stay in his / her employee lists and 201 files. Basic salary, rates, grade and step show **Hidden**: 201 file, Employee Masterfile (and its CSV), 201 Masterlisting (screen, print, CSV; the totals leave them out), Masterfile Batch Edit, the rate chips of the payroll transaction screens, Payroll Inquiry, loan approvals, the audit trail. Their salary cannot be changed by that user (employee form, batch edit, CSV import, salary scaling, evaluations, salary change import). |
| Payslips and Payroll Register | Left out of Print Payslips, the Payroll Batch Registers I and II (screen, print, CSV), the Payroll Register, the payroll run screen and the run totals, the Bank File, the Payroll Journal, the periodical / monthly / YTD / 13th month / branch cost / remittance / earnings and deductions reports, BIR 2316, Final Pay, Retro Pay and the dashboard payroll cost. A note says how many were left out and that the totals cover the employees shown; a payslip, inquiry or report opened for a restricted employee by its address is refused (403 *Salary restricted*). |
| Not restricted | The employee linked to the user's own account (own payslips and 201 file) and the Super Admin role. Payroll computation is unchanged: a restricted Payroll Officer still processes the run but does not see those employees' pay; remittances, the bank file and the journal of such a run are produced by a user who may see every salary. |

### Additions in version 31: Hold / Resume of transactions with terms, holidays of daily-rated employees

Database version 24: open the site once (it upgrades by itself) or import `database/upgrade_to_v24_mysql55.sql` (MySQL 5.5; it adds the status *hold* and `held_at`, `held_by`, `hold_reason` to `employee_term_trans`, and `attendance_summaries.hol_in_basic`). The stylesheet loads as `app.css?v=36`.

| Request | Where in the app |
|---|---|
| A "Hold" button to temporarily stop the transactions and "Resume" to resume the transaction | Payroll System (PAY) → Employee's Transactions → **Transactions with terms**: a **Hold** button beside View / Edit / Cancel on every active transaction; the row turns amber (ST **H**, *On hold since …*, with the reason when given) and its button becomes **Resume**. Status (with terms): *Active (incl. on hold)*, *On hold*, Completed, Cancelled, All. The transaction's own page (View) has a **Hold** panel with an optional reason, and a **Resume** button at the top and in the *On hold* panel. While on hold the transaction is **left out of every payroll computed**: its pending installments wait and are taken again, one per payday, from the first payroll after Resume (the schedule moves back by the paydays skipped). It can still be edited, receive a payment outside the payroll, change its amortization or be cancelled, and a final pay still settles its balance. A payroll run not finalized yet that already took an installment (or, on Resume, was computed without it) is named so it can be processed again. Hold and Resume are in the audit trail. Checked: a 3 × 300.00 deduction taken by the September run, left out once on hold, taken again after Resume. |
| Special Holiday & Regular Holiday of the Daily Rated employees computed like the Monthly Rated: the duty counted in the Basic Pay, only the additional premium in the Overtime; the holiday hours included in the Hours Work of the AMS summary | For a **daily-rated** employee the hours worked on a regular or special holiday are now part of the **Hours work** (Attendance Summary / Auto-Generate, Payroll Transaction) and paid 100% in the **Basic pay**, and the holiday lines pay the **premium only**: **(SPE) REG × 30%** (130% − 100%), **(LEG) REG × 100%** (200% − 100%), exactly as for the monthly-rated. Example (your Archie Acog case): 88 ordinary hours + 16 special-day hours at 72.75 → Basic 104 hrs × 72.75 = 7,566.00; (SPE) REG 16 hrs × 30% = 349.20. Checked on a September payroll with a special and a regular holiday worked: daily-rated Basic 88 → 104 hrs, (SPE) 8 hrs × 30% = 208.50, (LEG) 8 hrs × 100% = 695.00 (the day itself now in the basic); monthly-rated unchanged; the allowances per duty day count as before. A holiday on the rest day keeps its own rate, and an unworked regular holiday is still paid as Holiday pay. **Transactions made before version 31 keep their rule** (holiday hours outside the Hours work, paid in full) until the attendance of the period is processed again (Auto-Generate / Process); the Payroll Transaction screens show which rule a daily-rated employee's transaction follows. |

### Additions in version 30: flexible types 4-6 without required hours, one invalid-log window for every log

Database version 23: open the site once (it upgrades by itself) or import `database/upgrade_to_v23_mysql55.sql` (MySQL 5.5; it renames the AMS policy and empties the required hours of the shifts of types 4-6). Daily time records are rebuilt with the new rules the first time they are shown (computation version 12); approved (locked) days are never touched. `app.js` loads as `app.js?v=33`.

| Request | Where in the app |
|---|---|
| Flexible Shift Type 4 to 6 should have no input on "Total required duty hours"; only the hours rendered are the work hours | Shift Table → Shift type **4, 5 or 6**: the **Total required duty hours** field is hidden and emptied (also on the shifts already saved), and it is no longer required. The shift list shows *Hours rendered* in that column and the shift popup / selections say *Flexible, hours rendered*. Types 1-3, 7 and 8 still need it. |
| The employee may render 1, 2, 3, 4 or more hours; no late, undertime or absent; free to work at his / her convenience | Every hour rendered (time in to time out, less the break of the type) is an hour of work, without a ceiling and with nothing split off as overtime: 7:00, 12:00, 1:00, 5:30 PM on type 6 = 9.50 hrs; 1:00 to 3:00 PM = 2.00 hrs; 6:00 AM to 4:00 PM on type 5 = 10.00 hrs; 8:00 to 9:00 = 1.00 hr. **No late, no undertime and no absence** in any case: a working day without logs is a day without work (*No work (free schedule)*, nothing deducted), a day with one log counts nothing and is never absent, an unpaid leave or a suspension deducts nothing. The Attendance Entry, the Attendance Summary per Employee and the payroll hours follow (a paid leave or a holiday counts the hours per day of the AMS policies). These types suit employees paid by the hour or the day. |
| "# of minutes between LOGS w/ same TYPE as INVALID" applies to all logs within the minute restriction (Time In 07:14 and Break Out 07:17 = the same log; 07:17 invalid and not in the computation) | AMS Policies & Configuration → **# of minutes between LOGS as INVALID** (renamed): every log inside the window after the previous counted log is the same log, whatever its type, and is left out before the logs are placed; the window starts again at the next counted log. With 15 minutes, 07:14 (Time in), 07:17 (Break out), 12:16, 06:43 PM → 07:17 is invalid; the day is computed from 07:14, 12:16 and 06:43 PM. Raw Punch Logs, the day screen and the Attendance Logs listing show the left-out log as *Not counted: within 15 min of the in log of 07:14 AM, the same log*. Checked on the two months of demo data: no other day changes. |

### Additions in version 29: re-opening a closed period (Super Admin), ZKTeco attlog.xlsx import

Database version 22: open the site once (it upgrades by itself) or import `database/upgrade_to_v22_mysql55.sql` (MySQL 5.5; it adds the re-opening columns of `period_closings` — `status`, `cutoff_status_before`, `reopened_by`, `reopened_at`, `reopen_reason`, `reopen_log` — and the ready-made **ZKTeco attlog.xlsx** import configuration). The stylesheet loads as `app.css?v=35`.

| Request | Where in the app |
|---|---|
| A facility for the Super Admin to re-open a closed period; only the Super Admin can open a closed period | Process & Registers → Period Closing / Payroll Closing → **Closed periods**: a **Re-open** button on the latest closing of each pay code, shown to the Super Admin only (the protected System Administrator role or a platform Super Admin inside the company; the server refuses it for anybody else, whatever their permissions). It asks for the **reason**, the **backup** confirmation and, optionally, **Return the payroll run(s) to Computed** (to correct and recompute them). Re-opening reverses every posting of the closing: the ledger entries of its payroll (loan / cash advance / payable payments, 13th month paid and accrued, leave conversions) are removed and the ledgers recomputed — a loan the payroll had paid off is running again with its deduction —; one-off deductions, one-time transactions, queued earnings, retroactive adjustments and installments of transactions with terms (with the shortfall installment it added) are pending again; offset leave credits are taken back; the payroll items and runs are unposted; the period is unlocked (back to Approved) and offered again in Period to Close. The closing stays in the list marked **Re-opened** (who, when, reason); its printed report shows the re-opening; the audit trail records it. Periods are re-opened from the latest back (a later closed period of the pay code must be re-opened first). Checked on a closed period with loans, a cash advance paid off, an ad hoc deduction, a one-time transaction, an installment and a retroactive pay: after re-opening, every one of those tables is exactly as it was before the closing. |
| "ZKTeco attlog.xlsx" Import Log Configuration for the ZKTeco attendance files (dtr11122026 and PLANTA1028) | Attendance (AMS) → Import Log Configuration → **ZKTeco attlog.xlsx** (ready-made, layout *Attendance record report*): Employee ID label `ID:`, Name label `Name:`, Period label `Att. Time` (dates in the next cell, `Y-m-d`), Day-number row **0** (one row of day numbers at the top), First time row **1** (the times of a day run together, `08:0308:0318:1818:18` = 08:03 and 18:18), **Sheet 0 = every sheet**, Minimum minutes between logs 5. It reads both the `.xls` export (whose logs are on its third sheet, *Att.log report*, after the schedule and statistics sheets) and the `.xlsx` workbook (PLANTA1028: 192 sheets, one report per site and cut-off; the same log on two sheets is read once). A sheet whose day numbers start before its period (29, 30, 31, then 1 … for 2026-01-01 ~ 01-14) places those days in the month before, and a day row running past the label's last date continues. Choose it in Import Attendance Logs → From file; an `.xls` / `.xlsx` with these labels is also recognised when another report configuration was chosen. Checked against an independent reading of both files: dtr11122026.xls = 823 logs of 35 IDs, PLANTA1028.xlsx = 128,046 logs of 357 IDs, identical; JJM Logs and NBJ Logs read exactly as before. |
| UI | Closed periods fits its card without sideways scrolling (closing, period, selection, closed by and re-opened by in one column); the re-open dialog sits at the bottom of the screen on a phone. |

### Additions in version 28: Attendance Summary per Employee Detailed Listing, complete shift time

No database change (still database version 21). The stylesheet loads as `app.css?v=34`. The new report gets its permission by itself on the first page load (HR and Payroll; other roles in Role Management).

| Request | Where in the app |
|---|---|
| Report "Attendance Summary per Employee Detailed Listing" under Reports | Reports → **Attendance Summary per Employee Detailed Listing**. Columns: **Employee No.**, **Employee Name**, one column per date (**1 (Th)**, **2 (Fr)** …; Sundays in red; a month row over two months) and **TOTAL**. Company / branch of the selection (name and logo) at the top, *Period : …*, *Report filters: …*, Prepared by / Checked by / Approved by at the end; Print (Print, Save as PDF) and Export CSV. |
| Daily Work (WRK), Late (LTE), Undertime (UND), Absent (ABS) and Net Work (NWRK) | Each date shows the five figures in hours. **WRK** = the required hours of the shift of the working day (a flexible shift of types 4-6: the hours rendered). **LTE / UND / ABS** as computed in the Daily Time Record. **NWRK = WRK − (LTE + UND + ABS)**. Rendered and approved **overtime is not included**. |
| Approved leaves (VL, SL, EL, other) count as work, shown by their acronym; only the total makes them part of Work | A paid leave day shows its leave code instead of WRK (**VL 8**, NWRK 8); the TOTAL adds it to WRK and lists it (*incl. VL 8, SL 8*). A leave without pay shows its code with the hours absent. Also: **RD** = rest day worked (the regular hours rendered), **HOL** = holiday not worked; a rest day without work stays blank. |
| Correct totals | The TOTAL column sums the minutes of each day (WRK, LTE, UND, ABS, NWRK); a **Grand total** of all employees closes the listing. Checked over August–September: every day NWRK = WRK − (LTE + UND + ABS), and every total is the sum of the minutes of its days (the hours shown per day are rounded to 2 decimals). |
| Option to display only the Net Work hours | **Display: Net work only**: each date shows the net work alone (with the leave code / RD / HOL when not plain work), and the TOTAL the net work of the period. Print and CSV follow the choice (CSV: five lines per employee in Detailed, one in Net work only). |
| Flexible date range | **Date from / Date to**, up to 62 days (by default the current pay period). |
| Display the complete time of the Default Shift (4 logs: the time of the 4 logs, 6 logs: the 6 logs) | **Attendance Logs per Employee Listing** → Default Shift Time now shows every log of the shift, span by span, one under the other: 2 logs *08:00AM-05:00PM*; 4 logs *08:00AM-12:00PM* / *01:00PM-05:00PM*; 6 logs its three spans; a pre-arranged overtime adds *OT 07:00PM-09:30PM*; a 4-log shift without break times shows *(60-min. break)*; a flexible shift its hours. CSV: the spans separated by commas. |

### Additions in version 27: Attendance Logs per Employee Listing, a logo per company / branch

No database change (still database version 21): the logos of the companies / branches are kept in the `settings` table (`report_logo_b<branch id>`), the files in `uploads/branding`. The stylesheet loads as `app.css?v=33`. The new report gets its permission (Reports > Attendance Logs per Employee Listing: view, print, export) by itself on the first page load; HR and Payroll have it, other roles in Role Management.

| Request | Where in the app |
|---|---|
| Add the report "Attendance Logs per Employee Listing" under Reports | Reports → **Attendance Logs per Employee Listing**. Columns: **Employee No.**, **Employee Name**, **Default Shift Time** (the shift of the Employee Masterfile, e.g. 08:00AM-05:00PM), then one column per date headed by the day and the abbreviation of the day (**1 (Th)**, **2 (Fr)** …; Sundays in red; a month row when the range covers two months). |
| Registered valid logs of the employee for the day; double logs or invalid logs not included | Each cell lists the logs of that day, earliest first, one under the other (07:50 / 17:03). A double log (the same log type again within the AMS policy *# of minutes between LOGS w/ same TYPE as INVALID*) and a rejected web check-in are left out; the same minute recorded twice shows once. A night worker's log after midnight shows on the day of the shift, marked **+**, as the Daily Time Record counts it. |
| Date range of the report, flexible | **Date from** / **Date to**: any range up to 62 days (by default the current pay period). The header reads *Period : October 1 to 16, 2026*. |
| Display the Company Name or Branch Name of the report selection | Filter **Company / branch** (one, two or more): the printed report carries the company of the selection (its name and logo; several companies: their names and logos), and the line *Company / Branch: …*. |
| Display report filters other than the company / branch | Line **Report filters:** department, employee group, employee type, find, *Only employees with logs* (or *All departments, groups and types*). Also **Show** (all employees / only those with logs) and **Sort by** (name / employee no.). |
| Prepared by / Checked by / Approved by | At the end of the printed report (names and titles of the signatories of System Settings). **Print** opens the printable page (Print, Save as PDF; A4 landscape up to 16 days, legal landscape beyond); **Export CSV** gives the same listing. |
| A logo per company / branch: a default logo for all, an own logo for a company or branch, several logos | System Settings → **Company logo on reports**: the uploaded logo is now the **Default logo** of all companies / branches. New card **Logos of companies and branches**: one row per company / branch with **Upload** / **Replace** / **Remove** and the logo its reports print (*Own logo*, *Prints the default logo*, *Prints the only logo saved*). A report of one company or branch prints its own logo, else the default; **when only one logo is saved, it prints for all companies / branches**; a report of several or all companies prints the default logo, or, without one, the logos of those companies side by side. Applied to every report with a letterhead: payslips (the company of the payslip), DTR, ledger, final pay, NTE / NOD, memoranda (the memo's company), registers and journal (the companies of the run), and the reports filtered by company / branch (Attendance Summary, Loans, Masterlist, Periodical, Earnings & Deductions, the new listing). |

### Additions in version 26: more flexible shifts, separate Print and Save as PDF

No database change (still database version 21). Replace the files and add the new folder `assets/vendor` (html2canvas 1.4.1 and jsPDF 2.5.2, MIT licence, `assets/vendor/LICENSES.txt`). The stylesheet and scripts load as `?v=32`.

| Request | Where in the app |
|---|---|
| 4.) Flexible Time-In, Time-Out with break minutes allocated, 2 logs, only the rendered hours as hours work, no lates | Shift Table → Shift type **4. Flexible, 2 logs, break minutes allocated: only the rendered hours are hours work**. The Break allowance is deducted from a day longer than 5 hours; no late and **no undertime**. 8:00 to 4:00 PM = 7.00 hrs work; 8:00 to 5:00 PM = 8.00; 1:00 to 5:00 PM = 4.00. |
| 5.) Flexible Time-In, Time-Out, no break, 2 logs, only the rendered hours | Shift type **5**: nothing deducted. 9:15 to 4:45 PM = 7.50 hrs work. |
| 6.) Flexible Time-In, Break-Out, Break-In, Time-Out, 4 logs, only the rendered hours | Shift type **6**: the logged break is deducted. 10:00, 12:00, 1:30, 7:00 PM = 7.50 hrs work; without break logs the Break allowance is deducted (*No break logs*). |
| Types 4-6 in payroll | The hours rendered (up to the Total required duty hours) are the **Hours work** of the day in the attendance summary, so a daily-rated employee is paid for what was rendered; time beyond the required hours is overtime as usual (approval rules apply). A day without logs is still absent. |
| 7.) Flexible Time-In, Time-Out, no break, 2 logs, rendered hours equal to the Total required duty hours, no lates, no undertime | Shift type **7. … the required hours are credited**. A complete working day (time in and time out) counts the Total required duty hours whatever was rendered: 10:00 AM to 2:00 PM = 8.00 hrs, no late, no undertime. Time beyond the required hours is overtime **only with an approved overtime request** (7:00 AM to 7:00 PM with a 2-hour request = 8.00 + 2.00 OT; without a request = 8.00). |
| 8.) Flexible Time-In, Break-Out, Break-In, Time-Out, 4 logs, rendered hours equal to the Total required duty hours | Shift type **8**: same as 7 with four logs (9:00, 12:00, 1:00, 3:00 PM = 8.00 hrs). On types 7 and 8 a day with only one log stays *Incomplete* until corrected, and a rest day worked counts the hours rendered. |
| Separate "Print" and "Save as PDF" (Save as PDF was not working) | Every printable document (payroll registers, payslips, DTR, periodical / monthly / YTD reports, remittances, journal, bank and cash listings, 13th month, loans, masterlist, attendance summary, BIR 2316, NTE / NOD, memoranda, final pay, period closing, employee ledger) now has two buttons at the top: **Print** (the print dialog) and **Save as PDF**, which builds the PDF in the browser and downloads it directly — no print dialog, also on a phone. The paper follows the document (A4, A4 landscape, legal landscape for the registers) with 8 mm margins; pages are cut between rows, lines and payslips, never through them, and a page break of the document starts a new page; a report wider than the paper is shrunk to fit instead of being cut off. The Monthly Payroll Summary, Branch Cost Allocation and Year-to-Date screens, which printed from the screen, have the same two buttons. |

### Additions in version 25: flexible shifts

Database version 21: open the site once (it upgrades by itself) or import `database/upgrade_to_v21_mysql55.sql` (MySQL 5.5; it adds `shifts.flex_type` and lets `shifts.time_in` / `time_out` be empty on a flexible shift). Days already computed are rebuilt with the new rules the first time they are shown (computation version 11); approved (locked) days are never touched. Fixed shifts compute exactly as before.

| Request | Where in the app |
|---|---|
| Flexible shift that accommodates these conditions | Shift Table → **Shift type**: *Fixed* (as before) or one of the three flexible types below. A flexible shift has no specific time: the **Total required duty hours** (required, e.g. 8) are the basis of the computation. Up to them the hours are regular; below them the shortfall is **undertime**; beyond them it is overtime (approved like any overtime). **No late is computed**, whatever the time in. Choosing a flexible type hides the fields of a fixed schedule (breaks, time out, Overtime In / Out, flexi ±, grace, strict time) and they are cleared on save. The optional **Usual time in** only keeps a night worker's logs after midnight on the day they started (the logs of a day are read from 4:00 AM, or from 6 hours before the usual time in, for 24 hours). |
| 1.) Flexible Time-In, Break-Out, Break-In, Time-Out, 4 logs | Shift type **Flexible, 4 logs**. The break the employee logged is deducted, whatever its length: 7:10, 11:40, 12:40, 4:10 PM = 8.00 hrs; 9:30, 12:00, 12:30, 5:00 PM = 7.00 hrs + 1.00 hr undertime; 10:00, 12:00, 1:30, 7:00 PM = 7.50 hrs + 0.50 hr undertime (no late). When the break logs are missing, the Break allowance is deducted from a day longer than 5 hours and the day shows *No break logs*. Attendance Entry shows the 4 log columns. |
| 2.) Flexible Time-In, Time-Out with break minutes allocated, 2 logs | Shift type **Flexible, 2 logs: Time in, Time out, break minutes allocated**, with the minutes in **Break allowance** (e.g. 60). The allocated break is deducted from a day longer than 5 hours: 8:00 to 5:00 PM = 8.00 hrs; 8:00 to 4:00 PM = 7.00 hrs + 1.00 hr undertime; 1:00 to 5:00 PM (half day, no break) = 4.00 hrs + 4.00 hrs undertime. Punches in between are not used. |
| 3.) Flexible Time-In, Time-Out, no break minutes allocated, 2 logs | Shift type **Flexible, 2 logs: Time in, Time out, no break**. Nothing is deducted: 8:00 to 4:00 PM = 8.00 hrs; 9:15 to 4:45 PM = 7.50 hrs + 0.50 hr undertime. |
| Every flexible type | A working day without logs is absent for the required hours; a day with one log follows the AMS policy for incomplete logs (as undertime: the required hours less what was rendered). Rest days, holidays, leaves, night differential, overtime authorization, Attendance Entry, Daily Time Record, the shift pop-up (*Flexible: no late; below the hours is undertime*), the shift lists (*TFX — Flexible, 8 hrs + 60-min. break*), Employee Shift Entry, Batch Shift Define and the Shift Table CSV import (column *Shift type*) all handle the flexible shifts. |

### Additions in version 25 (design only)

No database change and no change to any computation. Replace `assets/css/app.css`, `app/layout.php` and `pages/login.php`, and add the new folder `assets/fonts` (the Inter typeface, SIL Open Font License, so every computer shows the same letters without an internet font service). The stylesheet is loaded as `app.css?v=30`, so browsers pick up the new look on the next page load.

| Sign of a generated-looking site | What changed |
|---|---|
| Too many font styles | One typeface (Inter) served with the system, four weights, one size scale. |
| No recognizable visual identity | The work area is a light framed panel beside a navy sidebar panel, on a soft tinted page. Navy is the brand colour: sidebar, primary buttons, tabs, the selected row in lists and the current page (a solid white row in the sidebar). Blue is kept for links, focus and charts. |
| Random coloured or italic words | Colour is used only for status (dot + text) and for figures that need attention. |
| No custom graphics | The sign-in page shows a drawing of the product's own daily time record and payslip instead of a generic gradient and grid. |
| Unnecessary eyebrows | No more small spaced-out capitals: filter labels, table headings, stat labels, menu groups, toolbar labels and section titles are sentence case. Printed documents keep their capitals. |
| Text-only design | Dashboard figures sit in one hairline strip; the payroll cycle is a numbered strip (01 Attendance entry … 09 Period parameters) in the order the work is done. |
| Layout / component inconsistencies | One radius scale (10 controls, 12 inner boxes, 16 panels), one hairline border, one soft shadow, flat buttons (no gradients), no coloured left bars on cards, alerts or callouts. |

### Additions in version 24

Database version 20: open the site once (it upgrades by itself) or import `database/upgrade_to_v20_mysql55.sql` (MySQL 5.5; after the version 19 script if it was not imported yet).

| Request | Where in the app |
|---|---|
| Repair the log error displayed in the Daily Time Record | Print DTR (and the DTR screen): a day whose Break in (or Break out) log is missing printed a PHP *Deprecated: strtotime()* message and an invented *08:00*. The Break column now shows the log that is there and a red **?** for the missing one (*12:09–?*); a 6-log shift shows its second break below the first. |
| No late within the grace period (AMS Policies: "Tardiness within the grace period is not deducted") | The daily time record computes **no late** when the late is within the grace period (AMS Policies & Configuration, or the grace of the shift; none on a strict-time shift): 08:16 on an 08:15 shift with a 2-minute grace is on time, and the minute counts as rendered. Beyond the grace the whole late shows and *When late beyond grace, deduct* applies on the summary as before. The Attendance Entry recomputes the days when opened (a day saved by hand: ReCalc logs). |
| A button "Select Logs" that selects the logs of the From Date and To Date | Import Attendance Logs → staged logs: **Select logs** ticks every staged log of *Post from* / *to*; when the list has more than one page (or is shown by day), the logs of those dates open on one page, already ticked, with *n log(s) selected*. New filter **Log dates from / to**. |
| NBJ Logs import configuration | Import Log Configuration → **NBJ Logs** (ready-made, layout *Attendance record report*): Employee ID label `ID:` (ID in column C), Name label `Name:`, Period label `Att. Time` (dates `2024-02-09 ~ 2024-02-23` in the next cell, format `Y-m-d`), **Day-number row 0** (one row of day numbers at the top of the sheet: 9, 10 … 23), **First time row 1** (the row under each ID row), Sheet 1, Minimum minutes between logs 5. The times of a day are run together in one cell (`08:3017:20` = 08:30 and 17:20; `07:4617:0518:2620:00` = four logs). Day-number row 0 is available to any report configuration. |
| Read the logs of one employee from different Excel files, in either format (JJM Logs and NBJ Logs) | Import Attendance Logs → From file: choose the files together. An Excel report is read with the report configuration whose labels it carries (*nbj.xls is in the NBJ Logs format: read with that configuration*). The employee is matched by the Biometric ID **or the new Other biometric IDs** (Employee Masterfile → Edit; Assign on an unknown ID adds it there when the employee already has a Biometric ID). The same punch in two files (same employee, within the minimum minutes between logs) is staged once, and two exports of one punch with different seconds are one punch. Once every file is in, the punches of each employee-day are placed together by the shift code (08:00 from JJM + 12:00, 13:00, 17:00 from NBJ = Time in, Break out, Break in, Time out). |

### Additions in version 23

No database change (database version stays 19): copy the files and reload.

| Request | Where in the app |
|---|---|
| Do not lump the loans / AR / advances of the payslip as Advances; display each deduction separately | Payslip (screen, print, PDF, Print Payslips, My Payslips): every deduction of the register column **Adv./AR/Sal Loans** has its own row with its name in place of *Advances*, e.g. *CA Cash Advance 1,287.50* and *Salary Loan 1,295.00*; the same item over two schedules adds up on its row. A payslip with none keeps *Advances .00*. Totals and net pay are unchanged. Also: the *( COPY )* mark sits under the payslip title instead of over the Period line. |
| Unbundle the Adv./AR/Sal Loans column of the register into individual deduction columns | **Payroll Batch Register II**: Adv./AR/Sal Loans is always shown as one column per loan / advance / AR (CA Cash Advance, Salary Loan …), on screen, in print, in Export CSV and in the Totals / Summary report, consistent with the payslips. **Payroll Batch Register**: double-click the Adv./AR/Sal Loans header to unfold (and fold) it, like Others. |

### Additions in version 22

Database version 19: open the site once (it upgrades by itself) or import `database/upgrade_to_v19_mysql55.sql` (MySQL 5.5; after the version 18 script if it was not imported yet).

| Request | Where in the app |
|---|---|
| A facility to edit the user access of a linked account (Multi-company Users) | Platform → Multi-company Users → **Edit** on a linked account: its **Role** in the other company, its **Employee record** there and the **employees it sees** there (All companies / branches or the ones ticked, All departments or the ones ticked), saved in that company's database without entering it. Roles with every permission are not given; one the company gave itself is kept. Recorded in the audit trail of that company (before / after) and of the platform. |
| Download from the biometric device by Date From / Date To | Import Attendance Logs → From biometric device (and Biometric Device Setup → Download logs): **Date from** and **Date to** replace *Only logs from*; only the logs of those dates are staged, and the message gives the logs on the device and the logs of the dates. *Clear the device log* runs only when every log on the device is inside the dates (nothing is lost). |
| Date filter on the logs for posting | Import Attendance Logs → staged logs: **Post from** / **to** (filled with the dates of the pending logs of the selection); Post logs posts only the pending logs of those dates, of the batch chosen or of every batch (All batches); ticked rows narrow it further. The message gives the logs posted, already posted and the employee-days recomputed, and how many days belong to a closed period (not recomputed). |
| Posted logs (Oct 13 afternoon to Oct 18) not shown in the Employee Attendance Entry | Three causes corrected. (1) A device download reads the whole device again: a log still pending from an earlier download was marked *Already staged* in the new batch and stayed behind in the earlier batch, so Post logs of the new batch never posted it and reposting did not help. Such a log now **joins the new batch** (*Already staged: moved into this batch*) and is posted with it; posting a batch also posts the pending logs its *Already staged* rows point to. Logs already stuck: Import batch *All batches*, Post from / to, Post logs. (2) The terminal records **every punch as Out**: two or more punches of an employee-day an hour or more apart with the same In or Out type are placed by the shift code (first = Time in, last = Time out), and a **lone punch is placed by the schedule** (the 08:10 AM *Out* of Oct 13 is the Time in; a web check-in keeps its type). The Attendance Entry recomputes the days when opened (a day saved by hand there keeps its encoded times: tick it and press **ReCalc logs** to rebuild it from the logs). (3) Posting recomputes every day of the posted dates once (also the days of logs already posted, so a posting cut short is repaired) and allows more time on a busy server. |
| Payroll Register: Totals / Summary only by Department, Co. / Branch, Employee Group or Employee Type, or a combination | Payroll Batch Register and Payroll Batch Register II → **Report: Totals / Summary only** and **Totals by** (Co. / Branch, Department, Employee group, Employee type; any combination): one line per value or combination with the usual columns (Register II with every detail column), the number of employees, a sub-total of the first one when two or more are ticked, and the grand total, for the payroll period / run chosen with the usual filters. **Print summary** and **Export CSV** give the same lines. |
| JJM Logs (another format of Import Log Configuration) | Import Log Configuration → **JJM Logs** (ready-made): layout *Attendance record report (Excel, one block per employee)*. Parameters: **Employee ID label** `User ID:` (the ID is the next cell: column F of the JJM report; it must match the Biometric ID), **Employee name label** `Name:`, **Period label** `Attendance date:` with **Period date format** `Y-m-d` (`2026-10-15~2026-10-28` gives the year and month), **Day-number row** 1 (the row under the ID row: 15, 16 … 28), **First time row** 2 (the times of each day are under its day number, one per line in a cell, more in the rows below, down to the next ID row), **Sheet** 1, and **Minimum minutes between logs** 5 (07:57 then 07:58 keeps 07:57; every configuration has this setting, 0 = keep all). The report has no In / Out: the shift code places the logs. Import Attendance Logs → From file accepts .xls / .xlsx (a file named .xls picks JJM Logs); Test import shows the first rows of the sheet and the logs read. The .xls is read by the system itself (no extension needed); .xlsx needs the PHP zip extension. |

### Additions in version 21

No database change (database version stays 18): copy the files and reload.

| Request | Where in the app |
|---|---|
| A facility for the Super Admin to reset the password of every user who forgot it, with a temporary password to be changed at the next sign-in | Platform → **Password Resets** (also in the Platform group while inside a company): find any account of any company, or another Super Admin, by name, username or e-mail; the panel shows the company, role, e-mail, last sign-in and whether a temporary password is still pending. **Generate a temporary password** (12 letters and digits) or **Type the temporary password** (8+ characters, 10+ for a Super Admin), optional reason, optional e-mail to the user when the company has e-mail set up. The password is shown once with a Copy button; the old password stops working at once; at the next sign-in the user goes straight to My Account and must choose a new password, different from the temporary one. Every reset is written in the platform audit and in the company's audit trail (who, when, which account, reason; never the password; the e-mail log keeps the message with the password hidden). Shortcuts: **Reset password** on each user of a company (Companies → the company → Users of this company) and on User Access & Permissions while inside a company. The sign-in page now tells users who forgot their password to ask their administrator. |

### Additions in version 20

Database version 18: open the site once (it upgrades by itself) or import `database/upgrade_to_v18_mysql55.sql` (MySQL 5.5; after the version 17 script if it was not imported yet).

| Request | Where in the app |
|---|---|
| Select one, two or multiple Co/Branch, Department, Employee Group (Payroll Transaction, Payroll Transaction II, Payroll Batch Transaction, Payroll Batch Register, Payroll Batch Register II, Print Payslips) | The **Co. / Branch**, **Department** and **Employee group** filters are now lists: open one, tick one, two or more values (Find, All, Clear), close it with **Done** or a click outside. Nothing ticked = all; a department includes the units under it. Same on the attendance counterparts (Attendance Summary Entry I / II, Attendance Batch Transaction Entry, Attendance Entry, Employee Leave Entry, Batch Shift Define, Auto-Generate, Attendance Transaction Closing) and on Employee's Transactions and Fixed Transaction Setup. In the registers and Print Payslips, a multi-location employee has one line / payslip per company / branch chosen (the part of each), so the companies / branches add up to the whole run; the Selection line and the printed reports name every value chosen. |
| Make the time editable by number keys | Every time field (Shift Table, Attendance Entry logs, settings, forms): **0815** or **815** = 08:15 AM, **1730** = 05:30 PM, **815p** / **8:15 pm** = PM, **12a** = 12:00 AM (without a / p the time is read as 24-hour), **N** = now, the arrow keys = one minute (Shift + arrow = 15 minutes), the clock icon (or Alt + Down) opens the picker. The form still sends HH:MM. |
| Employee Portal: Request Employee Loan/Deduction | My Workspace → **Loan / Deduction Request**: Type of loan / deduction (codes of the Employee Transactions Table marked **Portal request**), Date applied, Amount applied, Term (paydays), Interest rate (follows the code; 0 = none), Computed interest, Mode of payment (every 1st / 2nd / 3rd / 4th pay, every pay), Principal amort., Int. amort., Total amort. (computed while typing), purpose; **Save as draft** / **Submit for approval** / **Cancel request**; Status Draft → Submitted for approval → Approved / Rejected (and Cancelled). Interest = amount × rate % a month × months (as the transactions with terms); Int. amort. = interest ÷ term; Total amort. = Principal amort. + Int. amort. |
| Approval facility for the Immediate Superior, HR Manager or the Administrator | Approvals → **Loan / Deduction Approvals** (and a card on Pending Approvals): the immediate superior sees the team's requests, HR and the administrator every request of their assignment (nobody decides his / her own). The approver reviews the application and the employee's ability to pay (last net pay, active deductions with terms), sets the **Amount approved**, term, mode, interest rate and **Start payment**, and approves: the request is entered in **Employee's Transactions** as a transaction with terms (document no. = the request no.), taken by the payroll from the start of payment. Reject needs a reason. E-mails to the superior on submission and to the employee on the decision. Added: the **Portal request** column of the Employee Transactions Table (which codes employees may apply for), the setting *Loan / Deduction Request: longest term* (48 paydays), the request numbers LR-YYYY-NNNN and the audit trail. |

### Additions in version 19

Database version 17: open the site once (it upgrades by itself) or import `database/upgrade_to_v17_mysql55.sql` (MySQL 5.5; after the version 16 script if it was not imported yet).

| Request | Where in the app |
|---|---|
| Show the actual shift schedule (2, 4, 6, 8 logs), not the description, when assigning a shift | Every shift list (Employee Masterfile → Edit → *Shift schedule*, Masterfile Batch Edit → *Shift*, Employee Shift Entry, Batch Shift Define, Attendance Entry → *Change shift*) shows the code, the time coverage of every log and the rest days, e.g. *DAY-MF — 8:00 AM-12:00 PM, 1:00 PM-5:00 PM (rest Sun, Sat)*; a 6-log shift shows its three spans, a pre-arranged overtime adds *OT 5:00 PM-7:30 PM* (8 logs); a break without fixed times shows its length. |
| Type numbers in the date fields, on every form | All date fields of the system (forms, filters, grids, pop-ups): type **09192026**, **091926** or **0919** (this year) for 09/19/2026; *9/19/26*, *9-19-2026*, *2026-09-19* work too and the slashes come by themselves; **T** = today; the arrow keys or **+ / -** = one day later / earlier; the calendar icon (or Alt + Down) opens the calendar. A date that does not exist is outlined in red and blocks the save. The server still receives YYYY-MM-DD. Also fixed: the *None yet* line of the empty lists of the 201 form (children, education, previous employers) was squeezed into one narrow column. |
| Multiple selection of log files (Time in at Company A, Break out / in at Company B, Time out at Company C) | Attendance (AMS) → Import Attendance Logs → From file → **Log files**: choose one, two, three or more files at once; each file gets its own *Import configuration* and *Company / branch* (a file named *attlog* / *.dat* picks ZKTeco, *.csv* picks Generic CSV). The files with a log type are read first and the punches of a file without log type are placed by the shift code among the punches of the same employee-day from every file, so the three logs make one day. The message gives the result of each file; the list shows the files of the upload and Post logs posts them together. |
| Date from / Date to on Upload & Stage, by the established cut-off | From file → **Cut-off** (the open periods, the latest by default) fills **Date from** and **Date to**; only the logs of those dates are staged, the other lines of the file (a backup of the device not date filtered) are skipped and counted. At most 3 months at a time. |
| Rearrange the Import Configuration | 1) ZKTeco attlog.dat (tab), 2) Generic CSV (ID, Date, Time, Type), 3) Space-delimited (no punch type), in every Import configuration list. Import Log Configuration → **Display order** changes the position (new configurations come last). |
| View all the uploaded & staged biologs | The staged logs list shows **x–y of total**, with page numbers and **Show** 100 / 500 / 1,000 / 2,500 a page or **All**, and **Find** (employee name, no. or biometric ID). The Attendance entry format arranges every log of the selection (up to 20,000). |
| Close Attendance for the selected Company / Branch only | Attendance (AMS) → Attendance Transaction Closing: closing a Company / Branch (or group, type, department, ticked employees) closes only those employees; the others stay open: their biologs can be posted, their attendance viewed, corrected and summarized, and closed later. The lock of a day is now per employee (the employee's transaction closed, or the payroll of the period paid) instead of the whole period. Process DTR & summarize and Process Attendance keep working on the open employees of a period where some companies are closed. A Co. / Branch or other list changed on the closing screen applies at once (before, a branch picked without pressing Apply left the selection on All companies, so Close attendance closed every company), and the confirmation names the selection. |

### Additions in version 18

Database version 16: open the site once (it upgrades by itself) or import `database/upgrade_to_v16_mysql55.sql` (MySQL 5.5; after the version 15 script if it was not imported yet).

| Request | Where in the app |
|---|---|
| Masterfile Batch Edit: scroll bar for the Columns selection; all applicable fields of the masterfile | Personnel (PIS) → Masterfile Batch Edit → **Columns**: a panel with its own scroll bar, **Find a field**, **Select all / Default / Clear**, and every field of the 201 file in groups: Personal (name, suffix, sex, birth date, civil status, eyes, religion, weight, height), Contact & family (contact no., email, address, emergency contact, spouse, father, mother), Government numbers, Employment (employee no., biometric ID, dates, status, position, rank, job, immediate supervisor), Organization (company / branch, department, employee group / type, class group, rank category, classification, location), Pay & tax (pay group, rate type, basic rate, salary grade and step, days-per-year, voluntary Pag-IBIG, exemption code, MWE, solo parent, bank) and Attendance (shift, default day-off, time capture, exempt from time-keeping). 60 fields; the salary fields follow the Basic Salary rights. On a phone the panel opens at the bottom of the screen. |
| Final Pay: Cancel Calculation | Payroll System (PAY) → Final Pay → open a final pay → **Cancel calculation** (draft or approved): reason (required) and *The separation is cancelled too* (reinstates the employee). The final pay becomes **Cancelled** (kept with the reason, who and when; not released or paid), its run is cancelled and the pending transactions, benefits and loan schedules it included go back to the next payroll. A cancelled final pay offers **Undo cancellation** and **New calculation**. A released final pay cannot be cancelled. |
| Rearrange the Attendance (AMS) menu | AMS Policies & Configuration, Biometric Device Setup, Import Log Configuration, Periods & Cutoffs, Employee Leave Entry, Employee Shift Entry, Batch Shift Define, Web Check-in Verification, Overtime Authorizations, Import Attendance Logs, Import Review Queue, Raw Punch Logs, Attendance Exceptions, Process Attendance, Attendance Entry (logs), Excel / CSV Import, Auto-Generate Transactions, Attendance Summary Entry, Attendance Summary Entry II, Attendance Batch Transaction Entry, Daily Time Records, Attendance Transaction Closing (the User Manual follows the same order). |
| Rearrange the Process & Registers menu | Payroll Runs (Process), Payroll Batch Register, Payroll Batch Register II, Print Payslips, Bank File / Payroll ATM, Payroll Inquiry, Period Closing / Payroll Closing. |
| Shift schedule when pointing at the Shift Code | Point at a shift code (Attendance Entry SHF column and the shift beside the name, Daily Time Records, Employee Shift Entry, Batch Shift Define, Shift Table, the 201 file, My Profile, Dashboard): a popup shows the complete shift log by log: 2 logs (Time in, Time out), 4 logs (with Break out / Break in), 6 logs (two breaks), plus Overtime in / Overtime out of the pre-arranged overtime (up to 8 logs), with the working hours and the day-off. On a phone, tap the code. |
| Default day-off of the employee | The day-off follows one rule everywhere (attendance imported from a file, a database or the machine, the days without logs, Change shift, Batch Shift Define, Employee Shift Entry, the schedule CSV import): a shift with rest days keeps them (the embedded day-off wins); a 7-day shift takes the **default day-off of the Employee Masterfile**. What could tag a day-off as Absent: changing the shift of a date range (Attendance Entry → Change shift, Batch Shift Define with a shift that has rest days) saved every date as a working day, and a day-off loaded by the Employee CSV import did not recompute the days already processed. Now a per-date shift change keeps the day-off, the upgrade corrects the dates already saved that way, and the days computed before are recomputed when opened. Employee Shift Entry → **Day-off**: Follow the shift / default day-off, Rest day or Working day. A day-off or shift changed by the Employee CSV import now recomputes the open daily time records too. |

### Additions in version 17

Database version 15: open the site once (it upgrades by itself) or import `database/upgrade_to_v15_mysql55.sql` (MySQL 5.5; after the version 14 script if it was not imported yet).

| Request | Where in the app |
|---|---|
| Employment status Resigned, Terminated, Retired | Personnel (PIS) → Employee Masterfile → Edit → **Employment status**: Probationary, Regular, Project based, Contractual, **Resigned, Terminated, Retired**. Separating an employee sets it from the separation type (resignation → Resigned, retirement → Retired, termination / dismissal → Terminated) unless it is chosen; reinstating sets it back to Regular. Also in the masterfile filter, Masterlist report and import. Employees already separated are updated by the upgrade. |
| Work computed without a time out (2-log 11 AM – 11 PM shift) | The time out was a log after midnight (e.g. 12:58 AM of the next day), shown faded and with the AM/PM cut off. Attendance Entry now shows every time in full with AM/PM and marks a next-day log with **+1** (hover for the date). |
| Late of 13.90 hrs | Logs that fall entirely outside the shift (e.g. 12:54 AM – 5:52 AM after an 11 AM – 11 PM shift) are no longer late / undertime: the day is absent for the shift hours (*Logs outside the shift*) and the hours worked appear as overtime for approval. Late and undertime can never exceed the hours of the shift. |
| Attendance Summary Entry: cursor stays put when an employee is selected | Selecting an employee (and saving, filtering, paging) keeps the page and the lists at the same scroll position, also on Attendance Summary Entry II, Payroll Transaction Entry I and II and the other employee-list screens. |
| Fixed Transactions: multi-selection of codes | Payroll System (PAY) → Fixed Transaction Setup → Assign: tick **one, two or more codes**, each with its own amount and terms, for the employees picked. |
| Employee's Transactions: multi-selection of codes | Payroll System (PAY) → Employee's Transactions → New transaction: tick one, two or more earning / deduction codes, each with its own amount (and terms when more than one pay). |
| Employee Benefits: multi-selection of benefits | Payroll System (PAY) → Employee Benefits → **Enroll**: tick one, two or more benefits (grouped by category), each with its own amount and posting. |
| Payroll Transaction Entry I / II: keep the position of the forms | Selecting an employee keeps the position of the page and of the list (see *stays put* above). |
| Final Pay: edit or delete items | Payroll System (PAY) → Final Pay → open a final pay → Breakdown: **Edit** (description, quantity, amount) or **Delete** any item, **Undo** / **Restore** it, **+ Add item** (earning or deduction, taxable or not). The totals and net pay are recomputed; a released final pay is locked. |
| 13th Month parameters: Calendar year or Fiscal year | System → Payroll Parameters → **13th Month** tab: *Basis* **Calendar year** (January – December of the year) or **Fiscal year** (From / To dates from the previous year to the current year, exactly one year; a shorter or longer period is refused), include paid leaves, release deadline, and the computation in use. The fiscal basis totals the basic salary earned from the From date to the To date; the 13th month run and the 13th Month report follow it. |
| Offense table: separate Code column | Personnel (PIS) → Code of Conduct & Penalties: the **Code** is its own column before the Offense category. |
| No. of Days to reset Penalty | Personnel (PIS) → Code of Conduct & Penalties → Edit → **No. of Days to reset Penalty** (optional): when the last offense of the same code was more than this many days ago, the new one counts as a first offense. Blank = never resets. Also in the conduct import / export. |
| Employee Masterfile batch edit | Personnel (PIS) → **Masterfile Batch Edit** (also the *Batch edit* button of the Employee Masterfile): filters Company, Branch, Department, Employee group (plus status and search), rows = employees, columns = fields (choose the columns). Edit the cells, the changed ones are highlighted; **Save changes** validates and saves only those (each change is in the employee history and audit trail). |
| Employee portal calendar | My Workspace → **My Calendar** (also on the dashboard): month view with the schedule (shift / rest day), approved and pending leaves, overtime (requests and pre-arranged overtime of the shift), holidays and company events, plus the agenda of the month. HR keeps the events in Personnel (PIS) → **Company Events** (whole company, a branch or a department). |

### Additions in version 16

Database version 14: open the site once (it upgrades by itself) or import `database/upgrade_to_v14_mysql55.sql` (MySQL 5.5; after the version 13 script if it was not imported yet).

| Request | Where in the app |
|---|---|
| Incremental searching (Employee Masterfile, Leave Applications, Disciplinary Cases, Employee Leave Entry, Attendance Entry, Attendance Summary Entry, Employee's Transactions, Fixed Transaction Setup, New Loan/Payable) | **Search as you type**, no Apply needed: the Employee Masterfile *Search* and the *Find employee* of the attendance / payroll transaction screens refresh the list with every letter (the address keeps the filters). Every word typed must match (name, employee no., biometric ID): "rey mor" finds *Morilla, Rey*. Every **Employee** select of the system (filters and forms) is a search box: type part of the name or number, pick with the mouse or the arrow keys + Enter. Every multi-employee list is a **pick list**: search box, tick one, two or more, *Select all shown*, *Clear*, *Show selected only*, and the count picked. |
| Schedule Overrides: filters Co/Branch, Department, Employee Group, Employee Type and an Employee search | Attendance (AMS) → Employee Shift Entry (Schedule Overrides): filter bar **Co. / Branch, Department, Employee group, Employee type, Employee search** (one employee) and the date range. The *Employees* of *Assign schedule* follow the filters; the Employee search shows the overrides of that employee only and ticks the employee. Without filters every employee is listed and one, two, three or more can be ticked as before. Filters stay after saving. |
| Employee's Transactions: Co/Branch, Employee Group filters; incremental employee selection; filters kept after saving | Payroll System (PAY) → Employee's Transactions: **Co. / Branch, Department, Employee group, Employee type, Find employee**; the lists and the *Employees* pick list of *New transaction* follow them while typing. After saving (or deleting) a transaction the screen returns with the same filters. |
| Fixed Transactions: employee names, one / two / more employees per code, Co/Branch and Employee Group filters kept after saving | Payroll System (PAY) → Fixed Transaction Setup: same filters (Co. / Branch, Department, Employee group, Employee type, Find employee) for the list and the **Employees** pick list of *Assign a fixed transaction* (tick one, two or more for the code). The filters stay after Assign / Hold / Stop / Delete. |
| Rename to Employee Term Loan/Payables, New Loan/Payable, Create Loan/Payable; one menu for Subsidiary Ledgers and Employee Deductions & Loans | Payroll System (PAY) → **Employee Term Loan/Payables** (one menu item) with two tabs: *Loans & payables (subsidiary ledgers)* and *Employee deductions*. Buttons **+ New Loan/Payable** and **Create Loan/Payable**; the employee is found by typing. Permissions of both screens unchanged. |
| Print Payslips: Employee Group filter | Process & Registers → Print Payslips → **Employee group** (screen, print, PDF, reprint and the Selection line). |
| Bank File / Payroll ATM menu not working | It needed a payroll run from the run screen. From the menu it now opens on the latest computed / finalized run with a **Payroll run** picker, **Employer / branch** and **Employee group** filters, the credits, the downloads (.txt fixed width, CSV) and the employees paid in cash. |
| Loan & Ledger Balances: Employee Group and Co/Branch filters | Reports → Loan & Ledger Balances → **Co. / Branch** and **Employee group** (screen, print, CSV and the Selection line). |
| Employee Group Table: Active "No" | Company Parameters Setup → Employee Group Table → **Active: Yes / No**. A group set to *No* is no longer offered in the Employee group filters and selections of the reports and transactions; the employees already in it keep it (shown *(inactive)* on their 201 file). |
| Shift Table: Overtime In and Overtime Out (pre-arranged overtime) | Company Parameters Setup → Shift Table → **Overtime In / Overtime Out** (e.g. shift 8:00 AM – 5:00 PM, overtime 7:00 PM – 9:30 PM = 2.5 hours), for 2-log, 4-log and 6-log shifts. The employee logs OT In / OT Out after the time out; the overtime is **approved automatically**: late on Overtime In is deducted (2.5 hrs − minutes late), out before Overtime Out is deducted (2.5 hrs − undertime), a log after Overtime Out adds nothing. An employee who stays on without logging out gets the overtime from Overtime In to the time out, capped at Overtime Out. Attendance Entry shows **OT In, OT Out** and **Sched OT**; DTR correction has *Overtime In / Out*. The credited overtime flows to the attendance transaction as approved overtime. |
| Habitual tardiness: To-do's for NTE for the immediate superior and HR | Dashboard → **To-do's: Notice to Explain (NTE)**: the employees over *Habitual tardiness: times late per month* (or the monthly tardiness cap). HR (Create permission on Disciplinary Cases) sees every employee of their assignment with **Issue NTE** (a draft case with the late days written in) and **Dismiss** with a note; the immediate superior (supervisor or unit head) sees the members of the team. A to-do closes when a case is opened or the late days are corrected. |
| AUL Transaction Listing with frequency; also in the Periodical Reports | Reports → YTD Reports → **AUL Frequency Listing (times Absent, Late, Undertime)**: the number of times each employee was absent, late (beyond the grace period) and undertime, with days absent and minutes late / undertime, per payroll period (Detail) or per employee (Summary), same format and filters as the YTD Reports. Reports → Periodical Reports → **AUL Transaction Listing** and **AUL Frequency Listing** for the open payroll period selected. |

### Additions in version 15

No database change: version 15 runs on the version 13 database of version 14 (no upgrade script).

| Request | Where in the app |
|---|---|
| Logo placement options for the reports (copied from Memo Templates & Design) | System → System Settings → Company logo on reports → **Placement of the logo**: *Logo and company name, centered*, *Logo at the left, name beside it*, *Logo at the left most of the report*, *Logo at the right, name beside it*, *Logo at the right most of the report*. Applied to the letterhead of every ticked report and to the payslip. Memo Templates & Design → Design → Letterhead offers the same five placements (plus name only and none). |
| Payroll Computation form also for the first processing, in all payroll runs | Process & Registers → Payroll Runs → New payroll run → *After creating the run*: **Open the Payroll Computation form** (default) to choose the Employee / ID, Company / Branch and Department to process (one, two or more) and the options, or *Process every employee of the pay code now*. The form is the same for Process payroll (first run, *Process only*) and Process again (*Reprocess only*), for regular, 13th month and special runs. Each draft or computed run of the list has a **Process / Reprocess** button that opens it. |
| Reprocess Payroll on the Payroll Batch Register and Register II processes the selected filters | **Reprocess payroll** now opens the Payroll Computation form with the register's filters pre-selected and displayed: Department, HO / Branch, Employee group and Employee type, the employees found by Find, or the employee clicked in the list. Only those employees are processed; after Process the register opens again with the same filters. |

### Additions in version 14

Database version 13: open the site once (it upgrades by itself) or import `database/upgrade_to_v13_mysql55.sql`.

| Request | Where in the app |
|---|---|
| Earning or Deduction indicator of the fixed transactions | Payroll System (PAY) → Fixed Transaction Setup: the Code lists (filter and Assign form) are grouped into **Earnings** and **Deductions**, each code says *(Earning)* or *(Deduction, replaces SSS …)*, and the form says below the code whether it is added to or taken from the pay. The list keeps the colored Earning / Deduction text under each code. |
| "Hold" button, then "Resume" | Fixed Transaction Setup → **Hold** on an active fixed transaction: it stays on file but is left out of the earning / deduction computation of the payroll (the engine takes active ones only). The row is shaded *On hold since …* and the button becomes **Resume**, which applies it again from the next computation. Status filter *On hold*; Hold / Resume in the audit trail; the CSV import accepts the status *hold*. |
| Find filter also filters the employees of the Assign form | Fixed Transaction Setup: **Find** (and Department) of the filter narrow the *Employees* list of *Assign a fixed transaction* (with *Show all employees*), plus a *Type to narrow the list* box above the list. |
| Payroll run: Employee / ID, Company / Branch and Department filters | Process & Registers → payroll run → Process payroll / **Process again** → *Reprocess only*: **Employee / ID**, **Company / Branch** and **Department** lists (one, two or more of each, with Find and Clear). Only the matching employees are recomputed; the others keep their figures. Saved on the run and shown in *Last Payroll Computation*. |
| Memoranda / Announcements facility | Personnel (PIS) → **Memoranda / Announcements**: memoranda and announcements from the common **proforma** (blank memorandum / announcement) or a **sample format** of the usual occasions (holiday, suspension of work, pay date change, 13th month pay, tardiness reminder, dress code / ID, outing, Christmas party, annual physical exam, drill, welcome, promotion, farewell, new system notice). Rich text editor (bold, lists, alignment, headings, table, fields such as {company} {date} {to}), live preview, numbering MEMO-YYYY-0001 / ANN-YYYY-0001, saved with **who made it and the date created** (and who changed / issued it), Draft / Issued / Archived, **View, Copy, Print**. Personnel (PIS) → **Memo Templates & Design**: add / edit / deactivate templates, restore the samples, and the **customizable design** (font, size, line spacing, accent color, letterhead with logo, title style, paper, margins, footer, acknowledgment block, DRAFT watermark, number prefixes) with a live sample. My Workspace → **Memos & Announcements** lists the issued ones meant for everyone. Permissions: Memoranda / Announcements (Approve = issue) and Memo Templates & Design. |
| System Settings: Add Company Logo to Reports | System → System Settings → **Company logo on reports**: upload the logo (PNG / JPG / GIF / WEBP, resized), **Add Company Logo to Reports**, and the list of reports (Personnel, Attendance, Payroll, Reports) with **All reports**: one, several or all. Optional: without a logo or with the box off the reports keep the text letterhead. The logo prints above the company name of the ticked reports and on the payslip; the memos use it through their design. |
| Account type "Cash" | Employee Masterfile → Compensation → Account type **Cash** (also Employee's Bank Setup and the employee import). The net pay of a Cash employee is listed in the **Cash Payment Listing**, and left out of the bank file and the Bank Deposit Listing even with an account number. |
| Selected organizational unit shown in the form and the report (and all other reports) | Earnings & Deductions: *Selection: Organizational unit …, Company / Branch …, Code …* under the result (Summary per code and Per employee) and in the printed report header. Same *Selection* line on Periodical / Monthly / YTD Reports, Bank Deposit and Cash Payment Listings, Attendance Summary Report, Loan & Ledger Balances, 13th Month Report, Payroll Batch Register (I and II) and Print Payslips. |

### Additions in version 13

Database version 12: open the site once (it upgrades by itself) or import `database/upgrade_to_v12_mysql55.sql` (after the version 11 script if it was not imported yet).

| Request | Where in the app |
|---|---|
| Company / Branch Assignment for users: only the ticked company / branch / department is seen | System → User Access & Permissions → *Company / branch assignment* and *Department assignment*. The assignment now applies everywhere, not only to some lists: Employee Masterfile (list and CSV), 201 files (opened by address too: an employee outside the assignment gives *Employee outside your assignment*), 201 File Masterlisting and every employee list or report (DTR, logs, exceptions, schedules, leave, cases, evaluations, ledgers, deductions, benefits, transactions, retro, final pay, registers, payslips, bank file, remittances, YTD, 13th month, monthly and branch cost reports, dashboard counts), the employee choices of the forms, the CSV imports (a row of an employee outside the assignment is refused) and the HR step of Pending Approvals. Companies only = their employees in every department; departments only = those departments (and units under them) in every company; both = the departments inside the companies. A new or edited employee must stay inside the assignment. |
| If none is ticked, the user cannot see the employees | Nothing ticked in both panels = no employee (lists say so). **All companies / branches** and **All departments** give the whole side, including companies and departments added later. *Employees this user sees* shows the result while ticking; the user list marks *no employee assigned*; User Accounts reminds you after creating such an account. The Super Admin role sees everyone; the employee linked to an account still opens his or her own records. Upgrade: accounts that had nothing ticked (all employees under the old rule) received both *All* boxes, so nobody loses access. |
| Basic Salary View / Edit permission | Role Management and User Access & Permissions → Personnel (PIS) → **Basic Salary (employee basic rate)**: View and Edit. Without View the basic rate is hidden on the Employee Masterfile list and export, the 201 file (basic and equivalent rates, rate column of the employment history, Compensation tab), the edit form (*Hidden*; salary steps without amounts), the 201 File Masterlisting columns, the employee import preview and template example, and the audit trail details; the Salary Scaling Simulator cannot be opened. Without Edit the rate is read only (or hidden) and kept when the other details are saved; the employee import ignores `basic_rate`; applying an evaluation salary step / merit increase is refused. Every other detail of the employee can still be seen, changed and saved. After the upgrade every role keeps what it had: roles that could view the employees can view the salary, roles that could edit them can edit it (HR Officer: View and Edit, Payroll Officer: View). |

### Additions in version 12

Database version 11: open the site once (it upgrades by itself) or import `database/upgrade_to_v11_mysql55.sql`.

| Request | Where in the app |
|---|---|
| Add or Edit the GL Account from the form | Fixed Transaction Code Setup, Transaction Table (earnings and deductions), Benefits Table and Payroll Parameters (GL accounts of the payroll journal): the GL account list has **New** and **Edit** buttons. They open a small form (account code, title, type, active) over the page; the account is saved in the Payroll Code Table at once, checked first (code required and unique, title, type), and the list is refreshed with the account selected, without leaving or losing the form being encoded. A corrected account code is carried to every code and Payroll Parameters setting that used the old one. The buttons follow the Create / Edit permissions of the Payroll Code Table; the Payroll Code Table itself now refuses to delete an account still in use. |
| Default day-off of the employee | Personnel (PIS) → Employee Masterfile → New / Edit → Attendance → **Default day-off (weekly)**: Sunday to Saturday, optional and flexible (none, one, two, three or more days). Shown on the 201 file, in the Employee 201 File Masterlisting (column *Default day-off*) and in the employee CSV import (column `day_off`, e.g. `Sat, Sun` or `0,6`). |
| Shift with 7 days work marks the default day-off | A 7-day shift is a shift with *Whole-week duty* or without rest days in the Shift Table. On such a shift the employee's default day-off weekdays are rest days in the daily time records, leave and payroll computations. **Batch Shift Define**: assigning a 7-day shift saves the dates of each employee's default day-off as day-off (*Keep each employee's default day-off*, ticked by default; the employee list shows the day-off). Changing the day-off or the shift of an employee re-computes the open daily time records. Shifts with their own rest days keep them. |
| Unless removed through Schedule Override | Attendance (AMS) → Employee Shift Entry (Schedule Overrides): a date saved with *Mark as rest day* unticked is a working day even on the default day-off (*No, works* in the list); removing the override brings the day-off back. |

### Additions in version 11

No database change: version 11 runs on the version 10 database (no upgrade script).

| Request | Where in the app |
|---|---|
| CSV import facility visible on the form itself, checking the data first before importing | An **Import from CSV** panel under the page title of each screen: **Download format** (and *Current data (CSV)* or *Format with the employees of the period* where useful), **Columns of the format** (what each column takes, required columns marked), the file and the options of the screen, then **Load and check**. Nothing is written on loading: every row is checked against the rules of the screen and shown on an editable grid with its status (New, Update, Replace, Keep, Skip, Error) and the reason of each error, the wrong cell in red. Correct the cells or tick Remove, **Check data** again, **Error report (CSV)** for the rows in error; **Save to database** is available only when every row is valid, re-checks the rows and saves all of them or none (recorded in the import batches and the audit trail). **Discard** drops the file. The panel is shown to users with the new **Import** permission of the screen (Role Management); the built-in HR and Payroll roles have it on their screens. |
| Company Parameters Setup imports | Company Table, Department Table (parent unit in the table or in the same file, loops refused, unit head by employee no.), Location Table, Job Table, Shift Table, Code of Conduct & Penalties (one row per offense number of an offense code; the penalty steps of the file replace the old ones), Transaction Table (earning and deduction codes), Benefits Table, Fixed Transaction Table, SSS Table (matched on effective date and range from), Health Table / PhilHealth (effective date), Lates / Undertime Table (from minutes). A row whose key exists updates the record (blank cells keep the current value) when *Update existing records* is ticked. |
| Payroll System (PAY) imports | Payroll Transaction (also Payroll Transaction II and Payroll Batch Transaction; closed attendance transactions only — an open one is reported on the check), Employee's Transactions, Fixed Transaction Setup, **Transaction Payment** (ledger no., or the ledger type when the employee has one open ledger; each payment checked against the running balance), Employee Deductions & Loans, Employee Benefits, **Retroactive Adjustments** (old and new rate with the effective date; the differential is computed as on the screen and the masterfile updated when asked), **YTD Info (Previous Employer)** (one row per employee and year). |
| Personnel (PIS) imports | Leave Balances & Accrual **manual adjustment** (employee, leave type, days with a minus sign for a deduction, reason; added to or replacing the adjustment on the balance of the year; closed years refused), Competencies & Merit Matrix, Code of Conduct & Penalties. |
| Attendance (AMS) imports | **Employee Shift Entry** (employee, date or date range, shift code or rest day, work location; past dates are re-processed into the DTR), **Attendance Summary Entry** (also Summary Entry II and Batch Transaction Entry; open transactions only). |
| Attendance (AMS) menu sequence | AMS Policies & Configuration, Biometric Device Setup, Import Log Configuration, Employee Leave Entry, Employee Shift Entry, Batch Shift Define, Periods & Cutoffs, Import Attendance Logs, Process Attendance, Attendance Entry (logs), Attendance Summary Entry, Attendance Summary Entry II, Attendance Batch Transaction Entry, Daily Time Records, Attendance Exceptions, Raw Punch Logs, Web Check-in Verification, Overtime Authorizations, Import Review Queue, Auto-Generate Transactions, Excel / CSV Import, Attendance Transaction Closing. |
| Second menu sequence (the picture shows the Payroll System (PAY) menu) | Period Parameters, Employee's Transactions, Fixed Transaction Setup, Employee Deductions & Loans, Employee Benefits, Transaction Payment, Subsidiary Ledgers, Payroll Transaction, Payroll Transaction II, Payroll Batch Transaction, Retroactive Adjustments, YTD Info (Previous Employer), Final Pay. |
| User Manual | New article *Import from CSV on the forms* (Getting started) with a screenshot; every screen with the panel says so in its article. |

### Additions in version 10

| Request | Where in the app |
|---|---|
| Super Admin sign out not responding | The sign-out icon of the platform pages (Super Admin Dashboard, Companies …) now signs the Super Admin out. Before, the request was sent back to the dashboard because a Super Admin has no company account. |
| "The device rejected the communication key" although the terminal has no password | The built-in ZKTeco client was rewritten after the SDK protocol: the communication key is now scrambled exactly as zkemkeeper.dll does (the last step used the wrong bytes, so even key 0 was refused by terminals that ask for it), every request carries the next reply number, and the logs and users are read with the buffered commands of newer firmwares (8, 16 and 40-byte log records; 28 and 72-byte user records). Tested with UDP and TCP, with and without a key. The error now says that the key is the terminal's **Comm Key** (Menu, COMM., Comm Key), not its administrator password. |
| Use zkemkeeper.dll to connect with the ZKTeco terminal | Attendance (AMS) → Biometric Device Setup → **Connection method**: *Built-in ZKTeco protocol* (no DLL, any server), *ZKTeco SDK zkemkeeper.dll* (PHP's COM extension on a Windows server, class CZKEM {00853A19-BD51-419B-9269-2DABE57EB61F}) or *Office PC agent* (for an HRIS on the internet: a Windows PC of the office reads the terminal with zkemkeeper.dll and sends the logs over HTTPS with a device token; **Generate token**, **Download the agent package (.zip)**, logs received at `index.php?p=bio_push`). The package and `tools/zkteco/` contain `zk_agent.ps1` / `zk_agent.bat` (32-bit PowerShell), `register_sdk.bat` (copies the SDK DLLs to SysWOW64 and runs regsvr32), `zk_64bit_php.reg` (64-bit PHP / XAMPP), `README.txt` and your `sdk/zkemkeeper.dll`. `tools/zk_download.php` downloads the terminals on a schedule (cron / Task Scheduler). The zkemkeeper.dll you sent (6.0.3.3, 32-bit) loads **zkemsdk.dll**, which loads the communication DLLs of the SDK: copy them from your programmer's HRIS folder (or the ZKTeco Standalone SDK) into `tools/zkteco/sdk`. |
| Employee 201 File Masterlisting | Reports → **Employee 201 File Masterlisting** (also a button on the Employee Masterfile). Default columns Employee ID / Code, Name, Date Hired, Position and Basic Salary. **Customize columns**: every field of the employee information (83 fields: identification, personal information, family background with children and birthdays, education and previous employers, government numbers, employment, compensation including monthly / daily / hourly rate, attendance settings) can be added, removed and ordered. Filters (company / branch, unit, type, group, class group, employment status, status, hiring dates, find), sort, group by with head counts and totals, saved layouts (shared, one default), print on the letterhead and CSV. |

### Additions in version 9

| Request | Where in the app |
|---|---|
| Payroll Batch Register II (the Others in detail) | Process & Registers → **Payroll Batch Register II**: every earning and every deduction consolidated in *Others* has its own column (COLA, allowances, de minimis, company loans, union dues …), with the same filters, row selection, print (legal landscape) and CSV as the Batch Register. The detail columns add up to the Others of the Batch Register. |
| Payroll Inquiry: view subsidiary without leaving the form | Process & Registers → Payroll Inquiry → Loans & accountabilities → **View subsidiary** on each ledger (loan, cash advance, payable, accrued benefit) and each deduction with terms: transaction date, total payable, payments applied, balance, amortization, the ledger entries and the projected schedule open over the inquiry; Close returns to it. |
| Projected amortization schedule from the transaction date | Subsidiary Ledgers → ledger, Payroll Inquiry and the printed ledger: the schedule starts at the start (transaction) date of the loan or payable, follows the pay periods of the employee pay code and its usual pay day, and marks the payroll dates already covered by the payments as **Paid**. Backward entries and migrated loans show their whole schedule, not one starting today. |
| Employee Masterfile additions | Personnel (PIS) → Employee Masterfile → New / Edit: **Physical and other personal data** (color of eyes, religion, weight, height), **Family background** (spouse name, address and contact no., father, mother, children with their birthdays), **Educational background** (level, school, course, year graduated) and **Employment history (previous employers)**. Shown on the 201 file tab **Family & Background**. |
| Earnings & Deductions report | Reports → **Earnings & Deductions**: Earnings and deductions / Earnings only / Deductions only; per employee (with the source: Fixed Transaction, Employee's Transactions, Employee Deductions & Loans, Employee Benefits) or a summary per code; salary items (basic, overtime, absences, lates and undertime, night premium, paid leaves) excluded; run or date range, company / branch, organizational unit, code; print and CSV. |
| Bank deposit and cash payment listings | Reports → **Bank Deposit Listing** and **Cash Payment Listing**: net pay per employee of a payroll run, by company, branch, division, department or employee type, with account numbers (bank) or a signature column (cash). |
| Monthly Reports | Reports → **Monthly Reports**: SSS / ECC (EE, ER, ECC), Pag-IBIG (EE, ER), PhilHealth (EE, ER), SSS Loan, Pag-IBIG Loan and Withholding Tax reports of a month, by company / branch, organizational unit, employee group or class group. Only closed payroll periods are counted, and the employer share is computed only when every period of the month is closed (the report names the periods still open). |
| Periodical Reports | Reports → **Periodical Reports**: the same reports for an open payroll period with the employee deductions only (no employer share), plus deductions and earnings per employee (other than the salary items) and the bank and cash listings. Closed periods are reported in the Monthly Reports. |
| YTD Reports | Reports → **YTD Reports**: per payroll period and per employee over a date coverage: Payroll Register, SSS / ECC, Pag-IBIG, PhilHealth, SSS Loans, Pag-IBIG Loans, Withholding Tax, Deductions, Earnings, Payroll Transaction (hours), AUL (absent, undertime, late) and the BIR 2316 / alphalist link; detail or summary. |
| YTD Information for Previous Employer | Payroll System (PAY) → **YTD Info (Previous Employer)**: company, employee group, employee and year; employer name and TIN, period, YTD gross, basic, SSS, PhilHealth, HDMF, 13th month and other benefits, de minimis, non-tax, taxable, tax and the other figures. The taxable and the tax are added to the annualized (year-end) tax, BIR 2316 (lines 22, 25B and Part III) and the alphalist. |
| AMS: Process Attendance with Replace Manual Entry | Attendance (AMS) → **Process Attendance**: pay code, open period, company code, department, group, type; all employees of the selection or the ones ticked (one or many); **Replace Manual Entry** ticked replaces the manually encoded transactions by the processed biometric attendance, unticked keeps them. Closed transactions are never changed. |
| A user who toggles between 2 companies without being a Super Admin | Super Admin → **Multi-company Users**: choose the home company and account, the other company, its role there (roles with every permission are not offered) and optionally its employee record. The user signs in once and switches company with the selector in the top bar. In each company the user has only that company's role and permissions; the linked account is listed on that company's User Accounts (*Linked from …*), has no password of its own and cannot sign in directly. Deactivate / Remove stop the access at the next click; every switch is audited in both companies and the platform. |

### Additions in version 8

| Request | Where in the app |
|---|---|
| Edit option for Employee's Transactions with terms | Payroll System (PAY) → Employee's Transactions → **Edit** on a transaction with terms (also on its ledger screen). Nothing taken yet: every field, the schedule is rebuilt. Installments taken: the remaining balance is spread again over the remaining paydays from the date given. |
| SSS Calamity Loan apart from SSS Loan on the payslip | Payslip (screen, PDF, batch print): its own **SSS Calamity Loan** row (code SSS-CL / TTD_SSS-CL, an SSS calamity description or an SSS calamity loan ledger); SSS Loan no longer includes it. |
| Period Closing / Payroll Closing as the last, separate procedure | Process & Registers → **Period Closing / Payroll Closing**: backup warning and database backup download, Pay Code, Period to Close, Company / Branch, Employee Group, Employee Type, Status, Exit / Close, closed periods and a printable closing report. Closing posts the salaries, payments, leaves, government deductions, taxes and the employee ledgers (loans, installments, 13th month), and locks the period as paid. *Finalize* on a run now only approves the figures and releases the payslips; the next payroll of a pay code is processed after the previous period is closed. |
| Other parameters than the company code | Period Closing: Pay Code, Period, Company / Branch, Employee Group and Employee Type (partial closings are allowed; the period locks when everything is posted). |
| Edit Subsidiary Ledger entries | Subsidiary Ledgers → ledger → **Edit** / **Delete entry** on each entry with the reason; running balance, balance and status are recomputed; who, when and why are kept and audited. |
| Period Parameters under Payroll System (PAY) | Moved from System to **Payroll System (PAY) → Period Parameters**. |
| Only open payroll periods on the attendance screens | Attendance Summary Entry, Entry II, Batch Transaction Entry, Attendance Transaction Closing, Attendance Entry, Auto-Generate, Leave / Shift entry, Attendance Exceptions and the attendance CSV import no longer offer closed / paid periods. |
| Print the employee ledger | Subsidiary Ledgers → **Print employee ledger** (choose the employee), **Print** on a ledger row or a ledger, and **Print my ledgers** in My Workspace: employee no. and name, ledger type, ledger details, entries with running balance, totals and signatories. |
| Dynamic roles and permissions (narrative) | System → **Role Management** (create, edit, deactivate, delete, reassign users; permissions page by page and action by action: View, Create, Edit, Delete, Approve, Reject, Import, Export, Print, Generate, Configure, generated from the real pages of the system). System → **User Accounts** (basic information, role, account status, Use role defaults / Customize access with Inherit, Allow, Deny, Reset to role defaults, **Effective access**). System → **User Access & Permissions** (the same per user, plus company and department assignment). The menu, the dashboard, buttons, forms, links and exports follow the effective permissions, and `index.php` enforces the same permissions on the server for every page, form, export, print and AJAX request (403 Unauthorized access). The System Administrator role is the protected Super Admin role; at least one active Super Admin always remains. Every role and permission change is in the audit trail. |

### Additions in version 7

| Request | Where in the app |
|---|---|
| Close Attendance Entry, even when the attendance was encoded by hand | Attendance (AMS) → Attendance Summary Entry: **Close attendance entry** / **Re-open entry** for the employee shown. Attendance Summary Entry II: **Close attendance entry** closes every open transaction listed with the filters. A closed transaction is read-only on the attendance side. |
| Stand-alone Attendance Transaction Closing form | Attendance (AMS) → **Attendance Transaction Closing**: period, Co. / Branch, Employee Group, Employee Type (and department / name), counters, optional row selection, *Exceptions reviewed*, **Close attendance** and **Re-open**. Summarized and manually encoded transactions close the same way. |
| Only closed attendance appears in the Payroll Transaction | Payroll Transaction, Payroll Transaction II and Payroll Batch Transaction list only closed transactions (the pay master may still correct them until the payroll is finalized). The payroll run pays only closed transactions; an employee still open gets the blocking exception *Attendance not closed*. When every transaction of a period is closed the period is *Closed for payroll*. |
| Payroll Computation form during the Payroll Run | Payroll run → **Process payroll**: Company / Branch, Employee Group, Employee Type, Pay Code, Period, Tax Table to use, Annualization, Regular Processing, 13th Month, Periodical Calculation (not used), Processing Type Batch / Selection with Employee ID From–To, Capture Process (not used), the note on regular processing, **Exit**, **Process** and **View errors**. The parameters are saved with the run (*Last Payroll Computation*). |
| Others of the register split into its details | Payroll Batch Register: double-click the **Others** header of the earnings or of the deductions to show one column per item (e.g. Position Allowance, Meal Subsidy); double-click again to fold. Print register and Export CSV follow. |
| Fixed Transaction Setup: start date, amount and terms only | Payroll System (PAY) → Fixed Transaction Setup: terms every pay, 1st, 2nd, 3rd or 4th pay; a start date and no end date (it applies while the employee works; Stop ends it). Also in Fixed Transaction Table defaults and the CSV import. |
| Module access listed in detail per user | System → User Access & Assignment → **Chosen pages and actions**: a grid of every page of the role by module with View, Add, Edit, Delete, Print / Export and Approve. Enforced on every page and action. |
| Emp. Setup renamed | Now **Company Parameters Setup** (menu, hub page, manual). |
| Delete cancelled payroll runs | Payroll Runs and the run screen: **Delete** on a cancelled run removes it for good (refused when it has ledger postings). |

### Additions in version 4

| Request | Where in the app |
|---|---|
| Back from Raw Punch Logs to the employee's Attendance Entry | Attendance Entry (logs) → View raw log opens Raw Punch Logs with **Back to Attendance Entry (logs)**; opened from the menu for one employee it offers *Attendance Entry of this employee*. |
| Correct the type of a wrongly classified log | Raw Punch Logs and Daily Time Records → Edit (Raw punches): a **Type** box on every punch (In, Break out, Break in, Out). The day is recomputed and the original type is kept (*corrected, read as Out*). |
| Full view of the hours matrices | Payroll / Attendance Summary Entry: every amount cell fits its value; the two matrices stack when the card is narrow. |
| Placement of the logs (break out not shown) | Punches without break types are placed by position following the shift code's logs per day: In, Break out, Break in, Out (4 logs); In, Out (2); six for 6-log shifts or the six-log policy. Days computed by the old engine are rebuilt when shown. |
| Log type map empty → shift code decides | Import Log Configuration: a blank map types the punches by the employee's shift (2, 4 or 6 logs) as they are staged or imported. |
| AMS policy: logs inside the interval are invalid | `# of minutes between LOGS w/ same TYPE as INVALID` drops a repeated log of the same type within the interval (version 5: logs of different types always count); Raw Punch Logs and the day screen mark them *Not counted*. |
| Payroll Register: select an employee, open the screens for them | Click a row of the register; RePrint payslip, Open payroll transaction, Open emp. transaction, Open fixed transaction, Open trans. payment, Payroll run and Payroll inquiry open already on that employee, each with **Back to Payroll Batch Register**. |
| Drill-down of Cur. Taxable Income | Payslip → the *Cur. Taxable Income* figure opens *Current taxable income, how it was computed*: taxable and non-taxable earnings, contributions subtracted, BIR table, bracket and tax computation. |
| Back to Payroll Transaction from the DTR | Payroll Transaction → Log details (DTR) shows **Back to Payroll Transaction** (only when opened from there). |
| CSV imports with Check data and correction | **Import CSV** on Payroll Transaction (and II, Batch), Attendance Batch Transaction Entry, Employee's Transactions, Fixed Transaction Setup, Employee Deductions and Employee Benefits: format download (also pre-filled with the employees of the period), Check data with every error marked, on-screen correction or error report, Save to database only when clean; period transactions can keep, replace the listed, or replace every entry of the period. |
| Manner of posting of benefits | Employee Benefits: 1st, 2nd, 3rd, 4th pay or every pay per enrollment (enroll form, list, import). |
| Multi-location pay: separate payslips, Set Deduction Source (pink) | Multi-Location Entry (from Payroll Transaction, Payroll Batch Transaction and **Attendance Batch Transaction Entry**): add locations, select a row, **Set Deduction Source** → the row turns pink and that location carries the non-hour earnings and every deduction; its payslip shows the deductions and net pay, the other location payslips are paid in full. Print Payslips → *Separate payslip per company / branch / division*. |

Also fixed in version 4: links that carried the page filters (for example *Attendance entry* from
Payroll Transaction, *Multi loc.* on the batch grids, *Transaction II* / *Batch entry*) now open the
screen they name instead of reloading the current one.

## 6. Typical monthly flow

1. **Attendance**: import biometric/Excel logs, or let staff clock in on the web → Attendance → Cutoffs & Summaries → *New cutoff* → *Process DTR & summarize* (or encode the summaries by hand) → fix exceptions (missing punches, unauthorized OT, geofence) → **Attendance Transaction Closing** (or *Close attendance* on the cutoff).
2. **Payroll**: Process & Registers → Payroll Runs → *New payroll run* for the pay group and period → *Process payroll* (Payroll Computation form) → review exceptions and adjustments → *Finalize* (posts ledgers, accrues 13th month, locks the cutoff) → payslips, bank file, reports.
3. **Remittances**: Reports → Government Remittances to export the SSS, PhilHealth, Pag-IBIG and BIR files.
4. **Leave year-end**: Personnel → Leave Balances & Accrual → *Year-end* (carry-over, cash conversion, forfeiture).

No cron jobs are needed. Leave accruals, year-end processing and resending approval emails are done from buttons in the app.

## 7. Statutory data

The seeded tables reflect the rules published for **2026** (TRAIN law withholding tax table effective 2023; SSS 15% with the ₱5,000–₱35,000 MSC range including MPF; PhilHealth 5% on ₱10,000–₱100,000 split 50/50; Pag-IBIG 2% with the ₱10,000 compensation cap; 2026 regular and special holidays; ₱90,000 13th-month and other-benefits exemption and the current de minimis ceilings). **They are data, not code**: when agencies issue new rates, add rows with a new *effective from* date and the old periods keep computing correctly. Verify the tables against the latest BIR, SSS, PhilHealth and Pag-IBIG circulars before going live.

## 8. Security notes

* Passwords are hashed with `password_hash()`; new accounts must change the password on first sign-in.
* All forms carry CSRF tokens; all SQL uses PDO prepared statements; output is escaped.
* Access is decided by permissions (`app/permissions.php`): each role gives default permissions (`page.action` keys such as `employees.create`), a user may have Allow / Deny overrides, and the effective permissions are checked on the server for every request in `index.php` (`perm_authorize()`), then used to leave out of the page the links, buttons and forms the user may not use. Built-in roles: **System Administrator** (Super Admin), **HR Officer**, **Payroll Officer**, **Supervisor / Dept. Head**, **Employee**; any number of custom roles can be added in Role Management. Supervisors only see their own team.
* Uploaded files are stored outside direct web access (`uploads/.htaccess` denies everything) and served through an authorization check (`index.php?p=file`).
* `app/`, `config/`, `database/`, `pages/` are blocked by `.htaccess`. On Nginx, deny those paths in the server block.
* Every create, update, approval and payroll action is written to the audit trail.
* Set `'debug' => false` in `config/config.php` in production and serve the site over HTTPS.

## 9. Notes and limits

* **Facial capture** is a live selfie taken in the browser (upload from the gallery is not allowed). Where the browser supports the `FaceDetector` API it checks that a face is present. There is no third-party face matching; HR verifies the photos in *Web Check-in Verification*.
* **Bank file**: the fixed-width layout is a generic template. Adjust `pages/payroll/bank_file.php` to your bank's required format.
* **PDF payslips** are made by a small built-in PDF writer (`app/pdf.php`); no external library is needed.
* **Excel import** reads `.xlsx` with PHP's `ZipArchive`. Save old `.xls` files as `.xlsx` or `.csv` first.

## 10. Folder structure

```
ihris/
├── index.php              Front controller (index.php?p=<route>)
├── config/config.php      Database credentials, app URL, time zone
├── database/
│   ├── ihris_mysql55.sql       Clean database: 63 tables + reference data + admin account
│   │                           (also the template every new company database is built from)
│   ├── ihris_mysql55_demo.sql  Same, plus the sample company
│   ├── ihris_master_mysql55.sql  Multi-company master database (only if the app cannot create it)
│   └── upgrade_to_v2 … v32     Upgrade scripts (optional, the app upgrades itself)
├── app/
│   ├── bootstrap.php, db.php, helpers.php, auth.php, layout.php, crud.php, routes.php
│   ├── tenancy.php        Multi-company: master database, company resolution, sign-in map
│   ├── permissions.php    Roles, permission catalog, user overrides, effective permissions, server gate
│   ├── access_ui.php      Permission grids of Role Management, User Accounts and User Access
│   ├── mailer.php         SMTP / mail() / log
│   ├── pdf.php            Payslip PDF writer
│   ├── xlsx.php           .xlsx reader
│   ├── manual.php         User Manual engine (lookup, route mapping, search)
│   ├── manual_content.php User Manual articles — the whole manual, in one file
│   ├── setup_help.php     Page shown when the database is not ready
│   └── engine/            Business logic: org, statutory, leave, attendance, discipline,
│                          evaluation, ledger, payroll, retro, employee, imports,
│                          closing (Period Closing), provision (creates company databases),
│                          recruitment (applications, hiring, onboarding)
├── tools/
│   ├── zk_download.php    Scheduled download of the ZKTeco terminals (cron / Task Scheduler)
│   └── zkteco/            Office PC agent and ZKTeco SDK setup (zkemkeeper.dll), see README.txt
├── pages/
│   ├── pis/               Personnel module pages
│   ├── ams/               Attendance module pages
│   ├── payroll/           Payroll module pages
│   ├── reports/           Reports
│   ├── admin/             Users, settings, audit trail, budgets, email outbox
│   ├── company/           Company Owner: Company Profile & Code, Join Requests
│   ├── super/             Super Admin: dashboard, companies, create company, logs, accounts
│   ├── rec/               Recruitment & Onboarding: vacancies, applicants, applications, interviews, offers, onboarding
│   ├── careers.php        Public careers page and online application (v38)
│   ├── register.php       Join a company with its Company Code
│   ├── ess/               Employee self-service (clock, leaves, DTR, OT, payslips…)
│   └── manual/            User Manual: index.php (browse + search), topic.php (article)
├── assets/css/app.css, assets/js/app.js
└── uploads/               documents, photos, selfies, imports, cases, recruitment (not web-accessible);
                           Company 1 uses uploads/, company N uses uploads/company_N/
```

## 11. User Manual

The system documents itself. **Main → User Manual** opens a manual with one article for every
page of every module, grouped into nine sections (Getting started, My Workspace, Personnel,
Attendance, Pay transactions, Payroll processing, Reports, Setup tables, System administration).

Each article says what the screen is for, who may open it, where it sits in the menu, the steps
to do the work, what every field and button means, the rules the system enforces, what the screen
prints or exports, and the mistakes that are easy to make — plus links to related articles.

* **Screenshots.** Every article shows a picture of the actual screen it describes, taken from a
  running system. Click it, or *Open full screenshot*, for the full-size image.

* **Search.** The box at the top of the manual searches titles, summaries, steps, field names and
  keywords, and returns a highlighted extract of each hit. While browsing without a query, the
  same box filters the articles on screen as you type.
* **Help on every page.** The **Help** button in the top bar opens the article for the page you
  are looking at (`index.php?p=manual_topic&t=<route>`).
* **Everyone can read it.** Any signed-in user sees the whole manual. Articles for pages their role
  cannot open say so and hide the *Open this page* button; actual access rights are unchanged.

### Editing the manual

All the text lives in **`app/manual_content.php`** — plain PHP arrays, no database table and no
cache. To correct a sentence, edit it and save. To document a new screen, copy an existing block:

```php
[
'slug'    => 'my_new_page',          // also the route name, when they match
'section' => 'pis',                  // one of the keys in 'sections' at the top of the file
'title'   => 'My New Page',
'summary' => 'One sentence, shown in the list and in search results.',
'roles'   => ['hr'],                 // 'all', 'admin', or a list of roles
'menu'    => 'Personnel (PIS) > My New Page',
'purpose' => 'A short paragraph.',
'steps'   => ['First…', 'Then…'],
'fields'  => [['Field name', 'What it means']],
'rules'   => ['What the system refuses to do.'],
'tips'    => ['What is easy to get wrong.'],
'related' => ['employees'],
'keywords'=> 'extra words the search should match',
],
```

`app/manual.php` links articles to routes, so the Help button finds the right one automatically.
The header comment of `app/manual_content.php` lists every key an article accepts.

### Replacing a screenshot

The pictures live in **`assets/manual/`**, one PNG per route: `assets/manual/employees.png` is the
screenshot shown on the *Employee Masterfile* article. An article picks up the file named after its
route by itself, so to refresh a picture you only replace the file — open the page, take a
1440-pixel-wide screenshot of the whole browser window and save it over the old one.

Two optional keys change that: `'shot' => 'dashboard'` makes an article borrow another page's
picture (used by the overview articles, which have no screen of their own), `'shot_caption' => '…'`
writes the caption under it, and `'shot' => false` leaves an article without a picture.

The screenshots that ship with the system were taken against the sample company in
`database/ihris_mysql55_demo.sql`, so the names and amounts in them are demo data. Replace them with
screenshots of your own installation if you would rather the manual showed your own company.

## 12. Multi-company (one application, one database per company)

```
                         G-SMaRT HRIS (one codebase)
                                  │
                   MASTER DATABASE  ihris_master
          companies · Company Codes · sign-in map · Super Admins · logs
                                  │
        ┌─────────────────────────┼─────────────────────────┐
    Company 1                 Company 2                 Company 3
    hris_web (existing)       ihris_company_002         ihris_company_003
    employees, users,         employees, users,         employees, users,
    attendance, payroll…      attendance, payroll…      attendance, payroll…
```

**What changes on the first page load.** The master database `ihris_master` is created, the database
named in `config/config.php` (`hris_web`) is registered **in place** as Company 1 (nothing is copied,
moved or changed in it), it receives a Company Code, its user accounts are mapped for sign-in, and a
first Super Admin is created: **`superadmin` / `SuperAdmin#2026`**, to be changed at the first sign-in.
Existing users keep signing in exactly as before. If the master database cannot be created, the system
keeps running as one company and administrators see a notice on the dashboard.

**Configuration.** Nothing has to change in `config/config.php`. These optional keys can be added there
(or to `config/config.local.php`); the values shown are the defaults:

```php
'multi_company'        => true,            // false = run as a single company, as before
'master_db_name'       => 'ihris_master',  // platform database
'company_db_prefix'    => 'ihris_company_',// new company databases: ihris_company_002, _003…
'super_admin_username' => 'superadmin',    // first Super Admin (only used when none exists)
'super_admin_password' => 'SuperAdmin#2026',
```

All databases live on the MySQL server of `config/config.php` and use its account; no password is
stored per company, and no credential appears in a page, a link, a session or the Company Code.

**MySQL rights.** The account needs every right on the master database and on the company databases
(CREATE DATABASE for new companies, CREATE / ALTER / INDEX / REFERENCES / INSERT / UPDATE / DELETE /
SELECT inside them). As MySQL root:

```sql
GRANT ALL PRIVILEGES ON `ihris\_company\_%`.* TO 'your_mysql_user'@'localhost';
GRANT ALL PRIVILEGES ON `ihris_master`.* TO 'your_mysql_user'@'localhost';
FLUSH PRIVILEGES;
```

With `root` on XAMPP nothing is needed. When the account may not create databases at all, import
`database/ihris_master_mysql55.sql` as root and grant the rights above; the Super Admin dashboard shows
whether company creation will work.

**Roles.** Above the unchanged company roles (admin, hr, payroll, supervisor, employee):

* **Super Admin** (master database): Super Admin Dashboard, Companies, Create Company, company details
  (information, activate / deactivate, Company Owner, Company Code, database check / upgrade, users,
  provisioning log), Multi-company Users (users who switch between companies, see version 9), Audit & Provisioning
  Logs, Super Admin Accounts. **Enter company** opens a company
  under a hidden support account of that company (an administrator, recorded in its own audit trail);
  an orange bar names the company until **Leave company**. Existing admins never become Super Admins.
* **Company Owner** (one per company, assigned by the Super Admin): an administrator of that company
  only, plus **Company > Company Profile & Code** and **Company > Join Requests**. Only the owner (or a
  Super Admin) can change the owner's account; the owner cannot be deactivated by another admin.

**Creating a company** (Super Admin → Create Company): company details + owner name, e-mail, username
and an optional temporary password. The system reserves the company record, generates the Company Code
and the database name from the company number (never from the typed name), runs `CREATE DATABASE`,
installs the structure of `database/ihris_mysql55.sql` and upgrades it to the current version, puts in
the clean defaults, creates the owner, validates every table and only then marks the company Active.
If any step fails, the new database is dropped, the company is marked Failed with the reason, and the
Super Admin can Retry or Discard it.

A new company database receives the reference data of a clean installation: settings and policies,
BIR tax, SSS, PhilHealth, Pag-IBIG, premium and pay rates, late brackets and national holidays (or,
optionally, a copy of another company's current statutory tables), leave types, shifts, pay codes,
salary grades, competencies, code of conduct, deduction / benefit / earning types, GL accounts and the
lookup tables. It gets its own Head Office branch and top organization unit named after the company.
It **never** receives another company's employees, users, attendance, biometric logs, leave, overtime,
payroll runs, payslips, transactions, ledgers, evaluations, cases, audit trail, e-mails or imports, nor
the sample branches, departments and locations of the installation script.

**Joining with a Company Code.** The sign-in page links to **Join your company**: Company Code, full name,
e-mail, username, password. The code is checked in the master database (unknown, replaced or inactive
codes get the same message; 10 wrong codes from one connection block it for 15 minutes); the account is
created in that company's database as *Pending* and appears on the owner's **Join Requests**. Approval
sets the role and may link an existing 201 record (no employee record is created, so HR's masterfile is
not duplicated). After approval the person signs in with username or e-mail and password only.
Regenerating the code stops the old code for new registrations; existing accounts are unaffected.

**Sign-in identity.** Usernames are unique across all companies (the master table `company_memberships`
maps each username to its company and user id); an e-mail address works too when it belongs to one
account. The session keeps the user id and company id; the company's database is looked up in the
master database on every request (never from a URL or form value), and a deactivated company signs its
users out. Accounts created from a 201 file whose employee number is already a username elsewhere get a
suffix (`emp-0001.2`).

**Deactivation** never deletes a database: data, payroll and attendance history stay untouched, users
cannot sign in, the code accepts no registration, the Super Admin keeps access, and activation restores
everything. Permanent deletion of a company database is deliberately not offered in the application.

