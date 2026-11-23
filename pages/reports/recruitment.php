<?php
/**
 * v38: Recruitment Report. For the applications received in a period: by vacancy (applied, in process, hired,
 * rejected, days to hire), by stage, by source, the job offers (sent, accepted, declined: acceptance rate) and the
 * hires. Print (letterhead and signatories) and CSV.
 */
$from = (string)get('from', date('Y-01-01'));
$to = (string)get('to', today());
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $from = date('Y-01-01');
    $to = today();
}
if ($from > $to) {
    [$from, $to] = [$to, $from];
}
$f = ['vacancy_id' => id_list(get('vacancy_id')), 'org_unit_id' => id_list(get('org_unit_id'))];
$w = ['a.applied_at BETWEEN ? AND ?'];
$params = [$from . ' 00:00:00', $to . ' 23:59:59'];
if ($f['vacancy_id']) {
    $w[] = sql_in('a.vacancy_id', $f['vacancy_id']);
}
if ($f['org_unit_id']) {
    $w[] = sql_in('v.org_unit_id', $f['org_unit_id']);
}
$where = implode(' AND ', $w);
$byVac = rows("SELECT v.id, v.vacancy_no, v.title, v.slots, v.status, ou.name AS unit_name, COUNT(a.id) AS applied,
                      SUM(a.stage IN ('submitted','screening','shortlisted','interview','offer')) AS in_process,
                      SUM(a.stage IN ('shortlisted','interview','offer','hired')) AS shortlisted,
                      SUM(a.stage = 'hired') AS hired, SUM(a.stage = 'rejected') AS rejected, SUM(a.stage = 'withdrawn') AS withdrawn,
                      AVG(CASE WHEN a.stage = 'hired' THEN DATEDIFF(a.hired_at, a.applied_at) END) AS days_to_hire
               FROM job_applications a JOIN job_vacancies v ON v.id = a.vacancy_id LEFT JOIN org_units ou ON ou.id = v.org_unit_id
               WHERE $where GROUP BY v.id ORDER BY v.title", $params);
$byStage = array_fill_keys(array_keys(REC_STAGES), 0);
foreach (rows("SELECT a.stage, COUNT(*) n FROM job_applications a JOIN job_vacancies v ON v.id = a.vacancy_id WHERE $where GROUP BY a.stage", $params) as $r) {
    $byStage[$r['stage']] = (int)$r['n'];
}
$bySource = rows("SELECT COALESCE(p.source, '') AS source, COUNT(*) n, SUM(a.stage = 'hired') hired FROM job_applications a JOIN applicants p ON p.id = a.applicant_id
                  JOIN job_vacancies v ON v.id = a.vacancy_id WHERE $where GROUP BY COALESCE(p.source, '') ORDER BY n DESC", $params);
$offers = row("SELECT COUNT(*) total, SUM(o.status IN ('sent','accepted','declined')) sent, SUM(o.status = 'accepted') accepted, SUM(o.status = 'declined') declined
               FROM job_offers o JOIN job_applications a ON a.id = o.application_id JOIN job_vacancies v ON v.id = a.vacancy_id WHERE $where", $params);
$hires = rows("SELECT a.application_no, a.applied_at, a.hired_at, p.last_name, p.first_name, p.middle_name, p.suffix, v.title, e.employee_no, o.start_date, p.source
               FROM job_applications a JOIN applicants p ON p.id = a.applicant_id JOIN job_vacancies v ON v.id = a.vacancy_id
               LEFT JOIN employees e ON e.id = a.hired_employee_id LEFT JOIN job_offers o ON o.application_id = a.id AND o.status = 'accepted'
               WHERE $where AND a.stage = 'hired' ORDER BY a.hired_at", $params);
$total = array_sum($byStage);
$decided = (int)$offers['accepted'] + (int)$offers['declined'];
$rate = $decided ? round($offers['accepted'] * 100 / $decided) . '%' : 'n/a';
$avgDays = $hires ? round(array_sum(array_map(fn($h) => (strtotime(substr($h['hired_at'], 0, 10)) - strtotime(substr($h['applied_at'], 0, 10))) / 86400, $hires)) / count($hires), 1) : null;
$periodText = fmt_date($from) . ' to ' . fmt_date($to);
$title = 'Recruitment Report';
$qs = array_filter(['from' => $from, 'to' => $to, 'vacancy_id' => $f['vacancy_id'] ?: null, 'org_unit_id' => $f['org_unit_id'] ?: null]);
$srcLabel = fn($s) => REC_SOURCES[$s] ?? ($s === '' ? 'Not given' : label($s));

if (get('csv')) {
    audit('reports', 'export_rpt_recruitment', null, null, ['from' => $from, 'to' => $to]);
    $out = [];
    foreach ($byVac as $r) {
        $out[] = ['By vacancy', $r['vacancy_no'] . ' ' . $r['title'], $r['unit_name'], $r['slots'], $r['applied'], $r['in_process'], $r['shortlisted'], $r['hired'], $r['rejected'], $r['days_to_hire'] !== null ? round((float)$r['days_to_hire'], 1) : ''];
    }
    foreach ($byStage as $k => $n) {
        $out[] = ['By stage', REC_STAGES[$k], '', '', $n, '', '', '', '', ''];
    }
    foreach ($bySource as $r) {
        $out[] = ['By source', $srcLabel($r['source']), '', '', $r['n'], '', '', $r['hired'], '', ''];
    }
    $out[] = ['Offers', 'Sent ' . (int)$offers['sent'] . ', accepted ' . (int)$offers['accepted'] . ', declined ' . (int)$offers['declined'], 'Acceptance rate ' . $rate, '', '', '', '', '', '', ''];
    foreach ($hires as $h) {
        $out[] = ['Hire', full_name($h), $h['title'], $h['employee_no'], substr($h['applied_at'], 0, 10), '', '', substr((string)$h['hired_at'], 0, 10), '', (int)round((strtotime(substr($h['hired_at'], 0, 10)) - strtotime(substr($h['applied_at'], 0, 10))) / 86400)];
    }
    csv_download('recruitment_report_' . $from . '_' . $to . '.csv', ['Section', 'Item', 'Department / position', 'Slots / employee no.', 'Applications / applied', 'In process', 'Shortlisted or later', 'Hired', 'Rejected', 'Days to hire'], $out);
}

$vacTable = function (bool $print) use ($byVac): string {
    $h = '<thead><tr><th>Vacancy</th><th>Department</th><th class="num">Slots</th><th class="num">Applications</th><th class="num">In process</th><th class="num">Shortlisted or later</th><th class="num">Hired</th><th class="num">Rejected</th><th class="num">Days to hire</th></tr></thead><tbody>';
    if (!$byVac) {
        return $h . empty_row(9, 'No application in this period.') . '</tbody>';
    }
    $t = ['applied' => 0, 'in_process' => 0, 'shortlisted' => 0, 'hired' => 0, 'rejected' => 0];
    foreach ($byVac as $r) {
        foreach ($t as $k => $x) {
            $t[$k] += (int)$r[$k];
        }
        $h .= '<tr><td>' . ($print ? h($r['title']) : '<a href="' . h(url('vacancy_view', ['id' => $r['id']])) . '">' . h($r['title']) . '</a>') . '<small class="d-block muted">' . h($r['vacancy_no']) . '</small></td><td>' . h((string)$r['unit_name']) . '</td>'
            . '<td class="num">' . (int)$r['slots'] . '</td><td class="num">' . (int)$r['applied'] . '</td><td class="num">' . (int)$r['in_process'] . '</td><td class="num">' . (int)$r['shortlisted'] . '</td>'
            . '<td class="num">' . (int)$r['hired'] . '</td><td class="num">' . (int)$r['rejected'] . '</td><td class="num">' . ($r['days_to_hire'] !== null ? round((float)$r['days_to_hire'], 1) : '') . '</td></tr>';
    }
    return $h . '<tr class="total"><td colspan="3"><strong>Total</strong></td><td class="num"><strong>' . $t['applied'] . '</strong></td><td class="num"><strong>' . $t['in_process'] . '</strong></td><td class="num"><strong>' . $t['shortlisted'] . '</strong></td><td class="num"><strong>' . $t['hired'] . '</strong></td><td class="num"><strong>' . $t['rejected'] . '</strong></td><td></td></tr></tbody>';
};
$hireTable = function () use ($hires): string {
    $h = '<thead><tr><th>Name</th><th>Position</th><th>Employee no.</th><th>Applied</th><th>Hired</th><th>Start date</th><th class="num">Days</th></tr></thead><tbody>';
    if (!$hires) {
        return $h . empty_row(7, 'No hire in this period.') . '</tbody>';
    }
    foreach ($hires as $r) {
        $h .= '<tr><td>' . h(full_name($r)) . '</td><td>' . h($r['title']) . '</td><td class="mono">' . h((string)$r['employee_no']) . '</td><td class="nowrap">' . h(fmt_date($r['applied_at'])) . '</td>'
            . '<td class="nowrap">' . h(fmt_date($r['hired_at'])) . '</td><td class="nowrap">' . h(fmt_date($r['start_date'])) . '</td><td class="num">' . (int)round((strtotime(substr($r['hired_at'], 0, 10)) - strtotime(substr($r['applied_at'], 0, 10))) / 86400) . '</td></tr>';
    }
    return $h . '</tbody>';
};
$smallTables = function () use ($byStage, $bySource, $srcLabel, $total): string {
    $h = '<div class="rpt-two"><table class="doc-table table compact"><thead><tr><th>Stage</th><th class="num">Applications</th><th class="num">Share</th></tr></thead><tbody>';
    foreach ($byStage as $k => $n) {
        $h .= '<tr><td>' . h(REC_STAGES[$k]) . '</td><td class="num">' . $n . '</td><td class="num">' . ($total ? round($n * 100 / $total) . '%' : '') . '</td></tr>';
    }
    $h .= '</tbody></table><table class="doc-table table compact"><thead><tr><th>Source</th><th class="num">Applications</th><th class="num">Hired</th></tr></thead><tbody>';
    if (!$bySource) {
        $h .= empty_row(3, 'None.');
    }
    foreach ($bySource as $r) {
        $h .= '<tr><td>' . h($srcLabel($r['source'])) . '</td><td class="num">' . (int)$r['n'] . '</td><td class="num">' . (int)$r['hired'] . '</td></tr>';
    }
    return $h . '</tbody></table></div>';
};
$filterLine = implode('; ', array_filter([
    $f['vacancy_id'] ? 'Vacancy: ' . implode(', ', array_map(fn($id) => (string)val('SELECT title FROM job_vacancies WHERE id = ?', [$id]), $f['vacancy_id'])) : 'All vacancies',
    $f['org_unit_id'] ? 'Department: ' . implode(', ', array_map(fn($id) => (string)val('SELECT name FROM org_units WHERE id = ?', [$id]), $f['org_unit_id'])) : 'All departments',
]));

if (get('print')) {
    audit('reports', 'print_rpt_recruitment', null, null, ['from' => $from, 'to' => $to]);
    print_header($title . ' — ' . $periodText, true);
    echo company_letterhead();
    echo '<h1>' . h($title) . '</h1>';
    echo '<div class="doc-meta"><div><strong>Applications received:</strong> ' . h($periodText) . '</div><div>Printed ' . h(fmt_dt(now())) . '</div></div>';
    echo '<div class="doc-selection"><strong>Report filters:</strong> ' . h($filterLine) . '</div>';
    echo '<p><strong>' . $total . '</strong> application(s), <strong>' . count($hires) . '</strong> hire(s)' . ($avgDays !== null ? ', ' . $avgDays . ' days to hire on average' : '') . '. Job offers: ' . (int)$offers['sent'] . ' sent, ' . (int)$offers['accepted'] . ' accepted, ' . (int)$offers['declined'] . ' declined (acceptance rate ' . $rate . ').</p>';
    echo '<h2>By vacancy</h2><table class="doc-table">' . $vacTable(true) . '</table>';
    echo '<h2>By stage and by source</h2>' . $smallTables();
    echo '<h2>Hires</h2><table class="doc-table">' . $hireTable() . '</table>';
    echo signatory_block();
    print_footer();
    exit;
}

page_header($title, ['subtitle' => 'The applications received in the period: by vacancy, stage and source, the job offers and the hires.',
    'actions' => '<a class="btn" target="_blank" href="' . h(url('rpt_recruitment', $qs + ['print' => 1])) . '">Print</a> <a class="btn" href="' . h(url('rpt_recruitment', $qs + ['csv' => 1])) . '">Export CSV</a>']);
?>
<form method="get" class="card filters"><input type="hidden" name="p" value="rpt_recruitment">
  <label>Applied from<input type="date" name="from" value="<?= h($from) ?>" required></label>
  <label>Applied to<input type="date" name="to" value="<?= h($to) ?>" required></label>
  <?= multi_pick('vacancy_id', 'Vacancy', rec_vacancy_options(), $f['vacancy_id'], 'All vacancies') ?>
  <?= multi_pick('org_unit_id', 'Department', org_unit_options(), $f['org_unit_id'], 'All departments') ?>
  <button class="btn btn-primary">Apply</button>
</form>
<div class="stats">
  <?= stat_card('Applications', (string)$total, $periodText) ?>
  <?= stat_card('Hired', (string)count($hires), $avgDays !== null ? $avgDays . ' days to hire on average' : '') ?>
  <?= stat_card('Offers accepted', $rate, (int)$offers['accepted'] . ' of ' . $decided . ' answered') ?>
  <?= stat_card('Rejected', (string)$byStage['rejected'], $total ? round($byStage['rejected'] * 100 / $total) . '% of the applications' : '') ?>
</div>
<div class="card"><div class="card-head"><div><h2>By vacancy</h2><div class="rpt-selection"><span>Report filters</span><?= h($filterLine) ?></div></div></div>
  <div class="table-wrap"><table class="table"><?= $vacTable(false) ?></table></div></div>
<div class="card"><div class="card-head"><h2>By stage and by source</h2></div><?= $smallTables() ?></div>
<div class="card"><div class="card-head"><h2>Hires</h2></div><div class="table-wrap"><table class="table"><?= $hireTable() ?></table></div></div>
<?php page_footer();
