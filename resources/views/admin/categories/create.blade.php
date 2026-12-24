@extends('layouts.admin')
@section('title', 'Tambah Kategori')

@section('content')
<div class="card" style="max-width:640px">
    <div class="card-body">
        <form method="POST" action="{{ route('admin.categories.store') }}" novalidate>
            @csrf
            @include('admin.categories._form')
        </form>
    </div>
</div>
@endsection
