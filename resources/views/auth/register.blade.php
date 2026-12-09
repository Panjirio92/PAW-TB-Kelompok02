@extends('layouts.app')
@section('title', 'Daftar')

@section('content')
<div class="card auth-card">
    <div class="card-body p-4">
        <h1 class="page-title">Buat akun pelanggan</h1>
        <p class="text-muted mb-4">Dengan akun, semua pesanan tersimpan di riwayat dan tidak perlu mengisi nomor WhatsApp setiap kali.</p>

        <form method="POST" action="{{ route('register') }}" novalidate>
            @csrf
            <div class="mb-3">
                <label class="form-label" for="name">Nama lengkap</label>
                <input type="text" id="name" name="name" value="{{ old('name') }}" autocomplete="name" data-person-name class="form-control @error('name') is-invalid @enderror">
                @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input type="email" id="email" name="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror">
                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="mb-3">
                <label class="form-label" for="phone">Nomor WhatsApp</label>
                <input type="text" id="phone" name="phone" value="{{ old('phone') }}" class="form-control @error('phone') is-invalid @enderror" placeholder="08xxxxxxxxxx">
                @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="row g-3 mb-3">
                <div class="col-sm-6">
                    <label class="form-label" for="password">Password</label>
                    <input type="password" id="password" name="password" class="form-control @error('password') is-invalid @enderror">
                    @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="password_confirmation">Ulangi password</label>
                    <input type="password" id="password_confirmation" name="password_confirmation" class="form-control">
                </div>
            </div>
            <button class="btn btn-primary w-100">Buat akun</button>
        </form>

        <p class="text-center small mt-3 mb-0">Sudah punya akun? <a href="{{ route('login') }}">Masuk</a></p>
    </div>
</div>
@endsection
