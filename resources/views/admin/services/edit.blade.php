@extends('layouts.admin')
@section('title', 'Edit Layanan Cetak')

@section('content')
<div class="card" style="max-width:640px">
    <div class="card-body">
        <form method="POST" action="{{ route('admin.services.update', $service) }}" novalidate>
            @csrf @method('PUT')
            @include('admin.services._form')
        </form>
    </div>
</div>
@endsection
