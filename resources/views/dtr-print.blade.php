<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>DTR – {{ $record['employee']->firstname }} {{ $record['employee']->lastname }} – {{ $record['month']->format('F Y') }}</title>
  <link rel="icon" href="{{ url('logosmnhs.png') }}">
  <link rel="stylesheet" href="/assets/bootstrap/css/bootstrap.min.css">
  <link rel="stylesheet" href="/assets/css/app.css?v=3">
  <style>
    body { margin: 24px; font-size: 13px; color: #000; }
    .text-muted, .dtr-table td, .dtr-stats .label, .dtr-stats .value { color: #000 !important; }
    .toolbar { margin-bottom: 16px; }
    .dtr-table td, .dtr-table th { padding: 2px 6px; }
    .signatures { display: flex; gap: 48px; margin-top: 48px; }
    .signatures div { flex: 1; border-top: 1px solid #000; padding-top: 4px; text-align: center; }
    @media print {
      .toolbar { display: none; }
      body { margin: 0; }
      .table-danger, .table-warning, .table-secondary { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
  </style>
</head>
<body>
  <div class="toolbar">
    <button class="btn btn-primary btn-sm" onclick="window.print()">Print</button>
  </div>
  <h5 class="mb-3"><img src="{{ url('logosmnhs.png') }}" alt="" height="32"> SMNHS Daily Time Record</h5>
  @include('partials.dtr-record', ['record' => $record, 'printable' => true])
  <p class="mt-4">I certify on my honor that the above is a true and correct report of the hours of work performed, record of which was made daily at the time of arrival and departure from office.</p>
  <div class="signatures">
    <div>{{ $record['employee']->firstname }} {{ $record['employee']->lastname }}</div>
    <div>Verified by (in charge)</div>
  </div>
</body>
</html>
