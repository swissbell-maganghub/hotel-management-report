<?php

namespace App\Enums;

/**
 * Siapa yang boleh mengimpor satu jenis laporan di Data Hub. IT Admin selalu boleh.
 */
enum ReportImporter: string
{
    case ItAdminOnly = 'it_admin';
    case Department = 'department';
}
