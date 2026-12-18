<?php

namespace App\Services\PowerPro;

use App\Enums\PowerProReportType;

/**
 * Validasi rekonsiliasi otomatis antara total pada laporan sumber Power Pro
 * dengan penjumlahan baris detail hasil import.
 */
class PowerProReconciliationService
{
    private const MONEY_TOLERANCE = 1.0;

    private const COUNT_TOLERANCE = 0.01;

    /**
     * @param  array<string, mixed>  $parsed
     * @return array{status: string, checked_count: int, warning_count: int, checks: list<array{key: string, label_id: string, label_en: string, unit: string, source_total: float, imported_total: float, variance: float, matched: bool}>}
     */
    public function validate(array $parsed): array
    {
        /** @var PowerProReportType $type */
        $type = $parsed['report_type'];

        $checks = match ($type) {
            PowerProReportType::Receiving => $this->validateReceiving($parsed),
            PowerProReportType::Drr => $this->validateDrr($parsed),
            PowerProReportType::Rs => $this->validateRs($parsed),
            PowerProReportType::Forecast => $this->validateForecast($parsed),
            PowerProReportType::FnbSales => $this->validateFnbSales($parsed),
            PowerProReportType::MarketSegment => $this->validateMarketSegment($parsed),
            PowerProReportType::PnlCombine => $this->validatePnlCombine($parsed),
        };

        $warningCount = count(array_filter($checks, fn (array $c): bool => ! $c['matched']));

        return [
            'status' => $warningCount > 0 ? 'warning' : 'matched',
            'checked_count' => count($checks),
            'warning_count' => $warningCount,
            'checks' => $checks,
        ];
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @return list<array<string, mixed>>
     */
    private function validateReceiving(array $parsed): array
    {
        $lines = $parsed['lines'] ?? [];
        $summary = $parsed['summary'] ?? [];
        $importedAmount = array_reduce($lines, fn (float $sum, array $l): float => $sum + (float) ($l['amount'] ?? 0), 0.0);
        $sourceAmount = (float) ($summary['total_amount'] ?? $importedAmount);

        $checks = [
            $this->makeCheck(
                'receiving_total_amount',
                'Total Nilai Penerimaan vs Jumlah Baris',
                'Total Received Amount vs Line Sum',
                'money',
                $sourceAmount,
                $importedAmount,
                self::MONEY_TOLERANCE,
            ),
        ];

        if (isset($summary['item_count'])) {
            $checks[] = $this->makeCheck(
                'receiving_item_count',
                'Jumlah Baris Item',
                'Imported Item Line Count',
                'count',
                (float) $summary['item_count'],
                (float) count($lines),
                self::COUNT_TOLERANCE,
            );
        }

        return $checks;
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @return list<array<string, mixed>>
     */
    private function validateDrr(array $parsed): array
    {
        $metrics = $this->indexMetrics($parsed['metrics'] ?? []);
        $summary = $parsed['summary'] ?? [];
        $checks = [];

        if (isset($metrics['total_revenue'], $summary['total_revenue_today'])) {
            $checks[] = $this->makeCheck(
                'drr_total_revenue',
                'Total Revenue Hari Ini (Excel vs Impor)',
                'Today Total Revenue (Excel vs Imported)',
                'money',
                (float) $summary['total_revenue_today'],
                (float) ($metrics['total_revenue']['today_val'] ?? 0),
                self::MONEY_TOLERANCE,
            );
        }

        if (isset($metrics['total_room_revenue'], $summary['room_revenue_today'])) {
            $checks[] = $this->makeCheck(
                'drr_room_revenue',
                'Total Room Revenue Hari Ini (Excel vs Impor)',
                'Today Room Revenue (Excel vs Imported)',
                'money',
                (float) $summary['room_revenue_today'],
                (float) ($metrics['total_room_revenue']['today_val'] ?? 0),
                self::MONEY_TOLERANCE,
            );
        }

        if (isset($summary['metrics_count'])) {
            $checks[] = $this->makeCheck(
                'drr_metrics_count',
                'Jumlah Baris Metrik (Excel vs Impor)',
                'Metric Row Count (Excel vs Imported)',
                'count',
                (float) $summary['metrics_count'],
                (float) count($parsed['metrics'] ?? []),
                self::COUNT_TOLERANCE,
            );
        }

        return $checks;
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @return list<array<string, mixed>>
     */
    private function validateRs(array $parsed): array
    {
        $metrics = $this->indexMetrics($parsed['metrics'] ?? []);
        $summary = $parsed['summary'] ?? [];
        $checks = [];

        if (isset($metrics['total_room_revenue'], $summary['room_revenue_gross_today'])) {
            $checks[] = $this->makeCheck(
                'rs_room_revenue',
                'Total Room Revenue Hari Ini (Excel vs Impor)',
                'Today Room Revenue (Excel vs Imported)',
                'money',
                (float) $summary['room_revenue_gross_today'],
                (float) ($metrics['total_room_revenue']['today_val'] ?? 0),
                self::MONEY_TOLERANCE,
            );
        }

        if (isset($metrics['room_sold'], $summary['room_sold_today'])) {
            $checks[] = $this->makeCheck(
                'rs_room_sold',
                'Room Sold Hari Ini (Excel vs Impor)',
                'Today Room Sold (Excel vs Imported)',
                'count',
                (float) $summary['room_sold_today'],
                (float) ($metrics['room_sold']['today_val'] ?? 0),
                self::COUNT_TOLERANCE,
            );
        }

        if (isset($summary['metrics_count'])) {
            $checks[] = $this->makeCheck(
                'rs_metrics_count',
                'Jumlah Baris Metrik (Excel vs Impor)',
                'Metric Row Count (Excel vs Imported)',
                'count',
                (float) $summary['metrics_count'],
                (float) count($parsed['metrics'] ?? []),
                self::COUNT_TOLERANCE,
            );
        }

        return $checks;
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @return list<array<string, mixed>>
     */
    private function validateForecast(array $parsed): array
    {
        $rows = $parsed['forecast_rows'] ?? [];
        $totalRow = null;
        $dailyRows = [];
        foreach ($rows as $row) {
            if (! empty($row['is_total'])) {
                $totalRow = $row;
            } else {
                $dailyRows[] = $row;
            }
        }

        if ($totalRow === null || $dailyRows === []) {
            return [];
        }

        $sumSold = array_reduce($dailyRows, fn (float $s, array $r): float => $s + (float) ($r['room_sold'] ?? 0), 0.0);
        $sumRev = array_reduce($dailyRows, fn (float $s, array $r): float => $s + (float) ($r['net_room_revenue'] ?? 0), 0.0);

        return [
            $this->makeCheck(
                'forecast_room_sold',
                'Total Room Sold vs Penjumlahan Harian',
                'Total Room Sold vs Daily Sum',
                'count',
                (float) ($totalRow['room_sold'] ?? 0),
                $sumSold,
                self::COUNT_TOLERANCE,
            ),
            $this->makeCheck(
                'forecast_net_room_revenue',
                'Total Net Room Revenue vs Penjumlahan Harian',
                'Total Net Room Revenue vs Daily Sum',
                'money',
                (float) ($totalRow['net_room_revenue'] ?? 0),
                $sumRev,
                self::MONEY_TOLERANCE,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @return list<array<string, mixed>>
     */
    private function validateFnbSales(array $parsed): array
    {
        $rows = array_values(array_filter(
            $parsed['fnb_sales_rows'] ?? [],
            fn (array $r): bool => ($r['period_scope'] ?? '') === 'today',
        ));
        $grandTotal = null;
        $subtotalSum = 0.0;
        $hasSubtotal = false;

        foreach ($rows as $row) {
            if (($row['row_type'] ?? '') === 'grand_total') {
                $grandTotal = (float) ($row['gross_sales'] ?? 0);
            } elseif (($row['row_type'] ?? '') === 'subtotal') {
                $subtotalSum += (float) ($row['gross_sales'] ?? 0);
                $hasSubtotal = true;
            }
        }

        if ($grandTotal === null || ! $hasSubtotal) {
            return [];
        }

        return [
            $this->makeCheck(
                'fnb_gross_sales',
                'Grand Total F&B vs Penjumlahan Outlet (Today)',
                'F&B Grand Total vs Outlet Subtotals (Today)',
                'money',
                $grandTotal,
                $subtotalSum,
                self::MONEY_TOLERANCE,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @return list<array<string, mixed>>
     */
    private function validateMarketSegment(array $parsed): array
    {
        $segments = $parsed['market_segments'] ?? [];
        $summary = $parsed['summary'] ?? [];
        if ($segments === [] || ! isset($summary['mtd_room_revenue'])) {
            return [];
        }

        $importedRev = array_reduce($segments, fn (float $s, array $r): float => $s + (float) ($r['mtd_room_revenue'] ?? 0), 0.0);

        return [
            $this->makeCheck(
                'market_segment_mtd_rev',
                'Total MTD Room Revenue vs Penjumlahan Segmen',
                'Total MTD Room Revenue vs Segment Sum',
                'money',
                (float) $summary['mtd_room_revenue'],
                $importedRev,
                self::MONEY_TOLERANCE,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @return list<array<string, mixed>>
     */
    private function validatePnlCombine(array $parsed): array
    {
        $rows = $parsed['pnl_rows'] ?? [];
        $revDetails = 0.0;
        $hasDetails = false;
        $revTotal = null;

        foreach ($rows as $row) {
            if (($row['section'] ?? '') !== 'Revenue') {
                continue;
            }
            if (($row['row_type'] ?? '') === 'detail') {
                $revDetails += (float) ($row['mtd_actual'] ?? 0);
                $hasDetails = true;
            } elseif (($row['metric_key'] ?? '') === 'net_revenue_with_service_charge') {
                $revTotal = (float) ($row['mtd_actual'] ?? 0);
            }
        }

        if ($revTotal === null || ! $hasDetails) {
            return [];
        }

        return [
            $this->makeCheck(
                'pnl_mtd_revenue',
                'Net Revenue MTD vs Penjumlahan Baris Revenue',
                'MTD Net Revenue vs Revenue Detail Sum',
                'money',
                $revTotal,
                $revDetails,
                self::MONEY_TOLERANCE,
            ),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $metrics
     * @return array<string, array<string, mixed>>
     */
    private function indexMetrics(array $metrics): array
    {
        $indexed = [];
        foreach ($metrics as $m) {
            $key = (string) ($m['metric_key'] ?? '');
            if ($key !== '') {
                $indexed[$key] = $m;
            }
        }

        return $indexed;
    }

    /**
     * @return array{key: string, label_id: string, label_en: string, unit: string, source_total: float, imported_total: float, variance: float, matched: bool}
     */
    private function makeCheck(
        string $key,
        string $labelId,
        string $labelEn,
        string $unit,
        float $sourceTotal,
        float $importedTotal,
        float $tolerance,
    ): array {
        $variance = round($importedTotal - $sourceTotal, 2);

        return [
            'key' => $key,
            'label_id' => $labelId,
            'label_en' => $labelEn,
            'unit' => $unit,
            'source_total' => round($sourceTotal, 2),
            'imported_total' => round($importedTotal, 2),
            'variance' => $variance,
            'matched' => abs($variance) <= $tolerance,
        ];
    }
}
