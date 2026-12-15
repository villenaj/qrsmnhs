{{-- Validation errors for one error bag. --}}
@if ($errors->getBag($bag ?? 'default')->any())
  <div class="alert alert-danger">
    <ul class="mb-0">
      @foreach ($errors->getBag($bag ?? 'default')->all() as $message)
        <li>{{ $message }}</li>
      @endforeach
    </ul>
  </div>
@endif
