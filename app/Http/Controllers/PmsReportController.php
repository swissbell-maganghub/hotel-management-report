<?php

namespace App\Http\Controllers;

use App\Enums\PowerProReportType;
use App\Models\PowerProDailyMetric;
use App\Models\PowerProFnbSalesRow;
use App\Models\PowerProForecastRow;
use App\Models\PowerProMarketSegment;
use App\Models\PowerProPnlRow;
use App\Models\PowerProReceivingLine;
use App\Models\ReportUpload;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Halaman baca satu laporan PMS (pengganti modal detail): filter, paginasi, cetak, dan unduh Excel.
 */
class PmsReportController extends Controller
{
    private const DOCUMENTS_PER_PAGE = 25;

    public function show(Request $request, ReportUpload $upload): View
    {
        Gate::authorize('view', $upload);

        $data = $this->data($request, $upload);

        // Cetak, dan pembaca tanpa menu PMS Report (GM dari Executive Dashboard), memakai halaman tersendiri.
        if ($data['print'] || ! $request->user()->canAccessDataHub()) {
            return view('pms-report.show', $data);
        }

        // Selain itu laporan tampil di layout utama, supaya sidebar dan sub menu PMS Report tetap ada.
        return app()->call([app(WorkspaceController::class), 'index'])
            ->with(['pmsReport' => $data]);
    }

    /**
     * Isi halaman satu laporan; dipakai halaman laporan dan tab Data di PMS Report.
     *
     * @return array<string, mixed>
     */
    public function data(Request $request, ReportUpload $upload): array
    {
        $upload->load(['uploader:id,name', 'reviewer:id,name']);
        $filters = $this->filters($request);
        $print = $request->boolean('print');

        $locale = session('locale', $request->user()->locale ?: 'id');

        return [
            'upload' => $upload,
            'locale' => $locale,
            'filters' => $filters,
            'print' => $print,
            'slot' => $this->slotLabel($upload, $locale, $filters['date']),
            'periodNav' => $this->periodNavigation($request->user(), $upload, $locale),
            'validation' => $upload->parsed_summary['validation'] ?? null,
            'breakdown' => $this->breakdown($upload, $locale, $filters),
            'budgetRows' => $this->budgetComparison($request->user(), $upload, $locale),
            'trend' => $this->trendSeries($request->user(), $upload, $locale),
            'dailyReceiving' => $this->dailyReceiving($upload),
            ...(match ($upload->report_type->layout()) {
                'receiving' => $this->receivingData($upload, $filters, $print),
                'forecast' => $this->forecastData($upload, $filters),
                'market_segment' => $this->marketSegmentData($upload, $filters),
                'fnb_sales' => $this->fnbSalesData($upload, $filters),
                'pnl_combine' => $this->pnlCombineData($upload, $filters),
                default => $this->metricData($upload, $filters),
            }),
        ];
    }

    /**
     * Navigasi langsung ke hari/bulan sebelumnya & berikutnya untuk jenis laporan yang sama,
     * sehingga GM tidak perlu kembali ke halaman lain hanya untuk berpindah periode.
     *
     * @return array{prev: ?array{id: int, label: string, url: string}, next: ?array{id: int, label: string, url: string}, items: list<array{id: int, label: string, group: string, url: string, current: bool}>}
     */
    private function periodNavigation(User $user, ReportUpload $upload, string $locale): array
    {
        $type = $upload->report_type;
        $periodic = $type->isPeriodic();
        $orderCol = $periodic ? 'period_start' : 'report_date';

        $siblings = ReportUpload::visibleTo($user)
            ->approved()
            ->ofType($type)
            ->orderBy($orderCol)
            ->orderBy('id')
            ->get(['id', 'report_type', 'report_date', 'period_start', 'period_end']);

        if (! $siblings->contains('id', $upload->id)) {
            $siblings->push($upload);
            $siblings = $siblings->sortBy(fn (ReportUpload $u): string => ($u->report_date ?? $u->period_start)?->toDateString() ?? '')->values();
        }

        $formatItem = static function (ReportUpload $u) use ($periodic, $locale, $upload): array {
            $dt = $u->report_date ?? $u->period_start;

            return [
                'id' => $u->id,
                'label' => $periodic
                    ? ($dt?->locale($locale)->translatedFormat('F Y') ?? '-')
                    : ($dt?->locale($locale)->translatedFormat('d M Y') ?? '-'),
                'short' => $periodic
                    ? ($dt?->locale($locale)->translatedFormat('M Y') ?? '-')
                    : ($dt?->locale($locale)->translatedFormat('d M') ?? '-'),
                'group' => $dt?->locale($locale)->translatedFormat($periodic ? 'Y' : 'F Y') ?? '',
                'url' => route('pms-report.show', $u),
                'current' => $u->id === $upload->id,
            ];
        };

        $idx = $siblings->search(fn (ReportUpload $u): bool => $u->id === $upload->id);
        $prev = ($idx !== false && $idx > 0) ? $formatItem($siblings->get($idx - 1)) : null;
        $next = ($idx !== false && $idx < $siblings->count() - 1) ? $formatItem($siblings->get($idx + 1)) : null;

        return [
            'prev' => $prev,
            'next' => $next,
            'items' => $siblings->reverse()->values()->map($formatItem)->all(),
        ];
    }

    /**
     * Tanggal laporan; Receiving yang disaring satu hari memakai hari itu.
     */
    private function slotLabel(ReportUpload $upload, string $locale, string $day): string
    {
        if ($upload->report_type === PowerProReportType::Receiving && $day !== '') {
            return Carbon::parse($day)->locale($locale)->translatedFormat('l, d F Y');
        }

        return $upload->report_date
            ? $upload->report_date->locale($locale)->translatedFormat('l, d F Y')
            : $upload->period_start->locale($locale)->translatedFormat('d M').' – '.$upload->period_end->locale($locale)->translatedFormat('d M Y');
    }

    public function excel(Request $request, ReportUpload $upload): StreamedResponse
    {
        Gate::authorize('view', $upload);

        $filters = $this->filters($request);
        $rows = match ($upload->report_type->layout()) {
            'receiving' => $this->receivingSheet($upload, $filters),
            'forecast' => $this->forecastSheet($upload, $filters),
            'market_segment' => $this->marketSegmentSheet($upload, $filters),
            'fnb_sales' => $this->fnbSalesSheet($upload, $filters),
            'pnl_combine' => $this->pnlCombineSheet($upload, $filters),
            default => $this->metricSheet($upload, $filters),
        };

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        foreach ($rows as $rowIndex => $row) {
            foreach (array_values($row) as $columnIndex => $value) {
                $cell = [$columnIndex + 1, $rowIndex + 1];
                // Teks ditulis eksplisit supaya isi file yang diawali "=" tidak menjadi formula.
                if (is_string($value)) {
                    $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue($cell, $value);
                }
            }
        }
        $sheet->getStyle('1:1')->getFont()->setBold(true);

        $filename = sprintf(
            '%s-%s-v%d.xlsx',
            Str::slug($upload->report_type->label()),
            $upload->report_date?->toDateString() ?? $upload->period_start->format('Y-m'),
            $upload->version
        );

        return response()->streamDownload(
            fn () => (new Xlsx($spreadsheet))->save('php://output'),
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    public function pdf(Request $request, ReportUpload $upload): Response
    {
        Gate::authorize('view', $upload);

        $data = $this->data($request, $upload);
        $data['generatedBy'] = $request->user();

        $filename = sprintf(
            '%s-%s-v%d.pdf',
            Str::slug($upload->report_type->label()),
            $upload->report_date?->toDateString() ?? $upload->period_start->format('Y-m'),
            $upload->version
        );

        return Pdf::loadView('exports.pms-report-pdf', $data)
            ->setPaper('a4', 'landscape')
            ->download($filename);
    }

    /**
     * Komposisi singkat satu laporan untuk panel di atas tabel.
     *
     * @param  array{q: string, supplier: string, date: string, hide_zero: bool, group: string, scope: string}  $filters
     * @return array{title: string, items: list<array{label: string, value: float, share: float, money: bool, url: ?string}>}|null
     */
    private function breakdown(ReportUpload $upload, string $locale, array $filters): ?array
    {
        $isEn = $locale === 'en';
        $date = $filters['date'];
        $item = fn (string $label, float $value, float $total, bool $money = true, ?string $url = null): array => [
            'label' => $label,
            'value' => $value,
            'share' => $total > 0 ? max(0, min(100, $value / $total * 100)) : 0.0,
            'money' => $money,
            'url' => $url,
        ];

        if ($upload->report_type === PowerProReportType::Receiving) {
            $lines = PowerProReceivingLine::query()
                ->where('report_upload_id', $upload->id)
                ->when($date !== '', fn (Builder $query) => $query->whereDate('document_date', $date));
            $total = (float) (clone $lines)->sum('amount');

            return [
                'title' => $isEn ? 'Top 5 suppliers' : '5 supplier terbesar',
                'items' => $lines
                    ->select('supplier_name', DB::raw('SUM(amount) as total'))
                    ->groupBy('supplier_name')
                    ->orderByDesc('total')
                    ->limit(5)
                    ->get()
                    ->map(fn (PowerProReceivingLine $row): array => $item(
                        $row->supplier_name,
                        (float) $row->getAttribute('total'),
                        $total,
                        url: route('pms-report.show', ['upload' => $upload, 'supplier' => $row->supplier_name] + array_filter(['date' => $date])),
                    ))
                    ->all(),
            ];
        }

        if ($upload->report_type === PowerProReportType::Forecast) {
            $totalRow = $upload->forecastRows()->where('is_total', true)->first();
            if ($totalRow === null) {
                return null;
            }
            $totalRoom = (float) $totalRow->total_room;

            return [
                'title' => $isEn ? 'Period room mix' : 'Komposisi kamar periode',
                'items' => [
                    $item($isEn ? 'Room Sold' : 'Terjual', (float) $totalRow->room_sold, $totalRoom, money: false),
                    $item($isEn ? 'Saleable / Vacant' : 'Tersedia / Kosong', (float) $totalRow->saleable_room, $totalRoom, money: false),
                    $item('Comp & House Use', (float) ($totalRow->comp_room + $totalRow->hu_room), $totalRoom, money: false),
                    $item('OOO & Out of Inv', (float) ($totalRow->ooo_room + $totalRow->oinv_room), $totalRoom, money: false),
                ],
            ];
        }

        if ($upload->report_type === PowerProReportType::MarketSegment) {
            $groups = PowerProMarketSegment::query()
                ->where('report_upload_id', $upload->id)
                ->selectRaw("COALESCE(NULLIF(group_name, ''), 'Other') as grp, SUM(mtd_room_revenue) as total")
                ->groupBy('grp')
                ->orderByDesc('total')
                ->limit(5)
                ->get();
            $grandTotal = (float) PowerProMarketSegment::query()
                ->where('report_upload_id', $upload->id)
                ->sum('mtd_room_revenue');

            return [
                'title' => $isEn ? 'Top 5 segment groups (MTD)' : '5 grup segmen terbesar (MTD)',
                'items' => $groups->map(fn (PowerProMarketSegment $row): array => $item(
                    (string) $row->getAttribute('grp'),
                    (float) $row->getAttribute('total'),
                    $grandTotal,
                    url: route('pms-report.show', ['upload' => $upload, 'group' => (string) $row->getAttribute('grp')]),
                ))->all(),
            ];
        }

        if ($upload->report_type === PowerProReportType::FnbSales) {
            $scope = in_array($filters['scope'], ['today', 'mtd', 'ytd'], true) ? $filters['scope'] : 'today';
            $outlets = PowerProFnbSalesRow::query()
                ->where('report_upload_id', $upload->id)
                ->where('period_scope', $scope)
                ->where('row_type', 'subtotal')
                ->where('gross_sales', '>', 0)
                ->orderByDesc('gross_sales')
                ->limit(5)
                ->get();
            $total = (float) PowerProFnbSalesRow::query()
                ->where('report_upload_id', $upload->id)
                ->where('period_scope', $scope)
                ->where('row_type', 'grand_total')
                ->value('gross_sales');

            return [
                'title' => ($isEn ? 'Top 5 outlets' : '5 outlet terbesar').' ('.strtoupper($scope).')',
                'items' => $outlets->map(fn (PowerProFnbSalesRow $row): array => $item(
                    $row->outlet_name,
                    (float) $row->gross_sales,
                    $total,
                    url: route('pms-report.show', ['upload' => $upload, 'scope' => $scope, 'q' => $row->outlet_name]),
                ))->all(),
            ];
        }

        if ($upload->report_type === PowerProReportType::PnlCombine) {
            $scope = $filters['scope'] === 'ytd' ? 'ytd' : 'mtd';
            $col = $scope === 'ytd' ? 'ytd_actual' : 'mtd_actual';
            $revRows = $upload->pnlRows()->where('section', 'Revenue')->get();
            $total = (float) ($revRows->firstWhere('metric_key', 'net_revenue_with_service_charge')?->{$col} ?? 0);
            $parts = $revRows->where('row_type', 'detail')->values();

            return [
                'title' => ($isEn ? 'Revenue mix' : 'Komposisi pendapatan').' ('.strtoupper($scope).')',
                'items' => $parts->map(fn (PowerProPnlRow $row): array => $item(
                    $row->description,
                    (float) $row->{$col},
                    $total,
                ))->all(),
            ];
        }

        $today = $upload->dailyMetrics()->get()->pluck('today_val', 'metric_key')->map(fn ($value): float => (float) $value);

        if ($upload->report_type === PowerProReportType::Drr) {
            $total = $today->get('total_revenue', 0.0);
            $room = $today->get('total_room_revenue', 0.0);
            $food = $today->get('total_food_revenue', 0.0);
            $beverage = $today->get('total_beverage_revenue', 0.0);

            return [
                'title' => $isEn ? 'Today\'s revenue mix' : 'Komposisi pendapatan hari ini',
                'items' => [
                    $item('Room', $room, $total),
                    $item('Food', $food, $total),
                    $item('Beverage', $beverage, $total),
                    $item($isEn ? 'Others & service charge' : 'Lainnya & service charge', $total - $room - $food - $beverage, $total),
                ],
            ];
        }

        if ($upload->report_type !== PowerProReportType::Rs) {
            return null;
        }

        $available = $today->get('available_room', 0.0);

        return [
            'title' => $isEn ? 'Rooms today' : 'Kamar hari ini',
            'items' => [
                $item($isEn ? 'Sold' : 'Terjual', $today->get('room_sold', 0.0), $available, money: false),
                $item($isEn ? 'Vacant' : 'Kosong', $today->get('vacant_room', 0.0), $available, money: false),
                $item($isEn ? 'Complimentary' : 'Komplimen', $today->get('complimentary', 0.0), $available, money: false),
                $item('House use', $today->get('house_use', 0.0), $available, money: false),
            ],
        ];
    }

    /**
     * Bulan berjalan vs budget + perbandingan MoM (bulan lalu) dan YoY (tahun lalu) bila datanya tersedia.
     *
     * @return list<array{label: string, unit: string, actual: float, budget: ?float, variance: ?float, share: float, mom_actual: ?float, mom_pct: ?float, mom_label: ?string, yoy_actual: ?float, yoy_pct: ?float, yoy_label: ?string}>
     */
    private function budgetComparison(User $user, ReportUpload $upload, string $locale): array
    {
        $anchor = $upload->report_date ?? $upload->period_start;
        $momTarget = $anchor?->copy()->subMonthNoOverflow();
        $yoyTarget = $anchor?->copy()->subYearNoOverflow();

        $momUpload = $momTarget
            ? self::latestPublished($user, $upload->report_type, $upload->report_type->isPeriodic() ? $momTarget->format('Y-m') : $momTarget->toDateString())
            : null;
        $yoyUpload = $yoyTarget
            ? self::latestPublished($user, $upload->report_type, $upload->report_type->isPeriodic() ? $yoyTarget->format('Y-m') : $yoyTarget->toDateString())
            : null;

        $momLabel = $momUpload ? ($momUpload->report_date ?? $momUpload->period_start)?->locale($locale)->translatedFormat('M Y') : null;
        $yoyLabel = $yoyUpload ? ($yoyUpload->report_date ?? $yoyUpload->period_start)?->locale($locale)->translatedFormat('M Y') : null;

        $deltaPct = static fn (float $actual, ?float $prev): ?float => ($prev !== null && abs($prev) > 0.0001)
            ? round(($actual - $prev) / abs($prev) * 100, 1)
            : null;

        if ($upload->report_type === PowerProReportType::PnlCombine) {
            $pnlLines = [
                'net_revenue_with_service_charge' => ['Net Revenue (w/ SC)', 'money'],
                'total_departmental_income' => ['Departmental Income', 'money'],
                'gross_operating_profit' => ['Gross Operating Profit', 'money'],
                'owners_profit_loss' => ["Owner's Profit", 'money'],
            ];
            $keys = array_keys($pnlLines);
            $byKey = $upload->pnlRows()->whereIn('metric_key', $keys)->get()->keyBy('metric_key');
            $momByKey = $momUpload ? $momUpload->pnlRows()->whereIn('metric_key', $keys)->get()->keyBy('metric_key') : collect();
            $yoyByKey = $yoyUpload ? $yoyUpload->pnlRows()->whereIn('metric_key', $keys)->get()->keyBy('metric_key') : collect();

            $rows = [];
            foreach ($pnlLines as $key => [$label, $unit]) {
                $metric = $byKey->get($key);
                if ($metric === null) {
                    continue;
                }
                $actual = (float) $metric->mtd_actual;
                $budget = $metric->mtd_budget !== null && (float) $metric->mtd_budget > 0 ? (float) $metric->mtd_budget : null;
                $momVal = $momByKey->has($key) ? (float) $momByKey->get($key)->mtd_actual : null;
                $yoyVal = $yoyByKey->has($key)
                    ? (float) $yoyByKey->get($key)->mtd_actual
                    : ($metric->mtd_last_year !== null ? (float) $metric->mtd_last_year : null);

                $rows[] = [
                    'label' => $label,
                    'unit' => $unit,
                    'actual' => $actual,
                    'budget' => $budget,
                    'variance' => $metric->mtd_variance_pct !== null ? (float) $metric->mtd_variance_pct : null,
                    'share' => $budget ? max(0, min(100, $actual / $budget * 100)) : 0.0,
                    'mom_actual' => $momVal,
                    'mom_pct' => $deltaPct($actual, $momVal),
                    'mom_label' => $momLabel,
                    'yoy_actual' => $yoyVal,
                    'yoy_pct' => $deltaPct($actual, $yoyVal),
                    'yoy_label' => $yoyLabel ?? ($metric->mtd_last_year !== null ? ($locale === 'en' ? 'Last Year' : 'Tahun Lalu') : null),
                ];
            }

            return $rows;
        }

        $lines = match ($upload->report_type) {
            PowerProReportType::Drr => [
                'total_revenue' => ['Total Revenue', 'money'],
                'total_room_revenue' => ['Room', 'money'],
                'total_food_revenue' => ['Food', 'money'],
                'total_beverage_revenue' => ['Beverage', 'money'],
            ],
            PowerProReportType::Rs => [
                'occupancy_pct' => ['Occupancy', 'percent'],
                'room_sold' => ['Room Sold', 'count'],
                'adr' => ['ADR', 'money'],
                'revpar' => ['RevPAR', 'money'],
            ],
            default => [],
        };

        if ($lines === []) {
            return [];
        }

        $metrics = $upload->dailyMetrics()->get()->keyBy('metric_key');
        $momMetrics = $momUpload ? $momUpload->dailyMetrics()->get()->keyBy('metric_key') : collect();
        $yoyMetrics = $yoyUpload ? $yoyUpload->dailyMetrics()->get()->keyBy('metric_key') : collect();
        $rows = [];

        foreach ($lines as $key => [$label, $unit]) {
            $metric = $metrics->get($key);
            if ($metric === null) {
                continue;
            }
            $actual = (float) $metric->mtd_val;
            $budget = $metric->mtd_budget !== null && (float) $metric->mtd_budget > 0 ? (float) $metric->mtd_budget : null;
            $momVal = $momMetrics->has($key) ? (float) $momMetrics->get($key)->mtd_val : null;
            $yoyVal = $yoyMetrics->has($key) ? (float) $yoyMetrics->get($key)->mtd_val : null;

            if ($budget === null && $momVal === null && $yoyVal === null) {
                continue;
            }

            $rows[] = [
                'label' => $label,
                'unit' => $unit,
                'actual' => $actual,
                'budget' => $budget,
                'variance' => $budget !== null && $upload->report_type === PowerProReportType::Drr ? (float) $metric->mtd_var_pct : null,
                'share' => $budget ? max(0, min(100, $actual / $budget * 100)) : 0.0,
                'mom_actual' => $momVal,
                'mom_pct' => $deltaPct($actual, $momVal),
                'mom_label' => $momLabel,
                'yoy_actual' => $yoyVal,
                'yoy_pct' => $deltaPct($actual, $yoyVal),
                'yoy_label' => $yoyLabel,
            ];
        }

        return $rows;
    }

    /**
     * Seri tren 7 hari terakhir (DRR, RS, F&B Sales) atau harian (Forecast) untuk grafik interaktif PMS Report.
     *
     * @return array{title: string, subtitle: string, labels: list<string>, series: list<array{key: string, label: string, unit: string, values: list<?float>}>}|null
     */
    private function trendSeries(User $user, ReportUpload $upload, string $locale): ?array
    {
        $isEn = $locale === 'en';
        $type = $upload->report_type;

        if (in_array($type, [PowerProReportType::Drr, PowerProReportType::Rs], true) && $upload->report_date) {
            $endDate = $upload->report_date->toDateString();
            $startDate = $upload->report_date->copy()->subDays(6)->toDateString();

            $recentIds = ReportUpload::visibleTo($user)
                ->approved()
                ->ofType($type)
                ->whereDate('report_date', '>=', $startDate)
                ->whereDate('report_date', '<=', $endDate)
                ->orderBy('report_date')
                ->pluck('id', 'report_date');

            if (! $recentIds->has($endDate)) {
                $recentIds->put($endDate, $upload->id);
            }
            $recentIds = $recentIds->sortKeys();

            if ($recentIds->isEmpty()) {
                return null;
            }

            $defs = $type === PowerProReportType::Rs
                ? [
                    'total_room_revenue' => ['Room Revenue', 'money'],
                    'occupancy_pct' => ['Occupancy %', 'percent'],
                    'adr' => ['ADR', 'money'],
                    'revpar' => ['RevPAR', 'money'],
                ]
                : [
                    'total_revenue' => ['Total Revenue', 'money'],
                    'total_room_revenue' => ['Room Revenue', 'money'],
                    'total_fb_revenue' => ['F&B Revenue', 'money'],
                ];

            $rows = PowerProDailyMetric::query()
                ->whereIn('report_upload_id', $recentIds->values())
                ->whereIn('metric_key', array_keys($defs))
                ->get(['report_upload_id', 'metric_key', 'today_val'])
                ->groupBy('report_upload_id');

            $dates = $recentIds->keys()->values()->all();
            $labels = array_map(
                fn (string $d): string => Carbon::parse($d)->locale($locale)->translatedFormat('d M'),
                $dates,
            );

            $series = [];
            foreach ($defs as $key => [$label, $unit]) {
                $values = [];
                $hasAny = false;
                foreach ($dates as $d) {
                    $uid = $recentIds->get($d);
                    $rec = $rows->get($uid)?->firstWhere('metric_key', $key);
                    $val = $rec && $rec->today_val !== null ? round((float) $rec->today_val, 2) : null;
                    if ($val !== null) {
                        $hasAny = true;
                    }
                    $values[] = $val;
                }
                if ($hasAny) {
                    $series[] = ['key' => $key, 'label' => $label, 'unit' => $unit, 'values' => $values];
                }
            }

            if ($series === []) {
                return null;
            }

            return [
                'title' => $type === PowerProReportType::Rs
                    ? ($isEn ? '7-Day Room Division Trend' : 'Tren 7 Hari Room Division')
                    : ($isEn ? '7-Day Daily Revenue Trend' : 'Tren 7 Hari Pendapatan Harian'),
                'subtitle' => $isEn
                    ? 'Published daily figures up to '.$upload->report_date->locale($locale)->translatedFormat('d M Y')
                    : 'Angka harian terbit hingga '.$upload->report_date->locale($locale)->translatedFormat('d M Y'),
                'labels' => $labels,
                'series' => $series,
            ];
        }

        if ($type === PowerProReportType::Forecast) {
            $days = $upload->forecastRows()->where('is_total', false)->orderBy('forecast_date')->get();
            if ($days->isEmpty()) {
                return null;
            }

            return [
                'title' => $isEn ? 'Daily Forecast Trend' : 'Tren Proyeksi Harian',
                'subtitle' => $isEn ? 'Room revenue & occupancy forecast' : 'Proyeksi pendapatan kamar & okupansi',
                'labels' => $days->map(fn (PowerProForecastRow $r): string => $r->forecast_date?->locale($locale)->translatedFormat('d M') ?? '')->all(),
                'series' => [
                    ['key' => 'net_room_revenue', 'label' => 'Net Room Revenue', 'unit' => 'money', 'values' => $days->map(fn (PowerProForecastRow $r): float => round((float) $r->net_room_revenue, 2))->all()],
                    ['key' => 'occ_exc_pct', 'label' => 'Occupancy %', 'unit' => 'percent', 'values' => $days->map(fn (PowerProForecastRow $r): float => round((float) $r->occ_exc_pct, 2))->all()],
                ],
            ];
        }

        return null;
    }

    /**
     * Nilai penerimaan per tanggal untuk grafik Receiving Report: jumlah baris item, hanya tanggal yang ada datanya.
     * Tidak mengikuti filter, supaya grafiknya bisa dipakai berpindah tanggal.
     *
     * @return list<array{date: string, amount: float, share: float}>
     */
    private function dailyReceiving(ReportUpload $upload): array
    {
        if ($upload->report_type !== PowerProReportType::Receiving) {
            return [];
        }

        $days = PowerProReceivingLine::query()
            ->where('report_upload_id', $upload->id)
            ->select('document_date', DB::raw('SUM(amount) as total'))
            ->groupBy('document_date')
            ->orderBy('document_date')
            ->get();
        $peak = (float) $days->max(fn (PowerProReceivingLine $day): float => (float) $day->getAttribute('total'));

        return $days->map(fn (PowerProReceivingLine $day): array => [
            'date' => $day->document_date->toDateString(),
            'amount' => (float) $day->getAttribute('total'),
            'share' => $peak > 0 ? max(0, (float) $day->getAttribute('total') / $peak * 100) : 0.0,
        ])->all();
    }

    /**
     * Buka versi terbit terbaru satu jenis laporan; bila belum ada, arahkan ke halaman unggah.
     * `date` memilih tanggal laporan harian; pada laporan bulanan `date` dan `supplier` diteruskan sebagai filter,
     * dan `month` memilih file bulan itu.
     */
    public function latest(Request $request, PowerProReportType $reportType): RedirectResponse
    {
        $filters = $this->filters($request);
        $periodic = $reportType->isPeriodic();

        $month = (string) $request->query('month', '');
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? $month : '';

        $upload = self::latestPublished($request->user(), $reportType, $periodic ? $month : $filters['date']);

        if ($upload === null) {
            return redirect()->route('workspace.index', ['tab' => 'data_hub', 'report' => $reportType->value, 'view' => 'upload']);
        }

        $passedOn = $reportType === PowerProReportType::Receiving
            ? array_filter(Arr::only($filters, ['date', 'supplier']))
            : [];

        return redirect()->route('pms-report.show', ['upload' => $upload] + $passedOn);
    }

    /**
     * Versi terbit terbaru satu jenis laporan yang boleh dilihat pengguna ini.
     * `$when` membatasi ke satu tanggal (Y-m-d, laporan harian) atau satu bulan (Y-m).
     */
    public static function latestPublished(User $user, PowerProReportType $type, string $when = ''): ?ReportUpload
    {
        return ReportUpload::visibleTo($user)
            ->approved()
            ->ofType($type)
            ->when($when !== '', function (Builder $query) use ($type, $when): void {
                if (strlen($when) === 10) {
                    $query->whereDate('report_date', $when);

                    return;
                }

                $column = $type->isPeriodic() ? 'period_start' : 'report_date';
                $query->whereDate($column, '>=', "{$when}-01")
                    ->whereDate($column, '<=', Carbon::parse("{$when}-01")->endOfMonth()->toDateString());
            })
            ->orderByDesc($type->isPeriodic() ? 'period_end' : 'report_date')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @return array{q: string, supplier: string, date: string, hide_zero: bool, group: string, scope: string}
     */
    private function filters(Request $request): array
    {
        $date = (string) $request->query('date', '');
        $scope = strtolower(trim((string) $request->query('scope', '')));

        return [
            'q' => Str::limit(trim((string) $request->query('q', '')), 100, ''),
            'supplier' => (string) $request->query('supplier', ''),
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : '',
            'hide_zero' => $request->boolean('hide_zero'),
            'group' => Str::limit(trim((string) $request->query('group', '')), 100, ''),
            'scope' => in_array($scope, ['today', 'mtd', 'ytd'], true) ? $scope : '',
        ];
    }

    /**
     * @param  array{q: string, supplier: string, date: string, hide_zero: bool}  $filters
     */
    private function receivingQuery(ReportUpload $upload, array $filters): Builder
    {
        return PowerProReceivingLine::query()
            ->where('report_upload_id', $upload->id)
            ->when($filters['q'] !== '', fn (Builder $query) => $query->where(function (Builder $search) use ($filters): void {
                foreach (['document_number', 'supplier_name', 'part_number', 'item_name'] as $column) {
                    $search->orWhere($column, 'like', '%'.$filters['q'].'%');
                }
            }))
            ->when($filters['supplier'] !== '', fn (Builder $query) => $query->where('supplier_name', $filters['supplier']))
            ->when($filters['date'] !== '', fn (Builder $query) => $query->whereDate('document_date', $filters['date']));
    }

    /**
     * Dipaginasi per dokumen (serial Power Pro); satu bulan bisa ribuan baris item.
     *
     * @param  array{q: string, supplier: string, date: string, hide_zero: bool}  $filters
     * @return array<string, mixed>
     */
    private function receivingData(ReportUpload $upload, array $filters, bool $print): array
    {
        $query = $this->receivingQuery($upload, $filters);

        $page = $print ? null : (clone $query)
            ->select('document_serial', DB::raw('MIN(sort_order) as first_order'))
            ->groupBy('document_serial')
            ->orderBy('first_order')
            ->paginate(self::DOCUMENTS_PER_PAGE)
            ->withQueryString();

        $lines = (clone $query)
            ->when($page !== null, fn (Builder $q) => $q->whereIn('document_serial', $page->pluck('document_serial')))
            ->orderBy('sort_order')
            ->get();

        $all = PowerProReceivingLine::query()->where('report_upload_id', $upload->id);

        return [
            'documents' => $lines->groupBy('document_serial'),
            'page' => $page,
            'filteredTotals' => [
                'documents' => (clone $query)->distinct()->count('document_serial'),
                'lines' => (clone $query)->count(),
                'amount' => (float) (clone $query)->sum('amount'),
                'supplier_count' => (clone $query)->distinct()->count('supplier_name'),
            ],
            'suppliers' => (clone $all)->distinct()->orderBy('supplier_name')->pluck('supplier_name'),
            'dates' => (clone $all)->distinct()->orderBy('document_date')->pluck('document_date')
                ->map(fn ($date): string => substr((string) $date, 0, 10)),
        ];
    }

    /**
     * Baris laporan harian sesuai urutan file.
     *
     * @param  array{q: string, supplier: string, date: string, hide_zero: bool}  $filters
     * @return array{metrics: Collection<int, PowerProDailyMetric>}
     */
    private function metricData(ReportUpload $upload, array $filters): array
    {
        $needle = mb_strtolower($filters['q']);

        return [
            'metrics' => $upload->dailyMetrics()->get()
                ->filter(fn (PowerProDailyMetric $m): bool => $needle === '' || str_contains(mb_strtolower($m->metric_label.' '.$m->section), $needle))
                ->reject(fn (PowerProDailyMetric $m): bool => $filters['hide_zero']
                    && $m->row_type->value === 'detail'
                    && collect([$m->today_val, $m->mtd_val, $m->mtd_budget, $m->ytd_val, $m->ytd_budget])->every(fn ($v): bool => (float) $v === 0.0))
                ->values(),
        ];
    }

    /**
     * @param  array{q: string, supplier: string, date: string, hide_zero: bool}  $filters
     * @return list<list<mixed>>
     */
    private function receivingSheet(ReportUpload $upload, array $filters): array
    {
        $rows = [['Number', 'Date', 'Document', 'Supplier', 'Store', 'Cost Center', 'Part Number', 'Item', 'PO No', 'Qty', 'Unit', 'Price (Rp)', 'Amount (Rp)']];

        foreach ($this->receivingQuery($upload, $filters)->orderBy('sort_order')->get() as $line) {
            $rows[] = [
                $line->document_serial,
                $line->document_date->toDateString(),
                $line->document_number,
                $line->supplier_name,
                $line->store_code,
                $line->cost_center,
                $line->part_number,
                $line->item_name,
                $line->po_number,
                (float) $line->quantity,
                $line->unit_l ?? $line->unit_f,
                (float) $line->price,
                (float) $line->amount,
            ];
        }

        return $rows;
    }

    /**
     * @param  array{q: string, supplier: string, date: string, hide_zero: bool}  $filters
     * @return list<list<mixed>>
     */
    private function metricSheet(ReportUpload $upload, array $filters): array
    {
        $rows = [['Section', 'Description', 'Today', 'MTD', 'MTD Budget', 'MTD Variance', 'YTD', 'YTD Budget', 'YTD Variance']];
        $number = fn ($value): ?float => $value === null ? null : (float) $value;

        foreach ($this->metricData($upload, $filters)['metrics'] as $metric) {
            $rows[] = [
                $metric->section,
                $metric->metric_label,
                $number($metric->today_val),
                $number($metric->mtd_val),
                $number($metric->mtd_budget),
                $number($metric->mtd_var_pct),
                $number($metric->ytd_val),
                $number($metric->ytd_budget),
                $number($metric->ytd_var_pct),
            ];
        }

        return $rows;
    }

    /**
     * @param  array{q: string, supplier: string, date: string, hide_zero: bool, group: string, scope: string}  $filters
     * @return array<string, mixed>
     */
    private function forecastData(ReportUpload $upload, array $filters): array
    {
        $needle = mb_strtolower($filters['q']);
        $all = $upload->forecastRows()->get();
        $totalRow = $all->firstWhere('is_total', true);
        $daily = $all->where('is_total', false)
            ->filter(fn (PowerProForecastRow $row): bool => $needle === '' || str_contains($row->forecast_date?->toDateString() ?? '', $needle))
            ->values();

        return [
            'forecastRows' => $daily,
            'forecastTotal' => $totalRow,
        ];
    }

    /**
     * @param  array{q: string, supplier: string, date: string, hide_zero: bool, group: string, scope: string}  $filters
     * @return array<string, mixed>
     */
    private function marketSegmentData(ReportUpload $upload, array $filters): array
    {
        $needle = mb_strtolower($filters['q']);
        $all = $upload->marketSegments()->get();
        $groups = $all->pluck('group_name')->filter()->unique()->sort()->values();

        $segments = $all
            ->when($filters['group'] !== '', fn (Collection $col) => $col->filter(fn (PowerProMarketSegment $s): bool => ($s->group_name ?: 'Other') === $filters['group']))
            ->filter(fn (PowerProMarketSegment $s): bool => $needle === '' || str_contains(mb_strtolower($s->segment_code.' '.$s->segment_name.' '.$s->group_name), $needle))
            ->reject(fn (PowerProMarketSegment $s): bool => $filters['hide_zero'] && $s->mtd_room_nights === 0 && (float) $s->mtd_room_revenue === 0.0 && $s->ytd_room_nights === 0)
            ->values();

        return [
            'marketSegments' => $segments,
            'segmentGroups' => $groups,
        ];
    }

    /**
     * @param  array{q: string, supplier: string, date: string, hide_zero: bool, group: string, scope: string}  $filters
     * @return array<string, mixed>
     */
    private function fnbSalesData(ReportUpload $upload, array $filters): array
    {
        $scope = in_array($filters['scope'], ['today', 'mtd', 'ytd'], true) ? $filters['scope'] : 'today';
        $needle = mb_strtolower($filters['q']);

        $rows = $upload->fnbSalesRows()
            ->where('period_scope', $scope)
            ->get()
            ->filter(fn (PowerProFnbSalesRow $r): bool => $needle === '' || $r->row_type === 'grand_total' || str_contains(mb_strtolower($r->outlet_name.' '.$r->meal_period), $needle))
            ->reject(fn (PowerProFnbSalesRow $r): bool => $filters['hide_zero'] && $r->row_type === 'detail' && (float) $r->gross_sales === 0.0 && $r->covers === 0)
            ->values();

        return [
            'fnbRows' => $rows,
            'fnbScope' => $scope,
        ];
    }

    /**
     * @param  array{q: string, supplier: string, date: string, hide_zero: bool, group: string, scope: string}  $filters
     * @return array<string, mixed>
     */
    private function pnlCombineData(ReportUpload $upload, array $filters): array
    {
        $scope = $filters['scope'] === 'ytd' ? 'ytd' : 'mtd';
        $needle = mb_strtolower($filters['q']);

        $rows = $upload->pnlRows()
            ->get()
            ->filter(fn (PowerProPnlRow $r): bool => $needle === '' || str_contains(mb_strtolower($r->description.' '.$r->section), $needle))
            ->reject(fn (PowerProPnlRow $r): bool => $filters['hide_zero']
                && $r->row_type === 'detail'
                && (float) $r->mtd_actual === 0.0
                && (float) $r->mtd_budget === 0.0
                && (float) $r->ytd_actual === 0.0
                && (float) $r->ytd_budget === 0.0)
            ->values();

        return [
            'pnlRows' => $rows,
            'pnlScope' => $scope,
        ];
    }

    /**
     * @param  array{q: string, supplier: string, date: string, hide_zero: bool, group: string, scope: string}  $filters
     * @return list<list<mixed>>
     */
    private function forecastSheet(ReportUpload $upload, array $filters): array
    {
        $rows = [['Date', 'Total Room', 'Available', 'Saleable', 'Room Sold', 'Sold Pax', 'Comp', 'HU', 'Room Occ', 'Occ Pax', 'Occ % (exc)', 'Occ % (inc)', 'ARR (Rp)', 'Avg Net Rev (Rp)', 'Net Room Revenue (Rp)', 'MICE Block', 'Exp Arrival', 'Exp Depart', 'OOO', 'O.INV']];
        $data = $this->forecastData($upload, $filters);

        foreach ($data['forecastRows'] as $r) {
            $rows[] = [
                $r->forecast_date?->toDateString() ?? '',
                $r->total_room,
                $r->available_room,
                $r->saleable_room,
                $r->room_sold,
                $r->room_sold_pax,
                $r->comp_room,
                $r->hu_room,
                $r->room_occ,
                $r->room_occ_pax,
                (float) $r->occ_exc_pct,
                (float) $r->occ_inc_pct,
                (float) $r->avg_room_rate,
                (float) $r->avg_net_room_revenue,
                (float) $r->net_room_revenue,
                $r->mice_block,
                $r->exp_arrival_room,
                $r->exp_depart_room,
                $r->ooo_room,
                $r->oinv_room,
            ];
        }

        if ($data['forecastTotal'] !== null) {
            $t = $data['forecastTotal'];
            $rows[] = [
                'Total / AVG',
                $t->total_room,
                $t->available_room,
                $t->saleable_room,
                $t->room_sold,
                $t->room_sold_pax,
                $t->comp_room,
                $t->hu_room,
                $t->room_occ,
                $t->room_occ_pax,
                (float) $t->occ_exc_pct,
                (float) $t->occ_inc_pct,
                (float) $t->avg_room_rate,
                (float) $t->avg_net_room_revenue,
                (float) $t->net_room_revenue,
                $t->mice_block,
                $t->exp_arrival_room,
                $t->exp_depart_room,
                $t->ooo_room,
                $t->oinv_room,
            ];
        }

        return $rows;
    }

    /**
     * @param  array{q: string, supplier: string, date: string, hide_zero: bool, group: string, scope: string}  $filters
     * @return list<list<mixed>>
     */
    private function marketSegmentSheet(ReportUpload $upload, array $filters): array
    {
        $rows = [['Code', 'Segment Name', 'Group Code', 'Group Name', 'MTD Room Nights', 'MTD Pax', 'MTD Avg Room Rev (Rp)', 'MTD Room Revenue (Rp)', 'YTD Room Nights', 'YTD Pax', 'YTD Avg Room Rev (Rp)']];

        foreach ($this->marketSegmentData($upload, $filters)['marketSegments'] as $s) {
            $rows[] = [
                $s->segment_code,
                $s->segment_name,
                $s->group_code ?? '',
                $s->group_name ?? '',
                $s->mtd_room_nights,
                $s->mtd_pax,
                (float) $s->mtd_avg_room_revenue,
                (float) $s->mtd_room_revenue,
                $s->ytd_room_nights,
                $s->ytd_pax,
                (float) $s->ytd_avg_room_revenue,
            ];
        }

        return $rows;
    }

    /**
     * @param  array{q: string, supplier: string, date: string, hide_zero: bool, group: string, scope: string}  $filters
     * @return list<list<mixed>>
     */
    private function fnbSalesSheet(ReportUpload $upload, array $filters): array
    {
        $rows = [['Scope', 'Outlet', 'Meal Period', 'Row Type', 'Gross Sales (Rp)', 'Food (Rp)', 'Beverage (Rp)', 'Other (Rp)', 'Discount (Rp)', 'Service Charge (Rp)', 'Tax (Rp)', 'Covers', 'Bills', 'Avg Food/Cover', 'Avg Bev/Cover']];
        $data = $this->fnbSalesData($upload, $filters);

        foreach ($data['fnbRows'] as $r) {
            $rows[] = [
                strtoupper($r->period_scope),
                $r->outlet_name,
                $r->meal_period ?? '',
                $r->row_type,
                (float) $r->gross_sales,
                (float) $r->food_sales,
                (float) $r->beverage_sales,
                (float) $r->other_sales,
                (float) $r->food_discount + (float) $r->beverage_discount + (float) $r->other_discount,
                (float) $r->service_charge,
                (float) $r->tax_amount,
                $r->covers,
                $r->bills,
                (float) $r->avg_food_per_cover,
                (float) $r->avg_beverage_per_cover,
            ];
        }

        return $rows;
    }

    /**
     * @param  array{q: string, supplier: string, date: string, hide_zero: bool, group: string, scope: string}  $filters
     * @return list<list<mixed>>
     */
    private function pnlCombineSheet(ReportUpload $upload, array $filters): array
    {
        $rows = [['Section', 'Description', 'MTD Actual', 'MTD %', 'MTD Budget', 'MTD Var', 'MTD Var %', 'MTD Last Year', 'YTD Actual', 'YTD %', 'YTD Budget', 'YTD Var', 'YTD Var %', 'YTD Last Year']];
        $num = fn ($v): ?float => $v === null ? null : (float) $v;

        foreach ($this->pnlCombineData($upload, $filters)['pnlRows'] as $r) {
            $rows[] = [
                $r->section,
                $r->description,
                $num($r->mtd_actual),
                $num($r->mtd_actual_pct),
                $num($r->mtd_budget),
                $num($r->mtd_variance),
                $num($r->mtd_variance_pct),
                $num($r->mtd_last_year),
                $num($r->ytd_actual),
                $num($r->ytd_actual_pct),
                $num($r->ytd_budget),
                $num($r->ytd_variance),
                $num($r->ytd_variance_pct),
                $num($r->ytd_last_year),
            ];
        }

        return $rows;
    }
}
