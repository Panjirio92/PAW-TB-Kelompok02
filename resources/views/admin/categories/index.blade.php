@extends('layouts.admin')
@section('title', 'Kategori ATK')

@section('content')
<form method="GET" class="card card-body mb-3">
    <div class="row g-2 align-items-center">
        <div class="col-md-5"><input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Cari nama kategori..."></div>
        <div class="col-6 col-md-3">@include('partials.sort-select', ['options' => ['' => 'Terbaru', 'name_asc' => 'Nama A–Z', 'products_desc' => 'Produk terbanyak']])</div>
        <div class="col-6 col-md-2 d-grid"><button class="btn btn-primary">Cari</button></div>
        <div class="col-md-2 d-grid"><a href="{{ route('admin.categories.create') }}" class="btn btn-primary">Tambah</a></div>
    </div>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>#</th><th>Nama</th><th>Deskripsi</th><th class="text-center">Jumlah Produk</th><th class="text-end">Aksi</th></tr></thead>
            <tbody>
            @forelse ($categories as $category)
                <tr>
                    <td>{{ $categories->firstItem() + $loop->index }}</td>
                    <td class="fw-semibold">{{ $category->name }}</td>
                    <td class="text-muted small">{{ $category->description ?: '-' }}</td>
                    <td class="text-center">{{ $category->products_count }}</td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('admin.categories.edit', $category) }}" class="btn btn-sm btn-light">Ubah</a>
                        <form method="POST" action="{{ route('admin.categories.destroy', $category) }}" class="d-inline" onsubmit="return confirm('Yakin hapus kategori ini?')">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-light text-danger">Hapus</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada kategori.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $categories->links('pagination::bootstrap-5') }}</div>
@endsection
