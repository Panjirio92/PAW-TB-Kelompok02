@extends('layouts.admin')
@section('title', 'Pesanan Masuk')

@section('content')
<form method="GET" class="card card-body mb-3">
    <div class="row g-2">
        <div class="col-md-3"><input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Invoice, nama, atau no. referensi" aria-label="Cari pesanan"></div>
        <div class="col-6 col-md-2">
            <select name="status" class="form-select" onchange="this.form.submit()">
                <option value="">Semua status</option>
                @foreach (\App\Models\Order::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">
            <select name="method" class="form-select" onchange="this.form.submit()">
                <option value="">Semua metode</option>
                <option value="pickup" @selected(request('method') === 'pickup')>Ambil di Toko</option>
                <option value="delivery" @selected(request('method') === 'delivery')>Antar Kurir</option>
            </select>
        </div>
        <div class="col-12 col-md-2">
            <select name="payment" class="form-select" onchange="this.form.submit()" aria-label="Status pembayaran">
                <option value="">Semua pembayaran</option>
                @foreach (\App\Models\Order::PAYMENT_STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected(request('payment') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2"><input type="date" name="date" value="{{ request('date') }}" class="form-control" onchange="this.form.submit()"></div>
        <div class="col-6 col-md-2">@include('partials.sort-select', ['options' => ['' => 'Terbaru', 'oldest' => 'Terlama', 'total_desc' => 'Total terbesar', 'total_asc' => 'Total terkecil']])</div>
        <div class="col-12 col-md-1 d-grid"><button class="btn btn-primary">Cari</button></div>
    </div>
    @if (request()->hasAny(['search', 'status', 'method', 'payment', 'date', 'sort']))
        <a href="{{ route('admin.orders.index') }}" class="small mt-2">Reset filter</a>
    @endif
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Invoice</th><th>Masuk</th><th>Pemesan</th><th>Ambil</th><th>Bayar</th><th class="text-center">Item</th><th>Status</th><th class="text-end">Total</th><th></th></tr></thead>
            <tbody>
            @forelse ($orders as $order)
                <tr>
                    <td class="text-nowrap"><a href="{{ route('admin.orders.show', $order) }}" class="font-monospace fw-semibold">{{ $order->invoice_number }}</a></td>
                    <td class="text-nowrap small">{{ $order->created_at->format('d/m/Y H:i') }}</td>
                    <td>{{ $order->contact_name }}@if($order->isGuest()) <span class="chip">tamu</span>@endif</td>
                    <td class="text-nowrap">{{ $order->delivery_method === 'delivery' ? 'Antar' : 'Di toko' }}</td>
                    <td>@if($order->status !== 'dibatalkan')<span class="badge-status pay-{{ $order->payment_status }}">{{ $order->payment_label }}</span>@endif</td>
                    <td class="text-center">{{ $order->items_count }}</td>
                    <td>@include('partials.status-badge', ['status' => $order->status])</td>
                    <td class="text-end text-nowrap">{{ rupiah($order->total_amount) }}</td>
                    <td class="text-end"><a href="{{ route('admin.orders.show', $order) }}" class="btn btn-sm btn-light">Buka</a></td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-center text-muted py-4">Tidak ada pesanan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $orders->links('pagination::bootstrap-5') }}</div>
@endsection
