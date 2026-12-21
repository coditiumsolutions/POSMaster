@extends('layouts.app')
@section('title', 'New Setup')
@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
    <div>
        <h1 class="h3 page-heading invoice-details-heading mb-1">New Setup</h1>
        <p class="text-muted mb-0">
            Create a separate POS copy and blank database on Hostinger for another customer,
            or refresh an existing child project’s design and code from this master.
            The live POSMaster project is never changed by Create.
        </p>
    </div>
    <a href="{{ route('setup.index') }}" class="btn btn-outline-secondary btn-sm">Back to Setup</a>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

@if($errors->any())
    <div class="alert alert-danger">
        <div class="fw-semibold mb-1">Could not complete New Setup action</div>
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if(($provider ?? 'hostinger') === 'hostinger' && !empty($showHostingerTokenForm))
    <div class="border rounded p-3 mb-4 {{ empty($hostingerTokenSaved) ? 'border-warning' : 'bg-white' }}"
         style="{{ empty($hostingerTokenSaved) ? 'background:#fff8e6;' : '' }}">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div class="fw-semibold">Hostinger API token</div>
            @if(!empty($hostingerTokenSaved) && !empty($hostingerTokenAccepted))
                <span class="badge text-bg-success">Saved on this master site</span>
            @elseif(!empty($hostingerTokenSaved))
                <span class="badge text-bg-danger">Saved token was rejected</span>
            @else
                <span class="badge text-bg-danger">Required before Create</span>
            @endif
        </div>
        @if(!empty($hostingerTokenSaved) && empty($hostingerTokenAccepted))
            <p class="small mb-2">
                Hostinger rejected the token stored in this site’s <code>.env</code>.
                Create a new token at hPanel, paste it below, then Save token.
            </p>
        @elseif(!empty($hostingerTokenSaved))
            <p class="small text-muted mb-2">
                A token is already stored in this site’s <code>.env</code>. Paste a new one below only if you need to replace it.
            </p>
        @else
            <p class="small mb-2">
                New Setup talks to Hostinger’s API to create the website and database.
                Without a token it cannot continue (the old “MCP bridge” path is disabled).
            </p>
        @endif
        <form method="POST" action="{{ route('setup.new.hostinger-token') }}">
            @csrf
            <label class="form-label" for="hostinger_api_token">
                {{ !empty($hostingerTokenSaved) ? 'Replace Hostinger API token' : 'Paste Hostinger API token' }}
            </label>
            <div class="input-group">
                <input id="hostinger_api_token" type="password" name="hostinger_api_token" class="form-control"
                       required minlength="20" maxlength="500" autocomplete="off"
                       placeholder="Paste token from hPanel → Profile → API">
                <button type="submit" class="btn btn-primary">
                    {{ !empty($hostingerTokenSaved) ? 'Update token' : 'Save token' }}
                </button>
            </div>
            <div class="form-text">
                Create a token at
                <a href="https://hpanel.hostinger.com/profile/api" target="_blank" rel="noopener">hpanel.hostinger.com/profile/api</a>
                (copy it immediately — Hostinger shows it only once), then Save token here, then Create New Project.
            </div>
        </form>
    </div>
@endif

@if(!$configured)
    <div class="alert alert-warning">
        New Setup is not fully configured yet.
        {{ $configurationHint ?? 'Ask Software to finish Hostinger New Setup configuration.' }}
    </div>
@else
    <div class="alert alert-info py-2 small">
        Provider: <strong>{{ strtoupper($provider ?? 'hostinger') }}</strong>
        — creates website + MySQL database, then deploys POSMaster code
        (fast archive deploy from this PC; no remote git/composer).
        @if(!empty($hostingerTokenSaved))
            Hostinger API token is configured.
        @endif
    </div>
@endif

@if(!empty($result))
    <div class="border rounded p-3 mb-4" style="background:#f0fdf4;">
        <h2 class="h6 mb-2">Created successfully</h2>
        <div class="row g-2 small">
            <div class="col-md-6"><strong>Project:</strong> {{ $result['project_name'] }}</div>
            <div class="col-md-6"><strong>URL:</strong> <a href="{{ $result['url'] }}" target="_blank" rel="noopener">{{ $result['url'] }}</a></div>
            <div class="col-md-6"><strong>Folder:</strong> {{ $result['folder'] ?? $result['target_root'] ?? '—' }}</div>
            <div class="col-md-6"><strong>Database:</strong> {{ $result['database'] }}</div>
            <div class="col-md-6"><strong>DB user:</strong> {{ $result['db_user'] }}</div>
            <div class="col-md-6"><strong>Admin login:</strong> {{ $result['admin_username'] }} / {{ $defaultAdminPassword ?? 'Coditium$2020' }}</div>
            <div class="col-md-6"><strong>MySQL password:</strong> {{ $defaultDbPassword ?? 'Coditium$Solutions@2020' }}</div>
        </div>
        @if(!empty($result['steps']))
            <details class="small mt-2">
                <summary>Provisioning steps</summary>
                <ol class="mb-0 mt-1">
                    @foreach($result['steps'] as $step)
                        <li>{{ $step }}</li>
                    @endforeach
                </ol>
            </details>
        @endif
        @if(!empty($result['notes']))
            <ul class="small mb-0 mt-2">
                @foreach($result['notes'] as $note)
                    <li>{{ $note }}</li>
                @endforeach
            </ul>
        @endif
    </div>
@endif

@if(!empty($refreshResult))
    <div class="border rounded p-3 mb-4" style="background:#eff6ff;">
        <h2 class="h6 mb-2">Refreshed successfully</h2>
        <div class="row g-2 small">
            <div class="col-md-6"><strong>Domain:</strong> {{ $refreshResult['domain'] ?? '—' }}</div>
            <div class="col-md-6"><strong>URL:</strong> <a href="{{ $refreshResult['url'] ?? '#' }}" target="_blank" rel="noopener">{{ $refreshResult['url'] ?? '—' }}</a></div>
            <div class="col-md-6"><strong>Folder:</strong> {{ $refreshResult['folder'] ?? '—' }}</div>
        </div>
        @if(!empty($refreshResult['steps']))
            <details class="small mt-2">
                <summary>Refresh steps</summary>
                <ol class="mb-0 mt-1">
                    @foreach($refreshResult['steps'] as $step)
                        <li>{{ $step }}</li>
                    @endforeach
                </ol>
            </details>
        @endif
        @if(!empty($refreshResult['notes']))
            <ul class="small mb-0 mt-2">
                @foreach($refreshResult['notes'] as $note)
                    <li>{{ $note }}</li>
                @endforeach
            </ul>
        @endif
    </div>
@endif

<form method="POST" action="{{ route('setup.new.store') }}" class="border rounded p-3 bg-light" id="newSetupForm">
    @csrf
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label" for="project_name">Project name *</label>
            <input id="project_name" type="text" name="project_name" class="form-control"
                   value="{{ old('project_name') }}" placeholder="e.g. Al-Noor Mart" required maxlength="80">
            <div class="form-text">Shown in the new app title / navbar.</div>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="subdomain">Subdomain *</label>
            <div class="input-group">
                <input id="subdomain" type="text" name="subdomain" class="form-control"
                       value="{{ old('subdomain') }}" placeholder="e.g. alnoor" required maxlength="40"
                       pattern="[a-z0-9]+(-[a-z0-9]+)*" style="text-transform:lowercase;"
                       title="Lowercase letters, numbers, and hyphens only">
                <span class="input-group-text">.{{ $baseDomain }}</span>
            </div>
            <div class="form-text">Creates Hostinger site <code>{subdomain}.{{ $baseDomain }}</code>.</div>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="database_name">Database name *</label>
            <input id="database_name" type="text" name="database_name" class="form-control"
                   value="{{ old('database_name') }}" placeholder="e.g. pos_alnoor" required maxlength="40"
                   pattern="[A-Za-z0-9_]+"
                   title="Letters, numbers, and underscores only">
            <div class="form-text">Hostinger will prefix with the account username automatically.</div>
        </div>
        <div class="col-md-6">
            <div class="border rounded p-3 bg-white h-100">
                <div class="fw-semibold mb-2">Fixed credentials (every new copy)</div>
                <div class="small mb-1"><strong>MySQL password:</strong> <code>{{ $defaultDbPassword }}</code></div>
                <div class="small mb-0">
                    <strong>Admin login:</strong>
                    user <code>{{ $defaultAdminUsername }}</code>,
                    password <code>{{ $defaultAdminPassword }}</code>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" value="1" id="confirm_isolated" name="confirm_isolated" required>
                <label class="form-check-label" for="confirm_isolated">
                    I understand this creates a <strong>separate</strong> copy and will <strong>not</strong> change the current live project or database.
                </label>
            </div>
        </div>
        <div class="col-12 d-flex gap-2 align-items-center flex-wrap">
            <button type="submit" class="btn btn-primary" @disabled(!$configured) id="newSetupSubmit">
                Create New Project
            </button>
            <span class="small text-muted" id="newSetupHint">Usually 1–3 minutes (website + database + file deploy).</span>
        </div>
        <div class="col-12 d-none" id="newSetupProgress">
            <div class="alert alert-warning mb-0 py-2 small">
                Creating project… keep this tab open. Do not refresh. You will see success or an error when it finishes.
            </div>
        </div>
    </div>
</form>

<div class="border rounded p-3 bg-white mt-4" id="refreshSetupCard">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
        <div>
            <h2 class="h5 mb-1">Refresh existing project from master</h2>
            <p class="small text-muted mb-0">
                Push the latest <strong>code only</strong> from this master into one child project.
                The child’s database, connection string, and images folder are never replaced.
            </p>
        </div>
    </div>

    <div class="alert alert-warning py-2 small mb-3">
        Reserved / master sites (for example <code>posmaster</code>) cannot be selected.
        Incomplete empty shells are not refreshable — finish Create New Project first.
        This action replaces code only. It does <strong>not</strong> replace the database, connection string, or images folder.
    </div>

    @if(!empty($refreshListWarning))
        <div class="alert alert-warning py-2 small">{{ $refreshListWarning }}</div>
    @endif

    @if(empty($refreshTargets))
        <div class="alert alert-secondary mb-0 small">
            No refreshable child projects found under <code>*.{{ $baseDomain }}</code> yet.
            Create a project above first, then return here to refresh it.
        </div>
    @else
        <form method="POST" action="{{ route('setup.new.refresh') }}" id="refreshSetupForm">
            @csrf
            <div class="row g-3">
                <div class="col-md-8">
                    <label class="form-label" for="refresh_subdomain">Child project *</label>
                    <select id="refresh_subdomain" name="subdomain" class="form-select" required @disabled(!$configured)>
                        <option value="">Select a project…</option>
                        @foreach($refreshTargets as $target)
                            <option value="{{ $target['subdomain'] }}" @selected(old('subdomain') === $target['subdomain'])>
                                {{ $target['subdomain'] }}.{{ $baseDomain }} — {{ $target['url'] }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" value="1" id="confirm_refresh" name="confirm_refresh" required>
                        <label class="form-check-label" for="confirm_refresh">
                            I understand this replaces <strong>code only</strong> on the selected project,
                            and will <strong>not</strong> replace its database, connection string, or images folder.
                        </label>
                    </div>
                </div>
                <div class="col-12 d-flex gap-2 align-items-center flex-wrap">
                    <button type="submit" class="btn btn-outline-primary" @disabled(!$configured) id="refreshSetupSubmit">
                        Refresh Project
                    </button>
                    <span class="small text-muted" id="refreshSetupHint">Usually 1–3 minutes (file deploy only).</span>
                </div>
                <div class="col-12 d-none" id="refreshSetupProgress">
                    <div class="alert alert-warning mb-0 py-2 small">
                        Refreshing project… keep this tab open. Do not refresh. You will see success or an error when it finishes.
                    </div>
                </div>
            </div>
        </form>
    @endif
</div>

<script>
(function () {
    const form = document.getElementById('newSetupForm');
    const btn = document.getElementById('newSetupSubmit');
    const hint = document.getElementById('newSetupHint');
    const progress = document.getElementById('newSetupProgress');

    form?.addEventListener('submit', function () {
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Creating… please wait';
        }
        if (hint) hint.textContent = 'Working… this can take a few minutes.';
        progress?.classList.remove('d-none');
    });

    const refreshForm = document.getElementById('refreshSetupForm');
    const refreshBtn = document.getElementById('refreshSetupSubmit');
    const refreshHint = document.getElementById('refreshSetupHint');
    const refreshProgress = document.getElementById('refreshSetupProgress');

    refreshForm?.addEventListener('submit', function () {
        if (refreshBtn) {
            refreshBtn.disabled = true;
            refreshBtn.textContent = 'Refreshing… please wait';
        }
        if (refreshHint) refreshHint.textContent = 'Working… this can take a few minutes.';
        refreshProgress?.classList.remove('d-none');
    });

    // If the browser restores this page from cache after a failed/hung submit, re-enable the button.
    window.addEventListener('pageshow', function () {
        if (btn && !btn.dataset.keepDisabled) {
            btn.disabled = {{ $configured ? 'false' : 'true' }};
            btn.textContent = 'Create New Project';
        }
        progress?.classList.add('d-none');
        if (hint) hint.textContent = 'Usually 1–3 minutes (website + database + file deploy).';

        if (refreshBtn && !refreshBtn.dataset.keepDisabled) {
            refreshBtn.disabled = {{ $configured ? 'false' : 'true' }};
            refreshBtn.textContent = 'Refresh Project';
        }
        refreshProgress?.classList.add('d-none');
        if (refreshHint) refreshHint.textContent = 'Usually 1–3 minutes (file deploy only).';
    });

    document.getElementById('subdomain')?.addEventListener('input', function (e) {
        e.target.value = e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, '');
    });
})();
</script>
@endsection
