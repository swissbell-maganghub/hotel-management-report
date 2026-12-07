{{-- [EXECUTIVE-MODULES] Online Revenue Sync: menu sinkronisasi revenue online (OTA), khusus GM & IT Admin. --}}
@include('workspace.partials.module-placeholder', [
    'moduleIcon' => 'online',
    'moduleTitle' => 'Online Revenue Sync',
    'moduleDescription' => ($locale ?? 'id') === 'en'
        ? 'Synchronisation and monitoring of online (OTA) revenue, with its own summary and period filter.'
        : 'Sinkronisasi dan pemantauan pendapatan online (OTA), dengan ringkasan dan filter periode tersendiri.',
])
