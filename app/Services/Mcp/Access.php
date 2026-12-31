<?php

namespace App\Services\Mcp;

use App\Enums\Role;
use App\Models\AiConversation;
use App\Models\Blog;
use App\Models\BlogEntry;
use App\Models\User;
use App\Services\AiLog;
use App\Services\Companion\Content;
use App\Services\Companion\Tools;
use RuntimeException;

/**
 * What an outside AI app may do with one person's key: the companion's tools, cut down to what
 * that person may do on the admin screens. It is worked out on every request, so a change of
 * role takes effect at once.
 */
class Access
{
    private const CONTENT_TOOLS = ['list_content', 'read_content', 'save_content', 'delete_content', 'block_types'];

    public function __construct(private User $user) {}

    /** The whole site, settings and code included, is the owner's alone, with two-step sign-in. */
    private function everything(): bool
    {
        return $this->user->role === Role::Owner && $this->user->hasTwoStepSignIn();
    }

    /** @return list<string> the kinds of content this person may work on */
    public function types(): array
    {
        if ($this->user->role->editsContent()) {
            // Products, money and the running of the school are for those who look after people and orders.
            return array_values(array_diff(array_keys(Content::TYPES), $this->user->role->managesUsers() ? [] : ['product', 'term', 'class', 'discount_code', 'member_level', 'group']));
        }

        return $this->user->role->isStaff() && $this->blogs() !== [] ? ['blog', 'blog_entry'] : [];
    }

    /** @return list<array{name: string, description: string, inputSchema: array<string, mixed>, annotations: array<string, bool>}> */
    public function tools(): array
    {
        $types = $this->types();

        if ($types === []) {
            return [];
        }

        $allowed = match (true) {
            $this->everything() => null,
            $this->user->role->editsContent() => self::CONTENT_TOOLS,
            default => ['list_content', 'read_content', 'save_content'],
        };
        $tools = [];

        foreach (Tools::definitions() as ['function' => $tool]) {
            if ($allowed !== null && ! in_array($tool['name'], $allowed, true)) {
                continue;
            }

            $schema = $tool['parameters'];
            $properties = (array) $schema['properties'];

            if (isset($properties['type']['enum'])) {
                $properties['type']['enum'] = $types;
                $schema['properties'] = (object) $properties;
            }

            $reads = (bool) preg_match('~^(list_|read_|block_types)~', $tool['name']);
            $tools[] = ['name' => $tool['name'], 'description' => $tool['description'], 'inputSchema' => $schema,
                'annotations' => ['readOnlyHint' => $reads, 'destructiveHint' => ! $reads, 'openWorldHint' => false]];
        }

        return $tools;
    }

    public function knows(string $tool): bool
    {
        return in_array($tool, array_column($this->tools(), 'name'), true);
    }

    /** Each call that changes something is one entry under AI changes, where the owner can undo it. */
    public function run(string $tool, array $input, string $keyName): array
    {
        // An outside app works on this site only.
        unset($input['site']);
        $type = (string) ($input['type'] ?? '');

        if (str_ends_with($tool, '_content') && ! in_array($type, $this->types(), true)) {
            throw new RuntimeException('You may work on these kinds only: '.implode(', ', $this->types()));
        }

        $what = implode(' ', array_filter([str_replace('_', ' ', $tool), $type, $input['id'] ?? null,
            $input['values']['title'] ?? null, $input['path'] ?? $input['group'] ?? $input['name'] ?? null], 'is_scalar'));

        return AiLog::record("$keyName: $what", 'mcp', function () use ($tool, $input) {
            if (! $this->user->role->editsContent()) {
                return $this->written($tool, $input);
            }

            $tools = new Tools;
            $result = $tools->run($tool, $input);
            $this->hold($tools->pending);

            return $tools->pending === [] ? $result : ['waiting' => 'The owner must approve this file on the Companion screen of the site before it is used.'];
        }, mb_substr($keyName, 0, 100));
    }

    /** A writer: their own blogs' entries, and a look at those blogs. */
    private function written(string $tool, array $input): array
    {
        $type = (string) ($input['type'] ?? '');
        $blogs = $this->blogs();
        $mine = $type === 'blog' ? $blogs : BlogEntry::whereIn('blog_id', $blogs)->pluck('id')->all();

        if ($tool === 'list_content') {
            return ['records' => Content::list($type, $input['search'] ?? null, $mine)];
        }

        $id = isset($input['id']) ? (int) $input['id'] : null;

        if ($id !== null && ! in_array($id, $mine, true)) {
            throw new RuntimeException('That is not on a blog of yours.');
        }

        if ($tool === 'read_content') {
            return Content::read($type, (int) $id);
        }

        $values = (array) ($input['values'] ?? []);

        if ($type !== 'blog_entry') {
            throw new RuntimeException('Only entries can be written.');
        }

        // A whole number, saved as checked: a database may round what only looks like it.
        if (array_key_exists('blog_id', $values)) {
            $values['blog_id'] = filter_var($values['blog_id'], FILTER_VALIDATE_INT) ?: 0;
        }

        if (($id === null || array_key_exists('blog_id', $values)) && ! in_array($values['blog_id'] ?? 0, $blogs, true)) {
            throw new RuntimeException('Give the blog_id of one of your own blogs.');
        }

        return Content::save($type, $id, $values);
    }

    /** @return list<int> */
    private function blogs(): array
    {
        return Blog::where('user_id', $this->user->id)->pluck('id')->all();
    }

    /** Code waits on the Companion screen, for the same yes as code its own AI writes. */
    private function hold(array $files): void
    {
        if ($files === []) {
            return;
        }

        $conversation = AiConversation::firstOrNew(['user_id' => $this->user->id, 'title' => __('From an outside AI app')]);
        $paths = array_column($files, 'path');
        $conversation->messages ??= [];
        $conversation->pending = [...array_values(array_filter($conversation->pending ?? [], fn (array $one) => ! in_array($one['path'], $paths, true))), ...$files];
        $conversation->save();
    }
}
