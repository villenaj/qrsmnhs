@extends('layout')
@section('title', 'Two-step sign-in')
@section('content')
<div class="page-header">
  <h1>Two-step sign-in</h1>
  <p class="subtitle">After your password, you also enter a code from an authenticator app on your phone, so a stolen password alone can't open your account.</p>
</div>
@if (session('status'))
  <div class="alert alert-info">{{ session('status') }}</div>
@endif
@include('partials.errors')

<div class="card shadow-sm" style="max-width: 40rem;">
  <div class="card-body">
    @if ($recoveryCodes)
      <div class="alert alert-warning">
        <strong>Save these recovery codes now.</strong> Each one works once, if you lose your phone. Print them or write them down and keep them somewhere safe; they won't be shown again.
        <div class="row row-cols-2 g-1 mt-2 font-monospace">
          @foreach ($recoveryCodes as $code)<div class="col">{{ $code }}</div>@endforeach
        </div>
      </div>
    @endif

    @if ($user->hasTwoFactor())
      <p><span class="badge bg-success"><i class="fas fa-check me-1"></i> On</span> since {{ $user->two_factor_confirmed_at->format('M j, Y') }}.
        {{ count($user->two_factor_recovery_codes ?? []) }} recovery {{ Str::plural('code', count($user->two_factor_recovery_codes ?? [])) }} left.</p>

      <h2 class="h6 fw-bold mt-4">New phone?</h2>
      <p class="small text-muted">Set it up again: scan a new QR code with the new phone. The old phone stops working.</p>
      <form method="POST" action="{{ route('two-factor.start') }}">
        @csrf
        <button class="btn btn-outline-primary btn-sm" type="submit">Set up on a new phone</button>
      </form>

      <h2 class="h6 fw-bold mt-4">Recovery codes</h2>
      <form method="POST" action="{{ route('two-factor.codes') }}" class="row g-2 align-items-end">
        @csrf
        <div class="col-sm-7"><label class="form-label small" for="codes-pw">Your password</label><input class="form-control form-control-sm" type="password" id="codes-pw" name="password" required autocomplete="current-password"></div>
        <div class="col-sm-5"><button class="btn btn-outline-secondary btn-sm w-100" type="submit">Make new codes</button></div>
      </form>

      @unless ($user->mustUseTwoFactor())
        <h2 class="h6 fw-bold mt-4">Turn off</h2>
        <form method="POST" action="{{ route('two-factor.disable') }}" class="row g-2 align-items-end">
          @csrf
          <div class="col-sm-7"><label class="form-label small" for="off-pw">Your password</label><input class="form-control form-control-sm" type="password" id="off-pw" name="password" required autocomplete="current-password"></div>
          <div class="col-sm-5"><button class="btn btn-outline-danger btn-sm w-100" type="submit">Turn off</button></div>
        </form>
      @endunless
    @elseif (!$setupSecret)
      <p><span class="badge bg-secondary">Off</span>
        @if ($user->mustUseTwoFactor()) Your role needs it. @endif</p>
      <p class="small">You need an authenticator app on your phone, such as Google Authenticator or Microsoft Authenticator (free).</p>
      <form method="POST" action="{{ route('two-factor.start') }}">
        @csrf
        <button class="btn btn-primary" type="submit"><i class="fas fa-shield-alt me-1"></i> Set up</button>
      </form>
    @endif

    @if ($setupSecret)
      <h2 class="h6 fw-bold mt-3">1. Scan this with the authenticator app</h2>
      <div class="my-3" style="max-width: 200px;">{!! $qr !!}</div>
      <p class="small text-muted">Can't scan? Enter this key in the app instead: <span class="font-monospace user-select-all">{{ trim(chunk_split($setupSecret, 4, ' ')) }}</span></p>
      <h2 class="h6 fw-bold mt-4">2. Enter the 6-digit code the app shows</h2>
      <form method="POST" action="{{ route('two-factor.confirm') }}" class="row g-2 align-items-end">
        @csrf
        <div class="col-sm-6"><label class="visually-hidden" for="confirm-code">Code</label><input class="form-control" id="confirm-code" name="code" inputmode="numeric" autocomplete="one-time-code" placeholder="123456" required maxlength="20"></div>
        <div class="col-sm-6"><button class="btn btn-primary w-100" type="submit">Turn on</button></div>
      </form>
    @endif
  </div>
</div>
@endsection
