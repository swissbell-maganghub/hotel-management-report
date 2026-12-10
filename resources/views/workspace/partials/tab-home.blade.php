@php
    // Main Navigation: shortcut bulat ke departemen dan fitur yang boleh dibuka pengguna ini.
    $isEn = ($locale ?? 'id') === 'en';
    $witaNow = now()->timezone('Asia/Makassar');
    $hour = (int) $witaNow->format('G');
    $greeting = $isEn
        ? ($hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening'))
        : ($hour < 11 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat siang' : ($hour < 18 ? 'Selamat sore' : 'Selamat malam')));

    // Ikon Phosphor duotone (MIT) di public/images/nav, disisipkan inline supaya warna kedua lapisannya diatur CSS.

    // Fitur = alat & modul sistem di luar laporan departemen (Reports/POMEC/Wastage/Receiving ada di area Departemen).
    $navTabs = collect($navGroups ?? [])->pluck('tabs')->flatten()->all();
    $featureCandidates = $user->canViewExecutiveDashboard()
        ? ['dashboard', 'executive', 'regional', 'whatsapp', 'online', 'topology', 'admin', 'audit', 'chatbot']
        : ['dashboard', 'executive', 'reports', 'regional', 'whatsapp', 'online', 'pomec', 'wastage', 'lost_breakage', 'drr', 'receiving', 'rs', 'topology', 'admin', 'audit', 'chatbot'];
    $featureTabs = array_values(array_intersect($featureCandidates, $navTabs));

    $homeDepts = $accessibleDepts ?? collect();
    $featureHints = [
        'dashboard' => $user->canViewExecutiveDashboard() ? ($isEn ? 'System health' : 'Kesehatan sistem') : ($isEn ? 'My tasks' : 'Tugas saya'),
        'executive' => $isEn ? 'Hotel KPIs' : 'KPI hotel',
        'reports' => $isEn ? 'All departments' : 'Semua departemen',
        'regional' => $isEn ? 'Regional summary' : 'Rekap regional',
        'whatsapp' => $isEn ? 'WhatsApp channel' : 'Channel WhatsApp',
        'online' => $isEn ? 'OTA sync' : 'Sinkron OTA',
        'pomec' => $isEn ? 'Utilities' : 'Utilitas',
        'wastage' => 'Food waste',
        'lost_breakage' => $isEn ? 'Lost & broken items' : 'Barang hilang & pecah',
        'receiving' => $isEn ? 'Goods received' : 'Penerimaan barang',
        'drr' => $isEn ? 'Daily revenue (DRR)' : 'Pendapatan harian (DRR)',
        'rs' => $isEn ? 'Room statistics (RS)' : 'Statistik kamar (RS)',
        'topology' => $isEn ? 'Infrastructure' : 'Infrastruktur',
        'admin' => $isEn ? 'Accounts & backup' : 'Akun & backup',
        'audit' => $isEn ? 'Activity log' : 'Log aktivitas',
        'chatbot' => $isEn ? 'AI assistant' : 'Asisten AI',
    ];

    // Caption pendek di irisan dial; nama lengkap tampil di "layar" dial saat disorot.
    $featureCaptions = [
        'dashboard' => $user->canViewExecutiveDashboard() ? 'Overview' : ($isEn ? 'Tasks' : 'Tugas'),
        'executive' => 'Executive',
        'reports' => $isEn ? 'Reports' : 'Laporan',
        'regional' => $isEn ? 'Regional' : 'Regional',
        'whatsapp' => 'WhatsApp',
        'online' => $isEn ? 'Online' : 'Online',
        'pomec' => 'POMEC',
        'wastage' => 'Wastage',
        'lost_breakage' => 'L&B',
        'receiving' => 'Receiving',
        'drr' => 'DRR',
        'rs' => 'Room Stat',
        'topology' => 'Topology',
        'admin' => 'Users',
        'audit' => 'Audit',
        'chatbot' => 'Chatbot',
    ];
    $featureItem = fn (string $tabKey) => [
        'key' => $tabKey,
        'caption' => $featureCaptions[$tabKey] ?? $tabKey,
        'label' => $tabLabels[$tabKey] ?? $tabKey,
        'hint' => $featureHints[$tabKey] ?? '',
        'badge' => 0,
        'onclick' => $tabKey === 'reports' ? "selectReportDepartment('')" : "openDeptModule('{$tabKey}')",
    ];

    $deptModuleMap = [
        'ENG' => 'pomec',
        'FNB' => 'wastage',
        'FIN' => 'receiving',
    ];
    $deptItems = $homeDepts->map(function ($dept) use ($reports, $needsMyAction, $locale, $isEn, $deptModuleMap, $allowedTabs, $featureItem, $user) {
        $deptReports = $reports->where('department_id', $dept->id);
        $reportCount = $deptReports->count().' '.($isEn ? \Illuminate\Support\Str::plural('report', $deptReports->count()) : 'laporan');
        $actionCount = $deptReports->filter($needsMyAction)->count();
        // Nama ID di data departemen berupa singkatan (FO, HK, F&B); dial selalu memakai nama lengkap.
        $fullName = $dept->name_en ?: $dept->localizedName($locale);
        $modKey = $deptModuleMap[$dept->code] ?? null;
        $sub = ($user->canViewExecutiveDashboard() && $modKey && in_array($modKey, $allowedTabs ?? [], true))
            ? $featureItem($modKey)
            : null;
        // Saat irisan dibagi 2 (luar = departemen, dalam = sub-modul), caption departemen dibuat ringkas 1 baris agar tidak terpotong.
        $caption = $sub && $dept->code === 'FNB' ? 'F&B' : $fullName;

        return [
            'key' => $dept->code,
            'caption' => $caption,
            'label' => $fullName,
            'hint' => $reportCount.($actionCount > 0 ? ' · '.$actionCount.' '.($isEn ? ($actionCount === 1 ? 'needs your action' : 'need your action') : 'perlu tindakan Anda') : ''),
            'badge' => $actionCount,
            'onclick' => "selectReportDepartment('".e($dept->code)."')",
            'sub' => $sub,
        ];
    })->values()->all();

    // Ringkasan operasional di header (zona waktu hotel, WITA).
    $submittedToday = $reports->filter(fn ($r) => $r->submitted_at?->timezone('Asia/Makassar')->isSameDay($witaNow))->count();
    $lastSubmittedAt = $reports->pluck('submitted_at')->filter()->max();
    $headerStats = [
        ['label' => $isEn ? 'Submitted today' : 'Masuk hari ini', 'count' => $submittedToday],
        ['label' => $isEn ? 'Awaiting approval' : 'Menunggu persetujuan', 'count' => $pendingReviewCount + $awaitingGmCount],
        ['label' => $isEn ? 'Need your action' : 'Perlu tindakan Anda', 'count' => $actionBadgeCount, 'onclick' => "switchWorkspaceTab('reports')"],
        ['label' => $isEn ? 'Last submission' : 'Kiriman terakhir', 'text' => $lastSubmittedAt ? $lastSubmittedAt->locale($locale)->diffForHumans(['parts' => 1]) : '—'],
    ];

    // Tombol tengah: dial departemen = Executive Dashboard (atau dashboard peran), dial fitur = tab utama berikutnya.
    $remainingTabs = $featureTabs;
    $takeCenter = function (array $candidates) use (&$remainingTabs) {
        foreach ($candidates as $tab) {
            if (in_array($tab, $remainingTabs, true)) {
                $remainingTabs = array_values(array_diff($remainingTabs, [$tab]));

                return $tab;
            }
        }

        return null;
    };
    $deptCenter = $takeCenter(['executive', 'dashboard']);
    $featureCenter = $takeCenter(['dashboard', 'reports']);

    $dials = array_values(array_filter([
        [
            'id' => 'departments',
            'title' => $isEn ? 'Departments' : 'Departemen',
            'subtitle' => $isEn ? 'Choose a department, or open the dashboard in the center' : 'Pilih departemen, atau buka dashboard di tengah',
            'center' => $deptCenter ? $featureItem($deptCenter) : null,
            'items' => $deptItems,
        ],
        [
            'id' => 'features',
            'title' => $isEn ? 'Features' : 'Fitur',
            'subtitle' => $isEn ? 'Tools and modules you can open' : 'Alat dan modul yang bisa Anda buka',
            'center' => $featureCenter ? $featureItem($featureCenter) : null,
            'items' => array_map($featureItem, $remainingTabs),
        ],
    ], fn ($dial) => $dial['items'] !== []));

    /**
     * Geometri irisan cincin dial (persen dari kotak dial): clip-path, posisi ikon, dan arah dorong saat hover.
     * Mendukung radius khusus ($inner, $outer) untuk irisan terbelah dua (departemen + sub-modulnya).
     *
     * @return array{clip: string, x: float, y: float, dx: float, dy: float, angle: float}
     */
    $dialSegment = function (int $index, int $count, float $inner = 23, float $outer = 49.5): array {
        $gap = $count > 1 ? 0.7 : 0.4;
        $span = 360 / $count;
        $start = -90 + $index * $span + $gap;
        $end = -90 + ($index + 1) * $span - $gap;
        $steps = max(3, (int) ceil(($end - $start) / 9));
        $point = fn (float $radius, float $deg) => round(50 + $radius * cos(deg2rad($deg)), 2).'% '.round(50 + $radius * sin(deg2rad($deg)), 2).'%';
        $points = [];
        for ($k = 0; $k <= $steps; $k++) {
            $points[] = $point($outer, $start + ($end - $start) * $k / $steps);
        }
        for ($k = $steps; $k >= 0; $k--) {
            $points[] = $point($inner, $start + ($end - $start) * $k / $steps);
        }
        $mid = deg2rad(($start + $end) / 2);

        return [
            'clip' => 'polygon('.implode(', ', $points).')',
            'x' => round(50 + ($inner + $outer) / 2 * cos($mid), 2),
            'y' => round(49.6 + ($inner + $outer) / 2 * sin($mid), 2),
            'dx' => round(4 * cos($mid), 2),
            'dy' => round(4 * sin($mid), 2),
            'angle' => round(($index + 0.5) * $span, 2),
        ];
    };

    $card = 'bg-white border border-slate-200/80 rounded-2xl shadow-[0_1px_3px_rgba(15,23,42,0.05)]';
    // Departemen baru yang belum punya ikon sendiri memakai ikon gedung.
    $fullLabel = fn (array $item) => $item['label'].($item['hint'] ? ' · '.$item['hint'] : '');
@endphp

{{-- main-nav-intro: kartu disembunyikan CSS sampai GSAP mengambil alih, supaya UI tidak tampil penuh dulu. --}}
<div class="space-y-5 main-nav-intro" data-main-nav>
    <!-- Header ringkas: sapaan + ringkasan angka operasional -->
    <section class="{{ $card }} px-6 py-3.5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5" data-mn-card>
        <div class="space-y-1">
            <h2 class="text-2xl font-heading font-extrabold text-navy" data-mn-line>{{ $greeting }}, {{ $user->name }}</h2>
            <p class="text-sm text-slate-500" data-mn-line>
                {{ $user->roleLabel($locale) }} ·
                @unless ($user->hasFullAccess())
                    {{ $user->scopeLabel($locale) }} ·
                @endunless
                <span class="font-mono-num" data-wita-clock>{{ $witaNow->format('D, d M Y • H:i:s') }} WITA</span>
            </p>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 shrink-0">
            @foreach ($headerStats as $stat)
                @php
                    $statAction = $stat['onclick'] ?? null;
                    $isAlert = $statAction && $stat['count'] > 0;
                    $statTag = $statAction ? 'button' : 'div';
                @endphp
                <{{ $statTag }} @if ($statAction) type="button" onclick="{!! $statAction !!}" @endif class="main-nav-stat {{ $isAlert ? 'main-nav-stat--alert' : '' }} {{ $statAction ? 'main-nav-stat--link' : '' }}" data-mn-stat>
                    @isset($stat['count'])
                        <span class="main-nav-stat__value font-mono-num" data-mn-count="{{ $stat['count'] }}">{{ $stat['count'] }}</span>
                    @else
                        <span class="main-nav-stat__value main-nav-stat__value--text">{{ $stat['text'] }}</span>
                    @endisset
                    <span class="main-nav-stat__label">{{ $stat['label'] }}@if ($statAction) &rarr;@endif</span>
                </{{ $statTag }}>
            @endforeach
        </div>
    </section>

    <section class="grid grid-cols-1 {{ count($dials) > 1 ? 'xl:grid-cols-2' : '' }} gap-5">
        @foreach ($dials as $dial)
            <div class="{{ $card }} px-5 py-4 sm:px-7 flex flex-col items-center gap-3" data-dial data-mn-card>
                <div class="w-full flex items-start justify-between gap-3" data-mn-line>
                    <div class="min-w-0">
                        <h3 class="text-base font-heading font-bold text-navy">{{ $dial['title'] }}</h3>
                        {{-- Subjudul = "layar" remote: berganti ke detail tombol yang disorot (main-nav.js). --}}
                        <p class="text-xs text-slate-500 truncate" data-dial-readout data-default="{{ $dial['subtitle'] }}">{{ $dial['subtitle'] }}</p>
                    </div>
                    <div class="flex items-center gap-3 shrink-0">
                        @if (collect($dial['items'])->sum('badge') > 0)
                            <span class="inline-flex items-center gap-1.5 text-2xs font-medium text-slate-500">
                                <span class="w-2 h-2 rounded-full bg-[#E0452A]"></span>{{ $isEn ? 'Needs your action' : 'Perlu tindakan Anda' }}
                            </span>
                        @endif
                        @if (($dial['id'] ?? '') === 'departments' && in_array('reports', $allowedTabs, true))
                            <button type="button" onclick="openReportsMenu()" class="text-xs font-semibold text-teal hover:underline cursor-pointer">
                                {{ $isEn ? 'All Reports' : 'Semua Laporan' }} &rarr;
                            </button>
                        @endif
                    </div>
                </div>

                {{-- Dial seperti tombol arah remote: irisan cincin = shortcut, tombol tengah = dashboard. --}}
                <div class="main-nav-dial">
                    <span class="main-nav-dial__base" aria-hidden="true"></span>
                    {{-- Penunjuk di tepi cincin: diputar GSAP ke irisan yang disorot. --}}
                    <span class="main-nav-dial__pointer" aria-hidden="true" data-dial-pointer></span>
                    @foreach ($dial['items'] as $item)
                        @php
                            $sub = $item['sub'] ?? null;
                            $seg = $sub
                                ? $dialSegment($loop->index, count($dial['items']), 36.8, 49.5)
                                : $dialSegment($loop->index, count($dial['items']));
                        @endphp
                        {{-- Warna lembut per irisan (bukan merah/oranye: itu warna brand & masalah); sub-modul mewarisi warna departemennya. --}}
                        <span class="main-nav-dial__wrap" style="--i: {{ $loop->index }}; --seg-hue: {{ ['#3B82F6', '#10B981', '#F59E0B', '#8B5CF6', '#14B8A6', '#EC4899', '#0EA5E9', '#84CC16'][$loop->index % 8] }};">
                            <button type="button" class="main-nav-dial__seg {{ $sub ? 'main-nav-dial__seg--half' : '' }}"
                                style="clip-path: {{ $seg['clip'] }};" data-dx="{{ $seg['dx'] }}" data-dy="{{ $seg['dy'] }}" data-angle="{{ $seg['angle'] }}"
                                onclick="{!! $item['onclick'] !!}" aria-label="{{ $fullLabel($item) }}" data-dial-label="{{ $fullLabel($item) }}">
                                <span class="main-nav-dial__icon {{ $sub ? 'main-nav-dial__icon--half' : '' }}" style="left: {{ $seg['x'] }}%; top: {{ $seg['y'] }}%;">
                                    <span class="main-nav-dial__chip" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $item['key'], 'threeD' => true])</span>
                                    <span class="main-nav-dial__caption">{{ $item['caption'] }}</span>
                                    @if ($item['badge'] > 0)
                                        {{-- Kuadran kanan atas: badge pindah ke kiri chip supaya tidak terpotong tepi luar irisan. --}}
                                        <span class="main-nav-dial__badge {{ $seg['angle'] < 90 ? 'main-nav-dial__badge--start' : '' }} font-mono-num">{{ $item['badge'] }}</span>
                                    @endif
                                </span>
                            </button>
                            @if ($sub)
                                @php $subSeg = $dialSegment($loop->index, count($dial['items']), 23, 35.7); @endphp
                                <button type="button" class="main-nav-dial__seg main-nav-dial__seg--half main-nav-dial__seg--sub"
                                    style="clip-path: {{ $subSeg['clip'] }};" data-dx="{{ round($subSeg['dx'] * 0.6, 2) }}" data-dy="{{ round($subSeg['dy'] * 0.6, 2) }}" data-angle="{{ $subSeg['angle'] }}"
                                    onclick="{!! $sub['onclick'] !!}" aria-label="{{ $fullLabel($sub) }}" data-dial-label="{{ $fullLabel($sub) }}">
                                    <span class="main-nav-dial__icon main-nav-dial__icon--half" style="left: {{ $subSeg['x'] }}%; top: {{ $subSeg['y'] }}%;">
                                        <span class="main-nav-dial__chip" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $sub['key'], 'threeD' => true])</span>
                                        <span class="main-nav-dial__caption">{{ $sub['caption'] }}</span>
                                    </span>
                                </button>
                            @endif
                        </span>
                    @endforeach

                    @if ($dial['center'])
                        <button type="button" class="main-nav-dial__center"
                            onclick="{!! $dial['center']['onclick'] !!}" aria-label="{{ $fullLabel($dial['center']) }}" data-dial-label="{{ $fullLabel($dial['center']) }}">
                            <span class="main-nav-dial__center-icon" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $dial['center']['key'], 'threeD' => true])</span>
                            <span class="main-nav-dial__center-label">{{ $dial['center']['label'] }}</span>
                        </button>
                    @endif
                </div>
            </div>
        @endforeach
    </section>
</div>
