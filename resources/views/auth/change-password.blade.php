@extends('layout')
@section('content')
<div id="content">
  <div class="container-fluid">
    <h3 class="text-dark mb-4" style="margin-top: 20px;">Change password</h3>
    <div class="card shadow" style="max-width: 520px;">
      <div class="card-body">
        @if (session('status'))
          <div class="alert alert-success">{{ session('status') }}</div>
        @endif
        @include('partials.errors')
        <form method="POST" action="{{ route('password.change.update') }}">
          @csrf
          <div class="mb-3">
            <label class="form-label" for="current_password">Current password</label>
            <input class="form-control" type="password" id="current_password" name="current_password" required>
          </div>
          <div class="mb-3">
            <label class="form-label" for="password">New password</label>
            <input class="form-control" type="password" id="password" name="password" required minlength="8">
            <div class="form-text">At least 8 characters.</div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="password_confirmation">Repeat new password</label>
            <input class="form-control" type="password" id="password_confirmation" name="password_confirmation" required>
          </div>
          <button class="btn btn-primary" type="submit">Change password</button>
        </form>
      </div>
    </div>
  </div>
</div>
@endsection
