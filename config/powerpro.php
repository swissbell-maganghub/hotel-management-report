<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Active Power Pro Report Types
    |--------------------------------------------------------------------------
    |
    | Fokus tahap awal: laporan Excel BIFF4 harian dari Power Pro (DRR & RS).
    | Pemetaan kode departemen mengikuti kode eksisting di tabel `departments`.
    |
    */
    'report_types' => [
        'DRR' => [
            'department_code' => 'FIN',
            'label_id' => 'Daily Revenue Report (DRR)',
            'label_en' => 'Daily Revenue Report (DRR)',
            'extensions' => ['xls'],
            'max_kb' => 5120,
        ],
        'RS' => [
            'department_code' => 'FO',
            'label_id' => 'Room Statistic Report (RS)',
            'label_en' => 'Room Statistic Report (RS)',
            'extensions' => ['xls'],
            'max_kb' => 5120,
        ],
    ],

    'storage_disk' => env('POWERPRO_STORAGE_DISK', 'local'),
    'storage_path' => 'powerpro/uploads',
];
