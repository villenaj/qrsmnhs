{{-- Shared frame for the sign-in, registration and password pages. --}}
@extends('layout')
@section('content')
<div class="bg-gradient-primary flex-grow-1">
  <div class="container">
    <div class="row justify-content-center">
      <div class="col-md-9 col-lg-12 col-xl-10">
        <div class="card shadow-lg o-hidden border-0 my-5">
          <div class="card-body p-0">
            <div class="row">
              <div class="col-lg-6 d-none d-lg-flex" style="min-height: 560px;">
                <div class="flex-grow-1" style="background: url('{{ asset($image ?? 'smnhsbackground.jpg') }}') center / cover;"></div>
              </div>
              <div class="col-lg-6">
                <div class="p-5">
                  <div class="text-center">
                    <h4 class="text-dark mb-4">@yield('heading')</h4>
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
      </div>
    </div>
  </div>
</div>
@endsection
