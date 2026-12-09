<?php

namespace App\Console\Commands;

use App\Services\EventLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class BackupDatabase extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'backup:database {--disk=local} {--store= : Dump only the data of this store id}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a database backup to the given disk (local|s3). Removes backups older than 7 days on local, 30 days on s3.';

    public function handle(): int
    {
        $diskName = $this->option('disk') ?? 'local';
        $allowedDisks = ['local', 's3'];
        if (! in_array($diskName, $allowedDisks, true)) {
            $this->error("Disk '{$diskName}' tidak dikenali. Gunakan: ".implode('|', $allowedDisks));
            return 1;
        }

        $storeId = $this->resolveStoreId($this->option('store'));

        if ($storeId === false) {
            $this->error("Toko '{$this->option('store')}' tidak ditemukan.");

            return 1;
        }

        EventLogger::success('backup.started', [
            'trigger' => app()->runningInConsole() ? 'cli' : 'web',
            'disk' => $diskName,
            'store_id' => $storeId,
            'user' => auth()->check() ? auth()->user()->email : null,
        ], null, null, $storeId);

        $startedAt = microtime(true);
        $sql = $this->dumpSql($storeId);

        if ($sql === false) {
            $this->error('Gagal membuat backup database.');
            EventLogger::fail('backup.failed', [
                'trigger' => app()->runningInConsole() ? 'cli' : 'web',
                'disk' => $diskName,
                'reason' => 'dump_sql_failed',
                'store_id' => $storeId,
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ], null, null, $storeId);
            return 1;
        }

        $filename = 'backup'.($storeId !== null ? '-store'.$storeId : '').'-'.now()->format('Y-m-d_His').'.sql';
        $localPath = storage_path("app/backups/{$filename}");

        // Ensure local directory exists
        if (! is_dir(dirname($localPath))) {
            mkdir(dirname($localPath), 0775, true);
        }

        file_put_contents($localPath, $sql);
        $sizeBytes = filesize($localPath);

        if ($diskName === 's3') {
            $s3Path = "backups/{$filename}";
            Storage::disk('s3')->put($s3Path, file_get_contents($localPath));
            $this->info("Backup diupload ke S3: {$s3Path}");
            EventLogger::success('backup.completed', [
                'trigger' => 'cli',
                'disk' => 's3',
                'filename' => $filename,
                'size_bytes' => $sizeBytes,
                'store_id' => $storeId,
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ], null, null, $storeId);
        } else {
            $this->info("Backup disimpan: {$localPath}");
            EventLogger::success('backup.completed', [
                'trigger' => 'cli',
                'disk' => 'local',
                'filename' => $filename,
                'size_bytes' => $sizeBytes,
                'store_id' => $storeId,
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ], null, null, $storeId);
        }

        $this->purgeOldBackups($diskName);

        return 0;
    }

    /**
     * `--store` accepts a store id or slug; null means every store.
     *
     * @return int|null|false false when the given store does not exist.
     */
    private function resolveStoreId(?string $value)
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! Schema::hasTable('stores')) {
            return is_numeric($value) ? (int) $value : false;
        }

        $query = DB::table('stores');
        $store = is_numeric($value)
            ? $query->where('id', (int) $value)->first(['id'])
            : $query->where('slug', $value)->first(['id']);

        return $store ? (int) $store->id : false;
    }

    private function dumpSql(?int $storeId = null): string
    {
        $sql = "-- Backup Toko".($storeId !== null ? " (store_id={$storeId})" : '')."\n-- Generated: ".now()->toDateTimeString()."\n\n";

        $tables = $this->listTables();

        foreach ($tables as $table) {
            $sql .= $this->dumpTable($table, $storeId);
        }

        return $sql;
    }

    private function listTables(): array
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            $rows = DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
            return collect($rows)->map(fn ($row) => $row->name)->all();
        }

        $rows = DB::select('SHOW TABLES');

        return collect($rows)->map(fn ($row) => array_values((array) $row)[0])->all();
    }

    private function dumpTable(string $table, ?int $storeId = null): string
    {
        $sql = '';
        $driver = DB::connection()->getDriverName();

        try {
            if ($driver === 'sqlite') {
                $createStatement = DB::selectOne("SELECT sql FROM sqlite_master WHERE type='table' AND name = ?", [$table]);
                if ($createStatement && $createStatement->sql) {
                    $sql .= "-- Table: {$table}\n";
                    $sql .= $createStatement->sql. "\n\n";
                }
            } else {
                $createStatement = DB::selectOne("SHOW CREATE TABLE `{$table}`");
                if ($createStatement) {
                    $sql .= "-- Table: {$table}\n";
                    $sql .= $createStatement->CreateTable. "\n\n";
                }
            }

            $rows = $this->tableRows($table, $storeId);
            foreach ($rows as $row) {
                $values = collect((array) $row)->map(function ($value) {
                    return $value === null ? 'NULL' : "'".addslashes((string) $value)."'";
                })->implode(', ');

                $sql .= "INSERT INTO {$table} VALUES ({$values});\n";
            }

            $sql .= "\n";
        } catch (\Exception $e) {
            EventLogger::fail('backup.table_failed', [
                'table' => $table,
                'store_id' => $storeId,
                'exception' => $e->getMessage(),
            ]);
            $sql .= "-- Warning: failed to dump table {$table}: ".$e->getMessage()."\n\n";
        }

        return $sql;
    }

    /**
     * Rows to dump for one table.
     *
     * A store-scoped backup only contains rows owned by that store. Tenant
     * tables are filtered by `store_id`; the store registry itself is limited
     * to the requested store so a restore cannot recreate other tenants.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function tableRows(string $table, ?int $storeId)
    {
        $query = DB::table($table);

        if ($storeId === null) {
            return $query->get();
        }

        if ($table === 'stores') {
            return $query->where('id', $storeId)->get();
        }

        if ($table === 'admin_store') {
            return $query->where('store_id', $storeId)->get();
        }

        if ($this->isTenantTable($table)) {
            return $query->where('store_id', $storeId)->get();
        }

        return $query->get();
    }

    /**
     * Tables that belong to exactly one store.
     */
    private function isTenantTable(string $table): bool
    {
        return Schema::hasTable($table) && Schema::hasColumn($table, 'store_id');
    }

    private function purgeOldBackups(string $diskName): void
    {
        $retentionDays = $diskName === 's3' ? 30 : 7;
        $files = Storage::disk($diskName)->files('backups');

        foreach ($files as $path) {
            if (! str_ends_with($path, '.sql')) {
                continue;
            }
            $lastModified = Storage::disk($diskName)->lastModified($path);
            if ($lastModified && $lastModified < now()->subDays($retentionDays)->getTimestamp()) {
                Storage::disk($diskName)->delete($path);
                $this->info("Menghapus backup lama ({$retentionDays} hari): {$path}");
            }
        }
    }
}
