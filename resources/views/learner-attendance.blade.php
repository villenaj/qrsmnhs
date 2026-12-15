@extends('layout')
@section('title', 'Learner attendance')
@section('content')
@php($month = $data['month'])
@php($params = $current ? ['grade' => $current['grade_level'], 'section' => $current['section']] : [])
@php($todayKey = now()->toDateString())
<div class="page-header d-flex flex-wrap align-items-end gap-2">
  <div class="me-auto">
    <h1>Learner attendance</h1>
    <p class="subtitle">{{ $current ? 'Grade ' . $current['grade_level'] . ' · ' . $current['section'] . ' · ' : '' }}{{ $month->format('F Y') }}</p>
  </div>
  @if ($sections->count() > 1)
    <form method="GET" action="{{ route('learners.attendance') }}" class="d-flex gap-2">
      <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
      <input type="hidden" name="grade" value="{{ $params['grade'] ?? '' }}">
      <input type="hidden" name="section" value="{{ $params['section'] ?? '' }}">
      <label class="visually-hidden" for="sectionPick">Section</label>
      <select class="form-select" id="sectionPick" onchange="const [g, s] = this.value.split('|'); this.form.grade.value = g; this.form.section.value = s; this.form.submit();">
        @foreach ($sections as $s)
          <option value="{{ $s['grade_level'] }}|{{ $s['section'] }}" @selected($s === $current)>Grade {{ $s['grade_level'] }} · {{ $s['section'] }}</option>
        @endforeach
      </select>
    </form>
  @endif
  @include('partials.month-nav', ['month' => $month, 'params' => $params])
  @if ($current)
    <a class="btn btn-outline-primary" href="{{ route('learners.export', $params + ['month' => $month->format('Y-m')]) }}"><i class="fas fa-file-csv me-1"></i> Export SF2</a>
  @endif
</div>

@if (!$current)
  <div class="card shadow-sm"><div class="card-body text-muted">No learners yet.@can('admin') Add them on the <a href="{{ route('students') }}">Learners</a> page.@endcan</div></div>
@else
  @if ($month->isSameMonth(now()))
    @php($todayCounts = ['in' => 0, 'left' => 0, 'none' => 0])
    @foreach ($data['rows'] as $row)
      @php($d = $row['days'][$todayKey])
      @php($todayCounts[!$d['in'] ? 'none' : ($d['out'] ? 'left' : 'in')]++)
    @endforeach
    <div class="row g-3 mb-4">
      <div class="col-4"><div class="card shadow-sm"><div class="card-body py-3"><div class="h3 m-0 text-success">{{ $todayCounts['in'] }}</div><div class="small text-muted">in school now</div></div></div></div>
      <div class="col-4"><div class="card shadow-sm"><div class="card-body py-3"><div class="h3 m-0 text-secondary">{{ $todayCounts['left'] }}</div><div class="small text-muted">came and left</div></div></div></div>
      <div class="col-4"><div class="card shadow-sm"><div class="card-body py-3"><div class="h3 m-0 text-danger">{{ $todayCounts['none'] }}</div><div class="small text-muted">no scan today</div></div></div></div>
    </div>
  @endif

  <div class="card shadow-sm">
    <div class="card-body">
      <p class="small text-muted">
        <span class="badge bg-success">✓</span> present
        <span class="badge bg-warning text-dark ms-2">T</span> tardy (after {{ \Carbon\Carbon::createFromFormat('H:i', config('attendance.learner_start'))->format('g:i A') }})
        <span class="badge bg-danger ms-2">✗</span> absent
        <span class="badge bg-light text-muted border ms-2">H</span> holiday or suspension.
        Point at a mark to see the times.
      </p>
      <div class="table-responsive">
        <table class="table table-sm table-bordered align-middle text-center small learner-grid mb-0">
          <thead class="table-light">
            <tr>
              <th class="text-start sticky-col" scope="col">Learner</th>
              @foreach ($data['days'] as $key => $day)
                @continue($day['type'] === 'off')
                <th scope="col" class="{{ $key === $todayKey ? 'table-primary' : '' }}" title="{{ $day['date']->format('l, F j') }}{{ $day['name'] ? ': ' . $day['name'] : '' }}">{{ $day['date']->format('j') }}<br><span class="fw-normal text-muted">{{ mb_substr($day['date']->format('D'), 0, 2) }}</span></th>
              @endforeach
              <th scope="col">Absent</th>
              <th scope="col">Tardy</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($data['rows'] as $row)
              <tr>
                <th scope="row" class="text-start text-nowrap fw-normal sticky-col">{{ $row['student']->formal_name }}</th>
                @foreach ($data['days'] as $key => $day)
                  @continue($day['type'] === 'off')
                  @php($d = $row['days'][$key])
                  @php($times = $d['in'] ? 'In ' . $d['in']->format('g:i A') . ($d['out'] ? ', out ' . $d['out']->format('g:i A') : '') : '')
                  <td class="{{ $key === $todayKey ? 'table-primary' : '' }}" @if ($times) title="{{ $times }}" @endif>
                    @if ($d['status'] === 'present')<span class="text-success" aria-label="Present. {{ $times }}">✓</span>
                    @elseif ($d['status'] === 'late')<span class="badge bg-warning text-dark" aria-label="Tardy. {{ $times }}">T</span>
                    @elseif ($d['status'] === 'absent')<span class="text-danger fw-bold" aria-label="Absent">✗</span>
                    @elseif ($day['type'] === 'holiday')<span class="text-muted" aria-label="Holiday">H</span>
                    @endif
                  </td>
                @endforeach
                <td class="fw-bold {{ $row['absent'] ? 'text-danger' : '' }}">{{ $row['absent'] }}</td>
                <td class="fw-bold">{{ $row['late'] }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>
@endif
@endsection

@push('head')
<style>
  .learner-grid .sticky-col { position: sticky; left: 0; background: #fff; z-index: 1; }
  .learner-grid thead .sticky-col { background: var(--bs-table-bg, #f8f9fa); }
  .learner-grid td, .learner-grid th { min-width: 2rem; }
</style>
@endpush
