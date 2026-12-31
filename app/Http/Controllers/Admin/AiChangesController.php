<?php

namespace App\Http\Controllers\Admin;

use App\Models\AiChange;
use App\Services\AiLog;
use App\Support\Act;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AiChangesController extends ListController
{
    protected array $searchable = ['summary'];

    protected array $sortable = ['id'];

    protected string $defaultSort = 'id';

    protected string $defaultDirection = 'desc';

    protected function title(): string
    {
        return __('AI changes');
    }

    protected function query(Request $request): Builder
    {
        // What was only done, not changed, cannot be taken back.
        return AiChange::with('user:id,name')->withCount(['steps', 'steps as back_count' => fn ($query) => $query->where('type', '!=', 'did'),
            'steps as left_count' => fn ($query) => $query->where('type', '!=', 'did')->whereNull('undone_at')]);
    }

    protected function columns(): array
    {
        return ['id' => __('Date'), 'summary' => __('What was done'), 'who' => __('Asked by'), 'changes' => __('Changes'), 'state' => __('Status')];
    }

    protected function cells(Model $change): array
    {
        return [
            'id' => $change->created_at->translatedFormat('j M Y, H:i'), 'summary' => $change->summary, 'who' => $change->user?->name,
            'changes' => $change->steps_count,
            'state' => match (true) {
                $change->back_count === 0 => __('Done, cannot be undone'),
                $change->left_count === 0 => __('Undone'),
                $change->left_count < $change->back_count => __('Partly undone'),
                default => __('In place'),
            },
        ];
    }

    protected function actions(Model $change): array
    {
        $url = "/admin/ai-changes/{$change->id}";

        return [
            Act::go(__('What changed'), $url),
            match (true) {
                $change->left_count === 0 => null,
                // Some were left because they have been changed since.
                $change->left_count < $change->back_count => Act::send(__('Undo the rest'), "$url/undo?regardless=1", 'post',
                    __('These have been changed since the AI changed them. Put back how they were before the AI anyway? The later edits are lost.'), true),
                default => Act::send(__('Undo'), "$url/undo", 'post', __('Put everything in this change back how it was?')),
            },
        ];
    }

    public function show(int $id)
    {
        $change = AiChange::findOrFail($id);

        return \Inertia\Inertia::render('list', [
            'title' => $change->summary,
            'columns' => collect(['what' => __('What'), 'before' => __('Before'), 'after' => __('After'), 'state' => __('Status')])
                ->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'sortable' => false])->values(),
            'rows' => $change->steps()->orderBy('id')->limit(300)->get()->map(function ($step) {
                [$before, $after] = $step->type === 'did' ? [null, null] : $this->told($step);

                return ['id' => $step->id, 'cells' => [
                    'what' => $step->type !== 'record' ? $step->target : class_basename($step->target).' '.$step->target_key,
                    'before' => $before, 'after' => $after, 'state' => $step->type === 'did' ? __('Done, cannot be undone') : ($step->undone_at ? __('Undone') : __('In place')),
                ], 'actions' => []];
            }),
            'headerActions' => [Act::go(__('Back'), '/admin/ai-changes')],
            'lists' => (object) [], 'searchable' => false, 'search' => '', 'sort' => '', 'direction' => 'asc', 'page' => 1, 'lastPage' => 1,
        ]);
    }

    public function undo(Request $request, int $id)
    {
        $done = AiLog::undo(AiChange::findOrFail($id), $request->boolean('regardless'));

        if ($done['skipped']) {
            Notice::error(__(':undone put back, :skipped left because they have changed since', $done));
        } else {
            Notice::success(__('Undone'));
        }

        return back();
    }

    /** @return array{0: string, 1: string} only what differs, shortened, with secrets kept out of sight */
    private function told($step): array
    {
        $before = AiLog::read($step, $step->before);
        $after = AiLog::read($step, $step->after);
        $short = fn (?string $text): string => mb_strimwidth((string) $text, 0, 200, '…');

        if ($step->type === 'file') {
            return [$before === null ? __('None') : $short($before), $after === null ? __('Removed') : $short($after)];
        }

        $keys = array_filter(array_keys(($before ?? []) + ($after ?? [])), fn (string $key) => ! in_array($key, ['id', 'created_at', 'updated_at', 'key_hash', 'source_hash', 'search_text'], true)
            && ($before === null || $after === null || ($before[$key] ?? null) !== ($after[$key] ?? null)));
        $secret = $step->target === \App\Models\Setting::class;
        $tell = fn (?array $record) => $record === null ? '' : $short(collect($keys)
            ->filter(fn (string $key) => filled($record[$key] ?? null))
            ->map(fn (string $key) => $key.': '.(($secret && $key === 'value') || preg_match('/password|secret|token|remember/i', $key) ? '•••' : $record[$key]))
            ->implode("\n"));

        return [$before === null ? __('None') : $tell($before), $after === null ? __('Removed') : $tell($after)];
    }

    protected function about(): ?string
    {
        return __('Changes the Companion made, which you can undo.');
    }
}
