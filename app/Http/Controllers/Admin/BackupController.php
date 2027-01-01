<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Backup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** The whole site holds everyone's details, so a copy is handed out only to the owner, who gives the password again. */
class BackupController extends Controller
{
    public function ask(Request $request, string $what)
    {
        $request->validate(['password' => ['required', 'current_password']], ['password.current_password' => __('That is not your password.')]);

        return response()->json(['url' => URL::temporarySignedRoute('backup.download', now()->addMinutes(2), ['what' => $what, 'for' => $request->user()->id])]);
    }

    public function download(Request $request, Backup $backup, string $what)
    {
        abort_unless((int) $request->query('for') === $request->user()->id, 403);
        set_time_limit(0);
        $path = $what === 'database' ? $backup->database() : $backup->files();
        Setting::saveGroup('checklist', ['backup_at' => now()->toIso8601String()] + Setting::group('checklist'));

        return response()->download($path, Str::slug(config('app.name')).'-'.$what.'-'.now()->format('Y-m-d').'.zip')->deleteFileAfterSend();
    }
}
