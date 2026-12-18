<?php

namespace App\Services\PowerPro\Parsers;

use Illuminate\Support\Str;

class PnlCombineParser
{
    /**
     * Header section standar pada Consolidated Income Statement (USALI).
     *
     * @var list<string>
     */
    private const SECTION_HEADERS = [
        'ROOM STATISTIC',
        'REVENUE',
        'COST OF SALES',
        'PAYROLL AND RELATED EXPENSES',
        'OTHER EXPENSES',
        'DEPARTMENTAL INCOME',
        'OVERHEAD DEPARTMENTS',
        'NON-OPERATING EXPENSES',
        'FIXED CHARGES',
    ];

    /**
     * Baris grand total utama laporan P&L.
     *
     * @var array<string, string>
     */
    private const GRAND_TOTAL_MAP = [
        'NET REVENUE WITH SERVICE CHARGE' => 'net_revenue_with_service_charge',
        'TOTAL DEPARTMENTAL INCOME' => 'total_departmental_income',
        'TOTAL UNDISTRIBUTED DEPARTMENTS' => 'total_undistributed_departments',
        'GROSS OPERATING PROFIT' => 'gross_operating_profit',
        '% GOP' => 'gop_pct',
        'NETT OPERATING PROFIT' => 'nett_operating_profit',
        "OWNER'S PROFIT/ (LOSS)" => 'owners_profit_loss',
        "OWNER'S PROFIT/(LOSS)" => 'owners_profit_loss',
    ];

    /**
     * Parse laporan P&L Combine (Consolidated Income Statement) dengan deskripsi di kolom 8,
     * MTD di kolom 0..7, dan YTD di kolom 9..16.
     *
     * @param  array<int, array<int, mixed>>  $rows
     * @return array{
     *     pnl_rows: list<array<string, mixed>>,
     *     summary: array<string, float|null>
     * }
     */
    public function parse(array $rows): array
    {
        $parsed = [];
        $sortOrder = 0;
        $inOverhead = false;
        $currentSection = 'General';
        $started = false;
        $seenKeys = [];

        foreach ($rows as $cols) {
            $desc = trim((string) ($cols[8] ?? ''));
            if ($desc === '') {
                continue;
            }

            $upper = strtoupper(preg_replace('/\s+/', ' ', $desc) ?? $desc);

            if ($upper === 'DESCRIPTION') {
                $started = true;

                continue;
            }

            if (! $started) {
                continue;
            }

            $hasNumeric = $this->hasNumericValues($cols);

            if (! $hasNumeric && in_array($upper, self::SECTION_HEADERS, true)) {
                if ($upper === 'OVERHEAD DEPARTMENTS') {
                    $inOverhead = true;
                    $currentSection = 'Overhead Departments';
                } elseif (in_array($upper, ['NON-OPERATING EXPENSES', 'FIXED CHARGES'], true)) {
                    $inOverhead = false;
                    $currentSection = $this->titleSection($upper);
                } elseif ($inOverhead && in_array($upper, ['PAYROLL AND RELATED EXPENSES', 'OTHER EXPENSES'], true)) {
                    $currentSection = 'Overhead - '.$this->titleSection($upper);
                } else {
                    $currentSection = $this->titleSection($upper);
                }

                continue;
            }

            if (! $hasNumeric) {
                continue;
            }

            $rowType = $this->classifyRowType($upper);
            $valueUnit = $this->detectUnit($upper);
            $metricKey = $this->resolveMetricKey($upper, $currentSection, $seenKeys);

            // Baris "% GOP" disimpan Excel sebagai rasio desimal (0.3314 = 33.14%); skalakan sebelum dibulatkan.
            if ($upper === '% GOP') {
                $scaleRaw = function (mixed $v): ?float {
                    if ($v === null || $v === '' || ! is_numeric($v)) {
                        return null;
                    }
                    $f = (float) $v;

                    return abs($f) <= 1.5 ? round($f * 100, 2) : round($f, 2);
                };
                $mtdActual = $scaleRaw($cols[0] ?? null);
                $mtdBudget = $scaleRaw($cols[2] ?? null);
                $mtdVariance = $scaleRaw($cols[4] ?? null);
                $mtdLastYear = $scaleRaw($cols[6] ?? null);
                $ytdActual = $scaleRaw($cols[9] ?? null);
                $ytdBudget = $scaleRaw($cols[11] ?? null);
                $ytdVariance = $scaleRaw($cols[13] ?? null);
                $ytdLastYear = $scaleRaw($cols[15] ?? null);
            } else {
                $mtdActual = $this->numOrNull($cols[0] ?? null);
                $mtdBudget = $this->numOrNull($cols[2] ?? null);
                $mtdVariance = $this->numOrNull($cols[4] ?? null);
                $mtdLastYear = $this->numOrNull($cols[6] ?? null);
                $ytdActual = $this->numOrNull($cols[9] ?? null);
                $ytdBudget = $this->numOrNull($cols[11] ?? null);
                $ytdVariance = $this->numOrNull($cols[13] ?? null);
                $ytdLastYear = $this->numOrNull($cols[15] ?? null);
            }

            $sortOrder++;
            $parsed[] = [
                'section' => $currentSection,
                'metric_key' => $metricKey,
                'description' => $desc,
                'row_type' => $rowType,
                'value_unit' => $valueUnit,
                'sort_order' => $sortOrder,
                'mtd_actual' => $mtdActual,
                'mtd_actual_pct' => $this->numOrNull($cols[1] ?? null),
                'mtd_budget' => $mtdBudget,
                'mtd_budget_pct' => $this->numOrNull($cols[3] ?? null),
                'mtd_variance' => $mtdVariance,
                'mtd_variance_pct' => $this->numOrNull($cols[5] ?? null),
                'mtd_last_year' => $mtdLastYear,
                'mtd_last_year_pct' => $this->numOrNull($cols[7] ?? null),
                'ytd_actual' => $ytdActual,
                'ytd_actual_pct' => $this->numOrNull($cols[10] ?? null),
                'ytd_budget' => $ytdBudget,
                'ytd_budget_pct' => $this->numOrNull($cols[12] ?? null),
                'ytd_variance' => $ytdVariance,
                'ytd_variance_pct' => $this->numOrNull($cols[14] ?? null),
                'ytd_last_year' => $ytdLastYear,
                'ytd_last_year_pct' => $this->numOrNull($cols[16] ?? null),
            ];
        }

        $byKey = [];
        foreach ($parsed as $row) {
            $byKey[$row['metric_key']] = $row;
        }

        return [
            'pnl_rows' => $parsed,
            'summary' => [
                'net_revenue_mtd' => $byKey['net_revenue_with_service_charge']['mtd_actual'] ?? 0.0,
                'net_revenue_ytd' => $byKey['net_revenue_with_service_charge']['ytd_actual'] ?? 0.0,
                'departmental_income_mtd' => $byKey['total_departmental_income']['mtd_actual'] ?? 0.0,
                'gop_mtd' => $byKey['gross_operating_profit']['mtd_actual'] ?? 0.0,
                'gop_ytd' => $byKey['gross_operating_profit']['ytd_actual'] ?? 0.0,
                'gop_pct_mtd' => $byKey['gop_pct']['mtd_actual'] ?? ($byKey['gross_operating_profit']['mtd_actual_pct'] ?? 0.0),
                'gop_pct_ytd' => $byKey['gop_pct']['ytd_actual'] ?? ($byKey['gross_operating_profit']['ytd_actual_pct'] ?? 0.0),
                'nop_mtd' => $byKey['nett_operating_profit']['mtd_actual'] ?? 0.0,
                'owners_profit_mtd' => $byKey['owners_profit_loss']['mtd_actual'] ?? 0.0,
                'owners_profit_ytd' => $byKey['owners_profit_loss']['ytd_actual'] ?? 0.0,
            ],
        ];
    }

    /**
     * @param  array<int, mixed>  $cols
     */
    private function hasNumericValues(array $cols): bool
    {
        foreach ([0, 2, 4, 6, 9, 11, 13, 15] as $idx) {
            if (isset($cols[$idx]) && is_numeric($cols[$idx])) {
                return true;
            }
        }

        return false;
    }

    private function classifyRowType(string $upper): string
    {
        if (isset(self::GRAND_TOTAL_MAP[$upper])) {
            return 'grand_total';
        }

        if (str_starts_with($upper, 'TOTAL ')
            || str_starts_with($upper, 'NET REVENUE WITHOUT')
            || str_starts_with($upper, 'PAYROLL & RELATED EXP.')) {
            return 'subtotal';
        }

        return 'detail';
    }

    private function detectUnit(string $upper): string
    {
        if (str_contains($upper, 'PERCENTAGE') || str_contains($upper, '%')) {
            return 'percent';
        }

        if (str_contains($upper, 'US$')) {
            return 'currency_usd';
        }

        if (preg_match('/ROOM AVAILABLE|ROOM OCCUPIED|ROOM SOLD|NUMBER OF GUEST/', $upper) === 1) {
            return 'number';
        }

        return 'money';
    }

    /**
     * @param  array<string, int>  $seenKeys
     */
    private function resolveMetricKey(string $upper, string $section, array &$seenKeys): string
    {
        if (isset(self::GRAND_TOTAL_MAP[$upper])) {
            $base = self::GRAND_TOTAL_MAP[$upper];
        } else {
            $slug = Str::slug($upper, '_');
            $sectionPrefix = Str::slug($section, '_');
            $base = $sectionPrefix !== '' && ! str_starts_with($slug, $sectionPrefix)
                ? "{$sectionPrefix}_{$slug}"
                : $slug;
        }

        $base = substr($base, 0, 130);
        $count = ($seenKeys[$base] ?? 0) + 1;
        $seenKeys[$base] = $count;

        return $count === 1 ? $base : "{$base}_{$count}";
    }

    private function titleSection(string $upper): string
    {
        return match ($upper) {
            'ROOM STATISTIC' => 'Room Statistic',
            'REVENUE' => 'Revenue',
            'COST OF SALES' => 'Cost of Sales',
            'PAYROLL AND RELATED EXPENSES' => 'Payroll & Related Expenses',
            'OTHER EXPENSES' => 'Other Expenses',
            'DEPARTMENTAL INCOME' => 'Departmental Income',
            'NON-OPERATING EXPENSES' => 'Non-Operating Expenses',
            'FIXED CHARGES' => 'Fixed Charges',
            default => Str::title(strtolower($upper)),
        };
    }

    private function numOrNull(mixed $value): ?float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return round((float) $value, 2);
    }
}
