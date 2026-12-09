<?php
/**
 * Larger forms shared by more than one page.
 */
declare(strict_types=1);

/** Options of active shifts: id => "Name (7:00 AM – 4:00 PM)". */
function shift_options(): array
{
    $out = [];
    foreach (Schedule::shifts(true) as $s) {
        $out[(int) $s['id']] = $s['name'] . ' (' . fmt_time((string) $s['start_time']) . ' – ' . fmt_time((string) $s['end_time']) . ')';
    }
    return $out;
}

function station_options(bool $activeOnly = true): array
{
    $out = [];
    foreach (Employees::stations($activeOnly) as $s) {
        $out[(int) $s['id']] = (string) $s['name'];
    }
    return $out;
}

/** Weekday checkboxes (ISO 1 = Monday … 7 = Sunday). */
function rest_day_checkboxes(string $name, array $checked, array $errors = [], string $label = ''): string
{
    $html = '<fieldset class="field"><legend class="label">' . e($label !== '' ? $label : t('employees.rest_days')) . '</legend><div class="choice-grid" style="grid-template-columns:repeat(auto-fill,minmax(92px,1fr))">';
    for ($d = 1; $d <= 7; $d++) {
        $html .= '<label class="choice"><input type="checkbox" name="' . e($name) . '[]" value="' . $d . '"' . (in_array($d, $checked, true) ? ' checked' : '') . '><span>' . e(weekday_name($d, false)) . '</span></label>';
    }
    $html .= '</div><p class="field-help">' . e(t('employees.rest_days_help')) . '</p>' . field_error($errors, $name) . '</fieldset>';
    return $html;
}

/** Checkbox list of stations a person can also cover. */
function skill_checkboxes(array $checked): string
{
    $html = '<fieldset class="field"><legend class="label">' . e(t('employees.skills')) . ' ' . hint(t('employees.skills_help')) . '</legend><div class="choice-grid">';
    foreach (station_options() as $id => $name) {
        $html .= '<label class="choice"><input type="checkbox" name="skills[]" value="' . (int) $id . '"' . (in_array((int) $id, $checked, true) ? ' checked' : '') . '><span>' . e($name) . '</span></label>';
    }
    return $html . '</div></fieldset>';
}

/**
 * The employee record form (create and edit).
 * $v: current values. $opts: creating (bool), roles (list of role options), can_change_role (bool)
 */
function employee_form_fields(array $v, array $errors, array $opts): string
{
    $creating = !empty($opts['creating']);
    $roles = $opts['roles'] ?? [];
    $html = '<div class="form-section">'
        . '<h3 class="form-section-title">' . e(t('employees.section_person')) . '</h3>'
        . '<p class="form-section-text">' . e(t('employees.section_person_help')) . '</p>'
        . '<div class="form-grid">'
        . field_input('full_name', t('employees.full_name'), (string) ($v['full_name'] ?? ''), $errors, ['required' => true, 'maxlength' => '120', 'autocomplete' => 'off'])
        . field_input('email', t('employees.email'), (string) ($v['email'] ?? ''), $errors, ['type' => 'email', 'required' => true, 'maxlength' => '190', 'autocomplete' => 'off'], $creating ? t('employees.email_help_new') : t('employees.email_help_edit'))
        . field_input('phone', t('employees.phone'), (string) ($v['phone'] ?? ''), $errors, ['type' => 'tel', 'required' => true, 'maxlength' => '20', 'placeholder' => '09XX XXX XXXX'])
        . field_select('language', t('employees.language'), ['en' => 'English', 'tl' => 'Tagalog'], (string) ($v['language'] ?? 'tl'), $errors, [], t('employees.language_help'))
        . field_input('birth_date', t('employees.birth_date'), (string) ($v['birth_date'] ?? ''), $errors, ['type' => 'date'])
        . field_input('address', t('employees.address'), (string) ($v['address'] ?? ''), $errors, ['maxlength' => '255'])
        . '</div></div>';

    $html .= '<div class="form-section">'
        . '<h3 class="form-section-title">' . e(t('employees.section_work')) . '</h3>'
        . '<p class="form-section-text">' . e(t('employees.section_work_help')) . '</p>'
        . '<div class="form-grid">';
    if (count($roles) > 1 || !empty($opts['can_change_role'])) {
        $roleOptions = [];
        foreach ($roles as $r) {
            $roleOptions[$r] = role_label($r);
        }
        $html .= field_select('role', t('employees.role'), $roleOptions, (string) ($v['role'] ?? ($roles[0] ?? '')), $errors, ['required' => true], t('employees.role_help'));
    } elseif ($roles) {
        $html .= '<input type="hidden" name="role" value="' . e($roles[0]) . '">';
    }
    $html .= field_select('station_id', t('employees.station'), station_options(), (string) ($v['station_id'] ?? ''), $errors, ['required' => true], '', t('common.choose'))
        . field_input('start_date', t('employees.start_date'), (string) ($v['start_date'] ?? today()), $errors, ['type' => 'date', 'required' => true], t('employees.start_date_help'));
    if ($creating) {
        $html .= field_select('shift_id', t('employees.shift'), shift_options(), (string) ($v['shift_id'] ?? ''), $errors, ['required' => true], t('employees.shift_help'), t('common.choose'));
    }
    $html .= field_select('employment_type', t('employees.employment_type'), ['probationary' => t('employees.type_probationary'), 'regular' => t('employees.type_regular')], (string) ($v['employment_type'] ?? 'probationary'), $errors, [], t('employees.employment_type_help'))
        . '<div data-show-when="employment_type:probationary">'
        . field_input('regularization_date', t('employees.regularization_date'), (string) ($v['regularization_date'] ?? ''), $errors, ['type' => 'date'], t('employees.regularization_help', ['months' => Settings::int('probation_months')]))
        . '</div>'
        . field_input('device_user_id', t('employees.device_user_id'), (string) ($v['device_user_id'] ?? ''), $errors, ['inputmode' => 'numeric', 'maxlength' => '20', 'pattern' => '[0-9]*'], t('employees.device_user_id_help'))
        . '</div>';
    if ($creating) {
        $html .= '<div class="mt-4">' . rest_day_checkboxes('rest_days', array_map('intval', (array) ($v['rest_days'] ?? [7])), $errors) . '</div>';
    }
    $html .= '<div class="mt-4">' . skill_checkboxes(array_map('intval', (array) ($v['skills'] ?? []))) . '</div></div>';

    $html .= '<div class="form-section">'
        . '<h3 class="form-section-title">' . e(t('employees.section_emergency')) . '</h3>'
        . '<div class="form-grid">'
        . field_input('emergency_contact_name', t('employees.emergency_name'), (string) ($v['emergency_contact_name'] ?? ''), $errors, ['required' => true, 'maxlength' => '120'])
        . field_input('emergency_contact_phone', t('employees.emergency_phone'), (string) ($v['emergency_contact_phone'] ?? ''), $errors, ['type' => 'tel', 'required' => true, 'maxlength' => '20'])
        . '</div></div>';
    return $html;
}

/** Reads the employee form from POST. */
function employee_form_input(): array
{
    return [
        'full_name' => input('full_name'),
        'email' => input('email'),
        'phone' => input('phone'),
        'language' => input('language'),
        'role' => input('role'),
        'station_id' => input('station_id'),
        'shift_id' => input('shift_id'),
        'rest_days' => is_array($_POST['rest_days'] ?? null) ? $_POST['rest_days'] : [],
        'start_date' => input('start_date'),
        'employment_type' => input('employment_type'),
        'regularization_date' => input('regularization_date'),
        'emergency_contact_name' => input('emergency_contact_name'),
        'emergency_contact_phone' => input('emergency_contact_phone'),
        'device_user_id' => input('device_user_id'),
        'birth_date' => input('birth_date'),
        'address' => input('address'),
        'skills' => is_array($_POST['skills'] ?? null) ? $_POST['skills'] : [],
    ];
}

/**
 * Approve (all or part of the hours) or reject a pending overtime.
 * $ot: attendance row; $action: URL the form posts to.
 */
function ot_decide_form(array $ot, string $action): string
{
    $id = (int) $ot['id'];
    $hours = number_format((int) $ot['ot_minutes'] / 60, 2, '.', '');
    return '<form method="post" action="' . e($action) . '" class="row wrap" style="align-items:flex-end;gap:8px">' . csrf_field()
        . '<input type="hidden" name="action" value="ot_approve"><input type="hidden" name="id" value="' . $id . '">'
        . '<div style="width:120px">' . field_input('hours', t('attendance.ot_hours_to_pay'), $hours, [], ['type' => 'number', 'step' => '0.01', 'min' => '0.01', 'max' => $hours, 'required' => true, 'id' => 'f-oth-' . $id]) . '</div>'
        . '<button type="submit" class="btn btn-primary btn-sm">' . icon('check') . '<span>' . e(t('common.approve')) . '</span></button></form>'
        . '<details class="popover-form mt-2"><summary class="btn btn-secondary btn-sm">' . icon('xmark') . '<span>' . e(t('common.reject')) . '</span></summary>'
        . '<div class="popover-panel"><form method="post" action="' . e($action) . '">' . csrf_field()
        . '<input type="hidden" name="action" value="ot_reject"><input type="hidden" name="id" value="' . $id . '">'
        . field_textarea('note', t('attendance.reject_reason'), '', [], ['required' => true, 'minlength' => '3', 'maxlength' => '255', 'id' => 'f-otr-' . $id])
        . '<div class="btn-row mt-3"><button type="submit" class="btn btn-danger btn-sm">' . e(t('common.reject')) . '</button></div></form></div></details>';
}
