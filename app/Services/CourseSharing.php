<?php

namespace App\Services;

use App\Models\ConnectedSite;
use App\Models\Course;
use App\Models\Media;
use App\Models\Program;
use App\Models\Translation;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Sends a course, or a program with its courses, to a connected site, which keeps its own copy.
 * A new copy arrives as a draft. Sending again brings the words, lessons, work and files up to
 * date. What is that site's own stays: the address, whether it is published, its price and
 * terms, and every student's progress.
 */
class CourseSharing
{
    /** Answered when the copy was made but a file or picture did not arrive. */
    public const PARTLY = 207;

    /** Answered when it was made but the price is in other money, so none was set. */
    public const UNPRICED = 208;

    private bool $missing = false;

    public function __construct(private SiteConnector $connector, private ContentSharing $content, private ProductSharing $files) {}

    /** @return int what that site answered; 0 if it did not */
    public function send(ConnectedSite $site, Course|Program $what, array $sent = []): int
    {
        try {
            if ($what instanceof Course) {
                return $this->post($site, '/api/courses', $this->course($what));
            }

            $worst = 200;
            $sent[] = $what->id;

            // The program this one requires goes first, or the rule would be lost there.
            if ($what->requires_id && ! in_array($what->requires_id, $sent, true) && ($first = Program::find($what->requires_id))) {
                $worst = $this->send($site, $first, $sent);

                if ($worst < 200 || $worst >= 300) {
                    return $worst;
                }
            }

            // Its courses first, so it has something to hold there.
            foreach ($what->courses()->get() as $course) {
                $status = $this->post($site, '/api/courses', $this->course($course));

                if ($status < 200 || $status >= 300) {
                    return $status;
                }

                $worst = max($worst, $status);
            }

            $status = $this->post($site, '/api/programs', $this->program($what));

            return $status >= 200 && $status < 300 ? max($worst, $status) : $status;
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }

    private function post(ConnectedSite $site, string $path, array $data): int
    {
        $answer = $this->connector->to($site)->timeout(300)->post($path, $data);

        if (! $answer->successful()) {
            return $answer->status();
        }

        return $answer->json('missing') ? self::PARTLY : ($answer->json('unpriced') ? self::UNPRICED : 200);
    }

    /** What a course and a program have in common. */
    private function common(Course|Program $what): array
    {
        $image = $what->image_id ? Media::find($what->image_id) : null;

        return [
            'id' => $what->id, 'title' => $what->title, 'slug' => $what->slug, 'excerpt' => $what->excerpt,
            'body' => $this->content->fromHere($what->body), 'translations' => $this->translations($what),
            // Levels are each site's own, so there it is kept to anyone signed in.
            'members' => $what->audience !== 'all',
            'certificate' => $what->certificate, 'approval' => $what->approval, 'months' => $what->months,
            'price' => $what->price, 'currency' => Money::currency(),
            'keep_image' => $image?->disk === 'local',
            'image' => $image && $image->disk !== 'local' ? ['url' => $image->url, 'alt' => $image->alt] : null,
        ];
    }

    private function translations(Model $record): array
    {
        return collect($record->translations ?? [])->map(fn (array $one) => array_merge($one, isset($one['body']) ? ['body' => $this->content->fromHere($one['body'])] : []))->all();
    }

    /** A file of a lesson is fetched by an address that works for an hour. */
    private function file(?Media $media): ?array
    {
        return $media ? [
            'path' => URL::temporarySignedRoute('shared.file', now()->addHour(), ['media' => $media->id], absolute: false),
            'key' => $media->name, 'name' => ($media->title ?: $media->name).'.'.$media->ext,
        ] : null;
    }

    private function course(Course $course): array
    {
        $works = $course->works()->get();
        // Test questions are the site's own wording, translated on their own.
        $asked = $works->flatMap(fn ($work) => collect($work->questions ?? [])->flatMap(fn (array $one) => [$one['q'], ...($one['options'] ?? [])]))->filter()->unique();
        $wording = [];

        foreach (Translation::whereIn('key_hash', $asked->map(fn (string $text) => sha1($text))->all())->where('locale', '!=', 'en')->get() as $one) {
            $wording[$one->locale][$one->key] = $one->value;
        }

        return $this->common($course) + [
            'in_order' => $course->in_order, 'opens_after_days' => $course->opens_after_days, 'category' => $course->category,
            'lessons' => $course->lessons()->get()->map(fn ($lesson) => [
                'id' => $lesson->id, 'title' => $lesson->title, 'part' => $lesson->part, 'body' => $this->content->fromHere($lesson->body), 'video_url' => $lesson->video_url,
                'published' => $lesson->published, 'position' => $lesson->position, 'minutes' => $lesson->minutes, 'translations' => $this->translations($lesson),
                'video' => $this->file($lesson->video), 'audio' => $this->file($lesson->audio),
                'documents' => $lesson->documents()->map(fn (Media $media) => $this->file($media))->all(),
            ])->all(),
            'works' => $works->map(fn ($work) => [
                'id' => $work->id, 'lesson' => $work->lesson_id, 'kind' => $work->kind, 'title' => $work->title, 'body' => $this->content->fromHere($work->body),
                'questions' => $work->questions, 'pass_mark' => $work->pass_mark, 'attempts' => $work->attempts,
                'published' => $work->published, 'position' => $work->position, 'translations' => $this->translations($work),
            ])->all(),
            'wording' => $wording,
        ];
    }

    private function program(Program $program): array
    {
        return $this->common($program) + [
            'payments' => $program->payments, 'payment_amount' => $program->payment_amount,
            'courses' => $program->courses()->pluck('courses.id')->all(), 'requires' => $program->requires_id,
        ];
    }

    /**
     * The copy, found or begun, with its words brought up to date but not yet saved.
     *
     * @return array{0: Course|Program, 1: bool} it, and whether its price could not be set
     */
    private function copy(string $model, ConnectedSite $from, array $data): array
    {
        $record = $model::where('source_site_id', $from->id)->where('source_id', $data['id'])->first();
        $unpriced = false;

        if (! $record) {
            $slug = $free = $data['slug'];

            for ($i = 2; $model::where('slug', $free)->exists(); $i++) {
                $free = "$slug-$i";
            }

            // Terms come with a new copy and are that site's own from then on. A figure in another money says nothing here.
            $same = ($data['currency'] ?? null) === Money::currency();
            $unpriced = ! $same && isset($data['price']);
            $record = new $model;
            $record->forceFill([
                'source_site_id' => $from->id, 'source_id' => $data['id'], 'slug' => $free, 'published' => false,
                'audience' => empty($data['members']) ? 'all' : 'members',
                'price' => $same ? $data['price'] ?? null : null, 'months' => $data['months'] ?? null,
                'approval' => (bool) ($data['approval'] ?? false) && $same, 'certificate' => (bool) ($data['certificate'] ?? false),
            ] + ($model === Program::class ? ['payments' => $same ? $data['payments'] ?? null : null, 'payment_amount' => $same ? $data['payment_amount'] ?? null : null] : []));
        } elseif (! empty($data['members']) && $record->audience === 'all') {
            // Only ever tightened.
            $record->audience = 'members';
        }

        $record->forceFill([
            'title' => $data['title'], 'excerpt' => $data['excerpt'] ?? null, 'body' => $this->words($from, $data['body'] ?? null),
            'translations' => $this->theirs($from, $data['translations'] ?? []),
        ]);

        if (empty($data['keep_image'])) {
            $image = $data['image'] ?? null;
            $brought = $image ? $this->content->bring($from, $image['url'], $image['alt'] ?? null)?->id : null;
            $this->missing = $this->missing || ($image && ! $brought);
            $record->image_id = $image ? ($brought ?? $record->image_id) : null;
        }

        return [$record, $unpriced];
    }

    private function words(ConnectedSite $from, ?string $body): ?string
    {
        return $body === null ? null : $this->content->bringFiles($from, $body);
    }

    private function theirs(ConnectedSite $from, array $translations): ?array
    {
        return collect(array_intersect_key($translations, Languages::AVAILABLE))->map(function (array $one) use ($from) {
            $one = array_filter(array_intersect_key($one, array_flip(Course::TRANSLATED)), 'is_string');

            return isset($one['body']) ? ['body' => $this->content->bringFiles($from, $one['body'])] + $one : $one;
        })->filter()->all() ?: null;
    }

    private function bring(ConnectedSite $from, ?array $file): ?int
    {
        $id = $file ? $this->files->bringFile($from, $file) : null;
        $this->missing = $this->missing || ($file && ! $id);

        return $id;
    }

    /** @return array{id: int, missing: bool, unpriced: bool} */
    public function receiveCourse(ConnectedSite $from, array $data): array
    {
        $this->missing = false;
        [$course, $unpriced] = $this->copy(Course::class, $from, $data);
        $course->in_order = (bool) ($data['in_order'] ?? false);
        $course->opens_after_days = (int) ($data['opens_after_days'] ?? 0) ?: null;
        $course->category = is_string($data['category'] ?? null) ? mb_substr($data['category'], 0, 100) : null;

        // Files are fetched before anything is written, so the database is not held while they come.
        $lessons = collect($data['lessons'] ?? [])->map(fn (array $one) => $one + [
            'video_here' => $this->bring($from, $one['video'] ?? null), 'audio_here' => $this->bring($from, $one['audio'] ?? null),
            'files_here' => array_values(array_filter(array_map(fn (array $file) => $this->bring($from, $file), $one['documents'] ?? []))),
            'body_here' => $this->words($from, $one['body'] ?? null), 'translations_here' => $this->theirs($from, $one['translations'] ?? []),
        ]);
        $works = collect($data['works'] ?? [])->map(fn (array $one) => $one + [
            'body_here' => $this->words($from, $one['body'] ?? null), 'translations_here' => $this->theirs($from, $one['translations'] ?? []),
        ]);

        DB::transaction(function () use ($course, $lessons, $works) {
            $course->save();
            $ids = [];

            foreach ($lessons as $one) {
                $lesson = $course->lessons()->where('source_id', $one['id'])->first() ?? $course->lessons()->make()->forceFill(['source_id' => $one['id']]);
                $lesson->forceFill([
                    'title' => $one['title'], 'part' => is_string($one['part'] ?? null) ? mb_substr($one['part'], 0, 200) : null, 'body' => $one['body_here'], 'video_url' => $one['video_url'] ?? null, 'published' => (bool) $one['published'],
                    'position' => $one['position'], 'minutes' => isset($one['minutes']) ? min(6000, max(0, (int) $one['minutes'])) ?: null : null, 'translations' => $one['translations_here'],
                    // A file that did not come leaves the one already here.
                    'video_id' => empty($one['video']) ? null : $one['video_here'] ?? $lesson->video_id,
                    'audio_id' => empty($one['audio']) ? null : $one['audio_here'] ?? $lesson->audio_id,
                    'files' => count($one['files_here']) < count($one['documents'] ?? []) ? array_values(array_unique([...$one['files_here'], ...($lesson->files ?? [])])) : $one['files_here'],
                ])->save();
                $lesson->keepFiles(app(FileAccess::class));
                $ids[$one['id']] = $lesson->id;
            }

            // One no longer sent is taken off show, not deleted: students' progress is on it.
            $course->lessons()->whereNotNull('source_id')->whereNotIn('source_id', array_keys($ids))->update(['published' => false]);
            $kept = [];

            foreach ($works as $one) {
                $work = $course->works()->where('source_id', $one['id'])->first() ?? $course->works()->make()->forceFill(['source_id' => $one['id']]);
                $work->forceFill([
                    'lesson_id' => $ids[$one['lesson'] ?? 0] ?? null, 'kind' => $one['kind'], 'title' => $one['title'], 'body' => $one['body_here'],
                    'questions' => isset($one['questions']) ? array_map(fn (array $asked) => array_intersect_key($asked, array_flip(['id', 'q', 'type', 'options', 'right', 'answers'])) + ['options' => [], 'right' => [], 'answers' => []], array_values($one['questions'])) : null, 'pass_mark' => $one['pass_mark'], 'attempts' => $one['attempts'] ?? null,
                    'published' => (bool) $one['published'], 'position' => $one['position'], 'translations' => $one['translations_here'],
                ])->save();
                $kept[] = $one['id'];
            }

            $course->works()->whereNotNull('source_id')->whereNotIn('source_id', $kept)->update(['published' => false]);
        });

        // Only the words of the questions that came with it: a sender may not reword the rest of this site.
        $asked = collect($data['works'] ?? [])->flatMap(fn (array $one) => collect($one['questions'] ?? [])->flatMap(fn (array $q) => [$q['q'] ?? '', ...($q['options'] ?? [])]))->flip();

        $ours = json_decode((string) file_get_contents(lang_path('es.json')), true) ?? [];

        foreach (array_intersect_key($data['wording'] ?? [], Languages::AVAILABLE) as $code => $words) {
            foreach (array_intersect_key($words, $asked->all()) as $english => $value) {
                // Wording this site already has for the same string stays.
                if (is_string($value) && ! isset($ours[$english]) && ! Translation::where(['locale' => $code, 'key_hash' => sha1((string) $english)])->exists()) {
                    Translation::put($code, (string) $english, $value, (string) $english);
                }
            }
        }

        return ['id' => $course->id, 'missing' => $this->missing, 'unpriced' => $unpriced];
    }

    /** @return array{id: int, missing: bool, unpriced: bool} */
    public function receiveProgram(ConnectedSite $from, array $data): array
    {
        $this->missing = false;
        [$program, $unpriced] = $this->copy(Program::class, $from, $data);
        $program->requires_id = isset($data['requires']) ? Program::where('source_site_id', $from->id)->where('source_id', $data['requires'])->value('id') ?? $program->requires_id : null;
        $program->save();

        $sent = Course::where('source_site_id', $from->id)->whereIn('source_id', $data['courses'] ?? [])->pluck('id', 'source_id');
        $order = collect($data['courses'] ?? [])->map(fn ($id) => $sent->get($id))->filter()->values();
        // Courses this site added itself stay, after the ones sent.
        $own = $program->courses()->where(fn ($query) => $query->whereNull('courses.source_site_id')->orWhere('courses.source_site_id', '!=', $from->id))->pluck('courses.id');
        $program->courses()->sync($order->merge($own)->unique()->values()->mapWithKeys(fn (int $id, int $position) => [$id => ['position' => $position]])->all());

        return ['id' => $program->id, 'missing' => $this->missing, 'unpriced' => $unpriced];
    }
}
