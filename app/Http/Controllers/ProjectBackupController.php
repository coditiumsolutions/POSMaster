<?php

namespace App\Http\Controllers;

use App\Services\ProjectBackupService;
use Illuminate\Http\Request;
use Throwable;

class ProjectBackupController extends Controller
{
    public function store(Request $request, ProjectBackupService $backup)
    {
        @ignore_user_abort(true);
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        try {
            if ($request->boolean('prepare_download')) {
                $result = $backup->backupForDownload();
            } else {
                $validated = $request->validate([
                    'source' => ['required', 'string', 'max:180'],
                    'destination_folder' => ['required', 'string', 'max:240'],
                    'confirm_backup' => ['accepted'],
                ], [
                    'confirm_backup.accepted' => 'Confirm that this backup may include site files, images, the database, and .env.',
                ]);

                $result = $backup->backup(
                    (string) $validated['source'],
                    (string) $validated['destination_folder']
                );
            }
        } catch (Throwable $e) {
            report($e);

            return back()
                ->withInput()
                ->withErrors(['backup' => $e->getMessage()]);
        }

        $message = !empty($result['download_id'])
            ? 'Backup is ready to download. Save the zip into your local backup folder.'
            : 'Backup saved to ' . ($result['folder'] ?? 'the local folder') . '.';

        return redirect()
            ->route('setup.index')
            ->withFragment('project-backup')
            ->with('project_backup_result', $result)
            ->with('success', $message);
    }

    public function download(string $backup, ProjectBackupService $service)
    {
        $path = $service->downloadableBackupPath($backup);

        return response()->download($path, basename($path));
    }
}
