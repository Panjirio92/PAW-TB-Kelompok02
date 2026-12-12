@extends(auth()->user()->role === 'pelanggan' ? 'layouts.app' : 'layouts.admin')
@section('title', 'Profil')

@section('content')
@if (auth()->user()->role === 'pelanggan')
    <h1 class="page-title">Profil</h1>
    <p class="page-lead">Nomor WhatsApp dipakai toko untuk mengabari pesanan Anda.</p>
@endif

<div class="row g-4" style="max-width: 980px">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Data diri</div>
            <div class="card-body">
                <form method="POST" action="{{ route('profile.update') }}" novalidate>
                    @csrf @method('PUT')
                    <div class="mb-3">
                        <label class="form-label" for="name">Nama</label>
                        <input type="text" id="name" name="name" value="{{ old('name', $user->name) }}" autocomplete="name" data-person-name class="form-control @error('name') is-invalid @enderror">
                        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="email">Email</label>
                        <input type="email" id="email" name="email" value="{{ old('email', $user->email) }}" autocomplete="email" class="form-control @error('email') is-invalid @enderror">
                        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="phone">Nomor WhatsApp</label>
                        <input type="tel" id="phone" name="phone" value="{{ old('phone', $user->phone) }}" autocomplete="tel" class="form-control @error('phone') is-invalid @enderror">
                        @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <button class="btn btn-primary">Simpan profil</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Ganti password</div>
            <div class="card-body">
                <form method="POST" action="{{ route('profile.password') }}" novalidate>
                    @csrf @method('PUT')
                    <div class="mb-3">
                        <label class="form-label" for="current_password">Password lama</label>
                        <input type="password" id="current_password" name="current_password" autocomplete="current-password" class="form-control @error('current_password') is-invalid @enderror">
                        @error('current_password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="password">Password baru</label>
                        <input type="password" id="password" name="password" autocomplete="new-password" class="form-control @error('password') is-invalid @enderror">
                        @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="password_confirmation">Ulangi password baru</label>
                        <input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" class="form-control">
                    </div>
                    <button class="btn btn-light">Ganti password</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
