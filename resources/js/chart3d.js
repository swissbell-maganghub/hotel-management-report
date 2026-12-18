// Efek 3D untuk semua grafik Chart.js di aplikasi, didaftarkan sekali di workspace.js.
// - Batang (tegak maupun mendatar): muka depan bergradasi, sisi gelap, tutup terang, kilap tepi, bayangan di lantai.
// - Lantai 3D di bawah grafik batang tegak.
// - Pie/Donut: cakram tebal dengan sisi bergradasi, kilap di permukaan, bayangan di bawah.
// - Garis/Area: bayangan sehingga tampak terangkat.
// ponytail: ilusi kedalaman di canvas yang sama (tanpa library 3D); sumbu, ukuran irisan, tooltip, dan klik tetap akurat.

// Kedalaman ikut ukuran batang: dibuat tegas agar efek blok 3D isometrik sangat terasa.
export const depthSize = (thickness) => Math.max(7, Math.min(20, thickness * 0.55));
const SLANT = 0.62; // kemiringan sisi: dy = -dx * SLANT
const DISC_TILT = 0.78; // perspektif miring cakram 3D (true 3D cylinder look)

// Warna apa saja (#rgb, #rrggbb, #rrggbbaa, rgb/rgba) -> [r, g, b, a]; null kalau bukan warna polos (mis. gradien).
function parseColor(color) {
    if (typeof color !== 'string') return null;
    const hex = color.match(/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i);
    if (hex) {
        let h = hex[1];
        if (h.length === 3) h = [...h].map((c) => c + c).join('');
        return [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16)).concat(h.length === 8 ? parseInt(h.slice(6), 16) / 255 : 1);
    }
    const rgb = color.match(/^rgba?\(([^)]+)\)$/i);
    if (rgb) {
        const [r, g, b, a = 1] = rgb[1].split(',').map((v) => parseFloat(v));
        return [r, g, b, a];
    }
    return null;
}

// Campur dengan hitam (amount < 0) atau putih (amount > 0); transparansi asli dipertahankan.
export function tint(color, amount) {
    const parsed = parseColor(color);
    if (!parsed) return null;
    const [r, g, b, a] = parsed;
    const target = amount < 0 ? 0 : 255;
    const mix = (c) => Math.round(c + (target - c) * Math.abs(amount));
    return `rgba(${mix(r)}, ${mix(g)}, ${mix(b)}, ${a})`;
}

const colorAt = (dataset, i) => (Array.isArray(dataset.backgroundColor) ? dataset.backgroundColor[i] : dataset.backgroundColor);
// Garis bantu (rata-rata, bulan lalu) tidak ikut efek dan tidak dihitung sebagai tumpukan.
const isGuide = (dataset) => dataset.average || dataset.prev;
const isDisc = (type) => type === 'doughnut' || type === 'pie';
const isDark = () => document.documentElement.classList.contains('dark');
// Saat kursor di atas grafik: indeks yang disorot; null kalau tidak ada.
const focusOf = (chart) => {
    const active = chart.getActiveElements();
    return active.length ? new Set(active.map((el) => el.index)) : null;
};
// Lapisan peredup untuk data yang tidak disorot (warna latar kartu, setengah transparan).
const dimFill = () => (isDark() ? 'rgba(17, 21, 30, 0.62)' : 'rgba(255, 255, 255, 0.62)');

function face(ctx, points, fill) {
    ctx.beginPath();
    points.forEach(([px, py], p) => (p ? ctx.lineTo(px, py) : ctx.moveTo(px, py)));
    ctx.closePath();
    ctx.fillStyle = fill;
    ctx.fill();
}

function gradient(ctx, x0, y0, x1, y1, stops) {
    const g = ctx.createLinearGradient(x0, y0, x1, y1);
    stops.forEach(([at, c]) => g.addColorStop(at, c));
    return g;
}

// Kotak muka depan sebuah batang, dari dua orientasi.
function barBox(bar, horizontal) {
    const p = bar.getProps(['x', 'y', 'base', 'width', 'height'], true);
    return horizontal
        ? { left: Math.min(p.x, p.base), right: Math.max(p.x, p.base), top: p.y - p.height / 2, bottom: p.y + p.height / 2, base: p.base }
        : { left: p.x - p.width / 2, right: p.x + p.width / 2, top: Math.min(p.y, p.base), bottom: Math.max(p.y, p.base), base: p.base };
}

const barDatasets = (chart) => chart.data.datasets
    .map((dataset, index) => ({ dataset, index, meta: chart.getDatasetMeta(index) }))
    .filter(({ dataset, index, meta }) => meta.type === 'bar' && !isGuide(dataset) && chart.isDatasetVisible(index));

// Lantai miring di bawah area grafik dan bayangan lembut tiap batang yang berdiri di lantai.
function drawFloor(chart) {
    const bars = barDatasets(chart);
    if (!bars.length) return;
    const { ctx, chartArea } = chart;
    const horizontal = chart.options.indexAxis === 'y';
    const valueScale = chart.scales[horizontal ? 'x' : 'y'];
    const zero = valueScale ? valueScale.getPixelForValue(0) : null;
    const sample = bars[0].meta.data.find(Boolean);
    const thickness = sample ? (horizontal ? sample.height : sample.width) || 12 : 12;
    const d = depthSize(thickness);

    if (!horizontal && zero !== null) {
        face(ctx, [[chartArea.left, zero], [chartArea.right, zero], [chartArea.right + d, zero - d * SLANT], [chartArea.left + d, zero - d * SLANT]],
            gradient(ctx, 0, zero - d * SLANT, 0, zero, [[0, 'rgba(148, 163, 184, 0.14)'], [1, 'rgba(148, 163, 184, 0.36)']]));
        // Bibir depan lantai 3D supaya panggung grafik terasa punya ketebalan.
        face(ctx, [[chartArea.left, zero], [chartArea.right, zero], [chartArea.right, zero + 3], [chartArea.left, zero + 3]],
            'rgba(100, 116, 139, 0.22)');
    }

    bars.forEach(({ dataset, meta }) => meta.data.forEach((bar, i) => {
        if (!dataset.data[i]) return;
        const box = barBox(bar, horizontal);
        // Hanya potongan yang menempel di lantai (bukan potongan atas dalam tumpukan).
        if (zero === null || Math.abs(box.base - zero) > 1) return;
        ctx.save();
        if (horizontal) {
            const cy = (box.top + box.bottom) / 2 + d * 0.6;
            ctx.translate(box.right + d * 0.4, cy);
            ctx.scale(d * 1.2, (box.bottom - box.top) * 0.7);
        } else {
            ctx.translate((box.left + box.right) / 2 + d * 0.6, zero - d * SLANT * 0.3);
            ctx.scale((box.right - box.left) * 0.85 + d, d * 0.9);
        }
        const g = ctx.createRadialGradient(0, 0, 0, 0, 0, 1);
        g.addColorStop(0, 'rgba(15, 23, 42, 0.28)');
        g.addColorStop(1, 'rgba(15, 23, 42, 0)');
        ctx.fillStyle = g;
        ctx.beginPath();
        ctx.arc(0, 0, 1, 0, Math.PI * 2);
        ctx.fill();
        ctx.restore();
    }));
}

function drawBars(chart, index, meta) {
    const dataset = chart.data.datasets[index];
    const { ctx } = chart;
    const horizontal = chart.options.indexAxis === 'y';
    const stacked = Boolean(chart.options.scales?.[horizontal ? 'x' : 'y']?.stacked);
    const focus = focusOf(chart);
    meta.data.forEach((bar, i) => {
        if (!dataset.data[i]) return;
        const color = colorAt(dataset, i);
        if (!parseColor(color)) return;
        const { left, right, top, bottom } = barBox(bar, horizontal);
        if (right - left < 1 || bottom - top < 1) return;
        const dx = depthSize(horizontal ? bottom - top : right - left);
        const dy = -dx * SLANT;
        // Ujung batang tertutup potongan berikutnya kalau ditumpuk.
        const covered = stacked && chart.data.datasets.some((d, di) => di > index && !isGuide(d) && d.data[i] && chart.isDatasetVisible(di)
            && chart.getDatasetMeta(di).type === 'bar');

        // Muka depan: gradasi studio kuat (terang di atas, pekat di bawah) + kilap kaca dari kiri.
        face(ctx, [[left, top], [right, top], [right, bottom], [left, bottom]],
            gradient(ctx, 0, top, 0, bottom, [[0, tint(color, 0.26)], [0.55, color], [1, tint(color, -0.18)]]));
        face(ctx, [[left, top], [right, top], [right, bottom], [left, bottom]],
            gradient(ctx, left, 0, right, 0, [[0, 'rgba(255,255,255,0.28)'], [0.35, 'rgba(255,255,255,0.03)'], [1, 'rgba(0,0,0,0.16)']]));
        // Sisi kanan: bayangan dramatis menjauhi cahaya.
        if (!horizontal || !covered) {
            face(ctx, [[right, top], [right + dx, top + dy], [right + dx, bottom + dy], [right, bottom]],
                gradient(ctx, 0, top, 0, bottom, [[0, tint(color, -0.34)], [1, tint(color, -0.62)]]));
        }
        // Tutup atas: paling terang, dengan garis kilap tepi depan & samping kanan.
        const showTop = horizontal || !covered;
        if (showTop) {
            face(ctx, [[left, top], [left + dx, top + dy], [right + dx, top + dy], [right, top]],
                gradient(ctx, left, top, right + dx, top + dy, [[0, tint(color, 0.56)], [1, tint(color, 0.24)]]));
            ctx.strokeStyle = 'rgba(255, 255, 255, 0.62)';
            ctx.lineWidth = 1.25;
            ctx.beginPath();
            ctx.moveTo(left, top + 0.5);
            ctx.lineTo(right, top + 0.5);
            ctx.lineTo(right + dx, top + dy + 0.5);
            ctx.stroke();
        }
        if (focus && !focus.has(i)) {
            face(ctx, [[left, bottom], [left, top], ...(showTop ? [[left + dx, top + dy]] : []), [right + dx, top + dy], [right + dx, bottom + dy], [right, bottom]], dimFill());
        }
    });
}

// Ketebalan cakram 3D dalam perspektif miring: bayangan lantai dalam + dinding silinder tebal bergradasi.
function drawDiscDepth(chart, meta, dataset) {
    const { ctx } = chart;
    const first = meta.data.find(Boolean);
    if (!first) return;
    const { x, y, outerRadius } = first.getProps(['x', 'y', 'outerRadius'], true);
    if (!outerRadius || outerRadius <= 0) return;
    const depth = Math.max(12, Math.min(20, Math.round(outerRadius * 0.24)));

    // Bayangan lantai 3D di bawah cakram miring.
    ctx.save();
    ctx.translate(x, y + depth + outerRadius * 0.22);
    ctx.scale(outerRadius * 1.12, outerRadius * 0.92);
    const shadow = ctx.createRadialGradient(0, 0, outerRadius * 0.1 / outerRadius, 0, 0, 1);
    shadow.addColorStop(0, 'rgba(15, 23, 42, 0.34)');
    shadow.addColorStop(0.65, 'rgba(15, 23, 42, 0.16)');
    shadow.addColorStop(1, 'rgba(15, 23, 42, 0)');
    ctx.fillStyle = shadow;
    ctx.beginPath();
    ctx.arc(0, 0, 1, 0, Math.PI * 2);
    ctx.fill();
    ctx.restore();

    // Dinding ekstrusi 3D tiap irisan dengan pencahayaan silinder (terang di kiri, gelap di kanan/bawah).
    meta.data.forEach((arc, i) => {
        const color = colorAt(dataset, i);
        if (!parseColor(color) || !chart.getDataVisibility(i)) return;
        const p = arc.getProps(['x', 'y', 'startAngle', 'endAngle', 'innerRadius', 'outerRadius'], true);
        if (p.endAngle - p.startAngle <= 0) return;
        ctx.fillStyle = gradient(
            ctx,
            p.x - p.outerRadius,
            p.y,
            p.x + p.outerRadius,
            p.y + p.outerRadius + depth,
            [
                [0, tint(color, -0.14)],
                [0.45, tint(color, -0.38)],
                [1, tint(color, -0.64)],
            ],
        );
        for (let off = depth; off > 0; off -= 1) {
            ctx.beginPath();
            ctx.arc(p.x, p.y + off, p.outerRadius, p.startAngle, p.endAngle);
            if (p.innerRadius > 0) {
                ctx.arc(p.x, p.y + off, p.innerRadius, p.endAngle, p.startAngle, true);
            } else {
                ctx.lineTo(p.x, p.y + off);
            }
            ctx.closePath();
            ctx.fill();
        }
    });
}

// Irisan yang tidak disorot diredupkan.
function dimDiscSlices(chart, meta) {
    const focus = focusOf(chart);
    if (!focus) return;
    const { ctx } = chart;
    ctx.save();
    ctx.fillStyle = dimFill();
    meta.data.forEach((arc, i) => {
        if (focus.has(i)) return;
        const p = arc.getProps(['x', 'y', 'startAngle', 'endAngle', 'innerRadius', 'outerRadius'], true);
        ctx.beginPath();
        ctx.arc(p.x, p.y, p.outerRadius + 1, p.startAngle, p.endAngle);
        if (p.innerRadius > 0) {
            ctx.arc(p.x, p.y, Math.max(0, p.innerRadius - 1), p.endAngle, p.startAngle, true);
        } else {
            ctx.lineTo(p.x, p.y);
        }
        ctx.closePath();
        ctx.fill();
    });
    ctx.restore();
}

// Kilap studio & bevel tepi di permukaan atas cakram 3D: cahaya dari kiri atas.
function drawDiscGloss(chart, meta) {
    const first = meta.data.find(Boolean);
    if (!first) return;
    const { ctx } = chart;
    const { x, y, innerRadius, outerRadius } = first.getProps(['x', 'y', 'innerRadius', 'outerRadius'], true);
    const g = ctx.createRadialGradient(x - outerRadius * 0.42, y - outerRadius * 0.52, outerRadius * 0.04, x, y, outerRadius);
    g.addColorStop(0, 'rgba(255, 255, 255, 0.46)');
    g.addColorStop(0.45, 'rgba(255, 255, 255, 0.08)');
    g.addColorStop(0.85, 'rgba(0, 0, 0, 0.06)');
    g.addColorStop(1, 'rgba(0, 0, 0, 0.18)');
    ctx.save();
    ctx.fillStyle = g;
    ctx.beginPath();
    ctx.arc(x, y, outerRadius, 0, Math.PI * 2);
    if (innerRadius > 0) ctx.arc(x, y, innerRadius, Math.PI * 2, 0, true);
    ctx.fill('evenodd');

    // Garis bevel kilap di tepi atas-kiri luar dan bevel halus di lubang dalam.
    ctx.strokeStyle = 'rgba(255, 255, 255, 0.52)';
    ctx.lineWidth = 1.5;
    ctx.beginPath();
    ctx.arc(x, y, outerRadius - 0.75, Math.PI * 0.95, Math.PI * 1.95);
    ctx.stroke();

    if (innerRadius > 0) {
        ctx.strokeStyle = 'rgba(15, 23, 42, 0.18)';
        ctx.lineWidth = 1.25;
        ctx.beginPath();
        ctx.arc(x, y, innerRadius + 0.5, 0, Math.PI * 2);
        ctx.stroke();
    }
    ctx.restore();
}

export default {
    id: 'chart3d',
    beforeUpdate(chart) {
        chart.data.datasets.forEach((dataset) => {
            const type = dataset.type || chart.config.type;
            // Sudut membulat tidak menyambung dengan sisi 3D.
            if (type === 'bar') dataset.borderRadius = 0;
            // Ruang di bawah cakram untuk ketebalan dan bayangannya.
            if (isDisc(type) && dataset.radius === undefined) dataset.radius = '86%';
        });
    },
    beforeDatasetsDraw(chart) {
        chart.ctx.save();
        drawFloor(chart);
        chart.ctx.restore();
    },
    beforeDatasetDraw(chart, { index, meta }) {
        const dataset = chart.data.datasets[index];
        if (isDisc(meta.type)) {
            const first = meta.data.find(Boolean);
            const { ctx } = chart;
            ctx.save();
            if (first) {
                const { x, y, outerRadius } = first.getProps(['x', 'y', 'outerRadius'], true);
                const lift = Math.round(Math.max(12, Math.min(20, outerRadius * 0.24)) * 0.35);
                // Miringkan ruang gambar cakram (dinding + muka atas + kilap) agar tampil seperti silinder 3D sejati.
                ctx.translate(x, y - lift);
                ctx.scale(1, DISC_TILT);
                ctx.translate(-x, -y);
            }
            drawDiscDepth(chart, meta, dataset);
        } else if (meta.type === 'line' && !isGuide(dataset)) {
            const { ctx } = chart;
            ctx.save();
            const glow = tint(typeof dataset.borderColor === 'string' ? dataset.borderColor : '', -0.1);
            ctx.shadowColor = glow ? glow.replace(/[\d.]+\)$/, '0.50)') : 'rgba(15, 23, 42, 0.38)';
            ctx.shadowBlur = 14;
            ctx.shadowOffsetX = 0;
            ctx.shadowOffsetY = 8;
        }
    },
    afterDatasetDraw(chart, { index, meta }) {
        const dataset = chart.data.datasets[index];
        if (meta.type === 'line' && !isGuide(dataset)) chart.ctx.restore();
        if (isDisc(meta.type)) {
            if (chart.isDatasetVisible(index)) {
                drawDiscGloss(chart, meta);
                dimDiscSlices(chart, meta);
            }
            chart.ctx.restore();
            return;
        }
        if (!chart.isDatasetVisible(index)) return;
        if (meta.type === 'bar' && !isGuide(dataset)) {
            chart.ctx.save();
            drawBars(chart, index, meta);
            chart.ctx.restore();
        }
    },
};
