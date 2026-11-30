<?php

namespace App\Support;

use App\Models\Configuration;
use App\Models\ConfigurationProfile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SystemSettings
{
    public const TOP_NAVBAR_TITLE = 'system.top_navbar_title';
    public const PRINT_SLIP_HEADING = 'system.print_slip_heading';
    public const PRINT_SLIP_PHONE = 'system.print_slip_phone';
    public const PRINT_SLIP_IMAGE = 'system.print_slip_image';

    public static function defaults(): array
    {
        return [
            self::TOP_NAVBAR_TITLE => 'LipSip POS',
            self::PRINT_SLIP_HEADING => 'LipSip Mart',
            self::PRINT_SLIP_PHONE => '0339-5470747',
            self::PRINT_SLIP_IMAGE => '',
        ];
    }

    public static function get(string $key, ?string $default = null): string
    {
        $defaults = self::defaults();
        $fallback = $default ?? ($defaults[$key] ?? '');

        try {
            if (!Schema::connection(ActiveDatabase::SYSTEM_CONNECTION)->hasTable('configurations')) {
                return $fallback;
            }
        } catch (\Throwable $e) {
            return $fallback;
        }

        $profileId = ActiveDatabase::currentProfileUid();
        if ($profileId === null) {
            try {
                $profileId = ConfigurationProfile::query()->where('is_active', true)->value('uid');
                $profileId = $profileId ? (int) $profileId : null;
            } catch (\Throwable $e) {
                $profileId = null;
            }
        }

        $cacheKey = 'syscfg.' . ($profileId ?? 'default') . '.' . $key;

        return Cache::remember($cacheKey, 60, function () use ($key, $fallback, $profileId) {
            $query = Configuration::query()->where('config_key', $key);

            try {
                $systemSchema = Schema::connection(ActiveDatabase::SYSTEM_CONNECTION);
                if ($systemSchema->hasColumn('configurations', 'profile_uid') && $systemSchema->hasTable('configuration_profiles')) {
                    if ($profileId) {
                        $query->where('profile_uid', $profileId);
                    }
                }
            } catch (\Throwable $e) {
            }

            $value = $query->value('config_value');

            if ($value === null || trim((string) $value) === '') {
                return $fallback;
            }

            return (string) $value;
        });
    }

    public static function set(string $key, ?string $value): void
    {
        $profileId = self::ensureActiveProfileId();

        $attributes = ['config_key' => $key];
        if ($profileId !== null && self::supportsProfiles()) {
            $attributes['profile_uid'] = $profileId;
        }

        Configuration::updateOrCreate(
            $attributes,
            [
                'config_value' => $value ?? '',
                'updated_date' => now(),
                'created_date' => now(),
            ]
        );

        Cache::forget('syscfg.' . $key);
        Cache::forget('syscfg.default.' . $key);
        if ($profileId !== null) {
            Cache::forget('syscfg.' . $profileId . '.' . $key);
        }
    }

    public static function clearCache(): void
    {
        $profileIds = ['default'];
        try {
            $profileIds = array_merge(
                $profileIds,
                ConfigurationProfile::query()->pluck('uid')->map(fn ($id) => (string) $id)->all()
            );
        } catch (\Throwable $e) {
        }

        foreach (array_keys(self::defaults()) as $key) {
            Cache::forget('syscfg.' . $key);
            foreach ($profileIds as $profileId) {
                Cache::forget('syscfg.' . $profileId . '.' . $key);
            }
        }

        ActiveDatabase::clearProfileCache();
    }

    public static function topNavbarTitle(): string
    {
        return self::get(self::TOP_NAVBAR_TITLE);
    }

    public static function printSlipHeading(): string
    {
        return self::get(self::PRINT_SLIP_HEADING);
    }

    public static function printSlipPhone(): string
    {
        return self::get(self::PRINT_SLIP_PHONE);
    }

    public static function printSlipImage(): string
    {
        return self::get(self::PRINT_SLIP_IMAGE, '');
    }

    public static function printSlipImageUrl(): ?string
    {
        $path = self::printSlipImage();
        if ($path === '') {
            return null;
        }

        return asset($path);
    }

    private static function ensureActiveProfileId(): ?int
    {
        if (!self::supportsProfiles()) {
            return null;
        }

        $profileId = ConfigurationProfile::query()->where('is_active', true)->value('uid');
        if ($profileId) {
            return (int) $profileId;
        }

        $profileId = ConfigurationProfile::query()->insertGetId([
            'profile_name' => 'Default Configuration',
            'description' => 'Auto-created default configuration profile.',
            'is_active' => 1,
            'created_date' => now(),
            'updated_date' => now(),
        ]);

        return (int) $profileId;
    }

    private static function supportsProfiles(): bool
    {
        try {
            $systemSchema = Schema::connection(ActiveDatabase::SYSTEM_CONNECTION);

            return $systemSchema->hasTable('configuration_profiles')
                && $systemSchema->hasColumn('configurations', 'profile_uid');
        } catch (\Throwable $e) {
            return false;
        }
    }
}
