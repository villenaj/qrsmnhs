{{-- One learner's month as a list of days. $row is a row of LearnerMonth::build, $days its days. --}}
<div class="row g-2 mb-3 text-center">
  <div class="col-4"><div class="p-2 rounded bg-light"><div class="h4 m-0 text-success">{{ $row['present'] }}</div><div class="small text-muted">days present</div></div></div>
  <div class="col-4"><div class="p-2 rounded bg-light"><div class="h4 m-0 text-warning">{{ $row['late'] }}</div><div class="small text-muted">late</div></div></div>
  <div class="col-4"><div class="p-2 rounded bg-light"><div class="h4 m-0 text-danger">{{ $row['absent'] }}</div><div class="small text-muted">absent</div></div></div>
</div>
<ul class="list-group list-group-flush small">
  @foreach (array_reverse($days, true) as $key => $day)
    @php($d = $row['days'][$key])
    @continue($day['type'] === 'future' || ($day['type'] === 'off' && !$d['in']))
    <li class="list-group-item d-flex align-items-center gap-2 px-0 {{ $day['date']->isToday() ? 'fw-bold' : '' }}">
      <span class="text-nowrap" style="min-width: 6.5rem;">{{ $day['date']->format('D, M j') }}</span>
      @if ($day['type'] === 'holiday' && !$d['in'])
        <span class="badge bg-light text-muted border">{{ $day['name'] }}</span>
      @elseif ($d['status'] === 'absent')
        <span class="badge bg-danger">Absent</span>
      @elseif ($d['status'] === 'waiting')
        <span class="badge bg-light text-muted border">No scan yet</span>
      @elseif ($d['in'])
        <span class="badge {{ $d['status'] === 'late' ? 'bg-warning text-dark' : 'bg-success' }}">{{ $d['status'] === 'late' ? 'Late' : 'Present' }}</span>
        <span class="ms-auto text-nowrap">In {{ $d['in']->format('g:i A') }}@if ($d['out']) · Out {{ $d['out']->format('g:i A') }}@endif</span>
      @endif
    </li>
  @endforeach
</ul>
