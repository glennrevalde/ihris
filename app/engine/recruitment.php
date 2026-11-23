<?php
/**
 * v38: Recruitment and Hiring, and the onboarding of new hires.
 *
 *   Job vacancies   draft > open (careers page) > closed / filled (all slots hired)
 *   Applicants      the person: profile, contact, education, experience, documents (resume ...), history
 *   Applications    one applicant for one vacancy, through Submitted > Screening > Shortlisted > Interview >
 *                   Job Offer > Hired, or Rejected / Withdrawn; every change is kept in application_events
 *   Interviews      rounds with a schedule, a panel of interviewers (user accounts) and their evaluations
 *   Job offers      position, department, company / branch, salary, employment type, start date; sent,
 *                   accepted or declined
 *   Hiring          the accepted offer turns the applicant into an employee: the 201 record (with the hire line
 *                   of the employment history), education, documents copied to the 201 file, and the
 *                   onboarding checklist of the onboarding templates
 *   Onboarding      the checklist of a new hire (requirements, contract, orientation, equipment, accounts),
 *                   followed by HR and by the employee himself (My Onboarding & Documents)
 *
 * Documents are stored outside the web root folder rules of the other uploads (uploads/recruitment/...), served
 * only through index.php?p=file to the users of Applicants / Applications and to the interviewers of the applicant.
 */

const REC_STAGES = ['submitted' => 'Submitted', 'screening' => 'Screening', 'shortlisted' => 'Shortlisted', 'interview' => 'Interview',
    'offer' => 'Job Offer', 'hired' => 'Hired', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn'];
const REC_PIPELINE = ['submitted', 'screening', 'shortlisted', 'interview', 'offer'];
const VACANCY_STATUSES = ['draft' => 'Draft', 'open' => 'Open', 'closed' => 'Closed', 'filled' => 'Filled'];
const REC_DOC_TYPES = ['resume' => 'Resume / CV', 'cover_letter' => 'Cover letter', 'government_id' => 'Government ID', 'certificate' => 'Certificate / license',
    'transcript' => 'Diploma / transcript', 'clearance' => 'Clearance', 'other' => 'Other'];
const REC_SOURCES = ['careers' => 'Careers page', 'referral' => 'Employee referral', 'walk_in' => 'Walk-in', 'job_board' => 'Job board (JobStreet, Indeed ...)',
    'social_media' => 'Social media', 'agency' => 'Agency', 'school' => 'School / job fair', 'other' => 'Other'];
const REC_RECOMMEND = ['hire' => 'Hire', 'hold' => 'Keep on hold', 'reject' => 'Do not hire'];
const INTERVIEW_MODES = ['onsite' => 'On-site', 'phone' => 'Phone', 'video' => 'Video call'];
const INTERVIEW_STATUSES = ['scheduled' => 'Scheduled', 'completed' => 'Completed', 'cancelled' => 'Cancelled', 'no_show' => 'No show'];
const OFFER_STATUSES = ['draft' => 'Draft', 'sent' => 'Sent', 'accepted' => 'Accepted', 'declined' => 'Declined', 'withdrawn' => 'Withdrawn'];
const ONB_CATEGORIES = ['requirements' => 'Employment requirements', 'contract' => 'Contract', 'orientation' => 'Orientation', 'equipment' => 'Equipment',
    'account' => 'Accounts', 'other' => 'Other'];
/** Types of the documents of the 201 file (employee_documents.doc_type). */
const EMP_DOC_TYPES = ['pre_employment' => 'Pre-employment requirement', 'contract' => 'Employment contract', 'appraisal' => 'Performance appraisal',
    'government_id' => 'Government ID', 'clearance' => 'Clearance', 'memo' => 'Memo / notice', 'resume' => 'Resume', 'certificate' => 'Certificate / license',
    'onboarding' => 'Onboarding', 'other' => 'Other'];
const REC_UPLOAD_EXT = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
const REC_UPLOAD_MAX = 5242880;   // 5 MB a file

/** Employment types a vacancy / offer may have: the employment statuses that do not end an employment. */
function rec_employment_types(): array
{
    return array_filter(EMPLOYMENT_STATUSES, fn($k) => !in_array($k, EMPLOYMENT_ENDED, true), ARRAY_FILTER_USE_KEY);
}

/* ============================================================================ numbers and rows */

/** Next number of a series: PREFIX-YYYY-0001. */
function rec_next_no(string $prefix, string $table, string $col, int $digits = 4): string
{
    $y = date('Y');
    $like = $prefix . '-' . $y . '-%';
    $last = (string)val("SELECT `$col` FROM `$table` WHERE `$col` LIKE ? ORDER BY `$col` DESC LIMIT 1", [$like]);
    $n = $last !== '' ? (int)substr($last, strrpos($last, '-') + 1) + 1 : 1;
    do {
        $no = sprintf('%s-%s-%0' . $digits . 'd', $prefix, $y, $n++);
    } while ((int)val("SELECT COUNT(*) FROM `$table` WHERE `$col` = ?", [$no]));
    return $no;
}

function rec_vacancy(int $id): ?array
{
    return row('SELECT v.*, ou.name AS unit_name, b.name AS branch_name, COALESCE(NULLIF(b.company_name, \'\'), b.name) AS company_name, j.name AS job_name,
                       (SELECT COUNT(*) FROM job_applications a WHERE a.vacancy_id = v.id) AS applications,
                       (SELECT COUNT(*) FROM job_applications a WHERE a.vacancy_id = v.id AND a.stage = \'hired\') AS hired
                FROM job_vacancies v LEFT JOIN org_units ou ON ou.id = v.org_unit_id LEFT JOIN branches b ON b.id = v.branch_id LEFT JOIN jobs j ON j.id = v.job_id
                WHERE v.id = ?', [$id]);
}

/** Public link of the careers page (multi-company: it names the company by its Company Code). */
function rec_careers_url(array $params = [], bool $absolute = true): string
{
    $code = master_db() && ($co = tenant_company()) ? (string)company_code((int)$co['id']) : '';
    $params = ($code !== '' ? ['company' => $code] : []) + $params;
    return $absolute ? abs_url('careers', $params) : url('careers', $params);
}

/** Vacancies for a select: id => "VAC-2026-0001 Title (status)". */
function rec_vacancy_options(bool $openOnly = false): array
{
    return pairs("SELECT id, CONCAT(title, ' (', vacancy_no, CASE status WHEN 'open' THEN '' ELSE CONCAT(', ', status) END, ')') FROM job_vacancies"
        . ($openOnly ? " WHERE status = 'open'" : '') . ' ORDER BY FIELD(status, \'open\', \'draft\', \'closed\', \'filled\'), title');
}

/** Open vacancies shown on the public careers page (deadline not passed). */
function rec_public_vacancies(string $q = ''): array
{
    $params = [];
    $w = "v.status = 'open' AND v.is_public = 1 AND (v.deadline IS NULL OR v.deadline >= CURDATE())";
    if ($q !== '') {
        $w .= ' AND ' . search_words_sql(['v.title', 'v.position', 'v.work_location', 'ou.name', 'v.description'], $q, $params);
    }
    return rows("SELECT v.*, ou.name AS unit_name, b.name AS branch_name FROM job_vacancies v LEFT JOIN org_units ou ON ou.id = v.org_unit_id
                 LEFT JOIN branches b ON b.id = v.branch_id WHERE $w ORDER BY v.opened_at DESC, v.id DESC", $params);
}

function rec_applicant(int $id): ?array
{
    return row('SELECT * FROM applicants WHERE id = ?', [$id]);
}

function rec_applicant_name(array $a, bool $lastFirst = false): string
{
    return full_name($a, $lastFirst);
}

/** One application with its applicant and vacancy. */
function rec_application(int $id): ?array
{
    return row('SELECT a.*, p.applicant_no, p.last_name, p.first_name, p.middle_name, p.suffix, p.email, p.phone, p.employee_id AS applicant_employee_id,
                       v.vacancy_no, v.title AS vacancy_title, v.position AS vacancy_position, v.job_id AS vacancy_job_id, v.org_unit_id AS vacancy_unit_id,
                       v.branch_id AS vacancy_branch_id, v.employment_type AS vacancy_employment_type, v.salary_min, v.salary_max, v.status AS vacancy_status, v.slots
                FROM job_applications a JOIN applicants p ON p.id = a.applicant_id JOIN job_vacancies v ON v.id = a.vacancy_id WHERE a.id = ?', [$id]);
}

/** Record something that happened to an application (stage change, note, interview, offer ...). */
function rec_event(int $appId, string $event, ?string $note = null, ?string $from = null, ?string $to = null): void
{
    insert('application_events', ['application_id' => $appId, 'from_stage' => $from, 'to_stage' => $to, 'event' => $event,
        'note' => $note !== null ? mb_substr($note, 0, 500) : null, 'user_id' => user_id(), 'created_at' => now()]);
}

/* ============================================================================ stages */

/**
 * Move an application to another stage (Hired only through rec_hire). Returns [ok, message].
 * $notify: e-mail the applicant (interview invitation, job offer, regret letter ...).
 */
function rec_set_stage(int $appId, string $to, ?string $note = null, bool $notify = false): array
{
    $a = rec_application($appId);
    if (!$a) {
        return [false, 'Application not found.'];
    }
    if (!isset(REC_STAGES[$to]) || $to === 'hired') {
        return [false, $to === 'hired' ? 'An applicant is hired from the accepted job offer (Hire).' : 'Unknown stage.'];
    }
    if ($a['stage'] === 'hired') {
        return [false, 'The applicant is already hired; the application cannot move.'];
    }
    if ($a['stage'] === $to) {
        return [false, 'The application is already in ' . REC_STAGES[$to] . '.'];
    }
    $upd = ['stage' => $to, 'stage_at' => now(), 'updated_at' => now()];
    if ($to === 'rejected') {
        $upd['reject_reason'] = $note !== null && $note !== '' ? mb_substr($note, 0, 255) : null;
    }
    update('job_applications', $upd, 'id = ?', [$appId]);
    if (in_array($to, ['rejected', 'withdrawn'], true)) {
        rec_close_interviews($appId);
    }
    rec_event($appId, 'stage', $note, $a['stage'], $to);
    audit('rec', 'application_stage', 'job_applications', $appId, ['from' => $a['stage'], 'to' => $to, 'note' => $note]);
    $msg = $a['application_no'] . ' moved to ' . REC_STAGES[$to] . '.';
    if ($notify) {
        $sent = rec_mail_stage(rec_application($appId), $to, $note);
        $msg .= $sent ? ' The applicant was e-mailed.' : ' No e-mail sent (no address or delivery failed).';
    }
    return [true, $msg];
}

/** An application that is closed (hired, rejected, withdrawn): its past interviews are completed, the coming ones cancelled. */
function rec_close_interviews(int $appId): void
{
    q("UPDATE interviews SET status = 'completed' WHERE application_id = ? AND status = 'scheduled' AND scheduled_at <= ?", [$appId, now()]);
    q("UPDATE interviews SET status = 'cancelled', notes = LEFT(CONCAT(COALESCE(notes, ''), ' (application closed)'), 500) WHERE application_id = ? AND status = 'scheduled'", [$appId]);
}

/** Count of applications per stage (all, or of one vacancy). */
function rec_stage_counts(?int $vacancyId = null): array
{
    $out = array_fill_keys(array_keys(REC_STAGES), 0);
    foreach (rows('SELECT stage, COUNT(*) n FROM job_applications' . ($vacancyId ? ' WHERE vacancy_id = ' . (int)$vacancyId : '') . ' GROUP BY stage') as $r) {
        $out[$r['stage']] = (int)$r['n'];
    }
    return $out;
}

/** Mark a vacancy Filled once all its slots are hired (an open or closed vacancy). */
function rec_vacancy_check_filled(int $vacancyId): bool
{
    $v = row('SELECT * FROM job_vacancies WHERE id = ?', [$vacancyId]);
    if (!$v || !in_array($v['status'], ['open', 'closed'], true)) {
        return false;
    }
    $hired = (int)val("SELECT COUNT(*) FROM job_applications WHERE vacancy_id = ? AND stage = 'hired'", [$vacancyId]);
    if ($hired >= max(1, (int)$v['slots'])) {
        update('job_vacancies', ['status' => 'filled', 'closed_at' => now(), 'updated_at' => now()], 'id = ?', [$vacancyId]);
        audit('rec', 'vacancy_filled', 'job_vacancies', $vacancyId, ['hired' => $hired, 'slots' => $v['slots']]);
        return true;
    }
    return false;
}

/* ============================================================================ documents */

/**
 * Store one uploaded document of an applicant ($_FILES[$field], or its $index-th file): PDF, Word or image, up to
 * 5 MB, checked by content type, saved under a random name. Returns the applicant_documents id, null without a file.
 */
function rec_store_document(string $field, int $applicantId, ?int $appId, string $type, string $title = '', ?int $index = null): ?int
{
    $f = $_FILES[$field] ?? null;
    if (!$f) {
        return null;
    }
    if ($index !== null) {
        $f = ['name' => $f['name'][$index] ?? '', 'tmp_name' => $f['tmp_name'][$index] ?? '', 'error' => $f['error'][$index] ?? UPLOAD_ERR_NO_FILE, 'size' => $f['size'][$index] ?? 0];
    }
    if ($f['error'] === UPLOAD_ERR_NO_FILE || $f['name'] === '') {
        return null;
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The upload of ' . $f['name'] . ' failed (error ' . (int)$f['error'] . ').');
    }
    if ($f['size'] > REC_UPLOAD_MAX) {
        throw new RuntimeException($f['name'] . ' is larger than 5 MB.');
    }
    $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, REC_UPLOAD_EXT, true)) {
        throw new RuntimeException($f['name'] . ': upload a PDF, Word (DOC / DOCX) or image (JPG / PNG) file.');
    }
    $mime = function_exists('finfo_open') ? (string)finfo_file(finfo_open(FILEINFO_MIME_TYPE), $f['tmp_name']) : '';
    $okMime = ['pdf' => ['application/pdf'], 'doc' => ['application/msword', 'application/x-ole-storage', 'application/CDFV2', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png']];
    if ($mime !== '' && !in_array($mime, $okMime[$ext], true)) {
        throw new RuntimeException($f['name'] . ' is not a real ' . strtoupper($ext) . ' file.');
    }
    $dir = upload_dir() . '/recruitment/' . date('Y');
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $name = 'a' . $applicantId . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name) && !rename($f['tmp_name'], $dir . '/' . $name)) {
        throw new RuntimeException('The file could not be stored.');
    }
    $type = isset(REC_DOC_TYPES[$type]) ? $type : 'other';
    $id = insert('applicant_documents', ['applicant_id' => $applicantId, 'application_id' => $appId, 'doc_type' => $type,
        'title' => mb_substr(trim($title) !== '' ? trim($title) : (REC_DOC_TYPES[$type] . ': ' . basename((string)$f['name'])), 0, 150),
        'file_path' => 'recruitment/' . date('Y') . '/' . $name, 'original_name' => mb_substr(basename((string)$f['name']), 0, 255), 'file_size' => (int)$f['size'],
        'uploaded_by' => user_id(), 'uploaded_at' => now()]);
    return $id;
}

/** May the signed-in user open a recruitment file (uploads/recruitment/...)? */
function rec_file_allowed(string $rel): bool
{
    if (is_super_user() || can_any(['applicants.view', 'applications.view'])) {
        return true;
    }
    // an interviewer opens the documents of the applicants he interviews
    $uid = user_id();
    return $uid && (bool)val('SELECT COUNT(*) FROM applicant_documents d JOIN job_applications a ON a.applicant_id = d.applicant_id
                                 JOIN interviews i ON i.application_id = a.id JOIN interview_panel p ON p.interview_id = i.id
                                 WHERE d.file_path = ? AND p.user_id = ?', [$rel, $uid]);
}

/* ============================================================================ e-mails */

function rec_hr_email(): string
{
    return trim((string)setting('recruitment_notify_email', '')) ?: trim((string)setting('hr_notify_email', ''));
}

/** E-mail the applicant about a stage of the application; true when sent / recorded. */
function rec_mail_stage(?array $a, string $stage, ?string $note = null): bool
{
    if (!$a || !filter_var((string)$a['email'], FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $co = (string)setting('company_name', app_name());
    $name = h($a['first_name']);
    $pos = '<strong>' . h($a['vacancy_title']) . '</strong>';
    $texts = [
        'screening' => ["Your application is being reviewed", "<p>Dear $name,</p><p>Thank you for applying for $pos. Our HR team is now reviewing your application.</p>"],
        'shortlisted' => ["You have been shortlisted", "<p>Dear $name,</p><p>Good news: you have been shortlisted for $pos. We will contact you for the next step.</p>"],
        'interview' => ["Interview invitation", "<p>Dear $name,</p><p>We would like to invite you to an interview for $pos.</p>"],
        'offer' => ["Job offer", "<p>Dear $name,</p><p>We are pleased to offer you the position of $pos. The details of the offer will be sent to you by HR.</p>"],
        'rejected' => ["Your application", "<p>Dear $name,</p><p>Thank you for your interest in $pos at " . h($co) . ". After careful review, we will not be moving forward with your application at this time. We will keep your profile for future openings.</p>"],
        'withdrawn' => ["Your application was withdrawn", "<p>Dear $name,</p><p>Your application for $pos has been withdrawn as requested.</p>"],
        'submitted' => ["Application received", "<p>Dear $name,</p><p>We received your application for $pos.</p>"],
    ];
    if (!isset($texts[$stage])) {
        return false;
    }
    [$subj, $body] = $texts[$stage];
    if ($note !== null && trim($note) !== '' && $stage !== 'rejected') {
        $body .= '<p>' . nl2br(h($note)) . '</p>';
    }
    $body .= '<p>Reference no.: ' . h($a['application_no']) . '</p><p>' . h($co) . ' HR</p>';
    return send_mail((string)$a['email'], full_name($a, false), $subj . ': ' . $a['vacancy_title'], email_template($subj, $body), 'job_application', (int)$a['id']);
}

/** E-mail HR of a new application (careers page or encoded). */
function rec_notify_new(array $a): void
{
    $to = rec_hr_email();
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return;
    }
    $body = '<p>New application <strong>' . h($a['application_no']) . '</strong> from <strong>' . h(full_name($a, false)) . '</strong> for <strong>'
        . h($a['vacancy_title']) . '</strong>.</p><p>E-mail: ' . h($a['email']) . ($a['phone'] ? '<br>Phone: ' . h($a['phone']) : '') . '</p>'
        . email_button(abs_url('application_view', ['id' => $a['id']]), 'Open the application');
    send_mail($to, null, 'New application: ' . $a['vacancy_title'] . ' (' . full_name($a, false) . ')', email_template('New job application', $body), 'job_application', (int)$a['id']);
}

/** E-mail the interviewers of an interview (and the applicant when asked). */
function rec_notify_interview(int $interviewId, bool $applicant = false): int
{
    $i = row('SELECT i.*, a.application_no, a.id AS app_id FROM interviews i JOIN job_applications a ON a.id = i.application_id WHERE i.id = ?', [$interviewId]);
    if (!$i) {
        return 0;
    }
    $a = rec_application((int)$i['app_id']);
    $when = fmt_dt($i['scheduled_at'], 'l, M d, Y h:i A') . ' (' . (int)$i['duration_min'] . ' min.)';
    $where = INTERVIEW_MODES[$i['mode']] . ($i['location'] ? ': ' . $i['location'] : '');
    $n = 0;
    foreach (rows('SELECT u.* FROM interview_panel p JOIN users u ON u.id = p.user_id WHERE p.interview_id = ?', [$interviewId]) as $u) {
        if ($u['email'] && filter_var($u['email'], FILTER_VALIDATE_EMAIL)) {
            $body = '<p>You are on the interview panel of <strong>' . h(full_name($a, false)) . '</strong> for <strong>' . h($a['vacancy_title']) . '</strong>.</p>'
                . '<p>' . h($i['round_name']) . '<br>' . h($when) . '<br>' . h($where) . '</p>' . email_button(abs_url('my_interviews'), 'Open My Interviews');
            $n += send_mail($u['email'], $u['full_name'], 'Interview: ' . full_name($a, false) . ', ' . $a['vacancy_title'], email_template('Interview schedule', $body), 'interview', $interviewId) ? 1 : 0;
        }
    }
    if ($applicant && filter_var((string)$a['email'], FILTER_VALIDATE_EMAIL)) {
        $body = '<p>Dear ' . h($a['first_name']) . ',</p><p>You are invited to an interview for <strong>' . h($a['vacancy_title']) . '</strong>.</p>'
            . '<p><strong>' . h($i['round_name']) . '</strong><br>' . h($when) . '<br>' . h($where) . '</p><p>Reference no.: ' . h($a['application_no']) . '</p>';
        $n += send_mail((string)$a['email'], full_name($a, false), 'Interview invitation: ' . $a['vacancy_title'], email_template('Interview invitation', $body), 'interview', $interviewId) ? 1 : 0;
    }
    return $n;
}

/* ============================================================================ interviews and evaluations */

/** Average rating and recommendations of the panel evaluations of an application. */
function rec_evaluation_summary(int $appId): array
{
    $r = rows('SELECT p.rating, p.recommendation FROM interview_panel p JOIN interviews i ON i.id = p.interview_id WHERE i.application_id = ? AND p.evaluated_at IS NOT NULL', [$appId]);
    $ratings = array_filter(array_map(fn($x) => (int)$x['rating'], $r));
    $rec = array_count_values(array_filter(array_column($r, 'recommendation')));
    return ['count' => count($r), 'avg' => $ratings ? round(array_sum($ratings) / count($ratings), 1) : null, 'hire' => $rec['hire'] ?? 0,
        'hold' => $rec['hold'] ?? 0, 'reject' => $rec['reject'] ?? 0];
}

/** Users who may sit on an interview panel: active accounts (HR, managers, supervisors ...). */
function rec_interviewer_options(): array
{
    return pairs("SELECT id, CONCAT(full_name, ' (', username, ')') FROM users WHERE is_active = 1 AND is_support = 0 AND (reg_status IS NULL OR reg_status = 'approved') ORDER BY full_name");
}

/* ============================================================================ hiring */

/**
 * Hire an applicant from the accepted offer: create the employee (201 record, hire history, leave credits and,
 * when asked, the self-service account), copy his education and documents to the 201 file, mark the application
 * Hired, fill the vacancy when all its slots are taken and create the onboarding checklist.
 * $in: employee_no, pay_group_id, shift_id, supervisor_id, employee_type_id, employee_group_id, create_account,
 *      copy_documents, onboarding. Returns [ok, message, employee id].
 */
function rec_hire(int $appId, array $in): array
{
    $a = rec_application($appId);
    if (!$a) {
        return [false, 'Application not found.', null];
    }
    if ($a['stage'] === 'hired') {
        return [false, 'This applicant is already hired.', (int)$a['hired_employee_id']];
    }
    $o = row("SELECT * FROM job_offers WHERE application_id = ? AND status = 'accepted' ORDER BY id DESC LIMIT 1", [$appId]);
    if (!$o) {
        return [false, 'Record the accepted job offer first: the position, salary and start date come from it.', null];
    }
    $p = rec_applicant((int)$a['applicant_id']);
    if (!empty($p['employee_id']) && val('SELECT COUNT(*) FROM employees WHERE id = ?', [(int)$p['employee_id']])) {
        return [false, 'This applicant is already an employee (' . val('SELECT employee_no FROM employees WHERE id = ?', [(int)$p['employee_id']]) . ').', (int)$p['employee_id']];
    }
    $d = [
        'employee_no' => trim((string)($in['employee_no'] ?? '')) ?: next_employee_no(),
        'last_name' => $p['last_name'], 'first_name' => $p['first_name'], 'middle_name' => $p['middle_name'] ?: null, 'suffix' => $p['suffix'] ?: null,
        'gender' => $p['gender'] ?: null, 'birth_date' => $p['birth_date'] ?: null,
        'civil_status' => in_array($p['civil_status'], ['single', 'married', 'widowed', 'separated', 'annulled'], true) ? $p['civil_status'] : 'single',
        'address' => $p['address'] ?: null, 'contact_no' => $p['phone'] ?: null, 'email' => $p['email'] ?: null,
        'position' => $o['position'], 'job_id' => $o['job_id'] ?: null, 'org_unit_id' => $o['org_unit_id'] ?: null, 'default_branch_id' => $o['branch_id'] ?: null,
        'employment_status' => isset(EMPLOYMENT_STATUSES[$o['employment_type']]) ? $o['employment_type'] : 'probationary',
        'rate_type' => $o['rate_type'], 'basic_rate' => (float)$o['salary'], 'date_hired' => $o['start_date'] ?: today(),
        'pay_group_id' => (int)($in['pay_group_id'] ?? 0) ?: null, 'shift_id' => (int)($in['shift_id'] ?? 0) ?: null,
        'supervisor_id' => (int)($in['supervisor_id'] ?? 0) ?: null, 'employee_type_id' => (int)($in['employee_type_id'] ?? 0) ?: null,
        'employee_group_id' => (int)($in['employee_group_id'] ?? 0) ?: null, 'attendance_method' => 'biometric', 'status' => 'active',
    ];
    if (!$d['gender']) {
        return [false, 'The sex of the applicant is required for the 201 file: complete the applicant profile first.', null];
    }
    $errors = employee_validate($d);
    if ($errors) {
        return [false, implode(' ', $errors), null];
    }
    $res = employee_create($d, ['create_account' => !empty($in['create_account']), 'via' => 'recruitment',
        'history_remarks' => 'Hired from application ' . $a['application_no'] . ' (' . $a['vacancy_title'] . '), offer ' . $o['offer_no']]);
    $empId = (int)$res['id'];
    // education
    if ($p['education_level'] || $p['school']) {
        insert('employee_education', ['employee_id' => $empId, 'level' => $p['education_level'] ?: null, 'school' => $p['school'] ?: null,
            'course' => $p['course'] ?: null, 'year_graduated' => $p['year_graduated'] ?: null, 'sort_order' => 1]);
    }
    if ($p['current_employer']) {
        try {
            insert('employee_prev_employment', ['employee_id' => $empId, 'company' => $p['current_employer'], 'position' => $p['current_position'] ?: null, 'sort_order' => 1]);
        } catch (Throwable $e) {
            // optional: the previous employment list may have other required columns
        }
    }
    // documents: copied to the 201 file (the applicant keeps his own copies)
    $copied = 0;
    if (!empty($in['copy_documents'])) {
        $map = ['resume' => 'resume', 'cover_letter' => 'pre_employment', 'government_id' => 'government_id', 'certificate' => 'certificate',
            'transcript' => 'pre_employment', 'clearance' => 'clearance', 'other' => 'pre_employment'];
        $dir = upload_dir() . '/documents/' . $empId;
        foreach (rows('SELECT * FROM applicant_documents WHERE applicant_id = ? ORDER BY id', [(int)$p['id']]) as $doc) {
            $src = upload_dir() . '/' . $doc['file_path'];
            if (!is_file($src)) {
                continue;
            }
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            $name = date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . strtolower(pathinfo($doc['file_path'], PATHINFO_EXTENSION));
            if (@copy($src, $dir . '/' . $name)) {
                insert('employee_documents', ['employee_id' => $empId, 'doc_type' => $map[$doc['doc_type']] ?? 'pre_employment', 'title' => $doc['title'],
                    'file_path' => 'documents/' . $empId . '/' . $name, 'original_name' => $doc['original_name'], 'uploaded_by' => user_id(), 'source' => 'recruitment',
                    'remarks' => 'From application ' . $a['application_no']]);
                $copied++;
            }
        }
    }
    update('job_applications', ['stage' => 'hired', 'stage_at' => now(), 'hired_employee_id' => $empId, 'hired_at' => now(), 'updated_at' => now()], 'id = ?', [$appId]);
    rec_close_interviews($appId);
    update('applicants', ['employee_id' => $empId, 'updated_at' => now()], 'id = ?', [(int)$p['id']]);
    $empNo = (string)val('SELECT employee_no FROM employees WHERE id = ?', [$empId]);
    rec_event($appId, 'hire', 'Hired as employee ' . $empNo . ', starting ' . fmt_date($d['date_hired']), $a['stage'], 'hired');
    $tasks = !empty($in['onboarding']) ? onb_create_for($empId, $appId, $d['date_hired']) : 0;
    $filled = rec_vacancy_check_filled((int)$a['vacancy_id']);
    // the other open applications of the same person to other vacancies stay as they are; HR decides on them
    audit('rec', 'hire', 'job_applications', $appId, ['employee_id' => $empId, 'employee_no' => $empNo, 'documents' => $copied, 'onboarding_tasks' => $tasks]);
    $msg = full_name($p, false) . ' is now employee ' . $empNo . ($copied ? ', ' . $copied . ' document(s) copied to the 201 file' : '')
        . ($tasks ? ', ' . $tasks . ' onboarding task(s) created' : '') . ($filled ? '. The vacancy is now Filled' : '')
        . ($res['account'] ? '. Self-service account: ' . $res['account']['username'] . ' / ' . $res['account']['password'] . ' (to be changed at first sign-in)' : '') . '.';
    return [true, $msg, $empId];
}

/* ============================================================================ onboarding */

/** Create the onboarding checklist of a new hire from the active templates. Returns the number of tasks. */
function onb_create_for(int $empId, ?int $appId, ?string $startDate = null): int
{
    $start = $startDate ?: today();
    $n = 0;
    foreach (rows('SELECT * FROM onboarding_templates WHERE is_active = 1 ORDER BY sort_order, id') as $t) {
        if (val('SELECT COUNT(*) FROM onboarding_tasks WHERE employee_id = ? AND template_id = ?', [$empId, (int)$t['id']])) {
            continue;
        }
        insert('onboarding_tasks', ['employee_id' => $empId, 'application_id' => $appId, 'template_id' => (int)$t['id'], 'category' => $t['category'],
            'title' => $t['title'], 'description' => $t['description'], 'due_date' => add_days($start, (int)$t['due_days']),
            'needs_document' => (int)$t['needs_document'], 'employee_can_upload' => (int)$t['employee_can_upload'], 'status' => 'pending',
            'sort_order' => (int)$t['sort_order'], 'created_at' => now()]);
        $n++;
    }
    if ($n) {
        audit('rec', 'onboarding_create', 'employees', $empId, ['tasks' => $n]);
    }
    return $n;
}

/** Progress of the onboarding of an employee: total, done (or waived), pending, overdue, percent. */
function onb_progress(int $empId): array
{
    $r = row("SELECT COUNT(*) total, SUM(status <> 'pending') done, SUM(status = 'pending' AND due_date < CURDATE()) overdue FROM onboarding_tasks WHERE employee_id = ?", [$empId]);
    $t = (int)$r['total'];
    $d = (int)$r['done'];
    return ['total' => $t, 'done' => $d, 'pending' => $t - $d, 'overdue' => (int)$r['overdue'], 'pct' => $t ? (int)round($d * 100 / $t) : 0];
}

/** Mark a task done / waived / pending again. */
function onb_set_status(int $taskId, string $status, ?string $notes = null): bool
{
    if (!in_array($status, ['pending', 'done', 'waived'], true)) {
        return false;
    }
    $t = row('SELECT * FROM onboarding_tasks WHERE id = ?', [$taskId]);
    if (!$t) {
        return false;
    }
    update('onboarding_tasks', ['status' => $status, 'notes' => $notes !== null ? mb_substr($notes, 0, 255) : $t['notes'],
        'completed_at' => $status === 'pending' ? null : now(), 'completed_by' => $status === 'pending' ? null : user_id()], 'id = ?', [$taskId]);
    audit('rec', 'onboarding_' . $status, 'onboarding_tasks', $taskId, ['employee_id' => $t['employee_id'], 'title' => $t['title']]);
    return true;
}

/**
 * Store the file of an onboarding requirement in the 201 file (employee_documents) and complete the task.
 * $byEmployee: uploaded by the new hire in My Onboarding (the task stays to be checked by HR: done when HR uploads).
 */
function onb_upload(int $taskId, string $field, bool $byEmployee = false): string
{
    $t = row('SELECT * FROM onboarding_tasks WHERE id = ?', [$taskId]);
    if (!$t) {
        throw new RuntimeException('Task not found.');
    }
    $up = save_upload($field, 'documents/' . (int)$t['employee_id'], ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx']);
    if (!$up) {
        throw new RuntimeException('Choose the file to upload.');
    }
    $type = ['requirements' => 'pre_employment', 'contract' => 'contract'][$t['category']] ?? 'onboarding';
    $docId = insert('employee_documents', ['employee_id' => (int)$t['employee_id'], 'doc_type' => $type, 'title' => $t['title'], 'file_path' => $up['path'],
        'original_name' => $up['name'], 'uploaded_by' => user_id(), 'source' => $byEmployee ? 'employee' : 'hr', 'remarks' => 'Onboarding requirement']);
    update('onboarding_tasks', ['document_id' => $docId] + ($byEmployee ? [] : ['status' => 'done', 'completed_at' => now(), 'completed_by' => user_id()]), 'id = ?', [$taskId]);
    audit('rec', 'onboarding_upload', 'onboarding_tasks', $taskId, ['employee_id' => $t['employee_id'], 'document_id' => $docId, 'by_employee' => $byEmployee]);
    return $up['name'];
}

/* ============================================================================ dashboard figures */

/** Figures of the recruitment dashboard. */
function rec_dashboard_figures(): array
{
    $m0 = date('Y-m-01');
    return [
        'open_vacancies' => (int)val("SELECT COUNT(*) FROM job_vacancies WHERE status = 'open'"),
        'open_slots' => (int)val("SELECT COALESCE(SUM(GREATEST(v.slots - (SELECT COUNT(*) FROM job_applications a WHERE a.vacancy_id = v.id AND a.stage = 'hired'), 0)), 0) FROM job_vacancies v WHERE v.status = 'open'"),
        'new_week' => (int)val('SELECT COUNT(*) FROM job_applications WHERE applied_at >= ?', [add_days(today(), -7) . ' 00:00:00']),
        'in_pipeline' => (int)val("SELECT COUNT(*) FROM job_applications WHERE stage IN ('submitted','screening','shortlisted','interview','offer')"),
        'to_screen' => (int)val("SELECT COUNT(*) FROM job_applications WHERE stage = 'submitted'"),
        'interviews_week' => (int)val("SELECT COUNT(*) FROM interviews WHERE status = 'scheduled' AND scheduled_at BETWEEN ? AND ?", [today() . ' 00:00:00', add_days(today(), 7) . ' 23:59:59']),
        'offers_out' => (int)val("SELECT COUNT(*) FROM job_offers WHERE status = 'sent'"),
        'hired_month' => (int)val("SELECT COUNT(*) FROM job_applications WHERE stage = 'hired' AND hired_at >= ?", [$m0 . ' 00:00:00']),
        'avg_days_to_hire' => ($x = val("SELECT AVG(DATEDIFF(hired_at, applied_at)) FROM job_applications WHERE stage = 'hired' AND hired_at >= ?", [add_days(today(), -365)])) !== null ? round((float)$x, 1) : null,
        'onboarding_open' => (int)val("SELECT COUNT(DISTINCT employee_id) FROM onboarding_tasks WHERE status = 'pending'"),
        'onboarding_overdue' => (int)val("SELECT COUNT(*) FROM onboarding_tasks WHERE status = 'pending' AND due_date < CURDATE()"),
    ];
}

/** Rating as text: "4 / 5". */
function rec_rating($r): string
{
    return $r ? (string)(is_float($r) ? $r : (int)$r) . ' / 5' : '';
}

/* ============================================================================ labels */

/** Stage of an application as a status label (dot and text, the colors of the existing status labels). */
function rec_stage_badge(string $stage): string
{
    $key = ['submitted' => 'submitted', 'screening' => 'open', 'shortlisted' => 'summarized', 'interview' => 'for_decision', 'offer' => 'pending',
        'hired' => 'approved', 'rejected' => 'rejected', 'withdrawn' => 'skipped'][$stage] ?? 'draft';
    return badge($key, REC_STAGES[$stage] ?? label($stage));
}

function rec_vacancy_badge(string $status): string
{
    $key = ['draft' => 'draft', 'open' => 'active', 'closed' => 'closed', 'filled' => 'decided'][$status] ?? 'draft';
    return badge($key, VACANCY_STATUSES[$status] ?? label($status));
}

function rec_offer_badge(string $status): string
{
    $key = ['draft' => 'draft', 'sent' => 'pending', 'accepted' => 'approved', 'declined' => 'rejected', 'withdrawn' => 'skipped'][$status] ?? 'draft';
    return badge($key, OFFER_STATUSES[$status] ?? label($status));
}

/** Salary range of a vacancy as text. */
function rec_salary_text(array $v): string
{
    $a = (float)($v['salary_min'] ?? 0);
    $b = (float)($v['salary_max'] ?? 0);
    if ($a <= 0 && $b <= 0) {
        return '';
    }
    if ($a > 0 && $b > 0 && abs($a - $b) > 0.001) {
        return peso($a) . ' to ' . peso($b);
    }
    return peso(max($a, $b));
}

/* ============================================================================ applicant profile input */

/** The profile fields posted by the applicant form (HR or careers page), cleaned and checked. Returns [data, errors]. */
function rec_applicant_input(array $in, bool $public = false): array
{
    $t = fn($k, $len) => mb_substr(trim((string)($in[$k] ?? '')), 0, $len);
    $d = [
        'last_name' => $t('last_name', 60), 'first_name' => $t('first_name', 60), 'middle_name' => $t('middle_name', 60) ?: null, 'suffix' => $t('suffix', 10) ?: null,
        'email' => strtolower($t('email', 150)), 'phone' => $t('phone', 40) ?: null, 'address' => $t('address', 255) ?: null,
        'birth_date' => $t('birth_date', 10) ?: null, 'gender' => in_array($in['gender'] ?? '', ['male', 'female'], true) ? $in['gender'] : null,
        'civil_status' => in_array($in['civil_status'] ?? '', ['single', 'married', 'widowed', 'separated', 'annulled'], true) ? $in['civil_status'] : null,
        'education_level' => isset(EDUCATION_LEVELS[$in['education_level'] ?? '']) ? $in['education_level'] : null,
        'school' => $t('school', 150) ?: null, 'course' => $t('course', 150) ?: null, 'year_graduated' => $t('year_graduated', 10) ?: null,
        'years_experience' => ($in['years_experience'] ?? '') === '' ? null : round(max(0, min(60, (float)$in['years_experience'])), 1),
        'current_employer' => $t('current_employer', 150) ?: null, 'current_position' => $t('current_position', 100) ?: null,
        'skills' => mb_substr(trim((string)($in['skills'] ?? '')), 0, 4000) ?: null,
        'expected_salary' => ($in['expected_salary'] ?? '') === '' ? null : round(max(0, (float)str_replace(',', '', (string)$in['expected_salary'])), 2),
        'source' => isset(REC_SOURCES[$in['source'] ?? '']) ? $in['source'] : ($public ? 'careers' : null),
        'referred_by' => $t('referred_by', 120) ?: null,
    ];
    if (!$public) {
        $d['remarks'] = $t('remarks', 500) ?: null;
    }
    $e = [];
    if ($d['last_name'] === '' || $d['first_name'] === '') {
        $e[] = 'Enter the first and last name.';
    }
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
        $e[] = 'Enter a valid e-mail address.';
    }
    if ($d['phone'] !== null && !preg_match('/^[0-9+()\-\s]{7,40}$/', $d['phone'])) {
        $e[] = 'The phone number may only contain digits, spaces, +, - and parentheses.';
    }
    if ($d['birth_date'] !== null && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d['birth_date']) || $d['birth_date'] > add_days(today(), -365 * 15))) {
        $e[] = 'Enter a valid birth date (at least 15 years old).';
    }
    if ($d['year_graduated'] !== null && !preg_match('/^\d{4}$/', $d['year_graduated'])) {
        $e[] = 'Year graduated: four digits (e.g. 2022).';
    }
    if ($public && $d['phone'] === null) {
        $e[] = 'Enter your mobile or phone number.';
    }
    return [$d, $e];
}

/** The fields of the applicant profile (HR form and careers page). $v = current values. */
function rec_applicant_fields(array $v, bool $public = false): string
{
    $val = fn($k) => h((string)($v[$k] ?? ''));
    $req = ' required';
    $h = '<div class="form-grid">'
        . '<div class="field"><label>First name</label><input name="first_name" value="' . $val('first_name') . '" maxlength="60" autocomplete="given-name"' . $req . '></div>'
        . '<div class="field"><label>Middle name</label><input name="middle_name" value="' . $val('middle_name') . '" maxlength="60" autocomplete="additional-name"></div>'
        . '<div class="field"><label>Last name</label><input name="last_name" value="' . $val('last_name') . '" maxlength="60" autocomplete="family-name"' . $req . '></div>'
        . '<div class="field"><label>Suffix</label><input name="suffix" value="' . $val('suffix') . '" maxlength="10" placeholder="Jr., III"></div>'
        . '<div class="field"><label>E-mail</label><input type="email" name="email" value="' . $val('email') . '" maxlength="150" autocomplete="email"' . $req . '></div>'
        . '<div class="field"><label>Mobile / phone</label><input type="tel" name="phone" value="' . $val('phone') . '" maxlength="40" autocomplete="tel"' . ($public ? $req : '') . '></div>'
        . '<div class="field wide"><label>Address</label><input name="address" value="' . $val('address') . '" maxlength="255" autocomplete="street-address"></div>'
        . '<div class="field"><label>Birth date</label><input type="date" name="birth_date" value="' . $val('birth_date') . '"></div>'
        . '<div class="field"><label>Sex</label><select name="gender">' . options(['male' => 'Male', 'female' => 'Female'], $v['gender'] ?? null, '— select —') . '</select></div>'
        . '<div class="field"><label>Civil status</label><select name="civil_status">' . options(['single' => 'Single', 'married' => 'Married', 'widowed' => 'Widowed', 'separated' => 'Separated', 'annulled' => 'Annulled'], $v['civil_status'] ?? null, '— select —') . '</select></div>'
        . '</div><h3 class="rec-sub">Education and experience</h3><div class="form-grid">'
        . '<div class="field"><label>Highest education</label><select name="education_level">' . options(EDUCATION_LEVELS, $v['education_level'] ?? null, '— select —') . '</select></div>'
        . '<div class="field"><label>School</label><input name="school" value="' . $val('school') . '" maxlength="150"></div>'
        . '<div class="field"><label>Course / degree</label><input name="course" value="' . $val('course') . '" maxlength="150"></div>'
        . '<div class="field"><label>Year graduated</label><input name="year_graduated" value="' . $val('year_graduated') . '" maxlength="4" inputmode="numeric" placeholder="2022"></div>'
        . '<div class="field"><label>Years of work experience</label><input type="number" step="0.5" min="0" max="60" name="years_experience" value="' . $val('years_experience') . '"></div>'
        . '<div class="field"><label>Current / last employer</label><input name="current_employer" value="' . $val('current_employer') . '" maxlength="150"></div>'
        . '<div class="field"><label>Current / last position</label><input name="current_position" value="' . $val('current_position') . '" maxlength="100"></div>'
        . '<div class="field"><label>Expected monthly salary</label><input type="number" step="0.01" min="0" name="expected_salary" value="' . $val('expected_salary') . '"></div>'
        . '<div class="field wide"><label>Skills, licenses and certifications</label><textarea name="skills" rows="3" maxlength="4000">' . $val('skills') . '</textarea></div>'
        . '<div class="field"><label>How did you hear about us?' . ($public ? '' : ' (source)') . '</label><select name="source">' . options($public ? array_diff_key(REC_SOURCES, ['walk_in' => 1]) : REC_SOURCES, $v['source'] ?? ($public ? 'careers' : null), $public ? null : '— select —') . '</select></div>'
        . '<div class="field"><label>Referred by</label><input name="referred_by" value="' . $val('referred_by') . '" maxlength="120" placeholder="Name of the employee, if referred"></div>';
    if (!$public) {
        $h .= '<div class="field wide"><label>HR remarks</label><input name="remarks" value="' . $val('remarks') . '" maxlength="500"></div>';
    }
    return $h . '</div>';
}

/**
 * Create the application of an applicant to a vacancy (careers page: only an open vacancy before its deadline).
 * Returns the application id; throws a RuntimeException with the reason when it cannot.
 */
function rec_create_application(int $applicantId, int $vacancyId, ?string $cover = null, bool $public = false): int
{
    $v = row('SELECT * FROM job_vacancies WHERE id = ?', [$vacancyId]);
    if (!$v) {
        throw new RuntimeException('Choose the vacancy.');
    }
    if ($public && ($v['status'] !== 'open' || !$v['is_public'] || ($v['deadline'] && $v['deadline'] < today()))) {
        throw new RuntimeException('This vacancy is no longer accepting applications.');
    }
    if (!$public && $v['status'] === 'filled') {
        throw new RuntimeException('Vacancy ' . $v['vacancy_no'] . ' is already filled.');
    }
    if ($dup = val('SELECT application_no FROM job_applications WHERE applicant_id = ? AND vacancy_id = ?', [$applicantId, $vacancyId])) {
        throw new RuntimeException(($public ? 'You already applied for this position' : 'This applicant already applied for this vacancy') . ' (' . $dup . ').');
    }
    $id = insert('job_applications', ['application_no' => rec_next_no('APP', 'job_applications', 'application_no', 5), 'applicant_id' => $applicantId,
        'vacancy_id' => $vacancyId, 'stage' => 'submitted', 'applied_at' => now(), 'stage_at' => now(), 'cover_letter' => $cover !== null && trim($cover) !== '' ? mb_substr(trim($cover), 0, 5000) : null,
        'created_by' => user_id(), 'updated_at' => now()]);
    rec_event($id, 'stage', $public ? 'Applied on the careers page' : 'Application encoded by HR', null, 'submitted');
    audit('rec', 'application_create', 'job_applications', $id, ['applicant_id' => $applicantId, 'vacancy_id' => $vacancyId, 'via' => $public ? 'careers' : 'hr']);
    return $id;
}
