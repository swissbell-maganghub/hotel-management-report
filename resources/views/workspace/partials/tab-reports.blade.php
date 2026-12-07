@php
    $isEn = $locale === 'en';
    $statusBadgeMap = [
        'approved' => ['bg-emerald-50 text-emerald-700 border-emerald-200', $isEn ? 'FINAL · GM APPROVED' : 'FINAL · DISETUJUI GM'],
        'reviewed' => ['bg-cyan-50 text-teal border-cyan-200', $isEn ? 'HOD APPROVED · AWAITING GM' : 'DISETUJUI HOD · MENUNGGU GM'],
        'in_review' => ['bg-cyan-50 text-teal border-cyan-200', 'REVIEW'],
        'submitted' => ['bg-amber-50 text-amber-700 border-amber-200', 'SUBMITTED'],
        'returned' => ['bg-rose-50 text-crimson-dark border-rose-200', 'RETURNED / REVISION'],
        'draft' => ['bg-slate-100 text-slate-600 border-slate-200', 'DRAFT'],
    ];
@endphp

<div class="space-y-6">
    @php
        $accessibleDeptIds = $user->accessibleDepartmentIds();
        $submenuDepts = ($accessibleDepts ?? $departments->reject(fn ($d) => $d->code === 'ANG')->filter(fn ($d) => $user->canAccessAllDepartments() || in_array($d->id, $accessibleDeptIds, true)))->values();
        $showDeptFilter = $user->canAccessAllDepartments() || $submenuDepts->count() > 1;
        $currentDeptCode = $activeReportDept ?? '';
        $multiDept = $submenuDepts->count() > 1;
        $showOverview = $multiDept && $currentDeptCode === '';
        $currentDeptObj = $currentDeptCode ? $submenuDepts->firstWhere('code', $currentDeptCode) : null;
        $fieldCls = 'w-full h-9 px-3 text-xs rounded-xl border border-slate-200 bg-white text-slate-700 focus:outline-none focus:ring-2 focus:ring-teal/30 focus:border-teal';
        // Daftar jenis laporan/template unik dari laporan yang ada (+ template aktif) agar tidak tercampur saat difilter.
        $filterTemplates = $reports->pluck('template')->merge($templates ?? collect())->filter()->unique('code')->sortBy('code')->values();
        $collapseInsightsDefault = $user->isStaff();
        // GM/IT Admin membuka satu departemen: overview ringkas; filter, tabel, dan histori lewat "Semua laporan".
        $deptOverview = $multiDept && $currentDeptCode !== '';
        $listOnly = $deptOverview ? 'hidden' : '';
        $overviewOnly = $deptOverview ? '' : 'hidden';
        $deptCard = 'bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_18px_-10px_rgba(15,41,66,0.28)]';
        // Baris status di kepala halaman mengikuti cakupan yang sedang dibuka (semua / satu departemen).
        $headerReports = $currentDeptObj ? $reports->where('department_id', $currentDeptObj->id) : $reports;
        $witaNow = now()->timezone('Asia/Makassar');
        $monthLabel = $witaNow->copy()->locale($locale)->translatedFormat('F Y');
        $headerLastSubmitted = $headerReports->pluck('submitted_at')->filter()->max();
        $headerThisMonth = $headerReports->filter(fn ($r) => $r->period_date?->format('Y-m') === $witaNow->format('Y-m'))->count();
        $headerAwaitingGm = $headerReports->where('status', 'reviewed')->count();
        $headerPendingHod = $headerReports->whereIn('status', ['submitted', 'in_review'])->count();
    @endphp

    <!-- Page header: pola yang sama dengan Executive Dashboard dan modul POMEC/Wastage/Receiving. -->
    <section class="{{ $deptCard }} overflow-hidden">
        <div class="p-4 sm:p-5 space-y-3.5">
            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                <div class="space-y-1.5 min-w-0 max-w-3xl">
                    @if ($multiDept)
                        {{-- Breadcrumb: posisi + jalan kembali ke ringkasan; disembunyikan di ringkasan itu sendiri. --}}
                        <nav id="reports-back-btn" aria-label="Breadcrumb" class="{{ $showOverview ? 'hidden' : '' }} flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                            <button type="button" onclick="selectReportDepartment('')" class="font-semibold text-teal hover:underline cursor-pointer">{{ $isEn ? 'Department Reports' : 'Laporan Departemen' }}</button>
                            <span aria-hidden="true">&rsaquo;</span>
                            {{-- Di daftar lengkap, klik nama departemen kembali ke overview-nya. --}}
                            <button type="button" id="reports-crumb-dept" onclick="openDeptOverview()" class="font-semibold text-navy hover:underline cursor-pointer">{{ $currentDeptObj?->localizedName($locale) }}</button>
                        </nav>
                    @endif
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span id="reports-active-dept-icon" class="exec-icon" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $currentDeptObj?->code ?: 'reports', 'threeD' => true])</span>
                        <h2 id="reports-active-dept-title" class="text-lg font-heading font-extrabold text-navy truncate">
                            {{ $currentDeptObj ? $currentDeptObj->localizedName($locale) : ($showDeptFilter ? ($isEn ? 'Department Overview' : 'Ringkasan Departemen') : ($submenuDepts->first()?->localizedName($locale) ?? ($isEn ? 'Department Reports' : 'Laporan Departemen'))) }}
                        </h2>
                    </div>
                    <p id="reports-active-dept-subtitle" class="text-xs text-slate-500">
                        {{ $currentDeptObj
                            ? (($isEn ? ($currentDeptObj->description_en ?: $currentDeptObj->description) : $currentDeptObj->description) ?: ($isEn ? 'Focused report workspace & approval queue for this department.' : 'Ruang laporan, analitik, dan histori khusus departemen ini.'))
                            : ($showDeptFilter
                                ? ($isEn ? 'Pick a department to see its reports, charts, and history.' : 'Pilih departemen untuk melihat laporan, grafik, dan historinya.')
                                : ($isEn ? 'Department report review and archive.' : 'Pemeriksaan dan arsip laporan departemen Anda.')) }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    @if ($user->canCreateReports())
                        <button type="button" id="reports-dept-create-btn" onclick="createReportForActiveDept()"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-navy hover:bg-navy-light text-white text-xs font-semibold transition cursor-pointer">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                            <span id="reports-dept-create-label">{{ $currentDeptObj ? (($isEn ? 'New ' : 'Buat Laporan ').$currentDeptObj->code) : ($isEn ? 'Create Report' : 'Buat Laporan') }}</span>
                        </button>
                    @endif
                </div>
            </div>

            {{-- Baris status ringkas seperti strip "freshness" di halaman modul. --}}
            <div class="flex flex-wrap items-center gap-2 pt-3.5 border-t border-slate-100 text-2xs text-slate-500">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-50 border border-slate-200/80 font-mono-num text-slate-600">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0"></span>
                    {{ $isEn ? 'Last submitted' : 'Terakhir dikirim' }}:
                    <strong class="font-semibold text-navy">{{ $headerLastSubmitted ? $headerLastSubmitted->copy()->timezone('Asia/Makassar')->format('d M Y, H:i').' WITA' : '-' }}</strong>
                </span>
                <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-slate-50 border border-slate-200/80 font-mono-num text-slate-600">{{ $headerThisMonth }} {{ $isEn ? 'reports this month' : 'laporan bulan ini' }}</span>
                @if ($headerPendingHod > 0)
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-amber-50 border border-amber-200 font-mono-num font-semibold text-amber-700">{{ $headerPendingHod }} {{ $isEn ? 'awaiting HOD' : 'menunggu HOD' }}</span>
                @endif
                @if ($headerAwaitingGm > 0)
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-cyan-50 border border-cyan-200 font-mono-num font-semibold text-teal">{{ $headerAwaitingGm }} {{ $isEn ? 'awaiting GM' : 'menunggu GM' }}</span>
                @endif
                @if ($departmentMatrix->isNotEmpty())
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200 font-mono-num font-semibold text-emerald-700">{{ $departmentMatrix->where('reported_this_month', true)->count() }}/{{ $departmentMatrix->count() }} {{ $isEn ? 'departments reported for' : 'departemen sudah lapor' }} {{ $monthLabel }}</span>
                @endif
            </div>
        </div>
    </section>

    @if ($multiDept)
        {{-- Ringkasan semua departemen; kartu dan daftar dirender oleh workspace.js. --}}
        <div id="reports-overview" class="{{ $showOverview ? '' : 'hidden' }} space-y-6">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Department Pulse' : 'Ringkasan Departemen' }}</h3>
                    <p class="text-xs text-slate-500">{{ $isEn ? 'Latest report status per department and what still needs follow-up' : 'Status laporan terbaru tiap departemen dan yang masih perlu ditindaklanjuti' }}</p>
                </div>
                <button type="button" data-show-all-reports class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-navy hover:bg-slate-50 hover:border-slate-300 shadow-2xs transition cursor-pointer">
                    <span>{{ $isEn ? 'All reports & history' : 'Semua laporan & histori' }}</span>
                    <span aria-hidden="true">&rarr;</span>
                </button>
            </div>
            <div id="reports-overview-cards" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5"></div>
            <div class="{{ $deptCard }} overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 px-5 py-4 border-b border-slate-100">
                    <div class="flex items-center gap-3 min-w-0">
                        <span class="exec-icon" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => 'shield-check', 'threeD' => true])</span>
                        <div class="min-w-0">
                            <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Waiting for follow-up' : 'Menunggu tindak lanjut' }}</h3>
                            <p class="text-xs text-slate-500">{{ $isEn ? 'Reports currently awaiting review or revision' : 'Laporan yang sedang menunggu pemeriksaan atau revisi' }}</p>
                        </div>
                    </div>
                    <span id="reports-overview-waiting-count" class="px-2.5 py-0.5 rounded-full text-xs font-mono-num font-semibold bg-amber-50 text-amber-700 border border-amber-200">0</span>
                </div>
                <ul id="reports-overview-waiting" class="divide-y divide-slate-100 text-xs"></ul>
            </div>
        </div>
    @endif

    <div id="reports-list-view" class="{{ $showOverview ? 'hidden' : '' }} space-y-5">


    <!-- Filter & Search Bar (Instant Client-Side Filtering) -->
    <div data-dept-list-only class="{{ $listOnly }} {{ $deptCard }} p-4 sm:p-5 space-y-3">

        <!-- Row 1: Search + Dropdown Filters (equal height, no awkward wrapping) -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 {{ $showDeptFilter ? 'lg:grid-cols-[minmax(0,1.8fr)_repeat(4,minmax(0,1fr))]' : 'lg:grid-cols-[minmax(0,1.8fr)_repeat(3,minmax(0,1fr))]' }}">
            <div class="relative sm:col-span-2 lg:col-span-1">
                <input id="report-search" type="text"
                    placeholder="{{ $isEn ? 'Search code, title, creator, dept...' : 'Cari kode, judul, pembuat, dept...' }}"
                    class="{{ $fieldCls }} pl-9">
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/>
                </svg>
            </div>

            @if ($showDeptFilter)
                <select id="report-dept-filter" class="{{ $fieldCls }}" title="{{ $isEn ? 'Department' : 'Departemen' }}">
                    <option value="">{{ $isEn ? 'All Accessible Depts' : 'Semua Departemen' }}</option>
                    @foreach ($submenuDepts as $dept)
                        <option value="{{ $dept->code }}">{{ $dept->localizedName($locale) }}</option>
                    @endforeach
                </select>
            @endif

            <select id="report-template-filter" class="{{ $fieldCls }}" title="{{ $isEn ? 'Report category / type' : 'Jenis / kategori laporan' }}">
                <option value="">{{ $isEn ? 'All Report Types' : 'Semua Jenis Laporan' }}</option>
                @foreach ($filterTemplates as $fTpl)
                    @php
                        $fDeptCode = $fTpl->department?->code ?? $departments->firstWhere('id', $fTpl->department_id)?->code ?? '';
                    @endphp
                    <option value="{{ $fTpl->code }}" data-dept="{{ $fDeptCode }}">
                        {{ $fTpl->localizedName($locale) }}
                    </option>
                @endforeach
            </select>

            <select id="report-period-filter" class="{{ $fieldCls }}" title="{{ $isEn ? 'Period type' : 'Jenis periode' }}">
                <option value="">{{ $isEn ? 'All Periods' : 'Semua Periode' }}</option>
                <option value="daily">{{ $isEn ? 'Daily' : 'Harian' }}</option>
                <option value="weekly">{{ $isEn ? 'Weekly' : 'Mingguan' }}</option>
                <option value="monthly">{{ $isEn ? 'Monthly' : 'Bulanan' }}</option>
            </select>

            <input id="report-date-filter" type="date" data-pretty-date title="{{ $isEn ? 'Filter by report date' : 'Filter tanggal laporan' }}"
                class="{{ $fieldCls }} font-mono-num">
        </div>

        <!-- Row 2: Status Pills (left) + Count / Reset / SOP (right) -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pt-3 border-t border-slate-100">
            <div class="flex flex-wrap items-center gap-1.5" id="report-status-pills">
                <span class="text-2xs font-semibold text-slate-400 mr-1">Status:</span>
                @foreach ($isEn
                    ? ['all' => 'All', 'draft' => 'Draft', 'submitted' => 'Awaiting HOD', 'in_review' => 'In review', 'returned' => 'Returned', 'reviewed' => 'Awaiting GM', 'approved' => 'Final']
                    : ['all' => 'Semua', 'draft' => 'Draft', 'submitted' => 'Menunggu HOD', 'in_review' => 'Diperiksa', 'returned' => 'Dikembalikan', 'reviewed' => 'Menunggu GM', 'approved' => 'Final'] as $stKey => $stLabel)
                    <button type="button" data-status="{{ $stKey }}"
                        class="report-status-btn px-3 py-1.5 rounded-xl text-xs font-semibold border transition cursor-pointer {{ $stKey === 'all' ? 'bg-navy text-white border-navy' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100' }}">
                        {{ $stLabel }}
                    </button>
                @endforeach
            </div>

            <div class="flex items-center gap-1.5 shrink-0">
                <span class="text-2xs text-slate-400">{{ $isEn ? 'Showing' : 'Tampil' }}</span>
                <span id="report-filter-count" class="px-2.5 py-1 rounded-lg bg-slate-100 text-navy font-mono-num text-2xs font-semibold">
                    {{ $reports->count() }}/{{ $reports->count() }}
                </span>
                <button type="button" id="report-reset-btn" onclick="resetReportFilters()" class="hidden px-2.5 py-1.5 rounded-xl text-xs font-semibold border border-rose-200 bg-rose-50 text-crimson-dark hover:bg-crimson hover:text-white transition cursor-pointer">
                    Reset
                </button>
                <button type="button" onclick="document.getElementById('reports-workflow-sop').classList.toggle('hidden')"
                    class="px-2.5 py-1.5 rounded-xl text-xs font-semibold border border-slate-200 bg-white text-slate-500 hover:text-navy hover:bg-slate-50 transition cursor-pointer"
                    title="{{ $isEn ? 'View Reporting Workflow SOP' : 'Lihat Alur Workflow' }}">
                    SOP
                </button>
            </div>
        </div>

        <!-- Collapsible Minimalist SOP Reference Table (Hidden by Default for Clean Look) -->
        <div id="reports-workflow-sop" class="hidden pt-3 border-t border-slate-100">
            <div class="overflow-x-auto border border-slate-200/80 rounded-xl">
                <table class="w-full min-w-[640px] text-left border-collapse text-xs">
                    <thead class="bg-slate-50 text-2xs uppercase tracking-wider text-slate-500 border-b border-slate-200">
                        <tr>
                            <th class="py-2 px-3.5">{{ $isEn ? 'Stage' : 'Tahap' }}</th>
                            <th class="py-2 px-3.5">{{ $isEn ? 'Actor' : 'Pelaksana' }}</th>
                            <th class="py-2 px-3.5">{{ $isEn ? 'Activity' : 'Aktivitas' }}</th>
                            <th class="py-2 px-3.5">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-600">
                        <tr><td class="py-2 px-3.5 font-mono-num font-bold text-navy">1</td><td class="py-2 px-3.5 font-medium">Admin / Staff</td><td class="py-2 px-3.5">{{ $isEn ? 'Create or upload report' : 'Membuat atau mengunggah laporan' }}</td><td class="py-2 px-3.5 font-mono-num">Draft</td></tr>
                        <tr><td class="py-2 px-3.5 font-mono-num font-bold text-navy">2</td><td class="py-2 px-3.5 font-medium">Admin / Staff</td><td class="py-2 px-3.5">{{ $isEn ? 'Submit report for review' : 'Mengirim laporan untuk diperiksa' }}</td><td class="py-2 px-3.5 font-mono-num">Submitted</td></tr>
                        <tr><td class="py-2 px-3.5 font-mono-num font-bold text-navy">3</td><td class="py-2 px-3.5 font-medium">HOD</td><td class="py-2 px-3.5">{{ $isEn ? 'Verify completeness & accuracy' : 'Memeriksa kelengkapan & kesesuaian' }}</td><td class="py-2 px-3.5 font-mono-num text-teal font-semibold">Review</td></tr>
                        <tr><td class="py-2 px-3.5 font-mono-num font-bold text-navy">4A</td><td class="py-2 px-3.5 font-medium">HOD</td><td class="py-2 px-3.5">{{ $isEn ? 'Return report for fixes' : 'Mengembalikan laporan untuk perbaikan' }}</td><td class="py-2 px-3.5 font-mono-num text-crimson-dark font-semibold">Returned / Revision</td></tr>
                        <tr><td class="py-2 px-3.5 font-mono-num font-bold text-navy">4B</td><td class="py-2 px-3.5 font-medium">HOD</td><td class="py-2 px-3.5">{{ $isEn ? 'Complete verification' : 'Menyelesaikan pemeriksaan' }}</td><td class="py-2 px-3.5 font-mono-num text-emerald-700 font-semibold">Reviewed</td></tr>
                        <tr><td class="py-2 px-3.5 font-mono-num font-bold text-navy">5</td><td class="py-2 px-3.5 font-medium">Management</td><td class="py-2 px-3.5">{{ $isEn ? 'Monitor results per authority' : 'Memantau laporan sesuai kewenangan' }}</td><td class="py-2 px-3.5 font-mono-num text-navy font-semibold">Available for monitoring</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @if ($multiDept && ($canPomec || ($canWastage ?? false) || ($canReceiving ?? false)))
        {{-- Ringkasan modul departemen (overview); angka diisi workspace.js, detailnya di halaman modul. --}}
        <section id="reports-dept-module" data-dept-overview-only class="hidden {{ $deptCard }} overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span id="dept-module-icon" class="exec-icon" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => 'chart-line-up', 'threeD' => true])</span>
                    <div class="min-w-0">
                        <h3 id="dept-module-title" class="text-base font-heading font-bold text-navy truncate">-</h3>
                        <p id="dept-module-note" class="text-2xs text-slate-500 truncate"></p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    {{-- Periode ringkasan: tahun + bulan, pola sama dengan pemilih bulan di halaman modul. --}}
                    <label class="flex items-center gap-2 text-xs text-slate-500">
                        <span>{{ $isEn ? 'Period' : 'Periode' }}</span>
                        <select id="dept-module-month" class="h-9 px-3 text-xs rounded-xl border border-slate-200 bg-white font-semibold text-navy focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal cursor-pointer"></select>
                    </label>
                    <button type="button" id="dept-module-link" class="inline-flex items-center gap-1 h-9 px-3.5 rounded-xl text-xs font-semibold bg-navy text-white hover:bg-navy-light transition cursor-pointer"></button>
                </div>
            </div>
            <div class="p-4 sm:p-5 space-y-4">
                <dl id="dept-module-stats" class="grid grid-cols-2 lg:grid-cols-4 gap-3"></dl>
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
                    @if ($canPomec)
                        <div data-dept-module="ENG" class="hidden lg:col-span-8 rounded-xl border border-slate-200/80 p-4 min-w-0">
                            <div class="flex flex-wrap items-baseline justify-between gap-2 mb-2">
                                <div class="text-xs font-bold text-navy">{{ $isEn ? 'Daily Utility Cost' : 'Biaya Utilitas Harian' }}</div>
                                <span id="dept-module-chart-note" class="text-2xs font-mono-num text-slate-400"></span>
                            </div>
                            <div class="relative h-72 w-full">
                                <canvas id="dept-pomec-trend-chart" role="img"></canvas>
                            </div>
                        </div>
                    @endif
                    <div id="dept-module-side" class="lg:col-span-4 rounded-xl border border-slate-200/80 p-4 min-w-0">
                        <div id="dept-module-list"></div>
                    </div>
                </div>
            </div>
        </section>
    @endif

    <!-- Reports Analytics & Insights (follows active filters, click charts to filter) -->
    <div class="{{ $deptCard }} overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5 min-w-0">
                <span class="exec-icon" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => 'chart-bar', 'threeD' => true])</span>
                <div class="min-w-0">
                    <h3 class="text-base font-heading font-bold text-navy">
                        {{ $isEn ? 'Report Analytics' : 'Analitik Laporan' }}
                    </h3>
                    <p class="text-xs text-slate-500">
                        <span data-dept-list-only class="{{ $listOnly }}">{{ $isEn ? 'Charts follow the filters above • click a chart segment or bar to filter the table.' : 'Grafik mengikuti filter di atas • klik bagian grafik untuk memfilter tabel.' }}</span>
                        <span data-dept-overview-only class="{{ $overviewOnly }}">{{ $isEn ? 'All reports of this department • click a chart segment or bar to open the matching list.' : 'Semua laporan departemen ini • klik bagian grafik untuk membuka daftar yang sesuai.' }}</span>
                    </p>
                </div>
            </div>
            <button type="button" id="reports-insights-toggle" data-dept-list-only
                class="{{ $listOnly }} px-3 py-1.5 rounded-xl text-xs font-semibold border border-slate-200 bg-white text-slate-600 hover:text-navy hover:bg-slate-50 transition cursor-pointer">
                {{ $collapseInsightsDefault ? ($isEn ? 'Show Charts' : 'Tampilkan Grafik') : ($isEn ? 'Hide Charts' : 'Sembunyikan Grafik') }}
            </button>
        </div>

        <div id="reports-insights-body" class="{{ $collapseInsightsDefault && ! $deptOverview ? 'hidden ' : '' }}p-4 sm:p-5 space-y-4">
            <!-- Insight Mini Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <div data-ri-jump="latest" class="rounded-xl border border-slate-200/80 bg-slate-50/60 p-3.5 space-y-1">
                    <div id="ri-total-label" class="text-2xs font-medium text-slate-500">{{ $isEn ? 'Reports in View' : 'Laporan Terfilter' }}</div>
                    <div class="text-2xl font-heading font-extrabold font-mono-num text-navy" id="ri-total">0</div>
                    <div class="text-2xs font-mono-num text-slate-400" id="ri-total-sub">-</div>
                </div>
                <div data-ri-jump="approved" role="button" tabindex="0" title="{{ $isEn ? 'Show final reports' : 'Tampilkan laporan final' }}" class="rounded-xl border border-emerald-200/70 bg-emerald-50/50 p-3.5 space-y-1 cursor-pointer hover:border-emerald-300 hover:shadow-sm transition">
                    <div class="text-2xs font-medium text-emerald-800">{{ $isEn ? 'Approval Rate' : 'Tingkat Persetujuan' }}</div>
                    <div class="text-2xl font-heading font-extrabold font-mono-num text-emerald-700" id="ri-approval">0%</div>
                    <div class="w-full h-1.5 rounded-full bg-emerald-100 overflow-hidden">
                        <div id="ri-approval-bar" class="h-full bg-emerald-600 rounded-full transition-all" style="width: 0%"></div>
                    </div>
                </div>
                <div data-ri-jump="action" role="button" tabindex="0" title="{{ $isEn ? 'Go to my action queue' : 'Ke antrean tindakan saya' }}" class="rounded-xl border border-amber-200/70 bg-amber-50/50 p-3.5 space-y-1 cursor-pointer hover:border-amber-300 hover:shadow-sm transition">
                    <div class="text-2xs font-medium text-amber-800">{{ $isEn ? 'Needs My Action' : 'Perlu Tindakan Saya' }}</div>
                    <div class="text-2xl font-heading font-extrabold font-mono-num text-amber-700" id="ri-action">0</div>
                    <div class="text-2xs font-mono-num text-amber-700/80" id="ri-action-sub">-</div>
                </div>
                <div class="rounded-xl border border-cyan-200/70 bg-cyan-50/50 p-3.5 space-y-1">
                    <div class="text-2xs font-medium text-teal">{{ $isEn ? 'Avg. HOD Review Time' : 'Rata-rata Waktu Review HOD' }}</div>
                    <div class="text-2xl font-heading font-extrabold font-mono-num text-teal" id="ri-avg-review">-</div>
                    <div class="text-2xs font-mono-num text-slate-500" id="ri-avg-review-sub">{{ $isEn ? 'submitted → reviewed' : 'dikirim → disetujui' }}</div>
                </div>
            </div>

            <!-- Charts Row 1: Status Doughnut + Daily Trend -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div class="rounded-xl border border-slate-200/80 p-4">
                    <div class="text-xs font-bold text-navy mb-2">{{ $isEn ? 'Status Composition' : 'Komposisi Status' }}</div>
                    <div class="relative h-48">
                        <canvas id="reports-chart-status"></canvas>
                        <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                            <div class="text-2xl font-heading font-extrabold font-mono-num text-navy" id="reports-chart-status-center">0</div>
                            <div class="text-2xs uppercase tracking-wider text-slate-400">{{ $isEn ? 'reports' : 'laporan' }}</div>
                        </div>
                    </div>
                    <div id="reports-chart-status-legend" class="mt-3 grid grid-cols-1 gap-1 text-2xs"></div>
                </div>
                <div class="rounded-xl border border-slate-200/80 p-4 lg:col-span-2">
                    <div class="flex items-center justify-between mb-2">
                        <div id="reports-chart-trend-title" class="text-xs font-bold text-navy">{{ $isEn ? 'Report Trend by Period Date (14 days)' : 'Tren Laporan per Tanggal Periode (14 hari)' }}</div>
                        <span class="text-2xs font-mono-num text-slate-400" id="reports-chart-trend-range">-</span>
                    </div>
                    <div class="relative h-64">
                        <canvas id="reports-chart-trend"></canvas>
                    </div>
                </div>
            </div>

            <!-- Charts Row 2: Department Breakdown + Action Queue -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div class="rounded-xl border border-slate-200/80 p-4 lg:col-span-2">
                    <div class="text-xs font-bold text-navy mb-2">{{ $isEn ? 'Status per Department' : 'Status per Departemen' }}</div>
                    <div class="relative h-64">
                        <canvas id="reports-chart-dept"></canvas>
                    </div>
                </div>
                <div class="rounded-xl border border-slate-200/80 p-4 flex flex-col">
                    <div class="flex items-center justify-between mb-2">
                        <div class="text-xs font-bold text-navy">{{ $isEn ? 'My Action Queue' : 'Antrian Tindakan Saya' }}</div>                    </div>
                    <ul id="reports-action-list" class="flex-1 divide-y divide-slate-100 text-xs overflow-y-auto max-h-64"></ul>
                </div>
            </div>
        </div>
    </div>

    @if ($multiDept)
        {{-- Overview departemen: laporan terbaru; daftar lengkap + filter + histori lewat tombol. --}}
        <section id="reports-dept-recent" data-dept-overview-only class="{{ $overviewOnly }} {{ $deptCard }} overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 px-5 py-4 border-b border-slate-100">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="exec-icon" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => 'files', 'threeD' => true])</span>
                    <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Latest Reports' : 'Laporan Terbaru' }}</h3>
                </div>
                <button type="button" data-show-all-reports class="text-xs font-semibold text-teal hover:underline cursor-pointer">{{ $isEn ? 'All reports & history' : 'Semua laporan & histori' }} &rarr;</button>
            </div>
            <ul id="reports-dept-recent-list" class="divide-y divide-slate-100 text-xs"></ul>
        </section>
    @endif

    <!-- Reports Table Card -->
    <div data-dept-list-only class="{{ $listOnly }} {{ $deptCard }} overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5 min-w-0">
                <span class="exec-icon" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => 'files', 'threeD' => true])</span>
                <div class="min-w-0">
                    <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Report List' : 'Daftar Laporan' }}</h3>
                    <p class="text-xs text-slate-500">{{ $isEn ? 'Search and filter above; open a report to review, edit, or export it.' : 'Cari dan filter di atas; buka laporan untuk memeriksa, mengubah, atau mengekspornya.' }}</p>
                </div>
            </div>
            <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-navy font-mono-num text-2xs font-semibold shrink-0">
                {{ $isEn ? 'Total' : 'Total' }} {{ $headerReports->count() }}
            </span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[960px] text-left border-collapse" id="reports-table">
                <thead>
                    <tr class="border-b border-slate-100 bg-slate-50/70 text-2xs font-semibold uppercase tracking-wider text-slate-500 whitespace-nowrap">
                        <th class="py-3.5 px-5 cursor-pointer select-none hover:text-navy transition" data-sort-key="title">{{ $isEn ? 'Report & Code' : 'Laporan & Kode' }}</th>
                        <th class="py-3.5 px-5 cursor-pointer select-none hover:text-navy transition" data-sort-key="department">{{ $isEn ? 'Department & Template' : 'Departemen & Template' }}</th>
                        <th class="py-3.5 px-5 cursor-pointer select-none hover:text-navy transition" data-sort-key="period_date">{{ $isEn ? 'Period & Time (WITA)' : 'Periode & Waktu (WITA)' }}</th>
                        <th class="py-3.5 px-5 cursor-pointer select-none hover:text-navy transition" data-sort-key="creator">{{ $isEn ? 'Author' : 'Penyusun' }}</th>
                        <th class="py-3.5 px-5 cursor-pointer select-none hover:text-navy transition" data-sort-key="status">Status</th>
                        <th class="py-3.5 px-5 text-right">{{ $isEn ? 'Actions' : 'Aksi' }}</th>
                    </tr>
                </thead>
                <tbody id="reports-tbody" class="divide-y divide-slate-100 text-sm">
                    @foreach ($reports as $rpt)
                        @php
                            $deptName = $rpt->department?->localizedName($locale) ?? '-';
                            $tplName = $rpt->template?->localizedName($locale) ?? '-';
                            $rowCount = is_array($rpt->rows_data) ? count($rpt->rows_data) : 0;
                            $rptTs = ($rpt->reviewed_at ?? $rpt->submitted_at ?? $rpt->updated_at)?->copy()->timezone('Asia/Makassar');
                            [$badgeCls, $badgeLabel] = $statusBadgeMap[$rpt->status] ?? ['bg-slate-100 text-slate-600 border-slate-200', strtoupper($rpt->status)];
                            $canReview = $rpt->isReviewableBy($user);
                            $canEdit = $rpt->isEditableBy($user);
                        @endphp
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="py-4 px-5 align-middle min-w-[240px]">
                                <div class="font-semibold text-navy leading-snug">{{ $rpt->title }}</div>
                                <div class="text-xs font-mono-num text-slate-500 mt-0.5">{{ $rpt->report_code }} &bull; {{ $rowCount }} {{ $isEn ? 'rows' : 'baris' }}</div>
                            </td>
                            <td class="py-4 px-5 align-middle min-w-[200px]">
                                <div class="text-xs font-semibold text-slate-700">{{ $deptName }}</div>
                                <div class="text-2xs text-slate-500 mt-0.5">{{ $tplName }}</div>
                            </td>
                            <td class="py-4 px-5 align-middle whitespace-nowrap text-xs font-mono-num text-slate-600">
                                <div>{{ $rpt->period_date->copy()->timezone('Asia/Makassar')->format('d M Y') }} <span class="text-2xs uppercase text-slate-400">({{ $rpt->period_type }})</span></div>
                                <div class="text-2xs text-slate-400 mt-0.5">{{ $rptTs ? $rptTs->format('d M Y, H:i').' WITA' : '-' }}</div>
                            </td>
                            <td class="py-4 px-5 align-middle whitespace-nowrap text-xs text-slate-600">{{ $rpt->creator?->name ?? '-' }}</td>
                            <td class="py-4 px-5 align-middle whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $badgeCls }}">
                                    {{ $badgeLabel }}
                                </span>
                                @if ($rpt->status === 'approved')
                                    <div class="text-2xs text-emerald-700 font-medium mt-0.5">{{ $isEn ? 'Stored as final report' : 'Tersimpan sebagai laporan final' }}</div>
                                @endif
                            </td>
                            <td class="py-4 px-5 align-middle text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <button type="button" onclick="openReportDetail({{ $rpt->id }})" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-navy hover:text-white text-navy transition cursor-pointer">
                                        {{ $canReview ? ($isEn ? 'Review' : 'Periksa') : ($isEn ? 'View' : 'Detail') }}
                                    </button>
                                    @if ($canEdit)
                                        <button type="button" onclick="openReportEditor({{ $rpt->id }})" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-teal/10 text-teal hover:bg-teal hover:text-white transition cursor-pointer">
                                            {{ $isEn ? 'Edit' : 'Ubah' }}
                                        </button>
                                    @endif
                                    @if ($canEdit && $rpt->status === 'draft')
                                        <button type="button" onclick="openDeleteDraftModal({{ $rpt->id }}, '{{ e($rpt->report_code) }}')" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-rose-50 text-crimson-dark hover:bg-crimson hover:text-white transition cursor-pointer">
                                            {{ $isEn ? 'Del' : 'Hapus' }}
                                        </button>
                                    @endif
                                    <a href="/reports/{{ $rpt->id }}/export/excel" class="inline-block px-2.5 py-1.5 rounded-lg text-xs font-semibold border border-slate-200 text-slate-600 hover:bg-slate-50">XLSX</a>
                                    <a href="/reports/{{ $rpt->id }}/export/pdf" class="inline-block px-2.5 py-1.5 rounded-lg text-xs font-semibold border border-slate-200 text-crimson-dark hover:bg-rose-50">PDF</a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <!-- Two-State Empty Screen -->
        <div id="reports-empty-onboarding" class="{{ $reports->isEmpty() ? '' : 'hidden' }} py-12 px-6 text-center space-y-3">
            <div class="flex justify-center">
                <span class="exec-icon" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => 'files', 'threeD' => true])</span>
            </div>
            <div class="text-base font-heading font-bold text-navy">
                {{ $isEn ? 'No Departmental Reports Yet' : 'Belum Ada Laporan Departemen' }}
            </div>
            <p class="text-sm text-slate-500 max-w-md mx-auto">
                {{ $isEn ? 'Reports will appear here once available.' : 'Laporan akan tampil di sini setelah tersedia.' }}
            </p>
            @if ($user->canCreateReports())
                <button type="button" onclick="openReportEditor()" class="px-4 py-2 rounded-xl bg-navy text-white text-xs font-semibold hover:bg-navy-light transition cursor-pointer">
                    + {{ $isEn ? 'Create First Report' : 'Buat Laporan Pertama' }}
                </button>
            @endif
        </div>

        <div id="reports-empty-filter" class="hidden py-10 px-6 text-center space-y-2">
            <div class="text-sm font-semibold text-navy">
                {{ $isEn ? 'No reports match your current filter' : 'Tidak ada laporan yang sesuai filter pencarian' }}
            </div>
            <button type="button" onclick="resetReportFilters()" class="text-xs font-semibold text-teal hover:underline cursor-pointer">
                {{ $isEn ? 'Reset Filters' : 'Reset Filter' }}
            </button>
        </div>
        <div id="reports-pagination"></div>
    </div>

    <!-- Consolidated Report Workflow History Table (WITA) -->
    <div id="reports-history-card" data-dept-list-only class="{{ $listOnly }} {{ $deptCard }} overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5 min-w-0">
                <span class="exec-icon" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => 'clipboard-text', 'threeD' => true])</span>
                <div class="min-w-0">
                    <h3 class="text-base font-heading font-bold text-navy">
                        {{ $isEn ? 'Report Workflow & Revision History' : 'Histori Alur, Revisi & Verifikasi Laporan' }}
                    </h3>
                    <p class="text-xs text-slate-500">
                        {{ $isEn ? 'Complete chronological audit trail of drafts, submissions, returns, and HOD approvals (Makassar WITA).' : 'Catatan kronologis pembuatan, pengiriman, pengembalian revisi, dan persetujuan laporan (Waktu Makassar • WITA).' }}
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <select id="history-action-filter" class="px-3 py-1.5 text-xs rounded-xl border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-teal/30 focus:border-teal">
                    <option value="">{{ $isEn ? 'All Actions' : 'Semua Aktivitas' }}</option>
                    <option value="created">Created / Draft</option>
                    <option value="submitted">Submitted</option>
                    <option value="in_review">Review</option>
                    <option value="returned">Returned / Revision</option>
                    <option value="reviewed">{{ $isEn ? 'Approved by HOD' : 'Disetujui HOD' }}</option>
                    <option value="approved">{{ $isEn ? 'Approved by GM (final)' : 'Disetujui GM (final)' }}</option>
                    <option value="returned_by_gm">{{ $isEn ? 'Rejected by GM' : 'Ditolak GM' }}</option>
                    <option value="updated">Updated</option>
                </select>
                <span class="font-mono-num text-xs font-semibold px-2.5 py-1 rounded-lg bg-slate-100 text-navy" id="report-history-count">
                    {{ ($reportHistories ?? collect())->count() }} {{ $isEn ? 'events' : 'aktivitas' }}
                </span>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table id="reports-history-table" class="w-full min-w-[860px] text-left border-collapse text-xs">
                <thead class="bg-slate-50/90 border-b border-slate-100 text-2xs font-semibold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="py-3.5 px-5 cursor-pointer select-none hover:text-navy transition" data-sort-key="created_at">{{ $isEn ? 'Timestamp (WITA)' : 'Waktu (WITA)' }}</th>
                        <th class="py-3.5 px-5 cursor-pointer select-none hover:text-navy transition" data-sort-key="report">{{ $isEn ? 'Report & Dept' : 'Laporan & Dept.' }}</th>
                        <th class="py-3.5 px-5 cursor-pointer select-none hover:text-navy transition" data-sort-key="action">{{ $isEn ? 'Transition' : 'Aksi & Status' }}</th>
                        <th class="py-3.5 px-5 cursor-pointer select-none hover:text-navy transition" data-sort-key="user">{{ $isEn ? 'Actor' : 'Pelaku' }}</th>
                        <th class="py-3.5 px-5">{{ $isEn ? 'Notes' : 'Catatan' }}</th>
                    </tr>
                </thead>
                <tbody id="report-histories-tbody" class="divide-y divide-slate-100">
                    @forelse ($reportHistories ?? [] as $hist)
                        @php
                            $actionCls = match($hist->action) {
                                'approved' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                'reviewed' => 'bg-cyan-50 text-teal border-cyan-200',
                                'returned', 'returned_by_gm' => 'bg-rose-50 text-crimson-dark border-rose-200',
                                'submitted' => 'bg-amber-50 text-amber-800 border-amber-200',
                                default => 'bg-slate-100 text-slate-700 border-slate-200',
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="py-3.5 px-5 font-mono-num text-slate-600 whitespace-nowrap">
                                {{ $hist->created_at?->copy()->timezone('Asia/Makassar')->format('d M Y, H:i:s').' WITA' }}
                            </td>
                            <td class="py-3.5 px-5 min-w-[220px]">
                                @if ($hist->report)
                                    <button type="button" onclick="openReportDetail({{ $hist->report->id }})" class="font-mono-num font-bold text-navy hover:text-teal cursor-pointer">
                                        {{ $hist->report->report_code }}
                                    </button>
                                    <span class="ml-1.5 px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-mono-num text-2xs font-semibold">{{ $hist->report->department?->code }}</span>
                                    <div class="text-slate-600 truncate max-w-[260px] mt-0.5">{{ $hist->report->title }}</div>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-5 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-full text-2xs font-semibold border {{ $actionCls }}">{{ strtoupper($hist->action) }}</span>
                                <span class="font-mono-num text-2xs text-slate-500 ml-1.5">
                                    {{ $hist->from_status ? strtoupper($hist->from_status).' → ' : '' }}{{ strtoupper($hist->to_status) }}
                                </span>
                            </td>
                            <td class="py-3.5 px-5 text-slate-700 font-medium whitespace-nowrap">{{ $hist->user?->name ?? 'System' }}</td>
                            <td class="py-3.5 px-5 text-slate-600 min-w-[200px]">{{ $hist->note ?: '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-8 text-center text-slate-400">{{ $isEn ? 'No workflow history recorded yet.' : 'Belum ada riwayat aktivitas laporan.' }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div id="report-histories-pagination"></div>
    </div>
    </div>{{-- /reports-list-view --}}
</div>
