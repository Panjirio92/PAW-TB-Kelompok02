@extends('layouts.admin')
@section('title', 'Produk ATK')

@section('content')
@php($isOwner = auth()->user()->role === 'pemilik')

<form method="GET" class="card card-body mb-3">
    <div class="row g-2">
        <div class="col-md-4"><input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Cari nama / kode..."></div>
        <div class="col-12 col-md-2">
            <select name="category" class="form-select" onchange="this.form.submit()">
                <option value="">Semua kategori</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected(request('category') == $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">
            <select name="stock" class="form-select" onchange="this.form.submit()">
                <option value="">Semua stok</option>
                <option value="low" @selected(request('stock') === 'low')>Menipis (&lt; 10)</option>
                <option value="empty" @selected(request('stock') === 'empty')>Habis</option>
            </select>
        </div>
        <div class="col-6 col-md-2">@include('partials.sort-select', ['options' => ['' => 'Terbaru', 'code_asc' => 'Kode', 'price_asc' => 'Harga ↑', 'price_desc' => 'Harga ↓', 'stock_asc' => 'Stok ↑', 'stock_desc' => 'Stok ↓']])</div>
        <div class="col-{{ $isOwner ? 6 : 12 }} col-md-1 d-grid"><button class="btn btn-primary">Cari</button></div>
        @if ($isOwner)
            <div class="col-6 col-md-1 d-grid"><a href="{{ route('admin.products.create') }}" class="btn btn-primary" >Tambah</a></div>
        @endif
    </div>
</form>

@error('added_stock') <div class="alert alert-danger">{{ $message }}</div> @enderror

<div class="card">
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Kode</th><th>Nama</th><th>Kategori</th><th class="text-end">Harga</th><th class="text-center">Stok</th><th style="width:170px">Stok masuk</th>@if($isOwner)<th class="text-end">Aksi</th>@endif</tr></thead>
            <tbody>
            @forelse ($products as $product)
                <tr>
                    <td class="text-muted">{{ $product->code }}</td>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            @if ($product->image_url)
                                <img src="{{ $product->image_url }}" alt="" class="admin-thumb">
                            @else
                                <span class="admin-thumb"><i class="bi bi-image"></i></span>
                            @endif
                            <span class="fw-semibold">{{ $product->name }}</span>
                        </div>
                    </td>
                    <td>{{ $product->category->name }}</td>
                    <td class="text-end text-nowrap">{{ rupiah($product->price) }}</td>
                    <td class="text-center text-nowrap {{ $product->stock < 10 ? 'stock-low' : '' }}">{{ $product->stock }} {{ $product->unit }}</td>
                    <td>
                        <form method="POST" action="{{ route('admin.products.stock', $product) }}" class="d-flex gap-1">
                            @csrf @method('PATCH')
                            <input type="number" name="added_stock" min="1" placeholder="Jumlah" class="form-control form-control-sm" aria-label="Tambah stok">
                            <button class="btn btn-sm btn-outline-primary" >Masuk</button>
                        </form>
                    </td>
                    @if ($isOwner)
                        <td class="text-end text-nowrap">
                            <a href="{{ route('admin.products.edit', $product) }}" class="btn btn-sm btn-light">Ubah</a>
                            <form method="POST" action="{{ route('admin.products.destroy', $product) }}" class="d-inline" onsubmit="return confirm('Yakin hapus produk ini?')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-light text-danger">Hapus</button>
                            </form>
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-4">Produk tidak ditemukan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $products->links('pagination::bootstrap-5') }}</div>
@endsection
