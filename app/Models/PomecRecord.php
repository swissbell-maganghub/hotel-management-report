<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PomecRecord extends Model
{
    /** Satu sumber untuk jenis utilitas: label, satuan, prefix kode batch, ada biaya di file sumber. */
    public const TYPES = [
        'electricity' => ['id' => 'Listrik', 'en' => 'Electricity', 'unit' => 'kWh', 'prefix' => 'ELC', 'cost' => true],
        'water' => ['id' => 'Air', 'en' => 'Water', 'unit' => 'm³', 'prefix' => 'WTR', 'cost' => true],
        'gas' => ['id' => 'Gas LPG', 'en' => 'LPG Gas', 'unit' => 'tabung', 'prefix' => 'GAS', 'cost' => true, 'unit_price' => 900000],
        'solar' => ['id' => 'Solar Genset', 'en' => 'Genset Diesel', 'unit' => 'liter', 'prefix' => 'SOL', 'cost' => true, 'unit_price' => 15000],
    ];

    /** Meter per utilitas, sama dengan nama yang dibaca dari file Excel; dipakai input manual. */
    public const METERS = [
        'electricity' => ['PLN Gedung', 'PLN Laundry'],
        'water' => ['PDAM Gedung', 'PDAM Laundry', 'Air Tangki'],
        'gas' => ['Gas LPG Dapur'],
        'solar' => ['Solar Genset'],
    ];

    /** Khusus gas: tabung yang datang hari itu dan stok akhir hari. */
    public const GAS_STOCK = ['qty_received', 'stock_full', 'stock_empty', 'stock_installed'];

    protected $fillable = [
        'pomec_import_id',
        'utility_type',
        'reading_date',
        'meter_name',
        'lwbp_value',
        'wbp_value',
        'water_m3',
        'total_usage',
        'cost',
        'lwbp_cost',
        'wbp_cost',
        'transaction_hash',
        'notes',
        ...self::GAS_STOCK,
    ];

    protected function casts(): array
    {
        return [
            // Y-m-d: browser tidak perlu konversi zona waktu per baris.
            'reading_date' => 'date:Y-m-d',
            'lwbp_value' => 'decimal:2',
            'wbp_value' => 'decimal:2',
            'water_m3' => 'decimal:2',
            'total_usage' => 'decimal:2',
            'cost' => 'decimal:2',
            'lwbp_cost' => 'decimal:2',
            'wbp_cost' => 'decimal:2',
            'qty_received' => 'integer',
            'stock_full' => 'integer',
            'stock_empty' => 'integer',
            'stock_installed' => 'integer',
        ];
    }

    public static function unitFor(string $type): string
    {
        return self::TYPES[$type]['unit'] ?? '';
    }

    /** Hitung biaya default untuk utilitas bertarif satuan (Gas LPG & Solar Genset). */
    public static function defaultCostFor(string $type, float $usage): ?float
    {
        $unitPrice = self::TYPES[$type]['unit_price'] ?? null;
        if ($unitPrice === null) {
            return null;
        }

        return round($usage * (float) $unitPrice, 2);
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(PomecImport::class, 'pomec_import_id');
    }
}
