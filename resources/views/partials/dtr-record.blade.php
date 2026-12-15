{{--
  One employee's DTR for a month.
  $mode: 'staff' (DTR page: corrections, leave, verifying), 'self' (an employee's own), or $printable.
--}}
@php
  $mode = $printable ? 'print' : ($mode ?? 'staff');
  $e = $record['employee'];
  $t = $record['totals'];
  $s = $record['schedule'];
  $signoff = $record['signoff'];
  $monthKey = $record['month']->format('Y-m');
  $monthOver = $record['month']->copy()->endOfMonth()->isPast();
  $locked = (bool) $signoff?->verified_at;
  // Staff can't change or verify their own DTR.
  $own = $mode === 'staff' && \App\Http\Controllers\Controller::isOwnDtr(auth()->user(), $e->id);
  $canEdit = $mode === 'staff' && !$own;
  $straight = $s->isStraight();
  $hm = fn ($minutes) => $minutes ? intdiv($minutes, 60) . 'h ' . str_pad($minutes % 60, 2, '0', STR_PAD_LEFT) . 'm' : '';
  $days = fn ($n) => rtrim(rtrim(number_format($n, 1), '0'), '.');
  // 12-hour times without AM/PM: the column says which half of the day it is.
  $time = fn ($c) => $c ? $c->format('g:i') : '';
  $timeOut = fn ($c, $date) => $c ? $c->format('g:i A') . ($c->isSameDay($date) ? '' : ' +1d') : '';
@endphp

<div class="d-flex flex-wrap align-items-start gap-3 mb-3">
  <div class="d-flex align-items-center me-auto">
    @include('partials.avatar', ['employee' => $e, 'size' => 44])
    <div>
      <div class="fw-bold text-dark">{{ $e->firstname }} {{ $e->lastname }} @unless ($e->active)<span class="badge bg-secondary">Inactive</span>@endunless</div>
      <div class="small text-muted">{{ $e->position }} · ID {{ $e->id }}</div>
    </div>
  </div>
  <div class="text-sm-end">
    <div class="fw-bold text-dark">{{ $record['month']->format('F Y') }}</div>
    <div class="small text-muted">{{ $s->name }}: {{ $s->hoursLabel() }}, {{ $s->workdaysLabel() }}@if ($s->rulesLabel()) ({{ $s->rulesLabel() }})@endif</div>
  </div>
  @if ($mode === 'staff')
    <a class="btn btn-outline-primary btn-sm align-self-center" target="_blank" href="{{ route('dtr.print', ['id' => $e->id, 'month' => $monthKey]) }}"><i class="fas fa-print me-1"></i> Print</a>
  @elseif ($mode === 'self')
    <a class="btn btn-outline-primary btn-sm align-self-center" target="_blank" href="{{ route('my.dtr.print', ['month' => $monthKey]) }}"><i class="fas fa-print me-1"></i> Print</a>
  @endif
</div>

{{-- Sign-off --}}
@unless ($mode === 'print')
  <div class="d-flex flex-wrap align-items-center gap-2 mb-3 small">
    <span class="badge {{ $signoff?->certified_at ? 'bg-success' : 'bg-light text-muted border' }}">
      <i class="fas {{ $signoff?->certified_at ? 'fa-check' : 'fa-hourglass-half' }} me-1"></i>
      {{ $signoff?->certified_at ? 'Certified by employee ' . $signoff->certified_at->format('M j') : 'Not certified by employee' }}
    </span>
    <span class="badge {{ $locked ? 'bg-success' : 'bg-light text-muted border' }}">
      <i class="fas {{ $locked ? 'fa-lock' : 'fa-lock-open' }} me-1"></i>
      {{ $locked ? 'Verified by ' . $signoff->verified_by . ' ' . $signoff->verified_at->format('M j') : 'Not verified' }}
    </span>
    @if ($canEdit && $monthOver)
      @if ($locked)
        <button type="button" class="btn btn-sm btn-link" data-bs-toggle="modal" data-bs-target="#unverifyModal">Reopen for changes</button>
      @else
        <form method="POST" action="{{ route('dtr.verify', $e->id) }}" class="d-inline">
          @csrf
          <input type="hidden" name="month" value="{{ $monthKey }}">
          <button class="btn btn-sm btn-success" type="submit"><i class="fas fa-check-double me-1"></i> Verify month</button>
        </form>
      @endif
    @elseif ($mode === 'self' && $monthOver && !$signoff?->certified_at)
      <form method="POST" action="{{ route('my.dtr.certify') }}" class="d-inline">
        @csrf
        <input type="hidden" name="month" value="{{ $monthKey }}">
        <button class="btn btn-sm btn-success" type="submit" onclick="return confirm('Certify that this record is true and correct?')"><i class="fas fa-signature me-1"></i> Certify my DTR</button>
      </form>
    @endif
    @if ($mode === 'staff' && $record['offline_to_check'])
      <span class="badge bg-warning text-dark"><i class="fas fa-exclamation-triangle me-1"></i>{{ $record['offline_to_check'] }} offline {{ Str::plural('scan', $record['offline_to_check']) }} to check</span>
    @endif
  </div>
  @if ($own)
    <p class="small text-muted mb-3"><i class="fas fa-info-circle me-1"></i>This is your own DTR. Another timekeeper or an administrator makes corrections and verifies it.</p>
  @endif
@endunless

<div class="dtr-stats mb-3">
  <div><span class="label">Days present</span><span class="value">{{ $days($t['present']) }}</span></div>
  <div><span class="label">Absences</span><span class="value">{{ $days($t['absent']) }}</span></div>
  <div><span class="label">Leave / OB</span><span class="value">{{ $days($t['leave']) }}</span></div>
  <div><span class="label">Times late</span><span class="value">{{ $t['late_count'] }}</span></div>
  <div><span class="label">Total late</span><span class="value">{{ $hm($t['late_minutes']) ?: '0m' }}</span></div>
  <div><span class="label">Undertime</span><span class="value">{{ $hm($t['undertime_minutes']) ?: '0m' }}</span></div>
</div>

<div class="table-responsive">
  <table class="table table-sm table-bordered dtr-table mb-2">
    <thead class="table-light">
      <tr>
        <th>Day</th>
        @if ($straight)
          <th>Time in</th>
          <th>Time out</th>
        @else
          <th>AM in</th>
          <th>AM out</th>
          <th>PM in</th>
          <th>PM out</th>
        @endif
        <th>Late</th>
        <th>Undertime</th>
        <th>Remarks</th>
        @if ($canEdit && !$locked)<th class="text-center"><span class="visually-hidden">Correct</span></th>@endif
      </tr>
    </thead>
    <tbody>
      @foreach ($record['days'] as $day)
        @php($status = (string) $day['status'])
        <tr @class([
            'table-secondary' => str_starts_with($status, 'day off') || str_starts_with($status, 'worked') || str_starts_with($status, 'holiday'),
            'table-danger' => $status === 'absent',
            'table-warning' => str_starts_with($status, 'half day') || str_contains($status, 'absent') && $status !== 'absent',
            'table-info' => in_array($status, \App\Models\Leave::TYPES, true),
        ])>
          <td>{{ $day['date']->format('D j') }}</td>
          @if ($straight)
            <td>{{ $day['amin']?->format('g:i A') }}</td>
            <td>{{ $timeOut($day['pmout'], $day['date']) }}</td>
          @else
            <td>{{ $time($day['amin']) }}</td>
            <td>{{ $time($day['amout']) }}</td>
            <td>{{ $time($day['pmin']) }}</td>
            <td>{{ $time($day['pmout']) }}</td>
          @endif
          <td>{{ $hm($day['late']) }}</td>
          <td>{{ $hm($day['undertime']) }}</td>
          <td>
            {{ $status }}
            @if ($day['offline'])
              <span class="{{ $day['offline_check'] ? 'text-warning' : 'text-muted' }}" title="{{ collect($day['offline'])->map->note()->join(' ') }}">
                <i class="fas {{ $day['offline_check'] ? 'fa-exclamation-triangle' : 'fa-cloud-upload-alt' }}"></i><span class="visually-hidden"> {{ collect($day['offline'])->map->note()->join(' ') }}</span>
              </span>
            @endif
            @if ($day['edited'])
              <span class="text-primary" title="Corrected by {{ $day['edited']['by'] }} on {{ $day['edited']['at']->format('M j, Y') }}: {{ $day['edited']['reason'] }}">
                <i class="fas fa-pen-square"></i><span class="{{ $mode === 'print' ? '' : 'visually-hidden' }}"> corrected</span>
              </span>
            @endif
          </td>
          @if ($canEdit && !$locked)
            <td class="text-center py-0">
              @unless ($day['date']->isFuture())
                <button type="button" class="btn btn-sm btn-link py-0" data-bs-toggle="modal" data-bs-target="#correctModal"
                  data-date="{{ $day['date']->toDateString() }}" data-label="{{ $day['date']->format('l, F j') }}"
                  data-amin="{{ $day['amin']?->format('H:i') }}" data-amout="{{ $day['amout']?->format('H:i') }}"
                  data-pmin="{{ $day['pmin']?->format('H:i') }}" data-pmout="{{ $day['pmout']?->format('H:i') }}"
                  data-pmout-next="{{ $day['pmout'] && !$day['pmout']->isSameDay($day['date']) ? 1 : 0 }}"
                  title="Correct {{ $day['date']->format('M j') }}" aria-label="Correct {{ $day['date']->format('M j') }}"><i class="fas fa-pen"></i></button>
              @endunless
            </td>
          @endif
        </tr>
      @endforeach
    </tbody>
  </table>
</div>

@unless ($mode === 'print')
  <p class="small text-muted">
    <span class="legend-chip legend-absent">absent</span>
    <span class="legend-chip legend-half">half day</span>
    <span class="legend-chip legend-leave">leave / OB</span>
    <span class="legend-chip legend-off">day off / holiday</span>
    <i class="fas fa-pen-square text-primary ms-1"></i> corrected (hover for who and why)
    <i class="fas fa-cloud-upload-alt text-muted ms-1"></i> saved offline on the scanner
    <i class="fas fa-exclamation-triangle text-warning ms-1"></i> offline scan to check (phone clock off, or sent late)
    @if ($mode === 'self')
      <br>Something wrong? Ask the timekeeper to correct it before you certify.
    @endif
  </p>
@endunless

{{-- Leave and official business this month --}}
@if (in_array($mode, ['staff', 'self'], true))
  <div class="d-flex align-items-center mt-4 mb-2">
    <h3 class="h6 fw-bold text-dark mb-0 me-auto">Leave and official business</h3>
    @if ($canEdit && !$locked)
      <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#leaveModal"><i class="fas fa-plus me-1"></i> Add</button>
    @endif
  </div>
  @if ($leaves->isEmpty())
    <p class="small text-muted mb-0">None this month.</p>
  @else
    <ul class="list-group list-group-flush small">
      @foreach ($leaves as $leave)
        <li class="list-group-item px-0 d-flex align-items-center gap-2">
          <div class="me-auto">
            <strong>{{ $leave->type }}</strong>:
            {{ $leave->start_date->format('M j') }}@if (!$leave->start_date->eq($leave->end_date))–{{ $leave->end_date->format('M j') }}@endif
            @if ($leave->half) ({{ strtoupper($leave->half) }} only)@endif
            @if ($leave->notes)<span class="text-muted">· {{ $leave->notes }}</span>@endif
          </div>
          @if ($canEdit && !$locked)
            <form method="POST" action="{{ route('leave.destroy', $leave->id) }}" onsubmit="return confirm('Remove this {{ $leave->type }}?')">
              @csrf
              @method('DELETE')
              <input type="hidden" name="month" value="{{ $monthKey }}">
              <button class="btn btn-sm btn-link text-danger" type="submit" aria-label="Remove"><i class="fas fa-times"></i></button>
            </form>
          @endif
        </li>
      @endforeach
    </ul>
  @endif
@endif

@if ($canEdit)
  {{-- Correct one day --}}
  <div class="modal fade" id="correctModal" tabindex="-1" aria-labelledby="correctLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
      <form class="modal-content" method="POST" action="{{ route('dtr.correct', $e->id) }}">
        @csrf
        <input type="hidden" name="date">
        <input type="hidden" name="month" value="{{ $monthKey }}">
        <div class="modal-header">
          <h5 class="modal-title" id="correctLabel">Correct <span data-field="label"></span></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            @if ($straight)
              <div class="col-6"><label class="form-label" for="c-amin">Time in</label><input class="form-control" type="time" id="c-amin" name="amin"></div>
              <div class="col-6"><label class="form-label" for="c-pmout">Time out</label><input class="form-control" type="time" id="c-pmout" name="pmout">
                <div class="form-check mt-1"><input class="form-check-input" type="checkbox" value="1" id="c-next" name="pmout_next_day"><label class="form-check-label small" for="c-next">Next day</label></div></div>
            @else
              <div class="col-6"><label class="form-label" for="c-amin">AM in</label><input class="form-control" type="time" id="c-amin" name="amin"></div>
              <div class="col-6"><label class="form-label" for="c-amout">AM out</label><input class="form-control" type="time" id="c-amout" name="amout"></div>
              <div class="col-6"><label class="form-label" for="c-pmin">PM in</label><input class="form-control" type="time" id="c-pmin" name="pmin"></div>
              <div class="col-6"><label class="form-label" for="c-pmout">PM out</label><input class="form-control" type="time" id="c-pmout" name="pmout"></div>
            @endif
            <div class="col-12">
              <label class="form-label" for="c-reason">Reason for the change</label>
              <input class="form-control" id="c-reason" name="reason" required minlength="5" maxlength="255" placeholder="e.g. Forgot to scan out; confirmed by the principal">
              <div class="form-text">Leave a time empty to remove it. The change, who made it and why are kept in the history.</div>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Save correction</button>
        </div>
      </form>
    </div>
  </div>

  {{-- Add leave / official business --}}
  <div class="modal fade" id="leaveModal" tabindex="-1" aria-labelledby="leaveLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
      <form class="modal-content" method="POST" action="{{ route('leave.store', $e->id) }}">
        @csrf
        <input type="hidden" name="month" value="{{ $monthKey }}">
        <div class="modal-header">
          <h5 class="modal-title" id="leaveLabel">Leave or official business</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label" for="l-type">Type</label>
              <select class="form-select" id="l-type" name="type" required>
                @foreach ($leaveTypes as $type)<option>{{ $type }}</option>@endforeach
              </select>
            </div>
            <div class="col-6"><label class="form-label" for="l-start">From</label><input class="form-control" type="date" id="l-start" name="start_date" required value="{{ $record['month']->toDateString() }}"></div>
            <div class="col-6"><label class="form-label" for="l-end">To</label><input class="form-control" type="date" id="l-end" name="end_date" required value="{{ $record['month']->toDateString() }}"></div>
            <div class="col-12">
              <label class="form-label" for="l-half">Part of the day</label>
              <select class="form-select" id="l-half" name="half">
                <option value="">Whole day(s)</option>
                <option value="am">Morning only</option>
                <option value="pm">Afternoon only</option>
              </select>
            </div>
            <div class="col-12"><label class="form-label" for="l-notes">Notes <span class="text-muted">(optional)</span></label><input class="form-control" id="l-notes" name="notes" maxlength="500" placeholder="e.g. Travel order no. 123, Division seminar"></div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Add</button>
        </div>
      </form>
    </div>
  </div>

  {{-- Reopen a verified month --}}
  @if ($locked)
    <div class="modal fade" id="unverifyModal" tabindex="-1" aria-labelledby="unverifyLabel" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST" action="{{ route('dtr.unverify', $e->id) }}">
          @csrf
          <input type="hidden" name="month" value="{{ $monthKey }}">
          <div class="modal-header">
            <h5 class="modal-title" id="unverifyLabel">Reopen {{ $record['month']->format('F Y') }}?</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <label class="form-label" for="u-reason">Why does it need changing?</label>
            <input class="form-control" id="u-reason" name="reason" required minlength="5" maxlength="255">
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-warning">Reopen</button>
          </div>
        </form>
      </div>
    </div>
  @endif
@endif
