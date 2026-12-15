{{-- Today's attendance and the monthly attendance list. --}}
@extends('layout')
@section('title', $title)
@section('content')
@php
  // A time on another day than the row's (or today's) gets a note: night shifts cross midnight.
  $time = function ($value, $row) use ($showDate) {
      if (!$value) return '';
      $at = \Carbon\Carbon::parse($value);
      $day = $showDate ? \Carbon\Carbon::parse($row->date)->startOfDay() : \Carbon\Carbon::today();
      $note = $at->lt($day) ? ' (yesterday)' : ($at->gte($day->copy()->addDay()) ? ' +1d' : '');
      return $at->format('g:i A') . $note;
  };
@endphp
<div class="page-header d-flex flex-wrap align-items-end gap-3">
  <div class="me-auto">
    <h1>{{ $title }}</h1>
    <p class="subtitle">{{ $subtitle }}</p>
  </div>
  @if ($month)
    <form method="GET" class="d-flex align-items-center gap-2">
      <label class="small text-muted text-nowrap" for="month">Month</label>
      <input class="form-control form-control-sm" type="month" id="month" name="month" value="{{ $month }}" max="{{ now()->format('Y-m') }}" onchange="this.form.submit()">
      <noscript><button class="btn btn-sm btn-primary">Show</button></noscript>
    </form>
    <a class="btn btn-sm btn-outline-primary text-nowrap" href="{{ route('dtr.export', ['month' => $month]) }}" title="Everyone's DTR totals for the month, for Excel or Google Sheets"><i class="fas fa-file-csv me-1"></i> Export DTR summary</a>
  @endif
</div>

<div class="card shadow-sm">
  <div class="card-body">
    <table class="table table-striped w-100" id="attendanceTable">
      <thead>
        <tr>
          @if ($showDate)<th data-priority="2">Date</th>@endif
          <th data-priority="1">Employee</th>
          <th data-priority="3">Morning in</th>
          <th data-priority="5">Morning out</th>
          <th data-priority="4">Afternoon in</th>
          <th data-priority="6">Afternoon out</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($rows as $row)
          <tr>
            @if ($showDate)
              <td class="time-cell" data-order="{{ $row->date }}">{{ date('D, M j', strtotime($row->date)) }}</td>
            @endif
            <td>
              {{ $row->firstname }} {{ $row->lastname }}
              @if ($row->schedule_type === \App\Models\Schedule::STRAIGHT)
                <span class="badge bg-light text-muted border" title="One shift: time in is under Morning in, time out under Afternoon out">shift</span>
              @endif
            </td>
            <td class="time-cell">{{ $time($row->amin, $row) }}</td>
            <td class="time-cell">{{ $time($row->amout, $row) }}</td>
            <td class="time-cell">{{ $time($row->pmin, $row) }}</td>
            <td class="time-cell">{{ $time($row->pmout, $row) }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</div>
@endsection

@push('scripts')
<script>
  $('#attendanceTable').DataTable({
    order: [],
    language: { emptyTable: @json($showDate ? 'No scans this month.' : 'No scans yet today.') },
  });
</script>
@endpush
