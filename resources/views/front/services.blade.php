@extends('layouts.app')
@section('title', 'Cetak & fotokopi')

@section('content')
<h1 class="page-title">Cetak, fotokopi &amp; scan</h1>
<p class="page-lead">Harga dihitung per lembar kertas. Makin banyak lembar, harga per lembarnya turun sendiri.</p>

<form method="GET" class="d-flex flex-wrap gap-2 mb-4 filter-pair" role="search">
    <label class="visually-hidden" for="type">Jenis layanan</label>
    <select name="type" id="type" class="form-select w-auto" onchange="this.form.submit()">
        <option value="">Semua jenis</option>
        @foreach (\App\Models\PrintService::TYPES as $value => $label)
            <option value="{{ $value }}" @selected(request('type') === $value)>{{ \Illuminate\Support\Str::before($label, ' (') }}</option>
        @endforeach
    </select>
    <label class="visually-hidden" for="sort">Urutkan</label>
    <div class="w-auto">@include('partials.sort-select', ['options' => ['' => 'Termurah dulu', 'price_desc' => 'Termahal dulu', 'name_asc' => 'Nama A–Z']])</div>
</form>

@php($actions = ['print' => 'Unggah file & hitung harga', 'fotokopi' => 'Hitung harga fotokopi', 'scan' => 'Pesan scan', 'finishing' => 'Pesan'])

<div class="row g-3">
    @forelse ($services as $service)
        <div class="col-md-6 col-lg-4">
            <article class="card service-card">
                <div class="card-body">
                    <div class="d-flex gap-2"><span class="chip">{{ ucfirst($service->service_type) }}</span><span class="chip">{{ $service->paper_size }}</span></div>
                    <h2>{{ $service->service_name }}</h2>
                    <div class="price fs-5">{{ rupiah($service->price_per_unit) }} <span class="price-unit">/{{ $service->unit_label }}</span></div>
                    @if ($service->supportsDuplex())
                        <div class="small text-muted">Bolak-balik {{ rupiah($service->duplex_price_per_unit) }} per lembar</div>
                    @endif

                    @if ($service->priceTiers->isNotEmpty())
                        <ul class="tier-list">
                            @foreach ($service->priceTiers as $tier)
                                <li>Mulai {{ $tier->min_qty }} {{ $service->unit_label }}: <strong>{{ rupiah($tier->price_per_unit) }}</strong>@if($tier->duplex_price_per_unit), bolak-balik {{ rupiah($tier->duplex_price_per_unit) }}@endif</li>
                            @endforeach
                        </ul>
                    @endif

                    <div class="mt-auto pt-3">
                        <a href="{{ route('services.order', $service) }}" class="btn {{ $service->service_type === 'print' ? 'btn-primary' : 'btn-outline-primary' }} w-100">{{ $actions[$service->service_type] }}</a>
                    </div>
                </div>
            </article>
        </div>
    @empty
        <div class="col-12"><div class="sheet p-5 text-center">Belum ada layanan untuk jenis ini.</div></div>
    @endforelse
</div>
@endsection
