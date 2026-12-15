@extends('layout')
@section('title', 'Employees')
@section('content')
@php($admin = auth()->user()->isAdmin())
<div class="page-header d-flex flex-wrap align-items-center gap-2">
  <div class="me-auto">
    <h1>Employees</h1>
    <p class="subtitle">{{ $activeCount }} active{{ $inactiveCount ? " · $inactiveCount inactive" : '' }}</p>
  </div>
  @if ($admin)
    <a href="{{ route('employee.qrcards') }}" target="_blank" class="btn btn-outline-secondary"><i class="fas fa-qrcode me-1"></i> Print all QR cards</a>
    <button type="button" data-bs-toggle="modal" data-bs-target="#modal-1" class="btn btn-primary"><i class="fas fa-plus me-1"></i> Add employee</button>
  @endif
</div>

@if (session('message'))
  <div class="alert alert-success alert-dismissible fade show">
    {{ session('message') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
@endif
@include('partials.errors')

<ul class="nav nav-tabs mb-0">
  <li class="nav-item"><a class="nav-link {{ $showInactive ? '' : 'active' }}" href="/employee">Active <span class="badge bg-secondary">{{ $activeCount }}</span></a></li>
  <li class="nav-item"><a class="nav-link {{ $showInactive ? 'active' : '' }}" href="/employee?show=inactive">Inactive <span class="badge bg-secondary">{{ $inactiveCount }}</span></a></li>
</ul>
<div class="card shadow-sm border-top-0 rounded-0 rounded-bottom">
  <div class="card-body">
    @if ($showInactive)
      <p class="small text-muted">People who have left. Their attendance is kept; they can't scan in or sign in.</p>
    @endif
    <table class="table table-striped w-100" id="employeeTable">
      <thead>
        <tr>
          <th data-priority="1">Name</th>
          <th data-priority="4">Employee ID</th>
          <th data-priority="3">Position</th>
          <th data-priority="7">Schedule</th>
          <th data-priority="5">Email</th>
          <th data-priority="6">Phone</th>
          @if ($admin)<th data-priority="2" class="text-end">Actions</th>@endif
        </tr>
      </thead>
      <tbody>
        @foreach ($employees as $employee)
          <tr>
            <td data-order="{{ $employee->lastname }} {{ $employee->firstname }}">
              <span class="d-inline-flex align-items-center text-start">@include('partials.avatar', ['employee' => $employee]){{ $employee->firstname }} {{ $employee->lastname }}</span>
              @if ($showInactive && $employee->deactivated_at)
                <div class="small text-muted">Left {{ $employee->deactivated_at->format('M j, Y') }}</div>
              @endif
            </td>
            <td>{{ $employee->id }}</td>
            <td>{{ $employee->position }}</td>
            <td class="small">{{ $employee->schedule?->name ?? 'Office hours' }}</td>
            <td class="text-break">{{ $employee->email }}</td>
            <td class="text-nowrap">{{ $employee->phone }}</td>
            @if ($admin)
              <td class="actions text-end">
                @if ($employee->active)
                  <a href="{{ route('employee.qrcards', ['id' => $employee->id]) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="Print QR card" aria-label="QR card for {{ $employee->full_name }}"><i class="fas fa-qrcode"></i></a>
                  <button type="button" data-bs-target="#edit{{ $employee->id }}" data-bs-toggle="modal" class="btn btn-sm btn-success" title="Edit" aria-label="Edit {{ $employee->full_name }}"><i class="fas fa-edit"></i></button>
                  <button type="button" data-bs-target="#more{{ $employee->id }}" data-bs-toggle="modal" class="btn btn-sm btn-outline-danger" title="Lost card, or leaving" aria-label="More for {{ $employee->full_name }}"><i class="fas fa-ellipsis-h"></i></button>
                @else
                  <form method="POST" action="{{ route('employee.reactivate', $employee->id) }}" class="d-inline">
                    @csrf
                    <button class="btn btn-sm btn-outline-success" type="submit"><i class="fas fa-undo me-1"></i> Reactivate</button>
                  </form>
                  <button type="button" data-bs-target="#delete{{ $employee->id }}" data-bs-toggle="modal" class="btn btn-sm btn-outline-danger" title="Delete permanently" aria-label="Delete {{ $employee->full_name }} permanently"><i class="fas fa-trash"></i></button>
                @endif
              </td>
            @endif
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</div>

@if ($admin)
  {{-- Pop-ups live outside the table so the responsive table can move cells around. --}}
  @foreach ($employees as $employee)
    @include('action')
  @endforeach
  @include('modal')
@endif
@endsection

@push('scripts')
<script>
  $('#employeeTable').DataTable({
    order: [[0, 'asc']],
    columnDefs: [{ targets: @json($admin ? [-1] : []), orderable: false, searchable: false }],
    language: { emptyTable: @json($showInactive ? 'Nobody is inactive.' : 'No employees yet. Use Add employee to add the first one.') },
  });

  // After a failed save, reopen the form that was being filled in.
  @if ($errors->addEmployee->any())
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-1')).show();
  @elseif ($errors->editEmployee->any() && old('editing'))
    bootstrap.Modal.getOrCreateInstance(document.getElementById('edit{{ old('editing') }}')).show();
  @endif
</script>
@endpush
