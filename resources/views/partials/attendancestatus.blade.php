@if ($rows->isEmpty())
  <div class="empty-state"><i class="fas fa-user-clock"></i>Nobody has scanned in yet.</div>
@else
  <table class="table table-striped table-sm mb-0">
    <thead>
      <tr><th class="ps-3">Name</th><th class="text-center">AM</th><th class="text-center pe-3">PM</th></tr>
    </thead>
    <tbody>
      @foreach ($rows as $row)
        <tr>
          <td class="ps-3">{{ $row->firstname }} {{ $row->lastname }}</td>
          @if ($row->schedule_type === \App\Models\Schedule::STRAIGHT)
            {{-- One shift, possibly started yesterday evening. --}}
            <td colspan="2" class="text-center pe-3 small">
              @if ($row->pmout)
                <span class="text-muted">Shift ended {{ \Carbon\Carbon::parse($row->pmout)->format('g:i A') }}</span>
              @elseif ($row->amin)
                <i class="fas fa-check-circle text-success"></i> On duty since {{ \Carbon\Carbon::parse($row->amin)->format(\Carbon\Carbon::parse($row->amin)->isToday() ? 'g:i A' : 'D g:i A') }}
              @endif
            </td>
          @else
          @foreach (['amin' => 'morning', 'pmin' => 'afternoon'] as $column => $label)
            <td class="text-center {{ $loop->last ? 'pe-3' : '' }}">
              @if ($row->$column)
                <i class="fas fa-check-circle text-success" title="In this {{ $label }}"></i><span class="visually-hidden">In this {{ $label }}</span>
              @else
                <span class="text-muted" aria-label="Not in this {{ $label }}">–</span>
              @endif
            </td>
          @endforeach
          @endif
        </tr>
      @endforeach
    </tbody>
  </table>
@endif
