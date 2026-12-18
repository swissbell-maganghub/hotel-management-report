@php
    // Main Navigation: launchpad ubin ikon ala Power Pro PMS (minim teks, langsung 1 layar).
    $isEn = ($locale ?? 'id') === 'en';
    $witaNow = now()->timezone('Asia/Makassar');
    $hour = (int) $witaNow->format('G');
    $greeting = $isEn
        ? ($hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening'))
        : ($hour < 11 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat siang' : ($hour < 18 ? 'Selamat sore' : 'Selamat malam')));

    $navTabs = collect($navGroups ?? [])->pluck('tabs')->flatten()->all();

    $sections = [
        [
            'title' => $isEn ? 'Main' : 'Utama',
            'tabs' => array_values(array_intersect(['executive', 'data_hub', 'dashboard'], $navTabs)),
        ],
        [
            'title' => $isEn ? 'Operations' : 'Operasional',
            'tabs' => array_values(array_intersect(['pomec', 'wastage', 'lost_breakage', 'receiving', 'regional', 'whatsapp', 'online'], $navTabs)),
        ],
        [
            'title' => $isEn ? 'IT System' : 'Sistem IT',
            'tabs' => array_values(array_intersect(['topology', 'admin', 'audit', 'chatbot'], $navTabs)),
        ],
    ];
    $sections = array_values(array_filter($sections, fn (array $s): bool => $s['tabs'] !== []));

    $submittedToday = $reports->filter(fn ($r) => $r->submitted_at?->timezone('Asia/Makassar')->isSameDay($witaNow))->count();
    $awaitingTotal = $pendingReviewCount + $awaitingGmCount;
    $pmsWaiting = (int) ($dataHubWaitingCount ?? 0);
@endphp

<div class="space-y-5" data-main-nav>
    {{-- Status bar tipis ala PMS --}}
    <section class="bg-white dark:bg-[#161F2E] border border-slate-200/80 dark:border-white/10 rounded-xl px-4 py-3 flex flex-wrap items-center justify-between gap-3 shadow-[0_1px_2px_rgba(15,23,42,0.04)]">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 min-w-0">
            <h2 class="text-sm font-heading font-extrabold text-navy dark:text-white truncate">
                {{ $greeting }}, {{ $user->name }}
            </h2>
            <span class="px-2 py-0.5 rounded-md text-2xs font-semibold bg-navy/8 text-navy dark:bg-white/10 dark:text-slate-200">
                {{ $user->roleLabel($locale) }}
            </span>
            <span class="text-xs text-slate-400 dark:text-slate-500 font-mono-num" data-wita-clock>
                {{ $witaNow->locale($locale)->translatedFormat('d M Y · H:i:s') }} WITA
            </span>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-50 dark:bg-white/5 border border-slate-200/70 dark:border-white/10 text-slate-600 dark:text-slate-300">
                <span class="font-mono-num font-bold text-navy dark:text-white">{{ $submittedToday }}</span>
                <span class="text-2xs">{{ $isEn ? 'Today' : 'Hari ini' }}</span>
            </span>
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-50 dark:bg-white/5 border border-slate-200/70 dark:border-white/10 text-slate-600 dark:text-slate-300">
                <span class="font-mono-num font-bold text-navy dark:text-white">{{ $awaitingTotal }}</span>
                <span class="text-2xs">{{ $isEn ? 'Pending' : 'Menunggu' }}</span>
            </span>
            <button type="button" onclick="event.stopPropagation(); document.getElementById('notif-btn').click()"
                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border transition cursor-pointer {{ $actionBadgeCount > 0
                    ? 'bg-crimson/10 border-crimson/30 text-crimson-dark dark:bg-rose-500/15 dark:border-rose-400/30 dark:text-rose-300'
                    : 'bg-slate-50 dark:bg-white/5 border-slate-200/70 dark:border-white/10 text-slate-600 dark:text-slate-300 hover:border-slate-300' }}">
                <span class="font-mono-num font-bold">{{ $actionBadgeCount }}</span>
                <span class="text-2xs font-semibold">{{ $isEn ? 'Action' : 'Tindakan' }}</span>
            </button>
        </div>
    </section>

    {{-- Ubin modul ikon-sentris (tanpa teks panjang) --}}
    <div class="bg-white dark:bg-[#161F2E] border border-slate-200/80 dark:border-white/10 rounded-2xl p-5 sm:p-6 space-y-6 shadow-[0_1px_3px_rgba(15,23,42,0.04)]">
        @foreach ($sections as $section)
            <section class="space-y-3">
                <div class="flex items-center gap-3">
                    <h3 class="text-2xs font-extrabold uppercase tracking-widest text-slate-400 dark:text-slate-500 shrink-0">
                        {{ $section['title'] }}
                    </h3>
                    <span class="h-px flex-1 bg-slate-100 dark:bg-white/10" aria-hidden="true"></span>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-3">
                    @foreach ($section['tabs'] as $tabKey)
                        @php
                            $label = $tabLabels[$tabKey] ?? ucfirst($tabKey);
                            $badge = $tabKey === 'data_hub' ? $pmsWaiting : 0;
                        @endphp
                        <button type="button" onclick="openDeptModule('{{ $tabKey }}')" title="{{ $label }}"
                            class="group relative flex flex-col items-center justify-center gap-2.5 rounded-xl border border-slate-200/80 dark:border-white/10 bg-slate-50/50 dark:bg-white/[0.02] px-3 py-5 text-center transition duration-150 hover:bg-white dark:hover:bg-white/[0.06] hover:border-navy/35 dark:hover:border-white/25 hover:shadow-sm focus:outline-none focus:ring-2 focus:ring-crimson/25 cursor-pointer">
                            @if ($badge > 0)
                                <span class="absolute top-2.5 right-2.5 font-mono-num px-1.5 py-0.5 rounded-full text-2xs font-bold bg-amber-500 text-white leading-none">{{ $badge }}</span>
                            @endif
                            <span class="w-12 h-12 rounded-xl flex items-center justify-center bg-white dark:bg-[#1E293B] border border-slate-200/70 dark:border-white/10 shadow-2xs transition-transform duration-150 group-hover:scale-105" aria-hidden="true">
                                <span class="w-7 h-7 flex items-center justify-center">@include('workspace.partials.nav-icon', ['key' => $tabKey, 'threeD' => true])</span>
                            </span>
                            <span class="text-xs font-bold text-navy dark:text-slate-100 group-hover:text-crimson-dark dark:group-hover:text-rose-300 leading-tight line-clamp-2 transition-colors">
                                {{ $label }}
                            </span>
                        </button>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
</div>
