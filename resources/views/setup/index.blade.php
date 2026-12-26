@extends('layouts.app')
@section('title', 'Setup')
@section('content')
<div class="modules-page-head">
    <h1 class="page-heading">Setup</h1>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-md-6 col-lg-4">
        <a class="text-decoration-none" href="{{ route('setup.system') }}">
            <div class="metric-card h-100" style="border-color:#93c5fd; background:#eff6ff;">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <i class="bi bi-gear-wide-connected" style="color:#2563eb;font-size:1.35rem;"></i>
                    <span class="fw-semibold text-dark">System Setup</span>
                </div>
                <div class="small text-muted">Top Navbar, Print Slip heading, and Print Slip image</div>
            </div>
        </a>
    </div>
    @if(config('new_setup.enabled'))
    <div class="col-12 col-md-6 col-lg-4">
        <a class="text-decoration-none" href="{{ route('setup.new') }}">
            <div class="metric-card h-100" style="border-color:#fcd34d; background:#fffbeb;">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <i class="bi bi-copy" style="color:#b45309;font-size:1.35rem;"></i>
                    <span class="fw-semibold text-dark">New Setup</span>
                </div>
                <div class="small text-muted">Create a separate blank copy (new DB + subdomain) for another customer</div>
            </div>
        </a>
    </div>
    <div class="col-12 col-md-6 col-lg-4">
        <a class="text-decoration-none" href="#refresh-design">
            <div class="metric-card h-100" style="border-color:#86efac; background:#f0fdf4;">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <i class="bi bi-arrow-repeat" style="color:#15803d;font-size:1.35rem;"></i>
                    <span class="fw-semibold text-dark">Refresh Design</span>
                </div>
                <div class="small text-muted">Refresh an existing child project’s design and code from this master</div>
            </div>
        </a>
    </div>
    @endif
    <div class="col-12 col-md-6 col-lg-4">
        <a class="text-decoration-none" href="#project-backup">
            <div class="metric-card h-100" style="border-color:#c4b5fd; background:#f5f3ff;">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <i class="bi bi-hdd" style="color:#6d28d9;font-size:1.35rem;"></i>
                    <span class="fw-semibold text-dark">Backup Project</span>
                </div>
                <div class="small text-muted">Save hosted files, database, folders, and images to a local folder</div>
            </div>
        </a>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

@if($errors->any())
    <div class="alert alert-danger">
        <div class="fw-semibold mb-1">Could not complete setup action</div>
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if(!empty($refreshEnabled))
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

    <div class="border rounded p-3 bg-white mb-4" id="refresh-design">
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

        @if(empty($refreshConfigured))
            <div class="alert alert-warning py-2 small">
                Refresh Design is not fully configured yet.
                {{ $refreshConfigurationHint ?? 'Ask Software to finish Hostinger New Setup configuration.' }}
            </div>
        @endif

        @if(!empty($refreshListWarning))
            <div class="alert alert-warning py-2 small">{{ $refreshListWarning }}</div>
        @endif

        @if(empty($refreshTargets))
            <div class="alert alert-secondary mb-0 small">
                No refreshable child projects found under <code>*.{{ $baseDomain }}</code> yet.
                Create a project from New Setup first, then return here to refresh it.
            </div>
        @else
            <form method="POST" action="{{ route('setup.refresh') }}" id="refreshSetupForm">
                @csrf
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label" for="refresh_subdomain">Child project *</label>
                        <select id="refresh_subdomain" name="subdomain" class="form-select" required @disabled(empty($refreshConfigured))>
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
                        <button type="submit" class="btn btn-outline-primary" @disabled(empty($refreshConfigured)) id="refreshSetupSubmit">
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

        window.addEventListener('pageshow', function () {
            if (refreshBtn && !refreshBtn.dataset.keepDisabled) {
                refreshBtn.disabled = {{ !empty($refreshConfigured) ? 'false' : 'true' }};
                refreshBtn.textContent = 'Refresh Project';
            }
            refreshProgress?.classList.add('d-none');
            if (refreshHint) refreshHint.textContent = 'Usually 1–3 minutes (file deploy only).';
        });
    })();
    </script>
@endif

@if(!empty($backupResult))
    <div class="border rounded p-3 mb-4" style="background:#f5f3ff;">
        <h2 class="h6 mb-2">Backup saved</h2>
        <div class="row g-2 small">
            <div class="col-md-6"><strong>Project:</strong> {{ $backupResult['site'] ?? '—' }}</div>
            <div class="col-md-6"><strong>Database:</strong> {{ $backupResult['database'] ?? '—' }}</div>
            <div class="col-md-6"><strong>Files copied:</strong> {{ $backupResult['files_copied'] ?? '—' }}</div>
            <div class="col-md-6"><strong>Image files:</strong> {{ $backupResult['image_files'] ?? '—' }}</div>
            <div class="col-12"><strong>Folder:</strong> <code>{{ $backupResult['folder'] ?? '—' }}</code></div>
        </div>
        @if(!empty($backupResult['download_id']))
            <a class="btn btn-outline-primary btn-sm mt-3" href="{{ route('setup.backup.download', $backupResult['download_id']) }}">Download backup zip</a>
        @endif
        <p class="small text-muted mb-0 mt-2">Open <code>RESTORE.txt</code> in that folder to create a new local copy. The backup includes <code>.env</code>, so keep the folder private.</p>
    </div>
@endif

<div class="border rounded p-3 bg-white mb-4" id="project-backup">
    <div class="mb-2">
        <h2 class="h5 mb-1">Backup project to a local folder</h2>
        <p class="small text-muted mb-0">
            Saves the application folders, hosted files, product images, <code>.env</code>, and a full database dump.
            Use that folder later to create a separate local copy. The live project is not changed.
        </p>
    </div>

    @if(empty($backupCanWriteLocalFolder))
        <div class="alert alert-warning py-2 small">
            This page is running on the hosted server, so it cannot write to a folder on your PC.
            The reliable way is to open <code>http://127.0.0.1:8000/setup</code> on this computer and take the backup there.
            You can still prepare a zip of this site and download it.
        </div>
        <form method="POST" action="{{ route('setup.backup') }}" id="projectBackupDownloadForm">
            @csrf
            <input type="hidden" name="prepare_download" value="1">
            <button type="submit" class="btn btn-outline-primary" id="projectBackupDownloadSubmit">Prepare download</button>
            <span class="small text-muted ms-2">This can take a few minutes. Keep the tab open.</span>
        </form>
    @else
        @if(empty($backupHostedPullAvailable))
            <div class="alert alert-warning py-2 small">
                Hosted copies can be pulled only when Hostinger SSH is configured on this computer.
                This running project can still be saved to the folder below.
            </div>
        @endif

        <form method="POST" action="{{ route('setup.backup') }}" id="projectBackupForm">
            @csrf
            <div class="row g-3">
                <div class="col-md-8">
                    <label class="form-label" for="backup_source">Project *</label>
                    <select id="backup_source" name="source" class="form-select" required>
                        @foreach(($backupSources ?? []) as $source)
                            <option value="{{ $source['key'] }}" @selected(old('source', 'local') === $source['key'])>
                                {{ $source['label'] }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-8">
                    <label class="form-label" for="destination_folder">Local folder *</label>
                    <input type="text" class="form-control" id="destination_folder" name="destination_folder" value="{{ $backupDestination ?? 'D:\\Backups' }}" required>
                    <div class="form-text">A new dated folder is created inside this path. Example: <code>D:\Backups</code></div>
                </div>
                <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" value="1" id="confirm_backup" name="confirm_backup" required>
                        <label class="form-check-label" for="confirm_backup">
                            I understand this copies files, images, the database, and <code>.env</code> into the local folder, and does not change the running project.
                        </label>
                    </div>
                </div>
                <div class="col-12 d-flex gap-2 align-items-center flex-wrap">
                    <button type="submit" class="btn btn-outline-primary" id="projectBackupSubmit">Take Backup</button>
                    <span class="small text-muted" id="projectBackupHint">Usually 1–3 minutes. A hosted project can take longer.</span>
                </div>
                <div class="col-12 d-none" id="projectBackupProgress">
                    <div class="alert alert-warning mb-0 py-2 small">
                        Taking backup… keep this tab open. Do not refresh. You will see the folder path when it finishes.
                    </div>
                </div>
            </div>
        </form>
    @endif
</div>

<script>
(function () {
    const form = document.getElementById('projectBackupForm');
    const btn = document.getElementById('projectBackupSubmit');
    const hint = document.getElementById('projectBackupHint');
    const progress = document.getElementById('projectBackupProgress');

    form?.addEventListener('submit', function () {
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Backing up… please wait';
        }
        if (hint) hint.textContent = 'Working… this can take a few minutes.';
        progress?.classList.remove('d-none');
    });

    window.addEventListener('pageshow', function () {
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Take Backup';
        }
        progress?.classList.add('d-none');
        if (hint) hint.textContent = 'Usually 1–3 minutes. A hosted project can take longer.';
    });
})();
</script>

<div class="row g-3">
    @foreach($modules as $module)
        <div class="col-6 col-md-4 col-lg-3">
            <a class="text-decoration-none" href="{{ route($module['route']) }}">
                <div class="metric-card h-100">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi {{ $module['icon'] }}" style="color:#ea580c;font-size:1.25rem;"></i>
                        <span class="fw-semibold text-dark">{{ $module['name'] }}</span>
                    </div>
                </div>
            </a>
        </div>
    @endforeach
</div>
@endsection
