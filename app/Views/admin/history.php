<?php if (!defined('TIMERAPPORT')) { http_response_code(403); exit; }
use App\Core\View;
use App\Services\TimeFormatter;

/** @var array $overview från ApprovalService::buildOverview() (status=approved forcerat) */
$tr_h = t('common.hours_short');
$tr_hours = static fn(float $h) => View::hours(TimeFormatter::formatHours($h));
$tr_diff = static function (float $d) use ($tr_hours): string {
    if (abs($d) < 0.05) { return '0'; }
    return ($d > 0 ? '+' : '−') . $tr_hours(abs($d));
};
$f = $overview['filters'];
?>
<?php if (!empty($notice)): ?><div class="alert alert-notice"><?= View::e($notice) ?></div><?php endif; ?>
<?php if (!empty($warning)): ?><div class="alert alert-warning"><?= View::e($warning) ?></div><?php endif; ?>

<h1 class="hf-page-title"><?= View::e(t('admin.history_title')) ?></h1>
<p class="hf-page-sub"><?= View::e(t('admin.history_sub')) ?> <?= View::e(t('admin.range_showing', ['range' => $overview['rangeText']])) ?></p>

<section class="hf-section">
  <div class="hf-panel">
    <form method="get" action="index.php">
      <input type="hidden" name="page" value="admin_history">
      <div class="hf-filtergrid">
        <div class="hf-field">
          <label for="h-machid"><?= View::e(t('admin.f_employee')) ?></label>
          <select id="h-machid" class="hf-select" name="machid">
            <option value=""><?= View::e(t('admin.f_all')) ?></option>
            <?php foreach ($overview['employees'] as $emp): ?>
            <option value="<?= View::e($emp['machid']) ?>"<?= $f['machid'] === $emp['machid'] ? ' selected' : '' ?>><?= View::e($emp['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="hf-field">
          <label for="h-week"><?= View::e(t('admin.f_week')) ?></label>
          <input id="h-week" class="hf-input" type="text" name="week" value="<?= View::e((string)$f['week']) ?>" placeholder="2026-W49" pattern="\d{4}-W\d{2}">
        </div>
        <div class="hf-field">
          <label for="h-from"><?= View::e(t('admin.f_from')) ?></label>
          <input id="h-from" class="hf-input" type="date" name="from" value="<?= View::e($f['from']) ?>">
        </div>
        <div class="hf-field">
          <label for="h-to"><?= View::e(t('admin.f_to')) ?></label>
          <input id="h-to" class="hf-input" type="date" name="to" value="<?= View::e($f['to']) ?>">
        </div>
      </div>
      <div class="hf-filteractions">
        <button class="hf-btn hf-btn--secondary" type="submit"><?= View::e(t('admin.f_apply')) ?></button>
        <a class="hf-btn hf-btn--text" href="<?= View::e(View::url('admin_history')) ?>"><?= View::e(t('admin.f_reset')) ?></a>
      </div>
    </form>
  </div>
</section>

<section class="hf-section hf-section--major">
  <div class="hf-section-head">
    <h2 class="hf-section-title"><?= View::e(tp('admin.groups_count', count($overview['groups']))) ?></h2>
  </div>
  <?php if ($overview['groups'] === []): ?>
  <div class="hf-empty"><?= View::e(t('admin.history_empty')) ?></div>
  <?php else: ?>
  <div class="hf-admintable-wrap">
    <table class="hf-table hf-admintable">
      <thead>
        <tr>
          <th><?= View::e(t('admin.h_employee')) ?></th>
          <th><?= View::e(t('admin.h_week')) ?></th>
          <th class="hf-num"><?= View::e(t('admin.h_jobs')) ?></th>
          <th class="hf-num"><?= View::e(t('admin.h_booked')) ?></th>
          <th class="hf-num"><?= View::e(t('admin.h_reported')) ?></th>
          <th class="hf-num"><?= View::e(t('admin.h_diff')) ?></th>
          <th><?= View::e(t('admin.h_status')) ?></th>
          <th><span class="hf-visually-hidden"><?= View::e(t('report.action_col')) ?></span></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($overview['groups'] as $g): ?>
        <tr>
          <td><?= View::e($g['employee_name']) ?></td>
          <td><span class="hf-num"><?= View::e($g['isoWeek']) ?></span><br><small class="hf-tablesub"><?= View::e($g['rangeLabel']) ?></small></td>
          <td class="hf-num"><?= (int)$g['jobCount'] ?></td>
          <td class="hf-num"><?= View::e($tr_hours((float)$g['booked_hours'])) ?></td>
          <td class="hf-num"><?= View::e($tr_hours((float)$g['reported_hours'])) ?></td>
          <td class="hf-num <?= abs($g['diff_hours']) < 0.05 ? '' : ((float)$g['diff_hours'] > 0 ? 'hf-diffpos' : 'hf-diffneg') ?>"><?= View::e($tr_diff((float)$g['diff_hours'])) ?></td>
          <td><?php View::partial('status', ['status' => $g['status']]); ?></td>
          <td><a class="hf-btn hf-btn--text" href="<?= View::e(View::url('admin_report', ['machid' => $g['machid'], 'week' => $g['isoWeek']])) ?>"><?= View::e(t('admin.open')) ?></a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>
