<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('configuration_profiles')) {
            Schema::create('configuration_profiles', function (Blueprint $table) {
                $table->increments('uid');
                $table->string('profile_name', 150)->unique();
                $table->string('description', 500)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamp('created_date')->useCurrent();
                $table->timestamp('updated_date')->nullable();
            });
        }

        Schema::table('configurations', function (Blueprint $table) {
            if (!Schema::hasColumn('configurations', 'profile_uid')) {
                $table->unsignedInteger('profile_uid')->nullable()->after('uid');
            }
            if (!Schema::hasColumn('configurations', 'description')) {
                $table->string('description', 500)->nullable()->after('config_value');
            }
            if (!Schema::hasColumn('configurations', 'created_date')) {
                $table->timestamp('created_date')->useCurrent()->after('description');
            }
            if (!Schema::hasColumn('configurations', 'updated_date')) {
                $table->timestamp('updated_date')->nullable()->after('created_date');
            }
        });

        $now = now();

        $profileId = DB::table('configuration_profiles')
            ->where('profile_name', 'Default Configuration')
            ->value('uid');

        if (!$profileId) {
            $profileId = DB::table('configuration_profiles')->insertGetId([
                'profile_name' => 'Default Configuration',
                'description' => 'Migrated from the original flat configuration rows.',
                'is_active' => 1,
                'created_date' => $now,
                'updated_date' => $now,
            ]);
        }

        DB::table('configuration_profiles')
            ->where('uid', '<>', $profileId)
            ->update(['is_active' => 0, 'updated_date' => $now]);

        DB::table('configurations')
            ->whereNull('profile_uid')
            ->update([
                'profile_uid' => $profileId,
                'created_date' => $now,
                'updated_date' => DB::raw('COALESCE(updated_date, created_date)'),
            ]);

        try {
            DB::statement('ALTER TABLE configurations DROP INDEX configurations_config_key_unique');
        } catch (\Throwable $e) {
        }

        try {
            DB::statement('ALTER TABLE configurations ADD UNIQUE KEY configurations_profile_uid_config_key_unique (profile_uid, config_key)');
        } catch (\Throwable $e) {
        }
    }

    public function down(): void
    {
        try {
            DB::statement('ALTER TABLE configurations DROP INDEX configurations_profile_uid_config_key_unique');
        } catch (\Throwable $e) {
        }

        try {
            DB::statement('ALTER TABLE configurations ADD UNIQUE KEY configurations_config_key_unique (config_key)');
        } catch (\Throwable $e) {
        }

        Schema::table('configurations', function (Blueprint $table) {
            foreach (['profile_uid', 'description', 'created_date', 'updated_date'] as $column) {
                if (Schema::hasColumn('configurations', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::dropIfExists('configuration_profiles');
    }
};
