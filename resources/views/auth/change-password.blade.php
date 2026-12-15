@extends('layout')
@section('title', 'Change password')
@section('content')
<div class="page-header">
  <h1>Change password</h1>
  <p class="subtitle">Signed in as {{ auth()->user()->email }}</p>
</div>
    <div class="card shadow-sm" style="max-width: 32rem;">
      <div class="card-body">
        @if (session('status'))
          <div class="alert alert-success">{{ session('status') }}</div>
        @endif
        @include('partials.errors')
        <form method="POST" action="{{ route('password.change.update') }}">
          @csrf
          <div class="mb-3">
            <label class="form-label" for="current_password">Current password</label>
            <input class="form-control" type="password" id="current_password" name="current_password" autocomplete="current-password" required>
          </div>
          <div class="mb-3">
            <label class="form-label" for="password">New password</label>
            <input class="form-control" type="password" id="password" name="password" autocomplete="new-password" required minlength="8">
            <div class="form-text">At least 8 characters.</div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="password_confirmation">Repeat new password</label>
            <input class="form-control" type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" required>
          </div>
          <button class="btn btn-primary" type="submit">Change password</button>
        </form>
      </div>
    </div>
@endsection
