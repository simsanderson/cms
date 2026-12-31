<?php

namespace App\Services;

use App\Support\Told;
use App\Support\OwnStudents;
use App\Models\Submission;
use App\Models\User;
use App\Models\Work;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** Marks what can be marked by itself, and tells whoever has to know. */
class Coursework
{
    public function __construct(private Notifier $notifier) {}

    /**
     * @param  array<string, mixed>  $given  question id => what was answered
     * @return array{answers: list<array<string, mixed>>, status: string, score: ?int}
     */
    public function mark(Work $test, array $given): array
    {
        $plain = fn (string $text) => Str::lower(Str::squish($text));
        $answers = [];

        foreach ($test->questions ?? [] as $question) {
            $answer = $given[$question['id']] ?? null;
            $ok = match ($question['type']) {
                'one', 'many' => collect((array) $answer)->map(fn ($one) => (int) $one)->sort()->values()->all() === collect($question['right'])->sort()->values()->all(),
                'text' => in_array($plain((string) $answer), array_map($plain, $question['answers']), true),
                default => null,
            };
            $answers[] = $question + ['given' => $answer, 'ok' => $ok];
        }

        // Anything written has to be read by someone before there is a result.
        if (in_array(null, array_column($answers, 'ok'), true)) {
            return ['answers' => $answers, 'status' => 'waiting', 'score' => null];
        }

        $score = (int) floor(count(array_filter(array_column($answers, 'ok'))) * 100 / max(1, count($answers)));

        return ['answers' => $answers, 'status' => $score >= $test->pass_mark ? 'passed' : 'redo', 'score' => $score];
    }

    /** Those the course names; if it names nobody who still may mark, everyone who may. */
    public function tellMarkers(Submission $submission): void
    {
        $course = $submission->work->course;
        // Only those who can open it are told.
        $may = fn (User $user) => Gate::forUser($user)->allows('mark') && (OwnStudents::for($user)?->has($course->id, $submission->user_id) ?? true);
        $chosen = User::whereIn('id', $course->markers ?? [])->get()->filter($may);

        $addresses = [];

        if ($chosen->isEmpty()) {
            [$chosen, $addresses] = Told::who('marking', User::where('role', '!=', 'member')->get()->filter($may));
        }

        $this->notifier->send(
            $chosen,
            fn () => __('Work to grade'),
            fn () => __(':name handed in “:work” in :course.', ['name' => $submission->user->name, 'work' => $submission->work->title, 'course' => $course->title]),
            url('/admin/marking/'.$submission->id), $addresses, 'marking'
        );
    }

    /** @return array<string> what did not go out */
    public function tellStudent(Submission $submission): array
    {
        $work = $submission->work;

        return $this->notifier->send(
            [$submission->user],
            fn () => __('Your work has been graded'),
            fn () => trim(__('“:work”: :result', ['work' => $work->shown('title'), 'result' => $submission->statusLabel()])."\n".$submission->comment),
            url('/courses/'.$work->course->slug.'/work/'.$work->id), kind: 'marked'
        );
    }
}
