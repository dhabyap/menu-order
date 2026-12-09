<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ActiveStore;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupController extends Controller
{
    public function __construct(private readonly ActiveStore $activeStore) {}

    public function index()
    {
        $backupDir = storage_path('app/backups');
        $files = [];

        if (is_dir($backupDir)) {
            foreach (glob($backupDir.'/'.$this->filenamePrefix().'*.sql') as $path) {
                $files[] = [
                    'name' => basename($path),
                    'size' => File::size($path),
                    'modified' => date('Y-m-d H:i', filemtime($path)),
                ];
            }
        }

        return response()->json(['backups' => array_reverse($files)]);
    }

    public function download(string $filename): StreamedResponse
    {
        // Only backups of the active store may be downloaded; the filename is
        // untrusted, so the prefix check also blocks directory traversal.
        abort_unless(preg_match('/^[A-Za-z0-9_.-]+\.sql$/', $filename) === 1, 404);
        abort_unless(str_starts_with($filename, $this->filenamePrefix()), 404);

        $path = storage_path('app/backups/'.$filename);

        abort_if(!File::exists($path), 404);

        return response()->streamDownload(function () use ($path) {
            echo File::get($path);
        }, $filename);
    }

    /**
     * Backups are named "backup-store{id}-{timestamp}.sql" so one store cannot
     * list or download another store's dump.
     */
    private function filenamePrefix(): string
    {
        return 'backup-store'.$this->activeStore->id().'-';
    }
}
