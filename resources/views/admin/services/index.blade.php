@extends('layouts.admin')
@section('title', 'Layanan Cetak')

@section('content')
@php($isOwner = auth()->user()->role === 'pemilik')

<form method="GET" class="card card-body mb-3">
    <div class="row g-2">
        <div class="col-md-3"><input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Cari nama layanan..."></div>
        <div class="col-6 col-md-2">
            <select name="type" class="form-select" onchange="this.form.submit()">
                <option value="">Semua jenis</option>
                @foreach (\App\Models\PrintService::TYPES as $value => $label)
                    <option value="{{ $value }}" @selected(request('type') === $value)>{{ ucfirst($value) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">
            <select name="paper_size" class="form-select" onchange="this.form.submit()">
                <option value="">Semua ukuran</option>
                @foreach ($paperSizes as $size)
                    <option value="{{ $size }}" @selected(request('paper_size') === $size)>{{ $size }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">@include('partials.sort-select', ['options' => ['' => 'Terbaru', 'price_asc' => 'Harga ↑', 'price_desc' => 'Harga ↓', 'popular' => 'Terlaris']])</div>
        <div class="col-6 col-md-{{ $isOwner ? 2 : 3 }} d-grid"><button class="btn btn-primary">Cari</button></div>
        @if ($isOwner)
            <div class="col-12 col-md-1 d-grid"><a href="{{ route('admin.services.create') }}" class="btn btn-primary" >Tambah</a></div>
        @endif
    </div>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Layanan</th><th>Jenis</th><th>Ukuran</th><th class="text-end">Harga</th><th>Grosir</th><th class="text-center">Dipesan</th>@if($isOwner)<th class="text-end">Aksi</th>@endif</tr></thead>
            <tbody>
            @forelse ($services as $service)
                <tr>
                    <td class="fw-semibold">{{ $service->service_name }}</td>
                    <td><span class="chip">{{ ucfirst($service->service_type) }}</span></td>
                    <td><span class="chip orange">{{ $service->paper_size }}</span></td>
                    <td class="text-end text-nowrap">
                        {{ rupiah($service->price_per_unit) }}<small class="text-muted">/{{ $service->unit_label }}</small>
                        @if ($service->supportsDuplex())<small class="text-muted d-block">BB {{ rupiah($service->duplex_price_per_unit) }}</small>@endif
                    </td>
                    <td class="small text-muted">
                        @forelse ($service->priceTiers as $tier)
                            <div class="text-nowrap">≥{{ $tier->min_qty }}: {{ rupiah($tier->price_per_unit) }}@if($tier->duplex_price_per_unit) / BB {{ rupiah($tier->duplex_price_per_unit) }}@endif</div>
                        @empty - @endforelse
                    </td>
                    <td class="text-center">{{ $service->order_items_count }}×</td>
                    @if ($isOwner)
                        <td class="text-end text-nowrap">
                            <a href="{{ route('admin.services.edit', $service) }}" class="btn btn-sm btn-light">Ubah</a>
                            <form method="POST" action="{{ route('admin.services.destroy', $service) }}" class="d-inline" onsubmit="return confirm('Yakin hapus layanan ini?')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-light text-danger">Hapus</button>
                            </form>
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-4">Layanan tidak ditemukan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $services->links('pagination::bootstrap-5') }}</div>
@endsection
