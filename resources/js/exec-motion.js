import { gsap } from 'gsap';

const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/**
 * Parse a formatted Indonesian/English KPI string (e.g. "78,5%", "Rp 290,4 Jt", "Rp 850.000", "120 kamar")
 * so GSAP can smoothly count up from 0 while preserving exact prefix, decimals, separators, and suffix.
 */
function parseFormattedNumber(rawText) {
    const text = (rawText || '').trim();
    if (!text || text === '–' || text === '-') return null;

    const match = text.match(/^([^\d\-+]*)([-+]?\d[\d.,]*)(.*)$/);
    if (!match) return null;

    const [, prefix, numPart, suffix] = match;
    const isEn = document.documentElement.lang === 'en';
    const decSep = isEn ? '.' : ',';
    const thouSep = isEn ? ',' : '.';

    let decimals = 0;
    let normalized = numPart;
    const decIdx = numPart.lastIndexOf(decSep);
    const thouIdx = numPart.lastIndexOf(thouSep);

    if (decIdx !== -1 && (thouIdx === -1 || decIdx > thouIdx)) {
        const frac = numPart.slice(decIdx + 1);
        if (frac.length <= 2) {
            decimals = frac.length;
            normalized = numPart.replaceAll(thouSep, '').replace(decSep, '.');
        } else {
            normalized = numPart.replaceAll(thouSep, '').replaceAll(decSep, '');
        }
    } else {
        normalized = numPart.replaceAll(thouSep, '').replaceAll(decSep, '');
    }

    const target = Number.parseFloat(normalized);
    if (!Number.isFinite(target) || target === 0) return null;

    const hasThousands = numPart.includes(thouSep);

    const format = (val) => {
        const fixed = val.toFixed(decimals);
        let [intPart, fracPart] = fixed.split('.');
        if (hasThousands || Math.abs(val) >= 1000) {
            intPart = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, thouSep);
        }
        return `${prefix}${intPart}${decimals > 0 ? decSep + fracPart : ''}${suffix}`;
    };

    return { target, format, original: text };
}

function animateCountUp(elements, delay = 0) {
    elements.forEach((el, idx) => {
        const parsed = parseFormattedNumber(el.textContent);
        if (!parsed) return;
        const counter = { val: 0 };
        gsap.to(counter, {
            val: parsed.target,
            duration: 0.9,
            delay: delay + idx * 0.05,
            ease: 'power2.out',
            onUpdate: () => {
                el.textContent = parsed.format(counter.val);
            },
            onComplete: () => {
                el.textContent = parsed.original;
            },
        });
    });
}

function attachCardMicroLift(cards) {
    cards.forEach((card) => {
        if (card.tagName !== 'A' && !card.dataset.figure) return;
        card.addEventListener('pointerenter', () => {
            gsap.to(card, { y: -3, duration: 0.22, ease: 'power2.out', overwrite: 'auto' });
        });
        card.addEventListener('pointerleave', () => {
            gsap.to(card, { y: 0, duration: 0.26, ease: 'power2.out', overwrite: 'auto', clearProps: 'transform' });
        });
    });
}

function setupScrollReveal(container, itemSelector, options = {}) {
    if (!container) return;
    const items = Array.from(container.querySelectorAll(itemSelector));
    if (items.length === 0) return;

    const { y = 18, stagger = 0.055, duration = 0.5, onReveal = null } = options;
    gsap.set(items, { autoAlpha: 0, y });

    let played = false;
    const play = () => {
        if (played) return;
        played = true;
        gsap.to(items, {
            autoAlpha: 1,
            y: 0,
            duration,
            stagger,
            ease: 'power3.out',
            clearProps: 'transform,opacity,visibility',
        });
        if (typeof onReveal === 'function') onReveal();
    };

    if (!('IntersectionObserver' in window)) {
        play();
        return;
    }

    const observer = new IntersectionObserver(
        (entries) => {
            if (entries.some((entry) => entry.isIntersecting)) {
                observer.disconnect();
                play();
            }
        },
        { rootMargin: '0px 0px -6% 0px', threshold: 0.08 }
    );
    observer.observe(container);
}

function playTopAccentGleam() {
    const bar = document.createElement('div');
    bar.setAttribute('aria-hidden', 'true');
    bar.className = 'exec-no-print fixed top-0 left-0 right-0 h-[2.5px] z-[80] pointer-events-none origin-left';
    bar.style.background = 'linear-gradient(90deg, #0F2942 0%, #EF4E31 55%, #F59E0B 100%)';
    document.body.appendChild(bar);

    gsap.timeline({ onComplete: () => bar.remove() })
        .fromTo(bar, { scaleX: 0, opacity: 1 }, { scaleX: 1, duration: 0.65, ease: 'expo.out' })
        .to(bar, { opacity: 0, duration: 0.35, ease: 'power2.out' }, '+=0.15');
}

export function initExecutiveMotion() {
    const root = document.querySelector('#tab-panel-executive [data-own-kpis]');
    if (!root || prefersReducedMotion()) return;

    const kpiCards = Array.from(root.querySelectorAll('[data-exec-kpi]'));
    const pinnedCards = Array.from(root.querySelectorAll('[data-figure]'));

    // Efek hover micro-lift halus selalu aktif agar kartu terasa responsif.
    attachCardMicroLift([...kpiCards, ...pinnedCards]);

    // Animasi masuk menyeluruh hanya jalan 1x setelah login (tanpa splash screen / tirai menutupi layar).
    // Saat F5/refresh atau pindah tanggal, halaman langsung tampil instan & bersih.
    const isFirstLoginView = root.dataset.execIntro === '1'
        && !new URLSearchParams(window.location.search).has('exec_date');
    if (!isFirstLoginView) return;

    const headerItems = Array.from(root.querySelectorAll('[data-exec-hero]'));
    const headerControls = root.querySelector('[data-exec-controls]');
    const queueCard = root.querySelector('#gm-queue:not(.hidden)');
    const countEls = Array.from(root.querySelectorAll('[data-exec-count]'));
    const kpiBars = Array.from(root.querySelectorAll('[data-exec-bar]'));
    const quickBar = root.querySelector('[data-exec-quick-links]');
    const pinnedSection = root.querySelector('[data-exec-pinned-section]');
    const opsSection = root.querySelector('#exec-operations');
    const deptSection = root.querySelector('#exec-departments');

    if (headerItems.length) gsap.set(headerItems, { autoAlpha: 0, y: 20 });
    if (headerControls) gsap.set(headerControls, { autoAlpha: 0, x: 20 });
    if (queueCard) gsap.set(queueCard, { autoAlpha: 0, y: 20 });
    if (kpiCards.length) gsap.set(kpiCards, { autoAlpha: 0, y: 36, scale: 0.94 });
    if (kpiBars.length) gsap.set(kpiBars, { scaleX: 0, transformOrigin: 'left center' });
    if (quickBar) gsap.set(quickBar, { autoAlpha: 0, y: 12 });

    playTopAccentGleam();

    const master = gsap.timeline({ defaults: { ease: 'power3.out' } });

    if (headerItems.length) {
        master.to(headerItems, {
            autoAlpha: 1,
            y: 0,
            duration: 0.45,
            stagger: 0.05,
            clearProps: 'transform,opacity,visibility',
        }, 0.04);
    }

    if (headerControls) {
        master.to(headerControls, {
            autoAlpha: 1,
            x: 0,
            duration: 0.45,
            clearProps: 'transform,opacity,visibility',
        }, '<+0.06');
    }

    if (queueCard) {
        master.to(queueCard, {
            autoAlpha: 1,
            y: 0,
            duration: 0.45,
            clearProps: 'transform,opacity,visibility',
        }, '<+0.06');
    }

    if (kpiCards.length) {
        master.to(kpiCards, {
            autoAlpha: 1,
            y: 0,
            scale: 1,
            duration: 0.65,
            stagger: 0.09,
            clearProps: 'transform,opacity,visibility',
            onStart: () => animateCountUp(countEls, 0.08),
        }, '<+0.06');
    }

    if (kpiBars.length) {
        master.to(kpiBars, {
            scaleX: 1,
            duration: 0.72,
            stagger: 0.06,
            ease: 'expo.out',
            clearProps: 'transform',
        }, '<+0.15');
    }

    if (quickBar) {
        master.to(quickBar, {
            autoAlpha: 1,
            y: 0,
            duration: 0.38,
            clearProps: 'transform,opacity,visibility',
        }, '<+0.1');
    }

    master.call(() => {
        setupScrollReveal(pinnedSection, '[data-figure]', { y: 20, stagger: 0.06, duration: 0.5 });
        setupScrollReveal(opsSection, 'article', { y: 20, stagger: 0.07, duration: 0.5 });
        setupScrollReveal(deptSection, 'tbody tr', {
            y: 10,
            stagger: 0.04,
            duration: 0.38,
            onReveal: () => {
                const monthBars = Array.from(deptSection?.querySelectorAll('[data-dept-month] > span:first-child') || []);
                if (monthBars.length) {
                    gsap.fromTo(
                        monthBars,
                        { scaleX: 0, transformOrigin: 'left center' },
                        { scaleX: 1, duration: 0.45, stagger: 0.007, ease: 'power2.out', clearProps: 'transform' }
                    );
                }
            },
        });
    }, null, '>-0.2');
}
