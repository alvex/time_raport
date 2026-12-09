<?php
namespace App\Core;

if (!defined('TIMERAPPORT')) { http_response_code(403); exit; }

/**
 * File-based audit trail for the admin approval flow (no DB tables may
 * be added). One file per month under storage/logs/, named *.log.php
 * with a leading "<?php exit;" so the file is inert even if requested
 * directly — same hardening as App\Core\Logger.
 *
 * Logged per event: when, which admin (memberid), which employee
 * (machid), which booking (resid), old -> new status, the outcome and
 * any conflict reason. NO passwords and NO customer data (names,
 * addresses, comments) are ever written here.
 *
 * Scope note (documented in SECURITY.md): approvals performed directly
 * in legacy scheduledev do NOT appear here — legacy has no equivalent
 * logging, so this trail covers only actions taken through this app.
 */
final class AuditLog
{
    public static function approval(array $fields): void
    {
        self::write('APPROVAL', $fields);
    }

    public static function adminLogin(string $adminId, bool $ok): void
    {
        self::write('ADMIN_LOGIN', ['admin' => $adminId, 'result' => $ok ? 'ok' : 'denied']);
    }

    private static function write(string $event, array $fields): void
    {
        $dir = TR_STORAGE . '/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file = $dir . '/approval-' . date('Y-m') . '.log.php';
        if (!is_file($file)) {
            @file_put_contents($file, "<?php exit; ?>\n", LOCK_EX);
        }
        $parts = [];
        foreach ($fields as $k => $v) {
            // Single-line key=value pairs; strip everything that could
            // break the line format or smuggle markup into the log.
            $clean = preg_replace('/[^\w@.\/:+-]/u', '_', (string)$v);
            $parts[] = $k . '=' . $clean;
        }
        $line = sprintf("[%s] %s %s ip=%s\n",
            date('Y-m-d H:i:s'),
            $event,
            implode(' ', $parts),
            preg_replace('/[^0-9a-fA-F.:]/', '', (string)($_SERVER['REMOTE_ADDR'] ?? 'cli'))
        );
        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }
}
