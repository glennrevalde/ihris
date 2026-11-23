<?php
/**
 * v38: Job Offers: every offer with its position, salary, start date and answer (sent, accepted, declined); CSV export.
 */
$f = ['status' => (string)get('status', ''), 'q' => trim((string)get('q', ''))];
$where = ['1=1'];
$params = [];
if (isset(OFFER_STATUSES[$f['status']])) {
    $where[] = 'o.status = ?';
    $params[] = $f['status'];
}
if ($f['q'] !== '') {
    $where[] = search_words_sql(['p.last_name', 'p.first_name', 'o.offer_no', 'o.position', 'v.title'], $f['q'], $params);
}
$list = rows("SELECT o.*, a.application_no, a.stage, a.hired_employee_id, p.last_name, p.first_name, p.middle_name, p.suffix, v.title, ou.name AS unit_name, b.name AS branch_name
              FROM job_offers o JOIN job_applications a ON a.id = o.application_id JOIN applicants p ON p.id = a.applicant_id JOIN job_vacancies v ON v.id = a.vacancy_id
              LEFT JOIN org_units ou ON ou.id = o.org_unit_id LEFT JOIN branches b ON b.id = o.branch_id
              WHERE " . implode(' AND ', $where) . " ORDER BY FIELD(o.status, 'sent', 'draft', 'accepted', 'declined', 'withdrawn'), o.id DESC LIMIT 1000", $params);
$seeSalary = function_exists('salary_can') ? salary_can('view') : true;
if (get('export')) {
    audit('rec', 'export_offers', 'job_offers', null, ['count' => count($list)]);
    csv_download('job_offers_' . date('Ymd') . '.csv', ['Offer No.', 'Applicant', 'Position', 'Department', 'Company / branch', 'Employment type', 'Rate', 'Salary', 'Start date', 'Status', 'Sent', 'Answered', 'Note'],
        array_map(fn($o) => [$o['offer_no'], full_name($o), $o['position'], $o['unit_name'], $o['branch_name'], EMPLOYMENT_STATUSES[$o['employment_type']] ?? $o['employment_type'], $o['rate_type'],
            $seeSalary ? $o['salary'] : 'Hidden', $o['start_date'], OFFER_STATUSES[$o['status']], substr((string)$o['sent_at'], 0, 10), substr((string)$o['responded_at'], 0, 10), $o['response_note']], $list));
}
$counts = pairs('SELECT status, COUNT(*) FROM job_offers GROUP BY status');
page_header('Job Offers', ['subtitle' => 'Offers prepared for the applicants and their answer. An accepted offer is the basis of the hiring.',
    'actions' => can('job_offers.export') ? '<a class="btn" href="' . h(url('job_offers', array_filter($f) + ['export' => 1])) . '">Export CSV</a>' : '']);
?>
<div class="stats"><?php foreach (OFFER_STATUSES as $k => $l): ?><?= stat_card($l, (string)(int)($counts[$k] ?? 0)) ?><?php endforeach; ?></div>
<form class="card filters" method="get"><input type="hidden" name="p" value="job_offers">
  <label>Status<select name="status"><?= options(OFFER_STATUSES, $f['status'] ?: null, 'All') ?></select></label>
  <label class="grow">Find<input type="search" name="q" value="<?= h($f['q']) ?>" placeholder="Applicant, offer no. or position" autocomplete="off"></label>
  <button class="btn btn-primary">Apply</button>
</form>
<div class="card"><div class="table-wrap"><table class="table">
  <thead><tr><th>Offer</th><th>Applicant</th><th>Position</th><th class="num">Salary</th><th>Start</th><th>Status</th><th class="actions"></th></tr></thead><tbody>
  <?php if (!$list) echo empty_row(7, 'No job offer yet.'); foreach ($list as $o): ?>
    <tr><td class="mono small"><?= h($o['offer_no']) ?></td>
      <td><a href="<?= h(url('application_view', ['id' => $o['application_id']])) ?>"><?= h(full_name($o)) ?></a><small class="d-block muted"><?= h($o['title']) ?></small></td>
      <td><?= h($o['position']) ?><small class="d-block muted"><?= h(trim($o['unit_name'] . ', ' . $o['branch_name'], ', ')) ?></small></td>
      <td class="num"><?= $seeSalary ? h(money($o['salary'])) . '<small class="d-block muted">' . ($o['rate_type'] === 'daily' ? 'a day' : 'a month') . '</small>' : '<span class="muted">Hidden</span>' ?></td>
      <td class="nowrap"><?= h(fmt_date($o['start_date'])) ?></td>
      <td><?= rec_offer_badge($o['status']) ?><?= $o['hired_employee_id'] ? '<small class="d-block muted">Hired</small>' : '' ?></td>
      <td class="actions nowrap"><?php if (can('job_offers.print')): ?><a class="btn btn-sm" target="_blank" href="<?= h(url('offer_print', ['id' => $o['id']])) ?>">Letter</a><?php endif; ?> <a class="btn btn-sm" href="<?= h(url('application_view', ['id' => $o['application_id']])) ?>">Open</a></td></tr>
  <?php endforeach; ?></tbody></table></div></div>
<?php page_footer();
