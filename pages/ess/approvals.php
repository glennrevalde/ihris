<?php
/**
 * Pending approvals for supervisors, department heads and HR: leave steps, overtime requests, (v35) pass slips and (v36) undertime forms.
 * v40: requests of employees with approvers wait for the approver of their level (ladderized approval).
 */
$u = current_user();
$isHr = can_any(['leave_applications.approve', 'leave_applications.reject']);   // the HR step of every leave chain
$otAll = can_any(['dtr.approve', 'att_exceptions.approve']);                   // overtime of every employee, not only the team
if (is_post()) {
    $act = post('_action');
    if ($act === 'leave') {
        $step = row('SELECT * FROM leave_approval_steps WHERE id = ?', [(int)post('step_id')]);
        if ($step && leave_can_act($step)) {
            $res = leave_act((int)$step['id'], (string)post('decision'), post('remarks'), 'system');
            flash($res['ok'] ? 'success' : 'error', $res['message']);
        }
    } elseif ($act === 'ot') {
        // v40: single approval (team / HR) or the user's level of the employee's approvers
        $msgs = [];
        foreach (array_map('intval', (array)post('ids', [])) as $id) {
            $msgs[] = ot_decide($id, post('decision') === 'approve' ? 'approve' : 'reject', post('remarks'))[1];
        }
        flash($msgs ? 'success' : 'error', $msgs ? implode(' ', $msgs) : 'Tick the overtime requests first.');
    } elseif ($act === 'pass') {
        // v35: Pass Slip (Forgot to Swipe / Log): approval posts the times to the raw logs and recomputes the DTR
        $msgs = [];
        foreach (array_map('intval', (array)post('ids', [])) as $id) {
            $msgs[] = pass_slip_decide($id, post('decision') === 'approve' ? 'approve' : 'reject', post('remarks'))[1];
        }
        flash($msgs ? 'success' : 'error', $msgs ? implode(' ', $msgs) : 'Tick the pass slips first.');
    } elseif ($act === 'undertime') {
        // v36: Undertime Form: approval tags the undertime of the dates as Approved undertime
        $msgs = [];
        foreach (array_map('intval', (array)post('ids', [])) as $id) {
            $msgs[] = ut_decide($id, post('decision') === 'approve' ? 'approve' : 'reject', post('remarks'))[1];
        }
        flash($msgs ? 'success' : 'error', $msgs ? implode(' ', $msgs) : 'Tick the undertime forms first.');
    }
    redirect('approvals');
}
// HR steps (not addressed to the user personally) follow the HR user's company / branch and department assignment
$hrScope = scope_sql('e');
// v40: HR also acts on a level whose approver has no active account (on his behalf); the highest approver with "Allow
// bypass of approval" sees the leave while the lower levels are still open
$where = $isHr ? "(s.approver_user_id = ? OR (s.approver_role = 'hr'" . $hrScope . ") OR (s.approver_role = 'approver' AND e.id <> " . (int)my_employee_id()
    . " AND NOT EXISTS (SELECT 1 FROM users au WHERE au.id = s.approver_user_id AND au.is_active = 1)" . $hrScope . '))' : 's.approver_user_id = ?';
if (is_super_user()) {
    $where = '(1=1 OR s.approver_user_id = ?)';
}
$steps = rows("SELECT s.*, la.app_no, la.date_from, la.date_to, la.days, la.reason, la.employee_id, lt.name AS type_name, e.first_name, e.last_name, e.middle_name, e.suffix, e.position
               FROM leave_approval_steps s JOIN leave_applications la ON la.id = s.application_id JOIN leave_types lt ON lt.id = la.leave_type_id JOIN employees e ON e.id = la.employee_id
               WHERE la.status = 'pending' AND ((s.status = 'pending' AND $where) OR (s.status = 'waiting' AND s.can_bypass = 1 AND s.approver_user_id = ?)) ORDER BY la.date_from, s.step_no", [$u['id'], $u['id']]);
// one card per leave: the user's own step first (his bypass step), else the pending step
$byApp = [];
foreach ($steps as $s) {
    $k = (int)$s['application_id'];
    if (!isset($byApp[$k]) || ((int)$s['approver_user_id'] === (int)$u['id'] && (int)$byApp[$k]['approver_user_id'] !== (int)$u['id'])) {
        $byApp[$k] = $s;
    }
}
$steps = array_values($byApp);
$team = $otAll ? null : my_team_ids();
// v40: a request with approvers waits for the approver of its level (or the highest, with bypass); HR sees every one
$inTeam = fn(string $a, ?array $t) => $t !== null ? "($a.approval_levels = 0 AND $a.employee_id IN (" . ($t ? implode(',', $t) : '0') . '))' : '1=1';
$ots = rows("SELECT o.*, e.first_name, e.last_name, e.middle_name, e.suffix FROM overtime_requests o JOIN employees e ON e.id = o.employee_id WHERE o.status = 'pending'"
    . ($team !== null ? ' AND (' . $inTeam('o', $team) . ' OR ' . appr_pending_sql('ot', 'o') . ')' : $hrScope) . ' AND o.employee_id <> ' . (int)my_employee_id() . ' ORDER BY o.ot_date');
// v35: pass slips of the team (immediate superior / department head), or of every employee for HR
$psTeam = pass_slip_company_wide() ? null : my_team_ids();
$passes = rows("SELECT ps.*, e.first_name, e.last_name, e.middle_name, e.suffix FROM pass_slips ps JOIN employees e ON e.id = ps.employee_id WHERE ps.status = 'pending'"
    . ($psTeam !== null ? ' AND (' . $inTeam('ps', $psTeam) . ' OR ' . appr_pending_sql('pass', 'ps') . ')' : $hrScope) . ' AND ps.employee_id <> ' . (int)my_employee_id() . ' ORDER BY ps.first_date, ps.id');
// v36: undertime forms of the team, or of every employee for HR
$uts = rows("SELECT ua.*, e.first_name, e.last_name, e.middle_name, e.suffix FROM undertime_apps ua JOIN employees e ON e.id = ua.employee_id WHERE ua.status = 'pending'"
    . ($psTeam !== null ? ' AND (' . $inTeam('ua', $psTeam) . ' OR ' . appr_pending_sql('ut', 'ua') . ')' : $hrScope) . ' AND ua.employee_id <> ' . (int)my_employee_id() . ' ORDER BY ua.first_date, ua.id');
page_header('Pending Approvals', ['subtitle' => 'Leave requests routed to you (you can also act from the approval email), the overtime requests, pass slips and undertime forms of your team or waiting at your approval level, and the loan / deduction requests.']);
$loanWaiting = loan_req_pending_count();   // v20
?>
<?php if ($loanWaiting || can('loan_approvals.view')): ?>
<div class="card lr-pending"><div class="card-head" style="margin:0"><div><h2>Loan / deduction requests (<?= $loanWaiting ?>)</h2>
  <div class="sub"><?= $loanWaiting ? 'Requests of employees waiting for your approval.' : 'Nothing waiting for you.' ?></div></div>
  <?php if (can('loan_approvals.view')): ?><a class="btn<?= $loanWaiting ? ' btn-primary' : '' ?>" href="<?= url('loan_approvals') ?>">Open Loan / Deduction Approvals</a><?php endif; ?></div></div>
<?php endif; ?>
<div class="card"><h2>Leave requests (<?= count($steps) ?>)</h2>
<?php if (!$steps): ?><p class="muted">Nothing waiting for you.</p><?php endif; ?>
<?php foreach ($steps as $s):
    $bal = leave_balance((int)$s['employee_id'], (int)val('SELECT leave_type_id FROM leave_applications WHERE id = ?', [$s['application_id']]), (int)substr($s['date_from'], 0, 4)); ?>
  <div class="form-box" style="border-color:var(--border);border-radius:8px">
    <div class="card-head" style="margin-bottom:6px"><div><strong><?= h(full_name($s, false)) ?></strong> <span class="muted small"><?= h($s['position']) ?></span><br>
      <?= h($s['type_name']) ?>, <?= h(fmt_date($s['date_from'], 'D M d')) ?> – <?= h(fmt_date($s['date_to'], 'D M d, Y')) ?>, <strong><?= h($s['days']) ?> day(s)</strong>, balance <?= h($bal['available']) ?></div>
      <a class="small" href="<?= url('leave_view', ['id' => $s['application_id']]) ?>"><?= h($s['app_no']) ?>, step <?= (int)$s['step_no'] ?>: <?= h(leave_step_label($s)) ?></a></div>
    <?= appr_leave_trail_html((int)$s['application_id'], $s) ?>
    <p class="small">“<?= h($s['reason']) ?>”</p>
    <?php if (leave_can_act($s)): ?>
    <form method="post" class="filters" style="padding:0"><?= csrf_field() ?><input type="hidden" name="_action" value="leave"><input type="hidden" name="step_id" value="<?= $s['id'] ?>">
      <label>Decision<select name="decision"><?= options(['approve' => 'Approve', 'return' => 'Return for revision', 'disallow' => 'Disallow']) ?></select></label>
      <label style="flex:1">Remarks<input name="remarks" placeholder="Required when returning or disallowing"></label><button class="btn btn-primary">Submit</button></form>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="_action" value="ot">
  <div class="card-head"><h2>Overtime requests (<?= count($ots) ?>)</h2><?php if ($ots): ?><div class="row-actions"><input name="remarks" placeholder="Remarks" maxlength="255" style="width:180px;display:inline-block"> <button class="btn btn-success" name="decision" value="approve">Approve selected</button> <button class="btn btn-danger-outline" name="decision" value="reject">Reject selected</button></div><?php endif; ?></div>
  <div class="table-wrap"><table class="table compact"><thead><tr><th><input type="checkbox" data-check-all="ids[]" aria-label="Select all"></th><th>Employee</th><th>Date</th><th class="num">Hours</th><th>Reason</th><th>Approval</th></tr></thead><tbody>
  <?php if (!$ots) echo empty_row(6, 'None pending.'); foreach ($ots as $o): $mine = ot_can_act($o); ?><tr><td><?php if ($mine): ?><input type="checkbox" name="ids[]" value="<?= $o['id'] ?>"><?php endif; ?></td><td><?= h(full_name($o)) ?></td><td class="nowrap"><?= h(fmt_date($o['ot_date'], 'D M d, Y')) ?></td><td class="num"><?= h($o['hours']) ?></td><td class="small"><?= h($o['reason']) ?></td>
    <td class="small"><?= appr_level_note('ot', $o) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</form>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="_action" value="pass">
  <div class="card-head"><div><h2>Pass slips: forgot to swipe / log (<?= count($passes) ?>)</h2><div class="sub">Approving posts the times to the employee's daily time record.</div></div>
    <?php if ($passes): ?><div class="row-actions"><input name="remarks" placeholder="Remarks" maxlength="255" style="width:180px;display:inline-block"> <button class="btn btn-success" name="decision" value="approve">Approve selected</button> <button class="btn btn-danger-outline" name="decision" value="reject">Reject selected</button></div><?php endif; ?></div>
  <div class="table-wrap"><table class="table compact"><thead><tr><th><input type="checkbox" data-check-all="ids[]" aria-label="Select all"></th><th>Employee</th><th>Slip no.</th><th>Date(s) and time(s)</th><th>Reason</th><th>Approval</th><th class="actions"></th></tr></thead><tbody>
  <?php if (!$passes) echo empty_row(7, 'None pending.'); foreach ($passes as $ps): ?><tr><td><?php if (pass_slip_can_act($ps)): ?><input type="checkbox" name="ids[]" value="<?= (int)$ps['id'] ?>"><?php endif; ?></td><td><?= h(full_name($ps)) ?></td><td class="mono nowrap"><?= h($ps['slip_no']) ?></td>
    <td class="small ps-hist-times"><?= pass_slip_entries_html($ps, true) ?></td><td class="small"><?= h($ps['reason']) ?></td><td class="small"><?= appr_level_note('pass', $ps) ?></td>
    <td class="actions"><a class="btn btn-sm" target="_blank" href="<?= url('pass_slip_print', ['id' => $ps['id']]) ?>">View</a></td></tr><?php endforeach; ?>
  </tbody></table></div>
</form>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="_action" value="undertime">
  <div class="card-head"><div><h2>Undertime forms (<?= count($uts) ?>)</h2><div class="sub">Approving tags the undertime of the dates as approved; it is still computed as undertime.</div></div>
    <?php if ($uts): ?><div class="row-actions"><input name="remarks" placeholder="Remarks" maxlength="255" style="width:180px;display:inline-block"> <button class="btn btn-success" name="decision" value="approve">Approve selected</button> <button class="btn btn-danger-outline" name="decision" value="reject">Reject selected</button></div><?php endif; ?></div>
  <div class="table-wrap"><table class="table compact"><thead><tr><th><input type="checkbox" data-check-all="ids[]" aria-label="Select all"></th><th>Employee</th><th>Form no.</th><th>Date(s), time(s) and hours</th><th>Reason / purpose</th><th>Approval</th><th class="actions"></th></tr></thead><tbody>
  <?php if (!$uts) echo empty_row(7, 'None pending.'); foreach ($uts as $ut): ?><tr><td><?php if (ut_can_act($ut)): ?><input type="checkbox" name="ids[]" value="<?= (int)$ut['id'] ?>"><?php endif; ?></td><td><?= h(full_name($ut)) ?></td><td class="mono nowrap"><?= h($ut['ut_no']) ?></td>
    <td class="small ps-hist-times"><?= ut_entries_html($ut, true) ?></td><td class="small"><?= h($ut['reason']) ?></td><td class="small"><?= appr_level_note('ut', $ut) ?></td>
    <td class="actions"><a class="btn btn-sm" target="_blank" href="<?= url('undertime_print', ['id' => $ut['id']]) ?>">View</a></td></tr><?php endforeach; ?>
  </tbody></table></div>
</form>
<?php page_footer();
