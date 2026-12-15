<?php

namespace App\Models;

use App\Enums\PowerProReportType;
use App\Enums\ReportImporter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Setting IT Admin per jenis laporan: Import Access dan angka yang dipasang di Executive Dashboard.
 * Baris yang belum ada berarti default: IT Admin saja, langsung terbit, belum ada angka dipasang.
 */
class ReportTypeSetting extends Model
{
    protected $fillable = [
        'report_type',
        'importer',
        'requires_approval',
        'executive_metrics',
        'updated_by',
    ];

    protected $attributes = [
        'importer' => 'it_admin',
        'requires_approval' => false,
    ];

    protected function casts(): array
    {
        return [
            'report_type' => PowerProReportType::class,
            'importer' => ReportImporter::class,
            'requires_approval' => 'boolean',
            'executive_metrics' => 'array',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Setting untuk satu jenis laporan; tidak menulis ke DB bila belum ada.
     */
    public static function for(PowerProReportType $type): self
    {
        return self::allByType()[$type->value];
    }

    /**
     * Setting semua jenis laporan (default diisi untuk yang belum tersimpan), dengan satu query.
     *
     * @return array<string, self>
     */
    public static function allByType(): array
    {
        $stored = self::query()->get()->keyBy(fn (self $s): string => $s->report_type->value);

        $settings = [];
        foreach (PowerProReportType::cases() as $type) {
            $settings[$type->value] = $stored[$type->value] ?? new self(['report_type' => $type]);
        }

        return $settings;
    }

    /**
     * Angka yang dipasang di Executive Dashboard, format "JENIS:kunci_metrik".
     *
     * @return list<string>
     */
    public static function executiveMetricIds(): array
    {
        return collect(self::allByType())
            ->flatMap(fn (self $setting, string $type): array => array_map(
                fn (string $key): string => "{$type}:{$key}",
                $setting->executive_metrics ?? [],
            ))
            ->all();
    }

    public function allowsDepartmentImport(): bool
    {
        return $this->importer === ReportImporter::Department;
    }
}
