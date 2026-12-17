<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SyncOutbox extends Model
{
    protected $table = 'sync_outboxes';
    protected $primaryKey = 'uid';
    public $timestamps = false;

    public const STATUS_PENDING = 'Pending';
    public const STATUS_PROCESSED = 'Processed';
    public const STATUS_FAILED = 'Failed';

    protected $fillable = [
        'table_name',
        'record_uid',
        'operation',
        'payload',
        'status',
        'attempt_count',
        'created_date',
        'processed_date',
    ];

    protected $casts = [
        'record_uid' => 'integer',
        'attempt_count' => 'integer',
        'created_date' => 'datetime',
        'processed_date' => 'datetime',
    ];

    public function getPayloadArrayAttribute(): array
    {
        $raw = $this->payload;
        if ($raw === null || $raw === '') {
            return [];
        }

        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? $decoded : [];
    }
}
