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
          @foreach (['amin' => 'morning', 'pmin' => 'afternoon'] as $column => $label)
            <td class="text-center {{ $loop->last ? 'pe-3' : '' }}">
              @if ($row->$column)
                <i class="fas fa-check-circle text-success" title="In this {{ $label }}"></i><span class="visually-hidden">In this {{ $label }}</span>
              @else
                <span class="text-muted" aria-label="Not in this {{ $label }}">–</span>
              @endif
            </td>
          @endforeach
        </tr>
      @endforeach
    </tbody>
  </table>
@endif
