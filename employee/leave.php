<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// My leave (docs/system-flow.md 6.2, 6.4, 6.6, 12.1): file a request with a live credit and approval
// preview, follow my requests and cancel before the leave starts, and answer replacement requests.
// Accounts without an employee profile (for example the Owner) see a notice instead of the form.
$user = require_login();
$userId = (int) $user['id'];
$canFile = Auth::isStaff($user);

$tabs = [
    'file' => 'leave.tab_file',
    'mine' => 'leave.tab_mine',
    'cover' => 'leave.tab_cover',
];
$tab = query('tab');
if (!isset($tabs[$tab])) {
    $tab = 'file';
}
$tabLink = static fn (string $key): string => url('employee/leave.php', $key === 'file' ? [] : ['tab' => $key]);

$errors = [];
$values = ['leave_type_id' => '', 'start_date' => '', 'end_date' => '', 'half_day' => 'none', 'reason' => ''];

if (is_post()) {
    $action = input('action');
    if ($action === 'file' && $canFile) {
        $values = [
            'leave_type_id' => input('leave_type_id'),
            'start_date' => input('start_date'),
            'end_date' => input('end_date'),
            'half_day' => input('half_day', 'none'),
            'reason' => input('reason'),
        ];
        $tab = 'file';
        // The attachment is stored first. If the request is refused, the stored file is removed again.
        $upload = Upload::store('attachment', 'leave', Upload::DOCUMENTS, Upload::MAX_DOCUMENT);
        if ($upload['error'] !== null) {
            $errors = ['attachment' => t($upload['error'])];
        } else {
            $end = $values['end_date'] !== '' ? $values['end_date'] : $values['start_date'];
            $result = Leave::submit($user, input_int('leave_type_id'), $values['start_date'], $end, $values['half_day'], $values['reason'], $upload['path']);
            if ($result['ok']) {
                flash('success', t('leave.filed_ok'));
                redirect('employee/leave.php', ['tab' => 'mine']);
            }
            Upload::delete($upload['path']);
            $errors = $result['errors'];
        }
    } elseif ($action === 'cover_accept' || $action === 'cover_decline') {
        $accept = $action === 'cover_accept';
        $err = Leave::respondCover($userId, input_int('cover_id'), $accept);
        flash($err === null ? 'success' : 'error', t($err ?? ($accept ? 'leave.cover_accepted_ok' : 'leave.cover_declined_ok')));
        redirect('employee/leave.php', ['tab' => 'cover']);
    } elseif ($action === 'cancel') {
        $err = Leave::cancel($userId, input_int('request_id'));
        flash($err === null ? 'success' : 'error', t($err ?? 'leave.cancelled_ok'));
        redirect('employee/leave.php', ['tab' => 'mine']);
    }
}

$typeOptions = [];
foreach (Leave::types() as $id => $type) {
    $typeOptions[(string) $id] = Leave::typeName($type);
}
$balances = Leave::balances($userId, (int) date('Y'));
$mine = Leave::mine($userId);
$covers = Leave::myCovers($userId);
$openCovers = count(array_filter($covers, static fn (array $c): bool => $c['is_open']));
$replyHours = Settings::int('replacement_reply_hours');

// Waiting text for my open requests (who is deciding now).
$waitText = [
    'waiting_replacement' => 'leave.mine_wait_replacement',
    'waiting_admin' => 'leave.mine_wait_admin',
    'waiting_owner' => 'leave.mine_wait_owner',
];
$dateLabel = static fn (string $date): string => weekday_name((int) date('N', strtotime($date))) . ', ' . fmt_date($date, 'M j, Y');

page_start([
    'title' => t('leave.my_title'),
    'subtitle' => t('leave.my_subtitle'),
    'active' => 'my_leave',
    'user' => $user,
]);
?>
<?php if ($openCovers > 0 && $tab !== 'cover'): ?>
  <?= alert('warning', t('leave.cover_alert_text'), t('leave.cover_alert_title', ['n' => $openCovers]), 'user-clock') ?>
  <div class="btn-row mt-3 mb-4"><?= button_link($tabLink('cover'), t('leave.cover_open_btn'), 'primary', 'arrow-right') ?></div>
<?php endif; ?>

<nav class="tabs" aria-label="<?= e(t('leave.sections')) ?>">
<?php foreach ($tabs as $key => $label): ?>
  <a class="tab" href="<?= e($tabLink($key)) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= e(t($label)) ?><?php if ($key === 'cover' && $openCovers > 0): ?> <span class="count hot"><?= $openCovers ?></span><?php endif; ?></a>
<?php endforeach; ?>
</nav>

<?php if ($tab === 'file'): ?>
<div class="grid-main">
  <section class="card">
    <div class="card-head">
      <div>
        <h2 class="card-title"><?= e(t('leave.file_title')) ?></h2>
        <p class="card-sub"><?= e(t('leave.file_help')) ?></p>
      </div>
    </div>
    <div class="card-body">
      <?php if (!$canFile): ?>
        <?= alert('warning', t('leave.not_staff')) ?>
      <?php else: ?>
        <?= error_summary($errors) ?>
        <form method="post" action="<?= e(url('employee/leave.php', ['tab' => 'file'])) ?>" enctype="multipart/form-data" data-leave-form>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="file">
          <div class="form-grid">
            <?= field_select('leave_type_id', t('leave.f_type'), $typeOptions, (string) $values['leave_type_id'], $errors, ['required' => true], '', t('common.choose')) ?>
            <?= field_select('half_day', t('leave.f_half'), ['none' => t('leave.half_none'), 'am' => t('leave.half_am'), 'pm' => t('leave.half_pm')], (string) $values['half_day'], $errors, [], t('leave.half_help')) ?>
            <?= field_input('start_date', t('leave.f_start'), (string) $values['start_date'], $errors, ['type' => 'date', 'required' => true]) ?>
            <?= field_input('end_date', t('leave.f_end'), (string) $values['end_date'], $errors, ['type' => 'date', 'required' => true]) ?>
          </div>
          <?= field_textarea('reason', t('leave.f_reason'), (string) $values['reason'], $errors, ['required' => true, 'maxlength' => 1000, 'rows' => 3], t('leave.reason_help')) ?>
          <div class="field">
            <label class="label" for="f-attachment"><?= e(t('leave.f_attachment')) ?></label>
            <input class="input" type="file" id="f-attachment" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf"<?= isset($errors['attachment']) ? ' aria-invalid="true" aria-describedby="err-attachment"' : '' ?>>
            <p class="field-help"><?= e(t('leave.attach_help')) ?></p>
            <?= field_error($errors, 'attachment') ?>
          </div>
          <div class="btn-row">
            <button type="submit" class="btn btn-primary"><?= icon('paper-plane') ?><span><?= e(t('leave.submit')) ?></span></button>
          </div>
        </form>
      <?php endif; ?>
    </div>
  </section>
  <aside class="stack">
    <?php if ($canFile): ?>
    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= e(t('leave.preview_title')) ?></h2></div>
      <div class="card-body">
        <div id="leave-preview" class="preview-box" aria-live="polite"
             data-url="<?= e(url('employee/leave-preview.php')) ?>"
             data-empty="<?= e(t('leave.preview_empty')) ?>"
             data-checking="<?= e(t('leave.preview_checking')) ?>"
             data-error="<?= e(t('leave.preview_error')) ?>">
          <p class="muted small"><?= e(t('leave.preview_empty')) ?></p>
        </div>
      </div>
    </section>
    <?php endif; ?>
    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= e(t('leave.credits_title')) ?></h2></div>
      <div class="card-body"><?= leave_balance_list($balances) ?></div>
    </section>
  </aside>
</div>

<?php elseif ($tab === 'mine'): ?>
<section class="card">
  <div class="card-head">
    <div>
      <h2 class="card-title"><?= e(t('leave.mine_title')) ?></h2>
      <p class="card-sub"><?= e(t('leave.mine_cancel_hint')) ?></p>
    </div>
  </div>
  <?php if (!$mine): ?>
    <div class="card-body"><?= empty_state('umbrella-beach', t('leave.mine_empty')) ?></div>
  <?php else: ?>
    <ul class="list">
      <?php foreach ($mine as $r):
          $open = in_array($r['status'], Leave::OPEN, true);
          $tone = $r['status'] === 'approved' ? 'accent' : ($open ? 'warning' : 'neutral');
      ?>
        <li class="list-item">
          <span class="list-icon <?= e($tone) ?>"><?= icon('umbrella-beach') ?></span>
          <div class="list-main">
            <div class="list-title"><?= e(leave_type_name($r)) ?></div>
            <div class="list-sub"><?= e(Leave::rangeText($r)) ?> · <?= e(t('leave.days_count', ['days' => num((float) $r['days'])])) ?></div>
            <div class="list-sub"><?= e(t('leave.mine_filed', ['when' => time_ago((string) $r['created_at'])])) ?></div>
            <?php if ($open && isset($waitText[$r['status']])): ?>
              <div class="list-sub"><?= e(t($waitText[$r['status']])) ?></div>
            <?php endif; ?>
            <?php if ($r['status'] === 'rejected' && (string) $r['decision_note'] !== ''): ?>
              <div class="list-sub"><?= e(t('leave.mine_note', ['note' => (string) $r['decision_note']])) ?></div>
            <?php endif; ?>
          </div>
          <div class="list-side">
            <?= status_badge('leave', (string) $r['status']) ?>
            <?php if (!empty($r['can_cancel'])): ?>
              <div class="mt-2"><?= action_form($tabLink('mine'), ['action' => 'cancel', 'request_id' => (string) $r['id']], t('leave.cancel'), 'secondary', t('leave.cancel_confirm'), 'ban') ?></div>
            <?php endif; ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<?php else: ?>
<div class="grid-main">
  <section class="card">
    <div class="card-head">
      <div>
        <h2 class="card-title"><?= e(t('leave.my_cover_title')) ?></h2>
        <p class="card-sub"><?= e(t('leave.cover_intro')) ?></p>
      </div>
    </div>
    <?php if (!$covers): ?>
      <div class="card-body"><?= empty_state('user-check', t('leave.cover_empty')) ?></div>
    <?php else: ?>
      <ul class="list">
        <?php foreach ($covers as $c):
            $shift = $c['shift_name'] !== null
                ? ['name' => (string) $c['shift_name'], 'start_time' => (string) $c['start_time'], 'end_time' => (string) $c['end_time']]
                : null;
            $shown = $c['status'] === 'pending' && !$c['is_open'] ? 'expired' : (string) $c['status'];
            $minutesLeft = max(1, (int) floor((strtotime((string) $c['expires_at']) - time()) / 60));
            $where = array_filter([(string) $c['station_name'], $shift !== null ? shift_text($shift) : t('schedule.no_shift')]);
        ?>
          <li class="list-item">
            <span class="list-icon <?= $c['is_open'] ? 'warning' : 'neutral' ?>"><?= icon($c['is_open'] ? 'user-clock' : 'calendar-check') ?></span>
            <div class="list-main">
              <div class="list-title"><?= e($dateLabel((string) $c['cover_date'])) ?></div>
              <div class="list-sub"><?= e(t('leave.cover_for', ['name' => (string) $c['requester_name']])) ?></div>
              <div class="list-sub"><?= e(implode(' · ', $where)) ?></div>
              <?php if ($c['is_open']): ?>
                <div class="list-sub"><strong><?= e(t('leave.cover_time_left', ['time' => minutes_label($minutesLeft)])) ?></strong></div>
              <?php endif; ?>
            </div>
            <div class="list-side">
              <?= status_badge('request', $shown) ?>
              <?php if ($c['is_open']): ?>
                <div class="btn-row mt-2">
                  <?= action_form($tabLink('cover'), ['action' => 'cover_accept', 'cover_id' => (string) $c['cover_id']], t('leave.cover_accept'), 'primary', t('leave.cover_accept_confirm'), 'check') ?>
                  <?= action_form($tabLink('cover'), ['action' => 'cover_decline', 'cover_id' => (string) $c['cover_id']], t('leave.cover_decline'), 'secondary', t('leave.cover_decline_confirm'), 'xmark') ?>
                </div>
              <?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
  <aside class="stack">
    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= e(t('leave.cover_help_title')) ?></h2></div>
      <div class="card-body">
        <div class="stack-sm">
          <p class="small"><?= e(t('leave.cover_help_1')) ?></p>
          <p class="small"><?= e(t('leave.cover_help_2', ['hours' => $replyHours])) ?></p>
          <p class="small"><?= e(t('leave.cover_help_3')) ?></p>
        </div>
      </div>
    </section>
  </aside>
</div>
<?php endif; ?>

<?php if ($canFile && $tab === 'file'): ?>
<script src="<?= e(asset('assets/js/leave-form.js')) ?>" defer></script>
<?php endif; ?>
<?php page_end();
