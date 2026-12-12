@extends('layouts.admin')
@section('title', 'Edit Pengguna')

@section('content')
<div class="card" style="max-width:760px">
    <div class="card-body">
        <form method="POST" action="{{ route('admin.users.update', $user) }}" novalidate>
            @csrf @method('PUT')
            @include('admin.users._form')
        </form>
    </div>
</div>
@endsection
