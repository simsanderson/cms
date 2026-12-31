<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Application;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\MemberLevel;
use App\Models\Program;
use App\Models\ProgramStudent;
use App\Models\Setting;
use App\Models\Submission;
use App\Models\User;
use App\Models\Video;
use App\Models\Work;
use App\Support\Money;
use App\Support\VideoLink;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Brings courses over from Tutor LMS, from the file its own export makes. A plan file says which
 * course categories make up each program and which old membership levels stand for what, and
 * lists the accounts. Nobody is sent anything, and nothing here awards a certificate.
 */
class TutorImport
{
    /** @var array<string, int> */
    private array $counts = ['courses' => 0, 'lessons' => 0, 'works' => 0, 'videos' => 0, 'programs' => 0, 'students' => 0, 'enrollments' => 0, 'finished' => 0, 'handed' => 0, 'applications' => 0];

    /** @var array<int, int> old account => ours */
    private array $users = [];

    /** @var array<int, Work> old assignment or quiz => ours */
    private array $works = [];

    /** @var array<int, array<string, mixed>> old assignment or quiz => its old settings */
    private array $settings = [];

    /** @var array<string, true> the places held over there, as this run found them */
    private array $seen = [];

    public function __construct(private WordPressImport $old) {}

    /** @return array{counts: array<string, int>, left: list<string>} */
    public function run(string $zip, array $plan): array
    {
        if (! $this->old->since) {
            $this->old->from((string) ($plan['site'] ?? ''));
        }

        $courses = $this->read($zip);

        Model::withoutEvents(function () use ($courses, $plan) {
            foreach ($plan['people'] ?? [] as $person) {
                $this->person($person);
            }

            $made = $this->courses($courses, (string) ($plan['library_category'] ?? ''));
            $programs = $this->programs($plan, $courses, $made);
            $this->plans($plan, $programs);

            foreach ($made['all'] as $old => $course) {
                $this->students($course, $courses[$old]['files']);
            }

            $this->finishPrograms($programs);
            $this->gone();
        });

        // A watching set holds the same videos the lessons do: keep them in one place.
        Video::linkLessons();

        // Brought without the usual events, so their words for searching are written now.
        foreach ([Course::class, Program::class] as $model) {
            $model::whereNull('search_text')->orWhere('search_text', '')->get()->each->save();
        }

        return ['counts' => $this->counts, 'left' => array_values(array_unique($this->old->left))];
    }

    /** @return array<int, array{course: array<string, mixed>, files: array<string, list<array<string, mixed>>>}> */
    private function read(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException(__('That export file could not be opened.'));
        }

        $courses = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (! preg_match('~^courses/(\d+)/(\w+)\.json$~', (string) $zip->getNameIndex($i), $found)) {
                continue;
            }

            $data = array_column(json_decode((string) $zip->getFromIndex($i), true)['data'] ?? [], 'data');
            $id = (int) $found[1];

            if (ctype_digit($found[2])) {
                $courses[$id]['course'] = $data[0]['course'] ?? [];
            } else {
                $courses[$id]['files'][$found[2]] = $data;
            }
        }

        $zip->close();

        return array_map(fn (array $one) => $one + ['files' => []], array_filter($courses, fn (array $one) => ! empty($one['course'])));
    }

    private function meta(array $item, string $key): mixed
    {
        return $item['meta'][$key][0] ?? null;
    }

    private function words(string $text): string
    {
        return $this->old->words($text);
    }

    /** The old editor left blank lines between paragraphs and no tags. */
    private function body(string $html): ?string
    {
        if (trim($html) !== '' && ! preg_match('~<(p|div|h\d|ul|ol|table|!--)\b~i', $html)) {
            $html = collect(preg_split('~\R\s*\R~', trim($html)))->map(fn (string $part) => '<p>'.nl2br($part, false).'</p>')->implode("\n");
        }

        return trim($this->old->tidy($html)) ?: null;
    }

    private function slug(string $model, string $wanted): string
    {
        $slug = $base = Str::limit(Str::slug($wanted) ?: 'item', 180, '');

        for ($n = 2; $model::where('slug', $slug)->exists(); $n++) {
            $slug = "$base-$n";
        }

        return $slug;
    }

    private function categories(array $course): array
    {
        return array_map(fn (array $one) => $this->words($one['name'] ?? ''), $course['taxonomies']['categories'] ?? []);
    }

    /** @return list<array{0: string, 1: array<string, mixed>}> each lesson, test and assignment in order, with its part's name */
    private function items(array $course): array
    {
        $order = fn (array $list) => collect($list)->sortBy(fn (array $one) => (int) ($one['menu_order'] ?? 0))->values();
        $parts = $order($course['contents'] ?? []);

        return $parts->flatMap(fn (array $part) => $order($part['children'] ?? [])
            ->map(fn (array $item) => [$parts->count() > 1 ? $this->words($part['post_title'] ?? '') : '', $item]))->all();
    }

    /** Work has no heading of its own here, so it carries the part in its name; a lesson sits under it. */
    private function title(string $part, array $item): string
    {
        $title = $this->words($item['post_title'] ?? '');

        return Str::limit($part !== '' && ! str_contains(mb_strtolower($title), mb_strtolower($part)) ? "$part: $title" : $title, 195, '');
    }

    /** @return array{all: array<int, Course>, new: array<int, Course>} old course => the one here, and those made now */
    private function courses(array $courses, string $library): array
    {
        $all = $made = [];

        foreach ($courses as $old => ['course' => $course]) {
            $categories = $this->categories($course);
            $title = Str::limit($this->words($course['post_title'] ?? ''), 200, '');
            $published = ($course['post_status'] ?? '') === 'publish';

            // A set only for watching belongs in the video library, not among the courses.
            if ($library !== '' && in_array($library, $categories, true)) {
                $this->videos($course, trim(preg_replace('~\s*[-–—:]\s*'.preg_quote($library, '~').'\s*$~iu', '', $title)), $published);

                continue;
            }

            $known = ImportKeys::get('course', $old);
            $there = $known ? Course::find($known) : (Course::where('slug', Str::slug($course['post_name'] ?? $title))->first()
                ?? Course::where('title', $title)->where('slug', 'like', Str::slug($course['post_name'] ?? $title).'%')->first());

            if (! $there && ($known || $this->old->older($course['post_date_gmt'] ?? null))) {
                $this->old->leftOut[] = $title;

                continue;
            }

            // Its words may have been worked on here; only what is not yet in it is added.
            if ($there) {
                ImportKeys::put('course', $old, $there->id);
                $this->old->noteChange($course['post_modified_gmt'] ?? null, $there->title);
                $all[$old] = $there;
                $this->contents($there, $course);

                continue;
            }

            $settings = $this->meta($course, '_tutor_course_settings') ?: [];
            // Lessons held for some days after joining: the longest wait among them holds the course.
            $days = ! empty($settings['enable_content_drip']) && ($settings['content_drip_type'] ?? '') === 'specific_days'
                ? (int) collect($this->items($course))->max(fn (array $pair) => (int) (($this->meta($pair[1], '_content_drip_settings') ?: [])['after_xdays_of_enroll'] ?? 0))
                : 0;
            $new = Course::create([
                'title' => $title, 'slug' => $this->slug(Course::class, $course['post_name'] ?? $title),
                'excerpt' => Str::limit($this->words($course['post_excerpt'] ?? ''), 495, '') ?: null,
                'body' => $this->body((string) ($course['post_content'] ?? '')),
                'image_id' => empty($course['thumbnail_url']) ? null : $this->old->picture((string) $course['thumbnail_url'], $title, null),
                'category' => Str::limit($categories[0] ?? '', 95, '') ?: null, 'audience' => 'members', 'published' => $published,
                'in_order' => ! empty($settings['enable_content_drip']) && in_array($settings['content_drip_type'] ?? '', ['after_finishing_prerequisites', 'unlock_sequentially'], true),
                'opens_after_days' => $days ?: null,
            ]);
            ImportKeys::put('course', $old, $new->id);
            $all[$old] = $made[$old] = $new;
            $this->counts['courses']++;
            $this->contents($new, $course);
        }

        return ['all' => $all, 'new' => $made];
    }

    private function contents(Course $course, array $from): void
    {
        $position = 0;
        $lesson = null;
        // What is in it already and not yet tied to anything over there, by name.
        $free = [
            'lesson' => $this->untied('lesson', $course->lessons()->get()),
            'work' => $this->untied('work', $course->works()->get()),
        ];

        foreach ($this->items($from) as [$part, $item]) {
            $position++;
            $type = $item['post_type'] ?? '';
            $kind = $type === 'lesson' ? 'lesson' : 'work';
            $title = $this->title($part, $item);
            $old = (int) $item['ID'];
            $known = ImportKeys::get($kind, $old);
            $there = $known ? ($kind === 'lesson' ? Lesson::find($known) : Work::find($known)) : null;

            if (! $known && ! empty($free[$kind][$title])) {
                $there = array_shift($free[$kind][$title]);
                ImportKeys::put($kind, $old, $there->id);
            }

            if ($there) {
                // Brought before parts had a place of their own: the name it was given then is taken apart.
                if ($kind === 'lesson' && $part !== '' && $there->part === null) {
                    $there->forceFill(['part' => Str::limit($part, 195, ''), 'title' => $there->title === $title ? Str::limit($this->words($item['post_title'] ?? ''), 195, '') : $there->title])->save();
                }

                $this->old->noteChange($item['post_modified_gmt'] ?? null, "$course->title: $title");
                $kind === 'lesson' ? $lesson = $there : $this->works[$old] = $there;
                $kind === 'work' && $this->settings[$old] = ($type === 'tutor_quiz' ? $this->meta($item, 'tutor_quiz_option') : $this->meta($item, 'assignment_option')) ?: [];

                continue;
            }

            // Deleted here since it was brought, or left out from the start.
            if ($known || (! $course->wasRecentlyCreated && $this->old->older($item['post_date_gmt'] ?? null))) {
                $this->old->leftOut[] = "$course->title: $title";

                continue;
            }

            if ($kind === 'lesson') {
                $lesson = $this->lesson($course, $part, $item, $position);
                ImportKeys::put('lesson', $old, $lesson->id);

                continue;
            }

            $test = $type === 'tutor_quiz';
            $option = ($test ? $this->meta($item, 'tutor_quiz_option') : $this->meta($item, 'assignment_option')) ?: [];
            $questions = $test ? $this->questions($item['question_answer'] ?? []) : null;
            $total = (float) ($option['total_mark'] ?? 0);

            $work = $course->works()->create([
                'kind' => $test ? 'test' : 'assignment', 'title' => $this->title($part, $item), 'position' => $position,
                'lesson_id' => $lesson?->id, 'body' => $this->body((string) ($item['post_content'] ?? '')), 'questions' => $questions,
                'pass_mark' => (int) round($test ? (float) ($option['passing_grade'] ?? 80) : ($total > 0 ? ((float) ($option['pass_mark'] ?? 0)) * 100 / $total : 70)),
                'attempts' => $test && ! empty($option['limit_attempts_allowed']) ? max(1, (int) ($option['attempts_allowed'] ?? 1)) : null,
                'published' => ($item['post_status'] ?? '') === 'publish' && (! $test || $questions !== []),
            ]);
            ImportKeys::put('work', $old, $work->id);
            $this->works[$old] = $work;
            $this->settings[$old] = $option;
            $this->counts['works']++;
        }
    }

    /** @return array<string, list<Model>> those not yet known to be any old thing, by title */
    private function untied(string $kind, \Illuminate\Support\Collection $rows): array
    {
        $tied = DB::table('import_keys')->where('kind', $kind)->whereIn('new_id', $rows->pluck('id'))->pluck('new_id')->flip();

        return $rows->reject(fn (Model $row) => isset($tied[$row->id]))->groupBy('title')->map->all()->all();
    }

    private function lesson(Course $course, string $part, array $item, int $position): Lesson
    {
        $title = Str::limit($this->words($item['post_title'] ?? ''), 195, '');
        $video = $this->meta($item, '_video') ?: [];
        $source = $video['source'] ?? '';
        $address = (string) ($video['source_'.$source] ?? '');
        $link = VideoLink::embed($address) ? $address : null;
        $runtime = $video['runtime'] ?? [];
        $minutes = (int) ($runtime['hours'] ?? 0) * 60 + (int) ($runtime['minutes'] ?? 0) + ((int) ($runtime['seconds'] ?? 0) > 0 ? 1 : 0);
        $files = array_values(array_filter(array_map(fn (string $file) => $this->old->picture($file, pathinfo((string) parse_url($file, PHP_URL_PATH), PATHINFO_FILENAME), null), $item['attachment_links'] ?? [])));

        $lesson = $course->lessons()->create([
            'title' => $title, 'part' => Str::limit($part, 195, '') ?: null, 'position' => $position, 'body' => $this->body((string) ($item['post_content'] ?? '')),
            'video_url' => $link, 'video_id' => $link || $address === '' ? null : $this->old->picture($address, $title, null),
            'files' => $files, 'minutes' => $minutes ?: null, 'published' => ($item['post_status'] ?? '') === 'publish',
        ]);
        $lesson->keepFiles(app(FileAccess::class));
        $this->counts['lessons']++;

        return $lesson;
    }

    private function videos(array $course, string $topic, bool $published): void
    {
        foreach ($this->items($course) as [, $item]) {
            $video = $this->meta($item, '_video') ?: [];
            $address = (string) ($video['source_'.($video['source'] ?? '')] ?? '');
            $title = Str::limit($topic.': '.$this->words($item['post_title'] ?? ''), 195, '');

            if (($item['post_type'] ?? '') !== 'lesson' || ! VideoLink::embed($address) || ImportKeys::get('video', $item['ID'])) {
                continue;
            }

            if ($there = Video::where('title', $title)->orWhere('video_url', $address)->first()) {
                ImportKeys::put('video', $item['ID'], $there->id);

                continue;
            }

            if ($this->old->older($item['post_date_gmt'] ?? null)) {
                $this->old->leftOut[] = $title;

                continue;
            }

            $video = Video::create([
                'title' => $title, 'slug' => $this->slug(Video::class, $title), 'topic' => Str::limit($topic, 115, ''),
                'body' => Str::limit($this->words($item['post_content'] ?? ''), 2000, '') ?: null,
                'video_url' => $address, 'published' => $published,
            ]);
            $video->forceFill(['search_text' => mb_strtolower("$title $topic")])->save();
            ImportKeys::put('video', $item['ID'], $video->id);
            $this->counts['videos']++;
        }
    }

    /** @return list<array<string, mixed>> each question as a test here keeps it */
    private function questions(array $from): array
    {
        return array_map(function (array $one) {
            $question = $one['question'];
            $answers = collect($one['answers'] ?? [])->sortBy(fn (array $answer) => (int) ($answer['answer_order'] ?? 0))->values();
            $type = $question['question_type'] ?? '';
            $text = trim($this->words($question['question_title'] ?? '').' '.$this->words($question['question_description'] ?? ''));
            $kept = ['id' => 'q'.$question['question_id'], 'q' => Str::limit($text, 995, ''), 'type' => 'written', 'options' => [], 'right' => [], 'answers' => []];
            $right = $answers->keys()->filter(fn (int $at) => (int) ($answers[$at]['is_correct'] ?? 0) === 1)->values()->all();

            if (in_array($type, ['multiple_choice', 'single_choice', 'true_false'], true) && $answers->count() > 1 && $right !== []) {
                $kept['type'] = count($right) > 1 ? 'many' : 'one';
                $kept['options'] = $answers->map(fn (array $answer) => Str::limit($this->words($answer['answer_title'] ?? ''), 495, ''))->all();
                $kept['right'] = $right;
                $kept['old'] = $answers->map(fn (array $answer) => (int) $answer['answer_id'])->all();
            }

            return $kept;
        }, $from);
    }

    /** @return array<int, array{program: Program, plan: array<string, mixed>}> by the old level */
    private function programs(array $plan, array $courses, array $made): array
    {
        $programs = [];
        $held = [];

        foreach ($plan['programs'] ?? [] as $one) {
            $known = ImportKeys::get('program', $one['level']);
            $program = $known ? Program::find($known) : Program::firstWhere('title', $one['title']);
            $new = ! $program;

            if ($new && $known) {
                continue;
            }

            if ($new) {
                $program = Program::create([
                    'title' => $one['title'], 'slug' => $this->slug(Program::class, $one['title']), 'audience' => 'members', 'published' => true,
                    'price' => isset($one['price']) ? Money::keep((string) $one['price']) : null,
                    'payments' => $one['payments'] ?? null,
                    'payment_amount' => isset($one['payment_amount']) ? Money::keep((string) $one['payment_amount']) : null,
                    'library' => ! empty($one['library']), 'library_months' => ! empty($one['library']) ? 0 : null,
                ]);
                $this->counts['programs']++;
            }

            ImportKeys::put('program', $one['level'], $program->id);
            // A program that was here keeps the courses arranged in it; only new ones join.
            $mine = collect($new ? $made['all'] : $made['new'])->filter(fn (Course $course, int $old) => in_array($one['category'] ?? '', $this->categories($courses[$old]['course']), true)
                || in_array($this->words($courses[$old]['course']['post_title']), $one['courses'] ?? [], true))->sortBy('title')->values();
            $after = $new ? 0 : $program->courses()->count();
            $program->courses()->syncWithoutDetaching($mine->mapWithKeys(fn (Course $course, int $at) => [$course->id => ['position' => $after + $at]])->all());
            $held = array_merge($held, $mine->pluck('id')->all());
            $programs[(int) $one['level']] = ['program' => $program, 'plan' => $one];
        }

        // A course in no program would be open to every member. It waits for staff to let someone in.
        foreach ($made['new'] as $course) {
            if (! in_array($course->id, $held, true)) {
                $course->forceFill(['price' => 0, 'approval' => true])->save();
            }
        }

        return $programs;
    }

    private function person(array $person): void
    {
        $email = mb_strtolower(trim($person['email'] ?? ''));

        $admin = in_array('administrator', $person['roles'] ?? [], true);

        if ($email === '' || (! $admin && array_intersect($person['roles'] ?? [], ['editor', 'shop_manager', 'tutor_instructor']))) {
            return;
        }

        $known = ImportKeys::get('person', $person['id']);
        $user = $known ? User::find($known) : User::where('email', $email)->first();

        // Closed here since they were brought.
        if ($known && ! $user) {
            return;
        }

        if (! $known) {
            $user?->claimFromImport();
        }

        // Administrators there are administrators here, the first time; what is set here then stays.
        if (! $known && $admin && $user?->role === Role::Member) {
            $user->forceFill(['role' => Role::Admin, 'pending' => null])->save();
        }

        if (! $user) {
            // A date, or one given both ways, of which the one in universal time is taken.
            $when = $person['registered'] ?? null;
            $made = CarbonImmutable::parse((is_array($when) ? ($when['gmt'] ?? null) : $when) ?: 'now', 'UTC');
            $user = new User;
            $user->timestamps = false;
            $user->forceFill([
                'name' => Str::limit($this->words($person['name'] ?? '') ?: $email, 250, ''), 'email' => $email, 'password' => Str::random(40),
                'role' => $admin ? Role::Admin : Role::Member, 'email_verified_at' => $made, 'created_at' => $made, 'updated_at' => $made,
            ])->save();
            $this->counts['students']++;
        }

        ImportKeys::put('person', $person['id'], $user->id);
        $this->users[(int) $person['id']] = $user->id;
    }

    private function enroll(array $what, ?CarbonImmutable $ends = null): void
    {
        $key = implode(':', array_map(fn (string $column, int $id) => "$column=$id", array_keys($what), $what));
        $this->seen[$key] = true;
        // One ended here stays ended.
        $row = Enrollment::where($what)->orderByRaw('ended_at is null desc')->first();

        if (! $row) {
            $row = Enrollment::create($what + ['ends_at' => $ends]);
            $this->counts['enrollments']++;
        } elseif (! $row->ended_at && $ends && $row->ends_at && $ends->greaterThan($row->ends_at)) {
            // Paid for again over there.
            $row->update(['ends_at' => $ends]);
        }

        ImportKeys::put('held', $key, $row->id);
    }

    /** Places brought before that the old site no longer holds: a person decides what to do. */
    private function gone(): void
    {
        if (! $this->old->since) {
            return;
        }

        foreach (DB::table('import_keys')->where('kind', 'held')->get() as $held) {
            $row = isset($this->seen[$held->old]) ? null : Enrollment::with(['user', 'course', 'program', 'memberLevel'])->find($held->new_id);

            if ($row && ! $row->ended_at && $row->user) {
                $this->old->changed[] = __(':name no longer has :what there', ['name' => $row->user->email, 'what' => ($row->course ?? $row->program)?->title ?? $row->memberLevel?->name]);
            }
        }
    }

    /** What each person held: a program, a request still waiting, or time in the video library. */
    private function plans(array $plan, array $programs): void
    {
        $waiting = [];

        foreach ($programs as ['program' => $program, 'plan' => $one]) {
            if (! empty($one['awaiting'])) {
                $waiting[(int) $one['awaiting']] = $program;
            }
        }

        $videos = $plan['library_levels'] ?? [];
        $level = null;

        foreach ($plan['people'] ?? [] as $person) {
            $user = $this->users[(int) $person['id']] ?? null;

            foreach ($user ? ($person['levels'] ?? []) : [] as $held) {
                $id = (int) $held['id'];

                if (isset($programs[$id])) {
                    $this->enroll(['user_id' => $user, 'program_id' => $programs[$id]['program']->id]);
                    if (ImportKeys::first('program-student', $programs[$id]['program']->id.':'.$user)) {
                        ProgramStudent::firstOrCreate(['program_id' => $programs[$id]['program']->id, 'user_id' => $user]);
                    }
                } elseif (isset($waiting[$id])) {
                    $asked = Application::firstOrCreate(['user_id' => $user, 'program_id' => $waiting[$id]->id], ['status' => 'waiting']);
                    $this->counts['applications'] += $asked->wasRecentlyCreated ? 1 : 0;
                } elseif (isset($videos[$id])) {
                    // The old site goes on taking the money, so this lasts to the next payment there.
                    $level ??= MemberLevel::firstOrCreate(['name' => __('Video library, paid on the old site')], ['rank' => 0, 'library' => true]);
                    $next = CarbonImmutable::parse($held['start'] ?? 'now');

                    while ($next->isPast()) {
                        $next = $next->addMonthsNoOverflow(max(1, (int) $videos[$id]));
                    }

                    $this->enroll(['user_id' => $user, 'member_level_id' => $level->id], empty($held['end']) ? $next : CarbonImmutable::parse($held['end']));
                }
            }
        }

        if (! empty($plan['subscription']) && empty(Setting::group('library')['monthly'])) {
            Setting::saveGroup('library', array_merge(Setting::group('library'), array_map(fn ($amount) => Money::keep((string) $amount), $plan['subscription'])));
        }
    }

    /** Who was in this course, what they finished and what they handed in. */
    private function students(Course $course, array $files): void
    {
        $rows = fn (string $file, string $key) => collect($files[$file] ?? [])->flatMap(fn (array $data) => $data[$key] ?? []);
        $held = DB::table('course_program')->where('course_id', $course->id)->pluck('program_id');

        foreach ($rows('enrollments', 'enrollments') as $row) {
            $user = $this->users[(int) ($row['student']['ID'] ?? 0)] ?? null;

            // Tutor calls a standing enrollment "completed". One in a program already opens it.
            if ($user && ($row['enrollment']['post_status'] ?? '') === 'completed'
                && ! Enrollment::where('user_id', $user)->whereIn('program_id', $held)->whereNull('ended_at')->exists()) {
                $this->enroll(['user_id' => $user, 'course_id' => $course->id]);
            }
        }

        $progress = collect($files['progress'] ?? [])->pluck('progress')->filter();
        $lessons = $course->lessons()->pluck('id');

        foreach ($progress->flatMap(fn (array $one) => $one['course_completion'] ?? []) as $row) {
            $done = $row['completion'] ?? [];
            $user = $this->users[(int) ($done['user_id'] ?? 0)] ?? null;

            if (! $user) {
                continue;
            }

            $at = CarbonImmutable::parse($done['comment_date'] ?? 'now');
            $added = DB::table('course_finishes')->insertOrIgnore(['user_id' => $user, 'course_id' => $course->id, 'finished_at' => $at]);
            $this->counts['finished'] += $added;

            // Only the first time: a lesson unticked here since stays unticked.
            if ($added) {
                DB::table('lesson_progress')->insertOrIgnore($lessons->map(fn (int $id) => ['user_id' => $user, 'lesson_id' => $id, 'finished_at' => $at])->all());
            }
        }

        foreach ($progress->flatMap(fn (array $one) => $one['submitted_assignments'] ?? []) as $row) {
            $this->assignment($row);
        }

        foreach ($progress->flatMap(fn (array $one) => $one['quiz_attempts_and_answers'] ?? []) as $row) {
            $this->attempt($row);
        }
    }

    private function keep(Work $work, int $user, CarbonImmutable $at, array $values): void
    {
        if ($there = Submission::where('work_id', $work->id)->where('user_id', $user)->where('created_at', $at)->first()) {
            // Marked over there since it came; a mark given here is kept.
            if ($there->status === 'waiting' && ($values['status'] ?? 'waiting') !== 'waiting') {
                $there->forceFill(array_intersect_key($values, array_flip(['status', 'score', 'comment', 'answers'])))->save();
            }

            return;
        }

        $one = new Submission;
        $one->timestamps = false;
        $one->forceFill($values + ['work_id' => $work->id, 'user_id' => $user, 'created_at' => $at, 'updated_at' => $at])->save();
        $this->counts['handed']++;
    }

    private function assignment(array $row): void
    {
        $old = (int) ($row['comment_post_ID'] ?? 0);
        $work = $this->works[$old] ?? null;
        $user = $this->users[(int) ($row['user_id'] ?? 0)] ?? null;

        if (! $work || ! $user || ($row['comment_approved'] ?? '') !== 'submitted') {
            return;
        }

        $meta = fn (string $key) => $row['assignment_meta'][$key][0] ?? $row['assignment_meta'][$key] ?? null;
        $marked = is_scalar($meta('evaluate_time')) && $meta('evaluate_time') !== '';
        $total = (float) ($this->settings[$old]['total_mark'] ?? 0);
        $mark = is_scalar($meta('assignment_mark')) ? (float) $meta('assignment_mark') : 0;
        $score = $marked && $total > 0 ? (int) min(100, round($mark * 100 / $total)) : null;
        $files = $meta('uploaded_attachments');
        $files = is_string($files) ? (json_decode($files, true) ?: []) : (array) $files;

        $at = CarbonImmutable::parse($row['comment_date'] ?? 'now');
        // One already here keeps its file; fetching it again would leave a copy nothing points to.
        $here = Submission::where('work_id', $work->id)->where('user_id', $user)->where('created_at', $at)->exists();

        $this->keep($work, $user, $at, ($here ? [] : $this->file($files, $user)) + [
            'text' => $this->body((string) ($row['comment_content'] ?? '')),
            'status' => ! $marked ? 'waiting' : ($score === null || $score >= $work->pass_mark ? 'passed' : 'redo'),
            'score' => $score, 'comment' => $marked && is_string($meta('instructor_note')) ? $this->words($meta('instructor_note')) : null,
        ]);
    }

    /**
     * Brings what was handed in as files into the private folder; several become one zip.
     *
     * @return array{file?: string, file_name?: string}
     */
    private function file(array $files, int $user): array
    {
        $got = [];

        foreach ($files as $one) {
            $address = str_replace(' ', '%20', (string) ($one['url'] ?? ''));

            if (! str_starts_with($address, 'https://') || parse_url($address, PHP_URL_HOST) === null) {
                continue;
            }

            try {
                $answer = Http::timeout(120)->withUserAgent('cms-import')->get($address);
            } catch (Throwable $e) {
                report($e);
                $answer = null;
            }

            if (! $answer?->successful()) {
                $this->old->left[] = $address;

                continue;
            }

            $got[basename((string) ($one['name'] ?? '')) ?: basename($address)] = $answer->body();
        }

        if ($got === []) {
            return [];
        }

        $name = (string) array_key_first($got);
        $bytes = reset($got);

        if (count($got) > 1) {
            $temp = tempnam(sys_get_temp_dir(), 'cms');
            $zip = new ZipArchive;
            $zip->open($temp, ZipArchive::CREATE | ZipArchive::OVERWRITE);

            foreach ($got as $each => $content) {
                $zip->addFromString($each, $content);
            }

            $zip->close();
            [$name, $bytes] = ['files.zip', file_get_contents($temp)];
            unlink($temp);
        }

        // Only ever handed back as a download, under an ending that cannot run.
        $ending = Str::lower(pathinfo($name, PATHINFO_EXTENSION));
        $path = "submissions/$user/".Str::uuid().'.'.(in_array($ending, MediaLibrary::TYPES, true) ? $ending : 'bin');
        Storage::disk('local')->put($path, $bytes);

        return ['file' => $path, 'file_name' => Str::limit($name, 190, '')];
    }

    private function attempt(array $row): void
    {
        $work = $this->works[(int) ($row['quiz_id'] ?? 0)] ?? null;
        $user = $this->users[(int) ($row['user_id'] ?? 0)] ?? null;

        if (! $work || ! $user || ($row['attempt_status'] ?? '') === 'attempt_started') {
            return;
        }

        $given = collect($row['quiz_attempt_answers'] ?? [])->keyBy(fn (array $one) => 'q'.$one['question_id']);
        $answers = array_map(function (array $question) use ($given) {
            $one = $given->get($question['id']);
            $said = $one['given_answer'] ?? null;

            if ($question['type'] !== 'written') {
                // The old answer's number, alone or in a stored list, becomes its place among the choices.
                preg_match_all('~\d+~', is_array($said) ? implode(' ', $said) : (string) preg_replace('~[asi]:\d+:~', '', (string) $said), $found);
                $places = array_values(array_filter(array_map(fn (string $id) => array_search((int) $id, $question['old'] ?? [], true), $found[0]), fn ($at) => $at !== false));
                $said = $question['type'] === 'one' ? ($places[0] ?? null) : $places;
            } else {
                $said = is_array($said) ? implode(', ', $said) : (string) $said;
            }

            return $question + ['given' => $said, 'ok' => $one === null || $one['is_correct'] === null || $one['is_correct'] === '' ? null : (bool) (int) $one['is_correct']];
        }, $work->questions ?? []);

        $total = (float) ($row['total_marks'] ?? 0);
        $status = match ($row['result'] ?? '') {
            'pass' => 'passed', 'fail' => 'redo', default => 'waiting',
        };

        $this->keep($work, $user, CarbonImmutable::parse($row['attempt_started_at'] ?? 'now'), [
            'answers' => $answers, 'status' => $status,
            'score' => $status !== 'waiting' && $total > 0 ? (int) min(100, round((float) ($row['earned_marks'] ?? 0) * 100 / $total)) : null,
        ]);
    }

    private function finishPrograms(array $programs): void
    {
        foreach ($programs as ['program' => $program]) {
            $courses = $program->courses()->pluck('courses.id');

            if ($courses->isEmpty()) {
                continue;
            }

            $all = DB::table('course_finishes')->whereIn('course_id', $courses)->select('user_id', DB::raw('count(*) as done'), DB::raw('max(finished_at) as at'))
                ->groupBy('user_id')->having(DB::raw('count(*)'), '>=', $courses->count())->get();

            foreach ($all as $one) {
                $key = ['program_id' => $program->id, 'user_id' => $one->user_id];

                // One taken off the program here stays off.
                if (! ProgramStudent::where($key)->exists() && ! ImportKeys::first('program-student', $program->id.':'.$one->user_id)) {
                    continue;
                }

                ProgramStudent::updateOrCreate($key, ['finished_at' => $one->at]);
            }
        }
    }
}
