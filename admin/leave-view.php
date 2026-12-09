<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// One leave request: replacement per day (docs/system-flow.md 6.4) and the decision (6.3).
// Admins handle staff leave, the Owner handles Admin leave. Nobody decides their own leave.
$user = require_role('admin', 'owner');
$me = (int) $user['id'];
$requestId = query_int('id');
$req = $requestId > 0 ? Leave::detail($requestId) : null;
if ($req === null || !Leave::visibleTo($user, $req)) {
    abort(404);
}

if (is_post()) {
    $action = input('action');
    $err = null;
    $ok = 'leave.saved';
    switch ($action) {
        case 'assign':
            $err = Leave::assignCover($me, input_int('coverage_id'), input_int('user_id'));
            $ok = 'leave.cover_assigned_ok';
            break;
        case 'accept_gap':
            $err = Leave::acceptGap($me, input_int('coverage_id'));
            $ok = 'leave.gap_accepted_ok';
            break;
        case 'search_again':
            $err = Leave::searchAgain($me, $requestId);
            $ok = 'leave.search_again_ok';
            break;
        case 'approve':
        case 'reject':
        case 'recommend_approve':
        case 'recommend_reject':
            $err = Leave::decide($user, $requestId, $action, input('note'));
            $ok = 'leave.decision_' . $action;
            break;
        default:
            $err = 'common.err_not_found';
    }
    flash($err === null ? 'success' : 'error', t($err ?? $ok));
    redirect('admin/leave-view.php', ['id' => $requestId]);
}

$coverage = Leave::coverageRows($requestId);
$decisions = Leave::decisionsFor($user, $req);
$canCover = Leave::canCover($user, $req);
$isOpen = in_array((string) $req['status'], Leave::OPEN, true);
$history = Leave::history($requestId);
$urgent = $isOpen ? Leave::urgency($req) : null;
$adminRequester = (string) $req['requester_role'] === 'admin';
$fixable = ['searching', 'requested', 'none_found'];
$unresolved = 0;
$gaps = 0;
foreach ($coverage as $c) {
    if (in_array((string) $c['status'], $fixable, true)) {
        $unresolved++;
    }
    if ((string) $c['status'] === 'none_found') {
        $gaps++;
    }
}

// Who can take each open day, best first. The manual list also offers people already working (overtime).
$picks = [];
if ($canCover) {
    foreach ($coverage as $c) {
        if (!in_array((string) $c['status'], $fixable, true)) {
            continue;
        }
        $list = [];
        foreach (Leave::candidates($c, $req, true, true) as $cand) {
            $label = $cand['name'] . ' · ' . $cand['code'] . ' · ' . t('leave.week_hours', ['hours' => minutes_label((int) $cand['week_minutes'])]);
            if ($cand['on_duty']) {
                $label .= ' · ' . t('leave.on_duty_ot');
            }
            $list[(int) $cand['id']] = $label;
        }
        $picks[(int) $c['id']] = $list;
    }
}

$urgencyTone = ['red' => 'danger', 'yellow' => 'warning', 'green' => 'success'];

page_start([
    'title' => (string) $req['full_name'] . ' · ' . leave_type_name($req),
    'subtitle' => Leave::rangeText($req) . ' · ' . t('leave.days_count', ['days' => num((float) $req['days'])]),
    'active' => 'leave',
    'user' => $user,
    'actions' => button_link(url('admin/leave.php'), t('leave.back_to_queue'), 'secondary', 'arrow-left'),
]);
?>
<?php if ($isOpen && $gaps > 0): ?>
<div class="mb-4"><?= alert('warning', t('leave.gap_banner', ['n' => $gaps]), t('leave.gap_title'), 'triangle-exclamation') ?></div>
<?php endif; ?>

<div class="grid-main">
  <div class="stack">
    <section class="card">
      <div class="card-head">
        <div><h2 class="card-title"><?= icon('user-group') ?> <?= e(t('leave.cover_title')) ?></h2><p class="card-sub"><?= e(t('leave.cover_help')) ?></p></div>
<?php if ($canCover && $gaps > 0 && in_array((string) $req['status'], ['waiting_admin', 'waiting_owner'], true)): ?>
        <?= action_form(url('admin/leave-view.php', ['id' => $requestId]), ['action' => 'search_again'], t('leave.search_again'), 'secondary', null, 'arrows-rotate') ?>
<?php endif; ?>
      </div>
<?php if (!$coverage): ?>
      <?= empty_state('circle-check', t('leave.cover_not_needed'), t('leave.cover_not_needed_text')) ?>
<?php else: ?>
      <div class="table-wrap"><table class="table">
        <thead><tr>
          <th><?= e(t('leave.col_date')) ?></th>
          <th><?= e(t('leave.col_shift')) ?></th>
          <th><?= e(t('leave.col_status')) ?></th>
          <th><?= e(t('leave.col_who')) ?></th>
        </tr></thead>
        <tbody>
<?php foreach ($coverage as $c):
        $cid = (int) $c['id'];
        $cStatus = (string) $c['status']; ?>
          <tr>
            <td>
              <strong><?= e(fmt_date((string) $c['cover_date'])) ?></strong>
              <div class="tiny muted"><?= e(weekday_name((int) date('N', strtotime((string) $c['cover_date'])))) ?></div>
            </td>
            <td>
<?php if ($c['shift_name'] !== null && $c['start_time'] !== null): ?>
              <div><?= e((string) $c['shift_name']) ?></div>
              <div class="tiny muted"><?= e(shift_hours_short(['start_time' => (string) $c['start_time'], 'end_time' => (string) $c['end_time']])) ?><?= $c['station_name'] ? ' · ' . e((string) $c['station_name']) : '' ?></div>
<?php else: ?>
              <span class="muted small"><?= e(t('schedule.no_shift')) ?></span>
<?php endif; ?>
            </td>
            <td><?= status_badge('coverage', $cStatus) ?></td>
            <td>
<?php if (in_array($cStatus, ['accepted', 'assigned'], true)): ?>
              <strong><?= e((string) $c['covered_name']) ?></strong>
              <div class="tiny muted"><?= e($cStatus === 'assigned' ? t('leave.by_admin') : t('leave.accepted_by_them')) ?></div>
<?php elseif ($cStatus === 'requested'): ?>
              <strong><?= e((string) $c['asked_name']) ?></strong>
              <div class="tiny muted"><?= e(t('leave.asked_until', ['time' => fmt_datetime((string) $c['asked_until'])])) ?></div>
<?php elseif ($cStatus === 'searching'): ?>
              <span class="muted small"><?= e(t('leave.searching_now')) ?></span>
<?php elseif ($cStatus === 'none_found'): ?>
              <span class="muted small"><?= e(t('leave.nobody_yet')) ?></span>
<?php elseif ($cStatus === 'gap_accepted'): ?>
              <span class="muted small"><?= e(t('leave.gap_accepted_text')) ?></span>
<?php elseif ($cStatus === 'released'): ?>
              <span class="muted small"><?= e(t('leave.cover_released')) ?></span>
<?php else: ?>
              <span class="muted small"><?= e(t('leave.cover_past')) ?></span>
<?php endif; ?>
            </td>
          </tr>
<?php if (isset($picks[$cid])): ?>
          <tr class="cover-actions">
            <td colspan="4">
              <div class="btn-row">
<?php if ($picks[$cid]): ?>
                <form method="post" action="<?= e(url('admin/leave-view.php', ['id' => $requestId])) ?>" class="btn-row">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="assign">
                  <input type="hidden" name="coverage_id" value="<?= $cid ?>">
                  <label class="sr-only" for="f-pick-<?= $cid ?>"><?= e(t('leave.pick_person')) ?></label>
                  <select class="input input-sm" id="f-pick-<?= $cid ?>" name="user_id" required>
                    <option value=""><?= e(t('leave.pick_person')) ?></option>
<?php foreach ($picks[$cid] as $pid => $plabel): ?>
                    <option value="<?= (int) $pid ?>"><?= e($plabel) ?></option>
<?php endforeach; ?>
                  </select>
                  <button class="btn btn-primary btn-sm" type="submit"><?= icon('user-plus') ?><span><?= e(t('leave.assign')) ?></span></button>
                </form>
<?php else: ?>
                <span class="muted small"><?= e(t('leave.pick_none')) ?></span>
<?php endif; ?>
                <?= action_form(url('admin/leave-view.php', ['id' => $requestId]), ['action' => 'accept_gap', 'coverage_id' => $cid], t('leave.accept_gap'), 'secondary', t('leave.accept_gap_confirm'), 'hand') ?>
              </div>
            </td>
          </tr>
<?php endif; ?>
<?php endforeach; ?>
        </tbody>
      </table></div>
<?php endif; ?>
    </section>

    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= icon('clock-rotate-left') ?> <?= e(t('leave.history_title')) ?></h2></div>
      <div class="card-body">
<?php if (!$history): ?>
        <p class="muted small"><?= e(t('leave.history_none')) ?></p>
<?php else: ?>
        <ul class="timeline">
<?php foreach ($history as $h): ?>
          <li class="<?= $h['result'] === 'failed' ? 'bad' : ($h['result'] === 'warning' ? 'warn' : '') ?>">
            <p class="timeline-title"><?= e((string) $h['message']) ?></p>
            <p class="timeline-meta"><?= e($h['actor_name'] !== null ? (string) $h['actor_name'] : t('leave.system')) ?> · <?= e(fmt_datetime((string) $h['created_at'])) ?></p>
          </li>
<?php endforeach; ?>
        </ul>
<?php endif; ?>
      </div>
    </section>
  </div>

  <aside class="stack">
    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= icon('umbrella-beach') ?> <?= e(t('leave.request_title')) ?></h2></div>
      <div class="card-body">
        <dl class="kv">
          <dt><?= e(t('leave.f_employee')) ?></dt>
          <dd><?= e((string) $req['full_name']) ?> <span class="tiny muted"><?= e((string) $req['employee_code']) ?><?= $req['station_name'] ? ' · ' . e((string) $req['station_name']) : '' ?></span></dd>
          <dt><?= e(t('leave.f_status')) ?></dt>
          <dd><?= status_badge('leave', (string) $req['status']) ?><?php if ($urgent !== null): ?> <?= badge(t('leave.urgency_' . $urgent), $urgencyTone[$urgent] ?? 'neutral') ?><?php endif; ?></dd>
          <dt><?= e(t('leave.f_leave')) ?></dt>
          <dd><?= e(leave_type_name($req)) ?><?= (int) $req['is_paid'] === 1 ? '' : ' <span class="tiny muted">' . e(t('leave.unpaid')) . '</span>' ?></dd>
          <dt><?= e(t('leave.f_dates')) ?></dt>
          <dd><?= e(Leave::rangeText($req)) ?></dd>
          <dt><?= e(t('leave.f_days')) ?></dt>
          <dd><?= e(num((float) $req['days'])) ?></dd>
          <dt><?= e(t('leave.f_reason')) ?></dt>
          <dd class="pre-line"><?= e((string) $req['reason']) ?></dd>
<?php if ($req['attachment_path'] !== null): ?>
          <dt><?= e(t('leave.f_attachment')) ?></dt>
          <dd><a href="<?= e(url('file.php', ['kind' => 'leave', 'id' => $requestId])) ?>" target="_blank" rel="noopener"><?= icon('paperclip') ?> <?= e(t('leave.view_attachment')) ?></a></dd>
<?php endif; ?>
          <dt><?= e(t('leave.f_filed')) ?></dt>
          <dd><?= e(fmt_datetime((string) $req['created_at'])) ?></dd>
          <dt><?= e(t('leave.f_decider')) ?></dt>
          <dd><?= e($adminRequester ? t('leave.decider_owner') : ((int) $req['needs_owner'] === 1 ? t('leave.decider_admin_then_owner') : t('leave.decider_admin'))) ?></dd>
        </dl>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= icon('gavel') ?> <?= e(t('leave.decision_title')) ?></h2></div>
      <div class="card-body stack">
<?php if ($req['admin_recommendation'] !== null): ?>
        <?= alert('info', t('leave.recommends_' . $req['admin_recommendation']) . ($req['admin_note'] ? ' — ' . $req['admin_note'] : ''), t('leave.admin_review_title'), 'user-shield') ?>
<?php endif; ?>
<?php if ($decisions): ?>
<?php if ($unresolved > 0 && array_intersect($decisions, ['approve', 'recommend_approve'])): ?>
        <?= alert('warning', t('leave.approve_blocked', ['n' => $unresolved]), null, 'triangle-exclamation') ?>
<?php endif; ?>
        <form method="post" action="<?= e(url('admin/leave-view.php', ['id' => $requestId])) ?>" class="stack">
          <?= csrf_field() ?>
          <?= field_textarea('note', t('leave.note_label'), '', [], ['maxlength' => '500', 'rows' => '3'], t('leave.note_help')) ?>
          <div class="btn-row">
<?php foreach ($decisions as $d):
            $variant = in_array($d, ['approve', 'recommend_approve'], true) ? 'primary' : ($d === 'reject' ? 'danger' : 'secondary');
            $dIcon = str_ends_with($d, 'approve') ? 'check' : ($d === 'reject' ? 'xmark' : 'paper-plane'); ?>
            <button type="submit" name="action" value="<?= e($d) ?>" class="btn btn-<?= e($variant) ?> btn-sm"><?= icon($dIcon) ?><span><?= e(t('leave.do_' . $d)) ?></span></button>
<?php endforeach; ?>
          </div>
        </form>
<?php elseif ($isOpen): ?>
        <?= alert('info', t('leave.info_' . $req['status'])) ?>
<?php else: ?>
        <dl class="kv">
          <dt><?= e(t('leave.f_status')) ?></dt>
          <dd><?= status_badge('leave', (string) $req['status']) ?></dd>
<?php if ($req['status'] === 'cancelled'): ?>
          <dt><?= e(t('leave.cancelled_at')) ?></dt>
          <dd><?= e(fmt_datetime((string) $req['cancelled_at'])) ?></dd>
<?php else: ?>
          <dt><?= e(t('leave.decided_by')) ?></dt>
          <dd><?= e($req['decider_name'] !== null ? (string) $req['decider_name'] : '—') ?></dd>
          <dt><?= e(t('leave.decided_at')) ?></dt>
          <dd><?= e(fmt_datetime($req['decided_at'] !== null ? (string) $req['decided_at'] : null)) ?></dd>
<?php endif; ?>
          <dt><?= e(t('leave.note_label')) ?></dt>
          <dd class="pre-line"><?= e($req['decision_note'] !== null && $req['decision_note'] !== '' ? (string) $req['decision_note'] : '—') ?></dd>
        </dl>
<?php endif; ?>
      </div>
    </section>
  </aside>
</div>
<?php page_end();
