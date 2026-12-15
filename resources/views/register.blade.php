@extends('auth.card', ['image' => 'smnhsemblem.jpg'])
@section('heading', 'Create an Account!')
@section('form')
  <form class="user" method="POST" action="{{ route('saveRegistration') }}" accept-charset="utf-8">
    @csrf
    <div class="row mb-3">
      <div class="col-sm-6 mb-3 mb-sm-0">
        <label class="visually-hidden" for="username">Username</label>
        <input class="form-control form-control-user" type="text" id="username" placeholder="Username" name="username" value="{{ old('username') }}" required>
      </div>
      <div class="col-sm-6">
        <label class="visually-hidden" for="email">Email address</label>
        <input class="form-control form-control-user" type="email" id="email" placeholder="Email Address" name="email" required value="{{ old('email', session('signup_email')) }}">
      </div>
    </div>
    <div class="row mb-3">
      <div class="col-sm-6 mb-3 mb-sm-0">
        <label class="visually-hidden" for="password">Password</label>
        <input class="form-control form-control-user" type="password" id="password" placeholder="Password (8+ characters)" name="password" required minlength="8">
      </div>
      <div class="col-sm-6">
        <label class="visually-hidden" for="password_confirmation">Repeat password</label>
        <input class="form-control form-control-user" type="password" id="password_confirmation" placeholder="Repeat Password" name="password_confirmation" required>
      </div>
    </div>
    <p class="small text-muted">Use the email address on your employee record. We'll send a link to it to confirm it's yours.</p>
    <button class="btn btn-primary d-block btn-user w-100" type="submit">Register Account</button>
  </form>
  <hr>
  <div class="text-center">
    <a class="small" href="{{ route('login') }}">Already have an account? Login!</a>
  </div>
  <div class="text-center small mt-2">Having trouble? Ask the administrator personally.</div>
@endsection
