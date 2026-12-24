<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\EventLog;
use App\Models\Store;
use App\Services\EventLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Backups and the error log: things that concern every store at once.
 */
class SystemController extends Controller
{
    public function index()
    {
        $files = collect(glob($this->directory().'/*.sql') ?: [])
            ->map(fn ($path) => ['name' => basename($path), 'size' => filesize($path), 'modified' => filemtime($path)])
            ->sortByDesc('modified')
            ->values();

        return view('platform.system', [
            'backups' => $files,
            'events' => EventLog::whereIn('level', ['warning', 'error', 'critical'])->latest('created_at')->latest('id')->limit(40)->get(),
            'storeNames' => Store::pluck('name', 'id'),
        ]);
    }

    public function backup(): RedirectResponse
    {
        if (Artisan::call('backup:database') !== 0) {
            return back()->withErrors('Backup gagal dibuat. Lihat catatan sistem di bawah.');
        }

        return back()->with('success', 'Backup selesai dibuat.');
    }

    public function download(string $filename): BinaryFileResponse
    {
        $path = $this->directory().'/'.basename($filename);
        abort_unless(is_file($path), 404);

        EventLogger::success('admin.backup_downloaded', ['filename' => basename($filename)]);

        return response()->download($path);
    }

    private function directory(): string
    {
        return storage_path('app/backups');
    }
}
