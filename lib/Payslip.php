<?php
declare(strict_types=1);

/**
 * Payslip: the lines shown in the portal and the one-page PDF sent by
 * email. Both are written in the language of the employee.
 */
final class Payslip
{
    /**
     * Earning and deduction lines of an entry.
     * Returns ['earnings' => [[label, amount]], 'deductions' => [[label, amount]], 'gross', 'total_deductions', 'net', 'summary' => [[label, value]]]
     */
    public static function lines(array $e, string $lang): array
    {
        $tr = static fn (string $key, array $p = []) => tl($lang, $key, $p);
        $earnings = [];
        $earnings[] = [$tr('payslip.basic', ['days' => num((float) $e['scheduled_days']), 'rate' => money($e['daily_rate'], false)]), (float) $e['basic_pay']];
        $less = [
            ['payslip.absences', 'absent_deduction', ['days' => num((float) $e['absent_days'])]],
            ['payslip.unpaid_leave', 'unpaid_leave_deduction', ['days' => num((float) $e['unpaid_leave_days'])]],
            ['payslip.late', 'late_deduction', ['minutes' => (int) $e['late_minutes']]],
            ['payslip.undertime', 'undertime_deduction', ['minutes' => (int) $e['undertime_minutes']]],
        ];
        foreach ($less as [$key, $col, $params]) {
            if ((float) $e[$col] > 0) {
                $earnings[] = [$tr($key, $params), -1 * (float) $e[$col]];
            }
        }
        $plus = [
            ['payslip.holiday_pay', 'holiday_pay', []],
            ['payslip.rest_day_pay', 'rest_day_pay', []],
            ['payslip.overtime', 'ot_pay', ['hours' => minutes_label((int) $e['ot_minutes'])]],
            ['payslip.night_diff', 'night_pay', ['hours' => minutes_label((int) $e['night_minutes'])]],
            ['payslip.allowance', 'allowance_pay', []],
            ['payslip.leave_conversion', 'leave_conversion', []],
            ['payslip.thirteenth', 'thirteenth_month', []],
        ];
        foreach ($plus as [$key, $col, $params]) {
            if ((float) $e[$col] > 0) {
                $earnings[] = [$tr($key, $params), (float) $e[$col]];
            }
        }
        $deductions = [];
        foreach ([['payslip.sss', 'sss_ee'], ['payslip.philhealth', 'philhealth_ee'], ['payslip.pagibig', 'pagibig_ee'], ['payslip.tax', 'withholding_tax'], ['payslip.cash_advance', 'cash_advance']] as [$key, $col]) {
            if ((float) $e[$col] > 0) {
                $deductions[] = [$tr($key), (float) $e[$col]];
            }
        }
        foreach (DB::all('SELECT * FROM payroll_items WHERE period_id = ? AND user_id = ? ORDER BY id', [(int) $e['period_id'], (int) $e['user_id']]) as $item) {
            if ($item['direction'] === 'earning') {
                $earnings[] = [(string) $item['description'], (float) $item['amount']];
            } else {
                $deductions[] = [(string) $item['description'], (float) $item['amount']];
            }
        }
        $summary = [
            [$tr('payslip.days_present'), num((float) $e['present_days'])],
            [$tr('payslip.days_absent'), num((float) $e['absent_days'])],
            [$tr('payslip.leave_days'), num((float) $e['paid_leave_days'] + (float) $e['unpaid_leave_days'])],
            [$tr('payslip.late_minutes'), (string) (int) $e['late_minutes']],
            [$tr('payslip.ot_hours'), minutes_label((int) $e['ot_minutes'])],
        ];
        return [
            'earnings' => $earnings,
            'deductions' => $deductions,
            'gross' => (float) $e['gross_pay'],
            'total_deductions' => (float) $e['total_deductions'],
            'net' => (float) $e['net_pay'],
            'summary' => $summary,
        ];
    }

    /** Builds the PDF of an entry. */
    public static function pdf(array $entry, array $period): Pdf
    {
        $emp = DB::one(
            'SELECT u.full_name, u.language, e.employee_code, e.employment_type, s.name AS station
             FROM users u LEFT JOIN employees e ON e.user_id = u.id LEFT JOIN stations s ON s.id = e.station_id WHERE u.id = ?',
            [(int) $entry['user_id']]
        ) ?? [];
        $lang = I18n::pick($emp['language'] ?? null);
        $tr = static fn (string $key, array $p = []) => tl($lang, $key, $p);
        $lines = self::lines($entry, $lang);
        $company = Settings::get('company_name', 'Mutya Rice Mill');

        $pdf = new Pdf($tr('payslip.title') . ' ' . $period['period_start']);
        $pdf->addPage();
        $m = 40.0;
        $W = $pdf->width() - 2 * $m;

        // Draft watermark until the period is released (docs/system-flow.md 7.11)
        if (($period['status'] ?? '') !== 'released') {
            $pdf->font(true, 96);
            $pdf->text(70, 380, 'DRAFT', 'L', 0, [226, 232, 240]);
        }

        // Header band
        $pdf->rect(0, 0, $pdf->width(), 92, [5, 59, 44]);
        $pdf->font(true, 17);
        $pdf->text($m, 40, $company, 'L', 0, [255, 255, 255]);
        $pdf->font(false, 9);
        $address = trim(Settings::get('company_address') . '  ' . Settings::get('company_phone'));
        $pdf->text($m, 56, $address, 'L', 0, [209, 250, 229]);
        $pdf->font(true, 20);
        $pdf->text($m, 44, strtoupper($tr('payslip.title')), 'R', $W, [255, 255, 255]);
        $pdf->font(false, 9);
        $pdf->text($m, 60, $tr('payslip.period') . ': ' . fmt_date((string) $period['period_start'], 'M j') . ' - ' . fmt_date((string) $period['period_end']), 'R', $W, [209, 250, 229]);
        $pdf->text($m, 74, $tr('payslip.pay_date') . ': ' . fmt_date((string) $period['pay_date']), 'R', $W, [209, 250, 229]);

        // Employee block
        $y = 116.0;
        $pdf->font(true, 13);
        $pdf->text($m, $y, (string) ($emp['full_name'] ?? ''));
        $pdf->font(false, 9);
        $meta = [
            $tr('payslip.code') . ': ' . ($emp['employee_code'] ?? '—'),
            $tr('payslip.station') . ': ' . ($emp['station'] ?? '—'),
            $tr('payslip.daily_rate') . ': PHP ' . number_format((float) $entry['daily_rate'], 2),
        ];
        $pdf->text($m, $y + 16, implode('     ', $meta), 'L', 0, [71, 85, 105]);
        if ((int) $entry['is_final_pay'] === 1) {
            $pdf->font(true, 9);
            $pdf->text($m, $y, strtoupper($tr('payslip.final_pay')), 'R', $W, [180, 83, 9]);
        }

        // Two columns
        $y = 160.0;
        $colW = ($W - 20) / 2;
        $columns = [
            [$m, $tr('payslip.earnings'), $lines['earnings'], $tr('payslip.gross'), $lines['gross']],
            [$m + $colW + 20, $tr('payslip.deductions'), $lines['deductions'], $tr('payslip.total_deductions'), $lines['total_deductions']],
        ];
        $bottom = $y;
        foreach ($columns as [$x, $heading, $rows, $totalLabel, $total]) {
            $cy = $y;
            $pdf->rect($x, $cy, $colW, 22, [241, 245, 249]);
            $pdf->font(true, 9);
            $pdf->text($x + 8, $cy + 14.5, strtoupper($heading), 'L', 0, [51, 65, 85]);
            $cy += 22;
            $pdf->font(false, 9);
            if (!$rows) {
                $pdf->text($x + 8, $cy + 14, '—', 'L', 0, [148, 163, 184]);
                $cy += 20;
            }
            foreach ($rows as [$label, $amount]) {
                $pdf->text($x + 8, $cy + 14, $pdf->fit($label, $colW - 100));
                $pdf->text($x + 8, $cy + 14, ($amount < 0 ? '-' : '') . number_format(abs($amount), 2), 'R', $colW - 16, $amount < 0 ? [185, 28, 28] : [15, 23, 42]);
                $pdf->line($x, $cy + 20, $x + $colW, $cy + 20, 0.4, [226, 232, 240]);
                $cy += 20;
            }
            $pdf->font(true, 9.5);
            $pdf->text($x + 8, $cy + 16, $totalLabel);
            $pdf->text($x + 8, $cy + 16, number_format($total, 2), 'R', $colW - 16);
            $pdf->line($x, $cy + 2, $x + $colW, $cy + 2, 1, [15, 23, 42]);
            $cy += 24;
            $bottom = max($bottom, $cy);
        }

        // Net pay
        $y = $bottom + 14;
        $pdf->rect($m, $y, $W, 46, [236, 253, 245], [167, 243, 208]);
        $pdf->font(true, 11);
        $pdf->text($m + 14, $y + 28, strtoupper($tr('payslip.net_pay')), 'L', 0, [6, 95, 70]);
        $pdf->font(true, 18);
        $pdf->text($m, $y + 30, 'PHP ' . number_format($lines['net'], 2), 'R', $W - 14, [6, 95, 70]);

        // Attendance summary
        $y += 70;
        $pdf->font(true, 9);
        $pdf->text($m, $y, strtoupper($tr('payslip.summary')), 'L', 0, [51, 65, 85]);
        $y += 10;
        $cellW = $W / max(1, count($lines['summary']));
        foreach ($lines['summary'] as $i => [$label, $value]) {
            $x = $m + $i * $cellW;
            $pdf->rect($x + 2, $y, $cellW - 4, 40, [248, 250, 252], [226, 232, 240]);
            $pdf->font(false, 7.5);
            $pdf->text($x + 2, $y + 14, $pdf->fit($label, $cellW - 12), 'C', $cellW - 4, [100, 116, 139]);
            $pdf->font(true, 11);
            $pdf->text($x + 2, $y + 31, $value, 'C', $cellW - 4);
        }

        $pdf->font(false, 7.5);
        $pdf->text($m, $pdf->height() - 30, $tr('payslip.footer'), 'L', 0, [148, 163, 184]);
        $pdf->text($m, $pdf->height() - 30, date('M j, Y g:i A'), 'R', $W, [148, 163, 184]);
        return $pdf;
    }

    /** Saves the PDF under storage/payslips and returns the path relative to storage. */
    public static function save(array $entry, array $period): string
    {
        $dir = STORAGE . '/payslips/' . (int) $period['id'];
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $name = (int) $entry['user_id'] . '-' . $period['period_start'] . '.pdf';
        file_put_contents($dir . '/' . $name, self::pdf($entry, $period)->output(), LOCK_EX);
        return 'payslips/' . (int) $period['id'] . '/' . $name;
    }
}
