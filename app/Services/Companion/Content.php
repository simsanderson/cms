<?php

namespace App\Services\Companion;

use App\Support\Today;
use App\Blocks\Blocks;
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
        'ad' => [Models\Ad::class, [], [], true],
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
            'id' => $one->id, 'title' => $one->title ?? $one->name ?? $one->label ?? $one->message ?? null, 'slug' => $one->slug ?? null, 'published' => $one->published ?? null,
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
        $unknown = array_diff(array_keys($values), self::fields()[$type]);

        if ($unknown !== []) {
            throw new RuntimeException('These fields cannot be set on a '.$type.': '.implode(', ', $unknown));
        }

        self::validate($type, $record, $values);

        // A letter is dated today unless told otherwise.
        if ($type === 'blog_entry' && ! $record->exists) {
            $values += ['written_on' => Today::date()->toDateString()];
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

        foreach (['name' => ['page', 'post'], 'title' => ['menu_item', 'announcement', 'ad', 'form', 'saved_block']] as $field => $skip) {
            if (in_array($type, $skip, true)) {
                unset($rules[$field]);
            }
        }

        if (isset($has['name'])) {
            $rules['name'] = $need('string', 'max:150');
        }

        $checked = Validator::make($values, $rules);

        if ($checked->fails()) {
            throw new RuntimeException(implode(' ', $checked->errors()->all()));
        }

        if ($type === 'page' && isset($values['slug']) && in_array($values['slug'], Models\Page::reserved(), true)) {
            throw new RuntimeException('That address is used by the site itself.');
        }
    }
}
