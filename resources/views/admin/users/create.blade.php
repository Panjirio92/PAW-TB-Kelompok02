@extends('layouts.admin')
@section('title', 'Tambah Pengguna')

@section('content')
<div class="card" style="max-width:760px">
    <div class="card-body">
        <form method="POST" action="{{ route('admin.users.store') }}" novalidate>
            @csrf
            @include('admin.users._form')
        </form>
    </div>
</div>
@endsection
