@extends('auth.card', ['image' => 'smnhsemblem.jpg'])
@section('heading', 'Set up your account')
@section('form')
  <p class="small text-muted">Employees: enter the email on your employee record. Learners: the email on your learner record. Parents and guardians: the email you gave the school for your child. We'll send it a link to choose your username and password.</p>
  <form class="user" method="POST" action="{{ route('signup.send') }}" accept-charset="utf-8">
    @csrf
    <div class="mb-3">
      <label class="visually-hidden" for="email">Email address</label>
      <input class="form-control form-control-user" type="email" id="email" placeholder="Email address" name="email" autocomplete="email" required autofocus value="{{ old('email') }}">
    </div>
    <button class="btn btn-primary d-block btn-user w-100" type="submit">Send me the link</button>
  </form>
  <hr>
  <div class="text-center">
    <a class="small" href="{{ route('login') }}">Already have an account? Sign in</a>
  </div>
  <div class="text-center small mt-2">No email after a few minutes? Check your spam folder, or ask the school to check the email on your record.</div>
  <div class="text-center mt-2">
    <a class="small text-muted" href="{{ route('privacy') }}">Privacy notice</a>
  </div>
@endsection
