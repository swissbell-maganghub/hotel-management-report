import { gsap } from 'gsap';

const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const INTRO_SESSION_KEY = 'sbwm_exec_intro_seen';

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
            duration: 0.95,
            delay: delay + idx * 0.06,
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

function shouldPlayIntroCurtain() {
    const params = new URLSearchParams(window.location.search);
    // Saat berpindah tanggal historis (?exec_date=), lewati tirai agar terasa instan.
    if (params.has('exec_date')) return false;

    const navEntry = performance.getEntriesByType?.('navigation')?.[0];
    const isReload = navEntry?.type === 'reload';
    const alreadySeen = (() => {
        try {
            return sessionStorage.getItem(INTRO_SESSION_KEY) === '1';
        } catch {
            return false;
        }
    })();

    return !alreadySeen || isReload;
}

function buildIntroCurtain(root) {
    const logoUrl = root.dataset.execLogo || '/images/swissbel-icon.png';
    const isEn = document.documentElement.lang === 'en';
    const subtitle = isEn ? 'Executive Dashboard' : 'Ringkasan Eksekutif Harian';

    const curtain = document.createElement('div');
    curtain.id = 'exec-luxury-curtain';
    curtain.setAttribute('aria-hidden', 'true');
    curtain.className = 'exec-no-print fixed inset-0 z-[90] flex items-center justify-center overflow-hidden pointer-events-auto';
    curtain.style.cssText = 'background: radial-gradient(circle at 50% 42%, #143252 0%, #0A1829 68%, #060F1A 100%); clip-path: inset(0% 0% 0% 0%);';

    curtain.innerHTML = `
        <div class="exec-curtain-glow absolute w-[28rem] h-[28rem] rounded-full opacity-0 pointer-events-none"
             style="background: radial-gradient(circle, rgba(239,78,49,0.22) 0%, rgba(30,107,123,0.14) 45%, transparent 72%); filter: blur(24px);"></div>
        <div class="relative z-10 flex flex-col items-center text-center px-6">
            <div class="relative flex items-center justify-center">
                <span class="exec-curtain-ring absolute -inset-3 rounded-3xl border border-white/25 opacity-0"></span>
                <img src="${logoUrl}" alt="" class="exec-curtain-logo w-16 h-16 rounded-2xl shadow-[0_18px_45px_rgba(0,0,0,0.45)] object-cover opacity-0" />
            </div>
            <div class="exec-curtain-line mt-5 h-px w-28 origin-center scale-x-0"
                 style="background: linear-gradient(90deg, transparent, #EF4E31, #F59E0B, transparent);"></div>
            <p class="exec-curtain-brand mt-4 text-xs sm:text-sm font-heading font-extrabold uppercase tracking-[0.28em] text-white opacity-0">
                Swiss-Belhotel Waterfront Makassar
            </p>
            <p class="exec-curtain-sub mt-1.5 text-2xs sm:text-xs font-medium tracking-[0.14em] uppercase text-slate-300/80 opacity-0">
                ${subtitle}
            </p>
        </div>
    `;

    document.body.appendChild(curtain);
    return curtain;
}

function attachCardMicroLift(cards) {
    cards.forEach((card) => {
        if (card.tagName !== 'A' && !card.dataset.figure) return;
        card.addEventListener('pointerenter', () => {
            gsap.to(card, { y: -4, duration: 0.24, ease: 'power2.out', overwrite: 'auto' });
        });
        card.addEventListener('pointerleave', () => {
            gsap.to(card, { y: 0, duration: 0.28, ease: 'power2.out', overwrite: 'auto', clearProps: 'transform' });
        });
    });
}

function setupScrollReveal(container, itemSelector, options = {}) {
    if (!container) return;
    const items = Array.from(container.querySelectorAll(itemSelector));
    if (items.length === 0) return;

    const { y = 20, stagger = 0.06, duration = 0.55, onReveal = null } = options;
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

export function initExecutiveMotion() {
    const root = document.querySelector('#tab-panel-executive [data-own-kpis]');
    if (!root || prefersReducedMotion()) return;

    const headerItems = Array.from(root.querySelectorAll('[data-exec-hero]'));
    const headerControls = root.querySelector('[data-exec-controls]');
    const queueCard = root.querySelector('#gm-queue:not(.hidden)');
    const kpiCards = Array.from(root.querySelectorAll('[data-exec-kpi]'));
    const countEls = Array.from(root.querySelectorAll('[data-exec-count]'));
    const kpiBars = Array.from(root.querySelectorAll('[data-exec-bar]'));
    const quickBar = root.querySelector('[data-exec-quick-links]');
    const pinnedSection = root.querySelector('[data-exec-pinned-section]');
    const opsSection = root.querySelector('#exec-operations');
    const deptSection = root.querySelector('#exec-departments');

    // Siapkan posisi awal elemen di atas lipatan (above-the-fold) secara halus.
    if (headerItems.length) gsap.set(headerItems, { autoAlpha: 0, y: 18 });
    if (headerControls) gsap.set(headerControls, { autoAlpha: 0, x: 16 });
    if (queueCard) gsap.set(queueCard, { autoAlpha: 0, y: 18, scale: 0.99 });
    if (kpiCards.length) gsap.set(kpiCards, { autoAlpha: 0, y: 26, scale: 0.96 });
    if (kpiBars.length) gsap.set(kpiBars, { scaleX: 0, transformOrigin: 'left center' });
    if (quickBar) gsap.set(quickBar, { autoAlpha: 0, y: 10 });

    const master = gsap.timeline({ defaults: { ease: 'power3.out' } });

    if (shouldPlayIntroCurtain()) {
        try {
            sessionStorage.setItem(INTRO_SESSION_KEY, '1');
        } catch {}

        const curtain = buildIntroCurtain(root);
        const logo = curtain.querySelector('.exec-curtain-logo');
        const ring = curtain.querySelector('.exec-curtain-ring');
        const glow = curtain.querySelector('.exec-curtain-glow');
        const line = curtain.querySelector('.exec-curtain-line');
        const brand = curtain.querySelector('.exec-curtain-brand');
        const sub = curtain.querySelector('.exec-curtain-sub');

        master
            .fromTo(glow, { scale: 0.6, autoAlpha: 0 }, { scale: 1.05, autoAlpha: 1, duration: 0.48, ease: 'power2.out' }, 0)
            .fromTo(logo, { scale: 0.72, y: 14, autoAlpha: 0 }, { scale: 1, y: 0, autoAlpha: 1, duration: 0.44, ease: 'back.out(1.6)' }, 0.04)
            .fromTo(ring, { scale: 0.86, autoAlpha: 0 }, { scale: 1.16, autoAlpha: 0.65, duration: 0.42, ease: 'power2.out' }, 0.1)
            .to(ring, { scale: 1.32, autoAlpha: 0, duration: 0.34, ease: 'power2.in' }, 0.42)
            .to(line, { scaleX: 1, duration: 0.4, ease: 'expo.out' }, 0.16)
            .fromTo(brand, { y: 10, autoAlpha: 0, letterSpacing: '0.36em' }, { y: 0, autoAlpha: 1, letterSpacing: '0.26em', duration: 0.42, ease: 'power3.out' }, 0.2)
            .fromTo(sub, { y: 8, autoAlpha: 0 }, { y: 0, autoAlpha: 1, duration: 0.36, ease: 'power2.out' }, 0.28)
            // Tirai menyapu naik dengan mulus membuka dashboard eksekutif di baliknya.
            .to(curtain, {
                clipPath: 'inset(0% 0% 100% 0%)',
                duration: 0.62,
                ease: 'power4.inOut',
                onComplete: () => curtain.remove(),
            }, 0.72);
    }

    const stageStart = master.duration() > 0 ? '-=0.28' : 0.04;

    if (headerItems.length) {
        master.to(headerItems, {
            autoAlpha: 1,
            y: 0,
            duration: 0.48,
            stagger: 0.06,
            clearProps: 'transform,opacity,visibility',
        }, stageStart);
    }

    if (headerControls) {
        master.to(headerControls, {
            autoAlpha: 1,
            x: 0,
            duration: 0.48,
            clearProps: 'transform,opacity,visibility',
        }, '<+0.08');
    }

    if (queueCard) {
        master.to(queueCard, {
            autoAlpha: 1,
            y: 0,
            scale: 1,
            duration: 0.48,
            clearProps: 'transform,opacity,visibility',
        }, '<+0.08');
    }

    if (kpiCards.length) {
        master.to(kpiCards, {
            autoAlpha: 1,
            y: 0,
            scale: 1,
            duration: 0.56,
            stagger: 0.08,
            clearProps: 'transform,opacity,visibility',
            onStart: () => animateCountUp(countEls, 0.06),
        }, '<+0.06');
    }

    if (kpiBars.length) {
        master.to(kpiBars, {
            scaleX: 1,
            duration: 0.78,
            stagger: 0.07,
            ease: 'expo.out',
            clearProps: 'transform',
        }, '<+0.18');
    }

    if (quickBar) {
        master.to(quickBar, {
            autoAlpha: 1,
            y: 0,
            duration: 0.42,
            clearProps: 'transform,opacity,visibility',
        }, '<+0.12');
    }

    // Hover micro-lift halus pada kartu KPI & kartu Kinerja Hotel.
    attachCardMicroLift([
        ...kpiCards,
        ...Array.from(root.querySelectorAll('[data-figure]')),
    ]);

    // Seksi bawah (Kinerja Hotel, Operasional 30 Hari, Matriks Departemen) muncul halus saat masuk viewport.
    master.call(() => {
        setupScrollReveal(pinnedSection, '[data-figure]', { y: 24, stagger: 0.07, duration: 0.55 });
        setupScrollReveal(opsSection, 'article', { y: 24, stagger: 0.08, duration: 0.56 });
        setupScrollReveal(deptSection, 'tbody tr', {
            y: 12,
            stagger: 0.045,
            duration: 0.42,
            onReveal: () => {
                const monthBars = Array.from(deptSection?.querySelectorAll('[data-dept-month] > span:first-child') || []);
                if (monthBars.length) {
                    gsap.fromTo(
                        monthBars,
                        { scaleX: 0, transformOrigin: 'left center' },
                        { scaleX: 1, duration: 0.5, stagger: 0.008, ease: 'power2.out', clearProps: 'transform' }
                    );
                }
            },
        });
    }, null, '>-0.25');
}
