<?php

namespace App\Services\ReportData;

use App\Enums\PowerProReportType;
use App\Enums\ReportUploadStatus;
use App\Models\Department;
use App\Models\PowerProDailyMetric;
use App\Models\PowerProFnbSalesRow;
use App\Models\PowerProForecastRow;
use App\Models\PowerProPnlRow;
use App\Models\PowerProReceivingLine;
use App\Models\ReportMetric;
use App\Models\ReportUpload;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Lapisan baca tunggal (semantic layer) Data Hub: dashboard dan modul lain meminta data laporan
 * hanya lewat kelas ini, dan nilai laporannya hanya dari upload berstatus Published (approved).
 * completeness() juga membaca status upload yang belum terbit, tanpa nilai laporannya.
 */
class MetricCatalog
{
    /** Ukuran nilai laporan harian Power Pro (Today / Month-to-date / Year-to-date). */
    public const MEASURES = ['today_val', 'mtd_val', 'ytd_val'];

    /** Kolom angka satu baris laporan harian, urut seperti di file Power Pro. */
    private const FILE_COLUMNS = ['today_val', 'mtd_val', 'mtd_budget', 'mtd_var_pct', 'ytd_val', 'ytd_budget', 'ytd_var_pct'];

    /**
     * Metrik turunan Receiving Report (dihitung dari baris item per hari).
     *
     * @var array<string, array{id: string, en: string}>
     */
    public const RECEIVING_METRICS = [
        'total_amount' => ['id' => 'Total nilai penerimaan', 'en' => 'Total received amount'],
        'document_count' => ['id' => 'Jumlah dokumen', 'en' => 'Document count'],
        'item_count' => ['id' => 'Jumlah baris item', 'en' => 'Item line count'],
    ];

    /** @var array<string, array{id: string, en: string}> */
    public const FORECAST_METRICS = [
        'occ_exc_pct' => ['id' => 'Okupansi Proyeksi (%)', 'en' => 'Forecast Occupancy (%)'],
        'occ_inc_pct' => ['id' => 'Okupansi incl. Comp/HU (%)', 'en' => 'Occupancy incl. Comp/HU (%)'],
        'room_sold' => ['id' => 'Kamar Terjual (Proyeksi)', 'en' => 'Forecast Room Sold'],
        'avg_room_rate' => ['id' => 'Average Room Rate (ARR)', 'en' => 'Average Room Rate (ARR)'],
        'net_room_revenue' => ['id' => 'Net Room Revenue (Proyeksi)', 'en' => 'Forecast Net Room Revenue'],
    ];

    /** @var array<string, array{id: string, en: string}> */
    public const MARKET_SEGMENT_METRICS = [
        'mtd_room_revenue' => ['id' => 'Total Room Revenue (MTD)', 'en' => 'Total Room Revenue (MTD)'],
        'mtd_room_nights' => ['id' => 'Total Room Nights (MTD)', 'en' => 'Total Room Nights (MTD)'],
        'mtd_pax' => ['id' => 'Total Tamu / Pax (MTD)', 'en' => 'Total Guests / Pax (MTD)'],
    ];

    /** @var array<string, array{id: string, en: string}> */
    public const FNB_SALES_METRICS = [
        'gross_sales' => ['id' => 'Gross Sales F&B', 'en' => 'F&B Gross Sales'],
        'food_sales' => ['id' => 'Penjualan Food (Nett)', 'en' => 'Food Sales (Nett)'],
        'beverage_sales' => ['id' => 'Penjualan Beverage (Nett)', 'en' => 'Beverage Sales (Nett)'],
        'covers' => ['id' => 'Jumlah Covers (Tamu)', 'en' => 'Guest Covers'],
        'bills' => ['id' => 'Jumlah Bills (Transaksi)', 'en' => 'Bills Count'],
    ];

    /** @var array<string, array{id: string, en: string}> */
    public const PNL_METRICS = [
        'net_revenue_with_service_charge' => ['id' => 'Net Revenue (w/ SC)', 'en' => 'Net Revenue (w/ SC)'],
        'total_departmental_income' => ['id' => 'Total Departmental Income', 'en' => 'Total Departmental Income'],
        'gross_operating_profit' => ['id' => 'Gross Operating Profit (GOP)', 'en' => 'Gross Operating Profit (GOP)'],
        'gop_pct' => ['id' => 'Persentase GOP (%)', 'en' => '% GOP'],
        'nett_operating_profit' => ['id' => 'Nett Operating Profit', 'en' => 'Nett Operating Profit'],
        'owners_profit_loss' => ['id' => "Owner's Profit / (Loss)", 'en' => "Owner's Profit / (Loss)"],
    ];

    /**
     * Daftar laporan yang punya data terbit beserta rentang tanggal dan metriknya (Jelajah Data).
     *
     * @return list<array{report_type: string, report_label: string, department_name: string, date_from: ?string, date_to: ?string, published_count: int, dates: list<string>, metrics: list<array<string, mixed>>}>
     */
    public function availableMetrics(string $locale = 'id'): array
    {
        $departmentNames = $this->departmentNames($locale);
        $catalog = [];

        foreach (PowerProReportType::cases() as $type) {
            $published = ReportUpload::approved()->ofType($type);
            $dateFrom = $type->isPeriodic()
                ? (clone $published)->min('period_start')
                : (clone $published)->min('report_date');
            $dateTo = $type->isPeriodic()
                ? (clone $published)->max('period_end')
                : (clone $published)->max('report_date');

            // Tanggal yang benar-benar punya data: Jelajah Data hanya menawarkan ini.
            $dates = match ($type) {
                PowerProReportType::Receiving => PowerProReceivingLine::approved()->toBase()->distinct()->orderBy('document_date')->pluck('document_date'),
                PowerProReportType::Forecast => PowerProForecastRow::approved()->where('is_total', false)->whereNotNull('forecast_date')->toBase()->distinct()->orderBy('forecast_date')->pluck('forecast_date'),
                PowerProReportType::MarketSegment, PowerProReportType::PnlCombine => (clone $published)->toBase()->distinct()->orderBy('period_start')->pluck('period_start'),
                default => (clone $published)->toBase()->distinct()->orderBy('report_date')->pluck('report_date'),
            };

            $catalog[] = [
                'report_type' => $type->value,
                'report_label' => $type->label($locale),
                'department_name' => $departmentNames[$type->departmentCode()] ?? $type->departmentCode(),
                'date_from' => $dateFrom ? Carbon::parse($dateFrom)->toDateString() : null,
                'date_to' => $dateTo ? Carbon::parse($dateTo)->toDateString() : null,
                'published_count' => (clone $published)->count(),
                'dates' => $dates->map(fn (string $date): string => substr($date, 0, 10))->unique()->values()->all(),
                'metrics' => $this->metricsFor($type, $locale),
            ];
        }

        return $catalog;
    }

    /**
     * Kelengkapan unggahan per laporan dalam satu bulan, hanya untuk laporan yang boleh dilihat user.
     * Status: published, waiting, revision, missing (sudah lewat, belum diunggah), upcoming (belum jatuh tempo).
     * Tanpa $month, dipakai bulan data terbaru yang diunggah.
     *
     * @return array{month: string, months: array<string, array<string, int>>, month_label: string, previous: string, next: string, days: list<string>, rows: list<array<string, mixed>>}
     */
    public function completeness(User $user, ?string $month = null, string $locale = 'id'): array
    {
        $today = now('Asia/Makassar')->toDateString();
        $uploads = ReportUpload::visibleTo($user)->where('status', '!=', ReportUploadStatus::Superseded->value);

        // Jumlah file per bulan per jenis laporan, untuk pemilih bulan di PMS Report.
        $months = (clone $uploads)->get(['report_type', 'report_date', 'period_start'])
            ->groupBy(fn (ReportUpload $upload): string => ($upload->report_date ?? $upload->period_start)->format('Y-m'))
            ->map(fn (Collection $group): array => $group->countBy(fn (ReportUpload $upload): string => $upload->report_type->value)->all())
            ->sortKeys();
        $shownMonth = $month ?? $months->keys()->last();
        $start = Carbon::parse($shownMonth !== null ? "{$shownMonth}-01" : $today)->startOfMonth();
        $from = $start->toDateString();
        $to = $start->copy()->endOfMonth()->toDateString();

        $inMonth = (clone $uploads)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $daily) => $daily->whereDate('report_date', '>=', $from)->whereDate('report_date', '<=', $to))
                ->orWhere(fn (Builder $periodic) => $periodic->whereDate('period_start', '<=', $to)->whereDate('period_end', '>=', $from)))
            ->get(['report_type', 'report_date', 'period_start', 'period_end', 'status']);

        $days = array_map(fn (int $day): string => $start->copy()->day($day)->toDateString(), range(1, $start->daysInMonth));
        $departmentNames = $this->departmentNames($locale);
        $rows = [];

        foreach ($user->allowedPowerProReportTypes() as $type) {
            $own = $inMonth->where('report_type', $type);
            $row = [
                'report_type' => $type->value,
                'report_label' => $type->label($locale),
                'department_name' => $departmentNames[$type->departmentCode()] ?? $type->departmentCode(),
                'periodic' => $type->isPeriodic(),
                'cells' => [],
                'period_state' => null,
                'period_label' => null,
            ];

            if ($type->isPeriodic()) {
                $row['period_state'] = $this->uploadState($own, $to < $today);
                if ($own->isNotEmpty()) {
                    $row['period_label'] = $own->min('period_start')->translatedFormat('d M').' – '.$own->max('period_end')->translatedFormat('d M');
                }
                $row['missing_count'] = $row['period_state'] === 'missing' ? 1 : 0;
            } else {
                foreach ($days as $day) {
                    $row['cells'][$day] = $this->uploadState(
                        $own->filter(fn (ReportUpload $upload): bool => $upload->report_date?->toDateString() === $day),
                        $day < $today
                    );
                }
                $row['missing_count'] = count(array_keys($row['cells'], 'missing', true));
            }

            $rows[] = $row;
        }

        return [
            'month' => $start->format('Y-m'),
            'months' => $months->all(),
            'month_label' => $start->copy()->locale($locale)->translatedFormat('F Y'),
            'previous' => $start->copy()->subMonth()->format('Y-m'),
            'next' => $start->copy()->addMonth()->format('Y-m'),
            'days' => $days,
            'rows' => $rows,
        ];
    }

    /**
     * Katalog laporan di halaman utama PMS Report: satu baris per jenis laporan, dengan data terakhir dan
     * kelengkapan bulan yang sama dengan $completeness. Memakai satu query berapa pun jumlah jenis laporan.
     *
     * @param  array{rows: list<array<string, mixed>>}  $completeness
     * @return list<array<string, mixed>>
     */
    public function library(User $user, array $completeness, string $locale = 'id'): array
    {
        $published = ReportUpload::visibleTo($user)
            ->approved()
            ->selectRaw('report_type, COUNT(*) as total, MAX(report_date) as last_date, MAX(period_end) as last_period')
            ->groupBy('report_type')
            ->toBase()
            ->get()
            ->keyBy('report_type');

        return array_map(function (array $row) use ($published, $locale): array {
            $type = PowerProReportType::from($row['report_type']);
            $stat = $published->get($type->value);
            $last = $stat?->last_date ?? $stat?->last_period;
            $cells = array_count_values($row['cells']);
            $due = count($row['cells']) - ($cells['upcoming'] ?? 0);

            return [
                'report_type' => $type->value,
                'label' => $row['report_label'],
                'description' => $type->description($locale),
                'category' => $type->category(),
                'category_label' => $type->categoryLabel($locale),
                'icon' => $type->icon(),
                'periodic' => $row['periodic'],
                'published_count' => (int) ($stat->total ?? 0),
                'last_label' => $last ? Carbon::parse($last)->locale($locale)->translatedFormat($type->isPeriodic() ? 'F Y' : 'd M Y') : null,
                'period_state' => $row['period_state'],
                'published_days' => $cells['published'] ?? 0,
                'due_days' => $due,
                'missing_count' => $row['missing_count'],
                'needs_upload' => $row['missing_count'] > 0 || ($cells['revision'] ?? 0) > 0 || $row['period_state'] === 'revision',
            ];
        }, $completeness['rows']);
    }

    /**
     * @param  Collection<int, ReportUpload>  $uploads
     */
    private function uploadState(Collection $uploads, bool $due): string
    {
        foreach ([
            'published' => ReportUploadStatus::Approved,
            'waiting' => ReportUploadStatus::WaitingApproval,
            'revision' => ReportUploadStatus::RevisionNeeded,
        ] as $state => $status) {
            if ($uploads->contains('status', $status)) {
                return $state;
            }
        }

        return $due ? 'missing' : 'upcoming';
    }

    /**
     * @return array<string, string>
     */
    private function departmentNames(string $locale): array
    {
        return Department::query()
            ->get()
            ->mapWithKeys(fn (Department $department): array => [$department->code => $department->localizedName($locale)])
            ->all();
    }

    /**
     * Deret waktu satu metrik, urut tanggal. Untuk Receiving Report, `today_val` = nilai harian,
     * `mtd_val`/`ytd_val` = akumulasi berjalan per bulan/tahun.
     *
     * @return list<array{date: string, value: float}>
     */
    public function series(PowerProReportType $type, string $metricKey, string $measure, string $from, string $to): array
    {
        if (! in_array($measure, self::MEASURES, true)) {
            throw new InvalidArgumentException("Ukuran {$measure} tidak dikenal.");
        }

        if ($type === PowerProReportType::Receiving) {
            return $this->receivingSeries($metricKey, $measure, $from, $to);
        }

        if (in_array($type, [PowerProReportType::Forecast, PowerProReportType::MarketSegment, PowerProReportType::FnbSales, PowerProReportType::PnlCombine], true)) {
            $rows = $this->reportRows($type, [$metricKey], $from, $to)[$metricKey] ?? [];
            $series = [];
            foreach ($rows as $date => $cols) {
                $val = $cols[$measure] ?? null;
                if ($val !== null) {
                    $series[] = ['date' => $date, 'value' => (float) $val];
                }
            }

            return $series;
        }

        return PowerProDailyMetric::approved()
            ->ofType($type)
            ->where('metric_key', $metricKey)
            ->forDateRange($from, $to)
            ->whereNotNull($measure)
            ->orderBy('report_date')
            ->toBase()
            ->get(['report_date', $measure])
            ->map(fn (object $row): array => ['date' => substr((string) $row->report_date, 0, 10), 'value' => (float) $row->{$measure}])
            ->all();
    }

    /**
     * Metrik satu jenis laporan dari Master Metrik (urut seperti di file).
     *
     * @return list<array{key: string, label: string, section: string, unit: string, featured: bool}>
     */
    private function metricsFor(PowerProReportType $type, string $locale): array
    {
        $staticMap = match ($type) {
            PowerProReportType::Receiving => ['Receiving', self::RECEIVING_METRICS],
            PowerProReportType::Forecast => ['Forecast', self::FORECAST_METRICS],
            PowerProReportType::MarketSegment => ['Market Segment', self::MARKET_SEGMENT_METRICS],
            PowerProReportType::FnbSales => ['F&B Sales', self::FNB_SALES_METRICS],
            PowerProReportType::PnlCombine => ['P&L Combine', self::PNL_METRICS],
            default => null,
        };

        if ($staticMap !== null) {
            [$section, $definitions] = $staticMap;

            return array_map(
                fn (string $key): array => [
                    'key' => $key,
                    'label' => $definitions[$key][$locale === 'en' ? 'en' : 'id'],
                    'section' => $section,
                    'unit' => $type->metricUnit($key, ''),
                    'featured' => in_array($key, $type->featuredMetrics(), true),
                ],
                array_keys($definitions)
            );
        }

        return ReportMetric::query()
            ->where('report_type', $type->value)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (ReportMetric $metric): array => [
                'key' => $metric->metric_key,
                'label' => $metric->label,
                'section' => $metric->section,
                'unit' => $metric->unit,
                'featured' => $metric->is_featured,
            ])
            ->all();
    }

    /**
     * Jelajah Data: baris laporan per tanggal persis seperti di file, tanpa total, rata-rata, atau selisih
     * hitungan aplikasi. Receiving Report hanya punya subtotal per dokumen, jadi `today_val`-nya jumlah baris
     * item pada tanggal itu dan kolom lain kosong.
     *
     * @param  list<array{type: PowerProReportType, key: string}>  $metrics
     * @return array{series: list<array{id: string, label: string, report_type: string, report_label: string, section: string, unit: string, rows: array<string, array<string, ?float>>}>}
     */
    public function explore(array $metrics, string $from, string $to, string $locale = 'id'): array
    {
        // Label dan nilai diambil sekali per jenis laporan, bukan per metrik.
        $catalog = $rows = $momRows = $yoyRows = [];
        $momFrom = Carbon::parse($from)->subMonthNoOverflow()->toDateString();
        $momTo = Carbon::parse($to)->subMonthNoOverflow()->toDateString();
        $yoyFrom = Carbon::parse($from)->subYearNoOverflow()->toDateString();
        $yoyTo = Carbon::parse($to)->subYearNoOverflow()->toDateString();

        foreach (collect($metrics)->groupBy(fn (array $metric): string => $metric['type']->value) as $typeValue => $typeMetrics) {
            $type = PowerProReportType::from($typeValue);
            $keys = $typeMetrics->pluck('key')->all();
            $catalog[$typeValue] = collect($this->metricsFor($type, $locale))->keyBy('key');
            $rows[$typeValue] = $this->reportRows($type, $keys, $from, $to);
            $momRows[$typeValue] = $this->reportRows($type, $keys, $momFrom, $momTo);
            $yoyRows[$typeValue] = $this->reportRows($type, $keys, $yoyFrom, $yoyTo);
        }

        return ['series' => array_map(function (array $metric) use ($catalog, $rows, $momRows, $yoyRows, $locale): array {
            ['type' => $type, 'key' => $key] = $metric;
            $meta = $catalog[$type->value]->get($key);

            return [
                'id' => "{$type->value}:{$key}",
                'label' => $meta['label'] ?? $key,
                'report_type' => $type->value,
                'report_label' => $type->label($locale),
                'section' => $meta['section'] ?? '',
                'unit' => $meta['unit'] ?? $type->metricUnit($key, ''),
                'rows' => $rows[$type->value][$key] ?? [],
                'mom_rows' => $momRows[$type->value][$key] ?? [],
                'yoy_rows' => $yoyRows[$type->value][$key] ?? [],
            ];
        }, $metrics)];
    }

    /**
     * Kartu angka yang dipasang IT Admin di Executive Dashboard: baris tanggal terbit terakhir tiap laporan,
     * persis seperti di file, ditambah nilai harian 14 hari untuk grafiknya.
     *
     * @param  list<string>  $ids  "JENIS:kunci_metrik"
     * @return list<array{id: string, label: string, report_type: string, report_label: string, section: string, unit: string, date: ?string, values: array<string, ?float>, trend: list<array{date: string, value: float}>}>
     */
    public function executiveFigures(array $ids, string $locale = 'id', ?string $asOfDate = null): array
    {
        $figures = [];

        foreach (collect($ids)->map(fn (string $id): array => explode(':', $id, 2))->groupBy(0) as $typeValue => $pairs) {
            $type = PowerProReportType::from($typeValue);
            $latest = match ($type) {
                PowerProReportType::Receiving => PowerProReceivingLine::approved()
                    ->when($asOfDate !== null, fn (Builder $q) => $q->whereDate('document_date', '<=', $asOfDate))
                    ->max('document_date'),
                PowerProReportType::Forecast => PowerProForecastRow::approved()
                    ->where('is_total', false)
                    ->when($asOfDate !== null, fn (Builder $q) => $q->whereDate('forecast_date', '<=', $asOfDate))
                    ->max('forecast_date'),
                PowerProReportType::MarketSegment, PowerProReportType::PnlCombine => ReportUpload::approved()
                    ->ofType($type)
                    ->when($asOfDate !== null, fn (Builder $q) => $q->whereDate('period_start', '<=', $asOfDate))
                    ->max('period_start'),
                PowerProReportType::FnbSales => PowerProFnbSalesRow::approved()
                    ->when($asOfDate !== null, fn (Builder $q) => $q->whereDate('report_date', '<=', $asOfDate))
                    ->max('report_date'),
                default => PowerProDailyMetric::approved()
                    ->ofType($type)
                    ->when($asOfDate !== null, fn (Builder $q) => $q->whereDate('report_date', '<=', $asOfDate))
                    ->max('report_date'),
            };
            $date = Carbon::parse($latest ?? now());
            $metrics = $pairs->map(fn (array $pair): array => ['type' => $type, 'key' => $pair[1]])->all();

            foreach ($this->explore($metrics, $date->copy()->subDays(13)->toDateString(), $date->toDateString(), $locale)['series'] as $series) {
                $rows = $series['rows'];
                unset($series['rows']);
                $figures[] = $series + [
                    'date' => $latest === null ? null : $date->toDateString(),
                    'values' => $rows[$date->toDateString()] ?? [],
                    'trend' => collect($rows)
                        ->map(fn (array $row, string $day): array => ['date' => $day, 'value' => $row['today_val']])
                        ->whereNotNull('value')
                        ->values()
                        ->all(),
                ];
            }
        }

        return $figures;
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, array<string, array<string, ?float>>> [metric_key => [tanggal => [kolom => nilai]]]
     */
    private function reportRows(PowerProReportType $type, array $keys, string $from, string $to): array
    {
        $rows = [];

        if ($type === PowerProReportType::Receiving) {
            foreach ($keys as $key) {
                foreach ($this->receivingSeries($key, 'today_val', $from, $to) as $point) {
                    // Penjumlahan float bisa menyisakan ekor (…,58000001): bulatkan ke sen.
                    $rows[$key][$point['date']] = ['today_val' => round($point['value'], 2)] + array_fill_keys(self::FILE_COLUMNS, null);
                }
            }

            return $rows;
        }

        if ($type === PowerProReportType::Forecast) {
            $allowed = array_intersect($keys, array_keys(self::FORECAST_METRICS));
            if ($allowed === []) {
                return [];
            }

            $records = PowerProForecastRow::approved()
                ->forDateRange($from, $to)
                ->orderBy('forecast_date')
                ->get(['forecast_date', ...$allowed]);

            foreach ($records as $record) {
                $day = $record->forecast_date?->toDateString();
                if ($day === null) {
                    continue;
                }
                foreach ($allowed as $key) {
                    $rows[$key][$day] = ['today_val' => round((float) $record->{$key}, 2)] + array_fill_keys(self::FILE_COLUMNS, null);
                }
            }

            return $rows;
        }

        if ($type === PowerProReportType::MarketSegment) {
            $uploads = ReportUpload::approved()
                ->ofType($type)
                ->whereDate('period_start', '>=', $from)
                ->whereDate('period_start', '<=', $to)
                ->orderBy('period_start')
                ->get(['id', 'period_start', 'parsed_summary']);

            foreach ($uploads as $upload) {
                $day = $upload->period_start?->toDateString();
                if ($day === null) {
                    continue;
                }
                $summary = $upload->parsed_summary ?? [];
                foreach ($keys as $key) {
                    if (isset($summary[$key])) {
                        $val = round((float) $summary[$key], 2);
                        $rows[$key][$day] = ['today_val' => $val, 'mtd_val' => $val] + array_fill_keys(self::FILE_COLUMNS, null);
                    }
                }
            }

            return $rows;
        }

        if ($type === PowerProReportType::FnbSales) {
            $allowed = array_intersect($keys, array_keys(self::FNB_SALES_METRICS));
            if ($allowed === []) {
                return [];
            }

            $records = PowerProFnbSalesRow::approved()
                ->where('row_type', 'grand_total')
                ->forDateRange($from, $to)
                ->orderBy('report_date')
                ->get(['report_date', 'period_scope', ...$allowed]);

            foreach ($records as $record) {
                $day = $record->report_date?->toDateString();
                if ($day === null) {
                    continue;
                }
                $col = match ($record->period_scope) {
                    'mtd' => 'mtd_val',
                    'ytd' => 'ytd_val',
                    default => 'today_val',
                };
                foreach ($allowed as $key) {
                    $rows[$key][$day] ??= array_fill_keys(self::FILE_COLUMNS, null);
                    $rows[$key][$day][$col] = round((float) $record->{$key}, 2);
                }
            }

            return $rows;
        }

        if ($type === PowerProReportType::PnlCombine) {
            $uploads = ReportUpload::approved()
                ->ofType($type)
                ->whereDate('period_start', '>=', $from)
                ->whereDate('period_start', '<=', $to)
                ->orderBy('period_start')
                ->get(['id', 'period_start']);

            if ($uploads->isEmpty()) {
                return [];
            }

            $datesById = $uploads->mapWithKeys(fn (ReportUpload $u): array => [$u->id => $u->period_start?->toDateString()]);
            $pnlRecords = PowerProPnlRow::query()
                ->whereIn('report_upload_id', $uploads->pluck('id'))
                ->whereIn('metric_key', $keys)
                ->get(['report_upload_id', 'metric_key', 'mtd_actual', 'mtd_budget', 'mtd_variance_pct', 'ytd_actual', 'ytd_budget', 'ytd_variance_pct']);

            foreach ($pnlRecords as $record) {
                $day = $datesById->get($record->report_upload_id);
                if (! is_string($day)) {
                    continue;
                }
                $rows[$record->metric_key][$day] = [
                    'today_val' => $record->mtd_actual === null ? null : (float) $record->mtd_actual,
                    'mtd_val' => $record->mtd_actual === null ? null : (float) $record->mtd_actual,
                    'mtd_budget' => $record->mtd_budget === null ? null : (float) $record->mtd_budget,
                    'mtd_var_pct' => $record->mtd_variance_pct === null ? null : (float) $record->mtd_variance_pct,
                    'ytd_val' => $record->ytd_actual === null ? null : (float) $record->ytd_actual,
                    'ytd_budget' => $record->ytd_budget === null ? null : (float) $record->ytd_budget,
                    'ytd_var_pct' => $record->ytd_variance_pct === null ? null : (float) $record->ytd_variance_pct,
                ];
            }

            return $rows;
        }

        $records = PowerProDailyMetric::approved()
            ->ofType($type)
            ->whereIn('metric_key', $keys)
            ->forDateRange($from, $to)
            ->orderBy('report_date')
            ->toBase()
            ->get(['metric_key', 'report_date', ...self::FILE_COLUMNS]);

        foreach ($records as $record) {
            $values = [];
            foreach (self::FILE_COLUMNS as $column) {
                $values[$column] = $record->{$column} === null ? null : (float) $record->{$column};
            }
            $rows[$record->metric_key][substr((string) $record->report_date, 0, 10)] = $values;
        }

        return $rows;
    }

    /**
     * @return list<array{date: string, value: float}>
     */
    private function receivingSeries(string $metricKey, string $measure, string $from, string $to): array
    {
        $aggregate = match ($metricKey) {
            'total_amount' => 'SUM(amount)',
            'document_count' => 'COUNT(DISTINCT document_serial)',
            'item_count' => 'COUNT(*)',
            default => throw new InvalidArgumentException("Metrik {$metricKey} tidak dikenal untuk Receiving Report."),
        };

        $accumulateFrom = match ($measure) {
            'mtd_val' => Carbon::parse($from)->startOfMonth()->toDateString(),
            'ytd_val' => Carbon::parse($from)->startOfYear()->toDateString(),
            default => $from,
        };

        $daily = PowerProReceivingLine::approved()
            ->forDateRange($accumulateFrom, $to)
            ->selectRaw("document_date, {$aggregate} as value")
            ->groupBy('document_date')
            ->orderBy('document_date')
            ->get()
            ->map(fn (PowerProReceivingLine $row): array => [
                'date' => Carbon::parse($row->getRawOriginal('document_date'))->toDateString(),
                'value' => (float) $row->getAttribute('value'),
            ])
            ->all();

        if ($measure === 'today_val') {
            return $daily;
        }

        // Akumulasi berjalan, direset per bulan (MTD) atau per tahun (YTD).
        $bucketLength = $measure === 'mtd_val' ? 7 : 4;
        $running = 0.0;
        $bucket = null;

        foreach ($daily as &$point) {
            $currentBucket = substr($point['date'], 0, $bucketLength);
            if ($currentBucket !== $bucket) {
                $running = 0.0;
                $bucket = $currentBucket;
            }
            $running += $point['value'];
            $point['value'] = round($running, 2);
        }
        unset($point);

        return array_values(array_filter($daily, fn (array $point): bool => $point['date'] >= $from));
    }
}
