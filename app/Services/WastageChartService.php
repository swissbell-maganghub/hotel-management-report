<?php

// [WASTAGE-REPORT] NEW FILE: Shared builder payload grafik Food Waste (Harian, Bulanan, Tahunan)

namespace App\Services;

use App\Models\WastageRecord;
use App\Models\WastageReport;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class WastageChartService
{
    /**
     * Bangun payload grafik Wastage Report (daily, monthly, yearly, years, defaultMonth, defaultYear, categoriesMeta).
     *
     * @return array<string, mixed>
     */
    public function buildPayload(
        Collection $wastageReports,
        string $selectedPeriod,
        ?string $selectedDate = null,
        string $selectedRange = 'month',
        ?string $selectedChartMonth = null,
        string $selectedView = 'day'
    ): array {
        $wasteFieldKeys = array_keys(WastageRecord::WASTE_FIELDS);
        $computeGroups = static function (array $categories): array {
            return [
                'buffet' => round((float) ($categories['buffet_lunch'] ?? 0) + (float) ($categories['buffet_dinner'] ?? 0) + (float) ($categories['buffet_gravity'] ?? 0), 2),
                'preparation' => round((float) ($categories['prep_butcher'] ?? 0) + (float) ($categories['prep_main_kitchen'] ?? 0) + (float) ($categories['prep_pastry'] ?? 0) + (float) ($categories['prep_cold_kitchen'] ?? 0), 2),
                'plate_waste' => round((float) ($categories['plate_waste'] ?? 0), 2),
                'breakfast_cafe' => round((float) ($categories['breakfast_cafe'] ?? 0), 2),
            ];
        };

        // Nilai mentah database: cast desimal dan tanggal yang diulang per baris memakan ratusan milidetik.
        $dailyByDate = $wastageReports
            ->flatMap(fn (WastageReport $report) => $report->records)
            ->map(fn (WastageRecord $rec): array => $rec->getAttributes())
            ->filter(fn (array $row) => ! empty($row['record_date']))
            ->groupBy(fn (array $row) => substr((string) $row['record_date'], 0, 10))
            ->map(function ($group, string $date) use ($wasteFieldKeys): array {
                $totalKg = round((float) $group->sum(fn (array $row) => (float) ($row['total_kg'] ?? 0)), 2);
                $covers = (int) $group->sum(fn (array $row) => (int) ($row['covers'] ?? 0));
                $categories = [];
                foreach ($wasteFieldKeys as $key) {
                    $categories[$key] = round((float) $group->sum(fn (array $row) => (float) ($row[$key] ?? 0)), 2);
                }

                $dayOfWeek = (int) Carbon::parse($date)->dayOfWeekIso;
                $notes = $group->pluck('notes')
                    ->map(fn ($n) => trim((string) $n))
                    ->filter()
                    ->unique()
                    ->implode('; ');

                return [
                    'date' => $date,
                    'month' => substr($date, 0, 7),
                    'day_of_week' => $dayOfWeek,
                    'is_weekend' => in_array($dayOfWeek, [6, 7], true),
                    'notes' => $notes,
                    'is_high_cover' => false,
                    'total_kg' => $totalKg,
                    'covers' => $covers,
                    'kg_per_cover' => $covers > 0 ? round($totalKg / $covers, 4) : 0.0,
                    'categories' => $categories,
                ];
            })
            ->sortBy('date')
            ->values();

        $avgDailyCover = $dailyByDate->count() > 0 ? (float) $dailyByDate->avg('covers') : 0.0;
        $highCoverThreshold = $avgDailyCover > 0 ? round($avgDailyCover * 1.15, 2) : 0.0;
        $dailyByDate = $dailyByDate->map(function (array $row) use ($highCoverThreshold): array {
            $row['is_high_cover'] = ($highCoverThreshold > 0 && $row['covers'] >= $highCoverThreshold) || $row['notes'] !== '';

            return $row;
        })->values();

        $monthlyMap = $dailyByDate
            ->groupBy('month')
            ->map(function ($group, string $month) use ($wasteFieldKeys, $computeGroups): array {
                $totalKg = round((float) $group->sum('total_kg'), 2);
                $covers = (int) $group->sum('covers');
                $categories = [];
                foreach ($wasteFieldKeys as $key) {
                    $categories[$key] = round((float) $group->sum(fn (array $d) => (float) ($d['categories'][$key] ?? 0)), 2);
                }

                return [
                    'month' => $month,
                    'total_kg' => $totalKg,
                    'covers' => $covers,
                    'days' => $group->count(),
                    'kg_per_cover' => $covers > 0 ? round($totalKg / $covers, 4) : 0.0,
                    'categories' => $categories,
                    'groups' => $computeGroups($categories),
                ];
            });

        $zeroCategories = array_fill_keys($wasteFieldKeys, 0.0);
        foreach ($wastageReports as $rep) {
            if (! $monthlyMap->has($rep->period_month)) {
                $covers = (int) $rep->total_cover;
                $totalKg = round((float) $rep->total_wastage_kg, 2);
                $monthlyMap->put($rep->period_month, [
                    'month' => $rep->period_month,
                    'total_kg' => $totalKg,
                    'covers' => $covers,
                    'days' => $rep->records->count(),
                    'kg_per_cover' => $covers > 0 ? round($totalKg / $covers, 4) : 0.0,
                    'categories' => $zeroCategories,
                    'groups' => $computeGroups($zeroCategories),
                ]);
            }
        }

        $ytdRunningKg = [];
        $ytdRunningCover = [];
        $monthlySummary = $monthlyMap
            ->sortBy('month')
            ->values()
            ->map(function (array $m) use (&$ytdRunningKg, &$ytdRunningCover): array {
                $yr = substr($m['month'], 0, 4);
                $ytdRunningKg[$yr] = round(($ytdRunningKg[$yr] ?? 0.0) + (float) $m['total_kg'], 2);
                $ytdRunningCover[$yr] = (int) (($ytdRunningCover[$yr] ?? 0) + (int) $m['covers']);
                $m['ytd_kg'] = $ytdRunningKg[$yr];
                $m['ytd_cover'] = $ytdRunningCover[$yr];
                $m['ytd_kg_per_cover'] = $m['ytd_cover'] > 0 ? round($m['ytd_kg'] / $m['ytd_cover'], 4) : 0.0;

                return $m;
            })
            ->values();

        $yearlySummary = $monthlySummary
            ->groupBy(fn (array $m) => substr($m['month'], 0, 4))
            ->map(function ($group, string $year) use ($wasteFieldKeys, $computeGroups): array {
                $totalKg = round((float) $group->sum('total_kg'), 2);
                $covers = (int) $group->sum('covers');
                $days = (int) $group->sum('days');
                $avgRatio = $covers > 0 ? round($totalKg / $covers, 4) : 0.0;
                $categories = [];
                foreach ($wasteFieldKeys as $key) {
                    $categories[$key] = round((float) $group->sum(fn (array $m) => (float) ($m['categories'][$key] ?? 0)), 2);
                }

                return [
                    'year' => $year,
                    'total_kg' => $totalKg,
                    'covers' => $covers,
                    'days' => $days,
                    'months' => $group->count(),
                    'kg_per_cover' => $avgRatio,
                    'ytd_kg' => $totalKg,
                    'ytd_cover' => $covers,
                    'avg_kg_per_cover' => $avgRatio,
                    'target_next_year_kg_per_cover' => $avgRatio > 0 ? round($avgRatio * 0.90, 4) : 0.0,
                    'categories' => $categories,
                    'groups' => $computeGroups($categories),
                ];
            })
            ->sortBy('year')
            ->values();

        $availableYears = $monthlySummary
            ->map(fn (array $m) => (int) substr($m['month'], 0, 4))
            ->push((int) substr($selectedPeriod, 0, 4))
            ->push((int) date('Y'))
            ->unique()
            ->sortDesc()
            ->values();

        return [
            'daily' => $dailyByDate->all(),
            'monthly' => $monthlySummary->all(),
            'yearly' => $yearlySummary->all(),
            'years' => $availableYears->all(),
            'defaultMonth' => $selectedPeriod,
            'defaultYear' => (int) substr($selectedPeriod, 0, 4),
            'defaultDate' => $selectedDate,
            'defaultRange' => $selectedRange,
            'defaultChartMonth' => $selectedChartMonth,
            'defaultView' => $selectedView,
            'categoriesMeta' => collect(WastageRecord::WASTE_FIELDS)->map(fn (array $meta, string $key) => [
                'key' => $key,
                'label' => $meta['label'],
                'category' => $meta['category'],
            ])->values()->all(),
        ];
    }
}
