<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Dashboard - ePass Secure</title>
    <style>
        :root {
            --bg-a: #eff6ff;
            --bg-b: #f8fafc;
            --card: rgba(255, 255, 255, 0.96);
            --text: #0f172a;
            --muted: #64748b;
            --line: #dbe3f0;
            --blue: #2563eb;
            --green: #059669;
            --red: #dc2626;
            --shadow: 0 24px 60px rgba(15, 23, 42, 0.12);
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            padding: 88px 24px 24px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: var(--text);
            background:
                radial-gradient(circle at top left, rgba(37, 99, 235, 0.14), transparent 28%),
                radial-gradient(circle at bottom right, rgba(5, 150, 105, 0.12), transparent 30%),
                linear-gradient(180deg, var(--bg-a) 0%, var(--bg-b) 100%);
        }
        .topbar {
            position: fixed;
            top: 16px;
            right: 16px;
            z-index: 20;
            display: flex;
            gap: 10px;
            align-items: center;
        }
        .topbar-chip {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 8px 10px 8px 14px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.92);
            border: 1px solid rgba(148, 163, 184, 0.25);
            box-shadow: 0 18px 40px rgba(15, 23, 42, 0.10);
            backdrop-filter: blur(14px);
        }
        .topbar-meta { display: grid; gap: 2px; }
        .topbar-label { font-size: 10px; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; color: var(--muted); }
        .topbar-value { font-size: 13px; font-weight: 800; color: var(--text); max-width: 180px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .icon-btn {
            border: 1px solid rgba(148, 163, 184, 0.28);
            background: #fff;
            color: var(--text);
            width: 42px;
            height: 42px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: 0 14px 30px rgba(15, 23, 42, 0.12);
            transition: transform 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
        }
        .icon-btn:hover { transform: translateY(-1px); background: #f8fafc; }
        .settings-shell { position: relative; }
        .settings-menu {
            position: absolute;
            top: calc(100% + 10px);
            right: 0;
            width: 260px;
            padding: 10px;
            border-radius: 20px;
            background: rgba(255,255,255,0.98);
            border: 1px solid rgba(148, 163, 184, 0.20);
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.16);
            display: grid;
            gap: 6px;
        }
        .menu-btn {
            width: 100%;
            text-align: left;
            border: none;
            background: transparent;
            border-radius: 14px;
            padding: 12px 14px;
            display: grid;
            gap: 4px;
            cursor: pointer;
            color: var(--text);
        }
        .menu-btn:hover { background: #f8fafc; }
        .menu-title { font-size: 14px; font-weight: 800; }
        .menu-copy { font-size: 12px; color: var(--muted); line-height: 1.45; }
        .shell {
            max-width: 1100px;
            margin: 0 auto;
            display: grid;
            gap: 20px;
        }
        .hero, .card {
            background: var(--card);
            border: 1px solid rgba(148, 163, 184, 0.22);
            border-radius: 28px;
            box-shadow: var(--shadow);
        }
        .hero {
            padding: 28px;
            display: grid;
            grid-template-columns: minmax(0, 1.15fr) minmax(260px, 0.85fr);
            gap: 20px;
            align-items: start;
        }
        .hero-main { display: grid; gap: 12px; }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            width: fit-content;
            padding: 8px 12px;
            border-radius: 999px;
            background: #e8f5ee;
            border: 1px solid #a7f3d0;
            color: #047857;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }
        .badge::before {
            content: '';
            width: 10px; height: 10px;
            border-radius: 999px;
            background: #10b981;
            box-shadow: 0 0 0 6px rgba(16,185,129,0.12);
        }
        h1 { margin: 0; font-size: clamp(2rem,4vw,3rem); line-height: 1.05; }
        .lead { margin: 0; color: #334155; line-height: 1.7; font-size: 15px; }
        .hero-side {
            background: linear-gradient(180deg, #f8fbff 0%, #eef4ff 100%);
            border: 1px solid #cfe0ff;
            border-radius: 22px;
            padding: 20px;
            display: grid;
            gap: 12px;
        }
        .hero-side h2 { margin: 0; font-size: 1.05rem; }
        .hero-side p { margin: 0; color: var(--muted); line-height: 1.6; font-size: 14px; }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap: 20px; }
        .card { padding: 24px; }
        .card h2 { margin: 0 0 8px; font-size: 1.1rem; }
        .card p { margin: 0 0 16px; color: var(--muted); line-height: 1.6; font-size: 14px; }
        .details { display: grid; gap: 12px; }
        .row {
            display: grid;
            grid-template-columns: minmax(140px,180px) minmax(0,1fr);
            gap: 14px;
            align-items: start;
            padding: 14px 16px;
            border-radius: 18px;
            background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
            border: 1px solid var(--line);
        }
        .label { font-size: 11px; letter-spacing: 0.08em; text-transform: uppercase; font-weight: 800; color: #64748b; }
        .value { font-weight: 700; color: #0f172a; word-break: break-word; }
        .value.muted { color: #475569; font-weight: 600; }
        .pill {
            display: inline-flex; align-items: center; gap: 8px;
            width: fit-content; padding: 7px 12px; border-radius: 999px;
            font-size: 12px; font-weight: 800; letter-spacing: 0.04em; text-transform: uppercase;
        }
        .pill.ok  { background: #ecfdf3; color: #166534; border: 1px solid #86efac; }
        .pill.neutral { background: #f8fafc; color: #475569; border: 1px solid #cbd5e1; }
        .btn {
            border: none; border-radius: 14px; padding: 12px 18px;
            cursor: pointer; text-decoration: none; font-weight: 800;
            font-size: 14px; transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .btn:hover { transform: translateY(-1px); }
        .btn:disabled,
        .btn[disabled] {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
            filter: grayscale(0.15);
        }
        .btn:disabled:hover,
        .btn[disabled]:hover {
            transform: none;
        }
        .btn-danger { background: var(--red); color: #fff; box-shadow: 0 14px 30px rgba(220,38,38,0.18); }
        .btn-primary { background: var(--blue); color: #fff; box-shadow: 0 14px 30px rgba(37,99,235,0.22); }
        .btn-neutral { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        .btn-neutral:hover { background: #e2e8f0; }
        .btn-soft {
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }
        .btn-soft:hover { background: #dbeafe; }
        .security-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
            margin-top: 16px;
            padding-top: 16px;
            border-top: 1px solid var(--line);
        }
        .security-note { font-size: 13px; color: var(--muted); line-height: 1.6; max-width: 420px; }
        .modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.48);
            backdrop-filter: blur(10px);
            z-index: 60;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .modal {
            width: min(560px, 100%);
            background: rgba(255, 255, 255, 0.98);
            border: 1px solid rgba(148, 163, 184, 0.20);
            border-radius: 28px;
            box-shadow: 0 30px 80px rgba(15, 23, 42, 0.20);
            overflow: hidden;
        }
        .modal-head {
            padding: 22px 24px 16px;
            border-bottom: 1px solid rgba(226, 232, 240, 0.8);
            display: flex;
            justify-content: space-between;
            gap: 12px;
            align-items: flex-start;
        }
        .modal-title { margin: 0; font-size: 1.2rem; }
        .modal-copy { margin: 6px 0 0; color: var(--muted); line-height: 1.6; font-size: 14px; }
        .modal-body { padding: 22px 24px 24px; display: grid; gap: 16px; }
        .field { display: grid; gap: 8px; }
        .field label { font-size: 12px; font-weight: 800; color: var(--muted); text-transform: uppercase; letter-spacing: 0.07em; }
        .field input {
            width: 100%;
            padding: 14px 16px;
            border-radius: 16px;
            border: 1px solid #cbd5e1;
            background: #fff;
            color: var(--text);
            font-size: 14px;
            outline: none;
        }
        .field input:focus { border-color: #60a5fa; box-shadow: 0 0 0 4px rgba(96,165,250,0.18); }
        .inline-status {
            padding: 14px 16px;
            border-radius: 16px;
            background: #f8fafc;
            border: 1px solid var(--line);
            color: var(--text);
            font-size: 14px;
            font-weight: 700;
            margin-top: 14px;
        }
        .modal-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            flex-wrap: wrap;
        }
        .danger-panel {
            padding: 18px;
            border-radius: 22px;
            background: linear-gradient(180deg, #fff5f5 0%, #fff 100%);
            border: 1px solid #fecaca;
            display: grid;
            gap: 12px;
        }
        @media (max-width: 900px) { .hero, .grid { grid-template-columns: 1fr; } }
        @media (max-width: 640px) {
            body { padding: 84px 14px 14px; }
            .topbar { left: 14px; right: 14px; top: 12px; justify-content: space-between; }
            .topbar-value { max-width: 120px; }
            .hero, .card { padding: 18px; border-radius: 22px; }
            .row { grid-template-columns: 1fr; gap: 8px; }
            .modal-head, .modal-body { padding-inline: 18px; }
        }
        .hidden { display: none !important; }
        /* Toggle Switch */
        .switch { position: relative; display: inline-block; width: 50px; height: 26px; }
        .switch input { opacity: 0; width: 0; height: 0; }
        .slider {
            position: absolute; cursor: pointer;
            top: 0; left: 0; right: 0; bottom: 0;
            background-color: #e2e8f0; transition: .4s; border-radius: 34px;
        }
        .slider:before {
            position: absolute; content: "";
            height: 18px; width: 18px; left: 4px; bottom: 4px;
            background-color: white; transition: .4s; border-radius: 50%;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        input:checked + .slider { background-color: var(--blue); }
        input:checked + .slider:before { transform: translateX(24px); }
        input:disabled + .slider {
            background-color: #cbd5e1;
            opacity: 0.55;
            cursor: not-allowed;
            box-shadow: none;
        }
        input:disabled + .slider:before {
            background-color: #f8fafc;
            box-shadow: none;
        }

        /* Responsive QR Codes */
        #epass-qrcode, #password-change-qrcode {
            max-width: 500px;
            width: 100%;
            height: auto;
            box-sizing: border-box;
        }
        #epass-qrcode img, #epass-qrcode canvas,
        #password-change-qrcode img, #password-change-qrcode canvas {
            max-width: 100% !important;
            height: auto !important;
            display: block;
            margin: 0 auto;
        }
        .modal.modal-lg {
            width: min(580px, 100%);
        }
    </style>
</head>
<body>
    @php
        $authUser = $authUser ?? auth('customer')->user() ?? auth()->user();
        $passportExpiry    = $user?->passport_current_expiry_date;
        $passportBirthDate = $user?->passport_birth_date;
        $hasPassportPhoto  = !empty($authUser?->face_image_path);
        $age = $passportBirthDate ? (int) now()->diffInYears($passportBirthDate, true) : null;
        $passportLinked = !empty($authUser?->epass_uuid);
        $packageAccountPersisted = $passportLinked && (bool) ($user?->exists ?? false);
        $passwordLoginEnabled = ! empty($authUser?->password_login_enabled);
        $canTogglePasswordLogin = $authUser && method_exists($authUser, 'canDisablePasswordLogin')
            ? (bool) $authUser->canDisablePasswordLogin()
            : false;
        $linkConflictMessage = null;
        $flashedLinkConflictMessage = session('epass_dashboard_notice');
        $flashedLinkConflictAction = session('epass_dashboard_notice_action');
        if (!empty($flashedLinkConflictMessage) && ($flashedLinkConflictAction === 'link' || $flashedLinkConflictAction === null)) {
            $linkConflictMessage = (string) $flashedLinkConflictMessage;
        }
        $publicKeyRoute = Route::has('customer.auth.public-key') ? route('customer.auth.public-key') : route('host.auth.public-key');
        $deletePublicKeyRoute = Route::has('customer.account.delete-public-key') ? route('customer.account.delete-public-key') : route('host.account.delete-public-key');
        $passwordLoginRoute = Route::has('customer.account.security.toggle-password-login-encrypted')
            ? route('customer.account.security.toggle-password-login-encrypted')
            : (Route::has('host.account.security.toggle-password-login-encrypted') ? route('host.account.security.toggle-password-login-encrypted') : null);
        $changePasswordRoute = Route::has('customer.account.security.change-password-encrypted')
            ? route('customer.account.security.change-password-encrypted')
            : (Route::has('host.account.security.change-password-encrypted') ? route('host.account.security.change-password-encrypted') : null);
        $passwordSecurityActionsAvailable = $passportLinked && ($passwordLoginRoute || $changePasswordRoute);
        $fallbackRedirectUrl = Route::has('customer.login')
            ? route('customer.login')
            : (Route::has('host.login') ? route('host.login') : url('/host/login'));
    @endphp

    <div class="topbar">
        <div class="topbar-chip">
            <div class="topbar-meta">
                <span class="topbar-label">Signed In</span>
                <span class="topbar-value">{{ $authUser?->email ?? 'ePass session' }}</span>
            </div>
            <div class="pill ok">Active</div>
        </div>
        <div class="settings-shell">
            <button type="button" class="icon-btn" id="settings-toggle" aria-expanded="false" aria-controls="settings-menu" onclick="toggleSettingsMenu()">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="3"></circle>
                    <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06A1.65 1.65 0 0 0 15 19.4a1.65 1.65 0 0 0-1 .6 1.65 1.65 0 0 0-.33 1V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82-.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.6 15a1.65 1.65 0 0 0-.6-1 1.65 1.65 0 0 0-1-.33H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.6a1.65 1.65 0 0 0 1-.6 1.65 1.65 0 0 0 .33-1V3a2 2 0 1 1 4 0v.09A1.65 1.65 0 0 0 15 4.6a1.65 1.65 0 0 0 1.82.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9c.26.3.46.65.6 1 .09.32.13.66.1 1a1.65 1.65 0 0 0 .6 1 1.65 1.65 0 0 0 1 .33H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1 .33c-.3.26-.5.62-.51 1.03z"></path>
                </svg>
            </button>
            <div id="settings-menu" class="settings-menu hidden">
                @if($passwordSecurityActionsAvailable)
                    <button type="button" class="menu-btn" onclick="openPasswordModal()">
                        <span class="menu-title">Password & Sign-In</span>
                        <span class="menu-copy">{{ $passportLinked ? 'Verify with ePass before choosing a new password.' : 'Create a password now and use package sign-in normally.' }}</span>
                    </button>
                @endif
                <button type="button" class="menu-btn" onclick="openDeleteModal()">
                    <span class="menu-title">Delete Account</span>
                    <span class="menu-copy">Permanently remove this account after one final confirmation.</span>
                </button>
                <button type="button" id="logout-btn" class="menu-btn"
                        onclick="submitLogout(this)">
                    <span class="menu-title">Logout</span>
                    <span class="menu-copy">End the current authenticated session on this browser.</span>
                </button>
            </div>
        </div>
    </div>

    <div class="shell">
        @if(!empty($callbackMessage))
        <section class="card" style="padding:18px 22px;border-left:6px solid {{ $callbackAction === 'update' ? '#2563eb' : '#059669' }};">
            <div style="font-size:11px;font-weight:900;letter-spacing:0.08em;text-transform:uppercase;color:{{ $callbackAction === 'update' ? '#1d4ed8' : '#047857' }};margin-bottom:6px;">
                ePass Status
            </div>
            <div style="font-size:15px;font-weight:800;color:#0f172a;line-height:1.6;">
                {{ $callbackMessage }}
            </div>
        </section>
        @endif

        {{-- ── Hero ── --}}
        <section class="hero">
            <div class="hero-main">
                <div class="badge">Authenticated Session</div>
                <h1>Welcome, <span data-field="name">{{ $authUser?->name ?? $user?->passport_full_name ?? 'Authorized User' }}</span></h1>
                <p class="lead">
                    You are signed in through the ePass web authentication flow.
                    This session was established by the secure QR + backend verification flow.
                </p>
            </div>
            <aside class="hero-side">
                <h2>Current Access State</h2>
                <p>This page reflects the active account tied to the current session.</p>
                <div class="pill ok">Session Active</div>
            </aside>
        </section>

        {{-- ── Account Details + ePass Profile ── --}}
        <div class="grid">
            <section class="card">
                <h2>Account Details</h2>
                <p>
                    @if($packageAccountPersisted)
                        These are the details for the currently authenticated ePass package account.
                    @else
                        An existing ePass identity must be linked before this package account can be activated for the current host user.
                    @endif
                </p>
                <div class="details">
                    <div class="row">
                        <div class="label">Name</div>
                        <div class="value" data-field="name">{{ $authUser?->name ?? $user?->passport_full_name ?? 'Not available' }}</div>
                    </div>
                    <div class="row">
                        <div class="label">Email</div>
                        <div class="value" data-field="email">{{ $authUser?->email ?? 'Not set' }}</div>
                    </div>
                    <div class="row">
                        <div class="label">ePass Record ID</div>
                        <div class="value muted">{{ $user?->id ?? 'Not available' }}</div>
                    </div>
                    <div class="row">
                        <div class="label">Account Created</div>
                        <div class="value muted">{{ $packageAccountPersisted ? ($user?->created_at?->format('Y-m-d H:i:s') ?? 'Not available') : 'Not created yet' }}</div>
                    </div>
                </div>
            </section>

            <section class="card">
                <h2>Account Security</h2>
                <p>Link your passport and control whether email/password login stays enabled alongside ePass login.</p>
                <div class="details">
                    <div class="row">
                        <div class="label">Passport Link</div>
                        <div class="value">
                            @if($passportLinked)
                                <span class="pill ok">Linked</span>
                            @else
                                <span class="pill neutral">Not Linked</span>
                            @endif
                        </div>
                    </div>
                    @if($passwordLoginRoute)
                        <div class="row">
                            <div class="label">Password Login</div>
                            <div class="value" style="display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;">
                                <div style="display:flex;align-items:center;gap:12px;">
                                    <label class="switch" style="flex-shrink:0;">
                                        <input type="checkbox"
                                               id="password_login_checkbox"
                                               name="password_login_enabled"
                                               autocomplete="off"
                                               {{ $passwordLoginEnabled ? 'checked' : '' }}
                                               {{ $canTogglePasswordLogin ? '' : 'disabled' }}
                                               onchange="togglePasswordLogin(this.checked)">
                                        <span class="slider"></span>
                                    </label>
                                    @if(!$passportLinked)
                                        <span class="pill neutral">Locked</span>
                                    @elseif($passwordLoginEnabled)
                                        <span class="pill neutral">Enabled</span>
                                    @else
                                        <span class="pill ok">ePass Only</span>
                                    @endif
                                </div>
                                @if(!$canTogglePasswordLogin)
                                    <span class="value muted" style="font-size:13px;">Link your passport first to manage this setting.</span>
                                @endif
                            </div>
                        </div>
                    @else
                        <div class="row">
                            <div class="label">Password Login</div>
                            <div class="value muted">Managed by the host Laravel application.</div>
                        </div>
                    @endif
                    <div class="row">
                        <div class="label">ePass UUID</div>
                        <div class="value muted">{{ $authUser?->epass_uuid ?? 'Not linked yet' }}</div>
                    </div>
                    <div class="row">
                        <div class="label">ePass Registered</div>
                        <div class="value muted">{{ $user?->epass_registered_at?->format('Y-m-d H:i:s') ?? 'Not available' }}</div>
                    </div>
                    <div class="row">
                        <div class="label">Email Verified</div>
                        <div class="value">
                            @if($authUser?->email_verified_at)
                                <span class="pill ok">Verified</span>
                            @else
                                <span class="pill neutral">Not Verified</span>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="security-actions">
                    <p class="security-note">
                        Keep sensitive account actions inside Settings. Password changes can require a fresh ePass verification, and account deletion uses an in-page confirmation dialog instead of a browser prompt.
                    </p>
                    <div style="display:flex;gap:10px;flex-wrap:wrap;">
                        @if($changePasswordRoute)
                            @if($passportLinked)
                                <button type="button" class="btn btn-soft" onclick="openPasswordModal()">Change Password</button>
                            @else
                                <div style="display:inline-block;" title="Link your passport first to enable password changes.">
                                    <button type="button" class="btn btn-soft" disabled style="opacity:0.5;cursor:not-allowed;">Change Password</button>
                                </div>
                            @endif
                        @endif
                        <button type="button" class="btn btn-neutral" onclick="openDeleteModal()">Delete Account</button>
                    </div>
                </div>
            </section>
        </div>

        @if(!$passportLinked)
            <x-epass::qr-panel
                theme="light"
                prefix="epass-link"
                title="Link ePass"
                description="Link this signed-in package account to a passport through the secure ePass QR flow. The passport payload stays encrypted until the server decrypts it."
                button-text="Start Linking"
                :conflict-message="$linkConflictMessage ?? null"
                style="border: 2px dashed #2563eb; background: #f0f9ff;"
            />
        @endif

        {{-- ── Passport Personal Details ── --}}
        <section class="card">
            <h2>Passport Personal Details</h2>
            <p>Personal passport profile currently linked to the authenticated account.</p>
            <div class="details">
                <div class="row">
                    <div class="label">Full Passport Name</div>
                    <div class="value">{{ $user?->passport_full_name ?? 'Not available' }}</div>
                </div>
                <div class="row">
                    <div class="label">Surname</div>
                    <div class="value muted">{{ $user?->passport_surname ?? 'Not available' }}</div>
                </div>
                <div class="row">
                    <div class="label">Given Names</div>
                    <div class="value muted">{{ $user?->passport_given_names ?? 'Not available' }}</div>
                </div>
                <div class="row">
                    <div class="label">Gender</div>
                    <div class="value muted">{{ $user?->passport_gender ?? 'Not available' }}</div>
                </div>
                @if($passportBirthDate)
                <div class="row">
                    <div class="label">Birth Date</div>
                    <div class="value muted">{{ $passportBirthDate?->format('Y-m-d') }}</div>
                </div>
                @endif
                <div class="row">
                    <div class="label">Nationality</div>
                    <div class="value muted">{{ $user?->passport_nationality ?? 'Not available' }}</div>
                </div>
                <div class="row">
                    <div class="label">Place Of Birth</div>
                    <div class="value muted">{{ $user?->passport_place_of_birth ?? 'Not available' }}</div>
                </div>
                @if($passportExpiry)
                <div class="row">
                    <div class="label">Passport Expiry</div>
                    <div class="value muted">{{ $passportExpiry?->format('Y-m-d') }}</div>
                </div>
                @endif
            </div>
        </section>

        {{-- ── My Profile (Editable) ── --}}
        <section class="card" id="profile-section">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;flex-wrap:wrap;gap:12px;">
                <div>
                    <h2>My Profile</h2>
                    <p>Manage your personal information and toggle what appears on your public profile.</p>
                </div>
                @if($packageAccountPersisted)
                    <button id="profile-edit-toggle" class="btn btn-primary" onclick="toggleProfileEdit()">Edit Profile</button>
                @else
                    <div class="pill neutral">Link ePass To Edit</div>
                @endif
            </div>

            <div id="profile-toast" class="hidden" style="margin-bottom:16px;padding:12px;border-radius:12px;font-size:13px;font-weight:600;"></div>

            <div style="display:flex;flex-direction:column;align-items:center;margin-bottom:24px;gap:12px;">
                <div style="position:relative;">
                    @php
                        $profileAvatarUrl = !empty($authUser?->face_image_path)
                            ? '/storage/' . ltrim($authUser?->face_image_path, '/')
                            : 'https://ui-avatars.com/api/?name='.urlencode($authUser?->name ?: ($user?->passport_full_name ?? 'User')).'&background=random';
                    @endphp
                    <img id="profile-avatar-preview"
                         src="{{ $profileAvatarUrl }}"
                         onerror="this.onerror=null; this.src='{{ 'https://ui-avatars.com/api/?name='.urlencode($authUser?->name ?: ($user?->passport_full_name ?? 'User')).'&background=random' }}'"
                         alt="Profile"
                         style="width:120px;height:120px;border-radius:50%;object-fit:cover;border:4px solid white;box-shadow:0 4px 12px rgba(0,0,0,0.1);background:#f1f5f9;">

                    <label class="profile-edit-mode hidden" style="position:absolute;bottom:0;right:0;background:var(--blue);color:white;width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;cursor:pointer;border:3px solid white;box-shadow:0 2px 8px rgba(0,0,0,0.2);">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                        <input type="file" id="profile-image-input" name="profile_image" accept="image/*" autocomplete="off" class="hidden" onchange="previewSelectedImage(this)">
                    </label>
                </div>
                <div class="profile-edit-mode hidden" style="font-size:12px;color:var(--muted);font-weight:600;">Click icon to change photo</div>
                @if($packageAccountPersisted)
                    <div style="display:flex;align-items:center;gap:8px;margin-top:4px;">
                        <span style="font-size:12px;font-weight:800;color:var(--muted);text-transform:uppercase;letter-spacing:.05em;">Show Photo on Profile</span>
                        <label class="switch" style="flex-shrink:0;transform:scale(0.85);">
                            <input id="profile-photo-visible-toggle" name="profile_photo_visible" type="checkbox" autocomplete="off" data-visibility="profile_photo_visible"
                                   {{ $authUser->profile_photo_visible ? 'checked' : '' }}
                                   onchange="toggleVisibility('profile_photo_visible', this.checked)">
                            <span class="slider"></span>
                        </label>
                    </div>
                @endif
            </div>

            <div class="details" id="profile-fields">
                <div style="font-size:11px;font-weight:900;color:var(--blue);text-transform:uppercase;letter-spacing:.1em;padding:8px 0 4px;">
                    Passport Identity (Read-Only)
                </div>

                @foreach([
                    ['label' => 'Passport Full Name', 'value' => $user?->passport_full_name ?? 'Not set'],
                    ['label' => 'Age',                'value' => $age !== null ? $age.' years' : 'Not set'],
                    ['label' => 'Gender',             'value' => $user?->passport_gender ?? 'Not set'],
                    ['label' => 'Nationality',        'value' => $user?->passport_nationality ?? 'Not set'],
                    ['label' => 'Place of Birth',     'value' => $user?->passport_place_of_birth ?? 'Not set'],
                    ['label' => 'Passport Expiry',    'value' => optional($user?->passport_current_expiry_date)?->format('Y-m-d') ?? 'Not set'],
                ] as $f)
                <div class="row" style="align-items:center;">
                    <div class="label">{{ $f['label'] }}</div>
                    <div class="value"><span class="muted">{{ $f['value'] }}</span></div>
                </div>
                @endforeach

                <div style="font-size:11px;font-weight:900;color:var(--green);text-transform:uppercase;letter-spacing:.1em;padding:16px 0 4px;">
                    Personal Information (Editable)
                </div>

                {{-- Display Name --}}
                <div class="row" style="align-items:center;">
                    <div class="label">Display Name</div>
                    <div class="value" style="display:flex;align-items:center;justify-content:space-between;gap:12px;width:100%;">
                        <span class="profile-view-mode muted" data-field="name">{{ $authUser->name ?: 'Not set' }}</span>
                        <input class="profile-edit-mode hidden" id="profile-name" name="name" type="text" autocomplete="name" data-field="name"
                               value="{{ $authUser->name ?? '' }}" placeholder="Your display name"
                               style="flex:1;padding:8px 12px;border-radius:10px;border:1px solid var(--line);font-size:14px;">
                    </div>
                </div>

                {{-- Email --}}
                <div class="row" style="align-items:center;">
                    <div class="label">Email</div>
                    <div class="value" style="display:flex;align-items:center;justify-content:space-between;gap:12px;width:100%;">
                        <div style="flex:1;">
                            <span class="profile-view-mode muted" data-field="email">{{ $authUser->email ?? 'Not set' }}</span>
                            <input class="profile-edit-mode hidden" id="profile-email" name="email" type="email" autocomplete="email" data-field="email"
                                   value="{{ $authUser->email ?? '' }}" placeholder="Your email"
                                   style="width:100%;padding:8px 12px;border-radius:10px;border:1px solid var(--line);font-size:14px;">
                        </div>
                        @if($packageAccountPersisted)
                            <label class="switch" style="flex-shrink:0;">
                                <input id="email-visible-toggle" name="email_visible" type="checkbox" autocomplete="off" data-visibility="email_visible"
                                       {{ $authUser->email_visible ? 'checked' : '' }}
                                       onchange="toggleVisibility('email_visible', this.checked)">
                                <span class="slider"></span>
                            </label>
                        @endif
                    </div>
                </div>

                @php($eFields = [
                    ['label' => 'Phone Number',   'field' => 'phone_number',   'toggle' => 'phone_number_visible',   'value' => $authUser->phone_number ?? '', 'autocomplete' => 'tel'],
                    ['label' => 'Street Address', 'field' => 'address_line',   'toggle' => 'address_line_visible',   'value' => $authUser->address_line ?? '', 'autocomplete' => 'address-line1'],
                    ['label' => 'City',           'field' => 'address_city',   'toggle' => 'address_city_visible',   'value' => $authUser->address_city ?? '', 'autocomplete' => 'address-level2'],
                    ['label' => 'Postal Code',    'field' => 'address_postal_code','toggle' => 'address_postal_code_visible','value' => $authUser->address_postal_code ?? '', 'autocomplete' => 'postal-code'],
                    ['label' => 'Country',        'field' => 'address_country','toggle' => 'address_country_visible','value' => $authUser->address_country ?? '', 'autocomplete' => 'country-name'],
                    ['label' => 'Occupation',     'field' => 'occupation',      'toggle' => 'occupation_visible',     'value' => $authUser->occupation ?? '', 'autocomplete' => 'organization-title'],
                    ['label' => 'Time Zone',      'field' => 'timezone',        'toggle' => 'timezone_visible',       'value' => $authUser->timezone ?? '', 'hint' => 'e.g. Europe/London', 'autocomplete' => 'off'],
                    ['label' => 'Preferred Lang', 'field' => 'preferred_language','toggle' => 'preferred_language_visible','value' => $authUser->preferred_language ?? '', 'autocomplete' => 'language'],
                    ['label' => 'Emergency Name', 'field' => 'emergency_contact_name', 'toggle' => 'emergency_contact_name_visible', 'value' => $authUser->emergency_contact_name ?? '', 'autocomplete' => 'name'],
                    ['label' => 'Emergency Rel',  'field' => 'emergency_contact_relationship', 'toggle' => 'emergency_contact_relationship_visible', 'value' => $authUser->emergency_contact_relationship ?? '', 'autocomplete' => 'off'],
                    ['label' => 'Emergency Phone','field' => 'emergency_contact_phone', 'toggle' => 'emergency_contact_phone_visible', 'value' => $authUser->emergency_contact_phone ?? '', 'autocomplete' => 'tel'],
                    ['label' => 'Languages Spoken', 'field' => 'languages_spoken', 'toggle' => 'languages_spoken_visible', 'value' => is_array($authUser->languages_spoken) ? implode(', ', $authUser->languages_spoken) : '', 'autocomplete' => 'off'],
                    ['label' => 'Communication Prefs', 'field' => 'communication_preferences', 'toggle' => 'communication_preferences_visible', 'value' => is_array($authUser->communication_preferences) ? implode(', ', $authUser->communication_preferences) : '', 'autocomplete' => 'off'],
                ])
                @foreach($eFields as $f)
                <div class="row" style="align-items:center;">
                    <div class="label">{{ $f['label'] }}</div>
                    <div class="value" style="display:flex;align-items:center;justify-content:space-between;gap:12px;width:100%;">
                        <span class="profile-view-mode muted" data-field="{{ $f['field'] }}">{{ $f['value'] ?: 'Not set' }}</span>
                        <input class="profile-edit-mode hidden" id="profile-{{ $f['field'] }}" name="{{ $f['field'] }}" type="text" autocomplete="{{ $f['autocomplete'] ?? 'off' }}" data-field="{{ $f['field'] }}"
                               value="{{ $f['value'] }}" placeholder="{{ $f['hint'] ?? '' }}"
                               style="flex:1;padding:8px 12px;border-radius:10px;border:1px solid var(--line);font-size:14px;">
                        @if($f['toggle'] && $packageAccountPersisted)
                        <label class="switch" style="flex-shrink:0;">
                            <input id="{{ $f['toggle'] }}-toggle" name="{{ $f['toggle'] }}" type="checkbox" autocomplete="off" data-visibility="{{ $f['toggle'] }}"
                                   {{ $authUser->{$f['toggle']} ? 'checked' : '' }}
                                   onchange="toggleVisibility('{{ $f['toggle'] }}', this.checked)">
                            <span class="slider"></span>
                        </label>
                        @endif
                    </div>
                </div>
                @endforeach

                {{-- Marital Status — select, not free text (backend whitelist) --}}
                <div class="row" style="align-items:center;">
                    <div class="label">Marital Status</div>
                    <div class="value" style="display:flex;align-items:center;justify-content:space-between;gap:12px;width:100%;">
                        <span class="profile-view-mode muted" data-field="marital_status">{{ $authUser->marital_status ?: 'Not set' }}</span>
                        <select id="marital-status-select" name="marital_status" autocomplete="off" class="profile-edit-mode hidden"
                                style="flex:1;padding:8px 12px;border-radius:10px;border:1px solid var(--line);font-size:14px;background:#fff;">

                            @foreach(['Single','Married','Divorced','Widowed','Separated','Other'] as $opt)
                            <option value="{{ $opt }}" {{ ($authUser->marital_status === $opt) ? 'selected' : '' }}>{{ $opt }}</option>
                            @endforeach
                        </select>
                        @if($packageAccountPersisted)
                            <label class="switch" style="flex-shrink:0;">
                                <input id="marital-status-visible-toggle" name="marital_status_visible" type="checkbox" autocomplete="off" data-visibility="marital_status_visible"
                                       {{ $authUser->marital_status_visible ? 'checked' : '' }}
                                       onchange="toggleVisibility('marital_status_visible', this.checked)">
                                <span class="slider"></span>
                            </label>
                        @endif
                    </div>
                </div>

                <div id="profile-save-row" class="hidden" style="display:flex;gap:12px;margin-top:12px;">
                    <button id="profile-save-btn" class="btn btn-primary" onclick="saveProfile()">Save Changes</button>
                    <button class="btn btn-neutral" onclick="cancelProfileEdit()">Cancel</button>
                </div>
            </div>
        </section>

    </div>{{-- /shell --}}

    <div id="password-modal-backdrop" class="modal-backdrop hidden" onclick="closeModalFromBackdrop(event, 'password-modal-backdrop')">
        <div class="modal modal-lg" onclick="event.stopPropagation()">
            <div class="modal-head">
                <div>
                    <h3 class="modal-title" id="password-modal-title">Change Password</h3>
                    <p class="modal-copy" id="password-modal-copy">
                        {{ $passportLinked ? 'Enter your new password, then scan with ePass to verify ownership.' : 'Create a strong password for this account.' }}
                    </p>
                </div>
                <button type="button" class="icon-btn" onclick="closePasswordModal()" aria-label="Close password dialog">×</button>
            </div>
            <div class="modal-body">
                <div id="password-form-panel" style="display: grid; gap: 14px;">
                    <div class="field">
                        <label for="new-password">New Password</label>
                        <input id="new-password" name="new_password" type="password" autocomplete="new-password" placeholder="Choose a strong password"
                               oninput="
                                   const c = document.getElementById('new-password-confirmation');
                                   const msg = document.getElementById('password-mismatch-msg');
                                   if (c.value.length > 0) {
                                       msg.classList.toggle('hidden', this.value === c.value);
                                   } else {
                                       msg.classList.add('hidden');
                                   }
                                   const strengthMsg = document.getElementById('password-strength-msg');
                                   if (this.value.length > 0) {
                                       strengthMsg.classList.toggle('hidden', validatePasswordInput(this.value));
                                   } else {
                                       strengthMsg.classList.add('hidden');
                                   }
                               ">
                    </div>
                    <div class="field">
                        <label for="new-password-confirmation">Confirm Password</label>
                        <input id="new-password-confirmation" name="new_password_confirmation" type="password" autocomplete="new-password" placeholder="Retype the password"
                               oninput="
                                   const p = document.getElementById('new-password');
                                   const msg = document.getElementById('password-mismatch-msg');
                                   msg.classList.toggle('hidden', this.value === p.value);
                               ">
                    </div>
                    <div id="password-mismatch-msg" class="hidden" style="color:#b91c1c;font-size:13px;font-weight:700;margin:-6px 0 6px;">
                        ✕ Passwords do not match.
                    </div>
                    <div id="password-strength-msg" class="hidden" style="color:#b91c1c;font-size:13px;font-weight:700;margin:-6px 0 6px;">
                        ✕ Use at least 8 characters with uppercase, lowercase, number, and symbol.
                    </div>
                    <div class="inline-status" style="margin-top: 6px;">Use at least 8 characters with uppercase, lowercase, number, and symbol.</div>
                </div>

                @if($passportLinked)
                    <x-epass::qr-panel
                        mode="inline"
                        theme="light"
                        prefix="password-change"
                        step-title="Step 2: Verify with ePass"
                        step-description="Scan the QR code to verify your passport details and complete the password change."
                        style="border: 2px dashed #2563eb; background: #f0f9ff;"
                    />
                @endif

                <div class="modal-actions">
                    <button type="button" class="btn btn-neutral" onclick="closePasswordModal()">Cancel</button>
                    @if($passportLinked)
                        <button type="button" id="password-submit-btn" class="btn btn-primary" onclick="submitPasswordChangeWithEpass()">Verify & Save Password</button>
                    @else
                        <button type="button" id="password-submit-btn" class="btn btn-primary" onclick="submitPasswordChange()">Save Password</button>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div id="delete-modal-backdrop" class="modal-backdrop hidden" onclick="closeModalFromBackdrop(event, 'delete-modal-backdrop')">
        <div class="modal" onclick="event.stopPropagation()">
            <div class="modal-head">
                <div>
                    <h3 class="modal-title">Delete Account</h3>
                    <p class="modal-copy">This removes the persisted package account permanently. Type <strong>DELETE</strong> exactly to continue.</p>
                </div>
                <button type="button" class="icon-btn" onclick="closeDeleteModal()" aria-label="Close delete dialog">×</button>
            </div>
            <div class="modal-body">
                <div class="danger-panel">
                    <div style="display:grid;gap:6px;">
                        <strong style="font-size:15px;color:#991b1b;">This action cannot be undone.</strong>
                        <span class="menu-copy">Your package credentials, linked profile settings, and current session will be removed from this installation.</span>
                    </div>
                    <div class="field">
                        <label for="delete-confirmation-input">Type DELETE to confirm</label>
                        <input id="delete-confirmation-input" name="delete_confirmation" type="text" autocomplete="off" placeholder="DELETE">
                    </div>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn btn-neutral" onclick="closeDeleteModal()">Cancel</button>
                    <button type="button" id="delete-account-btn" class="btn btn-danger" onclick="submitDeleteAccount()">Delete Account</button>
                </div>
            </div>
        </div>
    </div>

    <x-epass::scripts
        :callback-host-model="$epassCallbackHostModel ?? 'customer'"
    />

    @include('hybrid-crypto::browser-adapter')

    <script>
        // ── Logout ────────────────────────────────────────────────────────────
        // Uses fetch so we can wait for the server to confirm the session is
        // destroyed before redirecting. The button is disabled on first click
        // and only re-enabled if the request fails, preventing any double-submit.
        async function submitLogout(btn) {
            if (btn._submitting) return; // guard against rapid re-clicks
            btn._submitting = true;
            btn.disabled    = true;
            btn.style.opacity = '0.5';
            btn.style.cursor  = 'not-allowed';

            try {
                const res = await fetch('{{ \Ghazali\EPassPackage\Support\EpassDashboardRouteResolver::resolveUrl('customer') }}?intent=logout', {
                    method: 'POST',
                    credentials: 'include',
                    headers: {
                        'Accept':       'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content
                                        || '{{ csrf_token() }}',
                    },
                });

                const data = await res.json().catch(() => ({}));

                if (data.success) {
                    try {
                        window.sessionStorage?.clear();
                        window.localStorage?.removeItem('epass_callback_host_model');
                        window.localStorage?.removeItem('epass_return_url');
                    } catch (_) {}
                    window.location.href = data.redirect;
                } else {
                    throw new Error(data.message || 'Logout failed.');
                }
            } catch (err) {
                console.error('Logout error:', err);
                // Re-enable so the user can try again.
                btn._submitting   = false;
                btn.disabled      = false;
                btn.style.opacity = '';
                btn.style.cursor  = '';
            }
        }

        let profileEditMode = false;
        let profileSnapshot = null; // { fields: {field: text}, avatarSrc: string }
        const passportLinked = @json($passportLinked);
        const canTogglePasswordLogin = @json($canTogglePasswordLogin);
        const requiresLinking = @json(!$passportLinked);
        const packageAccountPersisted = @json($packageAccountPersisted);
        const verifyServerPublicKeyUrl = @json($publicKeyRoute);
        const deletePublicKeyUrl = @json($deletePublicKeyRoute);
        const passwordLoginEncryptedUrl = @json($passwordLoginRoute);
        const changePasswordEncryptedUrl = @json($changePasswordRoute);
        const epassPasswordChangePublicKeyUrl = @json(\Ghazali\EPassPackage\Support\EpassDashboardRouteResolver::resolveUrl('customer') . '?intent=public_key');

        async function buildHostEncryptedPayload(data) {
            if (!verifyServerPublicKeyUrl) {
                throw new Error('Public key URL is required for encrypted dashboard actions.');
            }

            return HybridCryptoBrowser.encryptData(data, {
                publicKeyUrl: verifyServerPublicKeyUrl,
                kdfInfoPrefix: 'web-login-v1',
            });
        }

        async function buildEpassEncryptedPayload(data) {
            if (!epassPasswordChangePublicKeyUrl) {
                throw new Error('ePass public key URL is required for password change verification.');
            }

            return HybridCryptoBrowser.encryptData(data, {
                publicKeyUrl: epassPasswordChangePublicKeyUrl,
                kdfInfoPrefix: 'laravel-hybrid-crypto:v1',
            });
        }

        async function buildDeleteEncryptedPayload(data) {
            if (!deletePublicKeyUrl) {
                throw new Error('Public key URL is required for encrypted delete actions.');
            }

            return HybridCryptoBrowser.encryptData(data, {
                publicKeyUrl: deletePublicKeyUrl,
                kdfInfoPrefix: 'web-login-v1',
            });
        }

        async function togglePasswordLogin(enabled) {
            const checkbox = document.getElementById('password_login_checkbox');
            if (!checkbox) return;

            if (!passportLinked || !canTogglePasswordLogin) {
                showProfileToast('✗ Link your passport first to manage password login settings.', false);
                checkbox.checked = !enabled;
                return;
            }

            if (!passwordLoginEncryptedUrl) {
                showProfileToast('✗ Password login is managed by the host Laravel application.', false);
                checkbox.checked = !enabled;
                return;
            }

            const originalState = !enabled;
            checkbox.disabled = true;

            try {
                const encryptedPayload = await buildHostEncryptedPayload({
                    password_login_enabled: enabled,
                });

                const response = await fetch(passwordLoginEncryptedUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify(encryptedPayload)
                });

                const data = await response.json();
                if (!response.ok || data.success !== true) {
                    throw new Error(data.message || 'Failed to update password login setting.');
                }

                window.location.reload();
            } catch (error) {
                checkbox.checked = originalState;
                checkbox.disabled = false;
                showProfileToast('✗ ' + error.message, false);
            }
        }

        function validatePasswordInput(password) {
            return password.length >= 8
                && /[a-z]/.test(password)
                && /[A-Z]/.test(password)
                && /\d/.test(password)
                && /[^A-Za-z\d]/.test(password);
        }

        function toggleSettingsMenu(forceOpen = null) {
            const menu = document.getElementById('settings-menu');
            const toggle = document.getElementById('settings-toggle');
            if (!menu || !toggle) return;

            const shouldOpen = forceOpen === null ? menu.classList.contains('hidden') : forceOpen;
            menu.classList.toggle('hidden', !shouldOpen);
            toggle.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
        }

        function closeModalFromBackdrop(event, backdropId) {
            if (event.target.id === backdropId) {
                document.getElementById(backdropId)?.classList.add('hidden');
            }
        }

        function openPasswordModal() {
            if (!passportLinked) {
                showProfileToast('✗ Link your passport first to change your password.', false);
                return;
            }

            toggleSettingsMenu(false);
            document.getElementById('password-modal-backdrop')?.classList.remove('hidden');
            const formPanel = document.getElementById('password-form-panel');
            if (formPanel) {
                formPanel.classList.remove('hidden');
                formPanel.style.display = 'grid';
            }
            const changePanel = document.getElementById('password-change-panel');
            if (changePanel) {
                changePanel.classList.add('hidden');
                changePanel.style.display = 'none';
            }

            const titleNode = document.getElementById('password-modal-title');
            if (titleNode) titleNode.textContent = 'Change Password';
            const copyNode = document.getElementById('password-modal-copy');
            if (copyNode) {
                copyNode.textContent = passportLinked
                    ? 'Enter your new password, then scan with ePass to verify ownership.'
                    : 'Create a strong password for this account.';
            }

            const button = document.getElementById('password-submit-btn');
            if (button) {
                button.classList.remove('hidden');
                button.disabled = false;
                button.textContent = passportLinked ? 'Verify & Save Password' : 'Save Password';
            }
        }

        function closePasswordModal() {
            document.getElementById('password-modal-backdrop')?.classList.add('hidden');

            // ── Reset ePass verification state ─────────────────────────────────────
            // Null the instance so the next open re-creates it with a fresh QR session.
            passwordChangeEpass = null;
            pendingPasswordChangePayload = null;

            // Restore the ePass form panel and hide the verify panel.
            const changePanel = document.getElementById('password-change-panel');
            if (changePanel) {
                changePanel.classList.add('hidden');
                changePanel.style.display = 'none';
            }
            const formPanel = document.getElementById('password-form-panel');
            if (formPanel) {
                formPanel.classList.remove('hidden');
                formPanel.style.display = 'grid';
            }

            const titleNode = document.getElementById('password-modal-title');
            if (titleNode) titleNode.textContent = 'Change Password';
            const copyNode = document.getElementById('password-modal-copy');
            if (copyNode) {
                copyNode.textContent = passportLinked
                    ? 'Enter your new password, then scan with ePass to verify ownership.'
                    : 'Create a strong password for this account.';
            }

            const button = document.getElementById('password-submit-btn');
            if (button) {
                button.classList.remove('hidden');
                button.disabled = false;
                button.textContent = passportLinked ? 'Verify & Save Password' : 'Save Password';
            }

            // Reset QR UI elements.
            document.getElementById('password-change-qr-wrap')?.classList.add('hidden');
            document.getElementById('password-change-refresh')?.classList.add('hidden');
            const qrStep = document.getElementById('password-change-qr-step');
            if (qrStep) qrStep.innerText = 'Initializing';
            const statusNode = document.getElementById('password-change-status');
            if (statusNode) statusNode.innerText = 'Preparing secure passport verification...';

            // Clear password fields and mismatch/strength messages.
            const pwdField = document.getElementById('new-password');
            const confField = document.getElementById('new-password-confirmation');
            if (pwdField) pwdField.value = '';
            if (confField) confField.value = '';
            document.getElementById('password-mismatch-msg')?.classList.add('hidden');
            document.getElementById('password-strength-msg')?.classList.add('hidden');
        }

        function openDeleteModal() {
            toggleSettingsMenu(false);
            document.getElementById('delete-confirmation-input').value = '';
            document.getElementById('delete-modal-backdrop')?.classList.remove('hidden');
        }

        function closeDeleteModal() {
            document.getElementById('delete-modal-backdrop')?.classList.add('hidden');
        }

        let passwordChangeEpass = null;
        let pendingPasswordChangePayload = null;

        // ── ePass Password Verification Flow ─────────────────────────────────
        // The function name "startPasswordVerification" is customizable —
        // rename it to anything you like, but update the call in
        // submitPasswordChangeWithEpass() below to match.
        // Only the EPassAuth.mount() call and its options are required
        // by the ePass SDK.
        async function startPasswordVerification() {
            if (!passwordChangeEpass) {
                passwordChangeEpass = window.EPassAuth.mount({
                    prefix: 'password-change',  // <-- prefix must match the x-epass::qr-panel prefix attribute
                    flow: 'verify_passport',
                    initialStatus: 'Preparing secure passport verification...',
                    getFinalPayload() {
                        return pendingPasswordChangePayload;
                    },
                    async onSuccess(response) {
                        const statusNode = document.getElementById('password-change-status');
                        if (statusNode) statusNode.innerText = 'ePass verified. Saving password...';
                        await submitPasswordChange();
                    }
                });
            }

            await passwordChangeEpass.start();
        }

        async function submitPasswordChangeWithEpass() {
            const button = document.getElementById('password-submit-btn');
            const password = document.getElementById('new-password')?.value ?? '';
            const confirmation = document.getElementById('new-password-confirmation')?.value ?? '';

            // Check mismatch first
            const mismatchMsg = document.getElementById('password-mismatch-msg');
            if (password !== confirmation) {
                mismatchMsg?.classList.remove('hidden');
                showProfileToast('\u2715 Passwords do not match.', false);
                return;
            }
            mismatchMsg?.classList.add('hidden');

            const strengthMsg = document.getElementById('password-strength-msg');
            if (!validatePasswordInput(password)) {
                strengthMsg?.classList.remove('hidden');
                return;
            }
            strengthMsg?.classList.add('hidden');

            const originalText = button.textContent;
            button.disabled = true;
            button.textContent = 'Preparing ePass...';

            try {
                pendingPasswordChangePayload = await buildHostEncryptedPayload({
                    new_password: password,
                    new_password_confirmation: confirmation,
                });

                // Update modal header copy for verification step
                const copyNode = document.getElementById('password-modal-copy');
                if (copyNode) {
                    copyNode.textContent = 'Scan the QR code with your ePass Authenticator to verify ownership.';
                }

                document.getElementById('password-form-panel')?.classList.add('hidden');
                button.disabled = false;
                button.textContent = originalText;
                button.classList.add('hidden');

                const changePanel = document.getElementById('password-change-panel');
                if (changePanel) {
                    changePanel.classList.remove('hidden');
                    changePanel.style.display = 'block';
                }

                await startPasswordVerification();
            } catch (error) {
                showProfileToast('✗ ' + error.message, false);
                button.disabled = false;
                button.textContent = originalText;
            }
        }

        async function submitPasswordChange() {
            if (!changePasswordEncryptedUrl) {
                showProfileToast('✗ Password change is not available in this mode.', false);
                return;
            }

            const button = document.getElementById('password-submit-btn');
            const password = document.getElementById('new-password')?.value ?? '';
            const confirmation = document.getElementById('new-password-confirmation')?.value ?? '';

            // Check mismatch first — independently of policy — so both errors are visible.
            const mismatchMsg = document.getElementById('password-mismatch-msg');
            if (password !== confirmation) {
                mismatchMsg?.classList.remove('hidden');
                showProfileToast('\u2715 Passwords do not match.', false);
                return;
            }
            mismatchMsg?.classList.add('hidden');

            const strengthMsg = document.getElementById('password-strength-msg');
            if (!validatePasswordInput(password)) {
                strengthMsg?.classList.remove('hidden');
                return;
            }
            strengthMsg?.classList.add('hidden');

            const idleText = passportLinked ? 'Verify & Save Password' : 'Save Password';
            button.disabled = true;
            button.textContent = 'Saving...';

            try {
                const encryptedPayload = await buildHostEncryptedPayload({
                    new_password: password,
                    new_password_confirmation: confirmation,
                });

                const response = await fetch(changePasswordEncryptedUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify(encryptedPayload),
                });

                const data = await response.json();
                if (!response.ok || data.success !== true) {
                    throw new Error(data.message || 'Failed to change password.');
                }

                document.getElementById('new-password').value = '';
                document.getElementById('new-password-confirmation').value = '';
                document.getElementById('password-mismatch-msg')?.classList.add('hidden');
                closePasswordModal();
                showProfileToast('✓ Password changed successfully.', true);
            } catch (error) {
                const statusNode = document.getElementById('password-change-status');
                if (statusNode) statusNode.innerText = 'Failed to save password: ' + error.message;
                const changePanel = document.getElementById('password-change-panel');
                if (changePanel) {
                    changePanel.classList.add('hidden');
                    changePanel.style.display = 'none';
                }
                const formPanel = document.getElementById('password-form-panel');
                if (formPanel) {
                    formPanel.classList.remove('hidden');
                    formPanel.style.display = 'grid';
                }
                button.classList.remove('hidden');
                showProfileToast('✗ ' + error.message, false);
            } finally {
                button.disabled = false;
                button.textContent = idleText;
            }
        }

        // ── Snapshot helpers ──────────────────────────────────────────────────

        function takeSnapshot() {
            const fields = {};
            document.querySelectorAll('[data-field]').forEach(el => {
                if (el.tagName === 'SPAN' || el.tagName === 'DIV') {
                    fields[el.dataset.field] = el.textContent;
                }
            });
            return {
                fields,
                avatarSrc: document.getElementById('profile-avatar-preview').src,
            };
        }

        function restoreSnapshot() {
            if (!profileSnapshot) return;
            Object.entries(profileSnapshot.fields).forEach(([field, text]) => {
                document.querySelectorAll(`[data-field="${field}"]`).forEach(el => {
                    if (el.tagName === 'SPAN' || el.tagName === 'DIV') el.textContent = text;
                });
            });
            document.getElementById('profile-avatar-preview').src = profileSnapshot.avatarSrc;
        }

        // ── Edit mode ─────────────────────────────────────────────────────────

        function toggleProfileEdit() {
            if (!packageAccountPersisted) {
                showProfileToast('✗ Link your ePass identity before editing the package profile.', false);
                return;
            }
            profileSnapshot = takeSnapshot(); // snapshot BEFORE any edits
            profileEditMode = true;
            document.querySelectorAll('.profile-view-mode').forEach(el => el.classList.add('hidden'));
            document.querySelectorAll('.profile-edit-mode').forEach(el => el.classList.remove('hidden'));
            const saveRow = document.getElementById('profile-save-row');
            if (saveRow) { saveRow.classList.remove('hidden'); saveRow.style.display = 'flex'; }
            const btn = document.getElementById('profile-edit-toggle');
            btn.textContent = 'Editing…'; btn.className = 'btn btn-neutral'; btn.disabled = true;
        }

        function cancelProfileEdit() {
            restoreSnapshot(); // revert UI to pre-edit state
            profileSnapshot = null;
            profileEditMode = false;
            const imgInput = document.getElementById('profile-image-input');
            if (imgInput) imgInput.value = ''; // clear file selection
            document.querySelectorAll('.profile-view-mode').forEach(el => el.classList.remove('hidden'));
            document.querySelectorAll('.profile-edit-mode').forEach(el => el.classList.add('hidden'));
            const saveRow = document.getElementById('profile-save-row');
            if (saveRow) saveRow.classList.add('hidden');
            const btn = document.getElementById('profile-edit-toggle');
            btn.textContent = 'Edit Profile'; btn.className = 'btn btn-primary'; btn.disabled = false;
        }

        // ── Save ─────────────────────────────────────────────────────────────

        async function saveProfile() {
            if (!packageAccountPersisted) {
                showProfileToast('✗ Link your ePass identity before editing the package profile.', false);
                return;
            }
            const btn = document.getElementById('profile-save-btn');
            const originalBtnText = btn.textContent;
            btn.disabled = true;
            btn.textContent = 'Saving...';

            const formData = new FormData();
            document.querySelectorAll('input.profile-edit-mode[data-field]').forEach(el => {
                const field = el.dataset.field;
                if (!field) return;
                const value = (el.value ?? '').trim();
                if (field === 'languages_spoken' || field === 'communication_preferences') {
                    const arr = value ? value.split(',').map(s => s.trim()).filter(s => s.length > 0) : [];
                    arr.forEach(item => {
                        formData.append(field + '[]', item);
                    });
                } else {
                    formData.append(field, value);
                }
            });

            // Collect the marital_status select separately (not an input)
            const maritalSelect = document.getElementById('marital-status-select');
            if (maritalSelect) {
                formData.append('marital_status', maritalSelect.value);
            }

            const imageInput = document.getElementById('profile-image-input');
            const hasNewImage = imageInput && imageInput.files[0];

            // Capture the blob URL already showing in the avatar (set by previewSelectedImage)
            // We keep this after save — avoids fetching the server path (which may 403).
            const localBlobSrc = hasNewImage
                ? document.getElementById('profile-avatar-preview').src
                : null;

            if (hasNewImage) {
                formData.append('face_image', imageInput.files[0]);
            }

            try {
                const res = await fetch('{{ Route::has("customer.profile.update") ? route("customer.profile.update") : url("/customer/profile/update") }}', {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    body: formData,
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    // Show field-level errors if available (422 response)
                    if (data.errors) {
                        const msgs = Object.entries(data.errors)
                            .map(([field, errs]) => `${field}: ${errs.join(', ')}`)
                            .join('\n');
                        throw new Error(msgs);
                    }
                    throw new Error(data.message || 'Save failed.');
                }

                // ── Success: update all display elements AND form fields from server ─────
                if (data.profile) {
                    document.querySelectorAll('[data-field]').forEach(el => {
                        const field = el.dataset.field;
                        if (!field) return;

                        if (data.profile[field] !== undefined) {
                            const newValue = data.profile[field] || '';
                            let displayText = '';
                            if (Array.isArray(newValue)) {
                                displayText = newValue.join(', ');
                            } else {
                                displayText = newValue.toString();
                            }

                            if (el.tagName === 'SPAN' || el.tagName === 'DIV') {
                                el.textContent = displayText || 'Not set';
                            } else if (el.tagName === 'INPUT') {
                                el.value = displayText;
                            }
                        }
                    });

                    // Also sync the marital status select
                    if (maritalSelect && data.profile.marital_status !== undefined) {
                        maritalSelect.value = data.profile.marital_status || '';
                    }
                }

                // ── Image: keep local blob URL — don't load the server path ──
                // Server path works once `php artisan storage:link` is run;
                // blob URL already looks correct in the UI right now.
                if (localBlobSrc) {
                    document.getElementById('profile-avatar-preview').src = localBlobSrc;
                }

                // Advance snapshot so a subsequent Cancel keeps the new state
                profileSnapshot = takeSnapshot();
                if (localBlobSrc) profileSnapshot.avatarSrc = localBlobSrc;

                if (imageInput) imageInput.value = '';

                showProfileToast('✓ Profile saved successfully.', true);
                cancelProfileEdit();

            } catch (err) {
                // ── Failure: revert text fields AND avatar to pre-edit state ──
                restoreSnapshot();
                if (imageInput) imageInput.value = '';
                showProfileToast('✗ ' + err.message, false);
            } finally {
                btn.disabled = false;
                btn.textContent = originalBtnText;
            }
        }

        // ── Visibility toggles ────────────────────────────────────────────────

        async function toggleVisibility(field, enabled) {
            if (!packageAccountPersisted) {
                showProfileToast('✗ Link your ePass identity before changing profile visibility.', false);
                document.querySelectorAll(`[data-visibility="${field}"]`).forEach(cb => { cb.checked = !enabled; });
                return;
            }
            try {
                const res = await fetch('{{ Route::has("customer.profile.visibility") ? route("customer.profile.visibility") : url("/customer/profile/visibility") }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    body: JSON.stringify({ [field]: enabled }),
                });
                const data = await res.json();
                if (!res.ok || !data.success) throw new Error(data.message || 'Toggle failed.');
                showProfileToast('✓ Visibility updated.', true);
            } catch (err) {
                showProfileToast('✗ ' + err.message, false);
                document.querySelectorAll(`[data-visibility="${field}"]`).forEach(cb => { cb.checked = !enabled; });
            }
        }

        // ── Image preview (instant, client-side blob) ─────────────────────────

        function previewSelectedImage(input) {
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('profile-avatar-preview').src = e.target.result;
                };
                reader.readAsDataURL(input.files[0]);
            }
        }

        // ── Toast ─────────────────────────────────────────────────────────────

        function showProfileToast(msg, success) {
            const toast = document.getElementById('profile-toast');
            toast.textContent = msg;
            toast.style.background = success ? '#ecfdf3' : '#fef2f2';
            toast.style.border     = `1px solid ${success ? '#86efac' : '#fecaca'}`;
            toast.style.color      = success ? '#166534' : '#991b1b';
            toast.classList.remove('hidden');
            clearTimeout(toast._timer);
            toast._timer = setTimeout(() => toast.classList.add('hidden'), 4000);
        }

        async function submitDeleteAccount() {
            const confirmation = document.getElementById('delete-confirmation-input')?.value ?? '';
            const button = document.getElementById('delete-account-btn');
            const originalText = button ? button.textContent : '';
            if (button) {
                button.disabled = true;
                button.textContent = 'Deleting...';
            }

            try {
                const encryptedPayload = await buildDeleteEncryptedPayload({
                    delete_confirmation: confirmation,
                });

                const response = await fetch('{{ Route::has("customer.account.destroy") ? route("customer.account.destroy") : route("host.account.destroy") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify(encryptedPayload),
                });

                const data = await response.json();
                if (!response.ok || data.success !== true) {
                    if (data.errors && data.errors.delete_confirmation && data.errors.delete_confirmation[0]) {
                        throw new Error(data.errors.delete_confirmation[0]);
                    }
                    throw new Error(data.message || 'Failed to delete account.');
                }

                window.location.href = data.redirect || @json($fallbackRedirectUrl);
            } catch (error) {
                showProfileToast('✗ ' + error.message, false);
                if (button) {
                    button.disabled = false;
                    button.textContent = originalText;
                }
            }
        }

        // ── ePass Link Flow ──────────────────────────────────────────────────
        // The function name "initEpassLinkFlow" is optional — rename it to
        // anything you like. Only the EPassAuth.mount() call and its options
        // are required by the ePass SDK.
        //notice those function  need to be called or they will execute automatically until  x-epass available we will see the changes
        (function initEpassLinkFlow() {
            const linked = @json($passportLinked);
            if (linked) {
                return;
            }

            window.EPassAuth.mount({
                prefix: 'epass-link',  // <-- prefix must match the x-epass::qr-panel prefix attribute
                flow: 'link',
                initialStatus: 'Preparing secure session...',
            });
        })();

        document.addEventListener('click', function (event) {
            const shell = document.querySelector('.settings-shell');
            if (!shell || shell.contains(event.target)) {
                return;
            }

            toggleSettingsMenu(false);
        });

        window.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                window.location.replace('/host/login');
            }
        });
    </script>
</body>
</html>
