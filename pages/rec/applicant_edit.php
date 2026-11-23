<?php
/**
 * v38: create / edit an applicant (walk-in, referral, job board ...): profile, contact, education, experience, and
 * for a new applicant the vacancy he applies for and his resume and other documents.
 */
$id = (int)get('id', 0);
$p = $id ? rec_applicant($id) : null;
if ($id && !$p) {
    throw new RuntimeException('Applicant not found.');
}
if (is_post()) {
    if (post('_action') === 'delete' && $p) {
        if ($p['employee_id'] || val("SELECT COUNT(*) FROM job_applications WHERE applicant_id = ? AND stage IN ('offer','hired')", [$id])) {
            flash('error', 'An applicant with a job offer or hired cannot be deleted.');
            redirect('applicant_view', ['id' => $id]);
        }
        $docs = rows('SELECT file_path FROM applicant_documents WHERE applicant_id = ?', [$id]);
        tx(function () use ($id) {
            $apps = array_map('intval', q('SELECT id FROM job_applications WHERE applicant_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN));
            if ($apps) {
                $in = implode(',', $apps);
                q("DELETE FROM interview_panel WHERE interview_id IN (SELECT id FROM interviews WHERE application_id IN ($in))");
                q("DELETE FROM interviews WHERE application_id IN ($in)");
                q("DELETE FROM application_events WHERE application_id IN ($in)");
                q("DELETE FROM job_offers WHERE application_id IN ($in)");
                q("DELETE FROM job_applications WHERE id IN ($in)");
            }
            q('DELETE FROM applicant_documents WHERE applicant_id = ?', [$id]);
            q('DELETE FROM applicants WHERE id = ?', [$id]);
        });
        foreach ($docs as $d) {
            @unlink(upload_dir() . '/' . $d['file_path']);
        }
        audit('rec', 'applicant_delete', 'applicants', $id, ['applicant_no' => $p['applicant_no'], 'name' => full_name($p, false)]);
        flash('success', 'Applicant ' . $p['applicant_no'] . ' and his applications and documents were deleted (data privacy).');
        redirect('applicants');
    }
    [$d, $err] = rec_applicant_input($_POST);
    if (!$err && ($dupId = (int)val('SELECT id FROM applicants WHERE email = ? AND id <> ?', [$d['email'], $id]))) {
        $err[] = 'Another applicant already has the e-mail ' . $d['email'] . ' (' . val('SELECT applicant_no FROM applicants WHERE id = ?', [$dupId]) . '): open that profile and add the application there.';
    }
    $vacId = (int)post('vacancy_id');
    if (!$p && !$vacId && !$err) {
        $err[] = 'Choose the vacancy he / she applies for.';
    }
    if ($err) {
        flash('error', implode(' ', $err));
        $_SESSION['apl_old'] = $_POST;
        redirect('applicant_edit', array_filter(['id' => $id ?: null, 'vacancy_id' => get('vacancy_id')]));
    }
    try {
        $msg = tx(function () use ($p, $id, $d, $vacId) {
            if ($p) {
                update('applicants', $d + ['updated_at' => now()], 'id = ?', [$id]);
                audit('rec', 'applicant_update', 'applicants', $id);
                return [$id, null];
            }
            $newId = insert('applicants', $d + ['applicant_no' => rec_next_no('APL', 'applicants', 'applicant_no', 5), 'created_by' => user_id(), 'created_at' => now(), 'updated_at' => now()]);
            $appId = rec_create_application($newId, $vacId, (string)post('cover_letter'));
            rec_store_document('resume', $newId, $appId, 'resume', 'Resume');
            foreach (array_keys((array)($_FILES['docs']['name'] ?? [])) as $i) {
                rec_store_document('docs', $newId, $appId, (string)(post('doc_types')[$i] ?? 'other'), '', (int)$i);
            }
            audit('rec', 'applicant_create', 'applicants', $newId, ['via' => 'hr']);
            return [$newId, $appId];
        });
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
        $_SESSION['apl_old'] = $_POST;
        redirect('applicant_edit', array_filter(['id' => $id ?: null, 'vacancy_id' => get('vacancy_id')]));
    }
    [$aid, $appId] = $msg;
    if ($appId) {
        rec_notify_new(rec_application($appId));
        flash('success', 'Applicant saved and the application ' . val('SELECT application_no FROM job_applications WHERE id = ?', [$appId]) . ' created.');
        redirect('application_view', ['id' => $appId]);
    }
    flash('success', 'Applicant profile saved.');
    redirect('applicant_view', ['id' => $aid]);
}
$old = $_SESSION['apl_old'] ?? null;
unset($_SESSION['apl_old']);
$vals = $old ?? ($p ?: ['source' => 'walk_in']);
page_header($p ? 'Edit applicant ' . $p['applicant_no'] : 'New applicant', ['back' => $p ? url('applicant_view', ['id' => $id]) : url('applicants'),
    'subtitle' => $p ? '' : 'For walk-in, referred or job-board applicants. Applicants of the careers page are recorded by themselves.']);
?>
<form method="post" enctype="multipart/form-data" class="card"><?= csrf_field() ?><input type="hidden" name="_action" value="save"><input type="hidden" name="id" value="<?= (int)$id ?>">
  <?php if (!$p): ?>
  <h3 class="rec-sub" style="margin-top:0">Application</h3>
  <div class="form-grid">
    <div class="field wide"><label>Vacancy applied for</label><select name="vacancy_id" required data-combo><?= options(rec_vacancy_options(), (int)($old['vacancy_id'] ?? get('vacancy_id', 0)) ?: null, '— select —') ?></select></div>
  </div>
  <?php endif; ?>
  <h3 class="rec-sub"<?= $p ? ' style="margin-top:0"' : '' ?>>Personal information</h3>
  <?= rec_applicant_fields($vals) ?>
  <?php if (!$p): ?>
  <h3 class="rec-sub">Resume and documents</h3>
  <div class="form-grid">
    <div class="field"><label>Resume / CV (PDF, Word or image, up to 5 MB)</label><input type="file" name="resume" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"></div>
    <div class="field wide"><label>Cover letter / notes</label><textarea name="cover_letter" rows="3"><?= h($old['cover_letter'] ?? '') ?></textarea></div>
  </div>
  <table class="psd-rows" style="margin-top:8px"><thead><tr><th>Other document</th><th>Type</th><th></th></tr></thead>
    <tbody id="aplDocs"><tr><td><input type="file" name="docs[]" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"></td><td><select name="doc_types[]"><?= options(REC_DOC_TYPES, 'certificate') ?></select></td><td><button type="button" class="btn btn-sm btn-danger-outline remove-row" aria-label="Remove">×</button></td></tr></tbody></table>
  <template id="aplDocs-tpl"><tr><td><input type="file" name="docs[]" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"></td><td><select name="doc_types[]"><?= options(REC_DOC_TYPES, 'certificate') ?></select></td><td><button type="button" class="btn btn-sm btn-danger-outline remove-row" aria-label="Remove">×</button></td></tr></template>
  <button type="button" class="btn btn-sm" data-add-row="aplDocs" style="margin-top:6px">+ Add document</button>
  <?php endif; ?>
  <div class="form-actions"><button class="btn btn-primary">Save applicant</button> <a class="btn" href="<?= h($p ? url('applicant_view', ['id' => $id]) : url('applicants')) ?>">Cancel</a>
    <?php if ($p && can('applicants.delete')): ?><button class="btn btn-danger-outline" name="_action" value="delete" formnovalidate data-confirm="Delete <?= h(full_name($p, false)) ?>, his applications and documents? This cannot be undone.">Delete applicant</button><?php endif; ?></div>
</form>
<?php page_footer();
