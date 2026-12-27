<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Register - ePass' }}</title>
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
            padding: 2rem 0;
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
        .form-control.is-invalid {
            border-color: var(--error);
        }
        .form-control.is-invalid:focus {
            border-color: var(--error);
            box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.15);
        }
        .field-hint {
            color: var(--error);
            font-size: 0.8125rem;
            margin-top: 0.375rem;
            display: none;
        }
        .field-hint.is-visible {
            display: block;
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
        <h1>Create an Account</h1>

        <div class="security-badge">
            🔒 <strong>Secure Registration</strong><br>
            Your credentials are encrypted end-to-end with hybrid crypto before leaving your browser.
        </div>

        <form id="secure-register-form">
            <div class="form-group">
                <label for="register-name">Full Name</label>
                <input id="register-name" type="text" class="form-control" required autofocus>
            </div>

            <div class="form-group">
                <label for="register-email">Email Address</label>
                <input id="register-email" type="email" class="form-control" required>
            </div>

            <div class="form-group">
                <label for="register-password">Password</label>
                <input id="register-password" type="password" class="form-control" required>
            </div>

            <div class="form-group">
                <label for="register-password-confirmation">Confirm Password</label>
                <input id="register-password-confirmation" type="password" class="form-control" required aria-describedby="password-mismatch-hint">
                <div id="password-mismatch-hint" class="field-hint" aria-live="polite"></div>
            </div>

            <div id="auth-error" class="error"></div>

            <button type="submit" id="register-submit" class="btn mt-4">Register</button>
        </form>

        <div class="text-center mt-4" style="font-size: 0.875rem; color: var(--muted);">
            Already have an account? <a href="{{ $loginUrl ?? (($isCustomer ?? false) ? route('customer.login') : route('host.login')) }}" class="link">Login</a>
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
            console.info('[ePass register] parsing response', {
                status: response.status,
                ok: response.ok,
                contentType,
                url: response.url
            });

            if (contentType.includes('application/json')) {
                const json = await response.json();
                console.info('[ePass register] parsed json response', json);
                return json;
            }

            const text = await response.text();
            console.warn('[ePass register] non-json response body', {
                status: response.status,
                textPreview: text ? text.slice(0, 500) : '',
            });

            if (response.status === 429) {
                return {
                    success: false,
                    message: 'Too many registration attempts. Please wait a minute and try again.'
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

        const passwordInput = document.getElementById('register-password');
        const passwordConfirmInput = document.getElementById('register-password-confirmation');
        const passwordMismatchHint = document.getElementById('password-mismatch-hint');
        let confirmTouched = false;

        function updatePasswordMismatchState(forceShow = false) {
            const password = passwordInput.value;
            const confirmValue = passwordConfirmInput.value;
            const shouldCheck = forceShow || confirmTouched || confirmValue.length > 0;
            const hasMismatch = shouldCheck && confirmValue.length > 0 && password !== confirmValue;

            if (hasMismatch) {
                passwordMismatchHint.textContent = 'Passwords do not match.';
                passwordMismatchHint.classList.add('is-visible');
                passwordConfirmInput.classList.add('is-invalid');
                passwordConfirmInput.setAttribute('aria-invalid', 'true');
            } else {
                passwordMismatchHint.textContent = '';
                passwordMismatchHint.classList.remove('is-visible');
                passwordConfirmInput.classList.remove('is-invalid');
                passwordConfirmInput.removeAttribute('aria-invalid');
            }

            return !hasMismatch;
        }

        passwordInput.addEventListener('input', () => updatePasswordMismatchState(false));
        passwordInput.addEventListener('blur', () => updatePasswordMismatchState(false));
        passwordConfirmInput.addEventListener('input', () => updatePasswordMismatchState(false));
        passwordConfirmInput.addEventListener('blur', () => {
            confirmTouched = true;
            updatePasswordMismatchState(false);
        });

        document.getElementById('secure-register-form').addEventListener('submit', async (event) => {
            event.preventDefault();
            const errorEl = document.getElementById('auth-error');
            const submitBtn = document.getElementById('register-submit');
            const name = document.getElementById('register-name').value.trim();
            const email = document.getElementById('register-email').value.trim();
            const password = passwordInput.value;
            const password_confirmation = passwordConfirmInput.value;

            console.info('[ePass register] submit started');
            errorEl.style.display = 'none';

            if (password !== password_confirmation) {
                confirmTouched = true;
                passwordMismatchHint.textContent = 'Passwords do not match.';
                passwordMismatchHint.classList.add('is-visible');
                passwordConfirmInput.classList.add('is-invalid');
                passwordConfirmInput.setAttribute('aria-invalid', 'true');
                errorEl.textContent = 'Passwords do not match.';
                errorEl.style.display = 'block';
                passwordConfirmInput.focus();
                return;
            }

            updatePasswordMismatchState(false);
            submitBtn.disabled = true;
            submitBtn.innerText = 'Encrypting & Registering...';

            try {
                console.info('[ePass register] encrypting payload');
                const encrypted = await encryptAuthPayload({ name, email, password, password_confirmation });
                console.info('[ePass register] payload encrypted', {
                    hasEncrypted: !!encrypted.encrypted,
                    hasIv: !!encrypted.iv,
                    hasClientPublic: !!encrypted.client_public
                });

                console.info('[ePass register] sending encrypted register request');
                const registerUrl = '{{ $registerUrl ?? route("host.auth.register-encrypted") }}';
                let response;
                try {
                    response = await fetch(registerUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-Host-Client': 'browser',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify(encrypted)
                    });
                } catch (networkError) {
                    console.error('[ePass register] register request network error', {
                        registerUrl,
                        error: networkError
                    });
                    throw networkError;
                }

                const data = await parseApiResponse(response);
                console.info('[ePass register] register response received', {
                    status: response.status,
                    ok: response.ok,
                    data
                });

                if (!response.ok || data.success !== true) {
                    if (data.errors) {
                        const firstError = Object.values(data.errors)[0][0];
                        throw new Error(firstError);
                    }
                    throw new Error(data.message || 'Registration failed.');
                }

                // Redirect on success
                console.info('[ePass register] redirecting', data.redirect || @json($dashboardUrl ?? \Ghazali\EPassPackage\Support\EpassDashboardRouteResolver::resolveUrl($dashboardAlias ?? 'user_alias')));
                window.location.href = data.redirect || @json($dashboardUrl ?? \Ghazali\EPassPackage\Support\EpassDashboardRouteResolver::resolveUrl($dashboardAlias ?? 'user_alias'));
            } catch (error) {
                console.error('[ePass register] failed', error);
                errorEl.textContent = error.message;
                errorEl.style.display = 'block';
                submitBtn.disabled = false;
                submitBtn.innerText = 'Register';
            }
        });
    </script>
</body>
</html>
