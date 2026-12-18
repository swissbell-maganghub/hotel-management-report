<?php

namespace App\Services\PowerPro;

use App\Enums\MetricRowType;
use App\Enums\PowerProReportType;
use App\Exceptions\PowerProImportException;
use App\Services\PowerPro\Parsers\FnbSalesParser;
use App\Services\PowerPro\Parsers\ForecastParser;
use App\Services\PowerPro\Parsers\MarketSegmentParser;
use App\Services\PowerPro\Parsers\PnlCombineParser;
use App\Services\ReceivingExcelService;

class DrrRsParserService
{
    /**
     * Peta normalisasi section DRR dari label mentah Power Pro.
     *
     * @var array<string, string>
     */
    private const DRR_SECTION_MAP = [
        'REVENUE' => 'Revenue',
        'ROOM REVENUE' => 'Room Revenue',
        'FOOD REVENUE' => 'Food Revenue',
        'BEVERAGE REVENUE' => 'Beverage Revenue',
        'LAUNDRY' => 'Laundry',
        'TELECOMMUNICATION' => 'Telecommunication',
        'BUSSNIESS CENTER' => 'Business Center',
        'BUSSINESS CENTER' => 'Business Center',
        'BUSINESS CENTER' => 'Business Center',
        'HEALTY CLUB & SPA' => 'Health Club & Spa',
        'HEALTHY CLUB & SPA' => 'Health Club & Spa',
        'HEALTH CLUB & SPA' => 'Health Club & Spa',
        'OTHERS REVENUE' => 'Other Revenue',
        'OTHER REVENUE' => 'Other Revenue',
        'OTHERS REVENUE SERVICE CHARGE' => 'Service Charge',
        'LIABILITIES' => 'Liabilities',
        'PAYMENT' => 'Payment',
        'CASH' => 'Cash',
        'CREDIT CARD & CITY LEDGER' => 'Credit Card & City Ledger',
        'HOUSE BANK' => 'House Bank',
    ];

    /**
     * Baris grand total DRR (dicegah double-count terhadap detail & subtotal).
     *
     * @var array<string, string>
     */
    private const DRR_GRAND_TOTALS = [
        'TOTAL REVENUE' => 'total_revenue',
        'TOTAL LIABILITIES' => 'total_liabilities',
        'TOTAL REVENUE & LIABILITIES' => 'total_revenue_and_liabilities',
        'TOTAL PAYMENT' => 'total_payment',
        'TOTAL HOUSE BANK' => 'total_house_bank',
        'YESTERDAY BALANCE' => 'yesterday_balance',
        'NET TODAY' => 'net_today',
        'TODAY BALANCE' => 'today_balance',
    ];

    /**
     * Baris subtotal DRR.
     *
     * @var array<string, string>
     */
    private const DRR_SUBTOTALS = [
        'TOTAL ROOM REVENUE' => 'total_room_revenue',
        'TOTAL FOOD REVENUE' => 'total_food_revenue',
        'TOTAL BEVERAGE REVENUE' => 'total_beverage_revenue',
        'TOTAL F&B REVENUE' => 'total_fb_revenue',
        'TOTAL LAUNDRY' => 'total_laundry',
        'TOTAL TELECOMMUNICATION' => 'total_telecommunication',
        'TOTAL BUSSINESS CENTER' => 'total_business_center',
        'TOTAL BUSSNIESS CENTER' => 'total_business_center',
        'TOTAL BUSINESS CENTER' => 'total_business_center',
        'TOTAL SPA' => 'total_spa',
        'TOTAL OTHER REVENUE' => 'total_other_revenue',
        'TOTAL REVENUE SERVICE CHARGE' => 'total_revenue_service_charge',
        'TOTAL CASH' => 'total_cash',
        'TOTAL CREDIT CARD & CITY LEDGER' => 'total_credit_card_and_city_ledger',
    ];

    /**
     * Peta normalisasi typo Power Pro (case-insensitive substring replacement).
     *
     * @var array<string, string>
     */
    private const TYPO_REPLACEMENTS = [
        'in room dinning' => 'in room dining',
        'bussniess center' => 'business center',
        'bussiness center' => 'business center',
        'healty club & spa' => 'health club and spa',
        'healthy club & spa' => 'health club and spa',
        'miscelleneouse' => 'miscellaneous',
        'miscelleneous' => 'miscellaneous',
        'swiss café' => 'swiss cafe',
        'room occupaid' => 'room occupied',
        'debit of us' => 'debit off us',
        'credit of us' => 'credit off us',
        'a\\p' => 'ap',
        'a/p' => 'ap',
    ];

    /**
     * Peta metric_key kanonik untuk Room Statistic Report (RS).
     *
     * @var array<string, array{key: string, row_type: MetricRowType}>
     */
    private const RS_CANONICAL_MAP = [
        'TOTAL ROOM' => ['key' => 'total_room', 'row_type' => MetricRowType::Subtotal],
        'TOTAL SALEABLE' => ['key' => 'total_saleable', 'row_type' => MetricRowType::Subtotal],
        'ROOM SOLD' => ['key' => 'room_sold', 'row_type' => MetricRowType::Detail],
        'ROOM OCCUPAId' => ['key' => 'room_occupied', 'row_type' => MetricRowType::Detail],
        'ROOM OCCUPIED' => ['key' => 'room_occupied', 'row_type' => MetricRowType::Detail],
        'OCCUPANCY %' => ['key' => 'occupancy_pct', 'row_type' => MetricRowType::Detail],
        'OCCUPANCY INC COMPL%' => ['key' => 'occupancy_inc_compl_pct', 'row_type' => MetricRowType::Detail],
        'AVERAGE DAILY RATE (ADR)' => ['key' => 'adr', 'row_type' => MetricRowType::Detail],
        'AVERAGE RATE / GUEST' => ['key' => 'average_rate_per_guest', 'row_type' => MetricRowType::Detail],
        'REV PAR' => ['key' => 'revpar', 'row_type' => MetricRowType::Detail],
        'TOTAL ROOM REVENUE' => ['key' => 'total_room_revenue', 'row_type' => MetricRowType::GrandTotal],
        'FORECAST OCCUPANCY %' => ['key' => 'forecast_occupancy_pct', 'row_type' => MetricRowType::Detail],
    ];

    private readonly ForecastParser $forecastParser;

    private readonly MarketSegmentParser $marketSegmentParser;

    private readonly FnbSalesParser $fnbSalesParser;

    private readonly PnlCombineParser $pnlCombineParser;

    public function __construct(
        private readonly FileDetectorService $detector,
        private readonly ReceivingExcelService $receiving,
        ?ForecastParser $forecastParser = null,
        ?MarketSegmentParser $marketSegmentParser = null,
        ?FnbSalesParser $fnbSalesParser = null,
        ?PnlCombineParser $pnlCombineParser = null,
    ) {
        $this->forecastParser = $forecastParser ?? new ForecastParser;
        $this->marketSegmentParser = $marketSegmentParser ?? new MarketSegmentParser;
        $this->fnbSalesParser = $fnbSalesParser ?? new FnbSalesParser;
        $this->pnlCombineParser = $pnlCombineParser ?? new PnlCombineParser;
    }

    /**
     * Parse file laporan Power Pro / POS / Accounting dari path absolut.
     *
     * @return array{
     *     report_type: PowerProReportType,
     *     report_date: ?string,
     *     period_start: ?string,
     *     period_end: ?string,
     *     file_hash: string,
     *     file_size: int,
     *     detected_format: string,
     *     metrics: list<array<string, mixed>>,
     *     lines: list<array<string, mixed>>,
     *     forecast_rows: list<array<string, mixed>>,
     *     market_segments: list<array<string, mixed>>,
     *     fnb_sales_rows: list<array<string, mixed>>,
     *     pnl_rows: list<array<string, mixed>>,
     *     summary: array<string, float|int|string|null>
     * }
     */
    public function parse(string $absolutePath, ?string $originalFilename = null): array
    {
        $detected = $this->detector->detect($absolutePath, $originalFilename);
        $type = $detected['report_type'];

        $metrics = [];
        $lines = [];
        $forecastRows = [];
        $marketSegments = [];
        $fnbSalesRows = [];
        $pnlRows = [];
        $summary = [];

        switch ($type) {
            case PowerProReportType::Drr:
                $metrics = $this->parseDrrRows($detected['rows'], (string) $detected['report_date']);
                $summary = $this->buildDrrSummary($metrics);
                break;

            case PowerProReportType::Rs:
                $metrics = $this->parseRsRows($detected['rows'], (string) $detected['report_date']);
                $summary = $this->buildRsSummary($metrics);
                break;

            case PowerProReportType::Receiving:
                $lines = $this->parseReceivingRows($detected['rows']);
                $summary = $this->buildReceivingSummary($lines);
                break;

            case PowerProReportType::Forecast:
                $res = $this->forecastParser->parse($detected['rows']);
                $forecastRows = $res['forecast_rows'];
                $summary = $res['summary'];
                break;

            case PowerProReportType::MarketSegment:
                $res = $this->marketSegmentParser->parse($detected['rows']);
                $marketSegments = $res['market_segments'];
                $summary = $res['summary'];
                break;

            case PowerProReportType::FnbSales:
                $res = $this->fnbSalesParser->parse($detected['sheets'], (string) $detected['report_date']);
                $fnbSalesRows = $res['fnb_sales_rows'];
                $summary = $res['summary'];
                break;

            case PowerProReportType::PnlCombine:
                $res = $this->pnlCombineParser->parse($detected['rows']);
                $pnlRows = $res['pnl_rows'];
                $summary = $res['summary'];
                break;
        }

        if ($metrics === [] && $lines === [] && $forecastRows === [] && $marketSegments === [] && $fnbSalesRows === [] && $pnlRows === []) {
            throw new PowerProImportException(
                'Tidak ada baris data yang berhasil diekstrak dari file '.$type->label().'.',
                'no_metrics_extracted'
            );
        }

        return [
            'report_type' => $type,
            'report_date' => $detected['report_date'],
            'period_start' => $detected['period_start'],
            'period_end' => $detected['period_end'],
            'file_hash' => $detected['file_hash'],
            'file_size' => $detected['file_size'],
            'detected_format' => $detected['detected_format'],
            'metrics' => $metrics,
            'lines' => $lines,
            'forecast_rows' => $forecastRows,
            'market_segments' => $marketSegments,
            'fnb_sales_rows' => $fnbSalesRows,
            'pnl_rows' => $pnlRows,
            'summary' => $summary,
        ];
    }

    /**
     * Ratakan dokumen Receiving (hasil parser modul Receiving) menjadi satu baris per item.
     *
     * @param  array<int, array<int, string|float>>  $rows
     * @return list<array<string, mixed>>
     */
    private function parseReceivingRows(array $rows): array
    {
        $lines = [];
        $sortOrder = 0;

        foreach ($this->receiving->parseRows($rows)['documents'] as $doc) {
            // Gudang data memakai kolom Amount dari file apa adanya (harga satuan di file sudah dibulatkan,
            // jadi qty × harga bisa selisih beberapa rupiah). Fallback hitung bila kolom Amount kosong.
            $amounts = array_map(
                fn (array $item): float => (float) ($item['file_amount'] != 0.0 ? $item['file_amount'] : $item['amount']),
                $doc['items']
            );
            $hasIssue = $doc['file_subtotal'] !== null && abs($doc['file_subtotal'] - array_sum($amounts)) > 0.5;

            foreach ($doc['items'] as $index => $item) {
                $lines[] = [
                    'document_serial' => (string) $doc['doc_serial'],
                    'document_number' => (string) $doc['doc_number'],
                    'document_date' => $doc['doc_date'],
                    'store_code' => $doc['store_code'] ?: null,
                    'cost_center' => $doc['cost_center'] ?: null,
                    'supplier_code' => $doc['supplier_code'] ?: null,
                    'supplier_name' => (string) $doc['supplier_name'],
                    'part_number' => (string) $item['part_number'],
                    'item_name' => (string) $item['item_name'],
                    'po_number' => $item['po_number'] !== '' && $item['po_number'] !== '0' ? $item['po_number'] : null,
                    'cost_group' => $item['cost_group'] ?: null,
                    'qty_f' => (float) $item['qty_f'],
                    'unit_f' => $item['unit_f'] ?: null,
                    'qty_l' => (float) $item['qty_l'],
                    'unit_l' => $item['unit_l'] ?: null,
                    'quantity' => (float) $item['quantity'],
                    'price' => (float) $item['price'],
                    'amount' => $amounts[$index],
                    'has_issue' => $hasIssue,
                    'sort_order' => ++$sortOrder,
                ];
            }
        }

        return $lines;
    }

    /**
     * Ringkasan angka kunci Receiving Report untuk preview UI.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, float|int|string|null>
     */
    private function buildReceivingSummary(array $lines): array
    {
        $documents = [];
        $suppliers = [];
        $issueDocuments = [];
        $total = 0.0;

        foreach ($lines as $line) {
            $docKey = $line['document_serial'].'|'.$line['document_number'];
            $documents[$docKey] = true;
            $suppliers[$line['supplier_code'] ?? $line['supplier_name']] = true;
            $total += (float) $line['amount'];
            if ($line['has_issue']) {
                $issueDocuments[$docKey] = true;
            }
        }

        return [
            'document_count' => count($documents),
            'item_count' => count($lines),
            'supplier_count' => count($suppliers),
            'total_amount' => round($total, 2),
            'issue_document_count' => count($issueDocuments),
        ];
    }

    /**
     * Parse baris DRR berdasarkan indeks kolom terverifikasi:
     * col 0 = Description, col 2 = Today (geser dari header col 3), col 4 = MTD,
     * col 5 = MTD Budget, col 6 = MTD Variance (%), col 7 = YTD (geser dari header col 8),
     * col 9 = YTD Budget, col 10 = YTD Variance (%).
     *
     * @param  array<int, array<int, string|float>>  $rows
     * @return list<array<string, mixed>>
     */
    private function parseDrrRows(array $rows, string $reportDate): array
    {
        $metrics = [];
        $currentSection = 'General';
        $sortOrder = 0;

        foreach ($rows as $cols) {
            if ($this->isNoiseOrPageBreakRow($cols, 'Daily Revenue Report')) {
                continue;
            }

            $rawLabel = isset($cols[0]) && is_string($cols[0]) ? trim($cols[0]) : '';
            if ($rawLabel === '') {
                continue;
            }

            $upper = strtoupper($rawLabel);
            $hasNumeric = $this->hasNumericInColumns($cols, [2, 4, 5, 6, 7, 9, 10]);

            // Baris "HOUSE BANK" pada Power Pro membawa angka 0 pada seluruh kolom sebagai penanda section.
            if ($upper === 'HOUSE BANK' && $this->allColumnsZero($cols, [2, 4, 5, 6, 7, 9, 10])) {
                $currentSection = 'House Bank';

                continue;
            }

            // Header section/sub-section (hanya teks label di kolom 0 tanpa kolom numerik).
            if (! $hasNumeric) {
                if (isset(self::DRR_SECTION_MAP[$upper])) {
                    $currentSection = self::DRR_SECTION_MAP[$upper];
                }

                continue;
            }

            $section = in_array($upper, ['YESTERDAY BALANCE', 'NET TODAY', 'TODAY BALANCE'], true)
                ? 'Balance Summary'
                : $currentSection;

            [$rowType, $metricKey] = $this->classifyDrrRow($rawLabel, $section);
            $sortOrder++;

            $metrics[] = [
                'report_type' => PowerProReportType::Drr->value,
                'report_date' => $reportDate,
                'section' => $section,
                'metric_key' => $metricKey,
                'metric_label' => $rawLabel,
                'row_type' => $rowType->value,
                'sort_order' => $sortOrder,
                'today_val' => $this->numericOrNull($cols, 2),
                'mtd_val' => $this->numericOrNull($cols, 4),
                'mtd_budget' => $this->numericOrNull($cols, 5),
                'mtd_var_pct' => $this->numericOrNull($cols, 6),
                'ytd_val' => $this->numericOrNull($cols, 7),
                'ytd_budget' => $this->numericOrNull($cols, 9),
                'ytd_var_pct' => $this->numericOrNull($cols, 10),
            ];
        }

        return $metrics;
    }

    /**
     * Parse baris RS berdasarkan indeks kolom terverifikasi:
     * col 0 = Description, col 3 = Today, col 4 = MTD Actual, col 5 = MTD Budget,
     * col 6 = MTD Variance (absolut), col 7 = YTD Actual, col 9 = YTD Budget,
     * col 10 = YTD Variance (absolut).
     *
     * @param  array<int, array<int, string|float>>  $rows
     * @return list<array<string, mixed>>
     */
    private function parseRsRows(array $rows, string $reportDate): array
    {
        $metrics = [];
        $sortOrder = 0;

        foreach ($rows as $cols) {
            if ($this->isNoiseOrPageBreakRow($cols, 'Room Statistic Report')) {
                continue;
            }

            $rawLabel = isset($cols[0]) && is_string($cols[0]) ? trim($cols[0]) : '';
            if ($rawLabel === '') {
                continue;
            }

            if (! $this->hasNumericInColumns($cols, [3, 4, 5, 6, 7, 9, 10])) {
                continue;
            }

            [$rowType, $metricKey] = $this->classifyRsRow($rawLabel);
            $sortOrder++;

            $metrics[] = [
                'report_type' => PowerProReportType::Rs->value,
                'report_date' => $reportDate,
                'section' => 'Room Statistics',
                'metric_key' => $metricKey,
                'metric_label' => $rawLabel,
                'row_type' => $rowType->value,
                'sort_order' => $sortOrder,
                'today_val' => $this->numericOrNull($cols, 3),
                'mtd_val' => $this->numericOrNull($cols, 4),
                'mtd_budget' => $this->numericOrNull($cols, 5),
                'mtd_var_pct' => $this->numericOrNull($cols, 6),
                'ytd_val' => $this->numericOrNull($cols, 7),
                'ytd_budget' => $this->numericOrNull($cols, 9),
                'ytd_var_pct' => $this->numericOrNull($cols, 10),
            ];
        }

        return $metrics;
    }

    /**
     * @return array{0: MetricRowType, 1: string}
     */
    private function classifyDrrRow(string $rawLabel, string $section): array
    {
        $upper = strtoupper(trim($rawLabel));

        if (isset(self::DRR_GRAND_TOTALS[$upper])) {
            return [MetricRowType::GrandTotal, self::DRR_GRAND_TOTALS[$upper]];
        }

        if (isset(self::DRR_SUBTOTALS[$upper])) {
            return [MetricRowType::Subtotal, self::DRR_SUBTOTALS[$upper]];
        }

        if (str_starts_with($upper, 'TOTAL ')) {
            return [MetricRowType::Subtotal, $this->normalizeMetricKey($rawLabel)];
        }

        $baseKey = $this->normalizeMetricKey($rawLabel);

        // Scope detail key menurut section agar outlet yang sama (mis. Swiss Cafe di Food vs Beverage) tetap unik.
        $scopedKey = match ($section) {
            'Food Revenue' => 'food_'.$baseKey,
            'Beverage Revenue' => 'beverage_'.$baseKey,
            'Other Revenue' => 'other_'.preg_replace('/_other$/', '', $baseKey),
            'Service Charge' => 'service_charge_'.preg_replace('/_service_charge$/', '', $baseKey),
            'Business Center' => 'business_center_'.$baseKey,
            default => $baseKey,
        };

        return [MetricRowType::Detail, $scopedKey];
    }

    /**
     * @return array{0: MetricRowType, 1: string}
     */
    private function classifyRsRow(string $rawLabel): array
    {
        $upper = strtoupper(trim($rawLabel));

        foreach (self::RS_CANONICAL_MAP as $pattern => $mapped) {
            if (strtoupper($pattern) === $upper) {
                return [$mapped['row_type'], $mapped['key']];
            }
        }

        $key = $this->normalizeMetricKey($rawLabel);

        if (str_starts_with($upper, 'TOTAL ')) {
            return [MetricRowType::Subtotal, $key];
        }

        return [MetricRowType::Detail, $key];
    }

    public function normalizeMetricKey(string $rawLabel): string
    {
        $normalized = mb_strtolower(trim($rawLabel), 'UTF-8');

        foreach (self::TYPO_REPLACEMENTS as $typo => $fixed) {
            $normalized = str_replace($typo, $fixed, $normalized);
        }

        $normalized = str_replace(['%', '&'], [' pct', ' and '], $normalized);
        $normalized = preg_replace('/[^a-z0-9]+/', '_', $normalized) ?? $normalized;
        $normalized = trim($normalized, '_');

        return $normalized !== '' ? $normalized : 'unknown_metric';
    }

    /**
     * @param  array<int, string|float>  $cols
     */
    private function isNoiseOrPageBreakRow(array $cols, string $reportTitle): bool
    {
        $col0 = isset($cols[0]) && is_string($cols[0]) ? trim($cols[0]) : '';
        $col4 = isset($cols[4]) && is_string($cols[4]) ? trim($cols[4]) : '';

        if ($col4 !== '' && stripos($col4, $reportTitle) !== false) {
            return true;
        }

        if ($col0 !== '') {
            if (
                stripos($col0, 'Continue to next page') !== false
                || stripos($col0, 'End of Report') !== false
                || strcasecmp($col0, 'Description') === 0
                || stripos($col0, 'Swiss-belhotel') !== false
            ) {
                return true;
            }
        }

        // Baris tanda tangan / header kolom berulang tanpa nilai di kolom 0.
        if ($col0 === '') {
            return true;
        }

        return false;
    }

    /**
     * @param  array<int, string|float>  $cols
     * @param  list<int>  $indices
     */
    private function hasNumericInColumns(array $cols, array $indices): bool
    {
        foreach ($indices as $index) {
            if (array_key_exists($index, $cols) && is_numeric($cols[$index])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, string|float>  $cols
     * @param  list<int>  $indices
     */
    private function allColumnsZero(array $cols, array $indices): bool
    {
        $foundAny = false;
        foreach ($indices as $index) {
            if (array_key_exists($index, $cols) && is_numeric($cols[$index])) {
                $foundAny = true;
                if ((float) $cols[$index] !== 0.0) {
                    return false;
                }
            }
        }

        return $foundAny;
    }

    /**
     * @param  array<int, string|float>  $cols
     */
    private function numericOrNull(array $cols, int $index): ?float
    {
        if (! array_key_exists($index, $cols) || ! is_numeric($cols[$index])) {
            return null;
        }

        return round((float) $cols[$index], 2);
    }

    /**
     * Ringkasan angka kunci DRR untuk preview UI (Room Revenue nett sebelum 10% SC).
     *
     * @param  list<array<string, mixed>>  $metrics
     * @return array<string, float|int|string|null>
     */
    private function buildDrrSummary(array $metrics): array
    {
        $byKey = $this->indexByMetricKey($metrics);

        return [
            'room_revenue_basis' => 'nett_excl_service_charge',
            'room_revenue_today' => $byKey['total_room_revenue']['today_val'] ?? null,
            'room_revenue_mtd' => $byKey['total_room_revenue']['mtd_val'] ?? null,
            'room_revenue_ytd' => $byKey['total_room_revenue']['ytd_val'] ?? null,
            'fb_revenue_today' => $byKey['total_fb_revenue']['today_val'] ?? null,
            'fb_revenue_mtd' => $byKey['total_fb_revenue']['mtd_val'] ?? null,
            'fb_revenue_ytd' => $byKey['total_fb_revenue']['ytd_val'] ?? null,
            'total_revenue_today' => $byKey['total_revenue']['today_val'] ?? null,
            'total_revenue_mtd' => $byKey['total_revenue']['mtd_val'] ?? null,
            'total_revenue_budget_mtd' => $byKey['total_revenue']['mtd_budget'] ?? null,
            'total_revenue_var_pct_mtd' => $byKey['total_revenue']['mtd_var_pct'] ?? null,
            'total_revenue_ytd' => $byKey['total_revenue']['ytd_val'] ?? null,
            'total_payment_today' => $byKey['total_payment']['today_val'] ?? null,
            'metrics_count' => count($metrics),
        ];
    }

    /**
     * Ringkasan angka kunci RS untuk preview UI (Room Revenue gross termasuk 10% SC).
     *
     * @param  list<array<string, mixed>>  $metrics
     * @return array<string, float|int|string|null>
     */
    private function buildRsSummary(array $metrics): array
    {
        $byKey = $this->indexByMetricKey($metrics);

        return [
            'room_revenue_basis' => 'gross_incl_10pct_service_charge',
            'room_sold_today' => $byKey['room_sold']['today_val'] ?? null,
            'room_sold_mtd' => $byKey['room_sold']['mtd_val'] ?? null,
            'available_room_today' => $byKey['available_room']['today_val'] ?? null,
            'occupancy_pct_today' => $byKey['occupancy_pct']['today_val'] ?? null,
            'occupancy_pct_mtd' => $byKey['occupancy_pct']['mtd_val'] ?? null,
            'occupancy_pct_budget_mtd' => $byKey['occupancy_pct']['mtd_budget'] ?? null,
            'adr_today' => $byKey['adr']['today_val'] ?? null,
            'adr_mtd' => $byKey['adr']['mtd_val'] ?? null,
            'revpar_today' => $byKey['revpar']['today_val'] ?? null,
            'revpar_mtd' => $byKey['revpar']['mtd_val'] ?? null,
            'room_revenue_gross_today' => $byKey['total_room_revenue']['today_val'] ?? null,
            'room_revenue_gross_mtd' => $byKey['total_room_revenue']['mtd_val'] ?? null,
            'metrics_count' => count($metrics),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $metrics
     * @return array<string, array<string, mixed>>
     */
    private function indexByMetricKey(array $metrics): array
    {
        $indexed = [];
        foreach ($metrics as $metric) {
            $indexed[(string) $metric['metric_key']] = $metric;
        }

        return $indexed;
    }
}
