{{-- Fields of the add / edit learner form. $student is null when adding; $key makes the ids unique. --}}
@php($useOld = (string) old('editing') === (string) ($student?->id ?? 'new'))
@php($val = fn ($field) => $useOld ? old($field) : $student?->$field)
<input type="hidden" name="editing" value="{{ $student?->id ?? 'new' }}">
<div class="row g-3">
  <div class="col-md-4">
    <label class="form-label" for="lrn{{ $key }}">LRN</label>
    <input class="form-control" id="lrn{{ $key }}" name="lrn" value="{{ $val('lrn') }}" required pattern="\d{12}" maxlength="12" inputmode="numeric" title="12 digits">
  </div>
  <div class="col-md-4">
    <label class="form-label" for="grade{{ $key }}">Grade</label>
    <select class="form-select" id="grade{{ $key }}" name="grade_level" required>
      @foreach (range(7, 12) as $g)<option value="{{ $g }}" @selected((int) $val('grade_level') === $g)>Grade {{ $g }}</option>@endforeach
    </select>
  </div>
  <div class="col-md-4">
    <label class="form-label" for="section{{ $key }}">Section</label>
    <input class="form-control" id="section{{ $key }}" name="section" value="{{ $val('section') }}" required maxlength="50">
  </div>
  <div class="col-md-4">
    <label class="form-label" for="firstname{{ $key }}">First name</label>
    <input class="form-control" id="firstname{{ $key }}" name="firstname" value="{{ $val('firstname') }}" required>
  </div>
  <div class="col-md-4">
    <label class="form-label" for="middlename{{ $key }}">Middle name</label>
    <input class="form-control" id="middlename{{ $key }}" name="middlename" value="{{ $val('middlename') }}">
  </div>
  <div class="col-md-4">
    <label class="form-label" for="lastname{{ $key }}">Last name</label>
    <input class="form-control" id="lastname{{ $key }}" name="lastname" value="{{ $val('lastname') }}" required>
  </div>
  <div class="col-md-4">
    <label class="form-label" for="sex{{ $key }}">Sex</label>
    <select class="form-select" id="sex{{ $key }}" name="sex">
      <option value="">—</option>
      <option value="M" @selected($val('sex') === 'M')>Male</option>
      <option value="F" @selected($val('sex') === 'F')>Female</option>
    </select>
  </div>
  <div class="col-md-8">
    <label class="form-label" for="adviser{{ $key }}">Adviser</label>
    <select class="form-select" id="adviser{{ $key }}" name="adviser_idemp">
      <option value="">—</option>
      @foreach ($advisers as $adviser)<option value="{{ $adviser->id }}" @selected((string) $val('adviser_idemp') === (string) $adviser->id)>{{ $adviser->lastname }}, {{ $adviser->firstname }}</option>@endforeach
    </select>
  </div>
  <div class="col-12">
    <label class="form-label" for="email{{ $key }}">Learner's email <span class="text-muted small">(optional, for their own login)</span></label>
    <input class="form-control" type="email" id="email{{ $key }}" name="email" value="{{ $val('email') }}">
  </div>
  <div class="col-12"><hr class="my-1"><div class="small fw-bold text-muted">Parent or guardian</div></div>
  <div class="col-md-6">
    <label class="form-label" for="gname{{ $key }}">Name</label>
    <input class="form-control" id="gname{{ $key }}" name="guardian_name" value="{{ $val('guardian_name') }}">
  </div>
  <div class="col-md-6">
    <label class="form-label" for="gphone{{ $key }}">Phone</label>
    <input class="form-control" id="gphone{{ $key }}" name="guardian_phone" value="{{ $val('guardian_phone') }}" inputmode="tel">
  </div>
  <div class="col-12">
    <label class="form-label" for="gemail{{ $key }}">Email</label>
    <input class="form-control" type="email" id="gemail{{ $key }}" name="guardian_email" value="{{ $val('guardian_email') }}" aria-describedby="gemailHelp{{ $key }}">
    <div class="form-text" id="gemailHelp{{ $key }}">The parent signs up with this email to see attendance and get a notification on their phone when the learner arrives or leaves.</div>
  </div>
  <div class="col-12">
    <label class="form-label" for="image{{ $key }}">Photo <span class="text-muted small">(shown to the guard when the card is scanned)</span></label>
    <input class="form-control" type="file" id="image{{ $key }}" name="image" accept="image/*">
  </div>
</div>
