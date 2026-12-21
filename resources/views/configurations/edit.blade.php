@extends('layouts.app')

@section('title', isset($profile->uid) ? 'Edit Configuration Profile' : 'Add Configuration Profile')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h3 page-heading mb-1">{{ isset($profile->uid) ? 'Edit' : 'Add' }} Configuration Profile</h1>
            <p class="text-muted mb-0">
                Database must match the shop name:
                <strong>{{ $siteBinding['site_key'] ?? 'site' }}</strong>
                →
                <strong>{{ $siteBinding['expected_database'] ?? 'matching database' }}</strong>.
                Example: profile <code>chicken</code> uses <code>u627902364_chicken</code>.
            </p>
        </div>
        <a href="{{ route('configurations.index') }}" class="btn btn-outline-secondary btn-sm">Back to Configurations</a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="bg-white border rounded p-3">
        <form method="POST" action="{{ isset($profile->uid) ? route('configurations.update', $profile->uid) : route('configurations.store') }}">
            @csrf
            @if(isset($profile->uid))
                @method('PUT')
            @endif

            <div class="invoice-meta-grid invoice-meta-form">
                <div class="invoice-meta-row">
                    <label class="invoice-meta-title" for="profile_name">Profile Name *</label>
                    <div class="invoice-meta-field">
                        <input id="profile_name" type="text" name="profile_name"
                               class="form-control form-control-sm invoice-meta-input"
                               value="{{ old('profile_name', $profile->profile_name) }}" required maxlength="150">
                    </div>
                    <label class="invoice-meta-title" for="is_active">Status</label>
                    <div class="invoice-meta-field">
                        <input type="hidden" name="is_active" value="0">
                        <input id="is_active" type="checkbox" name="is_active" value="1" class="form-check-input"
                               @checked(old('is_active', $profile->is_active ? '1' : '0') == '1')>
                        <div class="invoice-meta-sub text-muted">Checked means this profile becomes the active system configuration.</div>
                    </div>
                </div>

                <div class="invoice-meta-row">
                    <label class="invoice-meta-title" for="description">Description</label>
                    <div class="invoice-meta-field" style="grid-column: 2 / -1;">
                        <input id="description" type="text" name="description"
                               class="form-control form-control-sm invoice-meta-input"
                               value="{{ old('description', $profile->description) }}" maxlength="500">
                    </div>
                </div>

                <div class="invoice-meta-row">
                    <label class="invoice-meta-title" for="top_navbar_title">Top Bar Title *</label>
                    <div class="invoice-meta-field">
                        <input id="top_navbar_title" type="text" name="top_navbar_title"
                               class="form-control form-control-sm invoice-meta-input"
                               value="{{ old('top_navbar_title', $values[\App\Support\SystemSettings::TOP_NAVBAR_TITLE] ?? '') }}" required maxlength="100">
                    </div>
                    <label class="invoice-meta-title" for="print_slip_heading">Print Slip *</label>
                    <div class="invoice-meta-field">
                        <input id="print_slip_heading" type="text" name="print_slip_heading"
                               class="form-control form-control-sm invoice-meta-input"
                               value="{{ old('print_slip_heading', $values[\App\Support\SystemSettings::PRINT_SLIP_HEADING] ?? '') }}" required maxlength="150">
                    </div>
                </div>

                <div class="invoice-meta-row">
                    <label class="invoice-meta-title" for="print_slip_phone">Print Slip Phone No</label>
                    <div class="invoice-meta-field">
                        <input id="print_slip_phone" type="text" name="print_slip_phone"
                               class="form-control form-control-sm invoice-meta-input"
                               value="{{ old('print_slip_phone', $values[\App\Support\SystemSettings::PRINT_SLIP_PHONE] ?? '') }}" maxlength="50">
                    </div>
                    <label class="invoice-meta-title" for="print_slip_image">Print Slip Image</label>
                    <div class="invoice-meta-field">
                        <input id="print_slip_image" type="text" name="print_slip_image"
                               class="form-control form-control-sm invoice-meta-input"
                               value="{{ old('print_slip_image', $values[\App\Support\SystemSettings::PRINT_SLIP_IMAGE] ?? '') }}" maxlength="500"
                               placeholder="uploads/system/print-slip.png">
                    </div>
                </div>

                <div class="invoice-meta-row">
                    <div class="invoice-meta-field" style="grid-column: 1 / -1;">
                        <div class="small text-muted">
                            When this profile is active, these database settings are used for all POS, inventory, and reporting queries.
                        </div>
                    </div>
                </div>

                <div class="invoice-meta-row">
                    <label class="invoice-meta-title" for="db_host">DB Host</label>
                    <div class="invoice-meta-field">
                        <input id="db_host" type="text" name="db_host"
                               class="form-control form-control-sm invoice-meta-input"
                               value="{{ old('db_host', $profile->db_host) }}" maxlength="150"
                               placeholder="127.0.0.1 or srv547.hstgr.io">
                    </div>
                    <label class="invoice-meta-title" for="db_port">DB Port</label>
                    <div class="invoice-meta-field">
                        <input id="db_port" type="text" name="db_port"
                               class="form-control form-control-sm invoice-meta-input"
                               value="{{ old('db_port', $profile->db_port) }}" maxlength="10"
                               placeholder="3306">
                    </div>
                </div>

                <div class="invoice-meta-row">
                    <label class="invoice-meta-title" for="db_database">DB Name</label>
                    <div class="invoice-meta-field">
                        <input id="db_database" type="text" name="db_database"
                               class="form-control form-control-sm invoice-meta-input"
                               value="{{ old('db_database', $profile->db_database) }}" maxlength="150"
                               placeholder="{{ $siteBinding['expected_database'] ?? 'u627902364_sitename' }}">
                    </div>
                    <label class="invoice-meta-title" for="db_username">DB User</label>
                    <div class="invoice-meta-field">
                        <input id="db_username" type="text" name="db_username"
                               class="form-control form-control-sm invoice-meta-input"
                               value="{{ old('db_username', $profile->db_username) }}" maxlength="150">
                    </div>
                </div>

                <div class="invoice-meta-row">
                    <label class="invoice-meta-title" for="db_password">DB Password</label>
                    <div class="invoice-meta-field" style="grid-column: 2 / -1;">
                        <input id="db_password" type="text" name="db_password"
                               class="form-control form-control-sm invoice-meta-input"
                               value="{{ old('db_password', $profile->db_password) }}" maxlength="255">
                    </div>
                </div>

                <div class="invoice-meta-row">
                    <label class="invoice-meta-title">Database Connection</label>
                    <div class="invoice-meta-field" style="grid-column: 2 / -1;">
                        <button type="button" id="testDbConnectionBtn" class="btn btn-sm btn-outline-primary">
                            Test Connection
                        </button>
                        <div id="testDbConnectionResult" class="small mt-2" role="status" aria-live="polite"></div>
                    </div>
                </div>
            </div>

            <div class="mt-3 d-flex gap-2 flex-wrap">
                <button type="submit" class="btn btn-primary">{{ isset($profile->uid) ? 'Update Profile' : 'Create Profile' }}</button>
                <a href="{{ route('configurations.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var prefix = @json(\App\Support\SiteDatabase::accountPrefix());
    var nameInput = document.getElementById('profile_name');
    var dbInput = document.getElementById('db_database');
    var userInput = document.getElementById('db_username');
    if (!nameInput || !dbInput) return;
    var lastAuto = dbInput.value;
    function slug(v) { return String(v || '').toLowerCase().replace(/[^a-z0-9]+/g, ''); }
    function fill() {
        var key = slug(nameInput.value);
        if (!key || key === 'default') return;
        var expected = prefix + '_' + key;
        if (!dbInput.value || dbInput.value === lastAuto) {
            dbInput.value = expected;
            lastAuto = expected;
        }
        if (userInput && (!userInput.value || userInput.value === lastAuto || userInput.value === expected)) {
            userInput.value = expected;
        }
    }
    nameInput.addEventListener('blur', fill);
    nameInput.addEventListener('change', fill);
})();
</script>
<script>
(function () {
    var btn = document.getElementById('testDbConnectionBtn');
    var result = document.getElementById('testDbConnectionResult');
    if (!btn || !result) return;

    btn.addEventListener('click', function () {
        var payload = {
            db_host: (document.getElementById('db_host') || {}).value || '',
            db_port: (document.getElementById('db_port') || {}).value || '',
            db_database: (document.getElementById('db_database') || {}).value || '',
            db_username: (document.getElementById('db_username') || {}).value || '',
            db_password: (document.getElementById('db_password') || {}).value || ''
        };

        result.className = 'small mt-2 text-muted';
        result.textContent = 'Testing connection…';
        btn.disabled = true;

        fetch(@json(route('configurations.test-connection')), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            },
            body: JSON.stringify(payload)
        })
        .then(async function (response) {
            var data = {};
            try { data = await response.json(); } catch (e) {}
            if (response.ok && data.ok) {
                result.className = 'small mt-2 text-success';
                result.textContent = data.message || 'Connection OK.';
                return;
            }

            var message = data.message;
            if (!message && data.errors) {
                message = Object.values(data.errors).flat().join(' ');
            }
            result.className = 'small mt-2 text-danger';
            result.textContent = message || 'Connection failed.';
        })
        .catch(function () {
            result.className = 'small mt-2 text-danger';
            result.textContent = 'Connection failed: network or server error.';
        })
        .finally(function () {
            btn.disabled = false;
        });
    });
})();
</script>
@endpush
