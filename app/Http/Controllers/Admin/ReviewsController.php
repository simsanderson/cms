<?php

namespace App\Http\Controllers\Admin;

use App\Models\ProductReview;
use App\Support\Act;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** What buyers have said, waiting to be let through. */
class ReviewsController extends ListController
{
    protected array $sortable = ['created_at', 'stars'];

    protected string $defaultSort = 'created_at';

    protected string $defaultDirection = 'desc';

    protected function title(): string
    {
        return __('Reviews');
    }

    protected function about(): ?string
    {
        return __('Only people who bought something can review it. A review shows on the product once you approve it.');
    }

    protected function query(Request $request): Builder
    {
        return ProductReview::query()->with(['product', 'user']);
    }

    protected function filters(): array
    {
        return ['state' => ['label' => __('Show'), 'options' => ['waiting' => __('Waiting'), 'shown' => __('Shown')],
            'apply' => fn (Builder $query, string $value) => $query->where('approved', $value === 'shown')]];
    }

    protected function columns(): array
    {
        return ['product' => __('Product'), 'stars' => __('Stars'), 'body' => __('Review'), 'name' => __('Name'), 'created_at' => __('Date'), 'approved' => __('Shown')];
    }

    protected function cells(Model $review): array
    {
        return [
            'product' => $review->product->title, 'stars' => str_repeat('★', $review->stars), 'body' => $review->body, 'name' => $review->user->name,
            'created_at' => $review->created_at->translatedFormat('j M Y'), 'approved' => $review->approved,
        ];
    }

    protected function actions(Model $review): array
    {
        return [
            Act::send($review->approved ? __('Hide') : __('Approve'), "/admin/reviews/{$review->id}"),
            Act::delete("/admin/reviews/{$review->id}", __('Delete this review?')),
        ];
    }

    public function turn(int $id)
    {
        $review = ProductReview::findOrFail($id);
        $review->update(['approved' => ! $review->approved]);
        Notice::success(__('Saved'));

        return back();
    }

    public function destroy(int $id)
    {
        ProductReview::findOrFail($id)->delete();
        Notice::success(__('Deleted'));

        return back();
    }
}
