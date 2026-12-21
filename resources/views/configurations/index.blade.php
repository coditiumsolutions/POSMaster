@extends('layouts.app')

@section('title', 'Configuration Profiles')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h3 page-heading mb-1">Configuration Profiles</h1>
            <p class="text-muted mb-0">Create multiple system configuration records and keep one active at a time.</p>
            <div class="small mt-2 p-2 rounded border bg-light">
                <div>
                    Active profile:
                    <strong class="text-success">{{ $activeProfile->profile_name ?? '—' }}</strong>
                    @if(!empty($activeProfile?->db_database))
                        · {{ $activeProfile->db_database }}
                    @endif
                </div>
                <div>
                    Runtime (this session):
                    <strong>{{ $runtimeDb['profile_name'] ?? '—' }}</strong>
                    · DB:
                    <strong>{{ $runtimeDb['database'] ?? '—' }}</strong>
                    @ {{ $runtimeDb['host'] ?? '—' }}{{ !empty($runtimeDb['port']) ? ':' . $runtimeDb['port'] : '' }}
                </div>
                @if(!empty($userProject))
                    <div class="text-muted">Your user project_name: <strong>{{ $userProject }}</strong></div>
                @endif
                @if(!empty($siteBinding))
                    <div class="mt-1">
                        Site match:
                        <strong>{{ $siteBinding['site_key'] ?? '—' }}</strong>
                        →
                        <strong>{{ $siteBinding['expected_database'] ?? '—' }}</strong>
                        @if(!empty($siteBinding['matched']))
                            <span class="badge text-bg-success">Matched</span>
                        @else
                            <span class="badge text-bg-danger">Not matched</span>
                        @endif
                    </div>
                @endif
            </div>
        </div>
        <a href="{{ route('configurations.create') }}" class="btn btn-primary">Add Configuration Profile</a>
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

    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Profile</th>
                            <th>Top Bar Title</th>
                            <th>Print Slip</th>
                            <th>Print Slip Phone No</th>
                            <th>Database</th>
                            <th>Status</th>
                            <th class="text-nowrap">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse($profiles as $profile)
                        @php
                            $values = $profile->configurations->pluck('config_value', 'config_key');
                            $dbHostPort = $profile->db_host ?: '—';
                            if (!empty($profile->db_port)) {
                                $dbHostPort .= ':' . $profile->db_port;
                            }
                        @endphp
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $profile->profile_name }}</div>
                                <div class="small text-muted">{{ $profile->description ?: 'No description' }}</div>
                            </td>
                            <td>{{ $values[\App\Support\SystemSettings::TOP_NAVBAR_TITLE] ?? '—' }}</td>
                            <td>{{ $values[\App\Support\SystemSettings::PRINT_SLIP_HEADING] ?? '—' }}</td>
                            <td>{{ $values[\App\Support\SystemSettings::PRINT_SLIP_PHONE] ?? '—' }}</td>
                            <td>
                                <div>{{ $profile->db_database ?: '—' }}</div>
                                <div class="small text-muted">{{ $profile->db_username ?: '—' }} @ {{ $dbHostPort }}</div>
                            </td>
                            <td>
                                @if($profile->is_active)
                                    <span class="badge bg-success">Active</span>
                                @else
                                    <span class="badge bg-secondary">Inactive</span>
                                @endif
                            </td>
                            <td class="text-nowrap">
                                <a href="{{ route('configurations.edit', $profile->uid) }}" class="btn btn-sm btn-outline-primary">Edit</a>
                                @if(!$profile->is_active)
                                    <form method="POST" action="{{ route('configurations.activate', $profile->uid) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-success">Active</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('configurations.deactivate', $profile->uid) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-secondary">Inactive</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('configurations.destroy', $profile->uid) }}" class="d-inline"
                                      onsubmit="return confirm('Delete this configuration profile?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">No configuration profiles found</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection