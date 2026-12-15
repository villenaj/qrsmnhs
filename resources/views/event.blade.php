@extends('layout')
@section('title', 'Events')
@section('content')
<div class="page-header d-flex flex-wrap align-items-center gap-2">
  <div class="me-auto">
    <h1>Events</h1>
    <p class="subtitle">{{ $upcoming->count() }} upcoming</p>
  </div>
  <a href="/event/eventmodify" class="btn btn-primary"><i class="fas fa-edit me-1"></i> Manage events</a>
</div>

<div class="row g-4">
  <div class="col-lg-7 col-xl-8">
    <div class="card shadow-sm">
      <div class="card-header">
        <h2 class="card-title">Upcoming events</h2>
      </div>
      @if ($upcoming->isEmpty())
        <div class="empty-state">
          <i class="fas fa-calendar"></i>No upcoming events.
          <div class="mt-2"><a href="/event/eventmodify">Add one</a></div>
        </div>
      @else
        <ul class="list-group list-group-flush">
          @foreach ($upcoming as $event)
            @php($start = \Illuminate\Support\Carbon::parse($event->start))
            @php($end = \Illuminate\Support\Carbon::parse($event->end))
            <li class="list-group-item py-3">
              <div class="d-flex gap-3">
                <div class="event-date">
                  <span class="month">{{ $start->format('M') }}</span>
                  <span class="day">{{ $start->format('j') }}</span>
                </div>
                <div class="flex-grow-1" style="min-width: 0;">
                  <div class="d-flex flex-wrap align-items-center gap-2">
                    <h3 class="h6 fw-bold text-dark mb-0 text-break">{{ $event->title }}</h3>
                    @if ($start->isPast())
                      <span class="badge bg-success">Happening now</span>
                    @elseif ($start->isToday())
                      <span class="badge bg-primary">Today</span>
                    @endif
                  </div>
                  <div class="small text-muted mt-1">
                    <span class="me-3 text-nowrap"><i class="far fa-clock me-1"></i>{{ $start->format('D, M j, g:i A') }} – {{ $start->isSameDay($end) ? $end->format('g:i A') : $end->format('D, M j, g:i A') }}</span>
                    <span class="me-3"><i class="fas fa-map-marker-alt me-1"></i>{{ $event->location }}</span>
                    <span class="text-nowrap"><i class="fas fa-users me-1"></i>{{ $event->who }}</span>
                  </div>
                  @if ($event->description)
                    <p class="mb-0 mt-2 text-break" style="white-space: pre-line;">{{ $event->description }}</p>
                  @endif
                </div>
              </div>
            </li>
          @endforeach
        </ul>
      @endif
    </div>
  </div>
  <div class="col-lg-5 col-xl-4">
    <div class="card shadow-sm">
      <div class="card-header d-flex align-items-center">
        <a class="btn btn-sm btn-link" href="?month={{ $month->copy()->subMonth()->format('Y-m') }}" aria-label="Previous month"><i class="fas fa-chevron-left"></i></a>
        <h2 class="card-title flex-grow-1 text-center">{{ $month->format('F Y') }}</h2>
        <a class="btn btn-sm btn-link" href="?month={{ $month->copy()->addMonth()->format('Y-m') }}" aria-label="Next month"><i class="fas fa-chevron-right"></i></a>
      </div>
      <div class="card-body">
        @include('event/calendar')
        <div class="calendar-legend small text-muted mt-3 d-flex flex-wrap gap-3">
          <span><span class="swatch" style="background: #f6c23e;"></span>Event</span>
          <span><span class="swatch" style="outline: 2px solid #1cc88a; outline-offset: -2px;"></span>Today</span>
          @unless ($month->isSameMonth(now()))
            <a class="ms-auto" href="/event">Back to this month</a>
          @endunless
        </div>
      </div>
    </div>
  </div>
</div>
@endsection
