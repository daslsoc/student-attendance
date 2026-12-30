<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{{ config('app.name', 'Attendance System') }}</title>

  @include('partials.favicons')

  <!-- Bootstrap 5 (CSS + JS) and the app's own student-selector behaviour, all
       bundled by Vite rather than pulled from a CDN. Built with `npm run build`;
       see docs/deployment.md — public/build is gitignored and must be uploaded. -->
  @vite(['resources/scss/app.scss', 'resources/js/app.js'])

  @stack('styles')
</head>

<body class="d-flex flex-column min-vh-100">

  <nav class="navbar navbar-expand-lg bg-body-tertiary">
    <div class="container-fluid">
      <a class="navbar-brand" href="/">
        <img src="/images/logo.png" alt="logo" width="27" height="30" class="d-inline-block align-text-top">
        {{ config('app.name', 'Attendance System') }}
      </a>
      @if(session('teacher_logged_in'))
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNavAltMarkup" aria-controls="navbarNavAltMarkup" aria-expanded="false" aria-label="Toggle navigation">
        <span class="navbar-toggler-icon"></span>
      </button>
      @endif
      @if(session('teacher_logged_in'))
      <div class="collapse navbar-collapse" id="navbarNavAltMarkup">
        {{-- Each item is shown only to roles carrying the matching permission —
             the routes enforce the same atoms server-side, so hiding a link is
             convenience, not the control. --}}
        <div class="navbar-nav">
          @canany(['mark_attendance', 'edit_attendance'])
          <div class="nav-item dropdown">
            <button type="button" class="nav-link dropdown-toggle" id="attendanceDropdown" data-bs-toggle="dropdown" aria-expanded="false">Attendance</button>
            <ul class="dropdown-menu" aria-labelledby="attendanceDropdown">
              @can('mark_attendance')
              <li><a class="dropdown-item" href="{{route('attendance.selection')}}">New Attendance</a></li>
              @endcan
              @can('edit_attendance')
              <li><a class="dropdown-item" href="{{route('attendance.edit')}}">Edit Attendance</a></li>
              @endcan
            </ul>
          </div>
          @endcanany
          @can('mark_book_distribution')
          <a class="nav-link" aria-current="page" href="{{route('book_distribution.selection')}}">Book Distribution</a>
          @endcan
          @canany(['view_summary', 'view_reports'])
          <div class="nav-item dropdown">
            <button type="button" class="nav-link dropdown-toggle" id="reportDropdown" data-bs-toggle="dropdown" aria-expanded="false">Report</button>
            <ul class="dropdown-menu" aria-labelledby="reportDropdown">
              @can('view_summary')
              <li><a class="dropdown-item" href="{{route('attendance.summary')}}">Today's Report</a></li>
              @endcan
              @can('view_reports')
              <li><a class="dropdown-item" href="{{route('attendance.report')}}">Full Year Report</a></li>
              @endcan
            </ul>
          </div>
          @endcanany
          @can('run_registration_sync')
          <a class="nav-link" aria-current="page" href="{{route('integration.status')}}">Registration Sync</a>
          @endcan
          @canany(['manage_users', 'manage_roles', 'view_audit_log'])
          <div class="nav-item dropdown">
            <button type="button" class="nav-link dropdown-toggle" id="adminDropdown" data-bs-toggle="dropdown" aria-expanded="false">Admin</button>
            <ul class="dropdown-menu" aria-labelledby="adminDropdown">
              @can('manage_users')
              <li><a class="dropdown-item" href="{{route('admin.users.index')}}">Teachers</a></li>
              @endcan
              @can('manage_roles')
              <li><a class="dropdown-item" href="{{route('admin.roles.index')}}">Roles &amp; Permissions</a></li>
              @endcan
              @can('view_audit_log')
              <li><a class="dropdown-item" href="{{route('admin.audit')}}">Audit Log</a></li>
              @endcan
            </ul>
          </div>
          @endcanany
          <a class="nav-link" aria-current="page" href="{{route('help')}}">Help</a>
          <form method="POST" action="{{ route('logout') }}" class="d-flex ms-lg-auto">
            @csrf
            <button type="submit" class="btn btn-outline-secondary btn-sm my-1">Sign out</button>
          </form>
        </div>
      </div>
      @endif
    </div>
  </nav>

  <div class="container mt-5">
    @if(session('message'))
    <div class="alert alert-success">{{ session('message') }}</div>
    @endif

    @if($errors->any())
    <div class="alert alert-danger">
      <ul class="mb-0">
        @foreach($errors->all() as $error)
        <li>{{ $error }}</li>
        @endforeach
      </ul>
    </div>
    @endif

    @yield('content')
  </div>
  {{-- Bootstrap's own JS now ships in the Vite bundle (see resources/js/app.js).
       Full jQuery (not slim) stays on a CDN: DataTables on the Edit Attendance /
       Full Year Report pages needs it. --}}
  <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

  @yield('scripts')

  @include('partials.site-footer')
</body>

</html>
