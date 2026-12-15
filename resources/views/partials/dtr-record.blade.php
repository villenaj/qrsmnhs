{{-- One employee's DTR for a month. Used on the DTR page and the printable version. --}}
@php($e = $record['employee'])
@php($t = $record['totals'])
@php($hm = fn ($minutes) => $minutes ? intdiv($minutes, 60) . 'h ' . str_pad($minutes % 60, 2, '0', STR_PAD_LEFT) . 'm' : '')
@php($days = fn ($n) => rtrim(rtrim(number_format($n, 1), '0'), '.'))
{{-- 12-hour times without AM/PM: the column says which half of the day it is. --}}
@php($time = fn ($c) => $c ? $c->format('g:i') : '')

<div class="d-flex flex-wrap align-items-start gap-3 mb-3">
  <div class="d-flex align-items-center me-auto">
    @include('partials.avatar', ['employee' => $e, 'size' => 44])
    <div>
      <div class="fw-bold text-dark">{{ $e->firstname }} {{ $e->lastname }}</div>
      <div class="small text-muted">{{ $e->position }} · ID {{ $e->id }}</div>
    </div>
  </div>
  <div class="text-sm-end">
    <div class="fw-bold text-dark">{{ $record['month']->format('F Y') }}</div>
    <div class="small text-muted">Office hours {{ config('attendance.schedule.am_in') }}–{{ config('attendance.schedule.am_out') }}, {{ config('attendance.schedule.pm_in') }}–{{ config('attendance.schedule.pm_out') }}</div>
  </div>
  @unless ($printable)
    <a class="btn btn-outline-primary btn-sm align-self-center" target="_blank" href="{{ route('dtr.print', ['id' => $e->id, 'month' => $record['month']->format('Y-m')]) }}"><i class="fas fa-print me-1"></i> Print</a>
  @endunless
</div>

<div class="dtr-stats mb-3">
  <div><span class="label">Days present</span><span class="value">{{ $days($t['present']) }}</span></div>
  <div><span class="label">Absences</span><span class="value">{{ $days($t['absent']) }}</span></div>
  <div><span class="label">Times late</span><span class="value">{{ $t['late_count'] }}</span></div>
  <div><span class="label">Total late</span><span class="value">{{ $hm($t['late_minutes']) ?: '0m' }}</span></div>
  <div><span class="label">Undertime</span><span class="value">{{ $hm($t['undertime_minutes']) ?: '0m' }}</span></div>
</div>

<div class="table-responsive">
  <table class="table table-sm table-bordered dtr-table mb-2">
    <thead class="table-light">
      <tr>
        <th>Day</th>
        <th>AM in</th>
        <th>AM out</th>
        <th>PM in</th>
        <th>PM out</th>
        <th>Late</th>
        <th>Undertime</th>
        <th>Remarks</th>
      </tr>
    </thead>
    <tbody>
      @foreach ($record['days'] as $day)
        <tr @class([
            'table-secondary' => str_starts_with((string) $day['status'], 'day off') || str_starts_with((string) $day['status'], 'worked'),
            'table-danger' => $day['status'] === 'absent',
            'table-warning' => str_starts_with((string) $day['status'], 'half day'),
        ])>
          <td>{{ $day['date']->format('D j') }}</td>
          <td>{{ $time($day['amin']) }}</td>
          <td>{{ $time($day['amout']) }}</td>
          <td>{{ $time($day['pmin']) }}</td>
          <td>{{ $time($day['pmout']) }}</td>
          <td>{{ $hm($day['late']) }}</td>
          <td>{{ $hm($day['undertime']) }}</td>
          <td>{{ $day['status'] }}</td>
        </tr>
      @endforeach
    </tbody>
  </table>
</div>
@unless ($printable)
  <p class="small text-muted mb-0">
    <span class="legend-chip legend-absent">absent</span>
    <span class="legend-chip legend-half">half day</span>
    <span class="legend-chip legend-off">day off</span>
    · Holidays count as absences unless they're in the server's holiday list (ATTENDANCE_HOLIDAYS).
  </p>
@endunless
