@extends('layout')
@section('title', 'Learners')
@section('content')
@php($admin = auth()->user()->isAdmin())
@php($filter = array_filter(['grade' => $grade, 'section' => $section]))
<div class="page-header d-flex flex-wrap align-items-center gap-2">
  <div class="me-auto">
    <h1>Learners</h1>
    <p class="subtitle">{{ $activeCount }} enrolled{{ $inactiveCount ? " · $inactiveCount no longer enrolled" : '' }}</p>
  </div>
  <a class="btn btn-outline-secondary" href="{{ route('learners.attendance', $filter) }}"><i class="fas fa-school me-1"></i> Attendance by section</a>
  @if ($admin)
    <a href="{{ route('students.qrcards', $filter) }}" target="_blank" class="btn btn-outline-secondary"><i class="fas fa-qrcode me-1"></i> Print QR cards</a>
    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#importModal"><i class="fas fa-file-import me-1"></i> Import</button>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addStudent"><i class="fas fa-plus me-1"></i> Add learner</button>
  @endif
</div>

@include('partials.flash')

<form class="d-flex flex-wrap gap-2 mb-3" method="GET" action="{{ route('students') }}">
  @if ($showInactive)<input type="hidden" name="show" value="inactive">@endif
  <label class="visually-hidden" for="sectionFilter">Section</label>
  <select class="form-select w-auto" id="sectionFilter" onchange="const [g, s] = this.value.split('|'); this.form.grade.value = g || ''; this.form.section.value = s || ''; this.form.submit();">
    <option value="">All sections</option>
    @foreach ($sections as $s)
      <option value="{{ $s->grade_level }}|{{ $s->section }}" @selected((string) $grade === (string) $s->grade_level && $section === $s->section)>Grade {{ $s->grade_level }} · {{ $s->section }}</option>
    @endforeach
  </select>
  <input type="hidden" name="grade" value="{{ $grade }}">
  <input type="hidden" name="section" value="{{ $section }}">
  <noscript><button class="btn btn-outline-secondary" type="submit">Show</button></noscript>
</form>

<ul class="nav nav-tabs mb-0">
  <li class="nav-item"><a class="nav-link {{ $showInactive ? '' : 'active' }}" href="{{ route('students', $filter) }}">Enrolled <span class="badge bg-secondary">{{ $activeCount }}</span></a></li>
  <li class="nav-item"><a class="nav-link {{ $showInactive ? 'active' : '' }}" href="{{ route('students', $filter + ['show' => 'inactive']) }}">No longer enrolled <span class="badge bg-secondary">{{ $inactiveCount }}</span></a></li>
</ul>
<div class="card shadow-sm border-top-0 rounded-0 rounded-bottom">
  <div class="card-body">
    @if ($students->isEmpty() && !$showInactive && $activeCount === 0)
      <p class="text-muted mb-0">No learners yet. @if ($admin) Use <strong>Import</strong> to add a whole class list from a spreadsheet, or <strong>Add learner</strong>. @endif</p>
    @else
    <table class="table table-striped w-100" id="studentTable">
      <thead>
        <tr>
          <th data-priority="1">Name</th>
          <th data-priority="3">Grade and section</th>
          <th data-priority="2">Today</th>
          <th data-priority="6">Adviser</th>
          <th data-priority="5">Parent or guardian</th>
          @if ($admin)<th data-priority="2" class="text-end">Actions</th>@endif
        </tr>
      </thead>
      <tbody>
        @foreach ($students as $student)
          @php($scans = $today[$student->id] ?? collect())
          <tr>
            <td data-order="{{ $student->lastname }} {{ $student->firstname }}">
              <span class="d-inline-flex align-items-center text-start">@include('partials.student-avatar', ['student' => $student])<span>{{ $student->formal_name }}<br><span class="small text-muted">LRN {{ $student->lrn }}</span></span></span>
            </td>
            <td data-order="{{ str_pad($student->grade_level, 2, '0', STR_PAD_LEFT) }} {{ $student->section }}">{{ $student->class_label }}</td>
            <td data-order="{{ $scans->first()?->scanned_at?->format('H:i') ?? '99' }}">
              @if ($scans->isEmpty())
                <span class="text-muted small">No scan yet</span>
              @else
                @php($last = $scans->last())
                <span class="badge {{ $last->direction === 'in' ? 'bg-success' : 'bg-secondary' }}">{{ $last->direction === 'in' ? 'In school' : 'Left' }}</span>
                <span class="small text-nowrap">{{ $scans->first()->scanned_at->format('g:i A') }}@if ($last->direction === 'out') – {{ $last->scanned_at->format('g:i A') }}@endif</span>
              @endif
            </td>
            <td class="small">{{ $student->adviser?->full_name ?? '—' }}</td>
            <td class="small text-break">
              {{ $student->guardian_name ?? '—' }}
              @if ($student->guardian_email)<br><span class="text-muted">{{ $student->guardian_email }}</span>@endif
            </td>
            @if ($admin)
              <td class="actions text-end">
                @if ($student->active)
                  <a href="{{ route('students.qrcards', ['id' => $student->id]) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="Print QR card" aria-label="QR card for {{ $student->full_name }}"><i class="fas fa-qrcode"></i></a>
                  <button type="button" data-bs-target="#editStudent{{ $student->id }}" data-bs-toggle="modal" class="btn btn-sm btn-success" title="Edit" aria-label="Edit {{ $student->full_name }}"><i class="fas fa-edit"></i></button>
                  <button type="button" data-bs-target="#moreStudent{{ $student->id }}" data-bs-toggle="modal" class="btn btn-sm btn-outline-danger" title="Lost card, or leaving" aria-label="More for {{ $student->full_name }}"><i class="fas fa-ellipsis-h"></i></button>
                @else
                  <form method="POST" action="{{ route('students.reactivate', $student->id) }}" class="d-inline">
                    @csrf
                    <button class="btn btn-sm btn-outline-success" type="submit"><i class="fas fa-undo me-1"></i> Enroll again</button>
                  </form>
                @endif
              </td>
            @endif
          </tr>
        @endforeach
      </tbody>
    </table>
    @endif
  </div>
</div>

@if ($admin)
  @foreach ($students->where('active', true) as $student)
    <div class="modal fade" id="editStudent{{ $student->id }}" tabindex="-1" aria-labelledby="editStudentLabel{{ $student->id }}" aria-hidden="true">
      <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
        <form class="modal-content" method="POST" action="{{ route('students.update', $student->id) }}" enctype="multipart/form-data">
          @csrf
          @method('PATCH')
          <div class="modal-header">
            <h5 class="modal-title" id="editStudentLabel{{ $student->id }}">Edit {{ $student->full_name }}</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">@include('partials.student-form', ['student' => $student, 'key' => $student->id])</div>
          <div class="modal-footer">
            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary">Save</button>
          </div>
        </form>
      </div>
    </div>

    <div class="modal fade" id="moreStudent{{ $student->id }}" tabindex="-1" aria-labelledby="moreStudentLabel{{ $student->id }}" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="moreStudentLabel{{ $student->id }}">{{ $student->full_name }}</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <form method="POST" action="{{ route('students.replaceCard', $student->id) }}" class="mb-4">
              @csrf
              <p class="small mb-2"><strong>Lost card?</strong> The old card stops working and you print a new one.</p>
              <button class="btn btn-outline-primary" type="submit"><i class="fas fa-id-card me-1"></i> Replace card</button>
            </form>
            <form method="POST" action="{{ route('students.deactivate', $student->id) }}" onsubmit="return confirm({{ json_encode('Mark ' . $student->full_name . ' as no longer enrolled?') }})">
              @csrf
              <p class="small mb-2"><strong>Transferred or dropped out?</strong> Their card stops working and their parents stop getting notifications. Attendance is kept.</p>
              <button class="btn btn-outline-danger" type="submit"><i class="fas fa-user-slash me-1"></i> No longer enrolled</button>
            </form>
          </div>
        </div>
      </div>
    </div>
  @endforeach

  <div class="modal fade" id="addStudent" tabindex="-1" aria-labelledby="addStudentLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
      <form class="modal-content" method="POST" action="{{ route('students.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="modal-header">
          <h5 class="modal-title" id="addStudentLabel">Add learner</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">@include('partials.student-form', ['student' => null, 'key' => 'New'])</div>
        <div class="modal-footer">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Add</button>
        </div>
      </form>
    </div>
  </div>

  <div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
      <form class="modal-content" method="POST" action="{{ route('students.import') }}" enctype="multipart/form-data">
        @csrf
        <div class="modal-header">
          <h5 class="modal-title" id="importLabel">Import learners from a spreadsheet</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body small">
          <ol class="ps-3">
            <li class="mb-1"><a href="{{ route('students.template') }}">Download the template</a> and fill in one learner per row. In Excel, format the LRN column as <strong>Text</strong> first so the 12 digits stay as they are.</li>
            <li class="mb-1">Save it as <strong>CSV</strong> (File → Save as → CSV UTF-8).</li>
            <li>Choose the file below. Learners already here (same LRN) are updated; the rest are added. Nothing is saved if any row has a problem.</li>
          </ol>
          <label class="form-label fw-bold" for="importFile">CSV file</label>
          <input class="form-control" type="file" id="importFile" name="file" accept=".csv,text/csv" required>
          <p class="text-muted mt-2 mb-0">The adviser column takes the adviser's employee ID.</p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Import</button>
        </div>
      </form>
    </div>
  </div>
@endif
@endsection

@push('scripts')
<script>
  if (document.getElementById('studentTable')) {
    jQuery('#studentTable').DataTable({ order: [[1, 'asc'], [0, 'asc']], columnDefs: [{ targets: -1, orderable: {{ $admin ? 'false' : 'true' }} }] });
  }
  @if ($errors->any() && old('editing'))
    // Reopen the form that had a problem.
    bootstrap.Modal.getOrCreateInstance(document.getElementById(@json(old('editing') === 'new' ? 'addStudent' : 'editStudent' . old('editing')))).show();
  @endif
</script>
@endpush
