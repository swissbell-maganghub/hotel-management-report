@extends('layouts.base')

@php
    $isEn = $locale === 'en';
    // Hanya laporan yang menunggu tindakan pengguna ini: HOD mereview, GM menyetujui, staf merevisi.
    $needsMyAction = fn ($r) => $r->isReviewableBy($user) || $r->isApprovableBy($user)
        || ($r->status === 'returned' && $r->isEditableBy($user));
    $actionBadgeCount = $reports->filter($needsMyAction)->count();
    $totalReportsCount = max(1, $reports->count());
    $reviewedPct = (int) round(($reviewedCount / $totalReportsCount) * 100);
    $pendingPct = (int) round(($pendingReviewCount / $totalReportsCount) * 100);
    $returnedPct = (int) round(($returnedCount / $totalReportsCount) * 100);

    $allTabLabels = [
        'home' => 'Main Navigation',
        'dashboard' => match (true) {
            $user->canViewExecutiveDashboard() => 'System Overview',
            $user->isHod() => $isEn ? 'HOD Supervision' : 'Dashboard HOD',
            default => $isEn ? 'Tasks & Input' : 'Tugas & Kelengkapan',
        },
        'executive' => 'Executive Dashboard',
        'regional' => 'Regional Report',
        'whatsapp' => 'WhatsApp Revenue',
        'online' => 'Online Revenue Sync',
        'pomec' => 'POMEC Control',
        'topology' => 'System Topology',
        'admin' => 'User Management',
        'audit' => 'Audit Trail',
        'chatbot' => $isEn ? 'AI Chatbot' : 'Chatbot AI',
        'wastage' => 'Wastage Report', // [WASTAGE-REPORT] Menu Wastage Report (English)
        'receiving' => 'Receiving Analysis', // [RECEIVING-ANALYSIS] Modul Finance
        'data_hub' => 'PMS Report', // [DATA-HUB] Unggah terpusat laporan Power Pro
        'lost_breakage' => 'Lost & Breakage', // [LOST-BREAKAGE] Submenu F&B Lost & Breakage
    ];
    $tabLabels = array_intersect_key($allTabLabels, array_flip($allowedTabs));

    $bootstrapPayload = [
        'locale' => $locale,
        'activeTab' => $activeTab,
        'manualReports' => (bool) config('hotel.manual_reports'),
        'accessibleDepts' => ($accessibleDepts ?? $departments)->values(),
        'tabLabels' => $tabLabels,
        'user' => [
            'id' => $user->id,
            'name' => $user->name,
            'role' => $user->role,
            'department_id' => $user->department_id,
            'is_read_only' => (bool) $user->is_read_only,
            'inputtableDepartmentIds' => $user->inputtableDepartmentIds(),
            'reviewableDepartmentIds' => $user->reviewableDepartmentIds(),
        ],
        'templates' => $templates,
        'reports' => $pageReports,
        'reportHistories' => $reportHistories ?? [],
        // Nilai mentah database: cast per baris (ribuan meteran) memakan ratusan milidetik.
        'pomecRecords' => $pomecRecords->map(fn ($record) => ['reading_date' => substr($record->getRawOriginal('reading_date'), 0, 10)] + $record->getAttributes()),
        'pomecImports' => $pomecImports,
        'wastageCharts' => $wastageCharts ?? null, // [WASTAGE-REPORT]
        'wastageReports' => $wastageReportSummaries ?? [], // [WASTAGE-REPORT]
        'canReviewWastage' => $canReviewWastage ?? false, // [WASTAGE-REPORT]
        'canModifyWastage' => $canModifyWastage ?? false, // [WASTAGE-REPORT]
        'wastageRecords' => $wastageRecordsPayload ?? [],
        // [RECEIVING-ANALYSIS] Finance only
        'receivingBatches' => $receivingBatchSummaries ?? [],
        'receivingDocuments' => $receivingDocumentsPayload ?? [],
        'canModifyReceiving' => $canModifyReceiving ?? false,
        'canReviewReceiving' => $canReviewReceiving ?? false,
        'canApproveReceiving' => $canApproveReceiving ?? false,
        'receivingInputOnly' => $receivingInputOnly ?? false,
        // [DATA-HUB] Import terpusat + Data Explorer
        'canDataHub' => $canDataHub ?? false,
        'powerProCapabilities' => $powerProCapabilities ?? null,
        'dataHubWaitingCount' => $dataHubWaitingCount ?? 0,
        'powerProRoutes' => [
            'index' => route('powerpro.uploads.index'),
            'preview' => route('powerpro.preview'),
            'commit' => route('powerpro.commit'),
            'base' => url('/powerpro/uploads'),
            'report' => url('/pms-report'),
            'importAccess' => url('/data-hub/import-access'),
        ],
        'lostBreakageReports' => $lostBreakageReports ?? [], // [LOST-BREAKAGE]
        'lostBreakageRecords' => $lostBreakageRecords ?? [], // [LOST-BREAKAGE]
        'canModifyLostBreakage' => $canModifyLostBreakage ?? false, // [LOST-BREAKAGE]
        'canReviewLostBreakage' => $canReviewLostBreakage ?? false, // [LOST-BREAKAGE]
        'canDeleteLostBreakage' => $canDeleteLostBreakage ?? false, // [LOST-BREAKAGE]
        'managedUsers' => $managedUsers,
        'auditLogs' => $auditLogs,
        'backupFiles' => $backupFiles ?? [],
    ];
@endphp

@section('title', $tabLabels[$activeTab] ?? 'Dashboard')

@section('body')
@php
    // GM menggunakan Top Bar bersih + App Switcher (tanpa sidebar kiri) agar layar penuh & minim klik.
    // IT Admin / HOD / Staf tetap menggunakan sidebar karena memiliki banyak menu teknis/departemen.
    $useTopNav = $user->isGm();

    // Menu dikelompokkan per fungsi; modul departemen adalah menu biasa, tanpa sub-menu.
    // Staf/HOD satu departemen: menu datar; tiap departemen melapor lewat modulnya.
    $flatNav = ($accessibleDepts ?? collect())->count() === 1 && ($user->isStaff() || $user->isHod());
    $ownCode = $flatNav ? $accessibleDepts->first()->code : '';
    $ownModuleTabs = array_values(array_intersect(
        ['ENG' => ['pomec'], 'FNB' => ['wastage', 'lost_breakage'], 'FIN' => ['receiving']][$ownCode] ?? [],
        $allowedTabs
    ));
    $badgeTab = $ownModuleTabs[0] ?? null;

    if ($user->canViewExecutiveDashboard()) {
        $headedTabs = [
            ($isEn ? 'Main' : 'Utama') => ['home', 'executive', 'data_hub'],
            ($isEn ? 'Operations' : 'Operasional') => ['pomec', 'wastage', 'lost_breakage', 'receiving', 'regional', 'whatsapp', 'online'],
            ($isEn ? 'IT System & Technical' : 'Sistem & Teknis IT') => ['dashboard', 'topology', 'admin', 'audit', 'chatbot'],
        ];
    } else {
        $roleHeading = $user->isHod()
            ? ($isEn ? 'Department Supervision' : 'Supervisi Departemen')
            : ($isEn ? 'Staff Workspace' : 'Ruang Kerja Staf');
        $headedTabs = [
            $roleHeading => $flatNav
                ? array_merge(['home', 'data_hub', 'dashboard'], $ownModuleTabs)
                : $allowedTabs,
        ];
    }

    // [DATA-HUB] PMS Report = dashboard semua laporan; sub menunya satu halaman per laporan.
    $hubWaiting = (int) ($dataHubWaitingCount ?? 0);
    $hubCanManage = config('powerpro.department_access') && ($powerProCapabilities['can_manage_access'] ?? false) === true;
    $pmsSubnav = collect(($canDataHub ?? false) ? $user->allowedPowerProReportTypes() : [])->map(fn (\App\Enums\PowerProReportType $type) => [
        'key' => $type->value,
        'label' => $type->label($locale),
        'icon' => $type->icon(),
        'url' => route('workspace.index', ['tab' => 'data_hub', 'report' => $type->value]),
        'waiting' => (int) ($dataHubWaitingByType[$type->value] ?? 0),
    ])->values()->all();
    if ($hubCanManage) {
        $pmsSubnav[] = ['key' => 'access', 'label' => $isEn ? 'Upload Access' : 'Hak Unggah', 'icon' => 'shield-check', 'url' => route('workspace.index', ['tab' => 'data_hub', 'view' => 'access']), 'waiting' => 0];
    }
    $pmsCurrent = $pmsType?->value ?? (request()->query('view') === 'access' ? 'access' : '');

    $navGroups = [];
    foreach ($headedTabs as $heading => $tabs) {
        $tabs = array_values(array_intersect($tabs, $allowedTabs));
        if ($tabs !== []) {
            $navGroups[] = ['heading' => $heading, 'tabs' => $tabs];
        }
    }

    $gmOpsTabs = array_values(array_intersect(['pomec', 'wastage', 'lost_breakage', 'receiving', 'regional', 'whatsapp', 'online'], $allowedTabs));
    $gmOpsActive = in_array($activeTab, $gmOpsTabs, true);
@endphp
<div class="flex-1 flex min-h-0 relative" @if ($useTopNav) data-nav-mode="topnav" @endif>
    @unless ($useTopNav)
    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 z-30 bg-slate-900/40 backdrop-blur-xs hidden lg:hidden"></div>

    <!-- Collapsible Executive Sidebar -->
    <aside id="app-sidebar"
        class="fixed lg:sticky top-0 left-0 z-40 lg:z-20 h-screen w-64 bg-white border-r border-slate-200/80 flex flex-col justify-between transition-all duration-200 -translate-x-full lg:translate-x-0 shrink-0">
        {{-- Sidebar kecil/lebar dipasang sebelum digambar, supaya tidak menyusut di depan mata tiap pindah halaman. --}}
        <script>try { if (localStorage.getItem('sbwm_sidebar_collapsed') === '1') document.currentScript.parentElement.classList.add('sidebar-collapsed'); } catch (_) {}</script>
        <!-- Brand & Nav -->
        <div class="flex flex-col min-h-0 flex-1">
            <!-- Brand Header -->
            <div class="sidebar-brand-row h-16 px-4 border-b border-slate-100 flex items-center justify-between gap-2 shrink-0">
                <div class="flex items-center gap-3 min-w-0">
                    <img src="{{ asset('images/swissbel-icon.png') }}" alt="Swiss-Belhotel" class="w-9 h-9 rounded-xl shadow-2xs shrink-0 object-cover">
                    <div class="sidebar-text min-w-0">
                        <div class="text-xs font-heading font-extrabold text-navy leading-tight truncate">
                            Swiss-Belhotel
                        </div>
                        <div class="text-2xs text-slate-500 truncate">
                            Waterfront Makassar
                        </div>
                    </div>
                </div>
                <button type="button" id="sidebar-mobile-close" class="lg:hidden p-1.5 rounded-lg text-slate-400 hover:text-navy hover:bg-slate-100 cursor-pointer" aria-label="Close sidebar">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <!-- Navigation Links -->
            <div class="flex-1 overflow-y-auto px-3 py-4 space-y-4">
                @foreach ($navGroups as $gIdx => $navGroup)
                    <div class="space-y-1.5 {{ $gIdx > 0 ? 'pt-3 border-t border-slate-100' : '' }}" data-nav-group="{{ $gIdx }}">
                        <div class="sidebar-text px-3 pb-0.5 text-2xs font-semibold uppercase tracking-wider text-slate-400">
                            {{ $navGroup['heading'] }}
                        </div>

                        @foreach ($navGroup['tabs'] as $tabKey)
                            @php $isActive = $activeTab === $tabKey; @endphp
                            @if ($tabKey === 'data_hub')<div class="pms-menu"><div class="relative">@endif
                            <button type="button" data-tab="{{ $tabKey }}" onclick="{{ $tabKey === 'data_hub' ? "window.location.assign('".route('workspace.index', ['tab' => 'data_hub'])."')" : "switchWorkspaceTab('{$tabKey}')" }}"
                                title="{{ $tabLabels[$tabKey] }}"
                                class="workspace-tab-btn w-full flex items-center justify-between gap-1 px-3 py-2.5 rounded-xl text-xs font-semibold transition cursor-pointer {{ $isActive ? 'bg-navy text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100/80 hover:text-navy' }}">
                                <span class="flex items-center gap-2 min-w-0">
                                    <span class="nav-ico w-6 h-6" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $tabKey])</span>
                                    <span class="sidebar-text truncate">{{ $tabLabels[$tabKey] }}</span>
                                </span>
                                @if ($tabKey === $badgeTab)
                                    <span class="sidebar-text inline-flex items-center gap-1.5 shrink-0">
                                        <span id="reports-tab-badge" class="font-mono-num px-1.5 py-0.5 rounded-full text-2xs bg-crimson text-white leading-none {{ $actionBadgeCount > 0 ? '' : 'hidden' }}">
                                            {{ $actionBadgeCount }}
                                        </span>
                                    </span>
                                @elseif ($tabKey === 'data_hub')
                                    <span class="sidebar-text inline-flex items-center shrink-0">
                                        <span data-pp-badge="DATA_HUB" class="font-mono-num px-1.5 py-0.5 rounded-full text-2xs bg-amber-500 text-white leading-none {{ ($dataHubWaitingCount ?? 0) > 0 ? '' : 'hidden' }}">
                                            {{ $dataHubWaitingCount ?? 0 }}
                                        </span>
                                    </span>
                                @endif
                            </button>
                            @if ($tabKey === 'data_hub')
                                    <button type="button" id="pms-subnav-toggle" aria-expanded="true" aria-controls="pms-subnav"
                                        aria-label="{{ $isEn ? 'Show or hide report menus' : 'Buka atau lipat menu laporan' }}"
                                        class="sidebar-text group absolute right-2 top-1/2 -translate-y-1/2 w-7 h-7 inline-flex items-center justify-center rounded-lg text-slate-400 hover:bg-slate-900/10 dark:hover:bg-white/10 cursor-pointer">
                                        <svg class="w-3.5 h-3.5 transition-transform -rotate-90 group-aria-expanded:rotate-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                </div>
                                <div id="pms-subnav" class="pms-subnav">
                                    @unless ($pmsCurrent)
                                        <script>try { if (localStorage.getItem('sbwm_pms_menu') === '0') { document.currentScript.parentElement.classList.add('is-closed'); document.getElementById('pms-subnav-toggle').setAttribute('aria-expanded', 'false'); } } catch (_) {}</script>
                                    @endunless
                                    <div>
                                        <div class="pms-subnav-list mt-1 ml-6 max-h-64 overflow-y-auto border-l border-slate-200 dark:border-white/10">
                                            @foreach ($pmsSubnav as $item)
                                                <a href="{{ $item['url'] }}" data-pms-nav="{{ $item['key'] }}" title="{{ $item['label'] }}" @if ($item['key'] === $pmsCurrent) aria-current="page" @endif
                                                    class="-ml-px flex items-center gap-2 pl-4 pr-2 py-2 border-l-2 border-transparent rounded-r-lg text-xs font-medium text-slate-500 dark:text-slate-400 hover:text-navy dark:hover:text-white hover:bg-slate-100/70 dark:hover:bg-white/5 aria-[current=page]:border-crimson aria-[current=page]:bg-crimson/[0.06] aria-[current=page]:text-crimson-dark dark:aria-[current=page]:text-rose-300 aria-[current=page]:font-semibold">
                                                    <span class="nav-ico w-5 h-5 shrink-0" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $item['icon']])</span>
                                                    <span class="sidebar-text leading-snug">{{ $item['label'] }}</span>
                                                    <span data-pp-badge="{{ $item['key'] }}" class="sidebar-text ml-auto font-mono-num px-1.5 py-0.5 rounded-full text-2xs bg-amber-500 text-white leading-none {{ $item['waiting'] > 0 ? '' : 'hidden' }}">{{ $item['waiting'] }}</span>
                                                </a>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>
                            @endif
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>

        <!-- Sidebar Footer Scope Card -->
        <div class="p-3 border-t border-slate-100 sidebar-text">
            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                <div class="text-2xs font-semibold text-navy truncate">{{ $user->roleLabel($locale) }}</div>
                @unless ($user->hasFullAccess())
                    <div class="text-2xs text-slate-500 truncate">{{ $user->scopeLabel($locale) }}</div>
                @endunless
                @if ($user->canViewExecutiveDashboard())
                    <div class="flex items-center gap-1.5 text-2xs font-mono-num text-emerald-700 pt-0.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0"></span>
                        <span>Intranet / VPN HTTPS</span>
                    </div>
                @endif
            </div>
        </div>
    </aside>
    @endunless

    <!-- Right Workspace Column (Topbar + Content + Footer) -->
    <div class="flex-1 min-w-0 flex flex-col min-h-screen">
        <!-- Sticky Executive Topbar + Internal Hospitality Navigation Tabs -->
        <header class="sticky top-0 z-20 bg-white dark:bg-[#161F2E] border-b border-slate-200/80 dark:border-white/10 shrink-0">
            <div class="h-16 px-4 sm:px-6 {{ $useTopNav ? 'max-w-7xl w-full mx-auto' : '' }} flex items-center justify-between gap-3">
            @if ($useTopNav)
                {{-- GM Top Bar: App Switcher (9-titik) + Brand 1-Klik + Menu Utama 1-Baris (Tanpa Sidebar) --}}
                <div class="flex items-center gap-2 sm:gap-3 min-w-0">
                    <div class="relative" data-gm-menu-wrap>
                        <button type="button" id="gm-app-switcher-btn" data-gm-menu-trigger="app-switcher" aria-expanded="false" aria-controls="gm-app-switcher-panel"
                            title="{{ $isEn ? 'All modules' : 'Semua modul' }}"
                            class="w-9 h-9 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 hover:bg-slate-50 dark:hover:bg-white/10 text-slate-600 dark:text-slate-300 hover:text-navy dark:hover:text-white flex items-center justify-center transition cursor-pointer">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <circle cx="5" cy="5" r="2"/><circle cx="12" cy="5" r="2"/><circle cx="19" cy="5" r="2"/>
                                <circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/>
                                <circle cx="5" cy="19" r="2"/><circle cx="12" cy="19" r="2"/><circle cx="19" cy="19" r="2"/>
                            </svg>
                        </button>

                        <div id="gm-app-switcher-panel" data-gm-menu-panel="app-switcher"
                            class="hidden absolute left-0 mt-2 w-[22rem] sm:w-[26rem] max-w-[calc(100vw-2rem)] bg-white dark:bg-[#161F2E] border border-slate-200/90 dark:border-white/10 rounded-2xl shadow-[0_18px_48px_rgba(15,41,66,0.16)] p-4 z-50 space-y-4 max-h-[75vh] overflow-y-auto">
                            @foreach ($navGroups as $gIdx => $navGroup)
                                <div class="space-y-2 {{ $gIdx > 0 ? 'pt-3 border-t border-slate-100 dark:border-white/10' : '' }}">
                                    <div class="px-1 text-2xs font-bold uppercase tracking-wider text-slate-400">
                                        {{ $navGroup['heading'] }}
                                    </div>
                                    <div class="grid grid-cols-2 gap-1.5">
                                        @foreach ($navGroup['tabs'] as $tabKey)
                                            @php $isActive = $activeTab === $tabKey; @endphp
                                            <button type="button" data-tab="{{ $tabKey }}"
                                                onclick="{{ $tabKey === 'data_hub' ? "window.location.assign('".route('workspace.index', ['tab' => 'data_hub'])."')" : "switchWorkspaceTab('{$tabKey}')" }}"
                                                class="flex items-center gap-2 px-2.5 py-2 rounded-xl text-xs font-semibold text-left transition cursor-pointer {{ $isActive ? 'bg-navy text-white' : 'text-slate-700 dark:text-slate-200 hover:bg-slate-100/90 dark:hover:bg-white/10' }}">
                                                <span class="nav-ico w-5 h-5 shrink-0" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $tabKey])</span>
                                                <span class="truncate">{{ $tabLabels[$tabKey] }}</span>
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <button type="button" onclick="switchWorkspaceTab('executive')" class="flex items-center gap-2.5 min-w-0 text-left group cursor-pointer" title="Executive Dashboard">
                        <img src="{{ asset('images/swissbel-icon.png') }}" alt="Swiss-Belhotel" class="w-8 h-8 rounded-xl shadow-2xs shrink-0 object-cover">
                        <div class="min-w-0">
                            <div class="text-xs font-heading font-extrabold text-navy dark:text-white leading-tight truncate group-hover:text-crimson-dark transition">Swiss-Belhotel</div>
                            <div class="text-2xs text-slate-400 truncate hidden sm:block">Waterfront Makassar</div>
                        </div>
                    </button>
                    <h1 id="topbar-page-title" class="sr-only">{{ $tabLabels[$activeTab] ?? 'Executive Dashboard' }}</h1>

                    <nav class="hidden lg:flex items-center gap-1 ml-3 pl-3 border-l border-slate-200/80 dark:border-white/10" aria-label="{{ $isEn ? 'Primary navigation' : 'Navigasi utama' }}">
                        <button type="button" onclick="switchWorkspaceTab('executive')"
                            class="px-3 py-2 rounded-xl text-xs font-semibold transition cursor-pointer {{ $activeTab === 'executive' ? 'bg-navy text-white shadow-2xs' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/10 hover:text-navy dark:hover:text-white' }}">
                            Executive
                        </button>

                        @if ($canDataHub ?? false)
                            <div class="relative" data-gm-menu-wrap>
                                <button type="button" id="gm-pms-menu-btn" data-gm-menu-trigger="pms" aria-expanded="false" aria-controls="gm-pms-menu-panel"
                                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold transition cursor-pointer {{ $activeTab === 'data_hub' ? 'bg-navy text-white shadow-2xs' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/10 hover:text-navy dark:hover:text-white' }}">
                                    <span>{{ $isEn ? 'PMS Reports' : 'Laporan PMS' }}</span>
                                    @if (($dataHubWaitingCount ?? 0) > 0)
                                        <span data-pp-badge="DATA_HUB" class="font-mono-num px-1.5 py-0.5 rounded-full text-[10px] bg-amber-500 text-white leading-none">{{ $dataHubWaitingCount }}</span>
                                    @endif
                                    <svg class="w-3.5 h-3.5 opacity-70" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <div id="gm-pms-menu-panel" data-gm-menu-panel="pms"
                                    class="hidden absolute left-0 mt-2 w-64 bg-white dark:bg-[#161F2E] border border-slate-200/90 dark:border-white/10 rounded-2xl shadow-[0_16px_40px_rgba(15,41,66,0.14)] p-1.5 z-50 text-xs">
                                    <a href="{{ route('workspace.index', ['tab' => 'data_hub']) }}"
                                        class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl font-semibold text-navy dark:text-white hover:bg-slate-100/80 dark:hover:bg-white/10 transition">
                                        <span>{{ $isEn ? 'All PMS Reports' : 'Semua Laporan PMS' }}</span>
                                        <span class="text-2xs text-slate-400">&rarr;</span>
                                    </a>
                                    @if ($pmsSubnav !== [])
                                        <div class="my-1 border-t border-slate-100 dark:border-white/10"></div>
                                        @foreach ($pmsSubnav as $item)
                                            <a href="{{ $item['url'] }}" data-pms-nav="{{ $item['key'] }}"
                                                class="flex items-center gap-2 px-3 py-2 rounded-xl font-medium transition {{ $item['key'] === $pmsCurrent ? 'bg-crimson/10 text-crimson-dark dark:text-rose-300 font-semibold' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100/80 dark:hover:bg-white/10' }}">
                                                <span class="nav-ico w-4 h-4 shrink-0" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $item['icon']])</span>
                                                <span class="truncate">{{ $item['label'] }}</span>
                                                @if ($item['waiting'] > 0)
                                                    <span class="ml-auto font-mono-num px-1.5 py-0.5 rounded-full text-[10px] bg-amber-500 text-white leading-none">{{ $item['waiting'] }}</span>
                                                @endif
                                            </a>
                                        @endforeach
                                    @endif
                                </div>
                            </div>
                        @endif

                        @if ($gmOpsTabs !== [])
                            <div class="relative" data-gm-menu-wrap>
                                <button type="button" id="gm-ops-menu-btn" data-gm-menu-trigger="ops" aria-expanded="false" aria-controls="gm-ops-menu-panel"
                                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold transition cursor-pointer {{ $gmOpsActive ? 'bg-navy text-white shadow-2xs' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/10 hover:text-navy dark:hover:text-white' }}">
                                    <span>{{ $isEn ? 'Operations' : 'Operasional' }}</span>
                                    <svg class="w-3.5 h-3.5 opacity-70" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <div id="gm-ops-menu-panel" data-gm-menu-panel="ops"
                                    class="hidden absolute left-0 mt-2 w-56 bg-white dark:bg-[#161F2E] border border-slate-200/90 dark:border-white/10 rounded-2xl shadow-[0_16px_40px_rgba(15,41,66,0.14)] p-1.5 z-50 text-xs">
                                    @foreach ($gmOpsTabs as $opKey)
                                        <button type="button" onclick="switchWorkspaceTab('{{ $opKey }}')"
                                            class="w-full flex items-center gap-2 px-3 py-2 rounded-xl font-medium text-left transition cursor-pointer {{ $activeTab === $opKey ? 'bg-navy text-white font-semibold' : 'text-slate-700 dark:text-slate-200 hover:bg-slate-100/80 dark:hover:bg-white/10' }}">
                                            <span class="nav-ico w-4 h-4 shrink-0" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $opKey])</span>
                                            <span class="truncate">{{ $tabLabels[$opKey] }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </nav>
                </div>
            @else
                <div class="flex items-center gap-3 min-w-0">
                    <!-- Mobile Drawer Trigger -->
                    <button type="button" id="sidebar-mobile-open" class="lg:hidden p-2 rounded-xl border border-slate-200 text-slate-600 hover:text-navy hover:bg-slate-50 cursor-pointer" aria-label="Open menu">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    </button>

                    <!-- Desktop Collapse Toggle -->
                    <button type="button" id="sidebar-collapse-btn" title="{{ $isEn ? 'Toggle sidebar' : 'Ciutkan / Lebarkan sidebar' }}"
                        class="hidden lg:inline-flex p-2 rounded-xl border border-slate-200 text-slate-500 hover:text-navy hover:bg-slate-50 transition cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h10M4 18h16"/></svg>
                    </button>

                    <div class="min-w-0">
                        <div class="text-2xs font-medium text-slate-400 truncate">
                            Hotel Management Report System
                        </div>
                        <h1 id="topbar-page-title" class="text-sm sm:text-base font-heading font-extrabold text-navy leading-tight truncate">
                            {{ $tabLabels[$activeTab] ?? 'Dashboard' }}
                        </h1>
                    </div>
                </div>
            @endif

            <!-- Right Controls -->
            <div class="flex items-center gap-2.5 shrink-0">
                <!-- Live WITA Operational Clock Pill -->
                <div class="hidden 2xl:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200/90 text-2xs font-mono-num text-slate-600">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                    <span id="topbar-wita-clock" data-wita-clock>{{ now()->timezone('Asia/Makassar')->locale($locale)->translatedFormat('D, d M Y • H:i:s') }} WITA</span>
                </div>

                <!-- Actionable Notifications Bell -->
                <div class="relative" id="notif-container">
                    <button type="button" id="notif-btn" title="{{ $isEn ? 'Report notifications' : 'Notifikasi laporan' }}"
                        class="relative w-9 h-9 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 hover:text-navy flex items-center justify-center transition cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                        </svg>
                        <span id="notif-dot" class="absolute top-1.5 right-1.5 w-2 h-2 rounded-full bg-crimson {{ $actionBadgeCount > 0 ? '' : 'hidden' }}"></span>
                    </button>

                    <div id="notif-dropdown" class="dropdown-panel hidden absolute right-0 mt-2 w-80 bg-white border border-slate-200/90 rounded-2xl shadow-[0_16px_40px_rgba(15,41,66,0.14)] overflow-hidden z-50 text-xs">
                        <div class="px-4 py-3 bg-slate-50/80 border-b border-slate-100 flex items-center justify-between">
                            <span class="font-heading font-bold text-navy">{{ $isEn ? 'Actionable Reports' : 'Laporan Perlu Tindakan' }}</span>
                            <span id="notif-count-pill" class="font-mono-num text-2xs font-semibold px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200">{{ $actionBadgeCount }}</span>
                        </div>
                        <div id="notif-list" class="max-h-64 overflow-y-auto divide-y divide-slate-100"></div>
                    </div>
                </div>

                @if ($user->canCreateReports())
                    <button type="button" onclick="openReportEditor()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-navy hover:bg-navy-light text-white text-xs font-semibold transition cursor-pointer">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                        <span class="hidden sm:inline">{{ $isEn ? 'New Report' : 'Buat Laporan' }}</span>
                    </button>
                @endif

                <!-- Theme Switcher (Light / Dark) -->
                <button type="button"
                        data-theme-toggle
                        data-label-dark="{{ ($locale ?? 'id') === 'en' ? 'Switch to Dark Mode' : 'Aktifkan Mode Gelap' }}"
                        data-label-light="{{ ($locale ?? 'id') === 'en' ? 'Switch to Light Mode' : 'Aktifkan Mode Terang' }}"
                        aria-label="{{ ($locale ?? 'id') === 'en' ? 'Toggle Dark Mode' : 'Ubah Tema Tampilan' }}"
                        aria-pressed="false"
                        title="{{ ($locale ?? 'id') === 'en' ? 'Switch to Dark Mode' : 'Aktifkan Mode Gelap' }}"
                        class="sbwm-theme-toggle inline-flex items-center justify-center w-8 h-8 rounded-full bg-slate-100 border border-slate-200 text-slate-600 hover:text-navy hover:bg-slate-200/70 transition cursor-pointer shrink-0">
                    <svg data-theme-icon="moon" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
                    </svg>
                    <svg data-theme-icon="sun" class="w-4 h-4 hidden text-amber-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="4"/>
                        <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/>
                    </svg>
                </button>

                <!-- Bilingual Switcher (ID | EN) -->
                <div class="inline-flex rounded-full bg-slate-100 p-0.5 border border-slate-200 text-xs font-semibold">
                    <a href="{{ route('locale.switch', 'id') }}" class="px-2.5 py-1 rounded-full transition {{ $locale === 'id' ? 'bg-navy text-white' : 'text-slate-600 hover:text-navy' }}">ID</a>
                    <a href="{{ route('locale.switch', 'en') }}" class="px-2.5 py-1 rounded-full transition {{ $locale === 'en' ? 'bg-navy text-white' : 'text-slate-600 hover:text-navy' }}">EN</a>
                </div>

                <!-- User Account Dropdown -->
                <div class="relative" id="user-menu-container">
                    <button type="button" id="user-menu-btn"
                        class="inline-flex items-center gap-2 pl-2 pr-2.5 py-1.5 rounded-xl border border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50/80 transition cursor-pointer">
                        <span class="w-7 h-7 rounded-lg bg-navy/10 text-navy font-heading font-bold text-xs flex items-center justify-center shrink-0">
                            {{ strtoupper(substr($user->name, 0, 2)) }}
                        </span>
                        <span class="hidden md:block text-left leading-tight">
                            <span class="block text-xs font-semibold text-navy">{{ $user->name }}</span>
                            <span class="block text-2xs text-teal">{{ $user->roleLabel($locale) }}</span>
                        </span>
                        <svg id="user-menu-chevron" class="w-3.5 h-3.5 text-slate-400 transition-transform duration-150" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>

                    <div id="user-menu-dropdown" class="dropdown-panel hidden absolute right-0 mt-2 w-68 bg-white border border-slate-200/90 rounded-2xl shadow-[0_16px_40px_rgba(15,41,66,0.14)] overflow-hidden z-50 text-xs">
                        <div class="px-4 py-3 bg-slate-50/80 border-b border-slate-100 space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-heading font-bold text-navy truncate">{{ $user->name }}</span>
                                <span class="font-mono-num text-2xs font-semibold px-2 py-0.5 rounded-full bg-teal/10 text-teal border border-teal/20 shrink-0">
                                    {{ strtoupper($user->role) }}
                                </span>
                            </div>
                            @unless ($user->hasFullAccess())
                                <div class="text-2xs text-slate-500 truncate">{{ $user->scopeLabel($locale) }}</div>
                            @endunless
                            @if ($user->canViewExecutiveDashboard())
                                <div class="inline-flex items-center gap-1.5 text-2xs font-mono-num text-emerald-700">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    <span>LAN / VPN HTTPS</span>
                                </div>
                            @endif
                        </div>
                        <div class="p-1.5 space-y-0.5">
                            <button type="button" onclick="closeUserMenu(); openModal('modal-change-password')"
                                class="w-full text-left px-3 py-2 rounded-xl hover:bg-slate-100/80 text-slate-700 font-medium flex items-center gap-2.5 transition cursor-pointer">
                                <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                                <span>{{ $isEn ? 'Change Password' : 'Ubah Kata Sandi' }}</span>
                            </button>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="w-full text-left px-3 py-2 rounded-xl hover:bg-rose-50 text-crimson-dark font-semibold flex items-center gap-2.5 transition cursor-pointer">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                                    <span>{{ $isEn ? 'Sign Out' : 'Keluar Sistem' }}</span>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            </div>

            @php
                // Tab navigasi global ala aplikasi perhotelan internal.
                $headerCoreOrder = $user->canViewExecutiveDashboard()
                    ? ['executive']
                    : ['home', 'dashboard'];
                $headerRevenueOrder = ['regional', 'whatsapp', 'online'];

                $headerCoreTabs = array_values(array_intersect($headerCoreOrder, $allowedTabs));
                $headerRevenueTabs = array_values(array_intersect($headerRevenueOrder, $allowedTabs));
                $headerTabShortLabels = [
                    'home' => $isEn ? 'Home' : 'Beranda',
                    'dashboard' => $tabLabels['dashboard'] ?? 'Overview',
                    'executive' => 'Executive',
                    'regional' => 'Regional',
                    'whatsapp' => 'WA Revenue',
                    'online' => 'Online Sync',
                ];
            @endphp

            @if (! $useTopNav && ($headerCoreTabs !== [] || $headerRevenueTabs !== []))
                <nav id="workspace-header-tabs"
                    aria-label="{{ $isEn ? 'Hospitality module navigation' : 'Navigasi modul perhotelan' }}"
                    class="border-t border-slate-100 bg-slate-50/70 px-4 sm:px-6 py-2">
                    <div class="workspace-header-tabs-scroll flex items-center gap-2 overflow-x-auto pb-1 -mb-1">
                        @foreach ($headerCoreTabs as $hTab)
                            @php $hActive = $activeTab === $hTab; @endphp
                            <button type="button"
                                data-header-tab="{{ $hTab }}"
                                onclick="switchWorkspaceTab('{{ $hTab }}')"
                                aria-current="{{ $hActive ? 'page' : 'false' }}"
                                title="{{ $tabLabels[$hTab] ?? $headerTabShortLabels[$hTab] }}"
                                class="workspace-header-tab {{ $hActive ? 'is-active' : '' }}">
                                <span class="nav-ico w-5 h-5" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $hTab, 'threeD' => true])</span>
                                <span>{{ $headerTabShortLabels[$hTab] ?? ($tabLabels[$hTab] ?? ucfirst($hTab)) }}</span>
                            </button>
                        @endforeach

                        @if ($headerCoreTabs !== [] && $headerRevenueTabs !== [])
                            <span class="mx-1 h-5 w-px bg-slate-200/90 shrink-0" aria-hidden="true"></span>
                        @endif

                        @foreach ($headerRevenueTabs as $hTab)
                            @php $hActive = $activeTab === $hTab; @endphp
                            <button type="button"
                                data-header-tab="{{ $hTab }}"
                                onclick="switchWorkspaceTab('{{ $hTab }}')"
                                aria-current="{{ $hActive ? 'page' : 'false' }}"
                                title="{{ $tabLabels[$hTab] ?? $headerTabShortLabels[$hTab] }}"
                                class="workspace-header-tab {{ $hActive ? 'is-active' : '' }}">
                                <span class="nav-ico w-5 h-5" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $hTab, 'threeD' => true])</span>
                                <span>{{ $headerTabShortLabels[$hTab] ?? ($tabLabels[$hTab] ?? ucfirst($hTab)) }}</span>
                            </button>
                        @endforeach
                    </div>
                </nav>
            @endif
        </header>

        <!-- Main Executive Content -->
        <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 py-6 space-y-6">
            <!-- Tab Panels -->
            <section id="tab-panel-home" data-home-intro="{{ ($activeTab === 'home' && session()->pull('home_intro_pending')) ? '1' : '0' }}" class="workspace-panel {{ $activeTab === 'home' ? '' : 'hidden' }}">
                @include('workspace.partials.tab-home')
            </section>

            {{-- Halaman selain modul hanya dirender saat dibuka (datanya pun baru diambil saat itu). --}}
            @if ($activeTab === 'dashboard')
                <section id="tab-panel-dashboard" class="workspace-panel">
                    @include('workspace.partials.tab-dashboard')
                </section>
            @endif

            @if ($activeTab === 'executive')
                <section id="tab-panel-executive" class="workspace-panel">
                    @include('workspace.partials.tab-executive')
                </section>
            @endif

            @if ($canPomec)
                <section id="tab-panel-pomec" class="workspace-panel {{ $activeTab === 'pomec' ? '' : 'hidden' }}">
                    @include('workspace.partials.tab-pomec')
                </section>
            @endif

            @if ($activeTab === 'topology')
                <section id="tab-panel-topology" class="workspace-panel">
                    @include('workspace.partials.tab-topology')
                </section>
            @endif

            @if ($activeTab === 'admin')
                <section id="tab-panel-admin" class="workspace-panel">
                    @include('workspace.partials.tab-admin')
                </section>
            @endif

            @if ($activeTab === 'audit')
                <section id="tab-panel-audit" class="workspace-panel">
                    @include('workspace.partials.tab-audit')
                </section>
            @endif

            @if (! empty($chatbotAdmin) && $activeTab === 'chatbot')
                <section id="tab-panel-chatbot" class="workspace-panel">
                    @include('workspace.partials.admin-chatbot', ['kb' => $chatbotAdmin['knowledge'], 'ins' => $chatbotAdmin['insights']])
                </section>
            @endif

            {{-- [WASTAGE-REPORT] Tab Panel Wastage Report --}}
            @if ($canWastage)
                <section id="tab-panel-wastage" class="workspace-panel {{ $activeTab === 'wastage' ? '' : 'hidden' }}">
                    @include('workspace.partials.tab-wastage')
                </section>
            @endif

            {{-- [RECEIVING-ANALYSIS] Tab Panel Receiving Analysis (Finance) --}}
            @if ($canReceiving)
                <section id="tab-panel-receiving" class="workspace-panel {{ $activeTab === 'receiving' ? '' : 'hidden' }}">
                    @include('workspace.partials.tab-receiving')
                </section>
            @endif

            {{-- [DATA-HUB] Halaman PMS Report hanya dirender saat dibuka; pindah ke sana dari menu lain memuat halamannya. --}}
            @if (($canDataHub ?? false) && $activeTab === 'data_hub')
                <section id="tab-panel-data_hub" class="workspace-panel">
                    @include('workspace.partials.tab-data-hub')
                </section>
            @endif

            {{-- [EXECUTIVE-MODULES] Regional Report, WhatsApp Revenue & Online Revenue Sync (GM & IT Admin) --}}
            @if ($activeTab === 'regional')
                <section id="tab-panel-regional" class="workspace-panel">
                    @include('workspace.partials.tab-regional')
                </section>
            @endif

            @if ($activeTab === 'whatsapp')
                <section id="tab-panel-whatsapp" class="workspace-panel">
                    @include('workspace.partials.tab-whatsapp')
                </section>
            @endif

            @if ($activeTab === 'online')
                <section id="tab-panel-online" class="workspace-panel">
                    @include('workspace.partials.tab-online')
                </section>
            @endif

            {{-- [LOST-BREAKAGE] Tab Panel Lost & Breakage --}}
            @if ($canLostBreakage ?? false)
                <section id="tab-panel-lost_breakage" class="workspace-panel {{ $activeTab === 'lost_breakage' ? '' : 'hidden' }}">
                    @include('workspace.partials.tab-lost-breakage')
                </section>
            @endif
        </main>

        <!-- Executive Footer -->
        <footer class="mt-auto bg-white border-t border-slate-200/80 px-4 sm:px-6 py-4 {{ $useTopNav ? 'pb-24 lg:pb-4' : 'pb-20 sm:pb-4 lg:pr-64' }}">
            <div class="max-w-7xl mx-auto flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs text-slate-500">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span class="font-semibold text-navy">Swiss-Belhotel Waterfront Makassar</span>
                    <span>&bull;</span>
                    <span>Hotel Management Report System</span>
                </div>
                <div class="flex flex-wrap items-center gap-3 text-2xs">
                    @if ($user->canViewExecutiveDashboard())
                        <span class="inline-flex items-center gap-1.5 font-mono-num text-emerald-700">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                            <span>LAN / VPN HTTPS</span>
                        </span>
                        <span class="text-slate-300">|</span>
                    @endif
                    <span class="font-mono-num">WITA (UTC+8)</span>
                    <span class="text-slate-300">|</span>
                    <span>IT Department &copy; {{ date('Y') }}</span>
                </div>
            </div>
        </footer>
    </div>
</div>

@if ($useTopNav)
    {{-- GM Mobile / Tablet Bottom Navigation Bar (1-Klik di Ibu Jari) --}}
    <nav id="gm-mobile-bottom-nav" aria-label="{{ $isEn ? 'Mobile navigation' : 'Navigasi seluler' }}"
        class="exec-no-print lg:hidden fixed bottom-0 inset-x-0 z-30 bg-white/95 dark:bg-[#161F2E]/95 backdrop-blur border-t border-slate-200/80 dark:border-white/10 px-2 py-1.5">
        <div class="grid grid-cols-4 gap-1 max-w-md mx-auto">
            <button type="button" onclick="switchWorkspaceTab('executive')"
                class="flex flex-col items-center justify-center gap-0.5 py-1.5 rounded-xl text-[11px] font-semibold transition cursor-pointer {{ $activeTab === 'executive' ? 'text-navy dark:text-white bg-slate-100 dark:bg-white/10' : 'text-slate-500 dark:text-slate-400' }}">
                <span class="nav-ico w-5 h-5" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => 'executive'])</span>
                <span>Executive</span>
            </button>

            @if ($canDataHub ?? false)
                <a href="{{ route('workspace.index', ['tab' => 'data_hub']) }}"
                    class="flex flex-col items-center justify-center gap-0.5 py-1.5 rounded-xl text-[11px] font-semibold transition {{ $activeTab === 'data_hub' ? 'text-navy dark:text-white bg-slate-100 dark:bg-white/10' : 'text-slate-500 dark:text-slate-400' }}">
                    <span class="nav-ico w-5 h-5" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => 'data_hub'])</span>
                    <span>PMS</span>
                </a>
            @else
                <button type="button" onclick="switchWorkspaceTab('home')"
                    class="flex flex-col items-center justify-center gap-0.5 py-1.5 rounded-xl text-[11px] font-semibold transition cursor-pointer {{ $activeTab === 'home' ? 'text-navy dark:text-white bg-slate-100 dark:bg-white/10' : 'text-slate-500 dark:text-slate-400' }}">
                    <span class="nav-ico w-5 h-5" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => 'home'])</span>
                    <span>{{ $isEn ? 'Home' : 'Beranda' }}</span>
                </button>
            @endif

            @php $firstOpsTab = $gmOpsTabs[0] ?? 'home'; @endphp
            <button type="button" onclick="switchWorkspaceTab('{{ $firstOpsTab }}')"
                class="flex flex-col items-center justify-center gap-0.5 py-1.5 rounded-xl text-[11px] font-semibold transition cursor-pointer {{ $gmOpsActive ? 'text-navy dark:text-white bg-slate-100 dark:bg-white/10' : 'text-slate-500 dark:text-slate-400' }}">
                <span class="nav-ico w-5 h-5" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $firstOpsTab])</span>
                <span>{{ $isEn ? 'Ops' : 'Operasional' }}</span>
            </button>

            <button type="button" data-gm-menu-trigger="app-switcher"
                class="flex flex-col items-center justify-center gap-0.5 py-1.5 rounded-xl text-[11px] font-semibold text-slate-500 dark:text-slate-400 hover:text-navy transition cursor-pointer">
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <circle cx="5" cy="5" r="2"/><circle cx="12" cy="5" r="2"/><circle cx="19" cy="5" r="2"/>
                    <circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/>
                    <circle cx="5" cy="19" r="2"/><circle cx="12" cy="19" r="2"/><circle cx="19" cy="19" r="2"/>
                </svg>
                <span>Menu</span>
            </button>
        </div>
    </nav>
@endif

<!-- Modals & Floating AI Assistant -->
@include('workspace.partials.modals')
@include('workspace.partials.chat-widget')

<script id="workspace-bootstrap" type="application/json">@json($bootstrapPayload)</script>
@endsection
