<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseQuestion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Brings the questions students asked on Tutor LMS courses, with their answers. It only reads
 * there, adds each once, and tells nobody.
 */
class QuestionImport
{
    public function __construct(private WordPressImport $old) {}

    /** @return array{added: int, had: int} */
    public function questions(): array
    {
        $added = $had = 0;
        $theirs = collect($this->old->all('wp/v2/courses?_fields=id,slug,title'))->keyBy('id');
        // Tutor marks its comments with a word of its own, not WordPress's number.
        $said = collect($this->old->all('wp/v2/comments?type=tutor_q_and_a&status=approved&context=edit&order=asc'))->keyBy('id');
        $users = User::all()->keyBy(fn (User $user) => mb_strtolower($user->email));

        // Questions before the answers under them.
        foreach ($said->sortBy(fn (array $one) => [$one['parent'] ? 1 : 0, $one['date_gmt'], $one['id']]) as $one) {
            if (ImportKeys::get('question', $one['id'])) {
                $had++;

                continue;
            }

            $top = $one;

            for ($up = 0; $top['parent'] && isset($said[$top['parent']]) && $up < 20; $up++) {
                $top = $said[$top['parent']];
            }

            $root = $top['id'] === $one['id'] ? null : CourseQuestion::find(ImportKeys::get('question', $top['id']) ?? 0);
            $course = $root ? $root->course : $this->course($theirs->get($one['post']), $one['post']);
            $body = trim(html_entity_decode(strip_tags(preg_replace('#<br\s*/?>|</p>#i', "\n", (string) ($one['content']['raw'] ?? $one['content']['rendered'] ?? ''))), ENT_QUOTES | ENT_HTML5));

            // An answer whose question is gone, or a course that did not come.
            if (! $course || $body === '' || ($one['parent'] && ! $root)) {
                $this->old->left[] = __('A question or answer of :date', ['date' => substr($one['date_gmt'], 0, 10)]);

                continue;
            }

            $user = $users->get(mb_strtolower(trim($one['author_email'] ?? '')));
            $staff = $root !== null && ($user ? Gate::forUser($user)->allows('mark') || $user->id !== $root->user_id : true);
            $at = CarbonImmutable::parse($one['date_gmt'], 'UTC')->setTimezone(config('app.timezone'));

            $new = new CourseQuestion;
            $new->timestamps = false;
            $new->forceFill([
                'course_id' => $course->id, 'lesson_id' => $root?->lesson_id, 'user_id' => $user?->id, 'parent_id' => $root?->id,
                'name' => Str::limit($this->old->words($one['author_name'] ?? '') ?: ($user->name ?? '—'), 145, ''),
                'body' => $body, 'staff' => $staff, 'created_at' => $at, 'updated_at' => $at,
            ])->save();
            // Whoever wrote last says whether it still waits.
            $root?->forceFill(['answered_at' => $staff ? $at : null])->save();
            ImportKeys::put('question', $one['id'], $new->id);
            $added++;
        }

        return compact('added', 'had');
    }

    private function course(?array $theirs, int $old): ?Course
    {
        $known = ImportKeys::get('course', $old);

        if ($known) {
            return Course::find($known);
        }

        return $theirs ? Course::where('slug', Str::slug($theirs['slug']))->first()
            ?? Course::where('title', Str::limit($this->old->words($theirs['title']['rendered']), 200, ''))->first() : null;
    }
}
