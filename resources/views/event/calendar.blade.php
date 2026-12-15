@php
  $first = now()->startOfMonth();
  $daysInMonth = $first->daysInMonth;
  $leading = $first->dayOfWeek; // 0 = Sunday
  $today = now()->format('Y-m-d');
  $cells = array_merge(array_fill(0, $leading, null), range(1, $daysInMonth));
  while (count($cells) % 7) { $cells[] = null; }
@endphp
<table class="table table-bordered">
  <tr><th colspan="7">{{ $first->format('F') }}</th></tr>
  <tr><th>S</th><th>M</th><th>T</th><th>W</th><th>T</th><th>F</th><th>S</th></tr>
  @foreach (array_chunk($cells, 7) as $week)
    <tr>
      @foreach ($week as $day)
        @if ($day === null)
          <td></td>
        @else
          @php $date = $first->copy()->day($day)->format('Y-m-d'); @endphp
          @if ($date === $today)
            <td style="background-color: #66b255;">{{ $day }}</td>
          @elseif (in_array($date, $eventDates))
            <td style="background-color: #ffc107;">{{ $day }}</td>
          @else
            <td>{{ $day }}</td>
          @endif
        @endif
      @endforeach
    </tr>
  @endforeach
</table>
