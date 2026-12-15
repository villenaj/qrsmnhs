{{-- Edit and delete pop-ups for one event. --}}
@php($useOld = (string) old('editing') === (string) $event->id)
@php($start = \Illuminate\Support\Carbon::parse($event->start))
@php($end = \Illuminate\Support\Carbon::parse($event->end))
@php($val = fn ($field, $current) => $useOld ? old($field) : $current)

<div class="modal fade text-start" role="dialog" tabindex="-1" id="edit{{ $event->id }}" aria-labelledby="editEventLabel{{ $event->id }}">
  <div class="modal-dialog modal-dialog-scrollable" role="document">
    <div class="modal-content">
      <form method="POST" action="{{ route('event.update', $event->id) }}">
        @csrf
        @method('PATCH')
        <div class="modal-header">
          <h4 class="modal-title" id="editEventLabel{{ $event->id }}">Edit Event</h4>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          @if ($useOld)
            @include('partials.errors', ['bag' => 'editEvent'])
          @endif
          <div class="mb-3">
            <label class="form-label" for="title{{ $event->id }}">Title</label>
            <input class="form-control" id="title{{ $event->id }}" name="title" value="{{ $val('title', $event->title) }}" required>
          </div>
          <div class="mb-3">
            <label class="form-label" for="description{{ $event->id }}">Description</label>
            <textarea class="form-control" id="description{{ $event->id }}" name="description" rows="3" required>{{ $val('description', $event->description) }}</textarea>
          </div>
          <div class="mb-3">
            <label class="form-label" for="who{{ $event->id }}">Who</label>
            <select class="form-select" id="who{{ $event->id }}" name="who" required>
              @foreach ($audiences as $audience)
                <option value="{{ $audience }}" @selected($val('who', $event->who) === $audience)>{{ $audience }}</option>
              @endforeach
            </select>
          </div>
          <div class="row">
            <div class="col mb-3">
              <label class="form-label" for="startdate{{ $event->id }}">Start date</label>
              <input class="form-control" type="date" id="startdate{{ $event->id }}" name="startdate" value="{{ $val('startdate', $start->format('Y-m-d')) }}" required>
            </div>
            <div class="col mb-3">
              <label class="form-label" for="starttime{{ $event->id }}">Start time</label>
              <input class="form-control" type="time" id="starttime{{ $event->id }}" name="starttime" value="{{ $val('starttime', $start->format('H:i')) }}" required>
            </div>
          </div>
          <div class="row">
            <div class="col mb-3">
              <label class="form-label" for="enddate{{ $event->id }}">End date</label>
              <input class="form-control" type="date" id="enddate{{ $event->id }}" name="enddate" value="{{ $val('enddate', $end->format('Y-m-d')) }}" required>
            </div>
            <div class="col mb-3">
              <label class="form-label" for="endtime{{ $event->id }}">End time</label>
              <input class="form-control" type="time" id="endtime{{ $event->id }}" name="endtime" value="{{ $val('endtime', $end->format('H:i')) }}" required>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="location{{ $event->id }}">Location</label>
            <input class="form-control" id="location{{ $event->id }}" name="location" value="{{ $val('location', $event->location) }}" required>
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-light" type="button" data-bs-dismiss="modal">Close</button>
          <button class="btn btn-success" type="submit"><i class="fa fa-check-square-o"></i> Update</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal fade" id="delete{{ $event->id }}" tabindex="-1" aria-labelledby="deleteEventLabel{{ $event->id }}">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="POST" action="{{ route('event.delete', $event->id) }}">
        @csrf
        @method('DELETE')
        <div class="modal-header">
          <h5 class="modal-title" id="deleteEventLabel{{ $event->id }}">Remove Event</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <p class="text-center">Are you sure you want to remove</p>
          <h5 class="text-center">{{ $event->title }}?</h5>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><i class="fa fa-times"></i> Cancel</button>
          <button type="submit" class="btn btn-danger"><i class="fa fa-trash"></i> Delete</button>
        </div>
      </form>
    </div>
  </div>
</div>
