<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Import employees from an Excel (.xlsx) or CSV file: upload, check, confirm.
$user = require_role('admin');
const IMPORT_MAX_ROWS = 300;
$columns = ['full_name', 'email', 'phone', 'station', 'shift', 'rest_days', 'start_date', 'employment_type', 'emergency_contact_name', 'emergency_contact_phone', 'device_user_id', 'language', 'birth_date', 'address'];

if (query('template') === '1') {
    $stations = Employees::stations();
    $shifts = Schedule::shifts(true);
    Xlsx::download('employee-import-template.xlsx', 'Employees', array_map(static fn ($c) => ['label' => $c, 'width' => 22], $columns), [[
        'Juan Dela Cruz', 'juan@example.com', '0917 123 4567', $stations ? $stations[0]['name'] : 'Milling', $shifts ? reset($shifts)['name'] : 'Day shift',
        'Sun', today(), 'probationary', 'Maria Dela Cruz', '0918 765 4321', '101', 'tl', '1995-04-20', 'San Isidro, Nueva Ecija',
    ]]);
}

/** Maps one spreadsheet row to the create() input. */
function import_row(array $cells, array $map): array
{
    $get = static function (string $key) use ($cells, $map): string {
        return isset($map[$key]) ? trim((string) ($cells[$map[$key]] ?? '')) : '';
    };
    $stationId = '';
    $stationText = $get('station');
    foreach (Employees::stations() as $s) {
        if (mb_strtolower((string) $s['name']) === mb_strtolower($stationText) || (string) $s['id'] === $stationText) {
            $stationId = (string) $s['id'];
        }
    }
    $shiftId = '';
    $shiftText = $get('shift');
    foreach (Schedule::shifts(true) as $s) {
        if (mb_strtolower((string) $s['name']) === mb_strtolower($shiftText) || (string) $s['id'] === $shiftText) {
            $shiftId = (string) $s['id'];
        }
    }
    $names = [
        'mon' => 1, 'monday' => 1, 'lunes' => 1, 'tue' => 2, 'tuesday' => 2, 'martes' => 2, 'wed' => 3, 'wednesday' => 3, 'miyerkules' => 3,
        'thu' => 4, 'thursday' => 4, 'huwebes' => 4, 'fri' => 5, 'friday' => 5, 'biyernes' => 5, 'sat' => 6, 'saturday' => 6, 'sabado' => 6,
        'sun' => 7, 'sunday' => 7, 'linggo' => 7,
    ];
    $rest = [];
    foreach (preg_split('/[\s,;\/]+/', mb_strtolower($get('rest_days'))) ?: [] as $part) {
        if ($part === '') {
            continue;
        }
        if (ctype_digit($part)) {
            $rest[] = (int) $part;
        } elseif (isset($names[$part])) {
            $rest[] = $names[$part];
        } else {
            $rest[] = 99; // makes the row invalid
        }
    }
    $type = mb_strtolower($get('employment_type'));
    $lang = mb_strtolower($get('language'));
    return [
        'full_name' => $get('full_name'),
        'email' => $get('email'),
        'phone' => $get('phone'),
        'role' => 'employee',
        'language' => in_array($lang, ['tl', 'tagalog', 'filipino'], true) ? 'tl' : 'en',
        'station_id' => $stationId,
        'shift_id' => $shiftId,
        'rest_days' => $rest,
        'start_date' => Xlsx::dateValue($get('start_date')) ?? $get('start_date'),
        'employment_type' => in_array($type, ['regular', 'r'], true) ? 'regular' : 'probationary',
        'emergency_contact_name' => $get('emergency_contact_name'),
        'emergency_contact_phone' => $get('emergency_contact_phone'),
        'device_user_id' => $get('device_user_id'),
        'birth_date' => $get('birth_date') !== '' ? (Xlsx::dateValue($get('birth_date')) ?? 'invalid') : '',
        'address' => $get('address'),
        'skills' => [],
        '_station_text' => $stationText,
        '_shift_text' => $shiftText,
    ];
}

$error = '';
if (is_post()) {
    $action = input('action');
    if ($action === 'upload') {
        $file = Upload::spreadsheet('file');
        if ($file['error'] !== null) {
            $error = t($file['error']);
        } else {
            try {
                $rows = Xlsx::read((string) $file['tmp'], (string) $file['ext'], IMPORT_MAX_ROWS);
            } catch (RuntimeException $e) {
                $rows = null;
                $error = t($e->getMessage() === 'too_many_rows' ? 'import.err_too_many' : 'import.err_bad_file', ['max' => IMPORT_MAX_ROWS]);
            }
            if ($rows !== null) {
                $header = array_map(static fn ($h) => preg_replace('/[^a-z_]/', '', str_replace(' ', '_', mb_strtolower(trim((string) $h)))), $rows[0] ?? []);
                $map = [];
                foreach ($header as $i => $h) {
                    if (in_array($h, $columns, true) && !isset($map[$h])) {
                        $map[$h] = $i;
                    }
                }
                $missing = array_diff(['full_name', 'email', 'phone', 'station', 'shift', 'start_date', 'emergency_contact_name', 'emergency_contact_phone'], array_keys($map));
                if ($missing) {
                    $error = t('import.err_columns', ['columns' => implode(', ', $missing)]);
                } else {
                    $parsed = [];
                    foreach (array_slice($rows, 1) as $n => $cells) {
                        if (implode('', $cells) === '') {
                            continue;
                        }
                        $parsed[] = ['line' => $n + 2, 'data' => import_row($cells, $map)];
                    }
                    if (!$parsed) {
                        $error = t('import.err_empty');
                    } else {
                        $_SESSION['import'] = ['rows' => $parsed, 'at' => time(), 'name' => mb_substr((string) ($_FILES['file']['name'] ?? ''), 0, 80)];
                        redirect('admin/import.php', ['step' => 'check']);
                    }
                }
            }
        }
    } elseif ($action === 'confirm') {
        $state = $_SESSION['import'] ?? null;
        unset($_SESSION['import']);
        if (!is_array($state) || empty($state['rows'])) {
            redirect('admin/import.php');
        }
        $created = 0;
        $failed = 0;
        $mailFailed = 0;
        foreach ($state['rows'] as $row) {
            $res = Employees::create($user, $row['data']);
            if ($res['errors']) {
                $failed++;
            } else {
                $created++;
                $mailFailed += $res['emailed'] ? 0 : 1;
            }
        }
        Audit::log('account.imported', 'Imported ' . $created . ' employee(s) from ' . ($state['name'] ?? 'a file'), null, null, $failed ? 'warning' : 'ok', ['created' => $created, 'skipped' => $failed]);
        flash($created > 0 ? 'success' : 'error', t('import.done', ['created' => $created, 'skipped' => $failed]));
        if ($mailFailed > 0) {
            flash('warning', t('import.mail_failed', ['n' => $mailFailed]));
        }
        redirect('admin/employees.php');
    } elseif ($action === 'restart') {
        unset($_SESSION['import']);
        redirect('admin/import.php');
    }
}

$step = query('step') === 'check' && isset($_SESSION['import']['rows']) ? 'check' : 'upload';
page_start(['title' => t('import.title'), 'subtitle' => t('import.subtitle'), 'active' => 'employees', 'user' => $user, 'back' => [url('admin/employees.php'), t('employees.title')]]);
?>
<ol class="steps mb-5" aria-label="<?= e(t('import.steps')) ?>">
  <li class="<?= $step === 'upload' ? 'current' : 'done' ?>"><?= e(t('import.step_upload')) ?></li>
  <li class="<?= $step === 'check' ? 'current' : '' ?>"><?= e(t('import.step_check')) ?></li>
  <li><?= e(t('import.step_done')) ?></li>
</ol>
<?php if ($step === 'upload'): ?>
<div class="grid-main">
  <form method="post" action="<?= e(url('admin/import.php')) ?>" enctype="multipart/form-data" class="card" novalidate>
    <div class="card-head"><h2 class="card-title"><?= icon('file-arrow-up') ?> <?= e(t('import.upload_title')) ?></h2></div>
    <div class="card-body stack">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="upload">
      <?php if ($error !== ''): ?><?= alert('danger', $error) ?><?php endif; ?>
      <div class="field">
        <label class="label" for="f-file"><?= e(t('import.file')) ?> <span class="req" aria-hidden="true">*</span></label>
        <input id="f-file" class="input file-input" type="file" name="file" accept=".xlsx,.csv" required data-max-mb="5" data-too-big="<?= e(t('upload.too_big')) ?>">
        <p class="field-help"><?= e(t('import.file_help', ['max' => IMPORT_MAX_ROWS])) ?></p>
      </div>
    </div>
    <div class="card-foot"><button type="submit" class="btn btn-primary"><?= icon('magnifying-glass') ?><span><?= e(t('import.check_file')) ?></span></button></div>
  </form>
  <aside class="card">
    <div class="card-head"><h2 class="card-title"><?= icon('circle-info') ?> <?= e(t('import.how_title')) ?></h2></div>
    <div class="card-body stack-sm small">
      <p><?= e(t('import.how_1')) ?></p>
      <p><?= e(t('import.how_2')) ?></p>
      <p><?= e(t('import.how_3')) ?></p>
      <p class="muted"><?= e(t('import.columns_label')) ?> <code><?= e(implode(', ', $columns)) ?></code></p>
    </div>
    <div class="card-foot"><?= button_link(url('admin/import.php', ['template' => 1]), t('import.download_template'), 'secondary', 'file-excel') ?></div>
  </aside>
</div>
<?php else:
    $rows = $_SESSION['import']['rows'];
    $seenEmail = [];
    $seenDevice = [];
    $valid = 0;
    $checked = [];
    foreach ($rows as $row) {
        $res = Employees::create($user, $row['data'], true);
        $errs = $res['errors'];
        $email = mb_strtolower((string) $row['data']['email']);
        if ($email !== '' && isset($seenEmail[$email])) {
            $errs['email'] = t('import.err_duplicate', ['line' => $seenEmail[$email]]);
        }
        $seenEmail[$email] = $row['line'];
        $device = (string) $row['data']['device_user_id'];
        if ($device !== '' && isset($seenDevice[$device])) {
            $errs['device_user_id'] = t('import.err_duplicate', ['line' => $seenDevice[$device]]);
        }
        $seenDevice[$device] = $row['line'];
        if ($row['data']['birth_date'] === 'invalid') {
            $errs['birth_date'] = t('employees.err_birth_date');
        }
        if (!$errs) {
            $valid++;
        }
        $checked[] = ['row' => $row, 'errors' => $errs];
    }
    // Rows with problems are skipped on confirm
    $_SESSION['import']['rows'] = array_values(array_map(static fn ($c) => $c['row'], array_filter($checked, static fn ($c) => !$c['errors'])));
    $invalid = count($checked) - $valid; ?>
<?= $invalid > 0 ? alert('warning', t('import.some_invalid', ['valid' => $valid, 'invalid' => $invalid]), t('import.check_title')) : alert('success', t('import.all_valid', ['n' => $valid]), t('import.check_title')) ?>
<section class="card mt-4">
  <div class="table-wrap"><table class="table table-compact">
    <thead><tr><th><?= e(t('import.line')) ?></th><th><?= e(t('employees.person')) ?></th><th><?= e(t('employees.station')) ?></th><th><?= e(t('employees.shift')) ?></th><th><?= e(t('employees.start_date')) ?></th><th><?= e(t('import.result')) ?></th></tr></thead>
    <tbody>
<?php foreach ($checked as $c):
        $d = $c['row']['data']; ?>
      <tr<?= $c['errors'] ? ' class="danger-row"' : '' ?>>
        <td><?= (int) $c['row']['line'] ?></td>
        <td><strong><?= e($d['full_name']) ?></strong><br><small class="muted"><?= e($d['email']) ?></small></td>
        <td><?= e($d['_station_text']) ?></td>
        <td><?= e($d['_shift_text']) ?></td>
        <td class="nowrap"><?= e($d['start_date']) ?></td>
        <td><?php if ($c['errors']): ?><ul class="small text-danger" style="margin-left:16px"><?php foreach ($c['errors'] as $msg): ?><li><?= e($msg) ?></li><?php endforeach; ?></ul><?php else: ?><?= badge(t('import.ready'), 'success') ?><?php endif; ?></td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="card-foot">
    <?= action_form(url('admin/import.php'), ['action' => 'restart'], t('import.upload_again'), 'secondary', null, 'rotate-left', '') ?>
    <?php if ($valid > 0): ?><?= action_form(url('admin/import.php'), ['action' => 'confirm'], t('import.create_n', ['n' => $valid]), 'primary', t('import.confirm_text', ['n' => $valid]), 'paper-plane', '') ?><?php endif; ?>
  </div>
</section>
<?php endif; ?>
<?php page_end();
