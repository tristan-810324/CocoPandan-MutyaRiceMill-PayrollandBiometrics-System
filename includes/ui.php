<?php
/**
 * UI components shared by every portal: badges, buttons, empty states,
 * form fields, pagination. All output is escaped here.
 */
declare(strict_types=1);

function csrf_field(): string
{
    return Csrf::field();
}

function icon(string $name, string $extra = ''): string
{
    return '<i class="fa-solid fa-' . e($name) . ($extra ? ' ' . e($extra) : '') . '" aria-hidden="true"></i>';
}

/** tone: neutral | success | warning | danger | info | accent */
function badge(string $text, string $tone = 'neutral', ?string $iconName = null): string
{
    $tones = ['neutral', 'success', 'warning', 'danger', 'info', 'accent'];
    $tone = in_array($tone, $tones, true) ? $tone : 'neutral';
    return '<span class="badge badge-' . $tone . '">' . ($iconName ? icon($iconName) . ' ' : '') . e($text) . '</span>';
}

/** Badge for a known status value of a given kind (leave, account, payroll...). */
function status_badge(string $kind, string $status): string
{
    $tones = [
        'account' => ['invited' => 'info', 'active' => 'success', 'suspended' => 'warning', 'deactivated' => 'neutral'],
        'leave' => ['waiting_replacement' => 'warning', 'waiting_admin' => 'info', 'waiting_owner' => 'info', 'approved' => 'success', 'rejected' => 'danger', 'cancelled' => 'neutral'],
        'payroll' => ['open' => 'neutral', 'draft' => 'warning', 'submitted' => 'info', 'finalized' => 'accent', 'released' => 'success'],
        'request' => ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'cancelled' => 'neutral', 'paid' => 'success', 'declined' => 'danger', 'accepted' => 'success', 'expired' => 'neutral', 'withdrawn' => 'neutral', 'pending_partner' => 'warning', 'pending_admin' => 'info'],
        'holiday' => ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'],
        'day' => ['on_time' => 'success', 'late' => 'warning', 'missing_punch' => 'danger', 'absent' => 'danger', 'open' => 'info', 'complete' => 'success', 'on_leave' => 'accent', 'rest_day' => 'neutral', 'holiday' => 'accent', 'correction_pending' => 'info', 'admin_assisted' => 'warning', 'scheduled' => 'neutral', 'needs_review' => 'warning'],
        'device' => ['online' => 'success', 'offline' => 'warning', 'down' => 'danger', 'never' => 'neutral'],
        'coverage' => ['searching' => 'info', 'requested' => 'info', 'accepted' => 'success', 'none_found' => 'danger', 'not_needed' => 'neutral', 'gap_accepted' => 'warning', 'assigned' => 'success', 'released' => 'neutral'],
        'ot' => ['none' => 'neutral', 'pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'],
        'log' => ['ok' => 'success', 'warning' => 'warning', 'failed' => 'danger'],
    ];
    $tone = $tones[$kind][$status] ?? 'neutral';
    return badge(t('status.' . $kind . '.' . $status), $tone);
}

function button_link(string $href, string $label, string $variant = 'primary', ?string $iconName = null, string $extraClass = ''): string
{
    return '<a class="btn btn-' . e($variant) . ($extraClass ? ' ' . e($extraClass) : '') . '" href="' . e($href) . '">'
        . ($iconName ? icon($iconName) : '') . '<span>' . e($label) . '</span></a>';
}

function empty_state(string $iconName, string $title, string $text = '', string $actionHtml = ''): string
{
    return '<div class="empty-state">'
        . '<div class="empty-icon">' . icon($iconName) . '</div>'
        . '<p class="empty-title">' . e($title) . '</p>'
        . ($text !== '' ? '<p class="empty-text">' . e($text) . '</p>' : '')
        . ($actionHtml !== '' ? '<div class="empty-action">' . $actionHtml . '</div>' : '')
        . '</div>';
}

function avatar(array $user, string $size = 'md'): string
{
    $name = (string) ($user['full_name'] ?? '?');
    if (!empty($user['photo_path'])) {
        return '<img class="avatar avatar-' . e($size) . '" src="' . e(url('file.php', ['kind' => 'photo', 'id' => (int) $user['id']])) . '" alt="">';
    }
    return '<span class="avatar avatar-' . e($size) . '" aria-hidden="true">' . e(initials($name)) . '</span>';
}

/** Help tooltip: a small (i) with text shown on hover/focus. */
function hint(string $text): string
{
    return '<span class="hint" tabindex="0" role="note" aria-label="' . e($text) . '">' . icon('circle-info') . '<span class="hint-bubble">' . e($text) . '</span></span>';
}

// ---------------------------------------------------------------------
// Form fields. $errors is the array of field => message.
// ---------------------------------------------------------------------
function field_error(array $errors, string $name): string
{
    return isset($errors[$name]) ? '<p class="field-error" id="err-' . e($name) . '">' . icon('circle-exclamation') . ' ' . e($errors[$name]) . '</p>' : '';
}

function field_attrs(array $errors, string $name, array $attrs): string
{
    $out = '';
    if (isset($errors[$name])) {
        $attrs['aria-invalid'] = 'true';
        $attrs['aria-describedby'] = 'err-' . $name;
    }
    foreach ($attrs as $k => $v) {
        if ($v === false || $v === null) {
            continue;
        }
        $out .= ' ' . e($k) . ($v === true ? '' : '="' . e($v) . '"');
    }
    return $out;
}

function field_input(string $name, string $label, string $value = '', array $errors = [], array $attrs = [], string $help = ''): string
{
    $attrs = array_merge(['type' => 'text', 'id' => 'f-' . $name, 'name' => $name, 'value' => $value, 'class' => 'input'], $attrs);
    $required = !empty($attrs['required']);
    return '<div class="field">'
        . '<label class="label" for="' . e($attrs['id']) . '">' . e($label) . ($required ? ' <span class="req" aria-hidden="true">*</span>' : '') . '</label>'
        . '<input' . field_attrs($errors, $name, $attrs) . '>'
        . ($help !== '' ? '<p class="field-help">' . e($help) . '</p>' : '')
        . field_error($errors, $name)
        . '</div>';
}

function field_textarea(string $name, string $label, string $value = '', array $errors = [], array $attrs = [], string $help = ''): string
{
    $attrs = array_merge(['id' => 'f-' . $name, 'name' => $name, 'class' => 'input textarea', 'rows' => '3'], $attrs);
    $required = !empty($attrs['required']);
    return '<div class="field">'
        . '<label class="label" for="' . e($attrs['id']) . '">' . e($label) . ($required ? ' <span class="req" aria-hidden="true">*</span>' : '') . '</label>'
        . '<textarea' . field_attrs($errors, $name, $attrs) . '>' . e($value) . '</textarea>'
        . ($help !== '' ? '<p class="field-help">' . e($help) . '</p>' : '')
        . field_error($errors, $name)
        . '</div>';
}

/** $options: value => label */
function field_select(string $name, string $label, array $options, string $selected = '', array $errors = [], array $attrs = [], string $help = '', ?string $placeholder = null): string
{
    $attrs = array_merge(['id' => 'f-' . $name, 'name' => $name, 'class' => 'input select'], $attrs);
    $required = !empty($attrs['required']);
    $html = '<div class="field">'
        . '<label class="label" for="' . e($attrs['id']) . '">' . e($label) . ($required ? ' <span class="req" aria-hidden="true">*</span>' : '') . '</label>'
        . '<select' . field_attrs($errors, $name, $attrs) . '>';
    if ($placeholder !== null) {
        $html .= '<option value="">' . e($placeholder) . '</option>';
    }
    foreach ($options as $value => $text) {
        $html .= '<option value="' . e($value) . '"' . ((string) $value === $selected ? ' selected' : '') . '>' . e($text) . '</option>';
    }
    return $html . '</select>'
        . ($help !== '' ? '<p class="field-help">' . e($help) . '</p>' : '')
        . field_error($errors, $name)
        . '</div>';
}

function error_summary(array $errors): string
{
    if (!$errors) {
        return '';
    }
    $html = '<div class="alert alert-danger" role="alert" tabindex="-1" data-focus>' . icon('circle-exclamation')
        . '<div><p class="alert-title">' . e(t('form.fix_errors')) . '</p><ul>';
    foreach ($errors as $message) {
        $html .= '<li>' . e($message) . '</li>';
    }
    return $html . '</ul></div></div>';
}

function alert(string $tone, string $text, ?string $title = null, string $iconName = ''): string
{
    $icons = ['info' => 'circle-info', 'success' => 'circle-check', 'warning' => 'triangle-exclamation', 'danger' => 'circle-exclamation'];
    $iconName = $iconName ?: ($icons[$tone] ?? 'circle-info');
    return '<div class="alert alert-' . e($tone) . '">' . icon($iconName) . '<div>'
        . ($title ? '<p class="alert-title">' . e($title) . '</p>' : '')
        . '<p>' . e($text) . '</p></div></div>';
}

// ---------------------------------------------------------------------
// Pagination
// ---------------------------------------------------------------------
function page_number(): int
{
    return max(1, query_int('page', 1));
}

function pagination(int $total, int $perPage, int $page): string
{
    $pages = (int) max(1, ceil($total / max(1, $perPage)));
    if ($pages <= 1) {
        return '';
    }
    $html = '<nav class="pagination" aria-label="' . e(t('common.pagination')) . '">';
    $html .= '<span class="pagination-info">' . e(t('common.page_of', ['page' => $page, 'pages' => $pages, 'total' => $total])) . '</span><div class="pagination-links">';
    if ($page > 1) {
        $html .= '<a class="btn btn-secondary btn-sm" href="' . e(current_url_with(['page' => $page - 1])) . '">' . icon('chevron-left') . '<span>' . e(t('common.previous')) . '</span></a>';
    }
    if ($page < $pages) {
        $html .= '<a class="btn btn-secondary btn-sm" href="' . e(current_url_with(['page' => $page + 1])) . '"><span>' . e(t('common.next')) . '</span>' . icon('chevron-right') . '</a>';
    }
    return $html . '</div></nav>';
}

/** A form that posts one action, with optional confirm dialog. */
function action_form(string $action, array $hidden, string $label, string $variant = 'secondary', ?string $confirm = null, ?string $iconName = null, string $size = 'sm'): string
{
    $html = '<form method="post" action="' . e($action) . '" class="inline-form"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field();
    foreach ($hidden as $name => $value) {
        $html .= '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">';
    }
    return $html . '<button type="submit" class="btn btn-' . e($variant) . ($size ? ' btn-' . e($size) : '') . '">' . ($iconName ? icon($iconName) : '') . '<span>' . e($label) . '</span></button></form>';
}

/** Name of a leave type in the current language. */
function leave_type_name(array $row, string $prefix = ''): string
{
    $key = I18n::lang() === 'tl' ? $prefix . 'name_tl' : $prefix . 'name_en';
    return (string) ($row[$key] ?? $row[$prefix . 'name_en'] ?? '');
}

function weekday_name(int $isoDay, bool $short = true): string
{
    return t(($short ? 'day.short.' : 'day.long.') . $isoDay);
}

/** Leave credits as progress bars. $balances from Leave::balances(). */
function leave_balance_list(array $balances, bool $compact = false): string
{
    $html = '<div class="stack' . ($compact ? '-sm' : '') . '">';
    $shown = 0;
    foreach ($balances as $b) {
        $type = $b['type'];
        if ($b['available'] === null) {
            continue; // unpaid leave has no credits
        }
        if ($compact && $b['credited'] <= 0 && $b['used'] <= 0 && $b['pending'] <= 0) {
            continue;
        }
        $shown++;
        $credited = (float) $b['credited'];
        $left = (float) $b['available'];
        $pct = $credited > 0 ? (int) round(min(100, max(0, $left / $credited * 100))) : 0;
        $tone = $pct <= 20 ? ' danger' : ($pct <= 50 ? ' warning' : '');
        $meta = t('leave.balance_meta', ['used' => num($b['used']), 'pending' => num($b['pending'])]);
        $html .= '<div class="balance">'
            . '<div class="balance-head"><span>' . e(Leave::typeName($type)) . '</span><span>' . e(t('leave.days_left', ['left' => num($left), 'total' => num($credited)])) . '</span></div>'
            . '<div class="progress' . $tone . '" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $pct . '" aria-label="' . e(Leave::typeName($type)) . '"><span style="width:' . $pct . '%"></span></div>'
            . (($b['used'] > 0 || $b['pending'] > 0) ? '<p class="tiny muted">' . e($meta) . '</p>' : '')
            . '</div>';
    }
    if ($shown === 0) {
        return '<p class="muted small">' . e(t('leave.no_credits_yet')) . '</p>';
    }
    return $html . '</div>';
}

/** Small "shift name · 7:00 AM – 4:00 PM" text. */
function shift_text(?array $shift): string
{
    if ($shift === null) {
        return t('schedule.no_shift');
    }
    return (string) $shift['name'] . ' · ' . fmt_time((string) $shift['start_time']) . ' – ' . fmt_time((string) $shift['end_time']);
}

/** Compact hours for grids: "7AM–4PM", "6:30AM–3PM". */
function shift_hours_short(array $shift): string
{
    $fmt = static function (string $time): string {
        $ts = strtotime($time);
        return date((int) date('i', $ts) === 0 ? 'gA' : 'g:iA', $ts);
    };
    return $fmt((string) $shift['start_time']) . '–' . $fmt((string) $shift['end_time']);
}

/** URL of the company logo (custom upload or the default). */
function logo_url(): string
{
    $logo = Settings::get('company_logo');
    if (str_starts_with($logo, 'branding/')) {
        $path = Upload::absolute($logo);
        if ($path !== null) {
            return url('file.php', ['kind' => 'logo', 'v' => (string) filemtime($path)]);
        }
    }
    return asset('public/assets/img/logo.png');
}
