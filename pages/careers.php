<?php
/**
 * v38: public careers page. Lists the open vacancies of the company (search), shows one with its description and
 * qualifications, and takes the online application: profile, resume and supporting documents, cover letter and the
 * data privacy consent. An applicant who applied before (same e-mail) keeps one profile with all his applications.
 * Multi-company: index.php?p=careers&company=COMPANYCODE names the company (app/tenancy.php).
 */
$coCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)get('company', '')));
$cUrl = fn(array $extra = []) => url('careers', ($coCode !== '' ? ['company' => $coCode] : []) + $extra);
$coName = (string)setting('company_name', app_name());
$title = trim((string)setting('careers_title', 'Careers')) ?: 'Careers';
$closed = null;
if (master_db() && $coCode !== '' && !company_by_code($coCode)) {
    $closed = 'We could not find this company. Please check the link you were given.';
} elseif (setting('careers_enabled', '1') !== '1') {
    $closed = 'Our careers page is not open at the moment. Please check again later.';
}

$vid = (int)get('v', 0);
$vac = null;
if (!$closed && $vid) {
    $vac = row("SELECT v.*, ou.name AS unit_name, b.name AS branch_name FROM job_vacancies v LEFT JOIN org_units ou ON ou.id = v.org_unit_id
                LEFT JOIN branches b ON b.id = v.branch_id WHERE v.id = ? AND v.is_public = 1 AND v.status IN ('open','closed','filled')", [$vid]);
}
$accepting = $vac && $vac['status'] === 'open' && (!$vac['deadline'] || $vac['deadline'] >= today());
$errors = [];
$old = [];

if (!$closed && is_post() && $vac) {
    $old = $_POST;
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $recent = array_filter((array)($_SESSION['careers_posts'] ?? []), fn($t) => $t > time() - 3600);
    $stored = [];
    try {
        if (!$accepting) {
            throw new RuntimeException('This vacancy is no longer accepting applications.');
        }
        // simple bot checks: a hidden field people leave empty, and a form filled in under 4 seconds
        if (trim((string)post('website', '')) !== '' || time() - (int)($_SESSION['careers_form_at'] ?? 0) < 4) {
            throw new RuntimeException('Your application could not be sent. Please wait a moment and try again.');
        }
        $ipCount = (int)val("SELECT COUNT(*) FROM audit_log WHERE module = 'rec' AND action = 'application_create' AND ip_address = ? AND created_at >= ?", [$ip, date('Y-m-d H:i:s', time() - 3600)]);
        if (count($recent) >= 5 || $ipCount >= 10) {
            throw new RuntimeException('Too many applications were sent from this connection. Please try again in an hour.');
        }
        [$d, $errors] = rec_applicant_input($_POST, true);
        if (!post('consent')) {
            $errors[] = 'Please give your consent to the processing of your personal information.';
        }
        $rf = $_FILES['resume'] ?? null;
        if (!$rf || ($rf['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $errors[] = 'Attach your resume / CV (PDF, Word or image, up to 5 MB).';
        }
        if ($errors) {
            throw new RuntimeException('');
        }
        $stored = [];
        $appNo = tx(function () use ($d, $vac, &$stored) {
            $ex = row('SELECT * FROM applicants WHERE email = ?', [$d['email']]);
            if ($ex) {
                // a returning applicant: his profile on file is kept; blanks are filled in with what he gave now
                $fill = [];
                foreach ($d as $k => $v) {
                    if ($v !== null && $v !== '' && ($ex[$k] === null || $ex[$k] === '')) {
                        $fill[$k] = $v;
                    }
                }
                update('applicants', $fill + ['consent_at' => now(), 'updated_at' => now()], 'id = ?', [(int)$ex['id']]);
                $aid = (int)$ex['id'];
            } else {
                $aid = insert('applicants', $d + ['applicant_no' => rec_next_no('APL', 'applicants', 'applicant_no', 5), 'consent_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            }
            $appId = rec_create_application($aid, (int)$vac['id'], (string)post('cover_letter'), true);
            $keep = function (?int $docId) use (&$stored) {
                if ($docId) {
                    $stored[] = (string)val('SELECT file_path FROM applicant_documents WHERE id = ?', [$docId]);
                }
            };
            $keep(rec_store_document('resume', $aid, $appId, 'resume', 'Resume / CV'));
            $types = (array)post('doc_type', []);
            foreach (array_slice(array_keys((array)($_FILES['doc_file']['name'] ?? [])), 0, 5) as $i) {
                $keep(rec_store_document('doc_file', $aid, $appId, (string)($types[$i] ?? 'other'), '', (int)$i));
            }
            return $appId;
        });
        $stored = [];
        $a = rec_application((int)$appNo);
        if (setting('recruitment_ack_email', '1') === '1') {
            rec_mail_stage($a, 'submitted', 'Our HR team will review your application and contact you about the next step.');
        }
        rec_notify_new($a);
        $recent[] = time();
        $_SESSION['careers_posts'] = $recent;
        $_SESSION['careers_done'] = ['no' => $a['application_no'], 'title' => $vac['title'], 'email' => $a['email']];
        header('Location: ' . $cUrl(['v' => $vac['id'], 'done' => 1]));
        exit;
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== '') {
            $errors[] = $e->getMessage();
        }
        // a file stored before the error was rolled back with its record: remove it from the disk too
        foreach ($stored as $path) {
            @unlink(upload_dir() . '/' . $path);
        }
    }
}
$_SESSION['careers_form_at'] = time();
$done = get('done') ? ($_SESSION['careers_done'] ?? null) : null;
unset($_SESSION['careers_done']);

$q = trim((string)get('q', ''));
$list = !$closed && !$vac ? rec_public_vacancies($q) : [];
$depts = [];
foreach ($list as $v) {
    $depts[$v['unit_name'] ?: 'Other openings'][] = $v;
}
$types = rec_employment_types();
$val = fn($k) => h((string)($old[$k] ?? ''));

page_header($vac ? $vac['title'] : $title);
?>
<div class="careers">
  <header class="careers-top">
    <a class="careers-brand" href="<?= h($cUrl()) ?>"><span class="brand-mark"><?= h(app_mark()) ?></span><span><strong><?= h($coName) ?></strong><small><?= h($title) ?></small></span></a>
    <?php if (!current_user()): ?><a class="btn btn-sm" href="<?= url('login') ?>">Employee sign in</a><?php endif; ?>
  </header>

<?php if ($closed): ?>
  <div class="card careers-empty"><h1><?= h($title) ?></h1><p class="muted"><?= h($closed) ?></p></div>

<?php elseif ($done): ?>
  <div class="card careers-done">
    <div class="careers-done-mark"><?= icon('check') ?></div>
    <h1>Application sent</h1>
    <p>Thank you for applying for <strong><?= h($done['title']) ?></strong>. Your reference number is <strong class="mono"><?= h($done['no']) ?></strong>.</p>
    <p class="muted">Our HR team will review your application<?= setting('recruitment_ack_email', '1') === '1' ? ' and has sent a confirmation to ' . h($done['email']) : '' ?>. We will contact you by e-mail or phone about the next step.</p>
    <p><a class="btn" href="<?= h($cUrl()) ?>">See the other openings</a></p>
  </div>

<?php elseif ($vid && !$vac): ?>
  <div class="card careers-empty"><h1>Position not found</h1><p class="muted">This job opening is no longer posted.</p><p><a class="btn" href="<?= h($cUrl()) ?>">See the open positions</a></p></div>

<?php elseif ($vac): ?>
  <a class="back-link" href="<?= h($cUrl()) ?>">&larr; All openings</a>
  <div class="careers-job">
    <article class="card careers-desc">
      <h1><?= h($vac['title']) ?></h1>
      <p class="careers-meta"><?= h(implode(', ', array_filter([$vac['unit_name'], $types[$vac['employment_type']] ?? '', $vac['work_location'] ?: $vac['branch_name']]))) ?></p>
      <?php if ($vac['description']): ?><h2>About the role</h2><div class="rec-text"><?= nl2br(h($vac['description'])) ?></div><?php endif; ?>
      <?php if ($vac['qualifications']): ?><h2>Qualifications</h2><div class="rec-text"><?= nl2br(h($vac['qualifications'])) ?></div><?php endif; ?>
      <?php if ($vac['requirements']): ?><h2>What to submit</h2><div class="rec-text"><?= nl2br(h($vac['requirements'])) ?></div><?php endif; ?>
    </article>
    <aside class="card careers-side">
      <dl class="careers-facts">
        <div><dt>Employment type</dt><dd><?= h($types[$vac['employment_type']] ?? label($vac['employment_type'])) ?></dd></div>
        <div><dt>Openings</dt><dd><?= (int)$vac['slots'] ?></dd></div>
        <?php if ($vac['show_salary'] && rec_salary_text($vac) !== ''): ?><div><dt>Salary</dt><dd><?= h(rec_salary_text($vac)) ?> a month</dd></div><?php endif; ?>
        <?php if ($vac['work_location'] || $vac['branch_name']): ?><div><dt>Location</dt><dd><?= h($vac['work_location'] ?: $vac['branch_name']) ?></dd></div><?php endif; ?>
        <div><dt>Apply until</dt><dd><?= $vac['deadline'] ? h(fmt_date($vac['deadline'])) : 'Open until filled' ?></dd></div>
      </dl>
      <?php if ($accepting): ?><a class="btn btn-primary btn-block" href="#apply">Apply for this job</a>
      <?php else: ?><p class="muted small">This position is no longer accepting applications.</p><?php endif; ?>
    </aside>
  </div>

  <?php if ($accepting): ?>
  <form method="post" enctype="multipart/form-data" class="card careers-form" id="apply" action="<?= h($cUrl(['v' => $vac['id']])) ?>#apply">
    <?= csrf_field() ?>
    <div class="card-head"><div><h2>Apply for <?= h($vac['title']) ?></h2><div class="sub">Fields marked required must be filled in. Files: PDF, Word or JPG / PNG, up to 5 MB each.</div></div></div>
    <?php if ($errors): ?><div class="alert alert-error"><span><?= h(implode(' ', $errors)) ?></span></div><?php endif; ?>
    <h3 class="rec-sub">Personal information</h3>
    <?= rec_applicant_fields($old, true) ?>
    <h3 class="rec-sub">Resume and documents</h3>
    <div class="form-grid">
      <div class="field wide"><label>Resume / CV (required)</label><input type="file" name="resume" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" required></div>
    </div>
    <div class="careers-docs" id="careerDocs" data-max="5"></div>
    <template id="careerDocs-tpl"><div class="careers-doc" data-row><select name="doc_type[__i__]" aria-label="Document type"><?= options(array_diff_key(REC_DOC_TYPES, ['resume' => 1, 'offer' => 1, 'contract' => 1]), 'certificate') ?></select>
      <input type="file" name="doc_file[__i__]" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" aria-label="File"><button type="button" class="btn btn-sm btn-danger-outline remove-row" aria-label="Remove">×</button></div></template>
    <p><button type="button" class="btn btn-sm" data-add-row="careerDocs">+ Add a supporting document</button> <small class="muted">Certificates, licenses, transcript, IDs (optional, up to 5).</small></p>
    <h3 class="rec-sub">Cover letter</h3>
    <div class="field"><textarea name="cover_letter" rows="5" maxlength="5000" placeholder="Tell us briefly why you are a good fit for this role (optional)."><?= $val('cover_letter') ?></textarea></div>
    <div class="careers-hp" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
    <label class="check careers-consent"><input type="checkbox" name="consent" value="1" required<?= !empty($old['consent']) ? ' checked' : '' ?>> <span><?= h((string)setting('careers_privacy', '')) ?></span></label>
    <div class="form-actions"><button class="btn btn-primary btn-lg">Submit application</button></div>
  </form>
  <?php endif; ?>

<?php else: ?>
  <div class="careers-intro">
    <h1><?= h($title) ?></h1>
    <?php if (trim((string)setting('careers_intro', '')) !== ''): ?><p class="muted"><?= nl2br(h((string)setting('careers_intro'))) ?></p><?php endif; ?>
  </div>
  <form class="careers-search" method="get"><input type="hidden" name="p" value="careers"><?php if ($coCode !== ''): ?><input type="hidden" name="company" value="<?= h($coCode) ?>"><?php endif; ?>
    <input type="search" name="q" value="<?= h($q) ?>" placeholder="Search by job title, department or location" aria-label="Search openings"><button class="btn btn-primary">Search</button>
  </form>
  <?php if (!$list): ?>
    <div class="card careers-empty"><p class="muted"><?= $q !== '' ? 'No opening matches your search.' : 'There are no open positions right now. Please check again soon.' ?></p></div>
  <?php else: ?>
    <p class="muted small"><?= count($list) ?> open position<?= count($list) === 1 ? '' : 's' ?></p>
    <?php foreach ($depts as $dn => $vs): ?>
      <h2 class="careers-dept"><?= h($dn) ?></h2>
      <div class="careers-list">
      <?php foreach ($vs as $v): ?>
        <a class="card careers-item" href="<?= h($cUrl(['v' => $v['id']])) ?>">
          <strong><?= h($v['title']) ?></strong>
          <span class="careers-meta"><?= h(implode(', ', array_filter([$types[$v['employment_type']] ?? '', $v['work_location'] ?: $v['branch_name'], $v['slots'] > 1 ? $v['slots'] . ' openings' : '']))) ?></span>
          <?php if ($v['show_salary'] && rec_salary_text($v) !== ''): ?><span class="careers-pay"><?= h(rec_salary_text($v)) ?> a month</span><?php endif; ?>
          <span class="careers-when"><?= $v['deadline'] ? 'Apply until ' . h(fmt_date($v['deadline'])) : 'Open until filled' ?></span>
        </a>
      <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
<?php endif; ?>
  <footer class="careers-foot"><?= h($coName) ?></footer>
</div>
<?php page_footer();
