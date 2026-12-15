{{-- [DATA-HUB] Isi halaman satu laporan PMS. `$embedded`: tampil di layout utama (ada sidebar), bukan halaman tersendiri. --}}
@php
    $isEn = $locale === 'en';
    $type = $upload->report_type;
    $periodic = $type->isPeriodic();
    $label = $type->label($locale);

    $num = fn ($value, int $decimals = 0) => number_format((float) $value, $decimals, ',', '.');
    $rp = fn ($value) => 'Rp '.$num($value);
    $short = fn (float $value) => match (true) {
        abs($value) >= 1000000000 => 'Rp '.$num($value / 1000000000, 1).($isEn ? 'B' : ' Miliar'),
        abs($value) >= 1000000 => 'Rp '.$num($value / 1000000, 1).($isEn ? 'M' : ' Jt'),
        default => $rp($value),
    };
    $figure = fn (float $value, string $unit) => match ($unit) {
        'money' => $short($value),
        'percent' => $num($value, 2).'%',
        default => $num($value),
    };
    $cell = fn ($value) => $value === null ? '–' : $num($value, floor((float) $value) == (float) $value ? 0 : 2);
    // Nol & kosong diredupkan supaya angka yang berisi langsung terbaca; negatif merah. Variance positif hanya
    // dihijaukan di Daily Revenue Report (persen bertanda). Variance Room Statistic Report ditulis Power Pro
    // tanpa tanda (|aktual - budget|), jadi warna "bagus" di sana menyesatkan.
    $tone = fn ($value, bool $variance = false) => match (true) {
        $value === null || (float) $value === 0.0 => 'text-slate-300 dark:text-slate-600',
        (float) $value < 0 => 'text-crimson-dark dark:text-rose-300',
        $variance => 'text-emerald-700 dark:text-emerald-300',
        default => '',
    };

    $icon = $type->icon();
    $statusCls = match ($upload->status->value) {
        'approved' => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-400/25',
        'waiting_approval' => 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-400/25',
        'revision_needed' => 'bg-rose-50 text-crimson-dark border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-400/25',
        default => 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-white/10 dark:text-slate-300 dark:border-white/10',
    };

    $card = 'bg-white dark:bg-[#161F2E] border border-slate-200/80 dark:border-white/10 rounded-2xl shadow-[0_6px_18px_-12px_rgba(15,41,66,0.28)] print:shadow-none print:border-slate-300 print:rounded-none';
    $btn = 'inline-flex items-center gap-1.5 px-3 py-2 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-xs font-semibold text-navy dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-white/10 transition cursor-pointer';
    $field = 'h-9 px-3 text-xs rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#0F172A] text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-crimson/25 focus:border-crimson';
    $th = 'bg-slate-50 dark:bg-[#1B2638] py-2.5 px-3 text-2xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-white/10';
    $groupLine = 'border-l border-slate-100 dark:border-white/5';
    $query = array_filter($filters);
    // Receiving yang disaring (mis. satu hari): judul dan angka sampul mengikuti saringan, bukan total sebulan.
    // Angka pertama = angka utama laporan (ditampilkan paling besar).
    $stats = $type->highlights($periodic && $query ? [
        'total_amount' => $filteredTotals['amount'],
        'document_count' => $filteredTotals['documents'],
        'item_count' => $filteredTotals['lines'],
        'supplier_count' => $filteredTotals['supplier_count'],
    ] : ($upload->parsed_summary ?? []), $locale);
    $day = $periodic ? $filters['date'] : '';
    $dayAt = $day !== '' ? $dates->search($day) : false;
    $previousDay = $dayAt !== false ? $dates->get($dayAt - 1) : null;
    $nextDay = $dayAt !== false ? $dates->get($dayAt + 1) : null;
    $shortDay = fn (string $date) => \Illuminate\Support\Carbon::parse($date)->locale($locale)->translatedFormat('d M');
    // GM datang dari Executive Dashboard dan belum tentu punya akses PMS Report: kembali ke asalnya.
    $fromHub = auth()->user()->canAccessDataHub();
    $listUrl = $fromHub
        ? route('workspace.index', ['tab' => 'data_hub'])
        : route('workspace.index', ['tab' => 'executive']);
    $listLabel = $fromHub ? 'PMS Report' : 'Executive Dashboard';
    $backLabel = ($isEn ? 'Back to ' : 'Kembali ke ').$listLabel;
    $canSubmit = auth()->user()->can('submit', $upload);
    $canReview = auth()->user()->can('review', $upload);
    $canDelete = auth()->user()->can('delete', $upload);

    $sections = $periodic ? collect() : $metrics->reject(fn ($m) => $m->row_type->value === 'grand_total')->pluck('section')->unique()->values();
    // Hanya bagian yang punya baris rincian yang bisa dilipat.
    $detailSections = $periodic ? collect() : $metrics->filter(fn ($m) => $m->row_type->value === 'detail')->pluck('section')->unique()->flip();
    // Di layout utama halaman punya header sendiri, jadi kepala tabel tidak dibuat menempel.
    $stickyHead = $embedded ? '' : 'lg:sticky lg:top-14 lg:z-10';
    $wrap = $embedded ? 'div' : 'main';
@endphp

<div data-pms-report
    data-print="{{ $print ? '1' : '0' }}"
    data-base-url="{{ url('/powerpro/uploads/'.$upload->id) }}"
    data-back-url="{{ $listUrl }}">

    {{-- Bar atas: kembali, jejak halaman, dan aksi tetap terjangkau saat tabel digulir --}}
    <div class="print:hidden {{ $embedded ? 'mb-3' : 'sticky top-0 z-30 bg-white dark:bg-[#111A29] border-b border-slate-200/80 dark:border-white/10' }}">
        <div class="{{ $embedded ? '' : 'max-w-[90rem] mx-auto min-h-14 px-4 sm:px-6 py-2' }} flex flex-wrap items-center justify-between gap-2">
            @unless ($embedded)
            <nav class="flex items-center gap-2.5 min-w-0 text-xs" aria-label="Breadcrumb">
                <a href="{{ $listUrl }}" class="{{ $btn }} !px-2" aria-label="{{ $backLabel }}" title="{{ $backLabel }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M15 19l-7-7 7-7"/></svg>
                </a>
                <img src="{{ asset('images/swissbel-icon.png') }}" alt="" class="w-7 h-7 rounded-lg">
                <a href="{{ $listUrl }}" class="font-semibold text-slate-500 hover:text-navy dark:hover:text-white">{{ $listLabel }}</a>
                <span class="text-slate-300" aria-hidden="true">/</span>
                <span class="font-bold text-navy dark:text-white truncate">{{ $label }}</span>
            </nav>
            @endunless
            <div class="ml-auto flex flex-wrap items-center gap-2">
                @if ($canDelete)
                    <button type="button" data-pms-action="delete" data-confirm="{{ $isEn ? 'Delete this upload permanently, including its data?' : 'Hapus unggahan ini beserta datanya secara permanen?' }}"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-semibold text-crimson-dark dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-500/10 cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        {{ $isEn ? 'Delete' : 'Hapus' }}
                    </button>
                @endif
                @if ($canSubmit)
                    <button type="button" data-pms-action="submit" class="{{ $btn }}">{{ $isEn ? 'Submit for approval' : 'Ajukan persetujuan' }}</button>
                @endif
                <a href="{{ route('pms-report.show', ['upload' => $upload] + $query + ['print' => 1]) }}" target="_blank" class="{{ $btn }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    {{ $isEn ? 'Print' : 'Cetak' }}
                </a>
                <a href="{{ route('pms-report.excel', ['upload' => $upload] + $query) }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg exec-brand-btn text-xs font-bold hover:brightness-105">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    {{ $isEn ? 'Download Excel' : 'Unduh Excel' }}
                </a>
            </div>
        </div>
    </div>

    <{{ $wrap }} class="space-y-4 {{ $embedded ? '' : 'max-w-[90rem] mx-auto p-4 sm:p-6 print:p-0 print:max-w-none' }}">
        <p class="hidden print:block text-xs font-semibold">Swiss-Belhotel Waterfront Makassar</p>

        @if ($upload->review_note)
            <p class="{{ $card }} px-4 py-3 text-xs text-slate-600 dark:text-slate-300">{{ $isEn ? 'Review note' : 'Catatan review' }}: "{{ $upload->review_note }}" — {{ $upload->reviewer?->name }}</p>
        @endif

        @if ($canReview)
            <div class="print:hidden {{ $card }} p-3 flex flex-col sm:flex-row gap-2">
                <input type="text" data-pms-note class="flex-1 {{ $field }}" aria-label="{{ $isEn ? 'Review note' : 'Catatan review' }}"
                    placeholder="{{ $isEn ? 'Review note (required to request a revision)' : 'Catatan review (wajib untuk minta revisi)' }}">
                <button type="button" data-pms-action="request-revision" class="{{ $btn }} !text-crimson-dark dark:!text-rose-300">{{ $isEn ? 'Request revision' : 'Minta revisi' }}</button>
                <button type="button" data-pms-action="approve" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold cursor-pointer">{{ $isEn ? 'Approve' : 'Setujui' }}</button>
            </div>
        @endif

        <div class="grid grid-cols-1 gap-4 print:block {{ $breakdown ? ($embedded ? '2xl:grid-cols-[minmax(0,1fr)_24rem]' : 'lg:grid-cols-[minmax(0,1fr)_24rem]') : '' }}">
            {{-- Sampul laporan: identitas + angka utama --}}
            <section class="{{ $card }} flex flex-col min-w-0">
                <div class="flex-1 p-5 flex flex-wrap items-center gap-4">
                    <span class="exec-icon !w-14 !h-14 print:hidden" aria-hidden="true">@include('workspace.partials.nav-icon', ['key' => $icon, 'threeD' => true, 'user' => auth()->user()])</span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="text-xl font-heading font-extrabold text-navy dark:text-white leading-tight">{{ $label }}</h1>
                            <span class="px-2 py-0.5 rounded-full border text-2xs font-semibold {{ $statusCls }}">{{ $upload->status->label($locale) }}</span>
                        </div>
                        <p class="mt-1 text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $slot }}</p>
                        @if ($day !== '')
                            <nav class="my-1.5 flex flex-wrap items-center gap-2 print:hidden" aria-label="{{ $isEn ? 'Change day' : 'Pindah hari' }}">
                                @if ($previousDay)
                                    <a href="{{ route('pms-report.show', ['upload' => $upload, 'date' => $previousDay]) }}" class="{{ $btn }}" rel="prev">&lsaquo; {{ $shortDay($previousDay) }}</a>
                                @endif
                                @if ($nextDay)
                                    <a href="{{ route('pms-report.show', ['upload' => $upload, 'date' => $nextDay]) }}" class="{{ $btn }}" rel="next">{{ $shortDay($nextDay) }} &rsaquo;</a>
                                @endif
                                <a href="{{ route('pms-report.show', $upload) }}" class="text-xs font-semibold text-crimson-dark dark:text-rose-300 hover:underline">{{ $isEn ? 'All dates' : 'Semua tanggal' }}</a>
                            </nav>
                        @endif
                        <p class="mt-0.5 text-2xs text-slate-400">
                            {{ $upload->original_filename }} · v{{ $upload->version }} · {{ $isEn ? 'uploaded by' : 'diunggah' }} {{ $upload->uploader?->name ?? '-' }},
                            {{ $upload->created_at?->timezone('Asia/Makassar')->locale($locale)->translatedFormat('d M Y H:i') }} WITA
                        </p>
                    </div>
                </div>
                <dl class="grid grid-cols-2 {{ $embedded ? 'xl:grid-cols-[1.4fr_1fr_1fr_1fr]' : 'sm:grid-cols-[1.4fr_1fr_1fr_1fr]' }} border-t border-slate-100 dark:border-white/10">
                    @foreach ($stats as $statIndex => ['label' => $statLabel, 'value' => $statValue])
                        <div class="px-5 py-3.5 min-w-0 {{ $statIndex > 0 ? 'sm:border-l border-slate-100 dark:border-white/10' : 'bg-crimson/[0.04]' }}">
                            <dt class="text-2xs font-medium text-slate-500 dark:text-slate-400 truncate">{{ $statLabel }}</dt>
                            <dd class="mt-1 font-mono-num font-extrabold truncate {{ $statIndex === 0 ? 'text-2xl text-crimson-dark dark:text-rose-300' : 'text-base text-navy dark:text-white' }}" title="{{ $statValue }}">{{ $statValue }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            {{-- Komposisi --}}
            @if ($breakdown)
            <aside class="{{ $card }} p-5 min-w-0 print:hidden">
                <h2 class="text-sm font-heading font-bold text-navy dark:text-white">{{ $breakdown['title'] }}</h2>
                <ul class="mt-3 space-y-2.5">
                    @foreach ($breakdown['items'] as $partIndex => $part)
                        <li>
                            <div class="flex items-baseline justify-between gap-2 text-xs">
                                @if ($part['url'])
                                    <a href="{{ $part['url'] }}" class="truncate text-slate-600 dark:text-slate-300 hover:text-crimson-dark hover:underline" title="{{ $isEn ? 'Show only this supplier' : 'Tampilkan supplier ini saja' }}">{{ $part['label'] }}</a>
                                @else
                                    <span class="truncate text-slate-600 dark:text-slate-300">{{ $part['label'] }}</span>
                                @endif
                                <span class="shrink-0 font-mono-num font-semibold text-navy dark:text-white">
                                    {{ $part['money'] ? $short($part['value']) : $num($part['value']) }}
                                    <span class="font-normal text-slate-400">{{ $num($part['share']) }}%</span>
                                </span>
                            </div>
                            <div class="mt-1 h-1.5 rounded-full bg-slate-100 dark:bg-white/10 overflow-hidden" aria-hidden="true">
                                <div class="h-full rounded-full {{ $partIndex === 0 ? 'bg-crimson' : 'bg-teal' }}" style="width: {{ number_format($part['share'], 2, '.', '') }}%"></div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </aside>
            @endif
        </div>

        @if ($budgetRows)
            <section class="{{ $card }} p-5 print:hidden">
                <h2 class="text-sm font-heading font-bold text-navy dark:text-white">{{ $isEn ? 'Month to date vs Budget' : 'Bulan berjalan vs Budget' }}</h2>
                <ul class="mt-3 space-y-2.5">
                    @foreach ($budgetRows as $row)
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs">
                            <span class="w-28 text-slate-600 dark:text-slate-300">{{ $row['label'] }}</span>
                            <span class="order-last w-full sm:order-none sm:w-auto sm:flex-1 h-2 rounded-full bg-slate-100 dark:bg-white/10 overflow-hidden" aria-hidden="true">
                                <span class="block h-full rounded-full bg-teal" style="width: {{ number_format($row['share'], 2, '.', '') }}%"></span>
                            </span>
                            <span class="order-1 w-full sm:order-none sm:w-56 sm:text-right font-mono-num font-semibold text-navy dark:text-white" @if ($row['unit'] === 'money') title="{{ $rp($row['actual']) }} / {{ $rp($row['budget']) }}" @endif>
                                {{ $figure($row['actual'], $row['unit']) }} <span class="font-normal text-slate-500 dark:text-slate-400">{{ $isEn ? 'of' : 'dari' }} {{ $figure($row['budget'], $row['unit']) }}</span>
                            </span>
                            @if ($row['variance'] !== null)
                                <span class="ml-auto sm:ml-0 w-16 text-right font-mono-num font-bold {{ $tone($row['variance'], true) }}">{{ $num($row['variance'], 2) }}%</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($dailyReceiving)
            <section class="{{ $card }} p-5 min-w-0 print:hidden">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="text-sm font-heading font-bold text-navy dark:text-white">{{ $isEn ? 'Received value per date' : 'Nilai penerimaan per tanggal' }}</h2>
                    <p class="text-2xs text-slate-500 dark:text-slate-400">{{ $isEn ? 'In million rupiah · click a date to see its details' : 'Dalam juta rupiah · klik tanggal untuk melihat rinciannya' }}</p>
                </div>
                <div class="mt-3 overflow-x-auto">
                    <ol class="flex gap-1">
                        @foreach ($dailyReceiving as $point)
                            @php $selected = $point['date'] === $filters['date']; @endphp
                            <li class="flex-1 min-w-9">
                                <a href="{{ route('pms-report.show', ['upload' => $upload, 'date' => $point['date']]) }}" @if ($selected) aria-current="date" @endif
                                    title="{{ $shortDay($point['date']) }}: {{ $rp($point['amount']) }}" aria-label="{{ $shortDay($point['date']) }}: {{ $rp($point['amount']) }}"
                                    class="group block rounded-lg px-0.5 py-1 text-center text-2xs hover:bg-slate-100 dark:hover:bg-white/10 {{ $selected ? 'bg-crimson/10' : '' }}">
                                    <span class="block font-mono-num whitespace-nowrap {{ $point['amount'] < 0 ? 'text-crimson-dark dark:text-rose-300' : 'text-slate-500 dark:text-slate-400' }}">{{ $num($point['amount'] / 1000000, 1) }}</span>
                                    <span class="mt-1 flex h-24 items-end justify-center border-b border-slate-200 dark:border-white/10" aria-hidden="true">
                                        <span class="block w-full max-w-6 rounded-t group-hover:brightness-110 {{ $selected ? 'bg-crimson' : 'bg-teal' }}" style="height: {{ number_format($point['share'], 2, '.', '') }}%"></span>
                                    </span>
                                    <span class="mt-1 block font-mono-num font-semibold text-navy dark:text-white">{{ (int) substr($point['date'], 8) }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </section>
        @endif

        {{-- Tabel + filternya --}}
        <section class="{{ $card }}">
            <form method="GET" action="{{ route('pms-report.show', $upload) }}" class="print:hidden px-4 py-3 flex flex-wrap items-center gap-2 border-b border-slate-100 dark:border-white/10">
                <div class="relative w-72 max-w-full">
                    <svg class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="search" name="q" value="{{ $filters['q'] }}" class="{{ $field }} w-full !pl-9" aria-label="{{ $isEn ? 'Search' : 'Cari' }}"
                        placeholder="{{ $periodic ? ($isEn ? 'Search document / supplier / item' : 'Cari dokumen / supplier / item') : ($isEn ? 'Search description' : 'Cari deskripsi') }}">
                </div>
                @if ($periodic)
                    <select name="supplier" class="{{ $field }} max-w-64" aria-label="Supplier" onchange="this.form.submit()">
                        <option value="">{{ $isEn ? 'All suppliers' : 'Semua supplier' }}</option>
                        @foreach ($suppliers as $supplierName)
                            <option value="{{ $supplierName }}" @selected($filters['supplier'] === $supplierName)>{{ $supplierName }}</option>
                        @endforeach
                    </select>
                    <select name="date" class="{{ $field }}" aria-label="{{ $isEn ? 'Date' : 'Tanggal' }}" onchange="this.form.submit()">
                        <option value="">{{ $isEn ? 'All dates' : 'Semua tanggal' }}</option>
                        @foreach ($dates as $documentDate)
                            <option value="{{ $documentDate }}" @selected($filters['date'] === $documentDate)>{{ \Illuminate\Support\Carbon::parse($documentDate)->locale($locale)->translatedFormat('d M Y') }}</option>
                        @endforeach
                    </select>
                @else
                    <label class="{{ $field }} inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" name="hide_zero" value="1" class="rounded border-slate-300 text-crimson focus:ring-crimson" @checked($filters['hide_zero']) onchange="this.form.submit()">
                        {{ $isEn ? 'Hide zero rows' : 'Sembunyikan baris 0' }}
                    </label>
                @endif
                <button type="submit" class="h-9 px-4 rounded-lg bg-navy hover:bg-navy-light text-white text-xs font-semibold cursor-pointer">{{ $isEn ? 'Search' : 'Cari' }}</button>
                @if ($query)
                    <a href="{{ route('pms-report.show', $upload) }}" class="text-xs font-semibold text-slate-500 hover:text-navy dark:hover:text-white underline">{{ $isEn ? 'Reset' : 'Bersihkan' }}</a>
                @endif
                @if ($detailSections->isNotEmpty())
                    <button type="button" data-pms-toggle-all
                        data-collapse="{{ $isEn ? 'Collapse all details' : 'Lipat semua rincian' }}"
                        data-expand="{{ $isEn ? 'Show all details' : 'Buka semua rincian' }}"
                        class="{{ $btn }} sm:ml-auto">{{ $isEn ? 'Collapse all details' : 'Lipat semua rincian' }}</button>
                @endif
            </form>

            @if (! $periodic && $sections->count() > 1)
                <nav class="print:hidden px-4 py-2.5 flex flex-wrap gap-1.5 border-b border-slate-100 dark:border-white/10" aria-label="{{ $isEn ? 'Jump to section' : 'Lompat ke bagian' }}">
                    @foreach ($sections as $sectionName)
                        <a href="#bagian-{{ \Illuminate\Support\Str::slug($sectionName) }}" class="shrink-0 px-2.5 py-1 rounded-full border border-slate-200 dark:border-white/10 text-2xs font-semibold text-slate-600 dark:text-slate-300 hover:border-crimson hover:text-crimson-dark">{{ $sectionName }}</a>
                    @endforeach
                </nav>
            @endif

            {{-- overflow-clip di layar lebar supaya kepala tabel tetap menempel saat halaman digulir. --}}
            <div class="overflow-x-auto lg:overflow-clip">
                <table class="w-full border-collapse text-xs">
                    @if ($periodic)
                        <thead class="{{ $stickyHead }} print:static">
                            <tr>
                                <th class="{{ $th }} text-left w-40">Part Number</th>
                                <th class="{{ $th }} text-left">Item</th>
                                <th class="{{ $th }} text-left w-24">PO No</th>
                                <th class="{{ $th }} text-right w-32">Qty</th>
                                <th class="{{ $th }} text-right w-36">{{ $isEn ? 'Price' : 'Harga' }}</th>
                                <th class="{{ $th }} text-right w-40">{{ $isEn ? 'Amount' : 'Nilai' }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($documents as $documentLines)
                                @php $head = $documentLines->first(); @endphp
                                <tr class="bg-slate-50/80 dark:bg-white/[0.04] border-t border-slate-200 dark:border-white/10 break-inside-avoid">
                                    <td colspan="5" class="py-2.5 px-3 border-l-2 border-crimson">
                                        <span class="font-mono-num font-bold text-navy dark:text-white">{{ $head->document_number }}</span>
                                        <span class="font-mono-num text-2xs text-slate-400">#{{ $head->document_serial }}</span>
                                        <span class="ml-3 font-semibold text-slate-700 dark:text-slate-200">{{ $head->supplier_name }}</span>
                                        <span class="ml-3 font-mono-num text-2xs text-slate-500">{{ $head->document_date->locale($locale)->translatedFormat('d M Y') }}</span>
                                        @if ($head->has_issue)
                                            <span class="ml-2 px-1.5 py-0.5 rounded-full bg-amber-50 text-amber-800 text-2xs font-semibold">{{ $isEn ? 'Check' : 'Perlu dicek' }}</span>
                                        @endif
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-mono-num font-extrabold text-navy dark:text-white whitespace-nowrap">{{ $rp($documentLines->sum('amount')) }}</td>
                                </tr>
                                @foreach ($documentLines as $line)
                                    <tr class="text-slate-700 dark:text-slate-300 border-t border-slate-100 dark:border-white/5 hover:bg-crimson/[0.03]">
                                        <td class="py-2 pl-6 pr-3 font-mono-num text-slate-400">{{ $line->part_number }}</td>
                                        <td class="py-2 px-3">{{ $line->item_name }}</td>
                                        <td class="py-2 px-3 font-mono-num text-slate-400">{{ $line->po_number ?? '–' }}</td>
                                        <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap {{ (float) $line->quantity < 0 ? 'text-crimson-dark' : '' }}">{{ $cell($line->quantity) }} <span class="text-slate-400">{{ $line->unit_l ?? $line->unit_f }}</span></td>
                                        <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap">{{ $rp($line->price) }}</td>
                                        <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap {{ (float) $line->amount < 0 ? 'text-crimson-dark' : '' }}">{{ $rp($line->amount) }}</td>
                                    </tr>
                                @endforeach
                            @empty
                                <tr><td colspan="6" class="py-12 text-center text-slate-500">{{ $isEn ? 'Nothing matches the filters.' : 'Tidak ada data yang cocok dengan filter.' }}</td></tr>
                            @endforelse
                        </tbody>
                        <tfoot>
                            <tr class="border-t-2 border-navy/20 dark:border-white/20 bg-navy/[0.04] dark:bg-white/[0.06] font-bold text-navy dark:text-white">
                                <td colspan="5" class="py-3 px-3 text-right">
                                    {{ $query ? ($isEn ? 'Filtered total' : 'Total sesuai filter') : 'Total' }}
                                    <span class="font-normal text-slate-500 dark:text-slate-400">({{ $num($filteredTotals['documents']) }} {{ $isEn ? 'documents' : 'dokumen' }}, {{ $num($filteredTotals['lines']) }} item)</span>
                                </td>
                                <td class="py-3 px-3 text-right font-mono-num text-sm whitespace-nowrap">{{ $rp($filteredTotals['amount']) }}</td>
                            </tr>
                        </tfoot>
                    @else
                        <thead class="{{ $stickyHead }} print:static">
                            <tr>
                                <th rowspan="2" class="{{ $th }} text-left min-w-56">{{ $isEn ? 'Description' : 'Deskripsi' }}</th>
                                <th rowspan="2" class="{{ $th }} {{ $groupLine }} text-right">{{ $isEn ? 'Today' : 'Hari ini' }}</th>
                                <th colspan="3" class="{{ $th }} {{ $groupLine }} text-center !border-b-0 !pb-1">{{ $isEn ? 'Month to date' : 'Bulan berjalan' }}</th>
                                <th colspan="3" class="{{ $th }} {{ $groupLine }} text-center !border-b-0 !pb-1">{{ $isEn ? 'Year to date' : 'Tahun berjalan' }}</th>
                            </tr>
                            <tr>
                                @foreach ([1, 2] as $periodGroup)
                                    <th class="{{ $th }} {{ $groupLine }} text-right !pt-1">Actual</th>
                                    <th class="{{ $th }} text-right !pt-1">Budget</th>
                                    <th class="{{ $th }} text-right !pt-1">Var{{ $type === \App\Enums\PowerProReportType::Drr ? ' %' : '' }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @php $section = null; @endphp
                            @forelse ($metrics as $metric)
                                @php $rowType = $metric->row_type->value; @endphp
                                {{-- Grand total tidak membuka section baru: di file ia hanya menyusul blok terakhir. --}}
                                @if ($rowType !== 'grand_total' && $metric->section !== $section)
                                    @php $section = $metric->section; @endphp
                                    <tr>
                                        <th colspan="8" class="pt-4 pb-1.5 px-3 text-left">
                                            <div id="bagian-{{ \Illuminate\Support\Str::slug($section) }}" class="scroll-mt-36 text-2xs font-extrabold uppercase tracking-wider text-navy dark:text-white">
                                                @if ($detailSections->has($section))
                                                    <button type="button" data-pms-section="{{ \Illuminate\Support\Str::slug($section) }}" aria-expanded="true" class="group w-full flex items-center gap-1.5 uppercase tracking-wider text-left cursor-pointer">
                                                        <svg class="w-3.5 h-3.5 text-slate-400 transition-transform group-aria-expanded:rotate-90 print:hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                                                        {{ $section }}
                                                    </button>
                                                @else
                                                    {{ $section }}
                                                @endif
                                            </div>
                                        </th>
                                    </tr>
                                @endif
                                <tr @if ($rowType === 'detail') data-pms-detail="{{ \Illuminate\Support\Str::slug($metric->section) }}" @endif class="border-t break-inside-avoid {{ match ($rowType) {
                                    'grand_total' => 'border-navy/20 dark:border-white/20 bg-navy/[0.06] dark:bg-white/10 font-extrabold text-navy dark:text-white',
                                    'subtotal' => 'border-slate-200 dark:border-white/10 bg-slate-50/80 dark:bg-white/[0.04] font-bold text-navy dark:text-slate-100',
                                    default => 'border-slate-100 dark:border-white/5 text-slate-700 dark:text-slate-300 hover:bg-crimson/[0.03]',
                                } }}">
                                    <td class="py-2 pr-3 {{ $rowType === 'detail' ? 'pl-6' : 'pl-3' }}">{{ $metric->metric_label }}</td>
                                    @foreach (['today_val', 'mtd_val', 'mtd_budget', 'mtd_var_pct', 'ytd_val', 'ytd_budget', 'ytd_var_pct'] as $column)
                                        <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap {{ in_array($column, ['today_val', 'mtd_val', 'ytd_val'], true) ? $groupLine : '' }} {{ $column === 'today_val' ? 'bg-teal/[0.05]' : '' }} {{ $tone($metric->{$column}, $type === \App\Enums\PowerProReportType::Drr && str_ends_with($column, 'var_pct')) }}">{{ $cell($metric->{$column}) }}</td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr><td colspan="8" class="py-12 text-center text-slate-500">{{ $isEn ? 'Nothing matches the filters.' : 'Tidak ada data yang cocok dengan filter.' }}</td></tr>
                            @endforelse
                        </tbody>
                    @endif
                </table>
            </div>

            @if (($page ?? null) && $page->hasPages())
                @php
                    $pageBtn = 'inline-flex items-center justify-center min-w-8 h-8 px-2 rounded-lg border text-xs font-semibold';
                    $pageIdle = $pageBtn.' border-slate-200 dark:border-white/10 text-navy dark:text-slate-200 hover:border-crimson hover:text-crimson-dark';
                    $from = max(1, $page->currentPage() - 2);
                    $to = min($page->lastPage(), $page->currentPage() + 2);
                @endphp
                <nav class="print:hidden px-4 py-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 dark:border-white/10" aria-label="{{ $isEn ? 'Pages' : 'Halaman' }}">
                    <span class="text-2xs font-mono-num text-slate-500 dark:text-slate-400">{{ $isEn ? 'Documents' : 'Dokumen' }} {{ $page->firstItem() }}–{{ $page->lastItem() }} {{ $isEn ? 'of' : 'dari' }} {{ $page->total() }}</span>
                    <span class="flex items-center gap-1">
                        @if (! $page->onFirstPage())
                            <a href="{{ $page->previousPageUrl() }}" class="{{ $pageIdle }}" rel="prev" aria-label="{{ $isEn ? 'Previous page' : 'Halaman sebelumnya' }}">&lsaquo;</a>
                        @endif
                        @if ($from > 1)
                            <a href="{{ $page->url(1) }}" class="{{ $pageIdle }}">1</a>
                            <span class="px-1 text-slate-400">…</span>
                        @endif
                        @foreach ($page->getUrlRange($from, $to) as $pageNumber => $pageUrl)
                            @if ($pageNumber === $page->currentPage())
                                <span class="{{ $pageBtn }} border-crimson bg-crimson text-white" aria-current="page">{{ $pageNumber }}</span>
                            @else
                                <a href="{{ $pageUrl }}" class="{{ $pageIdle }}">{{ $pageNumber }}</a>
                            @endif
                        @endforeach
                        @if ($to < $page->lastPage())
                            <span class="px-1 text-slate-400">…</span>
                            <a href="{{ $page->url($page->lastPage()) }}" class="{{ $pageIdle }}">{{ $page->lastPage() }}</a>
                        @endif
                        @if ($page->hasMorePages())
                            <a href="{{ $page->nextPageUrl() }}" class="{{ $pageIdle }}" rel="next" aria-label="{{ $isEn ? 'Next page' : 'Halaman berikutnya' }}">&rsaquo;</a>
                        @endif
                    </span>
                </nav>
            @endif
        </section>
    </{{ $wrap }}>
</div>
