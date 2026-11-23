<?php
/**
 * v38: My Onboarding & Documents: the onboarding checklist of the employee (he uploads the requirements HR allows)
 * and the documents of his 201 file, with their expiry.
 */
$me = my_employee_id();
if (!$me) {
    throw new RuntimeException('Your account is not linked to an employee record.');
}
if (is_post() && post('_action') === 'upload') {
    $t = row("SELECT * FROM onboarding_tasks WHERE id = ? AND employee_id = ? AND status = 'pending' AND employee_can_upload = 1", [(int)post('task_id'), $me]);
    try {
        if (!$t) {
            throw new RuntimeException('This requirement cannot be uploaded here.');
        }
        $name = onb_upload((int)$t['id'], 'file', true);
        flash('success', $name . ' uploaded. HR will check it and complete the requirement.');
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
    }
    redirect('my_onboarding');
}
$tasks = rows('SELECT t.*, d.file_path, d.original_name FROM onboarding_tasks t LEFT JOIN employee_documents d ON d.id = t.document_id WHERE t.employee_id = ?
               ORDER BY t.status = \'pending\' DESC, FIELD(t.category, \'requirements\', \'contract\', \'orientation\', \'equipment\', \'account\', \'other\'), t.sort_order, t.id', [$me]);
$prog = onb_progress($me);
$docs = rows('SELECT * FROM employee_documents WHERE employee_id = ? ORDER BY uploaded_at DESC', [$me]);
page_header('My Onboarding & Documents', ['subtitle' => 'Your onboarding checklist and the documents of your 201 file.']);
?>
<?php if ($tasks): ?>
<div class="card rec-onb-head">
  <div><strong><?= $prog['pct'] ?>%</strong> <span class="muted">of your onboarding is complete</span></div>
  <div class="rec-progress big"><i style="width:<?= $prog['pct'] ?>%"></i></div>
  <div class="small"><?= $prog['done'] ?> of <?= $prog['total'] ?> done<?= $prog['overdue'] ? ', <span class="text-bad">' . $prog['overdue'] . ' overdue</span>' : '' ?></div>
</div>
<div class="card"><h2>Checklist</h2>
  <div class="onb-list">
  <?php foreach ($tasks as $t): $late = $t['status'] === 'pending' && $t['due_date'] && $t['due_date'] < today(); ?>
    <div class="onb-item is-<?= h($t['status']) ?>">
      <div class="onb-main"><span class="onb-check" aria-hidden="true"><?= $t['status'] === 'done' ? '✓' : ($t['status'] === 'waived' ? '–' : '') ?></span>
        <div><strong><?= h($t['title']) ?></strong><span class="d-block small muted"><?= h(ONB_CATEGORIES[$t['category']] ?? '') ?><?= $t['description'] ? ': ' . h($t['description']) : '' ?></span>
          <span class="d-block small"><?= $t['status'] === 'pending' ? ($t['due_date'] ? '<span class="' . ($late ? 'text-bad' : 'muted') . '">Due ' . h(fmt_date($t['due_date'])) . '</span>' : '') : h($t['status'] === 'done' ? 'Completed' : 'Not required') ?></span>
          <?php if ($t['file_path']): ?><span class="d-block small">Uploaded: <a href="<?= h(upload_url($t['file_path'])) ?>" target="_blank" rel="noopener"><?= h($t['original_name']) ?></a><?= $t['status'] === 'pending' ? ' <span class="text-warn">(HR to check)</span>' : '' ?></span><?php endif; ?></div></div>
      <?php if ($t['status'] === 'pending' && $t['employee_can_upload']): ?>
      <form method="post" enctype="multipart/form-data" class="onb-up"><?= csrf_field() ?><input type="hidden" name="_action" value="upload"><input type="hidden" name="task_id" value="<?= (int)$t['id'] ?>">
        <input type="file" name="file" required accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" aria-label="File of <?= h($t['title']) ?>"><button class="btn btn-sm btn-primary"><?= $t['file_path'] ? 'Replace' : 'Upload' ?></button></form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?></div>
</div>
<?php endif; ?>
<div class="card"><h2>My 201 documents</h2>
  <div class="table-wrap"><table class="table compact"><thead><tr><th>Document</th><th>Type</th><th>Expires</th><th>Uploaded</th></tr></thead><tbody>
  <?php if (!$docs) echo empty_row(4, 'No document in your 201 file yet.'); foreach ($docs as $d): $exp = $d['expires_on'] && $d['expires_on'] < today(); ?>
    <tr><td><a href="<?= h(upload_url($d['file_path'])) ?>" target="_blank" rel="noopener"><?= h($d['title']) ?></a></td><td class="small"><?= h(label($d['doc_type'])) ?></td>
      <td class="nowrap<?= $exp ? ' text-bad' : '' ?>"><?= $d['expires_on'] ? h(fmt_date($d['expires_on'])) . ($exp ? ' (expired)' : '') : '<span class="muted">None</span>' ?></td><td class="small"><?= h(fmt_date($d['uploaded_at'])) ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <p class="small muted">To add or replace a 201 document, give it to HR or upload the requirements asked in your checklist.</p>
</div>
<?php page_footer();
