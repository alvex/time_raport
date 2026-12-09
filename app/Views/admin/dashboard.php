<?php if (!defined('TIMERAPPORT')) { http_response_code(403); exit; }
use App\Core\View;
use App\Services\TimeFormatter;

/** @var array $stats från ApprovalService::dashboard() */
$tr_h = t('common.hours_short');
$tr_hours = static fn(float $h) => View::hours(TimeFormatter::formatHours($h));
?>
<?php if (!empty($notice)): ?><div class="alert alert-notice"><?= View::e($notice) ?></div><?php endif; ?>
<?php if (!empty($warning)): ?><div class="alert alert-warning"><?= View::e($warning) ?></div><?php endif; ?>

<h1 class="hf-page-title"><?= View::e(t('admin.dash_title')) ?></h1>
<p class="hf-page-sub"><?= View::e(t('admin.dash_sub')) ?></p>

<?php // Bläddra vecka för vecka: länkarna öppnar rapportvyn för vald vecka.
View::partial('week_nav', ['nav' => $stats['weekNav'], 'page' => 'admin_reports', 'params' => []]); ?>

<!-- Kö: allt som väntar på godkännande, oavsett ålder -->
<section class="hf-section" aria-labelledby="tr-adm-queue">
  <div class="hf-section-head">
    <h2 class="hf-section-title" id="tr-adm-queue"><?= View::e(t('admin.queue_title')) ?></h2>
    <a class="hf-btn hf-btn--text" href="<?= View::e(View::url('admin_reports', ['status' => 'submitted'])) ?>"><?= View::e(t('admin.goto_reports')) ?></a>
  </div>
  <p class="hf-section-note" style="margin:0 0 var(--space-3)"><?= View::e(t('admin.queue_window_note', ['days' => \App\Services\ApprovalService::QUEUE_WINDOW_DAYS])) ?>
    <?= View::e(t('admin.queue_active_note')) ?>
    <a href="<?= View::e(View::url('admin_reports_all')) ?>"><?= View::e(t('admin.reports_all_link')) ?></a></p>
  <div class="hf-statgrid">
    <div class="hf-statcard">
      <p class="hf-statcard__value hf-num"><?= (int)$stats['pendingEmployees'] ?></p>
      <p class="hf-statcard__label"><?= View::e(t('admin.stat_pending_employees')) ?></p>
    </div>
    <div class="hf-statcard">
      <p class="hf-statcard__value hf-num"><?= (int)$stats['pendingWeekCount'] ?></p>
      <p class="hf-statcard__label"><?= View::e(t('admin.stat_pending_weeks')) ?></p>
    </div>
    <div class="hf-statcard">
      <p class="hf-statcard__value hf-num"><?= (int)$stats['pendingBookings'] ?></p>
      <p class="hf-statcard__label"><?= View::e(t('admin.stat_pending_bookings')) ?></p>
    </div>
    <div class="hf-statcard hf-statcard--accent">
      <p class="hf-statcard__value hf-num"><?= View::e($tr_hours((float)$stats['pendingHours'])) ?> <?= View::e($tr_h) ?></p>
      <p class="hf-statcard__label"><?= View::e(t('admin.stat_pending_hours')) ?></p>
    </div>
  </div>
</section>

<!-- Förra veckan: anställda som ännu inte rapporterat -->
<section class="hf-section" aria-labelledby="tr-adm-notrep">
  <div class="hf-section-head">
    <h2 class="hf-section-title" id="tr-adm-notrep"><?= View::e(t('admin.notreported_title', ['week' => $stats['prevWeek']])) ?></h2>
  </div>
  <?php if ($stats['notReported'] === []): ?>
  <div class="hf-empty"><?= View::e(t('admin.notreported_none')) ?></div>
  <?php else: ?>
  <div class="hf-panel">
    <p class="hf-statcard__label" style="margin:0"><?= View::e(tp('admin.notreported_count', count($stats['notReported']))) ?></p>
    <ul class="hf-chiplist">
      <?php foreach ($stats['notReported'] as $tr_mid => $tr_name): ?>
      <li><a class="hf-chip" href="<?= View::e(View::url('admin_report', ['machid' => $tr_mid, 'week' => $stats['prevWeek']])) ?>"><?= View::e($tr_name) ?></a></li>
      <?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>
</section>

<!-- Månadens siffror -->
<section class="hf-section" aria-labelledby="tr-adm-period">
  <div class="hf-section-head">
    <h2 class="hf-section-title" id="tr-adm-period"><?= View::e(t('admin.period_title')) ?></h2>
  </div>
  <div class="hf-panel">
    <div class="hf-period">
      <a class="hf-iconbtn" href="<?= View::e(View::url('admin', ['month' => $stats['prevMonth']])) ?>" aria-label="<?= View::e(t('hist.month_prev')) ?>"><?= View::icon('chev-left') ?></a>
      <div class="hf-period__label">
        <p class="hf-period__title"><?= View::e($stats['monthLabel']) ?></p>
        <?php if (!$stats['isCurrentMonth']): ?>
        <a class="hf-period__today" href="<?= View::e(View::url('admin')) ?>"><?= View::e(t('hist.month_current')) ?></a>
        <?php endif; ?>
      </div>
      <a class="hf-iconbtn" href="<?= View::e(View::url('admin', ['month' => $stats['nextMonth']])) ?>" aria-label="<?= View::e(t('hist.month_next')) ?>"><?= View::icon('chev-right') ?></a>
    </div>
    <div class="hf-statgrid">
      <div class="hf-statcard">
        <p class="hf-statcard__value hf-num"><?= View::e($tr_hours((float)$stats['reportedHours'])) ?> <?= View::e($tr_h) ?></p>
        <p class="hf-statcard__label"><?= View::e(t('admin.stat_reported_hours')) ?></p>
      </div>
      <div class="hf-statcard">
        <p class="hf-statcard__value hf-num"><?= View::e($tr_hours((float)$stats['approvedHours'])) ?> <?= View::e($tr_h) ?></p>
        <p class="hf-statcard__label"><?= View::e(t('admin.stat_approved_hours')) ?></p>
      </div>
      <div class="hf-statcard">
        <p class="hf-statcard__value hf-num"><?= (int)$stats['adjustedCount'] ?></p>
        <p class="hf-statcard__label"><?= View::e(t('admin.stat_adjusted')) ?></p>
      </div>
      <div class="hf-statcard">
        <p class="hf-statcard__value hf-num"><?= (int)$stats['activeEmployees'] ?></p>
        <p class="hf-statcard__label"><?= View::e(t('admin.stat_active')) ?></p>
      </div>
    </div>
    <p class="hf-section-note"><?= View::e(t('admin.period_note')) ?></p>
  </div>
</section>

<!-- Äldre veckor som fortfarande väntar -->
<section class="hf-section hf-section--major" aria-labelledby="tr-adm-overdue">
  <div class="hf-section-head">
    <h2 class="hf-section-title" id="tr-adm-overdue"><?= View::e(t('admin.overdue_title')) ?></h2>
  </div>
  <?php if ($stats['overdueGroups'] === []): ?>
  <div class="hf-empty"><?= View::e(t('admin.overdue_none')) ?></div>
  <?php else: ?>
  <ul class="hf-weeklist">
    <?php foreach (array_slice($stats['overdueGroups'], 0, 15) as $g): ?>
    <li>
      <a class="hf-weekrow" href="<?= View::e(View::url('admin_report', ['machid' => $g['machid'], 'week' => $g['isoWeek']])) ?>">
        <span class="hf-weekrow__wk"><?= View::e($g['employee_name']) ?></span>
        <span class="hf-weekrow__rng"><?= View::e(t('week.title', ['week' => $g['weekNumber']])) ?> · <?= View::e($g['rangeLabel']) ?> · <?= (int)$g['pendingCount'] ?> <?= View::e(tp('unit.pass', $g['pendingCount'])) ?></span>
        <span class="hf-weekrow__hrs"><?= View::e($tr_hours((float)$g['reported_hours'])) ?> <?= View::e($tr_h) ?></span>
        <span class="hf-weekrow__st"><?php View::partial('status', ['status' => $g['status']]); ?></span>
        <span class="hf-weekrow__chev"><?= View::icon('chev-right') ?></span>
      </a>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php if (count($stats['overdueGroups']) > 15): ?>
  <p class="hf-section-note" style="margin-top:var(--space-2)">
    <a href="<?= View::e(View::url('admin_reports', ['status' => 'submitted', 'from' => date('Y-m-d', strtotime('-1 year')), 'to' => date('Y-m-d')])) ?>">
      <?= View::e(t('admin.overdue_more', ['n' => count($stats['overdueGroups']) - 15])) ?>
    </a>
  </p>
  <?php endif; ?>
  <?php endif; ?>
</section>
