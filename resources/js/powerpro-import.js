// [POWERPRO-IMPORT] Modul interaktif untuk sub-menu Finance -> Daily Revenue Report (DRR)
// dan Front Office -> Room Statistic Report (RS).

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

    let uploads = Array.isArray(bootstrap.powerProUploads) ? [...bootstrap.powerProUploads] : [];
    let currentModalUpload = null;
    let currentModalMetrics = [];
    let currentModalRowFilter = 'all';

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

    const typeBadge = (type) => {
        const cls = type === 'DRR'
            ? 'bg-teal/10 text-teal border-teal/25'
            : 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-400/25';
        return `<span class="inline-flex items-center px-2 py-0.5 rounded-lg border font-mono-num text-2xs font-bold ${cls}">${escapeHtml(type)}</span>`;
    };

    const renderKeyFiguresInline = (reportType, summary) => {
        const s = summary || {};
        if (reportType === 'DRR') {
            return `
                <div class="space-y-0.5 font-mono-num text-2xs">
                    <div><span class="text-slate-400">Room (Nett):</span> <span class="font-semibold text-navy dark:text-white">${fmtRp(s.room_revenue_today)}</span></div>
                    <div><span class="text-slate-400">F&amp;B:</span> <span class="font-semibold text-slate-700 dark:text-slate-200">${fmtRp(s.fb_revenue_today)}</span></div>
                    <div><span class="text-slate-400">Total Rev:</span> <span class="font-bold text-teal">${fmtRp(s.total_revenue_today)}</span></div>
                </div>
            `;
        }
        return `
            <div class="space-y-0.5 font-mono-num text-2xs">
                <div><span class="text-slate-400">Sold / Occ:</span> <span class="font-semibold text-navy dark:text-white">${fmtNum(s.room_sold_today)} / ${fmtPct(s.occupancy_pct_today)}</span></div>
                <div><span class="text-slate-400">ADR:</span> <span class="font-semibold text-slate-700 dark:text-slate-200">${fmtRp(s.adr_today)}</span></div>
                <div><span class="text-slate-400">Room (Incl. SC):</span> <span class="font-bold text-indigo-600 dark:text-indigo-300">${fmtRp(s.room_revenue_gross_today)}</span></div>
            </div>
        `;
    };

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

    const describeStructure = (metrics, reportType) => {
        const groups = buildMetricGroups(metrics, reportType);
        return {
            groups: groups.length,
            sections: groups.reduce((n, g) => n + g.sections.length, 0),
            detail: metrics.filter((m) => m.row_type === 'detail').length,
            subtotal: metrics.filter((m) => m.row_type === 'subtotal').length,
            grand: metrics.filter((m) => m.row_type === 'grand_total').length,
        };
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

    const renderStructureChips = (metrics, reportType) => {
        const s = describeStructure(metrics, reportType);
        const chip = (label, value, cls) => `
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-2xs font-semibold ${cls}">
                <span class="font-mono-num">${value}</span> ${label}
            </span>`;
        return [
            chip(t('grup', 'groups'), s.groups, 'bg-white dark:bg-white/5 border-slate-200 dark:border-white/10 text-slate-600 dark:text-slate-300'),
            chip('section', s.sections, 'bg-white dark:bg-white/5 border-slate-200 dark:border-white/10 text-slate-600 dark:text-slate-300'),
            chip('detail', s.detail, 'bg-white dark:bg-white/5 border-slate-200 dark:border-white/10 text-slate-600 dark:text-slate-300'),
            chip('subtotal', s.subtotal, 'bg-slate-50 dark:bg-white/10 border-slate-200 dark:border-white/15 text-navy dark:text-slate-100'),
            chip('grand total', s.grand, 'bg-navy/5 dark:bg-teal/10 border-navy/15 dark:border-teal/25 text-navy dark:text-teal'),
        ].join('');
    };

    const modules = moduleRoots.map((root) => ({
        root,
        type: String(root.dataset.reportType || 'DRR').toUpperCase(),
        previewToken: null,
        previewItems: [],
        previewStates: {},
        selectedIds: new Set(),
        q: (role) => root.querySelector(`[data-pp-role="${role}"]`),
    }));

    const switchSubtab = (mod, subtabKey) => {
        mod.root.querySelectorAll('.pp-subtab-panel').forEach((panel) => {
            panel.classList.toggle('hidden', panel.dataset.ppPanel !== subtabKey);
        });
        mod.root.querySelectorAll('.pp-subtab-btn').forEach((btn) => {
            const active = btn.dataset.ppSubtab === subtabKey;
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            btn.className = 'pp-subtab-btn inline-flex items-center gap-1.5 px-3.5 py-2.5 -mb-px border-b-2 text-xs font-semibold whitespace-nowrap transition cursor-pointer ' +
                (active
                    ? 'border-teal text-navy dark:text-white'
                    : 'border-transparent text-slate-500 hover:text-navy dark:hover:text-white');
        });
    };

    const renderModule = (mod) => {
        const modUploads = uploads.filter((u) => u.report_type === mod.type);
        const waitingForMe = modUploads.filter((u) => u.status === 'waiting_approval' && u.can_review).length;
        const waitingAll = modUploads.filter((u) => u.status === 'waiting_approval').length;
        const approvedCount = modUploads.filter((u) => u.status === 'approved').length;
        const revisionCount = modUploads.filter((u) => u.status === 'revision_needed').length;

        const setRoleText = (role, val) => {
            const el = mod.q(role);
            if (el) el.textContent = String(val);
        };

        setRoleText('stat-total', modUploads.length);
        setRoleText('stat-waiting', mod.root.dataset.canReview === '1' ? waitingForMe : waitingAll);
        setRoleText('stat-approved', approvedCount);
        setRoleText('stat-revision', revisionCount);

        const pill = mod.q('approval-pill');
        if (pill) {
            pill.textContent = String(waitingForMe);
            pill.classList.toggle('hidden', waitingForMe <= 0);
        }

        document.querySelectorAll(`[data-pp-badge="${mod.type}"]`).forEach((badge) => {
            badge.textContent = String(waitingForMe);
            badge.classList.toggle('hidden', waitingForMe <= 0);
        });

        // Approval Queue
        const approvalList = mod.q('approval-list');
        if (approvalList) {
            const queue = modUploads.filter((u) => u.status === 'waiting_approval' && u.can_review);
            if (queue.length === 0) {
                approvalList.innerHTML = `
                    <div class="rounded-xl border border-dashed border-slate-200 dark:border-white/15 py-10 text-center text-xs text-slate-500 dark:text-slate-400">
                        ${t(`Tidak ada laporan ${mod.type} yang menunggu persetujuan Anda saat ini.`, `There are no ${mod.type} reports waiting for your approval right now.`)}
                    </div>
                `;
            } else {
                approvalList.innerHTML = queue.map((u) => `
                    <div class="rounded-xl border border-amber-200/80 dark:border-amber-400/20 bg-amber-50/30 dark:bg-amber-500/5 p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                        <div class="space-y-1.5 min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                ${typeBadge(u.report_type)}
                                <span class="font-mono-num text-xs font-bold text-navy dark:text-white">${escapeHtml(u.report_date || '-')}</span>
                                <span class="text-2xs font-mono-num px-1.5 py-0.5 rounded bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300">v${u.version}</span>
                                <span class="text-xs text-slate-600 dark:text-slate-300 truncate">${escapeHtml(u.original_filename)}</span>
                            </div>
                            <div class="text-2xs text-slate-500 dark:text-slate-400">
                                ${t('Diunggah oleh', 'Uploaded by')} <span class="font-semibold text-slate-700 dark:text-slate-200">${escapeHtml(u.uploader_name || '-')}</span>
                                (${escapeHtml(u.created_at || '-')})
                            </div>
                            <div class="pt-1">${renderKeyFiguresInline(u.report_type, u.parsed_summary)}</div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <button type="button" data-pp-action="detail" data-pp-id="${u.id}"
                                class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-transparent hover:bg-slate-50 text-xs font-semibold text-navy dark:text-slate-200 transition cursor-pointer">
                                ${t('Lihat Detail', 'Inspect Metrics')}
                            </button>
                            <button type="button" data-pp-action="revision" data-pp-id="${u.id}"
                                class="px-3 py-1.5 rounded-xl border border-rose-200 dark:border-rose-400/30 bg-rose-50 dark:bg-rose-500/10 hover:bg-rose-100 text-xs font-semibold text-crimson-dark dark:text-rose-300 transition cursor-pointer">
                                ${t('Minta Revisi', 'Request Revision')}
                            </button>
                            <button type="button" data-pp-action="approve" data-pp-id="${u.id}"
                                class="px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition cursor-pointer">
                                Approve
                            </button>
                        </div>
                    </div>
                `).join('');
            }
        }

        // History Table
        const tbody = mod.q('history-tbody');
        if (tbody) {
            const filterStatus = mod.q('filter-status')?.value || '';
            const filterSearch = (mod.q('filter-search')?.value || '').trim().toLowerCase();

            const filtered = modUploads.filter((u) => {
                if (filterStatus && u.status !== filterStatus) return false;
                if (filterSearch) {
                    const hay = `${u.report_date || ''} ${u.original_filename || ''} ${u.uploader_name || ''}`.toLowerCase();
                    if (!hay.includes(filterSearch)) return false;
                }
                return true;
            });

            if (filtered.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="7" class="py-10 px-4 text-center text-xs text-slate-500 dark:text-slate-400">
                            ${t(`Belum ada riwayat unggahan ${mod.type} yang cocok dengan filter.`, `No ${mod.type} uploads match the selected filters.`)}
                        </td>
                    </tr>
                `;
            } else {
                tbody.innerHTML = filtered.map((u) => `
                    <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.02] transition ${mod.selectedIds.has(u.id) ? 'bg-rose-50/60 dark:bg-rose-500/5' : ''}">
                        <td class="py-3 pl-3 pr-1 w-8">
                            ${u.can_delete ? `
                                <input type="checkbox" data-pp-select-id="${u.id}" ${mod.selectedIds.has(u.id) ? 'checked' : ''}
                                    class="rounded border-slate-300 text-crimson-dark focus:ring-rose-300 cursor-pointer"
                                    aria-label="${escapeHtml(t('Pilih laporan', 'Select report'))} ${escapeHtml(u.report_date || '')}">
                            ` : ''}
                        </td>
                        <td class="py-3 px-3 font-mono-num font-bold text-navy dark:text-white whitespace-nowrap">${escapeHtml(u.report_date || '-')}</td>
                        <td class="py-3 px-3">
                            <div class="font-semibold text-navy dark:text-slate-100 max-w-[220px] truncate" title="${escapeHtml(u.original_filename)}">${escapeHtml(u.original_filename)}</div>
                            <div class="text-2xs font-mono-num text-slate-400">v${u.version} &bull; ${escapeHtml(u.created_at || '-')}</div>
                        </td>
                        <td class="py-3 px-3">${renderKeyFiguresInline(u.report_type, u.parsed_summary)}</td>
                        <td class="py-3 px-3">
                            <div class="space-y-1">
                                ${statusBadge(u.status, u.status_label)}
                                ${u.review_note ? `<div class="text-2xs text-slate-500 dark:text-slate-400 max-w-[200px] break-words">"${escapeHtml(u.review_note)}"</div>` : ''}
                            </div>
                        </td>
                        <td class="py-3 px-3 text-2xs text-slate-600 dark:text-slate-300">
                            <div>${escapeHtml(u.uploader_name || '-')}</div>
                            ${u.reviewer_name ? `<div class="text-slate-400">${t('Review:', 'Reviewed:')} ${escapeHtml(u.reviewer_name)}</div>` : ''}
                        </td>
                        <td class="py-3 px-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1.5">
                                <button type="button" data-pp-action="detail" data-pp-id="${u.id}"
                                    class="px-2.5 py-1 rounded-lg border border-slate-200 dark:border-white/15 hover:bg-slate-100 dark:hover:bg-white/10 text-2xs font-semibold text-navy dark:text-slate-200 cursor-pointer">
                                    Detail
                                </button>
                                ${u.can_submit ? `
                                    <button type="button" data-pp-action="submit" data-pp-id="${u.id}"
                                        class="px-2.5 py-1 rounded-lg bg-navy hover:bg-navy-light text-white text-2xs font-semibold cursor-pointer">
                                        Submit
                                    </button>
                                ` : ''}
                                ${u.can_review ? `
                                    <button type="button" data-pp-action="approve" data-pp-id="${u.id}"
                                        class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-2xs font-semibold cursor-pointer">
                                        Approve
                                    </button>
                                ` : ''}
                                ${u.can_delete ? `
                                    <button type="button" data-pp-action="delete" data-pp-id="${u.id}"
                                        class="px-2 py-1 rounded-lg border border-rose-200 dark:border-rose-400/25 text-crimson-dark dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-500/10 text-2xs font-semibold cursor-pointer">
                                        ${t('Hapus', 'Delete')}
                                    </button>
                                ` : ''}
                            </div>
                        </td>
                    </tr>
                `).join('');
            }

            // Sinkronkan pilihan hapus massal dengan baris yang tampil & masih boleh dihapus.
            const deletableVisibleIds = filtered.filter((u) => u.can_delete).map((u) => u.id);
            const deletableAllIds = new Set(modUploads.filter((u) => u.can_delete).map((u) => u.id));
            mod.selectedIds.forEach((id) => {
                if (!deletableAllIds.has(id)) mod.selectedIds.delete(id);
            });

            const selectAll = mod.q('select-all');
            if (selectAll) {
                const selectedVisible = deletableVisibleIds.filter((id) => mod.selectedIds.has(id)).length;
                selectAll.disabled = deletableVisibleIds.length === 0;
                selectAll.checked = deletableVisibleIds.length > 0 && selectedVisible === deletableVisibleIds.length;
                selectAll.indeterminate = selectedVisible > 0 && selectedVisible < deletableVisibleIds.length;
            }

            const bulkBar = mod.q('bulk-bar');
            if (bulkBar) {
                bulkBar.classList.toggle('hidden', mod.selectedIds.size === 0);
            }
            const bulkCount = mod.q('bulk-count');
            if (bulkCount) bulkCount.textContent = String(mod.selectedIds.size);
        }
    };

    const renderAll = () => {
        modules.forEach(renderModule);
    };

    const upsertUploads = (incoming) => {
        const list = Array.isArray(incoming) ? incoming : [incoming];
        list.forEach((item) => {
            if (!item || !item.id) return;
            const idx = uploads.findIndex((u) => u.id === item.id);
            if (idx >= 0) {
                uploads[idx] = item;
            } else {
                uploads.unshift(item);
            }
        });
        uploads.sort((a, b) => {
            const dCmp = String(b.report_date || '').localeCompare(String(a.report_date || ''));
            return dCmp !== 0 ? dCmp : (b.id - a.id);
        });
        renderAll();
    };

    const renderPreviewItems = (mod) => {
        const area = mod.q('preview-area');
        const listEl = mod.q('preview-list');
        const metaEl = mod.q('preview-meta');
        const commitBar = mod.q('commit-bar');
        if (!area || !listEl || !metaEl || !commitBar) return;

        if (mod.previewItems.length === 0) {
            area.classList.add('hidden');
            return;
        }

        const validItems = mod.previewItems.filter((i) => i.ok);
        const errorItems = mod.previewItems.filter((i) => !i.ok);

        area.classList.remove('hidden');
        metaEl.textContent = t(
            `${validItems.length} file ${mod.type} valid siap disimpan, ${errorItems.length} file ditolak.`,
            `${validItems.length} valid ${mod.type} file(s) ready, ${errorItems.length} rejected.`
        );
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
            const kpis = item.report_type === 'DRR'
                ? [
                    { label: 'Room Revenue (Nett)', value: fmtRp(s.room_revenue_today) },
                    { label: 'F&B Revenue', value: fmtRp(s.fb_revenue_today) },
                    { label: 'Total Revenue (Today)', value: fmtRp(s.total_revenue_today) },
                    { label: 'Total Revenue (MTD)', value: fmtRp(s.total_revenue_mtd) },
                ]
                : [
                    { label: 'Room Sold', value: fmtNum(s.room_sold_today) },
                    { label: 'Occupancy %', value: fmtPct(s.occupancy_pct_today) },
                    { label: 'ADR', value: fmtRp(s.adr_today) },
                    { label: 'Room Rev (Incl. 10% SC)', value: fmtRp(s.room_revenue_gross_today) },
                ];

            return `
                <div class="rounded-xl border border-slate-200/80 dark:border-white/10 bg-slate-50/50 dark:bg-white/[0.02] p-4 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label class="flex items-center gap-2.5 cursor-pointer min-w-0">
                            <input type="checkbox" class="pp-preview-check rounded border-slate-300 text-navy focus:ring-teal" value="${item.index}" checked>
                            ${typeBadge(item.report_type)}
                            <span class="font-mono-num text-xs font-bold text-navy dark:text-white">${escapeHtml(item.report_date)}</span>
                            <span class="text-xs font-semibold text-slate-700 dark:text-slate-200 truncate">${escapeHtml(item.original_filename)}</span>
                        </label>
                        <div class="flex items-center gap-1.5 text-2xs font-mono-num">
                            <span class="px-2 py-0.5 rounded-full bg-navy/10 dark:bg-teal/15 text-navy dark:text-teal font-bold">v${item.next_version}</span>
                            <span class="text-slate-400">${item.metrics_count} ${t('metrik', 'metrics')}</span>
                        </div>
                    </div>

                    ${item.is_revision ? `
                        <div class="rounded-lg bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-400/25 px-3 py-2 text-2xs text-amber-800 dark:text-amber-200 font-medium">
                            ${item.has_approved_version
                                ? t(
                                    `Peringatan Revisi: Sudah ada ${item.report_type} tanggal ${item.report_date} yang Disetujui. Jika v${item.next_version} disetujui HOD, versi lama otomatis berubah menjadi Digantikan.`,
                                    `Revision Warning: An Approved ${item.report_type} already exists for ${item.report_date}. Once v${item.next_version} is approved by HOD, the older version becomes Superseded.`
                                )
                                : t(
                                    `Peringatan Revisi: Tanggal ${item.report_date} sudah pernah diunggah sebelumnya. File ini akan disimpan sebagai versi v${item.next_version}.`,
                                    `Revision Warning: ${item.report_date} was uploaded before. This file will be stored as v${item.next_version}.`
                                )}
                            ${item.duplicate_hash_warning ? ' ' + t('(Hash file identik dengan unggahan sebelumnya.)', '(Identical file SHA-256 hash detected.)') : ''}
                        </div>
                    ` : ''}

                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5">
                        ${kpis.map((kpi) => `
                            <div class="rounded-lg bg-white dark:bg-[#161F2E] border border-slate-200/70 dark:border-white/10 px-3 py-2">
                                <div class="text-2xs text-slate-400">${escapeHtml(kpi.label)}</div>
                                <div class="mt-0.5 text-xs font-mono-num font-bold text-navy dark:text-white">${escapeHtml(kpi.value)}</div>
                            </div>
                        `).join('')}
                    </div>

                    ${Array.isArray(item.metrics) && item.metrics.length > 0 ? `
                        <div class="pt-3 border-t border-slate-200/70 dark:border-white/10 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-2xs font-semibold text-slate-500 dark:text-slate-400 mr-1">${t('Struktur terbaca:', 'Parsed structure:')}</span>
                                    ${renderStructureChips(item.metrics, item.report_type)}
                                </div>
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
                const hz = e.target?.closest?.('[data-pp-preview-hidezero]');
                if (!hz) return;
                const idx = hz.dataset.ppPreviewHidezero;
                getPreviewState(idx).hideZero = hz.checked;
                renderPreviewTableFor(idx);
            });

            listEl.addEventListener('input', (e) => {
                const input = e.target?.closest?.('[data-pp-preview-search]');
                if (!input) return;
                const idx = input.dataset.ppPreviewSearch;
                getPreviewState(idx).search = input.value || '';
                renderPreviewTableFor(idx);
            });
        }
    };

    const handleFilesSelected = async (mod, fileList) => {
        if (!fileList || fileList.length === 0) return;

        const loadingEl = mod.q('preview-loading');
        const area = mod.q('preview-area');
        loadingEl?.classList.remove('hidden');
        area?.classList.add('hidden');

        const formData = new FormData();
        formData.append('expected_type', mod.type);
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

            if (!res.ok) {
                toast(data.message || t('File ditolak saat validasi.', 'Files rejected during validation.'), 'error');
            } else if ((data.error_count || 0) > 0) {
                toast(
                    t(`${data.valid_count} file valid, ${data.error_count} file ditolak. Periksa detail di bawah.`, `${data.valid_count} valid, ${data.error_count} rejected.`),
                    'error'
                );
            } else {
                toast(t(`${data.valid_count} file ${mod.type} siap disimpan.`, `${data.valid_count} ${mod.type} file(s) ready.`), 'success');
            }
        } catch (_) {
            toast(t('Gagal terhubung ke server saat preview.', 'Network error while previewing files.'), 'error');
        } finally {
            loadingEl?.classList.add('hidden');
            const input = mod.q('file-input');
            if (input) input.value = '';
        }
    };

    const commitPreview = async (mod, intent) => {
        if (!mod.previewToken) return;

        const selected = Array.from(mod.root.querySelectorAll('.pp-preview-check:checked'))
            .map((cb) => Number(cb.value));

        if (selected.length === 0) {
            toast(t('Pilih minimal satu file valid untuk disimpan.', 'Select at least one valid file to save.'), 'error');
            return;
        }

        const draftBtn = mod.q('commit-draft');
        const submitBtn = mod.q('commit-submit');
        if (draftBtn) draftBtn.disabled = true;
        if (submitBtn) submitBtn.disabled = true;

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
                    intent,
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
            upsertUploads(data.uploads || []);
            toast(data.message || t('Berhasil disimpan.', 'Saved successfully.'), 'success');
            switchSubtab(mod, 'history');
        } catch (_) {
            toast(t('Gagal menyimpan laporan.', 'Network error while saving reports.'), 'error');
        } finally {
            if (draftBtn) draftBtn.disabled = false;
            if (submitBtn) submitBtn.disabled = false;
        }
    };

    const refreshFromServer = async () => {
        try {
            const res = await fetch(routes.index, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            if (Array.isArray(data.uploads)) {
                uploads = data.uploads;
                renderAll();
            }
        } catch (_) {}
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
        if (Array.isArray(data.affected_uploads) && data.affected_uploads.length > 0) {
            upsertUploads(data.affected_uploads);
        } else if (data.upload) {
            upsertUploads(data.upload);
        }
        toast(data.message || t('Berhasil diperbarui.', 'Updated successfully.'), 'success');
        return data;
    };

    const removeUploadsLocally = (ids) => {
        const idSet = new Set(ids.map(Number));
        uploads = uploads.filter((u) => !idSet.has(u.id));
        modules.forEach((m) => idSet.forEach((id) => m.selectedIds.delete(id)));
        renderAll();
    };

    const deleteConfirmText = (items) => {
        const lines = items.slice(0, 8).map((u) => `• ${u.report_type} ${u.report_date} (v${u.version}) — ${u.status_label}`);
        if (items.length > 8) lines.push(t(`… dan ${items.length - 8} laporan lainnya`, `… and ${items.length - 8} more`));
        const approvedCount = items.filter((u) => u.status === 'approved').length;
        const warn = approvedCount > 0
            ? '\n\n' + t(
                `PERHATIAN: ${approvedCount} laporan berstatus Disetujui. Data tanggal tersebut akan hilang dari Executive Dashboard.`,
                `WARNING: ${approvedCount} report(s) are Approved. Their data will disappear from the Executive Dashboard.`
            )
            : '';
        return t(
            `Hapus ${items.length} laporan berikut secara permanen (termasuk file XLS & seluruh metrik)?`,
            `Permanently delete the following ${items.length} report(s) (including XLS files & all metrics)?`
        ) + '\n\n' + lines.join('\n') + warn;
    };

    const deleteUpload = async (id) => {
        const target = uploads.find((u) => u.id === id);
        if (!window.confirm(deleteConfirmText(target ? [target] : [{ report_type: '', report_date: '', version: '', status_label: '' }]))) return false;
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
        removeUploadsLocally([id]);
        toast(data.message || t('Laporan dihapus.', 'Report deleted.'), 'success');
        return true;
    };

    const bulkDeleteUploads = async (mod) => {
        const ids = Array.from(mod.selectedIds);
        if (ids.length === 0) return;
        const items = uploads.filter((u) => mod.selectedIds.has(u.id));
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
                removeUploadsLocally(data.deleted_ids);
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
    // Shared Detail & Approval Modal
    // ------------------------------------------------------------------
    let currentModalSearch = '';
    let currentModalGroup = 'all';
    let currentModalHideZero = false;
    let currentModalCollapsed = new Set();

    const renderModalMetrics = () => {
        const wrap = document.getElementById('pp-modal-metrics-table');
        if (!wrap) return;

        const rType = currentModalUpload?.report_type || 'DRR';

        wrap.innerHTML = renderGroupedMetricsTable(currentModalMetrics, rType, {
            rowFilter: currentModalRowFilter,
            groupFilter: currentModalGroup,
            hideZero: currentModalHideZero,
            search: currentModalSearch,
            collapsed: currentModalCollapsed,
            scope: 'modal',
        });
        bindSectionToggle(wrap, () => currentModalCollapsed);

        const structureEl = document.getElementById('pp-modal-structure');
        if (structureEl) {
            structureEl.innerHTML = renderStructureChips(currentModalMetrics, rType);
        }

        const groupTabsEl = document.getElementById('pp-modal-group-tabs');
        if (groupTabsEl) {
            groupTabsEl.innerHTML = renderGroupTabs(currentModalMetrics, rType, currentModalGroup, 'data-pp-modal-group');
        }
    };

    const setAllModalSections = (collapse) => {
        const wrap = document.getElementById('pp-modal-metrics-table');
        if (!wrap) return;
        currentModalCollapsed = new Set();
        if (collapse) {
            wrap.querySelectorAll('[data-pp-sec-toggle]').forEach((h) => currentModalCollapsed.add(h.dataset.ppSecToggle));
        }
        renderModalMetrics();
    };

    const closeModal = () => {
        const modal = document.getElementById('powerpro-detail-modal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        currentModalUpload = null;
        currentModalMetrics = [];
    };

    const openDetailModal = async (id, focusRevision = false) => {
        const modal = document.getElementById('powerpro-detail-modal');
        const titleEl = document.getElementById('pp-modal-title');
        const subEl = document.getElementById('pp-modal-subtitle');
        const summaryEl = document.getElementById('pp-modal-summary');
        const basisEl = document.getElementById('pp-modal-basis-note');
        const reviewBar = document.getElementById('pp-modal-review-bar');
        const noteInput = document.getElementById('pp-modal-review-note');
        if (!modal) return;

        try {
            const res = await fetch(`${routes.base}/${id}`, { headers: { Accept: 'application/json' } });
            const data = await res.json();
            if (!res.ok) {
                toast(data.message || t('Gagal memuat detail metrik.', 'Could not load metric details.'), 'error');
                return;
            }

            currentModalUpload = data.upload;
            currentModalMetrics = data.metrics || [];
            currentModalRowFilter = 'all';
            currentModalGroup = 'all';
            currentModalHideZero = false;
            currentModalSearch = '';
            currentModalCollapsed = new Set();
            const searchInput = document.getElementById('pp-modal-search');
            if (searchInput) searchInput.value = '';
            const hideZeroInput = document.getElementById('pp-modal-hide-zero');
            if (hideZeroInput) hideZeroInput.checked = false;
            modal.querySelectorAll('.pp-row-filter-btn').forEach((b) => {
                const active = b.dataset.ppRowFilter === 'all';
                b.className = active
                    ? 'pp-row-filter-btn px-2.5 py-1 rounded-lg bg-white dark:bg-[#2C374B] text-navy dark:text-white shadow-2xs cursor-pointer'
                    : 'pp-row-filter-btn px-2.5 py-1 rounded-lg text-slate-500 cursor-pointer';
            });

            if (titleEl) {
                const heading = data.upload.report_type === 'DRR' ? 'Daily Revenue Report' : 'Room Statistic Report';
                titleEl.textContent = `${heading} — ${data.upload.report_date} (v${data.upload.version})`;
            }
            if (subEl) {
                subEl.textContent = `${data.upload.original_filename} • ${data.upload.department_name || ''} • ${data.upload.status_label}`;
            }
            if (basisEl) {
                basisEl.textContent = data.upload.report_type === 'DRR'
                    ? t('Basis DRR: Room Revenue Nett (sebelum 10% Service Charge)', 'DRR Basis: Nett Room Revenue (excl. 10% Service Charge)')
                    : t('Basis RS: Room Revenue Gross (termasuk 10% Service Charge)', 'RS Basis: Gross Room Revenue (incl. 10% Service Charge)');
            }

            const s = data.upload.parsed_summary || {};
            const cards = data.upload.report_type === 'DRR'
                ? [
                    { l: 'Room Revenue (Nett)', v: fmtRp(s.room_revenue_today) },
                    { l: 'F&B Revenue', v: fmtRp(s.fb_revenue_today) },
                    { l: 'Total Revenue (Today)', v: fmtRp(s.total_revenue_today) },
                    { l: 'Total Revenue (YTD)', v: fmtRp(s.total_revenue_ytd) },
                ]
                : [
                    { l: 'Room Sold', v: fmtNum(s.room_sold_today) },
                    { l: 'Occupancy %', v: fmtPct(s.occupancy_pct_today) },
                    { l: 'ADR', v: fmtRp(s.adr_today) },
                    { l: 'Room Rev (Incl. SC)', v: fmtRp(s.room_revenue_gross_today) },
                ];

            if (summaryEl) {
                summaryEl.innerHTML = cards.map((c) => `
                    <div class="rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200/70 dark:border-white/10 px-3 py-2.5">
                        <div class="text-2xs text-slate-500 dark:text-slate-400">${escapeHtml(c.l)}</div>
                        <div class="mt-0.5 text-sm font-mono-num font-bold text-navy dark:text-white">${escapeHtml(c.v)}</div>
                    </div>
                `).join('');
            }

            if (reviewBar) {
                reviewBar.classList.toggle('hidden', !data.upload.can_review);
            }
            const modalDeleteBtn = document.getElementById('pp-modal-delete-btn');
            if (modalDeleteBtn) {
                modalDeleteBtn.classList.toggle('hidden', !data.upload.can_delete);
            }
            if (noteInput) {
                noteInput.value = '';
            }

            renderModalMetrics();
            modal.classList.remove('hidden');
            modal.classList.add('flex');

            if (focusRevision && noteInput && data.upload.can_review) {
                noteInput.focus();
            }
        } catch (_) {
            toast(t('Gagal memuat detail metrik.', 'Network error while loading metrics.'), 'error');
        }
    };

    // ------------------------------------------------------------------
    // Bind Events per Module
    // ------------------------------------------------------------------
    modules.forEach((mod) => {
        mod.root.querySelectorAll('.pp-subtab-btn').forEach((btn) => {
            btn.addEventListener('click', () => switchSubtab(mod, btn.dataset.ppSubtab));
        });

        mod.q('refresh-btn')?.addEventListener('click', () => {
            refreshFromServer();
            toast(t('Data diperbarui.', 'Data refreshed.'), 'info');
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
                    dropzone.classList.add('border-teal', 'bg-teal/5');
                });
            });
            ['dragleave', 'drop'].forEach((evt) => {
                dropzone.addEventListener(evt, (e) => {
                    e.preventDefault();
                    dropzone.classList.remove('border-teal', 'bg-teal/5');
                });
            });
            dropzone.addEventListener('drop', (e) => {
                if (e.dataTransfer?.files?.length) {
                    handleFilesSelected(mod, e.dataTransfer.files);
                }
            });
        }

        mod.q('clear-preview')?.addEventListener('click', () => {
            mod.previewToken = null;
            mod.previewItems = [];
            mod.previewStates = {};
            renderPreviewItems(mod);
        });

        mod.q('commit-draft')?.addEventListener('click', () => commitPreview(mod, 'draft'));
        mod.q('commit-submit')?.addEventListener('click', () => commitPreview(mod, 'submit'));

        ['filter-status', 'filter-search'].forEach((role) => {
            mod.q(role)?.addEventListener('input', () => renderModule(mod));
            mod.q(role)?.addEventListener('change', () => renderModule(mod));
        });

        mod.q('history-tbody')?.addEventListener('change', (e) => {
            const cb = e.target?.closest?.('[data-pp-select-id]');
            if (!cb) return;
            const id = Number(cb.dataset.ppSelectId);
            if (cb.checked) mod.selectedIds.add(id); else mod.selectedIds.delete(id);
            renderModule(mod);
        });

        mod.q('select-all')?.addEventListener('change', (e) => {
            const checked = e.target.checked;
            mod.root.querySelectorAll('[data-pp-select-id]').forEach((cb) => {
                const id = Number(cb.dataset.ppSelectId);
                if (checked) mod.selectedIds.add(id); else mod.selectedIds.delete(id);
            });
            renderModule(mod);
        });

        mod.q('bulk-clear')?.addEventListener('click', () => {
            mod.selectedIds.clear();
            renderModule(mod);
        });

        mod.q('bulk-delete')?.addEventListener('click', () => bulkDeleteUploads(mod));

        mod.root.addEventListener('click', async (e) => {
            const btn = e.target?.closest?.('[data-pp-action]');
            if (!btn) return;
            const action = btn.dataset.ppAction;
            const id = Number(btn.dataset.ppId);
            if (!id) return;

            if (action === 'detail') {
                await openDetailModal(id, false);
            } else if (action === 'revision') {
                await openDetailModal(id, true);
            } else if (action === 'submit') {
                await postUploadAction(id, 'submit');
            } else if (action === 'approve') {
                await postUploadAction(id, 'approve');
            } else if (action === 'delete') {
                await deleteUpload(id);
            }
        });
    });

    // Shared Modal Events
    const modal = document.getElementById('powerpro-detail-modal');
    document.getElementById('pp-modal-close')?.addEventListener('click', closeModal);
    modal?.addEventListener('click', (e) => {
        if (e.target === e.currentTarget) closeModal();
    });

    modal?.querySelectorAll('.pp-row-filter-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            currentModalRowFilter = btn.dataset.ppRowFilter || 'all';
            modal.querySelectorAll('.pp-row-filter-btn').forEach((b) => {
                const active = b.dataset.ppRowFilter === currentModalRowFilter;
                b.className = active
                    ? 'pp-row-filter-btn px-2.5 py-1 rounded-lg bg-white dark:bg-[#2C374B] text-navy dark:text-white shadow-2xs cursor-pointer'
                    : 'pp-row-filter-btn px-2.5 py-1 rounded-lg text-slate-500 cursor-pointer';
            });
            renderModalMetrics();
        });
    });

    document.getElementById('pp-modal-group-tabs')?.addEventListener('click', (e) => {
        const btn = e.target?.closest?.('[data-pp-modal-group]');
        if (!btn) return;
        currentModalGroup = btn.dataset.ppModalGroup || 'all';
        renderModalMetrics();
    });
    document.getElementById('pp-modal-hide-zero')?.addEventListener('change', (e) => {
        currentModalHideZero = e.target.checked;
        renderModalMetrics();
    });
    document.getElementById('pp-modal-search')?.addEventListener('input', (e) => {
        currentModalSearch = e.target.value || '';
        renderModalMetrics();
    });
    document.getElementById('pp-modal-expand-all')?.addEventListener('click', () => setAllModalSections(false));
    document.getElementById('pp-modal-collapse-all')?.addEventListener('click', () => setAllModalSections(true));
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && modal && !modal.classList.contains('hidden')) closeModal();
    });

    document.getElementById('pp-modal-delete-btn')?.addEventListener('click', async () => {
        if (!currentModalUpload) return;
        const ok = await deleteUpload(currentModalUpload.id);
        if (ok) closeModal();
    });

    document.getElementById('pp-modal-approve-btn')?.addEventListener('click', async () => {
        if (!currentModalUpload) return;
        const note = document.getElementById('pp-modal-review-note')?.value || '';
        const res = await postUploadAction(currentModalUpload.id, 'approve', { note });
        if (res) closeModal();
    });

    document.getElementById('pp-modal-revision-btn')?.addEventListener('click', async () => {
        if (!currentModalUpload) return;
        const noteInput = document.getElementById('pp-modal-review-note');
        const note = (noteInput?.value || '').trim();
        if (!note) {
            toast(t('Catatan revisi wajib diisi saat meminta revisi.', 'A revision note is required when requesting a revision.'), 'error');
            noteInput?.focus();
            return;
        }
        const res = await postUploadAction(currentModalUpload.id, 'request-revision', { note });
        if (res) closeModal();
    });

    renderAll();
})();
