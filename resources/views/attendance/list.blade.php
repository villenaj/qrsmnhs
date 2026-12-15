{{-- Today's attendance and the monthly attendance list. --}}
@extends('layout')
@section('title', $title)
@section('content')
@php($time = fn ($value) => $value ? date('g:i A', strtotime($value)) : '')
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
            <td>{{ $row->firstname }} {{ $row->lastname }}</td>
            <td class="time-cell">{{ $time($row->amin) }}</td>
            <td class="time-cell">{{ $time($row->amout) }}</td>
            <td class="time-cell">{{ $time($row->pmin) }}</td>
            <td class="time-cell">{{ $time($row->pmout) }}</td>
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
