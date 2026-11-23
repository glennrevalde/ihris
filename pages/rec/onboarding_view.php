<?php
/**
 * v38: the onboarding checklist of one employee: each task done, waived or pending, the person in charge, notes,
 * the files of the requirements (stored in the 201 file); tasks can be added or removed.
 */
$empId = (int)get('id', 0);
$e = row('SELECT e.*, ou.name AS unit_name, b.name AS branch_name FROM employees e LEFT JOIN org_units ou ON ou.id = e.org_unit_id LEFT JOIN branches b ON b.id = e.default_branch_id WHERE e.id = ?', [$empId]);
if (!$e) {
    throw new RuntimeException('Employee not found.');
}
$canEdit = can('onboarding.edit');
if (is_post()) {
    $act = (string)post('_action');
    $taskId = (int)post('task_id');
    $t = $taskId ? row('SELECT * FROM onboarding_tasks WHERE id = ? AND employee_id = ?', [$taskId, $empId]) : null;
    try {
        if ($act === 'task' && $t) {
            onb_set_status($taskId, (string)post('status'), post('notes') !== null ? trim((string)post('notes')) : null);
            flash('success', 'Task "' . $t['title'] . '" updated.');
        } elseif ($act === 'assign' && $t) {
            $uid = (int)post('assigned_to') ?: null;
            $due = post('due_date') ?: null;
            update('onboarding_tasks', ['assigned_to' => $uid, 'due_date' => $due], 'id = ?', [$taskId]);
            audit('rec', 'onboarding_assign', 'onboarding_tasks', $taskId, ['user' => $uid, 'due' => $due]);
            if ($uid && $uid !== user_id() && ($u = row('SELECT * FROM users WHERE id = ?', [$uid])) && filter_var((string)$u['email'], FILTER_VALIDATE_EMAIL)) {
                send_mail($u['email'], $u['full_name'], 'Onboarding task: ' . $t['title'] . ' (' . full_name($e, false) . ')', email_template('Onboarding task',
                    '<p>You are in charge of <strong>' . h($t['title']) . '</strong> for the new hire <strong>' . h(full_name($e, false)) . '</strong>' . ($due ? ', due ' . h(fmt_date($due)) : '') . '.</p>'
                    . email_button(abs_url('onboarding_view', ['id' => $empId]), 'Open the checklist')), 'onboarding_task', $taskId);
            }
            flash('success', 'Task assigned.');
        } elseif ($act === 'upload' && $t) {
            $name = onb_upload($taskId, 'file');
            flash('success', $name . ' stored in the 201 file and the task completed.');
        } elseif ($act === 'delete_task' && $t) {
            q('DELETE FROM onboarding_tasks WHERE id = ?', [$taskId]);
            audit('rec', 'onboarding_task_delete', 'onboarding_tasks', $taskId, $t);
            flash('success', 'Task removed.');
        } elseif ($act === 'add') {
            $title = mb_substr(trim((string)post('title')), 0, 150);
            if ($title === '') {
                throw new RuntimeException('Enter the task.');
            }
            $cat = isset(ONB_CATEGORIES[post('category')]) ? (string)post('category') : 'other';
            $nid = insert('onboarding_tasks', ['employee_id' => $empId, 'category' => $cat, 'title' => $title, 'description' => mb_substr(trim((string)post('description')), 0, 255) ?: null,
                'due_date' => post('due_date') ?: null, 'needs_document' => post('needs_document') ? 1 : 0, 'employee_can_upload' => post('employee_can_upload') ? 1 : 0,
                'status' => 'pending', 'assigned_to' => (int)post('assigned_to') ?: null, 'sort_order' => 999, 'created_at' => now()]);
            audit('rec', 'onboarding_task_add', 'onboarding_tasks', $nid, ['employee_id' => $empId, 'title' => $title]);
            flash('success', 'Task added.');
        } elseif ($act === 'generate') {
            $n = onb_create_for($empId, null, $e['date_hired']);
            flash($n ? 'success' : 'warning', $n ? $n . ' task(s) added from the templates.' : 'Every template task is already on the checklist.');
        }
    } catch (RuntimeException $ex) {
        flash('error', $ex->getMessage());
    }
    redirect('onboarding_view', ['id' => $empId]);
}
$tasks = rows('SELECT t.*, u.full_name AS assignee, c.full_name AS completer, d.file_path, d.original_name, d.source AS doc_source
               FROM onboarding_tasks t LEFT JOIN users u ON u.id = t.assigned_to LEFT JOIN users c ON c.id = t.completed_by LEFT JOIN employee_documents d ON d.id = t.document_id
               WHERE t.employee_id = ? ORDER BY FIELD(t.category, \'requirements\', \'contract\', \'orientation\', \'equipment\', \'account\', \'other\'), t.sort_order, t.id', [$empId]);
$prog = onb_progress($empId);
$users = rec_interviewer_options();
$app = row("SELECT a.id, a.application_no FROM job_applications a WHERE a.hired_employee_id = ? ORDER BY a.id DESC LIMIT 1", [$empId]);
$actions = (can('employees.view') ? '<a class="btn" href="' . h(url('employee_view', ['id' => $empId])) . '#tab-docs">201 file</a> ' : '')
    . ($app && can('applications.view') ? '<a class="btn" href="' . h(url('application_view', ['id' => $app['id']])) . '">Application ' . h($app['application_no']) . '</a> ' : '')
    . ($canEdit && can('onboarding.create') ? '<button class="btn btn-primary" type="button" data-modal-open="onbAdd">+ Add task</button>' : '');
page_header('Onboarding: ' . full_name($e, false), ['back' => url('onboarding'), 'actions' => $actions,
    'subtitle' => h($e['employee_no'] . ', ' . trim($e['position'] . ', ' . $e['unit_name'] . ', ' . $e['branch_name'], ', ') . ', hired ' . fmt_date($e['date_hired']))]);
$byCat = [];
foreach ($tasks as $t) {
    $byCat[$t['category']][] = $t;
}
?>
<div class="card rec-onb-head">
  <div><strong><?= $prog['pct'] ?>%</strong> <span class="muted">complete</span></div>
  <div class="rec-progress big"><i style="width:<?= $prog['pct'] ?>%"></i></div>
  <div class="small"><?= $prog['done'] ?> of <?= $prog['total'] ?> done, <?= $prog['pending'] ?> outstanding<?= $prog['overdue'] ? ', <span class="text-bad">' . $prog['overdue'] . ' overdue</span>' : '' ?></div>
  <?php if (!$tasks && can('onboarding.create')): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="_action" value="generate"><button class="btn btn-primary btn-sm">Create from the templates</button></form><?php endif; ?>
</div>
<?php foreach (ONB_CATEGORIES as $cat => $label): if (empty($byCat[$cat])) continue; ?>
<div class="card"><h2><?= h($label) ?></h2>
  <div class="onb-list">
  <?php foreach ($byCat[$cat] as $t): $late = $t['status'] === 'pending' && $t['due_date'] && $t['due_date'] < today(); ?>
    <div class="onb-item is-<?= h($t['status']) ?>">
      <div class="onb-main">
        <span class="onb-check" aria-hidden="true"><?= $t['status'] === 'done' ? '✓' : ($t['status'] === 'waived' ? '–' : '') ?></span>
        <div><strong><?= h($t['title']) ?></strong>
          <?php if ($t['description']): ?><span class="d-block small muted"><?= h($t['description']) ?></span><?php endif; ?>
          <span class="d-block small"><?= $t['status'] === 'pending' ? ($t['due_date'] ? '<span class="' . ($late ? 'text-bad' : 'muted') . '">Due ' . h(fmt_date($t['due_date'])) . ($late ? ', overdue' : '') . '</span>' : '<span class="muted">No due date</span>')
              : h(($t['status'] === 'done' ? 'Done ' : 'Waived ') . fmt_dt($t['completed_at']) . ($t['completer'] ? ' by ' . $t['completer'] : '')) ?>
            <?= $t['assignee'] ? '<span class="muted">, in charge: ' . h($t['assignee']) . '</span>' : '' ?></span>
          <?php if ($t['file_path']): ?><span class="d-block small"><a href="<?= h(upload_url($t['file_path'])) ?>" target="_blank" rel="noopener"><?= h($t['original_name']) ?></a><?= $t['doc_source'] === 'employee' ? ' <span class="text-warn">uploaded by the employee' . ($t['status'] === 'pending' ? ', to check' : '') . '</span>' : '' ?></span><?php endif; ?>
          <?php if ($t['notes']): ?><span class="d-block small">Note: <?= h($t['notes']) ?></span><?php endif; ?>
        </div>
      </div>
      <?php if ($canEdit): ?>
      <div class="onb-actions">
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="_action" value="task"><input type="hidden" name="task_id" value="<?= (int)$t['id'] ?>">
          <?php if ($t['status'] === 'pending'): ?><button class="btn btn-sm btn-success" name="status" value="done">Done</button> <button class="btn btn-sm" name="status" value="waived">Waive</button>
          <?php else: ?><button class="btn btn-sm" name="status" value="pending">Reopen</button><?php endif; ?></form>
        <details class="onb-more"><summary class="btn btn-sm" aria-label="More">More</summary><div class="onb-pop">
          <?php if ($t['needs_document'] || $t['category'] === 'requirements'): ?>
          <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="_action" value="upload"><input type="hidden" name="task_id" value="<?= (int)$t['id'] ?>">
            <label class="field"><span>File for the 201 file</span><input type="file" name="file" required accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"></label><button class="btn btn-sm btn-primary">Upload and complete</button></form>
          <?php endif; ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="_action" value="assign"><input type="hidden" name="task_id" value="<?= (int)$t['id'] ?>">
            <label class="field"><span>Person in charge</span><select name="assigned_to"><?= options($users, $t['assigned_to'] ?: null, '— none —') ?></select></label>
            <label class="field"><span>Due date</span><input type="date" name="due_date" value="<?= h((string)$t['due_date']) ?>"></label>
            <button class="btn btn-sm">Save</button></form>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="_action" value="task"><input type="hidden" name="task_id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="status" value="<?= h($t['status']) ?>">
            <label class="field"><span>Note</span><input name="notes" value="<?= h((string)$t['notes']) ?>" maxlength="255"></label><button class="btn btn-sm">Save note</button></form>
          <form method="post" data-confirm="Remove this task?"><?= csrf_field() ?><input type="hidden" name="_action" value="delete_task"><input type="hidden" name="task_id" value="<?= (int)$t['id'] ?>"><button class="btn btn-sm btn-danger-outline">Remove task</button></form>
        </div></details>
      </div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  </div>
</div>
<?php endforeach; ?>
<?php if ($canEdit && can('onboarding.create')): ?>
<div class="modal" id="onbAdd"><div class="modal-box"><h2>Add a task</h2>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="_action" value="add">
    <div class="form-grid">
      <div class="field wide"><label>Task</label><input name="title" maxlength="150" required></div>
      <div class="field"><label>Category</label><select name="category"><?= options(ONB_CATEGORIES, 'other') ?></select></div>
      <div class="field"><label>Due date</label><input type="date" name="due_date"></div>
      <div class="field wide"><label>Description</label><input name="description" maxlength="255"></div>
      <div class="field"><label>Person in charge</label><select name="assigned_to"><?= options($users, null, '— none —') ?></select></div>
      <label class="check"><input type="checkbox" name="needs_document" value="1"> A file goes to the 201 file</label>
      <label class="check"><input type="checkbox" name="employee_can_upload" value="1"> The employee may upload it in My Onboarding</label>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Add task</button><button type="button" class="btn" data-modal-close>Cancel</button></div>
  </form></div></div>
<?php endif; ?>
<?php page_footer();
