<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Beranda') | yuCopy</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/yucopy.css') }}">
    @stack('styles')
</head>
<body>
    @php($isCustomerArea = ! auth()->check() || auth()->user()->role === 'pelanggan')
    <nav class="navbar navbar-expand-lg yc-nav sticky-top">
        <div class="container">
            <a class="navbar-brand" href="{{ route('home') }}">@include('partials.reg-mark') yuCopy</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Buka menu">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="mainNav">
                <ul class="navbar-nav me-auto ms-lg-3">
                    <li class="nav-item"><a class="nav-link @if(request()->routeIs('services*')) active @endif" href="{{ route('services') }}"><span>Cetak &amp; fotokopi</span></a></li>
                    <li class="nav-item"><a class="nav-link @if(request()->routeIs('products')) active @endif" href="{{ route('products') }}"><span>Alat tulis</span></a></li>
                    <li class="nav-item"><a class="nav-link @if(request()->routeIs('tracking')) active @endif" href="{{ route('tracking') }}"><span>Cek pesanan</span></a></li>
                </ul>

                <ul class="navbar-nav align-items-lg-center gap-lg-1">
                    @if ($isCustomerArea)
                        <li class="nav-item">
                            <a class="nav-link @if(request()->routeIs('cart.*', 'checkout')) active @endif" href="{{ route('cart.index') }}">
                                <i class="bi bi-bag" aria-hidden="true"></i> <span>Keranjang</span>
                                @if (count(session('cart', [])) > 0)
                                    <span class="cart-count" aria-label="{{ count(session('cart', [])) }} item">{{ count(session('cart', [])) }}</span>
                                @endif
                            </a>
                        </li>
                    @endif
                    @auth
                        @if (auth()->user()->role !== 'pelanggan')
                            <li class="nav-item"><a class="nav-link" href="{{ route('admin.dashboard') }}"><span>Ke dashboard toko</span></a></li>
                        @endif
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown" aria-expanded="false"><span>{{ auth()->user()->name }}</span></a>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><a class="dropdown-item" href="{{ route('tracking') }}">Pesanan saya</a></li>
                                <li><a class="dropdown-item" href="{{ route('profile') }}">Profil</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <form method="POST" action="{{ route('logout') }}">
                                        @csrf
                                        <button class="dropdown-item">Keluar</button>
                                    </form>
                                </li>
                            </ul>
                        </li>
                    @else
                        <li class="nav-item"><a class="nav-link" href="{{ route('login') }}"><span>Masuk</span></a></li>
                    @endauth
                </ul>
            </div>
        </div>
    </nav>

    <main class="container py-4">
        @include('partials.flash')
        @yield('content')
    </main>

    <footer class="yc-footer">
        <div class="container d-flex flex-column flex-md-row justify-content-between gap-2">
            <div><strong class="text-body">{{ config('yucopy.store.name') }}</strong><br>{{ config('yucopy.store.address') }}</div>
            <div class="text-md-end">{{ \App\Support\StoreHours::label() }}.<br>Ambil di toko gratis, antar mulai {{ rupiah(config('yucopy.shipping.base_fee')) }}.</div>
        </div>
    </footer>

    <script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('js/name-field.js') }}"></script>
    <script src="{{ asset('js/table-stack.js') }}"></script>
    @stack('scripts')
</body>
</html>
