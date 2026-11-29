<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Configuration extends Model
{
    use HasFactory;

    /**
     * Setting rows are stored with configuration profiles on the system connection.
     */
    protected $connection = 'system';

    protected $table = 'configurations';
    protected $primaryKey = 'uid';
    public $timestamps = false;

    protected $fillable = [
        'profile_uid',
        'config_key',
        'config_value',
        'description',
        'created_date',
        'updated_date',
    ];

    protected $casts = [
        'created_date' => 'datetime',
        'updated_date' => 'datetime',
    ];

    public function profile()
    {
        return $this->belongsTo(ConfigurationProfile::class, 'profile_uid', 'uid');
    }
}
