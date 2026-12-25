@extends('layouts.app')
@section('title', 'Cetak, fotokopi & alat tulis')

@section('content')
<section class="hero">
    <div class="row gx-4 gx-lg-5 gy-5 align-items-center">
        <div class="col-lg-6">
            <h1 class="hero-title">Kirim filenya, kami yang cetak.</h1>
            <p class="hero-lead">Unggah dokumen dari HP, pilih halaman yang mau dicetak, lalu ambil di toko atau tunggu diantar. Tidak perlu antre chat WhatsApp.</p>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('services.order', $services->firstWhere('service_type', 'print') ?? 1) }}" class="btn btn-primary btn-lg">Unggah file untuk dicetak</a>
                <a href="{{ route('products') }}" class="btn btn-light btn-lg">Beli alat tulis</a>
            </div>
            <p class="small text-muted mt-3 mb-0">Bisa pesan tanpa daftar akun. Cukup nama dan nomor WhatsApp.</p>
        </div>

        <div class="col-lg-6">
            {{-- Papan daftar harga seperti di dinding toko --}}
            <div class="price-board">
                <h2>Daftar harga</h2>
                @foreach ($services as $service)
                    <div class="price-row">
                        <a class="name text-body" href="{{ route('services.order', $service) }}">{{ $service->service_name }}</a>
                        <span class="leader" aria-hidden="true"></span>
                        <span class="value">{{ rupiah($service->price_per_unit) }}</span>
                        <span class="unit">/{{ $service->unit_label }}</span>
                    </div>
                    @if ($service->priceTiers->isNotEmpty())
                        @php($best = $service->priceTiers->last())
                        <p class="price-note mt-0 mb-1">Mulai {{ $best->min_qty }} {{ $service->unit_label }}: <span class="stabilo">{{ rupiah($best->price_per_unit) }}</span></p>
                    @endif
                @endforeach
                <p class="price-note border-top pt-2 mt-2">Harga grosir dan bolak-balik dihitung otomatis saat memesan.</p>
            </div>
        </div>
    </div>
</section>

<ol class="steps">
    <li>
        <span class="step-no">1</span>
        <h3>Unggah file</h3>
        <p>PDF dibaca otomatis jumlah halamannya. Pilih semua atau sebagian halaman.</p>
    </li>
    <li>
        <span class="step-no">2</span>
        <h3>Ambil atau diantar</h3>
        <p>Ambil di toko tanpa ongkir, atau tandai lokasi di peta untuk diantar kurir.</p>
    </li>
    <li>
        <span class="step-no">3</span>
        <h3>Pantau dengan nomor invoice</h3>
        <p>Status berubah saat dokumen diproses, siap diambil, atau sedang diantar.</p>
    </li>
</ol>

<section>
    <div class="d-flex justify-content-between align-items-baseline mb-3">
        <h2 class="section-title">Alat tulis yang baru masuk</h2>
        <a href="{{ route('products') }}">Lihat semua alat tulis</a>
    </div>
    <div class="row g-3">
        @foreach ($featuredProducts as $product)
            <div class="col-6 col-lg-3">
                @include('front.partials.product-card', ['product' => $product, 'withForm' => false])
            </div>
        @endforeach
    </div>
</section>
@endsection
