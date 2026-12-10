{{-- [POWERPRO-IMPORT] Halaman modul departemen: Daily Revenue Report (FIN) & Room Statistic Report (FO). --}}
@php
    $isEn = ($locale ?? 'id') === 'en';
    $type = strtoupper((string) ($moduleType ?? 'DRR'));
    $isDrr = $type === 'DRR';
    $deptCode = $isDrr ? 'FIN' : 'FO';
    $deptLabel = $isDrr ? 'Finance' : 'Front Office';
    $moduleTitle = $isDrr ? 'Daily Revenue Report' : 'Room Statistic Report';
    $iconKey = $isDrr ? 'drr' : 'rs';
    $rootId = $isDrr ? 'drr-root' : 'rs-root';

    $ppCard = 'bg-white dark:bg-[#161F2E] border border-slate-200/80 dark:border-white/10 rounded-2xl shadow-[0_1px_3px_rgba(15,23,42,0.04)]';
    $ppField = 'px-3 py-2 text-xs rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#0F172A] text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal';

    $caps = $powerProCapabilities ?? [];
    $uploadableValues = collect($caps['uploadable_types'] ?? [])->pluck('value')->all();
    $reviewableValues = collect($caps['reviewable_types'] ?? [])->pluck('value')->all();
    $modCanUpload = in_array($type, $uploadableValues, true);
    $modCanReview = in_array($type, $reviewableValues, true);
    $modWaiting = $isDrr ? (int) ($drrWaitingCount ?? 0) : (int) ($rsWaitingCount ?? 0);

    $defaultSubtab = $modCanReview && $modWaiting > 0
        ? 'approval'
        : ($modCanUpload ? 'upload' : 'history');
@endphp

<div id="{{ $rootId }}" data-powerpro-module data-report-type="{{ $type }}" class="space-y-5"
    data-locale="{{ $locale ?? 'id' }}"
    data-can-upload="{{ $modCanUpload ? '1' : '0' }}"
    data-can-review="{{ $modCanReview ? '1' : '0' }}"
    data-default-subtab="{{ $defaultSubtab }}">

    {{-- Header 3-lapis mengikuti pola POMEC / Wastage / Receiving --}}
    <div class="{{ $ppCard }}">
        <div class="p-4 sm:p-5 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="space-y-1 min-w-0 max-w-3xl">
                    <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400">
                        @if ($user->canAccessAllDepartments() || count($user->accessibleDepartmentIds()) > 1)
                            <button type="button" onclick="selectReportDepartment('')" class="font-semibold text-teal hover:underline cursor-pointer">{{ $isEn ? 'Department Reports' : 'Laporan Departemen' }}</button>
                            <span aria-hidden="true">&rsaquo;</span>
                            <button type="button" onclick="selectReportDepartment('{{ $deptCode }}')" class="font-semibold text-teal hover:underline cursor-pointer">{{ $deptLabel }}</button>
                        @else
                            <span>{{ $deptLabel }}</span>
                        @endif
                        <span aria-hidden="true">&rsaquo;</span>
                        <span aria-current="page" class="font-semibold text-navy dark:text-white">{{ $moduleTitle }}</span>
                    </nav>

                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="exec-icon" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $iconKey, 'threeD' => true])</span>
                        <h2 class="text-lg font-heading font-extrabold text-navy dark:text-white truncate">{{ $moduleTitle }}</h2>
                    </div>

                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        @if ($isDrr)
                            {{ $isEn
                                ? 'Daily revenue, liabilities, and payment report exported from Power Pro (.XLS BIFF4). Room Revenue in DRR is nett (excluding 10% Service Charge).'
                                : 'Laporan pendapatan harian, kewajiban pajak, dan pembayaran dari Power Pro (.XLS BIFF4). Room Revenue pada DRR bersifat nett (sebelum 10% Service Charge).' }}
                        @else
                            {{ $isEn
                                ? 'Daily room statistics, occupancy, ADR, and RevPAR exported from Power Pro (.XLS BIFF4). Room Revenue in RS includes 10% Service Charge.'
                                : 'Laporan statistik kamar harian, okupansi, ADR, dan RevPAR dari Power Pro (.XLS BIFF4). Room Revenue pada RS sudah termasuk 10% Service Charge.' }}
                        @endif
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200/80 dark:border-white/10 text-2xs font-semibold text-slate-600 dark:text-slate-300">
                        <span class="w-1.5 h-1.5 rounded-full {{ $isDrr ? 'bg-teal' : 'bg-indigo-500' }}"></span>
                        <span>File {{ $type }} (.XLS)</span>
                    </span>
                    <button type="button" data-pp-role="refresh-btn"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-transparent hover:bg-slate-50 dark:hover:bg-white/5 text-xs font-semibold text-navy dark:text-slate-200 transition cursor-pointer">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        <span>{{ $isEn ? 'Refresh' : 'Muat Ulang' }}</span>
                    </button>
                </div>
            </div>

            {{-- 4 Compact KPI Counters khusus modul ini --}}
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 pt-1">
                <div class="rounded-xl bg-slate-50/80 dark:bg-white/5 border border-slate-200/70 dark:border-white/10 px-3.5 py-2.5">
                    <div class="text-2xs font-medium text-slate-500 dark:text-slate-400">{{ $isEn ? "Total {$type} Uploads" : "Total Laporan {$type}" }}</div>
                    <div data-pp-role="stat-total" class="mt-0.5 text-xl font-heading font-extrabold font-mono-num text-navy dark:text-white">0</div>
                </div>
                <div class="rounded-xl bg-amber-50/70 dark:bg-amber-500/10 border border-amber-200/70 dark:border-amber-400/20 px-3.5 py-2.5">
                    <div class="text-2xs font-medium text-amber-800 dark:text-amber-300">{{ $isEn ? 'Waiting Approval' : 'Menunggu Approval' }}</div>
                    <div data-pp-role="stat-waiting" class="mt-0.5 text-xl font-heading font-extrabold font-mono-num text-amber-700 dark:text-amber-300">{{ $modWaiting }}</div>
                </div>
                <div class="rounded-xl bg-emerald-50/70 dark:bg-emerald-500/10 border border-emerald-200/70 dark:border-emerald-400/20 px-3.5 py-2.5">
                    <div class="text-2xs font-medium text-emerald-800 dark:text-emerald-300">{{ $isEn ? 'Approved (Live)' : 'Disetujui (Aktif)' }}</div>
                    <div data-pp-role="stat-approved" class="mt-0.5 text-xl font-heading font-extrabold font-mono-num text-emerald-700 dark:text-emerald-300">0</div>
                </div>
                <div class="rounded-xl bg-rose-50/70 dark:bg-rose-500/10 border border-rose-200/70 dark:border-rose-400/20 px-3.5 py-2.5">
                    <div class="text-2xs font-medium text-rose-800 dark:text-rose-300">{{ $isEn ? 'Revision Needed' : 'Perlu Revisi' }}</div>
                    <div data-pp-role="stat-revision" class="mt-0.5 text-xl font-heading font-extrabold font-mono-num text-crimson dark:text-rose-300">0</div>
                </div>
            </div>
        </div>

        {{-- Sub-tab Navigation --}}
        <nav aria-label="{{ $moduleTitle }} sections" class="flex gap-1 overflow-x-auto px-3 sm:px-5 border-t border-slate-100 dark:border-white/10">
            @if ($modCanUpload)
                <button type="button" data-pp-subtab="upload" aria-pressed="{{ $defaultSubtab === 'upload' ? 'true' : 'false' }}"
                    class="pp-subtab-btn inline-flex items-center gap-1.5 px-3.5 py-2.5 -mb-px border-b-2 text-xs font-semibold whitespace-nowrap transition cursor-pointer {{ $defaultSubtab === 'upload' ? 'border-teal text-navy dark:text-white' : 'border-transparent text-slate-500 hover:text-navy dark:hover:text-white' }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                    <span>{{ $isEn ? "Upload {$type}" : "Unggah {$type}" }}</span>
                </button>
            @endif

            @if ($modCanReview)
                <button type="button" data-pp-subtab="approval" aria-pressed="{{ $defaultSubtab === 'approval' ? 'true' : 'false' }}"
                    class="pp-subtab-btn inline-flex items-center gap-1.5 px-3.5 py-2.5 -mb-px border-b-2 text-xs font-semibold whitespace-nowrap transition cursor-pointer {{ $defaultSubtab === 'approval' ? 'border-teal text-navy dark:text-white' : 'border-transparent text-slate-500 hover:text-navy dark:hover:text-white' }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>{{ $isEn ? 'Waiting Approval' : 'Menunggu Approval' }}</span>
                    <span data-pp-role="approval-pill" class="font-mono-num px-1.5 py-0.5 rounded-full text-2xs bg-amber-500 text-white leading-none {{ $modWaiting > 0 ? '' : 'hidden' }}">{{ $modWaiting }}</span>
                </button>
            @endif

            <button type="button" data-pp-subtab="history" aria-pressed="{{ $defaultSubtab === 'history' ? 'true' : 'false' }}"
                class="pp-subtab-btn inline-flex items-center gap-1.5 px-3.5 py-2.5 -mb-px border-b-2 text-xs font-semibold whitespace-nowrap transition cursor-pointer {{ $defaultSubtab === 'history' ? 'border-teal text-navy dark:text-white' : 'border-transparent text-slate-500 hover:text-navy dark:hover:text-white' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>{{ $isEn ? "{$type} History & Archive" : "Riwayat & Arsip {$type}" }}</span>
            </button>
        </nav>
    </div>

    {{-- SUBTAB 1: UNGGAH & PREVIEW --}}
    @if ($modCanUpload)
        <div data-pp-panel="upload" class="pp-subtab-panel space-y-4 {{ $defaultSubtab === 'upload' ? '' : 'hidden' }}">
            <div class="{{ $ppCard }} p-4 sm:p-6 space-y-5">
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 text-2xs">
                    <div class="flex items-center gap-2 px-3 py-2 rounded-xl bg-navy/5 dark:bg-white/5 border border-navy/10 dark:border-white/10">
                        <span class="w-5 h-5 rounded-full bg-navy text-white font-mono-num font-bold flex items-center justify-center shrink-0">1</span>
                        <span class="font-semibold text-navy dark:text-slate-200">{{ $isEn ? "Drop {$type} .XLS" : "Pilih / Drop {$type} .XLS" }}</span>
                    </div>
                    <div class="flex items-center gap-2 px-3 py-2 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200/70 dark:border-white/10">
                        <span class="w-5 h-5 rounded-full bg-teal/15 text-teal font-mono-num font-bold flex items-center justify-center shrink-0">2</span>
                        <span class="font-medium text-slate-600 dark:text-slate-300">{{ $isEn ? 'Verify Full Data' : 'Cek Data Lengkap' }}</span>
                    </div>
                    <div class="flex items-center gap-2 px-3 py-2 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200/70 dark:border-white/10">
                        <span class="w-5 h-5 rounded-full bg-amber-100 text-amber-700 font-mono-num font-bold flex items-center justify-center shrink-0">3</span>
                        <span class="font-medium text-slate-600 dark:text-slate-300">{{ $isEn ? "Submit to HOD {$deptLabel}" : "Submit ke HOD {$deptLabel}" }}</span>
                    </div>
                    <div class="flex items-center gap-2 px-3 py-2 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200/70 dark:border-white/10">
                        <span class="w-5 h-5 rounded-full bg-emerald-100 text-emerald-700 font-mono-num font-bold flex items-center justify-center shrink-0">4</span>
                        <span class="font-medium text-slate-600 dark:text-slate-300">{{ $isEn ? 'HOD Approves → Dashboard' : 'HOD Approve → Dashboard' }}</span>
                    </div>
                </div>

                <div data-pp-role="dropzone" tabindex="0" role="button" aria-label="{{ $isEn ? "Drop {$moduleTitle} XLS files here or click to browse" : "Seret file XLS {$moduleTitle} ke sini atau klik untuk memilih" }}"
                    class="relative rounded-2xl border-2 border-dashed border-slate-300 dark:border-white/20 bg-slate-50/70 dark:bg-white/[0.02] hover:border-teal hover:bg-teal/[0.03] transition p-8 text-center cursor-pointer">
                    <input type="file" data-pp-role="file-input" class="sr-only" multiple accept=".xls">
                    <div class="mx-auto w-12 h-12 rounded-2xl bg-navy/10 dark:bg-teal/15 text-navy dark:text-teal flex items-center justify-center mb-3">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/></svg>
                    </div>
                    <div class="text-sm font-heading font-bold text-navy dark:text-white">
                        {{ $isEn ? "Drag & drop {$moduleTitle} (.XLS) files here, or click to select" : "Seret & lepas file {$moduleTitle} (.XLS) ke sini, atau klik untuk memilih" }}
                    </div>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                        {{ $isEn
                            ? 'Supports single or bulk upload (up to 31 daily files at once). Magic bytes & report dates are validated automatically.'
                            : 'Mendukung upload satuan maupun bulk (hingga 31 file harian sekaligus). Magic bytes & tanggal laporan divalidasi otomatis.' }}
                    </p>
                </div>

                <div data-pp-role="preview-loading" class="hidden flex items-center justify-center gap-2.5 py-6 text-xs font-semibold text-teal">
                    <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                    </svg>
                    <span>{{ $isEn ? "Validating magic bytes and parsing {$type} files..." : "Memvalidasi magic bytes dan membaca file {$type}..." }}</span>
                </div>

                <div data-pp-role="preview-area" class="hidden space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-slate-100 dark:border-white/10">
                        <div>
                            <h3 class="text-sm font-heading font-bold text-navy dark:text-white">
                                {{ $isEn ? "Preview {$moduleTitle}" : "Preview Data {$moduleTitle}" }}
                            </h3>
                            <p data-pp-role="preview-meta" class="text-xs text-slate-500 dark:text-slate-400"></p>
                        </div>
                        <button type="button" data-pp-role="clear-preview"
                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/10 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:text-navy dark:hover:text-white hover:bg-slate-50 dark:hover:bg-white/5 transition cursor-pointer">
                            {{ $isEn ? 'Reset Selection' : 'Bersihkan Pilihan' }}
                        </button>
                    </div>

                    <div data-pp-role="preview-list" class="space-y-3"></div>

                    <div data-pp-role="commit-bar" class="hidden flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-4 border-t border-slate-100 dark:border-white/10">
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            {{ $isEn
                                ? "Submitted {$type} reports wait for HOD {$deptLabel} approval before appearing on Executive Dashboard."
                                : "Laporan {$type} yang di-submit menunggu persetujuan HOD {$deptLabel} sebelum masuk ke Executive Dashboard." }}
                        </p>
                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <button type="button" data-pp-role="commit-draft"
                                class="px-4 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-transparent hover:bg-slate-50 dark:hover:bg-white/5 text-xs font-semibold text-navy dark:text-slate-200 transition cursor-pointer">
                                {{ $isEn ? 'Save as Draft' : 'Simpan Draft' }}
                            </button>
                            <button type="button" data-pp-role="commit-submit"
                                class="px-4 py-2 rounded-xl bg-navy hover:bg-navy-light text-white text-xs font-semibold shadow-xs transition cursor-pointer">
                                {{ $isEn ? 'Submit for HOD Approval' : 'Submit ke Approval HOD' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- SUBTAB 2: MENUNGGU APPROVAL HOD --}}
    @if ($modCanReview)
        <div data-pp-panel="approval" class="pp-subtab-panel space-y-4 {{ $defaultSubtab === 'approval' ? '' : 'hidden' }}">
            <div class="{{ $ppCard }} p-4 sm:p-5 space-y-4">
                <div>
                    <h3 class="text-sm font-heading font-bold text-navy dark:text-white">
                        {{ $isEn ? "{$moduleTitle} Waiting for Approval" : "Antrean Approval {$moduleTitle}" }}
                    </h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        {{ $isEn
                            ? 'Approving a report automatically marks any older approved version for the same date as Superseded.'
                            : 'Menyetujui laporan otomatis mengubah versi Disetujui sebelumnya pada tanggal yang sama menjadi Digantikan.' }}
                    </p>
                </div>
                <div data-pp-role="approval-list" class="space-y-3"></div>
            </div>
        </div>
    @endif

    {{-- SUBTAB 3: RIWAYAT & ARSIP --}}
    <div data-pp-panel="history" class="pp-subtab-panel space-y-4 {{ $defaultSubtab === 'history' ? '' : 'hidden' }}">
        <div class="{{ $ppCard }} p-4 sm:p-5 space-y-4">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                <h3 class="text-sm font-heading font-bold text-navy dark:text-white">
                    {{ $isEn ? "{$moduleTitle} Archive" : "Riwayat & Arsip {$moduleTitle}" }}
                </h3>
                <div class="flex flex-wrap items-center gap-2">
                    <select data-pp-role="filter-status" class="{{ $ppField }}" aria-label="{{ $isEn ? 'Filter status' : 'Filter status' }}">
                        <option value="">{{ $isEn ? 'All Statuses' : 'Semua Status' }}</option>
                        <option value="draft">Draft</option>
                        <option value="waiting_approval">{{ $isEn ? 'Waiting Approval' : 'Menunggu Approval' }}</option>
                        <option value="approved">{{ $isEn ? 'Approved' : 'Disetujui' }}</option>
                        <option value="revision_needed">{{ $isEn ? 'Revision Needed' : 'Perlu Revisi' }}</option>
                        <option value="superseded">{{ $isEn ? 'Superseded' : 'Digantikan' }}</option>
                    </select>
                    <input type="search" data-pp-role="filter-search" class="{{ $ppField }} w-48"
                        placeholder="{{ $isEn ? 'Search date / filename...' : 'Cari tanggal / nama file...' }}">
                </div>
            </div>

            <div data-pp-role="bulk-bar" class="hidden flex flex-col sm:flex-row sm:items-center justify-between gap-2 rounded-xl border border-rose-200 dark:border-rose-400/25 bg-rose-50/70 dark:bg-rose-500/10 px-3.5 py-2.5">
                <p class="text-xs text-rose-800 dark:text-rose-200">
                    <span data-pp-role="bulk-count" class="font-mono-num font-bold">0</span>
                    {{ $isEn ? "{$type} report(s) selected." : "laporan {$type} dipilih." }}
                </p>
                <div class="flex items-center gap-2">
                    <button type="button" data-pp-role="bulk-clear"
                        class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-transparent text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-white/5 cursor-pointer">
                        {{ $isEn ? 'Cancel' : 'Batal' }}
                    </button>
                    <button type="button" data-pp-role="bulk-delete"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-crimson-dark hover:bg-crimson text-white text-xs font-semibold cursor-pointer disabled:opacity-60">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        {{ $isEn ? 'Delete Selected' : 'Hapus Terpilih' }}
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200/80 dark:border-white/10">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50/90 dark:bg-white/5 border-b border-slate-200/80 dark:border-white/10 text-2xs uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            <th class="py-2.5 pl-3 pr-1 w-8">
                                <input type="checkbox" data-pp-role="select-all" class="rounded border-slate-300 text-crimson-dark focus:ring-rose-300 cursor-pointer"
                                    aria-label="{{ $isEn ? 'Select all deletable reports' : 'Pilih semua laporan yang bisa dihapus' }}">
                            </th>
                            <th class="py-2.5 px-3 font-semibold">{{ $isEn ? 'Report Date' : 'Tanggal' }}</th>
                            <th class="py-2.5 px-3 font-semibold">{{ $isEn ? 'File & Version' : 'File & Versi' }}</th>
                            <th class="py-2.5 px-3 font-semibold">{{ $isEn ? 'Key Figures' : 'Ringkasan Angka' }}</th>
                            <th class="py-2.5 px-3 font-semibold">Status</th>
                            <th class="py-2.5 px-3 font-semibold">{{ $isEn ? 'Uploaded / Reviewed' : 'Pengunggah / Reviewer' }}</th>
                            <th class="py-2.5 px-3 font-semibold text-right">{{ $isEn ? 'Actions' : 'Aksi' }}</th>
                        </tr>
                    </thead>
                    <tbody data-pp-role="history-tbody" class="divide-y divide-slate-100 dark:divide-white/10"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>
