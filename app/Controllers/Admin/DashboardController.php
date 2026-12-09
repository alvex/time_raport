<?php
namespace App\Controllers\Admin;

if (!defined('TIMERAPPORT')) { http_response_code(403); exit; }

use App\Core\Session;
use App\Core\View;
use App\Services\ApprovalService;

/**
 * Admin dashboard: live counters computed from the shared database.
 * Route-gated to administrators in index.php ('admin').
 */
final class DashboardController
{
    public function index(): void
    {
        $service = new ApprovalService();
        $month = isset($_GET['month']) && is_string($_GET['month']) ? $_GET['month'] : null;
        $week = isset($_GET['week']) && is_string($_GET['week']) ? $_GET['week'] : null;

        View::render('admin/dashboard', [
            'stats'   => $service->dashboard($month, $week),
            'notice'  => Session::getFlash('notice'),
            'warning' => Session::getFlash('warning'),
        ]);
    }
}
