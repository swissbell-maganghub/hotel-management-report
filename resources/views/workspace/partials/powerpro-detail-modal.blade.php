{{-- [POWERPRO-IMPORT] Modal detail metrik & approval bersama untuk Daily Revenue Report (DRR) dan Room Statistic Report (RS). --}}
@php
    $isEn = ($locale ?? 'id') === 'en';
    $ppField = 'px-3 py-2 text-xs rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#0F172A] text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal';
@endphp

<div id="powerpro-detail-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs" role="dialog" aria-modal="true" aria-labelledby="pp-modal-title">
    <div class="bg-white dark:bg-[#161F2E] border border-slate-200/80 dark:border-white/10 rounded-2xl shadow-2xl w-full max-w-7xl max-h-[92vh] flex flex-col overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 dark:border-white/10 flex items-center justify-between gap-3 shrink-0">
            <div class="min-w-0">
                <h3 id="pp-modal-title" class="text-sm font-heading font-extrabold text-navy dark:text-white truncate">Detail Laporan</h3>
                <p id="pp-modal-subtitle" class="text-2xs text-slate-500 dark:text-slate-400 truncate"></p>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <button type="button" id="pp-modal-delete-btn"
                    class="hidden inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-rose-200 dark:border-rose-400/30 bg-rose-50 dark:bg-rose-500/10 hover:bg-rose-100 dark:hover:bg-rose-500/20 text-xs font-semibold text-crimson-dark dark:text-rose-300 transition cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    <span>{{ $isEn ? 'Delete Upload' : 'Hapus Upload' }}</span>
                </button>
                <button type="button" id="pp-modal-close" class="p-1.5 rounded-lg text-slate-400 hover:text-navy dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 cursor-pointer" aria-label="Close">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>

        <div class="flex-1 overflow-y-auto p-5 space-y-4">
            <div id="pp-modal-summary" class="grid grid-cols-2 sm:grid-cols-4 gap-3"></div>

            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="text-2xs font-semibold text-slate-500 dark:text-slate-400 mr-1">{{ $isEn ? 'Report structure:' : 'Struktur laporan:' }}</span>
                    <div id="pp-modal-structure" class="flex flex-wrap items-center gap-1.5"></div>
                </div>
                <span id="pp-modal-basis-note" class="text-2xs font-semibold text-teal"></span>
            </div>

            <div id="pp-modal-group-tabs" class="flex flex-wrap items-center gap-1.5"></div>

            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex rounded-xl bg-slate-100 dark:bg-white/5 p-0.5 text-2xs font-semibold">
                        <button type="button" data-pp-row-filter="all" class="pp-row-filter-btn px-2.5 py-1 rounded-lg bg-white dark:bg-[#2C374B] text-navy dark:text-white shadow-2xs cursor-pointer">{{ $isEn ? 'All Rows' : 'Semua Baris' }}</button>
                        <button type="button" data-pp-row-filter="summary" class="pp-row-filter-btn px-2.5 py-1 rounded-lg text-slate-500 cursor-pointer">{{ $isEn ? 'Subtotals & Totals' : 'Subtotal & Grand Total' }}</button>
                        <button type="button" data-pp-row-filter="detail" class="pp-row-filter-btn px-2.5 py-1 rounded-lg text-slate-500 cursor-pointer">Detail</button>
                    </div>
                    <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-2xs font-semibold text-slate-600 dark:text-slate-300 cursor-pointer select-none">
                        <input type="checkbox" id="pp-modal-hide-zero" class="rounded border-slate-300 text-teal focus:ring-teal">
                        <span>{{ $isEn ? 'Hide zero rows' : 'Sembunyikan baris 0' }}</span>
                    </label>
                    <div class="inline-flex items-center gap-1 text-2xs font-semibold">
                        <button type="button" id="pp-modal-expand-all" class="px-2.5 py-1 rounded-lg border border-slate-200 dark:border-white/10 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-white/5 cursor-pointer">{{ $isEn ? 'Expand All' : 'Buka Semua' }}</button>
                        <button type="button" id="pp-modal-collapse-all" class="px-2.5 py-1 rounded-lg border border-slate-200 dark:border-white/10 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-white/5 cursor-pointer">{{ $isEn ? 'Collapse All' : 'Tutup Semua' }}</button>
                    </div>
                </div>
                <input type="search" id="pp-modal-search" class="w-56 {{ $ppField }}" placeholder="{{ $isEn ? 'Search metric / section...' : 'Cari metrik / section...' }}">
            </div>

            <div id="pp-modal-metrics-table" class="max-h-[60vh] overflow-auto rounded-xl border border-slate-200/80 dark:border-white/10 bg-white dark:bg-[#161F2E]"></div>
        </div>

        <div id="pp-modal-review-bar" class="hidden px-5 py-4 border-t border-slate-100 dark:border-white/10 bg-slate-50/80 dark:bg-white/[0.02] space-y-2.5 shrink-0">
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
                <input type="text" id="pp-modal-review-note" class="flex-1 {{ $ppField }}"
                    placeholder="{{ $isEn ? 'Review note (optional for approve, required for revision)...' : 'Catatan review (opsional untuk Approve, wajib diisi untuk Minta Revisi)...' }}">
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" id="pp-modal-revision-btn"
                        class="px-3.5 py-2 rounded-xl border border-rose-200 dark:border-rose-400/30 bg-rose-50 dark:bg-rose-500/10 hover:bg-rose-100 text-crimson-dark dark:text-rose-300 text-xs font-semibold transition cursor-pointer">
                        {{ $isEn ? 'Request Revision' : 'Minta Revisi' }}
                    </button>
                    <button type="button" id="pp-modal-approve-btn"
                        class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow-xs transition cursor-pointer">
                        {{ $isEn ? 'Approve Report' : 'Approve Laporan' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
