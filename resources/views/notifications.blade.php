@extends('layout')
@section('title', 'Notifications')
@section('content')
@php($user = auth()->user())
<div class="page-header">
  <h1>Notifications</h1>
  <p class="subtitle">
    @if ($hasChildren)
      Get a notification on your phone the moment your child arrives at or leaves school.
    @elseif ($user->isStudent())
      Install the app on your phone to check your attendance quickly.
    @else
      Get a notification on your phone when your leave requests are decided.
    @endif
  </p>
</div>

@include('partials.flash')

<div class="row g-4">
  <div class="col-lg-7 d-flex flex-column gap-4">
    <div class="card shadow-sm">
      <div class="card-header"><h2 class="h6 m-0 fw-bold text-primary">This phone or computer</h2></div>
      <div class="card-body" id="push" data-key="{{ $publicKey }}" data-subscribe="{{ route('notifications.subscribe') }}" data-unsubscribe="{{ route('notifications.unsubscribe') }}" data-test="{{ route('notifications.test') }}" data-token="{{ csrf_token() }}">
        @if (!$pushReady)
          <p class="mb-0 text-muted">Phone notifications aren't set up on this server yet. An administrator needs to add the notification keys (see DEPLOY.md).</p>
        @else
          <p id="pushStatus" class="mb-3">Checking…</p>
          <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary" id="pushOn" hidden><i class="fas fa-bell me-1"></i> Turn on notifications</button>
            <button type="button" class="btn btn-outline-secondary" id="pushTest" hidden><i class="fas fa-paper-plane me-1"></i> Send a test</button>
            <button type="button" class="btn btn-outline-danger" id="pushOff" hidden><i class="fas fa-bell-slash me-1"></i> Turn off</button>
          </div>
          <div id="iosHelp" class="alert alert-info small mt-3 mb-0" hidden>
            <strong>On iPhone or iPad:</strong> first add this site to your Home Screen. Tap <i class="fas fa-share-square"></i> <strong>Share</strong>, then <strong>Add to Home Screen</strong>. Open it from the Home Screen and come back to this page. (Needs iOS 16.4 or later.)
          </div>
        @endif
      </div>
    </div>

    @if ($hasChildren)
      <div class="card shadow-sm">
        <div class="card-header"><h2 class="h6 m-0 fw-bold text-primary">Email</h2></div>
        <div class="card-body">
          <form method="POST" action="{{ route('notifications.email') }}">
            @csrf
            <input type="hidden" name="notify_by_email" value="0">
            <div class="form-check form-switch mb-2">
              <input class="form-check-input" type="checkbox" role="switch" id="notifyEmail" name="notify_by_email" value="1" @checked($user->notify_by_email) onchange="this.form.submit()">
              <label class="form-check-label" for="notifyEmail">Also email me each arrival and departure</label>
            </div>
            <p class="small text-muted mb-0">Sent to {{ $user->email }}. Phone notifications are faster; use email if your phone can't get them.</p>
            <noscript><button class="btn btn-sm btn-outline-secondary mt-2" type="submit">Save</button></noscript>
          </form>
        </div>
      </div>
    @endif

    @if ($devices->isNotEmpty())
      <div class="card shadow-sm">
        <div class="card-header"><h2 class="h6 m-0 fw-bold text-primary">Devices that get notifications</h2></div>
        <ul class="list-group list-group-flush small">
          @foreach ($devices as $device)
            <li class="list-group-item d-flex align-items-center gap-2">
              <i class="fas fa-mobile-alt text-muted"></i>
              <span class="me-auto">{{ $device->device ?: 'A device' }}<br><span class="text-muted">Added {{ $device->created_at->format('M j, Y') }}{{ $device->last_used_at ? ' · last notified ' . $device->last_used_at->diffForHumans() : '' }}</span></span>
              <form method="POST" action="{{ route('notifications.forget', $device->id) }}">
                @csrf
                @method('DELETE')
                <button class="btn btn-sm btn-link text-danger p-0" type="submit" aria-label="Stop notifying {{ $device->device }}">Remove</button>
              </form>
            </li>
          @endforeach
        </ul>
      </div>
    @endif
  </div>

  <div class="col-lg-5">
    <div class="card shadow-sm">
      <div class="card-header"><h2 class="h6 m-0 fw-bold text-primary">Install the app</h2></div>
      <div class="card-body small">
        <p>Put SMNHS Attendance on your home screen. It opens like an app, without the browser bar.</p>
        <button type="button" class="btn btn-outline-primary mb-3" data-install-app hidden><i class="fas fa-download me-1"></i> Install app</button>
        <ul class="ps-3 mb-0">
          <li class="mb-1"><strong>Android (Chrome):</strong> tap <strong>Install app</strong> above, or the menu <i class="fas fa-ellipsis-v"></i> → <strong>Install app</strong> / <strong>Add to Home screen</strong>.</li>
          <li class="mb-1"><strong>iPhone (Safari):</strong> tap <i class="fas fa-share-square"></i> <strong>Share</strong> → <strong>Add to Home Screen</strong>.</li>
          <li><strong>Computer (Chrome or Edge):</strong> click the install icon at the right of the address bar.</li>
        </ul>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/push.js') }}?v=1"></script>
@endpush
