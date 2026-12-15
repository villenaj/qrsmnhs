<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>SMNHS Learner QR Cards</title>
  <link rel="icon" href="{{ url('logosmnhs.png') }}">
  <style>
    body { font-family: Nunito, Arial, sans-serif; margin: 24px; color: #222; }
    .toolbar { margin-bottom: 20px; }
    .toolbar button { font-size: 16px; padding: 8px 16px; cursor: pointer; }
    .cards { display: flex; flex-wrap: wrap; gap: 16px; }
    .card { width: 62mm; border: 1px solid #999; border-top: 6px solid #1cc88a; border-radius: 6px; padding: 10px; text-align: center; page-break-inside: avoid; }
    .card header { display: flex; align-items: center; justify-content: center; gap: 6px; font-weight: 700; font-size: 13px; }
    .card header img { height: 26px; }
    .card svg { width: 48mm; height: 48mm; display: block; margin: 8px auto; }
    .name { font-weight: 700; font-size: 15px; }
    .meta { font-size: 12px; color: #555; }
    .kind { font-size: 11px; font-weight: 700; letter-spacing: .05em; color: #13855c; text-transform: uppercase; }
    @media print { .toolbar { display: none; } body { margin: 0; } }
  </style>
</head>
<body>
  <div class="toolbar">
    <button onclick="window.print()">Print</button>
    <span style="margin-left: 12px; color: #555;">{{ count($cards) }} card(s)</span>
  </div>
  <div class="cards">
    @forelse ($cards as $card)
      @php($s = $card['student'])
      <div class="card">
        <header><img src="{{ url('logosmnhs.png') }}" alt=""> SMNHS Attendance</header>
        <div class="kind">Learner</div>
        {!! $card['svg'] !!}
        <div class="name">{{ $s->firstname }} {{ $s->lastname }}</div>
        <div class="meta">{{ $s->class_label }} &middot; LRN {{ $s->lrn }}@if ((int) $s->card_version > 1) &middot; card {{ $s->card_version }}@endif</div>
      </div>
    @empty
      <p>No learners found.</p>
    @endforelse
  </div>
</body>
</html>
