<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign in · WMS</title>
  <link rel="icon" type="image/png" href="{{ asset('assets/wms-mark.png') }}">
  <link rel="apple-touch-icon" href="{{ asset('assets/wms-mark.png') }}">
  <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
  <meta name="theme-color" content="#233226">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@600;700&display=swap">
  <link rel="stylesheet" href="{{ asset('assets/style.css') }}?v=19-mobile-fix">
</head>
<body class="auth-body">
  <main class="auth-shell">
    <section class="auth-card" aria-label="Sign in to Wages Management System">
      <div class="auth-hero">
        <div class="brand brand-logo-wrap auth-brand">
          <img class="brand-logo-full" src="{{ asset('assets/wms-logo.png') }}" alt="WMS — Wages Management System">
        </div>

        <div class="auth-hero-copy">
          <h2>Workforce &amp; Wages.</h2>
          <p>Daily site records and monthly payroll.</p>
        </div>

        <div class="auth-hero-foot">
          <span class="auth-badge"><span class="dot"></span> WMS Portal</span>
          <span>{{ now()->format('d M Y') }}</span>
        </div>
      </div>

      <div class="auth-form-pane">
        <div class="auth-form-head">
          <h1>Sign in</h1>
          <p class="muted">Enter your credentials to continue.</p>
        </div>

        <form method="POST" action="{{ url('/login') }}" class="auth-form" id="loginForm">
          @csrf
          @if(session('status'))
            <div role="status" class="info account-success auth-alert">{{ session('status') }}</div>
          @endif
          @if($errors->any())
            <div role="alert" class="info account-error auth-alert">{{ $errors->first() }}</div>
          @endif

          <div class="field">
            <label for="email">Email</label>
            <div class="auth-input-wrap">
              <svg class="ico auth-input-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
              <input type="email" id="email" name="email" value="{{ old('email') }}" placeholder="name@company.com" autocomplete="username" required autofocus @error('email') aria-invalid="true" @enderror>
            </div>
          </div>

          <div class="field">
            <label for="password">Password</label>
            <div class="auth-input-wrap auth-password-wrap">
              <svg class="ico auth-input-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
              <input type="password" id="password" name="password" placeholder="Enter password" autocomplete="current-password" required @error('password') aria-invalid="true" @enderror>
              <button type="button" class="auth-eye-btn" id="togglePassword" aria-label="Show password" aria-pressed="false">
                <svg class="ico" id="eyeShow" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                <svg class="ico" id="eyeHide" viewBox="0 0 24 24" aria-hidden="true" hidden><path d="M3 3l18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A10.7 10.7 0 0 1 12 5c6 0 10 7 10 7a17.5 17.5 0 0 1-3.2 4.1M6.6 6.6C4 8.3 2 12 2 12s4 7 10 7a9.7 9.7 0 0 0 4.6-1.1"/></svg>
              </button>
            </div>
          </div>

          <button class="btn primary auth-submit" type="submit" id="loginSubmit">
            <span id="loginSubmitText">Sign in</span>
            <svg class="ico auth-arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
          </button>
        </form>
      </div>
    </section>
  </main>
  <script>
    (function () {
      var toggle = document.getElementById('togglePassword');
      var password = document.getElementById('password');
      var eyeShow = document.getElementById('eyeShow');
      var eyeHide = document.getElementById('eyeHide');
      if (toggle && password) {
        toggle.addEventListener('click', function () {
          var showing = password.type === 'text';
          password.type = showing ? 'password' : 'text';
          toggle.setAttribute('aria-pressed', String(!showing));
          toggle.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
          eyeShow.hidden = !showing;
          eyeHide.hidden = showing;
          password.focus();
        });
      }
      var form = document.getElementById('loginForm');
      var submit = document.getElementById('loginSubmit');
      var submitText = document.getElementById('loginSubmitText');
      if (form && submit && submitText) {
        form.addEventListener('submit', function () {
          submit.disabled = true;
          submitText.textContent = 'Signing in…';
        });
      }
    })();
  </script>
</body>
</html>
