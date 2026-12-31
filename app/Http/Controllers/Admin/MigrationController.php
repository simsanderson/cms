<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\WordPressImport;
use App\Services\WordPressRun;
use App\Support\Notice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

/**
 * Brings a WordPress site over from the browser. It goes on after the page has answered, and says
 * how far it is. Run again, it adds only what is not here, so one cut off by the host is finished
 * by starting it again. The password is used and not kept.
 */
class MigrationController extends Controller
{
    /** @return array<string, mixed> */
    public static function values(): array
    {
        $state = Setting::group('migration');

        return [
            'address' => $state['address'] ?? '', 'user' => $state['user'] ?? '', 'lines' => $state['lines'] ?? [],
            'left' => $state['left'] ?? [], 'running' => Cache::has('migration-running'),
        ];
    }

    public function start(Request $request, WordPressImport $import)
    {
        $data = $request->validate([
            'address' => ['required', 'string', 'max:300', 'regex:~^https://[^/]+~'],
            'user' => ['nullable', 'string', 'max:190'],
            'password' => ['nullable', 'required_with:user', 'string', 'max:200'],
            'parts' => ['required', 'array', 'min:1'], 'parts.*' => [Rule::in(WordPressRun::PARTS)],
            'numberField' => ['nullable', 'string', 'max:100'],
        ], ['address.regex' => __('Give the address of the old site, starting with https://.')]);

        // One at a time. A host that kills it part way lets it be started again after a while.
        if (! Cache::add('migration-running', true, now()->addMinutes(30))) {
            Notice::error(__('It is still being brought over.'));

            return back();
        }

        $import->from($data['address'], $data['user'] ?? null, $data['password'] ?? null);
        $state = ['address' => $data['address'], 'user' => $data['user'] ?? '', 'lines' => [], 'left' => []];
        Setting::saveGroup('migration', $state);

        defer(function () use ($import, $data, &$state) {
            ignore_user_abort(true);
            set_time_limit(0);
            ini_set('memory_limit', '1024M');

            $say = function (string $line) use (&$state) {
                $state['lines'][] = $line;
                Setting::saveGroup('migration', $state);
                Cache::put('migration-running', true, now()->addMinutes(30));
            };

            try {
                WordPressRun::run($import, $data['parts'], $say, numberField: $data['numberField'] ?? null);
                $say(__('Finished.'));
            } catch (RuntimeException $e) {
                $say($e->getMessage());
            } catch (Throwable $e) {
                report($e);
                $say(__('It stopped on an error. Start it again; what was brought is not brought twice.'));
            } finally {
                $state['left'] = array_slice(array_values(array_unique($import->left)), 0, 200);
                Setting::saveGroup('migration', $state);
                Cache::forget('migration-running');
            }
        }, always: true);

        return back();
    }
}
