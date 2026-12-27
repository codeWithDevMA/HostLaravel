<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ePass Identity Gateway - Select Portal</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #0f172a;
            --surface: #1e293b;
            --surface-hover: #273549;
            --border: #334155;
            --text-primary: #f8fafc;
            --text-muted: #94a3b8;
            --blue: #3b82f6;
            --blue-hover: #2563eb;
            --emerald: #10b981;
            --emerald-hover: #059669;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            background: linear-gradient(135deg, #0b1120 0%, #0f172a 50%, #1e1b4b 100%);
            color: var(--text-primary);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .portal-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 20px;
            box-shadow: 0 20px 40px -15px rgba(0, 0, 0, 0.5), 0 0 0 1px rgba(255, 255, 255, 0.05);
            width: 100%;
            max-width: 440px;
            padding: 40px 32px;
            text-align: center;
        }

        .icon-wrap {
            width: 56px;
            height: 56px;
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            border-radius: 16px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 20px;
            box-shadow: 0 8px 20px rgba(59, 130, 246, 0.35);
        }

        h1 {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 8px;
            color: #ffffff;
            letter-spacing: -0.02em;
        }

        p.subtitle {
            color: var(--text-muted);
            font-size: 0.875rem;
            margin-bottom: 28px;
        }

        .btn-group {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            width: 100%;
            padding: 16px 20px;
            border-radius: 14px;
            font-size: 1rem;
            font-weight: 600;
            text-decoration: none;
            color: #ffffff;
            transition: all 0.2s ease;
            border: none;
            cursor: pointer;
        }

        .btn-developer {
            background: var(--blue);
            box-shadow: 0 4px 14px rgba(59, 130, 246, 0.35);
        }

        .btn-developer:hover {
            background: var(--blue-hover);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(59, 130, 246, 0.45);
        }

        .btn-customer {
            background: var(--emerald);
            box-shadow: 0 4px 14px rgba(16, 185, 129, 0.35);
        }

        .btn-customer:hover {
            background: var(--emerald-hover);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(16, 185, 129, 0.45);
        }

        .btn-airport {
            background: linear-gradient(135deg, #0284c7, #38bdf8);
            box-shadow: 0 4px 14px rgba(56, 189, 248, 0.35);
        }

        .btn-airport:hover {
            background: linear-gradient(135deg, #0369a1, #0ea5e9);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(56, 189, 248, 0.45);
        }

        .auth-footer {
            margin-top: 24px;
            padding-top: 20px;
            border-top: 1px solid var(--border);
            font-size: 0.8125rem;
            color: var(--text-muted);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .auth-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
            background: rgba(255, 255, 255, 0.06);
            color: #cbd5e1;
        }

        .logout-link {
            color: #f87171;
            text-decoration: none;
            font-weight: 500;
            transition: color 0.15s;
        }

        .logout-link:hover {
            color: #ef4444;
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="portal-card">
        <div class="icon-wrap">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                <circle cx="12" cy="11" r="3"/>
            </svg>
        </div>

        <h1>ePass Identity Gateway</h1>
        <p class="subtitle">Select your portal to continue</p>

        <div class="btn-group">
            <a href="{{ route('airport.mode') }}" class="btn btn-airport">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M17.8 19.2 16 11l3.5-3.5C21 6 21.5 4 21 3c-1-.5-3 0-4.5 1.5L13 8 4.8 6.2c-.5-.1-.9.1-1.1.5l-.3.5c-.2.5-.1 1 .3 1.3L9 12l-2 3H4l-1 1 3 2 2 3 1-1v-3l3-2 3.5 5.3c.3.4.8.5 1.3.3l.5-.2c.4-.3.6-.7.5-1.2z"/>
                </svg>
                Airport Gate Portal
            </a>

            <a href="{{ Auth::guard('customer')->check() ? route('customer.dashboard') : route('customer.login') }}" class="btn btn-customer">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                    <circle cx="12" cy="7" r="4"></circle>
                </svg>
                Customer Portal
            </a>

            <a href="{{ Auth::guard('web')->check() ? route('developer.dashboard') : route('host.login') }}" class="btn btn-developer">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="16 18 22 12 16 6"></polyline>
                    <polyline points="8 6 2 12 8 18"></polyline>
                </svg>
                Developer Portal
            </a>
        </div>

        @if(Auth::guard('web')->check() || Auth::guard('customer')->check())
            <div class="auth-footer">
                <div class="auth-badge">
                    @if(Auth::guard('web')->check())
                        ● Developer Active
                    @elseif(Auth::guard('customer')->check())
                        ● Customer Active
                    @endif
                </div>
                <a href="{{ route('logout') }}" class="logout-link">Logout</a>
            </div>
        @endif
    </div>
</body>
</html>
