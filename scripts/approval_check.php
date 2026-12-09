<?php
/**
 * Verifiering av adminmodulens godkännandeflöde (CLI only).
 *
 *   C:\xampp\php\php.exe -d zend.assertions=1 scripts\approval_check.php [--write]
 *
 * Utan --write körs enbart läs-/logiktester (fingerprints, veckogruppering,
 * statushärledning, timmatematik). Med --write körs dessutom skrivtester
 * mot EN gammal bokning: exakt före-tillstånd sparas först och återställs
 * byte-exakt efteråt (samma mönster som FAS 4-testerna).
 */
if (PHP_SAPI !== 'cli') { exit; }
define('TIMERAPPORT', 1);
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Repositories\ApprovalRepository;
use App\Services\ApprovalService;
use App\Services\ScheduleService;

$svc = new ApprovalService();
$repo = new ApprovalRepository();
$schedule = new ScheduleService();

// ---- 1. Logiktester (inga skrivningar) --------------------------------

// Statushärledning för adminveckor
$mk = static fn(int ...$st) => array_map(static fn($s) => ['is_pending' => $s], $st);
assert(ApprovalService::adminWeekStatus([]) === 'none');
assert(ApprovalService::adminWeekStatus($mk(0, 0)) === 'draft');
assert(ApprovalService::adminWeekStatus($mk(1, 1)) === 'submitted');
assert(ApprovalService::adminWeekStatus($mk(1, 2)) === 'submitted');
assert(ApprovalService::adminWeekStatus($mk(2, 2)) === 'approved');
assert(ApprovalService::adminWeekStatus($mk(0, 1)) === 'partial');
assert(ApprovalService::adminWeekStatus($mk(0, 2)) === 'partial');

// Fingerprint reagerar på varje relevant fält
$base = ['resid' => 'r1', 'starttime' => 480, 'endtime' => 720,
         'old_hours' => 4.0, 'modified' => 1700000000, 'is_pending' => 1];
$fp = ApprovalService::rowFingerprint($base);
assert($fp === ApprovalService::rowFingerprint($base));
foreach ([['starttime', 485], ['endtime', 725], ['old_hours', 5.0],
          ['modified', 1700000001], ['is_pending', 2]] as [$k, $v]) {
    assert($fp !== ApprovalService::rowFingerprint([$k => $v] + $base), "fingerprint ignores $k");
}

// Gruppfingerprint: endast inskickade rader ingår; ordningsoberoende
$r1 = $base;
$r2 = ['resid' => 'r2', 'starttime' => 0, 'endtime' => 0, 'old_hours' => null,
       'modified' => 0, 'is_pending' => 0];
assert(ApprovalService::groupFingerprint([$r1, $r2]) === ApprovalService::groupFingerprint([$r2, $r1]));
assert(ApprovalService::groupFingerprint([$r1, $r2]) === ApprovalService::groupFingerprint([$r1]));
$r2sub = ['is_pending' => 1] + $r2;
assert(ApprovalService::groupFingerprint([$r1, $r2sub]) !== ApprovalService::groupFingerprint([$r1]));

// Veckogruppering + timmatematik (bokat = old_hours när satt, diff = rapporterat - bokat)
$monday = $schedule->weekBounds('2026-W40')['start'];
$rows = [
    ['resid' => 'a', 'machid' => 'M1', 'start_date' => $monday, 'starttime' => 480, 'endtime' => 660,
     'old_hours' => 4.0, 'modified' => 1, 'is_pending' => 1, 'resource_name' => 'Test A'],
    ['resid' => 'b', 'machid' => 'M1', 'start_date' => $monday + 86400, 'starttime' => 480, 'endtime' => 720,
     'old_hours' => null, 'modified' => 1, 'is_pending' => 0, 'resource_name' => 'Test A'],
];
$groups = $svc->buildGroups($rows);
assert(count($groups) === 1);
$g = array_values($groups)[0];
assert($g['isoWeek'] === '2026-W40');
assert($g['jobCount'] === 2);
assert(abs($g['reported_hours'] - 7.0) < 0.001);   // 3 + 4
assert(abs($g['booked_hours'] - 8.0) < 0.001);     // 4 (old_hours) + 4
assert(abs($g['diff_hours'] - -1.0) < 0.001);
assert($g['pendingCount'] === 1 && $g['draftCount'] === 1);
assert($g['status'] === 'partial');
assert($g['adjustedCount'] === 1);

// Årsskiftesveckor hamnar i rätt ISO-grupp
$nyRows = [
    ['resid' => 'c', 'machid' => 'M1', 'start_date' => mktime(0, 0, 0, 12, 29, 2026), 'starttime' => 0,
     'endtime' => 60, 'old_hours' => null, 'modified' => 1, 'is_pending' => 1, 'resource_name' => 'Test A'],
    ['resid' => 'd', 'machid' => 'M1', 'start_date' => mktime(0, 0, 0, 1, 3, 2027), 'starttime' => 0,
     'endtime' => 60, 'old_hours' => null, 'modified' => 1, 'is_pending' => 1, 'resource_name' => 'Test A'],
];
$nyGroups = $svc->buildGroups($nyRows);
assert(count($nyGroups) === 1, 'v53 2026 spänner över årsskiftet och är EN vecka');
assert(array_values($nyGroups)[0]['isoWeek'] === '2026-W53');

echo "Logiktester: OK\n";

// ---- 2. Skrivtester (endast med --write) ------------------------------

if (!in_array('--write', $argv, true)) {
    echo "Skrivtester hoppade over (kor med --write for fullt test).\n";
    exit(0);
}

$pdo = Database::get();

// Valj en GAMMAL utkastbokning (fore 2015) att testa mot.
$stmt = $pdo->prepare(
    "SELECT resid, machid, is_pending, starttime, endtime, modified, old_hours
     FROM cal_reservations
     WHERE is_pending = 0 AND is_blackout <> 1 AND start_date < ?
     ORDER BY start_date DESC LIMIT 1"
);
$stmt->execute([mktime(0, 0, 0, 1, 1, 2015)]);
$orig = $stmt->fetch();
if ($orig === false) {
    echo "Ingen lamplig testbokning hittades - skrivtester avbrutna.\n";
    exit(1);
}
$resid = (string)$orig['resid'];
$machid = (string)$orig['machid'];
echo "Testbokning: resid=$resid machid=$machid (is_pending={$orig['is_pending']})\n";

$restore = static function () use ($pdo, $orig): void {
    $pdo->prepare("UPDATE cal_reservations SET is_pending = ?, starttime = ?, endtime = ?, modified = ?, old_hours = ? WHERE resid = ?")
        ->execute([$orig['is_pending'], $orig['starttime'], $orig['endtime'], $orig['modified'], $orig['old_hours'], $orig['resid']]);
};

try {
    $state = static function () use ($repo, $resid): array {
        $s = $repo->findStatesByIds([$resid]);
        return $s[$resid];
    };

    // T1: utkast kan inte godkannas (villkorad UPDATE matchar 0 rader)
    $res = $svc->approveBookings([$resid => ApprovalService::rowFingerprint($state())], $machid, 'TEST_ADMIN', 'check');
    assert($res['approved'] === 0 && $res['results'][$resid] === 'draft_refused');
    assert((int)$state()['is_pending'] === 0);
    echo "T1 utkast nekas: OK\n";

    // Flagga raden som inskickad (samma mutation som anstalldas submit)
    $pdo->prepare("UPDATE cal_reservations SET is_pending = 1 WHERE resid = ? AND is_pending = 0")->execute([$resid]);

    // T2: fel machid -> not_found, raden ororad
    $res = $svc->approveBookings([$resid => ApprovalService::rowFingerprint($state())], 'FEL_MACHID', 'TEST_ADMIN', 'check');
    assert($res['approved'] === 0 && $res['results'][$resid] === 'not_found');
    assert((int)$state()['is_pending'] === 1);
    echo "T2 fel machid nekas: OK\n";

    // T3: foraldrat fingerprint -> changed, raden ororad
    $res = $svc->approveBookings([$resid => 'stale-fingerprint'], $machid, 'TEST_ADMIN', 'check');
    assert($res['approved'] === 0 && $res['results'][$resid] === 'changed');
    assert((int)$state()['is_pending'] === 1);
    echo "T3 foraldrad vy nekas: OK\n";

    // T4: korrekt godkannande 1 -> 2; ENDAST is_pending andras
    $before = $state();
    $res = $svc->approveBookings([$resid => ApprovalService::rowFingerprint($before)], $machid, 'TEST_ADMIN', 'check');
    assert($res['approved'] === 1 && $res['results'][$resid] === 'approved');
    $after = $state();
    assert((int)$after['is_pending'] === 2);
    foreach (['starttime', 'endtime', 'modified', 'old_hours'] as $col) {
        assert((string)$after[$col] === (string)$before[$col], "approval far inte andra $col");
    }
    echo "T4 godkannande 1->2 (endast is_pending): OK\n";

    // T5: redan godkand kan inte godkannas/andras igen
    $res = $svc->approveBookings([$resid => ApprovalService::rowFingerprint($state())], $machid, 'TEST_ADMIN', 'check');
    assert($res['approved'] === 0 && $res['results'][$resid] === 'already_approved');
    assert((int)$state()['is_pending'] === 2);
    echo "T5 dubbelgodkannande nekas: OK\n";

    // T6: direkt villkorad UPDATE pa godkand rad = 0 rader (samtidighetsskyddet)
    assert($repo->approveOne($resid, $machid) === 0);
    echo "T6 villkorad UPDATE pa lasta rader: OK\n";
} finally {
    $restore();
}

// Byte-exakt aterstallning verifierad
$stmt = $pdo->prepare("SELECT is_pending, starttime, endtime, modified, old_hours FROM cal_reservations WHERE resid = ?");
$stmt->execute([$resid]);
$now = $stmt->fetch();
foreach (['is_pending', 'starttime', 'endtime', 'modified', 'old_hours'] as $col) {
    assert((string)$now[$col] === (string)$orig[$col], "restore mismatch: $col");
}
echo "Aterstallning byte-exakt: OK\n\nALLA TESTER: PASS\n";
