<?php if (!defined('TIMERAPPORT')) { http_response_code(403); exit; }
use App\Core\View;

/**
 * Veckonavigering: ‹ Föregående vecka | Vecka N · intervall | Nästa vecka ›
 * Länkarna går till rapportvyn filtrerad på respektive vecka, så att
 * adminen kan bläddra vecka för vecka.
 *
 * @var array  $nav    från ApprovalService::weekNav()
 * @var string $page   målsida för länkarna (admin_reports / admin_reports_all)
 * @var array  $params övriga query-parametrar som ska bevaras (filter)
 */
$params = $params ?? [];
?>
<nav class="hf-weeknav" aria-label="<?= View::e(t('admin.week_nav')) ?>">
  <a class="hf-weeknav__btn" href="<?= View::e(View::url($page, ['week' => $nav['prev']] + $params)) ?>" rel="nofollow">
    <?= View::icon('chev-left', 'hf-icon hf-icon--sm') ?><span><?= View::e(t('admin.week_prev')) ?></span>
  </a>
  <div class="hf-weeknav__label">
    <a class="hf-weeknav__current hf-num" href="<?= View::e(View::url($page, ['week' => $nav['week']] + $params)) ?>">
      <?= View::e(t('week.title', ['week' => $nav['weekNumber']])) ?> · <?= View::e($nav['rangeLabel']) ?>
    </a>
    <?php if (empty($nav['isCurrent'])): ?>
    <a class="hf-weeknav__today" href="<?= View::e(View::url($page, ['week' => $nav['currentWeek']] + $params)) ?>"><?= View::e(t('admin.week_current')) ?></a>
    <?php endif; ?>
  </div>
  <a class="hf-weeknav__btn" href="<?= View::e(View::url($page, ['week' => $nav['next']] + $params)) ?>" rel="nofollow">
    <span><?= View::e(t('admin.week_next')) ?></span><?= View::icon('chev-right', 'hf-icon hf-icon--sm') ?>
  </a>
</nav>
