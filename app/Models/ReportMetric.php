<?php

namespace App\Models;

use App\Enums\PowerProReportType;
use Illuminate\Database\Eloquent\Model;

/**
 * Master Metrik: kamus metrik yang dibaca Jelajah Data. Baris yang sudah ada tidak ditimpa oleh unggahan
 * berikutnya, sehingga nama, kelompok, dan penanda utama bisa dirapikan tanpa hilang.
 */
class ReportMetric extends Model
{
    protected $fillable = [
        'report_type',
        'metric_key',
        'label',
        'section',
        'unit',
        'is_featured',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'report_type' => PowerProReportType::class,
            'is_featured' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Daftarkan metrik yang belum dikenal dari baris laporan.
     *
     * @param  iterable<int, array<string, mixed>>  $rows
     */
    public static function register(PowerProReportType $type, iterable $rows): void
    {
        $known = self::query()->where('report_type', $type->value)->pluck('metric_key')->flip();
        $featured = $type->featuredMetrics();
        $now = now();
        $new = [];

        foreach ($rows as $row) {
            $key = (string) $row['metric_key'];
            if ($known->has($key) || isset($new[$key])) {
                continue;
            }

            $rowType = $row['row_type'] ?? 'detail';
            $new[$key] = [
                'report_type' => $type->value,
                'metric_key' => $key,
                'label' => (string) $row['metric_label'],
                // Grand total mencakup seluruh laporan; section di file hanyalah blok terakhir sebelum barisnya.
                'section' => ($rowType instanceof \BackedEnum ? $rowType->value : $rowType) === 'grand_total' ? '' : (string) $row['section'],
                'unit' => $type->metricUnit($key, (string) $row['metric_label']),
                'is_featured' => in_array($key, $featured, true),
                'sort_order' => (int) ($row['sort_order'] ?? 0),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk(array_values($new), 100) as $chunk) {
            self::query()->insert($chunk);
        }
    }
}
