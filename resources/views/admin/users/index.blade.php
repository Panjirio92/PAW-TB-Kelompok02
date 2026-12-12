@extends('layouts.admin')
@section('title', 'Kelola Pengguna')

@section('content')
<form method="GET" class="card card-body mb-3">
    <div class="row g-2">
        <div class="col-md-4"><input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Cari nama, email, atau HP..."></div>
        <div class="col-6 col-md-2">
            <select name="role" class="form-select" onchange="this.form.submit()">
                <option value="">Semua role</option>
                @foreach (\App\Models\User::ROLES as $role)
                    <option value="{{ $role }}" @selected(request('role') === $role)>{{ ucfirst($role) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">@include('partials.sort-select', ['options' => ['' => 'Terbaru', 'oldest' => 'Terlama', 'name_asc' => 'Nama A–Z']])</div>
        <div class="col-6 col-md-2 d-grid"><button class="btn btn-primary">Cari</button></div>
        <div class="col-6 col-md-2 d-grid"><a href="{{ route('admin.users.create') }}" class="btn btn-primary">Tambah</a></div>
    </div>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Nama</th><th>Email</th><th>HP</th><th>Role</th><th class="text-center">Pesanan</th><th class="text-end">Aksi</th></tr></thead>
            <tbody>
            @forelse ($users as $user)
                <tr>
                    <td class="fw-semibold">{{ $user->name }} @if($user->id === auth()->id())<span class="badge bg-secondary">Anda</span>@endif</td>
                    <td>{{ $user->email }}</td>
                    <td>{{ $user->phone ?: '-' }}</td>
                    <td><span class="role-pill">{{ $user->role }}</span></td>
                    <td class="text-center">{{ $user->orders_count }}</td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('admin.users.edit', $user) }}" class="btn btn-sm btn-light">Ubah</a>
                        @if ($user->id !== auth()->id())
                            <form method="POST" action="{{ route('admin.users.destroy', $user) }}" class="d-inline" onsubmit="return confirm('Yakin hapus pengguna ini?')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-light text-danger">Hapus</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-4">Pengguna tidak ditemukan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $users->links('pagination::bootstrap-5') }}</div>
@endsection
