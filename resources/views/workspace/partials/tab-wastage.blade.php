{{-- [WASTAGE-REPORT] NEW FILE: Dashboard & Input Data Wastage Report --}}
@php
    $isEn = $locale === 'en';
    $currentReport = $activeWastageReport;
    $wasteFields = \App\Models\WastageRecord::WASTE_FIELDS;
    $thCls = 'px-2 py-2 border border-slate-200 text-center align-middle text-[11px] font-bold text-navy';
    $tdCls = 'px-2 py-2 border border-slate-200 text-right font-mono-num text-xs';

    // [WASTAGE-REPORT] Helper 12 bulan Masehi & label periode
    $masehiMonthNames = $isEn
        ? [1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December']
        : [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];

    $formatPeriodLabel = function (string $ym) use ($masehiMonthNames): string {
        $parts = explode('-', $ym);
        if (count($parts) !== 2) {
            return $ym;
        }
        $mNum = (int) $parts[1];

        return ($masehiMonthNames[$mNum] ?? $parts[1]) . ' ' . $parts[0];
    };

    $selectedPeriodLabel = $formatPeriodLabel($wastageSelectedPeriod);
    $wastageSearchDate = $wastageSearchDate ?? null;
    $wastageRange = $wastageRange ?? 'month';
    $wastageView = in_array(($wastageView ?? 'day'), ['day', 'month', 'year'], true) ? $wastageView : 'day';
    $selectedYearLabel = substr($wastageSelectedPeriod, 0, 4);
    $searchDateLabel = $wastageSearchDate
        ? \Carbon\Carbon::createFromFormat('Y-m-d', $wastageSearchDate)->locale($isEn ? 'en' : 'id')->translatedFormat('d M Y')
        : null;
    $kpiScopeLabel = match (true) {
        $searchDateLabel !== null => $searchDateLabel,
        $wastageRange === 'last7' => ($isEn ? "Last 7 Days ({$selectedPeriodLabel})" : "7 Hari Terakhir ({$selectedPeriodLabel})"),
        $wastageRange === 'last30' => ($isEn ? "Last 30 Days ({$selectedPeriodLabel})" : "30 Hari Terakhir ({$selectedPeriodLabel})"),
        $wastageRange === 'all' => ($isEn ? "Year {$selectedYearLabel}" : "Tahun {$selectedYearLabel}"),
        default => $selectedPeriodLabel,
    };
@endphp

<div class="space-y-5">
    {{-- Alert Flash Message & Validasi Error --}}
    @if (session('status'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold flex items-center justify-between">
            <span>{{ session('status') }}</span>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-600 hover:text-emerald-900 cursor-pointer">&times;</button>
        </div>
    @endif
    @if ($errors->any())
        <div id="wastage-validation-errors" class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-crimson-dark text-xs font-semibold flex items-start justify-between gap-3">
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $errMsg)
                    <li>{{ $errMsg }}</li>
                @endforeach
            </ul>
            <button type="button" onclick="this.parentElement.remove()" class="text-rose-500 hover:text-crimson-dark shrink-0 cursor-pointer">&times;</button>
        </div>
    @endif

    {{-- [WASTAGE-REPORT] Header & Sub-Navigasi (Tata letak rapi & sejajar) --}}
    <div class="bg-white border border-slate-200/80 rounded-2xl p-5 shadow-[0_1px_3px_rgba(15,23,42,0.04)] space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="min-w-0 space-y-1.5">
                <span class="inline-flex items-center whitespace-nowrap px-2.5 py-0.5 rounded-md bg-teal/10 text-teal font-mono-num text-[11px] font-bold uppercase tracking-wider">
                    F&amp;B &bull; WASTAGE REPORT
                </span>
                <h2 class="text-lg sm:text-xl font-heading font-extrabold text-navy tracking-tight leading-snug">
                    {{ $isEn ? 'Food Waste Management Dashboard' : 'Dashboard Laporan Food Waste' }}
                </h2>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <a href="{{ route('wastage.template') }}"
                    class="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-xl text-xs font-semibold border border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100 transition cursor-pointer whitespace-nowrap"
                    title="{{ $isEn ? 'Download sample Excel template' : 'Unduh Template Excel Harian' }}">
                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    <span>{{ $isEn ? 'Excel Template' : 'Unduh Template' }}</span>
                </a>

                @if ($canModifyWastage)
                    <button type="button" onclick="window.openWastageUpload ? window.openWastageUpload() : document.getElementById('wastage-import-modal').showModal()"
                        class="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-xl text-xs font-semibold bg-navy hover:bg-navy-light text-white transition cursor-pointer whitespace-nowrap">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l4-4m0 0l4 4m-4-4v12"/></svg>
                        <span>{{ $isEn ? 'Upload Excel' : 'Unggah File' }}</span>
                    </button>
                @endif
            </div>
        </div>

        {{-- Pencarian Tanggal & Detail Metadata Aktif --}}
        @if ($wastageReports->isNotEmpty() || $currentReport || ! empty($wastageSearchDate))
            <div class="pt-4 border-t border-slate-100 space-y-3">
                @if ($wastageReports->isNotEmpty() || ! empty($wastageSearchDate))
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                        <form method="GET" action="{{ route('workspace.index') }}" class="flex flex-wrap items-center gap-2">
                            <input type="hidden" name="tab" value="wastage">
                            <label for="wastage-date-search" class="text-xs text-slate-500 font-semibold whitespace-nowrap">
                                {{ $isEn ? 'Search Date:' : 'Cari Tanggal:' }}
                            </label>
                            <div class="inline-flex items-center gap-1.5">
                                <input type="date" id="wastage-date-search" name="search_date" value="{{ $wastageSearchDate ?? '' }}"
                                    class="h-9 px-3 text-xs font-mono-num rounded-xl border border-slate-200 bg-white text-navy focus:outline-none focus:ring-2 focus:ring-teal/30 focus:border-teal">
                                <button type="submit"
                                    class="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-xl bg-teal hover:bg-teal-light text-white text-xs font-semibold transition cursor-pointer whitespace-nowrap">
                                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/></svg>
                                    <span>{{ $isEn ? 'Search' : 'Cari' }}</span>
                                </button>
                                @if (! empty($wastageSearchDate))
                                    <a href="{{ route('workspace.index', ['tab' => 'wastage', 'period' => $wastageSelectedPeriod]) }}"
                                        id="wastage-date-search-reset"
                                        class="inline-flex items-center h-9 px-3 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-semibold text-slate-600 transition whitespace-nowrap">
                                        {{ $isEn ? 'Reset' : 'Reset' }}
                                    </a>
                                @endif
                            </div>
                        </form>
                    </div>
                @endif

                @if ($currentReport)
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-12 gap-2.5">
                        <div class="lg:col-span-2 px-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                            <span class="block text-[10px] font-semibold text-slate-400 uppercase tracking-wider">{{ $isEn ? 'Report Code' : 'Kode Laporan' }}</span>
                            <span class="block font-heading font-bold text-navy font-mono-num text-xs truncate" title="{{ $currentReport->report_code }}">
                                {{ $currentReport->report_code }}
                            </span>
                        </div>
                        <div class="lg:col-span-2 px-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                            <span class="block text-[10px] font-semibold text-slate-400 uppercase tracking-wider">{{ $isEn ? 'Period' : 'Periode Laporan' }}</span>
                            <span class="block font-heading font-bold text-navy font-mono-num text-xs truncate">
                                {{ $currentReport->period_month }}
                            </span>
                        </div>
                        <div class="lg:col-span-2 px-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                            <span class="block text-[10px] font-semibold text-slate-400 uppercase tracking-wider">{{ $isEn ? 'Imported By' : 'Diimpor Oleh' }}</span>
                            <span class="block font-bold text-navy text-xs truncate" title="{{ $currentReport->importer?->name ?? 'System' }}">
                                {{ $currentReport->importer?->name ?? 'Manual System' }}
                            </span>
                        </div>
                        <div class="lg:col-span-3 px-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                            <span class="block text-[10px] font-semibold text-slate-400 uppercase tracking-wider">{{ $isEn ? 'Source File' : 'Nama File Sumber' }}</span>
                            <span class="block font-bold text-navy text-xs truncate" title="{{ $currentReport->original_filename ?? 'Input Manual' }}">
                                {{ $currentReport->original_filename ?? 'Input Manual' }}
                            </span>
                        </div>
                        <div class="lg:col-span-2 px-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                            <span class="block text-[10px] font-semibold text-slate-400 uppercase tracking-wider">{{ $isEn ? 'Import Date' : 'Tanggal Impor' }}</span>
                            <span class="block font-bold font-mono-num text-navy text-xs truncate">
                                {{ $currentReport->imported_at ? $currentReport->imported_at->copy()->timezone('Asia/Makassar')->format('d M Y H:i') : $currentReport->created_at->copy()->timezone('Asia/Makassar')->format('d M Y') }}
                            </span>
                        </div>
                        <div class="lg:col-span-1 px-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                            <span class="block text-[10px] font-semibold text-slate-400 uppercase tracking-wider">{{ $isEn ? 'Records' : 'Jumlah Hari' }}</span>
                            <span class="block font-heading font-bold text-navy font-mono-num text-xs truncate">
                                {{ $currentReport->records->count() }} {{ $isEn ? 'd' : 'hari' }}
                            </span>
                        </div>
                    </div>
                @endif
            </div>
        @endif

        {{-- [WASTAGE-REPORT] Ringkasan status pembaruan data harian seperti POMEC --}}
        @php
            $latestWastageDate = $wastageReports->flatMap->records->max('record_date');
        @endphp
        <div id="wastage-freshness" class="flex flex-wrap items-center gap-x-4 gap-y-1.5 pt-3 border-t border-slate-100 text-[11px] text-slate-500">
            <span class="font-semibold text-navy">
                {{ $isEn ? 'Latest daily record:' : 'Data harian terakhir:' }}
                <span class="font-mono-num text-teal">
                    {{ $latestWastageDate ? \Carbon\Carbon::parse($latestWastageDate)->locale($isEn ? 'en' : 'id')->translatedFormat('d M Y') : ($isEn ? 'No data yet' : 'Belum ada data') }}
                </span>
            </span>
            <span class="text-slate-300">&bull;</span>
            <span>
                {{ $kpiScopeLabel }}:
                <strong class="font-mono-num text-navy">{{ $wastageDailyRecords->count() }}</strong> {{ $isEn ? 'days recorded' : 'hari tercatat' }}
            </span>
            <span id="wastage-queue-pills" class="flex flex-wrap gap-1.5 ml-auto"></span>
        </div>
    </div>

    {{-- [WASTAGE-REPORT] KPI Cards: Total Wastage (KG), Total Cover, KG per Cover (sinkron dengan tanggal cari / bulan terpilih) --}}
    @php
        $kpiHasDailyRows = $wastageDailyRecords->isNotEmpty();
        $kpiFallbackMonth = empty($wastageSearchDate) && $wastageRange === 'month' && $currentReport && $currentReport->period_month === $wastageSelectedPeriod;
        $kpiKg = $kpiHasDailyRows
            ? (float) $wastageDailyRecords->sum('total_kg')
            : ($kpiFallbackMonth ? (float) $currentReport->total_wastage_kg : 0.0);
        $kpiCover = $kpiHasDailyRows
            ? (int) $wastageDailyRecords->sum('covers')
            : ($kpiFallbackMonth ? (int) $currentReport->total_cover : 0);
        $kpiRatio = $kpiCover > 0 ? round($kpiKg / $kpiCover, 4) : 0.0;
        $kpiLastRecord = $wastageDailyRecords->last();
        $kpiYtdKg = ($kpiLastRecord && (float) $kpiLastRecord->ytd_kg > 0)
            ? (float) $kpiLastRecord->ytd_kg
            : ($kpiFallbackMonth ? (float) $currentReport->ytd_kg : $kpiKg);
        $kpiYtdCover = ($kpiLastRecord && (int) $kpiLastRecord->ytd_cover > 0)
            ? (int) $kpiLastRecord->ytd_cover
            : ($kpiFallbackMonth ? (int) $currentReport->ytd_cover : $kpiCover);
    @endphp
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        {{-- Total Wastage KG --}}
        <div class="bg-white border border-slate-200/80 rounded-2xl p-5 shadow-[0_1px_3px_rgba(15,23,42,0.04)] flex flex-col justify-between gap-3">
            <div class="space-y-2">
                <div class="flex items-center justify-between text-slate-500 text-xs font-medium gap-2">
                    <span class="truncate">{{ $isEn ? 'Total Wastage' : 'Total Wastage' }} ({{ $kpiScopeLabel }})</span>
                    <span class="w-8 h-8 rounded-xl bg-amber-50 text-amber-700 flex items-center justify-center font-bold text-xs shrink-0">KG</span>
                </div>
                <div class="flex items-baseline gap-1.5">
                    <span class="text-2xl font-heading font-extrabold font-mono-num text-navy">
                        {{ number_format($kpiKg, 2, ',', '.') }}
                    </span>
                    <span class="text-xs font-medium text-slate-500">KG</span>
                </div>
            </div>
            <div class="pt-2 border-t border-slate-100 text-[11px] text-slate-400 font-mono-num">
                {{ ($kpiHasDailyRows || $kpiFallbackMonth) ? 'YTD: ' . number_format($kpiYtdKg, 2, ',', '.') . ' KG' : $kpiScopeLabel }}
            </div>
        </div>

        {{-- Total Cover --}}
        <div class="bg-white border border-slate-200/80 rounded-2xl p-5 shadow-[0_1px_3px_rgba(15,23,42,0.04)] flex flex-col justify-between gap-3">
            <div class="space-y-2">
                <div class="flex items-center justify-between text-slate-500 text-xs font-medium gap-2">
                    <span class="truncate">{{ $isEn ? 'Total Cover' : 'Total Cover Tamu' }}</span>
                    <span class="w-8 h-8 rounded-xl bg-teal/10 text-teal flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    </span>
                </div>
                <div class="flex items-baseline gap-1.5">
                    <span class="text-2xl font-heading font-extrabold font-mono-num text-navy">
                        {{ number_format($kpiCover, 0, ',', '.') }}
                    </span>
                    <span class="text-xs font-medium text-slate-500">Covers</span>
                </div>
            </div>
            <div class="pt-2 border-t border-slate-100 text-[11px] text-slate-400 font-mono-num">
                {{ ($kpiHasDailyRows || $kpiFallbackMonth) ? 'YTD Cover: ' . number_format($kpiYtdCover, 0, ',', '.') : $kpiScopeLabel }}
            </div>
        </div>

        {{-- KG per Cover --}}
        <div class="bg-white border border-slate-200/80 rounded-2xl p-5 shadow-[0_1px_3px_rgba(15,23,42,0.04)] flex flex-col justify-between gap-3">
            <div class="space-y-2">
                <div class="flex items-center justify-between text-slate-500 text-xs font-medium gap-2">
                    <span class="truncate">{{ $isEn ? 'KG / Cover Ratio' : 'Rasio KG / Cover' }}</span>
                    <span class="w-8 h-8 rounded-xl bg-cyan-50 text-teal flex items-center justify-center font-bold text-xs shrink-0">&empty;</span>
                </div>
                <div class="flex items-baseline gap-1.5">
                    <span class="text-2xl font-heading font-extrabold font-mono-num text-teal">
                        {{ number_format($kpiRatio, 4, ',', '.') }}
                    </span>
                    <span class="text-xs font-medium text-slate-500">KG/Cov</span>
                </div>
            </div>
            <div class="pt-2 border-t border-slate-100 text-[11px] text-slate-400">
                @php
                    $grams = $kpiRatio * 1000;
                @endphp
                &asymp; {{ number_format($grams, 1, ',', '.') }} gram per tamu
            </div>
        </div>

        {{-- Total Laporan / Status Impor --}}
        <div class="bg-white border border-slate-200/80 rounded-2xl p-5 shadow-[0_1px_3px_rgba(15,23,42,0.04)] flex flex-col justify-between gap-3">
            <div class="space-y-2">
                <div class="flex items-center justify-between text-slate-500 text-xs font-medium gap-2">
                    <span class="truncate">{{ $isEn ? 'Database Records' : 'Total Batch Laporan' }}</span>
                    <span class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    </span>
                </div>
                <div class="flex items-baseline gap-1.5">
                    <span class="text-2xl font-heading font-extrabold font-mono-num text-navy">
                        {{ $wastageReports->count() }}
                    </span>
                    <span class="text-xs font-medium text-slate-500">{{ $isEn ? 'reports' : 'periode' }}</span>
                </div>
            </div>
            <div class="pt-2 border-t border-slate-100 text-[11px] text-emerald-700 font-medium">
                Data terintegrasi Food Waste F&amp;B
            </div>
        </div>
    </div>

    {{-- [WASTAGE-REPORT] Bar Navigasi Halaman Hari, Bulan, Tahun bergaya POMEC Control --}}
    <div class="@container">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div role="group" aria-label="{{ $isEn ? 'Wastage Report View' : 'Tampilan Wastage Report' }}" class="flex gap-1 max-w-full overflow-x-auto p-1 rounded-xl bg-slate-100">
                @foreach ([
                    'day' => $isEn ? 'Day' : 'Hari',
                    'month' => $isEn ? 'Month' : 'Bulan',
                    'year' => $isEn ? 'Year' : 'Tahun',
                ] as $vKey => $vLabel)
                    <button type="button"
                        data-wastage-view="{{ $vKey }}"
                        aria-pressed="{{ $wastageView === $vKey ? 'true' : 'false' }}"
                        class="wastage-view-tab px-3.5 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap text-slate-500 hover:text-navy aria-pressed:bg-teal aria-pressed:!text-white transition cursor-pointer">{{ $vLabel }}</button>
                @endforeach
            </div>
            <div id="wastage-view-subtitle" class="text-xs font-medium text-slate-500">
                @if ($wastageView === 'month')
                    {{ $isEn ? "Monthly analytics & summary — Year {$selectedYearLabel}" : "Grafik & rekap bulanan — Tahun {$selectedYearLabel}" }}
                @elseif ($wastageView === 'year')
                    {{ $isEn ? 'Yearly analytics, YTD & multi-year comparison' : 'Grafik tahunan, evaluasi YTD & perbandingan antar tahun' }}
                @else
                    {{ $isEn ? "Daily analytics & Excel table — {$kpiScopeLabel}" : "Grafik & tabel harian — {$kpiScopeLabel}" }}
                @endif
            </div>
        </div>
    </div>

    {{-- [WASTAGE-REPORT] Tabel Tunggal Sesuai Template Excel (bersih tanpa warna latar) --}}
    @php
        $fmtVal = fn ($v): string => fmod((float) $v, 1.0) == 0.0
            ? number_format((float) $v, 0, ',', '.')
            : number_format((float) $v, 1, ',', '.');
        $totalRowKg = (float) $wastageDailyRecords->sum('total_kg');
        $totalRowCover = (int) $wastageDailyRecords->sum('covers');
        $totalRowRatio = $totalRowCover > 0 ? ($totalRowKg / $totalRowCover) : 0.0;
    @endphp
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_1px_3px_rgba(15,23,42,0.04)] overflow-hidden space-y-4 p-5">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 border-b border-slate-100 pb-3">
            <div>
                <h3 id="wastage-table-card-title"
                    data-title-day="{{ ($isEn ? 'Food Waste Report Table' : 'Tabel Laporan Food Waste') . ' — ' . $kpiScopeLabel }}"
                    data-title-month="{{ ($isEn ? 'Monthly Food Waste Summary' : 'Rekap Food Waste Bulanan') . ' — ' . ($isEn ? "Year {$selectedYearLabel}" : "Tahun {$selectedYearLabel}") }}"
                    data-title-year="{{ $isEn ? 'Yearly Food Waste Summary' : 'Rekap Food Waste Tahunan' }}"
                    class="text-base font-heading font-bold text-navy">
                    @if ($wastageView === 'month')
                        {{ $isEn ? "Monthly Food Waste Summary — Year {$selectedYearLabel}" : "Rekap Food Waste Bulanan — Tahun {$selectedYearLabel}" }}
                    @elseif ($wastageView === 'year')
                        {{ $isEn ? 'Yearly Food Waste Summary' : 'Rekap Food Waste Tahunan' }}
                    @else
                        {{ $isEn ? 'Food Waste Report Table' : 'Tabel Laporan Food Waste' }} &mdash; {{ $kpiScopeLabel }}
                    @endif
                </h3>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                {{-- [WASTAGE-REPORT] Filter Periode Bulan Masehi --}}
                <form method="GET" action="{{ route('workspace.index') }}" class="inline-flex items-center gap-1.5">
                    <input type="hidden" name="tab" value="wastage">
                    <input type="hidden" name="view" id="wastage-period-view-input" value="{{ $wastageView }}">
                    <label for="wastage-period-filter" class="text-xs text-slate-500 font-medium">
                        {{ $isEn ? 'Month:' : 'Periode Bulan:' }}
                    </label>
                    <select name="period" id="wastage-period-filter" onchange="this.form.submit()"
                        class="h-8.5 px-2.5 text-xs font-semibold rounded-xl border border-slate-200 bg-white text-navy focus:outline-none focus:ring-2 focus:ring-teal/30 focus:border-teal">
                        @foreach ($wastageAvailableYears as $yr)
                            @if ($wastageAvailableYears->count() > 1)
                                <optgroup label="{{ $isEn ? "Year {$yr}" : "Tahun {$yr}" }}">
                            @endif
                            @for ($mNum = 1; $mNum <= 12; $mNum++)
                                @php
                                    $pKey = sprintf('%04d-%02d', (int) $yr, $mNum);
                                    $pDays = $wastagePeriodsWithData->get($pKey);
                                @endphp
                                <option value="{{ $pKey }}" {{ $wastageSelectedPeriod === $pKey ? 'selected' : '' }}>
                                    {{ $masehiMonthNames[$mNum] }} {{ $yr }}{{ $pDays !== null && $pDays > 0 ? " • ({$pDays} " . ($isEn ? 'days' : 'hari') . ')' : '' }}
                                </option>
                            @endfor
                            @if ($wastageAvailableYears->count() > 1)
                                </optgroup>
                            @endif
                        @endforeach
                    </select>
                </form>

                <div id="wastage-scope-badge"
                    data-day-label="Total: {{ $wastageDailyRecords->count() }} {{ $isEn ? 'days' : 'hari' }}"
                    class="text-xs font-mono-num text-slate-500 font-semibold px-2.5 py-1.5 bg-slate-50 border border-slate-200 rounded-xl">
                    Total: {{ $wastageDailyRecords->count() }} {{ $isEn ? 'days' : 'hari' }}
                </div>
                {{-- [WASTAGE-REPORT] Tombol tampil/sembunyikan grafik di dalam kartu tabel --}}
                <button type="button" id="wastage-charts-toggle"
                    class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-600 transition cursor-pointer whitespace-nowrap">
                    {{ $isEn ? 'Hide Charts' : 'Sembunyikan Grafik' }}
                </button>
                @if ($canModifyWastage)
                    <button type="button" onclick="document.getElementById('wastage-daily-input-panel').classList.toggle('hidden')"
                        class="px-3.5 py-1.5 rounded-xl border border-teal text-teal hover:bg-teal hover:text-white text-xs font-semibold transition cursor-pointer">
                        + {{ $isEn ? 'Add Daily Data' : 'Tambah Data Harian' }}
                    </button>
                @endif
            </div>
        </div>

        {{-- [WASTAGE-REPORT] Pill bulan Masehi aktif yang sedang dipilih (bulan lain disembunyikan) --}}
        @if ($wastagePeriodsWithData->has($wastageSelectedPeriod))
            @php
                $activePeriodDays = (int) $wastagePeriodsWithData->get($wastageSelectedPeriod, 0);
            @endphp
            <div class="flex flex-wrap items-center gap-1.5 text-xs">
                <span class="text-[11px] font-semibold text-slate-400 mr-1">
                    {{ $isEn ? 'Available Months:' : 'Bulan Terisi:' }}
                </span>
                <a href="{{ route('workspace.index', ['tab' => 'wastage', 'period' => $wastageSelectedPeriod]) }}"
                    class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl border text-xs font-semibold transition bg-navy text-white border-navy">
                    <span>{{ $selectedPeriodLabel }}</span>
                    <span class="font-mono-num text-[10px] text-slate-200">({{ $activePeriodDays }} {{ $isEn ? 'd' : 'hari' }})</span>
                </a>
            </div>
        @endif

        {{-- Form Input Baris Harian (Collapsible) --}}
        @if ($canModifyWastage)
            @php
                $hasDailyInputErrors = $errors->hasAny([
                    'period_month', 'record_date', 'record_code',
                    'buffet_lunch', 'buffet_dinner', 'buffet_gravity',
                    'prep_butcher', 'prep_main_kitchen', 'prep_pastry', 'prep_cold_kitchen',
                    'plate_waste', 'breakfast_cafe', 'covers', 'notes',
                ]);
                $defaultManualPeriod = old('period_month', $wastageSelectedPeriod);
                $fallbackManualDate = $wastageSelectedPeriod === date('Y-m') ? date('Y-m-d') : $wastageSelectedPeriod . '-01';
                $defaultManualDate = old('record_date', $fallbackManualDate);
                $defaultManualCode = 'WST-' . str_replace('-', '', $defaultManualDate) . '-001';
            @endphp
            <div id="wastage-daily-input-panel" class="{{ $hasDailyInputErrors ? '' : 'hidden' }} bg-slate-50/80 border border-slate-200 rounded-xl p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-navy uppercase tracking-wider">
                        {{ $isEn ? 'Input Daily Food Waste' : 'Form Input Data Harian' }} ({{ $selectedPeriodLabel }})
                    </span>
                    <button type="button" onclick="document.getElementById('wastage-daily-input-panel').classList.add('hidden')" class="text-slate-400 hover:text-navy text-xs cursor-pointer">&times; {{ $isEn ? 'Close' : 'Tutup' }}</button>
                </div>
                <form method="POST" action="{{ route('wastage.daily') }}" class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-6 gap-2.5 text-xs">
                    @csrf
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Periode Bulan</label>
                        <input type="month" id="wastage-manual-period" name="period_month" required value="{{ $defaultManualPeriod }}"
                            onchange="const d=document.getElementById('wastage-manual-date');if(d&&this.value&&!String(d.value).startsWith(this.value)){d.value=this.value+'-01';}"
                            class="w-full h-8 px-2 rounded-lg border border-slate-200 bg-white font-mono-num">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Tanggal (Date)</label>
                        <input type="date" id="wastage-manual-date" name="record_date" required value="{{ $defaultManualDate }}"
                            onchange="const p=document.getElementById('wastage-manual-period');const c=document.getElementById('wastage-manual-code');if(p&&this.value){p.value=String(this.value).slice(0,7);}if(c&&this.value){c.placeholder='Otomatis: WST-'+String(this.value).replace(/-/g,'')+'-001';}"
                            class="w-full h-8 px-2 rounded-lg border border-slate-200 bg-white font-mono-num">
                    </div>
                    <div>
                        <label for="wastage-manual-code" class="block text-[11px] font-semibold text-slate-600 mb-1">{{ $isEn ? 'Report ID (Optional)' : 'ID Laporan (Opsional)' }}</label>
                        <input type="text" id="wastage-manual-code" name="record_code" maxlength="50" pattern="[A-Za-z0-9._-]+"
                            value="{{ old('record_code', '') }}"
                            placeholder="Otomatis: {{ $defaultManualCode }}"
                            class="w-full h-8 px-2 rounded-lg border border-slate-200 bg-white font-mono-num">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Buffet Lunch</label>
                        <input type="number" step="0.01" min="0" name="buffet_lunch" value="{{ old('buffet_lunch', '') }}" placeholder="0" class="w-full h-8 px-2 rounded-lg border border-slate-200 bg-white font-mono-num">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Buffet Dinner</label>
                        <input type="number" step="0.01" min="0" name="buffet_dinner" value="{{ old('buffet_dinner', '') }}" placeholder="0" class="w-full h-8 px-2 rounded-lg border border-slate-200 bg-white font-mono-num">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Buffet Gravity</label>
                        <input type="number" step="0.01" min="0" name="buffet_gravity" value="{{ old('buffet_gravity', '') }}" placeholder="0" class="w-full h-8 px-2 rounded-lg border border-slate-200 bg-white font-mono-num">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Prep Butcher</label>
                        <input type="number" step="0.01" min="0" name="prep_butcher" value="{{ old('prep_butcher', '') }}" placeholder="0" class="w-full h-8 px-2 rounded-lg border border-slate-200 bg-white font-mono-num">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Prep Main Kitchen</label>
                        <input type="number" step="0.01" min="0" name="prep_main_kitchen" value="{{ old('prep_main_kitchen', '') }}" placeholder="0" class="w-full h-8 px-2 rounded-lg border border-slate-200 bg-white font-mono-num">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Prep Pastry</label>
                        <input type="number" step="0.01" min="0" name="prep_pastry" value="{{ old('prep_pastry', '') }}" placeholder="0" class="w-full h-8 px-2 rounded-lg border border-slate-200 bg-white font-mono-num">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Prep Cold Kitchen</label>
                        <input type="number" step="0.01" min="0" name="prep_cold_kitchen" value="{{ old('prep_cold_kitchen', '') }}" placeholder="0" class="w-full h-8 px-2 rounded-lg border border-slate-200 bg-white font-mono-num">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Plate Waste</label>
                        <input type="number" step="0.01" min="0" name="plate_waste" value="{{ old('plate_waste', '') }}" placeholder="0" class="w-full h-8 px-2 rounded-lg border border-slate-200 bg-white font-mono-num">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Breakfast Swiss</label>
                        <input type="number" step="0.01" min="0" name="breakfast_cafe" value="{{ old('breakfast_cafe', '') }}" placeholder="0" class="w-full h-8 px-2 rounded-lg border border-slate-200 bg-white font-mono-num">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Cover (Tamu)</label>
                        <input type="number" min="0" name="covers" required value="{{ old('covers', '') }}" placeholder="0" class="w-full h-8 px-2 rounded-lg border border-slate-200 bg-white font-mono-num">
                    </div>
                    <div class="col-span-2 sm:col-span-4 lg:col-span-6 flex justify-end gap-2 pt-2">
                        <button type="submit" class="px-4 py-2 rounded-xl bg-navy hover:bg-navy-light text-white text-xs font-semibold cursor-pointer">
                            {{ $isEn ? 'Save Row' : 'Simpan Baris Data' }}
                        </button>
                    </div>
                </form>
            </div>
        @endif

        {{-- [WASTAGE-REPORT] 3 Grafik Analisis (Harian lebar penuh di atas, Bulanan & Tahunan berdampingan) di dalam kartu tabel --}}
        <div id="wastage-charts-grid" class="grid grid-cols-1 xl:grid-cols-2 gap-4 pb-2 border-b border-slate-100">
            {{-- Card 1: Grafik Per Hari (Tampilan Hari) --}}
            <div data-wastage-panel="day" class="xl:col-span-2 bg-white border border-slate-200/80 rounded-xl p-4 space-y-3 {{ $wastageView === 'day' ? '' : 'hidden' }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 space-y-0.5">
                        <div class="text-xs font-semibold text-slate-500">{{ $isEn ? 'Daily Chart' : 'Grafik Per Hari' }}</div>
                        <p id="wastage-chart-daily-hero" class="text-2xl sm:text-3xl font-heading font-extrabold font-mono-num text-navy">-</p>
                        <p id="wastage-chart-daily-meta" class="text-xs text-slate-500">-</p>
                    </div>
                </div>
                <div class="relative h-60 w-full">
                    <canvas id="wastage-chart-daily"></canvas>
                    <div id="wastage-chart-daily-empty" class="hidden absolute inset-0 flex flex-col items-center justify-center text-center text-xs text-slate-400 px-4"></div>
                </div>
                <div id="wastage-chart-daily-legend" class="flex flex-wrap items-center gap-x-4 gap-y-1.5 pt-2 text-[11px] text-slate-500 border-t border-slate-100"></div>
            </div>

            {{-- Card 2: Grafik Per Bulan (Tampilan Bulan) --}}
            <div data-wastage-panel="month" class="bg-white border border-slate-200/80 rounded-xl p-4 space-y-3 {{ $wastageView === 'month' ? '' : 'hidden' }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 space-y-0.5">
                        <div class="text-xs font-semibold text-slate-500">{{ $isEn ? 'Monthly Chart' : 'Grafik Per Bulan' }}</div>
                        <p id="wastage-chart-monthly-hero" class="text-2xl font-heading font-extrabold font-mono-num text-navy">-</p>
                        <p id="wastage-chart-monthly-meta" class="text-xs text-slate-500">-</p>
                    </div>
                    <select id="wastage-chart-month-filter"
                        aria-label="{{ $isEn ? 'Select month for monthly chart' : 'Pilih bulan untuk grafik per bulan' }}"
                        class="px-3 py-2 text-xs font-semibold rounded-xl border border-slate-200 bg-white text-navy focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal"></select>
                </div>
                <div class="relative h-52 w-full">
                    <canvas id="wastage-chart-monthly"></canvas>
                    <div id="wastage-chart-monthly-empty" class="hidden absolute inset-0 flex flex-col items-center justify-center text-center text-xs text-slate-400 px-4"></div>
                </div>
                <div id="wastage-chart-monthly-mom" class="hidden pt-2 border-t border-slate-100 text-xs"></div>
            </div>

            {{-- Card 3: Grafik Per Tahun & Evaluasi YTD (Tampilan Tahun) --}}
            <div data-wastage-panel="year" class="bg-white border border-slate-200/80 rounded-xl p-4 space-y-3 {{ $wastageView === 'year' ? '' : 'hidden' }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 space-y-0.5">
                        <div class="text-xs font-semibold text-slate-500">{{ $isEn ? 'Yearly Chart & YTD Evaluation' : 'Grafik Per Tahun & Evaluasi YTD' }}</div>
                        <p id="wastage-chart-yearly-hero" class="text-2xl font-heading font-extrabold font-mono-num text-navy">-</p>
                        <p id="wastage-chart-yearly-meta" class="text-xs text-slate-500">-</p>
                    </div>
                    <select id="wastage-chart-yearly-filter"
                        aria-label="{{ $isEn ? 'Select mode or year for yearly chart' : 'Pilih mode atau tahun untuk grafik per tahun' }}"
                        class="px-3 py-2 text-xs font-semibold rounded-xl border border-slate-200 bg-white text-navy focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal"></select>
                </div>
                <div class="relative h-52 w-full">
                    <canvas id="wastage-chart-yearly"></canvas>
                    <div id="wastage-chart-yearly-empty" class="hidden absolute inset-0 flex flex-col items-center justify-center text-center text-xs text-slate-400 px-4"></div>
                </div>
                <dl id="wastage-chart-yearly-eval" class="hidden grid grid-cols-1 sm:grid-cols-3 gap-4 pt-3 border-t border-slate-100"></dl>
            </div>

            {{-- [WASTAGE-REPORT] Card 4: Grafik Pembanding Bulan (Tampilan Bulan) --}}
            <div data-wastage-panel="month" class="bg-white border border-slate-200/80 rounded-xl p-4 space-y-3 {{ $wastageView === 'month' ? '' : 'hidden' }}">
                <div class="flex flex-wrap items-start justify-between gap-2.5">
                    <div class="min-w-0 space-y-0.5">
                        <div class="text-xs font-semibold text-slate-500">{{ $isEn ? 'Monthly Comparison' : 'Perbandingan Bulan' }}</div>
                        <p id="wastage-chart-compare-monthly-hero" class="text-2xl font-heading font-extrabold font-mono-num text-navy">-</p>
                        <p id="wastage-chart-compare-monthly-meta" class="text-xs text-slate-500">-</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <select id="wastage-chart-compare-month-a"
                            aria-label="{{ $isEn ? 'Select first month to compare' : 'Pilih bulan pertama untuk dibandingkan' }}"
                            class="px-2.5 py-1.5 text-xs font-semibold rounded-xl border border-slate-200 bg-white text-navy focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal"></select>
                        <span class="text-[11px] font-semibold text-slate-400">vs</span>
                        <select id="wastage-chart-compare-month-b"
                            aria-label="{{ $isEn ? 'Select second month to compare' : 'Pilih bulan pembanding' }}"
                            class="px-2.5 py-1.5 text-xs font-semibold rounded-xl border border-slate-200 bg-white text-navy focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal"></select>
                    </div>
                </div>
                <div class="relative h-52 w-full">
                    <canvas id="wastage-chart-compare-monthly"></canvas>
                    <div id="wastage-chart-compare-monthly-empty" class="hidden absolute inset-0 flex flex-col items-center justify-center text-center text-xs text-slate-400 px-4"></div>
                </div>
                <dl id="wastage-chart-compare-monthly-summary" class="hidden grid grid-cols-1 sm:grid-cols-3 gap-3 pt-3 border-t border-slate-100"></dl>
            </div>

            {{-- [WASTAGE-REPORT] Card 5: Grafik Pembanding Tahun (Tampilan Tahun) --}}
            <div data-wastage-panel="year" class="bg-white border border-slate-200/80 rounded-xl p-4 space-y-3 {{ $wastageView === 'year' ? '' : 'hidden' }}">
                <div class="flex flex-wrap items-start justify-between gap-2.5">
                    <div class="min-w-0 space-y-0.5">
                        <div class="text-xs font-semibold text-slate-500">{{ $isEn ? 'Yearly Comparison' : 'Perbandingan Tahun' }}</div>
                        <p id="wastage-chart-compare-yearly-hero" class="text-2xl font-heading font-extrabold font-mono-num text-navy">-</p>
                        <p id="wastage-chart-compare-yearly-meta" class="text-xs text-slate-500">-</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <select id="wastage-chart-compare-year-a"
                            aria-label="{{ $isEn ? 'Select first year to compare' : 'Pilih tahun pertama untuk dibandingkan' }}"
                            class="px-2.5 py-1.5 text-xs font-semibold rounded-xl border border-slate-200 bg-white text-navy focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal"></select>
                        <span class="text-[11px] font-semibold text-slate-400">vs</span>
                        <select id="wastage-chart-compare-year-b"
                            aria-label="{{ $isEn ? 'Select second year to compare' : 'Pilih tahun pembanding' }}"
                            class="px-2.5 py-1.5 text-xs font-semibold rounded-xl border border-slate-200 bg-white text-navy focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal"></select>
                    </div>
                </div>
                <div class="relative h-52 w-full">
                    <canvas id="wastage-chart-compare-yearly"></canvas>
                    <div id="wastage-chart-compare-yearly-empty" class="hidden absolute inset-0 flex flex-col items-center justify-center text-center text-xs text-slate-400 px-4"></div>
                </div>
                <dl id="wastage-chart-compare-yearly-summary" class="hidden grid grid-cols-1 sm:grid-cols-3 gap-3 pt-3 border-t border-slate-100"></dl>
            </div>
        </div>

        @php
            $wastageDailyChunks = $wastageDailyRecords->isNotEmpty()
                ? $wastageDailyRecords->chunk(6)->values()
                : collect([collect()]);
        @endphp
        <div id="wastage-daily-table-wrap" data-wastage-table="day" class="space-y-3 {{ $wastageView === 'day' ? '' : 'hidden' }}">
            {{-- [WASTAGE-REPORT] Tombol Preview PDF bulanan di atas tabel FOOD WASTE --}}
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-xs font-semibold text-slate-600">
                    {{ $isEn ? "Monthly Food Waste Table — {$selectedPeriodLabel}" : "Tabel Food Waste Bulanan — {$selectedPeriodLabel}" }}
                </span>
                <button type="button"
                    id="wastage-table-preview-pdf-btn"
                    data-preview-url="{{ route('wastage.export.monthly.pdf', ['period' => $wastageSelectedPeriod, 'mode' => 'preview']) }}"
                    data-download-url="{{ route('wastage.export.monthly.pdf', ['period' => $wastageSelectedPeriod]) }}"
                    data-period-label="{{ $selectedPeriodLabel }}"
                    onclick="window.openWastagePdfPreview && window.openWastagePdfPreview(this.getAttribute('data-preview-url'), this.getAttribute('data-download-url'), this.getAttribute('data-period-label'))"
                    class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-crimson hover:bg-crimson-dark text-white text-xs font-semibold shadow-xs transition cursor-pointer whitespace-nowrap"
                    title="{{ $isEn ? "Preview & Export {$selectedPeriodLabel} to PDF" : "Preview & Ekspor PDF Bulanan {$selectedPeriodLabel}" }}">
                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                    <span>Preview PDF ({{ $selectedPeriodLabel }})</span>
                </button>
            </div>
            @foreach ($wastageDailyChunks as $chunkIdx => $chunkRecords)
                @php
                    $chunkFirstDate = $chunkRecords->first()?->record_date?->format('M j, Y');
                    $chunkLastDate = $chunkRecords->last()?->record_date?->format('M j, Y');
                    $chunkRangeLabel = $chunkFirstDate
                        ? ($chunkFirstDate === $chunkLastDate ? $chunkFirstDate : "{$chunkFirstDate} – {$chunkLastDate}")
                        : null;
                    $chunkKg = (float) $chunkRecords->sum('total_kg');
                    $chunkCover = (int) $chunkRecords->sum('covers');
                    $chunkRatio = $chunkCover > 0 ? ($chunkKg / $chunkCover) : 0.0;
                    $lastChunkRec = $chunkRecords->last();
                    $chunkYtdKg = ($lastChunkRec && (float) $lastChunkRec->ytd_kg > 0) ? (float) $lastChunkRec->ytd_kg : $chunkKg;
                    $chunkYtdCover = ($lastChunkRec && (int) $lastChunkRec->ytd_cover > 0) ? (int) $lastChunkRec->ytd_cover : $chunkCover;
                    $rangeStart = ($chunkIdx * 6) + 1;
                    $rangeEnd = ($chunkIdx * 6) + $chunkRecords->count();
                @endphp
                <div class="overflow-x-auto border border-slate-200 rounded-xl {{ $chunkIdx === 0 ? '' : 'hidden' }}"
                    data-wastage-daily-chunk="{{ $chunkIdx + 1 }}"
                    data-range-start="{{ $rangeStart }}"
                    data-range-end="{{ $rangeEnd }}">
                    <table class="w-full min-w-[1280px] border-collapse text-xs">
                        <thead>
                            <tr>
                                <th colspan="17" class="px-3 py-2.5 border border-slate-200 text-center text-sm font-heading font-extrabold tracking-wide text-navy uppercase">
                                    FOOD WASTE SWISS-BELHOTEL WATERFRONT MAKASSAR &mdash; {{ strtoupper($kpiScopeLabel) }}
                                    @if ($wastageDailyChunks->count() > 1)
                                        ({{ ($isEn ? 'Table' : 'Tabel') . ' ' . ($chunkIdx + 1) . '/' . $wastageDailyChunks->count() . ($chunkRangeLabel ? " • {$chunkRangeLabel}" : '') }})
                                    @endif
                                </th>
                            </tr>
                            <tr>
                                <th rowspan="2" class="{{ $thCls }} min-w-[130px]">{{ $isEn ? 'Report ID' : 'ID Laporan' }}</th>
                                <th rowspan="2" class="{{ $thCls }} min-w-[115px]">Date</th>
                                <th colspan="3" class="{{ $thCls }}">Buffet Lunch, Dinner, Gravity</th>
                                <th colspan="4" class="{{ $thCls }}">Preparation</th>
                                <th rowspan="2" class="{{ $thCls }}">Plate Waste</th>
                                <th rowspan="2" class="{{ $thCls }}">Breakfast Swiss</th>
                                <th rowspan="2" class="{{ $thCls }}">TOTAL KG/Day</th>
                                <th rowspan="2" class="{{ $thCls }}">COVER</th>
                                <th rowspan="2" class="{{ $thCls }}">KG YTD</th>
                                <th rowspan="2" class="{{ $thCls }}">COVER YTD</th>
                                <th rowspan="2" class="{{ $thCls }}">KG/COVER</th>
                                <th rowspan="2" class="{{ $thCls }}">Aksi</th>
                            </tr>
                            <tr>
                                <th class="{{ $thCls }}">Lunch</th>
                                <th class="{{ $thCls }}">Dinner</th>
                                <th class="{{ $thCls }}">Gravity</th>
                                <th class="{{ $thCls }}">Butcher</th>
                                <th class="{{ $thCls }}">Main Kitchen</th>
                                <th class="{{ $thCls }}">Pastry</th>
                                <th class="{{ $thCls }}">Cold Kitchen</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($chunkRecords as $rec)
                                @php
                                    $rep = $rec->report;
                                    $isRowActive = $currentReport && $currentReport->id === $rec->wastage_report_id;
                                    $rowCode = $rec->record_code ?: ($rep?->report_code ?? '-');
                                    $rowDateFormatted = $rec->record_date
                                        ? ($rec->record_date->format('j') . ' ' . ($masehiMonthNames[(int) $rec->record_date->format('n')] ?? $rec->record_date->format('F')) . ' ' . $rec->record_date->format('Y'))
                                        : $selectedPeriodLabel;
                                    $rowPdfLabel = "{$rowCode} ({$rowDateFormatted})";
                                    $rowPreviewUrl = route('wastage.records.pdf', ['record' => $rec->id, 'mode' => 'preview']);
                                    $rowDownloadUrl = route('wastage.records.pdf', ['record' => $rec->id]);
                                @endphp
                                <tr class="hover:bg-slate-50 transition {{ $isRowActive ? 'font-semibold' : '' }}">
                                    <td class="px-2.5 py-2 border border-slate-200 font-mono-num text-teal font-semibold whitespace-nowrap">
                                        <button type="button"
                                            data-wastage-record-id-btn="{{ $rec->id }}"
                                            data-preview-url="{{ $rowPreviewUrl }}"
                                            data-download-url="{{ $rowDownloadUrl }}"
                                            data-period-label="{{ $rowPdfLabel }}"
                                            onclick="window.openWastagePdfPreview && window.openWastagePdfPreview(this.getAttribute('data-preview-url'), this.getAttribute('data-download-url'), this.getAttribute('data-period-label'))"
                                            class="hover:underline text-left cursor-pointer"
                                            title="{{ $isEn ? "Preview PDF {$rowPdfLabel}" : "Preview PDF {$rowPdfLabel}" }}">
                                            {{ $rowCode }}
                                        </button>
                                    </td>
                                    <td class="px-2.5 py-2 border border-slate-200 font-mono-num text-navy font-semibold whitespace-nowrap">
                                        <a href="{{ route('workspace.index', ['tab' => 'wastage', 'period' => $wastageSelectedPeriod, 'report_id' => $rec->wastage_report_id]) }}"
                                            class="hover:text-teal hover:underline"
                                            title="{{ ($rep?->report_code ?? '-') . ' • ' . ($rep?->original_filename ?? 'Input Manual') }}">
                                            {{ $rec->record_date?->format('M j, Y') ?? '-' }}
                                        </a>
                                    </td>
                                    <td class="{{ $tdCls }}">{{ $fmtVal($rec->buffet_lunch) }}</td>
                                    <td class="{{ $tdCls }}">{{ $fmtVal($rec->buffet_dinner) }}</td>
                                    <td class="{{ $tdCls }}">{{ $fmtVal($rec->buffet_gravity) }}</td>
                                    <td class="{{ $tdCls }}">{{ $fmtVal($rec->prep_butcher) }}</td>
                                    <td class="{{ $tdCls }}">{{ $fmtVal($rec->prep_main_kitchen) }}</td>
                                    <td class="{{ $tdCls }}">{{ $fmtVal($rec->prep_pastry) }}</td>
                                    <td class="{{ $tdCls }}">{{ $fmtVal($rec->prep_cold_kitchen) }}</td>
                                    <td class="{{ $tdCls }}">{{ $fmtVal($rec->plate_waste) }}</td>
                                    <td class="{{ $tdCls }}">{{ $fmtVal($rec->breakfast_cafe) }}</td>
                                    <td class="{{ $tdCls }} font-bold text-navy">{{ $fmtVal($rec->total_kg) }}</td>
                                    <td class="{{ $tdCls }} font-semibold">{{ number_format((int)$rec->covers, 0, ',', '.') }}</td>
                                    <td class="{{ $tdCls }}">{{ number_format((float)$rec->ytd_kg, 1, ',', '.') }}</td>
                                    <td class="{{ $tdCls }}">{{ number_format((int)$rec->ytd_cover, 0, ',', '.') }}</td>
                                    <td class="{{ $tdCls }} font-bold text-navy">{{ number_format((float)$rec->kg_per_cover, 3, ',', '.') }}</td>
                                    <td class="px-2 py-2 border border-slate-200 text-center whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1">
                                            {{-- [WASTAGE-REPORT] Preview & Ekspor PDF khusus per nomor/baris --}}
                                            <button type="button"
                                                @if ($chunkIdx === 0 && $loop->first) id="wastage-export-monthly-pdf-btn" @endif
                                                data-wastage-record-preview-btn="{{ $rec->id }}"
                                                data-record-code="{{ $rowCode }}"
                                                data-preview-url="{{ $rowPreviewUrl }}"
                                                data-download-url="{{ $rowDownloadUrl }}"
                                                data-period-label="{{ $rowPdfLabel }}"
                                                onclick="window.openWastagePdfPreview && window.openWastagePdfPreview(this.getAttribute('data-preview-url'), this.getAttribute('data-download-url'), this.getAttribute('data-period-label'))"
                                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-rose-200 bg-rose-50 text-crimson-dark hover:bg-crimson hover:text-white text-[11px] font-semibold transition cursor-pointer whitespace-nowrap"
                                                title="{{ $isEn ? "Preview & Export PDF for {$rowPdfLabel}" : "Preview & Ekspor PDF {$rowPdfLabel}" }}">
                                                <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                <span>Preview</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="17" class="py-10 text-center text-slate-400 space-y-2">
                                        @if (! empty($wastageSearchDate))
                                            <div>
                                                {{ $isEn
                                                    ? "No food waste records found for {$searchDateLabel}."
                                                    : "Belum ada data food waste untuk tanggal {$searchDateLabel}." }}
                                            </div>
                                            <div>
                                                <a href="{{ route('workspace.index', ['tab' => 'wastage', 'period' => $wastageSelectedPeriod]) }}"
                                                    class="inline-flex items-center px-3 py-1 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-semibold text-navy transition">
                                                    {{ $isEn ? "Show all dates in {$selectedPeriodLabel}" : "Tampilkan seluruh bulan {$selectedPeriodLabel}" }}
                                                </a>
                                            </div>
                                        @elseif ($canModifyWastage)
                                            {{ $isEn
                                                ? "No food waste records for {$selectedPeriodLabel}. Click \"Upload Excel\" or \"+ Add Daily Data\" above."
                                                : "Belum ada data food waste untuk {$selectedPeriodLabel}. Gunakan tombol \"Unggah File\" atau \"+ Tambah Data Harian\" di atas." }}
                                        @else
                                            {{ $isEn
                                                ? "No food waste records for {$selectedPeriodLabel}."
                                                : "Belum ada data food waste untuk {$selectedPeriodLabel}." }}
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if ($chunkRecords->isNotEmpty())
                            @php
                                $lastDailyRec = $wastageDailyRecords->last();
                                $footerYtdKg = ($lastDailyRec && (float) $lastDailyRec->ytd_kg > 0) ? (float) $lastDailyRec->ytd_kg : $totalRowKg;
                                $footerYtdCover = ($lastDailyRec && (int) $lastDailyRec->ytd_cover > 0) ? (int) $lastDailyRec->ytd_cover : $totalRowCover;
                            @endphp
                            <tfoot class="font-bold text-navy">
                                @if ($wastageDailyChunks->count() > 1)
                                    <tr class="bg-slate-50/70">
                                        <td colspan="2" class="px-2.5 py-2 border border-slate-200 uppercase text-[11px] text-slate-600">
                                            SUBTOTAL ({{ $isEn ? 'TABLE' : 'TABEL' }} {{ $chunkIdx + 1 }})
                                        </td>
                                        <td class="{{ $tdCls }}">{{ $fmtVal($chunkRecords->sum('buffet_lunch')) }}</td>
                                        <td class="{{ $tdCls }}">{{ $fmtVal($chunkRecords->sum('buffet_dinner')) }}</td>
                                        <td class="{{ $tdCls }}">{{ $fmtVal($chunkRecords->sum('buffet_gravity')) }}</td>
                                        <td class="{{ $tdCls }}">{{ $fmtVal($chunkRecords->sum('prep_butcher')) }}</td>
                                        <td class="{{ $tdCls }}">{{ $fmtVal($chunkRecords->sum('prep_main_kitchen')) }}</td>
                                        <td class="{{ $tdCls }}">{{ $fmtVal($chunkRecords->sum('prep_pastry')) }}</td>
                                        <td class="{{ $tdCls }}">{{ $fmtVal($chunkRecords->sum('prep_cold_kitchen')) }}</td>
                                        <td class="{{ $tdCls }}">{{ $fmtVal($chunkRecords->sum('plate_waste')) }}</td>
                                        <td class="{{ $tdCls }}">{{ $fmtVal($chunkRecords->sum('breakfast_cafe')) }}</td>
                                        <td class="{{ $tdCls }} text-navy">{{ $fmtVal($chunkKg) }}</td>
                                        <td class="{{ $tdCls }}">{{ number_format($chunkCover, 0, ',', '.') }}</td>
                                        <td class="{{ $tdCls }}">{{ number_format($chunkYtdKg, 1, ',', '.') }}</td>
                                        <td class="{{ $tdCls }}">{{ number_format($chunkYtdCover, 0, ',', '.') }}</td>
                                        <td class="{{ $tdCls }} text-navy">{{ number_format($chunkRatio, 3, ',', '.') }}</td>
                                        <td class="border border-slate-200"></td>
                                    </tr>
                                @endif
                                <tr>
                                    <td colspan="2" class="px-2.5 py-2.5 border border-slate-200 uppercase text-[11px]">
                                        TOTAL / SUMMARY
                                    </td>
                                    <td class="{{ $tdCls }}">{{ $fmtVal($wastageDailyRecords->sum('buffet_lunch')) }}</td>
                                    <td class="{{ $tdCls }}">{{ $fmtVal($wastageDailyRecords->sum('buffet_dinner')) }}</td>
                                    <td class="{{ $tdCls }}">{{ $fmtVal($wastageDailyRecords->sum('buffet_gravity')) }}</td>
                                    <td class="{{ $tdCls }}">{{ $fmtVal($wastageDailyRecords->sum('prep_butcher')) }}</td>
                                    <td class="{{ $tdCls }}">{{ $fmtVal($wastageDailyRecords->sum('prep_main_kitchen')) }}</td>
                                    <td class="{{ $tdCls }}">{{ $fmtVal($wastageDailyRecords->sum('prep_pastry')) }}</td>
                                    <td class="{{ $tdCls }}">{{ $fmtVal($wastageDailyRecords->sum('prep_cold_kitchen')) }}</td>
                                    <td class="{{ $tdCls }}">{{ $fmtVal($wastageDailyRecords->sum('plate_waste')) }}</td>
                                    <td class="{{ $tdCls }}">{{ $fmtVal($wastageDailyRecords->sum('breakfast_cafe')) }}</td>
                                    <td class="{{ $tdCls }} text-navy">{{ $fmtVal($totalRowKg) }}</td>
                                    <td class="{{ $tdCls }}">{{ number_format($totalRowCover, 0, ',', '.') }}</td>
                                    <td class="{{ $tdCls }}">{{ number_format($footerYtdKg, 1, ',', '.') }}</td>
                                    <td class="{{ $tdCls }}">{{ number_format($footerYtdCover, 0, ',', '.') }}</td>
                                    <td class="{{ $tdCls }} text-navy">{{ number_format($totalRowRatio, 3, ',', '.') }}</td>
                                    <td class="border border-slate-200"></td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            @endforeach

            @if ($wastageDailyChunks->count() > 1)
                @php
                    $totalDailyCount = $wastageDailyRecords->count();
                    $firstChunkEnd = $wastageDailyChunks->first()->count();
                    $totalChunkCount = $wastageDailyChunks->count();
                @endphp
                <div id="wastage-daily-pagination"
                    data-total-records="{{ $totalDailyCount }}"
                    data-total-tables="{{ $totalChunkCount }}"
                    data-is-en="{{ $isEn ? '1' : '0' }}"
                    class="px-5 py-3 bg-slate-50/60 border border-slate-200 rounded-xl flex flex-wrap items-center justify-between gap-3 text-xs">
                    <div id="wastage-daily-page-info" class="text-slate-500">
                        @if ($isEn)
                            Showing <strong class="font-mono-num text-navy">1–{{ $firstChunkEnd }}</strong> of <strong class="font-mono-num text-navy">{{ $totalDailyCount }}</strong> &bull; Table <strong class="font-mono-num text-navy">1</strong>/<strong class="font-mono-num text-navy">{{ $totalChunkCount }}</strong>
                        @else
                            Menampilkan <strong class="font-mono-num text-navy">1–{{ $firstChunkEnd }}</strong> dari <strong class="font-mono-num text-navy">{{ $totalDailyCount }}</strong> &bull; Tabel <strong class="font-mono-num text-navy">1</strong>/<strong class="font-mono-num text-navy">{{ $totalChunkCount }}</strong>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-1" role="navigation" aria-label="{{ $isEn ? 'Table Pagination' : 'Navigasi Nomor Tabel' }}">
                        <button type="button" data-wastage-page-prev disabled
                            class="h-7 px-2.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer">
                            Prev
                        </button>
                        @foreach ($wastageDailyChunks as $chunkIdx => $chunkRecords)
                            @php
                                $pageNum = $chunkIdx + 1;
                                $isFirstPage = $chunkIdx === 0;
                            @endphp
                            <button type="button"
                                data-wastage-page-btn="{{ $pageNum }}"
                                aria-current="{{ $isFirstPage ? 'page' : 'false' }}"
                                class="min-w-[28px] h-7 px-2 rounded-lg text-xs font-mono-num font-semibold border transition cursor-pointer {{ $isFirstPage ? 'bg-navy text-white border-navy' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50' }}">
                                {{ $pageNum }}
                            </button>
                        @endforeach
                        <button type="button" data-wastage-page-next
                            class="h-7 px-2.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer">
                            Next
                        </button>
                    </div>
                </div>
            @endif
        </div>

        {{-- [WASTAGE-REPORT] Tabel Rekap Bulanan (Tampilan Bulan) --}}
        <div id="wastage-monthly-table-wrap" data-wastage-table="month" class="overflow-x-auto border border-slate-200 rounded-xl {{ $wastageView === 'month' ? '' : 'hidden' }}">
            <table class="w-full min-w-[980px] border-collapse text-xs">
                <thead>
                    <tr>
                        <th id="wastage-monthly-table-title" colspan="11" class="px-3 py-2.5 border border-slate-200 text-center text-sm font-heading font-extrabold tracking-wide text-navy uppercase">
                            {{ $isEn ? "FOOD WASTE MONTHLY SUMMARY — YEAR {$selectedYearLabel}" : "REKAP FOOD WASTE BULANAN — TAHUN {$selectedYearLabel}" }}
                        </th>
                    </tr>
                    <tr>
                        <th class="{{ $thCls }} text-left min-w-[140px]">{{ $isEn ? 'Month' : 'Bulan' }}</th>
                        <th class="{{ $thCls }}">{{ $isEn ? 'Days' : 'Hari' }}</th>
                        <th class="{{ $thCls }}">Buffet</th>
                        <th class="{{ $thCls }}">Preparation</th>
                        <th class="{{ $thCls }}">Plate Waste</th>
                        <th class="{{ $thCls }}">Breakfast Swiss</th>
                        <th class="{{ $thCls }}">Total KG</th>
                        <th class="{{ $thCls }}">Cover</th>
                        <th class="{{ $thCls }}">KG YTD</th>
                        <th class="{{ $thCls }}">Cover YTD</th>
                        <th class="{{ $thCls }}">KG/Cover</th>
                    </tr>
                </thead>
                <tbody id="wastage-monthly-table-tbody" class="divide-y divide-slate-100 text-slate-700"></tbody>
                <tfoot id="wastage-monthly-table-tfoot" class="font-bold text-navy"></tfoot>
            </table>
        </div>

        {{-- [WASTAGE-REPORT] Tabel Rekap Tahunan Multi-Tahun (Tampilan Tahun) --}}
        <div id="wastage-yearly-table-wrap" data-wastage-table="year" class="overflow-x-auto border border-slate-200 rounded-xl {{ $wastageView === 'year' ? '' : 'hidden' }}">
            <table class="w-full min-w-[980px] border-collapse text-xs">
                <thead>
                    <tr>
                        <th colspan="11" class="px-3 py-2.5 border border-slate-200 text-center text-sm font-heading font-extrabold tracking-wide text-navy uppercase">
                            {{ $isEn ? 'FOOD WASTE YEARLY & YTD EVALUATION SUMMARY' : 'REKAP FOOD WASTE TAHUNAN & EVALUASI YTD' }}
                        </th>
                    </tr>
                    <tr>
                        <th class="{{ $thCls }} text-left min-w-[100px]">{{ $isEn ? 'Year' : 'Tahun' }}</th>
                        <th class="{{ $thCls }}">{{ $isEn ? 'Months' : 'Bulan' }}</th>
                        <th class="{{ $thCls }}">{{ $isEn ? 'Days' : 'Hari' }}</th>
                        <th class="{{ $thCls }}">Buffet</th>
                        <th class="{{ $thCls }}">Preparation</th>
                        <th class="{{ $thCls }}">Plate Waste</th>
                        <th class="{{ $thCls }}">Breakfast Swiss</th>
                        <th class="{{ $thCls }}">Total KG</th>
                        <th class="{{ $thCls }}">Cover</th>
                        <th class="{{ $thCls }}">{{ $isEn ? 'Avg KG/Cover' : 'Rata-rata KG/Cov' }}</th>
                        <th class="{{ $thCls }}">{{ $isEn ? 'Target (-10%)' : 'Target (-10%)' }}</th>
                    </tr>
                </thead>
                <tbody id="wastage-yearly-table-tbody" class="divide-y divide-slate-100 text-slate-700"></tbody>
                <tfoot id="wastage-yearly-table-tfoot" class="font-bold text-navy"></tfoot>
            </table>
        </div>
    </div>

    {{-- [WASTAGE-REPORT] Daftar Laporan Wastage bergaya POMEC: Semua, Draft, Menunggu HOD, Diperiksa, Dikembalikan, Disetujui + Pagination 6/hal --}}
    <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_1px_3px_rgba(15,23,42,0.04)] overflow-hidden" aria-labelledby="wastage-reports-title">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 border-b border-slate-100">
            <div>
                <h3 id="wastage-reports-title" class="text-sm font-heading font-bold text-navy">
                    {{ $isEn ? 'Wastage Reports' : 'Laporan Wastage' }}
                    <span id="wastage-batch-count" class="ml-1 font-mono-num text-slate-500">{{ $wastageReports->count() }}</span>
                </h3>
                <p class="text-xs text-slate-500">{{ $isEn ? 'Each upload or entry forms one report for Head of Department verification.' : 'Setiap unggahan atau input menjadi satu laporan untuk diverifikasi Head of Department.' }}</p>
            </div>
            <div role="group" aria-label="Status" class="flex flex-wrap gap-1 p-1 rounded-xl bg-slate-100">
                @foreach ($isEn ? ['all' => 'All', 'draft' => 'Draft', 'submitted' => 'Awaiting HOD', 'in_review' => 'In review', 'returned' => 'Returned', 'reviewed' => 'Approved'] : ['all' => 'Semua', 'draft' => 'Draft', 'submitted' => 'Menunggu HOD', 'in_review' => 'Diperiksa', 'returned' => 'Dikembalikan', 'reviewed' => 'Disetujui'] as $key => $label)
                    <button type="button" data-wastage-status="{{ $key }}" aria-pressed="{{ $key === 'all' ? 'true' : 'false' }}" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-slate-500 hover:text-navy aria-pressed:bg-white aria-pressed:!text-navy aria-pressed:shadow-sm dark:aria-pressed:bg-[#2C374B] dark:aria-pressed:!text-white transition cursor-pointer">{{ $label }} <span data-count class="font-normal opacity-70"></span></button>
                @endforeach
            </div>
        </div>
        <div class="relative overflow-x-auto">
            <table id="wastage-reports-table" class="w-full min-w-[860px] text-left border-collapse text-xs">
                <thead class="bg-slate-50/70 border-b border-slate-100 text-[11px] font-semibold uppercase tracking-wider text-slate-500"></thead>
                <tbody id="wastage-reports-tbody" class="divide-y divide-slate-100"></tbody>
            </table>
        </div>
        <div id="wastage-reports-pagination"></div>
    </section>
</div>

{{-- [WASTAGE-REPORT] DIALOG UNGGAH DATA HARIAN WASTAGE (Mengikuti Pola POMEC: Incremental Upload / Skip Existing) --}}
@if ($canModifyWastage)
    <dialog id="wastage-import-modal" aria-labelledby="wastage-upload-title"
        class="m-auto w-[calc(100%-2rem)] max-w-xl max-h-[90vh] p-0 rounded-2xl bg-white text-slate-900 border border-slate-200 shadow-2xl backdrop:bg-slate-900/50 open:flex flex-col overflow-hidden">
        <div class="flex items-start justify-between gap-3 px-6 py-4 border-b border-slate-100">
            <div>
                <h3 id="wastage-upload-title" class="text-base font-heading font-bold text-navy">
                    {{ $isEn ? 'Upload Daily Food Waste' : 'Unggah Data Harian Food Waste' }}
                </h3>
                <p class="text-xs text-slate-500">
                    {{ $isEn
                        ? 'Upload the same monthly Excel file every day. Dates already saved are skipped; only new dates are saved.'
                        : 'Unggah file Excel bulanan yang sama setiap hari. Tanggal yang sudah tersimpan dilewati; hanya tanggal baru yang disimpan.' }}
                </p>
            </div>
            <button type="button" data-wastage-close aria-label="{{ $isEn ? 'Close' : 'Tutup' }}"
                class="p-1.5 rounded-lg text-slate-400 hover:text-navy hover:bg-slate-100 transition cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="px-6 py-5 space-y-4 overflow-y-auto">
            <form id="wastage-preview-form" class="space-y-3">
                @csrf
                {{-- Kotak drag-and-drop seperti POMEC: input transparan menutupi area --}}
                <div class="relative flex items-center gap-3 rounded-xl border border-dashed border-slate-300 hover:border-teal focus-within:border-teal focus-within:ring-2 focus-within:ring-teal/25 px-4 py-4 transition">
                    <span class="w-10 h-10 rounded-xl bg-cyan-50 text-teal flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span id="wst-file-name" data-empty="{{ $isEn ? 'Choose a file or drop it here' : 'Pilih file atau seret ke sini' }}"
                            class="block text-xs font-semibold text-navy truncate">{{ $isEn ? 'Choose a file or drop it here' : 'Pilih file atau seret ke sini' }}</span>
                        <span id="wst-file-info" data-empty="{{ $isEn ? '.xlsx, .xls, or .csv up to 5 MB (auto-detects month from date)' : '.xlsx, .xls, atau .csv, maksimal 5 MB (bulan otomatis dari tanggal)' }}"
                            class="block text-[11px] text-slate-500">{{ $isEn ? '.xlsx, .xls, or .csv up to 5 MB (auto-detects month from date)' : '.xlsx, .xls, atau .csv, maksimal 5 MB (bulan otomatis dari tanggal)' }}</span>
                    </span>
                    <span class="hidden sm:inline-block px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-semibold text-navy shrink-0">{{ $isEn ? 'Browse' : 'Cari file' }}</span>
                    <input type="file" name="excel_file" id="wst-excel-file" accept=".xlsx,.xls,.csv" required aria-label="{{ $isEn ? 'Excel file' : 'File Excel' }}"
                        class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                </div>
            </form>

            <div id="wastage-hash-banner" role="status" class="hidden"></div>

            <div id="wst-preview-area" class="hidden max-h-60 overflow-auto border border-slate-200 rounded-xl">
                <table class="w-full min-w-[520px] text-left border-collapse text-xs" id="wst-preview-table">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 sticky top-0">
                        <tr>
                            <th class="py-2.5 px-4">{{ $isEn ? 'Report ID' : 'ID Laporan' }}</th>
                            <th class="py-2.5 px-4">{{ $isEn ? 'Date' : 'Tanggal' }}</th>
                            <th class="py-2.5 px-4 text-right">Total KG</th>
                            <th class="py-2.5 px-4 text-right">Covers</th>
                            <th class="py-2.5 px-4">Status</th>
                        </tr>
                    </thead>
                    <tbody id="wst-preview-tbody" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4 border-t border-slate-100 bg-slate-50">
            <p class="text-[11px] text-slate-500">{{ $isEn ? 'Nothing is saved until you confirm.' : 'Belum ada yang tersimpan sebelum dikonfirmasi.' }}</p>
            <div class="flex items-center gap-2 ml-auto">
                <button type="button" data-wastage-close
                    class="py-2 px-4 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-navy text-xs font-semibold transition cursor-pointer">{{ $isEn ? 'Cancel' : 'Batal' }}</button>
                <button type="submit" form="wastage-preview-form" id="wst-preview-btn"
                    data-busy="{{ $isEn ? 'Checking…' : 'Memeriksa…' }}"
                    class="py-2 px-4 rounded-xl bg-teal hover:bg-teal-light text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50">{{ $isEn ? 'Check File' : 'Periksa File' }}</button>
                <button type="button" id="wst-draft-btn"
                    class="hidden py-2 px-4 rounded-xl border border-navy/30 bg-white text-navy hover:bg-navy/5 text-xs font-semibold transition cursor-pointer disabled:opacity-50">{{ $isEn ? 'Save as Draft' : 'Simpan Draft' }}</button>
                <button type="button" id="wst-commit-btn"
                    class="hidden py-2 px-4 rounded-xl bg-navy hover:bg-navy-light text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50"></button>
            </div>
        </div>
    </dialog>

    {{-- [WASTAGE-REPORT] Script Preview & Commit Ajax (Pola POMEC Incremental Upload) --}}
    <script>
        (function () {
            const isEn = @json($isEn);
            let currentPreviewToken = null;
            const dialog = document.getElementById('wastage-import-modal');
            const form = document.getElementById('wastage-preview-form');
            const fileInput = document.getElementById('wst-excel-file');
            const fileNameEl = document.getElementById('wst-file-name');
            const fileInfoEl = document.getElementById('wst-file-info');
            const banner = document.getElementById('wastage-hash-banner');
            const previewArea = document.getElementById('wst-preview-area');
            const previewTbody = document.getElementById('wst-preview-tbody');
            const previewBtn = document.getElementById('wst-preview-btn');
            const draftBtn = document.getElementById('wst-draft-btn');
            const commitBtn = document.getElementById('wst-commit-btn');

            if (!dialog || !form) return;

            const escHtml = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;',
            }[c]));

            const dateLabel = (iso) => {
                if (!/^\d{4}-\d{2}-\d{2}$/.test(String(iso || ''))) return String(iso || '');
                return new Intl.DateTimeFormat(isEn ? 'en-GB' : 'id-ID', {
                    timeZone: 'Asia/Makassar',
                    day: '2-digit',
                    month: 'short',
                    year: 'numeric',
                }).format(new Date(`${iso}T12:00:00+08:00`));
            };

            const dateList = (dates) => {
                const unique = [...new Set(dates)].sort();
                return unique.length > 4
                    ? `${dateLabel(unique[0])} … ${dateLabel(unique[unique.length - 1])} (${unique.length} ${isEn ? 'dates' : 'tanggal'})`
                    : unique.map(dateLabel).join(', ');
            };

            function showBanner(message, tone = 'error') {
                if (!banner) return;
                const tones = {
                    ok: 'bg-emerald-50 border-emerald-200 text-emerald-800',
                    warn: 'bg-amber-50 border-amber-200 text-amber-800',
                    error: 'bg-rose-50 border-rose-200 text-crimson-dark',
                };
                banner.className = `p-3 rounded-xl border text-xs font-semibold whitespace-pre-line ${tones[tone] || tones.error}`;
                banner.textContent = message;
            }

            function renderFileInfo() {
                const file = fileInput?.files?.[0];
                if (!fileNameEl || !fileInfoEl) return;
                fileNameEl.textContent = file ? file.name : fileNameEl.dataset.empty;
                fileInfoEl.textContent = file ? `${Math.max(1, Math.round(file.size / 1024))} KB` : fileInfoEl.dataset.empty;
            }

            function resetPreview() {
                currentPreviewToken = null;
                previewArea?.classList.add('hidden');
                banner?.classList.add('hidden');
                draftBtn?.classList.add('hidden');
                commitBtn?.classList.add('hidden');
                previewBtn?.classList.remove('hidden');
                if (previewTbody) previewTbody.innerHTML = '';
            }

            window.openWastageUpload = function () {
                dialog.showModal();
            };

            dialog.querySelectorAll('[data-wastage-close]').forEach((btn) => {
                btn.addEventListener('click', () => dialog.close());
            });

            dialog.addEventListener('close', () => {
                form.reset();
                renderFileInfo();
                resetPreview();
            });

            fileInput?.addEventListener('change', () => {
                renderFileInfo();
                resetPreview();
            });

            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                const originalLabel = previewBtn.textContent;
                previewBtn.disabled = true;
                previewBtn.textContent = previewBtn.dataset.busy || 'Memeriksa…';
                resetPreview();

                const fd = new FormData(form);
                try {
                    const res = await fetch("{{ route('wastage.preview') }}", {
                        method: 'POST',
                        body: fd,
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json',
                        }
                    });

                    const data = await res.json();
                    if (!res.ok) {
                        showBanner(data.message || (isEn ? 'Failed to inspect Excel file.' : 'Gagal memeriksa file Excel.'), 'error');
                        return;
                    }

                    currentPreviewToken = data.preview_token;
                    const p = data.preview;
                    const rows = p.rows || [];
                    const validCount = Number(p.valid_count || 0);
                    const isDupFile = !!(p.is_duplicate_file || p.is_duplicate);
                    const canSave = !isDupFile && validCount > 0;

                    let message = '';
                    let tone = 'error';
                    if (isDupFile) {
                        message = isEn
                            ? `This exact file was already uploaded (${p.duplicate_batch || p.duplicate_code}). Nothing new to save.`
                            : `File yang sama persis sudah pernah diunggah (${p.duplicate_batch || p.duplicate_code}). Tidak ada data baru untuk disimpan.`;
                        tone = 'warn';
                    } else if (!rows.length) {
                        message = (p.errors || []).join(' ');
                    } else {
                        const newDates = rows.filter((r) => (r.status || (r.is_valid ? 'valid' : 'error')) === 'valid').map((r) => r.date);
                        const totalKgFmt = Number(p.total_wastage_kg || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                        const totalCoverFmt = Number(p.total_cover || 0).toLocaleString('id-ID');
                        const lines = [];
                        if (validCount) {
                            lines.push(isEn
                                ? `New: ${validCount} dates (${dateList(newDates)}), total ${totalKgFmt} KG · ${totalCoverFmt} covers.`
                                : `Baru: ${validCount} tanggal (${dateList(newDates)}), total ${totalKgFmt} KG · ${totalCoverFmt} cover.`);
                        } else {
                            lines.push(p.last_saved_date
                                ? (isEn ? `No new dates. Data up to ${dateLabel(p.last_saved_date)} is already saved.` : `Tidak ada tanggal baru. Data s/d ${dateLabel(p.last_saved_date)} sudah tersimpan.`)
                                : (isEn ? 'No rows can be saved.' : 'Tidak ada data yang bisa disimpan.'));
                        }
                        if (p.existing_count) {
                            lines.push(isEn ? `${p.existing_count} dates already saved earlier, skipped.` : `${p.existing_count} tanggal sudah tersimpan sebelumnya, dilewati.`);
                        }
                        if (p.changed_count) {
                            lines.push(isEn ? `${p.changed_count} dates differ from what is saved and are not overwritten.` : `${p.changed_count} tanggal berbeda dengan yang tersimpan dan tidak ditimpa.`);
                        }
                        if (p.error_count) {
                            lines.push(isEn ? `${p.error_count} rows have problems and are skipped.` : `${p.error_count} data bermasalah dan dilewati.`);
                        }
                        if (p.missing_dates?.length) {
                            lines.push(isEn
                                ? `Missing dates: ${dateList(p.missing_dates)}. Not saved yet and missing from this file.`
                                : `Tanggal terlewat: ${dateList(p.missing_dates)}. Belum tersimpan dan tidak ada di file ini.`);
                        }
                        message = lines.join('\n');
                        const warnings = Number(p.changed_count || 0) || Number(p.error_count || 0) || (p.missing_dates?.length || 0);
                        tone = canSave && !warnings ? 'ok' : 'warn';
                    }
                    showBanner(message, tone);

                    const statusLabel = isEn
                        ? { valid: 'New', changed: 'Differs', error: 'Problem' }
                        : { valid: 'Baru', changed: 'Berbeda', error: 'Bermasalah' };
                    const statusTone = {
                        valid: 'bg-emerald-50 text-emerald-700',
                        changed: 'bg-amber-50 text-amber-800',
                        error: 'bg-rose-50 text-crimson-dark',
                    };
                    const rank = { error: 0, changed: 1, valid: 2 };
                    const shown = rows
                        .map((r) => ({ ...r, status: r.status || (r.is_valid ? 'valid' : 'error') }))
                        .filter((r) => r.status !== 'existing')
                        .sort((a, b) => (rank[a.status] ?? 9) - (rank[b.status] ?? 9) || String(a.date).localeCompare(String(b.date)));

                    previewTbody.innerHTML = shown.map((r) => `
                        <tr>
                            <td class="py-2.5 px-4 font-mono-num text-xs font-semibold text-teal whitespace-nowrap">${escHtml(r.display_record_code || '-')}</td>
                            <td class="py-2.5 px-4 font-mono-num whitespace-nowrap">
                                <div class="font-medium text-navy">${escHtml(dateLabel(r.date))}</div>
                                ${r.errors?.length ? `<div class="text-[11px] mt-0.5 ${r.status === 'changed' ? 'text-amber-800' : 'text-crimson-dark'}">${escHtml(r.errors.join(', '))}</div>` : ''}
                            </td>
                            <td class="py-2.5 px-4 text-right font-mono-num font-semibold whitespace-nowrap">${Number(r.total_kg || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} KG</td>
                            <td class="py-2.5 px-4 text-right font-mono-num whitespace-nowrap">${Number(r.covers || 0).toLocaleString('id-ID')}</td>
                            <td class="py-2.5 px-4 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold ${statusTone[r.status] || statusTone.error}">${escHtml(statusLabel[r.status] || r.status)}</span>
                            </td>
                        </tr>
                    `).join('');

                    if (draftBtn) {
                        draftBtn.disabled = false;
                        draftBtn.classList.toggle('hidden', !canSave);
                    }
                    if (commitBtn) {
                        commitBtn.disabled = false;
                        commitBtn.textContent = isEn
                            ? `Save & Send ${validCount} New Date${validCount === 1 ? '' : 's'}`
                            : `Kirim ${validCount} Tanggal ke HOD`;
                        commitBtn.classList.toggle('hidden', !canSave);
                    }
                    previewBtn.classList.toggle('hidden', canSave);
                    previewArea?.classList.toggle('hidden', !shown.length || isDupFile);
                } catch (err) {
                    showBanner(isEn ? 'Network or server error occurred.' : 'Terjadi kesalahan jaringan atau server.', 'error');
                } finally {
                    previewBtn.disabled = false;
                    previewBtn.textContent = originalLabel;
                }
            });

            async function submitWastageCommit(intent, activeBtn) {
                if (!currentPreviewToken || !activeBtn || activeBtn.disabled) return;
                const originalLabel = activeBtn.textContent;
                if (draftBtn) draftBtn.disabled = true;
                if (commitBtn) commitBtn.disabled = true;
                activeBtn.textContent = isEn ? 'Saving…' : 'Menyimpan…';

                try {
                    const res = await fetch("{{ route('wastage.commit') }}", {
                        method: 'POST',
                        body: JSON.stringify({ preview_token: currentPreviewToken, intent }),
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json',
                        }
                    });

                    const data = await res.json();
                    if (!res.ok) {
                        showBanner(data.message || (isEn ? 'Failed to save report.' : 'Gagal menyimpan laporan.'), 'error');
                        if (draftBtn) draftBtn.disabled = false;
                        if (commitBtn) commitBtn.disabled = false;
                        activeBtn.textContent = originalLabel;
                        return;
                    }

                    dialog.close();
                    if (window.showToast) {
                        window.showToast(data.message || (isEn ? 'Report saved!' : 'Laporan berhasil disimpan!'), 'success');
                    }
                    const targetPeriod = data.period_month || '';
                    const targetUrl = "{{ route('workspace.index', ['tab' => 'wastage']) }}"
                        + (targetPeriod ? `&period=${encodeURIComponent(targetPeriod)}` : '')
                        + (data.report?.id ? `&report_id=${data.report.id}` : '');
                    window.location.href = targetUrl;
                } catch (err) {
                    showBanner(isEn ? 'Failed to reach server.' : 'Gagal menghubungi server.', 'error');
                    if (draftBtn) draftBtn.disabled = false;
                    if (commitBtn) commitBtn.disabled = false;
                    activeBtn.textContent = originalLabel;
                }
            }

            draftBtn?.addEventListener('click', () => submitWastageCommit('draft', draftBtn));
            commitBtn?.addEventListener('click', () => submitWastageCommit('submit', commitBtn));
        })();
    </script>
@endif

{{-- [WASTAGE-REPORT] Modal Preview PDF Bulanan sebelum Download --}}
<div id="wastage-pdf-preview-modal" data-preview-url="{{ route('wastage.export.monthly.pdf', ['period' => $wastageSelectedPeriod, 'mode' => 'preview']) }}" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs hidden flex items-center justify-center p-4" onclick="if (event.target === this && window.closeWastagePdfPreview) window.closeWastagePdfPreview();">
    <div class="bg-white rounded-2xl max-w-5xl w-full h-[88vh] border border-slate-200 shadow-xl overflow-hidden flex flex-col">
        <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between gap-3 shrink-0">
            <div class="min-w-0">
                <h3 id="wastage-pdf-preview-title"
                    data-prefix="{{ $isEn ? 'Food Waste PDF Preview — ' : 'Preview PDF Laporan Food Waste — ' }}"
                    class="font-heading font-extrabold text-navy text-sm truncate">
                    {{ $isEn ? "Food Waste PDF Preview — {$selectedPeriodLabel}" : "Preview PDF Laporan Food Waste — {$selectedPeriodLabel}" }}
                </h3>
                <p class="text-xs text-slate-500">
                    {{ $isEn ? 'Review the generated PDF layout before downloading.' : 'Periksa hasil tampilan PDF terlebih dahulu sebelum mengunduh.' }}
                </p>
            </div>
            <button type="button" onclick="window.closeWastagePdfPreview && window.closeWastagePdfPreview()" class="text-slate-400 hover:text-navy text-xl leading-none px-1.5 py-0.5 rounded-lg hover:bg-slate-100 transition cursor-pointer" aria-label="Tutup Preview">&times;</button>
        </div>

        <div class="relative flex-1 bg-slate-50 overflow-hidden">
            <div id="wastage-pdf-preview-loading" class="absolute inset-0 flex flex-col items-center justify-center gap-2 text-xs text-slate-500 bg-slate-50 z-10">
                <span class="font-semibold text-navy">{{ $isEn ? 'Loading PDF preview...' : 'Memuat pratinjau PDF...' }}</span>
            </div>
            <iframe id="wastage-pdf-preview-frame" title="Preview PDF Food Waste" class="w-full h-full border-0"></iframe>
        </div>

        <div class="px-5 py-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 shrink-0">
            <a href="{{ route('wastage.export.monthly.pdf', ['period' => $wastageSelectedPeriod, 'mode' => 'preview']) }}"
                id="wastage-pdf-preview-newtab-btn"
                target="_blank" rel="noopener"
                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-semibold text-slate-700 transition">
                <span>{{ $isEn ? 'Open in New Tab' : 'Buka di Tab Baru' }}</span>
            </a>
            <div class="flex items-center gap-2">
                <button type="button" onclick="window.closeWastagePdfPreview && window.closeWastagePdfPreview()"
                    class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-100 transition cursor-pointer">
                    {{ $isEn ? 'Close' : 'Tutup' }}
                </button>
                <a href="{{ route('wastage.export.monthly.pdf', ['period' => $wastageSelectedPeriod]) }}"
                    id="wastage-confirm-download-pdf-btn"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-crimson hover:bg-crimson-dark text-white text-xs font-semibold transition cursor-pointer">
                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span id="wastage-confirm-download-pdf-label">{{ $isEn ? "Download PDF ({$selectedPeriodLabel})" : "Download PDF ({$selectedPeriodLabel})" }}</span>
                </a>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        const modal = document.getElementById('wastage-pdf-preview-modal');
        const frame = document.getElementById('wastage-pdf-preview-frame');
        const loading = document.getElementById('wastage-pdf-preview-loading');
        const titleEl = document.getElementById('wastage-pdf-preview-title');
        const newTabBtn = document.getElementById('wastage-pdf-preview-newtab-btn');
        const downloadBtn = document.getElementById('wastage-confirm-download-pdf-btn');
        const downloadLabelEl = document.getElementById('wastage-confirm-download-pdf-label');

        frame?.addEventListener('load', function () {
            if (frame.getAttribute('src')) {
                loading?.classList.add('hidden');
            }
        });

        window.openWastagePdfPreview = function (url, downloadUrl, periodLabel) {
            if (!modal || !frame) return;
            const triggerBtn = document.getElementById('wastage-table-preview-pdf-btn') || document.getElementById('wastage-export-monthly-pdf-btn');
            const previewUrl = url || modal.getAttribute('data-preview-url') || triggerBtn?.getAttribute('data-preview-url');
            if (!previewUrl) return;
            const resolvedDownloadUrl = downloadUrl || triggerBtn?.getAttribute('data-download-url');
            const resolvedLabel = periodLabel || triggerBtn?.getAttribute('data-period-label');
            if (newTabBtn) {
                newTabBtn.setAttribute('href', previewUrl);
            }
            if (downloadBtn && resolvedDownloadUrl) {
                downloadBtn.setAttribute('href', resolvedDownloadUrl);
            }
            if (titleEl && resolvedLabel && titleEl.dataset.prefix) {
                titleEl.textContent = `${titleEl.dataset.prefix}${resolvedLabel}`;
            }
            if (downloadLabelEl && resolvedLabel) {
                downloadLabelEl.textContent = `Download PDF (${resolvedLabel})`;
            }
            if (frame.getAttribute('src') === previewUrl) {
                loading?.classList.add('hidden');
            } else {
                loading?.classList.remove('hidden');
                frame.setAttribute('src', previewUrl);
            }
            modal.classList.remove('hidden');
        };

        window.closeWastagePdfPreview = function () {
            if (!modal) return;
            loading?.classList.add('hidden');
            modal.classList.add('hidden');
        };

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modal && !modal.classList.contains('hidden')) {
                window.closeWastagePdfPreview();
            }
        });
    })();
</script>

{{-- [WASTAGE-REPORT] Modal Periksa / Verifikasi HOD Laporan Wastage --}}
<dialog id="wastage-review-modal" aria-labelledby="wst-rev-code"
    class="m-auto w-[calc(100%-2rem)] max-w-xl max-h-[90vh] p-0 rounded-2xl bg-white text-slate-900 border border-slate-200 shadow-2xl backdrop:bg-slate-900/50 open:flex flex-col overflow-hidden">
    <div class="flex items-start justify-between gap-3 px-6 py-4 border-b border-slate-100">
        <div class="min-w-0 space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <h3 id="wst-rev-code" class="text-base font-heading font-bold font-mono-num text-navy">-</h3>
                <span id="wst-rev-status-badge"></span>
            </div>
            <p id="wst-rev-file" class="text-xs text-slate-500 truncate">-</p>
        </div>
        <button type="button" data-wastage-review-close aria-label="{{ $isEn ? 'Close' : 'Tutup' }}"
            class="p-1.5 rounded-lg text-slate-400 hover:text-navy hover:bg-slate-100 transition cursor-pointer">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>

    <div class="px-6 py-5 space-y-4 overflow-y-auto text-xs">
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-4 rounded-xl bg-slate-50 border border-slate-200/80">
            <div>
                <dt class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">{{ $isEn ? 'Period' : 'Periode' }}</dt>
                <dd id="wst-rev-period" class="font-bold text-navy mt-0.5">-</dd>
            </div>
            <div>
                <dt class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">{{ $isEn ? 'Total Wastage' : 'Total Wastage' }}</dt>
                <dd id="wst-rev-total" class="font-bold font-mono-num text-navy mt-0.5">-</dd>
            </div>
            <div>
                <dt class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">{{ $isEn ? 'Submitted by' : 'Diunggah / Input Oleh' }}</dt>
                <dd id="wst-rev-uploader" class="font-medium text-slate-700 mt-0.5">-</dd>
            </div>
            <div>
                <dt class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">{{ $isEn ? 'Verified by' : 'Diverifikasi Oleh' }}</dt>
                <dd id="wst-rev-reviewer" class="font-medium text-slate-700 mt-0.5">-</dd>
            </div>
        </dl>

        <div id="wst-rev-existing-note-wrap" class="hidden p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 space-y-1">
            <div class="text-[10px] font-bold uppercase tracking-wider">{{ $isEn ? 'Verification Note' : 'Catatan Verifikasi' }}</div>
            <div id="wst-rev-existing-note" class="text-xs whitespace-pre-line"></div>
        </div>

        <div id="wst-rev-note-wrap" class="hidden space-y-1.5">
            <label for="wst-rev-note-input" class="block text-xs font-semibold text-slate-700">
                {{ $isEn ? 'HOD Note (required if returning)' : 'Catatan HOD (wajib diisi jika dikembalikan)' }}
            </label>
            <textarea id="wst-rev-note-input" rows="3" placeholder="{{ $isEn ? 'Write verification or revision notes...' : 'Tulis catatan verifikasi atau alasan pengembalian...' }}"
                class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 bg-white text-navy focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal"></textarea>
        </div>

        <div id="wst-rev-error" class="hidden p-3 rounded-xl bg-rose-50 border border-rose-200 text-crimson-dark text-xs font-semibold"></div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2 px-6 py-4 border-t border-slate-100 bg-slate-50">
        <a id="wst-rev-open-period" href="{{ route('workspace.index', ['tab' => 'wastage', 'view' => 'day']) }}"
            class="px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-xs font-semibold text-navy transition">
            {{ $isEn ? 'Open in Table' : 'Lihat Data di Tabel' }}
        </a>
        <div class="flex flex-wrap items-center gap-2 ml-auto">
            <button type="button" data-wastage-review-close
                class="px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-xs font-semibold text-slate-600 transition cursor-pointer">
                {{ $isEn ? 'Close' : 'Tutup' }}
            </button>
            <button type="button" id="wst-rev-submit-btn" data-wastage-action="submit"
                class="hidden px-3.5 py-2 rounded-xl bg-navy hover:bg-navy-light text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50">
                {{ $isEn ? 'Send to HOD' : 'Kirim ke HOD' }}
            </button>
            <button type="button" id="wst-rev-inreview-btn" data-wastage-action="in_review"
                class="hidden px-3.5 py-2 rounded-xl border border-cyan-200 bg-cyan-50 text-teal hover:bg-teal hover:text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50">
                {{ $isEn ? 'Mark In Review' : 'Tandai Diperiksa' }}
            </button>
            <button type="button" id="wst-rev-return-btn" data-wastage-action="returned"
                class="hidden px-3.5 py-2 rounded-xl border border-rose-200 bg-rose-50 text-crimson-dark hover:bg-crimson hover:text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50">
                {{ $isEn ? 'Return' : 'Kembalikan' }}
            </button>
            <button type="button" id="wst-rev-approve-btn" data-wastage-action="reviewed"
                class="hidden px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50">
                {{ $isEn ? 'Approve' : 'Setujui' }}
            </button>
        </div>
    </div>
</dialog>

{{-- [WASTAGE-REPORT] Navigasi Geser Nomor Tabel (6 data per tabel, gaya POMEC) --}}
<script>
    (function () {
        const nav = document.getElementById('wastage-daily-pagination');
        if (!nav) return;

        const chunks = Array.from(document.querySelectorAll('[data-wastage-daily-chunk]'));
        const pageBtns = Array.from(nav.querySelectorAll('[data-wastage-page-btn]'));
        const prevBtn = nav.querySelector('[data-wastage-page-prev]');
        const nextBtn = nav.querySelector('[data-wastage-page-next]');
        const infoEl = document.getElementById('wastage-daily-page-info');
        const totalRecords = Number(nav.dataset.totalRecords || 0);
        const totalTables = Number(nav.dataset.totalTables || chunks.length);
        const isEn = nav.dataset.isEn === '1';
        let currentPage = 1;

        function setWastageDailyPage(targetPage) {
            const page = Math.max(1, Math.min(totalTables, Number(targetPage) || 1));
            currentPage = page;

            let activeChunk = null;
            chunks.forEach((chunk) => {
                const isMatch = Number(chunk.getAttribute('data-wastage-daily-chunk')) === page;
                chunk.classList.toggle('hidden', !isMatch);
                if (isMatch) activeChunk = chunk;
            });

            pageBtns.forEach((btn) => {
                const isActive = Number(btn.getAttribute('data-wastage-page-btn')) === page;
                btn.setAttribute('aria-current', isActive ? 'page' : 'false');
                btn.classList.toggle('bg-navy', isActive);
                btn.classList.toggle('text-white', isActive);
                btn.classList.toggle('border-navy', isActive);
                btn.classList.toggle('bg-white', !isActive);
                btn.classList.toggle('text-slate-600', !isActive);
                btn.classList.toggle('border-slate-200', !isActive);
                btn.classList.toggle('hover:bg-slate-50', !isActive);
            });

            if (prevBtn) prevBtn.disabled = page <= 1;
            if (nextBtn) nextBtn.disabled = page >= totalTables;

            if (infoEl && activeChunk) {
                const start = Number(activeChunk.getAttribute('data-range-start') || 1);
                const end = Number(activeChunk.getAttribute('data-range-end') || start);
                infoEl.innerHTML = isEn
                    ? `Showing <strong class="font-mono-num text-navy">${start}–${end}</strong> of <strong class="font-mono-num text-navy">${totalRecords}</strong> &bull; Table <strong class="font-mono-num text-navy">${page}</strong>/<strong class="font-mono-num text-navy">${totalTables}</strong>`
                    : `Menampilkan <strong class="font-mono-num text-navy">${start}–${end}</strong> dari <strong class="font-mono-num text-navy">${totalRecords}</strong> &bull; Tabel <strong class="font-mono-num text-navy">${page}</strong>/<strong class="font-mono-num text-navy">${totalTables}</strong>`;
            }
        }

        pageBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                setWastageDailyPage(btn.getAttribute('data-wastage-page-btn'));
            });
        });

        prevBtn?.addEventListener('click', () => setWastageDailyPage(currentPage - 1));
        nextBtn?.addEventListener('click', () => setWastageDailyPage(currentPage + 1));
    })();
</script>
