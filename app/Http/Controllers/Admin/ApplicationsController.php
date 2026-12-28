<?php

namespace App\Http\Controllers\Admin;

use App\Models\Application;
use App\Services\Admissions;
use App\Support\Act;
use App\Support\Field;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ApplicationsController extends ListController
{
    protected array $sortable = ['id'];

    protected string $defaultSort = 'id';

    // The longest waiting comes first.
    protected string $defaultDirection = 'asc';

    protected array $searchable = ['note'];

    protected function title(): string
    {
        return __('Applications');
    }

    protected function query(Request $request): Builder
    {
        return Application::query()->with(['user', 'course', 'program'])->when(! $request->boolean('all'), fn ($query) => $query->where('status', 'waiting'));
    }

    protected function searchMore(Builder $query, string $search): void
    {
        $like = '%'.addcslashes($search, '%_\\').'%';
        $query->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like))
            ->orWhereHas('course', fn ($course) => $course->where('title', 'like', $like))
            ->orWhereHas('program', fn ($program) => $program->where('title', 'like', $like));
    }

    protected function columns(): array
    {
        return ['who' => __('Who'), 'what' => __('Applied for'), 'note' => __('What they wrote'), 'id' => __('When'), 'status' => __('Status')];
    }

    protected function cells(Model $one): array
    {
        return [
            'who' => $one->user->name.' ('.$one->user->email.')', 'what' => $one->what()->title, 'note' => $one->note,
            'id' => $one->created_at->translatedFormat('j F Y'), 'status' => $one->statusLabel(),
        ];
    }

    protected function headerActions(): array
    {
        return [request()->boolean('all')
            ? Act::go(__('Only what is waiting'), '/admin/applications')
            : Act::go(__('Every application'), '/admin/applications?all=1')];
    }

    protected function actions(Model $one): array
    {
        return [
            $one->status !== 'approved' ? Act::send(__('Approve'), "/admin/applications/{$one->id}/approve") : null,
            $one->status !== 'declined' ? Act::form(__('Decline'), "/admin/applications/{$one->id}/decline", [
                Field::make('about', __('What happens'), 'note', help: __('They are told by email that it was not approved.')),
                Field::make('reason', __('What to tell them (optional)'), 'textarea'),
            ], ['reason' => ''], submit: __('Decline')) : null,
        ];
    }

    public function approve(Request $request, int $id, Admissions $admissions)
    {
        [$did, $failed] = $admissions->approve(Application::with(['user', 'course', 'program'])->findOrFail($id), $request->user()->id);

        match (true) {
            $did === 'blocked' => Notice::error(__('Approved, but nothing was sent'), __('Something else still stands in the way, such as a program they have to finish first or who it is for.')),
            $failed !== [] => Notice::error(__('Approved, but the email to them was not sent'), implode(', ', $failed)),
            default => Notice::success($did === 'sent' ? __('Approved. The link to pay is on its way.') : __('Approved and enrolled')),
        };

        return back();
    }

    public function decline(Request $request, int $id, Admissions $admissions)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:2000']]);
        $failed = $admissions->decline(Application::with(['user', 'course', 'program'])->findOrFail($id), $request->user()->id, $data['reason'] ?? null);

        $failed ? Notice::error(__('Declined, but the email to them was not sent'), implode(', ', $failed)) : Notice::success(__('Declined'));

        return back();
    }
}
