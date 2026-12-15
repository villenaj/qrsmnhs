@extends('auth.card')
@section('heading', 'Two-step sign-in')
@section('form')
  <p class="small text-muted text-center">Open the authenticator app on your phone and enter the 6-digit code for SMNHS. Lost your phone? Enter one of your recovery codes instead.</p>
  <form class="user" action="{{ route('login.two-factor.verify') }}" method="post">
    @csrf
    <div class="mb-3">
      <label class="visually-hidden" for="code">Code</label>
      <input class="form-control form-control-user text-center" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" placeholder="123456" required autofocus maxlength="20">
    </div>
    <button class="btn btn-primary d-block btn-user w-100" type="submit">Continue</button>
  </form>
  <p class="text-center small mt-3 mb-0"><a href="{{ route('login') }}">Back to sign in</a></p>
@endsection
