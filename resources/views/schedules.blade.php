@extends('layout')
@section('title', 'Schedules')
@section('content')
@php
  $dayNames = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
@endphp
<div class="page-header d-flex flex-wrap align-items-center gap-2">
  <div class="me-auto">
    <h1>Schedules</h1>
    <p class="subtitle">Working hours used for late, undertime and absences. Choose each employee's schedule on the Employees page.</p>
  </div>
  <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#schedule-new"><i class="fas fa-plus me-1"></i> Add schedule</button>
</div>
@include('partials.flash')
@include('partials.errors', ['bag' => 'addSchedule'])
@include('partials.errors', ['bag' => 'editSchedule'])

<div class="card shadow-sm">
  <ul class="list-group list-group-flush">
    <li class="list-group-item py-3">
      <div class="fw-bold text-dark">{{ $default->name }} <span class="badge bg-light text-muted border">default</span></div>
      <div class="small text-muted">{{ $default->hoursLabel() }}@if ($default->rulesLabel()) ({{ $default->rulesLabel() }})@endif · {{ $default->workdaysLabel() }} · for everyone without a schedule. Set on the server (ATTENDANCE_AM_IN and the others).</div>
    </li>
    @foreach ($schedules as $schedule)
      <li class="list-group-item py-3 d-flex flex-wrap align-items-center gap-2">
        <div class="me-auto">
          <div class="fw-bold text-dark">{{ $schedule->name }} <span class="badge bg-light text-muted border">{{ $schedule->isStraight() ? 'one shift' : 'morning + afternoon' }}</span></div>
          <div class="small text-muted">{{ $schedule->hoursLabel() }}@if ($schedule->rulesLabel()) ({{ $schedule->rulesLabel() }})@endif · {{ $schedule->workdaysLabel() }} · {{ $schedule->employees_count }} {{ Str::plural('employee', $schedule->employees_count) }}</div>
        </div>
        <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#schedule-{{ $schedule->id }}"><i class="fas fa-edit"></i><span class="visually-hidden">Edit {{ $schedule->name }}</span></button>
        <form method="POST" action="{{ route('schedules.destroy', $schedule->id) }}" onsubmit="return confirm('Remove this schedule?')">
          @csrf
          @method('DELETE')
          <button class="btn btn-sm btn-outline-danger" type="submit"><i class="fas fa-trash"></i><span class="visually-hidden">Remove {{ $schedule->name }}</span></button>
        </form>
      </li>
    @endforeach
  </ul>
</div>

@foreach (array_merge([null], $schedules->all()) as $schedule)
  @php
    $id = $schedule ? 'schedule-' . $schedule->id : 'schedule-new';
    $useOld = $schedule ? (string) old('editing') === (string) $schedule->id : !old('editing') && $errors->addSchedule->any();
    $v = fn ($field, $default = null) => $useOld ? old($field, $default) : ($schedule?->$field ?? $default);
    $type = $v('type', 'split');
    $days = $useOld ? array_map('intval', (array) old('workdays', [])) : ($schedule ? $schedule->workdayNumbers() : [1, 2, 3, 4, 5]);
  @endphp
  <div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}-label" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
      <form class="modal-content schedule-form" method="POST" action="{{ $schedule ? route('schedules.update', $schedule->id) : route('schedules.store') }}">
        @csrf
        @if ($schedule) @method('PATCH') @endif
        <div class="modal-header">
          <h5 class="modal-title" id="{{ $id }}-label">{{ $schedule ? 'Edit ' . $schedule->name : 'Add schedule' }}</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label" for="{{ $id }}-name">Name</label>
              <input class="form-control" id="{{ $id }}-name" name="name" required maxlength="100" value="{{ $v('name') }}" placeholder="e.g. Security guards (night)">
            </div>
            <div class="col-12">
              <span class="form-label d-block">Kind</span>
              <div class="form-check form-check-inline">
                <input class="form-check-input" type="radio" name="type" id="{{ $id }}-split" value="split" @checked($type === 'split')>
                <label class="form-check-label" for="{{ $id }}-split">Morning + afternoon</label>
              </div>
              <div class="form-check form-check-inline">
                <input class="form-check-input" type="radio" name="type" id="{{ $id }}-straight" value="straight" @checked($type === 'straight')>
                <label class="form-check-label" for="{{ $id }}-straight">One shift (time in / time out)</label>
              </div>
            </div>
            @foreach (['am_in' => 'Morning in', 'am_out' => 'Morning out', 'pm_in' => 'Afternoon in', 'pm_out' => 'Afternoon out'] as $field => $label)
              <div class="col-6" data-kind="split"><label class="form-label" for="{{ $id }}-{{ $field }}">{{ $label }}</label><input class="form-control" type="time" id="{{ $id }}-{{ $field }}" name="{{ $field }}" value="{{ $v($field) }}"></div>
            @endforeach
            <div class="col-6" data-kind="straight"><label class="form-label" for="{{ $id }}-start">Shift starts</label><input class="form-control" type="time" id="{{ $id }}-start" name="shift_start" value="{{ $v('shift_start') }}"></div>
            <div class="col-6" data-kind="straight"><label class="form-label" for="{{ $id }}-end">Shift ends</label><input class="form-control" type="time" id="{{ $id }}-end" name="shift_end" value="{{ $v('shift_end') }}">
              <div class="form-text">Earlier than the start means the next day (night shift).</div></div>
            <div class="col-6">
              <label class="form-label" for="{{ $id }}-grace">Grace period (minutes)</label>
              <input class="form-control" type="number" min="0" max="60" id="{{ $id }}-grace" name="grace_minutes" value="{{ $v('grace_minutes', 0) }}">
              <div class="form-text">Arriving within this isn't late. Beyond it, lateness counts from the start.</div>
            </div>
            <div class="col-6">
              <label class="form-label" for="{{ $id }}-flex">Flexible: latest time in</label>
              <input class="form-control" type="time" id="{{ $id }}-flex" name="flex_until" value="{{ $v('flex_until') }}">
              <div class="form-text">Optional. Staff may arrive any time from the start until this, and work the full hours. Leave empty for fixed hours.</div>
            </div>
            <div class="col-12">
              <span class="form-label d-block">Working days</span>
              @foreach ($dayNames as $n => $name)
                <div class="form-check form-check-inline">
                  <input class="form-check-input" type="checkbox" name="workdays[]" id="{{ $id }}-d{{ $n }}" value="{{ $n }}" @checked(in_array($n, $days, true))>
                  <label class="form-check-label" for="{{ $id }}-d{{ $n }}">{{ $name }}</label>
                </div>
              @endforeach
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Save</button>
        </div>
      </form>
    </div>
  </div>
@endforeach
@endsection

@push('scripts')
<script>
  // Show only the time fields for the chosen kind of schedule.
  document.querySelectorAll('.schedule-form').forEach(function (form) {
    function sync() {
      const kind = form.querySelector('[name=type]:checked').value;
      form.querySelectorAll('[data-kind]').forEach(function (el) { el.hidden = el.dataset.kind !== kind; });
    }
    form.addEventListener('change', sync);
    sync();
  });
  @if ($errors->addSchedule->any())
    bootstrap.Modal.getOrCreateInstance(document.getElementById('schedule-new')).show();
  @elseif ($errors->editSchedule->any() && old('editing'))
    bootstrap.Modal.getOrCreateInstance(document.getElementById('schedule-{{ old('editing') }}')).show();
  @endif
</script>
@endpush
