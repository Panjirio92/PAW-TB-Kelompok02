@extends('layouts.admin')
@section('title', 'Edit Produk ATK')

@section('content')
<div class="card" style="max-width:760px">
    <div class="card-body">
        <form method="POST" action="{{ route('admin.products.update', $product) }}" enctype="multipart/form-data" novalidate>
            @csrf @method('PUT')
            @include('admin.products._form')
        </form>
    </div>
</div>
@endsection
