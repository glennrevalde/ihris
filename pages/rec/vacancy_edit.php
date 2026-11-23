<?php
/**
 * v38: create / edit a job vacancy: title, position, department, company / branch, employment type, slots, salary
 * range, deadline, job description, qualifications, documents asked, and its status (draft, open, closed, filled).
 */
$id = (int)get('id', 0);
$v = $id ? row('SELECT * FROM job_vacancies WHERE id = ?', [$id]) : null;
if ($id && !$v) {
    throw new RuntimeException('Vacancy not found.');
}
$types = rec_employment_types();
$jobs = pairs("SELECT id, name FROM jobs WHERE is_active = 1 ORDER BY name");
if (is_post()) {
    if (post('_action') === 'delete' && $v) {
        if (val('SELECT COUNT(*) FROM job_applications WHERE vacancy_id = ?', [$id])) {
            flash('error', 'This vacancy has applications: close it instead of deleting it.');
            redirect('vacancy_edit', ['id' => $id]);
        }
        q('DELETE FROM job_vacancies WHERE id = ?', [$id]);
        audit('rec', 'vacancy_delete', 'job_vacancies', $id, $v);
        flash('success', 'Vacancy ' . $v['vacancy_no'] . ' deleted.');
        redirect('job_vacancies');
    }
    $num = fn($k) => post($k) === null || post($k) === '' ? null : round((float)str_replace(',', '', (string)post($k)), 2);
    $d = [
        'title' => mb_substr(trim((string)post('title')), 0, 150), 'job_id' => (int)post('job_id') ?: null, 'position' => mb_substr(trim((string)post('position')), 0, 100) ?: null,
        'org_unit_id' => (int)post('org_unit_id') ?: null, 'branch_id' => (int)post('branch_id') ?: null, 'employment_type' => (string)post('employment_type'),
        'slots' => (int)post('slots'), 'salary_min' => $num('salary_min'), 'salary_max' => $num('salary_max'), 'show_salary' => post('show_salary') ? 1 : 0,
        'work_location' => mb_substr(trim((string)post('work_location')), 0, 150) ?: null, 'deadline' => post('deadline') ?: null, 'is_public' => post('is_public') ? 1 : 0,
        'status' => (string)post('status', 'draft'), 'description' => trim((string)post('description')) ?: null, 'qualifications' => trim((string)post('qualifications')) ?: null,
        'requirements' => trim((string)post('requirements')) ?: null,
    ];
    if ($d['job_id'] && !$d['position']) {
        $d['position'] = $jobs[$d['job_id']] ?? null;
    }
    $err = [];
    if ($d['title'] === '') {
        $err[] = 'Enter the title of the vacancy.';
    }
    if (!isset($types[$d['employment_type']])) {
        $err[] = 'Choose the employment type.';
    }
    if ($d['slots'] < 1 || $d['slots'] > 999) {
        $err[] = 'Slots: 1 to 999.';
    }
    if (!isset(VACANCY_STATUSES[$d['status']])) {
        $err[] = 'Choose the status.';
    }
    foreach (['salary_min', 'salary_max'] as $k) {
        if ($d[$k] !== null && $d[$k] < 0) {
            $err[] = 'The salary cannot be negative.';
        }
    }
    if ($d['salary_min'] !== null && $d['salary_max'] !== null && $d['salary_min'] > $d['salary_max']) {
        $err[] = 'The minimum salary is higher than the maximum.';
    }
    if ($d['deadline'] && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d['deadline'])) {
        $err[] = 'The deadline must be a date.';
    }
    if ($d['status'] === 'open' && $d['deadline'] && $d['deadline'] < today() && (!$v || $v['status'] !== 'open')) {
        $err[] = 'The deadline has passed: move it before opening the vacancy.';
    }
    if ($d['status'] === 'open' && !$d['description']) {
        $err[] = 'Write the job description before opening the vacancy (it is shown on the careers page).';
    }
    foreach (['job_id' => 'jobs', 'org_unit_id' => 'org_units', 'branch_id' => 'branches'] as $k => $t) {
        if ($d[$k] && !val("SELECT COUNT(*) FROM `$t` WHERE id = ?", [$d[$k]])) {
            $err[] = label(str_replace('_id', '', $k)) . ' does not exist.';
        }
    }
    if ($err) {
        flash('error', implode(' ', $err));
        $_SESSION['vac_old'] = $_POST;
        redirect('vacancy_edit', $id ? ['id' => $id] : []);
    }
    $d['updated_at'] = now();
    if ($d['status'] === 'open' && (!$v || $v['status'] !== 'open')) {
        $d['opened_at'] = now();
        $d['closed_at'] = null;
    }
    if (in_array($d['status'], ['closed', 'filled'], true) && (!$v || !in_array($v['status'], ['closed', 'filled'], true))) {
        $d['closed_at'] = now();
    }
    if ($v) {
        update('job_vacancies', $d, 'id = ?', [$id]);
        audit('rec', 'vacancy_update', 'job_vacancies', $id, ['status' => $d['status']]);
        flash('success', 'Vacancy saved.');
    } else {
        $d += ['vacancy_no' => rec_next_no('VAC', 'job_vacancies', 'vacancy_no'), 'created_by' => user_id(), 'created_at' => now()];
        $id = insert('job_vacancies', $d);
        audit('rec', 'vacancy_create', 'job_vacancies', $id, ['vacancy_no' => $d['vacancy_no'], 'status' => $d['status']]);
        flash('success', 'Vacancy ' . $d['vacancy_no'] . ' created.');
    }
    redirect('vacancy_view', ['id' => $id]);
}
$old = $_SESSION['vac_old'] ?? null;
unset($_SESSION['vac_old']);
$val = fn($k, $def = '') => $old[$k] ?? ($v[$k] ?? $def);
page_header($v ? 'Edit vacancy ' . $v['vacancy_no'] : 'New job vacancy', [
    'back' => $v ? url('vacancy_view', ['id' => $id]) : url('job_vacancies'),
    'subtitle' => 'An open vacancy with a description is listed on the careers page until its deadline. Filled is set by itself when all the slots are hired.',
]);
?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="_action" value="save"><input type="hidden" name="id" value="<?= (int)$id ?>">
  <h3>Position</h3>
  <div class="form-grid">
    <div class="field wide"><label>Title of the vacancy</label><input name="title" value="<?= h($val('title')) ?>" maxlength="150" required placeholder="e.g. Sales Associate, Cebu branch"></div>
    <div class="field"><label>Position (Job Title table)</label><select name="job_id"><?= options($jobs, $val('job_id') ?: null, '— none —') ?></select></div>
    <div class="field"><label>Position title</label><input name="position" value="<?= h($val('position')) ?>" maxlength="100" placeholder="Blank = the Job Title"></div>
    <div class="field"><label>Department</label><select name="org_unit_id"><?= options(org_unit_options(), $val('org_unit_id') ?: null, '— select —') ?></select></div>
    <div class="field"><label>Company / branch</label><select name="branch_id"><?= options(branch_options(), $val('branch_id') ?: null, '— select —') ?></select></div>
    <div class="field"><label>Employment type</label><select name="employment_type" required><?= options($types, $val('employment_type', 'probationary')) ?></select></div>
    <div class="field"><label>Slots (people to hire)</label><input type="number" name="slots" min="1" max="999" value="<?= h($val('slots', 1)) ?>" required></div>
    <div class="field"><label>Work location</label><input name="work_location" value="<?= h($val('work_location')) ?>" maxlength="150" placeholder="e.g. Lapu-Lapu City"></div>
  </div>
  <h3 style="margin-top:18px">Salary and deadline</h3>
  <div class="form-grid">
    <div class="field"><label>Salary from (monthly)</label><input type="number" step="0.01" min="0" name="salary_min" value="<?= h($val('salary_min')) ?>"></div>
    <div class="field"><label>Salary to</label><input type="number" step="0.01" min="0" name="salary_max" value="<?= h($val('salary_max')) ?>"></div>
    <div class="field"><label>Application deadline</label><input type="date" name="deadline" value="<?= h($val('deadline')) ?>"></div>
    <div class="field"><label>Status</label><select name="status"><?= options(VACANCY_STATUSES, $val('status', 'draft')) ?></select></div>
    <label class="check"><input type="checkbox" name="show_salary" value="1"<?= checked($val('show_salary', 0)) ?>> Show the salary on the careers page</label>
    <label class="check"><input type="checkbox" name="is_public" value="1"<?= checked($val('is_public', 1)) ?>> List on the public careers page while open</label>
  </div>
  <h3 style="margin-top:18px">Job description and qualifications</h3>
  <div class="form-grid">
    <div class="field wide"><label>Job description (duties and responsibilities)</label><textarea name="description" rows="6" placeholder="One duty per line"><?= h($val('description')) ?></textarea></div>
    <div class="field wide"><label>Qualifications</label><textarea name="qualifications" rows="5" placeholder="Education, experience, skills, licenses; one per line"><?= h($val('qualifications')) ?></textarea></div>
    <div class="field wide"><label>Documents to submit</label><textarea name="requirements" rows="3" placeholder="e.g. Resume, transcript of records, certificate of employment"><?= h($val('requirements')) ?></textarea></div>
  </div>
  <div class="form-actions"><button class="btn btn-primary">Save vacancy</button> <a class="btn" href="<?= h($v ? url('vacancy_view', ['id' => $id]) : url('job_vacancies')) ?>">Cancel</a>
    <?php if ($v && can('job_vacancies.delete')): ?><button class="btn btn-danger-outline" name="_action" value="delete" formnovalidate data-confirm="Delete vacancy <?= h($v['vacancy_no']) ?>? Only a vacancy without applications can be deleted.">Delete</button><?php endif; ?></div>
</form>
<?php page_footer();
