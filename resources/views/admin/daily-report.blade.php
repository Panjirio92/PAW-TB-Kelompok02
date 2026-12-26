@extends('layouts.admin')
@section('title', 'Laporan harian')

@section('content')
<form method="GET" class="d-flex flex-wrap align-items-end gap-2 mb-3 no-print">
    <div class="flex-grow-1 flex-sm-grow-0">
        <label class="form-label" for="date">Tanggal</label>
        <input type="date" name="date" id="date" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}" class="form-control @error('date') is-invalid @enderror" onchange="this.form.submit()">
        @error('date') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <a href="{{ route('admin.daily-report', ['date' => $date->copy()->subDay()->toDateString()]) }}" class="btn btn-light flex-grow-1 flex-sm-grow-0">Hari sebelumnya</a>
    @unless ($date->isToday())
        <a href="{{ route('admin.daily-report') }}" class="btn btn-light flex-grow-1 flex-sm-grow-0">Hari ini</a>
    @endunless
    <button type="button" class="btn btn-primary ms-sm-auto flex-grow-1 flex-sm-grow-0" onclick="window.print()">Cetak laporan</button>
</form>

<p class="page-lead mb-3">
    {{ $date->translatedFormat('l, j F Y') }}. Dicetak oleh {{ auth()->user()->name }}.
    Uang dihitung dari pembayaran yang <strong>diterima</strong> pada tanggal ini (tunai, QRIS, transfer yang sudah diverifikasi), dikurangi pengembalian dana.
</p>

{{-- Uang yang diterima hari ini, per metode --}}
<div class="sheet stat-strip mb-3">
    <div>
        <div class="stat-value"><span class="stabilo">{{ rupiah($cash['total']) }}</span></div>
        <div class="stat-label">Total uang diterima ({{ $payments->count() }} transaksi)</div>
    </div>
    <div>
        <div class="stat-value">{{ rupiah($cash['tunai']) }}</div>
        <div class="stat-label">Tunai, disetor ke kas</div>
    </div>
    <div>
        <div class="stat-value">{{ rupiah($cash['qris']) }}</div>
        <div class="stat-label">QRIS</div>
    </div>
    <div>
        <div class="stat-value">{{ rupiah($cash['transfer']) }}</div>
        <div class="stat-label">Transfer bank</div>
    </div>
</div>
<p class="small mb-4">
    {{ $completed->count() }} pesanan selesai, {{ $incomingCount }} pesanan masuk, <span class="{{ $cancelled->count() ? 'text-danger fw-semibold' : '' }}">{{ $cancelled->count() }} dibatalkan</span> pada tanggal ini.
    @if ($pendingProofs)
        <a href="{{ route('admin.orders.index', ['payment' => 'menunggu_verifikasi']) }}" class="text-danger fw-semibold ms-1">{{ $pendingProofs }} bukti bayar menunggu dicek.</a>
    @endif
</p>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card mb-4">
            <div class="card-header">Uang masuk &amp; keluar</div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Jam</th><th>Invoice</th><th>Pemesan</th><th>Cara bayar</th><th>Dicatat oleh</th><th class="text-end">Jumlah</th></tr></thead>
                    <tbody>
                    @forelse ($payments as $payment)
                        <tr>
                            <td class="num">{{ $payment->verified_at->format('H.i') }}</td>
                            <td class="text-nowrap"><a href="{{ route('admin.orders.show', $payment->order) }}" class="font-monospace">{{ $payment->order->invoice_number }}</a></td>
                            <td>{{ $payment->order->contact_name }}</td>
                            <td>{{ $payment->method_label }}@if($payment->isRefund()) <span class="chip">pengembalian</span>@endif</td>
                            <td>{{ $payment->verifier->name ?? '–' }}</td>
                            <td class="text-end text-nowrap {{ $payment->isRefund() ? 'text-danger' : '' }}">{{ rupiah($payment->amount) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada uang yang diterima pada tanggal ini.</td></tr>
                    @endforelse
                    </tbody>
                    @if ($payments->isNotEmpty())
                        <tfoot><tr><td colspan="5">Total</td><td class="text-end text-nowrap">{{ rupiah($cash['total']) }}</td></tr></tfoot>
                    @endif
                </table>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">Dibatalkan</div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Jam</th><th>Invoice</th><th>Pemesan</th><th>Alasan</th><th>Oleh</th></tr></thead>
                    <tbody>
                    @forelse ($cancelled as $order)
                        <tr>
                            <td class="num">{{ $order->cancelled_at->format('H.i') }}</td>
                            <td class="text-nowrap"><a href="{{ route('admin.orders.show', $order) }}" class="font-monospace">{{ $order->invoice_number }}</a></td>
                            <td>{{ $order->contact_name }}</td>
                            <td>{{ $order->cancel_reason }}</td>
                            <td>{{ $order->staff->name ?? '–' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Tidak ada pesanan yang dibatalkan.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($voided->isNotEmpty())
            <div class="card mb-4">
                <div class="card-header">Pembayaran dibatalkan</div>
                <div class="table-responsive">
                    <table class="table">
                        <thead><tr><th>Jam</th><th>Invoice</th><th>Cara bayar</th><th class="text-end">Jumlah</th><th>Alasan</th><th>Diterima oleh</th><th>Dibatalkan oleh</th></tr></thead>
                        <tbody>
                        @foreach ($voided as $payment)
                            <tr>
                                <td class="num">{{ $payment->voided_at->format('H.i') }}</td>
                                <td class="text-nowrap"><a href="{{ route('admin.orders.show', $payment->order) }}" class="font-monospace">{{ $payment->order->invoice_number }}</a></td>
                                <td>{{ $payment->method_label }}</td>
                                <td class="num text-end text-nowrap text-decoration-line-through">{{ rupiah($payment->amount) }}</td>
                                <td>{{ $payment->void_reason }}</td>
                                <td>{{ $payment->verifier->name ?? '–' }}</td>
                                <td>{{ $payment->voider->name ?? '–' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-body small text-muted pt-0">Tidak dihitung di uang masuk maupun setoran.</div>
            </div>
        @endif
    </div>

    <div class="col-xl-4">
        <div class="card mb-4">
            <div class="card-header">Uang diterima per staf</div>
            <div class="card-body pt-2">
                @forelse ($perStaff as $name => $row)
                    <div class="bar-row">
                        <span>{{ $name }} <small class="text-muted">{{ $row['count'] }} transaksi</small></span>
                        <span class="num fw-semibold">{{ rupiah($row['total']) }}</span>
                    </div>
                @empty
                    <p class="text-muted text-center py-3 mb-0">Belum ada uang yang diterima staf pada tanggal ini.</p>
                @endforelse
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between">
                <span>Belum selesai</span>
                <span class="fw-normal text-muted small">dibawa ke shift berikutnya</span>
            </div>
            <ul class="list-unstyled mb-0 small log-list">
                @forelse ($open as $order)
                    <li class="d-flex justify-content-between gap-2">
                        <a href="{{ route('admin.orders.show', $order) }}" class="font-monospace">{{ $order->invoice_number }}</a>
                        @include('partials.status-badge', ['status' => $order->status])
                    </li>
                @empty
                    <li class="text-muted">Semua pesanan sudah selesai.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
