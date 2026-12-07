{{-- [LOST-BREAKAGE] Ekspor PDF Rincian & Baris Harian Lost & Breakage (A4 Landscape 16 Kolom Swiss-Belhotel) --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    @php
        $isSingleRecord = (bool) ($isSingleRecord ?? false);
        $recordCode = (string) ($recordCode ?? ($records->first()?->record_code ?? ''));
        $periodLabel = (string) ($periodLabel ?? 'Semua Periode');
        $dateLabel = (string) ($dateLabel ?? $periodLabel);
        $filterLabel = (string) ($filterLabel ?? '');
    @endphp
    <title>{{ $isSingleRecord ? "Laporan Lost & Breakage — {$recordCode} ({$dateLabel})" : "Laporan Rincian Lost & Breakage — {$periodLabel}" }}</title>
    <style>
        @page { margin: 16px 18px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8px; color: #0F172A; margin: 0; }
        .header { border-bottom: 3px solid #0F2942; padding-bottom: 8px; margin-bottom: 10px; }
        .header-table { width: 100%; border-collapse: collapse; }
        .brand { font-size: 8.5px; text-transform: uppercase; letter-spacing: 0.8px; color: #1E6B7B; font-weight: bold; }
        h1 { font-size: 13.5px; color: #0F2942; margin: 2px 0 2px 0; }
        .meta { font-size: 8px; color: #475569; }
        table.kpi { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.kpi td { border: 1px solid #CBD5E1; padding: 5px 8px; width: 25%; background: #F8FAFC; vertical-align: top; }
        .kpi-label { font-size: 7px; text-transform: uppercase; color: #64748B; display: block; margin-bottom: 2px; }
        .kpi-val { font-size: 10.5px; font-weight: bold; color: #0F2942; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th, table.data td { border: 1px solid #CBD5E1; padding: 3.5px 3.5px; font-size: 7px; vertical-align: top; word-wrap: break-word; }
        table.data thead th { background: #F8FAFC; color: #0F2942; font-weight: bold; text-align: center; }
        table.data thead tr.banner th { background: #0F2942; color: #FFFFFF; font-size: 9px; padding: 5px 6px; letter-spacing: 0.5px; }
        table.data tfoot td { background: #F8FAFC; font-weight: bold; color: #0F2942; border-top: 2px solid #94A3B8; }
        .num { text-align: right; white-space: nowrap; }
        .nowrap { white-space: nowrap; }
        .bold { font-weight: bold; color: #0F2942; }
        .empty { text-align: center; padding: 18px; color: #64748B; font-size: 8.5px; }
        table.sign { width: 100%; border-collapse: collapse; margin-top: 16px; }
        table.sign td { width: 33.33%; text-align: center; padding-top: 4px; font-size: 8px; color: #334155; }
        .sign-line { border-top: 1px solid #94A3B8; width: 70%; margin: 34px auto 4px auto; }
    </style>
</head>
<body>
    @php
        $logoFile = public_path('images/swissbel-logo.png');
        $logoBase64 = file_exists($logoFile) ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoFile)) : null;
        $fmtRp = fn ($v): string => 'Rp ' . number_format((float) $v, 0, ',', '.');
        $categories = \App\Models\LostBreakageRecord::CATEGORIES;
        $batchCodes = $records->map(fn ($r) => $r->report?->report_code)->filter()->unique()->values()->implode(', ');
    @endphp

    <div class="header">
        <table class="header-table">
            <tr>
                @if ($logoBase64)
                    <td style="width: 46px; vertical-align: middle;">
                        <img src="{{ $logoBase64 }}" style="height: 34px; width: auto;" alt="Swiss-Belhotel">
                    </td>
                @endif
                <td style="vertical-align: middle;">
                    <div class="brand">Swiss-Belhotel Waterfront Makassar &bull; F&amp;B Lost &amp; Breakage</div>
                    @if ($isSingleRecord)
                        <h1>Laporan Lost &amp; Breakage &mdash; {{ $dateLabel }} ({{ $recordCode }})</h1>
                    @else
                        <h1>Laporan Rincian Lost &amp; Breakage &mdash; {{ $periodLabel }}</h1>
                    @endif
                    <div class="meta">
                        @if ($filterLabel !== '')
                            Filter: {{ $filterLabel }} &bull;
                        @endif
                        Dicetak oleh: {{ $generatedBy->name }} &bull; {{ now()->timezone('Asia/Makassar')->format('d M Y H:i:s') }} WITA &bull; Total Kejadian: {{ $records->count() }} baris{!! $batchCodes !== '' ? ' &bull; Batch: ' . e($batchCodes) : '' !!}
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <table class="kpi">
        <tr>
            <td>
                @if ($isSingleRecord)
                    <span class="kpi-label">ID Laporan &amp; Tanggal</span>
                    <span class="kpi-val">{{ $recordCode }} ({{ $dateLabel }})</span>
                @else
                    <span class="kpi-label">Periode &amp; Filter</span>
                    <span class="kpi-val">{{ $periodLabel }}{!! $filterLabel !== '' ? '<br><span style="font-size:8px;font-weight:normal;color:#475569;">' . e($filterLabel) . '</span>' : '' !!}</span>
                @endif
            </td>
            <td>
                <span class="kpi-label">Total Kejadian</span>
                <span class="kpi-val">{{ number_format($records->count(), 0, ',', '.') }} Kejadian</span>
            </td>
            <td>
                <span class="kpi-label">Total Qty (Pcs)</span>
                <span class="kpi-val">{{ number_format((int) $totalQty, 0, ',', '.') }} Pcs</span>
                @if (($totalLostQty ?? 0) > 0)
                    <div style="font-size: 7px; color: #475569; margin-top: 2px;">
                        {{ number_format((int) ($totalLostQty ?? 0), 0, ',', '.') }} Hilang &bull; {{ number_format((int) ($totalBreakageQty ?? 0), 0, ',', '.') }} Pecah
                    </div>
                @endif
            </td>
            <td>
                <span class="kpi-label">Total Breakage Value (IDR)</span>
                <span class="kpi-val">{{ $fmtRp($totalValue) }}</span>
            </td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr class="banner">
                <th colspan="16">LOST &amp; BREAKAGE REPORT SWISS-BELHOTEL WATERFRONT MAKASSAR &mdash; {{ strtoupper($isSingleRecord ? "{$dateLabel} ({$recordCode})" : $periodLabel) }}</th>
            </tr>
            <tr>
                <th style="width: 62px;">ID Laporan</th>
                <th style="width: 48px;">Date</th>
                <th style="width: 44px;">Dept</th>
                <th style="width: 58px;">Location</th>
                <th style="width: 42px;">Item Code</th>
                <th style="width: 72px;">Item Description</th>
                <th style="width: 58px;">Category</th>
                <th style="width: 24px;">Qty</th>
                <th style="width: 46px;">Unit Cost (IDR)</th>
                <th style="width: 52px;">Breakage Value (IDR)</th>
                <th style="width: 56px;">Cause</th>
                <th style="width: 50px;">L &amp; B By</th>
                <th style="width: 46px;">Reported By</th>
                <th style="width: 42px;">Verified By</th>
                <th style="width: 46px;">Action</th>
                <th>Remarks</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($records as $rec)
                @php
                    $catLabel = $categories[$rec->category]['label'] ?? $rec->category;
                @endphp
                <tr>
                    <td class="nowrap bold">{{ $rec->record_code ?: ($rec->report?->report_code ?? '-') }}</td>
                    <td class="nowrap">{{ $rec->record_date?->format('d M Y') ?? '-' }}</td>
                    <td class="nowrap bold">{{ $rec->department_name ?: 'F&B' }}</td>
                    <td>{{ $rec->location ?: ($rec->outlet ?: '-') }}</td>
                    <td class="nowrap">{{ $rec->item_code ?: '-' }}</td>
                    <td class="bold">{{ $rec->item_name }}</td>
                    <td>{{ $catLabel }}</td>
                    <td class="num bold">{{ number_format((int) $rec->total_qty, 0, ',', '.') }}</td>
                    <td class="num">{{ $fmtRp($rec->unit_price) }}</td>
                    <td class="num bold">{{ $fmtRp($rec->total_value) }}</td>
                    <td>{{ $rec->cause ?: '-' }}</td>
                    <td>{{ $rec->lb_by ?: '-' }}</td>
                    <td>{{ $rec->reported_by ?: '-' }}</td>
                    <td>{{ $rec->verified_by ?: '-' }}</td>
                    <td>{{ $rec->action ?: '-' }}</td>
                    <td>{{ $rec->remarks ?: ($rec->notes ?: '-') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="16" class="empty">Belum ada data Lost &amp; Breakage untuk kriteria filter yang dipilih.</td>
                </tr>
            @endforelse
        </tbody>
        @if ($records->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="7" style="text-align: right;">TOTAL KESELURUHAN ({{ $records->count() }} KEJADIAN)</td>
                    <td class="num">{{ number_format((int) $totalQty, 0, ',', '.') }}</td>
                    <td class="num">-</td>
                    <td class="num">{{ $fmtRp($totalValue) }}</td>
                    <td colspan="6"></td>
                </tr>
            </tfoot>
        @endif
    </table>

    @php
        $sig = $signatures ?? [];
        $prepName = $sig['prepared']['name'] ?? null;
        $prepDate = $sig['prepared']['date'] ?? null;
        $verName = $sig['verified']['name'] ?? null;
        $verDate = $sig['verified']['date'] ?? null;
        $appName = $sig['approved']['name'] ?? null;
        $appDate = $sig['approved']['date'] ?? null;
    @endphp
    <table class="sign">
        <tr>
            <td>
                <div>Prepared By,</div>
                <div class="sign-line"></div>
                <div><strong>{{ $prepName ?: 'F&B / Steward Staff' }}</strong></div>
                <div style="font-size: 7px; color: #64748B;">F&amp;B / Steward Staff{{ $prepDate ? " · {$prepDate}" : '' }}</div>
            </td>
            <td>
                <div>Verified By,</div>
                <div class="sign-line"></div>
                <div><strong>{{ $verName ?: 'Head of Department (HOD F&B)' }}</strong></div>
                <div style="font-size: 7px; color: #64748B;">
                    @if ($verName)
                        Head of Department (HOD F&amp;B){{ $verDate ? " · Disetujui {$verDate}" : '' }}
                    @else
                        (Belum diverifikasi HOD)
                    @endif
                </div>
            </td>
            <td>
                <div>Approved By,</div>
                <div class="sign-line"></div>
                <div><strong>{{ $appName ?: 'General Manager' }}</strong></div>
                <div style="font-size: 7px; color: #64748B;">
                    @if ($appName)
                        General Manager{{ $appDate ? " · Final {$appDate}" : '' }}
                    @else
                        (Menunggu persetujuan GM)
                    @endif
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
