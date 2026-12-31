<?php

namespace App\Services;

use App\Models\SyncOutbox;
use App\Support\ConnectionMode;
use PDO;
use RuntimeException;
use Throwable;

class DatabaseSyncService
{
    /** @var list<string> */
    public const PUSHABLE_TABLES = [
        'product_categories',
        'expense_categories',
        'product_units',
        'products',
        'customers',
        'vendors',
        'warehouses',
        'inventories',
        'sales_invoices',
        'sales_invoice_details',
        'purchase_invoices',
        'purchase_invoice_details',
        'customer_payments',
        'vendor_payments',
        'expenses',
        'stock_adjustments',
        'stock_adjustment_details',
    ];

    /** Master-data tables scanned for catch-up (avoid huge transactional tables). */
    public const CATCHUP_TABLES = [
        'product_categories',
        'expense_categories',
        'product_units',
        'products',
        'customers',
        'vendors',
        'warehouses',
    ];

    private const BATCH_SIZE = 200;

    /**
     * Clone online (Hostinger) schema + data into local MySQL.
     *
     * @return array{tables:int,rows:int,message:string}
     */
    public function pullFromOnline(): array
    {
        if (ConnectionMode::syncBusy() !== null) {
            throw new RuntimeException('Another sync operation is already running (' . ConnectionMode::syncBusy() . ').');
        }

        ConnectionMode::setSyncBusy('pull');

        try {
            $online = ConnectionMode::onlineCredentials();
            $local = ConnectionMode::localCredentials();

            if ($online['database'] === '' || $online['username'] === '') {
                throw new RuntimeException('Online database credentials are missing in .env (DB_*).');
            }

            if (ConnectionMode::localLooksLikeXamppDefaults()) {
                throw new RuntimeException(
                    'LOCAL_DB_* is still set to XAMPP defaults (root / empty password). '
                    . 'On Hostinger, set LOCAL_DB_DATABASE / LOCAL_DB_USERNAME / LOCAL_DB_PASSWORD '
                    . 'to a real MySQL database on this account, then try Pull again.'
                );
            }

            $this->ensureLocalServerReachable($local);
            $this->ensureLocalDatabaseExists($local);

            $source = $this->pdo($online);
            $target = $this->pdo($local);

            $tables = $this->listBaseTables($source);
            if ($tables === []) {
                throw new RuntimeException('Online database has no tables to pull.');
            }

            $target->exec('SET FOREIGN_KEY_CHECKS=0');
            $target->exec('SET UNIQUE_CHECKS=0');

            $totalRows = 0;
            foreach ($tables as $table) {
                $createSql = $this->showCreateTable($source, $table);
                $safe = $this->quoteIdent($table);
                $target->exec("DROP TABLE IF EXISTS {$safe}");
                $target->exec($createSql);
                $totalRows += $this->copyTableData($source, $target, $table);
            }

            $target->exec('SET UNIQUE_CHECKS=1');
            $target->exec('SET FOREIGN_KEY_CHECKS=1');

            // Seed sync registry + clear outbox on the local copy (fresh mirror).
            $this->seedOfflineSyncRegistry($target);
            $this->clearPendingOutbox($target);

            ConnectionMode::markLocalReady();

            return [
                'tables' => count($tables),
                'rows' => $totalRows,
                'message' => 'Pulled ' . count($tables) . ' tables (' . number_format($totalRows) . ' rows) from online to local.',
            ];
        } finally {
            ConnectionMode::setSyncBusy(null);
        }
    }

    /**
     * Apply pending local outbox rows to the online database.
     *
     * @return array{processed:int,failed:int,message:string}
     */
    public function pushToOnline(): array
    {
        if (ConnectionMode::syncBusy() !== null) {
            throw new RuntimeException('Another sync operation is already running (' . ConnectionMode::syncBusy() . ').');
        }

        if (!ConnectionMode::isLocalReady()) {
            throw new RuntimeException('Local database is not ready. Run Pull from Online first.');
        }

        ConnectionMode::setSyncBusy('push');
        $wasOffline = ConnectionMode::isOffline();

        try {
            $online = ConnectionMode::onlineCredentials();
            $local = ConnectionMode::localCredentials();

            $this->ensureLocalServerReachable($local);

            // Catch offline rows created before a table was in the push registry
            // (e.g. product_categories). Run BEFORE opening the apply connection so
            // Hostinger does not idle-timeout the PDO used for upserts.
            $this->enqueueMissingLocalRows(self::CATCHUP_TABLES);

            // Always read/write outbox on local DB, even if app is currently online.
            if (!$wasOffline) {
                ConnectionMode::applyLocalConnections();
            }

            // Re-open online PDO after catch-up (avoid stale/idle connection).
            $remote = $this->pdo($online);
            $remote->query('SELECT 1')->fetchColumn();

            $pending = SyncOutbox::query()
                ->where(function ($q) {
                    $q->where('status', SyncOutbox::STATUS_PENDING)
                        ->orWhere(function ($q2) {
                            $q2->where('status', SyncOutbox::STATUS_FAILED)
                                ->where('attempt_count', '<', 5);
                        });
                })
                ->orderBy('uid')
                ->limit(2000)
                ->get();

            $processed = 0;
            $failed = 0;
            $errors = [];

            foreach ($pending as $row) {
                try {
                    $this->applyOutboxRow($remote, $row);
                    $row->status = SyncOutbox::STATUS_PROCESSED;
                    $row->processed_date = now();
                    $row->attempt_count = ((int) $row->attempt_count) + 1;
                    $row->save();
                    $processed++;
                } catch (Throwable $e) {
                    $row->status = SyncOutbox::STATUS_FAILED;
                    $row->attempt_count = ((int) $row->attempt_count) + 1;
                    $row->save();
                    $failed++;
                    if (count($errors) < 3) {
                        $errors[] = $row->table_name . '#' . $row->record_uid . ': ' . $e->getMessage();
                    }
                }
            }

            if ($processed > 0) {
                ConnectionMode::markPushed();
            }

            $message = "Pushed {$processed} change(s) to online"
                . ($failed > 0 ? ", {$failed} failed" : '') . '.';
            if ($errors !== []) {
                $message .= ' ' . implode(' | ', $errors);
            }

            return [
                'processed' => $processed,
                'failed' => $failed,
                'message' => $message,
            ];
        } finally {
            if ($wasOffline) {
                ConnectionMode::applyLocalConnections();
            } else {
                ConnectionMode::applyOnlineBaseConnections();
            }
            ConnectionMode::setSyncBusy(null);
        }
    }

    public function pendingOutboxCount(): int
    {
        try {
            if (!ConnectionMode::isLocalReady()) {
                return 0;
            }

            $local = ConnectionMode::localCredentials();
            $pdo = $this->pdo($local);
            $stmt = $pdo->query(
                "SELECT COUNT(*) FROM sync_outboxes WHERE status = " . $pdo->quote(SyncOutbox::STATUS_PENDING)
            );

            return (int) ($stmt ? $stmt->fetchColumn() : 0);
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * Queue local rows that exist offline but were never written to sync_outboxes
     * (e.g. created before a table was added to the push registry).
     *
     * @param  list<string>|null  $tables
     * @return array{queued:int,message:string}
     */
    public function enqueueMissingLocalRows(?array $tables = null): array
    {
        $tables = $tables ?? self::PUSHABLE_TABLES;
        $local = ConnectionMode::localCredentials();
        $online = ConnectionMode::onlineCredentials();
        $localPdo = $this->pdo($local);
        $onlinePdo = $this->pdo($online);

        $queued = 0;
        $insert = $localPdo->prepare(
            'INSERT INTO sync_outboxes (table_name, record_uid, operation, payload, status, attempt_count, created_date)
             VALUES (?, ?, ?, ?, ?, 0, NOW())'
        );

        foreach ($tables as $table) {
            if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                continue;
            }
            $safe = $this->quoteIdent($table);

            $hasLocal = $localPdo->query("SHOW TABLES LIKE " . $localPdo->quote($table))->fetchColumn();
            $hasOnline = $onlinePdo->query("SHOW TABLES LIKE " . $onlinePdo->quote($table))->fetchColumn();
            if ($hasLocal === false || $hasOnline === false) {
                continue;
            }

            $localRows = $localPdo->query("SELECT * FROM {$safe}")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($localRows as $row) {
                $uid = (int) ($row['uid'] ?? 0);
                if ($uid <= 0) {
                    continue;
                }

                $existsOnline = $onlinePdo->prepare("SELECT 1 FROM {$safe} WHERE uid = ? LIMIT 1");
                $existsOnline->execute([$uid]);
                if ($existsOnline->fetchColumn()) {
                    continue;
                }

                // Skip if already pending for this record.
                $pending = $localPdo->prepare(
                    'SELECT 1 FROM sync_outboxes
                     WHERE table_name = ? AND record_uid = ? AND status = ? LIMIT 1'
                );
                $pending->execute([$table, $uid, SyncOutbox::STATUS_PENDING]);
                if ($pending->fetchColumn()) {
                    continue;
                }

                $insert->execute([
                    $table,
                    $uid,
                    'insert',
                    json_encode($row, JSON_UNESCAPED_UNICODE),
                    SyncOutbox::STATUS_PENDING,
                ]);
                $queued++;
            }
        }

        return [
            'queued' => $queued,
            'message' => "Queued {$queued} missing local row(s) for push.",
        ];
    }

    /**
     * Write a full SQL dump of the current shop database.
     * Used by the offline installer so a PC can start without internet.
     *
     * @return array{tables:int,rows:int,path:string}
     */
    public function dumpCurrentDatabaseToFile(string $path): array
    {
        $online = ConnectionMode::onlineCredentials();
        if ($online['database'] === '' || $online['username'] === '') {
            throw new RuntimeException('Database credentials are missing; cannot build offline dump.');
        }

        $source = $this->pdo($online, 20);
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Could not create folder for offline dump.');
        }

        $fh = fopen($path, 'wb');
        if ($fh === false) {
            throw new RuntimeException('Could not write offline dump file.');
        }

        $tableCount = 0;
        $rowCount = 0;

        try {
            fwrite($fh, "-- POSMaster offline dump\n");
            fwrite($fh, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

            $tables = $this->listBaseTables($source);
            foreach ($tables as $table) {
                $safe = $this->quoteIdent($table);
                fwrite($fh, "DROP TABLE IF EXISTS {$safe};\n");
                fwrite($fh, $this->showCreateTable($source, $table) . ";\n\n");
                $rowCount += $this->dumpTableRows($source, $fh, $table);
                $tableCount++;
            }

            foreach ($this->listViews($source) as $view) {
                $safe = $this->quoteIdent($view);
                $create = $this->showCreateView($source, $view);
                if ($create !== '') {
                    fwrite($fh, "DROP VIEW IF EXISTS {$safe};\n");
                    fwrite($fh, $create . ";\n\n");
                }
            }

            fwrite($fh, "SET UNIQUE_CHECKS=1;\nSET FOREIGN_KEY_CHECKS=1;\n");
        } finally {
            fclose($fh);
        }

        return [
            'tables' => $tableCount,
            'rows' => $rowCount,
            'path' => $path,
        ];
    }

    public function localDatabaseReady(): bool
    {
        try {
            $local = ConnectionMode::localCredentials();
            $this->ensureLocalServerReachable($local);
            $pdo = $this->pdo($local);
            $stmt = $pdo->query('SHOW TABLES');
            $tables = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];

            return is_array($tables) && count($tables) > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function onlineReachable(): bool
    {
        try {
            $online = ConnectionMode::onlineCredentials();
            $pdo = $this->pdo($online, 3);
            $pdo->query('SELECT 1')->fetchColumn();

            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function localReachable(): bool
    {
        try {
            $local = ConnectionMode::localCredentials();
            $this->ensureLocalServerReachable($local);

            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * @param  array{host:string,port:string,database:string,username:string,password:string}  $creds
     */
    private function pdo(array $creds, int $timeoutSeconds = 8): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $creds['host'],
            $creds['port'],
            $creds['database']
        );

        return new PDO($dsn, $creds['username'], $creds['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => $timeoutSeconds,
        ]);
    }

    /**
     * @param  array{host:string,port:string,database:string,username:string,password:string}  $local
     */
    private function ensureLocalServerReachable(array $local): void
    {
        $errno = 0;
        $errstr = '';
        $fp = @fsockopen($local['host'], (int) $local['port'], $errno, $errstr, 2.0);
        if (!is_resource($fp)) {
            throw new RuntimeException(
                "Local MySQL is not reachable at {$local['host']}:{$local['port']}. "
                . 'Start XAMPP MySQL (or run scripts/ensure-mysql.ps1) and try again.'
            );
        }
        fclose($fp);
    }

    /**
     * @param  array{host:string,port:string,database:string,username:string,password:string}  $local
     */
    private function ensureLocalDatabaseExists(array $local): void
    {
        // Prefer opening the named DB directly (Hostinger users often cannot CREATE DATABASE).
        try {
            $this->pdo($local, 5)->query('SELECT 1')->fetchColumn();

            return;
        } catch (Throwable $e) {
            // Fall through and try CREATE DATABASE for local XAMPP.
        }

        try {
            $dsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $local['host'], $local['port']);
            $pdo = new PDO($dsn, $local['username'], $local['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 5,
            ]);
            $db = $this->quoteIdent($local['database']);
            $pdo->exec("CREATE DATABASE IF NOT EXISTS {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $this->pdo($local, 5)->query('SELECT 1')->fetchColumn();
        } catch (Throwable $e) {
            throw new RuntimeException(
                "Offline database [{$local['database']}] is not usable for user [{$local['username']}]: "
                . $e->getMessage()
            );
        }
    }

    /**
     * @return list<string>
     */
    private function listBaseTables(PDO $pdo): array
    {
        $rows = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
        $tables = [];
        foreach ($rows as $row) {
            $name = (string) ($row[0] ?? '');
            if ($name !== '') {
                $tables[] = $name;
            }
        }

        return $tables;
    }

    private function showCreateTable(PDO $pdo, string $table): string
    {
        $safe = $this->quoteIdent($table);
        $row = $pdo->query("SHOW CREATE TABLE {$safe}")->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new RuntimeException("Could not read CREATE TABLE for {$table}");
        }

        $sql = (string) ($row['Create Table'] ?? $row['Create table'] ?? '');
        if ($sql === '') {
            $vals = array_values($row);
            $sql = (string) ($vals[1] ?? '');
        }
        if ($sql === '') {
            throw new RuntimeException("Empty CREATE TABLE for {$table}");
        }

        return $sql;
    }

    /**
     * @return list<string>
     */
    private function listViews(PDO $pdo): array
    {
        $rows = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'VIEW'")->fetchAll(PDO::FETCH_NUM);
        $views = [];
        foreach ($rows as $row) {
            $name = (string) ($row[0] ?? '');
            if ($name !== '') {
                $views[] = $name;
            }
        }

        return $views;
    }

    private function showCreateView(PDO $pdo, string $view): string
    {
        $safe = $this->quoteIdent($view);
        $row = $pdo->query("SHOW CREATE VIEW {$safe}")->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return '';
        }

        return (string) ($row['Create View'] ?? $row['Create view'] ?? '');
    }

    /**
     * @param  resource  $fh
     */
    private function dumpTableRows(PDO $source, $fh, string $table): int
    {
        $safe = $this->quoteIdent($table);
        $countStmt = $source->query("SELECT COUNT(*) FROM {$safe}");
        $total = (int) ($countStmt ? $countStmt->fetchColumn() : 0);
        if ($total === 0) {
            return 0;
        }

        $offset = 0;
        $copied = 0;
        while ($offset < $total) {
            $stmt = $source->query("SELECT * FROM {$safe} LIMIT " . self::BATCH_SIZE . " OFFSET {$offset}");
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            if ($rows === []) {
                break;
            }

            $columns = array_keys($rows[0]);
            $colList = implode(', ', array_map(fn ($c) => $this->quoteIdent((string) $c), $columns));

            foreach ($rows as $row) {
                $values = [];
                foreach ($columns as $col) {
                    $value = $row[$col];
                    $values[] = $value === null ? 'NULL' : $source->quote((string) $value);
                }
                fwrite($fh, "INSERT INTO {$safe} ({$colList}) VALUES (" . implode(', ', $values) . ");\n");
                $copied++;
            }

            $offset += self::BATCH_SIZE;
        }

        fwrite($fh, "\n");

        return $copied;
    }

    private function copyTableData(PDO $source, PDO $target, string $table): int
    {
        $safe = $this->quoteIdent($table);
        $countStmt = $source->query("SELECT COUNT(*) FROM {$safe}");
        $total = (int) ($countStmt ? $countStmt->fetchColumn() : 0);
        if ($total === 0) {
            return 0;
        }

        $offset = 0;
        $copied = 0;
        while ($offset < $total) {
            $stmt = $source->query("SELECT * FROM {$safe} LIMIT " . self::BATCH_SIZE . " OFFSET {$offset}");
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            if ($rows === []) {
                break;
            }

            $columns = array_keys($rows[0]);
            $colList = implode(', ', array_map(fn ($c) => $this->quoteIdent((string) $c), $columns));
            $placeholders = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';

            $insertSql = "INSERT INTO {$safe} ({$colList}) VALUES {$placeholders}";
            $insert = $target->prepare($insertSql);

            foreach ($rows as $row) {
                $values = [];
                foreach ($columns as $col) {
                    $values[] = $row[$col];
                }
                $insert->execute($values);
                $copied++;
            }

            $offset += self::BATCH_SIZE;
        }

        return $copied;
    }

    private function seedOfflineSyncRegistry(PDO $pdo): void
    {
        $has = $pdo->query("SHOW TABLES LIKE 'offline_sync_tables'")->fetchColumn();
        if ($has === false) {
            return;
        }

        $pdo->exec('DELETE FROM offline_sync_tables');
        $stmt = $pdo->prepare(
            'INSERT INTO offline_sync_tables (table_name, pull_from_online, push_to_online, is_active, sync_mode)
             VALUES (?, 1, ?, 1, ?)'
        );

        $allTables = $this->listBaseTables($pdo);
        foreach ($allTables as $table) {
            if (in_array($table, ['offline_sync_tables', 'sync_outboxes'], true)) {
                continue;
            }
            $push = in_array($table, self::PUSHABLE_TABLES, true) ? 1 : 0;
            $mode = $push ? 'Transactional' : 'Lookup';
            $stmt->execute([$table, $push, $mode]);
        }
    }

    private function clearPendingOutbox(PDO $pdo): void
    {
        $has = $pdo->query("SHOW TABLES LIKE 'sync_outboxes'")->fetchColumn();
        if ($has === false) {
            return;
        }
        $pdo->exec('DELETE FROM sync_outboxes');
    }

    private function applyOutboxRow(PDO $remote, SyncOutbox $row): void
    {
        $table = trim((string) $row->table_name);
        if ($table === '' || !preg_match('/^[A-Za-z0-9_]+$/', $table)) {
            throw new RuntimeException('Invalid outbox table name.');
        }

        $safe = $this->quoteIdent($table);
        $operation = strtolower(trim((string) $row->operation));
        $uid = (int) $row->record_uid;
        $payload = $row->payload_array;

        if ($operation === 'delete') {
            if ($uid <= 0) {
                throw new RuntimeException('Delete outbox row missing record_uid.');
            }
            $stmt = $remote->prepare("DELETE FROM {$safe} WHERE uid = ?");
            $stmt->execute([$uid]);

            return;
        }

        if ($payload === []) {
            throw new RuntimeException('Outbox row missing payload.');
        }

        // Ensure primary key is present for upsert.
        if (!isset($payload['uid']) && $uid > 0) {
            $payload['uid'] = $uid;
        }

        // Normalize empty date/string fields so strict MySQL accepts the row.
        foreach ($payload as $key => $value) {
            if ($value === '') {
                $payload[$key] = null;
            }
        }

        $columns = array_keys($payload);
        $colList = implode(', ', array_map(fn ($c) => $this->quoteIdent((string) $c), $columns));
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $updates = [];
        foreach ($columns as $c) {
            if ((string) $c === 'uid') {
                continue;
            }
            $ident = $this->quoteIdent((string) $c);
            $updates[] = "{$ident} = VALUES({$ident})";
        }
        if ($updates === []) {
            $updates[] = 'uid = uid';
        }

        $sql = "INSERT INTO {$safe} ({$colList}) VALUES ({$placeholders})
                ON DUPLICATE KEY UPDATE " . implode(', ', $updates);
        $stmt = $remote->prepare($sql);
        $stmt->execute(array_values($payload));
    }

    private function quoteIdent(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }
}
