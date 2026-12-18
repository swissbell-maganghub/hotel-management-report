@php
    $isEn = ($locale ?? 'id') === 'en';
    $witaNow = now()->timezone('Asia/Makassar');
    $today = \Illuminate\Support\Carbon::parse($witaNow->toDateString());
    $dateLocale = $isEn ? 'en' : 'id';
    $monthName = $witaNow->copy()->locale($dateLocale)->translatedFormat('F');
    $hour = (int) $witaNow->format('G');
    $greeting = $isEn
        ? ($hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening'))
        : ($hour < 11 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat siang' : ($hour < 18 ? 'Selamat sore' : 'Selamat malam')));

    // Antrean persetujuan GM: sudah disetujui HOD, belum final.
    $canApprove = $user->canApproveAsGm();
    $canPin = $user->canManageExecutiveFigures();
    $gmQueue = $reports->where('status', 'reviewed')->sortBy('reviewed_at')->values();

    $matrix = $departmentMatrix ?? collect();
    $missing = $matrix->reject(fn ($row) => $row['reported_this_month']);

    $num = fn ($value, int $decimals = 0) => number_format((float) $value, $decimals, $isEn ? '.' : ',', $isEn ? ',' : '.');
    $shortDate = fn ($date) => \Illuminate\Support\Carbon::parse($date)->locale($dateLocale)->translatedFormat('d M');

    $teal = '#1E6B7B';
    $orange = '#EF4E31';
    $slate = '#94A3B8';
    $red = '#9F1239';

    // Riwayat 6 bulan per departemen untuk Matriks Kepatuhan.
    $months = collect(range(5, 0))->map(fn (int $back) => $witaNow->copy()->startOfMonth()->subMonths($back)->locale($dateLocale));
    $byDeptMonth = $reports->groupBy(fn ($report) => $report->department_id.'|'.$report->period_date?->format('Y-m'));
    $states = [
        'approved' => [$teal, 'Final'],
        'waiting' => [$orange, $isEn ? 'Awaiting approval' : 'Menunggu persetujuan'],
        'draft' => [$slate, 'Draft'],
        'returned' => [$red, $isEn ? 'Returned' : 'Dikembalikan'],
    ];
    $stateOf = function ($items) {
        $statuses = $items->pluck('status')->map(fn ($status) => in_array($status, ['submitted', 'in_review', 'reviewed'], true) ? 'waiting' : $status);

        return collect(['returned', 'draft', 'waiting', 'approved'])->first(fn ($state) => $statuses->contains($state));
    };

    // Tren 30 hari: Wastage F&B + Penerimaan Barang (utamakan PMS Receiving, fallback ke legacy bila aktif).
    $pmsRecPoints = collect($gmSnapshot['pms_receiving_trend'] ?? []);
    $legacyRecPoints = collect($receivingDocumentsPayload ?? [])->groupBy('doc_date')->map(fn ($day) => $day->sum('subtotal'))->sortKeys()->take(-30);
    $recPoints = $pmsRecPoints->isNotEmpty() ? $pmsRecPoints : $legacyRecPoints;
    $pmsRecUploadId = $gmSnapshot['pms_receiving_upload_id'] ?? null;

    $trends = [
        [
            'icon' => 'wastage',
            'title' => 'Wastage F&B',
            'unit' => $isEn ? 'kg per day · 30 days' : 'kg per hari · 30 hari',
            'color' => $orange,
            'points' => collect($wastageRecordsPayload ?? [])->groupBy('reading_date')->map(fn ($day) => $day->sum('total_kg'))->sortKeys()->take(-30),
            'tip' => fn ($value) => $num($value, 1).' kg',
            'tab' => in_array('wastage', $allowedTabs, true) ? 'wastage' : null,
            'href' => null,
        ],
        [
            'icon' => 'receiving',
            'title' => $isEn ? 'Goods Receiving' : 'Penerimaan Barang',
            'unit' => $isEn ? 'value per day · 30 days' : 'nilai per hari · 30 hari',
            'color' => $teal,
            'points' => $recPoints,
            'tip' => fn ($value) => 'Rp '.$num($value),
            'tab' => ($pmsRecUploadId === null && in_array('receiving', $allowedTabs, true)) ? 'receiving' : null,
            'href' => $pmsRecUploadId ? route('pms-report.show', ['upload' => $pmsRecUploadId, 'from' => 'executive']) : null,
        ],
    ];

    $card = 'bg-white dark:bg-[#161F2E] border border-slate-200/80 dark:border-white/10 rounded-2xl min-w-0 shadow-[0_2px_10px_-6px_rgba(15,41,66,0.18)]';
    $btn = 'exec-no-print inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold transition cursor-pointer';
    $chip = 'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-semibold';
    $cardChip = 'inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-2xs font-semibold shrink-0';
    $ico = fn (string $key, string $size = '') => '<span class="nav-ico '.$size.'" aria-hidden="true">'.view('workspace.partials.nav-icon', ['key' => $key, 'user' => $user])->render().'</span>';
    $ico3d = fn (string $key) => '<span class="exec-icon" aria-hidden="true">'.view('workspace.partials.nav-icon', ['key' => $key, 'user' => $user, 'threeD' => true])->render().'</span>';

    // Formatters & data untuk Kartu Tren Terpasang (IT Admin)
    $figures = $executiveFigures ?? [];
    $reportUrl = fn (string $type, array $query = []) => route('pms-report.latest', ['reportType' => $type] + $query);
    $trendSpec = fn (string $type, array $trend, string $color, callable $tip) => json_encode([
        'type' => 'bar',
        'switchable' => true,
        'labels' => collect($trend)->pluck('date')->map($shortDate)->values(),
        'values' => collect($trend)->pluck('value')->values(),
        'colors' => [$color],
        'tips' => collect($trend)->pluck('value')->map($tip)->values(),
        'href' => $reportUrl($type),
        'urls' => collect($trend)->map(fn (array $point) => $reportUrl($type, ['date' => $point['date']]))->values(),
    ]);
    $figureText = function (?float $value, string $unit) use ($num, $isEn): string {
        if ($value === null) {
            return '–';
        }
        if ($unit === 'money') {
            return 'Rp '.$num($value, floor($value) === $value ? 0 : 2);
        }
        $text = rtrim(rtrim($num($value, 2), '0'), $isEn ? '.' : ',');

        return $unit === 'percent' ? $text.'%' : $text;
    };
    $tidy = fn (string $label) => preg_match('/^(TOTAL|NET|TODAY|YESTERDAY) /', $label) && $label === mb_strtoupper($label)
        ? \Illuminate\Support\Str::title($label)
        : $label;
    $figureStyle = [
        'DRR' => ['FIN', $teal],
        'RS' => ['FO', $orange],
        'RECEIVING' => ['receiving', $slate],
        'FORECAST' => ['FO', $teal],
        'FNB_SALES' => ['FNB', $orange],
        'MARKET_SEGMENT' => ['SLS', $teal],
        'PNL_COMBINE' => ['FIN', $red],
    ];
@endphp

<div class="space-y-7" data-own-kpis data-exec-logo="{{ asset('images/swissbel-icon.png') }}" data-exec-intro="{{ session()->pull('exec_intro_pending') ? '1' : '0' }}">
    {{-- ===================================================================== --}}
    {{-- HEADER RINGAN: Sapaan, Status Singkat, 1 Navigator Tanggal & Cetak    --}}
    {{-- ===================================================================== --}}
    <header class="flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0 space-y-1.5">
            <p data-exec-hero class="text-xs text-slate-500 flex flex-wrap items-center gap-x-1.5 gap-y-0.5">
                <span>General Manager Executive View</span>
                <span aria-hidden="true">·</span>
                <span id="gm-wita-live-clock" class="font-mono-num" data-wita-clock>{{ $witaNow->locale($locale)->translatedFormat('D, d M Y • H:i:s') }} WITA</span>
            </p>
            <h2 data-exec-hero class="text-2xl font-heading font-extrabold text-navy dark:text-white tracking-tight">{{ $greeting }}, {{ $user->name }}</h2>
            <div data-exec-hero class="flex flex-wrap items-center gap-2 pt-0.5">
                @if ($gmQueue->isNotEmpty())
                    <a href="#gm-queue" data-gm-queue-chip class="{{ $chip }} border-cyan-200 bg-cyan-50 text-teal hover:brightness-95 transition">
                        {!! $ico('shield-check', 'w-3.5 h-3.5') !!}
                        <span><span data-gm-queue-count>{{ $gmQueue->count() }}</span> {{ $isEn ? ($gmQueue->count() === 1 ? 'report awaits approval' : 'reports await approval') : 'laporan menunggu persetujuan' }}</span>
                    </a>
                @else
                    <span class="{{ $chip }} border-emerald-200 bg-emerald-50 text-emerald-700">
                        {!! $ico('check-circle', 'w-3.5 h-3.5') !!}
                        <span id="gm-queue-empty">{{ $isEn ? 'All approvals clear' : 'Tidak ada antrean persetujuan' }}</span>
                    </span>
                @endif

                @if ($matrix->isEmpty())
                    <span class="{{ $chip }} border-slate-200 bg-slate-100 text-slate-600">
                        {{ $isEn ? 'No departments configured' : 'Belum ada departemen' }}
                    </span>
                @elseif ($missing->isEmpty())
                    <a href="#exec-departments" class="{{ $chip }} border-emerald-200 bg-emerald-50 text-emerald-700 hover:brightness-95 transition">
                        {!! $ico('check-circle', 'w-3.5 h-3.5') !!}
                        {{ $isEn ? "All departments have reported for {$monthName}" : "Semua departemen sudah lapor {$monthName}" }}
                    </a>
                @else
                    <a href="#exec-departments" class="{{ $chip }} border-amber-200 bg-amber-50 text-amber-800 hover:brightness-95 transition">
                        {!! $ico('warning-circle', 'w-3.5 h-3.5') !!}
                        {{ $isEn ? $missing->count().' of '.$matrix->count()." departments have not reported for {$monthName}" : $missing->count().' dari '.$matrix->count()." departemen belum lapor {$monthName}" }}
                    </a>
                @endif
            </div>
        </div>

        <div data-exec-controls class="flex flex-wrap items-center gap-2">
            @if (! empty($gmSnapshot['available_dates']))
                @php
                    $execDates = collect($gmSnapshot['available_dates']);
                    $execDatesByMonth = $execDates->groupBy(fn (string $d) => substr($d, 0, 7));
                    $execSelected = $gmSnapshot['selected_date'];
                    $execPrev = $gmSnapshot['prev_date'];
                    $execNext = $gmSnapshot['next_date'];
                    $execPrevMonth = $gmSnapshot['prev_month_date'] ?? null;
                    $execLatest = $gmSnapshot['latest_date'];
                @endphp
                <nav class="exec-no-print inline-flex items-center gap-1 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#161F2E] p-1 shadow-[0_1px_2px_rgba(15,23,42,0.04)]" aria-label="{{ $isEn ? 'Choose report date' : 'Pilih tanggal laporan' }}">
                    @if ($execPrev)
                        <a href="{{ route('workspace.index', ['tab' => 'executive', 'exec_date' => $execPrev]) }}" class="w-8 h-8 rounded-lg inline-flex items-center justify-center text-sm font-bold text-navy dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/10 transition" title="{{ $isEn ? 'Previous day' : 'Hari sebelumnya' }} ({{ $shortDate($execPrev) }})" aria-label="{{ $isEn ? 'Previous day' : 'Hari sebelumnya' }}">&lsaquo;</a>
                    @else
                        <span class="w-8 h-8 rounded-lg inline-flex items-center justify-center text-sm text-slate-300 dark:text-slate-600" aria-disabled="true">&lsaquo;</span>
                    @endif
                    <select onchange="if (this.value) window.location.assign(this.value)" aria-label="{{ $isEn ? 'Report date' : 'Tanggal data' }}"
                        class="h-8 px-2 text-xs font-mono-num font-bold text-navy dark:text-white bg-transparent border-0 focus:outline-none cursor-pointer">
                        @foreach ($execDatesByMonth as $ym => $monthDays)
                            <optgroup label="{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $ym)->locale($dateLocale)->translatedFormat('F Y') }}">
                                @foreach ($monthDays as $d)
                                    <option value="{{ route('workspace.index', ['tab' => 'executive', 'exec_date' => $d]) }}" @selected($d === $execSelected)>
                                        {{ \Illuminate\Support\Carbon::parse($d)->locale($dateLocale)->translatedFormat('D, d M Y') }}
                                    </option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    @if ($execNext)
                        <a href="{{ route('workspace.index', ['tab' => 'executive', 'exec_date' => $execNext]) }}" class="w-8 h-8 rounded-lg inline-flex items-center justify-center text-sm font-bold text-navy dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/10 transition" title="{{ $isEn ? 'Next day' : 'Hari berikutnya' }} ({{ $shortDate($execNext) }})" aria-label="{{ $isEn ? 'Next day' : 'Hari berikutnya' }}">&rsaquo;</a>
                    @else
                        <span class="w-8 h-8 rounded-lg inline-flex items-center justify-center text-sm text-slate-300 dark:text-slate-600" aria-disabled="true">&rsaquo;</span>
                    @endif
                    @if ($execPrevMonth)
                        <a href="{{ route('workspace.index', ['tab' => 'executive', 'exec_date' => $execPrevMonth]) }}" class="ml-0.5 px-2.5 h-8 rounded-lg inline-flex items-center text-2xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/10 transition" title="{{ $shortDate($execPrevMonth) }}">
                            {{ $isEn ? 'Last Month' : 'Bulan Lalu' }}
                        </a>
                    @endif
                    @if ($execLatest && $execSelected !== $execLatest)
                        <a href="{{ route('workspace.index', ['tab' => 'executive']) }}" class="ml-0.5 px-2.5 h-8 rounded-lg inline-flex items-center text-2xs font-bold bg-crimson/10 text-crimson-dark hover:bg-crimson/15 transition">
                            {{ $isEn ? 'Latest' : 'Terbaru' }}
                        </a>
                    @endif
                </nav>
            @endif

            @if ($canPin)
                <a href="{{ route('data-explorer', ['pick' => 1]) }}" class="{{ $btn }} border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 hover:bg-slate-50 text-navy dark:text-slate-200">{!! $ico('chart-bar', 'w-4 h-4') !!}{{ $isEn ? 'Set figures' : 'Atur angka' }}</a>
            @endif
            <button type="button" onclick="window.print()" class="{{ $btn }} border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 hover:bg-slate-50 text-navy dark:text-slate-200">{!! $ico('printer', 'w-4 h-4') !!}{{ $isEn ? 'Print' : 'Cetak' }}</button>
        </div>
    </header>

    {{-- ===================================================================== --}}
    {{-- ZONA 1: PERLU PERSETUJUAN GM (1-Klik Setujui / Periksa · Kondisional) --}}
    {{-- ===================================================================== --}}
    @if ($gmQueue->isNotEmpty())
        <article id="gm-queue" class="{{ $card }} p-4 sm:p-5 border-cyan-300 dark:border-cyan-500/40 scroll-mt-20">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h3 class="flex items-center gap-2.5 text-base leading-tight font-heading font-bold text-navy dark:text-white">
                    {!! $ico3d('shield-check') !!}
                    <span>{{ $canApprove ? ($isEn ? 'Awaiting Your Approval' : 'Menunggu Persetujuan Anda') : ($isEn ? 'Awaiting GM Approval' : 'Menunggu Persetujuan GM') }}</span>
                    <span id="gm-queue-count" data-gm-queue-count class="px-2.5 py-0.5 rounded-full text-xs font-mono-num bg-cyan-50 text-teal">{{ $gmQueue->count() }}</span>
                </h3>
            </div>
            <ul class="mt-4 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3 max-h-64 overflow-y-auto pr-0.5 print:max-h-none">
                @foreach ($gmQueue as $q)
                    <li data-gm-queue-id="{{ $q->id }}" class="p-3 rounded-xl border border-slate-200/90 dark:border-white/10 bg-slate-50/50 dark:bg-white/[0.03] hover:border-slate-300 transition flex flex-col justify-between gap-2.5" title="{{ $q->report_code }}">
                        <button type="button" onclick="openReportDetail({{ $q->id }})" class="w-full text-left flex items-start gap-2 text-sm font-semibold text-navy dark:text-white leading-snug hover:underline cursor-pointer">
                            {!! $ico($q->department?->code ?? 'reports', 'w-4 h-4 mt-0.5') !!}
                            <span class="line-clamp-2">{{ $q->title }}</span>
                        </button>
                        <div class="flex items-center justify-between gap-2 pt-0.5">
                            <span class="text-xs text-slate-500 truncate">HOD {{ $q->reviewer?->name ?? '-' }}</span>
                            <div class="exec-no-print shrink-0 flex items-center gap-1.5">
                                <button type="button" onclick="openReportDetail({{ $q->id }})" class="px-2.5 py-1 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 hover:bg-slate-100 text-xs font-semibold text-navy dark:text-slate-200 transition cursor-pointer">
                                    {{ $canApprove ? ($isEn ? 'Review' : 'Periksa') : ($isEn ? 'View' : 'Lihat') }}
                                </button>
                                @if ($canApprove)
                                    <button type="button" data-gm-quick-approve="{{ $q->id }}" onclick="quickApproveGmReport({{ $q->id }}, this)" class="px-2.5 py-1 rounded-lg exec-brand-btn text-xs font-semibold transition cursor-pointer disabled:opacity-50">
                                        {{ $isEn ? 'Approve' : 'Setujui' }}
                                    </button>
                                @endif
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </article>
    @else
        <div id="gm-queue" class="hidden" aria-hidden="true"><span id="gm-queue-count" data-gm-queue-count>0</span></div>
    @endif

    {{-- ===================================================================== --}}
    {{-- ZONA 2: SEKILAS HARI INI (4 KPI + Delta 0-Klik + 1-Klik Laporan PMS)  --}}
    {{-- ===================================================================== --}}
    @if (! empty($gmSnapshot))
        @php
            $snap = $gmSnapshot;
            $snapRp = fn (?float $v) => $v === null ? '–' : (abs($v) >= 1000000000
                ? 'Rp '.$num($v / 1000000000, 2).($isEn ? 'B' : ' M')
                : (abs($v) >= 1000000 ? 'Rp '.$num($v / 1000000, 1).($isEn ? 'M' : ' Jt') : 'Rp '.$num($v)));
            $snapPct = fn (?float $v) => $v === null ? '–' : $num($v, 1).'%';
            $barPct = fn (?float $mtd, ?float $bud) => ($mtd !== null && $bud !== null && $bud > 0) ? min(100, max(0, round($mtd / $bud * 100, 1))) : null;
            $deltaLabel = fn (?float $delta, ?string $prevDate, string $suffix = '%') => ($delta !== null && $prevDate)
                ? ($delta > 0 ? '+' : '').$num($delta, 1).$suffix.' vs '.$shortDate($prevDate)
                : null;

            $occBar = $barPct($snap['occupancy']['mtd'], $snap['occupancy']['budget']);
            $revBar = $barPct($snap['total_revenue']['mtd'], $snap['total_revenue']['budget']);
            $roomRev = $snap['room_revenue']['today'];
            $fbRev = $snap['fb_revenue']['today'];
            $revMixTotal = ($roomRev ?? 0) + ($fbRev ?? 0);
            $roomMixPct = $revMixTotal > 0 ? round(($roomRev ?? 0) / $revMixTotal * 100) : null;
            $execBackParams = array_filter([
                'from' => 'executive',
                'exec_date' => request()->query('exec_date'),
            ]);
            $rsLink = $snap['rs_upload_id'] ? route('pms-report.show', ['upload' => $snap['rs_upload_id']] + $execBackParams) : null;
            $drrLink = $snap['drr_upload_id'] ? route('pms-report.show', ['upload' => $snap['drr_upload_id']] + $execBackParams) : null;
            $rsTag = $rsLink ? 'a' : 'div';
            $drrTag = $drrLink ? 'a' : 'div';
            $occDelta = $deltaLabel($snap['occupancy']['delta'] ?? null, $snap['rs_prev_date'] ?? null, ' pt');
            $adrDelta = $deltaLabel($snap['adr']['delta'] ?? null, $snap['rs_prev_date'] ?? null, '%');
            $revDelta = $deltaLabel($snap['total_revenue']['delta'] ?? null, $snap['drr_prev_date'] ?? null, '%');
            $publishedQuickReports = collect($snap['quick_reports'] ?? [])->filter(fn (array $qr) => $qr['has_data'] && ! empty($qr['url']))->values();
        @endphp
        <section class="space-y-3" aria-label="{{ $isEn ? 'Key Hotel Indicators' : 'Indikator Utama Hotel' }}">
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                {{-- 1. Occupancy --}}
                <{{ $rsTag }} @if ($rsLink) href="{{ $rsLink }}" @endif data-exec-kpi class="{{ $card }} p-5 flex flex-col justify-between gap-3 {{ $rsLink ? 'hover:border-teal/50 transition group' : '' }}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold text-slate-500">{{ $isEn ? 'Occupancy' : 'Okupansi' }}</span>
                        <span class="text-2xs font-mono-num text-slate-400">{{ $snap['rs_date'] ? $shortDate($snap['rs_date']) : '–' }}</span>
                    </div>
                    <div>
                        <div class="flex items-baseline justify-between gap-2">
                            <span data-exec-count class="text-3xl font-heading font-extrabold font-mono-num {{ $snap['occupancy']['today'] !== null ? 'text-navy dark:text-white' : 'text-slate-400' }} leading-none">{{ $snapPct($snap['occupancy']['today']) }}</span>
                            @if ($snap['room_sold']['today'] !== null)
                                <span data-exec-count class="text-xs font-mono-num font-semibold text-teal">{{ $num($snap['room_sold']['today']) }} {{ $isEn ? 'rooms' : 'kamar' }}</span>
                            @endif
                        </div>
                        <div class="mt-2 flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5 text-xs text-slate-500">
                            <span>
                                @if ($snap['occupancy']['mtd'] !== null)
                                    MTD <span class="font-mono-num font-semibold text-navy dark:text-slate-200">{{ $snapPct($snap['occupancy']['mtd']) }}</span>
                                    @if ($snap['occupancy']['budget'] !== null)
                                        / {{ $snapPct($snap['occupancy']['budget']) }}
                                    @endif
                                @else
                                    <span class="text-slate-400">{{ $isEn ? 'No data yet' : 'Belum ada data' }}</span>
                                @endif
                            </span>
                            @if ($occDelta)
                                <span class="text-2xs font-mono-num font-semibold {{ ($snap['occupancy']['delta'] ?? 0) < 0 ? 'text-crimson-dark' : 'text-emerald-700' }}">{{ $occDelta }}</span>
                            @endif
                        </div>
                    </div>
                    @if ($occBar !== null)
                        <div class="h-1.5 rounded-full bg-slate-100 dark:bg-white/10 overflow-hidden" aria-hidden="true">
                            <div data-exec-bar class="h-full rounded-full bg-teal" style="width: {{ $occBar }}%"></div>
                        </div>
                    @endif
                </{{ $rsTag }}>

                {{-- 2. ADR & RevPAR --}}
                <{{ $rsTag }} @if ($rsLink) href="{{ $rsLink }}" @endif data-exec-kpi class="{{ $card }} p-5 flex flex-col justify-between gap-3 {{ $rsLink ? 'hover:border-teal/50 transition group' : '' }}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold text-slate-500">ADR &amp; RevPAR</span>
                        <span class="text-2xs font-mono-num text-slate-400">{{ $snap['rs_date'] ? $shortDate($snap['rs_date']) : '–' }}</span>
                    </div>
                    <div>
                        <div data-exec-count class="text-3xl font-heading font-extrabold font-mono-num {{ $snap['adr']['today'] !== null ? 'text-navy dark:text-white' : 'text-slate-400' }} leading-none truncate" title="{{ $snap['adr']['today'] !== null ? 'Rp '.$num($snap['adr']['today']) : '' }}">
                            {{ $snapRp($snap['adr']['today']) }}
                        </div>
                        <div class="mt-2 flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5 text-xs text-slate-500">
                            <span>RevPAR <span class="font-mono-num font-semibold text-navy dark:text-slate-200">{{ $snapRp($snap['revpar']['today']) }}</span></span>
                            @if ($adrDelta)
                                <span class="text-2xs font-mono-num font-semibold {{ ($snap['adr']['delta'] ?? 0) < 0 ? 'text-crimson-dark' : 'text-emerald-700' }}">{{ $adrDelta }}</span>
                            @endif
                        </div>
                    </div>
                </{{ $rsTag }}>

                {{-- 3. Total Revenue --}}
                <{{ $drrTag }} @if ($drrLink) href="{{ $drrLink }}" @endif data-exec-kpi class="{{ $card }} p-5 flex flex-col justify-between gap-3 {{ $drrLink ? 'hover:border-crimson/50 transition group' : '' }}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold text-slate-500">{{ $isEn ? 'Total Revenue' : 'Total Pendapatan' }}</span>
                        <span class="text-2xs font-mono-num text-slate-400">{{ $snap['drr_date'] ? $shortDate($snap['drr_date']) : '–' }}</span>
                    </div>
                    <div>
                        <div class="flex items-baseline justify-between gap-2">
                            <span data-exec-count class="text-3xl font-heading font-extrabold font-mono-num {{ $snap['total_revenue']['today'] !== null ? 'text-crimson-dark dark:text-rose-300' : 'text-slate-400' }} leading-none truncate" title="{{ $snap['total_revenue']['today'] !== null ? 'Rp '.$num($snap['total_revenue']['today']) : '' }}">
                                {{ $snapRp($snap['total_revenue']['today']) }}
                            </span>
                            @if ($snap['total_revenue']['var_pct'] !== null)
                                <span class="text-xs font-mono-num font-bold {{ $snap['total_revenue']['var_pct'] < 0 ? 'text-crimson-dark' : 'text-emerald-700' }}">
                                    {{ $snap['total_revenue']['var_pct'] > 0 ? '+' : '' }}{{ $num($snap['total_revenue']['var_pct'], 1) }}%
                                </span>
                            @endif
                        </div>
                        <div class="mt-2 flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5 text-xs text-slate-500">
                            <span>
                                @if ($snap['total_revenue']['mtd'] !== null)
                                    MTD <span class="font-mono-num font-semibold text-navy dark:text-slate-200">{{ $snapRp($snap['total_revenue']['mtd']) }}</span>
                                    @if ($snap['total_revenue']['budget'] !== null)
                                        / {{ $snapRp($snap['total_revenue']['budget']) }}
                                    @endif
                                @else
                                    <span class="text-slate-400">{{ $isEn ? 'No data yet' : 'Belum ada data' }}</span>
                                @endif
                            </span>
                            @if ($revDelta)
                                <span class="text-2xs font-mono-num font-semibold {{ ($snap['total_revenue']['delta'] ?? 0) < 0 ? 'text-crimson-dark' : 'text-emerald-700' }}">{{ $revDelta }}</span>
                            @endif
                        </div>
                    </div>
                    @if ($revBar !== null)
                        <div class="h-1.5 rounded-full bg-slate-100 dark:bg-white/10 overflow-hidden" aria-hidden="true">
                            <div data-exec-bar class="h-full rounded-full bg-crimson" style="width: {{ $revBar }}%"></div>
                        </div>
                    @endif
                </{{ $drrTag }}>

                {{-- 4. Room vs F&B Mix --}}
                <{{ $drrTag }} @if ($drrLink) href="{{ $drrLink }}" @endif data-exec-kpi class="{{ $card }} p-5 flex flex-col justify-between gap-3 {{ $drrLink ? 'hover:border-teal/50 transition group' : '' }}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold text-slate-500">Room vs F&amp;B</span>
                        <span class="text-2xs font-mono-num text-slate-400">{{ $snap['drr_date'] ? $shortDate($snap['drr_date']) : '–' }}</span>
                    </div>
                    <div class="space-y-1.5">
                        <div class="flex items-baseline justify-between gap-2 text-xs">
                            <span class="text-slate-500">Room</span>
                            <span data-exec-count class="font-mono-num font-bold text-navy dark:text-white">{{ $snapRp($roomRev) }}</span>
                        </div>
                        <div class="flex items-baseline justify-between gap-2 text-xs">
                            <span class="text-slate-500">F&amp;B</span>
                            <span data-exec-count class="font-mono-num font-bold text-navy dark:text-white">{{ $snapRp($fbRev) }}</span>
                        </div>
                    </div>
                    @if ($roomMixPct !== null)
                        <div data-exec-bar class="h-1.5 rounded-full bg-amber-100 dark:bg-white/10 overflow-hidden flex" aria-hidden="true" title="Room {{ $roomMixPct }}% · F&B {{ 100 - $roomMixPct }}%">
                            <div class="h-full bg-teal" style="width: {{ $roomMixPct }}%"></div>
                            <div class="h-full bg-amber-500" style="width: {{ 100 - $roomMixPct }}%"></div>
                        </div>
                    @else
                        <p class="text-xs text-slate-400">{{ $isEn ? 'No data yet' : 'Belum ada data' }}</p>
                    @endif
                </{{ $drrTag }}>
            </div>

            @if ($publishedQuickReports->isNotEmpty())
                <nav data-exec-quick-links class="exec-no-print flex flex-wrap items-center gap-x-4 gap-y-1.5 px-1 text-xs text-slate-500" aria-label="{{ $isEn ? 'Direct PMS reports' : 'Buka langsung laporan PMS' }}">
                    <span class="text-2xs font-bold uppercase tracking-wider text-slate-400">{{ $isEn ? 'Open report:' : 'Buka laporan:' }}</span>
                    @foreach ($publishedQuickReports as $qr)
                        <a href="{{ $qr['url'] }}" class="inline-flex items-baseline gap-1 font-semibold text-navy dark:text-slate-200 hover:text-teal transition">
                            <span>{{ $qr['label'] }}</span>
                            @if ($qr['date_label'])
                                <span class="text-2xs font-normal font-mono-num text-slate-400">{{ $qr['date_label'] }}</span>
                            @endif
                        </a>
                    @endforeach
                </nav>
            @endif
        </section>
    @endif

    {{-- ===================================================================== --}}
    {{-- KINERJA HOTEL (Grafik Tren 14 Hari Pilihan IT Admin, Sinkron Tanggal) --}}
    {{-- ===================================================================== --}}
    @if ($figures || $canPin)
        <section data-exec-pinned-section class="space-y-4">
            <div class="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h3 class="text-base font-heading font-bold text-navy dark:text-white">{{ $isEn ? 'Hotel Performance' : 'Kinerja Hotel' }}</h3>
                    <p class="text-xs text-slate-500">{{ $isEn ? '14-day trend. Click any card to inspect the report.' : 'Tren 14 hari terakhir. Klik kartu untuk membuka laporannya.' }}</p>
                </div>
                @if ($figures)
                    <div class="exec-no-print inline-flex items-center gap-1 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 p-0.5 text-2xs font-semibold" role="group" aria-label="{{ $isEn ? 'Chart style' : 'Model grafik' }}">
                        <button type="button" data-exec-chart-mode="bar" aria-pressed="true" class="px-2.5 py-1 rounded-md cursor-pointer transition text-slate-600 dark:text-slate-300 aria-pressed:bg-navy aria-pressed:text-white">{{ $isEn ? 'Bar' : 'Batang' }}</button>
                        <button type="button" data-exec-chart-mode="line" aria-pressed="false" class="px-2.5 py-1 rounded-md cursor-pointer transition text-slate-600 dark:text-slate-300 aria-pressed:bg-navy aria-pressed:text-white">{{ $isEn ? 'Line' : 'Garis' }}</button>
                    </div>
                @endif
            </div>

            @if (! $figures)
                <div class="exec-no-print rounded-xl border border-dashed border-slate-200 dark:border-white/10 px-4 py-8 text-center">
                    <p class="text-xs text-slate-500">{{ $isEn ? 'No figures selected yet. Press "Set figures" to choose what the GM sees here.' : 'Belum ada angka dipasang. Klik "Atur angka" untuk memilih yang dilihat GM di sini.' }}</p>
                </div>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 print:grid-cols-3 gap-4">
                    @foreach ($figures as $figure)
                        @php
                            [$figureIcon, $figureColor] = $figureStyle[$figure['report_type']] ?? ['reports', $teal];
                            $figureLabel = $tidy($figure['label']);
                            $isReceiving = $figure['report_type'] === 'RECEIVING';
                            $source = $figure['report_label'].(! $isReceiving && $figure['section'] !== '' ? ' · '.$figure['section'] : '');
                            $mtdVal = $figure['values']['mtd_val'] ?? null;
                            $budget = $figure['values']['mtd_budget'] ?? null;
                            $varPct = $figure['values']['mtd_var_pct'] ?? null;
                            $figBar = (! $isReceiving && $mtdVal !== null && $budget !== null && $budget > 0)
                                ? min(100, max(0, round($mtdVal / $budget * 100, 1)))
                                : null;
                        @endphp
                        <article class="{{ $card }} relative p-5 flex flex-col" data-figure="{{ $figure['id'] }}">
                            <div class="flex items-start justify-between gap-2.5">
                                <h4 class="flex items-center gap-2.5 min-w-0">
                                    {!! $ico3d($figureIcon) !!}
                                    <span class="min-w-0">
                                        <a href="{{ $canPin ? route('data-explorer', ['m' => $figure['id']]) : $reportUrl($figure['report_type']) }}" title="{{ $figureLabel }}" class="block text-sm leading-snug font-heading font-bold text-navy dark:text-white truncate after:absolute after:inset-0 hover:underline">{{ $figureLabel }}</a>
                                        <span class="block text-xs text-slate-500 truncate" title="{{ $source }}">{{ $source }}</span>
                                    </span>
                                </h4>
                                @if ($figure['date'])
                                    <span class="text-2xs font-mono-num text-slate-400 shrink-0">{{ $shortDate($figure['date']) }}</span>
                                @endif
                            </div>

                            @if ($figure['date'])
                                <div class="mt-3 flex items-baseline justify-between gap-2">
                                    <div class="text-2xl font-heading font-extrabold font-mono-num text-navy dark:text-white leading-none truncate">{{ $figureText($figure['values']['today_val'] ?? null, $figure['unit']) }}</div>
                                    @if (! $isReceiving && $varPct !== null)
                                        <span class="shrink-0 text-xs font-mono-num font-bold {{ $varPct < 0 ? 'text-crimson-dark' : ($figure['report_type'] === 'DRR' && $varPct > 0 ? 'text-emerald-700' : 'text-slate-500') }}">
                                            {{ $varPct > 0 && $figure['report_type'] === 'DRR' ? '+' : '' }}{{ $num($varPct, 1) }}{{ $figure['report_type'] === 'DRR' ? '%' : '' }}
                                        </span>
                                    @endif
                                </div>
                                <p class="mt-1.5 text-xs text-slate-500">
                                    @if ($isReceiving)
                                        {{ $isEn ? 'Received on this date' : 'Diterima pada tanggal ini' }}
                                    @else
                                        MTD <span class="font-semibold font-mono-num text-navy dark:text-slate-200">{{ $figureText($mtdVal, $figure['unit']) }}</span>
                                        · {{ $budget > 0 ? 'budget '.$figureText($budget, $figure['unit']) : ($isEn ? 'no budget' : 'tanpa budget') }}
                                    @endif
                                </p>
                                @if ($figBar !== null)
                                    <div class="mt-2 h-1.5 rounded-full bg-slate-100 dark:bg-white/10 overflow-hidden" aria-hidden="true">
                                        <div class="h-full rounded-full" style="width: {{ $figBar }}%; background: {{ $figureColor }}"></div>
                                    </div>
                                @endif
                                <div class="relative z-10 h-36 mt-3">
                                    <canvas role="img" aria-label="{{ $figureLabel }}" data-exec-chart="{{ $trendSpec($figure['report_type'], $figure['trend'], $figureColor, fn ($v) => $figureText((float) $v, $figure['unit'])) }}"></canvas>
                                </div>
                            @else
                                <div class="mt-4 flex-1 min-h-36 flex items-center justify-center text-center rounded-xl border border-dashed border-slate-200 px-4">
                                    <p class="text-xs text-slate-500">{{ $isEn ? 'No published data yet.' : 'Belum ada data terbit.' }}</p>
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    @endif

    {{-- ===================================================================== --}}
    {{-- ZONA 3: KONTROL OPERASIONAL & BIAYA (3 Grafik Sejajar)                --}}
    {{-- ===================================================================== --}}
    <section id="exec-operations" class="space-y-4">
        <div class="flex flex-wrap items-end justify-between gap-2">
            <div>
                <h3 class="text-base font-heading font-bold text-navy dark:text-white">{{ $isEn ? 'Daily Operations & Cost' : 'Operasional & Biaya Harian' }}</h3>
                <p class="text-xs text-slate-500">{{ $isEn ? 'Utilities, F&B wastage, and goods receiving over the last 30 days' : 'Utilitas POMEC, wastage F&B, dan penerimaan barang 30 hari terakhir' }}</p>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 print:grid-cols-3 gap-4">
            <article class="{{ $card }} p-5">
                <div class="flex items-center gap-3">
                    {!! $ico3d('pomec') !!}
                    <div class="min-w-0 grow">
                        <h4 id="gm-pomec-title" class="text-sm leading-snug font-heading font-bold text-navy dark:text-white">{{ $isEn ? 'Utility Cost' : 'Biaya Utilitas' }}</h4>
                        <p class="text-xs h-4"><span id="gm-pomec-trend"></span></p>
                    </div>
                    @if (in_array('pomec', $allowedTabs, true))
                        <button type="button" onclick="switchWorkspaceTab('pomec')" class="exec-no-print self-start text-xs font-semibold text-teal hover:underline shrink-0 cursor-pointer">Detail &rarr;</button>
                    @endif
                </div>
                <div class="relative h-52 mt-4">
                    <canvas id="gm-chart-pomec-trend" role="img"></canvas>
                    <div id="gm-pomec-empty" class="{{ $pomecRecords->isNotEmpty() ? 'hidden' : '' }} absolute inset-0 flex items-center justify-center text-center rounded-xl border border-dashed border-slate-200 dark:border-white/10">
                        <p class="text-xs font-semibold text-navy dark:text-slate-300">{{ $isEn ? 'No utility data yet' : 'Belum ada data utilitas' }}</p>
                    </div>
                </div>
            </article>

            @foreach ($trends as $trend)
                <article class="{{ $card }} p-5">
                    <div class="flex items-center gap-3">
                        {!! $ico3d($trend['icon']) !!}
                        <div class="min-w-0 grow">
                            <h4 class="text-sm leading-snug font-heading font-bold text-navy dark:text-white">{{ $trend['title'] }}</h4>
                            <p class="text-xs h-4 text-slate-500 truncate">{{ $trend['unit'] }}</p>
                        </div>
                        @if ($trend['href'])
                            <a href="{{ $trend['href'] }}" class="exec-no-print self-start text-xs font-semibold text-teal hover:underline shrink-0">Detail &rarr;</a>
                        @elseif ($trend['tab'])
                            <button type="button" onclick="switchWorkspaceTab('{{ $trend['tab'] }}')" class="exec-no-print self-start text-xs font-semibold text-teal hover:underline shrink-0 cursor-pointer">Detail &rarr;</button>
                        @endif
                    </div>
                    @if ($trend['points']->isEmpty())
                        <div class="h-52 mt-4 flex items-center justify-center rounded-xl border border-dashed border-slate-200 dark:border-white/10 text-xs text-slate-400">
                            {{ $isEn ? 'No data yet' : 'Belum ada data' }}
                        </div>
                    @else
                        @php
                            $barSpec = json_encode([
                                'type' => 'bar',
                                'switchable' => true,
                                'labels' => $trend['points']->keys()->map($shortDate)->values(),
                                'values' => $trend['points']->values(),
                                'colors' => [$trend['color']],
                                'tips' => $trend['points']->values()->map($trend['tip'])->values(),
                                'tab' => $trend['tab'],
                                'href' => $trend['href'],
                            ]);
                        @endphp
                        <div class="relative h-52 mt-4">
                            <canvas data-exec-chart="{{ $barSpec }}" role="img" aria-label="{{ $trend['title'] }}"></canvas>
                        </div>
                    @endif
                </article>
            @endforeach
        </div>
    </section>

    {{-- ===================================================================== --}}
    {{-- ZONA 4: MATRIKS KEPATUHAN & RINGKASAN DEPARTEMEN (1 Tabel Ringkas)    --}}
    {{-- ===================================================================== --}}
    <section id="exec-departments" class="space-y-3">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h3 class="text-base font-heading font-bold text-navy dark:text-white">{{ $isEn ? 'Department Compliance & Snapshot' : 'Matriks Kepatuhan & Ringkasan Departemen' }}</h3>
                <p class="text-xs text-slate-500">{{ $isEn ? 'Reporting status & latest figures across all departments' : 'Status pelaporan & angka kunci terbaru seluruh departemen' }}</p>
            </div>
            <ul class="flex flex-wrap items-center gap-x-4 gap-y-1 text-2xs text-slate-500" aria-label="{{ $isEn ? 'Monthly report colors' : 'Arti warna laporan bulanan' }}">
                @foreach ($states as [$color, $label])
                    <li class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm shrink-0" style="background: {{ $color }}"></span>{{ $label }}</li>
                @endforeach
            </ul>
        </div>

        <div class="{{ $card }} overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50/90 dark:bg-white/5 border-b border-slate-200/80 dark:border-white/10 text-2xs uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            <th class="py-3 px-4 font-bold">{{ $isEn ? 'Department' : 'Departemen' }}</th>
                            <th class="py-3 px-4 font-bold">{{ $isEn ? "Status ({$monthName})" : "Status ({$monthName})" }}</th>
                            <th class="py-3 px-4 font-bold text-right">{{ $isEn ? 'Latest Key Figure' : 'Angka Kunci' }}</th>
                            <th class="py-3 px-4 font-bold text-center">{{ $isEn ? 'Last 6 Months' : '6 Bulan Terakhir' }}</th>
                            <th class="py-3 px-4 font-bold text-right exec-no-print">{{ $isEn ? 'Open' : 'Buka' }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                        @forelse ($matrix as $row)
                            @php
                                $dept = $row['department'];
                                $code = $dept->code;
                                $reported = (bool) $row['reported_this_month'];
                                $hasMetric = ($row['key_metric'] ?? '–') !== '–';
                                $latestIso = $row['latest_date'] ?? null;
                                $age = $latestIso ? (int) \Illuminate\Support\Carbon::parse($latestIso)->diffInDays($today) : null;
                                $isStale = $age !== null && $age > 1;
                                $dateText = $latestIso
                                    ? $shortDate($latestIso).($isStale ? ' · '.$age.($isEn ? ' days ago' : ' hari lalu') : '')
                                    : null;
                            @endphp
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.02] transition-colors">
                                <td class="py-3 px-4">
                                    <div class="flex items-center gap-3 min-w-0">
                                        {!! $ico3d($code) !!}
                                        <div class="min-w-0">
                                            <div class="font-heading font-bold text-navy dark:text-white truncate">{{ $isEn ? $dept->name_en : $dept->name }}</div>
                                            <div class="text-2xs text-slate-400 truncate">{{ $row['source_label'] ?? ($isEn ? 'Department Report' : 'Laporan Departemen') }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span class="{{ $cardChip }} {{ $reported ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-amber-200 bg-amber-50 text-amber-800' }}">
                                        {!! $ico($reported ? 'check-circle' : 'warning-circle', 'w-3 h-3') !!}
                                        <span>{{ $reported ? ($isEn ? "Reported for {$monthName}" : "Sudah lapor {$monthName}") : ($isEn ? "No {$monthName} report" : "Belum lapor {$monthName}") }}</span>
                                    </span>
                                    @if ($dateText)
                                        <div class="mt-1 text-2xs font-mono-num {{ $isStale ? 'text-amber-700' : 'text-slate-400' }}"><span>{{ $dateText }}</span></div>
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-right whitespace-nowrap">
                                    <div class="font-mono-num font-extrabold text-sm {{ $hasMetric ? 'text-navy dark:text-white' : 'text-slate-400' }}">
                                        {{ $row['key_metric'] ?? '–' }}
                                    </div>
                                    <div class="text-2xs text-slate-400">
                                        {{ $row['key_sub'] ?? ($hasMetric ? '' : ($isEn ? 'No data yet' : 'Belum ada data')) }}
                                    </div>
                                </td>
                                <td class="py-3 px-4">
                                    <div class="grid grid-cols-6 gap-1.5 max-w-[13rem] mx-auto">
                                        @foreach ($months as $month)
                                            @php
                                                $ymKey = $month->format('Y-m');
                                                $state = $stateOf($byDeptMonth->get($dept->id.'|'.$ymKey, collect()));
                                                if ($state === null && $ymKey === $witaNow->format('Y-m') && $reported) {
                                                    $state = 'approved';
                                                }
                                                $monthLabel = $month->translatedFormat('F').': '.($state ? $states[$state][1] : ($isEn ? 'no report' : 'belum ada laporan'));
                                            @endphp
                                            <div role="img" title="{{ $monthLabel }}" aria-label="{{ $dept->name_en }}, {{ $monthLabel }}"
                                                data-dept-month="{{ $code }} {{ $ymKey }}" data-state="{{ $state ?? 'none' }}" class="text-center">
                                                <span class="block h-2 rounded-full {{ $state ? '' : 'exec-empty' }}" @if ($state) style="background: {{ $states[$state][0] }}" @endif></span>
                                                <span class="block mt-1 text-[10px] text-slate-400">{{ $month->translatedFormat('M') }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="py-3 px-4 text-right whitespace-nowrap exec-no-print">
                                    @if (! empty($row['action_url']))
                                        <a href="{{ $row['action_url'] }}" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 hover:border-teal hover:text-teal text-xs font-semibold text-navy dark:text-slate-200 transition">
                                            {{ $isEn ? 'Open' : 'Buka' }} &rarr;
                                        </a>
                                    @elseif (! empty($row['action_tab']) && in_array($row['action_tab'], $allowedTabs, true))
                                        <button type="button" onclick="switchWorkspaceTab('{{ $row['action_tab'] }}')" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 hover:border-teal hover:text-teal text-xs font-semibold text-navy dark:text-slate-200 transition cursor-pointer">
                                            {{ $isEn ? 'Open' : 'Buka' }} &rarr;
                                        </button>
                                    @elseif (! empty($row['action_report_id']))
                                        <button type="button" onclick="openReportDetail({{ $row['action_report_id'] }})" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 hover:border-teal hover:text-teal text-xs font-semibold text-navy dark:text-slate-200 transition cursor-pointer">
                                            {{ $isEn ? 'Open' : 'Buka' }} &rarr;
                                        </button>
                                    @else
                                        <span class="text-2xs text-slate-400">–</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-10 text-center text-xs text-slate-400">
                                    {{ $isEn ? 'No departments configured yet.' : 'Belum ada departemen terkonfigurasi.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>
