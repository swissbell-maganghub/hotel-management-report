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
    case Forecast = 'FORECAST';
    case MarketSegment = 'MARKET_SEGMENT';
    case FnbSales = 'FNB_SALES';
    case PnlCombine = 'PNL_COMBINE';
    case Receiving = 'RECEIVING';

    public function departmentCode(): string
    {
        return (string) config("powerpro.report_types.{$this->value}.department_code", match ($this) {
            self::Drr, self::Receiving, self::PnlCombine => 'FIN',
            self::Rs, self::Forecast => 'FO',
            self::MarketSegment => 'SLS',
            self::FnbSales => 'FNB',
        });
    }

    public function label(string $locale = 'id'): string
    {
        $key = $locale === 'en' ? 'label_en' : 'label_id';

        return (string) config("powerpro.report_types.{$this->value}.{$key}", match ($this) {
            self::Drr => 'Daily Revenue Report',
            self::Rs => 'Room Statistic Report',
            self::Forecast => 'Forecast Report',
            self::MarketSegment => 'Market Segment Report',
            self::FnbSales => 'F&B Sales Report',
            self::PnlCombine => 'P&L Combine (Income Statement)',
            self::Receiving => 'Receiving Report',
        });
    }

    /** Jenis tata letak data & tabel halaman laporan (terpisah dari isPeriodic). */
    public function layout(): string
    {
        return match ($this) {
            self::Drr, self::Rs => 'metrics',
            self::Receiving => 'receiving',
            self::Forecast => 'forecast',
            self::MarketSegment => 'market_segment',
            self::FnbSales => 'fnb_sales',
            self::PnlCombine => 'pnl_combine',
        };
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

        return match ($this) {
            self::Rs, self::Forecast => preg_match('/revenue|rate|adr|revpar/', $key) === 1 ? 'money' : 'number',
            self::MarketSegment => preg_match('/revenue|avg/', $key) === 1 ? 'money' : 'number',
            self::FnbSales => in_array($key, ['covers', 'bills'], true) ? 'number' : 'money',
            self::PnlCombine => preg_match('/room_available|room_occupied|room_sold|number_of_guest/', $key) === 1 ? 'number' : 'money',
            default => str_ends_with($key, '_count') ? 'number' : 'money',
        };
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
            self::Forecast => ['occ_exc_pct', 'room_sold', 'avg_room_rate', 'net_room_revenue'],
            self::MarketSegment => ['mtd_room_revenue', 'mtd_room_nights', 'mtd_pax'],
            self::FnbSales => ['gross_sales', 'food_sales', 'beverage_sales', 'covers', 'bills'],
            self::PnlCombine => ['net_revenue_with_service_charge', 'gross_operating_profit', 'gop_pct', 'owners_profit_loss'],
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
            self::Forecast => [
                $item($isEn ? 'Avg Occupancy' : 'Rata-rata Okupansi', $number('avg_occ_exc_pct', 2).'%'),
                $item('Room Sold', $number('total_room_sold')),
                $item('Net Room Revenue', $rupiah('total_net_room_revenue')),
                $item('ARR', $rupiah('avg_room_rate')),
            ],
            self::MarketSegment => [
                $item('MTD Room Revenue', $rupiah('mtd_room_revenue')),
                $item('MTD Room Nights', $number('mtd_room_nights')),
                $item('MTD Guests (Pax)', $number('mtd_pax')),
                $item($isEn ? 'Active Segments' : 'Segmen Aktif', $number('active_segment_count')),
            ],
            self::FnbSales => [
                $item($isEn ? 'Gross Sales Today' : 'Gross Sales Hari Ini', $rupiah('gross_sales_today')),
                $item('Food Sales', $rupiah('food_sales_today')),
                $item('Beverage Sales', $rupiah('beverage_sales_today')),
                $item('Covers (Today)', $number('covers_today')),
            ],
            self::PnlCombine => [
                $item('Net Revenue (w/ SC)', $rupiah('net_revenue_mtd')),
                $item('Gross Operating Profit', $rupiah('gop_mtd')),
                $item('% GOP', $number('gop_pct_mtd', 2).'%'),
                $item("Owner's Profit", $rupiah('owners_profit_mtd')),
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
        return in_array($this, [
            self::Receiving,
            self::Forecast,
            self::MarketSegment,
            self::PnlCombine,
        ], true);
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
