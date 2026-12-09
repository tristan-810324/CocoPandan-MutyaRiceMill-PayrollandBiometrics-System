<?php
// Scheduled jobs for Windows Task Scheduler (docs/system-flow.md 14).
// Command line only. Examples:
//   php cron/run.php frequent   every 5 minutes: auto-close, device alerts, mail retry, swap and cover expiry
//   php cron/run.php daily      once a day, early morning: absences, tardiness, leave accrual, payroll periods, backup
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../includes/bootstrap.php';

$job = (string) ($argv[1] ?? '');
if (!in_array($job, ['frequent', 'daily'], true)) {
    fwrite(STDERR, "Usage: php cron/run.php frequent|daily\n");
    exit(1);
}

// One run at a time per job. A stale lock (older than 2 hours) is ignored.
$lockFile = __DIR__ . '/../storage/cron-' . $job . '.lock';
if (is_file($lockFile) && filemtime($lockFile) > time() - 7200) {
    echo "Skipped: $job is already running.\n";
    exit(0);
}
file_put_contents($lockFile, (string) getmypid());

$logFile = __DIR__ . '/../storage/logs/cron.log';
if (!is_dir(dirname($logFile))) {
    mkdir(dirname($logFile), 0775, true);
}
$log = static function (string $line) use ($logFile): void {
    file_put_contents($logFile, date('Y-m-d H:i:s') . ' ' . $line . "\n", FILE_APPEND);
};

/** Runs one step and records a failure instead of stopping the rest of the job. */
$step = static function (string $name, callable $fn) use ($log): void {
    try {
        $result = $fn();
        $log("ok $name" . (is_int($result) ? " ($result)" : ''));
    } catch (Throwable $e) {
        $log("FAILED $name: " . $e->getMessage());
        Audit::log('system.job_failed', 'Scheduled step failed: ' . $name, null, null, 'failed', ['error' => $e->getMessage()]);
    }
};

$log("start $job");
try {
    if ($job === 'frequent') {
        $step('Attendance auto-close', [Attendance::class, 'autoClose']);
        $step('Device alerts', [Devices::class, 'alerts']);
        $step('Mail retry', [Mailer::class, 'retryPending']);
        $step('Shift swap expiry', [Swaps::class, 'expire']);
        $step('Cover request expiry', [Leave::class, 'expireCovers']);
    } else {
        $step('Payroll periods', static fn () => Payroll::ensurePeriods(today()));
        $step('Absent marking', [Attendance::class, 'autoAbsent']);
        $step('Tardiness sweep', [Attendance::class, 'tardinessSweep']);
        $step('Leave accrual', static fn () => Leave::accrue());
        $step('Employee status sweep', [Employees::class, 'dailyStatusSweep']);
        $step('Payroll auto-compute', [Payroll::class, 'autoCompute']);
        $step('backup', static function (): int {
            // Backup: mysqldump with the credentials from .env. The password is passed through the environment,
            // never on the command line, and is never printed.
            $dir = __DIR__ . '/../storage/backups';
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            $file = $dir . '/' . env('DB_NAME') . '-' . date('Ymd-His') . '.sql';
            $cmd = 'mysqldump --single-transaction --routines -h ' . escapeshellarg((string) env('DB_HOST', '127.0.0.1'))
                . ' -u ' . escapeshellarg((string) env('DB_USER', 'root')) . ' ' . escapeshellarg((string) env('DB_NAME'))
                . ' > ' . escapeshellarg($file) . ' 2> ' . escapeshellarg($file . '.err');
            putenv('MYSQL_PWD=' . (string) env('DB_PASSWORD', ''));
            exec($cmd, $out, $code);
            if ($code !== 0 || !is_file($file) || filesize($file) === 0) {
                throw new RuntimeException('mysqldump exited with code ' . $code);
            }
            @unlink($file . '.err');
            // Keep only the last N days of backups
            $keep = Settings::int('backup_keep_days');
            foreach (glob($dir . '/*.sql') ?: [] as $old) {
                if (filemtime($old) < time() - $keep * 86400) {
                    unlink($old);
                }
            }
            return 1;
        });
    }
} finally {
    $log("end $job");
    @unlink($lockFile);
}
