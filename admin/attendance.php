<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Attendance: daily table, exception queue, corrections, overtime,
// device status and "Record attendance (device down)".
// Admin edits and decides for staff; the Owner views all and decides the items of Admins.
$user = require_role('admin', 'owner');
$isAdmin = $user['role'] === 'admin';
$me = (int) $user['id'];
$today = today();

if (is_post()) {
    $action = input('action');
    $err = null;
    $ok = null;
    switch ($action) {
        case 'assisted':
            if (!$isAdmin) {
                abort(403);
            }
            $reason = trim(input('reason'));
            $time = str_replace('T', ' ', input('punch_at'));
            if (mb_strlen($reason) < 5) {
                $err = 'attendance.err_reason';
                break;
            }
            $res = Attendance::recordAssisted($me, input_int('user_id'), input('punch_type'), $time, input_int('device_id'), mb_substr($reason, 0, 255));
            if ($res['ok']) {
                $ok = 'attendance.assisted_saved';
            } else {
                $err = (string) $res['error'];
            }
            break;
        case 'correction_approve':
        case 'correction_reject':
            $err = Attendance::decideCorrection($me, input_int('id'), $action === 'correction_approve', input('note'));
            $ok = $action === 'correction_approve' ? 'attendance.correction_approved' : 'attendance.correction_rejected';
            break;
        case 'ot_approve':
        case 'ot_reject':
            $hours = input_decimal('hours');
            $minutes = $hours !== null ? (int) round((float) $hours * 60) : 0;
            $err = Attendance::decideOvertime($me, input_int('id'), $action === 'ot_approve', $minutes, input('note'));
            $ok = $action === 'ot_approve' ? 'attendance.ot_approved' : 'attendance.ot_rejected';
            break;
        case 'edit_punch':
            if (!$isAdmin) {
                abort(403);
            }
            $uid = input_int('user_id');
            $date = input('date');
            $emp = DB::one('SELECT start_date, last_day FROM employees WHERE user_id = ?', [$uid]);
            if (!valid_date($date) || $date > $today || $emp === null || (string) $emp['start_date'] > $date || ($emp['last_day'] !== null && (string) $emp['last_day'] < $date)) {
                $err = 'attendance.err_not_employed';
                break;
            }
            if ($uid === $me) {
                $err = 'attendance.err_own_entry';
                break;
            }
            if (Attendance::locked($date)) {
                $err = 'attendance.err_locked';
                break;
            }
            $att = Attendance::row($uid, $date);
            $clock = input('clock');
            $err = Attendance::adminEdit($me, (int) $att['id'], input('punch_type'), $clock === '' ? null : $clock, input('reason'));
            $ok = 'attendance.edit_saved';
            break;
        case 'mark_reviewed':
            if (!$isAdmin) {
                abort(403);
            }
            $err = Attendance::markReviewed($me, input_int('id'));
            $ok = 'attendance.reviewed';
            break;
        case 'device_down':
            if (!$isAdmin) {
                abort(403);
            }
            $err = Devices::markDown($me, input_int('device_id'), mb_substr(trim(input('note')), 0, 255));
            $ok = 'devices.marked_down';
            break;
        default:
            $err = 'common.err_not_found';
    }
    flash($err === null ? 'success' : 'error', t($err ?? (string) $ok));
    redirect_back('admin/attendance.php');
}

// ---------------------------------------------------------------------
// Queues (counts for the tabs)
// ---------------------------------------------------------------------
$corrections = DB::all(
    "SELECT c.*, u.full_name, u.role, e.employee_code, a.time_in, a.lunch_out, a.lunch_in, a.time_out
     FROM attendance_corrections c
     JOIN users u ON u.id = c.user_id
     LEFT JOIN employees e ON e.user_id = c.user_id
     LEFT JOIN attendance a ON a.user_id = c.user_id AND a.work_date = c.work_date
     WHERE c.status = 'pending' ORDER BY c.created_at"
);
$overtime = DB::all(
    "SELECT a.*, u.full_name, u.role, e.employee_code, sh.name AS shift_name
     FROM attendance a
     JOIN users u ON u.id = a.user_id
     LEFT JOIN employees e ON e.user_id = a.user_id
     LEFT JOIN shifts sh ON sh.id = a.shift_id
     WHERE a.ot_status = 'pending' ORDER BY a.work_date, u.full_name"
);
$exceptions = DB::all(
    "SELECT a.*, u.full_name, u.role, e.employee_code,
            (SELECT COUNT(*) FROM attendance_corrections c WHERE c.user_id = a.user_id AND c.work_date = a.work_date AND c.status = 'pending') AS pending_corrections
     FROM attendance a
     JOIN users u ON u.id = a.user_id
     LEFT JOIN employees e ON e.user_id = a.user_id
     WHERE (a.needs_review = 1 OR a.status = 'missing_punch') AND a.work_date >= ?
     ORDER BY a.work_date DESC, u.full_name",
    [add_days($today, -30)]
);
$decidable = static fn (array $row): bool => Attendance::canDecide($me, (int) $row['user_id']);
$myCorrections = array_values(array_filter($corrections, $decidable));
$myOvertime = array_values(array_filter($overtime, $decidable));

$tab = query('tab');
if (!in_array($tab, ['daily', 'exceptions', 'corrections', 'overtime', 'day'], true)) {
    $tab = 'daily';
}

// Active punch sources of many days: [attendance_id][type] => source
$sourcesFor = static function (array $attIds): array {
    $out = [];
    if (!$attIds) {
        return $out;
    }
    foreach (DB::all(
        'SELECT attendance_id, punch_type, source FROM attendance_punches WHERE is_active = 1 AND attendance_id IN (' . DB::placeholders(count($attIds)) . ')',
        array_values($attIds)
    ) as $p) {
        $out[(int) $p['attendance_id']][(string) $p['punch_type']] = (string) $p['source'];
    }
    return $out;
};
// A punch time, with "+1" when it falls on the next calendar day (night shift)
$punchHtml = static function (?string $time, string $workDate, ?string $source): string {
    if ($time === null) {
        return '<span class="subtle">—</span>';
    }
    $html = '<span class="tabular">' . e(fmt_time($time)) . '</span>';
    if (substr($time, 0, 10) !== $workDate) {
        $html .= ' <small class="muted">+1</small>';
    }
    $icons = ['admin_assisted' => ['hand', 'attendance.source_admin_assisted'], 'correction' => ['pen-to-square', 'attendance.source_correction'], 'admin_edit' => ['user-pen', 'attendance.source_admin_edit']];
    if ($source !== null && isset($icons[$source])) {
        $html .= ' <span class="text-warning" title="' . e(t($icons[$source][1])) . '">' . icon($icons[$source][0]) . '</span>';
    }
    return $html;
};

// ---------------------------------------------------------------------
// Daily table data (one date for everyone, or one person for a range)
// ---------------------------------------------------------------------
$personId = query_int('user');
$person = null;
$rows = [];
$stats = [];
$date = $today;
$from = $to = $today;
$stationFilter = query_int('station');
$statusFilter = query('status');
$q = mb_substr(trim(query('q')), 0, 80);

if ($tab === 'daily') {
    if ($personId > 0) {
        $person = DB::one(
            "SELECT u.id, u.full_name, u.role, e.employee_code, e.start_date, e.last_day, s.name AS station_name
             FROM users u JOIN employees e ON e.user_id = u.id LEFT JOIN stations s ON s.id = e.station_id
             WHERE u.id = ? AND u.role IN ('admin','finance','employee')",
            [$personId]
        );
        if ($person === null) {
            flash('error', t('common.err_not_found'));
            redirect('admin/attendance.php');
        }
        $from = valid_date(query('from')) ? query('from') : add_days($today, -13);
        $to = valid_date(query('to')) ? query('to') : $today;
        if ($to > $today) {
            $to = $today;
        }
        if ($from > $to) {
            $from = $to;
        }
        if (minutes_between($from . ' 00:00:00', $to . ' 00:00:00') > 92 * 1440) {
            $from = add_days($to, -92); // at most about 3 months at once
        }
        $book = Schedule::load([$personId], $from, $to);
        $atts = [];
        foreach (DB::all('SELECT * FROM attendance WHERE user_id = ? AND work_date BETWEEN ? AND ?', [$personId, $from, $to]) as $a) {
            $atts[(string) $a['work_date']] = $a;
        }
        foreach (array_reverse(date_range($from, $to)) as $d) {
            $day = $book->day($personId, $d);
            if (!$day['employed']) {
                continue;
            }
            $a = $atts[$d] ?? null;
            $rows[] = ['date' => $d, 'user' => $person, 'day' => $day, 'att' => $a, 'status' => Attendance::dayStatus($a, $day)];
        }
    } else {
        $date = valid_date(query('date')) ? query('date') : $today;
        if ($date > $today) {
            $date = $today;
        }
        $ids = Schedule::staffIds($date, $date);
        $atts = [];
        foreach (DB::all('SELECT * FROM attendance WHERE work_date = ?', [$date]) as $a) {
            $atts[(int) $a['user_id']] = $a;
            if (!in_array((int) $a['user_id'], $ids, true)) {
                $ids[] = (int) $a['user_id'];
            }
        }
        $people = [];
        if ($ids) {
            foreach (DB::all(
                'SELECT u.id, u.full_name, u.role, u.status, e.employee_code, e.station_id, s.name AS station_name
                 FROM users u JOIN employees e ON e.user_id = u.id LEFT JOIN stations s ON s.id = e.station_id
                 WHERE u.id IN (' . DB::placeholders(count($ids)) . ') ORDER BY s.name IS NULL, s.name, u.full_name',
                $ids
            ) as $p) {
                $people[(int) $p['id']] = $p;
            }
        }
        $book = Schedule::load(array_keys($people), $date, $date);
        $now = now();
        $stats = ['scheduled' => 0, 'present' => 0, 'late' => 0, 'absent' => 0, 'not_in' => 0, 'on_leave' => 0, 'missing_punch' => 0];
        foreach ($people as $uid => $p) {
            $day = $book->day($uid, $date);
            $a = $atts[$uid] ?? null;
            if (!$day['employed'] && $a === null) {
                continue;
            }
            $status = Attendance::dayStatus($a, $day);
            if ($status === 'scheduled' && $day['scheduled'] && (string) $day['start'] < $now) {
                $status = 'not_in'; // shift started, no punch yet
            }
            if (Schedule::isWorkday($day) && !$day['on_leave_full']) {
                $stats['scheduled']++;
            }
            if ($a !== null && $a['time_in'] !== null) {
                $stats['present']++;
            }
            if ($a !== null && (int) $a['late_minutes'] > 0) {
                $stats['late']++;
            }
            if ($status === 'absent') {
                $stats['absent']++;
            }
            if ($status === 'not_in' && !$day['holiday']) {
                $stats['not_in']++;
            }
            if ($day['on_leave_full']) {
                $stats['on_leave']++;
            }
            if ($status === 'missing_punch') {
                $stats['missing_punch']++;
            }
            // Filters
            $home = $day['station_id'] !== null ? (int) $day['station_id'] : ($p['station_id'] !== null ? (int) $p['station_id'] : 0);
            if ($stationFilter > 0 && $home !== $stationFilter) {
                continue;
            }
            if ($q !== '' && mb_stripos((string) $p['full_name'], $q) === false && mb_stripos((string) $p['employee_code'], $q) === false) {
                continue;
            }
            $present = $a !== null && $a['time_in'] !== null;
            $match = [
                '' => true,
                'present' => $present,
                'late' => $a !== null && (int) $a['late_minutes'] > 0,
                'absent' => $status === 'absent',
                'not_in' => $status === 'not_in',
                'on_leave' => $day['on_leave_full'],
                'missing_punch' => $status === 'missing_punch',
                'needs_review' => $status === 'needs_review',
                'off' => !$day['scheduled'] && !$present,
            ];
            if (!($match[$statusFilter] ?? true)) {
                continue;
            }
            $rows[] = ['date' => $date, 'user' => $p, 'day' => $day, 'att' => $a, 'status' => $status];
        }
        // People who should be in first, then the rest
        $order = ['not_in' => 0, 'needs_review' => 1, 'missing_punch' => 2, 'absent' => 3, 'late' => 4, 'open' => 5, 'on_time' => 6, 'scheduled' => 7, 'on_leave' => 8, 'holiday' => 9, 'rest_day' => 10];
        usort($rows, static function ($x, $y) use ($order): int {
            return [$order[$x['status']] ?? 20, (string) $x['user']['full_name']] <=> [$order[$y['status']] ?? 20, (string) $y['user']['full_name']];
        });
    }

    // Excel export of what is shown
    if (query('export') === 'xlsx') {
        $out = [];
        foreach ($rows as $r) {
            $a = $r['att'];
            $out[] = [
                $r['date'], $r['user']['employee_code'] ?? '', $r['user']['full_name'], $r['day']['shift'] ? $r['day']['shift']['name'] : '',
                $a && $a['time_in'] ? date('Y-m-d H:i', strtotime((string) $a['time_in'])) : '',
                $a && $a['lunch_out'] ? date('Y-m-d H:i', strtotime((string) $a['lunch_out'])) : '',
                $a && $a['lunch_in'] ? date('Y-m-d H:i', strtotime((string) $a['lunch_in'])) : '',
                $a && $a['time_out'] ? date('Y-m-d H:i', strtotime((string) $a['time_out'])) : '',
                $a ? (int) $a['late_minutes'] : 0, $a ? (int) $a['undertime_minutes'] : 0, $a ? round((int) $a['worked_minutes'] / 60, 2) : 0,
                $a ? round((int) $a['ot_minutes'] / 60, 2) : 0, $a ? t('status.ot.' . $a['ot_status']) : '',
                $r['status'] === 'not_in' ? t('attendance.not_in_yet') : t('status.day.' . $r['status']),
            ];
        }
        Audit::log('report.exported', 'Attendance exported (' . ($person ? $person['full_name'] . ' ' . $from . ' to ' . $to : $date) . ')', null, null, 'ok', ['report' => 'attendance']);
        Xlsx::download('attendance-' . ($person ? $person['employee_code'] . '-' . $from . '-' . $to : $date) . '.xlsx', t('nav.attendance'), [
            ['label' => t('attendance.date'), 'width' => 12], ['label' => t('employees.code')], ['label' => t('employees.full_name'), 'width' => 26], ['label' => t('employees.shift')],
            ['label' => t('punch.time_in'), 'width' => 17], ['label' => t('punch.lunch_out'), 'width' => 17], ['label' => t('punch.lunch_in'), 'width' => 17], ['label' => t('punch.time_out'), 'width' => 17],
            ['label' => t('attendance.late_min'), 'type' => 'int'], ['label' => t('attendance.undertime_min'), 'type' => 'int'], ['label' => t('attendance.worked_hours'), 'type' => 'number'],
            ['label' => t('attendance.ot_hours'), 'type' => 'number'], ['label' => t('attendance.ot_status')], ['label' => t('attendance.status')],
        ], $out);
    }
}

// Devices (panel on the daily tab and the assisted-entry form)
$devices = DB::all('SELECT d.*, s.name AS station_name FROM devices d LEFT JOIN stations s ON s.id = d.station_id WHERE d.is_active = 1 ORDER BY d.name');

$tabLink = static fn (string $t, array $extra = []): string => url('admin/attendance.php', array_merge(['tab' => $t === 'daily' ? null : $t], $extra));
$actions = '';
if ($tab === 'daily') {
    $actions .= button_link(current_url_with(['export' => 'xlsx']), t('common.export_excel'), 'secondary', 'file-excel');
}
if ($isAdmin) {
    $actions .= button_link(url('admin/devices.php'), t('nav.devices'), 'secondary', 'microchip');
}

page_start(['title' => t('attendance.title'), 'subtitle' => t('attendance.subtitle'), 'active' => 'attendance', 'user' => $user, 'actions' => $actions]);
?>
<nav class="tabs" aria-label="<?= e(t('attendance.sections')) ?>">
  <a class="tab" href="<?= e($tabLink('daily')) ?>"<?= $tab === 'daily' || $tab === 'day' ? ' aria-current="page"' : '' ?>><?= icon('calendar-day') ?><?= e(t('attendance.tab_daily')) ?></a>
  <a class="tab" href="<?= e($tabLink('exceptions')) ?>"<?= $tab === 'exceptions' ? ' aria-current="page"' : '' ?>><?= icon('triangle-exclamation') ?><?= e(t('attendance.tab_exceptions')) ?><?php if ($exceptions): ?> <span class="count<?= $isAdmin ? ' hot' : '' ?>"><?= count($exceptions) ?></span><?php endif; ?></a>
  <a class="tab" href="<?= e($tabLink('corrections')) ?>"<?= $tab === 'corrections' ? ' aria-current="page"' : '' ?>><?= icon('pen-to-square') ?><?= e(t('attendance.tab_corrections')) ?><?php if ($myCorrections): ?> <span class="count hot"><?= count($myCorrections) ?></span><?php endif; ?></a>
  <a class="tab" href="<?= e($tabLink('overtime')) ?>"<?= $tab === 'overtime' ? ' aria-current="page"' : '' ?>><?= icon('business-time') ?><?= e(t('attendance.tab_overtime')) ?><?php if ($myOvertime): ?> <span class="count hot"><?= count($myOvertime) ?></span><?php endif; ?></a>
</nav>

<?php if ($tab === 'daily'): ?>
<?php if ($myCorrections || $myOvertime || ($isAdmin && $exceptions)): ?>
  <div class="action-bar mb-4" role="region" aria-label="<?= e(t('attendance.needs_action')) ?>">
    <span class="action-bar-title"><?= icon('bell') ?> <?= e(t('attendance.needs_action')) ?></span>
    <?php if ($isAdmin && $exceptions): ?><a class="chip warning" href="<?= e($tabLink('exceptions')) ?>"><?= icon('triangle-exclamation') ?> <?= e(t('attendance.chip_exceptions', ['count' => count($exceptions)])) ?></a><?php endif; ?>
    <?php if ($myCorrections): ?><a class="chip info" href="<?= e($tabLink('corrections')) ?>"><?= icon('pen-to-square') ?> <?= e(t('attendance.chip_corrections', ['count' => count($myCorrections)])) ?></a><?php endif; ?>
    <?php if ($myOvertime): ?><a class="chip accent" href="<?= e($tabLink('overtime')) ?>"><?= icon('business-time') ?> <?= e(t('attendance.chip_overtime', ['count' => count($myOvertime)])) ?></a><?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($person === null): ?>
<section class="card mb-4">
  <div class="card-head">
    <div><h2 class="card-title"><?= icon('microchip') ?> <?= e(t('attendance.devices_title')) ?></h2><p class="card-sub"><?= e(t('attendance.devices_help')) ?></p></div>
  </div>
  <?php if (!$devices): ?>
    <?= empty_state('microchip', t('attendance.no_devices'), t('attendance.no_devices_text'), $isAdmin ? button_link(url('admin/devices.php'), t('devices.add'), 'primary', 'plus') : '') ?>
  <?php else: ?>
  <ul class="list">
<?php foreach ($devices as $d):
        $st = Devices::status($d); ?>
    <li class="list-item">
      <span class="list-icon <?= $st === 'online' ? '' : ($st === 'down' ? 'danger' : 'warning') ?>"><?= icon('fingerprint') ?></span>
      <div class="list-main">
        <p class="list-title"><?= e($d['name']) ?> <?= status_badge('device', $st) ?></p>
        <p class="list-sub"><?= e($d['station_name'] ?? '—') ?> · <?= e(t('devices.last_heartbeat')) ?>: <?= e($d['last_heartbeat_at'] ? time_ago((string) $d['last_heartbeat_at']) : t('devices.never')) ?> · <?= e(t('devices.last_punch')) ?>: <?= e($d['last_punch_at'] ? time_ago((string) $d['last_punch_at']) : t('devices.never')) ?></p>
      </div>
      <?php if ($isAdmin && (int) $d['is_down'] === 0): ?>
      <div class="list-side">
        <details class="popover-form">
          <summary class="btn btn-ghost btn-sm"><?= icon('plug-circle-xmark') ?><span><?= e(t('devices.mark_down')) ?></span></summary>
          <div class="popover-panel">
            <form method="post" action="<?= e(url('admin/attendance.php')) ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="device_down"><input type="hidden" name="device_id" value="<?= (int) $d['id'] ?>">
              <p class="small muted mb-2"><?= e(t('devices.mark_down_help')) ?></p>
              <?= field_textarea('note', t('devices.down_note'), '', [], ['maxlength' => '255', 'id' => 'f-down-' . (int) $d['id'], 'rows' => '2']) ?>
              <div class="btn-row mt-3"><button type="submit" class="btn btn-danger btn-sm"><?= e(t('devices.mark_down')) ?></button></div>
            </form>
          </div>
        </details>
      </div>
      <?php endif; ?>
    </li>
<?php endforeach; ?>
  </ul>
  <?php endif; ?>
<?php if ($isAdmin && $devices):
    $staffOptions = [];
    foreach (DB::all(
        "SELECT u.id, u.full_name, e.employee_code FROM users u JOIN employees e ON e.user_id = u.id
         WHERE u.role IN ('admin','finance','employee') AND u.status IN ('active','invited','suspended') AND u.id <> ?
           AND e.start_date <= ? AND (e.last_day IS NULL OR e.last_day >= ?) ORDER BY u.full_name",
        [$me, $today, add_days($today, -1)]
    ) as $s) {
        $staffOptions[(int) $s['id']] = $s['full_name'] . ' (' . $s['employee_code'] . ')';
    }
    $deviceOptions = [];
    foreach ($devices as $d) {
        $deviceOptions[(int) $d['id']] = $d['name'] . ' — ' . t('status.device.' . Devices::status($d));
    } ?>
  <div class="card-body" style="border-top:1px solid var(--line-2)">
    <details class="disclosure">
      <summary><?= icon('hand') ?> <?= e(t('attendance.assisted_title')) ?></summary>
      <div class="disclosure-body">
        <?= alert('warning', t('attendance.assisted_rule', ['minutes' => Settings::int('device_heartbeat_minutes'), 'idle' => Settings::int('device_idle_minutes')]), t('attendance.assisted_rule_title')) ?>
        <form method="post" action="<?= e(url('admin/attendance.php')) ?>" class="mt-3" novalidate>
          <?= csrf_field() ?><input type="hidden" name="action" value="assisted">
          <div class="form-grid">
            <?= field_select('user_id', t('attendance.employee'), $staffOptions, '', [], ['required' => true, 'id' => 'f-as-user'], '', t('common.choose')) ?>
            <?= field_select('punch_type', t('attendance.punch_type'), ['time_in' => t('punch.time_in'), 'lunch_out' => t('punch.lunch_out'), 'lunch_in' => t('punch.lunch_in'), 'time_out' => t('punch.time_out')], 'time_in', [], ['required' => true, 'id' => 'f-as-type']) ?>
            <?= field_input('punch_at', t('attendance.punch_time'), date('Y-m-d\TH:i'), [], ['type' => 'datetime-local', 'required' => true, 'max' => date('Y-m-d\TH:i', time() + 60), 'min' => date('Y-m-d\TH:i', time() - 12 * 3600), 'id' => 'f-as-time'], t('attendance.punch_time_help')) ?>
            <?= field_select('device_id', t('attendance.device'), $deviceOptions, '', [], ['required' => true, 'id' => 'f-as-device']) ?>
            <div class="span-2"><?= field_textarea('reason', t('attendance.assisted_reason'), '', [], ['required' => true, 'minlength' => '5', 'maxlength' => '255', 'rows' => '2', 'id' => 'f-as-reason', 'placeholder' => t('attendance.assisted_reason_placeholder')]) ?></div>
          </div>
          <div class="btn-row mt-3"><button type="submit" class="btn btn-primary" data-confirm="<?= e(t('attendance.assisted_confirm')) ?>"><?= icon('check') ?><span><?= e(t('attendance.assisted_save')) ?></span></button></div>
        </form>
      </div>
    </details>
  </div>
<?php endif; ?>
</section>
<?php endif; ?>

<?php if ($person !== null): ?>
  <div class="card mb-4"><div class="card-body row wrap between">
    <div class="cell-user"><?= avatar($person, 'md') ?><div><a href="<?= e(url('admin/employee.php', ['id' => (int) $person['id']])) ?>"><strong><?= e($person['full_name']) ?></strong></a><small><?= e(($person['employee_code'] ?? '—') . ' · ' . ($person['station_name'] ?? '—')) ?></small></div></div>
    <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/attendance.php')) ?>"><?= icon('xmark') ?><span><?= e(t('attendance.show_everyone')) ?></span></a>
  </div></div>
  <form method="get" class="filters">
    <input type="hidden" name="user" value="<?= (int) $person['id'] ?>">
    <?= field_input('from', t('common.from'), $from, [], ['type' => 'date', 'max' => $today]) ?>
    <?= field_input('to', t('common.to'), $to, [], ['type' => 'date', 'max' => $today, 'data-min-from' => 'f-from']) ?>
    <button type="submit" class="btn btn-secondary"><?= icon('filter') ?><span><?= e(t('common.apply')) ?></span></button>
  </form>
<?php else: ?>
  <div class="stats stats-compact mb-4">
    <div class="stat"><span class="stat-icon"><?= icon('user-clock') ?></span><div><p class="stat-label"><?= e(t('attendance.stat_scheduled')) ?></p><p class="stat-value"><?= (int) $stats['scheduled'] ?></p></div></div>
    <div class="stat"><span class="stat-icon"><?= icon('user-check') ?></span><div><p class="stat-label"><?= e(t('attendance.stat_present')) ?></p><p class="stat-value"><?= (int) $stats['present'] ?></p></div></div>
    <div class="stat"><span class="stat-icon warning"><?= icon('clock') ?></span><div><p class="stat-label"><?= e(t('attendance.stat_late')) ?></p><p class="stat-value"><?= (int) $stats['late'] ?></p></div></div>
    <?php if ($date === $today): ?>
    <div class="stat"><span class="stat-icon info"><?= icon('hourglass-half') ?></span><div><p class="stat-label"><?= e(t('attendance.stat_not_in')) ?></p><p class="stat-value"><?= (int) $stats['not_in'] ?></p></div></div>
    <?php endif; ?>
    <div class="stat"><span class="stat-icon danger"><?= icon('user-xmark') ?></span><div><p class="stat-label"><?= e(t('attendance.stat_absent')) ?></p><p class="stat-value"><?= (int) $stats['absent'] ?></p></div></div>
    <div class="stat"><span class="stat-icon accent"><?= icon('umbrella-beach') ?></span><div><p class="stat-label"><?= e(t('attendance.stat_on_leave')) ?></p><p class="stat-value"><?= (int) $stats['on_leave'] ?></p></div></div>
  </div>
  <form method="get" class="filters" role="search">
    <?= field_input('date', t('attendance.date'), $date, [], ['type' => 'date', 'max' => $today, 'data-autosubmit' => true]) ?>
    <div class="field grow">
      <label class="label" for="f-q"><?= e(t('common.search')) ?></label>
      <div class="search-input"><?= icon('magnifying-glass') ?><input id="f-q" class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('attendance.search_placeholder')) ?>"></div>
    </div>
    <?= field_select('station', t('employees.station'), station_options(false), (string) ($stationFilter ?: ''), [], ['data-autosubmit' => true], '', t('common.all')) ?>
    <?= field_select('status', t('attendance.status'), [
        'not_in' => t('attendance.filter_not_in'), 'present' => t('attendance.filter_present'), 'late' => t('status.day.late'), 'absent' => t('status.day.absent'),
        'missing_punch' => t('status.day.missing_punch'), 'needs_review' => t('status.day.needs_review'), 'on_leave' => t('status.day.on_leave'), 'off' => t('attendance.filter_off'),
    ], $statusFilter, [], ['data-autosubmit' => true], '', t('common.all')) ?>
    <button type="submit" class="btn btn-secondary"><?= icon('filter') ?><span><?= e(t('common.apply')) ?></span></button>
    <?php if ($q !== '' || $stationFilter || $statusFilter !== '' || $date !== $today): ?><a class="btn btn-ghost" href="<?= e(url('admin/attendance.php')) ?>"><?= e(t('common.clear')) ?></a><?php endif; ?>
  </form>
<?php endif; ?>

<div class="card">
<?php if (!$rows): ?>
  <?= empty_state('calendar-day', t('attendance.none_title'), $q !== '' || $stationFilter || $statusFilter !== '' ? t('common.no_match') : t('attendance.none_text')) ?>
<?php else:
    $sources = $sourcesFor(array_values(array_filter(array_map(static fn ($r) => $r['att'] ? (int) $r['att']['id'] : 0, $rows)))); ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr>
        <th scope="col"><?= e($person ? t('attendance.date') : t('employees.person')) ?></th>
        <th scope="col" class="hide-mobile"><?= e(t('employees.shift')) ?></th>
        <th scope="col"><?= e(t('punch.time_in')) ?></th>
        <th scope="col" class="hide-mobile"><?= e(t('attendance.lunch')) ?></th>
        <th scope="col"><?= e(t('punch.time_out')) ?></th>
        <th scope="col" class="num hide-mobile"><?= e(t('attendance.late')) ?></th>
        <th scope="col" class="num hide-mobile"><?= e(t('attendance.ot')) ?></th>
        <th scope="col"><?= e(t('attendance.status')) ?></th>
      </tr></thead>
      <tbody>
<?php foreach ($rows as $r):
        $a = $r['att'];
        $d = $r['day'];
        $src = $a ? ($sources[(int) $a['id']] ?? []) : [];
        $link = url('admin/attendance.php', ['tab' => 'day', 'user' => (int) $r['user']['id'], 'date' => $r['date']]); ?>
        <tr class="row-link" data-href="<?= e($link) ?>">
          <td>
            <?php if ($person): ?>
              <a href="<?= e($link) ?>"><strong><?= e(weekday_name((int) date('N', strtotime($r['date']))) . ', ' . fmt_date($r['date'])) ?></strong></a>
              <?php if ($d['holiday']): ?><small class="muted" style="display:block"><?= icon('star') ?> <?= e($d['holiday']['name']) ?></small><?php endif; ?>
            <?php else: ?>
              <a href="<?= e($link) ?>"><strong><?= e($r['user']['full_name']) ?></strong></a>
              <small class="muted" style="display:block"><?= e(($r['user']['employee_code'] ?? '—') . ' · ' . ($r['user']['station_name'] ?? '—')) ?></small>
            <?php endif; ?>
          </td>
          <td class="hide-mobile"><?= $d['scheduled'] ? e((string) $d['shift']['name']) . '<small class="muted" style="display:block">' . e(shift_hours_short($d['shift'])) . '</small>' : '<span class="muted">' . e($d['on_leave_full'] ? t('schedule.on_leave') : t('schedule.rest_day')) . '</span>' ?></td>
          <td><?= $punchHtml($a['time_in'] ?? null, $r['date'], $src['time_in'] ?? null) ?></td>
          <td class="hide-mobile small nowrap"><?= ($a['lunch_out'] ?? null) === null && ($a['lunch_in'] ?? null) === null ? '<span class="subtle">—</span>' : $punchHtml($a['lunch_out'] ?? null, $r['date'], $src['lunch_out'] ?? null) . ' – ' . $punchHtml($a['lunch_in'] ?? null, $r['date'], $src['lunch_in'] ?? null) ?></td>
          <td><?= $punchHtml($a['time_out'] ?? null, $r['date'], $src['time_out'] ?? null) ?></td>
          <td class="num hide-mobile"><?= $a && (int) $a['late_minutes'] > 0 ? '<span class="text-warning">' . e(minutes_label((int) $a['late_minutes'])) . '</span>' : '<span class="subtle">—</span>' ?></td>
          <td class="num hide-mobile"><?= $a && (int) $a['ot_minutes'] > 0 ? e(minutes_label((int) $a['ot_minutes'])) . '<br>' . status_badge('ot', (string) $a['ot_status']) : '<span class="subtle">—</span>' ?></td>
          <td><?= $r['status'] === 'not_in' ? badge(t('attendance.not_in_yet'), 'warning', 'hourglass-half') : status_badge('day', (string) $r['status']) ?></td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card-foot" style="justify-content:flex-start">
    <div class="legend">
      <span class="text-warning"><?= icon('hand') ?><?= e(t('attendance.source_admin_assisted')) ?></span>
      <span class="text-warning"><?= icon('pen-to-square') ?><?= e(t('attendance.source_correction')) ?></span>
      <span class="text-warning"><?= icon('user-pen') ?><?= e(t('attendance.source_admin_edit')) ?></span>
      <span><small class="muted">+1</small> <?= e(t('attendance.next_day')) ?></span>
    </div>
  </div>
<?php endif; ?>
</div>

<?php elseif ($tab === 'day'):
    $uid = query_int('user');
    $date = query('date');
    $who = DB::one(
        "SELECT u.id, u.full_name, u.role, u.photo_path, e.employee_code, e.start_date, e.last_day, s.name AS station_name
         FROM users u JOIN employees e ON e.user_id = u.id LEFT JOIN stations s ON s.id = e.station_id WHERE u.id = ?",
        [$uid]
    );
    if ($who === null || !valid_date($date)) {
        echo empty_state('calendar-xmark', t('common.err_not_found'));
        page_end();
        exit;
    }
    $day = Schedule::dayFor($uid, $date);
    $att = DB::one('SELECT * FROM attendance WHERE user_id = ? AND work_date = ?', [$uid, $date]);
    $status = Attendance::dayStatus($att, $day);
    $punches = $att ? Attendance::punches((int) $att['id'], true) : [];
    $active = [];
    foreach ($punches as $p) {
        if ((int) $p['is_active'] === 1 && $p['punch_type'] !== 'extra') {
            $active[(string) $p['punch_type']] = $p;
        }
    }
    $dayCorrections = DB::all(
        'SELECT c.*, u.full_name AS decider FROM attendance_corrections c LEFT JOIN users u ON u.id = c.decided_by WHERE c.user_id = ? AND c.work_date = ? ORDER BY c.created_at DESC',
        [$uid, $date]
    );
    $locked = Attendance::locked($date);
    $canEdit = $isAdmin && $uid !== $me && !$locked && $date <= $today && $day['employed'];
    $srcLabel = static fn (string $s): string => t('attendance.source_' . $s);
?>
<p class="mb-3"><a href="<?= e(url('admin/attendance.php', ['date' => $date])) ?>"><?= icon('arrow-left') ?> <?= e(t('attendance.back_to_day', ['date' => fmt_date($date)])) ?></a> · <a href="<?= e(url('admin/attendance.php', ['user' => $uid, 'from' => add_days($date, -13), 'to' => min($today, add_days($date, 13))])) ?>"><?= e(t('attendance.person_history')) ?></a></p>
<div class="grid-main">
  <div class="stack">
    <section class="card">
      <div class="card-head">
        <div class="cell-user"><?= avatar($who, 'md') ?><div><a href="<?= e(url('admin/employee.php', ['id' => $uid])) ?>"><strong><?= e($who['full_name']) ?></strong></a><small><?= e(($who['employee_code'] ?? '—') . ' · ' . ($who['station_name'] ?? '—')) ?></small></div></div>
        <div class="text-right"><p class="strong"><?= e(weekday_name((int) date('N', strtotime($date)), false) . ', ' . fmt_date($date)) ?></p><?= $status === 'scheduled' && $day['scheduled'] && (string) $day['start'] < now() ? badge(t('attendance.not_in_yet'), 'warning', 'hourglass-half') : status_badge('day', $status) ?></div>
      </div>
      <div class="card-body stack">
        <p class="muted small">
          <?= icon('calendar-day') ?>
          <?php if ($day['scheduled']): ?><?= e(Schedule::shiftLabel($day['shift'])) ?><?php if ($day['override']): ?> · <?= e(t('schedule.' . ($day['override'] === 'swap' ? 'swapped' : 'cover'))) ?><?php endif; ?>
          <?php elseif ($day['on_leave_full']): ?><?= e(t('schedule.on_leave')) ?>
          <?php else: ?><?= e(t('schedule.rest_day')) ?><?php endif; ?>
          <?php if ($day['holiday']): ?> · <?= icon('star') ?> <?= e($day['holiday']['name']) ?><?php endif; ?>
          <?php if ($day['half_day'] !== 'none'): ?> · <?= e(t('schedule.half_leave_' . $day['half_day'])) ?><?php endif; ?>
        </p>
        <div class="punches">
<?php foreach (Attendance::TYPES as $type):
            $p = $active[$type] ?? null; ?>
          <div class="punch">
            <p class="punch-label"><?= e(t('punch.' . $type)) ?></p>
            <p class="punch-time<?= $att === null || $att[$type] === null ? ' empty' : '' ?>"><?= $att !== null && $att[$type] !== null ? e(fmt_time((string) $att[$type])) . (substr((string) $att[$type], 0, 10) !== $date ? ' <small class="muted">+1</small>' : '') : '—' ?></p>
            <?php if ($p): ?><p class="punch-src"><?= e($srcLabel((string) $p['source'])) ?><?= $p['device_name'] ? ' · ' . e($p['device_name']) : '' ?><?= $p['entered_by_name'] ? ' · ' . e($p['entered_by_name']) : '' ?></p><?php endif; ?>
          </div>
<?php endforeach; ?>
        </div>
        <?php if ($att !== null): ?>
        <dl class="kv">
          <dt><?= e(t('attendance.late')) ?></dt><dd><?= (int) $att['late_minutes'] > 0 ? e(minutes_label((int) $att['late_minutes'])) : '—' ?></dd>
          <dt><?= e(t('attendance.undertime')) ?></dt><dd><?= (int) $att['undertime_minutes'] > 0 ? e(minutes_label((int) $att['undertime_minutes'])) : '—' ?></dd>
          <dt><?= e(t('attendance.worked')) ?></dt><dd><?= e(minutes_label((int) $att['worked_minutes'])) ?></dd>
          <dt><?= e(t('attendance.night')) ?></dt><dd><?= (int) $att['night_minutes'] > 0 ? e(minutes_label((int) $att['night_minutes'])) : '—' ?></dd>
          <dt><?= e(t('attendance.ot')) ?></dt><dd><?= (int) $att['ot_minutes'] > 0 ? e(minutes_label((int) $att['ot_minutes'])) . ' ' . status_badge('ot', (string) $att['ot_status']) . ((string) $att['ot_status'] === 'approved' ? ' · ' . e(t('attendance.ot_approved_hours', ['hours' => minutes_label((int) $att['ot_approved_minutes'])])) : '') : '—' ?></dd>
        </dl>
        <?php endif; ?>
        <?php if ($locked): ?><?= alert('info', t('attendance.locked_text'), t('attendance.locked_title'), 'lock') ?><?php endif; ?>
        <?php if ($att !== null && (int) $att['needs_review'] === 1): ?>
          <div class="alert alert-warning"><?= icon('triangle-exclamation') ?><div>
            <p class="alert-title"><?= e(t('status.day.needs_review')) ?></p><p><?= e(t('attendance.needs_review_help')) ?></p>
            <?php if ($canEdit): ?><div class="mt-2"><?= action_form(url('admin/attendance.php'), ['action' => 'mark_reviewed', 'id' => (int) $att['id']], t('attendance.mark_reviewed'), 'secondary', null, 'check') ?></div><?php endif; ?>
          </div></div>
        <?php endif; ?>
      </div>
    </section>

    <?php if ($att !== null && $att['ot_status'] === 'pending' && Attendance::canDecide($me, $uid)): ?>
    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= icon('business-time') ?> <?= e(t('attendance.ot_decide_title')) ?></h2></div>
      <div class="card-body"><?= ot_decide_form($att, url('admin/attendance.php')) ?></div>
    </section>
    <?php endif; ?>

    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= icon('clock-rotate-left') ?> <?= e(t('attendance.punch_history')) ?></h2></div>
      <?php if (!$punches): ?>
        <?= empty_state('fingerprint', t('attendance.no_punches')) ?>
      <?php else: ?>
      <ul class="list">
<?php foreach ($punches as $p):
          $inactive = (int) $p['is_active'] === 0;
          $details = array_filter([$srcLabel((string) $p['source']), (string) ($p['device_name'] ?? ''), (string) ($p['entered_by_name'] ?? '')]); ?>
        <li class="list-item">
          <span class="list-icon <?= $inactive ? 'neutral' : ($p['source'] === 'biometric' ? '' : 'warning') ?>"><?= icon($p['source'] === 'biometric' ? 'fingerprint' : 'user-pen') ?></span>
          <div class="list-main">
            <p class="list-title<?= $inactive ? ' subtle' : '' ?>"><?= e($p['punch_type'] === 'extra' ? t('attendance.extra_punch') : t('punch.' . $p['punch_type'])) ?> · <span class="tabular"><?= e(fmt_datetime((string) $p['punch_time'])) ?></span></p>
            <p class="list-sub"><?= e(implode(' · ', $details)) ?><?= $p['reason'] ? ' — “' . e($p['reason']) . '”' : '' ?></p>
          </div>
          <?php if ($inactive): ?><div class="list-side"><?= badge($p['punch_type'] === 'extra' ? t('attendance.not_used') : t('attendance.replaced'), 'neutral') ?></div><?php endif; ?>
        </li>
<?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
  </div>

  <aside class="stack">
    <?php if ($canEdit): ?>
    <form method="post" action="<?= e(url('admin/attendance.php')) ?>" class="card" novalidate>
      <div class="card-head"><div><h2 class="card-title"><?= icon('user-pen') ?> <?= e(t('attendance.edit_title')) ?></h2><p class="card-sub"><?= e(t('attendance.edit_help')) ?></p></div></div>
      <div class="card-body stack">
        <?= csrf_field() ?><input type="hidden" name="action" value="edit_punch"><input type="hidden" name="user_id" value="<?= $uid ?>"><input type="hidden" name="date" value="<?= e($date) ?>">
        <?= field_select('punch_type', t('attendance.punch_type'), ['time_in' => t('punch.time_in'), 'lunch_out' => t('punch.lunch_out'), 'lunch_in' => t('punch.lunch_in'), 'time_out' => t('punch.time_out')], 'time_in', [], ['required' => true, 'id' => 'f-ed-type']) ?>
        <?= field_input('clock', t('attendance.correct_time'), '', [], ['type' => 'time', 'id' => 'f-ed-clock'], t('attendance.clock_help')) ?>
        <?= field_textarea('reason', t('attendance.edit_reason'), '', [], ['required' => true, 'minlength' => '5', 'maxlength' => '255', 'rows' => '2', 'id' => 'f-ed-reason']) ?>
      </div>
      <div class="card-foot"><button type="submit" class="btn btn-primary" data-confirm="<?= e(t('attendance.edit_confirm')) ?>"><?= icon('check') ?><span><?= e(t('common.save')) ?></span></button></div>
    </form>
    <?php elseif ($isAdmin && $uid === $me): ?>
      <?= alert('info', t('attendance.own_day_text'), t('attendance.own_day_title')) ?>
    <?php endif; ?>

    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= icon('pen-to-square') ?> <?= e(t('attendance.corrections_for_day')) ?></h2></div>
      <?php if (!$dayCorrections): ?>
        <div class="card-body"><p class="muted small"><?= e(t('attendance.no_corrections_day')) ?></p></div>
      <?php else: ?>
      <ul class="list">
<?php foreach ($dayCorrections as $c): ?>
        <li class="list-item">
          <div class="list-main">
            <p class="list-title"><?= e(t('punch.' . $c['punch_type'])) ?> → <?= e(fmt_time((string) $c['requested_time'])) ?></p>
            <p class="list-sub"><?= e($c['reason']) ?></p>
            <?php if ($c['decision_note']): ?><p class="list-sub">“<?= e($c['decision_note']) ?>” — <?= e($c['decider'] ?? '') ?></p><?php endif; ?>
          </div>
          <div class="list-side"><?= status_badge('request', (string) $c['status']) ?></div>
        </li>
<?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
  </aside>
</div>

<?php elseif ($tab === 'exceptions'): ?>
<section class="card">
  <div class="card-head"><div><h2 class="card-title"><?= icon('triangle-exclamation') ?> <?= e(t('attendance.exceptions_title')) ?></h2><p class="card-sub"><?= e(t('attendance.exceptions_help')) ?></p></div></div>
<?php if (!$exceptions): ?>
  <?= empty_state('circle-check', t('attendance.exceptions_none'), t('attendance.exceptions_none_text')) ?>
<?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th><?= e(t('employees.person')) ?></th><th><?= e(t('attendance.date')) ?></th><th><?= e(t('attendance.problem')) ?></th><th class="hide-mobile"><?= e(t('attendance.recorded')) ?></th><th class="actions"><span class="sr-only"><?= e(t('common.actions')) ?></span></th></tr></thead>
    <tbody>
<?php foreach ($exceptions as $x):
        $link = url('admin/attendance.php', ['tab' => 'day', 'user' => (int) $x['user_id'], 'date' => (string) $x['work_date']]);
        $recorded = [];
        foreach (Attendance::TYPES as $type) {
            if ($x[$type] !== null) {
                $recorded[] = t('punch.' . $type) . ' ' . fmt_time((string) $x[$type]);
            }
        } ?>
      <tr class="row-link" data-href="<?= e($link) ?>">
        <td><a href="<?= e($link) ?>"><strong><?= e($x['full_name']) ?></strong></a><small class="muted" style="display:block"><?= e($x['employee_code'] ?? '—') ?></small></td>
        <td class="nowrap"><?= e(fmt_date((string) $x['work_date'])) ?></td>
        <td><?= (int) $x['needs_review'] === 1 ? status_badge('day', 'needs_review') : status_badge('day', 'missing_punch') ?><?= (int) $x['pending_corrections'] > 0 ? ' ' . badge(t('attendance.correction_filed'), 'info', 'pen-to-square') : '' ?></td>
        <td class="hide-mobile small"><?= $recorded ? e(implode(' · ', $recorded)) : '<span class="muted">' . e(t('attendance.no_punches')) . '</span>' ?></td>
        <td class="actions"><a class="btn btn-secondary btn-sm" href="<?= e($link) ?>"><?= e($isAdmin && (int) $x['user_id'] !== $me ? t('attendance.fix') : t('common.open')) ?> <?= icon('chevron-right') ?></a></td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table></div>
<?php endif; ?>
</section>

<?php elseif ($tab === 'corrections'):
    $others = array_values(array_filter($corrections, static fn ($c) => !Attendance::canDecide($me, (int) $c['user_id'])));
    $recentDecided = DB::all(
        "SELECT c.*, u.full_name, d.full_name AS decider FROM attendance_corrections c JOIN users u ON u.id = c.user_id LEFT JOIN users d ON d.id = c.decided_by
         WHERE c.status IN ('approved','rejected') AND c.decided_at >= ? ORDER BY c.decided_at DESC LIMIT 30",
        [date('Y-m-d H:i:s', strtotime('-14 days'))]
    ); ?>
<section class="card mb-4">
  <div class="card-head"><div><h2 class="card-title"><?= icon('inbox') ?> <?= e(t('attendance.corrections_title')) ?></h2><p class="card-sub"><?= e(t('attendance.corrections_help')) ?></p></div></div>
<?php if (!$myCorrections): ?>
  <?= empty_state('circle-check', t('attendance.corrections_none'), t('attendance.corrections_none_text')) ?>
<?php else: ?>
  <ul class="list">
<?php foreach ($myCorrections as $c):
        $current = $c[$c['punch_type']] ?? null; ?>
    <li class="list-item" style="align-items:flex-start">
      <span class="list-icon info"><?= icon('pen-to-square') ?></span>
      <div class="list-main">
        <p class="list-title"><?= e($c['full_name']) ?> · <?= e(t('punch.' . $c['punch_type'])) ?></p>
        <p class="list-sub"><?= e(weekday_name((int) date('N', strtotime((string) $c['work_date']))) . ', ' . fmt_date((string) $c['work_date'])) ?> · <?= e(t('attendance.filed_ago', ['time' => time_ago((string) $c['created_at'])])) ?></p>
        <dl class="kv mt-2 small">
          <dt><?= e(t('attendance.recorded_now')) ?></dt><dd><?= $current ? e(fmt_datetime((string) $current)) : '<span class="muted">' . e(t('attendance.nothing_recorded')) . '</span>' ?></dd>
          <dt><?= e(t('attendance.requested')) ?></dt><dd><strong><?= e(fmt_datetime((string) $c['requested_time'])) ?></strong></dd>
          <dt><?= e(t('attendance.reason')) ?></dt><dd><?= e($c['reason']) ?></dd>
          <?php if ($c['evidence_path']): ?><dt><?= e(t('attendance.evidence')) ?></dt><dd><a href="<?= e(url('file.php', ['kind' => 'evidence', 'id' => (int) $c['id']])) ?>" target="_blank" rel="noopener"><?= icon('paperclip') ?> <?= e(t('attendance.view_evidence')) ?></a></dd><?php endif; ?>
        </dl>
      </div>
      <div class="list-side btn-row">
        <?= action_form(url('admin/attendance.php'), ['action' => 'correction_approve', 'id' => (int) $c['id']], t('common.approve'), 'primary', null, 'check') ?>
        <details class="popover-form">
          <summary class="btn btn-secondary btn-sm"><?= icon('xmark') ?><span><?= e(t('common.reject')) ?></span></summary>
          <div class="popover-panel">
            <form method="post" action="<?= e(url('admin/attendance.php')) ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="correction_reject"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
              <?= field_textarea('note', t('attendance.reject_reason'), '', [], ['required' => true, 'minlength' => '3', 'maxlength' => '255', 'id' => 'f-crj-' . (int) $c['id']]) ?>
              <div class="btn-row mt-3"><button type="submit" class="btn btn-danger btn-sm"><?= e(t('common.reject')) ?></button></div>
            </form>
          </div>
        </details>
      </div>
    </li>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>
<?php if ($others): ?>
<section class="card mb-4">
  <div class="card-head"><div><h2 class="card-title"><?= icon('hourglass-half') ?> <?= e(t('attendance.corrections_others')) ?></h2><p class="card-sub"><?= e(t($isAdmin ? 'attendance.corrections_others_admin' : 'attendance.corrections_others_owner')) ?></p></div></div>
  <ul class="list">
<?php foreach ($others as $c): ?>
    <li class="list-item"><div class="list-main"><p class="list-title"><?= e($c['full_name']) ?> · <?= e(t('punch.' . $c['punch_type'])) ?> → <?= e(fmt_datetime((string) $c['requested_time'])) ?></p><p class="list-sub"><?= e($c['reason']) ?></p></div><div class="list-side"><?= status_badge('request', 'pending') ?></div></li>
<?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
<section class="card">
  <div class="card-head"><h2 class="card-title"><?= icon('clock-rotate-left') ?> <?= e(t('attendance.recently_decided')) ?></h2></div>
<?php if (!$recentDecided): ?>
  <div class="card-body"><p class="muted small"><?= e(t('attendance.nothing_decided')) ?></p></div>
<?php else: ?>
  <ul class="list">
<?php foreach ($recentDecided as $c): ?>
    <li class="list-item"><div class="list-main"><p class="list-title"><?= e($c['full_name']) ?> · <?= e(t('punch.' . $c['punch_type'])) ?> → <?= e(fmt_datetime((string) $c['requested_time'])) ?></p><p class="list-sub"><?= e(t('schedule.decided_by', ['name' => (string) $c['decider']])) ?> · <?= e(time_ago((string) $c['decided_at'])) ?><?= $c['decision_note'] ? ' · “' . e($c['decision_note']) . '”' : '' ?></p></div><div class="list-side"><?= status_badge('request', (string) $c['status']) ?></div></li>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>

<?php elseif ($tab === 'overtime'):
    $others = array_values(array_filter($overtime, static fn ($o) => !Attendance::canDecide($me, (int) $o['user_id']))); ?>
<section class="card mb-4">
  <div class="card-head"><div><h2 class="card-title"><?= icon('business-time') ?> <?= e(t('attendance.ot_title')) ?></h2><p class="card-sub"><?= e(t('attendance.ot_help', ['minutes' => Settings::int('ot_threshold_minutes')])) ?></p></div></div>
<?php if (!$myOvertime): ?>
  <?= empty_state('circle-check', t('attendance.ot_none'), t('attendance.ot_none_text')) ?>
<?php else: ?>
  <ul class="list">
<?php foreach ($myOvertime as $ot): ?>
    <li class="list-item" style="align-items:flex-start">
      <span class="list-icon accent"><?= icon('business-time') ?></span>
      <div class="list-main">
        <p class="list-title"><?= e($ot['full_name']) ?> · <?= e(minutes_label((int) $ot['ot_minutes'])) ?></p>
        <p class="list-sub"><?= e(weekday_name((int) date('N', strtotime((string) $ot['work_date']))) . ', ' . fmt_date((string) $ot['work_date'])) ?> · <?= e((string) ($ot['shift_name'] ?? t('schedule.rest_day'))) ?></p>
        <dl class="kv mt-2 small">
          <dt><?= e(t('attendance.shift_end')) ?></dt><dd><?= $ot['scheduled_end'] ? e(fmt_datetime((string) $ot['scheduled_end'])) : '—' ?></dd>
          <dt><?= e(t('punch.time_out')) ?></dt><dd><?= $ot['time_out'] ? e(fmt_datetime((string) $ot['time_out'])) : '—' ?></dd>
        </dl>
        <p class="small mt-2"><a href="<?= e(url('admin/attendance.php', ['tab' => 'day', 'user' => (int) $ot['user_id'], 'date' => (string) $ot['work_date']])) ?>"><?= e(t('attendance.open_day')) ?></a></p>
      </div>
      <div class="list-side" style="min-width:260px"><?= ot_decide_form($ot, url('admin/attendance.php')) ?></div>
    </li>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>
<?php if ($others): ?>
<section class="card">
  <div class="card-head"><div><h2 class="card-title"><?= icon('hourglass-half') ?> <?= e(t('attendance.ot_others')) ?></h2><p class="card-sub"><?= e(t($isAdmin ? 'attendance.corrections_others_admin' : 'attendance.corrections_others_owner')) ?></p></div></div>
  <ul class="list">
<?php foreach ($others as $ot): ?>
    <li class="list-item"><div class="list-main"><p class="list-title"><?= e($ot['full_name']) ?> · <?= e(minutes_label((int) $ot['ot_minutes'])) ?></p><p class="list-sub"><?= e(fmt_date((string) $ot['work_date'])) ?></p></div><div class="list-side"><?= status_badge('ot', 'pending') ?></div></li>
<?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
<?php endif; ?>
<?php page_end();
