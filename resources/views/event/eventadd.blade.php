{{-- "Add event" pop-up. --}}
<div class="modal fade" tabindex="-1" id="modal-1" aria-labelledby="addEventLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
    <div class="modal-content">
      <div class="modal-header">
        <h4 class="modal-title" id="addEventLabel">Add event</h4>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        @include('partials.errors', ['bag' => 'addEvent'])
        <form method="post" action="{{ route('saveEvent') }}" accept-charset="utf-8" id="addEvent">
          @csrf
          <div class="row g-3">
            @foreach ($fields as $field)
              <div class="{{ in_array($field['type'], ['date', 'time']) ? 'col-6' : 'col-12' }}">
                <label class="form-label" for="add-{{ $field['name'] }}">{{ $field['label'] }}</label>
                @if ($field['type'] == 'select')
                  <select class="form-select" name="{{ $field['name'] }}" id="add-{{ $field['name'] }}" required>
                    @foreach ($field['options'] as $option)
                      <option value="{{ $option }}" @selected(old($field['name']) === $option)>{{ $option }}</option>
                    @endforeach
                  </select>
                @elseif ($field['type'] == 'textarea')
                  <textarea class="form-control" name="{{ $field['name'] }}" id="add-{{ $field['name'] }}" rows="3" maxlength="2000" required>{{ old($field['name']) }}</textarea>
                @else
                  <input type="{{ $field['type'] }}" class="form-control" name="{{ $field['name'] }}" id="add-{{ $field['name'] }}"
                    value="{{ old($field['name']) }}" required @isset($field['min']) min="{{ $field['min'] }}" @endisset>
                @endif
              </div>
            @endforeach
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-primary" type="submit" form="addEvent"><i class="fas fa-plus me-1"></i> Add event</button>
      </div>
    </div>
  </div>
</div>
