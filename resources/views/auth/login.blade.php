@extends('layouts.app')
@section('title', 'Masuk')

@section('content')
<div class="card auth-card">
    <div class="card-body p-4">
        <h1 class="page-title">Masuk</h1>
        <p class="text-muted mb-4">Untuk pelanggan yang punya akun, staf, dan pemilik toko. Belanja tanpa akun juga bisa.</p>

        <form method="POST" action="{{ route('login') }}" novalidate>
            @csrf
            <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input type="email" id="email" name="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" autofocus>
                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="mb-3">
                <label class="form-label" for="password">Password</label>
                <input type="password" id="password" name="password" class="form-control @error('password') is-invalid @enderror">
                @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <p class="small text-end mt-n2 mb-2"><a href="{{ route('password.request') }}">Lupa password?</a></p>
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" name="remember" id="remember">
                <label class="form-check-label" for="remember">Ingat saya</label>
            </div>
            <button class="btn btn-primary w-100">Masuk</button>
        </form>

        <p class="text-center small mt-3 mb-0">Belum punya akun? <a href="{{ route('register') }}">Daftar sebagai pelanggan</a></p>

        <div class="alert alert-light border small mt-4 mb-0">
            <strong>Akun demo</strong>, password <code>password</code><br>
            pemilik@yunusfotokopi.test<br>staf@yunusfotokopi.test<br>pelanggan@yunusfotokopi.test
        </div>
    </div>
</div>
@endsection
