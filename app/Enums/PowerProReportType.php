<?php

namespace App\Enums;

/**
 * Jenis laporan yang bisa diimpor lewat Data Hub. Daftarkan laporan baru di sini dan di config/powerpro.php.
 * Kode singkat (value) hanya dipakai di database/URL; UI selalu memakai label() nama lengkap.
 */
enum PowerProReportType: string
{
    case Drr = 'DRR';
    case Rs = 'RS';
    case Receiving = 'RECEIVING';

    public function departmentCode(): string
    {
        return (string) config("powerpro.report_types.{$this->value}.department_code", match ($this) {
            self::Drr, self::Receiving => 'FIN',
            self::Rs => 'FO',
        });
    }

    public function label(string $locale = 'id'): string
    {
        $key = $locale === 'en' ? 'label_en' : 'label_id';

        return (string) config("powerpro.report_types.{$this->value}.{$key}", match ($this) {
            self::Drr => 'Daily Revenue Report',
            self::Rs => 'Room Statistic Report',
            self::Receiving => 'Receiving Report',
        });
    }

    /** Kunci kategori isi laporan (lihat powerpro.categories). */
    public function category(): string
    {
        return (string) config("powerpro.report_types.{$this->value}.category", 'revenue');
    }

    public function categoryLabel(string $locale = 'id'): string
    {
        $key = $locale === 'en' ? 'en' : 'id';

        return (string) config("powerpro.categories.{$this->category()}.{$key}", ucfirst($this->category()));
    }

    public function description(string $locale = 'id'): string
    {
        $key = $locale === 'en' ? 'description_en' : 'description_id';

        return (string) config("powerpro.report_types.{$this->value}.{$key}", '');
    }

    /** Nama ikon untuk partial nav-icon. */
    public function icon(): string
    {
        return (string) config("powerpro.report_types.{$this->value}.icon", 'reports');
    }

    /** Satuan satu metrik: money (rupiah), percent, atau number (jumlah). */
    public function metricUnit(string $key, string $label): string
    {
        if (str_contains($key, 'pct') || str_contains($label, '%')) {
            return 'percent';
        }

        if ($this !== self::Rs) {
            return str_ends_with($key, '_count') ? 'number' : 'money';
        }

        return preg_match('/revenue|rate|adr|revpar/', $key) === 1 ? 'money' : 'number';
    }

    /**
     * Metrik utama yang ditawarkan paling atas di Jelajah Data.
     *
     * @return list<string>
     */
    public function featuredMetrics(): array
    {
        return match ($this) {
            self::Drr => ['total_revenue', 'total_room_revenue', 'total_fb_revenue', 'total_food_revenue', 'total_beverage_revenue', 'total_payment'],
            self::Rs => ['occupancy_pct', 'room_sold', 'adr', 'revpar', 'total_room_revenue'],
            self::Receiving => ['total_amount', 'document_count'],
        };
    }

    /**
     * Angka kunci satu laporan untuk pratinjau, riwayat, dan halaman laporan; yang pertama = angka utama.
     * Laporan baru cukup menambah satu cabang di sini, semua tampilan membacanya dari sini.
     *
     * @param  array<string, mixed>  $summary
     * @return list<array{label: string, value: string}>
     */
    public function highlights(array $summary, string $locale = 'id'): array
    {
        $isEn = $locale === 'en';
        $number = fn (string $key, int $decimals = 0): string => number_format((float) ($summary[$key] ?? 0), $decimals, ',', '.');
        $rupiah = fn (string $key): string => 'Rp '.$number($key);
        $item = fn (string $label, string $value): array => ['label' => $label, 'value' => $value];

        return match ($this) {
            self::Drr => [
                $item($isEn ? 'Total revenue today' : 'Total pendapatan hari ini', $rupiah('total_revenue_today')),
                $item('Room Revenue (Nett)', $rupiah('room_revenue_today')),
                $item('F&B Revenue', $rupiah('fb_revenue_today')),
                $item($isEn ? 'Revenue YTD' : 'Pendapatan YTD', $rupiah('total_revenue_ytd')),
            ],
            self::Rs => [
                $item('Occupancy', $number('occupancy_pct_today', 2).'%'),
                $item('Room Sold', $number('room_sold_today')),
                $item('ADR', $rupiah('adr_today')),
                $item('Room Revenue (+10% SC)', $rupiah('room_revenue_gross_today')),
            ],
            self::Receiving => [
                $item($isEn ? 'Total amount' : 'Total nilai', $rupiah('total_amount')),
                $item($isEn ? 'Documents' : 'Dokumen', $number('document_count')),
                $item($isEn ? 'Item lines' : 'Baris item', $number('item_count')),
                $item('Supplier', $number('supplier_count')),
            ],
        };
    }

    /**
     * Laporan bulanan (periode) disimpan di period_start/period_end; laporan harian di report_date.
     */
    public function isPeriodic(): bool
    {
        return $this === self::Receiving;
    }

    /**
     * @return list<string>
     */
    public function allowedExtensions(): array
    {
        /** @var list<string> $extensions */
        $extensions = config("powerpro.report_types.{$this->value}.extensions", ['xls']);

        return $extensions;
    }

    /**
     * @return list<self>
     */
    public static function forDepartmentCode(string $departmentCode): array
    {
        $normalized = strtoupper(trim($departmentCode));

        return array_values(array_filter(
            self::cases(),
            fn (self $type): bool => strtoupper($type->departmentCode()) === $normalized
        ));
    }
}
