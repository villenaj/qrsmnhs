@extends('layout')
@section('content')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/1.13.1/css/jquery.dataTables.min.css"/>
<script type="text/javascript" src="https://cdn.datatables.net/1.13.1/js/jquery.dataTables.min.js"></script>

<div id="content">
  <div class="container-fluid">
    <h3 class="text-dark mb-4" style="margin-top: 20px;">Daily Time Record</h3>
    <div class="card shadow">
      <div class="card-header py-3 d-flex align-items-center gap-3">
        <p class="text-primary m-0 fw-bold me-auto">Select Employee</p>
        <label class="m-0" for="dtr-month">Month</label>
        <input class="form-control form-control-sm" style="width: auto;" type="month" id="dtr-month" value="{{ $month }}" max="{{ now()->format('Y-m') }}">
      </div>
      <div class="card-body">
        <div class="table-responsive table mt-2">
          <table class="table my-0" id="selectEmployee">
            <thead>
              <tr>
                <th>Name</th>
                <th>Employee ID</th>
                <th>Position</th>
                <th>Email</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($emps as $emp)
                <tr class="clickable-row" data-id="{{ $emp->id }}" style="cursor: pointer;" tabindex="0">
                  <td>@include('partials.avatar', ['employee' => $emp]){{ $emp->firstname }} {{ $emp->lastname }}</td>
                  <td>{{ $emp->id }}</td>
                  <td>{{ $emp->position }}</td>
                  <td>{{ $emp->email }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <div class="container-fluid mt-4">
    <div class="card shadow">
      <div class="card-header py-3">
        <p class="text-primary m-0 fw-bold">Time Record</p>
      </div>
      <div class="card-body" id="dtr-record">
        <p class="text-muted mb-0">Select an employee above to see their record for the month.</p>
      </div>
    </div>
  </div>

  <script>
    $(document).ready(function () {
      $('#selectEmployee').DataTable();

      let selected = null;

      function load() {
        if (!selected) return;
        $('#dtr-record').html('<p class="text-muted mb-0">Loading…</p>');
        $.get('/dtr/' + encodeURIComponent(selected), { month: $('#dtr-month').val() })
          .done(function (html) { $('#dtr-record').html(html); })
          .fail(function () { $('#dtr-record').html('<p class="text-danger mb-0">Could not load the record. Refresh the page and try again.</p>'); });
      }

      // Delegated, so it also works on rows DataTables pages in later.
      $('#selectEmployee tbody').on('click keydown', '.clickable-row', function (e) {
        if (e.type === 'keydown' && e.key !== 'Enter') return;
        selected = $(this).data('id');
        $('.clickable-row').removeClass('table-active');
        $(this).addClass('table-active');
        load();
      });

      $('#dtr-month').on('change', load);
    });
  </script>
</div>
@endsection
