@extends('auth.card')
@section('heading', 'Forgot your password?')
@section('form')
  <p class="small">Enter your email address and we'll send you a link to choose a new password.</p>
  <form class="user" method="POST" action="{{ route('password.email') }}">
    @csrf
    <div class="mb-3">
      <label class="visually-hidden" for="email">Email address</label>
      <input class="form-control form-control-user" type="email" id="email" name="email" value="{{ old('email') }}" placeholder="Email Address" required autofocus>
    </div>
    <button class="btn btn-primary d-block btn-user w-100" type="submit">Send reset link</button>
  </form>
  <hr>
  <div class="text-center"><a class="small" href="{{ route('login') }}">Back to sign in</a></div>
@endsection
