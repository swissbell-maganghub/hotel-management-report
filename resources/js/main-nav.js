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
 * Animasi masuk ringan: kartu dan dial muncul serentak secara halus (~0.3s) tanpa memutar
 * belasan elemen clip-path polygon satu per satu agar Main Navigation langsung siap pakai.
 */
export function playMainNavIntro() {
    const root = document.querySelector('[data-main-nav]');
    if (!root || !root.offsetParent) return;

    introTimeline?.progress(1).kill();
    root.classList.remove('main-nav-intro');
    if (prefersReducedMotion()) return;

    const q = gsap.utils.selector(root);
    const cards = q('[data-mn-card]');
    const dials = q('.main-nav-dial');

    introTimeline = gsap.timeline({
        paused: true,
        defaults: { ease: 'power2.out' },
    })
        .from(cards, { y: 10, autoAlpha: 0, duration: 0.28, stagger: 0.04, clearProps: 'transform,opacity,visibility' })
        .from(dials, { scale: 0.96, autoAlpha: 0, duration: 0.28, stagger: 0.04, clearProps: 'transform,opacity,visibility' }, 0.04);

    introTimeline.progress(0);
    requestAnimationFrame(() => introTimeline.play());
}

export function initMainNav() {
    document.querySelectorAll('[data-dial]').forEach(setupDial);
    playMainNavIntro();
}
