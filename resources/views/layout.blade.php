<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>@hasSection('title')@yield('title') · @endif SMNHS Attendance</title>
  <link rel="icon" href="{{ asset('logosmnhs.png') }}">
  <link rel="manifest" href="{{ route('manifest') }}">
  <meta name="theme-color" content="#4e73df">
  <link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-title" content="SMNHS">
  <link rel="stylesheet" href="{{ asset('assets/bootstrap/css/bootstrap.min.css') }}">
  <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.12.0/css/all.css">
  <link rel="stylesheet" href="{{ asset('assets/fonts/fontawesome5-overrides.min.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/vendor/dataTables.bootstrap5.min.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/vendor/responsive.bootstrap5.min.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/css/app.css') }}?v=2">
  @stack('head')
</head>
<body id="page-top">
@auth
  @php
    $user = auth()->user();
    $nav = [];
    if ($user->isStaff()) {
      $nav[] = ['Dashboard', 'fa-tachometer-alt', '/', request()->is('/')];
      $nav[] = ["Today's attendance", 'fa-clipboard-check', '/attendance/morning', request()->is('attendance/morning')];
      $nav[] = ['Monthly attendance', 'fa-calendar-alt', '/attendance/afternoon', request()->is('attendance/afternoon')];
      $nav[] = ['Daily time records', 'fa-file-alt', '/dtr', request()->is('dtr*')];
      $nav[] = ['Employees', 'fa-users', '/employee', request()->is('employee*')];
      $nav[] = ['Learners', 'fa-user-graduate', route('students'), request()->is('students*')];
      $nav[] = ['Learner attendance', 'fa-school', route('learners.attendance'), request()->is('learners*')];
      $nav[] = ['Leave requests', 'fa-envelope-open-text', route('leave.requests'), request()->is('leave-requests*'), \App\Models\LeaveRequest::pendingCount()];
      $nav[] = ['Holidays', 'fa-umbrella-beach', route('holidays'), request()->is('holidays*')];
      $nav[] = ['Events', 'fa-calendar-check', '/event', request()->is('event*')];
    }
    if ($user->isAdmin()) {
      $nav[] = ['heading', 'Administration'];
      $nav[] = ['Schedules', 'fa-clock', route('schedules'), request()->is('schedules*')];
      $nav[] = ['Users', 'fa-user-shield', route('users'), request()->is('users*')];
      $nav[] = ['Scanner devices', 'fa-mobile-alt', route('devices'), request()->is('devices*')];
      $nav[] = ['Change history', 'fa-history', route('audit'), request()->is('history*')];
    }
    $nav[] = ['heading', 'Me'];
    if (Gate::allows('employee')) {
      $nav[] = ['My DTR', 'fa-user-clock', route('my.dtr'), request()->is('my/dtr*')];
      if (!$user->isStaff() && Gate::allows('learners')) {
        $nav[] = ['My advisory class', 'fa-school', route('learners.attendance'), request()->is('learners*')];
      }
    }
    if (Gate::allows('student')) {
      $nav[] = ['My attendance', 'fa-user-check', route('my.attendance'), request()->is('my/attendance*')];
    }
    if (Gate::allows('family')) {
      $nav[] = ['My children', 'fa-child', route('family'), request()->is('family*')];
    }
    $nav[] = ['Notifications', 'fa-bell', route('notifications'), request()->is('account/notifications*')];
    $nav[] = ['Change password', 'fa-key', route('password.change'), request()->is('account/password')];
    $nav[] = ['Two-step sign-in', 'fa-shield-alt', route('two-factor'), request()->is('account/two-factor*')];
  @endphp
  <div id="wrapper">
    <nav id="sidebar" class="navbar navbar-dark align-items-start sidebar sidebar-dark bg-gradient-primary p-0" aria-label="Main menu">
      <div class="container-fluid d-flex flex-column p-0 position-relative">
        <a class="navbar-brand d-flex justify-content-center align-items-center sidebar-brand m-0" href="{{ auth()->user()->homeUrl() }}">
          <span class="sidebar-brand-icon"><img src="{{ asset('logosmnhs.png') }}" alt="" height="44"></span>
          <span class="sidebar-brand-text mx-3">SMNHS</span>
        </a>
        <button type="button" class="btn btn-link text-white sidebar-close" data-sidebar-close aria-label="Close menu">
          <i class="fas fa-times"></i>
        </button>
        <hr class="sidebar-divider my-0">
        <ul class="navbar-nav text-light w-100">
          @foreach ($nav as $item)
            @if ($item[0] === 'heading')
              <li class="sidebar-heading mt-3 mb-1 small">{{ $item[1] }}</li>
              @continue
            @endif
            @php([$label, $icon, $href, $active] = $item)
            @php($badge = $item[4] ?? 0)
            <li class="nav-item">
              <a class="nav-link {{ $active ? 'active' : '' }}" href="{{ $href }}" @if ($active) aria-current="page" @endif>
                <i class="fas {{ $icon }}"></i><span>{{ $label }}</span>
                @if ($badge)<span class="badge rounded-pill bg-warning text-dark ms-1">{{ $badge }}<span class="visually-hidden"> waiting</span></span>@endif
              </a>
            </li>
          @endforeach
          <li class="nav-item">
            <a class="nav-link" href="#logoutModal" data-bs-toggle="modal" role="button">
              <i class="fas fa-sign-out-alt"></i><span>Log out</span>
            </a>
          </li>
        </ul>
      </div>
    </nav>
    <div class="sidebar-backdrop" data-sidebar-close></div>

    <div class="d-flex flex-column" id="content-wrapper">
      <header class="app-topbar bg-white shadow-sm sticky-top d-flex align-items-center px-2 px-md-4">
        <button type="button" class="btn btn-link sidebar-open d-md-none" data-sidebar-open aria-controls="sidebar" aria-expanded="false" aria-label="Open menu">
          <i class="fas fa-bars"></i>
        </button>
        <span class="app-title text-truncate">
          <span class="d-none d-sm-inline">SMNHS QR Code Attendance</span>
          <span class="d-sm-none">SMNHS Attendance</span>
        </span>
        <span class="ms-auto"></span>
        <span class="small text-muted text-truncate d-none d-sm-inline" style="max-width: 40%;">
          <i class="fas fa-user-circle me-1"></i>{{ auth()->user()->username }} · {{ auth()->user()->role }}
        </span>
        <button type="button" class="btn btn-sm btn-outline-primary ms-2 text-nowrap" data-install-app hidden><i class="fas fa-download me-1"></i> Install app</button>
      </header>

      <main class="container-fluid py-4 px-3 px-md-4 flex-grow-1">
        @yield('content')
      </main>

      <footer class="app-footer text-center bg-white">
        © {{ now()->year }} Sta. Margarita National High School · <a href="{{ route('privacy') }}">Privacy</a>
      </footer>
    </div>
  </div>

  <div id="logoutModal" class="modal fade" tabindex="-1" aria-labelledby="logoutLabel" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
      <form class="modal-content" method="POST" action="{{ route('logout') }}">
        @csrf
        <div class="modal-header">
          <h5 class="modal-title" id="logoutLabel">Log out?</h5>
          <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">You'll need your password to sign in again.</div>
        <div class="modal-footer">
          <button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button>
          <button class="btn btn-danger" type="submit">Log out</button>
        </div>
      </form>
    </div>
  </div>
@else
  @yield('content')
@endauth

  <script src="{{ asset('assets/vendor/jquery.min.js') }}"></script>
  <script src="{{ asset('assets/vendor/bootstrap.bundle.min.js') }}"></script>
  <script src="{{ asset('assets/vendor/jquery.dataTables.min.js') }}"></script>
  <script src="{{ asset('assets/vendor/dataTables.bootstrap5.min.js') }}"></script>
  <script src="{{ asset('assets/vendor/dataTables.responsive.min.js') }}"></script>
  <script src="{{ asset('assets/vendor/responsive.bootstrap5.min.js') }}"></script>
  <script src="{{ asset('assets/js/app.js') }}?v=3"></script>
  @stack('scripts')
</body>
</html>
