<?php
/**
 * v38: one application, from the first screening to the hiring: stage, screening notes and rating, interviews with
 * their panel and evaluations, the hiring recommendation, the job offer (sent, accepted, declined), the conversion of
 * the applicant into an employee, documents, notes and the full history of the application.
 */
$id = (int)get('id', 0);
$a = rec_application($id);
if (!$a) {
    throw new RuntimeException('Application not found.');
}
$canEdit = can('applications.edit');
$back = ['id' => $id];
if (is_post()) {
    $act = (string)post('_action');
    try {
        switch ($act) {
            case 'stage':
                [$ok, $m] = rec_set_stage($id, (string)post('to_stage'), trim((string)post('note')) ?: null, (bool)post('notify'));
                flash($ok ? 'success' : 'error', $m);
                break;
            case 'reject':
                $reason = trim((string)post('reason'));
                if ($reason === '') {
                    throw new RuntimeException('Give the reason of the rejection (kept in the history; not e-mailed).');
                }
                [$ok, $m] = rec_set_stage($id, 'rejected', $reason, (bool)post('notify'));
                flash($ok ? 'success' : 'error', $m);
                break;
            case 'screen':
                $r = (int)post('screening_rating');
                update('job_applications', ['screening_notes' => trim((string)post('screening_notes')) ?: null, 'screening_rating' => $r >= 1 && $r <= 5 ? $r : null, 'updated_at' => now()], 'id = ?', [$id]);
                rec_event($id, 'note', 'Screening notes updated' . ($r >= 1 && $r <= 5 ? ', rating ' . $r . ' / 5' : ''));
                audit('rec', 'application_screening', 'job_applications', $id, ['rating' => $r]);
                if ($a['stage'] === 'submitted' && post('to_screening')) {
                    rec_set_stage($id, 'screening', null);
                }
                flash('success', 'Screening saved.');
                break;
            case 'recommend':
                $rec = (string)post('recommendation');
                if (!isset(REC_RECOMMEND[$rec])) {
                    throw new RuntimeException('Choose the recommendation.');
                }
                update('job_applications', ['recommendation' => $rec, 'recommendation_notes' => trim((string)post('recommendation_notes')) ?: null,
                    'recommended_by' => user_id(), 'recommended_at' => now(), 'updated_at' => now()], 'id = ?', [$id]);
                rec_event($id, 'note', 'Hiring recommendation: ' . REC_RECOMMEND[$rec] . (trim((string)post('recommendation_notes')) !== '' ? '. ' . trim((string)post('recommendation_notes')) : ''));
                audit('rec', 'application_recommend', 'job_applications', $id, ['recommendation' => $rec]);
                flash('success', 'Recommendation saved.');
                break;
            case 'interview':
                $when = str_replace('T', ' ', (string)post('scheduled_at'));
                if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/', $when) || !strtotime($when)) {
                    throw new RuntimeException('Enter the date and time of the interview.');
                }
                $panel = array_values(array_filter(array_map('intval', (array)post('panel', []))));
                if (!$panel) {
                    throw new RuntimeException('Choose at least one interviewer.');
                }
                $mode = isset(INTERVIEW_MODES[post('mode')]) ? (string)post('mode') : 'onsite';
                $iid = insert('interviews', ['application_id' => $id, 'round_name' => mb_substr(trim((string)post('round_name')) ?: 'Interview', 0, 60),
                    'scheduled_at' => date('Y-m-d H:i:s', strtotime($when)), 'duration_min' => max(10, min(480, (int)post('duration_min') ?: 60)), 'mode' => $mode,
                    'location' => mb_substr(trim((string)post('location')), 0, 255) ?: null, 'notes' => mb_substr(trim((string)post('notes')), 0, 500) ?: null,
                    'status' => 'scheduled', 'created_by' => user_id(), 'created_at' => now()]);
                foreach ($panel as $uid) {
                    if (val('SELECT COUNT(*) FROM users WHERE id = ? AND is_active = 1', [$uid])) {
                        q('INSERT IGNORE INTO interview_panel (interview_id, user_id) VALUES (?, ?)', [$iid, $uid]);
                    }
                }
                rec_event($id, 'interview', trim((string)post('round_name')) . ' scheduled on ' . fmt_dt($when) . ' with ' . count($panel) . ' interviewer(s)');
                audit('rec', 'interview_schedule', 'interviews', $iid, ['application_id' => $id, 'panel' => $panel]);
                if (in_array($a['stage'], ['submitted', 'screening', 'shortlisted'], true)) {
                    rec_set_stage($id, 'interview', 'Interview scheduled');
                }
                $n = rec_notify_interview($iid, (bool)post('notify_applicant'));
                flash('success', 'Interview scheduled' . ($n ? '; ' . $n . ' e-mail(s) sent' : '') . '.');
                break;
            case 'interview_status':
                $i = row('SELECT * FROM interviews WHERE id = ? AND application_id = ?', [(int)post('interview_id'), $id]);
                $st = (string)post('status');
                if ($i && isset(INTERVIEW_STATUSES[$st])) {
                    update('interviews', ['status' => $st], 'id = ?', [(int)$i['id']]);
                    rec_event($id, 'interview', $i['round_name'] . ': ' . INTERVIEW_STATUSES[$st]);
                    audit('rec', 'interview_status', 'interviews', (int)$i['id'], ['status' => $st]);
                    flash('success', 'Interview marked ' . mb_strtolower(INTERVIEW_STATUSES[$st]) . '.');
                }
                break;
            case 'offer':
                $o = (int)post('offer_id') ? row("SELECT * FROM job_offers WHERE id = ? AND application_id = ? AND status = 'draft'", [(int)post('offer_id'), $id]) : null;
                $d = ['position' => mb_substr(trim((string)post('position')), 0, 100), 'job_id' => (int)post('job_id') ?: null, 'org_unit_id' => (int)post('org_unit_id') ?: null,
                    'branch_id' => (int)post('branch_id') ?: null, 'employment_type' => (string)post('employment_type'), 'rate_type' => post('rate_type') === 'daily' ? 'daily' : 'monthly',
                    'salary' => round((float)str_replace(',', '', (string)post('salary')), 2), 'allowances' => mb_substr(trim((string)post('allowances')), 0, 255) ?: null,
                    'start_date' => post('start_date') ?: null, 'respond_by' => post('respond_by') ?: null, 'terms' => trim((string)post('terms')) ?: null, 'updated_at' => now()];
                $err = [];
                if ($d['position'] === '') {
                    $err[] = 'Enter the position offered.';
                }
                if ($d['salary'] <= 0) {
                    $err[] = 'Enter the salary offered.';
                }
                if (!isset(rec_employment_types()[$d['employment_type']])) {
                    $err[] = 'Choose the employment type.';
                }
                if (!$d['start_date'] || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d['start_date'])) {
                    $err[] = 'Enter the proposed start date.';
                }
                if (!$d['org_unit_id'] || !$d['branch_id']) {
                    $err[] = 'Choose the department and the company / branch.';
                }
                if ($err) {
                    throw new RuntimeException(implode(' ', $err));
                }
                if ($o) {
                    update('job_offers', $d, 'id = ?', [(int)$o['id']]);
                    $oid = (int)$o['id'];
                } else {
                    if (val("SELECT COUNT(*) FROM job_offers WHERE application_id = ? AND status IN ('draft','sent','accepted')", [$id])) {
                        throw new RuntimeException('This application already has an offer in progress.');
                    }
                    $oid = insert('job_offers', $d + ['offer_no' => rec_next_no('OFR', 'job_offers', 'offer_no'), 'application_id' => $id, 'status' => 'draft',
                        'created_by' => user_id(), 'created_at' => now()]);
                    rec_event($id, 'offer', 'Job offer prepared: ' . $d['position'] . ', ' . peso($d['salary']) . ($d['rate_type'] === 'daily' ? ' a day' : ' a month'));
                }
                audit('rec', $o ? 'offer_update' : 'offer_create', 'job_offers', $oid, ['salary' => $d['salary'], 'start' => $d['start_date']]);
                if (post('send')) {
                    update('job_offers', ['status' => 'sent', 'sent_at' => now()], 'id = ?', [$oid]);
                    rec_event($id, 'offer', 'Job offer sent');
                    if ($a['stage'] !== 'offer') {
                        rec_set_stage($id, 'offer', 'Job offer sent', (bool)post('notify'));
                    } elseif (post('notify')) {
                        rec_mail_stage(rec_application($id), 'offer');
                    }
                }
                flash('success', post('send') ? 'Job offer sent.' : 'Job offer saved as a draft.');
                break;
            case 'offer_status':
                $o = row('SELECT * FROM job_offers WHERE id = ? AND application_id = ?', [(int)post('offer_id'), $id]);
                $st = (string)post('status');
                if (!$o || !in_array($st, ['sent', 'accepted', 'declined', 'withdrawn'], true)) {
                    throw new RuntimeException('Offer not found.');
                }
                $upd = ['status' => $st, 'updated_at' => now(), 'response_note' => mb_substr(trim((string)post('response_note')), 0, 255) ?: null];
                if ($st === 'sent') {
                    $upd['sent_at'] = now();
                } else {
                    $upd['responded_at'] = now();
                }
                update('job_offers', $upd, 'id = ?', [(int)$o['id']]);
                rec_event($id, 'offer', 'Job offer ' . mb_strtolower(OFFER_STATUSES[$st]) . ($upd['response_note'] ? ': ' . $upd['response_note'] : ''));
                audit('rec', 'offer_' . $st, 'job_offers', (int)$o['id'], ['note' => $upd['response_note']]);
                if ($st === 'sent' && $a['stage'] !== 'offer') {
                    rec_set_stage($id, 'offer', 'Job offer sent');
                }
                if ($st === 'declined' && post('reject_app')) {
                    rec_set_stage($id, 'withdrawn', 'Declined the job offer');
                }
                flash('success', 'Offer ' . $o['offer_no'] . ' marked ' . mb_strtolower(OFFER_STATUSES[$st]) . '.');
                break;
            case 'hire':
                [$ok, $m, $empId] = rec_hire($id, $_POST);
                flash($ok ? 'success' : 'error', $m);
                if ($ok && can('onboarding.view')) {
                    redirect('onboarding_view', ['id' => $empId]);
                }
                break;
            case 'note':
                $note = trim((string)post('note'));
                if ($note === '') {
                    throw new RuntimeException('Write the note.');
                }
                rec_event($id, 'note', $note);
                audit('rec', 'application_note', 'job_applications', $id);
                flash('success', 'Note added.');
                break;
            case 'upload':
                $n = 0;
                foreach (array_keys((array)($_FILES['docs']['name'] ?? [])) as $i) {
                    if (rec_store_document('docs', (int)$a['applicant_id'], $id, (string)(post('doc_types')[$i] ?? 'other'), (string)(post('doc_titles')[$i] ?? ''), (int)$i)) {
                        $n++;
                    }
                }
                if (!$n) {
                    throw new RuntimeException('Choose a file to upload.');
                }
                rec_event($id, 'document', $n . ' document(s) uploaded');
                flash('success', $n . ' document(s) uploaded.');
                break;
        }
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
    }
    redirect('application_view', $back);
}

$p = rec_applicant((int)$a['applicant_id']);
$v = rec_vacancy((int)$a['vacancy_id']);
$interviews = rows('SELECT * FROM interviews WHERE application_id = ? ORDER BY scheduled_at DESC', [$id]);
$panel = [];
foreach ($interviews ? rows('SELECT pn.*, u.full_name FROM interview_panel pn JOIN users u ON u.id = pn.user_id WHERE pn.interview_id IN (' . implode(',', array_map(fn($i) => (int)$i['id'], $interviews)) . ') ORDER BY u.full_name') : [] as $pn) {
    $panel[(int)$pn['interview_id']][] = $pn;
}
$offers = rows('SELECT o.*, ou.name AS unit_name, b.name AS branch_name FROM job_offers o LEFT JOIN org_units ou ON ou.id = o.org_unit_id LEFT JOIN branches b ON b.id = o.branch_id WHERE o.application_id = ? ORDER BY o.id DESC', [$id]);
$offer = $offers[0] ?? null;
$docs = rows('SELECT * FROM applicant_documents WHERE applicant_id = ? ORDER BY uploaded_at DESC, id DESC', [(int)$a['applicant_id']]);
$events = rows('SELECT e.*, u.full_name AS who FROM application_events e LEFT JOIN users u ON u.id = e.user_id WHERE e.application_id = ? ORDER BY e.id DESC', [$id]);
$eval = rec_evaluation_summary($id);
$hired = $a['stage'] === 'hired';
$closed = in_array($a['stage'], ['hired', 'rejected', 'withdrawn'], true);
$emp = $a['hired_employee_id'] ? row('SELECT id, employee_no FROM employees WHERE id = ?', [(int)$a['hired_employee_id']]) : null;
$actions = '<a class="btn" href="' . h(url('applicant_view', ['id' => $a['applicant_id']])) . '">Applicant profile</a> <a class="btn" href="' . h(url('vacancy_view', ['id' => $a['vacancy_id']])) . '">Vacancy</a>'
    . ($offer && can('job_offers.print') ? ' <a class="btn" target="_blank" href="' . h(url('offer_print', ['id' => $offer['id']])) . '">Print offer letter</a>' : '')
    . ($emp && can('employees.view') ? ' <a class="btn btn-primary" href="' . h(url('employee_view', ['id' => $emp['id']])) . '">201 file ' . h($emp['employee_no']) . '</a>' : '');
page_header(full_name($a, false), ['back' => url('applications', ['vacancy_id' => $a['vacancy_id']]), 'actions' => $actions,
    'subtitle' => h($a['application_no'] . ' for ' . $a['vacancy_title'] . ' (' . $a['vacancy_no'] . '), applied ' . fmt_dt($a['applied_at']))]);
$stepIdx = array_search($a['stage'], array_merge(REC_PIPELINE, ['hired']), true);
$jobs = pairs('SELECT id, name FROM jobs WHERE is_active = 1 ORDER BY name');
?>
<div class="card rec-steps-card">
  <ol class="rec-steps">
    <?php foreach (array_merge(REC_PIPELINE, ['hired']) as $i => $st): $cls = $stepIdx !== false && $i < $stepIdx ? 'done' : ($stepIdx === $i ? 'now' : ''); ?>
      <li class="<?= $cls ?>"><span><?= $i + 1 ?></span><?= h(REC_STAGES[$st]) ?></li>
    <?php endforeach; ?>
  </ol>
  <div class="rec-steps-foot">
    <div>Stage: <?= rec_stage_badge($a['stage']) ?> <span class="muted small">since <?= h(fmt_dt($a['stage_at'])) ?></span><?php if ($a['stage'] === 'rejected' && $a['reject_reason']): ?><span class="d-block small">Reason: <?= h($a['reject_reason']) ?></span><?php endif; ?></div>
    <?php if ($canEdit && !$hired): ?>
    <form method="post" class="rec-move"><?= csrf_field() ?><input type="hidden" name="_action" value="stage">
      <select name="to_stage" aria-label="Move to stage"><?= options(array_diff_key(REC_STAGES, ['hired' => 1, 'rejected' => 1, $a['stage'] => 1]), REC_PIPELINE[array_search($a['stage'], REC_PIPELINE, true) + 1] ?? null) ?></select>
      <input name="note" placeholder="Note (optional)" maxlength="255">
      <label class="check"><input type="checkbox" name="notify" value="1"> E-mail the applicant</label>
      <button class="btn btn-primary">Move</button>
    </form>
    <?php endif; ?>
  </div>
</div>

<div class="rec-split">
  <div>
    <!-- screening -->
    <div class="card"><h2>Screening</h2>
      <?php if ($canEdit && !$closed): ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="_action" value="screen">
        <div class="form-grid">
          <div class="field wide"><label>Screening notes (qualifications, documents, phone screening)</label><textarea name="screening_notes" rows="4"><?= h((string)$a['screening_notes']) ?></textarea></div>
          <div class="field"><label>Rating</label><select name="screening_rating"><?= options(['5' => '5, excellent', '4' => '4, very good', '3' => '3, good', '2' => '2, fair', '1' => '1, poor'], $a['screening_rating'] ? (string)$a['screening_rating'] : null, '— not rated —') ?></select></div>
          <?php if ($a['stage'] === 'submitted'): ?><label class="check"><input type="checkbox" name="to_screening" value="1" checked> Move to Screening</label><?php endif; ?>
        </div>
        <div class="form-actions"><button class="btn btn-primary btn-sm">Save screening</button></div>
      </form>
      <?php else: ?>
        <p><?= $a['screening_notes'] ? nl2br(h($a['screening_notes'])) : '<span class="muted">No screening notes.</span>' ?></p><?php if ($a['screening_rating']): ?><p class="small">Rating <?= h(rec_rating($a['screening_rating'])) ?></p><?php endif; ?>
      <?php endif; ?>
      <?php if ($a['cover_letter']): ?><h3 style="margin-top:14px">Cover letter</h3><div class="rec-text small"><?= nl2br(h($a['cover_letter'])) ?></div><?php endif; ?>
    </div>

    <!-- interviews -->
    <div class="card"><div class="card-head"><h2>Interviews (<?= count($interviews) ?>)</h2>
      <?php if ($eval['count']): ?><span class="small">Panel: <?= $eval['avg'] !== null ? h(rec_rating($eval['avg'])) . ', ' : '' ?><?= (int)$eval['hire'] ?> hire, <?= (int)$eval['hold'] ?> hold, <?= (int)$eval['reject'] ?> do not hire</span><?php endif; ?></div>
      <?php if (!$interviews): ?><p class="muted">No interview scheduled.</p><?php endif; ?>
      <?php foreach ($interviews as $i): ?>
        <div class="rec-interview">
          <div class="rec-interview-head"><div><strong><?= h($i['round_name']) ?></strong> <?= badge(['scheduled' => 'pending', 'completed' => 'approved', 'cancelled' => 'skipped', 'no_show' => 'rejected'][$i['status']], INTERVIEW_STATUSES[$i['status']]) ?>
            <span class="d-block small"><?= h(fmt_dt($i['scheduled_at'], 'D, M d, Y h:i A')) ?>, <?= (int)$i['duration_min'] ?> min., <?= h(INTERVIEW_MODES[$i['mode']]) ?><?= $i['location'] ? ': ' . h($i['location']) : '' ?></span></div>
            <?php if ($canEdit && !$closed): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="_action" value="interview_status"><input type="hidden" name="interview_id" value="<?= (int)$i['id'] ?>">
              <select name="status" data-autosubmit aria-label="Interview status"><?= options(INTERVIEW_STATUSES, $i['status']) ?></select></form><?php endif; ?></div>
          <table class="table compact rec-panel"><thead><tr><th>Interviewer</th><th>Rating</th><th>Recommendation</th><th>Comments</th></tr></thead><tbody>
          <?php foreach ($panel[(int)$i['id']] ?? [] as $pn): ?>
            <tr><td><?= h($pn['full_name']) ?></td><td><?= $pn['rating'] ? h(rec_rating($pn['rating'])) : '<span class="muted">Pending</span>' ?></td><td><?= h(REC_RECOMMEND[$pn['recommendation']] ?? '') ?></td>
              <td class="small"><?= $pn['strengths'] ? '<strong>+</strong> ' . nl2br(h($pn['strengths'])) : '' ?><?= $pn['concerns'] ? '<br><strong>−</strong> ' . nl2br(h($pn['concerns'])) : '' ?></td></tr>
          <?php endforeach; ?></tbody></table>
        </div>
      <?php endforeach; ?>
      <?php if ($canEdit && !$closed): ?>
      <details class="rec-more"><summary class="btn btn-sm">+ Schedule an interview</summary>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="_action" value="interview">
          <div class="form-grid">
            <div class="field"><label>Round</label><input name="round_name" value="<?= h($interviews ? 'Final interview' : 'Initial interview') ?>" maxlength="60" required></div>
            <div class="field"><label>Date and time</label><input type="datetime-local" name="scheduled_at" required value="<?= h(date('Y-m-d\T09:00', strtotime('+1 day'))) ?>"></div>
            <div class="field"><label>Duration (minutes)</label><input type="number" name="duration_min" value="60" min="10" max="480"></div>
            <div class="field"><label>Mode</label><select name="mode"><?= options(INTERVIEW_MODES, 'onsite') ?></select></div>
            <div class="field wide"><label>Location / meeting link</label><input name="location" maxlength="255" placeholder="e.g. HR Office, 2nd floor, or the video call link"></div>
            <div class="field wide"><?= multi_pick('panel', 'Interviewers', rec_interviewer_options(), [], 'Choose the interviewers') ?></div>
            <div class="field wide"><label>Notes for the panel</label><input name="notes" maxlength="500"></div>
            <label class="check"><input type="checkbox" name="notify_applicant" value="1" checked> E-mail the invitation to the applicant</label>
          </div>
          <div class="form-actions"><button class="btn btn-primary btn-sm">Schedule</button><span class="muted small">The interviewers are e-mailed and evaluate in My Interviews.</span></div>
        </form></details>
      <?php endif; ?>
    </div>

    <!-- recommendation -->
    <div class="card"><h2>Hiring recommendation</h2>
      <?php if ($a['recommendation']): ?><p><strong><?= h(REC_RECOMMEND[$a['recommendation']]) ?></strong> <span class="muted small">by <?= h((string)val('SELECT full_name FROM users WHERE id = ?', [(int)$a['recommended_by']])) ?>, <?= h(fmt_dt($a['recommended_at'])) ?></span></p>
        <?php if ($a['recommendation_notes']): ?><div class="rec-text small"><?= nl2br(h($a['recommendation_notes'])) ?></div><?php endif; ?><?php endif; ?>
      <?php if ($canEdit && !$closed): ?>
      <form method="post" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="_action" value="recommend">
        <div class="form-grid"><div class="field"><label>Recommendation</label><select name="recommendation" required><?= options(REC_RECOMMEND, $a['recommendation'] ?: null, '— select —') ?></select></div>
          <div class="field wide"><label>Basis of the recommendation</label><textarea name="recommendation_notes" rows="2"><?= h((string)$a['recommendation_notes']) ?></textarea></div></div>
        <div class="form-actions"><button class="btn btn-sm">Save recommendation</button></div></form>
      <?php endif; ?>
    </div>
  </div>

  <div>
    <!-- offer -->
    <div class="card"><h2>Job offer</h2>
      <?php foreach ($offers as $o): ?>
        <div class="rec-offer<?= $o !== $offer ? ' is-old' : '' ?>">
          <div class="rec-offer-head"><strong><?= h($o['offer_no']) ?></strong> <?= rec_offer_badge($o['status']) ?></div>
          <dl class="kv">
            <dt>Position</dt><dd><?= h($o['position']) ?></dd>
            <dt>Department</dt><dd><?= h((string)$o['unit_name']) ?></dd>
            <dt>Company / branch</dt><dd><?= h((string)$o['branch_name']) ?></dd>
            <dt>Employment</dt><dd><?= h(EMPLOYMENT_STATUSES[$o['employment_type']] ?? $o['employment_type']) ?></dd>
            <dt>Salary</dt><dd><?= h(peso($o['salary'])) ?> <?= $o['rate_type'] === 'daily' ? 'a day' : 'a month' ?><?= $o['allowances'] ? '<span class="d-block small">' . h($o['allowances']) . '</span>' : '' ?></dd>
            <dt>Start date</dt><dd><?= h(fmt_date($o['start_date'], 'l, M d, Y')) ?></dd>
            <?php if ($o['respond_by']): ?><dt>Respond by</dt><dd><?= h(fmt_date($o['respond_by'])) ?></dd><?php endif; ?>
            <?php if ($o['responded_at']): ?><dt>Response</dt><dd><?= h(fmt_dt($o['responded_at'])) ?><?= $o['response_note'] ? ': ' . h($o['response_note']) : '' ?></dd><?php endif; ?>
          </dl>
          <?php if ($o === $offer && $canEdit && !$hired && in_array($o['status'], ['draft', 'sent'], true)): ?>
          <form method="post" class="rec-offer-actions"><?= csrf_field() ?><input type="hidden" name="_action" value="offer_status"><input type="hidden" name="offer_id" value="<?= (int)$o['id'] ?>">
            <input name="response_note" placeholder="Note (optional)" maxlength="255">
            <?php if ($o['status'] === 'draft'): ?><button class="btn btn-sm btn-primary" name="status" value="sent">Mark as sent</button><?php endif; ?>
            <button class="btn btn-sm btn-success" name="status" value="accepted">Accepted</button>
            <button class="btn btn-sm btn-danger-outline" name="status" value="declined" data-confirm="Record that the applicant declined the offer?">Declined</button>
            <button class="btn btn-sm" name="status" value="withdrawn" data-confirm="Withdraw this offer?">Withdraw</button>
            <label class="check small"><input type="checkbox" name="reject_app" value="1" checked> When declined, close the application</label>
          </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php
        $canOffer = $canEdit && !$closed && (!$offer || in_array($offer['status'], ['declined', 'withdrawn', 'draft'], true));
        $draft = $offer && $offer['status'] === 'draft' ? $offer : null;
        $ov = $draft ?: ['position' => $v['position'] ?: $v['title'], 'job_id' => $v['job_id'], 'org_unit_id' => $v['org_unit_id'], 'branch_id' => $v['branch_id'],
            'employment_type' => $v['employment_type'], 'rate_type' => 'monthly', 'salary' => $v['salary_min'] ?: '', 'allowances' => '',
            'start_date' => add_days(today(), 14), 'respond_by' => add_days(today(), 5), 'terms' => ''];
      ?>
      <?php if (!$offers): ?><p class="muted">No offer yet.<?= in_array($a['stage'], ['interview', 'shortlisted'], true) ? ' Prepare it once the interviews are done.' : '' ?></p><?php endif; ?>
      <?php if ($canOffer): ?>
      <details class="rec-more"<?= $draft ? ' open' : '' ?>><summary class="btn btn-sm"><?= $draft ? 'Edit the draft offer' : '+ Prepare a job offer' ?></summary>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="_action" value="offer"><input type="hidden" name="offer_id" value="<?= (int)($draft['id'] ?? 0) ?>">
          <div class="form-grid">
            <div class="field wide"><label>Position offered</label><input name="position" value="<?= h($ov['position']) ?>" maxlength="100" required></div>
            <div class="field"><label>Job Title</label><select name="job_id"><?= options($jobs, $ov['job_id'] ?: null, '— none —') ?></select></div>
            <div class="field"><label>Department</label><select name="org_unit_id" required><?= options(org_unit_options(), $ov['org_unit_id'] ?: null, '— select —') ?></select></div>
            <div class="field"><label>Company / branch</label><select name="branch_id" required><?= options(branch_options(), $ov['branch_id'] ?: null, '— select —') ?></select></div>
            <div class="field"><label>Employment type</label><select name="employment_type"><?= options(rec_employment_types(), $ov['employment_type']) ?></select></div>
            <div class="field"><label>Salary</label><input type="number" step="0.01" min="0" name="salary" value="<?= h($ov['salary']) ?>" required></div>
            <div class="field"><label>Rate</label><select name="rate_type"><?= options(['monthly' => 'Monthly', 'daily' => 'Daily'], $ov['rate_type']) ?></select></div>
            <div class="field"><label>Proposed start date</label><input type="date" name="start_date" value="<?= h($ov['start_date']) ?>" required></div>
            <div class="field"><label>Respond by</label><input type="date" name="respond_by" value="<?= h($ov['respond_by']) ?>"></div>
            <div class="field wide"><label>Allowances / benefits</label><input name="allowances" value="<?= h((string)$ov['allowances']) ?>" maxlength="255" placeholder="e.g. Rice allowance 1,500 a month, HMO after regularization"></div>
            <div class="field wide"><label>Other terms</label><textarea name="terms" rows="3" placeholder="Probationary period, working hours, place of assignment ..."><?= h((string)$ov['terms']) ?></textarea></div>
            <label class="check"><input type="checkbox" name="notify" value="1" checked> E-mail the applicant when sent</label>
          </div>
          <div class="form-actions"><button class="btn" name="send" value="0">Save as draft</button> <button class="btn btn-primary" name="send" value="1">Send the offer</button></div>
        </form></details>
      <?php endif; ?>
    </div>

    <!-- hire -->
    <?php if ($hired && $emp): ?>
      <div class="card rec-hired"><h2>Hired</h2><p><?= h(full_name($a, false)) ?> is employee <strong><?= h($emp['employee_no']) ?></strong> since <?= h(fmt_dt($a['hired_at'])) ?>.</p>
        <p><?php if (can('employees.view')): ?><a class="btn btn-sm" href="<?= h(url('employee_view', ['id' => $emp['id']])) ?>">Open the 201 file</a><?php endif; ?>
          <?php if (can('onboarding.view')): ?> <a class="btn btn-sm" href="<?= h(url('onboarding_view', ['id' => $emp['id']])) ?>">Onboarding checklist</a><?php endif; ?></p></div>
    <?php elseif ($offer && $offer['status'] === 'accepted' && can('applications.approve')): ?>
      <div class="card rec-hire-card"><h2>Hire the applicant</h2>
        <p class="small muted">Creates the employee record from the applicant profile and the accepted offer (position, department, company / branch, salary, employment type, start date as date hired).</p>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="_action" value="hire">
          <div class="form-grid">
            <div class="field"><label>Employee No.</label><input name="employee_no" value="<?= h(next_employee_no()) ?>" maxlength="20" required></div>
            <div class="field"><label>Pay group</label><select name="pay_group_id" required><?= options(pay_group_options(), null, '— select —') ?></select></div>
            <div class="field"><label>Shift</label><select name="shift_id"><?= options(pairs("SELECT id, CONCAT(code, ' — ', name) FROM shifts WHERE is_active = 1 ORDER BY code"), null, '— default —') ?></select></div>
            <div class="field"><label>Immediate Superior</label><select name="supervisor_id" data-combo><?= options(employee_options(), null, '— none —') ?></select></div>
            <div class="field"><label>Employee type</label><select name="employee_type_id"><?= options(pairs('SELECT id, name FROM emp_types WHERE is_active = 1 ORDER BY name'), null, '— select —') ?></select></div>
            <div class="field"><label>Employee group</label><select name="employee_group_id"><?= options(emp_group_options(), null, '— select —') ?></select></div>
            <label class="check"><input type="checkbox" name="copy_documents" value="1" checked> Copy the applicant's documents to the 201 file</label>
            <label class="check"><input type="checkbox" name="onboarding" value="1" checked> Create the onboarding checklist</label>
            <label class="check"><input type="checkbox" name="create_account" value="1" checked> Create the self-service account</label>
          </div>
          <?php if (!$p['gender']): ?><p class="small text-warn">The sex of the applicant is not in the profile: <a href="<?= h(url('applicant_edit', ['id' => $p['id']])) ?>">complete the profile</a> first.</p><?php endif; ?>
          <div class="form-actions"><button class="btn btn-success" data-confirm="Create the employee record of <?= h(full_name($a, false)) ?>?">Hire and create the employee</button></div>
        </form></div>
    <?php endif; ?>

    <!-- reject -->
    <?php if ($canEdit && !$closed && can('applications.reject')): ?>
    <div class="card"><details class="rec-more"><summary class="btn btn-sm btn-danger-outline">Reject the application</summary>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="_action" value="reject">
        <div class="form-grid"><div class="field wide"><label>Reason (kept in the history)</label><input name="reason" maxlength="255" required></div>
          <label class="check"><input type="checkbox" name="notify" value="1" checked> Send the regret e-mail to the applicant</label></div>
        <div class="form-actions"><button class="btn btn-danger" data-confirm="Reject this application?">Reject</button></div></form></details></div>
    <?php endif; ?>

    <!-- applicant -->
    <div class="card"><h2>Applicant</h2>
      <dl class="kv">
        <dt>E-mail</dt><dd><a href="mailto:<?= h($p['email']) ?>"><?= h($p['email']) ?></a></dd>
        <dt>Phone</dt><dd><?= h((string)$p['phone']) ?></dd>
        <dt>Education</dt><dd><?= h(trim((EDUCATION_LEVELS[$p['education_level']] ?? '') . ($p['course'] ? ', ' . $p['course'] : ''), ', ')) ?></dd>
        <dt>Experience</dt><dd><?= $p['years_experience'] !== null ? h(rtrim(rtrim((string)$p['years_experience'], '0'), '.')) . ' year(s)' : '' ?></dd>
        <dt>Expected salary</dt><dd><?= $p['expected_salary'] !== null ? h(peso($p['expected_salary'])) : '' ?></dd>
      </dl>
      <h3 style="margin-top:14px">Documents</h3>
      <div class="rec-docs"><?php if (!$docs): ?><p class="muted small">No document.</p><?php endif; ?>
        <?php foreach ($docs as $d): ?><div class="rec-doc"><div><a href="<?= h(upload_url($d['file_path'])) ?>" target="_blank" rel="noopener"><?= h($d['title']) ?></a><small class="d-block muted"><?= h(REC_DOC_TYPES[$d['doc_type']] ?? '') ?>, <?= h(fmt_date($d['uploaded_at'])) ?></small></div></div><?php endforeach; ?></div>
      <?php if ($canEdit): ?>
      <form method="post" enctype="multipart/form-data" class="rec-upload"><?= csrf_field() ?><input type="hidden" name="_action" value="upload">
        <table class="psd-rows"><tbody><tr><td><input type="file" name="docs[]" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" required></td><td><select name="doc_types[]"><?= options(REC_DOC_TYPES, 'certificate') ?></select></td></tr></tbody></table>
        <div class="form-actions"><button class="btn btn-sm">Upload</button></div></form>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="card"><div class="card-head"><h2>History</h2></div>
  <?php if ($canEdit): ?><form method="post" class="filters rec-note"><?= csrf_field() ?><input type="hidden" name="_action" value="note">
    <label class="grow">Add a note<input name="note" maxlength="500" required placeholder="Phone call, reference check, reminder ..."></label><button class="btn">Add note</button></form><?php endif; ?>
  <ol class="rec-timeline">
  <?php foreach ($events as $ev): ?>
    <li><span class="rec-when"><?= h(fmt_dt($ev['created_at'])) ?></span><div>
      <?php if ($ev['event'] === 'stage' || $ev['event'] === 'hire'): ?><?= $ev['from_stage'] ? h(REC_STAGES[$ev['from_stage']] ?? $ev['from_stage']) . ' to ' : '' ?><strong><?= h(REC_STAGES[$ev['to_stage']] ?? (string)$ev['to_stage']) ?></strong>
      <?php else: ?><strong><?= h(['note' => 'Note', 'interview' => 'Interview', 'evaluation' => 'Evaluation', 'offer' => 'Job offer', 'document' => 'Documents'][$ev['event']] ?? label($ev['event'])) ?></strong><?php endif; ?>
      <?php if ($ev['note']): ?><span class="d-block small"><?= h($ev['note']) ?></span><?php endif; ?><span class="d-block small muted"><?= h($ev['who'] ?: 'Applicant / system') ?></span></div></li>
  <?php endforeach; ?></ol>
</div>
<?php page_footer();
