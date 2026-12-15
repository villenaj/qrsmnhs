{{-- Month grid; days with events are highlighted and list the titles on hover. --}}
@php
  $leading = $month->dayOfWeek; // 0 = Sunday
  $cells = array_merge(array_fill(0, $leading, null), range(1, $month->daysInMonth));
  while (count($cells) % 7) { $cells[] = null; }
  $today = now()->format('Y-m-d');
@endphp
<table class="table table-bordered calendar">
  <caption class="visually-hidden">{{ $month->format('F Y') }}</caption>
  <thead>
    <tr>
      @foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $name)
        <th scope="col" abbr="{{ $name }}">{{ $name[0] }}</th>
      @endforeach
    </tr>
  </thead>
  <tbody>
    @foreach (array_chunk($cells, 7) as $week)
      <tr>
        @foreach ($week as $day)
          @if ($day === null)
            <td></td>
          @else
            @php($date = $month->copy()->day($day)->format('Y-m-d'))
            @php($titles = $calendar[$date] ?? [])
            <td @class(['today' => $date === $today, 'has-event' => $titles])
                @if ($titles) title="{{ implode(', ', $titles) }}" @endif
                @if ($date === $today) aria-current="date" @endif>{{ $day }}@if ($titles)<span class="visually-hidden">: {{ implode(', ', $titles) }}</span>@endif</td>
          @endif
        @endforeach
      </tr>
    @endforeach
  </tbody>
</table>
