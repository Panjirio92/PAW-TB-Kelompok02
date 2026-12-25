<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Dashboard') | yuCopy Toko</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/yucopy.css') }}">
    @stack('styles')
</head>
<body>
@php($isOwner = auth()->user()->role === 'pemilik')
@php($menu = fn ($route) => request()->routeIs($route) ? 'active' : '')
<div class="admin-wrap">
    {{-- Menu berbeda untuk pemilik & staf (hak akses tetap dijaga di route) --}}
    <aside class="sidebar" id="sidebar" aria-label="Menu toko">
        <a href="{{ route('admin.dashboard') }}" class="brand">@include('partials.reg-mark') yuCopy</a>

        <div class="menu-label">Harian</div>
        <a class="nav-link {{ $menu('admin.dashboard') }}" href="{{ route('admin.dashboard') }}"><i class="bi bi-house" aria-hidden="true"></i><span>Ringkasan</span></a>
        <a class="nav-link {{ $menu('admin.orders.*') }}" href="{{ route('admin.orders.index') }}"><i class="bi bi-receipt" aria-hidden="true"></i><span>Pesanan</span></a>
        <a class="nav-link {{ $menu('admin.daily-report') }}" href="{{ route('admin.daily-report') }}"><i class="bi bi-cash-coin" aria-hidden="true"></i><span>Laporan harian</span></a>

        <div class="menu-label">Barang &amp; layanan</div>
        <a class="nav-link {{ $menu('admin.products.*') }}" href="{{ route('admin.products.index') }}"><i class="bi bi-box-seam" aria-hidden="true"></i><span>Produk ATK</span></a>
        <a class="nav-link {{ $menu('admin.services.*') }}" href="{{ route('admin.services.index') }}"><i class="bi bi-printer" aria-hidden="true"></i><span>Layanan cetak</span></a>
        @if ($isOwner)
            <a class="nav-link {{ $menu('admin.categories.*') }}" href="{{ route('admin.categories.index') }}"><i class="bi bi-tags" aria-hidden="true"></i><span>Kategori ATK</span></a>

            <div class="menu-label">Pemilik</div>
            <a class="nav-link {{ $menu('admin.statistics') }}" href="{{ route('admin.statistics') }}"><i class="bi bi-graph-up" aria-hidden="true"></i><span>Statistik</span></a>
            <a class="nav-link {{ $menu('admin.reports.*') }}" href="{{ route('admin.reports.index') }}"><i class="bi bi-journal-text" aria-hidden="true"></i><span>Laporan keuangan</span></a>
            <a class="nav-link {{ $menu('admin.users.*') }}" href="{{ route('admin.users.index') }}"><i class="bi bi-people" aria-hidden="true"></i><span>Pengguna</span></a>
        @endif

        <div class="menu-label">Lainnya</div>
        <a class="nav-link" href="{{ route('home') }}" target="_blank" rel="noopener"><i class="bi bi-shop" aria-hidden="true"></i><span>Buka halaman toko</span></a>
    </aside>
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <div class="admin-main">
        <header class="topbar">
            <div class="d-flex align-items-center gap-2">
                <button class="btn btn-light d-lg-none" id="sidebarToggle" aria-label="Buka menu" aria-controls="sidebar"><i class="bi bi-list"></i></button>
                <h1>@yield('title', 'Ringkasan')</h1>
            </div>
            <div class="d-flex align-items-center gap-3">
                <a href="{{ route('profile') }}" class="who d-none d-sm-block text-body" title="Ubah profil & password">
                    <div class="fw-semibold">{{ auth()->user()->name }}</div>
                    <small>{{ $isOwner ? 'Pemilik' : 'Staf' }}, ubah profil</small>
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="btn btn-light btn-sm">Keluar</button>
                </form>
            </div>
        </header>

        <main class="admin-content">
            @unless (\App\Support\StoreHours::isOpenAt(now()))
                <div class="closed-banner" role="status">
                    <strong>Toko sedang tutup.</strong>
                    {{ \App\Support\StoreHours::label() }}. Buka lagi {{ \App\Support\StoreHours::nextOpening(now())->translatedFormat('l, j M \p\u\k\u\l H.i') }}.
                    Perubahan status di luar jam buka perlu konfirmasi dan tercatat di riwayat pesanan.
                </div>
            @endunless
            @include('partials.flash')
            @yield('content')
        </main>
    </div>
</div>

<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('js/name-field.js') }}"></script>
<script src="{{ asset('js/table-stack.js') }}"></script>
<script>
    // Kotak centang yang membuka tombol (konfirmasi sebelum aksi): data-unlocks="<id tombol>"
    document.querySelectorAll('input[type=checkbox][data-unlocks]').forEach(function (box) {
        var btn = document.getElementById(box.dataset.unlocks);
        box.addEventListener('change', function () { btn.disabled = !box.checked; });
    });
</script>
<script>
    // Menu samping di layar kecil
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const toggle = document.getElementById('sidebarToggle');
    const setMenu = open => { sidebar.classList.toggle('show', open); backdrop.classList.toggle('show', open); toggle.setAttribute('aria-expanded', open); };
    toggle.addEventListener('click', () => setMenu(!sidebar.classList.contains('show')));
    backdrop.addEventListener('click', () => setMenu(false));
</script>
@stack('scripts')
</body>
</html>
