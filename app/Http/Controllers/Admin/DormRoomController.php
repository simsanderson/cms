<?php

namespace App\Http\Controllers\Admin;

use App\Models\DormAssignment;
use App\Models\DormRoom;
use App\Models\Term;
use App\Models\User;
use App\Services\Dorms;
use App\Support\Act;
use App\Support\Field;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Who has a bed in one room, term by term. */
class DormRoomController extends ListController
{
    protected array $sortable = ['term_id'];

    protected string $defaultSort = 'term_id';

    protected string $defaultDirection = 'desc';

    private function room(): DormRoom
    {
        return DormRoom::findOrFail((int) request()->route('room'));
    }

    protected function title(): string
    {
        return $this->room()->label();
    }

    protected function about(): ?string
    {
        $room = $this->room();

        return __('Beds: :count', ['count' => $room->beds]).' · '.(DormRoom::forWhom()[$room->for] ?? __('Anyone'));
    }

    protected function query(Request $request): Builder
    {
        return DormAssignment::query()->with(['user', 'term'])->where('room_id', $this->room()->id)->orderBy('bed');
    }

    protected function filters(): array
    {
        return ['when' => ['label' => __('Term'), 'default' => 'current', 'options' => ['current' => __('Now and coming'), 'past' => __('Over')],
            'apply' => fn (Builder $query, string $value) => $query->whereIn('term_id', $value === 'current'
                ? Term::current()->select('id') : Term::whereDate('ends_on', '<', now()->toDateString())->select('id'))]];
    }

    protected function columns(): array
    {
        return ['student' => __('Student'), 'term_id' => __('Term'), 'bed' => __('Bed')];
    }

    protected function cells(Model $one): array
    {
        return ['student' => $one->user->name, 'term_id' => $one->term->name, 'bed' => $one->bed];
    }

    protected function actions(Model $one): array
    {
        return [$one->term->ends_on->lt(now()->startOfDay()) ? null
            : Act::delete("/admin/academy/dorms/{$one->room_id}/{$one->id}", __('Move :name out of this room?', ['name' => $one->user->name]), __('Move out'))];
    }

    protected function headerActions(): array
    {
        $terms = Term::current()->orderBy('starts_on')->pluck('name', 'id')->all();

        return [
            Act::go(__('All rooms'), '/admin/academy/dorms'),
            $terms === [] ? null : Act::form(__('Give a bed'), "/admin/academy/dorms/{$this->room()->id}", [
                Field::make('student', __('Student'), 'select', User::where('role', 'member')->where('pending', false)->orderBy('name')->get()
                    ->mapWithKeys(fn (User $one) => [$one->id => $one->name.' · '.$one->email])->all(), __('One already in another room that term is moved here.')),
                Field::make('term_id', __('Term'), 'select', $terms),
                Field::make('bed', __('Bed'), 'number', help: __('Leave empty for the first free one.')),
                Field::make('sex', __('Man or woman'), 'select', ['' => __('As recorded'), 'male' => __('Man'), 'female' => __('Woman')],
                    __('Needed once for each student who goes in a room kept for men or for women.')),
            ], ['student' => '', 'term_id' => (string) array_key_first($terms), 'bed' => '', 'sex' => '']),
        ];
    }

    public function give(Request $request, int $room, Dorms $dorms)
    {
        $data = $request->validate([
            'student' => ['required', 'exists:users,id'],
            'term_id' => ['required', Rule::in(Term::current()->pluck('id')->all())],
            'bed' => ['nullable', 'integer', 'min:1'],
            'sex' => ['nullable', 'in:male,female'],
        ], [], ['student' => __('Student'), 'term_id' => __('Term'), 'bed' => __('Bed'), 'sex' => __('Man or woman')]);

        try {
            $dorms->assign(DormRoom::findOrFail($room), Term::findOrFail($data['term_id']), User::findOrFail($data['student']),
                isset($data['bed']) ? (int) $data['bed'] : null, $data['sex'] ?? null);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['student' => $e->getMessage()]);
        }

        Notice::success(__('Saved'));

        return back();
    }

    public function moveOut(int $room, int $assignment, Dorms $dorms)
    {
        $one = DormAssignment::with('term')->where('room_id', $room)->findOrFail($assignment);
        // A term that is over is a record.
        abort_if($one->term->ends_on->lt(now()->startOfDay()), 403);
        $dorms->moveOut($one);
        Notice::success(__('Moved out'));

        return back();
    }
}
