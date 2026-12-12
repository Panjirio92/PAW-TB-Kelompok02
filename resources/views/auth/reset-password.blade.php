@extends('layouts.app')
@section('title', 'Buat password baru')

@section('content')
<div class="card auth-card">
    <div class="card-body p-4">
        <h1 class="page-title">Buat password baru</h1>
        <p class="text-muted mb-4">Minimal 8 karakter. Setelah disimpan, masuk dengan password baru.</p>

        <form method="POST" action="{{ route('password.update') }}" novalidate>
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input type="email" id="email" name="email" value="{{ old('email', $email) }}" autocomplete="email" class="form-control @error('email') is-invalid @enderror">
                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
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
            <button class="btn btn-primary w-100">Simpan password baru</button>
        </form>
    </div>
</div>
@endsection
