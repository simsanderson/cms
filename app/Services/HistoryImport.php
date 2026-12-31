<?php

namespace App\Services;

use App\Models\Form;
use App\Models\Lesson;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Brings what people sent on an old site: Gravity Forms' own CSV exports, and the notes students
 * wrote under lessons. Nobody is written to, and running it twice adds nothing twice.
 *
 * The folder holds plan.json:
 *   {"timezone": "America/Chicago", "forms": [{"csv": "form-2.csv", "title": "Contact", "to": "contact"}],
 *    "files": {"https://old/…/a.pdf": "up-1.pdf"}, "notes": "notes.json"}
 * and notes.json is [{"email", "course", "lesson", "body", "date"}].
 */
class HistoryImport
{
    /** The old site's bookkeeping, which says nothing about what the person sent. */
    private const SKIPPED = ['entry id', 'entry date', 'date updated', 'source url', 'user agent', 'user ip', 'post id', 'created by (user id)', 'created by', 'is starred', 'starred', 'is read'];

    /** @return array{entries: int, known: int, forms: int, files: int, notes: int, notes_left: int} */
    public function run(string $folder): array
    {
        $plan = json_decode((string) @file_get_contents("$folder/plan.json"), true);

        if (! is_array($plan)) {
            throw new RuntimeException(__('The plan file could not be read.'));
        }

        $done = ['entries' => 0, 'known' => 0, 'forms' => 0, 'files' => 0, 'notes' => 0, 'notes_left' => 0];

        foreach ($plan['forms'] ?? [] as $one) {
            $this->entries($folder, $one, $plan, $done);
        }

        if (! empty($plan['notes'])) {
            $this->notes("$folder/".basename($plan['notes']), $done);
        }

        return $done;
    }

    private function entries(string $folder, array $one, array $plan, array &$done): void
    {
        $file = @fopen("$folder/".basename($one['csv']), 'r');

        if (! $file) {
            throw new RuntimeException(__('The export could not be read: :name', ['name' => basename($one['csv'])]));
        }

        $headings = fgetcsv($file, escape: '') ?: [];
        // Gravity starts the file with a mark that would otherwise stick to the first heading.
        $headings = array_map(fn ($heading) => trim((string) $heading, "\u{FEFF}\" \t"), $headings);
        $when = array_search('entry date', array_map('mb_strtolower', $headings), true);

        if ($when === false) {
            throw new RuntimeException(__('The export could not be read: :name', ['name' => basename($one['csv'])]));
        }

        $form = $this->form($one, $done);
        $zone = $plan['timezone'] ?? 'UTC';
        $have = [];

        foreach ($form->entries()->cursor() as $entry) {
            $have[$this->mark($entry->created_at, $entry->answers)] = true;
        }

        while (($row = fgetcsv($file, escape: '')) !== false) {
            if (empty($row[$when])) {
                continue;
            }

            $date = Carbon::parse($row[$when], $zone)->setTimezone(config('app.timezone'));
            $answers = [];
            $uploads = [];

            foreach ($headings as $at => $heading) {
                $value = trim((string) ($row[$at] ?? ''));

                if ($value === '' || in_array(mb_strtolower($heading), self::SKIPPED, true)) {
                    continue;
                }

                // A field that took several files names them all in one cell; each becomes its own.
                $parts = preg_split('/\s*[,|]\s*(?=https?:)/', $value);
                $held = array_filter($parts, fn (string $part) => isset($plan['files'][$part]) && is_file("$folder/".basename($plan['files'][$part])));

                foreach ($held ? $parts : [$value] as $nth => $part) {
                    $key = 'old'.$at.($nth ? "_$nth" : '');

                    if (isset($held[$nth])) {
                        $uploads[$key] = "$folder/".basename($plan['files'][$part]);
                        $part = Str::limit(rawurldecode(basename((string) parse_url($part, PHP_URL_PATH))), 150, '');
                    }

                    $answers[] = ['key' => $key, 'label' => $heading, 'value' => $part];
                }
            }

            $mark = $this->mark($date, $answers);
            $new = ImportKeys::first('entry', $form->id.'|'.$mark);

            if (isset($have[$mark]) || ! $new) {
                $done['known']++;

                continue;
            }

            foreach ($answers as &$answer) {
                if (isset($uploads[$answer['key']])) {
                    $answer['file'] = 'answers/'.Str::random(40);
                    Storage::disk('local')->put($answer['file'], file_get_contents($uploads[$answer['key']]));
                    $done['files']++;
                }
            }
            unset($answer);

            // Already dealt with on the old site, so it does not show as new here.
            $form->entries()->make(['answers' => $answers])->forceFill(['created_at' => $date, 'read_at' => now()])->save();
            $have[$mark] = true;
            $done['entries']++;
        }

        fclose($file);
    }

    private function mark(Carbon $when, array $answers): string
    {
        return $when->getTimestamp().'|'.md5(json_encode(array_map(fn (array $answer) => [$answer['label'], $answer['value']], $answers)));
    }

    /** The form it now belongs to, or a closed one to hold what a retired form was sent. */
    private function form(array $one, array &$done): Form
    {
        if (! empty($one['to'])) {
            return Form::where('slug', $one['to'])->first()
                ?? throw new RuntimeException(__('There is no form at :slug', ['slug' => $one['to']]));
        }

        $name = Str::limit(__('Old site: :title', ['title' => $one['title']]), 250, '');
        $slug = 'old-'.Str::limit(Str::slug($one['title']), 90, '');

        return Form::where('slug', $slug)->first() ?? tap(Form::create(['name' => $name, 'slug' => $slug, 'fields' => [], 'notify' => [], 'open' => false]), function () use (&$done) {
            $done['forms']++;
        });
    }

    private function notes(string $path, array &$done): void
    {
        $notes = json_decode((string) @file_get_contents($path), true);

        if (! is_array($notes)) {
            throw new RuntimeException(__('The export could not be read: :name', ['name' => basename($path)]));
        }

        $plain = fn (?string $title) => Str::of(html_entity_decode((string) $title, ENT_QUOTES | ENT_HTML5))->replace(['’', '‘', '“', '”', '–', '—'], ["'", "'", '"', '"', '-', '-'])->squish()->lower()->toString();
        $lessons = [];

        foreach (Lesson::with('course')->get() as $lesson) {
            $lessons[$plain($lesson->course?->title).'|'.$plain($lesson->title)][] = $lesson->id;
        }

        // Several notes by one student under one lesson become one, oldest first.
        $wanted = [];

        usort($notes, fn ($a, $b) => strcmp($a['date'], $b['date']));

        foreach ($notes as $note) {
            $user = User::where('email', mb_strtolower(trim($note['email'] ?? '')))->value('id');
            $found = $lessons[$plain($note['course'] ?? '').'|'.$plain($note['lesson'] ?? '')] ?? [];
            $body = trim(html_entity_decode(strip_tags(preg_replace('#<br\s*/?>|</p>#i', "\n", (string) ($note['body'] ?? ''))), ENT_QUOTES | ENT_HTML5));

            // Two lessons of one name cannot be told apart, so neither is guessed.
            if (! $user || count($found) !== 1 || $body === '') {
                $done['notes_left']++;

                continue;
            }

            $wanted[$found[0].'|'.$user][] = ['body' => $body, 'date' => $note['date']];
        }

        foreach ($wanted as $where => $written) {
            [$lesson, $user] = explode('|', $where);

            // What the student has written or cleared here since is theirs, and stays.
            if (! ImportKeys::first('note', $where) || DB::table('lesson_notes')->where('lesson_id', $lesson)->where('user_id', $user)->exists()) {
                continue;
            }

            $last = Carbon::parse(end($written)['date']);
            DB::table('lesson_notes')->insert(['lesson_id' => $lesson, 'user_id' => $user, 'body' => implode("\n\n", array_column($written, 'body')), 'created_at' => Carbon::parse($written[0]['date']), 'updated_at' => $last]);
            $done['notes'] += count($written);
        }
    }
}
