<?php

namespace Tests\Unit;

use App\Services\LegacyBiffReader;
use PHPUnit\Framework\TestCase;

class LegacyBiffReaderTest extends TestCase
{
    public function test_compact_rk_numbers_keep_their_value_and_sign(): void
    {
        $record = fn (int $id, string $body): string => pack('vv', $id, strlen($body)).$body;
        $integer = fn (int $value): int => (($value & 0x3FFFFFFF) << 2) | 0x02;
        $decimal = fn (float $value): int => unpack('V', substr(pack('e', $value), 4, 4))[1] & 0xFFFFFFFC;
        $values = [$integer(-487000), $integer(955000), $decimal(1.5), $decimal(-47.5), $integer(-4729) | 0x01];

        $stream = $record(0x0409, str_repeat("\0", 6));
        foreach ($values as $column => $rk) {
            $stream .= $record(0x027E, pack('vvvV', 0, $column, 0, $rk));
        }
        $path = tempnam(sys_get_temp_dir(), 'biff');
        file_put_contents($path, $stream.$record(0x000A, ''));

        $rows = (new LegacyBiffReader)->read($path);
        unlink($path);

        $this->assertSame([-487000.0, 955000.0, 1.5, -47.5, -47.29], $rows[0]);
    }
}
