{{-- [LOST-BREAKAGE] Halaman Modul Lost & Breakage, format 16 kolom Swiss-Belhotel, pola input seragam POMEC & Wastage --}}
@php
    $isEn = $locale === 'en';
    $lbCard = 'bg-white border border-slate-200/80 rounded-2xl shadow-[0_1px_3px_rgba(15,23,42,0.04)]';
    $field = 'w-full px-3 py-2 text-xs rounded-xl border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal';
    $fnbName = $departments->firstWhere('code', 'FNB')?->localizedName($locale) ?? 'Food & Beverage';
    $lbCategories = \App\Models\LostBreakageRecord::CATEGORIES;
    $lbDepartments = \App\Models\LostBreakageRecord::DEPARTMENTS;
    $lbCauses = \App\Models\LostBreakageRecord::CAUSES;
    $lbActions = \App\Models\LostBreakageRecord::ACTIONS;
    $lbModify = $canModifyLostBreakage ?? false;
    $lbReadOnly = $lostBreakageReadOnly ?? false;
    $lbInputOnly = $lostBreakageInputOnly ?? false;
    $lbCanDelete = $canDeleteLostBreakage ?? false;
    $segBtn = 'px-3 py-1 rounded-lg text-xs font-semibold whitespace-nowrap text-slate-500 hover:text-navy aria-pressed:bg-white aria-pressed:!text-navy aria-pressed:shadow-sm dark:aria-pressed:bg-[#2C374B] dark:aria-pressed:!text-white disabled:opacity-40 disabled:cursor-not-allowed transition cursor-pointer';
    $pill = 'px-3 py-1.5 rounded-lg text-xs font-semibold text-slate-500 hover:text-navy aria-pressed:bg-white aria-pressed:!text-navy aria-pressed:shadow-sm dark:aria-pressed:bg-[#2C374B] dark:aria-pressed:!text-white transition cursor-pointer';
@endphp

<div id="lost_breakage-root" class="space-y-5"
    data-categories='@json($lbCategories)'
    data-can-modify="{{ $lbModify ? '1' : '0' }}"
    data-input-only="{{ $lbInputOnly ? '1' : '0' }}"
    data-read-only="{{ $lbReadOnly ? '1' : '0' }}"
    data-can-delete="{{ $lbCanDelete ? '1' : '0' }}">

    {{-- Lapis 1 & 2: Header, tombol Template / Import Excel / Tambah Data, status pembaruan & tab kategori --}}
    <div class="{{ $lbCard }}">
        <div class="p-4 space-y-3.5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="space-y-1 min-w-0 max-w-3xl">
                    <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                        @if ($user->canAccessAllDepartments() || count($user->accessibleDepartmentIds()) > 1)
                            <button type="button" onclick="selectReportDepartment('')" class="font-semibold text-teal hover:underline cursor-pointer">{{ $isEn ? 'Department Reports' : 'Laporan Departemen' }}</button>
                            <span aria-hidden="true">&rsaquo;</span>
                        @endif
                        <span>{{ $fnbName }}</span>
                        <span aria-hidden="true">&rsaquo;</span>
                        <span aria-current="page" class="font-semibold text-navy">Lost &amp; Breakage</span>
                    </nav>
                    <h2 class="text-base font-heading font-extrabold text-navy truncate">
                        Lost &amp; Breakage{{ $lbInputOnly ? ($isEn ? ' · Daily Data Input' : ' · Input Data Harian') : '' }}
                    </h2>
                    <p class="text-xs text-slate-500">
                        @if ($lbInputOnly)
                            {{ $isEn
                                ? 'Upload the 16-column Excel/CSV file or add lost/breakage items manually, then send to the Head of Department.'
                                : 'Unggah file Excel/CSV Lost & Breakage (16 kolom standar) atau tambah data manual, lalu kirim ke Head of Department.' }}
                        @elseif ($lbReadOnly)
                            {{ $isEn
                                ? 'Lost and breakage inventory incidents across hotel outlets. Only final reports (approved by GM) are shown.'
                                : 'Rekap kejadian barang hilang & pecah/rusak operasional hotel. Hanya laporan final (disetujui GM) yang ditampilkan.' }}
                        @else
                            {{ $isEn
                                ? 'Daily lost & breakage equipment log aligned with the 16-column hotel template (Glassware, Chinaware, Kitchen & Guest Room Equipment).'
                                : 'Pencatatan kejadian Lost & Breakage sesuai format 16 kolom hotel (Glassware, Chinaware, Kitchen & Guest Room Equipment) dengan alur Staf, HOD, hingga GM.' }}
                        @endif
                    </p>
                </div>

                @if ($lbModify)
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <a href="{{ route('lost_breakage.template') }}" title="{{ $isEn ? 'Download the 16-column Lost & Breakage Excel template' : 'Unduh template Excel 16 kolom Lost & Breakage' }}"
                            class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-slate-500 hover:text-navy hover:bg-slate-100 text-xs font-semibold whitespace-nowrap transition">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                            Template
                        </a>
                        <button type="button" id="lb-upload-toggle" aria-haspopup="dialog" onclick="window.openLostBreakageUpload && window.openLostBreakageUpload()"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 dark:bg-transparent dark:border-white/10 dark:hover:bg-white/5 text-navy text-xs font-semibold whitespace-nowrap transition cursor-pointer">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 20V8m0 0l-4 4m4-4l4 4M4 4h16"/></svg>
                            Import Excel
                        </button>
                        <button type="button" id="lb-manual-toggle" aria-haspopup="dialog"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-navy hover:bg-navy-light text-white text-xs font-semibold whitespace-nowrap transition cursor-pointer">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14M5 12h14"/></svg>
                            {{ $isEn ? 'Add Data' : 'Tambah Data' }}
                        </button>
                    </div>
                @endif
            </div>

            {{-- Status pembaruan & antrean laporan (diisi workspace.js) --}}
            <div id="lb-freshness" class="flex flex-wrap items-center gap-x-4 gap-y-1.5 pt-3 border-t border-slate-100 text-[11px] text-slate-500"></div>
        </div>

        {{-- Navigasi tab kategori --}}
        <nav aria-label="{{ $isEn ? 'Lost & Breakage categories' : 'Kategori Lost & Breakage' }}" class="flex gap-1 overflow-x-auto overflow-y-hidden px-3 sm:px-4 border-t border-slate-100">
            <button type="button" data-lb-category="all" aria-pressed="true"
                class="relative px-3.5 py-3 text-xs whitespace-nowrap transition cursor-pointer font-semibold text-navy border-b-2 border-navy">
                {{ $isEn ? 'Overview' : 'Ringkasan' }}
            </button>
            @foreach ($lbCategories as $catKey => $catMeta)
                <button type="button" data-lb-category="{{ $catKey }}" aria-pressed="false"
                    class="relative px-3.5 py-3 text-xs whitespace-nowrap transition cursor-pointer font-medium text-slate-500 hover:text-navy border-b-2 border-transparent">
                    {{ $isEn ? $catMeta['label_en'] : $catMeta['label'] }}
                </button>
            @endforeach
            <button type="button" data-lb-category="compare" aria-pressed="false"
                class="relative px-3.5 py-3 text-xs whitespace-nowrap transition cursor-pointer font-medium text-slate-500 hover:text-navy border-b-2 border-transparent">
                {{ $isEn ? 'Comparison' : 'Perbandingan' }}
            </button>
        </nav>
    </div>

    {{-- Bar Filter & Pengaturan Grafik 3D (selaras dengan Wastage & POMEC) --}}
    <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
        <label data-lb-period class="flex items-center gap-2 text-xs font-semibold text-slate-500">
            <span>{{ $isEn ? 'Period' : 'Periode' }}</span>
            <select id="lb-month-filter" aria-label="{{ $isEn ? 'Filter month' : 'Filter bulan' }}"
                class="{{ $field }} !w-auto font-semibold text-navy"></select>
        </label>
        <div data-lb-compare class="hidden flex items-center gap-2 text-xs font-semibold text-slate-500">
            <span>{{ $isEn ? 'Compare' : 'Bandingkan' }}</span>
            <select id="lb-cmp-a" aria-label="{{ $isEn ? 'Month' : 'Bulan' }}" class="{{ $field }} !w-auto font-semibold text-navy"></select>
            <span>vs</span>
            <select id="lb-cmp-b" aria-label="{{ $isEn ? 'Compared with' : 'Dibandingkan dengan' }}" class="{{ $field }} !w-auto font-semibold text-navy"></select>
        </div>
        <label class="flex items-center gap-2 text-xs font-semibold text-slate-500">
            <span>{{ $isEn ? 'Department' : 'Departemen' }}</span>
            <select id="lb-dept-filter" aria-label="{{ $isEn ? 'Filter department' : 'Filter departemen' }}"
                class="{{ $field }} !w-auto font-semibold text-navy"></select>
        </label>
        <div data-lb-period class="flex items-center gap-2 text-xs font-semibold text-slate-500">
            <span id="lb-view-label">{{ $isEn ? 'Chart by' : 'Grafik per' }}</span>
            <div role="group" aria-labelledby="lb-view-label" class="flex gap-1 p-1 rounded-xl bg-slate-100">
                @foreach (['day' => $isEn ? 'Day' : 'Hari', 'week' => $isEn ? 'Week' : 'Minggu', 'month' => $isEn ? 'Month' : 'Bulan'] as $key => $label)
                    <button type="button" data-lb-view="{{ $key }}" aria-pressed="{{ $key === 'day' ? 'true' : 'false' }}" class="{{ $pill }}">{{ $label }}</button>
                @endforeach
            </div>
        </div>
        <details data-lb-period class="relative group">
            <summary class="list-none inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 dark:bg-transparent dark:border-white/10 dark:hover:bg-white/5 text-navy text-xs font-semibold whitespace-nowrap transition cursor-pointer [&::-webkit-details-marker]:hidden">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 20V10m6 10V4m6 16v-7m4 7H2"/></svg>
                {{ $isEn ? 'Chart settings' : 'Pengaturan grafik' }}
                <svg class="w-3 h-3 transition group-open:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
            </summary>
            <div class="absolute left-0 z-20 mt-1 w-80 rounded-xl border border-slate-200 bg-white shadow-lg p-3 space-y-3">
                <div class="space-y-1">
                    <p class="text-[11px] font-semibold text-slate-500">{{ $isEn ? 'Chart type' : 'Jenis grafik' }}</p>
                    <div role="group" class="grid grid-cols-3 gap-1 p-1 rounded-xl bg-slate-100">
                        @foreach (['bar' => $isEn ? '3D Column' : 'Kolom 3D', 'line' => $isEn ? 'Line' : 'Garis', 'area' => 'Area', 'pie' => 'Pie', 'doughnut' => $isEn ? 'Doughnut' : 'Donat'] as $key => $label)
                            <button type="button" data-lb-chart="{{ $key }}" aria-pressed="{{ $key === 'bar' ? 'true' : 'false' }}" class="{{ $segBtn }}">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="space-y-1">
                    <p class="text-[11px] font-semibold text-slate-500">{{ $isEn ? 'Series layout' : 'Tata letak seri' }}</p>
                    <div role="group" class="flex gap-1 p-1 rounded-xl bg-slate-100">
                        @foreach (['stack' => $isEn ? 'Stacked' : 'Bertumpuk', 'group' => $isEn ? 'Grouped' : 'Berkelompok'] as $key => $label)
                            <button type="button" data-lb-stack="{{ $key }}" aria-pressed="{{ $key === 'stack' ? 'true' : 'false' }}" class="{{ $segBtn }}">{{ $label }}</button>
                        @endforeach
                    </div>
                    <p class="text-[10px] text-slate-400">{{ $isEn ? 'Same setting as Wastage & POMEC Control. Line charts are always grouped.' : 'Pengaturan ini sama dengan Wastage & POMEC Control. Grafik garis selalu berkelompok.' }}</p>
                </div>
                <p id="lb-chart-warning" class="hidden rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-2 text-[11px] text-amber-800"></p>
            </div>
        </details>
    </div>

    {{-- 4 Kartu Ringkasan KPI --}}
    <div id="lb-kpis" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="{{ $lbCard }} p-5 flex flex-col justify-between gap-2.5">
            <div class="flex items-center justify-between text-xs font-medium text-slate-500">
                <span>{{ $isEn ? 'Total Reports' : 'Total Laporan' }}</span>
                <span class="w-8 h-8 rounded-xl bg-navy/10 text-navy flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                </span>
            </div>
            <div id="lb-kpi-reports" class="text-2xl font-heading font-extrabold font-mono-num text-navy">0</div>
            <div id="lb-kpi-reports-sub" class="text-[11px] text-slate-400 pt-2 border-t border-slate-100">{{ $isEn ? 'Lost & Breakage batches' : 'Batch laporan tersimpan' }}</div>
        </div>

        <div class="{{ $lbCard }} p-5 flex flex-col justify-between gap-2.5">
            <div class="flex items-center justify-between text-xs font-medium text-slate-500">
                <span>{{ $isEn ? 'Total Incidents' : 'Total Kejadian (Items)' }}</span>
                <span class="w-8 h-8 rounded-xl bg-amber-50 text-amber-700 flex items-center justify-center font-bold text-xs shrink-0">INC</span>
            </div>
            <div id="lb-kpi-incidents" class="text-2xl font-heading font-extrabold font-mono-num text-navy">0</div>
            <div class="text-[11px] text-slate-400 pt-2 border-t border-slate-100">{{ $isEn ? 'Recorded incident rows' : 'Jumlah baris kejadian' }}</div>
        </div>

        <div class="{{ $lbCard }} p-5 flex flex-col justify-between gap-2.5">
            <div class="flex items-center justify-between text-xs font-medium text-slate-500">
                <span>{{ $isEn ? 'Total Qty (Pcs)' : 'Total Qty (Pcs)' }}</span>
                <span class="w-8 h-8 rounded-xl bg-rose-50 text-crimson-dark flex items-center justify-center font-bold text-xs shrink-0">QTY</span>
            </div>
            <div id="lb-kpi-qty" class="text-2xl font-heading font-extrabold font-mono-num text-navy">0</div>
            <div class="text-[11px] text-slate-400 pt-2 border-t border-slate-100">{{ $isEn ? 'Total units damaged/lost' : 'Total unit pecah / hilang' }}</div>
        </div>

        <div class="{{ $lbCard }} p-5 flex flex-col justify-between gap-2.5">
            <div class="flex items-center justify-between text-xs font-medium text-slate-500">
                <span>{{ $isEn ? 'Breakage Value (IDR)' : 'Total Breakage Value (IDR)' }}</span>
                <span class="w-8 h-8 rounded-xl bg-teal/10 text-teal flex items-center justify-center font-bold text-xs shrink-0">Rp</span>
            </div>
            <div id="lb-kpi-value" class="text-2xl font-heading font-extrabold font-mono-num text-teal">Rp 0</div>
            <div class="text-[11px] text-slate-400 pt-2 border-t border-slate-100">{{ $isEn ? 'Cumulative Breakage Value' : 'Akumulasi Breakage Value' }}</div>
        </div>
    </div>

    <div id="lb-main" class="space-y-4">
        {{-- Bagian Grafik 3D (utama + 2 komposisi donat/kolom 3D tepat di atas Rincian Data) --}}
        <div id="lb-charts-section" class="space-y-4">
            <div class="{{ $lbCard }} p-5 space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 id="lb-chart-title" class="text-sm font-heading font-bold text-navy"></h3>
                        <p id="lb-chart-note" class="text-xs text-slate-500"></p>
                    </div>
                    <div id="lb-metric" role="group" aria-label="{{ $isEn ? 'Chart shows' : 'Grafik menampilkan' }}" class="flex gap-1 p-1 rounded-xl bg-slate-100">
                        @foreach (['value' => 'Breakage Value (IDR)', 'qty' => 'Qty (Pcs)'] as $key => $label)
                            <button type="button" data-lb-metric="{{ $key }}" aria-pressed="{{ $key === 'value' ? 'true' : 'false' }}" class="{{ $pill }} !py-1">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="relative h-56 lg:h-64 2xl:h-72 w-full">
                    <canvas id="lb-chart-trend" role="img"></canvas>
                </div>
                <p id="lb-chart-hint" class="text-[11px] text-slate-500"></p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @foreach (['lb-share-category', 'lb-share-dept'] as $id)
                    <div id="{{ $id }}" class="{{ $lbCard }} p-5 space-y-3">
                        <div>
                            <h3 id="{{ $id }}-title" class="text-sm font-heading font-bold text-navy"></h3>
                            <p id="{{ $id }}-note" class="text-xs text-slate-500"></p>
                        </div>
                        <div class="flex items-center gap-5">
                            <div class="relative h-36 w-36 lg:h-44 lg:w-44 shrink-0">
                                <canvas id="{{ $id }}-chart" role="img"></canvas>
                                <div id="{{ $id }}-center" class="absolute inset-0 flex flex-col items-center justify-center text-center pointer-events-none"></div>
                            </div>
                            <ul id="{{ $id }}-legend" class="flex-1 min-w-0 max-w-sm space-y-2 text-xs"></ul>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Rincian Catatan Lost & Breakage (16 kolom sesuai Excel asli + Search) --}}
        <div class="{{ $lbCard }} overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 border-b border-slate-100">
                <div>
                    <h3 id="lb-records-title" class="text-sm font-heading font-bold text-navy">
                        {{ $isEn ? 'Lost & Breakage Item Details' : 'Rincian Data Lost & Breakage' }}
                    </h3>
                    <p class="text-xs text-slate-500">
                        {{ $isEn
                            ? 'Detailed records aligned with Date, Department, Location, Item Code, Description, Category, Qty, Unit Cost, Breakage Value, Cause & Action.'
                            : 'Rincian catatan sesuai kolom Excel (Date, Department, Location, Item Code, Description, Category, Qty, Unit Cost, Breakage Value, Cause & Action).' }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <input type="search" id="lb-search-input"
                        placeholder="{{ $isEn ? 'Search code / item / location / person…' : 'Cari kode / item / lokasi / nama…' }}"
                        class="w-56 px-3 py-1.5 text-xs rounded-xl border border-slate-200 bg-white text-navy focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal">
                </div>
            </div>
            <div class="overflow-x-auto">
                <table id="lb-records-table" class="w-full min-w-[1400px] text-left border-collapse text-xs">
                    <thead class="bg-slate-50/90 border-b border-slate-200 text-[11px] font-semibold uppercase tracking-wider text-slate-500"></thead>
                    <tbody id="lb-records-tbody" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
            <div id="lb-records-pagination"></div>
        </div>
    </div>

    {{-- Tab Perbandingan: perbandingan dua bulan per hari (seperti Wastage & POMEC) --}}
    <div id="lb-compare-view" class="hidden space-y-4">
        <div class="{{ $lbCard }} p-5 space-y-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 class="text-sm font-heading font-bold text-navy">{{ $isEn ? 'Monthly Comparison' : 'Perbandingan Bulanan' }}</h3>
                    <p class="text-xs text-slate-500">{{ $isEn ? 'Changes are calculated per recorded day, so an incomplete month is still compared fairly.' : 'Perubahan dihitung per hari tercatat, jadi bulan yang belum lengkap tetap dibandingkan dengan adil.' }}</p>
                </div>
                <div role="group" aria-label="{{ $isEn ? 'Chart shows' : 'Grafik menampilkan' }}" class="flex gap-1 p-1 rounded-xl bg-slate-100">
                    @foreach (['value' => 'Breakage Value (IDR)', 'qty' => 'Qty (Pcs)'] as $key => $label)
                        <button type="button" data-lb-metric="{{ $key }}" aria-pressed="{{ $key === 'value' ? 'true' : 'false' }}" class="{{ $pill }} !py-1">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
            <p id="lb-cmp-summary" class="rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200/80 px-4 py-3 text-xs leading-relaxed text-slate-600"></p>
            <dl id="lb-cmp-kpis" class="grid grid-cols-1 sm:grid-cols-3 gap-4"></dl>
            <div class="space-y-2">
                <p id="lb-cmp-chart-label" class="text-xs font-semibold text-navy"></p>
                <div class="relative h-56 lg:h-64 2xl:h-72 w-full">
                    <canvas id="lb-cmp-chart" role="img"></canvas>
                </div>
            </div>
        </div>

        <div class="{{ $lbCard }} p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-heading font-bold text-navy">{{ $isEn ? 'Trend' : 'Tren' }}</h3>
                    <p class="text-xs text-slate-500">{{ $isEn ? 'Category applies to both charts below.' : 'Pilihan kategori berlaku untuk kedua grafik di bawah.' }}</p>
                </div>
                <div role="group" aria-label="{{ $isEn ? 'Category' : 'Kategori' }}" class="flex flex-wrap gap-1 p-1 rounded-xl bg-slate-100">
                    <button type="button" data-lb-cmp-group="all" aria-pressed="true" class="{{ $pill }} !py-1">{{ $isEn ? 'All' : 'Semua' }}</button>
                    @foreach ($lbCategories as $catKey => $catMeta)
                        <button type="button" data-lb-cmp-group="{{ $catKey }}" aria-pressed="false" class="{{ $pill }} !py-1">{{ $isEn ? $catMeta['label_en'] : $catMeta['label'] }}</button>
                    @endforeach
                </div>
            </div>
            <div class="space-y-2">
                <div>
                    <p class="text-xs font-semibold text-navy">{{ $isEn ? 'Monthly trend' : 'Tren bulanan' }}</p>
                    <p id="lb-cmp-monthly-note" class="text-[11px] text-slate-500"></p>
                </div>
                <div class="relative h-56 lg:h-64 2xl:h-72 w-full">
                    <canvas id="lb-cmp-monthly" role="img"></canvas>
                </div>
            </div>
            <div class="space-y-2 pt-4 border-t border-slate-100">
                <div>
                    <p class="text-xs font-semibold text-navy">{{ $isEn ? 'Day by day' : 'Per tanggal' }}</p>
                    <p id="lb-cmp-daily-note" class="text-[11px] text-slate-500"></p>
                </div>
                <div class="relative h-56 lg:h-64 2xl:h-72 w-full">
                    <canvas id="lb-cmp-daily" role="img"></canvas>
                </div>
            </div>
        </div>

        <div class="{{ $lbCard }} overflow-x-auto">
            <table class="w-full min-w-[640px] text-left border-collapse text-xs">
                <thead class="bg-slate-50/90 border-b border-slate-200 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="py-3 px-5">{{ $isEn ? 'Category' : 'Kategori' }}</th>
                        <th id="lb-cmp-head-a" class="py-3 px-5 text-right"></th>
                        <th id="lb-cmp-head-b" class="py-3 px-5 text-right"></th>
                        <th class="py-3 px-5 text-right">{{ $isEn ? 'Change per day' : 'Perubahan per hari' }}</th>
                    </tr>
                </thead>
                <tbody id="lb-cmp-rows" class="divide-y divide-slate-100"></tbody>
            </table>
        </div>
    </div>

    {{-- Daftar Batch Laporan Lost & Breakage: Draft → Menunggu HOD → Diperiksa → Menunggu GM → Final --}}
    <section class="{{ $lbCard }} overflow-hidden" aria-labelledby="lb-reports-title">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 border-b border-slate-100">
            <div>
                <h3 id="lb-reports-title" class="text-sm font-heading font-bold text-navy">
                    {{ $isEn ? 'Lost & Breakage Reports' : 'Laporan Lost & Breakage' }}
                    <span id="lb-batch-count" class="ml-1 font-mono-num text-slate-500"></span>
                </h3>
                <p class="text-xs text-slate-500">{{ $isEn ? 'Each upload or entry forms one F&B report for Head of Department and GM approval.' : 'Setiap unggahan atau input menjadi satu laporan untuk persetujuan Head of Department lalu GM.' }}</p>
            </div>
            <div role="group" aria-label="Status" class="flex flex-wrap gap-1 p-1 rounded-xl bg-slate-100">
                @foreach ($isEn
                    ? ['all' => 'All', 'draft' => 'Draft', 'submitted' => 'Awaiting HOD', 'in_review' => 'In review', 'returned' => 'Returned', 'reviewed' => 'Awaiting GM', 'approved' => 'Final']
                    : ['all' => 'Semua', 'draft' => 'Draft', 'submitted' => 'Menunggu HOD', 'in_review' => 'Diperiksa', 'returned' => 'Dikembalikan', 'reviewed' => 'Menunggu GM', 'approved' => 'Final'] as $key => $label)
                    <button type="button" data-lb-status="{{ $key }}" aria-pressed="{{ $key === 'all' ? 'true' : 'false' }}" class="{{ $pill }} !py-1">{{ $label }} <span data-count class="font-mono-num text-slate-400"></span></button>
                @endforeach
            </div>
        </div>
        <div class="overflow-x-auto">
            <table id="lb-reports-table" class="w-full min-w-[860px] text-left border-collapse text-xs">
                <thead class="bg-slate-50/90 border-b border-slate-200 text-[11px] font-semibold uppercase tracking-wider text-slate-500"></thead>
                <tbody id="lb-reports-tbody" class="divide-y divide-slate-100"></tbody>
            </table>
        </div>
        <div id="lb-reports-pagination"></div>
    </section>
</div>

{{-- Dialog Tambah Data Manual sesuai 16 Kolom Excel Swiss-Belhotel --}}
@if ($lbModify)
    <dialog id="lb-manual-panel" aria-labelledby="lb-manual-title"
        class="m-auto w-[calc(100%-2rem)] max-w-3xl max-h-[90vh] p-0 rounded-2xl bg-white text-slate-900 border border-slate-200 shadow-2xl backdrop:bg-slate-900/50 open:flex flex-col overflow-hidden">
        <form id="lb-manual-form" class="flex flex-col min-h-0">
            <div class="flex items-start justify-between gap-3 px-6 py-4 border-b border-slate-100">
                <div>
                    <h3 id="lb-manual-title" class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Add Lost & Breakage Data' : 'Tambah Data Lost & Breakage' }}</h3>
                    <p class="text-xs text-slate-500">{{ $isEn ? 'Aligned with the 16-column Excel sheet. Breakage Value is calculated automatically.' : 'Selaras dengan 16 kolom template Excel. Breakage Value (IDR) dihitung otomatis.' }}</p>
                </div>
                <button type="button" data-lb-manual-close aria-label="{{ $isEn ? 'Close' : 'Tutup' }}" class="p-1.5 rounded-lg text-slate-400 hover:text-navy hover:bg-slate-100 transition cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="px-6 py-5 overflow-y-auto space-y-4">
                <p id="lb-manual-fix-note" class="hidden rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800"></p>
                <input type="hidden" name="replace_report_id" value="">

                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3.5">
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>Date</span>
                        <input type="date" name="record_date" required max="{{ now()->timezone('Asia/Makassar')->format('Y-m-d') }}" value="{{ now()->timezone('Asia/Makassar')->format('Y-m-d') }}" class="{{ $field }} font-normal font-mono-num">
                    </label>
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>Department</span>
                        <input type="text" name="department_name" list="lb-dept-list" required maxlength="60" value="F&B" placeholder="F&B / Kitchen / Banquet" class="{{ $field }} font-normal">
                    </label>
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>Location</span>
                        <input type="text" name="location" required maxlength="100" placeholder="Swiss Cafe / Banquet / Room" class="{{ $field }} font-normal">
                    </label>
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>Category</span>
                        <select name="category" required class="{{ $field }} font-normal">
                            @foreach ($lbCategories as $catKey => $catMeta)
                                <option value="{{ $catKey }}">{{ $isEn ? $catMeta['label_en'] : $catMeta['label'] }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3.5">
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>Item Code</span>
                        <input type="text" name="item_code" maxlength="40" placeholder="WG-0001 / RG-0001" class="{{ $field }} font-normal font-mono-num">
                    </label>
                    <label class="block sm:col-span-2 text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>Item Description</span>
                        <input type="text" name="item_name" required maxlength="120" placeholder="Water Goblet / Dinner Plate" class="{{ $field }} font-normal">
                    </label>
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>{{ $isEn ? 'Record ID (optional)' : 'ID Laporan (opsional)' }}</span>
                        <input type="text" name="record_code" maxlength="50" pattern="[A-Za-z0-9._-]+" placeholder="LB-YYYYMMDD-001" class="{{ $field }} font-normal font-mono-num">
                    </label>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>Qty (Pcs)</span>
                        <input type="number" name="qty" required min="1" step="1" value="1" inputmode="numeric" data-lb-calc class="{{ $field }} font-normal font-mono-num">
                    </label>
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>Unit Cost (IDR)</span>
                        <input type="number" name="unit_price" min="0" step="1" value="0" inputmode="decimal" data-lb-calc class="{{ $field }} font-normal font-mono-num">
                    </label>
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>Cause</span>
                        <input type="text" name="cause" list="lb-cause-list" maxlength="255" placeholder="Staff Handling / Guest Damage" class="{{ $field }} font-normal">
                    </label>
                </div>

                <div class="flex flex-wrap items-center gap-x-6 gap-y-1 rounded-xl bg-slate-50 border border-slate-200/80 px-4 py-2.5 text-xs">
                    <span class="text-slate-500">Qty: <strong id="lb-manual-total-qty" class="font-mono-num text-navy">1 pcs</strong></span>
                    <span class="text-slate-500">Breakage Value (IDR): <strong id="lb-manual-total-val" class="font-mono-num text-teal">Rp 0</strong></span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3.5">
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>L &amp; B By</span>
                        <input type="text" name="lb_by" maxlength="100" placeholder="Nama / Trainee" class="{{ $field }} font-normal">
                    </label>
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>Reported By</span>
                        <input type="text" name="reported_by" maxlength="100" placeholder="Pelapor" class="{{ $field }} font-normal">
                    </label>
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>Verified By</span>
                        <input type="text" name="verified_by" maxlength="100" value="Supervisor" class="{{ $field }} font-normal">
                    </label>
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>Action</span>
                        <input type="text" name="action" list="lb-action-list" maxlength="100" value="Monitor" class="{{ $field }} font-normal">
                    </label>
                </div>

                <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                    <span>Remarks</span>
                    <input type="text" name="remarks" maxlength="1000" placeholder="mis. Terjatuh pada saat clear up / Ditemukan chips saat monthly inventory" class="{{ $field }} font-normal">
                </label>

                <datalist id="lb-dept-list">
                    @foreach ($lbDepartments as $d)
                        <option value="{{ $d }}">
                    @endforeach
                </datalist>
                <datalist id="lb-cause-list">
                    @foreach ($lbCauses as $c)
                        <option value="{{ $c }}">
                    @endforeach
                </datalist>
                <datalist id="lb-action-list">
                    @foreach ($lbActions as $a)
                        <option value="{{ $a }}">
                    @endforeach
                </datalist>

                <p id="lb-manual-error" role="alert" class="hidden rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700"></p>
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2 px-6 py-4 border-t border-slate-100 bg-slate-50">
                <button type="button" data-lb-manual-close class="py-2 px-4 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-navy text-xs font-semibold transition cursor-pointer">{{ $isEn ? 'Cancel' : 'Batal' }}</button>
                <button type="submit" value="draft" class="py-2 px-4 rounded-xl border border-navy/30 bg-white text-navy hover:bg-navy/5 text-xs font-semibold transition cursor-pointer disabled:opacity-50">{{ $isEn ? 'Save as Draft' : 'Simpan Draft' }}</button>
                <button type="submit" value="submit" class="py-2 px-4 rounded-xl bg-navy hover:bg-navy-light text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50">{{ $isEn ? 'Send to HOD' : 'Kirim ke HOD' }}</button>
            </div>
        </form>
    </dialog>

    {{-- Dialog Import Excel/CSV Incremental (SHA-256 + Fingerprint Kejadian → Draft / Kirim ke HOD) --}}
    <dialog id="lb-import-modal" aria-labelledby="lb-upload-title"
        class="m-auto w-[calc(100%-2rem)] max-w-3xl max-h-[90vh] p-0 rounded-2xl bg-white text-slate-900 border border-slate-200 shadow-2xl backdrop:bg-slate-900/50 open:flex flex-col overflow-hidden">
        <div class="flex items-start justify-between gap-3 px-6 py-4 border-b border-slate-100">
            <div>
                <h3 id="lb-upload-title" class="text-base font-heading font-bold text-navy">
                    {{ $isEn ? 'Upload Lost & Breakage Excel / CSV' : 'Unggah File Excel / CSV Lost & Breakage' }}
                </h3>
                <p class="text-xs text-slate-500">
                    {{ $isEn
                        ? 'Upload your 16-column sheet (Date, Department, Location, Item Code, Item Description, Category, Qty, Unit Cost, Value, Cause, L&B By, Reported/Verified By, Action, Remarks, Month).'
                        : 'Unggah file Excel/CSV 16 kolom (Date s.d. Month). Kejadian yang sudah tersimpan dilewati otomatis; hanya data baru yang disimpan.' }}
                </p>
            </div>
            <button type="button" data-lb-close aria-label="{{ $isEn ? 'Close' : 'Tutup' }}"
                class="p-1.5 rounded-lg text-slate-400 hover:text-navy hover:bg-slate-100 transition cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="px-6 py-5 space-y-4 overflow-y-auto">
            <form id="lb-preview-form" class="space-y-3">
                @csrf
                <input type="hidden" name="replace_report_id" value="">
                <p id="lb-replace-note" class="hidden rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800"></p>
                <div class="relative flex items-center gap-3 rounded-xl border border-dashed border-slate-300 hover:border-teal focus-within:border-teal focus-within:ring-2 focus-within:ring-teal/25 px-4 py-4 transition">
                    <span class="w-10 h-10 rounded-xl bg-cyan-50 text-teal flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span id="lb-file-name" data-empty="{{ $isEn ? 'Choose a file or drop it here' : 'Pilih file atau seret ke sini' }}"
                            class="block text-xs font-semibold text-navy truncate">{{ $isEn ? 'Choose a file or drop it here' : 'Pilih file atau seret ke sini' }}</span>
                        <span id="lb-file-info" data-empty="{{ $isEn ? '.xlsx, .xls, or .csv up to 5 MB' : '.xlsx, .xls, atau .csv, maksimal 5 MB' }}"
                            class="block text-[11px] text-slate-500">{{ $isEn ? '.xlsx, .xls, or .csv up to 5 MB' : '.xlsx, .xls, atau .csv, maksimal 5 MB' }}</span>
                    </span>
                    <span class="hidden sm:inline-block px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-semibold text-navy shrink-0">{{ $isEn ? 'Browse' : 'Cari file' }}</span>
                    <input type="file" name="excel_file" id="lb-excel-file" accept=".xlsx,.xls,.csv" required aria-label="{{ $isEn ? 'Excel file' : 'File Excel' }}"
                        class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                </div>
            </form>

            <div id="lb-hash-banner" role="status" class="hidden"></div>

            <div id="lb-preview-area" class="hidden max-h-64 overflow-auto border border-slate-200 rounded-xl">
                <table class="w-full min-w-[740px] text-left border-collapse text-xs" id="lb-preview-table">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 sticky top-0">
                        <tr>
                            <th class="py-2.5 px-3">Date</th>
                            <th class="py-2.5 px-3">Dept / Location</th>
                            <th class="py-2.5 px-3">Item Code &amp; Description</th>
                            <th class="py-2.5 px-3">Category</th>
                            <th class="py-2.5 px-3 text-right">Qty</th>
                            <th class="py-2.5 px-3 text-right">Breakage Value</th>
                            <th class="py-2.5 px-3">Cause / L&amp;B By</th>
                            <th class="py-2.5 px-3">Status</th>
                        </tr>
                    </thead>
                    <tbody id="lb-preview-tbody" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4 border-t border-slate-100 bg-slate-50">
            <p class="text-[11px] text-slate-500">{{ $isEn ? 'Nothing is saved until you confirm.' : 'Belum ada yang tersimpan sebelum dikonfirmasi.' }}</p>
            <div class="flex items-center gap-2 ml-auto">
                <button type="button" data-lb-close
                    class="py-2 px-4 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-navy text-xs font-semibold transition cursor-pointer">{{ $isEn ? 'Cancel' : 'Batal' }}</button>
                <button type="submit" form="lb-preview-form" id="lb-preview-btn"
                    data-busy="{{ $isEn ? 'Checking…' : 'Memeriksa…' }}"
                    class="py-2 px-4 rounded-xl bg-teal hover:bg-teal-light text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50">{{ $isEn ? 'Check File' : 'Periksa File' }}</button>
                <button type="button" id="lb-draft-btn"
                    class="hidden py-2 px-4 rounded-xl border border-navy/30 bg-white text-navy hover:bg-navy/5 text-xs font-semibold transition cursor-pointer disabled:opacity-50">{{ $isEn ? 'Save as Draft' : 'Simpan Draft' }}</button>
                <button type="button" id="lb-commit-btn"
                    class="hidden py-2 px-4 rounded-xl bg-navy hover:bg-navy-light text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50"></button>
            </div>
        </div>
    </dialog>

    {{-- Script Preview & Commit Upload Excel/CSV (Pola POMEC & Wastage Incremental Upload) --}}
    <script>
        (function () {
            const isEn = @json($isEn);
            let currentPreviewToken = null;
            const dialog = document.getElementById('lb-import-modal');
            const form = document.getElementById('lb-preview-form');
            const fileInput = document.getElementById('lb-excel-file');
            const fileNameEl = document.getElementById('lb-file-name');
            const fileInfoEl = document.getElementById('lb-file-info');
            const banner = document.getElementById('lb-hash-banner');
            const previewArea = document.getElementById('lb-preview-area');
            const previewTbody = document.getElementById('lb-preview-tbody');
            const previewBtn = document.getElementById('lb-preview-btn');
            const draftBtn = document.getElementById('lb-draft-btn');
            const commitBtn = document.getElementById('lb-commit-btn');

            if (!dialog || !form) return;

            const escHtml = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
            }[c]));

            const fmtRp = (v) => 'Rp ' + Math.round(Number(v || 0)).toLocaleString('id-ID');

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

            window.openLostBreakageUpload = function (rpt = null) {
                form.reset();
                renderFileInfo();
                resetPreview();
                form.elements.replace_report_id.value = rpt ? rpt.id : '';
                const note = document.getElementById('lb-replace-note');
                note.classList.toggle('hidden', !rpt);
                note.textContent = rpt
                    ? (isEn ? `Correcting ${rpt.report_code}: items in this file replace the returned report and are sent to the HOD again.` : `Memperbaiki ${rpt.report_code}: item di file ini mengganti laporan yang dikembalikan, lalu dikirim lagi ke HOD.`)
                        + (rpt.review_note ? ` ${isEn ? 'Note' : 'Catatan'}: ${rpt.review_note}` : '')
                    : '';
                dialog.showModal();
            };

            dialog.querySelectorAll('[data-lb-close]').forEach((btn) => btn.addEventListener('click', () => dialog.close()));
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
                    const res = await fetch("{{ route('lost_breakage.preview') }}", {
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
                        const lines = [];
                        if (validCount) {
                            lines.push(isEn
                                ? `New: ${validCount} incidents · ${p.total_qty} pcs (${fmtRp(p.total_value)}).`
                                : `Baru: ${validCount} kejadian · ${p.total_qty} pcs (${fmtRp(p.total_value)}).`);
                        } else {
                            lines.push(isEn ? 'No new valid records found.' : 'Tidak ada catatan baru yang bisa disimpan.');
                        }
                        if (p.existing_count) {
                            lines.push(isEn ? `${p.existing_count} identical records already saved earlier, skipped.` : `${p.existing_count} kejadian yang sama persis sudah tersimpan, dilewati.`);
                        }
                        if (p.changed_count) {
                            lines.push(isEn ? `${p.changed_count} records differ from saved rows and are not overwritten.` : `${p.changed_count} kejadian berbeda dengan yang tersimpan dan tidak ditimpa.`);
                        }
                        if (p.error_count) {
                            lines.push(isEn ? `${p.error_count} rows have problems and are skipped.` : `${p.error_count} baris bermasalah dan dilewati.`);
                        }
                        message = lines.join('\n');
                        const warnings = Number(p.changed_count || 0) || Number(p.error_count || 0);
                        tone = canSave && !warnings ? 'ok' : 'warn';
                    }
                    showBanner(message, tone);

                    const statusLabel = isEn
                        ? { valid: 'New', changed: 'Differs', error: 'Problem', existing: 'Saved' }
                        : { valid: 'Baru', changed: 'Berbeda', error: 'Bermasalah', existing: 'Tersimpan' };
                    const statusTone = {
                        valid: 'bg-emerald-50 text-emerald-700',
                        changed: 'bg-amber-50 text-amber-800',
                        error: 'bg-rose-50 text-crimson-dark',
                        existing: 'bg-slate-100 text-slate-500',
                    };
                    const rank = { error: 0, changed: 1, valid: 2, existing: 3 };
                    const shown = rows
                        .map((r) => ({ ...r, status: r.status || (r.is_valid ? 'valid' : 'error') }))
                        .filter((r) => r.status !== 'existing')
                        .sort((a, b) => (rank[a.status] ?? 9) - (rank[b.status] ?? 9));

                    previewTbody.innerHTML = shown.map((r) => `
                        <tr>
                            <td class="py-2 px-3 font-mono-num text-slate-600 whitespace-nowrap">${escHtml(r.date || '-')}</td>
                            <td class="py-2 px-3 whitespace-nowrap">
                                <div class="font-semibold text-navy">${escHtml(r.department_name || '-')}</div>
                                <div class="text-[10px] text-slate-400">${escHtml(r.location || '-')}</div>
                            </td>
                            <td class="py-2 px-3">
                                <div class="font-medium text-navy">${escHtml(r.item_name || '-')}</div>
                                <div class="text-[10px] font-mono-num text-teal">${escHtml(r.item_code || '-')}</div>
                                ${r.errors?.length ? `<div class="text-[11px] mt-0.5 ${r.status === 'changed' ? 'text-amber-800' : 'text-crimson-dark'}">${escHtml(r.errors.join(', '))}</div>` : ''}
                            </td>
                            <td class="py-2 px-3 whitespace-nowrap text-slate-600">${escHtml(r.raw_category || r.category || '-')}</td>
                            <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap">${Number(r.qty || 0)}</td>
                            <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap">${fmtRp(r.total_value)}</td>
                            <td class="py-2 px-3">
                                <div class="text-slate-700">${escHtml(r.cause || '-')}</div>
                                <div class="text-[10px] text-slate-400">${escHtml(r.lb_by || '-')}</div>
                            </td>
                            <td class="py-2 px-3 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold ${statusTone[r.status] || statusTone.error}">${escHtml(statusLabel[r.status] || r.status)}</span>
                            </td>
                        </tr>
                    `).join('');

                    if (draftBtn) {
                        draftBtn.disabled = false;
                        draftBtn.classList.toggle('hidden', !canSave || !!form.elements.replace_report_id.value);
                    }
                    if (commitBtn) {
                        commitBtn.disabled = false;
                        commitBtn.textContent = isEn
                            ? `Send ${validCount} Incident${validCount === 1 ? '' : 's'} to HOD`
                            : `Kirim ${validCount} Data ke HOD`;
                        commitBtn.classList.toggle('hidden', !canSave);
                    }
                    previewBtn.classList.toggle('hidden', canSave);
                    previewArea?.classList.toggle('hidden', !shown.length || isDupFile);
                } catch {
                    showBanner(isEn ? 'Network or server error occurred.' : 'Terjadi kesalahan jaringan atau server.', 'error');
                } finally {
                    previewBtn.disabled = false;
                    previewBtn.textContent = originalLabel;
                }
            });

            async function submitCommit(intent, activeBtn) {
                if (!currentPreviewToken || !activeBtn || activeBtn.disabled) return;
                const originalLabel = activeBtn.textContent;
                if (draftBtn) draftBtn.disabled = true;
                if (commitBtn) commitBtn.disabled = true;
                activeBtn.textContent = isEn ? 'Saving…' : 'Menyimpan…';

                try {
                    const res = await fetch("{{ route('lost_breakage.commit') }}", {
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
                    window.applyLostBreakageCommit?.(data);
                } catch {
                    showBanner(isEn ? 'Failed to reach server.' : 'Gagal menghubungi server.', 'error');
                    if (draftBtn) draftBtn.disabled = false;
                    if (commitBtn) commitBtn.disabled = false;
                    activeBtn.textContent = originalLabel;
                }
            }

            draftBtn?.addEventListener('click', () => submitCommit('draft', draftBtn));
            commitBtn?.addEventListener('click', () => submitCommit('submit', commitBtn));
        })();
    </script>
@endif
