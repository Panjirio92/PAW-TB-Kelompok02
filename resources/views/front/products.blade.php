@extends('layouts.app')
@section('title', 'Alat tulis')

@section('content')
<h1 class="page-title">Alat tulis kantor</h1>
<p class="page-lead">Barang yang ada di rak toko. Stok berkurang otomatis setiap ada pesanan.</p>

{{-- Filter menempel pada hasilnya (Gestalt: proximity) --}}
<form method="GET" class="sheet p-3 mb-3" role="search">
    <div class="row g-2 align-items-end">
        <div class="col-md-5">
            <label class="form-label" for="search">Cari</label>
            <input type="search" id="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Nama atau kode, mis. pulpen">
        </div>
        <div class="col-12 col-md-3">
            <label class="form-label" for="category">Kategori</label>
            <select name="category" id="category" class="form-select" onchange="this.form.submit()">
                <option value="">Semua kategori</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected(request('category') == $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label" for="sort">Urutkan</label>
            @include('partials.sort-select', ['options' => ['' => 'Terbaru', 'price_asc' => 'Termurah', 'price_desc' => 'Termahal', 'name_asc' => 'Nama A–Z']])
        </div>
        <div class="col-6 col-md-2 d-grid">
            <button class="btn btn-primary">Cari</button>
        </div>
    </div>
</form>
<p class="small text-muted mb-3">{{ $products->total() }} barang
    @if (request()->hasAny(['search', 'category', 'sort'])) <a href="{{ route('products') }}" class="ms-2">Hapus filter</a> @endif
</p>

<div class="row g-3">
    @forelse ($products as $product)
        <div class="col-6 col-md-4 col-lg-3">
            @include('front.partials.product-card', ['product' => $product])
        </div>
    @empty
        <div class="col-12">
            <div class="sheet p-5 text-center">
                <p class="mb-2">Tidak ada barang yang cocok dengan "{{ request('search') }}".</p>
                <a href="{{ route('products') }}">Tampilkan semua barang</a>
            </div>
        </div>
    @endforelse
</div>

<div class="mt-4">{{ $products->links('pagination::bootstrap-5') }}</div>
@endsection
