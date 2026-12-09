<?php if (!defined('TIMERAPPORT')) { http_response_code(403); exit; }
use App\Core\Csrf;
use App\Core\View;
use App\Services\TimeFormatter;

/** @var array $detail från ApprovalService::weekDetail() */
$tr_h = t('common.hours_short');
$tr_hours = static fn(float $h) => View::hours(TimeFormatter::formatHours($h));
$tr_diff = static function (float $d) use ($tr_hours): string {
    if (abs($d) < 0.05) { return '0'; }
    return ($d > 0 ? '+' : '−') . $tr_hours(abs($d));
};
?>
<?php if (!empty($notice)): ?><div class="alert alert-notice"><?= View::e($notice) ?></div><?php endif; ?>
<?php if (!empty($warning)): ?><div class="alert alert-warning"><?= View::e($warning) ?></div><?php endif; ?>

<p><a class="hf-btn hf-btn--text" style="padding-left:0" href="<?= View::e(View::url('admin_reports')) ?>">‹ <?= View::e(t('admin.back_reports')) ?></a></p>

<h1 class="hf-page-title"><?= View::e($detail['employee_name']) ?> — <?= View::e(t('week.title', ['week' => $detail['weekNumber']])) ?>
  <?php if (!empty($detail['inactive'])): ?><span class="hf-badge-inactive"><?= View::e(t('admin.inactive')) ?></span><?php endif; ?></h1>
<p class="hf-page-sub"><?= View::e($detail['rangeLabel']) ?> · <?= View::e($detail['isoWeek']) ?> · <?php View::partial('status', ['status' => $detail['status']]); ?></p>

<?php if ($detail['draftCount'] > 0): ?>
<div class="alert alert-warning" style="margin-top:var(--space-3)">
  <?= View::e(tp('admin.draft_note', $detail['draftCount'])) ?>
</div>
<?php endif; ?>

<section class="hf-section">
  <div class="hf-admintable-wrap">
    <table class="hf-table hf-admintable hf-admintable--detail">
      <caption class="hf-visually-hidden"><?= View::e(t('admin.detail_caption', ['name' => $detail['employee_name'], 'week' => $detail['isoWeek']])) ?></caption>
      <!-- Kolumnbredder för den fasta layouten på dator (app.css):
           kompakta tal-kolumner, radbrytande textkolumner, reserverad
           plats för status och åtgärd längst till höger. -->
      <colgroup>
        <col class="hf-col--date">
        <col class="hf-col--customer">
        <col class="hf-col--address">
        <col class="hf-col--time">
        <col class="hf-col--time">
        <col class="hf-col--booked">
        <col class="hf-col--reported">
        <col class="hf-col--diff">
        <col class="hf-col--comment">
        <col class="hf-col--status">
        <col class="hf-col--action">
      </colgroup>
      <thead>
        <tr>
          <th><?= View::e(t('report.h_date')) ?></th>
          <th><?= View::e(t('report.h_customer')) ?></th>
          <th><?= View::e(t('job.address')) ?></th>
          <th class="hf-num"><?= View::e(t('admin.h_start')) ?></th>
          <th class="hf-num"><?= View::e(t('admin.h_end')) ?></th>
          <th class="hf-num"><?= View::e(t('admin.h_booked_h')) ?></th>
          <th class="hf-num"><?= View::e(t('admin.h_reported_h')) ?></th>
          <th class="hf-num"><?= View::e(t('admin.h_diff')) ?></th>
          <th><?= View::e(t('job.comment')) ?></th>
          <th><?= View::e(t('admin.h_status')) ?></th>
          <th><span class="hf-visually-hidden"><?= View::e(t('report.action_col')) ?></span></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($detail['rows'] as $r): ?>
        <tr<?= (int)$r['is_pending'] === 0 ? ' class="hf-row--draft"' : '' ?>>
          <td><span class="hf-num"><?= View::e($r['display_date']) ?></span><br><small class="hf-tablesub"><?= View::e($r['short_date']) ?></small></td>
          <td><?= View::e($r['customer']) ?><br><small class="hf-tablesub"><?= View::e(t('common.customer_no')) ?>: <?= View::e($r['customer_no'] ?? (string)$r['customer_id']) ?></small></td>
          <td><?= View::e($r['display_address'] . ($r['display_city'] !== '' ? ', ' . $r['display_city'] : '')) ?></td>
          <td class="hf-num"><?= View::e($r['display_start']) ?></td>
          <td class="hf-num"><?= View::e($r['display_end']) ?></td>
          <td class="hf-num"><?= View::e($tr_hours((float)$r['booked_hours'])) ?></td>
          <td class="hf-num"><?= View::e($tr_hours((float)$r['reported_hours'])) ?></td>
          <td class="hf-num <?= abs($r['diff_hours']) < 0.05 ? '' : ((float)$r['diff_hours'] > 0 ? 'hf-diffpos' : 'hf-diffneg') ?>"><?= View::e($tr_diff((float)$r['diff_hours'])) ?></td>
          <td class="hf-cell--comment"><?= View::e($r['comment']) ?></td>
          <td><?php View::partial('status', ['status' => $r['status_key']]); ?></td>
          <td>
            <?php if ((int)$r['is_pending'] === 1): ?>
            <form method="post" action="<?= View::e(View::url('admin_approve')) ?>" data-confirm="<?= View::e(t('admin.approve_confirm')) ?>">
              <input type="hidden" name="_token" value="<?= View::e(Csrf::token()) ?>">
              <input type="hidden" name="mode" value="single">
              <input type="hidden" name="machid" value="<?= View::e($detail['machid']) ?>">
              <input type="hidden" name="week" value="<?= View::e($detail['isoWeek']) ?>">
              <input type="hidden" name="resid" value="<?= View::e($r['resid']) ?>">
              <input type="hidden" name="fp" value="<?= View::e($r['fingerprint']) ?>">
              <button class="hf-btn hf-btn--secondary" type="submit"><?= View::e(t('admin.approve_one')) ?></button>
            </form>
            <?php elseif ((int)$r['is_pending'] === 0): ?>
            <span class="hf-tablesub"><?= View::e(t('admin.row_draft')) ?></span>
            <?php else: ?>
            <span class="hf-tablesub"><?= View::e(t('admin.row_locked')) ?></span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <td colspan="5"><?= View::e(t('admin.week_total')) ?></td>
          <td class="hf-num"><?= View::e($tr_hours((float)$detail['booked_hours'])) ?> <?= View::e($tr_h) ?></td>
          <td class="hf-num"><?= View::e($tr_hours((float)$detail['reported_hours'])) ?> <?= View::e($tr_h) ?></td>
          <td class="hf-num <?= abs($detail['diff_hours']) < 0.05 ? '' : ((float)$detail['diff_hours'] > 0 ? 'hf-diffpos' : 'hf-diffneg') ?>"><?= View::e($tr_diff((float)$detail['diff_hours'])) ?></td>
          <td colspan="3"></td>
        </tr>
      </tfoot>
    </table>
  </div>
</section>

<section class="hf-section">
  <div class="hf-panel">
    <p class="hf-section-note" style="margin:0">
      <?= (int)$detail['pendingCount'] ?> <?= View::e(tp('unit.pass', $detail['pendingCount'])) ?> <?= View::e(t('admin.sum_pending')) ?> ·
      <?= (int)$detail['approvedCount'] ?> <?= View::e(t('admin.sum_approved')) ?> ·
      <?= (int)$detail['draftCount'] ?> <?= View::e(t('admin.sum_draft')) ?>
    </p>
    <?php if ($detail['pendingCount'] > 0): ?>
    <form method="post" action="<?= View::e(View::url('admin_approve')) ?>" data-confirm="<?= View::e(t('admin.approve_week_confirm')) ?>">
      <input type="hidden" name="_token" value="<?= View::e(Csrf::token()) ?>">
      <input type="hidden" name="mode" value="week">
      <input type="hidden" name="machid" value="<?= View::e($detail['machid']) ?>">
      <input type="hidden" name="week" value="<?= View::e($detail['isoWeek']) ?>">
      <input type="hidden" name="fp" value="<?= View::e($detail['fingerprint']) ?>">
      <button class="hf-btn hf-btn--primary hf-btn--block" type="submit">
        <?= View::e(t('admin.approve_week', ['n' => $detail['pendingCount']])) ?>
      </button>
    </form>
    <p class="hf-section-note" style="margin:0"><?= View::e(t('admin.approve_week_note')) ?></p>
    <?php else: ?>
    <p class="hf-section-note" style="margin:0"><?= View::e(t('admin.nothing_to_approve')) ?></p>
    <?php endif; ?>
  </div>
</section>
