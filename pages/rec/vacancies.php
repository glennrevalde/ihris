<?php
/**
 * v38: Job Vacancies. Draft > Open (shown on the careers page while the deadline is not passed) > Closed, or Filled
 * once all the slots are hired. Search as you type, filters, CSV export.
 */
$f = ['q' => trim((string)get('q', '')), 'status' => (string)get('status', ''), 'ou' => (int)get('ou', 0) ?: null, 'branch_id' => id_list(get('branch_id'))];
$where = ['1=1'];
$params = [];
if ($f['status'] !== '' && isset(VACANCY_STATUSES[$f['status']])) {
    $where[] = 'v.status = ?';
    $params[] = $f['status'];
}
if ($f['ou']) {
    $where[] = sql_in('v.org_unit_id', org_descendant_ids($f['ou']));
}
if ($f['branch_id']) {
    $where[] = sql_in('v.branch_id', $f['branch_id']);
}
if ($f['q'] !== '') {
    $where[] = search_words_sql(['v.title', 'v.vacancy_no', 'v.position', 'v.work_location', 'v.qualifications'], $f['q'], $params);
}
$list = rows("SELECT v.*, ou.name AS unit_name, b.name AS branch_name,
                     (SELECT COUNT(*) FROM job_applications a WHERE a.vacancy_id = v.id) AS apps,
                     (SELECT COUNT(*) FROM job_applications a WHERE a.vacancy_id = v.id AND a.stage IN ('submitted','screening','shortlisted','interview','offer')) AS active_apps,
                     (SELECT COUNT(*) FROM job_applications a WHERE a.vacancy_id = v.id AND a.stage = 'hired') AS hired
              FROM job_vacancies v LEFT JOIN org_units ou ON ou.id = v.org_unit_id LEFT JOIN branches b ON b.id = v.branch_id
              WHERE " . implode(' AND ', $where) . " ORDER BY FIELD(v.status, 'open', 'draft', 'closed', 'filled'), v.deadline IS NULL, v.deadline, v.id DESC", $params);

if (get('export')) {
    audit('rec', 'export_vacancies', 'job_vacancies', null, ['count' => count($list)]);
    csv_download('job_vacancies_' . date('Ymd') . '.csv', ['Vacancy No.', 'Title', 'Position', 'Department', 'Company / branch', 'Employment type', 'Slots', 'Hired', 'Applications', 'Salary', 'Deadline', 'Status'],
        array_map(fn($v) => [$v['vacancy_no'], $v['title'], $v['position'], $v['unit_name'], $v['branch_name'], EMPLOYMENT_STATUSES[$v['employment_type']] ?? $v['employment_type'],
            $v['slots'], $v['hired'], $v['apps'], rec_salary_text($v), $v['deadline'], VACANCY_STATUSES[$v['status']]], $list));
}
$counts = pairs('SELECT status, COUNT(*) FROM job_vacancies GROUP BY status');
$actions = (can('job_vacancies.export') ? '<a class="btn" href="' . h(url('job_vacancies', array_filter($f) + ['export' => 1])) . '">Export CSV</a> ' : '')
    . '<a class="btn" target="_blank" href="' . h(rec_careers_url()) . '" rel="noopener">Careers page</a> '
    . (can('job_vacancies.create') ? '<a class="btn btn-primary" href="' . h(url('vacancy_edit')) . '">+ New vacancy</a>' : '');
page_header('Job Vacancies', ['subtitle' => 'Positions to fill, with the job description, qualifications, slots and the application deadline. Open vacancies are shown on the careers page.', 'actions' => $actions]);
?>
<div class="stats"><?php foreach (VACANCY_STATUSES as $k => $l): ?><?= stat_card($l, (string)(int)($counts[$k] ?? 0)) ?><?php endforeach; ?></div>
<form class="card filters" method="get"><input type="hidden" name="p" value="job_vacancies">
  <label class="grow">Find<input type="search" name="q" value="<?= h($f['q']) ?>" placeholder="Title, vacancy no., position, location or qualification" autocomplete="off"></label>
  <label>Status<select name="status"><?= options(VACANCY_STATUSES, $f['status'] ?: null, 'All') ?></select></label>
  <label>Department<select name="ou"><?= options(org_unit_options(), $f['ou'], 'All departments') ?></select></label>
  <?= multi_pick('branch_id', 'Company / branch', branch_options(), $f['branch_id'], 'All companies') ?>
  <button class="btn btn-primary">Apply</button>
</form>
<div class="card"><div class="table-wrap"><table class="table">
  <thead><tr><th>Vacancy</th><th>Department / company</th><th>Type</th><th class="num">Slots</th><th class="num">Applications</th><th>Deadline</th><th>Status</th><th class="actions"></th></tr></thead>
  <tbody>
  <?php if (!$list) echo empty_row(8, 'No vacancy yet. Create the first one with + New vacancy.'); foreach ($list as $v):
      $late = $v['status'] === 'open' && $v['deadline'] && $v['deadline'] < today(); ?>
    <tr>
      <td><a href="<?= h(url('vacancy_view', ['id' => $v['id']])) ?>"><strong><?= h($v['title']) ?></strong></a><small class="d-block muted"><?= h($v['vacancy_no']) ?><?= $v['position'] && $v['position'] !== $v['title'] ? ', ' . h($v['position']) : '' ?></small></td>
      <td><?= h((string)$v['unit_name']) ?><small class="d-block muted"><?= h((string)$v['branch_name']) ?></small></td>
      <td class="small"><?= h(EMPLOYMENT_STATUSES[$v['employment_type']] ?? $v['employment_type']) ?></td>
      <td class="num"><?= (int)$v['hired'] ?> / <?= (int)$v['slots'] ?><small class="d-block muted">hired</small></td>
      <td class="num"><?= (int)$v['apps'] ?><?php if ($v['active_apps']): ?><small class="d-block muted"><?= (int)$v['active_apps'] ?> in process</small><?php endif; ?></td>
      <td class="nowrap"><?= $v['deadline'] ? h(fmt_date($v['deadline'])) : '<span class="muted">None</span>' ?><?php if ($late): ?><small class="d-block text-warn">Deadline passed</small><?php endif; ?></td>
      <td><?= rec_vacancy_badge($v['status']) ?><?php if ($v['status'] === 'open' && !$v['is_public']): ?><small class="d-block muted">Internal only</small><?php endif; ?></td>
      <td class="actions nowrap"><a class="btn btn-sm" href="<?= h(url('vacancy_view', ['id' => $v['id']])) ?>">Open</a><?php if (can('job_vacancies.edit')): ?> <a class="btn btn-sm" href="<?= h(url('vacancy_edit', ['id' => $v['id']])) ?>">Edit</a><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div></div>
<?php page_footer();
