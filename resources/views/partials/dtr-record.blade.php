{{-- One employee's DTR for a month. Used on the DTR page and the printable version. --}}
@php($e = $record['employee'])
@php($t = $record['totals'])
@php($hm = fn ($minutes) => $minutes ? intdiv($minutes, 60) . 'h ' . str_pad($minutes % 60, 2, '0', STR_PAD_LEFT) . 'm' : '')
@php($time = fn ($c) => $c ? $c->format('h:i A') : '')

<div class="dtr-summary d-flex flex-wrap gap-4 mb-3">
  <div><strong>{{ $e->firstname }} {{ $e->lastname }}</strong><br><span class="text-muted">{{ $e->position }} · ID {{ $e->id }}</span></div>
  <div><strong>{{ $record['month']->format('F Y') }}</strong><br><span class="text-muted">Office hours {{ config('attendance.schedule.am_in') }}–{{ config('attendance.schedule.am_out') }}, {{ config('attendance.schedule.pm_in') }}–{{ config('attendance.schedule.pm_out') }}</span></div>
  <div>Days present<br><strong>{{ rtrim(rtrim(number_format($t['present'], 1), '0'), '.') }}</strong></div>
  <div>Absences<br><strong>{{ rtrim(rtrim(number_format($t['absent'], 1), '0'), '.') }}</strong></div>
  <div>Late<br><strong>{{ $t['late_count'] }}× · {{ $hm($t['late_minutes']) ?: '0m' }}</strong></div>
  <div>Undertime<br><strong>{{ $hm($t['undertime_minutes']) ?: '0m' }}</strong></div>
  @unless ($printable)
    <div class="ms-auto align-self-center">
      <a class="btn btn-outline-primary btn-sm" target="_blank" href="{{ route('dtr.print', ['id' => $e->id, 'month' => $record['month']->format('Y-m')]) }}"><i class="fa fa-print"></i> Printable DTR</a>
    </div>
  @endunless
</div>

<div class="table-responsive">
  <table class="table table-sm table-bordered dtr-table">
    <thead>
      <tr>
        <th>Date</th>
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
<p class="small text-muted mb-0">
  Holidays and suspensions count as absences unless they're listed in ATTENDANCE_HOLIDAYS on the server.
</p>
