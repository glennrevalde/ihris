<?php
/**
 * v38: Recruitment Dashboard: the open vacancies and slots, the applications in the pipeline by stage, interviews
 * of the coming days, offers waiting for an answer, recent hires and onboarding, manpower by department, and the
 * settings of the careers page.
 */
$cfg = rows("SELECT * FROM settings WHERE grp = 'recruitment' AND label IS NOT NULL ORDER BY sort_order");
$canCfg = can('recruitment.configure');
if (is_post() && post('_action') === 'settings' && $canCfg) {
    $hr = trim((string)post('recruitment_notify_email', ''));
    if ($hr !== '' && !filter_var($hr, FILTER_VALIDATE_EMAIL)) {
        flash('error', 'The notification e-mail is not a valid address.');
        redirect('recruitment');
    }
    $n = settings_save($cfg, 'rec');
    flash('success', $n ? 'Recruitment settings saved.' : 'No change.');
    redirect('recruitment');
}
$fig = rec_dashboard_figures();
$counts = rec_stage_counts();
$upcoming = rows("SELECT i.*, a.id AS app_id, a.application_no, p.last_name, p.first_name, p.middle_name, p.suffix, v.title AS vacancy_title
                  FROM interviews i JOIN job_applications a ON a.id = i.application_id JOIN applicants p ON p.id = a.applicant_id JOIN job_vacancies v ON v.id = a.vacancy_id
                  WHERE i.status = 'scheduled' AND i.scheduled_at >= ? ORDER BY i.scheduled_at LIMIT 8", [today() . ' 00:00:00']);
$recent = rows('SELECT a.*, p.last_name, p.first_name, p.middle_name, p.suffix, v.title AS vacancy_title FROM job_applications a
                JOIN applicants p ON p.id = a.applicant_id JOIN job_vacancies v ON v.id = a.vacancy_id ORDER BY a.applied_at DESC LIMIT 8');
$vacs = rows("SELECT v.*, ou.name AS unit_name,
                     (SELECT COUNT(*) FROM job_applications a WHERE a.vacancy_id = v.id) AS apps,
                     (SELECT COUNT(*) FROM job_applications a WHERE a.vacancy_id = v.id AND a.stage IN ('submitted','screening')) AS fresh,
                     (SELECT COUNT(*) FROM job_applications a WHERE a.vacancy_id = v.id AND a.stage = 'hired') AS hired
              FROM job_vacancies v LEFT JOIN org_units ou ON ou.id = v.org_unit_id WHERE v.status = 'open' ORDER BY v.deadline IS NULL, v.deadline, v.title LIMIT 12");
$offers = rows("SELECT o.*, a.id AS app_id, p.last_name, p.first_name, p.middle_name, p.suffix FROM job_offers o JOIN job_applications a ON a.id = o.application_id
                JOIN applicants p ON p.id = a.applicant_id WHERE o.status = 'sent' ORDER BY o.respond_by IS NULL, o.respond_by LIMIT 6");
$onb = rows("SELECT e.id, e.employee_no, e.last_name, e.first_name, e.middle_name, e.suffix, e.date_hired, COUNT(*) total, SUM(t.status <> 'pending') done,
                    SUM(t.status = 'pending' AND t.due_date < CURDATE()) overdue
             FROM onboarding_tasks t JOIN employees e ON e.id = t.employee_id GROUP BY e.id HAVING SUM(t.status = 'pending') > 0 ORDER BY overdue DESC, e.date_hired DESC LIMIT 6");
$manpower = rows("SELECT ou.id, ou.name,
                         (SELECT COUNT(*) FROM employees e WHERE e.org_unit_id = ou.id AND e.status = 'active') AS headcount,
                         (SELECT COALESCE(SUM(v.slots), 0) FROM job_vacancies v WHERE v.org_unit_id = ou.id AND v.status = 'open') AS open_slots,
                         (SELECT COUNT(*) FROM job_applications a JOIN job_vacancies v ON v.id = a.vacancy_id WHERE v.org_unit_id = ou.id AND a.stage = 'hired' AND a.hired_at >= ?) AS hired_year
                  FROM org_units ou WHERE ou.is_active = 1 HAVING headcount > 0 OR open_slots > 0 ORDER BY open_slots DESC, ou.name LIMIT 15", [date('Y-01-01') . ' 00:00:00']);
$pipeTotal = array_sum(array_intersect_key($counts, array_flip(REC_PIPELINE)));
$careersUrl = rec_careers_url();
page_header('Recruitment Dashboard', ['subtitle' => 'Vacancies, the applications pipeline, interviews, offers and the onboarding of new hires.',
    'actions' => '<a class="btn" target="_blank" rel="noopener" href="' . h($careersUrl) . '">Open the careers page</a>'
        . (can('job_vacancies.create') ? ' <a class="btn btn-primary" href="' . h(url('vacancy_edit')) . '">+ New vacancy</a>' : '')]);
?>
<div class="stats">
  <?= stat_card('Open vacancies', (string)$fig['open_vacancies'], $fig['open_slots'] . ' slot(s) to fill') ?>
  <?= stat_card('New applications', (string)$fig['new_week'], 'in the last 7 days; ' . $fig['to_screen'] . ' to screen', $fig['to_screen'] ? 'warn' : '') ?>
  <?= stat_card('Interviews', (string)$fig['interviews_week'], 'in the next 7 days') ?>
  <?= stat_card('Offers out', (string)$fig['offers_out'], 'waiting for an answer') ?>
  <?= stat_card('Hired this month', (string)$fig['hired_month'], $fig['avg_days_to_hire'] !== null ? $fig['avg_days_to_hire'] . ' days to hire on average' : '') ?>
  <?= stat_card('Onboarding', (string)$fig['onboarding_open'], $fig['onboarding_overdue'] . ' overdue task(s)', $fig['onboarding_overdue'] ? 'warn' : '') ?>
</div>

<div class="rec-split">
  <div class="card">
    <div class="card-head"><h2>Pipeline</h2><a class="btn btn-sm" href="<?= h(url('applications')) ?>">All applications</a></div>
    <div class="rec-funnel">
      <?php $max = max(1, max($counts)); foreach (REC_STAGES as $k => $l): ?>
        <a class="rec-funnel-row" href="<?= h(url('applications', ['stage' => $k])) ?>"><span><?= h($l) ?></span><span class="rec-bar"><i style="width:<?= round($counts[$k] * 100 / $max) ?>%"></i></span><strong><?= (int)$counts[$k] ?></strong></a>
      <?php endforeach; ?>
    </div>
    <p class="muted small" style="margin:10px 0 0"><?= $pipeTotal ?> active application(s) in the pipeline.</p>
  </div>
  <div class="card">
    <div class="card-head"><h2>Upcoming interviews</h2><a class="btn btn-sm" href="<?= h(url('interviews')) ?>">Schedule</a></div>
    <?php if (!$upcoming): ?><p class="muted rec-empty">No interview scheduled.</p><?php endif; ?>
    <ul class="rec-list">
    <?php foreach ($upcoming as $i): ?>
      <li><a href="<?= h(url('application_view', ['id' => $i['app_id']])) ?>#interviews"><span class="rec-when"><?= h(fmt_dt($i['scheduled_at'], 'M d')) ?><small><?= h(fmt_dt($i['scheduled_at'], 'h:i A')) ?></small></span>
        <span><strong><?= h(full_name($i)) ?></strong><small class="d-block muted"><?= h($i['vacancy_title']) ?>, <?= h($i['round_name']) ?>, <?= h(INTERVIEW_MODES[$i['mode']] ?? $i['mode']) ?></small></span></a></li>
    <?php endforeach; ?>
    </ul>
  </div>
</div>

<div class="card">
  <div class="card-head"><h2>Open vacancies</h2><a class="btn btn-sm" href="<?= h(url('job_vacancies')) ?>">All vacancies</a></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Vacancy</th><th>Department</th><th class="num">Slots</th><th class="num">Applications</th><th class="num">To screen</th><th class="num">Hired</th><th>Deadline</th></tr></thead><tbody>
    <?php if (!$vacs) echo empty_row(7, 'No open vacancy.'); foreach ($vacs as $v): $late = $v['deadline'] && $v['deadline'] < today(); ?>
      <tr><td><a href="<?= h(url('vacancy_view', ['id' => $v['id']])) ?>"><?= h($v['title']) ?></a><small class="d-block muted mono"><?= h($v['vacancy_no']) ?></small></td>
        <td><?= h((string)$v['unit_name']) ?></td><td class="num"><?= (int)$v['slots'] ?></td><td class="num"><?= (int)$v['apps'] ?></td>
        <td class="num<?= $v['fresh'] ? ' text-warn' : '' ?>"><?= (int)$v['fresh'] ?></td><td class="num"><?= (int)$v['hired'] ?></td>
        <td class="nowrap<?= $late ? ' text-bad' : '' ?>"><?= $v['deadline'] ? h(fmt_date($v['deadline'])) . ($late ? '<small class="d-block">passed</small>' : '') : '<span class="muted">None</span>' ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
</div>

<div class="rec-split">
  <div class="card">
    <div class="card-head"><h2>Recent applications</h2></div>
    <?php if (!$recent): ?><p class="muted rec-empty">No application yet.</p><?php endif; ?>
    <ul class="rec-list">
    <?php foreach ($recent as $a): ?>
      <li><a href="<?= h(url('application_view', ['id' => $a['id']])) ?>"><span><strong><?= h(full_name($a)) ?></strong><small class="d-block muted"><?= h($a['vacancy_title']) ?>, <?= h(fmt_date($a['applied_at'])) ?></small></span><span class="rec-list-end"><?= rec_stage_badge($a['stage']) ?></span></a></li>
    <?php endforeach; ?>
    </ul>
  </div>
  <div class="card">
    <div class="card-head"><h2>Offers waiting for an answer</h2><a class="btn btn-sm" href="<?= h(url('job_offers')) ?>">All offers</a></div>
    <?php if (!$offers): ?><p class="muted rec-empty">No offer out.</p><?php endif; ?>
    <ul class="rec-list">
    <?php foreach ($offers as $o): $late = $o['respond_by'] && $o['respond_by'] < today(); ?>
      <li><a href="<?= h(url('application_view', ['id' => $o['app_id']])) ?>#offer"><span><strong><?= h(full_name($o)) ?></strong><small class="d-block muted"><?= h($o['position']) ?>, start <?= h(fmt_date($o['start_date'])) ?></small></span>
        <span class="rec-list-end small<?= $late ? ' text-bad' : '' ?>"><?= $o['respond_by'] ? 'Answer by ' . h(fmt_date($o['respond_by'])) : 'Sent ' . h(fmt_date($o['sent_at'])) ?></span></a></li>
    <?php endforeach; ?>
    </ul>
  </div>
</div>

<div class="rec-split">
  <div class="card">
    <div class="card-head"><h2>Onboarding in progress</h2><a class="btn btn-sm" href="<?= h(url('onboarding')) ?>">Onboarding</a></div>
    <?php if (!$onb): ?><p class="muted rec-empty">No onboarding in progress.</p><?php endif; ?>
    <ul class="rec-list">
    <?php foreach ($onb as $e): $pct = $e['total'] ? (int)round($e['done'] * 100 / $e['total']) : 0; ?>
      <li><a href="<?= h(url('onboarding_view', ['id' => $e['id']])) ?>"><span><strong><?= h(full_name($e)) ?></strong><small class="d-block muted">Hired <?= h(fmt_date($e['date_hired'])) ?><?= $e['overdue'] ? ', <span class="text-bad">' . (int)$e['overdue'] . ' overdue</span>' : '' ?></small></span>
        <span class="rec-list-end rec-mini"><span class="rec-bar"><i style="width:<?= $pct ?>%"></i></span><small><?= (int)$e['done'] ?>/<?= (int)$e['total'] ?></small></span></a></li>
    <?php endforeach; ?>
    </ul>
  </div>
  <div class="card">
    <div class="card-head"><h2>Manpower by department</h2></div>
    <div class="table-wrap"><table class="table compact">
      <thead><tr><th>Department</th><th class="num">Headcount</th><th class="num">Open slots</th><th class="num">Hired this year</th></tr></thead><tbody>
      <?php if (!$manpower) echo empty_row(4, 'No department.'); foreach ($manpower as $m): ?>
        <tr><td><?= h($m['name']) ?></td><td class="num"><?= (int)$m['headcount'] ?></td><td class="num"><?= (int)$m['open_slots'] ?: '<span class="muted">0</span>' ?></td><td class="num"><?= (int)$m['hired_year'] ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
  </div>
</div>

<?php if ($canCfg && $cfg): ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="_action" value="settings">
  <div class="card-head"><div><h2>Careers page and notifications</h2><div class="sub">Public link: <a href="<?= h($careersUrl) ?>" target="_blank" rel="noopener" class="mono"><?= h($careersUrl) ?></a></div></div></div>
  <?= settings_fields($cfg, 'form-grid cols-2') ?>
  <div class="form-actions"><button class="btn btn-primary">Save settings</button></div>
</form>
<?php endif; ?>
<?php page_footer();
