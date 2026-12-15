@extends('auth.card')
@section('heading', 'Choose a new password')
@section('form')
  <form class="user" method="POST" action="{{ route('password.update') }}">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <div class="mb-3">
      <label class="visually-hidden" for="email">Email address</label>
      <input class="form-control form-control-user" type="email" id="email" name="email" value="{{ old('email', $email) }}" placeholder="Email Address" required>
    </div>
    <div class="mb-3">
      <label class="visually-hidden" for="password">New password</label>
      <input class="form-control form-control-user" type="password" id="password" name="password" placeholder="New password (8+ characters)" required minlength="8" autofocus>
    </div>
    <div class="mb-3">
      <label class="visually-hidden" for="password_confirmation">Repeat new password</label>
      <input class="form-control form-control-user" type="password" id="password_confirmation" name="password_confirmation" placeholder="Repeat new password" required>
    </div>
    <button class="btn btn-primary d-block btn-user w-100" type="submit">Save new password</button>
  </form>
@endsection
