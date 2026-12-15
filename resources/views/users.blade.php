@extends('layout')
@section('title', 'Users')
@section('content')
<div class="page-header">
  <h1>Users</h1>
  <p class="subtitle">Who can sign in, and what they can do. People set up their own login from the sign-in page with the email the school has for them: on their employee record, their learner record, or as a learner's parent or guardian.</p>
</div>
@include('partials.flash')

<div class="row g-3 mb-4 small">
  <div class="col-md-4"><div class="p-3 bg-white rounded shadow-sm h-100"><strong>Admin</strong><br>Everything: employees, QR cards, schedules, users, scanner devices and the change history.</div></div>
  <div class="col-md-4"><div class="p-3 bg-white rounded shadow-sm h-100"><strong>Timekeeper</strong><br>Attendance: corrections, leave and leave requests, holidays, verifying DTRs, and events. Can view employees.</div></div>
  <div class="col-md-4"><div class="p-3 bg-white rounded shadow-sm h-100"><strong>Employee</strong><br>Their own DTR only: view, print and certify it. Advisers also see their class's attendance.</div></div>
  <div class="col-md-6"><div class="p-3 bg-white rounded shadow-sm h-100"><strong>Student</strong><br>Their own gate attendance.</div></div>
  <div class="col-md-6"><div class="p-3 bg-white rounded shadow-sm h-100"><strong>Parent</strong><br>The attendance of the learners whose guardian email is theirs, with a notification for each arrival and departure.</div></div>
</div>

<div class="card shadow-sm">
  <div class="card-body">
    <table class="table table-striped w-100" id="usersTable">
      <thead>
        <tr><th data-priority="1">User</th><th data-priority="4">Person</th><th data-priority="5">Email</th><th data-priority="2">Access</th></tr>
      </thead>
      <tbody>
        @foreach ($users as $user)
          <tr>
            <td>
              {{ $user->username }}
              @if ($user->is(auth()->user()))<span class="badge bg-light text-muted border">you</span>@endif
              @if ($user->employee && !$user->employee->active)<span class="badge bg-secondary">employee inactive</span>@endif
            </td>
            <td>
              @if ($user->isStudent())
                {{ $user->student?->full_name ?? '—' }} <span class="small text-muted">{{ $user->student?->class_label }}</span>
              @elseif ($user->isParent())
                <span class="small">Parent of {{ $user->children->pluck('firstname')->join(', ') ?: '—' }}</span>
              @else
                {{ $user->employee?->full_name ?? '—' }}
              @endif
            </td>
            <td class="text-break">{{ $user->email }}</td>
            <td>
              <form method="POST" action="{{ route('users.update', $user->username) }}" class="d-flex flex-wrap align-items-center gap-2">
                @csrf
                @method('PATCH')
                @if ($user->isStudent() || $user->isParent())
                  <input type="hidden" name="role" value="{{ $user->role }}">
                  <span class="badge bg-light text-dark border">{{ $user->role }}</span>
                @else
                  <select class="form-select form-select-sm w-auto" name="role" aria-label="Role for {{ $user->username }}">
                    @foreach ($roles as $role)<option @selected($user->role === $role)>{{ $role }}</option>@endforeach
                  </select>
                @endif
                <select class="form-select form-select-sm w-auto" name="enabled" aria-label="Login for {{ $user->username }}">
                  <option value="1" @selected(!$user->disabled_at)>Can sign in</option>
                  <option value="0" @selected((bool) $user->disabled_at)>Login off</option>
                </select>
                <button class="btn btn-sm btn-primary" type="submit">Save</button>
              </form>
              <div class="small mt-1 d-flex flex-wrap align-items-center gap-2">
                @if ($user->hasTwoFactor())
                  <span class="text-success"><i class="fas fa-shield-alt"></i> Two-step sign-in on</span>
                  @unless ($user->is(auth()->user()))
                    <form method="POST" action="{{ route('users.reset-two-factor', $user->username) }}" onsubmit="return confirm('Reset two-step sign-in for {{ $user->username }}? Do this only after checking it is really them (e.g. they lost their phone). They set it up again at their next sign-in.')">
                      @csrf
                      <button class="btn btn-sm btn-link p-0" type="submit">Reset (lost phone)</button>
                    </form>
                  @endunless
                @elseif ($user->mustUseTwoFactor())
                  <span class="text-warning"><i class="fas fa-exclamation-triangle"></i> Two-step sign-in not set up yet</span>
                @else
                  <span class="text-muted">Two-step sign-in off</span>
                @endif
              </div>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</div>
@endsection

@push('scripts')
<script>
  $('#usersTable').DataTable({ order: [], columnDefs: [{ targets: -1, orderable: false, searchable: false }] });
</script>
@endpush
