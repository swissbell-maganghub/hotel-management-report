// [DATA-HUB] Aksi pada halaman baca laporan PMS: lipat rincian, setujui, minta revisi, ajukan, hapus, cetak, dan grafik interaktif.
import {
    ArcElement,
    BarController,
    BarElement,
    CategoryScale,
    Chart,
    DoughnutController,
    Filler,
    Legend,
    LinearScale,
    LineController,
    LineElement,
    PointElement,
    Tooltip,
} from 'chart.js';
import chart3d from './chart3d';

Chart.register(
    BarController,
    BarElement,
    LineController,
    LineElement,
    PointElement,
    Filler,
    DoughnutController,
    ArcElement,
    CategoryScale,
    LinearScale,
    Legend,
    Tooltip,
    chart3d,
);

const root = document.querySelector('[data-pms-report]');

if (root) {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    // Melipat hanya menyembunyikan baris rincian; subtotal & total tetap terlihat.
    const sections = [...root.querySelectorAll('[data-pms-section]')];
    const toggleAll = root.querySelector('[data-pms-toggle-all]');
    const isOpen = (section) => section.getAttribute('aria-expanded') === 'true';
    const setOpen = (section, open) => {
        section.setAttribute('aria-expanded', String(open));
        root.querySelectorAll(`[data-pms-detail="${section.dataset.pmsSection}"]`).forEach((row) => row.classList.toggle('hidden', !open));
    };

    const delModal = root.querySelector('[data-pms-delete-modal]');
    const delReason = delModal?.querySelector('[data-pms-del-reason]');
    const delError = delModal?.querySelector('[data-pms-del-error]');
    const delConfirm = delModal?.querySelector('[data-pms-del-confirm]');

    const closeDelModal = () => {
        if (!delModal) return;
        delModal.classList.add('hidden');
        if (delError) delError.classList.add('hidden');
    };

    const syncDelConfirm = () => {
        if (!delConfirm || delConfirm.dataset.requireReason !== '1') return;
        const ok = (delReason?.value.trim().length ?? 0) >= 5;
        delConfirm.disabled = !ok;
        if (ok && delError) delError.classList.add('hidden');
    };

    const openDelModal = () => {
        if (!delModal) return;
        delModal.classList.remove('hidden');
        if (delError) delError.classList.add('hidden');
        syncDelConfirm();
        setTimeout(() => delReason?.focus(), 40);
    };

    delReason?.addEventListener('input', syncDelConfirm);
    delModal?.querySelectorAll('[data-pms-quick-reason]').forEach((chip) => {
        chip.addEventListener('click', () => {
            if (!delReason) return;
            delReason.value = chip.dataset.pmsQuickReason || '';
            syncDelConfirm();
            delReason.focus();
        });
    });
    delModal?.querySelectorAll('[data-pms-del-close]').forEach((el) => el.addEventListener('click', closeDelModal));
    delModal?.addEventListener('click', (e) => { if (e.target === delModal) closeDelModal(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && delModal && !delModal.classList.contains('hidden')) closeDelModal(); });

    delConfirm?.addEventListener('click', async () => {
        const reason = delReason?.value.trim() || '';
        if (delConfirm.dataset.requireReason === '1' && reason.length < 5) {
            if (delError) {
                delError.textContent = delConfirm.dataset.reasonShort || 'Alasan minimal 5 karakter.';
                delError.classList.remove('hidden');
            }
            return;
        }
        delConfirm.disabled = true;
        try {
            const response = await fetch(root.dataset.baseUrl, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ reason }),
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                window.showToast?.(data.message || 'Error', 'error');
                syncDelConfirm();
                return;
            }
            window.location.assign(root.dataset.backUrl);
        } catch (_) {
            syncDelConfirm();
        }
    });

    root.addEventListener('click', async (event) => {
        const section = event.target.closest('[data-pms-section]');
        const all = event.target.closest('[data-pms-toggle-all]');
        if (section || all) {
            if (section) {
                setOpen(section, !isOpen(section));
            } else {
                const open = !sections.some(isOpen);
                sections.forEach((item) => setOpen(item, open));
            }
            if (toggleAll) toggleAll.textContent = sections.some(isOpen) ? toggleAll.dataset.collapse : toggleAll.dataset.expand;
            return;
        }

        const button = event.target.closest('[data-pms-action]');
        if (!button) return;

        const action = button.dataset.pmsAction;
        if (action === 'delete') {
            openDelModal();
            return;
        }

        button.disabled = true;
        try {
            const response = await fetch(`${root.dataset.baseUrl}/${action}`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ note: root.querySelector('[data-pms-note]')?.value || '' }),
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                window.showToast?.(data.message || 'Error', 'error');
                return;
            }
            window.location.assign(window.location.href);
        } finally {
            button.disabled = false;
        }
    });

    if (root.dataset.print === '1') {
        window.addEventListener('load', () => window.print());
    }

    // ------------------------------------------------------------------
    // Grafik Tren 7 Hari & Komposisi (pilihan model: Batang / Garis / Area / Donat)
    // ------------------------------------------------------------------
    const compactFmt = new Intl.NumberFormat('id-ID', { notation: 'compact', maximumFractionDigits: 1 });
    const fullFmt = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
    const fmtVal = (v, unit) => {
        if (v === null || v === undefined) return '–';
        if (unit === 'money') return `Rp ${fullFmt.format(v)}`;
        if (unit === 'percent') return `${fullFmt.format(v)}%`;
        return fullFmt.format(v);
    };

    const trendBox = root.querySelector('[data-pms-trend-box]');
    const trendCanvas = trendBox?.querySelector('[data-pms-trend-chart]');
    if (trendBox && trendCanvas) {
        const trendSpec = JSON.parse(trendCanvas.dataset.pmsTrendChart || 'null');
        const metricSelect = trendBox.querySelector('[data-pms-trend-metric]');
        const typeButtons = [...trendBox.querySelectorAll('[data-pms-chart-type]')];
        let chartMode = localStorage.getItem('pms_trend_chart_type') || 'bar';
        if (!['bar', 'line', 'area'].includes(chartMode)) chartMode = 'bar';
        let trendChart = null;

        const drawTrend = () => {
            if (!trendSpec?.series?.length) return;
            const idx = Number(metricSelect?.value || 0);
            const active = trendSpec.series[idx] || trendSpec.series[0];
            typeButtons.forEach((btn) => btn.setAttribute('aria-pressed', String(btn.dataset.pmsChartType === chartMode)));

            trendChart?.destroy();
            const isLine = chartMode === 'line' || chartMode === 'area';
            const isDark = document.documentElement.classList.contains('dark');
            const color = '#1E6B7B';
            const gridColor = isDark ? 'rgba(255, 255, 255, 0.07)' : 'rgba(15, 23, 42, 0.07)';
            const tickColor = isDark ? '#94A3B8' : '#64748B';
            const makeGrad = (ctx, area) => {
                if (!area) return 'rgba(30, 107, 123, 0.16)';
                const g = ctx.createLinearGradient(0, area.top, 0, area.bottom);
                g.addColorStop(0, chartMode === 'area' ? 'rgba(30, 107, 123, 0.30)' : 'rgba(30, 107, 123, 0.12)');
                g.addColorStop(1, 'rgba(30, 107, 123, 0)');
                return g;
            };
            trendChart = new Chart(trendCanvas, {
                type: isLine ? 'line' : 'bar',
                data: {
                    labels: trendSpec.labels,
                    datasets: [{
                        label: active.label,
                        data: active.values,
                        backgroundColor: isLine ? (c) => makeGrad(c.chart.ctx, c.chart.chartArea) : color,
                        borderColor: color,
                        borderWidth: isLine ? 2.75 : 0,
                        fill: isLine,
                        tension: isLine ? 0.35 : 0,
                        cubicInterpolationMode: 'monotone',
                        pointRadius: isLine ? 4 : 0,
                        pointHoverRadius: 6,
                        pointBackgroundColor: isDark ? '#161F2E' : '#FFFFFF',
                        pointBorderColor: color,
                        pointBorderWidth: isLine ? 2.2 : 0,
                        pointHoverBackgroundColor: color,
                        pointHoverBorderColor: '#FFFFFF',
                        pointHoverBorderWidth: 2,
                        maxBarThickness: 36,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    layout: { padding: { top: 10, right: 14, left: 4 } },
                    scales: {
                        x: { grid: { display: false }, border: { display: false }, ticks: { color: tickColor, font: { size: 11, weight: '500' }, padding: 6 } },
                        y: {
                            beginAtZero: true,
                            grace: '12%',
                            border: { display: false },
                            grid: { color: gridColor, drawTicks: false },
                            ticks: {
                                color: tickColor,
                                font: { size: 11 },
                                maxTicksLimit: 5,
                                padding: 8,
                                callback: (v) => (active.unit === 'money' ? `Rp ${compactFmt.format(v)}` : (active.unit === 'percent' ? `${v}%` : compactFmt.format(v))),
                            },
                        },
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#0F172A',
                            titleColor: '#F8FAFC',
                            bodyColor: '#E2E8F0',
                            padding: 10,
                            cornerRadius: 10,
                            callbacks: { label: (item) => ` ${active.label}: ${fmtVal(item.raw, active.unit)}` },
                        },
                    },
                },
            });
        };

        typeButtons.forEach((btn) => btn.addEventListener('click', () => {
            chartMode = btn.dataset.pmsChartType || 'bar';
            localStorage.setItem('pms_trend_chart_type', chartMode);
            drawTrend();
        }));
        metricSelect?.addEventListener('change', drawTrend);
        drawTrend();
    }

    const bdBox = root.querySelector('[data-pms-breakdown-box]');
    const bdCanvas = bdBox?.querySelector('[data-pms-breakdown-chart]');
    if (bdBox && bdCanvas) {
        const bdSpec = JSON.parse(bdCanvas.dataset.pmsBreakdownChart || 'null');
        const bdBars = bdBox.querySelector('[data-pms-bd-bars]');
        const bdWrap = bdBox.querySelector('[data-pms-bd-chart-wrap]');
        const bdButtons = [...bdBox.querySelectorAll('[data-pms-bd-mode]')];
        const PALETTE = ['#8E1B2A', '#1E6B7B', '#D97706', '#059669', '#6366F1', '#64748B'];
        let bdChart = null;

        const setBdMode = (mode) => {
            bdButtons.forEach((btn) => btn.setAttribute('aria-pressed', String(btn.dataset.pmsBdMode === mode)));
            bdBars?.classList.toggle('hidden', mode === 'doughnut');
            bdWrap?.classList.toggle('hidden', mode !== 'doughnut');
            if (mode === 'doughnut' && bdSpec?.items?.length) {
                bdChart?.destroy();
                const items = bdSpec.items.filter((it) => Number(it.value) > 0);
                bdChart = new Chart(bdCanvas, {
                    type: 'doughnut',
                    data: {
                        labels: items.map((it) => it.label),
                        datasets: [{
                            data: items.map((it) => Number(it.value)),
                            backgroundColor: items.map((_, i) => PALETTE[i % PALETTE.length]),
                            borderWidth: 1.5,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '56%',
                        plugins: {
                            legend: { position: 'right', labels: { boxWidth: 10, font: { size: 11 } } },
                            tooltip: {
                                callbacks: {
                                    label: (item) => {
                                        const it = items[item.dataIndex];
                                        return ` ${it.label}: ${fmtVal(it.value, it.money ? 'money' : 'number')} (${fullFmt.format(it.share)}%)`;
                                    },
                                },
                            },
                        },
                    },
                });
            }
        };

        bdButtons.forEach((btn) => btn.addEventListener('click', () => setBdMode(btn.dataset.pmsBdMode || 'bar')));
    }
}
