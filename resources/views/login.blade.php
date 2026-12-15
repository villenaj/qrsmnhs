@extends('auth.card')
@section('heading', 'Welcome Back!')
@section('form')
  @if (!session('login_email'))
    {{-- Step 1: email --}}
    <form class="user" action="{{ route('checkEmail') }}" method="post" accept-charset="utf-8">
      @csrf
      <div class="mb-3">
        <label class="visually-hidden" for="email">Email address</label>
        <input class="form-control form-control-user" value="{{ old('email') }}" type="email" id="email" placeholder="Enter Email Address..." name="email" autocomplete="username" required autofocus>
      </div>
      <button class="btn btn-primary d-block btn-user w-100" type="submit">Next</button>
    </form>
  @else
    {{-- Step 2: password --}}
    <form class="user" action="{{ route('userAuth') }}" method="post" accept-charset="utf-8">
      @csrf
      <div class="mb-3">
        <label class="visually-hidden" for="email">Email address</label>
        <input class="form-control form-control-user" value="{{ session('login_email') }}" type="email" id="email" name="email" autocomplete="username" required readonly>
      </div>
      <div class="mb-3">
        <label class="visually-hidden" for="password">Password</label>
        <input class="form-control form-control-user" type="password" id="password" placeholder="Password" name="password" autocomplete="current-password" required autofocus>
      </div>
      <button class="btn btn-primary d-block btn-user w-100" type="submit">Login</button>
    </form>
    @if (session('can_resend'))
      <form class="mt-3 text-center" action="{{ route('verification.send') }}" method="post">
        @csrf
        <input type="hidden" name="email" value="{{ session('login_email') }}">
        <button class="btn btn-link btn-sm" type="submit">Send the confirmation link again</button>
      </form>
    @endif
    <div class="text-center mt-2">
      <a class="small" href="{{ route('login') }}">Use a different email</a>
    </div>
  @endif
  <hr>
  <div class="text-center">
    <a class="small" href="{{ route('password.request') }}">Forgot password?</a>
  </div>
  <div class="text-center">
    <a class="small" href="{{ route('signup') }}">Register account</a>
  </div>
@endsection
