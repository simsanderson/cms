<?php

namespace App\Http\Controllers\Admin;

use App\Models\LibrarySubscription;
use App\Services\Subscriptions;
use App\Support\Act;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Who pays for the video library by the month or the year. */
class SubscriptionsController extends ListController
{
    protected array $sortable = ['id', 'paid_until'];

    protected string $defaultSort = 'id';

    protected string $defaultDirection = 'desc';

    protected array $searchable = ['subscription'];

    protected function title(): string
    {
        return __('Library subscriptions');
    }

    protected function query(Request $request): Builder
    {
        return LibrarySubscription::query()->with('user')
            // One never agreed to is nothing to show.
            ->where(fn (Builder $query) => $query->where('status', '!=', 'pending')->orWhereNotNull('paid_until'));
    }

    protected function searchMore(Builder $query, string $search): void
    {
        $like = '%'.addcslashes($search, '%_\\').'%';
        $query->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like));
    }

    protected function columns(): array
    {
        return ['who' => __('Subscriber'), 'terms' => __('Pays'), 'id' => __('Since'), 'paid_until' => __('Open until'), 'status' => __('Status')];
    }

    protected function cells(Model $one): array
    {
        return [
            'who' => $one->user ? $one->user->name.' ('.$one->user->email.')' : __('Someone whose account is gone'),
            'terms' => $one->terms().($one->live ? '' : ' · '.__('Test')),
            'id' => $one->created_at->translatedFormat('j F Y'),
            'paid_until' => $one->paid_until?->translatedFormat('j F Y') ?? '',
            'status' => $one->statusLabel(),
        ];
    }

    protected function actions(Model $one): array
    {
        return [$one->status === 'ended' ? null : Act::send(__('Stop'), "/admin/subscriptions/{$one->id}", 'delete', __('Stop these payments? What was paid for stays open, and nothing is given back.'), true)];
    }

    public function destroy(int $id, Subscriptions $subscriptions)
    {
        $subscriptions->stop(LibrarySubscription::findOrFail($id))
            ? Notice::success(__('Stopped'))
            : Notice::error(__('PayPal would not stop it just now'), __('It will be tried again. You can also cancel it in PayPal.'));

        return back();
    }

    protected function about(): ?string
    {
        return __('Who pays to watch the video library.');
    }
}
