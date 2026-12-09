<?php
/**
 * Page layout for the portals (sidebar for Owner/Admin/Finance, bottom
 * tabs for Employees) and for the sign-in pages.
 */
declare(strict_types=1);

/** Navigation of each role. Each item: key, label (translation key), icon, url. */
function nav_config(array $user): array
{
    $my = [
        'label' => 'nav.group.my',
        'items' => [
            ['key' => 'my_attendance', 'label' => 'nav.my_attendance', 'icon' => 'fingerprint', 'url' => 'employee/attendance.php'],
            ['key' => 'my_leave', 'label' => 'nav.my_leave', 'icon' => 'umbrella-beach', 'url' => 'employee/leave.php'],
            ['key' => 'my_schedule', 'label' => 'nav.my_schedule', 'icon' => 'calendar-week', 'url' => 'employee/schedule.php'],
            ['key' => 'my_payslips', 'label' => 'nav.my_payslips', 'icon' => 'file-invoice-dollar', 'url' => 'employee/payslips.php'],
        ],
    ];
    $insights = [
        'label' => 'nav.group.insights',
        'items' => [
            ['key' => 'reports', 'label' => 'nav.reports', 'icon' => 'chart-column', 'url' => 'reports.php'],
            ['key' => 'audit', 'label' => 'nav.audit', 'icon' => 'clipboard-list', 'url' => 'audit.php'],
        ],
    ];

    switch ($user['role']) {
        case 'owner':
            return [
                ['label' => null, 'items' => [
                    ['key' => 'dashboard', 'label' => 'nav.dashboard', 'icon' => 'gauge-high', 'url' => 'owner/index.php'],
                    ['key' => 'approvals', 'label' => 'nav.approvals', 'icon' => 'inbox', 'url' => 'owner/approvals.php', 'badge' => 'approvals'],
                ]],
                ['label' => 'nav.group.people', 'items' => [
                    ['key' => 'team', 'label' => 'nav.team', 'icon' => 'user-shield', 'url' => 'owner/team.php'],
                    ['key' => 'employees', 'label' => 'nav.employees', 'icon' => 'users', 'url' => 'admin/employees.php'],
                ]],
                ['label' => 'nav.group.operations', 'items' => [
                    ['key' => 'attendance', 'label' => 'nav.attendance', 'icon' => 'fingerprint', 'url' => 'admin/attendance.php'],
                    ['key' => 'leave', 'label' => 'nav.leave', 'icon' => 'umbrella-beach', 'url' => 'admin/leave.php'],
                    ['key' => 'schedule', 'label' => 'nav.schedule', 'icon' => 'calendar-days', 'url' => 'admin/schedule.php'],
                    ['key' => 'devices', 'label' => 'nav.devices', 'icon' => 'microchip', 'url' => 'admin/devices.php'],
                    ['key' => 'holidays', 'label' => 'nav.holidays', 'icon' => 'calendar-check', 'url' => 'admin/holidays.php'],
                    ['key' => 'cash_advances', 'label' => 'nav.cash_advances', 'icon' => 'hand-holding-dollar', 'url' => 'admin/cash-advances.php'],
                ]],
                ['label' => 'nav.group.payroll', 'items' => [
                    ['key' => 'payroll', 'label' => 'nav.payroll', 'icon' => 'money-check-dollar', 'url' => 'finance/payroll.php'],
                    ['key' => 'pay_profiles', 'label' => 'nav.pay_profiles', 'icon' => 'id-card', 'url' => 'finance/pay-profiles.php'],
                ]],
                $insights,
                ['label' => 'nav.group.system', 'items' => [
                    ['key' => 'settings', 'label' => 'nav.settings', 'icon' => 'sliders', 'url' => 'owner/settings.php'],
                    ['key' => 'rates', 'label' => 'nav.rates', 'icon' => 'scale-balanced', 'url' => 'rates.php'],
                    ['key' => 'setup', 'label' => 'nav.setup', 'icon' => 'sitemap', 'url' => 'admin/setup.php'],
                    ['key' => 'announcements', 'label' => 'nav.announcements', 'icon' => 'bullhorn', 'url' => 'admin/announcements.php'],
                ]],
            ];
        case 'admin':
            return [
                ['label' => null, 'items' => [
                    ['key' => 'dashboard', 'label' => 'nav.dashboard', 'icon' => 'gauge-high', 'url' => 'admin/index.php'],
                ]],
                ['label' => 'nav.group.people', 'items' => [
                    ['key' => 'employees', 'label' => 'nav.employees', 'icon' => 'users', 'url' => 'admin/employees.php'],
                    ['key' => 'schedule', 'label' => 'nav.schedule', 'icon' => 'calendar-days', 'url' => 'admin/schedule.php', 'badge' => 'swaps'],
                ]],
                ['label' => 'nav.group.operations', 'items' => [
                    ['key' => 'attendance', 'label' => 'nav.attendance', 'icon' => 'fingerprint', 'url' => 'admin/attendance.php', 'badge' => 'attendance'],
                    ['key' => 'leave', 'label' => 'nav.leave', 'icon' => 'umbrella-beach', 'url' => 'admin/leave.php', 'badge' => 'leave'],
                    ['key' => 'cash_advances', 'label' => 'nav.cash_advances', 'icon' => 'hand-holding-dollar', 'url' => 'admin/cash-advances.php'],
                    ['key' => 'devices', 'label' => 'nav.devices', 'icon' => 'microchip', 'url' => 'admin/devices.php'],
                    ['key' => 'holidays', 'label' => 'nav.holidays', 'icon' => 'calendar-check', 'url' => 'admin/holidays.php'],
                    ['key' => 'announcements', 'label' => 'nav.announcements', 'icon' => 'bullhorn', 'url' => 'admin/announcements.php'],
                ]],
                $insights,
                ['label' => 'nav.group.system', 'items' => [
                    ['key' => 'setup', 'label' => 'nav.setup', 'icon' => 'sitemap', 'url' => 'admin/setup.php'],
                    ['key' => 'rates', 'label' => 'nav.rates', 'icon' => 'scale-balanced', 'url' => 'rates.php'],
                ]],
                $my,
            ];
        case 'finance':
            return [
                ['label' => null, 'items' => [
                    ['key' => 'dashboard', 'label' => 'nav.dashboard', 'icon' => 'gauge-high', 'url' => 'finance/index.php'],
                ]],
                ['label' => 'nav.group.payroll', 'items' => [
                    ['key' => 'payroll', 'label' => 'nav.payroll', 'icon' => 'money-check-dollar', 'url' => 'finance/payroll.php', 'badge' => 'payroll'],
                    ['key' => 'pay_profiles', 'label' => 'nav.pay_profiles', 'icon' => 'id-card', 'url' => 'finance/pay-profiles.php'],
                    ['key' => 'cash_advances', 'label' => 'nav.cash_advances', 'icon' => 'hand-holding-dollar', 'url' => 'admin/cash-advances.php'],
                    ['key' => 'gov_forms', 'label' => 'nav.gov_forms', 'icon' => 'landmark', 'url' => 'finance/gov-forms.php'],
                    ['key' => 'rates', 'label' => 'nav.rates', 'icon' => 'scale-balanced', 'url' => 'rates.php'],
                ]],
                $insights,
                $my,
            ];
        default:
            return [];
    }
}

/** Employee bottom tabs (mobile) / top navigation (desktop). */
function employee_tabs(): array
{
    return [
        ['key' => 'my_home', 'label' => 'nav.home', 'icon' => 'house', 'url' => 'employee/index.php'],
        ['key' => 'my_attendance', 'label' => 'nav.attendance', 'icon' => 'fingerprint', 'url' => 'employee/attendance.php'],
        ['key' => 'my_leave', 'label' => 'nav.leave', 'icon' => 'umbrella-beach', 'url' => 'employee/leave.php'],
        ['key' => 'my_schedule', 'label' => 'nav.schedule', 'icon' => 'calendar-week', 'url' => 'employee/schedule.php'],
        ['key' => 'my_payslips', 'label' => 'nav.payslips', 'icon' => 'file-invoice-dollar', 'url' => 'employee/payslips.php', 'extra' => true],
        ['key' => 'profile', 'label' => 'nav.profile', 'icon' => 'circle-user', 'url' => 'profile.php'],
    ];
}

/** Counts shown next to menu items (things waiting for this user). */
function nav_badges(array $user): array
{
    $id = (int) $user['id'];
    $out = [];
    switch ($user['role']) {
        case 'owner':
            // Includes the items of Admins (corrections, overtime, swaps): nobody decides their own
            $out['approvals'] = (int) DB::value(
                "SELECT (SELECT COUNT(*) FROM payroll_periods WHERE status = 'submitted')
                      + (SELECT COUNT(*) FROM leave_requests WHERE status = 'waiting_owner')
                      + (SELECT COUNT(*) FROM cash_advances WHERE status = 'pending')
                      + (SELECT COUNT(*) FROM holidays WHERE status = 'pending')
                      + (SELECT COUNT(*) FROM attendance_corrections c JOIN users u ON u.id = c.user_id WHERE c.status = 'pending' AND u.role = 'admin')
                      + (SELECT COUNT(*) FROM attendance a JOIN users u ON u.id = a.user_id WHERE a.ot_status = 'pending' AND u.role = 'admin')
                      + (SELECT COUNT(*) FROM shift_swaps s JOIN users a ON a.id = s.requester_id JOIN users b ON b.id = s.partner_id
                         WHERE s.status = 'pending_admin' AND (a.role = 'admin' OR b.role = 'admin'))"
            );
            break;
        case 'admin':
            $out['leave'] = (int) DB::value("SELECT COUNT(*) FROM leave_requests WHERE status = 'waiting_admin' AND user_id <> ?", [$id]);
            $out['attendance'] = (int) DB::value(
                "SELECT (SELECT COUNT(*) FROM attendance_corrections c JOIN users u ON u.id = c.user_id WHERE c.status = 'pending' AND u.role <> 'admin')
                      + (SELECT COUNT(*) FROM attendance a JOIN users u ON u.id = a.user_id WHERE a.ot_status = 'pending' AND u.role <> 'admin')"
            );
            // Swaps with an Admin in them go to the Owner
            $out['swaps'] = (int) DB::value(
                "SELECT COUNT(*) FROM shift_swaps s JOIN users a ON a.id = s.requester_id JOIN users b ON b.id = s.partner_id
                 WHERE s.status = 'pending_admin' AND a.role <> 'admin' AND b.role <> 'admin'"
            );
            break;
        case 'finance':
            $out['payroll'] = (int) DB::value("SELECT COUNT(*) FROM payroll_periods WHERE status IN ('draft','finalized')");
            break;
    }
    return $out;
}

function role_label(string $role): string
{
    return t('role.' . $role);
}

/**
 * Opens a portal page.
 * Options: title (required), active (nav key), subtitle, actions (HTML),
 * back => [url, label], narrow (bool), user (array).
 */
function page_start(array $o): void
{
    $user = $o['user'] ?? Auth::user();
    if ($user === null) {
        redirect('auth/login.php');
    }
    $title = (string) ($o['title'] ?? '');
    $active = (string) ($o['active'] ?? '');
    $isEmployee = $user['role'] === 'employee';
    $company = Settings::get('company_name', 'Mutya Rice Mill');
    $unread = Notify::unreadCount((int) $user['id']);
    $latest = Notify::latest((int) $user['id'], 6);
    $lang = I18n::lang();
    $returnTo = (string) ($_SERVER['REQUEST_URI'] ?? url(Auth::homeFor($user['role'])));
    $home = url(Auth::homeFor($user['role']));
    ?>
<!DOCTYPE html>
<html lang="<?= $lang === 'tl' ? 'tl' : 'en' ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#053b2c">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> · <?= e($company) ?></title>
<link rel="icon" href="<?= e(asset('public/assets/img/logo.png')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
<link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
<script src="<?= e(asset('assets/js/app.js')) ?>" defer></script>
</head>
<body class="<?= $isEmployee ? 'layout-employee' : 'layout-sidebar' ?>" data-csrf="<?= e(Csrf::token()) ?>">
<a class="skip-link" href="#main"><?= e(t('common.skip_to_content')) ?></a>
<?php if (!$isEmployee):
        $badges = nav_badges($user); ?>
<aside class="sidebar" id="sidebar" aria-label="<?= e(t('nav.main_menu')) ?>">
  <a class="sidebar-brand" href="<?= e($home) ?>">
    <img src="<?= e(logo_url()) ?>" alt="">
    <span><strong><?= e($company) ?></strong><small><?= e(t('portal.' . $user['role'])) ?></small></span>
  </a>
  <nav class="sidebar-nav">
<?php foreach (nav_config($user) as $group): ?>
    <div class="nav-group">
<?php if ($group['label']): ?>
      <p class="nav-group-label"><?= e(t($group['label'])) ?></p>
<?php endif; ?>
<?php foreach ($group['items'] as $item):
            $count = isset($item['badge']) ? (int) ($badges[$item['badge']] ?? 0) : 0;
            $isActive = $item['key'] === $active; ?>
      <a class="nav-link<?= $isActive ? ' active' : '' ?>" href="<?= e(url($item['url'])) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
        <?= icon($item['icon'], 'fa-fw') ?><span><?= e(t($item['label'])) ?></span>
<?php if ($count > 0): ?>
        <span class="nav-count" aria-label="<?= e(t('common.waiting_count', ['n' => $count])) ?>"><?= $count > 99 ? '99+' : $count ?></span>
<?php endif; ?>
      </a>
<?php endforeach; ?>
    </div>
<?php endforeach; ?>
  </nav>
  <div class="sidebar-foot">
    <a class="nav-link<?= $active === 'help' ? ' active' : '' ?>" href="<?= e(url('help.php')) ?>"><?= icon('circle-question', 'fa-fw') ?><span><?= e(t('nav.help')) ?></span></a>
  </div>
</aside>
<div class="sidebar-backdrop" data-drawer-close hidden></div>
<?php endif; ?>
<div class="app-main">
  <header class="topbar">
<?php if (!$isEmployee): ?>
    <button type="button" class="icon-btn menu-btn" data-drawer-toggle aria-controls="sidebar" aria-expanded="false" aria-label="<?= e(t('nav.open_menu')) ?>"><?= icon('bars') ?></button>
<?php endif; ?>
    <a class="topbar-brand<?= $isEmployee ? '' : ' mobile-only' ?>" href="<?= e($home) ?>">
      <img src="<?= e(logo_url()) ?>" alt="">
      <span><?= e($company) ?></span>
    </a>
    <div class="topbar-spacer"></div>
    <form method="post" action="<?= e(url('lang.php')) ?>" class="lang-toggle" aria-label="<?= e(t('common.language')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="return" value="<?= e($returnTo) ?>">
      <button type="submit" name="lang" value="en" aria-pressed="<?= $lang === 'en' ? 'true' : 'false' ?>" title="English">EN</button>
      <button type="submit" name="lang" value="tl" aria-pressed="<?= $lang === 'tl' ? 'true' : 'false' ?>" title="Tagalog">TL</button>
    </form>
    <details class="dropdown bell">
      <summary class="icon-btn" aria-label="<?= e(t('notify.title')) ?><?= $unread ? ' (' . $unread . ')' : '' ?>">
        <?= icon('bell') ?><?php if ($unread > 0): ?><span class="dot-count"><?= $unread > 9 ? '9+' : $unread ?></span><?php endif; ?>
      </summary>
      <div class="dropdown-menu dropdown-wide">
        <div class="dropdown-head">
          <strong><?= e(t('notify.title')) ?></strong>
<?php if ($unread > 0): ?>
          <form method="post" action="<?= e(url('notifications.php')) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="read_all">
            <button type="submit" class="link-btn"><?= e(t('notify.mark_all_read')) ?></button>
          </form>
<?php endif; ?>
        </div>
<?php if (!$latest): ?>
        <p class="dropdown-empty"><?= icon('bell-slash') ?> <?= e(t('notify.empty')) ?></p>
<?php else: ?>
        <ul class="notif-list">
<?php foreach ($latest as $n): ?>
          <li class="<?= (int) $n['is_read'] === 0 ? 'unread' : '' ?>">
            <a href="<?= e(url('notifications.php', ['open' => (int) $n['id']])) ?>">
              <span class="notif-text"><?= e(Notify::text($n)) ?></span>
              <span class="notif-time"><?= e(time_ago((string) $n['created_at'])) ?></span>
            </a>
          </li>
<?php endforeach; ?>
        </ul>
<?php endif; ?>
        <a class="dropdown-foot" href="<?= e(url('notifications.php')) ?>"><?= e(t('notify.view_all')) ?></a>
      </div>
    </details>
    <details class="dropdown usermenu">
      <summary class="user-chip" aria-label="<?= e(t('nav.account_menu')) ?>">
        <?= avatar($user, 'sm') ?>
        <span class="user-chip-text"><strong><?= e($user['full_name']) ?></strong><small><?= e(role_label($user['role'])) ?></small></span>
        <?= icon('chevron-down', 'chev') ?>
      </summary>
      <div class="dropdown-menu">
        <div class="dropdown-user">
          <strong><?= e($user['full_name']) ?></strong>
          <small><?= e($user['email']) ?></small>
        </div>
        <a class="dropdown-item" href="<?= e(url('profile.php')) ?>"><?= icon('circle-user', 'fa-fw') ?> <?= e(t('nav.profile')) ?></a>
        <a class="dropdown-item" href="<?= e(url('notifications.php')) ?>"><?= icon('bell', 'fa-fw') ?> <?= e(t('notify.title')) ?></a>
        <a class="dropdown-item" href="<?= e(url('help.php')) ?>"><?= icon('circle-question', 'fa-fw') ?> <?= e(t('nav.help')) ?></a>
        <form method="post" action="<?= e(url('auth/logout.php')) ?>">
          <?= csrf_field() ?>
          <button type="submit" class="dropdown-item danger"><?= icon('arrow-right-from-bracket', 'fa-fw') ?> <?= e(t('auth.sign_out')) ?></button>
        </form>
      </div>
    </details>
  </header>
<?php if ($isEmployee): ?>
  <nav class="tabbar" aria-label="<?= e(t('nav.main_menu')) ?>">
<?php foreach (employee_tabs() as $tab):
            $isActive = $tab['key'] === $active; ?>
    <a class="tab-link<?= $isActive ? ' active' : '' ?><?= !empty($tab['extra']) ? ' tab-extra' : '' ?>" href="<?= e(url($tab['url'])) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
      <?= icon($tab['icon']) ?><span><?= e(t($tab['label'])) ?></span>
    </a>
<?php endforeach; ?>
  </nav>
<?php endif; ?>
  <main id="main" class="content<?= !empty($o['narrow']) ? ' content-narrow' : '' ?>" tabindex="-1">
<?php render_flashes(); ?>
<?php if ($title !== '' && empty($o['no_header'])): ?>
    <header class="page-head">
      <div class="page-head-text">
<?php if (!empty($o['back'])): ?>
        <a class="back-link" href="<?= e($o['back'][0]) ?>"><?= icon('arrow-left') ?> <?= e($o['back'][1]) ?></a>
<?php endif; ?>
        <h1 class="page-title"><?= e($title) ?></h1>
<?php if (!empty($o['subtitle'])): ?>
        <p class="page-subtitle"><?= e($o['subtitle']) ?></p>
<?php endif; ?>
      </div>
<?php if (!empty($o['actions'])): ?>
      <div class="page-actions"><?= $o['actions'] ?></div>
<?php endif; ?>
    </header>
<?php endif;
}

function render_flashes(): void
{
    $flashes = take_flashes();
    if (!$flashes) {
        return;
    }
    $icons = ['success' => 'circle-check', 'error' => 'circle-exclamation', 'warning' => 'triangle-exclamation', 'info' => 'circle-info'];
    echo '<div class="toasts" role="status" aria-live="polite">';
    foreach ($flashes as $f) {
        $type = isset($icons[$f['type']]) ? $f['type'] : 'info';
        echo '<div class="toast toast-' . e($type) . '">' . icon($icons[$type]) . '<p>' . e($f['message']) . '</p>'
            . '<button type="button" class="toast-close" data-dismiss aria-label="' . e(t('common.close')) . '">' . icon('xmark') . '</button></div>';
    }
    echo '</div>';
}

function page_end(): void
{
    ?>
  </main>
  <footer class="app-footer">
    <span>&copy; <?= date('Y') ?> <?= e(Settings::get('company_name', 'Mutya Rice Mill')) ?></span>
  </footer>
</div>
<dialog class="modal" id="confirm-dialog" aria-labelledby="confirm-title">
  <form method="dialog" class="modal-box">
    <div class="modal-icon"><?= icon('triangle-exclamation') ?></div>
    <h2 class="modal-title" id="confirm-title"><?= e(t('common.are_you_sure')) ?></h2>
    <p class="modal-text" data-confirm-text></p>
    <div class="modal-actions">
      <button type="submit" value="cancel" class="btn btn-secondary"><?= e(t('common.cancel')) ?></button>
      <button type="submit" value="ok" class="btn btn-primary" data-confirm-ok><?= e(t('common.confirm')) ?></button>
    </div>
  </form>
</dialog>
</body>
</html>
<?php
}

// ---------------------------------------------------------------------
// Sign-in pages
// ---------------------------------------------------------------------
function auth_start(string $title, string $eyebrow, string $heading, string $description, string $iconName = 'user-shield'): void
{
    $company = Settings::get('company_name', 'Mutya Rice Mill');
    $lang = I18n::lang();
    $returnTo = (string) ($_SERVER['REQUEST_URI'] ?? url('auth/login.php'));
    ?>
<!DOCTYPE html>
<html lang="<?= $lang === 'tl' ? 'tl' : 'en' ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#073b2c">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> · <?= e($company) ?></title>
<link rel="icon" href="<?= e(asset('public/assets/img/logo.png')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
<link rel="stylesheet" href="<?= e(asset('assets/css/auth.css')) ?>">
<script src="<?= e(asset('assets/js/app.js')) ?>" defer></script>
</head>
<body class="auth-page">
<main class="auth-shell">
  <header class="auth-header">
    <a class="auth-brand" href="<?= e(url('index.php')) ?>">
      <img src="<?= e(logo_url()) ?>" alt="">
      <span class="auth-brand-divider" aria-hidden="true"></span>
      <span class="auth-brand-copy"><strong><?= e($company) ?></strong><small><?= e(t('auth.tagline')) ?></small></span>
    </a>
    <nav class="auth-nav" aria-label="<?= e(t('nav.main_menu')) ?>">
      <a class="auth-nav-home" href="<?= e(url('index.php')) ?>"><?= icon('house') ?> <span><?= e(t('nav.home')) ?></span></a>
      <form method="post" action="<?= e(url('lang.php')) ?>" class="auth-lang" aria-label="<?= e(t('common.language')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="return" value="<?= e($returnTo) ?>">
        <button type="submit" name="lang" value="en" aria-pressed="<?= $lang === 'en' ? 'true' : 'false' ?>">EN</button>
        <button type="submit" name="lang" value="tl" aria-pressed="<?= $lang === 'tl' ? 'true' : 'false' ?>">TL</button>
      </form>
    </nav>
  </header>
  <div class="auth-layout">
    <section class="auth-hero" aria-label="<?= e($company) ?>">
      <div class="auth-hero-copy">
        <p class="auth-hero-eyebrow"><?= e(t('auth.hero_eyebrow')) ?></p>
        <h1><?= e(t('auth.hero_title_1')) ?><br><?= e(t('auth.hero_title_2')) ?> <span><?= e(t('auth.hero_title_3')) ?></span></h1>
        <p class="auth-hero-description"><?= e(t('auth.hero_desc')) ?></p>
        <ul class="auth-features">
          <li><?= icon('fingerprint') ?><span><strong><?= e(t('auth.f1_title')) ?></strong><small><?= e(t('auth.f1_text')) ?></small></span></li>
          <li><?= icon('money-check-dollar') ?><span><strong><?= e(t('auth.f2_title')) ?></strong><small><?= e(t('auth.f2_text')) ?></small></span></li>
          <li><?= icon('umbrella-beach') ?><span><strong><?= e(t('auth.f3_title')) ?></strong><small><?= e(t('auth.f3_text')) ?></small></span></li>
        </ul>
      </div>
    </section>
    <section class="auth-content" aria-labelledby="auth-title">
      <div class="auth-card">
        <div class="auth-card-icon"><?= icon($iconName) ?></div>
        <p class="auth-eyebrow"><?= e($eyebrow) ?></p>
        <h2 id="auth-title"><?= e($heading) ?></h2>
        <p class="auth-description"><?= e($description) ?></p>
<?php
    foreach (take_flashes() as $f) {
        $tone = $f['type'] === 'success' ? 'success' : ($f['type'] === 'info' ? 'info' : 'error');
        echo '<div class="auth-alert auth-alert-' . $tone . '" role="' . ($tone === 'error' ? 'alert' : 'status') . '">' . e($f['message']) . '</div>';
    }
}

function auth_end(): void
{
    ?>
      </div>
      <footer class="auth-footer">
        <?= icon('shield-halved') ?>
        <span><?= e(t('auth.secure_access')) ?></span>
        <span aria-hidden="true">·</span>
        <span>&copy; <?= date('Y') ?> <?= e(Settings::get('company_name', 'Mutya Rice Mill')) ?></span>
      </footer>
    </section>
  </div>
</main>
</body>
</html>
<?php
}

function auth_alert(string $tone, string $message): string
{
    $tone = in_array($tone, ['success', 'error', 'info'], true) ? $tone : 'error';
    return '<div class="auth-alert auth-alert-' . $tone . '" role="' . ($tone === 'error' ? 'alert' : 'status') . '">' . e($message) . '</div>';
}

/**
 * One field of a sign-in form.
 * $o: type, icon, value, attrs (array), error, help, side (HTML next to the label), toggle (bool, password eye)
 */
function auth_field(string $name, string $label, array $o = []): string
{
    $id = 'f-' . $name;
    $attrs = array_merge([
        'id' => $id,
        'name' => $name,
        'type' => $o['type'] ?? 'text',
        'class' => 'auth-input' . (!empty($o['toggle']) ? ' has-toggle' : ''),
        'value' => $o['value'] ?? '',
    ], $o['attrs'] ?? []);
    if (($attrs['type'] ?? '') === 'password') {
        unset($attrs['value']);
    }
    $error = (string) ($o['error'] ?? '');
    if ($error !== '') {
        $attrs['aria-invalid'] = 'true';
        $attrs['aria-describedby'] = 'err-' . $name;
    } elseif (!empty($o['help'])) {
        $attrs['aria-describedby'] = 'help-' . $name;
    }
    $html = '<div class="auth-field">';
    if (!empty($o['side'])) {
        $html .= '<div class="auth-field-label-row"><label for="' . e($id) . '">' . e($label) . '</label>' . $o['side'] . '</div>';
    } else {
        $html .= '<label for="' . e($id) . '">' . e($label) . '</label>';
    }
    $html .= '<div class="auth-input-wrap">' . icon((string) ($o['icon'] ?? 'pen')) . '<input';
    foreach ($attrs as $k => $v) {
        if ($v === false || $v === null) {
            continue;
        }
        $html .= ' ' . e($k) . ($v === true ? '' : '="' . e($v) . '"');
    }
    $html .= '>';
    if (!empty($o['toggle'])) {
        $html .= '<button type="button" class="auth-toggle-pw" data-toggle-password="' . e($id) . '" aria-pressed="false" aria-label="' . e(t('auth.show_password')) . '">' . icon('eye') . '</button>';
    }
    $html .= '</div>';
    if (!empty($o['help'])) {
        $html .= '<p class="auth-help" id="help-' . e($name) . '">' . e((string) $o['help']) . '</p>';
    }
    if ($error !== '') {
        $html .= '<p class="auth-field-error" id="err-' . e($name) . '">' . e($error) . '</p>';
    }
    return $html . '</div>';
}

/** Password rules shown under a new-password field (updated live by app.js). */
function auth_password_rules(string $listId): string
{
    return '<ul class="auth-checklist" id="' . e($listId) . '" aria-live="polite">'
        . '<li data-rule="length"><i class="fa-regular fa-circle" aria-hidden="true"></i>' . e(t('auth.rule_length')) . '</li>'
        . '<li data-rule="letter"><i class="fa-regular fa-circle" aria-hidden="true"></i>' . e(t('auth.rule_letter')) . '</li>'
        . '<li data-rule="digit"><i class="fa-regular fa-circle" aria-hidden="true"></i>' . e(t('auth.rule_digit')) . '</li>'
        . '</ul>';
}

/** Safe place to go after sign-in: only paths inside this app. */
function safe_return_path(?string $path): ?string
{
    if ($path === null || $path === '' || strlen($path) > 500) {
        return null;
    }
    $parts = parse_url($path);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user'])) {
        return null;
    }
    $p = (string) ($parts['path'] ?? '');
    $base = base_path() . '/';
    if ($p === '' || $p[0] !== '/' || str_starts_with($p, '//') || str_contains($p, '\\') || !str_starts_with($p, $base)) {
        return null;
    }
    $relative = substr($p, strlen($base));
    if (str_starts_with($relative, 'auth/') || str_contains($relative, '..')) {
        return null;
    }
    return $p . (isset($parts['query']) ? '?' . $parts['query'] : '');
}
