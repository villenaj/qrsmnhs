@extends('auth.card', ['image' => 'smnhsemblem.jpg'])
@section('heading', 'Choose your username and password')
@section('form')
  <p class="small text-muted mb-3">Hello {{ $employee->firstname }}. Your account will use <strong>{{ $employee->email }}</strong>.</p>
  <form class="user" method="POST" action="{{ request()->fullUrl() }}" accept-charset="utf-8">
    @csrf
    <div class="mb-3">
      <label class="visually-hidden" for="username">Username</label>
      <input class="form-control form-control-user" type="text" id="username" placeholder="Username" name="username" value="{{ old('username') }}" autocomplete="username" required autofocus>
    </div>
    <div class="row mb-3">
      <div class="col-sm-6 mb-3 mb-sm-0">
        <label class="visually-hidden" for="password">Password</label>
        <input class="form-control form-control-user" type="password" id="password" placeholder="Password (8+ characters)" name="password" autocomplete="new-password" required minlength="8">
      </div>
      <div class="col-sm-6">
        <label class="visually-hidden" for="password_confirmation">Repeat password</label>
        <input class="form-control form-control-user" type="password" id="password_confirmation" placeholder="Repeat password" name="password_confirmation" autocomplete="new-password" required>
      </div>
    </div>
    <p class="small text-muted">By continuing you agree to the <a href="{{ route('privacy') }}" target="_blank">privacy notice</a>.</p>
    <button class="btn btn-primary d-block btn-user w-100" type="submit">Create my account</button>
  </form>
@endsection
