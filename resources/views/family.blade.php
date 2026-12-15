@extends('layout')
@section('title', 'My children')
@section('content')
<div class="page-header d-flex flex-wrap align-items-end gap-3">
  <div class="me-auto">
    <h1>My children</h1>
    <p class="subtitle">Arrivals and departures at the school gate</p>
  </div>
</div>

@include('partials.flash')
@if (session('status'))
  <div class="alert alert-success">{{ session('status') }}</div>
@endif

@if (!auth()->user()->pushSubscriptions()->exists())
  <div class="alert alert-info d-flex flex-wrap align-items-center gap-2">
    <i class="fas fa-bell"></i>
    <span class="me-auto">Get a notification on your phone when your child arrives at or leaves school.</span>
    <a class="btn btn-sm btn-primary" href="{{ route('notifications') }}">Turn on notifications</a>
  </div>
@endif

<div class="row g-3 mb-4">
  @foreach ($children as $kid)
    <div class="col-md-6 col-xl-4">
      <a class="card shadow-sm h-100 text-decoration-none text-reset {{ $kid->is($child) ? 'border-primary' : '' }}" href="{{ route('family', ['child' => $kid->id]) }}" @if ($kid->is($child)) aria-current="true" @endif>
        <div class="card-body d-flex align-items-center">
          @include('partials.student-avatar', ['student' => $kid, 'size' => 48])
          <div>
            <div class="fw-bold">{{ $kid->full_name }}</div>
            <div class="small text-muted mb-1">{{ $kid->class_label }}</div>
            @include('partials.today-status', ['scans' => $today[$kid->id]])
          </div>
        </div>
      </a>
    </div>
  @endforeach
</div>

<div class="card shadow-sm">
  <div class="card-header d-flex flex-wrap align-items-center gap-2">
    <h2 class="h6 m-0 fw-bold text-primary me-auto">{{ $child->firstname }} · {{ $data['month']->format('F Y') }}</h2>
    @include('partials.month-nav', ['month' => $data['month'], 'params' => ['child' => $child->id]])
  </div>
  <div class="card-body">
    @include('partials.learner-days', ['row' => $data['rows'][0], 'days' => $data['days']])
    <p class="small text-muted mt-3 mb-0">Late means the first scan was after {{ \Carbon\Carbon::createFromFormat('H:i', config('attendance.learner_start'))->format('g:i A') }}. For an absence or a mistake, contact the adviser{{ $child->adviser ? ', ' . $child->adviser->full_name : '' }}.</p>
  </div>
</div>
@endsection
