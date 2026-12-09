@extends('layouts.app')
@section('title', 'Akses Ditolak')

@section('content')
<div class="text-center py-5">
    <div class="hero-title mx-auto" style="max-width:none">403</div>
    <h1 class="page-title">Halaman ini bukan untuk akun Anda</h1>
    <p class="text-muted">{{ $exception->getMessage() ?: 'Anda tidak memiliki hak akses ke halaman ini.' }}</p>
    @auth
        <p class="small text-muted">Login sebagai <strong>{{ auth()->user()->name }}</strong> ({{ auth()->user()->role }}).</p>
        <a href="{{ auth()->user()->role === 'pelanggan' ? route('home') : route('admin.dashboard') }}" class="btn btn-primary">Kembali</a>
    @else
        <a href="{{ route('login') }}" class="btn btn-primary">Masuk</a>
    @endauth
</div>
@endsection
