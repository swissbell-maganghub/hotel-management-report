{{-- [DATA-HUB] PMS Report. Tanpa $pmsType: dashboard semua laporan (angka terbaru + kalender kelengkapan).
     Dengan $pmsType: halaman khusus satu laporan, berisi kalendernya lalu tab Data, Unggah, Riwayat, dan Persetujuan.
     Info per laporan dari config/powerpro.php. Departemen pemilik laporan belum ditentukan, jadi tidak ditampilkan. --}}
@php
    $isEn = ($locale ?? 'id') === 'en';

    $ppCard = 'bg-white dark:bg-[#161F2E] border border-slate-200/80 dark:border-white/10 rounded-2xl shadow-[0_1px_3px_rgba(15,23,42,0.04)]';
    $ppField = 'px-3 py-2 text-xs rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#0F172A] text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal';
    $rowBtn = 'inline-block px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-white/10 text-2xs font-semibold text-navy dark:text-slate-200 hover:border-crimson hover:text-crimson-dark cursor-pointer';

    $caps = $powerProCapabilities ?? [];
    $uploadableValues = array_column($caps['uploadable_types'] ?? [], 'value');
    $hubCanUpload = ($caps['can_upload'] ?? false) === true;
    $hubCanReview = ($caps['can_review'] ?? false) === true;
    $hubCanManage = config('powerpro.department_access') && ($caps['can_manage_access'] ?? false) === true;

    // Kelompok mengikuti urutan kategori di config/powerpro.php.
    $categoryOrder = array_flip(array_keys(config('powerpro.categories', [])));
    $libraryGroups = collect($dataLibrary ?? [])->groupBy('category')->sortBy(fn ($items, $key) => $categoryOrder[$key] ?? 99);
    $libraryReports = $libraryGroups->flatten(1)
        ->when($pmsType, fn ($reports) => $reports->where('report_type', $pmsType->value))
        ->values();
    $uploadReports = $libraryReports->whereIn('report_type', $uploadableValues)->values();
    $needUploadCount = collect($dataLibrary ?? [])->where('needs_upload', true)->count();

    $canUploadType = $pmsType && $hubCanUpload && in_array($pmsType->value, $uploadableValues, true);
    $waitingHere = (int) ($dataHubWaitingByType[$pmsType?->value] ?? 0);
    $requestedView = request()->query('view');
    if ($pmsType) {
        $allowedViews = array_keys(array_filter(['data' => true, 'upload' => $canUploadType, 'history' => true, 'approval' => $hubCanReview]));
        $defaultSubtab = match (true) {
            in_array($requestedView, $allowedViews, true) => $requestedView,
            request()->route('upload') !== null || request()->has('page') => 'data',
            $waitingHere > 0 => 'approval',
            $pmsReport !== null => 'data',
            $canUploadType => 'upload',
            default => 'history',
        };
    } else {
        $defaultSubtab = $requestedView === 'access' && $hubCanManage ? 'access' : 'dashboard';
    }
    $viewedDay = $pmsReport ? $pmsReport['upload']->report_date?->toDateString() : null;
    $requestedDate = (string) request()->query('date', '');
    $uploadTargetDay = $defaultSubtab === 'upload' && preg_match('/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $requestedDate)
        ? $requestedDate
        : null;
    $highlightedDay = $uploadTargetDay ?? ($defaultSubtab === 'data' ? $viewedDay : null);
    $pageUrl = fn (array $query) => route('workspace.index', ['tab' => 'data_hub'] + $query);

    $tab = 'pp-subtab-btn inline-flex items-center gap-1.5 px-1 py-3 border-b-2 border-transparent text-xs font-semibold whitespace-nowrap text-slate-500 hover:text-navy dark:hover:text-white cursor-pointer aria-pressed:border-crimson aria-pressed:text-navy dark:aria-pressed:text-white';
    $tabs = array_filter([
        'data' => 'Data',
        'upload' => $canUploadType ? ($isEn ? 'Upload' : 'Unggah') : null,
        'history' => $isEn ? 'Upload History' : 'Riwayat Unggah',
        'approval' => $hubCanReview ? ($isEn ? 'Waiting Approval' : 'Menunggu Persetujuan') : null,
    ]);
@endphp

<div id="data-hub-root" @if ($pmsType || $defaultSubtab === 'access') data-powerpro-module @endif data-report-type="{{ $pmsType?->value ?? 'ALL' }}" class="space-y-4"
    data-locale="{{ $locale ?? 'id' }}"
    data-can-upload="{{ $hubCanUpload ? '1' : '0' }}"
    data-can-review="{{ $hubCanReview ? '1' : '0' }}"
    data-default-subtab="{{ $defaultSubtab }}"
    data-viewed-day="{{ $viewedDay ?? '' }}"
    data-upload-day="{{ $uploadTargetDay ?? '' }}">

    {{-- Satu baris per laporan dengan kalender bulan terpilih. Di halaman laporan, baris ini jadi kepala halamannya. --}}
    @php
        $monthRows = collect($dataCompleteness['rows'] ?? [])->keyBy('report_type');
        // [tanda pengganti angka tanggal, keterangan, warna]
        $cellStyles = [
            'published' => [null, $isEn ? 'Uploaded' : 'Sudah diunggah', 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300'],
            'waiting' => ['…', $isEn ? 'Waiting approval' : 'Menunggu persetujuan', 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300'],
            'revision' => ['!', $isEn ? 'Needs revision' : 'Perlu revisi', 'bg-rose-200 text-crimson-dark dark:bg-rose-500/30 dark:text-rose-200'],
            'missing' => [null, $isEn ? 'Not uploaded' : 'Belum diunggah', 'border border-dashed border-rose-400 text-crimson-dark dark:border-rose-400/50 dark:text-rose-300'],
            'upcoming' => [null, $isEn ? 'Not due yet' : 'Belum jatuh tempo', 'bg-slate-50 text-slate-400 dark:bg-white/5 dark:text-slate-500'],
        ];
        $monthLink = 'px-2.5 py-1 rounded-lg border border-slate-200 dark:border-white/10 text-sm font-bold text-navy dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-white/5';
    @endphp
    @if ($defaultSubtab !== 'access')
        <section class="{{ $ppCard }}">
            <div class="px-4 py-3 flex flex-wrap items-center gap-3 border-b border-slate-100 dark:border-white/10">
                @if ($dataCompleteness ?? null)
                    @php
                        // Pemilih bulan: yang bisa dipilih hanya bulan yang ada filenya, bulan ini (untuk mengunggah), dan yang sedang dibuka.
                        $shownTypes = $libraryReports->pluck('report_type')->flip()->all();
                        $dataMonths = collect($dataCompleteness['months'])->filter(fn (array $files): bool => array_intersect_key($files, $shownTypes) !== [])->keys();
                        $thisMonth = now('Asia/Makassar')->format('Y-m');
                        $pickerYears = $dataMonths->concat([$thisMonth, $dataCompleteness['month']])->map(fn (string $value): string => substr($value, 0, 4))->unique()->sortDesc();
                        $monthUrl = fn (string $value): string => $pageUrl(array_filter(['report' => $pmsType?->value]) + ['month' => $value]);
                        $monthCell = 'flex flex-col items-center gap-0.5 rounded-lg py-1.5 text-xs font-semibold';
                    @endphp
                    <div class="flex items-center gap-1">
                        <a href="{{ $monthUrl($dataCompleteness['previous']) }}" class="{{ $monthLink }}" aria-label="{{ $isEn ? 'Previous month' : 'Bulan sebelumnya' }}">&lsaquo;</a>
                        <h3 class="text-sm font-heading font-bold text-navy dark:text-white">
                            <button type="button" popovertarget="pp-month-picker" title="{{ $isEn ? 'Choose month' : 'Pilih bulan' }}" style="anchor-name: --pp-month"
                                class="inline-flex min-w-44 items-center justify-center gap-2 rounded-lg border border-slate-200 dark:border-white/10 px-3 py-1.5 hover:bg-slate-50 dark:hover:bg-white/5 cursor-pointer">
                                <svg class="w-4 h-4 text-crimson" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3M4 11h16M6 5h12a2 2 0 012 2v12a2 2 0 01-2 2H6a2 2 0 01-2-2V7a2 2 0 012-2z"/></svg>
                                {{ $dataCompleteness['month_label'] }}
                                <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                        </h3>
                        <a href="{{ $monthUrl($dataCompleteness['next']) }}" class="{{ $monthLink }}" aria-label="{{ $isEn ? 'Next month' : 'Bulan berikutnya' }}">&rsaquo;</a>

                        <div id="pp-month-picker" popover class="month-picker rounded-2xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#161F2E] p-0 shadow-xl">
                            <div class="w-72 max-h-96 overflow-y-auto p-3 space-y-3">
                                @foreach ($pickerYears as $year)
                                    <div>
                                        <p class="mb-1.5 text-2xs font-bold font-mono-num text-slate-500 dark:text-slate-400">{{ $year }}</p>
                                        <div class="grid grid-cols-4 gap-1">
                                            @foreach (range(1, 12) as $number)
                                                @php
                                                    $value = sprintf('%d-%02d', $year, $number);
                                                    $name = \Illuminate\Support\Carbon::create((int) $year, $number)->locale($locale ?? 'id')->translatedFormat('M');
                                                    $hasData = $dataMonths->contains($value);
                                                    $selected = $value === $dataCompleteness['month'];
                                                @endphp
                                                @if ($hasData || $selected || $value === $thisMonth)
                                                    <a href="{{ $monthUrl($value) }}" data-month="{{ $value }}" data-has-data="{{ $hasData ? '1' : '0' }}" @if ($selected) aria-current="date" @endif
                                                        class="{{ $monthCell }} {{ $selected ? 'exec-brand-btn' : 'text-navy dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/10' }}">
                                                        {{ $name }}
                                                        <span class="h-1.5 w-1.5 rounded-full {{ $hasData ? ($selected ? 'bg-white' : 'bg-emerald-500') : '' }}" aria-hidden="true"></span>
                                                    </a>
                                                @else
                                                    <span class="{{ $monthCell }} text-slate-300 dark:text-slate-600" aria-disabled="true">{{ $name }}<span class="h-1.5 w-1.5"></span></span>
                                                @endif
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                                <p class="flex items-center gap-1.5 text-2xs text-slate-500 dark:text-slate-400">
                                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-500" aria-hidden="true"></span>{{ $isEn ? 'has files' : 'ada file' }}
                                </p>
                                <div class="flex gap-2 pt-2 border-t border-slate-100 dark:border-white/10">
                                    @if ($dataMonths->isNotEmpty())
                                        <a href="{{ $monthUrl($dataMonths->max()) }}" class="{{ $rowBtn }} flex-1 text-center">{{ $isEn ? 'Latest data' : 'Data terbaru' }}</a>
                                    @endif
                                    <a href="{{ $monthUrl($thisMonth) }}" class="{{ $rowBtn }} flex-1 text-center">{{ $isEn ? 'This month' : 'Bulan ini' }}</a>
                                </div>
                            </div>
                        </div>
                    </div>
                    @php
                        $isPeriodLocked = ($periodLock ?? null) !== null;
                        $canTogglePeriodLock = $user->isItAdmin() || $user->isGm();
                    @endphp
                    @if ($isPeriodLocked)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border border-rose-200 dark:border-rose-400/30 bg-rose-50 dark:bg-rose-500/15 text-2xs font-bold text-crimson-dark dark:text-rose-300"
                            title="{{ $periodLock->locker?->name ? ($isEn ? 'Locked by ' : 'Dikunci oleh ').$periodLock->locker->name : '' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                            {{ $isEn ? 'Closed / Locked' : 'Tutup Buku (Terkunci)' }}
                        </span>
                    @endif
                    @if ($canTogglePeriodLock)
                        @php
                            $lockedAtWita = $periodLock?->locked_at
                                ? $periodLock->locked_at->copy()->timezone('Asia/Makassar')->locale($locale ?? 'id')->translatedFormat('d M Y, H:i').' WITA'
                                : '';
                        @endphp
                        <button type="button"
                            data-pp-period-lock="{{ $dataCompleteness['month'] }}"
                            data-pp-period-label="{{ $dataCompleteness['month_label'] }}"
                            data-pp-locked="{{ $isPeriodLocked ? '1' : '0' }}"
                            data-pp-locked-by="{{ $periodLock?->locker?->name ?? '' }}"
                            data-pp-locked-at="{{ $lockedAtWita }}"
                            data-pp-lock-note="{{ $periodLock?->note ?? '' }}"
                            data-pp-lock-url="{{ route('data-hub.period-locks.lock') }}"
                            data-pp-unlock-url="{{ route('data-hub.period-locks.unlock', ['month' => $dataCompleteness['month']]) }}"
                            class="h-8 px-2.5 rounded-lg border text-2xs font-semibold cursor-pointer transition inline-flex items-center gap-1.5 {{ $isPeriodLocked ? 'border-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-100 dark:border-amber-400/30 dark:bg-amber-500/15 dark:text-amber-300' : 'border-slate-200 dark:border-white/10 text-slate-600 dark:text-slate-300 hover:border-navy dark:hover:border-white/30' }}">
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                @if ($isPeriodLocked)
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"/>
                                @else
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                                @endif
                            </svg>
                            <span>{{ $isPeriodLocked ? ($isEn ? 'Unlock Period' : 'Buka Kunci') : ($isEn ? 'Lock Period' : 'Kunci Periode') }}</span>
                        </button>
                    @endif
                @endif
                @unless ($pmsType)
                    <div class="relative flex-1 min-w-44 max-w-xs">
                        <svg class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        <input type="search" data-pp-exp-search placeholder="{{ $isEn ? 'Search reports...' : 'Cari laporan...' }}"
                            class="w-full h-8 pl-8 pr-3 text-xs rounded-lg border border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-[#0F172A] text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-crimson/20 focus:border-crimson">
                    </div>

                    <div class="inline-flex rounded-lg border border-slate-200 dark:border-white/10 p-0.5 bg-slate-50 dark:bg-[#0F172A] text-2xs font-semibold">
                        @foreach (['all' => $isEn ? 'All' : 'Semua', 'daily' => $isEn ? 'Daily' : 'Harian', 'monthly' => $isEn ? 'Monthly' : 'Bulanan'] as $fKey => $fLabel)
                            <button type="button" data-pp-exp-freq="{{ $fKey }}" aria-pressed="{{ $fKey === 'all' ? 'true' : 'false' }}"
                                class="px-2.5 py-1 rounded-md cursor-pointer transition text-slate-600 dark:text-slate-300 aria-pressed:bg-navy aria-pressed:text-white">{{ $fLabel }}</button>
                        @endforeach
                    </div>

                    <button type="button" data-pp-exp-incomplete aria-pressed="false"
                        class="h-8 px-2.5 rounded-lg border border-slate-200 dark:border-white/10 text-2xs font-semibold text-slate-600 dark:text-slate-300 hover:border-crimson/50 cursor-pointer transition aria-pressed:border-crimson aria-pressed:bg-crimson/10 aria-pressed:text-crimson-dark dark:aria-pressed:text-rose-300">
                        {{ $needUploadCount }} {{ $isEn ? 'reports incomplete' : 'laporan belum lengkap' }}
                    </button>

                    <div class="ml-auto inline-flex rounded-lg border border-slate-200 dark:border-white/10 p-0.5 bg-slate-50 dark:bg-[#0F172A] text-2xs font-semibold" role="group" aria-label="View mode">
                        <button type="button" data-pp-exp-view="table" aria-pressed="true"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md cursor-pointer transition text-slate-600 dark:text-slate-300 aria-pressed:bg-white dark:aria-pressed:bg-[#1E293B] aria-pressed:text-navy dark:aria-pressed:text-white aria-pressed:shadow-2xs">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                            {{ $isEn ? 'List' : 'Daftar' }}
                        </button>
                        <button type="button" data-pp-exp-view="calendar" aria-pressed="false"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md cursor-pointer transition text-slate-600 dark:text-slate-300 aria-pressed:bg-white dark:aria-pressed:bg-[#1E293B] aria-pressed:text-navy dark:aria-pressed:text-white aria-pressed:shadow-2xs">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3M4 11h16M6 5h12a2 2 0 012 2v12a2 2 0 01-2 2H6a2 2 0 01-2-2V7a2 2 0 012-2z"/></svg>
                            {{ $isEn ? 'Calendar' : 'Kalender' }}
                        </button>
                    </div>
                @endunless
            </div>

            @unless ($pmsType)
                {{-- Tab Kategori Horizontal ala Power Pro Modules --}}
                <div class="px-4 py-2 flex items-center gap-1.5 overflow-x-auto border-b border-slate-100 dark:border-white/10 bg-slate-50/50 dark:bg-white/[0.02]">
                    <button type="button" data-pp-exp-cat="all" aria-pressed="true"
                        class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold cursor-pointer transition text-slate-600 dark:text-slate-300 hover:bg-white dark:hover:bg-white/10 aria-pressed:bg-navy aria-pressed:text-white">
                        {{ $isEn ? 'All' : 'Semua' }}
                        <span class="font-mono-num text-2xs opacity-75">{{ $libraryReports->count() }}</span>
                    </button>
                    @foreach ($libraryGroups as $catKey => $catItems)
                        <button type="button" data-pp-exp-cat="{{ $catKey }}" aria-pressed="false"
                            class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold cursor-pointer transition text-slate-600 dark:text-slate-300 hover:bg-white dark:hover:bg-white/10 aria-pressed:bg-navy aria-pressed:text-white">
                            {{ $catItems->first()['category_label'] ?? ucfirst($catKey) }}
                            <span class="font-mono-num text-2xs opacity-75">{{ $catItems->count() }}</span>
                        </button>
                    @endforeach
                </div>

                {{-- MODE 1: Daftar Ringkas ala Power Pro (default, tahan hingga 50+ laporan) --}}
                <div data-pp-exp-panel="table" class="overflow-x-auto">
                    <table class="w-full border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50/80 dark:bg-[#1B2638] border-b border-slate-200/80 dark:border-white/10 text-2xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                <th class="py-2.5 px-4 text-left">{{ $isEn ? 'Report' : 'Laporan' }}</th>
                                <th class="py-2.5 px-3 text-left">{{ $isEn ? 'Type' : 'Tipe' }}</th>
                                <th class="py-2.5 px-3 text-left">{{ $isEn ? 'Latest' : 'Terakhir' }}</th>
                                <th class="py-2.5 px-3 text-right">{{ $isEn ? 'Key Figure' : 'Angka Utama' }}</th>
                                <th class="py-2.5 px-3 text-left">{{ $isEn ? 'Completeness' : 'Kelengkapan' }}</th>
                                <th class="py-2.5 px-4 text-right">{{ $isEn ? 'Action' : 'Aksi' }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                            @foreach ($libraryReports as $report)
                                @php
                                    $monthRow = $monthRows[$report['report_type']] ?? ['period_state' => 'missing', 'period_label' => null, 'cells' => []];
                                    $canUploadReport = $hubCanUpload && in_array($report['report_type'], $uploadableValues, true);
                                    $latest = $pmsLatest[$report['report_type']] ?? null;
                                    $waitingRow = (int) ($dataHubWaitingByType[$report['report_type']] ?? 0);
                                    $highlights = $latest ? $latest->report_type->highlights($latest->parsed_summary ?? [], $locale ?? 'id') : [];
                                    $primaryHighlight = $highlights[0] ?? null;
                                    $openUrl = $pageUrl(['report' => $report['report_type']] + array_filter(['month' => $pickedMonth ?? null]));
                                    $uploadUrl = $pageUrl(['report' => $report['report_type'], 'view' => 'upload']);
                                    $pctDone = (! $report['periodic'] && $report['due_days'] > 0)
                                        ? min(100, (int) round($report['published_days'] / $report['due_days'] * 100))
                                        : ($monthRow['period_state'] === 'published' ? 100 : 0);
                                @endphp
                                <tr data-library-row="{{ $report['report_type'] }}"
                                    data-exp-item
                                    data-exp-cat="{{ $report['category'] }}"
                                    data-exp-freq="{{ $report['periodic'] ? 'monthly' : 'daily' }}"
                                    data-exp-missing="{{ $report['needs_upload'] ? '1' : '0' }}"
                                    data-exp-name="{{ mb_strtolower($report['label'].' '.$report['category_label'].' '.$report['report_type']) }}"
                                    class="hover:bg-slate-50/80 dark:hover:bg-white/[0.03] transition-colors">
                                    <td class="py-3 px-4">
                                        <a href="{{ $openUrl }}" class="flex items-center gap-3 group min-w-0">
                                            <span class="w-8 h-8 rounded-lg shrink-0 flex items-center justify-center bg-slate-100 dark:bg-white/10" aria-hidden="true">
                                                <span class="w-5 h-5 flex items-center justify-center">@include('workspace.partials.nav-icon', ['key' => $report['icon'], 'threeD' => true])</span>
                                            </span>
                                            <span class="min-w-0">
                                                <span class="block font-bold text-navy dark:text-white group-hover:text-crimson-dark dark:group-hover:text-rose-300 truncate">{{ $report['label'] }}</span>
                                                <span class="block text-2xs text-slate-400 truncate">{{ $report['category_label'] }}</span>
                                            </span>
                                        </a>
                                    </td>
                                    <td class="py-3 px-3 whitespace-nowrap">
                                        <span class="inline-flex px-2 py-0.5 rounded-md text-2xs font-semibold {{ $report['periodic'] ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300' : 'bg-teal/10 text-teal dark:bg-teal/15 dark:text-teal-300' }}">
                                            {{ $report['periodic'] ? ($isEn ? 'Monthly' : 'Bulanan') : ($isEn ? 'Daily' : 'Harian') }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-3 whitespace-nowrap font-mono-num text-slate-600 dark:text-slate-300">
                                        {{ $report['last_label'] ?? '–' }}
                                    </td>
                                    <td class="py-3 px-3 text-right whitespace-nowrap">
                                        @if ($primaryHighlight)
                                            <span class="block font-mono-num font-extrabold text-navy dark:text-white">{{ $primaryHighlight['value'] }}</span>
                                            <span class="block text-2xs text-slate-400">{{ $primaryHighlight['label'] }}</span>
                                        @else
                                            <span class="text-slate-300 dark:text-slate-600">–</span>
                                        @endif
                                    </td>
                                    <td class="py-3 px-3 whitespace-nowrap">
                                        @if ($report['periodic'])
                                            @php [, $pStateLabel, $pStateCls] = $cellStyles[$monthRow['period_state']]; @endphp
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-2xs font-semibold {{ $pStateCls }}">
                                                {{ $pStateLabel }}
                                            </span>
                                        @else
                                            <div class="flex items-center gap-2 min-w-28">
                                                <div class="h-1.5 w-16 rounded-full bg-slate-100 dark:bg-white/10 overflow-hidden" aria-hidden="true">
                                                    <div class="h-full rounded-full {{ $pctDone === 100 ? 'bg-emerald-500' : 'bg-crimson' }}" style="width: {{ $pctDone }}%"></div>
                                                </div>
                                                <span class="font-mono-num text-2xs font-semibold {{ $report['missing_count'] > 0 ? 'text-crimson-dark dark:text-rose-300' : 'text-emerald-700 dark:text-emerald-300' }}">
                                                    {{ $report['published_days'] }}/{{ $report['due_days'] }}
                                                </span>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4 text-right whitespace-nowrap">
                                        <div class="inline-flex items-center justify-end gap-1.5">
                                            @if ($waitingRow > 0)
                                                <a href="{{ $pageUrl(['report' => $report['report_type'], 'view' => 'approval']) }}" class="px-2 py-1 rounded-lg bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300 text-2xs font-semibold">{{ $waitingRow }} {{ $isEn ? 'pending' : 'menunggu' }}</a>
                                            @endif
                                            <a href="{{ $openUrl }}" class="{{ $rowBtn }}">{{ $isEn ? 'Open' : 'Buka' }}</a>
                                            @if ($canUploadReport && $report['needs_upload'])
                                                <a href="{{ $uploadUrl }}" class="inline-block px-2.5 py-1.5 rounded-lg exec-brand-btn text-2xs font-bold hover:brightness-105">{{ $isEn ? 'Upload' : 'Unggah' }}</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p data-pp-exp-empty class="hidden py-10 text-center text-xs text-slate-400">
                        {{ $isEn ? 'No reports match your filter.' : 'Tidak ada laporan yang cocok dengan filter.' }}
                    </p>
                </div>
            @endunless

            {{-- MODE 2: Matriks Kalender (default saat buka 1 laporan; toggle di halaman semua laporan) --}}
            <div @unless ($pmsType) data-pp-exp-panel="calendar" class="hidden" @endunless>
            <ul class="divide-y divide-slate-100 dark:divide-white/5">
                @forelse ($libraryReports as $report)
                    @php
                        $monthRow = $monthRows[$report['report_type']] ?? ['period_state' => 'missing', 'period_label' => null, 'cells' => []];
                        $canUploadReport = $hubCanUpload && in_array($report['report_type'], $uploadableValues, true);
                        $latest = $pmsType ? null : ($pmsLatest[$report['report_type']] ?? null);
                        $waitingRow = $pmsType ? 0 : (int) ($dataHubWaitingByType[$report['report_type']] ?? 0);
                    @endphp
                    <li @if ($pmsType) data-library-row="{{ $report['report_type'] }}" @endif
                        data-exp-item
                        data-exp-cat="{{ $report['category'] }}"
                        data-exp-freq="{{ $report['periodic'] ? 'monthly' : 'daily' }}"
                        data-exp-missing="{{ $report['needs_upload'] ? '1' : '0' }}"
                        data-exp-name="{{ mb_strtolower($report['label'].' '.$report['category_label'].' '.$report['report_type']) }}"
                        class="px-4 py-3.5 space-y-2.5">
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="exec-icon" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $report['icon'], 'threeD' => true])</span>
                            <div class="mr-auto min-w-0">
                                <h4 class="text-sm font-bold text-navy dark:text-white">{{ $report['label'] }}</h4>
                                <p class="text-2xs text-slate-500 dark:text-slate-400">{{ $report['periodic'] ? ($isEn ? 'Monthly' : 'Bulanan') : ($isEn ? 'Daily' : 'Harian') }} · {{ $report['last_label'] ? ($isEn ? 'latest data ' : 'data terakhir ').$report['last_label'] : ($isEn ? 'no data yet' : 'belum ada data') }}</p>
                            </div>

                            @if (! $report['periodic'] && $report['due_days'] > 0)
                                <p class="text-right text-2xs">
                                    <span class="block text-xs font-mono-num font-bold text-navy dark:text-white">{{ $report['published_days'] }} {{ $isEn ? 'of' : 'dari' }} {{ $report['due_days'] }} {{ $isEn ? 'days' : 'hari' }}</span>
                                    @if ($report['missing_count'] > 0)
                                        <span class="font-semibold text-crimson-dark dark:text-rose-300">{{ $report['missing_count'] }} {{ $isEn ? 'days missing' : 'hari belum diunggah' }}</span>
                                    @elseif ($report['published_days'] === $report['due_days'])
                                        <span class="font-semibold text-emerald-700 dark:text-emerald-300">{{ $isEn ? 'Complete' : 'Lengkap' }}</span>
                                    @endif
                                </p>
                            @endif

                            @unless ($pmsType)
                                @if ($waitingRow > 0)
                                    <a href="{{ $pageUrl(['report' => $report['report_type'], 'view' => 'approval']) }}" class="inline-block px-2.5 py-1.5 rounded-lg bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300 text-2xs font-semibold hover:ring-2 hover:ring-current">{{ $waitingRow }} {{ $isEn ? 'waiting approval' : 'menunggu persetujuan' }}</a>
                                @endif
                                <a href="{{ $pageUrl(['report' => $report['report_type']] + array_filter(['month' => $pickedMonth ?? null])) }}" class="{{ $rowBtn }}">{{ $isEn ? 'Open' : 'Buka' }}</a>
                                @if ($canUploadReport && $report['needs_upload'])
                                    <a href="{{ $pageUrl(['report' => $report['report_type'], 'view' => 'upload']) }}" class="inline-block px-3 py-1.5 rounded-lg exec-brand-btn text-2xs font-bold hover:brightness-105">{{ $isEn ? 'Upload' : 'Unggah' }}</a>
                                @endif
                            @endunless
                        </div>

                        @if ($report['periodic'])
                            @php
                                [, $stateLabel, $stateCls] = $cellStyles[$monthRow['period_state']];
                                $periodTag = $monthRow['period_state'] === 'published' ? 'a' : 'div';
                            @endphp
                            <{{ $periodTag }} @if ($periodTag === 'a') href="{{ route('pms-report.latest', ['reportType' => $report['report_type'], 'month' => $dataCompleteness['month']]) }}" @endif
                                class="flex h-6 max-w-[54rem] items-center justify-center rounded-md px-3 text-2xs font-semibold {{ $stateCls }} {{ $periodTag === 'a' ? 'hover:ring-2 hover:ring-current' : '' }}">
                                {{ $stateLabel }}{{ $monthRow['period_label'] ? ' · '.$monthRow['period_label'] : '' }}
                            </{{ $periodTag }}>
                        @else
                            <div class="flex flex-wrap gap-1">
                                @foreach ($monthRow['cells'] as $day => $state)
                                    @php
                                        [$mark, $stateLabel, $stateCls] = $cellStyles[$state];
                                        $tag = match (true) {
                                            $state === 'published' => 'a',
                                            $state === 'missing' && $canUploadReport => $pmsType ? 'button' : 'a',
                                            default => 'span',
                                        };
                                    @endphp
                                    <{{ $tag }} data-cell="{{ $day }}" data-state="{{ $state }}" title="{{ $day }}: {{ $stateLabel }}" aria-label="{{ $day }}: {{ $stateLabel }}"
                                        @if ($day === $highlightedDay) aria-current="date" @endif
                                        @if ($state === 'published') href="{{ route('pms-report.latest', ['reportType' => $report['report_type'], 'date' => $day]) }}" @endif
                                        @if ($state === 'missing' && $tag === 'a') href="{{ $pageUrl(['report' => $report['report_type'], 'view' => 'upload', 'date' => $day]) }}" @endif
                                        @if ($tag === 'button') type="button" data-pp-open-upload="{{ $report['report_type'] }}" @endif
                                        class="inline-flex h-6 w-6 items-center justify-center rounded-md font-mono-num text-2xs font-semibold {{ $stateCls }} {{ $tag === 'span' ? '' : 'cursor-pointer hover:ring-2 hover:ring-current' }} {{ $day === $highlightedDay ? 'ring-2 ring-navy dark:ring-white' : '' }}">{{ $mark ?? (int) substr($day, 8) }}</{{ $tag }}>
                                @endforeach
                            </div>
                        @endif
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-xs text-slate-400">
                        {{ $isEn ? 'No reports configured for your access.' : 'Belum ada laporan yang tersedia untuk akses Anda.' }}
                    </li>
                @endforelse
            </ul>
            <ul class="flex flex-wrap items-center gap-x-4 gap-y-1.5 border-t border-slate-100 dark:border-white/10 px-4 py-3 text-2xs text-slate-600 dark:text-slate-300">
                @foreach ($cellStyles as $state => [$mark, $stateLabel, $stateCls])
                    <li class="flex items-center gap-1.5">
                        <span class="inline-flex h-4 w-4 items-center justify-center rounded font-bold {{ $stateCls }}" aria-hidden="true">{{ $mark }}</span>
                        {{ $stateLabel }}
                        @if ($state === 'published')
                            <span class="text-slate-400">({{ $isEn ? 'click to view' : 'klik untuk melihat' }})</span>
                        @elseif ($state === 'missing' && $hubCanUpload)
                            <span class="text-slate-400">({{ $isEn ? 'click to upload' : 'klik untuk mengunggah' }})</span>
                        @endif
                    </li>
                @endforeach
            </ul>
            </div>

            @unless ($pmsType)
                <script>
                    (() => {
                        const root = document.getElementById('data-hub-root');
                        if (!root) return;
                        const state = { q: '', cat: 'all', freq: 'all', incomplete: false, view: 'table' };
                        try {
                            const saved = localStorage.getItem('sbwm_pms_explorer_view');
                            if (saved === 'table' || saved === 'calendar') state.view = saved;
                        } catch (_) {}

                        const apply = () => {
                            const needle = state.q.trim().toLowerCase();
                            let visibleRows = 0;
                            root.querySelectorAll('[data-exp-item]').forEach((el) => {
                                const ok = (state.cat === 'all' || el.dataset.expCat === state.cat)
                                    && (state.freq === 'all' || el.dataset.expFreq === state.freq)
                                    && (!state.incomplete || el.dataset.expMissing === '1')
                                    && (needle === '' || (el.dataset.expName || '').includes(needle));
                                el.classList.toggle('hidden', !ok);
                                if (ok && el.tagName === 'TR') visibleRows++;
                            });
                            const empty = root.querySelector('[data-pp-exp-empty]');
                            if (empty) empty.classList.toggle('hidden', visibleRows > 0);
                            root.querySelectorAll('[data-pp-exp-panel]').forEach((p) => p.classList.toggle('hidden', p.dataset.ppExpPanel !== state.view));
                            root.querySelectorAll('[data-pp-exp-view]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.ppExpView === state.view ? 'true' : 'false'));
                            root.querySelectorAll('[data-pp-exp-cat]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.ppExpCat === state.cat ? 'true' : 'false'));
                            root.querySelectorAll('[data-pp-exp-freq]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.ppExpFreq === state.freq ? 'true' : 'false'));
                            const incBtn = root.querySelector('[data-pp-exp-incomplete]');
                            if (incBtn) incBtn.setAttribute('aria-pressed', state.incomplete ? 'true' : 'false');
                        };

                        root.querySelector('[data-pp-exp-search]')?.addEventListener('input', (e) => { state.q = e.target.value; apply(); });
                        root.querySelectorAll('[data-pp-exp-cat]').forEach((b) => b.addEventListener('click', () => { state.cat = b.dataset.ppExpCat; apply(); }));
                        root.querySelectorAll('[data-pp-exp-freq]').forEach((b) => b.addEventListener('click', () => { state.freq = b.dataset.ppExpFreq; apply(); }));
                        root.querySelector('[data-pp-exp-incomplete]')?.addEventListener('click', () => { state.incomplete = !state.incomplete; apply(); });
                        root.querySelectorAll('[data-pp-exp-view]').forEach((b) => b.addEventListener('click', () => {
                            state.view = b.dataset.ppExpView;
                            try { localStorage.setItem('sbwm_pms_explorer_view', state.view); } catch (_) {}
                            apply();
                        }));
                        apply();
                    })();
                </script>
            @endunless
        </section>
    @endif

    @if ($pmsType)
        <nav aria-label="{{ $pmsType->label($locale ?? 'id') }}" class="{{ $ppCard }} flex flex-wrap gap-x-5 px-4 sm:px-5">
            @foreach ($tabs as $tabKey => $tabLabel)
                <button type="button" data-pp-subtab="{{ $tabKey }}" aria-pressed="{{ $defaultSubtab === $tabKey ? 'true' : 'false' }}" class="{{ $tab }}">
                    {{ $tabLabel }}
                    @if ($tabKey === 'approval')
                        <span data-pp-role="approval-pill" class="font-mono-num px-1.5 py-0.5 rounded-full text-2xs bg-amber-500 text-white leading-none {{ $waitingHere > 0 ? '' : 'hidden' }}">{{ $waitingHere }}</span>
                    @endif
                </button>
            @endforeach
        </nav>

        {{-- DATA: isi laporan terbit (atau versi yang dibuka dari riwayat). --}}
        <div data-pp-panel="data" class="pp-subtab-panel {{ $defaultSubtab === 'data' ? '' : 'hidden' }}">
            @if ($pmsReport)
                @include('pms-report.report', $pmsReport + ['embedded' => true, 'page' => null])
            @else
                <div class="{{ $ppCard }} px-4 py-12 text-center space-y-3">
                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $isEn ? 'No published data for this report yet.' : 'Belum ada data terbit untuk laporan ini.' }}</p>
                    @if ($canUploadType)
                        <button type="button" data-pp-tab="upload"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg exec-brand-btn text-xs font-bold hover:brightness-105 cursor-pointer">
                            {{ $isEn ? 'Upload Report' : 'Unggah Laporan' }}
                        </button>
                    @endif
                </div>
            @endif
        </div>
    @endif

    {{-- UNGGAH: alur 2 langkah terstruktur (Pilih File -> Periksa & Terbitkan) --}}
    @if ($canUploadType)
        <div data-pp-panel="upload" class="pp-subtab-panel {{ $defaultSubtab === 'upload' ? '' : 'hidden' }}">
            <input type="radio" name="pp-report-type" class="sr-only" tabindex="-1" aria-hidden="true" value="{{ $pmsType->value }}" data-pp-report-type data-label="{{ $pmsType->label($locale ?? 'id') }}" checked>
            <div class="{{ $ppCard }} overflow-hidden min-w-0">
                {{-- Header & Stepper 2 Langkah --}}
                <div class="px-4 sm:px-5 py-4 border-b border-slate-100 dark:border-white/10 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    @foreach ($uploadReports->where('report_type', $pmsType->value) as $report)
                        <div data-pp-report-head="{{ $report['report_type'] }}" class="min-w-0">
                            <h3 class="text-sm font-heading font-extrabold text-navy dark:text-white">{{ $report['label'] }}</h3>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                {{ $report['description'] }} · {{ $report['periodic'] ? ($isEn ? '1 file per month' : '1 file per bulan') : ($isEn ? '1 file per date (multi-file supported)' : '1 file per tanggal (bisa banyak sekaligus)') }}
                            </p>
                        </div>
                    @endforeach

                    <ol class="flex items-center gap-2 text-2xs font-semibold shrink-0" aria-label="{{ $isEn ? 'Upload steps' : 'Langkah unggah' }}">
                        <li data-pp-step="1" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-navy text-white transition">
                            <span data-pp-step-num class="w-4 h-4 rounded-full bg-white/20 inline-flex items-center justify-center font-mono-num text-[10px]">1</span>
                            <span>{{ $isEn ? 'Select File' : 'Pilih File' }}</span>
                        </li>
                        <span class="w-4 h-px bg-slate-200 dark:bg-white/15" aria-hidden="true"></span>
                        <li data-pp-step="2" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100 dark:bg-white/5 text-slate-400 transition">
                            <span data-pp-step-num class="w-4 h-4 rounded-full bg-slate-200/80 dark:bg-white/10 inline-flex items-center justify-center font-mono-num text-[10px]">2</span>
                            <span>{{ $isEn ? 'Verify & Publish' : 'Periksa & Terbitkan' }}</span>
                        </li>
                    </ol>
                </div>

                <div class="p-4 sm:p-5 space-y-4">
                    @if ($isPeriodLocked ?? false)
                        <div class="rounded-xl border border-rose-200 dark:border-rose-400/30 bg-rose-50/80 dark:bg-rose-500/10 px-4 py-3 text-xs text-crimson-dark dark:text-rose-200 flex items-start gap-2.5">
                            <svg class="w-4 h-4 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                            <div>
                                <span class="font-bold">{{ $isEn ? 'Period Locked:' : 'Periode Terkunci (Tutup Buku):' }}</span>
                                {{ $isEn
                                    ? ($dataCompleteness['month_label'] ?? '').' is currently closed. Files dated in this month will be rejected until unlocked by GM / IT Admin.'
                                    : 'Bulan '.($dataCompleteness['month_label'] ?? '').' sedang dikunci. File dengan tanggal di bulan ini akan ditolak sampai dibuka oleh GM / IT Admin.' }}
                            </div>
                        </div>
                    @endif

                    @if (request()->boolean('replace') && auth()->user()->isItAdmin())
                        <div class="rounded-xl border border-amber-200 dark:border-amber-400/30 bg-amber-50/80 dark:bg-amber-500/10 px-4 py-3 text-xs text-amber-900 dark:text-amber-200">
                            <span class="font-bold">{{ $isEn ? 'Replace Published Document (IT Admin)' : 'Mode Ganti Dokumen Terbit (Khusus IT Admin)' }}:</span>
                            {{ $isEn
                                ? 'Upload the replacement Excel file for the same date/period. The previous published version will be archived automatically (Superseded) and logged in Audit Trail.'
                                : 'Unggah file Excel pengganti untuk tanggal/periode yang sama. Versi terbit sebelumnya otomatis diarsipkan (Superseded) dan dicatat di Audit Trail.' }}
                        </div>
                    @endif

                    @php
                        $acceptAttr = collect($pmsType->allowedExtensions())->map(fn (string $ext) => '.'.ltrim($ext, '.'))->implode(',');
                        $extHint = collect($pmsType->allowedExtensions())->map(fn (string $ext) => '.'.strtoupper($ext))->implode(' / ');
                    @endphp
                    <input type="file" data-pp-role="file-input" class="hidden" multiple accept="{{ $acceptAttr }}">

                    {{-- Dropzone Utama (otomatis mengecil saat file sudah masuk pratinjau) --}}
                    <div data-pp-role="dropzone" tabindex="0" role="button"
                        class="rounded-xl border-2 border-dashed border-slate-300 dark:border-white/20 bg-slate-50/70 dark:bg-white/[0.02] hover:border-crimson hover:bg-crimson/[0.03] transition px-4 py-8 text-center cursor-pointer">
                        <span data-pp-role="drop-icon" class="mx-auto mb-3 flex w-11 h-11 items-center justify-center rounded-full bg-crimson/10 text-crimson-dark dark:text-rose-300" aria-hidden="true">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                        </span>
                        <p data-pp-role="drop-copy" class="text-sm text-slate-700 dark:text-slate-200">
                            {{ $isEn ? 'Drop' : 'Seret file' }} <span data-pp-role="drop-label" class="font-bold text-navy dark:text-white">{{ $pmsType->label($locale ?? 'id') }}</span> {{ $isEn ? 'here, or' : 'ke sini, atau' }}
                            <span class="inline-flex items-center px-2.5 py-0.5 ml-1 rounded-lg bg-navy/10 dark:bg-white/10 font-bold text-navy dark:text-white text-xs">{{ $isEn ? 'Browse files' : 'Pilih file' }}</span>
                        </p>
                        <p data-pp-role="drop-hint" class="mt-2 text-2xs text-slate-400">
                            {{ $isEn ? 'Format:' : 'Format:' }} <span class="font-mono-num font-semibold text-slate-500 dark:text-slate-300">{{ $extHint }}</span> · {{ $isEn ? 'Direct export from Power Pro PMS' : 'Ekspor langsung dari Power Pro PMS' }}
                        </p>
                    </div>

                    <div data-pp-role="preview-loading" class="hidden flex items-center justify-center gap-2.5 py-6 text-xs font-semibold text-teal">
                        <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                        </svg>
                        <span>{{ $isEn ? 'Reading & validating Power Pro files...' : 'Membaca & memvalidasi file Power Pro...' }}</span>
                    </div>

                    {{-- Langkah 2: Pratinjau, Validasi, & Aksi Terbitkan --}}
                    <div data-pp-role="preview-area" class="hidden space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p data-pp-role="preview-meta" class="text-xs font-semibold text-navy dark:text-slate-200"></p>
                            <button type="button" data-pp-role="add-more-files" class="text-xs font-semibold text-teal hover:underline cursor-pointer">
                                + {{ $isEn ? 'Choose different files' : 'Pilih file lain' }}
                            </button>
                        </div>

                        <div data-pp-role="preview-list" class="space-y-3"></div>

                        <div data-pp-role="commit-bar" class="hidden flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-4 border-t border-slate-100 dark:border-white/10">
                            <p class="text-2xs text-slate-500 dark:text-slate-400">
                                {{ $isEn ? 'Existing reports on the same date/period are automatically archived as previous versions.' : 'Laporan pada tanggal/periode yang sama otomatis diarsipkan sebagai versi sebelumnya.' }}
                            </p>
                            <div class="flex items-center justify-end gap-2 shrink-0">
                                <button type="button" data-pp-role="clear-preview"
                                    class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 hover:bg-slate-50 dark:hover:bg-white/10 text-xs font-semibold text-slate-600 dark:text-slate-300 transition cursor-pointer">
                                    {{ $isEn ? 'Cancel' : 'Batal' }}
                                </button>
                                <button type="button" data-pp-role="commit-publish"
                                    class="px-5 py-2 rounded-xl exec-brand-btn text-xs font-bold hover:brightness-105 transition cursor-pointer disabled:opacity-50">
                                    {{ $isEn ? 'Publish Data' : 'Terbitkan Data' }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- WAITING APPROVAL --}}
    @if ($pmsType && $hubCanReview)
        <div data-pp-panel="approval" class="pp-subtab-panel space-y-4 {{ $defaultSubtab === 'approval' ? '' : 'hidden' }}">
            <div class="{{ $ppCard }} p-4 sm:p-5 space-y-4">
                <div>
                    <h3 class="text-sm font-heading font-bold text-navy dark:text-white">{{ $isEn ? 'Uploads Waiting for Your Approval' : 'Unggahan Menunggu Persetujuan Anda' }}</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        {{ $isEn
                            ? 'Approving publishes the data to the Executive Dashboard and marks any older published version for the same date/period as Superseded.'
                            : 'Menyetujui akan menerbitkan data ke Executive Dashboard. Versi lama pada tanggal/periode yang sama otomatis berstatus Digantikan.' }}
                    </p>
                </div>
                <div data-pp-role="approval-list" class="space-y-3"></div>
            </div>
        </div>
    @endif

    {{-- IMPORT HISTORY --}}
    @if ($pmsType)
    <div data-pp-panel="history" class="pp-subtab-panel space-y-4 {{ $defaultSubtab === 'history' ? '' : 'hidden' }}">
        <div class="{{ $ppCard }} p-4 sm:p-5 space-y-4">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                <h3 class="text-sm font-heading font-bold text-navy dark:text-white">{{ $isEn ? 'Upload History' : 'Riwayat Unggah' }}</h3>
                <div class="flex flex-wrap items-center gap-2">
                    {{-- Riwayat mengikuti laporan halaman ini. --}}
                    <input type="hidden" data-pp-role="filter-type" value="{{ $pmsType->value }}">
                    <select data-pp-role="filter-status" class="{{ $ppField }}" aria-label="{{ $isEn ? 'Filter status' : 'Filter status' }}">
                        <option value="">{{ $isEn ? 'All Statuses' : 'Semua Status' }}</option>
                        @foreach (\App\Enums\ReportUploadStatus::cases() as $statusOption)
                            <option value="{{ $statusOption->value }}">{{ $statusOption->label($locale ?? 'id') }}</option>
                        @endforeach
                    </select>
                    <input type="search" data-pp-role="filter-search" class="{{ $ppField }} w-48"
                        placeholder="{{ $isEn ? 'Search date / filename...' : 'Cari tanggal / nama file...' }}">
                </div>
            </div>

            <div data-pp-role="bulk-bar" class="hidden flex flex-col sm:flex-row sm:items-center justify-between gap-2 rounded-xl border border-rose-200 dark:border-rose-400/25 bg-rose-50/70 dark:bg-rose-500/10 px-3.5 py-2.5">
                <p class="text-xs text-rose-800 dark:text-rose-200">
                    <span data-pp-role="bulk-count" class="font-mono-num font-bold">0</span>
                    {{ $isEn ? 'upload(s) selected.' : 'unggahan dipilih.' }}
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
                                    aria-label="{{ $isEn ? 'Select all deletable uploads' : 'Pilih semua unggahan yang bisa dihapus' }}">
                            </th>
                            <th class="py-2.5 px-3 font-semibold">{{ $isEn ? 'Report & data date' : 'Laporan & tanggal data' }}</th>
                            <th class="py-2.5 px-3 font-semibold">{{ $isEn ? 'Uploaded file' : 'File yang diunggah' }}</th>
                            <th class="py-2.5 px-3 font-semibold">{{ $isEn ? 'Main figure' : 'Angka utama' }}</th>
                            <th class="py-2.5 px-3 font-semibold">Status</th>
                            <th class="py-2.5 px-3 font-semibold text-right">{{ $isEn ? 'Actions' : 'Aksi' }}</th>
                        </tr>
                    </thead>
                    <tbody data-pp-role="history-tbody" class="divide-y divide-slate-100 dark:divide-white/10"></tbody>
                </table>
            </div>
            <div data-pp-role="history-pager" class="flex flex-wrap items-center justify-between gap-2 text-2xs"></div>
        </div>
    </div>
    @endif

    {{-- IMPORT ACCESS --}}
    @if ($hubCanManage && $defaultSubtab === 'access')
        <div data-pp-panel="access" class="pp-subtab-panel space-y-4">
            <div class="{{ $ppCard }} p-4 sm:p-5 space-y-4">
                <div>
                    <h3 class="text-sm font-heading font-bold text-navy dark:text-white">{{ $isEn ? 'Upload Access' : 'Hak Unggah' }}</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        {{ $isEn
                            ? 'Choose who uploads each report and whether the HOD must approve it before it is published.'
                            : 'Atur siapa yang mengunggah tiap laporan dan apakah HOD harus menyetujui sebelum data terbit.' }}
                    </p>
                </div>
                <div class="overflow-x-auto rounded-xl border border-slate-200/80 dark:border-white/10">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50/90 dark:bg-white/5 border-b border-slate-200/80 dark:border-white/10 text-2xs uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                <th class="py-2.5 px-3 font-semibold">{{ $isEn ? 'Report' : 'Laporan' }}</th>
                                <th class="py-2.5 px-3 font-semibold">{{ $isEn ? 'Uploader' : 'Pengunggah' }}</th>
                                <th class="py-2.5 px-3 font-semibold">{{ $isEn ? 'Approval' : 'Persetujuan' }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-white/10">
                            @forelse ($importAccess ?? [] as $accessRow)
                                <tr data-import-access-row="{{ $accessRow['report_type'] }}">
                                    <td class="py-3 px-3">
                                        <div class="font-semibold text-navy dark:text-white">{{ $accessRow['report_label'] }}</div>
                                        <div class="text-2xs text-slate-500 dark:text-slate-400">{{ $accessRow['department_name'] }}</div>
                                    </td>
                                    <td class="py-3 px-3">
                                        <select data-import-access-field="importer" class="{{ $ppField }}" aria-label="{{ $isEn ? 'Uploader' : 'Pengunggah' }} {{ $accessRow['report_label'] }}">
                                            <option value="it_admin" @selected($accessRow['importer'] === 'it_admin')>{{ $isEn ? 'IT Admin only' : 'IT Admin saja' }}</option>
                                            <option value="department" @selected($accessRow['importer'] === 'department')>{{ $isEn ? $accessRow['department_name'].' staff' : 'Staf '.$accessRow['department_name'] }}</option>
                                        </select>
                                    </td>
                                    <td class="py-3 px-3">
                                        <select data-import-access-field="requires_approval" class="{{ $ppField }}" aria-label="{{ $isEn ? 'Approval' : 'Persetujuan' }} {{ $accessRow['report_label'] }}">
                                            <option value="0" @selected(! $accessRow['requires_approval'])>{{ $isEn ? 'Publish immediately' : 'Langsung terbit' }}</option>
                                            <option value="1" @selected($accessRow['requires_approval'])>{{ $isEn ? 'HOD '.$accessRow['department_name'].' approval' : 'Perlu persetujuan HOD '.$accessRow['department_name'] }}</option>
                                        </select>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="py-8 text-center text-xs text-slate-400">
                                        {{ $isEn ? 'No report types available.' : 'Belum ada jenis laporan tersedia.' }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <p class="text-2xs text-slate-500 dark:text-slate-400">
                    {{ $isEn
                        ? 'IT Admin can always upload every report, and IT Admin uploads are always published immediately. Changes are saved instantly and logged in the Audit Trail.'
                        : 'IT Admin selalu bisa mengunggah semua laporan, dan unggahan oleh IT Admin selalu langsung terbit. Perubahan tersimpan otomatis dan tercatat di Audit Trail.' }}
                </p>
            </div>
        </div>
    @endif

    @if (($user->isItAdmin() || $user->isGm()) && ($dataCompleteness ?? null))
        {{-- Modal Konfirmasi Kunci / Buka Kunci Periode (Tutup Buku) --}}
        <div id="modal-period-lock" class="hidden fixed inset-0 z-50 bg-slate-900/55 backdrop-blur-xs items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="period-lock-modal-title">
            <div class="bg-white dark:bg-[#161F2E] border border-slate-200 dark:border-white/10 rounded-2xl max-w-md w-full shadow-2xl overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 dark:border-white/10 flex items-start justify-between gap-3">
                    <div class="flex items-start gap-3 min-w-0">
                        <span id="period-lock-icon-wrap" class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 bg-rose-50 text-crimson-dark dark:bg-rose-500/15 dark:text-rose-300">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path id="period-lock-icon-path" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                            </svg>
                        </span>
                        <div class="min-w-0">
                            <h3 id="period-lock-modal-title" class="text-sm font-heading font-extrabold text-navy dark:text-white leading-snug">
                                {{ $isEn ? 'Lock Period (Close Books)' : 'Kunci Periode (Tutup Buku)' }}
                            </h3>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                {{ $isEn ? 'Period:' : 'Periode:' }}
                                <span id="period-lock-period-label" class="font-semibold text-navy dark:text-slate-200">{{ $dataCompleteness['month_label'] }}</span>
                                <span id="period-lock-period-code" class="font-mono-num text-2xs text-slate-400">({{ $dataCompleteness['month'] }})</span>
                            </p>
                        </div>
                    </div>
                    <button type="button" onclick="closeModal('modal-period-lock')" class="p-1.5 rounded-lg text-slate-400 hover:text-navy dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 transition cursor-pointer" aria-label="{{ $isEn ? 'Close' : 'Tutup' }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="p-5 space-y-4 text-xs">
                    {{-- Penjelasan saat mengunci periode --}}
                    <div id="period-lock-mode-lock" class="space-y-3">
                        <div class="rounded-xl border border-slate-200/80 dark:border-white/10 bg-slate-50/80 dark:bg-white/[0.03] p-3.5 space-y-2 text-slate-600 dark:text-slate-300">
                            <p class="font-semibold text-navy dark:text-white">
                                {{ $isEn ? 'What happens when this period is locked:' : 'Dampak saat periode ini dikunci:' }}
                            </p>
                            <ul class="space-y-1.5 list-disc pl-4 leading-relaxed">
                                <li>{{ $isEn ? 'No new uploads, replacements, or deletions of PMS reports are allowed for this month.' : 'Tidak ada unggah baru, penimpaan, atau penghapusan laporan PMS di bulan ini.' }}</li>
                                <li>{{ $isEn ? 'Published reports remain readable, printable, and exportable (Excel/PDF).' : 'Laporan yang sudah terbit tetap dapat dibaca, dicetak, dan diunduh (Excel/PDF).' }}</li>
                                <li>{{ $isEn ? 'Logged in the Audit Trail. Only GM or IT Admin can unlock it again.' : 'Tercatat di Audit Trail. Hanya GM atau IT Admin yang dapat membuka kunci kembali.' }}</li>
                            </ul>
                        </div>

                        <div class="space-y-1.5">
                            <label for="period-lock-note" class="block text-xs font-semibold text-navy dark:text-slate-200">
                                {{ $isEn ? 'Closing Note (optional)' : 'Catatan Tutup Buku (opsional)' }}
                            </label>
                            <input type="text" id="period-lock-note" maxlength="255"
                                placeholder="{{ $isEn ? 'e.g. Monthly closing after Finance reconciliation' : 'Contoh: Tutup buku bulanan setelah rekonsiliasi Finance' }}"
                                class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#0F172A] text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-crimson/25 focus:border-crimson">
                        </div>
                    </div>

                    {{-- Penjelasan saat membuka kunci periode --}}
                    <div id="period-lock-mode-unlock" class="hidden space-y-3">
                        <div id="period-lock-meta-box" class="rounded-xl border border-slate-200/80 dark:border-white/10 bg-slate-50/80 dark:bg-white/[0.03] p-3.5 space-y-1.5 text-slate-600 dark:text-slate-300">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-500">{{ $isEn ? 'Locked by' : 'Dikunci oleh' }}</span>
                                <span id="period-lock-meta-by" class="font-semibold text-navy dark:text-white">-</span>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-500">{{ $isEn ? 'Locked at' : 'Waktu kunci' }}</span>
                                <span id="period-lock-meta-at" class="font-mono-num text-navy dark:text-slate-200">-</span>
                            </div>
                            <div id="period-lock-meta-note-row" class="hidden pt-1.5 border-t border-slate-200/70 dark:border-white/10">
                                <span class="block text-2xs text-slate-500">{{ $isEn ? 'Closing note' : 'Catatan tutup buku' }}</span>
                                <p id="period-lock-meta-note" class="mt-0.5 text-navy dark:text-slate-200 font-medium"></p>
                            </div>
                        </div>

                        <div class="rounded-xl border border-amber-200 dark:border-amber-400/30 bg-amber-50/80 dark:bg-amber-500/10 p-3.5 text-amber-900 dark:text-amber-200 leading-relaxed">
                            {{ $isEn
                                ? 'Unlocking this period will allow uploading, replacing, and deleting PMS reports for this month again. This action will be logged in the Audit Trail.'
                                : 'Membuka kunci periode ini akan mengizinkan kembali unggah, penimpaan, dan penghapusan laporan PMS untuk bulan ini. Aksi ini tercatat di Audit Trail.' }}
                        </div>
                    </div>

                    <p id="period-lock-error" class="hidden text-xs font-semibold text-crimson-dark dark:text-rose-300"></p>
                </div>

                <div class="px-5 py-3.5 bg-slate-50/80 dark:bg-white/[0.02] border-t border-slate-100 dark:border-white/10 flex items-center justify-end gap-2">
                    <button type="button" onclick="closeModal('modal-period-lock')"
                        class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 hover:bg-slate-50 dark:hover:bg-white/10 text-xs font-semibold text-slate-700 dark:text-slate-200 transition cursor-pointer">
                        {{ $isEn ? 'Cancel' : 'Batal' }}
                    </button>
                    <button type="button" id="period-lock-submit"
                        class="px-4 py-2 rounded-xl bg-crimson hover:bg-crimson-dark text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50">
                        {{ $isEn ? 'Lock Period' : 'Kunci Periode' }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
