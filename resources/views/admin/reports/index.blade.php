@extends('layouts.admin')
@section('title', 'Laporan transaksi')

@section('content')
@php($money = fn ($v) => (float) $v > 0 ? rupiah($v) : '–')

<form method="GET" class="sheet p-3 mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-6 col-md-2">
            <label class="form-label" for="start_date">Dari tanggal</label>
            <input type="date" name="start_date" id="start_date" value="{{ $filters['start_date'] }}" class="form-control @error('start_date') is-invalid @enderror">
            @error('start_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label" for="end_date">Sampai tanggal</label>
            <input type="date" name="end_date" id="end_date" value="{{ $filters['end_date'] }}" class="form-control @error('end_date') is-invalid @enderror">
            @error('end_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="col-md-2">
            <label class="form-label" for="status">Status</label>
            <select name="status" id="status" class="form-select">
                <option value="">Semua status</option>
                @foreach (\App\Models\Order::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2 d-grid"><button class="btn btn-primary">Tampilkan</button></div>
        <div class="col-md-4 d-flex gap-2 justify-content-md-end">
            <a href="{{ route('admin.reports.csv', request()->query()) }}" class="btn btn-light text-nowrap flex-fill flex-md-grow-0">Unduh CSV</a>
            <a href="{{ route('admin.reports.pdf', request()->query()) }}" class="btn btn-light text-nowrap flex-fill flex-md-grow-0">Unduh PDF</a>
        </div>
    </div>
</form>

{{-- Ringkasan cukup satu baris; rincian ada di tabel --}}
<div class="sheet stat-strip mb-3">
    <div><div class="stat-value">{{ $summary['count'] }}</div><div class="stat-label">Transaksi</div></div>
    <div><div class="stat-value">{{ rupiah($summary['services']) }}</div><div class="stat-label">Jasa cetak, fotokopi, scan</div></div>
    <div><div class="stat-value">{{ rupiah($summary['products']) }}</div><div class="stat-label">Alat tulis</div></div>
    <div><div class="stat-value"><span class="stabilo">{{ rupiah($summary['total']) }}</span></div><div class="stat-label">Total, termasuk ongkir {{ rupiah($summary['shipping']) }}</div></div>
</div>

<div class="card">
    <div class="card-header">
        {{ \Illuminate\Support\Carbon::parse($filters['start_date'])->translatedFormat('j F Y') }}
        sampai {{ \Illuminate\Support\Carbon::parse($filters['end_date'])->translatedFormat('j F Y') }}
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr><th>Invoice</th><th>Jam</th><th>Pemesan</th><th>Ambil</th><th>Status</th><th class="text-end">Jasa</th><th class="text-end">Alat tulis</th><th class="text-end">Ongkir</th><th class="text-end">Total</th></tr>
            </thead>
            @forelse ($orders->groupBy(fn ($o) => $o->created_at->toDateString()) as $date => $dayOrders)
                <tbody>
                    {{-- Kelompok per tanggal dengan subtotal harian --}}
                    <tr class="table-group">
                        <th colspan="8">{{ \Illuminate\Support\Carbon::parse($date)->translatedFormat('l, j F Y') }} <span class="fw-normal text-muted">({{ $dayOrders->count() }} transaksi)</span></th>
                        <th class="text-end num">{{ rupiah($dayOrders->sum('total_amount')) }}</th>
                    </tr>
                    @foreach ($dayOrders as $order)
                        <tr>
                            <td class="text-nowrap"><a href="{{ route('admin.orders.show', $order) }}" class="font-monospace">{{ $order->invoice_number }}</a></td>
                            <td class="num">{{ $order->created_at->format('H.i') }}</td>
                            <td>{{ $order->contact_name }}@if($order->isGuest()) <span class="chip">tamu</span>@endif</td>
                            <td>{{ $order->delivery_method === 'delivery' ? 'Antar' : 'Di toko' }}</td>
                            <td>@include('partials.status-badge', ['status' => $order->status])</td>
                            <td class="text-end text-nowrap">{{ $money($order->service_total) }}</td>
                            <td class="text-end text-nowrap">{{ $money($order->product_total) }}</td>
                            <td class="text-end text-nowrap">{{ $money($order->shipping_cost) }}</td>
                            <td class="text-end text-nowrap fw-semibold">{{ rupiah($order->total_amount) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            @empty
                <tbody><tr><td colspan="9" class="text-center text-muted py-5">Tidak ada transaksi pada tanggal ini. Coba perlebar rentang tanggal.</td></tr></tbody>
            @endforelse
            @if ($orders->isNotEmpty())
                <tfoot>
                    <tr>
                        <td colspan="5">Total {{ $summary['count'] }} transaksi</td>
                        <td class="text-end text-nowrap">{{ rupiah($summary['services']) }}</td>
                        <td class="text-end text-nowrap">{{ rupiah($summary['products']) }}</td>
                        <td class="text-end text-nowrap">{{ rupiah($summary['shipping']) }}</td>
                        <td class="text-end text-nowrap">{{ rupiah($summary['total']) }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>
@endsection
