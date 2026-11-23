<?php
/**
 * v38: My Interviews: the interviews the user sits in as an interviewer, with the applicant's resume and documents,
 * and his evaluation (rating, recommendation, strengths, concerns).
 */
$uid = (int)user_id();
if (is_post() && post('_action') === 'evaluate') {
    $pn = row('SELECT pn.*, i.application_id, i.round_name, i.status FROM interview_panel pn JOIN interviews i ON i.id = pn.interview_id WHERE pn.id = ? AND pn.user_id = ?', [(int)post('panel_id'), $uid]);
    $r = (int)post('rating');
    $rec = (string)post('recommendation');
    if (!$pn) {
        flash('error', 'Interview not found.');
    } elseif ($pn['status'] === 'cancelled') {
        flash('error', 'This interview was cancelled.');
    } elseif ($r < 1 || $r > 5 || !isset(REC_RECOMMEND[$rec])) {
        flash('error', 'Give the rating (1 to 5) and your recommendation.');
    } else {
        update('interview_panel', ['rating' => $r, 'recommendation' => $rec, 'strengths' => trim((string)post('strengths')) ?: null, 'concerns' => trim((string)post('concerns')) ?: null,
            'evaluated_at' => now()], 'id = ?', [(int)$pn['id']]);
        // every interviewer has evaluated an interview that took place: it is completed
        if ($pn['status'] === 'scheduled' && !val('SELECT COUNT(*) FROM interview_panel WHERE interview_id = ? AND evaluated_at IS NULL', [(int)$pn['interview_id']])
            && val('SELECT scheduled_at <= ? FROM interviews WHERE id = ?', [now(), (int)$pn['interview_id']])) {
            update('interviews', ['status' => 'completed'], 'id = ?', [(int)$pn['interview_id']]);
        }
        rec_event((int)$pn['application_id'], 'evaluation', $pn['round_name'] . ': rated ' . $r . ' / 5, ' . REC_RECOMMEND[$rec]);
        audit('rec', 'interview_evaluate', 'interview_panel', (int)$pn['id'], ['rating' => $r, 'recommendation' => $rec]);
        flash('success', 'Evaluation saved.');
    }
    redirect('my_interviews', array_filter(['show' => get('show')]));
}
$show = get('show') === 'past' ? 'past' : 'upcoming';
$list = rows("SELECT pn.id AS panel_id, pn.rating, pn.recommendation, pn.strengths, pn.concerns, pn.evaluated_at, i.*, a.application_no, a.applicant_id, a.stage,
                     p.last_name, p.first_name, p.middle_name, p.suffix, p.email, p.phone, p.education_level, p.course, p.school, p.years_experience, p.current_employer, p.current_position, p.skills,
                     v.title, v.qualifications
              FROM interview_panel pn JOIN interviews i ON i.id = pn.interview_id JOIN job_applications a ON a.id = i.application_id
              JOIN applicants p ON p.id = a.applicant_id JOIN job_vacancies v ON v.id = a.vacancy_id
              WHERE pn.user_id = ? AND " . ($show === 'past' ? '(i.scheduled_at < ? OR pn.evaluated_at IS NOT NULL)' : '(i.scheduled_at >= ? OR (pn.evaluated_at IS NULL AND i.status <> \'cancelled\'))') . '
              ORDER BY i.scheduled_at ' . ($show === 'past' ? 'DESC' : 'ASC') . ' LIMIT 200', [$uid, date('Y-m-d') . ' 00:00:00']);
$docs = [];
foreach ($list ? rows('SELECT * FROM applicant_documents WHERE applicant_id IN (' . implode(',', array_unique(array_map(fn($x) => (int)$x['applicant_id'], $list))) . ') ORDER BY id') : [] as $d) {
    $docs[(int)$d['applicant_id']][] = $d;
}
page_header('My Interviews', ['subtitle' => 'Applicants you interview: their profile and documents, and your evaluation for HR.']);
?>
<div class="tabs-inline">
  <a class="btn<?= $show === 'upcoming' ? ' btn-primary' : '' ?>" href="<?= h(url('my_interviews')) ?>">Upcoming and to evaluate</a>
  <a class="btn<?= $show === 'past' ? ' btn-primary' : '' ?>" href="<?= h(url('my_interviews', ['show' => 'past'])) ?>">Past</a>
</div>
<?php if (!$list): ?><div class="card"><p class="muted">No interview <?= $show === 'past' ? 'in the past' : 'scheduled for you' ?>.</p></div><?php endif; ?>
<?php foreach ($list as $i): ?>
<div class="card rec-myint">
  <div class="card-head"><div><h2><?= h(full_name($i, false)) ?></h2>
    <div class="sub"><?= h($i['title']) ?>, <?= h($i['round_name']) ?>: <?= h(fmt_dt($i['scheduled_at'], 'l, M d, Y h:i A')) ?>, <?= (int)$i['duration_min'] ?> min., <?= h(INTERVIEW_MODES[$i['mode']]) ?><?= $i['location'] ? ': ' . h($i['location']) : '' ?></div></div>
    <?= badge(['scheduled' => 'pending', 'completed' => 'approved', 'cancelled' => 'skipped', 'no_show' => 'rejected'][$i['status']], INTERVIEW_STATUSES[$i['status']]) ?></div>
  <div class="rec-split">
    <div>
      <dl class="kv">
        <dt>Education</dt><dd><?= h(trim((EDUCATION_LEVELS[$i['education_level']] ?? '') . ($i['course'] ? ', ' . $i['course'] : '') . ($i['school'] ? ', ' . $i['school'] : ''), ', ')) ?></dd>
        <dt>Experience</dt><dd><?= $i['years_experience'] !== null ? h(rtrim(rtrim((string)$i['years_experience'], '0'), '.')) . ' year(s)' : '' ?><?= $i['current_employer'] ? ', ' . h(trim($i['current_position'] . ' at ' . $i['current_employer'])) : '' ?></dd>
        <?php if ($i['skills']): ?><dt>Skills</dt><dd class="small"><?= nl2br(h($i['skills'])) ?></dd><?php endif; ?>
        <dt>Documents</dt><dd><?php foreach ($docs[(int)$i['applicant_id']] ?? [] as $d): ?><a class="d-block" href="<?= h(upload_url($d['file_path'])) ?>" target="_blank" rel="noopener"><?= h($d['title']) ?></a><?php endforeach; ?><?= empty($docs[(int)$i['applicant_id']]) ? '<span class="muted">None</span>' : '' ?></dd>
        <?php if ($i['notes']): ?><dt>Notes from HR</dt><dd><?= h($i['notes']) ?></dd><?php endif; ?>
      </dl>
      <?php if ($i['qualifications']): ?><details class="rec-more"><summary class="btn btn-sm">Qualifications of the vacancy</summary><div class="rec-text small"><?= nl2br(h($i['qualifications'])) ?></div></details><?php endif; ?>
    </div>
    <form method="post" class="rec-eval"><?= csrf_field() ?><input type="hidden" name="_action" value="evaluate"><input type="hidden" name="panel_id" value="<?= (int)$i['panel_id'] ?>">
      <h3><?= $i['evaluated_at'] ? 'Your evaluation (' . h(fmt_dt($i['evaluated_at'])) . ')' : 'Your evaluation' ?></h3>
      <div class="rec-stars" role="radiogroup" aria-label="Rating">
        <?php for ($s = 1; $s <= 5; $s++): ?><label><input type="radio" name="rating" value="<?= $s ?>"<?= (int)$i['rating'] === $s ? ' checked' : '' ?> required><span><?= $s ?></span></label><?php endfor; ?>
        <small class="muted">1 poor, 5 excellent</small></div>
      <div class="field"><label>Recommendation</label><select name="recommendation" required><?= options(REC_RECOMMEND, $i['recommendation'] ?: null, '— select —') ?></select></div>
      <div class="field"><label>Strengths</label><textarea name="strengths" rows="2"><?= h((string)$i['strengths']) ?></textarea></div>
      <div class="field"><label>Concerns</label><textarea name="concerns" rows="2"><?= h((string)$i['concerns']) ?></textarea></div>
      <?php if ($i['status'] !== 'cancelled'): ?><div class="form-actions"><button class="btn btn-primary btn-sm">Save evaluation</button></div><?php endif; ?>
    </form>
  </div>
</div>
<?php endforeach; ?>
<?php page_footer();
