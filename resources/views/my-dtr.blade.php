@extends('layout')
@section('title', 'My DTR')
@section('content')
@php($month = $record['month'])
<div class="page-header d-flex flex-wrap align-items-end gap-3">
  <div class="me-auto">
    <h1>My daily time record</h1>
    <p class="subtitle">{{ $month->format('F Y') }}</p>
  </div>
  <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#requestLeaveModal"><i class="fas fa-paper-plane me-1"></i> Request leave / OB</button>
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
@include('partials.errors', ['bag' => 'leaveRequest'])

<div class="card shadow-sm">
  <div class="card-body">
    @include('partials.dtr-record', ['record' => $record, 'printable' => false, 'mode' => 'self', 'leaves' => $leaves])
  </div>
</div>

<div class="card shadow-sm mt-4">
  <div class="card-header"><h2 class="h6 m-0 fw-bold text-primary">My leave and OB requests</h2></div>
  @if ($requests->isEmpty())
    <div class="card-body small text-muted">No recent requests. Use <strong>Request leave / OB</strong> to ask for leave, official business or a travel order.</div>
  @else
    <ul class="list-group list-group-flush small">
      @foreach ($requests as $r)
        <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
          <div class="me-auto">
            <strong>{{ $r->type }}</strong>: {{ $r->span() }}
            <div class="text-muted">{{ $r->reason }}</div>
            @if ($r->decision_note)<div class="text-muted"><em>{{ $r->decided_by }}: {{ $r->decision_note }}</em></div>@endif
          </div>
          @php($badge = ['pending' => 'bg-warning text-dark', 'approved' => 'bg-success', 'rejected' => 'bg-danger', 'cancelled' => 'bg-secondary'][$r->status])
          <span class="badge {{ $badge }}">{{ ['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Not approved', 'cancelled' => 'Cancelled'][$r->status] }}</span>
          @if ($r->isPending())
            <form method="POST" action="{{ route('my.leave.cancel', $r->id) }}" onsubmit="return confirm('Cancel this request?')">
              @csrf
              <button class="btn btn-sm btn-link text-danger p-0" type="submit">Cancel</button>
            </form>
          @endif
        </li>
      @endforeach
    </ul>
  @endif
</div>

<div class="modal fade" id="requestLeaveModal" tabindex="-1" aria-labelledby="requestLeaveLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
    <form class="modal-content" method="POST" action="{{ route('my.leave.store') }}">
      @csrf
      <div class="modal-header">
        <h5 class="modal-title" id="requestLeaveLabel">Request leave or official business</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label" for="rl-type">Type</label>
            <select class="form-select" id="rl-type" name="type" required>
              @foreach ($leaveTypes as $type)
                <option @selected(old('type') === $type)>{{ $type }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-6"><label class="form-label" for="rl-start">From</label><input class="form-control" type="date" id="rl-start" name="start_date" required value="{{ old('start_date') }}"></div>
          <div class="col-6"><label class="form-label" for="rl-end">To</label><input class="form-control" type="date" id="rl-end" name="end_date" required value="{{ old('end_date') }}"></div>
          <div class="col-12">
            <label class="form-label" for="rl-half">Part of the day</label>
            <select class="form-select" id="rl-half" name="half">
              <option value="">Whole day(s)</option>
              <option value="am" @selected(old('half') === 'am')>Morning only (one date)</option>
              <option value="pm" @selected(old('half') === 'pm')>Afternoon only (one date)</option>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label" for="rl-reason">What it's for</label>
            <textarea class="form-control" id="rl-reason" name="reason" rows="2" maxlength="500" required placeholder="e.g. Seminar at the division office">{{ old('reason') }}</textarea>
            <div class="form-text">Hand in the signed leave form or travel order to the office as usual.</div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary">Send request</button>
      </div>
    </form>
  </div>
</div>
@endsection

@push('scripts')
<script>
  // Copy "From" into "To" for a one-day request.
  document.getElementById('rl-start').addEventListener('change', function () {
    const end = document.getElementById('rl-end');
    if (!end.value || end.value < this.value) end.value = this.value;
  });
  @if ($errors->leaveRequest->any())
    bootstrap.Modal.getOrCreateInstance(document.getElementById('requestLeaveModal')).show();
  @endif
</script>
@endpush
