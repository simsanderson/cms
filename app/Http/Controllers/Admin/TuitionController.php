<?php

namespace App\Http\Controllers\Admin;

use App\Models\TuitionDiscount;
use App\Models\TuitionEntry;
use App\Models\User;
use App\Services\Tuition;
use App\Support\Act;
use App\Support\Field;
use App\Support\Money;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Every student with an account, and what each owes. */
class TuitionController extends ListController
{
    protected array $sortable = ['name', 'owed'];

    protected array $searchable = ['name', 'email'];

    protected function title(): string
    {
        return __('Tuition');
    }

    protected function about(): ?string
    {
        return __('What students have been charged, what they paid and what is owed.');
    }

    protected function aboutLink(): ?array
    {
        return auth()->user()->can('users') ? ['label' => __('Rates are under Settings, Academy.'), 'href' => '/admin/settings?tab=academy'] : null;
    }

    protected function query(Request $request): Builder
    {
        return User::query()->where(fn ($query) => $query->whereIn('id', TuitionEntry::select('user_id'))->orWhereIn('id', TuitionDiscount::select('user_id')))->select('users.*')
            ->selectSub(TuitionEntry::selectRaw('coalesce(sum(amount), 0)')->whereColumn('user_id', 'users.id'), 'owed');
    }

    protected function filters(): array
    {
        $owing = TuitionEntry::select('user_id')->groupBy('user_id')->havingRaw('sum(amount) > 0');

        return ['owes' => ['label' => __('Balance'), 'options' => ['owing' => __('Owing'), 'settled' => __('Nothing owed')],
            'apply' => fn (Builder $query, string $value) => $value === 'owing' ? $query->whereIn('id', $owing) : $query->whereNotIn('id', $owing)]];
    }

    protected function columns(): array
    {
        return ['name' => __('Student'), 'charged' => __('Charged'), 'paid' => __('Paid and credited'), 'owed' => __('Owed')];
    }

    protected function cells(Model $one): array
    {
        $lines = TuitionEntry::where('user_id', $one->id)->pluck('amount');

        return [
            'name' => $one->name,
            'charged' => Money::show((int) $lines->filter(fn (int $amount) => $amount > 0)->sum()),
            'paid' => Money::show((int) -$lines->filter(fn (int $amount) => $amount < 0)->sum()),
            'owed' => Money::show((int) $one->owed),
        ];
    }

    protected function actions(Model $one): array
    {
        return [
            Act::go(__('Account'), "/admin/academy/tuition/{$one->id}"),
            (int) $one->owed > 0 ? Act::send(__('Remind'), "/admin/academy/tuition/{$one->id}/remind") : null,
        ];
    }

    protected function headerActions(): array
    {
        return [
            Act::send(__('Work out charges'), '/admin/academy/tuition/charges', 'post',
            __('Add any charges missing for this term’s classes, at the rates set now?')),
            Act::form(__('Give a discount'), '/admin/academy/tuition/discount', [
            Field::make('student', __('Student'), 'select', User::where('role', 'member')->orderBy('name')->get()->mapWithKeys(fn (User $one) => [$one->id => $one->name.' · '.$one->email])->all()),
            ...TuitionAccountController::discountFields(),
        ], ['student' => ''] + TuitionAccountController::NO_DISCOUNT),
        ];
    }

    public function discount(Request $request, Tuition $tuition)
    {
        $student = $request->validate(['student' => ['required', 'exists:users,id']], [], ['student' => __('Student')])['student'];

        return app(TuitionAccountController::class)->discount($request, (int) $student, $tuition);
    }

    public function charges(Tuition $tuition)
    {
        $tuition->syncAll();
        Notice::success(__('Charges are up to date'));

        return back();
    }

    public function remind(int $user, Tuition $tuition)
    {
        $failed = $tuition->tell(User::findOrFail($user));
        $failed ? Notice::error(__('They could not be told'), implode(', ', $failed)) : Notice::success(__('Reminder sent'));

        return back();
    }
}
