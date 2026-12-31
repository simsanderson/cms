<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Models\Circle;
use App\Models\Setting;
use App\Services\AiLog;
use App\Services\Companion\Companion;
use App\Services\Companion\Office;
use App\Services\Companion\OtherSites;
use App\Services\Custom;
use App\Support\Notice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use RuntimeException;
use Throwable;

class CompanionController extends Controller
{
    public function index(Request $request)
    {
        $mine = AiConversation::where('user_id', $request->user()->id);
        $panel = $request->boolean('panel');
        $open = $request->query('conversation') ? (clone $mine)->findOrFail((int) $request->query('conversation')) : null;

        // The little window goes on with what was being talked about, if that was lately.
        if ($panel && ! $request->has('conversation')) {
            $open = (clone $mine)->where('updated_at', '>', now()->subHours(2))->latest('updated_at')->first();
        }

        return Inertia::render($panel ? 'companion-panel' : 'companion', [
            'on' => $panel ? mb_substr((string) $request->query('on'), 0, 300) : '',
            'ready' => Companion::ready(),
            'twoStep' => $request->user()->hasTwoStepSignIn(),
            'model' => Companion::model(),
            'conversations' => (clone $mine)->latest('updated_at')->limit(30)->get(['id', 'title']),
            'conversation' => $open ? $this->shown($open) : null,
            // Circles with a site this person can reach.
            'circles' => Circle::orderBy('name')->get(['id', 'name'])->filter(fn (Circle $circle) => app(OtherSites::class)->in($circle->id, $request->user())->isNotEmpty())->values(),
            'custom' => ['exists' => Custom::exists(), 'off' => Custom::off()],
        ]);
    }

    public function say(Request $request, Companion $companion)
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:20000'], 'conversation' => ['nullable', 'integer'], 'circle' => ['nullable', 'integer', 'exists:circles,id'], 'on' => ['nullable', 'string', 'max:300', 'regex:~^/[^\s\[\]]*$~']]);
        $conversation = isset($data['conversation'])
            ? AiConversation::where('user_id', $request->user()->id)->findOrFail($data['conversation'])
            : new AiConversation(['user_id' => $request->user()->id, 'title' => mb_substr($data['message'], 0, 150), 'messages' => []]);
        $conversation->circle_id = $data['circle'] ?? null;
        // So "this page" means something.
        $companion->say($conversation, $data['message'].(empty($data['on']) ? '' : "\n\n[On the page: {$data['on']}]"));

        return response()->json($this->shown($conversation));
    }

    public function step(Request $request, Companion $companion, int $id)
    {
        $lock = Cache::lock("companion-$id", 200);

        if (! $lock->get()) {
            return response()->json(['message' => __('It is still working on this.')], 409);
        }

        try {
            $conversation = $this->mine($request, $id);
            $companion->step($conversation);

            return response()->json($this->shown($conversation));
        } catch (RuntimeException $e) {
            report($e);

            return response()->json(['message' => $e->getMessage()], 422);
        } finally {
            $lock->release();
        }
    }

    /** The owner's yes or no to a file the AI wrote. */
    public function decide(Request $request, int $id)
    {
        $data = $request->validate(['file' => ['required', 'string'], 'apply' => ['required', 'boolean']]);
        $conversation = $this->mine($request, $id);
        $pending = collect($conversation->pending);
        $one = $pending->firstWhere('id', $data['file']) ?? abort(404);

        if ($data['apply'] && isset($one['action'])) {
            try {
                AiLog::did($one['path'], 'companion', fn () => app(Office::class)->carryOut($one['action']['name'], $one['action']['values']), Companion::model());
            } catch (Throwable $e) {
                report($e);

                return response()->json(['message' => __('That could not be done.').' '.($e instanceof RuntimeException ? $e->getMessage() : '')], 422);
            }
        } elseif ($data['apply'] && isset($one['site'])) {
            $site = app(OtherSites::class)->in($conversation->circle_id, $request->user())->firstWhere('id', $one['site']);

            try {
                if (! $site) {
                    throw new RuntimeException(__('That site is no longer in the circle.'));
                }

                app(OtherSites::class)->run($site, 'write_file', ['path' => $one['path'], 'contents' => $one['contents'], 'why' => $one['why']], $one['ref'], __('Approved: :why', ['why' => $one['why'] ?: $one['path']]), true);
            } catch (RuntimeException $e) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
        } elseif ($data['apply']) {
            try {
                Custom::check($one['path'], $one['contents']);
                AiLog::record(__('Approved: :why', ['why' => $one['why'] ?: $one['path']]), 'companion', fn () => AiLog::write($one['path'], $one['contents']), Companion::model());
                Custom::turnOn();
            } catch (RuntimeException $e) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
        }

        $conversation->update([
            'pending' => $pending->reject(fn (array $p) => $p['id'] === $one['id'])->values()->all(),
            // So the AI knows next time. Added only where it does not split a tool from its answer.
            'messages' => Companion::working($conversation) ? $conversation->messages
                : [...$conversation->messages, ['role' => 'user', 'content' => ($data['apply'] ? 'I approved ' : 'I turned down ').$one['path'].(isset($one['site_name']) ? ' on '.$one['site_name'] : '').'.'], ['role' => 'assistant', 'content' => $data['apply'] ? __('Applied.') : __('Left out.')]],
        ]);

        return response()->json($this->shown($conversation));
    }

    public function destroy(Request $request, int $id)
    {
        $this->mine($request, $id)->delete();

        return $request->boolean('panel') ? redirect('/admin/companion?panel=1&conversation=') : redirect('/admin/companion');
    }

    public function model(Request $request)
    {
        $data = $request->validate(['model' => ['required', 'string', 'max:100', 'regex:~^[\w.\-]+/[\w.\-:]+$~']]);
        Setting::saveGroup('companion', ['model' => $data['model']]);
        Notice::success(__('Saved'));

        return back();
    }

    public function custom(Request $request)
    {
        $request->boolean('on') ? Custom::turnOn() : Custom::turnOff(__('Turned off by hand.'));
        Notice::success(__('Saved'));

        return back();
    }

    private function mine(Request $request, int $id): AiConversation
    {
        return AiConversation::where('user_id', $request->user()->id)->findOrFail($id);
    }

    /** What the screen draws: words said, what was done, and code waiting. */
    private function shown(AiConversation $conversation): array
    {
        $lines = [];

        foreach ($conversation->messages as $message) {
            if (in_array($message['role'], ['user', 'assistant'], true) && filled($message['content'] ?? null)) {
                $lines[] = ['who' => $message['role'], 'text' => preg_replace('~\n\n\[On the page: [^\]]*\]$~', '', $message['content'])];
            }

            foreach ($message['tool_calls'] ?? [] as $call) {
                $input = (array) json_decode($call['function']['arguments'] ?: '{}', true);
                $lines[] = ['who' => 'tool', 'text' => trim(str_replace('_', ' ', $call['function']['name']).' '.implode(' ', array_filter([isset($input['site']) ? '('.$input['site'].')' : null, $input['type'] ?? null, $input['id'] ?? null, $input['path'] ?? $input['folder'] ?? $input['group'] ?? $input['name'] ?? null])))];
            }
        }

        return [
            'id' => $conversation->id,
            'circle' => $conversation->circle_id,
            'lines' => $lines,
            'working' => Companion::working($conversation),
            'stopped' => $conversation->steps >= Companion::MOST_STEPS,
            'changed' => $conversation->ai_change_id,
            'pending' => array_values($conversation->pending ?? []),
        ];
    }
}
