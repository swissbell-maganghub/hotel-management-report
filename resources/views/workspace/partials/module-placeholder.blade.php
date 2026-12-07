{{-- [EXECUTIVE-MODULES] Kerangka halaman modul eksekutif yang menunya sudah aktif tetapi isinya belum diisi.
     Dipakai oleh Regional Report, WhatsApp Revenue, dan Online Revenue Sync (GM & IT Admin).
     Parameter: $moduleIcon (kunci nav-icon), $moduleTitle, $moduleDescription. --}}
@php
    $isEn = ($locale ?? 'id') === 'en';
    $phCard = 'bg-white border border-slate-200/80 rounded-2xl shadow-[0_1px_3px_rgba(15,23,42,0.04)]';
@endphp

<div class="space-y-5" data-own-kpis>
    {{-- Kepala halaman: breadcrumb + judul, mengikuti pola modul POMEC/Wastage/Receiving. --}}
    <div class="{{ $phCard }}">
        <div class="p-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="space-y-1 min-w-0 max-w-3xl">
                    <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                        <span>{{ $isEn ? 'Executive & Operations' : 'Eksekutif & Operasional' }}</span>
                        <span aria-hidden="true">&rsaquo;</span>
                        <span aria-current="page" class="font-semibold text-navy">{{ $moduleTitle }}</span>
                    </nav>
                    <h2 class="text-lg font-heading font-extrabold text-navy truncate">{{ $moduleTitle }}</h2>
                    <p class="text-xs text-slate-500">{{ $moduleDescription }}</p>
                </div>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-amber-50 border border-amber-200 text-2xs font-semibold text-amber-700 shrink-0">
                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                    {{ $isEn ? 'In development' : 'Dalam pengembangan' }}
                </span>
            </div>
        </div>
    </div>

    {{-- Isi kosong: menu dan halaman sudah bisa dibuka, data menyusul pada tahap berikutnya. --}}
    <div class="{{ $phCard }} px-6 py-12 text-center">
        <div class="mx-auto w-16 h-16 rounded-2xl bg-slate-50 border border-slate-200/80 flex items-center justify-center text-navy" aria-hidden="true">
            <span class="nav-ico w-8 h-8">@include('workspace.partials.nav-icon', ['key' => $moduleIcon])</span>
        </div>
        <h3 class="mt-4 text-base font-heading font-bold text-navy">
            {{ $isEn ? 'This page is not filled in yet' : 'Halaman ini belum diisi' }}
        </h3>
        <p class="mt-1 text-sm text-slate-500 max-w-lg mx-auto">
            {{ $isEn
                ? 'The menu and page are ready. Data, filters, and charts will be added in the next stage.'
                : 'Menu dan halamannya sudah siap. Data, filter, dan grafik akan ditambahkan pada tahap berikutnya.' }}
        </p>
    </div>
</div>
