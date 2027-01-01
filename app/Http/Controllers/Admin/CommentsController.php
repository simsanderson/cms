<?php

namespace App\Http\Controllers\Admin;

use App\Models\Comment;
use App\Support\Act;
use App\Support\Community;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** What readers have said, waiting to be let through. */
class CommentsController extends ListController
{
    protected array $searchable = ['name', 'body'];

    protected array $sortable = ['created_at'];

    protected string $defaultSort = 'created_at';

    protected string $defaultDirection = 'desc';

    protected function title(): string
    {
        return __('Comments');
    }

    protected function about(): ?string
    {
        return Community::comments() ? __('A comment shows under its post once you approve it.') : __('Comments are turned off. The owner turns them on under Settings, Community.');
    }

    protected function query(Request $request): Builder
    {
        return Comment::query()->with('post');
    }

    protected function filters(): array
    {
        return ['state' => ['label' => __('Show'), 'options' => ['waiting' => __('Waiting'), 'shown' => __('Shown')],
            'apply' => fn (Builder $query, string $value) => $query->where('approved', $value === 'shown')]];
    }

    protected function columns(): array
    {
        return ['name' => __('Name'), 'body' => __('Comment'), 'post' => __('Post'), 'created_at' => __('Date'), 'approved' => __('Shown')];
    }

    protected function cells(Model $comment): array
    {
        return ['name' => trim($comment->name.' '.$comment->email), 'body' => $comment->body, 'post' => $comment->post->title, 'created_at' => $comment->created_at->translatedFormat('j M Y'), 'approved' => $comment->approved];
    }

    protected function actions(Model $comment): array
    {
        return [
            Act::send($comment->approved ? __('Hide') : __('Approve'), "/admin/comments/{$comment->id}"),
            Act::delete("/admin/comments/{$comment->id}", __('Delete this comment?')),
        ];
    }

    public function turn(int $id)
    {
        $comment = Comment::findOrFail($id);
        $comment->update(['approved' => ! $comment->approved]);
        Notice::success(__('Saved'));

        return back();
    }

    public function destroy(int $id)
    {
        Comment::findOrFail($id)->delete();
        Notice::success(__('Deleted'));

        return back();
    }
}
