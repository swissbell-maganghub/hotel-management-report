import {
    ArcElement,
    BarController,
    BarElement,
    CategoryScale,
    Chart,
    Colors,
    DoughnutController,
    Filler,
    Legend,
    LineController,
    LineElement,
    LinearScale,
    PieController,
    PointElement,
    Title,
    Tooltip,
} from 'chart.js';
import chart3d, { depthSize } from './chart3d';

// Hanya bagian Chart.js yang dipakai (batang, garis/area, pie/donut) — bukan chart.js/auto yang membawa semuanya.
Chart.register(BarController, LineController, DoughnutController, PieController, BarElement, LineElement, PointElement, ArcElement, CategoryScale, LinearScale, Filler, Legend, Tooltip, Title, Colors);
// Semua grafik di aplikasi tampil 3D (batang, pie/donut, garis/area).
Chart.register(chart3d);

/**
 * Grafik di tab yang tersembunyi baru dibuat saat tab itu pertama dibuka (flushPendingCharts),
 * jadi halaman awal tidak membangun puluhan grafik yang belum terlihat. Render ulang pada kanvas
 * yang masih tertunda cukup mengganti konfigurasinya.
 */
const pendingCharts = new Map();

function makeChart(canvas, config) {
    if (canvas?.closest('.workspace-panel')?.classList.contains('hidden')) {
        Chart.getChart(canvas)?.destroy();
        pendingCharts.set(canvas, config);
        return null;
    }
    pendingCharts.delete(canvas);
    return new Chart(canvas, config);
}

function destroyChart(canvas) {
    Chart.getChart(canvas)?.destroy();
    pendingCharts.delete(canvas);
}

function flushPendingCharts() {
    pendingCharts.forEach((config, canvas) => {
        if (!canvas.isConnected) {
            pendingCharts.delete(canvas);
        } else if (!canvas.closest('.workspace-panel')?.classList.contains('hidden')) {
            pendingCharts.delete(canvas);
            new Chart(canvas, config);
        }
    });
}

/** Ubah opsi grafik yang sudah ada, atau yang masih tertunda supaya ikut saat dibuat. */
function patchChartOptions(canvas, options) {
    const chart = Chart.getChart(canvas);
    if (chart) {
        Object.assign(chart.options, options);
        chart.update('none');
    } else if (pendingCharts.has(canvas)) {
        const config = pendingCharts.get(canvas);
        config.options = Object.assign(config.options || {}, options);
    }
}
import {
    constructTable,
    createPaginatedRowModel,
    createSortedRowModel,
    rowPaginationFeature,
    rowSortingFeature,
    sortFns,
    tableFeatures,
} from '@tanstack/table-core';
import { storeReactivityBindings } from '@tanstack/table-core/store-reactivity-bindings';

// TanStack Table (headless): mengurus urutan dan halaman; markup tabel tetap milik kita.
const DATA_TABLE_FEATURES = tableFeatures({
    coreReactivityFeature: storeReactivityBindings(),
    rowSortingFeature,
    rowPaginationFeature,
    sortedRowModel: createSortedRowModel(),
    paginatedRowModel: createPaginatedRowModel(),
    sortFns,
});

const I18N = {
    id: {
        rows: 'baris',
        review: 'Periksa',
        view: 'Detail',
        edit: 'Ubah',
        del: 'Hapus',
        createReport: 'Buat Laporan Departemen',
        editReport: 'Ubah Laporan',
        minOneRow: 'Minimal harus ada 1 baris data.',
        titleRequired: 'Judul laporan wajib diisi.',
        saveFailed: 'Gagal menyimpan data.',
        networkError: 'Terjadi kesalahan jaringan.',
        department: 'Departemen',
        period: 'Periode',
        author: 'Penyusun',
        summaryNotes: 'Catatan Operasional',
        reviewNotes: 'Catatan Review HOD',
        downloadAttachment: 'Unduh Lampiran',
        workflowHistory: 'Histori Alur Laporan',
        hodVerification: 'Pemeriksaan & Verifikasi HOD',
        reviewPlaceholder: 'Tambahkan catatan pemeriksaan atau instruksi revisi...',
        markReviewed: 'Setujui & Teruskan ke GM',
        returnRevision: 'Kembalikan untuk Revisi',
        close: 'Tutup',
        checkingData: 'Sedang mengecek data terkontrol...',
        assistantUnavailable: 'Layanan asisten sementara tidak tersedia.',
        editUser: 'Ubah Pengguna',
        addUser: 'Tambah Pengguna Baru',
        total: 'Total',
    },
    en: {
        rows: 'rows',
        review: 'Review',
        view: 'View',
        edit: 'Edit',
        del: 'Del',
        createReport: 'Create Departmental Report',
        editReport: 'Edit Report',
        minOneRow: 'At least 1 row is required.',
        titleRequired: 'Report title is required.',
        saveFailed: 'Failed to save changes.',
        networkError: 'Network error occurred.',
        department: 'Department',
        period: 'Period',
        author: 'Author',
        summaryNotes: 'Operational Notes',
        reviewNotes: 'HOD Review Notes',
        downloadAttachment: 'Download Attachment',
        workflowHistory: 'Workflow Audit History',
        hodVerification: 'HOD Verification & Review',
        reviewPlaceholder: 'Add verification remarks or revision instructions...',
        markReviewed: 'Approve & Forward to GM',
        returnRevision: 'Return for Revision',
        close: 'Close',
        checkingData: 'Checking controlled data...',
        assistantUnavailable: 'Assistant service temporarily unavailable.',
        editUser: 'Edit User',
        addUser: 'Add New User',
        total: 'Total',
    },
};

function escapeHtml(str) {
    return String(str ?? '').replace(/[&<>"']/g, (s) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;',
    }[s]));
}

// Minimal Markdown for chatbot replies: **bold**, "- " bullets, "1. " steps, paragraphs.
// Escapes first, so model output can never inject HTML. ponytail: no lib; add marked+DOMPurify if tables/links are ever needed.
function renderChatText(str) {
    const inline = (s) => escapeHtml(s).replace(/\*\*(.+?)\*\*/g, '<strong class="font-semibold text-navy">$1</strong>');
    const out = [];
    let list = null; // { tag, items }
    let para = []; // consecutive text lines → one <p> with <br>; blank line ends it
    const flushList = () => {
        if (!list) return;
        const cls = list.tag === 'ul' ? 'list-disc' : 'list-decimal';
        out.push(`<${list.tag} class="${cls} pl-5 space-y-0.5">${list.items.map((i) => `<li>${i}</li>`).join('')}</${list.tag}>`);
        list = null;
    };
    const flushPara = () => {
        if (para.length) out.push(`<p>${para.join('<br>')}</p>`);
        para = [];
    };
    for (const raw of String(str ?? '').split('\n')) {
        const line = raw.trim();
        const m = line.match(/^(?:([-*•])|(\d+)[.)])\s+(.*)$/);
        if (m) {
            flushPara();
            const tag = m[1] ? 'ul' : 'ol';
            if (list?.tag !== tag) { flushList(); list = { tag, items: [] }; }
            list.items.push(inline(m[3]));
        } else if (line) {
            flushList();
            para.push(inline(line));
        } else {
            flushList();
            flushPara();
        }
    }
    flushList();
    flushPara();
    return out.join('');
}

function formatWita(value, withSeconds = true, isEn = document.documentElement.lang === 'en') {
    if (!value) return '-';
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return String(value);
    const localeTag = isEn ? 'en-GB' : 'id-ID';
    const datePart = new Intl.DateTimeFormat(localeTag, {
        timeZone: 'Asia/Makassar',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    }).format(d);
    const timePart = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Asia/Makassar',
        hour: '2-digit',
        minute: '2-digit',
        ...(withSeconds ? { second: '2-digit' } : {}),
        hour12: false,
    }).format(d);
    return `${datePart}, ${timePart} WITA`;
}

function formatWitaIsoDate(value) {
    if (!value) return '';
    if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)) return value;
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return String(value).slice(0, 10);
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Makassar',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(d);
}

function formatWitaDateLabel(value, isEn = false) {
    if (!value) return '-';
    const d = typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
        ? new Date(`${value}T12:00:00+08:00`)
        : new Date(value);
    if (Number.isNaN(d.getTime())) return String(value);
    return new Intl.DateTimeFormat(isEn ? 'en-GB' : 'id-ID', {
        timeZone: 'Asia/Makassar',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    }).format(d);
}

function extractErrorMessage(data, fallback) {
    if (data?.errors && typeof data.errors === 'object') {
        const first = Object.values(data.errors).flat()[0];
        if (first) return first;
    }
    return data?.message || fallback;
}

function showInlineError(boxId, message) {
    const el = document.getElementById(boxId);
    if (!el) return;
    if (!message) {
        el.classList.add('hidden');
        el.textContent = '';
        return;
    }
    el.textContent = message;
    el.classList.remove('hidden');
}

function initWorkspace() {
    const bootstrapEl = document.getElementById('workspace-bootstrap');
    if (!bootstrapEl) return;

    const boot = JSON.parse(bootstrapEl.textContent);
    const LOCALE = boot.locale || 'id';
    const IS_EN = LOCALE === 'en';
    const T = I18N[IS_EN ? 'en' : 'id'];
    const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const CURRENT_USER = boot.user;

    // Tiap halaman hanya membawa datanya sendiri, jadi pindah menu = memuat halaman tab itu.
    // `intent`: keadaan yang harus dipulihkan di halaman tujuan (detail laporan, bulan kalender, filter status).
    const goToTab = (tab, intent = null) => {
        if (intent) sessionStorage.setItem('sbwm_intent', JSON.stringify(intent));
        window.location.assign(`${window.location.pathname.replace(/pms-report\/.*$/, '')}?tab=${tab}`);
    };
    const TEMPLATES_DATA = boot.templates || [];
    let REPORTS_DATA = boot.reports || [];
    let REPORT_HISTORIES = boot.reportHistories || [];
    let POMEC_RECORDS = boot.pomecRecords || [];

    // Input tanggal filter: format browser (mm/dd/yyyy) diganti label aplikasi ("03 Des 2026"); kalender bawaan tetap dipakai.
    // ponytail: setter `value` per elemen ditimpa agar label ikut berubah saat kode lama mengisi/mereset nilainya.
    document.querySelectorAll('input[type="date"][data-pretty-date]').forEach((input) => {
        const wrap = document.createElement('span');
        wrap.className = 'relative block w-full';
        input.replaceWith(wrap);
        wrap.append(input);
        const label = document.createElement('span');
        label.className = 'pointer-events-none absolute inset-y-0 left-0 right-9 flex items-center px-3 text-xs truncate';
        label.setAttribute('aria-hidden', 'true');
        wrap.append(label);
        input.classList.add('text-transparent');
        const native = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
        const paint = () => {
            const v = native.get.call(input);
            label.textContent = v ? formatWitaDateLabel(v, IS_EN) : (IS_EN ? 'Any date' : 'Semua tanggal');
            label.classList.toggle('text-slate-400', !v);
            label.classList.toggle('text-navy', Boolean(v));
        };
        Object.defineProperty(input, 'value', { get: () => native.get.call(input), set: (v) => { native.set.call(input, v); paint(); } });
        input.addEventListener('input', paint);
        input.addEventListener('change', paint);
        input.addEventListener('click', () => input.showPicker?.());
        paint();
    });
    let POMEC_IMPORTS = boot.pomecImports || [];
    let WASTAGE_REPORTS = boot.wastageReports || [];
    let WASTAGE_RECORDS = []; // diisi modul Wastage (baris harian yang sudah dinormalisasi)
    let LB_REPORTS = boot.lostBreakageReports || []; // [LOST-BREAKAGE]
    let LB_RECORDS = boot.lostBreakageRecords || []; // [LOST-BREAKAGE]
    let MANAGED_USERS = boot.managedUsers || [];
    let AUDIT_LOGS = boot.auditLogs || [];
    let BACKUP_FILES = boot.backupFiles || [];

    let reportFilterState = { search: '', dept: boot.activeReportDept || '', template: '', period: '', date: '', status: 'all', list: false };
    let historyActionFilter = '';
    let adminFilterState = { search: '', role: '', dept: '', status: 'all' };
    let auditModuleFilter = '';
    let auditSearchQuery = '';
    let auditActorFilter = '';
    let auditSeverityFilter = '';
    let auditDateFrom = '';
    let auditWorkflowSearch = '';
    let auditWorkflowActionFilter = '';
    let pomecType = 'all'; // 'all' (Dashboard) | utilitas | 'compare' | 'control'
    let pomecReportStatus = 'all';
    let pomecReplace = null; // laporan POMEC yang dikembalikan HOD dan sedang diunggah ulang
    let pomecView = 'day'; // 'day' | 'week' ('month' hanya dipakai sementara oleh tren bulanan di tab Perbandingan)
    let pomecMetric = 'usage'; // grafik rincian: 'usage' | 'cost'
    let pomecMeter = ''; // rincian listrik/air: '' = Gabungan, atau nama meter
    let pomecPpj = localStorage.getItem('pomec_ppj') !== '0'; // listrik: + PPJ (bawaan ya, seperti tagihan PLN)
    let pomecPpjText = null; // "PPJ 10%": tarif dari file PLN data yang sedang tampil; null = tidak diketahui
    // Tampilan grafik POMEC: jenis, susunan, dan utilitas yang tampil; diingat di browser.
    const pomecPref = (key, fallback, allowed) => {
        const value = localStorage.getItem(key);
        return allowed.includes(value) ? value : fallback;
    };
    let pomecChartType = pomecPref('pomec_chart_type', 'bar', ['bar', 'line', 'area', 'pie', 'doughnut']);
    let pomecStacked = pomecPref('pomec_chart_stack', 'stack', ['stack', 'group']) === 'stack';
    let pomecCmpA = ''; // tab Perbandingan: bulan 'YYYY-MM' yang dinilai
    let pomecCmpB = ''; // dan bulan pembandingnya
    let pomecCmpType = 'electricity'; // grafik per tanggal: utilitas
    let pomecCmpMetric = 'usage'; // grafik per tanggal: 'usage' | 'cost'
    const pomecCmpOpen = new Set(); // utilitas yang rinciannya dibuka di tabel
    let pomecMonth = '';
    let editorRows = [];
    let editorTitleTouched = false;
    let currentPomecPreviewToken = null;

    const tableStates = {
        reports: { page: 1, perPage: 10, sortKey: 'period_date', sortDir: 'desc', lastFilterSig: '' },
        histories: { page: 1, perPage: 10, sortKey: 'created_at', sortDir: 'desc', lastFilterSig: '' },
        users: { page: 1, perPage: 10, sortKey: 'name', sortDir: 'asc', lastFilterSig: '' },
        audit: { page: 1, perPage: 10, sortKey: 'created_at', sortDir: 'desc', lastFilterSig: '' },
        auditWorkflow: { page: 1, perPage: 10, sortKey: 'created_at', sortDir: 'desc', lastFilterSig: '' },
    };

    function compareSortValues(a, b) {
        if (a === b) return 0;
        if (a === null || a === undefined || a === '') return 1;
        if (b === null || b === undefined || b === '') return -1;
        if (typeof a === 'number' && typeof b === 'number') return a - b;
        return String(a).localeCompare(String(b), IS_EN ? 'en' : 'id', { numeric: true, sensitivity: 'base' });
    }

    function paginateAndSort(items, state, filterSig, extractors, footerId, onUpdate) {
        if (state.lastFilterSig !== filterSig) {
            state.page = 1;
            state.lastFilterSig = filterSig;
        }

        const extractor = state.sortKey ? extractors[state.sortKey] : null;
        const sorted = extractor
            ? [...items].sort((a, b) => {
                const cmp = compareSortValues(extractor(a), extractor(b));
                return state.sortDir === 'asc' ? cmp : -cmp;
            })
            : [...items];

        const total = sorted.length;
        const totalPages = Math.max(1, Math.ceil(total / state.perPage));
        if (state.page > totalPages) state.page = totalPages;
        if (state.page < 1) state.page = 1;

        const startIdx = (state.page - 1) * state.perPage;
        const pageItems = sorted.slice(startIdx, startIdx + state.perPage);
        renderPaginationFooter(footerId, state, total, totalPages, startIdx, pageItems.length, onUpdate);
        return pageItems;
    }

    function renderPaginationFooter(footerId, state, total, totalPages, startIdx, shownCount, onUpdate, pageSizeOptions = [10, 25, 50]) {
        const container = document.getElementById(footerId);
        if (!container) return;
        if (total === 0) {
            container.innerHTML = '';
            return;
        }

        const from = startIdx + 1;
        const to = startIdx + shownCount;
        const pages = [];
        const addPage = (p) => { if (!pages.includes(p)) pages.push(p); };
        addPage(1);
        for (let p = Math.max(2, state.page - 1); p <= Math.min(totalPages - 1, state.page + 1); p++) addPage(p);
        if (totalPages > 1) addPage(totalPages);

        let pageButtonsHtml = '';
        let prev = 0;
        pages.forEach((p) => {
            if (prev && p - prev > 1) {
                pageButtonsHtml += '<span class="px-1.5 text-slate-400">…</span>';
            }
            const active = p === state.page;
            pageButtonsHtml += `<button type="button" data-pg="${p}" class="pg-btn min-w-[28px] h-7 px-2 rounded-lg text-xs font-mono-num font-semibold border transition cursor-pointer ${active ? 'bg-navy text-white border-navy' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'}">${p}</button>`;
            prev = p;
        });

        const sizes = Array.isArray(pageSizeOptions) && pageSizeOptions.length ? pageSizeOptions : [10, 25, 50];
        container.innerHTML = `
            <div class="px-5 py-3 bg-slate-50/60 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3 text-xs">
                <div class="flex items-center gap-2.5 text-slate-500">
                    <span>${IS_EN ? 'Showing' : 'Menampilkan'} <strong class="font-mono-num text-navy">${from}–${to}</strong> ${IS_EN ? 'of' : 'dari'} <strong class="font-mono-num text-navy">${total}</strong></span>
                    <select data-pg-size class="h-7 px-2 rounded-lg border border-slate-200 bg-white text-xs font-mono-num text-navy focus:outline-none focus:ring-2 focus:ring-teal/25">
                        ${sizes.map((n) => `<option value="${n}" ${state.perPage === n ? 'selected' : ''}>${n}/${IS_EN ? 'page' : 'hal'}</option>`).join('')}
                    </select>
                </div>
                <div class="flex items-center gap-1">
                    <button type="button" data-pg="${state.page - 1}" ${state.page <= 1 ? 'disabled' : ''} class="pg-btn h-7 px-2.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer">Prev</button>
                    ${pageButtonsHtml}
                    <button type="button" data-pg="${state.page + 1}" ${state.page >= totalPages ? 'disabled' : ''} class="pg-btn h-7 px-2.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer">Next</button>
                </div>
            </div>
        `;

        container.querySelectorAll('.pg-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const target = Number(btn.dataset.pg);
                if (!Number.isFinite(target) || target < 1 || target > totalPages || target === state.page) return;
                state.page = target;
                onUpdate();
            });
        });

        container.querySelector('[data-pg-size]')?.addEventListener('change', (e) => {
            state.perPage = Number(e.target.value) || sizes[0] || 10;
            state.page = 1;
            onUpdate();
        });
    }

    /**
     * Tabel data dengan TanStack Table: kepala kolom bisa diurutkan (aria-sort), 10 baris per halaman (dapat disesuaikan).
     * columns: [{ id, header, accessor?, cell, align?, visible?, tdClass? }]; tanpa accessor = tidak bisa diurutkan.
     */
    function createDataTable({ tableId, pagerId, columns, sorting = [], empty, pageSize = 10, pageSizeOptions = [10, 25, 50], rowClass = null, rowAttrs = null }) {
        const el = document.getElementById(tableId);
        if (!el) return null;
        const table = constructTable({
            features: DATA_TABLE_FEATURES,
            data: [],
            columns: columns.map((c) => ({
                id: c.id,
                accessorFn: c.accessor || (() => ''),
                header: c.id,
                enableSorting: !!c.accessor,
                sortingFn: 'basic',
                sortDescFirst: c.align === 'right',
            })),
            initialState: { sorting, pagination: { pageIndex: 0, pageSize } },
        });
        const text = (v) => (typeof v === 'function' ? v() : v);
        const alignCls = (c) => (c.align === 'right' ? 'text-right' : '');

        const render = () => {
            const { pageIndex, pageSize: currentPageSize } = table.store.state.pagination;
            const pageCount = Math.max(1, table.getPageCount());
            // Data berkurang (filter, hapus) dan halaman ini jadi kosong: mundur ke halaman terakhir.
            if (pageIndex >= pageCount) return table.setPageIndex(pageCount - 1);

            const shown = columns.filter((c) => !c.visible || c.visible());
            el.tHead.innerHTML = `<tr>${shown.map((c) => {
                const col = table.getColumn(c.id);
                const label = escapeHtml(text(c.header));
                if (!col.getCanSort()) return `<th scope="col" class="py-3 px-3.5 first:pl-5 last:pr-5 ${alignCls(c)}">${label}</th>`;
                const sorted = col.getIsSorted();
                const aria = sorted === 'asc' ? 'ascending' : (sorted === 'desc' ? 'descending' : 'none');
                return `<th scope="col" class="py-3 px-3.5 first:pl-5 last:pr-5 ${alignCls(c)}" aria-sort="${aria}">
                    <button type="button" data-sort="${c.id}" class="inline-flex items-center gap-1 uppercase tracking-wider font-semibold whitespace-nowrap hover:text-navy transition cursor-pointer ${c.align === 'right' ? 'flex-row-reverse' : ''}">
                        ${label}<span aria-hidden="true" class="text-2xs ${sorted ? 'text-navy' : 'opacity-40'}">${sorted === 'asc' ? '↑' : (sorted === 'desc' ? '↓' : '↕')}</span>
                    </button>
                </th>`;
            }).join('')}</tr>`;

            const rows = table.getRowModel().rows;
            el.tBodies[0].innerHTML = rows.length
                ? rows.map((row) => `<tr class="hover:bg-slate-50/70 transition ${rowClass ? rowClass(row.original) : ''}" ${rowAttrs ? rowAttrs(row.original) : ''}>${shown.map((c) => `<td class="py-3 px-3.5 first:pl-5 last:pr-5 ${alignCls(c)} ${c.tdClass || ''}">${c.cell(row.original)}</td>`).join('')}</tr>`).join('')
                : `<tr><td colspan="${shown.length}" class="py-8 text-center text-slate-400">${escapeHtml(text(empty))}</td></tr>`;

            const pager = { page: pageIndex + 1, perPage: currentPageSize };
            renderPaginationFooter(pagerId, pager, table.getPrePaginatedRowModel().rows.length, pageCount, pageIndex * currentPageSize, rows.length, () => {
                if (pager.perPage !== currentPageSize) table.setPageSize(pager.perPage);
                table.setPageIndex(pager.page - 1);
            }, pageSizeOptions);
        };

        el.tHead.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-sort]');
            if (btn) table.getColumn(btn.dataset.sort).getToggleSortingHandler()(e);
        });
        table.store.subscribe(render);

        return {
            setData(data, { resetPage = false } = {}) {
                table.setOptions((prev) => ({ ...prev, data }));
                if (resetPage && table.store.state.pagination.pageIndex !== 0) table.setPageIndex(0);
                else render();
            },
        };
    }

    function bindSortableHeaders(tableId, state, onUpdate) {
        const table = document.getElementById(tableId);
        if (!table) return;
        const headers = table.querySelectorAll('thead th[data-sort-key]');

        const syncIndicators = () => {
            headers.forEach((th) => {
                const key = th.dataset.sortKey;
                th.classList.add('whitespace-nowrap');
                let ind = th.querySelector('.sort-ind');
                if (!ind) {
                    const label = th.textContent.trim();
                    th.textContent = '';
                    const wrap = document.createElement('span');
                    wrap.className = 'inline-flex items-center gap-1 whitespace-nowrap';
                    const txt = document.createElement('span');
                    txt.textContent = label;
                    ind = document.createElement('span');
                    ind.className = 'sort-ind inline-block text-2xs font-mono-num opacity-60 shrink-0';
                    wrap.appendChild(txt);
                    wrap.appendChild(ind);
                    th.appendChild(wrap);
                }
                if (state.sortKey === key) {
                    ind.textContent = state.sortDir === 'asc' ? '↑' : '↓';
                    ind.classList.remove('opacity-60');
                    ind.classList.add('text-teal');
                } else {
                    ind.textContent = '↕';
                    ind.classList.add('opacity-60');
                    ind.classList.remove('text-teal');
                }
            });
        };

        headers.forEach((th) => {
            th.addEventListener('click', () => {
                const key = th.dataset.sortKey;
                if (!key) return;
                if (state.sortKey === key) {
                    state.sortDir = state.sortDir === 'asc' ? 'desc' : 'asc';
                } else {
                    state.sortKey = key;
                    state.sortDir = 'asc';
                }
                state.page = 1;
                syncIndicators();
                onUpdate();
            });
        });

        syncIndicators();
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------
    function statusBadgeHtml(status) {
        const meta = {
            approved: ['bg-emerald-50 text-emerald-700 border-emerald-200', IS_EN ? 'FINAL · GM APPROVED' : 'FINAL · DISETUJUI GM'],
            reviewed: ['bg-cyan-50 text-teal border-cyan-200', IS_EN ? 'HOD APPROVED · AWAITING GM' : 'DISETUJUI HOD · MENUNGGU GM'],
            in_review: ['bg-amber-50 text-amber-700 border-amber-200', IS_EN ? 'IN REVIEW' : 'DIPERIKSA HOD'],
            submitted: ['bg-amber-50 text-amber-700 border-amber-200', IS_EN ? 'AWAITING HOD' : 'MENUNGGU HOD'],
            returned: ['bg-rose-50 text-crimson-dark border-rose-200', IS_EN ? 'RETURNED' : 'DIKEMBALIKAN'],
            draft: ['bg-slate-100 text-slate-600 border-slate-200', 'DRAFT'],
        }[status] || ['bg-slate-100 text-slate-600 border-slate-200', String(status || '').toUpperCase()];

        // "FINAL" sudah berarti tersimpan sebagai laporan final; tidak perlu catatan tambahan.
        return `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border ${meta[0]}">${escapeHtml(meta[1])}</span>`;
    }

    // Tahap 3: GM (atau IT Admin) menyetujui laporan yang sudah disetujui HOD.
    function canApproveReport(rpt) {
        return rpt.status === 'reviewed' && ['gm', 'it_admin'].includes(CURRENT_USER.role);
    }

    // Laporan yang menunggu tindakan pengguna ini (sesuai peran).
    function needsMyAction(rpt) {
        return canReviewReport(rpt) || canApproveReport(rpt) || (rpt.status === 'returned' && canEditReport(rpt));
    }

    function canEditReport(rpt) {
        if (!['draft', 'returned'].includes(rpt.status)) return false;
        // Form manual dimatikan; hanya laporan POMEC yang masih bisa ditindaklanjuti.
        if (!rpt.pomec_import_id && !boot.manualReports) return false;
        if (['gm', 'it_admin'].includes(CURRENT_USER.role)) return true;
        const allowed = CURRENT_USER.inputtableDepartmentIds || [];
        return allowed.includes(rpt.department_id);
    }

    function canReviewReport(rpt) {
        if (!['submitted', 'in_review'].includes(rpt.status)) return false;
        if (['gm', 'it_admin'].includes(CURRENT_USER.role)) return true;
        const allowed = CURRENT_USER.reviewableDepartmentIds || [];
        return allowed.includes(rpt.department_id);
    }

    function refreshKpis() {
        const total = REPORTS_DATA.length;
        const pending = REPORTS_DATA.filter((r) => ['submitted', 'in_review'].includes(r.status)).length;
        const returned = REPORTS_DATA.filter((r) => r.status === 'returned').length;
        const reviewed = REPORTS_DATA.filter((r) => r.status === 'approved').length;

        const elTotal = document.getElementById('kpi-total');
        const elPending = document.getElementById('kpi-pending');
        const elReturned = document.getElementById('kpi-returned');
        const elBadge = document.getElementById('reports-tab-badge');

        if (elTotal) elTotal.textContent = total;
        if (elPending) elPending.textContent = pending;
        if (elReturned) elReturned.textContent = returned;
        const actionCount = REPORTS_DATA.filter(needsMyAction).length;
        if (elBadge) {
            elBadge.textContent = actionCount;
            elBadge.classList.toggle('hidden', actionCount === 0);
        }
        document.getElementById('notif-dot')?.classList.toggle('hidden', actionCount === 0);
        const pill = document.getElementById('notif-count-pill');
        if (pill) pill.textContent = actionCount;

        const pct = total > 0 ? Math.round((reviewed / total) * 100) : 0;
        const pctEl = document.getElementById('kpi-reviewed-pct');
        const barEl = document.getElementById('kpi-reviewed-bar');
        if (pctEl) pctEl.textContent = `${pct}% Final`;
        if (barEl) barEl.style.width = `${pct}%`;
    }

    function upsertReportInState(updated) {
        const idx = REPORTS_DATA.findIndex((r) => r.id === updated.id);
        if (idx >= 0) REPORTS_DATA[idx] = updated;
        else REPORTS_DATA.unshift(updated);

        if (Array.isArray(updated.histories)) {
            const dept = updated.department || null;
            updated.histories.forEach((h) => {
                if (!REPORT_HISTORIES.some((existing) => existing.id === h.id)) {
                    REPORT_HISTORIES.unshift({
                        ...h,
                        report: {
                            id: updated.id,
                            report_code: updated.report_code,
                            title: updated.title,
                            department: dept,
                            period_type: updated.period_type,
                            period_date: updated.period_date,
                            status: updated.status,
                        },
                    });
                }
            });
        }
        renderReportsTable();
        renderReportHistories();
        refreshKpis();
        if (updated.pomec_import_id) {
            renderPomecImports();
            renderPomecFreshness();
        }
        if (updated.wastage_report_id) syncWastageStatus(updated);
        if (updated.receiving_batch_id) syncReceivingStatus(updated);
        if (updated.lost_breakage_report_id) syncLostBreakageStatus(updated);
    }

    // -------------------------------------------------------------------------
    // 1. Sidebar, Tab Switching & Header User Menu
    // -------------------------------------------------------------------------
    const sidebar = document.getElementById('app-sidebar');
    const sidebarBackdrop = document.getElementById('sidebar-backdrop');
    const sidebarMobileOpen = document.getElementById('sidebar-mobile-open');
    const sidebarMobileClose = document.getElementById('sidebar-mobile-close');
    // [DATA-HUB] Sub menu PMS Report bisa dilipat; pilihannya diingat, kecuali sedang di salah satu halamannya.
    const pmsToggle = document.getElementById('pms-subnav-toggle');
    const pmsSubnav = document.getElementById('pms-subnav');
    if (pmsToggle && pmsSubnav) {
        const setPmsOpen = (open) => {
            pmsSubnav.classList.toggle('is-closed', !open);
            pmsToggle.setAttribute('aria-expanded', String(open));
        };
        let remembered = null;
        try { remembered = localStorage.getItem('sbwm_pms_menu'); } catch {}
        setPmsOpen(remembered !== '0' || pmsSubnav.querySelector('[aria-current]') !== null);
        // Animasi baru aktif setelah keadaan awal terpasang, supaya tidak "menutup sendiri" saat halaman dimuat.
        requestAnimationFrame(() => requestAnimationFrame(() => pmsSubnav.classList.add('is-ready')));
        pmsToggle.addEventListener('click', () => {
            const open = pmsToggle.getAttribute('aria-expanded') !== 'true';
            setPmsOpen(open);
            try { localStorage.setItem('sbwm_pms_menu', open ? '1' : '0'); } catch {}
        });
    }

    const sidebarCollapseBtn = document.getElementById('sidebar-collapse-btn');
    const SIDEBAR_KEY = 'sbwm_sidebar_collapsed';

    function applySidebarCollapsed(collapsed) {
        if (!sidebar) return;
        sidebar.classList.toggle('sidebar-collapsed', collapsed);
    }

    if (localStorage.getItem(SIDEBAR_KEY) === '1') {
        applySidebarCollapsed(true);
    }

    sidebarCollapseBtn?.addEventListener('click', () => {
        const nextCollapsed = !sidebar?.classList.contains('sidebar-collapsed');
        applySidebarCollapsed(nextCollapsed);
        try { localStorage.setItem(SIDEBAR_KEY, nextCollapsed ? '1' : '0'); } catch {}
    });

    function openMobileSidebar() {
        sidebar?.classList.remove('-translate-x-full');
        sidebarBackdrop?.classList.remove('hidden');
    }

    function closeMobileSidebar() {
        sidebar?.classList.add('-translate-x-full');
        sidebarBackdrop?.classList.add('hidden');
    }

    sidebarMobileOpen?.addEventListener('click', openMobileSidebar);
    sidebarMobileClose?.addEventListener('click', closeMobileSidebar);
    sidebarBackdrop?.addEventListener('click', closeMobileSidebar);

    const userMenuBtn = document.getElementById('user-menu-btn');
    const userMenuDropdown = document.getElementById('user-menu-dropdown');
    const userMenuChevron = document.getElementById('user-menu-chevron');
    const userMenuContainer = document.getElementById('user-menu-container');

    window.closeUserMenu = function () {
        userMenuDropdown?.classList.add('hidden');
        userMenuChevron?.classList.remove('rotate-180');
    };

    userMenuBtn?.addEventListener('click', (e) => {
        e.stopPropagation();
        const willOpen = userMenuDropdown?.classList.contains('hidden');
        userMenuDropdown?.classList.toggle('hidden');
        userMenuChevron?.classList.toggle('rotate-180', !!willOpen);
    });

    // GM Top Bar Menus & App Switcher (tanpa sidebar kiri)
    const gmMenuTriggers = Array.from(document.querySelectorAll('[data-gm-menu-trigger]'));
    const gmMenuPanels = Array.from(document.querySelectorAll('[data-gm-menu-panel]'));

    function closeGmMenus(exceptKey = null) {
        gmMenuPanels.forEach((panel) => {
            if (panel.dataset.gmMenuPanel !== exceptKey) {
                panel.classList.add('hidden');
            }
        });
        gmMenuTriggers.forEach((btn) => {
            if (btn.dataset.gmMenuTrigger !== exceptKey) {
                btn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    gmMenuTriggers.forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const key = btn.dataset.gmMenuTrigger;
            const panel = document.querySelector(`[data-gm-menu-panel="${key}"]`);
            if (!panel) return;
            const willOpen = panel.classList.contains('hidden');
            closeGmMenus(willOpen ? key : null);
            window.closeUserMenu();
            notifDropdown?.classList.add('hidden');
            panel.classList.toggle('hidden', !willOpen);
            document.querySelectorAll(`[data-gm-menu-trigger="${key}"]`).forEach((t) => {
                t.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            });
            // Bila dibuka dari tombol bottom nav di HP, scroll lembut ke atas agar popover langsung terlihat.
            if (willOpen && key === 'app-switcher' && window.innerWidth < 1024) {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        });
    });

    document.addEventListener('click', (e) => {
        if (userMenuContainer && !userMenuContainer.contains(e.target)) {
            window.closeUserMenu();
        }
        if (notifContainer && !notifContainer.contains(e.target)) {
            notifDropdown?.classList.add('hidden');
        }
        if (gmMenuPanels.length > 0 && !e.target.closest('[data-gm-menu-wrap]') && !e.target.closest('[data-gm-menu-trigger]')) {
            closeGmMenus();
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeGmMenus();
        }
    });

    // Live WITA Operational Clock (Makassar Asia/Makassar UTC+8)
    (function startWitaClock() {
        function formatLiveWita(now) {
            const localeTag = IS_EN ? 'en-GB' : 'id-ID';
            const dayPart = new Intl.DateTimeFormat(localeTag, { timeZone: 'Asia/Makassar', weekday: 'short' }).format(now);
            const datePart = new Intl.DateTimeFormat(localeTag, { timeZone: 'Asia/Makassar', day: '2-digit', month: 'short', year: 'numeric' }).format(now);
            const timePart = new Intl.DateTimeFormat('en-GB', {
                timeZone: 'Asia/Makassar',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: false,
            }).format(now);
            return `${dayPart}, ${datePart} • ${timePart} WITA`;
        }
        function tick() {
            if (document.hidden) return;
            const targets = document.querySelectorAll('[data-wita-clock]');
            if (targets.length === 0) return;
            try {
                const formatted = formatLiveWita(new Date());
                targets.forEach((el) => {
                    el.textContent = formatted;
                });
            } catch {}
        }
        tick();
        setInterval(tick, 1000);
    })();

    // Actionable Report Notifications Dropdown
    const notifContainer = document.getElementById('notif-container');
    const notifBtn = document.getElementById('notif-btn');
    const notifDropdown = document.getElementById('notif-dropdown');

    function renderNotifList() {
        const listEl = document.getElementById('notif-list');
        const dotEl = document.getElementById('notif-dot');
        const pillEl = document.getElementById('notif-count-pill');
        if (!listEl) return;

        const actionable = REPORTS_DATA.filter(needsMyAction);
        dotEl?.classList.toggle('hidden', actionable.length === 0);
        if (pillEl) pillEl.textContent = actionable.length;

        if (actionable.length === 0) {
            listEl.innerHTML = `<div class="p-4 text-center text-slate-400">${IS_EN ? 'All reports are up to date.' : 'Tidak ada laporan yang menunggu tindakan.'}</div>`;
            return;
        }

        listEl.innerHTML = actionable.slice(0, 6).map((r) => `
            <button type="button" onclick="notifDropdownClose(); openReportDetail(${r.id})"
                class="w-full text-left px-4 py-3 hover:bg-slate-50 transition flex items-start justify-between gap-2 cursor-pointer">
                <div class="min-w-0">
                    <div class="font-semibold text-navy truncate">${escapeHtml(r.title)}</div>
                    <div class="text-2xs font-mono-num text-slate-500">${escapeHtml(r.report_code)} &bull; ${escapeHtml(r.department?.code || '')}</div>
                </div>
                <span class="shrink-0 px-2 py-0.5 rounded-full text-2xs font-semibold ${r.status === 'returned' ? 'bg-rose-50 text-crimson-dark' : (r.status === 'reviewed' ? 'bg-cyan-50 text-teal' : 'bg-amber-50 text-amber-700')}">
                    ${escapeHtml(r.status === 'returned' ? (IS_EN ? 'REVISE' : 'REVISI') : (r.status === 'reviewed' ? (IS_EN ? 'GM APPROVAL' : 'PERSETUJUAN GM') : (IS_EN ? 'HOD REVIEW' : 'REVIEW HOD')))}
                </span>
            </button>
        `).join('');
    }

    window.notifDropdownClose = function () {
        notifDropdown?.classList.add('hidden');
    };

    notifBtn?.addEventListener('click', (e) => {
        e.stopPropagation();
        renderNotifList();
        notifDropdown?.classList.toggle('hidden');
    });

    // Engineering melapor lewat POMEC: halaman laporannya adalah POMEC.
    const hasPomec = () => !!document.getElementById('pomec-root');
    const engOnly = () => (boot.accessibleDepts || []).length === 1 && boot.accessibleDepts[0].code === 'ENG' && hasPomec();
    // Departemen yang melapor lewat modul (pola POMEC): Engineering → POMEC, F&B → Wastage.
    const moduleTabOf = (code) => ({ ENG: 'pomec', FNB: 'wastage' })[code] || null;
    const hasModulePage = (tab) => !!document.getElementById(`${tab}-root`);
    const onlyModuleTab = () => {
        const depts = boot.accessibleDepts || [];
        const tab = depts.length === 1 ? moduleTabOf(depts[0].code) : null;
        return tab && hasModulePage(tab) ? tab : null;
    };

    const renderedTabs = new Set();

    window.switchWorkspaceTab = function (tabKey) {
        if (!(tabKey in (boot.tabLabels || {}))) return;
        closeMobileSidebar();
        if (tabKey !== boot.activeTab) goToTab(tabKey);
    };

    // -------------------------------------------------------------------------
    // 2. Modals
    // -------------------------------------------------------------------------
    window.openModal = function (id) {
        const el = document.getElementById(id);
        if (!el) return;
        el.classList.remove('hidden');
        el.classList.add('flex');
    };

    window.closeModal = function (id) {
        const el = document.getElementById(id);
        if (!el) return;
        el.classList.add('hidden');
        el.classList.remove('flex');
    };

    // Close modal on Escape key or backdrop click
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            document.querySelectorAll('[id^="modal-"]').forEach((m) => {
                if (!m.classList.contains('hidden')) window.closeModal(m.id);
            });
        }
    });

    document.querySelectorAll('[data-backdrop-close="true"]').forEach((backdrop) => {
        backdrop.addEventListener('click', (e) => {
            if (e.target === backdrop) window.closeModal(backdrop.id);
        });
    });

    // -------------------------------------------------------------------------
    // 3. Departmental Reports Table & Instant Filter
    // -------------------------------------------------------------------------
    function reportMatchesFilters(rpt, ignoreStatus = false) {
        const q = reportFilterState.search.trim().toLowerCase();
        if (!ignoreStatus && reportFilterState.status !== 'all' && rpt.status !== reportFilterState.status) return false;
        if (reportFilterState.dept && rpt.department?.code !== reportFilterState.dept) return false;
        if (reportFilterState.template && rpt.template?.code !== reportFilterState.template) return false;
        if (reportFilterState.period && rpt.period_type !== reportFilterState.period) return false;
        if (reportFilterState.date && formatWitaIsoDate(rpt.period_date) !== reportFilterState.date) return false;
        if (q) {
            const hay = `${rpt.report_code} ${rpt.title} ${rpt.creator?.name || ''} ${rpt.department?.code || ''} ${rpt.department?.name || ''} ${rpt.template?.name || ''}`.toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    }

    // Ringkasan semua departemen tampil selama belum memilih departemen, memfilter, atau membuka daftar lengkap.
    function isReportsOverview() {
        const f = reportFilterState;
        return (boot.accessibleDepts || []).length > 1 && !f.dept && !f.template && !f.list && !f.search.trim() && !f.period && !f.date && f.status === 'all';
    }

    // Satu departemen dibuka GM/IT Admin tanpa filter apa pun: tampil sebagai overview, bukan daftar.
    function isDeptOverview() {
        const f = reportFilterState;
        return (boot.accessibleDepts || []).length > 1 && !!f.dept && !f.template && !f.list && !f.search.trim() && !f.period && !f.date && f.status === 'all';
    }

    // Kartu Analitik yang bisa diklik: periode terakhir → daftar periode itu, persetujuan → laporan final, tindakan → antrean.
    function handleInsightJump(tile) {
        const jump = tile.dataset.riJump;
        if (jump === 'latest') {
            if (!tile.dataset.period) return;
            reportFilterState.date = tile.dataset.period;
            const dt = document.getElementById('report-date-filter');
            if (dt) dt.value = reportFilterState.date;
            renderReportsTable();
            renderReportHistories();
            document.getElementById('reports-table')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } else if (jump === 'approved') {
            if (reportFilterState.status !== 'approved') window.setReportStatusFilter('approved');
            document.getElementById('reports-table')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } else if (jump === 'action') {
            document.getElementById('reports-action-list')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }
    document.getElementById('reports-insights-body')?.addEventListener('click', (e) => {
        const tile = e.target.closest('[data-ri-jump]');
        if (tile) handleInsightJump(tile);
    });
    document.getElementById('reports-insights-body')?.addEventListener('keydown', (e) => {
        const tile = e.target.closest('[data-ri-jump][role="button"]');
        if (tile && (e.key === 'Enter' || e.key === ' ')) {
            e.preventDefault();
            handleInsightJump(tile);
        }
    });

    // Breadcrumb departemen di daftar lengkap: kembali ke overview departemen itu.
    window.openDeptOverview = function () {
        const dept = reportFilterState.dept;
        clearReportFilters();
        reportFilterState.dept = dept;
        renderReportsTable();
        renderReportHistories();
        window.scrollTo({ top: 0 });
    };

    function updateKpiRow() {
        const shown = (id) => document.getElementById(id)?.classList.contains('hidden') === false;
        // Hanya di ringkasan semua departemen; dashboard dan halaman lain punya ringkasan sendiri.
        const show = (shown('tab-panel-reports') && isReportsOverview())
            && ![...document.querySelectorAll('[data-own-kpis]')].some((el) => !el.closest('.workspace-panel')?.classList.contains('hidden'));
        document.getElementById('report-kpi-row')?.classList.toggle('hidden', !show);
    }

    // Satu kartu per departemen, lalu laporan yang masih menunggu.
    function renderReportsOverview() {
        const grid = document.getElementById('reports-overview-cards');
        const waitingList = document.getElementById('reports-overview-waiting');
        if (!grid || !waitingList) return;
        const deptName = (d) => (IS_EN ? (d.name_en || d.name) : d.name);
        const card = 'bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_18px_-10px_rgba(15,41,66,0.28)]';
        const deptIconMap = {
            FO: 'call-bell',
            FNB: 'fork-knife',
            HK: 'bed',
            ENG: 'wrench',
            FIN: 'coins',
            SLS: 'chart-line-up',
            HR: 'users-three',
        };

        grid.innerHTML = (boot.accessibleDepts || []).map((dept) => {
            const own = REPORTS_DATA.filter((r) => r.department?.code === dept.code);
            const parts = REPORT_STATUS_META.map((m) => ({ ...m, count: own.filter((r) => r.status === m.key).length })).filter((m) => m.count);
            const reviewed = own.filter((r) => r.status === 'approved').length;
            const approvedPct = own.length ? Math.round((reviewed / own.length) * 100) : 0;
            const latest = own.reduce((max, r) => {
                const d = formatWitaIsoDate(r.period_date);
                return d > max ? d : max;
            }, '');
            const iconFile = deptIconMap[dept.code] || 'buildings';

            return `<div class="${card} flex flex-col hover:border-teal/60 hover:-translate-y-0.5 hover:shadow-md transition-all">
                <button type="button" data-open-dept="${escapeHtml(dept.code)}" class="grow flex flex-col p-5 text-left cursor-pointer group">
                    <span class="flex items-start justify-between gap-3 w-full">
                        <span class="flex items-center gap-3 min-w-0">
                            <span class="exec-icon shrink-0" aria-hidden="true">
                                <img src="/images/nav3d/${iconFile}.webp" alt="" width="192" height="192" decoding="async" draggable="false">
                            </span>
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-heading font-bold text-navy group-hover:text-teal transition">${escapeHtml(deptName(dept))}</span>
                            </span>
                        </span>
                        <span class="shrink-0 inline-flex items-center px-2 py-0.5 rounded-full text-2xs font-mono-num font-semibold border ${own.length ? (approvedPct >= 80 ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-cyan-50 text-teal border-cyan-200') : 'bg-slate-50 text-slate-400 border-slate-200'}">
                            ${own.length ? `${approvedPct}% ${IS_EN ? 'final' : 'final'}` : (IS_EN ? 'Empty' : 'Kosong')}
                        </span>
                    </span>

                    <span class="mt-4 flex items-baseline justify-between gap-2 w-full">
                        <span>
                            <span class="text-2xl font-heading font-extrabold font-mono-num text-navy">${own.length}</span>
                            <span class="ml-1 text-xs text-slate-500">${IS_EN ? (own.length === 1 ? 'report' : 'reports') : 'laporan'}</span>
                        </span>
                        <span class="text-2xs font-mono-num text-slate-500">${reviewed}/${own.length} ${IS_EN ? 'approved' : 'disetujui'}</span>
                    </span>

                    <span class="mt-2.5 flex gap-0.5 h-2.5 w-full rounded-full overflow-hidden bg-slate-100" aria-hidden="true">${parts.map((m) => `<span style="flex:${m.count} 1 0%;background-color:${m.color}"></span>`).join('')}</span>

                    <span class="mt-3 mb-4 flex flex-wrap gap-x-3 gap-y-1 text-xs text-slate-600 min-h-5">${parts.length
                        ? parts.map((m) => `<span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-full shrink-0" style="background-color:${m.color}"></span>${m.count} ${escapeHtml(m.label)}</span>`).join('')
                        : `<span class="text-slate-400">${IS_EN ? 'No reports yet' : 'Belum ada laporan'}</span>`}</span>

                    <span class="mt-auto pt-3 w-full border-t border-slate-100 flex items-center justify-between gap-2 text-2xs">
                        <span class="font-mono-num text-slate-400">${latest ? `${IS_EN ? 'Latest' : 'Terbaru'}: ${escapeHtml(formatWitaDateLabel(latest, IS_EN))}` : (IS_EN ? 'No period yet' : 'Belum ada periode')}</span>
                        <span class="font-semibold text-teal group-hover:translate-x-0.5 transition-transform">${IS_EN ? 'Open' : 'Buka'} &rarr;</span>
                    </span>
                </button>
            </div>`;
        }).join('');

        const since = (r) => r.submitted_at || r.updated_at;
        const waiting = REPORTS_DATA.filter((r) => ['submitted', 'in_review', 'returned'].includes(r.status))
            .sort((a, b) => new Date(since(a)) - new Date(since(b)));
        const waitingCountEl = document.getElementById('reports-overview-waiting-count');
        if (waitingCountEl) {
            waitingCountEl.textContent = waiting.length;
        }
        const rows = waiting.slice(0, 6).map((r) => `<li>
            <button type="button" data-open-report="${Number(r.id)}" class="w-full flex flex-wrap items-center gap-x-3 gap-y-1.5 px-5 py-3.5 text-left hover:bg-slate-50/80 transition cursor-pointer group">
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg bg-slate-100 text-navy text-2xs font-semibold shrink-0">${escapeHtml(r.department ? deptName(r.department) : '-')}</span>
                <span class="flex-1 min-w-[180px] truncate text-sm font-semibold text-navy group-hover:text-teal transition">${escapeHtml(r.title)}</span>
                <span class="text-xs font-mono-num text-slate-500 whitespace-nowrap">${IS_EN ? 'since' : 'sejak'} ${escapeHtml(formatWitaDateLabel(since(r), IS_EN))}</span>
                ${statusBadgeHtml(r.status)}
            </button>
        </li>`);
        if (waiting.length > 6) rows.push(`<li class="px-5 py-3 text-xs text-slate-500 bg-slate-50/50">${IS_EN ? `${waiting.length - 6} more in all reports.` : `${waiting.length - 6} lainnya ada di semua laporan.`}</li>`);
        waitingList.innerHTML = rows.join('') || `<li class="px-5 py-8 text-center text-xs text-slate-400">${IS_EN ? 'Nothing is waiting.' : 'Tidak ada laporan yang menunggu.'}</li>`;
    }

    document.getElementById('reports-overview')?.addEventListener('click', (e) => {
        const target = e.target.closest('button');
        if (!target) return;
        if (target.dataset.openDept) {
            window.selectReportDepartment(target.dataset.openDept);
            window.scrollTo({ top: 0 });
        } else if (target.dataset.openReport) {
            window.openReportDetail(Number(target.dataset.openReport));
        } else if (target.hasAttribute('data-show-all-reports')) {
            reportFilterState.list = true;
            renderReportsTable();
            renderReportHistories();
        }
    });

    function renderReportsTable() {
        const tbody = document.getElementById('reports-tbody');
        const emptyOnboard = document.getElementById('reports-empty-onboarding');
        const emptyFilter = document.getElementById('reports-empty-filter');
        if (!tbody) return;

        const q = reportFilterState.search.trim().toLowerCase();
        const filtered = REPORTS_DATA.filter((rpt) => reportMatchesFilters(rpt));
        try {
            syncReportDepartmentSubmenus();
        } catch (err) {
            console.error('Failed to sync department submenus:', err);
        }
        const overview = isReportsOverview();
        document.getElementById('reports-overview')?.classList.toggle('hidden', !overview);
        document.getElementById('reports-list-view')?.classList.toggle('hidden', overview);
        document.getElementById('reports-back-btn')?.classList.toggle('hidden', overview);
        updateKpiRow();
        if (overview) {
            renderReportsOverview();
            return;
        }
        // GM/IT Admin di satu departemen: overview ringkas; filter, tabel, dan histori hanya di daftar lengkap.
        const deptOverview = isDeptOverview();
        document.querySelectorAll('[data-dept-list-only]').forEach((el) => el.classList.toggle('hidden', deptOverview));
        document.querySelectorAll('[data-dept-overview-only]').forEach((el) => el.classList.toggle('hidden', !deptOverview));
        // Antrean satu departemen pendek: tanpa scroll di dalam kartu.
        document.getElementById('reports-action-list')?.classList.toggle('max-h-64', !deptOverview);
        if (deptOverview) {
            document.getElementById('reports-insights-body')?.classList.remove('hidden');
            try {
                renderDeptOverview(reportFilterState.dept);
            } catch (err) {
                console.error('Failed to render department overview:', err);
            }
        }
        try {
            renderReportsInsights(filtered);
        } catch (err) {
            console.error('Failed to render report analytics:', err);
        }

        const countEl = document.getElementById('report-filter-count');
        if (countEl) countEl.textContent = `${filtered.length}/${REPORTS_DATA.length}`;
        const hasActiveFilter = !!(q || reportFilterState.dept || reportFilterState.template || reportFilterState.period || reportFilterState.date || reportFilterState.status !== 'all');
        document.getElementById('report-reset-btn')?.classList.toggle('hidden', !hasActiveFilter);

        emptyOnboard?.classList.toggle('hidden', REPORTS_DATA.length > 0);
        emptyFilter?.classList.toggle('hidden', REPORTS_DATA.length === 0 || filtered.length > 0);

        const filterSig = JSON.stringify(reportFilterState);
        const pageItems = paginateAndSort(
            filtered,
            tableStates.reports,
            filterSig,
            {
                title: (r) => r.title || '',
                department: (r) => (IS_EN ? (r.department?.name_en || r.department?.name) : r.department?.name) || '',
                period_date: (r) => formatWitaIsoDate(r.period_date) || '',
                creator: (r) => r.creator?.name || '',
                status: (r) => r.status || '',
            },
            'reports-pagination',
            renderReportsTable
        );

        tbody.innerHTML = pageItems.map((rpt) => {
            const deptName = IS_EN ? (rpt.department?.name_en || rpt.department?.name) : rpt.department?.name;
            const tplName = IS_EN ? (rpt.template?.name_en || rpt.template?.name) : rpt.template?.name;
            const periodStr = formatWitaDateLabel(rpt.period_date, IS_EN);
            const rowCount = Array.isArray(rpt.rows_data) ? rpt.rows_data.length : 0;

            return `
                <tr class="hover:bg-slate-50/70 transition">
                    <td class="py-4 px-5 align-middle min-w-[240px]">
                        <div class="font-semibold text-navy leading-snug">${escapeHtml(rpt.title)}</div>
                        <div class="text-xs font-mono-num text-slate-500 mt-0.5">${escapeHtml(rpt.report_code)} &bull; ${rowCount} ${T.rows}</div>
                    </td>
                    <td class="py-4 px-5 align-middle min-w-[200px]">
                        <div class="text-xs font-semibold text-slate-700">${escapeHtml(deptName)}</div>
                        <div class="text-2xs text-slate-500 mt-0.5">${escapeHtml(tplName)}</div>
                    </td>
                    <td class="py-4 px-5 align-middle whitespace-nowrap text-xs font-mono-num text-slate-600">
                        <div>${escapeHtml(periodStr)} <span class="text-2xs uppercase text-slate-400">(${escapeHtml(rpt.period_type)})</span></div>
                        <div class="text-2xs text-slate-400 mt-0.5">${escapeHtml(formatWita(rpt.reviewed_at || rpt.submitted_at || rpt.updated_at, false))}</div>
                    </td>
                    <td class="py-4 px-5 align-middle whitespace-nowrap text-xs text-slate-600">${escapeHtml(rpt.creator?.name || '-')}</td>
                    <td class="py-4 px-5 align-middle whitespace-nowrap">${statusBadgeHtml(rpt.status)}</td>
                    <td class="py-4 px-5 align-middle text-right whitespace-nowrap">
                        <div class="inline-flex items-center justify-end gap-1.5">
                            <button type="button" onclick="openReportDetail(${rpt.id}${reportFilterState.date ? `, '${reportFilterState.date}'` : ''})" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-navy hover:text-white text-navy transition cursor-pointer">
                                ${canReviewReport(rpt) ? T.review : T.view}
                            </button>
                            ${canEditReport(rpt) && !rpt.pomec_import_id && !rpt.wastage_report_id && !rpt.lost_breakage_report_id ? `
                                <button type="button" onclick="openReportEditor(${rpt.id})" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-teal/10 text-teal hover:bg-teal hover:text-white transition cursor-pointer">
                                    ${T.edit}
                                </button>` : ''}
                            ${(canEditReport(rpt) && rpt.status === 'draft') ? `
                                <button type="button" onclick="openDeleteDraftModal(${rpt.id}, '${escapeHtml(rpt.report_code)}')" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-rose-50 text-crimson-dark hover:bg-crimson hover:text-white transition cursor-pointer">
                                    ${T.del}
                                </button>` : ''}
                            <a href="/reports/${rpt.id}/export/excel" class="inline-block px-2.5 py-1.5 rounded-lg text-xs font-semibold border border-slate-200 text-slate-600 hover:bg-slate-50">XLSX</a>
                            <a href="/reports/${rpt.id}/export/pdf" class="inline-block px-2.5 py-1.5 rounded-lg text-xs font-semibold border border-slate-200 text-crimson-dark hover:bg-rose-50">PDF</a>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');
    }

    // -------------------------------------------------------------------------
    // 3b. Reports Analytics (charts follow filters, click-to-filter)
    // -------------------------------------------------------------------------
    const REPORT_STATUS_META = [
        { key: 'approved', label: IS_EN ? 'Final (GM)' : 'Final (GM)', color: '#059669' },
        { key: 'reviewed', label: IS_EN ? 'Awaiting GM' : 'Menunggu GM', color: '#0891B2' },
        { key: 'in_review', label: IS_EN ? 'In Review' : 'Sedang Direview', color: '#1E6B7B' },
        { key: 'submitted', label: IS_EN ? 'Submitted' : 'Menunggu Review', color: '#D97706' },
        { key: 'returned', label: IS_EN ? 'Returned' : 'Perlu Revisi', color: '#F04E30' },
        { key: 'draft', label: 'Draft', color: '#CBD5E1' },
    ];

    const isDarkTheme = () => document.documentElement.classList.contains('dark');
    const chartTextColor = () => (isDarkTheme() ? '#8D96A8' : '#64748B');
    const chartStrongLabelColor = () => (isDarkTheme() ? '#E8ECF4' : '#0F2942');
    const chartGridColor = () => (isDarkTheme() ? 'rgba(255, 255, 255, 0.065)' : 'rgba(148, 163, 184, 0.14)');
    const chartPointBorderColor = () => (isDarkTheme() ? '#11151E' : '#FFFFFF');
    const chartEmptyTrackColor = () => (isDarkTheme() ? ['#1F2636'] : ['#E2E8F0']);

    function applyChartThemeDefaults() {
        Chart.defaults.color = chartTextColor();
        Chart.defaults.borderColor = chartGridColor();
        if (Chart.defaults.plugins?.legend?.labels) {
            Chart.defaults.plugins.legend.labels.color = chartTextColor();
        }
        if (Chart.defaults.plugins?.tooltip) {
            Chart.defaults.plugins.tooltip.backgroundColor = isDarkTheme() ? 'rgba(11, 14, 21, 0.96)' : 'rgba(15, 41, 66, 0.94)';
            Chart.defaults.plugins.tooltip.titleColor = '#F8FAFC';
            Chart.defaults.plugins.tooltip.bodyColor = isDarkTheme() ? '#D4DAE6' : '#E2E8F0';
            Chart.defaults.plugins.tooltip.borderColor = isDarkTheme() ? 'rgba(255, 255, 255, 0.14)' : 'rgba(148, 163, 184, 0.18)';
            Chart.defaults.plugins.tooltip.borderWidth = 1;
        }
    }

    function configureExecutiveCharts() {
        Chart.defaults.font.family = "'Inter', ui-sans-serif, system-ui, sans-serif";
        // Batasi DPR kanvas ke 1.5 agar grafik 3D tetap tajam namun hemat beban GPU/CPU di layar HiDPI.
        Chart.defaults.devicePixelRatio = Math.min(window.devicePixelRatio || 1, 1.5);
        // Grafik langsung tergambar, tanpa tumbuh pelan.
        Chart.defaults.animation = false;
        // Hover & tooltip tanpa animasi berulang agar tidak memicu gambar ulang 3D beruntun saat kursor bergerak.
        Chart.defaults.transitions.active.animation.duration = 0;
        Chart.defaults.transitions.resize.animation.duration = 0;
        Chart.defaults.plugins.tooltip.animation.duration = 0;

        Object.assign(Chart.defaults.plugins.tooltip, {
            backgroundColor: 'rgba(15, 41, 66, 0.95)',
            titleColor: '#F8FAFC',
            bodyColor: '#E2E8F0',
            footerColor: '#94A3B8',
            borderColor: 'rgba(255, 255, 255, 0.12)',
            borderWidth: 1,
            cornerRadius: 10,
            padding: 10,
            boxPadding: 5,
            usePointStyle: true,
            caretSize: 5,
            titleFont: { family: "'Plus Jakarta Sans', 'Inter', sans-serif", size: 12, weight: '700' },
            // Inter selalu sudah termuat; font mono yang belum termuat membuat lebar tooltip salah hitung (teks terpotong).
            bodyFont: { family: "'Inter', ui-sans-serif, system-ui, sans-serif", size: 11, weight: '500' },
            footerFont: { family: "'Inter', sans-serif", size: 11, weight: '500' },
        });
        applyChartThemeDefaults();
    }
    configureExecutiveCharts();

    function makeChartAreaGradient(topColor, bottomColor) {
        return ({ chart }) => {
            const { ctx, chartArea } = chart;
            if (!chartArea) return topColor;
            const grad = ctx.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
            grad.addColorStop(0, topColor);
            grad.addColorStop(1, bottomColor);
            return grad;
        };
    }

    function setChartEmpty(canvasOrId, isEmpty, message = IS_EN ? 'No data for this period yet.' : 'Belum ada data untuk periode ini.') {
        const canvas = typeof canvasOrId === 'string' ? document.getElementById(canvasOrId) : canvasOrId;
        const box = canvas?.parentElement;
        if (!box) return;
        box.classList.add('relative');
        canvas.classList.toggle('hidden', isEmpty);
        let note = box.querySelector('[data-chart-empty]');
        if (!isEmpty) {
            note?.remove();
            return;
        }
        destroyChart(canvas);
        if (!note) {
            note = document.createElement('p');
            note.dataset.chartEmpty = '';
            note.className = 'absolute inset-0 flex items-center justify-center px-4 text-center text-xs text-slate-400';
            box.appendChild(note);
        }
        note.textContent = message;
    }

    // Executive Dashboard: grafik (batang 3D / garis) via data-exec-chart + toggle Batang/Garis.
    let execChartMode = localStorage.getItem('exec_trend_chart_mode') === 'line' ? 'line' : 'bar';
    function renderExecutiveCharts() {
        document.querySelectorAll('[data-exec-chart-mode]').forEach((btn) => {
            btn.setAttribute('aria-pressed', String(btn.dataset.execChartMode === execChartMode));
        });
        document.querySelectorAll('canvas[data-exec-chart]').forEach((canvas) => {
            const spec = JSON.parse(canvas.dataset.execChart);
            const disc = spec.type === 'doughnut' || spec.type === 'pie';
            const donut = spec.type === 'doughnut';
            const empty = disc && !spec.values.some((v) => v > 0);
            if (empty) {
                Chart.getChart(canvas)?.destroy();
                return;
            }
            const chartType = !disc && spec.switchable && execChartMode === 'line' ? 'line' : spec.type;
            const isLine = chartType === 'line';
            const track = isDarkTheme() ? '#334155' : '#CBD5E1';
            const colors = spec.colors.map((c) => c || track);
            const compact = new Intl.NumberFormat(IS_EN ? 'en-GB' : 'id-ID', { notation: 'compact', maximumFractionDigits: 1 });
            const clickable = Boolean(spec.urls || spec.href || spec.report || spec.tab);
            Chart.getChart(canvas)?.destroy();
            makeChart(canvas, {
                type: chartType,
                data: {
                    labels: spec.labels,
                    datasets: [{
                        data: spec.values,
                        backgroundColor: disc ? colors : (isLine ? `${colors[0]}26` : colors[0]),
                        borderColor: isLine ? colors[0] : (disc ? (isDarkTheme() ? 'rgba(17, 21, 30, 0.7)' : 'rgba(255, 255, 255, 0.75)') : undefined),
                        borderWidth: disc ? 1.5 : (isLine ? 2.5 : 0),
                        fill: isLine,
                        tension: isLine ? 0.35 : 0,
                        cubicInterpolationMode: isLine ? 'monotone' : undefined,
                        pointRadius: isLine ? 3 : 0,
                        pointHoverRadius: isLine ? 5 : 0,
                        pointBackgroundColor: isLine ? (isDarkTheme() ? '#161F2E' : '#FFFFFF') : undefined,
                        hoverOffset: disc ? 8 : 0,
                        maxBarThickness: 22,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    ...(disc ? (donut ? { cutout: '62%' } : { layout: { padding: { top: 4, bottom: 8, left: 8, right: 8 } } }) : {
                        layout: { padding: { top: 8, right: 14 } },
                        scales: {
                            x: { grid: { display: false }, border: { display: false }, ticks: { font: { size: 12 }, maxTicksLimit: 5, maxRotation: 0 } },
                            y: { beginAtZero: true, grace: '10%', border: { display: false }, grid: { color: chartGridColor() }, ticks: { font: { size: 12 }, maxTicksLimit: 5, callback: (v) => compact.format(v) } },
                        },
                    }),
                    plugins: {
                        legend: { display: false },
                        tooltip: { enabled: true, callbacks: { label: (item) => ` ${spec.tips[item.dataIndex]}` } },
                    },
                    onHover: (e, els) => { e.native.target.style.cursor = clickable && (els.length || spec.urls || spec.href) ? 'pointer' : 'default'; },
                    onClick: (e, els) => {
                        // Grafik Kinerja Hotel: batang/titik → laporan tanggal itu, area kosong → laporan terbaru.
                        if (spec.urls) {
                            window.location.assign(els.length ? spec.urls[els[0].index] : spec.href);
                            return;
                        }
                        if (spec.href) {
                            window.location.assign(spec.href);
                            return;
                        }
                        if (!els.length) return;
                        if (spec.report) window.openReportDetail(spec.report);
                        else if (spec.tab) window.switchWorkspaceTab(spec.tab);
                    },
                },
            });
        });
    }
    document.querySelectorAll('[data-exec-chart-mode]').forEach((btn) => {
        btn.addEventListener('click', () => {
            execChartMode = btn.dataset.execChartMode === 'line' ? 'line' : 'bar';
            localStorage.setItem('exec_trend_chart_mode', execChartMode);
            renderExecutiveCharts();
        });
    });

    function upsertChart(canvas, config) {
        const existing = Chart.getChart(canvas);
        if (existing && existing.config.type === config.type && existing.data.datasets.length === config.data.datasets.length) {
            existing.data.labels = config.data.labels;
            config.data.datasets.forEach((ds, idx) => {
                Object.assign(existing.data.datasets[idx], ds);
            });
            existing.options = config.options;
            existing.update();
            return existing;
        }
        existing?.destroy();
        return makeChart(canvas, config);
    }

    function applyReportStatusPills() {
        document.querySelectorAll('.report-status-btn').forEach((b) => {
            const active = b.dataset.status === reportFilterState.status;
            b.className = 'report-status-btn px-3 py-1.5 rounded-xl text-xs font-semibold border transition cursor-pointer ' +
                (active ? 'bg-navy text-white border-navy' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100');
        });
    }

    window.setReportStatusFilter = function (status) {
        reportFilterState.status = reportFilterState.status === status ? 'all' : status;
        applyReportStatusPills();
        renderReportsTable();
        renderReportHistories();
    };

    function syncReportDepartmentSubmenus() {
        const activeDept = reportFilterState.dept || '';
        const depts = Array.isArray(boot.accessibleDepts) ? boot.accessibleDepts : [];
        const onReportsTab = !document.getElementById('tab-panel-reports')?.classList.contains('hidden');

        const sel = document.getElementById('report-dept-filter');
        if (sel && sel.value !== activeDept) {
            sel.value = activeDept;
        }
        const tplSel = document.getElementById('report-template-filter');
        if (tplSel) {
            Array.from(tplSel.options).forEach((opt) => {
                if (!opt.value) return;
                const optDept = opt.dataset.dept || '';
                const matchDept = !activeDept || !optDept || optDept === activeDept;
                opt.hidden = !matchDept;
            });
            const selectedOpt = tplSel.selectedOptions?.[0];
            if (selectedOpt && selectedOpt.hidden) {
                reportFilterState.template = '';
                tplSel.value = '';
            } else if (tplSel.value !== (reportFilterState.template || '')) {
                tplSel.value = reportFilterState.template || '';
            }
        }

        const deptObj = activeDept ? depts.find((d) => d.code === activeDept) : (depts.length === 1 ? depts[0] : null);
        const multiDept = depts.length > 1;

        const titleEl = document.getElementById('reports-active-dept-title');
        const subtitleEl = document.getElementById('reports-active-dept-subtitle');
        const deptIconImg = document.querySelector('#reports-active-dept-icon img');
        if (deptIconImg) {
            const deptIconMap = {
                FO: 'call-bell',
                FNB: 'fork-knife',
                HK: 'bed',
                ENG: 'wrench',
                FIN: 'coins',
                SLS: 'chart-line-up',
                HR: 'users-three',
            };
            const iconName = deptObj ? (deptIconMap[deptObj.code] || 'buildings') : 'files';
            deptIconImg.src = `/images/nav3d/${iconName}.webp`;
        }

        // Breadcrumb "Laporan Departemen › <departemen>" mengikuti departemen yang sedang dibuka.
        const crumbEl = document.getElementById('reports-crumb-dept');
        if (crumbEl) {
            crumbEl.textContent = deptObj ? (IS_EN ? (deptObj.name_en || deptObj.name) : deptObj.name) : '';
        }
        if (titleEl) {
            titleEl.textContent = deptObj
                ? (IS_EN ? (deptObj.name_en || deptObj.name) : deptObj.name)
                : (isReportsOverview()
                    ? (IS_EN ? 'Department Overview' : 'Ringkasan Departemen')
                    : (IS_EN ? 'All Departmental Reports' : 'Semua Laporan Departemen'));
        }
        if (subtitleEl) {
            subtitleEl.textContent = activeDept && deptObj
                ? ((IS_EN ? deptObj.description_en || deptObj.description : deptObj.description) || (IS_EN ? 'Focused report workspace & approval queue for this department.' : 'Ruang laporan, analitik, dan histori khusus departemen ini.'))
                : (multiDept
                    ? (isReportsOverview()
                        ? (IS_EN ? 'Pick a department to see its reports, charts, and history.' : 'Pilih departemen untuk melihat laporan, grafik, dan historinya.')
                        : (IS_EN ? 'Reports and history from every department.' : 'Daftar laporan dan histori seluruh departemen.'))
                    : (IS_EN ? 'Department report review and archive.' : 'Pemeriksaan dan arsip laporan departemen Anda.'));
        }
        const createBtn = document.getElementById('reports-dept-create-btn');
        const createLbl = document.getElementById('reports-dept-create-label');
        if (createBtn) {
            const matchingTpl = activeDept ? TEMPLATES_DATA.find((t) => t.department?.code === activeDept) : TEMPLATES_DATA[0];
            createBtn.classList.toggle('hidden', !matchingTpl);
            if (createLbl) {
                createLbl.textContent = activeDept && matchingTpl
                    ? `${IS_EN ? 'New ' : 'Buat Laporan '}${activeDept}`
                    : (IS_EN ? 'Create Report' : 'Buat Laporan');
            }
        }

        if (onReportsTab) {
            const url = new URL(window.location);
            if (activeDept) {
                url.searchParams.set('dept', activeDept);
            } else {
                url.searchParams.delete('dept');
            }
            window.history.replaceState({}, '', url);
        }
    }

    // Menu Laporan: pengguna lintas departemen selalu kembali ke ringkasan semua departemen.
    window.openDeptModule = function (tabKey) {
        closeMobileSidebar();
        window.switchWorkspaceTab(tabKey);
        window.scrollTo({ top: 0 });
    };

    window.selectReportDepartment = function (deptCode = '') {
        // "Semua Departemen" selalu kembali ke ringkasan yang bersih.
        if (!deptCode) clearReportFilters();
        reportFilterState.dept = deptCode || '';
        const panelHidden = document.getElementById('tab-panel-reports')?.classList.contains('hidden');
        if (panelHidden) {
            window.switchWorkspaceTab('reports');
        }
        closeMobileSidebar();
        renderReportsTable();
        renderReportHistories();
    };

    window.createReportForActiveDept = function () {
        const activeDept = reportFilterState.dept || '';
        const tpl = activeDept
            ? TEMPLATES_DATA.find((t) => t.department?.code === activeDept)
            : TEMPLATES_DATA[0];
        window.openReportEditor(null, tpl ? tpl.id : null);
    };

    function setReportDeptFilter(deptCode) {
        const sel = document.getElementById('report-dept-filter');
        if (!sel) return false;
        const hasOption = Array.from(sel.options).some((o) => o.value === deptCode);
        if (!hasOption) return false;
        reportFilterState.dept = reportFilterState.dept === deptCode ? '' : deptCode;
        reportFilterState.list = true;
        sel.value = reportFilterState.dept;
        return true;
    }

    function formatDurationHours(hours) {
        if (!Number.isFinite(hours) || hours < 0) return '-';
        if (hours < 1) return `${Math.max(1, Math.round(hours * 60))} ${IS_EN ? 'min' : 'mnt'}`;
        if (hours < 48) return `${hours.toFixed(1).replace('.', IS_EN ? '.' : ',')} ${IS_EN ? 'hrs' : 'jam'}`;
        return `${(hours / 24).toFixed(1).replace('.', IS_EN ? '.' : ',')} ${IS_EN ? 'days' : 'hari'}`;
    }

    function renderReportsInsights(filtered) {
        const body = document.getElementById('reports-insights-body');
        if (!body) return;

        // Base set ignores the status filter so the doughnut always shows the full composition.
        const base = REPORTS_DATA.filter((rpt) => reportMatchesFilters(rpt, true));
        const countBy = (list, key) => list.filter((r) => r.status === key).length;

        // --- Mini cards ---
        const reviewedCount = countBy(base, 'approved');
        const approvalPct = base.length > 0 ? Math.round((reviewedCount / base.length) * 100) : 0;
        const actionable = base.filter(needsMyAction);
        const toReview = actionable.filter((r) => canReviewReport(r) || canApproveReport(r)).length;
        const toFix = actionable.length - toReview;

        const reviewDurations = base
            .filter((r) => ['reviewed', 'approved'].includes(r.status) && r.submitted_at && r.reviewed_at)
            .map((r) => (new Date(r.reviewed_at) - new Date(r.submitted_at)) / 3600000)
            .filter((h) => Number.isFinite(h) && h >= 0);
        const avgHours = reviewDurations.length ? reviewDurations.reduce((a, b) => a + b, 0) / reviewDurations.length : NaN;

        const setText = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
        // Overview departemen: total sudah ada di tengah donut, jadi kartu pertama menunjukkan periode terakhir.
        const deptOverview = isDeptOverview();
        const latestPeriod = base.reduce((max, r) => {
            const d = formatWitaIsoDate(r.period_date);
            return d > max ? d : max;
        }, '');
        if (deptOverview) {
            const inLatest = base.filter((r) => formatWitaIsoDate(r.period_date) === latestPeriod).length;
            setText('ri-total-label', IS_EN ? 'Latest Period' : 'Periode Terakhir');
            setText('ri-total', latestPeriod ? formatWitaDateLabel(latestPeriod, IS_EN) : '-');
            setText('ri-total-sub', latestPeriod ? `${inLatest} ${IS_EN ? (inLatest === 1 ? 'report' : 'reports') : 'laporan'}` : '-');
        } else {
            setText('ri-total-label', IS_EN ? 'Reports in View' : 'Laporan Terfilter');
            setText('ri-total', filtered.length);
            setText('ri-total-sub', `${IS_EN ? 'of' : 'dari'} ${REPORTS_DATA.length} ${IS_EN ? 'accessible reports' : 'laporan yang dapat diakses'}`);
        }
        // "Periode Terakhir" bisa diklik (buka laporan periode itu) hanya di overview departemen.
        const latestTile = document.querySelector('[data-ri-jump="latest"]');
        if (latestTile) {
            const clickable = deptOverview && !!latestPeriod;
            latestTile.dataset.period = clickable ? latestPeriod : '';
            ['cursor-pointer', 'hover:border-teal', 'hover:shadow-sm', 'transition'].forEach((cls) => latestTile.classList.toggle(cls, clickable));
            if (clickable) {
                latestTile.setAttribute('role', 'button');
                latestTile.setAttribute('tabindex', '0');
                latestTile.title = IS_EN ? 'Show reports of this period' : 'Tampilkan laporan periode ini';
            } else {
                ['role', 'tabindex', 'title'].forEach((attr) => latestTile.removeAttribute(attr));
            }
        }
        setText('ri-approval', `${approvalPct}%`);
        const bar = document.getElementById('ri-approval-bar');
        if (bar) bar.style.width = `${approvalPct}%`;
        setText('ri-action', actionable.length);
        setText('ri-action-sub', `${toReview} ${IS_EN ? 'to review' : 'perlu direview'} • ${toFix} ${IS_EN ? 'to revise' : 'perlu diperbaiki'}`);
        setText('ri-avg-review', reviewDurations.length ? formatDurationHours(avgHours) : '-');
        setText('ri-avg-review-sub', reviewDurations.length
            ? `${reviewDurations.length} ${IS_EN ? `${(reviewDurations.length) === 1 ? 'reviewed report' : 'reviewed reports'}` : 'laporan disetujui'}`
            : (IS_EN ? 'no reviewed reports yet' : 'belum ada laporan disetujui'));

        // Skip heavy chart work while the charts section is collapsed.
        if (body.classList.contains('hidden')) {
            renderReportsActionQueue(actionable);
            return;
        }

        // --- Status doughnut ---
        const statusCanvas = document.getElementById('reports-chart-status');
        if (statusCanvas) {
            const counts = REPORT_STATUS_META.map((m) => countBy(base, m.key));
            const hasAny = counts.some((c) => c > 0);
            const activeStatus = reportFilterState.status;
            setText('reports-chart-status-center', activeStatus !== 'all' ? countBy(base, activeStatus) : base.length);

            upsertChart(statusCanvas, {
                type: 'doughnut',
                data: {
                    labels: REPORT_STATUS_META.map((m) => m.label),
                    datasets: [{
                        data: hasAny ? counts : [1],
                        backgroundColor: hasAny
                            ? REPORT_STATUS_META.map((m) => (activeStatus === 'all' || activeStatus === m.key) ? m.color : `${m.color}33`)
                            : chartEmptyTrackColor(),
                        borderWidth: 0,
                        borderRadius: hasAny ? 4 : 0,
                        spacing: hasAny ? 2 : 0,
                        hoverOffset: hasAny ? 5 : 0,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '76%',
                    rotation: -90,
                    plugins: { legend: { display: false }, tooltip: { enabled: hasAny } },
                    onHover: (evt, els) => { evt.native.target.style.cursor = (hasAny && els.length) ? 'pointer' : 'default'; },
                    onClick: (evt, els) => {
                        if (!hasAny || !els.length) return;
                        window.setReportStatusFilter(REPORT_STATUS_META[els[0].index].key);
                    },
                },
            });

            const legendEl = document.getElementById('reports-chart-status-legend');
            if (legendEl) {
                legendEl.innerHTML = REPORT_STATUS_META.map((m, i) => {
                    const pct = base.length ? Math.round((counts[i] / base.length) * 100) : 0;
                    const active = activeStatus === m.key;
                    // Status kosong tidak perlu baris; tetap tampil kalau sedang jadi filter aktif.
                    if (!counts[i] && !active) return '';
                    return `<button type="button" onclick="setReportStatusFilter('${m.key}')"
                        class="flex items-center justify-between gap-2 px-2 py-1 rounded-lg transition cursor-pointer ${active ? 'bg-slate-100 ring-1 ring-slate-300' : 'hover:bg-slate-50'}">
                        <span class="flex items-center gap-2 text-slate-600"><span class="w-2.5 h-2.5 rounded-full" style="background:${m.color}"></span>${escapeHtml(m.label)}</span>
                        <span class="font-mono-num font-semibold text-navy">${counts[i]} <span class="text-slate-400 font-normal">(${pct}%)</span></span>
                    </button>`;
                }).join('');
            }
        }

        // --- 14-day trend (stacked by status group) ---
        const trendCanvas = document.getElementById('reports-chart-trend');
        if (trendCanvas) {
            const todayIso = formatWitaIsoDate(new Date());
            const dates = base.map((r) => formatWitaIsoDate(r.period_date)).filter(Boolean).sort();
            const latest = dates.length ? dates[dates.length - 1] : todayIso;
            // Window ends today; but if every report is older than 14 days, anchor on the latest report date
            // (and on future-dated reports when they exist) so the chart is never empty while data exists.
            const windowStart = shiftIsoDate(todayIso, -13);
            let endIso = todayIso;
            if (latest > todayIso) endIso = latest;
            else if (dates.length && latest < windowStart) endIso = latest;
            let days = Array.from({ length: 14 }, (_, i) => shiftIsoDate(endIso, i - 13));
            // Overview departemen: laporan umumnya bulanan, jadi tren per bulan (6 bulan sampai periode terakhir).
            let keyOf = (r) => formatWitaIsoDate(r.period_date);
            let labelOf = (d) => new Intl.DateTimeFormat(IS_EN ? 'en-GB' : 'id-ID', { timeZone: 'Asia/Makassar', day: '2-digit', month: 'short' }).format(new Date(`${d}T12:00:00+08:00`));
            let fullLabelOf = (d) => formatWitaDateLabel(d, IS_EN);
            if (deptOverview) {
                const months = [(latestPeriod || todayIso).slice(0, 7)];
                while (months.length < 6) months.unshift(pomecPrevMonth(months[0]));
                days = months;
                keyOf = (r) => formatWitaIsoDate(r.period_date).slice(0, 7);
                labelOf = (m) => new Intl.DateTimeFormat(IS_EN ? 'en-GB' : 'id-ID', { timeZone: 'Asia/Makassar', month: 'short', year: '2-digit' }).format(new Date(`${m}-15T12:00:00+08:00`));
                fullLabelOf = (m) => new Intl.DateTimeFormat(IS_EN ? 'en-GB' : 'id-ID', { timeZone: 'Asia/Makassar', month: 'long', year: 'numeric' }).format(new Date(`${m}-15T12:00:00+08:00`));
            }
            setText('reports-chart-trend-title', deptOverview
                ? (IS_EN ? 'Reports per Period Month (6 months)' : 'Laporan per Bulan Periode (6 bulan)')
                : (IS_EN ? 'Report Trend by Period Date (14 days)' : 'Tren Laporan per Tanggal Periode (14 hari)'));
            const groups = [
                { label: IS_EN ? 'Final (GM)' : 'Final (GM)', color: '#059669', match: (s) => s === 'approved' },
                { label: IS_EN ? 'Awaiting GM' : 'Menunggu GM', color: '#0891B2', match: (s) => s === 'reviewed' },
                { label: IS_EN ? 'Awaiting HOD' : 'Menunggu HOD', color: '#D97706', match: (s) => ['submitted', 'in_review'].includes(s) },
                { label: IS_EN ? 'Returned' : 'Perlu Revisi', color: '#F04E30', match: (s) => s === 'returned' },
                { label: 'Draft', color: '#CBD5E1', match: (s) => s === 'draft' },
            ];
            const activeDate = reportFilterState.date;
            setText('reports-chart-trend-range', `${fullLabelOf(days[0])} – ${fullLabelOf(days[days.length - 1])}`);

            upsertChart(trendCanvas, {
                type: 'bar',
                data: {
                    labels: days.map(labelOf),
                    datasets: groups.map((g) => ({
                        label: g.label,
                        data: days.map((d) => base.filter((r) => keyOf(r) === d && g.match(r.status)).length),
                        backgroundColor: days.map((d) => (!activeDate || activeDate === d) ? g.color : `${g.color}40`),
                        borderRadius: { topLeft: 4, topRight: 4 },
                        stack: 'status',
                        barPercentage: 0.65,
                        categoryPercentage: 0.72,
                        maxBarThickness: 24,
                    })),
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { position: 'top', align: 'end', labels: { boxWidth: 8, boxHeight: 8, usePointStyle: true, pointStyle: 'circle', font: { size: 11, weight: '600' } } },
                        tooltip: {
                            callbacks: {
                                title: (items) => fullLabelOf(days[items[0].dataIndex]),
                                footer: (items) => `${IS_EN ? 'Total' : 'Total'}: ${items.reduce((a, it) => a + it.parsed.y, 0)} • ${IS_EN ? 'click to filter' : 'klik untuk filter'}`,
                            },
                        },
                    },
                    scales: {
                        x: { stacked: true, grid: { display: false }, border: { display: false }, ticks: { font: { size: 11 } } },
                        y: { stacked: true, beginAtZero: true, grid: { color: chartGridColor() }, border: { display: false }, ticks: { precision: 0, font: { size: 11 } } },
                    },
                    onHover: (evt, els) => { evt.native.target.style.cursor = els.length ? 'pointer' : 'default'; },
                    onClick: (evt, els) => {
                        if (!els.length) return;
                        const iso = days[els[0].index];
                        // Batang bulanan (overview departemen) membuka daftar lengkap departemen ini.
                        if (deptOverview) {
                            reportFilterState.list = true;
                            renderReportsTable();
                            renderReportHistories();
                            return;
                        }
                        reportFilterState.date = reportFilterState.date === iso ? '' : iso;
                        const dt = document.getElementById('report-date-filter');
                        if (dt) dt.value = reportFilterState.date;
                        renderReportsTable();
                        renderReportHistories();
                    },
                },
            });
        }

        // --- Department stacked horizontal bars ---
        const deptCanvas = document.getElementById('reports-chart-dept');
        const deptBox = deptCanvas?.parentElement.parentElement;
        deptBox?.classList.toggle('hidden', !!reportFilterState.dept);
        deptBox?.nextElementSibling?.classList.toggle('lg:col-span-3', !!reportFilterState.dept);
        if (deptCanvas) {
            const deptMap = new Map();
            base.forEach((r) => {
                const code = r.department?.code || '-';
                if (code === '-' || code === 'ANG') return;
                if (!deptMap.has(code)) deptMap.set(code, { code, name: IS_EN ? (r.department?.name_en || r.department?.name) : r.department?.name, items: [] });
                deptMap.get(code).items.push(r);
            });
            const depts = Array.from(deptMap.values()).sort((a, b) => b.items.length - a.items.length);
            const hasDept = depts.length > 0;

            // Grow the chart height with the number of departments so bars never get cramped.
            const wrap = deptCanvas.parentElement;
            if (wrap) wrap.style.height = `${Math.max(180, depts.length * 34 + 60)}px`;

            upsertChart(deptCanvas, {
                type: 'bar',
                data: {
                    labels: hasDept ? depts.map((d) => d.code) : [IS_EN ? 'No data' : 'Tidak ada data'],
                    datasets: REPORT_STATUS_META.map((m) => ({
                        label: m.label,
                        data: hasDept ? depts.map((d) => d.items.filter((r) => r.status === m.key).length) : [0],
                        backgroundColor: m.color,
                        borderRadius: 4,
                        stack: 'dept',
                        barThickness: 16,
                    })),
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'nearest', intersect: true },
                    plugins: {
                        legend: { position: 'top', align: 'end', labels: { boxWidth: 8, boxHeight: 8, usePointStyle: true, pointStyle: 'circle', font: { size: 11, weight: '600' } } },
                        tooltip: {
                            callbacks: {
                                title: (items) => {
                                    const d = depts[items[0].dataIndex];
                                    return d ? `${d.name || d.code} (${d.code})` : '';
                                },
                                footer: () => (IS_EN ? 'Click to filter department & status' : 'Klik untuk filter departemen & status'),
                            },
                        },
                    },
                    scales: {
                        x: { stacked: true, beginAtZero: true, grid: { color: chartGridColor() }, border: { display: false }, ticks: { precision: 0, font: { size: 11 } } },
                        y: { stacked: true, grid: { display: false }, border: { display: false }, ticks: { font: { size: 11, weight: '600' }, color: chartStrongLabelColor() } },
                    },
                    onHover: (evt, els) => { evt.native.target.style.cursor = (hasDept && els.length) ? 'pointer' : 'default'; },
                    onClick: (evt, els) => {
                        if (!hasDept || !els.length) return;
                        const d = depts[els[0].index];
                        const st = REPORT_STATUS_META[els[0].datasetIndex]?.key;
                        const deptChanged = setReportDeptFilter(d.code);
                        if (st) {
                            reportFilterState.status = (reportFilterState.status === st && !deptChanged) ? 'all' : st;
                            applyReportStatusPills();
                        }
                        renderReportsTable();
                        renderReportHistories();
                    },
                },
            });
        }

        renderReportsActionQueue(actionable);
    }

    function shiftIsoDate(iso, deltaDays) {
        const d = new Date(`${iso}T12:00:00+08:00`);
        d.setUTCDate(d.getUTCDate() + deltaDays);
        return formatWitaIsoDate(d);
    }

    function renderReportsActionQueue(actionable) {
        // Jumlahnya sudah ada di kartu "Perlu Tindakan Saya"; di sini cukup daftarnya.
        const list = document.getElementById('reports-action-list');
        if (!list) return;

        if (actionable.length === 0) {
            list.innerHTML = `<li class="py-8 text-center text-slate-400">${IS_EN ? 'All clear — nothing needs your action.' : 'Semua beres — tidak ada yang perlu ditindaklanjuti.'}</li>`;
            return;
        }

        const priority = { returned: 0, submitted: 1, in_review: 2 };
        const sorted = [...actionable].sort((a, b) =>
            (priority[a.status] ?? 9) - (priority[b.status] ?? 9) ||
            new Date(a.submitted_at || a.updated_at) - new Date(b.submitted_at || b.updated_at));

        list.innerHTML = sorted.slice(0, 12).map((r) => {
            const isFix = r.status === 'returned';
            const waitingFrom = r.submitted_at || r.updated_at;
            const waitHours = waitingFrom ? (Date.now() - new Date(waitingFrom)) / 3600000 : NaN;
            const btn = isFix
                ? `<button type="button" onclick="openReportEditor(${r.id})" class="px-2.5 py-1 rounded-lg text-2xs font-semibold bg-crimson text-white hover:bg-crimson-dark transition cursor-pointer">${IS_EN ? 'Revise' : 'Perbaiki'}</button>`
                : `<button type="button" onclick="openReportDetail(${r.id})" class="px-2.5 py-1 rounded-lg text-2xs font-semibold bg-navy text-white hover:bg-navy-light transition cursor-pointer">${T.review}</button>`;
            return `<li class="py-2.5 flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <div class="flex items-center gap-1.5">
                        <span class="font-mono-num font-bold text-navy">${escapeHtml(r.report_code)}</span>
                        ${reportFilterState.dept ? '' : `<span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-mono-num text-2xs font-semibold">${escapeHtml(r.department?.code || '')}</span>`}
                    </div>
                    <div class="text-slate-600 truncate">${escapeHtml(r.title)}</div>
                    <div class="text-2xs font-mono-num ${isFix ? 'text-crimson-dark' : (waitHours > 24 ? 'text-amber-700 font-semibold' : 'text-slate-400')}">
                        ${isFix ? (IS_EN ? 'Returned for revision' : 'Dikembalikan untuk revisi') : `${IS_EN ? 'Waiting' : 'Menunggu'} ${formatDurationHours(waitHours)}`}
                    </div>
                </div>
                ${btn}
            </li>`;
        }).join('');
    }

    (function initReportsInsightsToggle() {
        const toggle = document.getElementById('reports-insights-toggle');
        const body = document.getElementById('reports-insights-body');
        if (!toggle || !body) return;
        const KEY = 'sbwm_reports_insights_hidden';
        const defaultHidden = CURRENT_USER.role === 'staff';
        const apply = (hidden) => {
            body.classList.toggle('hidden', hidden);
            toggle.textContent = hidden ? (IS_EN ? 'Show Charts' : 'Tampilkan Grafik') : (IS_EN ? 'Hide Charts' : 'Sembunyikan Grafik');
        };
        try {
            const saved = localStorage.getItem(KEY);
            apply(saved === null ? defaultHidden : saved === '1');
        } catch {
            apply(defaultHidden);
        }
        toggle.addEventListener('click', () => {
            const hidden = !body.classList.contains('hidden');
            apply(hidden);
            try { localStorage.setItem(KEY, hidden ? '1' : '0'); } catch {}
            if (!hidden) renderReportsTable();
        });
    })();

    document.getElementById('report-template-filter')?.addEventListener('change', (e) => {
        reportFilterState.template = e.target.value;
        reportFilterState.list = true;
        renderReportsTable();
        renderReportHistories();
    });

    document.getElementById('report-search')?.addEventListener('input', (e) => {
        reportFilterState.search = e.target.value;
        renderReportsTable();
        renderReportHistories();
    });

    document.getElementById('report-dept-filter')?.addEventListener('change', (e) => {
        reportFilterState.dept = e.target.value;
        reportFilterState.list = true;
        renderReportsTable();
        renderReportHistories();
    });

    document.getElementById('report-period-filter')?.addEventListener('change', (e) => {
        reportFilterState.period = e.target.value;
        renderReportsTable();
        renderReportHistories();
    });

    document.getElementById('report-date-filter')?.addEventListener('change', (e) => {
        reportFilterState.date = e.target.value;
        renderReportsTable();
        renderReportHistories();
    });

    document.getElementById('history-action-filter')?.addEventListener('change', (e) => {
        historyActionFilter = e.target.value;
        renderReportHistories();
    });

    document.querySelectorAll('.report-status-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            reportFilterState.status = btn.dataset.status;
            applyReportStatusPills();
            renderReportsTable();
            renderReportHistories();
        });
    });

    window.resetReportFilters = function () {
        clearReportFilters();
        // Reset di daftar lengkap tetap di daftar, bukan melompat ke ringkasan.
        reportFilterState.list = true;
        renderReportsTable();
        renderReportHistories();
    };

    function clearReportFilters() {
        reportFilterState = { search: '', dept: '', template: '', period: '', date: '', status: 'all', list: false };
        historyActionFilter = '';
        const s = document.getElementById('report-search');
        const d = document.getElementById('report-dept-filter');
        const tpl = document.getElementById('report-template-filter');
        const p = document.getElementById('report-period-filter');
        const dt = document.getElementById('report-date-filter');
        const ha = document.getElementById('history-action-filter');
        if (s) s.value = '';
        if (d) d.value = '';
        if (tpl) tpl.value = '';
        if (p) p.value = '';
        if (dt) dt.value = '';
        if (ha) ha.value = '';
        applyReportStatusPills();
    }

    // -------------------------------------------------------------------------
    // 4. Dynamic Per-Department Table Editor
    // -------------------------------------------------------------------------
    function getSelectedEditorTemplate() {
        const tplId = Number(document.getElementById('editor-template-select')?.value);
        return TEMPLATES_DATA.find((t) => t.id === tplId) || TEMPLATES_DATA[0];
    }

    function renderEditorFooter(cols) {
        const footEl = document.getElementById('editor-table-foot');
        if (!footEl) return;
        const hasSum = cols.some((c) => c.sum);
        if (!hasSum || editorRows.length === 0) {
            footEl.innerHTML = '';
            return;
        }
        footEl.innerHTML = `<tr>
            <td class="py-3 px-3 text-2xs uppercase text-slate-500">${T.total}</td>
            ${cols.map((c) => {
                if (!c.sum) return '<td class="py-3 px-3"></td>';
                const total = editorRows.reduce((acc, r) => acc + (parseFloat(r[c.key]) || 0), 0);
                const formatted = c.type === 'currency'
                    ? 'Rp ' + total.toLocaleString('id-ID')
                    : total.toLocaleString('id-ID');
                return `<td class="py-3 px-3 text-right font-mono-num text-navy whitespace-nowrap">${formatted}</td>`;
            }).join('')}
            <td></td>
        </tr>`;
    }

    function renderDynamicEditorTable() {
        const tpl = getSelectedEditorTemplate();
        const emptyNotice = document.getElementById('editor-empty-template');
        const submitBtns = document.querySelectorAll('#report-editor-form button[type="submit"], #report-editor-form [data-editor-submit]');
        if (!tpl) {
            emptyNotice?.classList.remove('hidden');
            submitBtns.forEach((btn) => { btn.disabled = true; });
            const head = document.getElementById('editor-table-head');
            const body = document.getElementById('editor-table-body');
            const foot = document.getElementById('editor-table-foot');
            if (head) head.innerHTML = '';
            if (body) body.innerHTML = '';
            if (foot) foot.innerHTML = '';
            return;
        }
        emptyNotice?.classList.add('hidden');
        submitBtns.forEach((btn) => { btn.disabled = false; });

        document.getElementById('editor-template-subtitle').textContent =
            `${tpl.department?.name || ''} — ${IS_EN ? (tpl.description_en || tpl.description) : tpl.description}`;

        const cols = tpl.columns_schema || [];
        const rowBadge = document.getElementById('editor-row-count');
        if (rowBadge) rowBadge.textContent = `${editorRows.length} ${T.rows}`;

        document.getElementById('editor-table-head').innerHTML = `<tr>
            <th class="py-3 px-3 w-10">#</th>
            ${cols.map((c) => {
                const isNum = ['number', 'currency'].includes(c.type);
                const reqMark = c.required ? ' <span class="text-crimson">*</span>' : '';
                return `<th class="py-3 px-3 whitespace-nowrap ${isNum ? 'text-right min-w-[125px]' : 'min-w-[145px]'}">${escapeHtml(IS_EN ? (c.label_en || c.label) : c.label)}${reqMark}</th>`;
            }).join('')}
            <th class="py-3 px-3 w-20 text-center"></th>
        </tr>`;

        document.getElementById('editor-table-body').innerHTML = editorRows.map((row, rIdx) => `<tr>
            <td class="py-2.5 px-3 font-mono-num text-slate-400">${rIdx + 1}</td>
            ${cols.map((c) => {
                const val = row[c.key] ?? '';
                if (c.type === 'select') {
                    return `<td class="py-2.5 px-2.5 min-w-[145px]">
                        <select onchange="updateEditorCell(${rIdx}, '${c.key}', this.value)" class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-xs">
                            ${(c.options || []).map((opt) => `<option value="${escapeHtml(opt)}" ${val === opt ? 'selected' : ''}>${escapeHtml(opt)}</option>`).join('')}
                        </select>
                    </td>`;
                }
                const isNum = ['number', 'currency'].includes(c.type);
                return `<td class="py-2.5 px-2.5 ${isNum ? 'min-w-[125px]' : 'min-w-[145px]'}">
                    <input type="${isNum ? 'number' : 'text'}" step="any" ${isNum ? 'min="0"' : ''} value="${escapeHtml(val)}"
                        data-editor-row="${rIdx}" data-editor-key="${escapeHtml(c.key)}"
                        oninput="updateEditorCell(${rIdx}, '${c.key}', this.value, ${isNum})"
                        class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 text-xs focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal ${isNum ? 'text-right font-mono-num' : ''}">
                </td>`;
            }).join('')}
            <td class="py-2.5 px-2 text-center whitespace-nowrap">
                <button type="button" onclick="duplicateEditorRow(${rIdx})" class="text-slate-400 hover:text-teal px-1.5 py-1 cursor-pointer" title="${IS_EN ? 'Duplicate row' : 'Duplikasi baris'}">
                    <svg class="w-4 h-4 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                </button>
                <button type="button" onclick="removeEditorRow(${rIdx})" class="text-crimson hover:text-crimson-dark font-bold px-1.5 py-1 cursor-pointer" title="${T.del}">
                    <svg class="w-4 h-4 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </td>
        </tr>`).join('');

        renderEditorFooter(cols);
    }

    window.duplicateEditorRow = function (idx) {
        if (!editorRows[idx]) return;
        editorRows.splice(idx + 1, 0, JSON.parse(JSON.stringify(editorRows[idx])));
        renderDynamicEditorTable();
    };

    window.autoFillEditorTitle = function (force = false) {
        if (!force && editorTitleTouched) return;
        const tpl = getSelectedEditorTemplate();
        const titleEl = document.getElementById('editor-title');
        const dateEl = document.getElementById('editor-period-date');
        if (!tpl || !titleEl) return;
        const tplName = IS_EN ? (tpl.name_en || tpl.name) : tpl.name;
        const dateStr = dateEl?.value ? formatWitaDateLabel(dateEl.value, IS_EN) : '';
        titleEl.value = dateStr ? `${tplName} — ${dateStr}` : tplName;
        if (force) editorTitleTouched = false;
    };

    window.clearEditorAttachment = function (evt) {
        if (evt) { evt.preventDefault(); evt.stopPropagation(); }
        const fileEl = document.getElementById('editor-attachment');
        const lblEl = document.getElementById('editor-attachment-label');
        const clrEl = document.getElementById('editor-attachment-clear');
        if (fileEl) fileEl.value = '';
        if (lblEl) lblEl.textContent = IS_EN ? 'Click to choose PDF, Excel, CSV, or Image' : 'Klik untuk pilih PDF, Excel, CSV, atau Gambar';
        clrEl?.classList.add('hidden');
    };

    document.getElementById('editor-title')?.addEventListener('input', () => {
        editorTitleTouched = true;
    });
    document.getElementById('editor-period-date')?.addEventListener('change', () => {
        if (!document.getElementById('editor-report-id')?.value) window.autoFillEditorTitle(false);
    });
    document.getElementById('editor-attachment')?.addEventListener('change', (e) => {
        const file = e.target.files?.[0];
        const lblEl = document.getElementById('editor-attachment-label');
        const clrEl = document.getElementById('editor-attachment-clear');
        if (!file) return window.clearEditorAttachment();
        const kb = (file.size / 1024).toFixed(0);
        if (lblEl) lblEl.textContent = `${file.name} (${kb} KB)`;
        clrEl?.classList.remove('hidden');
    });

    window.updateEditorCell = function (rowIdx, key, value, isNum = false) {
        if (!editorRows[rowIdx]) return;
        editorRows[rowIdx][key] = isNum ? (value === '' ? 0 : Number(value)) : value;
        if (isNum) {
            const tpl = getSelectedEditorTemplate();
            renderEditorFooter(tpl?.columns_schema || []);
        }
    };

    window.addEditorRow = function () {
        const tpl = getSelectedEditorTemplate();
        const emptyRow = {};
        (tpl?.columns_schema || []).forEach((c) => {
            emptyRow[c.key] = c.type === 'select' ? (c.options?.[0] || '') : (['number', 'currency'].includes(c.type) ? 0 : '');
        });
        editorRows.push(emptyRow);
        renderDynamicEditorTable();
    };

    window.removeEditorRow = function (idx) {
        if (editorRows.length <= 1) {
            window.showToast(T.minOneRow, 'error');
            return;
        }
        editorRows.splice(idx, 1);
        renderDynamicEditorTable();
    };

    window.loadTemplateDefaultRows = function () {
        const tpl = getSelectedEditorTemplate();
        editorRows = JSON.parse(JSON.stringify(tpl?.default_rows || []));
        if (editorRows.length === 0) window.addEditorRow();
        else renderDynamicEditorTable();
    };

    document.getElementById('editor-template-select')?.addEventListener('change', () => {
        window.loadTemplateDefaultRows();
        if (!document.getElementById('editor-report-id')?.value) window.autoFillEditorTitle(false);
    });

    window.openReportEditor = function (reportId = null, templateId = null) {
        // Laporan POMEC diperbaiki dari detailnya (unggah ulang), bukan lewat form.
        if (reportId && REPORTS_DATA.find((r) => r.id === reportId)?.pomec_import_id) return window.openReportDetail(reportId);
        if (!boot.manualReports) return;
        showInlineError('editor-form-error', '');
        const select = document.getElementById('editor-template-select');
        document.getElementById('editor-report-id').value = reportId || '';
        window.clearEditorAttachment();
        const existingAtt = document.getElementById('editor-existing-attachment');
        const revBanner = document.getElementById('editor-revision-banner');
        const revText = document.getElementById('editor-revision-note-text');

        if (reportId) {
            const rpt = REPORTS_DATA.find((r) => r.id === reportId);
            if (!rpt) return;
            editorTitleTouched = true;
            document.getElementById('editor-modal-title').textContent = `${T.editReport} — ${rpt.report_code}`;
            select.value = rpt.report_template_id;
            select.disabled = true;
            document.getElementById('editor-title').value = rpt.title;
            document.getElementById('editor-period-type').value = rpt.period_type;
            document.getElementById('editor-period-date').value = formatWitaIsoDate(rpt.period_date);
            document.getElementById('editor-summary-notes').value = rpt.summary_notes || '';
            if (revBanner && revText) {
                const showRev = rpt.status === 'returned' && rpt.review_note;
                revText.textContent = showRev ? rpt.review_note : '';
                revBanner.classList.toggle('hidden', !showRev);
            }
            if (existingAtt) {
                existingAtt.textContent = rpt.attachment_name ? `${T.downloadAttachment}: ${rpt.attachment_name}` : '';
                existingAtt.classList.toggle('hidden', !rpt.attachment_name);
            }
            editorRows = JSON.parse(JSON.stringify(rpt.rows_data || []));
            renderDynamicEditorTable();
        } else {
            editorTitleTouched = false;
            document.getElementById('editor-modal-title').textContent = T.createReport;
            select.disabled = false;
            if (templateId) select.value = templateId;
            document.getElementById('editor-period-type').value = 'daily';
            document.getElementById('editor-period-date').value = formatWitaIsoDate(new Date());
            document.getElementById('editor-summary-notes').value = '';
            revBanner?.classList.add('hidden');
            if (existingAtt) existingAtt.classList.add('hidden');
            window.loadTemplateDefaultRows();
            window.autoFillEditorTitle(false);
        }

        window.openModal('modal-report-editor');
    };

    window.submitReportForm = async function (intent) {
        showInlineError('editor-form-error', '');
        const reportId = document.getElementById('editor-report-id').value;
        const title = document.getElementById('editor-title').value.trim();
        if (!title) {
            showInlineError('editor-form-error', T.titleRequired);
            document.getElementById('editor-title')?.focus();
            return;
        }
        if (editorRows.length === 0) {
            showInlineError('editor-form-error', T.minOneRow);
            return;
        }

        const tpl = getSelectedEditorTemplate();
        const cols = tpl?.columns_schema || [];
        for (let r = 0; r < editorRows.length; r++) {
            for (const c of cols) {
                if (!c.required) continue;
                const val = editorRows[r][c.key];
                if (val === null || val === undefined || String(val).trim() === '') {
                    const colName = IS_EN ? (c.label_en || c.label) : c.label;
                    showInlineError('editor-form-error', IS_EN
                        ? `Row ${r + 1}: "${colName}" is required.`
                        : `Baris ${r + 1}: kolom "${colName}" wajib diisi.`);
                    document.querySelector(`[data-editor-row="${r}"][data-editor-key="${c.key}"]`)?.focus();
                    return;
                }
            }
        }

        const draftBtn = document.getElementById('editor-save-draft-btn');
        const submitBtn = document.getElementById('editor-submit-btn');
        if (draftBtn) draftBtn.disabled = true;
        if (submitBtn) submitBtn.disabled = true;

        const fd = new FormData();
        fd.append('report_template_id', document.getElementById('editor-template-select').value);
        fd.append('title', title);
        fd.append('period_type', document.getElementById('editor-period-type').value);
        fd.append('period_date', document.getElementById('editor-period-date').value);
        fd.append('summary_notes', document.getElementById('editor-summary-notes').value);
        fd.append('rows_data', JSON.stringify(editorRows));
        fd.append('intent', intent);

        const fileInput = document.getElementById('editor-attachment');
        if (fileInput.files[0]) fd.append('attachment', fileInput.files[0]);

        const url = reportId ? `/reports/${reportId}` : '/reports';
        try {
            const res = await fetch(url, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
                body: fd,
            });
            const data = await res.json();
            if (!res.ok) {
                showInlineError('editor-form-error', extractErrorMessage(data, T.saveFailed));
                return;
            }
            window.showToast(data.message, 'success');
            if (data.report) upsertReportInState(data.report);
            window.closeModal('modal-report-editor');
        } catch {
            showInlineError('editor-form-error', T.networkError);
        } finally {
            if (draftBtn) draftBtn.disabled = false;
            if (submitBtn) submitBtn.disabled = false;
        }
    };

    // -------------------------------------------------------------------------
    // 5. Report Detail, HOD Review & Draft Deletion
    // -------------------------------------------------------------------------
    // Format satu nilai sel laporan sesuai tipe kolomnya (dipakai tabel dan detail harian).
    function formatReportCell(col, raw) {
        const val = raw ?? '';
        if (val === '') return '';
        if (col.type === 'date') return formatWitaDateLabel(val, IS_EN);
        if (col.type === 'currency' && !isNaN(val)) return 'Rp ' + Math.round(Number(val)).toLocaleString('id-ID');
        if (col.type === 'number' && !isNaN(val)) return Number(val).toLocaleString('id-ID');
        return String(val);
    }
    const isNumericCol = (c) => ['number', 'currency'].includes(c.type);
    const shouldSumReportCol = (c) => c.sum === true || (c.sum !== false && ['subtotal', 'total_kg', 'covers', 'buffet', 'preparation', 'plate_waste', 'breakfast_cafe'].includes(c.key));
    const reportColLabel = (c) => escapeHtml(IS_EN ? (c.label_en || c.label) : c.label);
    function sumReportRows(rows, col) {
        return rows.reduce((acc, r) => {
            const v = Number(r[col.key]);
            return Number.isFinite(v) ? acc + v : acc;
        }, 0);
    }
    function reportTableHtml(rows, cols, { totalLabel = T.total, groupKey = null } = {}) {
        const hasFooter = rows.length > 1 && cols.some(shouldSumReportCol);
        const footHtml = hasFooter ? `
            <tfoot class="bg-slate-50/90 border-t-2 border-slate-200 font-bold text-navy dark:bg-white/5 dark:border-white/10">
                <tr>
                    <td class="py-3 px-4"></td>
                    ${cols.map((c, idx) => {
                        if (idx === 0 && !shouldSumReportCol(c)) {
                            return `<td class="py-3 px-4 text-xs uppercase tracking-wider text-slate-600">${escapeHtml(totalLabel)}</td>`;
                        }
                        if (!shouldSumReportCol(c)) return '<td class="py-3 px-4"></td>';
                        return `<td class="py-3 px-4 text-right font-mono-num whitespace-nowrap">${escapeHtml(formatReportCell(c, sumReportRows(rows, c)))}</td>`;
                    }).join('')}
                </tr>
            </tfoot>` : '';

        return `
            <div class="overflow-x-auto border border-slate-200 rounded-2xl">
                <table class="w-full ${cols.length > 4 ? 'min-w-[640px]' : ''} text-left border-collapse text-xs">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 uppercase">
                        <tr>
                            <th class="py-3 px-4 w-10">#</th>
                            ${cols.map((c) => `<th class="py-3 px-4 ${isNumericCol(c) ? 'text-right' : ''}">${reportColLabel(c)}</th>`).join('')}
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        ${rows.map((r, idx) => `
                            <tr class="hover:bg-slate-50/60">
                                <td class="py-3 px-4 font-mono-num text-slate-400">${idx + 1}</td>
                                ${cols.map((c) => {
                                    const formatted = escapeHtml(formatReportCell(c, r[c.key]));
                                    const isTank = groupKey && c.key === groupKey && /tangki/i.test(String(r[c.key] || ''));
                                    const cellHtml = (groupKey && c.key === groupKey)
                                        ? `<span class="inline-flex items-center gap-2 font-semibold text-navy"><span class="w-2 h-2 rounded-full shrink-0 ${isTank ? 'bg-amber-500' : 'bg-teal'}" aria-hidden="true"></span>${formatted}</span>`
                                        : formatted;
                                    return `<td class="py-3 px-4 ${isNumericCol(c) ? 'text-right font-mono-num font-medium whitespace-nowrap' : ''}">${cellHtml}</td>`;
                                }).join('')}
                            </tr>
                        `).join('')}
                    </tbody>
                    ${footHtml}
                </table>
            </div>`;
    }

    // Laporan berisi banyak tanggal (POMEC, Wastage, Receiving): ringkasan per meter/sumber + filter tab + toggle per tanggal vs tabel penuh.
    // focusDate (YYYY-MM-DD) dari klik grafik/filter tanggal; default hari terakhir. Persetujuan tetap untuk seluruh laporan.
    // Detail laporan modul butuh data modulnya (dan tombol aksinya bekerja di sana): buka di halaman itu.
    const moduleTabOfReport = (rpt) => (rpt.pomec_import_id && 'pomec') || (rpt.wastage_report_id && 'wastage')
        || (rpt.receiving_batch_id && 'receiving') || (rpt.lost_breakage_report_id && 'lost_breakage') || null;

    window.openReportDetail = function (reportId, focusDate = null) {
        const rpt = REPORTS_DATA.find((r) => r.id === reportId);
        if (!rpt) return;
        const moduleTab = moduleTabOfReport(rpt);
        if (moduleTab && moduleTab !== boot.activeTab && moduleTab in (boot.tabLabels || {})) return goToTab(moduleTab, { report: reportId, focusDate });

        document.getElementById('detail-code-badge').textContent = `${rpt.report_code} • ${rpt.template?.code || ''}`;
        document.getElementById('detail-title').textContent = rpt.title;

        const cols = rpt.template?.columns_schema || [];
        const allRows = rpt.rows_data || [];
        const dateCol = cols.find((c) => c.type === 'date');
        const dateOf = (r) => String(r[dateCol.key] || '').slice(0, 10);
        const allDates = dateCol ? [...new Set(allRows.map(dateOf).filter(Boolean))].sort().reverse() : [];
        const daily = allDates.length > 0;
        const deptName = IS_EN ? (rpt.department?.name_en || rpt.department?.name) : rpt.department?.name;

        // Deteksi kolom sumber/entitas berulang per tanggal (mis. PDAM Gedung / PDAM Laundry / Air Tangki pada POMEC Air, PLN pada Listrik, Supplier pada Receiving).
        const groupCol = daily ? cols.find((c) => ['meter_name', 'supplier', 'channel', 'outlet'].includes(c.key)) : null;
        const groupValues = groupCol
            ? [...new Set(allRows.map((r) => String(r[groupCol.key] || '').trim()).filter(Boolean))]
            : [];
        const hasMultiGroups = groupValues.length > 1;
        const primaryMetricCols = cols.filter(shouldSumReportCol).slice(-2);

        const rowsForGroup = (grp) => (!grp || !groupCol)
            ? allRows
            : allRows.filter((r) => String(r[groupCol.key] || '').trim() === grp);

        const activeDatesForGroup = (grp) => {
            const subset = rowsForGroup(grp).filter((r) => {
                if (!grp) return true;
                // Untuk meter khusus seperti Air Tangki, sorot hanya tanggal yang benar-benar ada nilai > 0 (jika semua barisnya bernilai numerik).
                const numCols = cols.filter(shouldSumReportCol);
                if (!numCols.length) return true;
                return numCols.some((c) => Number(r[c.key] || 0) > 0);
            });
            const list = [...new Set((subset.length ? subset : rowsForGroup(grp)).map(dateOf).filter(Boolean))].sort().reverse();
            return list.length ? list : allDates;
        };

        const dayCols = cols.filter((c) => c !== dateCol);
        const dayHtml = (date, grp) => {
            const subsetCols = grp && groupCol ? dayCols.filter((c) => c !== groupCol) : dayCols;
            const rows = rowsForGroup(grp).filter((r) => dateOf(r) === date);
            if (!rows.length) {
                return `<div class="p-6 rounded-2xl border border-dashed border-slate-200 text-center text-xs text-slate-400">${IS_EN ? 'No entries recorded for this selection on this date.' : 'Tidak ada pencatatan untuk sumber terpilih pada tanggal ini.'}</div>`;
            }
            if (rows.length !== 1) {
                return reportTableHtml(rows, subsetCols, {
                    totalLabel: IS_EN ? 'Daily Total' : 'Total Hari Ini',
                    groupKey: grp ? null : groupCol?.key,
                });
            }
            return `<dl>
                ${subsetCols.map((c) => `
                    <div class="flex items-baseline justify-between gap-4 py-2.5 border-b border-slate-100">
                        <dt class="text-xs text-slate-500">${reportColLabel(c)}</dt>
                        <dd class="text-sm font-semibold text-navy text-right ${isNumericCol(c) ? 'font-mono-num' : ''}">${escapeHtml(formatReportCell(c, rows[0][c.key]) || '-')}</dd>
                    </div>`).join('')}
            </dl>`;
        };

        const fullPeriodHtml = (grp) => {
            const subsetCols = grp && groupCol ? cols.filter((c) => c !== groupCol) : cols;
            const rows = [...rowsForGroup(grp)].sort((a, b) => dateOf(a).localeCompare(dateOf(b)));
            return reportTableHtml(rows, subsetCols, {
                totalLabel: IS_EN ? 'Period Total' : 'Total Periode',
                groupKey: grp ? null : groupCol?.key,
            });
        };

        // Rekapitulasi 1 bulan per meter/sumber sekaligus tombol filter interaktif agar tidak tercampur.
        const groupRecapHtml = (currentGrp) => {
            if (!hasMultiGroups) return '';
            if (groupValues.length > 6) {
                return `<div class="flex flex-wrap items-center gap-2 p-3 rounded-xl bg-slate-50 border border-slate-200/80 text-xs">
                    <label for="detail-group-select" class="font-semibold text-slate-600">${reportColLabel(groupCol)}:</label>
                    <select id="detail-group-select" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white font-semibold text-navy text-xs">
                        <option value="">${IS_EN ? `All (${groupValues.length})` : `Semua (${groupValues.length})`}</option>
                        ${groupValues.map((v) => `<option value="${escapeHtml(v)}" ${v === currentGrp ? 'selected' : ''}>${escapeHtml(v)}</option>`).join('')}
                    </select>
                </div>`;
            }

            const items = ['', ...groupValues];
            const gridColsCls = { 2: 'sm:grid-cols-2', 3: 'sm:grid-cols-3', 4: 'sm:grid-cols-4' }[Math.min(4, items.length)] || 'sm:grid-cols-4';
            return `<div class="space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-2xs font-bold uppercase tracking-wider text-slate-500">${IS_EN ? `Breakdown & Filter by ${groupCol.label_en || groupCol.label}` : `Rekap Periode & Filter per ${groupCol.label}`}</span>
                    <span class="text-2xs text-slate-400">${IS_EN ? 'Click a source to isolate its figures & active dates' : 'Klik salah satu sumber untuk memisahkan angka & tanggal aktifnya'}</span>
                </div>
                <div class="grid grid-cols-2 ${gridColsCls} gap-2.5">
                    ${items.map((grp) => {
                        const active = grp === currentGrp;
                        const subset = rowsForGroup(grp);
                        const daysActive = activeDatesForGroup(grp).length;
                        const isTank = /tangki/i.test(grp);
                        const title = grp ? escapeHtml(grp) : (IS_EN ? `Combined (${groupValues.length})` : `Gabungan (${groupValues.length} Sumber)`);
                        const metrics = primaryMetricCols.map((mc) => `<div class="font-mono-num ${mc.type === 'currency' ? 'text-2xs text-slate-500' : 'text-sm font-extrabold text-navy'}">${escapeHtml(formatReportCell(mc, sumReportRows(subset, mc)))}</div>`).join('');
                        return `<button type="button" data-detail-group="${escapeHtml(grp)}" aria-pressed="${active}"
                            class="text-left p-3 rounded-xl border transition cursor-pointer ${active ? 'bg-navy/5 border-navy ring-1 ring-navy/30 shadow-2xs' : 'bg-white border-slate-200/80 hover:border-teal/60 hover:bg-slate-50/60'}">
                            <div class="flex items-center justify-between gap-1.5">
                                <span class="inline-flex items-center gap-1.5 text-xs font-bold text-navy truncate">
                                    <span class="w-2 h-2 rounded-full shrink-0 ${!grp ? 'bg-navy' : (isTank ? 'bg-amber-500' : 'bg-teal')}" aria-hidden="true"></span>
                                    <span class="truncate">${title}</span>
                                </span>
                                <span class="text-2xs font-mono-num px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 shrink-0">${daysActive} ${IS_EN ? 'd' : 'hr'}</span>
                            </div>
                            <div class="mt-1.5 space-y-0.5">${metrics}</div>
                        </button>`;
                    }).join('')}
                </div>
            </div>`;
        };

        // Pemilih tanggal: kalender bulan kecil. Hanya hari yang punya data (sesuai filter meter) bisa diklik.
        const weekdays = IS_EN ? ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'] : ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
        const calendarHtml = (current, validDates) => [...new Set(allDates.map((d) => d.slice(0, 7)))].sort().map((month) => {
            const [y, m] = month.split('-').map(Number);
            const offset = (new Date(y, m - 1, 1).getDay() + 6) % 7;
            const days = new Date(y, m, 0).getDate();
            const cells = Array.from({ length: offset }, () => '<span></span>').concat(Array.from({ length: days }, (_, i) => {
                const iso = `${month}-${String(i + 1).padStart(2, '0')}`;
                if (!validDates.includes(iso)) return `<span class="h-7 flex items-center justify-center text-2xs text-slate-300 dark:text-slate-600">${i + 1}</span>`;
                const on = iso === current;
                return `<button type="button" data-day="${iso}" aria-pressed="${on}" aria-label="${escapeHtml(formatWitaDateLabel(iso, IS_EN))}"
                    class="h-7 rounded-md text-2xs font-mono-num font-semibold cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-teal/40 ${on ? 'bg-navy text-white' : 'text-navy hover:bg-slate-100 dark:hover:bg-white/10'}">${i + 1}</button>`;
            }));
            return `<div class="space-y-1.5">
                <div class="text-xs font-semibold text-navy">${escapeHtml(pomecMonthName(month))}</div>
                <div class="grid grid-cols-7 gap-0.5 text-center">
                    ${weekdays.map((w) => `<span class="text-2xs font-medium text-slate-400">${w}</span>`).join('')}
                    ${cells.join('')}
                </div>
            </div>`;
        }).join('');
        const stepBtn = (dir, label, path) => `<button type="button" data-day-step="${dir}" aria-label="${label}"
            class="w-8 h-8 inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white text-navy hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed transition cursor-pointer dark:bg-transparent dark:border-white/10">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="${path}"/></svg></button>`;

        const tableHtml = daily ? `
            <section id="detail-day-section" class="space-y-4" aria-labelledby="detail-day-title">
                <div id="detail-group-recap"></div>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h4 id="detail-day-title" class="text-sm font-semibold text-navy">${IS_EN ? 'Daily detail' : 'Detail harian'}</h4>
                        <p id="detail-day-subtitle" class="text-2xs text-slate-500"></p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <div role="group" aria-label="${IS_EN ? 'Detail view mode' : 'Mode tampilan detail'}" class="inline-flex gap-1 p-1 rounded-xl bg-slate-100">
                            <button type="button" data-detail-mode="day" aria-pressed="true" class="px-3 py-1 rounded-lg text-xs font-semibold transition cursor-pointer bg-white text-navy shadow-2xs">
                                ${IS_EN ? 'By Date' : 'Per Tanggal'}
                            </button>
                            <button type="button" data-detail-mode="all" aria-pressed="false" class="px-3 py-1 rounded-lg text-xs font-semibold transition cursor-pointer text-slate-500 hover:text-navy">
                                ${IS_EN ? 'Full Table' : 'Tabel Lengkap'}
                            </button>
                        </div>
                        <div id="detail-day-stepper" class="flex items-center gap-2">
                            ${stepBtn('older', IS_EN ? 'Previous recorded day' : 'Hari tercatat sebelumnya', 'M15 19l-7-7 7-7')}
                            <span id="detail-day-label" aria-live="polite" class="min-w-[7.5rem] text-center text-sm font-heading font-bold text-navy"></span>
                            ${stepBtn('newer', IS_EN ? 'Next recorded day' : 'Hari tercatat berikutnya', 'M9 5l7 7-7 7')}
                        </div>
                    </div>
                </div>
                <div id="detail-day-grid" class="grid gap-6 md:grid-cols-[14rem_1fr] items-start">
                    <div id="detail-cal" class="space-y-3"></div>
                    <div id="detail-day"></div>
                </div>
                <div id="detail-full-table" class="hidden"></div>
            </section>` : reportTableHtml(allRows, cols);
        // Laporan bulanan: catatan ringkasan menjadi "Ringkasan bulan" di atas detail harian.
        const summaryHtml = rpt.summary_notes
            ? `<p class="text-xs text-slate-600 dark:text-slate-300"><span class="font-semibold text-navy">${daily ? (IS_EN ? 'Month summary' : 'Ringkasan bulan') : T.summaryNotes}:</span> ${escapeHtml(rpt.summary_notes)}</p>`
            : '';

        // Riwayat alur dalam kalimat: siapa (peran), melakukan apa, status dari → ke, catatan, dan jarak dari langkah sebelumnya.
        const STATUS_WORD = IS_EN
            ? { draft: 'Draft', submitted: 'Awaiting HOD', in_review: 'HOD reviewing', reviewed: 'Awaiting GM', returned: 'Returned', approved: 'Final' }
            : { draft: 'Draft', submitted: 'Menunggu HOD', in_review: 'Diperiksa HOD', reviewed: 'Menunggu GM', returned: 'Dikembalikan', approved: 'Final' };
        const ROLE_WORD = IS_EN
            ? { staff: 'Staff', hod: 'Head of Department', gm: 'General Manager', it_admin: 'IT Administrator' }
            : { staff: 'Staf', hod: 'Head of Department', gm: 'General Manager', it_admin: 'IT Administrator' };
        const ICON = {
            back: 'M3 10h10a4 4 0 010 8H9m-6-8l4-4m-4 4l4 4',
            check: 'M5 13l4 4L19 7',
        };
        // [kalimat aksi, warna titik di linimasa]
        const ACTION_META = {
            submitted: [IS_EN ? 'submitted the report to the HOD' : 'mengirim laporan ke HOD', 'bg-navy dark:bg-slate-300'],
            in_review: [IS_EN ? 'started reviewing the report' : 'mulai memeriksa laporan', 'bg-amber-500'],
            reviewed: [IS_EN ? 'approved and forwarded it to the GM' : 'menyetujui dan meneruskan ke GM', 'bg-teal'],
            approved: [IS_EN ? 'approved the report as final' : 'menyetujui laporan sebagai final', 'bg-emerald-600'],
            returned: [IS_EN ? 'returned the report for revision' : 'mengembalikan laporan untuk revisi', 'bg-crimson'],
            returned_by_gm: [IS_EN ? 'rejected the report back to staff' : 'menolak laporan kembali ke staf', 'bg-crimson'],
            created: [IS_EN ? 'saved the report as a draft' : 'menyimpan laporan sebagai draft', 'bg-slate-300'],
            updated: [IS_EN ? 'updated the report' : 'memperbarui laporan', 'bg-slate-300'],
        };
        const gapText = (ms) => {
            if (ms < 60000) return IS_EN ? `${Math.max(1, Math.round(ms / 1000))} sec` : `${Math.max(1, Math.round(ms / 1000))} detik`;
            const min = Math.round(ms / 60000);
            if (min < 60) return IS_EN ? `${min} min` : `${min} menit`;
            const hours = Math.round(min / 60);
            if (hours < 24) return IS_EN ? `${hours} hr` : `${hours} jam`;
            const days = Math.round(hours / 24);
            return IS_EN ? `${days} day${days > 1 ? 's' : ''}` : `${days} hari`;
        };
        const timeOf = (h) => new Date(h.created_at).getTime();
        const histories = [...(rpt.histories || [])].sort((x, y) => timeOf(y) - timeOf(x) || y.id - x.id);
        // Nomor revisi: pengiriman ulang setelah dikembalikan, dihitung kronologis.
        const revisionNo = new Map();
        [...histories].reverse().filter((h) => h.action === 'submitted' && h.from_status === 'returned').forEach((h, n) => revisionNo.set(h, n + 1));
        const historiesHtml = histories.map((h, i) => {
            let [verb, dot] = ACTION_META[h.action] || [String(h.action || '').replaceAll('_', ' '), 'bg-slate-300'];
            const rev = revisionNo.get(h);
            if (rev) verb = IS_EN ? 'resubmitted the revised report to the HOD' : 'mengirim ulang laporan hasil revisi ke HOD';
            const prev = histories[i + 1];
            const meta = [
                ROLE_WORD[h.user?.role] || '',
                h.to_status ? `${h.from_status ? `${STATUS_WORD[h.from_status] || h.from_status} → ` : ''}${STATUS_WORD[h.to_status] || h.to_status}` : '',
                rev ? (IS_EN ? `Revision ${rev}` : `Revisi ke-${rev}`) : '',
                prev ? `${gapText(timeOf(h) - timeOf(prev))} ${IS_EN ? 'after the previous step' : 'setelah langkah sebelumnya'}` : '',
            ].filter(Boolean).join(' · ');
            return `
            <li class="relative pl-5">
                <span class="absolute -left-[5px] top-1.5 w-2.5 h-2.5 rounded-full ring-4 ring-white dark:ring-[#11151E] ${dot}" aria-hidden="true"></span>
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
                    <p class="text-sm text-slate-700 dark:text-slate-200"><strong class="font-semibold text-navy">${escapeHtml(h.user?.name || 'System')}</strong> ${escapeHtml(verb)}</p>
                    <time class="font-mono-num text-2xs text-slate-400 whitespace-nowrap" datetime="${escapeHtml(h.created_at || '')}">${escapeHtml(formatWita(h.created_at, true))}</time>
                </div>
                <p class="mt-0.5 text-2xs text-slate-400">${escapeHtml(meta)}</p>
                ${h.note ? `<p class="mt-1 text-xs text-slate-600 dark:text-slate-300">“${escapeHtml(h.note)}”</p>` : ''}
            </li>`;
        }).join('');
        const returnCount = histories.filter((h) => ['returned', 'returned_by_gm'].includes(h.action)).length;
        const historySummary = histories.length ? [
            `${histories.length} ${IS_EN ? 'steps' : 'langkah'}`,
            returnCount ? `${returnCount}× ${IS_EN ? 'returned' : 'dikembalikan'}` : (IS_EN ? 'never returned' : 'tanpa pengembalian'),
            histories.length > 1 ? `${IS_EN ? 'span' : 'rentang'} ${gapText(timeOf(histories[0]) - timeOf(histories[histories.length - 1]))}` : '',
        ].filter(Boolean).join(' · ') : '';

        const hodReviewBox = canReviewReport(rpt) ? `
            <div class="p-4 rounded-xl border border-slate-200 space-y-3">
                <div class="text-sm font-semibold text-navy">${T.hodVerification}</div>
                <div id="hod-review-error" class="hidden p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-xs text-crimson-dark"></div>
                <textarea id="hod-review-note" rows="2" placeholder="${escapeHtml(T.reviewPlaceholder)}"
                    class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-teal/30"></textarea>
                <div class="flex flex-wrap gap-2">
                    ${rpt.status === 'submitted' ? `
                        <button type="button" onclick="submitHodReview(${rpt.id}, 'in_review')" class="px-4 py-2 rounded-xl bg-teal hover:bg-teal-light text-white text-xs font-semibold cursor-pointer">
                            ${IS_EN ? 'Start Review (Stage 3)' : 'Mulai Pemeriksaan (Review)'}
                        </button>` : ''}
                    <button type="button" onclick="submitHodReview(${rpt.id}, 'reviewed')" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold cursor-pointer">
                        ${T.markReviewed}
                    </button>
                    <button type="button" onclick="submitHodReview(${rpt.id}, 'returned')" class="px-4 py-2 rounded-xl bg-crimson hover:bg-crimson-dark text-white text-xs font-semibold cursor-pointer">
                        ${T.returnRevision}
                    </button>
                </div>
            </div>
        ` : '';

        const gmApproveBox = canApproveReport(rpt) ? `
            <div class="p-4 rounded-xl border border-slate-200 space-y-3">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <div class="text-sm font-semibold text-navy">${IS_EN ? 'GM Approval (final)' : 'Persetujuan GM (final)'}</div>
                    <div class="text-2xs text-slate-500">${IS_EN ? 'Approved by HOD' : 'Disetujui HOD'}: <strong class="text-navy">${escapeHtml(rpt.reviewer?.name || '-')}</strong>${rpt.reviewed_at ? ` · ${escapeHtml(formatWita(rpt.reviewed_at, true))}` : ''}</div>
                </div>
                <div id="gm-approve-error" class="hidden p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-xs text-crimson-dark"></div>
                <textarea id="gm-approve-note" rows="2" placeholder="${escapeHtml(IS_EN ? 'Note for staff (required when rejecting)' : 'Catatan untuk staf (wajib saat menolak)')}"
                    class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-teal/30"></textarea>
                <div class="flex flex-wrap gap-2">
                    <button type="button" onclick="submitGmApproval(${rpt.id}, 'approved')" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold cursor-pointer">
                        ${IS_EN ? 'Approve (Final)' : 'Setujui (Final)'}
                    </button>
                    <button type="button" onclick="submitGmApproval(${rpt.id}, 'returned')" class="px-4 py-2 rounded-xl bg-crimson hover:bg-crimson-dark text-white text-xs font-semibold cursor-pointer">
                        ${IS_EN ? 'Reject to Staff' : 'Tolak ke Staf'}
                    </button>
                </div>
                <p class="text-2xs text-slate-500">${IS_EN ? 'Rejected reports go back to staff; after revision they are reviewed by the HOD again.' : 'Laporan yang ditolak kembali ke staf; setelah direvisi akan diperiksa HOD lagi.'}</p>
            </div>
        ` : '';

        // Laporan POMEC: isi dari Excel. Staf mengirim draft atau mengunggah ulang perbaikan.
        const canInputRpt = ['gm', 'it_admin'].includes(CURRENT_USER.role) || (CURRENT_USER.inputtableDepartmentIds || []).includes(rpt.department_id);
        const pomecBtn = (action, label, tone) => `<button type="button" onclick="pomecReportAction(${rpt.id}, '${action}')" class="px-3.5 py-2 rounded-xl text-xs font-semibold transition cursor-pointer ${tone}">${label}</button>`;
        const pomecActions = rpt.pomec_import_id ? `
            <div class="contents">
                ${pomecBtn('view', IS_EN ? 'View in POMEC' : 'Lihat di POMEC', 'border border-slate-200 bg-white text-navy hover:bg-slate-100')}
                ${canInputRpt && rpt.status === 'draft' ? pomecBtn('delete', IS_EN ? 'Delete Draft' : 'Hapus Draft', 'border border-rose-200 bg-white text-crimson-dark hover:bg-rose-50') : ''}
                ${canInputRpt && rpt.status === 'draft' ? pomecBtn('submit', IS_EN ? 'Submit to HOD' : 'Kirim ke HOD', 'bg-navy hover:bg-navy-light text-white') : ''}
                ${canInputRpt && rpt.status === 'returned' && POMEC_IMPORTS.find((i) => i.id === rpt.pomec_import_id)?.original_filename === 'Input manual' ? pomecBtn('fix', IS_EN ? 'Fix Data' : 'Perbaiki Data', 'bg-teal hover:bg-teal-light text-white') : ''}
                ${canInputRpt && rpt.status === 'returned' ? pomecBtn('reupload', IS_EN ? 'Re-upload Correction' : 'Unggah Ulang Perbaikan', 'bg-navy hover:bg-navy-light text-white') : ''}
            </div>` : '';

        const wastageBtn = (action, label, tone) => `<button type="button" onclick="wastageReportAction(${rpt.id}, '${action}')" class="px-3.5 py-2 rounded-xl text-xs font-semibold transition cursor-pointer ${tone}">${label}</button>`;
        const wastageManual = WASTAGE_REPORTS.find((w) => w.id === rpt.wastage_report_id)?.source_type === 'manual';
        const wastageActions = rpt.wastage_report_id ? `
            <div class="contents">
                ${wastageBtn('view', IS_EN ? 'View in Wastage' : 'Lihat di Wastage', 'border border-slate-200 bg-white text-navy hover:bg-slate-100')}
                ${canInputRpt && rpt.status === 'draft' ? wastageBtn('delete', IS_EN ? 'Delete Draft' : 'Hapus Draft', 'border border-rose-200 bg-white text-crimson-dark hover:bg-rose-50') : ''}
                ${canInputRpt && rpt.status === 'draft' ? wastageBtn('submit', IS_EN ? 'Submit to HOD' : 'Kirim ke HOD', 'bg-navy hover:bg-navy-light text-white') : ''}
                ${canInputRpt && rpt.status === 'returned' && wastageManual ? wastageBtn('fix', IS_EN ? 'Fix Data' : 'Perbaiki Data', 'bg-teal hover:bg-teal-light text-white') : ''}
                ${canInputRpt && rpt.status === 'returned' ? wastageBtn('reupload', IS_EN ? 'Re-upload Correction' : 'Unggah Ulang Perbaikan', 'bg-navy hover:bg-navy-light text-white') : ''}
            </div>` : '';

        const receivingBtn = (action, label, tone) => `<button type="button" onclick="receivingReportAction(${rpt.id}, '${action}')" class="px-3.5 py-2 rounded-xl text-xs font-semibold transition cursor-pointer ${tone}">${label}</button>`;
        const receivingActions = rpt.receiving_batch_id ? `
            <div class="contents">
                ${receivingBtn('view', IS_EN ? 'View in Receiving' : 'Lihat di Receiving', 'border border-slate-200 bg-white text-navy hover:bg-slate-100')}
                ${canInputRpt && ['draft', 'returned'].includes(rpt.status) ? receivingBtn('submit', rpt.status === 'returned' ? (IS_EN ? 'Submit Again' : 'Kirim Ulang ke HOD') : (IS_EN ? 'Submit to HOD' : 'Kirim ke HOD'), 'bg-navy hover:bg-navy-light text-white') : ''}
            </div>` : '';

        const lbBtn = (action, label, tone) => `<button type="button" onclick="lostBreakageReportAction(${rpt.id}, '${action}')" class="px-3.5 py-2 rounded-xl text-xs font-semibold transition cursor-pointer ${tone}">${label}</button>`;
        const lbManual = LB_REPORTS.find((l) => l.id === rpt.lost_breakage_report_id)?.source_type === 'manual';
        const lbActions = rpt.lost_breakage_report_id ? `
            <div class="contents">
                ${lbBtn('view', IS_EN ? 'View in Lost & Breakage' : 'Lihat di Lost & Breakage', 'border border-slate-200 bg-white text-navy hover:bg-slate-100')}
                ${canInputRpt && rpt.status === 'draft' ? lbBtn('delete', IS_EN ? 'Delete Draft' : 'Hapus Draft', 'border border-rose-200 bg-white text-crimson-dark hover:bg-rose-50') : ''}
                ${canInputRpt && rpt.status === 'draft' ? lbBtn('submit', IS_EN ? 'Submit to HOD' : 'Kirim ke HOD', 'bg-navy hover:bg-navy-light text-white') : ''}
                ${canInputRpt && rpt.status === 'returned' && lbManual ? lbBtn('fix', IS_EN ? 'Fix Data' : 'Perbaiki Data', 'bg-teal hover:bg-teal-light text-white') : ''}
                ${canInputRpt && rpt.status === 'returned' ? lbBtn('reupload', IS_EN ? 'Re-upload Correction' : 'Unggah Ulang Perbaikan', 'bg-navy hover:bg-navy-light text-white') : ''}
            </div>` : '';

        // Siapa yang terakhir mengembalikan (HOD atau GM), dari riwayat.
        const lastReturn = rpt.status === 'returned'
            ? [...(rpt.histories || [])].filter((h) => ['returned', 'returned_by_gm'].includes(h.action)).sort((a, b) => String(b.created_at).localeCompare(String(a.created_at)))[0]
            : null;
        const returnedByGm = lastReturn?.action === 'returned_by_gm';
        const steps = [
            ['draft', 'Draft', 'Staff'],
            ['submitted', IS_EN ? 'Submitted' : 'Dikirim', 'Staff'],
            ['in_review', 'Review', 'HOD'],
            ['reviewed', IS_EN ? 'HOD Approved' : 'Disetujui HOD', 'HOD'],
            ['approved', IS_EN ? 'Final' : 'Final', 'GM'],
        ];
        const stageIdx = { draft: 0, submitted: 1, in_review: 2, reviewed: 3, approved: 4 };
        // Dikembalikan: tandai tahap yang menolak (Review HOD atau GM).
        const currentStep = rpt.status === 'returned' ? (returnedByGm ? 4 : 2) : (stageIdx[rpt.status] ?? 0);
        // Kepala laporan: status besar + kalimat keadaan, alur 5 tahap (titik bersambung + tanggal), lalu info laporan.
        const lastHistory = (statuses) => histories.find((h) => statuses.includes(h.to_status))?.created_at;
        const stepDate = [rpt.created_at, rpt.submitted_at || lastHistory(['submitted']), lastHistory(['in_review']) || rpt.reviewed_at, rpt.reviewed_at, rpt.approved_at];
        const dateShort = (iso) => (iso ? formatWitaDateLabel(formatWitaIsoDate(iso), IS_EN) : '');
        const stepsHtml = steps.map(([, label, actor], i) => {
            // Tahap <= status sekarang = selesai; tahap berikutnya = sedang ditunggu; dikembalikan = merah di tahap penolak.
            const returnedHere = rpt.status === 'returned' && i === currentStep;
            const done = rpt.status === 'returned' ? i < currentStep : i <= currentStep;
            const current = rpt.status !== 'returned' && i === currentStep + 1;
            const dot = returnedHere
                ? `<span class="w-5 h-5 rounded-full bg-crimson text-white flex items-center justify-center shrink-0"><svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="${ICON.back}"/></svg></span>`
                : done
                    ? `<span class="w-5 h-5 rounded-full bg-teal text-white flex items-center justify-center shrink-0"><svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="${ICON.check}"/></svg></span>`
                    : `<span class="w-5 h-5 rounded-full shrink-0 ${current ? 'border-2 border-navy' : 'border border-slate-300 dark:border-white/20'}" aria-hidden="true"></span>`;
            const connector = i < steps.length - 1
                ? `<span class="flex-1 h-px mx-2 ${done && (i < currentStep || rpt.status === 'approved') ? 'bg-teal' : 'bg-slate-200 dark:bg-white/10'}" aria-hidden="true"></span>`
                : '';
            const text = returnedHere ? (IS_EN ? `Returned by ${actor}` : `Dikembalikan ${actor}`) : label;
            const when = returnedHere ? dateShort(lastReturn?.created_at) : (done ? dateShort(stepDate[i]) : (current ? (IS_EN ? 'waiting' : 'menunggu') : ''));
            return `<li class="flex-1 min-w-0 ${i === steps.length - 1 ? 'flex-none' : ''}">
                <div class="flex items-center">${dot}${connector}</div>
                <div class="mt-1.5 pr-2">
                    <div class="text-2xs font-semibold ${returnedHere ? 'text-crimson-dark' : (done || current ? 'text-navy' : 'text-slate-400')}">${escapeHtml(text)}</div>
                    <div class="text-2xs text-slate-400">${actor}${when ? ` · ${escapeHtml(when)}` : ''}</div>
                </div>
            </li>`;
        }).join('');
        const pillTone = {
            approved: 'bg-emerald-50 text-emerald-700', reviewed: 'bg-cyan-50 text-teal',
            in_review: 'bg-amber-50 text-amber-700', submitted: 'bg-amber-50 text-amber-700',
            returned: 'bg-rose-50 text-crimson-dark', draft: 'bg-slate-100 text-slate-600',
        }[rpt.status] || 'bg-slate-100 text-slate-600';
        const periodLabel = rpt.period_type === 'monthly'
            ? new Intl.DateTimeFormat(IS_EN ? 'en-GB' : 'id-ID', { month: 'long', year: 'numeric', timeZone: 'Asia/Makassar' }).format(new Date(`${String(rpt.period_date).slice(0, 10)}T12:00:00+08:00`))
            : `${formatWitaDateLabel(rpt.period_date, IS_EN)}${rpt.period_type === 'weekly' ? (IS_EN ? ' (week)' : ' (mingguan)') : ''}`;

        // Kepala modal: status + satu baris info (departemen · periode · pembuat · diperbarui).
        document.getElementById('detail-status-pill').innerHTML = `<span class="inline-flex px-2 py-0.5 rounded-md text-2xs font-semibold ${pillTone}">${escapeHtml(STATUS_WORD[rpt.status] || rpt.status)}</span>`;
        document.getElementById('detail-meta').textContent = [
            deptName || '-',
            periodLabel,
            rpt.creator?.name || '-',
            `${IS_EN ? 'updated' : 'diperbarui'} ${formatWita(rpt.updated_at || histories[0]?.created_at, true)}`,
        ].join(' · ');

        const returnLabel = returnedByGm ? (IS_EN ? 'Rejected by GM' : 'Ditolak GM') : (IS_EN ? 'Returned by HOD' : 'Dikembalikan HOD');
        const reviewNoteHtml = rpt.review_note
            ? `<p class="pl-3 border-l-2 ${rpt.status === 'returned' ? 'border-crimson' : 'border-amber-400'} text-xs text-slate-600 dark:text-slate-300"><span class="font-semibold text-navy">${rpt.status === 'returned' ? returnLabel + (lastReturn?.user?.name ? ` (${escapeHtml(lastReturn.user.name)})` : '') : T.reviewNotes}:</span> ${escapeHtml(rpt.review_note)}</p>`
            : '';

        document.getElementById('detail-body').innerHTML = `
            <ol class="flex items-start" aria-label="${IS_EN ? 'Report status' : 'Status laporan'}">${stepsHtml}</ol>

            ${reviewNoteHtml}
            ${hodReviewBox}
            ${gmApproveBox}

            ${daily ? summaryHtml + tableHtml : tableHtml + summaryHtml}
            ${rpt.attachment_name ? `<div class="text-xs"><a href="/reports/${rpt.id}/attachment" class="inline-flex items-center gap-1.5 font-semibold text-teal hover:underline"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>${T.downloadAttachment}: ${escapeHtml(rpt.attachment_name)}</a></div>` : ''}

            <section class="pt-5 border-t border-slate-100 space-y-4" aria-labelledby="detail-history-title">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h4 id="detail-history-title" class="text-sm font-semibold text-navy">${T.workflowHistory}</h4>
                    ${historySummary ? `<span class="text-2xs text-slate-400">${escapeHtml(historySummary)}</span>` : ''}
                </div>
                ${historiesHtml ? `<ol class="ml-1.5 border-l border-slate-200 space-y-5">${historiesHtml}</ol>` : `<p class="text-xs text-slate-400">${IS_EN ? 'No activity yet.' : 'Belum ada aktivitas.'}</p>`}
            </section>
        `;

        // Ganti tanggal / filter meter / mode tampilan hanya merender ulang bagian data, jadi catatan HOD/GM yang sedang diketik tetap aman.
        let selectedGroup = '';
        let detailMode = 'day';
        let dayShown = allDates.includes(focusDate) ? focusDate : allDates[0];

        const refreshDetailSection = () => {
            const validDates = activeDatesForGroup(selectedGroup);
            if (!validDates.includes(dayShown)) dayShown = validDates[0] || allDates[0];

            const recapEl = document.getElementById('detail-group-recap');
            if (recapEl) recapEl.innerHTML = groupRecapHtml(selectedGroup);

            const titleEl = document.getElementById('detail-day-title');
            if (titleEl) {
                titleEl.textContent = detailMode === 'all'
                    ? (IS_EN ? 'Full Period Table' : 'Tabel Lengkap Periode')
                    : (IS_EN ? 'Daily detail' : 'Detail harian');
            }
            const subEl = document.getElementById('detail-day-subtitle');
            if (subEl) {
                const scopeNote = selectedGroup ? ` · ${selectedGroup}` : (hasMultiGroups ? ` · ${IS_EN ? `${groupValues.length} sources` : `${groupValues.length} sumber`}` : '');
                subEl.textContent = `${validDates.length} ${IS_EN ? `day${validDates.length > 1 ? 's' : ''} recorded` : 'hari tercatat'}${scopeNote}`;
            }

            document.querySelectorAll('[data-detail-mode]').forEach((btn) => {
                const on = btn.dataset.detailMode === detailMode;
                btn.setAttribute('aria-pressed', on ? 'true' : 'false');
                btn.className = 'px-3 py-1 rounded-lg text-xs font-semibold transition cursor-pointer ' +
                    (on ? 'bg-white text-navy shadow-2xs dark:bg-[#2C374B] dark:text-white' : 'text-slate-500 hover:text-navy');
            });

            const isDayMode = detailMode === 'day';
            document.getElementById('detail-day-stepper')?.classList.toggle('hidden', !isDayMode);
            document.getElementById('detail-day-grid')?.classList.toggle('hidden', !isDayMode);
            const fullEl = document.getElementById('detail-full-table');
            if (fullEl) {
                fullEl.classList.toggle('hidden', isDayMode);
                if (!isDayMode) fullEl.innerHTML = fullPeriodHtml(selectedGroup);
            }

            if (isDayMode && dayShown) {
                document.getElementById('detail-day').innerHTML = dayHtml(dayShown, selectedGroup);
                document.getElementById('detail-cal').innerHTML = calendarHtml(dayShown, validDates);
                document.getElementById('detail-day-label').textContent = formatWitaDateLabel(dayShown, IS_EN);
                const idx = validDates.indexOf(dayShown);
                const olderBtn = document.querySelector('[data-day-step="older"]');
                const newerBtn = document.querySelector('[data-day-step="newer"]');
                if (olderBtn) olderBtn.disabled = idx >= validDates.length - 1;
                if (newerBtn) newerBtn.disabled = idx <= 0;
            }
        };

        if (daily) {
            refreshDetailSection();
            const secEl = document.getElementById('detail-day-section');
            secEl.addEventListener('click', (e) => {
                const grpBtn = e.target.closest('[data-detail-group]');
                if (grpBtn) {
                    selectedGroup = grpBtn.dataset.detailGroup || '';
                    return refreshDetailSection();
                }
                const modeBtn = e.target.closest('[data-detail-mode]');
                if (modeBtn) {
                    detailMode = modeBtn.dataset.detailMode;
                    return refreshDetailSection();
                }
                const day = e.target.closest('[data-day]');
                if (day) {
                    dayShown = day.dataset.day;
                    return refreshDetailSection();
                }
                const step = e.target.closest('[data-day-step]');
                if (step) {
                    const validDates = activeDatesForGroup(selectedGroup);
                    const next = validDates[validDates.indexOf(dayShown) + (step.dataset.dayStep === 'older' ? 1 : -1)];
                    if (next) {
                        dayShown = next;
                        refreshDetailSection();
                    }
                }
            });
            secEl.addEventListener('change', (e) => {
                if (e.target.id === 'detail-group-select') {
                    selectedGroup = e.target.value || '';
                    refreshDetailSection();
                }
            });
        }

        const detailFooter = document.getElementById('detail-footer');
        if (detailFooter) {
            detailFooter.innerHTML = `
                <div class="flex flex-wrap items-center gap-1 text-xs font-semibold">
                    <span class="text-slate-400 font-normal mr-1">Export</span>
                    <a href="/reports/${rpt.id}/export/excel" class="px-2.5 py-1.5 rounded-lg text-navy hover:bg-slate-100 transition">Excel</a>
                    <a href="/reports/${rpt.id}/export/pdf" class="px-2.5 py-1.5 rounded-lg text-navy hover:bg-slate-100 transition">PDF</a>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    ${pomecActions}
                    ${wastageActions}
                    ${receivingActions}
                    ${lbActions}
                    <button type="button" onclick="closeModal('modal-report-detail')" class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-navy hover:bg-slate-100 text-xs font-semibold transition cursor-pointer">${T.close}</button>
                </div>
            `;
        }

        window.openModal('modal-report-detail');
    };

    window.submitHodReview = async function (reportId, decision) {
        showInlineError('hod-review-error', '');
        const note = document.getElementById('hod-review-note')?.value || '';
        try {
            const res = await fetch(`/reports/${reportId}/review`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
                body: JSON.stringify({ decision, review_note: note }),
            });
            const data = await res.json();
            if (!res.ok) {
                showInlineError('hod-review-error', extractErrorMessage(data, T.saveFailed));
                return;
            }
            window.showToast(data.message, 'success');
            if (data.report) upsertReportInState(data.report);
            if (decision === 'in_review') {
                window.openReportDetail(reportId);
            } else {
                document.querySelector(`[data-hod-queue-id="${reportId}"]`)?.remove();
                const leftHod = document.querySelectorAll('[data-hod-queue-id]').length;
                const hodCountEl = document.getElementById('hod-queue-count');
                if (hodCountEl) hodCountEl.textContent = leftHod;
                document.getElementById('hod-queue-empty')?.classList.toggle('hidden', leftHod > 0);
                window.closeModal('modal-report-detail');
            }
        } catch {
            showInlineError('hod-review-error', T.networkError);
        }
    };

    function removeFromGmQueue(reportId) {
        document.querySelector(`[data-gm-queue-id="${reportId}"]`)?.remove();
        const left = document.querySelectorAll('[data-gm-queue-id]').length;
        document.querySelectorAll('[data-gm-queue-count]').forEach((el) => { el.textContent = left; });
        document.getElementById('gm-queue-empty')?.classList.toggle('hidden', left > 0);
        if (left === 0) {
            document.getElementById('gm-queue')?.classList.add('hidden');
            document.querySelector('[data-gm-queue-chip]')?.classList.add('hidden');
        }
    }

    window.quickApproveGmReport = async function (reportId, btn) {
        if (btn) {
            btn.disabled = true;
            btn.dataset.prevText = btn.textContent;
            btn.textContent = IS_EN ? 'Saving...' : 'Menyimpan...';
        }
        try {
            const res = await fetch(`/reports/${reportId}/approve`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
                body: JSON.stringify({ decision: 'approved', note: '' }),
            });
            const data = await res.json();
            if (!res.ok) {
                window.showToast(extractErrorMessage(data, T.saveFailed), 'error');
                if (btn) {
                    btn.disabled = false;
                    btn.textContent = btn.dataset.prevText || (IS_EN ? 'Approve' : 'Setujui');
                }
                return;
            }
            window.showToast(data.message, 'success');
            if (data.report) upsertReportInState(data.report);
            removeFromGmQueue(reportId);
        } catch {
            window.showToast(T.networkError, 'error');
            if (btn) {
                btn.disabled = false;
                btn.textContent = btn.dataset.prevText || (IS_EN ? 'Approve' : 'Setujui');
            }
        }
    };

    window.submitGmApproval = async function (reportId, decision) {
        showInlineError('gm-approve-error', '');
        const note = (document.getElementById('gm-approve-note')?.value || '').trim();
        if (decision === 'returned' && !note) {
            showInlineError('gm-approve-error', IS_EN ? 'A note for staff is required when rejecting.' : 'Catatan untuk staf wajib diisi saat menolak laporan.');
            return;
        }
        try {
            const res = await fetch(`/reports/${reportId}/approve`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
                body: JSON.stringify({ decision, note }),
            });
            const data = await res.json();
            if (!res.ok) {
                showInlineError('gm-approve-error', extractErrorMessage(data, T.saveFailed));
                return;
            }
            window.showToast(data.message, 'success');
            if (data.report) upsertReportInState(data.report);
            removeFromGmQueue(reportId);
            window.closeModal('modal-report-detail');
        } catch {
            showInlineError('gm-approve-error', T.networkError);
        }
    };

    window.openDeleteDraftModal = function (reportId, reportCode) {
        document.getElementById('delete-report-id').value = reportId;
        document.getElementById('delete-report-label').textContent = reportCode;
        window.openModal('modal-delete-report');
    };

    window.confirmDeleteDraft = async function () {
        const id = Number(document.getElementById('delete-report-id').value);
        try {
            const res = await fetch(`/reports/${id}`, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
            });
            const data = await res.json();
            if (!res.ok) return window.showToast(extractErrorMessage(data, T.saveFailed), 'error');
            REPORTS_DATA = REPORTS_DATA.filter((r) => r.id !== id);
            if (data.pomec_import_id) removePomecImport(data.pomec_import_id);
            renderReportsTable();
            refreshKpis();
            window.showToast(data.message, 'success');
            window.closeModal('modal-delete-report');
        } catch {
            window.showToast(T.networkError, 'error');
        }
    };

    // -------------------------------------------------------------------------
    // 6. POMEC: satu bulan + satu utilitas terpilih, unggah, preview & simpan
    // -------------------------------------------------------------------------
    const pomecRoot = document.getElementById('pomec-root');
    // Dari PomecRecord::TYPES (label, satuan, ada biaya atau tidak).
    const POMEC_TYPES = pomecRoot ? JSON.parse(pomecRoot.dataset.types) : {};
    // Warna melekat pada utilitas; rincian memakai gradasi warna yang sama (lolos validator palet, terang & gelap).
    const pomecColor = (type) => ({ electricity: '#D97706', water: isDarkTheme() ? '#3B82F6' : '#2563EB', gas: '#A21CAF', solar: '#059669' })[type];
    const pomecShades = (type) => ({
        electricity: isDarkTheme() ? ['#D97706', '#FCD34D'] : ['#D97706', '#92400E'],
        water: isDarkTheme() ? ['#1D4ED8', '#60A5FA', '#DBEAFE'] : ['#7CB0F5', '#2563EB', '#16306E'],
    })[type];
    // Hari disebut menonjol kalau minimal 25% di atas rata-rata.
    const POMEC_HIGH = 1.25;
    const pomecPeriod = (view) => ({ day: IS_EN ? 'Daily' : 'Harian', week: IS_EN ? 'Weekly' : 'Mingguan', month: IS_EN ? 'Monthly' : 'Bulanan' })[view];
    const pomecLabel = (type) => POMEC_TYPES[type]?.[IS_EN ? 'en' : 'id'] || type;
    const pomecUnit = (type) => POMEC_TYPES[type]?.unit || '';
    const pomecQty = (v) => Number(v || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
    const pomecRupiah = (v) => (v === null || v === undefined ? '-' : `Rp ${Math.round(Number(v)).toLocaleString('id-ID')}`);
    // Rincian listrik/air: baris milik meter terpilih (atau semua untuk Gabungan).
    const pomecMeterOf = (r) => !pomecMeter || r.meter_name === pomecMeter;
    // Listrik dengan PPJ aktif: semua biaya dikali 1,1; utilitas lain apa adanya.
    // Tarif PPJ per batch, dibaca dari file PLN bulan itu (baris "ppj 10%"). Data tanpa file (input manual)
    // memakai tarif file PLN terbaru; tanpa tarif sama sekali, PPJ tidak dihitung.
    const pomecPpjRate = (importId) => {
        const own = POMEC_IMPORTS.find((imp) => imp.id === importId)?.ppj_rate;
        if (own !== null && own !== undefined) return Number(own);
        const latest = POMEC_IMPORTS.filter((imp) => imp.utility_type === 'electricity' && imp.ppj_rate !== null && imp.ppj_rate !== undefined)
            .sort((a, b) => String(b.period_month).localeCompare(String(a.period_month)))[0];
        return latest ? Number(latest.ppj_rate) : null;
    };
    const pomecPpjOn = () => pomecType === 'electricity' && pomecPpj && Boolean(pomecPpjText);
    const pomecWithPpj = (rows) => {
        if (!pomecPpjOn()) return rows;
        return rows.map((r) => {
            const factor = 1 + (pomecPpjRate(r.pomec_import_id) || 0);
            const up = (v) => (v === null || v === undefined ? v : Number(v) * factor);
            return { ...r, cost: up(r.cost), lwbp_cost: up(r.lwbp_cost), wbp_cost: up(r.wbp_cost) };
        });
    };
    // "PPJ 10%" kalau semua data memakai tarif sama; "PPJ" saja kalau bercampur. Null kalau tarif tidak diketahui.
    const pomecPpjLabel = (rows) => {
        const rates = [...new Set(rows.map((r) => pomecPpjRate(r.pomec_import_id)).filter((v) => v !== null))];
        if (!rates.length) return null;
        return rates.length === 1 ? `PPJ ${pomecQty(rates[0] * 100)}%` : 'PPJ';
    };
    const pomecShortRp = (v) => `Rp ${new Intl.NumberFormat(IS_EN ? 'en-GB' : 'id-ID', { notation: 'compact', maximumFractionDigits: 1 }).format(v)}`;

    // Kartu ringkas rincian Listrik/Air (gaya sama dengan KPI Ringkasan).
    // rows = baris meter terpilih (sudah termasuk PPJ bila aktif); typeRows = semua meter utilitas ini di bulan itu.
    function pomecUtilityTiles(rows, typeRows) {
        const unit = pomecUnit(pomecType);
        const isElec = pomecType === 'electricity';
        const perDay = IS_EN ? 'day' : 'hari';
        const daily = {};
        rows.forEach((r) => {
            const day = (daily[formatWitaIsoDate(r.reading_date)] ||= { usage: 0, cost: 0 });
            day.usage += Number(r.total_usage || 0);
            day.cost += Number(r.cost || 0);
        });
        const days = Object.keys(daily).length || 1;
        const usage = pomecSum(rows, 'total_usage');
        const priced = rows.filter((r) => r.cost !== null);
        const cost = pomecSum(priced, 'cost');
        const [peakDate, peak] = Object.entries(daily).reduce((max, day) => (day[1].usage > max[1].usage ? day : max), ['', { usage: 0, cost: 0 }]);
        const prevMonth = pomecPrevMonth(pomecMonth);
        const trend = pomecChange(pomecDailyAverage(rows), pomecDailyAverage(POMEC_RECORDS.filter((r) => r.utility_type === pomecType && pomecMeterOf(r) && pomecMonthOf(r) === prevMonth)));
        // Persen selalu satu desimal (23,0%), supaya kartu sejajar dan mudah dibandingkan.
        const pct = (part, whole) => (whole ? part / whole * 100 : 0).toLocaleString(IS_EN ? 'en-GB' : 'id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
        const tones = {
            slate: ['border-slate-200/80 bg-white', 'text-slate-500', 'text-navy', 'text-slate-400'],
            emerald: ['border-emerald-200/70 bg-emerald-50/50', 'text-emerald-800', 'text-emerald-700', 'text-emerald-700/80'],
            amber: ['border-amber-200/70 bg-amber-50/50', 'text-amber-800', 'text-amber-700', 'text-amber-700/80'],
            cyan: ['border-cyan-200/70 bg-cyan-50/50', 'text-teal', 'text-teal', 'text-slate-500'],
        };
        const tile = (tone, label, value, sub) => {
            const [box, labelCls, valueCls, subCls] = tones[tone];
            return `<div class="rounded-xl border ${box} p-3.5 space-y-1">
                <dt class="text-2xs font-medium ${labelCls}">${label}</dt>
                <dd class="text-2xl font-heading font-extrabold font-mono-num ${valueCls}">${value}</dd>
                <dd class="text-2xs font-mono-num ${subCls}">${sub}</dd>
            </div>`;
        };

        const costLabel = isElec
            ? (pomecPpjOn() ? `${IS_EN ? 'Total PLN Cost' : 'Total Biaya PLN'} · +${pomecPpjText}` : (IS_EN ? 'Base Cost (before tax)' : 'Biaya Dasar (sebelum pajak)'))
            : (IS_EN ? 'Total Cost (before tax)' : 'Total Biaya (sebelum pajak)');
        const tiles = [
            tile('slate', costLabel, priced.length ? pomecRupiah(cost) : '-', priced.length ? `${IS_EN ? 'Avg' : 'Rata-rata'} ${pomecShortRp(cost / days)} / ${perDay}` : (IS_EN ? 'No cost in the data' : 'Tidak ada biaya di data')),
            tile('emerald', IS_EN ? 'Total Consumption' : 'Total Konsumsi', `${pomecQty(usage)} ${unit}`,
                `${IS_EN ? 'Avg' : 'Rata-rata'} ${pomecQty(usage / days)} ${unit} / ${perDay}${trend.text ? ` · ${trend.text}` : ''}`),
        ];
        if (isElec) {
            // Dampak beban puncak: porsi biaya WBP biasanya lebih besar dari porsi volumenya (tarif WBP lebih mahal).
            const wbpKwh = pomecSum(rows, 'wbp_value');
            const hasSplit = rows.some((r) => r.wbp_cost !== null && r.wbp_cost !== undefined);
            const wbpCost = pomecSum(rows, 'wbp_cost');
            tiles.push(tile('amber', IS_EN ? 'Peak-load Impact (WBP)' : 'Dampak Beban Puncak (WBP)',
                hasSplit ? `${pct(wbpCost, cost)}% ${IS_EN ? 'of cost' : 'biaya'}` : `${pct(wbpKwh, usage)}% vol`,
                hasSplit ? `${pct(wbpKwh, usage)}% vol (${pomecQty(wbpKwh)} kWh • ${pomecShortRp(wbpCost)})` : (IS_EN ? 'WBP cost not available yet' : 'biaya WBP belum tersedia')));
        } else if (pomecMeter) {
            const all = pomecSum(typeRows, 'total_usage');
            tiles.push(tile('amber', IS_EN ? 'Share of Total Water' : 'Porsi dari Total Air', `${pct(usage, all)}%`, `${pomecQty(usage)} ${IS_EN ? 'of' : 'dari'} ${pomecQty(all)} ${unit}`));
        } else {
            const meters = [...new Set(rows.map((r) => r.meter_name))].map((name) => [name, pomecSum(rows.filter((r) => r.meter_name === name), 'total_usage')]);
            const [topName, topUsage] = meters.reduce((max, m) => (m[1] > max[1] ? m : max), ['-', 0]);
            tiles.push(tile('amber', IS_EN ? 'Largest Meter' : 'Meter Terbesar', escapeHtml(topName), `${pct(topUsage, usage)}% · ${pomecQty(topUsage)} ${unit}`));
        }
        tiles.push(tile('cyan', IS_EN ? 'Daily Peak' : 'Puncak Harian', `${pomecQty(peak.usage)} ${unit}`,
            peakDate ? `${formatWitaDateLabel(peakDate, IS_EN)}${priced.length ? ` • ${pomecRupiah(peak.cost)}` : ''}` : '-'));
        return tiles.join('');
    }

    // Bilah kontrol rincian: pilih meter (Listrik/Air, kalau lebih dari satu) dan PPJ (Listrik).
    function renderPomecDetailControls(meterNames) {
        const isElec = pomecType === 'electricity';
        const multi = ['electricity', 'water'].includes(pomecType) && meterNames.length > 1;
        document.getElementById('pomec-detail-controls').classList.toggle('hidden', !multi && !isElec);
        const group = document.getElementById('pomec-meter-group');
        group.classList.toggle('hidden', !multi);
        // "PLN Gedung" -> "Gedung", "Air Tangki" -> "Tangki": nama utilitas sudah ada di judul.
        group.innerHTML = multi ? ['', ...meterNames].map((name) => `<button type="button" data-pomec-meter="${escapeHtml(name)}" aria-pressed="${name === pomecMeter}" class="px-3 py-1 rounded-lg text-xs font-semibold whitespace-nowrap text-slate-500 hover:text-navy aria-pressed:bg-white aria-pressed:!text-navy aria-pressed:shadow-sm dark:aria-pressed:bg-[#2C374B] dark:aria-pressed:!text-white transition cursor-pointer">${escapeHtml(name ? name.replace(/^(PLN|PDAM|Air)\s+/, '') : (IS_EN ? 'Combined' : 'Gabungan'))}</button>`).join('') : '';
        const ppj = document.getElementById('pomec-ppj-toggle');
        const label = isElec ? pomecPpjLabel(POMEC_RECORDS.filter((r) => r.utility_type === 'electricity' && pomecMonthOf(r) === pomecMonth)) : null;
        // File PLN tanpa baris PPJ: tombol disembunyikan dan biaya tampil sebelum pajak.
        pomecPpjText = label;
        ppj.classList.toggle('hidden', !label);
        ppj.textContent = `+ ${label || 'PPJ'}`;
        ppj.setAttribute('aria-pressed', pomecPpj ? 'true' : 'false');
    }
    const pomecSum = (rows, key) => rows.reduce((s, r) => s + Number(r[key] || 0), 0);
    const pomecMonthOf = (rec) => formatWitaIsoDate(rec.reading_date).slice(0, 7);
    const pomecMonthName = (month) => (month
        ? new Intl.DateTimeFormat(IS_EN ? 'en-GB' : 'id-ID', { timeZone: 'Asia/Makassar', month: 'long', year: 'numeric' }).format(new Date(`${month}-15T12:00:00+08:00`))
        : '-');
    // Pemilih periode Tahun + Bulan (POMEC, Wastage, Receiving): dropdown bulan maksimal 12 opsi berapa pun tahun datanya.
    // Dropdown tahun (dari Blade, atau dibuat di sini) ada di depan select bulan; ganti tahun memilih bulan terbaru di tahun itu
    // lalu memicu 'change' pada select bulan, jadi handler tiap modul tetap satu-satunya sumber state.
    function renderMonthPicker(monthSelect, months, current) {
        let yearSelect = monthSelect.previousElementSibling;
        if (!yearSelect?.hasAttribute('data-year-select')) {
            yearSelect = document.createElement('select');
            yearSelect.className = monthSelect.className;
            yearSelect.setAttribute('data-year-select', '');
            monthSelect.before(yearSelect);
        }
        if (!yearSelect._wired) {
            yearSelect._wired = true;
            yearSelect.setAttribute('aria-label', IS_EN ? 'Year' : 'Tahun');
            monthSelect.setAttribute('aria-label', IS_EN ? 'Month' : 'Bulan');
            yearSelect.addEventListener('change', () => {
                monthSelect.innerHTML = `<option value="${yearSelect._months.find((m) => m.startsWith(yearSelect.value))}"></option>`;
                monthSelect.dispatchEvent(new Event('change'));
            });
        }
        yearSelect._months = months;
        const years = [...new Set(months.map((m) => m.slice(0, 4)))].sort().reverse();
        const year = (current || months[0] || '').slice(0, 4);
        yearSelect.hidden = !years.length;
        yearSelect.innerHTML = years.map((y) => `<option value="${y}">${y}</option>`).join('');
        yearSelect.value = year;
        const monthLabel = new Intl.DateTimeFormat(IS_EN ? 'en-GB' : 'id-ID', { month: 'long', timeZone: 'Asia/Makassar' });
        monthSelect.innerHTML = months.length
            ? months.filter((m) => m.startsWith(year))
                .map((m) => `<option value="${m}">${escapeHtml(monthLabel.format(new Date(`${m}-15T12:00:00+08:00`)))}</option>`).join('')
            : `<option value="">${IS_EN ? 'No data yet' : 'Belum ada data'}</option>`;
        monthSelect.value = current;
    }

    // { 'YYYY-MM-DD': total pemakaian } dari sekumpulan baris.
    function pomecDaily(rows) {
        return rows.reduce((days, r) => {
            const d = formatWitaIsoDate(r.reading_date);
            days[d] = (days[d] || 0) + Number(r.total_usage || 0);
            return days;
        }, {});
    }

    // Rata-rata per hari tercatat, untuk kolom apa saja (pemakaian atau biaya).
    function pomecPerDay(rows, key) {
        const days = new Set(rows.map((r) => formatWitaIsoDate(r.reading_date))).size;
        return days ? pomecSum(rows, key) / days : 0;
    }
    function pomecDailyAverage(rows) {
        return pomecPerDay(rows, 'total_usage');
    }

    function pomecPrevMonth(month) {
        const [y, m] = month.split('-').map(Number);
        return m === 1 ? `${y - 1}-12` : `${y}-${String(m - 1).padStart(2, '0')}`;
    }

    // Pembanding otomatis di Ringkasan dan rincian: bulan sebelum bulan terpilih. Dua bulan bebas ada di tab Perbandingan.
    function pomecCompareMonth() {
        return pomecPrevMonth(pomecMonth);
    }

    // Dibandingkan per hari supaya bulan yang belum lengkap tidak terlihat "turun".
    // "▲ 3,2% vs Okt 2026": naik = merah (lebih boros), turun = hijau.
    function pomecChange(now, before, compare = pomecCompareMonth()) {
        // Tanpa data di bulan pembanding tidak ada yang perlu ditampilkan.
        if (!before) return { text: '', tone: '' };
        const name = new Intl.DateTimeFormat(IS_EN ? 'en-GB' : 'id-ID', { timeZone: 'Asia/Makassar', month: 'short', year: 'numeric' })
            .format(new Date(`${compare}-15T12:00:00+08:00`));
        const pct = Math.round(((now - before) / before) * 1000) / 10;
        if (!pct) return { text: `= ${name}`, tone: 'text-slate-500' };
        return { text: `${pct > 0 ? '▲' : '▼'} ${pomecQty(Math.abs(pct))}% vs ${name}`, tone: pct > 0 ? 'text-crimson-dark' : 'text-emerald-700' };
    }

    function pomecTrend(rows, type) {
        const prev = pomecCompareMonth();
        return pomecChange(pomecDailyAverage(rows), pomecDailyAverage(POMEC_RECORDS.filter((r) => r.utility_type === type && pomecMonthOf(r) === prev)));
    }

    function renderPomecStats(rows, typeRows = rows) {
        const unit = pomecUnit(pomecType);
        const stats = document.getElementById('pomec-stats');
        const meters = document.getElementById('pomec-meters');
        stats.classList.toggle('hidden', !rows.length);

        const days = Object.entries(pomecDaily(rows));
        const total = pomecSum(rows, 'total_usage');
        const [peakDate, peak] = days.reduce((max, day) => (day[1] > max[1] ? day : max), ['', -1]);
        const wbpShare = total ? Math.round((pomecSum(rows, 'wbp_value') / total) * 1000) / 10 : 0;
        const items = [[
            IS_EN ? 'Total consumption' : 'Total pemakaian',
            `${pomecQty(total)} ${unit}`,
            pomecType === 'electricity'
                ? `${IS_EN ? 'Peak hours (WBP)' : 'Beban puncak (WBP)'} ${pomecQty(wbpShare)}%`
                : `${days.length} ${IS_EN ? `${(days.length) === 1 ? 'day' : 'days'} recorded` : 'hari tercatat'}`,
        ]];

        if (POMEC_TYPES[pomecType].cost) {
            const priced = rows.filter((r) => r.cost !== null);
            const cost = pomecSum(priced, 'cost');
            const usage = pomecSum(priced, 'total_usage');
            items.push([
                IS_EN ? 'Cost (before tax)' : 'Biaya (sebelum pajak)',
                priced.length ? pomecRupiah(cost) : '-',
                priced.length && usage ? `± ${pomecRupiah(cost / usage)} ${IS_EN ? 'per' : 'per'} ${unit}` : (IS_EN ? 'Not in this data' : 'Tidak ada di data ini'),
            ]);
        } else {
            const used = days.filter(([, v]) => v > 0).length;
            items.push([IS_EN ? 'Days with usage' : 'Hari ada pemakaian', `${used} ${IS_EN ? `${(used) === 1 ? 'day' : 'days'}` : 'hari'}`, `${days.length - used} ${IS_EN ? `${(days.length - used) === 1 ? 'day' : 'days'} with none` : 'hari tanpa pemakaian'}`]);
        }

        const trend = rows.length ? pomecTrend(rows, pomecType) : { text: '', tone: '' };
        items.push(
            [IS_EN ? 'Daily average' : 'Rata-rata harian', `${pomecQty(pomecDailyAverage(rows))} ${unit}`, trend.text, trend.tone],
            [IS_EN ? 'Peak day' : 'Pemakaian tertinggi', `${pomecQty(peak)} ${unit}`, peakDate ? formatWitaDateLabel(peakDate, IS_EN) : ''],
        );

        // Gas: yang dipantau pengiriman dan sisa stok; "hari tertinggi" selalu sama dengan satu kali ganti tabung.
        const stocked = rows.filter((r) => r.stock_full != null).sort((a, b) => a.reading_date.localeCompare(b.reading_date));
        if (stocked.length) {
            const last = stocked[stocked.length - 1];
            const deliveries = stocked.filter((r) => r.qty_received > 0);
            const used = days.filter(([, v]) => v > 0).length;
            items[0][2] = IS_EN ? `Used on ${used} of ${days.length} days` : `${used} dari ${days.length} hari ada pemakaian`;
            items[1] = [
                IS_EN ? 'Gas received' : 'Gas masuk',
                `${pomecQty(pomecSum(deliveries, 'qty_received'))} ${unit}`,
                `${deliveries.length} ${IS_EN ? 'deliveries' : 'kali pengiriman'}`,
            ];
            items[3] = [
                IS_EN ? 'Latest full stock' : 'Stok penuh terakhir',
                `${pomecQty(last.stock_full)} ${unit}`,
                `${formatWitaDateLabel(last.reading_date, IS_EN)} · ${last.stock_empty ?? '-'} ${IS_EN ? 'empty' : 'kosong'} · ${last.stock_installed ?? '-'} ${IS_EN ? 'installed' : 'terpasang'}`,
            ];
        }

        stats.innerHTML = ['electricity', 'water'].includes(pomecType) ? pomecUtilityTiles(rows, typeRows) : items.map(([label, value, hint, tone = 'text-slate-400']) => `<div>
            <dt class="text-2xs text-slate-500">${label}</dt>
            <dd class="text-base font-heading font-bold font-mono-num text-navy">${value}</dd>
            <dd class="text-2xs ${tone}">${hint}</dd>
        </div>`).join('');

        // Rincian per meter hanya berguna kalau meternya lebih dari satu.
        const byMeter = [...new Set(rows.map((r) => r.meter_name))].sort().map((name) => {
            const own = rows.filter((r) => r.meter_name === name);
            return { name, usage: pomecSum(own, 'total_usage'), cost: own.some((r) => r.cost !== null) ? pomecSum(own, 'cost') : null };
        });
        // Warna sama dengan warnanya di grafik rincian. Wadah ditampilkan dulu supaya canvas punya ukuran.
        meters.classList.remove('hidden');
        const shades = pomecShades(pomecType) || [pomecColor(pomecType)];
        // Tengah donut dan legenda pakai angka ringkas (316,9 rb kWh); tooltip tetap angka lengkap.
        const shortQty = new Intl.NumberFormat(IS_EN ? 'en-GB' : 'id-ID', { notation: 'compact', maximumFractionDigits: 1 });
        const qty = (v, short) => `${short ? shortQty.format(v) : pomecQty(v)} ${unit}`;
        document.getElementById('pomec-share-detail-title').textContent = IS_EN ? 'Consumption by meter' : 'Pemakaian per meter';
        const perMeter = pomecDonut('pomec-share-detail', byMeter.map((m, i) => ({ label: m.name, value: m.usage, color: shades[i % shades.length] })), qty);
        let extra = [];
        if (pomecType === 'electricity') {
            document.getElementById('pomec-share-extra-title').textContent = IS_EN ? 'Off-peak (LWBP) vs peak (WBP)' : 'Porsi LWBP vs WBP (beban puncak)';
            extra = [
                { label: 'LWBP', value: pomecSum(rows, 'lwbp_value'), color: shades[0] },
                { label: 'WBP', value: pomecSum(rows, 'wbp_value'), color: shades[1] },
            ];
        } else if (stocked.length) {
            const latest = stocked[stocked.length - 1];
            document.getElementById('pomec-share-extra-title').textContent = `${IS_EN ? 'Latest cylinder stock' : 'Stok tabung terakhir'} · ${formatWitaDateLabel(latest.reading_date, IS_EN)}`;
            extra = [
                { label: IS_EN ? 'Full' : 'Penuh', value: Number(latest.stock_full || 0), color: '#A21CAF' },
                { label: IS_EN ? 'Installed' : 'Terpasang', value: Number(latest.stock_installed || 0), color: '#6B21A8' },
                { label: IS_EN ? 'Empty' : 'Kosong', value: Number(latest.stock_empty || 0), color: '#CBD5E1' },
            ];
        }
        const extraShown = pomecDonut('pomec-share-extra', extra, qty);
        meters.classList.toggle('hidden', !perMeter && !extraShown);
    }

    // Bulan bawaan: bulan berjalan (WITA) kalau ada datanya, atau bulan terakhir sebelum itu; data masa depan tidak jadi bawaan.
    function pomecDefaultMonth() {
        const months = pomecMonths();
        const current = formatWitaIsoDate(new Date()).slice(0, 7);
        return months.find((m) => m <= current) || months[0] || '';
    }

    // Wastage meminjam fungsi grafik POMEC; pomecMonthsSource menggantikan daftar bulannya sementara.
    let pomecMonthsSource = null;
    function pomecMonths() {
        return [...new Set(pomecMonthsSource || POMEC_RECORDS.map(pomecMonthOf))].sort().reverse();
    }

    const pomecReportOf = (importId) => REPORTS_DATA.find((r) => r.pomec_import_id === importId);
    const POMEC_STATUS = {
        draft: [IS_EN ? 'Draft' : 'Draft', 'bg-slate-100 text-slate-600 border-slate-200'],
        submitted: [IS_EN ? 'Awaiting HOD' : 'Menunggu HOD', 'bg-amber-50 text-amber-800 border-amber-200'],
        in_review: [IS_EN ? 'In review' : 'Diperiksa', 'bg-cyan-50 text-teal border-cyan-200'],
        returned: [IS_EN ? 'Returned' : 'Dikembalikan', 'bg-rose-50 text-crimson-dark border-rose-200'],
        reviewed: [IS_EN ? 'Awaiting GM' : 'Menunggu GM', 'bg-cyan-50 text-teal border-cyan-200'],
        approved: [IS_EN ? 'Final' : 'Final', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
    };
    const pomecStatusBadge = (status) => {
        const [label, tone] = POMEC_STATUS[status] || [status || '-', 'bg-slate-100 text-slate-600 border-slate-200'];
        return `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full border text-2xs font-semibold whitespace-nowrap ${tone}">${escapeHtml(label)}</span>`;
    };
    const pomecUnitHtml = (type) => `<span class="text-slate-400 font-normal">${escapeHtml(pomecUnit(type))}</span>`;

    // Buang batch (dan barisnya) dari tampilan setelah dihapus atau diganti unggahan ulang.
    function removePomecImport(importId) {
        POMEC_RECORDS = POMEC_RECORDS.filter((r) => r.pomec_import_id !== importId);
        POMEC_IMPORTS = POMEC_IMPORTS.filter((i) => i.id !== importId);
        renderPomec();
        renderPomecImports();
    }

    // Aksi dari modal detail laporan POMEC.
    window.pomecReportAction = async function (reportId, action) {
        const rpt = REPORTS_DATA.find((r) => r.id === reportId);
        const imp = POMEC_IMPORTS.find((i) => i.id === rpt?.pomec_import_id);
        if (!rpt) return;
        if (action === 'view' || action === 'reupload') {
            window.closeModal('modal-report-detail');
            window.switchWorkspaceTab('pomec');
            if (imp) {
                pomecType = imp.utility_type;
                pomecMonth = imp.period_month;
                renderPomec();
            }
            window.scrollTo({ top: 0 });
            if (action === 'reupload') openPomecUpload(rpt);
            return;
        }
        if (action === 'fix') {
            window.closeModal('modal-report-detail');
            window.switchWorkspaceTab('pomec');
            window.openPomecManualFix?.(rpt);
            return;
        }
        if (action === 'delete') {
            const ok = window.confirm(IS_EN
                ? `Delete draft ${rpt.report_code}? Its uploaded data is removed from the charts.`
                : `Hapus draft ${rpt.report_code}? Data unggahannya ikut hilang dari grafik.`);
            if (!ok) return;
        }
        try {
            const res = await fetch(`/reports/${reportId}${action === 'submit' ? '/submit' : ''}`, {
                method: action === 'submit' ? 'POST' : 'DELETE',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
            });
            const data = await res.json();
            if (!res.ok) return window.showToast(extractErrorMessage(data, T.saveFailed), 'error');
            window.showToast(data.message, 'success');
            if (action === 'submit') {
                upsertReportInState(data.report);
                window.openReportDetail(reportId);
            } else {
                REPORTS_DATA = REPORTS_DATA.filter((r) => r.id !== reportId);
                removePomecImport(data.pomec_import_id);
                renderReportsTable();
                refreshKpis();
                window.closeModal('modal-report-detail');
            }
        } catch {
            window.showToast(T.networkError, 'error');
        }
    };

    // Status unggahan harian: tanggal terakhir per utilitas dibanding kemarin (WITA).
    function renderPomecFreshness() {
        const box = document.getElementById('pomec-freshness');
        if (!box) return;
        const dayNo = (iso) => {
            const [y, m, d] = iso.split('-').map(Number);
            return Date.UTC(y, m - 1, d) / 864e5;
        };
        const yesterday = dayNo(formatWitaIsoDate(new Date())) - 1;
        // Antrean laporan: satu ringkasan yang bisa diklik, bukan diulang per utilitas.
        const queue = [
            ['submitted', IS_EN ? 'awaiting HOD' : 'menunggu HOD', 'bg-amber-50 text-amber-800 border-amber-200', ['submitted', 'in_review']],
            ['reviewed', IS_EN ? 'awaiting GM' : 'menunggu GM', 'bg-cyan-50 text-teal border-cyan-200', ['reviewed']],
            ['returned', IS_EN ? 'returned' : 'dikembalikan', 'bg-rose-50 text-crimson-dark border-rose-200', ['returned']],
            ['draft', IS_EN ? 'in draft' : 'masih draft', 'bg-slate-50 text-slate-600 border-slate-200', ['draft']],
        ].map(([filter, label, tone, statuses]) => {
            const n = POMEC_IMPORTS.filter((imp) => statuses.includes(pomecReportOf(imp.id)?.status)).length;
            return n ? `<button type="button" data-pomec-queue="${filter}" class="px-2.5 py-1 rounded-full border font-semibold transition hover:opacity-80 cursor-pointer ${tone}">${n} ${IS_EN ? `${(n) === 1 ? 'report' : 'reports'}` : 'laporan'} ${label}</button>` : '';
        }).join('');
        // Hanya yang perlu ditindaklanjuti: utilitas yang tertinggal / belum ada datanya, dan antrean laporan.
        // Kalau semua lengkap dan tidak ada antrean, strip ini disembunyikan.
        const behind = Object.keys(POMEC_TYPES).flatMap((type) => {
            const latest = POMEC_RECORDS.reduce((max, r) => (r.utility_type === type && r.reading_date > max ? r.reading_date : max), '');
            const late = latest ? yesterday - dayNo(latest) : 0;
            if (latest && late <= 0) return [];
            const note = latest
                ? `${IS_EN ? `${late} day(s) behind` : `tertinggal ${late} hari`} <span class="font-normal text-slate-500">(${IS_EN ? 'last' : 'terakhir'} ${escapeHtml(formatWitaDateLabel(latest, IS_EN))})</span>`
                : (IS_EN ? 'no data yet' : 'belum ada data');
            return [`<span class="inline-flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full ${latest ? 'bg-amber-500' : 'bg-slate-300'}" aria-hidden="true"></span><span class="font-semibold text-navy">${escapeHtml(pomecLabel(type))}</span><span class="font-semibold text-amber-700">${note}</span></span>`];
        });
        // Pola sama dengan Wastage & Receiving: data terakhir, yang tertinggal, lalu antrean laporan di kanan.
        const last = POMEC_RECORDS.reduce((max, r) => (r.reading_date > max ? r.reading_date : max), '');
        box.innerHTML = `<span>${IS_EN ? 'Latest daily record' : 'Data harian terakhir'}: <strong class="font-mono-num text-navy">${last ? escapeHtml(formatWitaDateLabel(last, IS_EN)) : (IS_EN ? 'No data yet' : 'Belum ada data')}</strong></span>${behind.join('')}`
            + `<span class="flex flex-wrap gap-1.5 ml-auto">${queue}</span>`;
    }

    // Kartu KPI, dashboard HOD/staf, dan dashboard GM: bulan terakhir yang ada datanya,
    // dengan istilah dan hitungan yang sama seperti ringkasan POMEC.
    function renderPomecSummaries() {
        const month = pomecDefaultMonth();
        const noDataMsg = IS_EN ? 'No POMEC data recorded yet.' : 'Belum ada data POMEC tercatat.';
        if (!month) {
            document.getElementById('gm-pomec-empty')?.classList.remove('hidden');
            document.getElementById('dash-pomec-empty')?.classList.remove('hidden');
            document.getElementById('dash-pomec-trend-chart')?.classList.add('hidden');
            const list = document.getElementById('dash-pomec-usage');
            if (list) {
                list.innerHTML = `<li class="py-3 text-xs text-slate-400 text-center">${noDataMsg}</li>`;
            }
            return;
        }
        const prev = pomecPrevMonth(month);
        const ofMonth = (m, match) => POMEC_RECORDS.filter((r) => pomecMonthOf(r) === m && match(r));
        const isPriced = (r) => r.cost !== null;
        const priced = ofMonth(month, isPriced);
        const change = pomecChange(pomecPerDay(priced, 'cost'), pomecPerDay(ofMonth(prev, isPriced), 'cost'), prev);
        const costTypes = Object.keys(POMEC_TYPES).filter((t) => priced.some((r) => r.utility_type === t));
        const covered = costTypes.map(pomecLabel).join(' + ');
        const scope = `${covered} · ${IS_EN ? 'before tax' : 'sebelum pajak'}`;
        const total = priced.length ? pomecRupiah(pomecSum(priced, 'cost')) : '-';
        const title = `${IS_EN ? 'Utility Cost' : 'Biaya Utilitas'} · ${pomecMonthName(month)}`;
        const set = (id, text, className) => {
            const el = document.getElementById(id);
            if (!el) return;
            el.textContent = text;
            if (className !== undefined) el.className = className;
        };

        set('kpi-pomec-title', title);
        set('kpi-pomec-cost', total);
        set('kpi-pomec-note', covered);
        set('kpi-pomec-trend', change.text, `font-semibold ${change.tone}`);

        set('dash-pomec-title', `POMEC Control · ${pomecMonthName(month)}`);
        set('dash-pomec-cost', total);
        set('dash-pomec-note', scope);
        set('dash-pomec-trend', change.text, `font-semibold ${change.tone}`);
        const list = document.getElementById('dash-pomec-usage');
        if (list) {
            list.innerHTML = Object.keys(POMEC_TYPES).map((t) => {
                const rows = ofMonth(month, (r) => r.utility_type === t);
                const trend = rows.length
                    ? pomecChange(pomecDailyAverage(rows), pomecDailyAverage(ofMonth(prev, (r) => r.utility_type === t)), prev)
                    : { text: '', tone: '' };
                return `<li class="flex items-baseline justify-between gap-3 py-1.5">
                    <span class="inline-flex items-center gap-2 text-slate-600"><span class="w-2 h-2 rounded-full shrink-0" style="background-color:${pomecColor(t)}" aria-hidden="true"></span>${escapeHtml(pomecLabel(t))}</span>
                    <span class="text-right font-mono-num"><span class="font-semibold text-navy">${rows.length ? pomecQty(pomecSum(rows, 'total_usage')) : '-'}</span> ${pomecUnitHtml(t)}<span class="block text-2xs font-semibold ${trend.tone}">${trend.text}</span></span>
                </li>`;
            }).join('');
        }

        set('gm-pomec-title', title);
        set('gm-pomec-note', `${scope} · ${IS_EN ? 'daily' : 'per hari'}`);
        set('gm-pomec-cost', total);
        set('gm-pomec-avg', priced.length ? pomecRupiah(pomecPerDay(priced, 'cost')) : '-');
        set('gm-pomec-trend', change.text, `font-semibold ${change.tone}`);
        set('dash-trend-title', title);
        set('dash-trend-note', `${scope} · ${IS_EN ? 'daily' : 'per hari'}`);
        const hasCostChart = costTypes.length > 0;
        document.getElementById('gm-pomec-empty')?.classList.toggle('hidden', hasCostChart);
        document.getElementById('dash-pomec-empty')?.classList.toggle('hidden', hasCostChart);
        document.getElementById('dash-pomec-trend-chart')?.classList.toggle('hidden', !hasCostChart);
        if (hasCostChart) {
            ['gm-chart-pomec-trend', 'dash-pomec-trend-chart'].forEach((id) => drawPomecCostTrend(document.getElementById(id), month, priced, costTypes, title));
        }
    }

    // Biaya harian per utilitas pada satu bulan (dashboard GM dan HOD).
    function drawPomecCostTrend(canvas, month, priced, costTypes, title) {
        if (!canvas) return;
        const compact = new Intl.NumberFormat(IS_EN ? 'en-GB' : 'id-ID', { notation: 'compact', maximumFractionDigits: 1 });
        // ponytail: pomecDrawChart membaca bulan & tampilan global; dipinjam sebentar (sinkron) untuk bulan terakhir per hari.
        const saved = [pomecMonth, pomecView];
        [pomecMonth, pomecView] = [month, 'day'];
        try {
            pomecDrawChart(
                canvas,
                costTypes.map((t) => ({ label: pomecLabel(t), rows: priced.filter((r) => r.utility_type === t), key: 'cost', color: pomecColor(t) })),
                { name: title, format: (v, short) => (short ? `Rp ${compact.format(v)}` : pomecRupiah(v)), legend: true, axis: 'Rp', free: false, simple: canvas.id === 'gm-chart-pomec-trend', large: canvas.id === 'gm-chart-pomec-trend' },
            );
        } finally {
            [pomecMonth, pomecView] = saved;
        }
    }

    // Dashboard HOD/staf: kalender kelengkapan input per utilitas x tanggal.
    let dashCalMonth = '';
    function renderDashCalendar() {
        const grid = document.getElementById('dash-cal-grid');
        if (!grid) return;
        const today = formatWitaIsoDate(new Date());
        const hasWastage = !!document.getElementById('wastage-root');
        const sources = [
            ...(hasPomec() ? Object.keys(POMEC_TYPES).map((t) => ({ key: t, label: pomecLabel(t), color: pomecColor(t), rows: POMEC_RECORDS.filter((r) => r.utility_type === t) })) : []),
            ...(hasWastage ? [{ key: 'wastage', label: 'Wastage', color: '#E11D48', rows: WASTAGE_RECORDS }] : []),
        ];
        const months = [...new Set([...sources.flatMap((src) => src.rows.map(pomecMonthOf)), today.slice(0, 7)])].sort();
        if (!months.includes(dashCalMonth)) dashCalMonth = today.slice(0, 7);
        const idx = months.indexOf(dashCalMonth);
        document.querySelectorAll('[data-dash-cal]').forEach((btn) => {
            const next = months[idx + Number(btn.dataset.dashCal)];
            btn.disabled = !next;
            btn.onclick = () => { dashCalMonth = next; renderDashCalendar(); };
        });
        document.getElementById('dash-cal-month').textContent = pomecMonthName(dashCalMonth);

        const [y, m] = dashCalMonth.split('-').map(Number);
        const days = new Date(y, m, 0).getDate();
        const filled = new Set(sources.flatMap((src) => src.rows.filter((r) => pomecMonthOf(r) === dashCalMonth)
            .map((r) => `${src.key}|${formatWitaIsoDate(r.reading_date)}`)));
        const dateOf = (d) => `${dashCalMonth}-${String(d).padStart(2, '0')}`;
        const dayLabel = (iso) => formatWitaDateLabel(iso, IS_EN);
        const nums = Array.from({ length: days }, (_, i) => i + 1);
        const passed = nums.filter((d) => dateOf(d) <= today).length;

        grid.style.gridTemplateColumns = `5.75rem repeat(${days}, minmax(0, 1fr)) 2.75rem`;
        const header = '<span></span>' + nums.map((d) => `<span class="text-center font-mono-num text-2xs ${dateOf(d) === today ? 'font-bold text-navy' : 'text-slate-400'}">${d}</span>`).join('')
            + `<span class="text-right text-slate-400">${IS_EN ? 'Days' : 'Hari'}</span>`;
        const rows = sources.map(({ key: t, label, color }) => {
            let done = 0;
            const cells = nums.map((d) => {
                const iso = dateOf(d);
                const has = filled.has(`${t}|${iso}`);
                if (has && iso <= today) done += 1;
                const state = has ? 'filled' : (iso <= today ? 'missing' : 'future');
                const cls = { filled: 'bg-emerald-500 hover:bg-emerald-600', missing: 'border border-rose-300 bg-rose-50 hover:bg-rose-100', future: 'bg-slate-100' }[state];
                const text = { filled: IS_EN ? 'filled' : 'terisi', missing: IS_EN ? 'not filled yet' : 'belum diisi', future: IS_EN ? 'upcoming' : 'belum waktunya' }[state];
                return `<button type="button" data-cal-type="${t}" ${state === 'future' ? 'disabled' : ''} title="${escapeHtml(`${label} · ${dayLabel(iso)} · ${text}`)}" aria-label="${escapeHtml(`${label} ${dayLabel(iso)} ${text}`)}" class="h-6 rounded-[3px] transition ${cls} ${state === 'future' ? 'cursor-default' : 'cursor-pointer'} ${iso === today ? 'ring-2 ring-navy/40' : ''}"></button>`;
            }).join('');
            const full = passed > 0 && done >= passed;
            return `<span class="inline-flex items-center gap-1.5 min-w-0 text-xs text-slate-600"><span class="w-2 h-2 rounded-full shrink-0" style="background-color:${color}" aria-hidden="true"></span><span class="truncate">${escapeHtml(label)}</span></span>`
                + cells
                + `<span class="text-right font-mono-num text-2xs font-semibold ${full ? 'text-emerald-700' : 'text-navy'}">${done}/${passed}</span>`;
        }).join('');
        grid.innerHTML = header + rows;

        // Ringkasan: tanggal yang terlewat sampai hari ini, per utilitas.
        const summary = document.getElementById('dash-cal-summary');
        if (summary) {
            const gaps = sources.map((src) => [src.label, nums.filter((d) => dateOf(d) <= today && !filled.has(`${src.key}|${dateOf(d)}`))]).filter(([, list]) => list.length);
            const short = (list) => (list.length > 8 ? `${list.slice(0, 8).join(', ')} +${list.length - 8}` : list.join(', '));
            summary.innerHTML = !passed
                ? `<p class="text-slate-500">${IS_EN ? 'This month has not started yet.' : 'Bulan ini belum berjalan.'}</p>`
                : (gaps.length
                    ? `<p class="font-semibold text-navy">${IS_EN ? 'Dates not filled yet' : 'Tanggal yang belum diisi'}</p>` + gaps.map(([label, list]) => `<p class="flex items-baseline gap-2"><span class="w-24 shrink-0 text-slate-600">${escapeHtml(label)}</span><span class="font-mono-num text-crimson-dark">${escapeHtml(short(list))}</span></p>`).join('')
                    : `<p class="inline-flex items-center gap-2 font-semibold text-emerald-700"><span class="w-2 h-2 rounded-full bg-emerald-500" aria-hidden="true"></span>${IS_EN ? `Everything is filled up to ${dayLabel(today < dateOf(days) ? today : dateOf(days))}.` : `Semua data sudah terisi sampai ${dayLabel(today < dateOf(days) ? today : dateOf(days))}.`}</p>`);
        }
        grid.querySelectorAll('[data-cal-type]:not([disabled])').forEach((btn) => btn.addEventListener('click', () => {
            const type = btn.dataset.calType;
            goToTab(type === 'wastage' ? 'wastage' : 'pomec', { calendar: { type, month: dashCalMonth } });
        }));
    }

    // Tahap di Alur Laporan membuka tab Kontrol modul departemen (hanya bisa diklik bila punya modul).
    window.openStatusList = function (status) {
        let target = null;
        if (boot.accessibleDepts?.length === 1 && boot.accessibleDepts[0].code === 'FIN') target = 'receiving';
        else if (onlyModuleTab() === 'wastage') target = 'wastage';
        else if (engOnly()) target = 'pomec';
        if (target && target !== boot.activeTab) return goToTab(target, { statusList: status });
        if (boot.accessibleDepts?.length === 1 && boot.accessibleDepts[0].code === 'FIN') {
            rcvStatus = status;
            rcvTab = 'control';
            window.switchWorkspaceTab('receiving');
            renderReceiving();
            setTimeout(() => document.getElementById('receiving-reports-title')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 60);
            return;
        }
        if (onlyModuleTab() === 'wastage') {
            wstStatus = status;
            wstTab = 'control';
            window.switchWorkspaceTab('wastage');
            renderWastage();
            setTimeout(() => document.getElementById('wastage-reports-title')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 60);
            return;
        }
        if (!engOnly()) return;
        pomecReportStatus = status;
        pomecType = 'control';
        window.switchWorkspaceTab('pomec');
        renderPomec();
        renderPomecImports();
        setTimeout(() => document.getElementById('pomec-reports-title')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 60);
    };

    // Menu Export mengikuti tab ('all' = semua utilitas) dan bulan yang sedang dilihat.
    function setPomecExport(type, month) {
        ['excel', 'pdf'].forEach((format) => {
            const link = document.getElementById(`pomec-export-${format}`);
            link.href = link.dataset.href.replace('__type__', type) + (month ? `?period_month=${month}` : '');
        });
    }

    // Tab Perbandingan: dua bulan pilihan, semua utilitas berdampingan. Perubahan dihitung per hari tercatat.
    function renderPomecCompare(months) {
        if (!months.includes(pomecCmpA)) pomecCmpA = pomecMonth || months[0] || '';
        if (!months.includes(pomecCmpB) || pomecCmpB === pomecCmpA) {
            const prev = pomecPrevMonth(pomecCmpA || '2000-02');
            pomecCmpB = months.includes(prev) ? prev : (months.find((m) => m !== pomecCmpA) || '');
        }
        const options = months.length
            ? months.map((m) => `<option value="${m}">${escapeHtml(pomecMonthName(m))}</option>`).join('')
            : `<option value="">${IS_EN ? 'No data yet' : 'Belum ada data'}</option>`;
        [['a', pomecCmpA], ['b', pomecCmpB]].forEach(([side, value]) => {
            const select = document.getElementById(`pomec-cmp-${side}`);
            select.innerHTML = options;
            select.value = value;
            select.disabled = months.length === 0;
        });
        const nameA = pomecCmpA ? pomecMonthName(pomecCmpA) : '—';
        const nameB = pomecCmpB ? pomecMonthName(pomecCmpB) : '—';
        // Export dari tab ini: semua utilitas untuk bulan pertama.
        setPomecExport('all', pomecCmpA);
        document.getElementById('pomec-cmp-title').textContent = months.length
            ? `${IS_EN ? 'Monthly Comparison' : 'Perbandingan Bulanan'} · ${nameA} vs ${nameB}`
            : (IS_EN ? 'Monthly Comparison' : 'Perbandingan Bulanan');
        document.getElementById('pomec-cmp-head-a').textContent = nameA;
        document.getElementById('pomec-cmp-head-b').textContent = nameB;

        const rowsOf = (month, type) => POMEC_RECORDS.filter((r) => pomecMonthOf(r) === month && r.utility_type === type);
        const pricedOf = (month) => POMEC_RECORDS.filter((r) => pomecMonthOf(r) === month && r.cost !== null);
        const pricedA = pricedOf(pomecCmpA);
        const pricedB = pricedOf(pomecCmpB);
        const costChange = pomecChange(pomecPerDay(pricedA, 'cost'), pomecPerDay(pricedB, 'cost'), pomecCmpB);
        const kpi = (label, value, hint, tone = 'text-navy') => `<div>
            <dt class="text-2xs text-slate-500">${label}</dt>
            <dd class="text-2xl font-heading font-extrabold font-mono-num ${tone}">${value}</dd>
            <dd class="text-2xs text-slate-500">${hint}</dd>
        </div>`;
        const perDayText = IS_EN ? 'day' : 'hari';
        const costHint = (priced) => (priced.length
            ? `${IS_EN ? 'Avg' : 'Rata-rata'} ${pomecRupiah(pomecPerDay(priced, 'cost'))}/${perDayText}`
            : (IS_EN ? 'No cost data' : 'Belum ada data biaya'));
        const costLabel = IS_EN ? 'Utility cost' : 'Biaya utilitas';
        document.getElementById('pomec-cmp-kpis').innerHTML = [
            kpi(`${costLabel} · ${escapeHtml(nameA)}`, pricedA.length ? pomecRupiah(pomecSum(pricedA, 'cost')) : '-', costHint(pricedA)),
            kpi(`${costLabel} · ${escapeHtml(nameB)}`, pricedB.length ? pomecRupiah(pomecSum(pricedB, 'cost')) : '-', costHint(pricedB)),
            kpi(IS_EN ? 'Cost change per day' : 'Perubahan biaya per hari', escapeHtml(costChange.text || '-'), IS_EN ? 'Electricity + Water, before tax' : 'Listrik + Air, sebelum pajak', costChange.tone || 'text-slate-400'),
        ].join('');

        // Tabel: pemakaian (satuan utilitas) dan biaya (Rp) per bulan, lalu perubahan rata-rata per hari.
        // Utilitas dengan lebih dari satu meter (dan listrik: LWBP/WBP) bisa dibuka untuk rinciannya.
        const cell = (rows, type, small = false) => {
            if (!rows.length) return '<span class="text-slate-300">—</span>';
            const cost = rows.some((r) => r.cost !== null) ? `<div class="text-2xs text-slate-500">${pomecRupiah(pomecSum(rows, 'cost'))}</div>` : '';
            return `<div><span class="${small ? 'font-medium text-slate-600' : 'font-semibold text-navy'}">${pomecQty(pomecSum(rows, 'total_usage'))}</span> ${pomecUnitHtml(type)}</div>
                <div class="text-2xs text-slate-500">${pomecQty(pomecDailyAverage(rows))} ${escapeHtml(pomecUnit(type))}/${perDayText}</div>${cost}`;
        };
        // "▲ 3,2% vs Okt 2026" cukup jadi "▲ 3,2%": nama bulan sudah ada di kepala kolom.
        const pct = (change) => escapeHtml(change.text.replace(/ vs .*/, '') || '-');
        const changeCell = (a, b, type) => {
            const usage = pomecChange(pomecDailyAverage(a), pomecDailyAverage(b), pomecCmpB);
            const hasCost = a.some((r) => r.cost !== null) || b.some((r) => r.cost !== null);
            const cost = hasCost ? pomecChange(pomecPerDay(a.filter((r) => r.cost !== null), 'cost'), pomecPerDay(b.filter((r) => r.cost !== null), 'cost'), pomecCmpB) : null;
            return `<div class="font-semibold ${usage.tone}">${pct(usage)} <span class="font-normal text-2xs text-slate-500">${IS_EN ? 'consumption' : 'pemakaian'}</span></div>
                ${cost ? `<div class="font-semibold ${cost.tone}">${pct(cost)} <span class="font-normal text-2xs text-slate-500">${IS_EN ? 'cost' : 'biaya'}</span></div>` : ''}`;
        };
        const share = (rows) => {
            const total = pomecSum(rows, 'lwbp_value') + pomecSum(rows, 'wbp_value');
            if (!total) return '<span class="text-slate-300">—</span>';
            const wbp = Math.round((pomecSum(rows, 'wbp_value') / total) * 100);
            return `<span class="text-slate-600">LWBP ${100 - wbp}% · WBP ${wbp}%</span>`;
        };
        document.getElementById('pomec-cmp-rows').innerHTML = Object.keys(POMEC_TYPES).map((type) => {
            const a = rowsOf(pomecCmpA, type);
            const b = rowsOf(pomecCmpB, type);
            const meters = [...new Set([...a, ...b].map((r) => r.meter_name))].sort();
            const expandable = meters.length > 1 || type === 'electricity';
            const open = expandable && pomecCmpOpen.has(type);
            const toggle = expandable
                ? `<button type="button" data-cmp-expand="${type}" aria-expanded="${open}" aria-label="${IS_EN ? 'Show details' : 'Tampilkan rincian'} ${escapeHtml(pomecLabel(type))}" class="p-0.5 rounded text-slate-400 hover:text-navy cursor-pointer"><svg class="w-3.5 h-3.5 transition ${open ? 'rotate-90' : ''}" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg></button>`
                : '<span class="w-[18px]"></span>';
            const main = `<tr>
                <td class="py-3 px-5 font-semibold text-navy whitespace-nowrap"><span class="inline-flex items-center gap-2">${toggle}<span class="w-2 h-2 rounded-full" style="background-color:${pomecColor(type)}" aria-hidden="true"></span>${escapeHtml(pomecLabel(type))}</span></td>
                <td class="py-3 px-5 text-right font-mono-num">${cell(a, type)}</td>
                <td class="py-3 px-5 text-right font-mono-num">${cell(b, type)}</td>
                <td class="py-3 px-5 text-right font-mono-num">${changeCell(a, b, type)}</td>
            </tr>`;
            if (!open) return main;
            const sub = (label, cellA, cellB, change) => `<tr class="bg-slate-50/60 dark:bg-white/[0.02]">
                <td class="py-2 px-5 pl-14 text-slate-600 whitespace-nowrap">${label}</td>
                <td class="py-2 px-5 text-right font-mono-num">${cellA}</td>
                <td class="py-2 px-5 text-right font-mono-num">${cellB}</td>
                <td class="py-2 px-5 text-right font-mono-num">${change}</td>
            </tr>`;
            const meterRows = meters.length > 1 ? meters.map((name) => {
                const ma = a.filter((r) => r.meter_name === name);
                const mb = b.filter((r) => r.meter_name === name);
                return sub(escapeHtml(name), cell(ma, type, true), cell(mb, type, true), changeCell(ma, mb, type));
            }).join('') : '';
            const peak = type === 'electricity' ? sub(IS_EN ? 'Off-peak / peak share' : 'Porsi LWBP / WBP', share(a), share(b), '') : '';
            return main + meterRows + peak;
        }).join('');

        // Grafik: rata-rata biaya per hari, dua batang per utilitas (bulan A tegas, bulan B pudar).
        const canvas = document.getElementById('pomec-cmp-chart');
        const costTypes = Object.keys(POMEC_TYPES).filter((t) => POMEC_TYPES[t].cost);
        const compact = new Intl.NumberFormat(IS_EN ? 'en-GB' : 'id-ID', { notation: 'compact', maximumFractionDigits: 1 });
        const perDay = (month, type) => {
            const rows = rowsOf(month, type).filter((r) => r.cost !== null);
            return rows.length ? Math.round(pomecPerDay(rows, 'cost')) : null;
        };
        const hasCmpCostData = costTypes.some((t) => perDay(pomecCmpA, t) !== null || perDay(pomecCmpB, t) !== null);
        setChartEmpty(canvas, !hasCmpCostData, IS_EN ? 'No utility cost data to compare yet.' : 'Belum ada data biaya utilitas untuk dibandingkan.');
        if (hasCmpCostData) {
            destroyChart(canvas);
            makeChart(canvas, {
                type: 'bar',
                data: {
                    labels: costTypes.map(pomecLabel),
                    datasets: [
                        { label: nameA, data: costTypes.map((t) => perDay(pomecCmpA, t)), backgroundColor: isDarkTheme() ? '#38BDF8' : '#1E6B7B', maxBarThickness: 56, borderWidth: 0 },
                        { label: nameB, data: costTypes.map((t) => perDay(pomecCmpB, t)), backgroundColor: '#94A3B8', maxBarThickness: 56, borderWidth: 0 },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    layout: { padding: { top: 6, right: 10 } },
                    plugins: {
                        legend: { position: 'top', align: 'end', labels: { boxWidth: 8, boxHeight: 8, usePointStyle: true, font: { size: 11, weight: '600' } } },
                        tooltip: { callbacks: { label: (item) => `${item.dataset.label}: ${pomecRupiah(item.raw)}/${perDayText}` } },
                    },
                    scales: {
                        x: { grid: { display: false }, border: { display: false }, ticks: { font: { size: 11, weight: '600' } } },
                        y: {
                            beginAtZero: true,
                            grace: '10%',
                            grid: { color: chartGridColor() },
                            border: { display: false },
                            title: { display: true, text: 'Rp', font: { size: 11, weight: '600' } },
                            ticks: { font: { size: 11 }, callback: (v) => `Rp ${compact.format(v)}` },
                        },
                    },
                },
            });
        }

        renderPomecCompareSummary(nameA, nameB);
        renderPomecCompareMonthly(nameA, nameB);
        renderPomecCompareDaily(nameA, nameB);
    }

    // Tren antarbulan untuk utilitas & ukuran terpilih; bulan A dan B diberi angka. Klik bulan = jadikan bulan pertama.
    function renderPomecCompareMonthly(nameA, nameB) {
        const canvas = document.getElementById('pomec-cmp-monthly');
        const type = pomecCmpType;
        const isCost = pomecCmpMetric === 'cost' && Boolean(POMEC_TYPES[type].cost);
        const rows = POMEC_RECORDS.filter((r) => r.utility_type === type && (!isCost || r.cost !== null));
        const shades = pomecShades(type) || [pomecColor(type)];
        // Listrik: LWBP vs WBP, sama dengan tab Listrik.
        const split = isCost ? ['lwbp_cost', 'wbp_cost'] : ['lwbp_value', 'wbp_value'];
        const hasSplit = type === 'electricity' && (!isCost || rows.some((r) => r.lwbp_cost !== null && r.lwbp_cost !== undefined));
        const series = hasSplit
            ? [{ label: 'LWBP', rows, key: split[0], color: shades[0] }, { label: 'WBP', rows, key: split[1], color: shades[1] }]
            : [{ label: pomecLabel(type), rows, key: isCost ? 'cost' : 'total_usage', color: pomecColor(type) }];
        const unit = isCost ? 'Rp' : pomecUnit(type);
        const compact = new Intl.NumberFormat(IS_EN ? 'en-GB' : 'id-ID', { notation: 'compact', maximumFractionDigits: 1 });
        document.getElementById('pomec-cmp-monthly-note').textContent = `${pomecLabel(type)} · ${isCost ? (IS_EN ? 'cost before tax (IDR)' : 'biaya sebelum pajak (Rp)') : `${IS_EN ? 'consumption' : 'pemakaian'} (${unit})`} · A = ${nameA}, B = ${nameB} · ${IS_EN ? 'click a month to make it the first month' : 'klik bulan untuk menjadikannya bulan pertama'}`;
        setChartEmpty(canvas, rows.length === 0, IS_EN ? 'No monthly data for this utility yet.' : 'Belum ada data bulanan untuk utilitas ini.');
        if (!rows.length) return;
        // ponytail: pomecDrawChart membaca tampilan global; dipinjam sebentar (sinkron) sebagai 'month'.
        const saved = pomecView;
        pomecView = 'month';
        try {
            pomecDrawChart(canvas, series, {
                name: `${pomecPeriod('month')}: ${pomecLabel(type)}`,
                format: isCost ? (v, short) => (short ? `Rp ${compact.format(v)}` : pomecRupiah(v)) : (v, short) => (short ? pomecQty(v) : `${pomecQty(v)} ${unit}`),
                axis: unit,
                legend: hasSplit,
                free: false,
                // Bulan yang sedang dibandingkan ditandai A/B di labelnya; angka tetap ada di semua bulan.
                highlight: new Map([[pomecCmpA, 'A'], [pomecCmpB, 'B']]),
                onPick: (bucket) => {
                    if (!bucket || bucket.key === pomecCmpA) return;
                    if (bucket.key === pomecCmpB) pomecCmpB = pomecCmpA;
                    pomecCmpA = bucket.key;
                    renderPomec();
                },
            });
        } finally {
            pomecView = saved;
        }
    }

    // Ringkasan otomatis dalam kalimat: selisih biaya per hari, utilitas paling naik/turun, tanggal dengan selisih biaya terbesar.
    function renderPomecCompareSummary(nameA, nameB) {
        const box = document.getElementById('pomec-cmp-summary');
        const ofMonth = (month, match) => POMEC_RECORDS.filter((r) => pomecMonthOf(r) === month && match(r));
        if (!pomecCmpA && !pomecCmpB) {
            box.textContent = IS_EN ? 'No POMEC data recorded yet to compare.' : 'Belum ada data POMEC untuk dibandingkan.';
            return;
        }
        if (!ofMonth(pomecCmpB, () => true).length) {
            box.textContent = pomecCmpB
                ? (IS_EN ? `No data in ${nameB} to compare with yet.` : `Belum ada data di ${nameB} untuk dibandingkan.`)
                : (IS_EN ? 'At least two months of data are needed to compare.' : 'Minimal dua bulan data diperlukan untuk perbandingan.');
            return;
        }
        const sentences = [];
        const isPriced = (r) => r.cost !== null;
        const costA = pomecPerDay(ofMonth(pomecCmpA, isPriced), 'cost');
        const costB = pomecPerDay(ofMonth(pomecCmpB, isPriced), 'cost');
        if (costA && costB) {
            const diff = costA - costB;
            const rate = Math.round((Math.abs(diff) / costB) * 1000) / 10;
            sentences.push(IS_EN
                ? `Compared with ${nameB}, utility cost per day is ${diff > 0 ? 'up' : 'down'} ${pomecRupiah(Math.abs(diff))} (${pomecQty(rate)}%).`
                : `Dibanding ${nameB}, biaya utilitas per hari ${diff > 0 ? 'naik' : 'turun'} ${pomecRupiah(Math.abs(diff))} (${pomecQty(rate)}%).`);
        }

        // Perubahan pemakaian per hari tiap utilitas; disebut yang paling naik dan paling turun.
        const changes = Object.keys(POMEC_TYPES).map((type) => {
            const a = pomecDailyAverage(ofMonth(pomecCmpA, (r) => r.utility_type === type));
            const b = pomecDailyAverage(ofMonth(pomecCmpB, (r) => r.utility_type === type));
            return { type, pct: a && b ? Math.round(((a - b) / b) * 1000) / 10 : null };
        }).filter((c) => c.pct !== null).sort((x, y) => y.pct - x.pct);
        const up = changes.find((c) => c.pct > 0);
        const down = [...changes].reverse().find((c) => c.pct < 0);
        if (up) sentences.push(IS_EN ? `Largest increase: ${pomecLabel(up.type)} consumption +${pomecQty(up.pct)}% per day.` : `Kenaikan terbesar: pemakaian ${pomecLabel(up.type)} +${pomecQty(up.pct)}% per hari.`);
        if (down) sentences.push(IS_EN ? `Largest decrease: ${pomecLabel(down.type)} ${pomecQty(down.pct)}% per day.` : `Penurunan terbesar: ${pomecLabel(down.type)} ${pomecQty(down.pct)}% per hari.`);

        // Tanggal dengan selisih biaya (listrik + air) terbesar antara kedua bulan.
        const byDay = (month) => ofMonth(month, isPriced).reduce((sums, r) => {
            const day = Number(formatWitaIsoDate(r.reading_date).slice(8));
            sums[day] = (sums[day] || 0) + Number(r.cost || 0);
            return sums;
        }, {});
        const dayA = byDay(pomecCmpA);
        const dayB = byDay(pomecCmpB);
        const widest = Object.keys(dayA).filter((d) => d in dayB)
            .reduce((best, d) => (Math.abs(dayA[d] - dayB[d]) > Math.abs(best ? dayA[best] - dayB[best] : -1) ? d : best), null);
        if (widest) {
            sentences.push(IS_EN
                ? `Widest daily cost gap on day ${widest}: ${pomecRupiah(dayA[widest])} vs ${pomecRupiah(dayB[widest])}.`
                : `Selisih biaya harian terbesar di tanggal ${widest}: ${pomecRupiah(dayA[widest])} vs ${pomecRupiah(dayB[widest])}.`);
        }
        box.textContent = sentences.join(' ') || (IS_EN ? 'No notable change.' : 'Tidak ada perubahan yang menonjol.');
    }

    // Per tanggal untuk satu utilitas: batang = bulan A, garis = bulan B; tooltip menyebut selisihnya.
    function renderPomecCompareDaily(nameA, nameB) {
        const type = pomecCmpType;
        const hasCost = Boolean(POMEC_TYPES[type].cost);
        if (!hasCost) pomecCmpMetric = 'usage';
        const isCost = pomecCmpMetric === 'cost';
        document.querySelectorAll('[data-cmp-type]').forEach((btn) => btn.setAttribute('aria-pressed', btn.dataset.cmpType === type ? 'true' : 'false'));
        document.querySelectorAll('[data-cmp-metric]').forEach((btn) => btn.setAttribute('aria-pressed', btn.dataset.cmpMetric === pomecCmpMetric ? 'true' : 'false'));
        document.getElementById('pomec-cmp-metric').classList.toggle('hidden', !hasCost);

        const key = isCost ? 'cost' : 'total_usage';
        const unit = isCost ? 'Rp' : pomecUnit(type);
        const byDay = (month) => POMEC_RECORDS
            .filter((r) => pomecMonthOf(r) === month && r.utility_type === type && (!isCost || r.cost !== null))
            .reduce((sums, r) => {
                const day = Number(formatWitaIsoDate(r.reading_date).slice(8));
                sums[day] = (sums[day] || 0) + Number(r[key] || 0);
                return sums;
            }, {});
        const daysIn = (month) => {
            const [y, m] = (month || '2000-01').split('-').map(Number);
            return new Date(y, m, 0).getDate();
        };
        const sumA = byDay(pomecCmpA);
        const sumB = byDay(pomecCmpB);
        const labels = Array.from({ length: Math.max(daysIn(pomecCmpA), daysIn(pomecCmpB)) }, (_, i) => i + 1);
        const series = (sums) => labels.map((d) => (d in sums ? Number(sums[d].toFixed(2)) : null));
        document.getElementById('pomec-cmp-daily-note').textContent = `${pomecLabel(type)} · ${isCost ? (IS_EN ? 'cost before tax (IDR)' : 'biaya sebelum pajak (Rp)') : `${IS_EN ? 'consumption' : 'pemakaian'} (${unit})`} · ${IS_EN ? 'bars' : 'batang'}: ${nameA}, ${IS_EN ? 'line' : 'garis'}: ${nameB}`;

        const compact = new Intl.NumberFormat(IS_EN ? 'en-GB' : 'id-ID', { notation: 'compact', maximumFractionDigits: 1 });
        const format = isCost ? (v) => pomecRupiah(v) : (v) => `${pomecQty(v)} ${unit}`;
        const muted = isDarkTheme() ? '#CBD5E1' : '#64748B';
        const canvas = document.getElementById('pomec-cmp-daily');
        canvas.setAttribute('aria-label', document.getElementById('pomec-cmp-daily-note').textContent);
        const hasDailyData = Object.keys(sumA).length > 0 || Object.keys(sumB).length > 0;
        setChartEmpty(canvas, !hasDailyData, IS_EN ? 'No daily readings to compare yet.' : 'Belum ada data harian untuk dibandingkan.');
        if (!hasDailyData) return;
        destroyChart(canvas);
        makeChart(canvas, {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    { label: nameA, data: series(sumA), backgroundColor: pomecColor(type), maxBarThickness: 22, borderWidth: 0 },
                    { type: 'line', label: nameB, data: series(sumB), borderColor: muted, backgroundColor: muted, borderWidth: 2, pointRadius: 2, pointHoverRadius: 4, tension: 0.3, spanGaps: true, order: -1 },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                layout: { padding: { top: 6, right: 10 } },
                plugins: {
                    // Legend selalu bulan A dulu, walau garis bulan B digambar di depan.
                    legend: { position: 'top', align: 'end', labels: { boxWidth: 8, boxHeight: 8, usePointStyle: true, font: { size: 11, weight: '600' }, sort: (x, y) => x.datasetIndex - y.datasetIndex } },
                    tooltip: {
                        footerColor: '#CBD5E1',
                        callbacks: {
                            title: (items) => (items.length ? `${IS_EN ? 'Day' : 'Tanggal'} ${items[0].label}` : ''),
                            label: (item) => `${item.dataset.label}: ${item.raw === null ? '-' : format(item.raw)}`,
                            footer: (items) => {
                                const [a, b] = [items.find((i) => i.datasetIndex === 0)?.raw, items.find((i) => i.datasetIndex === 1)?.raw];
                                if (a == null || b == null || !b) return '';
                                const diff = a - b;
                                const rate = Math.round((diff / b) * 1000) / 10;
                                return `${IS_EN ? 'Difference' : 'Selisih'}: ${diff > 0 ? '+' : diff < 0 ? '−' : ''}${format(Math.abs(diff))} (${rate > 0 ? '▲' : rate < 0 ? '▼' : '='} ${pomecQty(Math.abs(rate))}%)`;
                            },
                        },
                    },
                },
                scales: {
                    x: { grid: { display: false }, border: { display: false }, ticks: { font: { size: 11 }, maxRotation: 0, autoSkipPadding: 8 } },
                    y: {
                        beginAtZero: true,
                        grace: '10%',
                        grid: { color: chartGridColor() },
                        border: { display: false },
                        title: { display: true, text: unit, font: { size: 11, weight: '600' } },
                        ticks: { font: { size: 11 }, maxTicksLimit: 6, callback: (v) => (isCost ? `Rp ${compact.format(v)}` : pomecQty(v)) },
                    },
                },
            },
        });
    }

    // Tab Kontrol menampilkan input data dan daftar laporan; tab lain menampilkan filter dan grafik.
    function showModuleControl(root, isControl) {
        root.querySelectorAll('[data-module-control]').forEach((el) => el.classList.toggle('hidden', !isControl));
        root.querySelectorAll('[data-module-data]').forEach((el) => el.classList.toggle('hidden', isControl));
    }

    function renderPomec() {
        renderDashCalendar();
        renderPomecSummaries();
        if (!pomecRoot) return;
        renderPomecFreshness();
        // Staf input: tanpa grafik dan analisis, cukup status pembaruan dan laporannya.
        if (pomecRoot.dataset.inputOnly === '1') {
            renderPomecImports();
            return;
        }
        const months = pomecMonths();
        if (!months.includes(pomecMonth)) pomecMonth = pomecDefaultMonth();

        const select = document.getElementById('pomec-month-filter');
        renderMonthPicker(select, months, pomecMonth);

        const monthRecords = POMEC_RECORDS.filter((r) => pomecMonthOf(r) === pomecMonth);
        const [year, monthNo] = (pomecMonth || '0-0').split('-').map(Number);
        const daysInMonth = new Date(year, monthNo, 0).getDate();
        document.querySelectorAll('.pomec-tab').forEach((tab) => {
            tab.setAttribute('aria-pressed', tab.dataset.pomecOpen === pomecType ? 'true' : 'false');
        });

        document.querySelectorAll('[data-pomec-view]').forEach((btn) => {
            btn.setAttribute('aria-pressed', btn.dataset.pomecView === pomecView ? 'true' : 'false');
        });
        document.querySelectorAll('[data-pomec-chart]').forEach((btn) => btn.setAttribute('aria-pressed', btn.dataset.pomecChart === pomecChartType ? 'true' : 'false'));
        // Validasi untuk tab aktif: grafik mana yang tidak bisa memakai jenis terpilih, dan alasannya.
        const singleSeries = ['gas', 'solar'].includes(pomecType) || (pomecType === 'water' && pomecMeter);
        const pieReason = IS_EN ? 'Pie/Doughnut needs at least 2 series' : 'Pie/Donat butuh minimal 2 seri';
        const warnings = [];
        if (['pie', 'doughnut'].includes(pomecChartType)) {
            if (pomecType === 'all') warnings.push(IS_EN ? 'Consumption cards have 1 series each — they stay Column.' : 'Kartu pemakaian per utilitas hanya 1 seri — tetap Kolom.');
            if (singleSeries) warnings.push(IS_EN ? 'The chart on this tab has 1 series — shown as Column.' : 'Grafik di tab ini hanya 1 seri — ditampilkan sebagai Kolom.');
        }
        if (['line', 'area'].includes(pomecChartType) && pomecType !== 'compare') {
            warnings.push(IS_EN ? 'Share charts (composition) are shown as Column.' : 'Grafik porsi (komposisi) ditampilkan sebagai Kolom.');
        }
        const warningBox = document.getElementById('pomec-chart-warning');
        warningBox.textContent = warnings.join(' ');
        warningBox.classList.toggle('hidden', !warnings.length);
        document.querySelectorAll('[data-pomec-chart="pie"], [data-pomec-chart="doughnut"]').forEach((btn) => {
            btn.title = singleSeries ? `${pieReason} — ${IS_EN ? 'this tab has 1 series' : 'tab ini hanya punya 1 seri'}` : '';
        });
        document.querySelectorAll('[data-pomec-stack]').forEach((btn) => {
            btn.setAttribute('aria-pressed', (btn.dataset.pomecStack === 'stack') === pomecStacked ? 'true' : 'false');
            btn.disabled = ['line', 'pie', 'doughnut'].includes(pomecChartType);
        });

        const isCompare = pomecType === 'compare';
        setPomecExport(pomecType, pomecMonth);
        const showAll = pomecType === 'all';
        // Baris filter berisi kontrol periode milik tab aktif: bulan + "Grafik per", atau dua bulan di Perbandingan.
        document.querySelectorAll('[data-pomec-period]').forEach((el) => el.classList.toggle('hidden', isCompare));
        document.querySelectorAll('[data-pomec-compare]').forEach((el) => el.classList.toggle('hidden', !isCompare));
        document.getElementById('pomec-compare-view').classList.toggle('hidden', !isCompare);
        document.getElementById('pomec-overview').classList.toggle('hidden', !showAll);
        document.getElementById('pomec-detail').classList.toggle('hidden', !POMEC_TYPES[pomecType]);
        showModuleControl(pomecRoot, pomecType === 'control');
        if (pomecType === 'control') return;
        if (isCompare) {
            renderPomecCompare(months);
            return;
        }
        if (showAll) {
            renderPomecOverview(monthRecords, daysInMonth);
            return;
        }

        const typeRows = monthRecords.filter((r) => r.utility_type === pomecType);
        const meterNames = [...new Set(typeRows.map((r) => r.meter_name))].sort();
        if (pomecMeter && !meterNames.includes(pomecMeter)) pomecMeter = '';
        renderPomecDetailControls(meterNames);
        // Data bulan berjalan sampai tanggal terakhir yang diimpor; meter terpilih; biaya listrik + PPJ bila aktif.
        const rows = pomecWithPpj(typeRows.filter(pomecMeterOf));
        document.getElementById('pomec-detail-title').textContent = `${pomecLabel(pomecType)}${pomecMeter ? ` · ${pomecMeter}` : ''} · ${pomecMonthName(pomecMonth)}`;
        // Satu baris yang menjelaskan satuan: pemakaian per utilitas, dan dasar biayanya.
        const costNote = pomecPpjOn()
            ? (IS_EN ? ` · cost in IDR incl. ${pomecPpjText} (rate from the PLN file)` : ` · biaya dalam Rp termasuk ${pomecPpjText} (tarif dari file PLN)`)
            : (IS_EN ? ' · cost in IDR before tax' : ' · biaya dalam Rp sebelum pajak');
        document.getElementById('pomec-detail-note').textContent = `${IS_EN ? 'Consumption in' : 'Pemakaian dalam'} ${pomecUnit(pomecType)}`
            + (POMEC_TYPES[pomecType].cost ? costNote : (IS_EN ? ' · no price in source file' : ' · tanpa harga di file sumber'));

        renderPomecStats(rows, typeRows);
        renderPomecRows();
        renderPomecChart(rows);
    }

    // Tabel rincian harian (TanStack): satuan di kepala kolom, kolom meter/biaya hanya bila relevan.
    let pomecRecordsTable;
    let pomecRecordsKey = '';
    let pomecMultiMeter = false;
    const dash = '<span class="text-slate-300">—</span>';

    function renderPomecRows() {
        pomecRecordsTable ??= createDataTable({
            tableId: 'pomec-records-table',
            pagerId: 'pomec-pagination',
            sorting: [{ id: 'reading_date', desc: true }],
            empty: () => (IS_EN ? 'No data for this month yet.' : 'Belum ada data untuk bulan ini.'),
            columns: [
                { id: 'reading_date', header: () => (IS_EN ? 'Date' : 'Tanggal'), accessor: (r) => r.reading_date, tdClass: 'font-mono-num text-slate-600 whitespace-nowrap', cell: (r) => escapeHtml(formatWitaDateLabel(r.reading_date, IS_EN)) },
                { id: 'meter_name', header: 'Meter', accessor: (r) => r.meter_name, visible: () => pomecMultiMeter, tdClass: 'font-medium text-navy whitespace-nowrap', cell: (r) => escapeHtml(r.meter_name) },
                {
                    id: 'total_usage',
                    header: () => `${IS_EN ? 'Consumption' : 'Pemakaian'} (${pomecUnit(pomecType)})`,
                    accessor: (r) => Number(r.total_usage || 0),
                    align: 'right',
                    tdClass: 'font-mono-num whitespace-nowrap',
                    cell: (r) => `<span class="font-semibold text-navy">${pomecQty(r.total_usage)}</span>${r.utility_type === 'electricity' ? `<div class="text-2xs text-slate-500">LWBP ${pomecQty(r.lwbp_value)} · WBP ${pomecQty(r.wbp_value)}</div>` : ''}`,
                },
                {
                    id: 'cost',
                    header: () => (IS_EN ? 'Cost before tax (IDR)' : 'Biaya sebelum pajak (Rp)'),
                    accessor: (r) => (r.cost === null ? -1 : Number(r.cost)),
                    align: 'right',
                    visible: () => !!POMEC_TYPES[pomecType]?.cost,
                    tdClass: 'font-mono-num text-slate-600 whitespace-nowrap',
                    cell: (r) => (r.cost === null ? dash : Math.round(Number(r.cost)).toLocaleString('id-ID')),
                },
                ...[['qty_received', 'Received', 'Gas Masuk'], ['stock_full', 'Full Stock', 'Stok Penuh'], ['stock_empty', 'Empty Stock', 'Stok Kosong']].map(([id, en, local]) => ({
                    id,
                    header: () => (IS_EN ? en : local),
                    accessor: (r) => r[id] ?? -1,
                    align: 'right',
                    visible: () => pomecType === 'gas',
                    tdClass: 'font-mono-num text-slate-600 whitespace-nowrap',
                    // Gas masuk 0 dikosongkan supaya hari pengiriman langsung terlihat.
                    cell: (r) => (r[id] == null || (id === 'qty_received' && !r[id]) ? dash : pomecQty(r[id])),
                })),
                { id: 'notes', header: () => (IS_EN ? 'Notes' : 'Catatan'), tdClass: 'text-slate-500 min-w-[160px]', cell: (r) => (r.notes ? escapeHtml(r.notes) : dash) },
            ],
        });
        if (!pomecRecordsTable) return;

        // Urut meter dulu: pengurutan stabil menjaga baris pada tanggal yang sama tetap berurutan.
        const rows = POMEC_RECORDS.filter((r) => r.utility_type === pomecType && pomecMonthOf(r) === pomecMonth && pomecMeterOf(r))
            .sort((a, b) => a.meter_name.localeCompare(b.meter_name));
        pomecMultiMeter = new Set(rows.map((r) => r.meter_name)).size > 1;
        const key = `${pomecType}|${pomecMonth}|${pomecMeter}`;
        pomecRecordsTable.setData(rows, { resetPage: key !== pomecRecordsKey });
        pomecRecordsKey = key;
    }

    function pomecBarOptions(buckets, format, legend, ticks, view) {
        return {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: {
                    display: legend,
                    position: 'top',
                    align: 'end',
                    labels: {
                        boxWidth: 8,
                        boxHeight: 8,
                        usePointStyle: true,
                        font: { size: 11, weight: '600' },
                    },
                },
                tooltip: {
                    // Garis rata-rata cukup di footer; garis bulan lalu tetap tampil sebagai baris sendiri.
                    filter: (item) => !item.dataset.average,
                    // Footer berisi perbandingan rata-rata, jadi harus tetap mudah dibaca.
                    footerColor: '#CBD5E1',
                    callbacks: {
                        title: (items) => (items.length ? buckets[items[0].dataIndex].title : ''),
                        label: (item) => `${item.dataset.label}: ${format(item.raw)}`,
                        footer: (items) => {
                            if (!items.length) return '';
                            const datasets = items[0].chart.data.datasets;
                            const average = datasets.find((d) => d.average)?.data[0];
                            const total = items.filter((item) => !item.dataset.prev).reduce((sum, item) => sum + Number(item.raw || 0), 0);
                            const lines = datasets.filter((d) => !d.average && !d.prev).length > 1 ? [`Total: ${format(total)}`] : [];
                            const { days } = buckets[items[0].dataIndex];
                            if (average) {
                                const diff = Math.round((total / average - 1) * 100);
                                lines.push(diff === 0
                                    ? (IS_EN ? 'Same as average' : 'Sama dengan rata-rata')
                                    : `${Math.abs(diff)}% ${diff > 0 ? (IS_EN ? 'above' : 'di atas') : (IS_EN ? 'below' : 'di bawah')} ${IS_EN ? 'average' : 'rata-rata'}`);
                                lines.push(`${IS_EN ? 'Average' : 'Rata-rata'}: ${format(average)}`);
                            } else if (view !== 'day' && days) {
                                // Per hari supaya minggu atau bulan yang belum penuh tetap bisa dibandingkan.
                                lines.push(`${IS_EN ? 'Per day' : 'Per hari'}: ${format(total / days)} (${days} ${IS_EN ? `${(days) === 1 ? 'day' : 'days'}` : 'hari'})`);
                            }
                            return lines;
                        },
                    },
                },
            },
            scales: {
                x: { stacked: true, grid: { display: false }, border: { display: false }, ticks: { font: { size: 11 }, maxRotation: 0, autoSkipPadding: 8 } },
                y: { stacked: true, beginAtZero: true, grid: { color: chartGridColor() }, border: { display: false }, ticks: { font: { size: 11 }, maxTicksLimit: ticks, callback: (v) => format(v, true) } },
            },
        };
    }

    function pomecBar(label, data, color, maxBarThickness) {
        // Tanpa celah antar tumpukan: warna dan sisi 3D sudah memisahkan. Sudut tajam supaya sisi 3D menyambung rapi.
        return { label, data, backgroundColor: color, borderRadius: 0, maxBarThickness, borderWidth: 0 };
    }


    // Angka di atas batang yang perlu diperhatikan: hari menonjol atau bulan terpilih.
    const pomecMarker = (marks, format) => ({
        id: 'pomecMarker',
        afterDatasetsDraw(chart) {
            const { ctx, chartArea } = chart;
            let lastRight = -Infinity;
            ctx.save();
            ctx.font = `700 11px ${Chart.defaults.font.family}`;
            ctx.fillStyle = isDarkTheme() ? '#E2E8F0' : '#0F2942';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'bottom';
            marks.forEach((marked, i) => {
                if (!marked) return;
                const bars = chart.data.datasets.flatMap((d, di) => (!d.average && !d.prev && d.data[i] !== null && chart.isDatasetVisible(di)
                    ? [{ value: d.data[i], bar: chart.getDatasetMeta(di).data[i] }]
                    : []));
                if (!bars.length) return;
                const text = format(bars.reduce((sum, b) => sum + b.value, 0), true);
                const half = ctx.measureText(text).width / 2;
                // Di atas tutup 3D: geser ke tengah balok dan naik setinggi kedalamannya, ditambah jarak 5px.
                // Titik garis tidak punya lebar: tanpa kedalaman 3D.
                const depth = bars[0].bar.width ? depthSize(bars[0].bar.width) : 0;
                const x = Math.min(Math.max(bars[0].bar.x + depth / 2, chartArea.left + half), chartArea.right - half);
                // Angka yang akan menimpa angka sebelumnya dilewati; tooltip tetap memuatnya.
                if (x - half < lastRight + 4) return;
                lastRight = x + half;
                ctx.fillText(text, x, Math.min(...bars.map((b) => b.bar.y)) - depth * 0.55 - 5);
            });
            ctx.restore();
        },
    });

    const pomecAlpha = (hex, alpha) => {
        const n = parseInt(hex.slice(1), 16);
        return `rgba(${n >> 16}, ${(n >> 8) & 255}, ${n & 255}, ${alpha})`;
    };


    // Tambah garis rata-rata harian dan tandai hari yang menonjol.
    function pomecWithAverage(bars, format = null) {
        const totals = bars[0].data.map((_, i) => {
            const values = bars.map((b) => b.data[i]).filter((v) => v !== null);
            return values.length ? values.reduce((sum, v) => sum + v, 0) : null;
        });
        const recorded = totals.filter((v) => v !== null);
        const average = recorded.reduce((sum, v) => sum + v, 0) / (recorded.length || 1);
        let high = totals.map((v) => v !== null && average > 0 && v >= average * POMEC_HIGH);
        // Kalau lebih dari seperempat hari "menonjol" (mis. gas: hari ganti tabung vs hari kosong), itu pola biasa.
        if (high.filter(Boolean).length > recorded.length / 4) high = high.map(() => false);
        // Tipis dan agak transparan supaya tidak "memotong" batang.
        const muted = isDarkTheme() ? 'rgba(203,213,225,0.6)' : 'rgba(71,85,105,0.55)';

        return { marks: high, datasets: [
            ...bars,
            { type: 'line', average: true, stack: 'average', label: `${IS_EN ? 'Average' : 'Rata-rata'}${format ? ` (${format(Math.round(average))})` : ''}`, data: totals.map(() => average), borderColor: muted, backgroundColor: muted, borderWidth: 1, borderDash: [4, 4], pointRadius: 0, pointHoverRadius: 0, pointStyle: 'line', order: -1 },
        ] };
    }

    // Kunci kelompok satu baris: tanggalnya, Senin minggu itu (dipotong di awal bulan), atau bulannya.
    function pomecBucketKey(rec, view) {
        const date = formatWitaIsoDate(rec.reading_date);
        if (view === 'month') return date.slice(0, 7);
        if (view === 'day') return date;
        const [y, m, d] = date.split('-').map(Number);
        const monday = d - ((new Date(Date.UTC(y, m - 1, d)).getUTCDay() + 6) % 7);
        return `${date.slice(0, 7)}-${String(Math.max(1, monday)).padStart(2, '0')}`;
    }

    // Satu batang per kelompok: hari atau minggu di bulan terpilih, atau semua bulan yang punya data.
    function pomecBuckets(view) {
        if (!pomecMonth) return [];
        if (view === 'month') {
            const short = new Intl.DateTimeFormat(IS_EN ? 'en-GB' : 'id-ID', { timeZone: 'Asia/Makassar', month: 'short', year: 'numeric' });
            return pomecMonths().reverse().map((m) => ({ key: m, label: short.format(new Date(`${m}-15T12:00:00+08:00`)), title: pomecMonthName(m) }));
        }
        const [y, m] = pomecMonth.split('-').map(Number);
        const days = Array.from({ length: new Date(y, m, 0).getDate() }, (_, i) => `${pomecMonth}-${String(i + 1).padStart(2, '0')}`);
        if (view === 'day') return days.map((d) => ({ key: d, label: Number(d.slice(8)), title: formatWitaDateLabel(d, IS_EN) }));
        const weeks = new Map();
        days.forEach((d) => {
            const key = pomecBucketKey({ reading_date: d }, view);
            weeks.set(key, [...(weeks.get(key) || []), d]);
        });
        return [...weeks].map(([key, own]) => {
            const first = Number(own[0].slice(8));
            const last = Number(own[own.length - 1].slice(8));
            const range = first === last ? `${first}` : `${first}–${last}`;
            return { key, label: range, title: `${first === last ? '' : `${own[0].slice(8)}–`}${formatWitaDateLabel(own[own.length - 1], IS_EN)}` };
        });
    }

    // Baris yang digambar: bulan terpilih saja, kecuali tampilan bulanan.
    const pomecChartRows = (monthRows, allRows) => (pomecView === 'month' ? allRows : monthRows);
    // Baris bulan sebelumnya untuk garis pembanding di tampilan harian.
    const pomecPrevRows = (match) => {
        const prev = pomecCompareMonth();
        return POMEC_RECORDS.filter((r) => pomecMonthOf(r) === prev && match(r));
    };

    // series = [{ label, rows, key, color }]
    function pomecDrawChart(canvas, series, { name, format, legend = false, ticks = 6, simple = false, axis = '', free = true, highlight = null, onPick = null, onSeriesPick = null, large = false }) {
        const view = pomecView;
        const isPie = ['pie', 'doughnut'].includes(pomecChartType);
        // Pie butuh minimal dua bagian; grafik satu seri (mis. kartu kecil) tetap batang 3D.
        const type = free && !(isPie && series.length < 2) ? pomecChartType : 'bar';
        if (free && !simple) {
            pomecChartNote(canvas.parentElement.parentElement, type !== pomecChartType
                ? (IS_EN ? `${pomecTypeName(pomecChartType)} needs at least 2 series — this chart is shown as Column.` : `${pomecTypeName(pomecChartType)} butuh minimal 2 seri — grafik ini ditampilkan sebagai Kolom.`)
                : '');
        }
        // Garis biasa tidak ditumpuk (tiap seri garisnya sendiri); batang dan area mengikuti pilihan.
        const stack = series.length === 1 || (type !== 'line' && (free ? pomecStacked : true));
        // Rata-rata, garis bulan lalu, dan angka total hanya bermakna kalau seri dijumlahkan.
        const additive = stack;
        // Tanggal tercatat per kelompok, dihitung sekali jalan.
        const recorded = {};
        series.forEach((item) => item.rows.forEach((r) => {
            (recorded[pomecBucketKey(r, view)] ||= new Set()).add(formatWitaIsoDate(r.reading_date));
        }));
        const buckets = pomecBuckets(view)
            .map((bucket) => ({ ...bucket, days: recorded[bucket.key]?.size || 0 }))
            // Bulan tanpa data untuk grafik ini tidak perlu digambar sebagai kolom kosong.
            .filter((bucket) => view !== 'month' || bucket.days);
        const bars = series.map((item, index) => {
            const sums = {};
            item.rows.forEach((r) => {
                const key = pomecBucketKey(r, view);
                sums[key] = (sums[key] || 0) + Number(r[item.key] || 0);
            });
            const data = buckets.map((b) => (b.key in sums ? Number(sums[b.key].toFixed(2)) : null));
            if (type !== 'bar') {
                return {
                    type: 'line', label: item.label, data, borderColor: item.color,
                    backgroundColor: type === 'area' ? pomecAlpha(item.color, 0.35) : item.color,
                    // Area bertumpuk: tiap seri mengisi sampai seri di bawahnya.
                    fill: type === 'area' ? (stack && index > 0 ? '-1' : 'origin') : false,
                    borderWidth: 2, cubicInterpolationMode: 'monotone', pointRadius: view === 'day' ? 2 : 3, pointHoverRadius: 4, spanGaps: true,
                };
            }
            // 30 batang harian perlu ramping; minggu/bulan sedikit batang, boleh lebih tebal supaya tidak terlihat kosong.
            return pomecBar(item.label, data, item.color, view === 'day' ? 22 : 48);
        });
        if (type === 'pie' || type === 'doughnut') {
            pomecDrawPie(canvas, series, bars, type, { name, format, view, onSeriesPick });
            return;
        }
        let datasets = bars;
        let marks = [];
        if (view === 'day' && !simple && additive) {
            ({ datasets, marks } = pomecWithAverage(bars, format));
            // Bulan lalu pada tanggal yang sama, dijumlah semua seri, sebagai garis tipis di belakang batang.
            const prevSums = {};
            series.forEach((item) => (item.prevRows || []).forEach((r) => {
                const day = Number(formatWitaIsoDate(r.reading_date).slice(8));
                prevSums[day] = (prevSums[day] || 0) + Number(r[item.key] || 0);
            }));
            if (Object.keys(prevSums).length) {
                const faint = isDarkTheme() ? 'rgba(148,163,184,0.55)' : 'rgba(71,85,105,0.4)';
                datasets.push({
                    type: 'line', prev: true, stack: 'prev', order: -2,
                    label: pomecMonthName(pomecCompareMonth()),
                    data: buckets.map((b) => (b.label in prevSums ? Number(prevSums[b.label].toFixed(2)) : null)),
                    borderColor: faint, backgroundColor: faint, borderWidth: 1.5, cubicInterpolationMode: 'monotone',
                    pointRadius: 0, pointHoverRadius: 3, pointStyle: 'line',
                });
            }
        }
        // Minggu dan bulan batangnya sedikit, jadi semua diberi angka supaya bisa dibandingkan langsung.
        if (view !== 'day' && !simple && additive) marks = buckets.map(() => true);
        // Minggu dan bulan menampilkan jumlah hari di bawah labelnya.
        // highlight (Map key -> tanda): mis. bulan A/B di Perbandingan, ditulis di baris kedua label.
        const labels = buckets.map((b) => (view === 'day' ? b.label : [b.label, `${b.days} ${IS_EN ? `${(b.days) === 1 ? 'day' : 'days'}` : 'hari'}${highlight?.has(b.key) ? ` · ${highlight.get(b.key)}` : ''}`]));

        // Selalu dibuat ulang: jenis dan jumlah dataset berubah antar tampilan.
        destroyChart(canvas);
        canvas.setAttribute('role', 'img');
        canvas.setAttribute('aria-label', `${pomecPeriod(view)}: ${name}`);
        const options = pomecBarOptions(buckets, format, legend, ticks, view);
        options.scales.x.stacked = stack;
        options.scales.y.stacked = stack;
        // Satuan di sumbu: jelas mana pemakaian (kWh, m³, …) dan mana biaya (Rp).
        if (axis) options.scales.y.title = { display: true, text: axis, font: { size: 11, weight: '600' } };
        options.onHover = (e, els) => { e.native.target.style.cursor = els.length ? 'pointer' : 'default'; };
        options.onClick = (e, els, chart) => {
            if (onPick) {
                const hit = chart.getElementsAtEventForMode(e, 'nearest', { intersect: true }, false).find((el) => el.datasetIndex < series.length)
                    || els.find((el) => el.datasetIndex < series.length && chart.data.datasets[el.datasetIndex].data[el.index] !== null)
                    || els[0];
                if (hit) onPick(buckets[hit.index], hit.datasetIndex < series.length ? series[hit.datasetIndex] : null);
                return;
            }
            pomecChartClick(chart, e, els, series, buckets, view);
        };
        // Ruang untuk angka di atas batang tertinggi.
        if (marks.some(Boolean)) options.scales.y.grace = '15%';
        // Ruang di kanan-atas untuk sisi 3D batang.
        options.layout = { padding: { top: 6, right: 10 } };
        // Executive Dashboard: huruf sumbu dan legenda lebih besar untuk GM.
        if (large) {
            options.scales.x.ticks.font = { size: 11 };
            options.scales.y.ticks.font = { size: 11 };
            if (options.plugins.legend.labels) options.plugins.legend.labels.font = { size: 11 };
        }
        makeChart(canvas, { type: 'bar', data: { labels, datasets }, options, plugins: [pomecMarker(marks, format)] });
    }

    const pomecTypeName = (type) => ({
        bar: IS_EN ? 'Column' : 'Kolom', line: IS_EN ? 'Line' : 'Garis', area: 'Area', pie: 'Pie', doughnut: IS_EN ? 'Doughnut' : 'Donat',
    })[type];

    // Validasi: kalau jenis pilihan tidak bisa dipakai di grafik ini, tulis alasannya di bawah grafik (bukan diam-diam berganti).
    function pomecChartNote(container, text) {
        if (!container) return;
        let note = container.querySelector(':scope > [data-chart-note]');
        if (!text) {
            note?.remove();
            return;
        }
        if (!note) {
            note = document.createElement('p');
            note.dataset.chartNote = '';
            note.className = 'text-2xs text-amber-700';
            container.appendChild(note);
        }
        note.textContent = `ⓘ ${text}`;
    }

    // Mode Pie/Donut dari menu Tampilan grafik: satu irisan per seri, nilainya total selama periode yang tampil.
    function pomecDrawPie(canvas, series, bars, type, { name, format, view, onSeriesPick = null }) {
        const totals = bars.map((dataset) => dataset.data.reduce((sum, v) => sum + (v || 0), 0));
        const total = totals.reduce((sum, v) => sum + v, 0) || 1;
        const share = (v) => pomecQty(Math.round((v / total) * 1000) / 10);
        destroyChart(canvas);
        canvas.setAttribute('role', 'img');
        canvas.setAttribute('aria-label', `${pomecPeriod(view)}: ${name}`);
        canvas.style.cursor = 'default';
        makeChart(canvas, {
            type,
            data: {
                labels: series.map((item, i) => `${item.label} · ${share(totals[i])}%`),
                datasets: [{ data: totals, backgroundColor: series.map((item) => item.color), borderColor: chartPointBorderColor(), borderWidth: 2, hoverOffset: 6 }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: type === 'doughnut' ? '60%' : 0,
                layout: { padding: 8 },
                ...(onSeriesPick ? {
                    onHover: (e, els) => { e.native.target.style.cursor = els.length ? 'pointer' : 'default'; },
                    onClick: (e, els) => { if (els[0]) onSeriesPick(series[els[0].index]); },
                } : {}),
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 10, boxHeight: 10, usePointStyle: true, padding: 14, font: { size: 11, weight: '600' } } },
                    tooltip: { callbacks: { label: (item) => `${series[item.dataIndex].label}: ${format(item.raw)} (${share(item.raw)}%)` } },
                },
            },
        });
    }

    // Donut komposisi: total di tengah, legenda HTML berisi persen dan nilai. Disembunyikan kalau bagiannya kurang dari dua.
    // items = [{ label, value, color }]; format(v, short) seperti grafik lain.
    function pomecDonut(id, items, format, centerLabel = 'Total', onPick = null) {
        const box = document.getElementById(id);
        const canvas = document.getElementById(`${id}-chart`);
        const parts = items.filter((item) => item.value > 0);
        box.classList.toggle('hidden', parts.length < 2);
        destroyChart(canvas);
        const legendEl = document.getElementById(`${id}-legend`);
        if (parts.length < 2) {
            if (legendEl) legendEl.onclick = null;
            return false;
        }
        const total = parts.reduce((sum, item) => sum + item.value, 0);
        const share = (value) => pomecQty(Math.round((value / total) * 1000) / 10);
        // Ikut Pengaturan grafik: Pie/Donat apa adanya; Kolom, Garis, dan Area jadi kolom 3D per bagian
        // (komposisi bukan deret waktu, jadi garis/area tidak bermakna di sini).
        const type = ['pie', 'doughnut'].includes(pomecChartType) ? pomecChartType : 'bar';
        pomecChartNote(box, ['line', 'area'].includes(pomecChartType)
            ? (IS_EN ? `A share is not a time series — ${pomecTypeName(pomecChartType)} is shown as Column here.` : `Porsi bukan deret waktu — ${pomecTypeName(pomecChartType)} ditampilkan sebagai Kolom di sini.`)
            : '');
        // Total di tengah hanya untuk donat (ada lubangnya).
        document.getElementById(`${id}-center`).innerHTML = type !== 'doughnut' ? '' : `<span class="text-2xs text-slate-500">${escapeHtml(centerLabel)}</span>
            <span class="text-sm font-heading font-bold font-mono-num text-navy">${escapeHtml(format(total, true))}</span>`;
        const rowCls = onPick ? 'cursor-pointer hover:text-navy rounded-md px-1.5 py-0.5 -mx-1.5 hover:bg-slate-50 dark:hover:bg-white/5 transition' : '';
        legendEl.innerHTML = parts.map((item, idx) => `<li class="flex items-baseline justify-between gap-3 ${rowCls}"${onPick ? ` data-donut-idx="${idx}"` : ''}>
            <span class="inline-flex items-center gap-2 min-w-0 text-slate-600"><span class="w-2.5 h-2.5 rounded-sm shrink-0" style="background-color:${item.color}" aria-hidden="true"></span><span class="truncate">${escapeHtml(item.label)}</span></span>
            <span class="text-right font-mono-num whitespace-nowrap"><span class="font-semibold text-navy">${share(item.value)}%</span> <span class="text-slate-500">${escapeHtml(format(item.value, true))}</span></span>
        </li>`).join('');
        legendEl.onclick = onPick ? (e) => {
            const li = e.target.closest('[data-donut-idx]');
            if (li) onPick(parts[Number(li.dataset.donutIdx)]);
        } : null;
        const tooltip = { callbacks: { label: (item) => `${item.label}: ${format(item.raw)} (${share(item.raw)}%)` } };
        const clickOpts = onPick ? {
            onHover: (e, els) => { e.native.target.style.cursor = els.length ? 'pointer' : 'default'; },
            onClick: (e, els) => { if (els[0]) onPick(parts[els[0].index]); },
        } : {};
        makeChart(canvas, type === 'bar'
            ? {
                type: 'bar',
                data: {
                    labels: parts.map((item) => item.label),
                    datasets: [{ data: parts.map((item) => item.value), backgroundColor: parts.map((item) => item.color), maxBarThickness: 34, borderWidth: 0 }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    layout: { padding: { top: 10, right: 14, bottom: 4 } },
                    ...clickOpts,
                    // Nama dan nilai sudah ada di legenda samping: sumbu disembunyikan supaya ringkas.
                    scales: { x: { display: false }, y: { display: false, beginAtZero: true } },
                    plugins: { legend: { display: false }, tooltip },
                },
            }
            : {
                type,
                data: {
                    labels: parts.map((item) => item.label),
                    datasets: [{ data: parts.map((item) => item.value), backgroundColor: parts.map((item) => item.color), borderColor: chartPointBorderColor(), borderWidth: 2, hoverOffset: 6 }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: type === 'doughnut' ? '64%' : 0,
                    ...clickOpts,
                    plugins: { legend: { display: false }, tooltip },
                },
            });
        return true;
    }

    // Klik batang: bulan/minggu turun ke tampilan harian, hari membuka laporan yang memuat tanggal itu.
    function pomecChartClick(chart, e, els, series, buckets, view) {
        // Batang selalu di depan garis rata-rata/bulan lalu, jadi indeks dataset < series.length.
        const hit = chart.getElementsAtEventForMode(e, 'nearest', { intersect: true }, false).find((el) => el.datasetIndex < series.length)
            || els.find((el) => el.datasetIndex < series.length && chart.data.datasets[el.datasetIndex].data[el.index] !== null);
        const bucket = hit && buckets[hit.index];
        if (!bucket) return;
        if (view !== 'day') {
            if (view === 'month') pomecMonth = bucket.key;
            pomecView = 'day';
            renderPomec();
            return;
        }
        // Batang yang diklik dulu, baru seri lain di tanggal yang sama.
        const ordered = [series[hit.datasetIndex], ...series.filter((_, i) => i !== hit.datasetIndex)];
        // Dalam satu seri, unggahan terbaru yang memuat tanggal itu.
        const rec = ordered.map((item) => item.rows.filter((r) => pomecBucketKey(r, 'day') === bucket.key)
            .sort((a, b) => b.pomec_import_id - a.pomec_import_id)[0]).find(Boolean);
        const rpt = rec && pomecReportOf(rec.pomec_import_id);
        if (rpt) return window.openReportDetail(rpt.id, bucket.key);
        window.showToast(IS_EN ? `No report found for ${bucket.title}.` : `Laporan untuk ${bucket.title} tidak ditemukan.`, 'error');
    }

    // Satu sumbu per grafik: biaya (sama-sama rupiah) boleh digabung, pemakaian beda satuan dipisah.
    function renderPomecOverview(monthRecords, daysInMonth) {
        document.getElementById('pomec-usage-title').textContent = `${IS_EN ? 'Consumption' : 'Pemakaian'} · ${pomecMonthName(pomecMonth)}`;

        const priced = monthRecords.filter((r) => r.cost !== null);
        const chartPriced = pomecChartRows(priced, POMEC_RECORDS.filter((r) => r.cost !== null));
        const costTypes = Object.keys(POMEC_TYPES).filter((t) => chartPriced.some((r) => r.utility_type === t));
        const costCanvas = document.getElementById('pomec-chart-cost');
        // Petunjuk singkat; detail angka ada di tooltip. Garis rata-rata hanya ada kalau seri dijumlahkan.
        const averaged = costTypes.length <= 1 || (['bar', 'area'].includes(pomecChartType) && pomecStacked);
        const hints = {
            day: (averaged ? (IS_EN ? 'Dashed line: daily average · ' : 'Garis putus-putus: rata-rata harian · ') : '')
                + (IS_EN ? 'Click the chart to open that day\'s report' : 'Klik grafik untuk membuka laporan hari itu'),
            week: IS_EN ? 'Monday–Sunday · Click the chart to see that week per day' : 'Senin–Minggu · Klik grafik untuk melihat minggu itu per hari',
        };
        // Judul ikut "Grafik per": Harian / Mingguan / Bulanan.
        document.getElementById('pomec-cost-chart-title').textContent = IS_EN ? `${pomecPeriod(pomecView)} Utility Cost` : `Biaya Utilitas ${pomecPeriod(pomecView)}`;
        document.getElementById('pomec-chart-hint').textContent = ['pie', 'doughnut'].includes(pomecChartType) && costTypes.length > 1
            ? (IS_EN ? 'Share of each utility over the period shown' : 'Porsi tiap utilitas selama periode yang ditampilkan')
            : hints[pomecView];
        // Kartu "Perlu Tindakan": laporan yang belum selesai, dengan rinciannya.
        // GM: angka utamanya laporan yang menunggu persetujuan GM; rincian lain tetap di sub-teks.
        const isGm = CURRENT_USER.role === 'gm';
        const pending = [
            ...(isGm ? [[['reviewed'], IS_EN ? 'awaiting your approval' : 'menunggu persetujuan Anda']] : []),
            [['submitted', 'in_review'], IS_EN ? 'awaiting HOD' : 'menunggu HOD'],
            [['returned'], IS_EN ? 'returned' : 'dikembalikan'],
            [['draft'], 'draft'],
        ].map(([statuses, label]) => [POMEC_IMPORTS.filter((imp) => statuses.includes(pomecReportOf(imp.id)?.status)).length, label]);
        document.getElementById('pomec-kpi-action').textContent = isGm ? pending[0][0] : pending.reduce((sum, [n]) => sum + n, 0);
        document.getElementById('pomec-kpi-action-sub').textContent = POMEC_IMPORTS.length === 0
            ? (IS_EN ? 'no reports yet' : 'belum ada laporan')
            : (pending.filter(([n]) => n).map(([n, label]) => `${n} ${label}`).join(' · ')
                || (IS_EN ? 'all reports approved' : 'semua laporan disetujui'));
        // Tanpa data biaya: kartunya disembunyikan, bukan ditampilkan kosong.
        document.getElementById('pomec-cost-card').classList.toggle('hidden', !costTypes.length);
        if (!costTypes.length) {
            document.getElementById('pomec-cost-title').textContent = IS_EN ? 'Utility Cost' : 'Biaya Utilitas';
            document.getElementById('pomec-cost-note').textContent = IS_EN ? 'No cost data yet.' : 'Belum ada data biaya.';
            document.getElementById('pomec-cost-vs-label').textContent = IS_EN ? 'Daily comparison' : 'Perbandingan harian';
            destroyChart(costCanvas);
        } else {
            const monthTypes = costTypes.filter((t) => priced.some((r) => r.utility_type === t));
            document.getElementById('pomec-cost-title').textContent = `${IS_EN ? 'Utility Cost' : 'Biaya Utilitas'} · ${pomecMonthName(pomecMonth)}`;
            document.getElementById('pomec-month-cost').textContent = priced.length ? pomecRupiah(pomecSum(priced, 'cost')) : '-';
            // Cakupan biaya disebut jelas, supaya tidak terbaca sebagai total semua utilitas.
            document.getElementById('pomec-cost-note').textContent = monthTypes.length
                ? `${monthTypes.map(pomecLabel).join(' + ')} · ${IS_EN ? 'before tax' : 'sebelum pajak'}`
                : (IS_EN ? 'No cost data for this month.' : 'Belum ada data biaya bulan ini.');
            // Dibandingkan per hari supaya bulan yang belum lengkap tetap adil.
            const prevPriced = pomecPrevRows((r) => r.cost !== null);
            const change = pomecChange(pomecPerDay(priced, 'cost'), pomecPerDay(prevPriced, 'cost'));
            document.getElementById('pomec-cost-avg').textContent = priced.length ? pomecRupiah(pomecPerDay(priced, 'cost')) : '-';
            document.getElementById('pomec-cost-vs-label').textContent = `${IS_EN ? 'Daily vs' : 'Harian vs'} ${pomecMonthName(pomecCompareMonth())}`;
            const vs = document.getElementById('pomec-cost-vs');
            vs.textContent = change.text || '-';
            vs.className = `text-2xl font-heading font-extrabold font-mono-num ${change.tone || 'text-slate-400'}`;
            const compact = new Intl.NumberFormat(IS_EN ? 'en-GB' : 'id-ID', { notation: 'compact', maximumFractionDigits: 1 });
            pomecDrawChart(
                costCanvas,
                // Ringkasan cukup satu garis bantu (rata-rata); garis bulan lalu ada di grafik rincian.
                costTypes.map((t) => ({ label: pomecLabel(t), rows: chartPriced.filter((r) => r.utility_type === t), key: 'cost', color: pomecColor(t) })),
                { name: IS_EN ? 'Cost per utility' : 'Biaya per utilitas', format: (v, short) => (short ? `Rp ${compact.format(v)}` : pomecRupiah(v)), legend: true, axis: 'Rp' },
            );
        }

        const shortRp = new Intl.NumberFormat(IS_EN ? 'en-GB' : 'id-ID', { notation: 'compact', maximumFractionDigits: 1 });
        const rupiah = (v, short) => (short ? `Rp ${shortRp.format(v)}` : pomecRupiah(v));
        // Wadah ditampilkan dulu: Chart.js mengukur canvas saat dibuat.
        document.getElementById('pomec-share-row').classList.remove('hidden');
        const pricedTypes = Object.keys(POMEC_TYPES).filter((t) => priced.some((r) => r.utility_type === t));
        // Di mode Pie/Donut, grafik biaya di atas sudah menampilkan porsi per utilitas: donut ini tidak diulang.
        const pieMode = ['pie', 'doughnut'].includes(pomecChartType);
        const byType = pomecDonut('pomec-share-cost', pieMode ? [] : pricedTypes.map((t) => ({
            label: pomecLabel(t), value: pomecSum(priced.filter((r) => r.utility_type === t), 'cost'), color: pomecColor(t),
        })), rupiah);
        const byMeter = pomecDonut('pomec-share-meter', pricedTypes.flatMap((t) => {
            const shades = pomecShades(t) || [pomecColor(t)];
            return [...new Set(priced.filter((r) => r.utility_type === t).map((r) => r.meter_name))].sort().map((name, i) => ({
                label: name, value: pomecSum(priced.filter((r) => r.utility_type === t && r.meter_name === name), 'cost'), color: shades[i % shades.length],
            }));
        }), rupiah);
        document.getElementById('pomec-share-row').classList.toggle('hidden', !byType && !byMeter);

        Object.keys(POMEC_TYPES).forEach((type) => {
            const canvas = document.getElementById(`pomec-mini-${type}`);
            const card = canvas.closest('[data-mini]');
            const rows = monthRecords.filter((r) => r.utility_type === type);
            const chartRows = pomecChartRows(rows, POMEC_RECORDS.filter((r) => r.utility_type === type));
            const recorded = Object.keys(pomecDaily(rows)).length;
            const trend = rows.length ? pomecTrend(rows, type) : { text: '', tone: '' };
            // Semua kartu sama susunannya: total, rata-rata harian + tren, lalu biaya kalau ada.
            let sub = IS_EN ? 'No data this month.' : 'Belum ada data bulan ini.';
            let cost = '';
            if (rows.length) {
                sub = `${IS_EN ? 'Avg' : 'Rata-rata'} ${pomecQty(pomecDailyAverage(rows))} ${pomecUnit(type)}/${IS_EN ? 'day' : 'hari'}`;
                // Jumlah hari hanya disebut kalau bulannya belum lengkap.
                if (recorded < daysInMonth) sub += ` · ${recorded}/${daysInMonth} ${IS_EN ? `${(daysInMonth) === 1 ? 'day' : 'days'}` : 'hari'}`;
                if (rows.some((r) => r.cost !== null)) cost = `${IS_EN ? 'Cost' : 'Biaya'} ${pomecRupiah(pomecSum(rows, 'cost'))}`;
            }
            card.querySelector('[data-total]').textContent = pomecQty(pomecSum(rows, 'total_usage'));
            card.querySelector('[data-sub]').textContent = sub;
            card.querySelector('[data-cost]').textContent = cost;
            card.querySelector('[data-cost]').classList.toggle('hidden', !cost);
            card.querySelector('[data-trend]').textContent = trend.text;
            card.querySelector('[data-trend]').className = `font-semibold ${trend.tone}`;
            // Tanpa data, kartu cukup satu baris keterangan.
            card.querySelector('[data-value]').classList.toggle('hidden', !rows.length);
            canvas.parentElement.classList.toggle('hidden', !chartRows.length);
            if (!chartRows.length) {
                destroyChart(canvas);
                return;
            }
            pomecDrawChart(
                canvas,
                [{ label: pomecLabel(type), rows: chartRows, key: 'total_usage', color: pomecColor(type) }],
                {
                    name: `${IS_EN ? 'Consumption' : 'Pemakaian'} ${pomecLabel(type)}`,
                    // Grafik kecil cukup batangnya; garis rata-rata dan bulan lalu ada di grafik rincian.
                    simple: true,
                    // Satuan sudah tertulis di kartu, sumbu dan angka batang cukup angkanya.
                    format: (v, short) => (short ? pomecQty(v) : `${pomecQty(v)} ${pomecUnit(type)}`),
                    ticks: 4,
                },
            );
        });
    }

    function renderPomecChart(monthRows) {
        const canvas = document.getElementById('pomec-chart-trend');
        if (!canvas) return;

        // Biaya hanya untuk utilitas yang file sumbernya memuat harga (listrik & air).
        const hasCost = Boolean(POMEC_TYPES[pomecType]?.cost);
        if (!hasCost) pomecMetric = 'usage';
        const isCost = pomecMetric === 'cost';
        document.getElementById('pomec-metric').classList.toggle('hidden', !hasCost);
        document.querySelectorAll('[data-pomec-metric]').forEach((btn) => btn.setAttribute('aria-pressed', btn.dataset.pomecMetric === pomecMetric ? 'true' : 'false'));
        const unit = isCost ? 'Rp' : pomecUnit(pomecType);
        const costBasis = pomecPpjOn() ? (IS_EN ? `incl. ${pomecPpjText}` : `termasuk ${pomecPpjText}`) : (IS_EN ? 'before tax' : 'sebelum pajak');
        document.getElementById('pomec-chart-title').textContent = pomecType === 'electricity'
            ? `${IS_EN ? `${pomecPeriod(pomecView)} trend` : `Tren ${pomecPeriod(pomecView)}`} LWBP vs WBP (${isCost ? `Rp, ${costBasis}` : 'kWh'})`
            : (isCost
                ? `${pomecPeriod(pomecView)}: ${IS_EN ? 'cost' : 'biaya'} (Rp, ${costBasis})`
                : `${pomecPeriod(pomecView)}: ${IS_EN ? 'consumption' : 'pemakaian'} (${unit})`);

        const all = pomecWithPpj(POMEC_RECORDS.filter((r) => r.utility_type === pomecType && pomecMeterOf(r) && (!isCost || r.cost !== null)));
        const rows = pomecChartRows(monthRows.filter((r) => !isCost || r.cost !== null), all);
        const meterNames = [...new Set(rows.map((r) => r.meter_name))].sort();
        const shades = pomecShades(pomecType);
        // Tanpa data, area grafik disembunyikan; tabel sudah menjelaskan.
        canvas.parentElement.parentElement.classList.toggle('hidden', !rows.length);
        if (!rows.length) {
            destroyChart(canvas);
            return;
        }
        // Garis bulan lalu = total semua meter, cukup ditempel di satu seri.
        const prevRows = pomecWithPpj(pomecPrevRows((r) => r.utility_type === pomecType && pomecMeterOf(r) && (!isCost || r.cost !== null)));
        const key = isCost ? 'cost' : 'total_usage';
        // Listrik: LWBP vs WBP, untuk kWh maupun Rp (biaya per tarif dari kolom Rp file PLN).
        const split = isCost ? ['lwbp_cost', 'wbp_cost'] : ['lwbp_value', 'wbp_value'];
        const hasSplit = !isCost || rows.some((r) => r.lwbp_cost !== null && r.lwbp_cost !== undefined);
        let series;
        if (pomecType === 'electricity' && hasSplit) {
            series = [{ label: 'LWBP', rows, key: split[0], color: shades[0] }, { label: 'WBP', rows, key: split[1], color: shades[1] }];
            series[1].prevRows = [];
            series[0].prevRows = prevRows.map((r) => ({ ...r, [split[0]]: Number(r[split[0]] || 0) + Number(r[split[1]] || 0) }));
        } else if (shades && meterNames.length > 1) {
            series = meterNames.map((name, i) => ({ label: name, rows: rows.filter((r) => r.meter_name === name), key, color: shades[i % shades.length] }));
            series[0].prevRows = prevRows;
        } else {
            series = [{ label: pomecLabel(pomecType), rows, key, color: pomecColor(pomecType), prevRows }];
        }

        const compact = new Intl.NumberFormat(IS_EN ? 'en-GB' : 'id-ID', { notation: 'compact', maximumFractionDigits: 1 });
        pomecDrawChart(canvas, series, {
            name: `${isCost ? (IS_EN ? 'Cost' : 'Biaya') : (IS_EN ? 'Consumption' : 'Pemakaian')} ${pomecLabel(pomecType)}`,
            format: isCost
                ? (v, short) => (short ? `Rp ${compact.format(v)}` : pomecRupiah(v))
                : (v, short) => (short ? pomecQty(v) : `${pomecQty(v)} ${unit}`),
            axis: unit,
            legend: true,
        });
    }

    // Tabel laporan POMEC (TanStack): satu baris per unggahan beserta status laporannya.
    let pomecReportsTable;
    let pomecReportsFilter = '';
    const POMEC_STATUS_ORDER = { returned: 0, draft: 1, submitted: 2, in_review: 3, reviewed: 4, approved: 5 };

    function renderPomecImports() {
        if (!document.getElementById('pomec-imports-tbody')) return;
        document.getElementById('pomec-batch-count').textContent = POMEC_IMPORTS.length;
        const canDelete = pomecRoot.dataset.canDelete === '1';

        // Unggahan harian: tampilkan tanggal yang dibawa tiap batch, bukan hanya bulannya.
        const ranges = {};
        POMEC_RECORDS.forEach((r) => {
            const range = (ranges[r.pomec_import_id] ||= [r.reading_date, r.reading_date]);
            if (r.reading_date < range[0]) range[0] = r.reading_date;
            if (r.reading_date > range[1]) range[1] = r.reading_date;
        });
        const rangeLabel = (imp) => {
            const [first, last] = ranges[imp.id] || [];
            if (!first) return pomecMonthName(imp.period_month);
            return first === last ? formatWitaDateLabel(last, IS_EN) : `${Number(first.slice(8))}–${formatWitaDateLabel(last, IS_EN)}`;
        };

        pomecReportsTable ??= createDataTable({
            tableId: 'pomec-reports-table',
            pagerId: 'pomec-reports-pagination',
            sorting: [{ id: 'uploaded', desc: true }],
            empty: () => (POMEC_IMPORTS.length
                ? (IS_EN ? 'No reports with this status.' : 'Tidak ada laporan dengan status ini.')
                : (IS_EN ? 'Nothing uploaded yet.' : 'Belum ada file yang diunggah.')),
            columns: [
                {
                    id: 'report',
                    header: () => (IS_EN ? 'Report' : 'Laporan'),
                    accessor: (x) => x.rpt?.report_code || x.imp.batch_code,
                    // 150px: di 1366px kolom Aksi (Review + Hapus) harus tetap terlihat utuh.
                    tdClass: 'min-w-[150px]',
                    cell: (x) => `<div class="font-semibold text-navy">${escapeHtml(x.rpt?.report_code || x.imp.batch_code)}</div>
                        <div class="text-2xs text-slate-400" title="${escapeHtml(x.imp.batch_code)} · SHA-256: ${escapeHtml(x.imp.file_hash_sha256 || '')}">${escapeHtml(x.imp.original_filename)}</div>`,
                },
                {
                    id: 'utility',
                    header: () => (IS_EN ? 'Utility' : 'Utilitas'),
                    accessor: (x) => pomecLabel(x.imp.utility_type),
                    tdClass: 'whitespace-nowrap',
                    cell: (x) => `<span class="inline-flex items-center gap-2 font-medium text-navy"><span class="w-2 h-2 rounded-full" style="background-color:${pomecColor(x.imp.utility_type)}" aria-hidden="true"></span>${escapeHtml(pomecLabel(x.imp.utility_type))}</span>`,
                },
                {
                    id: 'period',
                    header: () => (IS_EN ? 'Period' : 'Periode'),
                    accessor: (x) => (ranges[x.imp.id] || [x.imp.period_month])[0],
                    tdClass: 'whitespace-nowrap text-slate-600',
                    cell: (x) => escapeHtml(rangeLabel(x.imp)),
                },
                {
                    // Satuan berbeda antar utilitas, jadi kolom ini tidak diurutkan.
                    id: 'usage',
                    header: () => (IS_EN ? 'Consumption' : 'Pemakaian'),
                    align: 'right',
                    tdClass: 'font-mono-num whitespace-nowrap',
                    cell: (x) => `<span class="font-semibold text-navy">${pomecQty(x.imp.total_usage)}</span> ${pomecUnitHtml(x.imp.utility_type)}
                        ${x.imp.total_cost === null || x.imp.total_cost === undefined ? '' : `<div class="text-2xs text-slate-500">${pomecRupiah(x.imp.total_cost)}</div>`}`,
                },
                {
                    id: 'uploaded',
                    header: () => (IS_EN ? 'Submitted by (WITA)' : 'Diunggah oleh (WITA)'),
                    accessor: (x) => x.imp.committed_at || '',
                    tdClass: 'text-slate-600 whitespace-nowrap',
                    cell: (x) => `<div>${escapeHtml(x.imp.uploader?.name || '-')}</div><div class="text-2xs font-mono-num text-slate-400">${escapeHtml(formatWita(x.imp.committed_at, true))}</div>`,
                },
                {
                    id: 'status',
                    header: 'Status',
                    accessor: (x) => POMEC_STATUS_ORDER[x.rpt?.status] ?? 9,
                    tdClass: 'whitespace-nowrap',
                    cell: (x) => (x.rpt ? pomecStatusBadge(x.rpt.status) : dash),
                },
                {
                    id: 'actions',
                    header: () => (IS_EN ? 'Action' : 'Aksi'),
                    align: 'right',
                    tdClass: 'whitespace-nowrap',
                    cell: (x) => `${x.rpt ? `<button type="button" data-pomec-report="${Number(x.rpt.id)}" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-navy hover:text-white text-navy text-xs font-semibold transition cursor-pointer">${canReviewReport(x.rpt) ? T.review : T.view}</button>` : ''}
                        ${canDelete ? `<button type="button" data-pomec-delete="${Number(x.imp.id)}" class="ml-1 px-2.5 py-1.5 rounded-xl text-slate-400 hover:text-crimson-dark hover:bg-rose-50 text-xs font-semibold transition cursor-pointer disabled:opacity-50">${IS_EN ? 'Delete' : 'Hapus'}</button>` : ''}`,
                },
            ],
        });
        if (!pomecReportsTable) return;

        const statusOf = (imp) => pomecReportOf(imp.id)?.status || '';
        document.querySelectorAll('[data-pomec-status]').forEach((btn) => {
            const key = btn.dataset.pomecStatus;
            btn.setAttribute('aria-pressed', key === pomecReportStatus ? 'true' : 'false');
            const count = key === 'all' ? POMEC_IMPORTS.length : POMEC_IMPORTS.filter((imp) => statusOf(imp) === key).length;
            btn.querySelector('[data-count]').textContent = count ? count : '';
        });
        const data = POMEC_IMPORTS
            .filter((imp) => pomecReportStatus === 'all' || statusOf(imp) === pomecReportStatus)
            .map((imp) => ({ imp, rpt: pomecReportOf(imp.id) }));
        pomecReportsTable.setData(data, { resetPage: pomecReportStatus !== pomecReportsFilter });
        pomecReportsFilter = pomecReportStatus;
    }

    document.querySelectorAll('[data-pomec-status]').forEach((btn) => btn.addEventListener('click', () => {
        pomecReportStatus = btn.dataset.pomecStatus;
        renderPomecImports();
    }));
    // Ringkasan antrean di atas halaman langsung membuka daftar laporan dengan status itu.
    // Kartu "Perlu Tindakan" membuka daftar laporan yang menunggu HOD (GM: yang menunggu persetujuannya).
    function openPomecReports(status) {
        pomecReportStatus = status;
        pomecType = 'control';
        renderPomec();
        renderPomecImports();
        document.getElementById('pomec-reports-title')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    document.getElementById('pomec-kpi-action-card')?.addEventListener('click', () => openPomecReports(CURRENT_USER.role === 'gm' ? 'reviewed' : 'submitted'));
    document.getElementById('pomec-freshness')?.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-pomec-queue]');
        if (btn) openPomecReports(btn.dataset.pomecQueue);
    });

    document.getElementById('pomec-imports-tbody')?.addEventListener('click', async (e) => {
        const open = e.target.closest('[data-pomec-report]');
        if (open) return window.openReportDetail(Number(open.dataset.pomecReport));
        const btn = e.target.closest('[data-pomec-delete]');
        if (!btn) return;
        const id = Number(btn.dataset.pomecDelete);
        const imp = POMEC_IMPORTS.find((i) => i.id === id);
        if (!imp) return;
        const what = `${pomecLabel(imp.utility_type)} ${pomecMonthName(imp.period_month)}`;
        const question = IS_EN
            ? `Delete ${what} (${imp.total_rows} rows) from "${imp.original_filename}"?\n\nThese readings disappear from the charts. You can then upload the corrected file.`
            : `Hapus data ${what} (${imp.total_rows} baris) dari file "${imp.original_filename}"?\n\nData ini hilang dari grafik. Setelah itu file yang benar bisa diunggah lagi.`;
        if (!window.confirm(question)) return;

        btn.disabled = true;
        try {
            const res = await fetch(`/pomec/imports/${id}`, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
            });
            const data = await res.json();
            if (!res.ok) {
                window.showToast(extractErrorMessage(data, T.saveFailed), 'error');
                btn.disabled = false;
                return;
            }
            // Laporannya ikut terhapus di server.
            REPORTS_DATA = REPORTS_DATA.filter((r) => r.pomec_import_id !== id);
            removePomecImport(id);
            renderReportsTable();
            refreshKpis();
            window.showToast(data.message, 'success');
        } catch {
            window.showToast(T.networkError, 'error');
            btn.disabled = false;
        }
    });

    document.querySelectorAll('[data-pomec-view]').forEach((btn) => {
        btn.addEventListener('click', () => {
            pomecView = btn.dataset.pomecView;
            renderPomec();
        });
    });

    document.querySelectorAll('[data-pomec-metric]').forEach((btn) => btn.addEventListener('click', () => {
        pomecMetric = btn.dataset.pomecMetric;
        renderPomec();
    }));

    document.querySelectorAll('[data-pomec-chart]').forEach((btn) => btn.addEventListener('click', () => {
        pomecChartType = btn.dataset.pomecChart;
        localStorage.setItem('pomec_chart_type', pomecChartType);
        renderPomec();
        renderWastage();
        renderLostBreakage();
    }));
    document.querySelectorAll('[data-pomec-stack]').forEach((btn) => btn.addEventListener('click', () => {
        pomecStacked = btn.dataset.pomecStack === 'stack';
        localStorage.setItem('pomec_chart_stack', btn.dataset.pomecStack);
        renderPomec();
        renderWastage();
        renderLostBreakage();
    }));

    // Menu Export (<details>) ditutup setelah formatnya dipilih.
    ['excel', 'pdf'].forEach((format) => document.getElementById(`pomec-export-${format}`)?.addEventListener('click', (e) => {
        e.currentTarget.closest('details').open = false;
    }));
    document.querySelectorAll('[data-cmp-type]').forEach((btn) => btn.addEventListener('click', () => {
        pomecCmpType = btn.dataset.cmpType;
        renderPomec();
    }));
    document.querySelectorAll('[data-cmp-metric]').forEach((btn) => btn.addEventListener('click', () => {
        pomecCmpMetric = btn.dataset.cmpMetric;
        renderPomec();
    }));
    document.getElementById('pomec-cmp-rows')?.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-cmp-expand]');
        if (!btn) return;
        const type = btn.dataset.cmpExpand;
        if (!pomecCmpOpen.delete(type)) pomecCmpOpen.add(type);
        renderPomec();
    });
    ['a', 'b'].forEach((side) => document.getElementById(`pomec-cmp-${side}`)?.addEventListener('change', (e) => {
        if (side === 'a') pomecCmpA = e.target.value;
        else pomecCmpB = e.target.value;
        renderPomec();
    }));

    document.getElementById('pomec-month-filter')?.addEventListener('change', (e) => {
        pomecMonth = e.target.value;
        renderPomec();
    });

    document.querySelectorAll('[data-pomec-open]').forEach((btn) => {
        btn.addEventListener('click', () => {
            pomecType = btn.dataset.pomecOpen;
            pomecMeter = '';
            renderPomec();
        });
    });
    document.getElementById('pomec-meter-group')?.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-pomec-meter]');
        if (!btn) return;
        pomecMeter = btn.dataset.pomecMeter;
        renderPomec();
    });
    document.getElementById('pomec-ppj-toggle')?.addEventListener('click', () => {
        pomecPpj = !pomecPpj;
        localStorage.setItem('pomec_ppj', pomecPpj ? '1' : '0');
        renderPomec();
    });

    const pomecDialog = document.getElementById('pomec-upload-panel');

    // Pesan ditampilkan di dalam dialog: toast akan tertutup latar dialog.
    function showPomecMessage(message, tone = 'error') {
        const banner = document.getElementById('pomec-hash-banner');
        const tones = {
            ok: 'bg-emerald-50 border-emerald-200 text-emerald-800',
            warn: 'bg-amber-50 border-amber-200 text-amber-800',
            error: 'bg-rose-50 border-rose-200 text-crimson-dark',
        };
        banner.className = `p-3 rounded-xl border text-xs font-semibold whitespace-pre-line ${tones[tone]}`;
        banner.textContent = message;
    }

    function resetPomecPreview() {
        currentPomecPreviewToken = null;
        document.getElementById('pomec-preview-box')?.classList.add('hidden');
        document.getElementById('pomec-hash-banner')?.classList.add('hidden');
        document.getElementById('pomec-commit-btn')?.classList.add('hidden');
        document.getElementById('pomec-draft-btn')?.classList.add('hidden');
        document.getElementById('pomec-preview-btn')?.classList.remove('hidden');
    }

    function renderPomecFile() {
        const file = document.getElementById('pomec-file-input')?.files?.[0];
        const name = document.getElementById('pomec-file-name');
        const info = document.getElementById('pomec-file-info');
        if (!name || !info) return;
        name.textContent = file ? file.name : name.dataset.empty;
        info.textContent = file ? `${Math.max(1, Math.round(file.size / 1024))} KB` : info.dataset.empty;
    }

    // replace = laporan yang dikembalikan HOD: jenis dan bulan dikunci, isi batch lamanya diganti.
    function openPomecUpload(replace = null) {
        if (!pomecDialog) return;
        const typeEl = document.getElementById('pomec-utility-type');
        const monthEl = document.getElementById('pomec-period-month');
        const imp = replace ? POMEC_IMPORTS.find((i) => i.id === replace.pomec_import_id) : null;
        pomecReplace = replace && imp ? { id: replace.id, type: imp.utility_type, month: imp.period_month } : null;
        if (pomecReplace) {
            typeEl.value = pomecReplace.type;
            monthEl.value = pomecReplace.month;
        } else if (pomecType !== 'all') {
            // Ikuti utilitas yang sedang dilihat.
            typeEl.value = pomecType;
        }
        typeEl.disabled = !!pomecReplace;
        monthEl.disabled = !!pomecReplace;
        const subtitle = document.getElementById('pomec-upload-subtitle');
        subtitle.dataset.default ??= subtitle.textContent;
        document.getElementById('pomec-upload-title').textContent = pomecReplace
            ? `${IS_EN ? 'Re-upload Correction' : 'Unggah Ulang Perbaikan'} · ${replace.report_code}`
            : (IS_EN ? 'Upload Daily Data' : 'Unggah Data Harian');
        subtitle.textContent = pomecReplace
            ? `${IS_EN ? 'HOD note' : 'Catatan HOD'}: ${replace.review_note || '-'} ${IS_EN ? 'The corrected file replaces this report\'s data and is sent back to the HOD.' : 'File perbaikan menggantikan isi laporan ini dan dikirim ulang ke HOD.'}`
            : subtitle.dataset.default;
        pomecDialog.showModal();
    }

    document.getElementById('pomec-upload-toggle')?.addEventListener('click', () => openPomecUpload());
    pomecDialog?.querySelectorAll('[data-pomec-close]').forEach((btn) => btn.addEventListener('click', () => pomecDialog.close()));
    pomecDialog?.addEventListener('close', () => {
        document.getElementById('pomec-preview-form').reset();
        pomecReplace = null;
        document.getElementById('pomec-utility-type').disabled = false;
        document.getElementById('pomec-period-month').disabled = false;
        renderPomecFile();
        resetPomecPreview();
    });

    // Pilihan berubah = preview lama tidak berlaku lagi.
    document.getElementById('pomec-preview-form')?.addEventListener('change', () => {
        renderPomecFile();
        resetPomecPreview();
    });

    document.getElementById('pomec-preview-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.target);
        if (pomecReplace) {
            // Isian yang dikunci tidak ikut terkirim, jadi diisi manual.
            fd.set('utility_type', pomecReplace.type);
            fd.set('period_month', pomecReplace.month);
            fd.set('replace_report_id', pomecReplace.id);
        }
        const btn = document.getElementById('pomec-preview-btn');
        const label = btn.textContent;
        btn.disabled = true;
        btn.textContent = btn.dataset.busy;
        resetPomecPreview();

        try {
            const res = await fetch('/pomec/preview', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
                body: fd,
            });
            const data = await res.json();
            if (!res.ok) {
                showPomecMessage(extractErrorMessage(data, T.saveFailed));
                return;
            }

            currentPomecPreviewToken = data.preview_token;
            const p = data.preview;
            const rows = p.rows || [];
            const canSave = !p.is_duplicate_file && p.valid_count > 0;

            const dateLabel = (d) => formatWitaDateLabel(d, IS_EN);
            const dateList = (dates) => {
                const unique = [...new Set(dates)].sort();
                return unique.length > 4
                    ? `${dateLabel(unique[0])} … ${dateLabel(unique[unique.length - 1])} (${unique.length} ${IS_EN ? 'dates' : 'tanggal'})`
                    : unique.map(dateLabel).join(', ');
            };

            // Pemeriksaan untuk unggahan harian: baru, sudah tersimpan, berbeda, bermasalah, tanggal terlewat.
            let message;
            let tone = 'error';
            if (p.is_duplicate_file) {
                message = IS_EN
                    ? `This exact file was already uploaded (${p.duplicate_batch}). Nothing new to save.`
                    : `File yang sama persis sudah pernah diunggah (${p.duplicate_batch}). Tidak ada data baru untuk disimpan.`;
                tone = 'warn';
            } else if (!rows.length) {
                message = (p.errors || []).join(' ');
            } else {
                const newDates = rows.filter((r) => r.status === 'valid').map((r) => r.reading_date);
                const total = `${pomecQty(p.total_usage)} ${pomecUnit(p.utility_type)}${p.total_cost === null ? '' : ` · ${pomecRupiah(p.total_cost)}`}`;
                const lines = [];
                if (p.valid_count) {
                    lines.push(IS_EN
                        ? `New: ${p.valid_count} rows (${dateList(newDates)}), total ${total}.`
                        : `Baru: ${p.valid_count} data (${dateList(newDates)}), total ${total}.`);
                } else {
                    lines.push(p.last_saved_date
                        ? (IS_EN ? `No new dates. Data up to ${dateLabel(p.last_saved_date)} is already saved.` : `Tidak ada tanggal baru. Data s/d ${dateLabel(p.last_saved_date)} sudah tersimpan.`)
                        : (IS_EN ? 'No rows can be saved.' : 'Tidak ada data yang bisa disimpan.'));
                }
                if (p.existing_count) lines.push(IS_EN ? `${p.existing_count} rows already saved earlier, skipped.` : `${p.existing_count} data sudah tersimpan sebelumnya, dilewati.`);
                if (p.changed_count) lines.push(IS_EN ? `${p.changed_count} rows differ from what is saved and are not overwritten.` : `${p.changed_count} data berbeda dengan yang tersimpan dan tidak ditimpa.`);
                if (p.error_count) lines.push(IS_EN ? `${p.error_count} rows have problems and are skipped.` : `${p.error_count} data bermasalah dan dilewati.`);
                if (p.missing_dates?.length) {
                    lines.push(IS_EN
                        ? `Missing dates: ${dateList(p.missing_dates)}. Not saved yet and not readable in the file (incomplete meter readings?).`
                        : `Tanggal terlewat: ${dateList(p.missing_dates)}. Belum tersimpan dan tidak terbaca di file (angka meter belum lengkap?).`);
                }
                message = lines.join('\n');
                // Hijau hanya kalau semuanya beres; sudah-tersimpan saja bukan masalah.
                const warnings = p.changed_count || p.error_count || p.missing_dates?.length;
                tone = canSave && !warnings ? 'ok' : 'warn';
            }
            showPomecMessage(message, tone);

            // Data yang sudah tersimpan tidak perlu ditampilkan; yang perlu perhatian di atas.
            const statusLabel = IS_EN
                ? { valid: 'New', changed: 'Differs', error: 'Problem' }
                : { valid: 'Baru', changed: 'Berbeda', error: 'Bermasalah' };
            const statusTone = { valid: 'bg-emerald-50 text-emerald-700', changed: 'bg-amber-50 text-amber-800', error: 'bg-rose-50 text-crimson-dark' };
            const rank = { error: 0, changed: 1, valid: 2 };
            const shown = rows.filter((r) => r.status !== 'existing')
                .sort((a, b) => rank[a.status] - rank[b.status] || a.reading_date.localeCompare(b.reading_date));
            document.getElementById('pomec-preview-rows').innerHTML = shown.map((r) => `
                <tr>
                    <td class="py-2.5 px-4 font-mono-num whitespace-nowrap">${escapeHtml(dateLabel(r.reading_date))}</td>
                    <td class="py-2.5 px-4">
                        <div class="font-medium text-navy">${escapeHtml(r.meter_name)}</div>
                        ${r.errors?.length ? `<div class="text-2xs mt-0.5 ${r.status === 'changed' ? 'text-amber-800' : 'text-crimson-dark'}">${escapeHtml(r.errors.join(', '))}</div>` : ''}
                    </td>
                    <td class="py-2.5 px-4 text-right font-mono-num whitespace-nowrap">${pomecQty(r.total_usage)} ${pomecUnit(p.utility_type)}${r.cost === null ? '' : `<div class="text-2xs text-slate-500">${pomecRupiah(r.cost)}</div>`}${r.stock_full == null ? '' : `<div class="text-2xs text-slate-500">${IS_EN ? 'in' : 'masuk'} ${r.qty_received} · ${IS_EN ? 'full' : 'penuh'} ${r.stock_full} · ${IS_EN ? 'empty' : 'kosong'} ${r.stock_empty ?? '-'}</div>`}</td>
                    <td class="py-2.5 px-4 whitespace-nowrap">
                        <span class="px-2 py-0.5 rounded-full text-2xs font-semibold ${statusTone[r.status]}">${statusLabel[r.status]}</span>
                    </td>
                </tr>
            `).join('');

            // "Periksa File" diganti tombol simpan kalau ada data baru: draft dulu, atau langsung ke HOD.
            const commit = document.getElementById('pomec-commit-btn');
            const draft = document.getElementById('pomec-draft-btn');
            commit.disabled = false;
            draft.disabled = false;
            commit.textContent = pomecReplace
                ? (IS_EN ? 'Send Correction to HOD' : 'Kirim Ulang ke HOD')
                : (IS_EN ? 'Save & Submit to HOD' : 'Simpan & Kirim ke HOD');
            commit.classList.toggle('hidden', !canSave);
            draft.classList.toggle('hidden', !canSave || !!pomecReplace);
            btn.classList.toggle('hidden', canSave);
            document.getElementById('pomec-preview-box').classList.toggle('hidden', !shown.length || p.is_duplicate_file);
        } catch {
            showPomecMessage(T.networkError);
        } finally {
            btn.disabled = false;
            btn.textContent = label;
        }
    });

    async function commitPomec(intent) {
        if (!currentPomecPreviewToken) return;
        const btn = document.getElementById(intent === 'draft' ? 'pomec-draft-btn' : 'pomec-commit-btn');
        btn.disabled = true;
        try {
            const res = await fetch('/pomec/commit', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
                body: JSON.stringify({ preview_token: currentPomecPreviewToken, intent }),
            });
            const data = await res.json();
            if (!res.ok) {
                showPomecMessage(extractErrorMessage(data, T.saveFailed));
                btn.disabled = false;
                return;
            }
            pomecDialog.close();
            applyPomecCommit(data);
        } catch {
            showPomecMessage(T.networkError);
            btn.disabled = false;
        }
    }
    document.getElementById('pomec-commit-btn')?.addEventListener('click', () => commitPomec('submit'));
    document.getElementById('pomec-draft-btn')?.addEventListener('click', () => commitPomec('draft'));

    // Hasil simpan (unggah Excel maupun input manual) dimasukkan ke state halaman.
    function applyPomecCommit(data) {
        window.showToast(data.message, 'success');
        if (data.replaced_import_id) {
            POMEC_RECORDS = POMEC_RECORDS.filter((r) => r.pomec_import_id !== data.replaced_import_id);
            POMEC_IMPORTS = POMEC_IMPORTS.filter((i) => i.id !== data.replaced_import_id);
        }
        if (data.import) {
            POMEC_RECORDS = [...(data.import.records || []), ...POMEC_RECORDS];
            POMEC_IMPORTS.unshift(data.import);
            // Dari Kontrol tetap di daftar laporan; dari tab lain langsung tampilkan data yang baru disimpan.
            if (pomecType !== 'control') pomecType = data.import.utility_type;
            pomecMonth = data.import.period_month;
        }
        if (data.report) upsertReportInState(data.report);
        renderPomec();
        renderPomecImports();
    }

    // Tambah data manual: kolom yang tampil mengikuti utilitas (listrik LWBP/WBP, biaya hanya listrik & air).
    const manualDialog = document.getElementById('pomec-manual-panel');
    if (manualDialog) {
        const form = document.getElementById('pomec-manual-form');
        const typeSelect = document.getElementById('pomec-manual-type');
        const meterSelect = document.getElementById('pomec-manual-meter');
        const errorBox = document.getElementById('pomec-manual-error');
        const meters = JSON.parse(manualDialog.dataset.meters);
        const showError = (text) => {
            errorBox.textContent = text || '';
            errorBox.classList.toggle('hidden', !text);
        };
        const usageInput = form.elements.total_usage;
        const costInput = form.elements.cost;
        const rateHint = document.getElementById('pomec-manual-rate-hint');
        let costTouched = false;
        const autoFillFuelCost = () => {
            const option = typeSelect.selectedOptions[0];
            const unitPrice = Number(option?.dataset.unitPrice || 0);
            if (!unitPrice || costTouched) return;
            const usage = Number(usageInput?.value);
            if (usageInput?.value !== '' && !Number.isNaN(usage) && usage >= 0) {
                costInput.value = Math.round(usage * unitPrice);
            } else {
                costInput.value = '';
            }
        };
        const syncFields = () => {
            const type = typeSelect.value;
            const option = typeSelect.selectedOptions[0];
            meterSelect.innerHTML = meters[type].map((m) => `<option>${escapeHtml(m)}</option>`).join('');
            document.getElementById('pomec-manual-unit').textContent = option.dataset.unit;
            const show = { electricity: type === 'electricity', usage: type !== 'electricity', cost: option.dataset.cost === '1' };
            form.querySelectorAll('[data-manual-for]').forEach((label) => {
                const on = show[label.dataset.manualFor];
                label.classList.toggle('hidden', !on);
                const input = label.querySelector('input');
                input.required = on;
                input.disabled = !on;
            });
            const unitPrice = Number(option?.dataset.unitPrice || 0);
            if (rateHint) {
                rateHint.classList.toggle('hidden', !unitPrice);
                if (unitPrice) {
                    rateHint.textContent = `${IS_EN ? 'Default rate' : 'Tarif standar'}: ${pomecRupiah(unitPrice)}/${option.dataset.unit}`;
                }
            }
            costTouched = false;
            autoFillFuelCost();
        };
        usageInput?.addEventListener('input', autoFillFuelCost);
        costInput?.addEventListener('input', () => { costTouched = costInput.value !== ''; });
        typeSelect.addEventListener('change', syncFields);
        manualDialog.querySelectorAll('[data-pomec-manual-close]').forEach((b) => b.addEventListener('click', () => manualDialog.close()));

        const replaceInput = form.querySelector('[name="replace_report_id"]');
        const fixNote = document.getElementById('pomec-manual-fix-note');
        const setFixMode = (rpt) => {
            replaceInput.value = rpt ? rpt.id : '';
            fixNote.classList.toggle('hidden', !rpt);
            if (rpt) {
                fixNote.innerHTML = `<strong>${IS_EN ? 'Fixing' : 'Memperbaiki'} ${escapeHtml(rpt.report_code)}.</strong> `
                    + (rpt.review_note ? `${IS_EN ? 'Note' : 'Catatan'}: ${escapeHtml(rpt.review_note)}` : '');
            }
            // Draft tidak dipakai untuk perbaikan: hasilnya langsung dikirim ulang ke HOD.
            form.querySelector('button[value="draft"]')?.classList.toggle('hidden', !!rpt);
        };

        // Perbaiki laporan input manual yang dikembalikan HOD/GM: form terisi nilai lama.
        window.openPomecManualFix = function (rpt) {
            const record = POMEC_RECORDS.find((r) => r.pomec_import_id === rpt.pomec_import_id);
            if (!record) return window.showToast(IS_EN ? 'Data for this report was not found.' : 'Data laporan ini tidak ditemukan.', 'error');
            form.reset();
            typeSelect.value = record.utility_type;
            syncFields();
            meterSelect.value = record.meter_name;
            const set = (name, value) => { const el = form.elements[name]; if (el && value !== null && value !== undefined) el.value = value; };
            set('reading_date', String(record.reading_date).slice(0, 10));
            set('lwbp_value', record.lwbp_value);
            set('wbp_value', record.wbp_value);
            set('total_usage', record.total_usage);
            set('cost', record.cost === null ? null : Math.round(record.cost));
            set('notes', record.notes);
            setFixMode(rpt);
            showError('');
            manualDialog.showModal();
        };

        document.getElementById('pomec-manual-toggle')?.addEventListener('click', () => {
            form.reset();
            setFixMode(null);
            // Mulai dari utilitas yang sedang dibuka, kalau ada.
            if (POMEC_TYPES[pomecType]) typeSelect.value = pomecType;
            syncFields();
            showError('');
            manualDialog.showModal();
        });

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const buttons = form.querySelectorAll('button[type="submit"]');
            const body = new FormData(form);
            body.set('intent', e.submitter?.value || 'submit');
            buttons.forEach((b) => { b.disabled = true; });
            showError('');
            try {
                const res = await fetch('/pomec/manual', { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' }, body });
                const data = await res.json();
                if (!res.ok) return showError(extractErrorMessage(data, T.saveFailed));
                manualDialog.close();
                applyPomecCommit(data);
            } catch {
                showError(T.networkError);
            } finally {
                buttons.forEach((b) => { b.disabled = false; });
            }
        });
    }

    // -------------------------------------------------------------------------
    // 7. Topology, Profile Password & Admin Controls
    // -------------------------------------------------------------------------
    window.openTopologyEditor = function (comp) {
        document.getElementById('topo-id').value = comp.id;
        document.getElementById('topo-modal-title').textContent = comp.name;
        document.getElementById('topo-status').value = comp.status;
        document.getElementById('topo-gm-id').value = comp.gm_summary;
        document.getElementById('topo-gm-en').value = comp.gm_summary_en;
        document.getElementById('topo-it-detail').value = comp.it_technical_detail;
        document.getElementById('topo-host').value = comp.host_or_endpoint || '';
        window.openModal('modal-topology-edit');
    };

    document.getElementById('topology-edit-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const id = document.getElementById('topo-id').value;
        const res = await fetch(`/topology/${id}`, {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
            body: JSON.stringify({
                status: document.getElementById('topo-status').value,
                gm_summary: document.getElementById('topo-gm-id').value,
                gm_summary_en: document.getElementById('topo-gm-en').value,
                it_technical_detail: document.getElementById('topo-it-detail').value,
                host_or_endpoint: document.getElementById('topo-host').value,
            }),
        });
        const data = await res.json();
        if (!res.ok) return window.showToast(extractErrorMessage(data, T.saveFailed), 'error');
        window.showToast(data.message, 'success');
        window.closeModal('modal-topology-edit');
        setTimeout(() => { window.location.href = '/?tab=topology'; }, 350);
    });

    window.runTopologyHealthCheck = async function () {
        try {
            const res = await fetch('/topology/healthcheck', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
            });
            const data = await res.json();
            if (!res.ok) return window.showToast(extractErrorMessage(data, T.saveFailed), 'error');
            window.showToast(data.message, 'success');
            setTimeout(() => { window.location.href = '/?tab=topology'; }, 350);
        } catch {
            window.showToast(T.networkError, 'error');
        }
    };

    document.getElementById('change-password-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        showInlineError('cp-form-error', '');
        const res = await fetch('/profile/password', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
            body: JSON.stringify({
                current_password: document.getElementById('cp-current').value,
                password: document.getElementById('cp-new').value,
                password_confirmation: document.getElementById('cp-confirm').value,
            }),
        });
        const data = await res.json();
        if (!res.ok) return showInlineError('cp-form-error', extractErrorMessage(data, T.saveFailed));
        window.showToast(data.message, 'success');
        e.target.reset();
        window.closeModal('modal-change-password');
    });

    window.generateStrongPassword = function (inputId) {
        const upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        const lower = 'abcdefghijkmnopqrstuvwxyz';
        const nums = '23456789';
        const all = upper + lower + nums;
        let pwd = upper[Math.floor(Math.random() * upper.length)]
            + lower[Math.floor(Math.random() * lower.length)]
            + nums[Math.floor(Math.random() * nums.length)];
        for (let i = 0; i < 7; i++) {
            pwd += all[Math.floor(Math.random() * all.length)];
        }
        const el = document.getElementById(inputId);
        if (el) {
            el.value = pwd;
            el.select?.();
        }
    };

    function refreshAdminStats() {
        const t = document.getElementById('admin-stat-total');
        const a = document.getElementById('admin-stat-active');
        const i = document.getElementById('admin-stat-inactive');
        const s = document.getElementById('admin-stat-sessions');
        if (t) t.textContent = MANAGED_USERS.length;
        if (a) a.textContent = MANAGED_USERS.filter((u) => u.is_active).length;
        if (i) i.textContent = MANAGED_USERS.filter((u) => !u.is_active).length;
        if (s) s.textContent = MANAGED_USERS.reduce((acc, u) => acc + Number(u.active_sessions_count || 0), 0);
    }

    function renderAdminUsers() {
        const tbody = document.getElementById('admin-users-tbody');
        const emptyEl = document.getElementById('admin-users-empty');
        if (!tbody) return;

        const q = adminFilterState.search.trim().toLowerCase();
        const filtered = MANAGED_USERS.filter((u) => {
            if (adminFilterState.role && u.role !== adminFilterState.role) return false;
            if (adminFilterState.dept) {
                const matchPrimary = String(u.department_id || '') === adminFilterState.dept;
                const matchExtra = Array.isArray(u.extra_permissions) && u.extra_permissions.some((p) => String(p.department_id) === adminFilterState.dept);
                if (!matchPrimary && !matchExtra) return false;
            }
            if (adminFilterState.status === 'active' && !u.is_active) return false;
            if (adminFilterState.status === 'inactive' && u.is_active) return false;
            if (q) {
                const extraStr = (u.extra_permissions || []).map((p) => `${p.department?.code || ''} ${p.department?.name || ''}`).join(' ');
                const hay = `${u.name} ${u.email} ${u.role} ${u.department?.code || ''} ${u.department?.name || ''} ${extraStr}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });

        const uCountEl = document.getElementById('admin-users-count');
        if (uCountEl) uCountEl.textContent = `${filtered.length}/${MANAGED_USERS.length}`;
        const hasAdminFilter = !!(q || adminFilterState.role || adminFilterState.dept || adminFilterState.status !== 'all');
        document.getElementById('admin-users-reset-btn')?.classList.toggle('hidden', !hasAdminFilter);

        emptyEl?.classList.toggle('hidden', filtered.length > 0);

        const roleBadges = {
            gm: 'bg-navy text-white',
            hod: 'bg-teal/10 text-teal border border-teal/20',
            staff: 'bg-slate-100 text-slate-700 border border-slate-200',
            it_admin: 'bg-amber-50 text-amber-800 border border-amber-200',
        };

        const pageUsers = paginateAndSort(
            filtered,
            tableStates.users,
            JSON.stringify(adminFilterState),
            {
                name: (u) => u.name || '',
                role: (u) => u.role || '',
                department: (u) => ['gm', 'it_admin'].includes(u.role) ? 'Executive' : (u.department?.name || ''),
                last_login_at: (u) => u.last_login_at || '',
                is_active: (u) => u.is_active ? 1 : 0,
            },
            'admin-users-pagination',
            renderAdminUsers
        );

        tbody.innerHTML = pageUsers.map((u) => {
            const initials = escapeHtml((u.name || 'U').slice(0, 2).toUpperCase());
            const isSelf = u.id === CURRENT_USER.id;
            const deptText = ['gm', 'it_admin'].includes(u.role)
                ? (IS_EN ? 'Executive (All Departments)' : 'Executive (Semua Departemen)')
                : (u.department ? `${u.department.name} (${u.department.code})` : '-');
            const lastLogin = u.last_login_at ? formatWita(u.last_login_at, true) : (IS_EN ? 'Never' : 'Belum pernah');
            const sessions = Number(u.active_sessions_count || 0);
            const extraPerms = Array.isArray(u.extra_permissions) ? u.extra_permissions : [];
            const permColors = {
                review: 'bg-emerald-50 text-emerald-700 border-emerald-200',
                input: 'bg-cyan-50 text-teal border-cyan-200',
                read: 'bg-slate-100 text-slate-600 border-slate-200',
            };
            const permBadgesHtml = (u.is_read_only || extraPerms.length > 0)
                ? `<div class="flex flex-wrap gap-1 mt-1">
                    ${u.is_read_only ? '<span class="px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200 text-slate-600 font-mono-num text-2xs font-semibold">PRIMARY: READ-ONLY</span>' : ''}
                    ${extraPerms.map((p) => `<span class="px-1.5 py-0.5 rounded border font-mono-num text-2xs font-semibold ${permColors[p.access_level] || permColors.read}">+${escapeHtml(p.department?.code || p.department_id)}: ${escapeHtml((p.access_level || '').toUpperCase())}</span>`).join('')}
                </div>`
                : '';

            return `<tr class="hover:bg-slate-50/70 transition">
                <td class="py-3.5 px-4 align-middle min-w-[230px]">
                    <div class="flex items-center gap-3">
                        <span class="w-8 h-8 rounded-xl bg-navy/10 text-navy font-heading font-bold text-xs flex items-center justify-center shrink-0">${initials}</span>
                        <div class="min-w-0">
                            <div class="font-semibold text-navy flex items-center gap-1.5">
                                <span class="truncate">${escapeHtml(u.name)}</span>
                                ${isSelf ? `<span class="text-2xs px-1.5 py-0.5 rounded bg-teal/10 text-teal font-semibold">${IS_EN ? 'You' : 'Anda'}</span>` : ''}
                            </div>
                            <div class="font-mono-num text-2xs text-slate-500 truncate mt-0.5">${escapeHtml(u.email)}</div>
                        </div>
                    </div>
                </td>
                <td class="py-3.5 px-4 align-middle whitespace-nowrap">
                    <span class="px-2.5 py-1 rounded-full text-2xs font-mono-num font-semibold ${roleBadges[u.role] || roleBadges.staff}">
                        ${escapeHtml((u.role || '').toUpperCase())}
                    </span>
                </td>
                <td class="py-3.5 px-4 align-middle min-w-[200px] space-y-1">
                    <div class="text-slate-700 font-medium">${escapeHtml(deptText)}</div>
                    ${permBadgesHtml}
                </td>
                <td class="py-3.5 px-4 align-middle whitespace-nowrap">
                    <div class="font-mono-num text-2xs text-slate-700">${escapeHtml(lastLogin)}</div>
                    <div class="text-2xs text-slate-400 font-mono-num mt-0.5">
                        ${sessions > 0 ? `<span class="text-emerald-700 font-semibold">${sessions} ${IS_EN ? 'active session(s)' : 'sesi aktif'}</span>` : (IS_EN ? '0 active sessions' : '0 sesi aktif')}
                        ${u.last_login_ip ? ` &bull; ${escapeHtml(u.last_login_ip)}` : ''}
                    </div>
                </td>
                <td class="py-3.5 px-4 align-middle whitespace-nowrap">
                    <button type="button" onclick="toggleAdminUserStatus(${u.id})" ${isSelf ? 'disabled' : ''}
                        title="${isSelf ? (IS_EN ? 'Cannot deactivate own account' : 'Tidak dapat menonaktifkan akun sendiri') : (IS_EN ? 'Click to toggle status' : 'Klik untuk ubah status')}"
                        class="px-2.5 py-1 rounded-full text-2xs font-semibold border transition ${isSelf ? 'opacity-70 cursor-not-allowed' : 'cursor-pointer'} ${u.is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100' : 'bg-rose-50 text-crimson-dark border-rose-200 hover:bg-rose-100'}">
                        ${u.is_active ? (IS_EN ? 'Active' : 'Aktif') : (IS_EN ? 'Inactive' : 'Nonaktif')}
                    </button>
                </td>
                <td class="py-3.5 px-4 align-middle text-right whitespace-nowrap">
                    <div class="inline-flex items-center justify-end gap-1.5">
                        <button type="button" onclick="openUserModalById(${u.id})" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-navy hover:text-white text-navy font-semibold transition cursor-pointer">
                            ${T.edit}
                        </button>
                        <button type="button" onclick="openAdminResetPasswordModalById(${u.id})" class="px-3 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-600 hover:text-white text-amber-800 font-semibold transition cursor-pointer">
                            Reset PW
                        </button>
                        ${(!isSelf && sessions > 0) ? `
                            <button type="button" onclick="revokeAdminUserSessions(${u.id})" class="px-2.5 py-1.5 rounded-lg bg-teal/10 hover:bg-teal hover:text-white text-teal font-semibold transition cursor-pointer">
                                ${IS_EN ? 'Kick' : 'Putus Sesi'}
                            </button>` : ''}
                        ${!isSelf ? `
                            <button type="button" onclick="openDeleteUserModal(${u.id})" class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-crimson hover:text-white text-crimson-dark font-semibold transition cursor-pointer">
                                ${T.del}
                            </button>` : ''}
                    </div>
                </td>
            </tr>`;
        }).join('');

        refreshAdminStats();
    }

    function isAuditAlertEvent(log) {
        const ev = String(log?.event || '').toLowerCase();
        return ev.includes('fail') || ev.includes('block') || ev.includes('delete') || ev.includes('revoke') || ev.includes('disable') || ev.includes('denied');
    }

    function auditModuleBadgeCss(moduleName) {
        const map = {
            Auth: 'bg-navy/10 text-navy border-navy/30',
            RBAC: 'bg-amber-50 text-amber-800 border-amber-200',
            Reports: 'bg-emerald-50 text-emerald-700 border-emerald-200',
            POMEC: 'bg-cyan-50 text-teal border-cyan-200',
            Topology: 'bg-slate-100 text-slate-700 border-slate-200',
            Chatbot: 'bg-teal/10 text-teal border-teal/20',
            Templates: 'bg-slate-100 text-navy border-slate-200',
            Database: 'bg-rose-50 text-crimson-dark border-rose-200',
        };
        return map[moduleName] || 'bg-slate-100 text-slate-700 border-slate-200';
    }

    function auditEventBadgeCss(log) {
        if (isAuditAlertEvent(log)) return 'bg-rose-50 text-crimson-dark border-rose-200';
        const ev = String(log?.event || '').toLowerCase();
        if (ev.includes('created') || ev.includes('review') || ev.includes('enabled') || ev.includes('restore')) {
            return 'bg-emerald-50 text-emerald-700 border-emerald-200';
        }
        return 'bg-slate-100 text-navy border-slate-200';
    }

    function syncAuditModulePills() {
        document.querySelectorAll('.audit-module-pill').forEach((btn) => {
            const active = (btn.dataset.auditModule || '') === auditModuleFilter;
            btn.className = 'audit-module-pill px-3 py-1 rounded-xl text-xs font-semibold border transition cursor-pointer ' +
                (active ? 'bg-navy text-white border-navy' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100');
        });
    }

    function getFilteredAuditLogs() {
        const q = auditSearchQuery.trim().toLowerCase();
        return AUDIT_LOGS.filter((log) => {
            if (auditModuleFilter && log.module !== auditModuleFilter) return false;
            const actorName = log.user?.name || 'System/Guest';
            if (auditActorFilter && actorName !== auditActorFilter) return false;
            if (auditSeverityFilter === 'alert' && !isAuditAlertEvent(log)) return false;
            if (auditSeverityFilter === 'security' && log.module !== 'Auth' && log.module !== 'RBAC') return false;
            if (auditSeverityFilter === 'data' && log.module !== 'Reports' && log.module !== 'POMEC' && log.module !== 'Templates') return false;
            if (auditDateFrom && formatWitaIsoDate(log.created_at) < auditDateFrom) return false;
            if (q) {
                const metaText = log.metadata ? JSON.stringify(log.metadata) : '';
                const hay = `${log.event || ''} ${log.description || ''} ${actorName} ${log.user?.email || ''} ${log.module || ''} ${log.ip_address || ''} ${metaText}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });
    }

    function renderAdminAuditLogs() {
        const listEl = document.getElementById('admin-audit-list');
        if (!listEl) return;

        syncAuditModulePills();
        const filtered = getFilteredAuditLogs();

        const setElText = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.textContent = String(val);
        };
        setElText('admin-audit-count', filtered.length);
        setElText('audit-kpi-total', filtered.length);
        setElText('audit-kpi-security', filtered.filter((l) => l.module === 'Auth' || l.module === 'RBAC').length);
        setElText('audit-kpi-ops', filtered.filter((l) => l.module === 'Reports' || l.module === 'POMEC').length);
        setElText('audit-kpi-alerts', filtered.filter(isAuditAlertEvent).length);

        const resetBtn = document.getElementById('admin-audit-reset-btn');
        const hasFilters = Boolean(auditModuleFilter || auditSearchQuery.trim() || auditActorFilter || auditSeverityFilter || auditDateFrom);
        if (resetBtn) resetBtn.classList.toggle('hidden', !hasFilters);

        if (filtered.length === 0) {
            const msg = AUDIT_LOGS.length === 0 && !hasFilters
                ? (IS_EN ? 'No audit events recorded yet.' : 'Belum ada aktivitas audit tercatat.')
                : (IS_EN ? 'No audit entries match your filter criteria.' : 'Belum ada catatan audit yang cocok dengan kriteria filter.');
            listEl.innerHTML = `<tr><td colspan="5" class="py-10 text-center text-xs text-slate-400">${msg}</td></tr>`;
            renderPaginationFooter('admin-audit-pagination', tableStates.audit, 0, 1, 0, 0, renderAdminAuditLogs);
            return;
        }

        const filterSig = `${auditModuleFilter}|${auditSearchQuery.trim().toLowerCase()}|${auditActorFilter}|${auditSeverityFilter}|${auditDateFrom}`;
        const pageLogs = paginateAndSort(
            filtered,
            tableStates.audit,
            filterSig,
            {
                created_at: (l) => l.created_at || '',
                module: (l) => l.module || '',
                event: (l) => l.event || '',
                actor: (l) => l.user?.name || 'System/Guest',
            },
            'admin-audit-pagination',
            renderAdminAuditLogs
        );

        listEl.innerHTML = pageLogs.map((log) => {
            const actorName = log.user?.name || 'System/Guest';
            const metaKeys = log.metadata && typeof log.metadata === 'object' ? Object.keys(log.metadata) : [];
            const metaBtn = metaKeys.length > 0
                ? `<button type="button" onclick="openAuditDetailModal(${Number(log.id)})" class="mt-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-100 hover:bg-navy hover:text-white text-2xs font-mono-num font-semibold text-teal border border-slate-200 transition cursor-pointer">Payload (${metaKeys.length})</button>`
                : '';

            return `
                <tr class="hover:bg-slate-50/70 transition">
                    <td class="py-3.5 px-5 align-top whitespace-nowrap font-mono-num text-2xs text-slate-500">${escapeHtml(formatWita(log.created_at, true))}</td>
                    <td class="py-3.5 px-5 align-top whitespace-nowrap">
                        <span class="px-2 py-0.5 rounded-full text-2xs font-mono-num font-semibold border ${auditModuleBadgeCss(log.module)}">${escapeHtml(log.module || '-')}</span>
                    </td>
                    <td class="py-3.5 px-5 align-top whitespace-nowrap">
                        <span class="px-2 py-0.5 rounded-lg text-2xs font-mono-num font-semibold border ${auditEventBadgeCss(log)}">${escapeHtml(log.event || '-')}</span>
                    </td>
                    <td class="py-3.5 px-5 align-top whitespace-nowrap">
                        <div class="font-semibold text-navy">${escapeHtml(actorName)}</div>
                        <div class="font-mono-num text-2xs text-slate-400 mt-0.5">${escapeHtml(log.ip_address || '-')}</div>
                    </td>
                    <td class="py-3.5 px-5 align-top text-slate-600 leading-snug max-w-md">
                        <div>${escapeHtml(log.description || '-')}</div>
                        ${metaBtn}
                    </td>
                </tr>`;
        }).join('');
    }

    function renderAuditWorkflowLogs() {
        const tbody = document.getElementById('audit-workflow-tbody');
        if (!tbody) return;

        const q = auditWorkflowSearch.trim().toLowerCase();
        const filtered = REPORT_HISTORIES.filter((h) => {
            if (auditWorkflowActionFilter && h.action !== auditWorkflowActionFilter) return false;
            if (q) {
                const hay = `${h.report?.report_code || ''} ${h.report?.department?.code || ''} ${h.user?.name || ''} ${h.action || ''} ${h.note || ''}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });

        const countEl = document.getElementById('audit-workflow-count');
        if (countEl) countEl.textContent = filtered.length;

        if (filtered.length === 0) {
            const hasWfFilter = Boolean(auditWorkflowActionFilter || q);
            const msg = REPORT_HISTORIES.length === 0 && !hasWfFilter
                ? (IS_EN ? 'No workflow history recorded yet.' : 'Belum ada jejak revisi laporan tercatat.')
                : (IS_EN ? 'No workflow audit entries match your filter.' : 'Tidak ada jejak revisi laporan yang cocok.');
            tbody.innerHTML = `<tr><td colspan="6" class="py-10 text-center text-slate-400">${msg}</td></tr>`;
            renderPaginationFooter('audit-workflow-pagination', tableStates.auditWorkflow, 0, 1, 0, 0, renderAuditWorkflowLogs);
            return;
        }

        const pageItems = paginateAndSort(
            filtered,
            tableStates.auditWorkflow,
            `${auditWorkflowActionFilter}|${q}`,
            { created_at: (h) => h.created_at || '' },
            'audit-workflow-pagination',
            renderAuditWorkflowLogs
        );

        const actionCss = {
            approved: 'bg-emerald-50 text-emerald-700 border-emerald-200',
            returned_by_gm: 'bg-rose-50 text-crimson-dark border-rose-200',
            reviewed: 'bg-cyan-50 text-teal border-cyan-200',
            submitted: 'bg-amber-50 text-amber-800 border-amber-200',
            returned: 'bg-rose-50 text-crimson-dark border-rose-200',
            in_review: 'bg-cyan-50 text-teal border-cyan-200',
        };

        tbody.innerHTML = pageItems.map((h) => `
            <tr class="hover:bg-slate-50/70 transition">
                <td class="py-3.5 px-5 font-mono-num text-2xs text-slate-500 whitespace-nowrap">${escapeHtml(formatWita(h.created_at, true))}</td>
                <td class="py-3.5 px-5 font-mono-num font-semibold text-navy whitespace-nowrap">${escapeHtml(h.report?.report_code || '-')}</td>
                <td class="py-3.5 px-5 whitespace-nowrap">
                    <span class="px-2 py-0.5 rounded-md bg-slate-100 text-navy font-mono-num text-2xs font-semibold">${escapeHtml(h.report?.department?.code || '-')}</span>
                </td>
                <td class="py-3.5 px-5 whitespace-nowrap">
                    <span class="px-2.5 py-0.5 rounded-full text-2xs font-semibold border ${actionCss[h.action] || 'bg-slate-100 text-slate-700 border-slate-200'}">${escapeHtml(String(h.action || '').toUpperCase())}</span>
                </td>
                <td class="py-3.5 px-5 text-slate-700 font-medium whitespace-nowrap">${escapeHtml(h.user?.name || 'System')}</td>
                <td class="py-3.5 px-5 text-slate-600">${escapeHtml(h.note || '-')}</td>
            </tr>`).join('');
    }

    window.switchAuditSubTab = function (subKey) {
        const isWorkflow = subKey === 'workflow';
        document.getElementById('audit-subpanel-system')?.classList.toggle('hidden', isWorkflow);
        document.getElementById('audit-subpanel-workflow')?.classList.toggle('hidden', !isWorkflow);
        document.querySelectorAll('.audit-subtab-btn').forEach((btn) => {
            const active = btn.dataset.auditSubtab === subKey;
            btn.className = 'audit-subtab-btn px-3 py-1.5 rounded-lg transition cursor-pointer ' +
                (active ? 'bg-navy text-white shadow-2xs' : 'text-slate-600 hover:text-navy');
        });
        if (isWorkflow) renderAuditWorkflowLogs();
    };

    window.resetAuditFilters = function () {
        auditModuleFilter = '';
        auditSearchQuery = '';
        auditActorFilter = '';
        auditSeverityFilter = '';
        auditDateFrom = '';
        const assignVal = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.value = val;
        };
        assignVal('admin-audit-search', '');
        assignVal('admin-audit-module-filter', '');
        assignVal('admin-audit-actor-filter', '');
        assignVal('admin-audit-severity-filter', '');
        assignVal('admin-audit-date-from', '');
        renderAdminAuditLogs();
    };

    window.openAuditDetailModal = function (logId) {
        const log = AUDIT_LOGS.find((item) => Number(item.id) === Number(logId));
        if (!log) return;
        const setEl = (id, text) => {
            const el = document.getElementById(id);
            if (el) el.textContent = text;
        };
        setEl('audit-modal-subtitle', formatWita(log.created_at, true));
        setEl('audit-modal-event', `${log.module || '-'} • ${log.event || '-'}`);
        setEl('audit-modal-actor', `${log.user?.name || 'System/Guest'} (${log.ip_address || '-'})`);
        setEl('audit-modal-desc', log.description || '-');
        const metaEl = document.getElementById('audit-modal-meta');
        if (metaEl) {
            metaEl.textContent = log.metadata && Object.keys(log.metadata).length > 0
                ? JSON.stringify(log.metadata, null, 2)
                : '{}';
        }
        window.openModal('modal-audit-detail');
    };

    window.exportAuditLogsCsv = function () {
        const rows = getFilteredAuditLogs();
        if (rows.length === 0) {
            return window.showToast(IS_EN ? 'No audit rows to export.' : 'Tidak ada baris audit untuk diekspor.', 'error');
        }
        const csvCell = (val) => `"${String(val ?? '').replace(/"/g, '""')}"`;
        const header = ['Timestamp (WITA)', 'Module', 'Event', 'Actor', 'IP Address', 'Description', 'Metadata'];
        const lines = [header.map(csvCell).join(',')];
        rows.forEach((l) => {
            lines.push([
                formatWita(l.created_at, true),
                l.module || '',
                l.event || '',
                l.user?.name || 'System/Guest',
                l.ip_address || '',
                l.description || '',
                l.metadata ? JSON.stringify(l.metadata) : '',
            ].map(csvCell).join(','));
        });
        const blob = new Blob([lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `swissbel-audit-trail-${new Date().toISOString().slice(0, 10)}.csv`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
        window.showToast(IS_EN ? 'Audit CSV downloaded.' : 'File CSV audit berhasil diunduh.', 'success');
    };

    window.resetAdminUserFilters = function () {
        adminFilterState = { search: '', role: '', dept: '', status: 'all' };
        const s = document.getElementById('admin-user-search');
        const r = document.getElementById('admin-user-role-filter');
        const d = document.getElementById('admin-user-dept-filter');
        if (s) s.value = '';
        if (r) r.value = '';
        if (d) d.value = '';
        document.querySelectorAll('.admin-status-btn').forEach((b) => {
            const active = b.dataset.status === 'all';
            b.className = 'admin-status-btn px-3 py-1.5 rounded-xl text-xs font-semibold border transition cursor-pointer ' +
                (active ? 'bg-navy text-white border-navy' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100');
        });
        renderAdminUsers();
    };

    document.getElementById('admin-user-search')?.addEventListener('input', (e) => {
        adminFilterState.search = e.target.value;
        renderAdminUsers();
    });
    document.getElementById('admin-user-role-filter')?.addEventListener('change', (e) => {
        adminFilterState.role = e.target.value;
        renderAdminUsers();
    });
    document.getElementById('admin-user-dept-filter')?.addEventListener('change', (e) => {
        adminFilterState.dept = e.target.value;
        renderAdminUsers();
    });
    document.querySelectorAll('.admin-status-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            adminFilterState.status = btn.dataset.status;
            document.querySelectorAll('.admin-status-btn').forEach((b) => {
                const active = b.dataset.status === adminFilterState.status;
                b.className = 'admin-status-btn px-3 py-1.5 rounded-xl text-xs font-semibold border transition cursor-pointer ' +
                    (active ? 'bg-navy text-white border-navy' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100');
            });
            renderAdminUsers();
        });
    });
    document.getElementById('admin-audit-search')?.addEventListener('input', (e) => {
        auditSearchQuery = e.target.value;
        renderAdminAuditLogs();
    });
    document.getElementById('admin-audit-module-filter')?.addEventListener('change', (e) => {
        auditModuleFilter = e.target.value;
        renderAdminAuditLogs();
    });
    document.getElementById('admin-audit-actor-filter')?.addEventListener('change', (e) => {
        auditActorFilter = e.target.value;
        renderAdminAuditLogs();
    });
    document.getElementById('admin-audit-severity-filter')?.addEventListener('change', (e) => {
        auditSeverityFilter = e.target.value;
        renderAdminAuditLogs();
    });
    document.getElementById('admin-audit-date-from')?.addEventListener('change', (e) => {
        auditDateFrom = e.target.value;
        renderAdminAuditLogs();
    });
    document.querySelectorAll('.audit-module-pill').forEach((btn) => {
        btn.addEventListener('click', () => {
            auditModuleFilter = btn.dataset.auditModule || '';
            const sel = document.getElementById('admin-audit-module-filter');
            if (sel) sel.value = auditModuleFilter;
            renderAdminAuditLogs();
        });
    });
    document.getElementById('audit-workflow-search')?.addEventListener('input', (e) => {
        auditWorkflowSearch = e.target.value;
        renderAuditWorkflowLogs();
    });
    document.getElementById('audit-workflow-action-filter')?.addEventListener('change', (e) => {
        auditWorkflowActionFilter = e.target.value;
        renderAuditWorkflowLogs();
    });

    function upsertManagedUser(userObj) {
        const idx = MANAGED_USERS.findIndex((u) => u.id === userObj.id);
        if (idx >= 0) MANAGED_USERS[idx] = userObj;
        else MANAGED_USERS.push(userObj);
        renderAdminUsers();
    }

    window.openUserModalById = function (userId) {
        const u = MANAGED_USERS.find((item) => item.id === userId);
        if (u) window.openUserModal(u);
    };

    window.openAdminResetPasswordModalById = function (userId) {
        const u = MANAGED_USERS.find((item) => item.id === userId);
        if (u) window.openAdminResetPasswordModal(u);
    };

    function syncUserPermissionControls() {
        const role = document.getElementById('user-role')?.value || 'staff';
        const deptSelect = document.getElementById('user-dept-id');
        const isScopedRole = ['hod', 'staff'].includes(role);
        if (deptSelect) {
            if (!isScopedRole) deptSelect.value = '';
            deptSelect.disabled = !isScopedRole;
            deptSelect.classList.toggle('bg-slate-100', !isScopedRole);
            deptSelect.classList.toggle('text-slate-500', !isScopedRole);
            deptSelect.classList.toggle('cursor-not-allowed', !isScopedRole);
        }
        const primaryDeptId = String(deptSelect?.value || '');

        document.getElementById('user-readonly-wrap')?.classList.toggle('hidden', !isScopedRole);
        document.getElementById('user-extra-perms-section')?.classList.toggle('hidden', !isScopedRole);
        document.getElementById('user-all-scope-notice')?.classList.toggle('hidden', isScopedRole);

        document.querySelectorAll('.user-extra-perm-row').forEach((row) => {
            const rowDeptId = String(row.dataset.deptId || '');
            const isPrimary = primaryDeptId !== '' && rowDeptId === primaryDeptId;
            const pill = row.querySelector('.user-primary-pill');
            const select = row.querySelector('.user-extra-perm-select');
            pill?.classList.toggle('hidden', !isPrimary);
            if (select) {
                if (isPrimary) {
                    select.value = '';
                    select.disabled = true;
                    select.classList.add('opacity-50', 'cursor-not-allowed');
                } else {
                    select.disabled = false;
                    select.classList.remove('opacity-50', 'cursor-not-allowed');
                }
            }
        });
    }

    window.presetExtraPerms = function (level) {
        document.querySelectorAll('.user-extra-perm-select').forEach((sel) => {
            if (!sel.disabled) sel.value = level;
        });
    };

    document.getElementById('user-role')?.addEventListener('change', syncUserPermissionControls);
    document.getElementById('user-dept-id')?.addEventListener('change', syncUserPermissionControls);

    window.openUserModal = function (u = null) {
        showInlineError('user-form-error', '');
        document.getElementById('user-edit-id').value = u ? u.id : '';
        document.getElementById('user-password-wrap').classList.toggle('hidden', !!u);
        document.getElementById('user-password').required = !u;
        document.getElementById('user-active-wrap').classList.toggle('hidden', !u);

        document.querySelectorAll('.user-extra-perm-select').forEach((sel) => {
            sel.value = '';
        });

        if (u) {
            document.getElementById('user-modal-title').textContent = `${T.editUser}: ${u.name}`;
            document.getElementById('user-name').value = u.name;
            document.getElementById('user-email').value = u.email;
            document.getElementById('user-role').value = u.role;
            document.getElementById('user-dept-id').value = u.department_id || '';
            document.getElementById('user-active').checked = !!u.is_active;
            document.getElementById('user-read-only').checked = !!u.is_read_only;
            (u.extra_permissions || []).forEach((perm) => {
                const sel = document.querySelector(`.user-extra-perm-select[data-dept-id="${perm.department_id}"]`);
                if (sel) sel.value = perm.access_level;
            });
        } else {
            document.getElementById('user-modal-title').textContent = T.addUser;
            document.getElementById('user-name').value = '';
            document.getElementById('user-email').value = '';
            document.getElementById('user-password').value = '';
            document.getElementById('user-role').value = 'staff';
            document.getElementById('user-dept-id').value = '';
            document.getElementById('user-read-only').checked = false;
        }
        syncUserPermissionControls();
        window.openModal('modal-user-form');
    };

    document.getElementById('user-crud-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        showInlineError('user-form-error', '');
        const id = document.getElementById('user-edit-id').value;
        const url = id ? `/admin/users/${id}` : '/admin/users';
        const method = id ? 'PUT' : 'POST';
        const role = document.getElementById('user-role').value;
        const extraPerms = [];
        if (['hod', 'staff'].includes(role)) {
            document.querySelectorAll('.user-extra-perm-select').forEach((sel) => {
                if (!sel.disabled && sel.value) {
                    extraPerms.push({
                        department_id: Number(sel.dataset.deptId),
                        access_level: sel.value,
                    });
                }
            });
        }

        const payload = {
            name: document.getElementById('user-name').value.trim(),
            email: document.getElementById('user-email').value.trim(),
            role,
            department_id: document.getElementById('user-dept-id').value || null,
            is_read_only: ['hod', 'staff'].includes(role) ? !!document.getElementById('user-read-only')?.checked : false,
            department_permissions: extraPerms,
        };
        if (id) {
            payload.is_active = document.getElementById('user-active').checked;
        } else {
            payload.password = document.getElementById('user-password').value;
        }

        const res = await fetch(url, {
            method,
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
            body: JSON.stringify(payload),
        });
        const data = await res.json();
        if (!res.ok) return showInlineError('user-form-error', extractErrorMessage(data, T.saveFailed));
        if (data.user) upsertManagedUser(data.user);
        window.showToast(data.message, 'success');
        window.closeModal('modal-user-form');
    });

    window.toggleAdminUserStatus = async function (userId) {
        const res = await fetch(`/admin/users/${userId}/toggle-status`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
        });
        const data = await res.json();
        if (!res.ok) return window.showToast(extractErrorMessage(data, T.saveFailed), 'error');
        if (data.user) upsertManagedUser(data.user);
        window.showToast(data.message, 'success');
    };

    window.revokeAdminUserSessions = async function (userId) {
        const res = await fetch(`/admin/users/${userId}/revoke-sessions`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
        });
        const data = await res.json();
        if (!res.ok) return window.showToast(extractErrorMessage(data, T.saveFailed), 'error');
        if (data.user) upsertManagedUser(data.user);
        window.showToast(data.message, 'success');
    };

    window.openDeleteUserModal = function (userId) {
        const u = MANAGED_USERS.find((item) => item.id === userId);
        if (!u) return;
        document.getElementById('delete-user-id').value = u.id;
        document.getElementById('delete-user-label').textContent = `${u.name} (${u.email})`;
        window.openModal('modal-delete-user');
    };

    window.confirmDeleteUser = async function () {
        const id = Number(document.getElementById('delete-user-id').value);
        const res = await fetch(`/admin/users/${id}`, {
            method: 'DELETE',
            headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
        });
        const data = await res.json();
        if (!res.ok) {
            window.closeModal('modal-delete-user');
            return window.showToast(extractErrorMessage(data, T.saveFailed), 'error');
        }
        MANAGED_USERS = MANAGED_USERS.filter((u) => u.id !== id);
        renderAdminUsers();
        window.showToast(data.message, 'success');
        window.closeModal('modal-delete-user');
    };

    window.openAdminResetPasswordModal = function (u) {
        showInlineError('arp-form-error', '');
        document.getElementById('arp-user-id').value = u.id;
        document.getElementById('arp-title').textContent = `Reset Password: ${u.name}`;
        document.getElementById('arp-password').value = '';
        window.openModal('modal-admin-reset-password');
    };

    document.getElementById('admin-reset-password-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        showInlineError('arp-form-error', '');
        const id = document.getElementById('arp-user-id').value;
        const res = await fetch(`/admin/users/${id}/reset-password`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
            body: JSON.stringify({ password: document.getElementById('arp-password').value }),
        });
        const data = await res.json();
        if (!res.ok) return showInlineError('arp-form-error', extractErrorMessage(data, T.saveFailed));
        window.showToast(data.message, 'success');
        window.closeModal('modal-admin-reset-password');
    });

    window.toggleTemplateStatus = async function (templateId) {
        const res = await fetch(`/admin/templates/${templateId}/toggle`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
        });
        const data = await res.json();
        if (!res.ok) return window.showToast(extractErrorMessage(data, T.saveFailed), 'error');
        window.showToast(data.message, 'success');
        setTimeout(() => { window.location.href = '/?tab=admin'; }, 350);
    };

    // -------------------------------------------------------------------------
    // 8. Floating Pop-Up AI Assistant (#chat-launcher + #chat-widget)
    // -------------------------------------------------------------------------
    (function initChatWidget() {
        const launcher = document.getElementById('chat-launcher');
        const widget = document.getElementById('chat-widget');
        const body = document.getElementById('chat-body');
        if (!widget || !body) return;

        const headerBernieWrap = document.getElementById('chat-header-bernie');
        const headerBernieBtn = document.getElementById('chat-header-bernie-btn');

        const handle = document.getElementById('chat-resize-handle');
        const expandBtn = document.getElementById('chat-expand-btn');
        const minBtn = document.getElementById('chat-minimize-btn');
        const resetBtn = document.getElementById('chat-reset-btn');
        const messagesEl = document.getElementById('chat-messages');
        const filterBarEl = document.getElementById('chat-filter-bar');
        const chatInputEl = document.getElementById('chat-input');
        const chatSendBtnEl = document.getElementById('chat-send-btn');
        const initialWelcome = messagesEl.innerHTML;
        const STORAGE_KEY = 'sbwm_chat_size_v1';

        const CHAT_SOURCE_LABELS = IS_EN
            ? { department_reports: 'Department Reports', report_explain: 'AI Report Analysis', report_stats: 'Report Statistics', report_detail: 'Report Detail', report_compare: 'KPI Comparison', report_row_search: 'Table Row Search', cross_analysis: 'Cross-Module Analysis', pomec_records: 'POMEC Utilities', pomec_compare: 'POMEC Comparison', pomec_trend: 'POMEC Trend', topology_components: 'System Topology', data_availability: 'Data Availability', departments: 'Department List', 'Application Guide': 'System Guide', Glossary: 'Glossary', FAQ: 'FAQ', 'Filter Mode': 'Mode Filter', 'RBAC Guard': 'Access Guard', 'Security Guardrail': 'Security Guard', small_talk: 'Assistant', greeting: 'Welcome', unmatched: 'Unrecognised', out_of_scope: 'Out of Scope' }
            : { department_reports: 'Laporan Departemen', report_explain: 'Analisis AI Laporan', report_stats: 'Statistik Laporan', report_detail: 'Detail Laporan', report_compare: 'Perbandingan KPI', report_row_search: 'Pencarian Baris Tabel', cross_analysis: 'Analisis Lintas Modul', pomec_records: 'Utilitas POMEC', pomec_compare: 'Perbandingan POMEC', pomec_trend: 'Tren POMEC', topology_components: 'Topologi Sistem', data_availability: 'Ketersediaan Data', departments: 'Daftar Departemen', 'Application Guide': 'Panduan Sistem', Glossary: 'Glosarium', FAQ: 'FAQ', 'Filter Mode': 'Mode Filter', 'RBAC Guard': 'Pembatasan Akses', 'Security Guardrail': 'Pengamanan Sistem', small_talk: 'Asisten', greeting: 'Sapaan', unmatched: 'Belum Dikenali', out_of_scope: 'Di Luar Topik' };

        let isExpanded = false;
        let isOpen = false;
        let activeChatTrack = null;
        let isSendingChat = false;

        function setHeaderBernie(state, revertMs = 0) {
            const svg = headerBernieWrap?.querySelector('[data-bernie-state]');
            if (!svg) return;
            svg.dataset.bernieState = state;
            if (revertMs > 0) {
                window.setTimeout(() => {
                    if (!isSendingChat && svg.dataset.bernieState === state) {
                        svg.dataset.bernieState = 'idle';
                    }
                }, revertMs);
            }
        }

        // Contained Bernie Walk strictly inside #chat-launcher pill & welcome #bernie-stage
        const prefersReduced = window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches;

        function createContainedWalker(wrapId, flipId, maxSpanFn, pausePredicate) {
            let timer = null;
            let step = 0;

            function setPose(xPx, facingLeft, state, durMs) {
                const wrap = document.getElementById(wrapId);
                const flip = document.getElementById(flipId);
                const svg = wrap?.querySelector('[data-bernie-state]');
                if (!wrap || !flip || !svg) return;
                wrap.style.transition = durMs > 0 ? `transform ${durMs}ms ease-in-out` : 'none';
                wrap.style.transform = `translateX(${xPx}px)`;
                flip.style.transform = facingLeft ? 'scaleX(-1)' : 'scaleX(1)';
                svg.dataset.bernieState = state;
            }

            function tick() {
                window.clearTimeout(timer);
                if (prefersReduced || !document.getElementById(wrapId) || pausePredicate()) {
                    setPose(0, false, 'idle', 0);
                    return;
                }
                const span = Math.max(0, maxSpanFn());
                const phase = step++ % 4;
                if (phase === 0) {
                    setPose(span, false, 'walk', 2200);
                    timer = window.setTimeout(tick, 2300);
                } else if (phase === 1) {
                    setPose(span, false, 'wave', 300);
                    timer = window.setTimeout(tick, 2200);
                } else if (phase === 2) {
                    setPose(0, true, 'walk', 2200);
                    timer = window.setTimeout(tick, 2300);
                } else {
                    setPose(0, false, 'idle', 300);
                    timer = window.setTimeout(tick, 2600);
                }
            }

            return {
                start: (delay = 600) => { window.clearTimeout(timer); timer = window.setTimeout(tick, delay); },
                stop: (state = 'idle') => { window.clearTimeout(timer); setPose(0, false, state, 250); },
            };
        }

        const pillWalker = createContainedWalker('bernie-pill-walker', 'bernie-pill-flip', () => 12, () => isOpen);
        const stageWalker = createContainedWalker(
            'bernie-stage-walker',
            'bernie-stage-flip',
            () => {
                const stage = document.getElementById('bernie-stage');
                const walker = document.getElementById('bernie-stage-walker');
                return stage && walker ? Math.max(24, stage.clientWidth - walker.clientWidth - 110) : 90;
            },
            () => !isOpen || activeChatTrack !== null
        );

        launcher?.addEventListener('mouseenter', () => pillWalker.stop('wave'));
        launcher?.addEventListener('mouseleave', () => { if (!isOpen) pillWalker.start(400); });
        headerBernieBtn?.addEventListener('click', () => setHeaderBernie('celebrate', 1400));
        messagesEl.addEventListener('click', (e) => {
            if (e.target.closest('#bernie-stage-walker')) {
                setHeaderBernie('celebrate', 1200);
            }
        });

        pillWalker.start(700);

        function getTrackChips(track) {
            try {
                return JSON.parse(widget.dataset[track === 'guide' ? 'guideChips' : 'dataChips'] || '[]');
            } catch {
                return [];
            }
        }

        function setChatTrack(track, { announce = false } = {}) {
            activeChatTrack = track === 'guide' || track === 'data' ? track : null;

            if (filterBarEl) {
                filterBarEl.classList.toggle('hidden', activeChatTrack === null);
                filterBarEl.querySelectorAll('[data-chat-filter]').forEach((btn) => {
                    const isThis = btn.dataset.chatFilter === activeChatTrack;
                    const isGuideBtn = btn.dataset.chatFilter === 'guide';
                    btn.className = isThis
                        ? `px-2.5 py-1.5 rounded-lg text-2xs font-semibold bg-white shadow-2xs transition cursor-pointer truncate ${isGuideBtn ? 'text-teal' : 'text-navy'}`
                        : 'px-2.5 py-1.5 rounded-lg text-2xs font-semibold text-slate-500 hover:text-navy transition cursor-pointer truncate';
                });
            }

            if (chatInputEl && chatSendBtnEl) {
                const unlocked = activeChatTrack !== null;
                chatInputEl.disabled = !unlocked;
                chatSendBtnEl.disabled = !unlocked;
                if (!unlocked) {
                    chatInputEl.placeholder = IS_EN ? 'Select a mode above to start chatting...' : 'Pilih mode di atas untuk memulai percakapan...';
                } else if (activeChatTrack === 'guide') {
                    chatInputEl.placeholder = IS_EN ? 'Ask system guides, SOP, or glossary...' : 'Ketik pertanyaan panduan, SOP, atau glosarium...';
                } else {
                    chatInputEl.placeholder = IS_EN ? 'Ask department reports, KPIs, or POMEC...' : 'Ketik pertanyaan laporan, KPI, atau POMEC...';
                }
            }

            if (announce && activeChatTrack) {
                const isGuide = activeChatTrack === 'guide';
                const chips = getTrackChips(activeChatTrack).slice(0, 4);
                const replyMsg = isGuide
                    ? (IS_EN
                        ? 'Mode active: **System Guide & SOP**. Choose a topic below or type your question:'
                        : 'Mode aktif: **Panduan Sistem & SOP**. Pilih salah satu topik di bawah atau ketik pertanyaan Anda:')
                    : (IS_EN
                        ? 'Mode active: **Reports & Analytics**. Choose a quick query below or type your question:'
                        : 'Mode aktif: **Laporan & Analisis Data**. Pilih contoh di bawah atau ketik pertanyaan Anda:');

                // Reset previous chat bubbles and server-side context whenever switching mode so threads never pile up.
                messagesEl.innerHTML = '';
                fetch('/chatbot/reset', { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' } }).catch(() => {});

                const aWrap = document.createElement('div');
                aWrap.className = 'flex justify-start chat-msg-in';
                aWrap.innerHTML = `
                    <div class="max-w-[95%] bg-white border border-slate-200/80 rounded-2xl rounded-bl-xs px-3.5 py-2.5 shadow-2xs space-y-2">
                        <div class="text-slate-700 leading-relaxed space-y-1.5">${renderChatText(replyMsg)}</div>
                        ${renderSuggestions(chips)}
                    </div>
                `;
                messagesEl.appendChild(aWrap);
                messagesEl.scrollTop = 0;
                stageWalker.stop('idle');
                setHeaderBernie('wave', 1400);
            }

            if (activeChatTrack) {
                chatInputEl?.focus();
            }
        }

        filterBarEl?.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-chat-filter]');
            if (!btn || btn.dataset.chatFilter === activeChatTrack) return;
            setChatTrack(btn.dataset.chatFilter, { announce: true });
        });

        setChatTrack(null);

        function saveSize(w, h) {
            try { localStorage.setItem(STORAGE_KEY, JSON.stringify({ w, h })); } catch {}
        }

        if (window.innerWidth >= 640) {
            try {
                const saved = JSON.parse(localStorage.getItem(STORAGE_KEY) || 'null');
                if (saved?.w && saved?.h) {
                    widget.style.width = Math.min(780, Math.max(340, saved.w)) + 'px';
                    widget.style.height = Math.min(720, Math.max(320, saved.h)) + 'px';
                }
            } catch {}
        }

        window.restoreChatWidget = function () {
            isOpen = true;
            pillWalker.stop('idle');
            launcher?.classList.add('hidden');
            widget.classList.remove('hidden');
            setHeaderBernie('wave', 2200);
            if (activeChatTrack === null) stageWalker.start(400);
            document.getElementById('chat-input')?.focus();
        };

        window.closeChatWidget = function () {
            isOpen = false;
            stageWalker.stop('idle');
            widget.classList.add('hidden');
            launcher?.classList.remove('hidden');
            pillWalker.start(500);
        };

        launcher?.addEventListener('click', () => window.restoreChatWidget());
        minBtn?.addEventListener('click', () => window.closeChatWidget());

        expandBtn?.addEventListener('click', () => {
            if (!isOpen) window.restoreChatWidget();
            isExpanded = !isExpanded;
            const targetW = isExpanded ? Math.min(640, window.innerWidth - 32) : 440;
            const targetH = isExpanded ? Math.min(640, window.innerHeight - 96) : 540;
            widget.style.width = `${targetW}px`;
            widget.style.height = `${targetH}px`;
            saveSize(targetW, targetH);
        });

        resetBtn?.addEventListener('click', () => {
            setChatTrack(null);
            messagesEl.innerHTML = initialWelcome;
            stageWalker.start(400);
            // Conversation memory lives on the server; clear it there too.
            fetch('/chatbot/reset', { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' } }).catch(() => {});
        });

        let resizing = false;
        let startX = 0, startY = 0, startW = 0, startH = 0;

        handle?.addEventListener('mousedown', (e) => {
            e.preventDefault();
            resizing = true;
            startX = e.clientX;
            startY = e.clientY;
            const rect = widget.getBoundingClientRect();
            startW = rect.width;
            startH = rect.height;
        });

        window.addEventListener('mousemove', (e) => {
            if (!resizing) return;
            const newW = Math.min(780, Math.max(340, startW + (startX - e.clientX)));
            const newH = Math.min(720, Math.max(320, startH + (startY - e.clientY)));
            widget.style.width = `${newW}px`;
            widget.style.height = `${newH}px`;
        });

        window.addEventListener('mouseup', () => {
            if (!resizing) return;
            resizing = false;
            const rect = widget.getBoundingClientRect();
            saveSize(Math.round(rect.width), Math.round(rect.height));
        });

        function renderPopupCards(cards) {
            if (!Array.isArray(cards) || cards.length === 0) return '';
            const toneMap = {
                emerald: 'bg-emerald-50 text-emerald-700 border-emerald-200',
                amber: 'bg-amber-50 text-amber-700 border-amber-200',
                crimson: 'bg-rose-50 text-crimson-dark border-rose-200',
                teal: 'bg-cyan-50 text-teal border-cyan-200',
                slate: 'bg-slate-100 text-slate-600 border-slate-200',
            };
            return `<div class="space-y-1.5 pt-1">
                ${cards.map((c) => `
                    <div class="p-2.5 rounded-xl bg-alabaster border border-slate-200/80 space-y-1">
                        <div class="flex items-start justify-between gap-2">
                            <span class="font-medium text-navy leading-snug">${escapeHtml(c.title)}</span>
                            <span class="shrink-0 font-mono-num text-2xs px-2 py-0.5 rounded-full border font-semibold ${toneMap[c.badge_tone] || toneMap.slate}">
                                ${escapeHtml(c.badge)}
                            </span>
                        </div>
                        <div class="inline-flex items-center text-2xs text-slate-500">${escapeHtml(c.meta)}</div>
                    </div>
                `).join('')}
            </div>`;
        }

        function renderSuggestions(list) {
            if (!Array.isArray(list) || list.length === 0) return '';
            return `<div class="flex flex-wrap gap-1.5 pt-1">${list.map((s) => `
                <button type="button" data-chat-suggest="${escapeHtml(s)}"
                    class="text-2xs px-2.5 py-1 rounded-full border border-slate-200 bg-alabaster text-navy hover:border-teal hover:bg-teal/5 hover:text-teal transition cursor-pointer">${escapeHtml(s)}</button>
            `).join('')}</div>`;
        }

        // Answer feedback (→ chatbot_turns.rating, shown to IT in Admin "Insight Chatbot").
        // Outline icons (Lucide thumbs-up/down paths), quiet until hovered; the chosen one fills with the brand colour.
        const THUMB_PATHS = {
            up: '<path d="M7 10v12"/><path d="M15 5.88 14 10h5.83a2 2 0 0 1 1.92 2.56l-2.33 8A2 2 0 0 1 17.5 22H4a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h2.76a2 2 0 0 0 1.79-1.11L12 2a3.13 3.13 0 0 1 3 3.88Z"/>',
            down: '<path d="M17 14V2"/><path d="M9 18.12 10 14H4.17a2 2 0 0 1-1.92-2.56l2.33-8A2 2 0 0 1 6.5 2H20a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-2.76a2 2 0 0 0-1.79 1.11L12 22a3.13 3.13 0 0 1-3-3.88Z"/>',
        };
        const thumbIcon = (dir) => `<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${THUMB_PATHS[dir]}</svg>`;

        function renderFeedback() {
            const btn = (rating, dir, label) => `<button type="button" data-chat-rate="${rating}" title="${label}" aria-label="${label}"
                class="p-1 rounded-md text-slate-300 hover:text-navy hover:bg-slate-100 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal/40 cursor-pointer">${thumbIcon(dir)}</button>`;

            return `<span data-chat-feedback class="shrink-0 inline-flex items-center gap-0.5 font-sans">
                ${btn(1, 'up', IS_EN ? 'Helpful' : 'Jawaban membantu')}${btn(-1, 'down', IS_EN ? 'Not helpful' : 'Jawaban kurang tepat')}
            </span>`;
        }

        async function sendFeedback(turnId, rating, comment = null) {
            try {
                await fetch('/chatbot/feedback', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
                    body: JSON.stringify({ turn_id: turnId, rating, comment }),
                });
            } catch { /* feedback is best-effort */ }
        }

        messagesEl.addEventListener('click', (e) => {
            const trackBtn = e.target.closest('[data-chat-track]');
            if (trackBtn) {
                setChatTrack(trackBtn.dataset.chatTrack === 'guide' ? 'guide' : 'data', { announce: true });
                return;
            }

            const btn = e.target.closest('[data-chat-suggest]');
            if (btn) return window.sendChatQuestion(btn.dataset.chatSuggest);

            const copyBtn = e.target.closest('[data-chat-copy]');
            if (copyBtn) {
                const replyEl = copyBtn.closest('[data-chat-bubble]')?.querySelector('[data-chat-reply-text]');
                const text = replyEl?.innerText?.trim() || '';
                if (text && navigator.clipboard?.writeText) {
                    navigator.clipboard.writeText(text).then(() => {
                        const prev = copyBtn.innerHTML;
                        copyBtn.textContent = IS_EN ? 'Copied' : 'Tersalin';
                        copyBtn.classList.add('text-teal');
                        window.setTimeout(() => {
                            copyBtn.innerHTML = prev;
                            copyBtn.classList.remove('text-teal');
                        }, 1500);
                    }).catch(() => {});
                }
                return;
            }

            const fb = e.target.closest('[data-chat-rate]');
            if (!fb) return;
            const wrap = fb.closest('[data-turn-id]');
            const group = fb.closest('[data-chat-feedback]');
            const rating = Number(fb.dataset.chatRate);
            const isUp = rating === 1;

            // Keep only the chosen icon, coloured and filled; no further clicks.
            group.querySelectorAll('[data-chat-rate]').forEach((b) => { if (b !== fb) b.remove(); });
            fb.disabled = true;
            fb.className = `p-1 rounded-md ${isUp ? 'text-teal' : 'text-crimson'} cursor-default`;
            fb.querySelector('svg').setAttribute('fill', 'currentColor');
            fb.querySelector('svg').setAttribute('fill-opacity', '0.15');
            group.insertAdjacentHTML('beforeend', `<span class="text-2xs text-slate-400">${IS_EN ? 'Thanks' : 'Terima kasih'}</span>`);
            sendFeedback(Number(wrap.dataset.turnId), rating);

            // Down-vote: optional one-line reason, inline (no browser prompt).
            if (!isUp) {
                wrap.insertAdjacentHTML('beforeend', `
                    <form data-chat-fb-form class="flex items-center gap-1.5 pt-1">
                        <input name="comment" maxlength="500" autocomplete="off" placeholder="${IS_EN ? 'What was wrong? (optional)' : 'Apa yang kurang tepat? (opsional)'}"
                            class="flex-1 min-w-0 px-2.5 py-1.5 text-2xs rounded-lg border border-slate-200 bg-alabaster focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal">
                        <button type="submit" class="shrink-0 px-2.5 py-1.5 rounded-lg bg-navy text-white text-2xs font-semibold hover:bg-navy/90 transition cursor-pointer">${IS_EN ? 'Send' : 'Kirim'}</button>
                    </form>`);
                wrap.querySelector('[data-chat-fb-form] input')?.focus();
                messagesEl.scrollTop = messagesEl.scrollHeight;
            }
        });

        messagesEl.addEventListener('submit', (e) => {
            const form = e.target.closest('[data-chat-fb-form]');
            if (!form) return;
            e.preventDefault();
            const comment = form.elements.namedItem('comment').value.trim().slice(0, 500);
            if (comment) sendFeedback(Number(form.closest('[data-turn-id]').dataset.turnId), -1, comment);
            form.outerHTML = `<div class="pt-1 text-2xs text-slate-400">${IS_EN ? 'Thanks — your feedback helps IT improve the assistant.' : 'Terima kasih — masukan Anda membantu IT memperbaiki asisten.'}</div>`;
        });

        window.sendChatQuestion = async function (questionText) {
            const q = String(questionText || '').trim();
            if (!q || isSendingChat) return;
            if (!activeChatTrack) {
                const looksGuide = /^(cara|apa itu|how to|what is|eskalasi|escalat)/i.test(q);
                setChatTrack(looksGuide ? 'guide' : 'data', { announce: false });
            }
            if (!isOpen) window.restoreChatWidget();

            isSendingChat = true;
            if (chatInputEl) chatInputEl.disabled = true;
            if (chatSendBtnEl) chatSendBtnEl.disabled = true;

            const uWrap = document.createElement('div');
            uWrap.className = 'flex justify-end chat-msg-in';
            uWrap.innerHTML = `<div class="max-w-[85%] bg-navy text-white rounded-2xl rounded-br-xs px-3.5 py-2 shadow-2xs">${escapeHtml(q)}</div>`;
            messagesEl.appendChild(uWrap);
            setHeaderBernie('think');

            const stages = activeChatTrack === 'guide'
                ? (IS_EN
                    ? ['Understanding your question…', 'Checking guides & SOP knowledge…', 'Preparing a clear explanation…', 'Almost ready…']
                    : ['Memahami pertanyaan Anda…', 'Menelusuri panduan & SOP terkait…', 'Menyusun penjelasan ringkas…', 'Hampir selesai…'])
                : (IS_EN
                    ? ['Understanding your request…', 'Querying verified report & utility data…', 'Validating numbers & preparing insight…', 'Almost ready, thank you for waiting…']
                    : ['Memahami maksud pertanyaan…', 'Memeriksa data laporan & utilitas sistem…', 'Memvalidasi angka & menyusun analisis…', 'Hampir selesai, mohon tunggu sebentar…']);

            const thinkingMascotHtml = headerBernieWrap
                ? headerBernieWrap.innerHTML.replace(/data-bernie-state="[^"]*"/, 'data-bernie-state="think"').replace('w-7 h-8', 'w-7 h-8')
                : '';

            const lWrap = document.createElement('div');
            lWrap.className = 'flex justify-start chat-msg-in';
            lWrap.innerHTML = `
                <div class="max-w-[88%] min-w-[230px] bg-white border border-slate-200/80 rounded-2xl rounded-bl-xs px-3.5 py-2.5 shadow-2xs space-y-2">
                    <div class="flex items-center gap-2 text-slate-500">
                        ${thinkingMascotHtml ? `<span class="shrink-0 w-8 h-8 rounded-lg bg-alabaster border border-slate-200/70 flex items-end justify-center overflow-hidden">${thinkingMascotHtml}</span>` : ''}
                        <div class="min-w-0 space-y-1 flex-1">
                            <div class="flex items-center gap-1.5">
                                <span class="inline-flex items-center gap-1 shrink-0" aria-hidden="true">
                                    <span class="w-1.5 h-1.5 rounded-full bg-teal animate-bounce [animation-delay:-0.3s]"></span>
                                    <span class="w-1.5 h-1.5 rounded-full bg-teal animate-bounce [animation-delay:-0.15s]"></span>
                                    <span class="w-1.5 h-1.5 rounded-full bg-teal animate-bounce"></span>
                                </span>
                                <span data-chat-stage class="text-2xs font-medium text-navy/80 transition-opacity">${escapeHtml(stages[0])}</span>
                            </div>
                            <div class="h-2 bg-slate-100 rounded-full w-4/5 animate-pulse" aria-hidden="true"></div>
                        </div>
                    </div>
                </div>
            `;
            messagesEl.appendChild(lWrap);
            messagesEl.scrollTop = messagesEl.scrollHeight;

            let stageIdx = 0;
            const stageEl = lWrap.querySelector('[data-chat-stage]');
            const stageTimer = window.setInterval(() => {
                if (stageIdx < stages.length - 1 && stageEl) {
                    stageIdx++;
                    stageEl.textContent = stages[stageIdx];
                }
            }, 1800);

            try {
                const res = await fetch('/chatbot/ask', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
                    body: JSON.stringify({ question: q, locale: LOCALE, track: activeChatTrack }),
                });
                if (!res.ok) {
                    setHeaderBernie('idle');
                    // Tell the user what actually happened instead of a generic "unavailable".
                    const isEn = LOCALE === 'en';
                    const msg = (res.status === 419 || res.status === 401)
                        ? (isEn ? 'Your session has expired. Please reload the page and sign in again.' : 'Sesi Anda telah berakhir. Silakan muat ulang halaman dan login kembali.')
                        : res.status === 429
                            ? (isEn ? 'Too many questions in a short time. Please wait a minute and try again.' : 'Terlalu banyak pertanyaan dalam waktu singkat. Tunggu sekitar satu menit lalu coba lagi.')
                            : null;
                    if (msg) {
                        lWrap.innerHTML = `<div class="bg-amber-50 border border-amber-200 rounded-2xl px-3.5 py-2 text-amber-800">${msg}${res.status !== 429 ? ` <button type="button" onclick="location.reload()" class="underline font-medium">${isEn ? 'Reload' : 'Muat ulang'}</button>` : ''}</div>`;
                        messagesEl.scrollTop = messagesEl.scrollHeight;
                        return;
                    }
                    throw new Error(`HTTP ${res.status}`);
                }
                const data = await res.json();
                const turnId = Number.parseInt(data.turn_id, 10);
                const rawSrc = data.meta?.source || '-';
                const sourceLabel = CHAT_SOURCE_LABELS[rawSrc] || rawSrc;
                const filterText = data.meta?.filters ? ` &bull; ${escapeHtml(data.meta.filters)}` : '';
                const llmIssue = data.meta?.llm_issue || '';
                const llmErrType = data.meta?.llm_error_type || '';
                const isLimitOrAuth = ['rate_limit', 'quota_exceeded', 'auth_error', 'model_not_found'].includes(llmErrType);
                const issueBanner = llmIssue
                    ? `<div class="rounded-xl border px-2.5 py-1.5 text-2xs leading-snug ${isLimitOrAuth ? 'bg-rose-50 border-rose-200 text-rose-800' : 'bg-amber-50 border-amber-200 text-amber-800'}"><span class="font-semibold">${isLimitOrAuth ? (LOCALE === 'en' ? 'Model Limit / Config Notice:' : 'Info Limit / Kuota AI:') : (LOCALE === 'en' ? 'AI Notice:' : 'Catatan AI:')}</span> ${escapeHtml(llmIssue)}</div>`
                    : '';
                setHeaderBernie(llmIssue ? 'idle' : 'celebrate', 1600);
                lWrap.innerHTML = `
                    <div data-chat-bubble class="max-w-[95%] bg-white border border-slate-200/80 rounded-2xl rounded-bl-xs px-3.5 py-2.5 shadow-2xs space-y-2 chat-msg-in"${Number.isFinite(turnId) ? ` data-turn-id="${turnId}"` : ''}>
                        <div data-chat-reply-text class="text-slate-700 leading-relaxed space-y-2">${renderChatText(data.reply || '')}</div>
                        ${renderPopupCards(data.cards)}
                        ${renderSuggestions(data.suggestions)}
                        ${issueBanner}
                        <div class="flex items-center justify-between gap-2 text-2xs text-slate-400 pt-1.5 border-t border-slate-100">
                            <span class="truncate">${escapeHtml(sourceLabel)}${filterText}</span>
                            <span class="inline-flex items-center gap-1 shrink-0">
                                <button type="button" data-chat-copy title="${IS_EN ? 'Copy reply' : 'Salin jawaban'}"
                                    class="p-1 rounded-md text-slate-300 hover:text-navy hover:bg-slate-100 transition cursor-pointer font-sans">
                                    <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="inline"><rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>
                                </button>
                                ${Number.isFinite(turnId) ? renderFeedback() : ''}
                            </span>
                        </div>
                    </div>
                `;
            } catch {
                setHeaderBernie('idle');
                lWrap.innerHTML = `<div class="bg-rose-50 border border-rose-200 rounded-2xl px-3.5 py-2 text-crimson-dark">${T.assistantUnavailable}</div>`;
            } finally {
                window.clearInterval(stageTimer);
                isSendingChat = false;
                if (activeChatTrack !== null) {
                    if (chatInputEl) {
                        chatInputEl.disabled = false;
                        chatInputEl.focus();
                    }
                    if (chatSendBtnEl) chatSendBtnEl.disabled = false;
                }
            }
            messagesEl.scrollTop = messagesEl.scrollHeight;
        };

        document.getElementById('chat-form')?.addEventListener('submit', (e) => {
            e.preventDefault();
            const input = document.getElementById('chat-input');
            const val = input.value;
            input.value = '';
            window.sendChatQuestion(val);
        });
    })();

    function renderReportHistories() {
        const tbody = document.getElementById('report-histories-tbody');
        const countEl = document.getElementById('report-history-count');
        if (!tbody) return;

        const q = reportFilterState.search.trim().toLowerCase();
        const filtered = REPORT_HISTORIES.filter((h) => {
            if (historyActionFilter && h.action !== historyActionFilter) return false;
            if (reportFilterState.dept && h.report?.department?.code !== reportFilterState.dept) return false;
            if (reportFilterState.period && h.report?.period_type !== reportFilterState.period) return false;
            if (reportFilterState.date && formatWitaIsoDate(h.report?.period_date) !== reportFilterState.date) return false;
            if (reportFilterState.status !== 'all' && h.report?.status !== reportFilterState.status) return false;
            if (q) {
                const hay = `${h.report?.report_code || ''} ${h.report?.title || ''} ${h.report?.department?.code || ''} ${h.user?.name || ''} ${h.note || ''}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });

        if (countEl) countEl.textContent = `${filtered.length} ${IS_EN ? 'events' : 'aktivitas'}`;

        if (filtered.length === 0) {
            tbody.innerHTML = `<tr><td colspan="5" class="py-8 text-center text-slate-400">${IS_EN ? 'No workflow history matches your filter.' : 'Tidak ada riwayat aktivitas laporan yang sesuai filter.'}</td></tr>`;
            renderPaginationFooter('report-histories-pagination', tableStates.histories, 0, 1, 0, 0, renderReportHistories);
            return;
        }

        const pageHistories = paginateAndSort(
            filtered,
            tableStates.histories,
            `${historyActionFilter}|${JSON.stringify(reportFilterState)}`,
            {
                created_at: (h) => h.created_at || '',
                report: (h) => h.report?.report_code || '',
                action: (h) => h.action || '',
                user: (h) => h.user?.name || '',
            },
            'report-histories-pagination',
            renderReportHistories
        );

        const actionClasses = {
            approved: 'bg-emerald-50 text-emerald-700 border-emerald-200',
            returned_by_gm: 'bg-rose-50 text-crimson-dark border-rose-200',
            reviewed: 'bg-cyan-50 text-teal border-cyan-200',
            in_review: 'bg-cyan-50 text-teal border-cyan-200',
            returned: 'bg-rose-50 text-crimson-dark border-rose-200',
            submitted: 'bg-amber-50 text-amber-800 border-amber-200',
        };

        tbody.innerHTML = pageHistories.map((h) => {
            const cls = actionClasses[h.action] || 'bg-slate-100 text-slate-700 border-slate-200';
            const transition = `${h.from_status ? `${escapeHtml(h.from_status.toUpperCase())} &rarr; ` : ''}${escapeHtml((h.to_status || '').toUpperCase())}`;
            const rptHtml = h.report
                ? `<button type="button" onclick="openReportDetail(${h.report.id})" class="font-mono-num font-bold text-navy hover:text-teal cursor-pointer">${escapeHtml(h.report.report_code)}</button>
                   <span class="ml-1.5 px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-mono-num text-2xs font-semibold">${escapeHtml(h.report.department?.code || '')}</span>
                   <div class="text-slate-600 truncate max-w-[260px] mt-0.5">${escapeHtml(h.report.title)}</div>`
                : '<span class="text-slate-400">-</span>';

            return `<tr class="hover:bg-slate-50/70 transition">
                <td class="py-3.5 px-5 font-mono-num text-slate-600 whitespace-nowrap">${escapeHtml(formatWita(h.created_at, true))}</td>
                <td class="py-3.5 px-5 min-w-[220px]">${rptHtml}</td>
                <td class="py-3.5 px-5 whitespace-nowrap">
                    <span class="px-2 py-0.5 rounded-full text-2xs font-semibold border ${cls}">${escapeHtml((h.action || '').toUpperCase())}</span>
                    <span class="font-mono-num text-2xs text-slate-500 ml-1.5">${transition}</span>
                </td>
                <td class="py-3.5 px-5 text-slate-700 font-medium whitespace-nowrap">${escapeHtml(h.user?.name || 'System')}</td>
                <td class="py-3.5 px-5 text-slate-600 min-w-[200px]">${escapeHtml(h.note || '-')}</td>
            </tr>`;
        }).join('');
    }

    function renderAdminBackups() {
        const tbody = document.getElementById('admin-backups-tbody');
        if (!tbody) return;

        if (BACKUP_FILES.length === 0) {
            tbody.innerHTML = `<tr><td colspan="5" class="py-8 text-center text-slate-400">${IS_EN ? 'No database backups created yet. Click "Create Backup Now" to generate a snapshot.' : 'Belum ada file backup database. Klik "Buat Backup Sekarang" untuk membuat snapshot.'}</td></tr>`;
            return;
        }

        tbody.innerHTML = BACKUP_FILES.map((bak) => `
            <tr class="hover:bg-slate-50/70 transition">
                <td class="py-3.5 px-4 font-mono-num font-semibold text-navy">${escapeHtml(bak.filename)}</td>
                <td class="py-3.5 px-4 whitespace-nowrap">
                    <span class="px-2 py-0.5 rounded-full text-2xs font-mono-num font-semibold bg-teal/10 text-teal border border-teal/20">${escapeHtml(bak.extension)}</span>
                </td>
                <td class="py-3.5 px-4 text-right font-mono-num text-slate-600 whitespace-nowrap">${escapeHtml(bak.size_human)}</td>
                <td class="py-3.5 px-4 font-mono-num text-slate-500 whitespace-nowrap">${escapeHtml(bak.created_wita || formatWita(bak.created_at_iso, true))}</td>
                <td class="py-3.5 px-4 text-right whitespace-nowrap">
                    <div class="inline-flex items-center gap-1.5">
                        <a href="/admin/backups/${encodeURIComponent(bak.filename)}/download" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-navy hover:text-white text-navy font-semibold transition">${IS_EN ? 'Download' : 'Unduh'}</a>
                        <button type="button" onclick="deleteDatabaseBackup('${escapeHtml(bak.filename)}')" class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-crimson hover:text-white text-crimson-dark font-semibold transition cursor-pointer">${T.del}</button>
                    </div>
                </td>
            </tr>
        `).join('');
    }

    window.createDatabaseBackup = async function () {
        const btn = document.getElementById('admin-backup-create-btn');
        if (btn) btn.disabled = true;
        try {
            const res = await fetch('/admin/backups', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
            });
            const data = await res.json();
            if (!res.ok) return window.showToast(extractErrorMessage(data, T.saveFailed), 'error');
            if (data.backup) {
                BACKUP_FILES.unshift(data.backup);
                renderAdminBackups();
            }
            window.showToast(data.message, 'success');
        } catch {
            window.showToast(T.networkError, 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    };

    window.deleteDatabaseBackup = async function (filename) {
        try {
            const res = await fetch(`/admin/backups/${encodeURIComponent(filename)}`, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
            });
            const data = await res.json();
            if (!res.ok) return window.showToast(extractErrorMessage(data, T.saveFailed), 'error');
            BACKUP_FILES = BACKUP_FILES.filter((b) => b.filename !== filename);
            renderAdminBackups();
            window.showToast(data.message, 'success');
        } catch {
            window.showToast(T.networkError, 'error');
        }
    };

    // Chatbot knowledge base editor (Admin → Knowledge Base Chatbot). Native <dialog>; reload after save to refresh Blade tables.
    (function initChatbotKnowledgeAdmin() {
        const root = document.getElementById('admin-chatbot');
        const dialog = document.getElementById('kb-dialog');
        const form = document.getElementById('kb-form');
        if (!root || !dialog || !form) return;

        // form.elements, not form.id / form.title: those are the <form>'s own id/title attributes.
        const el = (name) => form.elements.namedItem(name);
        const q = (sel) => dialog.querySelector(sel);
        const errorsBox = q('[data-kb-errors]');
        const preview = q('[data-kb-preview]');
        const tryInput = q('[data-kb-try]');
        const tryResult = q('[data-kb-try-result]');
        const tryHint = tryResult.textContent;
        let lang = 'id';
        let snapshot = '';

        const payload = () => ({
            type: el('type').value,
            title: el('title').value.trim(),
            triggers: el('triggers').value.trim(),
            body_id: el('body_id').value.trim(),
            body_en: el('body_en').value.trim() || null,
            roles: [...form.querySelectorAll('input[name="roles"]:checked')].map((cb) => cb.value),
            priority: Number(el('priority').value || 0),
            is_active: el('is_active').checked,
        });
        const isDirty = () => JSON.stringify(payload()) !== snapshot;

        const refresh = () => {
            const body = el(lang === 'en' ? 'body_en' : 'body_id').value;
            const shown = body.trim() || (lang === 'en' ? el('body_id').value.trim() : '');
            preview.innerHTML = shown
                ? renderChatText(shown)
                : `<p class="text-slate-400 italic">${IS_EN ? 'The answer will appear here.' : 'Jawaban akan tampil di sini.'}</p>`;
            q('[data-count-for="title"]').textContent = `${el('title').value.length}/150`;
            q('[data-count-for="body"]').textContent = `${body.length}/5000`;
        };
        const setLang = (l) => {
            lang = l;
            dialog.querySelectorAll('[data-kb-lang]').forEach((b) => {
                const on = b.dataset.kbLang === l;
                b.setAttribute('aria-selected', on);
                b.className = `px-3 py-1.5 rounded-md cursor-pointer transition ${on ? 'bg-white text-navy shadow-xs' : 'text-slate-500 hover:text-navy'}`;
            });
            dialog.querySelectorAll('[data-kb-body]').forEach((t) => t.classList.toggle('hidden', t.dataset.kbBody !== l));
            refresh();
        };
        const showErrors = (messages, fields = []) => {
            form.querySelectorAll('[aria-invalid]').forEach((f) => f.removeAttribute('aria-invalid'));
            fields.forEach((name) => el(name)?.setAttribute?.('aria-invalid', 'true'));
            errorsBox.classList.toggle('hidden', !messages.length);
            errorsBox.innerHTML = messages.length
                ? `<div class="font-semibold mb-1">${IS_EN ? 'Please fix the following:' : 'Mohon perbaiki:'}</div><ul class="list-disc pl-4 space-y-0.5">${messages.map((m) => `<li>${escapeHtml(m)}</li>`).join('')}</ul>`
                : '';
            if (messages.length) errorsBox.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        };

        const open = (k = {}) => {
            form.reset();
            el('id').value = k.id || '';
            el('type').value = k.type || 'faq';
            el('title').value = k.title || '';
            el('triggers').value = k.triggers || '';
            el('body_id').value = k.body_id || '';
            el('body_en').value = k.body_en || '';
            el('priority').value = k.priority ?? 0;
            el('is_active').checked = k.is_active ?? true;
            form.querySelectorAll('input[name="roles"]').forEach((cb) => { cb.checked = (k.roles || []).includes(cb.value); });
            q('#kb-dialog-title').textContent = k.id ? (IS_EN ? 'Edit article' : 'Ubah artikel') : (IS_EN ? 'New article' : 'Artikel baru');
            q('[data-kb-meta]').textContent = k.id
                ? (IS_EN ? `Answered ${k.hits ?? 0}× so far` : `Sudah menjawab ${k.hits ?? 0}×`)
                : (IS_EN ? 'Not saved yet' : 'Belum disimpan');
            tryInput.value = k.id ? '' : (k.sample || '');
            tryResult.className = 'text-xs text-slate-500';
            tryResult.textContent = tryHint;
            showErrors([]);
            setLang('id');
            snapshot = JSON.stringify(payload());
            dialog.showModal();
            el(k.title ? 'triggers' : 'title').focus();
        };
        const close = () => {
            if (isDirty() && !window.confirm(IS_EN ? 'Discard unsaved changes?' : 'Buang perubahan yang belum disimpan?')) return;
            dialog.close();
        };

        dialog.addEventListener('cancel', (e) => { e.preventDefault(); close(); }); // Esc
        dialog.addEventListener('click', (e) => { if (e.target === dialog) close(); }); // backdrop
        dialog.querySelectorAll('[data-kb-cancel]').forEach((b) => b.addEventListener('click', close));
        dialog.querySelectorAll('[data-kb-lang]').forEach((b) => b.addEventListener('click', () => setLang(b.dataset.kbLang)));
        form.addEventListener('input', refresh);
        form.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); form.requestSubmit(); }
            if (e.key === 'Enter' && e.target === tryInput) { e.preventDefault(); q('[data-kb-try-run]').click(); }
        });

        q('[data-kb-try-run]').addEventListener('click', async (e) => {
            const btn = e.currentTarget; // currentTarget is null after the await
            const question = tryInput.value.trim();
            const triggers = el('triggers').value.trim();
            if (!question || !triggers) {
                tryResult.className = 'text-xs text-amber-700';
                tryResult.textContent = IS_EN ? 'Fill in the triggers and a sample question first.' : 'Isi pemicu dan contoh pertanyaan dulu.';
                return;
            }
            btn.disabled = true;
            try {
                const res = await fetch('/admin/chatbot-knowledge/match', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
                    body: JSON.stringify({ triggers, question, priority: Number(el('priority').value || 0), id: el('id').value || null }),
                });
                const d = await res.json();
                if (!res.ok) throw new Error(extractErrorMessage(d, T.networkError));
                const [tone, msg] = !d.matched
                    ? ['text-crimson-dark', IS_EN ? '✕ No match. Add a word from this question to the triggers.' : '✕ Tidak cocok. Tambahkan kata dari pertanyaan ini ke pemicu.']
                    : d.wins
                        ? ['text-emerald-700', IS_EN ? '✓ Match — this article will answer.' : '✓ Cocok — artikel ini yang akan menjawab.']
                        : ['text-amber-700', IS_EN ? `! Matches, but “${d.rival}” wins (more specific trigger or higher priority).` : `! Cocok, tapi kalah dari “${d.rival}” (pemicunya lebih spesifik atau prioritasnya lebih tinggi).`];
                tryResult.className = `text-xs font-semibold ${tone}`;
                tryResult.textContent = msg;
            } catch (err) {
                tryResult.className = 'text-xs text-crimson-dark';
                tryResult.textContent = err.message || T.networkError;
            } finally {
                btn.disabled = false;
            }
        });

        root.addEventListener('click', async (e) => {
            const t = e.target.closest('[data-kb-new],[data-kb-edit],[data-kb-delete],[data-kb-from-question]');
            if (!t) return;
            if (t.matches('[data-kb-new]')) return open();
            if (t.matches('[data-kb-edit]')) return open(JSON.parse(t.dataset.kbEdit));
            if (t.matches('[data-kb-from-question]')) {
                // Pre-fill from a failed question: IT only needs to write the answer and tidy the trigger.
                const q = t.dataset.kbFromQuestion.toLowerCase().replace(/[^\p{L}\p{N}&\s]/gu, ' ').replace(/\s+/g, ' ').trim();
                return open({ type: 'faq', title: t.dataset.kbFromQuestion.slice(0, 150), triggers: q, sample: t.dataset.kbFromQuestion });
            }
            if (!window.confirm(IS_EN ? 'Delete this article?' : 'Hapus artikel ini?')) return;
            try {
                const res = await fetch(`/admin/chatbot-knowledge/${encodeURIComponent(t.dataset.kbDelete)}`, {
                    method: 'DELETE', headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
                });
                const data = await res.json();
                if (!res.ok) return window.showToast(extractErrorMessage(data, T.saveFailed), 'error');
                window.showToast(data.message, 'success');
                location.reload();
            } catch {
                window.showToast(T.networkError, 'error');
            }
        });

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const id = el('id').value;
            const data = payload();

            // Client-side checks first (same rules as the server) so IT sees every problem at once.
            const missing = [
                ['title', IS_EN ? 'Title is required.' : 'Judul wajib diisi.'],
                ['triggers', IS_EN ? 'Add at least one trigger rule.' : 'Isi minimal satu aturan pemicu.'],
                ['body_id', IS_EN ? 'The Indonesian answer is required.' : 'Jawaban Bahasa Indonesia wajib diisi.'],
            ].filter(([name]) => !data[name]);
            if (missing.length) {
                if (missing.some(([n]) => n === 'body_id')) setLang('id');
                return showErrors(missing.map(([, m]) => m), missing.map(([n]) => n));
            }

            const saveBtn = q('[data-kb-save]');
            const label = saveBtn.textContent;
            saveBtn.disabled = true;
            saveBtn.textContent = IS_EN ? 'Saving…' : 'Menyimpan…';
            try {
                const res = await fetch(id ? `/admin/chatbot-knowledge/${encodeURIComponent(id)}` : '/admin/chatbot-knowledge', {
                    method: id ? 'PUT' : 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
                    body: JSON.stringify(data),
                });
                const out = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const errs = out.errors || {};
                    return showErrors(Object.values(errs).flat().length ? Object.values(errs).flat() : [extractErrorMessage(out, T.saveFailed)],
                        Object.keys(errs).map((k) => k.split('.')[0]));
                }
                snapshot = JSON.stringify(payload());
                dialog.close();
                window.showToast(out.message, 'success');
                location.reload();
            } catch {
                showErrors([T.networkError]);
            } finally {
                saveBtn.disabled = false;
                saveBtn.textContent = label;
            }
        });
    })();

    // Chatbot AI tab controls: kill switch, AI connection test, "test a question" (dry run as any user).
    (function initChatbotControls() {
        const root = document.getElementById('admin-chatbot');
        if (!root) return;
        const post = (url, body) => fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
            body: JSON.stringify(body),
        }).then(async (res) => ({ ok: res.ok, data: await res.json().catch(() => ({})) }));

        const toggle = root.querySelector('[data-chatbot-toggle]');
        toggle?.addEventListener('change', async () => {
            const enabled = toggle.checked;
            if (!enabled && !window.confirm(IS_EN
                ? 'Switch the chatbot off for ALL users? They will see a maintenance notice until you switch it back on.'
                : 'Nonaktifkan chatbot untuk SEMUA user? Mereka akan melihat pesan perawatan sampai Anda mengaktifkannya lagi.')) {
                toggle.checked = true;
                return;
            }
            toggle.disabled = true;
            try {
                const { ok, data } = await post('/admin/chatbot/toggle', { enabled });
                if (!ok) throw new Error(extractErrorMessage(data, T.saveFailed));
                window.showToast(data.message, 'success');
                location.reload();
            } catch (err) {
                toggle.checked = !enabled;
                toggle.disabled = false;
                window.showToast(err.message || T.networkError, 'error');
            }
        });

        const checkBtn = root.querySelector('[data-ai-check]');
        checkBtn?.addEventListener('click', async () => {
            const label = checkBtn.textContent;
            checkBtn.disabled = true;
            checkBtn.textContent = IS_EN ? 'Testing…' : 'Mengetes…';
            try {
                const { ok, data } = await post('/admin/chatbot/check-ai', {});
                if (!ok) throw new Error(extractErrorMessage(data, T.networkError));
                const pass = data.status === 'pass';
                root.querySelector('[data-ai-dot]').className = `w-2.5 h-2.5 rounded-full ring-4 ${pass ? 'bg-emerald-500 ring-emerald-500/15' : 'bg-amber-500 ring-amber-500/15'}`;
                root.querySelector('[data-ai-current]').textContent = data.current;
                root.querySelector('[data-ai-advice]').textContent = data.advice;
                root.querySelector('[data-ai-time]').textContent = `${IS_EN ? 'Last checked' : 'Terakhir dicek'} ${data.checked_at}.`;
                window.showToast(data.current, pass ? 'success' : 'error');
            } catch (err) {
                window.showToast(err.message || T.networkError, 'error');
            } finally {
                checkBtn.disabled = false;
                checkBtn.textContent = label;
            }
        });

        const testForm = root.querySelector('[data-chat-test]');
        const out = root.querySelector('[data-chat-test-result]');
        // Friendly names for the route a question took (meta.source).
        // Unknown sources (e.g. POMEC/topology variants) fall back to the raw name.
        const ROUTES = IS_EN
            ? { unmatched: 'Not recognised', greeting: 'Greeting / identity', small_talk: 'Small talk', out_of_scope: 'Off-topic (declined)', 'Security Guardrail': 'Blocked by security', 'RBAC Guard': 'Outside access scope', Maintenance: 'Chatbot switched off', Glossary: 'Knowledge base — glossary', FAQ: 'Knowledge base — FAQ', 'Application Guide': 'Knowledge base — guide', departments: 'Department list', data_availability: 'Available dates', department_reports: 'Report list', report_stats: 'Report statistics', report_detail: 'One report in detail', report_explain: 'Report analysis (AI explains)', report_compare: 'Report KPI comparison', report_row_search: 'Report table row search', cross_analysis: 'Cross-module analysis (POMEC + reports)', pomec_compare: 'POMEC comparison' }
            : { unmatched: 'Belum dikenali', greeting: 'Sapaan / identitas', small_talk: 'Obrolan ringan', out_of_scope: 'Di luar topik (ditolak)', 'Security Guardrail': 'Diblokir keamanan', 'RBAC Guard': 'Di luar hak akses', Maintenance: 'Chatbot dinonaktifkan', Glossary: 'Knowledge base — glosarium', FAQ: 'Knowledge base — FAQ', 'Application Guide': 'Knowledge base — panduan', departments: 'Daftar departemen', data_availability: 'Tanggal data tersedia', department_reports: 'Daftar laporan', report_stats: 'Statistik laporan', report_detail: 'Detail satu laporan', report_explain: 'Analisis laporan (dijelaskan AI)', report_compare: 'Perbandingan KPI laporan', report_row_search: 'Pencarian baris tabel laporan', cross_analysis: 'Korelasi lintas modul (POMEC + laporan)', pomec_compare: 'Perbandingan POMEC' };
        const fact = (k, v) => `<div class="rounded-xl border border-slate-200/80 bg-alabaster px-3 py-2 min-w-0"><div class="text-2xs uppercase tracking-wider text-slate-400">${k}</div><div class="text-xs font-semibold text-navy truncate" title="${escapeHtml(v)}">${escapeHtml(v)}</div></div>`;

        testForm?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = testForm.querySelector('button[type="submit"]');
            const question = testForm.elements.namedItem('question').value.trim();
            if (!question) return;
            btn.disabled = true;
            out.classList.remove('hidden');
            out.innerHTML = `<div class="text-xs text-slate-400 animate-pulse">${IS_EN ? 'Running…' : 'Menjalankan…'}</div>`;
            try {
                const { ok, data } = await post('/admin/chatbot/test', { question, user_id: testForm.elements.namedItem('user_id').value || null });
                if (!ok) throw new Error(extractErrorMessage(data, T.networkError));
                const src = data.meta?.source || '-';
                const d = data.debug || {};
                const unmatched = src === 'unmatched';
                const kb = ['Glossary', 'FAQ', 'Application Guide'].includes(src);
                out.innerHTML = `
                    <div class="grid grid-cols-2 md:grid-cols-5 gap-2 mb-3">
                        ${fact(IS_EN ? 'Route' : 'Jalur', ROUTES[src] || src)}
                        ${fact(kb ? (IS_EN ? 'Article' : 'Artikel') : 'Filter', data.meta?.filters || '—')}
                        ${fact('Intent AI', d.intent || '—')}
                        ${fact(IS_EN ? 'AI calls' : 'Panggilan AI', d.fallback ? `${d.llm_calls} (${d.llm_error_type || (IS_EN ? 'failed → fallback' : 'gagal → cadangan')})` : String(d.llm_calls ?? 0))}
                        ${fact(IS_EN ? 'Time' : 'Waktu', `${((d.latency_ms || 0) / 1000).toFixed(1)} s`)}
                    </div>
                    ${data.meta?.llm_issue ? `<div class="mb-2.5 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800">${escapeHtml(data.meta.llm_issue)}</div>` : ''}
                    <div class="rounded-2xl border ${unmatched ? 'border-amber-200 bg-amber-50/60' : 'border-slate-200/80 bg-slate-50/60'} px-4 py-3 text-sm text-slate-700 leading-relaxed space-y-2">${renderChatText(data.reply || '')}</div>
                    ${data.cards?.length ? `<p class="mt-2 text-2xs text-slate-400">+ ${data.cards.length} ${IS_EN ? 'data card(s) shown under the answer' : 'kartu data ditampilkan di bawah jawaban'}</p>` : ''}
                    ${unmatched ? `<div class="mt-3 flex flex-wrap items-center gap-2 text-xs text-amber-800">${IS_EN ? 'The assistant does not know this yet.' : 'Asisten belum mengenali pertanyaan ini.'}
                        <button type="button" data-kb-from-question="${escapeHtml(question)}" class="px-2.5 py-1 rounded-lg bg-teal/10 text-teal font-semibold hover:bg-teal hover:text-white transition cursor-pointer">${IS_EN ? 'Make article' : 'Jadikan artikel'}</button></div>` : ''}`;
            } catch (err) {
                out.innerHTML = `<div class="text-xs rounded-xl bg-rose-50 border border-rose-200 text-crimson-dark px-3 py-2">${escapeHtml(err.message || T.networkError)}</div>`;
            } finally {
                btn.disabled = false;
            }
        });
    })();

    // [WASTAGE-REPORT] START: Wastage Report dengan pola POMEC Control.
    // Data harian (WASTAGE_RECORDS) dirender di browser; grafik memakai fungsi POMEC (pomecDrawChart, pomecDonut)
    // dan Pengaturan grafik yang sama. Persetujuan lewat alur laporan bersama (detail laporan).
    const wastageRoot = document.getElementById('wastage-root');
    const WST_FIELDS = wastageRoot ? JSON.parse(wastageRoot.dataset.fields || '{}') : {};
    const WST_GROUPS = wastageRoot ? JSON.parse(wastageRoot.dataset.groups || '{}') : {};
    WASTAGE_RECORDS = (boot.wastageRecords || []).map(wstNormalize);
    const WST_GROUP_KEYS = Object.keys(WST_GROUPS);
    const WST_COLORS = { Buffet: '#D97706', Preparation: '#1E6B7B', Plate: '#E11D48', Breakfast: '#7C3AED' };
    const WST_SHADES = {
        Buffet: ['#92400E', '#D97706', '#FBBF24'],
        Preparation: ['#134E5E', '#1E6B7B', '#0891B2', '#67E8F9'],
        Plate: ['#E11D48'],
        Breakfast: ['#7C3AED'],
    };
    const wstFieldsOf = (group) => Object.keys(WST_FIELDS).filter((k) => WST_FIELDS[k].category === group);
    const wstGroupLabel = (group) => WST_GROUPS[group] || group;
    const wstColorOf = (field) => {
        const group = WST_FIELDS[field]?.category;
        return (WST_SHADES[group] || [])[wstFieldsOf(group).indexOf(field)] || WST_COLORS[group] || '#64748B';
    };
    const wstKg = (v) => `${pomecQty(v)} KG`;
    const wstGram = (kg, covers) => (covers > 0 ? `${pomecQty(Math.round((kg / covers) * 10000) / 10)} g/cover` : '-');
    let wstTab = 'all'; // 'all' (Dashboard) | kelompok kategori | 'compare' | 'control'
    let wstYear = '';
    let wstMonth = '';
    let wstMonthInitialized = false;
    let wstView = 'day';
    let wstMetric = 'kg'; // 'kg' | 'cover'
    let wstCmpA = '';
    let wstCmpB = '';
    let wstCmpGroup = 'all';
    let wstStatus = 'all';
    let wstRecordsTable = null;
    let wstReportsTable = null;
    let wstRecordsKey = '';

    // Baris dari server (boot atau respons simpan): tanggal sebagai reading_date (sama dengan POMEC), angka sebagai Number,
    // ditambah jumlah per kelompok (g_Buffet, …) untuk grafik dan tabel.
    function wstNormalize(r) {
        const out = { ...r, reading_date: String(r.reading_date || r.record_date || '').slice(0, 10) };
        Object.keys(WST_FIELDS).forEach((k) => { out[k] = Number(r[k] || 0); });
        ['total_kg', 'kg_per_cover', 'ytd_kg'].forEach((k) => { out[k] = Number(r[k] || 0); });
        ['covers', 'ytd_cover'].forEach((k) => { out[k] = Number(r[k] || 0); });
        Object.entries(WST_FIELDS).forEach(([k, meta]) => { out[`g_${meta.category}`] = (out[`g_${meta.category}`] || 0) + out[k]; });
        return out;
    }

    const wstMonthOnlyName = (month) => (month
        ? new Intl.DateTimeFormat(IS_EN ? 'en-GB' : 'id-ID', { timeZone: 'Asia/Makassar', month: 'long' }).format(new Date(`${month}-15T12:00:00+08:00`))
        : '-');
    const wstYears = () => {
        const nowY = new Date().getFullYear();
        const dataYears = WASTAGE_RECORDS
            .map((r) => Number(String(r.reading_date || '').slice(0, 4)))
            .filter((y) => Number.isInteger(y) && y >= 1900 && y <= nowY + 1);
        const maxY = Math.max(nowY, ...(dataYears.length ? dataYears : [nowY]));
        const minY = Math.min(nowY - 10, ...(dataYears.length ? dataYears : [nowY]));
        const years = [];
        for (let y = maxY; y >= minY; y--) years.push(String(y));
        return years;
    };
    const wstAllMonthsOfYear = (year) => Array.from({ length: 12 }, (_, i) => `${year}-${String(i + 1).padStart(2, '0')}`);
    const wstYearRecords = () => (wstYear ? WASTAGE_RECORDS.filter((r) => String(r.reading_date || '').slice(0, 4) === wstYear) : WASTAGE_RECORDS);
    const wstMonths = (year = '') => {
        const src = year ? WASTAGE_RECORDS.filter((r) => String(r.reading_date || '').slice(0, 4) === year) : wstYearRecords();
        return [...new Set(src.map(pomecMonthOf).filter(Boolean))].sort().reverse();
    };
    const wstOfMonth = (month) => WASTAGE_RECORDS.filter((r) => pomecMonthOf(r) === month);
    const wstActiveRows = () => (wstMonth ? wstOfMonth(wstMonth) : wstYearRecords());
    const wstPeriodLabel = () => (wstMonth ? pomecMonthName(wstMonth) : `${IS_EN ? 'Year' : 'Tahun'} ${wstYear}`);
    const wstSummaryOf = (id) => WASTAGE_REPORTS.find((w) => w.id === id);
    const wstReportOf = (summary) => REPORTS_DATA.find((r) => r.id === summary?.department_report_id || (summary && r.wastage_report_id === summary.id));

    // ponytail: fungsi grafik POMEC membaca bulan, tampilan, dan daftar bulan global; dipinjam sebentar (sinkron).
    function withPomecState(month, view, fn) {
        const saved = [pomecMonth, pomecView, pomecMonthsSource];
        [pomecMonth, pomecView, pomecMonthsSource] = [month || `${wstYear || new Date().getFullYear()}-01`, view, wstYearRecords().map(pomecMonthOf)];
        try {
            return fn();
        } finally {
            [pomecMonth, pomecView, pomecMonthsSource] = saved;
        }
    }

    function renderWastage() {
        if (!wastageRoot) return;
        renderWastageFreshness();
        renderWastageReports();
        if (wastageRoot.dataset.inputOnly === '1') return;

        if (!wstYear) {
            wstYear = WASTAGE_RECORDS.reduce((max, r) => {
                const y = String(r.reading_date || '').slice(0, 4);
                return /^\d{4}$/.test(y) && y > max ? y : max;
            }, '') || String(new Date().getFullYear());
        }

        const months = wstMonths(wstYear);
        const allMonths = wstAllMonthsOfYear(wstYear);
        if (!wstMonthInitialized) {
            wstMonth = months[0] || '';
            wstMonthInitialized = true;
        }
        if (wstMonth && !allMonths.includes(wstMonth)) {
            wstMonth = '';
        }

        const yearSelect = document.getElementById('wastage-year-filter');
        if (yearSelect) {
            yearSelect.innerHTML = wstYears().map((y) => `<option value="${escapeHtml(y)}">${escapeHtml(y)}</option>`).join('');
            yearSelect.value = wstYear;
        }

        const monthSelect = document.getElementById('wastage-month-filter');
        if (monthSelect) {
            monthSelect.innerHTML = `<option value="">${IS_EN ? 'All months' : 'Semua bulan'}</option>`
                + allMonths.map((m) => `<option value="${escapeHtml(m)}">${escapeHtml(wstMonthOnlyName(m))}</option>`).join('');
            monthSelect.value = wstMonth;
        }

        const effectiveView = !wstMonth ? 'month' : wstView;
        document.querySelectorAll('.wastage-tab').forEach((tab) => tab.setAttribute('aria-pressed', tab.dataset.wastageOpen === wstTab ? 'true' : 'false'));
        document.querySelectorAll('[data-wastage-view]').forEach((btn) => btn.setAttribute('aria-pressed', btn.dataset.wastageView === effectiveView ? 'true' : 'false'));
        document.querySelectorAll('[data-wastage-metric]').forEach((btn) => btn.setAttribute('aria-pressed', btn.dataset.wastageMetric === wstMetric ? 'true' : 'false'));
        document.querySelectorAll('[data-wst-chart]').forEach((btn) => btn.setAttribute('aria-pressed', btn.dataset.wstChart === pomecChartType ? 'true' : 'false'));
        document.querySelectorAll('[data-wst-stack]').forEach((btn) => {
            btn.setAttribute('aria-pressed', (btn.dataset.wstStack === 'stack') === pomecStacked ? 'true' : 'false');
            btn.disabled = ['line', 'pie', 'doughnut'].includes(pomecChartType);
        });
        const single = wstTab !== 'all' && wstTab !== 'compare' && wstFieldsOf(wstTab).length < 2;
        const warnings = [];
        if (['pie', 'doughnut'].includes(pomecChartType) && (single || wstMetric === 'cover')) {
            warnings.push(IS_EN ? 'This chart has 1 series — shown as Column.' : 'Grafik ini hanya 1 seri — ditampilkan sebagai Kolom.');
        }
        if (['line', 'area'].includes(pomecChartType) && wstTab !== 'compare') {
            warnings.push(IS_EN ? 'Share charts (composition) are shown as Column.' : 'Grafik porsi (komposisi) ditampilkan sebagai Kolom.');
        }
        const warningBox = document.getElementById('wastage-chart-warning');
        warningBox.textContent = warnings.join(' ');
        warningBox.classList.toggle('hidden', !warnings.length);

        const isCompare = wstTab === 'compare';
        const isControl = wstTab === 'control';
        showModuleControl(wastageRoot, isControl);
        document.querySelectorAll('[data-wastage-period]').forEach((el) => el.classList.toggle('hidden', isCompare));
        document.querySelectorAll('[data-wastage-compare]').forEach((el) => el.classList.toggle('hidden', !isCompare));
        document.getElementById('wastage-main').classList.toggle('hidden', isCompare || isControl);
        document.getElementById('wastage-compare-view').classList.toggle('hidden', !isCompare);
        document.getElementById('wastage-kpis').classList.toggle('hidden', isCompare || isControl);
        if (isControl) return;

        if (isCompare) {
            renderWastageCompare(months);
            setWastageExport(wstCmpA || '');
            return;
        }
        setWastageExport(wstMonth);
        renderWastageKpis();
        renderWastageTrend();
        renderWastageShares();
        renderWastageRecords();
    }

    function setWastageExport(month) {
        const base = wastageRoot.dataset;
        const year = wstYear || (month || String(new Date().getFullYear())).slice(0, 4);
        const excel = document.getElementById('wastage-export-excel');
        const excelYear = document.getElementById('wastage-export-excel-year');
        const pdf = document.getElementById('wastage-export-pdf');
        if (excel) {
            excel.classList.toggle('hidden', !month);
            if (month) {
                excel.href = `${base.exportExcel}?period=${month}`;
                excel.textContent = `Excel · ${pomecMonthName(month)}`;
            }
        }
        if (excelYear) {
            excelYear.href = `${base.exportExcel}?period=${year}`;
            excelYear.textContent = `Excel · ${IS_EN ? 'Year' : 'Tahun'} ${year}`;
        }
        if (pdf) {
            pdf.classList.toggle('hidden', !month);
            if (month) {
                pdf.textContent = `PDF · ${pomecMonthName(month)}`;
                pdf.onclick = () => {
                    pdf.closest('details').open = false;
                    window.openWastagePdfPreview?.(`${base.exportPdf}?period=${month}&mode=preview`, `${base.exportPdf}?period=${month}`, pomecMonthName(month));
                };
            }
        }
    }

    // Kartu ringkas berwarna, sama dengan POMEC: total (putih), per cover (hijau), perlu tindakan (kuning), pembanding (biru muda).
    function renderWastageKpis() {
        const rows = wstActiveRows();
        const isAll = wstTab === 'all';
        const key = isAll ? 'total_kg' : `g_${wstTab}`;
        const kg = pomecSum(rows, key);
        const covers = pomecSum(rows, 'covers');
        const totalKg = pomecSum(rows, 'total_kg');
        const days = rows.length;
        const tile = (tone, label, value, sub, attrs = '') => {
            const tones = {
                white: ['border-slate-200/80 bg-white shadow-[0_1px_3px_rgba(15,23,42,0.04)]', 'text-slate-500', 'text-navy', 'text-slate-400'],
                emerald: ['border-emerald-200/70 bg-emerald-50/50', 'text-emerald-800', 'text-emerald-700', 'text-emerald-700/80'],
                amber: ['border-amber-200/70 bg-amber-50/50 hover:border-amber-300 cursor-pointer transition', 'text-amber-800', 'text-amber-700', 'text-amber-700/80'],
                cyan: ['border-cyan-200/70 bg-cyan-50/50', 'text-teal', 'text-teal', 'text-slate-500'],
            }[tone];
            return `<div class="rounded-xl border ${tones[0]} p-3.5 space-y-1" ${attrs}>
                <dt class="text-2xs font-medium ${tones[1]}">${label}</dt>
                <dd class="text-2xl font-heading font-extrabold font-mono-num ${tones[2]}">${value}</dd>
                <dd class="text-2xs font-mono-num ${tones[3]}">${sub}</dd>
            </div>`;
        };
        const awaiting = WASTAGE_REPORTS.filter((w) => ['submitted', 'in_review'].includes(w.status)).length;
        const returned = WASTAGE_REPORTS.filter((w) => w.status === 'returned').length;
        const atGm = WASTAGE_REPORTS.filter((w) => w.status === 'reviewed').length;
        // GM: tindakannya adalah menyetujui laporan yang sudah disetujui HOD.
        const action = CURRENT_USER.role === 'gm'
            ? tile('amber', `${IS_EN ? 'Needs Your Approval' : 'Perlu Persetujuan Anda'} &rarr;`, atGm,
                `${IS_EN ? 'approved by HOD' : 'sudah disetujui HOD'}${awaiting ? ` · ${awaiting} ${IS_EN ? 'awaiting HOD' : 'menunggu HOD'}` : ''}`,
                `role="button" tabindex="0" data-wastage-queue="reviewed" title="${IS_EN ? 'Show reports awaiting your approval' : 'Tampilkan laporan yang menunggu persetujuan Anda'}"`)
            : tile('amber', `${IS_EN ? 'Needs Action' : 'Perlu Tindakan'} &rarr;`, awaiting,
                `${IS_EN ? 'awaiting HOD' : 'menunggu HOD'}${returned ? ` · ${returned} ${IS_EN ? 'returned' : 'dikembalikan'}` : ''}`,
                `role="button" tabindex="0" data-wastage-queue="submitted" title="${IS_EN ? 'Show reports awaiting HOD' : 'Tampilkan laporan yang menunggu HOD'}"`);
        // Per cover dibandingkan per hari supaya bulan yang belum lengkap tidak terlihat turun.
        const periodName = wstPeriodLabel();
        const gramNow = covers ? (kg / covers) * 1000 : 0;
        let prevRows = [];
        let vsLabel = '';
        let coverVsText = '-';
        let perDayVsText = '-';

        if (wstMonth) {
            const prevMonth = pomecPrevMonth(wstMonth);
            prevRows = wstOfMonth(prevMonth);
            vsLabel = pomecMonthName(prevMonth);
            const prevCovers = pomecSum(prevRows, 'covers');
            const gramPrev = prevCovers ? (pomecSum(prevRows, key) / prevCovers) * 1000 : 0;
            const change = days ? pomecChange(gramNow, gramPrev, prevMonth) : { text: '', tone: '' };
            const perDay = days ? pomecChange(days ? kg / days : 0, prevRows.length ? pomecSum(prevRows, key) / prevRows.length : 0, prevMonth) : { text: '', tone: '' };
            coverVsText = escapeHtml(change.text.replace(/ vs .*/, '') || '-');
            perDayVsText = escapeHtml(perDay.text.replace(/ vs .*/, '') || '-');
        } else {
            const prevYear = String(Number(wstYear) - 1);
            prevRows = WASTAGE_RECORDS.filter((r) => String(r.reading_date || '').slice(0, 4) === prevYear);
            vsLabel = `${IS_EN ? 'Year' : 'Tahun'} ${prevYear}`;
            const prevCovers = pomecSum(prevRows, 'covers');
            const gramPrev = prevCovers ? (pomecSum(prevRows, key) / prevCovers) * 1000 : 0;
            const pctCover = gramPrev > 0 && days ? Math.round(((gramNow - gramPrev) / gramPrev) * 1000) / 10 : null;
            const perDayNow = days ? kg / days : 0;
            const perDayPrev = prevRows.length ? pomecSum(prevRows, key) / prevRows.length : 0;
            const pctDay = perDayPrev > 0 && days ? Math.round(((perDayNow - perDayPrev) / perDayPrev) * 1000) / 10 : null;
            coverVsText = pctCover === null ? '-' : (pctCover === 0 ? `= ${prevYear}` : `${pctCover > 0 ? '▲' : '▼'} ${pomecQty(Math.abs(pctCover))}%`);
            perDayVsText = pctDay === null ? '-' : (pctDay === 0 ? `= ${prevYear}` : `${pctDay > 0 ? '▲' : '▼'} ${pomecQty(Math.abs(pctDay))}%`);
        }

        if (isAll) {
            document.getElementById('wastage-kpis').innerHTML = [
                tile('white', `Total Wastage · ${escapeHtml(periodName)}`, rows.length ? wstKg(kg) : '-', `${days} ${IS_EN ? `${(days) === 1 ? 'day' : 'days'} recorded` : 'hari tercatat'} · ${pomecQty(covers)} cover`),
                tile('emerald', IS_EN ? 'Waste per cover' : 'Sisa per cover', rows.length ? wstGram(kg, covers) : '-', `${IS_EN ? 'avg' : 'rata-rata'} ${wstKg(days ? kg / days : 0)}/${IS_EN ? 'day' : 'hari'}`),
                action,
                tile('cyan', `Per cover vs ${escapeHtml(vsLabel)}`, coverVsText, IS_EN ? 'grams per guest cover' : 'gram per cover tamu'),
            ].join('');
            return;
        }
        const peak = rows.reduce((best, r) => (r[key] > (best?.[key] ?? -1) ? r : best), null);
        const share = totalKg ? Math.round((kg / totalKg) * 1000) / 10 : 0;
        document.getElementById('wastage-kpis').innerHTML = [
            tile('white', `${escapeHtml(wstGroupLabel(wstTab))} · ${escapeHtml(periodName)}`, rows.length ? wstKg(kg) : '-', `${pomecQty(share)}% ${IS_EN ? 'of total waste' : 'dari total sisa'}`),
            tile('emerald', IS_EN ? 'Per cover' : 'Per cover', rows.length ? wstGram(kg, covers) : '-', `${IS_EN ? 'avg' : 'rata-rata'} ${wstKg(days ? kg / days : 0)}/${IS_EN ? 'day' : 'hari'}`),
            tile('white', IS_EN ? 'Highest day' : 'Hari tertinggi', peak ? wstKg(peak[key]) : '-', peak ? escapeHtml(formatWitaDateLabel(peak.reading_date, IS_EN)) : '-'),
            tile('cyan', `${IS_EN ? 'Per day vs' : 'Per hari vs'} ${escapeHtml(vsLabel)}`, perDayVsText, IS_EN ? 'KG per recorded day' : 'KG per hari tercatat'),
        ].join('');
    }

    // Grafik utama: Ringkasan = 4 kategori; tab kategori = sumber di kategori itu; atau jumlah cover tamu.
    function renderWastageTrend() {
        const effectiveView = !wstMonth ? 'month' : wstView;
        const rows = effectiveView === 'month' ? wstYearRecords() : wstOfMonth(wstMonth);
        const prevRows = (effectiveView === 'day' && wstMonth) ? wstOfMonth(pomecPrevMonth(wstMonth)) : [];
        const isAll = wstTab === 'all';
        const isCover = wstMetric === 'cover';
        const series = isCover
            ? [{ label: IS_EN ? 'Guest covers' : 'Cover tamu', rows, key: 'covers', color: '#0891B2', prevRows }]
            : (isAll
                ? WST_GROUP_KEYS.map((g) => ({ label: wstGroupLabel(g), rows, key: `g_${g}`, color: WST_COLORS[g], prevRows }))
                : wstFieldsOf(wstTab).map((k) => ({ label: WST_FIELDS[k].label, rows, key: k, color: wstColorOf(k), prevRows })));
        const scope = isAll ? (IS_EN ? 'All categories' : 'Semua kategori') : wstGroupLabel(wstTab);
        const periodUnit = effectiveView === 'month' ? (IS_EN ? 'month' : 'bulan') : (effectiveView === 'week' ? (IS_EN ? 'week' : 'minggu') : (IS_EN ? 'day' : 'hari'));
        document.getElementById('wastage-chart-title').textContent = `${isCover ? (IS_EN ? 'Guest Covers' : 'Cover Tamu') : `Food Waste ${isAll ? '' : wstGroupLabel(wstTab)}`} · ${pomecPeriod(effectiveView)}`.replace('  ', ' ');
        document.getElementById('wastage-chart-note').textContent = isCover
            ? (IS_EN ? `Number of guests served per ${periodUnit}; used to calculate waste per cover.` : `Jumlah tamu yang dilayani per ${periodUnit}; dipakai untuk menghitung sisa per cover.`)
            : `${scope} · KG per ${periodUnit}`;
        document.getElementById('wastage-chart-hint').textContent = rows.length
            ? (effectiveView === 'day'
                ? (IS_EN ? 'Click a bar to open the report for that date. The faint line is the previous month.' : 'Klik batang untuk membuka laporan tanggal itu. Garis tipis adalah bulan sebelumnya.')
                : (effectiveView === 'month'
                    ? (IS_EN ? 'Click a bar to view daily details for that month.' : 'Klik batang untuk melihat rincian harian bulan itu.')
                    : (IS_EN ? 'Click a bar to open the report for that week.' : 'Klik batang untuk membuka laporan minggu itu.')))
            : (IS_EN ? 'No data for this period yet.' : 'Belum ada data untuk periode ini.');
        const unit = isCover ? 'cover' : 'KG';
        const trendCanvas = document.getElementById('wastage-chart-trend');
        setChartEmpty(trendCanvas, rows.length === 0, IS_EN ? 'No wastage data for this period yet.' : 'Belum ada data wastage untuk periode ini.');
        if (!rows.length) return;
        withPomecState(wstMonth || `${wstYear}-01`, effectiveView, () => pomecDrawChart(trendCanvas, series, {
            name: `${scope} (${unit})`,
            format: (v, short) => (short ? pomecQty(v) : `${pomecQty(v)} ${unit}`),
            legend: series.length > 1,
            axis: unit,
            onPick: (bucket) => {
                if (!bucket) return;
                if (effectiveView === 'month') {
                    wstMonth = bucket.key;
                    wstView = 'day';
                    renderWastage();
                    return;
                }
                wstOpenReportFor(bucket);
            },
        }));
    }

    // Klik grafik: buka laporan F&B yang memuat tanggal itu (minggu: tanggal pertama yang tercatat).
    function wstOpenReportFor(bucket) {
        if (!bucket) return;
        const rec = wstView === 'day'
            ? WASTAGE_RECORDS.find((r) => r.reading_date === bucket.key)
            : wstActiveRows().find((r) => pomecBucketKey(r, 'week') === bucket.key);
        const report = wstReportOf(wstSummaryOf(rec?.wastage_report_id));
        if (report) window.openReportDetail(report.id, wstView === 'day' ? bucket.key : null);
    }

    function renderWastageShares() {
        const rows = wstActiveRows();
        const kgFormat = (v) => wstKg(v);
        const set = (id, title, note) => {
            document.getElementById(`${id}-title`).textContent = title;
            document.getElementById(`${id}-note`).textContent = note;
        };
        const periodText = wstMonth ? pomecMonthName(wstMonth) : (IS_EN ? `All months · ${wstYear}` : `Semua bulan · ${wstYear}`);
        if (wstTab === 'all') {
            set('wastage-share-group', IS_EN ? 'Waste by category' : 'Komposisi per kategori', `${IS_EN ? 'Share of food waste' : 'Porsi dari sisa makanan'} · ${periodText}`);
            set('wastage-share-item', IS_EN ? 'Waste by source' : 'Sisa per sumber', IS_EN ? 'Which kitchen or outlet wastes the most' : 'Dapur atau outlet mana yang paling banyak sisa');
            const s1 = pomecDonut('wastage-share-group', WST_GROUP_KEYS.map((g) => ({ label: wstGroupLabel(g), value: pomecSum(rows, `g_${g}`), color: WST_COLORS[g] })), kgFormat);
            const s2 = pomecDonut('wastage-share-item', Object.keys(WST_FIELDS).map((k) => ({ label: WST_FIELDS[k].label, value: pomecSum(rows, k), color: wstColorOf(k) }))
                .sort((a, b) => b.value - a.value), kgFormat);
            document.getElementById('wastage-share-group')?.parentElement?.classList.toggle('hidden', !s1 && !s2);
            return;
        }
        set('wastage-share-group', `${IS_EN ? 'Within' : 'Di dalam'} ${wstGroupLabel(wstTab)}`, `${IS_EN ? 'Share per source' : 'Porsi per sumber'} · ${periodText}`);
        set('wastage-share-item', IS_EN ? 'Category vs the rest' : 'Kategori ini vs lainnya', IS_EN ? 'Share of total food waste' : 'Porsi dari total sisa makanan');
        const s1 = pomecDonut('wastage-share-group', wstFieldsOf(wstTab).map((k) => ({ label: WST_FIELDS[k].label, value: pomecSum(rows, k), color: wstColorOf(k) })), kgFormat);
        const own = pomecSum(rows, `g_${wstTab}`);
        const s2 = pomecDonut('wastage-share-item', [
            { label: wstGroupLabel(wstTab), value: own, color: WST_COLORS[wstTab] },
            { label: IS_EN ? 'Other categories' : 'Kategori lain', value: pomecSum(rows, 'total_kg') - own, color: isDarkTheme() ? '#475569' : '#CBD5E1' },
        ], kgFormat);
        document.getElementById('wastage-share-group')?.parentElement?.classList.toggle('hidden', !s1 && !s2);
    }

    // Rincian harian (TanStack): kolom kategori di Ringkasan, kolom sumber di tab kategori.
    function renderWastageRecords() {
        const pdfBase = '/wastage/records';
        wstRecordsTable ??= createDataTable({
            tableId: 'wastage-records-table',
            pagerId: 'wastage-records-pagination',
            sorting: [{ id: 'reading_date', desc: true }],
            empty: () => (IS_EN ? 'No data for this month yet.' : 'Belum ada data untuk bulan ini.'),
            columns: [
                { id: 'reading_date', header: () => (IS_EN ? 'Date' : 'Tanggal'), accessor: (r) => r.reading_date, tdClass: 'font-mono-num text-slate-600 whitespace-nowrap', cell: (r) => escapeHtml(formatWitaDateLabel(r.reading_date, IS_EN)) },
                ...WST_GROUP_KEYS.map((g) => ({
                    id: `g_${g}`,
                    header: () => `${wstGroupLabel(g)} (KG)`,
                    accessor: (r) => r[`g_${g}`],
                    align: 'right',
                    visible: () => wstTab === 'all',
                    tdClass: 'font-mono-num text-slate-600 whitespace-nowrap',
                    cell: (r) => pomecQty(r[`g_${g}`]),
                })),
                ...Object.keys(WST_FIELDS).map((k) => ({
                    id: k,
                    header: () => `${WST_FIELDS[k].label} (KG)`,
                    accessor: (r) => r[k],
                    align: 'right',
                    // Kategori satu sumber (Plate, Breakfast) cukup kolom totalnya.
                    visible: () => WST_FIELDS[k].category === wstTab && wstFieldsOf(wstTab).length > 1,
                    tdClass: 'font-mono-num text-slate-600 whitespace-nowrap',
                    cell: (r) => pomecQty(r[k]),
                })),
                { id: 'total_kg', header: () => (wstTab === 'all' ? 'Total (KG)' : `${wstGroupLabel(wstTab)} (KG)`), accessor: (r) => (wstTab === 'all' ? r.total_kg : r[`g_${wstTab}`]), align: 'right', tdClass: 'font-mono-num whitespace-nowrap', cell: (r) => `<span class="font-semibold text-navy">${pomecQty(wstTab === 'all' ? r.total_kg : r[`g_${wstTab}`])}</span>` },
                { id: 'covers', header: 'Cover', accessor: (r) => r.covers, align: 'right', tdClass: 'font-mono-num text-slate-600 whitespace-nowrap', cell: (r) => pomecQty(r.covers) },
                { id: 'gram', header: () => (IS_EN ? 'Grams / cover' : 'Gram / cover'), accessor: (r) => (r.covers ? (wstTab === 'all' ? r.total_kg : r[`g_${wstTab}`]) / r.covers : 0), align: 'right', tdClass: 'font-mono-num text-slate-600 whitespace-nowrap', cell: (r) => wstGram(wstTab === 'all' ? r.total_kg : r[`g_${wstTab}`], r.covers).replace(' g/cover', '') },
                { id: 'record_code', header: () => (IS_EN ? 'Report ID' : 'ID Laporan'), accessor: (r) => r.record_code || '', tdClass: 'font-mono-num text-2xs text-teal whitespace-nowrap', cell: (r) => escapeHtml(r.record_code || '-') },
                {
                    id: 'actions',
                    header: '',
                    align: 'right',
                    tdClass: 'whitespace-nowrap',
                    cell: (r) => `<button type="button" data-wastage-row-pdf="${Number(r.id)}" data-date="${escapeHtml(r.reading_date)}" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-navy hover:text-white text-navy text-2xs font-semibold transition cursor-pointer">PDF</button>`,
                },
            ],
        });
        if (!wstRecordsTable) return;
        document.getElementById('wastage-records-title').textContent = `${IS_EN ? 'Daily Details' : 'Rincian Harian'} · ${wstTab === 'all' ? (IS_EN ? 'All categories' : 'Semua kategori') : wstGroupLabel(wstTab)} · ${wstPeriodLabel()}`;
        const key = `${wstTab}|${wstYear}|${wstMonth}`;
        wstRecordsTable.setData(wstActiveRows(), { resetPage: key !== wstRecordsKey });
        wstRecordsKey = key;
        document.querySelectorAll('[data-wastage-row-pdf]').forEach((btn) => {
            btn.onclick = () => window.openWastagePdfPreview?.(`${pdfBase}/${btn.dataset.wastageRowPdf}/pdf?mode=preview`, `${pdfBase}/${btn.dataset.wastageRowPdf}/pdf`, formatWitaDateLabel(btn.dataset.date, IS_EN));
        });
    }

    // Status pembaruan, seperti POMEC: data terakhir, berapa hari tertinggal, dan antrean laporan.
    function renderWastageFreshness() {
        const box = document.getElementById('wastage-freshness');
        if (!box) return;
        const last = WASTAGE_RECORDS.reduce((max, r) => (r.reading_date > max ? r.reading_date : max), '');
        const today = formatWitaIsoDate(new Date());
        const behind = last ? Math.max(0, Math.round((new Date(`${today}T12:00:00`) - new Date(`${last}T12:00:00`)) / 86400000) - 1) : null;
        const queue = [
            ['submitted', IS_EN ? 'awaiting HOD' : 'menunggu HOD', 'bg-amber-50 text-amber-800 border-amber-200', ['submitted', 'in_review']],
            ['reviewed', IS_EN ? 'awaiting GM' : 'menunggu GM', 'bg-cyan-50 text-teal border-cyan-200', ['reviewed']],
            ['returned', IS_EN ? 'returned' : 'dikembalikan', 'bg-rose-50 text-crimson-dark border-rose-200', ['returned']],
            ['draft', IS_EN ? 'in draft' : 'masih draft', 'bg-slate-50 text-slate-600 border-slate-200', ['draft']],
        ].map(([filter, label, tone, statuses]) => {
            const n = WASTAGE_REPORTS.filter((w) => statuses.includes(w.status)).length;
            return n ? `<button type="button" data-wastage-queue="${filter}" class="px-2.5 py-1 rounded-full border font-semibold transition hover:opacity-80 cursor-pointer ${tone}">${n} ${IS_EN ? `${(n) === 1 ? 'report' : 'reports'}` : 'laporan'} ${label}</button>` : '';
        }).join('');
        box.innerHTML = `<span>${IS_EN ? 'Latest daily record' : 'Data harian terakhir'}: <strong class="font-mono-num text-navy">${last ? escapeHtml(formatWitaDateLabel(last, IS_EN)) : (IS_EN ? 'No data yet' : 'Belum ada data')}</strong></span>`
            + (behind ? `<span class="inline-flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-amber-500" aria-hidden="true"></span><span class="font-semibold text-amber-700">${behind} ${IS_EN ? `${(behind) === 1 ? 'day' : 'days'} behind` : 'hari tertinggal'}</span></span>` : '')
            + `<span class="flex flex-wrap gap-1.5 ml-auto">${queue}</span>`;
    }

    // Daftar laporan Wastage, kolom dan status sama dengan POMEC; periksa/setujui lewat detail laporan bersama.
    function renderWastageReports() {
        const canDelete = wastageRoot?.dataset.canDelete === '1';
        wstReportsTable ??= createDataTable({
            tableId: 'wastage-reports-table',
            pagerId: 'wastage-reports-pagination',
            pageSize: 6,
            pageSizeOptions: [6, 12, 24],
            sorting: [{ id: 'uploaded', desc: true }],
            empty: () => (IS_EN ? 'No reports with this status.' : 'Belum ada laporan dengan status ini.'),
            columns: [
                {
                    id: 'report',
                    header: () => (IS_EN ? 'Report' : 'Laporan'),
                    accessor: (w) => w.report_code,
                    cell: (w) => `<div class="font-semibold text-navy font-mono-num">${escapeHtml(wstReportOf(w)?.report_code || w.report_code)}</div>
                        <div class="text-2xs text-slate-500 truncate max-w-[260px]">${escapeHtml(w.report_code)} · ${escapeHtml(w.source_type === 'manual' ? (IS_EN ? 'Manual entry' : 'Input manual') : (w.original_filename || '-'))}</div>`,
                },
                {
                    id: 'period',
                    header: () => (IS_EN ? 'Period' : 'Periode'),
                    accessor: (w) => w.first_date || w.period_month,
                    tdClass: 'font-mono-num text-slate-600 whitespace-nowrap',
                    cell: (w) => {
                        if (!w.first_date) return escapeHtml(pomecMonthName(w.period_month));
                        const range = w.first_date === w.last_date ? formatWitaDateLabel(w.last_date, IS_EN) : `${Number(w.first_date.slice(8))}–${formatWitaDateLabel(w.last_date, IS_EN)}`;
                        return `${escapeHtml(range)}<div class="text-2xs text-slate-400">${w.days_count} ${IS_EN ? `${(w.days_count) === 1 ? 'day' : 'days'}` : 'hari'}</div>`;
                    },
                },
                {
                    id: 'total',
                    header: () => 'Total',
                    accessor: (w) => Number(w.total_wastage_kg || 0),
                    align: 'right',
                    tdClass: 'font-mono-num whitespace-nowrap',
                    cell: (w) => `<span class="font-semibold text-navy">${wstKg(w.total_wastage_kg)}</span><div class="text-2xs text-slate-500">${pomecQty(w.total_cover)} cover · ${wstGram(Number(w.total_wastage_kg), Number(w.total_cover))}</div>`,
                },
                {
                    id: 'uploaded',
                    header: () => (IS_EN ? 'Submitted by (WITA)' : 'Dikirim oleh (WITA)'),
                    accessor: (w) => w.imported_at || w.created_at || '',
                    cell: (w) => `<div class="text-navy">${escapeHtml(w.importer_name || '-')}</div><div class="text-2xs font-mono-num text-slate-400">${escapeHtml(formatWita(w.imported_at || w.created_at, true))}</div>`,
                },
                {
                    id: 'status',
                    header: 'Status',
                    accessor: (w) => POMEC_STATUS_ORDER[w.status] ?? 9,
                    tdClass: 'whitespace-nowrap',
                    cell: (w) => pomecStatusBadge(w.status) + (w.status === 'returned' && w.review_note ? `<div class="mt-1 text-2xs text-crimson-dark max-w-[220px] truncate" title="${escapeHtml(w.review_note)}">${escapeHtml(w.review_note)}</div>` : ''),
                },
                {
                    id: 'actions',
                    header: () => (IS_EN ? 'Action' : 'Aksi'),
                    align: 'right',
                    tdClass: 'whitespace-nowrap',
                    cell: (w) => {
                        const report = wstReportOf(w);
                        const open = report ? `<button type="button" data-wastage-open-report="${Number(report.id)}" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-navy hover:text-white text-navy text-xs font-semibold transition cursor-pointer">${canReviewReport(report) || canApproveReport(report) ? T.review : T.view}</button>` : '';
                        const del = canDelete ? `<button type="button" data-wastage-delete="${Number(w.id)}" class="ml-1 px-2.5 py-1.5 rounded-xl text-slate-400 hover:text-crimson-dark hover:bg-rose-50 text-xs font-semibold transition cursor-pointer disabled:opacity-50">${IS_EN ? 'Delete' : 'Hapus'}</button>` : '';
                        return open + del;
                    },
                },
            ],
        });
        if (!wstReportsTable) return;
        document.querySelectorAll('[data-wastage-status]').forEach((btn) => {
            const key = btn.dataset.wastageStatus;
            btn.setAttribute('aria-pressed', key === wstStatus ? 'true' : 'false');
            const count = key === 'all' ? WASTAGE_REPORTS.length : WASTAGE_REPORTS.filter((w) => w.status === key).length;
            btn.querySelector('[data-count]').textContent = count || '';
        });
        document.getElementById('wastage-batch-count').textContent = WASTAGE_REPORTS.length;
        wstReportsTable.setData(WASTAGE_REPORTS.filter((w) => wstStatus === 'all' || w.status === wstStatus));
    }

    // Perbandingan dua bulan (seperti POMEC): per hari supaya bulan yang belum lengkap tetap adil.
    function renderWastageCompare(months) {
        const allMonths = wstAllMonthsOfYear(wstYear);
        if (!allMonths.includes(wstCmpA)) {
            wstCmpA = months.includes(wstMonth) ? wstMonth : (months[0] || allMonths[allMonths.length - 1]);
        }
        if (!allMonths.includes(wstCmpB) || wstCmpB === wstCmpA) {
            const prev = wstCmpA ? pomecPrevMonth(wstCmpA) : '';
            wstCmpB = (prev && allMonths.includes(prev))
                ? prev
                : (months.find((m) => m !== wstCmpA) || allMonths.find((m) => m !== wstCmpA) || '');
        }
        const options = allMonths.map((m) => `<option value="${escapeHtml(m)}">${escapeHtml(wstMonthOnlyName(m))}</option>`).join('');
        [['a', wstCmpA], ['b', wstCmpB]].forEach(([side, value]) => {
            const select = document.getElementById(`wastage-cmp-${side}`);
            if (select) {
                select.innerHTML = options;
                select.value = value;
            }
        });
        const nameA = pomecMonthName(wstCmpA);
        const nameB = pomecMonthName(wstCmpB);
        document.getElementById('wastage-cmp-head-a').textContent = nameA;
        document.getElementById('wastage-cmp-head-b').textContent = nameB;
        const a = wstOfMonth(wstCmpA);
        const b = wstOfMonth(wstCmpB);
        const perDay = (rows, key) => (rows.length ? pomecSum(rows, key) / rows.length : 0);
        const gram = (rows, key) => {
            const covers = pomecSum(rows, 'covers');
            return covers ? (pomecSum(rows, key) / covers) * 1000 : 0;
        };
        const dayText = IS_EN ? 'day' : 'hari';
        const kpi = (label, value, hint, tone = 'text-navy') => `<div>
            <dt class="text-2xs text-slate-500">${label}</dt>
            <dd class="text-2xl font-heading font-extrabold font-mono-num ${tone}">${value}</dd>
            <dd class="text-2xs text-slate-500">${hint}</dd>
        </div>`;
        const hint = (rows) => (rows.length ? `${IS_EN ? 'Avg' : 'Rata-rata'} ${wstKg(perDay(rows, 'total_kg'))}/${dayText} · ${wstGram(pomecSum(rows, 'total_kg'), pomecSum(rows, 'covers'))}` : (IS_EN ? 'No data' : 'Belum ada data'));
        const change = (a.length && b.length) ? pomecChange(perDay(a, 'total_kg'), perDay(b, 'total_kg'), wstCmpB) : { text: '', tone: '' };
        document.getElementById('wastage-cmp-kpis').innerHTML = [
            kpi(`Food waste · ${escapeHtml(nameA)}`, a.length ? wstKg(pomecSum(a, 'total_kg')) : '-', hint(a)),
            kpi(`Food waste · ${escapeHtml(nameB)}`, b.length ? wstKg(pomecSum(b, 'total_kg')) : '-', hint(b)),
            kpi(IS_EN ? 'Change per day' : 'Perubahan per hari', escapeHtml(change.text || '-'), IS_EN ? 'KG per recorded day' : 'KG per hari tercatat', change.tone || 'text-slate-400'),
        ].join('');

        const pct = (c) => escapeHtml(c.text.replace(/ vs .*/, '') || '-');
        const cell = (rows, key) => (rows.length
            ? `<div><span class="font-semibold text-navy">${pomecQty(pomecSum(rows, key))}</span> <span class="text-slate-400">KG</span></div><div class="text-2xs text-slate-500">${pomecQty(perDay(rows, key))} KG/${dayText} · ${pomecQty(Math.round(gram(rows, key) * 10) / 10)} g/cover</div>`
            : '<span class="text-slate-300">—</span>');
        const row = (label, color, key, bold = false) => {
            const kg = (a.length && b.length) ? pomecChange(perDay(a, key), perDay(b, key), wstCmpB) : { text: '', tone: '' };
            const g = (a.length && b.length) ? pomecChange(gram(a, key), gram(b, key), wstCmpB) : { text: '', tone: '' };
            return `<tr class="${bold ? 'bg-slate-50/70 dark:bg-white/[0.02]' : ''}">
                <td class="py-3 px-5 ${bold ? 'font-bold' : 'font-semibold'} text-navy whitespace-nowrap"><span class="inline-flex items-center gap-2">${color ? `<span class="w-2 h-2 rounded-full" style="background-color:${color}" aria-hidden="true"></span>` : ''}${escapeHtml(label)}</span></td>
                <td class="py-3 px-5 text-right font-mono-num">${cell(a, key)}</td>
                <td class="py-3 px-5 text-right font-mono-num">${cell(b, key)}</td>
                <td class="py-3 px-5 text-right font-mono-num"><div class="font-semibold ${kg.tone}">${pct(kg)} <span class="font-normal text-2xs text-slate-500">KG/${dayText}</span></div><div class="font-semibold ${g.tone}">${pct(g)} <span class="font-normal text-2xs text-slate-500">g/cover</span></div></td>
            </tr>`;
        };
        document.getElementById('wastage-cmp-rows').innerHTML = WST_GROUP_KEYS.map((g) => row(wstGroupLabel(g), WST_COLORS[g], `g_${g}`)).join('')
            + row('Total', null, 'total_kg', true);

        // Rata-rata KG per hari per kategori: bulan A tegas, bulan B pudar.
        const canvas = document.getElementById('wastage-cmp-chart');
        const hasWstCmp = a.length > 0 || b.length > 0;
        setChartEmpty(canvas, !hasWstCmp, IS_EN ? 'No wastage data to compare yet.' : 'Belum ada data wastage untuk dibandingkan.');
        if (hasWstCmp) {
            destroyChart(canvas);
            makeChart(canvas, {
                type: 'bar',
                data: {
                    labels: WST_GROUP_KEYS.map(wstGroupLabel),
                    datasets: [
                        { label: nameA, data: WST_GROUP_KEYS.map((g) => (a.length ? Number(perDay(a, `g_${g}`).toFixed(2)) : null)), backgroundColor: isDarkTheme() ? '#38BDF8' : '#1E6B7B', maxBarThickness: 56, borderWidth: 0 },
                        { label: nameB, data: WST_GROUP_KEYS.map((g) => (b.length ? Number(perDay(b, `g_${g}`).toFixed(2)) : null)), backgroundColor: '#94A3B8', maxBarThickness: 56, borderWidth: 0 },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    layout: { padding: { top: 6, right: 10 } },
                    plugins: {
                        legend: { position: 'top', align: 'end', labels: { boxWidth: 8, boxHeight: 8, usePointStyle: true, font: { size: 11, weight: '600' } } },
                        tooltip: { callbacks: { label: (item) => `${item.dataset.label}: ${wstKg(item.raw)}/${dayText}` } },
                    },
                    scales: {
                        x: { grid: { display: false }, border: { display: false }, ticks: { font: { size: 11, weight: '600' } } },
                        y: { beginAtZero: true, grace: '10%', grid: { color: chartGridColor() }, border: { display: false }, title: { display: true, text: 'KG', font: { size: 11, weight: '600' } }, ticks: { font: { size: 11 } } },
                    },
                },
            });
        }

        renderWastageCompareSummary(nameA, nameB, a, b);
        renderWastageCompareTrends(nameA, nameB);
    }

    function renderWastageCompareSummary(nameA, nameB, a, b) {
        const box = document.getElementById('wastage-cmp-summary');
        if (!a.length) {
            box.textContent = IS_EN ? `No data in ${nameA} to compare with yet.` : `Belum ada data di ${nameA} untuk dibandingkan.`;
            return;
        }
        if (!b.length) {
            box.textContent = IS_EN ? `No data in ${nameB} to compare with yet.` : `Belum ada data di ${nameB} untuk dibandingkan.`;
            return;
        }
        const perDay = (rows, key) => (rows.length ? pomecSum(rows, key) / rows.length : 0);
        const sentences = [];
        const diff = perDay(a, 'total_kg') - perDay(b, 'total_kg');
        const base = perDay(b, 'total_kg');
        if (a.length && base) {
            sentences.push(IS_EN
                ? `Compared with ${nameB}, food waste per day is ${diff > 0 ? 'up' : 'down'} ${wstKg(Math.abs(diff))} (${pomecQty(Math.round((Math.abs(diff) / base) * 1000) / 10)}%).`
                : `Dibanding ${nameB}, sisa makanan per hari ${diff > 0 ? 'naik' : 'turun'} ${wstKg(Math.abs(diff))} (${pomecQty(Math.round((Math.abs(diff) / base) * 1000) / 10)}%).`);
        }
        const changes = WST_GROUP_KEYS.map((g) => {
            const now = perDay(a, `g_${g}`);
            const before = perDay(b, `g_${g}`);
            return { g, pct: now && before ? Math.round(((now - before) / before) * 1000) / 10 : null };
        }).filter((c) => c.pct !== null).sort((x, y) => y.pct - x.pct);
        const up = changes.find((c) => c.pct > 0);
        const down = [...changes].reverse().find((c) => c.pct < 0);
        if (up) sentences.push(IS_EN ? `Largest increase: ${wstGroupLabel(up.g)} +${pomecQty(up.pct)}% per day.` : `Kenaikan terbesar: ${wstGroupLabel(up.g)} +${pomecQty(up.pct)}% per hari.`);
        if (down) sentences.push(IS_EN ? `Largest decrease: ${wstGroupLabel(down.g)} ${pomecQty(down.pct)}% per day.` : `Penurunan terbesar: ${wstGroupLabel(down.g)} ${pomecQty(down.pct)}% per hari.`);
        const byDay = (rows) => Object.fromEntries(rows.map((r) => [Number(r.reading_date.slice(8)), r.total_kg]));
        const dayA = byDay(a);
        const dayB = byDay(b);
        const widest = Object.keys(dayA).filter((d) => d in dayB)
            .reduce((best, d) => (Math.abs(dayA[d] - dayB[d]) > Math.abs(best ? dayA[best] - dayB[best] : -1) ? d : best), null);
        if (widest) {
            sentences.push(IS_EN
                ? `Widest daily gap: day ${widest} (${wstKg(dayA[widest])} vs ${wstKg(dayB[widest])}).`
                : `Selisih harian terbesar: tanggal ${widest} (${wstKg(dayA[widest])} vs ${wstKg(dayB[widest])}).`);
        }
        box.textContent = sentences.join(' ') || (IS_EN ? 'Not enough data to compare.' : 'Data belum cukup untuk dibandingkan.');
    }

    // Tren antarbulan (semua bulan, A/B ditandai; klik bulan = jadikan bulan pertama) dan per tanggal (A batang, B garis).
    function renderWastageCompareTrends(nameA, nameB) {
        document.querySelectorAll('[data-wst-cmp-group]').forEach((btn) => btn.setAttribute('aria-pressed', btn.dataset.wstCmpGroup === wstCmpGroup ? 'true' : 'false'));
        const isAll = wstCmpGroup === 'all';
        const key = isAll ? 'total_kg' : `g_${wstCmpGroup}`;
        const label = isAll ? (IS_EN ? 'All categories' : 'Semua kategori') : wstGroupLabel(wstCmpGroup);
        const yrRows = wstYearRecords();
        const series = isAll
            ? WST_GROUP_KEYS.map((g) => ({ label: wstGroupLabel(g), rows: yrRows, key: `g_${g}`, color: WST_COLORS[g] }))
            : [{ label, rows: yrRows, key, color: WST_COLORS[wstCmpGroup] }];
        document.getElementById('wastage-cmp-monthly-note').textContent = `${label} · KG · A = ${nameA}, B = ${nameB} · ${IS_EN ? 'click a month to make it the first month' : 'klik bulan untuk menjadikannya bulan pertama'}`;
        const monthlyCanvas = document.getElementById('wastage-cmp-monthly');
        setChartEmpty(monthlyCanvas, yrRows.length === 0, IS_EN ? 'No monthly wastage data yet.' : 'Belum ada data bulanan wastage.');
        if (yrRows.length) {
            withPomecState(wstCmpA, 'month', () => pomecDrawChart(monthlyCanvas, series, {
                name: `${pomecPeriod('month')}: ${label}`,
                format: (v, short) => (short ? pomecQty(v) : wstKg(v)),
                axis: 'KG',
                legend: isAll,
                free: false,
                highlight: new Map([[wstCmpA, 'A'], [wstCmpB, 'B']]),
                onPick: (bucket) => {
                    if (!bucket || bucket.key === wstCmpA) return;
                    if (bucket.key === wstCmpB) wstCmpB = wstCmpA;
                    wstCmpA = bucket.key;
                    renderWastage();
                },
            }));
        }

        const sums = (month) => Object.fromEntries(wstOfMonth(month).map((r) => [Number(r.reading_date.slice(8)), r[key]]));
        const daysIn = (month) => {
            const [y, m] = (month || '2000-01').split('-').map(Number);
            return new Date(y, m, 0).getDate();
        };
        const sumA = sums(wstCmpA);
        const sumB = sums(wstCmpB);
        const labels = Array.from({ length: Math.max(daysIn(wstCmpA), daysIn(wstCmpB)) }, (_, i) => i + 1);
        const data = (s) => labels.map((d) => (d in s ? Number(Number(s[d]).toFixed(2)) : null));
        document.getElementById('wastage-cmp-daily-note').textContent = `${label} · KG · ${IS_EN ? 'bars' : 'batang'}: ${nameA}, ${IS_EN ? 'line' : 'garis'}: ${nameB}`;
        const muted = isDarkTheme() ? '#CBD5E1' : '#64748B';
        const canvas = document.getElementById('wastage-cmp-daily');
        const hasWstDaily = Object.keys(sumA).length > 0 || Object.keys(sumB).length > 0;
        setChartEmpty(canvas, !hasWstDaily, IS_EN ? 'No daily wastage data to compare yet.' : 'Belum ada data harian wastage untuk dibandingkan.');
        if (!hasWstDaily) return;
        destroyChart(canvas);
        makeChart(canvas, {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    { label: nameA, data: data(sumA), backgroundColor: isAll ? '#1E6B7B' : WST_COLORS[wstCmpGroup], maxBarThickness: 22, borderWidth: 0 },
                    { type: 'line', label: nameB, data: data(sumB), borderColor: muted, backgroundColor: muted, borderWidth: 2, pointRadius: 2, pointHoverRadius: 4, tension: 0.3, spanGaps: true, order: -1 },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                layout: { padding: { top: 6, right: 10 } },
                plugins: {
                    legend: { position: 'top', align: 'end', labels: { boxWidth: 8, boxHeight: 8, usePointStyle: true, font: { size: 11, weight: '600' }, sort: (x, y) => x.datasetIndex - y.datasetIndex } },
                    tooltip: {
                        callbacks: {
                            title: (items) => (items.length ? `${IS_EN ? 'Day' : 'Tanggal'} ${items[0].label}` : ''),
                            label: (item) => `${item.dataset.label}: ${item.raw === null ? '-' : wstKg(item.raw)}`,
                        },
                    },
                },
                scales: {
                    x: { grid: { display: false }, border: { display: false }, ticks: { font: { size: 11 }, maxRotation: 0, autoSkipPadding: 8 } },
                    y: { beginAtZero: true, grid: { color: chartGridColor() }, border: { display: false }, title: { display: true, text: 'KG', font: { size: 11, weight: '600' } }, ticks: { font: { size: 11 } } },
                },
            },
        });
    }

    // Setelah simpan (impor / input manual / perbaikan): data halaman diperbarui tanpa memuat ulang.
    window.applyWastageCommit = function (data) {
        window.showToast(data.message, 'success');
        if (data.replaced_wastage_id) {
            WASTAGE_RECORDS = WASTAGE_RECORDS.filter((r) => r.wastage_report_id !== data.replaced_wastage_id);
            WASTAGE_REPORTS = WASTAGE_REPORTS.filter((w) => w.id !== data.replaced_wastage_id);
        }
        if (data.wastage) {
            WASTAGE_REPORTS = [{ ...data.wastage, department_report_id: data.report?.id ?? data.wastage.department_report_id }, ...WASTAGE_REPORTS.filter((w) => w.id !== data.wastage.id)];
            WASTAGE_RECORDS = [
                ...WASTAGE_RECORDS.filter((r) => r.wastage_report_id !== data.wastage.id),
                ...(data.records || []).map((r) => wstNormalize({ ...r, wastage_report_id: data.wastage.id })),
            ].sort((x, y) => x.reading_date.localeCompare(y.reading_date));
            if (typeof data.period_month === 'string' && /^\d{4}-\d{2}$/.test(data.period_month)) {
                wstYear = data.period_month.slice(0, 4);
                wstMonth = data.period_month;
                wstMonthInitialized = true;
            }
        }
        if (data.report) upsertReportInState(data.report);
        renderWastage();
        renderDashCalendar();
    };

    // Status laporan F&B berubah di detail laporan: cerminkan ke daftar Wastage.
    function syncWastageStatus(report) {
        const summary = WASTAGE_REPORTS.find((w) => w.id === report.wastage_report_id);
        if (!summary) return;
        Object.assign(summary, { status: report.status, review_note: report.review_note, department_report_id: report.id });
        renderWastage();
    }

    // Aksi di detail laporan F&B yang berasal dari Wastage.
    window.wastageReportAction = async function (reportId, action) {
        const rpt = REPORTS_DATA.find((r) => r.id === reportId);
        if (!rpt) return;
        if (['view', 'reupload', 'fix'].includes(action)) {
            window.closeModal('modal-report-detail');
            window.switchWorkspaceTab('wastage');
            const rec = WASTAGE_RECORDS.find((r) => r.wastage_report_id === rpt.wastage_report_id);
            if (rec?.reading_date) {
                wstYear = rec.reading_date.slice(0, 4);
                wstMonth = pomecMonthOf(rec);
                wstMonthInitialized = true;
            }
            if (['compare', 'control'].includes(wstTab)) wstTab = 'all';
            renderWastage();
            window.scrollTo({ top: 0 });
            if (action === 'reupload') window.openWastageUpload?.(rpt);
            if (action === 'fix') window.openWastageManualFix?.(rpt);
            return;
        }
        if (action === 'delete' && !window.confirm(IS_EN ? `Delete draft ${rpt.report_code}? Its data is removed.` : `Hapus draft ${rpt.report_code}? Datanya ikut terhapus.`)) return;
        try {
            const res = await fetch(`/reports/${reportId}${action === 'submit' ? '/submit' : ''}`, {
                method: action === 'submit' ? 'POST' : 'DELETE',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
            });
            const data = await res.json();
            if (!res.ok) return window.showToast(extractErrorMessage(data, T.saveFailed), 'error');
            window.showToast(data.message, 'success');
            if (action === 'submit') {
                upsertReportInState(data.report);
                window.openReportDetail(reportId);
            } else {
                removeWastageBatch(data.wastage_report_id, reportId);
                window.closeModal('modal-report-detail');
            }
        } catch {
            window.showToast(T.networkError, 'error');
        }
    };

    function removeWastageBatch(wastageId, reportId = null) {
        WASTAGE_RECORDS = WASTAGE_RECORDS.filter((r) => r.wastage_report_id !== wastageId);
        WASTAGE_REPORTS = WASTAGE_REPORTS.filter((w) => w.id !== wastageId);
        if (reportId) REPORTS_DATA = REPORTS_DATA.filter((r) => r.id !== reportId);
        renderReportsTable();
        refreshKpis();
        renderWastage();
        renderDashCalendar();
    }

    function bindWastageEvents() {
        if (!wastageRoot) return;
        document.querySelectorAll('[data-wastage-open]').forEach((btn) => btn.addEventListener('click', () => {
            wstTab = btn.dataset.wastageOpen;
            renderWastage();
        }));
        document.getElementById('wastage-year-filter')?.addEventListener('change', (e) => {
            const nextYear = e.target.value;
            if (!nextYear || nextYear === wstYear) return;
            wstYear = nextYear;
            if (wstMonth) {
                wstMonth = `${wstYear}-${wstMonth.slice(5, 7)}`;
            }
            wstCmpA = '';
            wstCmpB = '';
            renderWastage();
        });
        document.getElementById('wastage-month-filter')?.addEventListener('change', (e) => {
            wstMonth = e.target.value;
            if (!wstMonth) {
                wstView = 'month';
            } else if (wstView === 'month') {
                wstView = 'day';
            }
            renderWastage();
        });
        document.querySelectorAll('[data-wastage-view]').forEach((btn) => btn.addEventListener('click', () => {
            wstView = btn.dataset.wastageView || 'day';
            if (wstView !== 'month' && !wstMonth) {
                wstMonth = wstMonths(wstYear)[0] || `${wstYear}-01`;
            }
            renderWastage();
        }));
        document.querySelectorAll('[data-wastage-metric]').forEach((btn) => btn.addEventListener('click', () => {
            wstMetric = btn.dataset.wastageMetric;
            renderWastage();
        }));
        // Pengaturan grafik dibagi dengan POMEC: satu pilihan untuk kedua halaman.
        document.querySelectorAll('[data-wst-chart]').forEach((btn) => btn.addEventListener('click', () => {
            pomecChartType = btn.dataset.wstChart;
            localStorage.setItem('pomec_chart_type', pomecChartType);
            renderPomec();
            renderWastage();
            renderLostBreakage();
        }));
        document.querySelectorAll('[data-wst-stack]').forEach((btn) => btn.addEventListener('click', () => {
            pomecStacked = btn.dataset.wstStack === 'stack';
            localStorage.setItem('pomec_chart_stack', btn.dataset.wstStack);
            renderPomec();
            renderWastage();
            renderLostBreakage();
        }));
        ['a', 'b'].forEach((side) => document.getElementById(`wastage-cmp-${side}`)?.addEventListener('change', (e) => {
            const val = e.target.value;
            if (side === 'a') {
                if (val === wstCmpB) wstCmpB = wstCmpA;
                wstCmpA = val;
            } else {
                if (val === wstCmpA) wstCmpA = wstCmpB;
                wstCmpB = val;
            }
            renderWastage();
        }));
        document.querySelectorAll('[data-wst-cmp-group]').forEach((btn) => btn.addEventListener('click', () => {
            wstCmpGroup = btn.dataset.wstCmpGroup;
            renderWastage();
        }));
        ['wastage-export-excel', 'wastage-export-excel-year'].forEach((id) => document.getElementById(id)?.addEventListener('click', (e) => {
            e.currentTarget.closest('details').open = false;
        }));
        document.querySelectorAll('[data-wastage-status]').forEach((btn) => btn.addEventListener('click', () => {
            wstStatus = btn.dataset.wastageStatus;
            renderWastageReports();
        }));
        // Antrean di status pembaruan dan kartu "Perlu Tindakan" membuka daftar laporan dengan status itu.
        wastageRoot.addEventListener('click', (e) => {
            const queue = e.target.closest('[data-wastage-queue]');
            if (queue) {
                wstStatus = queue.dataset.wastageQueue;
                wstTab = 'control';
                renderWastage();
                document.getElementById('wastage-reports-title')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                return;
            }
            const open = e.target.closest('[data-wastage-open-report]');
            if (open) window.openReportDetail(Number(open.dataset.wastageOpenReport));
            const del = e.target.closest('[data-wastage-delete]');
            if (del) deleteWastageBatch(Number(del.dataset.wastageDelete), del);
        });

        // Tambah Data manual (dialog seperti POMEC), juga dipakai untuk Perbaiki Data laporan yang dikembalikan.
        const dialog = document.getElementById('wastage-manual-panel');
        if (!dialog) return;
        const form = document.getElementById('wastage-manual-form');
        const errorBox = document.getElementById('wastage-manual-error');
        const fixNote = document.getElementById('wastage-manual-fix-note');
        const showError = (text) => {
            errorBox.textContent = text || '';
            errorBox.classList.toggle('hidden', !text);
        };
        const syncTotal = () => {
            const total = [...form.querySelectorAll('[data-wastage-kg]')].reduce((s, input) => s + Number(input.value || 0), 0);
            const covers = Number(form.elements.covers.value || 0);
            document.getElementById('wastage-manual-total').textContent = wstKg(total);
            document.getElementById('wastage-manual-ratio').textContent = wstGram(total, covers);
        };
        const setFix = (rpt) => {
            form.elements.replace_report_id.value = rpt ? rpt.id : '';
            fixNote.classList.toggle('hidden', !rpt);
            fixNote.innerHTML = rpt ? `<strong>${IS_EN ? 'Fixing' : 'Memperbaiki'} ${escapeHtml(rpt.report_code)}.</strong> ${rpt.review_note ? `${IS_EN ? 'Note' : 'Catatan'}: ${escapeHtml(rpt.review_note)}` : ''}` : '';
            form.querySelector('button[value="draft"]').classList.toggle('hidden', !!rpt);
        };
        form.addEventListener('input', syncTotal);
        dialog.querySelectorAll('[data-wastage-manual-close]').forEach((b) => b.addEventListener('click', () => dialog.close()));
        document.getElementById('wastage-manual-toggle')?.addEventListener('click', () => {
            form.reset();
            setFix(null);
            showError('');
            syncTotal();
            dialog.showModal();
        });
        window.openWastageManualFix = function (rpt) {
            const rec = WASTAGE_RECORDS.find((r) => r.wastage_report_id === rpt.wastage_report_id);
            if (!rec) return window.showToast(IS_EN ? 'Data for this report was not found.' : 'Data laporan ini tidak ditemukan.', 'error');
            form.reset();
            form.elements.record_date.value = rec.reading_date;
            form.elements.covers.value = rec.covers;
            form.elements.record_code.value = rec.record_code || '';
            form.elements.notes.value = rec.notes || '';
            Object.keys(WST_FIELDS).forEach((k) => { form.elements[k].value = rec[k] || ''; });
            setFix(rpt);
            showError('');
            syncTotal();
            dialog.showModal();
        };
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const buttons = form.querySelectorAll('button[type="submit"]');
            const body = new FormData(form);
            body.set('intent', e.submitter?.value || 'submit');
            buttons.forEach((b) => { b.disabled = true; });
            showError('');
            try {
                const res = await fetch('/wastage/daily', { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' }, body });
                const data = await res.json();
                if (!res.ok) return showError(extractErrorMessage(data, T.saveFailed));
                dialog.close();
                window.applyWastageCommit(data);
            } catch {
                showError(T.networkError);
            } finally {
                buttons.forEach((b) => { b.disabled = false; });
            }
        });
    }

    async function deleteWastageBatch(id, btn) {
        const summary = wstSummaryOf(id);
        if (!summary || !window.confirm(IS_EN ? `Delete ${summary.report_code} and its ${summary.days_count} days of data?` : `Hapus ${summary.report_code} beserta ${summary.days_count} hari datanya?`)) return;
        btn.disabled = true;
        try {
            const res = await fetch(`/wastage/${id}`, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' } });
            const data = await res.json();
            if (!res.ok) {
                btn.disabled = false;
                return window.showToast(extractErrorMessage(data, T.saveFailed), 'error');
            }
            window.showToast(data.message, 'success');
            removeWastageBatch(id, wstReportOf(summary)?.id ?? null);
        } catch {
            btn.disabled = false;
            window.showToast(T.networkError, 'error');
        }
    }
    // [WASTAGE-REPORT] END

    // -------------------------------------------------------------------------
    // [RECEIVING-ANALYSIS] Receiving Analysis — Finance only
    // Header–lines: satu dokumen berisi banyak item, jadi KPI, grafik, dan tabel
    // dihitung dari baris item/alokasi yang sudah diratakan (flat).
    // -------------------------------------------------------------------------
    const receivingRoot = document.getElementById('receiving-root');
    const RECEIVING_BATCHES = boot.receivingBatches || [];
    const RECEIVING_DOCS = (boot.receivingDocuments || []).map((doc) => ({
        ...doc,
        doc_date: formatWitaIsoDate(doc.doc_date),
        items: doc.items || [],
        allocations: doc.allocations || [],
    }));

    const RCV_STATUS = {
        draft: [IS_EN ? 'Draft' : 'Draft', 'bg-slate-100 text-slate-600 border-slate-200'],
        submitted: [IS_EN ? 'Waiting HOD Finance' : 'Menunggu HOD Finance', 'bg-amber-50 text-amber-700 border-amber-200'],
        in_review: [IS_EN ? 'HOD Finance reviewing' : 'Diperiksa HOD Finance', 'bg-amber-50 text-amber-700 border-amber-200'],
        reviewed: [IS_EN ? 'Waiting GM approval' : 'Menunggu persetujuan GM', 'bg-cyan-50 text-cyan-700 border-cyan-200'],
        returned: [IS_EN ? 'Returned' : 'Dikembalikan', 'bg-rose-50 text-rose-700 border-rose-200'],
        approved: [IS_EN ? 'Approved' : 'Disetujui', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
    };
    const RCV_COLORS = ['#1E6B7B'];
    const RCV_TYPE_LABEL = { direct_used: 'Direct Used', inventory: 'Inventory' };
    const RCV_TYPE_TONE = {
        direct_used: 'bg-amber-50 text-amber-700 border-amber-200',
        inventory: 'bg-cyan-50 text-cyan-700 border-cyan-200',
    };
    const RCV_SOURCE = {
        sample: [IS_EN ? 'Sample' : 'Contoh', 'bg-violet-50 text-violet-700 border-violet-200'],
        demo: ['Demo', 'bg-slate-100 text-slate-600 border-slate-200'],
        import: [IS_EN ? 'Import' : 'Impor', 'bg-cyan-50 text-cyan-700 border-cyan-200'],
        manual: ['Manual', 'bg-amber-50 text-amber-700 border-amber-200'],
    };

    // Tanpa tab Ringkasan (GM/IT Admin), Receiving dibuka di tab Dokumen.
    // Impor memuat ulang halaman; kembali ke tab Kontrol tempat impor dilakukan.
    let rcvTab = sessionStorage.getItem('rcv_reopen_control') ? 'control' : 'overview';
    sessionStorage.removeItem('rcv_reopen_control');
    let rcvTrend = 'month';
    let rcvMonth = '';
    let rcvStore = '';
    let rcvCost = '';
    let rcvSupplier = '';
    let rcvSearch = '';
    let rcvDocId = null;
    let rcvLastFilterSig = '';
    let rcvStatus = 'all';
    let rcvReportsTable = null;
    const rcvTables = {};
    // Grafik peringkat satu warna (bar teratas lebih gelap), bukan pelangi.
    const rcvRankColors = (n) => Array.from({ length: n }, (_, i) => (isDarkTheme()
        ? (i === 0 ? '#7DD3FC' : '#38BDF8')
        : (i === 0 ? '#0F2942' : '#1E6B7B')));
    const rcvBatchOfMonth = () => RECEIVING_BATCHES.find((batch) => batch.period_month === rcvMonth) || null;

    const rcvMonthOf = (doc) => doc.doc_date.slice(0, 7);
    const rcvMonths = () => [...new Set(RECEIVING_DOCS.map(rcvMonthOf))].sort().reverse();
    const rcvMonthShort = (month) => new Intl.DateTimeFormat(IS_EN ? 'en-GB' : 'id-ID', {
        timeZone: 'Asia/Makassar', month: 'short', year: '2-digit',
    }).format(new Date(`${month}-15T12:00:00+08:00`));
    const rcvBatchOf = (doc) => RECEIVING_BATCHES.find((batch) => batch.id === doc.receiving_batch_id) || null;
    const rcvStoreOf = (doc) => doc.store_code || 'SC';
    const rcvSum = (rows, key) => rows.reduce((sum, row) => sum + Number(row[key] || 0), 0);
    const rcvPct = (part, total) => (total ? Math.round((part / total) * 1000) / 10 : 0);
    const rcvStatusBadge = (status) => {
        const [label, tone] = RCV_STATUS[status] || [status || '-', 'bg-slate-100 text-slate-600 border-slate-200'];
        return `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full border text-2xs font-semibold whitespace-nowrap ${tone}">${escapeHtml(label)}</span>`;
    };
    const rcvTypeBadge = (type) => `<span class="inline-flex items-center px-2 py-0.5 rounded-full border text-2xs font-semibold whitespace-nowrap ${RCV_TYPE_TONE[type] || 'bg-slate-100 text-slate-600 border-slate-200'}">${escapeHtml(RCV_TYPE_LABEL[type] || type)}</span>`;
    const rcvSourceBadge = (source) => {
        const [label, tone] = RCV_SOURCE[source] || [source || '-', 'bg-slate-100 text-slate-600 border-slate-200'];
        return `<span class="inline-flex items-center px-2 py-0.5 rounded-full border text-2xs font-semibold whitespace-nowrap ${tone}">${escapeHtml(label)}</span>`;
    };

    // Filter yang sama dipakai KPI, grafik, dan tabel. Tren bulanan mengabaikan filter periode
    // supaya semua bulan tetap terlihat, tetapi filter lain (store, cost center, supplier, cari) tetap berlaku.
    function rcvMatches(doc, ignoreMonth = false) {
        if (!ignoreMonth && rcvMonth && rcvMonthOf(doc) !== rcvMonth) return false;
        if (rcvStore && rcvStoreOf(doc) !== rcvStore) return false;
        if (rcvCost && (doc.cost_center || '') !== rcvCost) return false;
        if (rcvSupplier && doc.supplier_name !== rcvSupplier) return false;
        const q = rcvSearch.trim().toLowerCase();
        if (q) {
            const hay = [doc.doc_number, doc.doc_serial, doc.supplier_name, doc.store_code, doc.cost_center,
                ...doc.items.map((item) => `${item.item_name} ${item.part_number || ''}`)].join(' ').toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    }
    const rcvDocs = (ignoreMonth = false) => RECEIVING_DOCS.filter((doc) => rcvMatches(doc, ignoreMonth));
    const rcvItemRows = (docs) => docs.flatMap((doc) => doc.items.map((item) => ({ ...item, doc })));
    const rcvAllocationRows = (docs) => docs.flatMap((doc) => doc.allocations.map((allocation) => ({ ...allocation, doc })));

    // Kelompokkan baris jadi { key, total, count, row } lalu urutkan dari nilai terbesar.
    function rcvGroup(rows, keyOf, valueOf) {
        const map = new Map();
        rows.forEach((row) => {
            const key = keyOf(row);
            if (!key) return;
            const current = map.get(key) || { key, total: 0, count: 0, row };
            current.total += Number(valueOf(row) || 0);
            current.count += 1;
            map.set(key, current);
        });
        return [...map.values()].sort((a, b) => b.total - a.total);
    }

    function rcvChartEmpty(canvasId, isEmpty, message) {
        const canvas = document.getElementById(canvasId);
        const box = canvas?.parentElement;
        if (!box) return;
        let note = box.querySelector('[data-rcv-empty]');
        if (!isEmpty) {
            note?.remove();
            return;
        }
        if (!note) {
            note = document.createElement('p');
            note.dataset.rcvEmpty = '';
            note.className = 'absolute inset-0 flex items-center justify-center px-4 text-center text-xs text-slate-400';
            box.appendChild(note);
        }
        note.textContent = message;
    }

    // Satu pola grafik batang untuk semua kartu Receiving: tegak untuk tren, mendatar untuk peringkat.
    function rcvBarChart(canvasId, { labels, values, colors, horizontal = false, fullLabels = null, hint = null }) {
        const canvas = document.getElementById(canvasId);
        if (!canvas) return;
        destroyChart(canvas);
        rcvChartEmpty(canvasId, labels.length === 0, IS_EN ? 'No data for these filters.' : 'Belum ada data untuk filter ini.');
        if (!labels.length) return;
        const titles = fullLabels || labels;
        // Pengaturan grafik global ikut dipakai: tren tegak bisa jadi Garis/Area,
        // sedangkan peringkat mendatar tetap batang supaya label panjang tetap terbaca.
        const lineMode = !horizontal && ['line', 'area'].includes(pomecChartType);
        const base = colors[0] || RCV_COLORS[0];
        const dataset = lineMode
            ? {
                type: 'line',
                data: values,
                borderColor: base,
                backgroundColor: pomecChartType === 'area' ? pomecAlpha(base, 0.35) : base,
                fill: pomecChartType === 'area' ? 'origin' : false,
                borderWidth: 2,
                cubicInterpolationMode: 'monotone',
                pointRadius: 2,
                pointHoverRadius: 4,
                spanGaps: true,
            }
            : { data: values, backgroundColor: colors, maxBarThickness: horizontal ? 26 : 46, borderWidth: 0, borderRadius: 4 };
        makeChart(canvas, {
            type: 'bar',
            data: {
                labels,
                datasets: [dataset],
            },
            options: {
                indexAxis: horizontal ? 'y' : 'x',
                responsive: true,
                maintainAspectRatio: false,
                layout: { padding: { top: 6, right: 12 } },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            title: (items) => (items.length ? titles[items[0].dataIndex] : ''),
                            label: (item) => {
                                const note = hint ? hint(item.dataIndex) : '';
                                return `${pomecRupiah(item.raw)}${note ? ` · ${note}` : ''}`;
                            },
                        },
                    },
                },
                scales: horizontal
                    ? {
                        x: { beginAtZero: true, grid: { color: chartGridColor() }, border: { display: false }, ticks: { font: { size: 11 }, maxRotation: 0, autoSkipPadding: 12, callback: (value) => pomecShortRp(value) } },
                        y: {
                            grid: { display: false },
                            border: { display: false },
                            ticks: {
                                autoSkip: false,
                                font: { size: 11, weight: '600' },
                                callback: (value, index) => {
                                    const label = String(labels[index] ?? value);
                                    return label.length > 24 ? `${label.slice(0, 23)}…` : label;
                                },
                            },
                        },
                    }
                    : {
                        x: { grid: { display: false }, border: { display: false }, ticks: { font: { size: 11 }, maxRotation: 0, autoSkipPadding: 8 } },
                        y: { beginAtZero: true, grace: '12%', grid: { color: chartGridColor() }, border: { display: false }, ticks: { font: { size: 11 }, callback: (value) => pomecShortRp(value) } },
                    },
            },
        });
    }

    function renderReceivingFilters() {
        const months = rcvMonths();
        const monthSelect = document.getElementById('receiving-month-filter');
        if (monthSelect) {
            renderMonthPicker(monthSelect, months, rcvMonth);
        }

        const stores = [...new Set(RECEIVING_DOCS.map(rcvStoreOf))].sort();
        if (rcvStore && !stores.includes(rcvStore)) rcvStore = '';
        const storeSelect = document.getElementById('receiving-store-filter');
        if (storeSelect) {
            storeSelect.innerHTML = `<option value="">${IS_EN ? 'All' : 'Semua'}</option>`
                + stores.map((store) => `<option value="${escapeHtml(store)}">${escapeHtml(store)}</option>`).join('');
            storeSelect.value = rcvStore;
        }

        const costs = [...new Set(RECEIVING_DOCS.map((doc) => doc.cost_center).filter(Boolean))].sort();
        if (rcvCost && !costs.includes(rcvCost)) rcvCost = '';
        const costSelect = document.getElementById('receiving-cost-filter');
        if (costSelect) {
            costSelect.innerHTML = `<option value="">${IS_EN ? 'All' : 'Semua'}</option>`
                + costs.map((cost) => `<option value="${escapeHtml(cost)}">${escapeHtml(cost)}</option>`).join('');
            costSelect.value = rcvCost;
        }

        // Supplier mengikuti periode/store/cost center yang sedang dipilih supaya daftarnya tidak membingungkan.
        const suppliers = [...new Set(RECEIVING_DOCS
            .filter((doc) => (!rcvMonth || rcvMonthOf(doc) === rcvMonth)
                && (!rcvStore || rcvStoreOf(doc) === rcvStore)
                && (!rcvCost || doc.cost_center === rcvCost))
            .map((doc) => doc.supplier_name))].sort((a, b) => a.localeCompare(b));
        if (rcvSupplier && !suppliers.includes(rcvSupplier)) rcvSupplier = '';
        const supplierSelect = document.getElementById('receiving-supplier-filter');
        if (supplierSelect) {
            supplierSelect.innerHTML = `<option value="">${IS_EN ? 'All' : 'Semua'}</option>`
                + suppliers.map((name) => `<option value="${escapeHtml(name)}">${escapeHtml(name)}</option>`).join('');
            supplierSelect.value = rcvSupplier;
        }
    }

    // Status pembaruan seperti Wastage: dokumen terakhir dan antrean laporan (klik = saring daftar laporan).
    function renderReceivingFreshness() {
        const box = document.getElementById('receiving-freshness');
        if (!box) return;
        const last = RECEIVING_DOCS.reduce((max, doc) => (doc.doc_date > max ? doc.doc_date : max), '');
        const queue = [
            ['submitted', IS_EN ? 'awaiting HOD' : 'menunggu HOD', 'bg-amber-50 text-amber-800 border-amber-200', ['submitted', 'in_review']],
            ['reviewed', IS_EN ? 'awaiting GM' : 'menunggu GM', 'bg-cyan-50 text-teal border-cyan-200', ['reviewed']],
            ['returned', IS_EN ? 'returned' : 'dikembalikan', 'bg-rose-50 text-crimson-dark border-rose-200', ['returned']],
            ['draft', IS_EN ? 'in draft' : 'masih draft', 'bg-slate-50 text-slate-600 border-slate-200', ['draft']],
        ].map(([filter, label, tone, statuses]) => {
            const n = RECEIVING_BATCHES.filter((b) => statuses.includes(b.status)).length;
            return n ? `<button type="button" data-rcv-queue="${filter}" class="px-2.5 py-1 rounded-full border font-semibold transition hover:opacity-80 cursor-pointer ${tone}">${n} ${IS_EN ? `${(n) === 1 ? 'report' : 'reports'}` : 'laporan'} ${label}</button>` : '';
        }).join('');
        box.innerHTML = `<span>${IS_EN ? 'Latest document' : 'Dokumen terakhir'}: <strong class="font-mono-num text-navy">${last ? escapeHtml(formatWitaDateLabel(last, IS_EN)) : (IS_EN ? 'No data yet' : 'Belum ada data')}</strong></span>`
            + `<span class="flex flex-wrap gap-1.5 ml-auto">${queue}</span>`;
    }

    // Daftar laporan Receiving, kolom dan status sama dengan Wastage; periksa/setujui lewat detail laporan bersama.
    const rcvReportOf = (batch) => REPORTS_DATA.find((r) => r.id === batch.department_report_id) || null;
    function renderReceivingReports() {
        rcvReportsTable ??= createDataTable({
            tableId: 'receiving-reports-table',
            pagerId: 'receiving-reports-pagination',
            pageSize: 6,
            pageSizeOptions: [6, 12, 24],
            sorting: [{ id: 'period', desc: true }],
            empty: () => (IS_EN ? 'No reports with this status.' : 'Belum ada laporan dengan status ini.'),
            columns: [
                {
                    id: 'report',
                    header: () => (IS_EN ? 'Report' : 'Laporan'),
                    accessor: (b) => b.batch_code,
                    cell: (b) => `<div class="font-semibold text-navy font-mono-num">${escapeHtml(rcvReportOf(b)?.report_code || b.batch_code)}</div>
                        <div class="text-2xs text-slate-500">${escapeHtml(b.batch_code)} · ${escapeHtml((RCV_SOURCE[b.source_type] || [b.source_type])[0] || '-')}</div>`,
                },
                {
                    id: 'period',
                    header: () => (IS_EN ? 'Period' : 'Periode'),
                    accessor: (b) => b.period_month,
                    tdClass: 'font-mono-num text-slate-600 whitespace-nowrap',
                    cell: (b) => `${escapeHtml(pomecMonthName(b.period_month))}<div class="text-2xs text-slate-400">${b.document_count} ${IS_EN ? 'documents' : 'dokumen'} · ${b.supplier_count} supplier</div>`,
                },
                {
                    id: 'total',
                    header: () => 'Total',
                    accessor: (b) => Number(b.total_amount || 0),
                    align: 'right',
                    tdClass: 'font-mono-num whitespace-nowrap',
                    cell: (b) => `<span class="font-semibold text-navy">${pomecRupiah(b.total_amount)}</span><div class="text-2xs text-slate-500">${b.item_count} item</div>`,
                },
                {
                    id: 'submitted',
                    header: () => (IS_EN ? 'Submitted by (WITA)' : 'Dikirim oleh (WITA)'),
                    accessor: (b) => b.submitted_at || '',
                    cell: (b) => `<div class="text-navy">${escapeHtml(rcvReportOf(b)?.creator?.name || '-')}</div><div class="text-2xs font-mono-num text-slate-400">${b.submitted_at ? escapeHtml(formatWita(b.submitted_at, true)) : (IS_EN ? 'Not submitted yet' : 'Belum dikirim')}</div>`,
                },
                {
                    id: 'status',
                    header: 'Status',
                    accessor: (b) => POMEC_STATUS_ORDER[b.status] ?? 9,
                    tdClass: 'whitespace-nowrap',
                    cell: (b) => pomecStatusBadge(b.status) + (b.status === 'returned' && b.review_note ? `<div class="mt-1 text-2xs text-crimson-dark max-w-[220px] truncate" title="${escapeHtml(b.review_note)}">${escapeHtml(b.review_note)}</div>` : ''),
                },
                {
                    id: 'actions',
                    header: () => (IS_EN ? 'Action' : 'Aksi'),
                    align: 'right',
                    tdClass: 'whitespace-nowrap',
                    cell: (b) => {
                        const report = rcvReportOf(b);
                        return report ? `<button type="button" data-rcv-open-report="${Number(report.id)}" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-navy hover:text-white text-navy text-xs font-semibold transition cursor-pointer">${canReviewReport(report) || canApproveReport(report) ? T.review : T.view}</button>` : '';
                    },
                },
            ],
        });
        if (!rcvReportsTable) return;
        document.querySelectorAll('[data-rcv-status]').forEach((btn) => {
            const key = btn.dataset.rcvStatus;
            btn.setAttribute('aria-pressed', key === rcvStatus ? 'true' : 'false');
            const count = key === 'all' ? RECEIVING_BATCHES.length : RECEIVING_BATCHES.filter((b) => b.status === key).length;
            btn.querySelector('[data-count]').textContent = count || '';
        });
        document.getElementById('receiving-batch-count').textContent = RECEIVING_BATCHES.length;
        rcvReportsTable.setData(RECEIVING_BATCHES.filter((b) => rcvStatus === 'all' || b.status === rcvStatus));
    }

    // Status laporan Finance berubah di detail laporan: cerminkan ke batch Receiving.
    function syncReceivingStatus(report) {
        const batch = RECEIVING_BATCHES.find((b) => b.id === report.receiving_batch_id);
        if (!batch) return;
        Object.assign(batch, { status: report.status, review_note: report.review_note, submitted_at: report.submitted_at, department_report_id: report.id });
        renderReceiving();
    }

    // Aksi di detail laporan Finance yang berasal dari Receiving (pola wastageReportAction).
    window.receivingReportAction = async function (reportId, action) {
        const rpt = REPORTS_DATA.find((r) => r.id === reportId);
        if (!rpt) return;
        if (action === 'view') {
            window.closeModal('modal-report-detail');
            window.switchWorkspaceTab('receiving');
            const batch = RECEIVING_BATCHES.find((b) => b.id === rpt.receiving_batch_id);
            if (batch) rcvMonth = batch.period_month;
            rcvTab = 'overview';
            renderReceiving();
            return;
        }
        try {
            const res = await fetch(`/receiving/${rpt.receiving_batch_id}/submit`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
                body: '{}',
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) return window.showToast(extractErrorMessage(data, T.saveFailed), 'error');
            window.showToast(data.message, 'success');
            if (data.report) upsertReportInState(data.report);
            window.openReportDetail(reportId);
        } catch {
            window.showToast(T.networkError, 'error');
        }
    };

    // Kartu ringkasan berwarna, sama dengan Wastage (putih · emerald · amber · cyan).
    function renderReceivingKpis(docs) {
        const box = document.getElementById('receiving-kpis');
        if (!box) return;
        const total = rcvSum(docs, 'subtotal');
        const itemCount = docs.reduce((sum, doc) => sum + doc.items.length, 0);
        const suppliers = rcvGroup(docs, (doc) => doc.supplier_name, (doc) => doc.subtotal);
        const allocations = rcvAllocationRows(docs);
        const direct = rcvSum(allocations.filter((row) => row.allocation_type === 'direct_used'), 'debit');
        const inventory = rcvSum(allocations.filter((row) => row.allocation_type === 'inventory'), 'debit');
        const allocated = direct + inventory;
        const atHod = RECEIVING_BATCHES.filter((batch) => ['submitted', 'in_review'].includes(batch.status)).length;
        const atGm = RECEIVING_BATCHES.filter((batch) => batch.status === 'reviewed').length;
        const returned = RECEIVING_BATCHES.filter((batch) => batch.status === 'returned').length;
        const month = rcvMonth ? pomecMonthName(rcvMonth) : '-';
        const tile = (tone, label, value, sub, attrs = '') => {
            const tones = {
                white: ['border-slate-200/80 bg-white shadow-[0_1px_3px_rgba(15,23,42,0.04)]', 'text-slate-500', 'text-navy', 'text-slate-400'],
                emerald: ['border-emerald-200/70 bg-emerald-50/50', 'text-emerald-800', 'text-emerald-700', 'text-emerald-700/80'],
                amber: ['border-amber-200/70 bg-amber-50/50 hover:border-amber-300 cursor-pointer transition', 'text-amber-800', 'text-amber-700', 'text-amber-700/80'],
                cyan: ['border-cyan-200/70 bg-cyan-50/50', 'text-teal', 'text-teal', 'text-slate-500'],
            }[tone];
            return `<div class="rounded-xl border ${tones[0]} p-3.5 space-y-1" ${attrs}>
                <dt class="text-2xs font-medium ${tones[1]}">${label}</dt>
                <dd class="text-2xl font-heading font-extrabold font-mono-num ${tones[2]}">${value}</dd>
                <dd class="text-2xs font-mono-num ${tones[3]}">${sub}</dd>
            </div>`;
        };
        box.innerHTML = [
            tile('white', `${IS_EN ? 'Total Receiving' : 'Total Penerimaan'} · ${escapeHtml(month)}`, docs.length ? pomecRupiah(total) : '-',
                `${docs.length} ${IS_EN ? 'documents' : 'dokumen'} · ${itemCount} ${IS_EN ? 'items' : 'item'}`),
            tile('emerald', IS_EN ? 'Documents' : 'Dokumen', String(docs.length),
                `${suppliers.length} supplier${suppliers[0] ? ` · ${IS_EN ? 'largest' : 'terbesar'} ${escapeHtml(suppliers[0].key)}` : ''}`),
            // Sama dengan Wastage: GM melihat laporan yang menunggu persetujuannya, peran lain antrean HOD.
            CURRENT_USER.role === 'gm'
                ? tile('amber', `${IS_EN ? 'Needs Your Approval' : 'Perlu Persetujuan Anda'} &rarr;`, String(atGm),
                    `${IS_EN ? 'approved by HOD' : 'sudah disetujui HOD'}${atHod ? ` · ${atHod} ${IS_EN ? 'awaiting HOD' : 'menunggu HOD'}` : ''}`,
                    `role="button" tabindex="0" data-rcv-queue="reviewed" title="${IS_EN ? 'Show reports awaiting your approval' : 'Tampilkan laporan yang menunggu persetujuan Anda'}"`)
                : tile('amber', `${IS_EN ? 'Needs Action' : 'Perlu Tindakan'} &rarr;`, String(atHod),
                    `${IS_EN ? 'awaiting HOD' : 'menunggu HOD'}${returned ? ` · ${returned} ${IS_EN ? 'returned' : 'dikembalikan'}` : ''}`,
                    `role="button" tabindex="0" data-rcv-queue="submitted" title="${IS_EN ? 'Show reports awaiting HOD' : 'Tampilkan laporan yang menunggu HOD'}"`),
            tile('cyan', 'Direct vs Inventory', allocated ? `${pomecQty(rcvPct(direct, allocated))}%` : '-',
                allocated ? `Direct ${pomecShortRp(direct)} · Inventory ${pomecShortRp(inventory)}` : (IS_EN ? 'No allocation yet' : 'Belum ada alokasi')),
        ].join('');
    }

    function renderReceivingCharts(docs) {
        // Pie/Donat tidak bermakna untuk deret waktu: beri tahu bahwa tren tetap tampil sebagai kolom.
        pomecChartNote(document.querySelector('[data-rcv-trend-card]'), ['pie', 'doughnut'].includes(pomecChartType)
            ? (IS_EN
                ? `${pomecTypeName(pomecChartType)} is not used for a time series — the trend is shown as a column chart.`
                : `${pomecTypeName(pomecChartType)} tidak dipakai untuk deret waktu — tren ditampilkan sebagai Kolom.`)
            : '');
        // Tren: bulanan memakai semua bulan dalam jendela; harian memakai bulan terpilih.
        if (rcvTrend === 'month') {
            const monthlyDocs = rcvDocs(true);
            const months = rcvMonths().slice().sort();
            const totals = months.map((month) => rcvSum(monthlyDocs.filter((doc) => rcvMonthOf(doc) === month), 'subtotal'));
            const counts = months.map((month) => monthlyDocs.filter((doc) => rcvMonthOf(doc) === month).length);
            rcvBarChart('receiving-chart-trend', {
                labels: months.map(rcvMonthShort),
                fullLabels: months.map(pomecMonthName),
                values: totals,
                colors: months.map(() => (isDarkTheme() ? '#38BDF8' : '#1E6B7B')),
                hint: (index) => `${counts[index]} ${IS_EN ? 'documents' : 'dokumen'}`,
            });
        } else if (!rcvMonth || docs.length === 0) {
            rcvBarChart('receiving-chart-trend', {
                labels: [],
                values: [],
                colors: [],
            });
        } else {
            const [year, month] = rcvMonth.split('-').map(Number);
            const dayCount = new Date(year, month, 0).getDate();
            const days = Array.from({ length: dayCount }, (_, index) => index + 1);
            const totals = days.map((day) => rcvSum(docs.filter((doc) => Number(doc.doc_date.slice(8, 10)) === day), 'subtotal'));
            const counts = days.map((day) => docs.filter((doc) => Number(doc.doc_date.slice(8, 10)) === day).length);
            rcvBarChart('receiving-chart-trend', {
                labels: days.map(String),
                values: totals,
                colors: days.map(() => (isDarkTheme() ? '#38BDF8' : '#1E6B7B')),
                hint: (index) => `${counts[index]} ${IS_EN ? 'documents' : 'dokumen'}`,
            });
        }

        // Top supplier.
        const suppliers = rcvGroup(docs, (doc) => doc.supplier_name, (doc) => doc.subtotal).slice(0, 6);
        rcvBarChart('receiving-chart-supplier', {
            labels: suppliers.map((row) => row.key),
            values: suppliers.map((row) => row.total),
            colors: rcvRankColors(suppliers.length),
            horizontal: true,
            hint: (index) => `${suppliers[index].count} ${IS_EN ? 'documents' : 'dokumen'}`,
        });

        // Komposisi Direct Used vs Inventory (donut dengan legenda, seperti POMEC/Wastage).
        const allocations = rcvAllocationRows(docs);
        const direct = rcvSum(allocations.filter((row) => row.allocation_type === 'direct_used'), 'debit');
        const inventory = rcvSum(allocations.filter((row) => row.allocation_type === 'inventory'), 'debit');
        const shareShown = pomecDonut('receiving-share', [
            { label: 'Direct Used', value: direct, color: '#D97706' },
            { label: 'Inventory', value: inventory, color: '#0E7490' },
        ], (value, short) => (short ? pomecShortRp(value) : pomecRupiah(value)));
        document.getElementById('receiving-share-note')?.classList.toggle('hidden', shareShown);

        // Top item.
        const items = rcvGroup(rcvItemRows(docs), (row) => row.item_name, (row) => row.amount).slice(0, 8);
        rcvBarChart('receiving-chart-item', {
            labels: items.map((row) => row.key),
            values: items.map((row) => row.total),
            colors: rcvRankColors(items.length),
            horizontal: true,
            hint: (index) => `${items[index].count} ${IS_EN ? 'lines' : 'baris'}`,
        });

        // Alokasi per akun.
        const accounts = rcvGroup(allocations, (row) => row.account_code, (row) => row.debit).slice(0, 8);
        rcvBarChart('receiving-chart-allocation', {
            labels: accounts.map((row) => row.row.account_name || row.key),
            fullLabels: accounts.map((row) => `${row.key} · ${row.row.account_name || ''}`),
            values: accounts.map((row) => row.total),
            colors: rcvRankColors(accounts.length),
            horizontal: true,
        });
    }

    function renderReceivingTables(docs) {
        const items = rcvItemRows(docs);
        const allocations = rcvAllocationRows(docs);
        const total = rcvSum(docs, 'subtotal');
        const allocTotal = rcvSum(allocations, 'debit');
        const suppliers = rcvGroup(docs, (doc) => doc.supplier_name, (doc) => doc.subtotal).map((row) => {
            const own = docs.filter((doc) => doc.supplier_name === row.key);
            return {
                name: row.key,
                documents: own.length,
                items: own.reduce((sum, doc) => sum + doc.items.length, 0),
                total: row.total,
            };
        });
        const accounts = [...allocations.reduce((map, row) => {
            const key = `${row.account_code}|${row.allocation_type}`;
            const current = map.get(key) || {
                account_code: row.account_code,
                account_name: row.account_name,
                allocation_type: row.allocation_type,
                group_name: row.group_name,
                documents: new Set(),
                debit: 0,
            };
            current.documents.add(row.doc.id);
            current.debit += Number(row.debit || 0);
            map.set(key, current);
            return map;
        }, new Map()).values()].sort((a, b) => b.debit - a.debit);

        rcvTables.documents ??= createDataTable({
            tableId: 'receiving-documents-table',
            pagerId: 'receiving-documents-pagination',
            sorting: [{ id: 'doc_date', desc: true }],
            empty: () => (IS_EN ? 'No documents match these filters.' : 'Tidak ada dokumen yang cocok dengan filter ini.'),
            rowClass: () => 'cursor-pointer',
            rowAttrs: (row) => `data-rcv-doc="${row.id}" tabindex="0"`,
            columns: [
                {
                    id: 'doc_date',
                    header: () => (IS_EN ? 'Date' : 'Tanggal'),
                    accessor: (row) => row.doc_date,
                    tdClass: 'font-mono-num text-slate-600 whitespace-nowrap',
                    cell: (row) => escapeHtml(formatWitaDateLabel(row.doc_date, IS_EN)),
                },
                {
                    id: 'doc_number',
                    header: () => (IS_EN ? 'Document' : 'Dokumen'),
                    accessor: (row) => row.doc_number,
                    cell: (row) => `<div class="font-semibold text-navy">${escapeHtml(row.doc_number)}</div><div class="text-2xs text-slate-400 font-mono-num">#${escapeHtml(row.doc_serial)}</div>`,
                },
                {
                    id: 'supplier_name',
                    header: () => 'Supplier',
                    accessor: (row) => row.supplier_name,
                    cell: (row) => escapeHtml(row.supplier_name),
                },
                {
                    id: 'store',
                    header: () => 'Store · CC',
                    accessor: (row) => `${rcvStoreOf(row)} ${row.cost_center || ''}`,
                    cell: (row) => `<span class="font-mono-num text-slate-600">${escapeHtml(rcvStoreOf(row))}</span> <span class="text-slate-400">· ${escapeHtml(row.cost_center || '-')}</span>`,
                },
                {
                    id: 'items',
                    header: () => (IS_EN ? 'Items' : 'Item'),
                    accessor: (row) => row.items.length,
                    align: 'right',
                    cell: (row) => `<span class="font-mono-num">${row.items.length}</span>`,
                },
                {
                    id: 'subtotal',
                    header: () => (IS_EN ? 'Subtotal' : 'Subtotal'),
                    accessor: (row) => row.subtotal,
                    align: 'right',
                    cell: (row) => `<span class="font-semibold font-mono-num text-navy">${pomecRupiah(row.subtotal)}</span>`,
                },
                {
                    id: 'source',
                    header: () => (IS_EN ? 'Source' : 'Sumber'),
                    accessor: (row) => row.source_type || '',
                    cell: (row) => rcvSourceBadge(row.source_type),
                },
            ],
        });

        rcvTables.items ??= createDataTable({
            tableId: 'receiving-items-table',
            pagerId: 'receiving-items-pagination',
            sorting: [{ id: 'amount', desc: true }],
            empty: () => (IS_EN ? 'No items match these filters.' : 'Tidak ada item yang cocok dengan filter ini.'),
            columns: [
                {
                    id: 'item_name',
                    header: () => (IS_EN ? 'Item' : 'Item'),
                    accessor: (row) => row.item_name,
                    cell: (row) => `<div class="font-semibold text-navy">${escapeHtml(row.item_name)}</div><div class="text-2xs text-slate-400 font-mono-num">${escapeHtml(row.part_number || '-')}${row.po_number ? ` · PO ${escapeHtml(row.po_number)}` : ''}</div>`,
                },
                {
                    id: 'doc_number',
                    header: () => (IS_EN ? 'Document' : 'Dokumen'),
                    accessor: (row) => row.doc.doc_number,
                    tdClass: 'font-mono-num text-slate-600 whitespace-nowrap',
                    cell: (row) => escapeHtml(row.doc.doc_number),
                },
                {
                    id: 'supplier',
                    header: () => 'Supplier',
                    accessor: (row) => row.doc.supplier_name,
                    cell: (row) => escapeHtml(row.doc.supplier_name),
                },
                {
                    id: 'quantity',
                    header: () => 'Qty',
                    accessor: (row) => row.quantity,
                    align: 'right',
                    cell: (row) => `<span class="font-mono-num">${pomecQty(row.quantity)}</span> <span class="text-slate-400">${escapeHtml(row.unit_f || '')}</span>`,
                },
                {
                    id: 'price',
                    header: () => (IS_EN ? 'Price' : 'Harga'),
                    accessor: (row) => row.price,
                    align: 'right',
                    tdClass: 'font-mono-num whitespace-nowrap',
                    cell: (row) => pomecRupiah(row.price),
                },
                {
                    id: 'amount',
                    header: () => (IS_EN ? 'Amount' : 'Jumlah'),
                    accessor: (row) => row.amount,
                    align: 'right',
                    tdClass: 'whitespace-nowrap',
                    cell: (row) => `<span class="font-semibold font-mono-num text-navy">${pomecRupiah(row.amount)}</span>`,
                },
                {
                    id: 'cost_group',
                    header: () => (IS_EN ? 'Group' : 'Grup'),
                    accessor: (row) => row.cost_group,
                    cell: (row) => `<span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 font-mono-num text-2xs font-semibold">${escapeHtml(row.cost_group || '-')}</span>`,
                },
            ],
        });

        rcvTables.suppliers ??= createDataTable({
            tableId: 'receiving-suppliers-table',
            pagerId: 'receiving-suppliers-pagination',
            sorting: [{ id: 'total', desc: true }],
            empty: () => (IS_EN ? 'No suppliers match these filters.' : 'Tidak ada supplier yang cocok dengan filter ini.'),
            columns: [
                {
                    id: 'name',
                    header: () => 'Supplier',
                    accessor: (row) => row.name,
                    cell: (row) => `<span class="font-semibold text-navy">${escapeHtml(row.name)}</span>`,
                },
                {
                    id: 'documents',
                    header: () => (IS_EN ? 'Documents' : 'Dokumen'),
                    accessor: (row) => row.documents,
                    align: 'right',
                    cell: (row) => `<span class="font-mono-num">${row.documents}</span>`,
                },
                {
                    id: 'items',
                    header: () => (IS_EN ? 'Items' : 'Item'),
                    accessor: (row) => row.items,
                    align: 'right',
                    cell: (row) => `<span class="font-mono-num">${row.items}</span>`,
                },
                {
                    id: 'total',
                    header: () => (IS_EN ? 'Value' : 'Nilai'),
                    accessor: (row) => row.total,
                    align: 'right',
                    tdClass: 'whitespace-nowrap',
                    cell: (row) => `<span class="font-semibold font-mono-num text-navy">${pomecRupiah(row.total)}</span>`,
                },
                {
                    id: 'share',
                    header: () => (IS_EN ? 'Share' : 'Porsi'),
                    accessor: (row) => row.total,
                    align: 'right',
                    cell: (row) => `<span class="font-mono-num text-slate-600">${pomecQty(rcvPct(row.total, total))}%</span>`,
                },
            ],
        });

        rcvTables.allocations ??= createDataTable({
            tableId: 'receiving-allocations-table',
            pagerId: 'receiving-allocations-pagination',
            sorting: [{ id: 'debit', desc: true }],
            empty: () => (IS_EN ? 'No allocation matches these filters.' : 'Tidak ada alokasi yang cocok dengan filter ini.'),
            columns: [
                {
                    id: 'account_code',
                    header: () => (IS_EN ? 'Account' : 'Akun'),
                    accessor: (row) => row.account_code,
                    cell: (row) => `<div class="font-semibold text-navy font-mono-num">${escapeHtml(row.account_code)}</div><div class="text-2xs text-slate-500">${escapeHtml(row.account_name || '-')}</div>`,
                },
                {
                    id: 'allocation_type',
                    header: () => (IS_EN ? 'Type' : 'Jenis'),
                    accessor: (row) => row.allocation_type,
                    cell: (row) => rcvTypeBadge(row.allocation_type),
                },
                {
                    id: 'group_name',
                    header: () => (IS_EN ? 'Group' : 'Grup'),
                    accessor: (row) => row.group_name,
                    cell: (row) => `<span class="text-slate-600">${escapeHtml(row.group_name || '-')}</span>`,
                },
                {
                    id: 'documents',
                    header: () => (IS_EN ? 'Documents' : 'Dokumen'),
                    accessor: (row) => row.documents.size,
                    align: 'right',
                    cell: (row) => `<span class="font-mono-num">${row.documents.size}</span>`,
                },
                {
                    id: 'debit',
                    header: () => 'Debit',
                    accessor: (row) => row.debit,
                    align: 'right',
                    tdClass: 'whitespace-nowrap',
                    cell: (row) => `<span class="font-semibold font-mono-num text-navy">${pomecRupiah(row.debit)}</span>`,
                },
                {
                    id: 'share',
                    header: () => (IS_EN ? 'Share' : 'Porsi'),
                    accessor: (row) => row.debit,
                    align: 'right',
                    cell: (row) => `<span class="font-mono-num text-slate-600">${pomecQty(rcvPct(row.debit, allocTotal))}%</span>`,
                },
            ],
        });

        // Halaman kembali ke awal hanya saat filter berubah, bukan saat pindah tab.
        const signature = [rcvMonth, rcvStore, rcvCost, rcvSupplier, rcvSearch].join('|');
        const resetPage = signature !== rcvLastFilterSig;
        rcvLastFilterSig = signature;
        rcvTables.documents?.setData(docs, { resetPage });
        rcvTables.items?.setData(items, { resetPage });
        rcvTables.suppliers?.setData(suppliers, { resetPage });
        rcvTables.allocations?.setData(accounts, { resetPage });
    }

    function renderReceivingDetail() {
        const box = document.getElementById('receiving-document-detail');
        if (!box) return;
        const doc = RECEIVING_DOCS.find((item) => item.id === rcvDocId && rcvMatches(item));
        if (!doc) {
            box.classList.add('hidden');
            box.innerHTML = '';
            return;
        }
        const batch = rcvBatchOf(doc);
        const total = rcvSum(doc.items, 'amount');
        box.innerHTML = `
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 space-y-1">
                    <p class="text-2xs font-semibold uppercase tracking-wider text-slate-400">${IS_EN ? 'Document detail' : 'Detail dokumen'} · ${escapeHtml(formatWitaDateLabel(doc.doc_date, IS_EN))}</p>
                    <h3 class="text-base font-heading font-extrabold text-navy">${escapeHtml(doc.doc_number)} <span class="text-xs font-semibold text-slate-400 font-mono-num">#${escapeHtml(doc.doc_serial)}</span></h3>
                    <p class="text-xs text-slate-500">${escapeHtml(doc.supplier_name)} · Store ${escapeHtml(rcvStoreOf(doc))} · CC ${escapeHtml(doc.cost_center || '-')}</p>
                </div>
                <div class="flex items-center gap-2">
                    ${rcvSourceBadge(doc.source_type)}
                    ${batch ? rcvStatusBadge(batch.status) : ''}
                    <button type="button" data-rcv-detail-close aria-label="${IS_EN ? 'Close detail' : 'Tutup detail'}" class="p-1.5 rounded-lg text-slate-400 hover:text-navy hover:bg-slate-100 transition cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[520px] text-left border-collapse text-xs">
                    <thead class="bg-slate-50/90 border-b border-slate-200 text-2xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th scope="col" class="py-2.5 px-4">${IS_EN ? 'Item' : 'Item'}</th>
                            <th scope="col" class="py-2.5 px-4 text-right">Qty</th>
                            <th scope="col" class="py-2.5 px-4 text-right">${IS_EN ? 'Price' : 'Harga'}</th>
                            <th scope="col" class="py-2.5 px-4 text-right">${IS_EN ? 'Amount' : 'Jumlah'}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        ${doc.items.map((item) => `<tr>
                            <td class="py-2.5 px-4"><div class="font-semibold text-navy">${escapeHtml(item.item_name)}</div><div class="text-2xs text-slate-400 font-mono-num">${escapeHtml(item.part_number || '-')}${item.po_number ? ` · PO ${escapeHtml(item.po_number)}` : ''}</div></td>
                            <td class="py-2.5 px-4 text-right font-mono-num whitespace-nowrap">${pomecQty(item.quantity)} <span class="text-slate-400">${escapeHtml(item.unit_f || '')}</span></td>
                            <td class="py-2.5 px-4 text-right font-mono-num whitespace-nowrap">${pomecRupiah(item.price)}</td>
                            <td class="py-2.5 px-4 text-right font-mono-num font-semibold text-navy whitespace-nowrap">${pomecRupiah(item.amount)}</td>
                        </tr>`).join('')}
                    </tbody>
                    <tfoot class="border-t border-slate-200">
                        <tr>
                            <td colspan="3" class="py-2.5 px-4 text-right font-semibold text-slate-500">${IS_EN ? 'Document total' : 'Total dokumen'}</td>
                            <td class="py-2.5 px-4 text-right font-mono-num font-extrabold text-navy">${pomecRupiah(total)}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                ${(doc.allocations || []).map((row) => `<div class="rounded-xl border border-slate-200/80 bg-slate-50/60 px-4 py-3 space-y-1">
                    <div class="flex items-center justify-between gap-2">${rcvTypeBadge(row.allocation_type)}<span class="text-2xs text-slate-400 font-mono-num">${escapeHtml(row.account_code)}</span></div>
                    <div class="text-xs font-semibold text-navy">${escapeHtml(row.account_name || row.group_name || '-')}</div>
                    <div class="text-sm font-mono-num font-bold text-navy">${pomecRupiah(row.debit)}</div>
                </div>`).join('') || `<p class="text-xs text-slate-400">${IS_EN ? 'No allocation recorded.' : 'Belum ada alokasi tercatat.'}</p>`}
            </div>
        `;
        box.classList.remove('hidden');
    }

    // Baris dokumen yang sedang dibuka diberi latar tipis supaya panel detail di bawahnya jelas miliknya.
    function markReceivingSelection() {
        document.querySelectorAll('#receiving-documents-table [data-rcv-doc]').forEach((tr) => {
            tr.classList.toggle('bg-teal/5', rcvDocId !== null && Number(tr.dataset.rcvDoc) === rcvDocId);
        });
    }

    function renderReceiving() {
        if (!receivingRoot) return;
        const inputOnly = receivingRoot.dataset.inputOnly === '1';
        const months = rcvMonths();
        if (!months.includes(rcvMonth)) rcvMonth = months[0] || '';

        renderReceivingFreshness();
        renderReceivingReports();
        if (inputOnly) return;

        showModuleControl(receivingRoot, rcvTab === 'control');
        renderReceivingFilters();
        const docs = rcvDocs();
        renderReceivingKpis(docs);
        renderReceivingExport();
        renderReceivingTables(docs);
        markReceivingSelection();

        document.querySelectorAll('[data-receiving-panel]').forEach((panel) => {
            panel.classList.toggle('hidden', panel.dataset.receivingPanel !== rcvTab);
        });
        document.querySelectorAll('[data-receiving-tab]').forEach((btn) => {
            btn.setAttribute('aria-pressed', btn.dataset.receivingTab === rcvTab ? 'true' : 'false');
        });
        document.querySelectorAll('[data-receiving-trend]').forEach((btn) => {
            btn.setAttribute('aria-pressed', btn.dataset.receivingTrend === rcvTrend ? 'true' : 'false');
        });

        // Grafik hanya digambar saat panelnya terlihat supaya ukurannya benar.
        if (rcvTab === 'overview') renderReceivingCharts(docs);
        renderReceivingDetail();
    }

    // Export memakai laporan departemen milik batch periode terpilih (route reports.export.*).
    function renderReceivingExport() {
        const batch = rcvBatchOfMonth();
        const reportId = batch?.department_report_id;
        const month = rcvMonth ? pomecMonthName(rcvMonth) : '';
        [['receiving-export-excel', 'excel', 'Excel'], ['receiving-export-pdf', 'pdf', 'PDF']].forEach(([id, kind, label]) => {
            const link = document.getElementById(id);
            if (!link) return;
            link.textContent = month ? `${label} · ${month}` : label;
            link.href = reportId ? `/reports/${reportId}/export/${kind}` : '#';
            link.classList.toggle('pointer-events-none', !reportId);
            link.classList.toggle('opacity-50', !reportId);
        });
    }

    // Impor Excel: periksa file (pratinjau) lalu simpan sebagai draft atau langsung ajukan ke HOD.
    let rcvPreviewToken = null;
    function rcvImportClear() {
        rcvPreviewToken = null;
        document.getElementById('rcv-import-banner')?.classList.add('hidden');
        document.getElementById('rcv-preview-area')?.classList.add('hidden');
        document.getElementById('rcv-preview-btn')?.classList.remove('hidden');
        ['rcv-draft-btn', 'rcv-commit-btn'].forEach((id) => document.getElementById(id)?.classList.add('hidden'));
    }
    function rcvImportBanner(tone, text) {
        const box = document.getElementById('rcv-import-banner');
        if (!box) return;
        const tones = {
            error: 'border-rose-200 bg-rose-50 text-rose-700',
            warn: 'border-amber-200 bg-amber-50 text-amber-800',
            ok: 'border-emerald-200 bg-emerald-50 text-emerald-700',
        };
        box.className = `rounded-xl border px-3 py-2 text-xs ${tones[tone]}`;
        box.textContent = text;
    }
    function rcvRenderPreview(preview) {
        const body = document.getElementById('rcv-preview-tbody');
        if (!body) return;
        const statusTone = {
            valid: ['bg-emerald-50 text-emerald-700 border-emerald-200', IS_EN ? 'New' : 'Baru'],
            existing: ['bg-slate-100 text-slate-600 border-slate-200', IS_EN ? 'Already saved' : 'Sudah ada'],
            error: ['bg-rose-50 text-rose-700 border-rose-200', 'Error'],
        };
        const docs = preview.documents || [];
        body.innerHTML = docs.map((doc) => {
            const [tone, label] = statusTone[doc.status] || statusTone.error;
            return `<tr>
                <td class="py-2 px-3"><div class="font-semibold text-navy">${escapeHtml(doc.doc_number || '-')}</div><div class="text-2xs text-slate-400">#${escapeHtml(String(doc.doc_serial || ''))}</div></td>
                <td class="py-2 px-3 whitespace-nowrap">${doc.doc_date ? escapeHtml(formatWitaDateLabel(doc.doc_date, IS_EN)) : '-'}</td>
                <td class="py-2 px-3">${escapeHtml(doc.supplier_name || '-')}</td>
                <td class="py-2 px-3 text-right font-mono-num">${(doc.items || []).length}</td>
                <td class="py-2 px-3 text-right font-mono-num whitespace-nowrap">${pomecRupiah(doc.subtotal || 0)}</td>
                <td class="py-2 px-3"><span class="inline-flex px-2 py-0.5 rounded-full border text-2xs font-semibold whitespace-nowrap ${tone}" title="${escapeHtml((doc.errors || []).join(' · '))}">${label}</span></td>
            </tr>`;
        }).join('');
        document.getElementById('rcv-preview-area')?.classList.toggle('hidden', !docs.length);
    }
    async function rcvImportPreview(e) {
        e.preventDefault();
        const btn = document.getElementById('rcv-preview-btn');
        const idle = btn.textContent;
        btn.disabled = true;
        btn.textContent = btn.dataset.busy;
        try {
            const res = await fetch('/receiving/import/preview', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
                body: new FormData(e.target),
            });
            const data = await res.json().catch(() => ({}));
            if (data.preview) rcvRenderPreview(data.preview);
            if (!res.ok) {
                rcvImportBanner('error', extractErrorMessage(data, T.saveFailed));
                return;
            }
            const pv = data.preview;
            rcvPreviewToken = data.preview_token;
            const parts = [
                `${pomecMonthName(pv.period_month)}: ${pv.valid_count} ${IS_EN ? 'new documents' : 'dokumen baru'} · ${pv.item_count} item · ${pomecRupiah(pv.total_amount)}`,
                pv.existing_count ? `${pv.existing_count} ${IS_EN ? 'already saved (skipped)' : 'sudah tersimpan (dilewati)'}` : '',
                pv.error_count ? `${pv.error_count} error` : '',
                pv.is_duplicate_file ? (IS_EN ? `Same file as batch ${pv.duplicate_batch}` : `File sama dengan batch ${pv.duplicate_batch}`) : '',
                pv.target_batch ? (IS_EN ? `added to ${pv.target_batch.batch_code}` : `ditambahkan ke ${pv.target_batch.batch_code}`) : '',
            ].filter(Boolean);
            rcvImportBanner(pv.error_count || pv.is_duplicate_file ? 'warn' : 'ok', parts.join(' · '));
            btn.classList.add('hidden');
            ['rcv-draft-btn', 'rcv-commit-btn'].forEach((id) => document.getElementById(id)?.classList.remove('hidden'));
        } catch {
            rcvImportBanner('error', T.networkError);
        } finally {
            btn.disabled = false;
            btn.textContent = idle;
        }
    }
    async function rcvImportCommit(intent) {
        if (!rcvPreviewToken) return;
        const buttons = ['rcv-draft-btn', 'rcv-commit-btn'].map((id) => document.getElementById(id));
        buttons.forEach((b) => { if (b) b.disabled = true; });
        try {
            const res = await fetch('/receiving/import/commit', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
                body: JSON.stringify({ preview_token: rcvPreviewToken, intent }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                rcvImportBanner('error', extractErrorMessage(data, T.saveFailed));
                return;
            }
            window.showToast(data.message, 'success');
            // ponytail: data Receiving dikirim saat halaman dimuat, jadi muat ulang adalah cara paling sederhana.
            if (rcvTab === 'control') sessionStorage.setItem('rcv_reopen_control', '1');
            window.setTimeout(() => window.location.reload(), 600);
        } catch {
            rcvImportBanner('error', T.networkError);
        } finally {
            buttons.forEach((b) => { if (b) b.disabled = false; });
        }
    }

    function openReceivingDoc(id) {
        rcvDocId = rcvDocId === id ? null : id;
        markReceivingSelection();
        renderReceivingDetail();
        if (rcvDocId) document.getElementById('receiving-document-detail')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function bindReceivingEvents() {
        if (!receivingRoot) return;
        document.querySelectorAll('[data-receiving-tab]').forEach((btn) => btn.addEventListener('click', () => {
            rcvTab = btn.dataset.receivingTab;
            renderReceiving();
        }));
        document.querySelectorAll('[data-receiving-trend]').forEach((btn) => btn.addEventListener('click', () => {
            rcvTrend = btn.dataset.receivingTrend;
            renderReceiving();
        }));
        document.getElementById('receiving-month-filter')?.addEventListener('change', (e) => {
            rcvMonth = e.target.value;
            renderReceiving();
        });
        document.getElementById('receiving-store-filter')?.addEventListener('change', (e) => {
            rcvStore = e.target.value;
            renderReceiving();
        });
        document.getElementById('receiving-cost-filter')?.addEventListener('change', (e) => {
            rcvCost = e.target.value;
            renderReceiving();
        });
        document.getElementById('receiving-supplier-filter')?.addEventListener('change', (e) => {
            rcvSupplier = e.target.value;
            renderReceiving();
        });

        let searchTimer = null;
        document.getElementById('receiving-search')?.addEventListener('input', (e) => {
            const value = e.target.value;
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(() => {
                rcvSearch = value;
                renderReceiving();
            }, 150);
        });

        // Baris dokumen: klik atau Enter/Space membuka panel detail di bawah tabel.
        const docsTable = document.getElementById('receiving-documents-table');
        docsTable?.addEventListener('click', (e) => {
            const row = e.target.closest('[data-rcv-doc]');
            if (row) openReceivingDoc(Number(row.dataset.rcvDoc));
        });
        docsTable?.addEventListener('keydown', (e) => {
            if (e.key !== 'Enter' && e.key !== ' ') return;
            const row = e.target.closest('[data-rcv-doc]');
            if (!row) return;
            e.preventDefault();
            openReceivingDoc(Number(row.dataset.rcvDoc));
        });

        document.getElementById('receiving-document-detail')?.addEventListener('click', (e) => {
            if (e.target.closest('[data-rcv-detail-close]')) {
                rcvDocId = null;
                markReceivingSelection();
                renderReceivingDetail();
            }
        });

        // Antrean (baris status & kartu) dan filter status menyaring daftar laporan; View membuka detail laporan bersama.
        const openQueue = (status) => {
            rcvStatus = status;
            rcvTab = 'control';
            renderReceiving();
            document.getElementById('receiving-reports-title')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        };
        receivingRoot.addEventListener('click', (e) => {
            const queue = e.target.closest('[data-rcv-queue]');
            if (queue) return openQueue(queue.dataset.rcvQueue);
            const status = e.target.closest('[data-rcv-status]');
            if (status) {
                rcvStatus = status.dataset.rcvStatus;
                return renderReceivingReports();
            }
            const open = e.target.closest('[data-rcv-open-report]');
            if (open) window.openReportDetail(Number(open.dataset.rcvOpenReport));
        });
        receivingRoot.addEventListener('keydown', (e) => {
            const queue = e.target.closest('div[data-rcv-queue]');
            if (queue && (e.key === 'Enter' || e.key === ' ')) {
                e.preventDefault();
                openQueue(queue.dataset.rcvQueue);
            }
        });

        const importDialog = document.getElementById('receiving-import-modal');
        document.getElementById('receiving-import-toggle')?.addEventListener('click', () => {
            document.getElementById('receiving-import-form')?.reset();
            const name = document.getElementById('rcv-file-name');
            if (name) name.textContent = name.dataset.empty;
            rcvImportClear();
            importDialog?.showModal();
        });
        importDialog?.querySelectorAll('[data-rcv-import-close]').forEach((btn) => btn.addEventListener('click', () => importDialog.close()));
        importDialog?.addEventListener('click', (e) => { if (e.target === importDialog) importDialog.close(); });
        document.getElementById('rcv-excel-file')?.addEventListener('change', (e) => {
            const file = e.target.files?.[0];
            const name = document.getElementById('rcv-file-name');
            if (name) name.textContent = file ? file.name : name.dataset.empty;
            rcvImportClear();
        });
        document.getElementById('receiving-import-form')?.addEventListener('submit', rcvImportPreview);
        document.getElementById('rcv-draft-btn')?.addEventListener('click', () => rcvImportCommit('draft'));
        document.getElementById('rcv-commit-btn')?.addEventListener('click', () => rcvImportCommit('submit'));
    }
    // [RECEIVING-ANALYSIS] END

    // Overview departemen (GM/IT Admin): ringkasan modul + laporan terbaru. Detail tetap di halaman modul.
    // Didefinisikan setelah POMEC, Wastage, dan Receiving karena memakai data dan helper ketiganya.
    const DEPT_MODULE = {
        ENG: { tab: 'pomec', label: 'POMEC Control' },
        FNB: { tab: 'wastage', label: 'Wastage Report' },
        FIN: { tab: 'receiving', label: 'Receiving Analysis' },
    };
    // Bulan berjalan (WITA) kalau ada datanya, selain itu bulan terakhir sebelumnya; sama dengan pomecDefaultMonth.
    const deptLatestMonth = (months) => {
        const current = formatWitaIsoDate(new Date()).slice(0, 7);
        return months.find((m) => m <= current) || months[0] || '';
    };
    // Kartu angka di ringkasan modul: klik membuka halaman modul pada bulan yang dipilih.
    const deptTile = (label, value, sub = '', tone = 'text-navy') => `<div role="button" tabindex="0" class="rounded-xl border border-slate-200/80 bg-slate-50/60 p-3.5 space-y-1 min-w-0 cursor-pointer hover:border-teal hover:bg-white hover:shadow-sm transition">
        <dt class="text-2xs font-medium text-slate-500 truncate">${label}</dt>
        <dd class="text-2xl font-heading font-extrabold font-mono-num ${tone} truncate">${value}</dd>
        <dd class="text-2xs font-mono-num text-slate-400 truncate">${sub || '&nbsp;'}</dd>
    </div>`;
    // Baris yang bisa diklik (jump = "jenis|nilai") membuka halaman modul pada bagian itu.
    const deptJumpAttrs = (jump) => (jump
        ? `type="button" data-dept-jump="${escapeHtml(jump)}" class="group w-full text-left rounded-lg -mx-2 px-2 hover:bg-slate-50 transition cursor-pointer"`
        : 'class="block"');
    const deptJumpTag = (jump) => (jump ? 'button' : 'div');
    const deptArrow = '<span class="ml-1 text-teal opacity-0 group-hover:opacity-100 transition" aria-hidden="true">&rarr;</span>';
    const deptRow = (color, label, value, sub = '', jump = '') => `<li><${deptJumpTag(jump)} ${deptJumpAttrs(jump)}><span class="flex items-baseline justify-between gap-3 py-2">
        <span class="inline-flex items-center gap-2 text-slate-600 min-w-0"><span class="w-2 h-2 rounded-full shrink-0" style="background-color:${color}" aria-hidden="true"></span><span class="truncate group-hover:text-navy">${label}</span>${jump ? deptArrow : ''}</span>
        <span class="text-right font-mono-num shrink-0"><span class="font-semibold text-navy">${value}</span>${sub ? `<span class="block text-2xs font-semibold text-slate-500">${sub}</span>` : ''}</span>
    </span></${deptJumpTag(jump)}></li>`;
    const deptList = (title, rows) => `<div class="text-2xs font-medium text-slate-500 pb-1">${title}</div><ul class="divide-y divide-slate-100 text-xs">${rows.join('')}</ul>`;
    const deptEmpty = (text) => `<div class="col-span-full rounded-xl border border-dashed border-slate-200 px-4 py-6 text-center text-xs text-slate-500">${text}</div>`;

    // Baris porsi dengan bar tipis (kategori wastage, supplier): angka + persentase + panjang bar.
    const deptShareRow = (color, label, value, pct, jump = '') => `<li><${deptJumpTag(jump)} ${deptJumpAttrs(jump)}><span class="block py-2 space-y-1.5">
        <span class="flex items-baseline justify-between gap-3">
            <span class="inline-flex items-center gap-2 text-slate-600 min-w-0"><span class="w-2 h-2 rounded-full shrink-0" style="background-color:${color}" aria-hidden="true"></span><span class="truncate group-hover:text-navy">${label}</span>${jump ? deptArrow : ''}</span>
            <span class="font-mono-num shrink-0"><span class="font-semibold text-navy">${value}</span> <span class="text-2xs font-semibold text-slate-500">${pomecQty(pct)}%</span></span>
        </span>
        <span class="block h-1.5 rounded-full bg-slate-100 overflow-hidden"><span class="block h-full rounded-full" style="width:${Math.min(100, pct)}%;background-color:${color}"></span></span>
    </span></${deptJumpTag(jump)}></li>`;
    const deptTrendText = (change) => escapeHtml(change.text.replace(/ vs .*/, '') || '-');
    const deptTrendSub = (change) => (change.text ? escapeHtml(change.text.replace(/^.* vs /, 'vs ')) : '');
    const deptLastDate = (dates) => dates.reduce((max, d) => (d > max ? d : max), '');
    // Bulan pilihan per departemen (pemilih Periode di kartu modul).
    const deptModuleMonth = {};

    document.getElementById('dept-module-month')?.addEventListener('change', (e) => {
        const code = reportFilterState.dept;
        if (!DEPT_MODULE[code]) return;
        deptModuleMonth[code] = e.target.value;
        renderDeptModuleCard(code);
    });

    function renderDeptModuleCard(code) {
        const card = document.getElementById('reports-dept-module');
        const mod = DEPT_MODULE[code];
        const show = !!(card && mod && document.getElementById(`${mod.tab}-root`));
        card?.classList.toggle('hidden', !show);
        if (!show) return;

        const isEng = code === 'ENG';
        card.querySelectorAll('[data-dept-module]').forEach((el) => el.classList.toggle('hidden', el.dataset.deptModule !== code));
        // Tanpa grafik (F&B, Finance) daftar porsi memakai lebar penuh.
        const side = document.getElementById('dept-module-side');
        side.classList.toggle('lg:col-span-4', isEng);
        side.classList.toggle('lg:col-span-12', !isEng);
        const link = document.getElementById('dept-module-link');
        link.innerHTML = `${IS_EN ? 'Open' : 'Buka'} ${escapeHtml(mod.label)} &rarr;`;
        link.onclick = () => window.openDeptModule(mod.tab);
        const setHtml = (id, html) => { document.getElementById(id).innerHTML = html; };
        const setText = (id, text) => { const el = document.getElementById(id); if (el) el.textContent = text; };
        setText('dept-module-title', mod.label);
        const modIconImg = document.querySelector('#dept-module-icon img');
        if (modIconImg) {
            const modIconMap = { ENG: 'lightning', FNB: 'trash', FIN: 'truck' };
            modIconImg.src = `/images/nav3d/${modIconMap[code] || 'chart-line-up'}.webp`;
        }
        setHtml('dept-module-list', '');
        const noData = IS_EN ? 'No data for this period. Details open in the module page.' : 'Belum ada data pada periode ini. Detail ada di halaman modul.';

        const months = isEng ? pomecMonths() : (code === 'FNB' ? wstMonths() : rcvMonths());
        const month = months.includes(deptModuleMonth[code]) ? deptModuleMonth[code] : deptLatestMonth(months);
        const monthSelect = document.getElementById('dept-module-month');
        renderMonthPicker(monthSelect, months, month);
        monthSelect.closest('label')?.classList.toggle('hidden', !months.length);
        if (!month) {
            setText('dept-module-note', '');
            side.classList.add('hidden');
            return setHtml('dept-module-stats', deptEmpty(noData));
        }
        side.classList.remove('hidden');
        card.dataset.month = month;
        const prev = pomecPrevMonth(month);

        if (isEng) {
            const ofMonth = (m, match) => POMEC_RECORDS.filter((r) => pomecMonthOf(r) === m && match(r));
            const isPriced = (r) => r.cost !== null;
            const monthRows = ofMonth(month, () => true);
            const priced = ofMonth(month, isPriced);
            const change = pomecChange(pomecPerDay(priced, 'cost'), pomecPerDay(ofMonth(prev, isPriced), 'cost'), prev);
            const costTypes = Object.keys(POMEC_TYPES).filter((t) => priced.some((r) => r.utility_type === t));
            const scope = `${costTypes.map(pomecLabel).join(' + ')} · ${IS_EN ? 'before tax' : 'sebelum pajak'}`;
            const daysInMonth = new Date(Number(month.slice(0, 4)), Number(month.slice(5, 7)), 0).getDate();
            setText('dept-module-note', IS_EN ? 'Utility consumption and cost from the Engineering daily records' : 'Pemakaian dan biaya utilitas dari data harian Engineering');
            setText('dept-module-chart-note', scope);
            setHtml('dept-module-stats', [
                deptTile(IS_EN ? 'Utility cost' : 'Biaya utilitas', priced.length ? pomecRupiah(pomecSum(priced, 'cost')) : '-', IS_EN ? 'before tax' : 'sebelum pajak'),
                deptTile(IS_EN ? 'Change per day' : 'Perubahan per hari', deptTrendText(change), deptTrendSub(change), change.tone || 'text-slate-400'),
                deptTile(IS_EN ? 'Days recorded' : 'Hari tercatat', String(new Set(monthRows.map((r) => r.reading_date)).size), `${IS_EN ? 'of' : 'dari'} ${daysInMonth} ${IS_EN ? 'days' : 'hari'}`),
                deptTile(IS_EN ? 'Latest daily record' : 'Data harian terakhir', monthRows.length ? escapeHtml(formatWitaDateLabel(deptLastDate(monthRows.map((r) => r.reading_date)), IS_EN)) : '-'),
            ].join(''));
            setHtml('dept-module-list', deptList(IS_EN ? 'Consumption' : 'Pemakaian', Object.keys(POMEC_TYPES).map((t) => {
                const rows = ofMonth(month, (r) => r.utility_type === t);
                const trend = rows.length
                    ? pomecChange(pomecDailyAverage(rows), pomecDailyAverage(ofMonth(prev, (r) => r.utility_type === t)), prev)
                    : { text: '' };
                return deptRow(pomecColor(t), escapeHtml(pomecLabel(t)), `${rows.length ? pomecQty(pomecSum(rows, 'total_usage')) : '-'} ${pomecUnitHtml(t)}`, escapeHtml(trend.text), `type|${t}`);
            })));
            const canvas = document.getElementById('dept-pomec-trend-chart');
            if (costTypes.length) {
                drawPomecCostTrend(canvas, month, priced, costTypes, `${IS_EN ? 'Utility Cost' : 'Biaya Utilitas'} · ${pomecMonthName(month)}`);
                // Klik batang: buka POMEC pada utilitas itu dan bulan ini.
                patchChartOptions(canvas, {
                    onHover: (evt, els) => { evt.native.target.style.cursor = els.length ? 'pointer' : 'default'; },
                    onClick: (evt, els) => {
                        const type = els.length ? costTypes[els[0].datasetIndex] : '';
                        if (type) openDeptModuleAt('ENG', month, 'type', type);
                    },
                });
            } else if (canvas && typeof Chart !== 'undefined') {
                destroyChart(canvas);
            }
            return;
        }

        if (code === 'FNB') {
            const rows = wstOfMonth(month);
            const prevRows = wstOfMonth(prev);
            const kg = pomecSum(rows, 'total_kg');
            const covers = pomecSum(rows, 'covers');
            const prevCovers = pomecSum(prevRows, 'covers');
            const change = pomecChange(covers ? kg / covers : 0, prevCovers ? pomecSum(prevRows, 'total_kg') / prevCovers : 0, prev);
            setText('dept-module-note', IS_EN ? 'Food waste in KG and grams per guest cover' : 'Sisa makanan dalam KG dan gram per cover tamu');
            setHtml('dept-module-stats', [
                deptTile('Total wastage', wstKg(kg), `${rows.length} ${IS_EN ? `${rows.length === 1 ? 'day' : 'days'} recorded` : 'hari tercatat'}`),
                deptTile(IS_EN ? 'Waste per cover' : 'Sisa per cover', wstGram(kg, covers), `${pomecQty(covers)} cover`),
                deptTile(IS_EN ? 'Per cover change' : 'Perubahan per cover', deptTrendText(change), deptTrendSub(change), change.tone || 'text-slate-400'),
                deptTile(IS_EN ? 'Latest daily record' : 'Data harian terakhir', rows.length ? escapeHtml(formatWitaDateLabel(deptLastDate(rows.map((r) => r.reading_date)), IS_EN)) : '-'),
            ].join(''));
            setHtml('dept-module-list', deptList(IS_EN ? 'Waste by category' : 'Sisa per kategori', WST_GROUP_KEYS.map((g) => {
                const groupKg = pomecSum(rows, `g_${g}`);
                return deptShareRow(WST_COLORS[g] || '#64748B', escapeHtml(wstGroupLabel(g)), wstKg(groupKg), kg ? Math.round((groupKg / kg) * 1000) / 10 : 0, `group|${g}`);
            })));
            return;
        }

        // FIN: Receiving Analysis
        const docs = RECEIVING_DOCS.filter((d) => rcvMonthOf(d) === month);
        const total = rcvSum(docs, 'subtotal');
        const change = pomecChange(total, rcvSum(RECEIVING_DOCS.filter((d) => rcvMonthOf(d) === prev), 'subtotal'), prev);
        const suppliers = rcvGroup(docs, (d) => d.supplier_name, (d) => d.subtotal);
        setText('dept-module-note', IS_EN ? 'Goods received from suppliers (Power Pro receiving report)' : 'Penerimaan barang dari supplier (laporan receiving Power Pro)');
        setHtml('dept-module-stats', [
            deptTile(IS_EN ? 'Total receiving' : 'Total penerimaan', pomecRupiah(total)),
            deptTile(IS_EN ? 'Change vs last month' : 'Perubahan vs bulan lalu', deptTrendText(change), deptTrendSub(change), change.tone || 'text-slate-400'),
            deptTile(IS_EN ? 'Documents' : 'Dokumen', String(docs.length), `${docs.reduce((n, d) => n + d.items.length, 0)} item`),
            deptTile(IS_EN ? 'Latest document' : 'Dokumen terakhir', docs.length ? escapeHtml(formatWitaDateLabel(deptLastDate(docs.map((d) => d.doc_date)), IS_EN)) : '-'),
        ].join(''));
        setHtml('dept-module-list', deptList(`${IS_EN ? 'Top suppliers' : 'Supplier terbesar'} · ${suppliers.length} supplier`, suppliers.slice(0, 5).map((sup, i) =>
            deptShareRow(i === 0 ? '#0F2942' : '#1E6B7B', escapeHtml(sup.key), pomecShortRp(sup.total), rcvPct(sup.total, total), `supplier|${sup.key}`))));
    }

    // Buka halaman modul tepat di bagian yang diklik: utilitas (POMEC), kategori (Wastage), atau supplier (Receiving).
    function openDeptModuleAt(code, month, kind = '', value = '') {
        if (code === 'ENG') {
            const firstTab = document.querySelector('[data-pomec-open]')?.dataset.pomecOpen || 'all';
            const keepTab = !['compare', 'control'].includes(pomecType) && document.querySelector(`[data-pomec-open="${pomecType}"]`);
            pomecType = kind === 'type' ? value : (keepTab ? pomecType : firstTab);
            pomecMeter = '';
            pomecMonth = month;
            window.openDeptModule('pomec');
            renderPomec();
        } else if (code === 'FNB') {
            wstTab = kind === 'group' ? value : 'all';
            wstMonth = month;
            window.openDeptModule('wastage');
            renderWastage();
        } else if (code === 'FIN') {
            rcvMonth = month;
            rcvSupplier = kind === 'supplier' ? value : '';
            // Supplier yang diklik: tab Supplier; lainnya tab bawaan.
            rcvTab = kind === 'supplier' && document.querySelector('[data-receiving-tab="suppliers"]') ? 'suppliers' : 'overview';
            window.openDeptModule('receiving');
            renderReceiving();
        }
    }

    const deptModuleCard = document.getElementById('reports-dept-module');
    const handleDeptModuleClick = (target) => {
        const code = reportFilterState.dept;
        const month = deptModuleCard.dataset.month || '';
        if (!DEPT_MODULE[code] || !month) return false;
        const row = target.closest('[data-dept-jump]');
        if (row) {
            const [kind, ...rest] = row.dataset.deptJump.split('|');
            openDeptModuleAt(code, month, kind, rest.join('|'));
            return true;
        }
        if (target.closest('#dept-module-stats [role="button"]')) {
            openDeptModuleAt(code, month);
            return true;
        }
        return false;
    };
    deptModuleCard?.addEventListener('click', (e) => handleDeptModuleClick(e.target));
    deptModuleCard?.addEventListener('keydown', (e) => {
        if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('#dept-module-stats [role="button"]') && handleDeptModuleClick(e.target)) {
            e.preventDefault();
        }
    });

    function renderDeptOverview(code) {
        renderDeptModuleCard(code);
        const list = document.getElementById('reports-dept-recent-list');
        if (!list) return;
        // Yang sudah ada di Antrean Tindakan tidak diulang di sini.
        const latest = REPORTS_DATA.filter((r) => r.department?.code === code && !needsMyAction(r))
            .sort((a, b) => formatWitaIsoDate(b.period_date).localeCompare(formatWitaIsoDate(a.period_date)) || new Date(b.updated_at) - new Date(a.updated_at))
            .slice(0, 5);
        list.innerHTML = latest.map((r) => `<li>
            <button type="button" data-open-report="${Number(r.id)}" class="w-full flex flex-wrap items-center gap-x-3 gap-y-1 px-5 py-3 text-left hover:bg-slate-50/70 transition cursor-pointer">
                <span class="flex-1 min-w-[180px]">
                    <span class="block truncate font-semibold text-navy">${escapeHtml(r.title)}</span>
                    <span class="block text-2xs font-mono-num text-slate-500">${escapeHtml(r.report_code)} &bull; ${escapeHtml(r.creator?.name || '-')}</span>
                </span>
                <span class="text-slate-500 whitespace-nowrap">${escapeHtml(formatWitaDateLabel(r.period_date, IS_EN))}</span>
                ${statusBadgeHtml(r.status)}
            </button>
        </li>`).join('') || `<li class="px-5 py-6 text-center text-slate-400">${IS_EN ? 'No reports yet.' : 'Belum ada laporan.'}</li>`;
    }

    document.getElementById('reports-dept-recent')?.addEventListener('click', (e) => {
        const target = e.target.closest('button');
        if (!target) return;
        if (target.dataset.openReport) {
            window.openReportDetail(Number(target.dataset.openReport));
        } else if (target.hasAttribute('data-show-all-reports')) {
            reportFilterState.list = true;
            renderReportsTable();
            renderReportHistories();
        }
    });


    // -------------------------------------------------------------------------
    // [LOST-BREAKAGE] Modul Lost & Breakage 16-kolom Swiss-Belhotel (selaras Wastage & POMEC)
    // -------------------------------------------------------------------------
    const lbRoot = document.getElementById('lost_breakage-root');
    const LB_CATEGORIES = JSON.parse(lbRoot?.dataset.categories || '{}');
    const LB_CAT_COLORS = {
        glassware: '#0D9488',
        chinaware: '#2563EB',
        kitchen_equipment: '#D97706',
        guest_room_equipment: '#7C3AED',
        silverware: '#E11D48',
        other: '#64748B',
    };
    const LB_PALETTE = ['#0D9488', '#2563EB', '#D97706', '#7C3AED', '#E11D48', '#059669', '#0891B2', '#4F46E5', '#CA8A04', '#64748B'];
    const lbCompact = new Intl.NumberFormat(IS_EN ? 'en-GB' : 'id-ID', { notation: 'compact', maximumFractionDigits: 1 });
    // Staf input langsung ke Kontrol; yang lain mulai dari Dashboard.
    let lbCategory = lbRoot?.dataset.inputOnly === '1' ? 'control' : 'all';
    let lbYear = '';
    let lbMonth = '';
    let lbDept = '';
    let lbChartStatus = 'all';
    let lbIncidentType = 'all';
    let lbItemFilter = null;
    let lbStatus = 'all';
    let lbView = 'day';
    let lbMetric = 'value';
    let lbCmpA = '';
    let lbCmpB = '';
    let lbCmpGroup = 'all';
    let lbMonthInitialized = false;
    let lbRecordsTable = null;
    let lbReportsTable = null;
    let lbRecordsKey = '';

    const lbCatLabel = (key) => {
        const meta = LB_CATEGORIES[key];
        if (!meta) return key || '-';
        return IS_EN ? (meta.label_en || meta.label) : (meta.label || key);
    };
    const lbFmtRp = (v) => `Rp ${Math.round(Number(v || 0)).toLocaleString('id-ID')}`;
    const lbMonthOnlyName = (month) => (month
        ? new Intl.DateTimeFormat(IS_EN ? 'en-GB' : 'id-ID', { timeZone: 'Asia/Makassar', month: 'long' }).format(new Date(`${month}-15T12:00:00+08:00`))
        : '-');
    const lbSummaryOf = (id) => LB_REPORTS.find((l) => l.id === id);
    const lbReportOf = (summary) => (summary
        ? REPORTS_DATA.find((r) => r.id === summary.department_report_id || r.lost_breakage_report_id === summary.id)
        : null);

    function lbOpenReportForDate(isoDate, preferredRows = null) {
        if (!isoDate) return;
        const pool = [...(preferredRows || []), ...LB_RECORDS]
            .filter((r) => r.reading_date === isoDate)
            .sort((a, b) => Number(b.lost_breakage_report_id || 0) - Number(a.lost_breakage_report_id || 0));
        for (const rec of pool) {
            const report = lbReportOf(lbSummaryOf(rec.lost_breakage_report_id));
            if (report) {
                window.openReportDetail(report.id);
                return;
            }
        }
        window.showToast(
            IS_EN
                ? `No report found for ${formatWitaDateLabel(isoDate, true)}.`
                : `Laporan untuk ${formatWitaDateLabel(isoDate, false)} tidak ditemukan.`,
            'error',
        );
    }


    function lbNormalize(rec) {
        const lostQty = Number(rec.lost_qty || 0);
        const rawBreakage = rec.breakage_qty != null ? Number(rec.breakage_qty) : null;
        const qty = Number(rec.qty ?? rec.total_qty ?? (lostQty + (rawBreakage ?? 0)));
        const breakageQty = rawBreakage !== null ? rawBreakage : Math.max(0, qty - lostQty);
        const incidentType = (rec.incident_type === 'lost' || (lostQty > 0 && breakageQty === 0)) ? 'lost' : 'breakage';
        return {
            ...rec,
            reading_date: formatWitaIsoDate(rec.reading_date || rec.record_date),
            department_name: rec.department_name || 'F&B',
            location: rec.location || rec.outlet || '-',
            item_code: rec.item_code || '',
            lost_qty: lostQty,
            breakage_qty: breakageQty,
            incident_type: incidentType,
            qty,
            total_qty: qty,
            unit_price: Number(rec.unit_price || 0),
            total_value: Number(rec.total_value || 0),
        };
    }

    function lbYears() {
        const nowY = new Date().getFullYear();
        const dataYears = LB_RECORDS
            .map((r) => Number(String(r.reading_date || '').slice(0, 4)))
            .filter((y) => Number.isInteger(y) && y >= 1900 && y <= nowY + 1);
        const maxY = Math.max(nowY, ...(dataYears.length ? dataYears : [nowY]));
        const minY = Math.min(nowY - 10, ...(dataYears.length ? dataYears : [nowY]));
        const years = [];
        for (let y = maxY; y >= minY; y--) {
            years.push(String(y));
        }
        return years;
    }

    function lbAllMonthsOfYear(year) {
        return Array.from({ length: 12 }, (_, i) => `${year}-${String(i + 1).padStart(2, '0')}`);
    }

    function lbYearRecords() {
        return lbYear ? LB_RECORDS.filter((r) => String(r.reading_date || '').slice(0, 4) === lbYear) : LB_RECORDS;
    }

    function lbMonths(year = '') {
        const src = year ? LB_RECORDS.filter((r) => String(r.reading_date || '').slice(0, 4) === year) : lbYearRecords();
        return [...new Set(src.map((r) => String(r.reading_date || '').slice(0, 7)).filter(Boolean))].sort().reverse();
    }

    function lbDepts() {
        return [...new Set(lbYearRecords().map((r) => r.department_name).filter(Boolean))].sort();
    }

    const LB_HOD_APPROVED_STATUSES = ['reviewed', 'approved'];
    const lbIsHodApproved = (r) => LB_HOD_APPROVED_STATUSES.includes(r?.status);

    function withLbPomecState(month, view, fn) {
        const saved = [pomecMonth, pomecView, pomecMonthsSource];
        [pomecMonth, pomecView, pomecMonthsSource] = [month || `${lbYear || new Date().getFullYear()}-01`, view, lbYearRecords().filter(lbIsHodApproved).map(pomecMonthOf)];
        try {
            return fn();
        } finally {
            [pomecMonth, pomecView, pomecMonthsSource] = saved;
        }
    }

    function lbMatchesGlobalFilters(r) {
        if (lbIncidentType === 'lost' && r.incident_type !== 'lost') return false;
        if (lbIncidentType === 'breakage' && r.incident_type === 'lost') return false;
        if (lbChartStatus === 'active' && !['submitted', 'in_review', 'reviewed', 'approved'].includes(r.status)) return false;
        if (lbChartStatus === 'hod_approved' && !['reviewed', 'approved'].includes(r.status)) return false;
        if (lbChartStatus === 'approved' && r.status !== 'approved') return false;
        return true;
    }

    function lbMatchRows(records) {
        return records.filter((r) => {
            if (lbCategory !== 'all' && r.category !== lbCategory) return false;
            if (lbDept && r.department_name !== lbDept) return false;
            return lbMatchesGlobalFilters(r);
        });
    }

    function lbChartRowsBase() {
        return lbMatchRows(lbYearRecords());
    }

    function lbFilteredRecords() {
        return lbChartRowsBase().filter((r) => !lbMonth || String(r.reading_date || '').slice(0, 7) === lbMonth);
    }

    function lbTopParts(entries, palette) {
        const sorted = entries.filter((e) => e.value > 0).sort((a, b) => b.value - a.value);
        if (sorted.length <= 8) {
            return sorted.map((e, i) => ({ ...e, color: palette[i % palette.length] }));
        }
        const head = sorted.slice(0, 7).map((e, i) => ({ ...e, color: palette[i % palette.length] }));
        const restVal = sorted.slice(7).reduce((s, e) => s + e.value, 0);
        if (restVal > 0) {
            head.push({ label: IS_EN ? 'Other' : 'Lainnya', value: restVal, color: '#64748B' });
        }
        return head;
    }

    function renderLostBreakageTrend(filteredRows) {
        const canvas = document.getElementById('lb-chart-trend');
        if (!canvas) return;
        const effectiveView = !lbMonth ? 'month' : lbView;
        const allBaseRows = lbChartRowsBase();
        const rawScopeRows = effectiveView === 'month' ? allBaseRows : filteredRows;
        const baseRows = allBaseRows.filter(lbIsHodApproved);
        const chartRows = effectiveView === 'month' ? baseRows : filteredRows.filter(lbIsHodApproved);
        const prevMonth = lbMonth ? pomecPrevMonth(lbMonth) : '';
        const prevRows = (effectiveView === 'day' && prevMonth)
            ? lbMatchRows(LB_RECORDS).filter((r) => pomecMonthOf(r) === prevMonth && lbIsHodApproved(r))
            : [];
        const isQty = lbMetric === 'qty';
        const metricKey = isQty ? 'qty' : 'total_value';

        let series = [];
        if (lbCategory === 'all') {
            series = Object.keys(LB_CATEGORIES)
                .map((cat) => {
                    const rows = chartRows.filter((r) => r.category === cat);
                    const prev = prevRows.filter((r) => r.category === cat);
                    if (!rows.length && !prev.length) return null;
                    return { catKey: cat, label: lbCatLabel(cat), rows, key: metricKey, color: LB_CAT_COLORS[cat] || '#64748B', prevRows: prev };
                })
                .filter(Boolean);
            if (!series.length) {
                series = [{ catKey: 'glassware', label: lbCatLabel('glassware'), rows: [], key: metricKey, color: LB_CAT_COLORS.glassware || '#0D9488', prevRows: [] }];
            }
        } else if (!lbDept) {
            const depts = [...new Set([...chartRows, ...prevRows].map((r) => r.department_name).filter(Boolean))].sort();
            series = depts.map((dept, idx) => ({
                deptKey: dept,
                label: dept,
                rows: chartRows.filter((r) => r.department_name === dept),
                key: metricKey,
                color: LB_PALETTE[idx % LB_PALETTE.length],
                prevRows: prevRows.filter((r) => r.department_name === dept),
            }));
            if (!series.length) {
                series = [{ catKey: lbCategory, label: lbCatLabel(lbCategory), rows: [], key: metricKey, color: LB_CAT_COLORS[lbCategory] || '#0D9488', prevRows: [] }];
            }
        } else {
            const locs = [...new Set([...chartRows, ...prevRows].map((r) => r.location).filter(Boolean))].sort();
            series = locs.map((loc, idx) => ({
                locKey: loc,
                label: loc,
                rows: chartRows.filter((r) => r.location === loc),
                key: metricKey,
                color: LB_PALETTE[idx % LB_PALETTE.length],
                prevRows: prevRows.filter((r) => r.location === loc),
            }));
            if (!series.length) {
                series = [{ catKey: lbCategory, label: lbCatLabel(lbCategory), rows: [], key: metricKey, color: LB_CAT_COLORS[lbCategory] || '#0D9488', prevRows: [] }];
            }
        }

        const warnings = [];
        if (['pie', 'doughnut'].includes(pomecChartType) && series.length < 2) {
            warnings.push(IS_EN ? 'This chart has 1 series — shown as 3D Column.' : 'Grafik ini hanya 1 seri — ditampilkan sebagai Kolom 3D.');
        }
        if (['line', 'area'].includes(pomecChartType)) {
            warnings.push(IS_EN ? 'Share charts (composition) are shown as 3D Column.' : 'Grafik porsi (komposisi) ditampilkan sebagai Kolom 3D.');
        }
        const warningBox = document.getElementById('lb-chart-warning');
        if (warningBox) {
            warningBox.textContent = warnings.join(' ');
            warningBox.classList.toggle('hidden', !warnings.length);
        }

        const scope = lbCategory === 'all' ? (IS_EN ? 'All categories' : 'Semua kategori') : lbCatLabel(lbCategory);
        const scopeSuffix = lbDept ? ` · ${lbDept}` : '';
        const unitLabel = isQty ? 'Pcs' : 'IDR';
        const periodUnit = effectiveView === 'month' ? (IS_EN ? 'month' : 'bulan') : (effectiveView === 'week' ? (IS_EN ? 'week' : 'minggu') : (IS_EN ? 'day' : 'hari'));

        const titleEl = document.getElementById('lb-chart-title');
        const noteEl = document.getElementById('lb-chart-note');
        const hintEl = document.getElementById('lb-chart-hint');
        if (titleEl) titleEl.textContent = `${isQty ? 'Lost & Breakage Qty (Pcs)' : 'Lost & Breakage Value (IDR)'} · ${pomecPeriod(effectiveView)}`;
        if (noteEl) noteEl.textContent = `${scope}${scopeSuffix} · ${unitLabel} ${IS_EN ? 'per' : 'per'} ${periodUnit} · ${IS_EN ? 'HOD-approved only' : 'Hanya data ACC HOD'}`;
        if (hintEl) {
            const isPie = ['pie', 'doughnut'].includes(pomecChartType) && series.length >= 2;
            hintEl.textContent = chartRows.length
                ? (isPie
                    ? (IS_EN ? 'Click a slice to filter by category or department.' : 'Klik irisan untuk menyaring kategori atau departemen.')
                    : (effectiveView === 'day'
                        ? (IS_EN ? 'Click a bar to open the report for that date. The faint line is the previous month.' : 'Klik batang untuk membuka laporan tanggal itu. Garis tipis adalah bulan sebelumnya.')
                        : (IS_EN ? 'Click a bar to view daily details for that period.' : 'Klik batang untuk melihat rincian harian periode itu.')))
                : (rawScopeRows.length
                    ? (IS_EN ? 'No HOD-approved data for this period yet (draft, awaiting HOD, and returned records are excluded from charts).' : 'Belum ada data yang di-ACC HOD untuk periode ini (draft, menunggu HOD, dan ditolak tidak ditampilkan di grafik).')
                    : (IS_EN ? 'No HOD-approved data for this filter yet.' : 'Belum ada data yang di-ACC HOD untuk filter ini.'));
        }

        const format = isQty
            ? (v, short) => (short ? pomecQty(v) : `${pomecQty(v)} pcs`)
            : (v, short) => (short ? `Rp ${lbCompact.format(v)}` : lbFmtRp(v));

        setChartEmpty(canvas, chartRows.length === 0, IS_EN ? 'No HOD-approved data for this period yet.' : 'Belum ada data yang di-ACC HOD untuk periode ini.');
        if (!chartRows.length) return;

        withLbPomecState(lbMonth || `${lbYear}-01`, effectiveView, () => pomecDrawChart(canvas, series, {
            name: `${scope} (${unitLabel})`,
            format,
            legend: series.length > 1,
            axis: unitLabel,
            onPick: (bucket, hitSeries) => {
                if (!bucket) return;
                if (effectiveView === 'month') {
                    lbMonth = bucket.key;
                    lbView = 'day';
                    renderLostBreakage();
                    return;
                }
                if (effectiveView === 'week') {
                    lbView = 'day';
                    renderLostBreakage();
                    return;
                }
                lbOpenReportForDate(bucket.key, hitSeries ? hitSeries.rows : chartRows);
            },
            onSeriesPick: (item) => {
                if (!item) return;
                if (item.catKey && lbCategory === 'all') {
                    lbCategory = item.catKey;
                    renderLostBreakage();
                } else if (item.deptKey) {
                    lbDept = item.deptKey;
                    renderLostBreakage();
                }
            },
        }));
    }

    function renderLostBreakageShares(filteredRows) {
        const activeRows = (lbMonth === '' ? lbChartRowsBase() : filteredRows).filter(lbIsHodApproved);
        const isQty = lbMetric === 'qty';
        const valOf = (r) => Number(isQty ? (r.qty || 0) : (r.total_value || 0));
        const format = isQty
            ? (v) => `${pomecQty(v)} pcs`
            : (v, short) => (short ? `Rp ${lbCompact.format(v)}` : lbFmtRp(v));
        const periodText = lbMonth ? pomecMonthName(lbMonth) : (IS_EN ? `All months · ${lbYear}` : `Semua bulan · ${lbYear}`);
        const set = (id, title, note) => {
            const t = document.getElementById(`${id}-title`);
            const n = document.getElementById(`${id}-note`);
            if (t) t.textContent = title;
            if (n) n.textContent = note;
        };

        let lbShareCatShown = false;
        let lbShareDeptShown = false;
        if (document.getElementById('lb-share-category-chart')) {
            if (lbCategory === 'all') {
                set(
                    'lb-share-category',
                    IS_EN ? 'Share by category' : 'Komposisi per kategori',
                    `${IS_EN ? 'Category breakdown' : 'Porsi per kategori'} · ${periodText} · ${IS_EN ? 'click to open category' : 'klik untuk buka kategori'}`,
                );
                const catItems = Object.keys(LB_CATEGORIES)
                    .map((k) => ({
                        key: k,
                        label: lbCatLabel(k),
                        value: activeRows.filter((r) => r.category === k).reduce((s, r) => s + valOf(r), 0),
                        color: LB_CAT_COLORS[k] || '#64748B',
                    }))
                    .sort((a, b) => b.value - a.value);
                lbShareCatShown = pomecDonut('lb-share-category', catItems, format, 'Total', (item) => {
                    if (!item?.key) return;
                    lbCategory = item.key;
                    renderLostBreakage();
                    document.getElementById('lost_breakage-root')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                });
            } else {
                set(
                    'lb-share-category',
                    `${IS_EN ? 'Causes within' : 'Penyebab di'} ${lbCatLabel(lbCategory)}`,
                    `${IS_EN ? 'Breakdown by cause' : 'Porsi berdasarkan penyebab'} · ${periodText}`,
                );
                const causeMap = new Map();
                activeRows.forEach((r) => {
                    const key = r.cause || (IS_EN ? 'Unspecified' : 'Tidak diketahui');
                    causeMap.set(key, (causeMap.get(key) || 0) + valOf(r));
                });
                lbShareCatShown = pomecDonut(
                    'lb-share-category',
                    lbTopParts([...causeMap].map(([label, value]) => ({ label, value })), LB_PALETTE),
                    format,
                    'Total',
                );
            }
        }

        if (document.getElementById('lb-share-dept-chart')) {
            if (!lbDept) {
                set(
                    'lb-share-dept',
                    IS_EN ? 'Share by department' : 'Komposisi per departemen',
                    `${IS_EN ? 'Department breakdown' : 'Porsi per departemen'} · ${periodText} · ${IS_EN ? 'click to filter department' : 'klik untuk filter departemen'}`,
                );
                const deptMap = new Map();
                activeRows.forEach((r) => {
                    const key = r.department_name || 'F&B';
                    deptMap.set(key, (deptMap.get(key) || 0) + valOf(r));
                });
                lbShareDeptShown = pomecDonut(
                    'lb-share-dept',
                    lbTopParts([...deptMap].map(([label, value]) => ({ label, value })), LB_PALETTE).map((it) => ({ ...it, key: it.label })),
                    format,
                    'Total',
                    (item) => {
                        if (!item?.key || item.key === 'Lainnya' || item.key === 'Other') return;
                        lbDept = item.key;
                        renderLostBreakage();
                        document.getElementById('lost_breakage-root')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    },
                );
            } else {
                set(
                    'lb-share-dept',
                    `${IS_EN ? 'Locations in' : 'Lokasi di'} ${lbDept}`,
                    `${IS_EN ? 'Breakdown by outlet/location' : 'Porsi per outlet/lokasi'} · ${periodText}`,
                );
                const locMap = new Map();
                activeRows.forEach((r) => {
                    const key = r.location || '-';
                    locMap.set(key, (locMap.get(key) || 0) + valOf(r));
                });
                lbShareDeptShown = pomecDonut(
                    'lb-share-dept',
                    lbTopParts([...locMap].map(([label, value]) => ({ label, value })), LB_PALETTE),
                    format,
                    'Total',
                );
            }
        }
        document.getElementById('lb-share-category')?.parentElement?.classList.toggle('hidden', !lbShareCatShown && !lbShareDeptShown);
    }

    function renderLostBreakageFreshness() {
        const box = document.getElementById('lb-freshness');
        if (!box) return;
        const last = LB_RECORDS.reduce((max, r) => (r.reading_date > max ? r.reading_date : max), '');
        const queue = [
            ['submitted', IS_EN ? 'awaiting HOD' : 'menunggu HOD', 'bg-amber-50 text-amber-800 border-amber-200', ['submitted', 'in_review']],
            ['reviewed', IS_EN ? 'awaiting GM' : 'menunggu GM', 'bg-cyan-50 text-teal border-cyan-200', ['reviewed']],
            ['returned', IS_EN ? 'returned' : 'dikembalikan', 'bg-rose-50 text-crimson-dark border-rose-200', ['returned']],
            ['draft', IS_EN ? 'in draft' : 'masih draft', 'bg-slate-50 text-slate-600 border-slate-200', ['draft']],
        ].map(([filter, label, tone, statuses]) => {
            const n = LB_REPORTS.filter((l) => statuses.includes(l.status)).length;
            return n ? `<button type="button" data-lb-queue="${filter}" class="px-2.5 py-1 rounded-full border font-semibold transition hover:opacity-80 cursor-pointer ${tone}">${n} ${IS_EN ? 'reports' : 'laporan'} ${label}</button>` : '';
        }).join('');
        box.innerHTML = `<span>${IS_EN ? 'Latest record' : 'Catatan terakhir'}: <strong class="font-mono-num text-navy">${last ? escapeHtml(formatWitaDateLabel(last, IS_EN)) : (IS_EN ? 'No data yet' : 'Belum ada data')}</strong></span>`
            + `<span class="flex flex-wrap gap-1.5 ml-auto">${queue}</span>`;
    }

    function renderLostBreakageKpis(rows) {
        const kpisEl = document.getElementById('lb-kpis');
        if (!kpisEl) return;
        const hodRows = rows.filter(lbIsHodApproved);
        const isAll = lbCategory === 'all';
        const qty = hodRows.reduce((s, r) => s + Number(r.qty || 0), 0);
        const lostQty = hodRows.reduce((s, r) => s + Number(r.lost_qty || 0), 0);
        const breakageQty = hodRows.reduce((s, r) => s + Number(r.breakage_qty || 0), 0);
        const val = hodRows.reduce((s, r) => s + Number(r.total_value || 0), 0);
        const qtyBreakdown = lostQty > 0
            ? ` (${pomecQty(lostQty)} ${IS_EN ? 'lost' : 'hilang'} · ${pomecQty(breakageQty)} ${IS_EN ? 'breakage' : 'pecah'})`
            : '';
        const days = lbDaysCount(hodRows);
        const dayText = IS_EN ? 'day' : 'hari';
        const perDayNow = days ? val / days : 0;
        const avgQtyPerDay = days ? qty / days : 0;

        const tile = (tone, label, value, sub, attrs = '') => {
            const tones = {
                white: ['border-slate-200/80 bg-white shadow-[0_1px_3px_rgba(15,23,42,0.04)]', 'text-slate-500', 'text-navy', 'text-slate-400'],
                emerald: ['border-emerald-200/70 bg-emerald-50/50', 'text-emerald-800', 'text-emerald-700', 'text-emerald-700/80'],
                amber: ['border-amber-200/70 bg-amber-50/50 hover:border-amber-300 cursor-pointer transition', 'text-amber-800', 'text-amber-700', 'text-amber-700/80'],
                cyan: ['border-cyan-200/70 bg-cyan-50/50', 'text-teal', 'text-teal', 'text-slate-500'],
            }[tone];
            return `<div class="rounded-xl border ${tones[0]} p-3.5 space-y-1" ${attrs}>
                <dt class="text-[11px] font-medium ${tones[1]}">${label}</dt>
                <dd class="text-xl font-heading font-extrabold font-mono-num ${tones[2]}">${value}</dd>
                <dd class="text-[10px] font-mono-num ${tones[3]}">${sub}</dd>
            </div>`;
        };

        let vsLabel = '';
        let vsValue = '-';
        if (lbMonth) {
            const prevMonth = pomecPrevMonth(lbMonth);
            const prevRows = lbMatchRows(LB_RECORDS).filter((r) => pomecMonthOf(r) === prevMonth && lbIsHodApproved(r));
            const prevDays = lbDaysCount(prevRows);
            const perDayPrev = prevDays ? prevRows.reduce((s, r) => s + Number(r.total_value || 0), 0) / prevDays : 0;
            const chg = days ? pomecChange(perDayNow, perDayPrev, prevMonth) : { text: '', tone: '' };
            vsLabel = pomecMonthName(prevMonth);
            vsValue = escapeHtml(chg.text.replace(/ vs .*/, '') || '-');
        } else {
            const prevYear = String(Number(lbYear) - 1);
            const prevRows = lbMatchRows(LB_RECORDS).filter((r) => String(r.reading_date || '').slice(0, 4) === prevYear && lbIsHodApproved(r));
            const prevDays = lbDaysCount(prevRows);
            const perDayPrev = prevDays ? prevRows.reduce((s, r) => s + Number(r.total_value || 0), 0) / prevDays : 0;
            const pct = perDayPrev > 0 && days ? Math.round(((perDayNow - perDayPrev) / perDayPrev) * 1000) / 10 : null;
            vsLabel = `${IS_EN ? 'Year' : 'Tahun'} ${prevYear}`;
            vsValue = pct === null ? '-' : (pct === 0 ? `= ${prevYear}` : `${pct > 0 ? '▲' : '▼'} ${pomecQty(Math.abs(pct))}%`);
        }

        const periodName = lbMonth ? pomecMonthName(lbMonth) : `${IS_EN ? 'Year' : 'Tahun'} ${lbYear}`;

        if (isAll) {
            const awaiting = LB_REPORTS.filter((l) => ['submitted', 'in_review'].includes(l.status)).length;
            const returned = LB_REPORTS.filter((l) => l.status === 'returned').length;
            const actionTile = tile(
                'amber',
                `${IS_EN ? 'Needs Action' : 'Perlu Tindakan'} &rarr;`,
                awaiting,
                `${IS_EN ? 'awaiting HOD' : 'menunggu HOD'}${returned ? ` · ${returned} ${IS_EN ? 'returned' : 'dikembalikan'}` : ''}`,
                `role="button" tabindex="0" data-lb-queue="submitted" title="${IS_EN ? 'Show reports awaiting HOD' : 'Tampilkan laporan yang menunggu HOD'}"`,
            );
            kpisEl.innerHTML = [
                tile(
                    'white',
                    `Total Breakage · ${escapeHtml(periodName)}`,
                    hodRows.length ? lbFmtRp(val) : '-',
                    `${pomecQty(hodRows.length)} ${IS_EN ? 'incidents' : 'kejadian'} · ${pomecQty(qty)} pcs${qtyBreakdown}`,
                ),
                tile(
                    'emerald',
                    IS_EN ? 'Average per day' : 'Rata-rata per hari',
                    hodRows.length ? `${lbFmtRp(perDayNow)}/${dayText}` : '-',
                    `${days} ${IS_EN ? 'days recorded' : 'hari tercatat'} · ${pomecQty(avgQtyPerDay)} pcs/${dayText}`,
                ),
                actionTile,
                tile(
                    'cyan',
                    `${IS_EN ? 'Per day vs' : 'Per hari vs'} ${escapeHtml(vsLabel)}`,
                    vsValue,
                    IS_EN ? 'IDR per recorded day' : 'IDR per hari tercatat',
                ),
            ].join('');
            return;
        }

        const allCatRows = lbYearRecords().filter((r) => {
            if (lbMonth && String(r.reading_date || '').slice(0, 7) !== lbMonth) return false;
            if (lbDept && r.department_name !== lbDept) return false;
            return lbMatchesGlobalFilters(r) && lbIsHodApproved(r);
        });
        const totalAllVal = allCatRows.reduce((s, r) => s + Number(r.total_value || 0), 0);
        const share = totalAllVal ? Math.round((val / totalAllVal) * 1000) / 10 : 0;

        const dayTotals = {};
        hodRows.forEach((r) => {
            if (!r.reading_date) return;
            dayTotals[r.reading_date] = (dayTotals[r.reading_date] || 0) + Number(r.total_value || 0);
        });
        let peakDate = '';
        let peakVal = -1;
        Object.entries(dayTotals).forEach(([d, v]) => {
            if (v > peakVal) {
                peakVal = v;
                peakDate = d;
            }
        });

        kpisEl.innerHTML = [
            tile(
                'white',
                `${escapeHtml(lbCatLabel(lbCategory))} · ${escapeHtml(periodName)}`,
                hodRows.length ? lbFmtRp(val) : '-',
                `${pomecQty(share)}% ${IS_EN ? 'of total value' : 'dari total nilai'}`,
            ),
            tile(
                'emerald',
                IS_EN ? 'Average per day' : 'Rata-rata per hari',
                hodRows.length ? `${lbFmtRp(perDayNow)}/${dayText}` : '-',
                `${pomecQty(qty)} pcs · ${days} ${IS_EN ? 'days' : 'hari'}`,
            ),
            tile(
                'white',
                IS_EN ? 'Highest day' : 'Hari tertinggi',
                peakDate ? lbFmtRp(peakVal) : '-',
                peakDate ? escapeHtml(formatWitaDateLabel(peakDate, IS_EN)) : '-',
            ),
            tile(
                'cyan',
                `${IS_EN ? 'Per day vs' : 'Per hari vs'} ${escapeHtml(vsLabel)}`,
                vsValue,
                IS_EN ? 'IDR per recorded day' : 'IDR per hari tercatat',
            ),
        ].join('');
    }

    const lbItemKeyOf = (r) => ((r.item_code || '').trim() || (r.item_name || '-').trim()).toLowerCase();

    function renderLostBreakageTopItems(filteredRows) {
        const box = document.getElementById('lb-top-items');
        if (!box) return;
        const activeRows = (lbMonth === '' ? lbChartRowsBase() : filteredRows).filter(lbIsHodApproved);
        const isQty = lbMetric === 'qty';
        const noteEl = document.getElementById('lb-top-items-note');
        const periodText = lbMonth ? pomecMonthName(lbMonth) : (IS_EN ? `All months · ${lbYear}` : `Semua bulan · ${lbYear}`);
        if (noteEl) {
            noteEl.textContent = `${IS_EN ? 'Ranked by' : 'Diurutkan berdasarkan'} ${isQty ? 'Qty (Pcs)' : 'Breakage Value (IDR)'} · ${periodText} · ${IS_EN ? 'HOD-approved only' : 'Hanya data ACC HOD'} · ${IS_EN ? 'click an item to jump to its reports' : 'klik item untuk menuju laporannya'}`;
        }
        if (!activeRows.length) {
            box.innerHTML = `<p class="text-xs text-slate-400 py-2">${IS_EN ? 'No HOD-approved items for this filter yet.' : 'Belum ada data item yang di-ACC HOD untuk filter ini.'}</p>`;
            return;
        }
        const map = new Map();
        activeRows.forEach((r) => {
            const code = (r.item_code || '').trim();
            const name = (r.item_name || '-').trim();
            const key = lbItemKeyOf(r);
            const cur = map.get(key) || {
                key,
                item_code: code,
                item_name: name,
                category: r.category || 'other',
                qty: 0,
                lost_qty: 0,
                breakage_qty: 0,
                total_value: 0,
                incidents: 0,
            };
            cur.qty += Number(r.qty || 0);
            cur.lost_qty += Number(r.lost_qty || 0);
            cur.breakage_qty += Number(r.breakage_qty || 0);
            cur.total_value += Number(r.total_value || 0);
            cur.incidents += 1;
            if (!cur.item_code && code) cur.item_code = code;
            map.set(key, cur);
        });
        const sorted = [...map.values()].sort((a, b) => (isQty ? b.qty - a.qty : b.total_value - a.total_value) || b.qty - a.qty);
        const grandTotal = sorted.reduce((s, it) => s + (isQty ? it.qty : it.total_value), 0) || 1;
        const top = sorted.slice(0, 5);
        const maxVal = Math.max(...top.map((it) => (isQty ? it.qty : it.total_value)), 1);

        box.innerHTML = top.map((it, idx) => {
            const metricVal = isQty ? it.qty : it.total_value;
            const barPct = Math.max(4, Math.round((metricVal / maxVal) * 100));
            const sharePct = Math.round((metricVal / grandTotal) * 1000) / 10;
            const color = LB_CAT_COLORS[it.category] || '#64748B';
            const active = lbItemFilter?.key === it.key;
            const split = it.lost_qty > 0
                ? ` (${pomecQty(it.lost_qty)} ${IS_EN ? 'lost' : 'hilang'} · ${pomecQty(it.breakage_qty)} ${IS_EN ? 'breakage' : 'pecah'})`
                : '';
            return `<button type="button" data-lb-top-item="${escapeHtml(it.key)}" data-lb-top-label="${escapeHtml(it.item_name)}" aria-pressed="${active ? 'true' : 'false'}"
                title="${escapeHtml(IS_EN ? `Show reports for ${it.item_name}` : `Lihat laporan untuk ${it.item_name}`)}"
                class="group w-full text-left rounded-xl px-2.5 py-2 -mx-2.5 space-y-1 transition cursor-pointer ${active ? 'bg-teal/10 ring-1 ring-teal/30' : 'hover:bg-slate-50 dark:hover:bg-white/5'}">
                <div class="flex flex-wrap items-baseline justify-between gap-2 text-xs">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="inline-flex items-center justify-center w-5 h-5 rounded-md ${active ? 'bg-teal text-white' : 'bg-slate-100 text-navy'} text-[10px] font-bold font-mono-num shrink-0">#${idx + 1}</span>
                        <span class="font-semibold text-navy group-hover:text-teal truncate transition">${escapeHtml(it.item_name)}</span>
                        ${it.item_code ? `<span class="font-mono-num text-[10px] text-teal shrink-0">${escapeHtml(it.item_code)}</span>` : ''}
                        <span class="px-1.5 py-0.5 rounded-md bg-slate-100 text-[10px] font-semibold text-slate-500 shrink-0">${escapeHtml(lbCatLabel(it.category))}</span>
                    </div>
                    <div class="flex items-baseline gap-2.5 font-mono-num whitespace-nowrap ml-auto">
                        <span class="font-bold text-navy">${isQty ? `${pomecQty(it.qty)} pcs` : lbFmtRp(it.total_value)}</span>
                        <span class="text-[11px] text-slate-500">${isQty ? lbFmtRp(it.total_value) : `${pomecQty(it.qty)} pcs`}${split}</span>
                        <span class="text-[11px] font-semibold text-teal">${pomecQty(sharePct)}%</span>
                        <span class="text-slate-300 group-hover:text-teal transition" aria-hidden="true">&rarr;</span>
                    </div>
                </div>
                <div class="h-1.5 w-full rounded-full bg-slate-100 overflow-hidden">
                    <div class="h-full rounded-full transition-all" style="width:${barPct}%;background-color:${color}"></div>
                </div>
            </button>`;
        }).join('');
    }

    function lbBuildExportParams(periodValue) {
        const params = new URLSearchParams();
        if (periodValue) params.set('period', periodValue);
        if (lbCategory && !['all', 'compare'].includes(lbCategory)) params.set('category', lbCategory);
        if (lbDept) params.set('department', lbDept);
        if (lbChartStatus !== 'all') params.set('status_scope', lbChartStatus);
        if (lbIncidentType !== 'all') params.set('incident_type', lbIncidentType);
        return params;
    }

    function setLostBreakageExport() {
        const effectivePeriodMonth = lbCategory === 'compare' ? (lbCmpA || '') : lbMonth;
        const { previewUrl, downloadUrl, label } = lbBuildPdfUrls(effectivePeriodMonth);
        const excelBase = lbRoot?.dataset.exportExcel || '/lost-breakage/export/excel';
        const excelPeriodLink = document.getElementById('lb-export-excel-period');
        const excelYearLink = document.getElementById('lb-export-excel-year');
        const periodBtn = document.getElementById('lb-export-pdf-period');
        const yearBtn = document.getElementById('lb-export-pdf-year');

        if (excelPeriodLink) {
            excelPeriodLink.classList.toggle('hidden', !effectivePeriodMonth);
            if (effectivePeriodMonth) {
                const q = lbBuildExportParams(effectivePeriodMonth).toString();
                excelPeriodLink.href = q ? `${excelBase}?${q}` : excelBase;
                excelPeriodLink.textContent = `Excel · ${pomecMonthName(effectivePeriodMonth)}`;
            }
        }
        if (excelYearLink) {
            const q = lbBuildExportParams(lbYear).toString();
            excelYearLink.href = q ? `${excelBase}?${q}` : excelBase;
            excelYearLink.textContent = `Excel · ${IS_EN ? 'Year' : 'Tahun'} ${lbYear}`;
        }
        if (periodBtn) {
            periodBtn.classList.toggle('hidden', !effectivePeriodMonth);
            if (effectivePeriodMonth) {
                periodBtn.textContent = `PDF · ${pomecMonthName(effectivePeriodMonth)}`;
                periodBtn.onclick = () => {
                    periodBtn.closest('details').open = false;
                    window.openLostBreakagePdfPreview?.(previewUrl, downloadUrl, label);
                };
            }
        }
        if (yearBtn) {
            const base = lbRoot?.dataset.exportPdf || '/lost-breakage/export/pdf';
            const yrParams = lbBuildExportParams(lbYear);
            const q = yrParams.toString();
            const yrDl = q ? `${base}?${q}` : base;
            yrParams.set('mode', 'preview');
            const yrPrev = `${base}?${yrParams.toString()}`;
            const yrLabel = [
                `${IS_EN ? 'Year' : 'Tahun'} ${lbYear}`,
                !['all', 'compare'].includes(lbCategory) ? lbCatLabel(lbCategory) : '',
                lbDept || '',
            ].filter(Boolean).join(' · ');
            yearBtn.textContent = `PDF · ${IS_EN ? 'Year' : 'Tahun'} ${lbYear}`;
            yearBtn.onclick = () => {
                yearBtn.closest('details').open = false;
                window.openLostBreakagePdfPreview?.(yrPrev, yrDl, yrLabel);
            };
        }
    }

    function lbBuildPdfUrls(periodOverride = null) {
        const base = lbRoot?.dataset.exportPdf || '/lost-breakage/export/pdf';
        const activeMonth = periodOverride !== null ? periodOverride : lbMonth;
        const pdfPeriod = activeMonth || lbYear;
        const params = lbBuildExportParams(pdfPeriod);
        const q = params.toString();
        const downloadUrl = q ? `${base}?${q}` : base;
        const previewParams = new URLSearchParams(params);
        previewParams.set('mode', 'preview');
        const previewUrl = `${base}?${previewParams.toString()}`;
        const labelParts = [
            activeMonth ? pomecMonthName(activeMonth) : (IS_EN ? `Year ${lbYear}` : `Tahun ${lbYear}`),
            !['all', 'compare'].includes(lbCategory) ? lbCatLabel(lbCategory) : '',
            lbDept || '',
        ].filter(Boolean);
        return { previewUrl, downloadUrl, label: labelParts.join(' · ') };
    }

    function renderLostBreakageRecords(rows) {
        lbRecordsTable ??= createDataTable({
            tableId: 'lb-records-table',
            pagerId: 'lb-records-pagination',
            pageSize: 10,
            pageSizeOptions: [10, 25, 50],
            sorting: [{ id: 'reading_date', desc: true }],
            empty: () => (IS_EN ? 'No HOD-approved Lost & Breakage records for this filter yet.' : 'Belum ada data Lost & Breakage yang di-ACC HOD untuk filter ini.'),
            columns: [
                { id: 'record_code', header: () => (IS_EN ? 'ID' : 'ID Laporan'), accessor: (r) => r.record_code || '', tdClass: 'font-mono-num text-[11px] text-teal whitespace-nowrap', cell: (r) => escapeHtml(r.record_code || '-') },
                { id: 'reading_date', header: () => 'Date', accessor: (r) => r.reading_date, tdClass: 'font-mono-num text-slate-600 whitespace-nowrap', cell: (r) => escapeHtml(formatWitaDateLabel(r.reading_date, IS_EN)) },
                { id: 'department_name', header: () => 'Department', accessor: (r) => r.department_name || '', tdClass: 'whitespace-nowrap font-semibold text-navy', cell: (r) => escapeHtml(r.department_name || '-') },
                { id: 'location', header: () => 'Location', accessor: (r) => r.location || '', tdClass: 'whitespace-nowrap text-slate-600', cell: (r) => escapeHtml(r.location || '-') },
                { id: 'item_code', header: () => 'Item Code', accessor: (r) => r.item_code || '', tdClass: 'font-mono-num text-[11px] text-navy whitespace-nowrap', cell: (r) => escapeHtml(r.item_code || '-') },
                { id: 'item_name', header: () => 'Item Description', accessor: (r) => r.item_name || '', tdClass: 'min-w-[160px]', cell: (r) => `<span class="font-semibold text-navy">${escapeHtml(r.item_name || '-')}</span>` },
                { id: 'category', header: () => 'Category', accessor: (r) => r.category || '', tdClass: 'whitespace-nowrap text-slate-600', cell: (r) => escapeHtml(lbCatLabel(r.category)) },
                {
                    id: 'incident_type',
                    header: () => (IS_EN ? 'Type' : 'Jenis'),
                    accessor: (r) => r.incident_type || 'breakage',
                    tdClass: 'whitespace-nowrap',
                    cell: (r) => (r.incident_type === 'lost'
                        ? `<span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-50 text-crimson-dark">${IS_EN ? 'Lost' : 'Hilang'}</span>`
                        : `<span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600">${IS_EN ? 'Breakage' : 'Pecah'}</span>`),
                },
                { id: 'qty', header: 'Qty', accessor: (r) => r.qty, align: 'right', tdClass: 'font-mono-num text-navy font-bold whitespace-nowrap', cell: (r) => pomecQty(r.qty) },
                { id: 'unit_price', header: () => 'Unit Cost', accessor: (r) => r.unit_price, align: 'right', tdClass: 'font-mono-num text-slate-600 whitespace-nowrap', cell: (r) => lbFmtRp(r.unit_price) },
                { id: 'total_value', header: () => 'Breakage Value', accessor: (r) => r.total_value, align: 'right', tdClass: 'font-mono-num text-navy font-semibold whitespace-nowrap', cell: (r) => lbFmtRp(r.total_value) },
                { id: 'cause', header: 'Cause', accessor: (r) => r.cause || '', tdClass: 'whitespace-nowrap text-slate-600', cell: (r) => escapeHtml(r.cause || '-') },
                { id: 'lb_by', header: () => 'L & B By', accessor: (r) => r.lb_by || '', tdClass: 'whitespace-nowrap text-slate-600', cell: (r) => escapeHtml(r.lb_by || '-') },
                { id: 'reported_by', header: () => 'Reported By', accessor: (r) => r.reported_by || '', tdClass: 'whitespace-nowrap text-slate-600', cell: (r) => escapeHtml(r.reported_by || '-') },
                { id: 'verified_by', header: () => 'Verified By', accessor: (r) => r.verified_by || '', tdClass: 'whitespace-nowrap text-slate-600', cell: (r) => escapeHtml(r.verified_by || '-') },
                { id: 'action', header: 'Action', accessor: (r) => r.action || '', tdClass: 'whitespace-nowrap text-slate-600', cell: (r) => escapeHtml(r.action || '-') },
                { id: 'remarks', header: 'Remarks', accessor: (r) => r.remarks || '', tdClass: 'min-w-[180px] max-w-[260px] text-slate-500', cell: (r) => `<div class="truncate" title="${escapeHtml(r.remarks || '')}">${escapeHtml(r.remarks || '-')}</div>` },
                {
                    id: 'status',
                    header: 'Status',
                    accessor: (r) => POMEC_STATUS_ORDER[r.status] ?? 9,
                    tdClass: 'whitespace-nowrap',
                    cell: (r) => {
                        const report = lbReportOf(lbSummaryOf(r.lost_breakage_report_id));
                        if (!report) return pomecStatusBadge(r.status);
                        const hint = canReviewReport(report) || canApproveReport(report)
                            ? (IS_EN ? 'Click to review report' : 'Klik untuk memeriksa laporan')
                            : (IS_EN ? 'Click to view report' : 'Klik untuk melihat laporan');
                        return `<button type="button" data-lb-open-report="${Number(report.id)}" title="${escapeHtml(hint)}" class="inline-flex cursor-pointer hover:opacity-80 transition">${pomecStatusBadge(r.status)}</button>`;
                    },
                },
                {
                    id: 'actions',
                    header: '',
                    align: 'right',
                    tdClass: 'whitespace-nowrap',
                    cell: (r) => `<button type="button" data-lb-row-pdf="${Number(r.id)}" data-label="${escapeHtml(r.record_code || formatWitaDateLabel(r.reading_date, IS_EN))}" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-navy hover:text-white text-navy text-[11px] font-semibold transition cursor-pointer">PDF</button>`,
                },
            ],
        });
        if (!lbRecordsTable) return;
        const hodRows = rows.filter(lbIsHodApproved);
        let displayRows = hodRows;
        if (lbItemFilter) {
            const matched = hodRows.filter((r) => lbItemKeyOf(r) === lbItemFilter.key);
            if (matched.length) {
                displayRows = matched;
            } else {
                lbItemFilter = null;
            }
        }
        const recTitle = document.getElementById('lb-records-title');
        if (recTitle) {
            const scope = lbItemFilter
                ? lbItemFilter.label
                : (lbCategory === 'all' ? (IS_EN ? 'All categories' : 'Semua kategori') : lbCatLabel(lbCategory));
            const periodText = lbMonth ? pomecMonthName(lbMonth) : `${IS_EN ? 'Year' : 'Tahun'} ${lbYear}`;
            recTitle.textContent = `${IS_EN ? 'Item Details' : 'Rincian Data'} · ${scope} · ${periodText}`;
        }
        const chipEl = document.getElementById('lb-records-item-chip');
        if (chipEl) {
            chipEl.classList.toggle('hidden', !lbItemFilter);
            chipEl.innerHTML = lbItemFilter
                ? `<button type="button" data-lb-clear-item class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-teal/10 border border-teal/25 text-teal hover:bg-teal hover:text-white text-xs font-semibold transition cursor-pointer">
                    <span>${IS_EN ? 'Item' : 'Item'}: ${escapeHtml(lbItemFilter.label)}</span>
                    <span aria-hidden="true">&times;</span>
                </button>`
                : '';
        }
        const key = `${lbCategory}|${lbYear}|${lbMonth}|${lbDept}|${lbChartStatus}|${lbIncidentType}|${lbItemFilter?.key || ''}`;
        lbRecordsTable.setData(displayRows, { resetPage: key !== lbRecordsKey });
        lbRecordsKey = key;
    }

    function renderLostBreakageReports() {
        const canDelete = lbRoot?.dataset.canDelete === '1';
        lbReportsTable ??= createDataTable({
            tableId: 'lb-reports-table',
            pagerId: 'lb-reports-pagination',
            pageSize: 6,
            pageSizeOptions: [6, 12, 24],
            sorting: [{ id: 'uploaded', desc: true }],
            empty: () => (IS_EN ? 'No reports with this status.' : 'Belum ada laporan dengan status ini.'),
            columns: [
                {
                    id: 'report',
                    header: () => (IS_EN ? 'Report' : 'Laporan'),
                    accessor: (l) => l.report_code,
                    cell: (l) => `<div class="font-semibold text-navy font-mono-num">${escapeHtml(lbReportOf(l)?.report_code || l.department_report_code || l.report_code)}</div>
                        <div class="text-[11px] text-slate-500 truncate max-w-[260px]">${escapeHtml(l.report_code)} · ${escapeHtml(l.source_type === 'manual' ? (IS_EN ? 'Manual entry' : 'Input manual') : (l.original_filename || '-'))}</div>`,
                },
                {
                    id: 'period',
                    header: () => (IS_EN ? 'Period' : 'Periode'),
                    accessor: (l) => l.first_date || l.period_month,
                    tdClass: 'font-mono-num text-slate-600 whitespace-nowrap',
                    cell: (l) => {
                        if (!l.first_date) return escapeHtml(pomecMonthName(l.period_month));
                        const range = l.first_date === l.last_date
                            ? formatWitaDateLabel(l.last_date, IS_EN)
                            : (l.first_date.slice(0, 7) === l.last_date.slice(0, 7)
                                ? `${Number(l.first_date.slice(8))}–${formatWitaDateLabel(l.last_date, IS_EN)}`
                                : `${formatWitaDateLabel(l.first_date, IS_EN)} – ${formatWitaDateLabel(l.last_date, IS_EN)}`);
                        return `${escapeHtml(range)}<div class="text-[10px] text-slate-400">${l.items_count} ${IS_EN ? 'incidents' : 'kejadian'}</div>`;
                    },
                },
                {
                    id: 'total',
                    header: () => 'Total',
                    accessor: (l) => Number(l.total_value || 0),
                    align: 'right',
                    tdClass: 'font-mono-num whitespace-nowrap',
                    cell: (l) => `<span class="font-semibold text-navy">${pomecQty(l.total_qty)} pcs</span><div class="text-[10px] text-slate-500">${lbFmtRp(l.total_value)}</div>`,
                },
                {
                    id: 'uploaded',
                    header: () => (IS_EN ? 'Submitted by (WITA)' : 'Dikirim oleh (WITA)'),
                    accessor: (l) => l.imported_at || l.created_at || '',
                    cell: (l) => `<div class="text-navy">${escapeHtml(l.importer_name || '-')}</div><div class="text-[10px] font-mono-num text-slate-400">${escapeHtml(formatWita(l.imported_at || l.created_at, true))}</div>`,
                },
                {
                    id: 'status',
                    header: 'Status',
                    accessor: (l) => POMEC_STATUS_ORDER[l.status] ?? 9,
                    tdClass: 'whitespace-nowrap',
                    cell: (l) => pomecStatusBadge(l.status) + (l.status === 'returned' && l.review_note ? `<div class="mt-1 text-[10px] text-crimson-dark max-w-[220px] truncate" title="${escapeHtml(l.review_note)}">${escapeHtml(l.review_note)}</div>` : ''),
                },
                {
                    id: 'actions',
                    header: () => (IS_EN ? 'Action' : 'Aksi'),
                    align: 'right',
                    tdClass: 'whitespace-nowrap',
                    cell: (l) => {
                        const report = lbReportOf(l);
                        const open = report ? `<button type="button" data-lb-open-report="${Number(report.id)}" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-navy hover:text-white text-navy text-xs font-semibold transition cursor-pointer">${canReviewReport(report) || canApproveReport(report) ? T.review : T.view}</button>` : '';
                        const del = canDelete ? `<button type="button" data-lb-delete="${Number(l.id)}" class="ml-1 px-2.5 py-1.5 rounded-xl text-slate-400 hover:text-crimson-dark hover:bg-rose-50 text-xs font-semibold transition cursor-pointer disabled:opacity-50">${IS_EN ? 'Delete' : 'Hapus'}</button>` : '';
                        return open + del;
                    },
                },
            ],
        });
        if (!lbReportsTable) return;
        document.querySelectorAll('[data-lb-status]').forEach((btn) => {
            const key = btn.dataset.lbStatus;
            btn.setAttribute('aria-pressed', key === lbStatus ? 'true' : 'false');
            const count = key === 'all' ? LB_REPORTS.length : LB_REPORTS.filter((l) => l.status === key).length;
            const span = btn.querySelector('[data-count]');
            if (span) span.textContent = count || '';
        });
        const countEl = document.getElementById('lb-batch-count');
        if (countEl) countEl.textContent = LB_REPORTS.length ? `(${LB_REPORTS.length})` : '';
        lbReportsTable.setData(LB_REPORTS.filter((l) => lbStatus === 'all' || l.status === lbStatus));
    }

    function lbCompareBase() {
        const yr = lbYearRecords().filter((r) => lbMatchesGlobalFilters(r) && lbIsHodApproved(r));
        return lbDept ? yr.filter((r) => r.department_name === lbDept) : yr;
    }

    function lbDaysCount(rows) {
        return new Set(rows.map((r) => r.reading_date).filter(Boolean)).size;
    }

    function lbSumByDay(rows, key) {
        const out = {};
        rows.forEach((r) => {
            const d = Number(String(r.reading_date || '').slice(8));
            if (d > 0) out[d] = (out[d] || 0) + Number(r[key] || 0);
        });
        return out;
    }

    function renderLostBreakageCompare(months) {
        const allMonths = lbAllMonthsOfYear(lbYear);
        if (!allMonths.includes(lbCmpA)) {
            lbCmpA = months.includes(lbMonth) ? lbMonth : (months[0] || allMonths[allMonths.length - 1]);
        }
        if (!allMonths.includes(lbCmpB) || lbCmpB === lbCmpA) {
            const prev = lbCmpA ? pomecPrevMonth(lbCmpA) : '';
            lbCmpB = (prev && allMonths.includes(prev))
                ? prev
                : (months.find((m) => m !== lbCmpA) || allMonths.find((m) => m !== lbCmpA) || '');
        }
        const optHtml = allMonths
            .map((m) => `<option value="${escapeHtml(m)}">${escapeHtml(lbMonthOnlyName(m))}</option>`)
            .join('');
        const cmpASel = document.getElementById('lb-cmp-a');
        const cmpBSel = document.getElementById('lb-cmp-b');
        if (cmpASel) {
            cmpASel.innerHTML = optHtml;
            cmpASel.value = lbCmpA;
        }
        if (cmpBSel) {
            cmpBSel.innerHTML = optHtml;
            cmpBSel.value = lbCmpB;
        }

        const nameA = pomecMonthName(lbCmpA);
        const nameB = pomecMonthName(lbCmpB);
        const headA = document.getElementById('lb-cmp-head-a');
        const headB = document.getElementById('lb-cmp-head-b');
        if (headA) headA.textContent = nameA;
        if (headB) headB.textContent = nameB;

        const baseRows = lbCompareBase();
        const a = lbCmpA ? baseRows.filter((r) => pomecMonthOf(r) === lbCmpA) : [];
        const b = lbCmpB ? baseRows.filter((r) => pomecMonthOf(r) === lbCmpB) : [];
        const daysA = lbDaysCount(a);
        const daysB = lbDaysCount(b);
        const isQty = lbMetric === 'qty';
        const metricKey = isQty ? 'qty' : 'total_value';
        const sumKey = (rows, k) => rows.reduce((s, r) => s + Number(r[k] || 0), 0);
        const perDay = (rows, days, k) => (days ? sumKey(rows, k) / days : 0);
        const fmtMetric = (v) => (isQty ? `${pomecQty(v)} pcs` : lbFmtRp(v));
        const dayText = IS_EN ? 'day' : 'hari';

        const kpi = (label, value, hint, tone = 'text-navy') => `<div>
            <dt class="text-[11px] text-slate-500">${label}</dt>
            <dd class="text-xl font-heading font-extrabold font-mono-num ${tone}">${value}</dd>
            <dd class="text-[11px] text-slate-500">${hint}</dd>
        </div>`;
        const hintOf = (rows, days) => (days
            ? `${IS_EN ? 'Avg' : 'Rata-rata'} ${fmtMetric(perDay(rows, days, metricKey))}/${dayText} · ${days} ${dayText}`
            : (IS_EN ? 'No data' : 'Belum ada data'));
        const change = (daysA && daysB)
            ? pomecChange(perDay(a, daysA, metricKey), perDay(b, daysB, metricKey), lbCmpB || '2000-01')
            : { text: '', tone: '' };
        const kpisEl = document.getElementById('lb-cmp-kpis');
        if (kpisEl) {
            kpisEl.innerHTML = [
                kpi(`Lost &amp; Breakage · ${escapeHtml(nameA)}`, daysA ? fmtMetric(sumKey(a, metricKey)) : '-', hintOf(a, daysA)),
                kpi(`Lost &amp; Breakage · ${escapeHtml(nameB)}`, daysB ? fmtMetric(sumKey(b, metricKey)) : '-', hintOf(b, daysB)),
                kpi(IS_EN ? 'Change per day' : 'Perubahan per hari', escapeHtml(change.text || '-'), isQty ? `Pcs ${IS_EN ? 'per recorded day' : 'per hari tercatat'}` : `IDR ${IS_EN ? 'per recorded day' : 'per hari tercatat'}`, change.tone || 'text-slate-400'),
            ].join('');
        }

        const catKeys = Object.keys(LB_CATEGORIES);
        const pctText = (c) => escapeHtml(c.text.replace(/ vs .*/, '') || '-');
        const cmpCell = (rows, days) => (days
            ? `<div><span class="font-semibold text-navy">${lbFmtRp(sumKey(rows, 'total_value'))}</span> <span class="text-slate-400">(${pomecQty(sumKey(rows, 'qty'))} pcs)</span></div><div class="text-[11px] text-slate-500">${lbFmtRp(perDay(rows, days, 'total_value'))}/${dayText} · ${pomecQty(perDay(rows, days, 'qty'))} pcs/${dayText}</div>`
            : '<span class="text-slate-300">—</span>');
        const cmpRow = (label, color, rowsA, rowsB, bold = false) => {
            const valChg = (daysA && daysB)
                ? pomecChange(perDay(rowsA, daysA, 'total_value'), perDay(rowsB, daysB, 'total_value'), lbCmpB || '2000-01')
                : { text: '', tone: '' };
            const qtyChg = (daysA && daysB)
                ? pomecChange(perDay(rowsA, daysA, 'qty'), perDay(rowsB, daysB, 'qty'), lbCmpB || '2000-01')
                : { text: '', tone: '' };
            return `<tr class="${bold ? 'bg-slate-50/70 dark:bg-white/[0.02]' : ''}">
                <td class="py-3 px-5 ${bold ? 'font-bold' : 'font-semibold'} text-navy whitespace-nowrap"><span class="inline-flex items-center gap-2">${color ? `<span class="w-2 h-2 rounded-full" style="background-color:${color}" aria-hidden="true"></span>` : ''}${escapeHtml(label)}</span></td>
                <td class="py-3 px-5 text-right font-mono-num">${cmpCell(rowsA, daysA)}</td>
                <td class="py-3 px-5 text-right font-mono-num">${cmpCell(rowsB, daysB)}</td>
                <td class="py-3 px-5 text-right font-mono-num"><div class="font-semibold ${valChg.tone}">${pctText(valChg)} <span class="font-normal text-[11px] text-slate-500">IDR/${dayText}</span></div><div class="font-semibold ${qtyChg.tone}">${pctText(qtyChg)} <span class="font-normal text-[11px] text-slate-500">pcs/${dayText}</span></div></td>
            </tr>`;
        };
        const rowsEl = document.getElementById('lb-cmp-rows');
        if (rowsEl) {
            rowsEl.innerHTML = catKeys.map((k) => cmpRow(lbCatLabel(k), LB_CAT_COLORS[k] || '#64748B', a.filter((r) => r.category === k), b.filter((r) => r.category === k))).join('')
                + cmpRow('Total', null, a, b, true);
        }

        const cmpChartLabel = document.getElementById('lb-cmp-chart-label');
        if (cmpChartLabel) {
            cmpChartLabel.textContent = isQty
                ? (IS_EN ? 'Average Qty (Pcs) per recorded day by category' : 'Rata-rata Qty (Pcs) per hari per kategori')
                : (IS_EN ? 'Average Breakage Value (IDR) per recorded day by category' : 'Rata-rata Breakage Value (IDR) per hari per kategori');
        }

        const canvas = document.getElementById('lb-cmp-chart');
        if (canvas) {
            const hasLbCmp = daysA > 0 || daysB > 0;
            setChartEmpty(canvas, !hasLbCmp, IS_EN ? 'No Lost & Breakage data to compare yet.' : 'Belum ada data Lost & Breakage untuk dibandingkan.');
            if (hasLbCmp) {
                destroyChart(canvas);
                makeChart(canvas, {
                type: 'bar',
                data: {
                    labels: catKeys.map(lbCatLabel),
                    datasets: [
                        { label: nameA, data: catKeys.map((k) => (daysA ? Number(perDay(a.filter((r) => r.category === k), daysA, metricKey).toFixed(2)) : null)), backgroundColor: isDarkTheme() ? '#38BDF8' : '#1E6B7B', maxBarThickness: 56, borderWidth: 0 },
                        { label: nameB, data: catKeys.map((k) => (daysB ? Number(perDay(b.filter((r) => r.category === k), daysB, metricKey).toFixed(2)) : null)), backgroundColor: '#94A3B8', maxBarThickness: 56, borderWidth: 0 },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    layout: { padding: { top: 6, right: 10 } },
                    onHover: (e, els) => { e.native.target.style.cursor = els.length ? 'pointer' : 'default'; },
                    onClick: (e, els) => {
                        const hit = els[0];
                        if (!hit) return;
                        const targetMonth = hit.datasetIndex === 0 ? lbCmpA : lbCmpB;
                        if (!targetMonth) return;
                        lbMonth = targetMonth;
                        lbCategory = catKeys[hit.index] || 'all';
                        lbView = 'day';
                        renderLostBreakage();
                    },
                    plugins: {
                        legend: { position: 'top', align: 'end', labels: { boxWidth: 8, boxHeight: 8, usePointStyle: true, font: { size: 11, weight: '600' } } },
                        tooltip: { callbacks: { label: (item) => `${item.dataset.label}: ${fmtMetric(item.raw)}/${dayText}` } },
                    },
                    scales: {
                        x: { grid: { display: false }, border: { display: false }, ticks: { font: { size: 11, weight: '600' } } },
                        y: {
                            beginAtZero: true,
                            grace: '10%',
                            grid: { color: chartGridColor() },
                            border: { display: false },
                            title: { display: true, text: isQty ? 'Pcs' : 'IDR', font: { size: 10, weight: '600' } },
                            ticks: { font: { size: 10 }, callback: (v) => (isQty ? pomecQty(v) : `Rp ${lbCompact.format(v)}`) },
                        },
                    },
                },
            });
            }
        }

        renderLostBreakageCompareSummary(nameA, nameB, a, b, daysA, daysB);
        renderLostBreakageCompareTrends(nameA, nameB);
    }

    function renderLostBreakageCompareSummary(nameA, nameB, a, b, daysA, daysB) {
        const box = document.getElementById('lb-cmp-summary');
        if (!box) return;
        if (!daysA) {
            box.textContent = IS_EN ? `No data in ${nameA} to compare with yet.` : `Belum ada data di ${nameA} untuk dibandingkan.`;
            return;
        }
        if (!daysB) {
            box.textContent = lbCmpB
                ? (IS_EN ? `No data in ${nameB} to compare with yet.` : `Belum ada data di ${nameB} untuk dibandingkan.`)
                : (IS_EN ? 'At least two months of data are needed for comparison. Showing available monthly trend below.' : 'Minimal dua bulan data diperlukan untuk perbandingan langsung. Tren bulanan yang tersedia tetap ditampilkan di bawah.');
            return;
        }
        const isQty = lbMetric === 'qty';
        const metricKey = isQty ? 'qty' : 'total_value';
        const sumKey = (rows) => rows.reduce((s, r) => s + Number(r[metricKey] || 0), 0);
        const perDay = (rows, days) => (days ? sumKey(rows) / days : 0);
        const fmt = (v) => (isQty ? `${pomecQty(v)} pcs` : lbFmtRp(v));
        const sentences = [];
        const diff = perDay(a, daysA) - perDay(b, daysB);
        const base = perDay(b, daysB);
        if (daysA && base) {
            if (diff === 0) {
                sentences.push(IS_EN
                    ? `Compared with ${nameB}, Lost & Breakage per day is unchanged (0%).`
                    : `Dibanding ${nameB}, Lost & Breakage per hari sama (0%).`);
            } else {
                sentences.push(IS_EN
                    ? `Compared with ${nameB}, Lost & Breakage per day is ${diff > 0 ? 'up' : 'down'} ${fmt(Math.abs(diff))} (${pomecQty(Math.round((Math.abs(diff) / base) * 1000) / 10)}%).`
                    : `Dibanding ${nameB}, Lost & Breakage per hari ${diff > 0 ? 'naik' : 'turun'} ${fmt(Math.abs(diff))} (${pomecQty(Math.round((Math.abs(diff) / base) * 1000) / 10)}%).`);
            }
        }
        const changes = Object.keys(LB_CATEGORIES).map((k) => {
            const now = perDay(a.filter((r) => r.category === k), daysA);
            const before = perDay(b.filter((r) => r.category === k), daysB);
            return { k, pct: now && before ? Math.round(((now - before) / before) * 1000) / 10 : null };
        }).filter((c) => c.pct !== null).sort((x, y) => y.pct - x.pct);
        const up = changes.find((c) => c.pct > 0);
        const down = [...changes].reverse().find((c) => c.pct < 0);
        if (up) sentences.push(IS_EN ? `Largest increase: ${lbCatLabel(up.k)} +${pomecQty(up.pct)}% per day.` : `Kenaikan terbesar: ${lbCatLabel(up.k)} +${pomecQty(up.pct)}% per hari.`);
        if (down) sentences.push(IS_EN ? `Largest decrease: ${lbCatLabel(down.k)} ${pomecQty(down.pct)}% per day.` : `Penurunan terbesar: ${lbCatLabel(down.k)} ${pomecQty(down.pct)}% per hari.`);
        const dayA = lbSumByDay(a, metricKey);
        const dayB = lbSumByDay(b, metricKey);
        const widest = Object.keys(dayA).filter((d) => d in dayB)
            .reduce((best, d) => (Math.abs(dayA[d] - dayB[d]) > Math.abs(best ? dayA[best] - dayB[best] : -1) ? d : best), null);
        if (widest) {
            sentences.push(IS_EN
                ? `Widest daily gap: day ${widest} (${fmt(dayA[widest])} vs ${fmt(dayB[widest])}).`
                : `Selisih harian terbesar: tanggal ${widest} (${fmt(dayA[widest])} vs ${fmt(dayB[widest])}).`);
        }
        box.textContent = sentences.join(' ') || (IS_EN ? 'Not enough data to compare.' : 'Data belum cukup untuk dibandingkan.');
    }

    function renderLostBreakageCompareTrends(nameA, nameB) {
        document.querySelectorAll('[data-lb-cmp-group]').forEach((btn) => btn.setAttribute('aria-pressed', btn.dataset.lbCmpGroup === lbCmpGroup ? 'true' : 'false'));
        const baseRows = lbCompareBase();
        const isAll = lbCmpGroup === 'all';
        const isQty = lbMetric === 'qty';
        const metricKey = isQty ? 'qty' : 'total_value';
        const unitLabel = isQty ? 'Pcs' : 'IDR';
        const fmt = (v, short) => (isQty ? `${pomecQty(v)} pcs` : (short ? `Rp ${lbCompact.format(v)}` : lbFmtRp(v)));
        const catKeys = Object.keys(LB_CATEGORIES);
        const label = isAll ? (IS_EN ? 'All categories' : 'Semua kategori') : lbCatLabel(lbCmpGroup);
        let series = isAll
            ? catKeys.map((k) => {
                const rows = baseRows.filter((r) => r.category === k);
                return rows.length ? { label: lbCatLabel(k), rows, key: metricKey, color: LB_CAT_COLORS[k] || '#64748B' } : null;
            }).filter(Boolean)
            : [{ label, rows: baseRows.filter((r) => r.category === lbCmpGroup), key: metricKey, color: LB_CAT_COLORS[lbCmpGroup] || '#0D9488' }];
        if (!series.length) {
            series = [{ label: lbCatLabel('glassware'), rows: [], key: metricKey, color: LB_CAT_COLORS.glassware || '#0D9488' }];
        }

        const monthlyNote = document.getElementById('lb-cmp-monthly-note');
        if (monthlyNote) {
            monthlyNote.textContent = `${label} · ${unitLabel} · A = ${nameA}${lbCmpB ? `, B = ${nameB}` : ''} · ${IS_EN ? 'click a month to make it the first month' : 'klik bulan untuk menjadikannya bulan pertama'}`;
        }
        const monthlyCanvas = document.getElementById('lb-cmp-monthly');
        if (monthlyCanvas) {
            const hasLbMonthly = baseRows.length > 0 && series.some((s) => s.rows.length > 0);
            setChartEmpty(monthlyCanvas, !hasLbMonthly, IS_EN ? 'No monthly Lost & Breakage data yet.' : 'Belum ada data bulanan Lost & Breakage.');
            if (hasLbMonthly) {
                const hl = new Map();
                if (lbCmpA) hl.set(lbCmpA, 'A');
                if (lbCmpB) hl.set(lbCmpB, 'B');
                withLbPomecState(lbCmpA || `${lbYear}-01`, 'month', () => pomecDrawChart(monthlyCanvas, series, {
                    name: `${pomecPeriod('month')}: ${label}`,
                    format: (v, short) => (short ? (isQty ? pomecQty(v) : `Rp ${lbCompact.format(v)}`) : fmt(v)),
                    axis: unitLabel,
                    legend: series.length > 1,
                    free: false,
                    highlight: hl,
                    onPick: (bucket) => {
                        if (!bucket || bucket.key === lbCmpA) return;
                        if (bucket.key === lbCmpB) lbCmpB = lbCmpA;
                        lbCmpA = bucket.key;
                        renderLostBreakage();
                    },
                }));
            }
        }

        const byMonth = (month) => (month
            ? baseRows.filter((r) => pomecMonthOf(r) === month && (isAll || r.category === lbCmpGroup))
            : []);
        const daysIn = (month) => {
            const [y, m] = (month || '2000-01').split('-').map(Number);
            return new Date(y, m, 0).getDate();
        };
        const sumA = lbSumByDay(byMonth(lbCmpA), metricKey);
        const sumB = lbSumByDay(byMonth(lbCmpB), metricKey);
        const labels = Array.from({ length: Math.max(daysIn(lbCmpA), daysIn(lbCmpB)) }, (_, i) => i + 1);
        const data = (s) => labels.map((d) => (d in s ? Number(Number(s[d]).toFixed(2)) : null));
        const dailyNote = document.getElementById('lb-cmp-daily-note');
        if (dailyNote) {
            dailyNote.textContent = `${label} · ${unitLabel} · ${IS_EN ? 'bars' : 'batang'}: ${nameA}${lbCmpB ? `, ${IS_EN ? 'line' : 'garis'}: ${nameB}` : ''}`;
        }
        const muted = isDarkTheme() ? '#CBD5E1' : '#64748B';
        const dailyCanvas = document.getElementById('lb-cmp-daily');
        if (dailyCanvas) {
            const hasLbDaily = Object.keys(sumA).length > 0 || Object.keys(sumB).length > 0;
            setChartEmpty(dailyCanvas, !hasLbDaily, IS_EN ? 'No daily Lost & Breakage data to compare yet.' : 'Belum ada data harian Lost & Breakage untuk dibandingkan.');
            if (hasLbDaily) {
                destroyChart(dailyCanvas);
                const datasets = [
                    { label: nameA, data: data(sumA), backgroundColor: isAll ? '#1E6B7B' : (LB_CAT_COLORS[lbCmpGroup] || '#0D9488'), maxBarThickness: 22, borderWidth: 0 },
                ];
                if (lbCmpB) {
                    datasets.push({ type: 'line', label: nameB, data: data(sumB), borderColor: muted, backgroundColor: muted, borderWidth: 2, pointRadius: 2, pointHoverRadius: 4, tension: 0.3, spanGaps: true, order: -1 });
                }
                makeChart(dailyCanvas, {
                type: 'bar',
                data: { labels, datasets },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    layout: { padding: { top: 6, right: 10 } },
                    onHover: (e, els) => { e.native.target.style.cursor = els.length ? 'pointer' : 'default'; },
                    onClick: (e, els, chart) => {
                        const hit = chart.getElementsAtEventForMode(e, 'nearest', { intersect: true }, false)[0] || els[0];
                        if (!hit) return;
                        const dayNum = labels[hit.index];
                        const targetMonth = hit.datasetIndex === 1 && lbCmpB ? lbCmpB : lbCmpA;
                        if (!targetMonth || !dayNum) return;
                        const isoDate = `${targetMonth}-${String(dayNum).padStart(2, '0')}`;
                        lbOpenReportForDate(isoDate, byMonth(targetMonth));
                    },
                    plugins: {
                        legend: { position: 'top', align: 'end', labels: { boxWidth: 8, boxHeight: 8, usePointStyle: true, font: { size: 11, weight: '600' }, sort: (x, y) => x.datasetIndex - y.datasetIndex } },
                        tooltip: {
                            footerColor: '#CBD5E1',
                            callbacks: {
                                title: (items) => (items.length ? `${IS_EN ? 'Day' : 'Tanggal'} ${items[0].label}` : ''),
                                label: (item) => `${item.dataset.label}: ${item.raw === null ? '-' : fmt(item.raw)}`,
                                footer: (items) => {
                                    const [valA, valB] = [items.find((i) => i.datasetIndex === 0)?.raw, items.find((i) => i.datasetIndex === 1)?.raw];
                                    if (valA == null || valB == null || !valB) return '';
                                    const diff = valA - valB;
                                    const rate = Math.round((diff / valB) * 1000) / 10;
                                    return `${IS_EN ? 'Difference' : 'Selisih'}: ${diff > 0 ? '+' : diff < 0 ? '−' : ''}${fmt(Math.abs(diff))} (${rate > 0 ? '▲' : rate < 0 ? '▼' : '='} ${pomecQty(Math.abs(rate))}%)`;
                                },
                            },
                        },
                    },
                    scales: {
                        x: { grid: { display: false }, border: { display: false }, ticks: { font: { size: 10 }, maxRotation: 0, autoSkipPadding: 8 } },
                        y: {
                            beginAtZero: true,
                            grace: '10%',
                            grid: { color: chartGridColor() },
                            border: { display: false },
                            title: { display: true, text: unitLabel, font: { size: 10, weight: '600' } },
                            ticks: { font: { size: 10 }, callback: (v) => (isQty ? pomecQty(v) : `Rp ${lbCompact.format(v)}`) },
                        },
                    },
                },
            });
            }
        }
    }

    function renderLostBreakage() {
        if (!lbRoot) return;
        LB_RECORDS = LB_RECORDS.map(lbNormalize);

        if (!lbYear) {
            lbYear = LB_RECORDS.reduce((max, r) => {
                const y = String(r.reading_date || '').slice(0, 4);
                return /^\d{4}$/.test(y) && y > max ? y : max;
            }, '') || String(new Date().getFullYear());
        }

        const months = lbMonths(lbYear);
        const allMonths = lbAllMonthsOfYear(lbYear);
        if (!lbMonthInitialized) {
            lbMonth = months[0] || '';
            lbMonthInitialized = true;
        }
        if (lbMonth && !allMonths.includes(lbMonth)) {
            lbMonth = '';
        }

        const yearSel = document.getElementById('lb-year-filter');
        if (yearSel) {
            yearSel.innerHTML = lbYears().map((y) => `<option value="${escapeHtml(y)}">${escapeHtml(y)}</option>`).join('');
            yearSel.value = lbYear;
        }

        const isCompare = lbCategory === 'compare';
        const isControl = lbCategory === 'control';
        document.querySelectorAll('[data-lb-category]').forEach((btn) => {
            btn.setAttribute('aria-pressed', btn.dataset.lbCategory === lbCategory ? 'true' : 'false');
        });
        showModuleControl(lbRoot, isControl);

        document.querySelectorAll('[data-lb-period]').forEach((el) => el.classList.toggle('hidden', isCompare));
        document.querySelectorAll('[data-lb-compare]').forEach((el) => el.classList.toggle('hidden', !isCompare));
        document.getElementById('lb-kpis')?.classList.toggle('hidden', isCompare || isControl);
        document.getElementById('lb-main')?.classList.toggle('hidden', isCompare || isControl);
        document.getElementById('lb-compare-view')?.classList.toggle('hidden', !isCompare);

        const effectiveView = !lbMonth ? 'month' : lbView;
        document.querySelectorAll('[data-lb-view]').forEach((btn) => {
            btn.setAttribute('aria-pressed', btn.dataset.lbView === effectiveView ? 'true' : 'false');
        });
        document.querySelectorAll('[data-lb-metric]').forEach((btn) => {
            btn.setAttribute('aria-pressed', btn.dataset.lbMetric === lbMetric ? 'true' : 'false');
        });
        document.querySelectorAll('[data-lb-chart]').forEach((btn) => {
            btn.setAttribute('aria-pressed', btn.dataset.lbChart === pomecChartType ? 'true' : 'false');
        });
        document.querySelectorAll('[data-lb-stack]').forEach((btn) => {
            btn.setAttribute('aria-pressed', (btn.dataset.lbStack === 'stack') === pomecStacked ? 'true' : 'false');
            btn.disabled = ['line', 'pie', 'doughnut'].includes(pomecChartType);
        });

        const monthSel = document.getElementById('lb-month-filter');
        if (monthSel) {
            monthSel.innerHTML = `<option value="">${IS_EN ? 'All months' : 'Semua bulan'}</option>`
                + allMonths.map((m) => `<option value="${escapeHtml(m)}">${escapeHtml(lbMonthOnlyName(m))}</option>`).join('');
            monthSel.value = lbMonth;
        }

        const deptSel = document.getElementById('lb-dept-filter');
        if (deptSel) {
            const depts = lbDepts();
            if (lbDept && !depts.includes(lbDept)) lbDept = '';
            deptSel.innerHTML = `<option value="">${IS_EN ? 'All departments' : 'Semua departemen'}</option>`
                + depts.map((d) => `<option value="${escapeHtml(d)}">${escapeHtml(d)}</option>`).join('');
            deptSel.value = lbDept;
        }
        const typeSel = document.getElementById('lb-type-filter');
        if (typeSel) typeSel.value = lbIncidentType;
        const chartStatusSel = document.getElementById('lb-chart-status-filter');
        if (chartStatusSel) chartStatusSel.value = lbChartStatus;

        renderLostBreakageFreshness();
        renderLostBreakageReports();
        if (isControl) return;
        setLostBreakageExport();
        if (isCompare) {
            renderLostBreakageCompare(months);
            return;
        }

        const filtered = lbFilteredRecords();
        renderLostBreakageKpis(filtered);
        renderLostBreakageTrend(filtered);
        renderLostBreakageShares(filtered);
        renderLostBreakageTopItems(filtered);
        renderLostBreakageRecords(filtered);
    }

    window.applyLostBreakageCommit = function (data) {
        window.showToast(data.message, 'success');
        if (data.replaced_lost_breakage_id) {
            LB_RECORDS = LB_RECORDS.filter((r) => r.lost_breakage_report_id !== data.replaced_lost_breakage_id);
            LB_REPORTS = LB_REPORTS.filter((l) => l.id !== data.replaced_lost_breakage_id);
        }
        if (data.lost_breakage) {
            const status = data.lost_breakage.status || 'submitted';
            LB_REPORTS = [{ ...data.lost_breakage, department_report_id: data.report?.id ?? data.lost_breakage.department_report_id }, ...LB_REPORTS.filter((l) => l.id !== data.lost_breakage.id)];
            LB_RECORDS = [
                ...LB_RECORDS.filter((r) => r.lost_breakage_report_id !== data.lost_breakage.id),
                ...(data.records || []).map((r) => lbNormalize({ ...r, lost_breakage_report_id: data.lost_breakage.id, status, report_code: data.lost_breakage.report_code })),
            ].sort((a, b) => b.reading_date.localeCompare(a.reading_date) || b.id - a.id);
        }
        if (typeof data.period_month === 'string' && /^\d{4}-\d{2}$/.test(data.period_month)) {
            lbYear = data.period_month.slice(0, 4);
            lbMonth = data.period_month;
            lbMonthInitialized = true;
            if (lbCategory === 'compare') lbCategory = 'all';
        }
        if (data.report) upsertReportInState(data.report);
        renderLostBreakage();
        renderDashCalendar?.();
    };

    function syncLostBreakageStatus(report) {
        const summary = LB_REPORTS.find((l) => l.id === report.lost_breakage_report_id);
        if (!summary) return;
        Object.assign(summary, { status: report.status, review_note: report.review_note, department_report_id: report.id });
        LB_RECORDS = LB_RECORDS.map((r) => (r.lost_breakage_report_id === summary.id ? { ...r, status: report.status } : r));
        renderLostBreakage();
    }

    window.lostBreakageReportAction = async function (reportId, action) {
        const rpt = REPORTS_DATA.find((r) => r.id === reportId);
        if (!rpt) return;
        if (['view', 'reupload', 'fix'].includes(action)) {
            window.closeModal('modal-report-detail');
            window.switchWorkspaceTab('lost_breakage');
            const rec = LB_RECORDS.find((r) => r.lost_breakage_report_id === rpt.lost_breakage_report_id);
            if (rec?.reading_date) {
                lbYear = rec.reading_date.slice(0, 4);
                lbMonth = rec.reading_date.slice(0, 7);
                lbMonthInitialized = true;
            }
            if (['compare', 'control'].includes(lbCategory)) lbCategory = 'all';
            renderLostBreakage();
            window.scrollTo({ top: 0 });
            if (action === 'reupload') window.openLostBreakageUpload?.(rpt);
            if (action === 'fix') window.openLostBreakageManualFix?.(rpt);
            return;
        }
        if (action === 'delete' && !window.confirm(IS_EN ? `Delete draft ${rpt.report_code}? Its data is removed.` : `Hapus draft ${rpt.report_code}? Datanya ikut terhapus.`)) return;
        try {
            const res = await fetch(`/reports/${reportId}${action === 'submit' ? '/submit' : ''}`, {
                method: action === 'submit' ? 'POST' : 'DELETE',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
            });
            const data = await res.json();
            if (!res.ok) return window.showToast(extractErrorMessage(data, T.saveFailed), 'error');
            window.showToast(data.message, 'success');
            if (action === 'submit') {
                upsertReportInState(data.report);
                window.openReportDetail(reportId);
            } else {
                removeLostBreakageBatch(data.lost_breakage_report_id, reportId);
                window.closeModal('modal-report-detail');
            }
        } catch {
            window.showToast(T.networkError, 'error');
        }
    };

    function removeLostBreakageBatch(lbId, reportId = null) {
        LB_RECORDS = LB_RECORDS.filter((r) => r.lost_breakage_report_id !== lbId);
        LB_REPORTS = LB_REPORTS.filter((l) => l.id !== lbId);
        if (reportId) REPORTS_DATA = REPORTS_DATA.filter((r) => r.id !== reportId);
        renderReportsTable();
        refreshKpis();
        renderLostBreakage();
    }

    async function deleteLostBreakageBatch(id, btn) {
        const summary = lbSummaryOf(id);
        if (!summary || !window.confirm(IS_EN ? `Delete ${summary.report_code} and its ${summary.items_count} item(s)?` : `Hapus ${summary.report_code} beserta ${summary.items_count} item catatannya?`)) return;
        btn.disabled = true;
        try {
            const res = await fetch(`/lost-breakage/${id}`, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' } });
            const data = await res.json();
            if (!res.ok) {
                btn.disabled = false;
                return window.showToast(extractErrorMessage(data, T.saveFailed), 'error');
            }
            window.showToast(data.message, 'success');
            removeLostBreakageBatch(id, lbReportOf(summary)?.id ?? null);
        } catch {
            btn.disabled = false;
            window.showToast(T.networkError, 'error');
        }
    }

    function bindLostBreakageEvents() {
        if (!lbRoot) return;
        document.querySelectorAll('[data-lb-category]').forEach((btn) => btn.addEventListener('click', () => {
            lbCategory = btn.dataset.lbCategory || 'all';
            lbItemFilter = null;
            renderLostBreakage();
        }));
        document.getElementById('lb-year-filter')?.addEventListener('change', (e) => {
            const nextYear = e.target.value;
            if (!nextYear || nextYear === lbYear) return;
            lbYear = nextYear;
            lbItemFilter = null;
            if (lbMonth) {
                lbMonth = `${lbYear}-${lbMonth.slice(5, 7)}`;
            }
            lbCmpA = '';
            lbCmpB = '';
            renderLostBreakage();
        });
        document.getElementById('lb-month-filter')?.addEventListener('change', (e) => {
            lbMonth = e.target.value;
            lbItemFilter = null;
            if (!lbMonth) {
                lbView = 'month';
            } else if (lbView === 'month') {
                lbView = 'day';
            }
            renderLostBreakage();
        });
        document.getElementById('lb-dept-filter')?.addEventListener('change', (e) => {
            lbDept = e.target.value;
            lbItemFilter = null;
            renderLostBreakage();
        });
        document.getElementById('lb-type-filter')?.addEventListener('change', (e) => {
            lbIncidentType = e.target.value || 'all';
            lbItemFilter = null;
            renderLostBreakage();
        });
        document.getElementById('lb-chart-status-filter')?.addEventListener('change', (e) => {
            lbChartStatus = e.target.value || 'all';
            lbItemFilter = null;
            renderLostBreakage();
        });
        ['lb-export-excel-period', 'lb-export-excel-year'].forEach((id) => {
            document.getElementById(id)?.addEventListener('click', (e) => {
                const details = e.currentTarget.closest('details');
                if (details) details.open = false;
            });
        });
        document.querySelectorAll('[data-lb-view]').forEach((btn) => btn.addEventListener('click', () => {
            lbView = btn.dataset.lbView || 'day';
            if (lbView !== 'month' && !lbMonth) {
                lbMonth = lbMonths(lbYear)[0] || `${lbYear}-01`;
            }
            renderLostBreakage();
        }));
        document.querySelectorAll('[data-lb-metric]').forEach((btn) => btn.addEventListener('click', () => {
            lbMetric = btn.dataset.lbMetric || 'value';
            renderLostBreakage();
        }));
        ['a', 'b'].forEach((side) => document.getElementById(`lb-cmp-${side}`)?.addEventListener('change', (e) => {
            const val = e.target.value;
            if (side === 'a') {
                if (val === lbCmpB) lbCmpB = lbCmpA;
                lbCmpA = val;
            } else {
                if (val === lbCmpA) lbCmpA = lbCmpB;
                lbCmpB = val;
            }
            renderLostBreakage();
        }));
        document.querySelectorAll('[data-lb-cmp-group]').forEach((btn) => btn.addEventListener('click', () => {
            lbCmpGroup = btn.dataset.lbCmpGroup || 'all';
            renderLostBreakage();
        }));
        document.querySelectorAll('[data-lb-chart]').forEach((btn) => btn.addEventListener('click', () => {
            pomecChartType = btn.dataset.lbChart;
            localStorage.setItem('pomec_chart_type', pomecChartType);
            renderPomec();
            renderWastage();
            renderLostBreakage();
        }));
        document.querySelectorAll('[data-lb-stack]').forEach((btn) => btn.addEventListener('click', () => {
            pomecStacked = btn.dataset.lbStack === 'stack';
            localStorage.setItem('pomec_chart_stack', btn.dataset.lbStack);
            renderPomec();
            renderWastage();
            renderLostBreakage();
        }));
        document.querySelectorAll('[data-lb-status]').forEach((btn) => btn.addEventListener('click', () => {
            lbStatus = btn.dataset.lbStatus || 'all';
            renderLostBreakageReports();
        }));
        const activateLbQueue = (queue) => {
            let nextStatus = queue.dataset.lbQueue || 'all';
            if (
                nextStatus === 'submitted'
                && !LB_REPORTS.some((l) => l.status === 'submitted')
                && LB_REPORTS.some((l) => l.status === 'in_review')
            ) {
                nextStatus = 'in_review';
            }
            lbStatus = nextStatus;
            lbCategory = 'control';
            renderLostBreakage();
            document.getElementById('lb-reports-title')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        };
        lbRoot.addEventListener('click', (e) => {
            const topItem = e.target.closest('[data-lb-top-item]');
            if (topItem) {
                const key = topItem.dataset.lbTopItem || '';
                const label = topItem.dataset.lbTopLabel || '';
                if (key) {
                    lbItemFilter = { key, label };
                    const filtered = lbFilteredRecords();
                    renderLostBreakageTopItems(filtered);
                    renderLostBreakageRecords(filtered);
                    document.getElementById('lb-records-title')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
                return;
            }
            const clearItem = e.target.closest('[data-lb-clear-item]');
            if (clearItem) {
                lbItemFilter = null;
                const filtered = lbFilteredRecords();
                renderLostBreakageTopItems(filtered);
                renderLostBreakageRecords(filtered);
                return;
            }
            const queue = e.target.closest('[data-lb-queue]');
            if (queue) {
                activateLbQueue(queue);
                return;
            }
            const rowPdf = e.target.closest('[data-lb-row-pdf]');
            if (rowPdf) {
                const id = Number(rowPdf.dataset.lbRowPdf);
                window.openLostBreakagePdfPreview?.(`/lost-breakage/records/${id}/pdf?mode=preview`, `/lost-breakage/records/${id}/pdf`, rowPdf.dataset.label || '');
                return;
            }
            const open = e.target.closest('[data-lb-open-report]');
            if (open) window.openReportDetail(Number(open.dataset.lbOpenReport));
            const del = e.target.closest('[data-lb-delete]');
            if (del) deleteLostBreakageBatch(Number(del.dataset.lbDelete), del);
        });
        lbRoot.addEventListener('keydown', (e) => {
            if (e.key !== 'Enter' && e.key !== ' ') return;
            const queue = e.target.closest('[data-lb-queue][role="button"]');
            if (!queue) return;
            e.preventDefault();
            activateLbQueue(queue);
        });

        const dialog = document.getElementById('lb-manual-panel');
        if (!dialog) return;
        const form = document.getElementById('lb-manual-form');
        const itemsContainer = document.getElementById('lb-manual-items');
        const addRowBtn = document.getElementById('lb-manual-add-row');
        const errorBox = document.getElementById('lb-manual-error');
        const fixNote = document.getElementById('lb-manual-fix-note');
        const fieldCls = 'w-full px-3 py-2 text-xs rounded-xl border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal font-normal';

        const showError = (text) => {
            errorBox.textContent = text || '';
            errorBox.classList.toggle('hidden', !text);
        };

        const buildItemCatalog = () => {
            const byCode = new Map();
            const byName = new Map();
            // LB_RECORDS sudah urut terbaru -> entri pertama per kode/nama memakai harga terbaru.
            LB_RECORDS.forEach((r) => {
                const code = (r.item_code || '').trim();
                const name = (r.item_name || '').trim();
                const entry = {
                    item_code: code,
                    item_name: name,
                    category: r.category || 'glassware',
                    unit_price: Number(r.unit_price || 0),
                };
                if (code && !byCode.has(code.toLowerCase())) byCode.set(code.toLowerCase(), entry);
                if (name && !byName.has(name.toLowerCase())) byName.set(name.toLowerCase(), entry);
            });
            return { byCode, byName };
        };

        const populateCatalogDatalists = () => {
            const { byCode, byName } = buildItemCatalog();
            const codeList = document.getElementById('lb-item-code-list');
            const nameList = document.getElementById('lb-item-name-list');
            if (codeList) {
                codeList.innerHTML = [...byCode.values()]
                    .map((it) => `<option value="${escapeHtml(it.item_code)}">${escapeHtml(it.item_name)} · ${escapeHtml(lbFmtRp(it.unit_price))}</option>`)
                    .join('');
            }
            if (nameList) {
                nameList.innerHTML = [...byName.values()]
                    .map((it) => `<option value="${escapeHtml(it.item_name)}">${it.item_code ? `${escapeHtml(it.item_code)} · ` : ''}${escapeHtml(lbFmtRp(it.unit_price))}</option>`)
                    .join('');
            }
        };

        const syncRowRemoveButtons = () => {
            const rows = itemsContainer ? [...itemsContainer.querySelectorAll('[data-lb-item-row]')] : [];
            rows.forEach((row, idx) => {
                const idxEl = row.querySelector('[data-lb-row-index]');
                if (idxEl) idxEl.textContent = `#${idx + 1}`;
                const rmBtn = row.querySelector('[data-lb-remove-row]');
                if (rmBtn) rmBtn.classList.toggle('hidden', rows.length <= 1);
            });
        };

        const syncTotal = () => {
            const rows = itemsContainer ? [...itemsContainer.querySelectorAll('[data-lb-item-row]')] : [];
            let totalQty = 0;
            let lostQty = 0;
            let breakageQty = 0;
            let totalVal = 0;
            rows.forEach((row) => {
                const qty = Math.max(0, Number(row.querySelector('[data-field="qty"]')?.value || 0));
                const price = Math.max(0, Number(row.querySelector('[data-field="unit_price"]')?.value || 0));
                const type = row.querySelector('[data-field="incident_type"]')?.value || 'breakage';
                totalQty += qty;
                if (type === 'lost') lostQty += qty;
                else breakageQty += qty;
                totalVal += qty * price;
            });
            const rowsEl = document.getElementById('lb-manual-total-rows');
            if (rowsEl) rowsEl.textContent = String(rows.length);
            const split = lostQty > 0
                ? ` (${pomecQty(lostQty)} ${IS_EN ? 'lost' : 'hilang'} · ${pomecQty(breakageQty)} ${IS_EN ? 'breakage' : 'pecah'})`
                : '';
            document.getElementById('lb-manual-total-qty').textContent = `${pomecQty(totalQty)} pcs${split}`;
            document.getElementById('lb-manual-total-val').textContent = lbFmtRp(totalVal);
        };

        const categoryOptionsHtml = (selected = 'glassware') => Object.keys(LB_CATEGORIES)
            .map((k) => `<option value="${escapeHtml(k)}" ${k === selected ? 'selected' : ''}>${escapeHtml(lbCatLabel(k))}</option>`)
            .join('');

        const addManualItemRow = (initial = {}) => {
            if (!itemsContainer) return;
            const row = document.createElement('div');
            row.dataset.lbItemRow = '1';
            row.className = 'rounded-xl border border-slate-200/80 bg-slate-50/60 p-3.5 space-y-3';
            const initType = initial.incident_type === 'lost' ? 'lost' : 'breakage';
            row.innerHTML = `
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] font-bold text-navy">${IS_EN ? 'Item' : 'Item'} <span data-lb-row-index class="font-mono-num text-teal"></span></span>
                    <button type="button" data-lb-remove-row class="text-[11px] font-semibold text-slate-400 hover:text-crimson-dark transition cursor-pointer">${IS_EN ? 'Remove' : 'Hapus baris'}</button>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-6 gap-2.5">
                    <label class="block text-[11px] font-semibold text-slate-700 space-y-1">
                        <span>Item Code</span>
                        <input type="text" data-field="item_code" list="lb-item-code-list" maxlength="40" value="${escapeHtml(initial.item_code || '')}" placeholder="WG-0001" class="${fieldCls} font-mono-num">
                    </label>
                    <label class="block sm:col-span-2 text-[11px] font-semibold text-slate-700 space-y-1">
                        <span>Item Description</span>
                        <input type="text" data-field="item_name" list="lb-item-name-list" required maxlength="120" value="${escapeHtml(initial.item_name || '')}" placeholder="Water Goblet / Dinner Plate" class="${fieldCls}">
                    </label>
                    <label class="block text-[11px] font-semibold text-slate-700 space-y-1">
                        <span>Category</span>
                        <select data-field="category" required class="${fieldCls}">${categoryOptionsHtml(initial.category || 'glassware')}</select>
                    </label>
                    <label class="block text-[11px] font-semibold text-slate-700 space-y-1">
                        <span>${IS_EN ? 'Type' : 'Jenis'}</span>
                        <select data-field="incident_type" class="${fieldCls}">
                            <option value="breakage" ${initType === 'breakage' ? 'selected' : ''}>${IS_EN ? 'Breakage' : 'Pecah / Rusak'}</option>
                            <option value="lost" ${initType === 'lost' ? 'selected' : ''}>${IS_EN ? 'Lost' : 'Hilang'}</option>
                        </select>
                    </label>
                    <label class="block text-[11px] font-semibold text-slate-700 space-y-1">
                        <span>Qty (Pcs)</span>
                        <input type="number" data-field="qty" required min="1" step="1" value="${Number(initial.qty || 1)}" inputmode="numeric" class="${fieldCls} font-mono-num">
                    </label>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-5 gap-2.5">
                    <label class="block text-[11px] font-semibold text-slate-700 space-y-1">
                        <span>Unit Cost (IDR)</span>
                        <input type="number" data-field="unit_price" min="0" step="any" value="${Number(initial.unit_price || 0)}" inputmode="decimal" class="${fieldCls} font-mono-num">
                    </label>
                    <label class="block text-[11px] font-semibold text-slate-700 space-y-1">
                        <span>Cause</span>
                        <input type="text" data-field="cause" list="lb-cause-list" maxlength="255" value="${escapeHtml(initial.cause || '')}" placeholder="Staff Handling / Guest Damage" class="${fieldCls}">
                    </label>
                    <label class="block text-[11px] font-semibold text-slate-700 space-y-1">
                        <span>L &amp; B By</span>
                        <input type="text" data-field="lb_by" maxlength="100" value="${escapeHtml(initial.lb_by || '')}" placeholder="Nama / Trainee" class="${fieldCls}">
                    </label>
                    <label class="block text-[11px] font-semibold text-slate-700 space-y-1">
                        <span>Remarks</span>
                        <input type="text" data-field="remarks" maxlength="1000" value="${escapeHtml(initial.remarks || '')}" placeholder="Keterangan singkat" class="${fieldCls}">
                    </label>
                    <label class="block text-[11px] font-semibold text-slate-700 space-y-1">
                        <span>${IS_EN ? 'Record ID (opt)' : 'ID (opsional)'}</span>
                        <input type="text" data-field="record_code" maxlength="50" pattern="[A-Za-z0-9._-]+" value="${escapeHtml(initial.record_code || '')}" placeholder="LB-YYYYMMDD-001" class="${fieldCls} font-mono-num">
                    </label>
                </div>
            `;
            itemsContainer.appendChild(row);
            syncRowRemoveButtons();
            syncTotal();
        };

        const setFix = (rpt) => {
            form.elements.replace_report_id.value = rpt ? rpt.id : '';
            fixNote.classList.toggle('hidden', !rpt);
            fixNote.innerHTML = rpt ? `<strong>${IS_EN ? 'Fixing' : 'Memperbaiki'} ${escapeHtml(rpt.report_code)}.</strong> ${rpt.review_note ? `${IS_EN ? 'Note' : 'Catatan'}: ${escapeHtml(rpt.review_note)}` : ''}` : '';
            form.querySelector('button[value="draft"]').classList.toggle('hidden', !!rpt);
        };

        itemsContainer?.addEventListener('click', (e) => {
            const rmBtn = e.target.closest('[data-lb-remove-row]');
            if (!rmBtn) return;
            rmBtn.closest('[data-lb-item-row]')?.remove();
            syncRowRemoveButtons();
            syncTotal();
        });

        // Auto-isi Item Description, Category, & Unit Cost saat pengguna memilih Item Code / Item Description yang dikenal.
        itemsContainer?.addEventListener('change', (e) => {
            const input = e.target;
            const field = input?.dataset?.field;
            if (field !== 'item_code' && field !== 'item_name') return;
            const row = input.closest('[data-lb-item-row]');
            if (!row) return;
            const key = String(input.value || '').trim().toLowerCase();
            if (!key) return;
            const { byCode, byName } = buildItemCatalog();
            const match = field === 'item_code' ? byCode.get(key) : byName.get(key);
            if (!match) return;
            const codeInput = row.querySelector('[data-field="item_code"]');
            const nameInput = row.querySelector('[data-field="item_name"]');
            const catInput = row.querySelector('[data-field="category"]');
            const priceInput = row.querySelector('[data-field="unit_price"]');
            if (field === 'item_code' && nameInput && match.item_name) nameInput.value = match.item_name;
            if (field === 'item_name' && codeInput && match.item_code && !codeInput.value.trim()) codeInput.value = match.item_code;
            if (catInput && match.category) catInput.value = match.category;
            if (priceInput && match.unit_price >= 0) priceInput.value = String(match.unit_price);
            syncTotal();
        });

        addRowBtn?.addEventListener('click', () => addManualItemRow());
        form.addEventListener('input', syncTotal);
        form.addEventListener('change', syncTotal);
        dialog.querySelectorAll('[data-lb-manual-close]').forEach((b) => b.addEventListener('click', () => dialog.close()));
        document.getElementById('lb-manual-toggle')?.addEventListener('click', () => {
            form.reset();
            populateCatalogDatalists();
            if (itemsContainer) itemsContainer.innerHTML = '';
            addManualItemRow();
            setFix(null);
            showError('');
            syncTotal();
            dialog.showModal();
        });
        window.openLostBreakageManualFix = function (rpt) {
            const recs = LB_RECORDS.filter((r) => r.lost_breakage_report_id === rpt.lost_breakage_report_id);
            if (!recs.length) return window.showToast(IS_EN ? 'Data for this report was not found.' : 'Data laporan ini tidak ditemukan.', 'error');
            const first = recs[0];
            form.reset();
            populateCatalogDatalists();
            form.elements.record_date.value = first.reading_date;
            form.elements.department_name.value = first.department_name || 'F&B';
            form.elements.location.value = first.location || '';
            form.elements.reported_by.value = first.reported_by || '';
            form.elements.verified_by.value = first.verified_by || '';
            form.elements.action.value = first.action || '';
            if (itemsContainer) itemsContainer.innerHTML = '';
            recs.forEach((rec) => addManualItemRow({
                item_code: rec.item_code || '',
                item_name: rec.item_name || '',
                category: rec.category || 'glassware',
                incident_type: rec.incident_type || 'breakage',
                qty: rec.qty || 1,
                unit_price: rec.unit_price || 0,
                cause: rec.cause || '',
                lb_by: rec.lb_by || '',
                remarks: rec.remarks || '',
                record_code: rec.record_code || '',
            }));
            setFix(rpt);
            showError('');
            syncTotal();
            dialog.showModal();
        };
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const rowEls = itemsContainer ? [...itemsContainer.querySelectorAll('[data-lb-item-row]')] : [];
            if (!rowEls.length) {
                return showError(IS_EN ? 'Add at least one item row.' : 'Tambahkan minimal satu baris item.');
            }
            const items = rowEls.map((row) => ({
                item_code: row.querySelector('[data-field="item_code"]')?.value.trim() || null,
                item_name: row.querySelector('[data-field="item_name"]')?.value.trim() || '',
                category: row.querySelector('[data-field="category"]')?.value || 'glassware',
                incident_type: row.querySelector('[data-field="incident_type"]')?.value || 'breakage',
                qty: Number(row.querySelector('[data-field="qty"]')?.value || 0),
                unit_price: Number(row.querySelector('[data-field="unit_price"]')?.value || 0),
                cause: row.querySelector('[data-field="cause"]')?.value.trim() || null,
                lb_by: row.querySelector('[data-field="lb_by"]')?.value.trim() || null,
                remarks: row.querySelector('[data-field="remarks"]')?.value.trim() || null,
                record_code: row.querySelector('[data-field="record_code"]')?.value.trim() || null,
            }));
            const payload = {
                record_date: form.elements.record_date.value,
                department_name: form.elements.department_name.value.trim(),
                location: form.elements.location.value.trim(),
                reported_by: form.elements.reported_by.value.trim() || null,
                verified_by: form.elements.verified_by.value.trim() || null,
                action: form.elements.action.value.trim() || null,
                replace_report_id: form.elements.replace_report_id.value ? Number(form.elements.replace_report_id.value) : null,
                intent: e.submitter?.value || 'submit',
                items,
            };
            const buttons = form.querySelectorAll('button[type="submit"]');
            buttons.forEach((b) => { b.disabled = true; });
            showError('');
            try {
                const res = await fetch('/lost-breakage/daily', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': CSRF_TOKEN,
                        Accept: 'application/json',
                    },
                    body: JSON.stringify(payload),
                });
                const data = await res.json();
                if (!res.ok) return showError(extractErrorMessage(data, T.saveFailed));
                dialog.close();
                window.applyLostBreakageCommit(data);
            } catch {
                showError(T.networkError);
            } finally {
                buttons.forEach((b) => { b.disabled = false; });
            }
        });
    }
    // [LOST-BREAKAGE] END

    bindSortableHeaders('reports-table', tableStates.reports, renderReportsTable);
    bindSortableHeaders('reports-history-table', tableStates.histories, renderReportHistories);
    bindSortableHeaders('admin-users-table', tableStates.users, renderAdminUsers);
    bindSortableHeaders('admin-audit-table', tableStates.audit, renderAdminAuditLogs);

    bindWastageEvents(); // [WASTAGE-REPORT]
    bindReceivingEvents(); // [RECEIVING-ANALYSIS]
    bindLostBreakageEvents(); // [LOST-BREAKAGE]

    // Render hanya tab yang sedang dibuka agar muat halaman awal (terutama Executive & Main Dashboard) ringan;
    // tab lain baru dirender saat pertama kali diklik.
    function ensureTabRendered(tabKey) {
        if (renderedTabs.has(tabKey)) return;
        renderedTabs.add(tabKey);
        try {
            if (tabKey === 'executive') {
                renderExecutiveCharts();
                if (!renderedTabs.has('_pomecCore')) {
                    renderedTabs.add('_pomecCore');
                    renderPomec();
                }
            } else if (tabKey === 'dashboard') {
                if (!renderedTabs.has('_pomecCore')) {
                    renderedTabs.add('_pomecCore');
                    renderPomec();
                }
            } else if (tabKey === 'reports') {
                renderReportsTable();
                renderReportHistories();
                if (!renderedTabs.has('_pomecCore')) {
                    renderedTabs.add('_pomecCore');
                    renderPomec();
                }
            } else if (tabKey === 'pomec') {
                if (!renderedTabs.has('_pomecCore')) {
                    renderedTabs.add('_pomecCore');
                    renderPomec();
                }
                renderPomecImports();
            } else if (tabKey === 'wastage') {
                renderWastage();
            } else if (tabKey === 'lost_breakage') {
                renderLostBreakage();
            } else if (tabKey === 'receiving') {
                renderReceiving();
            } else if (tabKey === 'admin') {
                renderAdminUsers();
                renderAdminBackups();
            } else if (tabKey === 'audit') {
                renderAdminAuditLogs();
                renderAuditWorkflowLogs();
            }
        } catch (err) {
            console.error(`Failed to render tab "${tabKey}":`, err);
        }
    }

    // Period Locking Modal (Tutup Buku): aktif di semua halaman PMS Report (termasuk dashboard semua laporan).
    (function initPeriodLockModal() {
        const modal = document.getElementById('modal-period-lock');
        const triggers = Array.from(document.querySelectorAll('[data-pp-period-lock]'));
        if (!modal || triggers.length === 0) return;

        const titleEl = document.getElementById('period-lock-modal-title');
        const labelEl = document.getElementById('period-lock-period-label');
        const codeEl = document.getElementById('period-lock-period-code');
        const iconWrap = document.getElementById('period-lock-icon-wrap');
        const iconPath = document.getElementById('period-lock-icon-path');
        const lockBox = document.getElementById('period-lock-mode-lock');
        const unlockBox = document.getElementById('period-lock-mode-unlock');
        const noteInput = document.getElementById('period-lock-note');
        const metaBy = document.getElementById('period-lock-meta-by');
        const metaAt = document.getElementById('period-lock-meta-at');
        const metaNoteRow = document.getElementById('period-lock-meta-note-row');
        const metaNote = document.getElementById('period-lock-meta-note');
        const errEl = document.getElementById('period-lock-error');
        const submitBtn = document.getElementById('period-lock-submit');

        const LOCK_SVG = 'M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z';
        const UNLOCK_SVG = 'M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z';

        let activeCfg = null;

        triggers.forEach((btn) => {
            btn.addEventListener('click', () => {
                const isLocked = btn.dataset.ppLocked === '1';
                activeCfg = {
                    month: btn.dataset.ppPeriodLock,
                    label: btn.dataset.ppPeriodLabel || btn.dataset.ppPeriodLock,
                    isLocked,
                    lockUrl: btn.dataset.ppLockUrl,
                    unlockUrl: btn.dataset.ppUnlockUrl,
                };

                if (labelEl) labelEl.textContent = activeCfg.label;
                if (codeEl) codeEl.textContent = `(${activeCfg.month})`;
                if (errEl) {
                    errEl.textContent = '';
                    errEl.classList.add('hidden');
                }

                if (isLocked) {
                    if (titleEl) titleEl.textContent = IS_EN ? 'Unlock Period' : 'Buka Kunci Periode';
                    iconPath?.setAttribute('d', UNLOCK_SVG);
                    if (iconWrap) iconWrap.className = 'w-10 h-10 rounded-xl flex items-center justify-center shrink-0 bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300';
                    lockBox?.classList.add('hidden');
                    unlockBox?.classList.remove('hidden');
                    if (metaBy) metaBy.textContent = btn.dataset.ppLockedBy || '-';
                    if (metaAt) metaAt.textContent = btn.dataset.ppLockedAt || '-';
                    const savedNote = (btn.dataset.ppLockNote || '').trim();
                    if (metaNoteRow && metaNote) {
                        metaNote.textContent = savedNote;
                        metaNoteRow.classList.toggle('hidden', savedNote === '');
                    }
                    if (submitBtn) {
                        submitBtn.textContent = IS_EN ? 'Unlock Period' : 'Buka Kunci';
                        submitBtn.className = 'px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50';
                    }
                } else {
                    if (titleEl) titleEl.textContent = IS_EN ? 'Lock Period (Close Books)' : 'Kunci Periode (Tutup Buku)';
                    iconPath?.setAttribute('d', LOCK_SVG);
                    if (iconWrap) iconWrap.className = 'w-10 h-10 rounded-xl flex items-center justify-center shrink-0 bg-rose-50 text-crimson-dark dark:bg-rose-500/15 dark:text-rose-300';
                    lockBox?.classList.remove('hidden');
                    unlockBox?.classList.add('hidden');
                    if (noteInput) noteInput.value = '';
                    if (submitBtn) {
                        submitBtn.textContent = IS_EN ? 'Lock Period' : 'Kunci Periode';
                        submitBtn.className = 'px-4 py-2 rounded-xl bg-crimson hover:bg-crimson-dark text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50';
                    }
                }

                window.openModal('modal-period-lock');
                if (!isLocked) setTimeout(() => noteInput?.focus(), 60);
            });
        });

        submitBtn?.addEventListener('click', async () => {
            if (!activeCfg) return;
            submitBtn.disabled = true;
            const prevLabel = submitBtn.textContent;
            submitBtn.textContent = IS_EN ? 'Processing...' : 'Memproses...';
            if (errEl) errEl.classList.add('hidden');

            try {
                const res = await fetch(activeCfg.isLocked ? activeCfg.unlockUrl : activeCfg.lockUrl, {
                    method: activeCfg.isLocked ? 'DELETE' : 'POST',
                    headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: activeCfg.isLocked
                        ? undefined
                        : JSON.stringify({
                            period_month: activeCfg.month,
                            note: (noteInput?.value || '').trim() || null,
                        }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    if (errEl) {
                        errEl.textContent = extractErrorMessage(data, IS_EN ? 'Could not update period lock.' : 'Gagal memperbarui kunci periode.');
                        errEl.classList.remove('hidden');
                    }
                    submitBtn.disabled = false;
                    submitBtn.textContent = prevLabel;
                    return;
                }
                window.showToast(data.message || (IS_EN ? 'Period lock updated.' : 'Status kunci periode diperbarui.'), 'success');
                window.closeModal('modal-period-lock');
                window.location.reload();
            } catch {
                if (errEl) {
                    errEl.textContent = T.networkError;
                    errEl.classList.remove('hidden');
                }
                submitBtn.disabled = false;
                submitBtn.textContent = prevLabel;
            }
        });
    })();

    const initialTab = boot.activeTab || 'home';
    // Pustaka GSAP hanya dimuat saat membuka Main Navigation atau Executive Dashboard.
    if (initialTab === 'home') import('./main-nav').then((m) => m.initMainNav());
    if (initialTab === 'executive') import('./exec-motion').then((m) => m.initExecutiveMotion());
    ensureTabRendered(initialTab);
    flushPendingCharts();

    // Keadaan yang dititipkan halaman sebelumnya (lihat goToTab).
    const intent = JSON.parse(sessionStorage.getItem('sbwm_intent') || 'null');
    sessionStorage.removeItem('sbwm_intent');
    if (intent?.report) window.openReportDetail(intent.report, intent.focusDate);
    else if (intent?.statusList) window.openStatusList(intent.statusList);
    else if (intent?.calendar?.type === 'wastage') {
        wstYear = intent.calendar.month.slice(0, 4);
        wstMonth = intent.calendar.month;
        renderWastage();
    } else if (intent?.calendar) {
        pomecType = intent.calendar.type;
        pomecMonth = intent.calendar.month;
        renderPomec();
    }

    // Cetak selalu terang: latar gelap tidak ikut tercetak, teks terangnya jadi tidak terbaca.
    let printingFromDark = false;
    window.addEventListener('beforeprint', () => {
        printingFromDark = document.documentElement.classList.contains('dark');
        document.documentElement.classList.remove('dark');
    });
    window.addEventListener('afterprint', () => {
        if (printingFromDark) document.documentElement.classList.add('dark');
    });

    window.addEventListener('sbwm-theme-change', () => {
        applyChartThemeDefaults();
        const visiblePanel = document.querySelector('.workspace-panel:not(.hidden)');
        const currentTab = visiblePanel?.id?.replace(/^tab-panel-/, '') || initialTab;
        renderedTabs.clear();
        ensureTabRendered(currentTab);
        flushPendingCharts();
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initWorkspace);
} else {
    initWorkspace();
}
