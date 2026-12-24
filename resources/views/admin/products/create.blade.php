@extends('layouts.admin')
@section('title', 'Tambah Produk ATK')

@section('content')
<div class="card" style="max-width:760px">
    <div class="card-body">
        <form method="POST" action="{{ route('admin.products.store') }}" enctype="multipart/form-data" novalidate>
            @csrf
            @include('admin.products._form')
        </form>
    </div>
</div>
@endsection
