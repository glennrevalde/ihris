<?php
/**
 * v38: the job offer letter (printable, Save as PDF): position, department, company / branch, employment type,
 * salary, allowances, start date and terms, with the acceptance (conforme) of the applicant.
 */
$o = row('SELECT o.*, a.application_no, a.applicant_id, p.last_name, p.first_name, p.middle_name, p.suffix, p.address, p.email, ou.name AS unit_name
          FROM job_offers o JOIN job_applications a ON a.id = o.application_id JOIN applicants p ON p.id = a.applicant_id LEFT JOIN org_units ou ON ou.id = o.org_unit_id
          WHERE o.id = ?', [(int)get('id')]);
if (!$o) {
    throw new RuntimeException('Job offer not found.');
}
$br = $o['branch_id'] ? row('SELECT * FROM branches WHERE id = ?', [(int)$o['branch_id']]) : null;
$co = (string)($br['company_name'] ?? '') ?: (string)setting('company_name', app_name());
audit('rec', 'offer_print', 'job_offers', (int)$o['id']);
print_header('Job Offer ' . $o['offer_no'] . ' - ' . full_name($o, false));
echo company_letterhead($br);
$rate = $o['rate_type'] === 'daily' ? 'per day' : 'per month';
?>
<div class="offer-letter">
  <p class="offer-date"><?= h(fmt_date($o['sent_at'] ?: $o['created_at'], 'F d, Y')) ?></p>
  <p><strong><?= h(mb_strtoupper(full_name($o, false))) ?></strong><?php if ($o['address']): ?><br><?= h($o['address']) ?><?php endif; ?></p>
  <p class="offer-ref">Re: Job offer <?= h($o['offer_no']) ?></p>
  <p>Dear <?= h($o['first_name']) ?>,</p>
  <p>We are pleased to offer you employment with <strong><?= h($co) ?></strong> under the following terms:</p>
  <table class="doc-table offer-terms">
    <tr><th>Position</th><td><?= h($o['position']) ?></td></tr>
    <tr><th>Department</th><td><?= h($o['org_unit_id'] ? org_path((int)$o['org_unit_id']) : '') ?></td></tr>
    <tr><th>Company / branch</th><td><?= h((string)($br['name'] ?? '')) ?></td></tr>
    <tr><th>Employment status</th><td><?= h(EMPLOYMENT_STATUSES[$o['employment_type']] ?? $o['employment_type']) ?></td></tr>
    <tr><th>Salary</th><td><?= h(peso($o['salary'])) ?> <?= h($rate) ?></td></tr>
    <?php if ($o['allowances']): ?><tr><th>Allowances / benefits</th><td><?= h($o['allowances']) ?></td></tr><?php endif; ?>
    <tr><th>Start date</th><td><?= h(fmt_date($o['start_date'], 'l, F d, Y')) ?></td></tr>
  </table>
  <?php if ($o['terms']): ?><p><?= nl2br(h($o['terms'])) ?></p><?php endif; ?>
  <p>Your employment is subject to the submission of the pre-employment requirements and to the policies of the company.
    <?= $o['respond_by'] ? 'Please signify your acceptance by signing below on or before <strong>' . h(fmt_date($o['respond_by'], 'F d, Y')) . '</strong>.' : 'Please signify your acceptance by signing below.' ?></p>
  <p>We look forward to working with you.</p>
  <div class="offer-signs">
    <div><p>Very truly yours,</p><div class="offer-line"></div><p class="small">Human Resources, <?= h($co) ?></p></div>
    <div><p>Conforme:</p><div class="offer-line"></div><p class="small"><?= h(full_name($o, false)) ?>, date</p></div>
  </div>
</div>
<?php print_footer();
