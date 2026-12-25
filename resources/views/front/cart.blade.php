@extends('layouts.app')
@section('title', 'Keranjang')

@section('content')
<h1 class="page-title">Keranjang</h1>

@if ($items->isEmpty())
    <div class="sheet p-5 text-center mt-3">
        <p class="mb-3">Keranjang masih kosong. Mulai dari dokumen yang mau dicetak, atau pilih alat tulis.</p>
        <div class="d-flex justify-content-center flex-wrap gap-2">
            <a href="{{ route('services') }}" class="btn btn-primary">Cetak dokumen</a>
            <a href="{{ route('products') }}" class="btn btn-light">Beli alat tulis</a>
        </div>
    </div>
@else
    <p class="page-lead">Ubah rangkap atau jumlah di sini. Harga grosir langsung menyesuaikan.</p>
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card">
                <div class="table-responsive">
                    <table class="table cart-table">
                        <thead><tr><th>Pesanan</th><th class="text-end">Harga</th><th style="width:150px">Jumlah</th><th class="text-end">Subtotal</th><th><span class="visually-hidden">Hapus</span></th></tr></thead>
                        <tbody>
                        @foreach ($items as $item)
                            <tr>
                                <td class="c-name">
                                    <div class="fw-semibold">{{ $item->name }}</div>
                                    @if ($item->detail)<small class="text-muted d-block">{{ $item->detail }}</small>@endif
                                    @if ($item->file_name)<small class="text-muted d-block">File: {{ $item->file_name }}</small>@endif
                                </td>
                                <td class="c-price text-end text-nowrap">{{ rupiah($item->price) }}<small class="text-muted d-block">× {{ $item->billed }}</small></td>
                                <td class="c-qty">
                                    @if ($item->editable)
                                        <form method="POST" action="{{ route('cart.update', $item->key) }}">
                                            @csrf @method('PATCH')
                                            <label class="small text-muted" for="q-{{ $item->key }}">{{ $item->qtyLabel }}</label>
                                            <div class="d-flex gap-1">
                                                <input type="number" id="q-{{ $item->key }}" name="quantity" value="{{ $item->qty }}" min="1" class="form-control form-control-sm">
                                                <button class="btn btn-light btn-sm">Ubah</button>
                                            </div>
                                        </form>
                                    @else
                                        <span class="cell-empty">–</span>
                                    @endif
                                </td>
                                <td class="c-sub text-end fw-semibold text-nowrap">{{ rupiah($item->subtotal) }}</td>
                                <td class="c-del text-end">
                                    <form method="POST" action="{{ route('cart.remove', $item->key) }}">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-link text-danger btn-sm p-0" aria-label="Hapus {{ $item->name }}">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="mt-3 d-flex gap-3"><a href="{{ route('services') }}">Cetak dokumen lain</a><a href="{{ route('products') }}">Tambah alat tulis</a></div>
        </div>
        <div class="col-lg-4">
            <div class="nota">
                <div class="nota-head"><span class="shop">Ringkasan</span><small>{{ $items->count() }} item di keranjang</small></div>
                <div class="nota-line"><span class="desc">Subtotal</span><span class="amt">{{ rupiah($itemsTotal) }}</span></div>
                <div class="nota-line"><span class="desc">Ongkir<small>dihitung di langkah berikut</small></span><span class="amt">–</span></div>
                <hr class="nota-rule">
                <div class="nota-total"><span>Sementara</span><span class="amt">{{ rupiah($itemsTotal) }}</span></div>
                <a href="{{ route('checkout') }}" class="btn btn-primary w-100 mt-3">Lanjut ke pengambilan</a>
            </div>
        </div>
    </div>
@endif
@endsection
