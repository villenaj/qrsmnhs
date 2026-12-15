<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>SMNHS Employee QR Cards</title>
  <link rel="icon" href="{{ url('logosmnhs.png') }}">
  <style>
    body { font-family: Nunito, Arial, sans-serif; margin: 24px; color: #222; }
    .toolbar { margin-bottom: 20px; }
    .toolbar button { font-size: 16px; padding: 8px 16px; cursor: pointer; }
    .cards { display: flex; flex-wrap: wrap; gap: 16px; }
    /* About ID-card size (85.6mm x 54mm is too small for a reliable scan, so slightly larger). */
    .card { width: 62mm; border: 1px solid #999; border-radius: 6px; padding: 10px; text-align: center; page-break-inside: avoid; }
    .card header { display: flex; align-items: center; justify-content: center; gap: 6px; font-weight: 700; font-size: 13px; }
    .card header img { height: 26px; }
    .card svg { width: 48mm; height: 48mm; display: block; margin: 8px auto; }
    .name { font-weight: 700; font-size: 15px; }
    .meta { font-size: 12px; color: #555; }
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
      <div class="card">
        <header><img src="{{ url('logosmnhs.png') }}" alt=""> SMNHS Attendance</header>
        {!! $card['svg'] !!}
        <div class="name">{{ $card['employee']->firstname }} {{ $card['employee']->lastname }}</div>
        <div class="meta">{{ $card['employee']->position }} &middot; ID {{ $card['employee']->id }}@if ((int) $card['employee']->card_version > 1) &middot; card {{ $card['employee']->card_version }}@endif</div>
      </div>
    @empty
      <p>No employees found.</p>
    @endforelse
  </div>
</body>
</html>
