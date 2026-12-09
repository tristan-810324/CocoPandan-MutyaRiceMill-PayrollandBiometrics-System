<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// My schedule (docs/system-flow.md 12.1): the week I work (shift, station, swaps, leave covers) and shift swaps.
// A swap needs the co-worker to accept, then an Admin to approve (the Owner when an Admin is one of the two).
$user = require_login();
$userId = (int) $user['id'];
$today = today();

if (!Auth::isStaff($user)) {
    page_start(['title' => t('nav.my_schedule'), 'active' => 'my_schedule', 'user' => $user]);
    echo '<section class="card"><div class="card-body">' . empty_state('user-shield', t('home.not_staff_title'), t('home.not_staff_text')) . '</div></section>';
    page_end();
    return;
}

$tabs = ['week' => 'myschedule.tab_week', 'swaps' => 'myschedule.tab_swaps'];
$tab = query('tab');
if (!isset($tabs[$tab])) {
    $tab = 'week';
}
$anchor = valid_date(query('date')) ? query('date') : $today;
$monday = add_days($anchor, -((int) date('N', strtotime($anchor)) - 1));
$sunday = add_days($monday, 6);
$tabLink = static fn (string $key, array $extra = []): string => url('employee/schedule.php', array_merge(['tab' => $key], $extra));

// Shift swap form
$formError = '';
$swapValues = ['partner_id' => '', 'swap_date' => $today, 'reason' => ''];
if (is_post()) {
    $action = input('action');
    if ($action === 'swap_request') {
        $tab = 'swaps';
        $swapValues = ['partner_id' => input('partner_id'), 'swap_date' => input('swap_date'), 'reason' => input('reason')];
        [$err] = Swaps::request($user, input_int('partner_id'), $swapValues['swap_date'], $swapValues['reason']);
        if ($err === null) {
            flash('success', t('myschedule.requested_ok'));
            redirect('employee/schedule.php', ['tab' => 'swaps']);
        }
        $formError = t($err);
    } elseif ($action === 'swap_accept' || $action === 'swap_decline') {
        $accept = $action === 'swap_accept';
        $err = Swaps::respond($user, input_int('swap_id'), $accept);
        flash($err === null ? 'success' : 'error', t($err ?? ($accept ? 'myschedule.accepted_ok' : 'myschedule.declined_ok')));
        redirect('employee/schedule.php', ['tab' => 'swaps']);
    } elseif ($action === 'swap_cancel') {
        $err = Swaps::cancel($user, input_int('swap_id'));
        flash($err === null ? 'success' : 'error', t($err ?? 'myschedule.cancelled_ok'));
        redirect('employee/schedule.php', ['tab' => 'swaps']);
    }
}

// Week view
$stations = [];
foreach (DB::all('SELECT id, name FROM stations') as $s) {
    $stations[(int) $s['id']] = (string) $s['name'];
}
$book = Schedule::load([$userId], $monday, $sunday);
$week = [];
for ($d = $monday; $d <= $sunday; $d = add_days($d, 1)) {
    $week[] = $book->day($userId, $d);
}
/** [css class, short text] for one day of the week strip. */
$cell = static function (array $day): array {
    if (!$day['employed']) {
        return ['shift-off', '—'];
    }
    if ($day['on_leave_full']) {
        return ['shift-leave', t('myschedule.leave_short')];
    }
    if ($day['holiday'] !== null) {
        return ['shift-holiday', t('myschedule.holiday_short')];
    }
    if ($day['scheduled'] && $day['shift'] !== null) {
        return [Schedule::shiftClass($day['shift']) . ($day['override'] === 'cover' ? ' shift-cover' : ''), shift_hours_short($day['shift'])];
    }
    return ['shift-off', $day['is_rest_day'] ? t('myschedule.rest_short') : t('schedule.off')];
};

$assignment = Employees::currentAssignment($userId, $today);

// Swaps
$partners = Swaps::partnerOptions($userId);
$swaps = Swaps::forUser($userId, 50);
$waiting = array_values(array_filter(
    $swaps,
    static fn (array $s): bool => (int) $s['partner_id'] === $userId && $s['status'] === 'pending_partner'
));
$swapRules = [
    t('myschedule.swap_rule_1', ['days' => Swaps::MAX_DAYS_AHEAD]),
    t('myschedule.swap_rule_2'),
    t('myschedule.swap_rule_3'),
    t('myschedule.swap_rule_4', ['hours' => Swaps::REST_HOURS]),
];

page_start([
    'title' => t('nav.my_schedule'),
    'subtitle' => t('myschedule.subtitle'),
    'active' => 'my_schedule',
    'user' => $user,
]);
?>
<nav class="tabs" aria-label="<?= e(t('myschedule.sections')) ?>">
<?php foreach ($tabs as $key => $label): ?>
  <a class="tab" href="<?= e($tabLink($key)) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= e(t($label)) ?><?php if ($key === 'swaps' && $waiting !== []): ?> <span class="count hot"><?= count($waiting) ?></span><?php endif; ?></a>
<?php endforeach; ?>
</nav>

<?php if ($tab === 'week'): ?>
<div class="row wrap between mt-4 mb-4">
  <div class="btn-row">
    <a class="btn btn-secondary btn-sm" href="<?= e($tabLink('week', ['date' => add_days($monday, -7)])) ?>"><?= icon('chevron-left') ?><span><?= e(t('schedule.prev_week')) ?></span></a>
    <a class="btn btn-secondary btn-sm" href="<?= e($tabLink('week')) ?>"><span><?= e(t('schedule.this_week')) ?></span></a>
    <a class="btn btn-secondary btn-sm" href="<?= e($tabLink('week', ['date' => add_days($monday, 7)])) ?>"><span><?= e(t('schedule.next_week')) ?></span><?= icon('chevron-right') ?></a>
  </div>
  <p class="strong"><?= e(fmt_date($monday, 'M j')) ?> – <?= e(fmt_date($sunday, 'M j, Y')) ?></p>
</div>

<section class="card">
  <div class="card-body">
    <div class="week" aria-label="<?= e(t('myschedule.week_label')) ?>">
<?php foreach ($week as $day):
        [$cls, $short] = $cell($day);
        $d = (string) $day['date'];
        $isToday = $d === $today;
?>
      <div class="day-card<?= $isToday ? ' today' : '' ?>">
        <div class="dname"><?= e(weekday_name((int) date('N', strtotime($d)))) ?></div>
        <div class="dnum"><?= e(date('j', strtotime($d))) ?></div>
        <div class="dshift <?= e($cls) ?>"><?= e($short) ?></div>
      </div>
<?php endforeach; ?>
    </div>
  </div>
</section>

<div class="grid-main mt-4">
  <section class="card">
    <div class="card-head"><div><h2 class="card-title"><?= e(t('myschedule.days_title')) ?></h2><p class="card-sub"><?= e(t('myschedule.days_help')) ?></p></div></div>
    <ul class="list">
<?php foreach ($week as $day):
        $d = (string) $day['date'];
        $isToday = $d === $today;
        $stationName = $day['station_id'] !== null ? ($stations[(int) $day['station_id']] ?? '') : '';
?>
      <li class="list-item">
        <span class="list-icon <?= $isToday ? 'accent' : 'neutral' ?>"><?= icon('calendar-day') ?></span>
        <div class="list-main">
          <div class="list-title"><?= e(weekday_name((int) date('N', strtotime($d)))) ?> <?= e(fmt_date($d, 'M j')) ?><?= $isToday ? ' · ' . e(t('home.today_label')) : '' ?></div>
          <div class="list-sub"><?= e($day['scheduled'] && $day['shift'] !== null ? shift_text($day['shift']) : $cell($day)[1]) ?></div>
          <?php if ($stationName !== '' && $day['scheduled']): ?><div class="list-sub"><?= e(t('home.at_station', ['station' => $stationName])) ?></div><?php endif; ?>
        </div>
        <div class="list-side">
<?php if ($day['override'] === 'swap'): ?><?= badge(t('schedule.swapped'), 'info') ?> <?php endif; ?>
<?php if ($day['override'] === 'cover'): ?><?= badge(t('schedule.cover'), 'info') ?> <?php endif; ?>
<?php if ($day['leave'] !== null): ?><?= badge(leave_type_name($day['leave']) . ($day['half_day'] === 'am' ? ' · ' . t('schedule.half_leave_am') : ($day['half_day'] === 'pm' ? ' · ' . t('schedule.half_leave_pm') : '')), 'accent') ?> <?php endif; ?>
<?php if ($day['holiday'] !== null): ?><?= badge((string) $day['holiday']['name'], 'accent') ?><?php endif; ?>
        </div>
      </li>
<?php endforeach; ?>
    </ul>
  </section>
  <aside class="stack">
    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= e(t('myschedule.fixed_title')) ?></h2></div>
      <div class="card-body stack-sm">
<?php if ($assignment === null): ?>
        <p class="muted small"><?= e(t('myschedule.no_assignment')) ?></p>
<?php else: ?>
        <p class="list-title"><?= e(shift_text(['name' => $assignment['shift_name'], 'start_time' => $assignment['start_time'], 'end_time' => $assignment['end_time']])) ?></p>
        <p class="small"><?= e(t('home.rest_days', ['days' => Schedule::restDaysLabel((string) $assignment['rest_days'])])) ?></p>
        <p class="tiny muted"><?= e(t('myschedule.since', ['date' => fmt_date((string) $assignment['effective_from'], 'M j, Y')])) ?></p>
<?php endif; ?>
        <p class="tiny muted"><?= e(t('myschedule.fixed_help')) ?></p>
      </div>
    </section>
    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= e(t('myschedule.legend_title')) ?></h2></div>
      <div class="card-body">
        <div class="legend">
          <span class="legend-item green"><?= e(t('schedule.legend_day')) ?></span>
          <span class="legend-item yellow"><?= e(t('schedule.legend_mid')) ?></span>
          <span class="legend-item red"><?= e(t('schedule.legend_night')) ?></span>
        </div>
      </div>
    </section>
  </aside>
</div>

<?php else: ?>
<?php if ($waiting !== []): ?>
<section class="card mt-4">
  <div class="card-head"><div><h2 class="card-title"><?= e(t('myschedule.waiting_title', ['n' => count($waiting)])) ?></h2><p class="card-sub"><?= e(t('myschedule.waiting_help')) ?></p></div></div>
  <ul class="list">
<?php foreach ($waiting as $s): ?>
    <li class="list-item">
      <span class="list-icon warning"><?= icon('right-left') ?></span>
      <div class="list-main">
        <div class="list-title"><?= e(t('myschedule.from', ['name' => (string) $s['requester_name']])) ?></div>
        <div class="list-sub"><?= e(fmt_date((string) $s['swap_date'], 'M j, Y')) ?><?= (string) $s['reason'] !== '' ? ' · ' . e((string) $s['reason']) : '' ?></div>
      </div>
      <div class="list-side btn-row">
        <?= action_form($tabLink('swaps'), ['action' => 'swap_accept', 'swap_id' => (string) $s['id']], t('myschedule.accept'), 'primary', t('myschedule.accept_confirm'), 'check') ?>
        <?= action_form($tabLink('swaps'), ['action' => 'swap_decline', 'swap_id' => (string) $s['id']], t('myschedule.decline'), 'secondary', t('myschedule.decline_confirm'), 'xmark') ?>
      </div>
    </li>
<?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<div class="grid-main mt-4">
  <section class="card">
    <div class="card-head"><div><h2 class="card-title"><?= e(t('myschedule.ask_title')) ?></h2><p class="card-sub"><?= e(t('myschedule.ask_help')) ?></p></div></div>
    <div class="card-body">
<?php if ($formError !== ''): ?>
      <?= alert('danger', $formError) ?>
<?php endif; ?>
<?php if ($partners === []): ?>
      <?= empty_state('user-group', t('myschedule.no_partners_title'), t('myschedule.no_partners_text')) ?>
<?php else: ?>
      <form method="post" action="<?= e($tabLink('swaps')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="swap_request">
        <?= field_select('partner_id', t('myschedule.f_partner'), $partners, (string) $swapValues['partner_id'], [], ['required' => true], '', t('common.choose')) ?>
        <?= field_input('swap_date', t('myschedule.f_date'), (string) $swapValues['swap_date'], [], ['type' => 'date', 'required' => true, 'min' => $today, 'max' => add_days($today, Swaps::MAX_DAYS_AHEAD)], t('myschedule.f_date_help', ['days' => Swaps::MAX_DAYS_AHEAD])) ?>
        <?= field_input('reason', t('myschedule.f_reason'), (string) $swapValues['reason'], [], ['maxlength' => 255], '') ?>
        <div class="btn-row">
          <button type="submit" class="btn btn-primary"><?= icon('paper-plane') ?><span><?= e(t('myschedule.send_request')) ?></span></button>
        </div>
      </form>
<?php endif; ?>
    </div>
  </section>
  <aside class="stack">
    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= e(t('myschedule.rules_title')) ?></h2></div>
      <div class="card-body stack-sm">
<?php foreach ($swapRules as $rule): ?>
        <p class="small"><?= e($rule) ?></p>
<?php endforeach; ?>
      </div>
    </section>
  </aside>
</div>

<section class="card mt-4">
  <div class="card-head"><div><h2 class="card-title"><?= e(t('myschedule.history_title')) ?></h2><p class="card-sub"><?= e(t('myschedule.history_help')) ?></p></div></div>
<?php if ($swaps === []): ?>
  <div class="card-body"><?= empty_state('right-left', t('myschedule.history_none')) ?></div>
<?php else: ?>
  <ul class="list">
<?php foreach ($swaps as $s):
        $isRequester = (int) $s['requester_id'] === $userId;
        $other = $isRequester ? (string) $s['partner_name'] : (string) $s['requester_name'];
        $canCancel = in_array($s['status'], ['pending_partner', 'pending_admin'], true)
            && ($isRequester || ($s['status'] === 'pending_admin'));
?>
    <li class="list-item">
      <span class="list-icon neutral"><?= icon('right-left') ?></span>
      <div class="list-main">
        <div class="list-title"><?= e(fmt_date((string) $s['swap_date'], 'M j, Y')) ?> · <?= e(t('myschedule.with', ['name' => $other])) ?></div>
        <div class="list-sub"><?= e($isRequester ? t('myschedule.you_asked') : t('myschedule.asked_you')) ?><?= (string) $s['reason'] !== '' ? ' · ' . e((string) $s['reason']) : '' ?></div>
<?php if ((string) $s['decision_note'] !== ''): ?>
        <div class="list-sub"><?= e(t('myschedule.decision_note', ['note' => (string) $s['decision_note']])) ?></div>
<?php endif; ?>
      </div>
      <div class="list-side">
        <?= status_badge('request', (string) $s['status']) ?>
<?php if ($canCancel): ?>
        <div class="mt-2"><?= action_form($tabLink('swaps'), ['action' => 'swap_cancel', 'swap_id' => (string) $s['id']], t('myschedule.cancel'), 'secondary', t('myschedule.cancel_confirm'), 'ban') ?></div>
<?php endif; ?>
      </div>
    </li>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>
<?php endif; ?>
<?php page_end();
