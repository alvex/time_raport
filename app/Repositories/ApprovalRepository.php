<?php
namespace App\Repositories;

if (!defined('TIMERAPPORT')) { http_response_code(403); exit; }

use App\Core\Database;

/**
 * Admin reads + THE ONE admin write against cal_reservations.
 *
 * Write parity (verified against legacy scheduledev):
 *   admin.php?tool=approval -> reserve.php?fn=approve ->
 *   Reservation::approve_res() -> ResDB::approve_res()
 *   (lib/db/ResDB.class.php:492-510):
 *       UPDATE cal_reservations SET is_pending = 2 WHERE resid = ?
 *   Approval touches ONLY is_pending — not modified, not the times.
 *
 * This app hardens the same mutation with two extra conditions:
 *   AND machid = ?       (the row must belong to the employee the admin
 *                         is approving — a manipulated resid from another
 *                         employee's report matches 0 rows)
 *   AND is_pending = 1   (ONLY submitted rows are approvable; drafts (0)
 *                         and already-approved rows (2) match 0 rows)
 * cal_reservations is MyISAM: no transactions, no FOR UPDATE. Atomicity
 * comes from the single conditional UPDATE (table lock per statement) —
 * rowCount() tells whether THIS request performed the 1 -> 2 flip.
 * Legacy's mod_recur variant (OR parentid = ?) is deliberately NOT
 * replicated: approval here is always per explicitly listed booking.
 */
final class ApprovalRepository
{
    /**
     * Base SELECT for admin views: booking + employee (resource) +
     * employee login (display timezone) + owning customer.
     * el (employee login) is LEFT JOINed defensively — every employee
     * follows the memberid == machid convention, but a missing login row
     * must not hide the booking from the admin.
     */
    private const SELECT_ADMIN = "
        SELECT res.resid, res.machid, res.scheduleid, res.start_date, res.end_date,
               res.starttime, res.endtime, res.created, res.modified, res.parentid,
               res.is_pending, res.summary, res.old_hours,
               rs.name AS resource_name, rs.status AS resource_status,
               el.timezone AS employee_tz,
               lg.memberid AS customer_id, lg.fname, lg.lname, lg.address, lg.city,
               lg.`keys` AS customer_keys
        FROM cal_reservations res
        INNER JOIN cal_resources rs ON rs.machid = res.machid
        LEFT JOIN cal_login el ON el.memberid = res.machid AND el.`keys` = 2
        INNER JOIN cal_reservation_users ru ON ru.resid = res.resid AND ru.owner = 1
        INNER JOIN cal_login lg ON lg.memberid = ru.memberid";

    /**
     * All bookings in [startTs, endTs] (same start_date/end_date bounds as
     * the canonical week query), across ALL employees, optionally limited
     * to one machid. Used by the admin overview/detail views.
     *
     * $activeOnly = true limits to ACTIVE employees (cal_resources.status
     * = 'a') — the admin default views. The detail/approval path passes
     * false (via the machid variant) so an inactive employee's already
     * submitted weeks can still be reviewed and approved.
     */
    public function findAllBetween(int $startTs, int $endTs, ?string $machid = null, bool $activeOnly = false): array
    {
        $sql = self::SELECT_ADMIN . "
            WHERE res.start_date >= ? AND res.end_date <= ?
              AND res.is_blackout <> 1";
        $params = [$startTs, $endTs];
        if ($machid !== null) {
            $sql .= " AND res.machid = ?";
            $params[] = $machid;
        }
        if ($activeOnly) {
            $sql .= " AND rs.status = 'a'";
        }
        $sql .= " ORDER BY rs.name, res.start_date, res.starttime";
        $stmt = Database::get()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * The approval queue: every submitted booking (is_pending = 1),
     * regardless of age. Powers the dashboard counters, the "older weeks
     * still waiting" list and the "all submitted reports" view.
     * (~1 500 rows in dev data — fine to bucket per ISO week in PHP,
     * where the week math lives.)
     *
     * $activeOnly = true (dashboard default) counts only active
     * employees; false includes inactive ones (status 'u').
     *
     * $minStartTs limits to bookings whose start_date (midnight-ts,
     * Europe/Stockholm via bootstrap) is on/after the given timestamp —
     * the dashboard's rolling 30-day window. null = no date limit
     * ("Alla inskickade tidrapporter").
     */
    public function findAllPending(bool $activeOnly = true, ?int $minStartTs = null): array
    {
        $sql = self::SELECT_ADMIN . "
            WHERE res.is_pending = 1
              AND res.is_blackout <> 1"
            . ($activeOnly ? " AND rs.status = 'a'" : '');
        $params = [];
        if ($minStartTs !== null) {
            $sql .= " AND res.start_date >= ?";
            $params[] = $minStartTs;
        }
        $sql .= "
            ORDER BY res.start_date, rs.name, res.starttime";
        $stmt = Database::get()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Current state of specific bookings (staleness re-check before an
     * approval is executed). No customer JOIN — only the columns the
     * fingerprint and the guard conditions need.
     */
    public function findStatesByIds(array $resids): array
    {
        if ($resids === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($resids), '?'));
        $sql = "SELECT resid, machid, starttime, endtime, old_hours, modified, is_pending
                FROM cal_reservations
                WHERE resid IN ($in) AND is_blackout <> 1";
        $stmt = Database::get()->prepare($sql);
        $stmt->execute(array_values($resids));
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $rows[(string)$r['resid']] = $r;
        }
        return $rows;
    }

    /**
     * THE approval write — see the class docblock for the verified legacy
     * parity and the hardening conditions. Returns the number of rows
     * that actually flipped 1 -> 2 (0 or 1); 0 means the row was already
     * approved, still a draft, belongs to another employee, or vanished —
     * the caller treats that as a conflict, never retries blindly.
     */
    public function approveOne(string $resid, string $machid): int
    {
        $sql = "UPDATE cal_reservations
                SET is_pending = 2
                WHERE resid = ? AND machid = ? AND is_pending = 1";
        $stmt = Database::get()->prepare($sql);
        $stmt->execute([$resid, $machid]);
        return $stmt->rowCount();
    }

    /** Active employees (machid + name), for filters and dashboard counts. */
    public function activeEmployees(): array
    {
        return $this->employees(true);
    }

    /**
     * Employees for filter selects: active only (default) or all, with
     * status so inactive ones can be marked in the UI.
     */
    public function employees(bool $activeOnly = true): array
    {
        $sql = "SELECT machid, name, status FROM cal_resources"
            . ($activeOnly ? " WHERE status = 'a'" : '')
            . " ORDER BY name";
        $stmt = Database::get()->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
