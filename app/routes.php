<?php
if (!defined('TIMERAPPORT')) { http_response_code(403); exit; }

use App\Controllers\Admin\ApprovalController;
use App\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\LangController;
use App\Controllers\ReportController;
use App\Controllers\ScheduleController;

/**
 * Route whitelist: page => [controller, method, requiresAuth, postOnly]
 *
 * requiresAuth: false   = public
 *               true    = authenticated EMPLOYEE (session resource_id)
 *               'admin' = authenticated ADMINISTRATOR (session admin_id,
 *                         set from cal_login.is_admin at login) — the
 *                         gate is enforced centrally in index.php for
 *                         every admin route and endpoint, GET and POST.
 *               'any'   = any authenticated account (employee or admin)
 */
return [
    'login'          => [AuthController::class,      'showLogin',      false, false],
    'set_lang'       => [LangController::class,      'set',            false, true],
    'do_login'       => [AuthController::class,      'doLogin',        false, true],
    'logout'         => [AuthController::class,      'logout',         'any', true],
    'dashboard'      => [DashboardController::class, 'index',          true,  false],
    'week'           => [ScheduleController::class,  'week',           true,  false],
    'job'            => [ScheduleController::class,  'job',            true,  false],
    'job_update'     => [ScheduleController::class,  'jobUpdateTimes', true,  true],
    'report_preview' => [ReportController::class,    'preview',        true,  false],
    'report_submit'  => [ReportController::class,    'submit',         true,  true],
    'history'        => [ReportController::class,    'history',        true,  false],

    // Adminmodul — godkännande av tidrapporter
    'admin'              => [AdminDashboardController::class, 'index',   'admin', false],
    'admin_reports'      => [ApprovalController::class, 'reports',       'admin', false],
    'admin_reports_all'  => [ApprovalController::class, 'reportsAll',    'admin', false],
    'admin_report'       => [ApprovalController::class, 'reportDetails', 'admin', false],
    'admin_approve'      => [ApprovalController::class, 'approve',       'admin', true],
    'admin_history'      => [ApprovalController::class, 'history',       'admin', false],
];
