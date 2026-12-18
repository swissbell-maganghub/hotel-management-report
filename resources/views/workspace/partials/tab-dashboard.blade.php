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
@endphp

@if ($user->canViewExecutiveDashboard())
    @php
        $topo = $topologySummary ?? ['total' => 0, 'healthy' => 0, 'warning' => 0, 'degraded' => 0, 'last_checked_wita' => null];
        $db = $databaseStats ?? ['connection' => 'SQLITE', 'database' => 'database.sqlite', 'size_human' => '-', 'total_tables' => 0, 'total_rows' => 0];
        $backupCount = count($backupFiles ?? []);
        $latestBackup = ($backupFiles ?? [])[0] ?? null;
        $totalUsersCount = $managedUsers->count();
        $activeUsersCount = $managedUsers->where('is_active', true)->count();
        $activeSessionsCount = $managedUsers->sum('active_sessions_count');
        $delegatedUsersCount = $managedUsers->filter(fn ($u) => $u->is_read_only || ($u->extraPermissions && $u->extraPermissions->isNotEmpty()))->count();
        $activeTemplatesCount = ($allTemplates ?? collect())->where('is_active', true)->count();

        $card = 'bg-white border border-slate-200/80 rounded-2xl shadow-[0_1px_3px_rgba(15,23,42,0.05)]';
        $wita = fn ($dt) => $dt?->copy()->timezone('Asia/Makassar');
        $eyebrow = 'text-2xs font-semibold uppercase tracking-[0.08em] text-slate-500';
        $btnPrimary = 'px-4 py-2 rounded-lg text-xs font-bold transition cursor-pointer hover:brightness-105';
        $btnPrimaryStyle = 'background: #C5A059; color: #091A2B;';
        $btnSecondary = 'px-4 py-2 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-navy text-xs font-semibold transition cursor-pointer';

        // Cincin kesehatan: proporsi healthy / warning / degraded dalam satu conic-gradient.
        $rawTopoTotal = (int) ($topo['total'] ?? 0);
        $topoTotal = max(1, $rawTopoTotal);
        $pctHealthy = round(($topo['healthy'] ?? 0) / $topoTotal * 100);
        $pctWarning = round(($topo['warning'] ?? 0) / $topoTotal * 100);
        $ringStops = $rawTopoTotal === 0
            ? '#cbd5e1 0 100%'
            : "#059669 0 {$pctHealthy}%, #d97706 {$pctHealthy}% ".($pctHealthy + $pctWarning)."%, #e11d48 ".($pctHealthy + $pctWarning).'% 100%';
        $overall = $rawTopoTotal === 0
            ? 'empty'
            : (($topo['degraded'] ?? 0) > 0 ? 'degraded' : (($topo['warning'] ?? 0) > 0 ? 'warning' : 'healthy'));

        $statusUi = [
            'healthy' => ['dot' => 'bg-emerald-500', 'pill' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'label' => $isEn ? 'Healthy' : 'Sehat'],
            'warning' => ['dot' => 'bg-amber-500', 'pill' => 'bg-amber-50 text-amber-800 border-amber-200', 'label' => 'Warning'],
            'degraded' => ['dot' => 'bg-rose-500', 'pill' => 'bg-rose-50 text-crimson-dark border-rose-200', 'label' => 'Degraded'],
            'empty' => ['dot' => 'bg-slate-400', 'pill' => 'bg-slate-100 text-slate-600 border-slate-200', 'label' => $isEn ? 'No data' : 'Belum ada data'],
        ];
        $overallText = [
            'healthy' => $isEn ? 'All systems operational' : 'Semua sistem berjalan normal',
            'warning' => $isEn ? 'Some components need attention' : 'Beberapa komponen perlu perhatian',
            'degraded' => $isEn ? 'Service disruption detected' : 'Ada gangguan layanan',
            'empty' => $isEn ? 'No infrastructure components configured yet' : 'Belum ada komponen infrastruktur terkonfigurasi',
        ][$overall];

        // Diagram alur jaringan: zona diurutkan dari luar (perimeter) ke dalam (backup); zona lain ditaruh di akhir.
        $zoneOrder = ['Perimeter Zone', 'Application Zone', 'Data Zone', 'File Zone', 'Backup Zone'];
        $zoneLabel = [
            'Perimeter Zone' => ['Perimeter', $isEn ? 'Network entry' : 'Pintu jaringan'],
            'Application Zone' => [$isEn ? 'Application' : 'Aplikasi', $isEn ? 'App & web server' : 'Server aplikasi & web'],
            'Data Zone' => ['Data', 'Database'],
            'File Zone' => ['File', $isEn ? 'Private storage' : 'Penyimpanan privat'],
            'Backup Zone' => ['Backup', $isEn ? 'Recovery target' : 'Target pemulihan'],
        ];
        $zones = $topologyComponents->groupBy('zone')
            ->sortBy(fn ($items, $zone) => ($i = array_search($zone, $zoneOrder, true)) === false ? 99 : $i);
        $attention = $topologyComponents->where('status', '!=', 'healthy')
            ->sortBy(fn ($c) => $c->status === 'degraded' ? 0 : 1)->values();

        $moduleTone = [
            'Auth' => 'bg-navy/8 text-navy border-slate-200',
            'RBAC' => 'bg-amber-50 text-amber-800 border-amber-200',
            'Database' => 'bg-cyan-50 text-teal border-cyan-200',
            'Topology' => 'bg-cyan-50 text-teal border-cyan-200',
            'Reports' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'POMEC' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'Wastage Report' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        ];
    @endphp

    <div class="space-y-5" data-own-kpis data-dash-anim>
        <!-- Header: judul + aksi cepat (pola sama dengan Executive Dashboard) -->
        <section class="{{ $card }} px-6 py-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div class="space-y-1">
                <p class="text-2xs font-bold uppercase tracking-[0.14em] text-gold-ink">{{ $user->roleLabel($locale) }} • System Control Center</p>
                <h2 class="text-2xl font-heading font-extrabold text-navy">
                    {{ $isEn ? 'Infrastructure & Security' : 'Infrastruktur & Keamanan' }}
                </h2>
                <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-slate-500">
                    <span class="inline-flex items-center gap-1.5 font-semibold {{ $overall === 'healthy' ? 'text-emerald-700' : ($overall === 'warning' ? 'text-amber-700' : ($overall === 'empty' ? 'text-slate-500' : 'text-crimson-dark')) }}">
                        <span class="w-2 h-2 rounded-full {{ $statusUi[$overall]['dot'] }}"></span>{{ $overallText }}
                    </span>
                    <span aria-hidden="true">·</span>
                    <span id="it-wita-live-clock" class="font-mono-num" data-wita-clock>{{ $witaNow->locale($locale)->translatedFormat('D, d M Y • H:i:s') }} WITA</span>
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <button type="button" onclick="runTopologyHealthCheck()" class="{{ $btnPrimary }}" style="{{ $btnPrimaryStyle }}">
                    {{ $isEn ? 'Run Health Check' : 'Cek Kesehatan Sistem' }}
                </button>
                <button type="button" onclick="switchWorkspaceTab('admin')" class="{{ $btnSecondary }}">User Management</button>
                @if ($user->canViewAuditTrail())
                    <button type="button" onclick="switchWorkspaceTab('audit')" class="{{ $btnSecondary }}">Audit Trail</button>
                @endif
                <button type="button" onclick="switchWorkspaceTab('executive')" class="{{ $btnSecondary }}">Executive Dashboard</button>
            </div>
        </section>

        <!-- Ringkasan: kesehatan sistem, pengguna, database, backup -->
        <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <button type="button" onclick="switchWorkspaceTab('topology')" class="{{ $card }} p-4 flex items-center gap-4 text-left hover:border-slate-300 transition cursor-pointer">
                <div class="relative w-20 h-20 shrink-0 rounded-full" style="background: conic-gradient({{ $ringStops }});" role="img"
                    aria-label="{{ $topo['healthy'] ?? 0 }} / {{ $topo['total'] ?? 0 }} {{ $statusUi['healthy']['label'] }}">
                    <div class="absolute inset-[9px] rounded-full bg-white flex flex-col items-center justify-center">
                        <span class="text-lg font-heading font-extrabold font-mono-num text-navy leading-none">{{ $topo['healthy'] ?? 0 }}/{{ $topo['total'] ?? 0 }}</span>
                        <span class="text-2xs text-slate-500">{{ $statusUi['healthy']['label'] }}</span>
                    </div>
                </div>
                <div class="min-w-0 space-y-1.5">
                    <div class="{{ $eyebrow }}">{{ $isEn ? 'System Health' : 'Kesehatan Sistem' }}</div>
                    <ul class="space-y-0.5 text-xs">
                        @foreach (['healthy', 'warning', 'degraded'] as $st)
                            <li class="flex items-center gap-2">
                                <span class="w-2 h-2 rounded-full {{ $statusUi[$st]['dot'] }}"></span>
                                <span class="text-slate-600">{{ $statusUi[$st]['label'] }}</span>
                                <span class="font-mono-num font-bold text-navy">{{ $topo[$st] ?? 0 }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </button>

            <div class="{{ $card }} p-4 flex flex-col justify-between gap-3">
                <div class="flex items-center justify-between">
                    <span class="{{ $eyebrow }}">{{ $isEn ? 'Users & Sessions' : 'Pengguna & Sesi' }}</span>
                    <button type="button" onclick="switchWorkspaceTab('admin')" class="text-xs font-semibold text-teal hover:underline cursor-pointer">{{ $isEn ? 'Manage' : 'Kelola' }} &rarr;</button>
                </div>
                <div class="flex items-baseline gap-2">
                    <span class="text-2xl font-heading font-extrabold font-mono-num text-navy">{{ $activeUsersCount }}</span>
                    <span class="text-sm text-slate-500">/ {{ $totalUsersCount }} {{ $isEn ? 'active accounts' : 'akun aktif' }}</span>
                </div>
                <div class="w-full h-1.5 rounded-full bg-slate-100 overflow-hidden">
                    <div class="h-full bg-teal rounded-full" style="width: {{ $totalUsersCount ? round($activeUsersCount / $totalUsersCount * 100) : 0 }}%"></div>
                </div>
                <div class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-slate-600">
                    <span><strong class="font-mono-num text-navy">{{ $activeSessionsCount }}</strong> {{ $isEn ? 'sessions' : 'sesi login' }}</span>
                    <span><strong class="font-mono-num text-navy">{{ $delegatedUsersCount }}</strong> {{ $isEn ? 'custom RBAC' : 'delegasi' }}</span>
                    <span><strong class="font-mono-num text-navy">{{ $activeTemplatesCount }}/{{ ($allTemplates ?? collect())->count() }}</strong> {{ $isEn ? 'templates' : 'template' }}</span>
                </div>
            </div>

            <div class="{{ $card }} p-4 flex flex-col justify-between gap-3">
                <div class="flex items-center justify-between">
                    <span class="{{ $eyebrow }}">Database</span>
                    <span class="px-2 py-0.5 rounded-md bg-cyan-50 text-teal text-2xs font-mono-num font-bold">{{ strtoupper($db['connection']) }}</span>
                </div>
                <div class="text-2xl font-heading font-extrabold font-mono-num text-navy">{{ $db['size_human'] }}</div>
                <div class="grid grid-cols-2 gap-2 text-xs">
                    <div class="rounded-lg bg-slate-50 px-2.5 py-1.5">
                        <div class="font-mono-num font-bold text-navy">{{ $db['total_tables'] }}</div>
                        <div class="text-slate-500">{{ $isEn ? 'tables' : 'tabel' }}</div>
                    </div>
                    <div class="rounded-lg bg-slate-50 px-2.5 py-1.5">
                        <div class="font-mono-num font-bold text-navy">{{ number_format($db['total_rows'], 0, ',', '.') }}</div>
                        <div class="text-slate-500">{{ $isEn ? 'rows' : 'baris' }}</div>
                    </div>
                </div>
            </div>

            <div class="{{ $card }} p-4 flex flex-col justify-between gap-3 {{ $backupCount === 0 ? 'ring-1 ring-amber-300' : '' }}">
                <div class="flex items-center justify-between">
                    <span class="{{ $eyebrow }}">{{ $isEn ? 'Backup Snapshots' : 'Snapshot Backup' }}</span>
                    <button type="button" onclick="switchWorkspaceTab('admin')" class="text-xs font-semibold text-teal hover:underline cursor-pointer">Backup &rarr;</button>
                </div>
                <div class="flex items-baseline gap-2">
                    <span class="text-2xl font-heading font-extrabold font-mono-num {{ $backupCount === 0 ? 'text-amber-700' : 'text-navy' }}">{{ $backupCount }}</span>
                    <span class="text-sm text-slate-500">snapshot</span>
                </div>
                @if ($latestBackup)
                    <div class="text-xs text-slate-600 space-y-0.5 min-w-0">
                        <div class="truncate font-mono-num" title="{{ $latestBackup['filename'] }}">{{ $latestBackup['filename'] }}</div>
                        <div class="text-slate-500">{{ $latestBackup['created_wita'] }}</div>
                    </div>
                @else
                    <div class="rounded-lg bg-amber-50 border border-amber-200 px-2.5 py-1.5 text-xs text-amber-800">
                        {{ $isEn ? 'No backup yet — create one now.' : 'Belum ada backup — segera buat snapshot.' }}
                    </div>
                @endif
            </div>
        </section>

        <!-- Diagram topologi: alur zona dari perimeter sampai backup -->
        <section class="{{ $card }} p-5 space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="flex items-start gap-3"><span class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 bg-cyan-50 text-teal"><svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg></span><div>
                    <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Infrastructure Map' : 'Peta Infrastruktur' }}</h3>
                    <p class="text-xs text-slate-500">
                        {{ $isEn ? 'Request flow from network perimeter to backup. Hover a node for technical detail.' : 'Alur dari pintu jaringan sampai backup. Arahkan kursor ke node untuk detail teknis.' }}
                        @if ($topo['last_checked_wita'] ?? null)
                            · {{ $isEn ? 'Last check' : 'Cek terakhir' }} <span class="font-mono-num">{{ $topo['last_checked_wita'] }}</span>
                        @endif
                    </p></div>
                </div>
                <button type="button" onclick="switchWorkspaceTab('topology')" class="text-xs font-semibold text-teal hover:underline shrink-0 cursor-pointer">
                    {{ $isEn ? 'Manage Topology' : 'Kelola Topologi' }} &rarr;
                </button>
            </div>

            <div class="flex flex-col lg:flex-row lg:items-stretch gap-2">
                @forelse ($zones as $zone => $nodes)
                    @php
                        [$zTitle, $zSub] = $zoneLabel[$zone] ?? [$zone, ''];
                        $zState = $nodes->contains('status', 'degraded') ? 'degraded' : ($nodes->contains('status', 'warning') ? 'warning' : 'healthy');
                    @endphp
                    @if (! $loop->first)
                        <div class="flex items-center justify-center text-slate-300 shrink-0" aria-hidden="true">
                            <svg class="w-5 h-5 rotate-90 lg:rotate-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                        </div>
                    @endif
                    <div class="flex-1 min-w-0 rounded-xl border border-slate-200/80 bg-slate-50/60 p-3 space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <div class="text-2xs font-mono-num font-bold uppercase tracking-wider text-navy">{{ $zTitle }}</div>
                                <div class="text-2xs text-slate-500 truncate">{{ $zSub }}</div>
                            </div>
                            <span class="w-2.5 h-2.5 rounded-full shrink-0 {{ $statusUi[$zState]['dot'] }}" title="{{ $statusUi[$zState]['label'] }}"></span>
                        </div>
                        @foreach ($nodes as $node)
                            @php $ui = $statusUi[$node->status] ?? $statusUi['degraded']; @endphp
                            <div class="rounded-lg bg-white border border-slate-200/80 px-3 py-2 space-y-1"
                                title="{{ $node->it_technical_detail }}">
                                <div class="flex items-start gap-2">
                                    <span class="mt-1 w-2 h-2 rounded-full shrink-0 {{ $ui['dot'] }}" aria-hidden="true"></span>
                                    <span class="text-xs font-semibold text-navy leading-snug">{{ $isEn ? $node->name_en : $node->name }}</span>
                                </div>
                                @if ($node->host_or_endpoint)
                                    <div class="pl-4 text-2xs font-mono-num text-slate-500 truncate">{{ $node->host_or_endpoint }}</div>
                                @endif
                                @if ($node->status !== 'healthy')
                                    <div class="pl-4"><span class="inline-block px-1.5 py-px rounded-full border text-2xs font-semibold {{ $ui['pill'] }}">{{ $ui['label'] }}</span></div>
                                @else
                                    <span class="sr-only">{{ $ui['label'] }}</span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @empty
                    <p class="w-full py-6 text-center text-xs text-slate-400">
                        {{ $isEn ? 'No infrastructure zones or components have been registered yet.' : 'Belum ada zona atau komponen infrastruktur yang terdaftar.' }}
                    </p>
                @endforelse
            </div>
        </section>

        <!-- Perlu perhatian + audit trail (audit khusus IT Admin) -->
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-5">
            <div class="{{ $user->canViewAuditTrail() ? 'lg:col-span-5' : 'lg:col-span-12' }} {{ $card }} overflow-hidden flex flex-col">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-2">
                    <div class="flex items-start gap-3"><span class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 bg-amber-50 text-amber-700"><svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg></span><div>
                        <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Needs Attention' : 'Perlu Perhatian' }}</h3>
                        <p class="text-xs text-slate-500">{{ $isEn ? 'Components that are not healthy, worst first' : 'Komponen yang tidak sehat, paling parah di atas' }}</p></div>
                    </div>
                    <span class="px-2 py-0.5 rounded-full border text-xs font-mono-num font-bold {{ $attention->isEmpty() ? $statusUi['healthy']['pill'] : $statusUi[$attention->first()->status]['pill'] }}">{{ $attention->count() }}</span>
                </div>
                <ul class="divide-y divide-slate-100 flex-1">
                    @forelse ($attention as $comp)
                        @php $ui = $statusUi[$comp->status] ?? $statusUi['degraded']; @endphp
                        <li class="px-5 py-3.5 flex gap-3">
                            <span class="mt-1.5 w-2.5 h-2.5 rounded-full shrink-0 {{ $ui['dot'] }}"></span>
                            <div class="min-w-0 space-y-0.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-navy">{{ $isEn ? $comp->name_en : $comp->name }}</span>
                                    <span class="px-1.5 py-px rounded-full border text-2xs font-semibold {{ $ui['pill'] }}">{{ $ui['label'] }}</span>
                                </div>
                                <p class="text-xs text-slate-600 leading-relaxed">{{ $comp->it_technical_detail }}</p>
                                <p class="text-2xs text-slate-400">{{ $comp->zone }}</p>
                            </div>
                        </li>
                    @empty
                        <li class="px-5 py-10 text-center">
                            <div class="text-sm font-semibold text-emerald-700">{{ $isEn ? 'All components healthy' : 'Semua komponen sehat' }}</div>
                            <div class="text-xs text-slate-500">{{ $isEn ? 'Nothing needs action right now.' : 'Tidak ada yang perlu ditindaklanjuti.' }}</div>
                        </li>
                    @endforelse
                </ul>
            </div>

            @if ($user->canViewAuditTrail())
            <div class="lg:col-span-7 {{ $card }} overflow-hidden flex flex-col">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-2">
                    <div class="flex items-start gap-3"><span class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 bg-navy/8 text-navy"><svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg></span><div>
                        <h3 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Latest Audit Activity' : 'Aktivitas Audit Terbaru' }}</h3>
                        <p class="text-xs text-slate-500">{{ $isEn ? 'Auth, RBAC, backup & report events (WITA)' : 'Aktivitas Auth, RBAC, backup, dan laporan (WITA)' }}</p></div>
                    </div>
                    <button type="button" onclick="switchWorkspaceTab('audit')" class="text-xs font-semibold text-teal hover:underline shrink-0 cursor-pointer">
                        {{ $isEn ? 'All Logs' : 'Semua Log' }} &rarr;
                    </button>
                </div>
                <ul class="divide-y divide-slate-100 flex-1 overflow-y-auto max-h-[420px]">
                    @forelse ($auditLogs->take(8) as $log)
                        @php $at = $wita($log->created_at); @endphp
                        <li class="px-5 py-3 flex items-start gap-3 hover:bg-slate-50/70 transition">
                            <span class="shrink-0 w-20 text-center px-1.5 py-0.5 rounded-md border text-2xs font-semibold truncate {{ $moduleTone[$log->module] ?? 'bg-slate-50 text-slate-700 border-slate-200' }}">{{ $log->module }}</span>
                            <div class="min-w-0 grow">
                                <p class="text-xs text-navy leading-snug">{{ $log->description }}</p>
                                <p class="text-2xs text-slate-500 truncate">
                                    <span class="font-semibold">{{ $log->user?->name ?? 'System' }}</span>
                                    · <span class="font-mono-num">{{ $log->event }}</span>
                                    · <span class="font-mono-num">{{ $log->ip_address ?? '-' }}</span>
                                </p>
                            </div>
                            <time class="shrink-0 text-right text-2xs font-mono-num text-slate-500" datetime="{{ $at?->toIso8601String() }}" title="{{ $at?->format('d M Y, H:i:s') }} WITA">
                                {{ $at?->locale($locale)->diffForHumans(short: true) }}
                            </time>
                        </li>
                    @empty
                        <li class="px-5 py-10 text-center text-xs text-slate-400">{{ $isEn ? 'No audit activity yet.' : 'Belum ada aktivitas audit.' }}</li>
                    @endforelse
                </ul>
            </div>
            @endif
        </section>
    </div>
@else
    @php
        $card = 'bg-white border border-slate-200/80 rounded-2xl shadow-[0_1px_3px_rgba(15,23,42,0.05)]';
        $isStaff = ! $user->canReviewReports();
        $countOf = fn (array $statuses) => $reports->whereIn('status', $statuses)->count();
        // Alur laporan: tahap, status yang dihitung, siapa yang bertindak, warna, dan apakah ini giliran pengguna ini.
        $flow = [
            ['draft', ['draft'], 'Draft', $isEn ? 'Staff' : 'Staf', 'slate', $isStaff],
            ['submitted', ['submitted', 'in_review'], $isEn ? 'Awaiting HOD' : 'Menunggu HOD', 'HOD', 'amber', ! $isStaff],
            ['reviewed', ['reviewed'], $isEn ? 'Awaiting GM' : 'Menunggu GM', 'GM', 'cyan', false],
            ['approved', ['approved'], 'Final', $isEn ? 'Stored' : 'Tersimpan', 'emerald', false],
        ];
        $returnedTotal = $countOf(['returned']);
        $staffActionReports = $isStaff
            ? $reports->whereIn('status', ['returned', 'draft'])->sortBy(fn ($r) => $r->status === 'returned' ? 0 : 1)->values()
            : collect();
        // HOD: antrean terlama di atas, dan laporan yang sudah dikembalikan tapi belum diperbaiki staf.
        $hodQueue = ! $isStaff
            ? $reports->whereIn('status', ['submitted', 'in_review'])->sortBy(fn ($r) => $r->submitted_at ?? $r->updated_at)->values()
            : collect();
        $hodReturned = ! $isStaff
            ? $reports->where('status', 'returned')->sortBy('updated_at')->values()
            : collect();
        $overdueDays = 2;
        $ageDays = fn ($at) => $at ? (int) floor($at->diffInDays(now(), true)) : 0;
        $ageLabel = fn (int $days) => $days === 0 ? ($isEn ? 'today' : 'hari ini') : ($isEn ? $days.' day'.($days > 1 ? 's' : '') : $days.' hari');
        $hodOverdue = $hodQueue->filter(fn ($r) => $ageDays($r->submitted_at ?? $r->updated_at) > $overdueDays)->count();
        $hasCalendar = $canPomec || ($canWastage ?? false);
        // Tahap alur hanya bisa diklik bila departemen pengguna punya halaman modul.
        $flowOpens = ($accessibleDepts ?? collect())->count() === 1
            && in_array(['ENG' => 'pomec', 'FNB' => 'wastage', 'FIN' => 'receiving'][$accessibleDepts->first()->code] ?? null, $allowedTabs, true);
        $flowTag = $flowOpens ? 'button' : 'div';
        $flowHover = $flowOpens ? 'transition hover:shadow-sm cursor-pointer' : '';
        $tone = [
            'slate' => ['bg-slate-50 border-slate-200', 'text-slate-700', 'ring-slate-400'],
            'amber' => ['bg-amber-50/70 border-amber-200', 'text-amber-700', 'ring-amber-400'],
            'cyan' => ['bg-cyan-50/70 border-cyan-200', 'text-teal', 'ring-cyan-400'],
            'emerald' => ['bg-emerald-50/70 border-emerald-200', 'text-emerald-700', 'ring-emerald-400'],
        ];
    @endphp
    <!-- Operational Dashboard (Separated Focus: Staff vs HOD) -->
    <div class="flex flex-col gap-5" data-dash-anim>
        <!-- Header: peran dan tindakan utama sesuai fokus layer -->
        <section class="{{ $card }} px-6 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="space-y-1">
                <p class="text-2xs font-bold uppercase tracking-[0.14em] text-gold-ink">
                    {{ $isStaff
                        ? ($isEn ? 'Staff Operational Workspace • Daily Input & Revisions' : 'Ruang Kerja Staf • Input Harian & Revisi')
                        : ($isEn ? 'HOD Supervision Center • Team Review & Analytics' : 'Pusat Supervisi HOD • Verifikasi & Analitik Tim') }}
                </p>
                <h2 class="text-2xl font-heading font-extrabold text-navy">{{ $user->scopeLabel($locale) }}</h2>
                <p class="text-sm text-slate-500">
                    Swiss-Belhotel Waterfront Makassar ·
                    <span class="font-mono-num" data-wita-clock>{{ now()->timezone('Asia/Makassar')->locale($locale)->translatedFormat('D, d M Y • H:i:s') }} WITA</span>
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                @if ($user->canCreateReports() && config('hotel.manual_reports'))
                    <button type="button" onclick="openReportEditor()" class="px-4 py-2 rounded-lg text-xs font-bold transition cursor-pointer hover:brightness-105" style="background: #C5A059; color: #091A2B;">
                        + {{ $isEn ? 'Create Report' : 'Input Laporan' }}
                    </button>
                @endif
                @if ($canPomec && $pomecInputOnly)
                    <button type="button" onclick="switchWorkspaceTab('pomec')" class="px-4 py-2 rounded-lg text-xs font-bold transition cursor-pointer hover:brightness-105" style="background: #C5A059; color: #091A2B;">
                        + {{ $isEn ? 'Input POMEC' : 'Input POMEC' }}
                    </button>
                @endif
                @if (! ($canPomec && $pomecInputOnly) && ($wastageInputOnly ?? false))
                    <button type="button" onclick="switchWorkspaceTab('wastage')" class="px-4 py-2 rounded-lg text-xs font-bold transition cursor-pointer hover:brightness-105" style="background: #C5A059; color: #091A2B;">
                        + {{ $isEn ? 'Input Wastage' : 'Input Wastage' }}
                    </button>
                @endif
                @if ($receivingInputOnly ?? false)
                    <button type="button" onclick="switchWorkspaceTab('receiving')" class="px-4 py-2 rounded-lg text-xs font-bold transition cursor-pointer hover:brightness-105" style="background: #C5A059; color: #091A2B;">
                        + {{ $isEn ? 'Import Receiving' : 'Input Receiving' }}
                    </button>
                @endif
            </div>
        </section>

        @if ($isStaff)
            <!-- Fokus Utama Layer STAFF: Tugas Revisi (Returned) & Draft Belum Dikirim -->
            <section id="staff-action-center" class="{{ $card }} {{ $returnedTotal > 0 ? 'border-rose-300' : '' }} overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 px-5 py-3.5 {{ $staffActionReports->isEmpty() ? '' : 'border-b border-slate-100' }}">
                    <div class="flex items-center gap-3">
                        <span class="w-8 h-8 rounded-lg {{ $returnedTotal > 0 ? 'bg-rose-50 text-crimson' : 'bg-emerald-50 text-emerald-700' }} flex items-center justify-center">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                @if ($returnedTotal > 0)
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h10a4 4 0 010 8H9m-6-8l4-4m-4 4l4 4"/>
                                @else
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                @endif
                            </svg>
                        </span>
                        <div>
                            <h2 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'My Action List (Revisions & Drafts)' : 'Daftar Tugas Saya (Revisi & Draft)' }}</h2>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-2xs font-mono-num font-bold {{ $returnedTotal > 0 ? 'bg-rose-50 text-crimson-dark' : ($staffActionReports->isNotEmpty() ? 'bg-slate-100 text-navy' : 'bg-emerald-50 text-emerald-700') }}">{{ $staffActionReports->count() }}</span>
                    </div>
                    @if ($staffActionReports->isEmpty())
                        <p class="text-xs font-medium {{ $reports->isEmpty() ? 'text-slate-500' : 'text-emerald-700' }}">
                            @if ($reports->isEmpty())
                                {{ $isEn ? 'No department reports submitted yet.' : 'Belum ada laporan departemen yang dibuat.' }}
                            @else
                                {{ $isEn ? 'All submitted reports are on track — no revisions or unsent drafts.' : 'Semua laporan sudah terkirim — tidak ada revisi atau draft tertunda.' }}
                            @endif
                        </p>
                    @endif
                </div>
                @if ($staffActionReports->isNotEmpty())
                    <ul class="divide-y divide-slate-100 max-h-72 overflow-y-auto">
                        @foreach ($staffActionReports as $actRpt)
                            @php $isRet = $actRpt->status === 'returned'; @endphp
                            <li>
                                <button type="button" onclick="openReportDetail({{ $actRpt->id }})" class="w-full flex flex-wrap items-center gap-x-4 gap-y-1.5 px-5 py-3 text-left hover:bg-slate-50 transition cursor-pointer">
                                    <span class="px-2 py-0.5 rounded-full text-2xs font-bold border shrink-0 {{ $isRet ? 'bg-rose-50 text-crimson-dark border-rose-200' : 'bg-slate-100 text-slate-600 border-slate-200' }}">
                                        {{ $isRet ? ($isEn ? 'REVISE' : 'REVISI') : 'DRAFT' }}
                                    </span>
                                    <span class="min-w-0 grow">
                                        <span class="block text-sm font-semibold text-navy truncate">{{ $actRpt->title }}</span>
                                        <span class="block text-xs text-slate-500 truncate">
                                            <span class="font-mono-num">{{ $actRpt->report_code }}</span>
                                            @if ($isRet && $actRpt->review_note)
                                                · <span class="text-crimson-dark font-medium">{{ $isEn ? 'Note:' : 'Catatan:' }} {{ $actRpt->review_note }}</span>
                                            @endif
                                        </span>
                                    </span>
                                    <span class="shrink-0 px-3 py-1.5 rounded-lg {{ $isRet ? 'bg-crimson text-white' : 'bg-navy text-white' }} text-xs font-semibold">
                                        {{ $isRet ? ($isEn ? 'Fix Now' : 'Perbaiki') : ($isEn ? 'Open Draft' : 'Buka Draft') }}
                                    </span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @else
            <!-- Fokus Utama Layer HOD: Antrean Verifikasi Laporan Staf (setara pola Antrean GM) -->
            <section id="hod-queue" class="{{ $card }} {{ $hodQueue->isEmpty() ? '' : 'border-amber-300' }} overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 px-5 py-3.5 {{ $hodQueue->isEmpty() ? '' : 'border-b border-slate-100' }}">
                    <div class="flex items-center gap-3">
                        <span class="w-8 h-8 rounded-lg bg-amber-50 text-amber-700 flex items-center justify-center">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </span>
                        <h2 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Awaiting HOD Verification' : 'Antrean Verifikasi HOD' }}</h2>
                        <span id="hod-queue-count" class="px-2 py-0.5 rounded-full text-2xs font-mono-num font-bold {{ $hodQueue->isEmpty() ? 'bg-slate-100 text-slate-500' : 'bg-amber-50 text-amber-800' }}">{{ $hodQueue->count() }}</span>
                        @if ($hodOverdue > 0)
                            <span class="px-2 py-0.5 rounded-full text-2xs font-semibold bg-rose-50 text-crimson-dark border border-rose-200">
                                {{ $isEn ? "{$hodOverdue} waiting over {$overdueDays} days" : "{$hodOverdue} menunggu lebih dari {$overdueDays} hari" }}
                            </span>
                        @endif
                    </div>
                    <p id="hod-queue-empty" class="{{ $hodQueue->isEmpty() ? '' : 'hidden' }} text-xs font-medium {{ $reports->isEmpty() ? 'text-slate-500' : 'text-emerald-700' }}">
                        @if ($reports->isEmpty())
                            {{ $isEn ? 'No department reports submitted yet.' : 'Belum ada laporan departemen yang dikirim.' }}
                        @else
                            {{ $isEn ? 'All staff submissions have been verified.' : 'Semua laporan kiriman staf sudah diperiksa.' }}
                        @endif
                    </p>
                    @if ($hodQueue->isNotEmpty())
                        <p class="w-full text-xs text-slate-500">{{ $isEn ? 'Oldest first. Verify completeness & accuracy before forwarding to the General Manager, or return to staff for correction.' : 'Terlama di atas. Periksa kelengkapan & kesesuaian angka sebelum diteruskan ke General Manager, atau kembalikan ke staf untuk revisi.' }}</p>
                    @endif
                </div>
                @if ($hodQueue->isNotEmpty())
                    <ul class="divide-y divide-slate-100 max-h-72 overflow-y-auto">
                        @foreach ($hodQueue as $hq)
                            @php
                                $waited = $ageDays($hq->submitted_at ?? $hq->updated_at);
                                $late = $waited > $overdueDays;
                            @endphp
                            <li data-hod-queue-id="{{ $hq->id }}">
                                <button type="button" onclick="openReportDetail({{ $hq->id }})" class="w-full flex flex-wrap items-center gap-x-4 gap-y-1 px-5 py-3 text-left hover:bg-slate-50 transition cursor-pointer">
                                    <span class="font-mono-num text-xs font-semibold text-navy w-40 shrink-0">{{ $hq->report_code }}</span>
                                    <span class="min-w-0 grow">
                                        <span class="block text-sm font-semibold text-navy truncate">{{ $hq->title }}</span>
                                        <span class="block text-xs text-slate-500">{{ $hq->department?->code }} · {{ $hq->period_date?->locale($locale)->translatedFormat('d M Y') }}</span>
                                    </span>
                                    <span class="text-xs text-slate-500 shrink-0">{{ $isEn ? 'Author' : 'Penyusun' }}: <strong class="text-navy">{{ $hq->creator?->name ?? '-' }}</strong> · <span class="font-mono-num">{{ ($hq->submitted_at ?? $hq->updated_at)?->timezone('Asia/Makassar')->locale($locale)->translatedFormat('d M H:i') }}</span></span>
                                    <span class="shrink-0 w-28 text-right text-2xs font-semibold {{ $late ? 'text-crimson-dark' : 'text-slate-500' }}">
                                        {{ $waited === 0 ? ($isEn ? 'sent today' : 'dikirim hari ini') : ($isEn ? 'waiting ' : 'menunggu ').$ageLabel($waited) }}
                                    </span>
                                    <span class="shrink-0 px-3 py-1.5 rounded-lg bg-navy text-white text-xs font-semibold">{{ $isEn ? 'Verify' : 'Periksa' }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        <!-- Alur laporan: Draft → HOD → GM → Final (HOD: paling bawah, sebagai rekap) -->
        <section class="{{ $card }} p-5 space-y-3 {{ $isStaff ? '' : 'order-last' }}">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Report Flow' : 'Alur Laporan' }}</h2>
                @if ($flowOpens)
                    <p class="text-2xs text-slate-500">{{ $isEn ? 'Click a stage to open its reports.' : 'Klik tahap untuk membuka daftar laporannya.' }}</p>
                @endif
            </div>
            <div class="grid grid-cols-2 md:grid-cols-[repeat(4,minmax(0,1fr))_auto_minmax(0,1fr)] items-stretch gap-2">
                @foreach ($flow as $i => [$key, $statuses, $label, $actor, $color, $mine])
                    @php [$bg, $text, $ring] = $tone[$color]; $n = $countOf($statuses); @endphp
                    <{{ $flowTag }} @if ($flowOpens) type="button" onclick="openStatusList('{{ $key }}')" @endif
                        class="relative text-left rounded-xl border px-3.5 py-3 {{ $flowHover }} {{ $bg }} {{ $mine && $n > 0 ? 'ring-2 '.$ring : '' }}">
                        <span class="block text-2xl font-heading font-extrabold font-mono-num {{ $text }}">{{ $n }}</span>
                        <span class="block text-xs font-semibold text-navy">{{ $label }}</span>
                        <span class="block text-2xs text-slate-500">{{ $actor }}</span>
                        @if ($i < count($flow) - 1)
                            <span class="hidden md:block absolute -right-2 top-1/2 -translate-y-1/2 z-10 text-slate-300 text-base leading-none" aria-hidden="true">&rsaquo;</span>
                        @endif
                    </{{ $flowTag }}>
                @endforeach
                <span class="hidden md:block w-px bg-slate-200 mx-1" aria-hidden="true"></span>
                <{{ $flowTag }} @if ($flowOpens) type="button" onclick="openStatusList('returned')" @endif
                    class="col-span-2 md:col-span-1 text-left rounded-xl border px-3.5 py-3 {{ $flowHover }} bg-rose-50/70 border-rose-200 {{ $isStaff && $returnedTotal > 0 ? 'ring-2 ring-rose-400' : '' }}">
                    <span class="block text-2xl font-heading font-extrabold font-mono-num text-crimson">{{ $returnedTotal }}</span>
                    <span class="block text-xs font-semibold text-navy">{{ $isEn ? 'Returned' : 'Dikembalikan' }}</span>
                    <span class="block text-2xs text-slate-500">{{ $isEn ? 'Staff revises' : 'Staf merevisi' }}</span>
                </{{ $flowTag }}>
            </div>
        </section>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
            @if ($canPomec || ($canWastage ?? false))
                <!-- Kalender kelengkapan input POMEC / Wastage (diisi workspace.js) -->
                <section id="dash-calendar" class="lg:col-span-7 {{ $card }} p-5 space-y-3 min-w-0">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-base font-heading font-bold text-navy">{{ $isStaff ? ($isEn ? 'Input Completeness' : 'Kelengkapan Input') : ($isEn ? 'Team Input Completeness' : 'Kelengkapan Input Tim') }}</h2>
                            <p class="text-2xs text-slate-500">{{ $isEn ? 'Daily data per report type. Click a day to open it.' : 'Data harian per jenis laporan. Klik tanggal untuk membukanya.' }}</p>
                        </div>
                        <div class="inline-flex items-center gap-1">
                            <button type="button" data-dash-cal="-1" aria-label="{{ $isEn ? 'Previous month' : 'Bulan sebelumnya' }}" class="w-7 h-7 rounded-lg border border-slate-200 hover:bg-slate-50 text-navy cursor-pointer disabled:opacity-30 disabled:cursor-default">&lsaquo;</button>
                            <span id="dash-cal-month" class="min-w-28 text-center text-xs font-semibold text-navy"></span>
                            <button type="button" data-dash-cal="1" aria-label="{{ $isEn ? 'Next month' : 'Bulan berikutnya' }}" class="w-7 h-7 rounded-lg border border-slate-200 hover:bg-slate-50 text-navy cursor-pointer disabled:opacity-30 disabled:cursor-default">&rsaquo;</button>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <div id="dash-cal-grid" class="min-w-[520px] grid gap-[2px] text-2xs"></div>
                    </div>
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-2xs text-slate-500">
                        <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded-[3px] bg-emerald-500"></span>{{ $isEn ? 'Filled' : 'Terisi' }}</span>
                        <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded-[3px] border border-rose-300 bg-rose-50"></span>{{ $isEn ? 'Not filled yet' : 'Belum diisi' }}</span>
                        <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded-[3px] bg-slate-100"></span>{{ $isEn ? 'Upcoming' : 'Belum waktunya' }}</span>
                    </div>
                    <div id="dash-cal-summary" class="pt-3 border-t border-slate-100 space-y-1.5 text-xs"></div>
                </section>
            @endif

            @unless ($isStaff)
                <!-- HOD: laporan yang sudah dikembalikan dan masih menunggu perbaikan staf -->
                <section id="hod-returned" class="{{ $hasCalendar ? 'lg:col-span-5' : 'lg:col-span-12' }} {{ $card }} overflow-hidden flex flex-col min-w-0">
                    <div class="px-5 py-4 border-b border-slate-100 space-y-0.5">
                        <div class="flex items-center gap-2">
                            <h2 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Awaiting Staff Revision' : 'Menunggu Perbaikan Staf' }}</h2>
                            <span class="px-2 py-0.5 rounded-full text-2xs font-mono-num font-bold {{ $hodReturned->isEmpty() ? 'bg-slate-100 text-slate-500' : 'bg-rose-50 text-crimson-dark' }}">{{ $hodReturned->count() }}</span>
                        </div>
                        <p class="text-2xs text-slate-500">{{ $isEn ? 'Reports you returned that staff have not resubmitted yet.' : 'Laporan yang Anda kembalikan dan belum dikirim ulang oleh staf.' }}</p>
                    </div>
                    <ul class="divide-y divide-slate-100">
                        @forelse ($hodReturned as $rr)
                            @php $since = $ageDays($rr->updated_at); @endphp
                            <li>
                                <button type="button" onclick="openReportDetail({{ $rr->id }})" class="w-full flex items-center gap-3 px-5 py-3 text-left hover:bg-slate-50/70 transition cursor-pointer">
                                    <span class="min-w-0 grow">
                                        <span class="block text-xs font-semibold text-navy truncate" title="{{ $rr->title }}">{{ $rr->title }}</span>
                                        <span class="block text-2xs text-slate-500 truncate">{{ $rr->creator?->name ?? '-' }}@if ($rr->review_note) · {{ $rr->review_note }}@endif</span>
                                    </span>
                                    <span class="shrink-0 text-2xs font-semibold {{ $since > $overdueDays ? 'text-crimson-dark' : 'text-slate-500' }}">{{ $ageLabel($since) }}</span>
                                </button>
                            </li>
                        @empty
                            <li class="px-5 py-8 text-center text-xs font-medium text-emerald-700">{{ $isEn ? 'No reports waiting for staff revision.' : 'Tidak ada laporan yang menunggu perbaikan staf.' }}</li>
                        @endforelse
                    </ul>
                </section>
            @endunless

            <!-- Laporan terbaru: daftar ringkas (HOD: paling bawah, lebar penuh) -->
            <section class="{{ (! $isStaff || ! $hasCalendar) ? 'lg:col-span-12 order-last' : 'lg:col-span-5' }} {{ $card }} overflow-hidden flex flex-col min-w-0">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-3">
                    <h2 class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Recent Reports' : 'Laporan Terbaru' }}</h2>
                </div>
                <ul class="divide-y divide-slate-100">
                    @forelse ($reports->take(6) as $rpt)
                        @php [$cls, $lbl] = $statusBadgeMap[$rpt->status] ?? ['bg-slate-100 text-slate-700 border-slate-200', $rpt->status]; @endphp
                        <li>
                            <button type="button" onclick="openReportDetail({{ $rpt->id }})" class="w-full flex items-center gap-3 px-5 py-3 text-left hover:bg-slate-50/70 transition cursor-pointer">
                                <span class="min-w-0 grow">
                                    <span class="block text-xs font-semibold text-navy truncate" title="{{ $rpt->title }}">{{ $rpt->title }}</span>
                                    <span class="block text-2xs font-mono-num text-slate-500 truncate">{{ $rpt->report_code }} · {{ $rpt->period_date->locale($locale)->translatedFormat('d M Y') }}</span>
                                </span>
                                <span class="shrink-0 inline-flex items-center px-2 py-0.5 rounded-full text-2xs font-semibold border whitespace-nowrap {{ $cls }}">{{ $lbl }}</span>
                            </button>
                        </li>
                    @empty
                        <li class="py-10 text-center text-slate-400 text-xs">{{ $isEn ? 'No departmental reports recorded yet.' : 'Belum ada laporan departemen tercatat.' }}</li>
                    @endforelse
                </ul>
            </section>

            @if ($canPomec && ! $pomecInputOnly)
                <!-- Tren biaya utilitas harian (HOD; staf tidak melihat biaya) -->
                <section class="lg:col-span-7 {{ $card }} p-5 space-y-3 min-w-0">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <div>
                            <h2 id="dash-trend-title" class="text-base font-heading font-bold text-navy">{{ $isEn ? 'Utility Cost' : 'Biaya Utilitas' }}</h2>
                            <p id="dash-trend-note" class="text-2xs text-slate-500"></p>
                        </div>
                        <button type="button" onclick="switchWorkspaceTab('pomec')" class="text-xs font-semibold text-teal hover:text-navy transition cursor-pointer">POMEC &rarr;</button>
                    </div>
                    <div class="relative h-64 w-full">
                        <canvas id="dash-pomec-trend-chart" role="img"></canvas>
                        <div id="dash-pomec-empty" class="hidden absolute inset-0 flex flex-col items-center justify-center gap-2 text-center px-4">
                            <p class="text-xs text-slate-400">{{ $isEn ? 'No POMEC utility cost data recorded yet.' : 'Belum ada data biaya utilitas POMEC tercatat.' }}</p>
                            <button type="button" onclick="switchWorkspaceTab('pomec')" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-navy text-xs font-semibold transition cursor-pointer">
                                {{ $isEn ? 'Open POMEC Control' : 'Buka POMEC Control' }}
                            </button>
                        </div>
                    </div>
                </section>

                <section class="lg:col-span-5 {{ $card }} p-5 space-y-3">
                    <h2 id="dash-pomec-title" class="text-base font-heading font-bold text-navy">POMEC Control</h2>
                    {{-- Diisi workspace.js: biaya utilitas lalu pemakaian per utilitas, sama seperti ringkasan POMEC. --}}
                    <div>
                        <div class="text-2xs text-slate-500">{{ $isEn ? 'Utility cost' : 'Biaya utilitas' }}</div>
                        <div id="dash-pomec-cost" class="text-2xl font-heading font-extrabold font-mono-num text-navy">-</div>
                        <div class="flex flex-wrap gap-x-2 text-2xs">
                            <span id="dash-pomec-note" class="text-slate-500"></span>
                            <span id="dash-pomec-trend"></span>
                        </div>
                    </div>
                    <div>
                        <div class="text-2xs text-slate-500 pb-1">{{ $isEn ? 'Consumption' : 'Pemakaian' }}</div>
                        <ul id="dash-pomec-usage" class="divide-y divide-slate-100 text-xs"></ul>
                    </div>
                </section>
            @endif
        </div>
    </div>
@endif
