{{-- [EXECUTIVE-MODULES] Regional Report: sederajat dengan Department Reports, khusus GM & IT Admin. --}}
@include('workspace.partials.module-placeholder', [
    'moduleIcon' => 'regional',
    'moduleTitle' => 'Regional Report',
    'moduleDescription' => ($locale ?? 'id') === 'en'
        ? 'Cross-department performance summary at regional level, at the same level as Department Reports.'
        : 'Ringkasan kinerja lintas departemen pada tingkat regional, sederajat dengan Laporan Departemen.',
])
