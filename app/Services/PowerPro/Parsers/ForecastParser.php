<?php

namespace App\Services\PowerPro\Parsers;

use Illuminate\Support\Carbon;

class ForecastParser
{
    /**
     * Parse baris BIFF4 Forecast Report menjadi baris harian + baris Total/AVG serta ringkasan.
     *
     * @param  array<int, array<int, string|float>>  $rows
     * @return array{
     *     forecast_rows: list<array<string, mixed>>,
     *     summary: array<string, float|int|null>
     * }
     */
    public function parse(array $rows): array
    {
        $parsedRows = [];
        $sortOrder = 0;
        $totalRow = null;

        foreach ($rows as $cols) {
            $first = trim((string) ($cols[0] ?? ''));
            if ($first === '') {
                continue;
            }

            $isTotal = stripos($first, 'Total') !== false && count($cols) >= 15;
            $forecastDate = null;

            if (! $isTotal) {
                // Abaikan baris tanggal cetak (mis. R1/R40) yang hanya memiliki 1 kolom.
                if (count($cols) < 15 || ! preg_match('/^\d{2}-\d{2}-\d{4}$/', $first)) {
                    continue;
                }

                try {
                    $forecastDate = Carbon::createFromFormat('!d-m-Y', $first)->toDateString();
                } catch (\Throwable) {
                    continue;
                }
            }

            $sortOrder++;
            $entry = [
                'forecast_date' => $forecastDate,
                'is_total' => $isTotal,
                'sort_order' => $sortOrder,
                'total_room' => $this->intVal($cols[1] ?? 0),
                'available_room' => $this->intVal($cols[2] ?? 0),
                'saleable_room' => $this->intVal($cols[3] ?? 0),
                'room_sold' => $this->intVal($cols[4] ?? 0),
                'room_sold_pax' => $this->intVal($cols[5] ?? 0),
                'comp_room' => $this->intVal($cols[6] ?? 0),
                'hu_room' => $this->intVal($cols[7] ?? 0),
                'room_occ' => $this->intVal($cols[8] ?? 0),
                'room_occ_pax' => $this->intVal($cols[9] ?? 0),
                'occ_exc_pct' => $this->floatVal($cols[10] ?? 0),
                'occ_inc_pct' => $this->floatVal($cols[11] ?? 0),
                'avg_room_rate' => $this->floatVal($cols[12] ?? 0),
                'avg_net_room_revenue' => $this->floatVal($cols[13] ?? 0),
                'net_room_revenue' => $this->floatVal($cols[14] ?? 0),
                'mice_block' => $this->intVal($cols[15] ?? 0),
                'exp_arrival_room' => $this->intVal($cols[16] ?? 0),
                'exp_arrival_pax' => $this->intVal($cols[17] ?? 0),
                'exp_depart_room' => $this->intVal($cols[18] ?? 0),
                'exp_depart_pax' => $this->intVal($cols[19] ?? 0),
                'last_night_room' => $this->intVal($cols[20] ?? 0),
                'last_night_pax' => $this->intVal($cols[21] ?? 0),
                'ooo_room' => $this->intVal($cols[22] ?? 0),
                'oinv_room' => $this->intVal($cols[23] ?? 0),
            ];

            $parsedRows[] = $entry;
            if ($isTotal) {
                $totalRow = $entry;
            }
        }

        $dailyRows = array_values(array_filter($parsedRows, fn (array $r): bool => ! $r['is_total']));
        $daysCount = count($dailyRows);

        $summary = [
            'days_count' => $daysCount,
            'total_available_room' => $totalRow['available_room'] ?? array_sum(array_column($dailyRows, 'available_room')),
            'total_room_sold' => $totalRow['room_sold'] ?? array_sum(array_column($dailyRows, 'room_sold')),
            'total_room_occ' => $totalRow['room_occ'] ?? array_sum(array_column($dailyRows, 'room_occ')),
            'avg_occ_exc_pct' => $totalRow['occ_exc_pct'] ?? ($daysCount > 0 ? round(array_sum(array_column($dailyRows, 'occ_exc_pct')) / $daysCount, 2) : 0.0),
            'avg_occ_inc_pct' => $totalRow['occ_inc_pct'] ?? ($daysCount > 0 ? round(array_sum(array_column($dailyRows, 'occ_inc_pct')) / $daysCount, 2) : 0.0),
            'avg_room_rate' => $totalRow['avg_room_rate'] ?? 0.0,
            'avg_net_room_revenue' => $totalRow['avg_net_room_revenue'] ?? 0.0,
            'total_net_room_revenue' => $totalRow['net_room_revenue'] ?? round(array_sum(array_column($dailyRows, 'net_room_revenue')), 2),
        ];

        return [
            'forecast_rows' => $parsedRows,
            'summary' => $summary,
        ];
    }

    private function intVal(mixed $value): int
    {
        return (int) round((float) $value);
    }

    private function floatVal(mixed $value): float
    {
        return round((float) $value, 2);
    }
}
