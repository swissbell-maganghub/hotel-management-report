{{-- [RECEIVING-ANALYSIS] Halaman Receiving Analysis milik Finance. Isi kartu, grafik, dan tabel dirender workspace.js. --}}
@php
    $isEn = $locale === 'en';
    $rCard = 'bg-white border border-slate-200/80 rounded-2xl shadow-[0_1px_3px_rgba(15,23,42,0.04)]';
    $field = 'w-full px-3 py-2 text-xs rounded-xl border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal';
    $pill = 'px-3 py-1.5 rounded-lg text-xs font-semibold text-slate-500 hover:text-navy aria-pressed:bg-white aria-pressed:!text-navy aria-pressed:shadow-sm dark:aria-pressed:bg-[#2C374B] dark:aria-pressed:!text-white transition cursor-pointer';
    $segBtn = 'px-3 py-1 rounded-lg text-xs font-semibold whitespace-nowrap text-slate-500 hover:text-navy aria-pressed:bg-white aria-pressed:!text-navy aria-pressed:shadow-sm dark:aria-pressed:bg-[#2C374B] dark:aria-pressed:!text-white transition cursor-pointer';

    $batches = collect($receivingBatchSummaries ?? []);
    $periods = $batches->pluck('period_month')->unique()->sortDesc()->values();
    $monthLabel = fn (string $period) => \Illuminate\Support\Carbon::parse($period.'-01')->locale($locale)->translatedFormat('F Y');
    $receivingInputOnly = $receivingInputOnly ?? false;
    $receivingReadOnly = $receivingReadOnly ?? false;
@endphp

<div id="receiving-root" class="space-y-5" data-own-kpis
    data-input-only="{{ $receivingInputOnly ? '1' : '0' }}"
    data-read-only="{{ $receivingReadOnly ? '1' : '0' }}"
    data-can-modify="{{ $canModifyReceiving ? '1' : '0' }}"
    data-can-review="{{ $canReviewReceiving ? '1' : '0' }}"
    data-can-approve="{{ $canApproveReceiving ? '1' : '0' }}">

    {{-- Tiga lapis seperti POMEC/Wastage: judul + status, tab bagian, lalu filter di atas isi. --}}
    <div class="{{ $rCard }}">
        <div class="p-4 space-y-3.5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="space-y-1 min-w-0 max-w-3xl">
                    <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                        @if ($user->canAccessAllDepartments() || count($user->accessibleDepartmentIds()) > 1)
                            <button type="button" onclick="selectReportDepartment('')" class="font-semibold text-teal hover:underline cursor-pointer">{{ $isEn ? 'Department Reports' : 'Laporan Departemen' }}</button>
                            <span aria-hidden="true">&rsaquo;</span>
                            <button type="button" onclick="selectReportDepartment('FIN')" class="font-semibold text-teal hover:underline cursor-pointer">Finance</button>
                        @else
                            <span>Finance</span>
                        @endif
                        <span aria-hidden="true">&rsaquo;</span>
                        <span aria-current="page" class="font-semibold text-navy">Receiving Analysis</span>
                    </nav>
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="exec-icon" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => 'receiving', 'threeD' => true])</span>
                        <h2 class="text-lg font-heading font-extrabold text-navy truncate">Receiving Analysis{{ $receivingInputOnly ? ($isEn ? ' · Daily Document Input' : ' · Input Dokumen Harian') : '' }}</h2>
                    </div>
                    <p class="text-xs text-slate-500">
                        @if ($receivingInputOnly)
                            {{ $isEn
                                ? 'Upload the Receiving Report Excel exported from Power Pro, then submit the monthly batch to the Head of Finance. Check your uploaded documents and batch status below.'
                                : 'Unggah file Excel Receiving Report hasil ekspor Power Pro, lalu ajukan batch bulanannya ke Head of Finance. Cek dokumen yang tersimpan dan status laporan Anda di bawah.' }}
                        @elseif ($receivingReadOnly)
                            {{ $isEn
                                ? 'Goods received from suppliers by document, supplier, item, and cost allocation. Reports not yet final are marked with their approval status.'
                                : 'Penerimaan barang dari supplier per dokumen, supplier, item, dan alokasi biaya. Laporan yang belum final ditandai dengan status persetujuannya.' }}
                        @else
                            {{ $isEn
                                ? 'Goods received from suppliers by document, supplier, item, and cost allocation. This module belongs to Finance only.'
                                : 'Penerimaan barang dari supplier per dokumen, supplier, item, dan alokasi biaya. Modul ini khusus Finance.' }}
                        @endif
                    </p>
                </div>
                @if ($canModifyReceiving)
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <button type="button" id="receiving-import-toggle" aria-haspopup="dialog"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl {{ $receivingInputOnly ? 'bg-navy hover:bg-navy-light text-white' : 'border border-slate-200 bg-white hover:bg-slate-50 dark:bg-transparent dark:border-white/10 dark:hover:bg-white/5 text-navy' }} text-xs font-semibold whitespace-nowrap transition cursor-pointer">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 20V8m0 0l-4 4m4-4l4 4M4 4h16"/></svg>
                            Import Excel
                        </button>
                    </div>
                @endif
            </div>
            {{-- Status pembaruan seperti Wastage: dokumen terakhir dan antrean laporan (diisi workspace.js). --}}
            <div id="receiving-freshness" class="flex flex-wrap items-center gap-x-4 gap-y-1.5 pt-3 border-t border-slate-100 text-2xs text-slate-500"></div>
        </div>

        @unless ($receivingInputOnly)
            @php
                $receivingTabIcons = [
                    'overview' => 'home',
                    'documents' => 'reports',
                    'items' => 'clipboard-text',
                    'suppliers' => 'receiving',
                    'allocations' => 'FIN',
                ];
            @endphp
            <nav aria-label="{{ $isEn ? 'Receiving sections' : 'Bagian Receiving' }}" class="flex gap-1 overflow-x-auto overflow-y-hidden px-3 sm:px-4 border-t border-slate-100">
                {{-- GM/IT Admin: ringkasan Receiving sudah ada di overview departemen Finance, jadi tab Ringkasan tidak diulang. --}}
                @foreach ((($user->canAccessAllDepartments() || count($user->accessibleDepartmentIds()) > 1) ? [] : ['overview' => $isEn ? 'Overview' : 'Ringkasan']) + [
                    'documents' => $isEn ? 'Documents' : 'Dokumen',
                    'items' => $isEn ? 'Items' : 'Item',
                    'suppliers' => $isEn ? 'Suppliers' : 'Supplier',
                    'allocations' => $isEn ? 'Allocation' : 'Alokasi',
                ] as $key => $label)
                    <button type="button" data-receiving-tab="{{ $key }}" aria-pressed="false"
                        class="receiving-tab inline-flex items-center gap-1.5 px-3 py-2.5 -mb-px border-b-2 border-transparent text-xs font-semibold whitespace-nowrap text-slate-500 hover:text-navy aria-pressed:border-teal aria-pressed:text-navy transition cursor-pointer">
                        <span class="nav-ico w-4 h-4" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $receivingTabIcons[$key] ?? 'receiving', 'threeD' => true])</span>
                        <span>{{ $label }}</span>
                    </button>
                @endforeach
            </nav>
        @endunless
    </div>

    @unless ($receivingInputOnly)

    {{-- Filter di kiri, pencarian & periode di kanan; semua state disimpan di memori seperti POMEC/Wastage. --}}
    <div class="flex flex-wrap items-center gap-x-4 gap-y-3">
        <label class="flex items-center gap-2 text-xs font-semibold text-slate-500">
            <span>{{ $isEn ? 'Period' : 'Periode' }}</span>
            <select id="receiving-month-filter" class="{{ $field }} !w-auto font-semibold text-navy">
                @foreach ($periods as $period)
                    <option value="{{ $period }}">{{ $monthLabel($period) }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex items-center gap-2 text-xs font-semibold text-slate-500">
            <span>{{ $isEn ? 'Store' : 'Store' }}</span>
            <select id="receiving-store-filter" class="{{ $field }} !w-auto font-semibold text-navy"></select>
        </label>
        <label class="flex items-center gap-2 text-xs font-semibold text-slate-500">
            <span>{{ $isEn ? 'Cost Center' : 'Cost Center' }}</span>
            <select id="receiving-cost-filter" class="{{ $field }} !w-auto font-semibold text-navy"></select>
        </label>
        <label class="flex items-center gap-2 text-xs font-semibold text-slate-500">
            <span>{{ $isEn ? 'Supplier' : 'Supplier' }}</span>
            <select id="receiving-supplier-filter" class="{{ $field }} !w-auto font-semibold text-navy max-w-[12rem]"></select>
        </label>
        <div class="flex flex-wrap items-center gap-2 ml-auto">
            <label class="relative flex items-center">
                <span class="sr-only">{{ $isEn ? 'Search documents' : 'Cari dokumen' }}</span>
                <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/></svg>
                <input id="receiving-search" type="search" placeholder="{{ $isEn ? 'Document, supplier, item...' : 'Dokumen, supplier, item...' }}"
                    class="{{ $field }} !w-44 !pl-8">
            </label>
            {{-- Export laporan batch periode terpilih (sama dengan menu Export Wastage). --}}
            <details class="relative group">
                <summary class="list-none inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 dark:bg-transparent dark:border-white/10 dark:hover:bg-white/5 text-navy text-xs font-semibold whitespace-nowrap transition cursor-pointer [&::-webkit-details-marker]:hidden">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v12m0 0l-4-4m4 4l4-4M4 20h16"/></svg>
                    Export
                    <svg class="w-3 h-3 transition group-open:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="absolute right-0 z-20 mt-1 w-56 rounded-xl border border-slate-200 bg-white shadow-lg p-1 text-xs font-semibold">
                    <a id="receiving-export-excel" href="#" class="block px-3 py-2 rounded-lg text-navy hover:bg-slate-50 dark:hover:bg-white/5"></a>
                    <a id="receiving-export-pdf" href="#" target="_blank" rel="noopener" class="block px-3 py-2 rounded-lg text-navy hover:bg-slate-50 dark:hover:bg-white/5"></a>
                </div>
            </details>
        </div>
    </div>

    {{-- Ringkasan: KPI berwarna (diisi workspace.js, pola Wastage) + grafik. --}}
    <section data-receiving-panel="overview" class="space-y-5">
        <dl id="receiving-kpis" class="grid grid-cols-2 lg:grid-cols-4 gap-3"></dl>

        <div class="{{ $rCard }} p-5 space-y-4" data-rcv-trend-card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Receiving Trend' : 'Tren Penerimaan' }}</h3>
                    <p class="text-xs text-slate-500">{{ $isEn ? 'Value received and number of documents per period.' : 'Nilai penerimaan dan jumlah dokumen per periode.' }}</p>
                </div>
                <div role="group" aria-label="{{ $isEn ? 'Trend period' : 'Periode tren' }}" class="flex gap-1 p-1 rounded-xl bg-slate-100">
                    <button type="button" data-receiving-trend="day" aria-pressed="false" class="{{ $pill }}">{{ $isEn ? 'Daily' : 'Harian' }}</button>
                    <button type="button" data-receiving-trend="month" aria-pressed="true" class="{{ $pill }}">{{ $isEn ? 'Monthly' : 'Bulanan' }}</button>
                </div>
            </div>
            <div class="relative h-64 lg:h-72 w-full">
                <canvas id="receiving-chart-trend" aria-label="{{ $isEn ? 'Receiving trend chart' : 'Grafik tren penerimaan' }}" role="img"></canvas>
            </div>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-5">
            <div class="{{ $rCard }} p-5 space-y-4">
                <div>
                    <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Top Suppliers' : 'Top Supplier' }}</h3>
                    <p class="text-xs text-slate-500">{{ $isEn ? 'Highest receiving value in the selected period.' : 'Nilai penerimaan terbesar pada periode terpilih.' }}</p>
                </div>
                <div class="relative h-64 w-full"><canvas id="receiving-chart-supplier" role="img" aria-label="{{ $isEn ? 'Top suppliers chart' : 'Grafik top supplier' }}"></canvas></div>
            </div>
            <div class="{{ $rCard }} p-5 space-y-4">
                <div>
                    <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Cost Composition' : 'Komposisi Biaya' }}</h3>
                    <p class="text-xs text-slate-500">{{ $isEn ? 'Direct Used versus Inventory allocation.' : 'Alokasi Direct Used dibanding Inventory.' }}</p>
                </div>
                <div id="receiving-share">
                    <div class="flex flex-wrap items-center gap-5">
                        <div class="relative h-36 w-36 lg:h-44 lg:w-44 shrink-0">
                            <canvas id="receiving-share-chart" role="img" aria-label="{{ $isEn ? 'Cost composition chart' : 'Grafik komposisi biaya' }}"></canvas>
                            <div id="receiving-share-center" class="absolute inset-0 flex flex-col items-center justify-center text-center pointer-events-none"></div>
                        </div>
                        <ul id="receiving-share-legend" class="flex-1 min-w-[12rem] max-w-sm space-y-2 text-xs"></ul>
                    </div>
                </div>
                <p id="receiving-share-note" class="hidden text-xs text-slate-400">{{ $isEn ? 'Not enough allocation data to draw a composition.' : 'Data alokasi belum cukup untuk menggambar komposisi.' }}</p>
            </div>
            <div class="{{ $rCard }} p-5 space-y-4">
                <div>
                    <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Top Items' : 'Top Item' }}</h3>
                    <p class="text-xs text-slate-500">{{ $isEn ? 'Items with the largest amount in the selected period.' : 'Item dengan nilai terbesar pada periode terpilih.' }}</p>
                </div>
                <div class="relative h-64 w-full"><canvas id="receiving-chart-item" role="img" aria-label="{{ $isEn ? 'Top items chart' : 'Grafik top item' }}"></canvas></div>
            </div>
            <div class="{{ $rCard }} p-5 space-y-4">
                <div>
                    <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Allocation by Account' : 'Alokasi per Akun' }}</h3>
                    <p class="text-xs text-slate-500">{{ $isEn ? 'Debit value posted to each account.' : 'Nilai debit yang dibebankan ke tiap akun.' }}</p>
                </div>
                <div class="relative h-64 w-full"><canvas id="receiving-chart-allocation" role="img" aria-label="{{ $isEn ? 'Allocation chart' : 'Grafik alokasi' }}"></canvas></div>
            </div>
        </div>
    </section>

    {{-- Dokumen: tabel sortable + panel detail di bawah tabel (pola pomec-detail). --}}
    <section data-receiving-panel="documents" class="hidden space-y-5">
        <div class="{{ $rCard }} p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Receiving Documents' : 'Dokumen Penerimaan' }}</h3>
                <p class="text-2xs text-slate-500">{{ $isEn ? 'Click a row to see its items and allocation.' : 'Klik baris untuk melihat item dan alokasinya.' }}</p>
            </div>
            <div class="overflow-x-auto">
                <table id="receiving-documents-table" class="w-full min-w-[860px] text-left border-collapse text-xs">
                    <thead class="bg-slate-50/90 border-b border-slate-200 text-2xs font-semibold uppercase tracking-wider text-slate-500"></thead>
                    <tbody class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
            <div id="receiving-documents-pagination"></div>
        </div>
        <div id="receiving-document-detail" class="hidden {{ $rCard }} p-5 space-y-4"></div>
    </section>

    {{-- Item: semua baris item periode terpilih. --}}
    <section data-receiving-panel="items" class="hidden">
        <div class="{{ $rCard }} p-5 space-y-3">
            <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Received Items' : 'Item Diterima' }}</h3>
            <div class="overflow-x-auto">
                <table id="receiving-items-table" class="w-full min-w-[820px] text-left border-collapse text-xs">
                    <thead class="bg-slate-50/90 border-b border-slate-200 text-2xs font-semibold uppercase tracking-wider text-slate-500"></thead>
                    <tbody class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
            <div id="receiving-items-pagination"></div>
        </div>
    </section>

    {{-- Supplier: agregat per supplier. --}}
    <section data-receiving-panel="suppliers" class="hidden">
        <div class="{{ $rCard }} p-5 space-y-3">
            <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Supplier Summary' : 'Rekap Supplier' }}</h3>
            <div class="overflow-x-auto">
                <table id="receiving-suppliers-table" class="w-full min-w-[720px] text-left border-collapse text-xs">
                    <thead class="bg-slate-50/90 border-b border-slate-200 text-2xs font-semibold uppercase tracking-wider text-slate-500"></thead>
                    <tbody class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
            <div id="receiving-suppliers-pagination"></div>
        </div>
    </section>

    {{-- Alokasi: akun Direct Used dan Inventory. --}}
    <section data-receiving-panel="allocations" class="hidden">
        <div class="{{ $rCard }} p-5 space-y-3">
            <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Cost Allocation' : 'Alokasi Biaya' }}</h3>
            <div class="overflow-x-auto">
                <table id="receiving-allocations-table" class="w-full min-w-[720px] text-left border-collapse text-xs">
                    <thead class="bg-slate-50/90 border-b border-slate-200 text-2xs font-semibold uppercase tracking-wider text-slate-500"></thead>
                    <tbody class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
            <div id="receiving-allocations-pagination"></div>
        </div>
    </section>
    @endunless

    {{-- Satu batch bulanan = satu laporan Finance: Draft → Menunggu HOD → Menunggu GM → Final (pola Wastage). --}}
    <section class="{{ $rCard }} overflow-hidden" aria-labelledby="receiving-reports-title">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 border-b border-slate-100">
            <div>
                <h3 id="receiving-reports-title" class="text-base font-heading font-bold text-navy">
                    {{ $isEn ? 'Receiving Reports' : 'Laporan Receiving' }}
                    <span id="receiving-batch-count" class="ml-1 font-mono-num text-slate-500"></span>
                </h3>
                <p class="text-xs text-slate-500">{{ $isEn ? 'Each month forms one Finance report for Head of Department and GM approval.' : 'Setiap bulan menjadi satu laporan Finance untuk persetujuan Head of Department lalu GM.' }}</p>
            </div>
            <div role="group" aria-label="Status" class="flex flex-wrap gap-1 p-1 rounded-xl bg-slate-100">
                @foreach ($isEn
                    ? ['all' => 'All', 'draft' => 'Draft', 'submitted' => 'Awaiting HOD', 'in_review' => 'In review', 'returned' => 'Returned', 'reviewed' => 'Awaiting GM', 'approved' => 'Final']
                    : ['all' => 'Semua', 'draft' => 'Draft', 'submitted' => 'Menunggu HOD', 'in_review' => 'Diperiksa', 'returned' => 'Dikembalikan', 'reviewed' => 'Menunggu GM', 'approved' => 'Final'] as $key => $label)
                    <button type="button" data-rcv-status="{{ $key }}" aria-pressed="false" class="{{ $pill }} !py-1">{{ $label }} <span data-count class="font-mono-num text-slate-400"></span></button>
                @endforeach
            </div>
        </div>
        <div class="overflow-x-auto">
            <table id="receiving-reports-table" class="w-full min-w-[760px] text-left border-collapse text-xs">
                <thead class="bg-slate-50/90 border-b border-slate-200 text-2xs font-semibold uppercase tracking-wider text-slate-500"></thead>
                <tbody class="divide-y divide-slate-100"></tbody>
            </table>
        </div>
        <div id="receiving-reports-pagination"></div>
    </section>
</div>

{{-- Dialog Import Excel Receiving (markup sama dengan dialog import Wastage). Logika di workspace.js. --}}
@if ($canModifyReceiving)
    <dialog id="receiving-import-modal" aria-labelledby="receiving-import-title"
        class="m-auto w-[calc(100%-2rem)] max-w-2xl max-h-[90vh] p-0 rounded-2xl bg-white text-slate-900 border border-slate-200 shadow-2xl backdrop:bg-slate-900/50 open:flex flex-col overflow-hidden">
        <div class="flex items-start justify-between gap-3 px-6 py-4 border-b border-slate-100">
            <div>
                <h3 id="receiving-import-title" class="text-base font-heading font-bold text-navy">
                    {{ $isEn ? 'Import Receiving Report' : 'Impor Receiving Report' }}
                </h3>
                <p class="text-xs text-slate-500">
                    {{ $isEn
                        ? 'Upload the Receiving Report exported from Power Pro. Documents already saved are skipped; only new documents are added to the month batch.'
                        : 'Unggah Receiving Report hasil ekspor Power Pro. Dokumen yang sudah tersimpan dilewati; hanya dokumen baru yang ditambahkan ke batch bulanannya.' }}
                </p>
            </div>
            <button type="button" data-rcv-import-close aria-label="{{ $isEn ? 'Close' : 'Tutup' }}"
                class="p-1.5 rounded-lg text-slate-400 hover:text-navy hover:bg-slate-100 transition cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="px-6 py-5 space-y-4 overflow-y-auto">
            <form id="receiving-import-form" class="space-y-3">
                @csrf
                <div class="relative flex items-center gap-3 rounded-xl border border-dashed border-slate-300 hover:border-teal focus-within:border-teal focus-within:ring-2 focus-within:ring-teal/25 px-4 py-4 transition">
                    <span class="w-10 h-10 rounded-xl bg-cyan-50 text-teal flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span id="rcv-file-name" data-empty="{{ $isEn ? 'Choose a file or drop it here' : 'Pilih file atau seret ke sini' }}"
                            class="block text-xs font-semibold text-navy truncate">{{ $isEn ? 'Choose a file or drop it here' : 'Pilih file atau seret ke sini' }}</span>
                        <span class="block text-2xs text-slate-500">{{ $isEn ? '.xls, .xlsx, or .csv up to 5 MB (month detected from document dates)' : '.xls, .xlsx, atau .csv, maksimal 5 MB (bulan otomatis dari tanggal dokumen)' }}</span>
                    </span>
                    <span class="hidden sm:inline-block px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-semibold text-navy shrink-0">{{ $isEn ? 'Browse' : 'Cari file' }}</span>
                    <input type="file" name="excel_file" id="rcv-excel-file" accept=".xls,.xlsx,.csv" required aria-label="{{ $isEn ? 'Excel file' : 'File Excel' }}"
                        class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                </div>
            </form>

            <div id="rcv-import-banner" role="status" class="hidden"></div>

            <div id="rcv-preview-area" class="hidden max-h-64 overflow-auto border border-slate-200 rounded-xl">
                <table class="w-full min-w-[560px] text-left border-collapse text-xs">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 sticky top-0">
                        <tr>
                            <th class="py-2.5 px-3">{{ $isEn ? 'Document' : 'Dokumen' }}</th>
                            <th class="py-2.5 px-3">{{ $isEn ? 'Date' : 'Tanggal' }}</th>
                            <th class="py-2.5 px-3">Supplier</th>
                            <th class="py-2.5 px-3 text-right">Item</th>
                            <th class="py-2.5 px-3 text-right">Subtotal</th>
                            <th class="py-2.5 px-3">Status</th>
                        </tr>
                    </thead>
                    <tbody id="rcv-preview-tbody" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4 border-t border-slate-100 bg-slate-50">
            <p class="text-2xs text-slate-500">{{ $isEn ? 'Nothing is saved until you confirm.' : 'Belum ada yang tersimpan sebelum dikonfirmasi.' }}</p>
            <div class="flex items-center gap-2 ml-auto">
                <button type="button" data-rcv-import-close
                    class="py-2 px-4 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-navy text-xs font-semibold transition cursor-pointer">{{ $isEn ? 'Cancel' : 'Batal' }}</button>
                <button type="submit" form="receiving-import-form" id="rcv-preview-btn"
                    data-busy="{{ $isEn ? 'Checking…' : 'Memeriksa…' }}"
                    class="py-2 px-4 rounded-xl bg-teal hover:bg-teal-light text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50">{{ $isEn ? 'Check File' : 'Periksa File' }}</button>
                <button type="button" id="rcv-draft-btn"
                    class="hidden py-2 px-4 rounded-xl border border-navy/30 bg-white text-navy hover:bg-navy/5 text-xs font-semibold transition cursor-pointer disabled:opacity-50">{{ $isEn ? 'Save as Draft' : 'Simpan Draft' }}</button>
                <button type="button" id="rcv-commit-btn"
                    class="hidden py-2 px-4 rounded-xl bg-navy hover:bg-navy-light text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50">{{ $isEn ? 'Submit to HOD' : 'Ajukan ke HOD' }}</button>
            </div>
        </div>
    </dialog>
@endif
