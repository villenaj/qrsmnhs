@extends('layout')
@section('title', 'Holidays')
@section('content')
<div class="page-header d-flex flex-wrap align-items-end gap-2">
  <div class="me-auto">
    <h1>Holidays and suspensions</h1>
    <p class="subtitle">Nobody is marked absent on these days. Add class or work suspensions here too, even for half a day.</p>
  </div>
  <div class="btn-group">
    <a class="btn btn-outline-secondary" href="?year={{ $year - 1 }}"><i class="fas fa-chevron-left me-1"></i> {{ $year - 1 }}</a>
    <a class="btn btn-outline-secondary" href="?year={{ $year + 1 }}">{{ $year + 1 }} <i class="fas fa-chevron-right ms-1"></i></a>
  </div>
</div>
@include('partials.flash')

<div class="row g-4">
  <div class="col-lg-5">
    <div class="card shadow-sm">
      <div class="card-header"><h2 class="card-title">Add</h2></div>
      <div class="card-body">
        <form method="POST" action="{{ route('holidays.store') }}" class="row g-3">
          @csrf
          <div class="col-12">
            <label class="form-label" for="h-name">Name</label>
            <input class="form-control" id="h-name" name="name" required maxlength="150" value="{{ old('name') }}" placeholder="e.g. Rizal Day, or Classes suspended (typhoon)">
          </div>
          <div class="col-6">
            <label class="form-label" for="h-date">Date</label>
            <input class="form-control" type="date" id="h-date" name="date" required value="{{ old('date') }}">
          </div>
          <div class="col-6">
            <label class="form-label" for="h-end">Until <span class="text-muted">(optional)</span></label>
            <input class="form-control" type="date" id="h-end" name="end_date" value="{{ old('end_date') }}">
          </div>
          <div class="col-12">
            <label class="form-label" for="h-half">Part of the day</label>
            <select class="form-select" id="h-half" name="half">
              <option value="">Whole day</option>
              <option value="am" @selected(old('half') === 'am')>Morning only</option>
              <option value="pm" @selected(old('half') === 'pm')>Afternoon only</option>
            </select>
          </div>
          <div class="col-12"><button class="btn btn-primary" type="submit"><i class="fas fa-plus me-1"></i> Add</button></div>
        </form>
      </div>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="card shadow-sm">
      <div class="card-header"><h2 class="card-title">{{ $year }}</h2></div>
      @if ($holidays->isEmpty() && $fromEnv->isEmpty())
        <div class="empty-state"><i class="fas fa-umbrella-beach"></i>None added for {{ $year }} yet.</div>
      @else
        <ul class="list-group list-group-flush">
          @foreach ($holidays as $holiday)
            <li class="list-group-item d-flex align-items-center gap-3">
              <div class="event-date"><span class="month">{{ $holiday->date->format('M') }}</span><span class="day">{{ $holiday->date->format('j') }}</span></div>
              <div class="me-auto">
                <div class="fw-bold text-dark">{{ $holiday->name }}</div>
                <div class="small text-muted">{{ $holiday->date->format('l') }}{{ $holiday->half ? ' · ' . ($holiday->half === 'am' ? 'morning only' : 'afternoon only') : '' }}</div>
              </div>
              <form method="POST" action="{{ route('holidays.destroy', $holiday->id) }}" onsubmit="return confirm('Remove {{ addslashes($holiday->name) }}?')">
                @csrf
                @method('DELETE')
                <button class="btn btn-sm btn-outline-danger" type="submit" aria-label="Remove {{ $holiday->name }}"><i class="fas fa-trash"></i></button>
              </form>
            </li>
          @endforeach
          @foreach ($fromEnv as $date)
            <li class="list-group-item small text-muted">{{ \Carbon\Carbon::parse($date)->format('M j, Y') }}: set on the server (ATTENDANCE_HOLIDAYS)</li>
          @endforeach
        </ul>
      @endif
    </div>
  </div>
</div>
@endsection
