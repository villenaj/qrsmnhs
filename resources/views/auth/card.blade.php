{{-- Shared frame for the sign-in, registration and password pages. --}}
@extends('layout')
@section('content')
<div class="auth-page bg-gradient-primary d-flex align-items-center py-4 py-sm-5">
  <div class="container">
    <div class="row justify-content-center">
      <div class="col-12 col-sm-10 col-md-8 col-lg-11 col-xl-10">
        <div class="card shadow-lg o-hidden border-0">
          <div class="card-body p-0">
            <div class="row g-0">
              <div class="col-lg-6 d-none d-lg-block auth-photo" style="background-image: url('{{ asset($image ?? 'smnhsbackground.jpg') }}');"></div>
              <div class="col-lg-6">
                <div class="p-4 p-sm-5">
                  <div class="text-center mb-4">
                    <img src="{{ asset('logosmnhs.png') }}" alt="SMNHS" height="56" class="mb-3">
                    <h1 class="h4 text-dark mb-0">@yield('heading')</h1>
                  </div>
                  @if (session('status'))
                    <div class="alert alert-success">{{ session('status') }}</div>
                  @endif
                  @if (session('message'))
                    <div class="alert alert-info">{{ session('message') }}</div>
                  @endif
                  @include('partials.errors')
                  @yield('form')
                </div>
              </div>
            </div>
          </div>
        </div>
        <p class="text-center text-white-50 small mt-3 mb-0">SMNHS QR Code Attendance</p>
      </div>
    </div>
  </div>
</div>
@endsection
