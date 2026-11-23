<?php
/**
 * v38: an applicant: profile, documents (resume ...), all his applications and their history; HR adds documents
 * and applies him to another vacancy.
 */
$id = (int)get('id', 0);
$p = rec_applicant($id);
if (!$p) {
    throw new RuntimeException('Applicant not found.');
}
$canEdit = can('applicants.edit');
if (is_post()) {
    $act = post('_action');
    try {
        if ($act === 'upload' && $canEdit) {
            $n = 0;
            foreach (array_keys((array)($_FILES['docs']['name'] ?? [])) as $i) {
                if (rec_store_document('docs', $id, (int)post('application_id') ?: null, (string)(post('doc_types')[$i] ?? 'other'), (string)(post('doc_titles')[$i] ?? ''), (int)$i)) {
                    $n++;
                }
            }
            if (!$n) {
                throw new RuntimeException('Choose a file to upload.');
            }
            audit('rec', 'applicant_documents', 'applicants', $id, ['files' => $n]);
            flash('success', $n . ' document(s) uploaded.');
        } elseif ($act === 'delete_doc' && $canEdit) {
            $d = row('SELECT * FROM applicant_documents WHERE id = ? AND applicant_id = ?', [(int)post('doc_id'), $id]);
            if ($d) {
                q('DELETE FROM applicant_documents WHERE id = ?', [(int)$d['id']]);
                @unlink(upload_dir() . '/' . $d['file_path']);
                audit('rec', 'applicant_document_delete', 'applicant_documents', (int)$d['id'], ['applicant_id' => $id, 'title' => $d['title']]);
                flash('success', 'Document removed.');
            }
        } elseif ($act === 'apply' && can('applicants.create')) {
            $appId = rec_create_application($id, (int)post('vacancy_id'), (string)post('cover_letter'));
            rec_notify_new(rec_application($appId));
            flash('success', 'Application created.');
            redirect('application_view', ['id' => $appId]);
        }
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
    }
    redirect('applicant_view', ['id' => $id]);
}
$apps = rows('SELECT a.*, v.title, v.vacancy_no, v.status AS vstatus FROM job_applications a JOIN job_vacancies v ON v.id = a.vacancy_id WHERE a.applicant_id = ? ORDER BY a.applied_at DESC', [$id]);
$docs = rows('SELECT d.*, u.full_name AS uploader FROM applicant_documents d LEFT JOIN users u ON u.id = d.uploaded_by WHERE d.applicant_id = ? ORDER BY d.uploaded_at DESC, d.id DESC', [$id]);
$events = $apps ? rows('SELECT e.*, a.application_no, u.full_name AS who FROM application_events e JOIN job_applications a ON a.id = e.application_id LEFT JOIN users u ON u.id = e.user_id
                         WHERE a.applicant_id = ? ORDER BY e.id DESC LIMIT 100', [$id]) : [];
$emp = $p['employee_id'] ? row('SELECT id, employee_no FROM employees WHERE id = ?', [(int)$p['employee_id']]) : null;
$actions = ($emp && can('employees.view') ? '<a class="btn" href="' . h(url('employee_view', ['id' => $emp['id']])) . '">201 file ' . h($emp['employee_no']) . '</a> ' : '')
    . ($canEdit ? '<a class="btn btn-primary" href="' . h(url('applicant_edit', ['id' => $id])) . '">Edit profile</a>' : '');
page_header(full_name($p, false), ['back' => url('applicants'), 'actions' => $actions,
    'subtitle' => h($p['applicant_no'] . ', registered ' . fmt_date($p['created_at']) . ($p['source'] ? ' through ' . mb_strtolower(REC_SOURCES[$p['source']] ?? $p['source']) : ''))]);
$age = $p['birth_date'] ? (int)((strtotime(today()) - strtotime($p['birth_date'])) / 31557600) : null;
?>
<div class="rec-split">
  <div class="card"><h2>Profile</h2>
    <dl class="kv">
      <dt>E-mail</dt><dd><a href="mailto:<?= h($p['email']) ?>"><?= h($p['email']) ?></a></dd>
      <dt>Phone</dt><dd><?= h((string)$p['phone']) ?: '<span class="muted">None</span>' ?></dd>
      <dt>Address</dt><dd><?= h((string)$p['address']) ?: '<span class="muted">None</span>' ?></dd>
      <dt>Birth date</dt><dd><?= $p['birth_date'] ? h(fmt_date($p['birth_date'])) . ' (' . $age . ' years old)' : '<span class="muted">None</span>' ?></dd>
      <dt>Sex / civil status</dt><dd><?= h(trim(label((string)$p['gender']) . ($p['civil_status'] ? ', ' . label($p['civil_status']) : ''), ', ')) ?: '<span class="muted">None</span>' ?></dd>
      <dt>Education</dt><dd><?= h(trim((EDUCATION_LEVELS[$p['education_level']] ?? '') . ($p['course'] ? ', ' . $p['course'] : '') . ($p['school'] ? ', ' . $p['school'] : '') . ($p['year_graduated'] ? ' (' . $p['year_graduated'] . ')' : ''), ', ')) ?: '<span class="muted">None</span>' ?></dd>
      <dt>Experience</dt><dd><?= $p['years_experience'] !== null ? h(rtrim(rtrim((string)$p['years_experience'], '0'), '.')) . ' year(s)' : '<span class="muted">Not given</span>' ?><?= $p['current_employer'] ? '<br><span class="small">' . h(trim($p['current_position'] . ' at ' . $p['current_employer'])) . '</span>' : '' ?></dd>
      <dt>Expected salary</dt><dd><?= $p['expected_salary'] !== null ? h(peso($p['expected_salary'])) : '<span class="muted">Not given</span>' ?></dd>
      <dt>Referred by</dt><dd><?= h((string)$p['referred_by']) ?: '<span class="muted">None</span>' ?></dd>
      <?php if ($p['consent_at']): ?><dt>Privacy consent</dt><dd><?= h(fmt_dt($p['consent_at'])) ?></dd><?php endif; ?>
      <?php if ($p['remarks']): ?><dt>HR remarks</dt><dd><?= h($p['remarks']) ?></dd><?php endif; ?>
    </dl>
    <?php if ($p['skills']): ?><h3 style="margin-top:16px">Skills, licenses and certifications</h3><div class="rec-text"><?= nl2br(h($p['skills'])) ?></div><?php endif; ?>
  </div>
  <div class="card"><h2>Documents (<?= count($docs) ?>)</h2>
    <div class="rec-docs">
    <?php if (!$docs): ?><p class="muted">No document yet.</p><?php endif; ?>
    <?php foreach ($docs as $d): ?>
      <div class="rec-doc"><div><a href="<?= h(upload_url($d['file_path'])) ?>" target="_blank" rel="noopener"><strong><?= h($d['title']) ?></strong></a>
        <small class="d-block muted"><?= h(REC_DOC_TYPES[$d['doc_type']] ?? $d['doc_type']) ?>, <?= h(number_format($d['file_size'] / 1024)) ?> KB, <?= h(fmt_dt($d['uploaded_at'])) ?><?= $d['uploader'] ? ' by ' . h($d['uploader']) : ' by the applicant' ?></small></div>
        <?php if ($canEdit): ?><form method="post" class="inline" data-confirm="Delete <?= h($d['title']) ?>?"><?= csrf_field() ?><input type="hidden" name="_action" value="delete_doc"><input type="hidden" name="doc_id" value="<?= (int)$d['id'] ?>"><button class="btn btn-sm btn-danger-outline" aria-label="Delete document">×</button></form><?php endif; ?></div>
    <?php endforeach; ?>
    </div>
    <?php if ($canEdit): ?>
    <form method="post" enctype="multipart/form-data" class="rec-upload"><?= csrf_field() ?><input type="hidden" name="_action" value="upload">
      <table class="psd-rows"><tbody id="avDocs"><tr><td><input type="file" name="docs[]" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" required></td><td><select name="doc_types[]"><?= options(REC_DOC_TYPES, 'resume') ?></select></td><td><input name="doc_titles[]" placeholder="Title (optional)" maxlength="150"></td></tr></tbody></table>
      <div class="form-actions"><button class="btn btn-primary btn-sm">Upload</button><span class="muted small">PDF, Word or image, up to 5 MB.</span></div>
    </form>
    <?php endif; ?>
  </div>
</div>
<div class="card"><div class="card-head"><h2>Applications (<?= count($apps) ?>)</h2></div>
  <div class="table-wrap"><table class="table compact"><thead><tr><th>Application</th><th>Vacancy</th><th>Applied</th><th>Stage</th><th class="actions"></th></tr></thead><tbody>
  <?php if (!$apps) echo empty_row(5, 'No application.'); foreach ($apps as $a): ?>
    <tr><td class="mono small"><?= h($a['application_no']) ?></td><td><?= h($a['title']) ?><small class="d-block muted"><?= h($a['vacancy_no']) ?>, vacancy <?= h(mb_strtolower(VACANCY_STATUSES[$a['vstatus']])) ?></small></td>
      <td class="nowrap"><?= h(fmt_date($a['applied_at'])) ?></td><td><?= rec_stage_badge($a['stage']) ?></td>
      <td class="actions"><a class="btn btn-sm" href="<?= h(url('application_view', ['id' => $a['id']])) ?>">Open</a></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?php if (can('applicants.create') && !$p['employee_id']): ?>
  <form method="post" class="filters rec-apply-form"><?= csrf_field() ?><input type="hidden" name="_action" value="apply">
    <label class="grow">Apply to another vacancy<select name="vacancy_id" required data-combo><?= options(rec_vacancy_options(), null, '— select —') ?></select></label>
    <button class="btn">Create application</button></form>
  <?php endif; ?>
</div>
<div class="card"><h2>History</h2>
  <?php if (!$events): ?><p class="muted">Nothing yet.</p><?php endif; ?>
  <ol class="rec-timeline">
  <?php foreach ($events as $ev): ?>
    <li><span class="rec-when"><?= h(fmt_dt($ev['created_at'])) ?></span><div><strong><?= h($ev['application_no']) ?></strong>
      <?= $ev['to_stage'] && $ev['event'] !== 'note' ? ($ev['from_stage'] ? h(REC_STAGES[$ev['from_stage']] ?? $ev['from_stage']) . ' to ' : '') . '<strong>' . h(REC_STAGES[$ev['to_stage']] ?? $ev['to_stage']) . '</strong>' : h(label($ev['event'])) ?>
      <?php if ($ev['note']): ?><span class="d-block small"><?= h($ev['note']) ?></span><?php endif; ?><span class="d-block small muted"><?= h($ev['who'] ?: 'Applicant / system') ?></span></div></li>
  <?php endforeach; ?></ol>
</div>
<?php page_footer();
