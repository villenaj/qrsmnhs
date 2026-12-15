@extends('layout')
@section('title', 'My attendance')
@section('content')
<div class="page-header d-flex flex-wrap align-items-end gap-3">
  <div class="me-auto">
    <h1>My attendance</h1>
    <p class="subtitle">{{ $student->full_name }} · {{ $student->class_label }} · {{ $data['month']->format('F Y') }}</p>
  </div>
  @include('partials.month-nav', ['month' => $data['month'], 'params' => []])
</div>

@if (session('status'))
  <div class="alert alert-success">{{ session('status') }}</div>
@endif

<div class="card shadow-sm mb-4">
  <div class="card-body d-flex flex-wrap align-items-center gap-2">
    <strong class="me-1">Today</strong>
    @include('partials.today-status', ['scans' => $today])
  </div>
</div>

<div class="card shadow-sm">
  <div class="card-body">
    @include('partials.learner-days', ['row' => $data['rows'][0], 'days' => $data['days']])
    <p class="small text-muted mt-3 mb-0">Late means your first scan was after {{ \Carbon\Carbon::createFromFormat('H:i', config('attendance.learner_start'))->format('g:i A') }}. If something here is wrong, tell your adviser.</p>
  </div>
</div>
@endsection
