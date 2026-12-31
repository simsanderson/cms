<?php

namespace App\Http\Controllers\Admin;

use App\Models\Media;
use App\Models\Page;
use App\Models\Post;
use App\Services\MediaLibrary;
use App\Support\Act;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** What was deleted: pages, posts and files, to bring back or be rid of. */
class TrashController extends ListController
{
    private const KINDS = ['pages' => Page::class, 'posts' => Post::class, 'files' => Media::class];

    protected string $defaultSort = 'deleted_at';

    protected string $defaultDirection = 'desc';

    private string $kind = 'pages';

    protected function title(): string
    {
        return match ($this->kind) {
            'posts' => __('Trash: posts'),
            'files' => __('Trash: files'),
            default => __('Trash: pages'),
        };
    }

    protected function about(): ?string
    {
        return __('What was deleted stays here until you delete it for good.');
    }

    protected function emptyText(): ?string
    {
        return __('The trash is empty.');
    }

    protected function query(Request $request): Builder
    {
        $this->kind = array_key_exists((string) $request->query('kind'), self::KINDS) ? $request->query('kind') : 'pages';

        return self::KINDS[$this->kind]::onlyTrashed();
    }

    protected function columns(): array
    {
        return ['name' => __('Title'), 'deleted' => __('Deleted')];
    }

    protected function cells(Model $record): array
    {
        return ['name' => $record->title ?: $record->name, 'deleted' => $record->deleted_at->diffForHumans()];
    }

    protected function actions(Model $record): array
    {
        return [
            Act::send(__('Restore'), "/admin/trash/{$this->kind}/{$record->id}"),
            Act::delete("/admin/trash/{$this->kind}/{$record->id}", __('Delete :name for good? This cannot be undone.', ['name' => $record->title ?: $record->name]), __('Delete for good')),
        ];
    }

    protected function headerActions(): array
    {
        return [
            Act::go(__('Pages'), '/admin/trash?kind=pages'),
            Act::go(__('Posts'), '/admin/trash?kind=posts'),
            Act::go(__('Files'), '/admin/trash?kind=files'),
        ];
    }

    public function restore(string $kind, int $id)
    {
        $this->trashed($kind, $id)->bringBack();
        Notice::success(__('Brought back'));

        return back();
    }

    public function destroy(string $kind, int $id, MediaLibrary $library)
    {
        $record = $this->trashed($kind, $id);
        $record instanceof Media ? $library->remove($record) : $record->forceDelete();
        Notice::success(__('Deleted'));

        return back();
    }

    private function trashed(string $kind, int $id): Page|Post|Media
    {
        abort_unless(isset(self::KINDS[$kind]), 404);

        return self::KINDS[$kind]::onlyTrashed()->findOrFail($id);
    }
}
