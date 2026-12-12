@extends('layouts.app')
@section('title', 'Lupa password')

@section('content')
<div class="card auth-card">
    <div class="card-body p-4">
        <h1 class="page-title">Lupa password</h1>
        <p class="text-muted mb-4">Masukkan email akun Anda. Kami kirim link untuk membuat password baru.</p>

        @if (session('demo_reset_link'))
            <div class="alert alert-warning small">
                <strong>Mode demo:</strong> email tidak benar-benar dikirim (MAIL_MAILER=log), isinya tersimpan di <code>storage/logs/laravel.log</code>.
                <a href="{{ session('demo_reset_link') }}">Buka link reset password</a>
            </div>
        @endif

        <form method="POST" action="{{ route('password.email') }}" novalidate>
            @csrf
            <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input type="email" id="email" name="email" value="{{ old('email') }}" autocomplete="email" class="form-control @error('email') is-invalid @enderror" autofocus>
                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <button class="btn btn-primary w-100">Kirim link</button>
        </form>
        <p class="text-center small mt-3 mb-0"><a href="{{ route('login') }}">Kembali ke halaman masuk</a></p>
    </div>
</div>
@endsection
