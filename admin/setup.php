<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Stations (work areas) and shifts
$user = require_role('admin', 'owner');
$errors = [];
$form = '';

if (is_post()) {
    $action = input('action');
    $id = input_int('id');
    switch ($action) {
        case 'station_save':
            $name = preg_replace('/\s+/', ' ', input('name')) ?? '';
            $min = input_int('min_staff', -1);
            if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
                $errors['name'] = t('setup.err_name');
            } elseif (DB::value('SELECT id FROM stations WHERE name = ? AND id <> ?', [$name, $id]) !== null) {
                $errors['name'] = t('setup.err_name_taken');
            }
            if ($min < 0 || $min > 200) {
                $errors['min_staff'] = t('setup.err_min_staff');
            }
            if (!$errors) {
                if ($id > 0) {
                    DB::exec('UPDATE stations SET name = ?, min_staff = ? WHERE id = ?', [$name, $min, $id]);
                    Audit::log('schedule.station_updated', 'Station "' . $name . '" updated', 'station', $id, 'ok', ['min_staff' => $min]);
                } else {
                    $id = DB::insert('INSERT INTO stations (name, min_staff) VALUES (?, ?)', [$name, $min]);
                    Audit::log('schedule.station_created', 'Station "' . $name . '" added', 'station', $id, 'ok', ['min_staff' => $min]);
                }
                flash('success', t('setup.station_saved'));
                redirect('admin/setup.php');
            }
            $form = 'station';
            break;
        case 'station_toggle':
            $row = DB::one('SELECT * FROM stations WHERE id = ?', [$id]);
            if ($row !== null) {
                $active = (int) $row['is_active'] === 1 ? 0 : 1;
                DB::exec('UPDATE stations SET is_active = ? WHERE id = ?', [$active, $id]);
                Audit::log($active ? 'schedule.station_enabled' : 'schedule.station_disabled', 'Station "' . $row['name'] . '" ' . ($active ? 'enabled' : 'disabled'), 'station', $id);
                flash('success', t($active ? 'setup.station_enabled' : 'setup.station_disabled'));
            }
            redirect('admin/setup.php');
            // no break
        case 'shift_save':
            $name = preg_replace('/\s+/', ' ', input('name')) ?? '';
            $start = input('start_time');
            $end = input('end_time');
            $break = input_int('break_minutes', -1);
            $inUse = $id > 0 && (int) DB::value('SELECT COUNT(*) FROM shift_assignments WHERE shift_id = ?', [$id]) > 0;
            $old = $id > 0 ? DB::one('SELECT * FROM shifts WHERE id = ?', [$id]) : null;
            if ($id > 0 && $old === null) {
                redirect('admin/setup.php');
            }
            if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
                $errors['name'] = t('setup.err_name');
            } elseif (DB::value('SELECT id FROM shifts WHERE name = ? AND id <> ?', [$name, $id]) !== null) {
                $errors['name'] = t('setup.err_name_taken');
            }
            if ($inUse && $old !== null) {
                // Times of a shift in use cannot change (past days would change). Make a new shift instead.
                $start = substr((string) $old['start_time'], 0, 5);
                $end = substr((string) $old['end_time'], 0, 5);
            }
            if (!valid_time($start)) {
                $errors['start_time'] = t('form.invalid_time');
            }
            if (!valid_time($end)) {
                $errors['end_time'] = t('form.invalid_time');
            }
            if (!$errors) {
                $s = (int) substr($start, 0, 2) * 60 + (int) substr($start, 3, 2);
                $e2 = (int) substr($end, 0, 2) * 60 + (int) substr($end, 3, 2);
                $length = $e2 > $s ? $e2 - $s : $e2 + 1440 - $s;
                if ($length < 120 || $length > 16 * 60) {
                    $errors['end_time'] = t('setup.err_shift_length');
                } elseif ($break < 0 || $break > 180 || $break >= $length - 60) {
                    $errors['break_minutes'] = t('setup.err_break');
                }
            }
            if (!$errors) {
                if ($id > 0) {
                    DB::exec('UPDATE shifts SET name = ?, start_time = ?, end_time = ?, break_minutes = ? WHERE id = ?', [$name, $start . ':00', $end . ':00', $break, $id]);
                    Audit::log('schedule.shift_updated', 'Shift "' . $name . '" updated', 'shift', $id, 'ok', ['start' => $start, 'end' => $end, 'break' => $break]);
                } else {
                    $id = DB::insert('INSERT INTO shifts (name, start_time, end_time, break_minutes) VALUES (?, ?, ?, ?)', [$name, $start . ':00', $end . ':00', $break]);
                    Audit::log('schedule.shift_created', 'Shift "' . $name . '" added', 'shift', $id, 'ok', ['start' => $start, 'end' => $end, 'break' => $break]);
                }
                Schedule::forgetCache();
                flash('success', t('setup.shift_saved'));
                redirect('admin/setup.php');
            }
            $form = 'shift';
            break;
        case 'shift_toggle':
            $row = DB::one('SELECT * FROM shifts WHERE id = ?', [$id]);
            if ($row !== null) {
                $active = (int) $row['is_active'] === 1 ? 0 : 1;
                if (!$active && (int) DB::value('SELECT COUNT(*) FROM shift_assignments WHERE shift_id = ? AND (effective_to IS NULL OR effective_to >= ?)', [$id, today()]) > 0) {
                    flash('error', t('setup.err_shift_in_use'));
                } else {
                    DB::exec('UPDATE shifts SET is_active = ? WHERE id = ?', [$active, $id]);
                    Audit::log($active ? 'schedule.shift_enabled' : 'schedule.shift_disabled', 'Shift "' . $row['name'] . '" ' . ($active ? 'enabled' : 'disabled'), 'shift', $id);
                    flash('success', t($active ? 'setup.shift_enabled' : 'setup.shift_disabled'));
                }
            }
            redirect('admin/setup.php');
    }
}

$stations = DB::all(
    "SELECT s.*, (SELECT COUNT(*) FROM employees e JOIN users u ON u.id = e.user_id WHERE e.station_id = s.id AND u.status IN ('invited','active')) AS people
     FROM stations s ORDER BY s.is_active DESC, s.name"
);
$shifts = DB::all(
    'SELECT sh.*, (SELECT COUNT(DISTINCT a.user_id) FROM shift_assignments a WHERE a.shift_id = sh.id AND (a.effective_to IS NULL OR a.effective_to >= CURDATE())) AS people,
            (SELECT COUNT(*) FROM shift_assignments a WHERE a.shift_id = sh.id) AS uses
     FROM shifts sh ORDER BY sh.is_active DESC, sh.start_time'
);
$editStation = $form === 'station' ? ['id' => input_int('id'), 'name' => input('name'), 'min_staff' => input('min_staff')] : null;
$editShift = $form === 'shift' ? ['id' => input_int('id'), 'name' => input('name'), 'start_time' => input('start_time'), 'end_time' => input('end_time'), 'break_minutes' => input('break_minutes')] : null;

page_start(['title' => t('setup.title'), 'subtitle' => t('setup.subtitle'), 'active' => 'setup', 'user' => $user]);
?>
<div class="grid-2">
  <section class="card">
    <div class="card-head">
      <div><h2 class="card-title"><?= icon('warehouse') ?> <?= e(t('setup.stations')) ?></h2><p class="card-sub"><?= e(t('setup.stations_help')) ?></p></div>
    </div>
    <?php if ($stations): ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th><?= e(t('setup.name')) ?></th><th class="num"><?= e(t('setup.min_staff')) ?> <?= hint(t('setup.min_staff_help')) ?></th><th class="num"><?= e(t('setup.people')) ?></th><th class="actions"><span class="sr-only"><?= e(t('common.actions')) ?></span></th></tr></thead>
      <tbody>
<?php foreach ($stations as $s): ?>
        <tr<?= (int) $s['is_active'] === 0 ? ' class="muted-row"' : '' ?>>
          <td><strong><?= e($s['name']) ?></strong><?= (int) $s['is_active'] === 0 ? ' ' . badge(t('common.inactive'), 'neutral') : '' ?></td>
          <td class="num"><?= (int) $s['min_staff'] ?></td>
          <td class="num"><?= (int) $s['people'] ?></td>
          <td class="actions">
            <details class="popover-form">
              <summary class="btn btn-ghost btn-sm"><?= icon('pen') ?><span><?= e(t('common.edit')) ?></span></summary>
              <div class="popover-panel">
                <form method="post" action="<?= e(url('admin/setup.php')) ?>">
                  <?= csrf_field() ?><input type="hidden" name="action" value="station_save"><input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                  <?= field_input('name', t('setup.name'), (string) $s['name'], [], ['required' => true, 'maxlength' => '80', 'id' => 'f-sname-' . (int) $s['id']]) ?>
                  <?= field_input('min_staff', t('setup.min_staff'), (string) $s['min_staff'], [], ['type' => 'number', 'min' => '0', 'max' => '200', 'required' => true, 'id' => 'f-smin-' . (int) $s['id']]) ?>
                  <div class="btn-row mt-3"><button type="submit" class="btn btn-primary btn-sm"><?= e(t('common.save')) ?></button></div>
                </form>
              </div>
            </details>
            <?= action_form(url('admin/setup.php'), ['action' => 'station_toggle', 'id' => (int) $s['id']], t((int) $s['is_active'] === 1 ? 'common.disable' : 'common.enable'), 'ghost', (int) $s['is_active'] === 1 ? t('setup.station_disable_confirm') : null) ?>
          </td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table></div>
    <?php else: ?>
      <?= empty_state('warehouse', t('setup.no_stations'), t('setup.no_stations_text')) ?>
    <?php endif; ?>
    <form method="post" action="<?= e(url('admin/setup.php')) ?>" class="card-foot" style="justify-content:flex-start;align-items:flex-end" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="station_save"><input type="hidden" name="id" value="0">
      <div class="grow"><?= field_input('name', t('setup.new_station'), $editStation && $editStation['id'] === 0 ? $editStation['name'] : '', $editStation && $editStation['id'] === 0 ? $errors : [], ['required' => true, 'maxlength' => '80', 'id' => 'f-new-station', 'placeholder' => t('setup.station_placeholder')]) ?></div>
      <div style="width:120px"><?= field_input('min_staff', t('setup.min_staff'), $editStation && $editStation['id'] === 0 ? $editStation['min_staff'] : '1', $editStation && $editStation['id'] === 0 ? $errors : [], ['type' => 'number', 'min' => '0', 'max' => '200', 'id' => 'f-new-min']) ?></div>
      <button type="submit" class="btn btn-primary"><?= icon('plus') ?><span><?= e(t('common.add')) ?></span></button>
    </form>
    <?php if ($editStation && $editStation['id'] > 0 && $errors): ?><div class="card-body"><?= error_summary($errors) ?></div><?php endif; ?>
  </section>

  <section class="card">
    <div class="card-head">
      <div><h2 class="card-title"><?= icon('clock') ?> <?= e(t('setup.shifts')) ?></h2><p class="card-sub"><?= e(t('setup.shifts_help')) ?></p></div>
    </div>
    <?php if ($shifts): ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th><?= e(t('setup.name')) ?></th><th><?= e(t('setup.hours')) ?></th><th class="num"><?= e(t('setup.break')) ?></th><th class="num"><?= e(t('setup.people')) ?></th><th class="actions"><span class="sr-only"><?= e(t('common.actions')) ?></span></th></tr></thead>
      <tbody>
<?php foreach ($shifts as $s):
        $inUse = (int) $s['uses'] > 0; ?>
        <tr<?= (int) $s['is_active'] === 0 ? ' class="muted-row"' : '' ?>>
          <td><span class="shift-cell <?= e(Schedule::shiftClass($s)) ?>" style="display:inline-block;min-width:0"><?= e($s['name']) ?></span><?= (int) $s['is_active'] === 0 ? ' ' . badge(t('common.inactive'), 'neutral') : '' ?></td>
          <td class="nowrap tabular"><?= e(fmt_time((string) $s['start_time']) . ' – ' . fmt_time((string) $s['end_time'])) ?></td>
          <td class="num"><?= (int) $s['break_minutes'] ?>m</td>
          <td class="num"><?= (int) $s['people'] ?></td>
          <td class="actions">
            <details class="popover-form">
              <summary class="btn btn-ghost btn-sm"><?= icon('pen') ?><span><?= e(t('common.edit')) ?></span></summary>
              <div class="popover-panel">
                <form method="post" action="<?= e(url('admin/setup.php')) ?>">
                  <?= csrf_field() ?><input type="hidden" name="action" value="shift_save"><input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                  <?= field_input('name', t('setup.name'), (string) $s['name'], [], ['required' => true, 'maxlength' => '60', 'id' => 'f-shname-' . (int) $s['id']]) ?>
                  <div class="form-grid mt-2">
                    <?= field_input('start_time', t('setup.start'), substr((string) $s['start_time'], 0, 5), [], ['type' => 'time', 'required' => true, 'readonly' => $inUse, 'id' => 'f-shstart-' . (int) $s['id']]) ?>
                    <?= field_input('end_time', t('setup.end'), substr((string) $s['end_time'], 0, 5), [], ['type' => 'time', 'required' => true, 'readonly' => $inUse, 'id' => 'f-shend-' . (int) $s['id']]) ?>
                  </div>
                  <?= field_input('break_minutes', t('setup.break_minutes'), (string) $s['break_minutes'], [], ['type' => 'number', 'min' => '0', 'max' => '180', 'required' => true, 'id' => 'f-shbreak-' . (int) $s['id']]) ?>
                  <?php if ($inUse): ?><p class="field-help mt-2"><?= e(t('setup.times_locked')) ?></p><?php endif; ?>
                  <div class="btn-row mt-3"><button type="submit" class="btn btn-primary btn-sm"><?= e(t('common.save')) ?></button></div>
                </form>
              </div>
            </details>
            <?= action_form(url('admin/setup.php'), ['action' => 'shift_toggle', 'id' => (int) $s['id']], t((int) $s['is_active'] === 1 ? 'common.disable' : 'common.enable'), 'ghost') ?>
          </td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table></div>
    <?php else: ?>
      <?= empty_state('clock', t('setup.no_shifts'), t('setup.no_shifts_text')) ?>
    <?php endif; ?>
    <form method="post" action="<?= e(url('admin/setup.php')) ?>" class="card-body" style="border-top:1px solid var(--line-2)" novalidate>
      <h3 class="form-section-title"><?= e(t('setup.new_shift')) ?></h3>
      <?= csrf_field() ?><input type="hidden" name="action" value="shift_save"><input type="hidden" name="id" value="0">
      <?php $newErr = $editShift && $editShift['id'] === 0 ? $errors : []; ?>
      <div class="form-grid mt-2">
        <div class="span-2"><?= field_input('name', t('setup.name'), $editShift && $editShift['id'] === 0 ? $editShift['name'] : '', $newErr, ['required' => true, 'maxlength' => '60', 'id' => 'f-new-shift', 'placeholder' => t('setup.shift_placeholder')]) ?></div>
        <?= field_input('start_time', t('setup.start'), $editShift && $editShift['id'] === 0 ? $editShift['start_time'] : '07:00', $newErr, ['type' => 'time', 'required' => true, 'id' => 'f-new-start']) ?>
        <?= field_input('end_time', t('setup.end'), $editShift && $editShift['id'] === 0 ? $editShift['end_time'] : '16:00', $newErr, ['type' => 'time', 'required' => true, 'id' => 'f-new-end'], t('setup.end_help')) ?>
        <?= field_input('break_minutes', t('setup.break_minutes'), $editShift && $editShift['id'] === 0 ? $editShift['break_minutes'] : '60', $newErr, ['type' => 'number', 'min' => '0', 'max' => '180', 'required' => true, 'id' => 'f-new-break']) ?>
      </div>
      <div class="form-actions mt-3"><button type="submit" class="btn btn-primary"><?= icon('plus') ?><span><?= e(t('setup.add_shift')) ?></span></button></div>
    </form>
    <?php if ($editShift && $editShift['id'] > 0 && $errors): ?><div class="card-body"><?= error_summary($errors) ?></div><?php endif; ?>
  </section>
</div>
<?php page_end();
