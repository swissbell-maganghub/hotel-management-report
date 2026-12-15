@php
    $isEn = ($locale ?? 'id') === 'en';
    $witaNow = now()->timezone('Asia/Makassar');
    $dateLocale = $isEn ? 'en' : 'id';
    $monthName = $witaNow->copy()->locale($dateLocale)->translatedFormat('F');
    $hour = (int) $witaNow->format('G');
    $greeting = $isEn
        ? ($hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening'))
        : ($hour < 11 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat siang' : ($hour < 18 ? 'Selamat sore' : 'Selamat malam')));

    // Antrean persetujuan GM: sudah disetujui HOD, belum final.
    $canApprove = $user->canApproveAsGm();
    $gmQueue = $reports->where('status', 'reviewed')->sortBy('reviewed_at')->values();

    $matrix = $departmentMatrix ?? collect();
    $missing = $matrix->reject(fn ($row) => $row['reported_this_month']);

    $num = fn ($value, int $decimals = 0) => number_format((float) $value, $decimals, $isEn ? '.' : ',', $isEn ? ',' : '.');
    $jt = fn ($value) => $num((float) $value / 1000000).' Jt';
    $shortDate = fn ($date) => \Illuminate\Support\Carbon::parse($date)->locale($dateLocale)->translatedFormat('d M');

    // Warna brand: teal = baik/utama, oranye Swiss-Belhotel = menunggu, abu = netral, merah tua hanya untuk masalah.
    $teal = '#1E6B7B';
    $orange = '#EF4E31';
    $slate = '#94A3B8';
    $red = '#9F1239';

    // Asal angka tiap departemen: laporan sumbernya, barisnya, dan umur datanya (data lama tidak terbaca sebagai hari ini).
    $reportById = $reports->keyBy('id');
    $today = \Illuminate\Support\Carbon::parse($witaNow->toDateString());
    $sourceOf = function (string $key) use ($hotelPulse, $reportById, $today, $shortDate, $isEn): array {
        $report = $reportById->get($hotelPulse[$key]['report_id'] ?? 0);
        if (! $report?->period_date) {
            return ['id' => null, 'rows' => collect(), 'text' => $isEn ? 'No data yet' : 'Belum ada data', 'stale' => false];
        }
        $age = (int) \Illuminate\Support\Carbon::parse($report->period_date->toDateString())->diffInDays($today);
        // ponytail: laporan harian wajar H-1; kalau nanti ada yang mingguan, ambangnya per template.
        $stale = $age > 1;
        $unsent = ['draft' => 'draft', 'returned' => $isEn ? 'returned' : 'dikembalikan'][$report->status] ?? null;

        return [
            'id' => $report->id,
            'rows' => collect($report->rows_data ?? []),
            'text' => $shortDate($report->period_date->toDateString())
                .($stale ? ' · '.$age.($isEn ? ' days ago' : ' hari lalu') : '')
                .($unsent ? ' · '.$unsent : ''),
            'stale' => $stale || $unsent,
        ];
    };

    // Kategori terbesar (maks. 3) + "Lainnya", dari baris laporan: [label, nilai, warna, tooltip].
    $topParts = function ($rows, string $groupKey, string $valueKey) use ($teal, $orange, $slate, $jt, $isEn): array {
        $totals = $rows->groupBy($groupKey)->map(fn ($group) => (float) $group->sum($valueKey))->sortDesc();
        $parts = $totals->take(3);
        if ($totals->count() > 3) {
            $parts[$isEn ? 'Other' : 'Lainnya'] = $totals->slice(3)->sum();
        }
        $colors = [$teal, $orange, $slate, '#CBD5E1'];

        return $parts->keys()->map(fn ($label, $i) => [$label, $parts[$label], $colors[$i], $label.': Rp '.$jt($parts[$label])])->all();
    };

    $fo = $hotelPulse['fo'] ?? [];
    $fnb = $hotelPulse['fnb'] ?? [];
    $hk = $hotelPulse['hk'] ?? [];
    $fin = $hotelPulse['fin'] ?? [];
    $sls = $hotelPulse['sls'] ?? [];
    $hr = $hotelPulse['hr'] ?? [];

    $sources = collect(['FO' => 'fo', 'HK' => 'hk', 'FNB' => 'fnb', 'HR' => 'hr', 'ENG' => 'eng', 'FIN' => 'fin', 'SLS' => 'sls'])->map($sourceOf);
    $engRows = $sources['ENG']['rows'];
    $engNormal = $engRows->where('condition', 'Normal')->count();
    $engCount = fn (string $condition) => $engRows->where('condition', $condition)->count();

    // Per departemen: [arti angka, angka di tengah donat, potongan donat]. Urutan array = urutan kartu.
    $charts = [
        'FO' => [$isEn ? 'Occupancy' : 'Okupansi', $num($fo['occupancy_pct'] ?? 0).'%', [
            [$isEn ? 'Occupied' : 'Terisi', $fo['occupied'] ?? 0, $teal, ($fo['occupied'] ?? 0).' '.($isEn ? 'rooms occupied' : 'kamar terisi')],
            [$isEn ? 'Vacant' : 'Kosong', max(0, ($fo['available'] ?? 0) - ($fo['occupied'] ?? 0)), null, max(0, ($fo['available'] ?? 0) - ($fo['occupied'] ?? 0)).' '.($isEn ? 'rooms vacant' : 'kamar kosong')],
        ]],
        'HK' => [$isEn ? 'Rooms ready' : 'Kamar siap', $num($hk['ready_pct'] ?? 0).'%', [
            [$isEn ? 'Ready' : 'Siap', ($hk['vc'] ?? 0) + ($hk['oc'] ?? 0), $teal, (($hk['vc'] ?? 0) + ($hk['oc'] ?? 0)).' '.($isEn ? 'rooms ready' : 'kamar siap')],
            [$isEn ? 'Dirty' : 'Kotor', $hk['vd'] ?? 0, $orange, ($hk['vd'] ?? 0).' '.($isEn ? 'rooms dirty' : 'kamar kotor')],
            [$isEn ? 'Out of order' : 'Rusak', $hk['ooo'] ?? 0, $red, ($hk['ooo'] ?? 0).' '.($isEn ? 'rooms out of order' : 'kamar out of order')],
        ]],
        'FNB' => [$isEn ? 'Revenue' : 'Pendapatan', $jt($fnb['total_rev'] ?? 0), [
            [$isEn ? 'Food' : 'Makanan', $fnb['food_rev'] ?? 0, $teal, ($isEn ? 'Food' : 'Makanan').': Rp '.$jt($fnb['food_rev'] ?? 0)],
            [$isEn ? 'Beverage' : 'Minuman', $fnb['bev_rev'] ?? 0, $orange, ($isEn ? 'Beverage' : 'Minuman').': Rp '.$jt($fnb['bev_rev'] ?? 0)],
        ]],
        'HR' => [$isEn ? 'Attendance' : 'Kehadiran', $num($hr['attendance_pct'] ?? 0).'%', [
            [$isEn ? 'Present' : 'Hadir', $hr['present'] ?? 0, $teal, ($hr['present'] ?? 0).' '.($isEn ? 'staff present' : 'staf hadir')],
            [$isEn ? 'Absent' : 'Tidak hadir', max(0, ($hr['scheduled'] ?? 0) - ($hr['present'] ?? 0)), $orange, max(0, ($hr['scheduled'] ?? 0) - ($hr['present'] ?? 0)).' '.($isEn ? 'staff absent' : 'staf tidak hadir')],
        ]],
        'ENG' => [$isEn ? 'Equipment normal' : 'Alat normal', ($engRows->count() ? $num($engNormal / $engRows->count() * 100) : 0).'%', [
            ['Normal', $engNormal, $teal, $engNormal.' unit normal'],
            [$isEn ? 'Needs repair' : 'Perlu perbaikan', $engCount('Need Repair'), $orange, $engCount('Need Repair').' unit '.($isEn ? 'need repair' : 'perlu perbaikan')],
            [$isEn ? 'Critical' : 'Kritis', $engCount('Critical'), $red, $engCount('Critical').' unit '.($isEn ? 'critical' : 'kritis')],
        ]],
        'FIN' => [$isEn ? 'Cash received' : 'Kas masuk', $jt($fin['gross_amount'] ?? 0), $topParts($sources['FIN']['rows'], 'channel', 'gross_amount')],
        'SLS' => [$isEn ? 'Sales pipeline' : 'Pipeline sales', $jt($sls['est_revenue'] ?? 0), $topParts($sources['SLS']['rows'], 'stage', 'est_revenue')],
    ];

    // Data pie 3D untuk workspace.js (grafik 3D); warna null = bagian kosong, ikut tema.
    // Modul departemen yang bisa dibuka dari kartu; departemen lain tidak punya halaman sendiri.
    $deptModule = array_intersect(['ENG' => 'pomec', 'FNB' => 'wastage', 'FIN' => 'receiving'], $allowedTabs);

    $donutSpec = fn (array $parts, ?int $reportId, ?string $tab) => json_encode([
        'type' => 'pie',
        'labels' => array_column($parts, 0),
        'values' => array_column($parts, 1),
        'colors' => array_column($parts, 2),
        'tips' => array_column($parts, 3),
        'report' => $reportId,
        'tab' => $tab,
    ]);

    // Laporan 6 bulan terakhir per departemen; warna = status yang paling perlu perhatian di bulan itu.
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

    // Tren harian 30 titik terakhir untuk modul yang tidak punya laporan di kartu departemen.
    $trends = [
        [
            'tab' => 'wastage',
            'title' => 'Wastage F&B',
            'unit' => $isEn ? 'kg per day' : 'kg per hari',
            'color' => $orange,
            'points' => collect($wastageRecordsPayload ?? [])->groupBy('reading_date')->map(fn ($day) => $day->sum('total_kg'))->sortKeys()->take(-30),
            'tip' => fn ($value) => $num($value, 1).' kg',
        ],
        [
            'tab' => 'receiving',
            'title' => $isEn ? 'Goods Receiving' : 'Penerimaan Barang',
            'unit' => $isEn ? 'value per day' : 'nilai per hari',
            'color' => $teal,
            'points' => collect($receivingDocumentsPayload ?? [])->groupBy('doc_date')->map(fn ($day) => $day->sum('subtotal'))->sortKeys()->take(-30),
            'tip' => fn ($value) => 'Rp '.$num($value),
        ],
    ];

    $card = 'bg-white border border-slate-200/80 rounded-2xl min-w-0 shadow-[0_6px_18px_-10px_rgba(15,41,66,0.28)]';
    $btn = 'exec-no-print inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold transition cursor-pointer';
    $chip = 'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-semibold';
    $cardChip = 'inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-2xs font-semibold shrink-0';
    $ico = fn (string $key, string $size = '') => '<span class="nav-ico '.$size.'" aria-hidden="true">'.view('workspace.partials.nav-icon', ['key' => $key, 'user' => $user])->render().'</span>';
    $ico3d = fn (string $key) => '<span class="exec-icon" aria-hidden="true">'.view('workspace.partials.nav-icon', ['key' => $key, 'user' => $user, 'threeD' => true])->render().'</span>';
@endphp

<div class="space-y-7" data-own-kpis>
    <!-- Sapaan & aksi cepat -->
    <section class="flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0 space-y-2">
            <p class="text-xs text-slate-500 flex flex-wrap items-center gap-x-1.5 gap-y-0.5">
                <span class="font-bold uppercase tracking-[0.12em] exec-eyebrow">General Manager Executive View</span>
                <span aria-hidden="true">·</span>
                <span>Swiss-Belhotel Waterfront Makassar</span>
                <span aria-hidden="true">·</span>
                <span id="gm-wita-live-clock" class="font-mono-num" data-wita-clock>{{ $witaNow->locale($locale)->translatedFormat('D, d M Y • H:i:s') }} WITA</span>
            </p>
            <h2 class="text-2xl font-heading font-extrabold text-navy tracking-tight">{{ $greeting }}, {{ $user->name }}</h2>
            <div class="flex flex-wrap items-center gap-2 pt-0.5">
                @if ($canApprove && $gmQueue->isNotEmpty())
                    <a href="#gm-queue" class="{{ $chip }} border-cyan-200 bg-cyan-50 text-teal hover:brightness-95 transition">
                        {!! $ico('shield-check', 'w-3.5 h-3.5') !!}
                        <span><span data-gm-queue-count>{{ $gmQueue->count() }}</span> {{ $isEn ? ($gmQueue->count() === 1 ? 'report awaits your approval' : 'reports await your approval') : 'laporan menunggu persetujuan Anda' }}</span>
                    </a>
                @endif
                @if ($missing->isEmpty())
                    <span class="{{ $chip }} border-emerald-200 bg-emerald-50 text-emerald-700">
                        {!! $ico('check-circle', 'w-3.5 h-3.5') !!}
                        {{ $isEn ? "All departments have reported for {$monthName}" : "Semua departemen sudah lapor {$monthName}" }}
                    </span>
                @else
                    <span class="{{ $chip }} border-amber-200 bg-amber-50 text-amber-800">
                        {!! $ico('warning-circle', 'w-3.5 h-3.5') !!}
                        {{ $isEn ? $missing->count().' of '.$matrix->count()." departments have not reported for {$monthName}" : $missing->count().' dari '.$matrix->count()." departemen belum lapor {$monthName}" }}
                    </span>
                @endif
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            <button type="button" onclick="window.print()" class="{{ $btn }} border border-slate-200 bg-white hover:bg-slate-50 text-navy">{!! $ico('printer', 'w-4 h-4') !!}{{ $isEn ? 'Print' : 'Cetak' }}</button>
        </div>
    </section>

    <!-- Antrean persetujuan GM (dipisah dari grid donat agar fokus dan lega) -->
    <article id="gm-queue" class="{{ $card }} p-4 sm:p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h3 class="flex items-center gap-3 text-base leading-tight font-heading font-bold text-navy">
                {!! $ico3d('shield-check') !!}
                <span>{{ $canApprove ? ($isEn ? 'Awaiting your approval' : 'Menunggu persetujuan Anda') : ($isEn ? 'Awaiting GM approval' : 'Menunggu persetujuan GM') }}</span>
                <span id="gm-queue-count" data-gm-queue-count class="px-2.5 py-0.5 rounded-full text-xs font-mono-num bg-cyan-50 text-teal">{{ $gmQueue->count() }}</span>
            </h3>
            <p id="gm-queue-empty" class="{{ $gmQueue->isEmpty() ? '' : 'hidden' }} text-xs font-medium text-emerald-700">
                {{ $isEn ? 'Nothing is waiting for approval.' : 'Tidak ada yang menunggu persetujuan.' }}
            </p>
        </div>
        @if ($gmQueue->isNotEmpty())
            <ul class="mt-4 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3 max-h-64 overflow-y-auto pr-0.5 empty:hidden print:max-h-none">
                @foreach ($gmQueue as $q)
                    <li data-gm-queue-id="{{ $q->id }}">
                        <button type="button" onclick="openReportDetail({{ $q->id }})" class="w-full h-full p-3 rounded-xl border border-slate-200/90 bg-slate-50/50 text-left hover:bg-slate-50 hover:border-slate-300 transition cursor-pointer flex flex-col justify-between gap-2" title="{{ $q->report_code }}">
                            <span class="flex items-start gap-2 text-sm font-semibold text-navy leading-snug">
                                {!! $ico($q->department?->code ?? 'reports', 'w-4 h-4 mt-0.5') !!}
                                <span class="line-clamp-2">{{ $q->title }}</span>
                            </span>
                            <span class="flex items-center justify-between gap-2 pt-1">
                                <span class="text-xs text-slate-500 truncate">HOD {{ $q->reviewer?->name ?? '-' }}</span>
                                <span class="exec-no-print shrink-0 px-2.5 py-1 rounded-lg exec-brand-btn text-xs font-semibold">{{ $canApprove ? ($isEn ? 'Review' : 'Periksa') : ($isEn ? 'View' : 'Lihat') }}</span>
                            </span>
                        </button>
                    </li>
                @endforeach
            </ul>
        @endif
    </article>

    <!-- [DATA-HUB] Kinerja hotel: hanya angka yang dipasang IT Admin dari Jelajah Data; GM tinggal melihat. -->
    @php
        $figures = $executiveFigures ?? [];
        $canPin = $user->canManageExecutiveFigures();
        // Batang grafik bisa diklik: membuka laporan terbit pada tanggalnya.
        $reportUrl = fn (string $type, array $query = []) => route('pms-report.latest', ['reportType' => $type] + $query);
        $trendSpec = fn (string $type, array $trend, string $color, callable $tip) => json_encode([
            'type' => 'bar',
            'labels' => collect($trend)->pluck('date')->map($shortDate)->values(),
            'values' => collect($trend)->pluck('value')->values(),
            'colors' => [$color],
            'tips' => collect($trend)->pluck('value')->map($tip)->values(),
            'href' => $reportUrl($type),
            'urls' => collect($trend)->map(fn (array $point) => $reportUrl($type, ['date' => $point['date']]))->values(),
        ]);
        // Angka persis seperti di file: uang yang bersen dua desimal, selain itu apa adanya.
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
        // Judul total yang ditulis kapital semua di file ditampilkan wajar, sama seperti Jelajah Data.
        $tidy = fn (string $label) => preg_match('/^(TOTAL|NET|TODAY|YESTERDAY) /', $label) && $label === mb_strtoupper($label)
            ? \Illuminate\Support\Str::title($label)
            : $label;
        $figureStyle = ['DRR' => ['FIN', $teal], 'RS' => ['FO', $orange], 'RECEIVING' => ['receiving', $slate]];
    @endphp
    @if ($figures || $canPin)
        <section class="space-y-4">
            <div class="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Hotel Performance' : 'Kinerja Hotel' }}</h3>
                    <p class="text-xs text-slate-500">{{ $isEn ? 'Latest published data. Tap a card to see its daily history.' : 'Data terbit terbaru. Klik kartu untuk melihat riwayat hariannya.' }}</p>
                </div>
                @if ($canPin)
                    <a href="{{ route('data-explorer', ['pick' => 1]) }}" class="{{ $btn }} border border-slate-200 bg-white hover:bg-slate-50 text-navy">{!! $ico('chart-bar', 'w-4 h-4') !!}{{ $isEn ? 'Set figures' : 'Atur angka' }}</a>
                @endif
            </div>

            @if (! $figures)
                <div class="exec-no-print rounded-xl border border-dashed border-slate-200 px-4 py-8 text-center">
                    <p class="text-xs text-slate-500">{{ $isEn ? 'No figures selected yet. Press "Set figures" to choose what the GM sees here.' : 'Belum ada angka dipasang. Klik "Atur angka" untuk memilih yang dilihat GM di sini.' }}</p>
                </div>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 print:grid-cols-3 gap-5">
                    @foreach ($figures as $figure)
                        @php
                            [$figureIcon, $figureColor] = $figureStyle[$figure['report_type']];
                            $figureLabel = $tidy($figure['label']);
                            $isReceiving = $figure['report_type'] === 'RECEIVING';
                            $source = $figure['report_label'].(! $isReceiving && $figure['section'] !== '' ? ' · '.$figure['section'] : '');
                            $budget = $figure['values']['mtd_budget'] ?? null;
                        @endphp
                        <article class="{{ $card }} relative p-5 flex flex-col" data-figure="{{ $figure['id'] }}">
                            <div class="flex items-start justify-between gap-2.5">
                                <h4 class="flex items-center gap-2.5 min-w-0">
                                    {!! $ico3d($figureIcon) !!}
                                    <span class="min-w-0">
                                        {{-- Judul membentang ke seluruh kartu: klik membuka angka ini di Jelajah Data. --}}
                                        <a href="{{ route('data-explorer', ['m' => $figure['id']]) }}" title="{{ $figureLabel }}" class="block text-sm leading-snug font-heading font-bold text-navy truncate after:absolute after:inset-0 hover:underline">{{ $figureLabel }}</a>
                                        <span class="block text-xs text-slate-500 truncate" title="{{ $source }}">{{ $source }}</span>
                                    </span>
                                </h4>
                                @if ($figure['date'])
                                    <span class="{{ $cardChip }} border-slate-200 bg-slate-50 text-slate-600 font-mono-num">{!! $ico('clock', 'w-3 h-3') !!}<span>{{ $shortDate($figure['date']) }}</span></span>
                                @endif
                            </div>

                            @if ($figure['date'])
                                <div class="mt-3 text-2xl font-heading font-extrabold font-mono-num text-navy leading-none truncate">{{ $figureText($figure['values']['today_val'] ?? null, $figure['unit']) }}</div>
                                <p class="mt-1.5 text-xs text-slate-500">
                                    @if ($isReceiving)
                                        {{ $isEn ? 'Received on this date' : 'Diterima pada tanggal ini' }}
                                    @else
                                        {{ $isEn ? 'Month to date' : 'Bulan berjalan' }}
                                        <span class="font-semibold font-mono-num text-navy">{{ $figureText($figure['values']['mtd_val'] ?? null, $figure['unit']) }}</span>
                                        · {{ $budget > 0 ? 'budget '.$figureText($budget, $figure['unit']) : ($isEn ? 'no budget' : 'tanpa budget') }}
                                    @endif
                                </p>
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

    <!-- Ringkasan Departemen (3 kolom lega di desktop, 4 kolom saat cetak) -->
    <section class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
            <div>
                <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Department Pulse' : 'Ringkasan Departemen' }}</h3>
                <p class="text-xs text-slate-500">{{ $isEn ? 'Latest operational snapshot & 6-month reporting status' : 'Potret operasional terbaru & status laporan 6 bulan terakhir' }}</p>
            </div>
            <ul class="flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-slate-600" aria-label="{{ $isEn ? 'Monthly report colors' : 'Arti warna laporan bulanan' }}">
                @foreach ($states as [$color, $label])
                    <li class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm shrink-0" style="background: {{ $color }}"></span>{{ $label }}</li>
                @endforeach
            </ul>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 print:grid-cols-4 gap-5">
            @foreach ($charts as $code => [$meaning, $center, $parts])
                @php
                    $dept = $matrix->firstWhere('department.code', $code)['department'] ?? null;
                    $source = $sources[$code];
                    $reported = (bool) ($matrix->firstWhere('department.code', $code)['reported_this_month'] ?? false);
                @endphp
                @continue(! $dept)

                <article class="{{ $card }} p-5 flex flex-col">
                    <!-- Kepala kartu: nama departemen & status bulan ini -->
                    <div class="flex items-start justify-between gap-2.5">
                        <h4 class="flex items-center gap-2.5 min-w-0">
                            {!! $ico3d($code) !!}
                            <span class="min-w-0">
                                @if (isset($deptModule[$code]))
                                    <a href="{{ route('workspace.index', ['tab' => $deptModule[$code]]) }}" class="block text-sm leading-snug font-heading font-bold text-navy hover:underline truncate">{{ $dept->name_en }}</a>
                                @else
                                    <span class="block text-sm leading-snug font-heading font-bold text-navy truncate">{{ $dept->name_en }}</span>
                                @endif
                                <span class="block text-xs text-slate-500 truncate">{{ $meaning }}</span>
                            </span>
                        </h4>
                        <span class="{{ $cardChip }} {{ $reported ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-amber-200 bg-amber-50 text-amber-800' }}">
                            {!! $ico($reported ? 'check-circle' : 'warning-circle', 'w-3 h-3') !!}
                            <span>{{ $reported ? ($isEn ? "Reported for {$monthName}" : "Sudah lapor {$monthName}") : ($isEn ? "No {$monthName} report" : "Belum lapor {$monthName}") }}</span>
                        </span>
                    </div>

                    <!-- Angka utama KPI + Pie 3D (tanpa teks menumpuk di atas pie) -->
                    <div class="mt-3 flex items-baseline justify-between gap-2">
                        <span class="text-2xl font-heading font-extrabold font-mono-num text-navy leading-none">{{ $center }}</span>
                        <span class="text-2xs font-medium text-slate-400 truncate">{{ $meaning }}</span>
                    </div>
                    <div class="relative h-44 mt-2">
                        <canvas id="exec-chart-{{ strtolower($code) }}" data-exec-chart="{{ $donutSpec($parts, $source['id'], $deptModule[$code] ?? null) }}" role="img" aria-label="{{ $dept->name_en }}: {{ $meaning }} {{ $center }}"></canvas>
                    </div>
                    <ul class="mt-3 mb-4 flex flex-wrap justify-center content-start gap-x-3.5 gap-y-1 min-h-6">
                        @foreach ($parts as [$label, , $color, $tip])
                            <li class="flex items-center gap-1.5 text-xs text-slate-600" title="{{ $tip }}">
                                <span class="w-2 h-2 rounded-full shrink-0 {{ $color ? '' : 'exec-empty' }}" @if ($color) style="background: {{ $color }}" @endif></span>
                                <span>{{ $label }}</span>
                            </li>
                        @endforeach
                    </ul>

                    <!-- Kaki kartu: sumber data & garis laporan 6 bulan -->
                    <div class="mt-auto pt-3.5 border-t border-slate-100 space-y-2.5">
                        <div class="flex items-center justify-between gap-2 text-2xs">
                            <span class="font-medium text-slate-400">{{ $isEn ? 'Last 6 months' : '6 bulan terakhir' }}</span>
                            <span class="flex items-center gap-1 font-mono-num {{ $source['stale'] ? 'text-amber-700' : 'text-slate-500' }}">
                                {!! $ico('clock', 'w-3 h-3') !!}<span>{{ $source['text'] }}</span>
                            </span>
                        </div>
                        <div class="grid grid-cols-6 gap-1.5">
                            @foreach ($months as $month)
                                @php
                                    $state = $stateOf($byDeptMonth->get($dept->id.'|'.$month->format('Y-m'), collect()));
                                    $monthLabel = $month->translatedFormat('F').': '.($state ? $states[$state][1] : ($isEn ? 'no report' : 'belum ada laporan'));
                                @endphp
                                <div role="img" title="{{ $monthLabel }}" aria-label="{{ $dept->name_en }}, {{ $monthLabel }}"
                                    data-dept-month="{{ $code }} {{ $month->format('Y-m') }}" data-state="{{ $state ?? 'none' }}" class="text-center">
                                    <span class="block h-2.5 rounded-full {{ $state ? '' : 'exec-empty' }}" @if ($state) style="background: {{ $states[$state][0] }}" @endif></span>
                                    <span class="block mt-1 text-2xs text-slate-500">{{ $month->translatedFormat('M') }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    </section>

    <!-- Tren harian: utilitas (Engineering), wastage (F&B), penerimaan barang (Finance) -->
    <section class="space-y-4 pt-1">
        <div>
            <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Daily Operational Trends' : 'Tren Operasional Harian' }}</h3>
            <p class="text-xs text-slate-500">{{ $isEn ? 'Utilities, F&B wastage, and goods receiving over the last 30 days' : 'Utilitas, wastage F&B, dan penerimaan barang 30 hari terakhir' }}</p>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 print:grid-cols-3 gap-5">
            <article class="{{ $card }} p-5">
                <div class="flex items-center gap-3">
                    {!! $ico3d('pomec') !!}
                    <div class="min-w-0">
                        <h4 id="gm-pomec-title" class="text-sm leading-snug font-heading font-bold text-navy">{{ $isEn ? 'Utility Cost' : 'Biaya Utilitas' }}</h4>
                        <p class="text-xs h-4"><span id="gm-pomec-trend"></span></p>
                    </div>
                </div>
                <div class="relative h-56 mt-4">
                    <canvas id="gm-chart-pomec-trend" role="img"></canvas>
                    {{-- Belum ada data sama sekali; ditampilkan workspace.js. --}}
                    <div id="gm-pomec-empty" class="hidden absolute inset-0 flex items-center justify-center text-center rounded-xl border border-dashed border-slate-200">
                        <p class="text-xs font-semibold text-navy">{{ $isEn ? 'No utility data yet' : 'Belum ada data utilitas' }}</p>
                    </div>
                </div>
            </article>

            @foreach ($trends as $trend)
                <article class="{{ $card }} p-5">
                    <div class="flex items-center gap-3">
                        {!! $ico3d($trend['tab']) !!}
                        <div class="min-w-0 grow">
                            <h4 class="text-sm leading-snug font-heading font-bold text-navy">{{ $trend['title'] }}</h4>
                            <p class="text-xs h-4 text-slate-500">{{ $trend['unit'] }}</p>
                        </div>
                        <button type="button" onclick="switchWorkspaceTab('{{ $trend['tab'] }}')" class="exec-no-print self-start text-xs font-semibold text-teal hover:underline shrink-0 cursor-pointer">Detail &rarr;</button>
                    </div>
                    <div class="relative h-56 mt-4">
                        @if ($trend['points']->isEmpty())
                            <p class="absolute inset-0 flex items-center justify-center text-xs text-slate-400">{{ $isEn ? 'No data yet' : 'Belum ada data' }}</p>
                        @else
                            <canvas id="exec-chart-{{ $trend['tab'] }}" role="img" aria-label="{{ $trend['title'] }}, {{ $trend['unit'] }}" data-exec-chart="{{ json_encode([
                                'type' => 'bar',
                                'labels' => $trend['points']->keys()->map($shortDate)->values(),
                                'values' => $trend['points']->values(),
                                'colors' => [$trend['color']],
                                'tips' => $trend['points']->values()->map($trend['tip']),
                                'report' => null,
                                'tab' => $trend['tab'],
                            ]) }}"></canvas>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    </section>
</div>
