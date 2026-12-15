{{-- Where a learner is today, from today's scans ($scans, oldest first). --}}
@if ($scans->isEmpty())
  <span class="badge bg-light text-muted border">No scan yet today</span>
@else
  @php($last = $scans->last())
  <span class="d-inline-block">
  @if ($last->direction === 'in')
    <span class="badge bg-success"><i class="fas fa-school me-1"></i>In school</span>
    <span class="small">since {{ $last->scanned_at->format('g:i A') }}</span>
  @else
    <span class="badge bg-secondary"><i class="fas fa-home me-1"></i>Left school</span>
    <span class="small">at {{ $last->scanned_at->format('g:i A') }}</span>
  @endif
  </span>
  <span class="small text-muted text-nowrap">· arrived {{ $scans->first()->scanned_at->format('g:i A') }}</span>
@endif
