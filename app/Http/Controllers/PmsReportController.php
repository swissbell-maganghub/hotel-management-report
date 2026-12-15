<?php

namespace App\Http\Controllers;

use App\Enums\PowerProReportType;
use App\Models\PowerProDailyMetric;
use App\Models\PowerProReceivingLine;
use App\Models\ReportUpload;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            'breakdown' => $this->breakdown($upload, $locale, $filters['date']),
            'budgetRows' => $this->budgetComparison($upload),
            'dailyReceiving' => $this->dailyReceiving($upload),
            ...($upload->report_type->isPeriodic()
                ? $this->receivingData($upload, $filters, $print)
                : $this->metricData($upload, $filters)),
        ];
    }

    /**
     * Tanggal laporan; Receiving yang disaring satu hari memakai hari itu.
     */
    private function slotLabel(ReportUpload $upload, string $locale, string $day): string
    {
        if ($upload->report_type->isPeriodic() && $day !== '') {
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
        $rows = $upload->report_type->isPeriodic()
            ? $this->receivingSheet($upload, $filters)
            : $this->metricSheet($upload, $filters);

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

    /**
     * Komposisi singkat satu laporan untuk panel di atas tabel. Receiving mengikuti tanggal terpilih saja
     * (bukan supplier/pencarian), supaya daftarnya tetap bisa dipakai berpindah supplier.
     * Laporan tanpa komposisi mengembalikan null dan panelnya tidak ditampilkan.
     *
     * @return array{title: string, items: list<array{label: string, value: float, share: float, money: bool, url: ?string}>}|null
     */
    private function breakdown(ReportUpload $upload, string $locale, string $date): ?array
    {
        $isEn = $locale === 'en';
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
     * Bulan berjalan vs budget; barisnya mengikuti jenis laporan. Angka persis dari kolom file, yang dihitung di sini
     * hanya panjang bar. Variance hanya dipakai di Daily Revenue Report (persen bertanda); di Room Statistic Report
     * kolom itu selisih tanpa tanda. Baris tanpa budget dilewati.
     *
     * @return list<array{label: string, unit: string, actual: float, budget: float, variance: ?float, share: float}>
     */
    private function budgetComparison(ReportUpload $upload): array
    {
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
        $rows = [];

        foreach ($lines as $key => [$label, $unit]) {
            $metric = $metrics->get($key);
            $budget = (float) $metric?->mtd_budget;

            if ($budget <= 0) {
                continue;
            }

            $rows[] = [
                'label' => $label,
                'unit' => $unit,
                'actual' => (float) $metric->mtd_val,
                'budget' => $budget,
                'variance' => $upload->report_type === PowerProReportType::Drr ? (float) $metric->mtd_var_pct : null,
                'share' => max(0, min(100, (float) $metric->mtd_val / $budget * 100)),
            ];
        }

        return $rows;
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

        $passedOn = $periodic ? array_filter(Arr::only($filters, ['date', 'supplier'])) : [];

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
     * @return array{q: string, supplier: string, date: string, hide_zero: bool}
     */
    private function filters(Request $request): array
    {
        $date = (string) $request->query('date', '');

        return [
            'q' => Str::limit(trim((string) $request->query('q', '')), 100, ''),
            'supplier' => (string) $request->query('supplier', ''),
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : '',
            'hide_zero' => $request->boolean('hide_zero'),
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
}
