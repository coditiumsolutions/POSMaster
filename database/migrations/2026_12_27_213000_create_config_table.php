<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = collect(DB::select('SHOW TABLES'))
            ->map(fn ($row) => array_values((array) $row)[0] ?? '')
            ->all();

        if (!in_array('Config', $tables, true)) {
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

        $defaults = [
            'city' => 'Rawalpindi, Lahore, Karachi',
            'paymentmethod' => 'Cash, EasyPaisa, JazzCash, UPaisa, Bank',
        ];

        foreach ($defaults as $key => $value) {
            $exists = DB::table('Config')->where('configkey', $key)->exists();
            if (!$exists) {
                DB::table('Config')->insert([
                    'configkey' => $key,
                    'configvalue' => $value,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('Config');
    }
};
