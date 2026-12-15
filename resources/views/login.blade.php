@extends('auth.card')
@section('heading', 'Welcome Back!')
@section('form')
  <form class="user" action="{{ route('login.attempt') }}" method="post" accept-charset="utf-8">
    @csrf
    <div class="mb-3">
      <label class="visually-hidden" for="email">Email address</label>
      <input class="form-control form-control-user" value="{{ old('email') }}" type="email" id="email" placeholder="Email address" name="email" autocomplete="username" required autofocus>
    </div>
    <div class="mb-3">
      <label class="visually-hidden" for="password">Password</label>
      <input class="form-control form-control-user" type="password" id="password" placeholder="Password" name="password" autocomplete="current-password" required>
    </div>
    <button class="btn btn-primary d-block btn-user w-100" type="submit">Sign in</button>
  </form>
  @if (session('can_resend'))
    <form class="mt-3 text-center" action="{{ route('verification.send') }}" method="post">
      @csrf
      <input type="hidden" name="email" value="{{ old('email') }}">
      <button class="btn btn-link btn-sm" type="submit">Send the confirmation link again</button>
    </form>
  @endif
  <hr>
  <div class="text-center">
    <a class="small" href="{{ route('password.request') }}">Forgot password?</a>
  </div>
  <div class="text-center">
    <a class="small" href="{{ route('signup') }}">First time? Set up your account</a>
  </div>
  <div class="text-center mt-2">
    <a class="small text-muted" href="{{ route('privacy') }}">Privacy notice</a>
  </div>
@endsection
