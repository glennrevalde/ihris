<?php
/**
 * v38: one vacancy: its details, the pipeline of its applications by stage, and a quick change of its status.
 */
$id = (int)get('id', 0);
$v = rec_vacancy($id);
if (!$v) {
    throw new RuntimeException('Vacancy not found.');
}
if (is_post() && post('_action') === 'status') {
    $to = (string)post('status');
    if (isset(VACANCY_STATUSES[$to]) && $to !== $v['status']) {
        if ($to === 'open' && !$v['description']) {
            flash('error', 'Write the job description before opening the vacancy.');
        } elseif ($to === 'open' && $v['deadline'] && $v['deadline'] < today()) {
            flash('error', 'The deadline has passed: edit the vacancy and move the deadline first.');
        } else {
            update('job_vacancies', ['status' => $to, 'updated_at' => now()] + ($to === 'open' ? ['opened_at' => now(), 'closed_at' => null] : (in_array($to, ['closed', 'filled'], true) ? ['closed_at' => now()] : [])), 'id = ?', [$id]);
            audit('rec', 'vacancy_status', 'job_vacancies', $id, ['from' => $v['status'], 'to' => $to]);
            flash('success', 'Vacancy ' . $v['vacancy_no'] . ' is now ' . VACANCY_STATUSES[$to] . '.');
        }
    }
    redirect('vacancy_view', ['id' => $id]);
}
$apps = rows('SELECT a.*, p.last_name, p.first_name, p.middle_name, p.suffix, p.email, p.phone, p.years_experience, p.education_level,
                     (SELECT MIN(i.scheduled_at) FROM interviews i WHERE i.application_id = a.id AND i.status = \'scheduled\' AND i.scheduled_at >= NOW()) AS next_interview
              FROM job_applications a JOIN applicants p ON p.id = a.applicant_id WHERE a.vacancy_id = ? ORDER BY a.applied_at DESC', [$id]);
$by = [];
foreach ($apps as $a) {
    $by[$a['stage']][] = $a;
}
$counts = rec_stage_counts($id);
$canEdit = can('job_vacancies.edit');
$actions = '<a class="btn" href="' . h(url('applications', ['vacancy_id' => $id])) . '">Applications list</a> '
    . (can('applicants.create') ? '<a class="btn" href="' . h(url('applicant_edit', ['vacancy_id' => $id])) . '">+ Add applicant</a> ' : '')
    . ($canEdit ? '<a class="btn btn-primary" href="' . h(url('vacancy_edit', ['id' => $id])) . '">Edit vacancy</a>' : '');
page_header($v['title'], ['back' => url('job_vacancies'), 'actions' => $actions,
    'subtitle' => h($v['vacancy_no'] . ($v['unit_name'] ? ', ' . $v['unit_name'] : '') . ($v['branch_name'] ? ', ' . $v['branch_name'] : ''))]);
$late = $v['status'] === 'open' && $v['deadline'] && $v['deadline'] < today();
?>
<div class="rec-split">
  <div class="card">
    <div class="card-head"><h2>Details</h2>
      <?php if ($canEdit): ?><form method="post" class="inline rec-status-form"><?= csrf_field() ?><input type="hidden" name="_action" value="status">
        <label class="sr-only" for="vstat">Status</label><select id="vstat" name="status" data-autosubmit><?= options(VACANCY_STATUSES, $v['status']) ?></select></form><?php else: ?><?= rec_vacancy_badge($v['status']) ?><?php endif; ?></div>
    <?php if ($late): ?><div class="alert alert-warning"><span>The deadline has passed: the vacancy is no longer on the careers page. Close it, or move the deadline.</span></div><?php endif; ?>
    <dl class="kv">
      <dt>Position</dt><dd><?= h($v['position'] ?: ($v['job_name'] ?: '')) ?: '<span class="muted">Not set</span>' ?></dd>
      <dt>Department</dt><dd><?= h($v['org_unit_id'] ? org_path((int)$v['org_unit_id']) : '') ?: '<span class="muted">Not set</span>' ?></dd>
      <dt>Company / branch</dt><dd><?= h((string)$v['branch_name']) ?: '<span class="muted">Not set</span>' ?></dd>
      <dt>Employment type</dt><dd><?= h(EMPLOYMENT_STATUSES[$v['employment_type']] ?? $v['employment_type']) ?></dd>
      <dt>Slots</dt><dd><?= (int)$v['slots'] ?> (<?= (int)$v['hired'] ?> hired)</dd>
      <dt>Salary</dt><dd><?= h(rec_salary_text($v)) ?: '<span class="muted">Not set</span>' ?><?= $v['show_salary'] ? '' : ' <small class="muted">(not shown publicly)</small>' ?></dd>
      <dt>Work location</dt><dd><?= h((string)$v['work_location']) ?: '<span class="muted">Not set</span>' ?></dd>
      <dt>Deadline</dt><dd><?= $v['deadline'] ? h(fmt_date($v['deadline'], 'l, M d, Y')) : '<span class="muted">None</span>' ?></dd>
      <dt>Careers page</dt><dd><?= $v['is_public'] ? ($v['status'] === 'open' && !$late ? '<a target="_blank" href="' . h(rec_careers_url(['v' => $id])) . '">Listed (open the page)</a>' : 'Listed while open') : 'Internal only' ?></dd>
    </dl>
    <?php foreach (['description' => 'Job description', 'qualifications' => 'Qualifications', 'requirements' => 'Documents to submit'] as $k => $l): if (!$v[$k]) continue; ?>
      <h3 style="margin-top:16px"><?= h($l) ?></h3><div class="rec-text"><?= nl2br(h($v[$k])) ?></div>
    <?php endforeach; ?>
  </div>
  <div class="card">
    <h2>Pipeline</h2>
    <div class="rec-funnel">
      <?php $max = max(1, max($counts)); foreach (REC_STAGES as $k => $l): ?>
        <a class="rec-funnel-row" href="<?= h(url('applications', ['vacancy_id' => $id, 'stage' => $k])) ?>"><span><?= h($l) ?></span><span class="rec-bar"><i style="width:<?= round($counts[$k] * 100 / $max) ?>%"></i></span><strong><?= (int)$counts[$k] ?></strong></a>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<div class="rec-board">
  <?php foreach (REC_PIPELINE as $st): $items = $by[$st] ?? []; ?>
  <section class="rec-col">
    <header><strong><?= h(REC_STAGES[$st]) ?></strong><span class="muted"><?= count($items) ?></span></header>
    <?php if (!$items): ?><p class="muted small rec-empty">None</p><?php endif; ?>
    <?php foreach ($items as $a): ?>
      <a class="rec-card" href="<?= h(url('application_view', ['id' => $a['id']])) ?>">
        <strong><?= h(full_name($a)) ?></strong>
        <span class="muted small">Applied <?= h(fmt_date($a['applied_at'])) ?><?= $a['years_experience'] !== null ? ', ' . h(rtrim(rtrim((string)$a['years_experience'], '0'), '.')) . ' yr exp.' : '' ?></span>
        <?php if ($a['screening_rating']): ?><span class="small">Screening <?= h(rec_rating($a['screening_rating'])) ?></span><?php endif; ?>
        <?php if ($a['next_interview']): ?><span class="small rec-next">Interview <?= h(fmt_dt($a['next_interview'], 'M d, h:i A')) ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </section>
  <?php endforeach; ?>
</div>
<?php $closed = array_merge($by['hired'] ?? [], $by['rejected'] ?? [], $by['withdrawn'] ?? []); if ($closed): ?>
<div class="card"><h2>Hired, rejected and withdrawn</h2><div class="table-wrap"><table class="table compact">
  <thead><tr><th>Applicant</th><th>Application</th><th>Stage</th><th>Since</th></tr></thead><tbody>
  <?php foreach ($closed as $a): ?><tr><td><a href="<?= h(url('application_view', ['id' => $a['id']])) ?>"><?= h(full_name($a)) ?></a></td><td class="mono small"><?= h($a['application_no']) ?></td><td><?= rec_stage_badge($a['stage']) ?></td><td class="small"><?= h(fmt_date($a['stage_at'])) ?></td></tr><?php endforeach; ?>
  </tbody></table></div></div>
<?php endif; ?>
<?php page_footer();
