<?php
namespace App\Controllers\Admin;

if (!defined('TIMERAPPORT')) { http_response_code(403); exit; }

use App\Core\Auth;
use App\Core\Session;
use App\Core\View;
use App\Services\ApprovalService;

/**
 * Admin approval of time reports. All routes are gated to administrators
 * in index.php ('admin'); every POST passes the central CSRF check.
 * The writes themselves live in ApprovalService/ApprovalRepository —
 * conditional UPDATEs plus staleness fingerprints, never trust in what
 * the form claims about current state.
 */
final class ApprovalController
{
    /**
     * Overview: employee-week groups with search/filter/sort.
     * Default admin view — ONLY active employees (server-side filter
     * in ApprovalRepository).
     */
    public function reports(): void
    {
        $service = new ApprovalService();
        View::render('admin/reports', [
            // employeeWindowDefault: vald anställd utan uttrycklig period
            // visar första dagen i föregående månad t.o.m. idag.
            'overview' => $service->buildOverview($_GET, ['employeeWindowDefault' => true]),
            'showAll'  => false,
            'notice'   => Session::getFlash('notice'),
            'warning'  => Session::getFlash('warning'),
        ]);
    }

    /**
     * "Alla inskickade tidrapporter": the whole approval queue including
     * INACTIVE employees (marked in the view), same filters/sorting/
     * approval actions, rendered through the same view — no duplicated
     * markup or logic. Without an explicit period it lists every
     * waiting week regardless of age.
     */
    public function reportsAll(): void
    {
        $service = new ApprovalService();
        View::render('admin/reports', [
            'overview' => $service->buildOverview($_GET, [
                'includeInactive' => true,
                'queueDefault'    => true,
            ]),
            'showAll'  => true,
            'notice'   => Session::getFlash('notice'),
            'warning'  => Session::getFlash('warning'),
        ]);
    }

    /** Detail: one employee's week, row by row. */
    public function reportDetails(): void
    {
        $service = new ApprovalService();
        $machid = isset($_GET['machid']) && is_string($_GET['machid']) ? $_GET['machid'] : '';
        $isoWeek = isset($_GET['week']) && is_string($_GET['week']) ? $_GET['week'] : '';

        $detail = $machid !== '' ? $service->weekDetail($machid, $isoWeek) : null;
        if ($detail === null) {
            http_response_code(404);
            View::render('error', [
                'title'   => t('admin.report_notfound_title'),
                'message' => t('admin.report_notfound_msg'),
            ]);
            return;
        }

        View::render('admin/report_details', [
            'detail'  => $detail,
            'notice'  => Session::getFlash('notice'),
            'warning' => Session::getFlash('warning'),
        ]);
    }

    /**
     * Historical (approved) reports, grouped per employee-week.
     * Includes inactive employees — history covers people who have
     * since left (behavior unchanged from before the active filter).
     */
    public function history(): void
    {
        $service = new ApprovalService();
        $q = $_GET;
        $q['status'] = 'approved';          // forced server-side
        View::render('admin/history', [
            'overview' => $service->buildOverview($q, ['includeInactive' => true]),
            'notice'   => Session::getFlash('notice'),
            'warning'  => Session::getFlash('warning'),
        ]);
    }

    /**
     * POST endpoint for all approvals. mode decides the shape:
     *   single — one booking:      resid, machid, week, fp
     *   week   — one whole report: machid, week, fp (group fingerprint)
     *   bulk   — several reports:  groups[] = "machid|isoWeek|fingerprint"
     * Outcome lands as a flash message; the redirect goes back to where
     * the admin acted. Double POSTs are harmless: the conditional UPDATE
     * matches 0 rows and reports a conflict instead of re-approving.
     */
    public function approve(): void
    {
        $service = new ApprovalService();
        $adminId = Auth::adminId();
        $mode = isset($_POST['mode']) && is_string($_POST['mode']) ? $_POST['mode'] : '';
        $machid = isset($_POST['machid']) && is_string($_POST['machid']) ? $_POST['machid'] : '';
        $week = isset($_POST['week']) && is_string($_POST['week']) ? $_POST['week'] : '';
        $fp = isset($_POST['fp']) && is_string($_POST['fp']) ? $_POST['fp'] : '';

        if ($mode === 'single' && $machid !== '' && isset($_POST['resid']) && is_string($_POST['resid'])) {
            $res = $service->approveBookings([$_POST['resid'] => $fp], $machid, $adminId, 'single');
            $outcome = $res['results'][$_POST['resid']] ?? 'conflict';
            if ($outcome === 'approved') {
                Session::flash('notice', t('admin.approved_one'));
            } else {
                Session::flash('warning', t('admin.refused_' . $outcome));
            }
            $this->backToDetails($machid, $week);
            return;
        }

        if ($mode === 'week' && $machid !== '' && $week !== '') {
            $res = $service->approveWeek($machid, $week, $fp, $adminId);
            $this->flashWeekOutcome($res);
            $this->backToDetails($machid, $week);
            return;
        }

        // Tillbaka till vyn adminen agerade i (endast kända sidnycklar).
        $backPage = (isset($_POST['src']) && $_POST['src'] === 'all') ? 'admin_reports_all' : 'admin_reports';

        if ($mode === 'bulk' && isset($_POST['groups']) && is_array($_POST['groups'])) {
            $approved = 0;
            $refused = 0;
            // Cap: a form cannot trigger unbounded write loops.
            $groups = array_slice($_POST['groups'], 0, 200);
            foreach ($groups as $packed) {
                if (!is_string($packed)) {
                    continue;
                }
                $parts = explode('|', $packed);
                if (count($parts) !== 3) {
                    $refused++;
                    continue;
                }
                [$gMachid, $gWeek, $gFp] = $parts;
                $res = $service->approveWeek($gMachid, $gWeek, $gFp, $adminId);
                if ($res['status'] === 'approved') {
                    $approved += $res['approved'];
                } else {
                    $refused++;
                }
            }
            if ($approved > 0 && $refused === 0) {
                Session::flash('notice', t('admin.approved_many', ['n' => $approved]));
            } elseif ($approved > 0) {
                Session::flash('warning', t('admin.approved_partial', ['n' => $approved, 'refused' => $refused]));
            } else {
                Session::flash('warning', t('admin.refused_bulk'));
            }
            header('Location: ' . View::url($backPage));
            return;
        }

        Session::flash('warning', t('admin.refused_invalid'));
        header('Location: ' . View::url($backPage));
    }

    private function flashWeekOutcome(array $res): void
    {
        if ($res['status'] === 'approved') {
            Session::flash('notice', t('admin.approved_many', ['n' => $res['approved']]));
        } elseif ($res['status'] === 'nothing_pending') {
            Session::flash('warning', t('admin.refused_nothing_pending'));
        } else {
            Session::flash('warning', t('admin.refused_changed'));
        }
    }

    private function backToDetails(string $machid, string $week): void
    {
        if ($machid !== '' && $week !== '') {
            header('Location: ' . View::url('admin_report', ['machid' => $machid, 'week' => $week]));
        } else {
            header('Location: ' . View::url('admin_reports'));
        }
    }
}
