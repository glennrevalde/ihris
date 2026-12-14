<?php
/**
 * Application bootstrap: configuration, session, error handling and library includes.
 */
declare(strict_types=1);

// Servers hardened against executable memory (SELinux, some PHP-FPM pools) cannot give PCRE its JIT memory: every
// preg_* call would then print "Allocation of JIT memory failed, PCRE JIT will be disabled". Without JIT the regular
// expressions work the same, only without that speed-up, so it is switched off before the first one runs.
@ini_set('pcre.jit', '0');

define('APP_ROOT', dirname(__DIR__));
define('UPLOAD_DIR', APP_ROOT . '/uploads');

$GLOBALS['config'] = require APP_ROOT . '/config/config.php';

date_default_timezone_set($GLOBALS['config']['timezone']);

if (!empty($GLOBALS['config']['debug'])) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}
// Deprecation notices of newer PHP versions (8.4 / 8.5, e.g. "Using null as an array offset is deprecated") are not
// errors: the code keeps working. They are written to the PHP error log instead of the page, where they would also
// stop redirects ("headers already sent"). 'show_deprecations' => true in config/config.php shows them again.
if (empty($GLOBALS['config']['show_deprecations'])) {
    set_error_handler(function (int $no, string $msg, string $file = '', int $line = 0): bool {
        if ($no & (E_DEPRECATED | E_USER_DEPRECATED)) {
            error_log('PHP Deprecated: ' . $msg . ' in ' . $file . ' on line ' . $line);
            return true;
        }
        return false;   // every other notice, warning and error is handled as before
    });
}

if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    session_name('IHRISSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}

// Every file of the application. A missing one (an update copied only in part) is reported plainly instead of a
// PHP fatal error: upload the complete update package, keeping the folders.
$__ihrisFiles = [
    '/db.php',
    '/helpers.php',
    '/tenancy.php',
    '/auth.php',
    '/permissions.php',
    '/access_ui.php',
    '/layout.php',
    '/crud.php',
    '/manual.php',
    '/mailer.php',
    '/pdf.php',
    '/pdfdoc.php',   // v42: PDF writer with images (payslip PDF with the company logo)
    '/xlsx.php',
    '/xlsxwrite.php',   // v43: Excel (.xlsx) export of the reports
    '/engine/org.php',
    '/engine/statutory.php',
    '/engine/leave.php',
    '/engine/attendance.php',
    '/engine/discipline.php',
    '/engine/evaluation.php',
    '/engine/ledger.php',
    '/engine/payroll.php',
    '/engine/closing.php',
    '/engine/termtrans.php',
    '/engine/csvimport.php',
    '/engine/dataimport.php',
    '/engine/quickref.php',
    '/engine/scope.php',
    '/engine/branding.php',
    '/engine/memos.php',
    '/engine/nte.php',
    '/engine/calendar.php',
    '/engine/loanreq.php',   // v20: Employee Loan / Deduction Request
    '/engine/pwreset.php',   // v21: password resets by the Super Admin
    '/engine/xlsgrid.php',   // v22: Excel attendance reports (JJM Logs) for the log import
    '/engine/passslip.php',   // v35: Pass Slip Form (Forgot to Swipe / Log)
    '/engine/undertime.php',   // v36: Undertime Form (Approved / Unauthorized undertime)
    '/engine/recruitment.php',   // v38: Recruitment and Hiring, onboarding
    '/engine/approval.php',   // v40: ladderized approval of leave, overtime, pass slips, undertime
    '/engine/payslip.php',
    '/engine/register.php',
    '/engine/payreports.php',
    '/engine/masterlist.php',
    '/engine/retro.php',
    '/engine/employee.php',
    '/engine/imports.php',
    '/engine/zk.php',
    '/engine/provision.php',
    '/migrations.php',
];
$__ihrisMissing = array_values(array_filter($__ihrisFiles, fn($f) => !is_file(__DIR__ . $f)));
if ($__ihrisMissing) {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Incomplete update</title>'
        . '<div style="font:15px/1.6 system-ui,Segoe UI,Arial,sans-serif;max-width:680px;margin:48px auto;padding:24px 28px;border:1px solid #f3d6a9;border-radius:14px;background:#fdf8ef;color:#0f1729">'
        . '<h1 style="font-size:20px;margin:0 0 8px">The update is not complete</h1>'
        . '<p style="margin:0 0 12px">These files of the system are missing on the server:</p><ul style="margin:0 0 14px;padding-left:20px;font-family:Consolas,monospace;font-size:13px">'
        . implode('', array_map(fn($f) => '<li>app' . htmlspecialchars($f) . '</li>', $__ihrisMissing)) . '</ul>'
        . '<p style="margin:0">Upload every file of the update package into the system folder, keeping its folders (app, assets, database, pages), then reload this page. Your data is not affected.</p></div>';
    exit;
}
foreach ($__ihrisFiles as $__f) {
    require_once __DIR__ . $__f;
}
unset($__ihrisFiles, $__ihrisMissing, $__f);
