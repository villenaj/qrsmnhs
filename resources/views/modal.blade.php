{{-- "Add employee" pop-up. --}}
<div class="modal fade" tabindex="-1" id="modal-1" aria-labelledby="addEmployeeLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h4 class="modal-title" id="addEmployeeLabel">Add employee</h4>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body text-start">
        @include('partials.errors', ['bag' => 'addEmployee'])
        <form method="post" action="{{ route('saveEmployee') }}" accept-charset="utf-8" id="addEmployee" enctype="multipart/form-data">
          @csrf
          <div class="row g-3">
          @foreach ($fields as $field)
            <div class="{{ $field['type'] === 'file' ? 'col-12' : 'col-md-6' }}">
              <label class="form-label" for="add-{{ $field['name'] }}">{{ $field['label'] }}</label>
              @if ($field['type'] == 'schedule')
                <select class="form-select" id="add-schedule_id" name="schedule_id">
                  <option value="">Office hours ({{ \App\Models\Schedule::officeDefault()->hoursLabel() }})</option>
                  @foreach ($schedules as $schedule)
                    <option value="{{ $schedule->id }}" @selected((string) old('schedule_id') === (string) $schedule->id)>{{ $schedule->name }} ({{ $schedule->hoursLabel() }})</option>
                  @endforeach
                </select>
              @elseif ($field['type'] == 'select')
                <select class="form-select" id="add-{{ $field['name'] }}" name="{{ $field['name'] }}" @if (!empty($field['required'])) required @endif>
                  @foreach ($field['options'] as $option)
                    <option value="{{ $option }}" @selected(old($field['name']) === $option)>{{ $option }}</option>
                  @endforeach
                </select>
              @else
                <input class="form-control" id="add-{{ $field['name'] }}" type="{{ $field['type'] }}" name="{{ $field['name'] }}"
                  @if ($field['type'] !== 'file') value="{{ old($field['name']) }}" @endif
                  @if (!empty($field['required'])) required @endif
                  @foreach (['minlength', 'maxlength', 'min', 'max', 'inputmode', 'accept'] as $attr)
                    @isset($field[$attr]) {{ $attr }}="{{ $field[$attr] }}" @endisset
                  @endforeach
                >
              @endif
            </div>
          @endforeach
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-primary" type="submit" form="addEmployee"><i class="fas fa-plus me-1"></i> Add employee</button>
      </div>
    </div>
  </div>
</div>
