@extends('layout')
@section('title', 'My DTR')
@section('content')
@php($month = $record['month'])
<div class="page-header d-flex flex-wrap align-items-end gap-3">
  <div class="me-auto">
    <h1>My daily time record</h1>
    <p class="subtitle">{{ $month->format('F Y') }}</p>
  </div>
  <div class="btn-group">
    <a class="btn btn-outline-secondary" href="{{ route('my.dtr', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}"><i class="fas fa-chevron-left me-1"></i> Previous</a>
    @if ($month->copy()->addMonth()->lte(now()))
      <a class="btn btn-outline-secondary" href="{{ route('my.dtr', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}">Next <i class="fas fa-chevron-right ms-1"></i></a>
    @endif
  </div>
</div>

@if (session('status'))
  <div class="alert alert-success">{{ session('status') }}</div>
@endif
@include('partials.errors')

<div class="card shadow-sm">
  <div class="card-body">
    @include('partials.dtr-record', ['record' => $record, 'printable' => false, 'mode' => 'self', 'leaves' => $leaves])
  </div>
</div>
@endsection
