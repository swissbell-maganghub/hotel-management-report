import { gsap } from 'gsap';

// Main Navigation (tab-home): animasi dial remote dengan GSAP.
// Hanya transform/opacity yang dianimasikan; semua gerak dilewati bila pengguna memilih reduced motion.
const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

let introTimeline = null;

function setupDial(dial) {
    const readout = dial.querySelector('[data-dial-readout]');
    const pointer = dial.querySelector('[data-dial-pointer]');
    const center = dial.querySelector('.main-nav-dial__center');

    // "Layar" remote (subjudul kartu): teks lama naik keluar, teks baru naik masuk.
    const showReadout = (text) => {
        if (!readout || readout.textContent === text) return;
        gsap.killTweensOf(readout);
        if (prefersReducedMotion()) {
            readout.textContent = text;
            return;
        }
        gsap.timeline()
            .to(readout, { y: -6, autoAlpha: 0, duration: 0.12, ease: 'power1.in' })
            .call(() => { readout.textContent = text; })
            .fromTo(readout, { y: 6 }, { y: 0, autoAlpha: 1, duration: 0.22, ease: 'power2.out' });
    };
    const resetReadout = () => showReadout(readout?.dataset.default ?? '');

    dial.querySelectorAll('.main-nav-dial__seg').forEach((seg) => {
        const chip = seg.querySelector('.main-nav-dial__chip');
        const enter = () => {
            showReadout(seg.dataset.dialLabel);
            if (prefersReducedMotion()) return;
            gsap.to(seg, { x: Number(seg.dataset.dx), y: Number(seg.dataset.dy), duration: 0.3, ease: 'power3.out', overwrite: 'auto' });
            gsap.to(chip, { scale: 1.06, duration: 0.3, ease: 'power3.out', overwrite: 'auto' });
            if (pointer) {
                // Penunjuk muncul di irisan pertama, lalu berputar (arah terpendek) ke irisan berikutnya.
                if (gsap.getProperty(pointer, 'opacity') < 0.05) gsap.set(pointer, { rotation: Number(seg.dataset.angle) });
                gsap.to(pointer, { rotation: `${seg.dataset.angle}_short`, autoAlpha: 1, duration: 0.45, ease: 'power3.out', overwrite: 'auto' });
            }
        };
        const leave = () => {
            gsap.to(seg, { x: 0, y: 0, duration: 0.3, ease: 'power2.out', overwrite: 'auto' });
            gsap.to(chip, { scale: 1, duration: 0.3, ease: 'power2.out', overwrite: 'auto' });
        };
        seg.addEventListener('pointerenter', enter);
        seg.addEventListener('focus', enter);
        seg.addEventListener('pointerleave', leave);
        seg.addEventListener('blur', leave);
        seg.addEventListener('pointerdown', () => gsap.to(chip, { scale: 0.95, duration: 0.1, overwrite: 'auto' }));
    });

    if (center) {
        const enter = () => {
            showReadout(center.dataset.dialLabel);
            if (prefersReducedMotion()) return;
            gsap.to(center, { scale: 1.03, duration: 0.3, ease: 'power3.out', overwrite: 'auto' });
        };
        const leave = () => gsap.to(center, { scale: 1, duration: 0.3, ease: 'power2.out', overwrite: 'auto' });
        center.addEventListener('pointerenter', enter);
        center.addEventListener('focus', enter);
        center.addEventListener('pointerleave', leave);
        center.addEventListener('blur', leave);
        center.addEventListener('pointerdown', () => gsap.to(center, { scale: 0.97, duration: 0.1, overwrite: 'auto' }));
    }

    dial.addEventListener('pointerleave', () => {
        resetReadout();
        if (pointer) gsap.to(pointer, { autoAlpha: 0, duration: 0.25, overwrite: 'auto' });
    });
}

/**
 * Animasi masuk dial: irisan berputar searah jarum jam dipimpin penunjuk oranye + angka counter naik halus,
 * dengan durasi ringkas (~0.6s) dan GPU layer sementara agar tetap keren namun tetap ringan.
 */
export function playMainNavIntro() {
    const root = document.querySelector('[data-main-nav]');
    if (!root || !root.offsetParent) return;

    introTimeline?.progress(1).kill();
    if (prefersReducedMotion()) {
        root.classList.remove('main-nav-intro');
        return;
    }

    const q = gsap.utils.selector(root);
    const introLayers = [...q('[data-mn-card]'), ...q('.main-nav-dial__base'), ...q('.main-nav-dial__wrap'), ...q('.main-nav-dial__center')];
    gsap.set(introLayers, { willChange: 'transform, opacity' });

    introTimeline = gsap.timeline({
        paused: true,
        defaults: { ease: 'power3.out' },
        onComplete: () => gsap.set(introLayers, { clearProps: 'willChange,transform,opacity,visibility' }),
    })
        .from(q('[data-mn-card]'), { y: 12, autoAlpha: 0, duration: 0.34, stagger: 0.04, clearProps: 'transform' })
        .from(q('[data-mn-line]'), { y: 6, autoAlpha: 0, duration: 0.28, stagger: 0.03 }, 0.06)
        .from(q('[data-mn-stat]'), { y: 6, autoAlpha: 0, duration: 0.28, stagger: 0.03 }, 0.08)
        .from(q('.main-nav-dial__base'), { scale: 0.93, autoAlpha: 0, duration: 0.4 }, 0.06)
        .from(q('.main-nav-dial__center'), { scale: 0.86, autoAlpha: 0, duration: 0.45 }, 0.12);

    q('.main-nav-dial').forEach((dial, dialIndex) => {
        const start = 0.16 + dialIndex * 0.08;
        const dialWraps = dial.querySelectorAll('.main-nav-dial__wrap');
        const step = 0.035;
        const sweep = dialWraps.length * step;
        introTimeline
            .fromTo(dialWraps, { rotation: -32, scale: 0.94 }, { rotation: 0, scale: 1, duration: 0.48, ease: 'power3.out', stagger: step }, start)
            .fromTo(dialWraps, { autoAlpha: 0 }, { autoAlpha: 1, duration: 0.3, ease: 'power1.out', stagger: step }, start);

        const pointer = dial.querySelector('[data-dial-pointer]');
        if (pointer) {
            introTimeline
                .fromTo(pointer, { rotation: 0, autoAlpha: 0 }, { rotation: 360, duration: Math.max(0.32, sweep), ease: 'none' }, start)
                .to(pointer, { autoAlpha: 1, duration: 0.14 }, start)
                .to(pointer, { autoAlpha: 0, duration: 0.2 }, start + Math.max(0.32, sweep) - 0.08);
        }
    });

    introTimeline
        .from(q('.main-nav-dial__badge'), { scale: 0.6, autoAlpha: 0, duration: 0.24, stagger: 0.02 }, '>-0.15');

    q('[data-mn-count]').forEach((el) => {
        const counter = { value: 0 };
        el.textContent = '0';
        introTimeline.to(counter, {
            value: Number(el.dataset.mnCount),
            duration: 0.52,
            ease: 'power2.out',
            onUpdate: () => { el.textContent = Math.round(counter.value); },
        }, 0.12);
    });

    introTimeline.progress(0);
    root.classList.remove('main-nav-intro');
    requestAnimationFrame(() => requestAnimationFrame(() => introTimeline.play()));
}

export function initMainNav() {
    document.querySelectorAll('[data-dial]').forEach(setupDial);
    playMainNavIntro();
}
