<?php

namespace App\Services\Companion;

use App\Models\AiChange;
use App\Models\AiConversation;
use App\Models\Circle;
use App\Models\ConnectedSite;
use App\Models\User;
use App\Services\AiLog;
use App\Services\Custom;
use App\Services\SiteConnector;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use RuntimeException;

/** The companion on the other sites of a circle: each runs the tool itself and keeps its own log. */
class OtherSites
{
    public function __construct(private SiteConnector $connector) {}

    /** @return Collection<string, ConnectedSite> the circle's sites this person may reach, by the name the AI uses */
    public function in(?int $circle, User $user): Collection
    {
        if (! $circle || ! $found = Circle::find($circle)) {
            return collect();
        }

        $sites = $user->reachableSites()->whereKey($found->sites()->pluck('connected_sites.id'))->orderBy('name')->get();
        $twice = $sites->countBy('name')->filter(fn (int $n) => $n > 1);

        return $sites->keyBy(fn (ConnectedSite $site) => $twice->has($site->name) ? "{$site->name} ({$site->id})" : $site->name);
    }

    /** Which request this is, so the other site lists its visits together. */
    public static function ref(AiConversation $conversation): string
    {
        return $conversation->id.'-'.collect($conversation->messages)->where('role', 'user')->count();
    }

    /** @return array{result: array, pending: array} */
    public function run(ConnectedSite $site, string $tool, array $input, string $ref, string $ask, bool $approved = false): array
    {
        try {
            $answer = $this->connector->to($site)->timeout(60)->post('/api/companion', ['tool' => $tool, 'input' => (object) $input, 'ref' => $ref, 'ask' => mb_substr($ask, 0, 300), 'approved' => $approved]);
        } catch (ConnectionException) {
            throw new RuntimeException(__(':site did not answer.', ['site' => $site->name]));
        }

        if ($answer->status() === 403) {
            throw new RuntimeException(__(':site has to allow this one to use the companion there (Connected Sites, Edit there).', ['site' => $site->name]));
        }

        if (! $answer->successful() || ! is_array($answer->json('result'))) {
            throw new RuntimeException(__(':site could not do that. It may need updating.', ['site' => $site->name]));
        }

        if (isset($answer->json('result')['error'])) {
            throw new RuntimeException($answer->json('result')['error']);
        }

        return ['result' => $answer->json('result'), 'pending' => (array) $answer->json('pending')];
    }

    /** Here, asked by another site: run the tool and log it under that request. */
    public static function receive(ConnectedSite $from, string $tool, array $input, string $ref, string $ask, bool $approved): array
    {
        $tools = new Tools;
        $change = AiChange::firstOrNew(['ref' => "{$from->id}:$ref"]);
        $change->fill(['summary' => mb_substr(__('From :site: :ask', ['site' => $from->name, 'ask' => $ask]), 0, 300), 'source' => 'companion']);
        $change->ref = "{$from->id}:$ref";
        $change->save();

        try {
            $result = AiLog::into($change, function () use ($tools, $tool, $input, $approved) {
                // Approved by the owner who is asking, who saw the file.
                if ($approved && $tool === 'write_file') {
                    Custom::check((string) ($input['path'] ?? ''), (string) ($input['contents'] ?? ''));
                    AiLog::write($input['path'], $input['contents']);
                    Custom::turnOn();

                    return ['written' => true];
                }

                return $tools->run($tool, $input);
            });
        } catch (\Throwable $e) {
            report($e);
            $result = ['error' => $e instanceof RuntimeException ? $e->getMessage() : 'That did not work.'];
        } finally {
            if (! $change->steps()->exists()) {
                $change->delete();
            }
        }

        return ['result' => $result, 'pending' => $tools->pending];
    }
}
