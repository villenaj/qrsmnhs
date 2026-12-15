{{-- Shared frame for error pages. Standalone: it must render even without a session. --}}
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $title }} · SMNHS Attendance</title>
  <link rel="icon" href="{{ asset('logosmnhs.png') }}">
  <link rel="stylesheet" href="{{ asset('assets/bootstrap/css/bootstrap.min.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/css/app.css') }}?v=2">
</head>
<body class="bg-gradient-primary d-flex align-items-center min-vh-100 py-4">
  <div class="container">
    <div class="row justify-content-center">
      <div class="col-12 col-sm-10 col-md-7 col-lg-5">
        <div class="card shadow-lg border-0">
          <div class="card-body p-4 p-sm-5 text-center">
            <img src="{{ asset('logosmnhs.png') }}" alt="SMNHS" height="56" class="mb-3">
            <h1 class="h4 text-dark">{{ $title }}</h1>
            <p class="text-muted mb-4">{{ $text }}</p>
            <a class="btn btn-primary" href="{{ url('/') }}">Go to the start page</a>
          </div>
        </div>
        <p class="text-center text-white-50 small mt-3 mb-0">Error {{ $code }}</p>
      </div>
    </div>
  </div>
</body>
</html>
