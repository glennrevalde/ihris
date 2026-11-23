<?php
/**
 * v38: Interview Schedule: the interviews of every application (upcoming first), with the panel and how many have
 * evaluated; filters by date range, status and interviewer.
 */
$f = ['from' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)get('from')) ? (string)get('from') : today(),
    'to' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)get('to')) ? (string)get('to') : add_days(today(), 30),
    'status' => (string)get('status', 'scheduled'), 'user_id' => (int)get('user_id', 0) ?: null, 'q' => trim((string)get('q', ''))];
$where = ['i.scheduled_at BETWEEN ? AND ?'];
$params = [$f['from'] . ' 00:00:00', $f['to'] . ' 23:59:59'];
if (isset(INTERVIEW_STATUSES[$f['status']])) {
    $where[] = 'i.status = ?';
    $params[] = $f['status'];
}
if ($f['user_id']) {
    $where[] = 'EXISTS (SELECT 1 FROM interview_panel pn WHERE pn.interview_id = i.id AND pn.user_id = ?)';
    $params[] = $f['user_id'];
}
if ($f['q'] !== '') {
    $where[] = search_words_sql(['p.last_name', 'p.first_name', 'v.title', 'a.application_no'], $f['q'], $params);
}
$list = rows("SELECT i.*, a.application_no, a.stage, p.last_name, p.first_name, p.middle_name, p.suffix, v.title,
                     (SELECT GROUP_CONCAT(u.full_name ORDER BY u.full_name SEPARATOR ', ') FROM interview_panel pn JOIN users u ON u.id = pn.user_id WHERE pn.interview_id = i.id) AS panel,
                     (SELECT COUNT(*) FROM interview_panel pn WHERE pn.interview_id = i.id) AS n_panel,
                     (SELECT COUNT(*) FROM interview_panel pn WHERE pn.interview_id = i.id AND pn.evaluated_at IS NOT NULL) AS n_eval
              FROM interviews i JOIN job_applications a ON a.id = i.application_id JOIN applicants p ON p.id = a.applicant_id JOIN job_vacancies v ON v.id = a.vacancy_id
              WHERE " . implode(' AND ', $where) . ' ORDER BY i.scheduled_at LIMIT 500', $params);
page_header('Interview Schedule', ['subtitle' => 'Interviews of the applicants, with their panel. Interviewers evaluate in My Workspace, My Interviews.',
    'actions' => '<a class="btn" href="' . h(url('applications')) . '">Applications</a>']);
$day = null;
?>
<form class="card filters" method="get"><input type="hidden" name="p" value="interviews">
  <label>From<input type="date" name="from" value="<?= h($f['from']) ?>"></label>
  <label>To<input type="date" name="to" value="<?= h($f['to']) ?>"></label>
  <label>Status<select name="status"><?= options(INTERVIEW_STATUSES, isset(INTERVIEW_STATUSES[$f['status']]) ? $f['status'] : null, 'All') ?></select></label>
  <label>Interviewer<select name="user_id" data-combo><?= options(rec_interviewer_options(), $f['user_id'], 'Everyone') ?></select></label>
  <label class="grow">Find<input type="search" name="q" value="<?= h($f['q']) ?>" placeholder="Applicant, vacancy or application no." autocomplete="off"></label>
  <button class="btn btn-primary">Apply</button>
</form>
<div class="card"><div class="table-wrap"><table class="table">
  <thead><tr><th>When</th><th>Applicant</th><th>Round</th><th>Panel</th><th>Status</th><th class="actions"></th></tr></thead><tbody>
  <?php if (!$list) echo empty_row(6, 'No interview in this period.'); foreach ($list as $i):
      $d = substr($i['scheduled_at'], 0, 10);
      if ($d !== $day): $day = $d; ?><tr class="rec-day"><td colspan="6"><?= h(fmt_date($d, 'l, F d, Y')) ?><?= $d === today() ? ' (today)' : '' ?></td></tr><?php endif; ?>
    <tr><td class="nowrap"><?= h(date('h:i A', strtotime($i['scheduled_at']))) ?><small class="d-block muted"><?= (int)$i['duration_min'] ?> min., <?= h(INTERVIEW_MODES[$i['mode']]) ?></small></td>
      <td><strong><?= h(full_name($i)) ?></strong><small class="d-block muted"><?= h($i['title']) ?>, <?= h($i['application_no']) ?></small></td>
      <td><?= h($i['round_name']) ?><?php if ($i['location']): ?><small class="d-block muted"><?= h($i['location']) ?></small><?php endif; ?></td>
      <td class="small"><?= h((string)$i['panel']) ?><span class="d-block muted"><?= (int)$i['n_eval'] ?> of <?= (int)$i['n_panel'] ?> evaluated</span></td>
      <td><?= badge(['scheduled' => 'pending', 'completed' => 'approved', 'cancelled' => 'skipped', 'no_show' => 'rejected'][$i['status']], INTERVIEW_STATUSES[$i['status']]) ?></td>
      <td class="actions"><a class="btn btn-sm" href="<?= h(url('application_view', ['id' => $i['application_id']])) ?>">Open</a></td></tr>
  <?php endforeach; ?></tbody></table></div></div>
<?php page_footer();
