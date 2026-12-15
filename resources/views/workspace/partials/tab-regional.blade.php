{{-- [EXECUTIVE-MODULES] Regional Report: khusus GM & IT Admin. --}}
@include('workspace.partials.module-placeholder', [
    'moduleIcon' => 'regional',
    'moduleTitle' => 'Regional Report',
    'moduleDescription' => ($locale ?? 'id') === 'en'
        ? 'Cross-department performance summary at regional level.'
        : 'Ringkasan kinerja lintas departemen pada tingkat regional.',
])
