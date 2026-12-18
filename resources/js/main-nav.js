import { gsap } from 'gsap';

// Main Navigation (tab-home): gerak dial saat disentuh kursor (GSAP). Isi halaman tampil langsung tanpa animasi masuk.
// Hanya transform/opacity yang dianimasikan; semua gerak dilewati bila pengguna memilih reduced motion.
const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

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

function playHomeLoginEntrance() {
    const panel = document.getElementById('tab-panel-home');
    if (!panel || panel.dataset.homeIntro !== '1' || prefersReducedMotion()) return;

    const bar = document.createElement('div');
    bar.setAttribute('aria-hidden', 'true');
    bar.className = 'exec-no-print fixed top-0 left-0 right-0 h-[3px] z-[80] pointer-events-none origin-left';
    bar.style.background = 'linear-gradient(90deg, #0F2942 0%, #EF4E31 55%, #F59E0B 100%)';
    document.body.appendChild(bar);
    gsap.timeline({ onComplete: () => bar.remove() })
        .fromTo(bar, { scaleX: 0, opacity: 1 }, { scaleX: 1, duration: 0.7, ease: 'expo.out' })
        .to(bar, { opacity: 0, duration: 0.35, ease: 'power2.out' }, '+=0.15');

    const root = panel.querySelector('[data-main-nav]');
    if (!root) return;

    const banner = root.querySelector(':scope > section');
    const tiles = Array.from(root.querySelectorAll('section button, section a'));

    const tl = gsap.timeline({ defaults: { ease: 'power3.out' } });
    if (banner) {
        tl.fromTo(banner, { y: -14, autoAlpha: 0 }, { y: 0, autoAlpha: 1, duration: 0.5, clearProps: 'transform,opacity,visibility' }, 0.04);
    }
    if (tiles.length) {
        tl.fromTo(
            tiles,
            { y: 26, scale: 0.92, autoAlpha: 0 },
            { y: 0, scale: 1, autoAlpha: 1, duration: 0.55, stagger: 0.04, ease: 'back.out(1.2)', clearProps: 'transform,opacity,visibility' },
            0.12
        );
    }
}

export function initMainNav() {
    document.querySelectorAll('[data-dial]').forEach(setupDial);
    playHomeLoginEntrance();
}
