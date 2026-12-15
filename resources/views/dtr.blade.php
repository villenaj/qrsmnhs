@extends('layout')
@section('title', 'Daily time records')
@section('content')
<div class="page-header d-flex flex-wrap align-items-center gap-2">
  <div class="me-auto">
    <h1>Daily time records</h1>
    <p class="subtitle">Each employee's month: scans, late arrivals, undertime, absences and leave. Correct mistakes and verify months here.</p>
  </div>
  <a class="btn btn-outline-primary" id="dtr-export" href="{{ route('dtr.export', ['month' => $month]) }}" title="Everyone's totals for the month, for Excel or Google Sheets"><i class="fas fa-file-csv me-1"></i> Export month</a>
</div>

@if (session('message'))
  <div class="alert alert-success alert-dismissible fade show">{{ session('message') }}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>
@endif
@include('partials.errors')

<div class="card shadow-sm mb-4">
  <div class="card-body">
    <form class="row g-3 align-items-end" id="dtr-form" method="GET" action="/dtr" onsubmit="return false;">
      <div class="col-md-7 col-lg-6">
        <label class="form-label" for="dtr-employee">Employee</label>
        <select class="form-select" id="dtr-employee" name="employee">
          <option value="">Choose an employee…</option>
          @foreach ($emps as $emp)
            <option value="{{ $emp->id }}" @selected((string) request('employee') === (string) $emp->id)>{{ $emp->lastname }}, {{ $emp->firstname }} · {{ $emp->id }}{{ $emp->active ? '' : ' (inactive)' }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-sm-6 col-md-5 col-lg-3">
        <label class="form-label" for="dtr-month">Month</label>
        <input class="form-control" type="month" id="dtr-month" name="month" value="{{ $month }}" max="{{ now()->format('Y-m') }}" placeholder="YYYY-MM" pattern="\d{4}-\d{2}">
      </div>
      <div class="col-sm-6 col-lg-3 d-flex gap-2">
        <button type="button" class="btn btn-outline-secondary flex-fill" id="dtr-prev"><i class="fas fa-chevron-left me-1"></i> Previous</button>
        <button type="button" class="btn btn-outline-secondary flex-fill" id="dtr-next">Next <i class="fas fa-chevron-right ms-1"></i></button>
      </div>
    </form>
  </div>
</div>

<div class="card shadow-sm">
  <div class="card-body" id="dtr-record" aria-live="polite">
    <div class="empty-state"><i class="fas fa-file-alt"></i>Choose an employee to see their record.</div>
  </div>
</div>
@endsection

@push('scripts')
<script>
  (function () {
    const employee = document.getElementById('dtr-employee');
    const month = document.getElementById('dtr-month');
    const record = document.getElementById('dtr-record');
    const thisMonth = month.max;
    let request = 0;

    function load() {
      const id = employee.value;
      // Keep the choice in the address, so refresh and bookmarks show the same record.
      const params = new URLSearchParams({ month: month.value });
      if (id) params.set('employee', id);
      history.replaceState(null, '', '/dtr?' + params);
      document.getElementById('dtr-export').href = @json(route('dtr.export')) + '?month=' + encodeURIComponent(month.value);
      document.getElementById('dtr-next').disabled = month.value >= thisMonth;

      if (!id) {
        record.innerHTML = '<div class="empty-state"><i class="fas fa-file-alt"></i>Choose an employee to see their record.</div>';
        return;
      }
      const mine = ++request;
      record.innerHTML = '<div class="empty-state"><span class="spinner-border spinner-border-sm me-2"></span>Loading…</div>';
      fetch('/dtr/' + encodeURIComponent(id) + '?month=' + encodeURIComponent(month.value), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
        .then(function (html) { if (mine === request) record.innerHTML = html; })
        .catch(function () {
          if (mine === request) record.innerHTML = '<div class="alert alert-danger mb-0">Could not load the record. Refresh the page and try again.</div>';
        });
    }

    function shift(by) {
      const [y, m] = month.value.split('-').map(Number);
      const d = new Date(y, m - 1 + by, 1);
      const value = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
      if (value > thisMonth) return;
      month.value = value;
      load();
    }

    // Fill the correction form with the day that was clicked.
    document.addEventListener('show.bs.modal', function (e) {
      if (e.target.id !== 'correctModal' || !e.relatedTarget) return;
      const d = e.relatedTarget.dataset;
      const form = e.target.querySelector('form') || e.target;
      form.querySelector('[name=date]').value = d.date;
      form.querySelector('[data-field=label]').textContent = d.label;
      ['amin', 'amout', 'pmin', 'pmout'].forEach(function (k) {
        const input = form.querySelector('[name=' + k + ']');
        if (input) input.value = d[k] || '';
      });
      const next = form.querySelector('[name=pmout_next_day]');
      if (next) next.checked = d.pmoutNext === '1';
      form.querySelector('[name=reason]').value = '';
    });

    employee.addEventListener('change', load);
    month.addEventListener('change', function () { if (month.value) load(); });
    document.getElementById('dtr-prev').addEventListener('click', function () { shift(-1); });
    document.getElementById('dtr-next').addEventListener('click', function () { shift(1); });
    load();
  })();
</script>
@endpush
