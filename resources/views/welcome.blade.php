@extends('layout')
@section('title', 'Dashboard')
@section('content')
@php($today = now())
<div class="page-header d-flex flex-wrap align-items-center gap-2">
  <div class="me-auto">
    <h1>Dashboard</h1>
    <p class="subtitle">{{ $today->format('l, F j, Y') }}</p>
  </div>
  <a class="btn btn-primary" href="/dtr"><i class="fas fa-file-alt me-1"></i> Daily time records</a>
</div>

<div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-4">
  @foreach ([
      ['Scans today', $countday, 'primary', 'fa-qrcode', '/attendance/morning'],
      ['Scans in ' . $today->format('F'), $countmonth, 'success', 'fa-calendar-alt', '/attendance/afternoon'],
      ['Employees', $countemp, 'info', 'fa-users', '/employee'],
      ['Upcoming events', $countevent, 'warning', 'fa-calendar-check', '/event'],
    ] as [$label, $value, $color, $icon, $href])
    <div class="col">
      <a class="card shadow-sm border-start-{{ $color }} stat-card h-100 text-decoration-none" href="{{ $href }}">
        <div class="card-body d-flex align-items-center">
          <div class="me-auto">
            <div class="stat-label text-{{ $color }}">{{ $label }}</div>
            <div class="stat-value">{{ $value }}</div>
          </div>
          <i class="fas {{ $icon }} stat-icon"></i>
        </div>
      </a>
    </div>
  @endforeach
</div>

<div class="row g-4">
  <div class="col-lg-7 col-xl-8">
    <div class="card shadow-sm h-100">
      <div class="card-header d-flex align-items-center">
        <h2 class="card-title me-auto">Today's scans</h2>
        <span class="small text-muted" title="Refreshes every 10 seconds"><i class="fas fa-sync-alt me-1"></i>Live</span>
      </div>
      <div class="scroll-panel" id="autoloadattend" aria-live="polite">
        <div class="empty-state">Loading…</div>
      </div>
    </div>
  </div>
  <div class="col-lg-5 col-xl-4">
    <div class="card shadow-sm h-100">
      <div class="card-header">
        <h2 class="card-title">Who's in today</h2>
      </div>
      <div class="scroll-panel" id="presentabsent">
        <div class="empty-state">Loading…</div>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
  (function () {
    function refresh() {
      // Skip while the tab is hidden; catch up when it's shown again.
      if (document.hidden) return;
      $('#autoloadattend').load(@json(route('dashboard.recent')));
      $('#presentabsent').load(@json(route('dashboard.status')));
    }
    refresh();
    setInterval(refresh, 10000);
    document.addEventListener('visibilitychange', refresh);
  })();
</script>
@endpush
