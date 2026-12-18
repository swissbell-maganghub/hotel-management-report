<?php

namespace App\Services\PowerPro\Parsers;

use App\Exceptions\PowerProImportException;

class FnbSalesParser
{
    /**
     * Peta sheet ke period_scope. Sheet Forecast MTD/YTD pada ekspor POS bernilai 0 sehingga dilewati.
     *
     * @var array<string, string>
     */
    private const SHEET_SCOPES = [
        'Today' => 'today',
        'MTD' => 'mtd',
        'YTD' => 'ytd',
    ];

    /**
     * Parse sheet Today, MTD, dan YTD dari F&B Sales Report (OLE2).
     * Melakukan sanity check rumus SC (10%) & Tax (10%) pada Grand Total untuk mendeteksi perubahan urutan kolom POS.
     *
     * @param  array<string, array<int, array<int, mixed>>>  $sheets
     * @return array{
     *     fnb_sales_rows: list<array<string, mixed>>,
     *     summary: array<string, float|int>
     * }
     */
    public function parse(array $sheets, string $reportDate): array
    {
        $allRows = [];
        $grandTotals = [];

        foreach (self::SHEET_SCOPES as $sheetName => $scope) {
            $sheetRows = $sheets[$sheetName] ?? null;
            if (! is_array($sheetRows)) {
                continue;
            }

            $currentOutlet = null;
            $sortOrder = 0;

            foreach ($sheetRows as $cols) {
                $rawLabel = (string) ($cols[0] ?? '');
                $trimmed = trim($rawLabel);

                if ($trimmed === '') {
                    continue;
                }

                $isIndented = str_starts_with($rawLabel, '  ');
                $isGrandTotal = strcasecmp($trimmed, 'Grand Total') === 0;
                $isOutletTotal = strcasecmp($trimmed, 'Total') === 0;

                if (! $isIndented && ! $isGrandTotal && ! $isOutletTotal) {
                    $currentOutlet = $this->normalizeOutletName($trimmed);

                    continue;
                }

                $rowType = match (true) {
                    $isGrandTotal => 'grand_total',
                    $isOutletTotal => 'subtotal',
                    default => 'detail',
                };

                $outletName = $isGrandTotal ? 'Grand Total' : ($currentOutlet ?? 'Unknown Outlet');
                $mealPeriod = $rowType === 'detail' ? $trimmed : null;

                $sortOrder++;
                $entry = [
                    'report_date' => $reportDate,
                    'period_scope' => $scope,
                    'outlet_name' => $outletName,
                    'meal_period' => $mealPeriod,
                    'row_type' => $rowType,
                    'sort_order' => $sortOrder,
                    'gross_sales' => round((float) ($cols[1] ?? 0), 2),
                    'food_sales' => round((float) ($cols[2] ?? 0), 2),
                    'beverage_sales' => round((float) ($cols[3] ?? 0), 2),
                    'other_sales' => round((float) ($cols[4] ?? 0), 2),
                    'food_discount' => round((float) ($cols[5] ?? 0), 2),
                    'beverage_discount' => round((float) ($cols[6] ?? 0), 2),
                    'other_discount' => round((float) ($cols[7] ?? 0), 2),
                    'service_charge' => round((float) ($cols[8] ?? 0), 2),
                    'tax_amount' => round((float) ($cols[9] ?? 0), 2),
                    'other_charge' => round((float) ($cols[10] ?? 0), 2),
                    'covers' => (int) round((float) ($cols[11] ?? 0)),
                    'bills' => (int) round((float) ($cols[12] ?? 0)),
                    'avg_food_per_cover' => round((float) ($cols[13] ?? 0), 2),
                    'avg_beverage_per_cover' => round((float) ($cols[14] ?? 0), 2),
                    'comp_food' => round((float) ($cols[15] ?? 0), 2),
                    'comp_beverage' => round((float) ($cols[16] ?? 0), 2),
                    'comp_other' => round((float) ($cols[17] ?? 0), 2),
                ];

                $allRows[] = $entry;

                if ($isGrandTotal) {
                    $this->assertReasonableFormula($entry, $sheetName);
                    $grandTotals[$scope] = $entry;
                }
            }
        }

        $today = $grandTotals['today'] ?? null;
        $mtd = $grandTotals['mtd'] ?? null;
        $ytd = $grandTotals['ytd'] ?? null;

        return [
            'fnb_sales_rows' => $allRows,
            'summary' => [
                'gross_sales_today' => $today['gross_sales'] ?? 0.0,
                'food_sales_today' => $today['food_sales'] ?? 0.0,
                'beverage_sales_today' => $today['beverage_sales'] ?? 0.0,
                'other_sales_today' => $today['other_sales'] ?? 0.0,
                'service_charge_today' => $today['service_charge'] ?? 0.0,
                'tax_amount_today' => $today['tax_amount'] ?? 0.0,
                'covers_today' => $today['covers'] ?? 0,
                'bills_today' => $today['bills'] ?? 0,
                'gross_sales_mtd' => $mtd['gross_sales'] ?? 0.0,
                'food_sales_mtd' => $mtd['food_sales'] ?? 0.0,
                'beverage_sales_mtd' => $mtd['beverage_sales'] ?? 0.0,
                'covers_mtd' => $mtd['covers'] ?? 0,
                'gross_sales_ytd' => $ytd['gross_sales'] ?? 0.0,
            ],
        ];
    }

    /**
     * Validasi bahwa kolom Grand Total masih mengikuti rumus pajak/service charge POS (toleransi 15% untuk item non-SC/non-tax).
     *
     * @param  array<string, mixed>  $row
     */
    private function assertReasonableFormula(array $row, string $sheetName): void
    {
        $gross = (float) $row['gross_sales'];
        if ($gross <= 0.0) {
            return;
        }

        $nett = (float) $row['food_sales'] + (float) $row['beverage_sales'] + (float) $row['other_sales']
            - (float) $row['food_discount'] - (float) $row['beverage_discount'] - (float) $row['other_discount'];
        $reconstructed = $nett + (float) $row['service_charge'] + (float) $row['tax_amount'] + (float) $row['other_charge'];

        if ($nett <= 0.0 || abs($gross - $reconstructed) / $gross > 0.15) {
            throw new PowerProImportException(
                "Struktur kolom F&B Sales Report pada sheet {$sheetName} tidak sesuai rumus standar (Gross != Nett + SC + Tax). Periksa apakah format ekspor POS berubah.",
                'unexpected_column_layout',
                ['sheet' => $sheetName, 'gross' => $gross, 'reconstructed' => round($reconstructed, 2)]
            );
        }
    }

    private function normalizeOutletName(string $name): string
    {
        $replacements = [
            'Swiss Cafe - Dinne In' => 'Swiss Cafe - Dine In',
            'In Room Dinning' => 'In Room Dining',
        ];

        return $replacements[$name] ?? $name;
    }
}
