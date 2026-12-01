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

@if ($user->isItAdmin())
    @php
        $topo = $topologySummary ?? ['total' => 0, 'healthy' => 0, 'warning' => 0, 'degraded' => 0, 'last_checked_wita' => null];
        $db = $databaseStats ?? ['connection' => 'SQLITE', 'database' => 'database.sqlite', 'size_human' => '-', 'total_tables' => 0, 'total_rows' => 0];
        $latestBackup = ($backupFiles ?? [])[0] ?? null;
        $totalUsersCount = $managedUsers->count();
        $activeUsersCount = $managedUsers->where('is_active', true)->count();
        $activeSessionsCount = $managedUsers->sum('active_sessions_count');
        $delegatedUsersCount = $managedUsers->filter(fn ($u) => $u->is_read_only || ($u->extraPermissions && $u->extraPermissions->isNotEmpty()))->count();
        $activeTemplatesCount = ($allTemplates ?? collect())->where('is_active', true)->count();
    @endphp

    <div class="space-y-5">
        <!-- IT Administrator Dedicated System Control Header -->
        <section class="bg-white border border-slate-200/80 rounded-2xl px-5 py-4 shadow-[0_1px_3px_rgba(15,23,42,0.04)] flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-2.5 py-0.5 rounded-full bg-crimson text-white text-[10px] font-mono-num font-bold tracking-wider uppercase shadow-2xs">
                        IT Administrator • System Control Center
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-mono-num font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        <span id="it-wita-live-clock" data-wita-clock>{{ $witaNow->format('D, d M Y • H:i:s') }} WITA</span>
                    </span>
                </div>
                <h2 class="text-base sm:text-lg font-heading font-extrabold text-navy">
                    {{ $isEn ? 'System Governance, Infrastructure & Security Overview' : 'Kendali Sistem, Infrastruktur & Keamanan Operasional' }}
                </h2>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <button type="button" onclick="switchWorkspaceTab('executive')" class="px-3 py-1.5 rounded-xl bg-navy hover:bg-navy-light text-white text-xs font-semibold transition cursor-pointer">
                    Executive Dashboard
                </button>
                <button type="button" onclick="runTopologyHealthCheck()" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-teal text-xs font-semibold transition cursor-pointer">
                    {{ $isEn ? 'Run Health Check' : 'Cek Kesehatan Sistem' }}
                </button>
                <button type="button" onclick="switchWorkspaceTab('admin')" class="px-3 py-1.5 rounded-xl border border-amber-200 bg-amber-50/70 hover:bg-amber-100 text-amber-800 text-xs font-semibold transition cursor-pointer">
                    User Management
                </button>
                <button type="button" onclick="switchWorkspaceTab('audit')" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-navy text-xs font-semibold transition cursor-pointer">
                    Audit Trail
                </button>
            </div>
        </section>

        <!-- 4 System & Governance Health Cards -->
        <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <div class="bg-white border border-slate-200/80 rounded-2xl p-4 shadow-[0_1px_3px_rgba(15,23,42,0.04)] flex flex-col justify-between gap-3">
                <div class="space-y-1.5">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] font-mono-num font-bold tracking-wider text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-md">SYSTEM TOPOLOGY</span>
                        <button type="button" onclick="switchWorkspaceTab('topology')" class="text-[11px] font-semibold text-teal hover:underline cursor-pointer">Detail &rarr;</button>
                    </div>
                    <div class="text-2xl font-heading font-extrabold font-mono-num text-navy">
                        {{ $topo['healthy'] ?? 0 }}/{{ $topo['total'] ?? 0 }} <span class="text-xs font-semibold text-emerald-700">Healthy</span>
                    </div>
                    <div class="text-[11px] font-mono-num text-slate-500">
                        Warning: {{ $topo['warning'] ?? 0 }} &bull; Degraded: {{ $topo['degraded'] ?? 0 }}
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 text-[10px] font-mono-num text-slate-400 truncate">
                    {{ $topo['last_checked_wita'] ?? '-' }}
                </div>
            </div>

            <div class="bg-white border border-slate-200/80 rounded-2xl p-4 shadow-[0_1px_3px_rgba(15,23,42,0.04)] flex flex-col justify-between gap-3">
                <div class="space-y-1.5">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] font-mono-num font-bold tracking-wider text-navy bg-navy/8 px-2 py-0.5 rounded-md">USERS &amp; SESSIONS</span>
                        <button type="button" onclick="switchWorkspaceTab('admin')" class="text-[11px] font-semibold text-teal hover:underline cursor-pointer">{{ $isEn ? 'Manage' : 'Kelola' }} &rarr;</button>
                    </div>
                    <div class="text-2xl font-heading font-extrabold font-mono-num text-navy">
                        {{ $activeUsersCount }}/{{ $totalUsersCount }} <span class="text-xs font-normal text-slate-500">{{ $isEn ? 'Active' : 'Aktif' }}</span>
                    </div>
                    <div class="text-[11px] font-mono-num text-slate-500">
                        <strong class="text-teal">{{ $activeSessionsCount }}</strong> {{ $isEn ? 'active sessions' : 'sesi login aktif' }} &bull; {{ $delegatedUsersCount }} {{ $isEn ? 'custom RBAC' : 'delegasi' }}
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 text-[10px] font-mono-num text-slate-400">
                    {{ $activeTemplatesCount }}/{{ ($allTemplates ?? collect())->count() }} {{ $isEn ? 'templates active' : 'template aktif' }}
                </div>
            </div>

            <div class="bg-white border border-slate-200/80 rounded-2xl p-4 shadow-[0_1px_3px_rgba(15,23,42,0.04)] flex flex-col justify-between gap-3">
                <div class="space-y-1.5">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] font-mono-num font-bold tracking-wider text-teal bg-teal/10 px-2 py-0.5 rounded-md">DATABASE ENGINE</span>
                        <span class="text-[10px] font-mono-num font-semibold text-navy">{{ $db['connection'] }}</span>
                    </div>
                    <div class="text-2xl font-heading font-extrabold font-mono-num text-navy">{{ $db['size_human'] }}</div>
                    <div class="text-[11px] font-mono-num text-slate-500">
                        {{ $db['total_tables'] }} {{ $isEn ? 'tables' : 'tabel' }} &bull; {{ number_format($db['total_rows'], 0, ',', '.') }} {{ $isEn ? 'rows' : 'baris' }}
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 text-[10px] font-mono-num text-slate-400 truncate">
                    {{ $db['database'] }}
                </div>
            </div>

            <div class="bg-white border border-slate-200/80 rounded-2xl p-4 shadow-[0_1px_3px_rgba(15,23,42,0.04)] flex flex-col justify-between gap-3">
                <div class="space-y-1.5">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] font-mono-num font-bold tracking-wider text-amber-800 bg-amber-50 px-2 py-0.5 rounded-md">BACKUP SNAPSHOTS</span>
                        <button type="button" onclick="switchWorkspaceTab('admin')" class="text-[11px] font-semibold text-teal hover:underline cursor-pointer">Backup &rarr;</button>
                    </div>
                    <div class="text-2xl font-heading font-extrabold font-mono-num text-navy">
                        {{ count($backupFiles ?? []) }} <span class="text-xs font-normal text-slate-500">Snapshot</span>
                    </div>
                    <div class="text-[11px] font-mono-num text-slate-500 truncate">
                        {{ $latestBackup ? $latestBackup['filename'] : ($isEn ? 'No snapshot yet' : 'Belum ada snapshot') }}
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 text-[10px] font-mono-num text-slate-400 truncate">
                    {{ $latestBackup ? $latestBackup['created_wita'] : 'storage/app/private/backups' }}
                </div>
            </div>
        </section>

        <!-- IT Control Split: Infrastructure Nodes + Security Audit Trail -->
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-5">
            <!-- Infrastructure Topology Table -->
            <div class="lg:col-span-7 bg-white border border-slate-200/80 rounded-2xl shadow-[0_1px_3px_rgba(15,23,42,0.04)] overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-heading font-bold text-navy">
                            {{ $isEn ? 'System Infrastructure & Network Nodes' : 'Status Node Infrastruktur & Topologi Sistem' }}
                        </h3>
                        <p class="text-xs text-slate-500">
                            {{ $isEn ? 'Live endpoint health and last check timestamps (WITA)' : 'Status teknis komponen server, database, storage & backup (WITA)' }}
                        </p>
                    </div>
                    <button type="button" onclick="switchWorkspaceTab('topology')" class="text-xs font-semibold text-teal hover:underline shrink-0 cursor-pointer">
                        {{ $isEn ? 'Manage Topology' : 'Kelola Topologi' }} &rarr;
                    </button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-left border-collapse text-xs">
                        <thead class="bg-slate-50/80 text-[10px] uppercase tracking-wider text-slate-500 border-b border-slate-100">
                            <tr>
                                <th class="py-3 px-5">{{ $isEn ? 'Component' : 'Komponen' }}</th>
                                <th class="py-3 px-5">{{ $isEn ? 'Technical Detail' : 'Detail Teknis / Host' }}</th>
                                <th class="py-3 px-5">{{ $isEn ? 'Checked (WITA)' : 'Cek Terakhir (WITA)' }}</th>
                                <th class="py-3 px-5 text-right">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($topologyComponents as $comp)
                                @php
                                    $tBadge = match($comp->status) {
                                        'healthy' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                        'warning' => 'bg-amber-50 text-amber-800 border-amber-200',
                                        default => 'bg-rose-50 text-crimson-dark border-rose-200',
                                    };
                                @endphp
                                <tr class="hover:bg-slate-50/70 transition">
                                    <td class="py-3.5 px-5 whitespace-nowrap">
                                        <div class="font-semibold text-navy">{{ $isEn ? $comp->name_en : $comp->name }}</div>
                                        <div class="text-[10px] font-mono-num text-slate-400 uppercase">{{ $comp->zone }}</div>
                                    </td>
                                    <td class="py-3.5 px-5 min-w-[220px]">
                                        <div class="text-slate-700 leading-snug">{{ $comp->it_technical_detail }}</div>
                                        @if ($comp->host_or_endpoint)
                                            <div class="text-[10px] font-mono-num text-teal mt-0.5">{{ $comp->host_or_endpoint }}</div>
                                        @endif
                                    </td>
                                    <td class="py-3.5 px-5 font-mono-num text-[11px] text-slate-500 whitespace-nowrap">
                                        {{ $comp->last_checked_at ? $comp->last_checked_at->copy()->timezone('Asia/Makassar')->format('d M Y, H:i:s').' WITA' : '-' }}
                                    </td>
                                    <td class="py-3.5 px-5 text-right whitespace-nowrap">
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold border {{ $tBadge }}">{{ strtoupper($comp->status) }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Security Audit Trail Snapshot -->
            <div class="lg:col-span-5 bg-white border border-slate-200/80 rounded-2xl shadow-[0_1px_3px_rgba(15,23,42,0.04)] overflow-hidden flex flex-col">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-heading font-bold text-navy">
                            {{ $isEn ? 'Latest Security & System Audit Trail' : 'Audit Trail Keamanan & Aktivitas Terbaru' }}
                        </h3>
                        <p class="text-xs text-slate-500">
                            {{ $isEn ? 'Recent Auth, RBAC, Backup & Report events' : 'Aktivitas Auth, RBAC, Backup, dan Laporan (WITA)' }}
                        </p>
                    </div>
                    <button type="button" onclick="switchWorkspaceTab('audit')" class="text-xs font-semibold text-teal hover:underline shrink-0 cursor-pointer">
                        {{ $isEn ? 'All Logs' : 'Semua Log' }} &rarr;
                    </button>
                </div>

                <div class="divide-y divide-slate-100 flex-1 overflow-y-auto max-h-[380px]">
                    @forelse ($auditLogs->take(8) as $log)
                        <div class="p-4 text-xs space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono-num font-semibold text-navy">{{ $log->event }}</span>
                                <span class="font-mono-num text-[10px] text-slate-400 shrink-0">{{ $log->created_at?->copy()->timezone('Asia/Makassar')->format('d M Y, H:i:s').' WITA' }}</span>
                            </div>
                            <p class="text-slate-600 leading-snug">{{ $log->description }}</p>
                            <div class="text-[11px] text-slate-400">
                                {{ $log->user?->name ?? 'System' }} &bull; {{ $log->module }} &bull; {{ $log->ip_address ?? '-' }}
                            </div>
                        </div>
                    @empty
                        <div class="p-6 text-center text-xs text-slate-400">-</div>
                    @endforelse
                </div>
            </div>
        </section>
    </div>
@elseif ($user->isGm())
    @include('workspace.partials.executive-view')
@else
    @php
        $card = 'bg-white border border-slate-200/80 rounded-2xl shadow-[0_1px_3px_rgba(15,23,42,0.04)]';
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
        $tone = [
            'slate' => ['bg-slate-50 border-slate-200', 'text-slate-700', 'ring-slate-400'],
            'amber' => ['bg-amber-50/70 border-amber-200', 'text-amber-700', 'ring-amber-400'],
            'cyan' => ['bg-cyan-50/70 border-cyan-200', 'text-teal', 'ring-cyan-400'],
            'emerald' => ['bg-emerald-50/70 border-emerald-200', 'text-emerald-700', 'ring-emerald-400'],
        ];
    @endphp
    <!-- Operational Dashboard (HOD & Staff) -->
    <div class="space-y-5">
        <!-- Header: peran dan tindakan utama -->
        <section class="{{ $card }} px-5 py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full {{ $user->isHod() ? 'bg-navy text-white' : 'bg-teal text-white' }} text-[10px] font-mono-num font-bold tracking-wider uppercase">
                    {{ $user->roleLabel($locale) }}
                </span>
                <span class="text-sm font-heading font-bold text-navy">{{ $user->scopeLabel($locale) }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                @if ($user->canCreateReports() && config('hotel.manual_reports'))
                    <button type="button" onclick="openReportEditor()" class="px-3.5 py-2 rounded-xl bg-navy hover:bg-navy-light text-white text-xs font-semibold transition cursor-pointer">
                        + {{ $isEn ? 'Create Report' : 'Input Laporan' }}
                    </button>
                @endif
                @if (! ($canPomec && $pomecInputOnly) && ($wastageInputOnly ?? false))
                    <button type="button" onclick="switchWorkspaceTab('wastage')" class="px-3.5 py-2 rounded-xl bg-navy hover:bg-navy-light text-white text-xs font-semibold transition cursor-pointer">
                        + {{ $isEn ? 'Input Data' : 'Input Data' }}
                    </button>
                @endif
                @if ($canPomec && $pomecInputOnly)
                    <button type="button" onclick="switchWorkspaceTab('pomec')" class="px-3.5 py-2 rounded-xl bg-navy hover:bg-navy-light text-white text-xs font-semibold transition cursor-pointer">
                        + {{ $isEn ? 'Input Data' : 'Input Data' }}
                    </button>
                @endif
                @if ($user->canReviewReports())
                    <button type="button" onclick="openStatusList('submitted')" class="px-3.5 py-2 rounded-xl border border-amber-200 bg-amber-50/80 hover:bg-amber-100 text-amber-800 text-xs font-semibold transition cursor-pointer">
                        {{ $isEn ? 'Review Queue' : 'Antrean Review' }} ({{ $pendingReviewCount }})
                    </button>
                @endif
                <button type="button" onclick="jumpToReportsPreset({ scrollToHistory: true })" class="px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-navy text-xs font-semibold transition cursor-pointer">
                    {{ $isEn ? 'History' : 'Histori' }}
                </button>
            </div>
        </section>

        <!-- Alur laporan: Draft → HOD → GM → Final -->
        <section class="{{ $card }} p-5 space-y-3">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="text-sm font-heading font-bold text-navy">{{ $isEn ? 'Report Flow' : 'Alur Laporan' }}</h2>
                <p class="text-[11px] text-slate-500">{{ $isEn ? 'Click a stage to open its reports.' : 'Klik tahap untuk membuka daftar laporannya.' }}</p>
            </div>
            <div class="grid grid-cols-2 md:grid-cols-[repeat(4,minmax(0,1fr))_auto_minmax(0,1fr)] items-stretch gap-2">
                @foreach ($flow as $i => [$key, $statuses, $label, $actor, $color, $mine])
                    @php [$bg, $text, $ring] = $tone[$color]; $n = $countOf($statuses); @endphp
                    <button type="button" onclick="openStatusList('{{ $key }}')"
                        class="relative text-left rounded-xl border px-3.5 py-3 transition hover:shadow-sm cursor-pointer {{ $bg }} {{ $mine && $n > 0 ? 'ring-2 '.$ring : '' }}">
                        <span class="block text-2xl font-heading font-extrabold font-mono-num {{ $text }}">{{ $n }}</span>
                        <span class="block text-xs font-semibold text-navy">{{ $label }}</span>
                        <span class="block text-[10px] text-slate-500">{{ $actor }}</span>
                        @if ($i < count($flow) - 1)
                            <span class="hidden md:block absolute -right-2 top-1/2 -translate-y-1/2 z-10 text-slate-300 text-base leading-none" aria-hidden="true">&rsaquo;</span>
                        @endif
                    </button>
                @endforeach
                <span class="hidden md:block w-px bg-slate-200 mx-1" aria-hidden="true"></span>
                <button type="button" onclick="openStatusList('returned')"
                    class="col-span-2 md:col-span-1 text-left rounded-xl border px-3.5 py-3 transition hover:shadow-sm cursor-pointer bg-rose-50/70 border-rose-200 {{ $isStaff && $returnedTotal > 0 ? 'ring-2 ring-rose-400' : '' }}">
                    <span class="block text-2xl font-heading font-extrabold font-mono-num text-crimson">{{ $returnedTotal }}</span>
                    <span class="block text-xs font-semibold text-navy">{{ $isEn ? 'Returned' : 'Dikembalikan' }}</span>
                    <span class="block text-[10px] text-slate-500">{{ $isEn ? 'Staff revises' : 'Staf merevisi' }}</span>
                </button>
            </div>
        </section>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
            @if ($canPomec || ($canWastage ?? false))
                <!-- Kalender kelengkapan input POMEC / Wastage (diisi workspace.js) -->
                <section id="dash-calendar" class="lg:col-span-7 {{ $card }} p-5 space-y-3 min-w-0">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-heading font-bold text-navy">{{ $isEn ? 'Input Completeness' : 'Kelengkapan Input' }}</h2>
                            <p class="text-[11px] text-slate-500">{{ $isEn ? 'Daily data per report type. Click a day to open it.' : 'Data harian per jenis laporan. Klik tanggal untuk membukanya.' }}</p>
                        </div>
                        <div class="inline-flex items-center gap-1">
                            <button type="button" data-dash-cal="-1" aria-label="{{ $isEn ? 'Previous month' : 'Bulan sebelumnya' }}" class="w-7 h-7 rounded-lg border border-slate-200 hover:bg-slate-50 text-navy cursor-pointer disabled:opacity-30 disabled:cursor-default">&lsaquo;</button>
                            <span id="dash-cal-month" class="min-w-28 text-center text-xs font-semibold text-navy"></span>
                            <button type="button" data-dash-cal="1" aria-label="{{ $isEn ? 'Next month' : 'Bulan berikutnya' }}" class="w-7 h-7 rounded-lg border border-slate-200 hover:bg-slate-50 text-navy cursor-pointer disabled:opacity-30 disabled:cursor-default">&rsaquo;</button>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <div id="dash-cal-grid" class="min-w-[520px] grid gap-[2px] text-[10px]"></div>
                    </div>
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-slate-500">
                        <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded-[3px] bg-emerald-500"></span>{{ $isEn ? 'Filled' : 'Terisi' }}</span>
                        <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded-[3px] border border-rose-300 bg-rose-50"></span>{{ $isEn ? 'Not filled yet' : 'Belum diisi' }}</span>
                        <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded-[3px] bg-slate-100"></span>{{ $isEn ? 'Upcoming' : 'Belum waktunya' }}</span>
                    </div>
                    <div id="dash-cal-summary" class="pt-3 border-t border-slate-100 space-y-1.5 text-xs"></div>
                </section>
            @endif

            <!-- Laporan terbaru: daftar ringkas -->
            <section class="{{ ($canPomec || ($canWastage ?? false)) ? 'lg:col-span-5' : 'lg:col-span-12' }} {{ $card }} overflow-hidden flex flex-col min-w-0">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-3">
                    <h2 class="text-sm font-heading font-bold text-navy">{{ $isEn ? 'Recent Reports' : 'Laporan Terbaru' }}</h2>
                    <button type="button" onclick="switchWorkspaceTab('reports')" class="text-xs font-semibold text-teal hover:text-navy transition cursor-pointer">
                        {{ $isEn ? 'View All' : 'Lihat Semua' }} &rarr;
                    </button>
                </div>
                <ul class="divide-y divide-slate-100">
                    @forelse ($reports->take(6) as $rpt)
                        @php [$cls, $lbl] = $statusBadgeMap[$rpt->status] ?? ['bg-slate-100 text-slate-700 border-slate-200', $rpt->status]; @endphp
                        <li>
                            <button type="button" onclick="openReportDetail({{ $rpt->id }})" class="w-full flex items-center gap-3 px-5 py-3 text-left hover:bg-slate-50/70 transition cursor-pointer">
                                <span class="min-w-0 grow">
                                    <span class="block text-xs font-semibold text-navy truncate" title="{{ $rpt->title }}">{{ $rpt->title }}</span>
                                    <span class="block text-[11px] font-mono-num text-slate-500 truncate">{{ $rpt->report_code }} · {{ $rpt->period_date->locale($locale)->translatedFormat('d M Y') }}</span>
                                </span>
                                <span class="shrink-0 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border whitespace-nowrap {{ $cls }}">{{ $lbl }}</span>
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
                            <h2 id="dash-trend-title" class="text-sm font-heading font-bold text-navy">{{ $isEn ? 'Utility Cost' : 'Biaya Utilitas' }}</h2>
                            <p id="dash-trend-note" class="text-[11px] text-slate-500"></p>
                        </div>
                        <button type="button" onclick="switchWorkspaceTab('pomec')" class="text-xs font-semibold text-teal hover:text-navy transition cursor-pointer">POMEC &rarr;</button>
                    </div>
                    <div class="relative h-64 w-full">
                        <canvas id="dash-pomec-trend-chart" role="img"></canvas>
                    </div>
                </section>

                <section class="lg:col-span-5 {{ $card }} p-5 space-y-3">
                    <h2 id="dash-pomec-title" class="text-sm font-heading font-bold text-navy">POMEC Control</h2>
                    {{-- Diisi workspace.js: biaya utilitas lalu pemakaian per utilitas, sama seperti ringkasan POMEC. --}}
                    <div>
                        <div class="text-[11px] text-slate-500">{{ $isEn ? 'Utility cost' : 'Biaya utilitas' }}</div>
                        <div id="dash-pomec-cost" class="text-lg font-heading font-extrabold font-mono-num text-navy">-</div>
                        <div class="flex flex-wrap gap-x-2 text-[11px]">
                            <span id="dash-pomec-note" class="text-slate-500"></span>
                            <span id="dash-pomec-trend"></span>
                        </div>
                    </div>
                    <div>
                        <div class="text-[11px] text-slate-500 pb-1">{{ $isEn ? 'Consumption' : 'Pemakaian' }}</div>
                        <ul id="dash-pomec-usage" class="divide-y divide-slate-100 text-xs"></ul>
                    </div>
                </section>
            @endif
        </div>
    </div>
@endif
