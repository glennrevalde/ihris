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

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/tenancy.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/access_ui.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/crud.php';
require_once __DIR__ . '/manual.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/pdf.php';
require_once __DIR__ . '/xlsx.php';
require_once __DIR__ . '/engine/org.php';
require_once __DIR__ . '/engine/statutory.php';
require_once __DIR__ . '/engine/leave.php';
require_once __DIR__ . '/engine/attendance.php';
require_once __DIR__ . '/engine/discipline.php';
require_once __DIR__ . '/engine/evaluation.php';
require_once __DIR__ . '/engine/ledger.php';
require_once __DIR__ . '/engine/payroll.php';
require_once __DIR__ . '/engine/closing.php';
require_once __DIR__ . '/engine/termtrans.php';
require_once __DIR__ . '/engine/csvimport.php';
require_once __DIR__ . '/engine/dataimport.php';
require_once __DIR__ . '/engine/quickref.php';
require_once __DIR__ . '/engine/scope.php';
require_once __DIR__ . '/engine/branding.php';
require_once __DIR__ . '/engine/memos.php';
require_once __DIR__ . '/engine/nte.php';
require_once __DIR__ . '/engine/calendar.php';
require_once __DIR__ . '/engine/loanreq.php';   // v20: Employee Loan / Deduction Request
require_once __DIR__ . '/engine/pwreset.php';   // v21: password resets by the Super Admin
require_once __DIR__ . '/engine/xlsgrid.php';   // v22: Excel attendance reports (JJM Logs) for the log import
require_once __DIR__ . '/engine/passslip.php';   // v35: Pass Slip Form (Forgot to Swipe / Log)
require_once __DIR__ . '/engine/undertime.php';  // v36: Undertime Form (Approved / Unauthorized undertime)
require_once __DIR__ . '/engine/recruitment.php';   // v38: Recruitment and Hiring, onboarding
require_once __DIR__ . '/engine/approval.php';      // v40: ladderized approval of leave, overtime, pass slips, undertime
require_once __DIR__ . '/engine/payslip.php';
require_once __DIR__ . '/engine/register.php';
require_once __DIR__ . '/engine/payreports.php';
require_once __DIR__ . '/engine/masterlist.php';
require_once __DIR__ . '/engine/retro.php';
require_once __DIR__ . '/engine/employee.php';
require_once __DIR__ . '/engine/imports.php';
require_once __DIR__ . '/engine/zk.php';
require_once __DIR__ . '/engine/provision.php';
require_once __DIR__ . '/migrations.php';
