<?php
/**
 * v38: Employee Documents: every document of the 201 files in one list, to follow the IDs, clearances, licenses and
 * contracts that expire, and the requirements of the new hires still missing (onboarding). CSV export.
 */
$canEdit = can('employees.edit');
if (is_post() && post('_action') === 'expiry' && $canEdit) {
    $d = row('SELECT * FROM employee_documents WHERE id = ?', [(int)post('doc_id')]);
    $exp = post('expires_on') ?: null;
    if ($d && ($exp === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$exp))) {
        update('employee_documents', ['expires_on' => $exp, 'remarks' => mb_substr(trim((string)post('remarks')), 0, 255) ?: $d['remarks']], 'id = ?', [(int)$d['id']]);
        audit('pis', 'document_expiry', 'employee_documents', (int)$d['id'], ['expires_on' => $exp]);
        flash('success', 'Document updated.');
    }
    redirect('emp_documents', array_filter(['view' => get('view'), 'type' => get('type'), 'q' => get('q'), 'exp' => get('exp')]));
}
$view = get('view') === 'missing' ? 'missing' : 'docs';
$f = ['q' => trim((string)get('q', '')), 'type' => (string)get('type', ''), 'exp' => (string)get('exp', ''), 'branch_id' => id_list(get('branch_id'))];
$types = EMP_DOC_TYPES;
$where = ["e.status = 'active'"];
$params = [];
if ($f['q'] !== '') {
    $where[] = search_words_sql(['e.last_name', 'e.first_name', 'e.employee_no'] + ($view === 'docs' ? [3 => 'd.title'] : [3 => 't.title']), $f['q'], $params);
}
if ($f['branch_id']) {
    $where[] = sql_in('e.default_branch_id', $f['branch_id']);
}
if ($view === 'docs') {
    if (isset($types[$f['type']])) {
        $where[] = 'd.doc_type = ?';
        $params[] = $f['type'];
    }
    if ($f['exp'] === 'expired') {
        $where[] = 'd.expires_on < CURDATE()';
    } elseif (in_array($f['exp'], ['30', '60', '90'], true)) {
        $where[] = 'd.expires_on BETWEEN CURDATE() AND ?';
        $params[] = add_days(today(), (int)$f['exp']);
    } elseif ($f['exp'] === 'none') {
        $where[] = 'd.expires_on IS NULL';
    }
    $list = rows('SELECT d.*, e.employee_no, e.last_name, e.first_name, e.middle_name, e.suffix, u.full_name AS uploader
                  FROM employee_documents d JOIN employees e ON e.id = d.employee_id LEFT JOIN users u ON u.id = d.uploaded_by
                  WHERE ' . implode(' AND ', $where) . user_scope_sql('e') . ' ORDER BY d.expires_on IS NULL, d.expires_on, e.last_name, d.uploaded_at DESC LIMIT 2000', $params);
} else {
    $list = rows("SELECT t.*, e.employee_no, e.last_name, e.first_name, e.middle_name, e.suffix, e.date_hired
                  FROM onboarding_tasks t JOIN employees e ON e.id = t.employee_id
                  WHERE t.status = 'pending' AND (t.needs_document = 1 OR t.category = 'requirements') AND " . implode(' AND ', $where) . user_scope_sql('e') . '
                  ORDER BY t.due_date IS NULL, t.due_date, e.last_name LIMIT 2000', $params);
}
if (get('export')) {
    audit('pis', 'export_documents', 'employee_documents', null, ['view' => $view, 'count' => count($list)]);
    if ($view === 'docs') {
        csv_download('employee_documents_' . date('Ymd') . '.csv', ['Employee No.', 'Employee', 'Type', 'Document', 'File', 'Expires', 'Remarks', 'Uploaded', 'By'],
            array_map(fn($d) => [$d['employee_no'], full_name($d), $types[$d['doc_type']] ?? $d['doc_type'], $d['title'], $d['original_name'], $d['expires_on'], $d['remarks'], substr((string)$d['uploaded_at'], 0, 10), $d['uploader']], $list));
    }
    csv_download('missing_requirements_' . date('Ymd') . '.csv', ['Employee No.', 'Employee', 'Hired', 'Requirement', 'Due', 'Uploaded by the employee'],
        array_map(fn($t) => [$t['employee_no'], full_name($t), $t['date_hired'], $t['title'], $t['due_date'], $t['document_id'] ? 'Yes, to check' : 'No'], $list));
}
$stats = row("SELECT SUM(d.expires_on < CURDATE()) expired, SUM(d.expires_on BETWEEN CURDATE() AND ?) soon FROM employee_documents d JOIN employees e ON e.id = d.employee_id WHERE e.status = 'active'" . user_scope_sql('e'), [add_days(today(), 30)]);
$missing = (int)val("SELECT COUNT(*) FROM onboarding_tasks t JOIN employees e ON e.id = t.employee_id WHERE t.status = 'pending' AND (t.needs_document = 1 OR t.category = 'requirements') AND e.status = 'active'" . user_scope_sql('e'));
page_header('Employee Documents', ['subtitle' => 'The documents of the 201 files: expired and expiring IDs, clearances, licenses and contracts, and the requirements still missing.',
    'actions' => can('emp_documents.export') ? '<a class="btn" href="' . h(url('emp_documents', array_filter(['view' => $view === 'missing' ? 'missing' : null] + $f) + ['export' => 1])) . '">Export CSV</a>' : '']);
?>
<div class="stats">
  <?= stat_card('Expired', (string)(int)$stats['expired'], 'documents past their expiry', (int)$stats['expired'] ? 'warn' : '') ?>
  <?= stat_card('Expiring in 30 days', (string)(int)$stats['soon']) ?>
  <?= stat_card('Missing requirements', (string)$missing, 'onboarding of new hires', $missing ? 'warn' : '') ?>
</div>
<div class="tabs-inline">
  <a class="btn<?= $view === 'docs' ? ' btn-primary' : '' ?>" href="<?= h(url('emp_documents')) ?>">Documents</a>
  <a class="btn<?= $view === 'missing' ? ' btn-primary' : '' ?>" href="<?= h(url('emp_documents', ['view' => 'missing'])) ?>">Missing requirements</a>
</div>
<form class="card filters" method="get"><input type="hidden" name="p" value="emp_documents"><?php if ($view === 'missing'): ?><input type="hidden" name="view" value="missing"><?php endif; ?>
  <label class="grow">Find<input type="search" name="q" value="<?= h($f['q']) ?>" placeholder="Employee name or no., document" autocomplete="off"></label>
  <?php if ($view === 'docs'): ?>
  <label>Type<select name="type"><?= options($types, $f['type'] ?: null, 'All types') ?></select></label>
  <label>Expiry<select name="exp"><?= options(['expired' => 'Expired', '30' => 'Expiring in 30 days', '60' => 'Expiring in 60 days', '90' => 'Expiring in 90 days', 'none' => 'No expiry date'], $f['exp'] ?: null, 'Any') ?></select></label>
  <?php endif; ?>
  <?= multi_pick('branch_id', 'Company / branch', branch_options(), $f['branch_id'], 'All companies') ?>
  <button class="btn btn-primary">Apply</button>
</form>
<div class="card"><div class="table-tools"><span class="muted"><?= count($list) ?> <?= $view === 'docs' ? 'document(s)' : 'requirement(s)' ?></span></div>
<div class="table-wrap"><table class="table">
<?php if ($view === 'docs'): ?>
  <thead><tr><th>Employee</th><th>Document</th><th>Type</th><th>Expires</th><th>Uploaded</th><?php if ($canEdit): ?><th>Expiry date</th><?php endif; ?></tr></thead><tbody>
  <?php if (!$list) echo empty_row($canEdit ? 6 : 5, 'No document for these filters.'); foreach ($list as $d):
      $exp = $d['expires_on'] && $d['expires_on'] < today(); $soon = !$exp && $d['expires_on'] && $d['expires_on'] <= add_days(today(), 30); ?>
    <tr><td><a href="<?= h(url('employee_view', ['id' => $d['employee_id']])) ?>#tab-docs"><?= h(full_name($d)) ?></a><small class="d-block muted"><?= h($d['employee_no']) ?></small></td>
      <td><a href="<?= h(upload_url($d['file_path'])) ?>" target="_blank" rel="noopener"><?= h($d['title']) ?></a><?php if ($d['remarks']): ?><small class="d-block muted"><?= h($d['remarks']) ?></small><?php endif; ?></td>
      <td class="small"><?= h($types[$d['doc_type']] ?? $d['doc_type']) ?></td>
      <td class="nowrap<?= $exp ? ' text-bad' : ($soon ? ' text-warn' : '') ?>"><?= $d['expires_on'] ? h(fmt_date($d['expires_on'])) . ($exp ? '<small class="d-block">expired</small>' : ($soon ? '<small class="d-block">soon</small>' : '')) : '<span class="muted">None</span>' ?></td>
      <td class="small"><?= h(fmt_date($d['uploaded_at'])) ?><?= $d['uploader'] ? '<span class="d-block muted">' . h($d['uploader']) . '</span>' : '' ?></td>
      <?php if ($canEdit): ?><td><form method="post" class="doc-exp"><?= csrf_field() ?><input type="hidden" name="_action" value="expiry"><input type="hidden" name="doc_id" value="<?= (int)$d['id'] ?>">
        <input type="date" name="expires_on" value="<?= h((string)$d['expires_on']) ?>" aria-label="Expiry date"><button class="btn btn-sm">Save</button></form></td><?php endif; ?></tr>
  <?php endforeach; ?></tbody>
<?php else: ?>
  <thead><tr><th>New hire</th><th>Requirement</th><th>Due</th><th>Status</th><th class="actions"></th></tr></thead><tbody>
  <?php if (!$list) echo empty_row(5, 'No missing requirement.'); foreach ($list as $t): $late = $t['due_date'] && $t['due_date'] < today(); ?>
    <tr><td><?= h(full_name($t)) ?><small class="d-block muted"><?= h($t['employee_no']) ?>, hired <?= h(fmt_date($t['date_hired'])) ?></small></td><td><?= h($t['title']) ?></td>
      <td class="nowrap<?= $late ? ' text-bad' : '' ?>"><?= $t['due_date'] ? h(fmt_date($t['due_date'])) . ($late ? '<small class="d-block">overdue</small>' : '') : '' ?></td>
      <td class="small"><?= $t['document_id'] ? '<span class="text-warn">Uploaded, to check</span>' : 'Not submitted' ?></td>
      <td class="actions"><?php if (can('onboarding.view')): ?><a class="btn btn-sm" href="<?= h(url('onboarding_view', ['id' => $t['employee_id']])) ?>">Checklist</a><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody>
<?php endif; ?>
</table></div></div>
<?php page_footer();
