@extends('layout')
@section('title', 'Employees')
@section('content')
<div class="page-header d-flex flex-wrap align-items-center gap-2">
  <div class="me-auto">
    <h1>Employees</h1>
    <p class="subtitle">{{ $employees->count() }} {{ Str::plural('employee', $employees->count()) }}</p>
  </div>
  <a href="{{ route('employee.qrcards') }}" target="_blank" class="btn btn-outline-secondary"><i class="fas fa-qrcode me-1"></i> Print all QR cards</a>
  <button type="button" data-bs-toggle="modal" data-bs-target="#modal-1" class="btn btn-primary"><i class="fas fa-plus me-1"></i> Add employee</button>
</div>

@if (session('message'))
  <div class="alert alert-success alert-dismissible fade show">
    {{ session('message') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
@endif

<div class="card shadow-sm">
  <div class="card-body">
    <table class="table table-striped w-100" id="employeeTable">
      <thead>
        <tr>
          <th data-priority="1">Name</th>
          <th data-priority="4">Employee ID</th>
          <th data-priority="3">Position</th>
          <th data-priority="5">Email</th>
          <th data-priority="6">Phone</th>
          <th data-priority="2" class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($employees as $employee)
          <tr>
            <td data-order="{{ $employee->lastname }} {{ $employee->firstname }}">
              <span class="d-inline-flex align-items-center text-start">@include('partials.avatar', ['employee' => $employee]){{ $employee->firstname }} {{ $employee->lastname }}</span>
            </td>
            <td>{{ $employee->id }}</td>
            <td>{{ $employee->position }}</td>
            <td class="text-break">{{ $employee->email }}</td>
            <td class="text-nowrap">{{ $employee->phone }}</td>
            <td class="actions text-end">
              <a href="{{ route('employee.qrcards', ['id' => $employee->id]) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="QR card" aria-label="QR card for {{ $employee->firstname }} {{ $employee->lastname }}"><i class="fas fa-qrcode"></i></a>
              <button type="button" data-bs-target="#edit{{ $employee->id }}" data-bs-toggle="modal" class="btn btn-sm btn-success" title="Edit" aria-label="Edit {{ $employee->firstname }} {{ $employee->lastname }}"><i class="fas fa-edit"></i></button>
              <button type="button" data-bs-target="#delete{{ $employee->id }}" data-bs-toggle="modal" class="btn btn-sm btn-danger" title="Remove" aria-label="Remove {{ $employee->firstname }} {{ $employee->lastname }}"><i class="fas fa-trash"></i></button>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</div>

{{-- Pop-ups live outside the table so the responsive table can move cells around. --}}
@foreach ($employees as $employee)
  @include('action')
@endforeach
@include('modal')
@endsection

@push('scripts')
<script>
  $('#employeeTable').DataTable({
    order: [[0, 'asc']],
    columnDefs: [{ targets: -1, orderable: false, searchable: false }],
    language: { emptyTable: 'No employees yet. Use Add employee to add the first one.' },
  });

  // After a failed save, reopen the form that was being filled in.
  @if ($errors->addEmployee->any())
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-1')).show();
  @elseif ($errors->editEmployee->any() && old('editing'))
    bootstrap.Modal.getOrCreateInstance(document.getElementById('edit{{ old('editing') }}')).show();
  @endif
</script>
@endpush
