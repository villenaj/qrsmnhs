@extends('layout')
@section('title', 'Leave requests')
@section('content')
@php
  $statusBadge = ['approved' => ['bg-success', 'Approved'], 'rejected' => ['bg-danger', 'Not approved'], 'cancelled' => ['bg-secondary', 'Cancelled by employee']];
  $ownId = auth()->user()->idemp;
@endphp
<div class="page-header">
  <h1>Leave requests</h1>
  <p class="subtitle">Leave, official business and travel orders that employees asked for from their DTR page. Approving one adds it to their DTR; the employee gets an email either way.</p>
</div>
@include('partials.flash')

<div class="card shadow-sm mb-4">
  <div class="card-header"><h2 class="card-title">Waiting <span class="badge bg-warning text-dark">{{ $pending->count() }}</span></h2></div>
  @if ($pending->isEmpty())
    <div class="empty-state"><i class="fas fa-inbox"></i>No requests waiting.</div>
  @else
    <ul class="list-group list-group-flush">
      @foreach ($pending as $r)
        <li class="list-group-item py-3">
          <div class="d-flex flex-wrap align-items-start gap-2">
            <div class="me-auto">
              <div class="fw-bold text-dark">{{ $r->employee->full_name }} <span class="text-muted fw-normal small">· {{ $r->employee->position }}</span></div>
              <div><strong>{{ $r->type }}</strong>: {{ $r->span() }}</div>
              <div class="small text-muted">{{ $r->reason }}</div>
              <div class="small text-muted">Sent {{ $r->created_at->format('M j, g:i A') }} ·
                <a href="{{ route('dtr', ['employee' => $r->idemp, 'month' => $r->start_date->format('Y-m')]) }}">Open DTR</a></div>
            </div>
            @if ((string) $r->idemp === (string) $ownId)
              <span class="small text-muted align-self-center">Your own request: another timekeeper or an administrator decides it.</span>
            @else
              <div class="d-flex gap-2 align-self-center">
                <form method="POST" action="{{ route('leave.requests.approve', $r->id) }}">
                  @csrf
                  <button class="btn btn-sm btn-success" type="submit"><i class="fas fa-check me-1"></i> Approve</button>
                </form>
                <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#reject-{{ $r->id }}" aria-expanded="false">Don't approve…</button>
              </div>
            @endif
          </div>
          <form method="POST" action="{{ route('leave.requests.reject', $r->id) }}" class="collapse mt-2" id="reject-{{ $r->id }}">
            @csrf
            <label class="form-label small" for="note-{{ $r->id }}">Reason (sent to the employee)</label>
            <div class="input-group">
              <input class="form-control" id="note-{{ $r->id }}" name="note" required minlength="3" maxlength="500" placeholder="e.g. No travel order received">
              <button class="btn btn-danger" type="submit">Don't approve</button>
            </div>
          </form>
        </li>
      @endforeach
    </ul>
  @endif
</div>

<div class="card shadow-sm">
  <div class="card-header"><h2 class="card-title">Decided recently</h2></div>
  @if ($decided->isEmpty())
    <div class="card-body small text-muted">Nothing yet.</div>
  @else
    <ul class="list-group list-group-flush small">
      @foreach ($decided as $r)
        <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
          <div class="me-auto">
            <strong>{{ $r->employee->full_name }}</strong>: {{ $r->type }}, {{ $r->span() }}
            @if ($r->decided_by)<span class="text-muted">· by {{ $r->decided_by }} {{ $r->decided_at?->format('M j') }}</span>@endif
            @if ($r->decision_note)<div class="text-muted"><em>{{ $r->decision_note }}</em></div>@endif
          </div>
          <span class="badge {{ $statusBadge[$r->status][0] }}">{{ $statusBadge[$r->status][1] }}</span>
        </li>
      @endforeach
    </ul>
  @endif
</div>
@endsection
