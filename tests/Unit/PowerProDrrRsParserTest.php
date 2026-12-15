<?php

namespace Tests\Unit;

use App\Enums\MetricRowType;
use App\Enums\PowerProReportType;
use App\Exceptions\PowerProImportException;
use App\Services\LegacyBiffReader;
use App\Services\PowerPro\DrrRsParserService;
use App\Services\PowerPro\FileDetectorService;
use App\Services\ReceivingExcelService;
use Tests\TestCase;

class PowerProDrrRsParserTest extends TestCase
{
    private FileDetectorService $detector;

    private DrrRsParserService $parser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->detector = new FileDetectorService(new LegacyBiffReader);
        $this->parser = new DrrRsParserService($this->detector, new ReceivingExcelService(new LegacyBiffReader));
    }

    public function test_file_detector_rejects_pdf_disguised_as_xls_and_flags_truncation(): void
    {
        $corruptPath = tempnam(sys_get_temp_dir(), 'pp_pdf_');
        $this->assertNotFalse($corruptPath);
        file_put_contents($corruptPath, self::truncatedPdfBytes());

        try {
            $this->detector->detect($corruptPath, 'Receiving Nov26.XLS');
            $this->fail('Expected PowerProImportException for PDF file disguised as .XLS.');
        } catch (PowerProImportException $e) {
            $this->assertSame('magic_bytes_mismatch_pdf_as_xls', $e->errorCode);
            $this->assertTrue($e->details['truncated'] ?? false);
            $this->assertSame(28, $e->details['page_reached'] ?? null);
            $this->assertSame(87, $e->details['page_total'] ?? null);
            $this->assertStringContainsString('%PDF-', $e->getMessage());
            $this->assertStringContainsString('Page 28 of 87', $e->getMessage());
        } finally {
            @unlink($corruptPath);
        }
    }

    /**
     * PDF ekspor yang terpotong di halaman 28 dari 87 (tanpa penutup %%EOF).
     */
    public static function truncatedPdfBytes(): string
    {
        return "%PDF-1.4\n1 0 obj << /Type /Page >> endobj\nBT (Receiving Report) Tj ET\nBT (Page 27 of 87) Tj ET\nBT (Page 28 of 87) Tj ET\n";
    }

    public function test_receiving_report_is_detected_as_monthly_period_and_flattened_per_item(): void
    {
        $parsed = $this->parser->parse(base_path('docs/Receiving/Receiving Nov26.XLS'), 'Receiving Nov26.XLS');

        $this->assertSame(PowerProReportType::Receiving, $parsed['report_type']);
        $this->assertNull($parsed['report_date']);
        $this->assertSame('2026-11-01', $parsed['period_start']);
        $this->assertSame('2026-11-30', $parsed['period_end']);
        $this->assertSame([], $parsed['metrics']);
        $this->assertNotEmpty($parsed['lines']);

        // Pembanding independen: baris "Subtotal (Rp)" di file itu sendiri, bukan hasil parser.
        $subtotals = [];
        foreach ((new LegacyBiffReader)->read(base_path('docs/Receiving/Receiving Nov26.XLS')) as $cols) {
            if (($cols[8] ?? null) === 'Subtotal (Rp)') {
                $subtotals[] = (float) $cols[9];
            }
        }

        $this->assertCount(447, $subtotals);
        $this->assertEqualsWithDelta(array_sum($subtotals), array_sum(array_column($parsed['lines'], 'amount')), 0.01);
        $this->assertEqualsWithDelta(1294388717.8, $parsed['summary']['total_amount'], 0.1);
        $this->assertSame(447, $parsed['summary']['document_count']);
        $this->assertSame(2407, $parsed['summary']['item_count']);
        $this->assertSame(0, $parsed['summary']['issue_document_count']);

        // Header/footer halaman tidak boleh terbaca sebagai barang (menjebol panjang kolom di MySQL).
        foreach ($parsed['lines'] as $line) {
            $this->assertLessThanOrEqual(30, mb_strlen($line['part_number'].''), $line['part_number']);
            $this->assertLessThanOrEqual(30, mb_strlen((string) $line['cost_group']), (string) $line['cost_group']);
        }

        $first = $parsed['lines'][0];
        $this->assertSame('FA/1126/001', $first['document_number']);
        $this->assertSame('2026-11-01', $first['document_date']);
        $this->assertSame('Supplier Sayuran & Buah Bos Besar', $first['supplier_name']);
        $this->assertEquals(5418188, $first['amount']);
    }

    public function test_file_detector_rejects_non_biff4_formats(): void
    {
        // Magic bytes ZIP (.xlsx), OLE2 (.xls 97-2003), dan bytes acak harus ditolak.
        $cases = [
            "PK\x03\x04".str_repeat('A', 32) => 'unsupported_xlsx_format',
            "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat('B', 32) => 'unsupported_ole2_format',
            'RANDOM-CORRUPT-DATA-PAYLOAD' => 'invalid_magic_bytes',
        ];

        foreach ($cases as $content => $expectedCode) {
            $tmp = tempnam(sys_get_temp_dir(), 'pp_test_');
            $this->assertNotFalse($tmp);
            file_put_contents($tmp, $content);

            try {
                $this->detector->detect($tmp, 'sample.xls');
                $this->fail("Expected {$expectedCode} to be thrown.");
            } catch (PowerProImportException $e) {
                $this->assertSame($expectedCode, $e->errorCode);
            } finally {
                @unlink($tmp);
            }
        }
    }

    public function test_drr_parser_extracts_all_three_november_drr_files_accurately(): void
    {
        $expected = [
            'docs/Daily Report Revenue/DRR 1 Nov.XLS' => [
                'date' => '2026-11-01',
                'room_today' => 83266410.0,
                'fb_today' => 37190616.0,
                'total_rev_today' => 139704820.0,
                'total_rev_ytd' => 62667681066.0,
                'total_pay_ytd' => 69324590127.0,
            ],
            'docs/Daily Report Revenue/DRR 2 Nov.XLS' => [
                'date' => '2026-11-02',
                'room_today' => 103556540.0,
                'fb_today' => 38354750.0,
                'total_rev_today' => 159234236.0,
            ],
            'docs/Daily Report Revenue/DRR 3 Nov.XLS' => [
                'date' => '2026-11-03',
                'room_today' => 122937966.0,
                'fb_today' => 40726028.0,
                'total_rev_today' => 187405053.0,
            ],
        ];

        foreach ($expected as $relativePath => $check) {
            $result = $this->parser->parse(base_path($relativePath), basename($relativePath));

            $this->assertSame(PowerProReportType::Drr, $result['report_type']);
            $this->assertSame($check['date'], $result['report_date']);
            $this->assertSame('BIFF4', $result['detected_format']);
            $this->assertNotEmpty($result['metrics']);

            $byKey = [];
            foreach ($result['metrics'] as $metric) {
                // Pastikan tidak ada page break / header berulang yang lolos ke metrik.
                $this->assertStringNotContainsStringIgnoringCase('Continue to next page', $metric['metric_label']);
                $this->assertStringNotContainsStringIgnoringCase('End of Report', $metric['metric_label']);
                $this->assertNotSame('Description', $metric['metric_label']);

                // Pastikan metric_key unik di dalam satu file DRR.
                $this->assertArrayNotHasKey(
                    $metric['metric_key'],
                    $byKey,
                    "Duplicate metric_key {$metric['metric_key']} in {$relativePath}"
                );
                $byKey[$metric['metric_key']] = $metric;
            }

            // Cek normalisasi typo Power Pro.
            $this->assertArrayHasKey('food_in_room_dining', $byKey);
            $this->assertArrayHasKey('beverage_in_room_dining', $byKey);
            $this->assertArrayHasKey('service_charge_in_room_dining', $byKey);
            $this->assertArrayHasKey('total_business_center', $byKey);
            $this->assertSame('Business Center', $byKey['total_business_center']['section']);
            $this->assertArrayHasKey('health_club_and_spa', $byKey);
            $this->assertSame('Health Club & Spa', $byKey['health_club_and_spa']['section']);
            $this->assertArrayHasKey('other_miscellaneous', $byKey);
            $this->assertArrayHasKey('service_charge_miscellaneous', $byKey);

            // Cek klasifikasi row_type untuk cegah double-counting.
            $this->assertSame(MetricRowType::Detail->value, $byKey['room_sales']['row_type']);
            $this->assertSame(MetricRowType::Subtotal->value, $byKey['total_room_revenue']['row_type']);
            $this->assertSame(MetricRowType::Subtotal->value, $byKey['total_fb_revenue']['row_type']);
            $this->assertSame(MetricRowType::GrandTotal->value, $byKey['total_revenue']['row_type']);
            $this->assertSame(MetricRowType::GrandTotal->value, $byKey['total_payment']['row_type']);

            if (isset($check['room_today'])) {
                $this->assertSame($check['room_today'], $byKey['total_room_revenue']['today_val']);
                $this->assertSame($check['room_today'], $result['summary']['room_revenue_today']);
            }
            if (isset($check['fb_today'])) {
                $this->assertSame($check['fb_today'], $byKey['total_fb_revenue']['today_val']);
            }
            if (isset($check['total_rev_today'])) {
                $this->assertSame($check['total_rev_today'], $byKey['total_revenue']['today_val']);
            }
            if (isset($check['total_rev_ytd'])) {
                $this->assertSame($check['total_rev_ytd'], $byKey['total_revenue']['ytd_val']);
                $this->assertSame($check['total_pay_ytd'], $byKey['total_payment']['ytd_val']);
                $this->assertSame(-47.09, $byKey['total_room_revenue']['mtd_var_pct']);
            }
        }
    }

    public function test_rs_parser_extracts_both_november_rs_files_with_gross_room_revenue(): void
    {
        $rs1 = $this->parser->parse(base_path('docs/Room Static/RS 1 Nov.XLS'), 'RS 1 Nov.XLS');
        $rs2 = $this->parser->parse(base_path('docs/Room Static/RS 2 Nov.XLS'), 'RS 2 Nov.XLS');

        $this->assertSame(PowerProReportType::Rs, $rs1['report_type']);
        $this->assertSame('2026-11-01', $rs1['report_date']);
        $this->assertSame(134.0, $rs1['summary']['room_sold_today']);
        $this->assertSame(45.73, $rs1['summary']['occupancy_pct_today']);
        $this->assertSame(683530.0, $rs1['summary']['adr_today']);
        $this->assertSame(311541.0, $rs1['summary']['revpar_today']);
        $this->assertSame(91593051.0, $rs1['summary']['room_revenue_gross_today']);
        $this->assertSame('gross_incl_10pct_service_charge', $rs1['summary']['room_revenue_basis']);

        $rs1ByKey = [];
        foreach ($rs1['metrics'] as $metric) {
            $this->assertArrayNotHasKey($metric['metric_key'], $rs1ByKey);
            $rs1ByKey[$metric['metric_key']] = $metric;
        }
        $this->assertArrayHasKey('room_occupied', $rs1ByKey);
        $this->assertSame(135.0, $rs1ByKey['room_occupied']['today_val']);

        // RS 2 Nov: verifikasi tanggal & angka variance besar (463,652,440).
        $this->assertSame(PowerProReportType::Rs, $rs2['report_type']);
        $this->assertSame('2026-11-02', $rs2['report_date']);
        $this->assertSame(164.0, $rs2['summary']['room_sold_today']);
        $this->assertSame(55.78, $rs2['summary']['occupancy_pct_today']);
        $this->assertSame(113912194.0, $rs2['summary']['room_revenue_gross_today']);

        $rs2RoomRev = collect($rs2['metrics'])->firstWhere('metric_key', 'total_room_revenue');
        $this->assertSame(463652440.0, $rs2RoomRev['ytd_var_pct']);
    }
}
