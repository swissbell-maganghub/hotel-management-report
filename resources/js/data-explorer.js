// [DATA-HUB] Jelajah Data: IT Admin memilih angka (dan memasangnya di Executive Dashboard), GM cukup melihat dan
// ganti tanggal. Susunannya mengikuti file Excel Power Pro
// (per laporan, urut seperti di file; Hari ini, Bulan berjalan, Tahun berjalan, Budget, Var) dan angkanya persis
// dari file, tanpa hitungan aplikasi. Data hanya dari unggahan terbit (endpoint report-data.explore).
import { BarController, BarElement, CategoryScale, Chart, Legend, LinearScale, Tooltip } from 'chart.js';
import chart3d from './chart3d';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Legend, Tooltip, chart3d);

const root = document.querySelector('[data-explorer-page]');

if (root) {
    const isEn = root.dataset.locale === 'en';
    const t = (id, en) => (isEn ? en : id);
    const el = (name) => root.querySelector(`[data-explorer="${name}"]`);
    const MAX_METRICS = 12;
    // Warna tetap per laporan, sama dengan ikonnya.
    const REPORT_COLORS = { DRR: '#EF4E31', RS: '#00879E', RECEIVING: '#7C4DBA' };
    // Tampilan pertama: satu angka utama dari tiap laporan.
    const DEFAULTS = ['DRR:total_revenue', 'RS:occupancy_pct', 'RECEIVING:total_amount'];
    // Alamat simpan hanya dikirim server untuk IT Admin; tanpa itu halaman ini hanya untuk melihat.
    const pinUrl = root.dataset.pinUrl;
    const canPick = Boolean(pinUrl);
    const PERIODS = { today_val: t('Harian', 'Daily'), mtd_val: t('Bulan berjalan', 'Month to date'), ytd_val: t('Tahun berjalan', 'Year to date') };
    // Kolom budget dan variance yang menyertai MTD/YTD di file.
    const BUDGET = { mtd_val: ['mtd_budget', 'mtd_var_pct'], ytd_val: ['ytd_budget', 'ytd_var_pct'] };
    const FILE_COLUMNS = ['today_val', 'mtd_val', 'mtd_budget', 'mtd_var_pct', 'ytd_val', 'ytd_budget', 'ytd_var_pct'];

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const numberFmt = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
    const centFmt = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const compactFmt = new Intl.NumberFormat('id-ID', { notation: 'compact', maximumFractionDigits: 1 });
    /** Angka tanpa awalan satuan; uang yang bersen selalu dua desimal. */
    const amount = (value, unit) => {
        if (value === null || value === undefined) return '–';
        if (unit === 'money' && !Number.isInteger(value)) return centFmt.format(value);
        return unit === 'percent' ? `${numberFmt.format(value)}%` : numberFmt.format(value);
    };
    const format = (value, unit) => (unit === 'money' && value !== null && value !== undefined ? `Rp ${amount(value, unit)}` : amount(value, unit));
    // Daily Revenue Report menulis variance dalam persen; Room Statistic Report dalam angka biasa.
    const variance = (value, type) => (value === null || value === undefined ? '–' : `${numberFmt.format(value)}${type === 'DRR' ? '%' : ''}`);
    /** Judul total yang ditulis kapital semua di file ("TOTAL REVENUE") ditampilkan wajar. */
    const tidy = (label) => (/^(TOTAL|NET|TODAY|YESTERDAY) /.test(label) && label === label.toUpperCase()
        ? label.toLowerCase().replace(/(^|\s)([a-z])/g, (_, space, letter) => space + letter.toUpperCase())
        : label);

    const toDate = (iso) => {
        const [y, m, d = 1] = iso.split('-').map(Number);
        return new Date(y, m - 1, d);
    };
    const intlDate = (iso, options) => new Intl.DateTimeFormat(isEn ? 'en-GB' : 'id-ID', options).format(toDate(iso));
    const dateLabel = (iso, withYear = false) => intlDate(iso, { day: 'numeric', month: 'short', ...(withYear ? { year: 'numeric' } : {}) });
    const monthLabel = (month) => intlDate(month, { month: 'long', year: 'numeric' });
    const groupBy = (list, keyOf) => list.reduce((groups, item) => groups.set(keyOf(item), [...(groups.get(keyOf(item)) || []), item]), new Map());

    const urlParams = new URLSearchParams(window.location.search);
    const wanted = urlParams.get('measure');
    const state = {
        measure: Object.hasOwn(PERIODS, wanted) ? wanted : 'today_val',
        date: urlParams.get('date') || '',
    };

    const metrics = new Map();
    let selected = [];
    let draft = [];
    let dates = [];
    let series = [];
    let charts = [];
    let controller = null;
    let loadedKey = '';
    let tab = 'featured';

    const picker = el('picker');
    /** Ikon 3D laporan, dirender server di <template>. */
    const icon = (key, size) => `<span class="exec-icon ${size}" aria-hidden="true">${root.querySelector(`template[data-icon="${key}"]`)?.innerHTML ?? ''}</span>`;
    const unitLabel = { money: 'Rp', percent: '%', number: t('jumlah', 'count') };
    const sectionName = (section) => section || 'Total';

    /** Label metrik; kalau dua angka berlabel sama, ditambah kelompoknya (satu laporan) atau nama laporannya. */
    const nameOf = (id, among = selected) => {
        const m = metrics.get(id);
        const twins = among.filter((other) => other !== id && metrics.get(other).label === m.label);
        if (twins.length === 0) return m.label;
        return `${m.label} (${twins.some((other) => metrics.get(other).type === m.type) ? m.section : m.reportLabel})`;
    };

    // ------------------------------------------------------------------ pemilih angka
    const metricRow = (m) => `
        <label class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/10 text-sm cursor-pointer hover:border-slate-400 has-[:checked]:border-crimson has-[:checked]:bg-crimson/[0.07] has-[:disabled]:opacity-40">
            <input type="checkbox" value="${escapeHtml(m.id)}" class="w-4 h-4 rounded border-slate-300 text-crimson focus:ring-crimson">
            <span class="min-w-0 flex-1 leading-snug text-navy dark:text-slate-100 ${/^total/i.test(m.label) ? 'font-bold' : ''}">${escapeHtml(m.label)}</span>
            <span class="shrink-0 px-1.5 py-0.5 rounded-md bg-slate-100 dark:bg-white/10 text-2xs font-semibold text-slate-500 dark:text-slate-400">${unitLabel[m.unit]}</span>
        </label>`;
    const metricGrid = (list) => `<div class="grid sm:grid-cols-2 gap-2">${list.map(metricRow).join('')}</div>`;
    const groupHeading = (text, type) => `<h3 class="flex items-center gap-2 px-1 pt-4 pb-2 text-xs font-extrabold uppercase tracking-wider text-navy dark:text-white">${icon(type, '!w-6 !h-6')}${escapeHtml(text)}</h3>`;

    /** Samakan centang, jumlah per tab & per kelompok, dan daftar terpilih tanpa menggambar ulang daftar. */
    const syncPicker = () => {
        el('list').querySelectorAll('input[type="checkbox"]').forEach((box) => {
            box.checked = draft.includes(box.value);
            box.disabled = !box.checked && draft.length >= MAX_METRICS;
        });
        el('list').querySelectorAll('details').forEach((section) => {
            const picked = section.querySelectorAll('input:checked').length;
            section.querySelector('[data-picked]').textContent = picked ? `${picked} ${t('dipilih', 'selected')}` : '';
        });
        el('tabs').querySelectorAll('[data-tab]').forEach((button) => {
            const picked = draft.filter((id) => metrics.get(id).type === button.dataset.tab).length;
            button.querySelector('[data-picked]').textContent = picked || '';
        });
        el('chosen').innerHTML = draft.map((id) => `
            <button type="button" data-unpick="${escapeHtml(id)}" title="${escapeHtml(metrics.get(id).reportLabel)}" aria-label="${t('Hapus', 'Remove')} ${escapeHtml(nameOf(id, draft))}" class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-slate-100 dark:bg-white/10 text-2xs font-semibold text-navy dark:text-slate-100 hover:bg-slate-200 dark:hover:bg-white/20 cursor-pointer">${escapeHtml(nameOf(id, draft))} <span aria-hidden="true">&times;</span></button>`).join('')
            || `<span class="text-2xs text-slate-400">${t('Belum ada angka dipilih.', 'Nothing selected yet.')}</span>`;
        el('count').textContent = `${draft.length}/${MAX_METRICS}`;
        el('apply').disabled = draft.length === 0;
    };

    /** Kiri: tab per laporan. Kanan: kelompok sesuai file (Total dulu). Pencarian menembus semua laporan. */
    const renderList = () => {
        const query = el('search').value.trim().toLowerCase();
        const all = [...metrics.values()];
        const reports = groupBy(all, (m) => m.type);

        el('tabs').innerHTML = [['featured', t('Angka utama', 'Key figures')], ...[...reports].map(([type, items]) => [type, items[0].reportLabel])]
            .map(([value, label]) => `
                <button type="button" data-tab="${escapeHtml(value)}" aria-pressed="${!query && tab === value}" class="shrink-0 sm:w-full flex items-center gap-2.5 px-2.5 py-2 rounded-xl border border-transparent text-left text-xs font-semibold whitespace-nowrap sm:whitespace-normal text-slate-600 dark:text-slate-300 hover:bg-white dark:hover:bg-white/10 aria-pressed:border-slate-200 aria-pressed:bg-white aria-pressed:text-navy aria-pressed:shadow-sm dark:aria-pressed:border-white/20 dark:aria-pressed:bg-white/10 dark:aria-pressed:text-white cursor-pointer">
                    ${icon(value, '!w-7 !h-7')}<span class="flex-1">${escapeHtml(label)}</span>
                    <span data-picked class="min-w-5 px-1.5 py-0.5 rounded-full bg-crimson text-white text-center text-2xs font-mono-num empty:hidden"></span>
                </button>`).join('');

        let html = '';
        if (query) {
            const found = all.filter((m) => `${m.label} ${m.section} ${m.reportLabel}`.toLowerCase().includes(query));
            groupBy(found, (m) => `${m.reportLabel} · ${sectionName(m.section)}`).forEach((list, title) => {
                html += groupHeading(title, list[0].type) + metricGrid(list);
            });
        } else if (tab === 'featured') {
            groupBy(all.filter((m) => m.featured), (m) => m.reportLabel).forEach((list, title) => {
                html += groupHeading(title, list[0].type) + metricGrid(list);
            });
        } else {
            const sections = [...groupBy(reports.get(tab) || [], (m) => m.section)].sort(([a], [b]) => (a === '' ? -1 : 0) - (b === '' ? -1 : 0));
            sections.forEach(([section, list], i) => {
                const open = sections.length <= 2 || i === 0 || list.some((m) => draft.includes(m.id));
                html += `
                    <details class="border-b border-slate-100 dark:border-white/10" ${open ? 'open' : ''}>
                        <summary class="px-2 py-2.5 cursor-pointer text-sm font-bold text-navy dark:text-white">${escapeHtml(sectionName(section))} <span class="font-mono-num font-normal text-slate-400">${list.length}</span> <span data-picked class="ml-2 text-2xs font-semibold text-crimson-dark dark:text-rose-300"></span></summary>
                        <div class="pb-2">${metricGrid(list)}</div>
                    </details>`;
            });
        }
        el('list').innerHTML = html || `<p class="px-2 py-6 text-center text-sm text-slate-500">${t('Tidak ada angka yang cocok.', 'Nothing matches.')}</p>`;
        el('list').scrollTop = 0;
        syncPicker();
    };

    const openPicker = () => {
        draft = [...selected];
        el('search').value = '';
        renderList();
        picker.showModal();
    };

    // ------------------------------------------------------------------ kartu (satu baris Excel per angka)
    const valueAt = (i, date, column) => series[i].rows[date]?.[column] ?? null;

    // Hanya Daily Revenue Report yang variance-nya bertanda, jadi hanya itu yang diwarnai.
    const varianceTone = (type, change) => {
        if (type !== 'DRR' || !change) return 'bg-slate-100 text-slate-600 dark:bg-white/10 dark:text-slate-300';
        return change > 0 ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300' : 'bg-rose-50 text-crimson-dark dark:bg-rose-500/15 dark:text-rose-300';
    };

    /** Batang realisasi dengan garis penanda budget; kedua nilainya dari file. */
    const budgetMeter = (value, target, color) => {
        if (!(target > 0) || !(value >= 0)) return '';
        const longest = Math.max(value, target);
        return `
            <div class="relative mt-1.5 h-1.5 rounded-full bg-slate-100 dark:bg-white/10" aria-hidden="true">
                <div class="h-full rounded-full" style="width:${(value / longest) * 100}%;background:${color}"></div>
                <div class="absolute -top-1 -bottom-1 w-0.5 rounded bg-slate-500 dark:bg-white" style="left:calc(${(target / longest) * 100}% - 2px)"></div>
            </div>`;
    };

    const periodBlock = (s, i, column) => {
        const [budgetColumn, varianceColumn] = BUDGET[column];
        const value = valueAt(i, state.date, column);
        const target = valueAt(i, state.date, budgetColumn);
        const change = valueAt(i, state.date, varianceColumn);
        let badge = '';
        if (target > 0 && change !== null) {
            const text = s.report_type === 'DRR' && change ? `${change > 0 ? '▲' : '▼'} ${numberFmt.format(Math.abs(change))}%` : `Var ${variance(change, s.report_type)}`;
            badge = `<span class="px-1.5 py-0.5 rounded-md text-2xs font-mono-num font-bold ${varianceTone(s.report_type, change)}">${text}</span>`;
        }
        return `
            <div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">${PERIODS[column]}</span>${badge}
                </div>
                <p class="mt-0.5 flex flex-wrap items-baseline gap-x-1.5">
                    <span class="text-sm font-mono-num font-bold text-navy dark:text-white">${amount(value, s.unit)}</span>
                    <span class="text-2xs text-slate-400">${target > 0 ? `${t('dari budget', 'of budget')} ${amount(target, s.unit)}` : t('tanpa budget', 'no budget')}</span>
                </p>
                ${budgetMeter(value, target, REPORT_COLORS[s.report_type])}
            </div>`;
    };

    const cardHtml = (s, i) => {
        const receiving = s.report_type === 'RECEIVING';
        const row = s.rows[state.date];
        const value = valueAt(i, state.date, 'today_val');
        let caption = receiving ? t('Diterima pada tanggal ini', 'Received on this date') : t('Hari ini', 'Today');
        if (!row) caption = t('Belum ada data pada tanggal ini', 'No data on this date');

        let details = '';
        if (row && receiving) {
            details = `<p class="text-xs text-slate-500 dark:text-slate-400">${t('Dijumlah dari baris item di file Receiving.', 'Added up from the item lines in the Receiving file.')}</p>`;
        } else if (row) {
            details = periodBlock(s, i, 'mtd_val') + periodBlock(s, i, 'ytd_val');
        }

        return `
            <article class="bg-white dark:bg-[#161F2E] border border-slate-200/80 dark:border-white/10 rounded-2xl p-4 min-w-0 shadow-[0_6px_18px_-14px_rgba(15,41,66,0.35)]">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h3 class="truncate text-sm font-bold text-navy dark:text-white" title="${escapeHtml(nameOf(s.id))}">${escapeHtml(nameOf(s.id))}</h3>
                        <p class="truncate text-2xs text-slate-400">${escapeHtml(sectionName(metrics.get(s.id).section))}</p>
                    </div>
                    ${canPick ? `<button type="button" data-remove="${escapeHtml(s.id)}" aria-label="${t('Hapus', 'Remove')} ${escapeHtml(nameOf(s.id))}" class="shrink-0 -mt-1 -mr-1 w-7 h-7 rounded-md text-slate-300 hover:text-navy hover:bg-slate-100 dark:hover:bg-white/10 cursor-pointer print:hidden">&times;</button>` : ''}
                </div>
                <p class="mt-3 text-[1.6rem] leading-tight font-mono-num font-extrabold text-navy dark:text-white truncate" title="${format(value, s.unit)}">${format(value, s.unit)}</p>
                <p class="text-xs text-slate-400">${caption}</p>
                ${details ? `<div class="mt-3 pt-3 border-t border-slate-100 dark:border-white/10 space-y-3">${details}</div>` : ''}
            </article>`;
    };

    // Laporan berjajar tiga kolom; lebar tiap bagian mengikuti jumlah kartunya.
    const SECTION_SPAN = ['', '', 'md:col-span-2', 'md:col-span-2 xl:col-span-3'];
    const CARD_COLUMNS = ['', '', 'sm:grid-cols-2', 'sm:grid-cols-2 xl:grid-cols-3'];

    /** Satu bagian per laporan, kartunya urut seperti di file. */
    const renderReports = () => {
        const groups = groupBy(series.map((s, i) => ({ s, i })), ({ s }) => s.report_type);
        el('reports').innerHTML = [...groups].map(([type, items]) => `
            <section class="space-y-3 min-w-0 ${SECTION_SPAN[Math.min(items.length, 3)]}">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="flex items-center gap-2 min-w-0 text-sm font-heading font-extrabold text-navy dark:text-white">
                        ${icon(type, '!w-8 !h-8')}<span class="truncate">${escapeHtml(items[0].s.report_label)}</span>
                    </h2>
                    ${items.some(({ s }) => s.rows[state.date]) ? `<a href="${escapeHtml(`${root.dataset.reportUrl}/${type}?date=${state.date}`)}" class="shrink-0 text-xs font-bold text-crimson-dark dark:text-rose-300 hover:underline print:hidden">${t('Lihat laporan', 'Open report')} &rarr;</a>` : ''}
                </div>
                <div class="grid gap-3 ${CARD_COLUMNS[Math.min(items.length, 3)]}">${items.map(({ s, i }) => cardHtml(s, i)).join('')}</div>
            </section>`).join('');
    };

    // ------------------------------------------------------------------ grafik & tabel bulan itu
    const monthDates = () => dates.filter((d) => d.startsWith(state.date.slice(0, 7)));

    /** Angka yang punya isi pada kolom terpilih (Receiving tidak punya bulan/tahun berjalan). */
    const charted = () => series.map((s, i) => ({ s, i, days: monthDates().filter((d) => valueAt(i, d, state.measure) !== null) }))
        .filter(({ days }) => days.length > 0);

    const budgetAt = (s, i, date) => (BUDGET[state.measure] && s.report_type !== 'RECEIVING' ? valueAt(i, date, BUDGET[state.measure][0]) : null);

    const destroyCharts = () => {
        charts.forEach((chart) => chart.destroy());
        charts = [];
    };

    const renderCharts = () => {
        destroyCharts();
        const list = charted();
        el('panels').className = `grid gap-3 ${CARD_COLUMNS[Math.min(list.length, 3)]}`;
        el('panels').innerHTML = list.map(({ s }) => `
            <article class="bg-white dark:bg-[#161F2E] border border-slate-200/80 dark:border-white/10 rounded-2xl p-4 min-w-0">
                <h3 class="text-sm font-bold text-navy dark:text-white truncate">${escapeHtml(nameOf(s.id))}</h3>
                <div class="relative mt-2 h-52"><canvas role="img" aria-label="${escapeHtml(nameOf(s.id))}"></canvas></div>
            </article>`).join('');

        el('panels').querySelectorAll('canvas').forEach((canvas, n) => {
            const { s, i, days } = list[n];
            const color = REPORT_COLORS[s.report_type];
            const datasets = [{ label: t('Realisasi', 'Actual'), data: days.map((d) => valueAt(i, d, state.measure)), backgroundColor: color, maxBarThickness: 30 }];
            const budget = days.map((d) => budgetAt(s, i, d));
            if (budget.some((v) => v > 0)) datasets.push({ label: 'Budget', data: budget, backgroundColor: `${color}59`, maxBarThickness: 30 });

            charts.push(new Chart(canvas, {
                type: 'bar',
                data: { labels: days.map((d) => dateLabel(d)), datasets },
                options: {
                    animation: false,
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    layout: { padding: { top: 10, right: 14 } },
                    scales: {
                        x: { grid: { display: false }, border: { display: false }, ticks: { font: { size: 11 }, maxTicksLimit: 8, maxRotation: 0 } },
                        y: { beginAtZero: true, border: { display: false }, ticks: { font: { size: 11 }, maxTicksLimit: 4, callback: (v) => (s.unit === 'money' ? compactFmt.format(v) : amount(v, s.unit)) } },
                    },
                    plugins: {
                        legend: { display: datasets.length > 1, position: 'bottom', labels: { usePointStyle: true, boxHeight: 8 } },
                        tooltip: { callbacks: { label: (item) => ` ${item.dataset.label}: ${format(item.raw, s.unit)}` } },
                    },
                },
            }));
        });
    };

    const renderTable = () => {
        const columns = charted().flatMap(({ s, i }) => [
            { label: nameOf(s.id), unit: s.unit, value: (d) => valueAt(i, d, state.measure) },
            ...(monthDates().some((d) => budgetAt(s, i, d) > 0) ? [{ label: 'Budget', unit: s.unit, value: (d) => budgetAt(s, i, d), faded: true }] : []),
        ]);
        const rows = monthDates().filter((d) => columns.some((c) => c.value(d) !== null));
        const th = 'bg-slate-50 dark:bg-[#1B2638] py-2.5 px-3 text-xs font-bold whitespace-nowrap';
        // Kolom tanggal menempel saat tabel digeser ke samping.
        const sticky = 'sticky left-0 text-left';
        el('table').classList.toggle('hidden', rows.length === 0);
        el('table').innerHTML = `
            <table class="w-full border-collapse text-sm">
                <thead class="sticky top-0 z-10"><tr>
                    <th class="${th} ${sticky} z-10 text-slate-600 dark:text-slate-300">${t('Tanggal', 'Date')}</th>
                    ${columns.map((c) => `<th class="${th} text-right ${c.faded ? 'text-slate-400' : 'text-slate-600 dark:text-slate-300'}">${escapeHtml(c.label)}</th>`).join('')}
                </tr></thead>
                <tbody>${rows.map((d) => `
                    <tr class="border-t border-slate-100 dark:border-white/5">
                        <td class="py-3 px-3 font-mono-num whitespace-nowrap ${sticky} ${d === state.date ? 'bg-rose-50 dark:bg-[#2A1F2A] font-bold text-crimson-dark dark:text-rose-300' : 'bg-white dark:bg-[#161F2E]'}">${dateLabel(d, true)}</td>
                        ${columns.map((c) => `<td class="py-3 px-3 font-mono-num whitespace-nowrap text-right ${c.faded ? 'text-slate-400' : 'font-semibold text-navy dark:text-slate-100'} ${d === state.date ? 'bg-rose-50 dark:bg-[#2A1F2A]' : ''}">${format(c.value(d), c.unit)}</td>`).join('')}
                    </tr>`).join('')}
                </tbody>
            </table>`;
    };

    /** Unduhan memakai susunan kolom file Excel, untuk tanggal yang sedang dibuka. */
    const exportCsv = () => {
        if (series.length === 0) return;
        const cell = (value) => `"${String(value).replace(/"/g, '""')}"`;
        // Pemisah ";" dan koma desimal mengikuti Excel berbahasa Indonesia.
        const number = (value) => (value === null ? '' : String(value).replace('.', ','));
        const rows = [
            [t('Laporan', 'Report'), t('Kelompok', 'Group'), t('Angka', 'Figure'), t('Tanggal', 'Date'), t('Hari ini', 'Today'), t('Bulan berjalan', 'Month to date'), 'Budget', 'Var', t('Tahun berjalan', 'Year to date'), 'Budget', 'Var'],
            ...series.map((s, i) => [s.report_label, sectionName(metrics.get(s.id).section), nameOf(s.id), state.date, ...FILE_COLUMNS.map((column) => number(valueAt(i, state.date, column)))]),
        ];
        const blob = new Blob(['﻿' + rows.map((r) => r.map(cell).join(';')).join('\r\n')], { type: 'text/csv;charset=utf-8' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `jelajah-data-${state.date}.csv`;
        link.click();
        URL.revokeObjectURL(link.href);
    };

    // ------------------------------------------------------------------ muat
    const renderDates = () => {
        el('date').innerHTML = [...groupBy(dates, (d) => d.slice(0, 7))].reverse().map(([month, list]) => `
            <optgroup label="${escapeHtml(monthLabel(month))}">
                ${list.map((d) => `<option value="${d}" ${d === state.date ? 'selected' : ''}>${dateLabel(d, true)}</option>`).join('')}
            </optgroup>`).join('');
        root.querySelectorAll('[data-step]').forEach((button) => {
            button.disabled = dates[dates.indexOf(state.date) + Number(button.dataset.step)] === undefined;
        });
    };

    const showEmpty = (message) => {
        destroyCharts();
        series = [];
        loadedKey = '';
        el('reports').innerHTML = '';
        el('reports').classList.remove('opacity-50');
        el('chart-box').classList.add('hidden');
        el('legend').textContent = '';
        el('empty-text').textContent = message;
        el('empty').classList.remove('hidden');
        el('export').disabled = true;
    };

    const render = () => {
        el('empty').classList.add('hidden');
        el('reports').classList.remove('opacity-50');
        el('chart-box').classList.remove('hidden');
        el('export').disabled = false;

        // Penjelasan hanya menyebut yang memang tampil.
        const legend = [];
        if (series.some((s) => s.report_type !== 'RECEIVING')) {
            legend.push(t('Angka besar = hari itu saja. Bulan dan Tahun berjalan = akumulasi sampai tanggal tersebut; garis pada batang = budget.', 'Large figure = that day only. Month and year to date = accumulated up to that date; the mark on the bar is the budget.'));
        }
        if (series.some((s) => s.report_type === 'DRR')) legend.push(t('▲▼ = selisih terhadap budget dalam persen.', '▲▼ = difference from budget in percent.'));
        if (series.some((s) => s.report_type === 'RS')) legend.push(t('Var Room Statistic ditulis Power Pro tanpa tanda plus/minus.', 'Power Pro writes the Room Statistic Var without a plus or minus sign.'));
        el('legend').textContent = legend.join(' ');

        const hasDaily = series.some((s) => s.report_type !== 'RECEIVING');
        root.querySelectorAll('[data-measure]').forEach((button) => {
            button.disabled = !hasDaily && button.dataset.measure !== 'today_val';
            button.setAttribute('aria-pressed', button.dataset.measure === state.measure ? 'true' : 'false');
        });
        el('title').textContent = `${t('Grafik', 'Chart')} ${monthLabel(state.date.slice(0, 7))}`;

        renderReports();
        renderCharts();
        renderTable();
    };

    const syncUrl = () => {
        const url = new URL(window.location.href);
        url.search = new URLSearchParams({ m: selected.join(','), date: state.date, measure: state.measure }).toString();
        window.history.replaceState(null, '', url);
    };

    /** Tulisan tombol pasang mengikuti jumlah angka yang sedang tampil; itulah yang akan disimpan. */
    const syncPin = () => {
        const button = el('pin');
        if (!button) return;
        button.disabled = false;
        button.textContent = selected.length
            ? t(`Pasang ${selected.length} angka di Executive Dashboard`, `Show these ${selected.length} on Executive Dashboard`)
            : t('Kosongkan Executive Dashboard', 'Clear Executive Dashboard');
        el('pin-status').textContent = '';
    };

    const pin = async () => {
        el('pin').disabled = true;
        try {
            const res = await fetch(pinUrl, {
                method: 'PUT',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                body: JSON.stringify({ metrics: selected }),
            });
            const body = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(body.message || t('Gagal menyimpan.', 'Could not save.'));
            el('pin-status').textContent = body.message;
        } catch (error) {
            el('pin-status').textContent = error.message || t('Gagal menyimpan.', 'Could not save.');
        }
        el('pin').disabled = false;
    };

    /** Satu-satunya jalur setelah pilihan berubah. Server hanya dipanggil bila angka atau bulannya berbeda. */
    const load = async () => {
        controller?.abort();
        const fileOrder = [...metrics.keys()];
        selected.sort((a, b) => fileOrder.indexOf(a) - fileOrder.indexOf(b));
        dates = [...new Set(selected.flatMap((id) => metrics.get(id).dates))].sort();
        if (!dates.includes(state.date)) {
            // Bawaan: tanggal terakhir yang semua laporan hariannya sudah masuk.
            const daily = selected.map((id) => metrics.get(id)).filter((m) => m.type !== 'RECEIVING');
            state.date = [...dates].reverse().find((d) => daily.every((m) => m.dates.includes(d))) || dates[dates.length - 1] || '';
        }
        // File Receiving tidak punya bulan/tahun berjalan.
        if (selected.every((id) => metrics.get(id).type === 'RECEIVING')) state.measure = 'today_val';
        renderDates();
        syncPin();

        if (selected.length === 0) {
            showEmpty(t('Klik "Pilih angka" untuk menentukan yang mau ditampilkan.', 'Click "Choose figures" to pick what to show.'));
            return;
        }
        syncUrl();
        if (!state.date) {
            showEmpty(t('Belum ada data terbit untuk angka ini.', 'No published data for these figures yet.'));
            return;
        }

        const month = monthDates();
        const key = JSON.stringify([selected, month[0], month[month.length - 1]]);
        if (key !== loadedKey) {
            controller = new AbortController();
            el('reports').classList.add('opacity-50');
            const query = new URLSearchParams({ from: month[0], to: month[month.length - 1] });
            selected.forEach((id) => query.append('metrics[]', id));
            try {
                const res = await fetch(`${root.dataset.exploreUrl}?${query}`, { headers: { Accept: 'application/json' }, signal: controller.signal });
                const body = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(body.message || t('Pilihan tidak valid.', 'Invalid selection.'));
                series = body.series;
                loadedKey = key;
            } catch (error) {
                if (error.name !== 'AbortError') showEmpty(error.message || t('Gagal memuat data.', 'Could not load data.'));
                return;
            }
        }
        render();
    };

    const bind = () => {
        el('open-picker')?.addEventListener('click', openPicker);
        el('pin')?.addEventListener('click', pin);
        el('close-picker').addEventListener('click', () => picker.close());
        picker.addEventListener('click', (e) => {
            if (e.target === picker) picker.close(); // klik latar belakang
        });
        el('search').addEventListener('input', renderList);
        el('list').addEventListener('change', (e) => {
            const box = e.target.closest('input[type="checkbox"]');
            if (!box) return;
            draft = box.checked ? [...draft, box.value] : draft.filter((id) => id !== box.value);
            syncPicker();
        });
        el('clear').addEventListener('click', () => {
            draft = [];
            syncPicker();
        });
        el('tabs').addEventListener('click', (e) => {
            const button = e.target.closest('[data-tab]');
            if (!button) return;
            tab = button.dataset.tab;
            el('search').value = '';
            renderList();
        });
        el('chosen').addEventListener('click', (e) => {
            const button = e.target.closest('[data-unpick]');
            if (!button) return;
            draft = draft.filter((id) => id !== button.dataset.unpick);
            syncPicker();
        });
        // Data baru diminta sekali saat "Tampilkan", bukan di setiap centang.
        el('apply').addEventListener('click', () => {
            selected = [...draft];
            picker.close();
            load();
        });
        el('reports').addEventListener('click', (e) => {
            const button = e.target.closest('[data-remove]');
            if (!button) return;
            selected = selected.filter((id) => id !== button.dataset.remove);
            load();
        });
        el('date').addEventListener('change', (e) => {
            state.date = e.target.value;
            load();
        });
        root.querySelectorAll('[data-step]').forEach((button) => button.addEventListener('click', () => {
            state.date = dates[dates.indexOf(state.date) + Number(button.dataset.step)];
            load();
        }));
        root.querySelectorAll('[data-measure]').forEach((button) => button.addEventListener('click', () => {
            state.measure = button.dataset.measure;
            load();
        }));
        el('export').addEventListener('click', exportCsv);
    };

    (async () => {
        let reports = [];
        try {
            const res = await fetch(root.dataset.metricsUrl, { headers: { Accept: 'application/json' } });
            reports = ((await res.json()).reports || []).filter((r) => r.published_count > 0);
        } catch (_) {
            reports = [];
        }
        reports.forEach((report) => report.metrics.forEach((m) => {
            const id = `${report.report_type}:${m.key}`;
            metrics.set(id, { ...m, label: tidy(m.label), id, type: report.report_type, reportLabel: report.report_label, dates: report.dates });
        }));

        if (metrics.size === 0) {
            showEmpty(t('Belum ada data terbit. Unggah lewat PMS Report.', 'No published data yet. Upload it in PMS Report.'));
            return;
        }

        // Dari tautan, selain itu angka yang terpasang di Executive Dashboard, lalu angka utama tiap laporan.
        const sources = [(urlParams.get('m') || '').split(','), (root.dataset.pinned || '').split(','), DEFAULTS];
        selected = sources.map((ids) => [...new Set(ids)].filter((id) => metrics.has(id)).slice(0, MAX_METRICS)).find((ids) => ids.length) || [];

        bind();
        load();
        if (canPick && urlParams.has('pick')) openPicker();
    })();
}
