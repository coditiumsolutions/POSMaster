<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OfflineSyncTable extends Model
{
    protected $table = 'offline_sync_tables';
    protected $primaryKey = 'uid';
    public $timestamps = false;

    protected $fillable = [
        'table_name',
        'pull_from_online',
        'push_to_online',
        'is_active',
        'sync_mode',
    ];

    protected $casts = [
        'pull_from_online' => 'boolean',
        'push_to_online' => 'boolean',
        'is_active' => 'boolean',
    ];
}
