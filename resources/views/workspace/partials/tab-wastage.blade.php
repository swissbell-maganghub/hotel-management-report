{{-- [WASTAGE-REPORT] Halaman Wastage Report, pola sama dengan POMEC Control. Isi kartu, grafik, dan tabel dirender workspace.js. --}}
@php
    $isEn = $locale === 'en';
    $wCard = 'bg-white border border-slate-200/80 rounded-2xl shadow-[0_1px_3px_rgba(15,23,42,0.04)]';
    $field = 'w-full px-3 py-2 text-xs rounded-xl border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal';
    $fnbName = $departments->firstWhere('code', 'FNB')?->localizedName($locale) ?? 'Food & Beverage';
    $wasteFields = \App\Models\WastageRecord::WASTE_FIELDS;
    // Kelompok kategori = tab rincian (seperti tab per utilitas di POMEC).
    $wasteGroups = [
        'Buffet' => $isEn ? 'Buffet' : 'Buffet',
        'Preparation' => $isEn ? 'Preparation' : 'Preparation',
        'Plate' => 'Plate Waste',
        'Breakfast' => 'Breakfast',
    ];
    // Label bulan untuk modal pratinjau PDF (isi sebenarnya diatur workspace.js saat dibuka).
    $wastageSelectedPeriod = $wastageSelectedPeriod ?? date('Y-m');
    $selectedPeriodLabel = \Carbon\Carbon::parse("{$wastageSelectedPeriod}-01")->locale($isEn ? 'en' : 'id')->translatedFormat('F Y');
    $wastageInputOnly = $wastageInputOnly ?? false;
    $wastageReadOnly = $wastageReadOnly ?? false;
    $segBtn = 'px-3 py-1 rounded-lg text-xs font-semibold whitespace-nowrap text-slate-500 hover:text-navy aria-pressed:bg-white aria-pressed:!text-navy aria-pressed:shadow-sm dark:aria-pressed:bg-[#2C374B] dark:aria-pressed:!text-white disabled:opacity-40 disabled:cursor-not-allowed transition cursor-pointer';
    $pill = 'px-3 py-1.5 rounded-lg text-xs font-semibold text-slate-500 hover:text-navy aria-pressed:bg-white aria-pressed:!text-navy aria-pressed:shadow-sm dark:aria-pressed:bg-[#2C374B] dark:aria-pressed:!text-white transition cursor-pointer';
@endphp

<div id="wastage-root" class="space-y-5" data-fields='@json($wasteFields)' data-groups='@json($wasteGroups)'
    data-input-only="{{ $wastageInputOnly ? '1' : '0' }}" data-read-only="{{ $wastageReadOnly ? '1' : '0' }}" data-can-delete="{{ ($canDeleteWastage ?? false) ? '1' : '0' }}"
    data-export-excel="{{ route('wastage.export.excel') }}" data-export-pdf="{{ route('wastage.export.monthly.pdf') }}">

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

    {{-- Tiga lapis seperti POMEC: (1) judul + aksi input, (2) tab, (3) filter + ekspor di atas isi. --}}
    <div class="{{ $wCard }}">
        <div class="p-4 space-y-3.5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="space-y-1 min-w-0 max-w-3xl">
                    <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                        @if ($user->canAccessAllDepartments() || count($user->accessibleDepartmentIds()) > 1)
                            <button type="button" onclick="selectReportDepartment('')" class="font-semibold text-teal hover:underline cursor-pointer">{{ $isEn ? 'Department Reports' : 'Laporan Departemen' }}</button>
                            <span aria-hidden="true">&rsaquo;</span>
                            <button type="button" onclick="selectReportDepartment('FNB')" class="font-semibold text-teal hover:underline cursor-pointer">{{ $fnbName }}</button>
                        @else
                            <span>{{ $fnbName }}</span>
                        @endif
                        <span aria-hidden="true">&rsaquo;</span>
                        <span aria-current="page" class="font-semibold text-navy">Wastage Report</span>
                    </nav>
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="exec-icon" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => 'wastage', 'threeD' => true])</span>
                        <h2 class="text-lg font-heading font-extrabold text-navy truncate">Wastage Report{{ $wastageInputOnly ? ($isEn ? ' · Daily Data Input' : ' · Input Data Harian') : '' }}</h2>
                    </div>
                    <p class="text-xs text-slate-500">
                        @if ($wastageInputOnly)
                            {{ $isEn ? 'Upload the Excel file or add data manually, then send it to the Head of Department. Check below which dates are still missing and the status of your reports.' : 'Unggah file Excel atau tambah data manual, lalu kirim ke Head of Department. Cek di bawah tanggal yang belum diisi dan status laporan Anda.' }}
                        @elseif ($wastageReadOnly)
                            {{ $isEn ? 'Daily F&B food waste per category and per guest cover. Reports not yet final are marked with their approval status.' : 'Sisa makanan harian F&B per kategori dan per cover tamu. Laporan yang belum final ditandai dengan status persetujuannya.' }}
                        @else
                            {{ $isEn ? 'Daily F&B food waste in KG per category and per guest cover, compiled from the kitchen daily records and verified by the Head of Department.' : 'Sisa makanan (food waste) harian F&B dalam KG per kategori dan per cover tamu, disusun dari pencatatan harian dapur dan diverifikasi oleh Head of Department.' }}
                        @endif
                    </p>
                </div>
                @if ($canModifyWastage)
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <a href="{{ route('wastage.template') }}" title="{{ $isEn ? 'Download the daily Excel template' : 'Unduh template Excel harian' }}"
                            class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-slate-500 hover:text-navy hover:bg-slate-100 text-xs font-semibold whitespace-nowrap transition">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                            Template
                        </a>
                        <button type="button" id="wastage-upload-toggle" aria-haspopup="dialog" onclick="window.openWastageUpload && window.openWastageUpload()"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 dark:bg-transparent dark:border-white/10 dark:hover:bg-white/5 text-navy text-xs font-semibold whitespace-nowrap transition cursor-pointer">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 20V8m0 0l-4 4m4-4l4 4M4 4h16"/></svg>
                            Import Excel
                        </button>
                        <button type="button" id="wastage-manual-toggle" aria-haspopup="dialog"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-navy hover:bg-navy-light text-white text-xs font-semibold whitespace-nowrap transition cursor-pointer">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14M5 12h14"/></svg>
                            {{ $isEn ? 'Add Data' : 'Tambah Data' }}
                        </button>
                    </div>
                @endif
            </div>
            {{-- Status pembaruan: data terakhir, hari tertinggal, antrean laporan (diisi workspace.js). --}}
            <div id="wastage-freshness" class="flex flex-wrap items-center gap-x-4 gap-y-1.5 pt-3 border-t border-slate-100 text-2xs text-slate-500"></div>
        </div>

        @unless ($wastageInputOnly)
            @php
                $wastageTabIcons = [
                    'all' => 'home',
                    'Buffet' => 'FNB',
                    'Preparation' => 'clipboard-text',
                    'Plate' => 'wastage',
                    'Breakfast' => 'FO',
                    'compare' => 'executive',
                ];
            @endphp
            <nav aria-label="{{ $isEn ? 'Wastage sections' : 'Bagian Wastage' }}" class="flex gap-1 overflow-x-auto overflow-y-hidden px-3 sm:px-4 border-t border-slate-100">
                {{-- GM/IT Admin: ringkasan Wastage sudah ada di overview departemen F&B, jadi tab Ringkasan tidak diulang. --}}
                @foreach (($user->canAccessAllDepartments() || count($user->accessibleDepartmentIds()) > 1 ? [] : ['all' => $isEn ? 'Overview' : 'Ringkasan']) + $wasteGroups + ['compare' => $isEn ? 'Comparison' : 'Perbandingan'] as $key => $label)
                    <button type="button" data-wastage-open="{{ $key }}" aria-pressed="false" class="wastage-tab inline-flex items-center gap-1.5 px-3 py-2.5 -mb-px border-b-2 border-transparent text-xs font-semibold whitespace-nowrap text-slate-500 hover:text-navy aria-pressed:border-teal aria-pressed:text-navy transition cursor-pointer">
                        <span class="nav-ico w-4 h-4" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $wastageTabIcons[$key] ?? 'wastage', 'threeD' => true])</span>
                        <span>{{ $label }}</span>
                    </button>
                @endforeach
            </nav>
        @endunless
    </div>

    @unless ($wastageInputOnly)
        {{-- Filter tahun & periode di kiri (seragam dengan Lost & Breakage), ekspor di kanan. --}}
        <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
            <label class="flex items-center gap-2 text-xs font-semibold text-slate-500">
                <span>{{ $isEn ? 'Year' : 'Tahun' }}</span>
                <select id="wastage-year-filter" aria-label="{{ $isEn ? 'Filter year' : 'Filter tahun' }}"
                    class="{{ $field }} !w-auto font-semibold font-mono-num text-navy"></select>
            </label>
            <label data-wastage-period class="flex items-center gap-2 text-xs font-semibold text-slate-500">
                <span>{{ $isEn ? 'Period' : 'Periode' }}</span>
                <select id="wastage-month-filter" aria-label="{{ $isEn ? 'Filter month' : 'Filter bulan' }}"
                    class="{{ $field }} !w-auto font-semibold text-navy"></select>
            </label>
            <div data-wastage-compare class="hidden flex items-center gap-2 text-xs font-semibold text-slate-500">
                <span>{{ $isEn ? 'Compare' : 'Bandingkan' }}</span>
                <select id="wastage-cmp-a" aria-label="{{ $isEn ? 'Month' : 'Bulan' }}" class="{{ $field }} !w-auto font-semibold text-navy"></select>
                <span>vs</span>
                <select id="wastage-cmp-b" aria-label="{{ $isEn ? 'Compared with' : 'Dibandingkan dengan' }}" class="{{ $field }} !w-auto font-semibold text-navy"></select>
            </div>
            <div data-wastage-period class="flex items-center gap-2 text-xs font-semibold text-slate-500">
                <span id="wastage-view-label">{{ $isEn ? 'Chart by' : 'Grafik per' }}</span>
                <div role="group" aria-labelledby="wastage-view-label" class="flex gap-1 p-1 rounded-xl bg-slate-100">
                    @foreach (['day' => $isEn ? 'Day' : 'Hari', 'week' => $isEn ? 'Week' : 'Minggu', 'month' => $isEn ? 'Month' : 'Bulan'] as $key => $label)
                        <button type="button" data-wastage-view="{{ $key }}" aria-pressed="false" class="{{ $pill }}">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
            {{-- Pengaturan grafik yang sama dengan POMEC (pilihan disimpan sekali untuk kedua halaman). --}}
            <details data-wastage-period class="relative group">
                <summary class="list-none inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 dark:bg-transparent dark:border-white/10 dark:hover:bg-white/5 text-navy text-xs font-semibold whitespace-nowrap transition cursor-pointer [&::-webkit-details-marker]:hidden">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 20V10m6 10V4m6 16v-7m4 7H2"/></svg>
                    {{ $isEn ? 'Chart settings' : 'Pengaturan grafik' }}
                    <svg class="w-3 h-3 transition group-open:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="absolute left-0 z-20 mt-1 w-80 rounded-xl border border-slate-200 bg-white shadow-lg p-3 space-y-3">
                    <div class="space-y-1">
                        <p class="text-2xs font-semibold text-slate-500">{{ $isEn ? 'Chart type' : 'Jenis grafik' }}</p>
                        <div role="group" class="grid grid-cols-3 gap-1 p-1 rounded-xl bg-slate-100">
                            @foreach (['bar' => $isEn ? 'Column' : 'Kolom', 'line' => $isEn ? 'Line' : 'Garis', 'area' => 'Area', 'pie' => 'Pie', 'doughnut' => $isEn ? 'Doughnut' : 'Donat'] as $key => $label)
                                <button type="button" data-wst-chart="{{ $key }}" aria-pressed="false" class="{{ $segBtn }}">{{ $label }}</button>
                            @endforeach
                        </div>
                    </div>
                    <div class="space-y-1">
                        <p class="text-2xs font-semibold text-slate-500">{{ $isEn ? 'Series layout' : 'Tata letak seri' }}</p>
                        <div role="group" class="flex gap-1 p-1 rounded-xl bg-slate-100">
                            @foreach (['stack' => $isEn ? 'Stacked' : 'Bertumpuk', 'group' => $isEn ? 'Grouped' : 'Berkelompok'] as $key => $label)
                                <button type="button" data-wst-stack="{{ $key }}" aria-pressed="false" class="{{ $segBtn }}">{{ $label }}</button>
                            @endforeach
                        </div>
                        <p class="text-2xs text-slate-400">{{ $isEn ? 'Same setting as POMEC Control. Line charts are always grouped.' : 'Pengaturan ini sama dengan POMEC Control. Grafik garis selalu berkelompok.' }}</p>
                    </div>
                    <p id="wastage-chart-warning" class="hidden rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-2 text-2xs text-amber-800"></p>
                </div>
            </details>
            <details class="relative ml-auto group">
                <summary class="list-none inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 dark:bg-transparent dark:border-white/10 dark:hover:bg-white/5 text-navy text-xs font-semibold whitespace-nowrap transition cursor-pointer [&::-webkit-details-marker]:hidden">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v12m0 0l-4-4m4 4l4-4M4 20h16"/></svg>
                    Export
                    <svg class="w-3 h-3 transition group-open:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="absolute right-0 z-20 mt-1 w-56 rounded-xl border border-slate-200 bg-white shadow-lg p-1 text-xs font-semibold">
                    <a id="wastage-export-excel" href="#" class="block px-3 py-2 rounded-lg text-navy hover:bg-slate-50 dark:hover:bg-white/5"></a>
                    <a id="wastage-export-excel-year" href="#" class="block px-3 py-2 rounded-lg text-navy hover:bg-slate-50 dark:hover:bg-white/5"></a>
                    <button type="button" id="wastage-export-pdf" class="block w-full text-left px-3 py-2 rounded-lg text-navy hover:bg-slate-50 dark:hover:bg-white/5 cursor-pointer"></button>
                </div>
            </details>
        </div>

        {{-- Kartu ringkasan berwarna seperti POMEC (diisi workspace.js mengikuti tab dan periode). --}}
        <dl id="wastage-kpis" class="grid grid-cols-2 lg:grid-cols-4 gap-3"></dl>

        {{-- Ringkasan & tab kategori: grafik utama mengikuti Pengaturan grafik, lalu komposisi (donat). --}}
        <div id="wastage-main" class="space-y-4">
            <div class="{{ $wCard }} p-5 space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 id="wastage-chart-title" class="text-base font-heading font-bold text-navy"></h3>
                        <p id="wastage-chart-note" class="text-xs text-slate-500"></p>
                    </div>
                    <div id="wastage-metric" role="group" aria-label="{{ $isEn ? 'Chart shows' : 'Grafik menampilkan' }}" class="flex gap-1 p-1 rounded-xl bg-slate-100">
                        @foreach (['kg' => 'KG', 'cover' => $isEn ? 'Guest covers' : 'Cover tamu'] as $key => $label)
                            <button type="button" data-wastage-metric="{{ $key }}" aria-pressed="false" class="{{ $pill }} !py-1">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="relative h-56 lg:h-64 2xl:h-72 w-full">
                    <canvas id="wastage-chart-trend" role="img"></canvas>
                </div>
                <p id="wastage-chart-hint" class="text-2xs text-slate-500"></p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @foreach (['wastage-share-group', 'wastage-share-item'] as $id)
                    <div id="{{ $id }}" class="{{ $wCard }} p-5 space-y-3">
                        <div>
                            <h3 id="{{ $id }}-title" class="text-base font-heading font-bold text-navy"></h3>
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

            {{-- Rincian harian (TanStack, sama seperti POMEC): kolom mengikuti tab; klik grafik melompat ke barisnya. --}}
            <div id="wastage-records-card" class="{{ $wCard }} overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 id="wastage-records-title" class="text-base font-heading font-bold text-navy"></h3>
                        <p class="text-xs text-slate-500">{{ $isEn ? 'Same columns as the daily Excel template. Click a column header to sort.' : 'Kolom sama dengan template Excel harian. Klik judul kolom untuk mengurutkan.' }}</p>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table id="wastage-records-table" class="w-full min-w-[720px] text-left border-collapse text-xs">
                        <thead class="bg-slate-50/90 border-b border-slate-200 text-2xs font-semibold uppercase tracking-wider text-slate-500"></thead>
                        <tbody class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>
                <div id="wastage-records-pagination"></div>
            </div>
        </div>

        {{-- Perbandingan dua bulan, dihitung per hari supaya bulan yang belum lengkap tetap adil (seperti POMEC). --}}
        <div id="wastage-compare-view" class="hidden space-y-4">
            <div class="{{ $wCard }} p-5 space-y-5">
                <div>
                    <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Monthly Comparison' : 'Perbandingan Bulanan' }}</h3>
                    <p class="text-xs text-slate-500">{{ $isEn ? 'Changes are per day, so a month that is not yet complete is still compared fairly.' : 'Perubahan dihitung per hari, jadi bulan yang belum lengkap tetap dibandingkan dengan adil.' }}</p>
                </div>
                <p id="wastage-cmp-summary" class="rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200/80 px-4 py-3 text-xs leading-relaxed text-slate-600"></p>
                <dl id="wastage-cmp-kpis" class="grid grid-cols-1 sm:grid-cols-3 gap-4"></dl>
                <div class="space-y-2">
                    <p class="text-xs font-semibold text-navy">{{ $isEn ? 'Average KG per day by category' : 'Rata-rata KG per hari per kategori' }}</p>
                    <div class="relative h-56 lg:h-64 2xl:h-72 w-full">
                        <canvas id="wastage-cmp-chart" role="img"></canvas>
                    </div>
                </div>
            </div>

            <div class="{{ $wCard }} p-5 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Trend' : 'Tren' }}</h3>
                        <p class="text-xs text-slate-500">{{ $isEn ? 'Category applies to both charts below.' : 'Pilihan kategori berlaku untuk kedua grafik di bawah.' }}</p>
                    </div>
                    <div role="group" aria-label="{{ $isEn ? 'Category' : 'Kategori' }}" class="flex gap-1 p-1 rounded-xl bg-slate-100">
                        @foreach (['all' => $isEn ? 'All' : 'Semua'] + $wasteGroups as $key => $label)
                            <button type="button" data-wst-cmp-group="{{ $key }}" aria-pressed="false" class="{{ $pill }} !py-1">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="space-y-2">
                    <div>
                        <p class="text-xs font-semibold text-navy">{{ $isEn ? 'Monthly trend' : 'Tren bulanan' }}</p>
                        <p id="wastage-cmp-monthly-note" class="text-2xs text-slate-500"></p>
                    </div>
                    <div class="relative h-56 lg:h-64 2xl:h-72 w-full">
                        <canvas id="wastage-cmp-monthly" role="img"></canvas>
                    </div>
                </div>
                <div class="space-y-2 pt-4 border-t border-slate-100">
                    <div>
                        <p class="text-xs font-semibold text-navy">{{ $isEn ? 'Day by day' : 'Per tanggal' }}</p>
                        <p id="wastage-cmp-daily-note" class="text-2xs text-slate-500"></p>
                    </div>
                    <div class="relative h-56 lg:h-64 2xl:h-72 w-full">
                        <canvas id="wastage-cmp-daily" role="img"></canvas>
                    </div>
                </div>
            </div>

            <div class="{{ $wCard }} overflow-x-auto">
                <table class="w-full min-w-[640px] text-left border-collapse text-xs">
                    <thead class="bg-slate-50/90 border-b border-slate-200 text-2xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="py-3 px-5">{{ $isEn ? 'Category' : 'Kategori' }}</th>
                            <th id="wastage-cmp-head-a" class="py-3 px-5 text-right"></th>
                            <th id="wastage-cmp-head-b" class="py-3 px-5 text-right"></th>
                            <th class="py-3 px-5 text-right">{{ $isEn ? 'Change per day' : 'Perubahan per hari' }}</th>
                        </tr>
                    </thead>
                    <tbody id="wastage-cmp-rows" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
        </div>
    @endunless

    {{-- Satu batch = satu laporan F&B: Draft → Menunggu HOD → Menunggu GM → Final (atau Dikembalikan). --}}
    <section class="{{ $wCard }} overflow-hidden" aria-labelledby="wastage-reports-title">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 border-b border-slate-100">
            <div>
                <h3 id="wastage-reports-title" class="text-base font-heading font-bold text-navy">
                    {{ $isEn ? 'Wastage Reports' : 'Laporan Wastage' }}
                    <span id="wastage-batch-count" class="ml-1 font-mono-num text-slate-500"></span>
                </h3>
                <p class="text-xs text-slate-500">{{ $isEn ? 'Each upload or entry forms one F&B report for Head of Department and GM approval.' : 'Setiap unggahan atau input menjadi satu laporan F&B untuk persetujuan Head of Department lalu GM.' }}</p>
            </div>
            <div role="group" aria-label="Status" class="flex flex-wrap gap-1 p-1 rounded-xl bg-slate-100">
                @foreach ($isEn
                    ? ['all' => 'All', 'draft' => 'Draft', 'submitted' => 'Awaiting HOD', 'in_review' => 'In review', 'returned' => 'Returned', 'reviewed' => 'Awaiting GM', 'approved' => 'Final']
                    : ['all' => 'Semua', 'draft' => 'Draft', 'submitted' => 'Menunggu HOD', 'in_review' => 'Diperiksa', 'returned' => 'Dikembalikan', 'reviewed' => 'Menunggu GM', 'approved' => 'Final'] as $key => $label)
                    <button type="button" data-wastage-status="{{ $key }}" aria-pressed="false" class="{{ $pill }} !py-1">{{ $label }} <span data-count class="font-mono-num text-slate-400"></span></button>
                @endforeach
            </div>
        </div>
        <div class="overflow-x-auto">
            <table id="wastage-reports-table" class="w-full min-w-[860px] text-left border-collapse text-xs">
                <thead class="bg-slate-50/90 border-b border-slate-200 text-2xs font-semibold uppercase tracking-wider text-slate-500"></thead>
                <tbody id="wastage-reports-tbody" class="divide-y divide-slate-100"></tbody>
            </table>
        </div>
        <div id="wastage-reports-pagination"></div>
    </section>
</div>

{{-- Tambah Data manual (seperti POMEC): satu hari, 9 kategori + cover; Simpan Draft / Kirim ke HOD; juga untuk Perbaiki Data. --}}
@if ($canModifyWastage)
    <dialog id="wastage-manual-panel" aria-labelledby="wastage-manual-title"
        class="m-auto w-[calc(100%-2rem)] max-w-2xl max-h-[90vh] p-0 rounded-2xl bg-white text-slate-900 border border-slate-200 shadow-2xl backdrop:bg-slate-900/50 open:flex flex-col overflow-hidden">
        <form id="wastage-manual-form" class="flex flex-col min-h-0">
            <div class="flex items-start justify-between gap-3 px-6 py-4 border-b border-slate-100">
                <div>
                    <h3 id="wastage-manual-title" class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Add Data Manually' : 'Tambah Data Manual' }}</h3>
                    <p class="text-xs text-slate-500">{{ $isEn ? 'One day of food waste in KG per category. Total and KG per cover are calculated automatically.' : 'Satu hari food waste dalam KG per kategori. Total dan KG per cover dihitung otomatis.' }}</p>
                </div>
                <button type="button" data-wastage-manual-close aria-label="{{ $isEn ? 'Close' : 'Tutup' }}" class="p-1.5 rounded-lg text-slate-400 hover:text-navy hover:bg-slate-100 transition cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="px-6 py-5 overflow-y-auto space-y-4">
                <p id="wastage-manual-fix-note" class="hidden rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800"></p>
                <input type="hidden" name="replace_report_id" value="">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>{{ $isEn ? 'Date' : 'Tanggal' }}</span>
                        <input type="date" name="record_date" required max="{{ now()->timezone('Asia/Makassar')->format('Y-m-d') }}" value="{{ now()->timezone('Asia/Makassar')->subDay()->format('Y-m-d') }}" class="{{ $field }} font-normal font-mono-num">
                    </label>
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>Cover</span>
                        <input type="number" name="covers" required min="0" step="1" inputmode="numeric" class="{{ $field }} font-normal font-mono-num">
                    </label>
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>{{ $isEn ? 'Report ID (optional)' : 'ID Laporan (opsional)' }}</span>
                        <input type="text" name="record_code" maxlength="50" pattern="[A-Za-z0-9._-]+" placeholder="WST-YYYYMMDD-001" class="{{ $field }} font-normal font-mono-num">
                    </label>
                </div>
                @foreach (collect($wasteFields)->groupBy('category', true) as $group => $items)
                    <fieldset class="space-y-2">
                        <legend class="text-2xs font-semibold uppercase tracking-wider text-slate-400">{{ $wasteGroups[$group] ?? $group }} (KG)</legend>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            @foreach ($items as $key => $meta)
                                <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                                    <span>{{ $meta['label'] }}</span>
                                    <input type="number" name="{{ $key }}" min="0" step="0.01" inputmode="decimal" data-wastage-kg class="{{ $field }} font-normal font-mono-num">
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
                <div class="flex flex-wrap items-center gap-x-6 gap-y-1 rounded-xl bg-slate-50 border border-slate-200/80 px-4 py-2.5 text-xs">
                    <span class="text-slate-500">Total: <strong id="wastage-manual-total" class="font-mono-num text-navy">0 KG</strong></span>
                    <span class="text-slate-500">{{ $isEn ? 'Per cover' : 'Per cover' }}: <strong id="wastage-manual-ratio" class="font-mono-num text-navy">-</strong></span>
                </div>
                <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                    <span>{{ $isEn ? 'Notes (optional)' : 'Catatan (opsional)' }}</span>
                    <input type="text" name="notes" maxlength="255" class="{{ $field }} font-normal">
                </label>
                <p id="wastage-manual-error" role="alert" class="hidden rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700"></p>
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2 px-6 py-4 border-t border-slate-100 bg-slate-50">
                <button type="button" data-wastage-manual-close class="py-2 px-4 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-navy text-xs font-semibold transition cursor-pointer">{{ $isEn ? 'Cancel' : 'Batal' }}</button>
                <button type="submit" value="draft" class="py-2 px-4 rounded-xl border border-navy/30 bg-white text-navy hover:bg-navy/5 text-xs font-semibold transition cursor-pointer disabled:opacity-50">{{ $isEn ? 'Save as Draft' : 'Simpan Draft' }}</button>
                <button type="submit" value="submit" class="py-2 px-4 rounded-xl bg-navy hover:bg-navy-light text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50">{{ $isEn ? 'Send to HOD' : 'Kirim ke HOD' }}</button>
            </div>
        </form>
    </dialog>
@endif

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
                {{-- Perbaikan laporan yang dikembalikan: batch lama diganti (diisi openWastageUpload). --}}
                <input type="hidden" name="replace_report_id" value="">
                <p id="wst-replace-note" class="hidden rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800"></p>
                {{-- Kotak drag-and-drop seperti POMEC: input transparan menutupi area --}}
                <div class="relative flex items-center gap-3 rounded-xl border border-dashed border-slate-300 hover:border-teal focus-within:border-teal focus-within:ring-2 focus-within:ring-teal/25 px-4 py-4 transition">
                    <span class="w-10 h-10 rounded-xl bg-cyan-50 text-teal flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span id="wst-file-name" data-empty="{{ $isEn ? 'Choose a file or drop it here' : 'Pilih file atau seret ke sini' }}"
                            class="block text-xs font-semibold text-navy truncate">{{ $isEn ? 'Choose a file or drop it here' : 'Pilih file atau seret ke sini' }}</span>
                        <span id="wst-file-info" data-empty="{{ $isEn ? '.xlsx, .xls, or .csv up to 5 MB (auto-detects month from date)' : '.xlsx, .xls, atau .csv, maksimal 5 MB (bulan otomatis dari tanggal)' }}"
                            class="block text-2xs text-slate-500">{{ $isEn ? '.xlsx, .xls, or .csv up to 5 MB (auto-detects month from date)' : '.xlsx, .xls, atau .csv, maksimal 5 MB (bulan otomatis dari tanggal)' }}</span>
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
            <p class="text-2xs text-slate-500">{{ $isEn ? 'Nothing is saved until you confirm.' : 'Belum ada yang tersimpan sebelum dikonfirmasi.' }}</p>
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

            // rpt: laporan yang dikembalikan untuk diperbaiki (unggah ulang), atau kosong untuk unggahan baru.
            window.openWastageUpload = function (rpt = null) {
                form.reset();
                renderFileInfo();
                resetPreview();
                form.elements.replace_report_id.value = rpt ? rpt.id : '';
                const note = document.getElementById('wst-replace-note');
                note.classList.toggle('hidden', !rpt);
                note.textContent = rpt
                    ? (isEn ? `Correcting ${rpt.report_code}: the dates in this file replace the returned report and it is sent to the HOD again.` : `Memperbaiki ${rpt.report_code}: tanggal di file ini mengganti laporan yang dikembalikan, lalu dikirim lagi ke HOD.`)
                        + (rpt.review_note ? ` ${isEn ? 'Note' : 'Catatan'}: ${rpt.review_note}` : '')
                    : '';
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
                                ${r.errors?.length ? `<div class="text-2xs mt-0.5 ${r.status === 'changed' ? 'text-amber-800' : 'text-crimson-dark'}">${escHtml(r.errors.join(', '))}</div>` : ''}
                            </td>
                            <td class="py-2.5 px-4 text-right font-mono-num font-semibold whitespace-nowrap">${Number(r.total_kg || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} KG</td>
                            <td class="py-2.5 px-4 text-right font-mono-num whitespace-nowrap">${Number(r.covers || 0).toLocaleString('id-ID')}</td>
                            <td class="py-2.5 px-4 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-full text-2xs font-semibold ${statusTone[r.status] || statusTone.error}">${escHtml(statusLabel[r.status] || r.status)}</span>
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
                    // Halaman diperbarui tanpa memuat ulang, seperti POMEC.
                    window.applyWastageCommit?.(data);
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
                    class="font-heading font-extrabold text-navy text-base truncate">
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

