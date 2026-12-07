<?php
/**
 * v40: Approval Levels & Approvers. The approval ladder of many employees at once: choose the employees (by company /
 * branch, department, employee group, rank category or position), give the number of approval levels, the approver
 * and his position at each level and the bypass of approval, and apply. The 201 form (Edit employee > Approvals)
 * does the same for one employee.
 */
$canEdit = can('approval_ladder.edit');
$f = ['q' => trim((string)get('q', '')), 'branch_id' => id_list(get('branch_id')), 'org_unit_id' => id_list(get('org_unit_id')),
    'employee_group_id' => id_list(get('employee_group_id')), 'rank_category_id' => (int)get('rank_category_id', 0) ?: null, 'has' => (string)get('has', '')];
$keep = array_filter(['q' => $f['q'] ?: null, 'branch_id' => $f['branch_id'] ?: null, 'org_unit_id' => $f['org_unit_id'] ?: null,
    'employee_group_id' => $f['employee_group_id'] ?: null, 'rank_category_id' => $f['rank_category_id'], 'has' => $f['has'] ?: null]);

if (is_post() && $canEdit) {
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)post('ids', [])))));
    if (!$ids) {
        flash('error', 'Tick the employees first.');
        redirect('approval_ladder', $keep);
    }
    // only employees inside the user's company / branch and department assignment
    $ids = array_map('intval', q('SELECT e.id FROM employees e WHERE e.id IN (' . implode(',', $ids) . ')' . user_scope_sql('e'))->fetchAll(PDO::FETCH_COLUMN));
    if (post('_action') === 'reset') {
        foreach ($ids as $id) {
            appr_ladder_save($id, 1, [], false);
        }
        flash('success', count($ids) . ' employee(s) back to one approval level: the Immediate Superior approves.'
            . (!empty($GLOBALS['appr_rerouted']) ? ' ' . $GLOBALS['appr_rerouted'] . ' pending request(s) re-routed.' : ''));
        redirect('approval_ladder', $keep);
    }
    [$levels, $rows, $bypass] = appr_from_post();
    $done = 0;
    $err = [];
    foreach ($ids as $id) {
        $e = appr_ladder_save($id, $levels, $rows, $bypass);
        if ($e) {
            $emp = row('SELECT last_name, first_name, middle_name, suffix FROM employees WHERE id = ?', [$id]);
            $err[] = full_name($emp) . ': ' . implode(' ', $e);
        } else {
            $done++;
        }
    }
    if ($done) {
        flash('success', $done . ' employee(s) now have ' . $levels . ' approval level(s)' . ($bypass && $levels > 1 ? ', with bypass of approval' : '') . '.'
            . (!empty($GLOBALS['appr_rerouted']) ? ' ' . $GLOBALS['appr_rerouted'] . ' pending request(s) now follow the new approvers.' : ''));
    }
    foreach (array_slice($err, 0, 10) as $m) {
        flash('error', $m);
    }
    if (!$done && !$err) {
        flash('error', 'Nothing was changed.');
    }
    $_SESSION['appr_batch'] = ['levels' => $levels, 'rows' => $rows, 'bypass' => $bypass];
    redirect('approval_ladder', $keep);
}

$where = ["e.status = 'active'"];
$params = [];
if ($f['q'] !== '') {
    $where[] = search_words_sql(['e.last_name', 'e.first_name', 'e.employee_no', 'e.position', 'e.rank_level'], $f['q'], $params);
}
foreach (['branch_id' => 'e.default_branch_id', 'org_unit_id' => 'e.org_unit_id', 'employee_group_id' => 'e.employee_group_id'] as $k => $col) {
    if ($f[$k]) {
        $where[] = sql_in($col, $f[$k]);
    }
}
if ($f['rank_category_id']) {
    $where[] = 'e.rank_category_id = ?';
    $params[] = $f['rank_category_id'];
}
if ($f['has'] === 'yes') {
    $where[] = 'EXISTS (SELECT 1 FROM employee_approvers x WHERE x.employee_id = e.id)';
} elseif ($f['has'] === 'no') {
    $where[] = 'NOT EXISTS (SELECT 1 FROM employee_approvers x WHERE x.employee_id = e.id)';
}
$list = rows('SELECT e.id, e.employee_no, e.last_name, e.first_name, e.middle_name, e.suffix, e.position, e.rank_level, e.approval_levels, e.approval_bypass, e.supervisor_id,
                     rc.name AS rank_name, ou.name AS unit_name, s.last_name AS sup_last, s.first_name AS sup_first, s.middle_name AS sup_middle, s.suffix AS sup_suffix
              FROM employees e LEFT JOIN rank_categories rc ON rc.id = e.rank_category_id LEFT JOIN org_units ou ON ou.id = e.org_unit_id LEFT JOIN employees s ON s.id = e.supervisor_id
              WHERE ' . implode(' AND ', $where) . user_scope_sql('e') . ' ORDER BY e.last_name, e.first_name LIMIT 1000', $params);
$ladders = [];
if ($list) {
    // approver 0 = the Immediate Superior of the employee
    foreach (rows('SELECT ea.*, a.last_name, a.first_name, a.middle_name, a.suffix, a.position FROM employee_approvers ea JOIN employees x ON x.id = ea.employee_id
                   JOIN employees a ON a.id = IF(ea.approver_id = 0, x.supervisor_id, ea.approver_id)
                   WHERE ea.employee_id IN (' . implode(',', array_map(fn($r) => (int)$r['id'], $list)) . ') ORDER BY ea.level') as $r) {
        $ladders[(int)$r['employee_id']][(int)$r['level']] = $r;
    }
}
$withLadder = count(array_filter($list, fn($r) => isset($ladders[(int)$r['id']])));
$batch = $_SESSION['appr_batch'] ?? ['levels' => 2, 'rows' => [], 'bypass' => false];
unset($_SESSION['appr_batch']);
page_header('Approval Levels & Approvers', ['subtitle' => 'Who approves the leave, overtime, pass slips and undertime of each employee, level by level. Employees without approvers keep the immediate superior.']);
?>
<div class="stats">
  <?= stat_card('Employees listed', (string)count($list)) ?>
  <?= stat_card('With approvers', (string)$withLadder, 'ladderized approval') ?>
  <?= stat_card('Immediate Superior only', (string)(count($list) - $withLadder), 'one approval level') ?>
</div>
<form class="card filters" method="get"><input type="hidden" name="p" value="approval_ladder">
  <label class="grow">Find<input type="search" name="q" value="<?= h($f['q']) ?>" placeholder="Name, employee no., position or rank" autocomplete="off"></label>
  <?= multi_pick('branch_id', 'Company / branch', branch_options(), $f['branch_id'], 'All companies') ?>
  <?= multi_pick('org_unit_id', 'Department', org_unit_options(), $f['org_unit_id'], 'All departments') ?>
  <?= multi_pick('employee_group_id', 'Employee group', emp_group_options(), $f['employee_group_id'], 'All groups') ?>
  <label>Rank category<select name="rank_category_id"><?= options(lookup_options('rank_categories'), $f['rank_category_id'], 'All ranks') ?></select></label>
  <label>Approvers<select name="has"><?= options(['yes' => 'With approvers', 'no' => 'Immediate Superior only'], $f['has'] ?: null, 'All') ?></select></label>
  <button class="btn btn-primary">Apply</button>
</form>
<form method="post" class="appr-batch-form"><?= csrf_field() ?>
<div class="card">
  <div class="card-head"><div><h2><?= count($list) ?> employee(s)</h2><div class="sub">Tick the employees, then set their approvers below.</div></div></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><?php if ($canEdit): ?><th class="check-col"><input type="checkbox" data-check-all="ids[]" aria-label="Select all"></th><?php endif; ?><th>Employee</th><th>Position / rank</th><th class="num">Levels</th><th>Approvers</th></tr></thead><tbody>
    <?php if (!$list) echo empty_row($canEdit ? 5 : 4, 'No employee for these filters.'); foreach ($list as $r): $lad = $ladders[(int)$r['id']] ?? []; ?>
      <tr><?php if ($canEdit): ?><td class="check-col"><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" aria-label="Select <?= h(full_name($r)) ?>"></td><?php endif; ?>
        <td><a href="<?= h(url('employee_edit', ['id' => $r['id']])) ?>"><?= h(full_name($r)) ?></a><small class="d-block muted"><?= h($r['employee_no']) ?><?= $r['unit_name'] ? ', ' . h($r['unit_name']) : '' ?></small></td>
        <td><?= h((string)$r['position']) ?><small class="d-block muted"><?= h(trim(($r['rank_name'] ?? '') . ($r['rank_level'] ? ' ' . $r['rank_level'] : ''))) ?></small></td>
        <td class="num"><?= $lad ? (int)$r['approval_levels'] : 1 ?></td>
        <td><?php if (!$lad): ?><span class="muted">Immediate Superior<?= $r['sup_last'] ? ': ' . h(full_name(['last_name' => $r['sup_last'], 'first_name' => $r['sup_first'], 'middle_name' => $r['sup_middle'], 'suffix' => $r['sup_suffix']], false)) : ' (none set: department head / HR)' ?></span>
          <?php else: ?><ol class="appr-mini"><?php foreach ($lad as $l => $a): ?><li><span><?= (int)$l ?></span><?= h(full_name($a, false)) ?><small><?= h($a['title'] ?: $a['position']) ?><?= (int)$a['approver_id'] === 0 ? ' (Immediate Superior)' : '' ?></small></li><?php endforeach; ?></ol>
            <?php if ($r['approval_bypass']): ?><small class="appr-flag">Bypass of approval allowed</small><?php endif; ?><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
</div>
<?php if ($canEdit): ?>
<div class="card appr-batch">
  <div class="card-head"><div><h2>Set the approvers of the ticked employees</h2><div class="sub">The same levels and approvers are given to every ticked employee. An employee named as one of his own approvers is skipped.</div></div></div>
  <?= appr_fields_html((int)$batch['levels'], (array)$batch['rows'], (bool)$batch['bypass'], null, null, true) ?>
  <div class="form-actions">
    <button class="btn btn-primary" name="_action" value="apply">Apply to the ticked employees</button>
    <button class="btn" name="_action" value="reset" data-confirm="Remove the approvers of the ticked employees? Their immediate superior approves again.">Back to the immediate superior</button>
  </div>
</div>
<?php endif; ?>
</form>
<?php page_footer();
