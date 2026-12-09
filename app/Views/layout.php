<?php if (!defined('TIMERAPPORT')) { http_response_code(403); exit; }
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Translator;
use App\Core\View;

// Bottennavigering (designsystemets BottomNav): fyra flikar med ikon och
// text inom tummens räckvidd. Ikonerna kommer från View::icon().
// OBS: vyerna återanvänder variabelnamnet $tr_nav för en ikon, och
// navigeringen renderas efter innehållet — därför ett eget namn här.
// Admins får adminmenyn; ett konto som är både anställd och admin får
// även sin egen dagvy. Rollen kommer enbart från sessionen (Auth).
if (Auth::isAdmin()) {
    $tr_menuItems = [
        ['page' => 'admin',         'label' => t('admin.nav_overview'), 'icon' => 'home',    'match' => ['admin']],
        ['page' => 'admin_reports', 'label' => t('admin.nav_reports'),  'icon' => 'report',  'match' => ['admin_reports', 'admin_reports_all', 'admin_report']],
        ['page' => 'admin_history', 'label' => t('admin.nav_history'),  'icon' => 'history', 'match' => ['admin_history']],
    ];
    if (Auth::check()) {
        $tr_menuItems[] = ['page' => 'dashboard', 'label' => t('nav.today'), 'icon' => 'calendar', 'match' => ['dashboard', 'week', 'job', 'report_preview', 'history']];
    }
} else {
    $tr_menuItems = [
        ['page' => 'dashboard',      'label' => t('nav.today'),   'icon' => 'home',     'match' => ['dashboard']],
        ['page' => 'week',           'label' => t('nav.week'),    'icon' => 'calendar', 'match' => ['week', 'job']],
        ['page' => 'report_preview', 'label' => t('nav.report'),  'icon' => 'report',   'match' => ['report_preview']],
        ['page' => 'history',        'label' => t('nav.history'), 'icon' => 'history',  'match' => ['history']],
    ];
}
$tr_currentPage = (string)($_GET['page'] ?? 'dashboard');
$tr_isAdminPage = strncmp($tr_currentPage, 'admin', 5) === 0;
$tr_return = '?' . (string)($_SERVER['QUERY_STRING'] ?? '');
?><!DOCTYPE html>
<html lang="<?= View::e(Translator::locale()) ?>" data-i18n-sending="<?= View::e(t('common.sending')) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>HemFresh TimeRapport</title>
<link rel="stylesheet" href="assets/app.css?v=<?= (int)@filemtime(TR_ROOT . '/assets/app.css') ?>">
</head>
<body class="hf">
<header class="topbar<?= $tr_isAdminPage ? ' topbar--wide' : '' ?>">
  <div class="topbar-inner">
    <?php
    // Startsidan beror på rollen: admin → adminöversikten, anställd → Idag.
    $tr_homePage = Auth::isAdmin() ? 'admin' : 'dashboard';
    ?>
    <a class="brand" href="<?= View::e(View::url($tr_homePage)) ?>">
      <img class="brand-logo" src="images/hemfresh_logo.png" alt="HemFresh"><span class="brand-app">TimeRapport</span>
    </a>
    <?php if ($tr_isAdminPage && Auth::isAdmin()): ?>
    <!-- Adminnav i sidhuvudet på breda skärmar (samma länkar, översättningar
         och aktiv-logik som bottenmenyn; CSS visar bara en av dem åt gången). -->
    <nav class="hf-topnav" aria-label="<?= View::e(t('nav.aria')) ?>">
      <?php foreach ($tr_menuItems as $item): $tr_active = in_array($tr_currentPage, $item['match'], true); ?>
      <a href="<?= View::e(View::url($item['page'])) ?>"<?= $tr_active ? ' aria-current="page"' : '' ?>>
        <?= View::icon($item['icon'], 'hf-icon hf-icon--sm') ?><span><?= View::e($item['label']) ?></span>
      </a>
      <?php endforeach; ?>
    </nav>
    <?php endif; ?>
    <?php if (Auth::check() || Auth::isAdmin()): ?>
    <a class="topbar-home<?= $tr_currentPage === $tr_homePage ? ' is-active' : '' ?>" href="<?= View::e(View::url($tr_homePage)) ?>">
      <?= View::icon('home', 'hf-icon hf-icon--sm') ?><span><?= View::e(Auth::isAdmin() ? t('admin.nav_overview') : t('nav.home')) ?></span>
    </a>
    <?php endif; ?>
    <div class="topbar-actions">
      <details class="langmenu">
        <summary aria-label="<?= View::e(t('lang.label')) ?>"><?= View::e(strtoupper(Translator::locale())) ?></summary>
        <form method="post" action="<?= View::e(View::url('set_lang')) ?>" class="langmenu-list">
          <input type="hidden" name="_token" value="<?= View::e(Csrf::token()) ?>">
          <input type="hidden" name="return" value="<?= View::e($tr_return) ?>">
          <?php foreach (Translator::LOCALES as $tr_loc): ?>
          <button type="submit" name="locale" value="<?= View::e($tr_loc) ?>"
                  class="langmenu-item<?= $tr_loc === Translator::locale() ? ' is-active' : '' ?>"
                  <?= $tr_loc === Translator::locale() ? 'aria-current="true"' : '' ?>>
            <?= View::e(t('lang.' . $tr_loc)) ?>
          </button>
          <?php endforeach; ?>
        </form>
      </details>
      <?php if (Auth::check()): ?>
      <form method="post" action="<?= View::e(View::url('logout')) ?>" class="logout-form">
        <input type="hidden" name="_token" value="<?= View::e(Csrf::token()) ?>">
        <button type="submit" class="btn-link"><?= View::e(t('nav.logout')) ?></button>
      </form>
      <?php endif; ?>
    </div>
  </div>
</header>

<main class="hf-page<?= $tr_isAdminPage ? ' hf-page--wide' : '' ?>">
<?php require $tr_content_template; ?>
<footer class="footer">HemFresh TimeRapport</footer>
</main>

<?php if (Auth::check() || Auth::isAdmin()): ?>
<nav class="hf-nav<?= $tr_isAdminPage && Auth::isAdmin() ? ' hf-nav--adminpage' : '' ?>" aria-label="<?= View::e(t('nav.aria')) ?>">
  <ul style="grid-template-columns: repeat(<?= count($tr_menuItems) ?>, 1fr)">
    <?php foreach ($tr_menuItems as $item): $active = in_array($tr_currentPage, $item['match'], true); ?>
    <li><a href="<?= View::e(View::url($item['page'])) ?>"<?= $active ? ' aria-current="page"' : '' ?>>
      <span class="hf-pill"><?= View::icon($item['icon']) ?></span><?= View::e($item['label']) ?>
    </a></li>
    <?php endforeach; ?>
  </ul>
</nav>
<?php endif; ?>

<script src="assets/app.js?v=<?= (int)@filemtime(TR_ROOT . '/assets/app.js') ?>"></script>
</body>
</html>
