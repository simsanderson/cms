<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Services\WordingContribution;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Translation;
use App\Services\AiLog;
use App\Services\Languages;
use App\Services\ContentTranslator;
use App\Services\MachineTranslator;
use App\Services\StringCatalog;
use App\Support\Notice;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Throwable;

/** Every string the site shows, with its wording in each language. */
class TranslationsController extends Controller
{
    /** As long as the longest block of text a page can hold. */
    private const LONGEST = 100000;

    /** Most strings one click sends away, to stay inside a web request. */
    private const PER_CLICK = 160;

    public function __construct(private StringCatalog $catalog) {}

    public function index(Request $request)
    {
        $others = Languages::others();
        $locale = isset(Languages::all()[$request->query('language')]) ? $request->query('language') : (array_key_first($others) ?? 'en');
        $status = (string) $request->query('status');
        $source = (string) $request->query('source');
        $search = trim((string) $request->query('search'));

        $rows = collect($this->catalog->in($locale))
            ->map(fn (array $row, string $key) => ['key' => $key, 'id' => sha1($key)] + $row)
            ->when($status !== '', fn ($c) => $c->where('status', $status))
            ->when($source !== '', fn ($c) => $c->where('source', $source))
            ->when($search !== '', fn ($c) => $c->filter(fn (array $row) => mb_stripos($row['english'].' '.$row['value'], $search) !== false))
            ->sortBy(fn (array $row) => [$row['source'] === 'software', mb_strtolower($row['english'])])
            ->values();

        $page = max(1, (int) $request->query('page', 1));
        $shown = $rows->forPage($page, 25)->values();

        // Each row carries its wording in every language, for the edit modal.
        $wording = [];
        foreach (array_keys($others) as $code) {
            $in = $this->catalog->in($code);
            foreach ($shown as $row) {
                $wording[$row['id']][$code] = $in[$row['key']]['value'] ?? '';
            }
        }

        return Inertia::render('translations', [
            'rows' => $shown->map(fn (array $row) => $row + ['wording' => $wording[$row['id']] ?? (object) []]),
            'filters' => ['language' => $locale, 'status' => $status, 'source' => $source, 'search' => $search],
            'others' => (object) $others,
            'contribute' => $request->user()->role === Role::Owner && app(WordingContribution::class)->ready(),
            'page' => $page,
            'lastPage' => max(1, (int) ceil($rows->count() / 25)),
        ]);
    }

    public function fixes(WordingContribution $contribution)
    {
        return response()->json(['fixes' => $contribution->changes('es')]);
    }

    public function sendFixes(Request $request, WordingContribution $contribution)
    {
        $keys = $request->validate(['keys' => ['required', 'array'], 'keys.*' => ['string']])['keys'];

        try {
            return response()->json(['url' => $contribution->send('es', $keys)]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** A new string added by hand. */
    public function store(Request $request)
    {
        $english = trim($request->validate(['english' => ['required', 'string', 'max:'.self::LONGEST]])['english']);
        Translation::put('en', $english, $english);
        Notice::success(__('Saved'));

        return back();
    }

    public function update(Request $request, string $id)
    {
        $key = collect(array_keys($this->catalog->all()))->first(fn (string $key) => sha1($key) === $id) ?? abort(404);
        $data = $request->validate(['en' => ['required', 'string', 'max:'.self::LONGEST], 'wording' => ['array'], 'wording.*' => ['nullable', 'string', 'max:'.self::LONGEST]]);
        $english = trim($data['en']);

        if ($english !== ($this->catalog->all()[$key]['english'] ?? null)) {
            Translation::put('en', $key, $english);
        }

        foreach (array_keys(Languages::others()) as $code) {
            $before = $this->catalog->in($code)[$key] ?? null;
            $value = $data['wording'][$code] ?? null;

            // Saving unchanged wording still confirms it against the current English.
            if (filled($value) && ($value !== ($before['value'] ?? null) || ($before['status'] ?? null) === 'outdated')) {
                Translation::put($code, $key, $value, $english);
            } elseif (blank($value) && array_key_exists($code, $data['wording'] ?? [])) {
                Translation::put($code, $key, null);
            }
        }

        Notice::success(__('Saved'));

        return back();
    }

    /** Fills the edit modal from the English, without saving. */
    public function preview(Request $request, MachineTranslator $translator)
    {
        $english = $request->validate(['english' => ['required', 'string', 'max:'.self::LONGEST]])['english'];
        set_time_limit(180);

        try {
            $wording = [];

            foreach (array_keys(Languages::others()) as $code) {
                $wording[$code] = $translator->preview($english, $code);
            }

            return response()->json(['wording' => array_filter($wording)]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function missing(MachineTranslator $translator)
    {
        set_time_limit(180);

        try {
            $budget = self::PER_CLICK;
            $saved = $left = 0;

            foreach (array_keys(Languages::others()) as $code) {
                $waiting = collect($this->catalog->in($code))->where('status', '!=', 'done')->map(fn ($s) => $s['english'])->all();
                $batch = array_slice($waiting, 0, $budget, true);
                $done = $batch ? AiLog::record(__('Translated :count pieces of wording into :language', ['count' => count($batch), 'language' => Languages::all()[$code] ?? $code]), 'translator',
                    fn () => $translator->translate($batch, $code), Setting::group('translator')['model'] ?? MachineTranslator::DEFAULT_MODEL) : 0;
                $saved += $done;
                $budget -= count($batch);
                $left += count($waiting) - $done;
            }

            // With the wording done, whatever this press has left over goes on the site's pages and the rest.
            if (Languages::others() !== []) {
                [$pages, $waiting] = AiLog::record(__('Translated the content of pages'), 'translator',
                    fn () => app(ContentTranslator::class)->missing(max(0, $budget)), Setting::group('translator')['model'] ?? MachineTranslator::DEFAULT_MODEL);
                $saved += $pages;
                $left += $waiting;
            }

            Notice::stay(__(':saved translated, :left still to do', ['saved' => $saved, 'left' => $left]));
        } catch (Throwable $e) {
            report($e);
            Notice::error(__('Not translated'), $e->getMessage());
        }

        return back();
    }
}
