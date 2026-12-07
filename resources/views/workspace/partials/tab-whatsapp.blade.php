{{-- [EXECUTIVE-MODULES] WhatsApp Revenue: menu revenue channel WhatsApp, khusus GM & IT Admin. --}}
@include('workspace.partials.module-placeholder', [
    'moduleIcon' => 'whatsapp',
    'moduleTitle' => 'WhatsApp Revenue',
    'moduleDescription' => ($locale ?? 'id') === 'en'
        ? 'Revenue from the WhatsApp reservation channel, with its own summary and period filter.'
        : 'Pendapatan dari channel reservasi WhatsApp, dengan ringkasan dan filter periode tersendiri.',
])
