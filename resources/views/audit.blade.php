@extends('layout')
@section('title', 'Change history')
@section('content')
<div class="page-header">
  <h1>Change history</h1>
  <p class="subtitle">Who changed what, and when. Entries can't be edited or deleted from the website.</p>
</div>

<form class="row g-2 mb-3" method="GET">
  <div class="col-md-6"><input class="form-control" name="q" value="{{ $search }}" placeholder="Search names, users, employee IDs…" aria-label="Search"></div>
  <div class="col-md-4">
    <select class="form-select" name="type" aria-label="Kind of change">
      <option value="">All kinds of change</option>
      @foreach ($types as $key => $label)<option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>@endforeach
    </select>
  </div>
  <div class="col-md-2"><button class="btn btn-primary w-100" type="submit">Filter</button></div>
</form>

<div class="card shadow-sm">
  @if ($entries->isEmpty())
    <div class="empty-state"><i class="fas fa-history"></i>Nothing recorded{{ $search || $type ? ' that matches' : ' yet' }}.</div>
  @else
    <ul class="list-group list-group-flush">
      @foreach ($entries as $entry)
        <li class="list-group-item py-3">
          <div class="d-flex flex-wrap gap-2">
            <div class="me-auto text-dark">{{ $entry->summary }}</div>
            <div class="small text-muted text-nowrap">{{ $entry->created_at->format('M j, Y g:i A') }}</div>
          </div>
          <div class="small text-muted">by {{ $entry->actor ?? 'unknown' }}{{ $entry->ip ? ' · ' . $entry->ip : '' }}</div>
          @if ($entry->changes)
            <ul class="small mb-0 mt-1">
              @foreach ($entry->changes as $field => $change)
                <li><span class="text-muted">{{ str_replace('_', ' ', $field) }}:</span>
                  @if (is_array($change) && array_key_exists('from', $change))
                    {{ $change['from'] ?? '(empty)' }} → {{ $change['to'] ?? '(empty)' }}
                  @else
                    {{ is_array($change) ? json_encode($change) : $change }}
                  @endif
                </li>
              @endforeach
            </ul>
          @endif
        </li>
      @endforeach
    </ul>
  @endif
</div>
<div class="mt-3">{{ $entries->links('pagination::bootstrap-5') }}</div>
@endsection
