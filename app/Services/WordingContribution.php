<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\Translation;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Wording fixed on a site, sent back to the project as a pull request, so that once it is
 * accepted every site has it. Only the wording goes; nothing says which site it came from.
 */
class WordingContribution
{
    /**
     * Keeps a token only if GitHub says it may write to the project. That is how a site knows it
     * belongs to someone who maintains it: nobody else's copy can send anything.
     */
    public function connect(string $token): bool
    {
        $api = Http::withToken($token)->acceptJson()->timeout(30);
        $address = 'https://api.github.com/repos/'.config('cms.repository');
        $repository = $api->get($address);

        if (! $repository->successful() || $repository->json('permissions.push') !== true) {
            return false;
        }

        // That is what the account may do. What this token may do is asked with a branch and a pull
        // request made from nothing: GitHub calls them invalid if it may, and refuses them if not.
        $trials = [
            '/git/refs' => ['ref' => 'refs/heads/permission-check', 'sha' => str_repeat('0', 40)],
            '/pulls' => ['title' => 'Permission check', 'head' => 'permission-check-none', 'base' => 'permission-check-none'],
        ];

        foreach ($trials as $path => $trial) {
            if ($api->post($address.$path, $trial)->status() !== 422) {
                return false;
            }
        }

        Setting::saveGroup('github', ['token' => $token]);

        return true;
    }

    public function ready(): bool
    {
        return filled(Setting::group('github')['token'] ?? null);
    }

    /** @return array<string, string> */
    public function shipped(string $code): array
    {
        return is_file($file = lang_path("$code.json")) ? json_decode(file_get_contents($file), true) : [];
    }

    /**
     * Wording of the software's own strings that differs from what shipped. Strings a site added
     * itself are its own business, and one that lost a :placeholder would break the next release.
     *
     * @return list<array{key: string, english: string, shipped: ?string, yours: string}>
     */
    public function changes(string $code): array
    {
        $shipped = $this->shipped($code);
        $known = app(StringCatalog::class)->all();

        return Translation::where('locale', $code)->orderBy('key')->get()
            ->filter(fn (Translation $row) => in_array($known[$row->key]['source'] ?? null, ['site', 'software'], true)
                && $row->value !== ($shipped[$row->key] ?? null)
                && self::placeholders($row->value) === self::placeholders($known[$row->key]['english']))
            ->map(fn (Translation $row) => ['key' => $row->key, 'english' => $known[$row->key]['english'], 'shipped' => $shipped[$row->key] ?? null, 'yours' => $row->value])
            ->values()->all();
    }

    public function forget(): void
    {
        Setting::saveGroup('github', []);
    }

    /** @return list<string> */
    private static function placeholders(string $text): array
    {
        preg_match_all('/:[a-zA-Z_]+/', $text, $found);
        $names = array_unique(array_map('strtolower', $found[0]));
        sort($names);

        return $names;
    }

    /**
     * @param  list<string>  $keys  which of the changes to send
     * @return string the address of the pull request
     */
    public function send(string $code, array $keys): string
    {
        $wording = collect($this->changes($code))->whereIn('key', $keys)->pluck('yours', 'key')->all();

        if ($wording === []) {
            throw new RuntimeException(__('There is nothing to send.'));
        }

        $main = $this->ask('get', '')['default_branch'];
        $from = $this->ask('get', "/git/ref/heads/$main")['object']['sha'];
        $branch = "wording-$code-".now()->format('Ymd-His').'-'.Str::lower(Str::random(4));
        $this->ask('post', '/git/refs', ['ref' => "refs/heads/$branch", 'sha' => $from]);

        $path = "/contents/lang/$code.json";
        $file = $this->ask('get', $path, ['ref' => $branch]);
        // Added to what the project has now, which may be newer than what this site has.
        $all = array_merge(json_decode(base64_decode($file['content']), true) ?: [], $wording);
        ksort($all);
        $title = 'Wording fixes: '.(Languages::AVAILABLE[$code] ?? $code).' ('.count($wording).')';

        $this->ask('put', $path, [
            'message' => $title,
            'content' => base64_encode(json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n"),
            'sha' => $file['sha'],
            'branch' => $branch,
        ]);

        return $this->ask('post', '/pulls', ['title' => $title, 'head' => $branch, 'base' => $main, 'body' => 'Sent from a site running this system.'])['html_url'];
    }

    /** @return array<string, mixed> */
    private function ask(string $method, string $path, array $data = []): array
    {
        $response = $this->github()->{$method}('https://api.github.com/repos/'.config('cms.repository').$path, $data);

        if (! $response->successful()) {
            throw new RuntimeException(__('GitHub refused (:code). Check that the token may write contents and pull requests on the repository.', ['code' => $response->status()]));
        }

        return $response->json();
    }

    private function github(): PendingRequest
    {
        return Http::withToken(Setting::group('github')['token'] ?? '')->acceptJson()->timeout(30);
    }
}
