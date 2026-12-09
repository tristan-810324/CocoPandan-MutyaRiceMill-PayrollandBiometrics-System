<?php
declare(strict_types=1);

/**
 * Government contribution and withholding tax tables with effective
 * dates (table gov_rates). Nothing is hard-coded: the Owner edits the
 * parameters in Settings > Government rates.
 */
final class GovRates
{
    public const AGENCIES = ['sss', 'philhealth', 'pagibig', 'bir'];

    /** Required numeric parameters per agency (bir has brackets). */
    public const FIELDS = [
        'sss' => ['ee_rate', 'er_rate', 'msc_min', 'msc_max', 'msc_step', 'ec_low', 'ec_high', 'ec_threshold'],
        'philhealth' => ['rate', 'ee_share', 'floor', 'ceiling'],
        'pagibig' => ['ee_rate', 'ee_rate_low', 'low_threshold', 'er_rate', 'max_fund_salary'],
        'bir' => [],
    ];

    private static array $cache = [];

    /** The table in force on a date: row with decoded 'p' params, or null. */
    public static function current(string $agency, string $date): ?array
    {
        $key = $agency . '|' . $date;
        if (!array_key_exists($key, self::$cache)) {
            $row = DB::one('SELECT * FROM gov_rates WHERE agency = ? AND effective_from <= ? ORDER BY effective_from DESC LIMIT 1', [$agency, $date]);
            if ($row !== null) {
                $row['p'] = json_decode((string) $row['params'], true) ?: [];
            }
            self::$cache[$key] = $row;
        }
        return self::$cache[$key];
    }

    public static function forget(): void
    {
        self::$cache = [];
    }

    /** SSS for a monthly compensation: ['msc', 'ee', 'er', 'ec']. */
    public static function sss(float $monthly, string $date): array
    {
        $r = self::current('sss', $date);
        if ($r === null || $monthly <= 0) {
            return ['msc' => 0.0, 'ee' => 0.0, 'er' => 0.0, 'ec' => 0.0];
        }
        $p = $r['p'];
        $step = max(1.0, (float) $p['msc_step']);
        $msc = floor(($monthly + $step / 2) / $step) * $step;
        $msc = min(max($msc, (float) $p['msc_min']), (float) $p['msc_max']);
        return [
            'msc' => $msc,
            'ee' => round($msc * (float) $p['ee_rate'], 2),
            'er' => round($msc * (float) $p['er_rate'], 2),
            'ec' => round($msc < (float) $p['ec_threshold'] ? (float) $p['ec_low'] : (float) $p['ec_high'], 2),
        ];
    }

    /** PhilHealth for a monthly compensation: ['ee', 'er', 'premium']. */
    public static function philhealth(float $monthly, string $date): array
    {
        $r = self::current('philhealth', $date);
        if ($r === null || $monthly <= 0) {
            return ['ee' => 0.0, 'er' => 0.0, 'premium' => 0.0];
        }
        $p = $r['p'];
        $base = min(max($monthly, (float) $p['floor']), (float) $p['ceiling']);
        $premium = round($base * (float) $p['rate'], 2);
        $ee = round($premium * (float) $p['ee_share'], 2);
        return ['ee' => $ee, 'er' => round($premium - $ee, 2), 'premium' => $premium];
    }

    /** Pag-IBIG for a monthly compensation: ['ee', 'er']. */
    public static function pagibig(float $monthly, string $date): array
    {
        $r = self::current('pagibig', $date);
        if ($r === null || $monthly <= 0) {
            return ['ee' => 0.0, 'er' => 0.0];
        }
        $p = $r['p'];
        $base = min($monthly, (float) $p['max_fund_salary']);
        $eeRate = $monthly <= (float) $p['low_threshold'] ? (float) $p['ee_rate_low'] : (float) $p['ee_rate'];
        return ['ee' => round($base * $eeRate, 2), 'er' => round($base * (float) $p['er_rate'], 2)];
    }

    /** Withholding tax of one semi-monthly period. */
    public static function tax(float $taxable, string $date): float
    {
        $r = self::current('bir', $date);
        if ($r === null || $taxable <= 0) {
            return 0.0;
        }
        $brackets = $r['p']['brackets'] ?? [];
        usort($brackets, static fn ($a, $b) => (float) $a['over'] <=> (float) $b['over']);
        $tax = 0.0;
        foreach ($brackets as $b) {
            if ($taxable > (float) $b['over']) {
                $tax = (float) $b['base'] + ($taxable - (float) $b['over']) * (float) $b['rate'];
            }
        }
        return round(max(0.0, $tax), 2);
    }

    /** Validates parameters entered by the Owner. Returns an error text or null. */
    public static function validate(string $agency, array $p): ?string
    {
        if (!in_array($agency, self::AGENCIES, true)) {
            return t('rates.err_agency');
        }
        foreach (self::FIELDS[$agency] as $field) {
            if (!isset($p[$field]) || !is_numeric($p[$field]) || (float) $p[$field] < 0) {
                return t('rates.err_field', ['field' => $field]);
            }
        }
        foreach (['ee_rate', 'er_rate', 'rate', 'ee_share', 'ee_rate_low'] as $rateField) {
            if (isset($p[$rateField]) && (float) $p[$rateField] > 1) {
                return t('rates.err_rate', ['field' => $rateField]);
            }
        }
        if ($agency === 'sss' && ((float) $p['msc_min'] > (float) $p['msc_max'] || (float) $p['msc_step'] <= 0)) {
            return t('rates.err_range');
        }
        if ($agency === 'philhealth' && (float) $p['floor'] > (float) $p['ceiling']) {
            return t('rates.err_range');
        }
        if ($agency === 'bir') {
            $brackets = $p['brackets'] ?? null;
            if (!is_array($brackets) || count($brackets) < 1) {
                return t('rates.err_brackets');
            }
            $last = -1.0;
            foreach ($brackets as $b) {
                if (!isset($b['over'], $b['base'], $b['rate']) || !is_numeric($b['over']) || !is_numeric($b['base']) || !is_numeric($b['rate'])
                    || (float) $b['rate'] < 0 || (float) $b['rate'] > 1 || (float) $b['over'] <= $last) {
                    return t('rates.err_brackets');
                }
                $last = (float) $b['over'];
            }
        }
        return null;
    }
}
