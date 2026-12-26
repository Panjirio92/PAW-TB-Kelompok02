@extends('layouts.admin')
@section('title', 'Ringkasan')

@section('content')
@php($pendingProofs = \App\Models\Payment::where('status', 'menunggu')->count())
@if ($pendingProofs)
    <div class="alert alert-warning d-flex flex-column flex-sm-row justify-content-between align-items-stretch align-items-sm-center gap-2">
        <span><strong>{{ $pendingProofs }} bukti bayar</strong> menunggu dicek. Pesanan wajib-bayar-dulu belum bisa diproses sebelum pembayarannya diterima.</span>
        <a href="{{ route('admin.orders.index', ['payment' => 'menunggu_verifikasi']) }}" class="btn btn-sm btn-light text-nowrap">Cek sekarang</a>
    </div>
@endif

{{-- Satu lembar, empat angka (Gestalt: common region), bukan empat kartu terpisah --}}
<div class="sheet stat-strip mb-4">
    @if ($isOwner)
        <a href="{{ route('admin.statistics') }}">
            <div class="stat-value">{{ rupiah($stats['total_revenue']) }}</div>
            <div class="stat-label">Total pendapatan</div>
        </a>
    @else
        <div>
            <div class="stat-value">{{ $stats['orders_today'] }}</div>
            <div class="stat-label">Pesanan hari ini</div>
        </div>
    @endif
    <a href="{{ route('admin.orders.index') }}">
        <div class="stat-value">{{ $stats['total_orders'] }}</div>
        <div class="stat-label">Total pesanan</div>
    </a>
    <a href="{{ route('admin.orders.index', ['status' => 'menunggu']) }}">
        <div class="stat-value {{ $stats['need_process'] > 0 ? 'attention' : '' }}">{{ $stats['need_process'] }}</div>
        <div class="stat-label">Perlu diproses</div>
    </a>
    <a href="{{ route('admin.orders.index', ['method' => 'delivery']) }}">
        <div class="stat-value">{{ $stats['active_delivery'] }}</div>
        <div class="stat-label">Antaran belum selesai</div>
    </a>
</div>

<div class="row g-4">
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Pesanan yang belum selesai</span>
                <a href="{{ route('admin.orders.index') }}" class="small fw-normal">Semua pesanan</a>
            </div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Invoice</th><th>Pemesan</th><th>Ambil</th><th>Status</th><th class="text-end">Total</th></tr></thead>
                    <tbody>
                    @forelse ($pendingOrders as $order)
                        <tr>
                            <td class="text-nowrap"><a href="{{ route('admin.orders.show', $order) }}" class="font-monospace">{{ $order->invoice_number }}</a></td>
                            <td>{{ $order->contact_name }}@if($order->isGuest()) <span class="chip">tamu</span>@endif</td>
                            <td>{{ $order->delivery_method === 'delivery' ? 'Antar' : 'Di toko' }}</td>
                            <td>@include('partials.status-badge', ['status' => $order->status])</td>
                            <td class="text-end text-nowrap">{{ rupiah($order->total_amount) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Semua pesanan sudah selesai.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Stok di bawah {{ \App\Models\Product::LOW_STOCK }}</span>
                <a href="{{ route('admin.products.index', ['stock' => 'low']) }}" class="small fw-normal">Tambah stok</a>
            </div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Produk</th><th class="text-end">Sisa</th></tr></thead>
                    <tbody>
                    @forelse ($lowStockProducts as $product)
                        <tr>
                            <td><div class="fw-semibold">{{ $product->name }}</div><small class="text-muted">{{ $product->code }}, {{ $product->category->name }}</small></td>
                            <td class="text-end text-nowrap stock-low">{{ $product->stock }} {{ $product->unit }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="text-center text-muted py-4">Semua stok masih aman.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
