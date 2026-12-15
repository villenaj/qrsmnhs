@extends('layout')
@section('title', 'Manage events')
@section('content')
<div class="page-header d-flex flex-wrap align-items-center gap-2">
  <div class="me-auto">
    <nav aria-label="breadcrumb"><ol class="breadcrumb small mb-1"><li class="breadcrumb-item"><a href="/event">Events</a></li><li class="breadcrumb-item active" aria-current="page">Manage</li></ol></nav>
    <h1>Manage events</h1>
  </div>
  <button type="button" data-bs-toggle="modal" data-bs-target="#modal-1" class="btn btn-primary"><i class="fas fa-plus me-1"></i> Add event</button>
</div>

@if (session('message'))
  <div class="alert alert-success alert-dismissible fade show">
    {{ session('message') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
@endif

<div class="card shadow-sm">
  <div class="card-body">
    <table class="table table-striped w-100" id="eventTable">
      <thead>
        <tr>
          <th data-priority="1">Title</th>
          <th data-priority="3">When</th>
          <th data-priority="5">Who</th>
          <th data-priority="4">Location</th>
          <th data-priority="6">Description</th>
          <th data-priority="2" class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($events as $event)
          @php($start = \Illuminate\Support\Carbon::parse($event->start))
          @php($end = \Illuminate\Support\Carbon::parse($event->end))
          <tr @class(['text-muted' => $end->isPast()])>
            <td>
              {{ $event->title }}
              @if ($end->isPast())<span class="badge bg-light text-muted border ms-1">Past</span>@endif
            </td>
            <td class="text-nowrap" data-order="{{ $start->format('Y-m-d H:i') }}">
              {{ $start->format('M j, Y') }}<br>
              <span class="small text-muted">{{ $start->format('g:i A') }} – {{ $start->isSameDay($end) ? $end->format('g:i A') : $end->format('M j, g:i A') }}</span>
            </td>
            <td>{{ $event->who }}</td>
            <td>{{ $event->location }}</td>
            <td class="small text-break">{{ Str::limit($event->description, 120) }}</td>
            <td class="actions text-end">
              <button class="btn btn-sm btn-success" type="button" data-bs-target="#edit{{ $event->id }}" data-bs-toggle="modal" title="Edit" aria-label="Edit {{ $event->title }}"><i class="fas fa-edit"></i></button>
              <button class="btn btn-sm btn-danger" type="button" data-bs-target="#delete{{ $event->id }}" data-bs-toggle="modal" title="Remove" aria-label="Remove {{ $event->title }}"><i class="fas fa-trash"></i></button>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</div>

@foreach ($events as $event)
  @include('event/eventaction')
@endforeach
@include('event/eventadd')
@endsection

@push('scripts')
<script>
  $('#eventTable').DataTable({
    order: [],
    columnDefs: [{ targets: -1, orderable: false, searchable: false }],
    language: { emptyTable: 'No events yet. Use Add event to create one.' },
  });

  // After a failed save, reopen the form that was being filled in.
  @if ($errors->addEvent->any())
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-1')).show();
  @elseif ($errors->editEvent->any() && old('editing'))
    bootstrap.Modal.getOrCreateInstance(document.getElementById('edit{{ old('editing') }}')).show();
  @endif
</script>
@endpush
