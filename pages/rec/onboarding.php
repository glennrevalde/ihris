<?php
/**
 * v38: Onboarding: the new hires and how far their onboarding checklist is (requirements, contract, orientation,
 * equipment, accounts), the outstanding and overdue tasks; start the checklist of any employee.
 */
if (is_post() && post('_action') === 'generate') {
    $emp = (int)post('employee_id');
    $e = $emp ? row('SELECT id, date_hired FROM employees WHERE id = ?', [$emp]) : null;
    if (!$e) {
        flash('error', 'Choose the employee.');
    } else {
        $n = onb_create_for($emp, null, post('start_date') ?: $e['date_hired']);
        flash($n ? 'success' : 'warning', $n ? $n . ' onboarding task(s) created.' : 'The employee already has every task of the templates.');
        redirect('onboarding_view', ['id' => $emp]);
    }
    redirect('onboarding');
}
$f = ['show' => (string)get('show', 'open'), 'q' => trim((string)get('q', ''))];
$where = ['1=1'];
$params = [];
if ($f['q'] !== '') {
    $where[] = search_words_sql(['e.last_name', 'e.first_name', 'e.employee_no', 'e.position'], $f['q'], $params);
}
$list = rows("SELECT e.id, e.employee_no, e.last_name, e.first_name, e.middle_name, e.suffix, e.position, e.date_hired, ou.name AS unit_name,
                     COUNT(t.id) AS total, SUM(t.status <> 'pending') AS done, SUM(t.status = 'pending' AND t.due_date < CURDATE()) AS overdue, MIN(CASE WHEN t.status = 'pending' THEN t.due_date END) AS next_due,
                     SUM(t.status = 'pending' AND t.document_id IS NOT NULL) AS to_check
              FROM onboarding_tasks t JOIN employees e ON e.id = t.employee_id LEFT JOIN org_units ou ON ou.id = e.org_unit_id
              WHERE " . implode(' AND ', $where) . user_scope_sql('e') . '
              GROUP BY e.id, e.employee_no, e.last_name, e.first_name, e.middle_name, e.suffix, e.position, e.date_hired, ou.name
              ' . ($f['show'] === 'open' ? 'HAVING SUM(t.status = \'pending\') > 0' : ($f['show'] === 'done' ? 'HAVING SUM(t.status = \'pending\') = 0' : '')) . '
              ORDER BY e.date_hired DESC, e.last_name LIMIT 500', $params);
$canCreate = can('onboarding.create');
page_header('Onboarding', ['subtitle' => 'Checklist of every new hire: employment requirements, contract, orientation, equipment and accounts.',
    'actions' => (can('onboarding_templates.view') ? '<a class="btn" href="' . h(url('onboarding_templates')) . '">Checklist templates</a> ' : '')
        . ($canCreate ? '<button class="btn btn-primary" type="button" data-modal-open="onbNew">+ Start onboarding</button>' : '')]);
?>
<form class="card filters" method="get"><input type="hidden" name="p" value="onboarding">
  <label>Show<select name="show"><?= options(['open' => 'In progress', 'done' => 'Completed', 'all' => 'All'], $f['show']) ?></select></label>
  <label class="grow">Find<input type="search" name="q" value="<?= h($f['q']) ?>" placeholder="Name, employee no. or position" autocomplete="off"></label>
  <button class="btn btn-primary">Apply</button>
</form>
<div class="card"><div class="table-wrap"><table class="table">
  <thead><tr><th>New hire</th><th>Hired</th><th>Progress</th><th>Outstanding</th><th class="actions"></th></tr></thead><tbody>
  <?php if (!$list) echo empty_row(5, 'No onboarding checklist. Hiring an applicant creates one; you can also start one for any employee.'); foreach ($list as $r):
      $pct = $r['total'] ? (int)round($r['done'] * 100 / $r['total']) : 0; ?>
    <tr><td><a href="<?= h(url('onboarding_view', ['id' => $r['id']])) ?>"><strong><?= h(full_name($r)) ?></strong></a><small class="d-block muted"><?= h($r['employee_no']) ?>, <?= h(trim($r['position'] . ', ' . $r['unit_name'], ', ')) ?></small></td>
      <td class="nowrap"><?= h(fmt_date($r['date_hired'])) ?></td>
      <td style="min-width:160px"><div class="rec-progress" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"><i style="width:<?= $pct ?>%"></i></div><small class="muted"><?= (int)$r['done'] ?> of <?= (int)$r['total'] ?> done (<?= $pct ?>%)</small></td>
      <td class="small"><?= (int)$r['total'] - (int)$r['done'] ?> pending<?php if ($r['overdue']): ?><span class="d-block text-bad"><?= (int)$r['overdue'] ?> overdue</span><?php endif; ?><?php if ($r['to_check']): ?><span class="d-block text-warn"><?= (int)$r['to_check'] ?> uploaded, to check</span><?php endif; ?><?php if ($r['next_due']): ?><span class="d-block muted">next due <?= h(fmt_date($r['next_due'])) ?></span><?php endif; ?></td>
      <td class="actions"><a class="btn btn-sm" href="<?= h(url('onboarding_view', ['id' => $r['id']])) ?>">Open</a></td></tr>
  <?php endforeach; ?></tbody></table></div></div>
<?php if ($canCreate): ?>
<div class="modal" id="onbNew"><div class="modal-box"><h2>Start onboarding</h2>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="_action" value="generate">
    <div class="form-grid">
      <div class="field wide"><label>Employee</label><select name="employee_id" required data-combo><?= options(employee_options(), null, '— select —') ?></select></div>
      <div class="field"><label>Start date (due dates count from it)</label><input type="date" name="start_date" value="<?= h(today()) ?>"></div>
    </div>
    <p class="small muted">The tasks of the active checklist templates are added; tasks already on the employee's checklist are skipped.</p>
    <div class="form-actions"><button class="btn btn-primary">Create the checklist</button><button type="button" class="btn" data-modal-close>Cancel</button></div>
  </form></div></div>
<?php endif; ?>
<?php page_footer();
