<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Account settings · WMS</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/wms-mark.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@600;700&display=swap">
    <link rel="stylesheet" href="{{ asset('assets/style.css') }}?v=19-mobile-fix">
</head>
<body class="account-page">
    <header class="account-header">
        <a class="account-brand" href="{{ route('workspace') }}">
            <img class="account-logo" src="{{ asset('assets/wms-logo.png') }}" alt="WMS — Wages Management System">
        </a>
        <a href="{{ route('workspace') }}" class="btn account-back">Back to workspace</a>
    </header>
    <div class="account-content">
        <div class="account-heading">
            <h1>Account settings</h1>
            <p class="muted">Manage the email address and password you use to sign in.</p>
        </div>
        <div class="account-layout">
            <aside class="panel account-identity">
                <div class="account-user"><span class="avatar">{{ strtoupper(substr($user->name,0,2)) }}</span><div>
                    <strong>{{ $user->name }}</strong>
                    <small>{{ $user->isAdmin() ? 'Administrator' : 'Supervisor' }}</small>
                </div></div>
                <div class="account-identity-email"><small>Current login email</small><strong>{{ $user->email }}</strong></div>
            </aside>
            <section class="panel account-card">
                <form method="POST" action="{{ route('account.credentials.update') }}" class="account-form">
                    @csrf
                    @if($errors->any())
                        <div class="info account-error" role="alert"><strong>Unable to update account.</strong><p>Review the highlighted fields below.</p></div>
                    @endif
                    <div class="account-section">
                        <h2>Email address</h2>
                        <div class="field">
                            <label for="email">Login email</label>
                            <input type="email" id="email" name="email" maxlength="255" value="{{ old('email', $user->email) }}" autocomplete="username" required @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                            @error('email')<span id="email-error" class="account-field-error">{{ $message }}</span>@enderror
                        </div>
                    </div>
                    <div class="account-section">
                        <h2>Change password</h2>
                        <p class="hint">Leave these two fields blank if you only want to update your email address.</p>
                        <div class="field">
                            <label for="password">New password <span class="hint">(optional)</span></label>
                            <input type="password" id="password" name="password" minlength="12" maxlength="72" autocomplete="new-password" aria-describedby="password-hint @error('password') password-error @enderror" @error('password') aria-invalid="true" @enderror>
                            <small id="password-hint">At least 12 characters, maximum 72 bytes.</small>
                            @error('password')<span id="password-error" class="account-field-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field">
                            <label for="password_confirmation">Confirm new password</label>
                            <input type="password" id="password_confirmation" name="password_confirmation" maxlength="72" autocomplete="new-password" @error('password_confirmation') aria-invalid="true" aria-describedby="confirmation-error" @enderror>
                            @error('password_confirmation')<span id="confirmation-error" class="account-field-error">{{ $message }}</span>@enderror
                        </div>
                    </div>
                    <div class="account-section">
                        <h2>Verify your identity</h2>
                        <div class="field">
                            <label for="current_password">Current password <span class="required">*</span></label>
                            <input type="password" id="current_password" name="current_password" maxlength="255" autocomplete="current-password" required @error('current_password') aria-invalid="true" aria-describedby="current-error" @enderror>
                            @error('current_password')<span id="current-error" class="account-field-error">{{ $message }}</span>@enderror
                        </div>
                        <p class="hint">You will be signed out after saving and must sign in with your updated credentials.</p>
                    </div>
                    <div class="account-actions"><a class="btn account-back" href="{{ route('workspace') }}">Cancel</a><button type="submit" class="btn primary">Save changes</button></div>
                </form>
            </section>
        </div>
    </div>
</body>
</html>
