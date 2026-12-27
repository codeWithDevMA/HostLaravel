<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Airport Mode - FastGate ePass Clearance</title>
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
            padding: 40px 24px 60px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: var(--text);
            background:
                radial-gradient(circle at top left, rgba(37, 99, 235, 0.14), transparent 28%),
                radial-gradient(circle at bottom right, rgba(5, 150, 105, 0.12), transparent 30%),
                linear-gradient(180deg, var(--bg-a) 0%, var(--bg-b) 100%);
        }

        .shell {
            max-width: 1100px;
            margin: 0 auto;
            display: grid;
            gap: 20px;
        }

        /* Top Bar */
        .airport-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: rgba(255, 255, 255, 0.92);
            border: 1px solid rgba(148, 163, 184, 0.25);
            border-radius: 20px;
            padding: 14px 20px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.06);
            flex-wrap: wrap;
            gap: 12px;
        }

        .airport-logo-group {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .airport-icon {
            width: 38px;
            height: 38px;
            background: linear-gradient(135deg, #2563eb, #38bdf8);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 18px;
            box-shadow: 0 4px 14px rgba(37, 99, 235, 0.3);
        }

        .flight-tags {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 13px;
            font-weight: 700;
        }

        .flight-tag {
            background: #eff6ff;
            color: #1e40af;
            border: 1px solid #bfdbfe;
            padding: 6px 12px;
            border-radius: 999px;
        }

        /* Hero Banner with the Required Slogan */
        .hero {
            background: linear-gradient(135deg, #ffffff 0%, #f0fdf4 100%);
            border: 1px solid rgba(16, 185, 129, 0.3);
            border-radius: 28px;
            padding: 28px 32px;
            box-shadow: var(--shadow);
            position: relative;
        }

        .hero h1 {
            margin: 0 0 10px;
            font-size: clamp(1.6rem, 3vw, 2.2rem);
            color: #0f172a;
            line-height: 1.2;
        }

        .hero p {
            margin: 0;
            color: var(--muted);
            line-height: 1.6;
            font-size: 15px;
            max-width: 800px;
        }

        /* Cards & Details (Matching Customer Dashboard Exactly) */
        .card {
            background: var(--card);
            border: 1px solid rgba(148, 163, 184, 0.22);
            border-radius: 28px;
            box-shadow: var(--shadow);
            padding: 24px;
        }

        .card h2 { margin: 0 0 8px; font-size: 1.15rem; color: #0f172a; }
        .card p { margin: 0 0 16px; color: var(--muted); line-height: 1.6; font-size: 14px; }

        .details { display: grid; gap: 12px; }
        .row {
            display: grid;
            grid-template-columns: minmax(140px, 200px) minmax(0, 1fr);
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

        .btn {
            border: none; border-radius: 14px; padding: 12px 20px;
            cursor: pointer; text-decoration: none; font-weight: 800;
            font-size: 14px; transition: transform 0.15s ease, box-shadow 0.15s ease;
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
        }
        .btn:hover { transform: translateY(-1px); }
        .btn-primary { background: var(--blue); color: #fff; box-shadow: 0 14px 30px rgba(37,99,235,0.22); }
        .btn-success { background: var(--green); color: #fff; box-shadow: 0 14px 30px rgba(5,150,105,0.22); }
        .btn-neutral { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        .btn:disabled { opacity: 0.5; cursor: not-allowed; transform: none; box-shadow: none; }

        .pill {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 6px 12px; border-radius: 999px;
            font-size: 12px; font-weight: 800; letter-spacing: 0.04em; text-transform: uppercase;
        }
        .pill.ok { background: #ecfdf3; color: #166534; border: 1px solid #86efac; }
        .pill.neutral { background: #f8fafc; color: #475569; border: 1px solid #cbd5e1; }

        /* Hide hidden panels until toggled */
        .hidden { display: none !important; }

        /* Moon Visa Card */
        .visa-box {
            background: linear-gradient(135deg, #f0fdf4 0%, #e0f2fe 100%);
            border: 1px solid #7dd3fc;
            border-radius: 20px;
            padding: 24px;
            margin-top: 16px;
        }

        .visa-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 16px;
        }

        .visa-title {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 1.25rem;
            font-weight: 800;
            color: #0f172a;
        }

        .visa-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 12px;
            border-top: 1px solid #bae6fd;
            padding-top: 16px;
        }

        /* Onboarding Clearance Banner */
        .clearance-banner {
            background: linear-gradient(135deg, #059669 0%, #10b981 100%);
            color: #ffffff;
            border-radius: 24px;
            padding: 28px;
            text-align: center;
            box-shadow: 0 20px 50px rgba(5, 150, 105, 0.25);
            margin-top: 20px;
        }

        .clearance-stamp {
            display: inline-block;
            border: 2px dashed rgba(255, 255, 255, 0.8);
            padding: 6px 20px;
            border-radius: 8px;
            font-weight: 800;
            letter-spacing: 0.1em;
            margin-bottom: 12px;
            font-size: 1.1rem;
        }

        .status-alert {
            margin-top: 14px;
            padding: 12px 16px;
            border-radius: 14px;
            font-size: 13px;
            line-height: 1.5;
            display: none;
        }
        .status-alert.show { display: block; }
        .status-alert.info { background: #eff6ff; border: 1px solid #bfdbfe; color: #1d4ed8; }
        .status-alert.success { background: #ecfdf3; border: 1px solid #86efac; color: #166534; }
        .status-alert.error { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
    </style>
</head>
<body>

<div class="shell">

    {{-- Top Flight Status Bar --}}
    <div class="airport-topbar">
        <div class="airport-logo-group">
            <div class="airport-icon">✈</div>
            <div>
                <strong style="font-size:15px; color:#0f172a;">FastGate Airport Terminal</strong>
                <div style="font-size:12px; color:var(--muted);">Paperless Biometric Gate Verification</div>
            </div>
        </div>

        <div class="flight-tags">
            <span class="flight-tag">Flight: {{ $traveler->flight_number ?? 'FL-MOON-01' }}</span>
            <span class="flight-tag">Destination: {{ $traveler->destination ?? 'Moon' }}</span>
            <span class="flight-tag">Gate: {{ $traveler->gate ?? 'Gate 42' }}</span>
            @if($passportLinked)
                <form action="{{ route('airport.traveler.reset') }}" method="POST" style="display:inline; margin:0;">
                    @csrf
                    <button type="submit" class="btn btn-neutral" style="padding:6px 14px; font-size:12px; border-radius:999px;" title="Process next traveler">
                        ↻ Process Next Traveler
                    </button>
                </form>
            @endif
        </div>
    </div>

    {{-- Hero Banner with Required Slogan --}}
    <section class="hero">
        <span class="pill ok" style="margin-bottom:12px;">Paperless Transit</span>
        <h1>You can travel just with ePass authenticator rather than a paper passport</h1>
        <p>
            Experience frictionless boarding. Scan the Airport Gate QR below with the <strong>Airport Gate Portal</strong> in your mobile app to unlock passport verification on your own phone, then let the agent check SOD and visas.
        </p>
    </section>

    {{-- ── 1. Airport Gate Token QR (Replaces host Start Linking) ── --}}
    @if(!$passportLinked)
        <section class="card" id="airport-gate-qr-card" style="border: 2px dashed #2563eb; background: #f0f9ff;">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:14px;flex-wrap:wrap;gap:12px;">
                <div>
                    <h2>Airport Gate Check-In QR</h2>
                    <p style="margin-bottom:0;">
                        One-time Gate Token for this counter. Scan with <strong>Airport Gate Portal</strong> on your phone to unlock ePass verification.
                    </p>
                </div>
                <span id="airport-gate-badge" class="pill {{ ($gateTokenStatus ?? 'issued') === 'claimed' ? 'ok' : 'neutral' }}">
                    {{ ($gateTokenStatus ?? 'issued') === 'claimed' ? '✓ Gate QR Scanned' : 'Waiting for Scan' }}
                </span>
            </div>

            <div style="display:flex;flex-wrap:wrap;gap:24px;align-items:center;justify-content:space-between;">
                <div style="background:#fff;border:1px solid #bfdbfe;border-radius:18px;padding:16px;min-width:252px;min-height:252px;display:flex;align-items:center;justify-content:center;">
                    <div id="airport-gate-qrcode"></div>
                    <div id="airport-gate-claimed-msg" style="display:none;text-align:center;max-width:220px;color:#166534;font-weight:700;font-size:14px;line-height:1.5;">
                        ✓ Gate QR scanned.<br>
                        <span style="font-weight:500;color:#475569;font-size:13px;">Waiting for traveler to finish biometrics...</span>
                    </div>
                </div>

                <div style="flex:1;min-width:240px;">
                    <div id="airport-gate-status" class="status-alert info show" style="margin:0 0 16px;"></div>
                    <button type="button" class="btn btn-primary" id="btn-refresh-gate-qr" onclick="refreshGateTokenQr()">
                        ↻ Generate New Gate QR
                    </button>
                </div>
            </div>
        </section>
    @else
        <section class="card" style="border: 1px solid #86efac; background: linear-gradient(135deg, #f0fdf4 0%, #ffffff 100%);">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:12px;flex-wrap:wrap;gap:12px;">
                <div>
                    <h2>✓ Biometric Passport Linked</h2>
                    <p style="margin-bottom:0;">
                        Traveler <strong>{{ $traveler->full_name }}</strong> completed biometric verification via the Gate Token.
                    </p>
                </div>
                <span id="gate-token-linked-pill" class="pill {{ ($gateTokenStatus ?? '') === 'revoked' ? 'neutral' : 'ok' }}">
                    {{ ($gateTokenStatus ?? '') === 'revoked' ? 'Gate Token Revoked' : 'Gate Token Active' }}
                </span>
            </div>
            {{--
                DEMO NOTE: Passport/traveler fields below are rendered directly for demo purposes.
                In production, send these encrypted rather than as raw parameters:
                get the browser/recipient public key first, generate an ephemeral shared key to
                encrypt before sending, and send the encrypted passport payload along with the
                generated ephemeral public key to the browser to be decrypted.
            --}}
            <div class="details">
                <div class="row">
                    <div class="label">Traveler</div>
                    <div class="value">{{ $traveler->full_name }}</div>
                </div>
                <div class="row">
                    <div class="label">Passport / ID</div>
                    <div class="value">{{ $traveler->passport_number ?? 'Verified' }}</div>
                </div>
                <div class="row">
                    <div class="label">Nationality</div>
                    <div class="value muted">{{ $traveler->nationality ?? 'N/A' }}</div>
                </div>
            </div>
        </section>
    @endif

    {{-- ── 2. SOD Verification Section ── --}}
    <section class="card">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:12px;flex-wrap:wrap;gap:12px;">
            <div>
                <h2>ICAO Security Object (SOD) Verification</h2>
                <p>Validate Document Signer digital signatures against the stored <code>EF.SOD</code> and Active Authentication (<code>DG15</code>) / device proof.</p>
            </div>
            <div id="sod-badge">
                @if($traveler->isSodVerified())
                    <span class="pill ok">✓ SOD Verified</span>
                @else
                    <span class="pill neutral">Unverified</span>
                @endif
            </div>
        </div>

        <div>
            <button type="button"
                    class="btn btn-primary"
                    id="btn-verify-sod"
                    {{ !$passportLinked ? 'disabled' : '' }}
                    onclick="runSodVerification()">
                <span id="sod-btn-text">SOD Verification</span>
            </button>
        </div>

        <div id="sod-result-box" class="status-alert"></div>
        <div id="sod-csca-notice" class="status-alert error" style="margin-top:10px;display:none;"></div>
    </section>

    {{-- ── 4. Travel Visas Section ("pull all visas available") ── --}}
    <section class="card">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:12px;flex-wrap:wrap;gap:12px;">
            <div>
                <h2>Destination Travel Visas</h2>
                <p>Query official immigration authorities to pull authorized destination entry permits.</p>
            </div>
            <div id="visa-badge">
                @if($traveler->visas_pulled)
                    <span class="pill ok">✓ 1 Visa Active</span>
                @else
                    <span class="pill neutral">Not Pulled</span>
                @endif
            </div>
        </div>

        <div>
            <button type="button"
                    class="btn btn-primary"
                    id="btn-pull-visas"
                    {{ !$passportLinked ? 'disabled' : '' }}
                    onclick="pullAllVisas()">
                <span id="visa-btn-text">Pull all available valid visas from third party api</span>
            </button>
        </div>

        {{-- Moon Visa Display Card --}}
        <div id="visas-container" style="{{ $traveler->visas_pulled ? 'display:block;' : 'display:none;' }}">
            <div class="visa-box">
                <div class="visa-header">
                    <div class="visa-title">
                        <span>🌕</span>
                        <span>Available Visa: Country Moon</span>
                    </div>
                    <span class="pill ok">✓ APPROVED / VALID</span>
                </div>

                <div class="visa-grid">
                    <div class="data-item">
                        <div class="label">Country</div>
                        <div class="value" style="color:#0284c7;">Moon (Lunar Transit Area)</div>
                    </div>
                    <div class="data-item">
                        <div class="label">Visa Number</div>
                        <div class="value">MOON-VIS-2026-90812</div>
                    </div>
                    <div class="data-item">
                        <div class="label">Category</div>
                        <div class="value">Space Tourism & Expedition</div>
                    </div>
                    <div class="data-item">
                        <div class="label">Entry Type</div>
                        <div class="value">Multiple Entry</div>
                    </div>
                    <div class="data-item">
                        <div class="label">Issuing Authority</div>
                        <div class="value">Lunar Port Authority</div>
                    </div>
                    <div class="data-item">
                        <div class="label">Validity</div>
                        <div class="value" style="color:#059669;">Valid until 2030-12-31</div>
                    </div>
                </div>
            </div>
        </div>

        <div id="visa-status-box" class="status-alert"></div>
    </section>

    {{-- ── 5. Flight Onboarding Clearance ("Finish" Button) ── --}}
    <section class="card">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:12px;flex-wrap:wrap;gap:12px;">
            <div>
                <h2>Boarding Finalization</h2>
                <p>Complete biometric passenger verification and clear traveler for gate onboarding.</p>
            </div>
        </div>

        <div>
            <button type="button"
                    class="btn btn-success"
                    id="btn-finish-onboarding"
                    style="{{ $traveler->isReadyForOnboarding() ? 'display:none;' : '' }}"
                    {{ (!$passportLinked || !$traveler->visas_pulled) ? 'disabled' : '' }}
                    onclick="finishOnboarding()">
                <span id="finish-btn-text">Finish</span>
            </button>
        </div>

        <div id="onboarding-clearance-box"
             class="clearance-banner"
             style="{{ $traveler->isReadyForOnboarding() ? 'display:block;' : 'display:none;' }}">
            <div class="clearance-stamp">BOARDING PASS CLEARED</div>
            <h2 style="font-size:1.6rem; margin-bottom:8px;">Traveler is ready for onboarding</h2>
            <p style="font-size:15px; opacity:0.95; max-width:640px; margin:0 auto; line-height:1.6;">
                Traveler <strong>{{ $traveler->full_name }}</strong> has successfully passed all biometrics and visa checks.
                Authorized to board Flight <strong>FL-MOON-01</strong> to <strong>Moon</strong> at <strong>Gate 42</strong>. No paper passport required.
            </p>
            <div style="margin-top:20px;">
                <form action="{{ route('airport.traveler.reset') }}" method="POST" style="display:inline;">
                    @csrf
                    <button type="submit" class="btn btn-neutral" style="color:#0f172a; background:#ffffff; font-weight:800;" title="Process next traveler">
                        ↻ Process Next Traveler
                    </button>
                </form>
            </div>
        </div>
    </section>

</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

<script>
    let currentGateTokenStatus = @json($gateTokenStatus ?? null);

    function setGateState(status, qrPayload = null) {
        currentGateTokenStatus = status;
        const badge = document.getElementById('airport-gate-badge');
        const statusBox = document.getElementById('airport-gate-status');
        const qrEl = document.getElementById('airport-gate-qrcode');
        const claimedEl = document.getElementById('airport-gate-claimed-msg');
        if (!badge || !statusBox || !qrEl || !claimedEl) return;

        qrEl.innerHTML = '';
        if (status === 'claimed') {
            qrEl.style.display = 'none';
            claimedEl.style.display = 'block';
            badge.className = 'pill ok';
            badge.innerText = '✓ Gate QR Scanned';
            statusBox.className = 'status-alert success show';
            statusBox.innerText = 'Traveler scanned the Gate QR. Waiting for biometric verification...';
        } else if (status === 'expired' || status === 'revoked') {
            qrEl.style.display = 'none';
            claimedEl.style.display = 'none';
            badge.className = 'pill neutral';
            badge.innerText = status === 'revoked' ? 'Revoked' : 'Expired';
            statusBox.className = 'status-alert error show';
            statusBox.innerHTML = 'Gate QR is no longer valid. Click <strong>Generate New Gate QR</strong>.';
        } else {
            claimedEl.style.display = 'none';
            qrEl.style.display = 'block';
            badge.className = 'pill neutral';
            badge.innerText = 'Waiting for Scan';
            statusBox.className = 'status-alert info show';
            statusBox.innerHTML = 'Ask the traveler to open <strong>Airport Gate Portal</strong> and scan this QR.';
            if (qrPayload && typeof QRCode !== 'undefined') {
                new QRCode(qrEl, { text: qrPayload, width: 220, height: 220, correctLevel: QRCode.CorrectLevel.M });
            }
        }
    }

    async function pollGateTokenStatus() {
        try {
            const res = await fetch("{{ route('airport.gate-token.status') }}", { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (res.ok) {
                const data = await res.json();
                if (data.passport_linked || data.token_status === 'linked') return window.location.reload();
                if (data.token_status && data.token_status !== currentGateTokenStatus) setGateState(data.token_status);
            }
        } catch (_) {}
        setTimeout(pollGateTokenStatus, 1500);
    }

    async function refreshGateTokenQr() {
        const btn = document.getElementById('btn-refresh-gate-qr');
        if (btn) btn.disabled = true;
        try {
            const res = await fetch("{{ route('airport.gate-token.refresh') }}", {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, Accept: 'application/json' },
                credentials: 'same-origin',
            });
            const data = await res.json();
            if (res.ok && data.success && data.qr_payload) setGateState('issued', data.qr_payload);
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    if (!@json($passportLinked)) {
        setGateState(currentGateTokenStatus || 'issued', @json($gateQrPayload ?? null));
        setTimeout(pollGateTokenStatus, 1500);
    }

    // ── SOD Verification Function ──
    async function runSodVerification() {
        const btn = document.getElementById('btn-verify-sod');
        const txt = document.getElementById('sod-btn-text');
        const resultBox = document.getElementById('sod-result-box');
        const badge = document.getElementById('sod-badge');
        const cscaNotice = document.getElementById('sod-csca-notice');

        btn.disabled = true;
        txt.innerText = 'Verifying Document Signer...';
        resultBox.className = 'status-alert info show';
        resultBox.innerText = 'Running ICAO SOD signature verification...';
        cscaNotice.style.display = 'none';
        cscaNotice.className = 'status-alert error';
        cscaNotice.innerHTML = '';

        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const res = await fetch("{{ route('airport.passport.verify-sod') }}", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": csrfToken,
                    "Accept": "application/json"
                }
            });
            const data = await res.json();

            const isCscaGap = data.sod_signature_valid === true
                && data.aa_status !== 'key_not_bound'
                && (data.csca_outcome === 'unmatched' || data.csca_outcome === 'invalid');

            if (isCscaGap) {
                resultBox.className = 'status-alert info show';
                resultBox.innerHTML = `<strong>ℹ CSCA Public Key Notice:</strong> ${data.message || 'EF.SOD CMS signature is valid, but no matching CSCA certificate was found in the trust store for this country.'}`;
                badge.innerHTML = data.csca_outcome === 'unmatched'
                    ? '<span class="pill">CSCA Unmatched</span>'
                    : '<span class="pill">CSCA Chain Missing</span>';
                const code = (data.issuer_country || '').toUpperCase().replace(/[^A-Z]/g, '');
                const countryNames = { DZ: 'Algeria (DZ)', MA: 'Morocco (MA)', TN: 'Tunisia (TN)' };
                const countryLabel = countryNames[code] || (code || 'your country');
                const latestDate = (data.latest_csca_date || '').replace(/[^0-9-]/g, '');
                const datePart = latestDate ? ` (latest published CSCA in bundle: <strong>${latestDate}</strong>)` : '';
                cscaNotice.className = 'status-alert error show';
                cscaNotice.style.display = 'block';
                cscaNotice.innerHTML = `<strong>⚠ CSCA Public Key Notice (${countryLabel}):</strong> ${countryLabel} has not published this latest CSCA certificate in public Master Lists${datePart} like other countries (e.g., Germany, Netherlands). If you are an airport system, you already have it. A CSCA certificate is a public key used <strong>only</strong> to verify the Document Signer signature—cryptographically it cannot be used to fake a passport or decrypt any data. Even without it, ePass Authenticator still verifies the <code>EF.SOD</code> CMS signature and <code>DG15</code> Active Authentication (hardware anti-cloning) when present on the chip.`;
            } else if (data.success && data.status === 'verified') {
                resultBox.className = 'status-alert success show';
                resultBox.innerHTML = `<strong>✓ SOD Verification Passed:</strong> ${data.message}`;
                badge.innerHTML = '<span class="pill ok">✓ SOD Verified</span>';
            } else if (data.status === 'configuration_notice') {
                resultBox.className = 'status-alert info show';
                resultBox.innerHTML = `<strong>ℹ Server Notice:</strong> ${data.message}`;
            } else {
                resultBox.className = 'status-alert error show';
                resultBox.innerHTML = `<strong>⚠ Notice:</strong> ${data.message || 'Unable to verify SOD.'}`;
            }
        } catch (e) {
            resultBox.className = 'status-alert error show';
            resultBox.innerText = 'Network error during SOD verification: ' + e.message;
        } finally {
            btn.disabled = false;
            txt.innerText = 'SOD Verification';
        }
    }

    // ── Pull All Visas Available Function ──
    async function pullAllVisas() {
        const btn = document.getElementById('btn-pull-visas');
        const txt = document.getElementById('visa-btn-text');
        const visasContainer = document.getElementById('visas-container');
        const statusBox = document.getElementById('visa-status-box');
        const badge = document.getElementById('visa-badge');

        btn.disabled = true;
        txt.innerText = 'Retrieving Visas...';
        statusBox.className = 'status-alert info show';
        statusBox.innerText = 'Checking visa registry...';

        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const res = await fetch("{{ route('airport.traveler.visas') }}", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": csrfToken,
                    "Accept": "application/json"
                }
            });
            const data = await res.json();

            const finishBtn = document.getElementById('btn-finish-onboarding');
            if (data.success && (!Array.isArray(data.visas) || data.visas.length > 0)) {
                visasContainer.style.display = 'block';
                statusBox.className = 'status-alert success show';
                statusBox.innerHTML = `<strong>✓ Visas Retrieved:</strong> Available visa found for country Moon.`;
                badge.innerHTML = '<span class="pill ok">✓ 1 Visa Active</span>';
                if (finishBtn) {
                    finishBtn.disabled = false;
                }
            } else {
                statusBox.className = 'status-alert error show';
                statusBox.innerText = data.message || 'No valid visas available.';
                if (finishBtn) {
                    finishBtn.disabled = true;
                }
            }
        } catch (e) {
            statusBox.className = 'status-alert error show';
            statusBox.innerText = 'Network error while pulling visas: ' + e.message;
        } finally {
            btn.disabled = false;
            txt.innerText = 'Pull all available valid visas from third party api';
        }
    }

    // ── Finish Onboarding Function ──
    async function finishOnboarding() {
        const btn = document.getElementById('btn-finish-onboarding');
        const txt = document.getElementById('finish-btn-text');
        const clearanceBox = document.getElementById('onboarding-clearance-box');

        btn.disabled = true;
        txt.innerText = 'Finalizing...';

        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const res = await fetch("{{ route('airport.traveler.finish') }}", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": csrfToken,
                    "Accept": "application/json"
                }
            });
            const data = await res.json();

            if (data.success) {
                btn.style.display = 'none';
                clearanceBox.style.display = 'block';
                const tokenPill = document.getElementById('gate-token-linked-pill');
                if (tokenPill) {
                    tokenPill.className = 'pill neutral';
                    tokenPill.innerText = 'Gate Token Revoked';
                }
                clearanceBox.scrollIntoView({ behavior: 'smooth' });
            } else {
                alert(data.message || 'Could not complete onboarding.');
            }
        } catch (e) {
            alert('Network error while completing onboarding: ' + e.message);
        } finally {
            btn.disabled = false;
            txt.innerText = 'Finish';
        }
    }

    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            window.location.replace('/host/login');
        }
    });
</script>
</body>
</html>
