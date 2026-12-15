// Login dan halaman lain tidak butuh workspace (Chart.js, GSAP, tabel): muat hanya di halaman workspace.
if (document.getElementById('workspace-bootstrap')) {
    import('./workspace');
}
if (document.querySelector('[data-powerpro-module]')) {
    import('./powerpro-import');
}
if (document.querySelector('[data-pms-report]')) {
    import('./pms-report');
}
if (document.querySelector('[data-explorer-page]')) {
    import('./data-explorer');
}
