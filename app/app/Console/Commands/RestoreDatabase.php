<?php

namespace App\Console\Commands;

use App\Services\EventLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class RestoreDatabase extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'backup:restore
                            {filename : Nama file backup yang akan dipulihkan (mis. backup-2026-11-10_120000.sql)}
                            {--disk=local : Disk tempat backup disimpan (local|s3)}
                            {--confirm : Wajib dicantumkan untuk mencegah pemulihan tidak sengaja}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Pulihkan database dari file backup SQL. MENULISULANG SEMUA DATA yang ada sekarang.';

    public function handle(): int
    {
        if (! $this->option('confirm')) {
            $this->error('Gunakan --confirm untuk memastikan Anda tidak memulihkan database secara tidak sengaja.');
            $this->info('Contoh: php artisan backup:restore backup-2026-11-10_120000.sql --confirm');
            return 1;
        }

        $filename = $this->argument('filename');
        $diskName = $this->option('disk') ?? 'local';
        $allowedDisks = ['local', 's3'];
        if (! in_array($diskName, $allowedDisks, true)) {
            $this->error("Disk '{$diskName}' tidak dikenali.");
            return 1;
        }

        // Resolve file path
        $path = $diskName === 's3'
            ? "backups/{$filename}"
            : storage_path("app/backups/{$filename}");

        // Check existence
        $exists = $diskName === 's3'
            ? Storage::disk('s3')->exists($path)
            : file_exists($path);

        if (! $exists) {
            $this->error("File backup tidak ditemukan: {$filename} pada disk {$diskName}.");
            $this->line('Gunakan: php artisan backup:list untuk melihat file yang tersedia.');
            return 1;
        }

        // Load content
        $sql = $diskName === 's3'
            ? Storage::disk('s3')->get($path)
            : file_get_contents($path);

        // Confirm one more time
        $driver = DB::connection()->getDriverName();
        $this->warn("Ini akan MENULIS ULANG semua data di database ({$driver}) dengan isi dari {$filename}.");
        if (! $this->confirm('Lanjutkan pemulihan database?', false)) {
            $this->info('Pemulihan dibatalkan.');
            return 0;
        }

        $startedAt = microtime(true);

        try {
            DB::transaction(function () use ($sql) {
                // For SQLite, best to re-create DB by dropping all tables first
                if (DB::connection()->getDriverName() === 'sqlite') {
                    $this->recreateSqlite();
                }
                DB::unprepared($sql);
            });

            $duration = (int) round((microtime(true) - $startedAt) * 1000);
            $this->info("Pemulihan berhasil dalam {$duration}ms.");

            EventLogger::success('backup.restored', [
                'filename' => $filename,
                'disk' => $diskName,
                'duration_ms' => $duration,
                'actor' => 'cli',
            ]);

            return 0;
        } catch (\Throwable $e) {
            $this->error('Pemulihan gagal: '.$e->getMessage());
            EventLogger::fail('backup.restore_failed', [
                'filename' => $filename,
                'disk' => $diskName,
                'error' => $e->getMessage(),
            ]);
            return 1;
        }
    }

    /**
     * Drop all tables so SQLite can recreate them from the backup.
     */
    private function recreateSqlite(): void
    {
        $tables = collect(
            DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'"),
        )->map(fn ($row) => $row->name)->all();

        foreach ($tables as $table) {
            DB::statement("DROP TABLE IF EXISTS `{$table}`");
        }
    }
}
