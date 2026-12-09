<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Schedule: employee-by-day grid with short-staffing warnings,
// shift changes for many people at once, and swap approvals.
$user = require_role('admin', 'owner');
$canEdit = $user['role'] === 'admin'; // the Owner views the schedule (and decides swaps that involve an Admin)

if (is_post()) {
    $action = input('action');
    $id = input_int('id');
    switch ($action) {
        case 'swap_approve':
            $err = Swaps::decide($user, $id, true, input('note'));
            flash($err === null ? 'success' : 'error', t($err ?? 'swap.approved'));
            break;
        case 'swap_reject':
            $err = Swaps::decide($user, $id, false, input('note'));
            flash($err === null ? 'success' : 'error', t($err ?? 'swap.rejected'));
            break;
        case 'swap_revoke':
            $err = Swaps::revoke($user, $id, input('note'));
            flash($err === null ? 'success' : 'error', t($err ?? 'swap.revoked'));
            break;
        case 'bulk_assign':
            if (!$canEdit) {
                abort(403);
            }
            $ids = array_slice(input_ints('user_ids'), 0, 300);
            $shiftId = input_int('shift_id');
            $shift = Schedule::shift($shiftId);
            $fromD = input('effective_from');
            $toD = input('effective_to');
            $toD = $toD === '' ? null : $toD;
            $setRest = input('rest_mode') === 'set';
            $restIn = is_array($_POST['rest_days'] ?? null) ? $_POST['rest_days'] : [];
            if (!$ids) {
                flash('error', t('schedule.err_pick_people'));
                break;
            }
            if ($shift === null || (int) $shift['is_active'] !== 1) {
                flash('error', t('employees.err_shift'));
                break;
            }
            if (!valid_date($fromD) || ($toD !== null && (!valid_date($toD) || $toD < $fromD))) {
                flash('error', t('employees.err_dates'));
                break;
            }
            if ($setRest && Employees::restDays($restIn) === null) {
                flash('error', t('employees.err_rest_days'));
                break;
            }
            $done = 0;
            $failed = [];
            foreach ($ids as $uid) {
                $rest = $restIn;
                if (!$setRest) {
                    // Keep each person's own rest days
                    $current = Employees::currentAssignment($uid, $fromD);
                    if ($current === null) {
                        $failed[$uid] = t('schedule.err_no_rest_days');
                        continue;
                    }
                    $rest = (string) $current['rest_days'] === '' ? [] : explode(',', (string) $current['rest_days']);
                }
                $err = Employees::assignShift($user, $uid, $shiftId, $rest, $fromD, $toD);
                if ($err === null) {
                    $done++;
                } else {
                    $failed[$uid] = t($err);
                }
            }
            if ($done > 0) {
                flash('success', t('schedule.bulk_done', ['count' => $done, 'shift' => (string) $shift['name']]));
            }
            if ($failed) {
                $names = [];
                foreach (DB::all('SELECT id, full_name FROM users WHERE id IN (' . DB::placeholders(count($failed)) . ')', array_keys($failed)) as $row) {
                    $names[(int) $row['id']] = (string) $row['full_name'];
                }
                $parts = [];
                foreach ($failed as $uid => $why) {
                    $parts[] = ($names[$uid] ?? '#' . $uid) . ' — ' . $why;
                }
                flash('error', t('schedule.bulk_failed', ['count' => count($failed)]) . ' ' . implode('; ', array_slice($parts, 0, 8)) . (count($parts) > 8 ? ' …' : ''));
            }
            break;
    }
    redirect_back('admin/schedule.php');
}

// ---------------------------------------------------------------------
// Week shown (Monday to Sunday) and filters
// ---------------------------------------------------------------------
$weekParam = query('week');
$base = valid_date($weekParam) ? $weekParam : today();
$from = date('Y-m-d', strtotime($base . ' -' . ((int) date('N', strtotime($base)) - 1) . ' days'));
$to = add_days($from, 6);
$dates = date_range($from, $to);
$today = today();
$stationFilter = query_int('station');
$tab = query('tab') === 'swaps' ? 'swaps' : 'grid';
$link = static function (array $changes = []) use ($from, $stationFilter, $tab): string {
    return url('admin/schedule.php', array_merge([
        'week' => $from,
        'station' => $stationFilter > 0 ? $stationFilter : null,
        'tab' => $tab === 'swaps' ? 'swaps' : null,
    ], $changes));
};

$stations = [];
foreach (DB::all('SELECT * FROM stations ORDER BY name') as $s) {
    $stations[(int) $s['id']] = $s;
}

// Everyone on the schedule this week (all stations: covers count where they work)
$allIds = Schedule::staffIds($from, $to);
$people = [];
if ($allIds) {
    foreach (DB::all(
        'SELECT u.id, u.full_name, u.role, u.status, e.station_id, e.employee_code FROM users u JOIN employees e ON e.user_id = u.id
         WHERE u.id IN (' . DB::placeholders(count($allIds)) . ') ORDER BY u.full_name',
        $allIds
    ) as $p) {
        $people[(int) $p['id']] = $p;
    }
}
$book = Schedule::load(array_keys($people), $from, $to);
$plan = [];
$staffing = [];
$noShift = [];
foreach ($people as $uid => $p) {
    foreach ($dates as $d) {
        $day = $book->day($uid, $d);
        $plan[$uid][$d] = $day;
        if ($day['employed'] && $day['scheduled'] && !$day['on_leave_full'] && $day['station_id'] !== null) {
            $sid = (int) $day['station_id'];
            $staffing[$sid][$d] = ($staffing[$sid][$d] ?? 0) + 1;
        }
        if ($day['employed'] && !$day['has_assignment'] && $day['override'] === null) {
            $noShift[$uid] = true;
        }
    }
}

// Leave still waiting for a decision, and days without a replacement
$pendingLeave = [];
foreach (DB::all(
    "SELECT user_id, start_date, end_date FROM leave_requests
     WHERE status IN ('waiting_replacement','waiting_admin','waiting_owner') AND start_date <= ? AND end_date >= ?",
    [$to, $from]
) as $r) {
    foreach (date_range(max($from, (string) $r['start_date']), min($to, (string) $r['end_date'])) as $d) {
        $pendingLeave[(int) $r['user_id']][$d] = true;
    }
}
$gaps = [];
$stationGaps = [];
foreach (DB::all(
    "SELECT r.user_id, c.cover_date, c.station_id FROM leave_coverage c JOIN leave_requests r ON r.id = c.leave_request_id
     WHERE c.cover_date BETWEEN ? AND ? AND c.status IN ('gap_accepted','none_found') AND r.status IN ('approved','waiting_admin','waiting_owner')",
    [$from, $to]
) as $g) {
    $gaps[(int) $g['user_id']][(string) $g['cover_date']] = true;
    if ($g['station_id'] !== null) {
        $stationGaps[(int) $g['station_id']][(string) $g['cover_date']] = true;
    }
}

// Short-staffed days (active stations with a minimum)
$short = [];
foreach ($stations as $sid => $s) {
    if ((int) $s['is_active'] !== 1 || (int) $s['min_staff'] === 0) {
        continue;
    }
    foreach ($dates as $d) {
        $n = $staffing[$sid][$d] ?? 0;
        if ($n < (int) $s['min_staff']) {
            $short[$sid][$d] = $n;
        }
    }
}

// Rows grouped by home station (people without a station last)
$groups = [];
foreach ($people as $uid => $p) {
    $sid = $p['station_id'] !== null ? (int) $p['station_id'] : 0;
    if ($stationFilter > 0 && $sid !== $stationFilter) {
        continue;
    }
    $groups[$sid][] = $uid;
}
foreach ($stations as $sid => $s) {
    if (!isset($groups[$sid]) && (int) $s['is_active'] === 1 && ($stationFilter === 0 || $stationFilter === $sid)) {
        $groups[$sid] = []; // a station nobody works at yet is still shown (it is short every day)
    }
}
uksort($groups, static function ($a, $b) use ($stations): int {
    if ($a === 0 || $b === 0) {
        return $a === 0 ? 1 : -1;
    }
    return strcasecmp((string) $stations[$a]['name'], (string) $stations[$b]['name']);
});

$cellText = static function (array $day): string {
    if (!$day['employed']) {
        return '';
    }
    if ($day['on_leave_full']) {
        return t('schedule.on_leave') . ' (' . leave_type_name($day['leave']) . ')';
    }
    if ($day['scheduled']) {
        return $day['shift']['name'] . ' ' . fmt_time((string) $day['shift']['start_time']) . '–' . fmt_time((string) $day['shift']['end_time']);
    }
    return $day['has_assignment'] || $day['override'] !== null ? t('schedule.rest_day') : t('schedule.no_shift');
};

// ---------------------------------------------------------------------
// Excel export of the week
// ---------------------------------------------------------------------
if ($tab === 'grid' && query('export') === 'xlsx') {
    $columns = [['label' => t('employees.code'), 'width' => 12], ['label' => t('employees.full_name'), 'width' => 28], ['label' => t('employees.station'), 'width' => 18]];
    foreach ($dates as $d) {
        $columns[] = ['label' => weekday_name((int) date('N', strtotime($d))) . ' ' . fmt_date($d, 'M j'), 'width' => 26];
    }
    $rows = [];
    foreach ($groups as $sid => $uids) {
        foreach ($uids as $uid) {
            $p = $people[$uid];
            $row = [$p['employee_code'], $p['full_name'], $sid > 0 ? $stations[$sid]['name'] : '—'];
            foreach ($dates as $d) {
                $row[] = $cellText($plan[$uid][$d]);
            }
            $rows[] = $row;
        }
    }
    Audit::log('report.exported', 'Schedule exported (' . $from . ' to ' . $to . ')', null, null, 'ok', ['report' => 'schedule']);
    Xlsx::download('schedule-' . $from . '.xlsx', t('nav.schedule'), $columns, $rows);
}

// ---------------------------------------------------------------------
// Swaps
// ---------------------------------------------------------------------
$swapRows = DB::all(
    "SELECT s.*, a.full_name AS requester_name, a.role AS requester_role, b.full_name AS partner_name, b.role AS partner_role, d.full_name AS decider_name
     FROM shift_swaps s
     JOIN users a ON a.id = s.requester_id
     JOIN users b ON b.id = s.partner_id
     LEFT JOIN users d ON d.id = s.decided_by
     WHERE s.status IN ('pending_partner','pending_admin') OR s.swap_date >= ? OR s.updated_at >= ?
     ORDER BY s.swap_date, s.id",
    [$today, date('Y-m-d H:i:s', strtotime('-30 days'))]
);
$toDecide = [];
$waitingOwner = [];
$waitingPartner = [];
$recent = [];
foreach ($swapRows as $s) {
    if ($s['status'] === 'pending_admin') {
        if (Swaps::canDecide($user, $s)) {
            $toDecide[] = $s;
        } else {
            $waitingOwner[] = $s;
        }
    } elseif ($s['status'] === 'pending_partner') {
        $waitingPartner[] = $s;
    } else {
        $recent[] = $s;
    }
}
usort($recent, static fn ($a, $b) => strcmp((string) $b['updated_at'], (string) $a['updated_at']));

$todayInWeek = $today >= $from && $today <= $to;
$shortUpcoming = 0;
foreach ($short as $sid => $days) {
    foreach (array_keys($days) as $d) {
        if ($d >= $today) {
            $shortUpcoming++;
        }
    }
}

$actions = '';
if ($tab === 'grid') {
    $actions .= button_link($link(['export' => 'xlsx']), t('common.export_excel'), 'secondary', 'file-excel');
}
if ($canEdit) {
    $actions .= button_link(url('admin/setup.php'), t('schedule.manage_shifts'), 'secondary', 'sitemap');
}

page_start(['title' => t('schedule.title'), 'subtitle' => t('schedule.subtitle'), 'active' => 'schedule', 'user' => $user, 'actions' => $actions]);
?>
<nav class="tabs" aria-label="<?= e(t('schedule.sections')) ?>">
  <a class="tab" href="<?= e($link(['tab' => null])) ?>"<?= $tab === 'grid' ? ' aria-current="page"' : '' ?>><?= icon('table-cells') ?><?= e(t('schedule.tab_grid')) ?></a>
  <a class="tab" href="<?= e($link(['tab' => 'swaps'])) ?>"<?= $tab === 'swaps' ? ' aria-current="page"' : '' ?>><?= icon('right-left') ?><?= e(t('schedule.tab_swaps')) ?><?php if ($toDecide): ?> <span class="count hot"><?= count($toDecide) ?></span><?php endif; ?></a>
</nav>

<?php if ($tab === 'grid'): ?>
<form method="get" class="filters" action="<?= e(url('admin/schedule.php')) ?>">
  <div class="field">
    <span class="label"><?= e(t('schedule.week')) ?></span>
    <div class="btn-row">
      <a class="btn btn-secondary" href="<?= e($link(['week' => add_days($from, -7)])) ?>" aria-label="<?= e(t('schedule.prev_week')) ?>"><?= icon('chevron-left') ?></a>
      <strong class="nowrap" style="min-width:150px;text-align:center"><?= e(fmt_date($from, 'M j') . ' – ' . fmt_date($to, 'M j, Y')) ?></strong>
      <a class="btn btn-secondary" href="<?= e($link(['week' => add_days($from, 7)])) ?>" aria-label="<?= e(t('schedule.next_week')) ?>"><?= icon('chevron-right') ?></a>
      <?php if (!$todayInWeek): ?><a class="btn btn-ghost" href="<?= e($link(['week' => null])) ?>"><?= e(t('schedule.this_week')) ?></a><?php endif; ?>
    </div>
  </div>
  <?= field_input('week', t('schedule.go_to_date'), $from, [], ['type' => 'date', 'data-autosubmit' => true]) ?>
  <?= field_select('station', t('employees.station'), station_options(false), (string) ($stationFilter ?: ''), [], ['data-autosubmit' => true], '', t('common.all')) ?>
  <button type="submit" class="btn btn-secondary"><?= icon('filter') ?><span><?= e(t('common.apply')) ?></span></button>
</form>

<?php
// Short-staffed days from today on, grouped by date
$shortByDate = [];
foreach ($dates as $d) {
    if ($d < $today) {
        continue;
    }
    foreach ($short as $sid => $days) {
        if (isset($days[$d]) && ($stationFilter === 0 || $stationFilter === $sid)) {
            $shortByDate[$d][] = $stations[$sid]['name'] . ' ' . $days[$d] . '/' . (int) $stations[$sid]['min_staff'];
        }
    }
}
if ($shortByDate): ?>
  <div class="alert alert-warning mb-4"><?= icon('triangle-exclamation') ?><div>
    <p class="alert-title"><?= e(t('schedule.short_title', ['count' => count($shortByDate)])) ?></p>
    <ul class="short-list">
<?php foreach ($shortByDate as $d => $items): ?>
      <li><strong><?= e(weekday_name((int) date('N', strtotime($d))) . ' ' . fmt_date($d, 'M j')) ?>:</strong> <?= e(implode(' · ', $items)) ?></li>
<?php endforeach; ?>
    </ul>
    <p class="small mt-1"><?= e(t('schedule.short_help')) ?></p>
  </div></div>
<?php endif; ?>
<?php
$noShiftNames = [];
foreach (array_keys($noShift) as $uid) {
    $sid = $people[$uid]['station_id'] !== null ? (int) $people[$uid]['station_id'] : 0;
    if ($stationFilter === 0 || $stationFilter === $sid) {
        $noShiftNames[] = (string) $people[$uid]['full_name'];
    }
}
if ($noShiftNames): ?>
  <div class="alert alert-info mb-4"><?= icon('circle-info') ?><div>
    <p class="alert-title"><?= e(t('schedule.no_shift_title', ['count' => count($noShiftNames)])) ?></p>
    <p><?= e(implode(', ', array_slice($noShiftNames, 0, 8)) . (count($noShiftNames) > 8 ? ' …' : '')) ?></p>
    <?php if ($canEdit): ?><p class="small mt-1"><?= e(t('schedule.no_shift_help')) ?></p><?php endif; ?>
  </div></div>
<?php endif; ?>
<?php if ($toDecide): ?>
  <div class="alert alert-info mb-4"><?= icon('right-left') ?><div>
    <p><?= e(t('schedule.swaps_waiting', ['count' => count($toDecide)])) ?> <a href="<?= e($link(['tab' => 'swaps'])) ?>"><strong><?= e(t('schedule.review_swaps')) ?></strong></a></p>
  </div></div>
<?php endif; ?>

<?php if (!$groups): ?>
  <div class="card"><?= empty_state('calendar-days', t('schedule.empty_title'), t('schedule.empty_text'), $canEdit ? button_link(url('admin/employees.php'), t('nav.employees'), 'primary', 'users') : '') ?></div>
<?php else: ?>
<form method="post" action="<?= e(url('admin/schedule.php')) ?>" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="bulk_assign">
<?php if ($canEdit): ?>
  <details class="disclosure mb-4">
    <summary><?= icon('calendar-plus') ?> <?= e(t('schedule.bulk_title')) ?></summary>
    <div class="disclosure-body">
      <p class="field-help mb-3"><?= e(t('schedule.bulk_help')) ?></p>
      <div class="form-grid">
        <?= field_select('shift_id', t('employees.shift'), shift_options(), '', [], ['id' => 'f-bulk-shift'], '', t('common.choose')) ?>
        <fieldset class="field">
          <legend class="label"><?= e(t('employees.rest_days')) ?></legend>
          <div class="choice-grid">
            <label class="choice"><input type="radio" name="rest_mode" value="keep" checked><span><?= e(t('schedule.rest_keep')) ?></span></label>
            <label class="choice"><input type="radio" name="rest_mode" value="set"><span><?= e(t('schedule.rest_set')) ?></span></label>
          </div>
        </fieldset>
        <?= field_input('effective_from', t('employees.effective_from'), add_days($today, 1), [], ['type' => 'date', 'id' => 'f-bulk-from']) ?>
        <?= field_input('effective_to', t('employees.effective_to'), '', [], ['type' => 'date', 'id' => 'f-bulk-to', 'data-min-from' => 'f-bulk-from'], t('employees.effective_to_help')) ?>
      </div>
      <div class="mt-3" data-show-when="rest_mode:set" hidden>
        <?= rest_day_checkboxes('rest_days', []) ?>
      </div>
      <div class="btn-row mt-3">
        <button type="submit" class="btn btn-primary" data-confirm="<?= e(t('schedule.bulk_confirm')) ?>"><?= icon('check') ?><span><?= e(t('schedule.bulk_apply')) ?></span></button>
      </div>
    </div>
  </details>
<?php endif; ?>

  <div class="card">
    <div class="sched-wrap">
      <table class="sched">
        <caption class="sr-only"><?= e(t('schedule.caption', ['from' => fmt_date($from), 'to' => fmt_date($to)])) ?></caption>
        <thead><tr>
          <th scope="col" class="sched-name">
            <?php if ($canEdit): ?><label class="row" style="gap:8px"><input type="checkbox" data-check-all="user_ids[]" aria-label="<?= e(t('schedule.select_all')) ?>"><span><?= e(t('schedule.person')) ?></span></label>
            <?php else: ?><?= e(t('schedule.person')) ?><?php endif; ?>
          </th>
<?php foreach ($dates as $d):
            $hol = Schedule::holiday($d); ?>
          <th scope="col" class="<?= $d === $today ? 'today' : '' ?>"<?= $hol ? ' title="' . e($hol['name']) . '"' : '' ?>>
            <?= e(weekday_name((int) date('N', strtotime($d)))) ?><span class="day-num"><?= e(date('j', strtotime($d))) ?></span>
            <?php if ($hol): ?><span class="tiny" style="color:var(--brand-700)"><?= icon('star') ?> <?= e(mb_strimwidth((string) $hol['name'], 0, 14, '…')) ?></span><?php endif; ?>
          </th>
<?php endforeach; ?>
        </tr></thead>
<?php foreach ($groups as $sid => $uids):
        $st = $sid > 0 ? $stations[$sid] : null;
        $min = $st !== null && (int) $st['is_active'] === 1 ? (int) $st['min_staff'] : 0; ?>
        <tbody>
          <tr class="sched-group">
            <th scope="rowgroup" class="sched-name">
              <?= icon($sid > 0 ? 'warehouse' : 'user') ?> <?= e($st !== null ? $st['name'] : t('schedule.no_station')) ?>
              <?php if ($min > 0): ?><small class="muted"> · <?= e(t('schedule.min_staff', ['count' => $min])) ?></small><?php endif; ?>
            </th>
<?php foreach ($dates as $d):
            $n = $sid > 0 ? ($staffing[$sid][$d] ?? 0) : null;
            $isShort = $sid > 0 && isset($short[$sid][$d]); ?>
            <td class="<?= $isShort ? 'short' : '' ?>">
              <?php if ($n !== null): ?>
                <span class="staff-count<?= $isShort ? ' short' : '' ?>" title="<?= e(t('schedule.working_count', ['count' => $n])) ?>"><?= $isShort ? icon('triangle-exclamation') . ' ' : '' ?><?= (int) $n ?><?= $min > 0 ? '/' . $min : '' ?></span>
                <?php if (isset($stationGaps[$sid][$d])): ?><span class="cell-flag danger" title="<?= e(t('schedule.gap')) ?>"><?= icon('user-slash') ?></span><?php endif; ?>
              <?php endif; ?>
            </td>
<?php endforeach; ?>
          </tr>
<?php if (!$uids): ?>
          <tr><td class="sched-name muted small" colspan="1"><?= e(t('schedule.station_empty')) ?></td><td colspan="7"></td></tr>
<?php endif; ?>
<?php foreach ($uids as $uid):
            $p = $people[$uid];
            $manage = $canEdit && Employees::canManage($user, $p);
            $profile = url('admin/employee.php', ['id' => $uid, 'tab' => 'schedule']); ?>
          <tr>
            <th scope="row" class="sched-name">
              <div class="row" style="gap:8px">
                <?php if ($manage): ?>
                  <input type="checkbox" name="user_ids[]" value="<?= (int) $uid ?>" aria-label="<?= e(t('schedule.select_person', ['name' => $p['full_name']])) ?>">
                <?php elseif ($canEdit): ?>
                  <span class="check-spacer" title="<?= e(t('schedule.owner_sets_shift')) ?>"></span>
                <?php endif; ?>
                <div class="grow">
                  <a href="<?= e($profile) ?>"><strong><?= e($p['full_name']) ?></strong></a>
                  <small class="muted" style="display:block"><?= e(($p['employee_code'] ?? '—') . ' · ' . role_label((string) $p['role'])) ?><?= $p['status'] === 'suspended' ? ' · ' . e(t('status.account.suspended')) : '' ?></small>
                </div>
              </div>
            </th>
<?php foreach ($dates as $d):
                $day = $plan[$uid][$d];
                $flags = '';
                if ($day['override'] === 'swap') {
                    $flags .= '<span class="cell-flag" title="' . e(t('schedule.swapped')) . '">' . icon('right-left') . '</span>';
                }
                if (isset($pendingLeave[$uid][$d])) {
                    $flags .= '<span class="cell-flag warning" title="' . e(t('schedule.leave_pending')) . '">' . icon('hourglass-half') . '</span>';
                }
                if (isset($gaps[$uid][$d])) {
                    $flags .= '<span class="cell-flag danger" title="' . e(t('schedule.gap')) . '">' . icon('user-slash') . '</span>';
                } ?>
            <td class="<?= $d === $today ? 'today' : '' ?>">
<?php if (!$day['employed']): ?>
              <span class="shift-cell shift-off" title="<?= e(t('schedule.not_employed')) ?>">—</span>
<?php elseif ($day['on_leave_full']): ?>
              <span class="shift-cell shift-leave" title="<?= e(leave_type_name($day['leave'])) ?>"><?= e(t('schedule.on_leave')) ?><small><?= e(mb_strimwidth(preg_replace('/\s*\(.*\)$/u', '', leave_type_name($day['leave'])) ?? '', 0, 16, '…')) ?></small></span>
<?php elseif ($day['scheduled']): ?>
              <span class="shift-cell <?= e(Schedule::shiftClass($day['shift'])) ?><?= $day['override'] === 'cover' ? ' shift-cover' : '' ?>" title="<?= e(Schedule::shiftLabel($day['shift'])) ?>">
                <?= e((string) $day['shift']['name']) ?>
                <small><?= e(shift_hours_short($day['shift'])) ?></small>
                <?php if ($day['override'] === 'cover'): ?><small><?= e(t('schedule.cover')) ?></small><?php endif; ?>
                <?php if ($day['half_day'] !== 'none'): ?><small><?= e(t('schedule.half_leave_' . $day['half_day'])) ?></small><?php endif; ?>
              </span>
<?php elseif ($day['has_assignment'] || $day['override'] !== null): ?>
              <span class="shift-cell shift-off"><?= e(t('schedule.rest_day')) ?></span>
<?php else: ?>
              <span class="shift-cell shift-none"><?= icon('circle-exclamation') ?> <?= e(t('schedule.no_shift')) ?></span>
<?php endif; ?>
              <?php if ($flags !== ''): ?><span class="cell-flags"><?= $flags ?></span><?php endif; ?>
            </td>
<?php endforeach; ?>
          </tr>
<?php endforeach; ?>
        </tbody>
<?php endforeach; ?>
      </table>
    </div>
    <div class="card-foot" style="justify-content:flex-start">
      <div class="legend">
        <span><i class="sw shift-day"></i><?= e(t('schedule.legend_day')) ?></span>
        <span><i class="sw shift-mid"></i><?= e(t('schedule.legend_mid')) ?></span>
        <span><i class="sw shift-night"></i><?= e(t('schedule.legend_night')) ?></span>
        <span><i class="sw shift-leave"></i><?= e(t('schedule.on_leave')) ?></span>
        <span><i class="sw shift-cover" style="background:#fff"></i><?= e(t('schedule.cover')) ?></span>
        <span><?= icon('right-left') ?><?= e(t('schedule.swapped')) ?></span>
        <span class="text-warning"><?= icon('hourglass-half') ?><?= e(t('schedule.leave_pending')) ?></span>
        <span class="text-danger"><?= icon('user-slash') ?><?= e(t('schedule.gap')) ?></span>
        <span><?= icon('star') ?><?= e(t('schedule.holiday')) ?></span>
      </div>
    </div>
  </div>
</form>
<?php endif; ?>

<?php else: // Swaps tab
    $swapLine = static function (array $s): string {
        return '<strong>' . e($s['requester_name']) . '</strong> ' . icon('right-left') . ' <strong>' . e($s['partner_name']) . '</strong>';
    };
    $swapDate = static fn (array $s): string => weekday_name((int) date('N', strtotime((string) $s['swap_date'])), false) . ', ' . fmt_date((string) $s['swap_date']);
?>
<div class="stack">
  <section class="card">
    <div class="card-head"><div><h2 class="card-title"><?= icon('inbox') ?> <?= e(t('schedule.swaps_to_decide')) ?></h2><p class="card-sub"><?= e(t('schedule.swaps_to_decide_help')) ?></p></div></div>
<?php if (!$toDecide): ?>
    <?= empty_state('circle-check', t('schedule.swaps_none'), t('schedule.swaps_none_text')) ?>
<?php else: ?>
    <ul class="list">
<?php foreach ($toDecide as $s):
        $check = Swaps::check((int) $s['requester_id'], (int) $s['partner_id'], (string) $s['swap_date'], (int) $s['id']); ?>
      <li class="list-item" style="align-items:flex-start">
        <span class="list-icon"><?= icon('right-left') ?></span>
        <div class="list-main">
          <p class="list-title"><?= $swapLine($s) ?></p>
          <p class="list-sub"><?= icon('calendar-day') ?> <?= e($swapDate($s)) ?> · <?= e(t('schedule.requested_ago', ['time' => time_ago((string) $s['created_at'])])) ?></p>
          <?php if ($check['requester'] !== null && $check['partner'] !== null): ?>
          <dl class="kv mt-2 small">
            <dt><?= e($s['requester_name']) ?></dt>
            <dd><?= e(Swaps::planText($check['requester'])) ?> <?= icon('arrow-right') ?> <?= e(Swaps::planText($check['partner'])) ?></dd>
            <dt><?= e($s['partner_name']) ?></dt>
            <dd><?= e(Swaps::planText($check['partner'])) ?> <?= icon('arrow-right') ?> <?= e(Swaps::planText($check['requester'])) ?></dd>
          </dl>
          <?php endif; ?>
          <?php if ($s['reason'] !== null && $s['reason'] !== ''): ?><p class="small mt-2"><span class="muted"><?= e(t('schedule.reason')) ?>:</span> <?= e($s['reason']) ?></p><?php endif; ?>
          <?php if ($check['error'] !== null): ?><div class="mt-2"><?= alert('warning', t($check['error']), t('schedule.cannot_approve')) ?></div><?php endif; ?>
        </div>
        <div class="list-side btn-row">
          <?php if ($check['error'] === null): ?>
            <?= action_form(url('admin/schedule.php'), ['action' => 'swap_approve', 'id' => (int) $s['id']], t('common.approve'), 'primary', t('schedule.approve_confirm', ['date' => $swapDate($s)]), 'check') ?>
          <?php endif; ?>
          <details class="popover-form">
            <summary class="btn btn-secondary btn-sm"><?= icon('xmark') ?><span><?= e(t('common.reject')) ?></span></summary>
            <div class="popover-panel">
              <form method="post" action="<?= e(url('admin/schedule.php')) ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="swap_reject"><input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                <?= field_textarea('note', t('schedule.reject_reason'), '', [], ['required' => true, 'minlength' => '3', 'maxlength' => '255', 'id' => 'f-reject-' . (int) $s['id']]) ?>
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

<?php if ($waitingOwner || $waitingPartner): ?>
  <section class="card">
    <div class="card-head"><div><h2 class="card-title"><?= icon('hourglass-half') ?> <?= e(t('schedule.swaps_waiting_others')) ?></h2></div></div>
    <ul class="list">
<?php foreach (array_merge($waitingOwner, $waitingPartner) as $s): ?>
      <li class="list-item">
        <span class="list-icon neutral"><?= icon('right-left') ?></span>
        <div class="list-main">
          <p class="list-title"><?= $swapLine($s) ?></p>
          <p class="list-sub"><?= e($swapDate($s)) ?> · <?= e($s['status'] === 'pending_partner' ? t('schedule.waiting_partner', ['name' => $s['partner_name']]) : t('schedule.waiting_owner')) ?></p>
        </div>
        <div class="list-side"><?= status_badge('request', (string) $s['status']) ?></div>
      </li>
<?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>

  <section class="card">
    <div class="card-head"><div><h2 class="card-title"><?= icon('clock-rotate-left') ?> <?= e(t('schedule.swaps_recent')) ?></h2><p class="card-sub"><?= e(t('schedule.swaps_recent_help')) ?></p></div></div>
<?php if (!$recent): ?>
    <?= empty_state('right-left', t('schedule.swaps_recent_none')) ?>
<?php else: ?>
    <ul class="list">
<?php foreach ($recent as $s):
        $canRevoke = $s['status'] === 'approved' && (string) $s['swap_date'] >= $today && Swaps::canDecide($user, $s); ?>
      <li class="list-item">
        <span class="list-icon <?= $s['status'] === 'approved' ? '' : 'neutral' ?>"><?= icon('right-left') ?></span>
        <div class="list-main">
          <p class="list-title"><?= $swapLine($s) ?></p>
          <p class="list-sub"><?= e($swapDate($s)) ?><?= $s['decider_name'] ? ' · ' . e(t('schedule.decided_by', ['name' => $s['decider_name']])) : '' ?><?= $s['decision_note'] ? ' · “' . e($s['decision_note']) . '”' : '' ?></p>
        </div>
        <div class="list-side btn-row">
          <?= status_badge('request', (string) $s['status']) ?>
          <?php if ($canRevoke): ?>
          <details class="popover-form">
            <summary class="btn btn-ghost btn-sm"><?= icon('rotate-left') ?><span><?= e(t('schedule.revoke')) ?></span></summary>
            <div class="popover-panel">
              <form method="post" action="<?= e(url('admin/schedule.php')) ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="swap_revoke"><input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                <p class="small muted mb-2"><?= e(t('schedule.revoke_help')) ?></p>
                <?= field_textarea('note', t('schedule.revoke_reason'), '', [], ['required' => true, 'minlength' => '3', 'maxlength' => '200', 'id' => 'f-revoke-' . (int) $s['id']]) ?>
                <div class="btn-row mt-3"><button type="submit" class="btn btn-danger btn-sm"><?= e(t('schedule.revoke')) ?></button></div>
              </form>
            </div>
          </details>
          <?php endif; ?>
        </div>
      </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
  </section>
</div>
<?php endif; ?>
<?php page_end();
