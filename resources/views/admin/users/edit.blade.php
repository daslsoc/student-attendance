@extends('layouts.app')

@section('content')
<h1 class="h3 mb-1">Edit teacher</h1>

<form method="POST" action="{{ route('admin.users.update', $user) }}" class="row g-3" style="max-width: 40rem;">
    @csrf
    @method('PUT')

    <div class="col-12">
        <label for="name" class="form-label">Name</label>
        <input type="text" name="name" id="name" class="form-control @error('name') is-invalid @enderror"
               value="{{ old('name', $user->name) }}" required autofocus>
    </div>

    <div class="col-12">
        <label for="email" class="form-label">Email</label>
        <input type="email" name="email" id="email" class="form-control @error('email') is-invalid @enderror"
               value="{{ old('email', $user->email) }}" required>
        <div class="form-text">Changing this changes where their login links are sent.</div>
    </div>

    <div class="col-12">
        <label for="role_id" class="form-label">Role</label>
        <select name="role_id" id="role_id" class="form-select @error('role_id') is-invalid @enderror" required>
            @foreach($roles as $role)
                <option value="{{ $role->id }}" @selected(old('role_id', $user->role_id) == $role->id)>
                    {{ $role->name }}@if($role->description) — {{ $role->description }}@endif
                </option>
            @endforeach
        </select>
        @if($user->id === $currentTeacherId)
            <div class="form-text">This is your own account — moving yourself to a role without teacher management would lock you out of these screens.</div>
        @endif
    </div>

    <div class="col-12">
        <button type="submit" class="btn btn-primary">Save changes</button>
        <a href="{{ route('admin.users.index') }}" class="btn btn-link">Cancel</a>
    </div>
</form>

{{-- Two-factor sign-in (OPS-11) --}}
<div class="card mt-4" style="max-width: 40rem;">
    <div class="card-body">
        <h2 class="h5">Two-factor sign-in</h2>
        @if($user->two_factor_confirmed_at)
            <p class="mb-2">On since {{ $user->two_factor_confirmed_at->format('j M Y') }}.</p>
            @if($user->id !== $currentTeacherId)
                <p class="text-muted small">Lost their phone and their recovery codes? Reset it, then they set it up again at their next sign-in.</p>
                <form method="POST" action="{{ route('admin.users.two-factor.reset', $user) }}">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger btn-sm">Reset two-factor sign-in</button>
                </form>
            @endif
        @else
            <p class="mb-0">Off.</p>
        @endif
    </div>
</div>
@endsection
