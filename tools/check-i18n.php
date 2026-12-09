<?php
declare(strict_types=1);

/*
 * Translation check (docs/system-flow.md 10.2).
 * Every literal t('key') in the app must exist in lang/en and lang/tl, and both languages
 * must have the same keys. Keys built at runtime ('prefix.' . $x) cannot be checked one by one,
 * so each prefix must at least have keys in lang/en, and the prefixes are listed for review.
 *
 * Usage, from the project folder:
 *   php tools/check-i18n.php          summary of missing keys
 *   php tools/check-i18n.php leave    list the missing keys that start with "leave"
 * Exit code 1 when a key is missing, the two languages differ, or a runtime prefix has no keys.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$prefix = $argv[1] ?? '';

$load = static function (string $lang) use ($root): array {
    $out = [];
    foreach (glob($root . '/lang/' . $lang . '/*.php') ?: [] as $file) {
        $part = require $file;
        if (is_array($part)) {
            foreach ($part as $key => $text) {
                $out[(string) $key] = (string) $text;
            }
        }
    }
    return $out;
};
$en = $load('en');
$tl = $load('tl');
$enKeys = array_keys($en);

// Group names (first part of a key): a quoted string that starts with one of them is a key too,
// for example the nav labels in includes/layout.php that are passed to t() later.
// The list is fixed so that a group with no keys yet is still checked.
$groupNames = [
    'nav', 'auth', 'notify', 'profile', 'attendance', 'employees', 'schedule', 'setup', 'import', 'leave',
    'pay', 'payroll', 'rates', 'devices', 'cash', 'punch', 'audit', 'pdf', 'common', 'form', 'status', 'day',
    'time', 'swap', 'settings', 'email', 'error', 'pages', 'upload', 'holidays', 'announcements', 'reports',
    'owner', 'finance', 'employee', 'help', 'dashboard', 'approvals', 'team', 'payslip', 'coverage', 'request',
    'tardy', 'ot', 'portal', 'leave_type', 'key', 'account', 'role', 'event', 'logo', 'report', 'calendar',
];
$groups = array_flip(array_merge($groupNames, array_map(static fn (string $k): string => explode('.', $k)[0], $enKeys)));

// Literal keys used in the code, with the first place where each one is used.
$used = [];
// Runtime prefixes ("'pay.err_' . $field"), with the places where they are built.
$runtime = [];
$skipDirs = ['lang', 'docs', 'storage', 'vendor', '.git'];
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    if (in_array(explode('/', $rel)[0], $skipDirs, true) || $rel === 'tools/check-i18n.php') {
        continue;
    }
    $lines = file($file->getPathname(), FILE_IGNORE_NEW_LINES) ?: [];
    foreach ($lines as $no => $line) {
        // A key closed by a quote followed by "," or ")" is literal; "'leave.do_' . $x" is built at runtime.
        if (preg_match_all("/(?<![\\w>:\$])t\\(\\s*'([a-z0-9_.]+)'\\s*[,)]/i", $line, $m)) {
            foreach ($m[1] as $key) {
                $used[$key][] = [$rel . ':' . ($no + 1), trim($line)];
            }
        }
        // File names are not keys: "'logo.' . $ext" in an Upload::send() call is skipped.
        if (!str_contains($line, 'Upload::') && preg_match_all("/'([a-z][a-z0-9_]*(?:\\.[a-z0-9_]+)*[._])'\\s*\\./i", $line, $m)) {
            foreach ($m[1] as $p) {
                if (str_contains($p, '.')) {
                    $runtime[$p][] = $rel . ':' . ($no + 1);
                }
            }
        }
        // Other quoted keys: only those whose first part is a known group and that are not file names.
        // Audit event codes ("Audit::log('attendance.punch', ...)", "event = 'x.y'") are not translations.
        $isEvent = str_contains($line, 'Audit::') || str_contains($line, 'event') || str_contains($line, 'activity_logs');
        if ($isEvent || !preg_match_all("/'([a-z0-9_]+(?:\\.[a-z0-9_]+)+)'/i", $line, $m)) {
            continue;
        }
        // A code next to an Audit::log() call that also has an "event." translation is an activity event
        // (for example the ternary that picks 'auth.reset_code_sent' or 'account.otp_sent' for the log).
        $nearAudit = str_contains(implode("\n", array_slice($lines, max(0, $no - 2), 3)), 'Audit::');
        foreach ($m[1] as $key) {
            if ($nearAudit && array_key_exists('event.' . $key, $en)) {
                continue;
            }
            if (isset($groups[explode('.', $key)[0]]) && !preg_match('/[._]$|\\.(php|css|js|xlsx|pdf|csv|png|jpe?g|webp)$/i', $key)) {
                $used[$key][] = [$rel . ':' . ($no + 1), trim($line)];
            }
        }
    }
}

$missingEn = [];
$missingTl = [];
foreach ($used as $key => $where) {
    if ($prefix !== '' && strpos($key, $prefix) !== 0) {
        continue;
    }
    // First use of the key: [file:line, code line]
    if (!array_key_exists($key, $en)) {
        $missingEn[$key] = $where[0];
    }
    if (!array_key_exists($key, $tl)) {
        $missingTl[$key] = $where[0];
    }
}

// Runtime prefixes that have no key at all in lang/en (or in lang/tl).
$emptyRuntime = [];
foreach ($runtime as $p => $places) {
    if ($prefix !== '' && strpos($p, $prefix) !== 0) {
        continue;
    }
    $hasEn = false;
    $hasTl = false;
    foreach ($enKeys as $k) {
        if (strpos($k, $p) === 0) {
            $hasEn = true;
            break;
        }
    }
    foreach (array_keys($tl) as $k) {
        if (strpos($k, $p) === 0) {
            $hasTl = true;
            break;
        }
    }
    if (!$hasEn || !$hasTl) {
        $emptyRuntime[$p] = $places[0];
    }
}

// Keys defined in one language only.
$onlyEn = array_values(array_diff(array_keys($en), array_keys($tl)));
$onlyTl = array_values(array_diff(array_keys($tl), array_keys($en)));
if ($prefix !== '') {
    $onlyEn = array_values(array_filter($onlyEn, static fn (string $k): bool => strpos($k, $prefix) === 0));
    $onlyTl = array_values(array_filter($onlyTl, static fn (string $k): bool => strpos($k, $prefix) === 0));
}

if ($prefix !== '') {
    // With a prefix: one line per missing key with its first use, so the wording and parameters can be read.
    foreach ($missingEn as $key => [$place, $code]) {
        echo "en  {$key}  @ {$place}\n      " . substr($code, 0, 180) . "\n";
    }
    foreach ($missingTl as $key => [$place]) {
        if (!array_key_exists($key, $missingEn)) {
            echo "tl  {$key}  @ {$place}\n";
        }
    }
    foreach ($emptyRuntime as $p => $place) {
        echo "runtime prefix without keys: {$p}  @ {$place}\n";
    }
} else {
    $groupCount = [];
    foreach (array_merge(array_keys($missingEn), array_keys($missingTl)) as $key) {
        $groupCount[explode('.', $key)[0]] = ($groupCount[explode('.', $key)[0]] ?? 0) + 1;
    }
    arsort($groupCount);
    echo 'Keys used in code: ' . count($used) . "\n";
    echo 'Runtime prefixes: ' . count($runtime) . "\n";
    echo 'Missing in en: ' . count($missingEn) . ', missing in tl: ' . count($missingTl) . "\n";
    echo 'Only in en: ' . count($onlyEn) . ', only in tl: ' . count($onlyTl) . "\n";
    if ($groupCount) {
        echo "Missing keys by group (key prefix: count):\n";
        foreach ($groupCount as $group => $n) {
            echo "  {$group}: {$n}\n";
        }
    }
    foreach ($emptyRuntime as $p => $place) {
        echo "runtime prefix without keys: {$p}  @ {$place}\n";
    }
}
foreach ($onlyEn as $key) {
    echo "only in en: {$key}\n";
}
foreach ($onlyTl as $key) {
    echo "only in tl: {$key}\n";
}

exit($missingEn || $missingTl || $onlyEn || $onlyTl || $emptyRuntime ? 1 : 0);
