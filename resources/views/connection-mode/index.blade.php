@extends('layouts.app')

@section('title', 'Connection Mode')

@section('content')
@php
    $offline = ($summary['mode'] ?? 'online') === \App\Support\ConnectionMode::OFFLINE;
    $busy = !empty($summary['sync_busy']);
    $statusLabel = $offline ? 'OFFLINE' : 'ONLINE';
    $statusHint = $offline
        ? 'You are using the LOCAL database on this PC.'
        : 'You are using the ONLINE (Hostinger) database.';
    $switchMode = $offline ? 'online' : 'offline';
    $switchLabel = $offline ? 'Go Online' : 'Go Offline';
    $siteKey = $offlineSite['site_key'] ?? ($siteBinding['site_key'] ?? null);
    $binding = $siteBinding ?? [];
@endphp

<div class="container-fluid">
    <div class="mb-3">
        <h1 class="h3 page-heading mb-1">Online / Offline Database</h1>
        <p class="text-muted mb-0">
            Each online shop (for example qasimmart) can create its own offline PC copy.
            Offline mode is for a <strong>local PC MySQL copy</strong> (XAMPP).
        </p>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="card mb-4 border {{ !empty($binding['matched']) ? 'border-success' : 'border-danger' }}">
        <div class="card-body">
            <h2 class="h5 mb-3">Site ↔ database match</h2>
            <dl class="row mb-0 small">
                <dt class="col-sm-4">This site</dt>
                <dd class="col-sm-8">
                    <strong>{{ $binding['host'] ?: '—' }}</strong>
                    @if(!empty($binding['site_key']))
                        · subdomain/key <strong>{{ $binding['site_key'] }}</strong>
                    @endif
                </dd>
                <dt class="col-sm-4">Must use database</dt>
                <dd class="col-sm-8"><strong>{{ $binding['expected_database'] ?? '—' }}</strong></dd>
                <dt class="col-sm-4">Online .env database</dt>
                <dd class="col-sm-8">{{ $binding['env_database'] ?? '—' }}</dd>
                <dt class="col-sm-4">Active profile database</dt>
                <dd class="col-sm-8">{{ $binding['profile_database'] ?: '—' }}</dd>
                <dt class="col-sm-4">Match</dt>
                <dd class="col-sm-8">
                    @if(!empty($binding['matched']))
                        <span class="badge text-bg-success">Matched</span>
                        {{ $binding['site_key'] ?? 'site' }} uses {{ $binding['expected_database'] ?? 'its database' }}.
                    @else
                        <span class="badge text-bg-danger">Not matched</span>
                        This site must use <strong>{{ $binding['expected_database'] ?? 'its matching database' }}</strong>.
                    @endif
                </dd>
            </dl>
            <p class="small text-muted mb-0 mt-2">
                Example: <code>posmaster.coditium.com</code> → <code>u627902364_posmaster</code>,
                <code>chicken.coditium.com</code> → <code>u627902364_chicken</code>.
            </p>
        </div>
    </div>

    <div class="pos-mode-status-panel {{ $offline ? 'is-offline' : 'is-online' }} mb-4">
        <div class="pos-mode-status-label">Current mode</div>
        <div class="pos-mode-status-title">{{ $statusLabel }}</div>
        <div class="pos-mode-status-hint">{{ $statusHint }}</div>
        <div class="pos-mode-status-meta">
            Database: <strong>{{ $summary['database'] ?? '—' }}</strong>
            · Host: <strong>{{ $summary['host'] ?? '—' }}</strong>
            @if($siteKey)
                · Site: <strong>{{ $siteKey }}</strong>
            @endif
        </div>

        <form method="POST" action="{{ route('connection-mode.switch') }}" class="mt-3">
            @csrf
            <input type="hidden" name="mode" value="{{ $switchMode }}">
            <button type="submit"
                    class="btn btn-lg {{ $offline ? 'btn-success' : 'btn-warning' }} px-4"
                    {{ $busy ? 'disabled' : '' }}>
                {{ $switchLabel }}
            </button>
        </form>

        @if(!$offline)
            <div class="mt-3">
                <a href="{{ route('connection-mode.force-offline') }}" class="btn btn-outline-warning">
                    Internet down? Force Offline now
                </a>
                <div class="small text-muted mt-1">
                    Use this if Go Offline errors. Needs a previous Pull and XAMPP MySQL running.
                </div>
            </div>
        @endif

        @if($busy)
            <div class="mt-2 small text-muted">Sync in progress: {{ $summary['sync_busy'] }} — wait, then try again.</div>
        @endif
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-body">
                    <h2 class="h5 mb-3">Connection details</h2>
                    <dl class="row mb-0 small">
                        <dt class="col-sm-4">Mode</dt>
                        <dd class="col-sm-8">
                            <span class="badge {{ $offline ? 'text-bg-warning' : 'text-bg-success' }}">
                                {{ $offline ? 'Offline' : 'Online' }}
                            </span>
                        </dd>
                        <dt class="col-sm-4">Host</dt>
                        <dd class="col-sm-8">{{ $summary['host'] ?? '—' }}:{{ $summary['port'] ?? '—' }}</dd>
                        <dt class="col-sm-4">Database</dt>
                        <dd class="col-sm-8">{{ $summary['database'] ?? '—' }}</dd>
                        <dt class="col-sm-4">Local ready</dt>
                        <dd class="col-sm-8">{{ $localDbReady ? 'Yes' : 'No — Pull first' }}</dd>
                        <dt class="col-sm-4">Last pull</dt>
                        <dd class="col-sm-8">{{ $summary['last_pull_at'] ?? '—' }}</dd>
                        <dt class="col-sm-4">Last push</dt>
                        <dd class="col-sm-8">{{ $summary['last_push_at'] ?? '—' }}</dd>
                        <dt class="col-sm-4">Pending push</dt>
                        <dd class="col-sm-8"><strong>{{ $pending }}</strong> outbox row(s)</dd>
                        <dt class="col-sm-4">Local MySQL</dt>
                        <dd class="col-sm-8">{{ $localReachable ? 'reachable' : 'not reachable — start XAMPP MySQL' }}</dd>
                        <dt class="col-sm-4">Online MySQL</dt>
                        <dd class="col-sm-8">{{ $onlineReachable ? 'reachable' : 'not reachable right now' }}</dd>
                    </dl>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-body">
                    <h2 class="h5 mb-3">Sync / Offline PC setup</h2>
                    <p class="small text-muted mb-2">
                        Download the Offline Installer while this site is online.
                        After that, the PC can install and run this shop without internet.
                    </p>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <a href="{{ route('connection-mode.offline-installer') }}"
                           class="btn btn-dark">
                            Download Offline Installer
                            @if($siteKey)
                                ({{ $siteKey }})
                            @endif
                        </a>
                        <a href="{{ route('connection-mode.offline-extract') }}"
                           class="btn btn-outline-dark">
                            Download Extract Helper
                        </a>
                        <a href="{{ route('connection-mode.offline-site-package') }}"
                           class="btn btn-outline-dark">
                            Site binding only
                        </a>
                        <form method="POST" action="{{ route('connection-mode.pull') }}"
                              onsubmit="return confirm('This overwrites the local database with Online data. Continue?');">
                            @csrf
                            <button type="submit" class="btn btn-outline-primary" {{ $busy ? 'disabled' : '' }}>
                                Pull from Online
                            </button>
                        </form>
                        <form method="POST" action="{{ route('connection-mode.push') }}">
                            @csrf
                            <button type="submit" class="btn btn-outline-info" {{ $busy ? 'disabled' : '' }}>
                                Push to Online{{ $pending > 0 ? ' (' . $pending . ')' : '' }}
                            </button>
                        </form>
                    </div>
                    <ol class="small text-muted mb-0">
                        <li>XAMPP must already be on the PC at <code>C:\xampp</code>.</li>
                        <li>Click <strong>Download Extract Helper</strong> and <strong>Download Offline Installer</strong> (needs internet once).</li>
                        <li>Copy both zips to the PC. Unzip the small extract helper, then run <code>Extract-Offline.bat</code> on the installer zip.</li>
                        <li>Do not use Windows Extract All for the large installer zip. It can skip files and the local site then fails.</li>
                        <li>In the extracted folder, run <code>Install-Offline.bat</code>. It installs to <code>POSMaster-Offline-{{ $siteKey ?: 'sitename' }}</code> and restores this shop database.</li>
                        <li>Run <code>Start-Offline.bat</code> from that installed folder. The window prints the local URL, and the same address is saved in <code>LOCAL-URL.txt</code>.</li>
                        <li>If port 8000 is already used by another POS copy, this shop opens on the next free port, for example <code>http://127.0.0.1:8001</code>.</li>
                        <li>Login with this shop’s username and password. Internet is not required after the download.</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
