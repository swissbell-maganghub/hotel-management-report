<?php

namespace App\Http\Controllers;

use App\Enums\PowerProReportType;
use App\Http\Requests\ReportExploreRequest;
use App\Http\Requests\UpdateExecutiveFiguresRequest;
use App\Models\AuditLog;
use App\Models\ReportTypeSetting;
use App\Services\ReportData\MetricCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Jelajah Data: halaman dan endpoint baca Data Hub untuk GM & IT Admin. Hanya IT Admin yang memilih angka
 * dan memasangnya di Executive Dashboard.
 */
class ReportDataController extends Controller
{
    public function __construct(
        private readonly MetricCatalog $catalog,
    ) {}

    public function page(Request $request): View
    {
        abort_unless($request->user()->canViewExecutiveDashboard(), 403);

        return view('report-data.explorer', [
            'locale' => session('locale', $request->user()->locale ?: 'id'),
            'canManage' => $request->user()->canManageExecutiveFigures(),
            'pinned' => ReportTypeSetting::executiveMetricIds(),
        ]);
    }

    public function metrics(Request $request): JsonResponse
    {
        abort_unless($request->user()->canViewExecutiveDashboard(), 403);

        $locale = session('locale', $request->user()->locale ?: 'id');

        return response()->json(['reports' => $this->catalog->availableMetrics($locale)]);
    }

    public function explore(ReportExploreRequest $request): JsonResponse
    {
        try {
            return response()->json($this->catalog->explore(
                $request->metrics(),
                $request->validated('from'),
                $request->validated('to'),
                session('locale', $request->user()->locale ?: 'id'),
            ));
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** Ganti seluruh angka di Executive Dashboard; daftar kosong = dilepas semua. */
    public function updateExecutiveFigures(UpdateExecutiveFiguresRequest $request): JsonResponse
    {
        $user = $request->user();
        $byType = collect($request->metrics())->groupBy(fn (array $metric): string => $metric['type']->value);

        foreach (PowerProReportType::cases() as $type) {
            ReportTypeSetting::updateOrCreate(
                ['report_type' => $type->value],
                ['executive_metrics' => $byType->get($type->value)?->pluck('key')->all(), 'updated_by' => $user->id],
            );
        }

        $ids = ReportTypeSetting::executiveMetricIds();
        AuditLog::record(
            $user,
            'data_hub.executive_figures.updated',
            'PowerPro',
            'Angka Executive Dashboard diganti: '.count($ids).' angka.',
            ['metrics' => $ids],
        );

        return response()->json([
            'message' => session('locale', $user->locale ?: 'id') === 'en'
                ? 'Saved. The Executive Dashboard now shows '.count($ids).' figures.'
                : 'Tersimpan. Executive Dashboard sekarang menampilkan '.count($ids).' angka.',
            'metrics' => $ids,
        ]);
    }
}
