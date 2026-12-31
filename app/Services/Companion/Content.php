<?php

namespace App\Services\Companion;

use App\Support\Today;
use App\Blocks\Blocks;
use App\Http\Controllers\Admin\WorksController;
use Illuminate\Validation\Rule;
use App\Models;
use App\Services\Theme;
use App\Support\Audience;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * The kinds of content the companion may work on, and how each is kept safe. People, payments,
 * orders, what visitors sent in, and keys are not among them.
 */
class Content
{
    /**
     * model, extra fields beyond the fillable ones, fields never set, whether it may be removed
     * (not where removing takes other records with it, which could not be undone).
     */
    public const TYPES = [
        'page' => [Models\Page::class, [], [], true],
        'post' => [Models\Post::class, [], [], true],
        'section' => [Models\Section::class, [], [], false],
        'byline' => [Models\Byline::class, [], [], false],
        'menu_item' => [Models\MenuItem::class, [], [], false],
        'announcement' => [Models\Announcement::class, [], [], true],
        'event' => [Models\Event::class, [], ['notify', 'notify_emails'], false],
        'sermon' => [Models\Sermon::class, [], [], true],
        'video' => [Models\Video::class, [], [], false],
        'product' => [Models\Product::class, [], ['file_id'], false],
        'course' => [Models\Course::class, [], ['markers'], false],
        'lesson' => [Models\Lesson::class, ['course_id'], ['files'], false],
        'program' => [Models\Program::class, [], [], false],
        'assignment' => [Models\Work::class, ['course_id'], [], false],
        'term' => [Models\Term::class, [], [], false],
        'class' => [Models\SchoolClass::class, [], ['teachers'], false],
        'discount_code' => [Models\DiscountCode::class, [], [], false],
        'member_level' => [Models\MemberLevel::class, [], [], false],
        'group' => [Models\Group::class, [], [], false],
        'ad' => [Models\Ad::class, [], [], true],
        // Written here as a draft. The owner chooses when it goes out.
        'newsletter' => [Models\Newsletter::class, [], ['send_at', 'remote_id', 'sent_at'], false],
        'blog' => [Models\Blog::class, [], ['user_id'], false],
        'blog_entry' => [Models\BlogEntry::class, ['blog_id'], ['notify', 'pdf_id', 'image_id'], false],
        'saved_block' => [Models\SavedBlock::class, [], [], true],
        'form' => [Models\Form::class, [], ['notify', 'automations', 'payment'], false],
    ];

    /** @return array<string, list<string>> each kind's fields, for the companion to know */
    public static function fields(): array
    {
        return collect(self::TYPES)->map(fn (array $type) => array_values(array_diff([...(new $type[0])->getFillable(), ...$type[1]], $type[2])))->all();
    }

    /** @param  list<int>|null  $only  ids to keep to, where someone may see only their own */
    public static function list(string $type, ?string $search, ?array $only = null): array
    {
        $class = self::type($type)[0];
        $rows = $class::query()->when($only !== null, fn ($query) => $query->whereKey($only))->latest('id')->limit(400)->get()->map(fn (Model $one) => array_filter([
            'id' => $one->id, 'title' => $one->title ?? $one->name ?? $one->label ?? $one->message ?? $one->code ?? $one->subject ?? null, 'slug' => $one->slug ?? null, 'published' => $one->published ?? null,
        ], fn ($value) => $value !== null));

        if (filled($search)) {
            $rows = $rows->filter(fn (array $row) => mb_stripos(($row['title'] ?? '').' '.($row['slug'] ?? ''), $search) !== false);
        }

        return $rows->take(60)->values()->all();
    }

    public static function read(string $type, int $id): array
    {
        [$class, , $never] = self::type($type);
        $record = $class::findOrFail($id);

        return ['id' => $record->id] + collect($record->attributesToArray())->only(self::fields()[$type])->except($never)->all();
    }

    public static function save(string $type, ?int $id, array $values): array
    {
        [$class] = self::type($type);
        $record = $id ? $class::findOrFail($id) : new $class;
        if ($type === 'newsletter' && ($record->sent_at || $record->send_at)) {
            throw new RuntimeException('That newsletter has been sent or is set to send, so it cannot be changed.');
        }

        $unknown = array_diff(array_keys($values), self::fields()[$type]);

        if ($unknown !== []) {
            throw new RuntimeException('These fields cannot be set on a '.$type.': '.implode(', ', $unknown));
        }

        self::validate($type, $record, $values);

        // A letter is dated today unless told otherwise.
        if ($type === 'blog_entry' && ! $record->exists) {
            $values += ['written_on' => Today::date()->toDateString()];
        }

        if ($type === 'newsletter' && ! $record->exists) {
            $values += ['post_ids' => []];
        }

        if (isset($values['blocks'])) {
            $values['blocks'] = Blocks::clean($values['blocks']);
        }

        if (array_key_exists('design', $values)) {
            $values['design'] = Theme::clean($values['design']);
        }

        // One home page: the old one gives it up, one record at a time so that each is logged.
        if ($type === 'page' && ($values['is_home'] ?? false)) {
            Models\Page::where('is_home', true)->whereKeyNot($record->id ?? 0)->get()->each->update(['is_home' => false]);
        }

        // Questions are kept as the screen keeps them, or a test could not be taken.
        if ($type === 'assignment') {
            $kind = $values['kind'] ?? $record->kind;

            if ($kind === 'test' && (array_key_exists('questions', $values) || ! $record->exists)) {
                $values['questions'] = WorksController::questions(array_values((array) ($values['questions'] ?? [])));

                if ($values['questions'] === []) {
                    throw new RuntimeException('A test needs at least one question.');
                }
            } elseif ($kind === 'assignment') {
                $values['questions'] = null;
            }
        }

        $record->forceFill($values)->save();

        return ['saved' => true, 'id' => $record->id];
    }

    public static function delete(string $type, int $id): array
    {
        [$class, , , $removable] = self::type($type);

        if (! $removable) {
            throw new RuntimeException("A $type cannot be removed here, since other records hang on it. Unpublish or change it instead, or ask the owner to remove it.");
        }

        $class::findOrFail($id)->delete();

        return ['deleted' => true];
    }

    private static function type(string $type): array
    {
        return self::TYPES[$type] ?? throw new RuntimeException('There is no content type "'.$type.'". The types are: '.implode(', ', array_keys(self::TYPES)));
    }

    /** Enough that nothing is stored which the site could not show. */
    private static function validate(string $type, Model $record, array $values): void
    {
        $new = ! $record->exists;
        $need = fn (string ...$more) => [$new ? 'required' : 'sometimes', ...$more];
        $rules = [
            'title' => $need('string', 'max:200'),
            'slug' => [...$need('string', 'max:190', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/'), 'unique:'.$record->getTable().',slug,'.($record->id ?? 'NULL')],
            'body' => ['nullable', 'string', 'max:100000'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'blocks' => ['nullable', 'array'],
            'design' => ['nullable', 'array'],
            'audience' => ['sometimes', 'in:'.implode(',', array_keys(Audience::options()))],
            'published' => ['sometimes', 'boolean'],
            'url' => ['nullable', 'string', 'max:500', 'regex:~^(https?://|/|#|mailto:|tel:)~i'],
            'video_url' => ['nullable', 'url:http,https'],
            'audio_url' => ['nullable', 'url:http,https'],
            'online_url' => ['nullable', 'url:http,https'],
            'link_url' => ['nullable', 'string', 'regex:~^(https?://|/)~i'],
            'price' => ['nullable', 'integer', 'min:0'],
            'was_price' => ['nullable', 'integer', 'min:0'],
            'stock' => ['nullable', 'integer', 'min:0'],
            'fields' => ['sometimes', 'array', 'max:50'],
            'fields.*.key' => ['required', 'string', 'regex:/^[a-z0-9_]+$/'],
            'fields.*.label' => ['required', 'string', 'max:200'],
            'fields.*.type' => ['required', 'in:text,email,tel,textarea,select,checkbox'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'published_at' => ['nullable', 'date'],
        ];
        $has = array_flip(self::fields()[$type]);
        $rules = array_filter($rules, fn (string $field) => isset($has[explode('.', $field)[0]]), ARRAY_FILTER_USE_KEY);

        // A newsletter has a subject instead.
        if ($type === 'newsletter') {
            unset($rules['title']);
        }

        foreach (['name' => ['page', 'post'], 'title' => ['menu_item', 'announcement', 'ad', 'form', 'saved_block']] as $field => $skip) {
            if (in_array($type, $skip, true)) {
                unset($rules[$field]);
            }
        }

        if (isset($has['name'])) {
            $rules['name'] = $need('string', 'max:150');
        }

        // What only one kind has, checked as its own screen checks it.
        $date = 'date_format:Y-m-d';
        $rules = array_merge($rules, match ($type) {
            'assignment' => ['course_id' => $need('exists:courses,id'), 'kind' => $need('in:'.implode(',', Models\Work::KINDS)),
                'lesson_id' => ['nullable', Rule::exists('lessons', 'id')->where('course_id', $values['course_id'] ?? $record->course_id)],
                'pass_mark' => $need('integer', 'min:0', 'max:100'), 'attempts' => ['nullable', 'integer', 'min:1', 'max:100'],
                'questions' => ['nullable', 'array', 'max:100'], 'questions.*.q' => ['required', 'string', 'max:1000'], 'questions.*.type' => ['required', Rule::in(Models\Work::QUESTIONS)]],
            'term' => ['starts_on' => $need($date), 'ends_on' => $need($date, 'after_or_equal:'.($values['starts_on'] ?? $record->starts_on?->toDateString() ?? 'today')),
                'registration_opens' => ['nullable', $date], 'registration_closes' => ['nullable', $date]],
            'class' => ['term_id' => $need('exists:academy_terms,id'), 'course_id' => $need('exists:courses,id'), 'requires_course_id' => ['nullable', 'exists:courses,id'],
                'section' => ['nullable', 'string', 'max:40'], 'room' => ['nullable', 'string', 'max:80'], 'days' => ['nullable', 'array'], 'days.*' => [Rule::in(Models\SchoolClass::DAYS)],
                'starts_at' => ['nullable', 'date_format:H:i'], 'ends_at' => ['nullable', 'date_format:H:i'], 'seats' => ['nullable', 'integer', 'min:1', 'max:10000'],
                'credits' => ['nullable', 'numeric', 'min:0', 'max:99'], 'pass_fail' => ['boolean']],
            'discount_code' => ['code' => $need('string', 'max:40', 'regex:/^[A-Z0-9-]+$/', 'unique:discount_codes,code,'.($record->id ?? 'NULL')),
                'percent' => ['nullable', 'numeric', 'min:0.01', 'max:100'], 'amount' => ['nullable', 'integer', 'min:1'], 'minimum' => ['nullable', 'integer', 'min:0'],
                'most_uses' => ['nullable', 'integer', 'min:1'], 'ends' => ['nullable', $date], 'active' => ['boolean'], 'free_shipping' => ['boolean'], 'tuition' => ['boolean'],
                'payments' => ['nullable', 'integer', 'min:2', 'max:60'], 'products' => ['nullable', 'array'], 'products.*' => ['integer', 'exists:products,id'],
                'courses' => ['nullable', 'array'], 'courses.*' => ['integer', 'exists:courses,id'], 'programs' => ['nullable', 'array'], 'programs.*' => ['integer', 'exists:programs,id']],
            'member_level' => ['name' => $need('string', 'max:80', 'unique:member_levels,name,'.($record->id ?? 'NULL')), 'rank' => $need('integer', 'min:0'),
                'price' => ['nullable', 'integer', 'min:0'], 'months' => ['nullable', 'integer', 'min:1', 'max:600'], 'about' => ['nullable', 'string', 'max:1000'],
                'library' => ['boolean'], 'library_months' => ['nullable', 'integer', 'min:0', 'max:600']],
            'newsletter' => ['subject' => $need('string', 'max:200'), 'intro' => ['nullable', 'string', 'max:20000'],
                'post_ids' => ['nullable', 'array', 'max:20'], 'post_ids.*' => ['integer', 'exists:posts,id'], 'ad_id' => ['nullable', 'exists:ads,id']],
            'group' => ['member_level_id' => ['nullable', 'exists:member_levels,id']],
            default => [],
        });

        $checked = Validator::make($values, $rules);

        if ($checked->fails()) {
            throw new RuntimeException(implode(' ', $checked->errors()->all()));
        }

        if ($type === 'page' && isset($values['slug']) && in_array($values['slug'], Models\Page::reserved(), true)) {
            throw new RuntimeException('That address is used by the site itself.');
        }
    }
}
