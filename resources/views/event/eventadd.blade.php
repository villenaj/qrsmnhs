{{-- "Add event" pop-up. --}}
<div class="modal fade" role="dialog" tabindex="-1" id="modal-1" aria-labelledby="addEventLabel">
  <div class="modal-dialog modal-dialog-scrollable" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h4 class="modal-title" id="addEventLabel">Add Event</h4>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body text-start">
        @include('partials.errors', ['bag' => 'addEvent'])
        <form method="post" action="{{ route('saveEvent') }}" accept-charset="utf-8" id="addEvent">
          @csrf
          @foreach ($fields as $field)
            <div class="mb-3">
              <label class="form-label" for="add-{{ $field['name'] }}">{{ $field['label'] }}</label>
              @if ($field['type'] == 'select')
                <select class="form-select" name="{{ $field['name'] }}" id="add-{{ $field['name'] }}" required>
                  @foreach ($field['options'] as $option)
                    <option value="{{ $option }}" @selected(old($field['name']) === $option)>{{ $option }}</option>
                  @endforeach
                </select>
              @else
                <input type="{{ $field['type'] }}" class="form-control" name="{{ $field['name'] }}" id="add-{{ $field['name'] }}"
                  value="{{ old($field['name']) }}" required @isset($field['min']) min="{{ $field['min'] }}" @endisset>
              @endif
            </div>
          @endforeach
        </form>
      </div>
      <div class="modal-footer">
        <button class="btn btn-light" type="button" data-bs-dismiss="modal">Close</button>
        <button class="btn btn-primary" type="submit" form="addEvent">Add</button>
      </div>
    </div>
  </div>
</div>
