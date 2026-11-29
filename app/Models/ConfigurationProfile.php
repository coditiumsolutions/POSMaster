<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ConfigurationProfile extends Model
{
    use HasFactory;

    /**
     * Profiles live on the immutable system/.env connection so tenant switching
     * cannot hide or orphan the configuration catalog.
     */
    protected $connection = 'system';

    protected $table = 'configuration_profiles';
    protected $primaryKey = 'uid';
    public $timestamps = false;

    protected $fillable = [
        'profile_name',
        'description',
        'db_host',
        'db_port',
        'db_database',
        'db_username',
        'db_password',
        'is_active',
        'created_date',
        'updated_date',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'created_date' => 'datetime',
        'updated_date' => 'datetime',
    ];

    public function configurations()
    {
        return $this->hasMany(Configuration::class, 'profile_uid', 'uid');
    }
}
