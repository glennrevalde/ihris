<?php
/**
 * v40: ladderized approval of leave, overtime, pass slips and undertime.
 *
 * Each employee has a number of approval levels (Employee Masterfile > Approvals; default 1). With one level and no
 * approver named, nothing changes: the immediate superior / department head / HR approve as before (the leave follows
 * its leave type). Once approvers are named (level 1 up to the highest), every request of the employee goes through
 * them in order: level 1 approves, then level 2 is notified, and so on; a rejection at any level ends it.
 * "Allow bypass of approval": the highest-level approver may approve at once, even while the lower levels have not acted;
 * his approval completes the request and the lower levels are marked Bypassed.
 * Users who approve for every employee (HR) act on the pending level for an approver who has no active account (the
 * administrator for any approver); the action is recorded as theirs, on the approver's behalf.
 *
 * Leave keeps its own steps (leave_approval_steps, with the e-mail approval links); overtime, pass slips and undertime
 * use request_approvals. Each request table has approval_levels (0 = single approval as before) and current_level.
 */

const APPR_MAX_LEVELS = 5;
const APPR_TYPES = [
    'ot' => ['table' => 'overtime_requests', 'label' => 'Overtime request', 'no' => null, 'route' => 'my_overtime'],
    'pass' => ['table' => 'pass_slips', 'label' => 'Pass slip', 'no' => 'slip_no', 'route' => 'my_pass_slips'],
    'ut' => ['table' => 'undertime_apps', 'label' => 'Undertime form', 'no' => 'ut_no', 'route' => 'my_undertime'],
];

/** Is the ladder available (database version 31 and later)? */
function appr_ready(): bool
{
    static $ok = [];
    $db = active_db_name();
    if (!isset($ok[$db])) {
        $ok[$db] = mig_table_exists('employee_approvers') && mig_table_exists('request_approvals');
    }
    return $ok[$db];
}

/** The approvers named on an employee: [level => [level, approver_id, title]] (only the levels within his approval levels). */
function appr_rows(int $empId): array
{
    if (!appr_ready()) {
        return [];
    }
    $levels = (int)val('SELECT approval_levels FROM employees WHERE id = ?', [$empId]);
    $out = [];
    foreach (rows('SELECT * FROM employee_approvers WHERE employee_id = ? AND level <= ? ORDER BY level', [$empId, max(1, $levels)]) as $r) {
        $out[(int)$r['level']] = $r;
    }
    return $out;
}

/**
 * The approval ladder of an employee: [level => ['level', 'approver_id', 'user_id', 'name', 'title', 'email', 'can_bypass']],
 * in order. Empty when no approver is named (single approval as before).
 */
function appr_ladder(int $empId): array
{
    $rows = appr_rows($empId);
    if (!$rows) {
        return [];
    }
    $emp = row('SELECT id, approval_bypass FROM employees WHERE id = ?', [$empId]);
    $out = [];
    $n = 0;
    foreach ($rows as $r) {
        $a = row('SELECT id, first_name, last_name, middle_name, suffix, position, status FROM employees WHERE id = ?', [(int)$r['approver_id']]);
        if (!$a || (int)$a['id'] === $empId) {
            continue;
        }
        $u = employee_user((int)$a['id']);
        $n++;
        $out[$n] = ['level' => $n, 'approver_id' => (int)$a['id'], 'user_id' => $u ? (int)$u['id'] : null, 'name' => full_name($a, false),
            'title' => trim((string)$r['title']) !== '' ? trim((string)$r['title']) : (string)$a['position'], 'email' => employee_email((int)$a['id']), 'can_bypass' => 0];
    }
    if ($out && count($out) > 1 && !empty($emp['approval_bypass'])) {
        $out[count($out)]['can_bypass'] = 1;
    }
    return $out;
}

/** One line per level for screens: "1. Name, Position". */
function appr_ladder_text(int $empId): string
{
    $l = appr_ladder($empId);
    return implode('; ', array_map(fn($s) => $s['level'] . '. ' . $s['name'] . ($s['title'] !== '' ? ', ' . $s['title'] : ''), $l));
}

/**
 * Check and save the approval ladder of an employee. $approvers: [level => ['approver_id' => .., 'title' => ..]].
 * Returns the errors (nothing saved when there are errors).
 */
function appr_ladder_save(int $empId, int $levels, array $approvers, bool $bypass, bool $checkOnly = false): array
{
    $levels = max(1, min(APPR_MAX_LEVELS, $levels));
    $err = [];
    $clean = [];
    $seen = [];
    for ($l = 1; $l <= $levels; $l++) {
        $aid = (int)($approvers[$l]['approver_id'] ?? 0);
        $title = mb_substr(trim((string)($approvers[$l]['title'] ?? '')), 0, 100);
        if (!$aid) {
            if ($levels > 1) {
                $err[] = 'Name the approver of level ' . $l . ' (there are ' . $levels . ' approval levels).';
            }
            continue;
        }
        if ($aid === $empId) {
            $err[] = 'The employee cannot approve his own requests (level ' . $l . ').';
            continue;
        }
        if (isset($seen[$aid])) {
            $err[] = 'The same approver is named at level ' . $seen[$aid] . ' and level ' . $l . '.';
            continue;
        }
        if (!val("SELECT COUNT(*) FROM employees WHERE id = ? AND status = 'active'", [$aid])) {
            $err[] = 'The approver of level ' . $l . ' is not an active employee.';
            continue;
        }
        $seen[$aid] = $l;
        $clean[$l] = ['approver_id' => $aid, 'title' => $title !== '' ? $title : null];
    }
    if ($err || $checkOnly) {
        return array_values(array_unique($err));
    }
    $old = appr_ladder_text($empId) . ' / levels ' . (int)val('SELECT approval_levels FROM employees WHERE id = ?', [$empId]);
    tx(function () use ($empId, $levels, $clean, $bypass) {
        update('employees', ['approval_levels' => $levels, 'approval_bypass' => $bypass && $levels > 1 ? 1 : 0], 'id = ?', [$empId]);
        q('DELETE FROM employee_approvers WHERE employee_id = ?', [$empId]);
        foreach ($clean as $l => $c) {
            insert('employee_approvers', ['employee_id' => $empId, 'level' => $l, 'approver_id' => $c['approver_id'], 'title' => $c['title']]);
        }
    });
    $new = appr_ladder_text($empId) . ' / levels ' . $levels;
    if ($old !== $new) {
        audit('pis', 'approval_ladder', 'employees', $empId, ['from' => $old, 'to' => $new, 'bypass' => $bypass]);
    }
    return [];
}

/** The approvers posted by the employee form (appr_level, appr[level][approver_id|title], appr_bypass). */
function appr_from_post(): array
{
    $levels = max(1, min(APPR_MAX_LEVELS, (int)post('appr_levels', 1)));
    $rows = [];
    foreach ((array)post('appr', []) as $l => $r) {
        if ((int)$l >= 1 && (int)$l <= APPR_MAX_LEVELS && is_array($r)) {
            $rows[(int)$l] = ['approver_id' => (int)($r['approver_id'] ?? 0), 'title' => (string)($r['title'] ?? '')];
        }
    }
    return [$levels, $rows, (bool)post('appr_bypass')];
}

/**
 * The Approvals fields of the employee form: approval levels, the approver and position of each level, bypass.
 * $levels / $rows / $bypass: current values.
 */
function appr_fields_html(int $levels, array $rows, bool $bypass, ?int $empId = null): string
{
    $levels = max(1, min(APPR_MAX_LEVELS, $levels));
    $opts = employee_options();
    if ($empId) {
        unset($opts[$empId]);
    }
    $positions = pairs("SELECT id, position FROM employees WHERE status = 'active'");
    $h = '<div class="appr-box" data-appr data-positions="' . h(json_encode($positions, JSON_UNESCAPED_UNICODE)) . '">'
        . '<div class="appr-top"><div class="field"><label for="apprLevels">Approval levels</label><input type="number" id="apprLevels" name="appr_levels" min="1" max="' . APPR_MAX_LEVELS . '" value="' . $levels . '" data-appr-levels>'
        . '<small class="help">How many approvers sign the leave, overtime, pass slips and undertime of this employee (1 to ' . APPR_MAX_LEVELS . ').</small></div>'
        . '<label class="check appr-bypass"><input type="checkbox" name="appr_bypass" value="1"' . ($bypass ? ' checked' : '') . ' data-appr-bypass> <span><strong>Allow bypass of approval</strong>'
        . '<small class="d-block muted">The highest-level approver may approve at once: his approval completes the request even if the lower levels have not acted.</small></span></label></div>'
        . '<div class="appr-head"><strong>Management approvers</strong><small class="muted">Level 1 acts first, the highest level last. With one level, leave it blank to keep the immediate superior.</small></div>'
        . '<ol class="appr-list">';
    for ($l = 1; $l <= APPR_MAX_LEVELS; $l++) {
        $r = $rows[$l] ?? [];
        $aid = (int)($r['approver_id'] ?? 0);
        $h .= '<li class="appr-row" data-appr-row="' . $l . '"' . ($l > $levels ? ' hidden' : '') . '>'
            . '<span class="appr-no">' . $l . '</span>'
            . '<div class="field"><label>Approver, level ' . $l . '<span class="appr-high"' . ($l === $levels && $levels > 1 ? '' : ' hidden') . '>, highest</span></label><select name="appr[' . $l . '][approver_id]" data-combo data-appr-who>'
            . options($opts, $aid ?: null, $l === 1 && $levels === 1 ? '— the immediate superior —' : '— select —') . '</select></div>'
            . '<div class="field"><label>Position as approver</label><input name="appr[' . $l . '][title]" value="' . h((string)($r['title'] ?? '')) . '" maxlength="100" placeholder="' . h($aid ? (string)($positions[$aid] ?? '') : 'e.g. Department Manager') . '" data-appr-title></div>'
            . '</li>';
    }
    return $h . '</ol></div>';
}

/* ============================================================================ overtime, pass slips, undertime */

function appr_req(string $type, int $id): ?array
{
    $t = APPR_TYPES[$type] ?? null;
    return $t ? row('SELECT * FROM ' . $t['table'] . ' WHERE id = ?', [$id]) : null;
}

function appr_steps(string $type, int $reqId): array
{
    if (!appr_ready()) {
        return [];
    }
    return rows('SELECT ra.*, u.full_name AS actor FROM request_approvals ra LEFT JOIN users u ON u.id = ra.acted_by WHERE ra.req_type = ? AND ra.request_id = ? ORDER BY ra.level', [$type, $reqId]);
}

/** Has this approver an active account (so he approves himself)? */
function appr_user_active(?int $userId): bool
{
    return $userId !== null && (bool)val('SELECT COUNT(*) FROM users WHERE id = ? AND is_active = 1', [$userId]);
}

/** Users who approve this kind of request for every employee (HR): they act for an approver who has no account. */
function appr_company_wide(string $type): bool
{
    if (is_super_user()) {
        return true;
    }
    if ($type === 'leave') {
        return can_any(['leave_applications.approve', 'leave_applications.reject']);
    }
    if ($type === 'ot') {
        return can_any(['dtr.approve', 'att_exceptions.approve']);
    }
    return pass_slip_company_wide();
}

/**
 * Start the ladder of a new request (overtime, pass slip, undertime) when its employee has approvers: the steps are
 * written, level 1 is pending and e-mailed (and the highest level too when he may bypass). Returns the number of levels
 * (0 = no ladder: the single approval as before).
 */
function appr_start(string $type, int $reqId, int $empId): int
{
    if (!appr_ready() || !isset(APPR_TYPES[$type])) {
        return 0;
    }
    $ladder = appr_ladder($empId);
    if (!$ladder) {
        return 0;
    }
    q('DELETE FROM request_approvals WHERE req_type = ? AND request_id = ?', [$type, $reqId]);
    foreach ($ladder as $l => $s) {
        insert('request_approvals', ['req_type' => $type, 'request_id' => $reqId, 'level' => $l, 'approver_id' => $s['approver_id'], 'approver_user_id' => $s['user_id'],
            'approver_name' => mb_substr($s['name'], 0, 150), 'approver_title' => $s['title'] !== '' ? mb_substr($s['title'], 0, 100) : null,
            'approver_email' => $s['email'] ?: null, 'can_bypass' => $s['can_bypass'], 'status' => $l === 1 ? 'pending' : 'waiting', 'created_at' => now()]);
    }
    update(APPR_TYPES[$type]['table'], ['approval_levels' => count($ladder), 'current_level' => 1], 'id = ?', [$reqId]);
    return count($ladder);
}

/** A sentence naming the request: "Pass slip PS-2026-0012 of Juan Dela Cruz". */
function appr_req_title(string $type, array $req): string
{
    $t = APPR_TYPES[$type];
    $e = row('SELECT first_name, last_name, middle_name, suffix FROM employees WHERE id = ?', [(int)$req['employee_id']]);
    $no = $t['no'] ? ' ' . $req[$t['no']] : ($type === 'ot' ? ' for ' . fmt_date($req['ot_date']) . ' (' . rtrim(rtrim(number_format((float)$req['hours'], 2), '0'), '.') . ' hrs)' : '');
    return $t['label'] . $no . ($e ? ' of ' . full_name($e, false) : '');
}

/**
 * E-mail the approver of the pending level (and the highest level when he may bypass). $detailHtml: what the request
 * is about. Returns a sentence for the employee: who was e-mailed.
 */
function appr_notify(string $type, int $reqId, string $detailHtml = ''): string
{
    $req = appr_req($type, $reqId);
    if (!$req) {
        return '';
    }
    $title = appr_req_title($type, $req);
    $sent = [];
    $missing = [];
    foreach (appr_steps($type, $reqId) as $s) {
        $isNow = $s['status'] === 'pending';
        $isBypass = $s['status'] === 'waiting' && (int)$s['can_bypass'] === 1;
        if (!$isNow && !$isBypass) {
            continue;
        }
        if (!$s['approver_email']) {
            $missing[] = $s['approver_name'];
            continue;
        }
        $body = '<p>Hello ' . h($s['approver_name']) . ',</p><p>' . h($title) . ' waits for your approval as <strong>level ' . (int)$s['level'] . ' approver'
            . ($s['approver_title'] ? ' (' . h($s['approver_title']) . ')' : '') . '</strong>.'
            . ($isBypass ? ' You are the highest approver and may approve it at once (bypass of approval): the lower levels are then not needed.' : '') . '</p>'
            . $detailHtml . appr_trail_email($type, $reqId) . email_button(abs_url('approvals'), 'Review in ' . app_name());
        if (send_mail($s['approver_email'], $s['approver_name'], 'For your approval: ' . $title, email_template(APPR_TYPES[$type]['label'] . ' for approval', $body), 'approval_' . $type, $reqId)) {
            $sent[] = $s['approver_name'] . ' (level ' . (int)$s['level'] . ')';
        }
    }
    $msg = $sent ? 'Sent for approval to ' . implode(', ', $sent) . '.' : '';
    if ($missing) {
        $msg .= ' ' . implode(', ', $missing) . ' has no e-mail address: please inform him.';
    }
    return trim($msg);
}

/** The approvals already given, for the e-mails. */
function appr_trail_email(string $type, int $reqId): string
{
    $h = '';
    foreach (appr_steps($type, $reqId) as $s) {
        if ($s['status'] === 'approved') {
            $h .= '<div style="font-size:13px;color:#047857">&#10003; Level ' . (int)$s['level'] . ': approved by ' . h($s['approver_name']) . ($s['approver_title'] ? ' (' . h($s['approver_title']) . ')' : '')
                . ' on ' . h(fmt_dt($s['acted_at'])) . '</div>';
        }
    }
    return $h;
}

/**
 * The step of a request the signed-in user may act on: his own pending level, the highest level when he may bypass,
 * or (HR) the pending level of an approver without an account, on his behalf. Returns the step with 'on_behalf' and 'bypass' flags, or null.
 */
function appr_actor_step(string $type, array $req): ?array
{
    if (($req['status'] ?? '') !== 'pending' || (int)($req['approval_levels'] ?? 0) === 0) {
        return null;
    }
    $u = current_user();
    if (!$u) {
        return null;
    }
    $steps = appr_steps($type, (int)$req['id']);
    $mine = (int)$u['id'];
    foreach ($steps as $s) {
        if ($s['status'] === 'pending' && (int)$s['approver_user_id'] === $mine) {
            return $s + ['on_behalf' => false, 'bypass' => false];
        }
    }
    foreach ($steps as $s) {
        if ($s['status'] === 'waiting' && (int)$s['can_bypass'] === 1 && (int)$s['approver_user_id'] === $mine) {
            return $s + ['on_behalf' => false, 'bypass' => true];
        }
    }
    if ((int)$req['employee_id'] !== (int)my_employee_id() && appr_company_wide($type)) {
        foreach ($steps as $s) {
            // HR acts for an approver who cannot sign in (no active account); the administrator for any approver
            if ($s['status'] === 'pending' && (is_super_user() || !appr_user_active($s['approver_user_id'] ? (int)$s['approver_user_id'] : null))) {
                return $s + ['on_behalf' => true, 'bypass' => false];
            }
        }
    }
    return null;
}

/**
 * Record the decision of the signed-in user on a laddered request. Returns [ok, message, final] where final is
 * 'approved' / 'rejected' when the request is decided (the caller then applies its effect: post the pass slip logs,
 * tag the undertime, recompute the overtime day), or null when it moved to the next level.
 */
function appr_act(string $type, int $reqId, string $decision, ?string $remarks = null): array
{
    $req = appr_req($type, $reqId);
    if (!$req || $req['status'] !== 'pending') {
        return [false, 'The request is no longer pending.', null];
    }
    $step = appr_actor_step($type, $req);
    if (!$step) {
        return [false, 'You cannot act on ' . appr_req_title($type, $req) . ' at this level.', null];
    }
    $approve = $decision === 'approve';
    $remarks = trim((string)$remarks) === '' ? null : mb_substr(trim((string)$remarks), 0, 255);
    $levels = (int)$req['approval_levels'];
    $final = null;
    $next = null;
    tx(function () use ($type, $reqId, $step, $approve, $remarks, $levels, &$final, &$next) {
        update('request_approvals', ['status' => $approve ? 'approved' : 'rejected', 'remarks' => $remarks, 'acted_by' => user_id(), 'acted_at' => now()], 'id = ?', [$step['id']]);
        if (!$approve) {
            q("UPDATE request_approvals SET status = 'cancelled' WHERE req_type = ? AND request_id = ? AND status IN ('waiting','pending')", [$type, $reqId]);
            $final = 'rejected';
            return;
        }
        if ((int)$step['level'] >= $levels || $step['bypass']) {
            // the highest level approved (in turn, or at once by bypass): the lower levels still open are bypassed
            q("UPDATE request_approvals SET status = 'bypassed' WHERE req_type = ? AND request_id = ? AND status IN ('waiting','pending')", [$type, $reqId]);
            $final = 'approved';
            return;
        }
        $next = row("SELECT * FROM request_approvals WHERE req_type = ? AND request_id = ? AND status = 'waiting' AND level > ? ORDER BY level LIMIT 1", [$type, $reqId, (int)$step['level']]);
        if (!$next) {
            $final = 'approved';
            return;
        }
        update('request_approvals', ['status' => 'pending'], 'id = ?', [$next['id']]);
        update(APPR_TYPES[$type]['table'], ['current_level' => (int)$next['level']], 'id = ?', [$reqId]);
    });
    audit('ams', 'approval_' . $type . '_' . ($approve ? 'approve' : 'reject'), APPR_TYPES[$type]['table'], $reqId,
        ['level' => (int)$step['level'], 'on_behalf' => $step['on_behalf'], 'bypass' => $step['bypass'], 'remarks' => $remarks]);
    $who = $step['on_behalf'] ? ' on behalf of ' . $step['approver_name'] : '';
    if ($final === null) {
        $mail = appr_notify($type, $reqId);
        return [true, appr_req_title($type, $req) . ': level ' . (int)$step['level'] . ' approved' . $who . ', forwarded to level ' . (int)$next['level'] . ' (' . $next['approver_name'] . ').'
            . ($mail !== '' ? ' ' . $mail : ''), null];
    }
    return [true, '', $final];
}

/** Can the signed-in user see this laddered request among his pending approvals? (SQL for a request alias) */
function appr_pending_sql(string $type, string $alias): string
{
    $uid = (int)user_id();
    return "EXISTS (SELECT 1 FROM request_approvals ra WHERE ra.req_type = '" . $type . "' AND ra.request_id = $alias.id AND ra.approver_user_id = $uid
            AND (ra.status = 'pending' OR (ra.status = 'waiting' AND ra.can_bypass = 1)))";
}

/** The approval progress of a laddered request, for screens: one line per level. */
function appr_progress_html(string $type, array $req, bool $compact = false): string
{
    if ((int)($req['approval_levels'] ?? 0) === 0) {
        return '';
    }
    $out = [];
    foreach (appr_steps($type, (int)$req['id']) as $s) {
        $out[] = appr_step_line($s, $compact);
    }
    return '<ul class="appr-trail' . ($compact ? ' compact' : '') . '">' . implode('', $out) . '</ul>';
}

/** One level of a trail (overtime, pass slip, undertime or a leave step mapped to the same keys). */
function appr_step_line(array $s, bool $compact = false): string
{
    $st = (string)$s['status'];
    $txt = ['waiting' => 'Waiting', 'pending' => 'For approval', 'approved' => 'Approved', 'rejected' => 'Rejected', 'disallowed' => 'Disallowed', 'returned' => 'Returned',
        'bypassed' => 'Bypassed', 'cancelled' => 'Cancelled', 'skipped' => 'Skipped'][$st] ?? label($st);
    $cls = ['approved' => 'ok', 'rejected' => 'bad', 'disallowed' => 'bad', 'returned' => 'warn', 'pending' => 'now'][$st] ?? 'off';
    $actor = !empty($s['actor']) && !empty($s['acted_by']) && (int)$s['acted_by'] !== (int)($s['approver_user_id'] ?? 0) ? ' by ' . $s['actor'] : '';
    return '<li class="is-' . $cls . '"><span class="appr-lv">' . (int)($s['level'] ?? $s['step_no'] ?? 0) . '</span><span class="appr-who"><strong>' . h((string)$s['approver_name']) . '</strong>'
        . (!empty($s['approver_title']) ? '<small>' . h((string)$s['approver_title']) . '</small>' : '') . '</span>'
        . '<span class="appr-st">' . h($txt) . (!$compact && !empty($s['acted_at']) ? '<small>' . h(fmt_dt($s['acted_at'])) . h($actor) . '</small>' : '')
        . (!empty($s['can_bypass']) && $st === 'waiting' ? '<small>may approve at once</small>' : '') . '</span></li>';
}

/** Pending laddered requests waiting for the signed-in user (dashboard and the menu count). */
function appr_my_pending_count(): int
{
    if (!appr_ready() || !user_id()) {
        return 0;
    }
    $n = (int)val("SELECT COUNT(*) FROM request_approvals WHERE approver_user_id = ? AND (status = 'pending' OR (status = 'waiting' AND can_bypass = 1))", [user_id()]);
    $n += (int)val("SELECT COUNT(*) FROM leave_approval_steps WHERE approver_user_id = ? AND (status = 'pending' OR (status = 'waiting' AND can_bypass = 1))", [user_id()]);
    return $n;
}

/** Is this user named as an approver on any employee? (they get the Pending Approvals page) */
function appr_is_approver(array $u): bool
{
    if (empty($u['employee_id'])) {
        return false;
    }
    try {
        return mig_table_exists('employee_approvers') && (bool)val('SELECT COUNT(*) FROM employee_approvers WHERE approver_id = ?', [(int)$u['employee_id']]);
    } catch (Throwable $e) {
        return false;
    }
}

/* ============================================================================ leave */

/** The leave steps of an employee with approvers (replaces the supervisor / department head / HR chain of the leave type). */
function appr_leave_chain(array $emp): array
{
    $steps = [];
    foreach (appr_ladder((int)$emp['id']) as $s) {
        $steps[] = ['role' => 'approver', 'user_id' => $s['user_id'], 'name' => $s['name'], 'email' => $s['email'], 'title' => $s['title'], 'can_bypass' => $s['can_bypass']];
    }
    return $steps;
}

/** Label of a leave step: "Level 2 approver (Operations Manager)", or the role of the leave type chain. */
function leave_step_label(array $s): string
{
    if (($s['approver_role'] ?? '') === 'approver') {
        return 'Level ' . (int)$s['step_no'] . ' approver' . (!empty($s['approver_title']) ? ' (' . $s['approver_title'] . ')' : '');
    }
    return label((string)$s['approver_role']);
}

/* ============================================================================ overtime */

/** Can the signed-in user approve / reject this overtime request? */
function ot_can_act(array $r): bool
{
    if ($r['status'] !== 'pending') {
        return false;
    }
    if ((int)($r['approval_levels'] ?? 0) > 0) {
        return appr_actor_step('ot', $r) !== null;
    }
    if (is_super_user() || can_any(['dtr.approve', 'att_exceptions.approve'])) {
        return true;
    }
    return (int)$r['employee_id'] !== (int)my_employee_id() && can_any(['ot_requests.approve', 'approvals.approve'])
        && in_array((int)$r['employee_id'], my_team_ids(), true);
}

/**
 * Approve or reject an overtime request (single approval, or the user's level of the ladder). The day is recomputed
 * once the request is decided. Returns [ok, message].
 */
function ot_decide(int $id, string $decision, ?string $remarks = null): array
{
    $r = row("SELECT * FROM overtime_requests WHERE id = ?", [$id]);
    if (!$r || $r['status'] !== 'pending') {
        return [false, 'The overtime request is no longer pending.'];
    }
    $title = appr_req_title('ot', $r);
    if ((int)($r['approval_levels'] ?? 0) > 0) {
        [$ok, $msg, $final] = appr_act('ot', $id, $decision, $remarks);
        if (!$ok || $final === null) {
            return [$ok, $msg];
        }
        $decision = $final === 'approved' ? 'approve' : 'reject';
    } elseif (!ot_can_act($r)) {
        return [false, 'You cannot act on the ' . mb_strtolower($title) . '.'];
    }
    $approve = $decision === 'approve';
    $remarks = trim((string)$remarks) === '' ? null : mb_substr(trim((string)$remarks), 0, 255);
    update('overtime_requests', ['status' => $approve ? 'approved' : 'rejected', 'approved_by' => user_id(), 'approved_at' => now(), 'remarks' => $remarks], 'id = ?', [$id]);
    if ($r['ot_date'] <= today()) {
        process_dtr((int)$r['employee_id'], $r['ot_date']);
    }
    audit('ams', 'ot_' . ($approve ? 'approve' : 'reject'), 'overtime_requests', $id, ['remarks' => $remarks]);
    if ($mail = employee_email((int)$r['employee_id'])) {
        send_mail($mail, null, 'Overtime request ' . ($approve ? 'approved' : 'rejected') . ': ' . fmt_date($r['ot_date']),
            email_template('Overtime request ' . ($approve ? 'approved' : 'rejected'), '<p>Your request for <strong>' . h(rtrim(rtrim(number_format((float)$r['hours'], 2), '0'), '.'))
                . ' hour(s)</strong> of overtime on <strong>' . h(fmt_date($r['ot_date'])) . '</strong> was <strong>' . ($approve ? 'approved' : 'rejected') . '</strong>.</p>'
                . ($remarks ? '<p>Remarks: ' . h($remarks) . '</p>' : '') . email_button(abs_url('my_overtime'), 'Open My Overtime')), 'overtime_request', $id);
    }
    return [true, $title . ($approve ? ' approved' : ' rejected') . '.'];
}

/** Where a pending request stands, for the approval lists: "Level 2 of 3: Name, Position (you)". */
function appr_level_note(string $type, array $req): string
{
    $levels = (int)($req['approval_levels'] ?? 0);
    if ($levels === 0) {
        return '<span class="muted">Immediate superior / HR</span>';
    }
    $cur = null;
    foreach (appr_steps($type, (int)$req['id']) as $s) {
        if ($s['status'] === 'pending') {
            $cur = $s;
        }
    }
    if (!$cur) {
        return '';
    }
    $me = appr_actor_step($type, $req);
    $who = '';
    if ($me) {
        $who = $me['bypass'] ? ' <span class="appr-you">you may approve at once</span>' : ($me['on_behalf'] ? ' <span class="appr-you">on his behalf</span>' : ' <span class="appr-you">you</span>');
    }
    return '<span class="appr-note">Level ' . (int)$cur['level'] . ' of ' . $levels . ': <strong>' . h((string)$cur['approver_name']) . '</strong>'
        . ($cur['approver_title'] ? ', ' . h((string)$cur['approver_title']) : '') . $who . '</span>';
}

/** The levels of a leave with approvers (Pending Approvals): one line per level. */
function appr_leave_trail_html(int $appId, ?array $focus = null): string
{
    $steps = rows("SELECT * FROM leave_approval_steps WHERE application_id = ? AND status <> 'cancelled' ORDER BY step_no", [$appId]);
    if (!$steps || $steps[0]['approver_role'] !== 'approver' || count($steps) < 2) {
        return '';
    }
    $h = '';
    foreach ($steps as $s) {
        $h .= appr_step_line(['level' => $s['step_no'], 'approver_name' => $s['approver_name'], 'approver_title' => $s['approver_title'] ?? null,
            'status' => $s['status'], 'acted_at' => $s['acted_at'], 'can_bypass' => $s['can_bypass'] ?? 0], true);
    }
    return '<ul class="appr-trail compact">' . $h . '</ul>';
}
