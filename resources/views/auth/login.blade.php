<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Coditium POS | Billing, Inventory &amp; Sales Software for Your Business</title>
    <meta name="description" content="Billing, inventory, and sales reports in one place, built for retail shops, restaurants, pharmacies, and multi-branch businesses.">
    <meta property="og:title" content="Coditium POS | Billing, Inventory &amp; Sales Software for Your Business">
    <meta property="og:description" content="Billing, inventory, and sales reports in one place, built for retail shops, restaurants, pharmacies, and multi-branch businesses.">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:site_name" content="Coditium Solutions">
    <script type="application/ld+json">
    {!! json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'Organization',
        'name' => 'Coditium Solutions',
        'url' => 'https://www.coditium.com',
        'telephone' => '+923335191392',
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) !!}
    </script>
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
            --cyan: #0891b2;
            --cyan-soft: #67e8f9;
            --ink: #0f172a;
            --muted: #64748b;
            --card: #ffffff;
            --line: rgba(148, 163, 184, 0.28);
            --surface: #f8fafc;
            --shadow: 0 18px 40px rgba(15, 23, 42, 0.08);
            --radius: 1.15rem;
            --font-display: "Outfit", system-ui, sans-serif;
            --font-body: "Source Sans 3", system-ui, sans-serif;
            --wa: #25d366;
            --mustard: #d4a017;
            --mustard-deep: #b8860b;
        }

        * { box-sizing: border-box; }

        html { scroll-behavior: smooth; }

        body {
            margin: 0;
            font-family: var(--font-body);
            color: var(--ink);
            background: transparent;
            overflow-x: hidden;
        }

        .login-bg-stage {
            position: fixed;
            inset: 0;
            z-index: 0;
            overflow: hidden;
            pointer-events: none;
            background: #0b1f3a;
        }

        .login-bg-slide {
            position: absolute;
            inset: 0;
            background-position: center;
            background-size: cover;
            background-repeat: no-repeat;
            opacity: 0;
            transform: scale(1.04);
            transition: opacity 1.1s ease, transform 7s ease;
        }

        .login-bg-slide.is-active {
            opacity: 1;
            transform: scale(1);
        }

        .login-bg-overlay {
            position: fixed;
            inset: 0;
            z-index: 1;
            pointer-events: none;
            background: linear-gradient(180deg, rgba(11, 31, 58, 0.45) 0%, rgba(11, 31, 58, 0.28) 28%, rgba(248, 250, 252, 0.72) 58%, rgba(255, 255, 255, 0.96) 100%);
        }

        .site-nav,
        main {
            z-index: 2;
        }

        main {
            position: relative;
        }

        .domain-chip-row {
            display: flex;
            flex-wrap: wrap;
            gap: 0.45rem;
            margin-top: 1rem;
        }

        .domain-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.35rem 0.7rem;
            border-radius: 999px;
            background: rgba(11, 31, 58, 0.08);
            border: 1px solid rgba(11, 31, 58, 0.12);
            color: var(--navy);
            font-size: 0.82rem;
            font-weight: 600;
        }

        .domain-chip i { color: var(--royal); }

        a:focus-visible,
        button:focus-visible,
        input:focus-visible,
        .nav-link:focus-visible,
        .btn:focus-visible {
            outline: 3px solid rgba(212, 160, 23, 0.65);
            outline-offset: 2px;
        }

        .site-nav {
            position: sticky;
            top: 0;
            z-index: 1030;
            background: var(--navy-deep);
            border-bottom: 1px solid rgba(255, 255, 255, 0.12);
            box-shadow: 0 10px 28px rgba(7, 21, 40, 0.35);
            padding-top: 0.1rem;
            padding-bottom: 0.1rem;
            --bs-navbar-padding-y: 0.25rem;
            min-height: 0;
        }

        .site-nav .navbar-brand {
            font-family: var(--font-display);
            font-weight: 400;
            color: #fff;
            letter-spacing: -0.02em;
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            font-size: 1rem;
            padding-top: 0.2rem;
            padding-bottom: 0.2rem;
        }

        .site-nav .navbar-brand:hover { color: #fff; }

        .brand-mark {
            width: 1.75rem;
            height: 1.75rem;
            border-radius: 0.5rem;
            display: grid;
            place-items: center;
            color: var(--navy-deep);
            background: linear-gradient(135deg, var(--mustard) 0%, #f0c84a 100%);
            font-size: 0.9rem;
            flex: 0 0 auto;
        }

        .site-nav .nav-link {
            color: rgba(255, 255, 255, 0.9);
            font-weight: 400;
            font-size: 0.9rem;
            padding: 0.28rem 0.55rem !important;
        }

        .site-nav .nav-link:hover { color: var(--mustard); }

        .site-nav .navbar-toggler {
            border-color: rgba(255, 255, 255, 0.45);
            padding: 0.25rem 0.45rem;
        }

        .site-nav .navbar-toggler-icon {
            width: 1.1rem;
            height: 1.1rem;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 30 30'%3e%3cpath stroke='rgba(255, 255, 255, 0.92)' stroke-linecap='round' stroke-miterlimit='10' stroke-width='2' d='M4 7h22M4 15h22M4 23h22'/%3e%3c/svg%3e");
        }

        .btn-nav-login {
            border: 1px solid rgba(255, 255, 255, 0.35);
            background: transparent;
            color: #fff;
            font-weight: 400;
            border-radius: 0.6rem;
            padding: 0.28rem 0.75rem;
            font-size: 0.88rem;
            line-height: 1.2;
        }

        .btn-nav-login:hover {
            background: rgba(255, 255, 255, 0.12);
            color: #fff;
            border-color: rgba(255, 255, 255, 0.55);
        }

        .btn-demo {
            background: linear-gradient(135deg, var(--mustard) 0%, #e8b923 100%);
            color: var(--navy-deep) !important;
            font-weight: 400;
            border: 0;
            border-radius: 0.6rem;
            padding: 0.3rem 0.85rem;
            font-size: 0.88rem;
            line-height: 1.2;
            box-shadow: 0 6px 14px rgba(212, 160, 23, 0.24);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
        }

        .btn-demo:hover {
            filter: saturate(1.08) brightness(1.03);
            color: var(--navy-deep) !important;
            transform: translateY(-1px);
        }

        .btn-outline-soft {
            border: 1px solid #cbd5e1;
            background: #fff;
            color: var(--navy);
            font-weight: 700;
            border-radius: 0.85rem;
            padding: 0.7rem 1.15rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
        }

        .btn-outline-soft:hover {
            background: var(--surface);
            color: var(--royal);
        }

        .hero {
            position: relative;
            padding: clamp(2rem, 5vw, 4rem) 0 clamp(3rem, 6vw, 5rem);
            isolation: isolate;
            overflow: hidden;
            background: transparent;
        }

        .hero::before {
            content: "";
            position: absolute;
            inset: 0;
            z-index: -1;
            background: linear-gradient(115deg, rgba(255, 255, 255, 0.78) 0%, rgba(255, 255, 255, 0.55) 38%, rgba(255, 255, 255, 0.18) 68%, rgba(11, 31, 58, 0.18) 100%);
        }

        .hero-copy {
            position: relative;
            max-width: 36rem;
            padding: clamp(1.15rem, 2.4vw, 1.75rem) clamp(1.15rem, 2.6vw, 1.9rem);
            background: rgba(255, 255, 255, 0.9);
            border-radius: 0.35rem;
            box-shadow: none;
            border: 0;
        }

        .hero-copy h1 {
            font-family: var(--font-display);
            font-size: clamp(2.15rem, 4.4vw, 3.35rem);
            font-weight: 800;
            letter-spacing: -0.025em;
            line-height: 1.18;
            color: #04101f;
            margin: 0 0 1rem;
            max-width: 18ch;
            text-wrap: balance;
            text-shadow: none;
        }

        .hero-copy .lead {
            font-size: clamp(1.05rem, 1.55vw, 1.22rem);
            color: #0f172a;
            max-width: 34rem;
            margin-bottom: 1.5rem;
            line-height: 1.55;
            font-weight: 500;
            text-shadow: none;
        }

        .hero-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
            margin-bottom: 1.15rem;
        }

        .trust-line {
            color: var(--muted);
            font-size: 0.92rem;
            font-weight: 600;
        }

        .login-panel {
            display: flex;
            align-items: stretch;
            justify-content: center;
        }

        .login-card {
            width: min(420px, 100%);
            background: var(--card);
            border-radius: var(--radius);
            border: 1px solid var(--line);
            box-shadow: var(--shadow);
            padding: clamp(1.4rem, 3vw, 2.15rem);
        }

        .login-logo {
            width: 3.4rem;
            height: 3.4rem;
            border-radius: 1rem;
            display: grid;
            place-items: center;
            margin: 0 auto 1rem;
            color: #fff;
            font-size: 1.45rem;
            background: linear-gradient(135deg, var(--royal) 0%, var(--cyan) 100%);
            box-shadow: 0 12px 24px rgba(29, 78, 216, 0.28);
        }

        .login-card .subtitle {
            text-align: center;
            color: var(--muted);
            margin-bottom: 1.35rem;
            font-size: 0.98rem;
        }

        .form-label {
            font-weight: 600;
            font-size: 0.88rem;
            color: #334155;
            margin-bottom: 0.35rem;
        }

        .input-shell { position: relative; }

        .input-shell > i {
            position: absolute;
            left: 0.9rem;
            top: 50%;
            transform: translateY(-50%);
            color: #64748b;
            font-size: 1rem;
            pointer-events: none;
        }

        .input-shell .form-control {
            height: 3rem;
            padding-left: 2.55rem;
            border-radius: 0.85rem;
            border: 1px solid #dbe3ef;
            background: #f8fafc;
            font-size: 0.98rem;
            transition: border-color 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
        }

        .input-shell .form-control:focus {
            background: #fff;
            border-color: #38bdf8;
            box-shadow: 0 0 0 0.25rem rgba(34, 211, 238, 0.18);
        }

        .input-shell.password-shell .form-control { padding-right: 2.75rem; }

        .toggle-password {
            position: absolute;
            right: 0.35rem;
            top: 50%;
            transform: translateY(-50%);
            border: 0;
            background: transparent;
            width: 2.35rem;
            height: 2.35rem;
            border-radius: 0.65rem;
            color: #64748b;
            display: grid;
            place-items: center;
        }

        .toggle-password:hover {
            background: #eef2ff;
            color: var(--royal);
        }

        .login-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            margin: 0.85rem 0 1.25rem;
            font-size: 0.9rem;
        }

        .login-meta .form-check-input {
            width: 1.05rem;
            height: 1.05rem;
            border-radius: 0.3rem;
            border-color: #cbd5e1;
        }

        .login-meta .form-check-input:checked {
            background-color: var(--royal);
            border-color: var(--royal);
        }

        .login-meta .form-check-label {
            color: #475569;
            font-weight: 500;
        }

        .forgot-link {
            color: var(--royal);
            font-weight: 600;
            text-decoration: none;
            white-space: nowrap;
        }

        .forgot-link:hover {
            color: var(--cyan);
            text-decoration: underline;
        }

        .btn-login {
            width: 100%;
            height: 3.05rem;
            border: 0;
            border-radius: 0.9rem;
            font-family: var(--font-display);
            font-weight: 700;
            font-size: 1.02rem;
            letter-spacing: 0.01em;
            color: #fff;
            background: linear-gradient(135deg, #1d4ed8 0%, #0891b2 100%);
            box-shadow: 0 12px 24px rgba(29, 78, 216, 0.28);
            transition: transform 0.18s ease, box-shadow 0.18s ease, filter 0.18s ease;
        }

        .btn-login:hover {
            color: #fff;
            transform: translateY(-2px);
            box-shadow: 0 16px 28px rgba(29, 78, 216, 0.36);
            filter: saturate(1.08);
        }

        .btn-login:active {
            transform: translateY(0);
            box-shadow: 0 8px 16px rgba(29, 78, 216, 0.25);
        }

        .login-alert {
            border: 0;
            border-radius: 0.85rem;
            background: #fef2f2;
            color: #991b1b;
            font-size: 0.9rem;
            padding: 0.75rem 0.9rem;
            margin-bottom: 1rem;
        }

        .login-footnote {
            margin-top: 1.15rem;
            text-align: center;
            color: #94a3b8;
            font-size: 0.78rem;
        }

        .section {
            padding: clamp(3rem, 6vw, 5rem) 0;
            background: rgba(255, 255, 255, 0.94);
        }

        .section-muted { background: rgba(248, 250, 252, 0.96); }

        .section-title {
            font-family: var(--font-display);
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--navy);
            margin-bottom: 0.5rem;
        }

        .section-lead {
            color: var(--muted);
            max-width: 40rem;
            margin: 0 auto 2.25rem;
        }

        .feature-card,
        .audience-tile,
        .step-card,
        .shot-card,
        .quote-card {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            height: 100%;
        }

        .feature-card {
            padding: 1.5rem;
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }

        .feature-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 22px 44px rgba(15, 23, 42, 0.1);
        }

        .feature-icon,
        .audience-icon,
        .step-num {
            width: 2.75rem;
            height: 2.75rem;
            border-radius: 0.8rem;
            display: grid;
            place-items: center;
            margin-bottom: 1rem;
            color: #fff;
            background: linear-gradient(135deg, var(--royal), var(--cyan));
            font-size: 1.15rem;
        }

        .feature-card h3,
        .step-card h3,
        .audience-tile h3 {
            font-family: var(--font-display);
            font-size: 1.1rem;
            font-weight: 700;
            color: var(--navy);
            margin-bottom: 0.5rem;
        }

        .feature-card p,
        .step-card p {
            color: #64748b;
            margin: 0;
            font-size: 0.95rem;
        }

        .audience-tile {
            padding: 1.25rem 1rem;
            text-align: center;
        }

        .audience-icon { margin: 0 auto 0.85rem; }

        .step-card { padding: 1.5rem; position: relative; }

        .step-num {
            font-family: var(--font-display);
            font-weight: 800;
            font-size: 1rem;
        }

        .shot-card {
            min-height: 180px;
            display: grid;
            place-items: center;
            background:
                linear-gradient(135deg, rgba(29, 78, 216, 0.06), rgba(8, 145, 178, 0.08)),
                #fff;
            color: var(--muted);
            text-align: center;
            padding: 1.5rem;
        }

        .shot-card img {
            width: 100%;
            height: 160px;
            object-fit: cover;
            border-radius: 0.75rem;
            background: #e2e8f0;
        }

        .quote-card {
            padding: 1.5rem;
            color: #64748b;
        }

        .quote-card strong {
            display: block;
            margin-top: 1rem;
            color: var(--navy);
            font-family: var(--font-display);
        }

        .accordion-button {
            font-family: var(--font-display);
            font-weight: 700;
            color: var(--navy);
        }

        .accordion-button:not(.collapsed) {
            background: #eff6ff;
            color: var(--royal);
            box-shadow: none;
        }

        .accordion-item {
            border: 1px solid var(--line);
            border-radius: 0.85rem !important;
            overflow: hidden;
            margin-bottom: 0.75rem;
        }

        .cta-banner {
            background:
                radial-gradient(circle at 15% 20%, rgba(34, 211, 238, 0.2), transparent 35%),
                linear-gradient(135deg, var(--navy-deep) 0%, var(--navy) 45%, #123a7a 100%);
            color: #fff;
            border-radius: calc(var(--radius) + 0.25rem);
            padding: clamp(2rem, 4vw, 3rem);
            box-shadow: 0 24px 50px rgba(7, 21, 40, 0.28);
        }

        .cta-banner h2 {
            font-family: var(--font-display);
            font-weight: 800;
            letter-spacing: -0.02em;
            margin-bottom: 0.65rem;
        }

        .cta-banner p { color: rgba(226, 232, 240, 0.9); margin-bottom: 1.25rem; }

        .cta-banner a.contact-link {
            color: var(--cyan-soft);
            font-weight: 600;
            text-decoration: none;
        }

        .cta-banner a.contact-link:hover { text-decoration: underline; }

        .site-footer {
            border-top: 1px solid var(--line);
            padding: 1.5rem 0;
            color: var(--muted);
            font-size: 0.92rem;
        }

        .site-footer a {
            color: var(--royal);
            font-weight: 600;
            text-decoration: none;
        }

        .site-footer a:hover { text-decoration: underline; }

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
            .hero-copy { margin-bottom: 2rem; }
            .login-meta {
                flex-direction: column;
                align-items: flex-start;
            }
        }
    </style>
</head>
<body>
    @php
        $whatsappDemoUrl = 'https://wa.me/923335191392?text=Hi%2C%20I%20would%20like%20a%20demo%20of%20Coditium%20POS';
        $domainBackgrounds = [
            [
                'label' => 'Utility Store',
                'image' => 'https://images.unsplash.com/photo-1604719312566-8912e9227c6a?auto=format&fit=crop&w=1920&q=80',
            ],
            [
                'label' => 'Dairy',
                'image' => 'https://images.unsplash.com/photo-1628088062854-d1870b4553da?auto=format&fit=crop&w=1920&q=80',
            ],
            [
                'label' => 'Poultry Farm',
                'image' => 'https://images.unsplash.com/photo-1548550023-2bdb3c5beed7?auto=format&fit=crop&w=1920&q=80',
            ],
            [
                'label' => 'Medicine',
                'image' => 'https://images.unsplash.com/photo-1587854692152-cbe660dbde88?auto=format&fit=crop&w=1920&q=80',
            ],
        ];
    @endphp

    <div class="login-bg-stage" aria-hidden="true">
        @foreach($domainBackgrounds as $index => $domain)
            <div class="login-bg-slide{{ $index === 0 ? ' is-active' : '' }}"
                 style="background-image: url('{{ $domain['image'] }}');"
                 data-domain="{{ $domain['label'] }}"></div>
        @endforeach
    </div>
    <div class="login-bg-overlay" aria-hidden="true"></div>

    <nav class="navbar navbar-expand-lg site-nav" aria-label="Primary">
        <div class="container">
            <a class="navbar-brand" href="#top">
                <span class="brand-mark" aria-hidden="true"><i class="bi bi-cart4"></i></span>
                Coditium POS
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#primaryNav" aria-controls="primaryNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="primaryNav">
                <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">
                    <li class="nav-item"><a class="nav-link" href="#features">Features</a></li>
                    <li class="nav-item"><a class="nav-link" href="#who-its-for">Who It's For</a></li>
                    <li class="nav-item"><a class="nav-link" href="#how-it-works">How It Works</a></li>
                    <li class="nav-item"><a class="nav-link" href="#faq">FAQ</a></li>
                    <li class="nav-item"><a class="nav-link" href="#contact">Contact</a></li>
                    <li class="nav-item ms-lg-2">
                        <a class="btn btn-nav-login" href="#login" id="navLoginBtn">Login</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <main id="top">
        <section class="hero">
            <div class="container">
                <div class="row align-items-center g-4 g-lg-5">
                    <div class="col-lg-6 hero-copy">
                        <h1>Run Your Entire Store from One Simple POS</h1>
                        <p class="lead">Billing, inventory, and sales reports in one place — built for Utility Stores, Dairy, Poultry Farms, and Medicine shops.</p>
                        <div class="domain-chip-row" aria-label="Supported business domains">
                            <span class="domain-chip"><i class="bi bi-shop" aria-hidden="true"></i> Utility Store</span>
                            <span class="domain-chip"><i class="bi bi-cup-straw" aria-hidden="true"></i> Dairy</span>
                            <span class="domain-chip"><i class="bi bi-egg-fried" aria-hidden="true"></i> Poultry Farm</span>
                            <span class="domain-chip"><i class="bi bi-capsule" aria-hidden="true"></i> Medicine</span>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="login-panel" id="login">
                            <div class="login-card">
                                <div class="login-logo" aria-hidden="true">
                                    <i class="bi bi-cart4"></i>
                                </div>
                                <p class="subtitle">Sign in to access your POS dashboard.</p>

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
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="section" id="features">
            <div class="container">
                <div class="text-center">
                    <h2 class="section-title">Everything you need to run the counter</h2>
                    <p class="section-lead">Inventory, billing, reports, and staff control—designed for busy shops in Pakistan.</p>
                </div>
                <div class="row g-4">
                    <div class="col-md-6 col-xl-3">
                        <article class="feature-card">
                            <div class="feature-icon" aria-hidden="true"><i class="bi bi-box-seam"></i></div>
                            <h3>Never run out of stock</h3>
                            <p>Track inventory across all branches in real time and get low-stock alerts.</p>
                        </article>
                    </div>
                    <div class="col-md-6 col-xl-3">
                        <article class="feature-card">
                            <div class="feature-icon" aria-hidden="true"><i class="bi bi-lightning-charge"></i></div>
                            <h3>Bill customers in seconds</h3>
                            <p>Fast checkout with barcode scanning, receipts, and multiple payment methods.</p>
                        </article>
                    </div>
                    <div class="col-md-6 col-xl-3">
                        <article class="feature-card">
                            <div class="feature-icon" aria-hidden="true"><i class="bi bi-graph-up-arrow"></i></div>
                            <h3>See what's making money</h3>
                            <p>Daily sales, profit, and best-seller reports on your phone.</p>
                        </article>
                    </div>
                    <div class="col-md-6 col-xl-3">
                        <article class="feature-card">
                            <div class="feature-icon" aria-hidden="true"><i class="bi bi-people"></i></div>
                            <h3>Manage staff and branches</h3>
                            <p>Control who can see and do what, from anywhere.</p>
                        </article>
                    </div>
                </div>
            </div>
        </section>

        <section class="section section-muted" id="who-its-for">
            <div class="container">
                <div class="text-center">
                    <h2 class="section-title">Who it's for</h2>
                    <p class="section-lead">Focused on Utility Stores, Dairy, Poultry Farms, and Medicine businesses.</p>
                </div>
                <div class="row g-3 g-md-4">
                    @foreach([
                        ['bi-shop', 'Utility Store'],
                        ['bi-cup-straw', 'Dairy'],
                        ['bi-egg-fried', 'Poultry Farm'],
                        ['bi-capsule', 'Medicine'],
                    ] as [$icon, $label])
                        <div class="col-6 col-md-3">
                            <div class="audience-tile">
                                <div class="audience-icon" aria-hidden="true"><i class="bi {{ $icon }}"></i></div>
                                <h3 class="mb-0" style="font-size:0.98rem;">{{ $label }}</h3>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="section" id="how-it-works">
            <div class="container">
                <div class="text-center">
                    <h2 class="section-title">How it works</h2>
                    <p class="section-lead">From first call to first sale—without slowing down your shop floor.</p>
                </div>
                <div class="row g-4">
                    <div class="col-md-4">
                        <article class="step-card">
                            <div class="step-num" aria-hidden="true">1</div>
                            <h3>Sign up or request a demo</h3>
                            <p>Tell us about your store and we will show Coditium POS in action.</p>
                        </article>
                    </div>
                    <div class="col-md-4">
                        <article class="step-card">
                            <div class="step-num" aria-hidden="true">2</div>
                            <h3>We set up your products and branches</h3>
                            <p>Import catalog, configure branches, and prepare your team to go live.</p>
                        </article>
                    </div>
                    <div class="col-md-4">
                        <article class="step-card">
                            <div class="step-num" aria-hidden="true">3</div>
                            <h3>Start selling and track growth</h3>
                            <p>Bill customers, watch inventory, and follow sales from day one.</p>
                        </article>
                    </div>
                </div>
            </div>
        </section>

        <section class="section section-muted" id="screenshots" aria-labelledby="screenshots-heading">
            <div class="container">
                <div class="text-center">
                    <h2 class="section-title" id="screenshots-heading">See Coditium POS</h2>
                    <p class="section-lead">Product screenshots coming soon.</p>
                </div>
                {{-- TODO: replace with real product screenshots --}}
                <div class="row g-4">
                    <div class="col-md-4">
                        <div class="shot-card">
                            <img src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='640' height='360'%3E%3Crect fill='%23e2e8f0' width='100%25' height='100%25'/%3E%3Ctext x='50%25' y='50%25' dominant-baseline='middle' text-anchor='middle' fill='%2364748b' font-family='sans-serif' font-size='22'%3EPOS screen placeholder%3C/text%3E%3C/svg%3E" alt="Placeholder for Coditium POS sales screen screenshot">
                            <span class="mt-2 d-block">Sales screen (TODO)</span>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="shot-card">
                            <img src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='640' height='360'%3E%3Crect fill='%23e2e8f0' width='100%25' height='100%25'/%3E%3Ctext x='50%25' y='50%25' dominant-baseline='middle' text-anchor='middle' fill='%2364748b' font-family='sans-serif' font-size='22'%3EInventory placeholder%3C/text%3E%3C/svg%3E" alt="Placeholder for Coditium POS inventory screenshot">
                            <span class="mt-2 d-block">Inventory (TODO)</span>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="shot-card">
                            <img src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='640' height='360'%3E%3Crect fill='%23e2e8f0' width='100%25' height='100%25'/%3E%3Ctext x='50%25' y='50%25' dominant-baseline='middle' text-anchor='middle' fill='%2364748b' font-family='sans-serif' font-size='22'%3EReports placeholder%3C/text%3E%3C/svg%3E" alt="Placeholder for Coditium POS reports screenshot">
                            <span class="mt-2 d-block">Reports (TODO)</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="section" id="testimonials" aria-labelledby="testimonials-heading">
            <div class="container">
                <div class="text-center">
                    <h2 class="section-title" id="testimonials-heading">What customers say</h2>
                    <p class="section-lead">Real stories will appear here once confirmed.</p>
                </div>
                {{-- TODO: replace with real customer testimonials --}}
                <div class="row g-4">
                    <div class="col-md-4">
                        <blockquote class="quote-card">
                            <p class="mb-0">“TODO: Add a short customer quote about billing speed or inventory control.”</p>
                            <strong>Customer name · Business type</strong>
                        </blockquote>
                    </div>
                    <div class="col-md-4">
                        <blockquote class="quote-card">
                            <p class="mb-0">“TODO: Add a short customer quote about multi-branch or reporting.”</p>
                            <strong>Customer name · Business type</strong>
                        </blockquote>
                    </div>
                    <div class="col-md-4">
                        <blockquote class="quote-card">
                            <p class="mb-0">“TODO: Add a short customer quote about support or onboarding.”</p>
                            <strong>Customer name · Business type</strong>
                        </blockquote>
                    </div>
                </div>
            </div>
        </section>

        <section class="section section-muted" id="faq">
            <div class="container">
                <div class="text-center">
                    <h2 class="section-title">FAQ</h2>
                    <p class="section-lead">Quick answers to common questions. Confirm details with the Coditium team before publishing.</p>
                </div>
                {{-- TODO: confirm FAQ answers with Coditium --}}
                <div class="row justify-content-center">
                    <div class="col-lg-8">
                        <div class="accordion" id="faqAccordion">
                            <div class="accordion-item">
                                <h3 class="accordion-header" id="faqOneHeading">
                                    <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#faqOne" aria-expanded="true" aria-controls="faqOne">
                                        What hardware do I need?
                                    </button>
                                </h3>
                                <div id="faqOne" class="accordion-collapse collapse show" aria-labelledby="faqOneHeading" data-bs-parent="#faqAccordion">
                                    <div class="accordion-body">
                                        A computer or tablet with a browser is enough to start. Optional barcode scanners, receipt printers, and cash drawers are supported. <!-- TODO: confirm FAQ answers with Coditium -->
                                    </div>
                                </div>
                            </div>
                            <div class="accordion-item">
                                <h3 class="accordion-header" id="faqTwoHeading">
                                    <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faqTwo" aria-expanded="false" aria-controls="faqTwo">
                                        Does it work offline?
                                    </button>
                                </h3>
                                <div id="faqTwo" class="accordion-collapse collapse" aria-labelledby="faqTwoHeading" data-bs-parent="#faqAccordion">
                                    <div class="accordion-body">
                                        Coditium POS is designed to keep your counter moving when connectivity dips, then sync when you are back online. <!-- TODO: confirm FAQ answers with Coditium -->
                                    </div>
                                </div>
                            </div>
                            <div class="accordion-item">
                                <h3 class="accordion-header" id="faqThreeHeading">
                                    <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faqThree" aria-expanded="false" aria-controls="faqThree">
                                        Can you migrate my existing data?
                                    </button>
                                </h3>
                                <div id="faqThree" class="accordion-collapse collapse" aria-labelledby="faqThreeHeading" data-bs-parent="#faqAccordion">
                                    <div class="accordion-body">
                                        Yes—products, customers, and stock can usually be imported during setup. Share a sample export and we will confirm the best path. <!-- TODO: confirm FAQ answers with Coditium -->
                                    </div>
                                </div>
                            </div>
                            <div class="accordion-item">
                                <h3 class="accordion-header" id="faqFourHeading">
                                    <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faqFour" aria-expanded="false" aria-controls="faqFour">
                                        Do you provide training and support?
                                    </button>
                                </h3>
                                <div id="faqFour" class="accordion-collapse collapse" aria-labelledby="faqFourHeading" data-bs-parent="#faqAccordion">
                                    <div class="accordion-body">
                                        Local onboarding and ongoing support are available so your team can bill with confidence from day one. <!-- TODO: confirm FAQ answers with Coditium -->
                                    </div>
                                </div>
                            </div>
                            <div class="accordion-item">
                                <h3 class="accordion-header" id="faqFiveHeading">
                                    <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faqFive" aria-expanded="false" aria-controls="faqFive">
                                        Can I manage multiple branches?
                                    </button>
                                </h3>
                                <div id="faqFive" class="accordion-collapse collapse" aria-labelledby="faqFiveHeading" data-bs-parent="#faqAccordion">
                                    <div class="accordion-body">
                                        Yes. Track stock, sales, and staff permissions across branches from one place. <!-- TODO: confirm FAQ answers with Coditium -->
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="section" id="contact">
            <div class="container">
                <div class="cta-banner">
                    <div class="row align-items-center g-3">
                        <div class="col-lg-8">
                            <h2>Ready to simplify your store?</h2>
                            <p class="mb-2">Book a free demo with Coditium Solutions and see Coditium POS on your counter.</p>
                            <p class="mb-0">
                                Cell / WhatsApp:
                                <a class="contact-link" href="tel:+923335191392">0333-5191392</a>
                                ·
                                <a class="contact-link" href="https://www.coditium.com" target="_blank" rel="noopener noreferrer">www.coditium.com</a>
                            </p>
                        </div>
                        <div class="col-lg-4 text-lg-end">
                            <a class="btn btn-nav-login" href="#login" id="contactLoginBtn">Go to Login</a>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="container d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
            <div>© 2026 Coditium Solutions. All rights reserved.</div>
            <div>
                <a href="https://www.coditium.com" target="_blank" rel="noopener noreferrer">Coditium Solutions</a>
            </div>
        </div>
    </footer>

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

        (function () {
            function focusLogin() {
                var field = document.getElementById('user_name');
                var card = document.getElementById('login');
                if (card) {
                    card.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                if (field) {
                    setTimeout(function () { field.focus(); }, 350);
                }
            }

            var navLogin = document.getElementById('navLoginBtn');
            var contactLogin = document.getElementById('contactLoginBtn');
            [navLogin, contactLogin].forEach(function (el) {
                if (!el) return;
                el.addEventListener('click', function (e) {
                    e.preventDefault();
                    focusLogin();
                });
            });

            if (window.location.hash === '#login') {
                focusLogin();
            }
        })();

        (function () {
            var slides = Array.prototype.slice.call(document.querySelectorAll('.login-bg-slide'));
            if (slides.length < 2) return;
            var index = 0;
            window.setInterval(function () {
                slides[index].classList.remove('is-active');
                index = (index + 1) % slides.length;
                slides[index].classList.add('is-active');
            }, 6500);
        })();
    </script>
</body>
</html>
