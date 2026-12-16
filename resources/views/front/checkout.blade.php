@extends('layouts.app')
@section('title', 'Checkout')

@push('styles')
<link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">
@endpush

@section('content')
<h1 class="page-title">Pengambilan &amp; pembayaran</h1>
<p class="page-lead">{{ $requiresPrepayment ? 'Pesanan ini dibayar dulu lewat QRIS atau transfer, lalu dikerjakan.' : 'Bayar saat mengambil di toko atau saat pesanan tiba. Bisa juga bayar duluan lewat QRIS/transfer.' }}</p>

@unless ($storeOpen)
    <div class="alert alert-warning">Toko sedang tutup. Pesanan tetap bisa dibuat dan mulai dikerjakan {{ $nextOpening->translatedFormat('l, j F') }} pukul {{ $nextOpening->format('H.i') }}.</div>
@endunless

@error('cart')
    <div class="alert alert-danger">{{ $message }} <a href="{{ route('cart.index') }}">Buka keranjang</a></div>
@enderror

<form method="POST" action="{{ route('checkout.store') }}" novalidate>
    @csrf
    <div class="row g-4">
        <div class="col-lg-7">
            @guest
                <div class="card mb-3">
                    <div class="card-header">Data pemesan</div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <label class="form-label" for="guest_name">Nama</label>
                                <input type="text" name="guest_name" id="guest_name" value="{{ old('guest_name') }}" autocomplete="name" data-person-name class="form-control @error('guest_name') is-invalid @enderror">
                                @error('guest_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label" for="guest_phone">Nomor WhatsApp</label>
                                <input type="tel" name="guest_phone" id="guest_phone" value="{{ old('guest_phone') }}" autocomplete="tel" inputmode="tel" placeholder="0812 3456 7890" class="form-control @error('guest_phone') is-invalid @enderror">
                                @error('guest_phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>
                        <p class="form-text mb-0 mt-2">Toko menghubungi nomor ini jika ada kendala. 4 digit terakhirnya dipakai untuk membuka detail pesanan di halaman Cek pesanan.
                            Punya akun? <a href="{{ route('login') }}">Masuk</a> agar pesanan tersimpan di riwayat.</p>
                    </div>
                </div>
            @endguest

            <div class="card mb-3">
                <div class="card-header">Cara mengambil pesanan</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <label class="method-option">
                                <input type="radio" name="delivery_method" value="pickup" class="form-check-input me-1" @checked(old('delivery_method', 'pickup') === 'pickup')>
                                <strong>Ambil di toko</strong>
                                <div class="small text-muted mt-1">Tanpa ongkir. Datang setelah status menjadi siap diambil.</div>
                            </label>
                        </div>
                        <div class="col-sm-6">
                            <label class="method-option">
                                <input type="radio" name="delivery_method" value="delivery" class="form-check-input me-1" @checked(old('delivery_method') === 'delivery')>
                                <strong>Antar kurir</strong>
                                <div class="small text-muted mt-1">{{ rupiah($shipping['base_fee']) }} sampai {{ $shipping['base_km'] }} km, lalu +{{ rupiah($shipping['per_km']) }} per km. Jangkauan {{ $shipping['max_km'] }} km.</div>
                            </label>
                        </div>
                    </div>
                    @error('delivery_method') <div class="text-danger small mt-2">{{ $message }}</div> @enderror

                    {{-- Lokasi antar: pilih titik di peta --}}
                    <div class="mt-4" id="deliveryBox">
                        <div class="d-flex justify-content-between align-items-end mb-2">
                            <label class="form-label mb-0">Titik antar <span class="text-muted fw-normal small">(klik peta atau geser pin)</span></label>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="myLocationBtn">Pakai lokasi saya</button>
                        </div>
                        <div id="map" class="rounded border" style="height:300px"></div>
                        <div class="small mt-2" id="distanceInfo"></div>
                        <div class="small text-warning mt-1 d-none" id="offlineInfo">Gambar peta tidak bisa dimuat (tidak ada internet). Pin tetap bisa digeser, tapi isi juga alamat lengkap di bawah.</div>
                        @error('delivery_lat') <div class="text-danger small mt-1">{{ $message }}</div> @enderror

                        <input type="hidden" name="delivery_lat" id="delivery_lat" value="{{ old('delivery_lat') }}">
                        <input type="hidden" name="delivery_lng" id="delivery_lng" value="{{ old('delivery_lng') }}">

                        <div class="mt-3">
                            <label class="form-label" for="delivery_landmark">Patokan <span class="text-muted fw-normal small">(opsional)</span></label>
                            <input type="text" name="delivery_landmark" id="delivery_landmark" value="{{ old('delivery_landmark') }}" class="form-control @error('delivery_landmark') is-invalid @enderror" placeholder="Masuk gang sebelah warung Bu Sri, pagar hijau">
                            @error('delivery_landmark') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="mt-3">
                            <label class="form-label" for="delivery_address">Alamat <span class="text-muted fw-normal small" id="addressHint">(terisi otomatis dari peta, boleh diubah)</span></label>
                            <textarea name="delivery_address" id="delivery_address" rows="2" class="form-control @error('delivery_address') is-invalid @enderror" placeholder="Nama jalan, nomor rumah/kos">{{ old('delivery_address') }}</textarea>
                            @error('delivery_address') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">Catatan untuk toko <span class="fw-normal text-muted small">(opsional)</span></div>
                <div class="card-body">
                    <textarea name="notes" rows="3" class="form-control @error('notes') is-invalid @enderror" placeholder="Contoh: jilid warna biru, kertas 80 gsm">{{ old('notes') }}</textarea>
                    @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="nota sticky-lg-top" style="top:90px">
                <div class="nota-head"><span class="shop">{{ config('yucopy.store.name') }}</span><small>Rincian pesanan</small></div>
                @foreach ($items as $item)
                    <div class="nota-line">
                        <span class="desc">{{ $item->name }}<small>{{ $item->billed }} × {{ rupiah($item->price) }}</small></span>
                        <span class="amt">{{ rupiah($item->subtotal) }}</span>
                    </div>
                @endforeach
                <hr class="nota-rule">
                <div class="nota-line"><span class="desc">Subtotal</span><span class="amt">{{ rupiah($itemsTotal) }}</span></div>
                <div class="nota-line"><span class="desc">Ongkir <span id="shippingKm"></span></span><span class="amt" id="shippingText">Rp 0</span></div>
                <hr class="nota-rule">
                <div class="nota-total"><span>Total</span><span class="amt" id="totalText">{{ rupiah($itemsTotal) }}</span></div>
                @if ($requiresPrepayment)
                    <div class="small mt-3" style="font-family: var(--font-sans)">
                        <strong>Wajib bayar dulu.</strong> Nilai jasa cetak mulai {{ rupiah(config('yucopy.payment.prepay_min_service')) }} harus dibayar sebelum dikerjakan. Setelah pesanan dibuat, bayar lewat QRIS atau transfer dan unggah buktinya.
                    </div>
                @endif
                <button class="btn btn-primary btn-lg w-100 mt-3">{{ $requiresPrepayment ? 'Buat pesanan & lanjut bayar' : 'Buat pesanan' }}</button>
                <div class="nota-foot">Total dihitung ulang oleh sistem saat pesanan dibuat.</div>
            </div>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
<script>
    // Pratinjau ongkir di browser (rumus sama dengan App\Support\ShippingCalculator; server tetap menghitung ulang)
    const itemsTotal = {{ (float) $itemsTotal }};
    const store = { lat: {{ $store['lat'] }}, lng: {{ $store['lng'] }} };
    const tariff = @json($shipping);
    const fmt = n => 'Rp ' + Math.round(n).toLocaleString('id-ID');
    const $ = id => document.getElementById(id);

    function distanceKm(a, b) {
        const R = 6371, rad = d => d * Math.PI / 180;
        const dLat = rad(b.lat - a.lat), dLng = rad(b.lng - a.lng);
        const h = Math.sin(dLat / 2) ** 2 + Math.cos(rad(a.lat)) * Math.cos(rad(b.lat)) * Math.sin(dLng / 2) ** 2;
        return Math.round(R * 2 * Math.atan2(Math.sqrt(h), Math.sqrt(1 - h)) * 100) / 100;
    }
    function shippingCost(km) {
        if (km === null || km <= tariff.base_km) return tariff.base_fee;
        return tariff.base_fee + Math.ceil(km - tariff.base_km) * tariff.per_km;
    }

    let map = null, marker = null;

    function refresh() {
        const isDelivery = document.querySelector('input[name=delivery_method]:checked')?.value === 'delivery';
        $('deliveryBox').classList.toggle('d-none', !isDelivery);
        if (isDelivery && !map) initMap();
        if (map) setTimeout(() => map.invalidateSize(), 50);

        let ship = 0, km = null;
        if (isDelivery) {
            const lat = parseFloat($('delivery_lat').value), lng = parseFloat($('delivery_lng').value);
            if (!isNaN(lat)) {
                km = distanceKm(store, { lat, lng });
                const tooFar = km > tariff.max_km;
                $('distanceInfo').innerHTML = tooFar
                    ? `<span class="text-danger">Jarak ${km} km, di luar jangkauan antar (${tariff.max_km} km). Pilih ambil di toko.</span>`
                    : `Jarak dari toko sekitar <strong>${km} km</strong>`;
            }
            ship = shippingCost(km);
        }
        $('shippingKm').textContent = km !== null ? `(${km} km)` : '';
        $('shippingText').textContent = fmt(ship);
        $('totalText').textContent = fmt(itemsTotal + ship);
    }

    function setPoint(latlng, fillAddress = true) {
        $('delivery_lat').value = latlng.lat.toFixed(7);
        $('delivery_lng').value = latlng.lng.toFixed(7);
        marker.setLatLng(latlng);
        refresh();
        if (fillAddress) reverseGeocode(latlng);
    }

    // Isi alamat otomatis dari OpenStreetMap (butuh internet; gagal = diam saja)
    function reverseGeocode({ lat, lng }) {
        fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}&accept-language=id`)
            .then(r => r.json())
            .then(d => { if (d.display_name) $('delivery_address').value = d.display_name; })
            .catch(() => {});
    }

    function initMap() {
        // Leaflet dimuat dari file lokal; jika tetap gagal → pakai alamat teks saja
        if (typeof L === 'undefined') { showOffline(); return; }

        const start = $('delivery_lat').value
            ? { lat: +$('delivery_lat').value, lng: +$('delivery_lng').value }
            : store;

        map = L.map('map').setView(start, 15);
        const tiles = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19, attribution: '&copy; OpenStreetMap'
        }).addTo(map);
        tiles.on('tileerror', showOffline);

        L.circleMarker(store, { radius: 7, color: '#ff9f43', fillOpacity: 1 }).addTo(map).bindTooltip('Toko');
        marker = L.marker(start, { draggable: true }).addTo(map);
        marker.on('dragend', () => setPoint(marker.getLatLng()));
        map.on('click', e => setPoint(e.latlng));
        if ($('delivery_lat').value) refresh();
    }

    let offlineShown = false;
    function showOffline() {
        if (offlineShown) return;
        offlineShown = true;
        $('offlineInfo').classList.remove('d-none');
        $('addressHint').textContent = '(isi lengkap karena peta tidak muncul)';
    }

    $('myLocationBtn').addEventListener('click', () => {
        if (!navigator.geolocation || !map) return;
        navigator.geolocation.getCurrentPosition(
            pos => { const p = { lat: pos.coords.latitude, lng: pos.coords.longitude }; map.setView(p, 17); setPoint(p); },
            () => alert('Lokasi tidak bisa dibaca. Izinkan akses lokasi atau geser pin secara manual.')
        );
    });

    document.querySelectorAll('input[name=delivery_method]').forEach(el => el.addEventListener('change', refresh));
    refresh();
</script>
@endpush
