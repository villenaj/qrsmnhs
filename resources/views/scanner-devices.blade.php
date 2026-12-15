@extends('layout')
@section('title', 'Scanner devices')
@section('content')
<div class="page-header">
  <h1>Scanner devices</h1>
  <p class="subtitle">Phones and tablets that can scan QR cards. Add one here and type the code into the scanner app; no one's password goes on the device.</p>
</div>
@include('partials.flash')

@if ($newCode)
  <div class="alert alert-primary text-center">
    <div>Setup code for <strong>{{ $newCode['device'] }}</strong>:</div>
    <div class="display-6 fw-bold my-2" style="letter-spacing: .2rem; font-variant-numeric: tabular-nums;">{{ $newCode['code'] }}</div>
    <div class="small">In the scanner app, enter this website's address and this code. It works once, until {{ $newCode['expires'] }}.</div>
  </div>
@endif

<div class="row g-4">
  <div class="col-lg-5">
    <div class="card shadow-sm mb-4">
      <div class="card-header"><h2 class="card-title">Add a device</h2></div>
      <div class="card-body">
        <form method="POST" action="{{ route('devices.store') }}" class="d-flex gap-2">
          @csrf
          <input class="form-control" name="name" required maxlength="100" placeholder="e.g. Main gate phone" aria-label="Device name">
          <button class="btn btn-primary text-nowrap" type="submit">Get code</button>
        </form>
      </div>
    </div>
    <div class="card shadow-sm">
      <div class="card-header"><h2 class="card-title">Devices</h2></div>
      @if ($devices->isEmpty())
        <div class="empty-state"><i class="fas fa-mobile-alt"></i>No devices yet.</div>
      @else
        <ul class="list-group list-group-flush">
          @foreach ($devices as $device)
            @php($status = $device->status())
            <li class="list-group-item">
              <div class="d-flex align-items-center gap-2">
                <div class="me-auto">
                  <div class="fw-bold text-dark">{{ $device->name }}</div>
                  <div class="small text-muted">
                    <span class="badge {{ $status === 'active' ? 'bg-success' : ($status === 'waiting' ? 'bg-warning text-dark' : 'bg-secondary') }}">{{ $status === 'waiting' ? 'waiting for setup' : $status }}</span>
                    @if ($device->last_seen_at) last used {{ $device->last_seen_at->diffForHumans() }} @endif
                  </div>
                </div>
                <form method="POST" action="{{ route('devices.code', $device->id) }}">
                  @csrf
                  <button class="btn btn-sm btn-outline-secondary" type="submit" title="New setup code (signs the device out)">New code</button>
                </form>
                <form method="POST" action="{{ route('devices.revoke', $device->id) }}" onsubmit="return confirm('Remove {{ addslashes($device->name) }}? It will stop scanning immediately.')">
                  @csrf
                  <button class="btn btn-sm btn-outline-danger" type="submit">Remove</button>
                </form>
              </div>
            </li>
          @endforeach
        </ul>
      @endif
    </div>
    @if ($removed->isNotEmpty())
      <p class="small text-muted mt-3">Removed: {{ $removed->pluck('name')->join(', ') }}</p>
    @endif
  </div>

  <div class="col-lg-7">
    <div class="card shadow-sm">
      <div class="card-header"><h2 class="card-title">Latest scans</h2></div>
      <div class="card-body">
        <table class="table table-sm table-striped w-100" id="scanTable">
          <thead><tr><th data-priority="1">When</th><th data-priority="2">Employee</th><th data-priority="3">Result</th><th data-priority="4">Device</th></tr></thead>
          <tbody>
            @foreach ($scans as $scan)
              <tr>
                <td class="text-nowrap" data-order="{{ $scan->id }}">{{ $scan->scanned_at->format('M j, g:i A') }}</td>
                <td>{{ $scan->employee?->full_name ?? '—' }}</td>
                <td>
                  {{ $scan->status }}{{ $scan->slot ? ' (' . $scan->slot . ')' : '' }}
                  @if ($scan->offline)<span class="badge bg-warning text-dark" title="Saved while offline and sent later">offline</span>@endif
                  @if ($scan->undone_at)<span class="badge bg-secondary">undone</span>@endif
                </td>
                <td>{{ $scan->device?->name ?? '—' }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
  $('#scanTable').DataTable({ order: [[0, 'desc']], pageLength: 25, language: { emptyTable: 'No scans yet.' } });
</script>
@endpush
