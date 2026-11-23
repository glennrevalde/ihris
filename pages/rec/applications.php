<?php
/**
 * v38: Applications Pipeline: every application with its stage, filtered by vacancy, stage, dates and name (as you
 * type); several applications can be moved to a stage at once; CSV export.
 */
$f = ['q' => trim((string)get('q', '')), 'vacancy_id' => (int)get('vacancy_id', 0) ?: null, 'stage' => (string)get('stage', 'active'),
    'from' => (string)get('from', ''), 'to' => (string)get('to', '')];
if (is_post() && post('_action') === 'stage') {
    $to = (string)post('to_stage');
    $ids = array_map('intval', (array)post('ids', []));
    $ok = 0;
    $msgs = [];
    foreach ($ids as $aid) {
        [$done, $m] = rec_set_stage($aid, $to, trim((string)post('note')) ?: null, (bool)post('notify'));
        $ok += $done ? 1 : 0;
        if (!$done) {
            $msgs[] = $m;
        }
    }
    flash($ok ? 'success' : 'error', $ok ? $ok . ' application(s) moved to ' . (REC_STAGES[$to] ?? $to) . '.' . ($msgs ? ' ' . implode(' ', array_unique($msgs)) : '') : ($msgs ? implode(' ', array_unique($msgs)) : 'Tick the applications first.'));
    redirect('applications', array_filter($f));
}
$where = ['1=1'];
$params = [];
if ($f['stage'] === 'active') {
    $where[] = "a.stage IN ('submitted','screening','shortlisted','interview','offer')";
} elseif (isset(REC_STAGES[$f['stage']])) {
    $where[] = 'a.stage = ?';
    $params[] = $f['stage'];
}
if ($f['vacancy_id']) {
    $where[] = 'a.vacancy_id = ?';
    $params[] = $f['vacancy_id'];
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['from'])) {
    $where[] = 'a.applied_at >= ?';
    $params[] = $f['from'] . ' 00:00:00';
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['to'])) {
    $where[] = 'a.applied_at <= ?';
    $params[] = $f['to'] . ' 23:59:59';
}
if ($f['q'] !== '') {
    $where[] = search_words_sql(['p.last_name', 'p.first_name', 'p.email', 'a.application_no', 'p.applicant_no', 'v.title'], $f['q'], $params);
}
$list = rows("SELECT a.*, p.last_name, p.first_name, p.middle_name, p.suffix, p.email, p.phone, p.applicant_no, p.source, v.title, v.vacancy_no,
                     (SELECT AVG(pn.rating) FROM interview_panel pn JOIN interviews i ON i.id = pn.interview_id WHERE i.application_id = a.id AND pn.rating IS NOT NULL) AS panel_avg,
                     (SELECT MIN(i.scheduled_at) FROM interviews i WHERE i.application_id = a.id AND i.status = 'scheduled' AND i.scheduled_at >= NOW()) AS next_interview
              FROM job_applications a JOIN applicants p ON p.id = a.applicant_id JOIN job_vacancies v ON v.id = a.vacancy_id
              WHERE " . implode(' AND ', $where) . ' ORDER BY a.applied_at DESC LIMIT 1000', $params);
if (get('export')) {
    audit('rec', 'export_applications', 'job_applications', null, ['count' => count($list)]);
    csv_download('applications_' . date('Ymd') . '.csv', ['Application No.', 'Applied', 'Applicant', 'E-mail', 'Phone', 'Vacancy', 'Stage', 'Since', 'Screening rating', 'Panel rating', 'Recommendation', 'Source'],
        array_map(fn($a) => [$a['application_no'], substr((string)$a['applied_at'], 0, 10), full_name($a), $a['email'], $a['phone'], $a['title'], REC_STAGES[$a['stage']],
            substr((string)$a['stage_at'], 0, 10), $a['screening_rating'], $a['panel_avg'] !== null ? round((float)$a['panel_avg'], 1) : '', REC_RECOMMEND[$a['recommendation']] ?? '',
            REC_SOURCES[$a['source']] ?? ''], $list));
}
$counts = rec_stage_counts($f['vacancy_id']);
$canEdit = can('applications.edit');
$actions = (can('applications.export') ? '<a class="btn" href="' . h(url('applications', array_filter($f) + ['export' => 1])) . '">Export CSV</a> ' : '')
    . '<a class="btn" href="' . h(url('interviews')) . '">Interview schedule</a>';
page_header('Applications Pipeline', ['subtitle' => 'Submitted, Screening, Shortlisted, Interview, Job Offer, then Hired or Rejected. Open an application to screen, interview, offer and hire.', 'actions' => $actions]);
?>
<div class="rec-stagebar">
  <a class="<?= $f['stage'] === 'active' ? 'on' : '' ?>" href="<?= h(url('applications', array_filter(['vacancy_id' => $f['vacancy_id'], 'stage' => 'active']))) ?>"><span>In process</span><strong><?= array_sum(array_intersect_key($counts, array_flip(REC_PIPELINE))) ?></strong></a>
  <?php foreach (REC_STAGES as $k => $l): ?><a class="<?= $f['stage'] === $k ? 'on' : '' ?>" href="<?= h(url('applications', array_filter(['vacancy_id' => $f['vacancy_id'], 'stage' => $k]))) ?>"><span><?= h($l) ?></span><strong><?= (int)$counts[$k] ?></strong></a><?php endforeach; ?>
</div>
<form class="card filters" method="get"><input type="hidden" name="p" value="applications"><input type="hidden" name="stage" value="<?= h($f['stage']) ?>">
  <label class="grow">Find<input type="search" name="q" value="<?= h($f['q']) ?>" placeholder="Applicant name, e-mail, application no. or vacancy" autocomplete="off"></label>
  <label>Vacancy<select name="vacancy_id" data-combo><?= options(rec_vacancy_options(), $f['vacancy_id'], 'All vacancies') ?></select></label>
  <label>Applied from<input type="date" name="from" value="<?= h($f['from']) ?>"></label>
  <label>to<input type="date" name="to" value="<?= h($f['to']) ?>"></label>
  <button class="btn btn-primary">Apply</button>
</form>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="_action" value="stage">
  <div class="card-head"><div><h2><?= count($list) ?> application(s)</h2></div>
    <?php if ($canEdit && $list): ?><div class="row-actions rec-bulk">
      <select name="to_stage" aria-label="Move to stage"><?= options(array_diff_key(REC_STAGES, ['hired' => 1]), 'screening') ?></select>
      <input name="note" placeholder="Note / reason" maxlength="255">
      <label class="check"><input type="checkbox" name="notify" value="1"> E-mail the applicants</label>
      <button class="btn btn-primary">Move selected</button></div><?php endif; ?></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><?php if ($canEdit): ?><th><input type="checkbox" data-check-all="ids[]" aria-label="Select all"></th><?php endif; ?><th>Applicant</th><th>Vacancy</th><th>Applied</th><th>Stage</th><th>Ratings</th><th class="actions"></th></tr></thead>
    <tbody>
    <?php if (!$list) echo empty_row(7, 'No application for these filters.'); foreach ($list as $a): ?>
      <tr>
        <?php if ($canEdit): ?><td><?php if ($a['stage'] !== 'hired'): ?><input type="checkbox" name="ids[]" value="<?= (int)$a['id'] ?>"><?php endif; ?></td><?php endif; ?>
        <td><a href="<?= h(url('application_view', ['id' => $a['id']])) ?>"><strong><?= h(full_name($a)) ?></strong></a><small class="d-block muted"><?= h($a['application_no']) ?>, <?= h($a['email']) ?></small></td>
        <td><?= h($a['title']) ?><small class="d-block muted"><?= h($a['vacancy_no']) ?></small></td>
        <td class="nowrap"><?= h(fmt_date($a['applied_at'])) ?></td>
        <td><?= rec_stage_badge($a['stage']) ?><small class="d-block muted">since <?= h(fmt_date($a['stage_at'])) ?></small><?php if ($a['next_interview']): ?><small class="d-block rec-next">Interview <?= h(fmt_dt($a['next_interview'], 'M d, h:i A')) ?></small><?php endif; ?></td>
        <td class="small"><?= $a['screening_rating'] ? 'Screening ' . h(rec_rating($a['screening_rating'])) : '' ?><?= $a['panel_avg'] !== null ? '<br>Panel ' . h(rec_rating(round((float)$a['panel_avg'], 1))) : '' ?><?= $a['recommendation'] ? '<br>' . h(REC_RECOMMEND[$a['recommendation']] ?? '') : '' ?></td>
        <td class="actions"><a class="btn btn-sm" href="<?= h(url('application_view', ['id' => $a['id']])) ?>">Open</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
</form>
<?php page_footer();
