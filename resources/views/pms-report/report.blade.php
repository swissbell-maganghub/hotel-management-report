{{-- [DATA-HUB] Isi halaman satu laporan PMS. `$embedded`: tampil di layout utama (ada sidebar), bukan halaman tersendiri. --}}
@php
    $isEn = $locale === 'en';
    $type = $upload->report_type;
    $layout = $type->layout();
    $isReceiving = $layout === 'receiving';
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
    $stats = $type->highlights($isReceiving && $query ? [
        'total_amount' => $filteredTotals['amount'],
        'document_count' => $filteredTotals['documents'],
        'item_count' => $filteredTotals['lines'],
        'supplier_count' => $filteredTotals['supplier_count'],
    ] : ($upload->parsed_summary ?? []), $locale);
    $day = $isReceiving ? $filters['date'] : '';
    $dayAt = $day !== '' ? $dates->search($day) : false;
    $previousDay = $dayAt !== false ? $dates->get($dayAt - 1) : null;
    $nextDay = $dayAt !== false ? $dates->get($dayAt + 1) : null;
    $shortDay = fn (string $date) => \Illuminate\Support\Carbon::parse($date)->locale($locale)->translatedFormat('d M');
    // GM datang dari Executive Dashboard (atau lewat ?from=executive): kembali langsung dalam 1 klik.
    $fromExecutive = request()->query('from') === 'executive';
    $fromHub = ! $fromExecutive && auth()->user()->canAccessDataHub();
    $listUrl = $fromHub
        ? route('workspace.index', ['tab' => 'data_hub'])
        : route('workspace.index', array_filter([
            'tab' => 'executive',
            'exec_date' => request()->query('exec_date'),
        ]));
    $listLabel = $fromHub ? 'PMS Report' : 'Executive Dashboard';
    $backLabel = ($isEn ? 'Back to ' : 'Kembali ke ').$listLabel;
    $canSubmit = auth()->user()->can('submit', $upload);
    $canReview = auth()->user()->can('review', $upload);
    $canDelete = auth()->user()->can('delete', $upload);

    $sections = match ($layout) {
        'metrics' => $metrics->reject(fn ($m) => $m->row_type->value === 'grand_total')->pluck('section')->unique()->values(),
        'pnl_combine' => $pnlRows->reject(fn ($r) => $r->row_type === 'grand_total')->pluck('section')->unique()->values(),
        default => collect(),
    };
    // Hanya bagian yang punya baris rincian yang bisa dilipat.
    $detailSections = match ($layout) {
        'metrics' => $metrics->filter(fn ($m) => $m->row_type->value === 'detail')->pluck('section')->unique()->flip(),
        'pnl_combine' => $pnlRows->filter(fn ($r) => $r->row_type === 'detail')->pluck('section')->unique()->flip(),
        default => collect(),
    };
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
                @if (auth()->user()->isItAdmin())
                    <a href="{{ route('workspace.index', ['tab' => 'data_hub', 'report' => $type->value, 'view' => 'upload', 'replace' => 1] + array_filter(['date' => $upload->report_date?->toDateString()])) }}"
                        class="{{ $btn }} !border-amber-300 dark:!border-amber-400/30 !text-amber-800 dark:!text-amber-300 hover:!bg-amber-50 dark:hover:!bg-amber-500/10">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        {{ $isEn ? 'Replace File' : 'Ganti File' }}
                    </a>
                @endif
                @if ($canDelete)
                    @php $isPublishedDoc = $upload->status->value === 'approved'; @endphp
                    <button type="button" data-pms-action="delete"
                        data-require-reason="{{ $isPublishedDoc ? '1' : '0' }}"
                        data-reason-prompt="{{ $isEn ? 'Published document (IT Admin only). Enter deletion reason for Audit Trail (min. 5 characters):' : 'Dokumen sudah terbit (khusus IT Admin). Masukkan alasan penghapusan untuk Audit Trail (min. 5 karakter):' }}"
                        data-reason-short="{{ $isEn ? 'Please enter a clear deletion reason (at least 5 characters).' : 'Alasan penghapusan wajib diisi minimal 5 karakter.' }}"
                        data-confirm="{{ $isEn ? 'Delete this upload permanently, including its data?' : 'Hapus unggahan ini beserta datanya secara permanen?' }}"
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
                <a href="{{ route('pms-report.pdf', ['upload' => $upload] + $query) }}" class="{{ $btn }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                    {{ $isEn ? 'Download PDF' : 'Unduh PDF' }}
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
                            @if (! empty($validation) && ($validation['checked_count'] ?? 0) > 0)
                                @php $valOk = ($validation['status'] ?? '') === 'matched'; @endphp
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-2xs font-semibold {{ $valOk ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-400/25' : 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-400/25' }}"
                                    title="{{ $valOk ? ($isEn ? 'Imported totals match the source file.' : 'Total hasil impor sesuai dengan file sumber.') : ($isEn ? 'Discrepancy detected between source total and imported rows.' : 'Terdeteksi selisih antara total sumber dan baris hasil impor.') }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $valOk ? 'bg-emerald-500' : 'bg-amber-500' }}" aria-hidden="true"></span>
                                    {{ $valOk ? ($isEn ? 'Validated' : 'Total Valid') : ($isEn ? 'Variance Warning' : 'Ada Selisih') }}
                                </span>
                            @endif
                        </div>
                        <p class="mt-1 text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $slot }}</p>
                        @if (! empty($periodNav['items']) && count($periodNav['items']) > 1 && $day === '')
                            @php $navGroups = collect($periodNav['items'])->groupBy('group'); @endphp
                            <nav class="my-2 inline-flex flex-wrap items-center gap-1 rounded-xl border border-slate-200 dark:border-white/10 bg-slate-50/80 dark:bg-white/[0.04] p-1 print:hidden" aria-label="{{ $isEn ? 'Switch period' : 'Pindah periode laporan' }}">
                                @if ($periodNav['prev'])
                                    <a href="{{ $periodNav['prev']['url'] }}" class="px-2.5 h-7 rounded-lg inline-flex items-center gap-1 text-2xs font-semibold text-navy dark:text-slate-200 hover:bg-white dark:hover:bg-white/10 transition" rel="prev">&lsaquo; {{ $periodNav['prev']['short'] }}</a>
                                @else
                                    <span class="px-2 h-7 rounded-lg inline-flex items-center text-2xs text-slate-300 dark:text-slate-600" aria-disabled="true">&lsaquo;</span>
                                @endif
                                <select onchange="if (this.value) window.location.assign(this.value)" aria-label="{{ $isEn ? 'Choose period' : 'Pilih periode' }}"
                                    class="h-7 px-2 text-2xs font-mono-num font-bold text-navy dark:text-white bg-white dark:bg-[#0F172A] border border-slate-200 dark:border-white/10 rounded-lg focus:outline-none cursor-pointer">
                                    @foreach ($navGroups as $grpLabel => $grpItems)
                                        <optgroup label="{{ $grpLabel }}">
                                            @foreach ($grpItems as $navItem)
                                                <option value="{{ $navItem['url'] }}" @selected($navItem['current'])>{{ $navItem['label'] }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                                @if ($periodNav['next'])
                                    <a href="{{ $periodNav['next']['url'] }}" class="px-2.5 h-7 rounded-lg inline-flex items-center gap-1 text-2xs font-semibold text-navy dark:text-slate-200 hover:bg-white dark:hover:bg-white/10 transition" rel="next">{{ $periodNav['next']['short'] }} &rsaquo;</a>
                                @else
                                    <span class="px-2 h-7 rounded-lg inline-flex items-center text-2xs text-slate-300 dark:text-slate-600" aria-disabled="true">&rsaquo;</span>
                                @endif
                            </nav>
                        @endif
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
            <aside class="{{ $card }} p-5 min-w-0 print:hidden" data-pms-breakdown-box>
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-heading font-bold text-navy dark:text-white">{{ $breakdown['title'] }}</h2>
                    <div class="inline-flex rounded-lg border border-slate-200 dark:border-white/10 p-0.5 bg-slate-50 dark:bg-[#0F172A] text-2xs font-semibold" role="group" aria-label="{{ $isEn ? 'Composition chart type' : 'Model tampilan komposisi' }}">
                        <button type="button" data-pms-bd-mode="bar" aria-pressed="true" class="px-2 py-0.5 rounded-md cursor-pointer transition text-slate-600 dark:text-slate-300 aria-pressed:bg-navy aria-pressed:text-white">Bar</button>
                        <button type="button" data-pms-bd-mode="doughnut" aria-pressed="false" class="px-2 py-0.5 rounded-md cursor-pointer transition text-slate-600 dark:text-slate-300 aria-pressed:bg-navy aria-pressed:text-white">{{ $isEn ? 'Donut' : 'Donat' }}</button>
                    </div>
                </div>
                <ul data-pms-bd-bars class="mt-3 space-y-2.5">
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
                <div data-pms-bd-chart-wrap class="hidden relative h-48 mt-3">
                    <canvas data-pms-breakdown-chart="{{ json_encode($breakdown) }}" role="img" aria-label="{{ $breakdown['title'] }}"></canvas>
                </div>
            </aside>
            @endif
        </div>

        @if (! empty($trend))
            <section class="{{ $card }} p-5 min-w-0 print:hidden" data-pms-trend-box>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-heading font-bold text-navy dark:text-white">{{ $trend['title'] }}</h2>
                        <p class="text-2xs text-slate-500 dark:text-slate-400">{{ $trend['subtitle'] }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if (count($trend['series']) > 1)
                            <select data-pms-trend-metric class="{{ $field }} !h-8 !text-2xs font-semibold" aria-label="{{ $isEn ? 'Chart indicator' : 'Indikator grafik' }}">
                                @foreach ($trend['series'] as $sIdx => $sDef)
                                    <option value="{{ $sIdx }}">{{ $sDef['label'] }}</option>
                                @endforeach
                            </select>
                        @endif
                        <div class="inline-flex rounded-lg border border-slate-200 dark:border-white/10 p-0.5 bg-slate-50 dark:bg-[#0F172A] text-2xs font-semibold" role="group" aria-label="{{ $isEn ? 'Chart type' : 'Model grafik' }}">
                            @foreach (['bar' => $isEn ? 'Bar' : 'Batang', 'line' => $isEn ? 'Line' : 'Garis', 'area' => 'Area'] as $cType => $cLabel)
                                <button type="button" data-pms-chart-type="{{ $cType }}" aria-pressed="{{ $cType === 'bar' ? 'true' : 'false' }}"
                                    class="px-2.5 py-1 rounded-md cursor-pointer transition text-slate-600 dark:text-slate-300 aria-pressed:bg-navy aria-pressed:text-white">{{ $cLabel }}</button>
                            @endforeach
                        </div>
                    </div>
                </div>
                <div class="relative h-56 mt-3">
                    <canvas data-pms-trend-chart="{{ json_encode($trend) }}" role="img" aria-label="{{ $trend['title'] }}"></canvas>
                </div>
            </section>
        @endif

        @if ($budgetRows)
            <section class="{{ $card }} p-5 print:hidden">
                <div class="flex flex-wrap items-baseline justify-between gap-2 mb-3">
                    <h2 class="text-sm font-heading font-bold text-navy dark:text-white">{{ $isEn ? 'Performance Detail (Actual vs Target / MoM / YoY)' : 'Rincian Kinerja (Aktual vs Target / Bulan Lalu / Tahun Lalu)' }}</h2>
                    <span class="text-2xs text-slate-400">{{ $isEn ? 'Month to date figures' : 'Angka bulan berjalan (MTD)' }}</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="border-b border-slate-200 dark:border-white/10 text-2xs uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                <th class="py-2 pr-3 font-semibold">{{ $isEn ? 'Indicator' : 'Indikator' }}</th>
                                <th class="py-2 px-3 text-right font-semibold">{{ $isEn ? 'Actual' : 'Aktual' }}</th>
                                <th class="py-2 px-3 text-right font-semibold">{{ $isEn ? 'Target / Budget' : 'Target / Budget' }}</th>
                                <th class="py-2 px-3 text-right font-semibold">Var %</th>
                                <th class="py-2 px-3 text-right font-semibold">{{ $isEn ? 'vs Prev Month' : 'vs Bulan Lalu' }}</th>
                                <th class="py-2 pl-3 text-right font-semibold">{{ $isEn ? 'vs Last Year' : 'vs Tahun Lalu' }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                            @foreach ($budgetRows as $row)
                                <tr>
                                    <td class="py-2.5 pr-3 font-semibold text-navy dark:text-white">{{ $row['label'] }}</td>
                                    <td class="py-2.5 px-3 text-right font-mono-num font-bold text-navy dark:text-white" @if ($row['unit'] === 'money') title="{{ $rp($row['actual']) }}" @endif>
                                        {{ $figure($row['actual'], $row['unit']) }}
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-mono-num text-slate-500 dark:text-slate-400" @if ($row['unit'] === 'money' && $row['budget'] !== null) title="{{ $rp($row['budget']) }}" @endif>
                                        {{ $row['budget'] !== null ? $figure($row['budget'], $row['unit']) : '–' }}
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-mono-num font-bold {{ $row['variance'] !== null ? $tone($row['variance'], true) : 'text-slate-300 dark:text-slate-600' }}">
                                        {{ $row['variance'] !== null ? $num($row['variance'], 2).'%' : '–' }}
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-mono-num font-semibold {{ $row['mom_pct'] !== null ? $tone($row['mom_pct'], true) : 'text-slate-300 dark:text-slate-600' }}"
                                        @if ($row['mom_actual'] !== null) title="{{ ($row['mom_label'] ?? '').': '.$figure($row['mom_actual'], $row['unit']) }}" @endif>
                                        @if ($row['mom_pct'] !== null)
                                            {{ $row['mom_pct'] > 0 ? '+' : '' }}{{ $num($row['mom_pct'], 1) }}%
                                        @else
                                            –
                                        @endif
                                    </td>
                                    <td class="py-2.5 pl-3 text-right font-mono-num font-semibold {{ $row['yoy_pct'] !== null ? $tone($row['yoy_pct'], true) : 'text-slate-300 dark:text-slate-600' }}"
                                        @if ($row['yoy_actual'] !== null) title="{{ ($row['yoy_label'] ?? '').': '.$figure($row['yoy_actual'], $row['unit']) }}" @endif>
                                        @if ($row['yoy_pct'] !== null)
                                            {{ $row['yoy_pct'] > 0 ? '+' : '' }}{{ $num($row['yoy_pct'], 1) }}%
                                        @else
                                            –
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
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
                        placeholder="{{ match ($layout) {
                            'receiving' => $isEn ? 'Search document / supplier / item' : 'Cari dokumen / supplier / item',
                            'forecast' => $isEn ? 'Search date (YYYY-MM-DD)' : 'Cari tanggal (YYYY-MM-DD)',
                            'market_segment' => $isEn ? 'Search segment code / name' : 'Cari kode / nama segmen',
                            'fnb_sales' => $isEn ? 'Search outlet / meal period' : 'Cari outlet / sesi makan',
                            default => $isEn ? 'Search description' : 'Cari deskripsi',
                        } }}">
                </div>
                @if ($layout === 'receiving')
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
                @elseif ($layout === 'market_segment')
                    <select name="group" class="{{ $field }} max-w-56" aria-label="{{ $isEn ? 'Group' : 'Grup' }}" onchange="this.form.submit()">
                        <option value="">{{ $isEn ? 'All groups' : 'Semua grup' }}</option>
                        @foreach ($segmentGroups as $groupName)
                            <option value="{{ $groupName }}" @selected($filters['group'] === $groupName)>{{ $groupName }}</option>
                        @endforeach
                    </select>
                    <label class="{{ $field }} inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" name="hide_zero" value="1" class="rounded border-slate-300 text-crimson focus:ring-crimson" @checked($filters['hide_zero']) onchange="this.form.submit()">
                        {{ $isEn ? 'Hide zero rows' : 'Sembunyikan baris 0' }}
                    </label>
                @elseif ($layout === 'fnb_sales')
                    <div class="inline-flex rounded-lg border border-slate-200 dark:border-white/10 p-0.5 bg-slate-50 dark:bg-[#0F172A]">
                        @foreach (['today' => $isEn ? 'Today' : 'Hari Ini', 'mtd' => 'MTD', 'ytd' => 'YTD'] as $scVal => $scLabel)
                            <a href="{{ route('pms-report.show', ['upload' => $upload, 'scope' => $scVal] + array_filter(['q' => $filters['q'], 'hide_zero' => $filters['hide_zero'] ? 1 : null])) }}"
                                class="px-3 py-1.5 rounded-md text-xs font-semibold transition {{ $fnbScope === $scVal ? 'bg-navy text-white shadow-xs' : 'text-slate-600 dark:text-slate-300 hover:text-navy dark:hover:text-white' }}">{{ $scLabel }}</a>
                        @endforeach
                    </div>
                    <input type="hidden" name="scope" value="{{ $fnbScope }}">
                    <label class="{{ $field }} inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" name="hide_zero" value="1" class="rounded border-slate-300 text-crimson focus:ring-crimson" @checked($filters['hide_zero']) onchange="this.form.submit()">
                        {{ $isEn ? 'Hide zero rows' : 'Sembunyikan baris 0' }}
                    </label>
                @elseif ($layout === 'pnl_combine')
                    <div class="inline-flex rounded-lg border border-slate-200 dark:border-white/10 p-0.5 bg-slate-50 dark:bg-[#0F172A]">
                        @foreach (['mtd' => 'Month-to-Date (MTD)', 'ytd' => 'Year-to-Date (YTD)'] as $scVal => $scLabel)
                            <a href="{{ route('pms-report.show', ['upload' => $upload, 'scope' => $scVal] + array_filter(['q' => $filters['q'], 'hide_zero' => $filters['hide_zero'] ? 1 : null])) }}"
                                class="px-3 py-1.5 rounded-md text-xs font-semibold transition {{ $pnlScope === $scVal ? 'bg-navy text-white shadow-xs' : 'text-slate-600 dark:text-slate-300 hover:text-navy dark:hover:text-white' }}">{{ $scLabel }}</a>
                        @endforeach
                    </div>
                    <input type="hidden" name="scope" value="{{ $pnlScope }}">
                    <label class="{{ $field }} inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" name="hide_zero" value="1" class="rounded border-slate-300 text-crimson focus:ring-crimson" @checked($filters['hide_zero']) onchange="this.form.submit()">
                        {{ $isEn ? 'Hide zero rows' : 'Sembunyikan baris 0' }}
                    </label>
                @elseif ($layout === 'metrics')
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

            @if ($sections->count() > 1)
                <nav class="print:hidden px-4 py-2.5 flex flex-wrap gap-1.5 border-b border-slate-100 dark:border-white/10" aria-label="{{ $isEn ? 'Jump to section' : 'Lompat ke bagian' }}">
                    @foreach ($sections as $sectionName)
                        <a href="#bagian-{{ \Illuminate\Support\Str::slug($sectionName) }}" class="shrink-0 px-2.5 py-1 rounded-full border border-slate-200 dark:border-white/10 text-2xs font-semibold text-slate-600 dark:text-slate-300 hover:border-crimson hover:text-crimson-dark">{{ $sectionName }}</a>
                    @endforeach
                </nav>
            @endif

            {{-- overflow-clip di layar lebar supaya kepala tabel tetap menempel saat halaman digulir. --}}
            <div class="overflow-x-auto lg:overflow-clip">
                <table class="w-full border-collapse text-xs">
                    @if ($layout === 'receiving')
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
                                <tr><td colspan="6" class="py-12 text-center text-slate-500">{{ $query ? ($isEn ? 'Nothing matches the filters.' : 'Tidak ada data yang cocok dengan filter.') : ($isEn ? 'No data rows in this report.' : 'Belum ada baris data pada laporan ini.') }}</td></tr>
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
                    @elseif ($layout === 'forecast')
                        <thead class="{{ $stickyHead }} print:static">
                            <tr>
                                <th class="{{ $th }} text-left">{{ $isEn ? 'Date' : 'Tanggal' }}</th>
                                <th class="{{ $th }} text-right">Avail</th>
                                <th class="{{ $th }} text-right">Saleable</th>
                                <th class="{{ $th }} text-right">Room Sold</th>
                                <th class="{{ $th }} text-right">Pax</th>
                                <th class="{{ $th }} text-right">Comp/HU</th>
                                <th class="{{ $th }} {{ $groupLine }} text-right">Occ %</th>
                                <th class="{{ $th }} text-right">Occ Inc %</th>
                                <th class="{{ $th }} {{ $groupLine }} text-right">ARR</th>
                                <th class="{{ $th }} text-right">Net Room Rev</th>
                                <th class="{{ $th }} {{ $groupLine }} text-right">Arr/Dep</th>
                                <th class="{{ $th }} text-right">OOO/O.INV</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($forecastRows as $fRow)
                                <tr class="border-t border-slate-100 dark:border-white/5 text-slate-700 dark:text-slate-300 hover:bg-crimson/[0.03]">
                                    <td class="py-2 px-3 font-mono-num font-semibold text-navy dark:text-white whitespace-nowrap">{{ $fRow->forecast_date?->locale($locale)->translatedFormat('d M Y') }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num">{{ $num($fRow->available_room) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num">{{ $num($fRow->saleable_room) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num font-semibold text-navy dark:text-white">{{ $num($fRow->room_sold) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num">{{ $num($fRow->room_sold_pax) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num text-slate-500">{{ $num($fRow->comp_room) }} / {{ $num($fRow->hu_room) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num font-bold {{ $groupLine }} bg-teal/[0.05] text-navy dark:text-white">{{ $num($fRow->occ_exc_pct, 2) }}%</td>
                                    <td class="py-2 px-3 text-right font-mono-num">{{ $num($fRow->occ_inc_pct, 2) }}%</td>
                                    <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap {{ $groupLine }}">{{ $rp($fRow->avg_room_rate) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num font-semibold whitespace-nowrap text-navy dark:text-white">{{ $rp($fRow->net_room_revenue) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num text-slate-500 {{ $groupLine }}">{{ $num($fRow->exp_arrival_room) }} / {{ $num($fRow->exp_depart_room) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num text-slate-500">{{ $num($fRow->ooo_room) }} / {{ $num($fRow->oinv_room) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="12" class="py-12 text-center text-slate-500">{{ $query ? ($isEn ? 'Nothing matches the filters.' : 'Tidak ada data yang cocok dengan filter.') : ($isEn ? 'No data rows in this report.' : 'Belum ada baris data pada laporan ini.') }}</td></tr>
                            @endforelse
                        </tbody>
                        @if ($forecastTotal)
                            <tfoot>
                                <tr class="border-t-2 border-navy/20 dark:border-white/20 bg-navy/[0.06] dark:bg-white/10 font-extrabold text-navy dark:text-white">
                                    <td class="py-3 px-3">Total / AVG</td>
                                    <td class="py-3 px-3 text-right font-mono-num">{{ $num($forecastTotal->available_room) }}</td>
                                    <td class="py-3 px-3 text-right font-mono-num">{{ $num($forecastTotal->saleable_room) }}</td>
                                    <td class="py-3 px-3 text-right font-mono-num">{{ $num($forecastTotal->room_sold) }}</td>
                                    <td class="py-3 px-3 text-right font-mono-num">{{ $num($forecastTotal->room_sold_pax) }}</td>
                                    <td class="py-3 px-3 text-right font-mono-num">{{ $num($forecastTotal->comp_room) }} / {{ $num($forecastTotal->hu_room) }}</td>
                                    <td class="py-3 px-3 text-right font-mono-num {{ $groupLine }}">{{ $num($forecastTotal->occ_exc_pct, 2) }}%</td>
                                    <td class="py-3 px-3 text-right font-mono-num">{{ $num($forecastTotal->occ_inc_pct, 2) }}%</td>
                                    <td class="py-3 px-3 text-right font-mono-num whitespace-nowrap {{ $groupLine }}">{{ $rp($forecastTotal->avg_room_rate) }}</td>
                                    <td class="py-3 px-3 text-right font-mono-num whitespace-nowrap">{{ $rp($forecastTotal->net_room_revenue) }}</td>
                                    <td class="py-3 px-3 text-right font-mono-num {{ $groupLine }}">{{ $num($forecastTotal->exp_arrival_room) }} / {{ $num($forecastTotal->exp_depart_room) }}</td>
                                    <td class="py-3 px-3 text-right font-mono-num">{{ $num($forecastTotal->ooo_room) }} / {{ $num($forecastTotal->oinv_room) }}</td>
                                </tr>
                            </tfoot>
                        @endif
                    @elseif ($layout === 'market_segment')
                        <thead class="{{ $stickyHead }} print:static">
                            <tr>
                                <th rowspan="2" class="{{ $th }} text-left w-20">Code</th>
                                <th rowspan="2" class="{{ $th }} text-left">Segment</th>
                                <th rowspan="2" class="{{ $th }} text-left">Group</th>
                                <th colspan="4" class="{{ $th }} {{ $groupLine }} text-center !border-b-0 !pb-1">Month to Date (MTD)</th>
                                <th colspan="3" class="{{ $th }} {{ $groupLine }} text-center !border-b-0 !pb-1">Year to Date (YTD)</th>
                            </tr>
                            <tr>
                                <th class="{{ $th }} {{ $groupLine }} text-right !pt-1">Nights</th>
                                <th class="{{ $th }} text-right !pt-1">Pax</th>
                                <th class="{{ $th }} text-right !pt-1">Avg Rev</th>
                                <th class="{{ $th }} text-right !pt-1">Room Revenue</th>
                                <th class="{{ $th }} {{ $groupLine }} text-right !pt-1">Nights</th>
                                <th class="{{ $th }} text-right !pt-1">Pax</th>
                                <th class="{{ $th }} text-right !pt-1">Avg Rev</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($marketSegments as $seg)
                                <tr class="border-t border-slate-100 dark:border-white/5 text-slate-700 dark:text-slate-300 hover:bg-crimson/[0.03]">
                                    <td class="py-2 px-3 font-mono-num font-bold text-navy dark:text-white">{{ $seg->segment_code }}</td>
                                    <td class="py-2 px-3 font-semibold text-navy dark:text-slate-100">{{ $seg->segment_name }}</td>
                                    <td class="py-2 px-3 text-slate-500 dark:text-slate-400">{{ $seg->group_name ?? '–' }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num {{ $groupLine }} {{ $tone($seg->mtd_room_nights) }}">{{ $num($seg->mtd_room_nights) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num {{ $tone($seg->mtd_pax) }}">{{ $num($seg->mtd_pax) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap {{ $tone($seg->mtd_avg_room_revenue) }}">{{ $rp($seg->mtd_avg_room_revenue) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num font-semibold whitespace-nowrap bg-teal/[0.05] {{ $tone($seg->mtd_room_revenue) }}">{{ $rp($seg->mtd_room_revenue) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num {{ $groupLine }} {{ $tone($seg->ytd_room_nights) }}">{{ $num($seg->ytd_room_nights) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num {{ $tone($seg->ytd_pax) }}">{{ $num($seg->ytd_pax) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap {{ $tone($seg->ytd_avg_room_revenue) }}">{{ $rp($seg->ytd_avg_room_revenue) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="10" class="py-12 text-center text-slate-500">{{ $query ? ($isEn ? 'Nothing matches the filters.' : 'Tidak ada data yang cocok dengan filter.') : ($isEn ? 'No data rows in this report.' : 'Belum ada baris data pada laporan ini.') }}</td></tr>
                            @endforelse
                        </tbody>
                        <tfoot>
                            <tr class="border-t-2 border-navy/20 dark:border-white/20 bg-navy/[0.06] dark:bg-white/10 font-extrabold text-navy dark:text-white">
                                <td colspan="3" class="py-3 px-3 text-right">Total ({{ $marketSegments->count() }} {{ $isEn ? 'segments' : 'segmen' }})</td>
                                <td class="py-3 px-3 text-right font-mono-num {{ $groupLine }}">{{ $num($marketSegments->sum('mtd_room_nights')) }}</td>
                                <td class="py-3 px-3 text-right font-mono-num">{{ $num($marketSegments->sum('mtd_pax')) }}</td>
                                <td class="py-3 px-3 text-right font-mono-num">–</td>
                                <td class="py-3 px-3 text-right font-mono-num whitespace-nowrap">{{ $rp($marketSegments->sum('mtd_room_revenue')) }}</td>
                                <td class="py-3 px-3 text-right font-mono-num {{ $groupLine }}">{{ $num($marketSegments->sum('ytd_room_nights')) }}</td>
                                <td class="py-3 px-3 text-right font-mono-num">{{ $num($marketSegments->sum('ytd_pax')) }}</td>
                                <td class="py-3 px-3 text-right font-mono-num">–</td>
                            </tr>
                        </tfoot>
                    @elseif ($layout === 'fnb_sales')
                        <thead class="{{ $stickyHead }} print:static">
                            <tr>
                                <th class="{{ $th }} text-left min-w-52">Outlet / Shift</th>
                                <th class="{{ $th }} {{ $groupLine }} text-right">Gross Sales</th>
                                <th class="{{ $th }} text-right">Food</th>
                                <th class="{{ $th }} text-right">Beverage</th>
                                <th class="{{ $th }} text-right">Other</th>
                                <th class="{{ $th }} text-right">Service Charge</th>
                                <th class="{{ $th }} text-right">Tax</th>
                                <th class="{{ $th }} {{ $groupLine }} text-right">Covers</th>
                                <th class="{{ $th }} text-right">Bills</th>
                                <th class="{{ $th }} text-right">Avg Food/Cov</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php $fnbOutlet = null; @endphp
                            @forelse ($fnbRows as $fnb)
                                @if ($fnb->row_type !== 'grand_total' && $fnb->outlet_name !== $fnbOutlet)
                                    @php $fnbOutlet = $fnb->outlet_name; @endphp
                                    <tr>
                                        <th colspan="10" class="pt-4 pb-1.5 px-3 text-left text-2xs font-extrabold uppercase tracking-wider text-navy dark:text-white">{{ $fnbOutlet }}</th>
                                    </tr>
                                @endif
                                <tr class="border-t break-inside-avoid {{ match ($fnb->row_type) {
                                    'grand_total' => 'border-navy/20 dark:border-white/20 bg-navy/[0.06] dark:bg-white/10 font-extrabold text-navy dark:text-white',
                                    'subtotal' => 'border-slate-200 dark:border-white/10 bg-slate-50/80 dark:bg-white/[0.04] font-bold text-navy dark:text-slate-100',
                                    default => 'border-slate-100 dark:border-white/5 text-slate-700 dark:text-slate-300 hover:bg-crimson/[0.03]',
                                } }}">
                                    <td class="py-2 pr-3 {{ $fnb->row_type === 'detail' ? 'pl-6' : 'pl-3' }}">
                                        {{ $fnb->row_type === 'detail' ? $fnb->meal_period : ($fnb->row_type === 'subtotal' ? 'Total '.$fnb->outlet_name : 'Grand Total') }}
                                    </td>
                                    <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap {{ $groupLine }} bg-teal/[0.05] {{ $tone($fnb->gross_sales) }}">{{ $rp($fnb->gross_sales) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap {{ $tone($fnb->food_sales) }}">{{ $rp($fnb->food_sales) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap {{ $tone($fnb->beverage_sales) }}">{{ $rp($fnb->beverage_sales) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap {{ $tone($fnb->other_sales) }}">{{ $rp($fnb->other_sales) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap {{ $tone($fnb->service_charge) }}">{{ $rp($fnb->service_charge) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap {{ $tone($fnb->tax_amount) }}">{{ $rp($fnb->tax_amount) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num {{ $groupLine }} {{ $tone($fnb->covers) }}">{{ $num($fnb->covers) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num {{ $tone($fnb->bills) }}">{{ $num($fnb->bills) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap {{ $tone($fnb->avg_food_per_cover) }}">{{ $rp($fnb->avg_food_per_cover) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="10" class="py-12 text-center text-slate-500">{{ $query ? ($isEn ? 'Nothing matches the filters.' : 'Tidak ada data yang cocok dengan filter.') : ($isEn ? 'No data rows in this report.' : 'Belum ada baris data pada laporan ini.') }}</td></tr>
                            @endforelse
                        </tbody>
                    @elseif ($layout === 'pnl_combine')
                        @php $pPrefix = $pnlScope === 'ytd' ? 'ytd' : 'mtd'; @endphp
                        <thead class="{{ $stickyHead }} print:static">
                            <tr>
                                <th class="{{ $th }} text-left min-w-60">{{ $isEn ? 'Description' : 'Deskripsi' }} ({{ strtoupper($pPrefix) }})</th>
                                <th class="{{ $th }} {{ $groupLine }} text-right">Actual</th>
                                <th class="{{ $th }} text-right">%</th>
                                <th class="{{ $th }} {{ $groupLine }} text-right">Budget</th>
                                <th class="{{ $th }} text-right">%</th>
                                <th class="{{ $th }} {{ $groupLine }} text-right">Variance</th>
                                <th class="{{ $th }} text-right">Var %</th>
                                <th class="{{ $th }} {{ $groupLine }} text-right">Last Year</th>
                                <th class="{{ $th }} text-right">%</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php $pnlSection = null; @endphp
                            @forelse ($pnlRows as $pRow)
                                @if ($pRow->row_type !== 'grand_total' && $pRow->section !== $pnlSection)
                                    @php $pnlSection = $pRow->section; @endphp
                                    <tr>
                                        <th colspan="9" class="pt-4 pb-1.5 px-3 text-left">
                                            <div id="bagian-{{ \Illuminate\Support\Str::slug($pnlSection) }}" class="scroll-mt-36 text-2xs font-extrabold uppercase tracking-wider text-navy dark:text-white">
                                                @if ($detailSections->has($pnlSection))
                                                    <button type="button" data-pms-section="{{ \Illuminate\Support\Str::slug($pnlSection) }}" aria-expanded="true" class="group w-full flex items-center gap-1.5 uppercase tracking-wider text-left cursor-pointer">
                                                        <svg class="w-3.5 h-3.5 text-slate-400 transition-transform group-aria-expanded:rotate-90 print:hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                                                        {{ $pnlSection }}
                                                    </button>
                                                @else
                                                    {{ $pnlSection }}
                                                @endif
                                            </div>
                                        </th>
                                    </tr>
                                @endif
                                @php
                                    $fmtPnl = function ($val) use ($pRow, $cell, $num) {
                                        if ($val === null) return '–';
                                        if ($pRow->value_unit === 'percent') return $num($val, 2).'%';
                                        if ($pRow->value_unit === 'currency_usd') return '$'.$num($val, 2);
                                        return $cell($val);
                                    };
                                @endphp
                                <tr @if ($pRow->row_type === 'detail') data-pms-detail="{{ \Illuminate\Support\Str::slug($pRow->section) }}" @endif class="border-t break-inside-avoid {{ match ($pRow->row_type) {
                                    'grand_total' => 'border-navy/20 dark:border-white/20 bg-navy/[0.06] dark:bg-white/10 font-extrabold text-navy dark:text-white',
                                    'subtotal' => 'border-slate-200 dark:border-white/10 bg-slate-50/80 dark:bg-white/[0.04] font-bold text-navy dark:text-slate-100',
                                    default => 'border-slate-100 dark:border-white/5 text-slate-700 dark:text-slate-300 hover:bg-crimson/[0.03]',
                                } }}">
                                    <td class="py-2 pr-3 {{ $pRow->row_type === 'detail' ? 'pl-6' : 'pl-3' }}">{{ $pRow->description }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap {{ $groupLine }} bg-teal/[0.05] {{ $tone($pRow->{$pPrefix.'_actual'}) }}">{{ $fmtPnl($pRow->{$pPrefix.'_actual'}) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap text-slate-500">{{ $pRow->{$pPrefix.'_actual_pct'} === null ? '–' : $num($pRow->{$pPrefix.'_actual_pct'}, 2).'%' }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap {{ $groupLine }} {{ $tone($pRow->{$pPrefix.'_budget'}) }}">{{ $fmtPnl($pRow->{$pPrefix.'_budget'}) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap text-slate-500">{{ $pRow->{$pPrefix.'_budget_pct'} === null ? '–' : $num($pRow->{$pPrefix.'_budget_pct'}, 2).'%' }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap {{ $groupLine }} {{ $tone($pRow->{$pPrefix.'_variance'}, true) }}">{{ $fmtPnl($pRow->{$pPrefix.'_variance'}) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap {{ $tone($pRow->{$pPrefix.'_variance_pct'}, true) }}">{{ $pRow->{$pPrefix.'_variance_pct'} === null ? '–' : $num($pRow->{$pPrefix.'_variance_pct'}, 2).'%' }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap {{ $groupLine }} {{ $tone($pRow->{$pPrefix.'_last_year'}) }}">{{ $fmtPnl($pRow->{$pPrefix.'_last_year'}) }}</td>
                                    <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap text-slate-500">{{ $pRow->{$pPrefix.'_last_year_pct'} === null ? '–' : $num($pRow->{$pPrefix.'_last_year_pct'}, 2).'%' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="9" class="py-12 text-center text-slate-500">{{ $query ? ($isEn ? 'Nothing matches the filters.' : 'Tidak ada data yang cocok dengan filter.') : ($isEn ? 'No data rows in this report.' : 'Belum ada baris data pada laporan ini.') }}</td></tr>
                            @endforelse
                        </tbody>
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
                                <tr><td colspan="8" class="py-12 text-center text-slate-500">{{ $query ? ($isEn ? 'Nothing matches the filters.' : 'Tidak ada data yang cocok dengan filter.') : ($isEn ? 'No data rows in this report.' : 'Belum ada baris data pada laporan ini.') }}</td></tr>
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

    @if ($canDelete)
        @php
            $isPublishedDoc = $upload->status->value === 'approved';
            $quickReasons = $isEn
                ? ['Wrong Power Pro export', 'Night Audit correction', 'Duplicate upload']
                : ['Salah ekspor Power Pro', 'Koreksi Night Audit', 'Data duplikat'];
        @endphp
        <div data-pms-delete-modal class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs print:hidden" role="dialog" aria-modal="true" aria-labelledby="pms-del-title">
            <div class="w-full max-w-md rounded-2xl border border-slate-200/80 dark:border-white/10 bg-white dark:bg-[#161F2E] shadow-2xl overflow-hidden">
                <div class="p-5 space-y-4">
                    <div class="flex items-start gap-3.5">
                        <span class="w-10 h-10 rounded-xl shrink-0 flex items-center justify-center bg-rose-50 text-crimson-dark dark:bg-rose-500/15 dark:text-rose-300" aria-hidden="true">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <h3 id="pms-del-title" class="text-sm font-heading font-extrabold text-navy dark:text-white">
                                {{ $isPublishedDoc
                                    ? ($isEn ? 'Delete Published Document' : 'Hapus Dokumen Terbit')
                                    : ($isEn ? 'Delete Upload' : 'Hapus Unggahan') }}
                            </h3>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                {{ $isEn
                                    ? 'This action permanently removes the file and all parsed rows from the database.'
                                    : 'Tindakan ini menghapus file dan seluruh data hasil parsing secara permanen.' }}
                            </p>
                        </div>
                        <button type="button" data-pms-del-close class="p-1 rounded-lg text-slate-400 hover:text-navy dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 cursor-pointer" aria-label="Close">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <div class="rounded-xl border border-slate-200/80 dark:border-white/10 bg-slate-50/80 dark:bg-white/[0.03] px-3.5 py-2.5 text-xs space-y-0.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-navy dark:text-white truncate">{{ $label }}</span>
                            <span class="font-mono-num text-2xs px-1.5 py-0.5 rounded bg-slate-200/70 dark:bg-white/10 text-slate-600 dark:text-slate-300">v{{ $upload->version }}</span>
                        </div>
                        <p class="text-2xs text-slate-500 dark:text-slate-400 truncate">{{ $slot }} · {{ $upload->original_filename }}</p>
                    </div>

                    @if ($isPublishedDoc)
                        <div class="space-y-2">
                            <label for="pms-del-reason" class="flex items-center justify-between text-xs font-semibold text-navy dark:text-slate-200">
                                <span>{{ $isEn ? 'Reason for Audit Trail' : 'Alasan Penghapusan (Audit Trail)' }} <span class="text-crimson">*</span></span>
                                <span class="text-2xs font-normal text-slate-400">{{ $isEn ? 'IT Admin only' : 'Khusus IT Admin' }}</span>
                            </label>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($quickReasons as $qr)
                                    <button type="button" data-pms-quick-reason="{{ $qr }}"
                                        class="px-2.5 py-1 rounded-lg border border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-2xs font-medium text-slate-600 dark:text-slate-300 hover:border-crimson/50 hover:text-crimson-dark dark:hover:text-rose-300 cursor-pointer transition">
                                        {{ $qr }}
                                    </button>
                                @endforeach
                            </div>
                            <textarea id="pms-del-reason" data-pms-del-reason rows="2"
                                placeholder="{{ $isEn ? 'Enter deletion reason (min. 5 characters)...' : 'Tulis alasan penghapusan (min. 5 karakter)...' }}"
                                class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#0F172A] text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-crimson/25 focus:border-crimson resize-none"></textarea>
                            <p data-pms-del-error class="hidden text-2xs font-semibold text-crimson-dark dark:text-rose-300"></p>
                        </div>
                    @endif
                </div>

                <div class="px-5 py-3.5 bg-slate-50/80 dark:bg-white/[0.02] border-t border-slate-100 dark:border-white/10 flex items-center justify-end gap-2">
                    <button type="button" data-pms-del-close class="{{ $btn }}">
                        {{ $isEn ? 'Cancel' : 'Batal' }}
                    </button>
                    <button type="button" data-pms-del-confirm
                        data-require-reason="{{ $isPublishedDoc ? '1' : '0' }}"
                        data-reason-short="{{ $isEn ? 'Please enter at least 5 characters.' : 'Alasan wajib diisi minimal 5 karakter.' }}"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-crimson hover:bg-crimson-dark text-white text-xs font-bold shadow-xs transition cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                        {{ $isEn ? 'Delete Permanently' : 'Hapus Permanen' }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
