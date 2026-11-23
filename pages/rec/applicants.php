<?php
/**
 * v38: Applicants: every person who applied (careers page) or was encoded by HR, searched as you type and filtered
 * by vacancy, stage, education, experience and source; CSV export.
 */
$f = ['q' => trim((string)get('q', '')), 'vacancy_id' => (int)get('vacancy_id', 0) ?: null, 'stage' => (string)get('stage', ''),
    'edu' => (string)get('edu', ''), 'exp' => get('exp', '') === '' ? null : (float)get('exp'), 'source' => (string)get('source', '')];
$where = ['1=1'];
$params = [];
if ($f['q'] !== '') {
    $where[] = search_words_sql(['p.last_name', 'p.first_name', 'p.applicant_no', 'p.email', 'p.phone', 'p.skills', 'p.school', 'p.course', 'p.current_position'], $f['q'], $params);
}
if ($f['vacancy_id']) {
    $where[] = 'EXISTS (SELECT 1 FROM job_applications a WHERE a.applicant_id = p.id AND a.vacancy_id = ?)';
    $params[] = $f['vacancy_id'];
}
if ($f['stage'] !== '' && isset(REC_STAGES[$f['stage']])) {
    $where[] = 'EXISTS (SELECT 1 FROM job_applications a WHERE a.applicant_id = p.id AND a.stage = ?' . ($f['vacancy_id'] ? ' AND a.vacancy_id = ' . (int)$f['vacancy_id'] : '') . ')';
    $params[] = $f['stage'];
}
if ($f['edu'] !== '' && isset(EDUCATION_LEVELS[$f['edu']])) {
    $where[] = 'p.education_level = ?';
    $params[] = $f['edu'];
}
if ($f['exp'] !== null) {
    $where[] = 'p.years_experience >= ?';
    $params[] = $f['exp'];
}
if ($f['source'] !== '' && isset(REC_SOURCES[$f['source']])) {
    $where[] = 'p.source = ?';
    $params[] = $f['source'];
}
$list = rows("SELECT p.*, (SELECT COUNT(*) FROM job_applications a WHERE a.applicant_id = p.id) AS apps,
                     (SELECT CONCAT(a.stage, '|', v.title, '|', a.id) FROM job_applications a JOIN job_vacancies v ON v.id = a.vacancy_id WHERE a.applicant_id = p.id ORDER BY a.applied_at DESC, a.id DESC LIMIT 1) AS latest,
                     (SELECT COUNT(*) FROM applicant_documents d WHERE d.applicant_id = p.id) AS docs
              FROM applicants p WHERE " . implode(' AND ', $where) . ' ORDER BY p.created_at DESC, p.id DESC LIMIT 1000', $params);
if (get('export')) {
    audit('rec', 'export_applicants', 'applicants', null, ['count' => count($list)]);
    csv_download('applicants_' . date('Ymd') . '.csv', ['Applicant No.', 'Last Name', 'First Name', 'Middle Name', 'E-mail', 'Phone', 'Address', 'Education', 'School', 'Course',
        'Years of experience', 'Current employer', 'Skills', 'Expected salary', 'Source', 'Applications', 'Latest application', 'Stage', 'Registered'],
        array_map(function ($p) {
            [$st, $vt] = array_pad(explode('|', (string)$p['latest']), 2, '');
            return [$p['applicant_no'], $p['last_name'], $p['first_name'], $p['middle_name'], $p['email'], $p['phone'], $p['address'], EDUCATION_LEVELS[$p['education_level']] ?? '',
                $p['school'], $p['course'], $p['years_experience'], $p['current_employer'], $p['skills'], $p['expected_salary'], REC_SOURCES[$p['source']] ?? '', $p['apps'], $vt,
                REC_STAGES[$st] ?? '', substr((string)$p['created_at'], 0, 10)];
        }, $list));
}
$actions = (can('applicants.export') ? '<a class="btn" href="' . h(url('applicants', array_filter($f, fn($x) => $x !== null && $x !== '') + ['export' => 1])) . '">Export CSV</a> ' : '')
    . (can('applicants.create') ? '<a class="btn btn-primary" href="' . h(url('applicant_edit')) . '">+ New applicant</a>' : '');
page_header('Applicants', ['subtitle' => 'Profiles, contact information, resumes and the application history of every applicant.', 'actions' => $actions]);
?>
<form class="card filters" method="get"><input type="hidden" name="p" value="applicants">
  <label class="grow">Find<input type="search" name="q" value="<?= h($f['q']) ?>" placeholder="Name, applicant no., e-mail, phone, skills, school or course" autocomplete="off"></label>
  <label>Vacancy<select name="vacancy_id" data-combo><?= options(rec_vacancy_options(), $f['vacancy_id'], 'All vacancies') ?></select></label>
  <label>Stage<select name="stage"><?= options(REC_STAGES, $f['stage'] ?: null, 'Any stage') ?></select></label>
  <label>Education<select name="edu"><?= options(EDUCATION_LEVELS, $f['edu'] ?: null, 'Any') ?></select></label>
  <label>Experience<select name="exp"><?= options(['1' => '1 year or more', '2' => '2 years or more', '3' => '3 years or more', '5' => '5 years or more', '10' => '10 years or more'], $f['exp'] !== null ? (string)(int)$f['exp'] : null, 'Any') ?></select></label>
  <label>Source<select name="source"><?= options(REC_SOURCES, $f['source'] ?: null, 'Any') ?></select></label>
  <button class="btn btn-primary">Apply</button>
</form>
<div class="card"><div class="table-tools"><span class="muted"><?= count($list) ?> applicant(s)</span></div>
  <div class="table-wrap"><table class="table">
  <thead><tr><th>Applicant</th><th>Contact</th><th>Education / experience</th><th>Latest application</th><th class="num">Docs</th><th class="actions"></th></tr></thead>
  <tbody>
  <?php if (!$list) echo empty_row(6, 'No applicant found.'); foreach ($list as $p): [$st, $vt, $aid] = array_pad(explode('|', (string)$p['latest']), 3, ''); ?>
    <tr>
      <td><a href="<?= h(url('applicant_view', ['id' => $p['id']])) ?>"><strong><?= h(full_name($p)) ?></strong></a><small class="d-block muted"><?= h($p['applicant_no']) ?><?= $p['employee_id'] ? ', employee' : '' ?></small></td>
      <td class="small"><?= h($p['email']) ?><?php if ($p['phone']): ?><br><?= h($p['phone']) ?><?php endif; ?></td>
      <td class="small"><?= h(EDUCATION_LEVELS[$p['education_level']] ?? '') ?><?= $p['course'] ? ', ' . h($p['course']) : '' ?><?php if ($p['years_experience'] !== null): ?><br><?= h(rtrim(rtrim((string)$p['years_experience'], '0'), '.')) ?> year(s) of experience<?php endif; ?></td>
      <td class="small"><?php if ($vt !== ''): ?><a href="<?= h(url('application_view', ['id' => (int)$aid])) ?>"><?= h($vt) ?></a><br><?= rec_stage_badge($st) ?><?= (int)$p['apps'] > 1 ? ' <span class="muted">+' . ((int)$p['apps'] - 1) . ' more</span>' : '' ?><?php else: ?><span class="muted">None</span><?php endif; ?></td>
      <td class="num"><?= (int)$p['docs'] ?></td>
      <td class="actions"><a class="btn btn-sm" href="<?= h(url('applicant_view', ['id' => $p['id']])) ?>">Open</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div></div>
<?php page_footer();
