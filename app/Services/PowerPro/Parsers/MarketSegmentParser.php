<?php

namespace App\Services\PowerPro\Parsers;

class MarketSegmentParser
{
    /**
     * Parse baris sheet "Segment" dari file Market Segment Report.
     *
     * @param  array<int, array<int, mixed>>  $rows
     * @return array{
     *     market_segments: list<array<string, mixed>>,
     *     summary: array<string, float|int>
     * }
     */
    public function parse(array $rows): array
    {
        $headerIdx = null;
        foreach ($rows as $idx => $cols) {
            $c0 = strtoupper(trim((string) ($cols[0] ?? '')));
            $c1 = strtoupper(trim((string) ($cols[1] ?? '')));
            if ($c0 === 'CODE' && $c1 === 'NAME') {
                $headerIdx = $idx;
                break;
            }
        }

        if ($headerIdx === null) {
            return ['market_segments' => [], 'summary' => []];
        }

        $segments = [];
        $sortOrder = 0;

        foreach ($rows as $idx => $cols) {
            if ($idx <= $headerIdx) {
                continue;
            }

            $code = trim((string) ($cols[0] ?? ''));
            $name = trim((string) ($cols[1] ?? ''));
            if ($code === '' || $name === '' || strcasecmp($code, 'Total') === 0) {
                continue;
            }

            $sortOrder++;
            $segments[] = [
                'sort_order' => $sortOrder,
                'segment_code' => $code,
                'segment_name' => $name,
                'group_code' => $this->nullableString($cols[8] ?? null),
                'group_name' => $this->nullableString($cols[9] ?? null),
                'mtd_room_nights' => (int) round((float) ($cols[2] ?? 0)),
                'mtd_avg_room_revenue' => round((float) ($cols[3] ?? 0), 2),
                'ytd_room_nights' => (int) round((float) ($cols[4] ?? 0)),
                'ytd_pax' => (int) round((float) ($cols[5] ?? 0)),
                'ytd_avg_room_revenue' => round((float) ($cols[6] ?? 0), 2),
                'mtd_room_revenue' => round((float) ($cols[7] ?? 0), 2),
                'mtd_pax' => (int) round((float) ($cols[10] ?? 0)),
            ];
        }

        $mtdRevenue = round(array_sum(array_column($segments, 'mtd_room_revenue')), 2);
        $mtdNights = array_sum(array_column($segments, 'mtd_room_nights'));
        $mtdPax = array_sum(array_column($segments, 'mtd_pax'));
        $ytdNights = array_sum(array_column($segments, 'ytd_room_nights'));
        $activeCount = count(array_filter(
            $segments,
            fn (array $s): bool => $s['mtd_room_nights'] > 0 || $s['mtd_room_revenue'] > 0.0
        ));

        return [
            'market_segments' => $segments,
            'summary' => [
                'mtd_room_revenue' => $mtdRevenue,
                'mtd_room_nights' => $mtdNights,
                'mtd_pax' => $mtdPax,
                'ytd_room_nights' => $ytdNights,
                'active_segment_count' => $activeCount,
                'segment_count' => count($segments),
            ],
        ];
    }

    private function nullableString(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }
}
