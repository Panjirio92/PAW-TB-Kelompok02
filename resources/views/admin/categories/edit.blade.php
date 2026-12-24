@extends('layouts.admin')
@section('title', 'Edit Kategori')

@section('content')
<div class="card" style="max-width:640px">
    <div class="card-body">
        <form method="POST" action="{{ route('admin.categories.update', $category) }}" novalidate>
            @csrf @method('PUT')
            @include('admin.categories._form')
        </form>
    </div>
</div>
@endsection
