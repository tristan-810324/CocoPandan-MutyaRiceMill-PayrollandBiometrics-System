<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Settings (docs/system-flow.md 12.4, appendix A): company details, attendance rules, leave, payroll rates.
// Only the Owner can change these. Every change is written to the audit log by Settings::set.
$user = require_role('owner');

// Each field: label key, type, validation range (min, max) or pattern.
$fields = [
    'company' => [
        'company_name' => ['text', 2, 80],
        'company_address' => ['text', 0, 255],
        'company_phone' => ['text', 0, 30],
        'company_email' => ['email', 0, 190],
        'company_tin' => ['text', 0, 20],
    ],
    'attendance' => [
        'grace_minutes' => ['int', 0, 60],
        'ot_threshold_minutes' => ['int', 0, 120],
        'missing_close_hours' => ['int', 1, 12],
        'correction_window_hours' => ['int', 1, 168],
        'tardy_limit' => ['int', 1, 31],
        'daily_report_time' => ['time', 0, 0],
    ],
    'leave' => [
        'leave_owner_threshold_days' => ['int', 1, 30],
        'replacement_reply_hours' => ['int', 1, 72],
        'probation_months' => ['int', 1, 24],
    ],
    'pay' => [
        'salary_daily_cap' => ['float', 1, 100000],
        'ot_rate' => ['float', 1, 3],
        'night_diff_rate' => ['float', 0, 1],
        'rest_day_rate' => ['float', 1, 3],
        'regular_holiday_rate' => ['float', 1, 3],
        'special_holiday_rate' => ['float', 1, 3],
    ],
    'security' => [
        'session_minutes' => ['int', 5, 240],
        'invite_expiry_hours' => ['int', 1, 168],
    ],
];
$errors = [];

if (is_post()) {
    $values = [];
    foreach ($fields as $group => $items) {
        foreach ($items as $key => [$type, $min, $max]) {
            $raw = trim((string) ($_POST[$key] ?? ''));
            $ok = match ($type) {
                'text' => mb_strlen($raw) >= $min && mb_strlen($raw) <= $max,
                'email' => $raw === '' || (filter_var($raw, FILTER_VALIDATE_EMAIL) !== false && mb_strlen($raw) <= $max),
                'int' => ctype_digit($raw) && (int) $raw >= $min && (int) $raw <= $max,
                'float' => is_numeric($raw) && (float) $raw >= $min && (float) $raw <= $max,
                'time' => (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $raw),
                default => false,
            };
            if (!$ok) {
                $errors[$key] = t('settings.err_' . $type);
                continue;
            }
            $values[$key] = $raw;
        }
    }
    if ($errors === []) {
        foreach ($values as $key => $value) {
            Settings::set($key, $value, (int) $user['id']);
        }
        flash('success', t('settings.saved_ok'));
        redirect('owner/settings.php');
    }
}

$current = Settings::all();
$val = static function (string $key) use ($current, $errors): string {
    return isset($_POST[$key]) && $errors !== [] ? (string) $_POST[$key] : (string) ($current[$key] ?? '');
};

page_start([
    'title' => t('nav.settings'),
    'subtitle' => t('settings.subtitle'),
    'active' => 'settings',
    'user' => $user,
]);
?>
<?php if ($errors !== []): ?>
<?= alert('danger', t('settings.not_saved'), null, 'circle-exclamation') ?>
<?php endif; ?>
<form method="post" action="<?= e(url('owner/settings.php')) ?>" class="stack" novalidate>
  <?= csrf_field() ?>

<?php foreach ($fields as $group => $items): ?>
  <section class="card">
    <div class="card-head">
      <div>
        <p class="card-title"><?= e(t('settings.group_' . $group)) ?></p>
        <p class="card-sub"><?= e(t('settings.group_' . $group . '_help')) ?></p>
      </div>
    </div>
    <div class="card-body grid-2">
<?php foreach ($items as $key => [$type, $min, $max]):
        $inputType = $type === 'email' ? 'email' : ($type === 'time' ? 'time' : 'text');
        $attrs = $type === 'int' || $type === 'float' ? ['inputmode' => $type === 'int' ? 'numeric' : 'decimal'] : [];
        $help = in_array($type, ['int', 'float'], true) ? t('settings.range', ['min' => $min, 'max' => $max]) : '';
?>
      <?= field_input($key, t('settings.field_' . $key), $val($key), $errors, array_merge(['type' => $inputType, 'required' => $type !== 'email' && $type !== 'text' || $min > 0], $attrs), $help) ?>
<?php endforeach; ?>
    </div>
  </section>
<?php endforeach; ?>

  <div class="btn-row"><button type="submit" class="btn btn-primary"><?= icon('floppy-disk') ?><span><?= e(t('common.save_changes')) ?></span></button></div>
</form>
<?php page_end();
