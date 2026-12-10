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
        'reports' => match (true) {
            $user->isStaff() => $isEn ? 'My Reports & Input' : 'Laporan & Input',
            $user->isHod() => $isEn ? 'Review & Reports' : 'Verifikasi & Laporan',
            default => $isEn ? 'Department Reports' : 'Laporan Departemen',
        },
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
        'drr' => 'Daily Revenue Report', // [POWERPRO-IMPORT] Sub-modul Finance (DRR)
        'rs' => 'Room Statistic Report', // [POWERPRO-IMPORT] Sub-modul Front Office (RS)
        'lost_breakage' => 'Lost & Breakage', // [LOST-BREAKAGE] Submenu F&B Lost & Breakage
    ];
    // Staf & HOD satu departemen: menu laporan memakai nama departemennya (sidebar dan judul topbar).
    if (($user->isStaff() || $user->isHod()) && ($accessibleDepts ?? collect())->count() === 1) {
        $ownDeptName = $accessibleDepts->first()->localizedName($locale);
        $allTabLabels['reports'] = $isEn ? $ownDeptName.' Reports' : 'Laporan '.$ownDeptName;
    }
    $tabLabels = array_intersect_key($allTabLabels, array_flip($allowedTabs));

    $bootstrapPayload = [
        'locale' => $locale,
        'activeTab' => $activeTab,
        'activeReportDept' => $activeReportDept ?? '',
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
        'reports' => $reports,
        'reportHistories' => $reportHistories ?? [],
        'pomecRecords' => $pomecRecords,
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
        // [POWERPRO-IMPORT] Sub-modul Finance (DRR) & Front Office (RS)
        'canPowerPro' => $canPowerPro ?? false,
        'canDrr' => $canDrr ?? false,
        'canRs' => $canRs ?? false,
        'powerProUploads' => $powerProUploads ?? [],
        'powerProCapabilities' => $powerProCapabilities ?? null,
        'drrWaitingCount' => $drrWaitingCount ?? 0,
        'rsWaitingCount' => $rsWaitingCount ?? 0,
        'powerProRoutes' => [
            'index' => route('powerpro.uploads.index'),
            'preview' => route('powerpro.preview'),
            'commit' => route('powerpro.commit'),
            'base' => url('/powerpro/uploads'),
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
<div class="flex-1 flex min-h-0 relative">
    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 z-30 bg-slate-900/40 backdrop-blur-xs hidden lg:hidden"></div>

    <!-- Collapsible Executive Sidebar -->
    <aside id="app-sidebar"
        class="fixed lg:sticky top-0 left-0 z-40 lg:z-20 h-screen w-64 bg-white border-r border-slate-200/80 flex flex-col justify-between transition-all duration-200 -translate-x-full lg:translate-x-0 shrink-0">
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
                @php
                    // GM/IT Admin: Laporan → baris departemen (overview) → modul departemen sebagai sub-menu.
                    // Staf/HOD satu departemen: menu datar; ENG/FNB melapor lewat modulnya, jadi tanpa menu Laporan.
                    $deptModules = collect([
                        'ENG' => [['tab' => 'pomec', 'label' => 'POMEC Control']],
                        'FNB' => [['tab' => 'wastage', 'label' => 'Wastage Report'], ['tab' => 'lost_breakage', 'label' => 'Lost & Breakage']],
                        'FIN' => [['tab' => 'drr', 'label' => 'Daily Revenue Report'], ['tab' => 'receiving', 'label' => 'Receiving Analysis']],
                        'FO' => [['tab' => 'rs', 'label' => 'Room Statistic Report']],
                    ])->map(fn ($items) => array_values(array_filter(
                        $items,
                        fn ($item) => in_array($item['tab'], $allowedTabs, true)
                    )))->filter();

                    $moduleTabs = $deptModules->flatten(1)->pluck('tab')->all();
                    $onReportsArea = in_array($activeTab, ['reports', ...$moduleTabs], true);
                    $singleDeptUser = ($accessibleDepts ?? collect())->count() === 1;
                    $flatNav = $singleDeptUser && ($user->isStaff() || $user->isHod());
                    $ownCode = $flatNav ? $accessibleDepts->first()->code : null;
                    $ownModuleTabs = array_column($deptModules->get($ownCode, []), 'tab');
                    $ownReportsViaModule = in_array($ownCode, ['ENG', 'FNB'], true) && $ownModuleTabs !== [];
                    $badgeTab = $ownReportsViaModule ? $ownModuleTabs[0] : 'reports';
                    $showReportsSubmenu = ! $flatNav && (($accessibleDepts ?? collect())->count() > 1
                        || ($accessibleDepts ?? collect())->contains(fn ($d) => $deptModules->has($d->code)));
                    $submenuInitiallyOpen = $onReportsArea;

                    // Pengelompokan navigasi berdasarkan fokus layer peran:
                    // - GM & IT Admin: Grup 1 Eksekutif & Operasional, Grup 2 Sistem & Teknis IT (Audit Trail khusus IT Admin)
                    // - HOD: Supervisi Departemen
                    // - Staff: Ruang Kerja Staf
                    if ($user->canViewExecutiveDashboard()) {
                        $navGroups = [
                            [
                                'heading' => $isEn ? 'Executive & Operations' : 'Eksekutif & Operasional',
                                'tabs' => array_values(array_intersect(['home', 'executive', 'reports', 'regional', 'whatsapp', 'online'], $allowedTabs)),
                            ],
                            [
                                'heading' => $isEn ? 'IT System & Technical' : 'Sistem & Teknis IT',
                                'tabs' => array_values(array_intersect(['dashboard', 'topology', 'admin', 'audit', 'chatbot'], $allowedTabs)),
                            ],
                        ];
                    } else {
                        $roleHeading = $user->isHod()
                            ? ($isEn ? 'Department Supervision' : 'Supervisi Departemen')
                            : ($isEn ? 'Staff Workspace' : 'Ruang Kerja Staf');
                        $roleTabs = $flatNav
                            ? array_merge(['home', 'dashboard'], $ownReportsViaModule ? [] : ['reports'], $ownModuleTabs)
                            : array_filter($allowedTabs, fn ($t) => ! in_array($t, $moduleTabs, true));
                        $navGroups = [
                            [
                                'heading' => $roleHeading,
                                'tabs' => array_values(array_intersect($roleTabs, $allowedTabs)),
                            ],
                        ];
                    }
                @endphp

                @foreach ($navGroups as $gIdx => $navGroup)
                    <div class="space-y-1.5 {{ $gIdx > 0 ? 'pt-3 border-t border-slate-100' : '' }}" data-nav-group="{{ $gIdx }}">
                        <div class="sidebar-text px-3 pb-0.5 text-2xs font-semibold uppercase tracking-wider text-slate-400">
                            {{ $navGroup['heading'] }}
                        </div>

                        @foreach ($navGroup['tabs'] as $tabKey)
                            @php
                                $isActive = $activeTab === $tabKey || (! $flatNav && $tabKey === 'reports' && in_array($activeTab, $moduleTabs, true));
                            @endphp
                            <button type="button" data-tab="{{ $tabKey }}" onclick="{{ $tabKey === 'reports' ? 'openReportsMenu()' : "switchWorkspaceTab('{$tabKey}', { toggleSubmenu: true })" }}"
                                title="{{ $tabLabels[$tabKey] }}"
                                @if ($tabKey === 'reports' && $showReportsSubmenu)
                                    aria-expanded="{{ $submenuInitiallyOpen ? 'true' : 'false' }}"
                                @endif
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
                                        @if ($tabKey === 'reports' && $showReportsSubmenu)
                                            <svg id="sidebar-reports-chevron" class="w-3.5 h-3.5 opacity-70 transition-transform duration-150 {{ $submenuInitiallyOpen ? 'rotate-180' : '' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                            </svg>
                                        @endif
                                    </span>
                                @elseif ($tabKey === 'drr' || $tabKey === 'rs')
                                    @php $ppModWaiting = $tabKey === 'drr' ? ($drrWaitingCount ?? 0) : ($rsWaitingCount ?? 0); @endphp
                                    <span class="sidebar-text inline-flex items-center shrink-0">
                                        <span data-pp-badge="{{ strtoupper($tabKey) }}" class="font-mono-num px-1.5 py-0.5 rounded-full text-2xs bg-amber-500 text-white leading-none {{ $ppModWaiting > 0 ? '' : 'hidden' }}">
                                            {{ $ppModWaiting }}
                                        </span>
                                    </span>
                                @endif
                            </button>

                            @if ($tabKey === 'reports' && $showReportsSubmenu)
                                @php
                                    $currentSidebarDept = $activeReportDept ?? '';
                                    $sidebarRowBase = 'sidebar-dept-btn w-full flex items-center gap-2 pl-2 pr-1.5 py-1.5 rounded-lg text-2xs leading-none transition cursor-pointer';
                                    $sidebarRowActive = 'bg-navy/10 text-navy font-semibold';
                                    $sidebarRowIdle = 'text-slate-500 font-medium hover:bg-slate-100/80 hover:text-navy';
                                    $sidebarCountBase = 'shrink-0 inline-flex items-center justify-center min-w-[1.4rem] h-5 px-1.5 rounded-full font-mono-num text-2xs font-bold leading-none';
                                @endphp
                                <div id="sidebar-reports-submenu" class="sidebar-text mt-1 ml-4 pl-3 border-l border-slate-200/80 space-y-0.5 pb-1 {{ $submenuInitiallyOpen ? '' : 'hidden' }}">
                                    @foreach ($accessibleDepts as $subDept)
                                        @php
                                            $subCount = $reports->where('department_id', $subDept->id)->count();
                                            $moduleItems = $deptModules->get($subDept->code, []);
                                            // Baris departemen = overview laporannya; menyala juga saat modul anaknya dibuka.
                                            $isSubActive = ($activeTab === 'reports' && $currentSidebarDept === $subDept->code)
                                                || in_array($activeTab, array_column($moduleItems, 'tab'), true);
                                            $subName = $subDept->localizedName($locale);
                                        @endphp
                                        <button type="button" data-sidebar-dept="{{ $subDept->code }}" onclick="selectReportDepartment('{{ $subDept->code }}')" title="{{ $subName }} ({{ $subCount }})"
                                            class="{{ $sidebarRowBase }} {{ $isSubActive ? $sidebarRowActive : $sidebarRowIdle }}">
                                            <span class="flex-1 min-w-0 truncate text-left">{{ $subName }}</span>
                                            <span data-sidebar-dept-count="{{ $subDept->code }}" class="{{ $sidebarCountBase }} {{ $isSubActive ? 'bg-navy text-white' : 'bg-white border border-slate-200 text-slate-600' }}">{{ $subCount }}</span>
                                        </button>
                                        @foreach ($moduleItems as $moduleItem)
                                            @php
                                                $isModActive = $activeTab === $moduleItem['tab'];
                                                $modDisplayLabel = $moduleItem['label'];
                                            @endphp
                                            <button type="button" data-sidebar-module="{{ $moduleItem['tab'] }}" onclick="openDeptModule('{{ $moduleItem['tab'] }}')" title="{{ $modDisplayLabel }}"
                                                class="sidebar-module-btn w-full flex items-center gap-2 ml-3 pl-3 pr-1.5 border-l border-slate-200 rounded-r-lg py-1.5 text-2xs leading-none transition cursor-pointer {{ $isModActive ? 'text-navy font-semibold bg-navy/5' : 'text-slate-500 font-medium hover:bg-slate-100/80 hover:text-navy' }}"
                                                style="width: calc(100% - 0.75rem)">
                                                <span class="nav-ico w-4 h-4" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $moduleItem['tab']])</span>
                                                <span class="flex-1 min-w-0 truncate text-left">{{ $modDisplayLabel }}</span>
                                                @if (in_array($moduleItem['tab'], ['drr', 'rs'], true))
                                                    @php $subModWaiting = $moduleItem['tab'] === 'drr' ? ($drrWaitingCount ?? 0) : ($rsWaitingCount ?? 0); @endphp
                                                    <span data-pp-badge="{{ strtoupper($moduleItem['tab']) }}" class="shrink-0 font-mono-num px-1.5 py-0.5 rounded-full text-2xs bg-amber-500 text-white leading-none {{ $subModWaiting > 0 ? '' : 'hidden' }}">{{ $subModWaiting }}</span>
                                                @endif
                                            </button>
                                        @endforeach
                                    @endforeach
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

    <!-- Right Workspace Column (Topbar + Content + Footer) -->
    <div class="flex-1 min-w-0 flex flex-col min-h-screen">
        <!-- Sticky Executive Topbar + Internal Hospitality Navigation Tabs -->
        <header class="sticky top-0 z-20 bg-white border-b border-slate-200/80 shrink-0">
            <div class="h-16 px-4 sm:px-6 flex items-center justify-between gap-3">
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

            <!-- Right Controls -->
            <div class="flex items-center gap-2.5 shrink-0">
                <!-- Topbar Quick Search -->
                <div class="hidden xl:block relative w-56">
                    <input id="topbar-quick-search" type="text"
                        placeholder="{{ $isEn ? 'Quick search reports...' : 'Cari cepat laporan...' }}"
                        class="w-full pl-8 pr-3 py-1.5 text-xs rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal transition">
                    <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/>
                    </svg>
                </div>

                <!-- Live WITA Operational Clock Pill -->
                <div class="hidden 2xl:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200/90 text-2xs font-mono-num text-slate-600">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                    <span id="topbar-wita-clock" data-wita-clock>{{ now()->timezone('Asia/Makassar')->format('D, d M Y • H:i:s') }} WITA</span>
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
                // Tab navigasi global ala aplikasi perhotelan internal: POMEC/Wastage/Receiving tetap di bawah Laporan Departemen.
                $headerCoreOrder = $user->canViewExecutiveDashboard()
                    ? ['executive', 'reports']
                    : ['home', 'dashboard', 'reports'];
                $headerRevenueOrder = ['regional', 'whatsapp', 'online'];

                $headerCoreTabs = array_values(array_intersect($headerCoreOrder, $allowedTabs));
                $headerRevenueTabs = array_values(array_intersect($headerRevenueOrder, $allowedTabs));
                $headerTabShortLabels = [
                    'home' => $isEn ? 'Home' : 'Beranda',
                    'dashboard' => $tabLabels['dashboard'] ?? 'Overview',
                    'executive' => 'Executive',
                    'reports' => $user->canViewExecutiveDashboard()
                        ? ($isEn ? 'Department Reports' : 'Laporan Departemen')
                        : ($tabLabels['reports'] ?? 'Reports'),
                    'regional' => 'Regional',
                    'whatsapp' => 'WA Revenue',
                    'online' => 'Online Sync',
                ];
            @endphp

            @if ($headerCoreTabs !== [] || $headerRevenueTabs !== [])
                <nav id="workspace-header-tabs"
                    aria-label="{{ $isEn ? 'Hospitality module navigation' : 'Navigasi modul perhotelan' }}"
                    class="border-t border-slate-100 bg-slate-50/70 px-4 sm:px-6 py-2">
                    <div class="workspace-header-tabs-scroll flex items-center gap-2 overflow-x-auto pb-1 -mb-1">
                        @foreach ($headerCoreTabs as $hTab)
                            @php
                                $hActive = $activeTab === $hTab || ($hTab === 'reports' && in_array($activeTab, $moduleTabs, true));
                                $hOnclick = $hTab === 'reports' ? 'openReportsMenu()' : "switchWorkspaceTab('{$hTab}')";
                            @endphp
                            <button type="button"
                                data-header-tab="{{ $hTab }}"
                                onclick="{{ $hOnclick }}"
                                aria-current="{{ $hActive ? 'page' : 'false' }}"
                                title="{{ $tabLabels[$hTab] ?? $headerTabShortLabels[$hTab] }}"
                                class="workspace-header-tab {{ $hActive ? 'is-active' : '' }}">
                                <span class="nav-ico w-5 h-5" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $hTab, 'threeD' => true])</span>
                                <span>{{ $headerTabShortLabels[$hTab] ?? ($tabLabels[$hTab] ?? ucfirst($hTab)) }}</span>
                                @if ($hTab === $badgeTab)
                                    <span id="header-reports-tab-badge" class="workspace-header-tab__badge font-mono-num px-1.5 py-0.5 rounded-full text-2xs bg-crimson text-white leading-none {{ $actionBadgeCount > 0 ? '' : 'hidden' }}">
                                        {{ $actionBadgeCount }}
                                    </span>
                                @endif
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
            <!-- KPI Row (2 cols mobile, 4 cols desktop) -->
            @php
                // Ringkasan semua departemen: hanya kalau ada lebih dari satu departemen dan belum memilih salah satu.
                $showOverview = ($accessibleDepts ?? collect())->count() > 1 && ($activeReportDept ?? '') === '';
                // Hanya di ringkasan semua departemen; dashboard dan halaman lain punya ringkasan sendiri.
                // Modul eksekutif (Regional/WhatsApp/Online Revenue) juga punya kepala halaman sendiri.
                $hideKpi = in_array($activeTab, ['regional', 'whatsapp', 'online'], true)
                    || ! ($activeTab === 'reports' && $showOverview);
            @endphp
            <section id="report-kpi-row" class="grid grid-cols-2 lg:grid-cols-4 gap-4 {{ $hideKpi ? 'hidden' : '' }}">
                    <div class="bg-white border border-slate-200/80 rounded-2xl p-4 sm:p-5 shadow-[0_6px_18px_-10px_rgba(15,41,66,0.28)] space-y-2.5">
                        <div class="text-xs font-medium text-slate-500">{{ $isEn ? 'Awaiting HOD Review' : 'Menunggu Review HOD' }}</div>
                        <div class="flex items-baseline justify-between">
                            <div class="text-2xl font-heading font-extrabold font-mono-num text-amber-600" id="kpi-pending">{{ $pendingReviewCount }}</div>
                            <span class="text-2xs font-mono-num text-amber-700 font-semibold">Submitted</span>
                        </div>
                        <div class="w-full h-1.5 rounded-full bg-slate-100 overflow-hidden">
                            <div class="h-full bg-amber-500 rounded-full" style="width: {{ $pendingPct }}%"></div>
                        </div>
                    </div>

                    <div class="bg-white border border-slate-200/80 rounded-2xl p-4 sm:p-5 shadow-[0_6px_18px_-10px_rgba(15,41,66,0.28)] space-y-2.5">
                        <div class="text-xs font-medium text-slate-500">{{ $isEn ? 'Returned to Staff' : 'Dikembalikan Revisi' }}</div>
                        <div class="flex items-baseline justify-between">
                            <div class="text-2xl font-heading font-extrabold font-mono-num text-crimson" id="kpi-returned">{{ $returnedCount }}</div>
                            <span class="text-2xs font-mono-num text-crimson-dark font-semibold">Returned</span>
                        </div>
                        <div class="w-full h-1.5 rounded-full bg-slate-100 overflow-hidden">
                            <div class="h-full bg-crimson rounded-full" style="width: {{ $returnedPct }}%"></div>
                        </div>
                    </div>

                    <div class="bg-white border border-slate-200/80 rounded-2xl p-4 sm:p-5 shadow-[0_6px_18px_-10px_rgba(15,41,66,0.28)] space-y-2.5">
                        <div class="text-xs font-medium text-slate-500">{{ $isEn ? 'Total Reports' : 'Total Laporan' }}</div>
                        <div class="flex items-baseline justify-between">
                            <div class="text-2xl font-heading font-extrabold font-mono-num text-navy" id="kpi-total">{{ $reports->count() }}</div>
                            <span class="text-2xs font-mono-num text-emerald-700 font-semibold" id="kpi-reviewed-pct">{{ $reviewedPct }}% Final</span>
                        </div>
                        <div class="w-full h-1.5 rounded-full bg-slate-100 overflow-hidden">
                            <div id="kpi-reviewed-bar" class="h-full bg-emerald-600 rounded-full" style="width: {{ $reviewedPct }}%"></div>
                        </div>
                    </div>

                    <div class="bg-white border border-slate-200/80 rounded-2xl p-4 sm:p-5 shadow-[0_6px_18px_-10px_rgba(15,41,66,0.28)] space-y-2.5">
                        {{-- Biaya utilitas untuk HOD dan GM; selain itu tampilkan laporan final yang disetujui GM. --}}
                        @if ($canPomec && ! $pomecInputOnly)
                            <div id="kpi-pomec-title" class="text-xs font-medium text-slate-500">{{ $isEn ? 'Utility Cost' : 'Biaya Utilitas' }}</div>
                            <div id="kpi-pomec-cost" class="text-2xl font-heading font-extrabold font-mono-num text-teal">-</div>
                            <div class="flex flex-wrap gap-x-2 text-2xs font-mono-num">
                                <span id="kpi-pomec-note" class="text-slate-500"></span>
                                <span id="kpi-pomec-trend"></span>
                            </div>
                        @else
                            <div class="text-xs font-medium text-slate-500">{{ $isEn ? 'Final Reports' : 'Laporan Final' }}</div>
                            <div class="flex items-baseline justify-between">
                                <div class="text-2xl font-heading font-extrabold font-mono-num text-emerald-700">{{ $reviewedCount }}</div>
                                <span class="text-2xs font-mono-num text-emerald-700 font-semibold">{{ $isEn ? 'GM approved' : 'Disetujui GM' }}</span>
                            </div>
                            @unless ($user->hasFullAccess())
                                <div class="text-2xs text-slate-500">{{ $user->scopeLabel($locale) }}</div>
                            @endunless
                        @endif
                    </div>
            </section>

            <!-- Tab Panels -->
            <section id="tab-panel-home" class="workspace-panel {{ $activeTab === 'home' ? '' : 'hidden' }}">
                @include('workspace.partials.tab-home')
            </section>

            <section id="tab-panel-dashboard" class="workspace-panel {{ $activeTab === 'dashboard' ? '' : 'hidden' }}">
                @include('workspace.partials.tab-dashboard')
            </section>

            @if (in_array('executive', $allowedTabs, true))
                <section id="tab-panel-executive" class="workspace-panel {{ $activeTab === 'executive' ? '' : 'hidden' }}">
                    @include('workspace.partials.tab-executive')
                </section>
            @endif

            <section id="tab-panel-reports" class="workspace-panel {{ $activeTab === 'reports' ? '' : 'hidden' }}">
                @include('workspace.partials.tab-reports')
            </section>

            @if ($canPomec)
                <section id="tab-panel-pomec" class="workspace-panel {{ $activeTab === 'pomec' ? '' : 'hidden' }}">
                    @include('workspace.partials.tab-pomec')
                </section>
            @endif

            @if (in_array('topology', $allowedTabs, true))
                <section id="tab-panel-topology" class="workspace-panel {{ $activeTab === 'topology' ? '' : 'hidden' }}">
                    @include('workspace.partials.tab-topology')
                </section>
            @endif

            @if (in_array('admin', $allowedTabs, true))
                <section id="tab-panel-admin" class="workspace-panel {{ $activeTab === 'admin' ? '' : 'hidden' }}">
                    @include('workspace.partials.tab-admin')
                </section>
            @endif

            @if (in_array('audit', $allowedTabs, true))
                <section id="tab-panel-audit" class="workspace-panel {{ $activeTab === 'audit' ? '' : 'hidden' }}">
                    @include('workspace.partials.tab-audit')
                </section>
            @endif

            @if (! empty($chatbotAdmin) && in_array('chatbot', $allowedTabs, true))
                <section id="tab-panel-chatbot" class="workspace-panel {{ $activeTab === 'chatbot' ? '' : 'hidden' }}">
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

            {{-- [POWERPRO-IMPORT] Sub-modul Daily Revenue Report (Finance) & Room Statistic Report (Front Office) --}}
            @if ($canDrr ?? false)
                <section id="tab-panel-drr" class="workspace-panel {{ $activeTab === 'drr' ? '' : 'hidden' }}">
                    @include('workspace.partials.tab-powerpro-module', ['moduleType' => 'DRR'])
                </section>
            @endif

            @if ($canRs ?? false)
                <section id="tab-panel-rs" class="workspace-panel {{ $activeTab === 'rs' ? '' : 'hidden' }}">
                    @include('workspace.partials.tab-powerpro-module', ['moduleType' => 'RS'])
                </section>
            @endif

            @if ($canPowerPro ?? false)
                @include('workspace.partials.powerpro-detail-modal')
            @endif

            {{-- [EXECUTIVE-MODULES] Regional Report, WhatsApp Revenue & Online Revenue Sync (GM & IT Admin) --}}
            @if (in_array('regional', $allowedTabs, true))
                <section id="tab-panel-regional" class="workspace-panel {{ $activeTab === 'regional' ? '' : 'hidden' }}">
                    @include('workspace.partials.tab-regional')
                </section>
            @endif

            @if (in_array('whatsapp', $allowedTabs, true))
                <section id="tab-panel-whatsapp" class="workspace-panel {{ $activeTab === 'whatsapp' ? '' : 'hidden' }}">
                    @include('workspace.partials.tab-whatsapp')
                </section>
            @endif

            @if (in_array('online', $allowedTabs, true))
                <section id="tab-panel-online" class="workspace-panel {{ $activeTab === 'online' ? '' : 'hidden' }}">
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
        <footer class="mt-auto bg-white border-t border-slate-200/80 px-4 sm:px-6 py-4 pb-20 sm:pb-4 lg:pr-64">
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

<!-- Modals & Floating AI Assistant -->
@include('workspace.partials.modals')
@include('workspace.partials.chat-widget')

<script id="workspace-bootstrap" type="application/json">@json($bootstrapPayload)</script>
@endsection
