<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ConfigEntry extends Model
{
    protected $table = 'Config';
    protected $primaryKey = 'configkey';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;
    protected $guarded = [];

    public const DEFAULTS = [
        'city' => 'Rawalpindi, Lahore, Karachi',
        'paymentmethod' => 'Cash, EasyPaisa, JazzCash, UPaisa, Bank',
    ];

    public static function tableName(): string
    {
        return 'Config';
    }

    public static function tableExists(): bool
    {
        try {
            $tables = collect(DB::select('SHOW TABLES'))
                ->map(fn ($row) => array_values((array) $row)[0] ?? '')
                ->all();

            return in_array('Config', $tables, true);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function getTable()
    {
        return self::tableName();
    }

    public static function ensureReady(): void
    {
        try {
            if (!self::tableExists()) {
                DB::statement(
                    'CREATE TABLE `Config` (
                        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                        `configkey` VARCHAR(100) NOT NULL,
                        `configvalue` TEXT NULL,
                        PRIMARY KEY (`configkey`),
                        UNIQUE KEY `config_id_unique` (`id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                );
            }

            $table = self::tableName();
            foreach (self::DEFAULTS as $key => $value) {
                $exists = DB::table($table)->where('configkey', $key)->exists();
                if (!$exists) {
                    DB::table($table)->insert([
                        'configkey' => $key,
                        'configvalue' => $value,
                    ]);
                }
            }

            self::ensurePaymentMethodIncludesBank();
        } catch (\Throwable $e) {
            Log::warning('Could not ensure Config table: '.$e->getMessage());
        }
    }

    public static function getValue(string $key, ?string $default = null): ?string
    {
        self::ensureReady();

        try {
            $row = DB::table(self::tableName())
                ->whereRaw('LOWER(configkey) = ?', [mb_strtolower($key)])
                ->first();
        } catch (\Throwable $e) {
            return $default;
        }

        if (!$row) {
            return $default;
        }

        $value = trim((string) ($row->configvalue ?? ''));

        return $value !== '' ? $value : $default;
    }

    /**
     * @return list<string>
     */
    public static function listValues(string $key): array
    {
        $raw = (string) (self::getValue($key, '') ?? '');
        if ($raw === '') {
            return [];
        }

        $parts = str_contains($raw, ',')
            ? preg_split('/\s*,\s*/', $raw)
            : preg_split('/\s+/', $raw);

        $values = [];
        foreach ($parts ?: [] as $part) {
            $part = trim((string) $part);
            if ($part === '') {
                continue;
            }
            $values[] = self::prettyLabel($part);
        }

        return array_values(array_unique($values));
    }

    public static function prettyLabel(string $value): string
    {
        $map = [
            'cash' => 'Cash',
            'easypaisa' => 'EasyPaisa',
            'easy paisa' => 'EasyPaisa',
            'jazzcash' => 'JazzCash',
            'jazz cash' => 'JazzCash',
            'upaisa' => 'UPaisa',
            'u paisa' => 'UPaisa',
            'bank' => 'Bank',
            'bank transfer' => 'Bank',
        ];

        $key = mb_strtolower(trim($value));

        return $map[$key] ?? $value;
    }

    private static function ensurePaymentMethodIncludesBank(): void
    {
        $table = self::tableName();
        $row = DB::table($table)->whereRaw('LOWER(configkey) = ?', ['paymentmethod'])->first();
        if (!$row) {
            return;
        }

        $current = self::listValuesFromRaw((string) ($row->configvalue ?? ''));
        $lower = array_map('mb_strtolower', $current);
        if (in_array('bank', $lower, true)) {
            return;
        }

        $current[] = 'Bank';
        DB::table($table)->where('configkey', $row->configkey)->update([
            'configvalue' => implode(', ', $current),
        ]);
    }

    /**
     * @return list<string>
     */
    private static function listValuesFromRaw(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }

        $parts = str_contains($raw, ',')
            ? preg_split('/\s*,\s*/', $raw)
            : preg_split('/\s+/', $raw);

        $values = [];
        foreach ($parts ?: [] as $part) {
            $part = trim((string) $part);
            if ($part !== '') {
                $values[] = self::prettyLabel($part);
            }
        }

        return array_values(array_unique($values));
    }
};
