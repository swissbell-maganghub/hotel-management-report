// [DATA-HUB] Halaman PMS Report: katalog laporan, unggah, antrean approval, riwayat (dipaginasi server), dan
// Hak Unggah. Nama, deskripsi, dan angka kunci tiap laporan datang dari server, jadi laporan baru tidak perlu
// mengubah file ini. Label laporan selalu nama lengkap.

(() => {
    const moduleRoots = Array.from(document.querySelectorAll('[data-powerpro-module]'));
    const bootstrapEl = document.getElementById('workspace-bootstrap');
    if (moduleRoots.length === 0 || !bootstrapEl) return;

    let bootstrap = {};
    try {
        bootstrap = JSON.parse(bootstrapEl.textContent || '{}');
    } catch (_) {
        return;
    }

    const isEn = (moduleRoots[0]?.dataset.locale || bootstrap.locale || 'id') === 'en';
    const routes = bootstrap.powerProRoutes || {};
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    let historyItems = [];
    let historyMeta = null;
    let queueItems = [];
    // Daftar laporan dirender server: setelah data berubah, muat ulang saat dibuka.
    let serverViewsStale = false;

    const t = (id, en) => (isEn ? en : id);

    const escapeHtml = (value) => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    const fmtRp = (val) => {
        if (val === null || val === undefined || Number.isNaN(Number(val))) return '-';
        return 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(val));
    };

    const fmtNum = (val, decimals = 0) => {
        if (val === null || val === undefined || Number.isNaN(Number(val))) return '-';
        return new Intl.NumberFormat('id-ID', {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals,
        }).format(Number(val));
    };

    const fmtPct = (val) => {
        if (val === null || val === undefined || Number.isNaN(Number(val))) return '-';
        return fmtNum(val, 2) + '%';
    };

    const toast = (msg, tone = 'info') => {
        if (typeof window.showToast === 'function') {
            window.showToast(msg, tone);
        }
    };

    const statusBadge = (status, label) => {
        const styles = {
            draft: 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-white/10 dark:text-slate-200 dark:border-white/15',
            waiting_approval: 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-400/25',
            approved: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-400/25',
            revision_needed: 'bg-rose-50 text-crimson-dark border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-400/25',
            superseded: 'bg-slate-100/70 text-slate-500 border-slate-200 line-through dark:bg-white/5 dark:text-slate-400 dark:border-white/10',
        };
        const cls = styles[status] || styles.draft;
        return `<span class="inline-flex items-center px-2 py-0.5 rounded-full border text-2xs font-semibold ${cls}">${escapeHtml(label || status)}</span>`;
    };

    /** Nama laporan polos: warna hanya dipakai untuk status, supaya tidak tertukar. */
    const typeBadge = (type, label) => `<span class="text-xs font-bold text-navy dark:text-white whitespace-nowrap">${escapeHtml(label || type)}</span>`;

    /** Tanggal laporan harian, atau periode untuk laporan bulanan (Receiving Report). */
    const fmtDate = (iso, withYear = true) => new Date(`${String(iso).slice(0, 10)}T00:00:00`)
        .toLocaleDateString(isEn ? 'en-GB' : 'id-ID', { day: '2-digit', month: 'short', ...(withYear && { year: 'numeric' }) });
    const slotText = (item) => {
        if (item?.report_date) return fmtDate(item.report_date);
        if (item?.period_start) return `${fmtDate(item.period_start, false)} – ${fmtDate(item.period_end)}`;
        return '-';
    };

    /** Angka kunci pertama (disusun server per jenis laporan). */
    const renderKeyFiguresInline = (highlights, count = 3) => `
        <div class="space-y-0.5 font-mono-num text-2xs">
            ${(highlights || []).slice(0, count).map((h) => `<div><span class="text-slate-400">${escapeHtml(h.label)}:</span> <span class="font-semibold text-navy dark:text-white">${escapeHtml(h.value)}</span></div>`).join('')}
        </div>
    `;

    // ------------------------------------------------------------------
    // Struktur data lengkap (dipakai di Preview sebelum simpan & Modal Detail)
    // ------------------------------------------------------------------
    const DRR_GROUP_DEFS = [
        {
            key: 'revenue',
            code: 'A',
            label: t('Pendapatan', 'Revenue'),
            hint: 'Revenue',
            tone: 'teal',
            sections: ['General', 'Revenue', 'Room Revenue', 'Food Revenue', 'Beverage Revenue', 'Laundry', 'Telecommunication', 'Business Center', 'Health Club & Spa', 'Other Revenue', 'Service Charge'],
            totals: ['total_revenue'],
        },
        {
            key: 'liabilities',
            code: 'B',
            label: t('Kewajiban', 'Liabilities'),
            hint: 'Liabilities',
            tone: 'amber',
            sections: ['Liabilities'],
            totals: ['total_liabilities', 'total_revenue_and_liabilities'],
        },
        {
            key: 'payment',
            code: 'C',
            label: t('Pembayaran', 'Payment'),
            hint: 'Payment',
            tone: 'indigo',
            sections: ['Payment', 'Cash', 'Credit Card & City Ledger'],
            totals: ['total_payment'],
        },
        {
            key: 'house_bank',
            code: 'D',
            label: 'House Bank',
            hint: '',
            tone: 'slate',
            sections: ['House Bank'],
            totals: ['total_house_bank'],
        },
        {
            key: 'balance',
            code: 'E',
            label: t('Ringkasan Saldo', 'Balance Summary'),
            hint: 'Balance',
            tone: 'navy',
            sections: ['Balance Summary'],
            totals: ['yesterday_balance', 'net_today', 'today_balance'],
        },
    ];

    const RS_GROUP_DEFS = [
        {
            key: 'room_statistics',
            code: 'A',
            label: t('Statistik Kamar', 'Room Statistics'),
            hint: 'Room Statistics',
            tone: 'indigo',
            sections: ['Room Statistics'],
            totals: [],
        },
    ];

    const GROUP_TONES = {
        teal: { bar: 'bg-teal', chip: 'bg-teal/10 text-teal border-teal/25', row: 'bg-teal/[0.06] dark:bg-teal/10' },
        amber: { bar: 'bg-amber-500', chip: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-400/25', row: 'bg-amber-50/70 dark:bg-amber-500/10' },
        indigo: { bar: 'bg-indigo-500', chip: 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-400/25', row: 'bg-indigo-50/70 dark:bg-indigo-500/10' },
        slate: { bar: 'bg-slate-400', chip: 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-white/10 dark:text-slate-200 dark:border-white/15', row: 'bg-slate-100/70 dark:bg-white/5' },
        navy: { bar: 'bg-navy dark:bg-white', chip: 'bg-navy/10 text-navy border-navy/20 dark:bg-white/10 dark:text-white dark:border-white/20', row: 'bg-navy/[0.06] dark:bg-white/10' },
    };

    /**
     * Kelompokkan baris metrik (urutan asli file) menjadi Grup → Section → Baris,
     * dengan grand total diletakkan sebagai baris penutup grupnya.
     */
    const buildMetricGroups = (metrics, reportType) => {
        const defs = reportType === 'DRR' ? DRR_GROUP_DEFS : RS_GROUP_DEFS;
        const groups = defs.map((def) => ({ def, sections: new Map(), footers: [] }));
        const fallback = {
            def: { key: 'other', code: String.fromCharCode(65 + defs.length), label: t('Lainnya', 'Others'), hint: '', tone: 'slate', sections: [], totals: [] },
            sections: new Map(),
            footers: [],
        };

        const sorted = [...metrics].sort((a, b) => (Number(a.sort_order) || 0) - (Number(b.sort_order) || 0));

        sorted.forEach((m) => {
            if (m.row_type === 'grand_total') {
                const owner = groups.find((g) => g.def.totals.includes(m.metric_key));
                if (owner) {
                    owner.footers.push(m);
                    return;
                }
            }
            const section = m.section || 'General';
            const owner = groups.find((g) => g.def.sections.includes(section)) || fallback;
            if (!owner.sections.has(section)) owner.sections.set(section, []);
            owner.sections.get(section).push(m);
        });

        return [...groups, fallback]
            .map((g) => ({
                ...g,
                sections: Array.from(g.sections.entries()).map(([name, rows]) => ({ name, rows })),
            }))
            .filter((g) => g.sections.length > 0 || g.footers.length > 0);
    };

    /**
     * Cek ringan: bila section punya tepat 1 subtotal, bandingkan Σ detail Today dengan subtotal Today.
     */
    const sectionSumCheck = (rows) => {
        const subtotals = rows.filter((r) => r.row_type === 'subtotal');
        const details = rows.filter((r) => r.row_type === 'detail');
        if (subtotals.length !== 1 || details.length === 0) return null;
        const target = Number(subtotals[0].today_val);
        if (Number.isNaN(target) || subtotals[0].today_val === null) return null;
        const sum = details.reduce((acc, r) => acc + (Number(r.today_val) || 0), 0);
        return { sum, target, ok: Math.abs(sum - target) < 1 };
    };

    const METRIC_COLUMNS = [
        { key: 'today_val', id: 'Actual', en: 'Actual', kind: 'val', group: 'today', border: true },
        { key: 'mtd_val', id: 'Actual', en: 'Actual', kind: 'val', group: 'mtd', border: true },
        { key: 'mtd_budget', id: 'Budget', en: 'Budget', kind: 'val', group: 'mtd', border: false },
        { key: 'mtd_var_pct', id: 'Var', en: 'Var', kind: 'var', group: 'mtd', border: false },
        { key: 'ytd_val', id: 'Actual', en: 'Actual', kind: 'val', group: 'ytd', border: true },
        { key: 'ytd_budget', id: 'Budget', en: 'Budget', kind: 'val', group: 'ytd', border: false },
        { key: 'ytd_var_pct', id: 'Var', en: 'Var', kind: 'var', group: 'ytd', border: false },
    ];

    const isZeroDetailRow = (m) => {
        if (m.row_type !== 'detail') return false;
        return ['today_val', 'mtd_val', 'mtd_budget', 'ytd_val', 'ytd_budget'].every((k) => {
            const v = m[k];
            return v === null || v === undefined || Number(v) === 0;
        });
    };

    const fmtMetricCell = (value, kind, isDrr) => {
        if (value === null || value === undefined || Number.isNaN(Number(value))) {
            return '<span class="text-slate-300 dark:text-slate-600">-</span>';
        }
        const n = Number(value);
        if (n === 0) {
            return '<span class="text-slate-300 dark:text-slate-600">0</span>';
        }
        const text = kind === 'var'
            ? (isDrr ? fmtPct(n) : fmtNum(n, 2))
            : fmtNum(n, isDrr ? 0 : 2);
        if (n < 0) {
            return `<span class="text-rose-600 dark:text-rose-400">${text}</span>`;
        }
        if (kind === 'var') {
            return `<span class="text-emerald-600 dark:text-emerald-400">+${text}</span>`;
        }
        return text;
    };

    const renderGroupTabs = (metrics, reportType, activeGroup = 'all', attrName = 'data-pp-modal-group') => {
        const groups = buildMetricGroups(metrics, reportType);
        if (groups.length <= 1) return '';

        const totalRows = metrics.length;
        const btnCls = (active) => active
            ? 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-navy text-white dark:bg-teal text-2xs font-semibold shadow-2xs transition cursor-pointer'
            : 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-slate-600 dark:text-slate-300 hover:border-teal/40 hover:text-navy dark:hover:text-white text-2xs font-semibold transition cursor-pointer';

        const allBtn = `<button type="button" ${attrName}="all" class="${btnCls(activeGroup === 'all')}">${t('Semua Grup', 'All Groups')} <span class="font-mono-num opacity-75">(${totalRows})</span></button>`;
        const groupBtns = groups.map((g) => {
            const count = g.sections.reduce((acc, s) => acc + s.rows.length, 0) + g.footers.length;
            return `<button type="button" ${attrName}="${escapeHtml(g.def.key)}" class="${btnCls(activeGroup === g.def.key)}"><span class="font-mono-num font-bold">${escapeHtml(g.def.code)}</span> ${escapeHtml(g.def.label)} <span class="font-mono-num opacity-75">(${count})</span></button>`;
        }).join('');

        return allBtn + groupBtns;
    };

    /**
     * Render tabel data lengkap terkelompok dengan header 2-lapis (Today | MTD | YTD),
     * kolom deskripsi sticky, peredaman angka nol, dan ringkasan subtotal per section.
     *
     * @param {Array} metrics
     * @param {string} reportType
     * @param {{rowFilter?: string, groupFilter?: string, hideZero?: boolean, search?: string, collapsed?: Set<string>, scope?: string}} opts
     */
    const renderGroupedMetricsTable = (metrics, reportType, opts = {}) => {
        const isDrr = reportType === 'DRR';
        const rowFilter = opts.rowFilter || 'all';
        const groupFilter = opts.groupFilter || 'all';
        const hideZero = Boolean(opts.hideZero);
        const search = (opts.search || '').trim().toLowerCase();
        const collapsed = opts.collapsed || new Set();
        const scope = opts.scope || 'pp';
        const colCount = METRIC_COLUMNS.length + 1;

        const matchRow = (m) => {
            if (rowFilter === 'summary' && m.row_type === 'detail') return false;
            if (rowFilter === 'detail' && m.row_type !== 'detail') return false;
            if (hideZero && isZeroDetailRow(m)) return false;
            if (search) {
                const hay = `${m.metric_label || ''} ${m.section || ''} ${m.metric_key || ''}`.toLowerCase();
                if (!hay.includes(search)) return false;
            }
            return true;
        };

        const valueCells = (m, emphasis = 'detail') => METRIC_COLUMNS.map((c) => {
            const borderCls = c.border ? 'border-l border-slate-200/70 dark:border-white/10' : '';
            const todayTint = c.group === 'today'
                ? (emphasis === 'detail'
                    ? 'bg-teal/[0.025] dark:bg-teal/[0.04] font-medium text-slate-900 dark:text-slate-100'
                    : 'bg-teal/[0.05] dark:bg-teal/[0.08]')
                : '';
            return `<td class="py-2 px-3 text-right font-mono-num whitespace-nowrap ${borderCls} ${todayTint}">${fmtMetricCell(m[c.key], c.kind, isDrr)}</td>`;
        }).join('');

        const groups = buildMetricGroups(metrics, reportType)
            .filter((g) => groupFilter === 'all' || g.def.key === groupFilter);

        let body = '';
        let visibleRows = 0;

        groups.forEach((g) => {
            const tone = GROUP_TONES[g.def.tone] || GROUP_TONES.slate;
            const sectionsHtml = [];

            g.sections.forEach((sec, sIdx) => {
                const rows = sec.rows.filter(matchRow);
                if (rows.length === 0) return;
                visibleRows += rows.length;

                const secId = `${scope}-${g.def.key}-${sIdx}`;
                const isCollapsed = collapsed.has(secId);
                const check = isDrr ? sectionSumCheck(sec.rows) : null;
                const checkHtml = check
                    ? (check.ok
                        ? `<span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 text-2xs font-semibold" title="${escapeHtml(t('Jumlah baris detail Today sama dengan subtotal section.', 'Sum of detail rows (Today) equals the section subtotal.'))}">&#10003; ${t('Sesuai', 'Balanced')}</span>`
                        : `<span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full bg-slate-100 dark:bg-white/10 text-slate-500 dark:text-slate-300 text-2xs font-semibold" title="${escapeHtml(t('Σ detail berbeda dari subtotal — periksa dengan file Excel bila perlu.', 'Σ detail differs from subtotal — compare with the Excel file if needed.'))}">Σ ${fmtNum(check.sum)} / ${fmtNum(check.target)}</span>`)
                    : '';

                // Tampilkan angka subtotal section pada header section agar mudah dipindai bahkan saat ditutup.
                const secSub = sec.rows.find((r) => r.row_type === 'subtotal');
                const secTodayBadge = secSub && secSub.today_val !== null
                    ? `<span class="ml-auto inline-flex items-center gap-1.5 text-2xs font-mono-num text-slate-500 dark:text-slate-400">
                            <span>Today:</span>
                            <span class="font-bold text-navy dark:text-white">${fmtNum(secSub.today_val, isDrr ? 0 : 2)}</span>
                       </span>`
                    : '';

                const rowsHtml = rows.map((m, rIdx) => {
                    const isSub = m.row_type === 'subtotal';
                    const isGrand = m.row_type === 'grand_total';
                    const isEven = rIdx % 2 === 1;

                    const rowBg = isGrand
                        ? 'bg-navy/[0.05] dark:bg-white/[0.07] font-bold text-navy dark:text-white'
                        : isSub
                            ? 'bg-slate-100/80 dark:bg-white/[0.05] font-semibold text-navy dark:text-slate-100 border-t border-slate-200 dark:border-white/15'
                            : `${isEven ? 'bg-slate-50/50 dark:bg-white/[0.015]' : 'bg-white dark:bg-[#161F2E]'} text-slate-700 dark:text-slate-300 hover:bg-teal/[0.05] dark:hover:bg-teal/10`;

                    const stickyBg = isGrand
                        ? 'bg-[#EEF2F6] dark:bg-[#232D3F]'
                        : isSub
                            ? 'bg-slate-100 dark:bg-[#1E293B]'
                            : (isEven ? 'bg-[#F8FAFC] dark:bg-[#1A2434]' : 'bg-white dark:bg-[#161F2E]');

                    const indent = isSub || isGrand ? 'pl-5' : 'pl-9';
                    const emphasis = isGrand ? 'grand' : (isSub ? 'sub' : 'detail');

                    return `
                        <tr data-pp-sec="${secId}" class="transition-colors ${rowBg} ${isCollapsed ? 'hidden' : ''}">
                            <td class="sticky left-0 z-[1] py-2 pr-3 ${indent} ${stickyBg} border-r border-slate-100 dark:border-white/5">${escapeHtml(m.metric_label)}</td>
                            ${valueCells(m, emphasis)}
                        </tr>
                    `;
                }).join('');

                sectionsHtml.push(`
                    <tr data-pp-sec-toggle="${secId}" class="cursor-pointer select-none bg-slate-50/70 dark:bg-[#1A2436] hover:bg-slate-100/80 dark:hover:bg-white/[0.06]">
                        <td colspan="${colCount}" class="py-2 px-3 border-t border-slate-200/80 dark:border-white/10">
                            <div class="flex flex-wrap items-center gap-2">
                                <svg data-pp-chevron class="w-3.5 h-3.5 text-slate-400 transition-transform ${isCollapsed ? '-rotate-90' : ''}" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                <span class="text-xs font-bold text-navy dark:text-slate-100">${escapeHtml(sec.name)}</span>
                                <span class="text-2xs font-mono-num text-slate-400">${rows.length} ${t('baris', 'rows')}</span>
                                ${checkHtml}
                                ${secTodayBadge}
                            </div>
                        </td>
                    </tr>
                    ${rowsHtml}
                `);
            });

            const footers = g.footers.filter(matchRow);
            visibleRows += footers.length;
            if (sectionsHtml.length === 0 && footers.length === 0) return;

            const footerHtml = footers.map((m) => `
                <tr class="font-extrabold text-navy dark:text-white ${tone.row} border-t-2 border-slate-300/80 dark:border-white/20">
                    <td class="sticky left-0 z-[1] py-2.5 pl-3 pr-3 uppercase tracking-wide text-2xs bg-slate-100 dark:bg-[#1E293B] border-r border-slate-200/70 dark:border-white/10">${escapeHtml(m.metric_label)}</td>
                    ${valueCells(m, 'grand')}
                </tr>
            `).join('');

            body += `
                <tbody class="border-b-4 border-slate-100 dark:border-[#0F172A]">
                    <tr class="${tone.row}">
                        <td colspan="${colCount}" class="py-2.5 px-3">
                            <div class="flex items-center gap-2.5">
                                <span class="w-1 h-5 rounded-full ${tone.bar}"></span>
                                <span class="inline-flex items-center justify-center w-5 h-5 rounded-md border text-2xs font-mono-num font-bold ${tone.chip}">${escapeHtml(g.def.code)}</span>
                                <span class="text-xs font-heading font-extrabold uppercase tracking-wider text-navy dark:text-white">${escapeHtml(g.def.label)}</span>
                                ${g.def.hint && g.def.hint !== g.def.label ? `<span class="text-2xs text-slate-400">(${escapeHtml(g.def.hint)})</span>` : ''}
                                <span class="ml-auto text-2xs font-mono-num text-slate-500 dark:text-slate-400">${g.sections.length} section</span>
                            </div>
                        </td>
                    </tr>
                    ${sectionsHtml.join('')}
                    ${footerHtml}
                </tbody>
            `;
        });

        if (visibleRows === 0) {
            body = `
                <tbody>
                    <tr><td colspan="${colCount}" class="py-10 text-center text-xs text-slate-500 dark:text-slate-400">${t('Tidak ada baris yang cocok dengan filter.', 'No rows match the current filter.')}</td></tr>
                </tbody>
            `;
        }

        const head = `
            <thead class="sticky top-0 z-10 shadow-2xs">
                <tr class="bg-slate-100 dark:bg-[#1E293B] text-2xs uppercase tracking-wider text-slate-600 dark:text-slate-300 border-b border-slate-200/80 dark:border-white/10">
                    <th rowspan="2" class="sticky left-0 z-20 bg-slate-100 dark:bg-[#1E293B] py-2 px-3 font-bold text-left min-w-[230px] border-r border-slate-200/80 dark:border-white/10">${t('Deskripsi', 'Description')}</th>
                    <th colspan="1" class="py-1.5 px-3 font-bold text-center text-teal border-l border-slate-200/80 dark:border-white/10 bg-teal/[0.06] dark:bg-teal/15">${t('Hari Ini', 'Today')}</th>
                    <th colspan="3" class="py-1.5 px-3 font-bold text-center border-l border-slate-200/80 dark:border-white/10">Month-to-Date (MTD)</th>
                    <th colspan="3" class="py-1.5 px-3 font-bold text-center border-l border-slate-200/80 dark:border-white/10">Year-to-Date (YTD)</th>
                </tr>
                <tr class="bg-slate-50 dark:bg-[#172133] text-2xs uppercase tracking-wider text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-white/15">
                    ${METRIC_COLUMNS.map((c) => {
                        const borderCls = c.border ? 'border-l border-slate-200/80 dark:border-white/10' : '';
                        const todayCls = c.group === 'today' ? 'text-teal bg-teal/[0.04] dark:bg-teal/10' : '';
                        const label = c.kind === 'var' && isDrr ? 'Var %' : t(c.id, c.en);
                        return `<th class="py-1.5 px-3 font-semibold text-right whitespace-nowrap ${borderCls} ${todayCls}">${label}</th>`;
                    }).join('')}
                </tr>
            </thead>
        `;

        return `<table class="w-full text-left border-collapse text-xs">${head}${body}</table>`;
    };

    /** Toggle buka/tutup section dengan klik pada header section. */
    const bindSectionToggle = (container, collapsedSet = null) => {
        if (!container || container.dataset.ppToggleBound === '1') return;
        container.dataset.ppToggleBound = '1';
        container.addEventListener('click', (e) => {
            const header = e.target?.closest?.('[data-pp-sec-toggle]');
            if (!header || !container.contains(header)) return;
            const secId = header.dataset.ppSecToggle;
            const rows = container.querySelectorAll(`[data-pp-sec="${secId}"]`);
            const willCollapse = !(rows[0]?.classList.contains('hidden'));
            rows.forEach((r) => r.classList.toggle('hidden', willCollapse));
            header.querySelector('[data-pp-chevron]')?.classList.toggle('-rotate-90', willCollapse);
            const set = typeof collapsedSet === 'function' ? collapsedSet() : collapsedSet;
            if (set) {
                if (willCollapse) set.add(secId); else set.delete(secId);
            }
        });
    };

    /**
     * Tabel baris item Receiving Report, dikelompokkan per dokumen dengan subtotal.
     * Dipaginasi per dokumen: satu bulan bisa ribuan baris, merender semuanya membuat halaman macet.
     */
    const RECEIVING_DOCS_PER_PAGE = 25;
    const renderReceivingLinesTable = (lines, search = '', page = 0) => {
        const q = search.trim().toLowerCase();
        const visible = (lines || []).filter((l) => !q || `${l.document_number} ${l.supplier_name} ${l.part_number} ${l.item_name} ${l.document_date}`.toLowerCase().includes(q));
        if (visible.length === 0) {
            return `<div class="py-10 text-center text-xs text-slate-500 dark:text-slate-400">${t('Tidak ada baris yang cocok dengan filter.', 'No rows match the current filter.')}</div>`;
        }

        const docs = new Map();
        visible.forEach((l) => {
            const key = `${l.document_serial}`;
            if (!docs.has(key)) docs.set(key, { head: l, rows: [], total: 0, issue: false });
            const d = docs.get(key);
            d.rows.push(l);
            d.total += Number(l.amount) || 0;
            d.issue = d.issue || Boolean(l.has_issue);
        });

        const allDocs = Array.from(docs.values());
        const pageCount = Math.ceil(allDocs.length / RECEIVING_DOCS_PER_PAGE);
        const current = Math.min(Math.max(page, 0), pageCount - 1);
        const first = current * RECEIVING_DOCS_PER_PAGE;
        const pageDocs = allDocs.slice(first, first + RECEIVING_DOCS_PER_PAGE);

        const pagerButton = (target, label, ariaLabel, disabled) => `<button type="button" data-pp-lines-page="${target}" aria-label="${escapeHtml(ariaLabel)}" ${disabled ? 'disabled' : ''}
            class="px-3 py-1 rounded-lg border border-slate-200 dark:border-white/10 font-bold text-navy dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-white/5 cursor-pointer disabled:opacity-40 disabled:cursor-default">${label}</button>`;
        const pager = `
            <div class="sticky bottom-0 flex items-center justify-between gap-2 px-3 py-2 bg-white dark:bg-[#161F2E] border-t border-slate-200 dark:border-white/10 text-2xs">
                <span class="font-mono-num text-slate-500 dark:text-slate-400">${t('Dokumen', 'Documents')} ${first + 1}–${first + pageDocs.length} ${t('dari', 'of')} ${allDocs.length}</span>
                <span class="flex items-center gap-2">
                    ${pagerButton(current - 1, '&lsaquo;', t('Halaman sebelumnya', 'Previous page'), current === 0)}
                    <span class="font-mono-num font-semibold text-navy dark:text-white">${current + 1} / ${pageCount}</span>
                    ${pagerButton(current + 1, '&rsaquo;', t('Halaman berikutnya', 'Next page'), current === pageCount - 1)}
                </span>
            </div>`;

        const body = pageDocs.map((d) => `
            <tr class="bg-slate-50/80 dark:bg-white/[0.04] border-t border-slate-200/80 dark:border-white/10">
                <td colspan="4" class="py-2 px-3">
                    <span class="font-mono-num font-bold text-navy dark:text-white">${escapeHtml(d.head.document_number)}</span>
                    <span class="font-mono-num text-2xs text-slate-400">#${escapeHtml(d.head.document_serial)}</span>
                    <span class="text-slate-400 mx-1">&bull;</span>
                    <span class="font-mono-num text-slate-600 dark:text-slate-300">${escapeHtml(d.head.document_date)}</span>
                    <span class="text-slate-400 mx-1">&bull;</span>
                    <span class="font-semibold text-slate-700 dark:text-slate-200">${escapeHtml(d.head.supplier_name)}</span>
                    ${d.issue ? `<span class="ml-2 px-1.5 py-0.5 rounded-full bg-amber-50 dark:bg-amber-500/15 text-amber-800 dark:text-amber-300 text-2xs font-semibold" title="${escapeHtml(t('Jumlah item tidak sama dengan subtotal di file; periksa file asli.', 'Item total does not match the file subtotal; check the source file.'))}">${t('Perlu dicek', 'Check')}</span>` : ''}
                </td>
                <td colspan="2" class="py-2 px-3 text-right font-mono-num font-bold text-navy dark:text-white">${fmtRp(d.total)}</td>
            </tr>
            ${d.rows.map((l) => `
                <tr class="text-slate-700 dark:text-slate-300 hover:bg-teal/[0.05]">
                    <td class="py-1.5 pl-6 pr-3 font-mono-num text-slate-500">${escapeHtml(l.part_number)}</td>
                    <td class="py-1.5 px-3">${escapeHtml(l.item_name)}</td>
                    <td class="py-1.5 px-3 text-right font-mono-num whitespace-nowrap">${fmtNum(l.quantity, 2)} ${escapeHtml(l.unit || '')}</td>
                    <td class="py-1.5 px-3 text-right font-mono-num whitespace-nowrap">${fmtRp(l.price)}</td>
                    <td class="py-1.5 px-3"></td>
                    <td class="py-1.5 px-3 text-right font-mono-num whitespace-nowrap">${fmtRp(l.amount)}</td>
                </tr>
            `).join('')}
        `).join('');

        return `
            <table class="w-full text-left border-collapse text-xs">
                <thead class="sticky top-0 z-10 bg-slate-100 dark:bg-[#1E293B] text-2xs uppercase tracking-wider text-slate-600 dark:text-slate-300">
                    <tr>
                        <th class="py-2 px-3 font-bold">Part Number</th>
                        <th class="py-2 px-3 font-bold">Item</th>
                        <th class="py-2 px-3 font-bold text-right">Qty</th>
                        <th class="py-2 px-3 font-bold text-right">${t('Harga', 'Price')}</th>
                        <th class="py-2 px-3"></th>
                        <th class="py-2 px-3 font-bold text-right">${t('Nilai', 'Amount')}</th>
                    </tr>
                </thead>
                <tbody>${body}</tbody>
            </table>
            ${pager}
        `;
    };

    /** Render ke wadah dan ingat datanya, supaya tombol halaman bisa merender ulang. */
    const paintReceivingLines = (container, lines, search = '', page = 0) => {
        container.ppLines = { lines, search };
        container.innerHTML = renderReceivingLinesTable(lines, search, page);
        container.scrollTop = 0;
    };

    document.addEventListener('click', (e) => {
        const button = e.target?.closest?.('[data-pp-lines-page]');
        const container = button?.closest('[data-pp-lines-table]');
        if (container?.ppLines) {
            paintReceivingLines(container, container.ppLines.lines, container.ppLines.search, Number(button.dataset.ppLinesPage));
        }
    });

    const CELL_HIGHLIGHT_CLASSES = ['ring-2', 'ring-navy', 'dark:ring-white'];

    const modules = moduleRoots.map((root) => ({
        root,
        type: String(root.dataset.reportType || 'DRR').toUpperCase(),
        viewedDay: root.dataset.viewedDay || '',
        selectedUploadDay: root.dataset.uploadDay || '',
        previewToken: null,
        previewItems: [],
        previewStates: {},
        selectedIds: new Set(),
        q: (role) => root.querySelector(`[data-pp-role="${role}"]`),
    }));

    const highlightCalendarDays = (mod, days) => {
        const targets = new Set((Array.isArray(days) ? days : [days]).filter(Boolean));
        mod.root.querySelectorAll('[data-cell]').forEach((cell) => {
            const active = targets.has(cell.dataset.cell);
            CELL_HIGHLIGHT_CLASSES.forEach((cls) => cell.classList.toggle(cls, active));
            if (active) {
                cell.setAttribute('aria-current', 'date');
            } else {
                cell.removeAttribute('aria-current');
            }
        });
    };

    const syncUploadHighlight = (mod) => {
        const previewDays = mod.previewItems
            .filter((item) => item.ok && item.report_date)
            .map((item) => String(item.report_date).slice(0, 10));
        highlightCalendarDays(mod, previewDays.length > 0 ? previewDays : mod.selectedUploadDay);
    };

    const switchSubtab = (mod, subtabKey) => {
        mod.root.querySelectorAll('.pp-subtab-panel').forEach((panel) => {
            panel.classList.toggle('hidden', panel.dataset.ppPanel !== subtabKey);
        });
        mod.root.querySelectorAll('.pp-subtab-btn').forEach((btn) => {
            const active = btn.dataset.ppSubtab === subtabKey;
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });

        if (subtabKey === 'upload') {
            syncUploadHighlight(mod);
        } else {
            highlightCalendarDays(mod, mod.viewedDay);
        }

        // `view` dan `date` hanya untuk membuka halaman: kalau ditinggal, refresh melempar kembali ke tab lama.
        const url = new URL(window.location.href);
        url.searchParams.delete('view');
        if (subtabKey !== 'upload') {
            url.searchParams.delete('date');
        }
        window.history.replaceState(window.history.state, '', url);
    };

    const renderQueue = (mod) => {
        // Halaman laporan hanya menampilkan antrean laporannya; badge menu memakai seluruh antrean.
        const mine = queueItems.filter((u) => u.can_review);
        const here = mine.filter((u) => mod.type === 'ALL' || u.report_type === mod.type);
        const waitingForMe = here.length;
        const pill = mod.q('approval-pill');
        if (pill) {
            pill.textContent = String(waitingForMe);
            pill.classList.toggle('hidden', waitingForMe <= 0);
        }
        document.querySelectorAll('[data-pp-badge]').forEach((badge) => {
            const key = badge.dataset.ppBadge;
            const count = key === 'DATA_HUB' ? mine.length : mine.filter((u) => u.report_type === key).length;
            badge.textContent = String(count);
            badge.classList.toggle('hidden', count <= 0);
        });

        // Approval Queue
        const approvalList = mod.q('approval-list');
        if (approvalList) {
            const queue = here;
            if (queue.length === 0) {
                approvalList.innerHTML = `
                    <div class="rounded-xl border border-dashed border-slate-200 dark:border-white/15 py-10 text-center text-xs text-slate-500 dark:text-slate-400">
                        ${t('Tidak ada unggahan yang menunggu persetujuan Anda saat ini.', 'There are no uploads waiting for your approval right now.')}
                    </div>
                `;
            } else {
                approvalList.innerHTML = queue.map((u) => `
                    <div class="rounded-xl border border-amber-200/80 dark:border-amber-400/20 bg-amber-50/30 dark:bg-amber-500/5 p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                        <div class="space-y-1.5 min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                ${typeBadge(u.report_type, u.report_label)}
                                <span class="font-mono-num text-xs font-bold text-navy dark:text-white">${escapeHtml(slotText(u))}</span>
                                <span class="text-2xs font-mono-num px-1.5 py-0.5 rounded bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300">${t('Versi', 'Version')} ${u.version}</span>
                                <span class="text-xs text-slate-600 dark:text-slate-300 truncate">${escapeHtml(u.original_filename)}</span>
                            </div>
                            <div class="text-2xs text-slate-500 dark:text-slate-400">
                                ${t('Diunggah oleh', 'Uploaded by')} <span class="font-semibold text-slate-700 dark:text-slate-200">${escapeHtml(u.uploader_name || '-')}</span>
                                (${escapeHtml(u.created_at || '-')})
                            </div>
                            <div class="pt-1">${renderKeyFiguresInline(u.highlights)}</div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <a href="${routes.report}/${u.id}"
                                class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-transparent hover:bg-slate-50 text-xs font-semibold text-navy dark:text-slate-200 transition cursor-pointer">
                                ${t('Buka Laporan', 'Open Report')}
                            </a>
                            <button type="button" data-pp-action="approve" data-pp-id="${u.id}"
                                class="px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition cursor-pointer">
                                ${t('Setujui', 'Approve')}
                            </button>
                        </div>
                    </div>
                `).join('');
            }
        }
    };

    const renderPager = (mod) => {
        const pager = mod.q('history-pager');
        if (!pager) return;
        if (!historyMeta || historyMeta.total === 0) {
            pager.innerHTML = '';
            return;
        }
        const button = (page, label, aria, disabled) => `<button type="button" data-pp-history-page="${page}" aria-label="${escapeHtml(aria)}" ${disabled ? 'disabled' : ''}
            class="min-w-8 h-8 px-2 rounded-lg border border-slate-200 dark:border-white/10 font-bold text-navy dark:text-slate-200 hover:border-crimson cursor-pointer disabled:opacity-40 disabled:cursor-default">${label}</button>`;
        pager.innerHTML = `
            <span class="font-mono-num text-slate-500 dark:text-slate-400">${historyMeta.from}–${historyMeta.to} ${t('dari', 'of')} ${historyMeta.total} ${t('unggahan', 'uploads')}</span>
            <span class="flex items-center gap-2">
                ${button(historyMeta.current_page - 1, '&lsaquo;', t('Halaman sebelumnya', 'Previous page'), historyMeta.current_page === 1)}
                <span class="font-mono-num font-semibold text-navy dark:text-white">${historyMeta.current_page} / ${historyMeta.last_page}</span>
                ${button(historyMeta.current_page + 1, '&rsaquo;', t('Halaman berikutnya', 'Next page'), historyMeta.current_page === historyMeta.last_page)}
            </span>
        `;
    };

    const renderHistory = (mod) => {
        const tbody = mod.q('history-tbody');
        if (!tbody) return;

        if (historyItems.length === 0) {
            const hasFilter = Boolean(
                mod.q('filter-type')?.value
                || mod.q('filter-status')?.value
                || mod.q('filter-search')?.value.trim()
            );
            const canUpload = Boolean(mod.root.querySelector('[data-pp-tab="upload"]'));
            tbody.innerHTML = `
                <tr>
                    <td colspan="6" class="py-10 px-4 text-center text-xs text-slate-500 dark:text-slate-400">
                        <div>${hasFilter
                            ? t('Belum ada riwayat unggah yang cocok dengan filter.', 'No uploads match the selected filters.')
                            : t('Belum ada riwayat unggah Power Pro.', 'No Power Pro uploads yet.')}</div>
                        ${!hasFilter && canUpload ? `
                            <button type="button" data-pp-tab="upload"
                                class="mt-3 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-crimson-dark hover:bg-crimson text-white text-xs font-semibold cursor-pointer">
                                ${t('Unggah Laporan Pertama', 'Upload First Report')}
                            </button>
                        ` : ''}
                    </td>
                </tr>
            `;
        } else {
                tbody.innerHTML = historyItems.map((u) => `
                    <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.02] transition ${mod.selectedIds.has(u.id) ? 'bg-rose-50/60 dark:bg-rose-500/5' : ''}">
                        <td class="py-3 pl-3 pr-1 w-8">
                            ${u.can_delete ? `
                                <input type="checkbox" data-pp-select-id="${u.id}" ${mod.selectedIds.has(u.id) ? 'checked' : ''}
                                    class="rounded border-slate-300 text-crimson-dark focus:ring-rose-300 cursor-pointer"
                                    aria-label="${escapeHtml(t('Pilih unggahan', 'Select upload'))} ${escapeHtml(u.report_label || '')} ${escapeHtml(slotText(u))}">
                            ` : ''}
                        </td>
                        <td class="py-3 px-3 space-y-1">
                            <div>${typeBadge(u.report_type, u.report_label)}</div>
                            <div class="font-mono-num font-bold text-navy dark:text-white whitespace-nowrap">${escapeHtml(slotText(u))}</div>
                        </td>
                        <td class="py-3 px-3">
                            <div class="font-semibold text-navy dark:text-slate-100 max-w-[220px] truncate" title="${escapeHtml(u.original_filename)}">${escapeHtml(u.original_filename)}</div>
                            <div class="text-2xs text-slate-500 dark:text-slate-400">${t('Versi', 'Version')} ${u.version} &middot; ${escapeHtml(u.created_at || '-')}</div>
                            <div class="text-2xs text-slate-400">${t('oleh', 'by')} ${escapeHtml(u.uploader_name || '-')}${u.reviewer_name && u.reviewer_name !== u.uploader_name ? ` &middot; ${t('diperiksa', 'reviewed by')} ${escapeHtml(u.reviewer_name)}` : ''}</div>
                        </td>
                        <td class="py-3 px-3">${renderKeyFiguresInline(u.highlights, 1)}</td>
                        <td class="py-3 px-3">
                            <div class="space-y-1">
                                ${statusBadge(u.status, u.status_label)}
                                ${u.review_note ? `<div class="text-2xs text-slate-500 dark:text-slate-400 max-w-[200px] break-words">"${escapeHtml(u.review_note)}"</div>` : ''}
                            </div>
                        </td>
                        <td class="py-3 px-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1.5">
                                <a href="${routes.report}/${u.id}"
                                    class="px-2.5 py-1 rounded-lg border border-slate-200 dark:border-white/15 hover:bg-slate-100 dark:hover:bg-white/10 text-2xs font-semibold text-navy dark:text-slate-200 cursor-pointer">
                                    ${t('Lihat', 'View')}
                                </a>
                                ${u.can_submit ? `
                                    <button type="button" data-pp-action="submit" data-pp-id="${u.id}"
                                        class="px-2.5 py-1 rounded-lg bg-navy hover:bg-navy-light text-white text-2xs font-semibold cursor-pointer">
                                        ${t('Ajukan', 'Submit')}
                                    </button>
                                ` : ''}
                                ${u.can_review ? `
                                    <button type="button" data-pp-action="approve" data-pp-id="${u.id}"
                                        class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-2xs font-semibold cursor-pointer">
                                        ${t('Setujui', 'Approve')}
                                    </button>
                                ` : ''}
                                ${u.can_delete ? `
                                    <button type="button" data-pp-action="delete" data-pp-id="${u.id}"
                                        class="px-2 py-1 rounded-lg text-slate-400 hover:text-crimson-dark dark:hover:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-500/10 text-2xs font-semibold cursor-pointer">
                                        ${t('Hapus', 'Delete')}
                                    </button>
                                ` : ''}
                            </div>
                        </td>
                    </tr>
                `).join('');
        }

        // Pilihan hapus massal hanya berlaku untuk baris di halaman yang sedang tampil.
        const deletableIds = historyItems.filter((u) => u.can_delete).map((u) => u.id);
        mod.selectedIds.forEach((id) => {
            if (!deletableIds.includes(id)) mod.selectedIds.delete(id);
        });

        const selectAll = mod.q('select-all');
        if (selectAll) {
            selectAll.disabled = deletableIds.length === 0;
            selectAll.checked = deletableIds.length > 0 && mod.selectedIds.size === deletableIds.length;
            selectAll.indeterminate = mod.selectedIds.size > 0 && mod.selectedIds.size < deletableIds.length;
        }
        mod.q('bulk-bar')?.classList.toggle('hidden', mod.selectedIds.size === 0);
        const bulkCount = mod.q('bulk-count');
        if (bulkCount) bulkCount.textContent = String(mod.selectedIds.size);
        renderPager(mod);
    };

    const fetchUploads = async (params) => {
        const res = await fetch(`${routes.index}?${new URLSearchParams(params)}`, { headers: { Accept: 'application/json' } });
        return res.ok ? res.json() : null;
    };

    const loadHistory = async (mod, page = mod.historyPage || 1) => {
        const params = { page: String(page) };
        const type = mod.q('filter-type')?.value;
        const status = mod.q('filter-status')?.value;
        const search = mod.q('filter-search')?.value.trim();
        if (type) params.type = type;
        if (status) params.status = status;
        if (search) params.q = search;

        const request = (mod.historyRequest = (mod.historyRequest || 0) + 1);
        const data = await fetchUploads(params).catch(() => null);
        if (!data || request !== mod.historyRequest) return;
        // Halaman terakhir bisa kosong setelah penghapusan: mundur satu kali.
        if (data.uploads.length === 0 && data.meta.current_page > data.meta.last_page) {
            await loadHistory(mod, data.meta.last_page);
            return;
        }

        mod.historyPage = data.meta.current_page;
        historyItems = data.uploads;
        historyMeta = data.meta;
        renderHistory(mod);
    };

    const loadQueue = async (mod) => {
        if (mod.root.dataset.canReview !== '1') return;
        const data = await fetchUploads({ status: 'waiting_approval', per_page: '100' }).catch(() => null);
        if (!data) return;
        queueItems = data.uploads;
        renderQueue(mod);
    };

    const reload = (mod) => Promise.all([loadHistory(mod), loadQueue(mod)]);

    /** Setelah data berubah: daftar laporan perlu dimuat ulang, riwayat & antrean diambil lagi. */
    const afterChange = () => {
        serverViewsStale = true;
        modules.forEach(reload);
    };

    /** Pencarian untuk daftar laporan dan daftar pilihan unggah. */
    const applyFilter = (scope) => {
        const query = scope.querySelector('[data-filter-input]')?.value.trim().toLowerCase() || '';
        let visible = 0;

        scope.querySelectorAll('[data-filter-item]').forEach((item) => {
            const show = !query || (item.dataset.search || '').includes(query);
            item.classList.toggle('hidden', !show);
            if (show) visible += 1;
        });
        scope.querySelector('[data-filter-empty]')?.classList.toggle('hidden', visible > 0);
    };

    const syncUploadStepUi = (mod) => {
        const hasPreview = mod.previewItems.length > 0;
        const dropzone = mod.q('dropzone');
        const step1 = mod.root.querySelector('[data-pp-step="1"]');
        const step2 = mod.root.querySelector('[data-pp-step="2"]');

        // Saat pratinjau tampil, sembunyikan dropzone besar agar pengguna langsung fokus ke hasil validasi & tombol terbitkan.
        dropzone?.classList.toggle('hidden', hasPreview);

        if (step1) {
            step1.className = hasPreview
                ? 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 transition'
                : 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-navy text-white transition';
            const num1 = step1.querySelector('[data-pp-step-num]');
            if (num1) num1.textContent = hasPreview ? '✓' : '1';
        }
        if (step2) {
            step2.className = hasPreview
                ? 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-navy text-white transition'
                : 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100 dark:bg-white/5 text-slate-400 transition';
        }
    };

    const syncPublishButton = (mod) => {
        const publishBtn = mod.q('commit-publish');
        if (!publishBtn) return;
        const checkedCount = mod.root.querySelectorAll('.pp-preview-check:checked').length;
        publishBtn.disabled = checkedCount === 0;
        publishBtn.textContent = checkedCount > 0
            ? t(`Terbitkan (${checkedCount} File)`, `Publish (${checkedCount} File${checkedCount > 1 ? 's' : ''})`)
            : t('Pilih File Dulu', 'Select a File');
    };

    const renderPreviewItems = (mod) => {
        const area = mod.q('preview-area');
        const listEl = mod.q('preview-list');
        const metaEl = mod.q('preview-meta');
        const commitBar = mod.q('commit-bar');
        if (!area || !listEl || !metaEl || !commitBar) return;

        syncUploadStepUi(mod);

        if (mod.previewItems.length === 0) {
            area.classList.add('hidden');
            return;
        }

        const validItems = mod.previewItems.filter((i) => i.ok);
        const errorItems = mod.previewItems.filter((i) => !i.ok);

        area.classList.remove('hidden');
        metaEl.textContent = t(
            `${validItems.length} file siap diterbitkan`,
            `${validItems.length} file(s) ready to publish`
        ) + (errorItems.length ? t(` · ${errorItems.length} ditolak`, ` · ${errorItems.length} rejected`) : '');
        commitBar.classList.toggle('hidden', validItems.length === 0 || !mod.previewToken);

        listEl.innerHTML = mod.previewItems.map((item) => {
            if (!item.ok) {
                return `
                    <div class="rounded-xl border border-rose-200 dark:border-rose-400/30 bg-rose-50/80 dark:bg-rose-500/10 p-4 space-y-1">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-crimson-dark dark:text-rose-300">${escapeHtml(item.original_filename)}</span>
                            <span class="text-2xs font-mono-num px-2 py-0.5 rounded-full bg-rose-100 dark:bg-rose-500/20 text-crimson-dark dark:text-rose-200 font-semibold">${t('Ditolak', 'Rejected')}</span>
                        </div>
                        <p class="text-xs text-rose-800 dark:text-rose-200">${escapeHtml(item.error)}</p>
                    </div>
                `;
            }

            const s = item.summary || {};
            const kpis = item.highlights || [];

            return `
                <div class="rounded-xl border border-slate-200/80 dark:border-white/10 bg-slate-50/50 dark:bg-white/[0.02] p-4 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label class="flex items-center gap-2.5 cursor-pointer min-w-0">
                            <input type="checkbox" class="pp-preview-check rounded border-slate-300 text-navy focus:ring-teal" value="${item.index}" checked>
                            ${typeBadge(item.report_type, item.report_label)}
                            <span class="font-mono-num text-xs font-bold text-navy dark:text-white">${escapeHtml(slotText(item))}</span>
                            <span class="text-xs font-semibold text-slate-700 dark:text-slate-200 truncate">${escapeHtml(item.original_filename)}</span>
                        </label>
                        <div class="flex items-center gap-1.5 text-2xs font-mono-num">
                            ${item.publishes_immediately
                                ? `<span class="px-2 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 font-sans font-semibold">${t('Langsung terbit', 'Publishes immediately')}</span>`
                                : `<span class="px-2 py-0.5 rounded-full bg-amber-50 dark:bg-amber-500/15 text-amber-800 dark:text-amber-300 font-sans font-semibold">${t('Menunggu persetujuan HOD', 'Needs HOD approval')}</span>`}
                            <span class="px-2 py-0.5 rounded-full bg-navy/10 dark:bg-teal/15 text-navy dark:text-teal font-sans font-bold">${t('Versi', 'Version')} ${item.next_version}</span>
                        </div>
                    </div>

                    ${item.is_revision ? `
                        <div class="rounded-lg bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-400/25 px-3 py-2 text-2xs text-amber-800 dark:text-amber-200 font-medium">
                            ${item.has_approved_version
                                ? t(
                                    `Peringatan Revisi: ${item.report_label} ${slotText(item)} sudah terbit. Saat versi ${item.next_version} terbit, versi lama otomatis berubah menjadi Digantikan.`,
                                    `Revision Warning: ${item.report_label} ${slotText(item)} is already published. Once version ${item.next_version} is published, the older version becomes Superseded.`
                                )
                                : t(
                                    `Peringatan Revisi: ${item.report_label} ${slotText(item)} sudah pernah diunggah. File ini disimpan sebagai versi ${item.next_version}.`,
                                    `Revision Warning: ${item.report_label} ${slotText(item)} was uploaded before. This file will be stored as version ${item.next_version}.`
                                )}
                            ${item.duplicate_hash_warning ? ' ' + t('(Hash file identik dengan unggahan sebelumnya.)', '(Identical file SHA-256 hash detected.)') : ''}
                        </div>
                    ` : ''}

                    ${item.validation && item.validation.checked_count > 0 ? (item.validation.status === 'matched' ? `
                        <div class="rounded-lg bg-emerald-50/80 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-400/25 px-3 py-2 text-2xs text-emerald-800 dark:text-emerald-200 font-medium flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0" aria-hidden="true"></span>
                            <span>${t(`Validasi Data: ${item.validation.checked_count} pengecekan total sesuai dengan file sumber.`, `Data Validation: ${item.validation.checked_count} total check(s) matched the source file.`)}</span>
                        </div>
                    ` : `
                        <div class="rounded-lg bg-amber-50 dark:bg-amber-500/15 border border-amber-300 dark:border-amber-400/30 px-3 py-2.5 text-2xs text-amber-900 dark:text-amber-200 space-y-1.5">
                            <div class="font-bold flex items-center gap-2">
                                <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0" aria-hidden="true"></span>
                                <span>${t(`Validasi Data: Terdeteksi ${item.validation.warning_count} selisih antara total sumber dan hasil impor.`, `Data Validation: ${item.validation.warning_count} discrepancy(ies) detected between source total and imported sum.`)}</span>
                            </div>
                            <ul class="space-y-0.5 pl-4 list-disc">
                                ${(item.validation.checks || []).filter((c) => !c.matched).map((c) => `
                                    <li>${escapeHtml(isEn ? c.label_en : c.label_id)}: ${t('Sumber', 'Source')} <span class="font-mono-num font-bold">${c.unit === 'money' ? fmtRp(c.source_total) : fmtNum(c.source_total, 2)}</span> vs ${t('Hasil impor', 'Imported')} <span class="font-mono-num font-bold">${c.unit === 'money' ? fmtRp(c.imported_total) : fmtNum(c.imported_total, 2)}</span> (${t('selisih', 'diff')} <span class="font-mono-num font-bold">${c.unit === 'money' ? fmtRp(c.variance) : fmtNum(c.variance, 2)}</span>)</li>
                                `).join('')}
                            </ul>
                        </div>
                    `) : ''}

                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5">
                        ${kpis.map((kpi) => `
                            <div class="rounded-lg bg-white dark:bg-[#161F2E] border border-slate-200/70 dark:border-white/10 px-3 py-2">
                                <div class="text-2xs text-slate-400">${escapeHtml(kpi.label)}</div>
                                <div class="mt-0.5 text-xs font-mono-num font-bold text-navy dark:text-white">${escapeHtml(kpi.value)}</div>
                            </div>
                        `).join('')}
                    </div>

                    ${Array.isArray(item.lines) && item.lines.length > 0 ? `
                        <div class="pt-3 border-t border-slate-200/70 dark:border-white/10 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                ${s.issue_document_count > 0
                                    ? `<span class="text-2xs font-semibold text-amber-800 dark:text-amber-300">${t(`${s.issue_document_count} dokumen perlu dicek (jumlah item tidak sama dengan subtotal file).`, `${s.issue_document_count} document(s) need checking (item total differs from file subtotal).`)}</span>`
                                    : `<span class="text-2xs font-semibold text-emerald-700 dark:text-emerald-300">${t('Semua subtotal dokumen cocok.', 'All document subtotals match.')}</span>`}
                                <button type="button" data-pp-lines-toggle="${item.index}"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-teal/30 bg-teal/5 hover:bg-teal/10 text-xs font-semibold text-teal transition cursor-pointer">
                                    ${t(`Lihat Data Lengkap (${item.lines.length} baris)`, `View Full Data (${item.lines.length} rows)`)}
                                </button>
                            </div>
                            <div data-pp-lines-panel="${item.index}" class="hidden space-y-2">
                                <input type="search" data-pp-lines-search="${item.index}" placeholder="${escapeHtml(t('Cari dokumen / supplier / item...', 'Search document / supplier / item...'))}"
                                    class="w-64 px-2.5 py-1.5 text-2xs rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#0F172A] text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal">
                                <div data-pp-lines-table="${item.index}" class="max-h-[62vh] overflow-auto rounded-xl border border-slate-200/80 dark:border-white/10 bg-white dark:bg-[#161F2E]"></div>
                            </div>
                        </div>
                    ` : ''}

                    ${Array.isArray(item.metrics) && item.metrics.length > 0 ? `
                        <div class="pt-3 border-t border-slate-200/70 dark:border-white/10 space-y-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <button type="button" data-pp-preview-toggle="${item.index}" aria-expanded="false"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-teal/30 bg-teal/5 hover:bg-teal/10 text-xs font-semibold text-teal transition cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18M10 3v18M4 3h16a1 1 0 011 1v16a1 1 0 01-1 1H4a1 1 0 01-1-1V4a1 1 0 011-1z"/></svg>
                                    <span data-pp-preview-toggle-label>${t(`Lihat Data Lengkap (${item.metrics.length} baris)`, `View Full Data (${item.metrics.length} rows)`)}</span>
                                </button>
                            </div>
                            <div data-pp-preview-full="${item.index}" class="hidden space-y-2.5">
                                <div data-pp-preview-groups="${item.index}" class="flex flex-wrap items-center gap-1.5"></div>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <div class="inline-flex rounded-xl bg-slate-100 dark:bg-white/5 p-0.5 text-2xs font-semibold">
                                            <button type="button" data-pp-preview-rowfilter="${item.index}" data-pp-val="all" class="px-2.5 py-1 rounded-lg bg-white dark:bg-[#2C374B] text-navy dark:text-white shadow-2xs cursor-pointer">${t('Semua Baris', 'All Rows')}</button>
                                            <button type="button" data-pp-preview-rowfilter="${item.index}" data-pp-val="summary" class="px-2.5 py-1 rounded-lg text-slate-500 cursor-pointer">${t('Subtotal & Total', 'Subtotals & Totals')}</button>
                                            <button type="button" data-pp-preview-rowfilter="${item.index}" data-pp-val="detail" class="px-2.5 py-1 rounded-lg text-slate-500 cursor-pointer">Detail</button>
                                        </div>
                                        <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-2xs font-semibold text-slate-600 dark:text-slate-300 cursor-pointer select-none">
                                            <input type="checkbox" data-pp-preview-hidezero="${item.index}" class="rounded border-slate-300 text-teal focus:ring-teal">
                                            <span>${t('Sembunyikan baris 0', 'Hide zero rows')}</span>
                                        </label>
                                        <div class="inline-flex items-center gap-1 text-2xs font-semibold">
                                            <button type="button" data-pp-preview-expand="${item.index}" class="px-2 py-1 rounded-lg border border-slate-200 dark:border-white/10 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-white/5 cursor-pointer">${t('Buka Semua', 'Expand All')}</button>
                                            <button type="button" data-pp-preview-collapse="${item.index}" class="px-2 py-1 rounded-lg border border-slate-200 dark:border-white/10 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-white/5 cursor-pointer">${t('Tutup Semua', 'Collapse All')}</button>
                                        </div>
                                    </div>
                                    <input type="search" data-pp-preview-search="${item.index}" placeholder="${escapeHtml(t('Cari metrik / section...', 'Search metric / section...'))}"
                                        class="w-48 px-2.5 py-1.5 text-2xs rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#0F172A] text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-teal/25 focus:border-teal">
                                </div>
                                <div data-pp-preview-table="${item.index}" class="max-h-[62vh] overflow-auto rounded-xl border border-slate-200/80 dark:border-white/10 bg-white dark:bg-[#161F2E]"></div>
                            </div>
                        </div>
                    ` : ''}
                </div>
            `;
        }).join('');

        const getPreviewState = (idx) => {
            if (!mod.previewStates[idx]) {
                mod.previewStates[idx] = { rowFilter: 'all', groupFilter: 'all', hideZero: false, search: '', collapsed: new Set() };
            }
            return mod.previewStates[idx];
        };

        const renderPreviewTableFor = (idx) => {
            const tableWrap = listEl.querySelector(`[data-pp-preview-table="${idx}"]`);
            const groupsWrap = listEl.querySelector(`[data-pp-preview-groups="${idx}"]`);
            const previewItem = mod.previewItems.find((i) => String(i.index) === String(idx));
            if (!tableWrap || !previewItem) return;

            const st = getPreviewState(idx);
            const metrics = previewItem.metrics || [];
            const rType = previewItem.report_type || mod.type;

            if (groupsWrap) {
                groupsWrap.innerHTML = renderGroupTabs(metrics, rType, st.groupFilter, `data-pp-preview-group="${idx}" data-pp-group-val`);
            }

            tableWrap.innerHTML = renderGroupedMetricsTable(metrics, rType, {
                rowFilter: st.rowFilter,
                groupFilter: st.groupFilter,
                hideZero: st.hideZero,
                search: st.search,
                collapsed: st.collapsed,
                scope: `pv${idx}`,
            });
            bindSectionToggle(tableWrap, () => getPreviewState(idx).collapsed);
        };

        if (listEl.dataset.ppPreviewBound !== '1') {
            listEl.dataset.ppPreviewBound = '1';

            listEl.addEventListener('click', (e) => {
                const linesBtn = e.target?.closest?.('[data-pp-lines-toggle]');
                if (linesBtn) {
                    const idx = linesBtn.dataset.ppLinesToggle;
                    const panel = listEl.querySelector(`[data-pp-lines-panel="${idx}"]`);
                    const tableWrap = listEl.querySelector(`[data-pp-lines-table="${idx}"]`);
                    const previewItem = mod.previewItems.find((i) => String(i.index) === String(idx));
                    if (!panel || !tableWrap || !previewItem) return;
                    if (tableWrap.childElementCount === 0) paintReceivingLines(tableWrap, previewItem.lines);
                    panel.classList.toggle('hidden');
                    return;
                }

                const toggleBtn = e.target?.closest?.('[data-pp-preview-toggle]');
                if (toggleBtn) {
                    const idx = toggleBtn.dataset.ppPreviewToggle;
                    const panel = listEl.querySelector(`[data-pp-preview-full="${idx}"]`);
                    const tableWrap = listEl.querySelector(`[data-pp-preview-table="${idx}"]`);
                    if (!panel || !tableWrap) return;

                    const opening = panel.classList.contains('hidden');
                    if (opening && tableWrap.childElementCount === 0) {
                        renderPreviewTableFor(idx);
                    }
                    panel.classList.toggle('hidden', !opening);
                    toggleBtn.setAttribute('aria-expanded', opening ? 'true' : 'false');
                    const label = toggleBtn.querySelector('[data-pp-preview-toggle-label]');
                    const previewItem = mod.previewItems.find((i) => String(i.index) === String(idx));
                    const count = previewItem?.metrics?.length || 0;
                    if (label) {
                        label.textContent = opening
                            ? t('Sembunyikan Data Lengkap', 'Hide Full Data')
                            : t(`Lihat Data Lengkap (${count} baris)`, `View Full Data (${count} rows)`);
                    }
                    return;
                }

                const groupBtn = e.target?.closest?.('[data-pp-preview-group]');
                if (groupBtn) {
                    const idx = groupBtn.dataset.ppPreviewGroup;
                    getPreviewState(idx).groupFilter = groupBtn.dataset.ppGroupVal || 'all';
                    renderPreviewTableFor(idx);
                    return;
                }

                const rfBtn = e.target?.closest?.('[data-pp-preview-rowfilter]');
                if (rfBtn) {
                    const idx = rfBtn.dataset.ppPreviewRowfilter;
                    const val = rfBtn.dataset.ppVal || 'all';
                    getPreviewState(idx).rowFilter = val;
                    listEl.querySelectorAll(`[data-pp-preview-rowfilter="${idx}"]`).forEach((b) => {
                        const active = b.dataset.ppVal === val;
                        b.className = active
                            ? 'px-2.5 py-1 rounded-lg bg-white dark:bg-[#2C374B] text-navy dark:text-white shadow-2xs cursor-pointer'
                            : 'px-2.5 py-1 rounded-lg text-slate-500 cursor-pointer';
                    });
                    renderPreviewTableFor(idx);
                    return;
                }

                const expBtn = e.target?.closest?.('[data-pp-preview-expand]');
                if (expBtn) {
                    const idx = expBtn.dataset.ppPreviewExpand;
                    getPreviewState(idx).collapsed = new Set();
                    renderPreviewTableFor(idx);
                    return;
                }

                const colBtn = e.target?.closest?.('[data-pp-preview-collapse]');
                if (colBtn) {
                    const idx = colBtn.dataset.ppPreviewCollapse;
                    const tableWrap = listEl.querySelector(`[data-pp-preview-table="${idx}"]`);
                    const st = getPreviewState(idx);
                    st.collapsed = new Set();
                    tableWrap?.querySelectorAll('[data-pp-sec-toggle]').forEach((h) => st.collapsed.add(h.dataset.ppSecToggle));
                    renderPreviewTableFor(idx);
                }
            });

            listEl.addEventListener('change', (e) => {
                if (e.target?.classList?.contains('pp-preview-check')) {
                    syncPublishButton(mod);
                    return;
                }
                const hz = e.target?.closest?.('[data-pp-preview-hidezero]');
                if (!hz) return;
                const idx = hz.dataset.ppPreviewHidezero;
                getPreviewState(idx).hideZero = hz.checked;
                renderPreviewTableFor(idx);
            });

            listEl.addEventListener('input', (e) => {
                const linesSearch = e.target?.closest?.('[data-pp-lines-search]');
                if (linesSearch) {
                    const idx = linesSearch.dataset.ppLinesSearch;
                    const previewItem = mod.previewItems.find((i) => String(i.index) === String(idx));
                    const tableWrap = listEl.querySelector(`[data-pp-lines-table="${idx}"]`);
                    if (previewItem && tableWrap) paintReceivingLines(tableWrap, previewItem.lines, linesSearch.value || '');
                    return;
                }

                const input = e.target?.closest?.('[data-pp-preview-search]');
                if (!input) return;
                const idx = input.dataset.ppPreviewSearch;
                getPreviewState(idx).search = input.value || '';
                renderPreviewTableFor(idx);
            });
        }
        syncPublishButton(mod);

        // Bila hanya 1 file valid, langsung buka tabel pratinjaunya agar pengguna tidak perlu 1 klik tambahan.
        if (validItems.length === 1) {
            const firstIdx = validItems[0].index;
            const autoToggle = listEl.querySelector(`[data-pp-preview-toggle="${firstIdx}"]`)
                || listEl.querySelector(`[data-pp-lines-toggle="${firstIdx}"]`);
            autoToggle?.click();
        }
    };

    const handleFilesSelected = async (mod, fileList) => {
        if (!fileList || fileList.length === 0) return;

        const loadingEl = mod.q('preview-loading');
        const area = mod.q('preview-area');
        loadingEl?.classList.remove('hidden');
        area?.classList.add('hidden');

        const formData = new FormData();
        const selectedType = mod.root.querySelector('[data-pp-report-type]:checked')?.value;
        if (selectedType) formData.append('expected_type', selectedType);
        Array.from(fileList).forEach((f) => formData.append('files[]', f));

        try {
            const res = await fetch(routes.preview, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrf,
                    Accept: 'application/json',
                },
                body: formData,
            });
            const data = await res.json();

            mod.previewToken = data.preview_token || null;
            mod.previewItems = Array.isArray(data.items) ? data.items : [];
            mod.previewStates = {};
            renderPreviewItems(mod);
            syncUploadHighlight(mod);

            if (!res.ok) {
                toast(data.message || t('File ditolak saat validasi.', 'Files rejected during validation.'), 'error');
            } else if ((data.error_count || 0) > 0) {
                toast(
                    t(`${data.valid_count} file valid, ${data.error_count} file ditolak. Periksa detail di bawah.`, `${data.valid_count} valid, ${data.error_count} rejected.`),
                    'error'
                );
            } else {
                toast(t(`${data.valid_count} file siap diterbitkan.`, `${data.valid_count} file(s) ready to publish.`), 'success');
            }
        } catch (_) {
            toast(t('Gagal terhubung ke server saat preview.', 'Network error while previewing files.'), 'error');
        } finally {
            loadingEl?.classList.add('hidden');
            const input = mod.q('file-input');
            if (input) input.value = '';
        }
    };

    const commitPreview = async (mod) => {
        if (!mod.previewToken) return;

        const selected = Array.from(mod.root.querySelectorAll('.pp-preview-check:checked'))
            .map((cb) => Number(cb.value));

        if (selected.length === 0) {
            toast(t('Pilih minimal satu file valid untuk disimpan.', 'Select at least one valid file to save.'), 'error');
            return;
        }

        const publishBtn = mod.q('commit-publish');
        if (publishBtn) {
            publishBtn.disabled = true;
            publishBtn.textContent = t('Menerbitkan...', 'Publishing...');
        }

        try {
            const res = await fetch(routes.commit, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrf,
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                },
                body: JSON.stringify({
                    preview_token: mod.previewToken,
                    selected_indices: selected,
                }),
            });
            const data = await res.json();
            if (!res.ok) {
                toast(data.message || t('Gagal menyimpan laporan.', 'Failed to save reports.'), 'error');
                return;
            }

            mod.previewToken = null;
            mod.previewItems = [];
            mod.previewStates = {};
            renderPreviewItems(mod);
            afterChange();
            toast(data.message || t('Berhasil disimpan.', 'Saved successfully.'), 'success');
            switchSubtab(mod, 'history');
        } catch (_) {
            toast(t('Gagal menyimpan laporan.', 'Network error while saving reports.'), 'error');
        } finally {
            syncPublishButton(mod);
        }
    };

    const postUploadAction = async (id, actionPath, payload = {}) => {
        const res = await fetch(`${routes.base}/${id}/${actionPath}`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrf,
                'Content-Type': 'application/json',
                Accept: 'application/json',
            },
            body: JSON.stringify(payload),
        });
        const data = await res.json();
        if (!res.ok) {
            toast(data.message || t('Aksi gagal diproses.', 'Action failed.'), 'error');
            return null;
        }
        afterChange();
        toast(data.message || t('Berhasil diperbarui.', 'Updated successfully.'), 'success');
        return data;
    };

    const deleteConfirmText = (items) => {
        const lines = items.slice(0, 8).map((u) => `• ${u.report_label || ''} ${slotText(u)} (${t('versi', 'version')} ${u.version}) — ${u.status_label}`);
        if (items.length > 8) lines.push(t(`… dan ${items.length - 8} laporan lainnya`, `… and ${items.length - 8} more`));
        const approvedCount = items.filter((u) => u.status === 'approved').length;
        const warn = approvedCount > 0
            ? '\n\n' + t(
                `PERHATIAN: ${approvedCount} unggahan berstatus Terbit. Datanya akan hilang dari Executive Dashboard.`,
                `WARNING: ${approvedCount} upload(s) are Published. Their data will disappear from the Executive Dashboard.`
            )
            : '';
        return t(
            `Hapus ${items.length} unggahan berikut secara permanen (termasuk file XLS & seluruh datanya)?`,
            `Permanently delete the following ${items.length} upload(s) (including XLS files & all data)?`
        ) + '\n\n' + lines.join('\n') + warn;
    };

    const deleteUpload = async (id) => {
        const target = [...historyItems, ...queueItems].find((u) => u.id === id);
        if (!window.confirm(deleteConfirmText(target ? [target] : [{ report_label: '', report_date: '', version: '', status_label: '' }]))) return false;
        const res = await fetch(`${routes.base}/${id}`, {
            method: 'DELETE',
            headers: {
                'X-CSRF-TOKEN': csrf,
                Accept: 'application/json',
            },
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            toast(data.message || t('Gagal menghapus laporan.', 'Could not delete report.'), 'error');
            return false;
        }
        afterChange();
        toast(data.message || t('Laporan dihapus.', 'Report deleted.'), 'success');
        return true;
    };

    const bulkDeleteUploads = async (mod) => {
        const ids = Array.from(mod.selectedIds);
        if (ids.length === 0) return;
        const items = historyItems.filter((u) => mod.selectedIds.has(u.id));
        if (!window.confirm(deleteConfirmText(items))) return;

        const btn = mod.q('bulk-delete');
        if (btn) btn.disabled = true;
        try {
            const res = await fetch(`${routes.base}/bulk-delete`, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrf,
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                },
                body: JSON.stringify({ ids }),
            });
            const data = await res.json().catch(() => ({}));
            if (Array.isArray(data.deleted_ids) && data.deleted_ids.length > 0) {
                mod.selectedIds.clear();
                afterChange();
            }
            toast(
                data.message || (res.ok ? t('Laporan dihapus.', 'Reports deleted.') : t('Gagal menghapus laporan.', 'Could not delete reports.')),
                res.ok ? 'success' : 'error'
            );
        } catch (_) {
            toast(t('Gagal terhubung ke server saat menghapus.', 'Network error while deleting.'), 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    };

    // ------------------------------------------------------------------
    // Bind Events per Module
    // ------------------------------------------------------------------
    modules.forEach((mod) => {
        mod.root.querySelectorAll('.pp-subtab-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const key = btn.dataset.ppSubtab;
                if (serverViewsStale && key === 'data') {
                    const url = new URL(window.location.pathname.replace(/pms-report\/.*$/, ''), window.location.origin);
                    url.searchParams.set('tab', 'data_hub');
                    url.searchParams.set('report', mod.type);
                    url.searchParams.set('view', key);
                    window.location.assign(url);
                    return;
                }
                switchSubtab(mod, key);
            });
        });

        mod.root.querySelectorAll('[data-filter-scope]').forEach((scope) => {
            scope.querySelector('[data-filter-input]')?.addEventListener('input', () => applyFilter(scope));
        });

        // Tombol Unggah per baris dan tanggal kosong di kalender: buka unggah dengan laporan terpilih.
        mod.root.addEventListener('click', (e) => {
            const openUpload = e.target?.closest?.('[data-pp-open-upload]');
            if (openUpload) {
                if (openUpload.dataset.cell) {
                    mod.selectedUploadDay = openUpload.dataset.cell;
                }
                const radio = mod.root.querySelector(`[data-pp-report-type][value="${openUpload.dataset.ppOpenUpload}"]`);
                if (radio) {
                    radio.checked = true;
                    radio.dispatchEvent(new Event('change'));
                }
                switchSubtab(mod, 'upload');
                return;
            }

            const pageButton = e.target?.closest?.('[data-pp-history-page]');
            if (pageButton) loadHistory(mod, Number(pageButton.dataset.ppHistoryPage));
        });

        const dropzone = mod.q('dropzone');
        const fileInput = mod.q('file-input');
        if (dropzone && fileInput) {
            dropzone.addEventListener('click', () => fileInput.click());
            dropzone.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    fileInput.click();
                }
            });
            fileInput.addEventListener('change', (e) => handleFilesSelected(mod, e.target.files));

            ['dragenter', 'dragover'].forEach((evt) => {
                dropzone.addEventListener(evt, (e) => {
                    e.preventDefault();
                    dropzone.classList.add('border-crimson', 'bg-crimson/5');
                });
            });
            ['dragleave', 'drop'].forEach((evt) => {
                dropzone.addEventListener(evt, (e) => {
                    e.preventDefault();
                    dropzone.classList.remove('border-crimson', 'bg-crimson/5');
                });
            });
            dropzone.addEventListener('drop', (e) => {
                if (e.dataTransfer?.files?.length) {
                    handleFilesSelected(mod, e.dataTransfer.files);
                }
            });
        }

        // Pilih laporan di daftar kiri: ganti judul area unggah dan buang pratinjau laporan sebelumnya.
        mod.root.querySelectorAll('[data-pp-report-type]').forEach((radio) => {
            radio.addEventListener('change', () => {
                mod.root.querySelectorAll('[data-pp-report-head]').forEach((el) => {
                    el.classList.toggle('hidden', el.dataset.ppReportHead !== radio.value);
                });
                const label = mod.q('drop-label');
                if (label) label.textContent = radio.dataset.label;
                mod.previewToken = null;
                mod.previewItems = [];
                mod.previewStates = {};
                renderPreviewItems(mod);
            });
        });

        mod.q('add-more-files')?.addEventListener('click', () => {
            const fi = mod.q('file-input');
            if (fi) {
                fi.value = '';
                fi.click();
            }
        });

        mod.q('clear-preview')?.addEventListener('click', () => {
            mod.previewToken = null;
            mod.previewItems = [];
            mod.previewStates = {};
            const fi = mod.q('file-input');
            if (fi) fi.value = '';
            renderPreviewItems(mod);
            syncUploadHighlight(mod);
        });

        mod.q('commit-publish')?.addEventListener('click', () => commitPreview(mod));

        ['filter-type', 'filter-status'].forEach((role) => {
            mod.q(role)?.addEventListener('change', () => loadHistory(mod, 1));
        });
        let searchTimer = null;
        mod.q('filter-search')?.addEventListener('input', () => {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => loadHistory(mod, 1), 300);
        });

        mod.q('history-tbody')?.addEventListener('change', (e) => {
            const cb = e.target?.closest?.('[data-pp-select-id]');
            if (!cb) return;
            const id = Number(cb.dataset.ppSelectId);
            if (cb.checked) mod.selectedIds.add(id); else mod.selectedIds.delete(id);
            renderHistory(mod);
        });

        mod.q('select-all')?.addEventListener('change', (e) => {
            const checked = e.target.checked;
            mod.root.querySelectorAll('[data-pp-select-id]').forEach((cb) => {
                const id = Number(cb.dataset.ppSelectId);
                if (checked) mod.selectedIds.add(id); else mod.selectedIds.delete(id);
            });
            renderHistory(mod);
        });

        mod.q('bulk-clear')?.addEventListener('click', () => {
            mod.selectedIds.clear();
            renderHistory(mod);
        });

        mod.q('bulk-delete')?.addEventListener('click', () => bulkDeleteUploads(mod));

        mod.root.addEventListener('click', async (e) => {
            const btn = e.target?.closest?.('[data-pp-action]');
            if (!btn) return;
            const action = btn.dataset.ppAction;
            const id = Number(btn.dataset.ppId);
            if (!id) return;

            if (action === 'submit') {
                await postUploadAction(id, 'submit');
            } else if (action === 'approve') {
                await postUploadAction(id, 'approve');
            } else if (action === 'delete') {
                await deleteUpload(id);
            }
        });
    });

    // ------------------------------------------------------------------
    // Import Access (IT Admin): simpan langsung saat pilihan berubah.
    // ------------------------------------------------------------------
    document.querySelectorAll('[data-import-access-row]').forEach((row) => {
        row.addEventListener('change', async () => {
            const type = row.dataset.importAccessRow;
            const importer = row.querySelector('[data-import-access-field="importer"]')?.value;
            const requiresApproval = row.querySelector('[data-import-access-field="requires_approval"]')?.value === '1';
            row.querySelectorAll('select').forEach((el) => { el.disabled = true; });
            try {
                const res = await fetch(`${routes.importAccess}/${encodeURIComponent(type)}`, {
                    method: 'PUT',
                    headers: { 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: JSON.stringify({ importer, requires_approval: requiresApproval }),
                });
                const data = await res.json().catch(() => ({}));
                toast(data.message || (res.ok ? t('Hak Unggah disimpan.', 'Upload Access saved.') : t('Gagal menyimpan Hak Unggah.', 'Could not save Upload Access.')), res.ok ? 'success' : 'error');
            } catch (_) {
                toast(t('Gagal terhubung ke server.', 'Network error.'), 'error');
            } finally {
                row.querySelectorAll('select').forEach((el) => { el.disabled = false; });
            }
        });
    });

    modules.forEach(reload);
})();
