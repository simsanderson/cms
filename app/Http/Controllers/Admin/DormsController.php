<?php

namespace App\Http\Controllers\Admin;

use App\Models\DormRoom;
use App\Models\Term;
use App\Support\Act;
use App\Support\Field;
use App\Support\Money;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The rooms there are to sleep in. */
class DormsController extends SimpleController
{
    protected string $model = DormRoom::class;

    protected string $path = '/admin/academy/dorms';

    protected array $searchable = ['building', 'name'];

    protected array $sortable = ['building'];

    protected string $defaultSort = 'building';

    protected function title(): string
    {
        return __('Dorms');
    }

    protected function newLabel(): string
    {
        return __('New room');
    }

    /** The term being lived in, or else the next. */
    private function term(): ?Term
    {
        return Term::current()->orderBy('starts_on')->first();
    }

    protected function about(): ?string
    {
        return ($term = $this->term()) ? __('Rooms and beds. Free beds are counted for :term.', ['term' => $term->name]) : __('Rooms and beds. Add a term to give them out.');
    }

    protected function query(Request $request): Builder
    {
        return DormRoom::query()->withCount(['assignments as taken' => fn ($query) => $query->where('term_id', $this->term()?->id)])->orderBy('building')->orderBy('name');
    }

    protected function columns(): array
    {
        return ['building' => __('Building'), 'name' => __('Room'), 'for' => __('For'), 'beds' => __('Beds'), 'free' => __('Free'), 'charge' => __('Each term')];
    }

    protected function cells(Model $room): array
    {
        return [
            'building' => $room->building, 'name' => $room->name, 'for' => DormRoom::forWhom()[$room->for] ?? __('Anyone'),
            'beds' => $room->beds, 'free' => max(0, $room->beds - $room->taken), 'charge' => $room->charge ? Money::show($room->charge) : null,
        ];
    }

    protected function actions(Model $room): array
    {
        return [Act::go(__('Who is in it'), "{$this->path}/{$room->id}"), ...parent::actions($room)];
    }

    protected function fields(): array
    {
        return [
            Field::make('building', __('Building')),
            Field::make('name', __('Room'), help: __('A number or a name.')),
            Field::make('beds', __('Beds'), 'number'),
            Field::make('for', __('For'), 'select', ['' => __('Anyone')] + DormRoom::forWhom()),
            Field::make('charge', __('Charge each term (:currency)', ['currency' => Money::currency()]), help: __('Goes on the student’s account. Leave empty for none.')),
        ];
    }

    protected function values(?Model $room): array
    {
        return [
            'building' => $room?->building ?? '', 'name' => $room?->name ?? '', 'beds' => (string) ($room?->beds ?? 2),
            'for' => $room?->for ?? '', 'charge' => $room?->charge ? Money::typed($room->charge) : '',
        ];
    }

    protected function rules(?Model $room): array
    {
        // No fewer beds than the highest one given out for a term still running.
        $used = (int) $room?->assignments()->whereIn('term_id', Term::current()->select('id'))->max('bed');

        return [
            'building' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:60', Rule::unique('dorm_rooms', 'name')->where('building', request('building'))->ignore($room?->id)],
            'beds' => ['required', 'integer', 'min:'.max(1, $used), 'max:100'],
            'for' => ['nullable', Rule::in(array_keys(DormRoom::forWhom()))],
            'charge' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ];
    }

    protected function prepared(array $data): array
    {
        return ['for' => $data['for'] ?? null, 'charge' => Money::keep($data['charge'] ?? 0)] + $data;
    }

    public function destroy(int $id)
    {
        $room = DormRoom::findOrFail($id);

        if ($room->assignments()->whereIn('term_id', Term::current()->select('id'))->exists()) {
            Notice::error(__('Someone is in this room'), __('Move them out before deleting it.'));

            return back();
        }

        return parent::destroy($id);
    }
}
