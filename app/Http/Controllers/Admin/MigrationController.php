<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\CopyMode;
use App\Services\FinalCopy;
use App\Services\HistoryImport;
use App\Services\ImportFolder;
use App\Services\PaymentImport;
use App\Services\TutorImport;
use App\Services\WordPressImport;
use App\Services\WordPressRun;
use App\Support\Notice;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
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
            'testSite' => CopyMode::on(), 'limit' => (int) floor(UploadedFile::getMaxFilesize() / 1048576),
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

        if (! $this->claim()) {
            return back();
        }

        $import->from($data['address'], $data['user'] ?? null, $data['password'] ?? null);

        $this->later(['address' => $data['address'], 'user' => $data['user'] ?? ''], $import,
            fn (Closure $say) => WordPressRun::run($import, $data['parts'], $say, numberField: $data['numberField'] ?? null));

        return back();
    }

    /** What the old site could only give as files: courses, past entries, payments, and the last copy. */
    public function upload(Request $request, WordPressImport $import)
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['courses', 'history', 'payments', 'final'])],
            'file' => ['required', 'file', 'extensions:'.($request->input('kind') === 'payments' ? 'csv,txt' : 'zip')],
            'plan' => ['nullable', 'required_if:kind,courses', 'file', 'extensions:json,txt', 'max:10240'],
            'timezone' => ['nullable', 'timezone:all'],
            'password' => ['nullable', 'required_if:kind,final', 'string', 'max:200'],
        ]);

        // Accounts and marked work arrive; a live site would be writing to people about them.
        if (! CopyMode::on()) {
            throw ValidationException::withMessages(['file' => __('Turn on "This is a test site" first (Settings, Test site).')]);
        }

        if (! $this->claim()) {
            return back();
        }

        $folder = ImportFolder::make();
        $kind = $data['kind'];

        try {
            $export = $request->file('file')->move($folder, 'export.'.($kind === 'payments' ? 'csv' : 'zip'))->getPathname();
            $plan = $request->file('plan') ? json_decode((string) file_get_contents($request->file('plan')->getPathname()), true) : null;

            if ($kind === 'courses' && ! is_array($plan)) {
                throw new RuntimeException(__('The plan file could not be read.'));
            }

            if (in_array($kind, ['history', 'final'], true)) {
                ImportFolder::unzip($export, $folder);
            }
        } catch (RuntimeException $e) {
            File::deleteDirectory($folder);
            Cache::forget('migration-running');

            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        $state = Setting::group('migration');

        $this->later(['address' => $state['address'] ?? '', 'user' => $state['user'] ?? ''], $import, function (Closure $say) use ($kind, $folder, $export, $plan, $data) {
            $told = fn (array $counts, string $part = '') => $say(($part === '' ? '' : "$part: ").collect($counts)->map(fn ($count, $what) => "$what $count")->implode(', '));

            try {
                if ($kind === 'courses') {
                    $done = app(TutorImport::class)->run($export, $plan);
                    $told($done['counts']);
                    array_map(fn (string $one) => $say(__('Not brought: :what', ['what' => $one])), array_slice($done['left'], 0, 100));
                } elseif ($kind === 'history') {
                    $told(app(HistoryImport::class)->run($folder));
                } elseif ($kind === 'payments') {
                    $told(app(PaymentImport::class)->run($export, $data['timezone'] ?? 'UTC'));
                } else {
                    $done = app(FinalCopy::class)->run($folder, $data['password']);
                    array_walk($done['counts'], fn (array $counts, string $part) => $told($counts, $part));

                    foreach (['changed' => __('Changed on the old site and left as it is here; look at these:'), 'left_out' => __('Older than the first copy and not here, so left out:'), 'left' => __('Could not be brought:')] as $key => $heading) {
                        if ($done[$key] !== []) {
                            $say($heading);
                            array_map($say, array_slice($done[$key], 0, 100));
                        }
                    }
                }
            } finally {
                File::deleteDirectory($folder);
            }
        });

        return back();
    }

    /** One at a time. A host that kills it part way lets it be started again after a while. */
    private function claim(): bool
    {
        if (Cache::add('migration-running', true, now()->addMinutes(30))) {
            return true;
        }

        Notice::error(__('It is still being brought over.'));

        return false;
    }

    /** Runs after the page has answered, keeping what it says for the screen to read. */
    private function later(array $state, WordPressImport $import, Closure $work): void
    {
        $state += ['lines' => [], 'left' => []];
        Setting::saveGroup('migration', $state);

        defer(function () use (&$state, $import, $work) {
            ignore_user_abort(true);
            set_time_limit(0);
            ini_set('memory_limit', '1024M');

            $say = function (string $line) use (&$state) {
                $state['lines'][] = $line;
                Setting::saveGroup('migration', $state);
                Cache::put('migration-running', true, now()->addMinutes(30));
            };

            try {
                $work($say);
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
    }
}
