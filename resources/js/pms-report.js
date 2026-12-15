// [DATA-HUB] Aksi pada halaman baca laporan PMS: lipat rincian, setujui, minta revisi, ajukan, hapus, dan cetak.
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
        const isDelete = action === 'delete';
        if (isDelete && !window.confirm(button.dataset.confirm)) return;

        button.disabled = true;
        try {
            const response = await fetch(isDelete ? root.dataset.baseUrl : `${root.dataset.baseUrl}/${action}`, {
                method: isDelete ? 'DELETE' : 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/json', Accept: 'application/json' },
                body: isDelete ? null : JSON.stringify({ note: root.querySelector('[data-pms-note]')?.value || '' }),
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                window.showToast?.(data.message || 'Error', 'error');
                return;
            }
            window.location.assign(isDelete ? root.dataset.backUrl : window.location.href);
        } finally {
            button.disabled = false;
        }
    });

    if (root.dataset.print === '1') {
        window.addEventListener('load', () => window.print());
    }
}
