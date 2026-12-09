<?php
namespace App\Services;

if (!defined('TIMERAPPORT')) { http_response_code(403); exit; }

use App\Core\AuditLog;
use App\Core\Logger;
use App\Core\View;
use App\Repositories\ApprovalRepository;

/**
 * Admin approval flow on top of the shared is_pending state machine
 * (0 = draft, 1 = submitted, 2 = approved). The status lives ONLY in
 * cal_reservations.is_pending, so an approval made here is immediately
 * visible in scheduledev and vice versa — there is no copy to sync.
 *
 * Verified legacy mutation (ResDB::approve_res, lib/db/ResDB.class.php:
 * 492-510): approval sets is_pending = 2 and touches nothing else.
 * This service adds what MyISAM cannot give us transactionally:
 *
 *  - Staleness fingerprints: every approval POST carries a fingerprint
 *    of the row state the admin actually reviewed (times, old_hours,
 *    modified, is_pending). If the row changed in EITHER system since
 *    the page was rendered, the fingerprint no longer matches and the
 *    approval is refused with 'changed' — the admin must re-review.
 *  - Conditional UPDATE (resid + machid + is_pending = 1): the final,
 *    atomic-per-statement guard. A concurrent approval from scheduledev
 *    (or a double click here) matches 0 rows -> 'conflict'; nothing is
 *    overwritten and already-approved rows are never modified.
 *  - Only submitted rows (1) are ever approvable. Draft rows are
 *    refused per row AND excluded from week/bulk approvals, so a
 *    partially submitted week can never have its drafts auto-approved.
 *
 * Hour semantics match the employee flow and the report email:
 * reported = (endtime - starttime)/60 clamped at 0; booked = old_hours
 * when set (legacy keeps the pre-adjustment hours there), else the
 * current duration; diff = reported - booked.
 */
final class ApprovalService
{
    /** Admin week status keys: draft | partial | submitted | approved | none. */
    public const WEEK_RANGE_MAX_DAYS = 366;

    /**
     * Adminöversiktens rullande fönster: väntande uppdrag vars start_date
     * ligger längre tillbaka än så visas inte där (men alltid i
     * "Alla inskickade tidrapporter", där de fortfarande kan godkännas).
     */
    public const QUEUE_WINDOW_DAYS = 30;

    private ApprovalRepository $repo;
    private ScheduleService $schedule;

    public function __construct(?ApprovalRepository $repo = null, ?ScheduleService $schedule = null)
    {
        $this->repo = $repo ?? new ApprovalRepository();
        $this->schedule = $schedule ?? new ScheduleService();
    }

    // ---------------------------------------------------------------
    // Fingerprints (staleness protection)
    // ---------------------------------------------------------------

    /**
     * Fingerprint of everything an admin's approval decision rests on.
     * Any change to times, original hours, modification timestamp or
     * status — from this app OR from scheduledev — invalidates it.
     */
    public static function rowFingerprint(array $row): string
    {
        return sha1(implode('|', [
            (string)$row['resid'],
            (string)(int)$row['starttime'],
            (string)(int)$row['endtime'],
            $row['old_hours'] === null ? '' : (string)(float)$row['old_hours'],
            (string)(int)($row['modified'] ?? 0),
            (string)(int)$row['is_pending'],
        ]));
    }

    /**
     * Fingerprint of a whole week report's SUBMITTED rows (the approvable
     * set). Order-independent. Changes when any submitted row changes,
     * disappears, gets approved elsewhere, or a new row is submitted.
     */
    public static function groupFingerprint(array $rows): string
    {
        $prints = [];
        foreach ($rows as $r) {
            if ((int)$r['is_pending'] === 1) {
                $prints[] = self::rowFingerprint($r);
            }
        }
        sort($prints);
        return sha1(implode(',', $prints));
    }

    // ---------------------------------------------------------------
    // Derivation / enrichment
    // ---------------------------------------------------------------

    /** Week status for the ADMIN views (distinguishes partial weeks). */
    public static function adminWeekStatus(array $rows): string
    {
        if ($rows === []) {
            return 'none';
        }
        $states = array_map(static fn($r) => (int)$r['is_pending'], $rows);
        $hasDraft = in_array(0, $states, true);
        $hasLocked = in_array(1, $states, true) || in_array(2, $states, true);
        if ($hasDraft) {
            return $hasLocked ? 'partial' : 'draft';
        }
        return in_array(1, $states, true) ? 'submitted' : 'approved';
    }

    /** Display enrichment for one admin booking row. */
    public function enrich(array $r): array
    {
        // Times are shown with the EMPLOYEE's display offset
        // (cal_login.timezone - legacy base), i.e. exactly what the
        // employee sees and what the report email contains. Legacy's
        // admin pages used the admin's own offset (0) and therefore
        // showed raw stored times — documented deviation.
        $offset = $r['employee_tz'] !== null
            ? (float)$r['employee_tz'] - (float)tr_config('legacy_tz_base', 0.0)
            : 0.0;
        $minutes = (int)$r['endtime'] - (int)$r['starttime'];
        $reported = max(0, $minutes) / 60;
        $booked = ($r['old_hours'] !== null && (float)$r['old_hours'] > 0)
            ? (float)$r['old_hours']
            : $reported;
        $diff = $reported - $booked;

        $r['minutes']        = $minutes;
        $r['reported_hours'] = $reported;
        $r['booked_hours']   = $booked;
        $r['diff_hours']     = $diff;
        $r['adjusted']       = abs($diff) >= 0.05; // old_hours set & differs
        $r['display_start']  = TimeFormatter::formatTime((int)$r['starttime'], $offset);
        $r['display_end']    = TimeFormatter::formatTime((int)$r['endtime'], $offset);
        $r['display_date']   = TimeFormatter::formatDate((int)$r['start_date']);
        $r['short_date']     = TimeFormatter::formatShortDate((int)$r['start_date']);
        $r['employee_name']  = View::text($r['resource_name']);
        $r['customer']       = trim(View::text($r['fname']) . ' ' . View::text($r['lname']));
        $r['display_address'] = trim(View::text($r['address']), " \t,");
        $r['display_city']   = View::text($r['city']);
        $r['comment']        = View::text($r['summary']);
        $r['status_key']     = ReportService::bookingStatus((int)$r['is_pending']);
        $r['fingerprint']    = self::rowFingerprint($r);
        return $r;
    }

    /** ISO week id for a booking's start_date. */
    private function isoWeekOf(int $ts): string
    {
        return date('o', $ts) . '-W' . date('W', $ts);
    }

    /**
     * Bucket raw admin rows into employee-week groups with aggregates.
     * @return array<string, array> key "machid|isoWeek"
     */
    public function buildGroups(array $rows): array
    {
        $buckets = [];
        foreach ($rows as $r) {
            $key = $r['machid'] . '|' . $this->isoWeekOf((int)$r['start_date']);
            $buckets[$key][] = $r;
        }

        $groups = [];
        foreach ($buckets as $key => $bucket) {
            [$machid, $isoWeek] = explode('|', $key, 2);
            $booked = 0.0;
            $reported = 0.0;
            $pendingHours = 0.0;
            $pending = $approved = $draft = $adjusted = 0;
            foreach ($bucket as $r) {
                $minutes = (int)$r['endtime'] - (int)$r['starttime'];
                $rep = max(0, $minutes) / 60;
                $bok = ($r['old_hours'] !== null && (float)$r['old_hours'] > 0)
                    ? (float)$r['old_hours'] : $rep;
                $reported += $rep;
                $booked += $bok;
                if (abs($rep - $bok) >= 0.05) {
                    $adjusted++;
                }
                switch ((int)$r['is_pending']) {
                    case 1: $pending++; $pendingHours += $rep; break;
                    case 2: $approved++; break;
                    default: $draft++; break;
                }
            }
            $groups[$key] = [
                'key'            => $key,
                'machid'         => $machid,
                'isoWeek'        => $isoWeek,
                'weekNumber'     => $this->schedule->weekNumber($isoWeek),
                'rangeLabel'     => $this->schedule->weekRangeLabel($isoWeek),
                'employee_name'  => View::text($bucket[0]['resource_name']),
                'jobCount'       => count($bucket),
                'booked_hours'   => $booked,
                'reported_hours' => $reported,
                'diff_hours'     => $reported - $booked,
                'pendingCount'   => $pending,
                'pending_hours'  => $pendingHours,
                'approvedCount'  => $approved,
                'draftCount'     => $draft,
                'adjustedCount'  => $adjusted,
                // cal_resources.status: 'a' aktiv / 'u' inaktiv — för den
                // diskreta inaktiv-markeringen i "alla"-vyn.
                'inactive'       => ($bucket[0]['resource_status'] ?? 'a') !== 'a',
                'status'         => self::adminWeekStatus($bucket),
                'fingerprint'    => self::groupFingerprint($bucket),
            ];
        }
        return $groups;
    }

    // ---------------------------------------------------------------
    // Overview (admin_reports) with filters/sorting
    // ---------------------------------------------------------------

    /**
     * Parse+validate the overview query (everything falls back to safe
     * defaults — manipulated parameters can never widen access, only
     * change which rows the admin sees), fetch and group.
     *
     * $opts (server-side, never from the request):
     *   includeInactive  false = ONLY active employees (cal_resources.
     *                    status 'a') — the admin default. true = the
     *                    "Alla inskickade tidrapporter" view and history.
     *   queueDefault     true = when the request gives no explicit
     *                    period (week/from/to), show the ENTIRE approval
     *                    queue (every is_pending = 1 row regardless of
     *                    age) instead of the last-12-weeks range.
     *   employeeWindowDefault
     *                    true (admin_reports) = when ONE employee is
     *                    selected and the request gives no explicit
     *                    period, default to the window "first day of the
     *                    PREVIOUS calendar month .. today" (Europe/
     *                    Stockholm via bootstrap), filtered on the work
     *                    date (start_date). Spans year boundaries via
     *                    PHP's relative date math.
     */
    public function buildOverview(array $q, array $opts = []): array
    {
        $includeInactive = !empty($opts['includeInactive']);
        $queueDefault = !empty($opts['queueDefault']);
        $employeeWindow = !empty($opts['employeeWindowDefault']);
        $currentWeek = $this->schedule->currentIsoWeek();

        // --- employee (needed before the period default is chosen) ------
        $machid = isset($q['machid']) && is_string($q['machid']) && $q['machid'] !== ''
            ? $q['machid'] : null;

        // --- period ---------------------------------------------------
        $week = $this->schedule->normalizeIsoWeek(isset($q['week']) && is_string($q['week']) ? $q['week'] : null);
        $from = $this->parseDate($q['from'] ?? null);
        $to = $this->parseDate($q['to'] ?? null);
        $queueMode = $queueDefault && $week === null && $from === null && $to === null;
        $employeeDefault = false;
        $startTs = $endTs = 0;
        if ($queueMode) {
            // Hela godkännandekön — perioden bestäms av raderna själva.
        } elseif ($employeeWindow && $machid !== null && $week === null && $from === null && $to === null) {
            // Vald anställd utan uttrycklig period: första dagen i
            // föregående kalendermånad t.o.m. idag (inklusive), i
            // Europe/Stockholm. 9 dec → 1 nov–9 dec; 9 jan → 1 dec
            // föregående år–9 jan.
            $startTs = strtotime('midnight first day of last month');
            $endTs = strtotime('today');
            $employeeDefault = true;
        } elseif ($week !== null) {
            $b = $this->schedule->weekBounds($week);
            $startTs = $b['start'];
            $endTs = $b['end'];
        } elseif ($from !== null || $to !== null) {
            $endTs = $to ?? strtotime('today');
            $startTs = $from ?? strtotime('-84 days', $endTs);
            if ($startTs > $endTs) {
                [$startTs, $endTs] = [$endTs, $startTs];
            }
            // Bound the window so a manipulated range cannot pull the
            // whole 100k-row history into one page.
            $maxSpan = self::WEEK_RANGE_MAX_DAYS * 86400;
            if (($endTs - $startTs) > $maxSpan) {
                $startTs = $endTs - $maxSpan;
            }
        } else {
            // Default: the last 12 ISO weeks incl. the current one.
            $firstWeek = $this->schedule->adjacentWeek($currentWeek, -11);
            $startTs = $this->schedule->weekBounds($firstWeek)['start'];
            $endTs = $this->schedule->weekBounds($currentWeek)['end'];
        }

        $status = isset($q['status']) && in_array($q['status'], ['submitted', 'partial', 'approved', 'draft'], true)
            ? $q['status'] : 'all';
        $devOnly = !empty($q['dev']);
        $search = isset($q['q']) && is_string($q['q']) ? trim($q['q']) : '';

        $sort = isset($q['sort']) && in_array($q['sort'], ['employee', 'week', 'reported', 'diff'], true)
            ? $q['sort'] : 'week';
        $dir = (isset($q['dir']) && $q['dir'] === 'asc') ? 'asc' : 'desc';

        if ($queueMode) {
            // Hela kön (alla is_pending = 1); machid-filtret appliceras
            // på grupperna nedan. Aktiv-filtret ligger server-side i
            // repositoryt.
            $rows = $this->repo->findAllPending(!$includeInactive);
        } else {
            $rows = $this->repo->findAllBetween($startTs, $endTs, $machid, !$includeInactive);
        }
        $groups = array_values($this->buildGroups($rows));
        if ($queueMode && $machid !== null) {
            $groups = array_values(array_filter($groups, static fn($g) => $g['machid'] === $machid));
        }

        // --- filter -----------------------------------------------------
        $groups = array_values(array_filter($groups, static function (array $g) use ($status, $devOnly, $search): bool {
            if ($status !== 'all' && $g['status'] !== $status) {
                return false;
            }
            if ($devOnly && $g['adjustedCount'] === 0 && abs($g['diff_hours']) < 0.05) {
                return false;
            }
            if ($search !== '' && mb_stripos($g['employee_name'], $search) === false) {
                return false;
            }
            return true;
        }));

        // --- sort -------------------------------------------------------
        usort($groups, static function (array $a, array $b) use ($sort, $dir): int {
            $cmp = match ($sort) {
                'employee' => strcasecmp($a['employee_name'], $b['employee_name'])
                    ?: strcmp($b['isoWeek'], $a['isoWeek']),
                'reported' => $a['reported_hours'] <=> $b['reported_hours'],
                'diff'     => abs($a['diff_hours']) <=> abs($b['diff_hours']),
                default    => strcmp($a['isoWeek'], $b['isoWeek'])
                    ?: strcasecmp($a['employee_name'], $b['employee_name']),
            };
            return $dir === 'asc' ? $cmp : -$cmp;
        });

        // Totaler för det som visas: väntande veckorapporter/pass/timmar.
        $totals = ['pendingGroups' => 0, 'pendingBookings' => 0, 'pendingHours' => 0.0];
        foreach ($groups as $g) {
            if ($g['pendingCount'] > 0) {
                $totals['pendingGroups']++;
                $totals['pendingBookings'] += $g['pendingCount'];
                $totals['pendingHours'] += $g['pending_hours'];
            }
        }

        $employees = $this->employeesForFilter(!$includeInactive);

        return [
            'groups'    => $groups,
            'totals'    => $totals,
            'queueMode' => $queueMode,
            'employeeDefault' => $employeeDefault,
            // Veckonavigering endast när ett veckofilter är valt — då
            // bläddrar ‹/› vidare till intilliggande veckor.
            'weekNav'   => $week !== null ? $this->weekNav($week) : null,
            'filters'   => [
                'machid' => $machid, 'week' => $week,
                'from'   => $from !== null ? date('Y-m-d', $from) : '',
                'to'     => $to !== null ? date('Y-m-d', $to) : '',
                'status' => $status, 'dev' => $devOnly, 'q' => $search,
                'sort'   => $sort, 'dir' => $dir,
            ],
            'rangeText' => $queueMode ? '' : date('Y-m-d', $startTs) . ' – ' . date('Y-m-d', $endTs),
            'employees' => $employees,
        ];
    }

    /**
     * Anställda för filterlistor, sorterade på VISNINGSNAMNET
     * (View::text-avkodat) — databasens ORDER BY name sorterar på
     * råbytes och kan avvika för blandad latin1/UTF-8-data.
     */
    public function employeesForFilter(bool $activeOnly = true): array
    {
        $employees = array_map(
            static fn(array $e) => [
                'machid'   => $e['machid'],
                'name'     => View::text($e['name']),
                'inactive' => ($e['status'] ?? 'a') !== 'a',
            ],
            $this->repo->employees($activeOnly)
        );
        usort($employees, static fn(array $a, array $b) => strcasecmp($a['name'], $b['name']));
        return $employees;
    }

    private function parseDate($raw): ?int
    {
        if (!is_string($raw) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return null;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $raw));
        if (!checkdate($m, $d, $y) || $y < 2000 || $y > 2100) {
            return null;
        }
        return mktime(0, 0, 0, $m, $d, $y);
    }

    // ---------------------------------------------------------------
    // Week detail
    // ---------------------------------------------------------------

    /** One employee-week for the admin detail view, or null. */
    public function weekDetail(string $machid, string $isoWeek): ?array
    {
        $norm = $this->schedule->normalizeIsoWeek($isoWeek);
        if ($norm === null) {
            return null;
        }
        $b = $this->schedule->weekBounds($norm);
        $raw = $this->repo->findAllBetween($b['start'], $b['end'], $machid);
        if ($raw === []) {
            return null;
        }
        $rows = array_map(fn(array $r) => $this->enrich($r), $raw);

        $booked = array_sum(array_column($rows, 'booked_hours'));
        $reported = array_sum(array_column($rows, 'reported_hours'));
        return [
            'machid'         => $machid,
            'isoWeek'        => $norm,
            'weekNumber'     => $this->schedule->weekNumber($norm),
            'rangeLabel'     => $this->schedule->weekRangeLabel($norm),
            'employee_name'  => $rows[0]['employee_name'],
            'inactive'       => ($raw[0]['resource_status'] ?? 'a') !== 'a',
            'rows'           => $rows,
            'booked_hours'   => $booked,
            'reported_hours' => $reported,
            'diff_hours'     => $reported - $booked,
            'pendingCount'   => count(array_filter($rows, static fn($r) => (int)$r['is_pending'] === 1)),
            'approvedCount'  => count(array_filter($rows, static fn($r) => (int)$r['is_pending'] === 2)),
            'draftCount'     => count(array_filter($rows, static fn($r) => (int)$r['is_pending'] === 0)),
            'status'         => self::adminWeekStatus($raw),
            'fingerprint'    => self::groupFingerprint($raw),
        ];
    }

    // ---------------------------------------------------------------
    // Approvals (the writes)
    // ---------------------------------------------------------------

    /**
     * Approve a set of individually reviewed bookings.
     *
     * @param array<string,string> $items resid => fingerprint from the form
     * @return array{approved:int, results:array<string,string>}
     *         per-resid outcome: approved | changed | already_approved |
     *         draft_refused | conflict | not_found
     */
    public function approveBookings(array $items, string $machid, string $adminId, string $context): array
    {
        $results = [];
        $approvedCount = 0;

        $states = $this->repo->findStatesByIds(array_keys($items));

        foreach ($items as $resid => $fingerprint) {
            $resid = (string)$resid;
            $state = $states[$resid] ?? null;

            if ($state === null || (string)$state['machid'] !== $machid) {
                // Missing, blacked out, or belongs to another employee
                // than the report being approved — refuse identically.
                $results[$resid] = 'not_found';
            } elseif ((int)$state['is_pending'] === 2) {
                $results[$resid] = 'already_approved';
            } elseif ((int)$state['is_pending'] !== 1) {
                $results[$resid] = 'draft_refused';
            } elseif (!hash_equals(self::rowFingerprint($state), (string)$fingerprint)) {
                // The row changed (here or in scheduledev) after the admin
                // loaded the page — force a re-review.
                $results[$resid] = 'changed';
            } else {
                // Atomic conditional flip 1 -> 2 (MyISAM table lock per
                // statement). 0 rows = a concurrent change won the race.
                $ok = $this->repo->approveOne($resid, $machid) === 1;
                $results[$resid] = $ok ? 'approved' : 'conflict';
                if ($ok) {
                    $approvedCount++;
                }
            }

            AuditLog::approval([
                'admin'    => $adminId,
                'employee' => $machid,
                'resid'    => $resid,
                'old'      => $state === null ? '-' : (string)(int)$state['is_pending'],
                'new'      => $results[$resid] === 'approved' ? '2' : '-',
                'result'   => $results[$resid],
                'context'  => $context,
            ]);
            if ($results[$resid] !== 'approved' && $results[$resid] !== 'already_approved') {
                Logger::warn("Approval refused ($results[$resid]) resid=$resid employee=$machid admin=$adminId");
            }
        }

        return ['approved' => $approvedCount, 'results' => $results];
    }

    /**
     * Approve ALL submitted rows of one employee-week. The group
     * fingerprint must match the current submitted set — if any row was
     * changed/approved/added since the admin reviewed the page, the whole
     * group is refused ('changed') and must be re-reviewed. Draft rows
     * are never part of the set.
     *
     * @return array{approved:int, status:string}
     *         status: approved | nothing_pending | changed
     */
    public function approveWeek(string $machid, string $isoWeek, string $groupFingerprint, string $adminId): array
    {
        $norm = $this->schedule->normalizeIsoWeek($isoWeek);
        if ($norm === null) {
            return ['approved' => 0, 'status' => 'changed'];
        }
        $b = $this->schedule->weekBounds($norm);
        $raw = $this->repo->findAllBetween($b['start'], $b['end'], $machid);

        $pending = array_values(array_filter($raw, static fn($r) => (int)$r['is_pending'] === 1));
        if ($pending === []) {
            AuditLog::approval([
                'admin' => $adminId, 'employee' => $machid, 'week' => $norm,
                'result' => 'nothing_pending', 'context' => 'week',
            ]);
            return ['approved' => 0, 'status' => 'nothing_pending'];
        }
        if (!hash_equals(self::groupFingerprint($raw), $groupFingerprint)) {
            AuditLog::approval([
                'admin' => $adminId, 'employee' => $machid, 'week' => $norm,
                'result' => 'changed', 'context' => 'week',
            ]);
            return ['approved' => 0, 'status' => 'changed'];
        }

        $items = [];
        foreach ($pending as $r) {
            $items[(string)$r['resid']] = self::rowFingerprint($r);
        }
        $res = $this->approveBookings($items, $machid, $adminId, 'week:' . $norm);
        return ['approved' => $res['approved'], 'status' => 'approved'];
    }

    // ---------------------------------------------------------------
    // Dashboard
    // ---------------------------------------------------------------

    /**
     * All dashboard numbers, computed live from the shared database.
     * The QUEUE block is global (every is_pending = 1 row regardless of
     * age); the PERIOD block covers one month (default: current).
     */
    /**
     * Data för veckonavigeringen "‹ Föregående vecka · Vecka N · Nästa
     * vecka ›" (partials/week_nav.php): adminöversikten centrerar på
     * innevarande vecka, rapportvyn på det valda veckofiltret.
     */
    public function weekNav(string $isoWeek): array
    {
        $current = $this->schedule->currentIsoWeek();
        return [
            'week'        => $isoWeek,
            'prev'        => $this->schedule->adjacentWeek($isoWeek, -1),
            'next'        => $this->schedule->adjacentWeek($isoWeek, 1),
            'weekNumber'  => $this->schedule->weekNumber($isoWeek),
            'rangeLabel'  => $this->schedule->weekRangeLabel($isoWeek),
            'isCurrent'   => $isoWeek === $current,
            'currentWeek' => $current,
        ];
    }

    public function dashboard(?string $month, ?string $week = null): array
    {
        $currentWeek = $this->schedule->currentIsoWeek();
        // Veckokortet på översikten kan bläddra vecka för vecka utan att
        // lämna sidan; ogiltigt värde faller tillbaka till innevarande.
        $selectedWeek = $this->schedule->normalizeIsoWeek($week) ?? $currentWeek;
        $month = $this->schedule->normalizeMonth($month) ?? $this->schedule->currentMonth();
        $mb = $this->schedule->monthBounds($month);

        // --- Queue: ENDAST aktiva anställda och ENDAST uppdrag vars
        // start_date ligger inom de senaste 30 dagarna (rullande gräns,
        // midnatt Europe/Stockholm — bootstrap sätter tidszonen). Äldre
        // väntande rapporter nås via "Alla inskickade tidrapporter" och
        // kan fortfarande godkännas där. ---------------------------------
        $queueCutoff = strtotime('today -' . self::QUEUE_WINDOW_DAYS . ' days');
        $pendingRows = $this->repo->findAllPending(true, $queueCutoff);
        $pendingGroups = $this->buildGroups($pendingRows);
        $pendingMinutes = 0;
        $pendingEmployees = [];
        foreach ($pendingRows as $r) {
            $pendingMinutes += max(0, (int)$r['endtime'] - (int)$r['starttime']);
            $pendingEmployees[(string)$r['machid']] = true;
        }
        $overdue = array_values(array_filter(
            $pendingGroups,
            static fn(array $g) => strcmp($g['isoWeek'], $currentWeek) < 0
        ));
        usort($overdue, static fn($a, $b) => strcmp($a['isoWeek'], $b['isoWeek'])
            ?: strcasecmp($a['employee_name'], $b['employee_name']));

        // Gruppera de väntande rapporterna per ISO-vecka (äldsta först) för
        // översiktens expanderbara veckogrupper. Har alla rapporter i en
        // vecka samma status lyfts den till grupprubriken (uniformStatus),
        // annars null och status visas per rad.
        $overdueWeeks = [];
        foreach ($overdue as $g) {
            $wk = $g['isoWeek'];
            if (!isset($overdueWeeks[$wk])) {
                $overdueWeeks[$wk] = [
                    'isoWeek'       => $wk,
                    'weekNumber'    => $g['weekNumber'],
                    'rangeLabel'    => $g['rangeLabel'],
                    'groups'        => [],
                    'reportCount'   => 0,
                    'pendingHours'  => 0.0,
                    'uniformStatus' => $g['status'],
                ];
            }
            $overdueWeeks[$wk]['groups'][] = $g;
            $overdueWeeks[$wk]['reportCount']++;
            $overdueWeeks[$wk]['pendingHours'] += $g['pending_hours'];
            if ($overdueWeeks[$wk]['uniformStatus'] !== $g['status']) {
                $overdueWeeks[$wk]['uniformStatus'] = null;
            }
        }
        $overdueWeeks = array_values($overdueWeeks);

        // --- Period (selected month) ------------------------------------
        // monthBounds' end is EXCLUSIVE (first day of next month); the
        // repository range filter is inclusive on end_date, so step back
        // one calendar day to the month's true last midnight (DST-safe).
        // Endast AKTIVA anställda — adminöversiktens standard.
        $rows = $this->repo->findAllBetween($mb['start'], strtotime('-1 day', $mb['end']), null, true);
        $reportedMinutes = $approvedMinutes = 0;
        $adjustedCount = 0;
        foreach ($rows as $r) {
            $min = max(0, (int)$r['endtime'] - (int)$r['starttime']);
            $rep = $min / 60;
            $bok = ($r['old_hours'] !== null && (float)$r['old_hours'] > 0) ? (float)$r['old_hours'] : $rep;
            if ((int)$r['is_pending'] >= 1) {
                $reportedMinutes += $min;
            }
            if ((int)$r['is_pending'] === 2) {
                $approvedMinutes += $min;
            }
            if (abs($rep - $bok) >= 0.05) {
                $adjustedCount++;
            }
        }

        // --- "Not yet reported": draft rows in the PREVIOUS ISO week ----
        $prevWeek = $this->schedule->adjacentWeek($currentWeek, -1);
        $pb = $this->schedule->weekBounds($prevWeek);
        $prevRows = $this->repo->findAllBetween($pb['start'], $pb['end'], null, true);
        $notReported = [];
        foreach ($prevRows as $r) {
            if ((int)$r['is_pending'] === 0) {
                $notReported[(string)$r['machid']] = View::text($r['resource_name']);
            }
        }
        asort($notReported, SORT_FLAG_CASE | SORT_STRING);

        return [
            'weekNav'           => $this->weekNav($selectedWeek),
            'employees'         => $this->employeesForFilter(true),
            'month'             => $month,
            'monthLabel'        => $this->schedule->monthLabel($month),
            'prevMonth'         => $this->schedule->adjacentMonth($month, -1),
            'nextMonth'         => $this->schedule->adjacentMonth($month, 1),
            'isCurrentMonth'    => $month === $this->schedule->currentMonth(),
            'currentWeek'       => $currentWeek,
            'prevWeek'          => $prevWeek,
            'prevWeekNumber'    => $this->schedule->weekNumber($prevWeek),
            'prevWeekRange'     => $this->schedule->weekRangeLabel($prevWeek),
            'activeEmployees'   => count($this->repo->activeEmployees()),
            // Queue
            'pendingEmployees'  => count($pendingEmployees),
            'pendingWeekCount'  => count($pendingGroups),
            'pendingBookings'   => count($pendingRows),
            'pendingHours'      => $pendingMinutes / 60,
            'overdueWeeks'      => $overdueWeeks,
            // Period
            'reportedHours'     => $reportedMinutes / 60,
            'approvedHours'     => $approvedMinutes / 60,
            'adjustedCount'     => $adjustedCount,
            // Previous week
            'notReported'       => $notReported,
        ];
    }
}
