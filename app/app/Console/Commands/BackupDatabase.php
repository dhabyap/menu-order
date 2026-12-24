<?php

namespace App\Console\Commands;

use App\Services\EventLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class BackupDatabase extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'backup:database {--disk=local}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a database backup to the given disk (local|s3). Removes backups older than 7 days on local, 30 days on s3.';

    /** @var array<int, string> */
    private array $failedTables = [];

    public function handle(): int
    {
        $diskName = $this->option('disk') ?? 'local';
        $allowedDisks = ['local', 's3'];
        if (! in_array($diskName, $allowedDisks, true)) {
            $this->error("Disk '{$diskName}' tidak dikenali. Gunakan: ".implode('|', $allowedDisks));
            return 1;
        }

        EventLogger::success('backup.started', [
            'trigger' => app()->runningInConsole() ? 'cli' : 'web',
            'disk' => $diskName,
            'user' => auth()->check() ? auth()->user()->email : null,
        ], null);

        $startedAt = microtime(true);
        $sql = $this->dumpSql();

        // An incomplete backup must never look like a good one.
        if ($this->failedTables !== []) {
            $this->error('Gagal membuat backup database.');
            EventLogger::fail('backup.failed', [
                'trigger' => app()->runningInConsole() ? 'cli' : 'web',
                'disk' => $diskName,
                'reason' => 'dump_sql_failed',
                'tables' => implode(', ', $this->failedTables),
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ]);
            return 1;
        }

        $filename = 'backup-'.now()->format('Y-m-d_His').'.sql';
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
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ]);
        } else {
            $this->info("Backup disimpan: {$localPath}");
            EventLogger::success('backup.completed', [
                'trigger' => 'cli',
                'disk' => 'local',
                'filename' => $filename,
                'size_bytes' => $sizeBytes,
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ]);
        }

        $this->purgeOldBackups($diskName);

        return 0;
    }

    private function dumpSql(): string
    {
        $sql = "-- Backup Toko\n-- Generated: ".now()->toDateTimeString()."\n\n";

        $tables = $this->listTables();

        $mysql = DB::connection()->getDriverName() === 'mysql';
        // Tables refer to each other, so loading them in any order needs the
        // checks off for the duration of the restore.
        $sql .= $mysql ? "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n" : '';

        foreach ($tables as $table) {
            $sql .= $this->dumpTable($table);
        }

        return $sql.($mysql ? "SET FOREIGN_KEY_CHECKS=1;\n" : '');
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

    private function dumpTable(string $table): string
    {
        $sql = '';
        $driver = DB::connection()->getDriverName();

        try {
            if ($driver === 'sqlite') {
                $createStatement = DB::selectOne("SELECT sql FROM sqlite_master WHERE type='table' AND name = ?", [$table]);
                if ($createStatement && $createStatement->sql) {
                    $sql .= "-- Table: {$table}\n";
                    $sql .= $createStatement->sql.";\n\n";
                }
            } else {
                $createStatement = DB::selectOne("SHOW CREATE TABLE `{$table}`");
                if ($createStatement) {
                    $sql .= "-- Table: {$table}\n";
                    // Existing tables are replaced, so the file restores on top
                    // of a damaged database as well as into an empty one.
                    $sql .= "DROP TABLE IF EXISTS `{$table}`;\n";
                    $sql .= array_values((array) $createStatement)[1].";\n\n";
                }
            }

            $rows = DB::table($table)->get();
            foreach ($rows as $row) {
                $values = collect((array) $row)->map(function ($value) {
                    return $value === null ? 'NULL' : DB::getPdo()->quote((string) $value);
                })->implode(', ');

                $sql .= "INSERT INTO `{$table}` VALUES ({$values});\n";
            }

            $sql .= "\n";
        } catch (\Exception $e) {
            EventLogger::fail('backup.table_failed', [
                'table' => $table,
                'exception' => $e->getMessage(),
            ]);
            $this->failedTables[] = $table;
            $sql .= "-- Warning: failed to dump table {$table}: ".$e->getMessage()."\n\n";
        }

        return $sql;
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
