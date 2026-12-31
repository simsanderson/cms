<?php

namespace App\Services\Companion;

use App\Blocks\Blocks;
use App\Blocks\Templates;
use App\Models\Setting;
use App\Services\AiLog;
use App\Services\ContentTranslator;
use App\Services\Languages;
use App\Services\Custom;
use App\Services\Design;
use App\Services\Theme;
use Illuminate\Support\Collection;
use RuntimeException;

/** What the companion can do. Everything that changes something is logged by being run inside AiLog. */
class Tools
{
    /** Settings it may read and change: none holds a key, and none puts code on the pages. */
    private const SETTINGS = ['header', 'sermons', 'store', 'certificate', 'library', 'academy'];

    /** Folders of the program it may read, to learn how things work. Never where secrets are. */
    private const READABLE = '~^(app|routes|resources|database/migrations|docs|custom)(/[A-Za-z0-9_\-. ]+)*$~';

    /** @var list<array<string, mixed>> code waiting for the owner */
    public array $pending = [];

    /** The other sites it may work on, by the name the AI uses, and which request this is. */
    // People and orders only when the owner is here talking to it, never from another site.
    public function __construct(private ?Collection $sites = null, private string $ref = '', private string $ask = '', private bool $office = false) {}

    /** @return list<array<string, mixed>> */
    public static function definitions(array $sites = []): array
    {
        $tool = fn (string $name, string $description, array $properties, array $required = []) => ['type' => 'function', 'function' => [
            'name' => $name, 'description' => $description,
            'parameters' => ['type' => 'object', 'properties' => (object) ($sites ? $properties + ['site' => ['type' => 'string', 'enum' => $sites, 'description' => 'Which other site to work on. Leave out for this one.']] : $properties), 'required' => $required],
        ]];
        $text = fn (string $description) => ['type' => 'string', 'description' => $description];
        $type = ['type' => 'string', 'enum' => array_keys(Content::TYPES)];
        $id = ['type' => 'integer'];
        $object = fn (string $description) => ['type' => 'object', 'description' => $description];

        return [
            $tool('list_content', 'Lists records of one kind, newest first.', ['type' => $type, 'search' => $text('Part of a title')], ['type']),
            $tool('read_content', 'Reads one record.', ['type' => $type, 'id' => $id], ['type', 'id']),
            $tool('save_content', 'Makes a record (no id) or changes the fields given of one.', ['type' => $type, 'id' => $id, 'values' => $object('field => value')], ['type', 'values']),
            $tool('delete_content', 'Removes a record, for the kinds where that is safe.', ['type' => $type, 'id' => $id], ['type', 'id']),
            $tool('block_types', 'The blocks a page, post or template can be built from, and their settings.', []),
            $tool('read_settings', 'Reads a group of settings.', ['group' => ['type' => 'string', 'enum' => self::SETTINGS]], ['group']),
            $tool('save_settings', 'Changes the given keys of a group of settings.', ['group' => ['type' => 'string', 'enum' => self::SETTINGS], 'values' => $object('key => value')], ['group', 'values']),
            $tool('read_look', 'The theme, style and design values in use, and what each design value may be.', []),
            $tool('draft_look', 'Changes design values as a draft, which the owner previews and publishes under Settings, Appearance.', ['design' => $object('field => value')], ['design']),
            $tool('read_template', 'The blocks of a template (header, footer, home, post and so on).', ['name' => $text('Template name')], ['name']),
            $tool('draft_template', 'Lays out a template as a draft, which the owner publishes under Settings, Templates.', ['name' => $text('Template name'), 'blocks' => ['type' => 'array', 'items' => ['type' => 'object']]], ['name', 'blocks']),
            $tool('untranslated', 'The next pieces of wording with no translation yet (pages, products, courses, menus), as key => English.', ['language' => $text('Language code such as es')], ['language']),
            $tool('save_translations', 'Saves translations under the keys untranslated gave. Keep HTML and :placeholders as they are.', ['language' => $text('Language code'), 'items' => $object('key => translation')], ['language', 'items']),
            $tool('list_files', 'Lists a folder of the program or of custom/.', ['folder' => $text('Such as app/Models or custom')], ['folder']),
            $tool('read_file', 'Reads a file of the program or of custom/.', ['path' => $text('Path from the site folder')], ['path']),
            $tool('write_file', 'Writes a whole file under custom/. site.css applies at once; code waits for the owner to approve it.', ['path' => $text('custom/site.css, custom/site.js, custom/views/..., custom/routes.php or custom/boot.php'), 'contents' => $text('The whole file'), 'why' => $text('One line for the owner: what this does')], ['path', 'contents', 'why']),
        ];
    }

    public function run(string $name, array $input): array
    {
        if (in_array($name, Office::TOOLS, true)) {
            return $this->office($name, $input);
        }

        if (filled($input['site'] ?? null)) {
            return $this->elsewhere($name, $input);
        }

        unset($input['site']);

        return match ($name) {
            'list_content' => ['records' => Content::list((string) ($input['type'] ?? ''), $input['search'] ?? null)],
            'read_content' => Content::read((string) ($input['type'] ?? ''), (int) ($input['id'] ?? 0)),
            'save_content' => Content::save((string) ($input['type'] ?? ''), isset($input['id']) ? (int) $input['id'] : null, (array) ($input['values'] ?? [])),
            'delete_content' => Content::delete((string) ($input['type'] ?? ''), (int) ($input['id'] ?? 0)),
            'block_types' => ['blocks' => Blocks::describe()],
            'read_settings' => ['values' => Setting::group($this->group($input))],
            'save_settings' => $this->saveSettings($this->group($input), (array) ($input['values'] ?? [])),
            'read_look' => ['look' => Design::shown('look'), 'draft' => Design::draft('look'), 'fields' => Theme::fields()],
            'draft_look' => $this->draftLook((array) ($input['design'] ?? [])),
            'read_template' => ['live' => Design::live($this->template($input)), 'draft' => Design::draft($this->template($input))],
            'draft_template' => $this->draftTemplate($this->template($input), (array) ($input['blocks'] ?? [])),
            'untranslated' => $this->untranslated($this->language($input)),
            'save_translations' => ['saved' => app(ContentTranslator::class)->save($this->language($input), (array) ($input['items'] ?? []))],
            'list_files' => ['files' => $this->files((string) ($input['folder'] ?? ''))],
            'read_file' => ['contents' => $this->file((string) ($input['path'] ?? ''))],
            'write_file' => $this->write((string) ($input['path'] ?? ''), (string) ($input['contents'] ?? ''), (string) ($input['why'] ?? '')),
            default => throw new RuntimeException("There is no tool $name."),
        };
    }

    private function office(string $name, array $input): array
    {
        if (! $this->office || filled($input['site'] ?? null)) {
            throw new RuntimeException('People and orders can only be worked on here, on this site, by its owner.');
        }

        if ($name !== 'ask_to') {
            return app(Office::class)->read($name, $input);
        }

        $one = app(Office::class)->propose((string) ($input['action'] ?? ''), (array) ($input['values'] ?? []));
        $this->pending[] = ['id' => bin2hex(random_bytes(6)), 'why' => mb_substr((string) ($input['why'] ?? ''), 0, 300), 'before' => null] + $one;

        return ['waiting' => 'The owner has been asked and must say yes before it happens.'];
    }

    private function language(array $input): string
    {
        $code = (string) ($input['language'] ?? '');

        return isset(Languages::others()[$code]) ? $code : throw new RuntimeException('The other languages are: '.implode(', ', array_keys(Languages::others())));
    }

    private function untranslated(string $code): array
    {
        [$items, $left] = app(ContentTranslator::class)->next($code, 9000);

        return ['items' => $items, 'still_after_these' => $left];
    }

    private function elsewhere(string $name, array $input): array
    {
        $site = $this->sites?->get((string) $input['site']) ?? throw new RuntimeException('That site is not in the circle being worked on.');
        $label = (string) $input['site'];
        unset($input['site']);
        $answer = app(OtherSites::class)->run($site, $name, $input, $this->ref, $this->ask);

        // Waits here, for the same yes as a file of this site.
        foreach ($answer['pending'] as $one) {
            // Nothing but a file of its own folder: the path is read back to the AI as the owner's words.
            if (rescue(fn () => Custom::check((string) ($one['path'] ?? ''), (string) ($one['contents'] ?? '')) ?? true, false, false) !== true) {
                continue;
            }

            $this->pending[] = ['id' => bin2hex(random_bytes(6)), 'path' => (string) ($one['path'] ?? ''), 'contents' => (string) ($one['contents'] ?? ''),
                'why' => (string) ($one['why'] ?? ''), 'before' => $one['before'] ?? null, 'site' => $site->id, 'site_name' => $label, 'ref' => $this->ref];
        }

        return $answer['result'];
    }

    private function group(array $input): string
    {
        $group = (string) ($input['group'] ?? '');

        return in_array($group, self::SETTINGS, true) ? $group : throw new RuntimeException('Those settings are not open to the companion.');
    }

    private function saveSettings(string $group, array $values): array
    {
        $now = Setting::group($group);

        // Only what the group already has, in the same shape, so no screen is handed something it cannot show.
        foreach ($values as $key => $value) {
            if (in_array($key, ['emails', 'notify'], true)) {
                throw new RuntimeException('Who is told is set by the owner on the Settings screen.');
            }

            if (! array_key_exists($key, $now) || gettype($now[$key]) !== gettype($value) && $now[$key] !== null) {
                throw new RuntimeException("\"$key\" cannot be set: only values already saved in $group can be changed, keeping their kind. The owner can set others on the Settings screen.");
            }
        }

        Setting::saveGroup($group, $values + $now);

        return ['saved' => true];
    }

    private function draftLook(array $design): array
    {
        $now = Design::draft('look') ?? Design::live('look');
        Design::saveDraft('look', ['design' => Theme::clean($design + (array) $now['design'])] + $now);

        return ['saved' => 'as a draft; the owner previews and publishes it under Settings, Appearance'];
    }

    private function template(array $input): string
    {
        $name = (string) ($input['name'] ?? '');

        return in_array($name, Templates::TYPES, true) ? "template:$name" : throw new RuntimeException('The templates are: '.implode(', ', Templates::TYPES));
    }

    private function draftTemplate(string $piece, array $blocks): array
    {
        $now = Design::draft($piece) ?? Design::live($piece);
        Design::saveDraft($piece, ['blocks' => Blocks::clean($blocks)] + $now);

        return ['saved' => 'as a draft; the owner publishes it under Settings, Templates'];
    }

    private function files(string $folder): array
    {
        $folder = trim($folder, '/');

        if (! preg_match(self::READABLE, $folder) || str_contains($folder, '..') || ! is_dir($full = $this->full($folder))) {
            throw new RuntimeException('That folder cannot be listed. Try app, routes, resources, database/migrations, docs or custom.');
        }

        return collect(scandir($full))->reject(fn (string $name) => $name[0] === '.')->map(fn (string $name) => is_dir("$full/$name") ? "$name/" : $name)->values()->all();
    }

    private function file(string $path): string
    {
        if (! preg_match(self::READABLE, $path) || str_contains($path, '..') || ! is_file($full = $this->full($path))) {
            throw new RuntimeException('That file cannot be read.');
        }

        return mb_substr((string) file_get_contents($full), 0, 40000);
    }

    private function full(string $path): string
    {
        return preg_match('~^custom(/|$)~', $path) ? Custom::path(ltrim(substr($path, 6), '/')) : base_path($path);
    }

    private function write(string $path, string $contents, string $why): array
    {
        Custom::check($path, $contents);

        if ($path === 'custom/site.css') {
            AiLog::write($path, $contents);

            return ['written' => true];
        }

        // Code runs on the server or in visitors' browsers, so a person looks at it first.
        $full = $this->full($path);
        $this->pending = [...array_values(array_filter($this->pending, fn (array $one) => $one['path'] !== $path || isset($one['site']))),
            ['id' => bin2hex(random_bytes(6)), 'path' => $path, 'contents' => $contents, 'why' => mb_substr($why, 0, 300), 'before' => is_file($full) ? file_get_contents($full) : null]];

        return ['waiting' => 'The owner has been shown this file and must approve it before it is used.'];
    }
}
