@php
    $isEn = $locale === 'en';
    $canImportPomec = $user->canModifyPomec();
    $canDeletePomec = $user->canDeletePomec();
    $pomecTypes = \App\Models\PomecRecord::TYPES;
    $field = 'w-full px-3 py-2 text-xs rounded-xl border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal';
    $pomecCard = 'bg-white border border-slate-200/80 rounded-2xl shadow-[0_1px_3px_rgba(15,23,42,0.04)]';
    $engName = $departments->firstWhere('code', 'ENG')?->localizedName($locale) ?? 'Engineering';
@endphp

{{-- Isi kartu, grafik, dan tabel dirender oleh workspace.js dari data bulan yang dipilih. --}}
{{-- Staf input: hanya alat input dan status laporannya; analisis untuk HOD dan GM. --}}
<div id="pomec-root" class="space-y-5" data-types='@json($pomecTypes)' data-can-delete="{{ $canDeletePomec ? '1' : '0' }}" data-input-only="{{ $pomecInputOnly ? '1' : '0' }}">
    {{-- Tiga lapis yang jelas: (1) judul + aksi input, (2) tab navigasi, (3) filter + ekspor di atas isi. --}}
    <div class="{{ $pomecCard }}">
        {{-- Pola kepala halaman sama dengan halaman departemen lain: breadcrumb (posisi + jalan kembali), judul, keterangan. --}}
        <div class="p-4 space-y-3.5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="space-y-1 min-w-0 max-w-3xl">
                    <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                        @if ($user->canAccessAllDepartments() || count($user->accessibleDepartmentIds()) > 1)
                            <button type="button" onclick="selectReportDepartment('')" class="font-semibold text-teal hover:underline cursor-pointer">{{ $isEn ? 'Department Reports' : 'Laporan Departemen' }}</button>
                            <span aria-hidden="true">&rsaquo;</span>
                            <button type="button" onclick="selectReportDepartment('ENG')" class="font-semibold text-teal hover:underline cursor-pointer">{{ $engName }}</button>
                        @else
                            <span>{{ $engName }}</span>
                        @endif
                        <span aria-hidden="true">&rsaquo;</span>
                        <span aria-current="page" class="font-semibold text-navy">POMEC Control</span>
                    </nav>
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="exec-icon" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => 'pomec', 'threeD' => true])</span>
                        <h2 class="text-lg font-heading font-extrabold text-navy truncate">POMEC Control{{ $pomecInputOnly ? ($isEn ? ' · Daily Data Input' : ' · Input Data Harian') : '' }}</h2>
                    </div>
                    @if ($pomecInputOnly)
                        <p class="text-xs text-slate-500">{{ $isEn
                            ? 'Upload the Excel file or add data manually, then send it to the Head of Department. Check below which dates are still missing and the status of your reports.'
                            : 'Unggah file Excel atau tambah data manual, lalu kirim ke Head of Department. Cek di bawah tanggal yang belum diisi dan status laporan Anda.' }}</p>
                    @else
                        <p class="text-xs text-slate-500">{{ $pomecReadOnly
                            ? ($isEn ? 'Electricity, water, LPG, and genset diesel consumption and cost. Reports not yet final are marked with their approval status.' : 'Konsumsi dan biaya listrik, air, gas LPG, serta solar genset. Laporan yang belum final ditandai dengan status persetujuannya.')
                            : ($isEn ? 'Electricity, water, LPG, and genset diesel consumption and cost, compiled from the Engineering daily records and verified by the Head of Department.' : 'Konsumsi dan biaya listrik, air, gas LPG, serta solar genset, disusun dari pencatatan harian Engineering dan diverifikasi oleh Head of Department.') }}</p>
                    @endif
                </div>
                {{-- Aksi input data: hanya untuk yang boleh menginput; satu aksi utama (Tambah Data). --}}
                @if ($canImportPomec)
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <button type="button" id="pomec-upload-toggle" aria-haspopup="dialog" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 dark:bg-transparent dark:border-white/10 dark:hover:bg-white/5 text-navy text-xs font-semibold whitespace-nowrap transition cursor-pointer">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 20V8m0 0l-4 4m4-4l4 4M4 4h16"/></svg>
                            Import Excel
                        </button>
                        <button type="button" id="pomec-manual-toggle" aria-haspopup="dialog" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-navy hover:bg-navy-light text-white text-xs font-semibold whitespace-nowrap transition cursor-pointer">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14M5 12h14"/></svg>
                            {{ $isEn ? 'Add Data' : 'Tambah Data' }}
                        </button>
                    </div>
                @endif
            </div>
            <div id="pomec-freshness" class="flex flex-wrap items-center gap-x-4 gap-y-1.5 pt-3 border-t border-slate-100 text-2xs text-slate-500"></div>
        </div>

        @unless ($pomecInputOnly)
            @php
                $pomecTabIcons = [
                    'all' => 'home',
                    'electricity' => 'pomec',
                    'water' => 'water',
                    'gas' => 'gas',
                    'solar' => 'solar',
                    'compare' => 'executive',
                ];
            @endphp
            {{-- Tab navigasi bergaris bawah: berbeda bentuk dari filter supaya tidak tertukar. --}}
            <nav aria-label="{{ $isEn ? 'POMEC sections' : 'Bagian POMEC' }}" class="flex gap-1 overflow-x-auto overflow-y-hidden px-3 sm:px-4 border-t border-slate-100">
                {{-- GM/IT Admin: ringkasan POMEC sudah ada di overview departemen Engineering, jadi tab Ringkasan tidak diulang. --}}
                @foreach (($user->canAccessAllDepartments() || count($user->accessibleDepartmentIds()) > 1 ? [] : ['all' => $isEn ? 'Overview' : 'Ringkasan']) + array_map(fn ($type) => $type[$isEn ? 'en' : 'id'], $pomecTypes) + ['compare' => $isEn ? 'Comparison' : 'Perbandingan'] as $key => $label)
                    <button type="button" data-pomec-open="{{ $key }}" aria-pressed="false" class="pomec-tab inline-flex items-center gap-1.5 px-3 py-2.5 -mb-px border-b-2 border-transparent text-xs font-semibold whitespace-nowrap text-slate-500 hover:text-navy aria-pressed:border-teal aria-pressed:text-navy transition cursor-pointer">
                        <span class="nav-ico w-4 h-4" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $pomecTabIcons[$key] ?? 'pomec', 'threeD' => true])</span>
                        <span>{{ $label }}</span>
                    </button>
                @endforeach
            </nav>
        @endunless
    </div>

    @unless ($pomecInputOnly)
        {{-- Filter periode di kiri (disembunyikan di tab Perbandingan, yang punya pemilih bulan sendiri), ekspor di kanan. --}}
        <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
            <label data-pomec-period class="flex items-center gap-2 text-xs font-semibold text-slate-500">
                <span>{{ $isEn ? 'Period' : 'Periode' }}</span>
                <select id="pomec-month-filter" class="{{ $field }} !w-auto font-semibold text-navy"></select>
            </label>
            <div data-pomec-period class="flex items-center gap-2 text-xs font-semibold text-slate-500">
                <span id="pomec-view-label">{{ $isEn ? 'Chart by' : 'Grafik per' }}</span>
                <div role="group" aria-labelledby="pomec-view-label" class="flex gap-1 p-1 rounded-xl bg-slate-100">
                    {{-- Rincian di dalam satu bulan; tren antarbulan ada di tab Perbandingan. --}}
                    @foreach (['day' => $isEn ? 'Day' : 'Hari', 'week' => $isEn ? 'Week' : 'Minggu'] as $key => $label)
                        <button type="button" data-pomec-view="{{ $key }}" aria-pressed="false" class="px-3 py-1.5 rounded-lg text-xs font-semibold text-slate-500 hover:text-navy aria-pressed:bg-white aria-pressed:!text-navy aria-pressed:shadow-sm dark:aria-pressed:bg-[#2C374B] dark:aria-pressed:!text-white transition cursor-pointer">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
            {{-- Gaya grafik dalam satu menu supaya baris filter tidak penuh tombol; pilihan diingat di browser. --}}
            @php($segBtn = 'px-3 py-1 rounded-lg text-xs font-semibold whitespace-nowrap text-slate-500 hover:text-navy aria-pressed:bg-white aria-pressed:!text-navy aria-pressed:shadow-sm dark:aria-pressed:bg-[#2C374B] dark:aria-pressed:!text-white disabled:opacity-40 disabled:cursor-not-allowed transition cursor-pointer')
            <details data-pomec-period class="relative group">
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
                                <button type="button" data-pomec-chart="{{ $key }}" aria-pressed="false" class="{{ $segBtn }}">{{ $label }}</button>
                            @endforeach
                        </div>
                    </div>
                    <div class="space-y-1">
                        <p class="text-2xs font-semibold text-slate-500">{{ $isEn ? 'Series layout' : 'Tata letak seri' }}</p>
                        <div role="group" class="flex gap-1 p-1 rounded-xl bg-slate-100">
                            @foreach (['stack' => $isEn ? 'Stacked' : 'Bertumpuk', 'group' => $isEn ? 'Grouped' : 'Berkelompok'] as $key => $label)
                                <button type="button" data-pomec-stack="{{ $key }}" aria-pressed="false" class="{{ $segBtn }}">{{ $label }}</button>
                            @endforeach
                        </div>
                        <p class="text-2xs text-slate-400">{{ $isEn ? 'Line charts are always grouped. Pie and doughnut show each series\' share of the period.' : 'Grafik garis selalu berkelompok. Pie dan donat menampilkan porsi tiap seri dalam periode.' }}</p>
                    </div>
                    {{-- Validasi: grafik di tab ini yang tidak bisa memakai jenis terpilih (diisi workspace.js). --}}
                    <p id="pomec-chart-warning" class="hidden rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-2 text-2xs text-amber-800"></p>
                </div>
            </details>
            {{-- Tab Perbandingan: kontrol periodenya dua bulan. --}}
            <div data-pomec-compare class="hidden flex items-center gap-2 text-xs font-semibold text-slate-500">
                <span>{{ $isEn ? 'Compare' : 'Bandingkan' }}</span>
                <select id="pomec-cmp-a" aria-label="{{ $isEn ? 'Month' : 'Bulan' }}" class="{{ $field }} !w-auto font-semibold text-navy"></select>
                <span>vs</span>
                <select id="pomec-cmp-b" aria-label="{{ $isEn ? 'Compared with' : 'Dibandingkan dengan' }}" class="{{ $field }} !w-auto font-semibold text-navy"></select>
            </div>
            {{-- Satu tombol Export (menu bawaan <details>): isinya mengikuti tab dan periode yang sedang dilihat. --}}
            <details class="relative ml-auto group">
                <summary class="list-none inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 dark:bg-transparent dark:border-white/10 dark:hover:bg-white/5 text-navy text-xs font-semibold whitespace-nowrap transition cursor-pointer [&::-webkit-details-marker]:hidden">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v12m0 0l-4-4m4 4l4-4M4 20h16"/></svg>
                    Export
                    <svg class="w-3 h-3 transition group-open:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="absolute right-0 z-20 mt-1 w-44 rounded-xl border border-slate-200 bg-white shadow-lg p-1 text-xs font-semibold">
                    @foreach (['excel' => 'Excel (.xlsx)', 'pdf' => 'PDF'] as $format => $label)
                        <a id="pomec-export-{{ $format }}" data-href="{{ route('pomec.export.'.$format, '__type__') }}" href="#" class="block px-3 py-2 rounded-lg text-navy hover:bg-slate-50 dark:hover:bg-white/5">{{ $label }}</a>
                    @endforeach
                </div>
            </details>
        </div>
    @endunless

    @if ($canImportPomec)
        {{-- <dialog> bawaan browser: fokus terkunci, Esc menutup, latar gelap. --}}
        <dialog id="pomec-upload-panel" aria-labelledby="pomec-upload-title" class="m-auto w-[calc(100%-2rem)] max-w-xl max-h-[90vh] p-0 rounded-2xl bg-white text-slate-900 border border-slate-200 shadow-2xl backdrop:bg-slate-900/50 open:flex flex-col overflow-hidden">
            <div class="flex items-start justify-between gap-3 px-6 py-4 border-b border-slate-100">
                <div>
                    <h3 id="pomec-upload-title" class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Upload Daily Data' : 'Unggah Data Harian' }}</h3>
                    <p id="pomec-upload-subtitle" class="text-xs text-slate-500">{{ $isEn ? 'Upload the same monthly Excel file every day. Dates already saved are skipped; only new dates are saved.' : 'Unggah file Excel bulanan yang sama setiap hari. Tanggal yang sudah tersimpan dilewati; hanya tanggal baru yang disimpan.' }}</p>
                </div>
                <button type="button" data-pomec-close aria-label="{{ $isEn ? 'Close' : 'Tutup' }}" class="p-1.5 rounded-lg text-slate-400 hover:text-navy hover:bg-slate-100 transition cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <div class="px-6 py-5 space-y-4 overflow-y-auto">
                <form id="pomec-preview-form" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>{{ $isEn ? 'Utility' : 'Jenis utilitas' }}</span>
                        <select name="utility_type" id="pomec-utility-type" autofocus class="{{ $field }} font-normal">
                            @foreach ($pomecTypes as $key => $type)
                                <option value="{{ $key }}">{{ $type[$isEn ? 'en' : 'id'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>{{ $isEn ? 'Month in the file' : 'Bulan di file' }}</span>
                        <input type="month" name="period_month" id="pomec-period-month" value="{{ now()->subDay()->format('Y-m') }}" required class="{{ $field }} font-normal">
                    </label>
                    {{-- Input asli menutupi kotak (transparan), jadi klik, seret-lepas, dan keyboard tetap jalan. --}}
                    <div class="sm:col-span-2 relative flex items-center gap-3 rounded-xl border border-dashed border-slate-300 hover:border-teal focus-within:border-teal focus-within:ring-2 focus-within:ring-teal/25 px-4 py-4 transition">
                        <span class="w-10 h-10 rounded-xl bg-cyan-50 text-teal flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span id="pomec-file-name" data-empty="{{ $isEn ? 'Choose a file or drop it here' : 'Pilih file atau seret ke sini' }}" class="block text-xs font-semibold text-navy truncate">{{ $isEn ? 'Choose a file or drop it here' : 'Pilih file atau seret ke sini' }}</span>
                            <span id="pomec-file-info" data-empty="{{ $isEn ? '.xlsx or .xls, up to 5 MB' : '.xlsx atau .xls, maksimal 5 MB' }}" class="block text-2xs text-slate-500">{{ $isEn ? '.xlsx or .xls, up to 5 MB' : '.xlsx atau .xls, maksimal 5 MB' }}</span>
                        </span>
                        <span class="hidden sm:inline-block px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-semibold text-navy shrink-0">{{ $isEn ? 'Browse' : 'Cari file' }}</span>
                        <input type="file" name="excel_file" id="pomec-file-input" accept=".xlsx,.xls" required aria-label="{{ $isEn ? 'Excel file' : 'File Excel' }}" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                    </div>
                </form>

                <div id="pomec-hash-banner" role="status" class="hidden"></div>

                <div id="pomec-preview-box" class="hidden max-h-60 overflow-auto border border-slate-200 rounded-xl">
                    <table class="w-full min-w-[420px] text-left border-collapse text-xs">
                        <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 sticky top-0">
                            <tr>
                                <th class="py-2.5 px-4">{{ $isEn ? 'Date' : 'Tanggal' }}</th>
                                <th class="py-2.5 px-4">Meter</th>
                                <th class="py-2.5 px-4 text-right">{{ $isEn ? 'Usage' : 'Pemakaian' }}</th>
                                <th class="py-2.5 px-4">Status</th>
                            </tr>
                        </thead>
                        <tbody id="pomec-preview-rows" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4 border-t border-slate-100 bg-slate-50">
                <p class="text-2xs text-slate-500">{{ $isEn ? 'Nothing is saved until you confirm.' : 'Belum ada yang tersimpan sebelum dikonfirmasi.' }}</p>
                <div class="flex items-center gap-2 ml-auto">
                    <button type="button" data-pomec-close class="py-2 px-4 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-navy text-xs font-semibold transition cursor-pointer">{{ $isEn ? 'Cancel' : 'Batal' }}</button>
                    <button type="submit" form="pomec-preview-form" id="pomec-preview-btn" data-busy="{{ $isEn ? 'Checking…' : 'Memeriksa…' }}" class="py-2 px-4 rounded-xl bg-teal hover:bg-teal-light text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50">{{ $isEn ? 'Check File' : 'Periksa File' }}</button>
                    <button type="button" id="pomec-draft-btn" class="hidden py-2 px-4 rounded-xl border border-navy/30 bg-white text-navy hover:bg-navy/5 text-xs font-semibold transition cursor-pointer disabled:opacity-50">{{ $isEn ? 'Save as Draft' : 'Simpan Draft' }}</button>
                    <button type="button" id="pomec-commit-btn" class="hidden py-2 px-4 rounded-xl bg-navy hover:bg-navy-light text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50"></button>
                </div>
            </div>
        </dialog>

        {{-- Input manual satu baris tanpa Excel; tetap jadi laporan yang disetujui HOD. --}}
        <dialog id="pomec-manual-panel" aria-labelledby="pomec-manual-title" data-meters='@json(\App\Models\PomecRecord::METERS)' class="m-auto w-[calc(100%-2rem)] max-w-lg max-h-[90vh] p-0 rounded-2xl bg-white text-slate-900 border border-slate-200 shadow-2xl backdrop:bg-slate-900/50 open:flex flex-col overflow-hidden">
            <form id="pomec-manual-form" class="flex flex-col min-h-0">
                <div class="flex items-start justify-between gap-3 px-6 py-4 border-b border-slate-100">
                    <div>
                        <h3 id="pomec-manual-title" class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Add Data Manually' : 'Tambah Data Manual' }}</h3>
                        <p class="text-xs text-slate-500">{{ $isEn ? 'One meter reading for one date, without an Excel file.' : 'Satu catatan meter untuk satu tanggal, tanpa file Excel.' }}</p>
                    </div>
                    <button type="button" data-pomec-manual-close aria-label="{{ $isEn ? 'Close' : 'Tutup' }}" class="p-1.5 rounded-lg text-slate-400 hover:text-navy hover:bg-slate-100 transition cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="px-6 py-5 grid grid-cols-1 sm:grid-cols-2 gap-4 overflow-y-auto">
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>{{ $isEn ? 'Utility' : 'Jenis utilitas' }}</span>
                        <select name="utility_type" id="pomec-manual-type" class="{{ $field }} font-normal">
                            @foreach ($pomecTypes as $key => $type)
                                <option value="{{ $key }}" data-unit="{{ $type['unit'] }}" data-cost="{{ $type['cost'] ? 1 : 0 }}" data-unit-price="{{ $type['unit_price'] ?? '' }}">{{ $type[$isEn ? 'en' : 'id'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>{{ $isEn ? 'Date' : 'Tanggal' }}</span>
                        <input type="date" name="reading_date" id="pomec-manual-date" value="{{ now()->subDay()->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}" required class="{{ $field }} font-normal">
                    </label>
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5 sm:col-span-2">
                        <span>Meter</span>
                        <select name="meter_name" id="pomec-manual-meter" required class="{{ $field }} font-normal"></select>
                    </label>
                    <label data-manual-for="electricity" class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>LWBP (kWh)</span>
                        <input type="number" name="lwbp_value" min="0" step="0.01" inputmode="decimal" class="{{ $field }} font-normal font-mono-num">
                    </label>
                    <label data-manual-for="electricity" class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>WBP (kWh)</span>
                        <input type="number" name="wbp_value" min="0" step="0.01" inputmode="decimal" class="{{ $field }} font-normal font-mono-num">
                    </label>
                    <label data-manual-for="usage" class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>{{ $isEn ? 'Consumption' : 'Pemakaian' }} (<span id="pomec-manual-unit"></span>)</span>
                        <input type="number" name="total_usage" min="0" step="0.01" inputmode="decimal" class="{{ $field }} font-normal font-mono-num">
                    </label>
                    <label data-manual-for="cost" class="block text-xs font-semibold text-slate-700 space-y-1.5">
                        <span>{{ $isEn ? 'Cost before tax (IDR)' : 'Biaya sebelum pajak (Rp)' }}</span>
                        <input type="number" name="cost" min="0" step="1" inputmode="numeric" class="{{ $field }} font-normal font-mono-num">
                        <span id="pomec-manual-rate-hint" class="hidden block text-2xs font-normal text-slate-500"></span>
                    </label>
                    <label class="block text-xs font-semibold text-slate-700 space-y-1.5 sm:col-span-2">
                        <span>{{ $isEn ? 'Notes (optional)' : 'Catatan (opsional)' }}</span>
                        <input type="text" name="notes" maxlength="255" class="{{ $field }} font-normal">
                    </label>
                    <input type="hidden" name="replace_report_id" value="">
                    <p id="pomec-manual-fix-note" class="hidden sm:col-span-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800"></p>
                    <p id="pomec-manual-error" role="alert" class="hidden sm:col-span-2 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700"></p>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 px-6 py-4 border-t border-slate-100 bg-slate-50">
                    <button type="button" data-pomec-manual-close class="py-2 px-4 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-navy text-xs font-semibold transition cursor-pointer">{{ $isEn ? 'Cancel' : 'Batal' }}</button>
                    <button type="submit" value="draft" class="py-2 px-4 rounded-xl border border-navy/30 bg-white text-navy hover:bg-navy/5 text-xs font-semibold transition cursor-pointer disabled:opacity-50">{{ $isEn ? 'Save as Draft' : 'Simpan Draft' }}</button>
                    <button type="submit" value="submit" class="py-2 px-4 rounded-xl bg-navy hover:bg-navy-light text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50">{{ $isEn ? 'Send to HOD' : 'Kirim ke HOD' }}</button>
                </div>
            </form>
        </dialog>
    @endif

    @unless ($pomecInputOnly)
    {{-- Perbandingan dua bulan: semua utilitas berdampingan, dihitung per hari supaya bulan belum lengkap tetap adil. --}}
    <div id="pomec-compare-view" class="hidden space-y-4">
        <div class="{{ $pomecCard }} p-5 space-y-5">
            <div>
                <h3 id="pomec-cmp-title" class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Monthly Comparison' : 'Perbandingan Bulanan' }}</h3>
                <p class="text-xs text-slate-500">{{ $isEn ? 'Changes are per day, so a month that is not yet complete is still compared fairly.' : 'Perubahan dihitung per hari, jadi bulan yang belum lengkap tetap dibandingkan dengan adil.' }}</p>
            </div>
            {{-- Ringkasan otomatis: utilitas yang paling berubah, tanggal dengan selisih terbesar, selisih biaya. --}}
            <p id="pomec-cmp-summary" class="rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200/80 px-4 py-3 text-xs leading-relaxed text-slate-600"></p>
            <dl id="pomec-cmp-kpis" class="grid grid-cols-1 sm:grid-cols-3 gap-4"></dl>
            <div class="space-y-2">
                <p class="text-xs font-semibold text-navy">{{ $isEn ? 'Average cost per day by utility (IDR, before tax)' : 'Rata-rata biaya per hari per utilitas (Rp, sebelum pajak)' }}</p>
                <div class="relative h-56 lg:h-64 2xl:h-72 w-full">
                    <canvas id="pomec-cmp-chart" role="img" aria-label="{{ $isEn ? 'Average cost per day, two months' : 'Rata-rata biaya per hari, dua bulan' }}"></canvas>
                </div>
            </div>
        </div>

        {{-- Per tanggal: batang bulan A, garis bulan B, untuk satu utilitas. --}}
        <div class="{{ $pomecCard }} p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Trend by Utility' : 'Tren per Utilitas' }}</h3>
                    <p class="text-xs text-slate-500">{{ $isEn ? 'Utility and measure apply to both charts below.' : 'Pilihan utilitas dan ukuran berlaku untuk kedua grafik di bawah.' }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div role="group" aria-label="{{ $isEn ? 'Utility' : 'Utilitas' }}" class="flex gap-1 p-1 rounded-xl bg-slate-100">
                        @foreach ($pomecTypes as $key => $type)
                            <button type="button" data-cmp-type="{{ $key }}" aria-pressed="false" class="px-3 py-1 rounded-lg text-xs font-semibold text-slate-500 hover:text-navy aria-pressed:bg-white aria-pressed:!text-navy aria-pressed:shadow-sm dark:aria-pressed:bg-[#2C374B] dark:aria-pressed:!text-white transition cursor-pointer">{{ $type[$isEn ? 'en' : 'id'] }}</button>
                        @endforeach
                    </div>
                    <div id="pomec-cmp-metric" role="group" aria-label="{{ $isEn ? 'Chart shows' : 'Grafik menampilkan' }}" class="flex gap-1 p-1 rounded-xl bg-slate-100">
                        @foreach (['usage' => $isEn ? 'Consumption' : 'Pemakaian', 'cost' => $isEn ? 'Cost (IDR)' : 'Biaya (Rp)'] as $key => $label)
                            <button type="button" data-cmp-metric="{{ $key }}" aria-pressed="false" class="px-3 py-1 rounded-lg text-xs font-semibold text-slate-500 hover:text-navy aria-pressed:bg-white aria-pressed:!text-navy aria-pressed:shadow-sm dark:aria-pressed:bg-[#2C374B] dark:aria-pressed:!text-white transition cursor-pointer">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>
            </div>
            {{-- Antarbulan: semua bulan yang ada datanya; klik bulan untuk menjadikannya bulan pertama. --}}
            <div class="space-y-2">
                <div>
                    <p class="text-xs font-semibold text-navy">{{ $isEn ? 'Monthly trend' : 'Tren bulanan' }}</p>
                    <p id="pomec-cmp-monthly-note" class="text-2xs text-slate-500"></p>
                </div>
                <div class="relative h-56 lg:h-64 2xl:h-72 w-full">
                    <canvas id="pomec-cmp-monthly" role="img"></canvas>
                </div>
            </div>
            <div class="space-y-2 pt-4 border-t border-slate-100">
                <div>
                    <p class="text-xs font-semibold text-navy">{{ $isEn ? 'Day by day' : 'Per tanggal' }}</p>
                    <p id="pomec-cmp-daily-note" class="text-2xs text-slate-500"></p>
                </div>
                <div class="relative h-56 lg:h-64 2xl:h-72 w-full">
                    <canvas id="pomec-cmp-daily" role="img"></canvas>
                </div>
            </div>
        </div>


        <div class="{{ $pomecCard }} overflow-x-auto">
            <table class="w-full min-w-[640px] text-left border-collapse text-xs">
                <thead class="bg-slate-50/90 border-b border-slate-200 text-2xs font-semibold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="py-3 px-5">{{ $isEn ? 'Utility' : 'Utilitas' }}</th>
                        <th id="pomec-cmp-head-a" class="py-3 px-5 text-right"></th>
                        <th id="pomec-cmp-head-b" class="py-3 px-5 text-right"></th>
                        <th class="py-3 px-5 text-right">{{ $isEn ? 'Change per day' : 'Perubahan per hari' }}</th>
                    </tr>
                </thead>
                <tbody id="pomec-cmp-rows" class="divide-y divide-slate-100"></tbody>
            </table>
        </div>
    </div>

    {{-- Ringkasan semua utilitas (tampilan awal) --}}
    <div id="pomec-overview" class="space-y-4">
        {{-- Kartu ringkas berwarna, gaya sama dengan "Analitik Laporan" di halaman departemen lain. --}}
        <dl class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="rounded-xl border border-slate-200/80 bg-white p-3.5 space-y-1 shadow-[0_1px_3px_rgba(15,23,42,0.04)]">
                <dt id="pomec-cost-title" class="text-2xs font-medium text-slate-500"></dt>
                <dd id="pomec-month-cost" class="text-2xl font-heading font-extrabold font-mono-num text-navy">-</dd>
                <dd id="pomec-cost-note" class="text-2xs font-mono-num text-slate-400"></dd>
            </div>
            <div class="rounded-xl border border-emerald-200/70 bg-emerald-50/50 p-3.5 space-y-1">
                <dt class="text-2xs font-medium text-emerald-800">{{ $isEn ? 'Daily average' : 'Rata-rata harian' }}</dt>
                <dd id="pomec-cost-avg" class="text-2xl font-heading font-extrabold font-mono-num text-emerald-700">-</dd>
                <dd class="text-2xs font-mono-num text-emerald-700/80">{{ $isEn ? 'cost per recorded day' : 'biaya per hari tercatat' }}</dd>
            </div>
            <div id="pomec-kpi-action-card" role="button" tabindex="0" title="{{ $isEn ? 'Show reports awaiting HOD' : 'Tampilkan laporan yang menunggu HOD' }}" class="rounded-xl border border-amber-200/70 bg-amber-50/50 hover:border-amber-300 p-3.5 space-y-1 transition cursor-pointer">
                <dt class="text-2xs font-medium text-amber-800">{{ $isEn ? 'Needs Action' : 'Perlu Tindakan' }} &rarr;</dt>
                <dd id="pomec-kpi-action" class="text-2xl font-heading font-extrabold font-mono-num text-amber-700">0</dd>
                <dd id="pomec-kpi-action-sub" class="text-2xs font-mono-num text-amber-700/80"></dd>
            </div>
            <div class="rounded-xl border border-cyan-200/70 bg-cyan-50/50 p-3.5 space-y-1">
                <dt id="pomec-cost-vs-label" class="text-2xs font-medium text-teal"></dt>
                <dd id="pomec-cost-vs" class="text-2xl font-heading font-extrabold font-mono-num text-teal">-</dd>
                <dd class="text-2xs font-mono-num text-slate-500">{{ $isEn ? 'cost per day' : 'biaya per hari' }}</dd>
            </div>
        </dl>

        <div id="pomec-cost-card" class="{{ $pomecCard }} p-5 space-y-4">
            <div>
                <h3 id="pomec-cost-chart-title" class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Daily Utility Cost' : 'Biaya Utilitas Harian' }}</h3>
                <p class="text-xs text-slate-500">{{ $isEn ? 'Electricity + Water, before tax' : 'Listrik + Air, sebelum pajak' }}</p>
            </div>
            <div class="relative h-56 lg:h-64 2xl:h-72 w-full">
                <canvas id="pomec-chart-cost" role="img" aria-label="{{ $isEn ? 'Daily cost per utility' : 'Biaya harian per utilitas' }}"></canvas>
            </div>
            <p id="pomec-chart-hint" class="text-2xs text-slate-500"></p>
        </div>

        {{-- Komposisi bulan terpilih: donut + legenda bernilai; diisi pomecDonut() di workspace.js. --}}
        <div id="pomec-share-row" class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach ([
                'pomec-share-cost' => [$isEn ? 'Cost by utility' : 'Komposisi biaya per utilitas', $isEn ? 'Share of the month\'s cost, before tax' : 'Porsi dari biaya bulan ini, sebelum pajak'],
                'pomec-share-meter' => [$isEn ? 'Cost by meter' : 'Biaya per meter', $isEn ? 'Which meter costs the most' : 'Meter mana yang paling besar biayanya'],
            ] as $id => [$title, $note])
                <div id="{{ $id }}" class="{{ $pomecCard }} p-5 space-y-3">
                    <div>
                        <h3 id="{{ $id }}-title" class="text-base font-heading font-bold text-navy">{{ $title }}</h3>
                        <p class="text-xs text-slate-500">{{ $note }}</p>
                    </div>
                    <div class="flex items-center gap-5">
                        <div class="relative h-36 w-36 lg:h-44 lg:w-44 shrink-0">
                            <canvas id="{{ $id }}-chart" role="img" aria-label="{{ $title }}"></canvas>
                            <div id="{{ $id }}-center" class="absolute inset-0 flex flex-col items-center justify-center text-center pointer-events-none"></div>
                        </div>
                        <ul id="{{ $id }}-legend" class="flex-1 min-w-0 max-w-sm space-y-2 text-xs"></ul>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="flex flex-wrap items-baseline justify-between gap-x-3 pt-2">
            <h3 id="pomec-usage-title" class="text-base font-heading font-bold text-navy"></h3>
            <p class="text-2xs text-slate-500">{{ $isEn ? 'Select a card for details' : 'Pilih kartu untuk rincian' }}</p>
        </div>
        {{-- Dua kolom: kartu cukup lebar untuk grafik harian yang terbaca. --}}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach ($pomecTypes as $key => $type)
                <div class="{{ $pomecCard }} p-5 space-y-3 hover:border-teal transition" data-mini="{{ $key }}">
                    <button type="button" data-pomec-open="{{ $key }}" class="group block w-full text-left space-y-1 cursor-pointer">
                        <span class="flex items-center justify-between gap-3 text-xs font-semibold">
                            <span class="text-slate-500">{{ $type[$isEn ? 'en' : 'id'] }}</span>
                            <span class="text-teal group-hover:underline">{{ $isEn ? 'Details' : 'Rincian' }} &rarr;</span>
                        </span>
                        <span data-value class="block text-2xl font-heading font-extrabold font-mono-num text-navy">
                            <span data-total></span> <span class="text-xs font-normal text-slate-500">{{ $type['unit'] }}</span>
                        </span>
                        <span class="flex flex-wrap gap-x-3 min-h-4 text-2xs">
                            <span data-sub class="text-slate-500"></span>
                            <span data-trend></span>
                        </span>
                        <span data-cost class="block text-2xs text-slate-500"></span>
                    </button>
                    <div class="relative h-36 lg:h-40 2xl:h-44 w-full">
                        <canvas id="pomec-mini-{{ $key }}" role="img" aria-label="{{ $isEn ? 'Daily usage' : 'Pemakaian harian' }} {{ $type[$isEn ? 'en' : 'id'] }}"></canvas>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div id="pomec-detail" class="hidden {{ $pomecCard }} overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 id="pomec-detail-title" class="text-base font-heading font-bold text-navy"></h3>
                <p id="pomec-detail-note" class="text-xs text-slate-500"></p>
            </div>
            {{-- Listrik & Air: pilih meter (Gabungan / per meter); Listrik: PPJ dengan tarif dari file PLN, seperti di tagihan. Diisi workspace.js. --}}
            <div id="pomec-detail-controls" class="hidden flex flex-wrap items-center gap-2">
                <div id="pomec-meter-group" role="group" aria-label="Meter" class="flex gap-1 p-1 rounded-xl bg-slate-100"></div>
                <button type="button" id="pomec-ppj-toggle" aria-pressed="true" title="{{ $isEn ? 'Street-lighting tax (PPJ), rate read from the PLN file' : 'Pajak Penerangan Jalan, tarifnya dibaca dari file PLN' }}" class="px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-500 hover:text-navy aria-pressed:border-teal aria-pressed:bg-teal/10 aria-pressed:text-teal dark:bg-transparent dark:border-white/10 transition cursor-pointer">+ PPJ</button>
            </div>
        </div>

        <dl id="pomec-stats" class="grid grid-cols-2 lg:grid-cols-4 gap-4 px-5 py-4 border-b border-slate-100"></dl>
        {{-- Grafik utama lebih dulu: ini yang mengikuti Pengaturan grafik; komposisi (donut) di bawahnya. --}}
        <div class="p-5 border-b border-slate-100 space-y-3">
            {{-- Grafik menampilkan satu ukuran sekaligus: pemakaian (satuan utilitas) atau biaya (Rp). --}}
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p id="pomec-chart-title" class="text-xs font-semibold text-navy"></p>
                <div id="pomec-metric" role="group" aria-label="{{ $isEn ? 'Chart shows' : 'Grafik menampilkan' }}" class="flex gap-1 p-1 rounded-xl bg-slate-100">
                    @foreach (['usage' => $isEn ? 'Consumption' : 'Pemakaian', 'cost' => $isEn ? 'Cost (IDR)' : 'Biaya (Rp)'] as $key => $label)
                        <button type="button" data-pomec-metric="{{ $key }}" aria-pressed="false" class="px-3 py-1 rounded-lg text-xs font-semibold text-slate-500 hover:text-navy aria-pressed:bg-white aria-pressed:!text-navy aria-pressed:shadow-sm dark:aria-pressed:bg-[#2C374B] dark:aria-pressed:!text-white transition cursor-pointer">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
            <div class="relative h-56 lg:h-64 2xl:h-72 w-full">
                <canvas id="pomec-chart-trend"></canvas>
            </div>
        </div>

        {{-- Komposisi di rincian: per meter, plus LWBP/WBP (listrik) atau stok tabung terakhir (gas). --}}
        <div id="pomec-meters" class="hidden px-5 py-4 border-b border-slate-100 grid grid-cols-1 md:grid-cols-2 gap-6">
            @foreach (['pomec-share-detail', 'pomec-share-extra'] as $id)
                <div id="{{ $id }}" class="space-y-3">
                    <h4 id="{{ $id }}-title" class="text-xs font-semibold text-navy"></h4>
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

        <div class="overflow-x-auto">
            <table id="pomec-records-table" class="w-full min-w-[640px] text-left border-collapse text-xs">
                {{-- Kepala dan isi tabel dirender TanStack Table (workspace.js). --}}
                <thead class="bg-slate-50/90 border-b border-slate-200 text-2xs font-semibold uppercase tracking-wider text-slate-500"></thead>
                <tbody id="pomec-records-tbody" class="divide-y divide-slate-100"></tbody>
            </table>
        </div>
        <div id="pomec-pagination"></div>
    </div>

    @endunless

    {{-- Satu unggahan = satu laporan Engineering: Draft → Submitted → Review → Returned / Reviewed. --}}
    <section class="{{ $pomecCard }} overflow-hidden" aria-labelledby="pomec-reports-title">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 border-b border-slate-100">
            <div>
                <h3 id="pomec-reports-title" class="text-base font-heading font-bold text-navy">
                    {{ $isEn ? 'POMEC Reports' : 'Laporan POMEC' }}
                    <span id="pomec-batch-count" class="ml-1 font-mono-num text-slate-500">{{ $pomecImports->count() }}</span>
                </h3>
                <p class="text-xs text-slate-500">{{ $isEn ? 'Each upload forms one report for Head of Department verification.' : 'Setiap unggahan menjadi satu laporan untuk diverifikasi Head of Department.' }}</p>
            </div>
            <div role="group" aria-label="Status" class="flex flex-wrap gap-1 p-1 rounded-xl bg-slate-100">
                @foreach ($isEn ? ['all' => 'All', 'draft' => 'Draft', 'submitted' => 'Awaiting HOD', 'in_review' => 'In review', 'returned' => 'Returned', 'reviewed' => 'Awaiting GM', 'approved' => 'Final'] : ['all' => 'Semua', 'draft' => 'Draft', 'submitted' => 'Menunggu HOD', 'in_review' => 'Diperiksa', 'returned' => 'Dikembalikan', 'reviewed' => 'Menunggu GM', 'approved' => 'Final'] as $key => $label)
                    <button type="button" data-pomec-status="{{ $key }}" aria-pressed="{{ $key === 'all' ? 'true' : 'false' }}" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-slate-500 hover:text-navy aria-pressed:bg-white aria-pressed:!text-navy aria-pressed:shadow-sm dark:aria-pressed:bg-[#2C374B] dark:aria-pressed:!text-white transition cursor-pointer">{{ $label }} <span data-count class="font-normal opacity-70"></span></button>
                @endforeach
            </div>
        </div>
        {{-- relative: label sr-only (absolute) di kepala tabel tidak bocor keluar area gulir di HP. --}}
        <div class="relative overflow-x-auto">
            <table id="pomec-reports-table" class="w-full min-w-[860px] text-left border-collapse text-xs">
                <thead class="bg-slate-50/70 border-b border-slate-100 text-2xs font-semibold uppercase tracking-wider text-slate-500"></thead>
                <tbody id="pomec-imports-tbody" class="divide-y divide-slate-100"></tbody>
            </table>
        </div>
        <div id="pomec-reports-pagination"></div>
    </section>
</div>
