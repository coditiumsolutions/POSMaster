<?php

namespace App\Http\Controllers;

use App\Models\Configuration;
use App\Models\ConfigurationProfile;
use App\Support\ActiveDatabase;
use App\Support\SiteDatabase;
use App\Support\SystemSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ConfigurationsController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            if (!$user || !$user->isAdmin()) {
                abort(403, 'Only administrators can access system configuration.');
            }
            return $next($request);
        });
    }

    public function index()
    {
        // Ensure the page reflects the Active profile (not a stale project_name override).
        ActiveDatabase::clearProfileCache();
        ActiveDatabase::applyFromActiveProfile();

        $profiles = ConfigurationProfile::with('configurations')
            ->orderByDesc('is_active')
            ->orderBy('profile_name')
            ->get();

        $runtimeDb = ActiveDatabase::runtimeSummary();
        $activeProfile = $profiles->firstWhere('is_active', true);
        $userProject = auth()->user()->project_name ?? null;

        $siteBinding = SiteDatabase::bindingSummary($activeProfile->db_database ?? null);

        return view('configurations.index', compact('profiles', 'runtimeDb', 'activeProfile', 'userProject', 'siteBinding'));
    }

    public function create()
    {
        return view('configurations.create', [
            'profile' => new ConfigurationProfile(['is_active' => false]),
            'values' => SystemSettings::defaults(),
            'activeProfileExists' => ConfigurationProfile::where('is_active', true)->exists(),
            'siteBinding' => SiteDatabase::bindingSummary(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->bindProfileDatabase($this->validateProfile($request));
        $now = now();

        DB::connection(ActiveDatabase::SYSTEM_CONNECTION)->transaction(function () use ($validated, $now) {
            if (!empty($validated['is_active'])) {
                ConfigurationProfile::query()->update(['is_active' => false, 'updated_date' => $now]);
            }

            $profile = ConfigurationProfile::create([
                'profile_name' => $validated['profile_name'],
                'description' => $validated['description'] ?? null,
                'db_host' => $validated['db_host'] ?? null,
                'db_port' => $validated['db_port'] ?? null,
                'db_database' => $validated['db_database'] ?? null,
                'db_username' => $validated['db_username'] ?? null,
                'db_password' => $validated['db_password'] ?? null,
                'is_active' => !empty($validated['is_active']),
                'created_date' => $now,
                'updated_date' => $now,
            ]);

            $this->syncProfileValues($profile, $validated, $now);
        });

        SystemSettings::clearCache();
        ActiveDatabase::clearProfileCache();
        if (!empty($validated['is_active'])) {
            $this->alignCurrentUserToProfileName($validated['profile_name']);
            ActiveDatabase::applyFromActiveProfile();
        }

        return redirect()->route('configurations.index')->with('success', 'Configuration profile created successfully.');
    }

    public function edit($uid)
    {
        $profile = ConfigurationProfile::with('configurations')->findOrFail($uid);

        return view('configurations.edit', [
            'profile' => $profile,
            'values' => $this->profileValues($profile),
            'activeProfileExists' => ConfigurationProfile::where('is_active', true)->where('uid', '<>', $profile->uid)->exists(),
            'siteBinding' => SiteDatabase::bindingSummary($profile->db_database),
        ]);
    }

    public function update(Request $request, $uid)
    {
        $profile = ConfigurationProfile::with('configurations')->findOrFail($uid);
        $validated = $this->bindProfileDatabase($this->validateProfile($request, $profile->uid), $profile);
        $now = now();

        $becameActive = false;

        DB::connection(ActiveDatabase::SYSTEM_CONNECTION)->transaction(function () use ($profile, $validated, $now, &$becameActive) {
            $isActive = !empty($validated['is_active']);
            if ($isActive) {
                ConfigurationProfile::where('uid', '<>', $profile->uid)->update(['is_active' => false, 'updated_date' => $now]);
            } elseif ($profile->is_active && !ConfigurationProfile::where('uid', '<>', $profile->uid)->where('is_active', true)->exists()) {
                $isActive = true;
            }

            $becameActive = $isActive;

            $profile->update([
                'profile_name' => $validated['profile_name'],
                'description' => $validated['description'] ?? null,
                'db_host' => $validated['db_host'] ?? null,
                'db_port' => $validated['db_port'] ?? null,
                'db_database' => $validated['db_database'] ?? null,
                'db_username' => $validated['db_username'] ?? null,
                'db_password' => $validated['db_password'] ?? null,
                'is_active' => $isActive,
                'updated_date' => $now,
            ]);

            $this->syncProfileValues($profile, $validated, $now);
        });

        SystemSettings::clearCache();
        ActiveDatabase::clearProfileCache();
        if ($becameActive) {
            $this->alignCurrentUserToProfileName($validated['profile_name']);
            ActiveDatabase::applyFromActiveProfile();
        }

        return redirect()->route('configurations.index')->with('success', 'Configuration profile updated successfully.');
    }

    public function destroy($uid)
    {
        $profile = ConfigurationProfile::with('configurations')->findOrFail($uid);

        if ($profile->is_active) {
            return back()->with('error', 'Set another configuration profile active before deleting this one.');
        }

        DB::connection(ActiveDatabase::SYSTEM_CONNECTION)->transaction(function () use ($profile) {
            $profile->configurations()->delete();
            $profile->delete();
        });

        SystemSettings::clearCache();

        return redirect()->route('configurations.index')->with('success', 'Configuration profile deleted successfully.');
    }

    public function activate($uid)
    {
        $profile = ConfigurationProfile::findOrFail($uid);
        $now = now();

        DB::connection(ActiveDatabase::SYSTEM_CONNECTION)->transaction(function () use ($profile, $now) {
            ConfigurationProfile::query()->update(['is_active' => false, 'updated_date' => $now]);
            $profile->update(['is_active' => true, 'updated_date' => $now]);
        });

        // Keep the signed-in Software/admin account on the activated profile.
        // Otherwise user.project_name (e.g. LipSip) keeps overriding is_active.
        $this->alignCurrentUserToProfileName((string) $profile->profile_name);

        SystemSettings::clearCache();
        ActiveDatabase::clearProfileCache();
        $applied = ActiveDatabase::applyFromActiveProfile();
        $runtime = ActiveDatabase::runtimeSummary();

        $msg = 'Configuration profile "' . $profile->profile_name . '" activated.';
        if (!$applied || ($runtime['database'] ?? '') !== (string) $profile->db_database) {
            $msg .= ' Warning: could not switch runtime DB to '
                . ($profile->db_database ?: '(empty)')
                . ' — check host/credentials. Currently using '
                . ($runtime['database'] ?: 'default')
                . '.';
        } else {
            $msg .= ' Runtime DB is now ' . $runtime['database'] . '.';
        }

        return redirect()->route('configurations.index')->with('success', $msg);
    }

    public function deactivate($uid)
    {
        $profile = ConfigurationProfile::findOrFail($uid);

        if (!$profile->is_active) {
            return redirect()->route('configurations.index')->with('success', 'Configuration profile is already inactive.');
        }

        $otherActiveExists = ConfigurationProfile::where('uid', '<>', $profile->uid)->where('is_active', true)->exists();
        if (!$otherActiveExists) {
            return back()->with('error', 'At least one configuration profile must stay active.');
        }

        $profile->update(['is_active' => false, 'updated_date' => now()]);
        SystemSettings::clearCache();
        ActiveDatabase::applyFromActiveProfile();

        return redirect()->route('configurations.index')->with('success', 'Configuration profile deactivated successfully.');
    }

    public function testConnection(Request $request)
    {
        $validated = $request->validate([
            'db_host' => 'required|string|max:150',
            'db_port' => 'nullable|string|max:10',
            'db_database' => 'required|string|max:150',
            'db_username' => 'required|string|max:150',
            'db_password' => 'nullable|string|max:255',
        ]);

        $host = trim($validated['db_host']);
        $port = trim((string) ($validated['db_port'] ?? '3306')) ?: '3306';
        $database = trim($validated['db_database']);
        $username = trim($validated['db_username']);
        $password = (string) ($validated['db_password'] ?? '');

        try {
            $pdo = new \PDO(
                "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
                $username,
                $password,
                [
                    \PDO::ATTR_TIMEOUT => 8,
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                ]
            );

            $serverVersion = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
            $dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();

            return response()->json([
                'ok' => true,
                'message' => "Connection OK. Connected to \"{$dbName}\" (MySQL {$serverVersion}).",
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'Connection failed: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Fill DB name/user from the profile/site key and keep an active profile
     * on the database that matches this subdomain.
     *
     * @param  array<string,mixed>  $validated
     * @return array<string,mixed>
     */
    private function bindProfileDatabase(array $validated, ?ConfigurationProfile $existing = null): array
    {
        $profileKey = SiteDatabase::slug((string) ($validated['profile_name'] ?? ''));
        $siteKey = SiteDatabase::currentSiteKey();
        $database = trim((string) ($validated['db_database'] ?? ''));

        if ($database === '') {
            $fillKey = $profileKey !== '' && $profileKey !== 'default' ? $profileKey : (string) $siteKey;
            $expected = SiteDatabase::expectedDatabase($fillKey);
            if ($expected) {
                $validated['db_database'] = $expected;
                $database = $expected;
            }
        }

        if (trim((string) ($validated['db_username'] ?? '')) === '' && $database !== '') {
            $validated['db_username'] = $database;
        }

        $willBeActive = !empty($validated['is_active']) || ($existing && $existing->is_active);

        if ($profileKey !== '' && $profileKey !== 'default' && $database !== ''
            && !SiteDatabase::databaseMatchesSite($database, $profileKey)
        ) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'db_database' => 'Profile "' . ($validated['profile_name'] ?? '') . '" must use database '
                    . SiteDatabase::expectedDatabase($profileKey) . '.',
            ]);
        }

        if ($willBeActive && $siteKey && $database !== '' && !SiteDatabase::databaseMatchesSite($database, $siteKey)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'db_database' => 'Active profile must use the database that matches this site ('
                    . $siteKey . ' → ' . SiteDatabase::expectedDatabase($siteKey) . ').',
            ]);
        }

        return $validated;
    }

    private function validateProfile(Request $request, ?int $profileUid = null): array
    {
        return $request->validate([
            'profile_name' => 'required|string|max:150|unique:system.configuration_profiles,profile_name,' . ($profileUid ?? 'NULL') . ',uid',
            'description' => 'nullable|string|max:500',
            'top_navbar_title' => 'required|string|max:100',
            'print_slip_heading' => 'required|string|max:150',
            'print_slip_phone' => 'nullable|string|max:50',
            'print_slip_image' => 'nullable|string|max:500',
            'db_host' => 'nullable|string|max:150',
            'db_port' => 'nullable|string|max:10',
            'db_database' => 'nullable|string|max:150',
            'db_username' => 'nullable|string|max:150',
            'db_password' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
        ]);
    }

    private function syncProfileValues(ConfigurationProfile $profile, array $validated, $now): void
    {
        $map = [
            SystemSettings::TOP_NAVBAR_TITLE => $validated['top_navbar_title'],
            SystemSettings::PRINT_SLIP_HEADING => $validated['print_slip_heading'],
            SystemSettings::PRINT_SLIP_PHONE => $validated['print_slip_phone'] ?? '',
            SystemSettings::PRINT_SLIP_IMAGE => $validated['print_slip_image'] ?? '',
        ];

        foreach ($map as $key => $value) {
            Configuration::updateOrCreate(
                ['profile_uid' => $profile->uid, 'config_key' => $key],
                [
                    'config_value' => $value,
                    'description' => $this->descriptions()[$key] ?? null,
                    'created_date' => $now,
                    'updated_date' => $now,
                ]
            );
        }
    }

    private function profileValues(ConfigurationProfile $profile): array
    {
        $defaults = SystemSettings::defaults();
        $values = $defaults;

        foreach ($profile->configurations as $config) {
            $values[$config->config_key] = (string) ($config->config_value ?? '');
        }

        return $values;
    }

    private function descriptions(): array
    {
        return [
            SystemSettings::TOP_NAVBAR_TITLE => 'Top Bar Title',
            SystemSettings::PRINT_SLIP_HEADING => 'Print Slip',
            SystemSettings::PRINT_SLIP_PHONE => 'Print Slip Phone No',
            SystemSettings::PRINT_SLIP_IMAGE => 'Print Slip Image',
        ];
    }

    private function alignCurrentUserToProfileName(string $profileName): void
    {
        $user = auth()->user();
        if (!$user) {
            return;
        }

        try {
            if (!\Illuminate\Support\Facades\Schema::connection(ActiveDatabase::SYSTEM_CONNECTION)->hasColumn('users', 'project_name')) {
                return;
            }
        } catch (\Throwable $e) {
            return;
        }

        $user->forceFill(['project_name' => $profileName])->save();
    }
}
