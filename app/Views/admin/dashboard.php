<?php if (!defined('TIMERAPPORT')) { http_response_code(403); exit; }
use App\Core\View;
use App\Services\TimeFormatter;

/** @var array $stats från ApprovalService::dashboard() */
$tr_h = t('common.hours_short');
$tr_hours = static fn(float $h) => View::hours(TimeFormatter::formatHours($h));
$tr_missingCount = count($stats['notReported']);
$tr_pending = (int)$stats['pendingWeekCount'] > 0;
$tr_nav = $stats['weekNav'];
// Vecko- och månadsval bevarar varandra när de inte står på "nu".
$tr_wkParams = $stats['isCurrentMonth'] ? [] : ['month' => $stats['month']];
$tr_moParams = !empty($tr_nav['isCurrent']) ? [] : ['week' => $tr_nav['week']];
?>
<?php if (!empty($notice)): ?><div class="alert alert-notice"><?= View::e($notice) ?></div><?php endif; ?>
<?php if (!empty($warning)): ?><div class="alert alert-warning"><?= View::e($warning) ?></div><?php endif; ?>

<h1 class="hf-page-title"><?= View::e(t('admin.dash_title')) ?></h1>
<p class="hf-page-sub"><?= View::e(t('admin.dash_sub')) ?></p>

<!-- 1. Att åtgärda: det som kräver handling överst, kvittenser underst -->
<section class="hf-section" aria-labelledby="tr-adm-todo">
  <h2 class="hf-heading" id="tr-adm-todo"><?= View::e(t('admin.todo_title')) ?></h2>
  <div class="hf-stack">
    <?php if ($tr_pending): ?>
    <div class="hf-action">
      <div class="hf-action__row">
        <?= View::icon('report', 'hf-icon hf-action__icon') ?>
        <div class="hf-action__text">
          <p class="hf-action__title hf-num"><?= View::e(tp('admin.queue_pending_title', (int)$stats['pendingWeekCount'])) ?></p>
          <p class="hf-action__sub hf-num"><?= View::e(t('admin.queue_pending_sub', [
              'h'    => $tr_hours((float)$stats['pendingHours']),
              'p'    => (int)$stats['pendingBookings'],
              'days' => \App\Services\ApprovalService::QUEUE_WINDOW_DAYS,
          ])) ?></p>
        </div>
        <a class="hf-btn hf-btn--primary hf-action__btn" href="<?= View::e(View::url('admin_reports', ['status' => 'submitted'])) ?>"><?= View::e(t('admin.queue_cta')) ?></a>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($tr_missingCount > 0): ?>
    <!-- Saknade rapporter: expanderas till namnchips (details, utan JS) -->
    <details class="hf-action hf-action--warn">
      <summary class="hf-action__row">
        <?= View::icon('alert', 'hf-icon hf-action__icon') ?>
        <span class="hf-action__text">
          <span class="hf-action__title hf-num"><?= View::e(tp('admin.missing_banner', $tr_missingCount)) ?></span>
          <span class="hf-action__sub hf-num"><?= View::e(t('week.title', ['week' => $stats['prevWeekNumber']])) ?> · <?= View::e($stats['prevWeekRange']) ?></span>
        </span>
        <span class="hf-btn hf-btn--primary hf-action__btn"><?= View::e(tp('admin.show_employees', $tr_missingCount)) ?></span>
      </summary>
      <div class="hf-action__body">
        <ul class="hf-chiplist">
          <?php foreach ($stats['notReported'] as $tr_mid => $tr_name): ?>
          <li><a class="hf-chip" href="<?= View::e(View::url('admin_report', ['machid' => $tr_mid, 'week' => $stats['prevWeek']])) ?>"><?= View::e($tr_name) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </details>
    <?php endif; ?>

    <?php // Äldre väntande rapporter per vecka (äldst först, äldsta öppen).
    foreach ($stats['overdueWeeks'] as $tr_i => $tr_wk): ?>
    <details class="hf-group"<?= $tr_i === 0 ? ' open' : '' ?>>
      <summary class="hf-group__summary">
        <span class="hf-group__head">
          <span class="hf-group__title hf-num"><?= View::e(t('week.title', ['week' => $tr_wk['weekNumber']])) ?> · <?= View::e(tp('admin.overdue_week_count', (int)$tr_wk['reportCount'])) ?></span>
          <span class="hf-group__sub hf-num"><?= View::e($tr_wk['rangeLabel']) ?> · <?= View::e($tr_hours((float)$tr_wk['pendingHours'])) ?> <?= View::e($tr_h) ?></span>
        </span>
        <?php if ($tr_wk['uniformStatus'] !== null): ?>
        <span class="hf-group__st"><?php View::partial('status', ['status' => $tr_wk['uniformStatus']]); ?></span>
        <?php endif; ?>
        <?= View::icon('chev-right', 'hf-icon hf-group__chev') ?>
      </summary>
      <ul class="hf-weeklist hf-weeklist--ingroup">
        <?php foreach ($tr_wk['groups'] as $g): ?>
        <li>
          <a class="hf-weekrow" href="<?= View::e(View::url('admin_report', ['machid' => $g['machid'], 'week' => $g['isoWeek']])) ?>">
            <span class="hf-weekrow__wk"><?= View::e($g['employee_name']) ?></span>
            <span class="hf-weekrow__rng"><?= (int)$g['pendingCount'] ?> <?= View::e(tp('unit.pass', (int)$g['pendingCount'])) ?></span>
            <span class="hf-weekrow__hrs"><?= View::e($tr_hours((float)$g['pending_hours'])) ?> <?= View::e($tr_h) ?></span>
            <?php if ($tr_wk['uniformStatus'] === null): ?>
            <span class="hf-weekrow__st"><?php View::partial('status', ['status' => $g['status']]); ?></span>
            <?php endif; ?>
            <span class="hf-weekrow__chev"><?= View::icon('chev-right') ?></span>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
    </details>
    <?php endforeach; ?>

    <?php if (!$tr_pending): ?>
    <div class="hf-action hf-action--ok">
      <div class="hf-action__row">
        <?= View::icon('approved', 'hf-icon hf-action__icon') ?>
        <p class="hf-action__ok"><?= View::e(t('admin.queue_empty')) ?></p>
      </div>
    </div>
    <?php endif; ?>
    <?php if ($tr_missingCount === 0): ?>
    <div class="hf-action hf-action--ok">
      <div class="hf-action__row">
        <?= View::icon('approved', 'hf-icon hf-action__icon') ?>
        <p class="hf-action__ok"><?= View::e(t('admin.notreported_none')) ?></p>
      </div>
    </div>
    <?php endif; ?>
  </div>
</section>

<!-- 2. Rapporter: snabbfilter till rapportvyn + veckokort -->
<section class="hf-section" aria-labelledby="tr-adm-reports">
  <h2 class="hf-heading" id="tr-adm-reports"><?= View::e(t('admin.reports_section')) ?></h2>
  <div class="hf-stack">
    <form class="hf-panel hf-filtercard" method="get" action="index.php">
      <input type="hidden" name="page" value="admin_reports">
      <div class="hf-field">
        <label for="d-machid"><?= View::e(t('admin.f_employee')) ?></label>
        <select id="d-machid" class="hf-select" name="machid" data-autosubmit>
          <option value=""><?= View::e(t('admin.f_pick_employee')) ?></option>
          <?php foreach ($stats['employees'] as $emp): ?>
          <option value="<?= View::e($emp['machid']) ?>"><?= View::e($emp['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="hf-field">
        <label for="d-status"><?= View::e(t('admin.f_status')) ?></label>
        <select id="d-status" class="hf-select" name="status" data-autosubmit>
          <?php foreach (['all', 'submitted', 'partial', 'draft', 'approved'] as $st): ?>
          <option value="<?= $st ?>"><?= View::e($st === 'all' ? t('admin.f_status_all') : t('status.' . $st)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <noscript><button class="hf-btn hf-btn--secondary" type="submit"><?= View::e(t('admin.f_apply')) ?></button></noscript>
      <a class="hf-filtercard__all" href="<?= View::e(View::url('admin_reports')) ?>"><?= View::e(t('admin.view_all_reports')) ?></a>
    </form>

    <div class="hf-panel hf-weekcard">
      <a class="hf-iconbtn" href="<?= View::e(View::url('admin', ['week' => $tr_nav['prev']] + $tr_wkParams)) ?>" rel="nofollow" aria-label="<?= View::e(t('admin.week_prev')) ?>"><?= View::icon('chev-left') ?></a>
      <div class="hf-weekcard__label">
        <p class="hf-weekcard__title hf-num"><?= View::e(t('week.title', ['week' => $tr_nav['weekNumber']])) ?> · <?= View::e($tr_nav['rangeLabel']) ?></p>
        <?php if (empty($tr_nav['isCurrent'])): ?>
        <a class="hf-period__today" href="<?= View::e(View::url('admin', $tr_wkParams)) ?>"><?= View::e(t('admin.week_current')) ?></a>
        <?php endif; ?>
      </div>
      <a class="hf-iconbtn" href="<?= View::e(View::url('admin', ['week' => $tr_nav['next']] + $tr_wkParams)) ?>" rel="nofollow" aria-label="<?= View::e(t('admin.week_next')) ?>"><?= View::icon('chev-right') ?></a>
      <a class="hf-btn hf-btn--secondary hf-weekcard__open" href="<?= View::e(View::url('admin_reports', ['week' => $tr_nav['week']])) ?>"><?= View::e(t('admin.open_week_review')) ?></a>
    </div>
  </div>
</section>

<!-- 3. Månadens siffror: kompakt statistik efter åtgärderna -->
<section class="hf-section" aria-labelledby="tr-adm-period">
  <h2 class="hf-heading" id="tr-adm-period"><?= View::e(t('admin.period_title')) ?></h2>
  <div class="hf-panel">
    <div class="hf-period">
      <a class="hf-iconbtn" href="<?= View::e(View::url('admin', ['month' => $stats['prevMonth']] + $tr_moParams)) ?>" aria-label="<?= View::e(t('hist.month_prev')) ?>"><?= View::icon('chev-left') ?></a>
      <div class="hf-period__label">
        <p class="hf-period__title"><?= View::e($stats['monthLabel']) ?></p>
        <?php if (!$stats['isCurrentMonth']): ?>
        <a class="hf-period__today" href="<?= View::e(View::url('admin', $tr_moParams)) ?>"><?= View::e(t('hist.month_current')) ?></a>
        <?php endif; ?>
      </div>
      <a class="hf-iconbtn" href="<?= View::e(View::url('admin', ['month' => $stats['nextMonth']] + $tr_moParams)) ?>" aria-label="<?= View::e(t('hist.month_next')) ?>"><?= View::icon('chev-right') ?></a>
    </div>
    <div class="hf-statgrid">
      <div class="hf-statcard">
        <p class="hf-statcard__value hf-num"><?= View::e($tr_hours((float)$stats['reportedHours'])) ?> <?= View::e($tr_h) ?></p>
        <p class="hf-statcard__label"><?= View::e(t('admin.stat_reported_short')) ?></p>
      </div>
      <div class="hf-statcard">
        <p class="hf-statcard__value hf-num"><?= View::e($tr_hours((float)$stats['approvedHours'])) ?> <?= View::e($tr_h) ?></p>
        <p class="hf-statcard__label"><?= View::e(t('admin.stat_approved_short')) ?></p>
      </div>
      <div class="hf-statcard">
        <p class="hf-statcard__value hf-num"><?= (int)$stats['adjustedCount'] ?></p>
        <p class="hf-statcard__label"><?= View::e(t('admin.stat_adjusted_short')) ?></p>
      </div>
      <div class="hf-statcard">
        <p class="hf-statcard__value hf-num"><?= (int)$stats['activeEmployees'] ?></p>
        <p class="hf-statcard__label"><?= View::e(t('admin.stat_active')) ?></p>
      </div>
    </div>
  </div>
</section>
