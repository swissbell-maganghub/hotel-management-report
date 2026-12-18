<!DOCTYPE html>
<html lang="{{ $locale ?? 'id' }}">
<head>
    <meta charset="UTF-8">
    <title>{{ $upload->report_type->label($locale ?? 'id') }} — {{ $slot }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #0f172a; margin: 16px; }
        .header { border-bottom: 2px solid #091a2b; padding-bottom: 8px; margin-bottom: 12px; }
        .brand { font-size: 9px; text-transform: uppercase; letter-spacing: 1px; color: #8c6d2e; font-weight: bold; }
        h1 { font-size: 15px; margin: 3px 0; color: #091a2b; }
        h2 { font-size: 11px; margin: 12px 0 6px; color: #091a2b; text-transform: uppercase; letter-spacing: 0.5px; }
        .meta { font-size: 9px; color: #475569; }
        .badge { display: inline-block; padding: 2px 6px; border-radius: 4px; font-size: 8px; font-weight: bold; }
        .badge-ok { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .badge-warn { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.kpi td { border: 1px solid #cbd5e1; padding: 6px 8px; width: 25%; vertical-align: top; }
        .kpi-label { font-size: 8px; color: #64748b; text-transform: uppercase; }
        .kpi-val { font-size: 12px; font-weight: bold; color: #091a2b; margin-top: 2px; }
        table.data th { background: #091a2b; color: #ffffff; padding: 5px 6px; text-align: left; font-size: 8.5px; }
        table.data td { border-bottom: 1px solid #e2e8f0; padding: 4px 6px; font-size: 8.5px; }
        table.data th.num, table.data td.num { text-align: right; white-space: nowrap; }
        tr.sub td { background: #f8fafc; font-weight: bold; }
        tr.grand td { background: #eef2f6; font-weight: bold; border-top: 1.5px solid #091a2b; }
        .muted { color: #64748b; }
        .pos { color: #047857; font-weight: bold; }
        .neg { color: #be123c; font-weight: bold; }
    </style>
</head>
<body>
@php
    $isEn = ($locale ?? 'id') === 'en';
    $type = $upload->report_type;
    $layout = $type->layout();
    $num = fn ($v, int $d = 0) => number_format((float) $v, $d, ',', '.');
    $rp = fn ($v) => 'Rp '.$num($v);
    $figure = fn (?float $v, string $unit) => $v === null ? '–' : match ($unit) {
        'money' => $rp($v),
        'percent' => $num($v, 2).'%',
        default => $num($v),
    };
    $stats = $type->highlights($upload->parsed_summary ?? [], $locale ?? 'id');
@endphp

<div class="header">
    <div class="brand">Swiss-Belhotel Waterfront Makassar &bull; PMS Management Report</div>
    <h1>{{ $type->label($locale ?? 'id') }} — {{ $slot }}</h1>
    <div class="meta">
        File: {{ $upload->original_filename }} (v{{ $upload->version }}) &bull;
        Status: {{ $upload->status->label($locale ?? 'id') }} &bull;
        {{ $isEn ? 'Uploaded by' : 'Diunggah' }}: {{ $upload->uploader?->name ?? '-' }} &bull;
        {{ $isEn ? 'Printed' : 'Dicetak' }}: {{ now()->timezone('Asia/Makassar')->format('d M Y H:i') }} WITA
        @if (! empty($validation) && ($validation['checked_count'] ?? 0) > 0)
            &bull;
            <span class="badge {{ ($validation['status'] ?? '') === 'matched' ? 'badge-ok' : 'badge-warn' }}">
                {{ ($validation['status'] ?? '') === 'matched'
                    ? ($isEn ? 'Data Validated' : 'Data Valid')
                    : ($isEn ? 'Variance Detected' : 'Selisih Terdeteksi') }}
            </span>
        @endif
    </div>
</div>

@if (! empty($stats))
    <table class="kpi">
        <tr>
            @foreach ($stats as $s)
                <td>
                    <div class="kpi-label">{{ $s['label'] }}</div>
                    <div class="kpi-val">{{ $s['value'] }}</div>
                </td>
            @endforeach
        </tr>
    </table>
@endif

@if (! empty($budgetRows))
    <h2>{{ $isEn ? 'Performance Detail (Actual vs Target / MoM / YoY)' : 'Rincian Kinerja (Aktual vs Target / Bulan Lalu / Tahun Lalu)' }}</h2>
    <table class="data">
        <thead>
            <tr>
                <th>{{ $isEn ? 'Indicator' : 'Indikator' }}</th>
                <th class="num">{{ $isEn ? 'Actual (MTD)' : 'Aktual (MTD)' }}</th>
                <th class="num">{{ $isEn ? 'Target / Budget' : 'Target / Budget' }}</th>
                <th class="num">Var %</th>
                <th class="num">{{ $isEn ? 'vs Prev Month (MoM)' : 'vs Bulan Lalu (MoM)' }}</th>
                <th class="num">{{ $isEn ? 'vs Last Year (YoY)' : 'vs Tahun Lalu (YoY)' }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($budgetRows as $row)
                <tr>
                    <td>{{ $row['label'] }}</td>
                    <td class="num"><strong>{{ $figure($row['actual'], $row['unit']) }}</strong></td>
                    <td class="num">{{ $figure($row['budget'], $row['unit']) }}</td>
                    <td class="num {{ ($row['variance'] ?? 0) < 0 ? 'neg' : (($row['variance'] ?? 0) > 0 ? 'pos' : 'muted') }}">
                        {{ $row['variance'] !== null ? $num($row['variance'], 2).'%' : '–' }}
                    </td>
                    <td class="num {{ ($row['mom_pct'] ?? 0) < 0 ? 'neg' : (($row['mom_pct'] ?? 0) > 0 ? 'pos' : 'muted') }}">
                        {{ $row['mom_pct'] !== null ? (($row['mom_pct'] > 0 ? '+' : '').$num($row['mom_pct'], 1).'%') : '–' }}
                    </td>
                    <td class="num {{ ($row['yoy_pct'] ?? 0) < 0 ? 'neg' : (($row['yoy_pct'] ?? 0) > 0 ? 'pos' : 'muted') }}">
                        {{ $row['yoy_pct'] !== null ? (($row['yoy_pct'] > 0 ? '+' : '').$num($row['yoy_pct'], 1).'%') : '–' }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<h2>{{ $isEn ? 'Report Detail' : 'Rincian Data Laporan' }}</h2>
@if ($layout === 'receiving')
    <table class="data">
        <thead>
            <tr>
                <th>{{ $isEn ? 'Date' : 'Tanggal' }}</th>
                <th>{{ $isEn ? 'Document' : 'Dokumen' }}</th>
                <th>Supplier</th>
                <th>Item</th>
                <th class="num">Qty</th>
                <th class="num">{{ $isEn ? 'Amount (Rp)' : 'Nilai (Rp)' }}</th>
            </tr>
        </thead>
        <tbody>
            @php $flatCount = 0; @endphp
            @forelse ($documents ?? [] as $docLines)
                @foreach ($docLines as $line)
                    @php $flatCount++; @endphp
                    <tr>
                        <td>{{ $line->document_date?->format('d M Y') }}</td>
                        <td>{{ $line->document_number }}</td>
                        <td>{{ $line->supplier_name }}</td>
                        <td>{{ $line->item_name }}</td>
                        <td class="num">{{ $num($line->quantity, 2) }} {{ $line->unit_l ?? $line->unit_f }}</td>
                        <td class="num">{{ $rp($line->amount) }}</td>
                    </tr>
                @endforeach
            @empty
                <tr><td colspan="6" style="text-align:center;" class="muted">{{ $isEn ? 'No data rows.' : 'Belum ada baris data.' }}</td></tr>
            @endforelse
        </tbody>
    </table>
@elseif ($layout === 'forecast')
    <table class="data">
        <thead>
            <tr>
                <th>{{ $isEn ? 'Date' : 'Tanggal' }}</th>
                <th class="num">Avail</th>
                <th class="num">Room Sold</th>
                <th class="num">Occ %</th>
                <th class="num">ARR</th>
                <th class="num">Net Room Revenue</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($forecastRows ?? [] as $r)
                <tr>
                    <td>{{ $r->forecast_date?->format('d M Y') }}</td>
                    <td class="num">{{ $num($r->available_room) }}</td>
                    <td class="num">{{ $num($r->room_sold) }}</td>
                    <td class="num">{{ $num($r->occ_exc_pct, 2) }}%</td>
                    <td class="num">{{ $rp($r->avg_room_rate) }}</td>
                    <td class="num">{{ $rp($r->net_room_revenue) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center;" class="muted">{{ $isEn ? 'No data rows.' : 'Belum ada baris data.' }}</td></tr>
            @endforelse
        </tbody>
    </table>
@elseif ($layout === 'market_segment')
    <table class="data">
        <thead>
            <tr>
                <th>Code</th>
                <th>Segment</th>
                <th>Group</th>
                <th class="num">MTD Nights</th>
                <th class="num">MTD Pax</th>
                <th class="num">MTD Room Revenue</th>
                <th class="num">YTD Nights</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($marketSegments ?? [] as $s)
                <tr>
                    <td>{{ $s->segment_code }}</td>
                    <td>{{ $s->segment_name }}</td>
                    <td>{{ $s->group_name ?? '–' }}</td>
                    <td class="num">{{ $num($s->mtd_room_nights) }}</td>
                    <td class="num">{{ $num($s->mtd_pax) }}</td>
                    <td class="num">{{ $rp($s->mtd_room_revenue) }}</td>
                    <td class="num">{{ $num($s->ytd_room_nights) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center;" class="muted">{{ $isEn ? 'No data rows.' : 'Belum ada baris data.' }}</td></tr>
            @endforelse
        </tbody>
    </table>
@elseif ($layout === 'fnb_sales')
    <table class="data">
        <thead>
            <tr>
                <th>Outlet / Shift</th>
                <th class="num">Gross Sales</th>
                <th class="num">Food</th>
                <th class="num">Beverage</th>
                <th class="num">Covers</th>
                <th class="num">Bills</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($fnbRows ?? [] as $r)
                <tr class="{{ $r->row_type === 'grand_total' ? 'grand' : ($r->row_type === 'subtotal' ? 'sub' : '') }}">
                    <td>{{ $r->row_type === 'detail' ? ($r->outlet_name.' — '.$r->meal_period) : ($r->row_type === 'subtotal' ? 'Total '.$r->outlet_name : 'Grand Total') }}</td>
                    <td class="num">{{ $rp($r->gross_sales) }}</td>
                    <td class="num">{{ $rp($r->food_sales) }}</td>
                    <td class="num">{{ $rp($r->beverage_sales) }}</td>
                    <td class="num">{{ $num($r->covers) }}</td>
                    <td class="num">{{ $num($r->bills) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center;" class="muted">{{ $isEn ? 'No data rows.' : 'Belum ada baris data.' }}</td></tr>
            @endforelse
        </tbody>
    </table>
@elseif ($layout === 'pnl_combine')
    @php $pPrefix = ($pnlScope ?? 'mtd') === 'ytd' ? 'ytd' : 'mtd'; @endphp
    <table class="data">
        <thead>
            <tr>
                <th>{{ $isEn ? 'Description' : 'Deskripsi' }} ({{ strtoupper($pPrefix) }})</th>
                <th class="num">Actual</th>
                <th class="num">Budget</th>
                <th class="num">Var %</th>
                <th class="num">Last Year</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($pnlRows ?? [] as $r)
                <tr class="{{ $r->row_type === 'grand_total' ? 'grand' : ($r->row_type === 'subtotal' ? 'sub' : '') }}">
                    <td>{{ $r->description }}</td>
                    <td class="num">{{ $r->{$pPrefix.'_actual'} === null ? '–' : $num($r->{$pPrefix.'_actual'}, 2) }}</td>
                    <td class="num">{{ $r->{$pPrefix.'_budget'} === null ? '–' : $num($r->{$pPrefix.'_budget'}, 2) }}</td>
                    <td class="num">{{ $r->{$pPrefix.'_variance_pct'} === null ? '–' : $num($r->{$pPrefix.'_variance_pct'}, 2).'%' }}</td>
                    <td class="num">{{ $r->{$pPrefix.'_last_year'} === null ? '–' : $num($r->{$pPrefix.'_last_year'}, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" style="text-align:center;" class="muted">{{ $isEn ? 'No data rows.' : 'Belum ada baris data.' }}</td></tr>
            @endforelse
        </tbody>
    </table>
@else
    <table class="data">
        <thead>
            <tr>
                <th>{{ $isEn ? 'Section' : 'Bagian' }}</th>
                <th>{{ $isEn ? 'Description' : 'Deskripsi' }}</th>
                <th class="num">{{ $isEn ? 'Today' : 'Hari Ini' }}</th>
                <th class="num">MTD Actual</th>
                <th class="num">MTD Budget</th>
                <th class="num">YTD Actual</th>
                <th class="num">YTD Budget</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($metrics ?? [] as $m)
                <tr class="{{ $m->row_type->value === 'grand_total' ? 'grand' : ($m->row_type->value === 'subtotal' ? 'sub' : '') }}">
                    <td>{{ $m->section }}</td>
                    <td>{{ $m->metric_label }}</td>
                    <td class="num">{{ $m->today_val === null ? '–' : $num($m->today_val, 2) }}</td>
                    <td class="num">{{ $m->mtd_val === null ? '–' : $num($m->mtd_val, 2) }}</td>
                    <td class="num">{{ $m->mtd_budget === null ? '–' : $num($m->mtd_budget, 2) }}</td>
                    <td class="num">{{ $m->ytd_val === null ? '–' : $num($m->ytd_val, 2) }}</td>
                    <td class="num">{{ $m->ytd_budget === null ? '–' : $num($m->ytd_budget, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center;" class="muted">{{ $isEn ? 'No data rows.' : 'Belum ada baris data.' }}</td></tr>
            @endforelse
        </tbody>
    </table>
@endif
</body>
</html>
