<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>WMS | Wages Management System</title>
  <link rel="icon" type="image/png" href="{{ asset('assets/wms-mark.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@600;700&display=swap">
  <link rel="stylesheet" href="{{ asset('assets/style.css') }}?v=20-clean">
</head>
<body>
  <aside id="sidebar" class="sidebar" aria-label="Workspace navigation">
    <div class="brand brand-logo-wrap">
      <img class="brand-logo-full" src="{{ asset('assets/wms-logo.png') }}" alt="WMS — Wages Management System">
      <img class="brand-logo-mark" src="{{ asset('assets/wms-mark.png') }}" alt="WMS">
    </div>
    <div class="nav-label">WORKSPACE</div>
    <nav id="nav"></nav>
    <div class="side-bottom">
      <div class="demo">
        <span class="dot"></span>
        <span class="demo-text">Connected to database<small>Daily work records</small></span>
      </div>
    </div>
  </aside>

  <button class="sidebar-backdrop" id="sidebarBackdrop" type="button" aria-label="Close sidebar"></button>

  <main>
    <header class="topbar">
      <div class="top-left">
        <button class="iconbtn menu-toggle" id="menu" type="button" aria-label="Toggle sidebar" aria-controls="sidebar" aria-expanded="true">
          <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
        <div id="crumb">Workspace / Overview</div>
      </div>

      <div class="topright">
        <span class="date-label">{{ now()->format('d M Y') }}</span>
        <details class="profile-menu" id="profileMenu">
          <summary class="profile-pill" aria-label="Account menu">
            <span class="avatar small">{{ strtoupper(substr($user->name, 0, 2)) }}</span>
            <span class="profile-label">
              <strong>{{ $user->name }}</strong>
              <small>{{ $user->isAdmin() ? 'Administrator' : 'Supervisor' }}</small>
            </span>
            <svg class="ico profile-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
          </summary>
          <div class="profile-dropdown">
            <div class="account-email">{{ $user->email }}</div>
            <form method="POST" action="{{ route('logout') }}">
              @csrf
              <button type="submit" class="btn" style="width:100%">Sign out</button>
            </form>
          </div>
        </details>
      </div>
    </header>

    <div id="content"></div>
  </main>

  <dialog id="dialog"><div id="dialogContent"></div></dialog>
  <div id="toast" role="status"></div>

  <script>window.SITEWAGE_BOOT = {{ Illuminate\Support\Js::from($boot) }};</script>
  <script src="{{ asset('assets/js/core.js') }}?v=22-work-breakdown"></script>
  <script src="{{ asset('assets/js/screens.js') }}?v=23-work-details"></script>
  <script src="{{ asset('assets/js/form.js') }}?v=21-modular"></script>
  <script src="{{ asset('assets/js/workers.js') }}?v=21-modular"></script>
  <script src="{{ asset('assets/js/export.js') }}?v=23-work-details"></script>
  <script src="{{ asset('assets/app.js') }}?v=21-modular"></script>
</body>
</html>
