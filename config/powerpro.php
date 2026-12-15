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
        'revenue' => ['id' => 'Pendapatan', 'en' => 'Revenue'],
        'rooms' => ['id' => 'Kamar', 'en' => 'Rooms'],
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
