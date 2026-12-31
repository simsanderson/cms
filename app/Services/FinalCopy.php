<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The last copy before an old site is switched off: everything its importers know how to bring,
 * in the order they depend on each other, adding only what is new. Words edited here are kept, and
 * what changed over there is listed for a person to look at. Nobody is written to.
 *
 * The folder holds final.json:
 *   {"site": "https://old.example", "since": "2030-01-31", "user": "admin", "number_field": "",
 *    "only": ["media", "pages", "members", "products", "orders", "events"],
 *    "tutor": {"export": "courses.zip", "plan": "plan.json"}, "history": "plan.json", "ticks": "ticks.json",
 *    "payments": "orders.csv", "timezone": "America/Chicago"}
 * "since" is the day of the first copy. "tutor", "history", "ticks" and "payments" are left out where
 * the old site has none. ticks.json is {"email": [old lesson numbers marked done]}.
 */
class FinalCopy
{
    public const PARTS = ['media', 'pages', 'posts', 'members', 'products', 'orders', 'events', 'questions'];

    public function __construct(private WordPressImport $old) {}

    /** @return array{counts: array<string, array<string, int>>, changed: list<string>, left_out: list<string>, left: list<string>} */
    public function run(string $folder, ?string $password = null): array
    {
        $plan = json_decode((string) @file_get_contents("$folder/final.json"), true);

        if (! is_array($plan) || empty($plan['since'])) {
            throw new RuntimeException(__('The plan file could not be read.'));
        }

        // Everything named is looked for before anything is brought.
        $files = array_filter([$plan['tutor']['export'] ?? null, $plan['tutor']['plan'] ?? null, $plan['ticks'] ?? null, $plan['payments'] ?? null, isset($plan['history']) ? 'plan.json' : null]);

        foreach ($files as $name) {
            if (! is_file("$folder/".basename($name))) {
                throw new RuntimeException(__('The export could not be read: :name', ['name' => basename($name)]));
            }
        }

        $this->old->from((string) ($plan['site'] ?? ''), $plan['user'] ?? null, $password);
        $this->old->since = CarbonImmutable::parse($plan['since'], 'UTC');
        $only = array_intersect(self::PARTS, $plan['only'] ?? []);
        $counts = [];

        if (array_intersect(['media', 'pages', 'posts'], $only)) {
            $counts['media'] = $this->old->media();
        }

        // Menus are never brought again: they would replace the ones arranged here.
        if (in_array('pages', $only, true)) {
            $counts['pages'] = $this->old->pages();
        }

        if (in_array('posts', $only, true)) {
            $counts['posts'] = $this->old->posts();
        }

        if (in_array('members', $only, true)) {
            $counts['members'] = (new MemberImport($this->old))->members(($plan['number_field'] ?? '') ?: null);
        }

        $store = new StoreImport($this->old);

        foreach (['products', 'orders', 'events'] as $part) {
            if (in_array($part, $only, true)) {
                $counts[$part] = $store->$part();
            }
        }

        if (isset($plan['tutor'])) {
            $tutor = json_decode((string) file_get_contents("$folder/".basename($plan['tutor']['plan'])), true);

            if (! is_array($tutor)) {
                throw new RuntimeException(__('The plan file could not be read.'));
            }

            $counts['courses'] = (new TutorImport($this->old))->run("$folder/".basename($plan['tutor']['export']), $tutor)['counts'];
        }

        // After the courses, so each question finds the one it was asked on.
        if (in_array('questions', $only, true)) {
            $counts['questions'] = (new QuestionImport($this->old))->questions();
        }

        if (isset($plan['payments'])) {
            $counts['payments'] = app(PaymentImport::class)->run("$folder/".basename($plan['payments']), $plan['timezone'] ?? 'UTC');
        }

        if (isset($plan['history'])) {
            $counts['history'] = app(HistoryImport::class)->run($folder);
        }

        if (isset($plan['ticks'])) {
            $counts['ticks'] = $this->ticks("$folder/".basename($plan['ticks']));
        }

        return [
            'counts' => $counts, 'changed' => array_values(array_unique($this->old->changed)),
            'left_out' => array_values(array_unique($this->old->leftOut)), 'left' => array_values(array_unique($this->old->left)),
        ];
    }

    /**
     * What each student had marked done: a lesson of a course, or a video of the library.
     *
     * @return array{lessons: int, videos: int, unknown: int}
     */
    private function ticks(string $path): array
    {
        $ticks = json_decode((string) file_get_contents($path), true);

        if (! is_array($ticks)) {
            throw new RuntimeException(__('The export could not be read: :name', ['name' => basename($path)]));
        }

        $done = ['lessons' => 0, 'videos' => 0, 'unknown' => 0];
        $users = User::pluck('id', 'email')->mapWithKeys(fn (int $id, string $email) => [mb_strtolower($email) => $id]);
        $lessons = DB::table('lessons')->pluck('id')->flip();
        $videos = DB::table('videos')->pluck('id')->flip();

        foreach ($ticks as $email => $old) {
            $user = $users[mb_strtolower(trim($email))] ?? null;

            foreach ($old as $number) {
                $lesson = ImportKeys::get('lesson', $number);
                $video = ImportKeys::get('video', $number);

                if ($user && ($lesson || $video) && ! ImportKeys::first('tick', "$user:$number")) {
                    // Brought before; one unticked here since stays unticked.
                } elseif ($user && $lesson && isset($lessons[$lesson])) {
                    $done['lessons'] += DB::table('lesson_progress')->insertOrIgnore(['user_id' => $user, 'lesson_id' => $lesson, 'finished_at' => now()]);
                } elseif ($user && $video && isset($videos[$video])) {
                    $done['videos'] += DB::table('video_watching')->insertOrIgnore(['user_id' => $user, 'video_id' => $video, 'watched' => true, 'updated_at' => now()]);
                } else {
                    $done['unknown']++;
                }
            }
        }

        return $done;
    }
}
