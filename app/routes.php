<?php
/**
 * Route table: 'route' => [page file (relative to /pages), access]
 * access: 'public'  no sign-in
 *         'auth'    any signed-in user; the page checks ownership itself (own payslip, own leave, ...)
 *         'owner'   the Company Owner (or a Super Admin inside the company)
 *         'super'   the platform Super Admin
 *         'admin'   the Super Admin role only (roles, user accounts, user permissions)
 *         any other value is the permission page that governs the route (app/permissions.php): the
 *         request needs "<page>.view" plus the permission of what it does (create, edit, approve, export ...).
 *         Screens opened from another screen name the page they belong to (employee_edit -> employees).
 */
return [
    // public / common
    'login'              => ['login.php', 'public'],
    'logout'             => ['logout.php', 'auth'],
    'switch_company'     => ['switch_company.php', 'auth'],     // a multi-company user moves to another of their companies
    'leave_action'       => ['leave_action.php', 'public'],
    'bio_push'           => ['ams/bio_push.php', 'public'],       // office PC agent of the biometric terminals (device token)
    'register'           => ['register.php', 'public'],        // join a company with its Company Code

    // multi-company: Company Owner (access 'owner') and platform Super Admin (access 'super')
    'company_profile'    => ['company/profile.php', 'owner'],
    'join_requests'      => ['company/join_requests.php', 'owner'],
    'sa_dashboard'       => ['super/dashboard.php', 'super'],
    'sa_companies'       => ['super/companies.php', 'super'],
    'sa_company_new'     => ['super/company_new.php', 'super'],
    'sa_company'         => ['super/company.php', 'super'],
    'sa_enter'           => ['super/enter.php', 'super'],
    'sa_logs'            => ['super/logs.php', 'super'],
    'sa_admins'          => ['super/admins.php', 'super'],
    'sa_account'         => ['super/account.php', 'super'],
    'sa_user_links'      => ['super/user_links.php', 'super'],
    'sa_passwords'       => ['super/passwords.php', 'super'],
    'dashboard'          => ['dashboard.php', 'auth'],
    'account'            => ['account.php', 'auth'],
    'file'               => ['file.php', 'auth'],
    'manual'             => ['manual/index.php', 'auth'],
    'manual_topic'       => ['manual/topic.php', 'auth'],

    // employee self-service
    'my_profile'         => ['ess/profile.php', 'my_profile'],
    'my_clock'           => ['ess/clock.php', 'my_clock'],
    'my_dtr'             => ['ess/dtr.php', 'my_dtr'],
    'my_calendar'        => ['ess/calendar.php', 'my_calendar'],
    'my_loan_requests'   => ['ess/loan_requests.php', 'my_loan_requests'],   // v20
    'loan_approvals'     => ['payroll/loan_approvals.php', 'loan_approvals'],  // v20
    'company_events'     => ['pis/company_events.php', 'company_events'],
    'my_leaves'          => ['ess/leaves.php', 'my_leaves'],
    'my_overtime'        => ['ess/overtime.php', 'my_overtime'],
    'my_pass_slips'      => ['ess/pass_slips.php', 'my_pass_slips'],       // v35
    'my_undertime'       => ['ess/undertime.php', 'my_undertime'],         // v36
    'my_interviews'      => ['ess/interviews.php', 'my_interviews'],       // v38: the interviews the user evaluates
    'my_onboarding'      => ['ess/onboarding.php', 'my_onboarding'],       // v38: onboarding checklist and 201 documents of the employee
    // v38: Recruitment and Hiring
    'careers'            => ['careers.php', 'public'],                     // public careers page and online application
    'recruitment'        => ['rec/dashboard.php', 'recruitment'],
    'job_vacancies'      => ['rec/vacancies.php', 'job_vacancies'],
    'vacancy_edit'       => ['rec/vacancy_edit.php', 'job_vacancies'],
    'vacancy_view'       => ['rec/vacancy_view.php', 'job_vacancies'],
    'applicants'         => ['rec/applicants.php', 'applicants'],
    'applicant_edit'     => ['rec/applicant_edit.php', 'applicants'],
    'applicant_view'     => ['rec/applicant_view.php', 'applicants'],
    'applications'       => ['rec/applications.php', 'applications'],
    'application_view'   => ['rec/application_view.php', 'applications'],
    'interviews'         => ['rec/interviews.php', 'applications'],
    'job_offers'         => ['rec/offers.php', 'job_offers'],
    'offer_print'        => ['rec/offer_print.php', 'job_offers'],
    'onboarding'         => ['rec/onboarding.php', 'onboarding'],
    'onboarding_view'    => ['rec/onboarding_view.php', 'onboarding'],
    'onboarding_templates' => ['rec/onboarding_templates.php', 'onboarding_templates'],
    'approval_ladder'    => ['pis/approvers.php', 'approval_ladder'],     // v40: approval levels and approvers (ladderized approval)
    'emp_documents'      => ['pis/documents.php', 'emp_documents'],       // v38: document tracking (expiring / missing)
    'rpt_recruitment'    => ['reports/recruitment.php', 'rpt_recruitment'],
    'undertime_print'    => ['ams/undertime_print.php', 'auth'],           // v36: own, approver or Undertime Applications (checked on the page)
    'pass_slip_print'    => ['ams/pass_slip_print.php', 'auth'],           // v35: own, approver or Pass Slips (checked on the page)
    'my_payslips'        => ['ess/payslips.php', 'my_payslips'],
    'my_evaluations'     => ['ess/evaluations.php', 'my_evaluations'],
    'my_ledgers'         => ['ess/ledgers.php', 'my_ledgers'],
    'my_memos'           => ['ess/memos.php', 'my_memos'],
    'memos'              => ['pis/memos.php', 'memos'],
    'memo_view'          => ['pis/memo_view.php', 'memos'],
    'memo_templates'     => ['pis/memo_templates.php', 'memo_templates'],
    'approvals'          => ['ess/approvals.php', 'approvals'],

    // Module 1 — PIS
    'employees'          => ['pis/employees.php', 'employees'],
    'employee_edit'      => ['pis/employee_edit.php', 'employees'],
    'employee_import'    => ['pis/employee_import.php', 'employees'],
    'employee_batch'     => ['pis/employee_batch.php', 'employee_batch'],
    'employee_view'      => ['pis/employee_view.php', 'employees'],
    'org_units'          => ['pis/org_units.php', 'org_units'],
    'salary_grades'      => ['pis/salary_grades.php', 'salary_grades'],
    'salary_scaling'     => ['pis/salary_scaling.php', 'salary_scaling'],
    'leave_types'        => ['pis/leave_types.php', 'leave_types'],
    'leave_applications' => ['pis/leave_applications.php', 'leave_applications'],
    'leave_view'         => ['pis/leave_view.php', 'auth'],
    'leave_balances'     => ['pis/leave_balances.php', 'leave_balances'],
    'eval_cycles'        => ['pis/eval_cycles.php', 'eval_cycles'],
    'evaluations'        => ['pis/evaluations.php', 'evaluations'],
    'evaluation_edit'    => ['pis/evaluation_edit.php', 'evaluations'],
    'competencies'       => ['pis/competencies.php', 'competencies'],
    'merit_matrix'       => ['pis/merit_matrix.php', 'competencies'],
    'conduct'            => ['pis/conduct.php', 'conduct'],
    'cases'              => ['pis/cases.php', 'cases'],
    'case_view'          => ['pis/case_view.php', 'cases'],
    'case_print'         => ['pis/case_print.php', 'cases'],

    // Module 3 — AMS
    'att_entry'          => ['ams/entry.php', 'att_entry'],
    'import_logs'        => ['ams/import_logs.php', 'import_logs'],
    'import_config'      => ['ams/import_config.php', 'import_config'],
    'bio_devices'        => ['ams/bio_devices.php', 'bio_devices'],
    'bio_agent_file'     => ['ams/bio_agent_file.php', 'bio_devices'],
    'att_leave_entry'    => ['ams/leave_entry.php', 'att_leave_entry'],
    'batch_shift'        => ['ams/batch_shift.php', 'batch_shift'],
    'att_generate'       => ['ams/generate.php', 'att_generate'],
    'att_process'        => ['ams/process.php', 'att_process'],
    'ams_policies'       => ['ams/policies.php', 'ams_policies'],
    'dtr'                => ['ams/dtr.php', 'dtr'],
    'dtr_edit'           => ['ams/dtr_edit.php', 'dtr'],
    'dtr_print'          => ['ams/dtr_print.php', 'dtr'],
    'cutoffs'            => ['ams/cutoffs.php', 'cutoffs'],
    'att_close'          => ['ams/att_close.php', 'att_close'],
    'cutoff_view'        => ['ams/cutoff_view.php', 'cutoffs'],
    'att_exceptions'     => ['ams/exceptions.php', 'att_exceptions'],
    'att_logs'           => ['ams/logs.php', 'att_logs'],
    'import_bio'         => ['ams/import_bio.php', 'import_logs'],
    'import_profiles'    => ['ams/import_config.php', 'import_config'],
    'import_csv'         => ['ams/import_csv.php', 'import_csv'],
    'import_review'      => ['ams/import_review.php', 'import_review'],
    'web_verify'         => ['ams/web_verify.php', 'web_verify'],
    'ot_requests'        => ['ams/ot_requests.php', 'ot_requests'],
    'pass_slips'         => ['ams/pass_slips.php', 'pass_slips'],          // v35
    'pass_slip_design'   => ['ams/pass_slip_design.php', 'pass_slip_design'],   // v35
    'undertime_apps'     => ['ams/undertime_apps.php', 'undertime_apps'],  // v36
    'undertime_design'   => ['ams/undertime_design.php', 'undertime_design'],   // v36
    'shifts'             => ['ams/shifts.php', 'shifts'],
    'schedules'          => ['ams/schedules.php', 'schedules'],
    'holidays'           => ['ams/holidays.php', 'holidays'],

    // attendance / payroll transactions (same forms, AMS and payroll entry points)
    'att_summary'        => ['payroll/trans_entry.php', 'att_summary'],
    'att_summary2'       => ['payroll/trans_entry2.php', 'att_summary2'],
    'att_batch'          => ['payroll/trans_batch.php', 'att_batch'],
    'pay_trans'          => ['payroll/trans_entry.php', 'pay_trans'],
    'pay_trans2'         => ['payroll/trans_entry2.php', 'pay_trans2'],
    'pay_batch'          => ['payroll/trans_batch.php', 'pay_batch'],
    'trans_multiloc'     => ['payroll/trans_multiloc.php', 'pay_trans'],
    'emp_transactions'   => ['payroll/emp_transactions.php', 'emp_transactions'],
    'emp_term_view'      => ['payroll/emp_term_view.php', 'emp_transactions'],
    'fixed_trans'        => ['payroll/fixed_trans.php', 'fixed_trans'],
    'trans_payments'     => ['payroll/trans_payments.php', 'trans_payments'],

    // CSV imports (format download, check data, correction, save)
    'import_pay_trans'   => ['payroll/csv_import.php', 'pay_trans'],
    'import_att_batch'   => ['payroll/csv_import.php', 'att_batch'],
    'import_emp_trans'   => ['payroll/csv_import.php', 'emp_transactions'],
    'import_fixed_trans' => ['payroll/csv_import.php', 'fixed_trans'],
    'import_deductions'  => ['payroll/csv_import.php', 'emp_deductions'],
    'import_benefits'    => ['payroll/csv_import.php', 'emp_benefits'],

    // Module 2 — Payroll processing
    'payroll_runs'       => ['payroll/runs.php', 'payroll_runs'],
    'payroll_run'        => ['payroll/run_view.php', 'payroll_runs'],
    'period_closing'     => ['payroll/period_closing.php', 'period_closing'],
    'closing_print'      => ['payroll/period_closing.php', 'period_closing'],
    'closing_backup'     => ['payroll/period_closing.php', 'period_closing'],
    'payslip'            => ['payroll/payslip.php', 'auth'],
    'payslips_print'     => ['payroll/payslips_print.php', 'payslips_print'],
    'pay_register'       => ['payroll/register_batch.php', 'pay_register'],
    'pay_register2'      => ['payroll/register_batch.php', 'pay_register2'],
    'pay_inquiry'        => ['payroll/inquiry.php', 'pay_inquiry'],
    'bank_file'          => ['payroll/bank_file.php', 'bank_file'],
    'emp_deductions'     => ['payroll/emp_deductions.php', 'emp_deductions'],
    'emp_benefits'       => ['payroll/emp_benefits.php', 'emp_benefits'],
    'ledgers'            => ['payroll/ledgers.php', 'ledgers'],
    'ledger_view'        => ['payroll/ledger_view.php', 'ledgers'],
    'ledger_print'       => ['payroll/ledger_print.php', 'ledgers'],
    'retro'              => ['payroll/retro.php', 'retro'],
    'final_pay'          => ['payroll/final_pay.php', 'final_pay'],
    'periods'            => ['payroll/periods.php', 'periods'],
    'prev_ytd'           => ['payroll/prev_ytd.php', 'prev_ytd'],

    // Company Parameters Setup (formerly Emp. Setup: reference tables)
    'payroll_setup'      => ['setup/index.php', 'payroll_setup'],
    'departments'        => ['setup/departments.php', 'departments'],
    'bank_setup'         => ['setup/bank_setup.php', 'bank_setup'],
    'earning_types'      => ['setup/transaction_codes.php', 'earning_types'],
    'deduction_types'    => ['payroll/deduction_types.php', 'deduction_types'],
    'benefit_types'      => ['payroll/benefit_types.php', 'benefit_types'],
    'pay_groups'         => ['payroll/pay_groups.php', 'pay_groups'],
    'branches'           => ['payroll/branches.php', 'branches'],
    'class_groups'       => ['setup/lookups.php', 'class_groups'],
    'rank_categories'    => ['setup/lookups.php', 'rank_categories'],
    'classifications'    => ['setup/lookups.php', 'classifications'],
    'locations'          => ['setup/lookups.php', 'locations'],
    'exemption_codes'    => ['setup/lookups.php', 'exemption_codes'],
    'emp_types'          => ['setup/lookups.php', 'emp_types'],
    'emp_groups'         => ['setup/lookups.php', 'emp_groups'],
    'jobs'               => ['setup/lookups.php', 'jobs'],
    'gl_accounts'        => ['setup/lookups.php', 'gl_accounts'],
    'fixed_trans_codes'  => ['setup/lookups.php', 'fixed_trans_codes'],
    'payroll_params'     => ['setup/payroll_params.php', 'payroll_params'],
    'signatories'        => ['setup/signatories.php', 'signatories'],
    'tax_table'          => ['payroll/tax_table.php', 'tax_table'],
    'sss_table'          => ['payroll/sss_table.php', 'sss_table'],
    'philhealth'         => ['payroll/philhealth.php', 'philhealth'],
    'pagibig'            => ['payroll/pagibig.php', 'pagibig'],
    'premium_rates'      => ['payroll/premium_rates.php', 'premium_rates'],
    'late_brackets'      => ['payroll/late_brackets.php', 'late_brackets'],

    // Reports
    'rpt_201_master'     => ['reports/masterlist.php', 'rpt_201_master'],
    'rpt_periodical'     => ['reports/payroll_reports.php', 'rpt_periodical'],
    'rpt_monthly_contrib' => ['reports/payroll_reports.php', 'rpt_monthly_contrib'],
    'rpt_ytd_reports'    => ['reports/payroll_reports.php', 'rpt_ytd_reports'],
    'rpt_bank_listing'   => ['reports/payroll_reports.php', 'rpt_bank_listing'],
    'rpt_cash_listing'   => ['reports/payroll_reports.php', 'rpt_cash_listing'],
    'rpt_register'       => ['reports/register.php', 'rpt_register'],
    'rpt_attendance'     => ['reports/attendance.php', 'rpt_attendance'],
    'rpt_att_logs'       => ['reports/att_logs.php', 'rpt_att_logs'],   // v27
    'rpt_ut_approved'    => ['reports/undertime.php', 'rpt_ut_approved'],      // v36: Approved Undertime
    'rpt_ut_unauthorized' => ['reports/undertime.php', 'rpt_ut_unauthorized'], // v36: Unauthorized Undertime
    'rpt_att_detail'     => ['reports/att_detail.php', 'rpt_att_detail'],   // v28
    'rpt_earn_ded'       => ['reports/earn_ded.php', 'rpt_earn_ded'],
    'rpt_journal'        => ['reports/journal.php', 'rpt_journal'],
    'rpt_loans'          => ['reports/loans.php', 'rpt_loans'],
    'rpt_13th'           => ['reports/thirteenth.php', 'rpt_13th'],
    'rpt_monthly'        => ['reports/monthly.php', 'rpt_monthly'],
    'rpt_branch'         => ['reports/branch_cost.php', 'rpt_branch'],
    'rpt_remittance'     => ['reports/remittance.php', 'rpt_remittance'],
    'rpt_ytd'            => ['reports/ytd.php', 'rpt_ytd'],
    'rpt_2316'           => ['reports/bir2316.php', 'rpt_2316'],
    'rpt_departments'    => ['reports/departments.php', 'rpt_departments'],
    'audit'              => ['admin/audit.php', 'audit'],

    // Administration
    'users'              => ['admin/users.php', 'admin'],
    'user_access'        => ['admin/user_access.php', 'admin'],
    'roles'              => ['admin/roles.php', 'admin'],
    'settings'           => ['admin/settings.php', 'settings'],
    'budgets'            => ['admin/budgets.php', 'budgets'],
    'outbox'             => ['admin/outbox.php', 'outbox'],
];
