import { gsap } from 'gsap';

// Executive Dashboard: sapaan dan kartu masuk bergantian. Hanya transform/opacity yang dianimasikan;
// gerak hover murni CSS (app.css) supaya tidak ada kerja JavaScript saat kursor bergerak.
let intro = null;

export function playExecutiveIntro() {
    const panel = document.getElementById('tab-panel-executive');
    if (!panel || panel.classList.contains('hidden')) return;

    intro?.progress(1).kill();
    // Penyembunyi CSS dilepas di tugas yang sama dengan keadaan awal GSAP, jadi tidak ada kedipan.
    panel.dataset.execReady = '';
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    const blocks = panel.querySelectorAll('[data-own-kpis] > section:first-child, [data-own-kpis] > ul, article');
    // Transisi hover dimatikan selama intro supaya tidak berebut transform dengan GSAP.
    gsap.set(blocks, { transition: 'none' });
    const tween = gsap.from(blocks, {
        y: 8,
        autoAlpha: 0,
        duration: 0.26,
        ease: 'power2.out',
        stagger: 0.015,
        paused: true,
        clearProps: 'transform,opacity,visibility,transition',
    });
    intro = tween;
    // Mulai setelah 2 frame supaya frame pertama tidak berebut dengan penggambaran grafik.
    requestAnimationFrame(() => requestAnimationFrame(() => tween.play()));
}
