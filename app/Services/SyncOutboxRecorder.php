<?php

namespace App\Services;

use App\Models\SyncOutbox;
use App\Support\ConnectionMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class SyncOutboxRecorder
{
    private static bool $recording = true;

    /** @var array<int, class-string<Model>> */
    private static array $registered = [];

    /**
     * @param  array<int, class-string<Model>>  $modelClasses
     */
    public static function register(array $modelClasses): void
    {
        foreach ($modelClasses as $class) {
            if (in_array($class, self::$registered, true)) {
                continue;
            }
            if (!class_exists($class) || !is_subclass_of($class, Model::class)) {
                continue;
            }

            $class::created(function (Model $model) {
                self::record($model, 'insert');
            });
            $class::updated(function (Model $model) {
                self::record($model, 'update');
            });
            $class::deleted(function (Model $model) {
                self::record($model, 'delete');
            });

            self::$registered[] = $class;
        }
    }

    public static function withoutRecording(callable $callback): mixed
    {
        $previous = self::$recording;
        self::$recording = false;
        try {
            return $callback();
        } finally {
            self::$recording = $previous;
        }
    }

    public static function record(Model $model, string $operation): void
    {
        if (!self::$recording || !ConnectionMode::isOffline()) {
            return;
        }

        $table = $model->getTable();
        if (in_array($table, ['sync_outboxes', 'offline_sync_tables'], true)) {
            return;
        }

        $pk = $model->getKeyName();
        $uid = (int) $model->getAttribute($pk);
        if ($uid <= 0 && $operation !== 'delete') {
            return;
        }

        try {
            $payload = null;
            if ($operation !== 'delete') {
                $payload = json_encode($model->getAttributes(), JSON_UNESCAPED_UNICODE);
            }

            SyncOutbox::query()->create([
                'table_name' => $table,
                'record_uid' => $uid > 0 ? $uid : 0,
                'operation' => $operation,
                'payload' => $payload,
                'status' => SyncOutbox::STATUS_PENDING,
                'attempt_count' => 0,
                'created_date' => now(),
                'processed_date' => null,
            ]);
        } catch (\Throwable $e) {
            Log::warning('SyncOutboxRecorder failed: ' . $e->getMessage(), [
                'table' => $table,
                'operation' => $operation,
            ]);
        }
    }
}
