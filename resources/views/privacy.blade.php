@extends('layout')
@section('title', 'Privacy notice')
@section('content')
<div class="@guest bg-light min-vh-100 py-5 @endguest">
<div class="container" style="max-width: 46rem;">
  @guest
    <p><a href="{{ route('login') }}"><i class="fas fa-arrow-left me-1"></i> Back to sign in</a></p>
  @endguest
  <div class="card shadow-sm">
    <div class="card-body p-4 p-md-5">
      <h1 class="h3 text-dark">Privacy notice</h1>
      <p class="text-muted">SMNHS QR Code Attendance, Sta. Margarita National High School</p>

      <p>This system records staff attendance for the school's daily time records (DTR), and learners' arrivals and departures at the school gate for class attendance and to let parents know. The school handles this information under the Data Privacy Act of 2012 (Republic Act No. 10173).</p>

      <h2 class="h5 text-dark mt-4">What is collected</h2>
      <ul>
        <li><strong>Employee record:</strong> name, employee ID, position, birthday, age, start date, work email, mobile number, work schedule, and an optional photo.</li>
        <li><strong>Attendance:</strong> the date and time of each QR card scan, the scanner device used, leave and official business entered by the timekeeper, and any corrections, with who made them and why.</li>
        <li><strong>Learner record:</strong> LRN, name, sex, grade and section, adviser, an optional email and photo, and the parent or guardian's name, email and mobile number.</li>
        <li><strong>Learner attendance:</strong> the date and time of each card scan at the gate, and the scanner device used.</li>
        <li><strong>Notifications:</strong> for each phone or computer where notifications are turned on, the address the browser gives for delivering them, its type (for example, "Chrome on Android") and when it was last used.</li>
        <li><strong>Accounts:</strong> username, email, an encrypted password, role, and a history of changes made while signed in (with the computer's IP address).</li>
      </ul>

      <h2 class="h5 text-dark mt-4">Why</h2>
      <p>To keep accurate daily time records, compute attendance, tardiness, undertime and leave, prepare the DTR (CS Form 48) for certification and verification, and keep the records accountable. For learners: to keep class attendance (School Form 2) and to tell parents and guardians when their child arrives at or leaves school. It is not used for anything else.</p>

      <h2 class="h5 text-dark mt-4">Who can see it</h2>
      <ul>
        <li>Administrators and timekeepers designated by the school, for their work.</li>
        <li>Each employee can see their own DTR after signing in.</li>
        <li>A class adviser can see their own class's attendance. A learner can see their own, and a parent or guardian can see their own children's, using the guardian email given to the school.</li>
        <li>The scanner shows the name, position and photo of the person scanned, so the guard can check the face matches the card.</li>
        <li>Notifications pass through the push service of the phone or browser maker (Google, Apple, Mozilla or Microsoft). They carry the child's first name and the time, encrypted so that the push service can't read them. Emails, for parents who choose them, are sent through the school's email account.</li>
        <li>Photos are stored with Cloudinary, the photo storage service the school uses. The website and database are hosted by the school's hosting provider.</li>
      </ul>

      <h2 class="h5 text-dark mt-4">How long it is kept</h2>
      <p>Attendance and DTR records are kept {{ config('app.records_retention') }}. When someone leaves or a learner is no longer enrolled, their record is deactivated, not deleted, so the official record stays complete; they can no longer scan in or sign in.</p>

      <h2 class="h5 text-dark mt-4">Your rights</h2>
      <p>You may ask to see the personal data held about you, have mistakes corrected, and ask questions or raise concerns about how it is used. Mistakes in your DTR are corrected by the timekeeper, and every correction is recorded. Parents and guardians may do the same for their children's data through the adviser. Notifications can be turned off at any time on the Notifications page.</p>

      <h2 class="h5 text-dark mt-4">Contact</h2>
      <p class="mb-0">
        @if (config('app.privacy_contact'))
          {{ config('app.privacy_contact') }}
        @else
          The school's Data Protection Officer, through the school office.
        @endif
      </p>
    </div>
  </div>
</div>
</div>
@endsection
