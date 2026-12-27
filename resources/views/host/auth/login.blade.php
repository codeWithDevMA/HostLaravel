<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Login - ePass' }}</title>
    <style>
        :root {
            --bg: #f8fafc;
            --surface: #ffffff;
            --text: #0f172a;
            --muted: #64748b;
            --primary: #3b82f6;
            --primary-hover: #2563eb;
            --border: #e2e8f0;
            --error: #ef4444;
        }
        body {
            font-family: 'Inter', system-ui, sans-serif;
            background: var(--bg);
            color: var(--text);
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
        }
        .card {
            background: var(--surface);
            padding: 2rem;
            border-radius: 1rem;
            box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
            width: 100%;
            max-width: 400px;
        }
        .card h1 {
            margin-top: 0;
            font-size: 1.5rem;
            text-align: center;
            color: var(--text);
        }
        .form-group {
            margin-bottom: 1rem;
        }
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            font-size: 0.875rem;
        }
        .form-control {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid var(--border);
            border-radius: 0.5rem;
            box-sizing: border-box;
            font-size: 1rem;
        }
        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
        .btn {
            display: block;
            width: 100%;
            padding: 0.75rem;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 0.5rem;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s;
        }
        .btn:hover {
            background: var(--primary-hover);
        }
        .btn:disabled {
            opacity: 0.7;
            cursor: not-allowed;
        }
        .error {
            color: var(--error);
            font-size: 0.875rem;
            margin-top: 0.5rem;
            display: none;
            text-align: center;
        }
        .text-center {
            text-align: center;
        }
        .mt-4 {
            margin-top: 1rem;
        }
        .link {
            color: var(--primary);
            text-decoration: none;
        }
        .link:hover {
            text-decoration: underline;
        }
        .security-badge {
            background: #ecfdf3;
            border: 1px solid #86efac;
            color: #166534;
            padding: 0.75rem;
            border-radius: 0.5rem;
            font-size: 0.875rem;
            margin-bottom: 1.5rem;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="card">
        <h1>Welcome Back</h1>

        <div class="security-badge">
            🔒 <strong>Secure Login</strong><br>
            Your credentials are encrypted end-to-end with hybrid crypto before leaving your browser.
        </div>

        <form id="secure-login-form">
            <div class="form-group">
                <label for="login-email">Email Address</label>
                <input id="login-email" type="email" class="form-control" required autofocus>
            </div>

            <div class="form-group">
                <label for="login-password">Password</label>
                <input id="login-password" type="password" class="form-control" required>
            </div>

            <div class="form-group" style="display: flex; align-items: center; gap: 0.5rem;">
                <input type="checkbox" id="login-remember">
                <label for="login-remember" style="margin-bottom: 0;">Remember me</label>
            </div>

            <div id="auth-error" class="error"></div>

            <button type="submit" id="login-submit" class="btn mt-4">Login</button>
        </form>

        <div class="text-center mt-4" style="font-size: 0.875rem; color: var(--muted);">
            Don't have an account? <a href="{{ $registerUrl ?? (($isCustomer ?? false) ? route('customer.register') : route('host.register')) }}" class="link">Register</a>
        </div>

        <div class="text-center mt-4" style="border-top: 1px solid var(--border); padding-top: 1rem;">
            <form action="{{ $dashboardUrl ?? (($isCustomer ?? false) ? route('customer.dashboard') : route('developer.dashboard')) }}" method="POST" style="margin:0;">
                @csrf
                <input type="hidden" name="intent" value="start">
                <input
                    type="hidden"
                    name="callback_host_model"
                    value="{{ $dashboardAlias ?? (($isCustomer ?? false) ? 'customer' : 'user_alias') }}"
                >
                <button type="submit" class="btn" style="background: #0f172a; color: #ffffff; display: flex; align-items: center; justify-content: center; gap: 0.5rem; text-decoration: none; width: 100%; border: none;">
                    🔑 Use ePass
                </button>
            </form>
        </div>
    </div>

    @include('hybrid-crypto::browser-adapter')

    <script>
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

        async function parseApiResponse(response) {
            const contentType = response.headers.get('content-type') || '';
            if (contentType.includes('application/json')) {
                return await response.json();
            }

            const text = await response.text();
            if (response.status === 429) {
                return {
                    success: false,
                    message: 'Too many login attempts. Please wait a minute and try again.'
                };
            }

            return {
                success: false,
                message: text && !text.startsWith('<!DOCTYPE')
                    ? text
                    : 'The server returned an unexpected response.',
            };
        }

        async function encryptAuthPayload(payload) {
            return HybridCryptoBrowser.encryptData(payload, {
                publicKeyUrl: '{{ $publicKeyUrl ?? route("host.auth.public-key") }}',
                kdfInfoPrefix: 'web-login-v1',
            });
        }

        document.getElementById('secure-login-form').addEventListener('submit', async (event) => {
            event.preventDefault();
            const errorEl = document.getElementById('auth-error');
            const submitBtn = document.getElementById('login-submit');

            errorEl.style.display = 'none';
            submitBtn.disabled = true;
            submitBtn.innerText = 'Encrypting & Logging in...';

            try {
                const email = document.getElementById('login-email').value.trim();
                const password = document.getElementById('login-password').value;
                const remember = document.getElementById('login-remember').checked;

                const encrypted = await encryptAuthPayload({ email, password, remember });

            const response = await fetch('{{ $loginUrl ?? route("host.auth.login-encrypted") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Host-Client': 'browser',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify(encrypted)
                });

                const data = await parseApiResponse(response);

                if (!response.ok || data.success !== true) {
                    throw new Error(data.message || 'Login failed.');
                }

                // Redirect on success
                window.location.href = data.redirect || @json($dashboardUrl ?? \Ghazali\EPassPackage\Support\EpassDashboardRouteResolver::resolveUrl($dashboardAlias ?? 'user_alias'));
            } catch (error) {
                errorEl.textContent = error.message;
                errorEl.style.display = 'block';
                submitBtn.disabled = false;
                submitBtn.innerText = 'Login';
            }
        });
    </script>
</body>
</html>
