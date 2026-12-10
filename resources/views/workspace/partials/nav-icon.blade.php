{{-- Satu set ikon (Phosphor duotone, public/images/nav) untuk Main Navigation, sidebar, dan Executive Dashboard.
     $key = kode departemen, nama tab, atau nama file ikon.
     $threeD = pakai render 3D (public/images/nav3d); kalau gambarnya belum ada, jatuh ke SVG datar. --}}
@php
    $navIconFiles = [
        'FO' => 'call-bell',
        'FNB' => 'fork-knife',
        'HK' => 'bed',
        'ENG' => 'wrench',
        'FIN' => 'coins',
        'SLS' => 'chart-line-up',
        'HR' => 'users-three',
        'home' => 'squares-four',
        'dashboard' => $user->canViewExecutiveDashboard() ? 'desktop' : 'clipboard-text',
        'executive' => 'chart-bar',
        'reports' => 'files',
        'pomec' => 'lightning',
        'wastage' => 'trash',
        'lost_breakage' => 'warning-circle',
        'receiving' => 'truck',
        'drr' => 'chart-line-up',
        'rs' => 'bed',
        'regional' => 'buildings',
        'whatsapp' => 'chats-circle',
        'online' => 'chart-line-up',
        'topology' => 'tree-structure',
        'admin' => 'user-gear',
        'audit' => 'shield-check',
        'chatbot' => 'chats-circle',
        'water' => 'drop',
        'gas' => 'flame',
        'solar' => 'gas-pump',
    ];
    $navIconName = $navIconFiles[$key] ?? $key;
    $navIconPath = public_path('images/nav/'.$navIconName.'.svg');
    $navIcon3dWebp = 'images/nav3d/'.$navIconName.'.webp';
    $navIcon3dSvg = 'images/nav3d/'.$navIconName.'.svg';
@endphp
@if (($threeD ?? false) && is_file(public_path($navIcon3dWebp)))
    <img src="{{ asset($navIcon3dWebp) }}" alt="" width="192" height="192" decoding="async" draggable="false">
@elseif (($threeD ?? false) && is_file(public_path($navIcon3dSvg)))
    <img src="{{ asset($navIcon3dSvg) }}" alt="" width="192" height="192" decoding="async" draggable="false">
@else
    {!! file_get_contents(is_file($navIconPath) ? $navIconPath : public_path('images/nav/buildings.svg')) !!}
@endif
