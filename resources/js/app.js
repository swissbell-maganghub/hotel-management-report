// Login dan halaman lain tidak butuh workspace (Chart.js, GSAP, tabel): muat hanya di halaman workspace.
if (document.getElementById('workspace-bootstrap')) {
    import('./workspace');
}
