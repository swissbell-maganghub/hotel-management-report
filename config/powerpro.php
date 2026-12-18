<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Report Types (PMS Report)
    |--------------------------------------------------------------------------
    |
    | Laporan Excel BIFF4 dari Power Pro yang diunggah lewat PMS Report.
    | Label selalu nama lengkap (tanpa singkatan) karena tampil di UI.
    | `category` mengelompokkan laporan menurut isinya (bukan departemen); katalog,
    | daftar unggah, dan filter di UI mengikuti daftar ini secara otomatis.
    |
    */
    'categories' => [
        'revenue' => ['id' => 'Pendapatan & Keuangan', 'en' => 'Revenue & Finance'],
        'rooms' => ['id' => 'Kamar & Okupansi', 'en' => 'Rooms & Occupancy'],
        'sales' => ['id' => 'Penjualan & Segmen', 'en' => 'Sales & Segments'],
        'fnb' => ['id' => 'Food & Beverage', 'en' => 'Food & Beverage'],
        'purchasing' => ['id' => 'Pembelian & Gudang', 'en' => 'Purchasing & Store'],
    ],

    'report_types' => [
        'DRR' => [
            'department_code' => 'FIN',
            'label_id' => 'Daily Revenue Report',
            'label_en' => 'Daily Revenue Report',
            'category' => 'revenue',
            'description_id' => 'Pendapatan, kewajiban, dan pembayaran harian',
            'description_en' => 'Daily revenue, liabilities and payments',
            'icon' => 'FIN',
            'extensions' => ['xls'],
        ],
        'RS' => [
            'department_code' => 'FO',
            'label_id' => 'Room Statistic Report',
            'label_en' => 'Room Statistic Report',
            'category' => 'rooms',
            'description_id' => 'Okupansi, kamar terjual, ADR, dan RevPAR',
            'description_en' => 'Occupancy, rooms sold, ADR and RevPAR',
            'icon' => 'FO',
            'extensions' => ['xls'],
        ],
        'FORECAST' => [
            'department_code' => 'FO',
            'label_id' => 'Forecast Report',
            'label_en' => 'Forecast Report',
            'category' => 'rooms',
            'description_id' => 'Proyeksi okupansi, kamar terjual, ARR, dan revenue bulanan',
            'description_en' => 'Monthly occupancy, room sold, ARR and revenue forecast',
            'icon' => 'FO',
            'extensions' => ['xls'],
        ],
        'MARKET_SEGMENT' => [
            'department_code' => 'SLS',
            'label_id' => 'Market Segment Report',
            'label_en' => 'Market Segment Report',
            'category' => 'sales',
            'description_id' => 'Kontribusi room nights, tamu, dan revenue per segmen pasar',
            'description_en' => 'Room nights, guests and revenue contribution by market segment',
            'icon' => 'SLS',
            'extensions' => ['xls', 'xlsx'],
        ],
        'FNB_SALES' => [
            'department_code' => 'FNB',
            'label_id' => 'F&B Sales Report',
            'label_en' => 'F&B Sales Report',
            'category' => 'fnb',
            'description_id' => 'Penjualan food, beverage, dan covers harian per outlet & shift',
            'description_en' => 'Daily food, beverage sales and covers by outlet and meal period',
            'icon' => 'FNB',
            'extensions' => ['xls', 'xlsx'],
        ],
        'PNL_COMBINE' => [
            'department_code' => 'FIN',
            'label_id' => 'P&L Combine (Income Statement)',
            'label_en' => 'P&L Combine (Income Statement)',
            'category' => 'revenue',
            'description_id' => 'Laporan laba rugi konsolidasi USALI (Revenue, GOP, Owner Profit)',
            'description_en' => 'Consolidated USALI income statement (Revenue, GOP, Owner Profit)',
            'icon' => 'FIN',
            'extensions' => ['xls', 'xlsx'],
        ],
        'RECEIVING' => [
            'department_code' => 'FIN',
            'label_id' => 'Receiving Report',
            'label_en' => 'Receiving Report',
            'category' => 'purchasing',
            'description_id' => 'Penerimaan barang dari supplier',
            'description_en' => 'Goods received from suppliers',
            'icon' => 'receiving',
            'extensions' => ['xls'],
        ],
    ],

    // Departemen pemilik tiap laporan belum ditentukan (department_code di atas masih sementara).
    // Aktifkan untuk menampilkan tab Hak Unggah (buka unggah/persetujuan ke staf departemen).
    'department_access' => false,

    'storage_disk' => env('POWERPRO_STORAGE_DISK', 'local'),
    'storage_path' => 'powerpro/uploads',
];
