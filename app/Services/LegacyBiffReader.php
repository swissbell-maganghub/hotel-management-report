<?php

// [RECEIVING-ANALYSIS] Pembaca .xls lama (BIFF2/3/4) tanpa container OLE.
// File contoh dari mesin kasir/POS (docs/Contoh Report Receiving.XLS) memakai BIFF4,
// yang tidak bisa dibuka PhpSpreadsheet karena bukan file OLE. Pembaca ini hanya
// mengambil sel LABEL/NUMBER/RK/FORMULA yang dibutuhkan laporan penerimaan.
namespace App\Services;

use RuntimeException;

class LegacyBiffReader
{
    /**
     * @return array<int, array<int, string|float>> baris (0-based) => kolom (0-based) => nilai
     */
    public function read(string $path): array
    {
        $data = @file_get_contents($path);
        if ($data === false || strlen($data) < 8) {
            throw new RuntimeException('File Excel kosong atau tidak bisa dibaca.');
        }

        $length = strlen($data);
        $pos = 0;
        $biff = null;
        $rows = [];

        while ($pos + 4 <= $length) {
            $recordId = unpack('v', substr($data, $pos, 2))[1];
            $size = unpack('v', substr($data, $pos + 2, 2))[1];

            if ($pos + 4 + $size > $length) {
                break;
            }

            $body = substr($data, $pos + 4, $size);
            $pos += 4 + $size;

            if (in_array($recordId, [0x0409, 0x0209, 0x0009], true)) {
                $biff = match ($recordId) {
                    0x0409 => 4,
                    0x0209 => 3,
                    default => 2,
                };

                continue;
            }

            if ($recordId === 0x000A) {
                break;
            }

            if ($biff !== 4) {
                continue;
            }

            $cell = match ($recordId) {
                0x0204 => $this->label($body),
                0x0203, 0x0206 => $this->number($body),
                0x027E => $this->rk($body),
                default => null,
            };

            if ($cell !== null) {
                [$row, $col, $value] = $cell;
                $rows[$row][$col] = $value;
            }
        }

        if ($biff === null) {
            throw new RuntimeException('Berkas bukan file Excel lama yang dikenali.');
        }

        if ($biff !== 4) {
            throw new RuntimeException("Format .xls BIFF{$biff} belum didukung. Simpan ulang file sebagai .xlsx lalu unggah kembali.");
        }

        ksort($rows);
        foreach ($rows as &$cols) {
            ksort($cols);
        }

        return $rows;
    }

    /** @return array{0:int,1:int,2:string}|null */
    private function label(string $body): ?array
    {
        if (strlen($body) < 8) {
            return null;
        }

        $row = unpack('v', substr($body, 0, 2))[1];
        $col = unpack('v', substr($body, 2, 2))[1];
        $chars = unpack('v', substr($body, 6, 2))[1];
        $text = substr($body, 8, $chars);

        // BIFF4 menyimpan teks 8-bit; file POS umumnya Windows-1252.
        $converted = @iconv('Windows-1252', 'UTF-8//IGNORE', $text);

        return [$row, $col, trim($converted !== false ? $converted : $text)];
    }

    /** @return array{0:int,1:int,2:float}|null */
    private function number(string $body): ?array
    {
        if (strlen($body) < 14) {
            return null;
        }

        $row = unpack('v', substr($body, 0, 2))[1];
        $col = unpack('v', substr($body, 2, 2))[1];
        $value = unpack('e', substr($body, 6, 8))[1];

        return [$row, $col, is_finite($value) ? $value : 0.0];
    }

    /** @return array{0:int,1:int,2:float}|null */
    private function rk(string $body): ?array
    {
        if (strlen($body) < 10) {
            return null;
        }

        $row = unpack('v', substr($body, 0, 2))[1];
        $col = unpack('v', substr($body, 2, 2))[1];
        $rk = unpack('V', substr($body, 6, 4))[1];

        if ($rk & 0x02) {
            // Bilangan bulat 30-bit bertanda.
            $int = $rk >> 2;
            if ($rk & 0x80000000) {
                $int |= 0xC0000000;
            }
            $value = (float) $int;
        } else {
            // Empat byte atas dari double little-endian.
            $value = unpack('e', pack('V', $rk & 0xFFFFFFFC).pack('V', 0))[1];
        }

        if ($rk & 0x01) {
            $value /= 100;
        }

        return [$row, $col, $value];
    }
}
