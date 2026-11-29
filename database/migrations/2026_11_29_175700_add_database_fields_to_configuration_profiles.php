<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configuration_profiles', function (Blueprint $table) {
            if (!Schema::hasColumn('configuration_profiles', 'db_host')) {
                $table->string('db_host', 150)->nullable()->after('description');
            }
            if (!Schema::hasColumn('configuration_profiles', 'db_port')) {
                $table->string('db_port', 10)->nullable()->after('db_host');
            }
            if (!Schema::hasColumn('configuration_profiles', 'db_database')) {
                $table->string('db_database', 150)->nullable()->after('db_port');
            }
            if (!Schema::hasColumn('configuration_profiles', 'db_username')) {
                $table->string('db_username', 150)->nullable()->after('db_database');
            }
            if (!Schema::hasColumn('configuration_profiles', 'db_password')) {
                $table->string('db_password', 255)->nullable()->after('db_username');
            }
        });
    }

    public function down(): void
    {
        Schema::table('configuration_profiles', function (Blueprint $table) {
            foreach (['db_password', 'db_username', 'db_database', 'db_port', 'db_host'] as $column) {
                if (Schema::hasColumn('configuration_profiles', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};