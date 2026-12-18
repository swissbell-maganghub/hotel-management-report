@extends('layouts.base')

@php
    $isEn = $locale === 'en';
    $card = 'bg-white dark:bg-[#161F2E] border border-slate-200/80 dark:border-white/10 rounded-2xl shadow-[0_6px_18px_-14px_rgba(15,41,66,0.35)]';
    $btn = 'inline-flex items-center gap-1.5 px-3 py-2 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-xs font-semibold text-navy dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-white/10 cursor-pointer';
    $field = 'h-9 px-3 text-xs rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#0F172A] text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-crimson/25 focus:border-crimson';
    $title = 'text-base font-heading font-extrabold text-navy dark:text-white';
    $segment = 'px-3.5 py-1.5 rounded-md text-xs font-semibold whitespace-nowrap text-slate-600 dark:text-slate-300 cursor-pointer aria-pressed:bg-white aria-pressed:text-navy aria-pressed:shadow-sm dark:aria-pressed:bg-white/20 dark:aria-pressed:text-white disabled:opacity-30 disabled:cursor-default';
    $step = 'shrink-0 w-9 h-9 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-base text-navy dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-white/10 cursor-pointer disabled:opacity-30 disabled:cursor-default';
    $backUrl = route('workspace.index', ['tab' => 'executive']);
@endphp

@section('title', $isEn ? 'Data Explorer' : 'Jelajah Data')

@section('body')
<div data-explorer-page data-locale="{{ $locale }}" data-metrics-url="{{ route('report-data.metrics') }}" data-explore-url="{{ route('report-data.explore') }}" data-report-url="{{ url('/pms-report/latest') }}" data-pinned="{{ implode(',', $pinned) }}" @if ($canManage) data-pin-url="{{ route('report-data.executive-figures') }}" @endif>
    {{-- Ikon 3D per laporan untuk dipakai JavaScript. --}}
    <template data-icon="featured">@include('workspace.partials.nav-icon', ['key' => 'chart-bar', 'threeD' => true, 'user' => auth()->user()])</template>
    @foreach (\App\Enums\PowerProReportType::cases() as $reportType)
        <template data-icon="{{ $reportType->value }}">@include('workspace.partials.nav-icon', ['key' => $reportType->icon(), 'threeD' => true, 'user' => auth()->user()])</template>
    @endforeach

    <div class="sticky top-0 z-30 bg-white dark:bg-[#111A29] border-b border-slate-200/80 dark:border-white/10 print:hidden">
        <div class="max-w-[96rem] mx-auto min-h-14 px-4 sm:px-6 lg:px-8 py-2 flex flex-wrap items-center justify-between gap-2">
            <nav class="flex items-center gap-2.5 min-w-0 text-xs" aria-label="Breadcrumb">
                <a href="{{ $backUrl }}" class="{{ $btn }} !px-2" aria-label="{{ $isEn ? 'Back' : 'Kembali' }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M15 19l-7-7 7-7"/></svg>
                </a>
                <img src="{{ asset('images/swissbel-icon.png') }}" alt="" class="w-7 h-7 rounded-lg">
                <a href="{{ $backUrl }}" class="font-semibold text-slate-500 hover:text-navy dark:hover:text-white">Executive Dashboard</a>
                <span class="text-slate-300" aria-hidden="true">/</span>
                <h1 class="font-bold text-navy dark:text-white">{{ $isEn ? 'Data Explorer' : 'Jelajah Data' }}</h1>
            </nav>
            <div class="flex flex-wrap items-center justify-end gap-2">
                @if ($canManage)
                    <span data-explorer="pin-status" role="status" class="text-xs font-semibold text-slate-500 dark:text-slate-400"></span>
                    <button type="button" data-explorer="pin" disabled class="px-4 py-2 rounded-lg exec-brand-btn text-xs font-bold hover:brightness-105 cursor-pointer disabled:opacity-50">{{ $isEn ? 'Show on Executive Dashboard' : 'Pasang di Executive Dashboard' }}</button>
                @endif
                <button type="button" data-explorer="export" class="{{ $btn }} disabled:opacity-50">{{ $isEn ? 'Download for Excel' : 'Unduh untuk Excel' }}</button>
            </div>
        </div>
    </div>

    <main class="max-w-[96rem] mx-auto p-4 sm:p-6 lg:px-8 space-y-6">
        {{-- Hanya dua pilihan: angka apa (IT Admin), tanggal berapa (semua). --}}
        <div class="{{ $card }} p-3 sm:p-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                @if ($canManage)
                    <button type="button" data-explorer="open-picker" class="px-5 py-2.5 rounded-lg exec-brand-btn text-sm font-bold hover:brightness-105 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed">+ {{ $isEn ? 'Choose figures' : 'Pilih angka' }}</button>
                @endif
                <div class="flex items-center gap-1">
                    <span class="mr-1 text-xs font-bold text-slate-500 dark:text-slate-400">{{ $isEn ? 'Report date' : 'Tanggal laporan' }}</span>
                    <button type="button" data-step="-1" class="{{ $step }}" aria-label="{{ $isEn ? 'Previous date' : 'Tanggal sebelumnya' }}">&lsaquo;</button>
                    <select data-explorer="date" class="{{ $field }} !text-sm font-bold" aria-label="{{ $isEn ? 'Report date' : 'Tanggal laporan' }}"></select>
                    <button type="button" data-step="1" class="{{ $step }}" aria-label="{{ $isEn ? 'Next date' : 'Tanggal berikutnya' }}">&rsaquo;</button>
                </div>
            </div>
            <p data-explorer="legend" class="text-xs leading-relaxed text-slate-500 dark:text-slate-400 empty:hidden"></p>
        </div>

        <div data-explorer="empty" class="hidden {{ $card }} px-4 py-16 flex-col items-center gap-3 text-center [&:not(.hidden)]:flex">
            <span class="exec-icon !w-16 !h-16" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => 'chart-bar', 'threeD' => true, 'user' => auth()->user()])</span>
            <p data-explorer="empty-text" class="text-sm text-slate-500"></p>
            @if (auth()->user()?->canAccessDataHub())
                <a href="{{ route('workspace.index', ['tab' => 'data_hub']) }}" class="mt-1 inline-flex items-center gap-1.5 px-4 py-2 rounded-lg exec-brand-btn text-xs font-bold hover:brightness-105">
                    {{ $isEn ? 'Open PMS Report' : 'Buka PMS Report' }} &rarr;
                </a>
            @endif
        </div>

        <div data-explorer="reports" class="grid items-start gap-x-4 gap-y-6 md:grid-cols-2 xl:grid-cols-3"></div>

        <section data-explorer="chart-box" class="hidden space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 data-explorer="title" class="{{ $title }}"></h2>
                    <p class="text-2xs text-slate-400">{{ $isEn ? 'Click any point on the chart or row in the table to inspect that date.' : 'Klik titik pada grafik atau baris pada tabel untuk melihat detail tanggal tersebut.' }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-3 print:hidden">
                    <div class="flex items-center gap-1.5">
                        <span class="text-2xs font-bold uppercase tracking-wider text-slate-400">{{ $isEn ? 'Chart' : 'Grafik' }}</span>
                        <div class="flex gap-1 p-1 rounded-lg bg-slate-200/60 dark:bg-white/5" role="group" aria-label="{{ $isEn ? 'Chart type' : 'Model grafik' }}">
                            <button type="button" data-chart-type="bar" class="{{ $segment }}">{{ $isEn ? 'Bar' : 'Batang' }}</button>
                            <button type="button" data-chart-type="line" class="{{ $segment }}">{{ $isEn ? 'Line' : 'Garis' }}</button>
                            <button type="button" data-chart-type="area" class="{{ $segment }}">Area</button>
                            <button type="button" data-chart-type="doughnut" class="{{ $segment }}">{{ $isEn ? 'Donut' : 'Donat' }}</button>
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="text-2xs font-bold uppercase tracking-wider text-slate-400">{{ $isEn ? 'Period' : 'Periode' }}</span>
                        <div class="flex gap-1 p-1 rounded-lg bg-slate-200/60 dark:bg-white/5" role="group" aria-label="{{ $isEn ? 'Figures charted' : 'Angka di grafik' }}">
                            <button type="button" data-measure="today_val" class="{{ $segment }}">{{ $isEn ? 'Daily' : 'Harian' }}</button>
                            <button type="button" data-measure="mtd_val" class="{{ $segment }}">{{ $isEn ? 'Month to date' : 'Bulan berjalan' }}</button>
                            <button type="button" data-measure="ytd_val" class="{{ $segment }}">{{ $isEn ? 'Year to date' : 'Tahun berjalan' }}</button>
                        </div>
                    </div>
                </div>
            </div>
            <div data-explorer="panels"></div>
            <div data-explorer="table" class="{{ $card }} max-h-[60vh] overflow-auto"></div>
        </section>
    </main>

    <dialog data-explorer="picker" aria-labelledby="picker-title" class="m-auto w-[min(56rem,calc(100vw-1rem))] p-0 rounded-2xl bg-white dark:bg-[#161F2E] text-slate-700 dark:text-slate-200 shadow-2xl backdrop:bg-slate-900/50">
        <div class="flex flex-col h-[min(42rem,88vh)]">
            <div class="p-4 space-y-3 border-b border-slate-100 dark:border-white/10">
                <div class="flex items-center justify-between gap-2">
                    <h2 id="picker-title" tabindex="-1" autofocus class="flex items-center gap-2.5 focus:outline-none text-base font-heading font-bold text-navy dark:text-white">
                        <span class="exec-icon !w-9 !h-9" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => 'chart-bar', 'threeD' => true, 'user' => auth()->user()])</span>
                        {{ $isEn ? 'Choose figures' : 'Pilih angka' }}
                        <span data-explorer="count" class="px-2 py-0.5 rounded-full bg-slate-100 dark:bg-white/10 text-xs font-mono-num font-semibold text-slate-500 dark:text-slate-300"></span>
                    </h2>
                    <button type="button" data-explorer="close-picker" aria-label="{{ $isEn ? 'Close' : 'Tutup' }}" class="w-8 h-8 rounded-lg text-xl leading-none text-slate-500 hover:bg-slate-100 dark:hover:bg-white/10 cursor-pointer">&times;</button>
                </div>
                <input type="search" data-explorer="search" class="{{ $field }} !h-10 !text-sm w-full" placeholder="{{ $isEn ? 'Search, e.g. food, occupancy...' : 'Cari, misal: food, occupancy...' }}" aria-label="{{ $isEn ? 'Search figures' : 'Cari angka' }}">
            </div>
            <div class="flex-1 min-h-0 flex flex-col sm:flex-row">
                <nav data-explorer="tabs" aria-label="{{ $isEn ? 'Reports' : 'Laporan' }}" class="shrink-0 flex sm:flex-col gap-1 p-2 overflow-x-auto sm:overflow-y-auto sm:w-56 bg-slate-50 dark:bg-white/[0.03] border-b sm:border-b-0 sm:border-r border-slate-100 dark:border-white/10"></nav>
                <div data-explorer="list" class="flex-1 min-w-0 min-h-0 overflow-y-auto px-3 pb-3"></div>
            </div>
            <div class="p-3 flex flex-wrap items-center gap-2 border-t border-slate-100 dark:border-white/10">
                <div data-explorer="chosen" class="flex-1 min-w-48 max-h-16 overflow-y-auto flex flex-wrap items-center gap-1.5"></div>
                <button type="button" data-explorer="clear" class="{{ $btn }}">{{ $isEn ? 'Clear all' : 'Kosongkan' }}</button>
                <button type="button" data-explorer="apply" class="px-6 py-2.5 rounded-lg exec-brand-btn text-sm font-bold hover:brightness-105 cursor-pointer disabled:opacity-50">{{ $isEn ? 'Show' : 'Tampilkan' }}</button>
            </div>
        </div>
    </dialog>
</div>
@endsection
