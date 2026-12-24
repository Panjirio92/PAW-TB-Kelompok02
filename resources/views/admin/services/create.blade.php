@extends('layouts.admin')
@section('title', 'Tambah Layanan Cetak')

@section('content')
<div class="card" style="max-width:640px">
    <div class="card-body">
        <form method="POST" action="{{ route('admin.services.store') }}" novalidate>
            @csrf
            @include('admin.services._form')
        </form>
    </div>
</div>
@endsection
