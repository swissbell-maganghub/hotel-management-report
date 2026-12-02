@php
    $isEn = ($locale ?? 'id') === 'en';
    $witaNow = now()->timezone('Asia/Makassar');
    $statusBadgeMap = [
        'draft' => ['bg-slate-100 text-slate-700 border-slate-200', 'Draft'],
        'submitted' => ['bg-amber-50 text-amber-800 border-amber-200', $isEn ? 'Awaiting HOD' : 'Menunggu HOD'],
        'in_review' => ['bg-cyan-50 text-teal border-cyan-200', $isEn ? 'HOD reviewing' : 'Diperiksa HOD'],
        'returned' => ['bg-rose-50 text-crimson-dark border-rose-200', $isEn ? 'Returned' : 'Dikembalikan'],
        'reviewed' => ['bg-cyan-50 text-teal border-cyan-200', $isEn ? 'Awaiting GM' : 'Menunggu GM'],
        'approved' => ['bg-emerald-50 text-emerald-700 border-emerald-200', 'Final'],
    ];
    // Antrean persetujuan GM: sudah disetujui HOD, belum final.
    $gmQueue = $reports->where('status', 'reviewed')->sortBy('reviewed_at')->values();

    $matrix = $departmentMatrix ?? collect();
    $deptTotal = max(1, $matrix->count());
    $reportedDeptCount = $matrix->filter(fn ($row) => $row['latest'] !== null)->count();
    $compliancePct = (int) round(($reportedDeptCount / $deptTotal) * 100);

    $fo = $hotelPulse['fo'] ?? [];
    $fnb = $hotelPulse['fnb'] ?? [];
    $hk = $hotelPulse['hk'] ?? [];
    $eng = $hotelPulse['eng'] ?? [];
    $fin = $hotelPulse['fin'] ?? [];
    $sls = $hotelPulse['sls'] ?? [];
    $hr = $hotelPulse['hr'] ?? [];

    $statusCounts = $gmCharts['reportStatus'] ?? [
        'approved' => $reviewedCount,
        'reviewed' => $awaitingGmCount,
        'submitted' => $pendingReviewCount,
        'returned' => $returnedCount,
        'draft' => $reports->where('status', 'draft')->count(),
        'total' => $reports->count(),
    ];
    $statusTotal = max(1, (int) $statusCounts['total']);
    $finalPct = (int) round($statusCounts['approved'] / $statusTotal * 100);
    $occPct = min(100, (float) ($fo['occupancy_pct'] ?? 0));

    $hour = (int) $witaNow->format('G');
    $greeting = $isEn
        ? ($hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening'))
        : ($hour < 11 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat siang' : ($hour < 18 ? 'Selamat sore' : 'Selamat malam')));
    $firstName = \Illuminate\Support\Str::of($user->name)->before(' ');

    $rp = fn ($v) => 'Rp '.number_format(((float) $v) / 1000000, 1, ',', '.').' Jt';
    $card = 'bg-white border border-slate-200/80 rounded-2xl shadow-[0_1px_3px_rgba(15,23,42,0.05)]';
    $eyebrow = 'text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500';
    // Tombol header dashboard (sama di Executive, System Overview, dan dashboard HOD/Staf).
    $btnPrimary = 'px-4 py-2 rounded-lg text-xs font-bold transition cursor-pointer hover:brightness-105';
    $btnPrimaryStyle = 'background: #C5A059; color: #091A2B;';
    $btnSecondary = 'px-4 py-2 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-navy text-xs font-semibold transition cursor-pointer';

    // Ikon garis 24px (heroicons outline).
    $icon = [
        'fo' => 'M3 12l9-9 9 9M5 10v10h4v-6h6v6h4V10',
        'fnb' => 'M7 3v8a2 2 0 002 2v8M11 3v6M3 3v6a4 4 0 004 4M17 3c-1.7 0-3 2.2-3 5s1.3 4 3 4v9',
        'hk' => 'M5 3v4M3 5h4M6 17v4M4 19h4M13 3l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z',
        'eng' => 'M11.42 15.17L17.25 21A2.652 2.652 0 0021 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766M11.42 15.17l-4.655 5.653a2.548 2.548 0 11-3.586-3.586l6.837-5.63m5.108-.233c.55-.164 1.163-.188 1.743-.14a4.5 4.5 0 004.486-6.336l-3.276 3.277a3.004 3.004 0 01-2.25-2.25l3.276-3.276a4.5 4.5 0 00-6.336 4.486c.091 1.076-.071 2.264-.904 2.95l-.102.085',
        'chart' => 'M3 3v18h18M7 15l4-4 3 3 5-6',
        'bolt' => 'M13 10V3L4 14h7v7l9-11h-7z',
        'doc' => 'M9 12h6m-6 4h6M7 3h7l5 5v13H7a2 2 0 01-2-2V5a2 2 0 012-2z',
        'check' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',
        'cash' => 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z',
        'users' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z',
        'briefcase' => 'M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m-6 4a2 2 0 012-2h16a2 2 0 012 2v8a2 2 0 01-2 2H4a2 2 0 01-2-2v-8z',
    ];
    $svg = fn ($k, $cls = 'w-5 h-5') => '<svg class="'.$cls.'" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="'.$icon[$k].'"/></svg>';

    // Legenda status laporan; warna sama dengan donut di renderGmCharts().
    $statusLegend = [
        ['approved', 'Final (GM)', '#059669'],
        ['reviewed', $isEn ? 'Awaiting GM' : 'Menunggu GM', '#0891B2'],
        ['submitted', $isEn ? 'Awaiting HOD' : 'Menunggu HOD', '#D97706'],
        ['returned', $isEn ? 'Returned' : 'Dikembalikan', '#F04E30'],
        ['draft', 'Draft', '#94A3B8'],
    ];
    $foodRev = (float) ($fnb['food_rev'] ?? 0);
    $bevRev = (float) ($fnb['bev_rev'] ?? 0);
@endphp

<div class="space-y-5" data-own-kpis data-dash-anim>
    <!-- Hero briefing: sapaan + angka utama -->
    @php
        $heroStats = [
            [$isEn ? 'Occupancy' : 'Okupansi', number_format($occPct, 1).'%', ($fo['occupied'] ?? 0).' / '.($fo['available'] ?? 0).' '.($isEn ? 'rooms sold' : 'kamar terjual'), $occPct, '#1E6B7B'],
            [$isEn ? 'F&B Revenue' : 'Pendapatan F&B', $rp($fnb['total_rev'] ?? 0), number_format((int) ($fnb['covers'] ?? 0), 0, ',', '.').' covers', null, '#F04E30'],
            [$isEn ? 'Final Reports' : 'Laporan Final', $statusCounts['approved'].' / '.$statusCounts['total'], $finalPct.'% '.($isEn ? 'approved by GM' : 'disetujui GM'), $finalPct, '#059669'],
            [$isEn ? 'Dept. Coverage' : 'Kepatuhan Dept.', $reportedDeptCount.' / '.$matrix->count(), $compliancePct.'% '.($isEn ? 'departments reporting' : 'departemen melapor'), $compliancePct, '#C5A059'],
        ];
    @endphp
    <section class="{{ $card }} overflow-hidden">
        <div class="px-6 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-100">
            <div class="space-y-1">
                <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-gold-ink">
                    {{ $user->isItAdmin() ? 'Executive Dashboard • Preview IT Admin' : 'General Manager Executive View' }}
                </p>
                <h2 class="text-2xl font-heading font-extrabold text-navy">{{ $greeting }}, {{ $firstName }}</h2>
                <p class="text-sm text-slate-500">
                    Swiss-Belhotel Waterfront Makassar ·
                    <span id="gm-wita-live-clock" class="font-mono-num" data-wita-clock>{{ $witaNow->format('D, d M Y • H:i:s') }} WITA</span>
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <button type="button" onclick="switchWorkspaceTab('reports')" class="{{ $btnPrimary }}" style="{{ $btnPrimaryStyle }}">
                    {{ $isEn ? 'All Reports' : 'Semua Laporan' }}
                </button>
                @if ($canPomec)
                    <button type="button" onclick="switchWorkspaceTab('pomec')" class="{{ $btnSecondary }}">POMEC</button>
                @endif
            </div>
        </div>
        <dl class="grid grid-cols-2 xl:grid-cols-4 gap-x-8 gap-y-6 px-6 py-5">
            @foreach ($heroStats as [$label, $value, $sub, $bar, $accent])
                <div class="min-w-0">
                    <dt class="text-xs font-medium text-slate-500">{{ $label }}</dt>
                    <dd class="mt-1 text-[28px] leading-tight font-heading font-extrabold font-mono-num text-navy">{{ $value }}</dd>
                    <dd class="mt-0.5 text-xs text-slate-500 font-mono-num">{{ $sub }}</dd>
                    <div class="mt-3 h-1 rounded-full bg-slate-100 overflow-hidden">
                        <div class="h-full rounded-full bar-grow" style="width: {{ $bar ?? 100 }}%; background: {{ $accent }};"></div>
                    </div>
                </div>
            @endforeach
        </dl>
    </section>

    <!-- Antrean persetujuan GM -->
    @if ($user->canApproveAsGm())
        <section id="gm-queue" class="{{ $card }} {{ $gmQueue->isEmpty() ? '' : 'border-cyan-300' }} overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 px-5 py-3.5 {{ $gmQueue->isEmpty() ? '' : 'border-b border-slate-100' }}">
                <div class="flex items-center gap-3">
                    <span class="w-8 h-8 rounded-lg bg-cyan-50 text-teal flex items-center justify-center">{!! $svg('check', 'w-4 h-4') !!}</span>
                    <h2 class="text-sm font-heading font-bold text-navy">{{ $isEn ? 'Awaiting GM Approval' : 'Menunggu Persetujuan GM' }}</h2>
                    <span id="gm-queue-count" class="px-2 py-0.5 rounded-full text-[11px] font-mono-num font-bold {{ $gmQueue->isEmpty() ? 'bg-slate-100 text-slate-500' : 'bg-cyan-50 text-teal' }}">{{ $gmQueue->count() }}</span>
                </div>
                <p id="gm-queue-empty" class="{{ $gmQueue->isEmpty() ? '' : 'hidden' }} text-xs font-medium text-emerald-700">
                    {{ $isEn ? 'No reports are waiting for your approval.' : 'Tidak ada laporan yang menunggu persetujuan Anda.' }}
                </p>
                @if ($gmQueue->isNotEmpty())
                    <p class="w-full text-xs text-slate-500">{{ $isEn ? 'Approved by HOD. Approve to make them final, or reject back to staff with a note.' : 'Sudah disetujui HOD. Setujui agar menjadi final, atau tolak ke staf dengan catatan.' }}</p>
                @endif
            </div>
            <ul class="divide-y divide-slate-100 max-h-72 overflow-y-auto">
                @foreach ($gmQueue as $q)
                    <li data-gm-queue-id="{{ $q->id }}">
                        <button type="button" onclick="openReportDetail({{ $q->id }})" class="w-full flex flex-wrap items-center gap-x-4 gap-y-1 px-5 py-3 text-left hover:bg-slate-50 transition cursor-pointer">
                            <span class="font-mono-num text-xs font-semibold text-navy w-40 shrink-0">{{ $q->report_code }}</span>
                            <span class="min-w-0 grow">
                                <span class="block text-sm font-semibold text-navy truncate">{{ $q->title }}</span>
                                <span class="block text-xs text-slate-500">{{ $q->department?->code }} · {{ $q->period_date?->timezone('Asia/Makassar')->translatedFormat('d M Y') }}</span>
                            </span>
                            <span class="text-xs text-slate-500 shrink-0">HOD: <strong class="text-navy">{{ $q->reviewer?->name ?? '-' }}</strong> · <span class="font-mono-num">{{ $q->reviewed_at?->timezone('Asia/Makassar')->format('d M H:i') }}</span></span>
                            <span class="shrink-0 px-3 py-1.5 rounded-lg bg-navy text-white text-xs font-semibold">{{ $isEn ? 'Review' : 'Periksa' }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <!-- Operational pulse: tiap departemen punya warna sendiri -->
    @php
        $pulse = [
            [
                'key' => 'fo', 'label' => 'FO • OCCUPANCY', 'name' => 'Front Office', 'color' => '#1E6B7B', 'tile' => 'bg-cyan-50 text-teal',
                'id' => $fo['report_id'] ?? null,
                'value' => number_format((float) ($fo['occupancy_pct'] ?? 0), 1).'%',
                'side' => ($fo['occupied'] ?? 0).'/'.($fo['available'] ?? 0).' '.($isEn ? 'rooms' : 'kamar'),
                'bar' => $occPct,
                'note' => 'In '.($fo['arrivals'] ?? 0).' · Out '.($fo['departures'] ?? 0),
                'updated' => $fo['updated_wita'] ?? '-',
            ],
            [
                'key' => 'fnb', 'label' => 'F&B • REVENUE', 'name' => 'Food & Beverage', 'color' => '#F04E30', 'tile' => 'bg-rose-50 text-crimson',
                'id' => $fnb['report_id'] ?? null,
                'value' => $rp($fnb['total_rev'] ?? 0),
                'side' => number_format((int) ($fnb['covers'] ?? 0), 0, ',', '.').' covers',
                'bar' => ($foodRev + $bevRev) > 0 ? round($foodRev / ($foodRev + $bevRev) * 100) : null,
                'note' => 'Food '.$rp($foodRev).' · Bev '.$rp($bevRev),
                'updated' => $fnb['updated_wita'] ?? '-',
            ],
            [
                'key' => 'hk', 'label' => 'HK • READINESS', 'name' => 'Housekeeping', 'color' => '#059669', 'tile' => 'bg-emerald-50 text-emerald-700',
                'id' => $hk['report_id'] ?? null,
                'value' => number_format((float) ($hk['ready_pct'] ?? 0), 1).'%',
                'side' => ($hk['total_rooms'] ?? 0).' '.($isEn ? 'rooms' : 'kamar'),
                'bar' => min(100, (float) ($hk['ready_pct'] ?? 0)),
                'note' => 'VC '.($hk['vc'] ?? 0).' · OC '.($hk['oc'] ?? 0).' · VD '.($hk['vd'] ?? 0).' · OOO '.($hk['ooo'] ?? 0),
                'updated' => $hk['updated_wita'] ?? ($isEn ? 'Awaiting HK report' : 'Belum ada data HK'),
            ],
            [
                'key' => 'eng', 'label' => 'ENG • ASSETS', 'name' => 'Engineering', 'color' => '#C5A059', 'tile' => 'bg-amber-50 text-amber-700',
                'id' => $eng['report_id'] ?? null,
                'value' => ($eng['total_items'] ?? 0).' unit',
                'side' => null,
                'bar' => null,
                'note' => 'Downtime '.($eng['downtime_min'] ?? 0).' '.($isEn ? 'min' : 'menit'),
                'updated' => $eng['updated_wita'] ?? '-',
                'alert' => (int) ($eng['issues_count'] ?? 0),
            ],
        ];
    @endphp
    <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        @foreach ($pulse as $p)
            <div class="{{ $card }} p-5 flex flex-col gap-3">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 {{ $p['tile'] }}">{!! $svg($p['key']) !!}</span>
                        <div class="min-w-0">
                            <div class="text-[11px] font-bold uppercase tracking-[0.08em]" style="color: {{ $p['color'] }};">{{ $p['label'] }}</div>
                            <div class="text-xs text-slate-500 truncate">{{ $p['name'] }}</div>
                        </div>
                    </div>
                    @if ($p['id'])
                        <button type="button" onclick="openReportDetail({{ $p['id'] }})" class="text-xs font-semibold text-teal hover:underline cursor-pointer shrink-0">Detail &rarr;</button>
                    @endif
                </div>
                <div class="flex items-baseline justify-between gap-2">
                    <span class="text-2xl font-heading font-extrabold font-mono-num text-navy">{{ $p['value'] }}</span>
                    @if ($p['side'])
                        <span class="text-xs font-mono-num text-slate-500">{{ $p['side'] }}</span>
                    @endif
                    @isset($p['alert'])
                        <span class="px-2 py-0.5 rounded-full border text-[11px] font-semibold {{ $p['alert'] > 0 ? 'bg-rose-50 text-crimson-dark border-rose-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200' }}">
                            {{ $p['alert'] }} {{ $isEn ? 'alert' : 'temuan' }}
                        </span>
                    @endisset
                </div>
                @if ($p['bar'] !== null)
                    <div class="w-full h-1.5 rounded-full bg-slate-100 overflow-hidden">
                        <div class="h-full rounded-full bar-grow" style="width: {{ $p['bar'] }}%; background: {{ $p['color'] }};"></div>
                    </div>
                @endif
                <p class="text-xs text-slate-600 font-mono-num">{{ $p['note'] }}</p>
                <p class="mt-auto pt-3 border-t border-slate-100 text-[11px] font-mono-num text-slate-400 truncate">{{ $p['updated'] }}</p>
            </div>
        @endforeach
    </section>

    <!-- Biaya utilitas + status laporan -->
    <section class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="lg:col-span-7 {{ $card }} p-5 flex flex-col gap-4 min-w-0">
            <div class="flex flex-wrap items-start justify-between gap-3">
                {{-- Sama dengan kartu biaya di ringkasan POMEC; diisi workspace.js. --}}
                <div class="flex items-start gap-3">
                    <span class="w-9 h-9 rounded-xl bg-amber-50 text-amber-700 flex items-center justify-center shrink-0">{!! $svg('bolt') !!}</span>
                    <div>
                        <h3 id="gm-pomec-title" class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Utility Cost' : 'Biaya Utilitas' }}</h3>
                        <p id="gm-pomec-note" class="text-xs text-slate-500"></p>
                    </div>
                </div>
                @if ($canPomec)
                    <button type="button" onclick="switchWorkspaceTab('pomec')" class="text-xs font-semibold text-teal hover:underline cursor-pointer">
                        {{ $isEn ? 'Open POMEC Detail' : 'Detail POMEC' }} &rarr;
                    </button>
                @endif
            </div>
            <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div class="rounded-xl bg-cyan-50 border border-cyan-200/70 px-3.5 py-2.5">
                    <dt class="text-[11px] font-semibold text-teal">Total</dt>
                    <dd id="gm-pomec-cost" class="text-base font-heading font-bold font-mono-num text-navy truncate">-</dd>
                </div>
                <div class="rounded-xl bg-amber-50 border border-amber-200/70 px-3.5 py-2.5">
                    <dt class="text-[11px] font-semibold text-amber-800">{{ $isEn ? 'Daily average' : 'Rata-rata harian' }}</dt>
                    <dd id="gm-pomec-avg" class="text-base font-heading font-bold font-mono-num text-navy truncate">-</dd>
                </div>
                <div class="rounded-xl bg-slate-50 border border-slate-200/80 px-3.5 py-2.5">
                    <dt class="text-[11px] font-semibold text-slate-600">{{ $isEn ? 'Daily vs last month' : 'Harian vs bulan lalu' }}</dt>
                    <dd id="gm-pomec-trend" class="text-base font-heading font-bold font-mono-num truncate">-</dd>
                </div>
            </dl>

            <div class="relative h-72 w-full">
                <canvas id="gm-chart-pomec-trend" role="img"></canvas>
                {{-- Belum ada data (untuk GM: belum ada laporan yang disetujui HOD); ditampilkan workspace.js. --}}
                <div id="gm-pomec-empty" class="hidden absolute inset-0 flex flex-col items-center justify-center gap-1 text-center rounded-xl border border-dashed border-slate-200">
                    <p class="text-sm font-semibold text-navy">{{ $isEn ? 'No utility data to show yet' : 'Belum ada data utilitas untuk ditampilkan' }}</p>
                    <p class="text-xs text-slate-500 max-w-sm">{{ $pomecReadOnly
                        ? ($isEn ? 'Data appears here after the Head of Engineering approves the POMEC report.' : 'Data muncul di sini setelah HOD Engineering menyetujui laporan POMEC.')
                        : ($isEn ? 'Upload or add POMEC data first.' : 'Unggah atau tambahkan data POMEC terlebih dahulu.') }}</p>
                </div>
            </div>

            <p class="text-[11px] text-slate-400">
                {{ $pomecReadOnly ? ($isEn ? 'HOD-approved data only · ' : 'Hanya data yang disetujui HOD · ') : '' }}{{ $isEn ? 'Dashed line: daily average · Click a bar to open that day\'s report' : 'Garis putus-putus: rata-rata harian · Klik batang untuk membuka laporan hari itu' }}
            </p>
        </div>

        <div class="lg:col-span-5 {{ $card }} p-5 flex flex-col gap-4">
            <div class="flex items-start gap-3">
                <span class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center shrink-0">{!! $svg('check') !!}</span>
                <div>
                    <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Report Status' : 'Status Laporan' }}</h3>
                    <p class="text-xs text-slate-500">{{ $isEn ? 'Approval progress across all 7 departments' : 'Progres persetujuan lintas 7 departemen' }}</p>
                </div>
            </div>
            <div class="relative h-64 w-full">
                <canvas id="gm-chart-report-status"></canvas>
                <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
                    <span class="text-3xl font-heading font-extrabold font-mono-num text-navy leading-none">{{ $statusCounts['total'] }}</span>
                    <span class="text-[11px] text-slate-500 mt-1">{{ $isEn ? 'reports' : 'laporan' }}</span>
                </div>
            </div>
            <ul class="grid grid-cols-1 sm:grid-cols-2 gap-x-5 gap-y-2 pt-3 border-t border-slate-100">
                @foreach ($statusLegend as [$key, $label, $color])
                    @php $n = (int) ($statusCounts[$key] ?? 0); @endphp
                    <li class="flex items-center gap-2.5 text-sm">
                        <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background: {{ $color }}"></span>
                        <span class="grow text-slate-600 truncate">{{ $label }}</span>
                        <span class="font-mono-num font-bold text-navy">{{ $n }}</span>
                        <span class="w-9 text-right font-mono-num text-xs text-slate-400">{{ (int) round($n / $statusTotal * 100) }}%</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    <!-- Laporan per departemen + okupansi & komposisi pendapatan F&B -->
    <section class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="lg:col-span-7 {{ $card }} p-5 flex flex-col gap-4 min-w-0">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="flex items-start gap-3">
                    <span class="w-9 h-9 rounded-xl bg-cyan-50 text-teal flex items-center justify-center shrink-0">{!! $svg('chart') !!}</span>
                    <div>
                        <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Reports by Department' : 'Laporan per Departemen' }}</h3>
                        <p class="text-xs text-slate-500">{{ $isEn ? 'Status mix of every report per department · click a bar to open' : 'Komposisi status semua laporan tiap departemen · klik batang untuk membuka' }}</p>
                    </div>
                </div>
            </div>
            <div class="relative h-72 w-full">
                <canvas id="gm-chart-dept-status" role="img"></canvas>
            </div>
        </div>

        <div class="lg:col-span-5 {{ $card }} p-5 flex flex-col gap-4">
            <div class="flex items-start gap-3">
                <span class="w-9 h-9 rounded-xl bg-rose-50 text-crimson flex items-center justify-center shrink-0">{!! $svg('fnb') !!}</span>
                <div>
                    <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Occupancy & F&B Mix' : 'Okupansi & Komposisi F&B' }}</h3>
                    <p class="text-xs text-slate-500">{{ $isEn ? 'Rooms sold and revenue split from the latest reports' : 'Kamar terjual dan pembagian pendapatan dari laporan terbaru' }}</p>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-4 flex-1 items-center">
                <div class="flex flex-col items-center gap-1">
                    <div class="relative w-full h-44">
                        <canvas id="gm-chart-occupancy" data-values="{{ json_encode([(int) ($fo['occupied'] ?? 0), max(0, (int) ($fo['available'] ?? 0) - (int) ($fo['occupied'] ?? 0))]) }}"></canvas>
                    </div>
                    <div class="text-2xl font-heading font-extrabold font-mono-num text-navy leading-none">{{ number_format($occPct, 1) }}%</div>
                    <div class="text-xs font-semibold text-slate-600">{{ $isEn ? 'Occupancy' : 'Okupansi' }}</div>
                    <div class="text-[11px] text-slate-500 font-mono-num">{{ $fo['occupied'] ?? 0 }}/{{ $fo['available'] ?? 0 }} {{ $isEn ? 'rooms' : 'kamar' }}</div>
                </div>
                <div class="flex flex-col items-center gap-1">
                    <div class="relative w-full h-44">
                        <canvas id="gm-chart-fnb-mix" data-values="{{ json_encode([round($foodRev), round($bevRev)]) }}"></canvas>
                    </div>
                    <div class="text-2xl font-heading font-extrabold font-mono-num text-navy leading-none">{{ $rp($foodRev + $bevRev) }}</div>
                    <div class="text-xs font-semibold text-slate-600">{{ $isEn ? 'F&B Revenue' : 'Pendapatan F&B' }}</div>
                    <div class="flex items-center gap-3 text-[11px] text-slate-500 font-mono-num">
                        <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded-full" style="background:#F04E30"></span>Food {{ ($foodRev + $bevRev) > 0 ? round($foodRev / ($foodRev + $bevRev) * 100) : 0 }}%</span>
                        <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded-full" style="background:#C5A059"></span>Bev {{ ($foodRev + $bevRev) > 0 ? round($bevRev / ($foodRev + $bevRev) * 100) : 0 }}%</span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Kepatuhan departemen + kamar HK + hasil bisnis -->
    <section class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="lg:col-span-7 {{ $card }} overflow-hidden flex flex-col min-w-0">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-2">
                <div class="flex items-start gap-3">
                    <span class="w-9 h-9 rounded-xl bg-navy/8 text-navy flex items-center justify-center shrink-0">{!! $svg('doc') !!}</span>
                    <div>
                        <h3 class="text-base font-heading font-bold text-navy">
                            {{ $isEn ? '7-Department Reporting Compliance Matrix' : 'Matriks Kepatuhan Laporan 7 Departemen' }}
                        </h3>
                        <p class="text-xs text-slate-500">{{ $isEn ? 'Latest report per department (WITA)' : 'Laporan terbaru tiap departemen (WITA)' }}</p>
                    </div>
                </div>
                <button type="button" onclick="switchWorkspaceTab('reports')" class="text-xs font-semibold text-teal hover:underline shrink-0 cursor-pointer">
                    {{ $isEn ? 'View All' : 'Semua' }} &rarr;
                </button>
            </div>
            <ul class="divide-y divide-slate-100">
                @foreach ($matrix as $entry)
                    @php
                        /** @var \App\Models\Department $dept */
                        $dept = $entry['department'];
                        /** @var \App\Models\DepartmentReport|null $latest */
                        $latest = $entry['latest'];
                        [$badgeClass, $badgeLabel] = $latest
                            ? ($statusBadgeMap[$latest->status] ?? ['bg-slate-100 text-slate-700 border-slate-200', ucfirst($latest->status)])
                            : ['bg-slate-50 text-slate-500 border-slate-200', $isEn ? 'None' : 'Belum Ada'];
                    @endphp
                    <li class="px-5 py-3 flex items-center gap-4 hover:bg-slate-50/70 transition">
                        <span class="w-11 shrink-0 text-center py-1 rounded-md bg-navy text-white font-mono-num text-[11px] font-bold">{{ $dept->code }}</span>
                        <div class="min-w-0 grow">
                            <div class="text-sm font-semibold text-navy truncate">{{ $dept->localizedName($locale) }}</div>
                            @if ($latest)
                                <button type="button" onclick="openReportDetail({{ $latest->id }})" class="block max-w-full text-left text-xs text-slate-500 hover:text-teal truncate cursor-pointer" title="{{ $latest->title }} · {{ $latest->report_code }}">
                                    {{ $latest->title }}
                                </button>
                            @else
                                <span class="text-xs text-slate-400 italic">{{ $isEn ? 'No submission yet' : 'Belum ada laporan' }}</span>
                            @endif
                        </div>
                        <span class="hidden sm:block shrink-0 text-[11px] font-mono-num text-slate-400" title="{{ $entry['latest_wita'] ?? '' }}">
                            {{ $latest ? $latest->updated_at?->copy()->timezone('Asia/Makassar')->format('d M, H:i') : '-' }}
                        </span>
                        <span class="shrink-0 w-28 text-center px-2 py-0.5 rounded-full text-[11px] font-semibold border {{ $badgeClass }}">{{ $badgeLabel }}</span>
                    </li>
                @endforeach
            </ul>
        </div>

        <div class="lg:col-span-5 flex flex-col gap-5">
            <div class="{{ $card }} p-5 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-start gap-3">
                        <span class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center shrink-0">{!! $svg('hk') !!}</span>
                        <div>
                            <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Housekeeping Room Status Mix' : 'Komposisi Status Kamar Housekeeping' }}</h3>
                            <p class="text-xs text-slate-500">{{ $isEn ? 'VC, OC, VD & OOO distribution' : 'Distribusi kamar VC, OC, VD, dan OOO' }}</p>
                        </div>
                    </div>
                    @if (!empty($hk['report_id']))
                        <button type="button" onclick="openReportDetail({{ $hk['report_id'] }})" class="text-xs font-semibold text-teal hover:underline cursor-pointer">Detail &rarr;</button>
                    @endif
                </div>
                <div class="relative h-48 w-full">
                    <canvas id="gm-chart-hk-rooms"></canvas>
                </div>
            </div>

            <div class="{{ $card }} flex-1 flex flex-col">
                <div class="px-5 pt-5 pb-3 flex items-center justify-between gap-2">
                    <div class="flex items-start gap-3">
                        <span class="w-9 h-9 rounded-xl bg-amber-50 text-amber-700 flex items-center justify-center shrink-0">{!! $svg('briefcase') !!}</span>
                        <div>
                            <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Business, Sales & HR Results' : 'Ringkasan Hasil Bisnis & SDM' }}</h3>
                            <p class="text-xs text-slate-500">{{ $isEn ? 'Finance, MICE pipeline & attendance' : 'Finance, pipeline MICE & kehadiran' }}</p>
                        </div>
                    </div>
                    <button type="button" onclick="switchWorkspaceTab('reports')" class="text-xs font-semibold text-teal hover:underline cursor-pointer">
                        {{ $isEn ? 'Reports' : 'Laporan' }} &rarr;
                    </button>
                </div>
                @php
                    $biz = [
                        ['cash', 'bg-cyan-50 text-teal', 'Finance', ($fin['variance'] ?? 0) == 0 ? ($isEn ? 'No variance' : 'Tanpa selisih') : 'Var Rp '.number_format((float) $fin['variance'], 0, ',', '.'), $rp($fin['gross_amount'] ?? 0)],
                        ['briefcase', 'bg-amber-50 text-amber-700', 'Sales MICE', number_format((int) ($sls['room_nights'] ?? 0), 0, ',', '.').' room nights', $rp($sls['est_revenue'] ?? 0)],
                        ['users', 'bg-emerald-50 text-emerald-700', $isEn ? 'HR Attendance' : 'Kehadiran SDM', ($hr['present'] ?? 0).'/'.($hr['scheduled'] ?? 0).' '.($isEn ? 'staff' : 'staf'), number_format((float) ($hr['attendance_pct'] ?? 0), 1).'%'],
                    ];
                @endphp
                <dl class="divide-y divide-slate-100 border-t border-slate-100 flex-1 flex flex-col">
                    @foreach ($biz as [$ic, $tile, $label, $sub, $value])
                        <div class="flex-1 px-5 py-3 flex items-center gap-3">
                            <span class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 {{ $tile }}">{!! $svg($ic, 'w-4 h-4') !!}</span>
                            <div class="grow min-w-0">
                                <dt class="text-sm font-semibold text-navy">{{ $label }}</dt>
                                <dd class="text-xs text-slate-500">{{ $sub }}</dd>
                            </div>
                            <dd class="text-lg font-heading font-extrabold font-mono-num text-navy">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        </div>
    </section>
</div>
