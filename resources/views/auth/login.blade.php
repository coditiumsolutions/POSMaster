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
            padding: 2.25rem clamp(1.5rem, 3vw, 3.5rem);
            color: #fff;
            background:
                radial-gradient(circle at 12% 18%, rgba(212, 160, 23, 0.18), transparent 34%),
                radial-gradient(circle at 88% 12%, rgba(29, 78, 216, 0.35), transparent 32%),
                linear-gradient(160deg, var(--navy-deep) 0%, var(--navy) 48%, #12325a 100%);
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }

        .brand-pane::before {
            content: "";
            position: absolute;
            inset: auto -10% -18% 35%;
            height: 55%;
            background:
                radial-gradient(circle at center, rgba(255, 255, 255, 0.08) 0%, transparent 68%);
            pointer-events: none;
        }

        .brand-pane > * {
            position: relative;
            z-index: 1;
        }

        .brand-top {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 2rem;
        }

        .brand-mark {
            width: 2.6rem;
            height: 2.6rem;
            border-radius: 0.75rem;
            display: grid;
            place-items: center;
            background: var(--gold);
            color: var(--navy-deep);
            font-size: 1.25rem;
            box-shadow: 0 8px 20px rgba(212, 160, 23, 0.35);
        }

        .brand-name {
            font-family: var(--font-display);
            font-weight: 700;
            font-size: 1.2rem;
            letter-spacing: 0.01em;
        }

        .brand-kicker {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            margin-bottom: 1rem;
            padding: 0.35rem 0.75rem;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.14);
            color: #dbeafe;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .brand-kicker i { color: var(--gold); }

        .brand-pane h1 {
            font-family: var(--font-display);
            font-weight: 800;
            font-size: clamp(1.85rem, 3.2vw, 2.65rem);
            line-height: 1.15;
            margin: 0 0 0.85rem;
            max-width: 16ch;
        }

        .brand-subtitle {
            margin: 0 0 0.85rem;
            font-size: 1.1rem;
            font-weight: 600;
            color: #e2e8f0;
            max-width: 38rem;
        }

        .brand-copy {
            margin: 0 0 1.75rem;
            color: rgba(226, 232, 240, 0.86);
            line-height: 1.65;
            max-width: 40rem;
        }

        .section-label {
            margin: 0 0 0.75rem;
            font-family: var(--font-display);
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--gold);
        }

        .biz-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 0.65rem;
            margin-bottom: 1.75rem;
        }

        .biz-card {
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 0.9rem;
            padding: 0.85rem 0.7rem;
            text-align: center;
            transition: background 0.2s ease, border-color 0.2s ease, transform 0.2s ease;
        }

        .biz-card:hover {
            background: rgba(255, 255, 255, 0.1);
            border-color: rgba(212, 160, 23, 0.4);
            transform: translateY(-2px);
        }

        .biz-card i {
            display: block;
            font-size: 1.25rem;
            color: var(--gold);
            margin-bottom: 0.45rem;
        }

        .biz-card span {
            display: block;
            font-size: 0.78rem;
            font-weight: 600;
            line-height: 1.3;
            color: #f8fafc;
        }

        .biz-note {
            margin: -0.85rem 0 1.5rem;
            color: rgba(226, 232, 240, 0.72);
            font-size: 0.86rem;
            line-height: 1.5;
        }

        .feature-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.55rem 0.85rem;
            margin-top: auto;
            padding-top: 0.25rem;
        }

        .feature-item {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            padding: 0.55rem 0.7rem;
            border-radius: 0.75rem;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.08);
            font-size: 0.88rem;
            font-weight: 600;
            color: #f1f5f9;
        }

        .feature-item i {
            width: 1.55rem;
            height: 1.55rem;
            border-radius: 0.45rem;
            display: grid;
            place-items: center;
            background: rgba(29, 78, 216, 0.35);
            color: #93c5fd;
            font-size: 0.85rem;
            flex-shrink: 0;
        }

        .auth-pane {
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 2rem clamp(1.25rem, 3vw, 3rem);
            background:
                linear-gradient(180deg, #f8fafc 0%, #eef2f7 100%);
        }

        .login-panel {
            width: 100%;
            max-width: 420px;
            margin: 0 auto;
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

        @media (max-width: 1199.98px) {
            .biz-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }

            .biz-grid .biz-card:nth-child(4),
            .biz-grid .biz-card:nth-child(5) {
                grid-column: span 1;
            }
        }

        @media (max-width: 991.98px) {
            .login-shell {
                grid-template-columns: 1fr;
            }

            .brand-pane {
                padding-bottom: 1.75rem;
            }

            .brand-pane h1 {
                max-width: none;
            }

            .auth-pane {
                padding-top: 0.25rem;
                padding-bottom: 2.5rem;
            }

            .login-panel {
                margin-top: -1.5rem;
            }

            .feature-grid {
                grid-template-columns: 1fr 1fr;
            }
        }

        @media (max-width: 575.98px) {
            .biz-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .biz-grid .biz-card:last-child {
                grid-column: 1 / -1;
            }

            .feature-grid {
                grid-template-columns: 1fr;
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
        $businessTypes = [
            ['icon' => 'bi-shop', 'label' => 'Utility Store', 'hint' => 'Daily sales, billing, stock, and customer accounts.'],
            ['icon' => 'bi-basket2', 'label' => 'Grocery Store', 'hint' => 'Products, barcode scanning, purchases, and inventory.'],
            ['icon' => 'bi-cup-straw', 'label' => 'Dairy Products', 'hint' => 'Milk, dairy products, sales, and stock management.'],
            ['icon' => 'bi-egg-fried', 'label' => 'Poultry Farm', 'hint' => 'Poultry products, sales, inventory, and payments.'],
            ['icon' => 'bi-capsule', 'label' => 'Medical Store', 'hint' => 'Medicine inventory, barcode billing, and stock control.'],
        ];
        $features = [
            ['icon' => 'bi-calendar2-check', 'label' => 'POS Monthly Billing'],
            ['icon' => 'bi-journal-text', 'label' => 'POS Credit Sales'],
            ['icon' => 'bi-cash-coin', 'label' => 'POS Cash Sales'],
            ['icon' => 'bi-upc-scan', 'label' => 'Barcode-Based Billing'],
            ['icon' => 'bi-people', 'label' => 'Customer Management'],
            ['icon' => 'bi-credit-card', 'label' => 'Payment Management'],
            ['icon' => 'bi-box-seam', 'label' => 'Inventory Management'],
            ['icon' => 'bi-wallet2', 'label' => 'Expense Management'],
            ['icon' => 'bi-person-badge', 'label' => 'Salary Management'],
            ['icon' => 'bi-graph-up-arrow', 'label' => 'Sales & Business Reports'],
        ];
    @endphp

    <div class="login-shell">
        <section class="brand-pane" aria-label="Coditium POS introduction">
            <div class="brand-top">
                <span class="brand-mark" aria-hidden="true"><i class="bi bi-cart4"></i></span>
                <span class="brand-name">Coditium POS</span>
            </div>

            <div class="brand-kicker">
                <i class="bi bi-shield-check" aria-hidden="true"></i>
                POS &amp; Inventory Management System
            </div>

            <h1>Run Your Entire Store from One Simple POS</h1>
            <p class="brand-subtitle">Billing, inventory, sales, and business management in one place.</p>
            <p class="brand-copy">
                A complete business management solution designed to simplify daily operations, manage inventory,
                process sales, track payments, and monitor business performance.
            </p>

            <p class="section-label">Built for these businesses</p>
            <div class="biz-grid" aria-label="Supported business types">
                @foreach($businessTypes as $business)
                    <article class="biz-card" title="{{ $business['hint'] }}">
                        <i class="bi {{ $business['icon'] }}" aria-hidden="true"></i>
                        <span>{{ $business['label'] }}</span>
                    </article>
                @endforeach
            </div>

            <p class="section-label">Key capabilities</p>
            <div class="feature-grid" aria-label="POS features">
                @foreach($features as $feature)
                    <div class="feature-item">
                        <i class="bi {{ $feature['icon'] }}" aria-hidden="true"></i>
                        <span>{{ $feature['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="auth-pane" aria-label="Sign in">
            <div class="login-panel" id="login">
                <div class="login-card">
                    <div class="login-logo" aria-hidden="true">
                        <i class="bi bi-cart4"></i>
                    </div>
                    <div class="login-card-header">
                        <h2>Welcome Back</h2>
                        <p class="subtitle">Sign in to manage your business.</p>
                    </div>

                    @if($errors->any())
                        <div class="login-alert" role="alert">
                            @foreach($errors->all() as $error)
                                <div>{{ $error }}</div>
                            @endforeach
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
            if (!btn || !input || !icon) return;

            btn.addEventListener('click', function () {
                var showing = input.type === 'text';
                input.type = showing ? 'password' : 'text';
                icon.className = showing ? 'bi bi-eye' : 'bi bi-eye-slash';
                btn.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
            });
        })();
    </script>
</body>
</html>
