<?php if (!defined('TIMERAPPORT')) { http_response_code(403); exit; }
use App\Core\Csrf;
use App\Core\View;
use App\Services\TimeFormatter;

/** @var array $overview från ApprovalService::buildOverview() */
$tr_h = t('common.hours_short');
$tr_hours = static fn(float $h) => View::hours(TimeFormatter::formatHours($h));
$tr_diff = static function (float $d) use ($tr_hours): string {
    if (abs($d) < 0.05) { return '0'; }
    return ($d > 0 ? '+' : '−') . $tr_hours(abs($d));
};
$f = $overview['filters'];
$tr_selectable = array_filter($overview['groups'], static fn($g) => $g['pendingCount'] > 0);
// Samma vy driver båda sidorna: admin_reports (endast aktiva anställda)
// och admin_reports_all (aktiva + inaktiva, hela kön som standard).
$showAll = !empty($showAll);
$tr_page = $showAll ? 'admin_reports_all' : 'admin_reports';
$tot = $overview['totals'];
?>
<?php if (!empty($notice)): ?><div class="alert alert-notice"><?= View::e($notice) ?></div><?php endif; ?>
<?php if (!empty($warning)): ?><div class="alert alert-warning"><?= View::e($warning) ?></div><?php endif; ?>

<?php if ($showAll): ?>
<p><a class="hf-btn hf-btn--text" style="padding-left:0" href="<?= View::e(View::url('admin')) ?>">‹ <?= View::e(t('admin.back_dashboard')) ?></a></p>
<?php endif; ?>

<h1 class="hf-page-title"><?= View::e(t($showAll ? 'admin.reports_all_title' : 'admin.reports_title')) ?></h1>
<p class="hf-page-sub">
  <?= View::e($showAll ? t('admin.reports_all_sub') : t('admin.active_note')) ?>
  <?= !empty($overview['queueMode']) ? View::e(t('admin.range_queue')) : View::e(t('admin.range_showing', ['range' => $overview['rangeText']])) ?>
  <?php if (!empty($overview['employeeDefault'])): ?><?= View::e(t('admin.range_default_note')) ?><?php endif; ?>
</p>
<p class="hf-page-sub hf-num">
  <?= View::e(t('admin.totals_pending', [
      'n' => $tot['pendingGroups'],
      'p' => $tot['pendingBookings'],
      'h' => View::hours(TimeFormatter::formatHours((float)$tot['pendingHours'])),
  ])) ?>
  · <a href="<?= View::e(View::url($showAll ? 'admin_reports' : 'admin_reports_all')) ?>"><?= View::e(t($showAll ? 'admin.only_active_link' : 'admin.reports_all_link')) ?></a>
</p>

<?php if (!empty($overview['weekNav'])):
    // Bläddra vidare vecka för vecka; övriga aktiva filter bevaras.
    $tr_navParams = [];
    if (!empty($f['machid'])) { $tr_navParams['machid'] = $f['machid']; }
    if ($f['status'] !== 'all') { $tr_navParams['status'] = $f['status']; }
    if (!empty($f['dev'])) { $tr_navParams['dev'] = '1'; }
    if ($f['q'] !== '') { $tr_navParams['q'] = $f['q']; }
    if ($f['sort'] !== 'week') { $tr_navParams['sort'] = $f['sort']; }
    if ($f['dir'] !== 'desc') { $tr_navParams['dir'] = $f['dir']; }
    View::partial('week_nav', ['nav' => $overview['weekNav'], 'page' => $tr_page, 'params' => $tr_navParams]);
endif; ?>

<section class="hf-section" aria-label="<?= View::e(t('admin.f_toggle')) ?>">
  <form method="get" action="index.php">
    <input type="hidden" name="page" value="<?= View::e($tr_page) ?>">
    <!-- Snabbfilter: anställd + status, sida vid sida på dator och under
         varandra på mobil. Byte skickar formuläret direkt (app.js);
         utan JavaScript finns knappen i noscript-blocket. -->
    <div class="hf-quickfilter">
      <div class="hf-field">
        <label for="f-machid"><?= View::e(t('admin.f_pick_employee')) ?></label>
        <select id="f-machid" class="hf-select" name="machid" data-autosubmit>
          <option value=""><?= View::e(t('admin.f_all_employees')) ?></option>
          <?php foreach ($overview['employees'] as $emp): ?>
          <option value="<?= View::e($emp['machid']) ?>"<?= $f['machid'] === $emp['machid'] ? ' selected' : '' ?>><?= View::e($emp['name'] . (!empty($emp['inactive']) ? ' (' . t('admin.inactive') . ')' : '')) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="hf-field">
        <label for="f-status"><?= View::e(t('admin.f_status')) ?></label>
        <select id="f-status" class="hf-select" name="status" data-autosubmit>
          <?php foreach (['all', 'submitted', 'partial', 'draft', 'approved'] as $st): ?>
          <option value="<?= $st ?>"<?= $f['status'] === $st ? ' selected' : '' ?>><?= View::e($st === 'all' ? t('admin.f_status_all') : t('status.' . $st)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <noscript><button class="hf-btn hf-btn--secondary" type="submit"><?= View::e(t('admin.f_apply')) ?></button></noscript>
    </div>
    <?php if (empty($f['machid'])): ?>
    <p class="hf-section-note" style="margin:var(--space-2) 0 0"><?= View::e(t('admin.pick_employee_note')) ?></p>
    <?php endif; ?>

    <details class="hf-details hf-panel" style="margin-top:var(--space-3)" <?= ($f['week'] || $f['from'] || $f['to'] || $f['dev'] || $f['q'] !== '') ? 'open' : '' ?>>
      <summary class="hf-btn hf-btn--text" style="padding-left:0"><?= View::e(t('admin.f_toggle')) ?></summary>
      <div class="hf-details__body">
      <div class="hf-filtergrid">
        <div class="hf-field">
          <label for="f-q"><?= View::e(t('admin.f_q')) ?></label>
          <input id="f-q" class="hf-input" type="text" name="q" value="<?= View::e($f['q']) ?>" placeholder="<?= View::e(t('admin.f_q_ph')) ?>">
        </div>
        <div class="hf-field">
          <label for="f-week"><?= View::e(t('admin.f_week')) ?></label>
          <input id="f-week" class="hf-input" type="text" name="week" value="<?= View::e((string)$f['week']) ?>" placeholder="2026-W49" pattern="\d{4}-W\d{2}">
        </div>
        <div class="hf-field">
          <label for="f-from"><?= View::e(t('admin.f_from')) ?></label>
          <input id="f-from" class="hf-input" type="date" name="from" value="<?= View::e($f['from']) ?>">
        </div>
        <div class="hf-field">
          <label for="f-to"><?= View::e(t('admin.f_to')) ?></label>
          <input id="f-to" class="hf-input" type="date" name="to" value="<?= View::e($f['to']) ?>">
        </div>
        <div class="hf-field">
          <label for="f-sort"><?= View::e(t('admin.f_sort')) ?></label>
          <select id="f-sort" class="hf-select" name="sort">
            <?php foreach (['week' => t('admin.sort_week'), 'employee' => t('admin.sort_employee'), 'reported' => t('admin.sort_reported'), 'diff' => t('admin.sort_diff')] as $sv => $sl): ?>
            <option value="<?= $sv ?>"<?= $f['sort'] === $sv ? ' selected' : '' ?>><?= View::e($sl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="hf-field">
          <label for="f-dir"><?= View::e(t('admin.f_dir')) ?></label>
          <select id="f-dir" class="hf-select" name="dir">
            <option value="desc"<?= $f['dir'] === 'desc' ? ' selected' : '' ?>><?= View::e(t('admin.f_dir_desc')) ?></option>
            <option value="asc"<?= $f['dir'] === 'asc' ? ' selected' : '' ?>><?= View::e(t('admin.f_dir_asc')) ?></option>
          </select>
        </div>
      </div>
      <label class="hf-check">
        <input type="checkbox" name="dev" value="1"<?= $f['dev'] ? ' checked' : '' ?>>
        <?= View::e(t('admin.f_dev')) ?>
      </label>
      <div class="hf-filteractions">
        <button class="hf-btn hf-btn--secondary" type="submit"><?= View::e(t('admin.f_search')) ?></button>
        <a class="hf-btn hf-btn--text" href="<?= View::e(View::url($tr_page)) ?>"><?= View::e(t('admin.f_reset')) ?></a>
      </div>
      </div>
    </details>
  </form>
</section>

<section class="hf-section hf-section--major" aria-labelledby="tr-adm-grid">
  <div class="hf-section-head">
    <h2 class="hf-section-title" id="tr-adm-grid"><?= View::e(tp('admin.groups_count', count($overview['groups']))) ?></h2>
  </div>

  <?php if ($overview['groups'] === []): ?>
  <div class="hf-empty"><?= View::e(t('admin.groups_empty')) ?></div>
  <?php else: ?>
  <form method="post" action="<?= View::e(View::url('admin_approve')) ?>" data-confirm="<?= View::e(t('admin.bulk_confirm')) ?>">
    <input type="hidden" name="_token" value="<?= View::e(Csrf::token()) ?>">
    <input type="hidden" name="mode" value="bulk">
    <?php if ($showAll): ?><input type="hidden" name="src" value="all"><?php endif; ?>
    <div class="hf-admintable-wrap">
      <table class="hf-table hf-admintable">
        <thead>
          <tr>
            <th class="hf-admintable__check"><span class="hf-visually-hidden"><?= View::e(t('admin.h_select')) ?></span></th>
            <th><?= View::e(t('admin.h_employee')) ?></th>
            <th><?= View::e(t('admin.h_week')) ?></th>
            <th class="hf-num"><?= View::e(t('admin.h_jobs')) ?></th>
            <th class="hf-num"><?= View::e(t('admin.h_booked')) ?></th>
            <th class="hf-num"><?= View::e(t('admin.h_reported')) ?></th>
            <th class="hf-num"><?= View::e(t('admin.h_diff')) ?></th>
            <th class="hf-num"><?= View::e(t('admin.h_pending')) ?></th>
            <th class="hf-num"><?= View::e(t('admin.h_approved')) ?></th>
            <th><?= View::e(t('admin.h_status')) ?></th>
            <th><span class="hf-visually-hidden"><?= View::e(t('report.action_col')) ?></span></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($overview['groups'] as $g): ?>
          <tr>
            <td class="hf-admintable__check">
              <?php if ($g['pendingCount'] > 0): ?>
              <input type="checkbox" name="groups[]"
                     value="<?= View::e($g['machid'] . '|' . $g['isoWeek'] . '|' . $g['fingerprint']) ?>"
                     aria-label="<?= View::e(t('admin.select_aria', ['name' => $g['employee_name'], 'week' => $g['isoWeek']])) ?>">
              <?php endif; ?>
            </td>
            <td>
              <?= View::e($g['employee_name']) ?>
              <?php if ($showAll && !empty($g['inactive'])): ?>
              <span class="hf-badge-inactive"><?= View::e(t('admin.inactive')) ?></span>
              <?php endif; ?>
            </td>
            <td><span class="hf-num"><?= View::e($g['isoWeek']) ?></span><br><small class="hf-tablesub"><?= View::e($g['rangeLabel']) ?></small></td>
            <td class="hf-num"><?= (int)$g['jobCount'] ?></td>
            <td class="hf-num"><?= View::e($tr_hours((float)$g['booked_hours'])) ?></td>
            <td class="hf-num"><?= View::e($tr_hours((float)$g['reported_hours'])) ?></td>
            <td class="hf-num <?= abs($g['diff_hours']) < 0.05 ? '' : ((float)$g['diff_hours'] > 0 ? 'hf-diffpos' : 'hf-diffneg') ?>"><?= View::e($tr_diff((float)$g['diff_hours'])) ?></td>
            <td class="hf-num"><?= (int)$g['pendingCount'] ?></td>
            <td class="hf-num"><?= (int)$g['approvedCount'] ?></td>
            <td><?php View::partial('status', ['status' => $g['status']]); ?></td>
            <td><a class="hf-btn hf-btn--text" href="<?= View::e(View::url('admin_report', ['machid' => $g['machid'], 'week' => $g['isoWeek']])) ?>"><?= View::e(t('admin.open')) ?></a></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($tr_selectable !== []): ?>
    <div class="hf-filteractions" style="margin-top:var(--space-3)">
      <button class="hf-btn hf-btn--primary" type="submit"><?= View::e(t('admin.bulk_approve')) ?></button>
      <p class="hf-section-note"><?= View::e(t('admin.bulk_note')) ?></p>
    </div>
    <?php endif; ?>
  </form>
  <?php endif; ?>
</section>
