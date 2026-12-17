<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Coditium POS | Billing, Inventory &amp; Sales Software for Your Business</title>
    <meta name="description" content="All-in-one POS and inventory management for utility stores, grocery stores, dairy, poultry farms, and medical stores.">
    <meta property="og:title" content="Coditium POS | Billing, Inventory &amp; Sales Software for Your Business">
    <meta property="og:description" content="Billing, inventory, sales, and business management in one place.">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:site_name" content="Coditium Solutions">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Source+Sans+3:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        :root {
            --navy: #0b1f3a;
            --navy-deep: #071528;
            --royal: #1d4ed8;
            --royal-soft: #eff4ff;
            --gold: #d4a017;
            --gold-deep: #b8860b;
            --ink: #0f172a;
            --muted: #64748b;
            --line: rgba(148, 163, 184, 0.28);
            --card: #ffffff;
            --shadow: 0 20px 48px rgba(15, 23, 42, 0.12);
            --radius: 1.15rem;
            --font-display: "Outfit", system-ui, sans-serif;
            --font-body: "Source Sans 3", system-ui, sans-serif;
            --wa: #25d366;
        }

        * { box-sizing: border-box; }

        html, body {
            min-height: 100%;
        }

        body {
            margin: 0;
            font-family: var(--font-body);
            color: var(--ink);
            background: #eef2f7;
            overflow-x: hidden;
        }

        a:focus-visible,
        button:focus-visible,
        input:focus-visible {
            outline: 3px solid rgba(212, 160, 23, 0.65);
            outline-offset: 2px;
        }

        .login-shell {
            min-height: 100vh;
            display: grid;
            grid-template-columns: 1.15fr 0.85fr;
        }

        .brand-pane {
            position: relative;
            min-height: 100vh;
            padding: clamp(2.75rem, 6vh, 4.5rem) clamp(1.75rem, 4vw, 4rem);
            color: #fff;
            background:
                radial-gradient(ellipse at 18% 12%, rgba(212, 160, 23, 0.18), transparent 40%),
                radial-gradient(ellipse at 88% 78%, rgba(29, 78, 216, 0.2), transparent 46%),
                linear-gradient(165deg, var(--navy-deep) 0%, var(--navy) 52%, #12325a 100%);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }

        .brand-pane::before {
            content: "";
            position: absolute;
            inset: 0;
            background:
                linear-gradient(180deg, rgba(255, 255, 255, 0.035) 0%, transparent 38%),
                radial-gradient(circle at 50% 100%, rgba(255, 255, 255, 0.05) 0%, transparent 52%);
            pointer-events: none;
        }

        .brand-pane > * {
            position: relative;
            z-index: 1;
        }

        .brand-hero {
            width: 100%;
            max-width: 34rem;
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        .brand-mark-block {
            display: flex;
            flex-direction: column;
            align-items: center;
            margin-top: clamp(0.5rem, 4vh, 2.5rem);
        }

        .brand-pos {
            margin: 0;
            font-family: var(--font-display);
            font-weight: 800;
            font-size: clamp(4.5rem, 10vw, 7.25rem);
            line-height: 0.92;
            letter-spacing: -0.04em;
            background: linear-gradient(
                125deg,
                #fff8e1 0%,
                #f0c14b 28%,
                #d4a017 52%,
                #f6d56a 74%,
                #fff6d6 100%
            );
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            -webkit-text-fill-color: transparent;
            filter: drop-shadow(0 10px 28px rgba(212, 160, 23, 0.22));
        }

        .brand-coditium {
            margin: 0.85rem 0 0;
            font-family: var(--font-display);
            font-weight: 600;
            font-size: clamp(0.95rem, 1.45vw, 1.15rem);
            letter-spacing: 0.08em;
            color: rgba(248, 250, 252, 0.88);
        }

        .brand-contact {
            margin: 0.65rem 0 0;
            font-family: var(--font-body);
            font-weight: 500;
            font-size: clamp(1.05rem, 1.55vw, 1.2rem);
            line-height: 1.45;
            letter-spacing: 0.01em;
            color: rgba(226, 232, 240, 0.82);
        }

        .brand-contact a {
            color: #f0c14b;
            text-decoration: none;
            font-weight: 600;
        }

        .brand-contact a:hover {
            text-decoration: underline;
        }

        .brand-message {
            margin-top: 1rem;
            margin-bottom: 0;
            padding-top: 0.35rem;
            padding-bottom: 0.35rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            max-width: 30rem;
        }

        .brand-divider {
            width: 3.25rem;
            height: 2px;
            margin: 0 0 0.85rem;
            border: 0;
            border-radius: 999px;
            background: linear-gradient(90deg, transparent, rgba(212, 160, 23, 0.9), transparent);
        }

        .brand-headline {
            margin: 0 0 0.95rem;
            font-family: var(--font-display);
            font-weight: 700;
            font-size: clamp(1.15rem, 1.8vw, 1.35rem);
            line-height: 1.25;
            color: #f8fafc;
            letter-spacing: -0.015em;
        }

        .brand-details {
            width: 100%;
            max-width: 36rem;
            margin-top: 0.65rem;
            padding-top: 0;
        }

        .brand-details-toggle {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            border: 1px solid rgba(148, 163, 184, 0.28);
            border-radius: 0.85rem;
            background: rgba(255, 255, 255, 0.06);
            color: #f8fafc;
            padding: 0.75rem 0.95rem;
            font-family: var(--font-display);
            font-weight: 600;
            font-size: 0.82rem;
            cursor: pointer;
            transition: background 0.15s ease, border-color 0.15s ease;
        }

        .brand-details-toggle:hover {
            background: rgba(255, 255, 255, 0.1);
            border-color: rgba(212, 160, 23, 0.45);
        }

        .brand-details-toggle i {
            color: #f0c14b;
            font-size: 1.05rem;
            transition: transform 0.2s ease;
        }

        .brand-details.is-open .brand-details-toggle i {
            transform: rotate(180deg);
        }

        .brand-details-panel {
            display: none;
            margin-top: 0.75rem;
            padding: 1rem 1.05rem;
            border-radius: 0.85rem;
            border: 1px solid rgba(148, 163, 184, 0.22);
            background: rgba(7, 21, 40, 0.35);
            text-align: left;
        }

        .brand-details.is-open .brand-details-panel {
            display: block;
        }

        .pos-features-title {
            margin: 0 0 0.75rem;
            font-family: var(--font-display);
            font-weight: 700;
            font-size: 1rem;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #f0c14b;
            text-align: left;
        }

        .pos-features-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.55rem 1.25rem;
            margin: 0;
            padding: 0;
            list-style: none;
            text-align: left;
        }

        .pos-features-grid li {
            position: relative;
            padding-left: 0.95rem;
            font-size: 0.9rem;
            line-height: 1.45;
            color: rgba(226, 232, 240, 0.9);
            font-weight: 500;
            text-align: left;
        }

        .pos-features-grid li::before {
            content: "";
            position: absolute;
            left: 0;
            top: 0.55em;
            width: 0.35rem;
            height: 0.35rem;
            border-radius: 999px;
            background: #f0c14b;
        }


        .auth-pane {
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            align-items: center;
            padding: 2.25rem clamp(1.25rem, 3vw, 3rem) 2rem;
            background:
                linear-gradient(180deg, #f8fafc 0%, #eef2f7 100%);
        }

        .login-panel {
            width: 100%;
            max-width: 420px;
            margin: 0;
        }

        .login-card {
            background: var(--card);
            border: 1px solid rgba(148, 163, 184, 0.22);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 1.75rem 1.6rem 1.5rem;
        }

        .login-card-header {
            margin-bottom: 1.35rem;
        }

        .login-card-header h2 {
            font-family: var(--font-display);
            font-size: 1.55rem;
            font-weight: 750;
            margin: 0 0 0.3rem;
            color: var(--navy);
        }

        .login-card-header .subtitle {
            margin: 0;
            color: var(--muted);
            font-size: 0.95rem;
        }

        .login-logo {
            width: 3rem;
            height: 3rem;
            border-radius: 0.85rem;
            display: grid;
            place-items: center;
            background: linear-gradient(145deg, var(--royal), #2563eb);
            color: #fff;
            font-size: 1.35rem;
            margin-bottom: 1rem;
            box-shadow: 0 10px 22px rgba(29, 78, 216, 0.28);
        }

        .login-alert {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #991b1b;
            border-radius: 0.75rem;
            padding: 0.75rem 0.9rem;
            margin-bottom: 1rem;
            font-size: 0.9rem;
        }

        .form-label {
            font-weight: 600;
            color: var(--navy);
            margin-bottom: 0.4rem;
            font-size: 0.9rem;
        }

        .input-shell {
            position: relative;
            display: flex;
            align-items: center;
        }

        .input-shell > i {
            position: absolute;
            left: 0.9rem;
            color: #94a3b8;
            font-size: 1rem;
            pointer-events: none;
        }

        .input-shell .form-control {
            padding-left: 2.45rem;
            height: 2.85rem;
            border-radius: 0.8rem;
            border: 1px solid #d0d7e2;
            background: #fbfdff;
            font-size: 0.95rem;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .input-shell .form-control:focus {
            border-color: #93c5fd;
            box-shadow: 0 0 0 3px rgba(29, 78, 216, 0.15);
            background: #fff;
        }

        .input-shell.password-shell .form-control {
            padding-right: 2.75rem;
        }

        .toggle-password {
            position: absolute;
            right: 0.45rem;
            top: 50%;
            transform: translateY(-50%);
            border: 0;
            background: transparent;
            color: #94a3b8;
            width: 2.1rem;
            height: 2.1rem;
            border-radius: 0.55rem;
            display: grid;
            place-items: center;
        }

        .toggle-password:hover {
            color: var(--royal);
            background: var(--royal-soft);
        }

        .login-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            margin: 0.85rem 0 1.15rem;
            font-size: 0.88rem;
        }

        .form-check-input {
            border-color: #cbd5e1;
        }

        .form-check-input:checked {
            background-color: var(--royal);
            border-color: var(--royal);
        }

        .form-check-label {
            color: var(--muted);
            font-weight: 500;
        }

        .forgot-link {
            color: var(--royal);
            font-weight: 600;
            cursor: help;
            white-space: nowrap;
        }

        .btn-login {
            width: 100%;
            height: 2.95rem;
            border: 0;
            border-radius: 0.85rem;
            background: linear-gradient(135deg, var(--royal) 0%, #1e40af 100%);
            color: #fff;
            font-family: var(--font-display);
            font-weight: 700;
            font-size: 1rem;
            box-shadow: 0 12px 24px rgba(29, 78, 216, 0.28);
            transition: transform 0.15s ease, box-shadow 0.15s ease, filter 0.15s ease;
        }

        .btn-login:hover {
            color: #fff;
            filter: brightness(1.05);
            transform: translateY(-1px);
            box-shadow: 0 14px 28px rgba(29, 78, 216, 0.34);
        }

        .login-footnote {
            margin-top: 1rem;
            text-align: center;
            color: var(--muted);
            font-size: 0.82rem;
        }

        .auth-footer {
            margin-top: 1.25rem;
            text-align: center;
            color: #94a3b8;
            font-size: 0.8rem;
        }

        .auth-footer a {
            color: var(--royal);
            text-decoration: none;
            font-weight: 600;
        }

        .auth-footer a:hover {
            text-decoration: underline;
        }

        .wa-float {
            position: fixed;
            right: 1.1rem;
            bottom: 1.1rem;
            z-index: 1040;
            width: 3.4rem;
            height: 3.4rem;
            border-radius: 999px;
            background: var(--wa);
            color: #fff;
            display: grid;
            place-items: center;
            font-size: 1.65rem;
            box-shadow: 0 12px 28px rgba(37, 211, 102, 0.4);
            text-decoration: none;
            transition: transform 0.15s ease;
        }

        .wa-float:hover {
            color: #fff;
            transform: translateY(-2px) scale(1.04);
        }

        @media (max-width: 991.98px) {
            .login-shell {
                grid-template-columns: 1fr;
            }

            .brand-pane {
                min-height: auto;
                padding: 2.75rem 1.5rem 2.25rem;
            }

            .brand-hero {
                flex: none;
            }

            .brand-mark-block {
                margin-top: 0;
            }

            .brand-pos {
                font-size: clamp(3.75rem, 16vw, 5.25rem);
            }

            .brand-message {
                margin: 0.75rem 0 0;
                padding-top: 0.25rem;
                padding-bottom: 0;
            }

            .brand-details {
                margin-top: 0.55rem;
            }

            .auth-pane {
                padding-top: 1.5rem;
                padding-bottom: 2.5rem;
            }

            .login-panel {
                margin-top: 0;
            }
        }

        @media (max-width: 575.98px) {
            .brand-pane {
                padding: 2.25rem 1.25rem 1.85rem;
            }

            .login-card {
                padding: 1.4rem 1.15rem 1.25rem;
            }

            .login-meta {
                flex-wrap: wrap;
            }
        }
    </style>
</head>
<body>
    @php
        $whatsappDemoUrl = 'https://wa.me/923335191392?text=Hi%2C%20I%20would%20like%20a%20demo%20of%20Coditium%20POS';
    @endphp

    <div class="login-shell">
        <section class="brand-pane" aria-label="Coditium POS introduction">
            <div class="brand-hero">
                <div class="brand-mark-block">
                    <p class="brand-pos" aria-label="POS">POS</p>
                    <p class="brand-coditium">By Coditium Solutions</p>
                    <p class="brand-contact">
                        Contact At:
                        <a href="tel:+923335191392">+92 333-5191392</a>
                    </p>
                </div>

                <div class="brand-message">
                    <hr class="brand-divider" aria-hidden="true">
                    <h1 class="brand-headline">A Complete POS Solution</h1>
                </div>

                <div class="brand-details" id="brandDetails">
                    <button
                        type="button"
                        class="brand-details-toggle"
                        id="brandDetailsToggle"
                        aria-expanded="false"
                        aria-controls="brandDetailsPanel">
                        <span>About this POS</span>
                        <i class="bi bi-chevron-down" aria-hidden="true"></i>
                    </button>
                    <div class="brand-details-panel" id="brandDetailsPanel" hidden>
                        <h2 class="pos-features-title">POS Features</h2>
                        <ul class="pos-features-grid">
                            <li>Monthly Billing</li>
                            <li>Credit Sales</li>
                            <li>Cash Sales</li>
                            <li>Barcode</li>
                            <li>Customer Management</li>
                            <li>Payment Management</li>
                            <li>Inventory Management</li>
                            <li>Expense Management</li>
                            <li>Salary Management</li>
                            <li>Sales &amp; Business Reports</li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <section class="auth-pane" aria-label="Sign in">
            <div class="login-panel" id="login">
                <div class="login-card">
                    <div class="login-logo" aria-hidden="true">
                        <i class="bi bi-cart4"></i>
                    </div>
                    <div class="login-card-header">
                        <p class="subtitle">Sign in to manage your business.</p>
                        @if(!empty($connectionOffline))
                            <p class="small text-warning mb-0 mt-2">
                                Database mode: <strong>Offline</strong>
                                @if(isset($localDatabase) && $localDatabase !== '')
                                    ({{ $localDatabase }})
                                @endif
                            </p>
                        @endif
                    </div>

                    @if(session('success'))
                        <div class="login-alert" role="status" style="background:#ecfdf5;color:#166534;border:1px solid #86efac;">
                            {{ session('success') }}
                        </div>
                    @endif
                    @if(session('error'))
                        <div class="login-alert" role="alert">
                            {{ session('error') }}
                        </div>
                    @endif

                    @if($errors->any())
                        <div class="login-alert" role="alert">
                            @foreach($errors->all() as $error)
                                <div>{{ $error }}</div>
                            @endforeach
                        </div>
                    @endif

                    @if(!empty($connectionOffline) && (int)($localUserCount ?? 0) === 0)
                        <div class="login-alert" role="status" style="background:#fffbeb;color:#92400e;border:1px solid #fcd34d;">
                            Offline database has no users yet. Switch to Online, login, then
                            <strong>Connection-Mode → Pull from Online</strong>.
                            <form method="POST" action="{{ route('connection-mode.force-online') }}" class="mt-2 mb-0">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-warning">Switch to Online now</button>
                            </form>
                        </div>
                    @elseif(!empty($connectionOffline))
                        <div class="small text-muted mb-3">
                            Using Offline DB.
                            <form method="POST" action="{{ route('connection-mode.force-online') }}" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-link btn-sm p-0 align-baseline">Switch to Online</button>
                            </form>
                            if login fails or you need to Pull fresh data.
                        </div>
                    @elseif(!empty($onlineUnreachable) && !empty($canForceOffline))
                        <div class="login-alert" role="status" style="background:#fffbeb;color:#92400e;border:1px solid #fcd34d;">
                            Online database looks unreachable (internet may be down).
                            <a class="btn btn-sm btn-warning mt-2" href="{{ route('connection-mode.force-offline') }}">Switch to Offline now</a>
                        </div>
                    @elseif(!empty($canForceOffline))
                        <div class="small text-muted mb-3">
                            Internet lost?
                            <a href="{{ route('connection-mode.force-offline') }}">Switch to Offline</a>
                            (needs a previous Pull).
                        </div>
                    @elseif(!empty($onlineUnreachable))
                        <div class="login-alert" role="status" style="background:#fef2f2;color:#991b1b;border:1px solid #fecaca;">
                            Internet/online DB is down, and no Offline Pull exists yet.
                            When net returns: login Online → Connection-Mode → <strong>Pull from Online</strong> once.
                            After that, Offline works whenever net drops.
                        </div>
                    @endif

                    <form method="POST" action="{{ route('login') }}" autocomplete="on">
                        @csrf

                        <div class="mb-3">
                            <label class="form-label" for="user_name">Username</label>
                            <div class="input-shell">
                                <i class="bi bi-person" aria-hidden="true"></i>
                                <input
                                    type="text"
                                    class="form-control"
                                    id="user_name"
                                    name="user_name"
                                    value="{{ old('user_name') }}"
                                    required
                                    autofocus
                                    autocomplete="username"
                                    placeholder="Enter your username">
                            </div>
                        </div>

                        <div class="mb-2">
                            <label class="form-label" for="password">Password</label>
                            <div class="input-shell password-shell">
                                <i class="bi bi-lock" aria-hidden="true"></i>
                                <input
                                    type="password"
                                    class="form-control"
                                    id="password"
                                    name="password"
                                    required
                                    autocomplete="current-password"
                                    placeholder="Enter your password">
                                <button type="button" class="toggle-password" id="togglePassword" aria-label="Show password">
                                    <i class="bi bi-eye" id="togglePasswordIcon" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <div class="login-meta">
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" id="remember_ui">
                                <label class="form-check-label" for="remember_ui">Remember Me</label>
                            </div>
                            <span class="forgot-link" title="Contact your administrator to reset your password">Forgot Password?</span>
                        </div>

                        <button type="submit" class="btn btn-login">
                            <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>
                            Login
                        </button>
                    </form>

                    <div class="login-footnote">Secure access to your Coditium POS workspace</div>
                </div>

                <div class="auth-footer">
                    © 2026 <a href="https://www.coditium.com" target="_blank" rel="noopener noreferrer">Coditium Solutions</a>
                </div>
            </div>
        </section>
    </div>

    <a class="wa-float" href="{{ $whatsappDemoUrl }}" target="_blank" rel="noopener noreferrer" aria-label="Chat on WhatsApp">
        <i class="bi bi-whatsapp" aria-hidden="true"></i>
    </a>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        (function () {
            var btn = document.getElementById('togglePassword');
            var input = document.getElementById('password');
            var icon = document.getElementById('togglePasswordIcon');
            if (btn && input && icon) {
                btn.addEventListener('click', function () {
                    var showing = input.type === 'text';
                    input.type = showing ? 'password' : 'text';
                    icon.className = showing ? 'bi bi-eye' : 'bi bi-eye-slash';
                    btn.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
                });
            }

            var details = document.getElementById('brandDetails');
            var toggle = document.getElementById('brandDetailsToggle');
            var panel = document.getElementById('brandDetailsPanel');
            if (!details || !toggle || !panel) return;

            toggle.addEventListener('click', function () {
                var open = details.classList.toggle('is-open');
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                if (open) {
                    panel.removeAttribute('hidden');
                } else {
                    panel.setAttribute('hidden', '');
                }
            });
        })();
    </script>
</body>
</html>
