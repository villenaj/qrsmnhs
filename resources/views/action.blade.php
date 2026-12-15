{{-- Edit and delete pop-ups for one employee. --}}
@php($useOld = (string) old('editing') === (string) $employee->id)
@php($val = fn ($field) => $useOld ? old($field) : $employee->$field)

<!-- Edit Modal -->
<div class="modal fade text-start" id="edit{{ $employee->id }}" tabindex="-1" aria-labelledby="editLabel{{ $employee->id }}" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
    <div class="modal-content">
      <form method="POST" action="{{ route('employee.update', $employee->id) }}" enctype="multipart/form-data">
        @csrf
        @method('PATCH')
        <div class="modal-header">
          <h5 class="modal-title" id="editLabel{{ $employee->id }}">Edit {{ $employee->firstname }} {{ $employee->lastname }}</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          @if ($useOld)
            @include('partials.errors', ['bag' => 'editEmployee'])
          @endif
          <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label" for="id{{ $employee->id }}">ID Number</label>
            <input class="form-control" id="id{{ $employee->id }}" name="id" value="{{ $val('id') }}" required minlength="7" maxlength="7" inputmode="numeric">
          </div>
          <div class="col-md-6">
            <label class="form-label" for="firstname{{ $employee->id }}">First name</label>
            <input class="form-control" id="firstname{{ $employee->id }}" name="firstname" value="{{ $val('firstname') }}" required>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="middlename{{ $employee->id }}">Middle name</label>
            <input class="form-control" id="middlename{{ $employee->id }}" name="middlename" value="{{ $val('middlename') }}">
          </div>
          <div class="col-md-6">
            <label class="form-label" for="lastname{{ $employee->id }}">Last name</label>
            <input class="form-control" id="lastname{{ $employee->id }}" name="lastname" value="{{ $val('lastname') }}" required>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="age{{ $employee->id }}">Age</label>
            <input class="form-control" type="number" id="age{{ $employee->id }}" name="age" value="{{ $val('age') }}" required min="18" max="70">
          </div>
          <div class="col-md-6">
            <label class="form-label" for="position{{ $employee->id }}">Position</label>
            <select class="form-select" id="position{{ $employee->id }}" name="position" required>
              @foreach ($positions as $position)
                <option value="{{ $position }}" @selected($val('position') === $position)>{{ $position }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="birthday{{ $employee->id }}">Birthday</label>
            <input class="form-control" type="date" id="birthday{{ $employee->id }}" name="birthday" value="{{ $useOld ? old('birthday') : \Illuminate\Support\Carbon::parse($employee->birthday)->format('Y-m-d') }}" required>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="startdate{{ $employee->id }}">Start date</label>
            <input class="form-control" type="date" id="startdate{{ $employee->id }}" name="startdate" value="{{ $useOld ? old('startdate') : \Illuminate\Support\Carbon::parse($employee->startdate)->format('Y-m-d') }}" required>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="email{{ $employee->id }}">Email</label>
            <input class="form-control" type="email" id="email{{ $employee->id }}" name="email" value="{{ $val('email') }}" required>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="phone{{ $employee->id }}">Phone</label>
            <input class="form-control" type="tel" id="phone{{ $employee->id }}" name="phone" value="{{ $val('phone') }}" required minlength="11" maxlength="11" inputmode="numeric">
          </div>
          <div class="col-md-6">
            <label class="form-label" for="schedule{{ $employee->id }}">Schedule</label>
            <select class="form-select" id="schedule{{ $employee->id }}" name="schedule_id">
              <option value="">Office hours ({{ \App\Models\Schedule::officeDefault()->hoursLabel() }})</option>
              @foreach ($schedules as $schedule)
                <option value="{{ $schedule->id }}" @selected((string) $val('schedule_id') === (string) $schedule->id)>{{ $schedule->name }} ({{ $schedule->hoursLabel() }})</option>
              @endforeach
            </select>
          </div>
          <div class="col-12">
            <label class="form-label" for="image{{ $employee->id }}">Photo</label>
            @if ($employee->photo_url)
              <div class="text-center mb-2">
                <img width="100" height="100" style="object-fit: cover;" class="rounded" src="{{ $employee->photo_url }}" alt="">
              </div>
            @endif
            <input class="form-control" type="file" id="image{{ $employee->id }}" name="image" accept="image/*">
            <div class="form-text">Leave empty to keep the current photo.</div>
          </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success"><i class="fas fa-check me-1"></i> Save changes</button>
        </div>
      </form>
    </div>
  </div>
</div>

@if ($employee->active)
<!-- Lost card / leaving -->
<div class="modal fade" id="more{{ $employee->id }}" tabindex="-1" aria-labelledby="moreLabel{{ $employee->id }}" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="moreLabel{{ $employee->id }}">{{ $employee->firstname }} {{ $employee->lastname }}</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <h6 class="fw-bold text-dark">Lost or damaged QR card</h6>
        <p class="small">Prints a new card. The old card stops working straight away; nobody else's card changes. (Card {{ max(1, (int) $employee->card_version) }} now.)</p>
        <form method="POST" action="{{ route('employee.replaceCard', $employee->id) }}" target="_blank" class="mb-4">
          @csrf
          <button type="submit" class="btn btn-outline-primary" onclick="setTimeout(() => location.reload(), 500)"><i class="fas fa-qrcode me-1"></i> Replace card</button>
        </form>
        <h6 class="fw-bold text-dark">Leaving the school</h6>
        <p class="small">Deactivating keeps all of their attendance records. They can no longer scan in or sign in, and you can reactivate them later.</p>
        <form method="POST" action="{{ route('employee.deactivate', $employee->id) }}">
          @csrf
          <button type="submit" class="btn btn-danger"><i class="fas fa-user-slash me-1"></i> Deactivate</button>
        </form>
      </div>
    </div>
  </div>
</div>
@else
<!-- Delete permanently -->
<div class="modal fade" id="delete{{ $employee->id }}" tabindex="-1" aria-labelledby="deleteLabel{{ $employee->id }}" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form method="POST" action="{{ route('employee.delete', $employee->id) }}">
        @csrf
        @method('DELETE')
        <div class="modal-header">
          <h5 class="modal-title" id="deleteLabel{{ $employee->id }}">Delete permanently?</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <p>Only for someone added by mistake: <strong>{{ $employee->firstname }} {{ $employee->lastname }}</strong> and their login are removed for good.</p>
          <p class="small text-muted mb-0">If they have any attendance or leave, deleting is refused, because those records must be kept.</p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-danger"><i class="fas fa-trash me-1"></i> Delete permanently</button>
        </div>
      </form>
    </div>
  </div>
</div>
@endif
